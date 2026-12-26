<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Warnfarben im Vergleich mit der Fachgruppe, nur KV. Grundlage sind die Kriterien, nach denen eine Praxis dieses Landes auf die Auswahlliste der Wirtschaftlichkeitsprüfung kommen kann (Regelstand, „pruefung“):
 * Ziffer: Abweichung, Betrag und Anteil der Praxen, die sie abrechnen; Leistungsgruppe: Abweichung und Betrag. Rot = alle erreicht. Gelb kommt früher: zwei von dreien erreicht, das dritte beinahe.
 * Die Vereinbarung nennt die Kriterien „unter anderem“. Ohne Farbe heißt deshalb nur: keine der bekannten Schwellen erreicht. Bundeswerte lösen nie Rot aus.
 * Genau sind nur Quartale, zu denen die Statistik der Prüfungsstelle eingelesen ist. Sonst wird mit den Werten der Fachgruppe aus dem nächsten eingelesenen Quartal geschätzt, im laufenden Quartal hochgerechnet.
 * Prozente und je 100 als ganze Hundertstel, Beträge in Cent, damit an der Schwelle nichts gerundet wird.
 */
final class Warnung {
    public const GELB = [70, 60, 50, 40];
    /** Darunter ist eine Anzahl Zufall */
    public const KLEIN = 5;
    private const RANG = ['' => 0, 'gelb' => 1, 'rot' => 2];
    /** So viel vom Quartal muss vorbei sein, damit Hochrechnen Sinn hat */
    private const FRUEH = 0.1;
    /** @var array<string, array<string,mixed>|null> */
    private static array $gemerkt = [];

    // ---- Schwellen
    /** Schwellen aus dem Regelstand; die Praxis kann Gelb nur früher kommen lassen (Einstellung „warn_gelb“). null = für diese KV keine bekannt @return array<string,mixed>|null */
    public static function schwellen(string $q): ?array {
        $p = Regelwerk::pruefung($q); if ($p === null) return null;
        $g = min($p['ziffer']['gelb'], self::gelb()); $f = $g / $p['ziffer']['gelb'];
        return ['ziffer' => ['gelb' => $g] + $p['ziffer'], 'gruppe' => ['gelb_abweichung' => $p['gruppe']['gelb_abweichung'] * $f, 'gelb_betrag' => $p['gruppe']['gelb_betrag'] * $f] + $p['gruppe'], 'quelle' => $p['quelle'], 'stand' => $p['stand']];
    }
    public static function gelb(): int { $g = (int)Einst::lesen('warn_gelb', self::GELB[0]); return in_array($g, self::GELB, true) ? $g : self::GELB[0]; }

    /** @param int $abw Hundertstel Prozent @param int $betrag Cent @param int|null $praxen Hundertstel Prozent; null = unbekannt (Bundeswert), dann höchstens Gelb @param array<string,int|float> $s */
    public static function ziffer(int $abw, int $betrag, ?int $praxen, array $s): string {
        $a = $abw >= $s['abweichung'] * 100; $b = $betrag > $s['betrag'] * 100;
        if ($praxen === null) return $a && $b ? 'gelb' : '';
        $p = $praxen >= $s['praxen'] * 100;
        if ($a && $b && $p) return 'rot';
        $nah = static fn(int $ist, int|float $soll): bool => $ist * 100 >= $soll * 100 * $s['gelb'];
        return $a && $b && $nah($praxen, $s['praxen']) || $a && $p && $nah($betrag, $s['betrag']) || $b && $p && $nah($abw, $s['abweichung']) ? 'gelb' : '';
    }
    /** @param array<string,int|float> $s */
    public static function gruppe(int $abw, int $betrag, array $s): string {
        if ($abw >= $s['abweichung'] * 100 && $betrag >= $s['betrag'] * 100) return 'rot';
        return $abw >= round($s['gelb_abweichung'] * 100) && $betrag >= round($s['gelb_betrag'] * 100) ? 'gelb' : '';
    }
    /**
     * Ab welcher Anzahl im Quartal wird es gelb, ab welcher rot? null = mit dieser Ziffer nicht möglich, weil zu wenige Praxen sie abrechnen. @param float $jeFall Fachgruppe: Anzahl je Fall @param float $faelle Fälle am Quartalsende
     * @param int $preis Cent @return array{gelb:?int, rot:?int}
     */
    public static function ab(float $jeFall, float $faelle, int $preis, ?int $praxen, array $s): array {
        $aus = ['gelb' => null, 'rot' => null];
        if ($jeFall <= 0 || $faelle <= 0 || $preis <= 0) return $aus;
        $stufe = static fn(int $n): int => self::RANG[self::ziffer(self::abweichung($n / $faelle, $jeFall), $n * $preis, $praxen, $s)];
        $hoch = (int)max(ceil($jeFall * $faelle * (2 + $s['abweichung'] / 100)), intdiv((int)$s['betrag'] * 100, $preis) + 2, self::KLEIN);
        foreach (['gelb' => 1, 'rot' => 2] as $k => $r) {
            if ($stufe($hoch) < $r) continue;
            [$u, $o] = [0, $hoch];
            while ($o - $u > 1) { $m = intdiv($u + $o, 2); if ($stufe($m) >= $r) $o = $m; else $u = $m; }
            $aus[$k] = max($o, self::KLEIN);
        }
        return $aus;
    }
    /** In Hundertstel Prozent, abgerundet: 199,99 bleibt unter 200 */
    private static function abweichung(float $ist, float $soll): int { return (int)floor(($ist / $soll - 1) * 10000 + 1e-6); }

    // ---- Anteil des Quartals, der vorbei ist
    /** Werktage Montag bis Freitag bis einschließlich $stand */
    public static function anteil(string $q, string $stand): float {
        $alle = $da = 0;
        for ($t = new \DateTimeImmutable(Quartal::beginn($q)), $ende = Quartal::ende($q); ($x = $t->format('Y-m-d')) <= $ende; $t = $t->modify('+1 day')) if ((int)$t->format('N') < 6) { $alle++; if ($x <= $stand) $da++; }
        return $da / $alle;
    }

    /**
     * Hochrechnen aufs Quartalsende: „mal“ für Anzahl und Betrag, dazu die Fälle. Viele Patienten kommen früh im Quartal, deshalb werden Fälle nicht hochgerechnet, sondern aus dem Vorjahr
     * (sonst dem letzten ganzen Quartal) genommen. @param array<string,mixed> $k Kennzahlen::quartal @return array{mal:float, faelle:float}
     */
    public static function amEnde(string $q, array $k, bool $laufend, float $anteil): array {
        $jetzt = $k['w']['faelle']; $mal = $laufend && $anteil >= self::FRUEH ? 1 / $anteil : 1.0;
        if (!$laufend || $jetzt === null) return ['mal' => $mal, 'faelle' => (float)$jetzt];
        foreach ([4, 1, 2, 3] as $n) { $v = Kennzahlen::quartal(Quartal::minus($q, $n)); if ($v['w']['faelle'] !== null && !$v['laufend'] && $v['art']['faelle'] === $k['art']['faelle']) return ['mal' => $mal, 'faelle' => (float)max($jetzt, $v['w']['faelle'])]; }
        return ['mal' => $mal, 'faelle' => $jetzt * $mal];
    }

    // ---- Stand eines Quartals
    /** Quartal, nach dem Übersicht und Zähler sehen: das neueste mit EBM-Zahlen, sonst das neueste der Prüfungsstelle */
    public static function neuestes(): ?string {
        $q = (string)(Speicher::zeile("SELECT MAX(quartal) AS q FROM einlesungen WHERE aktiv = 1 AND bereich = 'ebm'")['q'] ?? ''); $p = Pruefstatistik::bestand()[0]['quartal'] ?? '';
        return max($q, $p) ?: null;
    }

    /**
     * Alle Ziffern und Leistungsgruppen eines Quartals mit Warnstufe. Wiederverwendbar für Übersicht, Vergleich, Zähler und Ausgabe; ohne Beträge der Praxis im Text.
     * @return array{q:string, art:string, bezug:?string, laufend:bool, anteil:float, stand:string, faelle:float, mitPauschale:int, zeilen:list<array<string,mixed>>, gruppen:list<array<string,mixed>>, rot:int, gelb:int, stufe:string, schwellen:array<string,mixed>}|null
     * art: genau (Statistik der Prüfungsstelle), geschaetzt (Fachgruppe aus Quartal bezug) oder bund; null = nichts zu vergleichen
     */
    public static function stand(string $q): ?array {
        if (PHP_SAPI !== 'fpm-fcgi') self::$gemerkt = [];
        return array_key_exists($q, self::$gemerkt) ? self::$gemerkt[$q] : self::$gemerkt[$q] = self::rechnen($q);
    }
    private static function rechnen(string $q): ?array {
        if (($s = self::schwellen($q)) === null) return null;
        $bezug = Pruefstatistik::bezug($q, 'ziffern'); $b = $bezug === null ? null : Pruefstatistik::daten($bezug, 'ziffern'); $e = Einlesen::aktiv($q, 'ebm');
        $genau = $bezug === $q; if (!$genau && $e === null) $b = null;
        if (!$genau && $e === null && Pruefstatistik::daten($q, 'gruppen') === null) return null;
        $aus = ['q' => $q, 'art' => $genau || $e === null ? 'genau' : ($b !== null ? 'geschaetzt' : 'bund'), 'bezug' => $b === null ? null : $bezug, 'laufend' => false, 'anteil' => 1.0, 'stand' => '', 'faelle' => 0.0, 'mitPauschale' => 0, 'zeilen' => [], 'gruppen' => [], 'rot' => 0, 'gelb' => 0, 'stufe' => '', 'schwellen' => $s];
        $roh = []; $k = null;
        if (!$genau && $e !== null) {
            $k = Kennzahlen::quartal($q); $aus['laufend'] = (int)$e['voll'] !== 1; $aus['stand'] = (string)$e['stand'];
            if ($aus['laufend']) $aus['anteil'] = max(0.01, self::anteil($q, $aus['stand']));
            foreach (Speicher::zeilen('SELECT ziffer, SUM(anzahl) AS n, SUM(summe) AS s FROM zeilen WHERE einlesung = ? GROUP BY ziffer', [$e['id']]) as $z) $roh[(string)$z['ziffer']] = ['n' => (int)$z['n'], 'betrag' => intdiv((int)$z['s'], 10_000_000)];
        }
        ['mal' => $mal, 'faelle' => $faelle] = $k === null ? ['mal' => 1.0, 'faelle' => 0.0] : self::amEnde($q, $k, $aus['laufend'], $aus['anteil']);
        // Fallzahl je Leistungsart: aus der Statistik der Prüfungsstelle, auf dieses Quartal umgerechnet
        $je = $b['faelle'] ?? []; $masstab = 1.0;
        if (!$genau && $b !== null) {
            $v = Kennzahlen::quartal((string)$bezug); $nenner = $v['w']['faelle'] !== null && !$v['laufend'] && $v['art']['faelle'] === $k['art']['faelle'] ? $v['w']['faelle'] : $je['kurativ'];
            $masstab = $faelle > 0 ? $faelle / max(1, $nenner) : 0.0; $je = array_map(static fn(int $n): float => $n * $masstab, $je);
        }
        $aus['faelle'] = $genau ? (float)$je['kurativ'] : $faelle;
        // Fachgruppe: eigene Werte je Ziffer
        $fach = [];
        foreach ($b['zeilen'] ?? [] as $z) {
            $n = $z['art'] !== '' ? $b['faelle'][$z['art']] : $z['n'] / max(1, $z['je100']) * 10000;
            if (isset($fach[$z['ziffer']]) && $fach[$z['ziffer']]['n'] >= $z['n']) continue;
            $fach[$z['ziffer']] = ['n' => $z['n'], 'jeFall' => $z['abw'] === null || $z['abw'] <= -9990 ? null : $z['n'] / $n / (1 + $z['abw'] / 10000), 'praxen' => $z['praxen'], 'preis' => $z['wert'], 'art' => $z['art'] ?: 'kurativ', 'gruppe' => $z['gruppe']];
        }
        $bund = Regelwerk::vergleichBund('ziffern'); $namen = self::namen();
        $bundwert = static fn(string $z, string $satz = 'faelle'): ?float => $bund === null || (isset($bund['nicht_ab'][$z]) && $q >= $bund['nicht_ab'][$z]) || (isset($bund[$satz]['bis']) && $q > $bund[$satz]['bis']) ? null : (isset($bund[$satz]['je_100'][$z]) ? (float)$bund[$satz]['je_100'][$z] : null);
        $liste = [];
        if ($genau) foreach ($b['zeilen'] as $z) $liste[] = [$z['ziffer'], $z['n'], $z['betrag'], $z];
        else foreach ($roh as $z => $x) $liste[] = [(string)$z, $x['n'], $x['betrag'], null];
        $kennung = static fn(string $z): bool => preg_match('/^(88\d{3}|99\d{3}|97\d{3})/', $z) === 1;      // Kennnummern sind keine Leistungen
        // Was die Fachgruppe abrechnet und die Praxis nicht: nur in ganzen Quartalen, nur Häufiges
        if (!$aus['laufend'] && $liste) {
            $da = array_fill_keys(array_map('strval', array_column($liste, 0)), true);
            if (!$genau) foreach ($fach as $z => $x) if (!isset($da[(string)$z])) { $liste[] = [(string)$z, 0, 0, null]; $da[(string)$z] = true; }
            // Zuschläge, die die KV selbst dazusetzt, Labor (oft über die Laborgemeinschaft) und Kosten stehen nicht in der eigenen Statistik: „nie“ wäre falsch
            $selbst = ['01641' => true]; foreach (Regelwerk::erster()['posten'] ?? [] as $x) if (preg_match_all('/\d{5}/', (string)($x['ziffer'] ?? ''), $m)) $selbst += array_fill_keys($m[0], true);
            unset($selbst['03230']);
            foreach ($bund['faelle']['je_100'] ?? [] as $z => $w) if ($w >= 1 && !isset($da[(string)$z]) && !isset($selbst[(string)$z]) && !preg_match('/^(32|40)/', (string)$z) && $bundwert((string)$z) !== null) $liste[] = [(string)$z, 0, 0, null];
        }
        $mp = new Zaehler(array_map(static fn(array $x): array => ['ziffer' => $x[0], 'anzahl' => $x[1], 'summe' => 0], $liste)); $aus['mitPauschale'] = Kennzahlen::mitPauschale($mp);
        foreach ($liste as [$z, $n, $betrag, $x]) {
            if (!$genau && $kennung($z)) continue;
            $f = $fach[$z] ?? null; $quelle = ''; $jeFall = null; $N = $aus['faelle']; $praxen = null; $ende = (int)round($n * $mal);
            if (($x !== null && $x['abw'] !== null) || ($x === null && ($f['jeFall'] ?? null) !== null)) {
                $quelle = 'eigen'; $praxen = $x !== null ? $x['praxen'] : $f['praxen']; $art = $x !== null ? $x['art'] : $f['art']; $N = $x !== null && $art === '' ? $n / max(1, $x['je100']) * 10000 : (float)$je[$art ?: 'kurativ'];
                $jeFall = $x !== null ? ($x['abw'] <= -9990 ? null : $n / $N / (1 + $x['abw'] / 10000)) : $f['jeFall'];
            } elseif (($w = $bundwert($z)) !== null) { $quelle = 'bund'; $jeFall = $w / 100; }
            $preis = $n > 0 && $betrag > 0 ? (int)round($betrag / $n) : (int)($f['preis'] ?? 0); $geld = (int)round(($betrag > 0 ? $betrag : $n * $preis) * $mal);      // ohne Betrag in der Statistik: Wert laut Prüfungsstelle
            $abw = match (true) { $x !== null && $quelle === 'eigen' => $x['abw'], $jeFall !== null && $jeFall > 0 && $N > 0 => self::abweichung($ende / $N, $jeFall), default => null };
            $stufe = $abw === null || $ende < self::KLEIN || ($quelle === 'eigen' && $praxen === null) ? '' : self::ziffer($abw, $geld, $quelle === 'bund' ? null : $praxen, $s['ziffer']);
            $ab = $aus['laufend'] && $jeFall !== null ? self::ab($jeFall, $N, $preis, $quelle === 'bund' ? null : $praxen, $s['ziffer']) : null;
            $aus['zeilen'][] = ['z' => $z, 'name' => $namen($z), 'n' => $n, 'ende' => $ende, 'betrag' => $geld, 'je100' => $N > 0 ? $ende / $N * 100 : null, 'fach' => $jeFall === null ? null : $jeFall * 100, 'abw' => $abw, 'praxen' => $praxen, 'quelle' => $quelle, 'stufe' => $stufe, 'ab' => $ab, 'klein' => $ende < self::KLEIN,
                'jePauschale' => $aus['mitPauschale'] > 0 ? $n / $aus['mitPauschale'] * 100 : null, 'bundPauschale' => $bundwert($z, 'pauschale')];
        }
        $aus['gruppen'] = self::gruppen($q, $fach, $roh, $mal, $faelle, $k, $s['gruppe']);
        foreach ([...$aus['zeilen'], ...$aus['gruppen']] as $z) if ($z['stufe'] !== '') $aus[$z['stufe']]++;
        $aus['stufe'] = $aus['rot'] > 0 ? 'rot' : ($aus['gelb'] > 0 ? 'gelb' : '');
        usort($aus['zeilen'], static fn(array $a, array $b): int => self::RANG[$b['stufe']] <=> self::RANG[$a['stufe']] ?: ($b['abw'] ?? -99999) <=> ($a['abw'] ?? -99999) ?: strcmp($a['z'], $b['z']));
        return $aus;
    }
    /** @return list<array<string,mixed>> */
    private static function gruppen(string $q, array $fach, array $roh, float $mal, float $faelle, ?array $k, array $s): array {
        $bezug = Pruefstatistik::bezug($q, 'gruppen'); $d = $bezug === null ? null : Pruefstatistik::daten($bezug, 'gruppen'); $aus = [];
        if ($d === null) return [];
        if ($bezug === $q) { foreach ($d['gruppen'] as $g) $aus[] = ['nr' => $g['nr'], 'name' => $g['name'], 'betrag' => $g['betrag'], 'je' => $g['je'], 'gew' => $g['gew'], 'abw' => $g['abw'], 'stufe' => self::gruppe($g['abw'], $g['betrag'], $s), 'ab' => null]; return $aus; }
        if (!$roh || !$fach || $faelle <= 0) return [];
        $summe = [];
        // Untergruppen „10/1“ und „10/2“ stehen in der Gesamtübersicht zusammen unter „10“; „10/_“ (Ausnahmeziffern) zählt dort nicht mit
        foreach ($roh as $z => $x) if (isset($fach[$z])) { $nr = (string)preg_replace('/\/\d$/D', '', $fach[$z]['gruppe']); $summe[$nr] = ($summe[$nr] ?? 0) + $x['betrag']; }
        $v = Kennzahlen::quartal($bezug); $nenner = $v['w']['faelle'] !== null && !$v['laufend'] && $v['art']['faelle'] === ($k['art']['faelle'] ?? '') ? $v['w']['faelle'] : $d['faelle'];
        foreach ($d['gruppen'] as $g) {
            if (!isset($summe[$g['nr']]) || $g['je'] < 1 || $g['gew'] < 1) continue;
            $N = $g['betrag'] / $g['je'] * $faelle / max(1, $nenner); $b = (int)round($summe[$g['nr']] * $mal); $ab = static fn(float $a, float $e): int => (int)max(ceil($g['gew'] * (1 + $a / 100) * $N), $e * 100);
            $abw = self::abweichung($b / $N, $g['gew']);
            $aus[] = ['nr' => $g['nr'], 'name' => $g['name'], 'betrag' => $b, 'je' => (int)round($b / $N), 'gew' => $g['gew'], 'abw' => $abw, 'stufe' => self::gruppe($abw, $b, $s), 'ab' => $mal > 1 ? ['gelb' => $ab($s['gelb_abweichung'], $s['gelb_betrag']), 'rot' => $ab($s['abweichung'], $s['betrag']), 'ist' => $summe[$g['nr']]] : null];
        }
        return $aus;
    }
    /** Name einer Ziffer: Paket der Fachrichtung, sonst der Text aus der jüngsten Statistik */
    private static function namen(): \Closure {
        $g = new Gruppen(); $t = Regelwerk::vergleichBund('ziffern')['namen'] ?? [];
        foreach (Speicher::zeilen("SELECT z.ziffer, z.text, MAX(e.id) FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.bereich = 'ebm' AND z.text <> '' GROUP BY z.ziffer") as $z) $t[(string)$z['ziffer']] = (string)$z['text'];
        return static fn(string $z): string => ($n = $g->name('ebm', '', $z, $t[$z] ?? $t[substr($z, 0, 5)] ?? '', 90)) === 'Ziffer ' . $z ? '' : $n;
    }

    // ---- Kurz gesagt
    /** Ein Satz für Warnkasten und Zähler, ohne Beträge. @param array<string,mixed> $w aus stand() */
    public static function satz(array $w): string {
        $t = [];
        foreach (['rot', 'gelb'] as $s) {
            $z = array_column(array_filter($w['zeilen'], static fn(array $x): bool => $x['stufe'] === $s), 'z'); $g = array_column(array_filter($w['gruppen'], static fn(array $x): bool => $x['stufe'] === $s), 'name');
            $was = implode(' und ', array_filter([$z ? (count($z) === 1 ? 'Ziffer ' : 'Ziffern ') . implode(', ', array_slice($z, 0, 6)) . (count($z) > 6 ? ' und ' . (count($z) - 6) . ' weitere' : '') : '', $g ? 'Leistungsgruppe ' . implode(', ', $g) : '']));
            if ($was !== '') $t[] = ($s === 'rot' ? ($w['laufend'] ? 'Über der Schwelle am Quartalsende: ' : 'Über der Schwelle: ') : 'Kurz davor: ') . $was . '.';
        }
        return $t ? implode(' ', $t) : 'Erreicht keine der bekannten Schwellen.';
    }
}
