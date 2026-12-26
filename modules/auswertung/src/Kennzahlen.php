<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Zahlen der Übersicht je Quartal, nur Summen. Reihenfolge überall: eigene Eingabe, T2med-Sicherung, Statistik-Datei. Was niemand weiß, ist null („fehlt“), nie 0.
 * Beträge der KV und HZV sind brutto mit allem, was KV und HÄVG zusetzen, nach den Regeln von Praxisherz (Zuschlaege::umsatz); „umsatz_t2“ nennt daneben die Zahl aus T2med.
 * KV, HZV und Privat werden nie gemischt, außer in „Umsatz zusammen“ und „Euro je Kassenpatient“ (KV und HZV durch alle Kassenpatienten, jeder einmal). Beträge in Milliardstel Euro.
 */
final class Kennzahlen {
    /** Kennzahl → [Gruppe, Name, Einheit, ist ein Betrag]. Einheiten: tsd (Tausend Euro), euro, zahl, eins (eine Nachkommastelle), prozent, std */
    public const REIHEN = [
        'umsatz' => ['Umsatz', 'Zusammen', 'tsd', true], 'umsatz_t2' => ['Umsatz', 'Nur Zahlen aus T2med', 'tsd', true], 'kv' => ['Umsatz', 'KV', 'tsd', true], 'hzv' => ['Umsatz', 'HZV', 'tsd', true], 'privat' => ['Umsatz', 'Privat (GOÄ)', 'tsd', true], 'bg' => ['Umsatz', 'BG', 'tsd', true],
        'je_kasse' => ['Je Patient', 'Je Kassenpatient', 'euro', true], 'kv_fall' => ['Je Patient', 'KV je Fall', 'euro', true], 'hzv_pat' => ['Je Patient', 'HZV je Patient', 'euro', true],
        'faelle' => ['Patienten', 'KV-Fälle', 'zahl', false], 'kasse' => ['Patienten', 'Kassenpatienten', 'zahl', false], 'hzv_ein' => ['Patienten', 'HZV, eingeschrieben', 'zahl', false], 'hzv_anteil' => ['Patienten', 'HZV-Anteil', 'prozent', false],
        'chronik_kv' => ['Patienten', 'Chroniker KV', 'prozent', false], 'chronik_hzv' => ['Patienten', 'Chroniker HZV', 'prozent', false],
        'gespraeche' => ['Grenzen', 'Gespräche 03230 je 100 Fälle', 'eins', false], 'psycho_kv' => ['Grenzen', 'Psychosomatik KV je 100 Fälle', 'eins', false], 'psycho_aok' => ['Grenzen', 'Psychosomatik HZV', 'prozent', false], 'pruefzeit' => ['Grenzen', 'Prüfzeit KV', 'std', false],
    ];
    /** Je 100 KV-Fälle höchstens so viele bezahlte Gespräche: 64 von 128 Punkten je Fall */
    public const GESPRAECH = 0.5;
    private const FAELLE = ['VP' => ['03000-03005'], 'VS' => ['03100', '03103', '03104'], 'VF' => ['03110', '03113', '03114'], 'folge' => ['88230']];

    /** Name einer Kennzahl; die Grenze der HZV gehört zu einem Vertrag und heißt nach ihm */
    public static function name(string $k): string { return $k === 'psycho_aok' && ($g = Regelwerk::grenze(Quartal::laufend())) !== null ? 'Psychosomatik ' . $g['kurz'] : self::REIHEN[$k][1]; }

    /** Fälle mit Versicherten- oder Versorgungspauschale; KV-Fälle nur mit Einzelleistungen (oft HZV-Patienten) fehlen darin */
    public static function mitPauschale(Zaehler $ebm): int { return array_sum(array_map(static fn(array $m): int => $ebm->n($m), array_diff_key(self::FAELLE, ['folge' => 1]))); }

    /** Acht Quartale bis $q, das älteste zuerst. @return array<string, array<string,mixed>> */
    public static function reihe(string $q, int $n = 8): array {
        $aus = [];
        for ($i = $n - 1; $i >= 0; $i--) { $x = Quartal::minus($q, $i); $aus[$x] = self::quartal($x, true); }
        return $aus;
    }

    /** @return array{q:string, da:bool, laufend:bool, w:array<string,int|float|null>, art:array<string,string>, grenzen:array<string,array<string,mixed>>, zahl:array{hzv:?int, privat:?int}, neu:?int, weg:?int, n:array<string,int>, dazu:array<string,array<string,mixed>>} art = woraus gerechnet; verschieden heißt: nicht vergleichbar */
    public static function quartal(string $q, bool $zuschlaege = false): array {
        $e = []; $z = []; $zu = $zuschlaege && Zahl::$geld ? new Zuschlaege($q) : null;
        foreach (array_keys(Statistik::BEREICHE) as $b) if (($x = Einlesen::aktiv($q, $b)) !== null) {
            if ($b === 'goae') { $e[$b] = $x; continue; }
            $l = $zu->zeilen[$b] ?? Preisliste::zeilen($x); $e[$b] = Preisliste::einlesung($x, $l);
            $z[$b] = array_map(static fn(array $l): array => ['ziffer' => (string)$l['ziffer'], 'vertrag' => (string)$l['vertrag'], 'anzahl' => (int)$l['anzahl'], 'summe' => (int)$l['summe'], 'punkte' => 0], $l);
        }
        return self::rechnen($q, $e, $z, Sicherung::quartal($q), Angaben::quartal($q), Angaben::dauerhaft(), Regelwerk::mitHzv(), $zu?->umsatz() ?? []);
    }

    /**
     * Nur Rechnen, ohne Datenbank. @param array<string,array<string,mixed>> $e Bereich → Einlesung @param array<string,list<array<string,mixed>>> $z ebm und hzv: Zeilen
     * @param array<string,mixed> $s aus der Sicherung @param array<string,mixed> $hand Zahlen zum Quartal @param array<string,mixed> $dauer dauerhafte Angaben @param array<string,array<string,mixed>> $zu Zuschlaege::umsatz(), leer = nur die Statistik
     */
    public static function rechnen(string $q, array $e, array $z, array $s, array $hand, array $dauer, bool $hzv, array $zu = []): array {
        $w = array_fill_keys(array_keys(self::REIHEN), null); $art = array_fill_keys(array_keys(self::REIHEN), ''); $g = []; $n = [];
        $t = ['ebm' => 'kv', 'hzv' => 'hzv']; $summe = static fn(string $b): ?int => isset($e[$b]) ? (int)($zu[$t[$b] ?? '']['summe'] ?? $e[$b]['summe']) : null;
        // Kennt Praxisherz einen Betrag nicht oder fehlt eine Angabe, ist die Zahl anders gerechnet als eine vollständige
        $offen = static fn(string ...$b): string => implode('', array_map(static fn(string $x): string => (isset($zu[$t[$x] ?? '']) ? '[' . $zu[$t[$x]]['art'] . ']' : '') . ((int)($zu[$t[$x] ?? '']['offen'] ?? $e[$x]['offen'] ?? 0) > 0 ? '+' : ''), $b));
        [$w['kv'], $w['hzv'], $w['privat']] = [$summe('ebm'), $summe('hzv'), $summe('goae')];
        foreach (['kv' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'] as $k => $b) $art[$k] = $offen($b);
        $w['bg'] = ($s['bg']['n'] ?? 0) > 0 ? (int)$s['bg']['s'] : null; $art['bg'] = ($s['bg']['o'] ?? 0) > 0 ? '+' : '';
        // Zusammen nur aus dem, was da ist; verglichen wird nur mit einem Quartal, in dem dieselben Teile da sind
        if ($e) { $w['umsatz'] = (int)$w['kv'] + (int)$w['hzv'] + (int)$w['privat'] + (int)$w['bg']; $art['umsatz'] = implode(',', array_keys($e)) . (isset($s['bg']) ? ',bg' : '') . $offen('ebm', 'hzv', 'goae') . $art['bg'];
            if ($zu) { $w['umsatz_t2'] = (int)($zu['kv']['t2'] ?? 0) + (int)($zu['hzv']['t2'] ?? 0) + (int)$w['privat'] + (int)$w['bg']; $art['umsatz_t2'] = implode(',', array_keys($e)) . (isset($s['bg']) ? ',bg' : ''); } }

        // ---- Fälle und Patienten
        $ebm = isset($z['ebm']) ? new Zaehler($z['ebm']) : null; $h = isset($z['hzv']) ? new Zaehler($z['hzv'], true) : null; $f = null; $zaehlt = null; $fArt = ''; $grund = '';
        foreach ($s['faelle'] ?? [] as $x) if ($x['b'] === 'ebm') $f = $x;
        if (isset($hand['faelle_kv'])) { $w['faelle'] = $zaehlt = (int)$hand['faelle_kv']; $fArt = 'hand'; }
        elseif ($f !== null) {
            $w['faelle'] = $f['faelle'] - $f['raus']; $fArt = 'sicherung';
            // Vorsichtig: Für die Grenze zählen auch die KV-Fälle der HZV-Patienten nicht, dort stehen oft nur Kennnummern. Lieber zu wenig „frei“ als zu viel.
            $zaehlt = max(0, $w['faelle'] - ($f['schein']['notfall'] ?? 0) - ($f['schein']['beleg'] ?? 0) - ($f['hzv'] ?? 0));
        } elseif ($ebm !== null && ($p = array_sum(array_map(static fn(array $m): int => $ebm->n($m), self::FAELLE))) > 0) { $w['faelle'] = $zaehlt = $p; $fArt = 'datei'; }
        $art['faelle'] = $fArt; $pf = null; foreach ($s['faelle'] ?? [] as $x) if ($x['b'] === 'goae') $pf = (int)$pf + $x['faelle'] - $x['raus'];
        $ka = $s['kasse'] ?? null; if ($ka !== null && array_sum($ka) === 0) $ka = null;
        $w['kasse'] = $hand['kassenpatienten'] ?? ($ka === null ? null : $ka['nur_kv'] + $ka['nur_hzv'] + $ka['beide']); $art['kasse'] = isset($hand['kassenpatienten']) ? 'hand' : 'sicherung';
        $da = $hand['hzv_patienten'] ?? ($ka === null ? null : $ka['nur_hzv'] + $ka['beide']); $daArt = isset($hand['hzv_patienten']) ? 'hand' : 'sicherung';
        if (isset($s['hzv']) && $s['hzv'] !== []) { $w['hzv_ein'] = array_sum(array_column($s['hzv'], 'aktiv')); $art['hzv_ein'] = 'sicherung'; }
        if ($hzv && $da !== null && (int)$w['kasse'] >= $da && $w['kasse'] > 0) { $w['hzv_anteil'] = $da / $w['kasse'] * 100; $art['hzv_anteil'] = $art['kasse'] . $daArt; }

        // ---- Euro je Patient
        // KV-Fälle der HZV-Patienten tragen fast nur Kennnummern (88192, 88194) ohne Betrag; mitgezählt sähe jeder andere Fall zu klein aus.
        $ohne = $fArt === 'sicherung' ? (int)($f['hzv'] ?? 0) : 0; $teil = (int)$w['faelle'] - $ohne; $ti = (int)($zu['kv']['ti'] ?? 0);      // Die TI-Pauschale bekommt die Praxis, nicht der Fall
        if ($w['kv'] !== null && $teil > 0) { $w['kv_fall'] = intdiv($w['kv'] - $ti, $teil); $art['kv_fall'] = $fArt . ($ohne > 0 ? '-hzv' : '') . $offen('ebm'); }
        if ($w['kasse'] > 0 && $w['kv'] !== null && ($w['hzv'] !== null || !$hzv || $da === 0)) { $w['je_kasse'] = intdiv($w['kv'] - $ti + (int)$w['hzv'], $w['kasse']); $art['je_kasse'] = $art['kasse'] . $offen('ebm', 'hzv'); }
        if (isset($hand['hzv_satz'])) { $w['hzv_pat'] = (int)round($hand['hzv_satz'] * Zahl::EURO); $art['hzv_pat'] = 'haevg'; }
        elseif ($w['hzv'] !== null && $da > 0) { $w['hzv_pat'] = intdiv($w['hzv'], $da); $art['hzv_pat'] = 'statistik' . $daArt . $offen('hzv'); }

        // ---- Chroniker: Patienten mit Chronikerziffer an allen, die da waren
        $gr = static fn(string $id): ?int => ($x = array_filter($s['gruppen'] ?? [], static fn(array $y): bool => $y['id'] === $id)) ? array_sum(array_column($x, 'patienten')) : null;
        $kvPat = $ka === null ? null : $ka['nur_kv'] + $ka['beide'];
        if ($kvPat > 0 && ($x = $gr('chronisch_kv')) !== null) { $w['chronik_kv'] = min(100, $x / $kvPat * 100); $art['chronik_kv'] = 'sicherung'; }
        elseif ($ebm !== null && $w['faelle'] > 0) { $w['chronik_kv'] = min(100, $ebm->n(['03220', '03222']) / $w['faelle'] * 100); $art['chronik_kv'] = 'je Fall' . $fArt; }
        if (($k = $gr('kontakt')) > 0 && ($x = $gr('chronisch_hzv')) !== null) { $w['chronik_hzv'] = min(100, $x / $k * 100); $art['chronik_hzv'] = 'sicherung'; }
        elseif ($h !== null && $da > 0) { $w['chronik_hzv'] = min(100, self::chroniker($z['hzv']) / $da * 100); $art['chronik_hzv'] = 'je Patient' . $daArt; }

        // ---- Grenzen
        if ($ebm !== null) {
            [$n['03230'], $n['35100'], $n['35110']] = [$ebm->n(['03230']), $ebm->n(['35100']), $ebm->n(['35110'])];
            if ($zaehlt > 0) {
                $w['gespraeche'] = $n['03230'] / $zaehlt * 100; $art['gespraeche'] = $fArt;
                $g['gespraeche'] = ['ist' => $n['03230'], 'faelle' => $zaehlt, 'hoechstens' => (int)floor($zaehlt * self::GESPRAECH), 'frei' => (int)floor($zaehlt * self::GESPRAECH) - $n['03230'], 'art' => $fArt];
                $w['psycho_kv'] = ($n['35100'] + $n['35110']) / $zaehlt * 100; $art['psycho_kv'] = $fArt;
            }
            [$von, $bis] = Pruefzeit::minuten($z['ebm'], $q);
            if ($bis > 0) {
                $w['pruefzeit'] = $bis / 60; $a = isset($dauer['aerzte']) ? (float)$dauer['aerzte'] : null;
                $g['pruefzeit'] = ['von' => $von / 60, 'ist' => $bis / 60, 'hoechstens' => $a === null ? null : Pruefzeit::paket()['stunden_quartal'] * $a, 'aerzte' => $a];
            }
        }
        if ($h !== null && ($grenze = Regelwerk::grenze($q)) !== null) {
            $v = $grenze['vertrag']; $aok = array_values(array_filter($z['hzv'], static fn(array $x): bool => Gruppen::stamm($x['vertrag']) === $v)); $p = null;
            foreach ($s['gruppen'] ?? [] as $x) if ($x['id'] === 'grund' && $x['v'] === $v) $p = $x['patienten'];
            $pArt = isset($hand["k.$v"]) ? 'hand' : 'sicherung';
            if (isset($hand["k.$v"])) $p = $hand["k.$v"] + ($hand["g.$v"] ?? 0);
            if ($aok && $p > 0) {
                $x = (new Zaehler($aok, true))->n($grenze['ziffern']); $w['psycho_aok'] = $x / $p * 100; $art['psycho_aok'] = $pArt; $prozent = $grenze['prozent'];
                if ($prozent !== null) $g['psycho_aok'] = ['ist' => $x, 'patienten' => $p, 'hoechstens' => intdiv($p * $prozent, 100), 'frei' => intdiv($p * $prozent, 100) - $x, 'prozent' => $prozent, 'name' => $grenze['name'], 'ziffern' => $grenze['ziffern']];
            }
        }
        return ['q' => $q, 'da' => $e !== [], 'laufend' => (bool)array_filter($e, static fn(array $x): bool => (int)$x['voll'] !== 1), 'w' => $w, 'art' => $art, 'grenzen' => $g, 'zahl' => ['hzv' => $da === null ? null : (int)$da, 'privat' => $pf], 'neu' => isset($s['hzv']) && $s['hzv'] ? array_sum(array_column($s['hzv'], 'neu')) : null, 'weg' => isset($s['hzv']) && $s['hzv'] ? array_sum(array_column($s['hzv'], 'weg')) : null, 'n' => $n, 'dazu' => $zu];
    }

    /** Chronikerziffern aller Verträge, jeder mit seiner eigenen Ziffer */
    private static function chroniker(array $zeilen): int {
        $je = []; foreach ($zeilen as $z) $je[Gruppen::stamm($z['vertrag'])][] = $z;
        $n = 0; foreach (Regelwerk::statistik(Einst::fach(), Einst::land())['hzv'] as $v => $x) if (isset($je[$v])) $n += (new Zaehler($je[$v], true))->n($x['chroniker'] ?? []);
        return $n;
    }

    // ---- Vergleichen
    /** Änderung zum anderen Quartal: Prozent, bei Anteilen Punkte. null = nicht vergleichbar (läuft noch, fehlt, anders gerechnet) */
    public static function aenderung(string $k, array $a, ?array $b): ?float {
        if ($b === null || $a['laufend'] || $b['laufend'] || $a['w'][$k] === null || $b['w'][$k] === null || $a['art'][$k] !== $b['art'][$k]) return null;
        if (self::REIHEN[$k][2] === 'prozent') return $a['w'][$k] - $b['w'][$k];
        return $b['w'][$k] > 0 ? ($a['w'][$k] / $b['w'][$k] - 1) * 100 : null;
    }
    /** Beide Zahlen sind da, aber verschieden gerechnet: Dann sagt die Seite, warum sie nicht vergleicht. */
    public static function anders(string $k, array $a, ?array $b): bool { return $b !== null && !$a['laufend'] && !$b['laufend'] && $a['w'][$k] !== null && $b['w'][$k] !== null && $a['art'][$k] !== $b['art'][$k]; }
    /** Zahl aus T2med neben der Hauptzahl; null = keine oder dieselbe */
    public static function ausT2med(string $k, array $x): ?int {
        $d = $x['dazu']; $w = match ($k) { 'umsatz' => $x['w']['umsatz_t2'], 'kv', 'hzv' => $d[$k]['t2'] ?? null, default => null };
        if (in_array($k, ['kv_fall', 'hzv_pat', 'je_kasse'], true) && $x['w'][$k] > 0 && $x['art'][$k] !== 'haevg') {
            // Derselbe Nenner wie bei der Hauptzahl
            $b = array_intersect_key($d, ['kv_fall' => ['kv' => 1], 'hzv_pat' => ['hzv' => 1], 'je_kasse' => ['kv' => 1, 'hzv' => 1]][$k]); $mit = array_sum(array_column($b, 'summe')) - array_sum(array_column($b, 'ti'));
            $w = $b && $mit > 0 ? (int)round($x['w'][$k] * array_sum(array_column($b, 't2')) / $mit) : null;
        }
        return $w === null || abs($w - (int)$x['w'][$k]) < 5_000_000 ? null : $w;
    }
    public static function aenderungText(string $k, ?float $r): string {
        if ($r === null) return '';
        $t = number_format(abs(round($r, 1)), 1, ',', '.');
        return ($t === '0,0' ? '' : ($r > 0 ? '+' : '−')) . $t . (self::REIHEN[$k][2] === 'prozent' ? ' Punkte' : "\u{A0}%");
    }
    /** Wert zum Lesen; $kurz ohne Einheit (Tabelle) */
    public static function text(string $k, int|float|null $w, bool $kurz = false): string {
        if ($w === null) return $kurz ? '–' : 'fehlt';
        [, , $einheit, $geld] = self::REIHEN[$k];
        if ($geld && !Zahl::$geld) return Zahl::VERBORGEN;
        return match ($einheit) {
            'tsd' => number_format($w / Zahl::EURO / 1000, 1, ',', '.') . ($kurz ? '' : " Tsd.\u{A0}€"), 'euro' => number_format($w / Zahl::EURO, 2, ',', '.') . ($kurz ? '' : "\u{A0}€"),
            'eins' => number_format($w, 1, ',', '.'), 'prozent' => number_format($w, 1, ',', '.') . ($kurz ? '' : "\u{A0}%"), 'std' => Zahl::tausend((int)round($w)) . ($kurz ? '' : ' Std.'), default => Zahl::tausend((int)$w),
        };
    }

    /** Veröffentlichter Wert der Fachgruppe je KV-Fall; eigene Angabe geht vor. @return array{faelle:?int, wert:int, name:string, eigen:bool, quelle:string, url:string}|null */
    public static function fachgruppe(): ?array {
        $e = Einst::lesen('vergleich');
        if (is_array($e) && isset($e['wert'], $e['quartal'])) return ['faelle' => null, 'wert' => (int)round($e['wert'] * Zahl::EURO), 'name' => 'Fachgruppe, ' . Quartal::kurz($e['quartal']), 'eigen' => true, 'quelle' => 'eigene Angabe', 'url' => ''];
        $p = Regelwerk::vergleich('honorar');
        if ($p === null) return null;
        $q = (string)max(array_keys($p['quartale']));
        return ['faelle' => $p['quartale'][$q]['faelle_je_arzt'] ?? null, 'wert' => (int)round($p['quartale'][$q]['je_fall'] * Zahl::EURO), 'name' => $p['name'] . ', ' . Quartal::kurz($q), 'eigen' => false, 'quelle' => $p['quelle'], 'url' => $p['url']];
    }
}
