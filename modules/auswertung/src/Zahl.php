<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Beträge als ganze Milliardstel Euro: Die Statistik nennt bis zu neun Nachkommastellen; gerundet wird erst bei der Anzeige. */
final class Zahl {
    public const EURO = 1_000_000_000;
    /** Anstelle jedes Betrags, wenn das Recht „betraege“ fehlt oder Beträge ausgeblendet sind. Eine Stelle für alle Seiten, damit keine einen vergisst. */
    public const VERBORGEN = '•••';
    public static bool $geld = true;

    /** „6490,469376“ → Milliardstel; null = keine Zahl in dieser Schreibweise (Punkt, Buchstaben, zu groß). */
    public static function lesen(string $t): ?int {
        if (!preg_match('/^(-?)(\d{1,8})(?:,(\d{1,15}))?$/D', trim($t), $m)) return null;
        $nach = str_pad($m[3] ?? '', 10, '0');
        $n = (int)$m[2] * self::EURO + (int)substr($nach, 0, 9) + ((int)$nach[9] >= 5 ? 1 : 0);
        return $m[1] === '-' ? -$n : $n;
    }

    /** Anzahl: ganze Zahl ab 0 („398“, auch „398,0“). */
    public static function anzahl(string $t): ?int { return preg_match('/^(\d{1,7})(?:,0{1,9})?$/D', trim($t), $m) ? (int)$m[1] : null; }

    /** Auf Cent gerundet: „6.490,47 €“; $cent = false: auf Euro. */
    public static function euro(int $n, bool $cent = true): string {
        if (!self::$geld) return self::VERBORGEN;
        $teil = $cent ? 10_000_000 : self::EURO;
        $b = intdiv(abs($n) + intdiv($teil, 2), $teil);
        $t = $cent ? self::tausend(intdiv($b, 100)) . ',' . sprintf('%02d', $b % 100) : self::tausend($b);
        return ($n < 0 && $b > 0 ? '−' : '') . $t . "\u{A0}€";
    }
    public static function tausend(int $n): string { return number_format($n, 0, ',', '.'); }

    /** Änderung in Prozent, gerundet: „+3 %“, „−22 %“, „0 %“ */
    public static function prozent(float $r): string { $p = (int)round($r * 100); return ($p > 0 ? '+' : ($p < 0 ? '−' : '')) . self::tausend(abs($p)) . "\u{A0}%"; }
    public static function mal(int $n): string { return self::tausend($n) . '-mal'; }
}
