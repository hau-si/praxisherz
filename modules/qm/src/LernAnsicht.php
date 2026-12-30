<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Interne Fortbildung mit drei Reitern: Lektionen (lesen, Wissenscheck), Einarbeitung (Lesepfade) und „Wer kann was“ (nur mit dem Recht „fortbildung“). */
final class LernAnsicht {
    private static function pflegt(): bool { return !empty(Ansicht::$r['fortbildung']); }

    private static function nachweisTag(array $l, ?array $n, string $art): string {
        $g = Lektionen::gilt($l, $n);
        return Ansicht::tag($art . match ($g) { 'da' => ' ' . Ansicht::d((int)$n['am']), 'abgelaufen' => ' abgelaufen', default => ' offen' }, $g === 'da' ? 'ok' : ($g === 'abgelaufen' ? 'err' : 'warn'));
    }

    // ---- Lektionen ------------------------------------------------------------------------------------------------------------

    public static function lektionen(array $q, string $meldung, array $personen): string {
        $liste = Lektionen::liste(self::pflegt());
        $l = is_string($q['l'] ?? null) && ctype_digit($q['l']) ? Lektionen::eine((int)$q['l']) : null;
        if ($l && $l['stand'] !== 'frei' && !self::pflegt()) $l = null;
        $fehlt = isset($q['l']) && !$l;
        $neu = self::pflegt() && ($q['neu'] ?? '') === '1';
        $mein = Lektionen::nachweise(Ansicht::$login);
        $offen = Lektionen::offen(Ansicht::$login);
        if (!$l && !$fehlt && !$neu) $l = array_values(array_filter($liste, static fn(array $z): bool => in_array((int)$z['id'], $offen, true)))[0] ?? $liste[0] ?? null;
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Lektionen', self::pflegt() ? Ansicht::u('/fortbildung', ['neu' => '1']) : '', 'Neue Lektion') . (count($liste) > 9 ? '<input type="search" data-filtert="#qm-lektionen" placeholder="Lektion suchen" aria-label="Lektion suchen">' : '')
            . ($liste ? '<div class="vg-liste" id="qm-lektionen">' : '<p class="vg-leer">Noch keine Lektionen.</p>');
        foreach ($liste as $z) {
            $n = $mein[(int)$z['id']][Ansicht::$login] ?? [];
            $muss = in_array((int)$z['id'], $offen, true);
            $fertig = Lektionen::fertig($z, $n);
            $links .= Bau::zeile(Ansicht::u('/fortbildung', ['l' => $z['id']]), $z['stand'] !== 'frei' ? 'grau' : ($fertig ? 'gruen' : ($muss ? 'gelb' : 'blau')), $z['titel'], Lektionen::MONATE[(int)$z['monate']] . ((int)$z['praxis'] === 1 ? ' · Theorie und Praxis' : ''),
                $l && !$neu && $l['id'] === $z['id'], ($z['stand'] !== 'frei' ? Ansicht::tag('Entwurf') : '') . ($fertig ? Ansicht::tag('erledigt', 'ok') : ($muss ? Ansicht::tag('offen', 'warn') : '')));
        }
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu || ($l && self::pflegt() && ($q['aendern'] ?? '') === '1')) $rechts = self::formular($neu ? null : $l);
        elseif ($l) $rechts = self::lektion($l, $mein[(int)$l['id']][Ansicht::$login] ?? [], $personen, $q);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('dokument', $fehlt ? 'Die Lektion ist nicht mehr da.' : 'Kurze Lektionen aus Ihrer Praxis, auf Wunsch mit Wissenscheck. Die Inhalte schreiben Sie selbst.',
            !$fehlt && self::pflegt() ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/fortbildung', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Lektion schreiben</a>' : '') . '</section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('fortbildung', 'QM', 'Interne Fortbildung') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['l'])) . '</div>';
    }

    private static function formular(?array $l): string {
        $doks = [0 => 'keines'] + array_column(array_filter(Dokumente::liste([], false), static fn(array $d): bool => $d['zustand'] !== 'archiv'), 'titel', 'id');
        $o = '<h2>' . ($l ? 'Lektion ändern' : 'Neue Lektion') . '</h2><label>Titel<input name="titel" maxlength="150" required value="' . qm_h($l['titel'] ?? '') . '"></label><label>Text<textarea name="text" rows="10" maxlength="' . Lektionen::MAX_TEXT . '">' . qm_h($l['text'] ?? '') . '</textarea></label>'
            . '<p class="muted fe-klein">Eigene Inhalte. Fremde Texte, Bilder und Videos nur mit Erlaubnis. Bitte keine Patientennamen in Fallbeispielen.</p><div class="qm-felder"><label>Dokument aus dem Handbuch<select name="dokument">' . Bau::wahl($doks, (string)($l['dokument'] ?? 0)) . '</select></label>'
            . '<label>Wie oft?<select name="monate">' . Bau::wahl(Lektionen::MONATE, (string)($l['monate'] ?? 0)) . '</select></label></div><label class="check"><input type="checkbox" name="praxis" value="1"' . ((int)($l['praxis'] ?? 0) === 1 ? ' checked' : '') . '> Mit praktischem Teil. Ihn bestätigt jemand, der es kann.</label>'
            . '<div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/fortbildung', ['l' => $l['id'] ?? 0])) . '">Abbrechen</a></div>' . ($l ? '' : '<p class="muted fe-klein">Anhänge und Fragen kommen nach dem Speichern dazu.</p>');
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/fortbildung', $l ? ['l' => $l['id'], 'aendern' => '1'] : ['neu' => '1']), 'lek-speichern', ['l' => $l['id'] ?? 0, 'vorher' => $l ? Lektionen::vorher($l) : ''], $o) . '</section>';
    }

    private static function lektion(array $l, array $mein, array $personen, array $q): string {
        $id = (int)$l['id'];
        $hier = Ansicht::u('/fortbildung', ['l' => $id]);
        $frei = $l['stand'] === 'frei';
        $fragen = Lektionen::fragen($id);
        $theorie = Lektionen::gilt($l, $mein['theorie'] ?? null) === 'da';
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . ($frei ? self::nachweisTag($l, $mein['theorie'] ?? null, 'Theorie') . ((int)$l['praxis'] === 1 ? self::nachweisTag($l, $mein['praxis'] ?? null, 'Praxis') : '') : Ansicht::tag('Entwurf, sieht nur, wer Lektionen pflegt', 'warn')) . '</span><span class="qm-bf-aktionen">'
            . (self::pflegt() ? Bau::ib(Ansicht::u('/fortbildung', ['l' => $id, 'aendern' => '1']), 'bearbeiten', 'Bearbeiten') . Bau::loeschen($hier, 'lek-loeschen', ['l' => $id], 'Lektion löschen? Nachweise bleiben gespeichert.') : '') . '</span></div>'
            . '<h2 class="fe-text">' . qm_h($l['titel']) . '</h2>' . ($l['text'] !== '' ? '<p class="qm-frei">' . Bau::text($l['text']) . '</p>' : '');
        $dok = (int)$l['dokument'] > 0 ? Dokumente::dokument((int)$l['dokument']) : null;
        if ($dok && $dok['gueltig'] !== null && (int)$dok['archiviert'] === 0) $o .= '<p><a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/dokument/' . $dok['id'])) . '" target="_blank">' . Ansicht::sym('dokument') . qm_h($dok['titel']) . '</a></p>';
        $o .= Bau::anhaenge('lektion', $id, self::pflegt(), $hier) . (self::pflegt() ? Bau::hochladen('lektion', $id) : '');
        if (self::pflegt()) $o .= '<div class="actions">' . Bau::knopf($hier, 'lek-frei', ['l' => $id, 'an' => $frei ? '0' : '1'], $frei ? 'Zurück zum Entwurf' : 'Für das Team freischalten', $frei ? 'rueckgaengig' : 'haken', $frei ? 'secondary' : 'primary') . '</div>';
        $o .= '</section>';
        if ($frei && $theorie && ($q['noch'] ?? '') !== '1') $o .= '<section class="card"><p class="qm-geschafft">' . Ansicht::sym('haken') . 'Theorie nachgewiesen am ' . Ansicht::d((int)$mein['theorie']['am']) . '.' . ((int)$l['monate'] > 0 ? ' Wieder fällig ab ' . date('d.m.Y', (int)strtotime('+' . (int)$l['monate'] . ' months', (int)$mein['theorie']['am'])) . '.' : '')
            . ((int)$l['praxis'] === 1 && Lektionen::gilt($l, $mein['praxis'] ?? null) !== 'da' ? ' Den praktischen Teil bestätigt jemand, der Lektionen pflegt.' : '') . '</p><p><a href="' . qm_h(Ansicht::u('/fortbildung', ['l' => $id, 'noch' => '1'])) . '">Noch einmal nachweisen</a></p></section>';
        elseif ($frei) $o .= self::wissenscheck($id, $fragen, $hier);
        if (self::pflegt()) $o .= self::fragenPflegen($id, $fragen, $hier) . ($frei && (int)$l['praxis'] === 1 ? self::praxisKarte($l, $personen, $hier) : '');
        return $o;
    }

    private static function wissenscheck(int $id, array $fragen, string $hier): string {
        if (!$fragen) return '<section class="card">' . Bau::form($hier, 'lek-theorie', ['l' => $id, 'marke' => Lektionen::marke($fragen)], '<label class="check"><input type="checkbox" required> Ich habe die Lektion gelesen und verstanden.</label><button class="primary">Bestätigen</button>') . '</section>';
        $o = '';
        foreach ($fragen as $i => $f) {
            $mehrere = count(array_filter($f['antworten'], static fn(array $a): bool => $a['ok'])) > 1;
            $o .= '<fieldset class="qm-frage"><legend>' . ($i + 1) . '. ' . qm_h($f['frage']) . ($mehrere ? ' <small>mehrere Antworten</small>' : '') . '</legend>';
            foreach ($f['antworten'] as $n => $a) $o .= '<label class="check"><input type="' . ($mehrere ? 'checkbox' : 'radio') . '" name="a[' . $f['id'] . '][]" value="' . $n . '"' . ($mehrere ? '' : ' required') . '> ' . qm_h($a['t']) . '</label>';
            $o .= '</fieldset>';
        }
        return '<section class="card"><h2>Wissenscheck</h2><p class="muted">' . (int)ceil(count($fragen) * Lektionen::PROZENT / 100) . ' von ' . count($fragen) . ' müssen richtig sein. Versuche ohne Erfolg werden nicht gespeichert.</p>' . Bau::form($hier, 'lek-theorie', ['l' => $id, 'marke' => Lektionen::marke($fragen)], $o . '<button class="primary">Antworten prüfen</button>') . '</section>';
    }

    private static function fragenPflegen(int $id, array $fragen, string $hier): string {
        $o = '<section class="card"><details class="fold"' . ($fragen ? '' : ' open') . '><summary><strong>Fragen des Wissenschecks (' . count($fragen) . ')</strong></summary>';
        foreach ($fragen as $i => $f) $o .= '<div class="qm-beitrag"><p><strong>' . ($i + 1) . '. ' . qm_h($f['frage']) . '</strong></p><p class="muted">' . implode('<br>', array_map(static fn(array $a): string => ($a['ok'] ? '✓ ' : '– ') . qm_h($a['t']), $f['antworten'])) . '</p>' . Bau::loeschen($hier, 'lek-frage-weg', ['f' => $f['id']], 'Frage löschen?') . '</div>';
        $felder = '<label>Neue Frage<input name="frage" maxlength="300" required></label><fieldset class="qm-antworten"><legend>Antworten <small>richtige ankreuzen</small></legend>';
        for ($i = 0; $i < Lektionen::MAX_ANTWORTEN; $i++) $felder .= '<div><input type="checkbox" name="richtig[]" value="' . $i . '" aria-label="Antwort ' . ($i + 1) . ' ist richtig"><input name="antwort[' . $i . ']" maxlength="200" aria-label="Antwort ' . ($i + 1) . '"' . ($i < 2 ? ' required' : '') . '></div>';
        return $o . Bau::form($hier, 'lek-frage', ['l' => $id], $felder . '</fieldset><button class="secondary">Frage hinzufügen</button>') . '</details></section>';
    }

    private static function praxisKarte(array $l, array $personen, string $hier): string {
        $n = Lektionen::nachweise()[(int)$l['id']] ?? [];
        $o = '<section class="card"><h2>Praktischer Teil</h2><table class="qm-tabelle"><thead><tr><th>Person</th><th>Theorie</th><th>Praxis</th><th></th></tr></thead><tbody>';
        foreach ($personen as $p) $o .= '<tr><td><strong>' . qm_h($p['name']) . '</strong></td><td>' . self::nachweisTag($l, $n[$p['login']]['theorie'] ?? null, 'Theorie') . '</td><td>' . self::nachweisTag($l, $n[$p['login']]['praxis'] ?? null, 'Praxis') . '</td><td>'
            . ($p['login'] !== Ansicht::$login ? Bau::knopf($hier, 'lek-praxis', ['l' => $l['id'], 'login' => $p['login']], Lektionen::gilt($l, $n[$p['login']]['praxis'] ?? null) === 'da' ? 'Neu bestätigen' : 'Bestätigen', 'haken', 'secondary small', 'Praktischen Teil für ' . $p['name'] . ' bestätigen?') : '') . '</td></tr>';
        return $o . '</tbody></table></section>';
    }

    // ---- Wer kann was -----------------------------------------------------------------------------------------------------------

    private static function tabelle(array $personen, bool $druck): string {
        $lektionen = Lektionen::liste(false);
        $n = Lektionen::nachweise();
        $o = '<table class="' . ($druck ? 'liste' : 'qm-tabelle qm-kann') . '"><thead><tr><th>Person</th>';
        foreach ($lektionen as $l) $o .= '<th>' . ($druck ? qm_h($l['titel']) : '<a href="' . qm_h(Ansicht::u('/fortbildung', ['l' => $l['id']])) . '">' . qm_h($l['titel']) . '</a>') . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($personen as $p) {
            $o .= '<tr><td><strong>' . qm_h($p['name']) . '</strong></td>';
            foreach ($lektionen as $l) {
                $x = $n[(int)$l['id']][$p['login']] ?? [];
                $teile = ['Theorie' => $x['theorie'] ?? null] + ((int)$l['praxis'] === 1 ? ['Praxis' => $x['praxis'] ?? null] : []);
                $z = [];
                foreach ($teile as $art => $y) { $g = Lektionen::gilt($l, $y); $z[] = $druck ? $art . ': ' . ($g === 'fehlt' ? '–' : Ansicht::d((int)$y['am']) . ($g === 'abgelaufen' ? ' (abgelaufen)' : '') . ($y['von'] !== '' ? ', ' . qm_h($y['von']) : '')) : ($g === 'fehlt' ? '<span class="muted">' . $art . ' –</span>' : self::nachweisTag($l, $y, $art)); }
                $o .= '<td data-t="' . qm_h($l['titel']) . '">' . implode('<br>', $z) . '</td>';
            }
            $o .= '</tr>';
        }
        return $o . '</tbody></table>';
    }

    public static function stand(string $meldung, array $personen): string {
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('stand', 'QM', 'Wer kann was') . $meldung . '<section class="card"><div class="qm-bf-kopf"><h2>Nachweise</h2><span class="qm-bf-aktionen">' . Bau::ib(Ansicht::u('/fortbildung/druck'), 'drucken', 'Drucken', '', ' target="_blank" rel="noopener"') . '</span></div>';
        return $o . (Lektionen::liste(false) ? '<div class="fe-breit">' . self::tabelle($personen, false) . '</div>' : '<p class="muted leerstand">Noch keine Lektion freigeschaltet.</p>') . '</section></div>';
    }

    public static function druck(array $personen, array $praxis): string { return Bau::druckKopf('Interne Fortbildung: Wer kann was', 'Qualitätsmanagement · Fortbildung', $praxis) . self::tabelle($personen, true) . '</body></html>'; }

    // ---- Einarbeitung ------------------------------------------------------------------------------------------------------------

    private static function schritteZeigen(array $f): string {
        $o = '<ol class="qm-pfad">';
        foreach ($f['schritte'] as $s) $o .= '<li class="' . ($s['fertig'] ? 'fertig' : '') . '">' . Ansicht::sym($s['fertig'] ? 'haken' : ($s['art'] === 'dokument' ? 'dokument' : 'checkliste')) . ($s['da'] ? '<a href="' . qm_h($s['art'] === 'dokument' ? Ansicht::u('/dokument/' . $s['bezug']) : Ansicht::u('/fortbildung', ['l' => $s['bezug']])) . '">' . qm_h($s['titel']) . '</a>'
            : '<span class="muted">' . ($s['art'] === 'dokument' ? 'Dokument' : 'Lektion') . ' ist noch nicht freigegeben</span>') . '</li>';
        return $o . '</ol>';
    }

    private static function balken(array $f): string { return '<progress class="qm-balken" max="' . max(1, $f['alle']) . '" value="' . $f['fertig'] . '" aria-label="Fortschritt"></progress><small class="muted">' . $f['fertig'] . ' von ' . $f['alle'] . ' erledigt</small>'; }

    public static function einarbeitung(array $q, string $meldung, array $personen): string {
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('einarbeitung', 'QM', 'Einarbeitung') . $meldung;
        $meine = Lesepfade::meine(Ansicht::$login);
        foreach ($meine as $p) {
            $f = Lesepfade::fortschritt((int)$p['id'], Ansicht::$login);
            $spaet = $p['frist'] !== '' && $p['frist'] < date('Y-m-d') && $f['fertig'] < $f['alle'];
            $o .= '<section class="card"><div class="qm-bf-kopf"><h2>Mein Lesepfad: ' . qm_h($p['titel']) . '</h2>' . ($p['frist'] !== '' ? Ansicht::tag(($spaet ? 'überfällig seit ' : 'bis ') . Ansicht::d($p['frist']), $spaet ? 'err' : 'info') : '') . '</div>' . ($p['hinweis'] !== '' ? '<p class="qm-frei">' . Bau::text($p['hinweis']) . '</p>' : '') . self::balken($f) . self::schritteZeigen($f) . '</section>';
        }
        if (!self::pflegt()) return $o . ($meine ? '' : '<section class="card">' . \PraxisherzModul::leer('checkliste', 'Ihnen ist kein Lesepfad zugewiesen.') . '</section>') . '</div>';
        $liste = Lesepfade::liste();
        $p = is_string($q['p'] ?? null) && ctype_digit($q['p']) ? Lesepfade::einer((int)$q['p']) : null;
        $neu = ($q['neu'] ?? '') === '1';
        if (!$p && !$neu && $liste) $p = Lesepfade::einer((int)$liste[0]['id']);
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Lesepfade', Ansicht::u('/fortbildung/einarbeitung', ['neu' => '1']), 'Neuer Lesepfad') . ($liste ? '<div class="vg-liste">' : '<p class="vg-leer">Noch kein Lesepfad.</p>');
        foreach ($liste as $z) $links .= Bau::zeile(Ansicht::u('/fortbildung/einarbeitung', ['p' => $z['id']]), 'blau', $z['titel'], ((int)$z['schritte'] === 1 ? '1 Schritt' : $z['schritte'] . ' Schritte') . ' · ' . ((int)$z['personen'] === 1 ? '1 Person' : $z['personen'] . ' Personen'), $p && !$neu && $p['id'] === $z['id'], Ansicht::tag(Lesepfade::GRUPPEN[$z['gruppe']] ?? '', 'opt'));
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu || ($p && ($q['aendern'] ?? '') === '1')) $rechts = self::pfadFormular($neu ? null : $p);
        elseif ($p) $rechts = self::pfad($p, $personen);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('checkliste', 'Was sollen neue Auszubildende, MFA oder Ärzte in welcher Reihenfolge lesen und lernen?', '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/fortbildung/einarbeitung', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Lesepfad anlegen</a>') . '</section>';
        return $o . Bau::raster($links, $rechts, $neu || isset($q['p'])) . '</div>';
    }

    private static function pfadFormular(?array $p): string {
        $o = '<h2>' . ($p ? 'Lesepfad ändern' : 'Neuer Lesepfad') . '</h2><div class="qm-felder"><label>Name<input name="titel" maxlength="120" required placeholder="z. B. Erste vier Wochen" value="' . qm_h($p['titel'] ?? '') . '"></label><label>Für wen?<select name="gruppe">' . Bau::wahl(Lesepfade::GRUPPEN, $p['gruppe'] ?? 'mfa') . '</select></label></div>'
            . '<label>Hinweis für die Person <small>freiwillig</small><textarea name="hinweis" rows="2" maxlength="1000">' . qm_h($p['hinweis'] ?? '') . '</textarea></label><div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/fortbildung/einarbeitung', ['p' => $p['id'] ?? 0])) . '">Abbrechen</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/fortbildung/einarbeitung', $p ? ['p' => $p['id'], 'aendern' => '1'] : ['neu' => '1']), 'pfad-speichern', ['p' => $p['id'] ?? 0], $o) . '</section>';
    }

    private static function pfad(array $p, array $personen): string {
        $id = (int)$p['id'];
        $hier = Ansicht::u('/fortbildung/einarbeitung', ['p' => $id]);
        $schritte = Lesepfade::schritte($id);
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . Ansicht::tag(Lesepfade::GRUPPEN[$p['gruppe']] ?? '', 'opt') . '</span><span class="qm-bf-aktionen">' . Bau::ib(Ansicht::u('/fortbildung/einarbeitung', ['p' => $id, 'aendern' => '1']), 'bearbeiten', 'Bearbeiten')
            . Bau::loeschen($hier, 'pfad-loeschen', ['p' => $id], 'Lesepfad löschen? Lesebestätigungen und Nachweise bleiben.') . '</span></div><h2 class="fe-text">' . qm_h($p['titel']) . '</h2>' . ($p['hinweis'] !== '' ? '<p class="qm-frei">' . Bau::text($p['hinweis']) . '</p>' : '');
        if ($schritte) {
            $o .= '<ol class="qm-pfad">';
            foreach ($schritte as $i => $s) $o .= '<li>' . Ansicht::sym($s['art'] === 'dokument' ? 'dokument' : 'checkliste') . '<span>' . qm_h($s['titel']) . ($s['da'] ? '' : ' ' . Ansicht::tag('noch nicht freigegeben', 'warn')) . '</span><span class="qm-bf-aktionen">'
                . ($i > 0 ? Bau::form($hier, 'pfad-hoch', ['p' => $id, 'ziel' => $s['art'] . '-' . $s['bezug']], '<button class="ib" title="Nach oben" aria-label="Nach oben">' . Ansicht::sym('hoch') . '</button>', 'inline') : '') . Bau::loeschen($hier, 'pfad-schritt-weg', ['p' => $id, 'ziel' => $s['art'] . '-' . $s['bezug']], 'Schritt entfernen?', 'Entfernen') . '</span></li>';
            $o .= '</ol>';
        } else $o .= '<p class="muted leerstand">Noch keine Schritte.</p>';
        $da = array_map(static fn(array $s): string => $s['art'] . '-' . $s['bezug'], $schritte);
        $wahl = '';
        foreach (['Dokumente' => ['dokument', Dokumente::liste([], false)], 'Lektionen' => ['lektion', Lektionen::liste(true)]] as $gruppe => [$art, $alle]) {
            $z = '';
            foreach ($alle as $x) if (!in_array($art . '-' . $x['id'], $da, true)) $z .= '<option value="' . $art . '-' . $x['id'] . '">' . qm_h($x['titel']) . '</option>';
            if ($z !== '') $wahl .= '<optgroup label="' . $gruppe . '">' . $z . '</optgroup>';
        }
        $o .= $wahl !== '' ? Bau::form($hier, 'pfad-schritt', ['p' => $id], '<label>Schritt hinzufügen<select name="ziel" required><option value="">Dokument oder Lektion wählen</option>' . $wahl . '</select></label><button class="secondary">Hinzufügen</button>', 'qm-zeile') : '<p class="muted">Es gibt kein weiteres freigegebenes Dokument und keine weitere Lektion.</p>';
        $o .= '</section><section class="card"><h2>Zugewiesen an</h2>';
        $zugewiesen = Lesepfade::personen($id);
        foreach ($zugewiesen as $x) {
            $f = Lesepfade::fortschritt($id, $x['login']);
            $spaet = $x['frist'] !== '' && $x['frist'] < date('Y-m-d') && $f['fertig'] < $f['alle'];
            $o .= '<div class="qm-beitrag"><p><strong>' . qm_h($x['name']) . '</strong> ' . ($x['frist'] !== '' ? Ansicht::tag(($spaet ? 'überfällig seit ' : 'bis ') . Ansicht::d($x['frist']), $spaet ? 'err' : 'info') : '') . '</p>' . self::balken($f) . Bau::loeschen($hier, 'pfad-person-weg', ['p' => $id, 'login' => $x['login']], 'Zuweisung beenden? Bereits Vorgelegtes bleibt in der Lesemappe.', 'Zuweisung beenden') . '</div>';
        }
        if (Lesepfade::fehlend($id)) $o .= '<p class="muted">Einzelne Dokumente sind inzwischen freigegeben, aber noch nicht vorgelegt.</p>' . Bau::knopf($hier, 'pfad-nachlegen', ['p' => $id], 'Jetzt vorlegen', 'dokument');
        $logins = array_column($zugewiesen, 'login');
        $namen = ['' => 'Person wählen'] + array_column(array_filter($personen, static fn(array $x): bool => !in_array($x['login'], $logins, true)), 'name', 'login');
        if ($schritte && count($namen) > 1) $o .= Bau::form($hier, 'pfad-zuweisen', ['p' => $id], '<label>Person<select name="login" required>' . Bau::wahl($namen, '') . '</select></label><label>Fertig bis<input type="date" name="frist" value="' . date('Y-m-d', (int)strtotime('+28 days')) . '"></label><button class="primary">Zuweisen und vorlegen</button>', 'qm-zeile');
        elseif (!$schritte) $o .= '<p class="muted">Zuweisen geht, sobald ein Schritt dasteht.</p>';
        return $o . '</section>';
    }
}
