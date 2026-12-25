<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Arzt fällt aus“: Eine Person oder die ganze Praxis ist eine Zeit lang nicht da, ihre Termine sind abgesagt, und für neue Termine ist diese Zeit gesperrt. Alle Aufrufe sitzen schon; solange kein
 * Ausfall eingetragen ist, ändert keiner etwas.
 */
final class Ausfall {
    /**
     * Wer ist von … bis (Zeitpunkte) für neue Termine gesperrt? Nummern der Personen (ressourcen.id), 0 = ganze Praxis, [] = niemand. Einzige Stelle, an der Ausfälle freie Zeiten wegnehmen; alle
     * fragen sie über sperrt() und da(). Frei::tag ruft das je Zeit: Die laufenden Ausfälle deshalb nur einmal laden. @return list<int>
     */
    public static function trifft(int $beginn, int $ende): array { return []; }

    /** Gibt es in dieser Zeit wegen eines Ausfalls nichts Neues? $personen = wer sonst dafür da wäre, [] = es braucht niemanden Bestimmten. @param list<int> $personen */
    public static function sperrt(int $beginn, int $ende, array $personen): bool {
        $weg = self::trifft($beginn, $ende);
        return in_array(0, $weg, true) || ($personen && $weg && !array_diff($personen, $weg));
    }

    /** Wer von diesen Personen ist in der Zeit nicht ausgefallen? @param list<int> $personen @return list<int> */
    public static function da(int $beginn, int $ende, array $personen): array { return ($weg = self::trifft($beginn, $ende)) ? array_values(array_diff($personen, $weg)) : $personen; }

    /** Ausfälle an einem Tag, für Tagesliste und Druck (Tagesplan::tag, Feld ausfall). @return list<array{von:int, bis:int, person:int}> person 0 = ganze Praxis */
    public static function amTag(string $tag): array { return []; }

    /** Geht dieser Tag wegen eines Ausfalls davor schon jetzt online, statt erst zur eingestellten Zeit? Anteil, Luft und Höchstzahl gelten weiter. */
    public static function freigegeben(string $tag): bool { return false; }

    /** Für den Prüfwert der Tagesliste: ändert sich mit jedem Ausfall und jedem Schritt der Telefonliste. */
    public static function stand(): string { return ''; }

    /** Neuer Termin, gleich von wem vergeben oder gebucht (in der Schreibsperre von Termine::anlegen; auch beim Verlegen, dann steht termine.ersetzt): Wer abgesagt wurde und jetzt wieder einen hat, muss nicht mehr angerufen werden. */
    public static function neuerTermin(int $person, string $art, int $id): void { }

    /** Abgesagter Termin zurückgeholt (in der Schreibsperre): Er bleibt trotz des Ausfalls stehen. */
    public static function behalten(int $id): void { }

    /** Termine in der Zeit eines Ausfalls, über die schon entschieden ist („Behalten“): Sie stehen nicht noch einmal unter „Termine klären“. @return list<int> */
    public static function geklaert(): array { return []; }

    /** Termine, um die sich schon jemand über die Telefonliste kümmert: Sie stehen nicht noch einmal unter „Bitte klären“. @return list<int> */
    public static function inListe(): array { return []; }

    /** Wurde dieser Termin wegen eines Ausfalls abgesagt? Dann öffnet sich sein Anliegen im Telefon nicht wieder (Feld still der Standdatei). */
    public static function still(int $termin): bool { return false; }

    /** Zeilen für Seitenleiste und Startseite, nie mit Patient. @return list<array<string,mixed>> */
    public static function hinweise(\PraxisherzModul $k, string $base): array { return []; }

    /** Alte Ausfälle löschen (stündliche Pflege, in der Schreibsperre, bevor Termine und Nachrichten gelöscht werden). @param string $termine SELECT der Termine, die gleich gelöscht werden @param list<mixed> $w */
    public static function loeschen(string $termine, array $w): void { }
}
