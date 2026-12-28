<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Diagramm über acht Quartale als SVG: gestapelte Säulen oder Linien, eine Achse. Waagerecht stehen Prozente, senkrecht feste Punkte; so bleibt die Schrift in jeder Breite gleich groß, und es braucht
 * keine style-Attribute. Die Werte stehen daneben in der Legende (Farbe nie allein) und vollständig in der Tabelle.
 */
final class Diagramm {
    private const OBEN = 28, UNTEN = 200, HOEHE = 226;

    /** Glatte Achse. @return array{0:float, 1:float, 2:float} von, bis, Schritt */
    public static function achse(float $min, float $max, bool $null): array {
        if ($null) $min = 0.0;
        if ($max <= $min) { $max = $min + max(1.0, abs($min) * 0.1); if (!$null) $min = max(0.0, $min - max(1.0, abs($min) * 0.1)); }
        $roh = ($max - $min) / 3; $p = 10 ** floor(log10($roh)); $s = $p * 10;
        foreach ([1, 2, 2.5, 5] as $x) if ($x * $p >= $roh) { $s = $x * $p; break; }
        return [floor($min / $s + 1e-9) * $s, ceil($max / $s - 1e-9) * $s, $s];
    }
    private static function n(float $x): string { return rtrim(rtrim(sprintf('%.2F', $x), '0'), '.'); }

    /**
     * @param list<array{q:string, laufend:bool}> $spalten @param list<array{klasse:string, werte:list<int|float|null>, davor?:bool}> $reihen Farbe je Reihe fest über die Klasse; davor = Linie ohne Punkte (ein Jahr davor)
     * @param list<array{q:string, text:string}> $marken @param array{wert:float, text:string}|null $bezug waagerechte Linie zum Vergleich @param callable(float):string $achse Beschriftung der Achse
     */
    public static function zeichnen(array $spalten, array $reihen, bool $stapel, string $wahl, array $marken, ?array $bezug, callable $achse, string $name): string {
        $n = count($spalten); $alle = [];
        foreach ($spalten as $i => $_) { $w = array_filter(array_map(static fn(array $r): int|float|null => $r['werte'][$i], $reihen), static fn(int|float|null $x): bool => $x !== null); if ($w) $alle = [...$alle, ...($stapel ? [array_sum($w)] : array_values($w))]; }
        if (!$alle) return '';
        if ($bezug !== null) $alle[] = $bezug['wert'];
        [$von, $bis, $schritt] = self::achse((float)min($alle), (float)max($alle), $stapel);
        $y = static fn(float $w): float => self::UNTEN - ($w - $von) / ($bis - $von) * (self::UNTEN - self::OBEN); $x = static fn(float $i): string => self::n(($i + 0.5) / $n * 100) . '%';
        $links = $o = '';
        for ($w = $von; $w <= $bis + $schritt / 2; $w += $schritt) { $links .= '<text x="100%" y="' . self::n($y($w) + 4) . '" text-anchor="end">' . aw_h($achse($w)) . '</text>'; $o .= '<line class="aw-gitter" x1="0" x2="100%" y1="' . self::n($y($w)) . '" y2="' . self::n($y($w)) . '"/>'; }
        if ($bezug !== null) $o .= '<line class="aw-bezug" x1="0" x2="100%" y1="' . self::n($y($bezug['wert'])) . '" y2="' . self::n($y($bezug['wert'])) . '"/>';
        if ($stapel) foreach ($spalten as $i => $s) {
            $unten = 0.0; $da = array_values(array_filter($reihen, static fn(array $r): bool => $r['werte'][$i] > 0));
            foreach ($da as $j => $r) {
                $h = $y($unten) - $y($unten + $r['werte'][$i]); $luecke = $j > 0 ? 2 : 0;      // zwei Punkte Abstand zwischen den Teilen
                if ($h > $luecke) $o .= '<rect class="aw-f ' . $r['klasse'] . ($s['laufend'] ? ' aw-halb' : '') . '" x="' . self::n(($i + 0.24) / $n * 100) . '%" width="' . self::n(52 / $n) . '%" y="' . self::n($y($unten + $r['werte'][$i])) . '" height="' . self::n($h - $luecke) . '"' . ($j === count($da) - 1 ? ' rx="3"' : '') . '/>';
                $unten += $r['werte'][$i];
            }
        }
        else foreach ($reihen as $r) {
            for ($i = 1; $i < $n; $i++) if ($r['werte'][$i - 1] !== null && $r['werte'][$i] !== null) $o .= '<line class="aw-linie ' . $r['klasse'] . ($spalten[$i]['laufend'] ? ' aw-halb' : '') . '" x1="' . $x($i - 1) . '" x2="' . $x($i) . '" y1="' . self::n($y((float)$r['werte'][$i - 1])) . '" y2="' . self::n($y((float)$r['werte'][$i])) . '"/>';
            if (empty($r['davor'])) foreach ($spalten as $i => $s) if ($r['werte'][$i] !== null) $o .= '<circle class="aw-punktchen ' . $r['klasse'] . '" cx="' . $x($i) . '" cy="' . self::n($y((float)$r['werte'][$i])) . '" r="' . ($s['q'] === $wahl ? 5 : 4) . '"/>';
        }
        $je = array_column($spalten, 'q');
        foreach ($marken as $j => $m) {
            $i = array_search($m['q'], $je, true); if ($i === false) continue;
            $ende = $i > $n * 0.6; $wo = self::n($i / $n * 100) . '%';
            $o .= '<line class="aw-marke" x1="' . $wo . '" x2="' . $wo . '" y1="' . (8 + ($j % 2) * 13) . '" y2="' . self::UNTEN . '"/><text class="aw-markentext" x="' . $wo . '" dx="' . ($ende ? -6 : 6) . '" y="' . (12 + ($j % 2) * 13) . '"' . ($ende ? ' text-anchor="end"' : '') . '>' . aw_h('Neu: ' . $m['text']) . '</text>';
        }
        foreach ($spalten as $i => $s) $o .= '<text class="' . ($s['q'] === $wahl ? 'aw-qan' : '') . '" x="' . $x($i) . '" y="' . (self::UNTEN + 19) . '" text-anchor="middle">' . Quartal::knapp($s['q']) . '</text><rect class="aw-spalte" data-aw-spalte="' . $i . '" x="' . self::n($i / $n * 100) . '%" width="' . self::n(100 / $n) . '%" y="0" height="' . self::HOEHE . '"/>';
        return '<div class="aw-dia" role="img" aria-label="' . aw_h($name) . '"><svg class="aw-dachse" width="52" height="' . self::HOEHE . '" aria-hidden="true">' . $links . '</svg><svg class="aw-dflaeche" width="100%" height="' . self::HOEHE . '" aria-hidden="true">' . $o . '</svg></div>';
    }

    /** Kleiner Verlauf in der Tabelle: nur Form, letzter Punkt betont. @param list<int|float|null> $werte @param list<int|float|null> $davor gleich viele Werte vom Jahr davor, im selben Maßstab */
    public static function klein(array $werte, array $davor = [], string $klasse = ''): string {
        $da = array_filter($werte, static fn(int|float|null $w): bool => $w !== null);
        if (count($da) < 2) return '';
        $alt = array_filter($davor, static fn(int|float|null $w): bool => $w !== null); $hoch = $davor ? 44 : 24;
        [$a, $b] = [min([...$da, ...$alt]), max([...$da, ...$alt])]; $n = count($werte); $y = static fn(float $w): string => self::n($b == $a ? $hoch / 2 : $hoch - 5 - ($w - $a) / ($b - $a) * ($hoch - 10)); $x = static fn(int $i): string => self::n(4 + $i / ($n - 1) * 92) . '%'; $o = '';
        for ($i = 1; $i < count($davor); $i++) if ($davor[$i - 1] !== null && $davor[$i] !== null) $o .= '<line class="aw-davor" x1="' . $x($i - 1) . '" x2="' . $x($i) . '" y1="' . $y((float)$davor[$i - 1]) . '" y2="' . $y((float)$davor[$i]) . '"/>';
        for ($i = 1; $i < $n; $i++) if ($werte[$i - 1] !== null && $werte[$i] !== null) $o .= '<line x1="' . $x($i - 1) . '" x2="' . $x($i) . '" y1="' . $y((float)$werte[$i - 1]) . '" y2="' . $y((float)$werte[$i]) . '"/>';
        $l = array_key_last($da);
        return '<svg class="aw-klein-v' . ($klasse !== '' ? ' farbe ' . $klasse : '') . '" width="100%" height="' . $hoch . '" aria-hidden="true">' . $o . '<circle cx="' . $x($l) . '" cy="' . $y((float)$da[$l]) . '" r="4"/></svg>';
    }
}
