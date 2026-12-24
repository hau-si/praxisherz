<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Klassen der Modulhilfe der Basis (\PraxisherzFhir, \PraxisherzGdt …) laden, falls noch nicht geschehen (dk_modul lädt die Hilfe).
    if (str_starts_with($class, 'Praxisherz') && !str_contains($class, '\\') && $class !== 'PraxisherzModul') { dk_modul(); return; }
    if (str_starts_with($class, 'PraxisherzDokumente\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzDokumente\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$pfad = static fn(string $name): string => preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', (string)getenv($name)) && !str_contains((string)getenv($name), '..') ? (string)getenv($name) : '';
if ($pfad('PRAXISHERZ_DATEN') !== '') PraxisherzDokumente\Speicher::$data = $pfad('PRAXISHERZ_DATEN');
// Nur für Tests und die Vorschau: Austauschordner mit der Telefonanlage an anderer Stelle.
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('PRAXISHERZ_DOKUMENTE_TELEFON') !== '') PraxisherzDokumente\Faxen::$austausch = $pfad('PRAXISHERZ_DOKUMENTE_TELEFON');
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('PRAXISHERZ_DOKUMENTE_PERSONAL') !== '') PraxisherzDokumente\Vertretung::$austausch = $pfad('PRAXISHERZ_DOKUMENTE_PERSONAL');
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('PRAXISHERZ_DOKUMENTE_TASKS') !== '') PraxisherzDokumente\AufgabenModul::$austausch = $pfad('PRAXISHERZ_DOKUMENTE_TASKS');
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('PRAXISHERZ_DOKUMENTE_QM') !== '') PraxisherzDokumente\Messdaten::$austausch = $pfad('PRAXISHERZ_DOKUMENTE_QM');

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function dk_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/dokumente';
}
function dk_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function dk_modul(): PraxisherzModul {
    static $k;
    if (isset($GLOBALS['dk_test_modul'])) return $GLOBALS['dk_test_modul'];
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('dokumente');
    }
    return $k;
}

/** T2med-Zugriff mit der Verbindung der Basis (Adresse, API-Schlüssel, festes Zertifikat). */
function dk_fhir(): PraxisherzDokumente\Fhir {
    if (($GLOBALS['dk_test_fhir'] ?? null) instanceof PraxisherzDokumente\Fhir) return $GLOBALS['dk_test_fhir'];
    $verbindung = dk_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = PraxisherzDokumente\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new PraxisherzDokumente\Fhir($verbindung, $ca);
}
