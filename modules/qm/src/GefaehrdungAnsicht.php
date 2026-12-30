<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Gefährdungsbeurteilung: links die Arbeitsbereiche, rechts die Gefährdungen mit Risiko, dem schon Getanen und den Maßnahmen; dazu der Ausdruck. */
final class GefaehrdungAnsicht {
    private static function risiko(int $s): string { [$t, $klasse] = Gefaehrdung::RISIKO[$s] ?? ['?', '']; return Ansicht::tag('Risiko ' . $t, $klasse); }

    private static function standTag(array $g): string {
        if ($g['stand'] === 'frei') return $g['pruefen'] !== '' && $g['pruefen'] <= date('Y-m-d') ? Ansicht::tag('Prüfung fällig', 'warn') : Ansicht::tag('freigegeben', 'ok');
        return Ansicht::tag((int)$g['frei_am'] > 0 ? 'geändert, noch nicht freigegeben' : 'Entwurf', 'warn');
    }

    public static function seite(array $q, string $meldung, array $personen): string {
        $r = Ansicht::$r;
        $schreibt = !empty($r['gefaehrdung']) || !empty($r['leitung']);
        $liste = Gefaehrdung::liste($r);
        $g = is_string($q['g'] ?? null) && ctype_digit($q['g']) ? Gefaehrdung::eine((int)$q['g']) : null;
        if ($g && !Gefaehrdung::sichtbar($g, $r)) $g = null;
        $fehlt = isset($q['g']) && !$g;
        $neu = $schreibt && ($q['neu'] ?? '') === '1';
        if (!$g && !$fehlt && !$neu && $liste) $g = Gefaehrdung::eine((int)$liste[0]['id']);
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Beurteilungen', $schreibt ? Ansicht::u('/gefaehrdung', ['neu' => '1']) : '', 'Neue Beurteilung') . ($liste ? '<div class="vg-liste">' : '<p class="vg-leer">Noch keine Beurteilung' . ($schreibt ? '' : ' freigegeben') . '.</p>');
        foreach ($liste as $z) $links .= Bau::zeile(Ansicht::u('/gefaehrdung', ['g' => $z['id']]), (int)$z['spaet'] > 0 ? 'rot' : ($z['stand'] === 'frei' ? 'gruen' : 'gelb'), $z['titel'],
            ((int)$z['punkte'] === 1 ? '1 Gefährdung' : $z['punkte'] . ' Gefährdungen') . ((int)$z['offen'] > 0 ? ' · ' . ((int)$z['offen'] === 1 ? '1 Maßnahme' : $z['offen'] . ' Maßnahmen') . ' offen' : ''), $g && !$neu && $g['id'] === $z['id'],
            ((int)$z['person'] === 1 ? Ansicht::tag('nur Leitung', 'opt') : '') . ((int)$z['spaet'] > 0 ? Ansicht::tag('überfällig', 'err') : '') . ($z['stand'] !== 'frei' ? Ansicht::tag('Entwurf', 'warn') : ''));
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu) $rechts = self::formular(null);
        elseif ($g) $rechts = self::beurteilung($g, $q, $personen);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('schutz', $fehlt ? 'Die Beurteilung ist nicht mehr da.' : 'Welche Arbeit kann krank machen oder verletzen, was tun wir dagegen, bis wann? Je Arbeitsbereich eine Beurteilung.',
            !$fehlt && $schreibt ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/gefaehrdung', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Beurteilung beginnen</a>' : '') . '</section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('gefaehrdung', 'QM', 'Gefährdungsbeurteilung') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['g'])) . '</div>';
    }

    private static function formular(?array $g): string {
        $r = Ansicht::$r;
        $o = '<h2>' . ($g ? 'Beurteilung umbenennen' : 'Neue Beurteilung') . '</h2><label>Arbeitsbereich oder Tätigkeit<input name="titel" maxlength="150" required list="qm-g-bereiche" value="' . qm_h($g['titel'] ?? '') . '"></label><datalist id="qm-g-bereiche">';
        foreach (Gefaehrdung::BEREICHE as $b) $o .= '<option value="' . $b . '">';
        $o .= '</datalist>';
        if (!$g && !empty($r['leitung'])) $o .= '<label class="check"><input type="checkbox" name="person" value="1"' . (empty($r['gefaehrdung']) ? ' checked' : '') . '><span>Betrifft eine bestimmte Person, z. B. Mutterschutz<small>Nur die Praxisleitung sieht sie. Das lässt sich später nicht ändern.</small></span></label>';
        $o .= '<div class="actions"><button>' . ($g ? 'Speichern' : 'Anlegen') . '</button><a class="button secondary" href="' . qm_h(Ansicht::u('/gefaehrdung', ['g' => $g['id'] ?? 0])) . '">Abbrechen</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/gefaehrdung', $g ? ['g' => $g['id'], 'aendern' => '1'] : ['neu' => '1']), 'gef-speichern', ['g' => $g['id'] ?? 0], $o, '', ' data-nicht-merken') . '</section>';
    }

    private static function beurteilung(array $g, array $q, array $personen): string {
        $id = (int)$g['id'];
        $darf = Gefaehrdung::darf($g, Ansicht::$r);
        if ($darf && ($q['aendern'] ?? '') === '1') return self::formular($g);
        $hier = Ansicht::u('/gefaehrdung', ['g' => $id]);
        $punkte = Gefaehrdung::punkte($g);
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . self::standTag($g) . ((int)$g['person'] === 1 ? Ansicht::tag('nur Leitung', 'opt') : '') . '</span><span class="qm-bf-aktionen">'
            . ($punkte ? Bau::ib(Ansicht::u('/gefaehrdung/druck', ['g' => $id]), 'drucken', 'Drucken', '', ' target="_blank" rel="noopener"') : '')
            . ($darf ? Bau::ib(Ansicht::u('/gefaehrdung', ['g' => $id, 'aendern' => '1']), 'bearbeiten', 'Umbenennen') . Bau::loeschen($hier, 'gef-loeschen', ['g' => $id], 'Beurteilung mit allen Gefährdungen und Maßnahmen löschen?') : '') . '</span></div>'
            . '<h2 class="fe-text">' . qm_h($g['titel']) . '</h2><p class="muted">geändert am ' . Ansicht::d((int)$g['geaendert']) . ' von ' . qm_h($g['geaendert_von'])
            . ((int)$g['frei_am'] > 0 ? ' · zuletzt freigegeben am ' . Ansicht::d((int)$g['frei_am']) . ' von ' . qm_h($g['frei_name']) : '') . ($g['pruefen'] !== '' ? ' · nächste Prüfung ' . Ansicht::d($g['pruefen']) : '') . '</p>';
        if ((int)$g['person'] === 1) $o .= '<p class="muted fe-klein">Titel und Gefährdungen liegen verschlüsselt. In Maßnahmen bitte keinen Namen und keine Gesundheitsangabe schreiben.</p>';
        // Freigeben: Hauptknopf, sobald etwas dasteht
        if (Gefaehrdung::darfFreigeben($g, Ansicht::$r) && $punkte && ($g['stand'] !== 'frei' || $g['pruefen'] <= date('Y-m-d'))) $o .= Bau::form($hier, 'gef-freigeben', ['g' => $id, 'stand' => Gefaehrdung::stand($g)],
            '<label>Nächste Prüfung<input type="date" name="pruefen" required value="' . date('Y-m-d', (int)strtotime('+1 year')) . '"></label><button class="primary mit-icon">' . Ansicht::sym('haken') . 'Geprüft und freigeben</button>', 'qm-zeile');
        $o .= '</section><section class="card"><h2>Gefährdungen</h2>';
        if (!$punkte) $o .= '<p class="muted leerstand">Noch keine Gefährdung eingetragen.</p>';
        $offenP = is_string($q['p'] ?? null) && ctype_digit($q['p']) ? (int)$q['p'] : 0;
        $offenM = is_string($q['m'] ?? null) ? $q['m'] : '';
        foreach ($punkte as $p) {
            $pid = (int)$p['id'];
            if ($darf && $offenP === $pid && $offenM === '') { $o .= '<div class="qm-gef" id="p' . $pid . '">' . self::punktFormular($g, $p) . '</div>'; continue; }
            $o .= '<div class="qm-gef" id="p' . $pid . '"><div class="qm-bf-kopf"><h3>' . qm_h($p['gefaehrdung']) . '</h3><span class="qm-bf-aktionen">' . self::risiko((int)$p['risiko'])
                . ($darf ? Bau::ib(Ansicht::u('/gefaehrdung', ['g' => $id, 'p' => $pid]) . '#p' . $pid, 'bearbeiten', 'Bearbeiten') . Bau::loeschen($hier, 'gef-punkt-loeschen', ['p' => $pid], 'Gefährdung mit ihren Maßnahmen löschen?') : '') . '</span></div>'
                . ($p['getan'] !== '' ? '<p class="qm-frei"><b>Schon getan:</b> ' . Bau::text($p['getan']) . '</p>' : '');
            $m = $offenP === $pid && ctype_digit($offenM) ? Befragung::massnahme((int)$offenM, -$pid) : null;
            $zeilen = '';
            foreach (Befragung::massnahmen(-$pid) as $x) if (!$m || $m['id'] !== $x['id']) $zeilen .= BefragungAnsicht::zeile($x, $hier, ['p' => $pid], $darf ? Ansicht::u('/gefaehrdung', ['g' => $id, 'p' => $pid, 'm' => $x['id']]) . '#p' . $pid : '',
                $x['pruefung'] !== '' && $x['pruefung'] < date('Y-m-d'), 'überfällig', '', 'gef-massnahme', 'bis ');
            if ($zeilen !== '') $o .= '<ul class="qm-bf-massnahmen">' . $zeilen . '</ul>';
            elseif (!$m) $o .= '<p class="muted">' . ((int)$p['risiko'] === 3 ? 'Bei hohem Risiko fehlt noch eine Maßnahme.' : 'Keine weitere Maßnahme festgelegt.') . '</p>';
            if ($darf) $o .= $m ? self::massnahmeFormular($id, $pid, $m, $personen) : '<details class="fe-mehr"' . ($offenP === $pid && $offenM === 'neu' ? ' open' : '') . '><summary>' . Ansicht::sym('plus') . 'Maßnahme festlegen</summary>' . self::massnahmeFormular($id, $pid, null, $personen) . '</details>';
            $o .= '</div>';
        }
        if ($darf && ($offenP === 0 || $offenM !== '')) $o .= '<details class="fold qm-gef-neu"' . (!$punkte || ($q['mehr'] ?? '') === '1' ? ' open' : '') . '><summary><strong>Gefährdung hinzufügen</strong></summary>' . self::punktFormular($g, null) . '</details>';
        return $o . '</section>';
    }

    private static function punktFormular(array $g, ?array $p): string {
        $o = '<label>Was kann passieren?<input name="gefaehrdung" maxlength="200" required list="qm-g-gefahren" value="' . qm_h($p['gefaehrdung'] ?? '') . '"></label>';
        if (!$p) { $o .= '<datalist id="qm-g-gefahren">'; foreach (Gefaehrdung::GEFAHREN as $x) $o .= '<option value="' . $x . '">'; $o .= '</datalist>'; }
        $o .= '<fieldset class="qm-risiko"><legend>Wie hoch ist das Risiko?</legend><div class="vg-chips fe-chips">';
        foreach (Gefaehrdung::RISIKO as $k => [$t]) $o .= '<label class="vg-chip"><input type="radio" name="risiko" value="' . $k . '" required' . ((int)($p['risiko'] ?? 0) === $k ? ' checked' : '') . '>' . $t . '</label>';
        $o .= '</div></fieldset><label>Was ist schon getan?<textarea name="getan" rows="2" maxlength="' . Gefaehrdung::MAX_TEXT . '">' . qm_h($p['getan'] ?? '') . '</textarea></label><div class="actions"><button class="' . ($p ? 'primary' : 'secondary') . '">Speichern</button>'
            . ($p ? '<a class="button secondary" href="' . qm_h(Ansicht::u('/gefaehrdung', ['g' => $g['id']])) . '">Abbrechen</a>' : '') . '</div>';
        return Bau::form(Ansicht::u('/gefaehrdung', ['g' => $g['id'], 'p' => $p['id'] ?? 0]), 'gef-punkt', ['g' => $g['id'], 'p' => $p['id'] ?? 0, 'vorher' => $p ? Gefaehrdung::vorher($p) : ''], $o, '', (int)$g['person'] === 1 ? ' data-nicht-merken' : '');
    }

    private static function massnahmeFormular(int $g, int $punkt, ?array $m, array $personen): string {
        $o = '<h3>' . ($m ? 'Maßnahme ändern' : 'Neue Maßnahme') . '</h3><label class="breit">Was ändern wir?<textarea name="titel" rows="1" class="fe-was" maxlength="200" required>' . qm_h($m['titel'] ?? '') . '</textarea></label><label>Wer kümmert sich?<select name="zustaendig">' . Bau::namenWahl($personen, $m['zustaendig'] ?? Ansicht::$name) . '</select></label>'
            . '<label>Bis wann?<input type="date" name="pruefung" required value="' . qm_h($m['pruefung'] ?? date('Y-m-d', (int)strtotime('+28 days'))) . '"></label><p class="breit"><button class="' . ($m ? 'primary' : 'secondary') . ' mit-icon">' . Ansicht::sym('haken') . 'Maßnahme speichern</button>'
            . ($m ? ' <a class="button secondary" href="' . qm_h(Ansicht::u('/gefaehrdung', ['g' => $g])) . '">Abbrechen</a>' : '') . '</p>';
        return Bau::form(Ansicht::u('/gefaehrdung', ['g' => $g, 'p' => $punkt, 'm' => $m['id'] ?? 'neu']) . '#p' . $punkt, 'gef-massnahme', ['p' => $punkt, 'id' => $m['id'] ?? 0], $o, 'qm-bf-form fe-m');
    }

    /** Eine Beurteilung drucken; ohne Nummer alle freigegebenen, die keine Person betreffen. */
    public static function druck(array $q, array $praxis): ?string {
        $r = Ansicht::$r;
        if (isset($q['g'])) {
            $g = is_string($q['g']) && ctype_digit($q['g']) ? Gefaehrdung::eine((int)$q['g']) : null;
            if (!$g || !Gefaehrdung::sichtbar($g, $r)) return null;
            $alle = [$g];
        } else $alle = array_filter(Gefaehrdung::liste($r), static fn(array $g): bool => (int)$g['person'] === 0 && $g['stand'] === 'frei');
        $o = Bau::druckKopf('Gefährdungsbeurteilung', 'Qualitätsmanagement · Arbeitsschutz', $praxis);
        if (!$alle) $o .= '<p>Noch keine Beurteilung freigegeben.</p>';
        foreach ($alle as $g) {
            $o .= '<h2>' . qm_h($g['titel']) . '</h2><p>' . ($g['stand'] === 'frei' ? 'Freigegeben am ' . Ansicht::d((int)$g['frei_am']) . ' von ' . qm_h($g['frei_name']) . ', nächste Prüfung ' . Ansicht::d($g['pruefen']) : 'Entwurf, nicht freigegeben') . '</p>'
                . '<table class="liste"><thead><tr><th>Gefährdung</th><th>Risiko</th><th>Schon getan</th><th>Maßnahmen</th></tr></thead><tbody>';
            foreach (Gefaehrdung::punkte($g) as $p) $o .= '<tr><td>' . qm_h($p['gefaehrdung']) . '</td><td>' . (Gefaehrdung::RISIKO[(int)$p['risiko']][0] ?? '') . '</td><td>' . (Bau::text($p['getan']) ?: '–') . '</td><td>'
                . (implode('<br>', array_map(static fn(array $m): string => qm_h($m['titel'] . ($m['zustaendig'] !== '' ? ' (' . $m['zustaendig'] . ')' : '')) . ($m['status'] === 'erledigt' ? ', erledigt ' . Ansicht::d($m['erledigt_am']) : ', bis ' . Ansicht::d($m['pruefung'])), Befragung::massnahmen(-(int)$p['id']))) ?: '–') . '</td></tr>';
            $o .= '</tbody></table>';
        }
        return $o . '</body></html>';
    }
}
