<?php
declare(strict_types=1);
// Modul telefon: Einstellungen des Gesprächs mit der KI (src/Live.php) und ihre Karte. Nur erfundene Daten; es geht nichts ins Internet.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Ansicht, EinstAnsicht, Live, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-live-' . bin2hex(random_bytes(4));
mkdir("$dir/daten/kienzlefon/live", 0700, true);
mkdir("$dir/daten/piper/venv/bin", 0700, true);
file_put_contents("$dir/daten/piper/bereit.json", '{}');
mkdir("$dir/schluessel", 0700);
mkdir("$dir/verbindungen", 0700);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'modell-text', 'modell_ton' => 'modell-ton', 'bereit' => true, 'plaetze' => 2],
    ['id' => 'b1b2c3d4', 'name' => 'Nur Text', 'art' => 'lokal', 'extern' => false, 'modell' => 'modell-text', 'modell_ton' => '', 'bereit' => true],
    ['id' => '0a0a0a0a', 'name' => 'OpenAI', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1', 'modell_ton' => 'gpt-4o-mini-transcribe', 'bereit' => true, 'plaetze' => 6]]]]));
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
$server = ['PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_NAME' => 'Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31), 'REQUEST_URI' => '/telefon/einstellungen'];
$k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
$cfg = ['kienzlefon' => ['aktiv' => true, 'tts' => 'piper', 'einfach' => ['an' => true]]];

// ---- Vorgabe aus; Plätze kommen vom Anbieter der Basis ----
check(Live::laden() === Live::leer() && Live::grund($k, $cfg) === 'aus', 'Vorgabe: aus');
check($k->kiAnbieterMit('a1b2c3d4')['plaetze'] === 2 && $k->kiAnbieterMit('b1b2c3d4')['plaetze'] === 1, 'Plätze je Anbieter (ohne Angabe 1)');
wirft(fn() => Live::speichern($k, ['an' => '1', 'runden' => '8']), 'an braucht beide Anbieter', 'je einen KI-Anbieter');
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => 'ffffffff', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8']), 'unbekannter Anbieter', 'eingerichteten');
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'b1b2c3d4', 'runden' => '8']), 'Verstehen braucht ein Modell für Aufnahmen', 'Modell für das Verstehen');
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '2']), 'Wortwechsel begrenzt', 'Wortwechsel');
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8', 'modell' => 'a b']), 'Modellname geprüft', 'Modell');
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8', 'anweisung' => str_repeat('x', Live::MAX_ANWEISUNG + 1)]), 'Hinweise begrenzt', 'höchstens');
$m = Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '6', 'wann' => 'zu', 'anweisung' => "Rezepte liegen nach zwei Werktagen bereit.\r\nImpfungen: nach dem Impfstoff fragen.",
    'text' => ['nochmal' => ' Bitte noch einmal. ', 'menue' => Live::TEXTE['menue'][1], 'fremd' => 'x']]);
$e = Live::laden();
check($m === 'Gespeichert.' && $e['an'] && $e['runden'] === 6 && $e['wann'] === 'zu' && $e['texte'] === ['nochmal' => 'Bitte noch einmal.'] && $e['zugestimmt'] === null
    && $e['anweisung'] === "Rezepte liegen nach zwei Werktagen bereit.\nImpfungen: nach dem Impfstoff fragen.", 'Speichern im Praxisnetz ohne Zustimmung: ' . json_encode($e, JSON_UNESCAPED_UNICODE));
check(Live::plaetze($e, $k) === 2 && Live::externe($e, $k) === [], 'zwei Gespräche gleichzeitig, nichts verlässt die Praxis');
check((fileperms("$dir/daten/live.json") & 0777) === 0600, 'Einstellungen nur für das Modul lesbar');

// ---- Bereitschaft wie im Telefon (lib/kzf_live.py grund) ----
check(str_contains(Live::grund($k, $cfg), 'werden noch erzeugt'), 'Ansagen fehlen noch');
foreach (Live::TEXTE as $n => $_) file_put_contents("$dir/daten/kienzlefon/live/$n.ulaw", 'x');
check(Live::grund($k, $cfg) === '', 'bereit: ' . Live::grund($k, $cfg));
check(str_contains(Live::grund($k, ['kienzlefon' => ['aktiv' => true, 'einfach' => ['an' => false]]]), 'einfachen Ablauf'), 'braucht den einfachen Ablauf');
check(Live::grund($k, ['kienzlefon' => ['aktiv' => false]]) === 'Das Sprachmenü ist aus.', 'braucht das Sprachmenü');
// Das Telefon liest dieselbe Datei mit denselben Regeln
$py = 'import sys, json; from pathlib import Path; sys.path.insert(0, sys.argv[1]); import kzf_live; e = kzf_live.lesen(Path(sys.argv[2])); print(json.dumps([e["an"], e["runden"], e["wann"], e["texte"], e["anweisung"]]))';
$aus = shell_exec('python3 -B -c ' . escapeshellarg($py) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib') . ' ' . escapeshellarg("$dir/daten"));
check(json_decode((string)$aus, true) === [true, 6, 'zu', ['nochmal' => 'Bitte noch einmal.'], $e['anweisung']], 'Telefon liest die Einstellungen gleich: ' . $aus);

// ---- Externer Dienst nur mit Zustimmung; kommt einer hinzu, erneut ----
wirft(fn() => Live::speichern($k, ['an' => '1', 'anbieter' => '0a0a0a0a', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8']), 'extern nur mit Zustimmung', 'zustimmen');
check(Live::laden()['anbieter'] === 'a1b2c3d4', 'ohne Zustimmung bleibt alles beim Alten');
$m = Live::speichern($k, ['an' => '1', 'anbieter' => '0a0a0a0a', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8', 'datenschutz' => '1']);
$e = Live::laden();
check(str_contains($m, 'Zustimmung') && $e['zugestimmt']['ziele'] === ['a:0a0a0a0a'] && $e['zugestimmt']['namen'] === ['OpenAI'] && $e['zugestimmt']['name'] === 'Erika Beispiel', 'Zustimmung mit Name, Zeit und Dienst');
check(Live::grund($k, $cfg) === '' && Live::plaetze($e, $k) === 2, 'bereit; die kleinere Zahl der Plätze gilt');
Live::speichern($k, ['an' => '1', 'anbieter' => '0a0a0a0a', 'anbieter_ton' => '0a0a0a0a', 'runden' => '8']);
check(Live::plaetze(Live::laden(), $k) === 6 && is_array(Live::laden()['zugestimmt']), 'gleicher externer Dienst: Zustimmung bleibt, sechs Gespräche gleichzeitig');
$alt = json_decode((string)file_get_contents("$dir/daten/live.json"), true);
$alt['zugestimmt'] = null;
file_put_contents("$dir/daten/live.json", json_encode($alt));
check(str_contains(Live::grund($k, $cfg), 'Zustimmung'), 'ohne Zustimmung nicht bereit');
check(!str_contains((string)file_get_contents("$dir/daten/live.json"), 'http') && !str_contains((string)file_get_contents("$dir/daten/live.json"), 'schluessel'), 'weder Adresse noch Schlüssel im Modul');

// ---- Karte in den Einstellungen ----
Live::speichern($k, ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8']);
Ansicht::$cfg = $cfg + Anlage::laden();
Ansicht::$admin = true;
Ansicht::$bereich = 'live';
$html = EinstAnsicht::einstellungen(Ansicht::$cfg, [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($html, 'Gespräch mit der KI am Telefon') && str_contains($html, 'value="live-speichern"') && str_contains($html, 'name="anbieter_ton"') && str_contains($html, 'weiter wie bisher')
    && str_contains($html, 'KI-Server (im Praxisnetz), 2 Anfragen gleichzeitig') && str_contains($html, 'Nur Text (im Praxisnetz) – ohne Modell für Aufnahmen') && str_contains($html, '(zurzeit 2)')
    && str_contains($html, 'name="text[begruessung]"') && !str_contains($html, ' style='), 'Karte des Gesprächs');

// ---- Anliegen aus einem Gespräch tragen die Marke, nie Anbieter oder Modell ----
check(Vorgaenge::typText(['typ' => 'sonstiges', 'daten' => ['_kienzlefon' => ['ivr_kategorie' => 'ki_gespraech', 'ki_gespraech' => true]]]) === 'Anliegen · KI-Gespräch'
    && Vorgaenge::typText(['typ' => 'termin', 'daten' => ['_kienzlefon' => ['ivr_kategorie' => 'termin', 'ki_gespraech' => true]]]) === 'Termin · KI-Gespräch'
    && Vorgaenge::typText(['typ' => 'termin', 'daten' => ['_kienzlefon' => ['ivr_kategorie' => 'termin']]]) === 'Termin', 'Marke „KI-Gespräch“');

// ---- Ersatz bei Ausfall: extern nur mit Zustimmung; ohne sie bleibt das Gespräch bereit, nur der Ersatz springt nicht ein ----
$v = json_decode((string)file_get_contents("$dir/verbindungen/telefon.json"), true);
$v['ki']['anbieter'][0]['ersatz'] = ['id' => '0a0a0a0a', 'name' => 'OpenAI', 'extern' => true];
file_put_contents("$dir/verbindungen/telefon.json", json_encode($v));
$GLOBALS['tf_test_modul'] = $k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
$p = ['an' => '1', 'anbieter' => 'a1b2c3d4', 'anbieter_ton' => 'a1b2c3d4', 'runden' => '8'];
$python = static function () use ($dir): array {
    $py = 'import sys, json; from pathlib import Path; sys.path.insert(0, sys.argv[1]); import kzf_live; e = kzf_live.lesen(Path(sys.argv[2])); v = json.loads(Path(sys.argv[3]).read_text())["ki"];'
        . ' print(json.dumps([kzf_live.ersatz(e, v, e["anbieter"], "gespraech"), kzf_live.ersatz(e, v, e["anbieter_ton"], "ton")]))';
    return (array)json_decode((string)shell_exec(implode(' ', array_map('escapeshellarg', ['python3', '-B', '-c', $py, dirname(__DIR__) . '/lib', "$dir/daten", "$dir/verbindungen/telefon.json"]))), true);
};
$m = Live::speichern($k, $p);
check(str_contains($m, 'solange Ihre Zustimmung fehlt') && Live::grund($k, $cfg) === '' && count(Live::ersatzFehlt(Live::laden(), $k)) === 1 && $python() === [false, false], 'ohne Zustimmung kein externer Ersatz: ' . $m);
$html = EinstAnsicht::einstellungen(Ansicht::$cfg, [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($html, 'als Ersatz für „KI-Server“ eingetragen') && str_contains($html, 'name="ersatz_ja[]" value="0a0a0a0a">') && !str_contains($html, ' style='), 'Hinweis und leerer Haken auf der Karte');
Live::speichern($k, $p + ['datenschutz' => '1']);
check(Live::laden()['ersatz_ja'] === [], 'der allgemeine Haken stimmt dem Ersatz nicht zu');
$m = Live::speichern($k, $p + ['ersatz_ja' => ['0a0a0a0a', 'ffffffff']]);
check(str_contains($m, 'mit Name und Zeit vermerkt'), $m);
$e = Live::laden();
check(array_keys($e['ersatz_ja']) === ['0a0a0a0a'] && $e['ersatz_ja']['0a0a0a0a']['name'] === 'Erika Beispiel' && Live::ersatzFehlt($e, $k) === [] && $python() === [$k->kiErsatz('a1b2c3d4', 'gespraech', true), $k->kiErsatz('a1b2c3d4', 'ton', true)], 'mit Zustimmung, im Telefon dieselben Regeln');
$html = EinstAnsicht::einstellungen(Ansicht::$cfg, [], 'c' . str_repeat('0', 31), true, null, null, 'telefon.example.org', null, null);
check(str_contains($html, 'name="ersatz_ja[]" value="0a0a0a0a" checked') && str_contains($html, 'ohne Haken endet die Zustimmung'), 'Haken zeigt den Stand');
Live::speichern($k, $p);
check(Live::laden()['ersatz_ja'] === [] && $python() === [false, false], 'abgewählt: Zustimmung zurückgenommen');

echo "Telefon Gespräch mit der KI: alles in Ordnung.\n";
