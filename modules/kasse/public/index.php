<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Kasse“ (nginx → php-fpm als ph-kasse). Alle Adressen unter /kasse/ kommen hier an;
 * die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben.
 * Ausnahme: POST /starter/kasse des Arbeitsplatz-Starters (PRAXISHERZ_OEFFENTLICH=starter), ohne Anmeldung von Praxisherz;
 * den Starter-Schlüssel prüft die Basis vorher (Einrichtung → Arbeitsplätze).
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\Suite;

$root = dirname(__DIR__);
if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    require $root . '/seiten/starter.php';
    exit;
}
$base = Suite::base();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';

// Feste Dateien aus public/assets zuerst und ohne weitere Arbeit (PraxisherzDatei der Basis: mit ?v=<Version> ein Jahr im Browser, ETag, gepackt).
if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) {
    Suite::modul();   // lädt die Modulhilfe der Basis
    \PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js', 'json', 'svg', 'png', 'ppd'], PraxisherzKasse\Module::version());
}
Suite::syncBasis();
if (preg_match('#^/hilfe/bilder/([a-z0-9-]{1,60}\.png)$#D', $rel, $m) && is_file($root . '/docs/screenshots/' . $m[1])) {
    header('Content-Type: image/png');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    readfile($root . '/docs/screenshots/' . $m[1]);
    exit;
}

$pages = ['/' => 'start.php', '/index.php' => 'start.php', '/kassieren' => 'index.php', '/api.php' => 'api.php', '/settings.php' => 'settings.php', '/einstellungen' => 'settings.php',
    '/settings-api.php' => 'settings-api.php', '/receipt.php' => 'receipt.php', '/beleg.php' => 'beleg.php', '/vorgaenge' => 'vorgaenge.php', '/briefe' => 'briefe.php', '/igel' => 'igel.php', '/zusatzwerte' => 'zusatzwerte.php', '/vorgaenge-export.php' => 'vorgaenge-export.php',
    '/hilfe/t2med' => 'hilfe-t2med.php', '/hinweise' => 'hinweise.php', '/buchhaltung-datei.php' => 'buchhaltung-datei.php',
    '/eingang-stand' => 'eingang-stand.php', '/patient-karte' => 'patient-karte.php'];
if (!isset($pages[$rel])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Seite nicht gefunden.\n");
}
require $root . '/seiten/' . $pages[$rel];
