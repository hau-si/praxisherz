<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Terminzettel“ (nginx → php-fpm als ph-terminzettel). Die Basis hat die Anmeldung vorher geprüft
 * (auth_request) und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben. Es gibt nur die Einstellungsseite.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTerminzettel\{Ansicht, Seite};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = preg_match('#^/[a-z0-9-]{1,31}$#D', (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '')) ? (string)$_SERVER['PRAXISHERZ_PFAD'] : '/terminzettel';
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';

function tz_json(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $k = tz_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js', 'ppd']);
    // Schreibende Anfragen nur von Seiten dieses Servers (wie in den übrigen Modulen; ohne Kopf Sec-Fetch-Site = Programm oder älterer Browser).
    if (!in_array((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true) && !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true)) { http_response_code(403); echo 'Nicht erlaubt.'; exit; }
    if (!$k->recht('layout')) $k->verweigern();
    Seite::syncBasis($k);   // auch bei der Hinweis-Abfrage: geänderte Praxisdaten und Logo wirken, ohne dass jemand die Seite öffnet
    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: nur, ob der letzte Druck gescheitert ist (keine Patientendaten).
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        echo json_encode(['hinweise' => Seite::hinweise((string)($_SERVER['PRAXISHERZ_PFAD'] ?? '/terminzettel'))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $meldung = $fehler = null;
    if ($rel === '/vorschau' && $method === 'POST') {
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) tz_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
            $values = Seite::mitPraxis(Seite::pruefen(is_array($in['values'] ?? null) ? $in['values'] : []), $k->praxis());
            [$quelle, $zahl] = Seite::wahl($in['quelle'] ?? '', $in['zahl'] ?? 0);
            $r = Seite::beispiel(Seite::overlay($values), quelle: $quelle, zahl: $zahl);
            tz_json(['image' => 'data:image/png;base64,' . base64_encode($r['data']), 'notes' => $r['notes']]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            tz_json(['error' => $e->getMessage()], 422);
        }
    }
    if ($rel === '/logo' && $method === 'POST') {
        // Logo-Upload per fetch: Datei roh im Anfragekörper (wie bei der Pad-Software der Signatur), Antwort als JSON.
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) tz_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            Seite::logoSpeichern(Seite::rohBytes((string)file_get_contents('php://input', false, null, 0, Seite::LOGO_MAX_BYTES + 1)));
            tz_json(['ok' => true]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            tz_json(['error' => $e->getMessage()], 422);
        } catch (Throwable) {
            tz_json(['error' => 'Das Logo konnte nicht verarbeitet werden.'], 500);
        }
    }
    if ($rel !== '/' && $rel !== '') { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if ($method === 'POST') {
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        try {
            $aktion = (string)($_POST['aktion'] ?? '');
            if ($aktion === 'speichern') {
                Seite::speichern(Seite::mitPraxis(Seite::pruefen($_POST), $k->praxis()));
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'logo-entfernen') {
                Seite::logoEntfernen();
                Seite::syncBasis($k);
                $meldung = Seite::logoAusPraxis() ? 'Eigenes Logo entfernt. Gedruckt wird das Logo aus den Praxisdaten.' : 'Logo entfernt.';
            } elseif ($aktion === 'testdruck') {
                Seite::testdruck($k, Seite::werte($k->praxis()), ...Seite::wahl($_POST['vorschau_quelle'] ?? '', $_POST['vorschau_zahl'] ?? 0));
                $meldung = 'Beispiel-Terminzettel ' . (($am = $k->amDrucker('bon')) !== '' ? 'gedruckt' . $am : 'an den Bondrucker übergeben') . ' (gespeichertes Layout).';
            } else {
                throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    }
    $host = preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'server')) ?: 'server';
    $host = preg_replace('/:\d+$/', '', $host);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Terminzettel', Ansicht::seite($base, Seite::werte($k->praxis()), $k->csrf(), $k->druckerRollen()['bon'], $meldung, $fehler, $host), ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Der Terminzettel ist gerade nicht erreichbar.';
}
