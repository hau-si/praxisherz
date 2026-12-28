<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Ein Quartal neben dem Quartal, mit dem es verglichen wird: je Bereich das Vorjahresquartal, sonst das Vorquartal, sonst keines; nur ganze Quartale kommen dafür in Frage.
 * Läuft das gewählte Quartal beim Ausgeben noch, stehen beide Zahlen da, aber ohne Prozent und nie als „weniger“.
 */
final class Vergleich {
    public const DIFFERENZ = 10;      // kleinere Unterschiede sind nie ein Hinweis
    /** @var array<string, array{jetzt:array<string,mixed>, vor:?array<string,mixed>, laufend:bool}> nur eingelesene Bereiche */
    public array $bereiche = [];
    /** @var list<array<string,mixed>> */
    public array $zeilen = [];
    /** @var array<string, array{jetzt:int, vor:?int}> „bereich\tvertrag“ → Zahl der Pauschalen (EBM) bzw. Arztkontakte (HZV) */
    public array $bezug = [];

    /** $art arzt|benutzer und $kuerzel: nur die Zahlen dieser Person (ohne Beträge). */
    public function __construct(public readonly string $quartal, public readonly Gruppen $gruppen, public readonly string $art = '', public readonly string $kuerzel = '') {
        foreach (array_keys(Statistik::BEREICHE) as $b) {
            $e = Einlesen::aktiv($quartal, $b);
            if ($e === null) continue;
            $vor = null;
            foreach ([4, 1] as $n) if ($vor === null) { $v = Einlesen::aktiv(Quartal::minus($quartal, $n), $b); if ($v !== null && (int)$v['voll'] === 1) $vor = $v; }
            // Diese Person steht in der früheren Datei gar nicht: kein Vergleich statt „alles neu“
            if ($vor !== null && $art !== '' && Speicher::zahl('SELECT COUNT(*) FROM anteile WHERE einlesung = ? AND art = ? AND kuerzel = ?', [$vor['id'], $art, $kuerzel]) === 0) $vor = null;
            $this->bereiche[$b] = ['jetzt' => $e, 'vor' => $vor, 'laufend' => (int)$e['voll'] !== 1];
        }
        $this->laden();
    }

    private function laden(): void {
        $sammeln = function (array $e): array {
            $aus = [];
            $sql = 'SELECT z.vertrag, z.ziffer, z.abr, z.text, COALESCE(a.anzahl, 0) AS anzahl, 0 AS summe FROM zeilen z LEFT JOIN anteile a ON a.einlesung = z.einlesung AND a.vertrag = z.vertrag AND a.ziffer = z.ziffer AND a.abr = z.abr AND a.art = ? AND a.kuerzel = ? WHERE z.einlesung = ?';
            foreach ($this->art === '' ? Preisliste::zeilen($e) : Speicher::zeilen($sql, [$this->art, $this->kuerzel, $e['id']]) as $z) $aus[$z['vertrag'] . "\t" . $z['ziffer'] . "\t" . $z['abr']] = $z;
            return $aus;
        };
        foreach ($this->bereiche as $b => $x) {
            $jetzt = $sammeln($x['jetzt']); $vor = $x['vor'] === null ? [] : $sammeln($x['vor']);
            // Datei neben Sicherung: Dort stehen freie Kürzel der Praxis zusammen in einer Zeile, sonst sähen sie wie „neu“ und „nicht mehr dabei“ aus
            if ($x['vor'] !== null && $x['vor']['quelle'] !== $x['jetzt']['quelle']) [$jetzt, $vor] = [Abgleich::zusammen($jetzt), Abgleich::zusammen($vor)];
            foreach ($jetzt + $vor as $s => $z) {
                $n = (int)($jetzt[$s]['anzahl'] ?? 0); $v = $x['vor'] === null ? null : (int)($vor[$s]['anzahl'] ?? 0);
                if ($n === 0 && (int)$v === 0) continue;
                $bezug = $this->gruppen->istBezug($b, (string)$z['vertrag'], $z['ziffer']);
                if ($bezug) {
                    $o = $this->bezug[$b . "\t" . $z['vertrag']] ?? ['jetzt' => 0, 'vor' => $v === null ? null : 0];
                    $this->bezug[$b . "\t" . $z['vertrag']] = ['jetzt' => $o['jetzt'] + $n, 'vor' => $v === null ? null : $o['vor'] + $v];
                }
                $this->zeilen[] = ['b' => $b, 'v' => $z['vertrag'], 'z' => $z['ziffer'], 'a' => $z['abr'], 'text' => (string)($jetzt[$s]['text'] ?? $z['text']), 'jetzt' => $n, 'vor' => $v, 'summe' => (int)($jetzt[$s]['summe'] ?? 0), 'summe_vor' => $v === null ? null : (int)($vor[$s]['summe'] ?? 0),
                    'art' => (string)($jetzt[$s]['art'] ?? ''), 't2' => (int)($jetzt[$s]['t2'] ?? 0), 'bezug' => $bezug, 'gruppe' => $this->gruppen->gruppe($b, $z['vertrag'], $z['ziffer']), 'laufend' => $x['laufend'], 'stark' => ''];
            }
        }
        [$schwelle, $mindest] = [Einst::schwelle() / 100, Einst::mindest()];
        foreach ($this->zeilen as &$z) $z['stark'] = $z['b'] === 'ebm' && $z['bezug'] ? '' : self::stark($z['jetzt'], $z['vor'], $z['bezug'] ? null : $this->bezugFuer($z), $z['b'] === 'hzv' && !$z['bezug'], $z['laufend'], $schwelle, $mindest);
        unset($z);
        usort($this->zeilen, static fn(array $a, array $b): int => [array_search($a['b'], array_keys(Statistik::BEREICHE), true), $a['v'], $a['z'], $a['a']] <=> [array_search($b['b'], array_keys(Statistik::BEREICHE), true), $b['v'], $b['z'], $b['a']]);
    }

    /** @return array{jetzt:int, vor:?int}|null null = es gibt keinen Bezug */
    public function bezugFuer(array $z): ?array {
        $x = $z['b'] === 'goae' ? null : ($this->bezug[$z['b'] . "\t" . $z['v']] ?? null);
        return $x !== null && $x['jetzt'] > 0 && ($x['vor'] ?? 0) > 0 ? $x : null;
    }

    /**
     * '' | mehr | weniger | neu | weg. Eine Änderung zählt nur, wenn die Anzahl selbst und die Anzahl je Bezug (Pauschalen bzw. Arztkontakte) sich in dieselbe Richtung und beide mindestens
     * um die Schwelle ändern. $noetig: ohne Bezug gar kein Hinweis (HZV).
     */
    public static function stark(int $jetzt, ?int $vor, ?array $bezug, bool $noetig, bool $laufend, float $schwelle, int $mindest): string {
        if ($vor === null || max($jetzt, $vor) < $mindest || abs($jetzt - $vor) < self::DIFFERENZ) return '';
        if ($vor === 0) return 'neu';
        if ($laufend) return $jetzt >= $vor * (1 + $schwelle) ? 'mehr' : '';
        if ($jetzt === 0) return 'weg';
        if ($bezug === null && $noetig) return '';
        $r = $jetzt / $vor - 1;
        if ($bezug !== null) {
            $je = ($jetzt / $bezug['jetzt']) / ($vor / $bezug['vor']) - 1;
            if (($je > 0) !== ($r > 0)) return '';
            if (abs($je) < abs($r)) $r = $je;
        }
        return abs($r) + 1e-9 < $schwelle ? '' : ($r > 0 ? 'mehr' : 'weniger');
    }

    /** Änderung der Anzahl als Text; '' ohne Vergleich, im laufenden Quartal oder bei neuen Ziffern. */
    public static function aenderung(array $z): string { return $z['vor'] === null || $z['vor'] === 0 || $z['laufend'] ? '' : Zahl::prozent($z['jetzt'] / $z['vor'] - 1); }

    /** Mit welchen Quartalen verglichen wird. @return list<string> */
    public function vorquartale(): array { return array_values(array_unique(array_filter(array_map(static fn(array $x): string => (string)($x['vor']['quartal'] ?? ''), $this->bereiche)))); }
    public function laufend(): bool { return in_array(true, array_column($this->bereiche, 'laufend'), true); }
    public function hatVergleich(): bool { return $this->vorquartale() !== []; }

    /** Kürzel, die in diesem Quartal vorkommen. @return list<string> */
    public static function kuerzel(string $q, string $art): array {
        return array_map('strval', array_column(Speicher::zeilen('SELECT a.kuerzel, SUM(a.anzahl) n FROM anteile a JOIN einlesungen e ON e.id = a.einlesung WHERE e.aktiv = 1 AND e.quartal = ? AND a.art = ? GROUP BY a.kuerzel ORDER BY n DESC, a.kuerzel', [$q, $art]), 'kuerzel'));
    }
    /** Anzahl je Arzt für eine oder mehrere Zeilen. @param list<array<string,mixed>> $zeilen @return list<array{name:string, jetzt:int, vor:?int}> */
    public function jeArzt(array $zeilen): array {
        $aus = []; $b = $zeilen[0]['b'] ?? '';
        if (in_array(Sicherung::EIGENE, array_column($zeilen, 'z'), true)) return [];      // zusammengezählt, je Arzt nicht vergleichbar
        // Fehlen die Spalten der Ärzte in einer der beiden Dateien, ist 0 keine Zahl, sondern eine Lücke: lieber nur die Summe
        $hat = fn(string $was): bool => ($e = $this->bereiche[$b][$was] ?? null) === null || Speicher::zahl("SELECT COUNT(*) FROM anteile WHERE einlesung = ? AND art = 'arzt'", [$e['id']]) > 0;
        if (!$hat('jetzt') || !$hat('vor')) return [];
        foreach ($zeilen as $z) foreach (['jetzt', 'vor'] as $was) {
            $e = $this->bereiche[$z['b']][$was] ?? null;
            if ($e === null) continue;
            foreach (Speicher::zeilen("SELECT kuerzel, anzahl FROM anteile WHERE einlesung = ? AND art = 'arzt' AND vertrag = ? AND ziffer = ? AND abr = ?", [$e['id'], $z['v'], $z['z'], $z['a']]) as $a) {
                $aus[$a['kuerzel']] ??= ['name' => Einst::name((string)$a['kuerzel']), 'jetzt' => 0, 'vor' => 0];
                $aus[$a['kuerzel']][$was] += (int)$a['anzahl'];
            }
        }
        if ($zeilen !== [] && ($this->bereiche[$zeilen[0]['b']]['vor'] ?? null) === null) foreach ($aus as &$x) $x['vor'] = null;
        unset($x);
        uasort($aus, static fn(array $a, array $b): int => $b['jetzt'] + (int)$b['vor'] <=> $a['jetzt'] + (int)$a['vor']);
        return array_values($aus);
    }

    /** Verlauf einer Ziffer über alle eingelesenen Quartale. @return list<array{quartal:string, anzahl:int, summe:int, art:string, voll:bool, stand:string}> */
    public static function verlauf(string $b, string $v, string $z, string $a): array {
        $r = array_map(Sicherung::mitStand(...), Speicher::zeilen('SELECT e.quartal, e.voll, e.stand, e.quelle, COALESCE(z.anzahl, 0) AS anzahl, COALESCE(z.summe, 0) AS summe, COALESCE(z.offen, 0) AS offen FROM einlesungen e LEFT JOIN zeilen z ON z.einlesung = e.id AND z.vertrag = ? AND z.ziffer = ? AND z.abr = ? WHERE e.aktiv = 1 AND e.bereich = ? ORDER BY e.quartal', [$v, $z, $a, $b]));
        // Freie Kürzel stehen in der Datei einzeln, aus der Sicherung nur zusammen: Quartale der anderen Quelle weglassen statt 0 zeigen
        if (Sicherung::ziffer($z) === Sicherung::EIGENE) $r = array_values(array_filter($r, static fn(array $x): bool => ($z === Sicherung::EIGENE) === ($x['quelle'] === 'sicherung')));
        return array_map(static fn(array $r): array => array_intersect_key(Preisliste::werten($b, (string)$r['quartal'], [['vertrag' => $v, 'ziffer' => $z] + $r])[0], ['summe' => 1, 'art' => 1]) + ['quartal' => $r['quartal'], 'anzahl' => (int)$r['anzahl'], 'voll' => (int)$r['voll'] === 1, 'stand' => $r['stand']], $r);
    }
    public function finde(string $b, string $v, string $z, string $a): ?array {
        foreach ($this->zeilen as $x) if ($x['b'] === $b && $x['v'] === $v && $x['z'] === $z && $x['a'] === $a) return $x;
        return null;
    }
}
