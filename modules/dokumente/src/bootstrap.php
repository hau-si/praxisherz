<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Gemeinsamer T2med-Zugriff der Basis (\KienzleFhir, core_api 4) steht in der Modulhilfe; laden, falls noch nicht geschehen.
    if ($class === 'KienzleFhir') { dk_modul(); return; }
    if (str_starts_with($class, 'KienzleDokumente\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('KienzleDokumente\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$pfad = static fn(string $name): string => preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', (string)getenv($name)) && !str_contains((string)getenv($name), '..') ? (string)getenv($name) : '';
if ($pfad('KIENZLE_DATEN') !== '') KienzleDokumente\Speicher::$data = $pfad('KIENZLE_DATEN');
// Nur für Tests und die Vorschau: Austauschordner mit Fax und Telefon an anderer Stelle.
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('KIENZLE_DOKUMENTE_FAX') !== '') KienzleDokumente\Verarbeitung::$fax = $pfad('KIENZLE_DOKUMENTE_FAX');
if (PHP_SAPI !== 'fpm-fcgi' && $pfad('KIENZLE_DOKUMENTE_TELEFON') !== '') KienzleDokumente\Ki::$telefon = $pfad('KIENZLE_DOKUMENTE_TELEFON');

/** Webpfad des Moduls (von der Basis in KIENZLE_PFAD übergeben). */
function dk_basis(): string {
    $p = (string)($_SERVER['KIENZLE_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/dokumente';
}
function dk_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function dk_modul(): KienzleModul {
    static $k;
    if (isset($GLOBALS['dk_test_modul'])) return $GLOBALS['dk_test_modul'];
    if (!$k) {
        if (!class_exists('KienzleModul', false)) {
            $helfer = (string)(getenv('KIENZLE_SUITE_HILFE') ?: '/opt/kienzle/core/current/php/modul/Kienzle.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new KienzleModul('dokumente');
    }
    return $k;
}

/** T2med-Zugriff mit der Verbindung der Basis (Adresse, API-Schlüssel, festes Zertifikat). */
function dk_fhir(): KienzleDokumente\Fhir {
    if (($GLOBALS['dk_test_fhir'] ?? null) instanceof KienzleDokumente\Fhir) return $GLOBALS['dk_test_fhir'];
    $verbindung = dk_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = KienzleDokumente\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new KienzleDokumente\Fhir($verbindung, $ca);
}
