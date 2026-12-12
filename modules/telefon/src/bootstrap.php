<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Gemeinsamer T2med-Zugriff der Basis (\PraxisherzFhir, core_api 4) steht in der Modulhilfe; laden, falls noch nicht geschehen.
    if ($class === 'PraxisherzFhir') {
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

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function tf_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/telefon';
}
function tf_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tf_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz nicht gefunden.');
            require_once $helfer;
        }
        // Tests legen vorab ein Objekt mit eigenem Schlüsselordner an (tests/seiten.php); im Betrieb gibt es das nicht.
        $k = ($GLOBALS['tf_test_modul'] ?? null) instanceof PraxisherzModul ? $GLOBALS['tf_test_modul'] : new PraxisherzModul('telefon');
    }
    return $k;
}

/** Ist der Austauschordner mit dem Modul dokumente da (beide Module installiert)? */
function tf_fax_bereit(): bool { return is_dir((string)(getenv('PRAXISHERZ_AUSTAUSCH') ?: '/var/spool/praxisherz/austausch/dokumente_telefon')); }
