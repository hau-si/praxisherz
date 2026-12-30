<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/** Team → Ausbildung: links Person und Bereiche, rechts die Kompetenzen des Bereichs zum Abzeichnen; dazu Plan ändern, „Meine Ausbildung“ und der Zeitplan zum Drucken. */
final class AusbildungAnsicht {
    private const FARBE = ['fertig' => 'gruen', 'plan' => 'blau', 'hinter' => 'gelb', 'spaeter' => 'grau'];
    private const HALBJAHRE = [1 => '1. Halbjahr', 2 => '2. Halbjahr', 3 => '3. Halbjahr', 4 => '4. Halbjahr', 5 => '5. Halbjahr', 6 => '6. Halbjahr'];

    private static function u(array $q): string { return Ansicht::u('/team', ['ansicht' => 'ausbildung'] + $q); }
    private static function nr(mixed $w): int { return is_string($w) && ctype_digit($w) && strlen($w) < 10 ? (int)$w : 0; }

    private static function text(array $b): string {
        return match ($b['stand']) {
            'fertig' => 'abgeschlossen',
            'spaeter' => 'ab ' . $b['von'] . '. Halbjahr',
            default => $b['erreicht'] . ' von ' . $b['zahl'] . ($b['stand'] === 'hinter' ? ', hinter Plan' : ', im Plan'),
        };
    }

    private static function jahrText(array $s): string {
        return ($s['halbjahr'] > 0 ? intdiv($s['halbjahr'] + 1, 2) . '. Ausbildungsjahr, ' : '') . $s['erreicht'] . ' von ' . $s['zahl'] . ' Kompetenzen';
    }

    private static function punkte(int $stufe): string {
        $o = '<span class="au-stufe" role="img" title="' . Ausbildung::STUFEN[$stufe] . '" aria-label="Stufe ' . $stufe . ' von 4: ' . Ausbildung::STUFEN[$stufe] . '">';
        for ($i = 1; $i <= 4; $i++) $o .= '<i' . ($i <= $stufe ? ' class="voll"' : '') . '></i>';
        return $o . '</span>';
    }

    private static function zuletzt(array $k): string { return $k['stufe'] > 0 ? 'zuletzt ' . date('d.m.Y', $k['zeit']) . ', ' . $k['wer'] : 'noch nicht begonnen'; }

    private static function druckLink(int $ma): string {
        return '<a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/ausbildung-druck', ['ma' => $ma])) . '" target="_blank" rel="noopener">' . Ansicht::ico('drucken') . 'Zeitplan drucken</a>';
    }

    public static function seite(array $get): string {
        if (!Ausbildung::uebernommen() || ($get['plan'] ?? '') === '1') return self::planSeite($get);
        $azubis = Ausbildung::azubis();
        if (!$azubis) {
            pe_modul();
            return '<section class="card">' . \PraxisherzModul::leer('team', 'Noch niemand in Ausbildung. Wer in der Akte als „Auszubildende/r“ beschäftigt ist, erscheint hier.')
                . '<p class="pe-knoepfe"><a class="button secondary small" href="' . pe_h(self::u(['plan' => 1])) . '">Plan ansehen</a></p></section>';
        }
        $ma = self::nr($get['ma'] ?? null);
        $m = array_values(array_filter($azubis, static fn(array $x): bool => (int)$x['id'] === $ma))[0] ?? $azubis[0];
        $ma = (int)$m['id'];
        $s = Ausbildung::stand($m);
        $dran = Ausbildung::naechster($s);
        $wahl = array_values(array_filter($s['bereiche'], static fn(array $x): bool => $x['id'] === self::nr($get['b'] ?? null)))[0] ?? $dran ?? ($s['bereiche'][0] ?? null);
        $o = '<div class="pe-zwei"><aside class="vg-spalte">';
        if (count($azubis) > 1) {
            $o .= '<div class="vg-reiter">';
            foreach ($azubis as $x) $o .= '<a class="vg-tab' . ((int)$x['id'] === $ma ? ' on" aria-current="true' : '') . '" href="' . pe_h(self::u(['ma' => (int)$x['id']])) . '">' . pe_h((string)$x['vorname']) . '</a>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-kopf"><h2>' . pe_h($m['name']) . '</h2></div><p class="muted au-jahr">' . pe_h(self::jahrText($s)) . '</p><div class="vg-liste">';
        foreach ($s['bereiche'] as $b) {
            $o .= '<a class="vg-zeile ' . self::FARBE[$b['stand']] . ($wahl && $b['id'] === $wahl['id'] ? ' aktiv" aria-current="true' : '') . '" href="' . pe_h(self::u(['ma' => $ma, 'b' => $b['id']])) . '#au-bereich"><span class="vg-zeile-kopf"><span><span>' . pe_h($b['name']) . '</span><small>' . pe_h(self::text($b)) . '</small></span></span></a>';
        }
        $ab = Ausbildung::beginn($m);
        $o .= '</div><p class="pe-knoepfe">' . self::druckLink($ma) . '<a class="button secondary small" href="' . pe_h(self::u(['plan' => 1])) . '">Plan ändern</a></p>'
            . '<details class="how"' . ($ab === '' ? ' open' : '') . '><summary>Beginn der Ausbildung' . ($ab !== '' ? ': ' . Personal::d($ab) : '') . '</summary>' . Ansicht::form('ausbildung-beginn', ['ma' => $ma], 'pe-form pe-zeile', self::u(['ma' => $ma]))
            . Ansicht::feld('Leer: der Eintritt gilt', 'ab', (string)($m['ausbildung_ab'] ?? ''), 'date') . '<button class="secondary">Speichern</button></form></details></aside><div class="pe-akte">';
        if ($wahl) $o .= self::bereich($m, $wahl, $dran !== null && $wahl['id'] === $dran['id']);
        return $o . '</div></div>';
    }

    private static function bereich(array $m, array $b, bool $dran): string {
        $ma = (int)$m['id'];
        $hier = self::u(['ma' => $ma, 'b' => $b['id']]) . '#au-bereich';
        $n = Ansicht::$r['gespraeche'] ? Gespraeche::stand($ma)['naechstes'] : '';
        $selbst = (string)$m['login'] !== '' && $m['login'] === Ansicht::$login;
        $o = '<section class="card" id="au-bereich"><div class="pe-plan-kopf"><h2>' . ($dran ? 'Als Nächstes: ' : '') . pe_h($b['name']) . '</h2><span class="pe-fuell"></span>' . ($n !== '' ? '<span class="muted">Nächstes Gespräch ' . Personal::d($n) . '</span>' : '') . '</div>';
        if (!$b['k']) return $o . '<p class="muted leerstand">Dieser Bereich hat noch keine Kompetenzen.</p></section>';
        $o .= '<div class="pe-breit"><table class="au-tafel"><tr><th>Kompetenz</th><th>Stufe ' . Ansicht::hilfe('Vier Stufen: 1 gezeigt, 2 mit Hilfe, 3 unter Aufsicht, 4 selbstständig. Ein Klick zeichnet die nächste Stufe mit Ihrem Namen und dem Datum ab.') . '</th><th><span class="pe-unsichtbar">Aktion</span></th></tr>';
        foreach ($b['k'] as $k) {
            $felder = ['ma' => $ma, 'k' => $k['id'], 'war' => $k['stufe']];
            $o .= '<tr><td><strong>' . pe_h($k['name']) . '</strong><small>' . pe_h(self::zuletzt($k)) . '</small></td><td>' . self::punkte($k['stufe']) . '</td><td><div class="pe-knoepfe">';
            if (!$selbst && $k['stufe'] < 4) $o .= Ansicht::form('ausbildung-stufe', $felder, 'inline', $hier) . '<button class="button secondary mit-icon" type="submit" aria-label="Stufe ' . ($k['stufe'] + 1) . ' abzeichnen: ' . pe_h($k['name']) . '">' . Ansicht::ico('haken') . 'Stufe abzeichnen</button></form>';
            if (!$selbst && $k['stufe'] > 0) $o .= Ansicht::form('ausbildung-zurueck', $felder, 'inline', $hier) . '<button class="ib" type="submit" title="Letzte Stufe zurücknehmen" aria-label="Letzte Stufe zurücknehmen: ' . pe_h($k['name']) . '" data-frage="Letzte Stufe zurücknehmen?">' . Ansicht::ico('rueckgaengig') . '</button></form>';
            $o .= '</div></td></tr>';
        }
        return $o . '</table></div></section>';
    }

    // ---- Plan der Praxis -----------------------------------------------------------------------------------------------------

    private static function planSeite(array $get): string {
        $plan = Ausbildung::plan();
        $an = Ausbildung::uebernommen();
        $neu = ($get['neu'] ?? '') === '1' || !$plan;
        $b = $neu ? null : (array_values(array_filter($plan, static fn(array $x): bool => $x['id'] === self::nr($get['b'] ?? null)))[0] ?? $plan[0]);
        $o = '';
        if (!$an) $o .= '<section class="card"><h2>Zuerst den Plan prüfen</h2><p>Das ist ein Vorschlag für eine Hausarztpraxis, kein amtlicher Ausbildungsrahmenplan. Vergleichen Sie ihn mit dem Ausbildungsplan aus Ihrem Ausbildungsvertrag und ändern Sie, was nicht passt. Abzeichnen geht, sobald Sie den Plan übernommen haben.</p>'
            . Ansicht::form('ausbildung-uebernehmen', [], '', self::u([])) . '<p class="actions"><button class="primary mit-icon">' . Ansicht::ico('haken') . 'Plan übernehmen</button></p></form></section>';
        $o .= '<div class="pe-zwei"><aside class="vg-spalte"><div class="vg-kopf"><h2>Ausbildungsplan</h2><a class="ib' . ($an ? ' haupt' : '') . '" href="' . pe_h(self::u(['plan' => 1, 'neu' => 1])) . '" title="Neuer Bereich" aria-label="Neuer Bereich">' . Ansicht::ico('plus') . '</a></div>'
            . '<p class="muted au-jahr">Gilt für alle Auszubildenden der Praxis.</p><div class="vg-liste">';
        foreach ($plan as $x) $o .= '<a class="vg-zeile grau' . ($b && $x['id'] === $b['id'] ? ' aktiv" aria-current="true' : '') . '" href="' . pe_h(self::u(['plan' => 1, 'b' => $x['id']])) . '#au-bereich"><span class="vg-zeile-kopf"><span><span>' . pe_h($x['name']) . '</span><small>' . self::spanne($x) . ', ' . count($x['k']) . (count($x['k']) === 1 ? ' Kompetenz' : ' Kompetenzen') . '</small></span></span></a>';
        $o .= '</div>' . ($an ? '<p class="pe-knoepfe"><a class="button secondary small mit-icon" href="' . pe_h(self::u([])) . '">' . Ansicht::ico('zurueck') . 'Zur Ausbildung</a></p>' : '') . '</aside><div class="pe-akte"><section class="card" id="au-bereich"><div class="pe-plan-kopf"><h2>' . ($b ? pe_h($b['name']) : 'Neuer Bereich') . '</h2><span class="pe-fuell"></span>'
            . ($b ? Ansicht::form('ausbildung-bereich-weg', ['id' => $b['id']], 'inline', self::u(['plan' => 1])) . Ansicht::muell('Bereich löschen', 'Bereich mit allen Kompetenzen löschen?') . '</form>' : '') . '</div>'
            . Ansicht::form('ausbildung-bereich', ['id' => $b['id'] ?? 0], 'pe-form', self::u(['plan' => 1, 'b' => $b['id'] ?? 0, 'neu' => $b ? 0 : 1])) . '<input type="hidden" name="vorher" value="' . ($b ? Ausbildung::vorher($b) : '') . '" data-stand><div class="pe-felder">' . Ansicht::feld('Bereich', 'name', $b['name'] ?? '', 'text', ' maxlength="80" required')
            . Ansicht::wahl('Von', 'von', self::HALBJAHRE, (string)($b['von'] ?? 1)) . Ansicht::wahl('Bis', 'bis', self::HALBJAHRE, (string)($b['bis'] ?? 1)) . '</div>';
        if ($b && $b['k']) {
            $o .= '<h3>Kompetenzen ' . Ansicht::hilfe('Feld leeren und speichern entfernt die Kompetenz. Was schon bei jemandem abgezeichnet ist, bleibt, auch nach dem Ende der Ausbildung.') . '</h3>';
            foreach ($b['k'] as $i => $k) $o .= '<input class="au-k" type="text" name="k[' . $k['id'] . ']" value="' . pe_h($k['name']) . '" maxlength="120" aria-label="Kompetenz ' . ($i + 1) . '">';
        }
        $o .= '<label>' . ($b ? 'Weitere Kompetenzen, eine je Zeile' : 'Kompetenzen, eine je Zeile') . '<textarea name="neu" rows="' . ($b ? 3 : 6) . '" maxlength="4000"></textarea></label>'
            . '<p class="actions"><button class="' . ($an ? 'primary' : 'secondary') . '">Speichern</button></p></form>';
        return $o . '</section></div></div>';
    }

    private static function spanne(array $b): string { return $b['von'] === $b['bis'] ? $b['von'] . '. Halbjahr' : $b['von'] . '. bis ' . $b['bis'] . '. Halbjahr'; }

    // ---- Meine Zeit: der eigene Stand ----------------------------------------------------------------------------------------

    public static function meine(array $m): string {
        if ($m['art'] !== 'azubi' || !$m['aktiv'] || !Ausbildung::uebernommen()) return '';
        $s = Ausbildung::stand($m);
        $o = '<section class="card" id="ausbildung"><h2>Meine Ausbildung</h2><p class="muted">' . pe_h(self::jahrText($s)) . '</p>';
        foreach ($s['bereiche'] as $b) {
            $o .= '<details class="au-eigen ' . self::FARBE[$b['stand']] . '"><summary>' . pe_h($b['name']) . '<small>' . pe_h(self::text($b)) . '</small></summary><ul class="pe-liste">';
            foreach ($b['k'] as $k) $o .= '<li><span class="pe-was">' . pe_h($k['name']) . '<small>' . pe_h(self::zuletzt($k)) . '</small></span>' . self::punkte($k['stufe']) . '</li>';
            $o .= '</ul></details>';
        }
        return $o . '<p class="pe-knoepfe">' . self::druckLink((int)$m['id']) . '</p></section>';
    }

    // ---- Druckseite ----------------------------------------------------------------------------------------------------------

    public static function druck(array $m, string $praxis): string {
        $s = Ausbildung::stand($m);
        $ab = Ausbildung::beginn($m);
        $o = Ansicht::druckKopf('Zeitplan der Ausbildung – ' . $m['name'], $praxis, 'Zeitplan der Ausbildung', '<p><strong>' . pe_h($m['name']) . '</strong>' . ($ab !== '' ? ' · Beginn ' . Personal::d($ab) : '') . ' · ' . pe_h(self::jahrText($s)) . '</p>')
            . '<div class="nw-rollen"><table class="nw-tage nw-plan"><thead><tr><th>Bereich</th>';
        for ($i = 1; $i <= Ausbildung::HALBJAHRE; $i++) $o .= '<th>' . $i . '. Hj.' . ($ab !== '' ? '<br>ab ' . date('m/Y', strtotime(substr($ab, 0, 7) . '-01 12:00:00 +' . (($i - 1) * 6) . ' months')) : '') . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($s['bereiche'] as $b) {
            $o .= '<tr><td>' . pe_h($b['name']) . '<br><span class="nw-klein">' . pe_h(self::text($b)) . '</span></td>';
            for ($i = 1; $i <= Ausbildung::HALBJAHRE; $i++) $o .= $i >= $b['von'] && $i <= $b['bis'] ? '<td class="voll">geplant</td>' : '<td></td>';
            $o .= '</tr>';
        }
        $o .= '</tbody></table></div>';
        foreach ($s['bereiche'] as $b) {
            if (!$b['k']) continue;
            $o .= '<section class="nw-block"><h2>' . pe_h($b['name']) . '</h2><table class="nw-tage"><thead><tr><th>Kompetenz</th><th>Stufe</th><th>Abgezeichnet</th></tr></thead><tbody>';
            foreach ($b['k'] as $k) $o .= '<tr><td>' . pe_h($k['name']) . '</td><td>' . ($k['stufe'] > 0 ? $k['stufe'] . ' – ' . Ausbildung::STUFEN[$k['stufe']] : '–') . '</td><td>' . ($k['stufe'] > 0 ? date('d.m.Y', $k['zeit']) . ', ' . pe_h($k['wer']) : '') . '</td></tr>';
            $o .= '</tbody></table></section>';
        }
        return $o . '<div class="nw-unterschrift"><p>Datum, Unterschrift ' . pe_h($m['name']) . '</p><p>Datum, Unterschrift Ausbilderin oder Ausbilder</p></div>'
            . '<p class="nw-klein">Stufen: 1 gezeigt, 2 mit Hilfe, 3 unter Aufsicht, 4 selbstständig. Plan der Praxis; er ersetzt nicht den Ausbildungsnachweis (Berichtsheft). Erzeugt mit Praxisherz, Modul Personal.</p></body></html>';
    }
}
