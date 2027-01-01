<?php
declare(strict_types=1);
/**
 * Praxisherz-Lizenzserver: Eingang für alle Anfragen.
 *   POST /v1/pruefen             Lizenz prüfen (signierte Antwort)
 *   POST /v1/freischaltung       Freischaltung anfragen, Code einlösen, Stand, bestätigen, löschen, Einsprung ins Forum (signierte Antwort, ohne Lizenzschlüssel)
 *   GET  /v1/zuordnung[/stand]   Zuordnungsdatei für „Zahlen aus T2med“ bzw. welche gilt (signierte Antwort, mit Freischaltung oder gültiger Lizenz: Zugang::fuer)
 *   GET  /v1/regelpakete[/stand] Regelpakete der Auswertung und Zusatzinhalte für den Fragebogen bzw. ob es neue gibt (ebenso)
 *   /verwaltung                  Schlüssel ausstellen und sperren (mit Passwort)
 *   /einrichten                  Einrichtung im Browser, nur solange daten/einrichtung.txt abgelegt ist (Webspace ohne SSH)
 *   Download-Seite               eigener Zielordner ../download (download.praxisherz.de), sonst Subdomain download.… oder /download: fertige VM und Start-ISO
 * Der Lizenzschlüssel steht in der Kopfzeile X-Praxisherz-Lizenz, die Server-Kennung in X-Praxisherz-Server, der Zugangswert der Freischaltung in X-Praxisherz-Freischaltung.
 * Ohne Umschreiberegeln des Webservers geht auch /index.php/v1/… .
 */
namespace Praxisherz\Lizenzserver;

// Eingebauter PHP-Server (nur Tests und Vorschau): vorhandene Dateien wie verwaltung.css direkt ausliefern.
if (PHP_SAPI === 'cli-server' && !defined('PRAXISHERZ_DOWNLOAD_SEITE') && is_file(__DIR__ . (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) return false;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';
require __DIR__ . '/../src/Einrichtung.php';
require __DIR__ . '/../src/Download.php';
require __DIR__ . '/../src/Protokoll.php';
require __DIR__ . '/../src/Totp.php';
require __DIR__ . '/../src/Sms.php';
require __DIR__ . '/../src/Qr.php';
require __DIR__ . '/../src/Schema.php';
require __DIR__ . '/../src/Zuordnung.php';
require __DIR__ . '/../src/Freischaltungen.php';
require __DIR__ . '/../src/Zugang.php';
require __DIR__ . '/../src/Regelpakete.php';
require __DIR__ . '/../src/Post.php';
require __DIR__ . '/../src/FreiAnsicht.php';
require __DIR__ . '/../src/ForumVerwaltung.php';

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
$wert = static fn(int $bytes): string => substr(hash('sha256', ($config['salz'] ?? '') . Lizenzen::netz((string)($_SERVER['REMOTE_ADDR'] ?? ''), $bytes)), 0, 16);   // Adressen nur gekürzt und gehasht merken
$ip = $wert(8);

try {
    $lizenzen = new Lizenzen($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    $quelle = new Quelle((string)$config['quelle'], (string)($config['github_token'] ?? ''), $daten . '/cache');
    $protokoll = new Protokoll($daten . '/lizenzen.sqlite');
    $zuordnung = new Zuordnung($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    $frei = new Freischaltungen($daten . '/lizenzen.sqlite', (string)($config['salz'] ?? ''));
    $regel = new Regelpakete($daten . '/lizenzen.sqlite', base64_decode((string)$config['signierschluessel']));
    // Download-Seite: eigener Zielordner ../download (sicherer Weg, unabhängig vom Namen in der Adresse), sonst Subdomain download.… oder /download.
    $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $dlHost = defined('PRAXISHERZ_DOWNLOAD_SEITE') || str_starts_with($host, 'download.');
    $dlBasis = $dlHost ? $basisPfad : ($pfad === '/download' || str_starts_with($pfad, '/download/') ? $basisPfad . '/download' : null);
    if ($dlBasis !== null) {
        $dl = $dlHost ? $pfad : (string)substr($pfad, strlen('/download'));
        if ($dl === '' || $dl === '/') {
            $dateien = [];
            try { $dateien = $quelle->downloads(); } catch (\Throwable $e) { error_log('Download-Seite: ' . $e->getMessage()); }
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: public, max-age=300');
            echo Download::seite($dateien, rtrim($dlBasis, '/'));
            exit;
        }
        $name = ltrim($dl, '/');
        if (isset(Quelle::DOWNLOADS[$name]) && in_array($methode, ['GET', 'HEAD'], true)) {
            // Bremse gegen Dauerschleifen: höchstens 10 Downloads je Adresse und Stunde (Adresse nur gehasht).
            // Auch bloße Nachfragen (HEAD) kosten hier eine Anfrage bei GitHub: eigene, etwas höhere Grenze.
            $bremse = $methode === 'HEAD' ? 'dh:' . $ip : 'dl:' . $ip;
            if (!$lizenzen->erlaubt($bremse, $methode === 'HEAD' ? 30 : 10, 3600)) json(429, ['fehler' => 'Zu viele Downloads. Bitte in einer Stunde erneut versuchen.']);
            // Direkt von GitHub (kurzlebige, signierte Adresse): kein Zwischenspeicher, keine Zeitüberschreitung.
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
        $zugang = (string)($_SERVER['HTTP_X_PRAXISHERZ_FREISCHALTUNG'] ?? '');

        // Löschfristen der Freischaltungen: zweimal am Tag bei irgendeiner Anfrage, ohne Zeitdienst
        $aufraeumen = static function () use ($frei, $protokoll): void { foreach ($frei->aufraeumen() as $t) $protokoll->schreiben('system', $t); };
        if ($lizenzen->versuch('fristen', 1, 43200)) $aufraeumen();

        // Freischaltung: ohne Lizenzschlüssel. Nie 403 oder 404, daran erkennt die Basis einen älteren Lizenzserver.
        if ($pfad === '/v1/freischaltung') {
            $z = Freischaltungen::zugang($zugang);
            $lizenzen->erlaubt('fr:' . $ip, 60, 3600);      // räumt Altes weg
            if ($lizenzen->versuch('fr:' . $ip, 60, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
            $roh = (string)file_get_contents('php://input', false, null, 0, 8193);
            $a = strlen($roh) <= 8192 ? json_decode($roh, true, 8) : null;
            $art = is_array($a) ? $a['art'] ?? '' : '';
            if ($methode !== 'POST' || $z === '' || !preg_match('/^[0-9a-f]{32}$/D', $server) || !in_array($art, ['anfrage', 'code', 'stand', 'bestaetigen', 'loeschen', 'forum'], true)
                || !is_string($a['nonce'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $a['nonce'])) json(400, ['fehler' => 'Anfrage ungültig.']);
            $aufraeumen();
            switch ($art) {
                case 'anfrage':
                    if (!is_string($a['kennung'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $a['kennung'])) json(400, ['fehler' => 'Anfrage ungültig.']);
                    $angaben = Freischaltungen::pruefen($a['angaben'] ?? null);
                    // Je Anschluss, bei IPv6 zusätzlich je /48 (ein einzelner Kunde kann viele /64 haben), zuletzt insgesamt
                    if ($lizenzen->versuch('fra:' . $ip, 5, 86400) === 0 || (!$frei->laeuft($z) && ($lizenzen->versuch('frn:' . $wert(6), 10, 86400) === 0 || $lizenzen->versuch('fra', 60, 86400) === 0))) json(429, ['fehler' => 'Heute gab es schon viele Anfragen. Bitte morgen erneut versuchen.']);
                    $protokoll->schreiben('praxis', 'Freischaltung Nr. ' . $frei->anfragen($z, $server, $angaben, $a['kennung']) . ' angefragt.');
                    break;
                case 'code':
                    if ($lizenzen->versuch('frc:' . $ip, 10, 3600) === 0) json(429, ['fehler' => 'Zu viele Versuche. Bitte in einer Stunde erneut versuchen.']);
                    $protokoll->schreiben('praxis', 'Freischaltung Nr. ' . $frei->einloesen($z, $server, is_string($a['code'] ?? null) ? $a['code'] : '') . ': Code eingelöst, aktiv.');
                    break;
                case 'bestaetigen': $protokoll->schreiben('praxis', 'Freischaltung Nr. ' . $frei->bestaetigen($z, $server) . ': Angaben bestätigt.'); break;
                case 'loeschen': foreach ($frei->vergessen($z) as $nr) $protokoll->schreiben('praxis', 'Freischaltung Nr. ' . $nr . ': von der Praxis gelöscht.'); break;
                case 'forum':
                    // Einsprung aus Praxisherz: Die Marke behält der Praxisserver, hier liegt nur ihr SHA-256-Wert (forum/src/Zugang.php, einsprungAnlegen)
                    $hex = static fn(string $k): bool => is_string($a[$k] ?? null) && preg_match('/^[0-9a-f]{64}$/D', $a[$k]) === 1;
                    if (!$hex('marke') || !$hex('nutzer')) json(400, ['fehler' => 'Anfrage ungültig.']);
                    if ($lizenzen->versuch('frf:' . $ip, 60, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
                    $nr = $frei->aktivNr($z, $server);
                    if ($nr === 0) json(409, ['fehler' => 'Ihre Praxis ist nicht freigeschaltet.']);
                    if (empty($config['forum']['an']) || empty($config['forum']['adresse']) || strlen((string)($config['salz'] ?? '')) < 16) json(409, ['fehler' => 'Das Forum ist gerade geschlossen.']);
                    \Praxisherz\Forum\Zugang::einsprungAnlegen(new \Praxisherz\Forum\Daten($daten . '/' . \Praxisherz\Forum\Daten::DATEI, (string)$config['salz']), $nr, $a['marke'], $a['nutzer']);
                    break;
            }
            // Danach, wenn die Praxis ihre Antwort schon hat: höchstens eine E-Mail. Nach einem Fehler erst in zehn Minuten wieder.
            register_shutdown_function(static function () use ($config, $lizenzen, $frei): void {
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                try {
                    $post = new Post((array)($config['post'] ?? []));
                    if (!$post->bereit() || !$lizenzen->erlaubt('post-fehler', 1, 600)) return;
                    if ($lizenzen->erlaubt('post-anfrage', 20, 86400) && $frei->melden(static fn(array $x) => $post->neueAnfrage($x, rtrim((string)($config['adresse'] ?? ''), '/')))) $lizenzen->merken('post-anfrage');
                    else $frei->erinnern(static fn(array $z) => $post->erinnerung($z, $frei->fristBis($z), Freischaltungen::abstandText($frei->abstand())));
                } catch (\Throwable $e) {
                    $lizenzen->merken('post-fehler');
                    error_log('Lizenzserver, E-Mail: ' . ($e instanceof Fehler ? $e->getMessage() : get_class($e)));
                }
            });
            json(200, $lizenzen->unterschrieben(['format' => Freischaltungen::FORMAT, 'zweck' => Freischaltungen::ZWECK, 'server' => $server, 'nonce' => $a['nonce'], 'zeit' => time()] + $frei->auskunft($z, $server)));
        }

        // Zuordnungsdatei und Regelpakete: Wer sie bekommt, entscheidet nur Zugang::fuer. Bremse je Zugang. 200 mit Nummer 0 = es gibt keine; 404 heißt nur: Lizenzserver kennt das noch nicht.
        if ($methode === 'GET' && preg_match('#^/v1/(zuordnung|regelpakete)(/stand)?$#D', $pfad, $m)) {
            $mit = preg_match(Lizenzen::MUSTER, $schluessel) === 1;
            if (!preg_match('/^[0-9a-f]{32}$/D', $server) || (!$mit && Freischaltungen::zugang($zugang) === '')) json(400, ['fehler' => 'Lizenzschlüssel oder Server-Kennung fehlt.']);
            if (!$lizenzen->erlaubt('api:' . $ip, 30, 600)) json(429, ['fehler' => 'Zu viele Fehlversuche. Bitte später erneut versuchen.']);
            $wer = Zugang::fuer($frei, $lizenzen, $schluessel, $server, $zugang);
            if ($wer === null) {
                $lizenzen->merken('api:' . $ip);
                json(403, ['fehler' => $mit ? 'Lizenz nicht gültig (' . $lizenzen->stand($schluessel, $server)['status'] . ').' : 'Die Freischaltung ist nicht aktiv.']);
            }
            $quelleDatei = $m[1] === 'zuordnung' ? $zuordnung : $regel;
            $kurz = $m[1][0];
            if (isset($m[2])) {
                if ($lizenzen->versuch($kurz . 's:' . $wer, 60, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
                json(200, $quelleDatei->stand($server));
            }
            if ($lizenzen->versuch($kurz . 'p:' . $wer, 10, 3600) === 0) json(429, ['fehler' => 'Zu viele Anfragen. Bitte in einer Stunde erneut versuchen.']);
            $land = is_string($_GET['land'] ?? null) && preg_match('/^[A-Z]{2}$/D', $_GET['land']) === 1 ? $_GET['land'] : '';      // wird nicht gespeichert
            $paket = $kurz === 'z' ? $zuordnung->paket() : $regel->paket($land);
            if ($paket === null) json(410, ['fehler' => $kurz === 'z' ? 'Es liegt keine Zuordnungsdatei bereit.' : 'Es liegen keine Zusatzinhalte bereit.']);
            $protokoll->schreiben('praxis', ($kurz === 'z' ? 'Zuordnungsdatei Nr. ' : 'Regelpakete und Zusatzinhalte, Stand ') . $paket['nummer'] . ' an ' . Zugang::text($wer) . ' ausgeliefert.');
            json(200, $paket['antwort']);
        }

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
        json(404, ['fehler' => 'Unbekannte Adresse.']);
    }
    if ($pfad === '/' || str_starts_with($pfad, '/verwaltung')) {
        (new Verwaltung($lizenzen, $quelle, $config, $basisPfad, $ip, new Einrichtung($daten), $protokoll,
            static fn(array $c): Sms => new Sms((string)($c['sms_schluessel'] ?? ''), (string)($c['sms_absender'] ?? ''), getenv('LIZENZSERVER_TEST') && getenv('LIZENZSERVER_SMS_API') ? (string)getenv('LIZENZSERVER_SMS_API') : 'https://gateway.seven.io/api/'), $zuordnung, $frei, $regel))->ausgeben($pfad, $methode);
        exit;
    }
    json(404, ['fehler' => 'Unbekannte Adresse.']);
} catch (Fehler $e) {
    json($e->getCode() >= 400 ? $e->getCode() : 500, ['fehler' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('Lizenzserver: ' . $e->getMessage());
    json(500, ['fehler' => 'Interner Fehler.']);
}
