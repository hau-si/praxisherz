<?php
declare(strict_types=1);
// Erfundene PDFs im Aufbau der Prüfungsstelle Ärzte Bayern: Häufigkeitsstatistik (HW0021) und Gesamtübersicht (HW0024). Alle Zahlen, Namen und Nummern sind ausgedacht;
// die Werte der Prüfgruppe sind keine echten. Gerechnet wie die Datei selbst (Spalten 3, 5, 8, 9, 11 aus den anderen), damit die Gegenproben aufgehen.
use PraxisherzAuswertung\Pdf;

const AW_FAELLE = ['Kurativ' => 1040, 'Mutterschaftsvorsorge' => null, 'Früherkennung' => 212, 'Sonstige Hilfen' => null, 'Impfungen' => 96];
/** Leistungsgruppe → [Name, Fallzahl, Zeilen: Ziffer, Häufigkeit, Wert in Cent, Fälle, gewichtete Abweichung in %, Ansatz der Prüfgruppe, Praxen in %]. null = steht nicht in der Datei */
const AW_HAEUFIG = [
    '10' => ['Grundleistungen', 'Kurativ', [['03001', 18, 2794, 18, 12.5, 2.9, 96.1], ['03003', 402, 1539, 402, 4.25, 38.4, 99.2], ['03004', 421, 1911, 421, 9.8, 37.7, 99.3], ['03005', 199, 2561, 199, -6.4, 21.6, 99.1],
        ['03220', 612, 1610, 612, 21.4, 47.9, 98.8], ['03220H', 14, 1610, 14, -44.8, 2.8, 41.2], ['03230', 512, 1586, 398, 212.35, 28.6, 97.4], ['03230V', 6, 1586, 6, -71.2, 1.7, 22.5], ['03362', 58, 2404, 58, 155.1, 5.4, 81.6], ['03360', 62, 1512, 62, 38.0, 4.1, 79.9]]],
    '20' => ['Besuche/Visiten', 'Kurativ', [['01410', 64, 2627, 41, -18.6, 5.2, 93.3], ['01413', 120, 1326, 44, -35.5, 6.6, 74.4], ['01415', 3, 6766, 3, null, null, null]]],
    '30' => ['Sonderleistungen', 'Kurativ', [['03321', 34, 2455, 34, 260.4, 1.1, 31.7], ['03324', 77, 707, 77, 41.2, 4.9, 88.0], ['35100', 142, 2392, 131, 240.6, 3.6, 62.3], ['35110', 87, 2392, 74, 183.5, 3.9, 61.1], ['33012', 22, 936, 22, -60.3, 5.0, 58.6]]],
    '40/1' => ['DMP Leistungen', 'Kurativ', [['92201F', 71, 1550, 71, -9.1, 8.0, 88.8]]], '40/2' => ['DMP Leistungen, Folge', 'Kurativ', [['92202E', 12, 2000, 12, 3.3, 1.2, 40.4]]],
    '45/_' => ['Ausnahmeziffern', 'Kurativ', [['32005', 4, 1200, 4, -20.0, 1.0, 30.0]]],
    '50' => ['Früherkennung', 'Früherkennung', [['01732', 96, 4021, 96, -22.9, 58.3, 97.7], ['01745', 58, 3202, 58, 8.6, 25.4, 71.5], ['01746', 24, 2589, 24, -12.0, 11.9, 69.4], ['01740', 8, 1475, 8, -51.5, 7.7, 82.2]]],
    '60' => ['Impfungen', 'Impfungen', [['89111', 71, 1000, 71, 14.4, 60.6, 96.6], ['89112', 25, 1000, 25, -30.1, 34.8, 90.9]]],
];
/** Leistungsgruppe → [Name, Beträge AG1–AG4 in Cent, Wert der Prüfgruppe, gewichtet]; nur Prüfgruppe: Beträge null */
const AW_GRUPPEN = [
    '10' => ['Grundleistungen', [61000, 1180400, 1395150, 1202250], 3410, 3522], '20' => ['Besuche/Visiten', [null, 9020, 84100, 281300], 402, 511], '25' => ['Allgemeine Leistungen', [1200, 40150, 61080, 33310], 171, 158],
    '30' => ['Sonderleistungen', [2100, 498300, 410200, 141300], 560, 601], '35' => ['Phys.-med. Leistungen', null, 88, null], '40' => ['DMP Leistungen', [null, 21400, 71300, 41350], 150, 147],
];

final class AwBogen {
    public Pdf $p; private float $y = 0;
    public function __construct(private string $kennung, private string $titel, private int $von, private string $quartal, private array $statt = []) { $this->p = new Pdf(); }
    public function t(float $x, string $s, bool $rechts = false): void { $s = strtr($s, $this->statt); if ($s !== '') $this->p->text($rechts ? $x - Pdf::breite($s, 6) : $x, $this->y, $s, 6); }
    public function runter(float $n = 9): void { $this->y -= $n; }
    public function seite(int $nr, array $faelle = []): void {
        if ($nr > 1) $this->p->neueSeite();
        $this->y = 570; $this->t(30, $this->titel); $this->runter(16);
        $faelle = array_map(null, array_keys($faelle), $faelle);
        foreach ([['Prüfgruppe', '7777', 'Fachärzte für Allgemeinmedizin, Allgemeinärzte, Praktische Ärzte und hausärztliche Internisten', ''], ['BSNR', '999999900', '', ''], ['Quartal', $this->quartal, 'Praxis', ''], ['Kassenart', 'GKV', 'Dr. med. Erika Beispiel', 'Datum  28.10.2026'], ['Behandlungsart', 'ambulant', 'Musterstraße 1, 99999 Musterhausen', "Seite  $nr von $this->von"]] as $i => [$a, $b, $c, $d]) {
            $this->t(30, $a); $this->t(95, $b); $this->t(170, $c); if (isset($faelle[$i])) { $this->t(520, $faelle[$i][0]); $this->t(640, $faelle[$i][1] === null ? '' : number_format($faelle[$i][1], 0, ',', '.'), true); } $this->t(700, $d); $this->runter();
        }
        $this->runter();
    }
    public function fuss(): void { $this->y = 40; $this->t(30, 'Prüfungsstelle Ärzte Bayern'); $this->t(400, $this->kennung); $this->t(720, 'Programmversion 2.0'); }
}
function aw_z(?int $h): string { return $h === null ? '' : number_format($h / 100, 2, ',', '.'); }

/** @param array{zeilen?:array, faelle?:array, je_seite?:int, summe?:array<string,int>, cent?:array<string,int>, statt?:array<string,string>, ohne_seite?:int} $o */
function aw_hw0021(string $quartal = '2/2026', array $o = []): string {
    $daten = $o['zeilen'] ?? AW_HAEUFIG; $faelle = $o['faelle'] ?? AW_FAELLE; $x = [100, 146, 204, 252, 302, 350, 402, 456, 508, 566, 640, 710]; $liste = [];
    foreach ($daten as $nr => [$name, $art, $zeilen]) {
        $n = $b = 0; $N = $faelle[$art];
        foreach ($zeilen as [$z, $h, $wert, $mit, $abw, $pga, $praxen]) {
            $betrag = $h * $wert; $je = $betrag / $N; $n += $h; $b += $betrag;
            $liste[] = ['z', $z, [number_format($h, 0, ',', '.'), aw_z($wert), aw_z($betrag), aw_z((int)round($je)), $abw === null ? '' : aw_z((int)round($je / (1 + $abw / 100))), number_format($mit, 0, ',', '.'), aw_z((int)round($h / $mit * 100)), aw_z((int)round($mit / $N * 10000)), aw_z($pga === null ? null : (int)round($pga * 100)), aw_z((int)round($h / $N * 10000)), aw_z($abw === null ? null : (int)round($abw * 100)), aw_z($praxen === null ? null : (int)round($praxen * 100))]];
        }
        $liste[] = ['g', "LSTGR $nr $name"]; $summe = ['s', 'Summe ' . count($zeilen), number_format($n + ($o['summe'][$nr] ?? 0), 0, ',', '.'), aw_z($b + ($o['cent'][$nr] ?? 0)), aw_z((int)round($b / $N))]; $liste[] = $summe;      // hinter „Summe“ steht die Zahl der Ziffern
        if ((string)$nr === '20') { $liste[] = ['g', 'Leistungen Kurativ (10 - 20 ohne WiBo)']; $liste[] = $summe; }                              // Zwischensummen über mehrere Gruppen, wie in der Datei
        if ((string)$nr === '40/2') { $liste[] = ['g', 'Gesamt DMP']; $liste[] = $summe; }
    }
    $seiten = array_chunk($liste, $o['je_seite'] ?? 13); $s = new AwBogen('HW0021', 'Häufigkeitsstatistik', count($seiten) + 1, $quartal, $o['statt'] ?? []);
    $s->seite(1, $faelle); $s->t(30, 'In der Liste wurden die Abrechnungsdaten von folgenden Personen ausgewertet:'); $s->runter(18); $s->t(40, '999999900 Dr. Erika Beispiel'); $s->fuss();
    foreach ($seiten as $i => $teil) {
        if (($o['ohne_seite'] ?? 0) === $i + 2) continue;
        $s->seite($i + 2, $faelle);
        foreach ([['1 GOP', '2 Häufigkeit', '3 Wert GOP', '4 Gesamtbetrag', '5 € je Fall', '6 € je Fall PG', '7 Ansatz in', '8 Leistungen', '9 Ansatz in %', '10 Ansatz in %', '11 Häufigkeit 100', '12 Abweichung', '13 Ansatz bei'], ['', 'Praxis (PG)', 'in €', 'in €', 'Praxis (PG)', '', 'Fällen', 'je Fall', 'FZ Praxis', 'FZ PG', 'Fälle Praxis', 'in %', 'Praxen in %']] as $kopf) { $s->t(30, $kopf[0]); foreach (array_slice($kopf, 1) as $j => $k) $s->t($x[$j] + 14, $k, true); $s->runter(); }
        $s->runter();
        foreach ($teil as $l) {
            if ($l[0] === 'z') { $s->t(30, $l[1]); foreach ($l[2] as $j => $w) $s->t($x[$j] + ($i % 2) * 3, $w, true); }
            elseif ($l[0] === 'g') $s->t(120, $l[1]);
            else { $s->t(30, $l[1]); $s->t($x[0], $l[2], true); $s->t($x[2], $l[3], true); $s->t($x[3], $l[4], true); }
            $s->runter(18);
        }
        $s->runter(); $s->t(30, 'Erläuterungen/ Berechnungsweise:'); $s->runter(); $s->t(30, 'Spalte 3 = Wert von Spalte 4 dividiert durch den Wert von Spalte 2'); $s->t(400, 'Spalte 11 = Wert von Spalte 2 dividiert durch die Fallzahl x 100'); $s->fuss();
    }
    return $s->p->ausgabe('Muster');
}

/** @param array{gruppen?:array, statt?:array<string,string>, alter?:list<int>, summe?:int} $o */
function aw_hw0024(string $quartal = '2/2026', array $o = []): string {
    $daten = $o['gruppen'] ?? AW_GRUPPEN; $alter = $o['alter'] ?? [62, 388, 372, 218]; $N = array_sum($alter); $x = [200, 260, 320, 380, 450, 520, 570, 630, 690, 750];
    $s = new AwBogen('HW0024', 'Gesamtübersicht', 3, $quartal, $o['statt'] ?? []); $s->seite(1); $s->t(40, '999999900 Dr. Erika Beispiel'); $s->fuss(); $s->seite(2);
    foreach (['AG1 (6)', 'AG2 (6)', 'AG3 (6)', 'AG4 (6)', 'Gesamt', '', '', 'Gew. Abweichung (2)'] as $j => $k) $s->t($x[$j], $k, true); $s->runter();
    $s->t(60, 'Leistungsgruppe'); foreach ([0, 1, 2, 3, 4] as $j) $s->t($x[$j], 'Leistungsbedarf', true); $s->t($x[6], 'Durchschnitt je Fall in €', true); $s->runter();
    $s->t(30, '1'); foreach ([0, 1, 2, 3, 4] as $j) $s->t($x[$j], 'in €', true); $s->t($x[5], 'Praxis (PG)', true); $s->t($x[6], 'Prüfgruppe', true); $s->t($x[8], '+/-', true); $s->runter();
    $zeile = static function (string $nr, string $name, ?array $ag, int $pg, ?int $gew) use ($s, $x, $N): void {
        if ($nr !== '') $s->t(30, $nr); $s->runter(8);
        if ($ag === null) $s->t($x[6], aw_z($pg), true);
        else { $g = array_sum($ag); $je = $g / $N; foreach ([...$ag, $g, (int)round($je), $pg, $gew, (int)round($je) - $gew, (int)round(($je / $gew - 1) * 10000)] as $j => $w) $s->t($x[$j], aw_z($w), true); }
        $s->runter(8); $s->t(60, $name); $s->runter(8);
    };
    $summe = [0, 0, 0, 0]; $pg = $gew = 0;
    foreach ($daten as $nr => [$name, $ag, $p, $w]) { $zeile((string)$nr, $name, $ag, $p, $w); foreach ($ag ?? [] as $i => $n) $summe[$i] += (int)$n; $pg += $p; $gew += (int)$w; }
    $summe[0] += $o['summe'] ?? 0; $zeile('', 'Summe kurativ (4)', $summe, $pg, $gew); $zeile('70', 'Sonstige Hilfen', null, 41, null); $zeile('', 'Summe kurativ + Sonstige Hilfen (4)', $summe, $pg + 41, $gew + 38); $zeile('', 'inkl. Wirtschaftlichkeitsbonus (5)', $summe, $pg + 60, $gew + 60);
    $zeile('50', 'Früherkennung', [null, 281100, 240300, 64900], 3350, 3420); $s->fuss(); $s->seite(3);
    $pgf = [71, 341, 402, 186]; $prozent = static fn(array $w): array => array_map(static fn(int $n): string => number_format($n / array_sum($w) * 100, 1, ',', '.'), $w);
    foreach ([['Originalfälle', $alter], ['Gesamtfallzahl Praxis', []], ['Prüfgruppenbezogen', [...$alter, $N]], ['Gesamtfallzahl Prüfgruppe', []], ['Praxisbezogen', [...$pgf, 1000]], ['AG-Anteil in % praxisbezogen', [...$prozent($alter), '100,0']], ['AG-Anteil in % der Prüfgruppe', [...$prozent($pgf), '100,0']]] as [$name, $w]) {
        $s->t(30, $name); foreach ($w as $j => $n) $s->t($x[$j], is_int($n) ? number_format($n, 0, ',', '.') : $n, true); $s->t(500, 'Früherkennung'); $s->runter(18);
    }
    $s->fuss();
    return $s->p->ausgabe('Muster');
}
