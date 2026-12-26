<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Gelesene Bescheide neben der eigenen Rechnung und Vorschläge, welche Zahlen daraus in die Angaben gehören. Übernommen wird nur, was angehakt ist; gerechnet wird hier jedes Mal neu, der Browser schickt nur Kennungen. */
final class BescheidWerte {
    private const CENT = 10_000_000;
    public const FEHLER = ['buchung' => 'die Buchungen auf der ersten Seite', 'zwischensumme' => 'eine Zwischensumme der Detailübersicht', 'gesamtsumme' => 'eine Gesamtsumme der Detailübersicht', 'unlesbar' => 'eine unlesbare Zeile der Detailübersicht', 'zusammenfassung' => 'die Zusammenfassung', 'ziffern' => 'die Gesamtsumme je Ziffer', 'napa' => 'den Höchstwert oder die Quote', 'regelsumme' => 'die Summe einzelner Regeln', 'mitteilung' => 'die Gesamtsumme aller Regeln', 'richtigzeile' => 'einzelne Zeilen mit Patienten'];
    public const HINWEISE = ['seiten' => 'Im PDF fehlen Seiten.', 'seite1' => 'Die erste Seite und die Detailübersicht nennen verschiedene Summen. Vielleicht fehlt ein Teil.', 'faelle' => 'Die Übersicht der Behandlungsfälle fehlt, deshalb auch die Zahl der Eingeschriebenen.',
        'mehrere' => 'Es gibt noch einen Nachweis für dieses Quartal mit anderen Zahlen, vielleicht von einem anderen Arzt der Praxis. Hier stehen nur die Zahlen von einem. Hier fehlt die Nummer des Arztes. Bitte diesen hier noch einmal einlesen und danach den anderen. Hilft das nicht, lassen sie sich nicht zusammenzählen.',
        'ohne' => 'Es gibt noch einen Nachweis für dieses Quartal mit anderen Zahlen. Auf ihm ist nicht zu erkennen, zu welchem Arzt er gehört, deshalb zählt er nicht mit. Hier stehen nur die Zahlen von einem. Die der ganzen Praxis bitte von Hand eintragen. Gibt es keinen weiteren Arzt, diesen hier löschen und neu einlesen.'];
    /** Dann ist aus diesem Bescheid nichts vorgewählt */
    public static function unsicher(array $d): bool { return $d['fehler'] !== [] || $d['hinweise'] !== []; }

    public static function nano(int $cent): int { return $cent * self::CENT; }
    /** Bezeichnung einer Kennung aus dem Nachweis; kommt immer aus dem Paket, nie aus dem PDF */
    public static function name(string $id, array $x): string {
        if (str_starts_with($id, 'ziffer:')) return 'Ziffer ' . substr($id, 7);
        foreach ($x['zeilen'] ?? [] as $z) if ($z['id'] === $id) return $z['texte'][0];
        return 'nicht erkannte Leistungen';
    }

    // ---- Vergleich
    /**
     * Nachweis eines Vertrags Zeile für Zeile neben Praxisherz, die größten Unterschiede zuerst. betrag und eigen in Milliardstel Euro; null = keine Zahl dazu.
     * @return array{zeilen:list<array{name:string, n:?int, betrag:?int, en:?int, eigen:?int}>, frueher:list<array{q:string, name:string, n:int, betrag:int}>, verglichen:bool}
     */
    public static function hzv(string $v, string $q, array $d, ?Zuschlaege $z): array {
        $x = Regelwerk::nachweise()[$v] ?? ['zeilen' => []]; $paket = array_column($x['zeilen'], null, 'id'); $e = $z?->ergebnis['hzv']['vertraege'][$v] ?? null; $posten = array_column($e['posten'] ?? [], null, 'id'); unset($posten['kuerzung']);
        $ziffern = []; foreach ($z?->zeilen['hzv'] ?? [] as $y) if (Gruppen::stamm((string)$y['vertrag']) === $v) { $k = Gruppen::schluessel('hzv', (string)$y['ziffer']); $ziffern[$k] ??= ['n' => 0, 'summe' => 0, 'ziffer' => (string)$y['ziffer'], 'text' => (string)$y['text']]; $ziffern[$k]['n'] += (int)$y['anzahl']; $ziffern[$k]['summe'] += (int)$y['summe']; }
        $texte = []; foreach ($ziffern as $k => $y) $texte[Bescheid::norm($y['text'])][] = (string)$k;
        $je = $frueher = $alt = $da = $weg = []; $regeln = array_column($z?->hzv?->daten['vertraege'][$v]['posten'] ?? [], null, 'id'); $namen = array_column($regeln, 'name', 'id');
        $nach = []; foreach ($regeln as $r) if ($r['ohne_betrag'] ?? false) foreach ($r['zaehler'] ?? [] as $n) $nach[Gruppen::schluessel('hzv', $n)] = $r['id'];      // diese Ziffern bezahlt erst der Posten, in der Statistik stehen sie ohne Betrag
        $eigene = []; foreach ($x['zeilen'] as $y) foreach ($y['ziffern'] ?? [] as $n) if (!isset($nach[$k = Gruppen::schluessel('hzv', $n)])) $eigene[$k] = true;
        foreach ($d['zeilen'] as $y) {
            if ($y['q'] !== $q) { $alt[$y['q'] . '|' . $y['id']] ??= ['q' => $y['q'], 'name' => self::name($y['id'], $x), 'n' => 0, 'betrag' => 0]; $alt[$y['q'] . '|' . $y['id']]['n'] += $y['n']; $alt[$y['q'] . '|' . $y['id']]['betrag'] += self::nano($y['betrag']); continue; }
            $p = $paket[$y['id']]['posten'] ?? $nach[Gruppen::schluessel('hzv', $paket[$y['id']]['ziffern'][0] ?? '')] ?? null; $k = $p !== null ? "p:$p" : 'z:' . $y['id']; $je[$k] ??= ['id' => $y['id'], 'p' => $p, 'name' => $p !== null ? $namen[$p] ?? self::name($y['id'], $x) : self::name($y['id'], $x), 'n' => 0, 'betrag' => 0]; $je[$k]['n'] += $y['n']; $je[$k]['betrag'] += self::nano($y['betrag']);
        }
        $aus = [];
        foreach ($je as $y) {
            $en = $eigen = null;
            if ($y['p'] !== null) {
                // Der Zuschlag, den Praxisherz rechnet, und was unter seinen Ziffern schon mit Betrag in der Statistik steht; Ziffern mit eigener Zeile im Nachweis zählen dort
                $id = $y['p']; if (isset($posten[$id])) { $eigen = (int)$posten[$id]['betrag']; $en = $posten[$id]['n'] ?? null; $weg[$id] = true; }
                foreach (array_unique(array_filter([...$regeln[$id]['zaehler'] ?? [], $regeln[$id]['ziffer'] ?? ''])) as $n) {
                    $k = Gruppen::schluessel('hzv', $n); if (!isset($ziffern[$k]) || isset($eigene[$k]) || isset($da[$k])) continue;
                    if (($regeln[$id]['art'] ?? '') === 'je' || $ziffern[$k]['summe'] !== 0) { if (!isset($posten[$id])) $en += $ziffern[$k]['n']; $eigen += $ziffern[$k]['summe']; $da[$k] = true; }
                }
            } elseif ($y['p'] === null) {
                $l = str_starts_with($y['id'], 'ziffer:') ? [substr($y['id'], 7)] : ($paket[$y['id']]['ziffern'] ?? []); $l = array_filter(array_map(static fn(string $n): string => Gruppen::schluessel('hzv', $n), $l), static fn(string $n): bool => isset($ziffern[$n]));
                if (!$l) foreach ($paket[$y['id']]['texte'] ?? [] as $t) $l = [...$l, ...$texte[Bescheid::norm($t)] ?? []];
                foreach (array_unique($l) as $n) { $en += $ziffern[$n]['n']; $eigen += $ziffern[$n]['summe']; $da[$n] = true; }
            }
            $aus[] = ['name' => $y['name'], 'n' => $y['n'], 'betrag' => $y['betrag'], 'en' => $en, 'eigen' => $eigen];
        }
        foreach ($d['unbekannt'] as $u) if ($u['q'] === $q) $aus[] = ['name' => ($u['n'] === 1 ? 'eine Zeile' : $u['n'] . ' Zeilen') . ' nicht erkannt' . ($u['art'] === 'impfung' ? ' (Impfungen)' : ''), 'n' => null, 'betrag' => self::nano($u['betrag']), 'en' => null, 'eigen' => null];
            else $alt[$u['q'] . '|' . $u['art']] = ['q' => $u['q'], 'name' => 'nicht erkannte Leistungen', 'n' => $u['n'], 'betrag' => self::nano($u['betrag'])];
        // Was Praxisherz rechnet, der Nachweis aber nicht nennt
        foreach ($posten as $id => $p) if (!isset($weg[$id])) $aus[] = ['name' => $p['name'], 'n' => null, 'betrag' => null, 'en' => $p['n'] ?? null, 'eigen' => $p['betrag']];
        foreach ($ziffern as $k => $y) if (!isset($da[$k]) && $y['summe'] !== 0) $aus[] = ['name' => $y['ziffer'] . ' ' . $y['text'], 'n' => null, 'betrag' => null, 'en' => $y['n'], 'eigen' => $y['summe']];
        usort($aus, static fn(array $a, array $b): int => self::abstand($b) <=> self::abstand($a));
        ksort($alt); return ['zeilen' => $aus, 'frueher' => array_values($alt), 'verglichen' => $e !== null || $ziffern !== []];
    }
    /** Danach wird sortiert; ohne Gegenstück fehlt der ganze Betrag */
    private static function abstand(array $z): int { return abs((int)$z['betrag'] - (int)$z['eigen']); }

    /**
     * Honorar je Ziffer neben der eigenen Statistik. @param list<array{0:string,1:int,2:int,3:int,4:int}> $gop @param array{0:int,1:int,2:int}|null $unbekannt
     * @return list<array{name:string, n:?int, betrag:?int, honorar:?int, en:?int, eigen:?int}>
     */
    public static function kv(array $gop, ?Zuschlaege $z, bool $rest = true, ?array $unbekannt = null): array {
        $eigen = [];
        foreach ($z?->zeilen['ebm'] ?? [] as $y) { $k = Gruppen::schluessel('ebm', (string)$y['ziffer']); $eigen[$k] ??= [0, 0]; $eigen[$k][0] += (int)$y['anzahl']; $eigen[$k][1] += (int)$y['summe']; }
        foreach ($z?->ergebnis['kv']['posten'] ?? [] as $p) if (preg_match('/^\d{5}[A-Z]?$/D', (string)$p['ziffer']) === 1) { $eigen[$p['ziffer']] ??= [null, 0]; $eigen[$p['ziffer']][1] += (int)$p['betrag']; }
        $je = [];
        foreach ($gop as [$g, , $n, $b, $h]) {
            $kurz = (string)preg_replace('/[A-Z]+$/D', '', $g); $k = !isset($eigen[$g]) && isset($eigen[$kurz]) ? $kurz : $g;      // „03230V“ zählt in der Statistik mit der 03230
            $je[$k] ??= [0, 0, 0]; $je[$k][0] += $n; $je[$k][1] += self::nano($b); $je[$k][2] += self::nano($h);
        }
        // Umgekehrt: Nennt der Bescheid nur die 03220, zählt die eigene 03220H dort mit
        foreach ($eigen as $k => [$n, $b]) if (!isset($je[$k]) && ($kurz = Patientenhinweise::norm((string)$k, 'ebm')) !== (string)$k && isset($je[$kurz])) { $eigen[$kurz] = [($eigen[$kurz][0] ?? 0) + (int)$n, ($eigen[$kurz][1] ?? 0) + $b]; unset($eigen[$k]); }
        $aus = []; foreach ($je as $k => [$n, $b, $h]) $aus[] = ['name' => (string)$k, 'n' => $n, 'betrag' => $b, 'honorar' => $h, 'en' => $eigen[$k][0] ?? null, 'eigen' => $eigen[$k][1] ?? null];
        if ($rest) foreach ($eigen as $k => [$n, $b]) if (!isset($je[$k]) && $b !== 0) $aus[] = ['name' => (string)$k, 'n' => null, 'betrag' => null, 'honorar' => null, 'en' => $n, 'eigen' => $b];
        if ($unbekannt !== null) $aus[] = ['name' => ($unbekannt[0] === 1 ? 'eine Zeile' : $unbekannt[0] . ' Zeilen') . ' nicht erkannt', 'n' => null, 'betrag' => self::nano($unbekannt[1]), 'honorar' => self::nano($unbekannt[2]), 'en' => null, 'eigen' => null];
        usort($aus, static fn(array $a, array $b): int => [self::abstand($b), $a['name']] <=> [self::abstand($a), $b['name']]);
        return $aus;
    }

    // ---- Werte übernehmen
    /**
     * Alle Vorschläge aus allen Bescheiden, die von dem abweichen, was schon dasteht. Vorgewählt ist nur, wo noch nichts steht und der Bescheid vollständig ist und aufgeht.
     * @return list<array{id:string, q:string, wo:string, art:string, feld:string, name:string, alt:?string, neu:string, wert:string, wahl:bool, hinweis:string, bis?:string}>
     */
    public static function vorschlaege(): array {
        $aus = []; $gewaehlt = Einst::vertraege(); $nachweise = Regelwerk::nachweise(); $neuest = null; $bestand = Bescheid::bestand(); $einzel = []; $nach = self::nachtraege($bestand);
        foreach ($bestand as $q => $l) foreach ($l as $b) if ($b['art'] === 'hzv') foreach (self::einzel($b['daten'], (string)$q, $b['vertrag'], $nachweise[$b['vertrag']] ?? ['zeilen' => []]) as $k => $w) $einzel[$k][(string)$q] = $w;
        foreach ($bestand as $q => $l) foreach ($l as $b) {
            $q = (string)$q; $d = $b['daten']; $fehlt = BescheidTeile::fehlt($b) !== null; $ok = !self::unsicher($d) && !$fehlt; $n = count(Bescheid::teile($b)); $v = $b['vertrag']; $stand = Regelstand::hzv($q); $da = Angaben::quartal($q);
            if ($b['art'] === 'honorar' && $d['mit_honorar'] !== null) self::zahl($aus, $q, 'KV', Angaben::jeQuartal([], null)['KV'], $da, 'faelle_kv', (float)$d['mit_honorar'], $ok, 'Fälle mit Honorar. Reine HZV-Fälle haben kein KV-Honorar und zählen hier nicht mit.' . ($n > 1 ? ' Aus ' . $n . ' Bescheiden zusammen.' : ''));
            if ($b['art'] !== 'hzv' || !in_array($v, $gewaehlt, true)) continue;
            $neuest ??= $q; $wo = $nachweise[$v]['kurz'] ?? $v; $f = Angaben::jeQuartal([$v], $stand)[$v] ?? []; $x = $nachweise[$v] ?? ['zeilen' => []]; $regeln = $stand?->daten['vertraege'][$v] ?? ['posten' => []];
            foreach (["e.$v" => [$d['faelle'][$q][3] ?? null, 'laut Übersicht der Behandlungsfälle'], ...self::anzahlen($d, $q, $v, $x, $regeln),
                "kb.$v" => [($d['buchung']['leistung'] + $d['buchung']['impfung']) / 100, 'Vertragsleistungen und Impfungen, erste Seite'], "kg.$v" => [$d['obergrenze'] === null ? null : $d['obergrenze'] / 100, 'erste Seite']] as $feld => [$w, $h]) {
                if ($w === null || ($feld === "kg.$v" && !isset($da[$feld]) && ($o = Regelwerk::hzvGrenzen($q)[$v]['obergrenze'] ?? null) !== null && $w >= $o['von'] && $w <= $o['bis'])) continue;      // steht schon so im Vertrag
                self::zahl($aus, $q, $wo, $f, $da, $feld, (float)$w, $ok, $h);
            }
            self::kuerzung($aus, $q, $v, $wo, $f, $da, $d['buchung']['kuerzung'], $nach[$v][$q] ?? null, $ok); unset($nach[$v][$q]);
            // Bei mehreren Ärzten gilt die Summe; die Obergrenze je Eingeschriebenem ist keine
            if ($n > 1 || $fehlt) foreach ($aus as $i => $y) if ($y['q'] === $q && $y['art'] === 'zahl' && str_ends_with($y['feld'], ".$v") && !str_starts_with($y['feld'], 'kg.')) $aus[$i]['hinweis'] .= ($n > 1 ? ', aus ' . $n . ' Nachweisen zusammen' : '') . ($fehlt ? ', vermutlich fehlt noch ein Nachweis' : '');
            if ($stand !== null) self::betraege($aus, $q, $v, $wo, $einzel, $stand);
            if ($q === $neuest) self::dauerhaft($aus, $q, $v, $wo, $d, $ok);
        }
        // Nachgeholte Kürzungen für Quartale, deren eigener Nachweis nicht gelesen ist
        foreach ($nach as $v => $je) if (in_array((string)$v, $gewaehlt, true)) foreach ($je as $q => $w) self::kuerzung($aus, (string)$q, (string)$v, $nachweise[$v]['kurz'] ?? (string)$v, Angaben::jeQuartal([(string)$v], Regelstand::hzv((string)$q))[$v] ?? [], Angaben::quartal((string)$q), null, $w, false);
        return array_values($aus);
    }
    /** Kürzungen, die ein Nachweis für ein früheres Quartal nachholt, gehören dorthin. Nennen zwei Nachweise desselben Arztes denselben Betrag für dasselbe Quartal, ist es dieselbe Kürzung; ist der Arzt nicht bekannt, ebenso. @return array<string, array<string, array{cent:int, aus:list<string>, je:list<int>, ok:bool}>> Vertrag → gekürztes Quartal */
    public static function nachtraege(array $bestand): array {
        $aus = $da = [];
        foreach ($bestand as $q => $l) foreach ($l as $alle) if ($alle['art'] === 'hzv') foreach (Bescheid::teile($alle) as $b) foreach ($b['daten']['buchung']['kuerzung_frueher'] as $von => $c) {
            $v = $b['vertrag']; $s = (string)$b['stelle']; $schon = $da["$v|$von|$c"] ?? []; if ($c === 0 || isset($schon[$s]) || array_filter(array_keys($schon), static fn(string $y): bool => BescheidTeile::unklarZu($y, $s))) continue; $da["$v|$von|$c"][$s] = true;
            $aus[$v][$von] ??= ['cent' => 0, 'aus' => [], 'je' => [], 'ok' => true]; $aus[$v][$von]['cent'] += $c; $aus[$v][$von]['je'][] = $c; if (!in_array((string)$q, $aus[$v][$von]['aus'], true)) $aus[$v][$von]['aus'][] = (string)$q; $aus[$v][$von]['ok'] = $aus[$v][$von]['ok'] && !self::unsicher($alle['daten']) && BescheidTeile::fehlt($alle) === null;
        }
        return $aus;
    }
    /**
     * Kürzung eines Quartals: laut eigenem Nachweis plus alles, was spätere dafür nachholen. Ohne eigenen kommt nur dazu, was noch nicht übernommen ist („kuerzung_nach“); so wird nichts doppelt gezählt, auch nicht beim zweiten Einlesen.
     * @param ?int $eigen Cent laut eigenem Nachweis, null = nicht gelesen @param array{cent:int, aus:list<string>, je:list<int>, ok:bool}|null $nach
     */
    private static function kuerzung(array &$aus, string $q, string $v, string $wo, array $f, array $da, ?int $eigen, ?array $nach, bool $ok): void {
        $feld = "kz.$v"; $alt = isset($da[$feld]) ? (int)round($da[$feld] * 100) : null; $schon = self::enthalten($v, $q, $alt, $eigen, $nach); $n = $nach['cent'] ?? 0; $neu = $eigen === null ? (int)$alt + $n - $schon : $eigen + $n;
        $woher = implode(' und ', array_map(Quartal::name(...), array_reverse($nach['aus'] ?? [])));
        self::zahl($aus, $q, $wo, $f, $da, $feld, $neu / 100, $ok && ($nach['ok'] ?? true), $n === 0 ? 'erste Seite' : ($eigen === null ? 'nachgeholt laut Nachweis ' . $woher . '. Der Nachweis dieses Quartals selbst ist nicht gelesen' . ((int)$alt === 0 ? '' : '. ' . self::schoen($feld, ($n - $schon) / 100) . ' kommen zu den eingetragenen ' . self::schoen($feld, $alt / 100) . ' dazu' . ($schon > 0 ? '' : '. Bitte prüfen, ob sie darin schon enthalten sind')) : 'erste Seite, dazu ' . self::schoen($feld, $n / 100) . ' nachgeholt laut Nachweis ' . $woher));
        if (!isset($aus["$q|$feld"])) return;
        $aus["$q|$feld"]['nach'] = $n; if ($alt !== null && $eigen !== null && $alt === $eigen + $schon && $neu > $alt) $aus["$q|$feld"]['wahl'] = $ok && ($nach['ok'] ?? true);      // was dasteht, stammt aus demselben Nachweis; dazu kommt nur der Nachtrag
    }
    /** Wie viel der nachgeholten Kürzungen steckt schon im eingetragenen Wert? Was übernommen wurde, ist gemerkt; von Hand Eingetragenes zählt, wenn es genau aufgeht (nur Nachträge oder eigener Nachweis und Nachträge, der älteste zuerst). */
    public static function enthalten(string $v, string $q, ?int $alt, ?int $eigen, ?array $nach): int {
        if ($alt === null) return 0; $schon = (int)(Einst::lesen('kuerzung_nach', [])["$v|$q"] ?? 0); $s = 0;
        foreach (array_reverse($nach['je'] ?? []) as $c) { $s += $c; if ($alt === (int)$eigen + $s) $schon = max($schon, $s); }
        return $schon;
    }
    /** Vor dem Löschen eines Nachweises: Ohne ihn wäre nicht mehr zu sehen, dass die Nachträge im eingetragenen Wert schon enthalten sind */
    public static function kuerzungMerken(string $q, string $v): void {
        $bestand = Bescheid::bestand(); $w = Angaben::quartal($q)["kz.$v"] ?? null; if ($w === null) return;
        foreach ($bestand[$q] ?? [] as $b) if ($b['art'] === 'hzv' && $b['vertrag'] === $v && ($s = self::enthalten($v, $q, (int)round($w * 100), $b['daten']['buchung']['kuerzung'], self::nachtraege($bestand)[$v][$q] ?? null)) > 0) Einst::setzen('kuerzung_nach', ["$v|$q" => $s] + Einst::lesen('kuerzung_nach', []));
    }
    /** Was sich aus der Detailübersicht zählen lässt: Patienten mit Kontakt (auch je Altersstufe), Chroniker und Posten, die sonst von Hand einzutragen sind. Ohne Korrekturen. @return array<string, array{0:int, 1:string}> Feld → Anzahl und Herkunft */
    private static function anzahlen(array $d, string $q, string $v, array $x, array $regeln): array {
        $paket = array_column($x['zeilen'], null, 'id'); $hand = array_column(array_filter($regeln['posten'], static fn(array $p): bool => $p['art'] === 'angabe'), 'feld', 'id'); $aus = [];
        foreach ($d['zeilen'] as $z) {
            if ($z['q'] !== $q || isset($z['korr'])) continue;
            $y = $paket[$z['id']] ?? []; $p = $y['posten'] ?? ''; $art = $y['zaehlt'] ?? ['p2' => 'k', 'p3' => 'c'][$p] ?? null;
            if ($art === null && !isset($hand[$p])) continue;
            $feld = ($art ?? $hand[$p]) . ".$v"; $aus[$feld] ??= [0, ($art === null ? 'Anzahl bei' : 'Versicherte bei') . ' „' . $y['texte'][0] . '“']; $aus[$feld][0] += $art === null ? $z['n'] : $z['vers'];
        }
        // Eine Altersstufe, die im vollständigen Nachweis fehlt, hatte keinen Patienten
        $stufen = Rechnung::stufen($regeln); if (array_filter(array_keys($aus), static fn(string $n): bool => preg_match('/^k[1-9]\./', $n) === 1) && !array_filter($d['unbekannt'], static fn(array $u): bool => $u['q'] === $q && $u['art'] === 'leistung')) foreach (array_keys($stufen) as $i) $aus['k' . ($i + 1) . ".$v"] ??= [0, 'steht nicht im Nachweis'];
        return $aus;
    }
    private static function text(float $w): string { return str_replace('.', ',', rtrim(rtrim(number_format($w, 2, '.', ''), '0'), '.')); }
    private static function schoen(string $feld, float $w): string { return Angaben::euro($feld) ? Zahl::euro((int)round($w * Zahl::EURO)) : Zahl::tausend((int)$w); }
    private static function zahl(array &$aus, string $q, string $wo, array $felder, array $da, string $feld, float $w, bool $ok, string $hinweis): void {
        if (!isset($felder[$feld]) || $w < 0 || $w > $felder[$feld][3]) return;
        $alt = isset($da[$feld]) ? (float)$da[$feld] : null; if ($alt !== null && abs($alt - $w) < 0.005) return;
        $aus["$q|$feld"] = ['id' => "$q|$feld", 'q' => $q, 'wo' => $wo, 'art' => 'zahl', 'feld' => $feld, 'name' => $felder[$feld][1], 'alt' => $alt === null ? null : self::schoen($feld, $alt), 'neu' => self::schoen($feld, $w), 'wert' => self::text($w), 'wahl' => $ok && $alt === null, 'hinweis' => $hinweis];
    }
    /** Einzelbetrag je Posten, wenn der Nachweis nur einen nennt. @return array<string,int> „<Vertrag>.<Posten>“, bei Altersstufen „….<Stufe>“ → Cent */
    private static function einzel(array $d, string $q, string $v, array $x): array {
        $p = array_column($x['zeilen'], 'posten', 'id'); $stufe = array_column($x['zeilen'], 'zaehlt', 'id'); $stufen = Rechnung::stufen(Regelstand::hzv($q)?->daten['vertraege'][$v] ?? ['posten' => []]); $je = [];
        foreach ($d['zeilen'] as $z) if ($z['q'] === $q && !isset($z['korr']) && isset($p[$z['id']])) $je["$v." . $p[$z['id']] . (preg_match('/^k([1-9])$/D', $stufe[$z['id']] ?? '', $m) ? '.' . ($stufen[$m[1] - 1] ?? '') : '')][$z['einzel']] = true;
        return array_map(array_key_first(...), array_filter($je, static fn(array $l): bool => count($l) === 1));
    }
    /** Einzelbeträge, die vom geltenden Betrag abweichen. Nennt ein späterer Nachweis einen anderen, gilt der Betrag nur bis dahin („bis“). @param array<string, array<string,int>> $einzel Betrag → Quartal → Cent */
    private static function betraege(array &$aus, string $q, string $v, string $wo, array $einzel, Regelstand $s): void {
        $alle = Regelstand::betraege($s->daten);
        foreach ($einzel as $k => $je) {
            if (!isset($je[$q], $alle[$k]) || !str_starts_with($k, "$v.")) continue;
            $w = $je[$q] / 100; $bis = ''; foreach ($je as $x => $c) if ((string)$x > $q && $c !== $je[$q] && ($bis === '' || (string)$x < $bis)) $bis = (string)$x; $gilt = Regelstand::betrag($s->daten, $k, Angaben::eigene(), $q); if ($gilt['wert'] !== null && abs($gilt['wert'] - $w) < 0.005) continue;
            $aus["$q|b:$k"] = ['id' => "$q|b:$k", 'q' => $q, 'wo' => $wo, 'art' => 'betrag', 'feld' => $k, 'name' => 'Betrag: ' . $alle[$k]['name'], 'alt' => $gilt['wert'] === null ? null : self::schoen('kz.', $gilt['wert']), 'neu' => self::schoen('kz.', $w), 'wert' => number_format($w, 2, ',', ''), 'wahl' => false, 'hinweis' => $bis === '' ? 'gilt dann ab diesem Quartal weiter' : 'gilt dann nur bis zum ' . Quartal::name(Quartal::minus($bis, 1)) . ', danach nennt der Nachweis einen anderen', 'bis' => $bis];
        }
    }
    /** Mitgliedschaft im Verband: nur aus dem neuesten Quartal. Qualitätsmerkmale übernimmt „Ärzte und Qualifikationen“ (Klasse Qualifikationen). */
    private static function dauerhaft(array &$aus, string $q, string $v, string $wo, array $d, bool $ok): void {
        $fragen = Angaben::fragen(Angaben::vertraege()); $da = Angaben::dauerhaft(); $satz = $d['buchung']['satz'];
        $frage = static function (string $feld, bool $w, string $hinweis) use (&$aus, $fragen, $da, $q, $wo, $ok): void {
            if (!isset($fragen[$feld]) || ($da[$feld] ?? null) === $w || isset($aus["a:$feld"])) return;
            $aus["a:$feld"] = ['id' => "a:$feld", 'q' => '', 'wo' => 'Dauerhaft', 'art' => 'angabe', 'feld' => $feld, 'name' => $fragen[$feld][2], 'alt' => isset($da[$feld]) ? ($da[$feld] ? 'ja' : 'nein') : null, 'neu' => $w ? 'ja' : 'nein', 'wert' => $w ? '1' : '0', 'wahl' => $ok && !isset($da[$feld]), 'hinweis' => $hinweis . ' (' . $wo . ', ' . Quartal::name($q) . ')'];
        };
        if ($satz !== null && ($s = Regelstand::hzv($q)) !== null) {
            $b = Regelstand::betraege($s->daten); $m = $b["$v.abzug.mitglied"]['wert'] ?? $b['abzug.mitglied']['wert'] ?? null; $a = $b["$v.abzug.andere"]['wert'] ?? $b['abzug.andere']['wert'] ?? null;
            if ($m !== $a && $m !== null && abs($satz / 100 - $m) < 0.005) $frage('verband', true, 'Verwaltungskosten ' . self::text($satz / 100) . ' %, der Satz für Mitglieder'); elseif ($m !== $a && $a !== null && abs($satz / 100 - $a) < 0.005) $frage('verband', false, 'Verwaltungskosten ' . self::text($satz / 100) . ' %, der Satz ohne Mitgliedschaft');
        }
        // Was bezahlt wurde, ist gemeldet (Qualifikationen gehören zu „Ärzte und Qualifikationen“); ein Betrag, den die Praxis eintragen müsste, ist die Summe seiner Zeilen
        $posten = array_column(Regelwerk::nachweise()[$v]['zeilen'] ?? [], 'posten', 'id'); $r = Regelstand::hzv($q)?->daten['vertraege'][$v] ?? ['posten' => [], 'angaben' => []]; $regeln = array_column($r['posten'], null, 'id'); $summe = [];
        foreach ($d['zeilen'] as $z) if ($z['q'] === $q && !isset($z['korr']) && $z['betrag'] > 0 && ($s = $regeln[$posten[$z['id']] ?? '']['schalter'] ?? null) !== null && !Angaben::zentral($s)) if (($r['angaben'][$s]['art'] ?? '') === 'ja') $frage($s, true, 'im Nachweis bezahlt'); elseif (($r['angaben'][$s]['art'] ?? '') === 'komma') $summe[$s][$z['id']][$z['einzel']] = true;
        foreach ($summe as $feld => $je) {
            $w = array_sum(array_map(array_key_first(...), $je)) / 100; if (max(array_map(count(...), $je)) > 1 || !isset($fragen[$feld]) || $w > $fragen[$feld][5] || abs(($da[$feld] ?? -1) - $w) < 0.005) continue;
            $aus["a:$feld"] = ['id' => "a:$feld", 'q' => '', 'wo' => 'Dauerhaft', 'art' => 'angabe', 'feld' => $feld, 'name' => $fragen[$feld][2], 'alt' => isset($da[$feld]) ? self::schoen('kz.', (float)$da[$feld]) : null, 'neu' => self::schoen('kz.', $w), 'wert' => self::text($w), 'wahl' => $ok && !isset($da[$feld]), 'hinweis' => 'Summe der Einzelbeträge im Nachweis (' . $wo . ', ' . Quartal::name($q) . ')'];
        }
    }
    /** VERAH laut Nachweis gemeldet, in den Angaben aber nicht: nur ein Hinweis, die Wochenstunden stehen dort nicht */
    public static function verah(): bool {
        $da = Angaben::dauerhaft()['verah_std'] ?? null; if (($da !== null && $da !== '0') || !isset(Angaben::fragen(Angaben::vertraege())['verah_std'])) return false;
        foreach (Bescheid::bestand() as $l) { $n = array_filter($l, static fn(array $b): bool => $b['art'] === 'hzv'); if ($n) return max(array_map(static fn(array $b): int => (int)$b['daten']['verah'], $n)) > 0; }
        return false;
    }
    /** @param list<string> $ids @return int übernommene Werte */
    public static function uebernehmen(array $ids): int {
        return Speicher::schreiben(static function () use ($ids): int {
            $l = array_filter(self::vorschlaege(), static fn(array $x): bool => in_array($x['id'], $ids, true)); if (!$ids) throw new \InvalidArgumentException('Es ist nichts angehakt.');
            if (count($l) !== count(array_unique($ids))) throw new \InvalidArgumentException('Die Vorschläge haben sich inzwischen geändert. Bitte noch einmal ansehen.');
            $je = $b = $a = $bis = []; foreach ($l as $x) match ($x['art']) { 'zahl' => $je[$x['q']][$x['feld']] = $x['wert'], 'betrag' => $b[$x['q']][$x['feld']] = $x['wert'], default => $a[$x['feld']] = $x['wert'] };
            foreach ($je as $q => $in) Angaben::quartalErgaenzen((string)$q, $in, Regelstand::hzv((string)$q), Einst::vertraege());
            $nach = Einst::lesen('kuerzung_nach', []); foreach ($l as $x) if (isset($x['nach'])) $nach[substr($x['feld'], 3) . '|' . $x['q']] = $x['nach']; Einst::setzen('kuerzung_nach', array_filter($nach));
            foreach ($l as $x) if (($x['bis'] ?? '') !== '') $bis[$x['q']][$x['feld']] = $x['bis'];
            foreach ($b as $q => $in) Angaben::betraegeErgaenzen((string)$q, $in, $bis[$q] ?? []);
            if ($a) Angaben::fragenSpeichern($a);
            return count($l);
        });
    }
}
