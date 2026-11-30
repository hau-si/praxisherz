<?php
declare(strict_types=1);
// Download-Seite des Lizenzservers (download.praxisherz.de): Quelle mit Start-ISO und echter Abruf über den eingebauten PHP-Server.
//   php lizenzserver/tests/download.php      (ohne GitHub: Quelle „ordner:“, erfundene Datei statt echter ISO)
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Download.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
$d = sys_get_temp_dir() . '/download-test-' . bin2hex(random_bytes(6));
mkdir($d . '/daten', 0700, true);
mkdir($d . '/quelle', 0700);
register_shutdown_function(static function () use ($d) { exec('rm -r ' . escapeshellarg($d)); });

$iso = str_repeat('ISO-Testinhalt ', 1000);
$sha = hash('sha256', $iso);
file_put_contents($d . '/quelle/praxisherz-start.iso', $iso);
file_put_contents($d . '/quelle/releases.json', json_encode([
    ['tag_name' => 'core-v1.2.3', 'prerelease' => false, 'body' => '', 'published_at' => '2026-11-28T10:00:00Z', 'assets' => []],
    ['tag_name' => 'start-iso', 'prerelease' => true, 'published_at' => '2026-11-30T19:47:31Z',
        'body' => "Kleine Start-ISO Praxisherz.\n\nBauzweig: beta, Stand: 2b52df57d1d15f1b3a03bdfba7ba3d13dce80513\nSHA-256: $sha\n",
        'assets' => [['name' => 'praxisherz-start.iso', 'id' => 41, 'size' => strlen($iso)]]],
]));

// Quelle: die Start-ISO steht nicht in der Liste des Updaters, aber für die Download-Seite bereit.
$quelle = new Quelle('ordner:' . $d . '/quelle', '', $d . '/cache');
$liste = $quelle->releases('https://lizenz.example.org');
pruefe(count($liste) === 1 && $liste[0]['part'] === 'core', 'Start-ISO darf nicht in der Liste des Updaters stehen: ' . json_encode($liste));
$info = $quelle->startIso();
pruefe($info === ['groesse' => strlen($iso), 'datum' => '2026-11-30T19:47:31Z', 'sha256' => $sha, 'stand' => '2b52df5'], 'Angaben zur Start-ISO falsch: ' . json_encode($info));
pruefe(file_get_contents($quelle->startIsoDatei()) === $iso, 'Start-ISO nicht geliefert');
pruefe(str_contains($quelle->pruefen(), '1 Releases') && str_contains($quelle->pruefen(), 'Start-ISO vorhanden'), 'Zugangsprüfung: ' . $quelle->pruefen());
try { $quelle->datei('start-iso', 'praxisherz-start.iso'); pruefe(false, 'Start-ISO über den Updater-Weg geliefert'); } catch (Fehler $e) { pruefe($e->getCode() === 404, 'falscher Fehlercode'); }
// Neu gebaute ISO (neue Kennung bei GitHub): wird neu geladen, die alte Kopie verschwindet.
$roh = json_decode((string)file_get_contents($d . '/quelle/releases.json'), true);
$roh[1]['assets'][0]['id'] = 42;
file_put_contents($d . '/quelle/releases.json', json_encode($roh));
@unlink($d . '/cache/releases.json');
$neu = $quelle->startIsoDatei();
pruefe(str_contains($neu, 'start-iso-42__') && !glob($d . '/cache/start-iso-41__*'), 'alte ISO bleibt im Zwischenspeicher liegen');

// Seite: Voraussetzungen, Prüfsumme, Reiter; ohne ISO ein Hinweis statt Knopf.
$html = Download::seite($quelle->startIso(), '');
foreach (['Start-ISO', $sha, 'href="/praxisherz-start.iso"', 'Stand 30.11.2026', '4 GB Arbeitsspeicher', '50 GB Festplatte', '8 GB Arbeitsspeicher', '200 GB Festplatte',
    '4 Prozessorkerne', '2 Prozessorkerne', 'Proxmox', 'Hyper-V', 'VMware', 'VirtualBox', 'Unbeaufsichtigte Installation überspringen', 'Lizenzschlüssel', 'href="/download.css"'] as $t) {
    pruefe(str_contains($html, $t), "Seite enthält nicht: $t");
}
pruefe(!str_contains($html, '<script') && !str_contains($html, 'style="') && !preg_match('/kienzle/i', $html), 'Seite mit Skript, Inline-Stil oder altem Namen');
pruefe(str_contains(Download::seite(null, '/download'), 'gerade nicht verfügbar') && !str_contains(Download::seite(null, ''), 'praxisherz-start.iso" download'), 'Seite ohne ISO');

// Echter Abruf: eingebauter PHP-Server, Kopfzeile Host wie bei der Subdomain bzw. /download auf dem Lizenzserver.
$paar = sodium_crypto_sign_keypair();
file_put_contents($d . '/daten/config.php', '<?php return ' . var_export(['signierschluessel' => base64_encode(sodium_crypto_sign_secretkey($paar)), 'salz' => 'testsalz',
    'quelle' => 'ordner:' . $d . '/quelle', 'adresse' => 'https://lizenz.example.org'], true) . ';');
$port = 18000 + random_int(0, 999);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../public/index.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__ . '/../public',
    ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten', 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
register_shutdown_function(static function () use ($srv) { proc_terminate($srv); });
function holen(int $port, string $pfad, string $host): array {
    $c = curl_init("http://127.0.0.1:$port$pfad");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Host: $host"], CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
    $r = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $kopf = substr($r, 0, (int)curl_getinfo($c, CURLINFO_HEADER_SIZE));
    return [$code, $kopf, substr($r, strlen($kopf))];
}
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
[$code, $kopf, $body] = holen($port, '/', 'download.example.org');
pruefe($code === 200 && str_contains($body, $sha) && str_contains($kopf, "default-src 'none'"), "Seite auf der Subdomain: $code");
[$code, , $body] = holen($port, '/download.css', 'download.example.org');
pruefe($code === 200 && str_contains($body, '.reiter'), "Stylesheet: $code");
[$code, $kopf, $body] = holen($port, '/praxisherz-start.iso', 'download.example.org');
pruefe($code === 200 && $body === $iso && str_contains($kopf, 'attachment; filename="praxisherz-start.iso"'), "ISO auf der Subdomain: $code");
[$code, , $body] = holen($port, '/download', 'lizenz.example.org');
pruefe($code === 200 && str_contains($body, 'href="/download/praxisherz-start.iso"'), "Seite unter /download: $code");
[$code] = holen($port, '/v1/releases', 'download.example.org');
pruefe($code === 404, "Schnittstelle für Praxisserver auf der Download-Subdomain: $code");
foreach (['/../daten/config.php', '/daten/config.php', '/index.php/../../daten/config.php'] as $p) {
    [, , $body] = holen($port, $p, 'download.example.org');
    pruefe(!str_contains($body, 'signierschluessel') && !str_contains($body, 'testsalz'), "Einstellungen über $p lesbar");
}
for ($i = 0; $i < 9; $i++) holen($port, '/praxisherz-start.iso', 'download.example.org');
[$code] = holen($port, '/praxisherz-start.iso', 'download.example.org');
pruefe($code === 429, "Bremse nach 10 Downloads je Stunde fehlt: $code");

echo $fehler === 0 ? "Download-Seite: alle Tests grün\n" : "Download-Seite: $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
