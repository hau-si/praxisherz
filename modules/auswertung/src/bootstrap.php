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
// Tests und Vorschau: woher die nicht mitgelieferten Pakete kommen (Pakete::$bestand)
$bestand = PHP_SAPI !== 'fpm-fcgi' ? (string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND') : '';
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $bestand) && !str_contains($bestand, '..')) PraxisherzAuswertung\Pakete::$bestand = $bestand;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function aw_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/auswertung';
}
/** Zugang zu T2med für den Aufruf über FHIR (Fenster „Offene Ziffern“): nur der Patient zum übergebenen Kontext, sonst nichts. */
function aw_fhir(PraxisherzModul $k): PraxisherzFhir {
    if (($GLOBALS['aw_test_fhir'] ?? null) instanceof PraxisherzFhir) return $GLOBALS['aw_test_fhir'];
    $v = $k->verbindung('t2med') ?? []; $pem = trim((string)($v['ca_pem'] ?? '')); $ca = '';
    if ($pem !== '') {
        $ca = PraxisherzAuswertung\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== $pem . "\n") { file_put_contents($ca, $pem . "\n"); chmod($ca, 0600); }
    }
    return new PraxisherzFhir($v, $ca);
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
