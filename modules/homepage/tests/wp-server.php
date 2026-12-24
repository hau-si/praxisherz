<?php
declare(strict_types=1);
// Router für „php -S“: nachgebautes WordPress mit dem Plugin; beantwortet die Routen /?rest_route=/praxisherz/v1/… und zeigt die Seiten /stellen/ und /studium/ (nur für Tests).
require __DIR__ . '/wp-nachbau.php';
// WP_PLUGIN_DIR: Kopie des Plugins (Test der automatischen Aktualisierung), sonst das Plugin aus dem Repository.
require (getenv('WP_PLUGIN_DIR') ?: dirname(__DIR__) . '/wordpress/praxisherz-hinweise') . '/praxisherz-hinweise.php';
do_action('rest_api_init');
do_action('template_redirect');   // Seite zum Absagen (/?pt)
$pfad = '/' . ltrim((string)strtok((string)$_SERVER['REQUEST_URI'], '?'), '/');   // nicht parse_url: „//praxis/“ gälte als Rechnername
$route = (string)($_GET['rest_route'] ?? '');
// Seiten mit den Kurzcodes für den Browser-Test (tests/browser/test_stellen_homepage.py)
if ($pfad === '/stellen/' || $pfad === '/studium/') {
    $GLOBALS['wp_seite'] = (string)$_SERVER['REQUEST_URI'];
    $adresse = plugins_url('', '');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Praxis Dr. med. Erika Beispiel</title><link rel="stylesheet" href="' . $adresse . 'anfrage.css">'
        . '<style>body{margin:0;background:#f7f5f0;font:16px/1.5 system-ui,sans-serif;color:#1f2a27}header{background:#fff;padding:18px 24px;font:20px Georgia,serif;border-bottom:1px solid #e4e0d6}main{max-width:800px;margin:0 auto;padding:20px 16px 60px}h2{font:26px Georgia,serif}</style></head>'
        . '<body><header>Praxis Dr. med. Erika Beispiel</header><main>' . $GLOBALS['wp_kurzcodes'][$pfad === '/stellen/' ? 'praxisherz_stellen' : 'praxisherz_lehrpraxis']([]) . '</main><script src="' . $adresse . 'anfrage.js"></script></body></html>';
    return true;
}
// Seiten mit Akuttermin: /praxis/ mit schwebendem Knopf und Fenster, /termin/ mit dem Kurzcode, /anfrage/ mit dem der Online-Anfrage weit unten (tests/browser/test_termin_homepage.py)
if (in_array($pfad, ['/praxis/', '/termin/', '/anfrage/'], true)) {
    $adresse = plugins_url('', '');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Praxis Dr. med. Erika Beispiel</title><link rel="stylesheet" href="' . $adresse . 'anfrage.css">'
        . '<style>body{margin:0;background:#f7f5f0;font:16px/1.5 system-ui,sans-serif;color:#1f2a27}header{background:#fff;padding:18px 24px;font:20px Georgia,serif;border-bottom:1px solid #e4e0d6}main{max-width:720px;margin:0 auto;padding:20px 16px 60px}h2{font:26px Georgia,serif}.karte{background:#fff;padding:18px;border-radius:14px}</style></head>'
        . '<body><header>Praxis Dr. med. Erika Beispiel</header><main><h2>Willkommen</h2><p>Hausarztpraxis in Musterstadt</p>' . ($pfad === '/termin/' ? '<div class="karte">' . $GLOBALS['wp_kurzcodes']['praxisherz_termin']([]) . '</div>' : '') . ($pfad === '/anfrage/' ? '<p style="height:1500px">Unsere Praxis</p>' . $GLOBALS['wp_kurzcodes']['praxisherz_anfrage']() : '') . '</main>' . ($pfad === '/praxis/' ? praxisherz_anfrage_knopf() : '')
        . '<script src="' . $adresse . 'anfrage.js"></script></body></html>';
    return true;
}
if (preg_match('#/(anfrage\.(?:css|js))$#D', $pfad, $m)) {
    header('Content-Type: ' . (str_ends_with($m[1], 'css') ? 'text/css' : 'text/javascript'));
    readfile(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/' . $m[1]);
    return true;
}
$def = $GLOBALS['wp_routen'][$route] ?? null;
if ($pfad === '/weiter/') { header('Location: https://www.example.org/', true, 301); return true; }
if ($pfad !== '/' || !$def || $_SERVER['REQUEST_METHOD'] !== ($def['methods'] ?? 'POST')) { http_response_code(404); echo '{"code":"rest_no_route"}'; return true; }
$kopf = [];
foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_')) $kopf[substr($k, 5)] = $v;
$antwort = ($def['callback'])(new WP_REST_Request((string)file_get_contents('php://input'), $kopf));
// Verlorene Antwort: ausgeführt ist es, aber beim Praxisserver kommt nichts an (tests/termin.php)
if (is_file($weg = (string)getenv('WP_ANTWORT_WEG'))) { unlink($weg); return true; }
http_response_code($antwort->status);
header('Content-Type: application/json');
echo json_encode($antwort->data);
return true;
