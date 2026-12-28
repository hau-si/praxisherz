<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Zählt Ziffern einer Statistik nach Mustern der Regelstände: „03220“ (mit allen Buchstaben dahinter), „03001-03005“, „89*“. Bei der HZV zählen führende Nullen nicht. */
final class Zaehler {
    /** @var list<array{0:string, 1:string, 2:array<string,mixed>}>|null Ziffer ohne führende Nullen (HZV), Buchstaben, Zeile */
    private ?array $teile = null;
    /** @var array<string, list<int>> Ziffer → Stellen in $teile */
    private array $wo = [];
    /** @var array<string, list<array<string,mixed>>> je Muster einmal gesucht: Eine Seite fragt dieselben immer wieder */
    private array $gesucht = [];
    /** @var list<array{0:array, 1:bool, 2:self}> */
    private static array $letzte = [];

    /** @param list<array{ziffer:string, anzahl:int, summe:int, punkte?:int}> $zeilen */
    public function __construct(private readonly array $zeilen, private readonly bool $hzv = false) {}
    /** Wie new, für dieselben Zeilen aber derselbe Zähler: Proben rechnen eine Statistik viele Male. */
    public static function zu(array $zeilen, bool $hzv = false): self {
        foreach (self::$letzte as [$z, $h, $x]) if ($h === $hzv && count($z) === count($zeilen) && $z === $zeilen) return $x;
        $x = new self($zeilen, $hzv); self::$letzte = [[$zeilen, $hzv, $x], ...array_slice(self::$letzte, 0, 11)];
        return $x;
    }

    /** @param list<string> $muster @param list<string> $ohneH diese Ziffern zählen mit einem H dahinter nicht @return list<array<string,mixed>> */
    private function zeilen(array $muster, array $ohneH = []): array { return $this->gesucht[implode(',', $muster) . '|' . implode(',', $ohneH)] ??= $this->suchen($muster, $ohneH); }
    private function suchen(array $muster, array $ohneH): array {
        if ($this->teile === null) {
            $this->teile = [];
            foreach ($this->zeilen as $z) if (preg_match('/^(\d+)([A-Za-z]{0,2})$/D', $z['ziffer'], $m)) { $n = $this->kern($m[1]); $this->wo["z$n"][] = count($this->teile); $this->teile[] = [$n, strtoupper($m[2]), $z]; }
        }
        $da = []; $gross = implode('', range('A', 'Z'));
        foreach ($muster as $x) {
            $x = (string)$x; $ohne = in_array($x, $ohneH, true); $von = strpos($x, '-'); $genau = ctype_alpha(substr($x, -1)); $alle = null;
            if (!$genau && !str_ends_with($x, '*') && $von === false) $alle = $this->wo['z' . $this->kern($x)] ?? [];
            foreach ($alle ?? array_keys($this->teile) as $i) {
                [$n, $b] = $this->teile[$i];
                $ja = $alle !== null || match (true) {
                    $genau => $n . $b === $this->kern(rtrim($x, $gross)) . substr($x, strlen(rtrim($x, $gross))),
                    $von === false => str_starts_with($n, substr($x, 0, -1)),
                    default => strlen($n) === $von && $n >= substr($x, 0, $von) && $n <= substr($x, $von + 1),
                };
                if ($ja && !($ohne && str_contains($b, 'H'))) $da[$i] = true;
            }
        }
        ksort($da);
        return array_map(fn(int $i): array => $this->teile[$i][2], array_keys($da));
    }
    private function kern(string $n): string { return $this->hzv ? Gruppen::schluessel('hzv', $n) : $n; }

    public function n(array $muster, array $ohneH = []): int { return array_sum(array_column($this->zeilen($muster, $ohneH), 'anzahl')); }
    /** Nur Zeilen, an denen kein Betrag steht */
    public function ohneBetrag(array $muster): int { return array_sum(array_column(array_filter($this->zeilen($muster), static fn(array $z): bool => $z['summe'] === 0), 'anzahl')); }
    /** Ziffern mit Betrag, auf die ein Muster passt, aber keins aus $ohne. @return list<string> */
    public function mitBetrag(array $muster, array $ohne): array {
        $x = array_column(array_filter($this->zeilen($muster), static fn(array $z): bool => $z['summe'] > 0), 'ziffer'); $weg = array_column($this->zeilen($ohne), 'ziffer');
        return array_values(array_unique(array_diff($x, $weg)));
    }
    /** Milliardstel Euro. @param list<string> $ohne Ziffern mit Buchstabe, die eine eigene Leistung sind: 0000V ist nicht die 0000 */
    public function summe(array $muster, array $ohne = []): int {
        $weg = $ohne ? array_column($this->zeilen($ohne), 'ziffer') : [];
        return array_sum(array_map(static fn(array $z): int => in_array($z['ziffer'], $weg, true) ? 0 : $z['summe'], $this->zeilen($muster)));
    }
    /** Punkte laut Datei; fehlen sie, aus dem Betrag. $pw in Milliardstel Euro */
    public function punkte(array $muster, int $pw): float {
        return array_sum(array_map(static fn(array $z): float => ($z['punkte'] ?? 0) > 0 ? (float)$z['punkte'] : $z['summe'] / $pw, $this->zeilen($muster)));
    }
}
