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
    /** Teile, aus denen eine Kennzahl besteht; Fallwerte zusätzlich mit dem Nenner */
    private const TEILE = ['umsatz' => ['kv', 'hzv', 'goae', 'bg'], 'umsatz_t2' => ['kv', 'hzv', 'goae', 'bg'], 'kv' => ['kv'], 'hzv' => ['hzv'], 'privat' => ['goae'], 'bg' => ['bg'], 'je_kasse' => ['kv', 'hzv'], 'kv_fall' => ['kv'], 'hzv_pat' => ['hzv']];
    private const FALLWERT = ['kv_fall', 'je_kasse', 'hzv_pat'];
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

    /** @return array{q:string, da:bool, laufend:bool, w:array<string,int|float|null>, art:array<string,string>, grenzen:array<string,array<string,mixed>>, zahl:array{hzv:?int, privat:?int}, neu:?int, weg:?int, n:array<string,int>, dazu:array<string,array<string,mixed>>, neben:array<string,array<string,mixed>>, nenner:array<string,int>} art = woraus gerechnet; verschieden heißt: nicht vergleichbar. dazu = Zuschlaege::umsatz(), neben = dasselbe für Privat und BG */
    public static function quartal(string $q, bool $zuschlaege = false): array {
        $e = []; $z = []; $zu = $zuschlaege && Zahl::$geld ? new Zuschlaege($q) : null;
        foreach (array_keys(Statistik::BEREICHE) as $b) if (($x = Einlesen::aktiv($q, $b)) !== null) {
            if ($b === 'goae') { $e[$b] = $x; continue; }
            $l = $zu->zeilen[$b] ?? Preisliste::zeilen($x); $e[$b] = Preisliste::einlesung($x, $l);
            $z[$b] = array_map(static fn(array $l): array => ['ziffer' => (string)$l['ziffer'], 'vertrag' => (string)$l['vertrag'], 'anzahl' => (int)$l['anzahl'], 'summe' => (int)$l['summe'], 'punkte' => 0], $l);
        }
        return self::rechnen($q, $e, $z, Sicherung::quartal($q), Angaben::quartal($q), Angaben::dauerhaft($q), Regelwerk::mitHzv(), $zu?->umsatz() ?? [], $zu !== null && isset($e['goae']) ? Zuschlaege::ziffern(Preisliste::zeilen($e['goae'])) : []);
    }

    /**
     * Nur Rechnen, ohne Datenbank. @param array<string,array<string,mixed>> $e Bereich → Einlesung @param array<string,list<array<string,mixed>>> $z ebm und hzv: Zeilen
     * @param array<string,mixed> $s aus der Sicherung @param array<string,mixed> $hand Zahlen zum Quartal @param array<string,mixed> $dauer dauerhafte Angaben @param array<string,array<string,mixed>> $zu Zuschlaege::umsatz(), leer = nur die Statistik @param array<string,mixed> $goae Zuschlaege::ziffern() der GOÄ
     */
    public static function rechnen(string $q, array $e, array $z, array $s, array $hand, array $dauer, bool $hzv, array $zu = [], array $goae = []): array {
        $w = array_fill_keys(array_keys(self::REIHEN), null); $art = array_fill_keys(array_keys(self::REIHEN), ''); $g = []; $n = [];
        $t = ['ebm' => 'kv', 'hzv' => 'hzv']; $summe = static fn(string $b): ?int => isset($e[$b]) ? (int)($zu[$t[$b] ?? '']['summe'] ?? $e[$b]['summe']) : null;
        // Mit Zuschlägen vergleicht paar() Posten für Posten. Ohne sie gilt: Fehlt ein Betrag, ist die Zahl anders gerechnet als eine vollständige
        $offen = static fn(string ...$b): string => $zu ? '' : implode('', array_map(static fn(string $x): string => (int)($e[$x]['offen'] ?? 0) > 0 ? '+' : '', $b)); $teileDa = $zu ? '' : implode(',', array_keys($e)) . (isset($s['bg']) ? ',bg' : '');
        [$w['kv'], $w['hzv'], $w['privat']] = [$summe('ebm'), $summe('hzv'), $summe('goae')];
        foreach (['kv' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'] as $k => $b) $art[$k] = $offen($b);
        $w['bg'] = ($s['bg']['n'] ?? 0) > 0 ? (int)$s['bg']['s'] : null; $art['bg'] = !$zu && ($s['bg']['o'] ?? 0) > 0 ? '+' : '';
        // Zusammen nur aus dem, was da ist; verglichen wird nur mit einem Quartal, in dem dieselben Teile da sind
        if ($e) { $w['umsatz'] = (int)$w['kv'] + (int)$w['hzv'] + (int)$w['privat'] + (int)$w['bg']; $art['umsatz'] = $teileDa . $offen('ebm', 'hzv', 'goae') . $art['bg'];
            if ($zu) { $w['umsatz_t2'] = (int)($zu['kv']['t2'] ?? 0) + (int)($zu['hzv']['t2'] ?? 0) + (int)$w['privat'] + (int)$w['bg']; } }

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
        $nenner = []; $neben = [];
        // KV-Fälle der HZV-Patienten tragen fast nur Kennnummern (88192, 88194) ohne Betrag; mitgezählt sähe jeder andere Fall zu klein aus.
        $ohne = $fArt === 'sicherung' ? (int)($f['hzv'] ?? 0) : 0; $teil = (int)$w['faelle'] - $ohne; $ti = (int)($zu['kv']['ti'] ?? 0);      // Die TI-Pauschale bekommt die Praxis, nicht der Fall. DMP-Dokumentationen zählen auch für HZV-Patienten, die hier im Nenner fehlen
        if ($w['kv'] !== null && $teil > 0) { $w['kv_fall'] = intdiv($w['kv'] - $ti - array_sum($zu['kv']['programme'] ?? []), $teil); $art['kv_fall'] = $fArt . $offen('ebm'); $nenner['kv_fall'] = $teil; }
        if ($w['kasse'] > 0 && $w['kv'] !== null && ($w['hzv'] !== null || !$hzv || $da === 0)) { $w['je_kasse'] = intdiv($w['kv'] - $ti + (int)$w['hzv'], $w['kasse']); $art['je_kasse'] = $art['kasse'] . $offen('ebm', 'hzv'); $nenner['je_kasse'] = (int)$w['kasse']; }
        if (isset($hand['hzv_satz'])) { $w['hzv_pat'] = (int)round($hand['hzv_satz'] * Zahl::EURO); $art['hzv_pat'] = 'haevg'; }
        elseif ($w['hzv'] !== null && $da > 0) { $w['hzv_pat'] = intdiv($w['hzv'], $da); $art['hzv_pat'] = 'statistik' . $daArt . $offen('hzv'); $nenner['hzv_pat'] = (int)$da; }

        // ---- Chroniker: Patienten mit Chronikerziffer an allen, die da waren
        $gr = static fn(string $id): ?int => ($x = array_filter($s['gruppen'] ?? [], static fn(array $y): bool => $y['id'] === $id)) ? array_sum(array_column($x, 'patienten')) : null;
        $kvPat = $ka === null ? null : $ka['nur_kv'] + $ka['beide'];
        if ($kvPat > 0 && ($x = $gr('chronisch_kv')) !== null) { $w['chronik_kv'] = min(100, $x / $kvPat * 100); $art['chronik_kv'] = 'sicherung'; }
        elseif ($ebm !== null && $w['faelle'] > 0) { $w['chronik_kv'] = min(100, $ebm->n(['03220', '03222']) / $w['faelle'] * 100); $art['chronik_kv'] = 'je Fall' . $fArt; }
        // Verträge, deren Chronikerpauschale T2med nicht als Zahl liefert, zählen weder oben noch unten mit; ist ihre Zahl der Patienten nicht bekannt, gibt es keinen Anteil
        $stumm = array_keys(array_filter(Regelwerk::hzv($q)['vertraege'] ?? [], static fn(array $y): bool => $y['chroniker'] === []));
        $hz = static fn(string $id): ?int => ($x = array_filter($s['gruppen'] ?? [], static fn(array $y): bool => $y['id'] === $id && !in_array(Gruppen::stamm((string)($y['v'] ?? '')), $stumm, true))) ? array_sum(array_column($x, 'patienten')) : null;
        $ab = 0; foreach ($stumm as $v) if (array_filter($z['hzv'] ?? [], static fn(array $y): bool => Gruppen::stamm($y['vertrag']) === $v)) {
            $n0 = $hand["k.$v"] ?? (($l = array_filter($s['gruppen'] ?? [], static fn(array $y): bool => $y['id'] === 'kontakt' && Gruppen::stamm((string)($y['v'] ?? '')) === $v)) ? array_sum(array_column($l, 'patienten')) : null); $ab = $n0 === null || $ab === null ? null : $ab + $n0;
        }
        if (($k = $hz('kontakt')) > 0 && ($x = $hz('chronisch_hzv')) !== null) { $w['chronik_hzv'] = min(100, $x / $k * 100); $art['chronik_hzv'] = 'sicherung'; }
        elseif ($h !== null && $ab !== null && $da > $ab && ($ab === 0 || array_filter($z['hzv'], static fn(array $y): bool => !in_array(Gruppen::stamm($y['vertrag']), $stumm, true)))) { $w['chronik_hzv'] = min(100, self::chroniker($z['hzv']) / ($da - $ab) * 100); $art['chronik_hzv'] = 'je Patient' . $daArt; }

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
            foreach ($s['gruppen'] ?? [] as $x) if ($x['id'] === 'grund' && Gruppen::stamm($x['v']) === $v) $p = $x['patienten'];
            $pArt = isset($hand["k.$v"]) ? 'hand' : 'sicherung';
            if (isset($hand["k.$v"])) $p = $hand["k.$v"] + ($hand["g.$v"] ?? 0);
            if ($aok && $p > 0) {
                $x = (new Zaehler($aok, true))->n($grenze['ziffern']); $w['psycho_aok'] = $x / $p * 100; $art['psycho_aok'] = $pArt; $prozent = $grenze['prozent'];
                if ($prozent !== null) $g['psycho_aok'] = ['ist' => $x, 'patienten' => $p, 'hoechstens' => intdiv($p * $prozent, 100), 'frei' => intdiv($p * $prozent, 100) - $x, 'prozent' => $prozent, 'name' => $grenze['name'], 'ziffern' => $grenze['ziffern']];
            }
        }
        $leer = ['ti' => 0, 'gerechnet' => true, 'werte' => [], 'luecken' => [], 'namen' => [], 'ohne' => []];
        if ($w['privat'] !== null) $neben['goae'] = ['summe' => $w['privat'], 't2' => $w['privat']] + $leer + $goae + ['offen' => 0, 'gross' => false, 'ziffern' => []];
        if (isset($s['bg'])) { $o = (int)($s['bg']['o'] ?? 0); $alle = (int)($s['bg']['n'] ?? 0); $neben['bg'] = ['summe' => (int)$w['bg'], 't2' => (int)$w['bg'], 'offen' => $o, 'gross' => $o > 0 && $o * 100 >= $alle, 'ziffern' => ['bg' => [(int)$w['bg'], $o, 'BG', $alle]]] + $leer; }
        return ['q' => $q, 'da' => $e !== [], 'laufend' => (bool)array_filter($e, static fn(array $x): bool => (int)$x['voll'] !== 1), 'w' => $w, 'art' => $art, 'grenzen' => $g, 'zahl' => ['hzv' => $da === null ? null : (int)$da, 'privat' => $pf], 'neu' => isset($s['hzv']) && $s['hzv'] ? array_sum(array_column($s['hzv'], 'neu')) : null, 'weg' => isset($s['hzv']) && $s['hzv'] ? array_sum(array_column($s['hzv'], 'weg')) : null, 'n' => $n, 'dazu' => $zu, 'neben' => $neben, 'nenner' => $nenner];
    }

    /** Chronikerziffern aller Verträge, jeder mit seiner eigenen Ziffer */
    private static function chroniker(array $zeilen): int {
        $je = []; foreach ($zeilen as $z) $je[Gruppen::stamm($z['vertrag'])][] = $z;
        $n = 0; foreach (Regelwerk::statistik(Einst::fach(), Einst::land())['hzv'] as $v => $x) if (isset($je[$v])) $n += (new Zaehler($je[$v], true))->n($x['chroniker'] ?? []);
        return $n;
    }

    // ---- Vergleichen
    /**
     * Zwei Quartale mit gleichem Inhalt: Was in einem nur mangels Angabe oder Betrag fehlt, bleibt auf beiden Seiten draußen; was es im anderen nach den Regeln noch nicht gab, ist eine echte Änderung und zählt.
     * null = nicht vergleichbar: läuft noch (außer mit $laufend), Zahl fehlt, Fälle oder Patienten aus verschiedenen Quellen, eines ganz ohne Zuschläge.
     * @return array{a:int|float, b:int|float, ohne:list<array{name:string, was:string, q:string, a:int, b:int}>}|null
     */
    public static function paar(string $k, array $a, ?array $b, bool $laufend = false): ?array {
        if ($b === null || (!$laufend && ($a['laufend'] || $b['laufend'])) || $a['w'][$k] === null || $b['w'][$k] === null || $a['art'][$k] !== $b['art'][$k]) return null;
        $gleich = ['a' => $a['w'][$k], 'b' => $b['w'][$k], 'ohne' => []];
        if (!isset(self::TEILE[$k]) || $a['art'][$k] === 'haevg' || (!$a['dazu'] && !$b['dazu'])) return $gleich;
        if (!$a['dazu'] || !$b['dazu']) return null;
        $fall = in_array($k, self::FALLWERT, true); $sa = $sb = 0; $ohne = []; $da = false; $was = $k === 'umsatz_t2' ? 't2' : 'summe';
        foreach (self::TEILE[$k] as $t) {
            $x = $a['dazu'][$t] ?? $a['neben'][$t] ?? null; $y = $b['dazu'][$t] ?? $b['neben'][$t] ?? null;
            if ($x === null && $y === null) continue;
            if ($x === null || $y === null) {
                // Keine HZV-Patienten heißt wirklich 0; sonst weiß niemand, ob die Zahlen nur fehlen
                if ($t === 'hzv' && ($x === null ? $a : $b)['zahl']['hzv'] === 0) { $sa += (int)($x[$was] ?? 0); $sb += (int)($y[$was] ?? 0); continue; }
                $n = ($x ?? $y)[$was]; if ($n !== 0) $ohne[] = ['name' => ['kv' => 'KV', 'hzv' => 'HZV', 'goae' => 'Privat', 'bg' => 'BG'][$t], 'was' => 'Zahlen aus T2med', 'q' => ($x === null ? $a : $b)['q'], 'a' => $x === null ? 0 : $n, 'b' => $y === null ? 0 : $n];
                continue;
            }
            if ($x['gerechnet'] !== $y['gerechnet']) return null;
            $da = true; $sa += $x[$was]; $sb += $y[$was]; if ($k === 'umsatz_t2') continue;
            if ($fall) { $sa -= $x['ti']; $sb -= $y['ti']; } $ohneDmp = $k === 'kv_fall'; if ($ohneDmp) { $sa -= array_sum($x['programme'] ?? []); $sb -= array_sum($y['programme'] ?? []); }
            foreach (self::draussen($x, $y, $a['q'], $b['q']) as $o) if ((!$fall || $o['name'] !== 'TI-Pauschale') && !($ohneDmp && str_starts_with($o['id'], 'dmp'))) { $ohne[] = $o; $sa -= $o['a']; $sb -= $o['b']; }
        }
        if (!$da) return null;
        if (!$ohne) return $gleich;
        usort($ohne, static fn(array $x, array $y): int => max(abs($y['a']), abs($y['b'])) <=> max(abs($x['a']), abs($x['b'])));
        return ['a' => $fall ? intdiv($sa, $a['nenner'][$k]) : $sa, 'b' => $fall ? intdiv($sb, $b['nenner'][$k]) : $sb, 'ohne' => $ohne];
    }
    /**
     * Was beim Vergleich eines Teils (KV oder HZV) auf beiden Seiten draußen bleibt. a und b = Betrag, der wegfällt; za und zb = davon Zuschlag; q = Quartal, in dem etwas fehlt; was = was fehlt.
     * @return list<array{id:string, name:string, was:string, q:string, a:int, b:int, za:int, zb:int}>
     */
    public static function draussen(array $x, array $y, string $qx, string $qy): array {
        $aus = []; $weg = [];
        foreach ([[$x, $y, $qx], [$y, $x, $qy]] as $i => [$l, $v, $q]) {
            $paar = static fn(int $hier, int $dort): array => $i === 0 ? ['a' => $hier, 'b' => $dort] : ['a' => $dort, 'b' => $hier];
            // Nur, wo das andere Quartal einen Betrag hat: Sonst gab es den Posten dort nicht, oder er fehlt in beiden
            foreach ($l['luecken'] as $id => $was) if (!isset($v['luecken'][$id]) && ($n = $v['werte'][$id] ?? [0, 0]) !== [0, 0]) {
                $m = $l['werte'][$id] ?? [0, 0]; $z = $paar($m[0], $n[0]); $weg[$id] = 1;
                $aus[] = ['id' => (string)$id, 'name' => $v['namen'][$id] ?? (string)$id, 'was' => $was, 'q' => $q] + $paar(array_sum($m), array_sum($n)) + ['za' => $z['a'], 'zb' => $z['b']];
            }
            // Zahl fehlt in beiden, T2med nennt aber nur im anderen Quartal einen Betrag; Dokumentationen (DMP) können dort auch schon zum Teil gerechnet sein
            foreach ($l['luecken'] as $id => $was) if (isset($v['luecken'][$id]) && (($l['werte'][$id][1] ?? 0) === 0 && ($n = $v['werte'][$id] ?? [0, 0])[1] !== 0 || str_starts_with((string)$id, 'dmp') && array_sum($l['werte'][$id] ?? []) === 0 && array_sum($n = $v['werte'][$id] ?? [0, 0]) !== 0)) {
                $m = $l['werte'][$id] ?? [0, 0]; $z = $paar($m[0], $n[0]); $weg[$id] = 1; $aus[] = ['id' => (string)$id, 'name' => $v['namen'][$id] ?? (string)$id, 'was' => $was, 'q' => $q] + $paar(array_sum($m), array_sum($n)) + ['za' => $z['a'], 'zb' => $z['b']];
            }
            foreach ($l['ohne'] as $vertrag) {
                $s = 0; foreach ($v['werte'] as $id => $n) if (str_starts_with((string)$id, $vertrag . '.') && !isset($weg[$id])) $s += $n[0];
                if ($s !== 0) { $z = $paar(0, $s); $aus[] = ['id' => '', 'name' => 'Pauschalen ' . (new Gruppen())->vertrag($vertrag), 'was' => 'Regeln für diesen Vertrag', 'q' => $q] + $z + ['za' => $z['a'], 'zb' => $z['b']]; }
            }
            if (!$l['gross']) continue;
            // Leistungen ohne Betrag: mit dem Preis des anderen Quartals geschätzt, wenn dort ein kleinerer Teil fehlt; unter 1 % des Umsatzes stören sie nicht
            $z = array_filter($l['ziffern'], static fn(array $n, string|int $id): bool => isset($v['ziffern'][$id]) && $v['ziffern'][$id][0] !== 0 && $n[1] * $v['ziffern'][$id][3] > $v['ziffern'][$id][1] * $n[3], ARRAY_FILTER_USE_BOTH); $s = 0.0;
            foreach ($z as $id => $n) $s += $n[1] * $v['ziffern'][$id][0] / max(1, $v['ziffern'][$id][3] - $v['ziffern'][$id][1]);
            if ($s * 100 < $l['summe']) continue;
            foreach ($z as $id => $n) $aus[] = ['id' => '', 'name' => $n[2], 'was' => 'Betrag je Leistung', 'q' => $q] + $paar($n[0], $v['ziffern'][$id][0]) + ['za' => 0, 'zb' => 0];
        }
        return $aus;
    }
    /** Änderung zum anderen Quartal: Prozent, bei Anteilen Punkte. null = nicht vergleichbar */
    public static function aenderung(string $k, array $a, ?array $b): ?float {
        if (($p = self::paar($k, $a, $b)) === null) return null;
        if (self::REIHEN[$k][2] === 'prozent') return $p['a'] - $p['b'];
        return $p['b'] > 0 ? ($p['a'] / $p['b'] - 1) * 100 : null;
    }
    /** Beide Zahlen sind da, aber nicht vergleichbar: Dann sagt die Seite, warum. */
    public static function anders(string $k, array $a, ?array $b): bool { return $b !== null && !$a['laufend'] && !$b['laufend'] && $a['w'][$k] !== null && $b['w'][$k] !== null && self::paar($k, $a, $b) === null; }
    /** Zahl aus T2med neben der Hauptzahl; null = keine oder dieselbe */
    public static function ausT2med(string $k, array $x): ?int {
        $d = $x['dazu']; $w = match ($k) { 'umsatz' => $x['w']['umsatz_t2'], 'kv', 'hzv' => $d[$k]['t2'] ?? null, default => null };
        if (in_array($k, ['kv_fall', 'hzv_pat', 'je_kasse'], true) && $x['w'][$k] > 0 && $x['art'][$k] !== 'haevg') {
            // Derselbe Nenner wie bei der Hauptzahl
            $b = array_intersect_key($d, ['kv_fall' => ['kv' => 1], 'hzv_pat' => ['hzv' => 1], 'je_kasse' => ['kv' => 1, 'hzv' => 1]][$k]); $dmp = $k === 'kv_fall' ? $d['kv']['programme'] ?? [0, 0] : [0, 0]; $mit = array_sum(array_column($b, 'summe')) - array_sum(array_column($b, 'ti')) - array_sum($dmp);
            $w = $b && $mit > 0 ? (int)round($x['w'][$k] * (array_sum(array_column($b, 't2')) - $dmp[1]) / $mit) : null;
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
