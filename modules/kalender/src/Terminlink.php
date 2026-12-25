<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminlink „Patient wählt selbst“ (Tabelle terminlinks). Der Code steht nie in der Datenbank, nur sein Prüfwert; Handynummer und Anlass nur verschlüsselt. Alle Aufrufe sitzen schon; solange es
 * keine Links gibt, tut keiner etwas.
 */
final class Terminlink {
    /** So viele Tage gilt ein Link. */
    public const TAGE = 14;

    /** In der Schreibsperre von Online::schritt, bevor das Angebot gerechnet wird: abgelaufene beenden, neue in die nächste Fassung nehmen, bestätigte freigeben. @param array<string,mixed>|null $ist Online::ist() */
    public static function schritt(\PraxisherzModul $k, ?array $ist): void { }

    /** Nach der Schreibsperre: bestätigte Links per SMS verschicken, erst beansprucht, dann abgelegt; Stand der SMS nachlesen. */
    public static function versenden(\PraxisherzModul $k): void { }

    /** Wer über den Link bucht, tippt nichts ein: Patient, Angaben und Anlässe stehen hier. @param array<string,mixed> $link Zeile aus terminlinks @return array{0:array<string,string>, 1:array<string,mixed>, 2:list<int>} wie Angaben::online() */
    public static function angaben(\PraxisherzModul $k, array $link): array { throw new \RuntimeException('Terminlink fehlt.'); }

    /** Dieser Patient hat gerade einen Termin derselben Art bekommen (in der Schreibsperre von Termine::anlegen, auch nach einer Buchung über den Link selbst): Ein offener Link gilt nicht mehr. */
    public static function ueberholt(int $person, string $art): void { }

    /** Was das Telefon am Anliegen anbieten darf, null = nichts. @return array<string,mixed>|null */
    public static function angebot(\PraxisherzModul $k, array $patient): ?array { return null; }

    /** Schritt „link“ von POST /kalender/anliegen. @param array<string,mixed> $in @return array<string,mixed> */
    public static function ausAnliegen(\PraxisherzModul $k, array $in, string $login, string $wer): array { throw new \InvalidArgumentException('Unbekannter Schritt.'); }

    /** Schritt „link-zurueck“ von POST /kalender/anliegen. @param array<string,mixed> $in @return array<string,mixed> */
    public static function anliegenZurueck(\PraxisherzModul $k, array $in, string $login, string $wer): array { throw new \InvalidArgumentException('Unbekannter Schritt.'); }

    /** „Rückgängig“ nach „Link schicken“ (rueck.link). @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, int $id, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Für den Prüfwert der Tagesliste: ändert sich mit jedem Link, der etwas zu zeigen hat. */
    public static function pruefwert(): string { return ''; }

    /** Zeilen für Seitenleiste und Startseite, nie mit Patient. @return list<array<string,mixed>> */
    public static function hinweise(\PraxisherzModul $k, string $base): array { return []; }

    /** Alte Links löschen (stündliche Pflege, in der Schreibsperre). */
    public static function loeschen(): void { }
}
