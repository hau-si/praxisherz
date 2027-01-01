<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Ein Patient ohne HZV: Was wurde über die KV abgerechnet, und was wäre es über einen Vertrag der HZV gewesen? Gerechnet wird beim Ansehen aus dem letzten Stand, gespeichert wird nichts. Grundsätze:
 * - Dieselben Leistungen, dieselben Quartale, auf beiden Seiten die heutigen Beträge, beide vor Abzug der Verwaltungskosten. Es ist eine Schätzung, nie eine Aufforderung: Die Teilnahme ist freiwillig.
 * - Welche Ziffer wohin gehört, sagt der Ziffernkranz des Vertrags, was sie bringt, Preisliste und Rechnung. Hier steht weder ein Vertrag noch eine Ziffer noch ein Betrag.
 * - Im Zweifel zulasten der HZV: Was der Kranz offen lässt oder wofür ein Betrag fehlt, zählt dort nicht und steht unter „offen“. Nie steht eine Lücke als 0 € da.
 * - Den Vertrag der Kasse kennt die Lieferung nicht, deshalb rechnet fuer() jeden Vertrag der Praxis.
 */
final class HzvVergleich {
    /** So viele ganze Quartale, höchstens; gezählt wird ab dem ersten mit einem Fall */
    public const QUARTALE = 4;
    /** Was die KV je Fall zusetzt; alles andere hängt an einzelnen Leistungen oder an der ganzen Praxis */
    private const JE_BASIS = ['grund', 'zuschlag', 'fest'], JE_FALL = ['je_fall', 'labor', 'napa', 'sicherstellung'];
    /** @var array<string,array<string,mixed>> Vertrag → Paket, Kranz, Schreibweisen, was ein Posten schon bezahlt */
    private array $vertraege = [];
    /** Regelstand der HZV ohne Anteile der ganzen Praxis: Ob eine Obergrenze greift, lässt sich an einem Patienten nicht sehen */
    private ?array $stand; private ?array $kv; private array $angaben; private array $chroniker; private array $jeFall; private Gruppen $g;
    /** @var array<string,?int> */
    private array $preis = [];

    public static function zu(): self { return Merken::je('hzv-vergleich', static fn(): self => new self(Quartal::laufend())); }
    private function __construct(private readonly string $q) {
        $land = (string)Einst::land(); $fach = (string)Einst::fach(); $this->g = new Gruppen(); $this->stand = Regelstand::hzv($q)?->daten; $this->kv = Regelstand::kv($q)?->daten; $this->angaben = Angaben::dauerhaft($q);
        $this->chroniker = ($p = Patienten::paket()) === null ? [] : Regelwerk::suche($p, 'chroniker')['ebm'];
        foreach ($this->stand === null ? [] : Einst::geltend($q) as $v) {
            $d = Pakete::zum(Pakete::reihe('hzv', $fach, $land, $v), $q); $kranz = Pakete::kranz($land, $v, $q);
            if ($d === null || !isset($this->stand['vertraege'][$v]) || !($kranz['ziffern'] ?? [])) continue;      // ohne Ziffernkranz lässt sich nichts zuordnen
            $info = $gedeckt = []; foreach ($d['ziffern'] ?? [] as $z => $x) $info[Gruppen::schluessel('hzv', (string)$z)] = $x;
            foreach ($d['posten'] ?? [] as $p) foreach ([...isset($p['ziffer']) && $p['ziffer'] !== '' ? [$p['ziffer']] : [], ...$p['art'] === 'je' && (is_string($p['betrag'] ?? null) || ($p['ohne_betrag'] ?? false)) ? $p['zaehler'] : []] as $z) $gedeckt[Gruppen::schluessel('hzv', (string)$z)] = true;
            foreach ($this->stand['vertraege'][$v]['posten'] as &$p) unset($p['anteil']);
            unset($p); $this->vertraege[$v] = ['kranz' => $kranz['ziffern'], 'info' => $info, 'gedeckt' => $gedeckt, 'alt' => $q > min($d['geprueft_bis'], $kranz['geprueft_bis'])];
        }
        $this->jeFall = $this->vertraege ? $this->zuschlaege() : ['basis' => [], 'fall' => 0, 'q' => ''];
    }
    public function da(): bool { return $this->vertraege !== []; }

    /** Warum es zu diesem Patienten keinen Vergleich gibt; '' = es gibt einen. @param array<string,mixed> $p Patient der Lieferung */
    public function grund(array $p): string {
        if (!$this->da()) return 'vertrag';
        foreach ($p['hzv'] ?? [] as $x) if ($x[1] !== 'vertretung') return 'eingeschrieben';
        foreach ([...array_map(static fn(array $x): array => [$x[0], $x[1] === 'vertretung' ? $x[2] : ''], $p['hzv'] ?? []), ...$p['fremd'] ?? []] as [, $wann]) if ($wann >= Quartal::minus($this->q, 1)) return 'woanders';
        if (($p['kasse_hzv'] ?? null) === false) return 'kasse';
        return Auslassen::grund((string)$p['nr']) !== '' ? 'weg' : ($this->quartale($p) ? '' : 'kv');
    }
    /** Ganze Quartale ab dem ersten Fall der KV; gab es noch keins, das laufende. @return list<string> */
    private function quartale(array $p): array {
        $da = []; foreach ($p['faelle'] as $f) if (self::zaehlt($f)) $da[$f['q']] = true;
        $l = array_map(fn(int $i): string => Quartal::minus($this->q, $i), range(self::QUARTALE, 1)); $erst = $da ? min(array_map(strval(...), array_keys($da))) : '9'; $l = array_values(array_filter($l, static fn(string $q): bool => $q >= $erst));
        return $l ?: (isset($da[$this->q]) ? [$this->q] : []);
    }
    /** Nur Fälle mit eigenem Schein: Überweisung, Vertretung und Notfall kämen auch bei Eingeschriebenen über die KV */
    private static function zaehlt(array $f): bool { return $f['b'] === 'ebm' && !isset($f['raus']) && ($f['schein'] ?? 'eigen') === 'eigen'; }

    /**
     * @param array<string,mixed> $p Patient der Lieferung, grund() ist ''
     * @return array{quartale:list<string>, laufend:bool, kontakte:int, chroniker:int, kv:int, leistungen:int, je_fall:int, ohne:list<string>, vertraege:array<string,array{name:string, summe:int, mehr:int, posten:list<array{name:string, n:int, betrag:int}>, bleibt:int, drin:list<string>, offen:list<string>, fragen:list<string>, alt:bool}>}
     * kv = was über die KV abgerechnet ist; summe = HZV und was daneben weiter über die KV läuft; mehr = Unterschied; ohne = Ziffern der KV ohne bekannten Betrag
     */
    public function fuer(array $p, ?int $alter): array {
        $qs = $this->quartale($p); $zahl = $tage = $je = []; $kontakte = $chroniker = $fall = 0;
        foreach ($qs as $q) {
            $l = []; foreach ($p['faelle'] as $f) if ($f['q'] === $q && self::zaehlt($f)) foreach ($f['l'] as $e) foreach ($e[2] as $z) { $z = (string)$z; $l[$z] = ($l[$z] ?? 0) + 1; $tage[$z][$e[0]] = true; }
            if (!$l) continue;
            $n = new Zaehler(array_map(static fn(string $z, int $a): array => ['ziffer' => $z, 'anzahl' => $a, 'summe' => 0], array_map(strval(...), array_keys($l)), $l)); $basis = 0;
            foreach (['VP', 'VS', 'VF'] as $b) if ($this->kv !== null && $n->n($this->kv['faelle'][$b]) > 0) { $fall += $this->jeFall['basis'][$b] ?? 0; $basis = 1; }
            if ($basis === 1) $fall += $this->jeFall['fall'];
            $kontakte += $da = $this->kv === null ? 1 : $basis;
            if ($da === 1 && array_filter(array_keys($l), fn(int|string $z): bool => isset($this->chroniker[Patientenhinweise::norm((string)$z, 'ebm')]))) $chroniker++;
            foreach ($l as $z => $a) { $zahl[$z] = ($zahl[$z] ?? 0) + $a; $je[$z] = ($je[$z] ?? 0) + 1; }
        }
        $wert = $ohne = []; $leistungen = 0; ksort($zahl);
        foreach ($zahl as $z => $n) if (($x = $this->kvPreis((string)$z)) === null) $ohne[] = (string)$z; else $leistungen += $wert[$z] = $n * $x;
        $kv = $leistungen + $fall; $aus = ['quartale' => $qs, 'laufend' => $qs === [$this->q], 'kontakte' => $kontakte, 'chroniker' => $chroniker, 'kv' => $kv, 'leistungen' => $leistungen, 'je_fall' => $fall, 'ohne' => $ohne, 'vertraege' => []];

        // ---- Je Vertrag: Ziffern umsetzen, dann Preisliste und Rechnung wie bei einer Statistik
        $a = $this->angaben; $zeilen = $teile = [];
        foreach ($this->vertraege as $v => $x) {
            $s = $this->stand['vertraege'][$v]; $neu = []; $t = ['bleibt' => 0, 'drin' => [], 'offen' => []]; $ist = array_map(static fn(string $z): string => Gruppen::schluessel('hzv', $z), $s['chroniker']);
            foreach ($zahl as $z => $n) {
                $z = (string)$z; $k = $x['kranz'][strtoupper($z)] ?? $x['kranz'][Patientenhinweise::norm($z, 'ebm')] ?? null;
                if ($k === null) { $t['bleibt'] += $wert[$z] ?? 0; continue; }
                if (isset($k['unklar']) || isset($k['strittig']) || is_array($k['hzv'] ?? null)) { $t['offen'][] = $z; continue; }
                if ($k['art'] !== 'einzel' || in_array($h = Gruppen::schluessel('hzv', (string)$k['hzv']), $ist, true)) { $t['drin'][] = $z; continue; }
                $neu[$h] ??= [(string)$k['hzv'], 0]; $neu[$h][1] += match ($x['info'][$h]['je'] ?? '') { 'jahr' => 1, 'quartal' => $je[$z], 'tag' => count($tage[$z]), default => $n };
            }
            foreach ($neu as $h => [$z, $n]) if (($x['info'][$h]['je'] ?? '') === 'jahr') $neu[$h][1] = 1;
            if ($s['chroniker'] && $chroniker > 0) $neu[$ist[0]] = [$s['chroniker'][0], $chroniker];
            $neu += [Gruppen::schluessel('hzv', $s['kontakte'][0] ?? '0') => [$s['kontakte'][0] ?? '0', $kontakte]]; $teile[$v] = $t;
            foreach ($neu as [$z, $n]) $zeilen[] = ['vertrag' => $v, 'ziffer' => $z, 'abr' => '', 'text' => '', 'anzahl' => $n, 'summe' => 0, 'punkte' => 0, 'offen' => $n];
            $a["e.$v"] = count($qs); $a["c.$v"] = $chroniker; [$stufen, $i] = [Rechnung::stufen($s), 0];
            if (!$stufen) $a["k.$v"] = $kontakte; else { [$hier, $teile[$v]['stufe']] = self::stufe($s, $alter); foreach ($stufen as $y) $a['k' . ++$i . ".$v"] = $y === $hier ? $kontakte : 0; }
        }
        $zeilen = Preisliste::werten('hzv', $this->q, $zeilen); $je = [];
        foreach ($zeilen as &$z) {
            $v = $z['vertrag']; $h = Gruppen::schluessel('hzv', $z['ziffer']); $x = $this->vertraege[$v]; $kontakt = in_array($h, array_map(static fn(string $y): string => Gruppen::schluessel('hzv', $y), [...$this->stand['vertraege'][$v]['kontakte'], '0']), true);
            if ($z['offen'] > 0 && !$z['dazu'] && !$kontakt && !isset($x['gedeckt'][$h])) { if (($w = $this->hzvPreis($v, $z['ziffer'], $x['info'][$h] ?? [])) === null) $teile[$v]['offen'][] = 'HZV ' . $z['ziffer']; else $z['summe'] = $z['anzahl'] * $w; }
            if ($z['summe'] !== 0) $je[$v][] = ['name' => $this->g->name('hzv', $v, $z['ziffer'], ''), 'n' => $z['anzahl'], 'betrag' => $z['summe']];
        }
        unset($z); $r = Rechnung::rechnen(['quartal' => $this->q, 'kv' => null, 'hzv' => $this->stand, 'ebm' => null, 'hzv_zeilen' => $zeilen, 'a' => $a, 'eigene' => Angaben::eigene()])['hzv']['vertraege'] ?? [];
        foreach ($teile as $v => $t) {
            $e = $r[$v]; $posten = [...array_map(static fn(array $y): array => ['name' => $y['name'], 'n' => $y['n'] ?? 0, 'betrag' => $y['betrag']], $e['posten']), ...$je[$v] ?? []]; $fragen = array_merge([], ...array_column($e['fehlt'], 'fuer'), ...array_column($e['fragen'], 'fuer'));
            if (($t['stufe'] ?? '') !== '') $fragen[] = $t['stufe'];
            $summe = array_sum(array_column($posten, 'betrag')) + $t['bleibt']; usort($posten, static fn(array $y, array $z): int => $z['betrag'] <=> $y['betrag']);
            $aus['vertraege'][$v] = ['name' => $this->stand['vertraege'][$v]['name'], 'summe' => $summe, 'mehr' => $summe - $kv, 'posten' => $posten, 'bleibt' => $t['bleibt'], 'drin' => $t['drin'], 'offen' => $t['offen'], 'fragen' => array_values(array_unique($fragen)), 'alt' => $this->vertraege[$v]['alt']];
        }
        return $aus;
    }
    /** Kleinster und größter Unterschied über alle Verträge. @return array{0:int, 1:int} */
    public static function spanne(array $e): array { $l = array_column($e['vertraege'], 'mehr'); return [min($l), max($l)]; }

    private function kvPreis(string $z): ?int { return array_key_exists($z, $this->preis) ? $this->preis[$z] : $this->preis[$z] = Preise::ziffer('ebm', $z) ?? Preise::ziffer('ebm', Patientenhinweise::norm($z, 'ebm')); }
    /** Durchschnitt aus der eigenen Statistik, sonst der Betrag im Paket; gestaffelte Beträge kennt nur die Rechnung */
    private function hzvPreis(string $v, string $z, array $info): ?int {
        return $this->preis["$v|$z"] ??= Preise::ziffer('hzv', $z, $v) ?? (is_int($info['betrag'] ?? null) || is_float($info['betrag'] ?? null) ? (int)round($info['betrag'] * Zahl::EURO) : null);
    }
    /** Altersstufe der Grundpauschale. Hängt sie an etwas anderem oder fehlt das Alter, gilt der kleinste Betrag, und ein Satz sagt es. @return array{0:string, 1:string} */
    private static function stufe(array $vertrag, ?int $alter): array {
        $l = []; foreach ($vertrag['posten'] as $p) if ($p['art'] === 'k' && is_array($p['betrag'])) { $l = $p['betrag']; break; }
        foreach ($alter === null ? [] : array_keys($l) as $n) if (preg_match('/^(?:(\d+) bis (\d+)|ab (\d+)|bis (\d+)) Jahre$/D', (string)$n, $m, PREG_UNMATCHED_AS_NULL) === 1 && $alter >= (int)($m[1] ?? $m[3] ?? 0) && $alter <= (int)($m[2] ?? $m[4] ?? 999)) return [(string)$n, ''];
        asort($l); return [$n = (string)array_key_first($l), 'Grundpauschale mit dem kleinsten Betrag gerechnet (' . $n . ')'];
    }
    /** Zuschläge der KV je Fall, wie sie das neueste ganze Quartal dieser Praxis ergibt: je Art der Pauschale und je Fall, in Milliardstel Euro. @return array{basis:array<string,int>, fall:int, q:string} */
    private function zuschlaege(): array {
        foreach (range(1, self::QUARTALE) as $i) {
            $z = Zuschlaege::zu($q = Quartal::minus($this->q, $i)); $e = $z->ergebnis['kv']; if ($e === null || $z->laufend()) continue;
            $n = ['VP' => $e['faelle']['vp'], 'VS' => $e['faelle']['vs'], 'VF' => $e['faelle']['vf']]; if (array_sum($n) === 0) continue;
            $betrag = $e['da']; foreach ($e['posten'] as $p) $betrag[$p['id']] = ($betrag[$p['id']] ?? 0) + $p['betrag'];
            $je = ['VP' => 0, 'VS' => 0, 'VF' => 0]; $fall = 0;
            foreach ($z->kv->daten['posten'] as $p) { $b = $betrag[$p['id']] ?? 0; if (in_array($p['art'], self::JE_BASIS, true) && $n[$p['basis']] > 0) $je[$p['basis']] += intdiv($b, $n[$p['basis']]); elseif (in_array($p['art'], self::JE_FALL, true)) $fall += $b; }
            return ['basis' => $je, 'fall' => intdiv($fall, array_sum($n)), 'q' => $q];
        }
        return ['basis' => [], 'fall' => 0, 'q' => ''];
    }
    /** Quartal, aus dem die Zuschläge der KV stammen; '' = nicht bekannt, dann fehlen sie */
    public function zuschlaegeAus(): string { return $this->jeFall['q']; }
}
