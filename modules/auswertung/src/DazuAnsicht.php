<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Neben jeder Umsatzzahl: was aus T2med kommt, was Praxisherz dazurechnet, was noch fehlt und welche Quartale anders gerechnet sind. Nur Summen. */
final class DazuAnsicht extends Ansicht {
    public const SCHAETZUNG = 'Geschätzt, nicht der Honorarbescheid.';
    private const MEHR = 12;
    /** Welche Teile stecken in dieser Kennzahl? */
    private const TEILE = ['umsatz' => ['kv', 'hzv'], 'je_kasse' => ['kv', 'hzv'], 'kv_fall' => ['kv'], 'hzv_pat' => ['hzv']], NAME = ['kv' => 'KV', 'hzv' => 'HZV'];

    /** „aus T2med: 78,4 Tsd. €“, wenn die Zahl dort eine andere ist */
    public static function t2(string $k, array $x): string { $w = Zahl::$geld ? Kennzahlen::ausT2med($k, $x) : null; return $w === null ? '' : 'aus T2med: ' . Kennzahlen::text($k, $w); }

    /** Darunter zum Aufklappen: jeder Posten mit Betrag, Rechenweg und Quelle */
    public static function karte(string $k, array $x): string {
        $teile = array_intersect_key($x['dazu'], array_flip(self::TEILE[$k] ?? [])); if (!$teile || ($k === 'hzv_pat' && $x['art'][$k] === 'haevg')) return '';
        $o = ''; $alles = 0; $aus = array_unique(array_merge([], ...array_values(array_column($teile, 'aus'))));
        foreach ($teile as $t => $d) {
            $alles += $d['summe'] - $d['t2']; $name = self::NAME[$t]; $o .= '<h3>' . $name . '</h3>';
            if (!$d['gerechnet']) { $o .= '<p>' . self::h(self::ohneRegeln($x['q'])) . '</p>'; if (!$d['zeilen']) continue; }
            $zeilen = array_map(static fn(array $p): string => self::posten($p['name'], $p['betrag'], [...$p['weg'], $p['hinweis']], $p['sicher'], $p['quelle']), $d['posten']);
            foreach (array_slice($d['zeilen'], 0, self::MEHR) as $z) $zeilen[] = self::posten($z['name'], $z['betrag'], [$z['weg'], 'Betrag nach der Preisliste von Praxisherz.'], 'belegt', null);
            if ($rest = array_slice($d['zeilen'], self::MEHR)) $zeilen[] = self::posten(count($rest) . ' weitere Ziffern mit ergänztem Betrag', array_sum(array_column($rest, 'betrag')), ['Alle Ziffern stehen auf der Seite „Ziffern“.'], 'belegt', null);
            if ($zeilen) $o .= '<div class="aw-liste">' . implode('', $zeilen) . '</div>'; else $o .= '<p class="muted">Nichts dazugerechnet.</p>';
            $o .= '<table class="aw-aerzte aw-rechnung"><tbody><tr><td>aus T2med</td><td class="z">' . Zahl::euro($d['t2']) . '</td></tr><tr><td>dazu von Praxisherz</td><td class="z">' . Zahl::euro($d['summe'] - $d['t2']) . '</td></tr><tr class="aw-stark"><td>' . $name . ' zusammen</td><td class="z">' . Zahl::euro($d['summe']) . '</td></tr></tbody></table>';
            if ($d['ti'] > 0 && $k !== 'umsatz') $o .= '<p class="muted">Die TI-Pauschale zählt je Fall und je Patient nicht mit.</p>';
        }
        if ($aus) $o .= '<p class="muted">Laut Einstellungen nicht dabei: ' . self::h(implode(', ', $aus)) . '.' . (self::$r['admin'] ? ' <a href="' . self::a('/einstellungen?q=' . $x['q'] . '#f-napa') . '">Einstellungen ansehen</a>' : '') . '</p>';
        return '<details class="aw-dazu"><summary>Was Praxisherz dazurechnet: <strong>' . Zahl::euro($alles, false) . '</strong></summary>' . $o . '<p class="muted">Beträge vor Abzug der Verwaltungskosten. Die Abzüge stehen unter <a href="' . self::a('/zuschlaege?q=' . $x['q']) . '">Zuschläge</a>. ' . self::SCHAETZUNG . '</p></details>' . self::offen($teile, $x['q']);
    }
    private static function posten(string $name, int $betrag, array $weg, string $sicher, ?array $quelle): string {
        return '<details class="aw-po"><summary><span class="aw-po-n">' . self::h($name) . '</span>' . (['naeherung' => '<span class="tag opt">Näherung</span>', 'unsicher' => '<span class="tag warn">unsicher</span>'][$sicher] ?? '') . '<span class="z' . ($betrag < 0 ? ' aw-minus' : '') . '">' . Zahl::euro($betrag) . '</span></summary><div>'
            . implode('', array_map(static fn(string $w): string => '<p>' . self::h($w) . '</p>', array_values(array_filter($weg)))) . ($quelle === null ? '' : '<p class="muted">Quelle: ' . ZuschlagAnsicht::quelle($quelle) . '</p>') . '</div></details>';
    }
    /** Nie geraten: Was mangels Angabe fehlt, steht da samt Weg zum Feld */
    private static function offen(array $teile, string $q): string {
        $l = $ohne = [];
        foreach ($teile as $d) {
            foreach ($d['fehlt'] as $f) { $l[$f['feld']]['was'] = $f['was']; $l[$f['feld']]['fuer'] = array_unique([...$l[$f['feld']]['fuer'] ?? [], ...$f['fuer']]); }
            $ohne = [...$ohne, ...$d['ohne']];
        }
        $o = ''; foreach ($l as $feld => $f) { $ziel = ZuschlagAnsicht::feld((string)$feld, $q); $t = $f['was'] . ' (' . implode(', ', array_slice($f['fuer'], 0, 2)) . (count($f['fuer']) > 2 ? ' und ' . (count($f['fuer']) - 2) . ' weitere' : '') . ')'; $o .= '<li>' . self::h($t) . ($ziel === '' ? '' : ' <a href="' . self::h($ziel) . '">hier eintragen</a>') . '</li>'; }
        foreach ($ohne as $v) $o .= '<li>' . self::h('Vertrag ' . (new Gruppen())->vertrag($v) . ': Dafür gibt es noch keine Regeln.') . '</li>';
        if ($o !== '') $o = '<div class="aw-hin aw-offen"><strong>Noch nicht drin' . (self::$r['admin'] ? '' : ' (eintragen kann es ein Admin)') . ':</strong><ul>' . $o . '</ul></div>';
        return $o;
    }
    private static function ohneRegeln(string $q): string { $ab = Regelwerk::ab('kv')[0] ?? null; return $ab === null ? Zuschlaege::ohneKv() : 'Für das ' . Quartal::name($q) . ' gibt es keine geprüften Beträge für Zuschläge' . ($q < $ab ? ' (erst ab ' . Quartal::kurz($ab) . ')' : '') . '. Hier steht nur, was aus T2med kommt.'; }

    /** Warum kein Vergleich, welche Quartale anders gerechnet sind und wo mit Beträgen eines anderen Quartals. @return list<string> */
    public static function saetze(string $k, array $reihe, string $q, ?array $vor): array {
        if (!Zahl::$geld || !isset(self::TEILE[$k])) return [];
        $x = $reihe[$q]; $o = []; $ohne = $anders = $nah = [];
        if (Kennzahlen::anders($k, $x, $vor)) $o[] = 'Kein Vergleich mit dem Vorjahr: ' . Quartal::name($vor['q']) . ' ist anders gerechnet, ' . (self::ohneZuschlag($k, $vor) ? 'ohne Zuschläge' : 'weil andere Angaben fehlen') . '.';
        foreach ($reihe as $y => $z) {
            if (($z['w'][$k] ?? null) === null) continue;
            if (self::ohneZuschlag($k, $z)) $ohne[] = Quartal::kurz((string)$y); elseif ($z['art'][$k] !== $x['art'][$k]) $anders[] = Quartal::kurz((string)$y);
            foreach (self::TEILE[$k] as $t) foreach ($z['dazu'][$t]['naeherung'] ?? [] as $n) $nah[(string)$n][(string)$y] = Quartal::kurz((string)$y);
        }
        if ($ohne) $o[] = 'Ohne Zuschläge, nur Zahlen aus T2med: ' . implode(', ', $ohne) . '. Nicht mit den anderen Quartalen vergleichen.';
        if ($anders) $o[] = 'Mit anderen Angaben oder Teilen gerechnet als ' . Quartal::kurz($q) . ': ' . implode(', ', $anders) . '. Nur bedingt vergleichbar.';
        ksort($nah); foreach ($nah as $n => $qs) $o[] = 'Näherung in ' . implode(', ', $qs) . ': Einzelne Posten sind mit den Beträgen von ' . Quartal::kurz((string)$n) . ' gerechnet.';
        return $o;
    }
    private static function ohneZuschlag(string $k, array $x): bool { foreach (self::TEILE[$k] as $t) if (isset($x['dazu'][$t]) && !$x['dazu'][$t]['gerechnet']) return true; return false; }
}
