<?php
declare(strict_types=1);
// DATEV-Datei (ZIP mit Buchungsstapel und Belegen) eines Stapels herunterladen. Admins und Recht „Excel-Export der Vorgänge“ (export).
use PraxisherzKasse\{Problem, Suite};

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') throw new Problem('GET erforderlich.', 405);
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($site !== '' && $site !== 'same-origin' && $site !== 'none') throw new Problem('Unzulässiger Ursprung.', 403);
    if (!Suite::isAdmin() && !Suite::can('export')) throw new Problem('Für die DATEV-Datei fehlt das Recht „Excel-Export der Vorgänge“. Bitte den Admin fragen.', 403);
    $id = (string)($_GET['stapel'] ?? '');
    if (!preg_match('/^[1-9]\d{0,8}$/D', $id)) throw new Problem('Ungültige Datei.', 422);
    $zip = ks_app()->buchhaltung()->zip((int)$id);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zip['name'] . '"');
    header('Content-Length: ' . strlen($zip['daten']));
    echo $zip['daten'];
} catch (Problem $e) {
    http_response_code($e->http); header('Content-Type: text/plain; charset=utf-8'); echo $e->getMessage(), "\n";
} catch (\Throwable $e) {
    error_log('praxisherz-kasse buchhaltung-datei: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); echo "Interner Fehler.\n";
}
