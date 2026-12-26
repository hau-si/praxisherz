<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Zählt Ziffern einer Statistik nach Mustern der Regelstände: „03220“ (mit allen Buchstaben dahinter), „03001-03005“, „89*“. Bei der HZV zählen führende Nullen nicht. */
final class Zaehler {
    /** @param list<array{ziffer:string, anzahl:int, summe:int, punkte?:int}> $zeilen */
    public function __construct(private array $zeilen, private bool $hzv = false) {}

    /** @param list<string> $muster @param list<string> $ohneH diese Ziffern zählen mit einem H dahinter nicht @return list<array<string,mixed>> */
    private function zeilen(array $muster, array $ohneH = []): array {
        return array_values(array_filter($this->zeilen, function (array $z) use ($muster, $ohneH): bool {
            if (!preg_match('/^(\d+)([A-Za-z]{0,2})$/D', $z['ziffer'], $m)) return false;
            [$n, $b] = [$this->kern($m[1]), strtoupper($m[2])];
            foreach ($muster as $x) {
                $ja = match (true) {
                    ctype_alpha(substr($x, -1)) => $n . $b === $x,
                    str_ends_with($x, '*') => str_starts_with($n, substr($x, 0, -1)),
                    str_contains($x, '-') => strlen($n) === strpos($x, '-') && $n >= strstr($x, '-', true) && $n <= substr((string)strstr($x, '-'), 1),
                    default => $n === $this->kern($x),
                };
                if ($ja && !(str_contains($b, 'H') && in_array($x, $ohneH, true))) return true;
            }
            return false;
        }));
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
    /** Milliardstel Euro */
    public function summe(array $muster): int { return array_sum(array_column($this->zeilen($muster), 'summe')); }
    /** Punkte laut Datei; fehlen sie, aus dem Betrag. $pw in Milliardstel Euro */
    public function punkte(array $muster, int $pw): float {
        return array_sum(array_map(static fn(array $z): float => ($z['punkte'] ?? 0) > 0 ? (float)$z['punkte'] : $z['summe'] / $pw, $this->zeilen($muster)));
    }
}
