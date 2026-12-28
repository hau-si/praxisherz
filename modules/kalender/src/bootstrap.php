<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Klassen der Modulhilfe der Basis (\PraxisherzModul, \PraxisherzFhir, \PraxisherzGdt …) laden, falls noch nicht geschehen.
    // Wichtig für statische Aufrufe wie PraxisherzGdt::istAufruf(modul(), …): PHP sucht die Klasse, bevor es die Argumente auswertet.
    if (str_starts_with($class, 'Praxisherz') && !str_contains($class, '\\')) {
        if (class_exists('PraxisherzModul', false)) return; // Hilfe schon geladen (dann fehlt die Klasse wirklich)
        foreach ([(string)getenv('PRAXISHERZ_SUITE_HILFE'), '/opt/praxisherz/core/current/php/modul/Praxisherz.php', dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'] as $helfer) {
            if ($helfer !== '' && @is_file($helfer)) { require_once $helfer; return; }
        }
        return;
    }
    if (str_starts_with($class, 'PraxisherzKalender\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzKalender\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzKalender\Speicher::$data = $daten;

// Nur Tests und Vorschau: gemeinsame Ordner mit den Modulen Telefon, Homepage, Personal, Fragebogen und Kasse
$telefon = (string)getenv('PRAXISHERZ_KALENDER_TELEFON');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $telefon) && !str_contains($telefon, '..')) PraxisherzKalender\Anliegen::$austausch = $telefon;

$homepage = (string)getenv('PRAXISHERZ_KALENDER_HOMEPAGE');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $homepage) && !str_contains($homepage, '..')) PraxisherzKalender\Online::$austausch = $homepage;

$personal = (string)getenv('PRAXISHERZ_KALENDER_PERSONAL');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $personal) && !str_contains($personal, '..')) PraxisherzKalender\Besetzung::$ordner = $personal;

$bogen = (string)getenv('PRAXISHERZ_KALENDER_FRAGEBOGEN');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $bogen) && !str_contains($bogen, '..')) PraxisherzKalender\Terminbogen::$austausch = $bogen;

$laborkasse = (string)getenv('PRAXISHERZ_KALENDER_KASSE');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $laborkasse) && !str_contains($laborkasse, '..')) PraxisherzKalender\Laborauftrag::$austausch = $laborkasse;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function kal_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/kalender';
}
function kal_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function kal_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        // Tests setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['kal_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['kal_test_modul'];
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('kalender');
    }
    return $k;
}

