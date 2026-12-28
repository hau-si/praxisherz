<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Voraussetzungen der Vorhaltepauschale, die sich an Ziffern messen: bei welchen Kassenpatienten steht in diesem Quartal noch keine davon? Die Ziffern kommen aus dem Regelstand, es gibt keine zweite Liste.
 * Eine Rechnung für Zahl (Zuschläge) und Liste (Ziffern suchen), damit beide immer gleich sind. Patienten in der HZV zählen nicht mit.
 */
final class Voraussetzungen {
    /** @var array<int, array<string,mixed>> */
    public array $liste = [];
    /** @var array<string, list<int>> */
    private array $gemerkt = [];
    /** @var array<string, list<int>> dasselbe ohne nicht benutzte Ziffern */
    private array $benutzt = [];
    private array $vorher;
    /** @var array<string,true> bei uns nicht benutzt */
    private array $aus;

    private function __construct(private string $q, array $kriterien) {
        foreach ($kriterien as $x) if (!isset($x['art']) && ($x['ziffern'] ?? [])) $this->liste[(int)$x['nr']] = $x;
        $this->aus = array_fill_keys(array_map('strval', array_keys(ZifferAus::alle())), true); $this->vorher = array_map(static fn(int $i): string => Quartal::minus($q, $i), range(1, 4));
    }
    /** null = für dieses Quartal kein Regelstand */
    public static function fuer(string $q): ?self {
        $s = Regelstand::kv($q); if ($s === null || !($s->daten['kriterien'] ?? [])) return null;
        $v = new self($q, $s->daten['kriterien']); return $v->liste ? $v : null;
    }
    /** Zu welchen Voraussetzungen zählt diese Ziffer? @return list<int> */
    public function nummern(string $z): array {
        if (isset($this->gemerkt[$z])) return $this->gemerkt[$z];
        $aus = []; $w = new Zaehler([['ziffer' => $z, 'anzahl' => 1, 'summe' => 0]]);
        foreach ($this->liste as $nr => $x) if ($w->n($x['ziffern']) > 0) $aus[] = $nr;
        return $this->gemerkt[$z] = $aus;
    }
    /**
     * @param array<string,mixed> $p gelieferter Patient @param list<array<string,mixed>> $fragen alle Fragen dieses Quartals, auch erledigte
     * @return array<int, array{da:bool, zuletzt:string, oft:int, moeglich:bool}> nur Voraussetzungen, zu denen er in Frage kommt: früher abgerechnet (vier Quartale) oder laut einer Regel möglich
     */
    public function patient(array $p, array $fragen): array {
        if (($x = $this->abgerechnet($p)) === null) return [];
        [$ziffern, $jetzt, $da] = $x; $moeglich = $this->moeglich($fragen); $aus = $frueher = [];
        foreach ($ziffern as $z => $y) foreach ($this->zu([(string)$z]) as $nr => $_) { $frueher[$nr]['q'] = ($frueher[$nr]['q'] ?? []) + $y['q']; $frueher[$nr]['tag'] = max($frueher[$nr]['tag'] ?? '', $y['tag']); }
        foreach (self::offen($frueher, $jetzt, $moeglich) as $nr => $_) $aus[$nr] = ['da' => $da, 'zuletzt' => $frueher[$nr]['tag'] ?? '', 'oft' => count($frueher[$nr]['q'] ?? []), 'moeglich' => isset($moeglich[$nr])];
        return $aus;
    }
    /** Was dafür schon abgerechnet ist; hängt nur an der Lieferung und den Kriterien. @return ?array{0:array<array-key, array{q:array<string,true>, tag:string}>, 1:array<int,true>, 2:bool} Ziffern von früher, Voraussetzungen in diesem Quartal, war in diesem Quartal da; null = zählt nicht mit */
    public function abgerechnet(array $p): ?array {
        if (Patienten::vertrag($p) !== '') return null;
        $jetzt = $frueher = []; $da = $kv = false;
        foreach ($p['faelle'] as $f) {
            $ist = $f['q'] === $this->q; if (!$ist && !in_array($f['q'], $this->vorher, true)) continue;
            foreach ($f['l'] as $e) {
                if ($ist) $da = true;
                if ($f['b'] !== 'ebm' || isset($f['raus'])) continue;
                $kv = true; foreach ($e[2] as $z) if ($l = $this->nummern((string)$z)) { if ($ist) foreach ($l as $nr) $jetzt[$nr] = true; else { $frueher[$z]['q'][$f['q']] = true; $frueher[$z]['tag'] = max($frueher[$z]['tag'] ?? '', $e[0]); } }
            }
        }
        return $kv ? [$frueher, $jetzt, $da] : null;
    }
    /** Voraussetzungen zu Ziffern von früher, ohne die, die hier nicht mehr benutzt werden. @param list<string> $ziffern @return array<int,true> */
    public function zu(array $ziffern): array { $l = []; foreach ($ziffern as $z) foreach ($this->benutzt[$z] ??= ZifferAus::ist($this->aus, 'ebm', '', $z) ? [] : $this->nummern($z) as $nr) $l[$nr] = true; return $l; }
    /** Für diese Voraussetzungen kommt er in Frage und hat in diesem Quartal noch keine Ziffer dazu. @return array<int,mixed> */
    public static function offen(array $frueher, array $jetzt, array $moeglich): array { return array_diff_key($frueher + $moeglich, $jetzt); }
    /** @param list<array<string,mixed>> $fragen @return array<int,true> laut einer Regel möglich */
    public function moeglich(array $fragen): array {
        $moeglich = []; foreach ($fragen as $h) if (!str_starts_with($h['kennung'], 'neu-')) foreach ($h['ziffern'] as $z) foreach ($this->nummern((string)$z) as $nr) $moeglich[$nr] = true;
        return $moeglich;
    }
    /** Alle Patienten zu einer Voraussetzung: wer in diesem Quartal schon da war, dann wer sie früher oft hatte, dann laut Regeln möglich. Auch, wer nicht mehr bei der Praxis ist; das trennt die Seite (Auslassen). @return list<array{kennung:string, nr:string, da:bool, zuletzt:string, oft:int, moeglich:bool}> */
    public function finden(\PraxisherzModul $k, int $nr): array {
        $t = Patienten::treffer($k, $this->q); $aus = [];
        foreach (Patienten::jeder($k) as $n => $p) if ($x = $this->patient($p, array_merge($t[$n]['alle'] ?? [], $t[$n]['fertig'] ?? []))[$nr] ?? null) $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr']] + $x;
        usort($aus, static fn(array $a, array $b): int => [$b['da'], $b['oft'], $b['zuletzt'], $a['nr']] <=> [$a['da'], $a['oft'], $a['zuletzt'], $b['nr']]);
        return $aus;
    }
}
