<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'PraxisherzPersonal\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzPersonal\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

// Arbeitszeiten gelten in der Zeit der Praxis (php-fpm setzt das ohnehin; Dienste und Tests auf der Kommandozeile nicht).
date_default_timezone_set('Europe/Berlin');
// Nur für Tests: fester Augenblick statt der Uhr.
if (PHP_SAPI === 'cli' && preg_match('/^[0-9]{9,11}$/D', (string)getenv('PRAXISHERZ_PERSONAL_JETZT'))) PraxisherzPersonal\Zeiten::$jetzt = (int)getenv('PRAXISHERZ_PERSONAL_JETZT');

// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Aufgaben an anderer Stelle.
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Dienst::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_FRAGEBOGEN');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Lehrpraxis::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_SIGNATUR');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Unterschrift::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_HOMEPAGE');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Bewerbungen::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_DOKUMENTE');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Urlaub::$austauschDokumente = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_TELEFON');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Urlaub::$austauschTelefon = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_QM');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Urlaub::$austauschQm = $austausch;
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Besetzungsplan::$ordner = $austausch;
// Nur für Tests und die Vorschau: Ordner für den Praxiskalender der Basis an anderer Stelle.
$austausch = (string)getenv('PRAXISHERZ_PERSONAL_KALENDER');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzPersonal\Kalender::$ordner = $austausch;

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzPersonal\Speicher::$data = $daten;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function pe_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/personal';
}
function pe_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function pe_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        // Tests und Vorschau setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['pe_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['pe_test_modul'];
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        // Nur für Tests: Ordner mit dem Modulschlüssel (sonst /etc/praxisherz/schluessel).
        $schluessel = (string)getenv('PRAXISHERZ_PERSONAL_SCHLUESSEL');
        $k = $schluessel !== '' && PHP_SAPI === 'cli' ? new PraxisherzModul('personal', [], '/etc/praxisherz/verbindungen/module', $schluessel) : new PraxisherzModul('personal');
    }
    return $k;
}
