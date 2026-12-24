<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Verpasste und kurzfristig abgesagte Termine zählen. Noch ohne Wirkung; solange der Schalter aus ist, tut kein Aufruf etwas. */
final class Zaehler {
    /** Schalter „Verpasste und kurzfristig abgesagte Termine zählen“; Vorgabe aus */
    public static function an(): bool { return false; }
    /** Graue Zeile am offenen Termin; mit data-kal-p, damit „Namen ausblenden“ sie mit ausblendet */
    public static function zeile(\PraxisherzModul $k, array $patient): string { return ''; }
    /** Stündliche Pflege, vor dem Löschen von Personen ohne Termin */
    public static function loeschen(): void {}
    /** Löschfristen für „Einrichtung → Übersichten“. @return list<array{was:string, nach:string, link:string}> */
    public static function fristen(): array { return []; }
}
