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
    if (str_starts_with($class, 'PraxisherzSignatur\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzSignatur\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzSignatur\Speicher::$data = $daten;
$a = (string)getenv('PRAXISHERZ_SIGNATUR_AUSTAUSCH_PERSONAL');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $a) && !str_contains($a, '..')) PraxisherzSignatur\Personalauftrag::$austausch = $a;
$a = (string)getenv('PRAXISHERZ_SIGNATUR_AUSTAUSCH_FRAGEBOGEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $a) && !str_contains($a, '..')) PraxisherzSignatur\Datenschutz::$austausch = $a;

/** Webpfad des Moduls (von der Basis in PRAXISHERZ_PFAD übergeben), für Links zwischen den Unterseiten. */
function sg_basis(): string {
    $p = (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '');
    return preg_match('#^/[a-z0-9-]{1,31}$#D', $p) ? $p : '/signatur';
}
function sg_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function sg_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            $helfer = (string)(getenv('PRAXISHERZ_SUITE_HILFE') ?: '/opt/praxisherz/core/current/php/modul/Praxisherz.php');
            if (!is_file($helfer)) throw new RuntimeException('Praxisherz nicht gefunden.');
            require_once $helfer;
        }
        $k = new PraxisherzModul('signatur');
    }
    return $k;
}

/** T2med-Zugang aus der Verbindung „t2med“ der Basis (Web und Hintergrundlauf). */
function sg_fhir(): PraxisherzSignatur\Fhir {
    $verbindung = sg_modul()->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($verbindung['ca_pem'] ?? '')) !== '') {
        $ca = PraxisherzSignatur\Speicher::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$verbindung['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$verbindung['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new PraxisherzSignatur\Fhir($verbindung, $ca);
}

/** Übersetzung (DeepL) aus der Verbindung „uebersetzung“ der Basis. */
function sg_uebersetzung(): PraxisherzSignatur\Uebersetzung {
    return new PraxisherzSignatur\Uebersetzung(sg_modul()->verbindung('uebersetzung') ?? []);
}

/** Pfad eines anderen Moduls aus dem Menü der Basis (z. B. „/kasse/“), null, wenn es fehlt oder der Benutzer es nicht sehen darf. */
function sg_modulPfad(string $id): ?string {
    foreach (sg_modul()->menue()['ids'] as $href => $mid) if ($mid === $id) return $href;
    return null;
}
