<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Eigene Berechnung am Bescheid messen und daraus einen pauschalen Zuschlag oder Abzug in Prozent für Quartale ohne Bescheid vorschlagen, getrennt nach KV und HZV-Vertrag („Teil“: kv oder die Kennung des Vertrags).
 *
 * Gleiches mit Gleichem, beides vor Verwaltungskosten: KV = ausgezahltes Honorar der gesetzlichen Kassen gegen Statistik und Zuschläge samt DMP und Impfungen, ohne TI-Pauschale; HZV = Leistungen und Impfungen dieses Quartals nach
 * dem Abzug wegen Mengenbegrenzung (auch später nachgeholtem) gegen Statistik und Pauschalen nach demselben Abzug, damit er nie in der Pauschale steckt; den schätzt Kuerzung. Nicht dabei: sonstige Kostenträger, Privat, BG, Korrekturen anderer Quartale. Gerechnet wird mit allem, was schon einzeln übernommen ist; das steckt deshalb nicht noch einmal darin.
 *
 * Kennzahlen, Warnfarben, Prüfregeln und der Vergleich mit der Fachgruppe kennen diese Klasse nicht: Die Pauschale steht nur in der Anzeige neben der reinen Berechnung.
 */
final class Erfahrung {
    /** Prozentpunkte; die Pauschale selbst wird in Zehntelprozent gespeichert */
    public const KLEIN = 0.5, GROSS = 15.0, SPANNE = 5.0, HAND = 30;
    /** So viele vergleichbare Quartale zählen; so viele Quartale mit Bescheid werden dafür höchstens angesehen */
    public const QUARTALE = 4, ANSEHEN = 8;

    // ---- Zahlen des Bescheids: die einzige Stelle, die ihren Aufbau kennt
    /** Teil → Quartal (das neueste zuerst) → alle Bescheide dazu; mehrere werden zusammengezählt. @return array<string, array<string, list<array<string,mixed>>>> */
    public static function bescheide(?array $bestand = null): array {
        $aus = [];
        foreach ($bestand ?? Bescheid::bestand() as $q => $l) foreach ($l as $b) if ($b['art'] === 'honorar' || $b['art'] === 'hzv') $aus[$b['art'] === 'honorar' ? 'kv' : (string)$b['vertrag']][(string)$q][] = BescheidTeile::daten($b);
        uksort($aus, static fn(string $a, string $b): int => [$a !== 'kv', self::name($a)] <=> [$b !== 'kv', self::name($b)]);
        return $aus;
    }
    public static function name(string $teil): string { return $teil === 'kv' ? 'KV' : 'HZV ' . (Regelwerk::nachweise()[$teil]['kurz'] ?? $teil); }

    /** Betrag laut Bescheid in Milliardstel Euro, null = steht nicht da. @param list<array<string,mixed>> $l @param ?array<string,mixed> $nach BescheidWerte::nachtraege() dieses Vertrags und Quartals */
    private static function laut(string $teil, string $q, array $l, ?array $nach): ?int {
        $s = 0;
        foreach ($l as $d) {
            if ($teil === 'kv') { $c = $d['summen']['gkv'][1] ?? (isset($d['gop']['gkv']) ? array_sum(array_column($d['gop']['gkv'], 4)) : null); if ($c === null) return null; $s += $c; continue; }
            foreach ([...$d['zeilen'], ...$d['unbekannt']] as $z) if ($z['q'] === $q) $s += $z['betrag'];
            $s -= $d['buchung']['kuerzung'];
        }
        return BescheidWerte::nano($s - ($teil === 'kv' ? 0 : (int)($nach['cent'] ?? 0)));
    }
    private static function kuerzung(array $l, ?array $nach): int { return BescheidWerte::nano(array_sum(array_map(static fn(array $d): int => $d['buchung']['kuerzung'], $l)) + (int)($nach['cent'] ?? 0)); }

    // ---- Eigene Berechnung
    /** Betrag, auf den sich die Prozente beziehen, aus Zuschlaege::umsatz(); null = nicht gerechnet */
    public static function basis(string $teil, array $umsatz): ?int {
        if ($teil === 'kv') return ($umsatz['kv']['gerechnet'] ?? false) ? $umsatz['kv']['summe'] - $umsatz['kv']['ti'] : null;
        if (!($umsatz['hzv']['gerechnet'] ?? false)) return null;
        $s = 0; $da = false;
        foreach ($umsatz['hzv']['ziffern'] as $k => $z) if (str_starts_with((string)$k, "$teil|")) { $s += $z[0]; $da = true; }
        foreach ($umsatz['hzv']['werte'] as $k => $w) if (str_starts_with((string)$k, "$teil.")) { $s += $w[0]; $da = true; }
        return $da ? $s : null;
    }

    /**
     * Ein Quartal gegenübergestellt. grund = warum es nicht vergleichbar ist, '' = zählt mit; luecken = es fehlen Angaben. eigen steht bei der HZV nach dem Abzug laut Nachweis, auch wenn der noch nicht übernommen ist.
     * @return array{q:string, grund:string, bescheid:?int, eigen:?int, prozent:?float, luecken:bool}
     */
    private static function messen(string $teil, string $q, array $l, ?array $nach, Zuschlaege $z, array $u): array {
        $b = $teil === 'kv' ? 'ebm' : 'hzv'; $laut = self::laut($teil, $q, $l, $nach); $eigen = self::basis($teil, $u); $offen = 0;
        if ($teil !== 'kv' && $eigen !== null) $eigen -= (int)($u['hzv']['werte']["$teil.kuerzung"][0] ?? 0) + self::kuerzung($l, $nach);
        foreach ($l as $d) foreach ($teil === 'kv' ? [$d['unbekannt']['gkv'] ?? null] : array_filter($d['unbekannt'], static fn(array $x): bool => $x['q'] === $q) as $x) if ($x !== null) $offen += $teil === 'kv' ? max(abs($x[1]), abs($x[2])) : abs($x['betrag']);
        $hin = array_merge(...array_column($l, 'hinweise')); $gewaehlt = $teil === 'kv' || in_array($teil, Einst::vertraege(), true);
        $grund = match (true) {
            !isset($z->bereiche[$b]) => 'Die Statistik aus T2med fehlt.',
            (int)$z->bereiche[$b]['voll'] !== 1 => 'Die Statistik ist unvollständig oder von vor dem Quartalsende.',
            array_merge(...array_column($l, 'fehler')) !== [] || !($nach['ok'] ?? true) => 'Die Summen im Bescheid gehen nicht auf.',
            in_array('mehrere', $hin, true) => 'Vermutlich fehlt der Nachweis eines weiteren Arztes.',
            array_diff($hin, ['faelle']) !== [] => 'Im Bescheid fehlt vermutlich ein Teil.',
            $offen > 0 => 'Im Bescheid stehen Leistungen, die Praxisherz nicht kennt (' . Zahl::euro(BescheidWerte::nano($offen)) . ').',
            !$gewaehlt => 'Der Vertrag ist in den Einstellungen nicht gewählt.',
            $eigen === null || ($teil !== 'kv' && !isset($z->ergebnis['hzv']['vertraege'][$teil])) => 'Für dieses Quartal gibt es keine geprüften Regeln.',
            $laut === null || $laut <= 0 || $eigen <= 0 => 'Auf einer Seite steht kein Betrag.',
            default => '',
        };
        $p = $grund === '' ? ($laut - $eigen) / $eigen * 100 : null;
        return ['q' => $q, 'grund' => $grund, 'bescheid' => $laut, 'eigen' => $eigen, 'prozent' => $p, 'luecken' => $grund === '' && ($teil === 'kv' ? $z->ergebnis['kv'] : $z->ergebnis['hzv']['vertraege'][$teil])['fehlt'] !== []];
    }

    // ---- Vorschlag
    /**
     * art: keine (nichts vergleichbar), passt (unter 0,5 %), schwankt (im Mittel ausgeglichen, aber weit auseinander), gross (über 15 %, keine Pauschale), vorschlag. p in Zehntelprozent. wahl = vorgewählt; warum = sonst der Grund.
     * @param list<array{q:string, prozent:float}> $l vergleichbare Quartale, das neueste zuerst
     * @return array{art:string, p:?int, wahl:bool, warum:string, aus:list<string>}
     */
    public static function vorschlag(array $l): array {
        $l = array_slice($l, 0, self::QUARTALE); $w = array_column($l, 'prozent'); $aus = array_column($l, 'q'); if (!$w) return ['art' => 'keine', 'p' => null, 'wahl' => false, 'warum' => '', 'aus' => []];
        sort($w); $n = count($w); $m = $n % 2 ? $w[intdiv($n, 2)] : ($w[$n / 2 - 1] + $w[$n / 2]) / 2; $p = (int)round(round($m * 10, 6)); $spanne = self::prozent((int)round($w[0] * 10)) . ' bis ' . self::prozent((int)round($w[$n - 1] * 10));
        $weit = $w[$n - 1] - $w[0] > self::SPANNE + 1e-9; $art = abs($m) < self::KLEIN ? ($weit ? 'schwankt' : 'passt') : (abs($p) > self::GROSS * 10 ? 'gross' : 'vorschlag');
        $warum = match (true) {
            $n === 1 => 'aus einem Quartal, noch unsicher',
            $w[0] < 0 && $w[$n - 1] > 0 => 'mal mehr, mal weniger: ' . $spanne,
            $weit => 'die Quartale liegen weit auseinander: ' . $spanne,
            default => '',
        };
        return ['art' => $art, 'p' => $p, 'wahl' => $art === 'vorschlag' && $warum === '', 'warum' => $warum, 'aus' => $aus];
    }
    public static function prozent(int $p): string { return ($p > 0 ? '+' : ($p < 0 ? '−' : '')) . number_format(abs($p) / 10, 1, ',', '.') . "\u{A0}%"; }

    /**
     * Alle Teile mit Bescheid. gilt = was gespeichert ist, neu = der Vorschlag ist seitdem ein anderer (nie still übernommen).
     * @return array<string, array{teil:string, name:string, quartale:list<array<string,mixed>>, vorschlag:array<string,mixed>, gilt:?array<string,mixed>, neu:bool, ab:string}>
     */
    public static function uebersicht(): array {
        $bestand = Bescheid::bestand(); $nach = BescheidWerte::nachtraege($bestand); $da = self::gespeichert(); $aus = $z = []; $werte = null;      // je Quartal nur einmal rechnen, auch bei vielen Verträgen
        foreach (self::bescheide($bestand) as $teil => $je) {
            $l = []; $gut = [];
            foreach (array_slice($je, 0, self::ANSEHEN, true) as $q => $d) {
                if (!isset($z[$q])) { $y = new Zuschlaege((string)$q); $z[$q] = [$y, $y->umsatz()]; }
                $l[] = $m = self::messen($teil, (string)$q, $d, $nach[$teil][$q] ?? null, ...$z[$q]); if ($m['grund'] === '') $gut[] = $m; if (count($gut) === self::QUARTALE) break;
            }
            $v = self::vorschlag($gut); $g = $da[$teil] ?? null;
            // Was sich gezielt übernehmen lässt, geht der Pauschale vor: Beides zusammen zählte denselben Unterschied zweimal
            if ($v['wahl'] && ($o = self::unterwegs($teil, $v['aus'], $werte ??= BescheidWerte::vorschlaege(), $z)) !== []) $v = ['wahl' => false, 'warum' => 'zuerst oben die Werte aus dem Bescheid übernehmen (' . implode(', ', array_slice($o, 0, 3)) . (count($o) > 3 ? ' und weitere' : '') . '), sonst zählt der Unterschied später doppelt'] + $v;
            $an = ($g['p'] ?? null) !== null;
            $aus[$teil] = ['teil' => $teil, 'name' => self::name($teil), 'quartale' => $l, 'vorschlag' => $v, 'gilt' => $g, 'ab' => Quartal::minus((string)array_key_first($je), -1),
                'neu' => $g === null ? $v['wahl'] : ($g['stand'] !== self::kennung($v) && ($an ? $v['art'] !== 'keine' : $v['wahl']))];
        }
        // Eingeschaltet, aber alle Bescheide dazu sind gelöscht: bleibt sichtbar und lässt sich ausschalten
        foreach ($da as $teil => $g) if ($g['p'] !== null && !isset($aus[$teil])) $aus[$teil] = ['teil' => (string)$teil, 'name' => self::name((string)$teil), 'quartale' => [], 'vorschlag' => self::vorschlag([]), 'gilt' => $g, 'ab' => $g['ab'], 'neu' => false];
        return $aus;
    }
    /** Offene Vorschläge unter „Werte übernehmen“, die an der Berechnung dieses Teils in diesen Quartalen etwas ändern; der Abzug der HZV gehört nicht dazu, er steht im Vergleich auf beiden Seiten. @param list<string> $quartale @param list<array<string,mixed>> $werte BescheidWerte::vorschlaege() @param array<string,array{0:Zuschlaege,1:array}> $z @return list<string> Namen */
    private static function unterwegs(string $teil, array $quartale, array $werte, array $z): array {
        $aus = [];
        foreach ($werte as $x) {
            $meins = $teil === 'kv' ? $x['feld'] === 'faelle_kv' : ($x['art'] === 'betrag' ? str_starts_with($x['feld'], "$teil.") : str_ends_with($x['feld'], ".$teil") && !Angaben::euro($x['feld']));
            if (!$meins || !in_array($x['q'], $quartale, true)) continue;
            if ($x['art'] === 'zahl' && ($a = $z[$x['q']][0]->angabe($x['feld'])) !== null && (float)$a === (float)$x['wert']) continue;      // dieselbe Zahl kommt schon aus der Datensicherung
            $aus[$x['name']] = true;
        }
        return array_map('strval', array_keys($aus));
    }
    private static function kennung(array $v): string { return $v['art'] . ':' . ($v['art'] === 'vorschlag' ? $v['p'] : ''); }

    /**
     * Die größten Unterschiede eines Quartals, der größte zuerst. art: fehlt (nur im Bescheid), zuviel (nur in der Berechnung), anders, quote (die KV zahlt nicht alles aus). Der Abzug wegen Mengenbegrenzung steht auf beiden Seiten und zählt hier nicht.
     * @return list<array{name:string, art:string, bescheid:?int, eigen:?int, gleich:bool}>
     */
    public static function abweichungen(string $teil, string $q, int $hoechstens = 3): array {
        $bestand = Bescheid::bestand(); $l = self::bescheide($bestand)[$teil][$q] ?? []; if (!$l) return []; $z = new Zuschlaege($q); $aus = [];
        if ($teil === 'kv') {
            $gop = array_merge(...array_map(static fn(array $d): array => $d['gop']['gkv'] ?? [], $l)); if (!$gop) return []; $je = []; $text = [];
            foreach ($z->zeilen['ebm'] ?? [] as $y) $text[Gruppen::schluessel('ebm', (string)$y['ziffer'])] ??= (string)$y['text'];
            foreach (BescheidWerte::kv($gop, $z) as $y) $je[$y['name']] = $y;
            // Zuschläge, die Praxisherz für mehrere Ziffern zusammen rechnet („92700 / 92701“), neben alle diese Ziffern stellen
            foreach ($z->ergebnis['kv']['posten'] ?? [] as $p) {
                if (preg_match('/^\d{5}[A-Z]?$/D', (string)$p['ziffer']) === 1) continue;
                preg_match_all('/\d{5}/', (string)$p['ziffer'], $m); $x = ['name' => trim($p['ziffer'] . ' ' . $p['name']), 'n' => null, 'betrag' => null, 'honorar' => null, 'en' => $p['n'] ?? null, 'eigen' => (int)$p['betrag']];
                foreach ($je as $n => $y) if (in_array(substr((string)$n, 0, 5), $m[0], true)) { foreach (['n', 'betrag', 'honorar'] as $f) $x[$f] = $x[$f] === null && $y[$f] === null ? null : (int)$x[$f] + (int)$y[$f]; $x['eigen'] += (int)$y['eigen']; unset($je[$n]); }
                $je[$x['name']] = $x;
            }
            foreach ($je as $y) $aus[] = ['name' => trim($y['name'] . (isset($text[$y['name']]) ? ' ' . mb_strimwidth($text[$y['name']], 0, 60, '…') : '')), 'bescheid' => $y['honorar'], 'eigen' => $y['eigen'], 'gleich' => $y['n'] !== null && $y['n'] === $y['en'],
                'art' => $y['betrag'] !== null && $y['eigen'] !== null && abs($y['betrag'] - $y['eigen']) * 2 < abs($y['honorar'] - $y['eigen']) ? 'quote' : ''];
        } else {
            $d = ['zeilen' => array_merge(...array_column($l, 'zeilen')), 'unbekannt' => []];
            foreach (BescheidWerte::hzv($teil, $q, $d, $z)['zeilen'] as $y) $aus[] = ['name' => $y['name'], 'bescheid' => $y['betrag'], 'eigen' => $y['eigen'], 'gleich' => $y['n'] !== null && $y['n'] === $y['en'], 'art' => ''];
        }
        $diff = static fn(array $y): int => abs((int)$y['bescheid'] - (int)$y['eigen']); $aus = array_filter($aus, static fn(array $y): bool => $diff($y) >= Zahl::EURO); usort($aus, static fn(array $a, array $b): int => $diff($b) <=> $diff($a));
        return array_map(static fn(array $y): array => ['art' => $y['art'] !== '' ? $y['art'] : ((int)$y['eigen'] === 0 ? 'fehlt' : ((int)$y['bescheid'] === 0 ? 'zuviel' : 'anders'))] + $y, array_slice($aus, 0, $hoechstens));
    }

    // ---- Speichern: Teil → {p: Zehntelprozent oder null = ausgeschaltet, ab: erstes Quartal, aus: Quartale des Vorschlags, leer = von Hand eingetragen, stand: damaliger Vorschlag, wer, zeit}
    /** @return array<string, array<string,mixed>> */
    public static function gespeichert(): array { return (array)Einst::lesen('erfahrung', []); }
    /** Nur auf Knopfdruck; gilt ab dem ersten Quartal nach dem neuesten Bescheid */
    public static function setzen(string $teil, string $prozent, string $wer): int {
        $x = self::uebersicht()[$teil] ?? null; if (($x['quartale'] ?? []) === []) throw new \InvalidArgumentException('Dazu gibt es keinen Bescheid mehr.');
        if (preg_match('/^([+−–-]?)(\d{1,2})(?:[.,](\d))?$/uD', str_replace([' ', "\u{A0}", '%'], '', $prozent), $m) !== 1) throw new \InvalidArgumentException('Bitte eine Zahl mit höchstens einer Stelle nach dem Komma eintragen, zum Beispiel -2,4.');
        $p = ((int)$m[2] * 10 + (int)($m[3] ?? 0)) * (in_array($m[1], ['', '+'], true) ? 1 : -1);
        if (abs($p) > self::HAND * 10) throw new \InvalidArgumentException('Bitte eine Zahl von -30 bis +30 eintragen.');
        if ($p === 0) throw new \InvalidArgumentException('Null ändert nichts. Zum Ausschalten bitte auf „Ausschalten“ klicken.');
        self::ablegen($teil, $p, $x, $wer); return $p;
    }
    public static function ausschalten(string $teil, string $wer): void { self::ablegen($teil, null, self::uebersicht()[$teil] ?? null, $wer); }
    private static function ablegen(string $teil, ?int $p, ?array $x, string $wer): void {
        Speicher::schreiben(static function () use ($teil, $p, $x, $wer): void {
            $alle = self::gespeichert(); if (($x['quartale'] ?? []) === []) unset($alle[$teil]); else $alle[$teil] = ['p' => $p, 'ab' => $x['ab'], 'aus' => $x['vorschlag']['art'] === 'vorschlag' && $x['vorschlag']['p'] === $p ? $x['vorschlag']['aus'] : [], 'stand' => self::kennung($x['vorschlag']), 'wer' => $wer, 'zeit' => Quartal::jetzt()];
            if ($alle) Einst::setzen('erfahrung', $alle); else Einst::weg('erfahrung');
        });
    }

    // ---- Anwenden, nur für die Anzeige
    /**
     * Was für dieses Quartal gilt: nichts vor „ab“ und nichts, wo der Bescheid schon da ist. @param array<string,array<string,mixed>> $umsatz Zuschlaege::umsatz()
     * @return list<array{teil:string, b:string, name:string, p:int, aus:list<string>, betrag:int}>
     */
    public static function fuer(string $q, array $umsatz): array {
        $l = Zahl::$geld ? array_filter(self::gespeichert(), static fn(array $x): bool => $x['p'] !== null && $q >= $x['ab']) : []; if (!$l) return [];
        $aus = []; $da = self::bescheide([$q => Bescheid::zum($q)]);
        foreach ($l as $teil => $x) if (!isset($da[$teil]) && ($w = self::basis((string)$teil, $umsatz)) !== null && $w !== 0) $aus[] = ['teil' => (string)$teil, 'b' => $teil === 'kv' ? 'kv' : 'hzv', 'name' => self::name((string)$teil), 'p' => $x['p'], 'aus' => $x['aus'], 'betrag' => self::anteil($w, $x['p'])];
        usort($aus, static fn(array $a, array $b): int => [$a['b'] !== 'kv', $a['name']] <=> [$b['b'] !== 'kv', $b['name']]);
        return $aus;
    }
    /** Zehntelprozent eines Betrags, kaufmännisch gerundet, ohne Fließkomma */
    public static function anteil(int $w, int $p): int { $x = $w * abs($p); return ($p < 0 ? -1 : 1) * (intdiv(abs($x) + 500, 1000)) * ($w < 0 ? -1 : 1); }
}
