<?php
declare(strict_types=1);
// Modul telefon: KI-Zusammenfassung (src/Ki.php) und Einstellungen des einfachen Ablaufs (src/Einfach.php). Nur erfundene Daten;
// die KI-Schnittstelle ist nachgestellt (Ki::$http), es geht nichts ins Internet.
require dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use KienzleTelefon\{Akte, Anlage, Ansicht, EinstAnsicht, Einfach, Ki, Stimmprobe, Vorgaenge, Welle};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-ki-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
$server = ['KIENZLE_BENUTZER' => 'admin', 'KIENZLE_NAME' => 'Erika%20Beispiel', 'KIENZLE_ROLLE' => 'admin', 'KIENZLE_CSRF' => 'c' . str_repeat('0', 31), 'REQUEST_URI' => '/telefon/einstellungen'];
$k = new KienzleModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");

// ---- Einstellungen: aus, lokal, extern nur mit Bestätigung ----
check(!Ki::an() && Ki::laden()['anbieter'] === 'aus', 'Vorgabe aus');
check(!Ki::extern(['anbieter' => 'lokal', 'url' => 'http://10.1.2.3:11434/v1']) && !Ki::extern(['anbieter' => 'lokal', 'url' => 'http://ki.praxis.internal:8080/v1'])
    && !Ki::extern(['anbieter' => 'lokal', 'url' => 'http://localhost:11434/v1']), 'Praxisnetz erkannt');
check(Ki::extern(['anbieter' => 'lokal', 'url' => 'https://ki.example.org/v1']) && Ki::extern(['anbieter' => 'openai', 'url' => '']), 'Extern erkannt');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'ftp://10.1.2.3/', 'modell_text' => 'llama3.1:8b']), 'nur http(s)', 'Adresse');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'http://ki.example.org/v1', 'modell_text' => 'm', 'datenschutz' => '1']), 'extern nur https', 'https');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1-mini']), 'OpenAI braucht Schlüssel', 'API-Schlüssel');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1-mini', 'schluessel' => 'sk-nurtest-12345678']), 'Warnung muss bestätigt sein', 'Datenschutz');
check(!is_file("$dir/daten/ki.json"), 'Ohne Bestätigung nichts gespeichert');
// Lokal: ohne Bestätigung
$m = Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'http://10.1.2.3:11434/v1', 'modell_text' => 'llama3.1:8b', 'ton' => 'lokal']);
check($m === 'Gespeichert.' && Ki::an() && Ki::laden()['bestaetigt'] === null, 'Eigener Server ohne Bestätigung');
// OpenAI mit Bestätigung: Name und Zeit vermerkt, Schlüssel verschlüsselt
$m = Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1-mini', 'schluessel' => 'sk-nurtest-12345678', 'datenschutz' => '1', 'ton' => 'anbieter', 'modell_ton' => 'gpt-4o-mini-transcribe']);
$e = Ki::laden();
check(str_contains($m, 'Bestätigung') && ($e['bestaetigt']['von'] ?? '') === 'admin' && ($e['bestaetigt']['name'] ?? '') === 'Erika Beispiel' && ($e['bestaetigt']['ziel'] ?? '') === Ki::OPENAI, 'Bestätigung vermerkt');
check(!str_contains((string)file_get_contents("$dir/daten/ki.json"), 'sk-nurtest') && (fileperms("$dir/daten/ki.json") & 0777) === 0600, 'Schlüssel verschlüsselt, Datei 0600');
// IONOS: extern, Schlüssel Pflicht, feste Adresse, eigene Bestätigung (anderes Ziel als OpenAI)
check(Ki::extern(['anbieter' => 'ionos', 'url' => '']) && Ki::basis(['anbieter' => 'ionos', 'url' => 'http://10.1.2.3/v1']) === Ki::IONOS, 'IONOS extern mit fester Adresse');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'ionos', 'modell_text' => 'meta-llama/Llama-3.3-70B-Instruct', 'schluessel_entfernen' => '1']), 'IONOS braucht Schlüssel', 'IONOS');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'ionos', 'modell_text' => 'meta-llama/Llama-3.3-70B-Instruct']), 'IONOS: neue Bestätigung', 'Datenschutz');
Ki::speichern($k, ['anbieter' => 'ionos', 'modell_text' => 'meta-llama/Llama-3.3-70B-Instruct', 'datenschutz' => '1']);
check((Ki::laden()['bestaetigt']['ziel'] ?? '') === Ki::IONOS && Ki::laden()['modell_text'] === 'meta-llama/Llama-3.3-70B-Instruct', 'IONOS gespeichert');
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1-mini', 'datenschutz' => '1', 'ton' => 'anbieter', 'modell_ton' => 'gpt-4o-mini-transcribe']);
// Erneut speichern ohne Haken: bleibt bestätigt (gleiches Ziel); Wechsel auf fremden Server verlangt neue Bestätigung
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'ton' => 'lokal']);
check(Ki::laden()['modell_text'] === 'gpt-4.1' && Ki::laden()['schluessel'] !== '' && is_array(Ki::laden()['bestaetigt']), 'Schlüssel und Bestätigung bleiben');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'https://ki.example.org/v1', 'modell_text' => 'm']), 'Neues externes Ziel = neue Bestätigung', 'Datenschutz');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'prompt' => str_repeat('x', Ki::MAX_PROMPT + 1)]), 'Prompt-Länge', 'höchstens');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt 4; rm']), 'Modellname geprüft', 'Modell');

// ---- Seite: Warnung sichtbar, Haken Pflicht im Formular ----
Ansicht::$cfg = Anlage::laden();
Ansicht::$admin = true;
Ansicht::$bereich = 'ki';
$html = EinstAnsicht::einstellungen(Anlage::laden(), [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($html, 'Auftragsverarbeitung') && str_contains($html, '§ 203 StGB') && str_contains($html, 'bestätigt von Erika Beispiel'), 'Datenschutz-Hinweise auf der Seite');
check(!str_contains($html, 'sk-nurtest'), 'Schlüssel nicht auf der Seite');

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
Ki::$http = function (string $url, array $kopf, string|array $koerper) use (&$gesendet): array {
    $gesendet[] = [$url, $kopf, $koerper];
    // Antwort wie /v1/responses (ohne output_text, das setzen nur die Bibliotheken von OpenAI)
    return [200, json_encode(['output' => [['type' => 'reasoning', 'summary' => []], ['type' => 'message', 'role' => 'assistant',
        'content' => [['type' => 'output_text', 'text' => 'Rezept: Ramipril 5 mg, N3. Nicht dringend.', 'annotations' => []]]]]])];
};
$text = Ki::zusammenfassen($k, '20261210_091400_000001');
check($text === 'Rezept: Ramipril 5 mg, N3. Nicht dringend.' && count($gesendet) === 1, 'Zusammenfassung (ohne Aufnahme: Text von Whisper)');
[$url, $kopf, $koerper] = $gesendet[0];
check($url === 'https://api.openai.com/v1/responses' && in_array('Authorization: Bearer sk-nurtest-12345678', $kopf, true), 'OpenAI über Responses: ' . $url);
$d = json_decode((string)$koerper, true);
$alles = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check(str_contains($alles, 'Ramipril') && str_contains($alles, 'Rezept/Überweisung') && $d['model'] === 'gpt-4.1' && $d['instructions'] === Ki::PROMPT && $d['store'] === false, 'Anliegen und Prompt gesendet: ' . $alles);
check(Ki::antwortText(['output_text' => 'kurz']) === 'kurz' && Ki::antwortText(null) === '' && Ki::antwortText(['output' => 'x']) === '', 'Antworttext lesen');
foreach (['Max', 'Mustermann', '1970', '123456'] as $geheim) check(!str_contains($alles, $geheim), "Keine Patientendaten hinaus ($geheim)");
$v = Vorgaenge::liste($k)[0];
$kom = end($v['kommentare']);
check(($kom['art'] ?? '') === 'ki' && $kom['text'] === $text && $kom['name'] === 'KI', 'Ergebnis als Kommentar');
check(!str_contains((string)@file_get_contents(glob("$dir/daten/kienzlefon/vorgaenge/*.kommentare")[0] ?? ''), 'Ramipril'), 'Kommentar verschlüsselt');
// Fehler der Schnittstelle: Meldung ohne Inhalte
Ki::$http = fn() => [401, json_encode(['error' => ['message' => 'Incorrect API key provided']])];
try { Ki::zusammenfassen($k, '20261210_091400_000001'); check(false, 'Fehler erwartet'); }
catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'HTTP 401') && str_contains($e->getMessage(), 'Incorrect API key'), 'Fehlermeldung: ' . $e->getMessage()); }
// IONOS und eigener Server: weiter Chat completions
$e = Ki::laden();
$gesendet = [];
Ki::$http = function (string $url, array $kopf, string|array $koerper) use (&$gesendet): array {
    $gesendet[] = $url;
    return [200, json_encode(['choices' => [['message' => ['content' => 'Rezept.']]]])];
};
file_put_contents("$dir/daten/ki.json", json_encode(['anbieter' => 'lokal', 'url' => 'http://10.1.2.3:11434/v1', 'bestaetigt' => null] + $e));
check(Ki::zusammenfassen($k, '20261210_091400_000001') === 'Rezept.' && $gesendet === ['http://10.1.2.3:11434/v1/chat/completions'], 'Eigener Server: Chat completions');
file_put_contents("$dir/daten/ki.json", json_encode($e));
// ---- Mit KI in Text umwandeln: nur die Aufnahme des Anliegens, nie die des Namens ----
$py2 = str_replace(['"audio": []', '20261210_091400_000001'], ['"audio": [{"feld": "nachname", "datei": "name.wav"}, {"feld": "anliegen", "datei": "anliegen.wav"}]', '20261210_091500_000002'], $py);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py2, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Zweites Anliegen: ' . implode("\n", $aus));
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/name.wav", 'RIFF-name');
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/anliegen.wav", 'RIFF-anliegen');
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'ton' => 'lokal', 'modell_ton' => 'gpt-4o-mini-transcribe']);
$gesendet = [];
Ki::$http = function (string $url, array $kopf, string|array $koerper) use (&$gesendet): array {
    $gesendet[] = [$url, $kopf, $koerper];
    return [200, json_encode(['text' => 'Ich brauche eine Überweisung zur Kardiologie.'])];
};
$t = Ki::inText($k, '20261210_091500_000002');
check($t === 'Ich brauche eine Überweisung zur Kardiologie.' && count($gesendet) === 1 && $gesendet[0][0] === 'https://api.openai.com/v1/audio/transcriptions', 'Nur eine Aufnahme umgewandelt');
check(is_array($gesendet[0][2]) && $gesendet[0][2]['file']->getFilename() === "$dir/daten/kienzlefon/spool/ready/20261210_091500_000002/audio/anliegen.wav"
    && $gesendet[0][2]['model'] === 'gpt-4o-mini-transcribe', 'Aufnahme des Anliegens, nicht des Namens');
$v2 = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20261210_091500_000002'))[0];
$kom = end($v2['kommentare']);
check(($kom['art'] ?? '') === 'kitext' && $kom['text'] === $t, 'KI-Text als Kommentar');
$html = (new ReflectionMethod(Ansicht::class, 'anliegen'))->invoke(null, $v2, 'offen', ['csrf' => 'c' . str_repeat('0', 31), 'ich' => 'admin']);
check(!str_contains($html, 'value="vorgang-ki-text"') && str_contains($html, 'Ich brauche eine Überweisung zur Kardiologie.') && !str_contains($html, 'KI-Text: ') && !str_contains($html, 'gpt-') && !str_contains($html, 'OpenAI'), 'KI-Text bei der Aufnahme, kein zweiter Knopf, ohne Namen der KI: ' . $html);
check(($kom['dateien']['anliegen.wav'] ?? '') === $t, 'Text je Aufnahme gemerkt');
wirft(fn() => Ki::inText($k, '20261210_091400_000001'), 'Ohne Aufnahme', 'keine Aufnahme');
// ---- Automatisch: nur neue Anliegen, je Art einmal, Fehler mit Pause und Höchstzahl ----
wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'modell_ton' => '', 'automatisch' => 'text']), 'Text ohne Modell', 'Modell für die Umwandlung');
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'automatisch' => 'beides']);
$seit = Ki::laden()['auto_seit'];
check($seit > 0 && is_file(Ki::autoMarke()), 'Automatisch an: Zeitpunkt und Marke');
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'automatisch' => 'beides']);
check(Ki::laden()['auto_seit'] === $seit, 'Zeitpunkt bleibt beim erneuten Speichern');
$gesendet = [];
Ki::$http = function (string $url, array $kopf, string|array $koerper) use (&$gesendet): array {
    $gesendet[] = $url;
    return [200, json_encode(str_ends_with($url, '/responses') ? ['output_text' => 'Auto-Zusammenfassung.'] : ['text' => 'Auto-Text.'])];
};
check(Ki::automatisch($k) === [0, 0] && $gesendet === [], 'Bestand (vor dem Einschalten) geht nicht automatisch hinaus');
// Einschalten liegt vor den Anliegen (Dezember 2026, 09:00)
$roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
$roh['auto_seit'] = strtotime('2026-12-10T09:00:00+01:00');
file_put_contents("$dir/daten/ki.json", json_encode($roh));
// Anliegen 1 hat schon Zusammenfassung (keine Aufnahme), Anliegen 2 schon den KI-Text: nur dessen Zusammenfassung fehlt
check(Ki::automatisch($k) === [1, 0] && $gesendet === ['https://api.openai.com/v1/responses'], 'Nur Fehlendes: ' . json_encode($gesendet));
// Neues Anliegen mit Aufnahme: Text und Zusammenfassung
$py4 = str_replace('20261210_091500_000002', '20261210_091700_000004', $py2);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py4, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
mkdir("$dir/daten/kienzlefon/spool/ready/20261210_091700_000004/audio", 0700, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261210_091700_000004/audio/anliegen.wav", 'RIFF-anliegen');
$gesendet = [];
check(Ki::automatisch($k) === [2, 0] && $gesendet === ['https://api.openai.com/v1/audio/transcriptions', 'https://api.openai.com/v1/responses'], 'Text und Zusammenfassung: ' . json_encode($gesendet));
$gesendet = [];
check(Ki::automatisch($k) === [0, 0] && $gesendet === [], 'Erledigtes nicht noch einmal');
// Fehler: neues Anliegen, Versuche mit Pause
$py3 = str_replace('20261210_091400_000001', '20261210_091600_000003', $py);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py3, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
Ki::$http = fn() => [401, json_encode(['error' => ['message' => 'Missing scopes']])];
$t0 = time();
// Vorrang vor dem Modul Dokumente: nur bei einem KI-Server im Praxisnetz und nur, wenn es den Austauschordner gibt; nur Zahlen.
$dkDir = sys_get_temp_dir() . '/tf-dk-' . bin2hex(random_bytes(4));
Ki::$dokumente = $dkDir;
Ki::vorrangMelden(['anbieter' => 'lokal'], 3, 1796000000);
check(!is_dir($dkDir), 'ohne das Modul Dokumente wird nichts geschrieben');
mkdir($dkDir, 0700);
Ki::vorrangMelden(['anbieter' => 'openai'], 3, 1796000000);
check(!is_file("$dkDir/ki-telefon.json"), 'externer Dienst: kein Vorrang nötig');
Ki::vorrangMelden(['anbieter' => 'lokal'], 3, 1796000000);
check(json_decode((string)file_get_contents("$dkDir/ki-telefon.json"), true) === ['offen' => 3, 'zeit' => 1796000000], 'Meldung an das Modul Dokumente');
unlink("$dkDir/ki-telefon.json"); rmdir($dkDir);
check(Ki::automatisch($k, $t0) === [0, 1] && Ki::automatisch($k, $t0 + 10) === [0, 0], 'Fehler, dann Pause');
check(Ki::automatisch($k, $t0 + Ki::AUTO_PAUSE) === [0, 1] && Ki::automatisch($k, $t0 + 2 * Ki::AUTO_PAUSE) === [0, 1]
    && Ki::automatisch($k, $t0 + 3 * Ki::AUTO_PAUSE) === [0, 0], 'Höchstens drei Versuche');
check(!str_contains((string)file_get_contents("$dir/daten/ki-auto.json"), 'Missing'), 'Stand ohne Meldungstexte');
Ki::speichern($k, ['anbieter' => 'openai', 'modell_text' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'automatisch' => '']);
check(!is_file(Ki::autoMarke()) && Ki::laden()['auto_seit'] === 0, 'Automatisch aus: Marke weg');
// Aus: kein Versand
file_put_contents("$dir/daten/ki.json", json_encode(['anbieter' => 'aus'] + Ki::leer()));
wirft(fn() => Ki::zusammenfassen($k, '20261210_091400_000001'), 'Aus = nichts senden', 'nicht eingeschaltet');
wirft(fn() => Ki::inText($k, '20261210_091500_000002'), 'Aus = nichts umwandeln', 'nicht eingeschaltet');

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
$v4 = array_values(array_filter(Vorgaenge::liste($k), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
$bs = Akte::bausteine($v4);
check(str_starts_with($bs['kopf'], 'Telefon 10.12.2026 09:14 – ') && str_contains($bs['ki'] ?? '', 'Auto-Zusammenfassung.') && str_contains($bs['text'] ?? '', 'Auto-Text.') && !isset($bs['erledigt']), 'Bausteine: ' . json_encode($bs));
foreach (['Max', 'Mustermann', '1970', '123456'] as $geheim) check(!str_contains(json_encode($bs, JSON_UNESCAPED_UNICODE), $geheim), "Keine Personendaten im Akteneintrag ($geheim)");
check(Akte::zusammensetzen($bs) === $bs['kopf'] . "\n" . $bs['ki'] && Akte::zusammensetzen($bs, ['text']) === $bs['kopf'] . "\n" . $bs['text'], 'Zusammensetzen');
Vorgaenge::erledigen($k, '20261210_091700_000004');
$v4 = array_values(array_filter(Vorgaenge::liste($k, 'erledigt'), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
check(($v4['stand']['erledigt']['name'] ?? '') === 'Erika Beispiel' && str_starts_with(Akte::bausteine($v4)['erledigt'] ?? '', 'Erledigt von Erika Beispiel, '), 'Erledigt mit Person');
Vorgaenge::dringend('20261210_091700_000004', true);
$v4 = array_values(array_filter(Vorgaenge::liste($k, 'erledigt'), fn($x) => $x['id'] === '20261210_091700_000004'))[0];
$html = (new ReflectionMethod(Ansicht::class, 'anliegen'))->invoke(null, $v4, 'erledigt', ['csrf' => 'c' . str_repeat('0', 31), 'ich' => 'admin', 'akte' => []]);
check(str_contains($html, 'tf-ki-dringend') && str_contains($html, 'Auto-Zusammenfassung.') && str_contains($html, 'data-ton-knopf') && str_contains($html, 'data-akte-teil="erledigt"')
    && !str_contains($html, 'KI-Zusammenfassung: '), 'Ansicht B: roter Kasten, Kachel, Akte');

echo "Telefon KI und einfacher Ablauf: alles in Ordnung.\n";
