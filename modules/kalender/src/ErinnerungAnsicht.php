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

    // ---- Tagesliste (TagAnsicht) ------------------------------------------------------------------------------------

    /** Graue Zeile am offenen Termin: „wird am Mo 04.01. erinnert“ oder warum nicht */
    public static function zeile(array $t): string { return ''; }
    /** Einträge im Menü „…“ vor „Absagen“, zum Beispiel „Hat Erinnerungen zugestimmt“ und die Vorbereitung */
    public static function menue(array $t): string { return ''; }
    /** Haken im Formular „Absagen“ über dem Knopf; ausgewertet in ErinnerungAktionen::nachAbsagen */
    public static function absagen(array $t): string { return ''; }

    // ---- Termin vergeben (VergebenAnsicht) --------------------------------------------------------------------------

    /** Unter der SMS: Haken „Darf an Termine erinnert werden“ (Felder mit form="kal-form"); ausgewertet in ErinnerungAktionen::nachVergeben */
    public static function haken(\PraxisherzModul $k, array $art): string { return ''; }
    /** Über dem Knopf „Termin vergeben“ oder „Termin verlegen“: „Bitte sagen: …“ */
    public static function sagen(array $art): string { return ''; }
    /** Zusätzliche Felder der Antwort auf die Wahl des Patienten (POST /patient, im Browser Ereignis kal:patient). $termin = 0 beim Vergeben. @return array<string,mixed> */
    public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array { return []; }
}
