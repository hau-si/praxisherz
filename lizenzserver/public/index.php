<?php
declare(strict_types=1);
/**
 * Praxisherz-Lizenzserver: Eingang für alle Anfragen.
 *   POST /v1/pruefen             Lizenz prüfen (signierte Antwort)
 *   GET  /v1/releases            Release-Liste für lizenzierte Server
 *   GET  /v1/datei/<tag>/<name>  Datei eines Releases
 *   /verwaltung                  Schlüssel ausstellen und sperren (mit Passwort)
 *   /einrichten                  Einrichtung im Browser, nur solange daten/einrichtung.txt abgelegt ist (Webspace ohne SSH)
 * Der Lizenzschlüssel steht in der Kopfzeile X-Praxisherz-Lizenz, die Server-Kennung in X-Praxisherz-Server.
 * Ohne Umschreiberegeln des Webservers geht auch /index.php/v1/… .
 */
namespace Praxisherz\Lizenzserver;

// Eingebauter PHP-Server (nur Tests und Vorschau): vorhandene Dateien wie verwaltung.css direkt ausliefern.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) return false;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';
require __DIR__ . '/../src/Einrichtung.php';

$daten = getenv('LIZENZSERVER_DATEN') ?: dirname(__DIR__) . '/daten';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function json(int $code, array $daten): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

$config = is_file($daten . '/config.php') ? require $daten . '/config.php' : null;
if (!is_array($config)) $config = null;

$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$skript = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
if (!str_ends_with($skript, '.php')) $skript = '/index.php';   // eingebauter PHP-Server: bei Adressen mit Punkt steht hier die Adresse selbst
$basisPfad = str_starts_with($pfad, $skript) ? $skript : rtrim(dirname($skript), '/');
$pfad = '/' . ltrim(substr($pfad, strlen($basisPfad)), '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
if (!$https && !getenv('LIZENZSERVER_TEST')) json(400, ['fehler' => 'Nur über HTTPS.']);
// Einrichtung im Browser: nur mit abgelegtem Einrichtungscode, sonst gibt es die Adresse nicht.
if ($pfad === '/einrichten') {
    $einrichtung = new Einrichtung($daten);
    if ($einrichtung->code() === null) json(404, ['fehler' => 'Unbekannte Adresse.']);
    try {
        $einrichtung->ausgeben($config, $basisPfad, $methode, 'https://' . preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . (str_ends_with($basisPfad, '.php') ? '' : $basisPfad));
    } catch (\Throwable $e) {
        error_log('Lizenzserver-Einrichtung: ' . $e->getMessage());
        json(500, ['fehler' => 'Interner Fehler.']);
    }
    exit;
}
if ($config === null) json(503, ['fehler' => 'Der Lizenzserver ist noch nicht eingerichtet.']);
$basis = rtrim((string)($config['adresse'] ?? ''), '/') ?: (($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basisPfad);
$ip = substr(hash('sha256', ($config['salz'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16);   // Adressen nur gekürzt und gehasht merken

try {
    $lizenzen = new Lizenzen($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    $quelle = new Quelle((string)$config['quelle'], (string)($config['github_token'] ?? ''), $daten . '/cache');

    if (str_starts_with($pfad, '/v1/')) {
        $schluessel = (string)($_SERVER['HTTP_X_PRAXISHERZ_LIZENZ'] ?? '');
        $server = (string)($_SERVER['HTTP_X_PRAXISHERZ_SERVER'] ?? '');
        if (!preg_match(Lizenzen::MUSTER, $schluessel) || !preg_match('/^[0-9a-f]{32}$/D', $server)) json(400, ['fehler' => 'Lizenzschlüssel oder Server-Kennung fehlt.']);
        if (!$lizenzen->erlaubt('api:' . $ip, 30, 600)) json(429, ['fehler' => 'Zu viele Fehlversuche. Bitte später erneut versuchen.']);

        if ($pfad === '/v1/pruefen' && $methode === 'POST') {
            $anfrage = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
            $nonce = is_array($anfrage) && preg_match('/^[0-9a-f]{32}$/D', (string)($anfrage['nonce'] ?? '')) ? $anfrage['nonce'] : '';
            if ($nonce === '') json(400, ['fehler' => 'Anfrage ungültig.']);
            $antwort = $lizenzen->antwort($schluessel, $server, $nonce, is_string($anfrage['version'] ?? null) ? $anfrage['version'] : '');
            if (str_contains((string)base64_decode($antwort['daten']), '"status":"unbekannt"')) $lizenzen->merken('api:' . $ip);
            json(200, $antwort);
        }
        $stand = $lizenzen->stand($schluessel, $server);
        if ($stand['status'] !== 'gueltig') {
            $lizenzen->merken('api:' . $ip);
            json(403, ['fehler' => 'Lizenz nicht gültig (' . $stand['status'] . ').']);
        }
        if ($pfad === '/v1/releases' && $methode === 'GET') json(200, $quelle->releases($basis));
        if ($methode === 'GET' && preg_match('#^/v1/datei/([^/]+)/([^/]+)$#D', $pfad, $m)) {
            @set_time_limit(0);
            $datei = $quelle->datei($m[1], $m[2]);
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . filesize($datei));
            readfile($datei);
            exit;
        }
        json(404, ['fehler' => 'Unbekannte Adresse.']);
    }
    if ($pfad === '/' || str_starts_with($pfad, '/verwaltung')) {
        (new Verwaltung($lizenzen, $quelle, $config, $basisPfad, $ip))->ausgeben($pfad, $methode);
        exit;
    }
    json(404, ['fehler' => 'Unbekannte Adresse.']);
} catch (Fehler $e) {
    json($e->getCode() >= 400 ? $e->getCode() : 500, ['fehler' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('Lizenzserver: ' . $e->getMessage());
    json(500, ['fehler' => 'Interner Fehler.']);
}
