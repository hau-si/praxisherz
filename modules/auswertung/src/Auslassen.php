<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wer laut Patientenverzeichnis „nicht mehr bei uns“ ist (von Hand oder über einen Pin aus T2med, Praxis → Verzeichnis), fehlt bei allem, was noch zu tun wäre: mögliche Leistungen, Chroniker,
 * HZV-Kandidaten, Suche und Listen. Das entscheidet nur diese Klasse. Schon erbrachte Leistungen (vergessen, gestrichen, Diagnose fehlt) bleiben, ebenso alle Summen.
 */
final class Auslassen {
    /** Umschalter „auch Ausgelassene“ auf dieser Seite */
    public static bool $auch = false;
    /** @var ?array<string,string> */
    private static ?array $weg = null;

    /** @return array<string,string> Patientennummer → hand | pin | beide */
    public static function alle(): array { return self::$weg ??= Personen::nichtMehrDa(); }
    public static function zuruecksetzen(): void { self::$weg = null; self::$auch = false; }
    public static function ist(string $nr): bool { return isset(self::alle()[$nr]); }

    /** Fragt $h nach etwas, das noch nicht geschehen ist, und der Patient ist nicht mehr da? */
    public static function frage(string $nr, array $h): bool { return in_array($h['art'], Patienten::IMMER, true) && self::ist($nr); }
    /** Offene Fragen eines Patienten teilen. @param list<array<string,mixed>> $offen @return array{0:list<array<string,mixed>>, 1:list<array<string,mixed>>} zu zeigen, ausgelassen */
    public static function fragen(string $nr, array $offen): array {
        if (!self::ist($nr)) return [$offen, []];
        $raus = static fn(array $h): bool => self::frage($nr, $h);
        return [array_values(array_filter($offen, static fn(array $h): bool => !$raus($h))), array_values(array_filter($offen, $raus))];
    }
    /** Fertige Liste einer Seite: ohne Ausgelassene bzw. mit dem Umschalter alle, dann mit „weg“ gekennzeichnet. @param list<array<string,mixed>> $l jede Zeile mit „nr“ @return array{0:list<array<string,mixed>>, 1:int} Liste, Zahl der Ausgelassenen */
    public static function liste(array $l): array {
        $n = 0; $aus = [];
        foreach ($l as $x) if (!self::ist((string)$x['nr'])) $aus[] = $x; else { $n++; if (self::$auch) $aus[] = $x + ['weg' => true]; }
        return [$aus, $n];
    }
    /** Satz unter der Zahl; $adresse = dieselbe Seite mit bzw. ohne Ausgelassene (fertig maskiert) */
    public static function satz(int $n, string $adresse): string {
        if ($n === 0) return '';
        $wer = $n === 1 ? 'Ein Patient, der nicht mehr bei Ihnen ist' : Zahl::tausend($n) . ' Patienten, die nicht mehr bei Ihnen sind';
        return '<p class="muted aw-weg">' . (self::$auch ? 'Dabei: ' . $wer . '. <a href="' . $adresse . '">Auslassen</a>' : $wer . ' (Kennzeichen im Verzeichnis oder Pin in T2med), ausgelassen. <a href="' . $adresse . '">Ansehen</a>') . '</p>';
    }
}
