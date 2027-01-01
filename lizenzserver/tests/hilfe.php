<?php
declare(strict_types=1);
// Gemeinsames für freischaltung.php und regelpakete.php: ein eigener Lizenzserver mit leerer Datenbank über den echten Eingang.
namespace Praxisherz\Lizenzserver;

date_default_timezone_set('Europe/Berlin');      // wie der Lizenzserver, sonst weicht das Datum um Mitternacht ab

foreach (['Lizenzen', 'Einrichtung', 'Schema', 'Zuordnung', 'Freischaltungen', 'Zugang', 'Regelpakete', 'Post', 'Totp'] as $k) require __DIR__ . '/../src/' . $k . '.php';
const PASSWORT = 'Testpasswort-für-die-Verwaltung';
$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
$repo = dirname(__DIR__, 2);
$d = sys_get_temp_dir() . '/frei-test-' . bin2hex(random_bytes(6));
mkdir($d . '/daten', 0700, true);
mkdir($d . '/quelle', 0700);
register_shutdown_function(static function () use ($d) { exec('rm -r ' . escapeshellarg($d)); });
file_put_contents($d . '/quelle/releases.json', '[]');
$config = (new Einrichtung($d . '/daten'))->speichern([], PASSWORT, '', '', 'https://lizenz.example.org');
$config['quelle'] = 'ordner:' . $d . '/quelle';
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export($config, true) . ";\n");
$geheim = base64_decode($config['signierschluessel']);
$lizenzen = new Lizenzen($d . '/daten/lizenzen.sqlite', $geheim);
$db = Lizenzen::verbindung($d . '/daten/lizenzen.sqlite');

/** @param list<string> $befehl */
function starten(array $befehl, int $port, array $env = []): void {
    $p = proc_open($befehl, [1 => ['file', '/dev/null', 'w'], 2 => ['file', $GLOBALS['d'] . '/fehler.log', 'a']], $_, dirname(__DIR__) . '/public', $env + getenv());
    register_shutdown_function(static function () use ($p) { proc_terminate($p); });
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
}
file_put_contents($d . '/sendmail.sh', 'cat > ' . $d . '/mail.txt');
require_once __DIR__ . '/ports.php';
$smtp = freierPort();
do $port = freierPort(); while ($port === $smtp);
starten([PHP_BINARY, __DIR__ . '/smtp-nachbau.php', (string)$smtp, $d . '/post.json'], $smtp);
starten([PHP_BINARY, '-d', 'sendmail_path=sh ' . $d . '/sendmail.sh', '-d', 'upload_max_filesize=9M', '-d', 'post_max_size=12M', '-S', '127.0.0.1:' . $port, dirname(__DIR__) . '/public/index.php'], $port,
    ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten', 'LIZENZSERVER_SMTP' => 'smtp://127.0.0.1:' . $smtp]);

function anfrage(string $pfad, array $kopf = [], array|string|null $post = null): array {
    global $port, $d;
    $c = curl_init('http://127.0.0.1:' . $port . $pfad);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $d . '/kekse.txt', CURLOPT_COOKIEFILE => $d . '/kekse.txt', CURLOPT_HTTPHEADER => $kopf, CURLOPT_TIMEOUT => 20]);
    if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $post);
    $text = (string)curl_exec($c);
    return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $text];
}
$seite = '';
/** POST in der Verwaltung mit frischer CSRF-Marke. */
function aktion(string $pfad, array $felder): string {
    global $seite;
    preg_match('/name="csrf" value="([0-9a-f]{32})"/', anfrage('/verwaltung' . $pfad)[1], $m);
    return $seite = anfrage('/verwaltung' . $pfad, [], ['csrf' => $m[1] ?? ''] + $felder)[1];
}
/** Unterschrift prüfen und lesen */
function lesen(array $a): ?array {
    global $geheim;
    $daten = (string)base64_decode($a['daten'] ?? '');
    $s = (string)base64_decode($a['signatur'] ?? '');
    return strlen($s) === 64 && sodium_crypto_sign_verify_detached($s, $daten, sodium_crypto_sign_publickey_from_secretkey($geheim)) ? json_decode($daten, true) : null;
}
/** GET wie ein Praxisserver. @return array{0:int,1:array} */
function holen(string $pfad, string $server, string $zugang = '', string $schluessel = ''): array {
    [$code, $text] = anfrage($pfad, ['X-Praxisherz-Server: ' . $server, 'X-Praxisherz-Freischaltung: ' . $zugang, 'X-Praxisherz-Lizenz: ' . $schluessel]);
    return [$code, (array)json_decode($text, true)];
}
function post(): array { global $d; clearstatcache(); return is_file($d . '/post.json') ? json_decode((string)file_get_contents($d . '/post.json'), true) : []; }
function ende(string $was): never {
    global $fehler;
    echo $fehler === 0 ? "Lizenzserver ($was): alle Tests grün\n" : "Lizenzserver ($was): $fehler Fehler\n";
    exit($fehler === 0 ? 0 : 1);
}
