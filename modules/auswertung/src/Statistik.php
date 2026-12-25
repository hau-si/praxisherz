<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Geprüfte Summen eines Bereichs (ebm, hzv, goae). Gleiche Schlüssel sind schon zusammengezählt. */
final class Statistik {
    public const BEREICHE = ['ebm' => 'EBM', 'hzv' => 'HZV', 'goae' => 'Privat'];
    /** @var array<string, array{vertrag:string, ziffer:string, abr:string, text:string, anzahl:int, summe:int, punkte:int}> */
    public array $zeilen = [];
    /** @var array{arzt: array<string, array<string,int>>, benutzer: array<string, array<string,int>>} Kürzel → Schlüssel der Zeile → Anzahl */
    public array $anteile = ['arzt' => [], 'benutzer' => []];
    public int $gelesen = 0;
    private int $umfang = 0;

    /** @param list<string> $uebergangen Überschriften, die niemand kennt und die deshalb nicht gelesen wurden */
    public function __construct(public readonly string $bereich, public array $uebergangen = []) {}

    /** @param array<string,int> $arzt @param array<string,int> $benutzer */
    public function dazu(string $vertrag, string $ziffer, string $abr, string $text, int $anzahl, int $summe, array $arzt = [], array $benutzer = [], int $punkte = 0): void {
        $s = $vertrag . "\t" . $ziffer . "\t" . $abr;
        $z = $this->zeilen[$s] ?? ['vertrag' => $vertrag, 'ziffer' => $ziffer, 'abr' => $abr, 'text' => $text, 'anzahl' => 0, 'summe' => 0, 'punkte' => 0];
        $z['anzahl'] += $anzahl; $z['summe'] += $summe; $z['punkte'] += $punkte;
        if ($z['text'] === '') $z['text'] = $text;
        // Bis hierher rechnet PHP exakt mit ganzen Zahlen; so viel setzt keine Praxis um
        $this->umfang += abs($summe);
        if ($this->umfang > 1_000_000_000 * Zahl::EURO) throw new \InvalidArgumentException('Die Beträge in der Datei sind zu hoch für eine Praxis. Bitte die Datei in T2med neu ausgeben.');
        $this->zeilen[$s] = $z;
        foreach (['arzt' => $arzt, 'benutzer' => $benutzer] as $art => $liste) foreach ($liste as $wer => $n) if ($n > 0) $this->anteile[$art][(string)$wer][$s] = ($this->anteile[$art][(string)$wer][$s] ?? 0) + $n;
        $this->gelesen++;
    }
    public function summe(): int { return array_sum(array_column($this->zeilen, 'summe')); }

    /** Gleiche Zahlen ⇒ gleicher Wert, unabhängig von Reihenfolge, Spalten und Benutzern. */
    public function pruefwert(): string {
        $t = [];
        foreach ($this->zeilen as $s => $z) $t[] = $s . "\t" . $z['anzahl'] . "\t" . $z['summe'];
        sort($t, SORT_STRING);
        return hash('sha256', $this->bereich . "\n" . implode("\n", $t));
    }
}
