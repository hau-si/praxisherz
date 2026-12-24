<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Terminerinnerung: wann, an wen und mit welchem Text. Noch ohne Wirkung; eingehängt in Pflege, Hinweise und Tagesliste. */
final class Erinnerung {
    /** Schalter „Patienten automatisch an Termine erinnern“; Vorgabe aus */
    public static function an(): bool { return false; }
    /** Einmal in der Stunde (Pflege): Stand der verschickten Erinnerungen nachtragen */
    public static function abgleichen(\PraxisherzModul $k): void {}
    /** Ändert sich, wenn die Tagesliste neu geladen werden soll; '' = nichts */
    public static function pruefwert(): string { return ''; }
    /** Zeilen für Seitenleiste und Startseite der Basis, nie mit Patient (Recht „kalender“). @return list<array<string,mixed>> wie Hinweise::liste */
    public static function hinweise(\PraxisherzModul $k, string $base): array { return []; }
    /** Stündliche Pflege, in derselben Schreibsperre wie das Löschen alter Termine; deren Erinnerungen löscht Pflege selbst */
    public static function loeschen(): void {}
}
