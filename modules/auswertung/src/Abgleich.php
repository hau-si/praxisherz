<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Vergleich „Datei gegen Sicherung“: Anzahl je Ziffer genau, Betrag auf den Cent. Verglichen werden ganze Quartale, für die es beides gibt. Es wird immer neu gerechnet und nichts gespeichert:
 * Eine neue Zuordnung am T2med-Server gilt deshalb erst wieder als geprüft, wenn ihre Zahlen stimmen.
 */
final class Abgleich {
    /** @param array<string, array<string,mixed>> $zeilen Schlüssel „vertrag\tziffer\tabr“ @return array<string, array<string,mixed>> freie Kürzel zusammengefasst wie in den Summen */
    public static function zusammen(array $zeilen): array {
        $aus = [];
        foreach ($zeilen as $z) {
            $neu = Sicherung::ziffer((string)$z['ziffer']); $s = $z['vertrag'] . "\t" . $neu . "\t" . $z['abr'];
            if ($neu === Sicherung::EIGENE) $z = ['ziffer' => $neu, 'text' => 'Eigene Kürzel der Praxis, zusammengezählt'] + $z;
            if (isset($aus[$s])) foreach (['anzahl', 'summe', 'offen'] as $f) $z[$f] = (int)($z[$f] ?? 0) + (int)($aus[$s][$f] ?? 0);
            $aus[$s] = $z;
        }
        return $aus;
    }

    /**
     * @param array<string,string> $arten Abrechnungsarten der Sicherung: Was in keinem Verzeichnis steht, heißt dort zusammen „ANDERE“; in der Datei wird es dann genauso zusammengezählt
     * @return array<string, array<string,mixed>>
     */
    private static function laden(int $id, array $arten = []): array {
        $aus = [];
        foreach (Speicher::zeilen('SELECT vertrag, ziffer, abr, text, anzahl, summe, offen FROM zeilen WHERE einlesung = ? AND anzahl <> 0', [$id]) as $z) { $z['abr'] = mb_strtoupper($z['abr']); if (isset($arten['ANDERE']) && !isset($arten[$z['abr']])) $z['abr'] = 'ANDERE'; $aus[] = $z; }
        return self::zusammen($aus);
    }

    /**
     * @return ?array{q:string, b:string, datei:array, sicherung:array, zeilen:int, offen:int, anders:list<array<string,mixed>>} null = nicht vergleichbar.
     * anders: je Ziffer datei und sicherung als [Anzahl, Summe] oder null; offen = Leistungen, deren Betrag in der Sicherung fehlt (dort zählt nur die Anzahl)
     */
    public static function vergleiche(string $q, string $b): ?array {
        $d = Einlesen::datei($q, $b); $s = Speicher::zeile("SELECT * FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'sicherung'", [$q, $b]);
        if ($d === null || $s === null || (int)$d['voll'] !== 1 || (int)$s['voll'] !== 1) return null;
        $rechts = self::laden((int)$s['id']); $links = self::laden((int)$d['id'], array_column($rechts, 'abr', 'abr')); $anders = [];
        foreach ($links + $rechts as $k => $z) {
            $l = $links[$k] ?? null; $r = $rechts[$k] ?? null; $o = (int)($r['offen'] ?? 0);
            $cent = $l !== null && $r !== null && ($o > 0 ? (int)$r['summe'] - (int)$l['summe'] < Zahl::EURO / 200 : abs((int)$r['summe'] - (int)$l['summe']) < Zahl::EURO / 200);
            if ($l !== null && $r !== null && (int)$l['anzahl'] === (int)$r['anzahl'] && $cent) continue;
            $anders[] = ['b' => $b, 'v' => $z['vertrag'], 'z' => $z['ziffer'], 'a' => $z['abr'], 'text' => (string)($l['text'] ?? $z['text']), 'offen' => $o, 'datei' => $l === null ? null : [(int)$l['anzahl'], (int)$l['summe']], 'sicherung' => $r === null ? null : [(int)$r['anzahl'], (int)$r['summe']]];
        }
        usort($anders, static fn(array $x, array $y): int => [$x['v'], $x['z'], $x['a']] <=> [$y['v'], $y['z'], $y['a']]);
        return ['q' => $q, 'b' => $b, 'datei' => $d, 'sicherung' => Sicherung::mitStand($s), 'zeilen' => count($links + $rechts), 'offen' => (int)$s['offen'], 'anders' => $anders];
    }

    /** Alle Vergleiche, das neueste Quartal zuerst. */
    public static function alle(): array {
        $aus = [];
        foreach (Speicher::zeilen("SELECT quartal, bereich FROM einlesungen WHERE quelle = 'sicherung' AND voll = 1 ORDER BY quartal DESC") as $z) if (($v = self::vergleiche($z['quartal'], $z['bereich'])) !== null) $aus[] = $v;
        usort($aus, static fn(array $x, array $y): int => [$y['q'], array_search($x['b'], array_keys(Statistik::BEREICHE), true)] <=> [$x['q'], array_search($y['b'], array_keys(Statistik::BEREICHE), true)]);
        return $aus;
    }

    /**
     * Sind die Zahlen dieses Bereichs geprüft? Es zählt das neueste ganze Quartal, für das es beides gibt: In älteren Dateien fehlen oft Nachträge.
     * @return 'gleich'|'anders'|'offen' offen = noch nie verglichen
     */
    public static function stand(string $b): string {
        $z = Speicher::zeile("SELECT d.quartal FROM einlesungen d JOIN einlesungen s ON s.quartal = d.quartal AND s.bereich = d.bereich AND s.quelle = 'sicherung' AND s.voll = 1 AND s.zuordnung = ? WHERE d.quelle = 'datei' AND d.voll = 1 AND d.bereich = ? ORDER BY d.quartal DESC LIMIT 1", [(string)(Sicherung::letzte()['zuordnung'] ?? ''), $b]);
        $v = $z === null ? null : self::vergleiche($z['quartal'], $b);
        return $v === null ? 'offen' : ($v['anders'] === [] ? 'gleich' : 'anders');
    }
    /** Der ungünstigste Stand dieser Bereiche. @param list<string> $bereiche @return 'gleich'|'anders'|'offen' */
    public static function zusammenStand(array $bereiche): string {
        $s = array_map(self::stand(...), $bereiche);
        return in_array('anders', $s, true) ? 'anders' : (in_array('offen', $s, true) || $s === [] ? 'offen' : 'gleich');
    }
    /** Bereiche, die aus der Sicherung gekommen sind. @return list<string> */
    public static function bereiche(): array { return array_values(array_intersect(array_keys(Statistik::BEREICHE), array_column(Speicher::zeilen("SELECT DISTINCT bereich FROM einlesungen WHERE quelle = 'sicherung'"), 'bereich'))); }
}
