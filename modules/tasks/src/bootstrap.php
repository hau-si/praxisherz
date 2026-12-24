<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'PraxisherzTasks\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzTasks\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

// Nur für Tests und die Vorschau: Austauschordner mit dem Modul Personal an anderer Stelle.
$austausch = (string)getenv('PRAXISHERZ_TASKS_AUSTAUSCH');
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzTasks\Dienstplan::$austausch = $austausch;
$wurzel = (string)getenv('PRAXISHERZ_TASKS_WURZEL');   // nur Tests und Vorschau: Ordner der Austauschordner mit Telefon, Dokumente und QM
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $wurzel) && !str_contains($wurzel, '..')) PraxisherzTasks\AndereModule::$wurzel = $wurzel;
$besuche = (string)getenv('PRAXISHERZ_TASKS_HAUSBESUCHE');   // nur Tests und Vorschau: Zahl der Aufgaben nach Hausbesuchen aus der Basis
if (PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $besuche) && !str_contains($besuche, '..')) PraxisherzTasks\AndereModule::$hausbesuche = $besuche;

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzTasks\Speicher::$data = $daten;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function tk_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/tasks';
}
function tk_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tk_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        // Nur Tests und Vorschau: Angaben der Basis (Verbindungen, z. B. Schließtage) aus einem anderen Ordner
        $ordner = (string)getenv('PRAXISHERZ_TASKS_VERBINDUNGEN');
        $k = PHP_SAPI !== 'fpm-fcgi' && preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $ordner) && !str_contains($ordner, '..') ? new PraxisherzModul('tasks', [], $ordner) : new PraxisherzModul('tasks');
    }
    return $k;
}
