<?php
declare(strict_types=1);
// Modul telefon: Wiedervorlage eines Anliegens (nächster Praxistag, Ziel Arbeitsplatz/Person/alle, Reiter „Später“, Zahlen für Aufgaben). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-wv-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
mkdir("$dir/tasks", 0770);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks";
$personen = rawurlencode(json_encode([['l' => 'admin', 'n' => 'Anna Admin', 'r' => ['vorgaenge']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']]]));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_NAME' => 'Anna Admin', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31),
    'PRAXISHERZ_PERSONEN' => $personen, 'REQUEST_URI' => '/telefon/'], "$dir/verbindungen", "$dir/schluessel");

// ---- Praxistage: geschlossene Tage, Feiertage und Wochenende ohne Sprechzeiten werden übersprungen ----
$woche = ['mo' => ['08:00-12:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []];
// Montag, 21.12.2026: Dienstag geschlossen (Fortbildung), Feiertage 25./26.12.
$paket = ['format' => 1, 'woche' => ['sprech' => $woche], 'ereignisse' => [
    ['art' => 'zu', 'von' => '2026-12-22', 'bis' => '2026-12-22', 'stunden' => []],
    ['art' => 'feiertag', 'von' => '2026-12-25', 'bis' => '2026-12-25', 'stunden' => []],
    ['art' => 'zu', 'von' => '2026-12-28', 'bis' => '2026-12-28', 'stunden' => ['08:00-10:00']],     // nur stundenweise zu: bleibt Praxistag
    ['art' => 'sonder', 'von' => '2026-12-27', 'bis' => '2026-12-27', 'stunden' => []]]];             // Sonderöffnung am Sonntag
check(Wiedervorlage::naechster($paket, '2026-12-21') === '2026-12-23', 'Montag, Dienstag zu ⇒ Mittwoch: ' . Wiedervorlage::naechster($paket, '2026-12-21'));
check(Wiedervorlage::naechster($paket, '2026-12-24') === '2026-12-27', 'Feiertag und Samstag übersprungen, Sonderöffnung am Sonntag zählt');
check(Wiedervorlage::naechster($paket, '2026-12-27') === '2026-12-28', 'stundenweise Schließung bleibt Praxistag');
check(Wiedervorlage::naechster(null, '2026-12-18') === '2026-12-21', 'ohne Paket: Freitag ⇒ Montag');
check(Wiedervorlage::naechster($paket, '2026-12-21', 2) === '2026-12-24', 'übernächster Praxistag');
check(Wiedervorlage::naechsteWoche($paket, '2026-12-23') === '2026-12-28', 'nächste Woche = erster Praxistag ab Montag');
Wiedervorlage::$heute = '2026-12-21';
Wiedervorlage::$paket = $paket;
check(Wiedervorlage::knopfText('2026-12-22') === 'Morgen wieder vorlegen' && Wiedervorlage::knopfText('2026-12-23') === 'Übermorgen wieder vorlegen'
    && Wiedervorlage::knopfText('2026-12-24') === 'Am Do, 24.12. wieder vorlegen', 'Text des Knopfs');
$v = Wiedervorlage::vorschlaege($k);
check($v[0]['tag'] === '2026-12-23' && str_starts_with($v[0]['text'], 'Nächster Praxistag') && $v[1]['tag'] === '2026-12-24' && ($v[2]['tag'] ?? '') === '2026-12-28', 'Vorschläge: ' . json_encode($v));

// ---- Zwei erfundene Anliegen ----
Vorgaenge::schluesselSicherstellen($k);
$pub = "$dir/daten/kienzlefon/telepraxis-public.pem";
$py = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
    . ' from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
    . ' e.write_payload({"typ": "terminwunsch", "id": "+4930123456", "telefon": "+4930123456", "vorname": "Max", "nachname": "Mustermann", "grund": "Kontrolle",'
    . ' "_kienzlefon": {"vorgang_id": "20261221_081400_000001", "erstellt_am": "2026-12-21T08:14:00+01:00"}}, "20261221_081400_000001");'
    . ' e.write_payload({"typ": "rezeptbestellung", "id": "+4930123457", "telefon": "+4930123457", "vorname": "Erika", "nachname": "Beispiel", "medikamente": "Ibuprofen",'
    . ' "_kienzlefon": {"vorgang_id": "20261221_091500_000002", "erstellt_am": "2026-12-21T09:15:00+01:00"}}, "20261221_091500_000002")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Anliegen angelegt: ' . implode("\n", $aus));
[$a, $b] = ['20261221_081400_000001', '20261221_091500_000002'];
check(count(Vorgaenge::liste($k, 'neu')) === 2 && Vorgaenge::anzahl()['spaeter'] === 0, 'zwei neue Anliegen');

// ---- Setzen: Ziel Arbeitsplatz aus Aufgaben ----
file_put_contents("$dir/tasks/plaetze.json", json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Anmeldung'], ['id' => 4, 'name' => 'Labor']]]));
check(Wiedervorlage::plaetze() === [['id' => 3, 'name' => 'Anmeldung'], ['id' => 4, 'name' => 'Labor']], 'Arbeitsplätze aus Aufgaben');
wirft(fn() => Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-21']), 'heute nicht', 'nach heute');
wirft(fn() => Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-23', 'fuer' => 'p:9']), 'unbekannter Platz', 'Arbeitsplatz');
wirft(fn() => Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-23', 'fuer' => 'u:niemand']), 'unbekannte Person', 'Person');
wirft(fn() => Wiedervorlage::setzen($k, $a, ['tag' => '2027-12-23']), 'zu weit', 'Tage');
$m = Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-23', 'fuer' => 'p:3', 'notiz' => 'Mo nicht erreicht']);
check(str_contains($m, 'übermorgen für Anmeldung'), 'Meldung: ' . $m);
$st = Vorgaenge::stand($a);
check($st['wv']['tag'] === '2026-12-23' && $st['wv']['fuer'] === 'p:3' && $st['wv']['fuer_name'] === 'Anmeldung' && !str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.stand.json"), 'erreicht'),
    'Stand ohne Notiz: ' . json_encode($st['wv']));
check(str_contains(json_encode(Vorgaenge::kommentare($k, $a), JSON_UNESCAPED_UNICODE), 'Mo nicht erreicht'), 'Notiz verschlüsselt im Verlauf');
check(Wiedervorlage::wahl('admin') === 'p:3', 'Ziel gemerkt');
// Reiter: bis zum Tag unter „Später“, nicht unter „Neu“
check(array_column(Vorgaenge::liste($k, 'neu'), 'id') === [$b] && array_column(Vorgaenge::liste($k, 'spaeter'), 'id') === [$a] && Vorgaenge::anzahl()['spaeter'] === 1 && Vorgaenge::anzahl()['neu'] === 1,
    'Später: ' . json_encode(Vorgaenge::anzahl()));
check(count(Vorgaenge::liste($k, 'offen')) === 2, '„offen“ enthält auch Wiedervorlagen (Aktionen finden sie)');
// Zahlen für Aufgaben: nur Tag, Ziel, Zahl
$f = json_decode((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), true);
check($f === ['format' => 1, 'eintraege' => [['ab' => '2026-12-23', 'fuer' => 'p:3', 'art' => 'wiedervorlage', 'n' => 1]]], 'Zahlen für Aufgaben: ' . json_encode($f));
check(!preg_match('/Muster|Beispiel|0301234/', (string)file_get_contents("$dir/tasks/fuer-aufgaben.json")), 'keine Patientendaten an Aufgaben');
// Am Tag: zurück in „Neu“, mit Marke, vor den anderen
Wiedervorlage::$heute = '2026-12-23';
check(array_column(Vorgaenge::liste($k, 'neu'), 'id') === [$a, $b] && Vorgaenge::anzahl()['spaeter'] === 0 && Wiedervorlage::faellig(Vorgaenge::stand($a)), 'am Tag wieder in „Neu“, zuerst');
Wiedervorlage::$heute = '2026-12-21';
// Neu setzen ersetzt, aufheben entfernt
Wiedervorlage::setzen($k, $a, ['wann' => 'datum', 'datum' => '28.12.2026', 'fuer' => 'u:admin']);
check(Vorgaenge::stand($a)['wv']['tag'] === '2026-12-28' && Vorgaenge::stand($a)['wv']['fuer_name'] === 'Anna Admin', 'Datum von Hand, nur ich');
Wiedervorlage::setzen($k, $b, ['tag' => '2026-12-23', 'fuer' => 'person', 'person' => 'carla']);
check(Vorgaenge::stand($b)['wv']['fuer'] === 'u:carla' && Vorgaenge::stand($b)['wv']['fuer_name'] === 'Carla Muster', 'andere Person');
$f = json_decode((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), true);
check(count($f['eintraege']) === 2 && $f['eintraege'][0]['fuer'] === 'u:carla' && $f['eintraege'][1]['fuer'] === 'u:admin', 'Zahlen je Ziel: ' . json_encode($f));
Wiedervorlage::aufheben($k, $a);
check(Vorgaenge::stand($a)['wv'] === null && str_contains(json_encode(Vorgaenge::kommentare($k, $a), JSON_UNESCAPED_UNICODE), 'aufgehoben'), 'aufgehoben');
// Erledigt: Wiedervorlage endet, Zahl verschwindet
Vorgaenge::erledigen($k, $b);
check(Vorgaenge::stand($b, 'erledigt')['wv'] === null && json_decode((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), true)['eintraege'] === [], 'erledigt beendet die Wiedervorlage');
wirft(fn() => Wiedervorlage::setzen($k, $b, ['tag' => '2026-12-23']), 'erledigtes nicht', 'offene');
// Ohne Modul Aufgaben: keine Plätze, nichts gemeldet, Wiedervorlage geht trotzdem
Wiedervorlage::$austausch = "$dir/gibts-nicht";
check(Wiedervorlage::plaetze() === [], 'ohne Aufgaben keine Plätze');
Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-23']);
check(Vorgaenge::stand($a)['wv']['fuer'] === '' && !is_dir("$dir/gibts-nicht"), 'ohne Aufgaben: für alle, kein Ordner angelegt');
wirft(fn() => Wiedervorlage::setzen($k, $a, ['tag' => '2026-12-23', 'fuer' => 'p:3']), 'Platz ohne Aufgaben', 'Arbeitsplatz');
echo "wiedervorlage.php: alles in Ordnung\n";
