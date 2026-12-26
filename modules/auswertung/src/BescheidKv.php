<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Honorarbescheid der KV: Honorarzusammenstellung (Summen, Honorar je Ziffer, Auszahlungsquoten) und Bewertung des NäPa-Zuschlags. Beide dürfen in einem großen PDF zwischen anderen Anlagen stehen; gelesen werden nur ihre Seiten.
 * Kurztexte der Ziffern bleiben draußen: In ihnen kann der Ort der Praxis stehen. Zeilen mit einer Zahl, die keine bekannte Ziffer ist, zählen nur mit. Welche Überschrift was bedeutet, steht im Paket der KV („bescheid“).
 */
final class BescheidKv {
    private const M = Bescheid::GELD, N = Bescheid::GANZ;

    /** @param list<string> $seiten @param array<string,mixed> $x @return list<array{art:string, vertrag:string, quartal:string, datum:string, daten:array<string,mixed>, leute?:list<array<string,mixed>>}> */
    public static function lesen(array $seiten, array $x): array {
        $je = ['honorar' => [], 'napa' => [], 'richtig' => []];
        foreach ($seiten as $nr => $s) {
            $kopf = array_map(trim(...), array_slice(explode("\n", ltrim($s, "\n")), 0, 3));
            foreach ($je as $art => $_) if (isset($x[$art]) && array_filter($kopf, static fn(string $z): bool => str_starts_with($z, $x[$art]['titel']))) $je[$art][$nr + 1] = $s;
        }
        $aus = [];
        foreach (array_filter($je) as $art => $l) {
            // Das Quartal steht im Kopf der Seite. Im Text einer Regel kann ein anderes genannt sein; der beginnt erst hinter dem Tabellenkopf oder einer Kennung
            $text = implode("\n", $l); $oben = $art === 'richtig' ? implode("\n", array_map(static fn(string $s): string => (string)preg_split('/^\s{0,1}[A-Z]{2}\d{5}:|Patientenname/mu', $s, 2)[0], $l)) : $text; preg_match_all('/\bQuartal\s+([1-4])\/(20\d\d)\b/u', $oben, $m); $q = array_unique(array_map(static fn(string $a, string $b): string => "$b-$a", $m[1], $m[2]));
            if (count($q) !== 1) throw new \InvalidArgumentException(count($q) > 1 ? 'In der Datei stehen Bescheide für mehrere Quartale. Bitte jeden als eigene Datei nehmen.' : 'Auf dem Bescheid ist kein Quartal zu erkennen.');
            if (preg_match_all('/Betriebsstättennummer:?\h+(\d{9})\b/u', $oben, $m) && count(array_unique($m[1])) > 1) throw new \InvalidArgumentException('In der Datei stehen Bescheide für mehrere Betriebsstätten. Bitte die Seiten jeder Betriebsstätte als eigene Datei speichern und einzeln einlesen. Es wurde nichts übernommen.');
            // Der Tag steht am Fuß jeder Seite hinter dem Titel
            $aus[] = ['art' => $art, 'vertrag' => '', 'quartal' => reset($q), 'datum' => preg_match('/^\s*20\d{3}\s+-.*?\s(\d\d\.\d\d\.20\d\d)(?:\s+\d\d:\d\d(?::\d\d)?)?\s*$/mu', $text, $m) ? Bescheid::tag($m[1]) : '', 'stelle' => BescheidTeile::ausKv($oben)] + match ($art) { 'honorar' => ['daten' => self::honorar($l, $x['honorar'])], 'napa' => ['daten' => self::napa($text)], default => BescheidRichtig::lesen($l, $x['richtig']) };
        }
        return $aus;
    }

    /** @param list<string> $seiten */
    private static function honorar(array $seiten, array $x): array {
        $summen = $gop = $schluss = $fehler = $unbekannt = []; $bekannt = Regelwerk::ziffern(); $muster = '/^(?:' . implode('|', array_map(static fn(string $t): string => str_replace('*', '\d*', $t), $x['ziffern'] ?? ['-'])) . ')$/D'; $mit = $wert = null; $quoten = []; $buch = Bescheid::buch(array_map(static fn(string $t): array => [$t], $x['arten']));
        $titel = ['gkv' => preg_quote($x['gkv'], '/'), 'sonst' => preg_quote($x['sonst'], '/')];
        foreach ($seiten as $s) {
            $teil = ''; foreach ($titel as $n => $t) if (preg_match("/^\\s*$t/mu", $s)) $teil = $n;
            if ($teil !== '') { self::ziffern($s, $teil, $gop, $schluss, $fehler); continue; }
            if (str_contains($s, $x['quoten'])) { array_push($quoten, ...self::quoten($s, $buch)); continue; }
            foreach ($x['summen'] as $n => $t) if (preg_match('/^\s*' . preg_quote($t, '/') . '\s+(' . self::N . ')\s+(' . self::M . ')\s*$/mu', $s, $m)) $summen[$n] = [Bescheid::ganz($m[1]), Bescheid::cent($m[2])];
            if (preg_match('/^\s*Fälle mit Honorar\s+(' . self::N . ')\s*$/mu', $s, $m)) $mit = Bescheid::ganz($m[1]);
            if (preg_match('/^\s*\*?\s*Fallwert\s+(' . self::M . ')\s*$/mu', $s, $m)) $wert = Bescheid::cent($m[1]);
        }
        if (!isset($summen['gesamt']) && !$gop) throw new \InvalidArgumentException('In der Datei fehlen Zusammenfassung und Honorar je Ziffer. Bitte das vollständige PDF nehmen. Es wurde nichts übernommen.');
        // Die KV rundet jede Zeile einzeln und weist selbst auf kleine Abweichungen hin
        $nah = static fn(int $a, int $b, int $zeilen): bool => abs($a - $b) <= max(5, $zeilen);
        foreach ([['gkv', 'ersatz', 'regional'], ['gesamt', 'gkv', 'sonst']] as [$s, $a, $b]) if (isset($summen[$s]) && ($summen[$s][0] !== ($summen[$a][0] ?? 0) + ($summen[$b][0] ?? 0) || !$nah($summen[$s][1], ($summen[$a][1] ?? 0) + ($summen[$b][1] ?? 0), 2))) $fehler[] = 'zusammenfassung';
        if (!isset($summen['gesamt']) || $mit === null || $wert === null || $mit < 1 || abs($summen['gesamt'][1] - $mit * $wert) > $mit) $fehler[] = 'zusammenfassung';
        foreach ($gop as $n => $l) if (!isset($schluss[$n]) || !$nah($schluss[$n][0], array_sum(array_column($l, 3)), count($l)) || !$nah($schluss[$n][1], array_sum(array_column($l, 4)), count($l))) $fehler[] = 'ziffern';
        foreach ($gop as $n => $l) {
            $gop[$n] = [];
            foreach ($l as $z) if (isset($bekannt[$k = substr($z[0], 0, 5)]) || preg_match($muster, $k) === 1) $gop[$n][] = $z; else { $unbekannt[$n] ??= [0, 0, 0]; $unbekannt[$n][0]++; $unbekannt[$n][1] += $z[3]; $unbekannt[$n][2] += $z[4]; }
        }
        return ['fehler' => array_values(array_unique($fehler)), 'hinweise' => [], 'summen' => $summen, 'mit_honorar' => $mit, 'fallwert' => $wert, 'gop' => $gop, 'unbekannt' => $unbekannt, 'gop_summen' => $schluss, 'quoten' => $quoten];
    }
    /** Zeilen „Ziffer, Kurztext, Zuordnung, Häufigkeit, Gesamtbetrag, Honorar“ → [Ziffer, Zuordnung, Häufigkeit, Betrag, Honorar] */
    private static function ziffern(string $s, string $teil, array &$gop, array &$schluss, array &$fehler): void {
        foreach (explode("\n", $s) as $z) {
            if (preg_match('/^\s*(\d{5}[A-Z]{0,2})\s+(?:\S.*?\s+)?(\d{1,3})\s+(' . self::N . ')\s+(' . self::M . ')\s+(' . self::M . ')\s*$/u', $z, $m)) $gop[$teil][] = [$m[1], (int)$m[2], Bescheid::ganz($m[3]), Bescheid::cent($m[4]), Bescheid::cent($m[5])];
            elseif (preg_match('/^\s*Gesamtsumme\s+(' . self::M . ')\s+(' . self::M . ')\s*$/u', $z, $m)) $schluss[$teil] = [Bescheid::cent($m[1]), Bescheid::cent($m[2])];
            elseif (preg_match('/^\s*\d{5}[A-Z]{0,2}\s.*\d,\d\d\s*$/u', $z)) $fehler[] = 'ziffern';
        }
    }
    /** Quote der Hausärzte je Leistungsart; steht nur eine Zahl da, entscheidet ihre Spalte. @return list<array{0:int, 1:int, 2:int}> Leistungsart, Zuordnung, Quote in Zehntausendstel Prozent */
    private static function quoten(string $s, array $buch): array {
        $l = []; $ha = $fa = [];
        foreach (explode("\n", $s) as $z) {
            if (!preg_match('/^\s*(.*?)\s*(?<!\S)(\d{1,3})\s+(\d{1,4},\d{4})(?:\s+(\d{1,4},\d{4}))?\s*$/u', $z, $m)) { if (trim($z) !== '') $l[] = [trim($z), null]; continue; }
            $ende = mb_strlen(substr($z, 0, (int)strpos($z, $m[3]))) + strlen($m[3]);
            if (isset($m[4])) { $ha[] = $ende; $fa[] = mb_strlen(rtrim($z)); }
            $l[] = [$m[1], [(int)$m[2], (int)str_replace(',', '', $m[3]), isset($m[4]) ? 0 : $ende]];
        }
        $aus = []; $mitte = $ha ? (array_sum($ha) / count($ha) + array_sum($fa) / count($fa)) / 2 : null;
        foreach (Bescheid::verbinden($l, $buch) as [$id, [$zu, $quote, $ende]]) if ($id !== '' && ctype_digit($id) && ($ende === 0 || ($mitte !== null && $ende < $mitte))) $aus[] = [(int)$id, $zu, $quote];
        return $aus;
    }

    /** Bewertung des Zuschlags: Zeilen mit fester Nummer. Punkte in Zehnteln, Quote in Hundertsteln. */
    private static function napa(string $text): array {
        $w = []; preg_match_all('/^\s*(\d\.\d(?:\.\d)?)\s+\S.*?\s(-?\d{1,3}(?:\.\d{3})+(?:,\d+)?|-?\d+(?:,\d+)?)(?:\s+(?:Punkte|Fälle|%))?\s*$/mu', $text, $m, PREG_SET_ORDER);
        foreach ($m as $x) $w[$x[1]] ??= Bescheid::cent($x[2]);
        foreach (['1.1.1', '2.1', '2.2', '2.3', '3.1'] as $n) if (!isset($w[$n])) throw new \InvalidArgumentException('In der Bewertung des Zuschlags fehlen Zahlen. Bitte das vollständige PDF nehmen. Es wurde nichts übernommen.');
        $p = static fn(string $n): int => intdiv($w[$n] ?? 0, 10); $d = ['n' => intdiv($w['1.1.1'] + ($w['1.1.2'] ?? 0), 100), 'ebm' => $p('2.1'), 'selektiv' => intdiv($w['2.2'], 100), 'hoechst' => $p('2.3'), 'punkte' => $p('3.1'), 'quote' => $w['3.3'] ?? null];
        $je = preg_match('/^\s*2\.3\s.*?\(2\.1\s*-\s*\(2\.2\s*x\s*(\d{1,3})\s*Punkte\)\)/mu', $text, $m) ? (int)$m[1] : 0;
        $quote = $d['punkte'] > 0 ? $d['hoechst'] / $d['punkte'] * 10000 : 0;
        return ['fehler' => $je === 0 || abs($d['ebm'] - $d['selektiv'] * $je * 10 - $d['hoechst']) > 1 || ($d['quote'] !== null && abs(min($quote, 10000) - min($d['quote'], 10000)) > 2) ? ['napa'] : [], 'hinweise' => []] + $d;
    }
}
