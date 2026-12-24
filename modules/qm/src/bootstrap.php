<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'PraxisherzQm\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzQm\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzQm\Speicher::$data = $daten;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzQm\Befragung::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_QM_TASKS');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzQm\AufgabenModul::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_DOKUMENTE');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzQm\KuehlEingang::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_QM_PERSONAL');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzQm\Besprechung::$austausch = $austausch;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function qm_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/qm';
}
function qm_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function qm_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('qm');
    }
    return $k;
}
