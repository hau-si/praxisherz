<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Klassen der Modulhilfe der Basis (\PraxisherzModul, \PraxisherzDatei …) laden, falls noch nicht geschehen: PHP sucht die Klasse, bevor es Argumente auswertet.
    if (str_starts_with($class, 'Praxisherz') && !str_contains($class, '\\')) {
        if (class_exists('PraxisherzModul', false)) return;
        foreach ([(string)getenv('PRAXISHERZ_SUITE_HILFE'), '/opt/praxisherz/core/current/php/modul/Praxisherz.php', dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'] as $helfer) {
            if ($helfer !== '' && @is_file($helfer)) { require_once $helfer; return; }
        }
        return;
    }
    if (str_starts_with($class, 'PraxisherzAuswertung\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzAuswertung\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzAuswertung\Speicher::$data = $daten;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function aw_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/auswertung';
}
function aw_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function aw_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (($GLOBALS['aw_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['aw_test_modul'];   // Tests und Vorschau
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('auswertung');
    }
    return $k;
}
