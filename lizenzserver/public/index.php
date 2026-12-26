<?php
declare(strict_types=1);
/**
 * Praxisherz-Lizenzserver: Eingang für alle Anfragen.
 *   POST /v1/pruefen             Lizenz prüfen (signierte Antwort)
 *   GET  /v1/releases            Release-Liste für lizenzierte Server
 *   GET  /v1/datei/<tag>/<name>  Datei eines Releases
 *   GET  /v1/zuordnung[/stand]   Zuordnungsdatei für „Zahlen aus T2med“ bzw. welche gilt (signierte Antwort, nur mit gültiger Lizenz)
 *   /verwaltung                  Schlüssel ausstellen und sperren (mit Passwort)
 *   POST /v1/abo/start|aendern|pause|portal   Abonnement (docs/ABO.md); /zahlung/test = nachgestellte Bezahlseite (nur mit zahlung = 'test')
 *   POST /zahlung/stripe         Meldungen von Stripe (Webhook, signiert); /zahlung/fertig = Seite nach der Bezahlung ohne Rücksprungadresse
 *   /einrichten                  Einrichtung im Browser, nur solange daten/einrichtung.txt abgelegt ist (Webspace ohne SSH)
 *   Download-Seite               eigener Zielordner ../download (download.praxisherz.de), sonst Subdomain download.… oder /download: fertige VM und Start-ISO ohne Lizenzschlüssel
 * Der Lizenzschlüssel steht in der Kopfzeile X-Praxisherz-Lizenz, die Server-Kennung in X-Praxisherz-Server.
 * Ohne Umschreiberegeln des Webservers geht auch /index.php/v1/… .
 */
namespace Praxisherz\Lizenzserver;

// Eingebauter PHP-Server (nur Tests und Vorschau): vorhandene Dateien wie verwaltung.css direkt ausliefern.
if (PHP_SAPI === 'cli-server' && !defined('PRAXISHERZ_DOWNLOAD_SEITE') && is_file(__DIR__ . (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) return false;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';
require __DIR__ . '/../src/Einrichtung.php';
require __DIR__ . '/../src/Preis.php';
require __DIR__ . '/../src/Abos.php';
require __DIR__ . '/../src/Zahlung.php';
require __DIR__ . '/../src/Download.php';
require __DIR__ . '/../src/Tarife.php';
require __DIR__ . '/../src/Partner.php';
require __DIR__ . '/../src/Protokoll.php';
require __DIR__ . '/../src/Stripe.php';
require __DIR__ . '/../src/Totp.php';
require __DIR__ . '/../src/Sms.php';
require __DIR__ . '/../src/Qr.php';
require __DIR__ . '/../src/Schema.php';
require __DIR__ . '/../src/Zuordnung.php';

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
$ip = substr(hash('sha256', ($config['salz'] ?? '') . Lizenzen::netz((string)($_SERVER['REMOTE_ADDR'] ?? ''))), 0, 16);   // Adressen nur gekürzt und gehasht merken

try {
    $lizenzen = new Lizenzen($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    $quelle = new Quelle((string)$config['quelle'], (string)($config['github_token'] ?? ''), $daten . '/cache');
    $abos = new Abos($daten . '/lizenzen.sqlite', $lizenzen);
    $protokoll = new Protokoll($daten . '/lizenzen.sqlite');
    $zuordnung = new Zuordnung($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    // Stripe-Anbindung mit den jeweiligen Einstellungen (die Verwaltung ruft sie nach einer Änderung neu auf). Andere API-Adresse nur in Tests.
    $stripeApi = static fn(array $c): StripeApi => new StripeApi((string)($c['stripe_geheim'] ?? ''), getenv('LIZENZSERVER_TEST') && getenv('LIZENZSERVER_STRIPE_API') ? (string)getenv('LIZENZSERVER_STRIPE_API') : 'https://api.stripe.com');
    $stripe = static fn(array $c): ZahlungStripe => new ZahlungStripe($stripeApi($c), $abos, $protokoll, (int)($c['steuer'] ?? 19), $basis);
    $zahlung = match ($config['zahlung'] ?? '') {
        'test' => new ZahlungTest($basis, (string)($config['salz'] ?? '')),
        'stripe' => !empty($config['stripe_geheim']) ? $stripe($config) : null,
        default => null,
    };
    // „bezahlung“ sagt dem Praxisserver, ob hier überhaupt ein Abo abgeschlossen werden kann (sonst zeigt er das Formular nicht).
    $lizenzen->abo = static fn(int $nr): array => $abos->auskunft($nr) + ['bezahlung' => $zahlung !== null];
    $aboDienst = new AboDienst($abos, $zahlung);

    // Download-Seite: eigener Zielordner ../download (sicherer Weg, unabhängig vom Namen in der Adresse), sonst Subdomain download.… oder /download.
    $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $dlHost = defined('PRAXISHERZ_DOWNLOAD_SEITE') || str_starts_with($host, 'download.');
    $dlBasis = $dlHost ? $basisPfad : ($pfad === '/download' || str_starts_with($pfad, '/download/') ? $basisPfad . '/download' : null);
    if ($dlBasis !== null) {
        $dl = $dlHost ? $pfad : (string)substr($pfad, strlen('/download'));
        if ($dl === '' || $dl === '/') {
            $dateien = [];
            try { $dateien = $quelle->downloads(); } catch (\Throwable $e) { error_log('Download-Seite: ' . $e->getMessage()); }
            // Link eines Vertriebspartners (…/download?ref=<code>): Code anzeigen, damit die Praxis ihn beim Abo angibt.
            $ref = strtoupper((string)($_GET['ref'] ?? ''));
            $empfehlung = preg_match(Partner::MUSTER, $ref) ? $abos->partner->zuCode($ref) : null;
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
            header('Content-Type: text/html; charset=utf-8');
            header($empfehlung ? 'Cache-Control: no-store' : 'Cache-Control: public, max-age=300');
            echo Download::seite($dateien, rtrim($dlBasis, '/'), $empfehlung ? ['name' => $empfehlung['name'], 'code' => $empfehlung['code']] : null);
            exit;
        }
        $name = ltrim($dl, '/');
        if (isset(Quelle::DOWNLOADS[$name]) && in_array($methode, ['GET', 'HEAD'], true)) {
            // Bremse gegen Dauerschleifen: höchstens 10 Downloads je Adresse und Stunde (Adresse nur gehasht).
            // Auch bloße Nachfragen (HEAD) kosten hier eine Anfrage bei GitHub: eigene, etwas höhere Grenze.
            $bremse = $methode === 'HEAD' ? 'dh:' . $ip : 'dl:' . $ip;
            if (!$lizenzen->erlaubt($bremse, $methode === 'HEAD' ? 30 : 10, 3600)) json(429, ['fehler' => 'Zu viele Downloads. Bitte in einer Stunde erneut versuchen.']);
            // Direkt von GitHub (kurzlebige, signierte Adresse; geht auch bei privatem Repository): kein Zwischenspeicher, keine Zeitüberschreitung.
            $lizenzen->merken($bremse);
            $adresse = $quelle->downloadAdresse($name);
            if ($adresse !== null) {
                header('Location: ' . $adresse, true, 302);
                header('Cache-Control: no-store');
                exit;
            }
            @set_time_limit(0);
            $datei = $quelle->downloadDatei($name);
            header('Content-Type: ' . (str_ends_with($name, '.iso') ? 'application/x-iso9660-image' : (str_ends_with($name, '.zip') ? 'application/zip' : 'application/octet-stream')));
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . filesize($datei));
            header('Cache-Control: no-store');
            if ($methode === 'GET') readfile($datei);
            exit;
        }
        if ($dl === '/download.css') {
            header('Content-Type: text/css; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            readfile(__DIR__ . '/download.css');
            exit;
        }
        json(404, ['fehler' => 'Unbekannte Adresse.']);
    }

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
        // Abonnement: auch mit abgelaufener oder pausierter Lizenz erreichbar (sonst ließe sich nichts verlängern oder fortsetzen).
        if ($methode === 'POST' && preg_match('#^/v1/abo/(start|aendern|pause|portal)$#D', $pfad, $m)) {
            if (!in_array($stand['status'], ['gueltig', 'abgelaufen', 'pausiert'], true)) {
                $lizenzen->merken('api:' . $ip);
                json(403, ['fehler' => 'Lizenz nicht gültig (' . $stand['status'] . ').']);
            }
            $anfrage = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
            json(200, $aboDienst->{$m[1]}(['id' => (int)$stand['nr'], 'praxis' => $stand['praxis']], is_array($anfrage) ? $anfrage : []));
        }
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
        // Zuordnungsdatei: dieselbe Regel wie bei Updates (oben), Bremse je Lizenz. 200 mit Nummer 0 = keine Datei; 404 heißt nur: Lizenzserver kennt das noch nicht.
        if ($methode === 'GET' && $pfad === '/v1/zuordnung/stand') {
            if ($lizenzen->versuch('zs:' . $stand['nr'], 60, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
            json(200, $zuordnung->stand($server));
        }
        if ($methode === 'GET' && $pfad === '/v1/zuordnung') {
            if ($lizenzen->versuch('zp:' . $stand['nr'], 10, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
            $paket = $zuordnung->paket();
            if ($paket === null) json(410, ['fehler' => 'Es liegt keine Zuordnungsdatei bereit.']);
            $protokoll->schreiben('praxis', 'Zuordnungsdatei Nr. ' . $paket['nummer'] . ' an Lizenz ' . $stand['nr'] . ' ausgeliefert.');
            json(200, $paket['antwort']);
        }
        json(404, ['fehler' => 'Unbekannte Adresse.']);
    }
    // Meldungen von Stripe: nur mit gültiger Signatur (Webhook-Geheimnis aus „Bei Stripe einrichten“). Antwort 200, damit Stripe nicht wiederholt;
    // nur bei einem vorübergehenden Fehler 503 – dann ist nichts gebucht und Stripe schickt die Meldung erneut.
    if ($pfad === '/zahlung/stripe' && $methode === 'POST') {
        if (empty($config['stripe_webhook'])) json(404, ['fehler' => 'Unbekannte Adresse.']);
        if (!$lizenzen->erlaubt('stripe:' . $ip, 30, 600)) json(429, ['fehler' => 'Zu viele ungültige Meldungen.']);
        $roh = (string)file_get_contents('php://input', false, null, 0, 1048576);
        $meldungen = new StripeMeldungen((string)$config['stripe_webhook'], $abos, $aboDienst, $protokoll, !empty($config['stripe_geheim']) ? $stripeApi($config) : null);
        try {
            json(200, ['ok' => true, 'ergebnis' => $meldungen->verarbeiten($roh, (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''))]);
        } catch (Fehler $e) {
            if ($e->getCode() === 400) $lizenzen->merken('stripe:' . $ip);
            throw $e;
        }
    }
    if ($pfad === '/zahlung/fertig') {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('Content-Type: text/html; charset=utf-8');
        $css = htmlspecialchars(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad, ENT_QUOTES) . '/verwaltung.css';
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Praxisherz – Abo</title><link rel="stylesheet" href="' . $css . '"></head><body><main><h1>Vielen Dank</h1><section class="karte schmal">'
            . '<p>Sie können dieses Fenster schließen. In Praxisherz unter „Einrichtung → Updates → Lizenz“ auf „Jetzt prüfen“ klicken, dann ist das Abo sichtbar.</p></section></main></body></html>';
        exit;
    }
    // Nachgestellte Bezahlseite: nur wenn in den Einstellungen zahlung = 'test' steht. Bucht kein Geld.
    if ($pfad === '/zahlung/test' && $zahlung instanceof ZahlungTest) {
        $nr = (int)($_REQUEST['l'] ?? 0);
        if (!hash_equals($zahlung->pruefwert($nr), (string)($_REQUEST['p'] ?? '')) || !$lizenzen->eine($nr)) json(403, ['fehler' => 'Adresse ungültig.']);
        $zurueck = AboDienst::zurueck((string)($_REQUEST['zurueck'] ?? ''));
        $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $meldung = '';
        if ($methode === 'POST') {
            $aboDienst->bezahlt($nr);
            $meldung = '<p class="ok" role="status">Zahlung verbucht (Test). Die Lizenz ist verlängert.</p>';
        }
        $a = $abos->auskunft($nr);
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('Content-Type: text/html; charset=utf-8');
        $css = $h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad) . '/verwaltung.css';
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Praxisherz – Testzahlung</title><link rel="stylesheet" href="' . $css . '"></head><body><main><h1>Testzahlung</h1>' . $meldung
            . '<section class="karte schmal"><p><strong>Dies ist eine nachgestellte Bezahlseite.</strong> Es wird kein Geld abgebucht.</p>'
            . '<p>' . $h(Preis::text((array)$a['stellen'])) . '<br><strong>' . $h(Preis::euro((int)$a['preis_cent'])) . ($a['zahlweise'] === 'jahr' ? ' im Jahr' : ' im Monat') . '</strong> (netto)</p>'
            . '<form method="post" action="' . $h($basisPfad . '/zahlung/test') . '"><input type="hidden" name="l" value="' . $nr . '"><input type="hidden" name="p" value="' . $h((string)$_REQUEST['p']) . '">'
            . '<input type="hidden" name="zurueck" value="' . $h($zurueck) . '"><button>Zahlung bestätigen</button></form>'
            . ($zurueck !== '' ? '<p><a href="' . $h($zurueck) . '">Zurück zu Praxisherz</a></p>' : '') . '</section></main></body></html>';
        exit;
    }
    if ($pfad === '/' || str_starts_with($pfad, '/verwaltung')) {
        (new Verwaltung($lizenzen, $quelle, $config, $basisPfad, $ip, new Einrichtung($daten), $abos, $protokoll, $aboDienst, $stripe, $basis,
            static fn(array $c): Sms => new Sms((string)($c['sms_schluessel'] ?? ''), (string)($c['sms_absender'] ?? ''), getenv('LIZENZSERVER_TEST') && getenv('LIZENZSERVER_SMS_API') ? (string)getenv('LIZENZSERVER_SMS_API') : 'https://gateway.seven.io/api/'), $zuordnung))->ausgeben($pfad, $methode);
        exit;
    }
    json(404, ['fehler' => 'Unbekannte Adresse.']);
} catch (Fehler $e) {
    json($e->getCode() >= 400 ? $e->getCode() : 500, ['fehler' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('Lizenzserver: ' . $e->getMessage());
    json(500, ['fehler' => 'Interner Fehler.']);
}
