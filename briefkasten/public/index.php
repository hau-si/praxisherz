<?php
declare(strict_types=1);
/**
 * Praxisherz-Briefkasten für Fragebögen: Eingang für alle Anfragen.
 *   GET  /f/<id>             Seite für den Patienten (lädt formular.js; der Schlüsselabdruck steht hinter # und erreicht nie einen Server)
 *   POST /f/<id>/oeffnen     Fragebogen laden (mit SMS-Code, falls verlangt)
 *   POST /f/<id>/datei       ein verschlüsselter Teil eines Dokuments (Kopfzeilen X-Ticket, X-Datei, X-Teil „0/3“), vor dem Absenden
 *   POST /f/<id>/senden      verschlüsselte Antworten abgeben (einmal)
 *   GET  /t/<id>             Tablet in der Praxis (Wartezimmer): Ruhebild, zeigt einen von der Praxis geschickten Fragebogen
 *   POST /t/<id>/abholen     Tablet fragt nach einem Auftrag (Zugang aus dem Koppel-QR-Code)
 *   POST /t/<id>/koppeln     Koppel-Code einlösen (nur einmal, nur bis zu seinem Ablauf); danach gilt das eigene Geheimnis des Tablets
 *   GET  /d/<id>             „Stimmen Ihre Daten?“ am Tablet: die Angaben stehen nur im verschlüsselten Auftrag; Öffnen und Absenden wie /f/<id>
 *   GET  /n/<name>           fester Link zu einem Fragebogen ohne Einladung (Homepage, Terminbestätigung); POST /n/<name>/oeffnen, /n/<name>/senden
 *   GET  /a/<id>             Erinnerungen der Praxis abbestellen (abmelden.js meldet es, sobald die Seite sichtbar ist); POST /a/<id> = Knopf „Abbestellen“
 *                            im Mailprogramm (List-Unsubscribe-Post), POST /a/<id>/weg und /a/<id>/doch („War ein Versehen“) von der Seite
 *   GET  /b                  anonyme Bewertung der Praxis;  POST /b/oeffnen, /b/senden
 *   POST /v1/abgleich        Praxisserver: Einladungen ablegen, Antworten abholen, quittieren (HMAC-unterschrieben)
 *   POST /v1/datei           Praxisserver: einen Teil eines Dokuments holen (HMAC-unterschrieben)
 *   /einrichten              Einrichtung im Browser, nur solange daten/einrichtung.txt abgelegt ist
 * Ohne Umschreiberegeln des Webservers geht auch /index.php/… .
 */
namespace Praxisherz\Briefkasten;

if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) return false;

// Warnungen von PHP nie in die Antwort (sie nennen Pfade), auch wenn der Webspace sie anzeigt
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ob_start();

require __DIR__ . '/../src/Briefkasten.php';
require __DIR__ . '/../src/Einrichtung.php';

$daten = getenv('BRIEFKASTEN_DATEN') ?: dirname(__DIR__) . '/daten';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');

/** Regel für alle Seiten mit Skript; gleich halten mit Pruefung::REGELN im Modul Fragebogen (Test). */
const REGEL = "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self' data: blob:; form-action 'none'; frame-ancestors 'none'; base-uri 'none'; worker-src 'none'; require-trusted-types-for 'script'; trusted-types 'none'";

function json(int $code, array $daten): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

try {
    $config = is_file($daten . '/config.php') ? require $daten . '/config.php' : null;
} catch (\Throwable) {
    $config = null;
}
if (!is_array($config) || !isset($config['geheim'], $config['ticket'], $config['salz'])) $config = null;

$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$skript = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
if (!str_ends_with($skript, '.php')) $skript = '/index.php';
$basisPfad = str_starts_with($pfad, $skript) ? $skript : rtrim(dirname($skript), '/');
$pfad = '/' . ltrim(substr($pfad, strlen($basisPfad)), '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
if (!$https && !getenv('BRIEFKASTEN_TEST')) json(400, ['fehler' => 'Nur über HTTPS.']);
if ($https) header('Strict-Transport-Security: max-age=31536000');
// Der Briefkasten nutzt keinen Service Worker. Fragt ein Gerät trotzdem nach einem, hat ihn jemand anderes hinterlassen: Er meldet sich damit selbst ab.
if (($_SERVER['HTTP_SERVICE_WORKER'] ?? '') === 'script') {
    header('Content-Type: text/javascript; charset=utf-8');
    echo "self.addEventListener('install', () => self.skipWaiting());\n"
        . "self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((n) => Promise.all(n.map((k) => caches.delete(k)))).then(() => self.registration.unregister())"
        . ".then(() => self.clients.matchAll({type: 'window'})).then((l) => l.forEach((c) => c.navigate(c.url)))));\n";
    exit;
}
$version = trim((string)@file_get_contents(dirname(__DIR__) . '/VERSION'));
$jetzt = getenv('BRIEFKASTEN_TEST') && isset($_SERVER['HTTP_X_TEST_ZEIT']) ? (int)$_SERVER['HTTP_X_TEST_ZEIT'] : time();

if ($pfad === '/einrichten') {
    $e = new Einrichtung($daten);
    try {
        if ($e->code() === null) json(404, ['fehler' => 'Unbekannte Adresse.']);
        $e->ausgeben($config, $basisPfad, $methode, 'https://' . preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . $basisPfad);
    } catch (\Throwable $t) {
        error_log('Briefkasten-Einrichtung: ' . get_class($t));
        json(500, ['fehler' => 'Interner Fehler.']);
    }
    exit;
}
if ($config === null) json(503, ['fehler' => 'Der Briefkasten ist noch nicht eingerichtet.']);

try {
    $bk = new Briefkasten(Briefkasten::datei($daten, $config), $config);
    $anschluss = $bk->anschluss((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $weite = $bk->weite((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $bk->pflege($jetzt);

    if ($pfad === '/v1/abgleich' || $pfad === '/v1/datei') {
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        $koerper = (string)file_get_contents('php://input', false, null, 0, 8 * 1024 * 1024 + 1);
        if (strlen($koerper) > 8 * 1024 * 1024) json(413, ['fehler' => 'Anfrage zu groß.']);
        try {
            $bk->pruefen($koerper, (string)($_SERVER['HTTP_X_PRAXISHERZ_ZEIT'] ?? ''), strtolower((string)($_SERVER['HTTP_X_PRAXISHERZ_SIGNATUR'] ?? '')), $jetzt);
        } catch (Fehler $f) {
            // Nur Fehlversuche bremsen: Der richtig unterschriebene Abgleich geht immer durch, auch wenn vom selben Anschluss Unsinn kam.
            if (!$bk->erlaubt('api:' . $anschluss, 120, 600, $jetzt)) json(429, ['fehler' => 'Zu viele Anfragen.']);
            $bk->merken('api:' . $anschluss, $jetzt);
            json(403, ['fehler' => $f->getMessage()]);
        }
        if ($pfad === '/v1/datei') {
            $teil = $bk->dateiHolen(json_decode($koerper, true));
            if ($teil === null) json(404, ['fehler' => 'Dieses Dokument liegt hier nicht.', 'grund' => 'fehlt']);
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . strlen($teil));
            while (ob_get_level() > 0) ob_end_clean();
            echo $teil;
            exit;
        }
        try {
            json(200, $bk->abgleich((array)json_decode($koerper, true), $jetzt) + ['version' => $version]);
        } catch (Fehler $f) {
            json(422, ['fehler' => $f->getMessage()]);
        }
    }

    // Fußzeile mit Datenschutz und Impressum der Praxis (Adressen kommen vom Praxisserver). Am Tablet der Praxis ersetzt formular.js die Links durch
    // einen Hinweis auf die Anmeldung (Patienten sollen dort nicht von der Seite weg).
    $fuss = static function () use ($bk): string {
        $r = $bk->rechtliches();
        $links = [];
        if ($r['datenschutz'] !== '') $links[] = '<a href="' . h($r['datenschutz']) . '" target="_blank" rel="noopener noreferrer">Datenschutz</a>';
        if ($r['impressum'] !== '') $links[] = '<a href="' . h($r['impressum']) . '" target="_blank" rel="noopener noreferrer">Impressum</a>';
        return '<footer class="rechtliches" data-tablet-text="Hinweise zum Datenschutz erhalten Sie an der Anmeldung.">'
            . ($links ? implode(' · ', $links) : 'Hinweise zum Datenschutz erhalten Sie in Ihrer Praxis.') . '</footer>';
    };

    if (preg_match('#^/f/([A-Za-z0-9_-]{22})/datei$#D', $pfad, $m)) {
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        if (strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')) !== 'application/octet-stream') json(415, ['fehler' => 'Ungültige Anfrage.']);
        if (!$bk->linkErlaubt('dt', $m[1], $anschluss, 400, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
        $roh = (string)file_get_contents('php://input', false, null, 0, Briefkasten::DATEI_TEIL + 1);
        [$code, $antwort] = $bk->dateiAnnehmen($m[1], (string)($_SERVER['HTTP_X_TICKET'] ?? ''), (string)($_SERVER['HTTP_X_DATEI'] ?? ''), (string)($_SERVER['HTTP_X_TEIL'] ?? ''), $roh, $jetzt);
        json($code, $antwort);
    }

    if (preg_match('#^/f/([A-Za-z0-9_-]{22})(/oeffnen|/senden)?$#D', $pfad, $m)) {
        $id = $m[1];
        $aktion = $m[2] ?? '';
        if ($aktion === '') {
            if ($methode !== 'GET' && $methode !== 'HEAD') json(405, ['fehler' => 'Nur GET.']);
            header('Content-Security-Policy: ' . REGEL);
            header('Content-Type: text/html; charset=utf-8');
            $b = h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad);
            echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
                . '<title>Fragebogen</title><link rel="stylesheet" href="' . $b . '/formular.css?v=' . h($version) . '"><script src="' . $b . '/pq.js?v=' . h($version) . '" defer></script><script src="' . $b . '/formular.js?v=' . h($version) . '" defer></script></head>'
                . '<body><main id="fb" data-basis="' . h($basisPfad) . '" data-id="' . h($id) . '" aria-live="polite"><noscript><p class="fehler">Bitte JavaScript einschalten: '
                . 'Ihre Angaben werden auf Ihrem Gerät verschlüsselt, bevor sie gesendet werden.</p></noscript><p class="laden">Wird geladen …</p></main>' . $fuss() . '</body></html>';
            exit;
        }
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) json(415, ['fehler' => 'JSON erforderlich.']);
        $roh = (string)file_get_contents('php://input', false, null, 0, Briefkasten::ANTWORT_MAX + 8193);   // + Kopf, Ticket und Hybrid-Teile (kem, epk)
        if (strlen($roh) > Briefkasten::ANTWORT_MAX + 8192) json(413, ['fehler' => 'Die Angaben sind zu groß. Bitte die Unterschrift kleiner zeichnen.']);
        $d = json_decode($roh, true);
        if ($aktion === '/oeffnen') {
            if (!$bk->linkErlaubt('auf', $id, $anschluss, 60, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
            [$code, $antwort] = $bk->oeffnen($id, is_array($d) ? Briefkasten::text($d, 'code') : '', $jetzt);
            json($code, $antwort);
        }
        if (!$bk->linkErlaubt('ab', $id, $anschluss, 30, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
        [$code, $antwort] = $bk->senden($id, $d, $jetzt);
        json($code, $antwort);
    }

    $seite = static function (string $titel, string $main, array $skripte, string $klasse) use ($basisPfad, $version): never {
        header('Content-Security-Policy: ' . REGEL);
        header('Content-Type: text/html; charset=utf-8');
        $b = h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad);
        $kopf = '';
        foreach ($skripte as $s) $kopf .= str_ends_with($s, '.css') ? '<link rel="stylesheet" href="' . $b . '/' . $s . '?v=' . h($version) . '">' : '<script src="' . $b . '/' . $s . '?v=' . h($version) . '" defer></script>';
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow">'
            . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">'
            . '<title>' . h($titel) . '</title>' . $kopf . '</head><body class="' . h($klasse) . '">' . $main . '</body></html>';
        exit;
    };
    $eingabe = static function (int $max): mixed {
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) json(415, ['fehler' => 'JSON erforderlich.']);
        $roh = (string)file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($roh) > $max) json(413, ['fehler' => 'Anfrage zu groß.']);
        return json_decode($roh, true);
    };

    if (preg_match('#^/t/([A-Za-z0-9_-]{22})(/abholen|/koppeln)?$#D', $pfad, $m)) {
        if (($m[2] ?? '') === '') {
            if ($methode !== 'GET' && $methode !== 'HEAD') json(405, ['fehler' => 'Nur GET.']);
            $seite('Praxis-Tablet', '<main id="tb" data-basis="' . h($basisPfad) . '" data-id="' . h($m[1]) . '"><noscript><p class="fehler">Bitte JavaScript einschalten.</p></noscript><p class="laden">Wird geladen …</p></main>'
                . '<footer class="rechtliches">Hinweise zum Datenschutz erhalten Sie an der Anmeldung.</footer>',
                ['tablet.css', 'tablet.js'], 'tablet');
        }
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        [$code, $antwort] = $m[2] === '/koppeln' ? $bk->tabletKoppeln($m[1], $eingabe(2000), $jetzt) : $bk->tabletAbholen($m[1], $eingabe(2000), $jetzt);
        // Nur Fehlversuche zählen und bremsen: Ein Tablet fragt alle paar Sekunden, und wer im selben WLAN Unsinn schickt, hält es nicht auf.
        if ($code !== 200) {
            if (!$bk->erlaubt('tab:' . $anschluss, 30, 600, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
            $bk->merken('tab:' . $anschluss, $jetzt);
        }
        json($code, $antwort);
    }

    if (preg_match('#^/d/([A-Za-z0-9_-]{22})$#D', $pfad, $m)) {
        if ($methode !== 'GET' && $methode !== 'HEAD') json(405, ['fehler' => 'Nur GET.']);
        $seite('Stimmen Ihre Daten?', '<main id="dt" data-basis="' . h($basisPfad) . '" data-id="' . h($m[1]) . '"><noscript><p class="fehler">Bitte JavaScript einschalten.</p></noscript><p class="laden">Wird geladen …</p></main>' . $fuss(),
            ['formular.css', 'daten.css', 'pq.js', 'formular.js', 'daten.js'], 'daten');
    }

    if (preg_match('#^/a/([A-Za-z0-9_-]{22})(/weg|/doch)?$#D', $pfad, $m)) {
        if ($methode === 'GET' || $methode === 'HEAD') {
            // Der Aufruf allein ändert nichts: Virenscanner und Linkvorschauen öffnen jeden Link einer E-Mail.
            if (($m[2] ?? '') !== '') json(405, ['fehler' => 'Nur POST.']);
            $seite('Erinnerungen abbestellen', '<main id="ab" data-basis="' . h($basisPfad) . '" data-id="' . h($m[1]) . '" aria-live="polite"><noscript><p class="fehler">Bitte JavaScript einschalten oder rufen Sie uns an.</p></noscript>'
                . '<p class="laden">Einen Moment …</p></main>' . $fuss(), ['formular.css', 'abmelden.js'], '');
        }
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        if (($m[2] ?? '') === '' && ($_POST['List-Unsubscribe'] ?? '') !== 'One-Click') json(400, ['fehler' => 'Ungültige Anfrage.']);
        if (($m[2] ?? '') !== '') $eingabe(200);
        [$code, $antwort] = $bk->abbestellen($m[1], ($m[2] ?? '') === '/doch' ? 'doch' : 'weg', $anschluss, $jetzt, $weite);
        json($code, $antwort);
    }

    if (preg_match('#^/n/([a-z0-9][a-z0-9-]{1,39})(/oeffnen|/senden)?$#D', $pfad, $m)) {
        $aktion = $m[2] ?? '';
        if ($aktion === '') {
            if ($methode !== 'GET' && $methode !== 'HEAD') json(405, ['fehler' => 'Nur GET.']);
            $seite('Fragebogen', '<main id="fb" data-basis="' . h($basisPfad) . '" data-name="' . h($m[1]) . '" aria-live="polite"><noscript><p class="fehler">Bitte JavaScript einschalten: '
                . 'Ihre Angaben werden auf Ihrem Gerät verschlüsselt, bevor sie gesendet werden.</p></noscript><p class="laden">Wird geladen …</p></main>' . $fuss(), ['formular.css', 'pq.js', 'formular.js'], 'fest');
        }
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        if ($aktion === '/oeffnen') {
            if (!$bk->zaehlen('nauf:' . $anschluss, 300, 3600, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
            [$code, $antwort] = $bk->festerOeffnen($m[1], $jetzt);
            json($code, $antwort);
        }
        [$code, $antwort] = $bk->festerSenden($m[1], $eingabe(Briefkasten::ANTWORT_MAX + 8192), $anschluss, $jetzt, $weite);
        json($code, $antwort);
    }

    if (preg_match('#^/b(/oeffnen|/senden)?$#D', $pfad, $m)) {
        $aktion = $m[1] ?? '';
        if ($aktion === '') {
            if ($methode !== 'GET' && $methode !== 'HEAD') json(405, ['fehler' => 'Nur GET.']);
            $seite('Bewertung', '<main id="bw" data-basis="' . h($basisPfad) . '" aria-live="polite"><noscript><p class="fehler">Bitte JavaScript einschalten: '
                . 'Ihre Bewertung wird auf Ihrem Gerät verschlüsselt, bevor sie gesendet wird.</p></noscript><p class="laden">Wird geladen …</p></main>' . $fuss(), ['formular.css', 'tablet.css', 'pq.js', 'formular.js', 'bewertung.js'], 'bewertung');
        }
        if ($methode !== 'POST') json(405, ['fehler' => 'Nur POST.']);
        $d = $eingabe(Briefkasten::BEWERTUNG_PAKET + 8192);
        if ($aktion === '/oeffnen') {
            if (!$bk->zaehlen('bwauf:' . $anschluss, 300, 3600, $jetzt)) json(429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']);
            [$code, $antwort] = $bk->bewertungOeffnen($jetzt);
            json($code, $antwort);
        }
        [$code, $antwort] = $bk->bewertungSenden($d, $anschluss, $jetzt, $weite);
        json($code, $antwort);
    }

    if ($pfad === '/' && ($methode === 'GET' || $methode === 'HEAD')) {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('Content-Type: text/html; charset=utf-8');
        $b = h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad);
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Fragebogen</title><link rel="stylesheet" href="' . $b . '/formular.css"></head><body><main><h1>Fragebogen</h1>'
            . '<p>Bitte öffnen Sie den Link oder QR-Code, den Sie von Ihrer Praxis bekommen haben.</p><p class="klein">Praxisherz-Briefkasten ' . h($version) . '</p></main>' . $fuss() . '</body></html>';
        exit;
    }
    json(404, ['fehler' => 'Unbekannte Adresse.']);
} catch (\Throwable $t) {
    error_log('Briefkasten: ' . get_class($t));
    json(500, ['fehler' => 'Interner Fehler. Bitte später erneut versuchen.']);
}
