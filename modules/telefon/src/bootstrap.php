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
    if (str_starts_with($class, 'PraxisherzTelefon\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzTelefon\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzTelefon\Anlage::$data = $daten;
// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Aufgaben an anderer Stelle.
// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Dokumente an anderer Stelle (wie tf_fax_bereit).
$dok = (string)getenv('PRAXISHERZ_AUSTAUSCH');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $dok) && !str_contains($dok, '..')) PraxisherzTelefon\Vorgaenge::$austauschDokumente = $dok;
$sms = (string)getenv('PRAXISHERZ_TELEFON_SMS');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $sms) && !str_contains($sms, '..')) PraxisherzTelefon\Vorgaenge::$eingangSms = $sms;
$tasks = (string)getenv('PRAXISHERZ_TELEFON_TASKS');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $tasks) && !str_contains($tasks, '..')) PraxisherzTelefon\Wiedervorlage::$austausch = $tasks;
// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Personal (heute Abwesende) an anderer Stelle.
$personal = (string)getenv('PRAXISHERZ_TELEFON_PERSONAL');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $personal) && !str_contains($personal, '..')) PraxisherzTelefon\Rueckfragen::$austausch = $personal;
// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Fragebogen (Kurzfragebögen) an anderer Stelle.
$kurz = (string)getenv('PRAXISHERZ_TELEFON_FRAGEBOGEN');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $kurz) && !str_contains($kurz, '..')) PraxisherzTelefon\Kurzbogen::$austausch = $kurz;
// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Kalender (Termin am Anliegen) an anderer Stelle.
$termin = (string)getenv('PRAXISHERZ_TELEFON_KALENDER');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $termin) && !str_contains($termin, '..')) PraxisherzTelefon\Kalendertermin::$austausch = $termin;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function tf_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/telefon';
}
function tf_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tf_modul(): PraxisherzModul {
    static $k;
    // Tests legen ein Objekt mit eigenem Schlüsselordner an (tests/seiten.php); im Betrieb gibt es das nicht.
    if (($GLOBALS['tf_test_modul'] ?? null) instanceof PraxisherzModul) return $GLOBALS['tf_test_modul'];
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('telefon');
    }
    return $k;
}

/** Ist der Austauschordner mit dem Modul dokumente da (beide Module installiert)? */
function tf_fax_bereit(): bool { return is_dir((string)(getenv('PRAXISHERZ_AUSTAUSCH') ?: '/var/spool/praxisherz/austausch/dokumente_telefon')); }
