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
    if (str_starts_with($class, 'PraxisherzSono\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzSono\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
// Tests und Vorschau: gemeinsamer Ordner mit der Kasse (Leistungsliste)
if ((string)getenv('PRAXISHERZ_SONO_KASSE') !== '') PraxisherzSono\Weiter::$austausch = (string)getenv('PRAXISHERZ_SONO_KASSE');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzSono\Speicher::$data = $daten;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function sono_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/sono';
}
function sono_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function sono_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        // Tests setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['sono_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['sono_test_modul'];
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('sono');
    }
    return $k;
}

function sono_fhir(): PraxisherzSono\Fhir {
    if (($GLOBALS['sono_test_fhir'] ?? null) instanceof PraxisherzSono\Fhir) return $GLOBALS['sono_test_fhir'];
    $verbindung = sono_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = PraxisherzSono\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new PraxisherzSono\Fhir($verbindung, $ca);
}
