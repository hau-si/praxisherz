<?php
declare(strict_types=1);
// Gemeinsam für seiten.php und verbandbuch-seiten.php: public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, mit open_basedir). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
date_default_timezone_set('Europe/Berlin');   // wie das Modul, sonst stimmen Datumsvergleiche zwischen 0 und 1 Uhr nicht
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
$dir = sys_get_temp_dir() . '/personal-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/']));
// Löschfristen der Basis: nichts eingestellt. Die Datei liegt im Testordner, damit open_basedir sie zulässt.
define('FRISTEN', (array)json_decode((string)file_get_contents(fristen_attrappe()), true));
file_put_contents("$dir/verbindungen/personal.json", json_encode(FRISTEN));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => true, 'r' => []]];
const ALLE = 'eigenes,akte,gehalt,gespraeche,fortbildungen,zeiten,terminal,urlaub,dienstplan';

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/personal', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    if ($roh !== null) $server['CONTENT_LENGTH'] = (string)strlen($roh);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';'
        . ' $GLOBALS["pe_test_modul"] = new PraxisherzModul("personal", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["pe_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PERSONAL_AUSTAUSCH' => "$dir/austausch", 'PRAXISHERZ_PERSONAL_AUSTAUSCH_HOMEPAGE' => "$dir/homepage_personal", 'PATH' => '/usr/bin:/bin'] + (isset($GLOBALS['jetzt']) ? ['PRAXISHERZ_PERSONAL_JETZT' => (string)$GLOBALS['jetzt']] : []) + ($GLOBALS['umgebung'] ?? []);
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/personal.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
/** Weiterleitungsziel ohne die Kennung für „Rückgängig“ */
function ortR(string $o): string { return preg_replace('/&rueck=[0-9a-f]{16}(?=$|&|#)/', '', ort($o), 1, $n) . ($n === 1 ? '' : ' (ohne Rückgängig)'); }
function hinweise(string $o): array { return json_decode(trim(explode("\n#CODE", $o)[0]), true)['hinweise'] ?? []; }
function ort(string $o): string { return preg_match('/#ORT=(\S*)/', $o, $m) ? $m[1] : ''; }
$post = static fn(array $d) => $d + ['praxisherz-csrf' => str_repeat('b', 64)];
$tag = static fn(string $wann) => date('Y-m-d', strtotime($wann));
