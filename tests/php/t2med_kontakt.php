<?php
declare(strict_types=1);
// „In T2med übernehmen?“: gemeinsamer Merker im Verzeichnis (Tabelle t2med_offen), Meldungen der Module und der Schritt „Übernehmen“ (\PraxisherzT2medKontakt)
// mit nachgestelltem T2med. Nur Handynummer und E-Mail, nur beim gleichen Patienten, Festnetz bleibt. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\Verzeichnis;

function wirft(callable $f, string $teil, string $msg): void {
    try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; }
    check(false, "$msg: keine Ausnahme");
}
$dir = tmpdir();
foreach (['spool', 'verb', 'key', 'austausch/kasse_telefon', 'gdt'] as $d) mkdir("$dir/$d", 0770, true);
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$meldungen = "$dir/spool"; Verzeichnis::$besitzerVon = static fn(): string => 'telefon';
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/spool"; PraxisherzUebergabe::$basis = "$dir/austausch";
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
const MAX = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
/** Als Basis (ph-core) arbeiten; Module lesen das Verzeichnis nur. */
$basis = static function (callable $f): mixed {
    Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    try { return $f(); } finally { Verzeichnis::zuruecksetzen(); }
};
$rid = $basis(static fn() => Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['030 1234580']], 'patient', 'Test'));
$offen = static fn(int $r = 0): array => $basis(static fn() => array_column(Verzeichnis::t2medOffen(Verzeichnis::eintrag($r ?: $rid)), 'wert', 'feld'));
$melden = static fn(array $m): string => $basis(static fn() => Verzeichnis::melden($m + ['format' => 1, 'patient' => MAX, 'wer' => 'Test', 'kontakt_bestaetigt' => true], 'telefon'));
$post = static fn(): array => $basis(static fn() => Verzeichnis::meldungen(['telefon']));
$verlauf = static fn(): string => $basis(static fn() => (string)json_encode(Verzeichnis::verlauf($rid), JSON_UNESCAPED_UNICODE));

// ---- Merker -------------------------------------------------------------------------------------------------------------
check($offen() === [], 'nur Festnetz: nichts zu fragen');
check($melden(['handy' => '0170 1234567', 'email' => 'max@example.org']) === 'ok' && $offen() === ['handy' => '+491701234567', 'email' => 'max@example.org'], 'geändert durch ein Modul: beides offen: ' . json_encode($offen()));
$melden(['handy' => '0170 1234568']);
check($offen()['handy'] === '+491701234568', 'neuer Wert ersetzt den früheren offenen');
$kenn = static fn(string $f, string $w): string => Verzeichnis::t2Kennung($f, $w);
check(!$basis(static fn() => Verzeichnis::t2medSetzen($rid, 'handy', $kenn('handy', '+491701234567'), 'nein', 'Anna')), 'Kennung eines überholten Werts gilt nicht');
wirft(static fn() => $basis(static fn() => Verzeichnis::t2medSetzen($rid, 'telefon', 'x', 'nein', 'Anna')), 'Unbekannter Schritt', 'Festnetz ist nie dabei');
$basis(static fn() => Verzeichnis::t2medSetzen($rid, 'handy', $kenn('handy', '+491701234568'), 'nein', 'Anna'));
check(array_keys($offen()) === ['email'] && str_contains($verlauf(), 'Handynummer nicht in T2med übernehmen'), '„Nein“ mit Vermerk im Verlauf: ' . $verlauf());
$melden(['handy' => '0170 1234569']); $melden(['handy' => '0170 1234568']); $melden(['t2med' => ['offen' => ['handy' => '0170 1234568']]]);
check(array_keys($offen()) === ['email'], 'für diesen Wert fragt nie wieder jemand, auch nicht nach Hin und Her oder auf Meldung');
$melden(['handy' => '0170 1234570']);
check($offen()['handy'] === '+491701234570', 'eine andere Nummer wird gefragt');
$basis(static fn() => Verzeichnis::t2medSetzen($rid, 'handy', $kenn('handy', '+491701234570'), 'erledigt', 'Anna'));
check(!isset($offen()['handy']), '„Erledigt“');
$basis(static fn() => Verzeichnis::t2medSetzen($rid, 'handy', $kenn('handy', '+491701234570'), '', 'Anna'));
check($offen()['handy'] === '+491701234570', 'Rückgängig');
$melden(['t2med' => ['steht' => ['handy' => ['0170 1234570'], 'email' => ['fremd@example.org']]]]);
check($offen() === ['email' => 'max@example.org'], 'steht in T2med: Frage verschwindet, andere Adresse zählt nicht');
$melden(['t2med' => ['offen' => ['handy' => '0179 9999999']]]);
check(!isset($offen()['handy']), 'nur, was im Verzeichnis gilt, kann offen sein');
$alt = $basis(static fn() => Verzeichnis::eintrag($rid));
check($alt['handy'] === '+491701234570' && $alt['einw'] === '', 'die Angaben zu T2med ändern sonst nichts, keine Einwilligung');
// ohne Patientennummer oder Geburtsdatum lässt sich in T2med nichts sicher zuordnen
$ohne = $basis(static fn() => Verzeichnis::speichern(0, ['nummer' => '', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '06.05.1980', 'tel' => ['0171 1111111'], 'email' => 'eva@example.org'], 'patient', 'Test'));
check($offen($ohne) === [], 'ohne Patientennummer keine Frage');
// eben gemeldet, noch nicht übernommen: Die Karte fragt nicht noch einmal
check(PraxisherzT2medKontakt::melden(MAX, ['steht' => ['email' => ['max@example.org']]], 'Test') && $offen() === [], 'wartende Meldung zählt schon');
$post();
check($offen() === [], 'und bleibt erledigt');
check(!PraxisherzT2medKontakt::melden(MAX, ['steht' => ['email' => []], 'nein' => ['handy' => '']], 'Test') && !glob("$dir/spool/*"), 'nichts zu melden: keine Datei');

// ---- Aufruf aus T2med: Steht der Wert dort schon, verschwindet die Frage von selbst -----------------------------------------
$melden(['email' => 'neu@example.org']);
PraxisherzPatienten::neu(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '', 'email' => 'alt@example.org', 'emails' => ['alt@example.org', 'NEU@example.org']], 'Aufruf aus T2med');
$post();
check($offen() === [], 'zweite Adresse in T2med genügt');
$melden(['email' => 'neu2@example.org']);
PraxisherzPatienten::neu(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '', 'email' => 'alt@example.org'], 'Aufruf aus T2med');
$post();
check($offen() === ['email' => 'neu2@example.org'], 'anderer Wert in T2med: Frage bleibt');

// ---- anKarte: Wer fragt? --------------------------------------------------------------------------------------------------
check(PraxisherzT2medKontakt::anKarte(MAX, ['handy' => '0170 1234570', 'email' => 'fremd@example.org'], 'Modul') === ['handy'], 'nur was im Verzeichnis gilt');
$post();
check(isset($offen()['handy']), 'als fehlend gemeldet');
check(PraxisherzT2medKontakt::anKarte(['geburtsdatum' => '1971-01-01'] + MAX, ['handy' => '0170 1234570'], 'Modul') === [], 'anderes Geburtsdatum: nein');
check(PraxisherzT2medKontakt::anKarte(MAX, ['handy' => '030 1234580'], 'Modul') === [], 'Festnetz: nein');
check(!PraxisherzT2medKontakt::erledigt(MAX, 'handy', '0170 1234570') && PraxisherzT2medKontakt::erledigt(MAX, 'handy', '0170 1234568'), 'schon beantwortet?');

// ---- Übernehmen ---------------------------------------------------------------------------------------------------------
final class KontaktFhir extends PraxisherzFhir {
    public array $puts = []; public array $lesen = []; public array $patient;
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
        if ($methode === 'PUT') { $this->puts[] = $body; $this->patient = $body; return ['status' => 200, 'body' => $body]; }
        $this->lesen[] = $token;
        return ['status' => 200, 'body' => str_contains($url, '?') ? ['resourceType' => 'Bundle', 'entry' => [['resource' => $this->patient]]] : $this->patient];
    }
}
$fhir = new KontaktFhir(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']);
$t2 = ['resourceType' => 'Patient', 'id' => 'p1', 'birthDate' => '1970-04-01', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']], 'meta' => ['versionId' => '7'],
    'identifier' => [['system' => PraxisherzFhir::NUMMER, 'value' => '4711'], ['system' => PraxisherzFhir::KONTEXT, 'value' => 'ctx-1']], 'telecom' => [['system' => 'phone', 'value' => '030 1234580', 'use' => 'home']]];
$fhir->patient = $t2;
file_put_contents("$dir/verb/telefon.json", '{}');
$k = static function (array $rechte) use ($dir): PraxisherzModul {
    return new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Muster', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['admin' => false, 'basis' => $rechte]))], "$dir/verb", "$dir/key");
};
$anna = $k(['patienten']);
check($anna->darfPatienten() && !$k([])->darfPatienten(), 'Recht aus dem Menü-Kopf');
$zugang = ['ctx-1' => 'tok-1', 'ctx-weg' => ''];
$wege = ['fhir' => static fn(): PraxisherzFhir => $fhir, 'zugang' => static fn(string $x): ?string => $zugang[$x] ?? null];
$in = ['feld' => 'handy', 'kennung' => $kenn('handy', '+491701234570'), 'kontext' => 'ctx-1'];
$tun = static fn(array $mehr = [], ?PraxisherzModul $m = null, array $p = MAX): string|array => PraxisherzT2medKontakt::uebernehmen($m ?? $anna, $wege, $p, $mehr + $in);
wirft(static fn() => $tun([], $k([])), 'fehlt das Recht', 'ohne Recht auf das Verzeichnis');
wirft(static fn() => $tun(['kennung' => 'falsch']), 'schon erledigt', 'falsche Kennung');
wirft(static fn() => $tun(['kennung' => ['x']]), 'schon erledigt', 'Kennung als Liste');
wirft(static fn() => $tun([], null, ['nummer' => '99'] + MAX), 'schon erledigt', 'fremder Patient');
wirft(static fn() => $tun(['kontext' => 'ctx-weg']), 'abgelaufen', 'Zugang abgelaufen');
wirft(static fn() => $tun(['kontext' => 'ctx-fremd']), 'abgelaufen', 'Aufruf einer anderen Person');
wirft(static fn() => $tun(['kontext' => 'a/b']), 'Kontext', 'Kontext geprüft');
wirft(static fn() => $tun(['kontext' => 'gdt-' . str_repeat('a', 32)]), 'per GDT', 'GDT hat keinen Zugang');
check($fhir->lesen === [] && $fhir->puts === [], 'bis hier keine Anfrage an T2med');
foreach ([['birthDate' => '1971-04-01'], ['identifier' => [['system' => PraxisherzFhir::NUMMER, 'value' => '4712'], ['system' => PraxisherzFhir::KONTEXT, 'value' => 'ctx-1']]], ['identifier' => [['system' => PraxisherzFhir::KONTEXT, 'value' => 'ctx-1']]]] as $anders) {
    $fhir->patient = $anders + $t2;
    wirft(static fn() => $tun(), 'anderer Patient', 'T2med nennt einen anderen Patienten');
}
check($fhir->puts === [] && !glob("$dir/spool/*"), 'dabei nichts geschrieben und nichts gemeldet');
$fhir->patient = $t2;
check($tun() === 'Handynummer in T2med eingetragen.' && count($fhir->puts) === 1, 'übernommen');
check(array_column($fhir->puts[0]['telecom'], 'value') === ['030 1234580', '0170 1234570'], 'Festnetz bleibt, Handynummer kommt dazu: ' . json_encode($fhir->puts[0]['telecom']));
check(!isset($offen()['handy']), 'Frage ist weg');
$post();
wirft(static fn() => $tun(), 'schon erledigt', 'zweiter Klick schreibt nicht noch einmal');
// Übergabe aus einem anderen Modul dieses Tabs (z. B. aus der Kasse geöffnet)
$code = PraxisherzUebergabe::schreiben('kasse', 'telefon', 'ctx-1', 'tok-kasse', time() + 3600);
$fhir->patient = ['telecom' => [['system' => 'email', 'value' => 'neu2@example.org']]] + $t2; $fhir->lesen = [];
check($tun(['feld' => 'email', 'kennung' => $kenn('email', 'neu2@example.org'), 'uebergabe' => $code, 'von' => 'kasse']) === 'E-Mail-Adresse stand in T2med schon so.' && $fhir->lesen[0] === 'tok-kasse' && count($fhir->puts) === 1, 'mit dem Zugang der Übergabe, nichts doppelt');
wirft(static fn() => $tun(['feld' => 'email', 'kennung' => $kenn('email', 'neu2@example.org'), 'uebergabe' => $code, 'von' => 'kasse']), 'erledigt', 'Übergabe gilt einmal');
$post();
check($offen() === [] && !str_contains((string)json_encode(glob("$dir/spool/*")), 'example'), 'alles erledigt');

// ---- Was wird in T2med ersetzt? Eine Handynummer nur durch eine Handynummer, bei mehreren kommt die neue dazu ------------------
$uebernehmen = static function (string $feld, string $wert, array $telecom) use ($melden, $fhir, $t2, $kenn, $tun, $post): array {
    $melden([$feld => $wert]);
    $fhir->patient = ['telecom' => $telecom] + $t2; $fhir->puts = [];
    $w = $feld === 'handy' ? Verzeichnis::handy($wert) : $wert;
    $t = $tun(['feld' => $feld, 'kennung' => $kenn($feld, $w)]); $post();
    return [$t, array_column($fhir->puts[0]['telecom'] ?? [], 'value')];
};
$tel = static fn(string ...$n): array => array_map(static fn(string $x): array => ['system' => str_contains($x, '@') ? 'email' : 'phone', 'value' => $x], $n);
[$t, $da] = $uebernehmen('handy', '0170 7770001', $tel('030 1234580', '0170 5550009', 'a@example.org'));
check($t === 'Handynummer in T2med eingetragen, bisher 0170 5550009.' && $da === ['030 1234580', '0170 7770001', 'a@example.org'], 'eine Handynummer: ersetzt und genannt: ' . json_encode([$t, $da]));
[$t, $da] = $uebernehmen('handy', '0170 7770002', $tel('0170 5550009', '030 1234580', '0171 5550008'));
check(str_contains($t, 'Die bisherigen stehen dort weiter') && $da === ['0170 5550009', '030 1234580', '0171 5550008', '0170 7770002'], 'zwei Handynummern: keine geht verloren: ' . json_encode([$t, $da]));
[$t, $da] = $uebernehmen('email', 'c@example.org', $tel('a@example.org', 'b@example.org'));
check($da === ['a@example.org', 'b@example.org', 'c@example.org'], 'zwei Adressen: keine geht verloren');
[$t, $da] = $uebernehmen('handy', '0170 7770003', $tel('+49 (0)170 777 0003'));
check($t === 'Handynummer stand in T2med schon so.' && $da === [], 'anders geschrieben ist dieselbe Nummer');
check($offen() === [], 'danach nichts offen: ' . json_encode($offen()));

// ---- Ohne Versionsnummer: Rückfrage an der Karte „In T2med steht: …. Ersetzen durch …?“ --------------------------------------
$melden(['handy' => '0170 7770005']);
$fhir->patient = ['meta' => [], 'telecom' => $tel('030 1234580', '0170 5550009')] + $t2; $fhir->puts = [];
$n = ['feld' => 'handy', 'kennung' => $kenn('handy', '+491707770005')];
$f1 = $tun($n);
check($f1 === ['frage' => ['satz' => 'In T2med steht: 0170 5550009. Ersetzen durch 0170 7770005?', 'alt' => '0170 5550009']] && $fhir->puts === [] && isset($offen()['handy']), 'gefragt, nichts geschrieben, Frage bleibt offen: ' . json_encode($f1));
check(isset($tun($n + ['wahl' => 'ersetzen'])['frage']) && isset($tun($n + ['wahl' => ['x'], 'alt' => '0170 5550009'])['frage']) && $fhir->puts === [], 'ohne den angezeigten Wert gilt keine Antwort');
$f2 = $tun($n + ['wahl' => 'ersetzen', 'alt' => '0170 1110001']);
check(str_starts_with($f2['frage']['satz'] ?? '', 'In T2med hat sich die Angabe inzwischen geändert.') && $f2['frage']['alt'] === '0170 5550009' && $fhir->puts === [], 'anderer Stand als angezeigt: noch einmal fragen');
check($tun($n + ['wahl' => 'ersetzen', 'alt' => '0170 5550009']) === 'Handynummer in T2med eingetragen, bisher 0170 5550009.' && array_column($fhir->patient['telecom'], 'value') === ['030 1234580', '0170 7770005'], '„Ersetzen“');
$post(); check($offen() === [], 'erledigt');
$melden(['handy' => '0170 7770006']);
check(str_contains((string)$tun(['kennung' => $kenn('handy', '+491707770006'), 'wahl' => 'zusatz', 'alt' => '0170 7770005'] + $n), 'Die bisherigen stehen dort weiter') && array_column($fhir->patient['telecom'], 'value') === ['030 1234580', '0170 7770005', '0170 7770006'], '„Zusätzlich eintragen“');
$post();

// ---- Die Nummer einer Auskunftsperson ist nie die neue Handynummer des Patienten (steht sie schon als solche da, fragt trotzdem niemand) ----
$melden(['handy' => '0170 7770004']);
check($offen() === ['handy' => '+491707770004'], 'neue Nummer: gefragt');
$tochter = $basis(static fn() => Verzeichnis::auskunftSpeichern($rid, 0, ['name' => 'Anna Beispiel', 'art' => 'kind', 'umfang' => 'alles', 'telefon' => '0170/777 0004'], 'Test'));
check($offen() === [] && $basis(static fn() => Verzeichnis::eintrag($rid)['handy']) === '+491707770004', 'dieselbe Nummer bei der Tochter: keine Frage mehr, der Eintrag bleibt');
wirft(static fn() => $tun(['feld' => 'handy', 'kennung' => $kenn('handy', '+491707770004')]), 'schon erledigt', 'auch eine offene Seite schreibt sie nicht nach T2med');
$basis(static fn() => Verzeichnis::auskunftLoeschen($rid, $tochter, 'Test'));
check($offen() === ['handy' => '+491707770004'], 'Auskunftsperson entfernt: wieder die eigene Nummer');
$melden(['t2med' => ['steht' => ['handy' => ['0170 7770004']]]]);

// ---- Löschen und ältere Basis -------------------------------------------------------------------------------------------
$melden(['email' => 'neu3@example.org']);
$basis(static fn() => Verzeichnis::entfernen($rid, 'Test'));
$db = new PDO('sqlite:' . Verzeichnis::datei());
check((int)$db->query("SELECT COUNT(*) FROM t2med_offen WHERE rid = $rid")->fetchColumn() === 0, 'mit dem Patienten verschwinden auch seine offenen Angaben');
$db = null;
PraxisherzPatienten::$ordner = "$dir/gibtsnicht"; Verzeichnis::zuruecksetzen();
check(PraxisherzT2medKontakt::anKarte(MAX, ['handy' => '0170 1234570'], 'Modul') === [] && !PraxisherzT2medKontakt::erledigt(MAX, 'handy', '0170 1234570'), 'ohne Verzeichnis: das Modul fragt selbst');
echo "t2med_kontakt ok\n";
