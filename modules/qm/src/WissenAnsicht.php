<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Wissen (nicht verbindlich) und die Legende der Markierungen in T2med als zwei Reiter. */
final class WissenAnsicht {
    private static function darf(): bool { return !empty(Ansicht::$r['schreiben']); }

    public static function seite(array $q, string $meldung): string {
        $liste = Wissen::liste();
        $w = is_string($q['w'] ?? null) && ctype_digit($q['w']) ? Wissen::einer((int)$q['w']) : null;
        $fehlt = isset($q['w']) && !$w;
        $neu = self::darf() && ($q['neu'] ?? '') === '1';
        if (!$w && !$fehlt && !$neu) $w = $liste[0] ?? null;
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Beiträge', self::darf() ? Ansicht::u('/wissen', ['neu' => '1']) : '', 'Beitrag schreiben')
            . (count($liste) > 9 ? '<input type="search" data-filtert="#qm-wissen" placeholder="Beitrag suchen" aria-label="Beitrag suchen">' : '') . ($liste ? '<div class="vg-liste" id="qm-wissen">' : '<p class="vg-leer">Noch keine Beiträge.</p>');
        foreach ($liste as $z) $links .= Bau::zeile(Ansicht::u('/wissen', ['w' => $z['id']]), Wissen::faellig($z) ? 'gelb' : 'grau', $z['titel'], $z['quelle'] . ' · ' . Ansicht::d((int)$z['angelegt']), $w && !$neu && $w['id'] === $z['id'], (Wissen::neu($z) ? Ansicht::tag('neu', 'warn') : '') . (Wissen::faellig($z) ? Ansicht::tag('prüfen', 'warn') : ''));
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu || ($w && self::darf() && ($q['aendern'] ?? '') === '1')) $rechts = self::formular($neu ? null : $w);
        elseif ($w) $rechts = self::beitrag($w);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('info', $fehlt ? 'Der Beitrag ist nicht mehr da.' : 'Neuigkeiten und Hintergrund mit Quelle, dazu die Frage: Was heißt das für uns? Verbindlich ist nur das Handbuch.',
            !$fehlt && self::darf() ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/wissen', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Beitrag schreiben</a>' : '') . '</section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('wissen', 'QM', 'Wissen') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['w'])) . '</div>';
    }

    private static function beitrag(array $w): string {
        $hier = Ansicht::u('/wissen', ['w' => $w['id']]);
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . Ansicht::tag('nicht verbindlich', 'opt') . (Wissen::faellig($w) ? Ansicht::tag('zu prüfen seit ' . Ansicht::d($w['pruefen']), 'warn') : '') . '</span><span class="qm-bf-aktionen">'
            . (self::darf() ? Bau::ib(Ansicht::u('/wissen', ['w' => $w['id'], 'aendern' => '1']), 'bearbeiten', 'Bearbeiten') . Bau::loeschen($hier, 'wissen-loeschen', ['w' => $w['id']], 'Beitrag löschen?') : '') . '</span></div>'
            . '<h2 class="fe-text">' . qm_h($w['titel']) . '</h2>' . ($w['fuer_uns'] !== '' ? '<div class="qm-fueruns"><h3>Was heißt das für uns?</h3><p>' . Bau::text($w['fuer_uns']) . '</p></div>' : '') . '<p class="qm-frei">' . Bau::text($w['text']) . '</p>'
            . '<p class="muted">Quelle: ' . ($w['link'] !== '' ? '<a href="' . qm_h($w['link']) . '" target="_blank" rel="noopener noreferrer">' . qm_h($w['quelle']) . '</a>' : qm_h($w['quelle'])) . '<br>' . qm_h($w['geaendert_von']) . ', ' . Ansicht::d((int)$w['geaendert']) . ($w['pruefen'] !== '' ? ' · nächste Prüfung ' . Ansicht::d($w['pruefen']) : '') . '</p>';
        if (self::darf()) $o .= '<div class="actions">' . (Wissen::faellig($w) ? Bau::knopf($hier, 'wissen-geprueft', ['w' => $w['id']], 'Geprüft, stimmt noch', 'haken', 'primary') : '') . Bau::knopf($hier, 'wissen-dokument', ['w' => $w['id']], 'Regel im Handbuch daraus machen', 'dokument') . '</div>';
        return $o . '</section>';
    }

    private static function formular(?array $w): string {
        $o = '<h2>' . ($w ? 'Beitrag ändern' : 'Neuer Beitrag') . '</h2><label>Überschrift<input name="titel" maxlength="150" required value="' . qm_h($w['titel'] ?? '') . '"></label>'
            . '<label>Text<textarea name="text" rows="7" maxlength="' . Wissen::MAX_TEXT . '" required>' . qm_h($w['text'] ?? '') . '</textarea></label><p class="muted fe-klein">In eigenen Worten schreiben. Fremde Texte nur mit Erlaubnis übernehmen.</p>'
            . '<label>Was heißt das für uns?<textarea name="fuer_uns" rows="3" maxlength="2000">' . qm_h($w['fuer_uns'] ?? '') . '</textarea></label>'
            . '<div class="qm-felder"><label>Quelle<input name="quelle" maxlength="200" required value="' . qm_h($w['quelle'] ?? '') . '"></label><label>Link <small>freiwillig</small><input name="link" type="url" maxlength="500" placeholder="https://" value="' . qm_h($w['link'] ?? '') . '"></label>'
            . '<label>Prüfen am<input type="date" name="pruefen" value="' . qm_h($w ? $w['pruefen'] : date('Y-m-d', (int)strtotime('+1 year'))) . '"></label></div>'
            . '<div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/wissen', ['w' => $w['id'] ?? 0])) . '">Abbrechen</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/wissen', $w ? ['w' => $w['id'], 'aendern' => '1'] : ['neu' => '1']), 'wissen-speichern', ['w' => $w['id'] ?? 0, 'vorher' => $w ? Wissen::vorher($w) : ''], $o) . '</section>';
    }

    // ---- Markierungen -------------------------------------------------------------------------------------------------------

    private static function bild(int $id): string {
        $d = Dateien::liste('markierung', $id)[0] ?? null;
        return $d ? '<img class="qm-marke" src="' . qm_h(Ansicht::u('/datei/' . $d['id'])) . '" alt="">' : '';
    }

    public static function markierungen(array $q, string $meldung): string {
        $liste = Wissen::markierungen();
        $m = is_string($q['m'] ?? null) && ctype_digit($q['m']) && self::darf() ? Wissen::markierung((int)$q['m']) : null;
        $neu = self::darf() && ($q['neu'] ?? '') === '1';
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('markierungen', 'QM', 'Markierungen in T2med') . $meldung;
        if ($neu || $m) $o .= self::markierungFormular($m);
        $o .= '<section class="card"><div class="qm-bf-kopf"><h2>Was bedeutet welche Markierung?</h2><span class="qm-bf-aktionen">' . ($liste ? Bau::ib(Ansicht::u('/wissen/markierungen/druck'), 'drucken', 'Drucken', '', ' target="_blank" rel="noopener"') : '')
            . (self::darf() && !$neu ? Bau::ib(Ansicht::u('/wissen/markierungen', ['neu' => '1']), 'plus', 'Neue Markierung', 'haupt') : '') . '</span></div>';
        if (!$liste) return $o . \PraxisherzModul::leer('etikett', 'Halten Sie fest, welche Markierung Sie in T2med wann setzen, damit alle dasselbe meinen. Die Symbole laden Sie selbst hoch.') . '</section></div>';
        $o .= '<div class="fe-breit"><table class="qm-tabelle"><thead><tr><th>Markierung</th><th>Wann setzen?</th><th>Wann entfernen?</th><th>Wer?</th>' . (self::darf() ? '<th></th>' : '') . '</tr></thead><tbody>';
        foreach ($liste as $z) $o .= '<tr><td data-t="Markierung">' . self::bild((int)$z['id']) . '<strong>' . qm_h($z['name']) . '</strong></td><td data-t="Wann setzen?">' . Bau::text($z['wann']) . '</td><td data-t="Wann entfernen?">' . (Bau::text($z['weg']) ?: '–') . '</td><td data-t="Wer?">' . (qm_h($z['wer']) ?: '–') . '</td>'
            . (self::darf() ? '<td><span class="qm-bf-aktionen">' . Bau::ib(Ansicht::u('/wissen/markierungen', ['m' => $z['id']]), 'bearbeiten', 'Bearbeiten') . Bau::loeschen(Ansicht::u('/wissen/markierungen'), 'markierung-loeschen', ['m' => $z['id']], 'Markierung löschen?') . '</span></td>' : '') . '</tr>';
        return $o . '</tbody></table></div></section></div>';
    }

    private static function markierungFormular(?array $m): string {
        $o = '<h2>' . ($m ? 'Markierung ändern' : 'Neue Markierung') . '</h2><div class="qm-felder"><label>Name<input name="name" maxlength="80" required value="' . qm_h($m['name'] ?? '') . '"></label><label>Wer setzt sie?<input name="wer" maxlength="120" value="' . qm_h($m['wer'] ?? '') . '"></label></div>'
            . '<label>Wann setzen?<textarea name="wann" rows="2" maxlength="500" required>' . qm_h($m['wann'] ?? '') . '</textarea></label><label>Wann wieder entfernen?<textarea name="weg" rows="2" maxlength="500">' . qm_h($m['weg'] ?? '') . '</textarea></label>'
            . '<div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/wissen/markierungen')) . '">' . ($m ? 'Fertig' : 'Abbrechen') . '</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/wissen/markierungen', $m ? ['m' => $m['id']] : ['neu' => '1']), 'markierung-speichern', ['m' => $m['id'] ?? 0, 'vorher' => $m ? Wissen::vorher($m, Wissen::MARKIERUNG) : ''], $o)
            . ($m ? '<h3>Symbol</h3>' . Bau::anhaenge('markierung', (int)$m['id'], true, Ansicht::u('/wissen/markierungen', ['m' => $m['id']])) . Bau::hochladen('markierung', (int)$m['id']) : '<p class="muted fe-klein">Das Symbol laden Sie nach dem Speichern hoch.</p>') . '</section>';
    }

    public static function markierungenDruck(array $praxis): string {
        $o = Bau::druckKopf('Markierungen in T2med', 'Qualitätsmanagement · Wissen', $praxis) . '<table class="liste"><thead><tr><th>Markierung</th><th>Wann setzen?</th><th>Wann entfernen?</th><th>Wer?</th></tr></thead><tbody>';
        foreach (Wissen::markierungen() as $z) $o .= '<tr><td>' . self::bild((int)$z['id']) . '<b>' . qm_h($z['name']) . '</b></td><td>' . Bau::text($z['wann']) . '</td><td>' . (Bau::text($z['weg']) ?: '–') . '</td><td>' . (qm_h($z['wer']) ?: '–') . '</td></tr>';
        return $o . '</tbody></table></body></html>';
    }
}
