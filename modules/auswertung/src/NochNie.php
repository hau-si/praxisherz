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

    /** @var ?array<string, array<string, array<string,bool>>> für die Zählungen derselben Seite gemerkt */
    private static ?array $da = null;
    /** Was laut Statistik schon einmal abgerechnet ist. @return array<string, array<string, array<string,bool>>> Bereich → Vertrag ('' bei KV und Privat) → Ziffer */
    private static function abgerechnet(): array {
        $da = [];
        foreach (Speicher::zeilen('SELECT DISTINCT e.bereich, z.vertrag, z.ziffer FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND z.anzahl > 0') as $z) {
            $v = $z['bereich'] === 'hzv' ? Gruppen::stamm((string)$z['vertrag']) : ''; $da[$z['bereich']][$v][Patientenhinweise::norm((string)$z['ziffer'], (string)$z['bereich'])] = true;
        }
        return $da;
    }
    /**
     * Ziffern eines Eintrags, die noch nie dabei waren. Jeder Vertrag zählt für sich: Dieselbe Ziffer kann im anderen eine andere Leistung sein. Eine abgerechnete Ziffer erledigt den ganzen Eintrag in diesem
     * Vertrag; mit „teile“ zählt jede Untersuchung für sich. @return array<string, list<string>> Vertrag, über den die Praxis abrechnet ('' bei KV und Privat) → Ziffern
     */
    private static function rest(array $x, string $b, array $da): array {
        $aus = [];
        foreach ($b === 'hzv' ? array_intersect_key($da[$b] ?? [], array_flip($x['vertrag'])) : $da[$b] ?? [] as $v => $l) {
            $alle = ($b === 'hzv' ? Regelwerk::fuerVertrag($x, (string)$v) : $x)['ziffern']; $offen = array_values(array_filter($alle, static fn(string $z): bool => !isset($l[Patientenhinweise::norm($z, $b)])));
            if ($offen && (isset($x['teile']) || count($offen) === count($alle))) $aus[(string)$v] = $offen;
        }
        return $aus;
    }
    /** Dasselbe für die Patienten zu einem Eintrag; null = nicht HZV, dann gilt es für alle. @return ?array<string, list<string>> Vertrag → Ziffern */
    public static function offen(string $q, string $kennung): ?array {
        $x = array_column(Patienten::paket($q)['neu'] ?? [], null, 'kennung')[$kennung] ?? null;
        return $x === null || $x['versorgung'] !== 'hzv' ? null : self::rest($x, 'hzv', self::$da ?? self::abgerechnet());
    }

    /**
     * @return array{liste:list<array<string,mixed>>, weg:list<array<string,mixed>>, quartale:array<string,int>} Einträge des Regelpakets, dazu seit = so viele Quartale der Statistik ohne diese Ziffer und preis = [[Ziffer, Cent], …];
     * weg = ausgeblendet; quartale = eingelesene Quartale je Bereich
     */
    public static function lesen(string $q): array {
        $paket = Patienten::paket(); $aus = ['liste' => [], 'weg' => [], 'quartale' => ['ebm' => 0, 'hzv' => 0, 'goae' => 0]]; if ($paket === null) return $aus;
        $da = self::$da = self::abgerechnet();
        foreach (Speicher::zeilen('SELECT bereich, COUNT(DISTINCT quartal) AS n FROM einlesungen WHERE aktiv = 1 GROUP BY bereich') as $z) $aus['quartale'][$z['bereich']] = (int)$z['n'];
        $weg = self::aus(); $genehmigt = Patientenhinweise::genehmigt($paket, RegelEinst::alle());
        foreach ($paket['neu'] ?? [] as $x) {
            if (!$x['an'] || ($x['ab'] !== '' && $q < $x['ab']) || ($x['bis'] !== '' && $q > $x['bis'])) continue;
            $b = ['ebm' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'][$x['versorgung']]; $n = $aus['quartale'][$b];
            if ($n < $x['quartale_min'] || !isset($da[$b])) continue;
            $hier = self::rest($x, $b, $da); if (!$hier) continue;
            $x = self::zusammen($x, array_map('strval', array_keys($hier)), $b === 'hzv'); $x['ziffern'] = array_values(array_unique(array_merge(...array_values($hier))));
            // Angaben der Praxis gehen vor: Wer seine Genehmigungen eingetragen hat, bekommt nichts gezeigt, wofür eine fehlt
            if (isset($x['qualifikation'], $paket['qualifikationen'][$x['qualifikation']]) && empty($paket['qualifikationen'][$x['qualifikation']]['erst_ja']) && $genehmigt && !in_array($x['qualifikation'], $genehmigt, true)) continue;
            if (($x['form'] ?? '') === 'einzel' && (Angaben::dauerhaft()['bag'] ?? false) === true) continue;
            $x['seit'] = $n; $x['orte'] = $b === 'hzv' ? array_map('strval', array_keys($hier)) : []; $x['preis'] = [];
            $e = $x['euro'] ?? []; $e = $e[$q] ?? ($e ? end($e) : []); if (Zahl::$geld) foreach ($e as $z => $w) $x['preis'][] = [(string)$z, (int)round($w * 100)];
            $aus[in_array($x['kennung'], $weg, true) ? 'weg' : 'liste'][] = $x;
        }
        usort($aus['liste'], static fn(array $a, array $b): int => [$b['rang'], $a['kennung']] <=> [$a['rang'], $b['kennung']]);
        return $aus;
    }
}
