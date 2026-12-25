<?php
declare(strict_types=1);
// Modul telefon: Anliegen vom Anrufbeantworter sofort zeigen (vor der Umwandlung in Text), Text später im selben Anliegen ergänzen, leere und gescheiterte
// Aufnahmen, Name und Art von Hand, Anruferliste, KI, Hinweis an Admins. Nur erfundene Daten; der Worker ist nachgestellt (der echte: test_band.py).
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Akte, Anlage, Anrufer, Ansicht, Ki, Verzeichnis, Vorgaenge, Wiedervorlage};

// Die Anruferliste gilt je Tag: Rund um Mitternacht rechnet der Test in einer Zeitzone, in der gerade kein Tag wechselt.
date_default_timezone_set('Europe/Berlin');
if (date('Y-m-d', time() - 600) !== date('Y-m-d', time() + 600)) date_default_timezone_set('Asia/Tokyo');
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$dir = sys_get_temp_dir() . '/tf-band-' . bin2hex(random_bytes(4));
foreach (['daten/anrufliste', 'daten/whisper', 'schluessel', 'tasks', 'patienten'] as $o) mkdir("$dir/$o", 0700, true);
$sp = "$dir/daten/kienzlefon/spool";
foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $o) mkdir("$sp/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/daten/whisper/bereit.json", '{}');
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks";
Vorgaenge::$austauschHomepage = Vorgaenge::$austauschDokumente = "$dir/keine";
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
zentral("$dir/patienten", static function ($z) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'nummer' => '4711', 'tel' => ['0170 1234567']], 'patient');
});
PraxisherzTelefon\Anrufer::einstellungenSpeichern(true, false, false);   // hier zählt jeder einzelne Anruf
Vorgaenge::schluesselSicherstellen($k);
$verschluesseln = static function (array $daten) use ($dir): string {
    $key = random_bytes(32); $iv = random_bytes(12);
    $ct = openssl_encrypt((string)json_encode($daten), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    openssl_public_encrypt($key, $ek, (string)file_get_contents("$dir/daten/kienzlefon/telepraxis-public.pem"), OPENSSL_PKCS1_OAEP_PADDING);
    return (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM'] + array_map('base64_encode', ['ek' => $ek, 'iv' => $iv, 'ct' => $ct, 'tag' => $tag]));
};
$wav = static fn(float $s): string => 'RIFF' . pack('V', 36 + (int)($s * 16000)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', (int)($s * 8000) * 2) . str_repeat("\x10\x20", (int)($s * 8000));
$nr = 0;
/** Anruf, wie ihn der Anrufbeantworter nach dem Auflegen in die Warteschlange legt */
$anruf = static function (string $telefon, int $zeit, float $sek = 3.0, array $mehr = []) use ($sp, $wav, &$nr): string {
    $id = date('Ymd_His', $zeit) . '_' . sprintf('%06d', ++$nr);
    mkdir("$sp/queue/$id/audio", 0700, true);
    foreach (['name', 'anliegen'] as $d) file_put_contents("$sp/queue/$id/audio/$d.wav", $wav($sek / 2));
    $a = static fn(string $feld, string $d): array => ['feld' => $feld, 'datei' => "audio/$d.wav", 'status' => 'recorded', 'transkript' => '', 'versuche' => 0, 'transkribieren' => true, 'datei_vorhanden' => true];
    file_put_contents("$sp/queue/$id/call.json", json_encode(array_replace_recursive(['typ' => 'sonstiges', 'id' => $telefon, 'telefon' => $telefon, 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'anliegen' => '',
        '_kienzlefon' => ['vorgang_id' => $id, 'erstellt_am' => date('c', $zeit), 'ivr_kategorie' => 'rezept_ueberweisung', 'abschluss' => 'abgeschlossen', 'errors' => [], 'audio' => [$a('nachname', 'name'), $a('anliegen', 'anliegen')]]], $mehr)));
    return $id;
};
/** Worker: fertig mit Text ($felder), leer (null) oder gescheitert ($wohin = error) */
$worker = static function (string $id, ?array $felder, string $wohin = 'ready') use ($sp, $dir, $verschluesseln): void {
    if (is_dir("$sp/queue/$id")) rename("$sp/queue/$id", "$sp/processing/$id");
    $r = json_decode((string)file_get_contents("$sp/processing/$id/call.json"), true);
    foreach ($r['_kienzlefon']['audio'] as &$a) $a['status'] = $wohin === 'error' ? 'error' : ($felder === null ? 'empty' : 'transcribed');
    unset($a);
    file_put_contents("$sp/processing/$id/call.json", json_encode($r));
    if ($felder !== null) {
        if (!is_dir("$dir/daten/kienzlefon/vorgaenge/text")) mkdir("$dir/daten/kienzlefon/vorgaenge/text", 0700, true);
        file_put_contents("$dir/daten/kienzlefon/vorgaenge/text/$id.json.enc", $verschluesseln(['typ' => $r['typ'], 'received_at' => date('c'), 'payload' => $felder + $r]));
    }
    rename("$sp/processing/$id", "$sp/$wohin/$id");
};
$neu = static fn(): array => array_column(Vorgaenge::liste($k, 'neu'), null, 'id');
$seite = static fn(string $id): string => Ansicht::start([$v = Vorgaenge::eins($k, $id)], 'neu', Vorgaenge::anzahl(), $v, ['csrf' => 'tok', 'ich' => 'anna', 'waehlen' => true, 'patienten' => []], null, null);
$t = time() - 60;

// ---- Sofort da, mit allem, was schon bekannt ist
$a = $anruf('0309990001', $t);
check(Vorgaenge::anzahl()['neu'] === 1 && isset($neu()[$a]), 'steht gleich unter „Neu“, ohne Worker');
$v = $neu()[$a];
check($v['typ'] === 'sonstiges' && Vorgaenge::typText($v) === 'Rezept/Überweisung' && $v['daten']['telefon'] === '0309990001' && strtotime($v['zeit']) === $t, 'Art aus dem Menü, Nummer, Zeit');
check(array_column(Vorgaenge::aufnahmen($v), 'label') === ['Name', 'Anliegen'] && Vorgaenge::tonDatei($a, 'anliegen.wav') !== null, 'Aufnahmen anhören');
$html = $seite($a);
check(str_contains($html, '>Text folgt</span>') && substr_count($html, 'Text folgt') === 1 && !str_contains($html, 'nicht verstanden') && !str_contains($html, 'Name nicht verstanden') && substr_count($html, '/vorgaenge/ton/') === 2 && str_contains($html, '<strong>0309990001</strong>') && str_contains($html, 'Name und Art eintragen'), 'eine ruhige Zeile');
$enc = (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.json.enc") . file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.stand.json");
check(!str_contains($enc, '9990001') && (fileperms("$dir/daten/kienzlefon/vorgaenge/$a.json.enc") & 0777) === 0600, 'verschlüsselt, keine Patientendaten im Stand');
check(Vorgaenge::umwandlung($v, $t + 901) === 'verzoegert' && Vorgaenge::umwandlung($v, $t + 60) === 'folgt', 'nach 15 Minuten verzögert');
$hin = static fn(bool $admin = false): array => array_column(Vorgaenge::hinweise('/telefon', 'anna', true, false, $admin), null, 'marke');
check($hin()['neu']['zahl'] === 1 && $hin()['neu']['ton'] === true, 'zählt mit Ton');

// ---- Bearbeiten, dann kommt der Text: gleiche Kennung, alles bleibt
Vorgaenge::patientWaehlen($k, $a, '4711');
Vorgaenge::handSetzen($k, $a, 'ueberweisung', 'Erika  Beispiel');
Vorgaenge::kommentieren($k, $a, 'Rückruf versprochen');
Vorgaenge::dringend($a, true);
$v = Vorgaenge::eins($k, $a);
check($v['typ'] === 'ueb_req' && Vorgaenge::typText($v) === 'Überweisung' && $v['daten']['nachname'] === 'Beispiel' && $v['daten']['vorname'] === 'Erika' && Akte::bausteine($v)['kopf'] !== '', 'Name und Art von Hand');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.stand.json"), 'Beispiel'), 'Name nur verschlüsselt');
$worker($a, ['nachname' => 'Lena Muster', 'anliegen' => 'Ich brauche eine Überweisung']);
$v = $neu()[$a];
check(count($neu()) === 1 && Vorgaenge::anzahl()['neu'] === 1 && $v['daten']['anliegen'] === 'Ich brauche eine Überweisung' && $v['stand']['umwandlung'] === null, 'Text im selben Anliegen, keine zweite Zählung');
check($v['typ'] === 'ueb_req' && $v['daten']['nachname'] === 'Beispiel' && $v['stand']['dringend'] && Vorgaenge::gewaehlt($k, $v)['nachname'] === 'Mustermann' && in_array('Rückruf versprochen', array_column($v['kommentare'], 'text'), true), 'Handangaben, Patient, Kommentar und „dringend“ gehen vor');
check(!str_contains($seite($a), 'data-umwandlung') && Vorgaenge::aufnahmen($v) !== [] && glob("$dir/daten/kienzlefon/vorgaenge/text/*") === [], 'Zeile weg, Aufnahme bleibt');
Vorgaenge::handSetzen($k, $a, '', '');
$v = Vorgaenge::eins($k, $a);
check([$v['daten']['vorname'], $v['daten']['nachname'], $v['stand']['hand']] === ['Lena', 'Muster', null], 'zurückgesetzt: Name aus dem Text, in einer Aufnahme gesprochen und geteilt');
Vorgaenge::erledigen($k, $a);

// ---- Schon erledigt, im Papierkorb, endgültig gelöscht: Text ergänzen, nie wieder aufmachen
[$b, $c, $d] = [$anruf('0309990002', $t + 1), $anruf('0309990003', $t + 2), $anruf('0309990004', $t + 3)];
check(count($neu()) === 3, 'drei neue');
Vorgaenge::erledigen($k, $b);
Vorgaenge::loeschen($c);
$alt = time() - 3 * 86400;
touch("$dir/daten/kienzlefon/vorgaenge/erledigt/$b.json.enc", $alt);
rename("$sp/queue/$d", "$sp/processing/$d");            // der Worker ist gerade daran
Vorgaenge::loeschen($d);
Vorgaenge::loeschen($d);
$e = $anruf('0309990005', $t + 4);                        // … und dieser wartet noch
$neu();
Vorgaenge::loeschen($e);
Vorgaenge::loeschen($e);
check(!is_dir("$sp/queue/$e") && !is_dir("$sp/ready/$e") && $neu() === [] && is_dir("$sp/processing/$d"), 'endgültig gelöscht: Aufnahme weg, dem Worker nicht unter der Hand');
foreach ([$b, $c, $d] as $x) $worker($x, ['anliegen' => 'Text dazu']);
check($neu() === [] && Vorgaenge::ort($b) === 'erledigt' && Vorgaenge::ort($c) === 'papierkorb' && Vorgaenge::ort($d) === null && Vorgaenge::eins($k, $b)['daten']['anliegen'] === 'Text dazu', 'bleibt, wo es ist, mit Text');
clearstatcache();
check(filemtime("$dir/daten/kienzlefon/vorgaenge/erledigt/$b.json.enc") === $alt && !is_dir("$sp/ready/$d"), 'Löschfrist läuft weiter; Aufnahme des gelöschten Anliegens weg');
// von der Pflege aufgeräumt, während die Umwandlung stand: kommt nicht wieder
$f = $anruf('0309990006', $t + 5);
$neu();
foreach (['.json.enc', '.stand.json'] as $x) unlink("$dir/daten/kienzlefon/vorgaenge/$f$x");
touch("$sp/queue", time() - 5);
check($neu() === [], 'kein zweites Mal aus der Warteschlange');
$worker($f, ['anliegen' => 'spät']);
check($neu() === [], 'und nicht über den Text');

// ---- Worker schneller als die Seite: ein Anliegen wie bisher
$g = $anruf('0309990007', $t + 6);
$worker($g, ['anliegen' => 'Schnell umgewandelt']);
check(array_keys($neu()) === [$g] && $neu()[$g]['stand']['umwandlung'] === null, 'gleich mit Text');
Vorgaenge::erledigen($k, $g);

// ---- Nichts gesagt
[$h, $i] = [$anruf('0309990008', $t + 7), $anruf('0309990009', $t + 8)];
check(count($neu()) === 2, 'beide da');
Vorgaenge::kommentieren($k, $i, 'schon angehört');
$worker($h, null);
$worker($i, null);
check(array_keys($neu()) === [$i] && Vorgaenge::ort($h) === null && $neu()[$i]['stand']['umwandlung'] === 'leer' && str_contains($seite($i), '>Aufnahme leer</span>'), 'unberührt weg, bearbeitet bleibt');
Vorgaenge::erledigen($k, $i);
// ohne Ton gleich wieder aufgelegt
$j = $anruf('0309990010', $t + 9, 0.1);
$j2 = $anruf('0309990011', $t + 10, 0.1, ['_kienzlefon' => ['errors' => [['code' => 'RECORDING_FAILED']]]]);
check(array_keys($neu()) === [$j2], 'ohne Ton kein Anliegen, im Zweifel doch');
Vorgaenge::erledigen($k, $j2);
$worker($j, null);
$neu();

// ---- Umwandlung gescheitert: ein Anliegen, Aufnahme anhörbar
$l = $anruf('0309990012', $t + 11);
$neu();
$worker($l, ['anliegen' => ''], 'error');
check(array_keys($neu()) === [$l] && str_contains($seite($l), 'Umwandlung gescheitert, bitte anhören') && Vorgaenge::tonDatei($l, 'anliegen.wav') === "$sp/error/$l/audio/anliegen.wav", 'gescheitert');
Vorgaenge::erledigen($k, $l);

// ---- Anruferliste und Rückrufliste
$kommt = static function (string $nummer, int $zeit, int $dauer = 30) use ($dir, $verschluesseln): void {
    $id = bin2hex(random_bytes(8));
    file_put_contents("$dir/daten/anrufliste/$id.json.enc", $verschluesseln(['format' => 1, 'id' => $id, 'art' => 'aufgelegt', 'zeit' => $zeit, 'ende' => $zeit + $dauer, 'nummer' => $nummer, 'telefon' => '']));
};
$auf = static fn(): array => array_values(array_filter(Vorgaenge::liste($k, 'neu'), fn($v) => $v['typ'] === 'aufgelegt'));
$m = $anruf('0309990013', $t + 12);
$kommt('0309990013', $t);
Anrufer::lauf($k, $t + 100);
$zeile = static fn(string $n): array => array_values(array_filter(Anrufer::liste($k), fn($x) => $x['nummer'] === $n))[0];
check($zeile('0309990013')['art'] === 'band' && $zeile('0309990013')['vorgang'] === $m && $auf() === [] && isset($neu()[$m]), 'wartendes Anliegen: auf Band, kein „Hat aufgelegt“');
$worker($m, null);
Anrufer::lauf($k, $t + 110);
check($zeile('0309990013')['art'] === 'leer' && count($auf()) === 1 && $auf()[0]['stand']['anrufe']['leer'] && Vorgaenge::ort($m) === null, 'war leer: Anliegen weg, dafür zurückrufen');
Vorgaenge::erledigen($k, $auf()[0]['id']);
// Aufgelegt, dann aufgesprochen, dann leer: der frühere Anruf geht nicht verloren
$kommt('0309990014', $t + 13, 10);
Anrufer::lauf($k, $t + 120);
check(count($auf()) === 1, 'erst aufgelegt');
$o = $anruf('0309990014', $t + 45);
Anrufer::lauf($k, $t + 121);
check(count($auf()) === 1 && count($neu()) === 2 && Anrufer::vielleicht($k, $neu()[$o])[0]['id'] === $auf()[0]['id'], 'dann aufgesprochen: solange der Name fehlt nur „vielleicht gleiches Anliegen“');
$worker($o, null);
Anrufer::lauf($k, $t + 122);
check(count($auf()) === 1 && count($neu()) === 1, 'leer: der Rückruf steht weiter da');
$o = $anruf('0309990014', $t + 55);
Anrufer::lauf($k, $t + 123);
$worker($o, ['anliegen' => 'Bitte um Rückruf']);
Anrufer::lauf($k, $t + 124);
check(array_keys($neu()) === [$o] && count($neu()[$o]['stand']['anrufe']['k']) >= 1, 'mit dem Text: ein Eintrag');
Vorgaenge::erledigen($k, $o);
// Andere Person unter derselben Nummer: Der offene Rückruf des Patienten bleibt, egal ob die Liste vor oder nach dem Text läuft
$kommt('01701234567', $t + 13, 10);
Anrufer::lauf($k, $t + 124);
$max = $auf()[0]['id'];
$kind = $anruf('01701234567', $t + 56);
Anrufer::lauf($k, $t + 125);
check(isset($neu()[$max], $neu()[$kind]), 'Name folgt noch: nichts zusammengelegt');
$worker($kind, ['nachname' => 'Tim Fremdkind', 'anliegen' => 'Rezept für Tim']);
Anrufer::lauf($k, $t + 126);
check(isset($neu()[$max], $neu()[$kind]), 'fremder Name: der Rückruf an Max bleibt');
Vorgaenge::erledigen($k, $max);
Vorgaenge::erledigen($k, $kind);
// ohne Ton, Umwandlung steht: trotzdem gleich auf der Rückrufliste
$anruf('0309990015', $t + 14, 0.1);
$kommt('0309990015', $t + 10);
Anrufer::lauf($k, $t + 130);
check(count($auf()) === 1 && $auf()[0]['daten']['telefon'] === '0309990015', 'ohne Ton: zurückrufen, ohne auf den Worker zu warten');
Vorgaenge::erledigen($k, $auf()[0]['id']);

// ---- KI: nichts zusammenfassen, solange der Text fehlt; Gespräch mit der KI bringt ihn schon mit
$q = $anruf('0309990016', $t + 15);
check(Ki::teile($neu()[$q], 'lokal') === [] && count(Ki::teile($neu()[$q], 'anbieter')) === 1 && count(Ki::aufnahmen($neu()[$q])) === 1, 'KI nur aus der Aufnahme selbst');
Vorgaenge::erledigen($k, $q);
$r = $anruf('0309990017', $t + 16, 3.0, ['_kienzlefon' => ['ki_gespraech' => true, 'abschluss' => 'ki_notfall', 'audio' => [1 => ['status' => 'transcribed', 'transkript' => 'Starke Schmerzen']]]]);
check($neu()[$r]['daten']['anliegen'] === 'Starke Schmerzen' && $neu()[$r]['stand']['dringend'], 'Text und Dringlichkeit aus dem Gespräch');
Vorgaenge::erledigen($k, $r);
// Automatisch: erst wenn Text da ist, und nur einmal
mkdir("$dir/ki", 0700); mkdir("$dir/verbindungen", 0700);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'bereit' => true, 'modell' => 'modell-text', 'modell_ton' => 'modell-ton', 'plaetze' => 1]]]]));
$GLOBALS['tf_test_modul'] = $k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$hinaus = [];
PraxisherzModul::$kiNachbau = static function (array $a, ?string $ton) use (&$hinaus): string { $hinaus[] = $a['art']; return $a['art'] === 'ton' ? 'Ich brauche mein Rezept.' : 'Nicht dringend.'; };
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'automatisch' => 'zusammenfassen']);
$roh = json_decode((string)file_get_contents("$dir/daten/ki.json"), true);
file_put_contents("$dir/daten/ki.json", json_encode(['auto_seit' => 5] + $roh));
$x1 = $anruf('0309990030', $t + 16);
$neu();
check(Ki::automatisch($k) === [0, 0] && $hinaus === [], 'ohne Text geht nichts an die KI');
$lang = str_repeat('Ich brauche ein Rezept für mein Beispielmittel und habe dazu noch eine Frage. ', 6);
$worker($x1, ['anliegen' => $lang]);
check(Ki::automatisch($k) === [1, 0] && $hinaus === ['text'] && Ki::automatisch($k) === [0, 0], 'mit dem Text genau einmal');
Vorgaenge::erledigen($k, $x1);
Ki::speichern($k, ['zusammen' => 'a1b2c3d4', 'umwandeln' => 'a1b2c3d4', 'ton' => 'anbieter', 'automatisch' => 'beides']);
$hinaus = [];
$x2 = $anruf('0309990031', $t + 16);
$neu();
check(Ki::automatisch($k)[1] === 0 && array_count_values($hinaus)['ton'] === 1, 'die KI wandelt die Aufnahme selbst um, während der Worker wartet');
check(!str_contains($seite($x2), 'Text folgt'), 'Text der KI da: keine Zeile „Text folgt“');
Ki::automatisch($k);
$hinaus = [];
$worker($x2, ['anliegen' => $lang]);
check(isset($neu()[$x2]) && Ki::automatisch($k) === [0, 0] && $hinaus === [], 'der Text des Workers löst nichts erneut aus');
Vorgaenge::erledigen($k, $x2);
PraxisherzModul::$kiNachbau = null;

// ---- Ohne Whisper, Hinweis an Admins, Tempo
file_put_contents("$dir/daten/whisper/ohne.json", '{}');
$s = $anruf('0309990018', $t + 17);
$neu();
check(str_contains($seite($s), '>Bitte anhören</span>') && !str_contains($seite($s), 'Text folgt'), 'ohne Whisper folgt kein Text');
$stoer = static fn(bool $admin): array => PraxisherzTelefon\Stoerung::hinweise(['leitungen' => []], ['laeuft' => false], $admin, '/telefon');
check($stoer(true) === [], 'noch kein Hinweis; ohne eingerichtete Leitung ist auch die stehende Anlage keine Störung');
$u = $anruf('0309990019', time() - 3600);
check(count($stoer(true)) === 1 && str_contains($stoer(true)[0]['titel'], 'steht seit ') && $stoer(true)[0]['zahl'] === 0 && $stoer(true)[0]['link'] === '/telefon/einstellungen?b=aufnahme', 'Admin mit direktem Weg');
check(str_contains($stoer(false)[0]['text'], 'Bitte den Admin rufen.') && $stoer(false)[0]['stufe'] === 'err' && !isset($hin(true)['gestört']), 'alle anderen sehen es auch');
check(array_filter(Ansicht::stoerungen(['kienzlefon' => ['aktiv' => true]] + Anlage::laden(), []), fn($x) => str_contains($x['text'], 'Umwandlung der Aufnahmen steht')) !== [], 'Übersicht der Einstellungen');
check(str_contains($seite($u), 'Umwandlung verzögert, bitte anhören'), 'verzögert');
foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $x) touch("$sp/$x", time() - 10);
if (is_dir("$dir/daten/kienzlefon/vorgaenge/text")) touch("$dir/daten/kienzlefon/vorgaenge/text", time() - 10);
Vorgaenge::anzahl();
$merk = "$dir/daten/kienzlefon/vom-band.json";
touch($merk, time() - 100);
clearstatcache();
$vor = [filemtime($merk), fileinode($merk)];
$start = hrtime(true);
for ($x = 0; $x < 200; $x++) Vorgaenge::einsammeln();
$ms = (hrtime(true) - $start) / 200e6;
clearstatcache();
check([filemtime($merk), fileinode($merk)] === $vor && $ms < 1.0, "unverändert: kein Durchgang ($ms ms)");
$w = $anruf('0309990020', $t + 18);
check(isset($neu()[$w]), 'danach wieder sofort');
// ---- Nichts geht verloren (Durchsicht 22.12.2026)
$vg = "$dir/daten/kienzlefon/vorgaenge";
$ruhe = static function () use ($sp, $vg, $dir): void { foreach (["$sp/recording", "$sp/queue", "$sp/processing", "$sp/ready", "$sp/error", "$vg/text"] as $x) touch($x, time() - 10); touch("$dir/daten/kienzlefon/vom-band.json", time() - 5); };
@unlink("$dir/daten/whisper/ohne.json");
foreach (array_keys($neu()) as $x) Vorgaenge::erledigen($k, $x);
// Platte voll, während der Text übernommen wird (eigener Prozess, der nichts schreiben darf): Der Text bleibt liegen, das Anliegen auch
$y = $anruf('0309990040', $t + 20);
$neu();
$worker($y, ['anliegen' => 'Ich brauche ein Rezept']);
$voll = 'date_default_timezone_set("' . date_default_timezone_get() . '"); require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
    . ' PraxisherzTelefon\Anlage::$data = ' . var_export("$dir/daten", true) . '; PraxisherzTelefon\Vorgaenge::$austauschHomepage = PraxisherzTelefon\Vorgaenge::$austauschDokumente = "/keine"; PraxisherzTelefon\Vorgaenge::einsammeln(); echo "fertig";';
$aus = (string)shell_exec('trap "" XFSZ; ulimit -f 0; ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin -d display_errors=0 -d log_errors=0 -r ' . escapeshellarg($voll) . ' 2>&1 | cat');
clearstatcache();
check(str_ends_with($aus, 'fertig') && is_file("$vg/text/$y.json.enc") && json_decode((string)file_get_contents("$vg/$y.stand.json"), true)['umwandlung'] === 'folgt', "Stand nicht geschrieben: Text liegt noch da ($aus)");
check($neu()[$y]['daten']['anliegen'] === 'Ich brauche ein Rezept' && $neu()[$y]['stand']['umwandlung'] === null, 'beim nächsten Mal übernommen');
Vorgaenge::erledigen($k, $y);
// Text verschwunden, Anruf aber nicht leer: nie still löschen
$y = $anruf('0309990041', $t + 21);
$neu();
$worker($y, ['anliegen' => 'x']);
unlink("$vg/text/$y.json.enc");
check($neu()[$y]['stand']['umwandlung'] === 'fehler', 'nur wirklich leere Aufnahmen verschwinden');
Vorgaenge::erledigen($k, $y);
// Endgültig gelöscht, während der fertige Text schon wartet
$y = $anruf('0309990042', $t + 22);
$neu();
Vorgaenge::loeschen($y);
$worker($y, ['anliegen' => 'Text']);
Vorgaenge::loeschen($y);
check($neu() === [] && glob("$vg/text/*") === [] && !is_dir("$sp/ready/$y"), 'gelöscht bleibt gelöscht');
// Gleich aufgelegt: auch über den Text des Workers (ohne Whisper) kein zweites Anliegen
$y = $anruf('0309990043', $t + 23, 0.2);
$worker($y, ['anliegen' => Vorgaenge::OHNE_TEXT]);
check($neu() === [], 'ohne Ton kein Anliegen über den Text');
// Aufnahme nicht sauber geschlossen: Länge 0 im Kopf, Ton in der Datei
$y = $anruf('0309990044', $t + 24);
foreach (['name', 'anliegen'] as $x) { $f = fopen("$sp/queue/$y/audio/$x.wav", 'r+'); fseek($f, 40); fwrite($f, pack('V', 0)); fclose($f); }
check(isset($neu()[$y]) && PraxisherzTelefon\Welle::lesen("$sp/queue/$y/audio/name.wav")['dauer'] === 1.5, 'Dauer aus der Dateigröße');
Vorgaenge::erledigen($k, $y);
// Hängen geblieben in recording: nach einer halben Stunde sichtbar, ohne dass sich am Spool etwas ändert; der Worker holt ihn weiter nach Alter ab
$y = $anruf('0309990045', time() - 3600);
rename("$sp/queue/$y", "$sp/recording/$y");
touch("$sp/recording/$y", $x = time() - 1798);
$ruhe();
Vorgaenge::einsammeln();
check($neu() === [], 'läuft vielleicht noch');
sleep(3);
check(isset($neu()[$y]) && Vorgaenge::tonDatei($y, 'anliegen.wav') !== null && Vorgaenge::umwandlungSteht() > 0, 'hängen gebliebene Aufnahme');
clearstatcache();
check(filemtime("$sp/recording/$y") === $x && is_file("$sp/recording/$y/angezeigt"), 'Alter bleibt für den Worker');
rename("$sp/recording/$y", "$sp/queue/$y");
$worker($y, ['anliegen' => 'Text nachgeholt']);
check(count($neu()) === 1 && $neu()[$y]['daten']['anliegen'] === 'Text nachgeholt', 'nachgeholt im selben Anliegen');
Vorgaenge::erledigen($k, $y);
// call.json unlesbar: aus Kennung und Aufnahmen neu beschrieben, danach läuft alles wie sonst
$y = $anruf('0309990046', time() - 100);
file_put_contents("$sp/queue/$y/call.json", '');
check($neu() === [], 'erst abwarten');
$z = $anruf('0309990047', time() - 400);
file_put_contents("$sp/queue/$z/call.json", '');
check(array_keys($neu()) === [$z] && array_column(Vorgaenge::aufnahmen($neu()[$z]), 'label') === ['Anliegen', 'Name'] && Ansicht::anzeigename($neu()[$z]) === 'Anruf ohne Nummer', 'Anliegen aus den Aufnahmen');
exec('rm -r ' . escapeshellarg("$sp/queue/$y"));
$worker($z, ['anliegen' => 'Doch noch Text']);
check($neu()[$z]['daten']['anliegen'] === 'Doch noch Text', 'der Worker kommt damit zurecht');
Vorgaenge::erledigen($k, $z);

// ---- Anzeige: ein Hinweis, Nummer statt „Name nicht verstanden“
$y = $anruf('0309990048', $t + 25);
$neu();
check(str_contains($seite($y), 'data-umwandlung-id="' . $y . '"') && Vorgaenge::umwandlungFertig($y) === 'folgt', 'die Seite fragt nach dem Text');
$worker($y, ['nachname' => Vorgaenge::OHNE_TEXT, 'anliegen' => Vorgaenge::OHNE_TEXT]);
$neu();
$html = $seite($y);
check(Vorgaenge::umwandlungFertig($y) === 'fertig' && preg_match_all('/bitte anhören/iu', $html) === 1 && !str_contains($html, 'nicht verstanden') && Ansicht::anzeigename($neu()[$y]) === '0309990048', 'ohne Whisper: einmal „Bitte anhören“, Nummer in der Liste');
Vorgaenge::erledigen($k, $y);
$y = $anruf('0309990049', $t + 26);
$neu();
$worker($y, ['anliegen' => ''], 'error');
$neu();
check(preg_match_all('/bitte anhören/iu', $seite($y)) === 1, 'gescheitert: ein Hinweis');
Vorgaenge::erledigen($k, $y);
$y = $anruf('0309990050', $t + 27, 3.0, ['_kienzlefon' => ['ki_gespraech' => true, 'audio' => [1 => ['status' => 'transcribed', 'transkript' => 'Schmerzen im Knie']]]]);
$neu();
check(str_contains($seite($y), '>Name folgt</span>') && !str_contains($seite($y), 'Text folgt'), 'Anliegen steht schon da: nur der Name folgt');
Vorgaenge::erledigen($k, $y);
// Als leer entfernt, während jemand schreibt
$y = $anruf('0309990051', $t + 28);
$neu();
$worker($y, null);
check($neu() === [] && Vorgaenge::warLeer($y) && Vorgaenge::umwandlungFertig($y) === 'leer', 'als leer entfernt');
Vorgaenge::leerZurueck($y);
Vorgaenge::kommentieren($k, $y, 'Habe abgehört');
check($neu()[$y]['stand']['umwandlung'] === 'leer' && in_array('Habe abgehört', array_column($neu()[$y]['kommentare'], 'text'), true) && !Vorgaenge::warLeer($y), 'kommt mit „Aufnahme leer“ zurück, der Kommentar bleibt');
Vorgaenge::loeschen($y);
Vorgaenge::loeschen($y);
Vorgaenge::leerZurueck($y);
check(Vorgaenge::ort($y) === null, 'endgültig gelöscht kommt nicht zurück');
echo "band.php: alles in Ordnung\n";
