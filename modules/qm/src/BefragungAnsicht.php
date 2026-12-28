<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Seite „Patientenbefragung“ (Recht „befragung“): Ergebnis der anonymen Praxisbewertung mit Ziel und Ampel je Frage, Verlauf nach
 * Quartalen, beschlossene Maßnahmen und ein Ausdruck als Nachweis. Die Zahlen liest Befragung::lesen() aus dem Fragebogen.
 */
final class BefragungAnsicht {
    private const FRAGEBOGEN = '/fragebogen/bewertung';

    private static function zeit(mixed $z): string { return is_string($z) && isset(Befragung::ZEITEN[$z]) ? $z : '90'; }

    private static function ampelTag(string $a): string {
        return $a === '' ? '' : Ansicht::tag(Befragung::AMPEL[$a], ['erreicht' => 'ok', 'knapp' => 'warn', 'unter' => 'err'][$a]);
    }

    /** Balken von 1 bis 4 mit Zielstrich (Diagramm, kein Bediensymbol). */
    private static function balken(?float $schnitt, ?int $ziel, string $ampel): string {
        $x = static fn(float $w): int => (int)round(max(0.0, min(1.0, ($w - 1) / 3)) * 300);
        $o = '<svg class="qm-bf-balken" viewBox="0 0 300 12" preserveAspectRatio="none" aria-hidden="true"><rect class="hg" width="300" height="12" rx="6"/>';
        if ($schnitt !== null) $o .= '<rect class="wert ' . ($ampel !== '' ? $ampel : 'ohne') . '" width="' . max(6, $x($schnitt)) . '" height="12" rx="6"/>';
        if ($ziel !== null) $o .= '<rect class="ziel" x="' . max(0, min(297, $x($ziel / 10) - 1)) . '" width="3" height="12"/>';
        return $o . '</svg>';
    }

    private static function fragebogenDa(): bool { return in_array('fragebogen', qm_modul()->menue()['ids'], true); }

    private static function leer(): string {
        if (!self::fragebogenDa()) return \PraxisherzModul::leer('statistik', 'Noch keine Zahlen. Sie kommen aus der Bewertung der Praxis im Modul „Fragebogen“; es ist nicht installiert oder für Sie nicht freigegeben.', qm_modul()->ziel('modul', 'fragebogen'));
        // Die Einstellungen des Fragebogens öffnen nur Admins.
        $admin = (bool)qm_modul()->menue()['admin'];
        return \PraxisherzModul::leer('statistik', 'Noch keine Zahlen. Sie kommen aus dem Modul „Fragebogen“ (Bewertung der Praxis): Dort muss die Bewertung eingeschaltet und der Briefkasten eingerichtet sein. '
            . 'Danach erscheinen die Zahlen hier von selbst, spätestens nach einigen Minuten.',
            '<a class="button secondary" href="' . qm_h(self::FRAGEBOGEN . '?ansicht=fragen') . '">Bewertung einschalten</a>' . ($admin ? ' <a class="button secondary" href="/fragebogen/einstellungen#briefkasten">Briefkasten einrichten</a>' : ''));
    }

    public static function seite(array $q, string $meldung, array $personen): string {
        $zeit = self::zeit($q['zeit'] ?? null);
        $d = Befragung::lesen();
        $ziele = Befragung::ziele();
        $o = '<div class="qm">' . Ansicht::seitenkopf('befragung', 'QM', 'Patientenbefragung') . $meldung;
        $o .= '<div class="qm-bf-leiste"><span class="zeitwahl" role="group" aria-label="Zeitraum">';
        foreach (Befragung::ZEITEN as $z => $text) {
            $o .= '<a href="' . qm_h(Ansicht::u('/befragung', ['zeit' => (string)$z])) . '"' . ((string)$z === $zeit ? ' aria-current="true"' : '') . '>' . qm_h($text) . '</a>';
        }
        $o .= '</span><span class="qm-bf-rechts">' . (self::fragebogenDa() ? '<a href="' . qm_h(self::FRAGEBOGEN . '?ansicht=fragen') . '">Fragen ändern (Fragebogen)</a>' : '')
            . '<a class="button secondary mit-icon" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/befragung/druck', ['zeit' => $zeit])) . '">' . Ansicht::sym('drucken') . 'Als Nachweis drucken</a></span></div>';

        if (!$d || !$d['fragen']) {
            $o .= '<section class="card">' . self::leer() . '</section>';
        } else {
            $z = $d['zeit'][$zeit];
            $o .= '<section class="card"><h2>Ergebnis und Ziele ' . \PraxisherzModul::hilfe('Die Patienten bewerten jede Frage mit einem von vier Gesichtern: 4 = sehr zufrieden, 1 = unzufrieden. '
                . 'Gezeigt wird der Durchschnitt. Der Strich im Balken ist Ihr Ziel. Die Ampel erscheint erst ab ' . Befragung::MINDEST . ' Antworten, damit einzelne Stimmen nichts auslösen.') . '</h2>';
            $o .= '<p class="qm-bf-summe"><b>' . $z['anzahl'] . '</b> ' . ($z['anzahl'] === 1 ? 'Antwort' : 'Antworten') . ' · Durchschnitt <b>' . Befragung::komma($z['schnitt']) . '</b> von 4'
                . ($z['vor'] !== null ? ' · Zeitraum davor ' . Befragung::komma($z['vor']) : '') . (!$d['an'] ? ' · ' . Ansicht::tag('Bewertung ist ausgeschaltet', 'warn') : '') . '</p>';
            $o .= '<ul class="qm-bf-fragen">';
            foreach ($d['fragen'] as $f) {
                $x = $z['fragen'][$f['id']];
                $ziel = $ziele[$f['id']] ?? null;
                $a = Befragung::ampel($x['schnitt'], $ziel, $x['n']);
                $o .= '<li><div class="qm-bf-frage"><span>' . qm_h($f['text']) . '</span><span class="qm-bf-marke">'
                    . ($a !== '' ? self::ampelTag($a) : ($ziel !== null && $x['n'] < Befragung::MINDEST ? Ansicht::tag('zu wenige Antworten') : '')) . '</span></div>'
                    . '<div class="qm-bf-zeile">' . self::balken($x['schnitt'], $ziel, $a) . '<b class="qm-bf-wert">' . Befragung::komma($x['schnitt']) . '</b>'
                    . '<span class="muted">' . ($ziel !== null ? 'Ziel ' . Befragung::komma($ziel / 10) : 'kein Ziel') . ' · ' . $x['n'] . ' ' . ($x['n'] === 1 ? 'Antwort' : 'Antworten') . '</span></div></li>';
            }
            $o .= '</ul>';
            $o .= '<details class="fold qm-bf-ziele"' . (($q['ziele'] ?? '') === '1' ? ' open' : '') . '><summary>' . Ansicht::sym('bearbeiten') . '<b>Ziele ändern</b></summary>'
                . '<form method="post" action="' . qm_h(Ansicht::u('/befragung', ['zeit' => $zeit])) . '">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="ziele"><input type="hidden" name="zeit" value="' . qm_h($zeit) . '">'
                . '<p class="muted">Ziel je Frage als Durchschnitt von 1,0 bis 4,0 (z. B. 3,5). Leer = kein Ziel. Liegt eine Frage in den letzten ' . Befragung::ZEITEN[Befragung::HINWEIS_ZEIT] . 'n'
                . ' deutlich unter dem Ziel, erscheint ein Hinweis in der Morgenübersicht.</p>';
            foreach ($d['fragen'] as $f) {
                $o .= '<label class="qm-bf-ziel"><span>' . qm_h($f['text']) . '</span><input type="text" inputmode="decimal" maxlength="3" pattern="[1-4]([.,][0-9])?" name="ziel[' . qm_h($f['id']) . ']" value="'
                    . (isset($ziele[$f['id']]) ? Befragung::komma($ziele[$f['id']] / 10) : '') . '" placeholder="–"></label>';
            }
            $o .= '<p><button class="primary">Ziele speichern</button></p></form></details></section>';

            $o .= '<section class="card"><h2>Ergebnis nach Quartalen</h2>' . self::quartale($d, $ziele);
            if ($z['texte'] > 0) $o .= '<p class="muted">Im gewählten Zeitraum gibt es ' . $z['texte'] . ' ' . ($z['texte'] === 1 ? 'Anmerkung' : 'Anmerkungen') . ' von Patienten. Sie stehen aus Datenschutzgründen nur im Fragebogen: <a href="'
                . qm_h(self::FRAGEBOGEN . '?zeit=' . $zeit) . '">Anmerkungen ansehen</a>.</p>';
            $o .= '</section>';
        }

        $o .= self::massnahmenKarte($q, $zeit, $d, $personen);
        return $o . '</div>';
    }

    private static function quartale(array $d, array $ziele): string {
        if (!$d['quartale']) return '<p class="leerstand">Noch keine Quartale mit Antworten.</p>';
        $o = '<div class="qm-bf-tabelle"><table><thead><tr><th>Frage</th>';
        foreach ($d['quartale'] as $qu) $o .= '<th class="zahl">' . qm_h($qu['text']) . '</th>';
        $o .= '<th class="zahl">Ziel</th></tr></thead><tbody>';
        foreach ($d['fragen'] as $f) {
            $ziel = $ziele[$f['id']] ?? null;
            $o .= '<tr><td>' . qm_h($f['text']) . '</td>';
            foreach ($d['quartale'] as $qu) {
                $x = $qu['fragen'][$f['id']];
                $a = Befragung::ampel($x['schnitt'], $ziel, $x['n']);
                $o .= '<td class="zahl' . ($a !== '' ? ' qm-bf-' . $a : '') . '" title="' . $x['n'] . ' ' . ($x['n'] === 1 ? 'Antwort' : 'Antworten') . ($a !== '' ? ', ' . Befragung::AMPEL[$a] : '') . '">' . Befragung::komma($x['schnitt']) . '</td>';
            }
            $o .= '<td class="zahl muted">' . ($ziel !== null ? Befragung::komma($ziel / 10) : '–') . '</td></tr>';
        }
        $o .= '<tr class="qm-bf-antworten"><td>Antworten</td>';
        foreach ($d['quartale'] as $qu) $o .= '<td class="zahl">' . $qu['anzahl'] . '</td>';
        return $o . '<td></td></tr></tbody></table></div>';
    }

    private static function massnahmenKarte(array $q, string $zeit, ?array $d, array $personen): string {
        $liste = Befragung::massnahmen();
        $fragen = array_column($d['fragen'] ?? [], 'text', 'id');
        $hier = Ansicht::u('/befragung', ['zeit' => $zeit]);
        $neu = ($q['neu'] ?? '') === '1';
        $bearbeiten = isset($q['m']) && is_string($q['m']) && ctype_digit($q['m']) ? Befragung::massnahme((int)$q['m']) : null;
        $o = '<section class="card" id="massnahmen"><div class="qm-bf-kopf"><h2>Maßnahmen</h2>'
            . ($neu || $bearbeiten ? '' : '<a class="ib haupt" href="' . qm_h(Ansicht::u('/befragung', ['zeit' => $zeit, 'neu' => '1'])) . '#massnahmen" title="Maßnahme hinzufügen" aria-label="Maßnahme hinzufügen">' . Ansicht::sym('plus') . '</a>') . '</div>';
        if ($neu || $bearbeiten) $o .= self::formular($bearbeiten, $zeit, $fragen, $personen);
        if (!$liste && !$neu) $o .= \PraxisherzModul::leer('liste', 'Noch keine Maßnahmen. Halten Sie hier fest, was Sie nach einer Befragung beschlossen haben, wer sich kümmert und wann Sie die Wirkung prüfen.');
        $heute = date('Y-m-d');
        $o .= '<ul class="qm-bf-massnahmen">';
        foreach ($liste as $m) {
            if ($bearbeiten && (int)$m['id'] === (int)$bearbeiten['id']) continue;
            $o .= self::zeile($m, $hier, ['zeit' => $zeit], Ansicht::u('/befragung', ['zeit' => $zeit, 'm' => (int)$m['id']]) . '#massnahmen', $m['pruefung'] !== '' && $m['pruefung'] <= $heute, 'Prüfung fällig',
                $m['frage'] !== '' && isset($fragen[$m['frage']]) ? 'Zur Frage: ' . $fragen[$m['frage']] : '');
        }
        return $o . '</ul></section>';
    }

    /** Einfacher Balken 0…1 (Häufung im Fehlerbuch). */
    public static function anteil(float $a): string {
        return '<svg class="qm-bf-balken" viewBox="0 0 300 12" preserveAspectRatio="none" aria-hidden="true"><rect class="hg" width="300" height="12" rx="6"/><rect class="wert fe-wert" width="' . max(12, (int)round($a * 300)) . '" height="12" rx="6"/></svg>';
    }

    /**
     * Eine Maßnahme mit Zustand und Knöpfen, auch im Fehlerbuch (FehlerbuchAnsicht).
     * @param string $ziel Adresse der Formulare @param array<string,int|string> $felder zusätzliche Felder @param string $bearbeiten '' = ohne Knöpfe (nur ansehen)
     */
    public static function zeile(array $m, string $ziel, array $felder, string $bearbeiten, bool $spaet, string $spaetText, string $zusatz = '', string $aktion = 'massnahme', string $bis = 'Prüfung am '): string {
        $erledigt = $m['status'] === 'erledigt';
        $faellig = !$erledigt && $spaet;
        $teile = ['beschlossen ' . Ansicht::d($m['beschlossen'])];
        if ($m['zustaendig'] !== '') $teile[] = 'zuständig: ' . qm_h($m['zustaendig']);
        if ($m['pruefung'] !== '') $teile[] = $bis . Ansicht::d($m['pruefung']);
        if ($erledigt && $m['erledigt_am'] !== '') $teile[] = 'erledigt am ' . Ansicht::d($m['erledigt_am']);
        $knopf = static fn(string $was, array $mehr, string $klasse, string $titel, string $sym, string $extra = ''): string => '<form method="post" class="inline" action="' . qm_h($ziel) . '">' . Ansicht::csrfFeld()
            . '<input type="hidden" name="aktion" value="' . $aktion . '-' . $was . '"><input type="hidden" name="id" value="' . (int)$m['id'] . '">'
            . implode('', array_map(static fn($k, $w) => '<input type="hidden" name="' . $k . '" value="' . qm_h((string)$w) . '">', array_keys($felder + $mehr), $felder + $mehr))
            . '<button class="' . $klasse . '" title="' . $titel . '" aria-label="' . $titel . '"' . $extra . '>' . Ansicht::sym($sym) . '</button></form>';
        return '<li class="' . ($erledigt ? 'erledigt' : ($faellig ? 'faellig' : 'offen')) . '"><div class="qm-bf-m"><b>' . qm_h($m['titel']) . '</b> '
            . ($erledigt ? Ansicht::tag('erledigt', 'ok') : ($faellig ? Ansicht::tag($spaetText, 'err') : Ansicht::tag('offen', 'warn')))
            . '<br><span class="muted">' . implode(' · ', $teile) . '</span>'
            . ($zusatz !== '' ? '<br><span class="muted">' . qm_h($zusatz) . '</span>' : '')
            . ($m['ergebnis'] !== '' ? '<br><span>Ergebnis: ' . qm_h($m['ergebnis']) . '</span>' : '') . '</div>'
            . ($bearbeiten === '' ? '' : '<div class="qm-bf-aktionen">'
                . ($erledigt ? $knopf('status', ['erledigt' => '0'], 'ib', 'Wieder öffnen', 'rueckgaengig') : $knopf('status', ['erledigt' => '1'], 'ib', 'Als erledigt eintragen', 'haken'))
                . '<a class="ib" title="Bearbeiten" aria-label="Bearbeiten" href="' . qm_h($bearbeiten) . '">' . Ansicht::sym('bearbeiten') . '</a>'
                . $knopf('loeschen', [], 'ib rot', 'Löschen', 'loeschen', ' data-loeschen="Maßnahme löschen?"') . '</div>') . '</li>';
    }

    private static function formular(?array $m, string $zeit, array $fragen, array $personen): string {
        $w = static fn(string $k, string $vorgabe = ''): string => qm_h((string)($m[$k] ?? $vorgabe));
        $o = '<form method="post" class="qm-bf-form" action="' . qm_h(Ansicht::u('/befragung', ['zeit' => $zeit])) . '">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="massnahme">'
            . '<input type="hidden" name="zeit" value="' . qm_h($zeit) . '"><input type="hidden" name="id" value="' . (int)($m['id'] ?? 0) . '">'
            . '<h3>' . ($m ? 'Maßnahme bearbeiten' : 'Neue Maßnahme') . '</h3>'
            . '<label class="breit">Was wurde beschlossen?<input type="text" name="titel" maxlength="200" required value="' . $w('titel') . '"></label>'
            . '<label>Zur Frage (freiwillig)<select name="frage"><option value="">– allgemein –</option>';
        foreach ($fragen as $id => $text) $o .= '<option value="' . qm_h((string)$id) . '"' . (($m['frage'] ?? '') === (string)$id ? ' selected' : '') . '>' . qm_h($text) . '</option>';
        $o .= '</select></label><label>Zuständig<input type="text" name="zustaendig" maxlength="80" list="qm-bf-personen" value="' . $w('zustaendig') . '"></label><datalist id="qm-bf-personen">';
        foreach ($personen as $p) $o .= '<option value="' . qm_h($p['name']) . '">';
        $o .= '</datalist><label>Beschlossen am<input type="date" name="beschlossen" required value="' . $w('beschlossen', date('Y-m-d')) . '"></label>'
            . '<label>Wirkung prüfen am<input type="date" name="pruefung" value="' . $w('pruefung') . '"></label>';
        if ($m) {
            $o .= '<label>Stand<select name="status"><option value="offen">offen</option><option value="erledigt"' . ($m['status'] === 'erledigt' ? ' selected' : '') . '>erledigt</option></select></label>'
                . '<label class="breit">Ergebnis der Prüfung<input type="text" name="ergebnis" maxlength="500" value="' . $w('ergebnis') . '"></label>';
        }
        return $o . '<p class="breit muted">Bitte keine Patientendaten eintragen.</p><p class="breit"><button class="primary">Speichern</button> <a class="button secondary" href="'
            . qm_h(Ansicht::u('/befragung', ['zeit' => $zeit])) . '#massnahmen">Abbrechen</a></p></form>';
    }

    // ---- Nachweis zum Ausdrucken --------------------------------------------------------------------------------------------

    public static function druck(string $zeitRoh, array $praxis): string {
        $zeit = self::zeit($zeitRoh);
        $d = Befragung::lesen();
        $ziele = Befragung::ziele();
        $base = qm_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Patientenbefragung – Nachweis</title>'
            . '<link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script></head><body class="qm-druck qm-bf-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button></p>'
            . '<table class="kopf"><tr><td rowspan="2" class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>Qualitätsmanagement · Patientenbefragung</small></td>'
            . '<td>Zeitraum: ' . ($zeit === 'alle' ? 'alle Antworten' : 'letzte ' . qm_h(Befragung::ZEITEN[$zeit])) . '</td><td>Ausdruck vom ' . date('d.m.Y') . '</td></tr>'
            . '<tr><td>Antworten: ' . ($d ? $d['zeit'][$zeit]['anzahl'] : 0) . '</td><td>Durchschnitt: ' . Befragung::komma($d ? $d['zeit'][$zeit]['schnitt'] : null) . ' von 4</td></tr></table>'
            . '<h1>Patientenbefragung – Nachweis</h1>'
            . '<p>Anonyme Befragung der Patienten über Tablet im Wartezimmer, Aushang mit QR-Code, Homepage oder Link. Je Frage vier Stufen: 4 = sehr zufrieden, 3 = zufrieden, 2 = weniger zufrieden, 1 = unzufrieden. '
            . 'Angegeben ist der Durchschnitt.</p>';
        if (!$d || !$d['fragen']) {
            $o .= '<p>Für diesen Zeitraum liegen keine Zahlen vor.</p>';
        } else {
            $z = $d['zeit'][$zeit];
            $qu = $z['quellen'];
            $o .= '<p>Herkunft der Antworten: Tablet ' . $qu['tablet'] . ', Aushang ' . $qu['aushang'] . ', Homepage ' . $qu['homepage'] . ', Link ' . $qu['link'] . '.'
                . ($z['vor'] !== null ? ' Durchschnitt im gleich langen Zeitraum davor: ' . Befragung::komma($z['vor']) . '.' : '') . '</p>';
            $o .= '<h2>Ergebnis und Ziele</h2><table class="liste"><thead><tr><th>Frage</th><th>Antworten</th><th>4</th><th>3</th><th>2</th><th>1</th><th>Durchschnitt</th><th>Ziel</th><th>Bewertung</th></tr></thead><tbody>';
            foreach ($d['fragen'] as $f) {
                $x = $z['fragen'][$f['id']];
                $ziel = $ziele[$f['id']] ?? null;
                $a = Befragung::ampel($x['schnitt'], $ziel, $x['n']);
                $o .= '<tr><td>' . qm_h($f['text']) . '</td><td>' . $x['n'] . '</td><td>' . implode('</td><td>', $x['verteilung']) . '</td><td><b>' . Befragung::komma($x['schnitt']) . '</b></td><td>'
                    . ($ziel !== null ? Befragung::komma($ziel / 10) : '–') . '</td><td>' . ($a !== '' ? Befragung::AMPEL[$a] : ($ziel !== null ? 'zu wenige Antworten' : '–')) . '</td></tr>';
            }
            $o .= '</tbody></table><h2>Ergebnis nach Quartalen</h2>' . self::quartale($d, $ziele);
        }
        $o .= '<h2>Maßnahmen</h2>';
        $liste = Befragung::massnahmen();
        if (!$liste) $o .= '<p class="leerstand">Keine Maßnahmen eingetragen.</p>';
        else {
            $o .= '<table class="liste"><thead><tr><th>Maßnahme</th><th>Beschlossen</th><th>Zuständig</th><th>Prüfung</th><th>Stand</th><th>Ergebnis</th></tr></thead><tbody>';
            foreach ($liste as $m) {
                $o .= '<tr><td>' . qm_h($m['titel']) . '</td><td>' . Ansicht::d($m['beschlossen']) . '</td><td>' . qm_h($m['zustaendig']) . '</td><td>' . Ansicht::d($m['pruefung']) . '</td><td>'
                    . ($m['status'] === 'erledigt' ? 'erledigt' . ($m['erledigt_am'] !== '' ? ' am ' . Ansicht::d($m['erledigt_am']) : '') : 'offen') . '</td><td>' . qm_h($m['ergebnis']) . '</td></tr>';
            }
            $o .= '</tbody></table>';
        }
        return $o . '<p class="unterschrift">Datum, Unterschrift der Praxisleitung: ______________________________</p>'
            . '<p class="fuss">Zahlen aus der anonymen Praxisbewertung' . ($d && $d['stand'] !== '' ? ', Stand ' . Ansicht::d($d['stand']) : '') . '. Einzelne Bewertungen und Anmerkungen sind nicht enthalten.</p></body></html>';
    }
}
