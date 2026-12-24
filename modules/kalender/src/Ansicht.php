<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einfache Seiten des Moduls (Grundlage, die Gestaltung folgt): Tag mit Terminen und freien Zeiten, Einstellungen. Alle Formulare gehen an /kalender/aktion. */
final class Ansicht {
    /** Pfad → [Titel, Symbol, Recht] */
    public const SEITEN = ['/' => ['Tag', 'kalender', 'kalender'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'einstellen']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';

    private static function h(string $t): string { return \kal_h($t); }
    private static function ico(string $n): string { return \PraxisherzModul::symbol($n); }
    public static function u(string $pfad): string { return \kal_basis() . $pfad; }

    public static function kopf(): string {
        $v = static fn(string $f): string => '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f);
        return '<link rel="stylesheet" href="' . self::h(self::u('/assets/kalender.css')) . $v('kalender.css') . '">';
    }

    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Kalender</p><h1>' . self::SEITEN[$route][0] . '</h1></div><nav class="start-tools" aria-label="Kalender">';
        foreach (self::SEITEN as $p => [$t, $s, $recht]) if (!empty(self::$r[$recht])) $o .= '<a class="button ' . ($p === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . self::h(self::u($p)) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::ico($s) . $t . '</a>';
        return $o . '</nav></header>';
    }

    /** @param array<string,string|int> $felder */
    private static function form(string $aktion, array $felder, string $inhalt, string $klasse = ''): string {
        $o = '<form method="post" action="' . self::h(self::u('/aktion')) . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '><input type="hidden" name="praxisherz-csrf" value="' . self::h(self::$csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h((string)$w) . '">';
        return $o . $inhalt . '</form>';
    }

    /** Knopf „Rückgängig“ der Basis, solange er etwas bewirkt. */
    public static function rueck(\PraxisherzModul $k, string $tag): string {
        $z = Rueckgaengig::offen($k, $k->benutzer());
        return $z ? \PraxisherzModul::rueckLeiste($z['rest'], self::u('/aktion'), ['aktion' => 'rueckgaengig', 'id' => (string)$z['id'], 'zurueck' => $tag, 'praxisherz-csrf' => self::$csrf], $z['text']) : '';
    }

    public static function tag(\PraxisherzModul $k, string $tag): string {
        $p = Tagesplan::tag($k, $tag);
        $o = '<section class="card"><h2>' . self::h($p['titel']) . '</h2><p class="muted"><a href="' . self::h(self::u('/?tag=' . Zeit::plus($tag, -1))) . '">Tag davor</a> · <a href="' . self::h(self::u('/')) . '">Heute</a> · <a href="' . self::h(self::u('/?tag=' . Zeit::plus($tag, 1))) . '">Tag danach</a></p>';
        if ($p['zu'] !== '') $o .= '<p><span class="tag warn">Geschlossen</span> ' . self::h($p['zu']) . '</p>';
        foreach ($p['gesperrt'] as $s) $o .= '<p><span class="tag warn">Geschlossen</span> ' . self::h($s) . '</p>';
        if (!$p['zeilen']) $o .= \PraxisherzModul::leer('kalender', $p['zeiten'] ? 'An diesem Tag ist nichts frei.' : 'An diesem Tag gibt es keine Terminzeiten.');
        else {
            $o .= '<table class="kal-liste"><tr><th>Zeit</th><th>Patient</th><th>Stand</th><th></th></tr>';
            foreach ($p['zeilen'] as $z) $o .= $z['typ'] === 'frei' ? '<tr class="kal-frei"><td>' . $z['uhr'] . '</td><td colspan="2" class="muted">' . ($z['mehr'] ? 'Höchstzahl erreicht' : 'frei') . '</td><td><a class="button secondary small" href="' . self::h(self::u('/?tag=' . $tag . '&neu=' . $z['beginn'] . '&art=' . $z['arten'][0])) . '#neu">Eintragen</a></td></tr>' : self::zeile($z);
            $o .= '</table>';
        }
        return $o . '</section>';
    }

    private static function zeile(array $t): string {
        $was = array_filter([implode(', ', array_column($t['anliegen'], 'name')), $t['anlass'], $t['beratung'] ? 'Beratung' : '', $t['rezept'] ? 'Rezept' : '', $t['au'] ? Angaben::auText($t['au']) : '', $t['au_fragen'] ? 'AU-Wunsch bitte erfragen' : '']);
        $knopf = static fn(string $stand, string $text): string => self::form('stand', ['id' => $t['id'], 'stand' => $stand], '<button class="secondary small">' . $text . '</button>', 'inline');
        $heute = $t['tag'] === Zeit::heute();
        $k = match ($t['stand']) {
            'gebucht', 'vorgemerkt' => ($heute ? $knopf('da', 'Ist da') . $knopf('fertig', 'Fertig') . ($t['beginn'] <= Zeit::jetzt() ? $knopf('nicht_erschienen', 'Nicht erschienen') : '') : '')
                . self::form('absagen', ['id' => $t['id'], 'fassung' => $t['fassung'], 'sms' => $t['handy'] !== '' ? '1' : ''], '<button class="ib rot" title="Absagen" aria-label="Absagen" data-loeschen="Termin absagen?">' . self::ico('schliessen') . '</button>', 'inline'),
            'da' => $knopf('fertig', 'Fertig'),
            'fertig', 'nicht_erschienen' => self::form('stand-zurueck', ['id' => $t['id']], '<button class="ib" title="Zurück" aria-label="Zurück">' . self::ico('zurueck') . '</button>', 'inline'),
            default => '',
        };
        return '<tr><td>' . $t['uhr'] . '</td><td><strong>' . self::h($t['name']) . '</strong>' . ($t['patient']['geburtsdatum'] !== '' ? ' <span class="muted">geb. ' . substr($t['patient']['geburtsdatum'], 8, 2) . '.' . substr($t['patient']['geburtsdatum'], 5, 2) . '.' . substr($t['patient']['geburtsdatum'], 0, 4) . '</span>' : '')
            . '<br>' . self::h($t['art_name'] . ($was ? ': ' . implode(' · ', $was) : '')) . '</td><td>' . self::h(Termine::STAENDE[$t['stand']] . ($t['eingeschoben'] ? ', eingeschoben' : '')) . '</td><td class="kal-knoepfe">' . $k . '</td></tr>';
    }

    /** Einfaches Formular zum Vergeben (Patient von Hand; Karte und Suche kommen mit der Gestaltung). */
    public static function neu(int $beginn, string $kennung): string {
        $art = Terminarten::eine($kennung);
        if (!$art) return '';
        $feld = static fn(string $n, string $t, string $a = ''): string => '<label>' . $t . '<input name="' . $n . '"' . $a . '></label>';
        $o = $feld('patient[nachname]', 'Nachname', ' required maxlength="80"') . $feld('patient[vorname]', 'Vorname', ' maxlength="80"') . $feld('patient[geburtsdatum]', 'Geburtsdatum', ' type="date"') . $feld('patient[nummer]', 'Patientennummer', ' inputmode="numeric" maxlength="12"') . $feld('handy', 'Handynummer für die SMS', ' maxlength="30"')
            . '<fieldset><legend>Anlass</legend>';
        foreach (Terminarten::anliegen($kennung) as $a) $o .= '<label class="check"><input type="checkbox" name="anliegen[]" value="' . (int)$a['id'] . '"> ' . self::h((string)$a['name']) . '</label>';
        $o .= '</fieldset>' . $feld('anlass', 'Anlass in Worten', ' maxlength="' . Angaben::TEXT_MAX . '"') . '<label class="check"><input type="checkbox" name="beratung" value="1"> Beratung oder Untersuchung</label><label class="check"><input type="checkbox" name="rezept" value="1"> Rezept</label>'
            . '<label class="check"><input type="checkbox" name="au" value="1"> AU</label>' . $feld('au_ab', 'AU ab', ' type="date"') . $feld('au_tage', 'AU Tage', ' type="number" min="1" max="' . Angaben::AU_TAGE . '"') . '<label class="check"><input type="checkbox" name="sms" value="1"> SMS mit Tag und Uhrzeit schicken</label><p><button>Termin vergeben</button></p>';
        return '<section class="card" id="neu"><h2>' . self::h($art['name'] . ' ' . Zeit::kurz(Zeit::tagVon($beginn)) . ', ' . Zeit::uhrVon($beginn) . ' Uhr') . '</h2>' . self::form('vergeben', ['terminart' => $kennung, 'beginn' => $beginn, 'kennung' => bin2hex(random_bytes(16))], $o, 'box') . '</section>';
    }

    public static function einstellungen(\PraxisherzModul $k, string $wahl): string {
        $o = '<div data-einst><details class="fold" id="zeiten" data-symbol="kalender" open><summary><h2>Terminzeiten</h2></summary>';
        if (($t = Terminarten::t2medHinweis()) !== '') $o .= '<p class="error" role="alert">' . self::h($t) . '</p>' . self::form('t2med-erledigt', [], '<button class="secondary">Erledigt</button>');
        foreach (Terminarten::liste(false) as $a) {
            $art = (string)$a['kennung'];
            $f = '<label>Name<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="5" max="240" step="5" value="' . (int)$a['dauer'] . '"></label><label>Hinweis in der SMS<input name="hinweis" maxlength="120" value="' . self::h((string)$a['hinweis']) . '"></label>'
                . '<label>Angeboten<select name="aktiv"><option value="1"' . ((int)$a['aktiv'] ? ' selected' : '') . '>ja</option><option value=""' . ((int)$a['aktiv'] ? '' : ' selected') . '>nein</option></select></label><p><button>Speichern</button></p>';
            $z = '';
            foreach (Terminarten::zeiten($art) as $tag => $zeit) $z .= '<label>' . Zeit::TAGE[$tag] . '<input name="zeit[' . $tag . ']" value="' . self::h(Zeit::zeitraeumeText($zeit)) . '" placeholder="keine Termine"></label>';
            $z .= '<label>Höchstens je Zeitraum<input name="hoechstens" inputmode="numeric" value="' . Terminarten::hoechstens($art) . '" placeholder="so viele wie passen"></label><p><button>Zeiten speichern</button></p>';
            $aus = Terminarten::ausserhalb(Oeffnung::paket($k), $art);
            $o .= '<section' . ($art === $wahl ? ' class="kal-gewaehlt"' : '') . '><h3>' . self::h((string)$a['name']) . '</h3>' . ($aus ? '<p><span class="tag warn">Außerhalb der Sprechzeiten</span> ' . self::h(implode(', ', $aus)) . '</p>' : '')
                . '<div class="form-zwei">' . self::form('art-speichern', ['art' => $art], $f, 'box') . self::form('zeiten-speichern', ['art' => $art], $z, 'box') . '</div></section>';
        }
        $o .= '<h3>Neue Terminart</h3>' . self::form('art-speichern', ['art' => ''], '<label>Name<input name="name" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="5" max="240" step="5" value="15"></label><p><button>Anlegen</button></p>', 'box') . '</details>';
        $o .= '<details class="fold" id="anlaesse" data-symbol="liste"><summary><h2>Anlässe</h2></summary><ul class="kal-anlaesse">';
        foreach (Terminarten::anliegen('', false) as $a) $o .= '<li>' . self::h((string)$a['name']) . ((int)$a['aktiv'] ? '' : ' <span class="tag">aus</span>') . ' ' . self::form('anlass-loeschen', ['id' => (int)$a['id']], '<button class="ib rot" title="Anlass löschen" aria-label="Anlass löschen" data-loeschen="Anlass löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</li>';
        $o .= '</ul>' . self::form('anlass-speichern', ['id' => 0, 'pos' => 99], '<label>Neuer Anlass<input name="name" maxlength="60" required></label><p><button>Hinzufügen</button></p>', 'box') . '</details>';
        return $o . '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary>' . self::form('aufbewahrung', [], '<label>Termine löschen nach Tagen<input type="number" name="tage" min="1" max="' . Pflege::TAGE_MAX . '" value="' . Pflege::tage() . '"></label><p><button>Speichern</button></p>', 'box') . '</details></div>';
    }
}
