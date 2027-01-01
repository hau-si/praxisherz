<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Fragebogen – Geri-Assessment: Vorbelegung vom letzten Mal, „Heute geprüft, alles unverändert“, ehrlicher Akteneintrag (bestätigt oder gemessen), Stürze,
// Rückgängig, Ablage nach der Frist, zweimal am selben Tag, falscher Patient, GDT ohne T2med-Kennung, Ziffer 03360, Start mit einem Klick. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Fhir, Geri, Mappe, Pdf, Scores, Speicher, Start};

$dir = sys_get_temp_dir() . '/fragebogen-geri-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'patienten', 'gdt-erg'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/patienten";
Scores::$musterOrdner = '';
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");
$wirft = static function (callable $c, string $teil): bool {
    try { $c(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); }
    return false;
};

final class GeriFhir extends Fhir {
    public array $anfragen = [];
    public int $status = 200;
    public function __construct() { parent::__construct(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => ['https://t2med.example.org/aps/fhir/api/r4']]); }
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = ''): array {
        $this->anfragen[] = ['methode' => $methode, 'body' => $body, 'token' => $token];
        if ($methode === 'GET') return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => 'pat-7', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']], 'birthDate' => '1945-06-15', 'gender' => 'male']];
        return ['status' => $this->status, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => $this->status === 200 ? '201 Created' : '500']]]]];
    }
    public function texte(): array { return array_map(static fn(array $a): string => $a['body']['entry'][0]['resource']['valueString'], array_values(array_filter($this->anfragen, static fn(array $a): bool => $a['methode'] === 'POST'))); }
}
$fhir = new GeriFhir();
$t0 = mktime(10, 0, 0, 1, 12, 2027);
$t1 = mktime(10, 0, 0, 6, 12, 2027);
$t2 = mktime(10, 0, 0, 12, 23, 2027);
$aufruf = static function (string $ctx, int $jetzt, string $aktion = 'fragebogen-geri') use ($k, $fhir): array {
    $s = Start::anlegen($k, ['context_id' => $ctx, 'oauth_token' => 'token-' . $ctx, 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'aktion' => $aktion], $fhir, 'praxis.example.org', $jetzt);
    preg_match('/#launch=([0-9a-f]{64})/', $s['url'], $m);
    return Start::einloesen($m[1], $jetzt) ?? [];
};

// ---- Ein Klick in T2med ----------------------------------------------------------------------------------------------------
check($aufruf('c0', $t0)['ziel'] === 'geri' && $aufruf('c0', $t0, 'fragebogen-scores')['ziel'] === 'scores' && $aufruf('c0', $t0, 'fragebogen')['ziel'] === '', 'Einstieg „Geri-Assessment“ führt gleich dorthin');
$p = Mappe::patient(['kontext' => 'c0'], $t0);

// ---- Das erste Mal: nichts vorbelegt, alles auszufüllen ----------------------------------------------------------------------
$alltag = array_fill_keys(array_keys(Geri::ALLTAG), 0);
$stand = static fn(array $p, int $jetzt): array => json_decode((string)json_encode(Geri::stand($p, Mappe::verlauf($k, $p), $jetzt)), true);
$s = $stand($p, $t0);
check($s['zuletzt'] === null && $s['heute'] === null && $s['vor'] === ['alltag' => $alltag, 'tug_stufe' => 0, 'stuerze' => 0, 'uhr_stufe' => 1], 'erstes Mal: alles normal vorausgewählt');
$erste = ['alltag' => ['treppe' => 1, 'baden' => 1, 'harn' => 1] + $alltag, 'tug' => 14, 'stuerze' => 1, 'uhr' => 3, 'neu' => ['tug', 'stuerze', 'uhr'], 'syndrom' => true, 'versicherung' => 'gesetzlich'];
check($wirft(static fn() => Geri::speichern($k, $p, ['tug' => 14] + ['alltag' => $alltag], 'Erika', 0, [], $t0), 'Uhrentest'), 'Unvollständiges wird nicht gespeichert');
$id0 = Geri::speichern($k, $p, $erste, 'Erika', 0, ['name' => 'Max Mustermann', 'geburtsdatum' => '1945-06-15'], $t0);
check(Geri::ablegen($k, $fhir, $p, $id0, $t0 + 11) === 1 && Geri::ablegen($k, $fhir, $p, $id0, $t0 + 12) === 0 && count($fhir->texte()) === 1, 'in die Akte genau einmal, auch bei zwei Anfragen');
check(str_contains($fhir->texte()[0], 'Mobilität (Timed Up & Go): 14 s, heute gemessen') && str_contains($fhir->texte()[0], 'Barthel-Index): 85 von 100') && !str_contains($fhir->texte()[0], 'bestätigt'), 'erster Eintrag: ' . $fhir->texte()[0]);

// ---- Ein Klick: alles vom letzten Mal ----------------------------------------------------------------------------------------
$aufruf('c1', $t1);
$p = Mappe::patient(['kontext' => 'c1'], $t1);
$s = $stand($p, $t1);
check($s['zuletzt']['id'] === $id0 && $s['zuletzt']['barthel'] === 85 && $s['vor']['tug'] == 14 && $s['vor']['uhr'] === 3 && $s['vor']['alltag'] == $erste['alltag'], 'alles vorbelegt, auch die Messungen');
check($s['vor']['stuerze'] === 0 && $s['zuletzt']['antworten']['stuerze'] === 1 && !isset($s['vor']['neu']), 'Stürze: vorbelegt „keine seit dem letzten Mal“, die alte Zahl nur zum Ansehen');
check(count(Mappe::verlauf($k, $p)) === 1, 'ohne Klick ist nichts von heute gespeichert');
$fhir->anfragen = [];
$id1 = Geri::speichern($k, $p, $s['vor'], 'Carla', $id0, ['name' => 'Max Mustermann', 'geburtsdatum' => '1945-06-15'], $t1);
check($fhir->anfragen === [] && Mappe::verlauf($k, $p)[0]['abgelegt'] === 0, 'gespeichert, aber noch nicht in der Akte (Rückgängig)');
Geri::zurueck($k, $p, $id1, 'Carla', $t1 + 5);
check(Geri::ablegen($k, $fhir, $p, $id1, $t1 + 11) === 0 && $fhir->anfragen === [] && $stand($p, $t1)['heute'] === null, 'Rückgängig: nichts in der Akte, nichts in der Mappe');
$id1 = Geri::speichern($k, $p, $s['vor'], 'Carla', $id0, [], $t1);
check($wirft(static fn() => Geri::speichern($k, $p, $s['vor'], 'Carla', $id0, [], $t1), 'Heute ist schon'), 'Doppelklick: kein zweites');
Geri::ablegen($k, $fhir, $p, $id1, $t1 + 11);
$x = $fhir->texte()[0];
check(str_contains($x, 'Heute geprüft, unverändert gegenüber 12.01.2027: Barthel 85, Timed Up & Go 14 s, Uhrentest 3') && str_contains($x, 'Keine neuen Stürze seit 12.01.2027') && !str_contains($x, 'gemessen') && !str_contains($x, 'Stürze: 1'), "ehrlicher Eintrag: $x");
check(Mappe::verlauf($k, $p)[0]['stufe'] === 'geprüft, unverändert', 'auch der Verlauf sagt es');
check($wirft(static fn() => Geri::zurueck($k, $p, $id1, 'Carla', $t1 + 12), 'Zu spät'), 'nach der Ablage kein Rückgängig');

// ---- Etwas geändert: der Rest gilt als geprüft ------------------------------------------------------------------------------
$aufruf('c2', $t2);
$p = Mappe::patient(['kontext' => 'c2'], $t2);
$s = $stand($p, $t2);
check($s['zuletzt']['von']['tug'] === $t0 && $s['vor']['stuerze'] === 0, 'Tag der letzten echten Messung bleibt bekannt');
$fhir->anfragen = [];
$neu = ['uhr' => 4, 'neu' => ['uhr']] + $s['vor'];
$id2 = Geri::speichern($k, $p, $neu, 'Erika', $id1, [], $t2);
$x = Mappe::verlauf($k, $p)[0]['text'];
check(str_contains($x, 'Uhrentest (Shulman, 1 bis 6): 4 (zuletzt 3, +1)') && str_contains($x, '14 s, heute nicht neu gemessen, bestätigt wie am 12.06.2027 (gemessen am 12.01.2027)') && str_contains($x, 'heute geprüft, unverändert gegenüber 12.06.2027'), "geändert und bestätigt getrennt: $x");
$r = Geri::rechnen($p, Geri::pruefen(['tug' => 14, 'neu' => ['tug']] + $s['vor']), Mappe::verlauf($k, $p), $t2);
check(str_contains($r['text'], '14 s, heute gemessen') && !$r['gleich'], 'gleicher Wert, aber neu gemessen: heute gemessen');
// Noch einmal am selben Tag: ersetzt, solange es nicht in der Akte steht; Rückgängig holt das ersetzte zurück
$id3 = Geri::speichern($k, $p, ['stuerze' => 2, 'neu' => ['uhr', 'stuerze']] + $neu, 'Erika', $id2, [], $t2 + 60);
check(count(Mappe::verlauf($k, $p)) === 3 && Geri::ablegen($k, $fhir, $p, $id2, $t2 + 61) === 0 && $fhir->texte() === [], 'ersetzt: das erste geht nicht mehr in die Akte');
Geri::zurueck($k, $p, $id3, 'Erika', $t2 + 62);
check(Mappe::verlauf($k, $p)[0]['id'] === $id2, 'Rückgängig: das erste ist wieder da');
$id3 = Geri::speichern($k, $p, ['stuerze' => 2, 'neu' => ['uhr', 'stuerze']] + $neu, 'Erika', $id2, [], $t2 + 63);
// Ungeklärter Ausgang: nie von selbst noch einmal
$fhir->status = 500;
check($wirft(static fn() => Geri::ablegen($k, $fhir, $p, $id3, $t2 + 74), 'unklar'), 'Serverfehler: unklar');
$fhir->status = 200; $fhir->anfragen = [];
check($wirft(static fn() => Geri::ablegen($k, $fhir, $p, $id3, $t2 + 75), 'nachsehen') && $fhir->texte() === [] && $wirft(static fn() => Geri::speichern($k, $p, $neu, 'Erika', $id3, [], $t2 + 76), 'unklar'), 'ohne Nachsehen kein zweiter Eintrag');
check(Mappe::ablegen($k, $fhir, $p, [$id3], $t2 + 80, true) === 1 && count($fhir->texte()) === 1 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM score_ergebnisse')->fetchColumn() === 3, 'nachgesehen: einmal abgelegt, Ersetztes ist weg');
check($wirft(static fn() => Geri::speichern($k, $p, ['stuerze' => 2] + $neu, 'Erika', $id3, [], $t2 + 90), 'steht seit heute in der Akte'), 'dasselbe noch einmal am selben Tag: abgelehnt');
Geri::speichern($k, $p, ['stuerze' => 1, 'neu' => ['uhr', 'stuerze']] + $neu, 'Erika', $id3, [], $t2 + 95);
check(str_starts_with(Mappe::verlauf($k, $p)[0]['text'], 'Korrektur, Geri-Assessment vom 23.12.2027'), 'geändert nach der Ablage: Korrektur');

// ---- Nie der falsche Patient ---------------------------------------------------------------------------------------------------
$b = Mappe::patient(['name' => 'Berta Beispiel', 'geburtsdatum' => '1940-02-02', 'nummer' => '77', 'quelle' => 'telefonbuch'], $t2);
check($wirft(static fn() => Geri::speichern($k, $b, $neu, 'Erika', $id3, [], $t2), 'anderen Stand') && $wirft(static fn() => Geri::speichern($k, $b, $erste, 'Erika', 0, ['name' => 'Max Mustermann', 'geburtsdatum' => '1945-06-15'], $t2), 'gewechselt')
    && Mappe::verlauf($k, $b) === [] && Geri::ablegen($k, $fhir, $b, $id3, $t2) === 0, 'Werte eines anderen Patienten kommen nie in diese Mappe');
$gdt = static function (string $nummer, string $name, string $geb, string $ctx) use ($k, $t2): array {
    $roh = ['aktion' => 'fragebogen-geri'];
    [$v, $n] = explode(' ', $name);
    $a = Start::ausGdt($k, $roh, 'praxis.example.org', $t2, ['kontext' => 'gdt-' . str_pad($ctx, 32, 'a'), 'patient' => ['nummer' => $nummer, 'name' => $name, 'vorname' => $v, 'nachname' => $n, 'geburtsdatum' => $geb, 'telefon' => '', 'email' => '', 'geschlecht' => 'male']]);
    preg_match('/#launch=([0-9a-f]{64})/', $a['url'], $m);
    $e = Start::einloesen($m[1], $t2);
    check($e['ziel'] === 'geri', 'GDT: gleich ins Geri-Assessment');
    return Mappe::patient(['kontext' => $e['kontext']], $t2);
};
$g1 = $gdt('0101', 'Gerd Gelb', '1941-01-01', 'b1');
$g2 = $gdt('102', 'Gerda Grün', '1942-02-02', 'b2');
Geri::speichern($k, $g1, $erste, 'Erika', 0, [], $t2);
Mappe::angabenSetzen($k, $g1, ['gewicht' => 70.0], 'eingabe', $t2);
check(Mappe::verlauf($k, $g2) === [] && Mappe::angaben($k, $g2) === [] && $stand($g2, $t2)['vor'] === ['alltag' => $alltag, 'tug_stufe' => 0, 'stuerze' => 0, 'uhr_stufe' => 1], 'zwei Patienten per GDT: getrennte Mappen');
$tb = Mappe::patient(['name' => 'Gerd Gelb', 'geburtsdatum' => '1941-01-01', 'nummer' => '101', 'quelle' => 'telefonbuch'], $t2);
check(count(Mappe::verlauf($k, $tb)) === 1 && Mappe::angaben($k, $tb)['gewicht']['w'] === 70.0, 'aus dem Verzeichnis: dieselbe Mappe wie per GDT');
check(Mappe::verlauf($k, Mappe::patient(['name' => 'Neu Vergeben', 'geburtsdatum' => '1999-01-01', 'nummer' => '101', 'quelle' => 'telefonbuch'], $t2)) === [], 'neu vergebene Patientennummer: leere Mappe');
// Früher unter Name und Geburtsdatum Gemerktes bleibt sichtbar und wandert mit
Speicher::pdo()->exec("UPDATE score_ergebnisse SET patient = 'h:" . hash('sha256', 'gerd gelb|1941-01-01') . "' WHERE patient = '" . $tb['schluessel'] . "'");
check(count(Mappe::verlauf($k, $tb)) === 1, 'frühere Mappe (Name und Geburtsdatum) gehört dazu');

// ---- „nicht möglich“ bleibt mit Grund stehen -----------------------------------------------------------------------------------
$o = Mappe::patient(['name' => 'Otto Beispiel', 'geburtsdatum' => '1938-03-03'], $t0);
$io = Geri::speichern($k, $o, ['alltag' => $alltag, 'tug_grund' => 'bettlägerig', 'stuerze_grund' => 'nicht bekannt', 'uhr' => 2, 'neu' => ['tug', 'stuerze', 'uhr']], 'Erika', 0, [], $t0);
$s = $stand($o, $t1);
check($s['vor']['tug_grund'] === 'bettlägerig' && $s['vor']['stuerze_grund'] === 'nicht bekannt' && !isset($s['vor']['tug'], $s['vor']['stuerze']), 'alter Grund vorbelegt');
$r = Geri::rechnen($o, Geri::pruefen($s['vor']), Mappe::verlauf($k, $o), $t1);
check($r['gleich'] && str_contains($r['text'], 'Timed Up & Go nicht möglich (bettlägerig)') && str_contains($r['text'], 'Stürze seit 12.01.2027: nicht möglich (nicht bekannt)') && !str_contains($r['text'], 'Keine neuen Stürze'), 'bestätigt mit Grund: ' . $r['text']);

// ---- Liegen geblieben: Browser weg oder T2med nicht erreichbar, nichts geht still verloren ---------------------------------------
$l = Mappe::patient(['name' => 'Lina Maria Beispiel', 'geburtsdatum' => '1939-09-09', 'nummer' => '0909', 'quelle' => 'telefonbuch'], $t0);
$nurGespeichert = Geri::speichern($k, $l, $erste, 'Erika', 0, [], $t0);
check(Geri::liegen($k, $t0 + 90000) === [], 'nur gespeichert: kein Hinweis');
$il = Geri::speichern($k, $l, ['uhr' => 5, 'neu' => ['uhr']] + $stand($l, $t1)['vor'], 'Erika', $nurGespeichert, ['name' => 'Lina Maria Beispiel', 'geburtsdatum' => '1939-09-09', 'tag' => date('Y-m-d', $t1)], $t1, true);
check(Geri::liegen($k, $t1 + 11) === [], 'während „Rückgängig“ noch kein Hinweis');
$li = Geri::liegen($k, $t1 + 90000);
check(count($li) === 1 && $li[0]['id'] === $il && $li[0]['nachname'] === 'Beispiel' && $li[0]['vorname'] === 'Lina Maria' && $li[0]['nummer'] === '909', 'soll in die Akte, ist aber nicht dort: auch am nächsten Tag sichtbar');
check(!str_contains((string)json_encode(Speicher::pdo()->query('SELECT * FROM score_ergebnisse')->fetchAll()), 'Beispiel'), 'der Name steht nur verschlüsselt in der Datenbank');
$ih = Geri::speichern($k, $l, ['uhr' => 6, 'neu' => ['uhr']] + $stand($l, $t1)['vor'], 'Erika', $il, [], $t1 + 60, true);
check(array_column(Geri::liegen($k, $t1 + 90000), 'id') === [$ih], 'ersetztes zählt nicht mit');
Mappe::ohneAkte($k, $ih);
check(Geri::liegen($k, $t1 + 90000) === [] && count(Mappe::verlauf($k, $l)) === 2, 'doch nicht in die Akte: Hinweis weg, Verlauf bleibt');
$aufruf('c3', $t2);
$p3 = Mappe::patient(['kontext' => 'c3'], $t2);
$i3 = Geri::speichern($k, $p3, ['uhr' => 2, 'neu' => ['uhr']] + $stand($p3, $t2)['vor'], 'Erika', $stand($p3, $t2)['heute']['id'], [], $t2 + 200, true);
check(Geri::liegen($k, $t2 + 400)[0]['nachname'] === 'Mustermann' && Geri::ablegen($k, $fhir, $p3, $i3, $t2 + 401) === 1 && Geri::liegen($k, $t2 + 402) === [], 'nachgeholt: Hinweis weg');
// Seite über Nacht offen: gestern Gemessenes gilt nie als heute gemessen
check($wirft(static fn() => Geri::speichern($k, $l, $erste, 'Erika', $ih, ['name' => 'Lina Maria Beispiel', 'geburtsdatum' => '1939-09-09', 'tag' => date('Y-m-d', $t1)], $t1 + 86400), 'von gestern') && count(Mappe::verlauf($k, $l)) === 2, 'Seite von gestern: nichts gespeichert');

// ---- Ziffer ----------------------------------------------------------------------------------------------------------------------
$zi = static fn(?int $alter, string $v, array $a, array $tage = [], bool $nur = false): string => Geri::ziffer($alter, $v, Geri::pruefen($a), $tage, $t2, $nur)['stand'];
check($zi(80, 'gesetzlich', $erste) === 'ja' && $zi(80, 'gesetzlich', $erste, [], true) === 'offen', '03360: nur bestätigt reicht nicht');
check($zi(80, 'gesetzlich', array_diff_key($erste, ['syndrom' => 1])) === 'offen' && $zi(69, 'gesetzlich', $erste) === 'nein' && $zi(60, 'gesetzlich', ['diagnose' => true] + $erste) === 'ja', 'Alter, Pflegegrad oder Syndrom, Diagnose');
check($zi(80, 'gesetzlich', $erste, [mktime(9, 0, 0, 10, 1, 2027)]) === 'nein' && $zi(80, 'gesetzlich', $erste, [$t0]) === 'ja' && $zi(80, 'gesetzlich', $erste, [$t1, mktime(9, 0, 0, 9, 1, 2027)]) === 'nein', 'einmal im Quartal, zweimal in vier Quartalen');
check($zi(80, 'hzv', $erste) === 'info' && $zi(80, 'privat', $erste) === 'info' && $zi(null, 'gesetzlich', $erste) === 'offen', 'HZV und privat nur Hinweis');
$r = Geri::rechnen(Mappe::patient(['kontext' => 'c2'], $t2), Geri::pruefen($stand($p, $t2)['zuletzt']['antworten'] + ['versicherung' => 'gesetzlich']), Mappe::verlauf($k, $p), $t2);
check(str_contains(implode(' ', Geri::REGELN), 'persönlichem Arzt-Patienten-Kontakt') && $r['ziffer']['ziffer'] === '03360', 'Hinweis auf Arztkontakt');

// ---- Seite: Spalten, Anleitungen, Vorlage für den Uhrentest ---------------------------------------------------------------------
$b = Geri::beschreibung();
$datei = static fn(string $n): array => json_decode((string)file_get_contents(dirname(__DIR__) . "/scores/$n.json"), true)['scores'][0];
$felder = array_column($datei('barthel-index')['felder'], null, 'id');
$ids = array_column($b['alltag'], 'id');
sort($ids); $alle = array_keys(Geri::ALLTAG); sort($alle);
check($ids === $alle && array_values(array_unique(array_column($b['alltag'], 'gruppe'))) === array_keys(Geri::GRUPPEN), 'alle zehn Fragen genau einmal, nach Gruppen geordnet');
foreach ($b['alltag'] as $f) {
    foreach ($f['optionen'] as $n => $o) check($o['punkte'] === $felder[$f['id']]['optionen'][$n]['punkte'] && $o['genau'] === $felder[$f['id']]['optionen'][$n]['text'], "{$f['id']} $n: Punkte und voller Wortlaut aus dem Score");
    $sp = array_column($f['optionen'], 'spalte');
    check($sp === (['umsetzen' => [0, 1, 1, 2], 'gehen' => [0, 1, 1, 2], 'waschen' => [0, 1], 'baden' => [0, 1]][$f['id']] ?? [0, 1, 2]), "{$f['id']}: Spalte nach der Bedeutung");
}
$baden = array_column($b['alltag'], null, 'id')['baden']['optionen'][1];
check($baden['punkte'] === 0 && $baden['spalte'] === 1, 'Baden mit Hilfe: 0 Punkte, trotzdem „mit Hilfe“');
$h = Geri::hilfe();
$stufen = (new ReflectionClassConstant(Geri::class, 'TUG_STUFEN'))->getValue();
$grenzen = $h['tug']['bewerten'];
check(count($grenzen) === count($stufen) && array_reverse(array_column($grenzen, 1)) === array_values($stufen) && array_column(Geri::beschreibung()['tug'], 'bereich') === array_column($grenzen, 0) && array_column(Geri::beschreibung()['tug'], 'text') === array_column($grenzen, 1), 'Gehzeit: Stufen aus derselben Tabelle wie die Bewertung');
foreach ($grenzen as [$wert, $text]) {        // Grenzen der Anleitung und Einordnung im Ergebnis sagen an jeder Stelle dasselbe
    preg_match_all('/\d+/', $wert, $z);
    $zahlen = array_map('intval', $z[0]);
    if (str_starts_with($wert, 'unter')) $zahlen = [$zahlen[0] - 0.1];
    foreach ($zahlen as $sek) {
        $r = Geri::rechnen($p, Geri::pruefen(['tug' => $sek, 'neu' => ['tug']] + $erste), [], $t2);
        check(str_contains(array_column($r['zeilen'], 'stufe', 'name')['Gehzeit'], $text), "Gehzeit $sek s: $text");
    }
}
// Gehzeit nur als Stufe: zählt als erhoben, steht als Bereich im Eintrag; Sekunden gehen vor, eine unbekannte Stufe bleibt offen
$nurStufe = array_diff_key($erste, ['tug' => 1]) + ['tug_stufe' => 20];
$r = Geri::rechnen($p, Geri::pruefen($nurStufe), [], $t2);
check($r['offen'] === [] && str_contains($r['text'], 'Mobilität (Timed Up & Go): 20 bis 29 s, heute erhoben – Mobilität eingeschränkt') && $r['zeilen'][1]['heute'] === '20 bis 29 s' && str_contains($r['kurz'], '20 bis 29 s'), 'Stufe: ' . $r['text']);
check(!isset(Geri::pruefen(['tug' => 14] + $nurStufe)['tug_stufe']) && Geri::offen(Geri::pruefen(['tug_stufe' => 15] + $nurStufe)) === ['mobil'] && !isset(Geri::pruefen(['tug_grund' => 'Rollstuhl'] + $nurStufe)['tug_stufe']), 'Stufe: Sekunden und Grund gehen vor, Unbekanntes fällt weg');
$alt = [['id' => 1, 'score' => Geri::ID, 'titel' => Geri::TITEL, 'zeit' => $t2 - 90 * 86400, 'antworten' => Geri::pruefen($nurStufe), 'abgelegt' => 0, 'akte' => null, 'unklar' => 0]];
$s = json_decode((string)json_encode(Geri::stand($p, $alt, $t2)), true); $r = Geri::rechnen($p, Geri::pruefen($s['vor']), $alt, $t2);
check($s['vor']['tug_stufe'] === 20 && $r['gleich'] && isset($r['von']['tug']) && str_contains($r['text'], 'Timed Up & Go 20 bis 29 s'), 'Stufe vom letzten Mal vorbelegt und bestätigt: ' . $r['text']);
// Nur die Vorauswahl vom ersten Mal gespeichert: geht, steht aber als „eingeschätzt“ da, macht die 03360 nicht „möglich“ und zählt dort nicht mit
$nurVor = Geri::pruefen(['alltag' => $alltag, 'tug_stufe' => 0, 'stuerze' => 0, 'uhr_stufe' => 1, 'syndrom' => true, 'versicherung' => 'gesetzlich']); $r = Geri::rechnen($p, $nurVor, [], $t2);
check($r['offen'] === [] && substr_count($r['text'], ', heute eingeschätzt') === 2 && !str_contains($r['text'], 'gemessen') && $r['ziffer']['stand'] === 'offen' && $r['ziffer']['kurz'] === 'Gehzeit noch nicht geprüft', 'nur Vorauswahl: ' . $r['text']);
$alt = [['id' => 1, 'score' => Geri::ID, 'titel' => Geri::TITEL, 'zeit' => $t2 - 86400, 'antworten' => $nurVor, 'abgelegt' => 0, 'akte' => null, 'unklar' => 0]];
check(Geri::rechnen($p, Geri::pruefen($erste), $alt, $t2)['ziffer']['stand'] === 'ja' && Geri::rechnen($p, Geri::pruefen(['neu' => ['tug']] + $nurVor), [], $t2)['ziffer']['stand'] === 'ja', 'Vorauswahl zählt nicht für die 03360, angetippt schon');
// Uhrentest in drei Stufen: 1–2 grün, 3–4 gelb, 5–6 rot; ein früherer genauer Wert bleibt stehen
$b = Geri::beschreibung(); check(array_column($b['uhr'], 'farbe', 'bereich') === ['1–2' => 0, '3–4' => 1, '5–6' => 2] && array_column($b['tug'], 'farbe', 'ab') === [0 => 0, 10 => 0, 20 => 1, 30 => 2], 'Farben der Stufen');
$r = Geri::rechnen($p, Geri::pruefen(array_diff_key($erste, ['uhr' => 1]) + ['uhr_stufe' => 3]), [], $t2);
check($r['offen'] === [] && str_contains($r['text'], 'Uhrentest (Shulman, 1 bis 6): 3 bis 4 – Uhrzeit falsch oder mittelgradige räumliche Desorganisation') && str_contains($r['kurz'], 'Uhr 3 bis 4'), 'Uhrentest als Stufe: ' . $r['text']);
check(Geri::offen(Geri::pruefen(array_diff_key($erste, ['uhr' => 1]) + ['uhr_stufe' => 2])) === ['uhr'], 'unbekannte Stufe bleibt offen');
foreach ($h['alltag']['summe'] as [$wert, $text]) {        // Summe: Grenzen der Anleitung wie im Akteneintrag
    foreach (array_map('intval', explode(' bis ', $wert)) as $summe) {
        $alltag = array_fill_keys(array_keys(Geri::ALLTAG), 0);
        $fehlt = 100 - $summe;
        foreach (['umsetzen', 'gehen', 'essen', 'toilette', 'treppe', 'kleiden', 'stuhl', 'harn', 'waschen', 'baden'] as $id) while ($fehlt > 0 && isset($felder[$id]['optionen'][$alltag[$id] + 1])) { $alltag[$id]++; $fehlt -= 5; }
        $r = Geri::rechnen($p, Geri::pruefen(['alltag' => $alltag] + $erste), [], $t2);
        check($r['barthel'] === $summe && str_contains($r['text'], ' – ' . $text . "\n"), "Barthel $summe: $text");
    }
}
check(count($h['alltag']['summe']) === 6 && $h['alltag']['summe'][5][0] === '0 bis 15', 'Summe: alle sechs Stufen');
check(array_column($h['uhr']['bewerten'], 0) === ['1', '2', '3', '4', '5', '6'] && str_starts_with($h['uhr']['hinweis'], 'Ab 3: auffällig'), 'Uhrentest: Stufen und Grenze aus dem Score');
foreach ($h['uhr']['bewerten'] as $n => [, $text]) check(str_ends_with($datei('uhrentest-shulman')['felder'][0]['optionen'][$n]['text'], $text) && !preg_match('/^\d/', $text), "Uhrentest $n: Wortlaut");
check(count($h['alltag']['antworten']) === 10 && str_contains($h['alltag']['satz'], 'wirklich tut') && str_contains($h['uhr']['sagen'], '10 nach 11') && str_contains($h['tug']['sagen'], 'Stehen Sie auf'), 'Wortlaut der Anleitungen');

$m = Mappe::patient(['name' => 'Anna-Sophie Magdalena von Beispiel-Musterhausen zu Tannenberg', 'geburtsdatum' => '1941-02-03', 'nummer' => '77'], $t2);
$pdf = Geri::vorlage($m, [], $t2);
check(str_starts_with($pdf, '%PDF-') && str_contains($pdf, '%%EOF') && preg_match_all('~/Type /Page\b~', $pdf) === 1, 'Vorlage: eine Seite PDF');
preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $x);
$inhalt = implode("\n", array_map(static fn(string $t): string => (string)(@gzuncompress($t) ?: $t), $x[1]));
check(substr_count($inhalt, ' c') === 4 && preg_match('/RG 1\.6 w ([\d.]+) ([\d.]+) m/', $inhalt, $z) === 1 && abs(($z[1] - 595 / 2) * 2 / 72 * 2.54 - 13) < 0.1, 'ein Kreis mit 13 cm');
if (trim((string)shell_exec('command -v pdftotext')) !== '') {
    file_put_contents("$dir/uhr.pdf", $pdf);
    $text = trim((string)preg_replace('/\s+/u', ' ', (string)shell_exec('pdftotext -layout ' . escapeshellarg("$dir/uhr.pdf") . ' -')));
    $worte = static function (string $t): array { $w = preg_split('/\s+/u', trim($t)); sort($w); return $w; };
    check($worte($text) === $worte('Anna-Sophie Magdalena von Beispiel-Musterhausen zu Tannenberg geb. 03.02.1941 23.12.2027'), "nur Name, Geburtsdatum und Datum, Name nicht falsch getrennt: $text");
    $lesen = static function (string $pdf) use ($dir): string { file_put_contents("$dir/uhr.pdf", $pdf); return trim((string)preg_replace('/\s+/u', ' ', (string)shell_exec('pdftotext -layout ' . escapeshellarg("$dir/uhr.pdf") . ' -'))); };
    $text = $lesen(Pdf::uhrentest("Nguyễn-Ķēniņš, Žofie O\u{308}zlem (Łu\\cja) d’Été", '01.04.1943', '24.12.2026'));
    check(!str_contains($text, '?') && str_contains($text, 'Nguyen-Keninš, Žofie Özlem') && str_contains($text, 'd’Été') && str_contains($text, '(Lu\\cja)'), "Sonderzeichen im Namen lesbar, nie „?“: $text");
    $aufruf('uhr1', $t2);
    check(str_starts_with($lesen(Geri::vorlage(Mappe::patient(['kontext' => 'uhr1'], $t2), [], $t2)), 'Mustermann, Max '), 'aus T2med: Nachname, Vorname');
    // Sehr langer Name: bricht um, bleibt neben den Daten und über dem Kreis
    $lang = Pdf::uhrentest(trim(str_repeat('Wohlgemuth-Beispiel ', 4)), '01.04.1943', '24.12.2026');
    preg_match_all('/F2 13\.0 Tf 0 0 0 rg ([\d.]+) ([\d.]+) Td/', $lang, $orte);
    check(count($orte[2]) >= 2 && min(array_map('floatval', $orte[2])) > 842 / 2 + 65 * 72 / 25.4 + 20 && preg_match_all('~/Type /Page\b~', $lang) === 1, 'langer Name läuft nicht in den Kreis');
}
check($wirft(static fn() => Geri::vorlage($m, ['name' => 'Max Mustermann', 'geburtsdatum' => '1941-02-03'], $t2), 'nichts gedruckt'), 'Vorlage: Patient der Seite passt nicht mehr');
check($wirft(static fn() => Geri::vorlage(Mappe::patient(['name' => '']), [], $t2), 'Patienten wählen'), 'Vorlage nur mit Patient');
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Buero1', 'description' => 'Anmeldung', 'state' => 'bereit']]]));
$lp = [];
$mitDrucker = static function (string $rolle) use ($dir, &$lp): PraxisherzModul { return new PraxisherzModul('fragebogen', ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['buero' => $rolle]))], "$dir/verbindungen", "$dir/schluessel", "$dir/drucker.json",
    static function (array $args, string $daten) use (&$lp): array { $lp[] = [$args, $daten]; return ['code' => 0, 'output' => 'request id is Buero1-3 (1 file(s))']; }); };
check(Geri::drucker($mitDrucker('Buero1')) === 'Buero1' && Geri::drucker($mitDrucker('')) === '' && Geri::drucker($mitDrucker('Weg')) === '', 'gleich drucken nur mit zugeordnetem und eingerichtetem Drucker');
$mitDrucker('Buero1')->drucken('Buero1', $pdf, 'Uhrentest', ['media=A4']);
check($lp[0][1] === $pdf && !str_contains(implode(' ', $lp[0][0]), 'Beispiel'), 'Druckauftrag ohne Patientendaten im Titel');

echo "Fragebogen-Geri-Assessment: OK\n";
