<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Eine Ja/Nein-Frage vor der Online-Buchung (terminarten.frage, frage_richtig, frage_hinweis). Die Antwort bleibt im Browser des Patienten. */
final class Frage {
    /** Frage für die Homepage, [] = keine. @param array<string,mixed> $a Terminart @return array<string,string> */
    public static function fuerHomepage(array $a): array { return []; }
}
