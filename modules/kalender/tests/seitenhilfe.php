<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Gemeinsames der Seitentests: Jede Anfrage läuft in einem eigenen Prozess mit open_basedir wie im Betrieb; dort ist es Dienstag, 12.01.2027, 10:02 Uhr. Nur erfundene Daten.
if (($argv[1] ?? '') === 'anfrage') {
    [, , $dir, $k] = $argv;
    $a = json_decode(base64_decode($k), true);
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post'];
    $GLOBALS['kal_test_modul'] = null;
    putenv('PRAXISHERZ_KALENDER_JETZT=' . (new DateTimeImmutable('2027-01-12 10:02', new DateTimeZone('Europe/Berlin')))->getTimestamp());
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['kal_test_modul'] = new PraxisherzModul('kalender', $_SERVER, "$dir/verb", "$dir/schluessel");
    PraxisherzPatienten::$ordner = is_dir("$dir/patienten") ? "$dir/patienten" : "$dir/daten/keine";
    PraxisherzPatienten::$meldungen = "$dir/meldungen";
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['kal_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
$dir = einrichten();
$wurzel = dirname(__DIR__, 3);
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'kalender,absagen_alle,einstellen', array $server = []): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null ? 'GET' : 'POST', 'REQUEST_URI' => '/kalender' . $pfad, 'PRAXISHERZ_PFAD' => '/kalender', 'PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode(json_encode($a))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_KALENDER_TELEFON' => "$dir/austausch", 'PRAXISHERZ_KALENDER_HOMEPAGE' => "$dir/homepage", 'PRAXISHERZ_KALENDER_PERSONAL' => "$dir/personal", 'PATH' => (string)getenv('PATH')]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p);
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => $html] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}
$tun = static fn(array $p, string $rechte = 'kalender,absagen_alle,einstellen', array $server = []): array => anfrage('/aktion', $p + ['praxisherz-csrf' => CSRF], $rechte, $server);
$text = static function (array $a): string { parse_str((string)parse_url($a['ort'], PHP_URL_QUERY), $q); return (string)($q['ok'] ?? $q['fehler'] ?? ''); };
