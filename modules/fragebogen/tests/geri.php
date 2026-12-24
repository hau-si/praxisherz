<?php
declare(strict_types=1);
// Modul Fragebogen – Geri-Assessment: Vorbelegung vom letzten Mal, „Heute geprüft, alles unverändert“, ehrlicher Akteneintrag (bestätigt oder gemessen), Stürze,
// Rückgängig, Ablage nach der Frist, zweimal am selben Tag, falscher Patient, GDT ohne T2med-Kennung, Ziffer 03360, Start mit einem Klick. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Fhir, Geri, Mappe, Scores, Speicher, Start};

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
check($s['zuletzt'] === null && $s['heute'] === null && $s['vor'] === ['alltag' => []], 'erstes Mal: keine Vorbelegung');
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
check($s['vor']['stuerze'] === 0 && $s['zuletzt']['antworten']['stuerze'] === 1 && !isset($s['vor']['neu']), 'Stürze: vorbelegt „keiner seit dem letzten Mal“, die alte Zahl nur zum Ansehen');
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
check(Mappe::verlauf($k, $g2) === [] && Mappe::angaben($k, $g2) === [] && $stand($g2, $t2)['vor'] === ['alltag' => []], 'zwei Patienten per GDT: getrennte Mappen');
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

echo "Fragebogen-Geri-Assessment: OK\n";
