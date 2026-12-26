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
$ova = str_repeat('OVA-Testinhalt ', 1200);
$zip = str_repeat('ZIP-Testinhalt ', 900);
$sha = hash('sha256', $iso); $shaOva = hash('sha256', $ova); $shaZip = hash('sha256', $zip);
file_put_contents($d . '/quelle/praxisherz-start.iso', $iso);
file_put_contents($d . '/quelle/praxisherz-vm.ova', $ova);
file_put_contents($d . '/quelle/praxisherz-vm-hyperv.zip', $zip);
file_put_contents($d . '/quelle/releases.json', json_encode([
    ['tag_name' => 'core-v1.2.3', 'prerelease' => false, 'body' => '', 'published_at' => '2026-11-28T10:00:00Z', 'assets' => []],
    ['tag_name' => 'start-iso', 'prerelease' => true, 'published_at' => '2026-11-30T19:47:31Z',
        'body' => "Kleine Start-ISO Praxisherz.\n\nBauzweig: main, Stand: 2b52df57d1d15f1b3a03bdfba7ba3d13dce80513\nSHA-256: $sha\n",
        'assets' => [['name' => 'praxisherz-start.iso', 'id' => 41, 'size' => strlen($iso)]]],
    ['tag_name' => 'vm-abbild', 'prerelease' => false, 'published_at' => '2026-12-01T08:00:00Z',
        'body' => "Fertige VM.\n\nBauzweig: main, Stand: abcdef0123\nSHA-256 praxisherz-vm.ova: $shaOva\nSHA-256 praxisherz-vm-hyperv.zip: $shaZip\n",
        'assets' => [['name' => 'praxisherz-vm.ova', 'id' => 51, 'size' => strlen($ova)], ['name' => 'praxisherz-vm-hyperv.zip', 'id' => 52, 'size' => strlen($zip)],
            ['name' => 'fremd.bin', 'id' => 53, 'size' => 3]]],
]));

// Quelle: die Dateien der Download-Seite stehen nicht in der Liste des Updaters, aber für die Seite bereit.
$quelle = new Quelle('ordner:' . $d . '/quelle', '', $d . '/cache');
$liste = $quelle->releases('https://lizenz.example.org');
pruefe(count($liste) === 1 && $liste[0]['part'] === 'core', 'Download-Dateien dürfen nicht in der Liste des Updaters stehen: ' . json_encode($liste));
$info = $quelle->downloads();
pruefe(array_keys($info) === ['praxisherz-vm.ova', 'praxisherz-vm-hyperv.zip', 'praxisherz-start.iso'], 'Dateien der Download-Seite: ' . json_encode(array_keys($info)));
pruefe($info['praxisherz-start.iso'] === ['groesse' => strlen($iso), 'datum' => '2026-11-30T19:47:31Z', 'sha256' => $sha, 'stand' => '2b52df5'], 'Angaben zur Start-ISO falsch: ' . json_encode($info['praxisherz-start.iso']));
pruefe($info['praxisherz-vm.ova']['sha256'] === $shaOva && $info['praxisherz-vm-hyperv.zip']['sha256'] === $shaZip, 'Prüfsummen der VM falsch zugeordnet');
pruefe(file_get_contents($quelle->downloadDatei('praxisherz-start.iso')) === $iso && file_get_contents($quelle->downloadDatei('praxisherz-vm.ova')) === $ova, 'Dateien nicht geliefert');
pruefe($quelle->downloadAdresse('praxisherz-vm.ova') === null, 'Quelle „ordner:“ muss selbst ausliefern (keine Weiterleitung)');
try { $quelle->downloadAdresse('fremd.bin'); pruefe(false, 'Weiterleitung für fremde Datei'); } catch (Fehler $e) { pruefe($e->getCode() === 404, 'falscher Fehlercode'); }
pruefe(str_contains($quelle->pruefen(), '1 Releases') && str_contains($quelle->pruefen(), 'praxisherz-vm.ova'), 'Zugangsprüfung: ' . $quelle->pruefen());
try { $quelle->datei('start-iso', 'praxisherz-start.iso'); pruefe(false, 'Start-ISO über den Updater-Weg geliefert'); } catch (Fehler $e) { pruefe($e->getCode() === 404, 'falscher Fehlercode'); }
foreach (['fremd.bin', '../daten/config.php', 'core-1.2.3.tar.gz'] as $n) {
    try { $quelle->downloadDatei($n); pruefe(false, "fremde Datei geliefert: $n"); } catch (Fehler $e) { pruefe($e->getCode() === 404, 'falscher Fehlercode'); }
}
// Neu gebaute ISO (neue Kennung bei GitHub): wird neu geladen, die alte Kopie verschwindet.
$roh = json_decode((string)file_get_contents($d . '/quelle/releases.json'), true);
$roh[1]['assets'][0]['id'] = 42;
file_put_contents($d . '/quelle/releases.json', json_encode($roh));
@unlink($d . '/cache/releases.json');
$neu = $quelle->downloadDatei('praxisherz-start.iso');
pruefe(str_contains($neu, 'start-iso-42__') && !glob($d . '/cache/start-iso-41__*') && glob($d . '/cache/vm-abbild-51__*'), 'alte ISO bleibt liegen oder VM verschwindet');

// Seite: beide Wege, Voraussetzungen, Prüfsummen, Reiter; fehlende Dateien als Hinweis.
$html = Download::seite($quelle->downloads(), '');
foreach (['Fertige VM', 'Start-ISO', $sha, $shaOva, 'href="/praxisherz-vm.ova"', 'href="/praxisherz-vm-hyperv.zip"', 'href="/praxisherz-start.iso"', 'Stand 01.12.2026',
    '4 GB Arbeitsspeicher', '50 GB Festplatte', '8 GB Arbeitsspeicher', '200 GB Festplatte', '4 Prozessorkerne', '2 Prozessorkerne', 'Proxmox', 'Hyper-V', 'VMware', 'VirtualBox',
    'Appliance importieren', 'Vorhandene virtuelle Festplatte verwenden', 'Unbeaufsichtigte Installation überspringen', 'praxisadmin', 'Lizenzschlüssel', 'Warnung', 'href="/download.css"'] as $t) {
    pruefe(str_contains($html, $t), "Seite enthält nicht: $t");
}
pruefe(!str_contains($html, '<script') && !str_contains($html, 'style="'), 'Seite mit Skript oder Inline-Stil');
$ohne = Download::seite(['praxisherz-start.iso' => $quelle->downloads()['praxisherz-start.iso']], '/download');
pruefe(str_contains($ohne, 'gerade nicht verfügbar') && !str_contains($ohne, 'praxisherz-vm.ova" download') && str_contains($ohne, 'href="/download/praxisherz-start.iso"'), 'Seite ohne VM');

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
[$code, $kopf, $body] = holen($port, '/praxisherz-vm-hyperv.zip', 'download.example.org');
pruefe($code === 200 && $body === $zip && str_contains($kopf, 'application/zip'), "Hyper-V-Datei auf der Subdomain: $code");
[$code] = holen($port, '/fremd.bin', 'download.example.org');
pruefe($code === 404, "fremde Datei des Releases: $code");
[$code, , $body] = holen($port, '/download', 'lizenz.example.org');
pruefe($code === 200 && str_contains($body, 'href="/download/praxisherz-start.iso"'), "Seite unter /download: $code");
[$code] = holen($port, '/v1/releases', 'download.example.org');
pruefe($code === 404, "Schnittstelle für Praxisserver auf der Download-Subdomain: $code");
foreach (['/../daten/config.php', '/daten/config.php', '/index.php/../../daten/config.php'] as $p) {
    [, , $body] = holen($port, $p, 'download.example.org');
    pruefe(!str_contains($body, 'signierschluessel') && !str_contains($body, 'testsalz'), "Einstellungen über $p lesbar");
}
// Auch bloße Nachfragen (HEAD) sind begrenzt, getrennt von den Downloads
$kopfCode = static function () use ($port): int { $c = curl_init("http://127.0.0.1:$port/praxisherz-start.iso"); curl_setopt_array($c, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: download.example.org'], CURLOPT_TIMEOUT => 10]); curl_exec($c); return (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); };
$codes = array_map(static fn() => $kopfCode(), range(1, 31));
pruefe(count(array_keys($codes, 200, true)) === 30 && $codes[30] === 429, 'HEAD unbegrenzt: ' . implode(' ', $codes));
pruefe(holen($port, '/praxisherz-start.iso', 'download.example.org')[0] === 200, 'HEAD verbraucht Downloads');
// Eigener Zielordner ../download (download.praxisherz.de): Download-Seite unabhängig vom Namen in der Adresse, sonst nichts.
$port2 = $port + 1;
$srv2 = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port2", __DIR__ . '/../download/index.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2, __DIR__ . '/../download',
    ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten', 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
register_shutdown_function(static function () use ($srv2) { proc_terminate($srv2); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port2); $i++) usleep(100000);
[$code, , $body] = holen($port2, '/', 'irgendein-name.example.org');
pruefe($code === 200 && str_contains($body, 'Fertige VM') && str_contains($body, 'href="/download.css"'), "eigener Ordner: Seite fehlt ($code)");
[$code, , $body] = holen($port2, '/download.css', 'irgendein-name.example.org');
pruefe($code === 200 && str_contains($body, '.reiter'), "eigener Ordner: Stylesheet ($code)");
[$code, , $body] = holen($port2, '/praxisherz-vm.ova', 'irgendein-name.example.org');
pruefe($code === 200 && $body === $ova, "eigener Ordner: OVA ($code)");
foreach (['/verwaltung', '/v1/releases', '/einrichten', '/zahlung/test'] as $p) {
    [$code, , $body] = holen($port2, $p, 'irgendein-name.example.org');
    pruefe($code === 404 && !str_contains($body, 'Passwort'), "eigener Ordner liefert $p ($code)");
}

for ($i = 0; $i < 7; $i++) holen($port, '/praxisherz-start.iso', 'download.example.org');
[$code] = holen($port, '/praxisherz-start.iso', 'download.example.org');
pruefe($code === 429, "Bremse nach 10 Downloads je Stunde fehlt: $code");

require_once dirname(__DIR__, 2) . '/core/php/Diagnose.php';
require_once dirname(__DIR__) . '/src/Download.php';
$klasse = array_values(array_filter(get_declared_classes(), static fn($c) => str_ends_with($c, '\\Download') || $c === 'Download'))[0];
pruefe(constant($klasse . '::HILFE_FRAGE') === \Praxisherz\Core\Diagnose::HILFE_FRAGE && str_contains($klasse::seite([], ''), 'https://claude.ai/new?q='), 'Mit Claude fragen: gleicher Text wie in der Basis');

echo $fehler === 0 ? "Download-Seite: alle Tests grün\n" : "Download-Seite: $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
