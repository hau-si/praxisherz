<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** „Regeln“: was gefragt wird, woher es kommt, was hier nicht prüfbar ist. Schalten und Angaben der Praxis nur als Admin. */
final class RegelAnsicht extends PatientenAnsicht {
    /** Bereich im Regelpaket = Abschnitt der Seite; alle mit „HZV“ zusammen, alles andere unter „Weitere“. Das Symbol wählt die Basis nach dem Wort. */
    private const ABSCHNITT = ['Pauschalen', 'Chroniker', 'Vorsorge', 'Geriatrie', 'Palliativ', 'Besuche', 'Gespräch', 'Diagnosen', 'Impfungen', 'Wunde', 'DMP', 'Digitales', 'HZV', 'GOÄ', 'Weitere'];
    private const DIGITAL = ['ePA', 'Notfalldaten', 'Medikationsplan', 'Technik', 'Video'];

    public static function regeln(\PraxisherzModul $k, array $in): string {
        $paket = Patienten::paket(); $q = Quartal::laufend(); $lage = Patienten::lage($q); $aus = RegelEinst::alle(); $admin = self::$r['admin']; $je = array_fill_keys(self::ABSCHNITT, []); $an = $still = 0;
        foreach ($paket['regeln'] ?? [] as $r) if ($r['an']) { $je[str_starts_with($r['bereich'], 'HZV') ? 'HZV' : (in_array($r['bereich'], self::DIGITAL, true) ? 'Digitales' : (in_array($r['bereich'], self::ABSCHNITT, true) ? $r['bereich'] : 'Weitere'))][] = $r; if ($lage[$r['kennung']] === '') $an++; elseif ($lage[$r['kennung']] !== 'ausgeschaltet') $still++; }
        $o = self::kopfzeile('/patienten') . self::unter('/patienten/regeln');
        if ($paket === null) return $o . '<section class="card">' . \PraxisherzModul::leer('info', 'Zu dieser Fachrichtung gibt es noch keine Regeln.') . '</section>';
        $o .= '<p>Jede Regel stellt nur eine Frage. ' . $an . ' arbeiten, ' . $still . ' sind zurzeit nicht prüfbar.' . ($admin ? '' : ' Ändern kann das nur ein Admin.') . '</p>';
        $o .= '<div data-einst>' . ($admin ? self::angaben($paket, $aus) : '');
        foreach (array_filter($je) as $bereich => $l) {
            $n = count(array_filter($l, static fn(array $r): bool => $lage[$r['kennung']] === '')); $id = 'r-' . substr(md5($bereich), 0, 6);
            $o .= '<details class="fold" id="' . $id . '"' . (($in['auf'] ?? '') === $id ? ' open' : '') . '><summary><h2>' . self::h($bereich) . '</h2><span class="muted">' . $n . ' von ' . count($l) . '</span></summary><div class="fold-body"><ul class="aw-regel">';
            foreach ($l as $r) {
                $g = $lage[$r['kennung']]; $ein = $g !== 'ausgeschaltet';
                $o .= '<li><div><p>' . self::h($r['frage']) . '</p>' . ($ein && $g !== '' ? '<p class="aw-still">' . self::ico('info') . 'Nicht prüfbar, weil: ' . self::h($g) . '.</p>' : '') . self::warum($r) . '</div>'
                    . ($admin ? self::form('regel', ['regel' => $r['kennung'], 'an' => $ein ? '0' : '1', 'auf' => $id], '<button class="schalter' . ($ein ? ' an' : '') . '" role="switch" aria-checked="' . ($ein ? 'true' : 'false') . '" title="' . ($ein ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . self::h(mb_substr($r['frage'], 0, 80)) . '"></button>', 'aw-schalt', ' data-nicht-merken') : ($ein ? '' : '<span class="tag opt">aus</span>')) . '</li>';
            }
            $o .= '</ul></div></details>';
        }
        return $o . '</div><p class="muted">Regeln Stand ' . Quartal::tag($paket['geprueft_am']) . '. Maßgeblich sind der EBM, die GOÄ' . (Regelwerk::mitHzv() ? ' und die HZV-Verträge' : '') . '.' . (Regelwerk::ab('kv') ? '' : ' Die regionalen Regeln Ihrer KV fehlen noch.') . '</p>';
    }
    /** Begründung und Quelle, bei der HZV je Vertrag; wo mehrere dasselbe sagen, stehen sie zusammen */
    private static function warum(array $r): string {
        $g = new Gruppen(); $je = [];
        foreach ($r['vertrag'] ?? [''] as $v) { $x = Regelwerk::fuerVertrag($r, (string)$v); $je['<p class="muted">%s' . str_replace('%', '%%', self::h($x['warum'])) . '</p><p class="muted">Quelle: ' . str_replace('%', '%%', self::h($x['quelle'])) . '</p>'][] = $v === '' ? '' : $g->vertrag((string)$v); }
        return implode('', array_map(static fn(string $t, array $l): string => sprintf($t, count($je) > 1 ? '<strong>' . self::h(implode(', ', $l)) . ':</strong> ' : ''), array_keys($je), $je));
    }
    private static function angaben(array $paket, array $aus): string {
        $f = '<fieldset><legend>Vorhandene Genehmigungen</legend><p class="muted">Ohne Auswahl fragt Praxisherz nach allen, bei den Zusatzmodulen der HZV erst nach Ihrem Kreuz. Mit Auswahl nur nach diesen, und es sagt, wenn eine Ziffer ohne Genehmigung dasteht.</p><div class="aw-haken">';
        $haken = static function (bool $ja) use ($paket, $aus): string { $f = ''; foreach ($paket['qualifikationen'] ?? [] as $id => $x) if (!empty($x['erst_ja']) === $ja) $f .= '<label class="check"><input type="checkbox" name="genehmigung[]" value="' . self::h((string)$id) . '"' . (in_array($id, $aus['qualifikationen'], true) ? ' checked' : '') . '> <span>' . self::h($x['name']) . '</span></label>'; return $f; };
        $f .= $haken(false) . '</div></fieldset>';
        if ($m = $haken(true)) $f .= '<fieldset><legend>Module und Geräte für die HZV</legend><p class="muted">Danach fragt Praxisherz erst, wenn Sie es hier ankreuzen.</p><div class="aw-haken">' . $m . '</div></fieldset>';
        foreach (RegelEinst::EIGENE as $id => [$name, $text]) $f .= '<label>' . $name . '<input name="eigene[' . $id . ']" maxlength="300" autocomplete="off" value="' . self::h(implode(', ', $aus['gruppen'][$id] ?? [])) . '"><small class="muted">' . $text . '</small></label>';
        return '<details class="fold" id="angaben" data-symbol="einstellungen"><summary><h2>Angaben der Praxis</h2><span class="muted">' . (count($aus['qualifikationen']) + count($aus['gruppen']) > 0 ? 'eingetragen' : 'noch nichts eingetragen') . '</span></summary><div class="fold-body">' . self::form('regel-angaben', [], $f . '<p><button class="primary">Speichern</button></p>', 'aw-angaben') . '</div></details>';
    }
}
