<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Ziffern, die diese Praxis laut Statistik noch nie abgerechnet hat und die zu Hausärzten passen. Nur eine Übersicht, keine Aufforderung. Gerechnet wird aus den Summen; ausgeblendet wird für die ganze Praxis. */
final class NochNie {
    private const AUS = 'regeln.neu_aus';
    /** @return list<string> */
    public static function aus(): array { return array_values(array_filter((array)Einst::lesen(self::AUS, []), 'is_string')); }
    public static function schalten(string $kennung, bool $zeigen): void {
        if (!isset(array_column(Patienten::paket()['neu'] ?? [], null, 'kennung')[$kennung])) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $l = array_values(array_diff(self::aus(), [$kennung])); if (!$zeigen) $l[] = $kennung;
        sort($l); Einst::setzen(self::AUS, $l);
    }

    /** Was in den Verträgen verschieden ist, steht mit dem Namen des Vertrags nebeneinander; dieselbe Ziffer kann im anderen etwas anderes heißen */
    private static function zusammen(array $x, array $v, bool $hzv): array {
        if (!$hzv || !isset($x['je_vertrag'])) return $x;
        $g = new Gruppen(); $l = array_combine($v, array_map(static fn(string $n): array => Regelwerk::fuerVertrag($x, $n), $v)); $x = reset($l);
        foreach (['was', 'voraussetzung', 'haeufigkeit', 'warum'] as $f) if (count($je = array_unique(array_column($l, $f))) > 1) $x[$f] = implode('; ', array_map(static fn(string $t): string => implode(', ', array_map($g->vertrag(...), array_keys(array_filter($l, static fn(array $y): bool => $y[$f] === $t)))) . ': ' . $t, $je));
        $x['quelle'] = implode('; ', array_unique(array_column($l, 'quelle'))); $x['ziffern'] = array_values(array_unique(array_merge(...array_column($l, 'ziffern'))));
        return $x;
    }

    /**
     * @return array{liste:list<array<string,mixed>>, weg:list<array<string,mixed>>, quartale:array<string,int>} Einträge des Regelpakets, dazu seit = so viele Quartale der Statistik ohne diese Ziffer und preis = [[Ziffer, Cent], …];
     * weg = ausgeblendet; quartale = eingelesene Quartale je Bereich
     */
    public static function lesen(string $q): array {
        $paket = Patienten::paket(); $aus = ['liste' => [], 'weg' => [], 'quartale' => ['ebm' => 0, 'hzv' => 0, 'goae' => 0]]; if ($paket === null) return $aus;
        $da = $je = [];
        foreach (Speicher::zeilen('SELECT bereich, COUNT(DISTINCT quartal) AS n FROM einlesungen WHERE aktiv = 1 GROUP BY bereich') as $z) $aus['quartale'][$z['bereich']] = (int)$z['n'];
        foreach (Speicher::zeilen('SELECT DISTINCT e.bereich, z.vertrag, z.ziffer FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND z.anzahl > 0') as $z) {
            $v = $z['bereich'] === 'hzv' ? Gruppen::stamm((string)$z['vertrag']) : ''; $da[$z['bereich']][$v][Patientenhinweise::norm((string)$z['ziffer'], (string)$z['bereich'])] = true;
        }
        $weg = self::aus(); $genehmigt = RegelEinst::alle()['qualifikationen'];
        foreach ($paket['neu'] ?? [] as $x) {
            if (!$x['an'] || ($x['ab'] !== '' && $q < $x['ab']) || ($x['bis'] !== '' && $q > $x['bis'])) continue;
            $b = ['ebm' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'][$x['versorgung']]; $n = $aus['quartale'][$b];
            if ($n < $x['quartale_min'] || !isset($da[$b])) continue;
            $hier = $b === 'hzv' ? array_intersect_key($da[$b], array_flip($x['vertrag'])) : $da[$b]; if (!$hier) continue;      // nur Verträge, über die die Praxis abrechnet
            foreach ($hier as $v => $l) foreach (Regelwerk::fuerVertrag($x, (string)$v)['ziffern'] as $z) if (isset($l[Patientenhinweise::norm($z, $b)])) continue 3;
            $x = self::zusammen($x, $hier ? array_map('strval', array_keys($hier)) : [], $b === 'hzv');
            // Angaben der Praxis gehen vor: Wer seine Genehmigungen eingetragen hat, bekommt nichts gezeigt, wofür eine fehlt
            if (isset($x['qualifikation'], $paket['qualifikationen'][$x['qualifikation']]) && $genehmigt && !in_array($x['qualifikation'], $genehmigt, true)) continue;
            if (($x['form'] ?? '') === 'einzel' && (Angaben::dauerhaft()['bag'] ?? false) === true) continue;
            $x['seit'] = $n; $x['orte'] = $b === 'hzv' ? array_map('strval', array_keys($hier)) : []; $x['preis'] = [];
            $e = $x['euro'] ?? []; $e = $e[$q] ?? ($e ? end($e) : []); if (Zahl::$geld) foreach ($e as $z => $w) $x['preis'][] = [(string)$z, (int)round($w * 100)];
            $aus[in_array($x['kennung'], $weg, true) ? 'weg' : 'liste'][] = $x;
        }
        usort($aus['liste'], static fn(array $a, array $b): int => [$b['rang'], $a['kennung']] <=> [$a['rang'], $b['kennung']]);
        return $aus;
    }
}
