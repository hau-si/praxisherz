<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was die übrigen Buchungswege (Anruftermin, Terminlink, mehrere Termine) auf den Seiten zeigen. Eingehängt sind die Stellen schon; '' = dort steht nichts. */
final class BuchungAnsicht extends Ansicht {
    /** Haken „Die Praxis ruft den Patienten an“ in „Name, Dauer und Hinweise“ */
    public static function anruf(array $a): string { return ''; }
}
