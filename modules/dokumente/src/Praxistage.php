<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Praxistage zwischen zwei Tagen (Erinnerungen „Beim Arzt“ und „Von mir vergeben“): geschlossene Tage aus dem Paket „zeiten“ der Basis
 * (Praxis → Öffnungszeiten) zählen nicht mit; ohne Paket gelten Montag bis Freitag.
 */
final class Praxistage {
    /** Paket „zeiten“ für Tests (sonst aus der Verbindung). */
    public static ?array $paket = null;
    private const WOCHE = [1 => 'mo', 2 => 'di', 3 => 'mi', 4 => 'do', 5 => 'fr', 6 => 'sa', 7 => 'so'];
    private const KURZ = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
    /** So weit wird gezählt; wer länger wartet, wartet ohnehin zu lange. */
    private const MAX = 60;

    /** Nur für eine Anfrage im Browser (public/index.php): Das Paket wird einmal gelesen und gilt bis zu ihrem Ende. Dienste laufen länger, sie lesen immer das aktuelle. */
    public static bool $merken = false;
    /** @var array{0:?array}|null gemerktes Paket */
    private static ?array $gemerkt = null;

    private static function paket(): ?array {
        try { $p = self::$paket ?? (self::$merken ? (self::$gemerkt ??= [dk_modul()->verbindung('zeiten')])[0] : dk_modul()->verbindung('zeiten')); } catch (\Throwable) { $p = null; }
        return is_array($p) && ($p['format'] ?? 0) === 1 ? $p : null;
    }

    public static function plus(string $tag, int $n): string { return (new \DateTimeImmutable($tag))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d'); }

    /** Hat die Praxis an diesem Tag Sprechzeiten? Eine Sonderöffnung gilt, eine Schließung nur ganztags. */
    public static function offen(string $tag): bool { return self::offenLaut(self::paket(), $tag); }

    private static function offenLaut(?array $p, string $tag): bool {
        $n = (int)date('N', (int)strtotime($tag . ' 12:00:00'));
        if ($p === null) return $n <= 5;
        $zu = $p['zu'] ?? null;
        if (is_array($zu) && is_array($zu['tage'] ?? null) && (string)($zu['von'] ?? '9') <= $tag && $tag <= (string)($zu['bis'] ?? '')) return !in_array($tag, $zu['tage'], true);
        foreach ((array)($p['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || (string)($e['von'] ?? '') > $tag || (string)($e['bis'] ?? '') < $tag) continue;
            if (($e['art'] ?? '') === 'sonder') return true;
            if ((array)($e['stunden'] ?? []) === []) return false;
        }
        $woche = $p['woche']['sprech'] ?? null;
        return is_array($woche) && array_filter($woche) ? (array)($woche[self::WOCHE[$n]] ?? []) !== [] : $n <= 5;
    }

    /** Praxistage nach $von bis einschließlich $heute: 1 = seit dem letzten Praxistag, 0 = heute oder dazwischen war zu. */
    public static function seit(string $von, ?string $heute = null): int {
        $heute ??= date('Y-m-d');
        if ($von >= $heute) return 0;
        $p = self::paket();
        $n = 0;
        for ($t = $von, $i = 0; $t < $heute && $i < self::MAX; $i++) if (self::offenLaut($p, $t = self::plus($t, 1))) $n++;
        return $n;
    }

    /** $tag selbst oder der nächste Praxistag danach. */
    public static function ab(string $tag): string {
        $p = self::paket();
        for ($t = $tag, $i = 0; $i < self::MAX; $i++, $t = self::plus($t, 1)) if (self::offenLaut($p, $t)) return $t;
        return $tag;
    }

    /** „seit 10:12“, „seit gestern“, „seit Fr, 18.12.“ */
    public static function seitText(int $zeit, ?string $heute = null): string {
        $heute ??= date('Y-m-d');
        $tag = date('Y-m-d', $zeit);
        if ($tag >= $heute) return 'seit ' . date('H:i', $zeit);
        if ($tag === self::plus($heute, -1)) return 'seit gestern';
        return 'seit ' . self::KURZ[(int)date('N', $zeit)] . ', ' . date(substr($tag, 0, 4) === substr($heute, 0, 4) ? 'd.m.' : 'd.m.Y', $zeit);
    }
}
