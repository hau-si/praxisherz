<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Bis wann die Abrechnung eines Quartals abgegeben sein muss, und ob sie schon abgeschickt ist. Solange nicht, öffnet „Prüfen“ mit dem alten Quartal.
 * Der Tag kommt aus dem Paket der KV (Abschnitt „abgabe“) oder aus den Einstellungen; fällt er auf ein Wochenende, gilt der Montag danach.
 */
final class Abgabe {
    /** Ohne Angabe der KV: So lange steht das alte Quartal vorn. */
    private const TAG = 10;
    /** Wählbar in den Einstellungen; nie länger, als zum alten Quartal noch Fragen gerechnet werden (Patienten::NACHLAUF). */
    public const TAGE = [5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17];

    /** Selbst eingestellter Tag; 0 = Frist der KV */
    public static function eigener(): int { $n = Einst::lesen('abgabe.tag', 0); return in_array($n, self::TAGE, true) ? $n : 0; }
    /** Frist der KV aus dem Regelpaket. @return ?array{tag:int, quelle:string, satz?:string} */
    public static function kv(string $q): ?array { return Regelwerk::abgabe($q); }
    /** Letzter Tag für das Quartal $q */
    public static function bis(string $q): string {
        $t = (new \DateTimeImmutable(Quartal::ende($q)))->modify('+' . (self::eigener() ?: (self::kv($q)['tag'] ?? self::TAG)) . ' days'); $w = (int)$t->format('N');
        return ($w > 5 ? $t->modify('+' . (8 - $w) . ' days') : $t)->format('Y-m-d');
    }
    /** @return array<string, array{wer:string, tag:string}> Quartal → wer es wann als abgeschickt vermerkt hat */
    private static function alle(): array { return array_filter((array)Einst::lesen('abgabe.fertig', []), is_array(...)); }
    public static function fertig(string $q): ?array { return self::alle()[$q] ?? null; }
    /** Nur das vorige Quartal, solange es noch wählbar ist */
    public static function moeglich(string $q): bool { return in_array($q, array_slice(Patienten::quartale(), 1), true); }
    public static function setzen(string $q, bool $fertig, string $wer): void {
        if (!self::moeglich($q)) throw new \InvalidArgumentException('Dieses Quartal steht hier nicht mehr zur Wahl.');
        Einst::setzen('abgabe.fertig', $fertig ? [$q => ['wer' => mb_substr($wer, 0, 80), 'tag' => Quartal::heute()]] : []);
    }
    /** Steht das vorige Quartal noch vorn? */
    public static function offen(string $q): bool { return self::fertig($q) === null && Quartal::heute() <= self::bis($q); }
}
