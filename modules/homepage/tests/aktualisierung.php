<?php
declare(strict_types=1);
// Modul homepage: automatische Aktualisierung des WordPress-Plugins (Praxisserver schickt eine neuere Fassung, das Plugin ersetzt nur
// seine eigenen Dateien). Mit einer Kopie des Plugins in einem Testordner und nachgebautem WordPress (php -S). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use KienzleHomepage\{Ansicht, Homepage, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$dir = sys_get_temp_dir() . '/hp-aktual-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
ini_set('error_log', "$dir/fehler.log");
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($dir));
});
$k = new KienzleModul('homepage', ['KIENZLE_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
$quelle = dirname(__DIR__) . '/wordpress/praxisherz-hinweise';
$neu = Homepage::pluginVersion();
check(Homepage::PLUGIN_DATEIEN === PRAXISHERZ_HINWEISE_DATEIEN && $neu === PRAXISHERZ_HINWEISE_VERSION, 'Dateiliste und Version gleich in Modul und Plugin');
foreach (Homepage::PLUGIN_DATEIEN as $f) check(is_file("$quelle/$f"), "Plugin-Datei $f vorhanden");

// ---- Prüfung im Plugin (ohne Server) ----
$ordner = "$dir/plugin";
mkdir($ordner);
foreach (Homepage::PLUGIN_DATEIEN as $f) copy("$quelle/$f", "$ordner/$f");
$alt = str_replace(["Version: $neu", "'PRAXISHERZ_HINWEISE_VERSION', '$neu'"], ['Version: 0.4.9', "'PRAXISHERZ_HINWEISE_VERSION', '0.4.9'"], (string)file_get_contents("$ordner/praxisherz-hinweise.php"));
file_put_contents("$ordner/praxisherz-hinweise.php", $alt);
$paket = ['version' => $neu, 'dateien' => array_map(fn($f) => base64_encode((string)file_get_contents("$quelle/$f")), array_combine(Homepage::PLUGIN_DATEIEN, Homepage::PLUGIN_DATEIEN))];
check(praxisherz_hinweise_plugin_einspielen($paket, $ordner, $neu) === 'nicht neuer', 'gleiche Version wird nicht eingespielt');
check(praxisherz_hinweise_plugin_einspielen(['dateien' => ['boese.php' => base64_encode('<?php')]] + $paket, $ordner, '0.4.9') === 'unbekannte Dateien', 'fremde Datei abgelehnt');
check(praxisherz_hinweise_plugin_einspielen(['version' => '9.9.9'] + $paket, $ordner, '0.4.9') === 'Kopf der Hauptdatei passt nicht', 'Version muss zum Kopf passen');
check(praxisherz_hinweise_plugin_einspielen(['version' => '../1'] + $paket, $ordner, '0.4.9') === 'Version fehlt', 'Version ungültig');
check((string)file_get_contents("$ordner/praxisherz-hinweise.php") === $alt && glob("$ordner/.*.neu") === [], 'nach Ablehnung unverändert');

// ---- Echt: Übertragung an das nachgebaute WordPress mit der alten Fassung, Praxisserver spielt die neue ein ----
$port = 0;
for ($versuch = 0; $versuch < 5 && !$port; $versuch++) {
    $p = random_int(20000, 60000);
    $s = @stream_socket_server("tcp://127.0.0.1:$p");
    if ($s) { fclose($s); $port = $p; }
}
check($port > 0, 'freier Port');
$schluessel = bin2hex(random_bytes(32));
$optionen = "$dir/wp-optionen.json";
file_put_contents($optionen, json_encode(['praxisherz_hinweise_schluessel' => $schluessel, 'praxisherz_hinweise_auto' => '0']));
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']],
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'WP_PLUGIN_DIR' => $ordner, 'PATH' => '/usr/bin:/bin']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
check(Homepage::uebertragen($k)['ok'], 'übertragen');
$p = Homepage::pluginStand();
check($p['version'] === '0.4.9' && $p['auto'] === false && (string)file_get_contents("$ordner/praxisherz-hinweise.php") === $alt, 'ausgeschaltet: nichts eingespielt');
check(str_contains(Ansicht::einrichtung(''), 'Automatische Aktualisierung ist in WordPress ausgeschaltet'), 'Hinweis bei ausgeschalteter Aktualisierung');
$o = json_decode((string)file_get_contents($optionen), true);
$o['praxisherz_hinweise_auto'] = '1';
file_put_contents($optionen, json_encode($o));
check(Homepage::uebertragen($k)['ok'], 'erneut übertragen');
$p = Homepage::pluginStand();
check($p['ok'] && $p['version'] === $neu && $p['von'] === '0.4.9' && isset($p['aktualisiert']), 'eingespielt: ' . json_encode($p));
foreach (Homepage::PLUGIN_DATEIEN as $f) check(file_get_contents("$ordner/$f") === file_get_contents("$quelle/$f"), "Datei $f ersetzt");
check(glob("$ordner/.*.neu") === [] && (json_decode((string)file_get_contents($optionen), true)['praxisherz_hinweise_aktualisiert']['nach'] ?? '') === $neu, 'aufgeräumt und vermerkt');
check(Homepage::uebertragen($k)['ok'] && Homepage::pluginStand()['version'] === $neu && !isset(Homepage::pluginStand()['aktualisiert']), 'danach aktuell, nichts mehr zu tun');
check(str_contains(Ansicht::einrichtung(''), 'Version ' . $neu . ' (aktuell)'), 'Anzeige: aktuell');
echo "Plugin-Aktualisierung: alle Tests bestanden.\n";
