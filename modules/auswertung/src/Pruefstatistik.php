<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Liest die beiden PDFs der Prüfungsstelle: Häufigkeitsstatistik (HW0021, je Ziffer) und Gesamtübersicht (HW0024, je Leistungsgruppe). Eigene Werte der Fachgruppe, nur Hausarzt.
 * Übernommen werden nur Zahlen. Name, Anschrift, LANR und BSNR stehen auf jeder Seite: Sie werden nie gespeichert, protokolliert oder in einer Meldung genannt, und die Datei bleibt im Speicher.
 * Geraten wird nie: Jede Zeile der Tabelle muss passen, die Spalten müssen sich gegenseitig bestätigen und die Summe je Leistungsgruppe muss stimmen, sonst wird die Datei abgelehnt.
 * Zahlen als ganze Hundertstel: Cent, Hundertstel Prozent, Hundertstel je 100 Fälle.
 */
final class Pruefstatistik {
    public const MAX = 5_000_000;
    public const ARTEN = ['ziffern' => 'Häufigkeitsstatistik (HW0021)', 'gruppen' => 'Gesamtübersicht (HW0024)'];
    public const ALTER = ['bis 18', '19 bis 54', '55 bis 75', 'ab 76'];
    private const LEISTUNG = ['kurativ' => 'Kurativ', 'mutter' => 'Mutterschaftsvorsorge', 'frueh' => 'Früherkennung', 'hilfen' => 'Sonstige Hilfen', 'impf' => 'Impfungen'];
    /** Spalten der Häufigkeitsstatistik nach der Ziffer; die mit ? dürfen fehlen */
    private const SPALTEN = ['n', 'wert', 'betrag', 'je', 'pg?', 'faelle', 'jefall', 'ansatz', 'pgansatz?', 'je100', 'abw?', 'praxen?'];
    private const ZAHL = '[-−]?\d{1,3}(?:\.\d{3})+(?:,\d\d)?|[-−]?\d+(?:,\d\d)?';
    /** Für Tests: anderes Programm */
    public static string $programm = 'pdftotext';

    // ---- Datei
    /** @return array{art:string, quartal:string, daten:array<string,mixed>} */
    public static function pruefen(string $pdf): array {
        if (strlen($pdf) > self::MAX) throw new \InvalidArgumentException('Die Datei ist zu groß.');
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Das ist keine PDF-Datei.');
        return self::lesen(self::text($pdf));
    }
    /** Text mit den Spalten der Seite. Das PDF geht über die Eingabe des Programms, nie auf die Platte. Auch für Bescheid. */
    public static function text(string $pdf, int $seiten = 60, string $rat = 'Bitte die Datei so nehmen, wie sie im Portal der Prüfungsstelle liegt, keinen Scan.'): string {
        $p = @proc_open([self::$programm, '-q', '-layout', '-enc', 'UTF-8', '-l', (string)$seiten, '-', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
        if (!is_resource($p)) throw new \RuntimeException('pdftotext fehlt.');
        foreach ($r as $x) stream_set_blocking($x, false);
        $aus = ''; $weg = 0; $bis = microtime(true) + 20; $offen = [1 => $r[1], 2 => $r[2]]; $ein = $r[0];
        while ($offen && microtime(true) < $bis && strlen($aus) < 8_000_000) {
            $l = array_values($offen); $s = $ein !== null ? [$ein] : []; $n = null;
            if (@stream_select($l, $s, $n, 1) === false) break;
            if ($s) {
                $k = @fwrite($ein, substr($pdf, $weg, 65536));
                if ($k === false || ($weg += $k) >= strlen($pdf)) { fclose($ein); $ein = null; }
            }
            foreach ($offen as $i => $x) { $t = (string)fread($x, 65536); if ($i === 1) $aus .= $t; if ($t === '' && feof($x)) { fclose($x); unset($offen[$i]); } }
        }
        if ($ein !== null) fclose($ein);
        if ($offen) proc_terminate($p, 9);
        foreach ($offen as $x) fclose($x);
        if (proc_close($p) === 127) throw new \RuntimeException('pdftotext fehlt.');
        if ($offen || trim($aus) === '' || !mb_check_encoding($aus, 'UTF-8')) throw new \InvalidArgumentException('In der PDF-Datei steht kein lesbarer Text. ' . $rat);
        return $aus;
    }

    /** @return array{art:string, quartal:string, daten:array<string,mixed>} */
    public static function lesen(string $text): array {
        $seiten = array_values(array_filter(explode("\f", str_replace(["\r", "\u{A0}", '−'], ['', ' ', '-'], $text)), static fn(string $s): bool => trim($s) !== ''));
        $art = match (true) { preg_match('/\bHW0021\b/', $text) === 1 => 'ziffern', preg_match('/\bHW0024\b/', $text) === 1 => 'gruppen', default => throw new \InvalidArgumentException('Das ist weder die Häufigkeitsstatistik (HW0021) noch die Gesamtübersicht (HW0024) der Prüfungsstelle. Abrechnungsnachweis und Honorarbescheid gehören auf die Seite „Bescheide“.') };
        $q = self::kopf($seiten, $art === 'ziffern' ? 'HW0021' : 'HW0024');
        return ['art' => $art, 'quartal' => $q, 'daten' => $art === 'ziffern' ? self::ziffern($seiten) : self::gruppen($seiten)];
    }
    private static function falsch(string $was): never { throw new \InvalidArgumentException($was . ' Es wurde nichts übernommen.'); }

    /** Alle Seiten da, alle aus demselben Quartal, alle für Hausärzte. @param list<string> $seiten */
    private static function kopf(array $seiten, string $kennung): string {
        $da = $quartal = $praxis = []; $von = 0;
        foreach ($seiten as $s) {
            if (!str_contains($s, $kennung) || !preg_match('/\bSeite\s+(\d{1,3}) von (\d{1,3})\b/', $s, $m) || !preg_match('/\bQuartal\s+([1-4])\/(20\d\d)\b/', $s, $x)) self::falsch('Eine Seite der Datei hat einen anderen Aufbau als erwartet.');
            $da[] = (int)$m[1]; $von = max($von, (int)$m[2]); $quartal[$x[2] . '-' . $x[1]] = 1;
            preg_match('/\bBSNR\s+(\d+)/', $s, $b); $praxis[$b[1] ?? ''] = 1;      // nur vergleichen, nie merken
            if (!preg_match('/hausärztliche\s+Internisten/u', $s)) self::falsch('Die Statistik ist nicht für die Fachgruppe der Hausärzte.');
            if (!preg_match('/\bKassenart\s+GKV\b/', $s) || !preg_match('/\bBehandlungsart\s+ambulant\b/', $s)) self::falsch('Gelesen wird nur die Statistik für alle gesetzlichen Kassen (GKV), ambulant.');
        }
        if ($da !== range(1, max(1, $von))) self::falsch('In der Datei fehlen Seiten.');
        if (count($quartal) !== 1 || count($praxis) !== 1) self::falsch('In der Datei stehen mehrere Quartale oder Praxen.');
        $q = (string)array_key_first($quartal);
        if ($q > Quartal::abgeschlossen()) self::falsch('Das Quartal in der Datei ist noch nicht zu Ende.');
        return $q;
    }

    /** „1.234,50“ oder „-7“ in Hundertstel */
    private static function h(string $t): int {
        $t = str_replace('.', '', $t); $minus = str_starts_with($t, '-'); [$a, $b] = array_pad(explode(',', ltrim($t, '-')), 2, '00');
        if (strlen($a) > 10) self::falsch('Eine Zahl ist unlesbar.');
        return ((int)$a * 100 + (int)$b) * ($minus ? -1 : 1);
    }
    /** Zahlen einer Zeile mit ihrem rechten Rand. @return list<array{0:string, 1:int}> */
    private static function zahlen(string $zeile): array {
        $aus = [];
        preg_match_all('/(?<!\S)(?:' . self::ZAHL . ')(?!\S)/u', $zeile, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$t, $o]) $aus[] = [$t, mb_strlen(substr($zeile, 0, $o)) + strlen($t)];
        return $aus;
    }
    /** Zahlen den Spalten zuordnen: jede zur nächsten Kante, streng von links nach rechts. @param list<array{0:string, 1:int}> $z @param array<int,int> $kanten @return array<int,string>|null */
    private static function zuordnen(array $z, array $kanten): ?array {
        $aus = []; $vor = -1;
        foreach ($z as [$t, $ende]) {
            $best = null;
            foreach ($kanten as $i => $k) if ($best === null || abs($k - $ende) < abs($kanten[$best] - $ende)) $best = $i;
            if ($best === null || $best <= $vor || abs($kanten[$best] - $ende) > 6) return null;
            $aus[$vor = $best] = $t;
        }
        return $aus;
    }
    /** Mittlere Kante je Spalte aus vollständigen Zeilen. @param list<list<array{0:string, 1:int}>> $zeilen @return array<int,int> */
    private static function kanten(array $zeilen, int $spalten): array {
        $je = [];
        foreach ($zeilen as $z) if (count($z) === $spalten) foreach ($z as $i => [, $e]) $je[$i][] = $e;
        return array_map(static function (array $e): int { sort($e); return $e[intdiv(count($e), 2)]; }, $je);
    }

    // ---- HW0021
    /** @param list<string> $seiten @return array{faelle:array<string,int>, zeilen:list<array<string,mixed>>, gruppen:array<string,array{name:string, n:int, betrag:int}>} */
    private static function ziffern(array $seiten): array {
        $faelle = [];
        foreach ($seiten as $s) foreach (self::LEISTUNG as $k => $name) {
            $n = preg_match('/(?<!\S)' . $name . ' {2,}(' . self::ZAHL . ')(?!\S)/u', $s, $m) ? intdiv(self::h($m[1]), 100) : 0;
            if (($faelle[$k] ??= $n) !== $n) self::falsch('Die Fallzahlen sind nicht auf jeder Seite gleich.');
        }
        if ($faelle['kurativ'] < 1) self::falsch('Die Fallzahl fehlt.');
        $tab = []; $alle = []; $quer = false;
        foreach ($seiten as $nr => $s) {
            $an = false;
            foreach (explode("\n", $s) as $l) {
                if (preg_match('/\b1 GOP\b/', $l)) { $an = true; continue; }
                if (preg_match('/^\s*Erläuterungen|^\s*Allgemein =|HW0021/u', $l)) $an = false;
                if ($an && preg_match('/^\s*Gesamt\b\D*$/u', $l)) { $quer = true; continue; }
                if (!$an || trim($l) === '' || preg_match('/Praxis \(PG\)|^\D*$/u', $l)) continue;
                if (preg_match('/^\s*(\d{5}[A-Z]{0,3})(?=\s)(.*)$/uD', $l, $m)) { $z = self::zahlen(str_repeat(' ', mb_strlen($l) - mb_strlen($m[2])) . $m[2]); if (count($z) !== preg_match_all('/\S+/', $m[2])) self::falsch('Eine Zeile der Tabelle ist nicht lesbar.'); $tab[$nr][] = $alle[] = $z; $was[$nr][] = ['z', $m[1]]; }
                elseif (preg_match('/^\s*LSTGR\s+(\d{1,3}(?:\/[\d_])?)\s+(\S.*?)\s*$/uD', $l, $m)) { $tab[$nr][] = []; $was[$nr][] = ['g', $m[1], mb_substr((string)preg_replace('/[^\p{L}\p{N} .,&()\/+-]/u', '', $m[2]), 0, 60)]; }
                elseif (preg_match('/^\s*(?:Leistungen Kurativ|Gesamt)\b/u', $l)) $quer = true;      // Zwischensumme über mehrere Gruppen: ihre „Summe“ gehört zu keiner Gruppe
                elseif (preg_match('/^\s*Summe\s+(\d{1,3})\s+(' . self::ZAHL . ')\s+(' . self::ZAHL . ')(?:\s+(' . self::ZAHL . '))?\s*$/uD', $l, $m)) { if ($quer) { $quer = false; continue; } $tab[$nr][] = []; $was[$nr][] = ['s', (int)$m[1], intdiv(self::h($m[2]), 100), self::h($m[3])]; }
                else self::falsch('Eine Zeile der Tabelle ist nicht lesbar.');
            }
        }
        $sonst = self::kanten($alle, 12);
        if (count($sonst) !== 12) self::falsch('Die Spalten der Tabelle sind nicht erkennbar.');
        $zeilen = $gruppen = []; $offen = []; $name = null;
        foreach ($tab as $nr => $liste) {
            $kanten = self::kanten($liste, 12); if (count($kanten) !== 12) $kanten = $sonst;
            foreach ($liste as $i => $z) {
                $w = $was[$nr][$i];
                if ($w[0] === 'z') { if ($name !== null) self::falsch('Einer Leistungsgruppe fehlt die Summe.'); $offen[] = self::zeile($w[1], self::zuordnen($z, $kanten), $faelle); }
                elseif ($w[0] === 'g') { if ($name !== null) self::falsch('Einer Leistungsgruppe fehlt die Summe.'); $name = [$w[1], $w[2]]; }
                else {
                    // Hinter „Summe“ steht die Zahl der Ziffern. Der Betrag ist in der Datei aus ungerundeten Werten summiert: je Zeile höchstens ein halber Cent Unterschied
                    if ($name === null || isset($gruppen[$name[0]]) || count($offen) !== $w[1] || array_sum(array_column($offen, 'n')) !== $w[2] || abs(array_sum(array_column($offen, 'betrag')) - $w[3]) > count($offen) / 2) self::falsch('Die Summe einer Leistungsgruppe stimmt nicht mit ihren Zeilen überein.');
                    $gruppen[$name[0]] = ['name' => $name[1], 'n' => $w[2], 'betrag' => $w[3]];
                    foreach ($offen as $o) $zeilen[] = ['gruppe' => $name[0]] + $o;
                    $offen = []; $name = null;
                }
            }
        }
        if ($offen || $name !== null) self::falsch('Einer Leistungsgruppe fehlt die Summe.');
        if (!$zeilen) self::falsch('In der Datei stehen keine Ziffern.');
        return ['faelle' => $faelle, 'zeilen' => $zeilen, 'gruppen' => $gruppen];
    }
    /** Eine Zeile mit allen Gegenproben. @param array<int,string>|null $z @param array<string,int> $faelle @return array<string,mixed> */
    private static function zeile(string $ziffer, ?array $z, array $faelle): array {
        if ($z === null) self::falsch('Eine Zeile der Tabelle passt nicht zu den Spalten.');
        $w = [];
        foreach (self::SPALTEN as $i => $s) { $n = rtrim($s, '?'); if (!isset($z[$i]) && $n === $s) self::falsch('In einer Zeile der Tabelle fehlt eine Zahl.'); $w[$n] = isset($z[$i]) ? self::h($z[$i]) : null; }
        foreach ($w as $k => $x) if ($x !== null && $x < 0 && $k !== 'abw') self::falsch('In einer Zeile steht eine negative Zahl.');
        if ($w['n'] % 100 !== 0 || $w['faelle'] % 100 !== 0 || $w['n'] < 100 || $w['faelle'] < 100) self::falsch('Eine Anzahl ist keine ganze Zahl.');
        $n = intdiv($w['n'], 100); $f = intdiv($w['faelle'], 100);
        // Gerundet wird in der Datei auf zwei Stellen: Jede Probe lässt genau diese Rundung zu
        if (abs($w['betrag'] - $n * $w['wert']) > $n / 2 + 1 || abs($w['n'] - $f * $w['jefall']) > $f / 2 + 1) self::falsch('Anzahl, Wert und Betrag einer Zeile passen nicht zusammen.');
        // Nenner aus drei Spalten: gerundete Werte ergeben je einen Bereich, sie müssen sich treffen
        $von = 0.0; $bis = INF;
        foreach ([[$w['n'] * 100, $w['je100']], [$w['betrag'], $w['je']], [$w['faelle'] * 100, $w['ansatz']]] as [$oben, $unten]) { $von = max($von, $oben / ($unten + 0.51)); if ($unten >= 1) $bis = min($bis, $oben / ($unten - 0.51)); }
        if ($von > $bis) self::falsch('Die Werte je Fall einer Zeile passen nicht zusammen.');
        $art = '';
        foreach ($faelle as $k => $x) if ($art === '' && $x > 0 && $x >= $von - 0.5 && $x <= $bis + 0.5) $art = $k;
        return ['ziffer' => $ziffer, 'n' => $n, 'wert' => $w['wert'], 'betrag' => $w['betrag'], 'je' => $w['je'], 'pg' => $w['pg'], 'faelle' => $f, 'ansatz' => $w['ansatz'], 'pgansatz' => $w['pgansatz'], 'je100' => $w['je100'], 'abw' => $w['abw'], 'praxen' => $w['praxen'], 'art' => $art];
    }

    // ---- HW0024
    /** @param list<string> $seiten @return array{gruppen:list<array<string,mixed>>, alter:array{praxis:list<?int>, fachgruppe:list<int>, faelle:list<?int>}|null, faelle:int} */
    private static function gruppen(array $seiten): array {
        $bloecke = []; $an = false; $b = ['nr' => '', 'z' => null];
        foreach ($seiten as $s) {
            if (!preg_match('/\bLeistungsbedarf\b/', $s)) continue;
            $kopf = false;
            foreach (explode("\n", $s) as $l) {
                if (preg_match('/^\s*Leistungsgruppe\b/', $l)) { $kopf = true; continue; }
                if (preg_match('/HW0024|^\s*Erläuterungen/u', $l)) $kopf = false;
                if (!$kopf || trim($l) === '' || preg_match('/\bin €|Praxis \(PG\)/u', $l)) continue;
                if (preg_match('/^\s*(\d{1,3})\s*$/D', $l, $m)) { if ($b['nr'] !== '' || $b['z'] !== null) self::falsch('Die Tabelle der Leistungsgruppen hat einen anderen Aufbau als erwartet.'); $b['nr'] = $m[1]; continue; }
                if (!preg_match('/^(\s*(?:(\d{1,3})\s+(?=\p{L}))?(\p{L}.*?)?)((?:\s+-?[\d.]*\d,\d\d)*)\s*$/uD', $l, $m)) self::falsch('Eine Zeile der Leistungsgruppen ist nicht lesbar.');
                if (trim($m[4]) !== '') { if ($b['z'] !== null) self::falsch('Die Tabelle der Leistungsgruppen hat einen anderen Aufbau als erwartet.'); $b['z'] = self::zahlen($l); $b['z'] = array_values(array_filter($b['z'], static fn(array $x): bool => str_contains($x[0], ','))); }
                if ($m[2] !== '') $b['nr'] = $m[2];
                if (trim($m[3]) !== '') { $bloecke[] = $b + ['name' => trim($m[3])]; $b = ['nr' => '', 'z' => null]; }
            }
        }
        if (!$bloecke || $b['nr'] !== '' || $b['z'] !== null) self::falsch('Die Tabelle der Leistungsgruppen ist unvollständig.');
        $kanten = self::kanten(array_column($bloecke, 'z') === [] ? [] : array_map(static fn(array $x): array => $x['z'] ?? [], $bloecke), 10);
        if (count($kanten) !== 10) self::falsch('Die Spalten der Tabelle sind nicht erkennbar.');
        $aus = []; $summe = [0, 0, 0, 0, 0]; $fertig = false; $nenner = [0.0, INF];
        foreach ($bloecke as $x) {
            $name = mb_substr((string)preg_replace('/[^\p{L}\p{N} .,&()\/+-]/u', '', $x['name']), 0, 60); $w = $x['z'] ?? [];
            if (count($w) < 3) continue;      // nur Wert der Prüfgruppe: Die Praxis rechnet hier nichts ab
            $w = self::zuordnen($w, $kanten);
            foreach (range(4, 9) as $i) if (!isset($w[$i])) self::falsch('In einer Leistungsgruppe fehlt eine Zahl.');
            $w = array_map(self::h(...), $w); $ag = array_map(static fn(int $i): int => $w[$i] ?? 0, range(0, 3));
            if (abs(array_sum($ag) - $w[4]) > 4) self::falsch('Die Altersgruppen einer Leistungsgruppe ergeben nicht ihre Summe.');
            if (abs($w[5] - $w[7] - $w[8]) > 2 || ($w[7] > 0 && abs($w[8] / $w[7] * 10000 - $w[9]) > 200 / $w[7] * 100 + 2)) self::falsch('Die Abweichung einer Leistungsgruppe passt nicht zu ihren Werten.');
            if (preg_match('/^Summe kurativ\s*(?:\(|$)/u', $x['name'])) {
                foreach ([...$ag, $w[4]] as $i => $n) if (abs($n - $summe[$i]) > count($bloecke)) self::falsch('Die Summe kurativ stimmt nicht mit den Leistungsgruppen überein.');
                $fertig = true;
            }
            if ($x['nr'] === '') continue;
            if (!$fertig) {
                foreach ([...$ag, $w[4]] as $i => $n) $summe[$i] += $n;
                $nenner[0] = max($nenner[0], $w[4] / ($w[5] + 0.51)); if ($w[5] >= 1) $nenner[1] = min($nenner[1], $w[4] / ($w[5] - 0.51));
            }
            $aus[] = ['nr' => $x['nr'], 'name' => $name, 'betrag' => $w[4], 'je' => $w[5], 'pg' => $w[6], 'gew' => $w[7], 'abw' => $w[9], 'kurativ' => !$fertig];
        }
        if (!$fertig) self::falsch('Die Zeile „Summe kurativ“ fehlt.');
        if ($nenner[0] > $nenner[1]) self::falsch('Die Werte je Fall passen nicht zusammen.');
        if (count(array_unique(array_column($aus, 'nr'))) !== count($aus)) self::falsch('Eine Leistungsgruppe steht doppelt in der Datei.');
        return ['gruppen' => $aus, 'alter' => self::alter($seiten), 'faelle' => (int)round($nenner[1] === INF ? $nenner[0] : ($nenner[0] + $nenner[1]) / 2)];
    }
    /** Anteile der Altersgruppen; null, wenn sie fehlen oder nicht aufgehen (die übrigen Zahlen gelten trotzdem). Gruppen unter 5 Fällen werden nicht gemerkt. @param list<string> $seiten */
    private static function alter(array $seiten): ?array {
        $lies = static function (string $name) use ($seiten): ?array {
            foreach ($seiten as $s) if (preg_match('/^\s*' . $name . '((?:[ \t]+(?:' . self::ZAHL . ')(?=\s|$)){5})/mu', $s, $m) || preg_match('/^\s*' . $name . '((?:[ \t]+\d[\d.]*(?:,\d)?(?=\s|$)){5})/mu', $s, $m)) return array_map(static fn(string $x): float => (float)str_replace(['.', ','], ['', '.'], $x), preg_split('/\s+/', trim($m[1])) ?: []);
            return null;
        };
        $f = $lies('Prüfgruppenbezogen'); $a = $lies('AG-Anteil in % praxisbezogen'); $p = $lies('AG-Anteil in % der Prüfgruppe');
        if ($f === null || $p === null || $f[4] < 1 || abs(array_sum(array_slice($f, 0, 4)) - $f[4]) > 0.5 || abs(array_sum(array_slice($p, 0, 4)) - 100) > 0.5) return null;
        $eigen = array_map(static fn(float $n): float => $n / $f[4] * 100, array_slice($f, 0, 4));
        if ($a !== null) foreach ($eigen as $i => $e) if (abs($e - $a[$i]) > 0.06) return null;
        // Bliebe nur eine Gruppe ungenannt, ließe sie sich ausrechnen: dann auch die nächstkleine weglassen
        $weg = array_keys(array_filter(array_slice($f, 0, 4), static fn(float $n): bool => $n > 0 && $n < 5));
        if (count($weg) === 1) { $rest = array_diff_key(array_slice($f, 0, 4), [$weg[0] => 1]); asort($rest); $weg[] = array_key_first($rest); }
        return ['praxis' => array_map(static fn(int $i): ?int => in_array($i, $weg, true) ? null : (int)round($eigen[$i] * 100), range(0, 3)), 'fachgruppe' => array_map(static fn(float $x): int => (int)round($x * 100), array_slice($p, 0, 4)), 'faelle' => array_map(static fn(int $i): ?int => in_array($i, $weg, true) ? null : (int)$f[$i], range(0, 3))];
    }

    // ---- Speichern: nur diese Zahlen, je Quartal und Art eine Zeile
    /** @param array{art:string, quartal:string, daten:array<string,mixed>} $x @return bool ersetzt */
    public static function speichern(array $x, string $wer): bool {
        if ($x['quartal'] < Quartal::minus(Quartal::laufend(), 20)) throw new \InvalidArgumentException('Das Quartal in der Datei ist zu alt.');
        $da = Speicher::zahl('SELECT COUNT(*) FROM pruefstatistik WHERE quartal = ? AND art = ?', [$x['quartal'], $x['art']]) > 0;
        Speicher::tun('INSERT INTO pruefstatistik(quartal, art, zeit, wer, daten) VALUES(?,?,?,?,?) ON CONFLICT(quartal, art) DO UPDATE SET zeit = excluded.zeit, wer = excluded.wer, daten = excluded.daten', [$x['quartal'], $x['art'], Quartal::jetzt(), mb_substr($wer, 0, 100), (string)json_encode($x['daten'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        self::$gemerkt = [];
        return $da;
    }
    /** Steht genau das schon da? */
    public static function gleich(array $x): bool { return json_encode(self::daten($x['quartal'], $x['art'])) === json_encode(json_decode((string)json_encode($x['daten']), true)); }
    public static function entfernen(string $q, string $art): bool { self::$gemerkt = []; return Speicher::tun('DELETE FROM pruefstatistik WHERE quartal = ? AND art = ?', [$q, $art]) > 0; }
    /** @var array<string, array<string,mixed>|null> */
    private static array $gemerkt = [];
    /** @return array<string,mixed>|null */
    public static function daten(string $q, string $art): ?array {
        if (!array_key_exists("$q $art", self::$gemerkt)) { $z = Speicher::zeile('SELECT daten FROM pruefstatistik WHERE quartal = ? AND art = ?', [$q, $art]); self::$gemerkt["$q $art"] = $z === null ? null : (array)json_decode((string)$z['daten'], true); }
        return self::$gemerkt["$q $art"];
    }
    /** Eingelesene, das neueste Quartal zuerst. @return list<array{quartal:string, art:string, zeit:int, wer:string}> */
    public static function bestand(): array { return Speicher::zeilen('SELECT quartal, art, zeit, wer FROM pruefstatistik ORDER BY quartal DESC, art DESC'); }
    /** Welches Quartal liefert die Werte der Fachgruppe für $q? Das eigene, sonst das nächste davor, sonst das älteste danach. */
    public static function bezug(string $q, string $art): ?string {
        $alle = array_column(array_filter(self::bestand(), static fn(array $z): bool => $z['art'] === $art), 'quartal'); $davor = array_filter($alle, static fn(string $x): bool => $x <= $q);
        return $davor ? max($davor) : ($alle ? min($alle) : null);
    }
}
