<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Gemeinsamer T2med-Zugriff der Basis (\KienzleFhir, core_api 4) steht in der Modulhilfe; laden, falls noch nicht geschehen.
    if ($class === 'KienzleFhir') {
        foreach ([(string)getenv('KIENZLE_SUITE_HILFE'), '/opt/kienzle/core/current/php/modul/Kienzle.php', dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php'] as $helfer) {
            if ($helfer !== '' && @is_file($helfer)) { require_once $helfer; return; }
        }
        return;
    }
    if (str_starts_with($class, 'KienzleFragebogen\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('KienzleFragebogen\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('KIENZLE_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) KienzleFragebogen\Speicher::$data = $daten;
// Austauschordner mit der Signatur (Pad); nur Hintergrunddienste und Tests setzen ihn, sonst gilt der feste Pfad.
$austausch = (string)getenv('KIENZLE_AUSTAUSCH_SIGNATUR');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) KienzleFragebogen\Pad::$austausch = $austausch;
$austausch = (string)getenv('KIENZLE_AUSTAUSCH_HOMEPAGE');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) KienzleFragebogen\Bewertung::$austausch = $austausch;
$austausch = (string)getenv('KIENZLE_AUSTAUSCH_QM');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) KienzleFragebogen\Bewertung::$austauschQm = $austausch;

/** Webpfad des Moduls (von der Basis in KIENZLE_PFAD übergeben). */
function fb_basis(): string {
    $p = (string)($_SERVER['KIENZLE_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/fragebogen';
}
function fb_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function fb_modul(): KienzleModul {
    static $k;
    if (!$k) {
        // Tests setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['fb_test_modul'] ?? null) instanceof KienzleModul) return $k = $GLOBALS['fb_test_modul'];
        if (!class_exists('KienzleModul', false)) {
            $helfer = (string)(getenv('KIENZLE_SUITE_HILFE') ?: '/opt/kienzle/core/current/php/modul/Kienzle.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new KienzleModul('fragebogen');
    }
    return $k;
}

function fb_fhir(): KienzleFragebogen\Fhir {
    $verbindung = fb_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = KienzleFragebogen\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new KienzleFragebogen\Fhir($verbindung, $ca);
}

function fb_deepl(): KienzleFragebogen\Deepl { return new KienzleFragebogen\Deepl(fb_modul()->verbindung('uebersetzung') ?? []); }
function fb_lokal(): KienzleFragebogen\Lokal { return new KienzleFragebogen\Lokal(fb_modul()->verbindung('uebersetzung_lokal') ?? []); }
