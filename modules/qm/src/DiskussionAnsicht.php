<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Diskussionen, zweiter Reiter der Teambesprechung: links die Themen, rechts Beiträge, Umfragen, Unterlagen und der Abschluss. */
final class DiskussionAnsicht {
    private static function vorlegen(): bool { return !empty(Ansicht::$r['vorlegen']); }

    public static function seite(array $q, string $meldung): string {
        $d = is_string($q['d'] ?? null) && ctype_digit($q['d']) ? Diskussion::eine((int)$q['d']) : null;
        $fehlt = isset($q['d']) && !$d;
        $neu = ($q['neu'] ?? '') === '1';
        $zahlen = Diskussion::zahlen();
        $stand = ($q['stand'] ?? '') === 'fertig' || ($d && $d['stand'] === 'fertig') ? 'fertig' : 'offen';
        $liste = Diskussion::liste($stand);
        if (!$d && !$fehlt && !$neu) $d = $liste[0] ?? null;
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Themen', Ansicht::u('/diskussion', ['neu' => '1']), 'Neues Thema') . '<nav class="vg-reiter" aria-label="Stand">';
        foreach (['offen' => 'Offen', 'fertig' => 'Abgeschlossen'] as $k => $t) $links .= '<a class="vg-tab" href="' . qm_h(Ansicht::u('/diskussion', ['stand' => $k === 'fertig' ? $k : ''])) . '"' . ($k === $stand ? ' aria-current="page"' : '') . '>' . $t . '<span class="n">' . $zahlen[$k] . '</span></a>';
        $links .= '</nav>' . ($liste ? '<div class="vg-liste">' : '<p class="vg-leer">' . ($stand === 'offen' ? 'Kein offenes Thema.' : 'Noch nichts abgeschlossen.') . '</p>');
        foreach ($liste as $z) $links .= Bau::zeile(Ansicht::u('/diskussion', ['d' => $z['id']]), $stand === 'offen' ? 'blau' : 'grau', $z['titel'], ((int)$z['beitraege'] === 1 ? '1 Beitrag' : $z['beitraege'] . ' Beiträge') . ' · ' . \PraxisherzModul::wann((int)$z['letzte']), $d && !$neu && $d['id'] === $z['id'], (int)$z['umfragen'] > 0 ? Ansicht::tag('Umfrage läuft', 'info') : '');
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu) $rechts = self::formular(null);
        elseif ($d && $d['stand'] === 'offen' && ($q['aendern'] ?? '') === '1' && Diskussion::leitet($d, Ansicht::$login, self::vorlegen())) $rechts = self::formular($d);
        elseif ($d) $rechts = self::thema($d);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('sms', $fehlt ? 'Die Diskussion ist nicht mehr da.' : 'Themen, die mehr als eine Besprechung brauchen: Meinungen sammeln, abstimmen, Ergebnis festhalten.',
            $fehlt ? '' : '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/diskussion', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Thema beginnen</a>') . '</section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('diskussion', 'QM', 'Diskussionen') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['d'])) . '</div>';
    }

    private static function formular(?array $d): string {
        $o = '<h2>' . ($d ? 'Thema ändern' : 'Neues Thema') . '</h2><label>Thema<input name="titel" maxlength="150" required value="' . qm_h($d['titel'] ?? '') . '"></label>'
            . '<label>Worum geht es?<textarea name="text" rows="4" maxlength="' . Diskussion::MAX_TEXT . '">' . qm_h($d['text'] ?? '') . '</textarea></label><p class="muted fe-klein">Alle mit Zugang zum QM lesen mit. Bitte keine Patientennamen.</p>'
            . '<div class="actions"><button>' . ($d ? 'Speichern' : 'Beginnen') . '</button><a class="button secondary" href="' . qm_h(Ansicht::u('/diskussion', ['d' => $d['id'] ?? 0])) . '">Abbrechen</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/diskussion', $d ? ['d' => $d['id'], 'aendern' => '1'] : ['neu' => '1']), $d ? 'dis-aendern' : 'dis-neu', $d ? ['d' => $d['id'], 'vorher' => Diskussion::vorher($d)] : [], $o) . '</section>';
    }

    private static function thema(array $d): string {
        $id = (int)$d['id'];
        $hier = Ansicht::u('/diskussion', ['d' => $id]);
        $offen = $d['stand'] === 'offen';
        $leitet = Diskussion::leitet($d, Ansicht::$login, self::vorlegen());
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . Ansicht::tag($offen ? 'offen' : 'abgeschlossen', $offen ? 'info' : 'ok') . '</span><span class="qm-bf-aktionen">'
            . ($leitet && $offen ? Bau::ib(Ansicht::u('/diskussion', ['d' => $id, 'aendern' => '1']), 'bearbeiten', 'Bearbeiten') : '') . ($leitet ? Bau::loeschen($hier, 'dis-loeschen', ['d' => $id], 'Mit allen Beiträgen löschen?') : '') . '</span></div>'
            . '<h2 class="fe-text">' . qm_h($d['titel']) . '</h2><p class="muted">begonnen von ' . qm_h($d['name']) . ' am ' . Ansicht::d((int)$d['angelegt']) . '</p>' . ($d['text'] !== '' ? '<p class="qm-frei">' . Bau::text($d['text']) . '</p>' : '')
            . Bau::anhaenge('diskussion', $id, $leitet && $offen, $hier) . ($offen ? Bau::hochladen('diskussion', $id) : '');
        if ($offen) $o .= '<p>' . Bau::knopf($hier, 'dis-besprechung', ['d' => $id], 'Auf die Liste der Teambesprechung', 'team') . '</p>';
        $o .= '</section>';
        if (!$offen) $o .= '<section class="card"><h2>Ergebnis</h2><p class="qm-frei">' . Bau::text($d['ergebnis']) . '</p><p class="muted">abgeschlossen am ' . Ansicht::d((int)$d['fertig_am']) . ' von ' . qm_h($d['fertig_name']) . '</p><div class="actions">'
            . ((int)$d['dokument'] > 0 && ($dok = Dokumente::dokument((int)$d['dokument'])) && ($dok['gueltig'] !== null || !empty(Ansicht::$r['schreiben']) || !empty(Ansicht::$r['vidieren'])) ? '<a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/dokument/' . $dok['id'])) . '">' . Ansicht::sym('dokument') . 'Zum Dokument</a>'
                : (!empty(Ansicht::$r['schreiben']) ? Bau::knopf($hier, 'dis-dokument', ['d' => $id], 'Als Dokumententwurf übernehmen', 'dokument', 'primary') : ''))
            . ($leitet ? Bau::knopf($hier, 'dis-oeffnen', ['d' => $id], 'Wieder öffnen', 'rueckgaengig') : '') . '</div></section>';
        foreach (Diskussion::umfragen($id, Ansicht::$login) as $u) $o .= self::umfrage($u, $hier, $offen, $leitet);
        $o .= '<section class="card"><h2>Beiträge</h2>';
        $beitraege = Diskussion::beitraege($id);
        if (!$beitraege) $o .= '<p class="muted leerstand">Noch keine Beiträge.</p>';
        foreach ($beitraege as $b) $o .= '<div class="qm-beitrag"><p class="muted"><strong>' . qm_h($b['name']) . '</strong> · ' . \PraxisherzModul::wann((int)$b['am']) . '</p><p class="qm-frei">' . Bau::text($b['text']) . '</p>'
            . ($offen && ($leitet || $b['login'] === Ansicht::$login) ? Bau::loeschen($hier, 'dis-beitrag-weg', ['b' => $b['id']], 'Beitrag löschen?') : '') . '</div>';
        if ($offen) $o .= Bau::form($hier, 'dis-schreiben', ['d' => $id], '<label>Ihr Beitrag<textarea name="text" rows="3" required maxlength="' . Diskussion::MAX_TEXT . '"></textarea></label><button class="primary">Beitrag senden</button>');
        $o .= '</section>';
        if ($offen && $leitet) $o .= '<section class="card"><details class="fold"><summary><strong>Umfrage hinzufügen</strong></summary>' . Bau::form($hier, 'dis-umfrage', ['d' => $id], '<label>Frage<input name="frage" maxlength="200" required></label><label>Antworten <small>jede in eine eigene Zeile</small><textarea name="antworten" rows="4" required placeholder="Ja&#10;Nein"></textarea></label>'
            . '<label class="check"><input type="checkbox" name="anonym" value="1"> Anonym. Es wird nur gezählt, das Ergebnis steht erst am Ende da.</label><button class="secondary">Umfrage starten</button>') . '</details>'
            . '<details class="fold"><summary><strong>Mit Ergebnis abschließen</strong></summary>' . Bau::form($hier, 'dis-abschliessen', ['d' => $id], '<label>Was haben wir beschlossen?<textarea name="ergebnis" rows="4" required maxlength="' . Diskussion::MAX_TEXT . '">' . qm_h($d['ergebnis']) . '</textarea></label><button class="secondary">Abschließen</button>') . '</details></section>';
        return $o;
    }

    private static function umfrage(array $u, string $hier, bool $offen, bool $leitet): string {
        $laeuft = $offen && (int)$u['beendet'] === 0;
        $anonym = (int)$u['anonym'] === 1;
        $zeigen = !$anonym || (!$laeuft && !$u['wenig']);   // anonyme Zwischenstände verrieten, wer gerade gewählt hat
        $o = '<section class="card"><div class="qm-bf-kopf"><h2>' . qm_h($u['frage']) . '</h2><span class="vg-marken">' . ($anonym ? Ansicht::tag('anonym', 'opt') : '') . Ansicht::tag($laeuft ? 'läuft' : 'beendet', $laeuft ? 'info' : '') . '</span></div>';
        $max = max(1, ...array_map(static fn(array $w): int => (int)$w['stimmen'], $u['wahl']));
        $darf = $laeuft && (!$anonym || !$u['da']);
        $inhalt = '<ul class="qm-umfrage">';
        foreach ($u['wahl'] as $w) $inhalt .= '<li>' . ($darf ? '<button name="wahl" value="' . $w['id'] . '" class="vg-chip' . ($u['mein'] === (int)$w['id'] ? ' on' : '') . '" aria-pressed="' . ($u['mein'] === (int)$w['id'] ? 'true' : 'false') . '">' . qm_h($w['text']) . '</button>' : '<span>' . qm_h($w['text']) . '</span>')
            . ($zeigen ? '<progress max="' . $max . '" value="' . (int)$w['stimmen'] . '" aria-label="' . qm_h($w['text']) . '"></progress><b>' . (int)$w['stimmen'] . '</b>' . ($w['namen'] ? '<small class="muted">' . qm_h(implode(', ', $w['namen'])) . '</small>' : '') : '') . '</li>';
        $inhalt .= '</ul>';
        $o .= $darf ? Bau::form($hier, 'dis-stimme', ['u' => $u['id']], $inhalt) : $inhalt;
        $o .= '<p class="muted fe-klein">' . ($u['zahl'] === 1 ? '1 Person hat' : $u['zahl'] . ' Personen haben') . ' abgestimmt.' . ($laeuft && $anonym ? ($u['da'] ? ' Ihre Stimme zählt. Das Ergebnis steht hier, sobald die Umfrage endet.' : ' Ein Klick stimmt ab und lässt sich nicht ändern. Das Ergebnis erscheint am Ende, ab ' . Diskussion::MINDEST_ANONYM . ' Stimmen.') : ($laeuft ? ' Ein Klick stimmt ab, bis zum Ende änderbar.' : ($u['wenig'] ? ' Das sind zu wenige für ein anonymes Ergebnis, deshalb steht hier keines.' : ''))) . '</p>';
        return $o . ($laeuft && $leitet ? '<p>' . Bau::knopf($hier, 'dis-umfrage-ende', ['u' => $u['id']], 'Umfrage beenden', '', 'secondary', 'Umfrage beenden?') . '</p>' : '') . '</section>';
    }
}
