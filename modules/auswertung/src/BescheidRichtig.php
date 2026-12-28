<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Richtigstellungsmitteilung der KV: je Regel Kennung, Text, Summe und die berichtigten Ziffern, dazu die ganz gestrichenen Fälle und die Fallzahlaufstellung. Wortlaut im Paket der KV („bescheid.richtig“).
 * Zu jeder Zeile gehören Name und Geburtsdatum. Beides kommt nur in „leute“ zurück, bleibt im Arbeitsspeicher und dient allein dem Vergleich mit dem Patientenverzeichnis (Nachmelden). In „daten“ stehen nur Zahlen, Regeltexte und Kassennamen.
 */
final class BescheidRichtig {
    private const M = Bescheid::GELD, G = '[+-]\s?\d{5}[A-Z]{0,2}\s?\(\d{1,3}\s?x\)', TAG = '\d\d\.\d\d\.\d{4}', TEXT = 1500;

    /**
     * @param array<int,string> $seiten Seite im PDF (ab 1) → Text @param array<string,mixed> $x Paket
     * @return array{daten:array<string,mixed>, leute:list<array<string,mixed>>}
     */
    public static function lesen(array $seiten, array $x): array {
        $regeln = []; $r = $p = $gesamt = null; $alle = []; $kassen = []; $fehler = []; $wo = 'regeln'; $offen = $frisch = false; $faelle = [];
        foreach ($seiten as $nr => $s) {
            $kopf = $frisch = true;      // oben auf jeder Seite stehen Praxis und Quartal, erst nach dem Tabellenkopf geht es weiter
            foreach (explode("\n", $s) as $z) {
                if (trim($z) === '') { if (!$frisch) $offen = false; continue; }
                if (preg_match('/^\s*20\d{3}\s+-\s.*\d\d\.\d\d\.20\d\d/u', $z)) continue;
                if (preg_match('/^\s{0,1}([A-Z]{2}\d{5}):\s+(\S.*)$/u', $z, $m)) { $regeln[] = ['k' => $m[1], 't' => $m[2], 's' => null, 'zeilen' => []]; $r = array_key_last($regeln); $p = null; $offen = true; $kopf = $frisch = false; $wo = 'regeln'; continue; }
                if (preg_match('/^\s*Gesamtsumme:\s+(' . self::M . ')\s*(?:€|EUR)?\s*$/u', $z, $m)) { $gesamt = Bescheid::cent($m[1]); $r = $p = null; $kopf = false; continue; }
                if ($r !== null && preg_match('/^\s*Summe:\s+(' . self::M . ')\s*(?:€|EUR)?\s*$/u', $z, $m)) { $regeln[$r]['s'] = Bescheid::cent($m[1]); $r = $p = null; $offen = $kopf = $frisch = false; continue; }
                if (str_contains($z, $x['alles'])) { $wo = 'alle'; $r = $p = null; $kopf = false; continue; }
                foreach ($x['faelle'] as $id => $t) if (preg_match('/^\s*(' . Bescheid::GANZ . ')\s+' . preg_quote($t, '/') . '\s*$/u', $z, $m)) { $faelle[$id] = Bescheid::ganz($m[1]); continue 2; }
                if (preg_match('/Patientenname\s+Geb\.\s?Datum/u', $z)) { $kopf = false; $offen = $r !== null && !$regeln[$r]['zeilen']; continue; }
                if ($kopf || preg_match('/^\s*berichtigte\s+\(-\)\s+GOP\s*$/u', $z)) continue;
                if ($wo === 'alle') { self::alle($z, $nr, $x['kassen'], $alle, $p, $kassen, $fehler); continue; }
                if ($r === null) continue;
                if (self::zeile($z, $nr, $regeln[$r]['zeilen'], $p, $fehler)) { $offen = $frisch = false; continue; }
                if ($offen && !$regeln[$r]['zeilen'] && preg_match('/^\s{0,1}\S/u', $z)) { $regeln[$r]['t'] .= ' ' . trim($z); $frisch = false; }
            }
        }
        if (!$regeln && !$alle) throw new \InvalidArgumentException('In der Richtigstellungsmitteilung sind keine Regeln zu erkennen. Bitte das vollständige PDF nehmen. Es wurde nichts übernommen.');
        return self::ordnen($regeln, $alle, $kassen, $gesamt, $faelle, $fehler, $x);
    }

    /** Eine Zeile einer Regel: Patient mit Ziffern, weitere Ziffern desselben Patienten oder der Rest eines langen Namens. $p = Stelle in $l, an die eine Folgezeile gehört. */
    private static function zeile(string $z, int $seite, array &$l, ?int &$p, array &$fehler): bool {
        $geld = '(?:\s+(' . self::M . ')\s*(?:€|EUR)?)?\s*$/u'; $gop = '(' . self::G . '(?:[,;]?\s*' . self::G . ')*)';
        if (preg_match('/^\s+(\d{5})\s+(?:\d{1,2}\s+)?(\p{L}[^\d]*?)(\s+)(' . self::TAG . ')\s+' . $gop . $geld, $z, $m)) {
            $l[] = ['n' => trim($m[2]), 'd' => self::tag($m[4]), 'voll' => strlen($m[3]) < 3, 'seite' => $seite, 'kasse' => $m[1], 'spalte' => self::spalte($z, $m[2]), 'gop' => [self::gop($m[5], $m[6] ?? '')]]; $p = array_key_last($l); return true;
        }
        if ($p !== null && preg_match('/^\s+' . $gop . $geld, $z, $m)) { $l[$p]['gop'][] = self::gop($m[1], $m[2] ?? ''); return true; }
        // Eine Zeile mit Ziffer, die nicht dem Aufbau folgt: Die Ziffer zählt, der Patient bleibt unbekannt
        if (preg_match('/(?:^|\s)' . $gop . $geld, $z, $m)) { $l[] = ['n' => '', 'd' => '', 'voll' => false, 'seite' => $seite, 'kasse' => '', 'spalte' => 0, 'gop' => [self::gop($m[1], $m[2] ?? '')]]; $p = null; $fehler[] = 'richtigzeile'; return true; }
        if ($p !== null && preg_match('/^\s{6,}(\p{L}[\p{L}.,\'’ -]*)$/u', $z, $m) && !(str_contains($m[1], ',') && str_contains($l[$p]['n'], ',')) && self::spalte($z, $m[1]) >= $l[$p]['spalte'] - 2) { $l[$p]['n'] = self::kleben($l[$p]['n'], trim($m[1])); $l[$p]['voll'] = false; return true; }
        return false;
    }
    /** Liste der ganz gestrichenen Fälle: SUG, Kasse, Bezeichnung, Name, Geburtsdatum, Vorquartal */
    private static function alle(string $z, int $seite, array $bekannt, array &$l, ?int &$p, array &$kassen, array &$fehler): void {
        if (preg_match('/^\s+\d{2}\s+(\d{5})\s+(\S.*?)(\s+)(' . self::TAG . ')(?:\s+(\S+))?\s*$/u', $z, $m)) {
            $t = preg_split('/\s{2,}/u', $m[2]) ?: []; $name = (string)array_pop($t); $kasse = '';
            foreach ($t as $b) if (!str_contains($b, ',') && ($k = self::kasse($b, $bekannt)) !== '') $kasse = $k;
            if ($kasse !== '') $kassen[$m[1]] = $kasse;
            $l[] = ['n' => $name, 'd' => self::tag($m[4]), 'voll' => strlen($m[3]) < 3, 'seite' => $seite, 'kasse' => $m[1], 'spalte' => self::spalte($z, $name), 'vq' => isset($m[5])]; $p = array_key_last($l); return;
        }
        // Beginnt wie ein Fall, ist aber nicht zu lesen: Er zählt, der Patient bleibt unbekannt
        if (preg_match('/^\s*(?:\d{2}\s+)?\d{5}\s|\d\d\.\d\d\.\d{4}/u', $z) === 1) { $l[] = ['n' => '', 'd' => '', 'voll' => false, 'seite' => $seite, 'kasse' => '', 'spalte' => 0, 'vq' => false]; $p = null; $fehler[] = 'richtigzeile'; return; }
        if ($p === null || preg_match('/^\s{6,}\p{L}[\p{L}.,\'’ -]*$/u', $z) !== 1) { $p = null; return; }
        foreach (preg_split('/\s{2,}/u', trim($z)) ?: [] as $b) if (self::spalte($z, $b) >= $l[$p]['spalte'] - 2) { $l[$p]['n'] = self::kleben($l[$p]['n'], $b); $l[$p]['voll'] = false; }
    }
    private static function spalte(string $z, string $teil): int { return mb_strlen(substr($z, 0, (int)strpos($z, $teil))); }
    private static function kleben(string $a, string $b): string { return str_ends_with($a, '-') ? $a . $b : $a . ' ' . $b; }
    /** @return array{0:array<string,int>, 1:?int} Ziffer mit Vorzeichen → Anzahl, Betrag der Zeile */
    private static function gop(string $t, string $geld): array {
        preg_match_all('/([+-])\s?(\d{5}[A-Z]{0,2})\s?\((\d{1,3})/u', $t, $m, PREG_SET_ORDER); $g = [];
        foreach ($m as [, $v, $z, $n]) $g[$v . $z] = ($g[$v . $z] ?? 0) + (int)$n;
        return [$g, $geld === '' ? null : Bescheid::cent($geld)];
    }
    /** Geburtsdatum als J-M-T; '' = kein Tag */
    private static function tag(string $t): string { [$d, $m, $j] = array_map('intval', explode('.', $t)); return $j >= 1890 && $j < 2100 && checkdate($m, $d, $j) ? sprintf('%04d-%02d-%02d', $j, $m, $d) : ''; }
    /** Nur Namen von Kassen: Was kein bekanntes Wort enthält, könnte der Name eines Menschen sein */
    private static function kasse(string $t, array $bekannt): string {
        foreach ($bekannt as $w) if (preg_match('/(?<![\p{L}])' . preg_quote($w, '/') . '(?![\p{L}])/iu', $t) === 1) return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $t)), 0, 60);
        return '';
    }

    private static function ordnen(array $regeln, array $alle, array $kassen, ?int $gesamt, array $faelle, array $fehler, array $x): array {
        $aus = $leute = $tage = []; $summe = 0; $ganz = true;
        $hat = static fn(string $t, array $l): bool => (bool)array_filter($l, static fn(string $w): bool => str_contains(Bescheid::norm($t), Bescheid::norm($w)));
        $chr = static fn(string $z): bool => in_array(substr($z, 1, 5), $x['chroniker'], true); $wer = static fn(array $z): string => $z['n'] === '' ? '' : $z['n'] . '|' . $z['d']; $wieder = [];
        // Setzt eine andere Zeile dieselbe Pauschale wieder zu, wurde sie nur getauscht
        foreach ($regeln as $r) foreach ($r['zeilen'] as $z) { if ($z['d'] !== '') $tage[$z['d']][] = $z['n']; foreach ($z['gop'] as [$g]) foreach (array_map('strval', array_keys($g)) as $k) if ($k[0] === '+' && $chr($k)) $wieder[$wer($z)] = true; }
        foreach ($regeln as $r) {
            $t = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $r['t'])), 0, self::TEXT); $gop = []; $s = 0; $zahl = $plus = $minus = 0; $namen = []; $hzv = $hat($t, $x['eingeschrieben']);
            foreach ($r['zeilen'] as $i => $z) {
                $weg = []; $betrag = 0; $namen[$wer($z) ?: "?$i"] = true;
                foreach ($z['gop'] as [$g, $c]) {
                    $s += $c ?? 0; $eine = count($g) === 1;
                    foreach ($g as $k => $n) {
                        $k = (string)$k; $gop[$k] ??= [0, 0]; $gop[$k][0] += $n; $gop[$k][1] = $eine && $c !== null && $gop[$k][1] !== null ? $gop[$k][1] + $c : null; $k[0] === '+' ? $plus++ : $minus++;
                        if ($k[0] === '-') { $weg[substr($k, 1)] ??= [0, 0]; $weg[substr($k, 1)][0] += $n; $weg[substr($k, 1)][1] = $eine && $c !== null && $weg[substr($k, 1)][1] !== null ? $weg[substr($k, 1)][1] + $c : null; }
                    }
                    if ($c !== null) $betrag += $c;
                }
                $mensch = ['n' => $z['n'], 'd' => $z['d'], 'voll' => $z['voll'], 'seite' => $z['seite'], 'kasse' => $kassen[$z['kasse']] ?? '', 'regel' => $r['k'], 'ganz' => false, 'vq' => false];
                if ($hzv && $weg) $leute[] = ['art' => 'hzv', 'gop' => $weg, 'betrag' => $betrag] + $mensch;
                elseif (($c = array_filter($weg, static fn(string|int $k): bool => $chr('-' . $k), ARRAY_FILTER_USE_KEY)) && !isset($wieder[$wer($z)])) $leute[] = ['art' => 'chroniker', 'gop' => $c, 'betrag' => array_sum(array_column($c, 1))] + $mensch;
            }
            // Die KV rundet jede Zeile auf den Cent, die Summe rechnet sie ungerundet
            if ($r['s'] === null || ($r['zeilen'] && abs($r['s'] - $s) > intdiv(array_sum(array_map(static fn(array $z): int => count($z['gop']), $r['zeilen'])), 2))) $fehler[] = 'regelsumme';
            if ($r['s'] === null) $ganz = false; else $summe += $r['s'];
            if (!$r['zeilen'] && preg_match('/\b(?:bei|in)\s+(' . Bescheid::GANZ . ')\s+(?:Patienten|Fällen)\b/u', $t, $m)) $zahl = Bescheid::ganz($m[1]);
            foreach (preg_match_all('/' . self::TAG . '/', $t, $m) ? $m[0] : [] as $d) foreach ($tage[self::tag($d)] ?? [] as $n) if (str_contains($t, explode(',', $n)[0])) $t = '';      // ein Regeltext nennt nie einen Patienten
            $art = match (true) { $plus > 0 && $minus > 0, !$r['zeilen'] && $hat($t, $x['worte']['ersetzt']) => 'ersetzt', $minus > 0 => 'weg', $plus > 0 => 'dazu', $r['s'] !== null && $r['s'] !== 0 => $r['s'] < 0 ? 'weg' : 'dazu', $hat($t, $x['worte']['weg']) => 'weg', $hat($t, $x['worte']['dazu']) => 'dazu', default => 'andere' };
            ksort($gop, SORT_STRING); $aus[] = ['k' => $r['k'], 't' => $t, 'art' => $art, 'n' => $r['zeilen'] ? count($namen) : ($zahl ?: null), 's' => $r['s'], 'gop' => $gop, 'hzv' => $hzv];
        }
        if ($gesamt === null || !$ganz || $gesamt !== $summe) $fehler[] = 'mitteilung';
        $je = []; foreach ($alle as $z) { $k = $kassen[$z['kasse']] ?? ''; $je[$k] = ($je[$k] ?? 0) + 1; $leute[] = ['art' => 'hzv', 'gop' => [], 'betrag' => 0, 'n' => $z['n'], 'd' => $z['d'], 'voll' => $z['voll'], 'seite' => $z['seite'], 'kasse' => $k, 'regel' => '', 'ganz' => true, 'vq' => $z['vq']]; }
        ksort($je);
        return ['daten' => ['fehler' => array_values(array_unique($fehler)), 'hinweise' => [], 'regeln' => $aus, 'gesamt' => $gesamt, 'gestrichen' => $je, 'faelle' => $faelle], 'leute' => $leute];
    }
}
