<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: KI-Zusammenfassung (src/Ki.php) und Einstellungen des einfachen Ablaufs (src/Einfach.php). Nur erfundene Daten;
// der KI-Dienst der Basis ist nachgestellt (PraxisherzModul::$kiNachbau), es geht nichts ins Internet.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Akte, Anlage, Ansicht, EinstAnsicht, Einfach, Ki, Stimmprobe, Vorgaenge, Welle};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-ki-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
mkdir("$dir/verbindungen", 0700);
// KI-Anbieter, wie die Basis sie an das Modul verteilt: nie Adresse oder Schlüssel
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bereit' => true],
    ['id' => '0a0a0a0a', 'name' => 'OpenAI', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'bereit' => true],
    ['id' => '0b0b0b0b', 'name' => 'IONOS', 'art' => 'ionos', 'extern' => true, 'modell' => 'meta-llama/Llama-3.3-70B-Instruct', 'modell_ton' => '', 'bereit' => false]]]]));
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
$server = ['PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_NAME' => 'Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31), 'REQUEST_URI' => '/telefon/einstellungen'];
$k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;

// ---- Einstellungen: je Aufgabe ein Anbieter der Basis; extern nur mit Zustimmung im Modul ----
check(!Ki::an() && Ki::laden()['zusammen'] === '' && Ki::laden()['umwandeln'] === '', 'Vorgabe aus');
file_put_contents("$dir/daten/ki.json", json_encode(['anbieter' => 'openai', 'url' => '', 'schluessel' => 'x', 'modell_text' => 'gpt-4.1-mini', 'automatisch' => 'beides', 'auto_seit' => 5]));
check(!Ki::an(), 'Einstellungen der früheren Fassung (eigener Schlüssel im Modul): KI bleibt aus, bis ein Anbieter der Basis gewählt ist');
unlink("$dir/daten/ki.json");
wirft(fn() => Ki::speichern($k, ['zusammen' => 'ffffffff']), 'unbekannter Anbieter', 'eingerichteten');
wirft(fn() => Ki::speichern($k, ['zusammen' => '0a0a0a0a']), 'extern nur mit Zustimmung', 'zustimmen');
check(!Ki::an(), 'Ohne Zustimmung bleibt die KI aus');
$m = Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'ton' => 'lokal']);
check($m === 'Gespeichert.' && Ki::zusammenAn() && !Ki::umwandelnAn() && Ki::laden()['zugestimmt'] === null, 'Eigener Server ohne Zustimmung');
wirft(fn() => Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => 'a1b2c3d4']), 'Umwandeln braucht ein Modell für Aufnahmen', 'Modell für die Umwandlung');
wirft(fn() => Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'ton' => 'anbieter']), 'Aufnahme schicken braucht einen Anbieter zum Umwandeln', 'Aufnahmen in Text umwandeln');
// Zwei Aufgaben, zwei Anbieter: Zusammenfassen im Praxisnetz, Umwandeln extern
$m = Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a', 'datenschutz' => '1', 'ton' => 'lokal']);
$e = Ki::laden();
check(str_contains($m, 'Zustimmung') && ($e['zugestimmt']['von'] ?? '') === 'admin' && ($e['zugestimmt']['name'] ?? '') === 'Erika Beispiel' && $e['zugestimmt']['anbieter'] === ['0a0a0a0a'] && $e['zugestimmt']['namen'] === ['OpenAI'], 'Zustimmung mit Name, Zeit und Anbieter');
check(Ki::zusammenAn() && Ki::umwandelnAn(), 'beide Aufgaben bereit');
check(!str_contains((string)file_get_contents("$dir/daten/ki.json"), 'http') && !str_contains((string)file_get_contents("$dir/daten/ki.json"), 'schluessel'), 'Das Modul speichert weder Adresse noch Schlüssel');
Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'umwandeln' => '0a0a0a0a', 'modell_text' => 'gpt-4.1-mini']);
check(Ki::laden()['modell_text'] === 'gpt-4.1-mini' && is_array(Ki::laden()['zugestimmt']), 'gleicher externer Anbieter: Zustimmung bleibt');
wirft(fn() => Ki::speichern($k, ['zusammen' => '0b0b0b0b', 'umwandeln' => '0a0a0a0a']), 'weiterer externer Anbieter = neue Zustimmung', 'zustimmen');
Ki::speichern($k, ['zusammen' => '0b0b0b0b', 'umwandeln' => '0a0a0a0a', 'datenschutz' => '1']);
$z = Ki::zustand();
check(!$z['zusammen'] && $z['umwandeln'] && str_contains($z['grund'], 'in der Basis noch nicht bestätigt'), 'in der Basis nicht bestätigter Anbieter: nur diese Aufgabe ruht');
wirft(fn() => Ki::zusammenfassen($k, 'x'), 'nicht bereite Aufgabe sendet nichts', 'noch nicht bestätigt');
wirft(fn() => Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'prompt' => str_repeat('x', Ki::MAX_PROMPT + 1)]), 'Prompt-Länge', 'höchstens');
wirft(fn() => Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'modell_text' => 'gpt 4; rm']), 'Modellname geprüft', 'Modell');
Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'umwandeln' => '0a0a0a0a', 'modell_text' => 'gpt-4.1', 'ton' => 'lokal']);

// ---- Seite: Anbieter der Basis zur Wahl, Warnung sichtbar, keine Zugangsdaten ----
Ansicht::$cfg = Anlage::laden();
Ansicht::$admin = true;
Ansicht::$bereich = 'ki';
$html = EinstAnsicht::einstellungen(Anlage::laden(), [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($html, 'Auftragsverarbeitung') && str_contains($html, 'Zugestimmt von Erika Beispiel') && str_contains($html, 'KI-Server (im Praxisnetz)') && str_contains($html, 'OpenAI (extern)'), 'Anbieter und Hinweise auf der Seite');
check(str_contains($html, 'name="zusammen"') && str_contains($html, 'name="umwandeln"') && str_contains($html, '/verwaltung/verbindungen?v=ki') && !str_contains($html, 'name="schluessel"') && !str_contains($html, 'name="url"'), 'je Aufgabe eine Auswahl, keine Zugangsdaten im Modul');

// ---- Zusammenfassen: nur das Anliegen geht hinaus ----
Vorgaenge::schluesselSicherstellen($k);
$pub = "$dir/daten/kienzlefon/telepraxis-public.pem";
$py = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
    . ' from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
    . ' e.write_payload({"typ": "sonstiges", "id": "+4930123456", "telefon": "+4930123456", "vorname": "Max", "nachname": "Mustermann", "geburtsdatum": "1. April 1970",'
    . ' "anliegen": "Ich brauche Ramipril 5 mg, 100 Stück.", "_kienzlefon": {"vorgang_id": "20261210_091400_000001", "ivr_kategorie": "rezept_ueberweisung",'
    . ' "erstellt_am": "2026-12-10T09:14:00+01:00", "audio": []}}, "20261210_091400_000001")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Kienzlefon verschlüsselt: ' . implode("\n", $aus));
$v = Vorgaenge::liste($k)[0];
check(Vorgaenge::typText($v) === 'Rezept/Überweisung', 'Art des einfachen Ablaufs: ' . Vorgaenge::typText($v));
$gesendet = [];
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$gesendet): string {
    $gesendet[] = [$auftrag, $ton];
    return $auftrag['art'] === 'ton' ? 'Ich brauche eine Überweisung zur Kardiologie.' : 'Rezept für Ramipril 5 mg, 100 Stück. Nicht dringend.';
};
$text = Ki::zusammenfassen($k, '20261210_091400_000001');
check($text === 'Rezept für Ramipril 5 mg, 100 Stück. Nicht dringend.' && count($gesendet) === 1, 'Zusammenfassung');
$a = $gesendet[0][0];
$alles = json_encode($a, JSON_UNESCAPED_UNICODE);
check($a['art'] === 'text' && $a['anbieter'] === '0a0a0a0a' && $a['modell'] === 'gpt-4.1' && $a['anweisung'] === Ki::PROMPT . Ki::DRINGEND_ANWEISUNG && str_contains($a['text'], 'Ramipril') && str_contains($a['text'], 'Rezept/Überweisung'), 'Anliegen und Anweisung an den gewählten Anbieter');
foreach (['Max', 'Mustermann', '1970', '123456'] as $geheim) check(!str_contains($alles, $geheim), "Keine Patientendaten hinaus ($geheim)");
$v = Vorgaenge::liste($k)[0];
$kom = end($v['kommentare']);
check(($kom['art'] ?? '') === 'ki' && $kom['text'] === $text && $kom['name'] === 'KI', 'Ergebnis als Kommentar');
check(!str_contains((string)@file_get_contents(glob("$dir/daten/kienzlefon/vorgaenge/*.kommentare")[0] ?? ''), 'Ramipril'), 'Kommentar verschlüsselt');
check(Vorgaenge::liste($k)[0]['stand']['dringend'] === false, '„Nicht dringend“ markiert nicht');
// Von der KI als dringend erkannt: Anliegen wird dringend markiert
PraxisherzModul::$kiNachbau = fn() => '**DRINGEND:** Blutdruckmittel ist heute aus, Patient hat Kopfschmerzen.';
Ki::zusammenfassen($k, '20261210_091400_000001');
check(Vorgaenge::liste($k)[0]['stand']['dringend'] === true, 'Dringend von der KI erkannt und markiert');
foreach (['DRINGEND: x' => true, "\u{26A0}\u{FE0F} Dringend – Rückruf" => true, 'Nicht dringend.' => false, 'Rezept, dringend erbeten' => false] as $t => $soll) check(Ki::dringend($t) === $soll, "dringend erkennen: $t");
Vorgaenge::dringend('20261210_091400_000001', false);
// Fehler des Anbieters: Meldung ohne Inhalte
PraxisherzModul::$kiNachbau = fn() => throw new RuntimeException('Die KI hat nicht geantwortet (HTTP 401): Incorrect API key provided');
try { Ki::zusammenfassen($k, '20261210_091400_000001'); check(false, 'Fehler erwartet'); }
catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'HTTP 401') && str_contains($e->getMessage(), 'Incorrect API key'), 'Fehlermeldung: ' . $e->getMessage()); }
// ---- Mit KI in Text umwandeln: nur die Aufnahme des Anliegens, nie die des Namens ----
$py2 = str_replace(['"audio": []', '20261210_091400_000001'], ['"audio": [{"feld": "nachname", "datei": "name.wav"}, {"feld": "anliegen", "datei": "anliegen.wav"}]', '20261210_091500_000002'], $py);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py2, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Zweites Anliegen: ' . implode("\n", $aus));
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/name.wav", 'RIFF-name');
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/anliegen.wav", 'RIFF-anliegen');
$gesendet = [];
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$gesendet): string {
    $gesendet[] = [$auftrag, $ton];
    return $auftrag['art'] === 'ton' ? 'Ich brauche eine Überweisung zur Kardiologie.' : 'Auto-Zusammenfassung.';
};
$t = Ki::inText($k, '20261210_091500_000002');
check($t === 'Ich brauche eine Überweisung zur Kardiologie.' && count($gesendet) === 1 && $gesendet[0][0]['art'] === 'ton' && $gesendet[0][0]['anbieter'] === '0a0a0a0a', 'Nur eine Aufnahme umgewandelt');
check($gesendet[0][1] === "$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/anliegen.wav", 'Aufnahme des Anliegens, nicht des Namens');
$v2 = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20261210_091500_000002'))[0];
$kom = end($v2['kommentare']);
check(($kom['art'] ?? '') === 'kitext' && $kom['text'] === $t, 'KI-Text als Kommentar');
$html = (new ReflectionMethod(Ansicht::class, 'anliegen'))->invoke(null, $v2, 'offen', ['csrf' => 'c' . str_repeat('0', 31), 'ich' => 'admin']);
check(!str_contains($html, 'value="vorgang-ki-text"') && str_contains($html, 'value="vorgang-ki"') && str_contains($html, 'Ich brauche eine Überweisung zur Kardiologie.') && !str_contains($html, 'KI-Text: ') && !str_contains($html, 'gpt-') && !str_contains($html, 'OpenAI'), 'KI-Text bei der Aufnahme, kein zweiter Knopf, ohne Namen der KI');
check(($kom['dateien']['anliegen.wav'] ?? '') === $t, 'Text je Aufnahme gemerkt');
wirft(fn() => Ki::inText($k, '20261210_091400_000001'), 'Ohne Aufnahme', 'keine Aufnahme');
// Mit Einstellung „namen“ (Wunsch des Nutzers 16.12.2026): auch die Namensaufnahme, und der Name geht in die Zusammenfassung
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a', 'namen' => '1']);
$py6 = str_replace('20261210_091500_000002', '20261210_091520_000006', $py2);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py6, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091520_000006/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091520_000006/audio/name.wav", 'RIFF-name');
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091520_000006/audio/anliegen.wav", 'RIFF-anliegen');
check(Ki::laden()['namen'] === true, 'Einstellung namen');
$gesendet = [];
PraxisherzModul::$kiNachbau = function (array $a, ?string $ton) use (&$gesendet): string {
    $gesendet[] = [$a, $ton];
    return $a['art'] === 'ton' ? (str_ends_with((string)$ton, 'name.wav') ? 'Max Mustermann.' : 'Überweisung Kardiologie.') : 'Zusammenfassung.';
};
Ki::inText($k, '20261210_091520_000006');
check(count($gesendet) === 2, 'Name mit umgewandelt');
$v2 = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20261210_091520_000006'))[0];
check(Ki::anrufer($v2) === 'Max Mustermann' && $v2['daten']['vorname'] === 'Max', 'Name aus dem KI-Text in der Liste');
$gesendet = [];
Ki::zusammenfassen($k, '20261210_091520_000006');
$auftrag = $gesendet[0][0];
check($auftrag['art'] === 'text' && str_contains($auftrag['text'], 'Name des Anrufers: Max Mustermann') && str_contains($auftrag['anweisung'], Ki::NAME_ERLAUBT), 'Name in der Zusammenfassung');
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a']);
$gesendet = [];
Ki::zusammenfassen($k, '20261210_091520_000006');
check(!str_contains($gesendet[0][0]['text'], 'Max') && !str_contains($gesendet[0][0]['anweisung'], Ki::NAME_ERLAUBT), 'ohne Einstellung kein Name');
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$gesendet): string {
    $gesendet[] = [$auftrag, $ton];
    return $auftrag['art'] === 'ton' ? 'Ich brauche eine Überweisung zur Kardiologie.' : 'Auto-Zusammenfassung.';
};
// Die Zusammenfassung lässt die Aufnahme vorher umwandeln, wenn so eingestellt
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a', 'ton' => 'anbieter']);
$py5 = str_replace('20261210_091500_000002', '20261210_091550_000005', $py2);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py5, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091550_000005/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091550_000005/audio/anliegen.wav", 'RIFF-anliegen');
$gesendet = [];
Ki::zusammenfassen($k, '20261210_091550_000005');
check(array_map(fn($g) => [$g[0]['art'], $g[0]['anbieter']], $gesendet) === [['ton', '0a0a0a0a'], ['text', 'a1b2c3d4']] && str_contains($gesendet[1][0]['text'], 'Überweisung zur Kardiologie'), 'erst umwandeln (extern), dann zusammenfassen (Praxisnetz)');
// ---- Automatisch ----
wirft(fn() => Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'automatisch' => 'text']), 'Text ohne Anbieter', 'Aufnahmen in Text umwandeln');
wirft(fn() => Ki::speichern($k, ['umwandeln' => '0a0a0a0a', 'automatisch' => 'beides']), 'Zusammenfassen ohne Anbieter', 'Anliegen zusammenfassen');
Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'umwandeln' => '0a0a0a0a', 'automatisch' => 'beides']);
$seit = Ki::laden()['auto_seit'];
check($seit > 0 && is_file(Ki::autoMarke()), 'Automatisch an: Zeitpunkt und Marke');
Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'umwandeln' => '0a0a0a0a', 'automatisch' => 'beides']);
check(Ki::laden()['auto_seit'] === $seit, 'Zeitpunkt bleibt beim erneuten Speichern');
$gesendet = [];
$arten = function () use (&$gesendet) { return array_map(fn($g) => $g[0]['art'], $gesendet); };
check(Ki::automatisch($k) === [0, 0] && $gesendet === [], 'Bestand (vor dem Einschalten) geht nicht automatisch hinaus');
// Einschalten liegt vor den Anliegen (Dezember 2026, 09:00)
$roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
$roh['auto_seit'] = strtotime('2026-12-10T09:00:00+01:00');
file_put_contents("$dir/daten/ki.json", json_encode($roh));
// Anliegen 1 und 5 haben schon eine Zusammenfassung, Anliegen 2 den KI-Text: es fehlen die Zusammenfassung von 2 und der KI-Text von 5
$r = Ki::automatisch($k);
check($r === [2, 0] && in_array($arten(), [['text', 'ton'], ['ton', 'text']], true), 'Nur Fehlendes: ' . json_encode($arten()));
// Neues Anliegen mit Aufnahme: Text und Zusammenfassung
$py4 = str_replace('20261210_091500_000002', '20261210_091700_000004', $py2);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py4, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091700_000004/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091700_000004/audio/anliegen.wav", 'RIFF-anliegen');
$gesendet = [];
check(Ki::automatisch($k) === [2, 0] && $arten() === ['ton', 'text'], 'Text und Zusammenfassung: ' . json_encode($arten()));
$gesendet = [];
check(Ki::automatisch($k) === [0, 0] && $gesendet === [], 'Erledigtes nicht noch einmal');
// Ein kurzer Satz bekommt von selbst nur die Prüfung auf Dringlichkeit; die Zusammenfassung gibt es von Hand über „Mehr“ (Wunsch des Nutzers 21.12.2026)
$v4 = Vorgaenge::eins($k, '20261210_091700_000004');
check(Akte::kiKommentar($v4, 'ki') === null && Akte::kiKommentar($v4, 'kidring') !== null, 'kurzer Text: keine Zusammenfassung von selbst');
Ki::zusammenfassen($k, '20261210_091700_000004');
$gesendet = [];
// Neues Anliegen: erst ist die KI der Basis beschäftigt (kein Fehlversuch), dann Fehler mit Pause
$py3 = str_replace('20261210_091400_000001', '20261210_091600_000003', $py);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py3, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
$t0 = time();
PraxisherzModul::$kiNachbau = fn() => throw new RuntimeException('Die KI ist gerade beschäftigt oder antwortet nicht; bitte später erneut versuchen.');
check(Ki::automatisch($k, $t0) === [0, 0] && Ki::automatisch($k, $t0 + 1) === [0, 0] && !str_contains((string)file_get_contents("$dir/daten/ki-auto.json"), '000003'), 'KI beschäftigt: später weiter, kein Fehlversuch');
PraxisherzModul::$kiNachbau = fn() => throw new RuntimeException('Die KI hat nicht geantwortet (HTTP 401): Missing scopes');
check(Ki::automatisch($k, $t0) === [0, 1] && Ki::automatisch($k, $t0 + 10) === [0, 0], 'Fehler, dann Pause');
check(Ki::automatisch($k, $t0 + Ki::AUTO_PAUSE) === [0, 1] && Ki::automatisch($k, $t0 + 2 * Ki::AUTO_PAUSE) === [0, 1]
    && Ki::automatisch($k, $t0 + 3 * Ki::AUTO_PAUSE) === [0, 0], 'Höchstens drei Versuche');
check(!str_contains((string)file_get_contents("$dir/daten/ki-auto.json"), 'Missing'), 'Stand ohne Meldungstexte');
Ki::speichern($k, ['zusammen' => '0a0a0a0a', 'umwandeln' => '0a0a0a0a', 'automatisch' => '']);
check(!is_file(Ki::autoMarke()) && Ki::laden()['auto_seit'] === 0, 'Automatisch aus: Marke weg');
// Aus: kein Versand
Ki::speichern($k, []);
wirft(fn() => Ki::zusammenfassen($k, '20261210_091400_000001'), 'Aus = nichts senden', 'keine KI gewählt');
wirft(fn() => Ki::inText($k, '20261210_091500_000002'), 'Aus = nichts umwandeln', 'keine KI gewählt');

// ---- Teile: Aufnahmen nur der Anliegenfelder ----
$teile = Ki::teile(['id' => 'x', 'daten' => ['vorname' => 'Max', 'grund' => 'Kontrolle', 'anliegen_liste' => [['typ' => 'termin', 'grund' => 'Impfung', 'nachname' => 'Mustermann']]]], 'lokal');
check(array_column($teile, 'text') === ['Kontrolle', 'Impfung'], 'Nur Anliegenfelder: ' . json_encode($teile));

// ---- Einfacher Ablauf: Einstellungen aus dem Formular ----
$cfg = Anlage::laden();
check(Einfach::einstellungen($cfg)['an'] && Einfach::einstellungen($cfg)['tasten'] === Einfach::TASTEN, 'Vorgabe: einfach an, Tasten 1/2/3/9');
$cfg = Einfach::speichern($cfg, ['taste' => ['praxis' => '', 'fach' => '0'], 'text' => ['danke' => "Vielen\nDank!", 'name' => Einfach::TEXTE['name'][1], 'unbekannt' => 'x']]);
$e = Einfach::einstellungen($cfg);
check($e['tasten'] === ['rezept' => '1', 'termin' => '2', 'praxis' => '', 'fach' => '0'] && $e['texte'] === ['danke' => 'Vielen Dank!'], 'Tasten und Texte: ' . json_encode($e));
wirft(fn() => Einfach::speichern($cfg, ['taste' => ['termin' => '1']]), 'Taste doppelt', 'nur einmal');
wirft(fn() => Einfach::speichern($cfg, ['taste' => ['rezept' => '', 'termin' => '']]), 'Rezept oder Termin nötig', 'Mindestens');
wirft(fn() => Einfach::speichern($cfg, ['taste' => ['rezept' => '*']]), 'Nur Ziffern', 'Ziffer');
check(!Einfach::einstellungen(Einfach::speichern($cfg, ['ablauf' => 'ausfuehrlich']))['an'], 'Zurück auf ausführlich');
$cfg = Einfach::speichern($cfg, ['text' => ['danke' => '']]);
check(Einfach::einstellungen($cfg)['texte'] === [], 'Leer = Vorgabe');

// ---- Google-Stimme: Auswahl und Hörprobe (nachgestellt, nur der feste Satz geht hinaus) ----
check(count(Stimmprobe::STIMMEN) === 30 && isset(Stimmprobe::auswahl('')[Stimmprobe::VORGABE]), '30 Stimmen mit Vorgabe');
check(array_key_first(Stimmprobe::auswahl('de-DE-Neural2-B')) === 'de-DE-Neural2-B', 'Eigene Stimme bleibt wählbar');
wirft(fn() => Stimmprobe::mp3($k, 'de-DE-Chirp3-HD-Kore', '1'), 'Ohne Schlüssel keine Probe', 'Google-API-Schlüssel');
wirft(fn() => Stimmprobe::mp3($k, '../x', '1'), 'Stimme geprüft', 'Stimme');
wirft(fn() => Stimmprobe::mp3($k, 'de-DE-Chirp3-HD-Kore', '5'), 'Tempo geprüft', 'Sprechtempo');
$roh = json_decode((string)@file_get_contents("$dir/daten/anlage.json"), true) ?: [];
$roh['kienzlefon']['google']['schluessel'] = $k->verschluesseln('AIza-nurtest-123', 'google');
file_put_contents("$dir/daten/anlage.json", json_encode($roh));
$anfragen = [];
Stimmprobe::$http = function (string $url, array $kopf, string $koerper) use (&$anfragen): array {
    $anfragen[] = [$url, $kopf, json_decode($koerper, true)];
    return [200, json_encode(['audioContent' => base64_encode(str_repeat('ID3', 100))])];
};
$mp3 = Stimmprobe::mp3($k, 'de-DE-Chirp3-HD-Kore', '1,1');
$a = $anfragen[0] ?? null;
check($mp3 === str_repeat('ID3', 100) && $a[0] === Stimmprobe::URL && in_array('X-Goog-Api-Key: AIza-nurtest-123', $a[1], true)
    && $a[2]['input']['text'] === Stimmprobe::SATZ && $a[2]['voice']['name'] === 'de-DE-Chirp3-HD-Kore' && $a[2]['audioConfig']['speakingRate'] === 1.1, 'Anfrage an Google: ' . json_encode($a));
Stimmprobe::mp3($k, 'de-DE-Chirp3-HD-Kore', '1.10');
check(count($anfragen) === 1 && (fileperms("$dir/daten/stimmproben/de-DE-Chirp3-HD-Kore-1.10.mp3") & 0777) === 0600, 'Zweites Mal aus dem Zwischenspeicher');
Stimmprobe::$http = fn() => [403, json_encode(['error' => ['message' => 'API key not valid']])];
try { Stimmprobe::mp3($k, 'de-DE-Chirp3-HD-Puck', ''); check(false, 'Fehler erwartet'); }
catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'HTTP 403') && str_contains($e->getMessage(), 'API key not valid') && !str_contains($e->getMessage(), 'AIza'), 'Fehlermeldung ohne Schlüssel'); }
check(!is_file("$dir/daten/stimmproben/de-DE-Chirp3-HD-Puck-0.93.mp3"), 'Fehler wird nicht gespeichert');

// ---- Entwurf B: Lautstärkekurve, Name in einer Aufnahme, Akteneintrag zum Auswählen ----
$wav = static function (int $art, int $bits, string $proben, int $rate = 8000): string {
    $block = $bits / 8;
    return 'RIFF' . pack('V', 36 + strlen($proben)) . 'WAVEfmt ' . pack('VvvVVvv', 16, $art, 1, $rate, $rate * $block, $block, $bits) . 'data' . pack('V', strlen($proben)) . $proben;
};
$leise = str_repeat(pack('s', 100), 8000);
$laut = str_repeat(pack('s', 20000) . pack('s', -20000), 4000);
file_put_contents("$dir/t16.wav", $wav(1, 16, $leise . $laut));
$w = Welle::lesen("$dir/t16.wav", 10);
check($w !== null && $w['dauer'] == 2.0 && count($w['pegel']) === 10 && $w['pegel'][9] === 1.0 && $w['pegel'][0] < 0.05, 'Kurve 16 Bit: ' . json_encode($w));
file_put_contents("$dir/tu.wav", $wav(7, 8, str_repeat(chr(0xff), 800) . str_repeat(chr(0x00), 800)));
$w = Welle::lesen("$dir/tu.wav", 4);
check($w !== null && $w['dauer'] == 0.2 && $w['pegel'][0] < 0.01 && $w['pegel'][3] === 1.0, 'Kurve µ-law: ' . json_encode($w));
check(Welle::lesen("$dir/tu.wav", 4) !== null && Welle::lesen(__FILE__) === null && Welle::zeit(67.4) === '1:07', 'Keine WAV-Datei = null, Zeit');
$svg = Welle::svg([0.5, 1.0], 'abc_1');
check(str_contains($svg, 'clip-path="url(#tfw-abc1)"') && !str_contains($svg, 'style='), 'SVG ohne style');
$p = Vorgaenge::nameTeilen(['nachname' => 'Max Peter Mustermann.', 'vorname' => '', '_kienzlefon' => ['audio' => [['feld' => 'nachname', 'datei' => 'name.wav']]]]);
check($p['vorname'] === 'Max Peter' && $p['nachname'] === 'Mustermann', 'Name geteilt: ' . json_encode($p));
check(Vorgaenge::nameTeilen(['nachname' => 'Muster Mann', 'vorname' => 'Max', '_kienzlefon' => ['audio' => [['feld' => 'nachname', 'datei' => 'nachname.wav']]]])['nachname'] === 'Muster Mann', 'Alte Aufnahmen bleiben');
// Namen aus dem KI-Text (Einstellung „namen“, Wunsch des Nutzers 16.12.2026)
$ohne = ['nachname' => '(Aufnahme anhören)', '_kienzlefon' => ['audio' => [['feld' => 'nachname', 'datei' => 'name.wav'], ['feld' => 'anliegen', 'datei' => 'anliegen.wav']]]];
check(Vorgaenge::nameTeilen($ohne)['nachname'] === '(Aufnahme anhören)' && !isset(Vorgaenge::nameTeilen($ohne)['vorname']), '„(Aufnahme anhören)“ wird nicht geteilt');
$mitKi = Vorgaenge::nameTeilen(Vorgaenge::kiNamen($ohne, [['art' => 'kitext', 'dateien' => ['name.wav' => 'Max Mustermann.', 'anliegen.wav' => 'Rezept']]]));
check($mitKi['vorname'] === 'Max' && $mitKi['nachname'] === 'Mustermann', 'Name aus dem KI-Text');
check(Vorgaenge::kiNamen($ohne, []) === $ohne && Vorgaenge::kiNamen($ohne, [['art' => 'ki', 'dateien' => ['name.wav' => 'X Y']]]) === $ohne, 'ohne KI-Text unverändert');
$v4 = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
$bs = Akte::bausteine($v4);
check(str_starts_with($bs['kopf'], 'Telefon 10.12.2026 09:14 – ') && str_contains($bs['ki'] ?? '', 'Auto-Zusammenfassung.') && str_contains($bs['text'] ?? '', 'Überweisung zur Kardiologie.') && !isset($bs['erledigt']), 'Bausteine: ' . json_encode($bs));
foreach (['Max', 'Mustermann', '1970', '123456'] as $geheim) check(!str_contains(json_encode($bs, JSON_UNESCAPED_UNICODE), $geheim), "Keine Personendaten im Akteneintrag ($geheim)");
check(Akte::zusammensetzen($bs) === $bs['kopf'] . "\n" . $bs['ki'] && Akte::zusammensetzen($bs, ['text']) === $bs['kopf'] . "\n" . $bs['text'], 'Zusammensetzen');
Vorgaenge::erledigen($k, '20261210_091700_000004');
$v4 = array_values(array_filter(Vorgaenge::liste($k, 'erledigt'), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
check(($v4['stand']['erledigt']['name'] ?? '') === 'Erika Beispiel' && str_starts_with(Akte::bausteine($v4)['erledigt'] ?? '', 'Erledigt von Erika Beispiel, '), 'Erledigt mit Person');
Vorgaenge::dringend('20261210_091700_000004', true);
$v4 = array_values(array_filter(Vorgaenge::liste($k, 'erledigt'), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
$html = (new ReflectionMethod(Ansicht::class, 'anliegen'))->invoke(null, $v4, 'erledigt', ['csrf' => 'c' . str_repeat('0', 31), 'ich' => 'admin', 'akte' => []]);
check(str_contains($html, '<p class="tf-dringend-zeile">') && str_contains($html, 'data-ki-text="ki"') && str_contains($html, 'data-ki-text="kitext:') && str_contains($html, 'data-ton-sprung="-5"') && str_contains($html, 'data-ton-tempo="1.5"') && str_contains($html, 'Auto-Zusammenfassung.') && str_contains($html, 'data-ton-knopf') && str_contains($html, 'data-akte-teil="erledigt"')
    && !str_contains($html, 'KI-Zusammenfassung: '), 'Ansicht: Zeile „Dringend“, Aufnahme mit Sprung und Tempo, KI-Texte änderbar, Akte');

// Markdown der KI: in der Anzeige fett, im Akteneintrag ohne Sterne (Meldung des Nutzers 16.12.2026)
$md = "**Art:** Rezept\n**Medikament:** Bisoprolol <b>\n## Hinweis\n__Dringend:__ nein";
check(Ki::alsHtml($md) === "<strong>Art:</strong> Rezept<br />\n<strong>Medikament:</strong> Bisoprolol &lt;b&gt;<br />\nHinweis<br />\n<strong>Dringend:</strong> nein", 'Anzeige fett: ' . Ki::alsHtml($md));
check(Ki::ohneMarkdown($md) === "Art: Rezept\nMedikament: Bisoprolol <b>\nHinweis\nDringend: nein" && Ki::ohneMarkdown('2 * 3 = 6') === '2 * 3 = 6', 'Akte ohne Sterne');
$bs = Akte::bausteine(['zeit' => '2026-12-16T10:00:00+01:00', 'daten' => [], 'kommentare' => [['art' => 'ki', 'text' => $md]]]);
check(!str_contains($bs['ki'] ?? '', '*') && str_contains($bs['ki'] ?? '', 'Art: Rezept'), 'Akteneintrag ohne Sterne: ' . ($bs['ki'] ?? ''));

// ---- Antwortvorschläge: bis zu drei kurze Antworten für „Sonstiges“, nur der Text des Anliegens geht hinaus ----
$alt = Ki::laden();
Ki::speichern($k, ['antwort' => 'a1b2c3d4']);
check(Ki::zustand($k)["antwort"] === true && is_file(Ki::autoMarke()), "Antworten vorschlagen eingeschaltet: " . json_encode([Ki::laden(), Ki::zustand($k)["grund"], is_file(Ki::autoMarke())], JSON_UNESCAPED_UNICODE));
check(!Ki::fuerAntwort(Vorgaenge::liste($k)[0]), 'Rezept/Überweisung bekommt keine Vorschläge');
$py2 = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
    . ' from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
    . ' e.write_payload({"typ": "sonstiges", "id": "+4915112345678", "telefon": "+4915112345678", "vorname": "Erika", "nachname": "Musterfrau", "geburtsdatum": "2. Mai 1980",'
    . ' "anliegen": "Ist mein Laborbefund schon da?", "_kienzlefon": {"vorgang_id": "20991219_101500_000002",'
    . ' "erstellt_am": "2099-12-19T10:15:00+01:00", "audio": []}}, "20991219_101500_000002")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py2, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus2, $rc2);
check($rc2 === 0, 'zweites Anliegen angelegt: ' . implode("\n", $aus2));
$gesendet = [];
PraxisherzModul::$kiNachbau = function (array $auftrag) use (&$gesendet): string {
    $gesendet[] = $auftrag;
    return "```json\n" . json_encode(['antworten' => ['**Ihr Befund liegt vor**, ein Termin ist nicht nötig.', 'Ihr Befund liegt vor. Bitte vereinbaren Sie einen Termin.', 'Der Befund ist noch nicht da, wir melden uns.', 'Vierte Antwort ist zu viel.']], JSON_UNESCAPED_UNICODE) . "\n```";
};
[$okA, $fehlerA] = Ki::automatisch($k);
$mit = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20991219_101500_000002'))[0];
$vor = Ki::antworten($mit);
check($fehlerA === 0 && count($vor) === 3 && $vor[0] === 'Ihr Befund liegt vor, ein Termin ist nicht nötig.', 'drei Vorschläge vorbereitet, ohne Sterne: ' . json_encode($vor, JSON_UNESCAPED_UNICODE));
$hinaus = json_encode(array_values(array_filter($gesendet, fn($a) => $a['anweisung'] === Ki::ANTWORT_PROMPT)), JSON_UNESCAPED_UNICODE);
check(str_contains($hinaus, 'Laborbefund') && str_contains($hinaus, '"json":true'), 'Anliegen geht an die KI');
foreach (['Erika', 'Musterfrau', '1980', '12345678'] as $geheim) check(!str_contains($hinaus, $geheim), "Vorschläge: keine Patientendaten hinaus ($geheim)");
$n = count($gesendet);
Ki::automatisch($k);
check(count(array_filter(array_slice($gesendet, $n), fn($a) => $a['anweisung'] === Ki::ANTWORT_PROMPT)) === 0, 'Vorschläge nur einmal je Anliegen');
check(count(array_filter($mit['kommentare'], fn($c) => ($c['art'] ?? '') === 'kisms')) === 1, 'Vorschläge als KI-Kommentar');
Ansicht::$bereich = 'offen';
check(Ki::antwortenLesen("1. Wir rufen Sie zurück.\n- Bitte kommen Sie vorbei.\nok") === ['Wir rufen Sie zurück.', 'Bitte kommen Sie vorbei.'], 'Antwort ohne JSON: Zeilen');
check(Ki::antwortenLesen('{"antworten": []}') === [], 'leere Antwort');

// ---- E-Mail-Anliegen: eigene Anweisung, Betreff geht mit, längere Antworten ----
$py3 = str_replace(['"typ": "sonstiges"', '"anliegen": "Ist mein Laborbefund schon da?"', '000002', '10:15:00', '101500'],
    ['"typ": "email", "quelle": "email", "email": "erika@example.org", "betreff": "Bescheinigung Sportverein"', '"anliegen": "Ich brauche eine Bescheinigung für den Sportverein."', '000003', '10:16:00', '101600'], $py2);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py3, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus3, $rc3);
check($rc3 === 0, 'E-Mail-Anliegen angelegt: ' . implode("\n", $aus3));
$gesendet = [];
$lang = str_repeat('Gern stellen wir die Bescheinigung aus. ', 12);
PraxisherzModul::$kiNachbau = function (array $auftrag) use (&$gesendet, $lang): string { $gesendet[] = $auftrag; return (string)json_encode(['antworten' => [trim($lang), 'Bitte kommen Sie dafür kurz vorbei.']]); };
$mailId = '20991219_101600_000003';
$mv = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === $mailId))[0] ?? null;
check($mv !== null && Ki::fuerAntwort($mv), 'E-Mail-Anliegen bekommt Vorschläge');
$ml = Ki::vorschlagen($k, $mailId);
check(count($ml) === 2 && mb_strlen($ml[0]) > \PraxisherzTelefon\Antworttexte::MAX_TEXT && mb_strlen($ml[0]) <= Ki::ANTWORT_MAIL_MAX, 'E-Mail: Antworten dürfen länger sein als eine SMS');
check(count($gesendet) === 1 && $gesendet[0]['anweisung'] === Ki::ANTWORT_PROMPT_MAIL && str_starts_with($gesendet[0]['text'] ?? ($gesendet[0]['eingabe'] ?? ''), 'Betreff: Bescheinigung Sportverein'),
    'E-Mail: eigene Anweisung und Betreff: ' . json_encode(array_keys($gesendet[0] ?? [])));
foreach (['Erika', 'Musterfrau', 'erika@example.org', '1980'] as $geheim) check(!str_contains((string)json_encode($gesendet), $geheim), "E-Mail-Vorschläge: keine Personenfelder hinaus ($geheim)");
check(count(Ki::antwortenLesen((string)json_encode(['antworten' => [str_repeat('a ', 400)]]))) === 1 && mb_strlen(Ki::antwortenLesen((string)json_encode(['antworten' => [str_repeat('a ', 400)]]))[0]) === \PraxisherzTelefon\Antworttexte::MAX_TEXT, 'SMS-Vorschläge bleiben kurz');

// ---- Warteschlange (21.12.2026): KI-Rechner aus – Aufträge bleiben bei der Basis liegen und kommen später nach ----
PraxisherzModul::$kiNachbau = null;
@mkdir("$dir/ki", 0700);
$neuesModul = fn() => $GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
$kiStand = fn(string $grund) => file_put_contents("$dir/ki/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => $grund, 'ab' => 0], '0a0a0a0a' => ['grund' => $grund, 'ab' => 0]]]));
$liegt = fn(): array => array_map(fn($f) => json_decode((string)file_get_contents($f), true)['art'], glob("$dir/ki/w-*.json") ?: []);
$kiDienst = function (string $ton, string $text) use ($dir): void {          // der Dienst der Basis arbeitet alles ab
    foreach (glob("$dir/ki/w-*.json") ?: [] as $f) {
        $a = json_decode((string)file_get_contents($f), true);
        file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => 'fertig', 'text' => $a['art'] === 'ton' ? $ton : (!empty($a['json']) ? json_encode(['antworten' => ['Bitte vereinbaren Sie einen Termin.']]) : $text)]));
        foreach (['json', 'ton', 'vor'] as $e) @unlink(substr($f, 0, -4) . $e);
    }
};
foreach (Vorgaenge::liste($k) as $x) Vorgaenge::verschieben((string)$x['id']);
$anliegen = function (string $kennung, string $typ = 'rezept_ueberweisung') use ($py4, $pub, $dir): string {
    $p = str_replace(['20261210_091700_000004', 'rezept_ueberweisung'], [$kennung, $typ], $py4);
    exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $p, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
    mkdir("$dir/daten/kienzlefon/spool/ready/$kennung/audio", 0700, true);
    file_put_contents("$dir/daten/kienzlefon/spool/ready/$kennung/audio/anliegen.wav", "RIFF-$kennung");
    return $kennung;
};
$k = $neuesModul();
$kiStand('aus');
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a', 'antwort' => 'a1b2c3d4', 'ton' => 'anbieter', 'automatisch' => 'beides', 'datenschutz' => '1']);
$roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
$roh['auto_seit'] = $roh['antwort_seit'] = strtotime('2026-12-10T09:00:00+01:00');
file_put_contents("$dir/daten/ki.json", json_encode($roh));
[$w1, $w2, $w3] = [$anliegen('20261210_101000_000011', 'sonstiges'), $anliegen('20261210_101100_000012'), $anliegen('20261210_101200_000013')];
check(Ki::automatisch($k) === [0, 0] && Ki::$wartend === 7 && Ki::ruht($k), 'nichts verloren, kein Fehlversuch: ' . Ki::$wartend);
$da = $liegt();
sort($da);
check($da === ['text', 'ton', 'ton', 'ton'], 'Aufnahmen und Vorschläge liegen in der Schlange, Zusammenfassungen warten auf den Text: ' . json_encode($da));
check(Ki::automatisch($k) === [0, 0] && count($liegt()) === 4 && !str_contains((string)file_get_contents("$dir/daten/ki-auto.json"), '_10'), 'nichts doppelt');
$v = Vorgaenge::eins($k, $w1);
check(Ki::folgt($k, 'kitext', $w1) === 'KI folgt, sobald der KI-Dienst wieder erreichbar ist.' && Ki::folgt($k, 'kisms', $w1) === 'KI folgt, sobald der KI-Rechner an ist.', 'Vermerk je Anbieter');
$inhalt = (new ReflectionMethod(Ansicht::class, 'inhaltB'))->invoke(null, $v, false, fn(string $a, string $b, string $c): string => "[$a]");
check(str_contains($inhalt, 'Text der Aufnahme: KI folgt, sobald der KI-Dienst wieder erreichbar ist.') && !str_contains($inhalt, '[vorgang-ki-text]'), 'ruhiger Vermerk statt Knopf');
$kurz = (new ReflectionMethod(Ansicht::class, 'kurzGesagt'));
check($kurz->invoke(null, $v, false) === '' && Ki::folgt($k, 'ki', $w1) === '', 'kurzes Anliegen (nur Prüfung auf Dringlichkeit): keine Zusammenfassung angekündigt');
// Von Hand erledigt: der Auftrag wird zurückgezogen
Vorgaenge::verschieben($w3);
Ki::automatisch($k);
check(count($liegt()) === 3 && Ki::$wartend === 5, 'Erledigtes braucht die KI nicht mehr');
// Rechner wieder an: erst der Text, dann die Zusammenfassung mit diesem Text (die Aufnahme geht nur einmal hinaus)
$kiDienst('Ich brauche einen Termin.', 'Patient bittet um einen Termin.');
$kiStand('beschaeftigt');
$k = $neuesModul();
check(Ki::automatisch($k) === [3, 0] && $liegt() === ['text', 'text'] && !Ki::ruht($k), 'Text und Vorschläge da, Zusammenfassungen unterwegs: ' . json_encode($liegt()));
check(str_contains((string)file_get_contents((glob("$dir/ki/w-*.json") ?: [''])[0]), 'Ich brauche einen Termin.'), 'Zusammenfassung aus dem KI-Text');
$kiDienst('', 'Patient bittet um einen Termin.');
check(Ki::automatisch($k) === [2, 0] && Ki::$wartend === 0 && (glob("$dir/ki/w-*") ?: []) === [], 'alles nachgeholt, nichts bleibt liegen');
$v = Vorgaenge::eins($k, $w1);
check(array_column($v['kommentare'], 'art') === ['kitext', 'kisms', 'ki'] || count($v['kommentare']) === 3, 'je Art ein Ergebnis');
check(Ki::folgt($k, 'ki', $w1) === '' && Ki::automatisch($k) === [0, 0], 'fertig');
// Knopf, während der Rechner aus ist und „Automatisch“ aus: der Dienst holt es trotzdem nach
Ki::speichern($k, ['zusammen' => 'a1b2c3d4']);
check(!is_file(Ki::autoMarke()), 'Dienst ruht');
$w4 = $anliegen('20261210_101300_000014');
$kiStand('aus');
$k = $neuesModul();
$start = microtime(true);
check(Ki::zusammenfassen($k, $w4) === null && microtime(true) - $start < 3 && is_file(Ki::autoMarke()) && $liegt() === ['text'] && str_starts_with(Ki::folgt($k, 'ki', $w4), 'KI folgt'), 'Knopf: kommt nach, Dienst weiß Bescheid');
check(Ki::automatisch($k) === [0, 0] && Ki::$wartend === 1, 'Wunsch wartet');
$v = Vorgaenge::eins($k, $w4);
$h = $kurz->invoke(null, $v, false);
check(str_contains($h, 'Zusammenfassung: KI folgt') && !str_contains($h, 'tf-ki-box') && Vorgaenge::bearbeitung($v) === [], 'ruhige Zeile statt „Kurz gesagt“, nichts davon unter „Bearbeitung“');
$kiDienst('', '**DRINGEND:** Bitte heute zurückrufen.');
check(Ki::automatisch($k) === [1, 0] && Vorgaenge::eins($k, $w4)['stand']['dringend'] === true && (glob("$dir/daten/ki-wunsch/*") ?: []) === [], 'Wunsch erfüllt, dringend erkannt');
Ki::automatisch($k);
check(!is_file(Ki::autoMarke()), 'danach ruht der Dienst wieder');
// Knopf, während der Dienst schon läuft: Er kennt den neuen Wunsch noch nicht und darf ihn beim Aufräumen nicht wegwerfen
if (function_exists('pcntl_fork')) {
    $w6 = $anliegen('20261210_101600_000016');
    Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => '0a0a0a0a', 'automatisch' => 'text', 'datenschutz' => '1']);
    $roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
    $roh['auto_seit'] = time();                // $w6 ist älter: nur der Wunsch zählt
    file_put_contents("$dir/daten/ki.json", json_encode($roh));
    $pid = pcntl_fork();
    if ($pid === 0) {
        while (!is_file("$dir/los")) usleep(5000);
        try { Ki::automatisch($neuesModul()); } catch (Throwable $x) { fwrite(STDERR, $x->getMessage() . "\n"); }
        posix_kill(getmypid(), SIGKILL);       // ohne die Aufräumer dieses Tests
    }
    \PraxisherzTelefon\Anlage::gesperrt('kiwunsch', function () use ($dir, $k, $w6) {
        touch("$dir/los");
        usleep(1500000);                       // der Dienst hat die Wünsche gelesen und steht vor dem Aufräumen
        check(Ki::zusammenfassen($k, $w6) === null, 'Knopf während des Laufs: kommt nach');
    });
    pcntl_waitpid($pid, $rc);
    check(count($liegt()) === 1 && is_file("$dir/daten/ki-wunsch/ki.$w6"), 'der neue Wunsch übersteht das Aufräumen: ' . json_encode($liegt()));
    check(Ki::automatisch($k) === [0, 0] && count($liegt()) === 1 && is_file("$dir/daten/ki-wunsch/ki.$w6"), 'und wartet weiter');
    Vorgaenge::verschieben($w6);
    Ki::automatisch($k);
    check($liegt() === [] && !is_file("$dir/daten/ki-wunsch/ki.$w6"), 'erledigt: weg');
}
// Knopf und Dienst zugleich: nur ein Kommentar
$n = count(Vorgaenge::eins($k, $w4)['kommentare']);
Vorgaenge::kommentieren($k, $w4, 'zu spät', 'ki', 'KI', [], 0);
check(count(Vorgaenge::eins($k, $w4)['kommentare']) === $n, 'kein zweiter gleicher Kommentar');
// Von Hand geändert: Was die KI erst später liefert, überschreibt den Text nie – weder über den Dienst noch über einen Knopf in einem alten Fenster
$ki4 = Akte::kiKommentar(Vorgaenge::eins($k, $w4), 'ki');
Vorgaenge::kiTextSetzen($k, $w4, 'ki', 'Von Anna berichtigt.', Vorgaenge::textStand((string)$ki4['text']));
Vorgaenge::kommentieren($k, $w4, 'zu spät', 'ki', 'KI', [], 99);
check(Ki::zusammenfassen($k, $w4) === 'Von Anna berichtigt.' && $liegt() === [] && Akte::kiKommentar(Vorgaenge::eins($k, $w4), 'ki')['text'] === 'Von Anna berichtigt.', 'geänderter Text bleibt, kein neuer Auftrag');
// Dringlichkeit kurzer Anliegen geht über die Warteschlange; danach geht die Zusammenfassung per Knopf trotzdem, auch wenn sie nachkommt
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'automatisch' => 'zusammenfassen']);
$roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
$roh['auto_seit'] = strtotime('2026-12-10T09:00:00+01:00');
file_put_contents("$dir/daten/ki.json", json_encode($roh));
$w7 = $anliegen('20261210_101800_000018');
$kiStand('aus');
$k = $neuesModul();
check(Ki::automatisch($k) === [0, 0] && Ki::$wartend === 1 && $liegt() === ['text'] && Ki::folgt($k, 'ki', $w7) === '' && str_starts_with(Ki::folgt($k, 'kidring', $w7), 'KI folgt'), 'Prüfung auf Dringlichkeit wartet in der Schlange: ' . json_encode($liegt()));
check(Ki::automatisch($k) === [0, 0] && $liegt() === ['text'], 'bleibt liegen, nichts doppelt');
$kiDienst('', 'Rezept Ramipril.');
check(Ki::automatisch($k) === [1, 0] && $liegt() === [] && Akte::kiKommentar(Vorgaenge::eins($k, $w7), 'kidring')['text'] === 'Auf Dringlichkeit geprüft: nicht dringend.' && Akte::kiKommentar(Vorgaenge::eins($k, $w7), 'ki') === null, 'nur geprüft');
check(Ki::automatisch($k) === [0, 0] && $liegt() === [], 'einmal genügt');
check(Ki::zusammenfassen($k, $w7) === null && Ki::automatisch($k) === [0, 0] && $liegt() === ['text'], 'Knopf nach der Prüfung: Wunsch bleibt liegen');
$kiDienst('', 'Möchte Ramipril.');
check(Ki::automatisch($k) === [1, 0] && Akte::kiKommentar(Vorgaenge::eins($k, $w7), 'ki')['text'] === 'Möchte Ramipril.', 'Wunsch erfüllt');
// Ausschalten leert die Schlange
$w5 = $anliegen('20261210_101400_000015');
Ki::zusammenfassen($k, $w5);
check($liegt() === ['text'], 'wartet');
Ki::speichern($k, []);
check($liegt() === [] && (glob("$dir/daten/ki-wunsch/*") ?: []) === [] && !is_file(Ki::autoMarke()), 'KI aus: nichts bleibt liegen');

// ---- KI-Dienst weg: Das Anliegen ist sofort da, mit Aufnahme und Knöpfen; nur die KI-Angaben fehlen (Frage des Nutzers 22.12.2026) ----
$verb = static function (?array $ersatz) use ($dir, $server, &$k): void {
    file_put_contents("$dir/verbindungen/telefon.json", json_encode(['ki' => ['ausgang' => "$dir/kiaus", 'anbieter' => [
        ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'modell_ton' => 'w', 'bereit' => true, 'ersatz' => $ersatz],
        ['id' => '0a0a0a0a', 'name' => 'OpenAI', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'bereit' => true]]]]));
    $GLOBALS['tf_test_modul'] = $k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
};
@mkdir("$dir/kiaus", 0700);
PraxisherzModul::$kiNachbau = null;
$verb(null);
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => 'a1b2c3d4', 'automatisch' => 'beides']);
$vid = date('Ymd') . '_091500_000009';
$py9 = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]); from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin")); v = sys.argv[4];'
    . ' e.write_payload({"typ": "sonstiges", "id": "+4930123499", "telefon": "+4930123499", "nachname": "Max Mustermann", "anliegen": "(Aufnahme anhören)",'
    . ' "_kienzlefon": {"vorgang_id": v, "ivr_kategorie": "rezept_ueberweisung", "erstellt_am": sys.argv[5], "audio": [{"feld": "anliegen", "datei": "anliegen.wav"}]}}, v)';
$aus = [];
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py9, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge", $vid, date('c', time() + 60)])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Anliegen angelegt: ' . implode("\n", $aus));
$ton = "$dir/daten/kienzlefon/spool/ready/$vid/audio";
@mkdir($ton, 0700, true);
file_put_contents("$ton/anliegen.wav", 'RIFF' . pack('V', 836) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', 800) . str_repeat("\0\1", 400));
$seit = time() - 1800;
$standKi = static fn(string $grund, int $seit, string $ersatz) => file_put_contents("$dir/kiaus/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => $grund, 'ab' => 0, 'seit' => $seit, 'ersatz' => $ersatz]]]));
$standKi('aus', $seit, '');
Ki::automatisch($k);
$neue = array_values(array_filter(Vorgaenge::liste($k), fn($v) => $v['id'] === $vid));
check(count($neue) === 1 && ($neue[0]['stand']['status'] ?? 'neu') === 'neu', 'Anliegen steht sofort in der Liste, obwohl die KI fehlt');
$html = Ansicht::start($neue, 'neu', Vorgaenge::anzahl(), $neue[0], ['csrf' => $k->csrf(), 'sms' => [], 'ich' => 'admin', 'waehlen' => true], null, null);
check(str_contains($html, 'Mustermann') && str_contains($html, 'data-ton-audio') && str_contains($html, "/vorgaenge/ton/$vid/anliegen.wav") && str_contains($html, 'Erledigt') && str_contains($html, '+4930123499'), 'Name, Aufnahme und Knöpfe sind da');
// Ruhige Zeile: nur zu Praxiszeiten, nach mehr als zehn Minuten, nur ohne Ersatz und nur, wenn die KI genutzt wird
PraxisherzTelefon\Wiedervorlage::$paket = ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00', '14:00-18:00']]], 'ereignisse' => []];
$mo = (new DateTimeImmutable('next monday 10:00'))->getTimestamp();
$mi = $mo + 3 * 3600;           // Mittagspause zählt mit
file_put_contents("$dir/kiaus/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => 'aus', 'ab' => 0, 'seit' => $mo - 601, 'ersatz' => '']]]));
$verb(null);
check(Ki::ausfallText($k, $mo) !== '' && Ki::ausfallText($k, $mi) !== '' && Ki::ausfallText($k, $mo - 60) === '' && Ki::ausfallText($k, $mo + 9 * 3600) === '' && Ki::ausfallText($k, $mo + 86400) === '', 'Zeile zur richtigen Zeit');
$standKi('schlaeft', 0, '');
$verb(null);
check(Ki::ausfallText($k, $mo) === '', 'planmäßig aus: keine Zeile');
$heute = ['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'][(int)date('N') - 1];
PraxisherzTelefon\Wiedervorlage::$paket = ['format' => 1, 'woche' => ['sprech' => [$heute => ['00:00-24:00']]], 'ereignisse' => []];
$standKi('aus', $seit, '');
$verb(null);
$seite = static fn(): string => Ansicht::start($neue, 'neu', Vorgaenge::anzahl(), $neue[0], ['csrf' => $k->csrf(), 'sms' => [], 'ich' => 'admin', 'waehlen' => true], null, null);
check(str_contains($seite(), Ki::AUSFALL_TEXT) && !str_contains($seite(), Ki::AUSFALL_TON), 'Zeile auf der Startseite');
// Ersatz: extern nur mit Zustimmung im Modul
$verb(['id' => '0a0a0a0a', 'name' => 'OpenAI', 'extern' => true]);
$standKi('aus', $seit, '0a0a0a0a');
check(Ki::ersatz($k, 'zusammen') === false && Ki::ausfallText($k) !== '' && count(Ki::zustand($k)['ersatz_fehlt']) === 1 && Ki::zustand($k)['zusammen'], 'ohne Zustimmung kein externer Ersatz, die KI selbst läuft weiter');
Ansicht::$bereich = 'ki';
$einst = static fn(): string => EinstAnsicht::einstellungen(Anlage::laden(), [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($einst(), 'als Ersatz für „KI-Server“ eingetragen'), 'Einstellungen zeigen die fehlende Zustimmung');
$wahl = ['zusammen' => 'a1b2c3d4', 'umwandeln' => 'a1b2c3d4', 'automatisch' => 'beides', 'modell_text' => 'eigenes'];
$m = Ki::speichern($k, $wahl);
check(str_contains($m, 'solange Ihre Zustimmung fehlt') && Ki::laden()['ersatz_ja'] === [] && str_contains($einst(), 'name="ersatz_ja[]" value="0a0a0a0a">'), 'Speichern geht ohne Zustimmung zum Ersatz: ' . $m);
Ki::speichern($k, $wahl + ['datenschutz' => '1', 'ersatz_ja' => ['ffffffff']]);
check(Ki::laden()['ersatz_ja'] === [], 'nur der angezeigte Anbieter zählt');
$ja = $wahl + ['ersatz_ja' => ['0a0a0a0a']];
$m = Ki::speichern($k, $ja);
$zu = Ki::laden()['ersatz_ja']['0a0a0a0a'];
check(str_contains($m, 'mit Name und Zeit vermerkt') && $zu['anbieter'] === 'OpenAI' && $zu['von'] === 'admin' && Ki::laden()['zugestimmt'] === null && str_contains($einst(), 'value="0a0a0a0a" checked') && !str_contains($einst(), 'als Ersatz für „KI-Server“ eingetragen'), 'Zustimmung zum Ersatz vermerkt');
Ki::speichern($k, $ja);
check(Ki::laden()['ersatz_ja']['0a0a0a0a'] === $zu, 'Zustimmung bleibt beim nächsten Speichern');
check(Ki::ausfallText($k) === '' && !str_contains($seite(), Ki::AUSFALL_TEXT) && !Ki::ruht($k), 'Ersatz arbeitet: keine Zeile');
Ki::automatisch($k);
$hinaus = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/kiaus/w-*.json") ?: []);
check($hinaus !== [] && !array_filter($hinaus, fn($a) => ($a['ersatz'] ?? null) !== ['anbieter' => '0a0a0a0a', 'extern' => true, 'modell' => '']), 'jeder Auftrag nennt den erlaubten Ersatz, nie das eigene Modell: ' . json_encode(array_column($hinaus, 'ersatz')));
// Nur das Umwandeln steht (der Ersatz hat kein Modell für Aufnahmen): eigener Text, solange die Zusammenfassung ohne diesen Text auskommt
$v = json_decode((string)file_get_contents("$dir/verbindungen/telefon.json"), true);
$v['ki']['anbieter'][1]['modell_ton'] = '';
file_put_contents("$dir/verbindungen/telefon.json", json_encode($v));
$GLOBALS['tf_test_modul'] = $k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
check(Ki::ausfallText($k) === Ki::AUSFALL_TON && str_contains($seite(), 'wandelt gerade keine Aufnahmen'), 'nur Aufnahmen: ' . Ki::ausfallText($k));
Ki::speichern($k, $ja + ['ton' => 'anbieter']);
check(Ki::ausfallText($k) === Ki::AUSFALL_TEXT, 'die Zusammenfassung braucht den Text des Anbieters');
// Haken weg: Zustimmung zurückgenommen, auch für das, was schon wartet
Ki::automatisch($k);
$darf = static fn(): int => count(array_filter(glob("$dir/kiaus/w-*.json") ?: [], fn($f) => (json_decode((string)file_get_contents($f), true)['ersatz'] ?? null) !== false));
check($darf() > 0, 'es wartet etwas mit Erlaubnis');
$m = Ki::speichern($k, $wahl);
check(Ki::laden()['ersatz_ja'] === [] && Ki::ersatz($k, 'zusammen') === false && $darf() === 0, "Zustimmung entzogen: $m");
Ki::automatisch($k);
check((glob("$dir/kiaus/w-*.json") ?: []) !== [] && $darf() === 0, 'Wartendes ist neu angelegt, ohne den Ersatz');
Ki::speichern($k, ['zusammen' => '', 'umwandeln' => '']);
check(Ki::ausfallText($k) === '', 'KI ausgeschaltet: keine Zeile');

echo "Telefon KI und einfacher Ablauf: alles in Ordnung.\n";
