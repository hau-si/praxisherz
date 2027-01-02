<?php
// Kasse lokal ansehen (nur für Bildschirmfotos, erfundene Daten): php -S 127.0.0.1:8099 scripts/kasse-vorschau/router.php  (Daten in $VORSCHAU_DATEN, Standard /tmp/kasse-vorschau)
$root = dirname(__DIR__, 2);
$daten = getenv('VORSCHAU_DATEN') ?: '/tmp/kasse-vorschau';
$fristenOrdner = $daten; require dirname(__DIR__) . '/modul-vorschau/fristen.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Ankündigung und Sitzung (core.js): in der Vorschau gibt es keine
if ($path === '/sitzung/stand') { header('Content-Type: application/json'); echo '{"rest":0,"ankuendigung":null}'; exit; }
if (str_starts_with($path, '/assets/')) {
    $f = $root . '/core/public' . $path;
    if (is_file($f)) { header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript'))); readfile($f); return true; }
}
if (!str_starts_with($path, '/kasse')) { http_response_code(404); echo 'nur /kasse'; return true; }
$apps = ['kalender' => 'Kalender', 'auswertung' => 'Auswertung', 'kasse' => 'Kasse', 'terminzettel' => 'Terminzettel', 'signatur' => 'Signatur', 'qm' => 'QM', 'tasks' => 'Aufgaben', 'telefon' => 'Telefon', 'homepage' => 'Homepage', 'fragebogen' => 'Fragebogen', 'personal' => 'Personal', 'sono' => 'Sono', 'dokumente' => 'Dokumente', 'doku' => 'Doku'];
$pfade = array_map(fn($id) => "/$id/", array_keys($apps));
$menu = rawurlencode(json_encode(['apps' => array_combine($pfade, $apps), 'ids' => array_combine($pfade, array_keys($apps)), 'admin' => true, 'login' => 'anna', 'farbe' => 3]));
$_SERVER += ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Beispiel', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_RECHTE' => '', 'PRAXISHERZ_CSRF' => 'x', 'PRAXISHERZ_BESTAETIGT' => (string)time(), 'PRAXISHERZ_PFAD' => '/kasse',
    'PRAXISHERZ_MENUE' => $menu, 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Musterstadt']))];
if (isset($_SERVER['HTTP_ORIGIN'])) $_SERVER['HTTP_ORIGIN'] = 'https://localhost';
require $root . '/modules/kasse/src/bootstrap.php';
\PraxisherzKasse\Suite::$helper = $root . '/core/php/modul/Praxisherz.php';
\PraxisherzKasse\Suite::$data = $daten;
if (is_file("$daten/verbindungen/kasse.json")) {   // VORSCHAU_VERSAND (init.php): erfundene Verbindungen und Praxisdrucker
    $_SERVER['PRAXISHERZ_DRUCKER'] = rawurlencode(json_encode((string)getenv('VORSCHAU_BILDER') !== '' ? ['buero' => 'Praxisdrucker', 'bon' => 'Bondrucker'] : ['buero' => 'Buero']));
    require_once \PraxisherzKasse\Suite::$helper;
    \PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', $_SERVER, "$daten/verbindungen"), $daten);
}
// Austauschordner mit Signatur und Fragebogen (tests/browser/test_kasse_vertraege.py)
if (is_dir("$daten/austausch")) { \PraxisherzKasse\Versand::$austausch = "$daten/austausch/fragebogen_kasse"; \PraxisherzKasse\Versand::$austauschSignatur = "$daten/austausch/kasse_signatur"; }
\PraxisherzKasse\Vertraege::$austauschSono = (string)getenv('VORSCHAU_KASSE_SONO') ?: '/nirgends';
\PraxisherzKasse\Laborauftraege::$austausch = (string)getenv('VORSCHAU_KASSE_KALENDER') ?: '/nirgends';
require $root . '/modules/kasse/public/index.php';
