<?php
declare(strict_types=1);
// Gemeinsames für die Seitentests des QM (austausch_seiten.php, sicherheit_seiten.php, lernen_seiten.php): Einstieg public/index.php je Aufruf in einem
// eigenen PHP-Prozess mit open_basedir, eigener Datenordner je Test. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
define('ORDNER', $dir);
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), ORDNER . '/fristen.json');      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const NAMEN = ['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'];
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => []]];

/** Eine Seite aufrufen; „#CODE=…“ und das Ziel einer Weiterleitung „#ORT=…“ stehen am Ende. $roh: Körper einer rohen POST-Anfrage. */
function aufruf(string $uri, string $wer, string $rechte, ?array $post = null, ?string $roh = null, array $kopf = [], string $rolle = 'mitarbeiter'): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/qm', 'PRAXISHERZ_BENUTZER' => $wer, 'PRAXISHERZ_NAME' => rawurlencode(NAMEN[$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode((string)json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . (isset($GLOBALS["qm_ort"]) ? "\n#ORT=" . $GLOBALS["qm_ort"] : ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRISTEN_DATEI' => ORDNER . '/fristen.json', 'PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN' => ORDNER . '/austausch', 'PRAXISHERZ_AUSTAUSCH_DOKUMENTE' => ORDNER . '/dokumente', 'PRAXISHERZ_DATEN' => ORDNER . '/daten', 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
/** Aktion eines Formulars absenden. */
function tut(string $uri, string $aktion, array $felder, string $wer = 'erika', string $rechte = 'lesen', string $rolle = 'mitarbeiter'): string {
    return aufruf($uri, $wer, $rechte, ['aktion' => $aktion, 'praxisherz-csrf' => str_repeat('b', 64)] + array_map(static fn(mixed $w): mixed => is_int($w) ? (string)$w : $w, $felder), null, [], $rolle);
}
/** Ziel der Weiterleitung nach einer Aktion. */
function ort(string $s): string { return preg_match('/#ORT=(.*)/', $s, $m) ? $m[1] : ''; }
/** Wurde die Aktion mit einer Fehlermeldung abgelehnt? */
function abgelehnt(string $s, string $teil = ''): bool { return str_contains(ort($s), 'fehler=') && ($teil === '' || str_contains(urldecode(ort($s)), $teil)); }
function db(): PDO { return new PDO('sqlite:' . ORDNER . '/daten/qm.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
/** Regeln für jede Seite: antwortet, kein style-Attribut, höchstens ein aktiver Knopf der Kopfleiste. */
function seite(string $uri, string $wer = 'erika', string $rechte = 'lesen', string $rolle = 'mitarbeiter'): string {
    $o = aufruf($uri, $wer, $rechte, null, null, [], $rolle);
    check(str_contains($o, '#CODE=200') && !str_contains($o, ' style="'), "$uri: Seite antwortet ohne style-Attribut");
    return $o;
}
