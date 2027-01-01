<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
// Modul Doku: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, open_basedir wie im Betrieb).
// Nur erfundene Daten; weder T2med noch eine KI werden angefragt.
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/doku-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'gdt', 'fluechtig/daten', 'patienten', 'meldungen', 'ki'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -rf ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/doku.key", bin2hex(random_bytes(32)));
const PLATZ = '0123456789abcdef';
$verbinden = static function (array $zugang) use ($dir): void {
    file_put_contents("$dir/verbindungen/doku.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [['id' => 'aaaaaaaa', 'name' => 'KI im Haus', 'art' => 'eigen', 'extern' => false, 'modell' => 'text', 'modell_ton' => 'ton', 'bereit' => true],
        ['id' => 'bbbbbbbb', 'name' => 'Ferne KI', 'art' => 'stackit', 'extern' => true, 'modell' => 'text', 'modell_ton' => 'ton', 'bereit' => true]]], 't2med_zugang' => $zugang + ['ordner' => "$dir/gdt"]]));
};
$verbinden(['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false]);
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const ALLE = 'aufnehmen,uebertragen';

/** Ruft eine Seite auf; Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $rechte, ?array $post = null, array $kopf = [], ?string $roh = null, string $rolle = 'mitarbeiter'): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/doku', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20Tom%20Muster',
        'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'HTTP_HOST' => 'praxis.example.org', 'CONTENT_TYPE' => 'application/json',
        'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => PLATZ, 'name' => 'Zimmer 1', 'online' => true]))];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; $_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' $GLOBALS["doku_test_modul"] = new PraxisherzModul("doku", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' PraxisherzModul::$kiNachbau = static fn(array $x, ?string $d): string => $x["art"] === "ton" ? "[Sprecher 1] Husten seit drei Tagen." : json_encode(["anamnese" => "Husten seit 3 Tagen", "befund" => "", "therapie" => "", "prozedere" => ""]);'
        . ($roh !== null ? ' $GLOBALS["doku_eingabe"] = stream_get_contents(STDIN);' : '')
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["doku_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_FLUECHTIG' => "$dir/fluechtig", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_PATIENTEN_MELDUNGEN' => "$dir/meldungen", 'PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PATH' => '/usr/bin:/bin']);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function ort(string $o): string { return preg_match('/#ORT=(.*)$/', $o, $m) ? $m[1] : ''; }
function code(string $o): int { return preg_match('/#CODE=(\d+)/', $o, $m) ? (int)$m[1] : 0; }
function js(string $o): array { return json_decode((string)preg_replace('/\n#CODE=.*$/s', '', $o), true) ?? []; }
$post = static fn(array $d): array => $d + ['praxisherz-csrf' => CSRF];
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$ruf = static fn(string $weg, array $d, string $rechte = ALLE): string => aufruf($dir, "/doku$weg", $rechte, null, $kopf, (string)json_encode($d));

// Zugang
check(code(aufruf($dir, '/doku/', '')) === 403, 'ohne Recht kein Zugang');
$o = aufruf($dir, '/doku/', ALLE);
check(code($o) === 200 && str_contains($o, 'id="gd-wahl"') && str_contains($o, 'id="gd-plus"') && str_contains($o, 'Keine offene Aufnahme.') && str_contains($o, 'id="gd-start"') === false && !str_contains($o, 'style="'), 'leere Startseite');
check(code(aufruf($dir, '/doku/einstellungen', ALLE)) === 403 && code(aufruf($dir, '/doku/einstellungen', '', null, [], null, 'admin')) === 200 && code(aufruf($dir, '/doku/einstellungen', 'einstellungen')) === 200, 'Einstellungen nur mit Recht');
check(code(aufruf($dir, '/doku/', 'einstellungen')) === 303 && code(aufruf($dir, '/doku/offen', 'einstellungen')) === 403 && code(aufruf($dir, '/doku/offen', ALLE)) === 303, 'wer nur einstellen darf, sieht keine Gespräche');
check(code(aufruf($dir, '/doku/gibtsnicht', ALLE)) === 404 && code(aufruf($dir, '/doku/assets/doku.js', ALLE)) === 200 && code(aufruf($dir, '/doku/assets/..%2Fx', ALLE)) === 404, 'unbekannte Seite, Dateien');
check(js(aufruf($dir, '/doku/hinweise', ALLE)) === ['hinweise' => []], 'Hinweise leer');

// Einstellungen: KI, Anweisung, Akte
$ein = static fn(array $d, string $rechte = 'einstellungen'): string => aufruf($dir, '/doku/einstellungen', $rechte, $post($d));
$o = aufruf($dir, '/doku/einstellungen', 'einstellungen');
foreach (['ki', 'anweisung', 'akte', 'aufbewahrung'] as $x) check(str_contains($o, 'id="' . $x . '" data-symbol='), "Bereich $x");
check(str_contains($o, 'data-einst') && str_contains($o, 'nicht freigegeben') && str_contains($o, 'im Praxisnetz') && str_contains($o, 'Externer Dienst') && str_contains($o, '7 Tage') && str_contains($o, '30 Tage') && !str_contains($o, 'style="'), 'Einstellungen vollständig');
check(preg_match('/name="freigeben"[^>]*checked|name="(ton|text)_ja"[^>]*checked/', $o) === 0, 'Freigabe und Zustimmung nie vorangekreuzt');
check(code(aufruf($dir, '/doku/einstellungen', 'einstellungen', ['aktion' => 'ki'])) === 403 && code($ein(['aktion' => 'ki'], ALLE)) === 403, 'Einstellungen ohne CSRF oder Recht');
$o = $ein(['aktion' => 'ki', 'ton_anbieter' => 'bbbbbbbb', 'text_anbieter' => '']);
check(str_contains(ort($o), 'fehler=') && str_ends_with(ort($o), '#ki'), 'extern ohne Zustimmung abgelehnt: ' . ort($o));
check(str_contains(ort($ein(['aktion' => 'ki', 'ton_anbieter' => 'aaaaaaaa', 'text_anbieter' => 'aaaaaaaa', 'sprecher' => '1'])), 'ok='), 'KI gewählt');
preg_match('/name="gesehen" value="([^"]+)"/', aufruf($dir, '/doku/einstellungen', 'einstellungen'), $m);
check(str_contains(ort($ein(['aktion' => 'anweisung', 'text' => 'x', 'vorgabe' => '1', 'freigeben' => '1', 'gesehen' => 'anders'])), 'fehler='), 'Anweisung inzwischen geändert');
$z = ort($ein(['aktion' => 'anweisung', 'text' => 'x', 'vorgabe' => '1', 'freigeben' => '1', 'gesehen' => $m[1]]));
check(str_contains($z, 'ok='), 'Vorgabe freigegeben: ' . $z);
check(str_contains(aufruf($dir, '/doku/einstellungen', 'einstellungen'), 'Freigegeben von Dr. Tom Muster'), 'Freigabe mit Namen');
check(!str_contains(aufruf($dir, '/doku/einstellungen', 'einstellungen'), 'name="kuerzel') && str_contains(ort($ein(['aktion' => 'akte', 'art' => 'eins'])), 'fehler='), 'Eintragsarten sind fest, keine Auswahl');
check(!str_contains(aufruf($dir, '/doku/?fehler=Gefaelscht&z=0', ALLE), 'Gefaelscht'), 'fremde Meldung in der Adresse wird nicht gezeigt');

// Start aus T2med: GDT gilt, der Link mit FHIR-Kontext ist gesperrt
$satz = ''; foreach ([['8000', '6302'], ['9206', '3'], ['3000', '4711'], ['3101', 'Beispiel'], ['3102', 'Erika'], ['3103', '01011970'], ['3110', '2'], ['8402', 'ALLG00']] as [$f, $w]) $satz .= sprintf('%03d', strlen($w) + 9) . $f . $w . "\r\n";
$starter = static fn(array $d, string $gep = '1', array $mehr = []): string => aufruf($dir, '/starter/doku', '', null, $mehr + ['PRAXISHERZ_OEFFENTLICH' => 'starter', 'PRAXISHERZ_STARTER_GEPRUEFT' => $gep], (string)json_encode($d));
$gdt = ['aktion' => 'doku', 'arbeitsplatz' => PLATZ, 'gdt' => base64_encode($satz)];
check(code($starter($gdt, '0')) === 401 && code($starter($gdt, '1', ['HTTP_ORIGIN' => 'https://boese.example.org'])) === 403, 'Starter nur nach Prüfung und nie aus dem Browser');
$o = $starter(['aktion' => 'doku', 'context_id' => 'c1', 'oauth_token' => 't', 'fhir_base_url' => 'https://t2med.example.org/x']);
check(code($o) === 422 && !str_contains($o, 'launch='), 'Link mit FHIR-Kontext gesperrt, solange die API aus ist');
$url = js($starter($gdt))['url'] ?? '';
check(preg_match('/#launch=([0-9a-f]{64})/', $url, $m) === 1 && !str_contains($url, '4711'), 'Startadresse ohne Patientenangaben: ' . $url);
check(code(aufruf($dir, '/doku/start-einloesen', ALLE, ['code' => $m[1]])) === 403 && code(aufruf($dir, '/doku/start-einloesen', 'einstellungen', $post(['code' => $m[1]]))) === 403, 'Einlösen nur mit CSRF und Recht');
$ziel = js(aufruf($dir, '/doku/start-einloesen', ALLE, $post(['code' => $m[1]])))['ziel'] ?? '';
check(preg_match('~^/doku/\?s=([0-9a-f]{32})$~D', $ziel, $x) === 1, 'Ziel nur mit Kennung: ' . $ziel);
check(code(aufruf($dir, '/doku/start-einloesen', ALLE, $post(['code' => $m[1]]))) === 410, 'Startcode nur einmal');
$s = $x[1];
// Von selbst aufnehmen: ab Werk aus, nur beim leeren Gespräch
$nochmal = static function () use ($starter, $gdt, $dir, $post): array {
    preg_match('/#launch=([0-9a-f]{64})/', js($starter($gdt))['url'] ?? '', $m);
    return js(aufruf($dir, '/doku/start-einloesen', ALLE, $post(['code' => $m[1] ?? ''])));
};
check(!isset($nochmal()['aufnehmen']), 'ab Werk nimmt der Aufruf nichts auf');
$vs = ['aktion' => 'von-selbst', 'an' => '1'];
check(str_contains(ort(aufruf($dir, '/doku/einstellungen', 'einstellungen', $post($vs))), 'fehler='), 'einschalten darf nur ein Admin');
check(str_contains(ort(aufruf($dir, '/doku/einstellungen', '', $post($vs), [], null, 'admin')), 'ok='), 'eingeschaltet');
check(($nochmal()['aufnehmen'] ?? '') === $s, 'eingeschaltet: leeres Gespräch gleich aufnehmen');
// Wörterliste: Formular steht da, speichern mit Recht „einstellungen“, ein veraltetes Formular überschreibt nichts
$o = aufruf($dir, '/doku/einstellungen', 'einstellungen');
check(preg_match('/value="woerter">.*?name="gesehen" value="([0-9a-f]{64})".*?name="text"/s', $o, $m) === 1, 'Formular der Wörterliste');
$wl = ['aktion' => 'woerter', 'gesehen' => $m[1] ?? '', 'text' => 'Apixaban: a pixaban'];
check(!str_contains(ort(aufruf($dir, '/doku/einstellungen', 'aufnehmen', $post($wl))), 'ok='), 'Wörterliste nicht ohne Recht');
check(str_contains(ort(aufruf($dir, '/doku/einstellungen', 'einstellungen', $post($wl))), 'ok='), 'Wörterliste gespeichert');
aufruf($dir, '/doku/einstellungen', 'einstellungen', $post(['text' => ''] + $wl));
check(str_contains(aufruf($dir, '/doku/einstellungen', 'einstellungen'), '>Apixaban: a pixaban</textarea>'), 'veraltetes Formular ändert nichts');
$o = aufruf($dir, $ziel, ALLE);
check(str_contains($o, 'Beispiel') && str_contains($o, '01.01.1970') && str_contains($o, 'id="gd-start"') && str_contains($o, 'id="gd-senden"') && preg_match('/id="gd-ja"[^>]*checked/', $o) === 0 && !str_contains($o, 'style="'), 'Gespräch mit Patient, Einverständnis nicht vorangekreuzt');
check(str_contains($o, 'In die Akte</button>') && preg_match('/id="gd-zurliste" href="#gd-spalte">.*?Offene Aufnahmen \(<b>1<\/b>\)/s', $o) === 1 && !str_contains($o, 'class="zaehler leise"'), 'Sprung zu den offenen Aufnahmen, ohne Aufgaben keine Zahl am Knopf');
check(!str_contains(aufruf($dir, $ziel, 'aufnehmen'), 'id="gd-senden"'), 'ohne Recht kein Knopf zum Übertragen');
check(str_contains(aufruf($dir, '/doku/?s=' . str_repeat('0', 32), ALLE), 'gibt es nicht mehr'), 'unbekanntes Gespräch');

// Aufnahme in Teilen
$f = '1111111111111111';
check(code(aufruf($dir, '/doku/aufnahme-start', ALLE, null, [], '{}')) === 403 && code($ruf('/aufnahme-start', ['s' => $s], 'einstellungen')) === 403, 'Aufnahme nur mit CSRF und Recht');
check(code($ruf('/aufnahme-start', ['s' => $s, 'fenster' => $f, 'einverstanden' => 1])) === 422, 'Einverständnis muss ausdrücklich „true“ sein');
check(js($ruf('/aufnahme-start', ['s' => $s, 'fenster' => $f, 'einverstanden' => true])) === ['ok' => true, 'nr' => 1], 'Aufnahme begonnen');
check(js($ruf('/aufnahme-start', ['s' => $s, 'fenster' => '2222222222222222', 'einverstanden' => true]))['konflikt'] === true, 'zweites Fenster wartet');
$ton = "\x1A\x45\xDF\xA3" . random_bytes(4000);
$teil = static fn(string $daten, string $von): string => aufruf($dir, '/doku/aufnahme-teil', ALLE, null, $kopf + ['HTTP_X_DOKU_S' => $s, 'HTTP_X_DOKU_NR' => '1', 'HTTP_X_DOKU_VON' => $von], $daten);
check(code($teil('x', '-1')) === 400 && js($teil(substr($ton, 0, 3000), '0')) === ['ok' => true, 'da' => 3000], 'Teil roh angenommen');
$o = $ruf('/aufnahme-ende', ['s' => $s, 'nr' => 1, 'laenge' => strlen($ton), 'g' => 1, 'e' => 1, 'fenster' => $f]);
check(code($o) === 409 && js($o)['da'] === 3000, 'fehlender Rest wird nachgefordert');
$teil(substr($ton, 3000), '3000');
$j = js($ruf('/aufnahme-ende', ['s' => $s, 'nr' => 1, 'laenge' => strlen($ton), 'g' => 1, 'e' => 1, 'fenster' => $f]));
for ($i = 0; $i < 5 && ($j['wartet'] ?? true); $i++) $j = js($ruf('/nachsehen', ['s' => $s, 'g' => 0, 'e' => 0, 'fenster' => $f]));
$j = js($ruf('/nachsehen', ['s' => $s, 'g' => 0, 'e' => 0, 'fenster' => $f]));
check(str_contains($j['gespraech'], '[Sprecher 1] Husten') && $j['entwurf']['anamnese'] === 'Husten seit 3 Tagen' && $j['grund'] === '', 'Text und Entwurf sind da: ' . json_encode($j));

// Speichern, zwei Fenster, Übertragen
$n = js($ruf('/speichern', ['s' => $s, 'g' => $j['g'], 'e' => $j['e'], 'fenster' => $f, 'felder' => ['anamnese' => 'Husten <b>', 'befund' => '', 'therapie' => 'Ruhe 5 Tage', 'prozedere' => '']]));
check($n['ok'] === true && $n['e'] === $j['e'] + 1 && str_contains($n['zahlen']['therapie'] ?? '', '5'), 'gespeichert, unbelegte Zahl gemeldet');
$o = $ruf('/speichern', ['s' => $s, 'g' => $j['g'], 'e' => $j['e'], 'fenster' => $f, 'felder' => ['anamnese' => 'anderes']]);
check(code($o) === 409 && js($o)['konflikt'] === true, 'zweites Fenster: 409');
$o = aufruf($dir, $ziel, ALLE);
check(str_contains($o, 'Husten &lt;b&gt;') && !str_contains($o, 'Husten <b>'), 'Text maskiert');
check(!isset($nochmal()['aufnehmen']), 'steht schon etwas da, beginnt nichts von selbst');
$h = aufruf($dir, '/doku/hinweise', ALLE);
check(js($h)['hinweise'][0]['zahl'] === 1 && !str_contains($h, 'Beispiel') && !str_contains($h, '4711') && js(aufruf($dir, '/doku/hinweise', 'einstellungen')) === ['hinweise' => []], 'Hinweis nur mit Zahl');
$o = aufruf($dir, '/doku/?b=offen', ALLE);
check(str_contains($o, 'Beispiel, Erika') && str_contains($o, 'zu prüfen'), 'Liste der offenen Aufnahmen');
preg_match('/name="p" value="([0-9a-f]{16})"/', aufruf($dir, $ziel, ALLE), $wem);
$tun = static fn(array $d, string $rechte = ALLE): string => aufruf($dir, '/doku/', $rechte, $post($d + ['s' => $s, 'p' => $wem[1]]));
$felder = ['anamnese' => 'Husten', 'befund' => '', 'therapie' => 'Ruhe', 'prozedere' => ''];
check(str_contains(ort($tun(['aktion' => 'uebertragen', 'geprueft' => '1', 'e_nr' => (string)$n['e'], 'felder' => $felder], 'aufnehmen')), 'fehler='), 'Übertragen nur mit Recht');
check(str_contains(ort($tun(['aktion' => 'uebertragen', 'e_nr' => (string)$n['e'], 'felder' => $felder])), 'fehler=') && !glob("$dir/gdt/gdt-*"), 'ohne Haken wird nichts übertragen');
preg_match('/id="gd-enr" value="(\d+)"/', aufruf($dir, $ziel, ALLE), $m);
check(str_contains(urldecode(ort($tun(['aktion' => 'uebertragen', 'geprueft' => '1', 'e_nr' => $m[1], 'felder' => $felder, 'p' => 'ohne']))), 'inzwischen geändert') && !glob("$dir/gdt/gdt-*"), 'anderer Patient als auf der Seite: nichts übertragen');
$o = $tun(['aktion' => 'uebertragen', 'geprueft' => '1', 'e_nr' => $m[1], 'felder' => $felder]);
$d = glob("$dir/gdt/gdt-*.json");
check(str_contains(ort($o), 'ok=') && count($d) === 1 && json_decode((string)file_get_contents($d[0]), true)['text'] === "ANAMNESE\nHusten\n\nTHERAPIE\nRuhe", 'per GDT an den PC: ' . urldecode(ort($o)));
check(str_contains(ort($tun(['aktion' => 'uebertragen', 'geprueft' => '1', 'e_nr' => $m[1], 'felder' => $felder])), 'fehler=') && count(glob("$dir/gdt/gdt-*.json")) === 1, 'Neu laden überträgt nichts doppelt');
$o = aufruf($dir, $ziel, ALLE);
check(str_contains($o, 'class="card gd-fertig"') && !str_contains($o, 'id="gd-senden"') && !str_contains($o, 'Noch einmal übertragen'), 'übertragenes Gespräch ist fest');
$kennung = substr(basename($d[0]), 4, -5);
unlink($d[0]); file_put_contents("$dir/gdt/quittung-$kennung.json", json_encode(['stand' => 'fehler', 'text' => 'Ordner nicht beschreibbar', 'zeit' => time()]));
check(js($ruf('/nachsehen', ['s' => $s]))['gdt_art'] === 'err' && str_contains(aufruf($dir, $ziel, ALLE), 'Noch einmal übertragen'), 'am PC nicht geschrieben: gemeldet, neuer Versuch möglich');
check(js(aufruf($dir, '/doku/hinweise', ALLE))['hinweise'][0]['stufe'] === 'err', 'Fehler auch auf der Startseite');

// Patient beim Modulwechsel
foreach (['/doku/patient-uebergabe', '/doku/uebergabe-einloesen'] as $x) check(code(aufruf($dir, $x, ALLE, ['ziel' => 'sono'])) === 403 && code(aufruf($dir, $x, 'einstellungen', $post([]))) === 403 && code(aufruf($dir, $x, ALLE, $post(['kontext' => 'x', 'ziel' => 'sono', 'von' => 'sono', 'code' => 'x']))) === 409, 'Weitergabe nur mit CSRF und Recht');

// Bestätigungen: nur Admins schalten
$adm = static fn(array $d): string => aufruf($dir, '/doku/einstellungen', '', $post($d), [], null, 'admin');
$aus = ['aktion' => 'bestaetigung', 'art' => 'geprueft', 'an' => '0'];
check(str_contains(ort($ein($aus)), 'fehler=') && !str_contains(aufruf($dir, '/doku/einstellungen', 'einstellungen'), 'value="bestaetigung"'), 'ohne Admin kein Schalter');
$n = js($ruf('/neu', []))['s'];
check(str_contains(aufruf($dir, '/doku/?s=' . $n, ALLE), 'id="gd-geprueft"'), 'Haken ab Werk da');
check(str_contains(ort($adm($aus)), 'ok=') && str_contains(ort($adm(['art' => 'einverstanden'] + $aus)), 'ok='), 'Admin schaltet aus');
$o = aufruf($dir, '/doku/?s=' . $n, ALLE);
check(!str_contains($o, 'id="gd-geprueft"') && !str_contains($o, 'id="gd-ja"') && str_contains($o, 'id="gd-senden"'), 'beide Haken weg');
check(str_contains(aufruf($dir, '/doku/einstellungen', '', null, [], null, 'admin'), 'Ausgeschaltet von'), 'steht da, wer ausgeschaltet hat');
$adm(['an' => '1'] + $aus); $adm(['an' => '1', 'art' => 'einverstanden'] + $aus);
aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'loeschen', 's' => $n]));

// Aufnahme ohne Patient, später zuordnen
check(code(aufruf($dir, '/doku/neu', ALLE, null, [], '{}')) === 403 && code($ruf('/neu', [], 'einstellungen')) === 403, 'neue Aufnahme nur mit CSRF und Recht');
$j = js($ruf('/neu', []));
$n = $j['s'];
check(preg_match('/^[0-9a-f]{32}$/D', $n) === 1 && $j['p'] === 'ohne' && str_contains($j['zeile'], 'Ohne Patient') && str_contains($j['zeile'], 'zuordnen'), 'Aufnahme ohne Patient: ' . json_encode($j));
$j = js($ruf('/speichern', ['s' => $n, 'g' => $j['g'], 'e' => $j['e'], 'fenster' => $f, 'felder' => ['anamnese' => 'Husten', 'befund' => '', 'therapie' => '', 'prozedere' => '']]));
check(str_contains($j['grund'], 'Noch ohne Patient') && str_contains($j['zeile'], 'zu prüfen'), 'ohne Patient geht nichts in die Akte');
$zu = static fn(array $p, string $vorher, string $rechte = ALLE): string => $ruf('/zuordnen', ['s' => $n, 'vorher' => $vorher, 'patient' => $p, 'g' => 1, 'e' => $j['e'], 'fenster' => $f], $rechte);
$max = ['nummer' => '0815', 'nachname' => 'Muster', 'vorname' => 'Max', 'geburtsdatum' => '1980-02-03'];
check(code($zu($max, 'ohne', 'einstellungen')) === 403 && code($zu(['geburtsdatum' => '1980-02-30'] + $max, 'ohne')) === 422 && code($zu(['nachname' => ''] + $max, 'ohne')) === 422 && code($zu(['nummer' => '1 or 1'] + $max, 'ohne')) === 422, 'Zuordnen geprüft');
$z = js($zu($max, 'ohne'));
check($z['ok'] === true && $z['p'] !== 'ohne' && $z['grund'] === '' && str_contains($z['zeile'], 'Muster, Max'), 'zugeordnet, darf übertragen werden: ' . json_encode($z));
check(code($zu($max, 'ohne')) === 200 && code($zu(['nummer' => '99', 'nachname' => 'Anders'] + $max, 'ohne')) === 409, 'zweiter Klick schadet nicht, zweites Fenster überschreibt nicht');
$o = aufruf($dir, '/doku/?s=' . $n, ALLE);
check(str_contains($o, 'Nr. 815') && str_contains($o, 'data-ph-oeffnet=') && str_contains($o, 'value="patient-weg"') && !str_contains($o, 'id="gd-wahl"'), 'Patientenleiste mit Mülltonne');
check(str_contains(ort(aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'patient-weg', 's' => $n, 'vorher' => 'falsch']))), 'fehler=') && str_contains(ort(aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'patient-weg', 's' => $n, 'vorher' => $z['p']]))), 'ok='), 'Patient entfernen');
check(str_contains(aufruf($dir, '/doku/?s=' . $n, ALLE), 'id="gd-wahl"'), 'danach wieder zu wählen');
check(str_contains(ort(aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'loeschen', 's' => $n]))), 'ok='), 'Löschen');
check(str_contains(ort(aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'unsinn']))), 'fehler='), 'unbekannte Aktion');

// Danach zu tun: Karte, Weitergeben, Seite für den Empfang mit eigenem Recht
$j = js($ruf('/neu', ['patient' => $max]));
$n = $j['s'];
$o = aufruf($dir, '/doku/?s=' . $n, ALLE);
check(str_contains($o, 'Danach zu tun') && str_contains($o, 'name="punkte[]" value="Blutabnahme"') && !preg_match('~name="punkte\[\]"[^>]* checked~', $o) && str_contains($o, 'id="gd-diktat"') && substr_count($o, 'data-diktat="') === 4, 'Karte ohne angehakte Punkte, Knöpfe zum Diktieren');
$gabe = str_repeat('a1', 8);
$geben = static fn(array $d, string $rechte = ALLE): string => ort(aufruf($dir, '/doku/', $rechte, $post($d + ['aktion' => 'danach', 's' => $n, 'p' => $j['p'], 'gabe' => $gabe])));
check(str_contains($geben([]), 'fehler=') && str_contains($geben(['punkte' => ['Blutabnahme'], 'p' => 'falsch']), 'fehler='), 'nichts gewählt, anderer Patient');
check(str_contains($geben(['punkte' => ['Blutabnahme'], 'neu' => 'Überweisung <b>Orthopädie</b>']), 'ok=2+Aufgaben') && str_contains($geben(['punkte' => ['Blutabnahme']]), 'ok=Schon'), 'weitergegeben, zweimal schadet nicht');
$o = aufruf($dir, '/doku/?s=' . $n, ALLE);
check(str_contains($o, 'An den Empfang gegeben') && !str_contains($o, 'value="Blutabnahme"') && str_contains($o, 'value="danach-zurueck"'), 'steht an der Karte, nicht mehr in der Auswahl');
check(code(aufruf($dir, '/doku/', 'aufgaben')) === 303 && ort(aufruf($dir, '/doku/?s=' . $n, 'einstellungen')) === '' && code($ruf('/nachsehen', ['s' => $n], 'aufgaben')) === 403 && code(aufruf($dir, '/doku/aufgaben', 'einstellungen')) === 403, 'Empfang sieht nie das Gespräch');
$o = aufruf($dir, '/doku/aufgaben', 'aufgaben');
check(preg_match('/Aufgaben<span class="zaehler leise">[1-9]/', $o) === 1, 'Zahl am Knopf „Aufgaben“');
check(code($o) === 200 && str_contains($o, 'Muster, Max') && str_contains($o, 'Überweisung &lt;b&gt;Orthopädie&lt;/b&gt;') && !str_contains($o, '?s=') && !str_contains($o, 'style="'), 'Liste für den Empfang');
$h = js(aufruf($dir, '/doku/hinweise', 'aufgaben'))['hinweise'];
check(count($h) === 1 && $h[0]['zahl'] === 2 && !str_contains((string)json_encode($h), 'Muster') && !str_contains((string)json_encode(js(aufruf($dir, '/doku/hinweise', ALLE))), 'Sprechzimmer'), 'Hinweis nur für den Empfang, nur die Zahl');
preg_match('~name="aktion" value="erledigt"><input type="hidden" name="id" value="(\d+)"~', $o, $m);
check(str_contains(ort(aufruf($dir, '/doku/aufgaben', 'aufgaben', $post(['aktion' => 'erledigt', 'id' => $m[1]]))), 'ok=Erledigt') && str_contains(ort(aufruf($dir, '/doku/aufgaben', 'aufgaben', $post(['aktion' => 'erledigt', 'id' => $m[1]]))), 'ok=War')
    && str_contains(aufruf($dir, '/doku/aufgaben?b=erledigt', 'aufgaben'), 'value="zurueck"') && str_contains(ort(aufruf($dir, '/doku/aufgaben', 'aufgaben', $post(['aktion' => 'zurueck', 'id' => $m[1]]))), 'ok=Die'), 'abhaken und zurückholen');
check(code(aufruf($dir, '/doku/aufgaben', 'einstellungen', $post(['aktion' => 'erledigt', 'id' => $m[1]]))) === 403, 'abhaken nur mit Recht');
check(str_contains(ort(aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'danach-zurueck', 's' => $n, 'gabe' => $gabe]))), 'ok=Zur'), 'Zurücknehmen');
$o = aufruf($dir, '/doku/einstellungen', 'einstellungen');
preg_match('~id="danach".*?name="gesehen" value="([0-9a-f]{64})"~s', $o, $m);
check(str_contains(ort(aufruf($dir, '/doku/einstellungen', 'einstellungen', $post(['aktion' => 'danach', 'liste' => "Rezept\nEKG", 'gesehen' => $m[1]]))), 'ok=') && str_contains(aufruf($dir, '/doku/?s=' . $n, ALLE), 'value="EKG"')
    && str_contains(ort(aufruf($dir, '/doku/einstellungen', 'einstellungen', $post(['aktion' => 'danach', 'liste' => 'x', 'gesehen' => $m[1]]))), 'fehler='), 'Vorschlagsliste der Praxis');
aufruf($dir, '/doku/', ALLE, $post(['aktion' => 'loeschen', 's' => $n]));

// Ohne Weg aus T2med steht der Grund da
$verbinden(['gdt' => false, 'aufruf' => false, 'ohne' => false]);
check(str_contains(aufruf($dir, '/doku/', ALLE), 'Einrichtung → T2med → Zugang je Modul'), 'ohne Weg: wohin');
echo "Doku Seiten: alle Tests bestanden\n";
