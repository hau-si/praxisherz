<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Neben jeder Umsatzzahl: was aus T2med kommt, was Praxisherz dazurechnet, was noch fehlt und welche Quartale anders gerechnet sind. Nur Summen. */
final class DazuAnsicht extends Ansicht {
    public const SCHAETZUNG = 'Geschätzt, nicht der Honorarbescheid.';
    /** Sprungziel „Noch nicht drin“ unter „Umsatz“; das Skript klappt es auf */
    public const OFFEN = 'nicht-drin';
    private const MEHR = 12, ZUERST = 3;
    /** Welche Teile stecken in dieser Kennzahl? */
    private const TEILE = ['umsatz' => ['kv', 'hzv'], 'je_kasse' => ['kv', 'hzv'], 'kv_fall' => ['kv'], 'hzv_pat' => ['hzv']], NAME = ['kv' => 'KV', 'hzv' => 'HZV'];

    /** „aus T2med: 78,4 Tsd. €“, wenn die Zahl dort eine andere ist */
    public static function t2(string $k, array $x): string { $w = Zahl::$geld ? Kennzahlen::ausT2med($k, $x) : null; return $w === null ? '' : 'aus T2med: ' . Kennzahlen::text($k, $w); }

    /** Darunter zum Aufklappen: je Teil die Summe und die drei größten Posten, dahinter alle anderen; jeder mit Betrag, Rechenweg und Quelle */
    public static function karte(string $k, array $x): string {
        $teile = array_intersect_key($x['dazu'], array_flip(self::TEILE[$k] ?? [])); if (!$teile || ($k === 'hzv_pat' && $x['art'][$k] === 'haevg')) return '';
        $o = ''; $alles = 0; $aus = array_unique(array_merge([], ...array_values(array_column($teile, 'aus'))));
        foreach ($teile as $t => $d) {
            $alles += $d['summe'] - $d['t2']; $name = self::NAME[$t]; $o .= '<h3>' . $name . ': ' . Zahl::euro($d['summe'] - $d['t2'], false) . '</h3>';
            if (!$d['gerechnet']) { $o .= '<p>' . self::h(self::ohneRegeln($x['q'])) . '</p>'; if (!$d['zeilen']) continue; }
            $l = array_map(static fn(array $p): array => [$p['betrag'], self::posten($p['name'], $p['betrag'], [...$p['weg'], $p['hinweis']], $p['sicher'], $p['quelle'])], $d['posten']);
            foreach (array_slice($d['zeilen'], 0, self::MEHR) as $z) $l[] = [$z['betrag'], self::posten($z['name'], $z['betrag'], [$z['weg'], 'Betrag nach der Preisliste von Praxisherz.'], 'belegt', null)];
            usort($l, static fn(array $a, array $b): int => abs($b[0]) <=> abs($a[0]));
            if ($rest = array_slice($d['zeilen'], self::MEHR)) $l[] = [$n = array_sum(array_column($rest, 'betrag')), self::posten(count($rest) . ' weitere Ziffern mit ergänztem Betrag', $n, ['Alle Ziffern stehen auf der Seite „Ziffern“.'], 'belegt', null)];
            $liste = static fn(array $y): string => $y ? '<div class="aw-liste">' . implode('', array_column($y, 1)) . '</div>' : ''; $mehr = array_slice($l, self::ZUERST);
            $o .= $l ? $liste(array_slice($l, 0, self::ZUERST)) : '<p class="muted">Nichts dazugerechnet.</p>';
            if ($d['dmp'] !== '') $o .= '<p class="muted">' . self::h($d['dmp']) . '</p>';
            $o .= '<details class="aw-mehr"><summary>' . ($mehr ? (count($mehr) === 1 ? 'Ein weiterer Posten' : count($mehr) . ' weitere Posten') . ': ' . Zahl::euro(array_sum(array_column($mehr, 0)), false) : 'Rechnung ansehen') . '</summary>' . $liste($mehr)
                . '<table class="aw-aerzte aw-rechnung"><tbody><tr><td>aus T2med</td><td class="z">' . Zahl::euro($d['t2']) . '</td></tr><tr><td>dazu von Praxisherz</td><td class="z">' . Zahl::euro($d['summe'] - $d['t2']) . '</td></tr><tr class="aw-stark"><td>' . $name . ' zusammen</td><td class="z">' . Zahl::euro($d['summe']) . '</td></tr></tbody></table>'
                . ($d['ti'] > 0 && $k !== 'umsatz' ? '<p class="muted">Die TI-Pauschale zählt je Fall und je Patient nicht mit.</p>' : '') . ($k === 'kv_fall' && array_sum($d['programme']) !== 0 ? '<p class="muted">DMP-Dokumentationen zählen je Fall nicht mit, weil auch die der HZV-Patienten darin stecken.</p>' : '') . '</details>';
        }
        if ($aus) $o .= '<p class="muted">Laut Einstellungen nicht dabei: ' . self::h(implode(', ', $aus)) . '.' . (self::$r['admin'] ? ' <a href="' . self::a('/einstellungen?q=' . $x['q'] . '#zuschlaege') . '">Einstellungen ansehen</a>' : '') . '</p>';
        return '<details class="aw-dazu"><summary>Was Praxisherz dazurechnet: <strong>' . Zahl::euro($alles, false) . '</strong></summary>' . $o . '<p class="muted">Beträge vor Abzug der Verwaltungskosten. Die Abzüge stehen unter <a href="' . self::a('/zuschlaege?q=' . $x['q']) . '">Zuschläge</a>. ' . self::SCHAETZUNG . '</p></details>' . self::offen($teile, $x['q']);
    }
    private static function posten(string $name, int $betrag, array $weg, string $sicher, ?array $quelle): string {
        return '<details class="aw-po"><summary><span class="aw-po-n">' . self::h($name) . '</span>' . (['naeherung' => '<span class="tag opt">Näherung</span>', 'unsicher' => '<span class="tag warn">unsicher</span>'][$sicher] ?? '') . '<span class="z' . ($betrag < 0 ? ' aw-minus' : '') . '">' . Zahl::euro($betrag) . '</span></summary><div>'
            . implode('', array_map(static fn(string $w): string => '<p>' . self::h($w) . '</p>', array_values(array_filter($weg)))) . ($quelle === null ? '' : '<p class="muted">Quelle: ' . ZuschlagAnsicht::quelle($quelle) . '</p>') . '</div></details>';
    }
    /** Nie geraten: Was mangels Angabe fehlt, steht da samt Weg zum Feld, je Vertrag zusammengefasst, das Größte zuerst */
    private static function offen(array $teile, string $q): string {
        $o = ''; $fragen = false; $namen = []; $ohne = array_merge([], ...array_values(array_column($teile, 'ohne')));
        if (array_filter($teile, static fn(array $d): bool => $d['fehlt'] !== [] || $d['fragen'] !== [])) foreach (Zuschlaege::zu($q)->luecken() as $g) {
            if (!isset($teile[$g['teil']])) continue;
            $n = count($g['offen']); $namen[] = $g['name']; $l = ''; $fragen = $fragen || array_filter($g['offen'], static fn(array $f): bool => $f['frage']) !== [];
            foreach ($g['offen'] as $f) {
                $ziel = ZuschlagAnsicht::feld($f['feld'], $q); $fuer = implode(', ', array_slice($f['fuer'], 0, 2)) . (count($f['fuer']) > 2 ? ' und ' . (count($f['fuer']) - 2) . ' weitere' : '');
                $l .= '<li>' . self::h($f['was']) . ' <span class="muted">(' . self::h($fuer) . ')</span>' . (($b = self::etwa($f)) !== '' ? ', <strong>' . $b . '</strong>' : '') . ($f['tipp'] !== '' ? '. ' . self::h($f['tipp']) : '') . ($ziel === '' ? '' : ' <a href="' . self::h($ziel) . '">' . ($f['frage'] ? 'beantworten' : ($f['feld'] === 'dmp' ? 'Zahlen aus T2med ansehen' : 'hier eintragen')) . '</a>') . '</li>';
            }
            $o .= '<details class="aw-mehr"><summary>' . self::h($g['name']) . ': ' . ($n === 1 ? 'eine Angabe' : $n . ' Angaben') . ' offen' . ($g['betrag'] > 0 ? ', <strong>' . self::etwa(['betrag' => $g['betrag'], 'hoechstens' => array_filter($g['offen'], static fn(array $f): bool => $f['hoechstens'] && $f['betrag'] > 0) !== []]) . '</strong>' : '') . '</summary><ul>' . $l . '</ul></details>';
        }
        $v = ''; foreach ($ohne as $x) $v .= '<li>' . self::h('Vertrag ' . (new Gruppen())->vertrag($x) . ': Dafür gibt es noch keine Regeln.') . '</li>';
        if ($o . $v === '') return '';
        return '<details class="aw-hin aw-offen" id="' . self::OFFEN . '"><summary><strong>Noch nicht drin' . ($namen ? ': ' . self::h(implode(', ', $namen)) : '') . '</strong>' . (self::$r['admin'] ? '' : ' (eintragen kann es ein Admin)') . '</summary>' . $o . ($v === '' ? '' : '<ul>' . $v . '</ul>') . ($fragen && self::$r['admin'] ? '<p><a class="button secondary" href="' . self::a('/zuschlaege?q=' . $q . '&ansicht=fragen') . '">Fragen beantworten</a></p>' : '') . '</details>';
    }
    /** „etwa 1.200 €“; '' = lässt sich nicht rechnen. @param array{betrag:?int, hoechstens:bool} $f */
    public static function etwa(array $f): string { return (int)$f['betrag'] <= 0 ? '' : ($f['hoechstens'] ? 'höchstens ' : 'etwa ') . Zahl::euro((int)$f['betrag'], false); }
    private static function ohneRegeln(string $q): string { $ab = Regelwerk::ab('kv')[0] ?? null; return $ab === null ? Zuschlaege::ohneKv() : 'Für das ' . Quartal::name($q) . ' gibt es keine geprüften Beträge für Zuschläge' . ($q < $ab ? ' (erst ab ' . Quartal::kurz($ab) . ')' : '') . '. Hier steht nur, was aus T2med kommt.'; }

    /** Die Sätze unter dem Diagramm; Einzelheiten hinter „?“. $falten = offen nur, warum die Kurve täuschen kann, der Rest zum Aufklappen */
    public static function hinweise(string $k, array $reihe, string $q, ?array $vor, bool $falten = false): string {
        $l = self::liste($k, $reihe, $q, $vor); $satz = static fn(array $s): string => '<p class="muted aw-satz">' . self::h($s[0]) . ($s[1] !== '' ? ' ' . \PraxisherzModul::hilfe($s[1]) : '') . '</p>'; $zu = $falten && count($l) > 1 ? array_filter($l, static fn(array $s): bool => !$s[2]) : [];
        return implode('', array_map($satz, array_diff_key($l, $zu))) . ($zu ? '<details class="aw-mehr"><summary>Zum Vergleich der Quartale: ' . (count($zu) === 1 ? 'ein weiterer Hinweis' : count($zu) . ' weitere Hinweise') . '</summary>' . implode('', array_map($satz, $zu)) . '</details>' : '');
    }
    /** Überblick: ein Satz, warum die Kurve nicht zur Änderung zum Vorjahr passt; '' = alles vergleichbar. Einzelheiten stehen unter „Umsatz“. */
    public static function knapp(string $k, array $reihe, string $q): string {
        $x = $reihe[$q]; if (!Zahl::$geld || !isset(self::TEILE[$k]) || $x['w'][$k] === null) return '';
        $frueher = $jetzt = $ohne = $quelle = false;
        foreach ($reihe as $y => $z) {
            if ((string)$y === $q || $z['w'][$k] === null) continue;
            if (self::ohneZuschlag($k, $z) || self::ohneZuschlag($k, $x)) { $ohne = $ohne || self::ohneZuschlag($k, $z) !== self::ohneZuschlag($k, $x); continue; }
            if (($p = Kennzahlen::paar($k, $x, $z, true)) === null) { $quelle = true; continue; }
            foreach ($p['ohne'] as $o) if ($o['q'] === $q) $jetzt = true; else $frueher = true;
        }
        $grund = match (true) { $frueher && $jetzt => 'Nicht in jedem Quartal sind alle Angaben da', $frueher => 'In früheren Quartalen fehlen Angaben', $jetzt => 'In ' . Quartal::kurz($q) . ' fehlen Angaben', $ohne => 'Nicht in jedem Quartal sind Zuschläge gerechnet', $quelle => 'Die Zahlen kommen aus verschiedenen Quellen', default => '' };
        return $grund === '' ? '' : $grund . ': Die Kurve ist nicht direkt vergleichbar.' . ((Kennzahlen::paar($k, $x, $reihe[Quartal::minus($q, 4)] ?? null)['ohne'] ?? []) ? ' Die Änderung zum Vorjahr lässt die betroffenen Posten weg.' : '');
    }
    /** Dieselben Sätze samt Einzelheiten, für Excel und PDF. @return list<string> */
    public static function saetze(string $k, array $reihe, string $q, ?array $vor): array { return array_map(static fn(array $s): string => $s[0] . ($s[1] !== '' ? ' ' . str_replace("\n", ' ', $s[1]) : ''), self::liste($k, $reihe, $q, $vor)); }

    /** Was beim Vergleich draußen bleibt, welche Quartale anders gerechnet sind und wo mit Beträgen eines anderen Quartals. @return list<array{0:string, 1:string, 2:bool}> Satz, Einzelheiten, wichtig für die Kurve */
    private static function liste(string $k, array $reihe, string $q, ?array $vor): array {
        if (!Zahl::$geld || !isset(self::TEILE[$k])) return [];
        $x = $reihe[$q]; $o = []; $ohne = $quelle = $mehr = $wo = $nah = [];
        if (Kennzahlen::anders($k, $x, $vor)) $o[] = ['Kein Vergleich mit dem Vorjahr: ' . (self::ohneZuschlag($k, $vor) ? Quartal::name($vor['q']) . ' ist ohne Zuschläge gerechnet.' : (self::ohneZuschlag($k, $x) ? Quartal::name($q) . ' ist ohne Zuschläge gerechnet.' : self::quelle($k) . ' kommt im ' . Quartal::name($vor['q']) . ' aus einer anderen Quelle.')), '', true];
        elseif ($p = Kennzahlen::paar($k, $x, $vor)['ohne'] ?? []) $o['vor'] = ['Vergleich mit dem Vorjahr ohne ' . self::namen($p) . '.', count($p) > self::ZUERST ? 'Weiter nicht mitverglichen: ' . self::gruppen(array_slice($p, self::ZUERST)) . '.' : '', true];
        foreach ($reihe as $y => $z) {
            $y = (string)$y; if (($z['w'][$k] ?? null) === null) continue;
            if (self::ohneZuschlag($k, $z)) $ohne[] = Quartal::kurz($y);
            elseif ($y !== $q && !self::ohneZuschlag($k, $x) && $x['w'][$k] !== null) {
                if (($p = Kennzahlen::paar($k, $x, $z, true)) === null) $quelle[] = Quartal::kurz($y);
                elseif ($p['ohne'] && $y !== ($vor['q'] ?? '')) { $mehr[$y] = 1; foreach ($p['ohne'] as $a) $wo[$a['name'] . ', in %s fehlt: ' . $a['was']][$a['q']] = Quartal::kurz($a['q']); }
            }
            foreach (self::TEILE[$k] as $t) foreach ($z['dazu'][$t]['naeherung'] ?? [] as $n) $nah[(string)$n][$y] = Quartal::kurz($y);
        }
        if ($ohne) $o[] = ['Ohne Zuschläge, nur Zahlen aus T2med: ' . implode(', ', $ohne) . '. Nicht mit den anderen Quartalen vergleichen.', '', true];
        if ($mehr) $o[] = ['Nicht dasselbe drin wie in ' . Quartal::kurz($q) . ', weil Angaben fehlen: ' . implode(', ', array_map(Quartal::kurz(...), array_map('strval', array_keys($mehr)))) . '.', implode("\n", array_map(static fn(string $t, array $l): string => str_replace('%s', implode(', ', $l), $t) . '.', array_keys($wo), $wo)), true];
        if ($quelle) $o[] = [self::quelle($k) . ' kommt aus einer anderen Quelle als in ' . Quartal::kurz($q) . ': ' . implode(', ', $quelle) . '. Nur bedingt vergleichbar.', '', true];
        if ($nah) {
            ksort($nah); $qs = array_replace(...array_values($nah)); ksort($qs);
            $o[] = ['Näherung in ' . implode(', ', $qs) . ': Einzelne Posten sind mit den Beträgen eines anderen Quartals gerechnet.', implode("\n", array_map(static fn(string|int $n, array $l): string => 'Mit Beträgen von ' . Quartal::kurz((string)$n) . ': ' . implode(', ', $l) . '.', array_keys($nah), $nah)), false];
        }
        if ($mehr && isset($o['vor'])) $o['vor'][2] = false;      // der kürzere Satz sagt dasselbe
        return array_values($o);
    }
    private static function quelle(string $k): string { return ['kv_fall' => 'Die Zahl der Fälle', 'je_kasse' => 'Die Zahl der Patienten', 'hzv_pat' => 'Die Zahl für die HZV'][$k] ?? 'Die Zahl'; }
    /** „AOK: Grundpauschale (P2) und BKK: Grundpauschale (P2) (in 1/2025 fehlt: Patienten mit Kontakt)“; gleiche Gründe stehen nur einmal da */
    private static function gruppen(array $l): string {
        $je = []; foreach ($l as $o) $je['in ' . Quartal::kurz($o['q']) . ' fehlt: ' . $o['was']][] = $o['name'];
        return implode(', ', array_map(static fn(string $grund, array $n): string => (count($n) > 1 ? implode(', ', array_slice($n, 0, -1)) . ' und ' . end($n) : $n[0]) . ' (' . $grund . ')', array_keys($je), $je));
    }
    /** Die drei größten mit Namen */
    public static function namen(array $l): string { $n = count($l) - self::ZUERST; return self::gruppen(array_slice($l, 0, self::ZUERST)) . ($n > 0 ? ' und ' . ($n === 1 ? 'ohne einen weiteren Posten' : 'ohne ' . $n . ' weitere Posten') : ''); }
    private static function ohneZuschlag(string $k, array $x): bool { foreach (self::TEILE[$k] as $t) if (isset($x['dazu'][$t]) && !$x['dazu'][$t]['gerechnet']) return true; return false; }
}
