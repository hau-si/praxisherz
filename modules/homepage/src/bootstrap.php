<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'PraxisherzHomepage\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzHomepage\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzHomepage\Speicher::$data = $daten;

// Nur Tests und Vorschau: gemeinsamer Ordner mit dem Modul Kalender (im Betrieb legt die Basis ihn an, [[exchange]] in module.toml).
$kalender = (string)getenv('PRAXISHERZ_HOMEPAGE_KALENDER');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $kalender) && !str_contains($kalender, '..')) PraxisherzHomepage\Termine::$austausch = $kalender;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function hp_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/homepage';
}
function hp_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function hp_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        // Tests setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['hp_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['hp_test_modul'];
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('homepage');
    }
    return $k;
}
