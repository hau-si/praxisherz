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
    if (str_starts_with($class, 'PraxisherzFragebogen\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzFragebogen\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzFragebogen\Speicher::$data = $daten;
// Austauschordner mit der Signatur (Pad); nur Hintergrunddienste und Tests setzen ihn, sonst gilt der feste Pfad.
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_SIGNATUR');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Pad::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_HOMEPAGE');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Bewertung::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_PERSONAL');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Lehranmeldung::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_TELEFON');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Kurzbogen::$austausch = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_KALENDER');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Kurzbogen::$kalender = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_QM');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Bewertung::$austauschQm = $austausch;
$austausch = (string)getenv('PRAXISHERZ_AUSTAUSCH_AUSWERTUNG');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $austausch) && !str_contains($austausch, '..')) PraxisherzFragebogen\Vorsorge::$austausch = $austausch;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben). */
function fb_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/fragebogen';
}
function fb_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function fb_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        // Tests setzen ein eigenes Modulobjekt (Schlüsselordner im Testverzeichnis).
        if (($GLOBALS['fb_test_modul'] ?? null) instanceof PraxisherzModul) return $k = $GLOBALS['fb_test_modul'];
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz-Basis nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('fragebogen');
    }
    return $k;
}

function fb_fhir(): PraxisherzFragebogen\Fhir {
    $verbindung = fb_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = PraxisherzFragebogen\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new PraxisherzFragebogen\Fhir($verbindung, $ca);
}

function fb_deepl(): PraxisherzFragebogen\Deepl { return new PraxisherzFragebogen\Deepl(fb_modul()->verbindung('uebersetzung') ?? []); }
function fb_lokal(): PraxisherzFragebogen\Lokal { return new PraxisherzFragebogen\Lokal(fb_modul()->verbindung('uebersetzung_lokal') ?? []); }
