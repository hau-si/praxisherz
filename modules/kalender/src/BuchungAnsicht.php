<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was die übrigen Buchungswege (Anruftermin, Terminlink, mehrere Termine) auf den Seiten zeigen. Eingehängt sind die Stellen schon; '' = dort steht nichts. */
final class BuchungAnsicht extends Ansicht {
    /** Haken „Die Praxis ruft den Patienten an“ in „Name, Dauer und Hinweise“ */
    public static function anruf(array $a): string { return ''; }
    /** Unter den Zeiten von „Termin vergeben“ und „Verlegen“ ($ohne = Termin, der verlegt wird, sonst 0): „Patient wählt selbst“, „Zweiter Termin danach“ */
    public static function unterZeiten(\PraxisherzModul $k, string $art, int $ohne): string { return ''; }
}
