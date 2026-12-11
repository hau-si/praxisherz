<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'KienzlePersonal\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('KienzlePersonal\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

// Arbeitszeiten gelten in der Zeit der Praxis (php-fpm setzt das ohnehin; Dienste und Tests auf der Kommandozeile nicht).
date_default_timezone_set('Europe/Berlin');
// Nur für Tests: fester Augenblick statt der Uhr.
if (PHP_SAPI === 'cli' && preg_match('/^[0-9]{9,11}$/D', (string)getenv('KIENZLE_PERSONAL_JETZT'))) KienzlePersonal\Zeiten::$jetzt = (int)getenv('KIENZLE_PERSONAL_JETZT');

// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Aufgaben an anderer Stelle.
$austausch = (string)getenv('KIENZLE_PERSONAL_AUSTAUSCH');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) KienzlePersonal\Dienst::$austausch = $austausch;

$daten = (string)getenv('KIENZLE_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) KienzlePersonal\Speicher::$data = $daten;

/** Webpfad des Moduls (von der Basis in KIENZLE_PFAD übergeben). */
function pe_basis(): string {
    $p = (string)($_SERVER['KIENZLE_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/personal';
}
function pe_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function pe_modul(): KienzleModul {
    static $k;
    if (!$k) {
        // Tests und Vorschau setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['pe_test_modul'] ?? null) instanceof KienzleModul) return $k = $GLOBALS['pe_test_modul'];
        if (!class_exists('KienzleModul', false)) {
            $helfer = (string)(getenv('KIENZLE_SUITE_HILFE') ?: '/opt/kienzle/core/current/php/modul/Kienzle.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        // Nur für Tests: Ordner mit dem Modulschlüssel (sonst /etc/kienzle/schluessel).
        $schluessel = (string)getenv('KIENZLE_PERSONAL_SCHLUESSEL');
        $k = $schluessel !== '' && PHP_SAPI === 'cli' ? new KienzleModul('personal', [], '/etc/kienzle/verbindungen/module', $schluessel) : new KienzleModul('personal');
    }
    return $k;
}
