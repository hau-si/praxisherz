<?php
declare(strict_types=1);
// Seite für tests/browser/test_homepage_handy.py: erfundene Praxis-Homepage mit dem Fuß des Plugins (schwebende Knöpfe, Fenster), Stile und Skript eingebettet.
// Aufruf: php handy.php <Datei> [JSON: knopf (eigene Beschriftung), bewerten, anfrage, termin, groesse, kurzcode]
require __DIR__ . '/wp-nachbau.php';
$plugin = getenv('WP_PLUGIN_DIR') ?: dirname(__DIR__) . '/wordpress/praxisherz-hinweise';
require $plugin . '/praxisherz-hinweise.php';
$w = json_decode($argv[2] ?? '{}', true) + ['knopf' => '', 'bewerten' => 'Praxis bewerten', 'anfrage' => true, 'termin' => true, 'groesse' => 100, 'kurzcode' => false];
if ($w['anfrage']) update_option('praxisherz_anfrage', ['schluessel' => base64_encode('PHQ1' . str_repeat(chr(1), 1216)), 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true, 'termin' => $w['termin'] ? 'https://termine.example.org/praxis' : '']);
if ($w['termin']) update_option('praxisherz_termin', ['an' => true, 'telefon' => '030 23125100', 'arten' => ['Blutabnahme', 'Impfung']]);
if ($w['bewerten'] !== '') update_option('praxisherz_bewertung', ['link' => 'https://briefkasten.example.org/b#' . str_repeat('A', 22) . '.h', 'text' => $w['bewerten'], 'knopf' => true]);
if ($w['knopf'] !== '') update_option('praxisherz_texte', ['af_knopf' => $w['knopf']]);
$mitte = $w['kurzcode'] ? ($GLOBALS['wp_kurzcodes']['praxisherz_termin'])([]) : '';
ob_start();
do_action('wp_footer');
$fuss = ob_get_clean();
$css = file_get_contents("$plugin/anfrage.css") . file_get_contents("$plugin/hinweise.css");
file_put_contents($argv[1], '<!DOCTYPE html><html lang="de" style="font-size:' . (int)$w['groesse'] . '%"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>Hausarztpraxis Beispiel</title><style>' . $css . '</style>'
    . '<style>body{overflow-wrap:anywhere}#suche{max-width:100%;box-sizing:border-box}body{margin:0;font:1rem/1.5 system-ui,sans-serif;color:#1f2a27;background:#fff}header{background:#2f6f62;color:#fff;padding:18px 16px;font-size:1.25rem;font-weight:700}main{padding:16px}footer{padding:16px;background:#eef2f0}</style></head>'
    . '<body><header>Hausarztpraxis Beispiel</header><main><h1>Willkommen</h1><p>Wir sind für Sie da. Unsere Sprechzeiten finden Sie weiter unten.</p>' . $mitte
    . str_repeat('<h2>Sprechzeiten</h2><p>Montag bis Freitag 8 bis 12 Uhr, Montag und Donnerstag auch 15 bis 18 Uhr.</p>', 4)
    . '<h2>Suche</h2><p><input id="suche" aria-label="Suche"></p></main><footer>Musterstraße 1, 12345 Musterstadt<br>Telefon 0123 456789<br><a href="#impressum" id="letzte">Impressum und Datenschutz</a></footer>'
    . $fuss . '<script>' . file_get_contents("$plugin/anfrage.js") . '</script></body></html>');
