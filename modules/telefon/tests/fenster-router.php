<?php
declare(strict_types=1);
// Nur für tests/test_pc_telefon.py: Seiten des Moduls wie auf dem Server (php -S hinter nginx), Kopfzeilen der Basis nachgestellt. Erfundene Daten.
$root = dirname(__DIR__, 3);
$dir = (string)getenv('TF_TEST');
$pfad = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($pfad, '/assets/') && is_file($f = $root . '/core/public' . $pfad)) {
    header('Content-Type: ' . (['css' => 'text/css', 'svg' => 'image/svg+xml'][pathinfo($f, PATHINFO_EXTENSION)] ?? 'text/javascript'));
    readfile($f);
    return true;
}
require_once $root . '/core/php/modul/Praxisherz.php';
if ($pfad === '/patienten/wahl') {
    header('Content-Type: application/json');
    echo json_encode(['treffer' => PraxisherzPatienten::verzeichnis()::patientWahl((string)($_GET['q'] ?? '')), 'verzeichnis' => true]);
    return true;
}
if ($pfad === '/patienten/karte') { header('Content-Type: application/json'); echo '{"module":[],"verzeichnis":null}'; return true; }
$pc = $pfad === '/agent/telefon' ? (string)($_SERVER['HTTP_X_PRAXISHERZ_PLATZ'] ?? '') : (string)($_COOKIE['ph_platz'] ?? '');
$name = ['pc-a' => 'Empfang', 'pc-b' => 'Labor', 'pc-c' => 'Homeoffice'][$pc] ?? '';
$_SERVER = ['PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel', 'PRAXISHERZ_ROLLE' => ($_COOKIE['rolle'] ?? '') === 'admin' ? 'admin' : 'benutzer',
    'PRAXISHERZ_RECHTE' => (string)(getenv('TF_RECHTE') ?: 'waehlen,anrufe,patienten,vorgaenge,warteschlange'), 'PRAXISHERZ_CSRF' => str_repeat('a', 32),
    'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Musterstadt'])),
    'PRAXISHERZ_ARBEITSPLATZ' => $name !== '' ? rawurlencode((string)json_encode(['id' => $pc, 'name' => $name, 'online' => true, 'erkannt' => ($_COOKIE['fremd'] ?? '') !== '1'])) : '']
    + ($pfad === '/telefon/ws/zu' ? ['PRAXISHERZ_OEFFENTLICH' => 'ws-zu'] : [])
    + ($pfad === '/agent/telefon' ? ['PRAXISHERZ_OEFFENTLICH' => 'agent'] : [])        // Zugang und Zertifikat prüft die Basis (tests/core/test_nginx.py)
    + ($pfad === '/starter/telefon' ? ['PRAXISHERZ_OEFFENTLICH' => 'starter', 'PRAXISHERZ_STARTER_GEPRUEFT' => '1', 'PRAXISHERZ_STARTER_PLAETZE' => 'pc-a,pc-b,pc-c'] : []) + $_SERVER;      // die Prüfung des Starter-Schlüssels macht die Basis
date_default_timezone_set('Europe/Berlin');
require_once $root . '/modules/telefon/src/bootstrap.php';
$GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', $_SERVER, $dir . '/verbindungen', $dir . '/schluessel');
require $root . '/modules/telefon/public/index.php';
