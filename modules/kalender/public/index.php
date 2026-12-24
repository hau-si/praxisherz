<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Kalender“ (nginx → php-fpm als ph-kalender). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und
 * Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKalender\{Aktionen, Ansicht, Belegt, Hinweise, Karte, Zeit};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = kal_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$json = static function (array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$zeichen = static fn(string $text): string => substr(hash_hmac('sha256', 'meldung:' . $text, kal_modul()->csrf()), 0, 32);
/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung, nie mit Angaben zum Patienten. */
$weiter = static function (string $ziel, string $ok = '', string $fehler = '') use ($base, $zeichen): never {
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 400);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    if ($text !== '') $ort .= (str_contains($ort, '?') ? '&' : '?') . http_build_query([($fehler !== '' ? 'fehler' : 'ok') => $text, 's' => $zeichen($text)]);
    $GLOBALS['kal_ort'] = $base . $ort . ($anker !== '' ? '#' . $anker : '');   // für die Seitentests
    header('Location: ' . $GLOBALS['kal_ort'], true, 303);
    exit;
};

try {
    $k = kal_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit; sie enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['kalender' => $k->recht('kalender'), 'absagen_alle' => $k->recht('absagen_alle'), 'einstellen' => $k->recht('einstellen')];
    if (!$r['kalender'] && !$r['einstellen']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => Hinweise::liste($k, $r, $base)]);
    }
    if ($rel === '/patient-karte') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        PraxisherzKarte::beantworten($k, static fn(array $p, string $v): array => Karte::zeilen($k, $base, $p, $v), mehrzahl: 'Termine', uebersicht: static fn(array $p): array => Karte::uebersicht($k, $base, $p));
    }
    if ($rel === '/aktion') {
        if ($methode !== 'POST') $weiter('/');
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit("Sitzung abgelaufen. Bitte die Seite neu laden.\n"); }
        $zurueck = (Zeit::tag($_POST['von_tag'] ?? null) !== null) ? '/?tag=' . $_POST['von_tag'] : (($r['einstellen'] && !$r['kalender']) || in_array(Aktionen::RECHTE[is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : ''] ?? '', ['einstellen'], true) ? '/einstellungen' : '/');
        try { [$text, $ziel] = Aktionen::tun($k, $_POST, $k->benutzer(), $wer); }
        catch (InvalidArgumentException | Belegt $e) { $weiter($zurueck, '', $e->getMessage()); }
        $weiter($ziel, $text);
    }
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Seite nicht gefunden.\n"); }
    if ($rel === '/' && !$r['kalender']) $weiter('/einstellungen');
    if ($rel === '/einstellungen' && !$r['einstellen']) $k->verweigern();

    $g = static fn(string $n): string => is_string($_GET[$n] ?? null) ? $_GET[$n] : '';
    $meldung = '';
    foreach (['ok' => ['notice', 'status'], 'fehler' => ['error', 'alert']] as $f => [$klasse, $rolle]) if ($g($f) !== '' && hash_equals($zeichen($g($f)), $g('s'))) $meldung = '<p class="' . $klasse . '" role="' . $rolle . '">' . kal_h($g($f)) . '</p>';
    $tag = Zeit::tag($g('tag')) ?? Zeit::heute();
    $inhalt = $rel === '/' ? Ansicht::rueck($k, $tag) . $meldung . (ctype_digit($g('neu')) && strlen($g('neu')) < 12 ? Ansicht::neu((int)$g('neu'), $g('art')) : '') . Ansicht::tag($k, $tag) : $meldung . Ansicht::einstellungen($k, $g('art'));
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Kalender', Ansicht::kopfzeile($rel) . $inhalt, ['kopf' => Ansicht::kopf(), 'roh' => true]);
} catch (Throwable $e) {
    error_log('kalender: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Text: er könnte Angaben enthalten
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); }
    echo "Gerade nicht möglich. Bitte noch einmal versuchen.\n";
}
