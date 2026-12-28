<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Quartale als Text „2026-3“; Tage in der Zeit der Praxis. */
final class Quartal {
    public static function jetzt(): int {
        $t = PHP_SAPI !== 'fpm-fcgi' ? (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT') : '';
        return ctype_digit($t) ? (int)$t : time();
    }
    public static function heute(): string { return self::tagVon(self::jetzt()); }
    public static function tagVon(int $zeit): string { static $m = [0, '1970-01-01']; return $m[0] === $zeit ? $m[1] : ($m = [$zeit, self::tagAus($zeit)])[1]; }
    private static function tagAus(int $zeit): string { return (new \DateTimeImmutable('@' . $zeit))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d'); }

    public static function gueltig(mixed $q): bool { return is_string($q) && preg_match('/^20\d\d-[1-4]$/D', $q) === 1; }
    public static function vom(string $tag): string { return substr($tag, 0, 4) . '-' . intdiv((int)substr($tag, 5, 2) + 2, 3); }
    public static function minus(string $q, int $n): string { $z = (int)substr($q, 0, 4) * 4 + (int)$q[5] - 1 - $n; return intdiv($z, 4) . '-' . ($z % 4 + 1); }
    public static function beginn(string $q): string { return substr($q, 0, 4) . sprintf('-%02d-01', (int)$q[5] * 3 - 2); }
    public static function ende(string $q): string { static $m = []; return $m[$q] ??= (new \DateTimeImmutable(self::beginn(self::minus($q, -1))))->modify('-1 day')->format('Y-m-d'); }

    public static function laufend(): string { return self::vom(self::heute()); }
    public static function abgeschlossen(): string { return self::minus(self::laufend(), 1); }
    /** „3. Quartal 2026“ */
    public static function name(string $q): string { return $q[5] . '. Quartal ' . substr($q, 0, 4); }
    /** „3/2026“ */
    public static function kurz(string $q): string { return $q[5] . '/' . substr($q, 0, 4); }
    /** „3/2026“ oder „4/2025 bis 3/2026“ @param list<string> $l */
    public static function spanne(array $l): string { return self::kurz(min($l)) . (count($l) > 1 ? ' bis ' . self::kurz(max($l)) : ''); }
    /** „3/26“, nur wo wenig Platz ist */
    public static function knapp(string $q): string { return $q[5] . '/' . substr($q, 2, 2); }
    public static function tag(string $t, bool $jahr = true): string { return substr($t, 8, 2) . '.' . substr($t, 5, 2) . '.' . ($jahr ? substr($t, 0, 4) : ''); }
    /** Wählbar beim Einlesen: laufendes und die 20 davor. @return list<string> */
    public static function wahl(): array { return array_map(static fn(int $n): string => self::minus(self::laufend(), $n), range(0, 20)); }
}
