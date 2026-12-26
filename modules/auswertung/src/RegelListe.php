<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** „Je Regel“: alle offenen Hinweise der Praxis nach Regeln, darunter Ziffern, die noch nie abgerechnet wurden. */
final class RegelListe extends PatientenAnsicht {
    /** So viele noch nie abgerechnete Ziffern stehen gleich da, der Rest eingeklappt */
    private const NEU = 8;
    private const SPALTEN = ['ziffern' => 'Ziffern', 'titel' => 'Hinweis', 'art' => 'Art', 'wo' => 'Über', 'n' => 'Patienten', 'eu' => 'Betrag'];

    public static function seite(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $art = isset(Pruefliste::GRUPPEN[$in['art'] ?? '']) ? $in['art'] : ''; $wo = isset(Pruefliste::orte()[$in['wo'] ?? '']) ? $in['wo'] : '';
        $alle = Pruefliste::regeln($k, $q); $summen = Pruefliste::summen($k, $q); $l = array_filter($alle, static fn(array $x): bool => ($art === '' || $x['gruppe'] === $art) && ($wo === '' || $x['wo'] === $wo));
        $u = static fn(array $x): string => self::a('/patienten/uebersicht?' . http_build_query(['q' => $q] + array_filter($x + ['art' => $art, 'wo' => $wo, 'aus' => Auslassen::$auch ? '1' : ''])));
        $o = self::kopfzeile('/patienten') . self::unter('/patienten/uebersicht') . self::lagezeile($q, '/patienten/uebersicht') . self::verborgen('/patienten');
        $o .= '<section class="card"><div class="kartenkopf"><h2>Offene Hinweise je Regel</h2>' . \PraxisherzModul::hilfe(implode("\n\n", array_map(static fn(array $g): string => $g[0] . ': ' . $g[3], Pruefliste::GRUPPEN)) . "\n\nDer Betrag ist die günstigste der genannten Ziffern mal Zahl der Patienten, gerechnet mit Ihrem Durchschnitt aus der Statistik. Bei Potenzialen steht keiner.") . '</div><div class="aw-gfilter"><nav class="vg-chips" aria-label="Art">';
        foreach (['' => ['Alle']] + Pruefliste::GRUPPEN as $id => $g) $o .= '<a class="vg-chip' . ($id === $art ? ' on' : '') . '" href="' . $u(['art' => (string)$id]) . '">' . $g[0] . ($id !== '' ? ' (' . Zahl::tausend($summen[$id][$wo]['patienten']) . ')' : '') . '</a>';
        $o .= '</nav><nav class="vg-chips" aria-label="Versorgung">';
        foreach (['' => 'Alle'] + Pruefliste::orte() as $id => $t) $o .= '<a class="vg-chip' . ($id === $wo ? ' on' : '') . '" href="' . $u(['wo' => (string)$id]) . '">' . $t . '</a>';
        $o .= '</nav></div>' . Auslassen::satz(count(array_filter(Patienten::treffer($k, $q), static fn(array $x): bool => (bool)array_filter($x['aus'], static fn(array $h): bool => $h['gruppe'] !== ''))), $u(['aus' => Auslassen::$auch ? '' : '1']));
        return $o . ($l ? self::tabelle($q, $l) : \PraxisherzModul::leer('haken', 'Hier ist nichts offen.')) . '</section>' . self::nochNie($k, $q);
    }
    /** Tabelle zum Sortieren, auch für die Übersicht. @param array<array<string,mixed>> $l aus Pruefliste::regeln */
    public static function tabelle(string $q, array $l): string {
        $sp = Zahl::$geld ? self::SPALTEN : array_diff_key(self::SPALTEN, ['eu' => 1]);
        $o = '<div class="aw-rolle"><table class="aw-tab aw-jeregel" data-aw-sortiert' . (Zahl::$geld ? '' : ' data-ohne') . '><thead><tr>';
        foreach ($sp as $id => $t) $o .= '<th' . (in_array($id, ['n', 'eu'], true) ? ' class="z"' : '') . ' data-aw-nach="' . $id . '">' . $t . '</th>';
        $o .= '</tr></thead><tbody data-tasten-liste>'; $rang = array_flip(array_keys(Pruefliste::GRUPPEN));
        foreach ($l as $x) {
            [$name, $klasse] = Pruefliste::GRUPPEN[$x['gruppe']];
            $o .= '<tr data-ziffern="' . self::h($x['ziffern'][0] ?? '') . '" data-titel="' . self::h($x['frage']) . '" data-art="' . $rang[$x['gruppe']] . '" data-wo="' . $x['wo'] . '" data-n="' . $x['patienten'] . '"' . (Zahl::$geld ? ' data-eu="' . intdiv($x['betrag'] ?? 0, 10_000_000) . '"' : '') . '><td class="aw-zs">' . self::marken($x['ziffern']) . '</td><td class="aw-titel"><a href="' . self::a('/patienten?' . http_build_query(['q' => $q, 'b' => 'quartal', 'wo' => $x['wo'], 'r' => $x['kennung']])) . '">' . self::h($x['frage']) . '</a></td><td><span class="tag' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . $name . '</span></td><td>' . Pruefliste::WO[$x['wo']] . '</td><td class="z" data-t="Patienten">' . Zahl::tausend($x['patienten']) . '</td>'
                . (Zahl::$geld ? '<td class="z" data-t="ab">' . ($x['betrag'] === null ? '–' : Zahl::euro($x['betrag'], false)) . '</td>' : '') . '</tr>';
        }
        return $o . '</tbody></table></div>';
    }

    // ---- Ziffern, die Sie noch nie abgerechnet haben
    private static function nochNie(\PraxisherzModul $k, string $q): string {
        $n = NochNie::lesen($q); if (!$n['liste'] && !$n['weg']) return '';
        $g = new Gruppen(); $o = '<section class="card" id="nochnie"><div class="kartenkopf"><h2>Ziffern, die Sie noch nie abgerechnet haben</h2>' . \PraxisherzModul::hilfe('Gesucht wird in allen Quartalen, die Sie eingelesen haben. In der HZV zählt jeder Vertrag für sich. Ob eine Leistung zu Ihrer Praxis passt, entscheiden Sie. Was Sie nicht machen, blenden Sie aus, dann steht es nicht mehr da.') . '</div><p class="muted">' . self::FEST . '</p><ul class="aw-neu">';
        foreach ($n['liste'] as $i => $x) {
            if ($i === self::NEU) $o .= '</ul><details class="aw-fertig"><summary>Weitere (' . (count($n['liste']) - self::NEU) . ')</summary><ul class="aw-neu">';
            $p = count(Patienten::neu($k, $q, $x['kennung'])); $wo = $x['versorgung'] === 'hzv' ? 'HZV ' . implode(', ', array_map(static fn(string $v): string => $g->vertrag($v), $x['orte'])) : ($x['versorgung'] === 'privat' ? 'Privat' : 'KV');
            $o .= '<li><details class="aw-hz"><summary>' . self::marken($x['ziffern']) . '<span class="aw-ftext"><strong>' . self::h($x['name']) . '</strong> ' . self::h($x['frage']) . '</span></summary><div class="aw-mehr"><p>' . self::h($x['was']) . '</p><p>' . self::h($x['warum']) . '</p><dl><dt>Voraussetzung</dt><dd>' . self::h($x['voraussetzung']) . '</dd><dt>Wie oft</dt><dd>' . self::h($x['haeufigkeit']) . '</dd>'
                . ($x['preis'] ? '<dt>Laut EBM</dt><dd>' . self::h(implode(', ', array_map(static fn(array $e): string => $e[0] . ': ' . number_format($e[1] / 100, 2, ',', '.') . "\u{A0}€", $x['preis']))) . '</dd>' : '') . '</dl><p class="muted">' . self::h($wo) . ' · in ' . $x['seit'] . ' eingelesenen Quartalen nicht dabei. Quelle: ' . self::h($x['quelle']) . '</p>'
                . ($p > 0 ? '<p><a href="' . self::a('/patienten/suche?' . http_build_query(['q' => $q, 'n' => $x['kennung']])) . '">' . ($p === 1 ? 'Ein Patient, der dazu passt' : Zahl::tausend($p) . ' Patienten, die dazu passen') . '</a></p>' : '') . '</div></details><div class="aw-tun">' . self::form('ziffer-weg', ['ziffer' => $x['kennung'], 'q' => $q], '<button class="ib" title="Machen wir nicht" aria-label="Machen wir nicht: ' . self::h($x['name']) . '">' . self::ico('schliessen') . '</button>', 'inline') . '</div></li>';
        }
        $o .= '</ul>' . (count($n['liste']) > self::NEU ? '</details>' : '') . ($n['liste'] ? '' : '<p>Alles angesehen.</p>');
        if ($n['weg']) {
            $o .= '<details class="aw-fertig"><summary>Machen wir nicht (' . count($n['weg']) . ')</summary><ul class="aw-erledigt">';
            foreach ($n['weg'] as $x) $o .= '<li><span>' . self::h($x['name']) . ' <small>' . self::h(implode(', ', $x['ziffern'])) . '</small></span>' . self::form('ziffer-wieder', ['ziffer' => $x['kennung'], 'q' => $q], '<button class="ib" title="Wieder zeigen" aria-label="Wieder zeigen: ' . self::h($x['name']) . '">' . self::ico('zurueck') . '</button>', 'inline') . '</li>';
            $o .= '</ul></details>';
        }
        return $o . '</section>';
    }
}
