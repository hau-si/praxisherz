<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Seite „Fehler und Beschwerden“: links Liste und Häufung, rechts der gewählte Eintrag, das Formular oder die Punkte der Teambesprechung; dazu der
 * Nachweis und die Punkte zum Drucken (beide ohne Namen). Wer das Recht „fehlerbuch“ nicht hat, sieht alles, trägt ein und ändert nur Eigenes (Fehlerbuch::eigener).
 */
final class FehlerbuchAnsicht {
    private const KEINE_NAMEN = 'Bitte keine Patientennamen eintragen.';
    /** So viele erledigte Einträge stehen in der Liste, ältere auf Klick. */
    private const JE_LISTE = 20;
    private const WOCHENTAGE = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

    private static function sym(string $name): string { return Ansicht::sym($name); }
    private static function darf(): bool { return !empty(Ansicht::$r['fehlerbuch']); }

    private static function artTag(string $art): string { [$name, $sym, $klasse] = Fehlerbuch::ARTEN[$art]; return '<span class="tag fe-tag' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . self::sym($sym) . $name . '</span>'; }

    /** „22.12.“, in einem anderen Jahr mit Jahr. */
    private static function kurz(string $tag): string { return date(substr($tag, 0, 4) === date('Y') ? 'd.m.' : 'd.m.Y', (int)strtotime($tag)); }

    /** Formular mit einem Knopf. $felder: versteckte Felder. */
    private static function form(string $ziel, string $aktion, array $felder, string $inhalt, string $klasse = '', string $extra = ''): string {
        $o = '<form method="post"' . $extra . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ' action="' . qm_h($ziel) . '">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . $k . '" value="' . qm_h((string)$w) . '">';
        return $o . $inhalt . '</form>';
    }

    /** Auswahl als Reihe von Chips (Radioknöpfe). @param array<string,array{0:string,1?:string}|string> $werte */
    private static function chips(string $name, array $werte, string $an, bool $pflicht): string {
        $o = '<div class="vg-chips fe-chips" role="radiogroup" aria-labelledby="fe-' . $name . '">';
        foreach ($werte as $k => $w) $o .= '<label class="vg-chip"><input type="radio" name="' . $name . '" value="' . $k . '"' . ($k === $an ? ' checked' : '') . ($pflicht ? ' required' : '') . '>' . (is_array($w) ? self::sym($w[1]) . $w[0] : $w) . '</label>';
        return $o . '</div>';
    }

    public static function seite(array $q, string $meldung, array $personen): string {
        $e = isset($q['e']) && is_string($q['e']) && ctype_digit($q['e']) ? Fehlerbuch::eintrag((int)$q['e']) : null;
        $fehlt = isset($q['e']) && !$e;
        $neu = ($q['neu'] ?? '') === '1';
        $team = !$e && !$neu && ($q['ansicht'] ?? '') === 'team';
        $zahlen = Fehlerbuch::zahlen();
        $stand = is_string($q['stand'] ?? null) && isset(Fehlerbuch::STAENDE[$q['stand']]) ? $q['stand'] : ($e['stand'] ?? 'neu');
        // Ohne Wahl der neueste Eintrag; gibt es nichts Neues, der erste Reiter mit Inhalt.
        if (!$e && !$neu && !isset($q['stand'])) foreach ($zahlen as $s => $n) if ($n > 0) { $stand = $s; break; }
        $liste = Fehlerbuch::liste($stand);
        if (!$e && !$neu && !$team && !$fehlt) $e = $liste[0] ?? null;
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('fehler', 'QM', 'Fehler und Beschwerden') . $meldung
            . '<div class="qm-bf-leiste"><span class="muted">Wir wollen daraus lernen. Es geht nie darum, wer schuld ist.</span>'
            . (array_sum($zahlen) > 0 ? '<span class="qm-bf-rechts"><a class="button secondary mit-icon" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/fehler/druck')) . '">' . self::sym('drucken') . 'Als Nachweis drucken</a></span>' : '') . '</div>' . self::verbandbuch();
        // Auf dem Handy steht das Formular zuerst; ein angeklickter Eintrag rückt dort von selbst ins Bild (qm.js).
        $o .= '<div class="fe-raster' . ($neu || $team ? ' zuerst' : '') . '"><div class="fe-links">' . self::spalte($liste, $zahlen, $stand, $e, $team, ($q['alle'] ?? '') === '1') . self::haeufung() . '</div><div class="fe-rechts" id="eintrag"' . (isset($q['e']) && !isset($q['ok']) && !isset($q['fehler']) ? ' data-fe-zeigen' : '') . '>';
        if ($neu) $o .= self::formular(null);
        elseif ($team) $o .= self::team();
        elseif ($e && ($q['aendern'] ?? '') === '1' && (self::darf() || Fehlerbuch::eigener($e, Ansicht::$login))) $o .= self::formular($e);
        elseif ($e) $o .= self::eintrag($e, $q, $personen);
        elseif ($fehlt) $o .= '<section class="card">' . \PraxisherzModul::leer('flagge', 'Der Eintrag ist nicht mehr da.') . '</section>';
        elseif (array_sum($zahlen) === 0) $o .= '<section class="card">' . \PraxisherzModul::leer('flagge', 'Beinahefehler, Fehler und Beschwerden festhalten, gemeinsam besprechen und etwas ändern. Eintragen dauert keine Minute, auf Wunsch ohne Namen.',
            '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/fehler', ['neu' => '1'])) . '">' . self::sym('plus') . 'Eintragen</a>') . '</section>';
        else $o .= '<section class="card">' . \PraxisherzModul::leer('flagge', 'Hier ist nichts offen.') . '</section>';
        return $o . '</div></div></div>';
    }

    /** Arbeitsunfälle gehören nicht hierher, sondern vertraulich ins Verbandbuch; der Verweis steht nur, wenn die Person das Modul Personal öffnen darf. */
    private static function verbandbuch(): string {
        $pfad = array_search('personal', qm_modul()->menue()['ids'], true);
        return is_string($pfad) ? '<p class="fe-unfall">Jemand aus dem Team hat sich verletzt? <a href="' . qm_h(rtrim($pfad, '/') . '/verbandbuch') . '">Verbandbuch im Modul Personal</a></p>' : '';
    }

    // ---- Linke Spalte -------------------------------------------------------------------------------------------------------

    private static function spalte(array $liste, array $zahlen, string $stand, ?array $e, bool $team, bool $alle): string {
        $o = '<aside class="vg-spalte"><div class="vg-kopf"><h2>Einträge</h2><span class="vg-kopf-knoepfe"><a class="ib haupt" href="' . qm_h(Ansicht::u('/fehler', ['neu' => '1'])) . '" title="Eintragen" aria-label="Eintragen">' . self::sym('plus') . '</a></span></div>'
            . '<nav class="vg-reiter" aria-label="Stand">';
        foreach (Fehlerbuch::STAENDE as $s => [$name]) $o .= '<a class="vg-tab" href="' . qm_h(Ansicht::u('/fehler', ['stand' => $s])) . '"' . ($s === $stand ? ' aria-current="page"' : '') . '>' . $name . '<span class="n">' . $zahlen[$s] . '</span></a>';
        $o .= '</nav>';
        $punkte = count(Fehlerbuch::teamListe());
        if ($punkte > 0 || $team) $o .= '<a class="fe-team" href="' . qm_h(Ansicht::u('/fehler', ['ansicht' => 'team'])) . '"' . ($team ? ' aria-current="true"' : '') . '>' . self::sym('team') . '<span>Für die Teambesprechung</span><b>' . $punkte . '</b></a>';
        if (!$liste) return $o . '<p class="vg-leer">' . ['neu' => 'Keine neuen Einträge.', 'arbeit' => 'Nichts in Arbeit.', 'erledigt' => 'Noch nichts erledigt.'][$stand] . '</p></aside>';
        $spaet = Fehlerbuch::ueberfaellig();
        $gezeigt = $alle || $stand !== 'erledigt' ? $liste : array_slice($liste, 0, self::JE_LISTE);
        if ($e && $e['stand'] === $stand && !in_array($e['id'], array_column($gezeigt, 'id'), true)) $gezeigt = $liste;
        $o .= '<div class="vg-liste">';
        foreach ($gezeigt as $z) {
            $o .= '<a class="vg-zeile ' . Fehlerbuch::STAENDE[$stand][1] . ($e && $e['id'] === $z['id'] ? ' aktiv" aria-current="true' : '') . '" href="' . qm_h(Ansicht::u('/fehler', ['e' => $z['id']])) . '"><span class="vg-zeile-kopf"><span><strong>' . qm_h(Fehlerbuch::teile($z['text'])[0]) . '</strong><small>'
                . Fehlerbuch::BEREICHE[$z['bereich']][0] . ' · ' . self::kurz($z['tag']) . ' · ' . ($z['name'] !== '' ? 'von ' . qm_h($z['name']) : 'ohne Namen') . '</small></span></span><span class="vg-fuss"><span class="vg-marken">' . self::artTag($z['art'])
                . ($z['team'] ? '<span class="tag fe-tag opt" title="Steht auf der Liste für die Teambesprechung">' . self::sym('team') . 'Teambesprechung</span>' : '') . (isset($spaet[$z['id']]) ? Ansicht::tag('überfällig', 'err') : '') . '</span></span></a>';
        }
        $o .= '</div>';
        $rest = count($liste) - count($gezeigt);
        if ($rest > 0) $o .= '<p class="vg-leer"><a href="' . qm_h(Ansicht::u('/fehler', ['stand' => $stand, 'alle' => '1'])) . '">' . ($rest === 1 ? '1 älteren Eintrag' : $rest . ' ältere Einträge') . ' zeigen</a></p>';
        return $o . '</aside>';
    }

    private static function haeufung(): string {
        $h = Fehlerbuch::haeufung();
        if (!$h) return '';
        $n = array_sum($h);
        $o = '<section class="card fe-karte"><h2>Was kam gehäuft vor?</h2><p class="muted fe-klein fe-sub">' . ($n === 1 ? '1 Eintrag' : $n . ' Einträge') . ' in den letzten 12 Monaten</p><ul class="fe-haeufig">';
        $max = max($h);
        foreach (array_slice($h, 0, 4, true) as $b => $z) $o .= '<li><span>' . Fehlerbuch::BEREICHE[$b][0] . '</span>' . BefragungAnsicht::anteil($z / $max) . '<b>' . $z . '</b></li>';
        $rest = array_slice($h, 4, null, true);
        return $o . '</ul>' . ($rest ? '<p class="muted fe-klein">Außerdem: ' . self::aufzaehlen($rest) . '</p>' : '') . '</section>';
    }

    private static function aufzaehlen(array $h): string { return implode(', ', array_map(static fn(string $b, int $z): string => Fehlerbuch::BEREICHE[$b][0] . "\u{A0}" . $z, array_keys($h), $h)); }

    // ---- Formular -----------------------------------------------------------------------------------------------------------

    /** Neuer Eintrag mit autocomplete="off" und data-fe-neu (qm.js): Mit „Zurück“ sähe die nächste Person am gemeinsamen PC sonst Text und Haken „Ohne meinen Namen“. */
    private static function formular(?array $e): string {
        $zurueck = $e ? Ansicht::u('/fehler', ['e' => $e['id']]) : Ansicht::u('/fehler');
        $o = '<h2>' . ($e ? 'Eintrag ändern' : 'Neuer Eintrag') . '</h2><div class="fe-feld"><h3 id="fe-art">Was war es?</h3>' . self::chips('art', Fehlerbuch::ARTEN, $e['art'] ?? '', true) . '<small class="fe-hinweis">Beinahefehler: rechtzeitig bemerkt, es ist nichts passiert.</small></div>'
            . '<div class="fe-feld"><h3 id="fe-bereich">Wo?</h3>' . self::chips('bereich', Fehlerbuch::BEREICHE, $e['bereich'] ?? '', true) . '</div>'
            . '<div class="fe-feld"><h3><label for="fe-text">Was ist passiert?</label></h3><textarea id="fe-text" name="text" rows="4" maxlength="' . Fehlerbuch::MAX_TEXT . '" required>' . qm_h($e['text'] ?? '') . '</textarea><small class="fe-hinweis">' . self::sym('info') . self::KEINE_NAMEN . '</small></div>'
            . '<div class="fe-feld fe-nurb"><h3 id="fe-weg">Wie kam die Beschwerde? <small>freiwillig</small></h3>' . self::chips('weg', Fehlerbuch::WEGE, $e['weg'] ?? '', false) . '</div>'
            . '<div class="fe-tagzeile"><label>Tag<input type="date" name="tag" required max="' . date('Y-m-d') . '" value="' . qm_h($e['tag'] ?? date('Y-m-d')) . '"></label>'
            . ($e && !Fehlerbuch::eigener($e, Ansicht::$login) ? '' : '<label class="check"><input type="checkbox" name="ohne" value="1"><span>Ohne meinen Namen<small>' . ($e ? 'Ihr Name wird beim Speichern entfernt.' : 'Ihr Name wird dann nirgends gespeichert.') . (self::darf() ? '' : ' Den Eintrag können Sie danach nicht mehr ändern.') . '</small></span></label>') . '</div>'
            . '<p class="actions"><button class="primary mit-icon">' . self::sym('haken') . ($e ? 'Speichern' : 'Eintragen') . '</button><a class="button secondary" href="' . qm_h($zurueck) . '">Abbrechen</a></p>';
        return '<section class="card fe-formular">' . ($e ? self::form(Ansicht::u('/fehler', ['e' => $e['id'], 'aendern' => '1']), 'fehler-aendern', ['id' => $e['id']], $o) : self::form(Ansicht::u('/fehler', ['neu' => '1']), 'fehler-eintragen', [], $o, '', ' autocomplete="off" data-fe-neu')) . '</section>';
    }

    // ---- Ein Eintrag --------------------------------------------------------------------------------------------------------

    private static function eintrag(array $e, array $q, array $personen): string {
        $id = (int)$e['id'];
        $hier = Ansicht::u('/fehler', ['e' => $id]);
        $darf = self::darf();
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . self::artTag($e['art']) . '<span class="tag fe-tag opt">' . self::sym(Fehlerbuch::BEREICHE[$e['bereich']][1]) . Fehlerbuch::BEREICHE[$e['bereich']][0] . '</span>'
            . Ansicht::tag(['neu' => 'neu', 'arbeit' => 'in Arbeit', 'erledigt' => 'erledigt'][$e['stand']], ['neu' => 'warn', 'arbeit' => 'info', 'erledigt' => 'ok'][$e['stand']]) . '</span><span class="qm-bf-aktionen">';
        if ($darf || Fehlerbuch::eigener($e, Ansicht::$login)) $o .= '<a class="ib" title="Bearbeiten" aria-label="Bearbeiten" href="' . qm_h(Ansicht::u('/fehler', ['e' => $id, 'aendern' => '1'])) . '">' . self::sym('bearbeiten') . '</a>';
        if ($darf) $o .= self::form($hier, 'fehler-loeschen', ['id' => $id], '<button class="ib rot" title="Löschen" aria-label="Löschen" data-loeschen="Eintrag löschen?">' . self::sym('loeschen') . '</button>', 'inline');
        [$titel, $rest] = Fehlerbuch::teile($e['text']);
        // Ein langer Text ist keine Überschrift mehr: dann in normaler Schrift.
        $o .= '</span></div><p class="fe-text' . (mb_strlen($titel) > 200 ? ' lang' : '') . '">' . qm_h($titel) . '</p>' . ($rest !== '' ? '<p class="fe-rest">' . nl2br(qm_h($rest)) . '</p>' : '')
            . '<p class="muted">' . self::WOCHENTAGE[(int)date('w', (int)strtotime($e['tag']))] . ', ' . Ansicht::d($e['tag']) . ' · ' . ($e['name'] !== '' ? 'eingetragen von ' . qm_h($e['name']) : 'ohne Namen eingetragen')
            . ($e['besprochen'] !== '' ? ' · in der Teambesprechung am ' . Ansicht::d($e['besprochen']) : '') . '</p>';
        if ($e['art'] === 'beschwerde') $o .= $darf ? '<div class="fe-zwei"><div><h3>Wie kam die Beschwerde? <small>freiwillig</small></h3>' . self::wahl($hier, $id, 'weg', Fehlerbuch::WEGE, $e['weg']) . '</div><div><h3>Haben wir geantwortet? <small>freiwillig</small></h3>'
            . self::wahl($hier, $id, 'antwort', Fehlerbuch::ANTWORT, $e['antwort']) . '</div></div>' : (($t = self::beschwerdeText($e)) !== '' ? '<p class="muted">Beschwerde: ' . $t . '</p>' : '');
        return $o . '</section>' . ($darf ? self::weiter($e, $q, $personen, $hier) : self::ansehen($e));
    }

    /** Angabe mit einem Klick: gewählter Chip noch einmal = Angabe weg. */
    private static function wahl(string $hier, int $id, string $feld, array $werte, string $an): string {
        $o = '';
        foreach ($werte as $k => $t) $o .= '<button name="wert" value="' . ($k === $an ? '' : $k) . '" class="vg-chip' . ($k === $an ? ' on' : '') . '" aria-pressed="' . ($k === $an ? 'true' : 'false') . '">' . $t . '</button>';
        return self::form($hier, 'fehler-angabe', ['id' => $id, 'feld' => $feld], $o, 'vg-chips fe-chips');
    }

    private static function beschwerdeText(array $e): string {
        return implode(', ', array_filter([Fehlerbuch::WEGE[$e['weg']] ?? '', ['nein' => 'noch nicht beantwortet', 'ja' => 'beantwortet'][$e['antwort']] ?? '']));
    }

    /** Maßnahmen eines Eintrags; $bearbeiten = mit Knöpfen. */
    private static function massnahmen(array $e, bool $bearbeiten, int $ohne = 0): string {
        $o = '';
        $hier = Ansicht::u('/fehler', ['e' => $e['id']]);
        foreach (Befragung::massnahmen((int)$e['id']) as $m) if ((int)$m['id'] !== $ohne) $o .= BefragungAnsicht::zeile($m, $hier, ['eintrag' => $e['id']], $bearbeiten ? Ansicht::u('/fehler', ['e' => $e['id'], 'm' => $m['id']]) . '#weiter' : '',
            $m['pruefung'] !== '' && $m['pruefung'] < date('Y-m-d'), 'überfällig', '', 'fehler-massnahme', 'bis ');
        return $o === '' ? '' : '<ul class="qm-bf-massnahmen">' . $o . '</ul>';
    }

    /** Ohne das Recht: was daraus geworden ist. */
    private static function ansehen(array $e): string {
        $m = self::massnahmen($e, false);
        return '<section class="card"><h2>Was daraus wurde</h2>' . ($e['stand'] === 'erledigt' ? self::ergebnis($e) : '') . $m
            . ($m === '' && $e['stand'] !== 'erledigt' ? '<p class="muted">Noch keine Maßnahme festgelegt.</p>' : '') . ($e['team'] ? '<p class="muted">Steht auf der Liste für die nächste Teambesprechung.</p>' : '') . '</section>';
    }

    private static function ergebnis(array $e): string { return '<h3>Was hat sich geändert?</h3><p class="fe-ergebnis">' . qm_h($e['ergebnis']) . '</p><p class="muted">erledigt am ' . Ansicht::d($e['erledigt_am']) . '</p>'; }

    private static function weiter(array $e, array $q, array $personen, string $hier): string {
        $id = (int)$e['id'];
        $o = '<section class="card" id="weiter"><h2>' . ($e['stand'] === 'erledigt' ? 'Was daraus wurde' : 'Wie geht es weiter?') . '</h2>';
        if ($e['stand'] === 'erledigt') {
            $o .= self::ergebnis($e) . self::massnahmen($e, false);
        } else {
            $m = is_string($q['m'] ?? null) && ctype_digit($q['m']) ? Befragung::massnahme((int)$q['m'], $id) : null;
            $da = self::massnahmen($e, true, (int)($m['id'] ?? 0));
            $o .= $da;
            if ($m || $da === '') $o .= self::massnahmeFormular($e, $m, $personen, $hier);
            else $o .= '<details class="fe-mehr"' . (($q['m'] ?? '') === 'neu' ? ' open' : '') . '><summary>' . self::sym('plus') . 'Weitere Maßnahme</summary>' . self::massnahmeFormular($e, null, $personen, $hier) . '</details>';
        }
        $o .= '<div class="fe-weg"><div><h3>Gemeinsam besprechen</h3><p class="muted">' . ($e['team'] ? 'Steht auf der Liste für die nächste Teambesprechung.' : 'Kommt auf die Liste für die nächste Teambesprechung.') . '</p></div>'
            . self::form($hier, 'fehler-team', ['id' => $id, 'an' => $e['team'] ? '0' : '1'], '<button class="secondary mit-icon">' . self::sym($e['team'] ? 'rueckgaengig' : 'team') . ($e['team'] ? 'Von der Liste nehmen' : 'In die Teambesprechung') . '</button>') . '</div>';
        if ($e['stand'] === 'erledigt') $o .= '<div class="fe-weg"><div><h3>Doch noch nicht gelöst?</h3><p class="muted">Der Eintrag kommt zurück zu den offenen.</p></div>' . self::form($hier, 'fehler-oeffnen', ['id' => $id], '<button class="secondary mit-icon">' . self::sym('rueckgaengig') . 'Wieder öffnen</button>') . '</div>';
        else $o .= self::form($hier, 'fehler-erledigt', ['id' => $id], '<label>' . ($e['stand'] === 'neu' ? 'Schon gelöst? ' : '') . 'Was hat sich geändert?<input type="text" name="ergebnis" maxlength="' . Fehlerbuch::MAX_ERGEBNIS . '" required placeholder="Ein Satz genügt" value="' . qm_h($e['ergebnis']) . '"></label>'
            . '<button class="secondary mit-icon">' . self::sym('haken') . 'Erledigt</button>', 'fe-weg');
        return $o . '</section>';
    }

    private static function massnahmeFormular(array $e, ?array $m, array $personen, string $hier): string {
        $namen = array_column($personen, 'name');
        // Zuständig war jemand, der heute keinen Zugang mehr hat: Name bleibt wählbar.
        if ($m && $m['zustaendig'] !== '' && !in_array($m['zustaendig'], $namen, true)) $namen[] = $m['zustaendig'];
        $wer = $m ? $m['zustaendig'] : Ansicht::$name;
        $wahl = '<option value="">noch offen</option>';
        foreach ($namen as $n) $wahl .= '<option' . ($n === $wer ? ' selected' : '') . '>' . qm_h($n) . '</option>';
        $o = '<h3>' . ($m ? 'Maßnahme ändern' : 'Maßnahme festlegen') . '</h3><label class="breit">Was ändern wir?<textarea name="titel" rows="1" class="fe-was" maxlength="200" required>' . qm_h($m['titel'] ?? '') . '</textarea></label>'
            . '<label>Wer kümmert sich?<select name="zustaendig">' . $wahl . '</select></label><label>Bis wann?<input type="date" name="pruefung" required value="' . qm_h($m['pruefung'] ?? date('Y-m-d', (int)strtotime('+14 days'))) . '"></label>'
            . '<p class="breit"><button class="primary mit-icon">' . self::sym('haken') . 'Maßnahme speichern</button>' . ($m ? ' <a class="button secondary" href="' . qm_h($hier) . '">Abbrechen</a>' : '') . '</p>';
        return self::form(Ansicht::u('/fehler', ['e' => $e['id'], 'm' => $m['id'] ?? 'neu']) . '#weiter', 'fehler-massnahme', ['eintrag' => $e['id'], 'id' => $m['id'] ?? 0], $o, 'qm-bf-form fe-m');
    }

    // ---- Teambesprechung ----------------------------------------------------------------------------------------------------

    private static function punkt(array $e): string { return '<b>' . qm_h(Fehlerbuch::teile($e['text'])[0]) . '</b><small>' . Fehlerbuch::ARTEN[$e['art']][0] . ' · ' . Fehlerbuch::BEREICHE[$e['bereich']][0] . ' · ' . self::kurz($e['tag']) . '</small>'; }

    private static function team(): string {
        $punkte = Fehlerbuch::teamListe();
        $fertig = Fehlerbuch::heuteBesprochen();
        $darf = self::darf();
        $hier = Ansicht::u('/fehler', ['ansicht' => 'team']);
        $o = '<section class="card fe-karte"><div class="qm-bf-kopf"><h2>Für die nächste Teambesprechung' . ($punkte ? '<span class="zaehler leise">' . count($punkte) . '</span>' : '') . '</h2>'
            . ($punkte ? '<a class="ib" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/fehler/team')) . '" title="Punkte drucken" aria-label="Punkte drucken">' . self::sym('drucken') . '</a>' : '') . '</div>';
        if (!$punkte) $o .= \PraxisherzModul::leer('team', 'Keine offenen Punkte.' . ($darf ? ' Am Eintrag auf „In die Teambesprechung“ klicken.' : ''));
        $zeile = static fn(array $e, bool $ab): string => '<li>' . ($darf ? self::form($hier, 'fehler-besprochen', ['id' => $e['id']], '<label class="check"><input type="checkbox" name="ja" value="1"' . ($ab ? ' checked' : '') . ' data-fe-sofort><span>' . self::punkt($e) . '</span></label><noscript><button class="secondary small">Speichern</button></noscript>') : '<span>' . self::punkt($e) . '</span>')
            . '<a class="ib" href="' . qm_h(Ansicht::u('/fehler', ['e' => $e['id']])) . '" title="Eintrag ansehen" aria-label="Eintrag ansehen">' . self::sym('ansehen') . '</a></li>';
        if ($punkte) $o .= '<ul class="fe-punkte">' . implode('', array_map(static fn(array $e): string => $zeile($e, false), $punkte)) . '</ul>';
        if ($punkte && $darf) $o .= '<p class="muted fe-klein">Haken setzen, wenn der Punkt besprochen ist.</p>';
        if ($punkte && !empty(Ansicht::$r['schreiben'])) $o .= '<p class="actions"><a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/neu', ['geruest' => 'teambesprechung'])) . '">' . self::sym('dokument') . 'Protokoll mit diesen Punkten anlegen</a></p>';
        if ($fertig) $o .= '<h3 class="qm-abstand">Heute besprochen</h3><ul class="fe-punkte fertig">' . implode('', array_map(static fn(array $e): string => $zeile($e, true), $fertig)) . '</ul>';
        return $o . '</section>';
    }

    // ---- Drucken (ohne Namen) -------------------------------------------------------------------------------------------------

    private static function druckKopf(string $titel): string {
        $base = qm_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $titel . '</title><link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="'
            . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script></head><body class="qm-druck qm-bf-druck fe-druck"><p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button>';
    }

    public static function druck(mixed $zeitRoh, array $praxis): string {
        $zeit = is_string($zeitRoh) && isset(Befragung::ZEITEN[$zeitRoh]) ? $zeitRoh : '365';
        $liste = Fehlerbuch::nachweis($zeit);
        $n = array_count_values(array_column($liste, 'stand'));
        $ab = $zeit === 'alle' ? ($liste ? $liste[count($liste) - 1]['tag'] : date('Y-m-d')) : date('Y-m-d', (int)strtotime(Fehlerbuch::vor(date('Y-m-d'), $zeit) . ' +1 day'));
        $o = self::druckKopf('Fehler und Beschwerden – Nachweis') . '<span class="fe-zeit">Zeitraum:';
        foreach (Befragung::ZEITEN as $z => $t) $o .= (string)$z === $zeit ? ' <b>' . $t . '</b>' : ' <a href="' . qm_h(Ansicht::u('/fehler/druck', ['zeit' => (string)$z])) . '">' . $t . '</a>';
        $o .= '</span></p><table class="kopf"><tr><td rowspan="2" class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>Qualitätsmanagement · Fehler und Beschwerden</small></td><td>Zeitraum: ' . Ansicht::d($ab) . ' bis ' . date('d.m.Y') . '</td><td>Ausdruck vom ' . date('d.m.Y') . '</td></tr>'
            . '<tr><td>Einträge: ' . count($liste) . '</td><td>erledigt: ' . ($n['erledigt'] ?? 0) . ' · in Arbeit: ' . ($n['arbeit'] ?? 0) . ' · neu: ' . ($n['neu'] ?? 0) . '</td></tr></table><h1>Fehler und Beschwerden: Nachweis</h1>'
            . '<p>Beinahefehler, Fehler und Beschwerden mit den beschlossenen Maßnahmen. Der Ausdruck enthält keine Namen.</p>';
        if (!$liste) $o .= '<p class="leerstand">In diesem Zeitraum gibt es keine Einträge.</p>';
        else {
            $o .= '<div class="fe-breit"><table class="liste"><thead><tr><th>Tag</th><th>Art</th><th>Bereich</th><th>Was ist passiert?</th><th>Maßnahme</th><th>Stand</th><th>Was hat sich geändert?</th></tr></thead><tbody>';
            foreach ($liste as $e) {
                $m = array_map(static fn(array $m): string => qm_h($m['titel']) . ($m['status'] === 'erledigt' ? ', erledigt ' . Ansicht::d($m['erledigt_am']) : ', bis ' . Ansicht::d($m['pruefung'])), $e['massnahmen']);
                $t = self::beschwerdeText($e);
                $o .= '<tr><td>' . Ansicht::d($e['tag']) . '</td><td>' . Fehlerbuch::ARTEN[$e['art']][0] . ($t !== '' ? '<br><small>' . $t . '</small>' : '') . '</td><td>' . Fehlerbuch::BEREICHE[$e['bereich']][0] . '</td><td>' . nl2br(qm_h($e['text'])) . '</td><td>' . (implode('<br>', $m) ?: '–') . '</td><td>'
                    . ['neu' => 'neu', 'arbeit' => 'in Arbeit', 'erledigt' => 'erledigt'][$e['stand']] . ($e['erledigt_am'] !== '' ? '<br>' . Ansicht::d($e['erledigt_am']) : '') . '</td><td>' . ($e['stand'] === 'erledigt' ? qm_h($e['ergebnis']) : '–') . '</td></tr>';
            }
            $o .= '</tbody></table></div>';
        }
        $h = Fehlerbuch::haeufung();
        if ($h) $o .= '<h2>Häufung in den letzten zwölf Monaten (' . (array_sum($h) === 1 ? '1 Eintrag' : array_sum($h) . ' Einträge') . ')</h2><p>' . self::aufzaehlen($h) . '.</p>';
        return $o . '<p class="unterschrift">Datum, Unterschrift der Praxisleitung: ______________________________</p></body></html>';
    }

    /** Punkte für die Teambesprechung mit Platz für das Ergebnis. */
    public static function druckTeam(array $praxis): string {
        $punkte = Fehlerbuch::teamListe();
        $o = self::druckKopf('Punkte für die Teambesprechung') . '</p><table class="kopf"><tr><td class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>Qualitätsmanagement · Fehler und Beschwerden</small></td><td>Ausdruck vom ' . date('d.m.Y') . '</td></tr></table>'
            . '<h1>Punkte für die Teambesprechung</h1>';
        if (!$punkte) return $o . '<p class="leerstand">Keine offenen Punkte.</p></body></html>';
        $o .= '<div class="fe-breit"><table class="liste"><thead><tr><th>Besprochen</th><th>Was ist passiert?</th><th>Maßnahme</th><th>Ergebnis</th></tr></thead><tbody>';
        foreach ($punkte as $e) $o .= '<tr><td class="fe-kasten"></td><td>' . nl2br(qm_h($e['text'])) . '<br><small>' . Fehlerbuch::ARTEN[$e['art']][0] . ', ' . Fehlerbuch::BEREICHE[$e['bereich']][0] . ', ' . Ansicht::d($e['tag']) . '</small></td><td>'
            . (implode('<br>', array_map(static fn(array $m): string => qm_h($m['titel']), Befragung::massnahmen((int)$e['id']))) ?: '–') . '</td><td class="fe-platz"></td></tr>';
        return $o . '</tbody></table></div></body></html>';
    }
}
