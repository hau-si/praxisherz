<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wann welche Lieferung aus der T2med-Sicherung zuletzt kam oder woran sie scheiterte, für die Karten der Basis (Einrichtung → T2med → Zahlen aus T2med): eine kleine Datei im Ordner der Verbindung
 * „arbeitsplatz“ (docs/MODUL-SCHNITTSTELLE.md, „Stand der Lieferungen“). Nur Zeiten, Zahlen und Kennwörter, nie etwas über einen Patienten. Geschrieben wird nur, wenn sich etwas ändert.
 */
final class Lieferstand {
    public const DATEI = 't2med-stand.json';

    /** @return array<string,mixed> */
    public static function daten(): array {
        $teil = static function (mixed $x, array $dazu = []): ?array { return is_array($x) ? ['zeit' => (int)$x['zeit'], 'marke' => (string)($x['marke'] ?? '')] + array_intersect_key($x, ['grund' => 1, 'stand' => 1]) + $dazu : null; };
        $je = static fn(string $was, ?array $letzte, int $zahl): array => ['zuletzt' => $teil($letzte, ['zahl' => $zahl]), 'fehler' => $teil(Einst::lesen($was . '.fehler')), 'lauf' => $teil(Einst::lesen($was . '.lauf'))];
        $s = Sicherung::letzte(); $h = Patienten::stand(); $r = Rechnungen::stand(); $n = 0;
        foreach ($r['je'] ?? [] as $x) $n += $x['n'] + $x['storniert_n'];
        return ['format' => 1, 'summen' => $je('sicherung', $s, count($s['quartale'] ?? [])), 'hinweise' => $je('hinweise', $h, (int)($h['patienten'] ?? 0)), 'rechnungen' => $je('rechnungen', $r, $n)];
    }

    /** Scheitert still: Der Stand auf der Karte darf nie eine Lieferung aufhalten. */
    public static function melden(\PraxisherzModul $k): void {
        try {
            $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); if ($o === '' || !@is_dir($o) || is_link($o)) return;
            $t = (string)json_encode(self::daten(), JSON_THROW_ON_ERROR); $f = "$o/" . self::DATEI;
            if (@is_file($f) && !is_link($f) && @file_get_contents($f) === $t) return;
            $neu = "$o/." . self::DATEI . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, $f)) @unlink($neu);
        } catch (\Throwable) { /* nächstes Mal */ }
    }
}
