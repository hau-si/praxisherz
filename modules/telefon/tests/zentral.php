<?php
declare(strict_types=1);
// Tests des Telefons: Patientenverzeichnis der Basis in einem Testordner beschreiben (wie die Basis), danach liest das Telefon es nur.
// Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';

/** Führt $f mit der Klasse der Basis aus (schreibend) und stellt das Telefon danach wieder auf „nur lesen“ in $ordner. */
function zentral(string $ordner, callable $f): mixed {
    $v = Praxisherz\Core\Verzeichnis::class;
    $v::$ordner = $ordner;
    $v::$nurLesen = false;
    $v::zuruecksetzen();
    try { return $f($v); }
    finally {
        $v::zuruecksetzen();
        PraxisherzPatienten::$ordner = $ordner;
        putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ordner");      // auch für Unterprozesse (Seiten, Hilfsprogramme)
        PraxisherzPatienten::verzeichnis();
    }
}
