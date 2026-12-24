<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Was Erinnerung, Verschieben und Zähler auf den Seiten zeigen. Eingehängt sind alle Stellen schon; '' = dort steht nichts, null = den Bereich gibt es nicht.
 */
final class ErinnerungAnsicht extends Ansicht {
    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Abschnitt „Terminerinnerung“ oben in „Erinnerung und SMS“ (EinstAnsicht) */
    public static function fold(\PraxisherzModul $k): string { return ''; }
    /** Zustand rechts an „Erinnerung und SMS“, z. B. „An, 1 Tag vorher ab 10 Uhr“; '' = nennt den Link zum Absagen */
    public static function wert(): string { return ''; }
    /** Bereich „Verpasste Termine“ (#zaehler). @return array{0:string, 1:string}|null Inhalt, Zustand („Aus“) */
    public static function verpasst(\PraxisherzModul $k): ?array { return null; }
    /** „Wenn Patienten absagen oder verschieben“: fertiges Formular dieser Terminart (EinstOnline beim Akuttermin, sonst ZeitenAnsicht) */
    public static function aendern(array $a): string { return ''; }
    /** Zustand rechts an dieser Zeile, z. B. „bis 60 Minuten vorher“ */
    public static function aendernWert(array $a): string { return ''; }
    /** Felder „Vorbereitung“ in „Name, Dauer und Hinweise“; gespeichert mit art-speichern (Verschieben::speichern) */
    public static function vorbereitung(array $a): string { return ''; }
}
