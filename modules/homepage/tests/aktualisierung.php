<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: automatische Aktualisierung des WordPress-Plugins (Praxisserver schickt eine neuere Fassung, das Plugin ersetzt nur
// seine eigenen Dateien). Mit einer Kopie des Plugins in einem Testordner und nachgebautem WordPress (php -S). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Ansicht, Homepage, Speicher};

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
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
$quelle = dirname(__DIR__) . '/wordpress/praxisherz-hinweise';
$neu = Homepage::pluginVersion();
check(Homepage::PLUGIN_DATEIEN === PRAXISHERZ_HINWEISE_DATEIEN && $neu === PRAXISHERZ_HINWEISE_VERSION, 'Dateiliste und Version gleich in Modul und Plugin');
foreach (Homepage::PLUGIN_DATEIEN as $f) check(is_file("$quelle/$f"), "Plugin-Datei $f vorhanden");

// ---- Prüfung im Plugin (ohne Server) ----
$ordner = "$dir/plugin";
mkdir($ordner);
foreach (Homepage::PLUGIN_DATEIEN as $f) copy("$quelle/$f", "$ordner/$f");
$alt = str_replace(["Version: $neu", "'PRAXISHERZ_HINWEISE_VERSION', '$neu'"], ['Version: 0.4.9', "'PRAXISHERZ_HINWEISE_VERSION', '0.4.9'"], (string)file_get_contents("$ordner/praxisherz-hinweise.php"));
// Ältere Fassung: kennt die Unterschrift der Übertragungen noch nicht und genügt sich mit dem HMAC.
check(substr_count($alt, '$gemerkt = praxisherz_hinweise_signaturschluessel();') === 1, 'Stelle für die ältere Fassung');
$alt = str_replace('$gemerkt = praxisherz_hinweise_signaturschluessel();', "\$gemerkt = '';", $alt);
file_put_contents("$ordner/praxisherz-hinweise.php", $alt);
$paket = ['version' => $neu, 'dateien' => array_map(fn($f) => base64_encode((string)file_get_contents("$quelle/$f")), array_combine(Homepage::PLUGIN_DATEIEN, Homepage::PLUGIN_DATEIEN))];
[$geheim, $oeffentlich] = Homepage::signaturPaar($k);
check(Homepage::signaturPaar($k) === [$geheim, $oeffentlich] && strlen($oeffentlich) === 64, 'Signaturschlüssel entsteht von selbst und bleibt');
$rohdateien = array_map(fn($f) => (string)file_get_contents("$quelle/$f"), array_combine(Homepage::PLUGIN_DATEIEN, Homepage::PLUGIN_DATEIEN));
check(Homepage::signaturText($neu, $rohdateien) === praxisherz_hinweise_signatur_text($neu, array_reverse($rohdateien, true)), 'unterschriebener Text gleich in Modul und Plugin');
$paket['signatur'] = bin2hex(sodium_crypto_sign_detached(Homepage::signaturText($neu, $rohdateien), $geheim));
check(praxisherz_hinweise_plugin_einspielen($paket, $ordner, $neu, $oeffentlich) === 'nicht neuer', 'gleiche Version wird nicht eingespielt');
check(praxisherz_hinweise_plugin_einspielen(['dateien' => ['boese.php' => base64_encode('<?php')]] + $paket, $ordner, '0.4.9', $oeffentlich) === 'unbekannte Dateien', 'fremde Datei abgelehnt');
check(praxisherz_hinweise_plugin_einspielen(['version' => '9.9.9'] + $paket, $ordner, '0.4.9', $oeffentlich) === 'Kopf der Hauptdatei passt nicht', 'Version muss zum Kopf passen');
check(praxisherz_hinweise_plugin_einspielen(['version' => '../1'] + $paket, $ordner, '0.4.9', $oeffentlich) === 'Version fehlt', 'Version ungültig');
// Unterschrift: Der Übertragungsschlüssel allein genügt nicht – ohne, mit fremder oder zu anderem Inhalt gehörender Unterschrift wird nichts geschrieben.
$fremd = sodium_crypto_sign_keypair();
$boese = $paket;
$boese['dateien']['hinweise.js'] = base64_encode('alert(1)');
foreach ([
    'ohne Unterschrift' => [array_diff_key($paket, ['signatur' => 1]), $oeffentlich, 'Unterschrift des Pakets stimmt nicht'],
    'fremde Unterschrift' => [['signatur' => bin2hex(sodium_crypto_sign_detached(Homepage::signaturText($neu, $rohdateien), sodium_crypto_sign_secretkey($fremd)))] + $paket, $oeffentlich, 'Unterschrift des Pakets stimmt nicht'],
    'geänderte Datei' => [$boese, $oeffentlich, 'Unterschrift des Pakets stimmt nicht'],
    'Schlüssel unbekannt' => [$paket, '', 'Signaturschlüssel des Praxisservers noch nicht bekannt (er kommt mit der nächsten Übertragung)'],
] as $was => [$p, $pub, $soll]) check(praxisherz_hinweise_plugin_einspielen($p, $ordner, '0.4.9', $pub) === $soll, $was . ': ' . json_encode(praxisherz_hinweise_plugin_einspielen($p, $ordner, '0.4.9', $pub)));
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
$server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']],
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'WP_PLUGIN_DIR' => $ordner, 'PATH' => '/usr/bin:/bin']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
check(Homepage::pluginNachziehen($k) === '', 'ohne bekannte Fassung wird nichts von selbst übertragen');
check(Homepage::uebertragen($k)['ok'], 'übertragen');
check(Homepage::pluginNachziehen($k) === '' && Speicher::wert('plugin_versuch') === '', 'in WordPress ausgeschaltet: kein Versuch von selbst');
$p = Homepage::pluginStand();
check($p['version'] === '0.4.9' && $p['auto'] === false && (string)file_get_contents("$ordner/praxisherz-hinweise.php") === $alt, 'ausgeschaltet: nichts eingespielt');
check((json_decode((string)file_get_contents($optionen), true)['praxisherz_hinweise_signaturschluessel'] ?? '') === $oeffentlich, 'WordPress merkt sich den Signaturschlüssel der ersten Übertragung');
// Ein anderer Praxisserver (oder wer nur den Übertragungsschlüssel kennt) wird nicht übernommen und kann nichts einspielen.
$o = json_decode((string)file_get_contents($optionen), true);
$o['praxisherz_hinweise_signaturschluessel'] = bin2hex(sodium_crypto_sign_publickey($fremd));
$o['praxisherz_hinweise_auto'] = '1';
file_put_contents($optionen, json_encode($o));
check(Homepage::uebertragen($k)['ok'], 'ältere Fassung: übertragen auch bei fremdem Signaturschlüssel');
$p = Homepage::pluginStand();
check(!$p['ok'] && str_contains($p['meldung'], 'Signaturschlüssel neu lernen') && (string)file_get_contents("$ordner/praxisherz-hinweise.php") === $alt, 'fremder Signaturschlüssel: nichts eingespielt, Hinweis: ' . json_encode($p));
$o = json_decode((string)file_get_contents($optionen), true);
check($o['praxisherz_hinweise_signaturschluessel'] !== $oeffentlich, 'gemerkter Schlüssel wird nicht überschrieben');
unset($o['praxisherz_hinweise_signaturschluessel']);   // „Signaturschlüssel neu lernen“ in WordPress
$o['praxisherz_hinweise_auto'] = '0';
file_put_contents($optionen, json_encode($o));
check(Homepage::uebertragen($k)['ok'] && (json_decode((string)file_get_contents($optionen), true)['praxisherz_hinweise_signaturschluessel'] ?? '') === $oeffentlich, 'neu gelernt');
check(str_contains(Ansicht::einrichtung(''), 'Automatische Aktualisierung ist in WordPress ausgeschaltet'), 'Hinweis bei ausgeschalteter Aktualisierung');
$o = json_decode((string)file_get_contents($optionen), true);
$o['praxisherz_hinweise_auto'] = '1';
file_put_contents($optionen, json_encode($o));
// Von selbst (Dienst jede Minute), ohne dass jemand etwas ändert: erst Pause nach einem Versuch, danach eingespielt, dann Ruhe
Speicher::setzen('plugin_wp', (string)json_encode(['auto' => true] + Homepage::pluginStand()));
Speicher::setzen('plugin_versuch', $neu . '|' . (time() - 60));
check(Homepage::pluginNachziehen($k) === '' && Homepage::pluginStand()['version'] === '0.4.9', 'nach einem Versuch Pause');
check(str_contains(Ansicht::einrichtung(''), 'in den nächsten Minuten von selbst'), 'Hinweis: kommt von selbst');
Speicher::setzen('plugin_versuch', '0.4.9|' . (time() - 60));   // Versuch für eine frühere Fassung zählt nicht
check(Homepage::pluginNachziehen($k) === 'auf ' . $neu . ' aktualisiert', 'von selbst eingespielt');
$p = Homepage::pluginStand();
check(Homepage::pluginNachziehen($k) === '', 'aktuell: nichts mehr zu tun');
check($p['ok'] && $p['version'] === $neu && $p['von'] === '0.4.9' && isset($p['aktualisiert']), 'eingespielt: ' . json_encode($p));
foreach (Homepage::PLUGIN_DATEIEN as $f) check(file_get_contents("$ordner/$f") === file_get_contents("$quelle/$f"), "Datei $f ersetzt");
$wpOpt = json_decode((string)file_get_contents($optionen), true);
check(($wpOpt['praxisherz_hinweise_aktualisiert']['nach'] ?? '') === $neu && isset($wpOpt['praxisherz_hinweise_signaturschluessel']), 'nach dem Erneuern gleich ein zweites Mal übertragen (die neue Fassung übernimmt neue Einstellungen)');
check(glob("$ordner/.*.neu") === [] && (json_decode((string)file_get_contents($optionen), true)['praxisherz_hinweise_aktualisiert']['nach'] ?? '') === $neu, 'aufgeräumt und vermerkt');
check(Homepage::uebertragen($k)['ok'] && Homepage::pluginStand()['version'] === $neu && !isset(Homepage::pluginStand()['aktualisiert']), 'danach aktuell, nichts mehr zu tun');
check(str_contains(Ansicht::einrichtung(''), 'Version ' . $neu . ' (aktuell)'), 'Anzeige: aktuell');
// Die neue Fassung nimmt von einem Praxisserver mit anderem Signaturschlüssel nichts mehr an, sagt aber, wie es weitergeht; danach läuft alles wieder.
$setzen = static function (?string $s) use ($optionen): void {
    $o = json_decode((string)file_get_contents($optionen), true);
    unset($o['praxisherz_hinweise_signaturschluessel']);
    file_put_contents($optionen, json_encode($s === null ? $o : ['praxisherz_hinweise_signaturschluessel' => $s] + $o));
};
$setzen(bin2hex(sodium_crypto_sign_publickey($fremd)));
$s = Homepage::uebertragen($k);
check(!$s['ok'] && str_contains($s['meldung'], '„Signaturschlüssel neu lernen“') && (Homepage::hinweise('/homepage')[0]['stufe'] ?? '') === 'err', 'neue Fassung lehnt ab, rote Meldung mit dem Weg: ' . $s['meldung']);
check(Homepage::rest($k, '/?rest_route=/praxisherz/v1/anfragen', ['quittung' => []])[0] === false, 'auch das Abholen');
$setzen(null);
check(Homepage::rest($k, '/?rest_route=/praxisherz/v1/anfragen', ['quittung' => []])[0] === true && Homepage::uebertragen($k)['ok']
    && (json_decode((string)file_get_contents($optionen), true)['praxisherz_hinweise_signaturschluessel'] ?? '') === $oeffentlich, 'nach „neu lernen“ geht alles wieder');
// Nach der Selbstaktualisierung läuft kein Aktivierungshaken: Die erste Übertragung der Termine findet keine Tabellen vor (hier lassen sie sich auch nicht
// anlegen). Dann gibt es nur kein Angebot; Mitteilungen und Anfragen laufen weiter. Mit echter Datenbank: termin-plugin.php.
$termine = ['format' => 1, 'lauf' => (int)(microtime(true) * 1000), 'folge' => 1, 'gilt' => 900, 'buchen' => true, 'schluessel' => base64_encode('PHQ1' . str_repeat("\x07", 1216)), 'angebot' => [], 'texte' => [], 'quittung' => [], 'frei' => []];
check(Homepage::rest($k, '/?rest_route=/praxisherz/v1/termine', $termine)[0] === false, 'Termine ohne Tabellen abgelehnt');
check(!isset(json_decode((string)file_get_contents($optionen), true)['praxisherz_termin']) && str_contains((string)file_get_contents("http://127.0.0.1:$port/?rest_route=/praxisherz/v1/termin/frei"), '"buchen":false'), 'kein Angebot');
check(Homepage::uebertragen($k)['ok'] && Homepage::rest($k, '/?rest_route=/praxisherz/v1/anfragen', ['quittung' => []])[0] === true, 'alles andere läuft weiter');
echo "Plugin-Aktualisierung: alle Tests bestanden.\n";
