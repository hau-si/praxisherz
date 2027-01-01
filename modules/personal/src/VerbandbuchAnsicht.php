<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Seiten des Verbandbuchs (Wahl des Nutzers 24.12.2026): Eintragen = Kacheln, wenige Angaben, daneben die nächsten Schritte; ansehen = Liste links,
 * Eintrag rechts; Druck als Formular. Alles Inhaltliche geht per POST und steht nie in einer Adresse – dort steht höchstens die Nummer.
 */
final class VerbandbuchAnsicht {
    /** @var array{login:string, name:string} */
    public static array $wer = ['login' => '', 'name' => ''];
    /** Konten der Basis (PraxisherzModul::personen) und Bereiche der Praxis (Namen). */
    public static array $konten = [];
    /** @var list<string> */
    public static array $orte = [];
    /** Ein Formular, das nach einem Fehler oder „Rückgängig“ gleich wieder gefüllt erscheint (nie über die Adresse). */
    public static ?array $werte = null;
    /** Abgelehnter Nachtrag: steht nach der Fehlermeldung wieder im Feld. */
    public static ?string $nachtrag = null;

    private static function recht(): bool { return Ansicht::$r['verbandbuch']; }
    private static function link(int $id): string { return Ansicht::u('/verbandbuch', ['e' => $id]); }
    private static function druckLink(int $id): string { return Ansicht::u('/verbandbuch-druck', ['e' => $id]); }

    private static function drucker(int $id): string {
        return '<a class="ib" href="' . pe_h(self::druckLink($id)) . '" target="_blank" rel="noopener" title="Eintrag drucken" aria-label="Eintrag drucken">' . Ansicht::ico('drucken') . '</a>';
    }

    private static function wann(array $e, bool $uhr = true): string {
        pe_modul();
        $t = \PraxisherzModul::wann((int)strtotime($e['tag'] . ' ' . $e['um']), $uhr, Zeiten::jetzt());
        return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }

    private static function stand(array $e): array { return $e['offen'] > 0 ? [$e['offen'] . ' offen', 'warn', 'gelb'] : ($e['schritte'] ? ['erledigt', 'ok', 'gruen'] : ['', '', 'grau']); }

    public static function seite(string $meldung, array $get): string {
        $liste = Verbandbuch::sichtbar(self::$wer, self::recht());
        $nr = is_string($get['e'] ?? null) && ctype_digit($get['e']) ? (int)$get['e'] : 0;
        $e = null;
        foreach ($liste as $x) if ($x['id'] === $nr) $e = $x;
        if ($nr > 0 && !$e && $meldung === '') $meldung = '<p class="error" role="alert">Diesen Eintrag gibt es hier nicht.</p>';
        $kopf = '<div class="pe vb">' . Ansicht::kopfzeile('/verbandbuch') . Ansicht::verbandReiter() . self::rueck($get) . $meldung;
        if (self::recht() && Verbandbuch::$unlesbar > 0) $kopf .= '<p class="error" role="alert">' . (Verbandbuch::$unlesbar === 1 ? 'Ein Eintrag lässt' : Verbandbuch::$unlesbar . ' Einträge lassen') . ' sich nicht entschlüsseln. Bitte den Schlüsselordner aus der Sicherung zurückspielen (Einrichtung → Sicherung).</p>';
        return $kopf . ($e && self::$werte === null ? '<div class="pe-zwei vb-ansehen">' . self::spalte($liste, $e['id']) . self::eintrag($e) . '</div>' : self::formular($liste)) . '</div>';
    }

    /** „Eingetragen. [Rückgängig (10)]“ gleich nach dem Speichern, nur für die Person, die eingetragen hat. */
    private static function rueck(array $get): string {
        $id = is_string($get['rueck'] ?? null) && ctype_digit($get['rueck']) ? (int)$get['rueck'] : 0;
        $e = $id > 0 ? Verbandbuch::eintrag($id) : null;
        if (!$e || $e['von']['login'] !== self::$wer['login'] || $e['nachtraege'] || $e['bewegt'] || self::$werte !== null) return '';
        return \PraxisherzModul::rueckLeiste(pe_modul()->rueckRest($e['erstellt'], Zeiten::jetzt()), Ansicht::u('/verbandbuch'), ['praxisherz-csrf' => Ansicht::$csrf, 'aktion' => 'verband-zurueck', 'id' => $id], 'Eingetragen.');
    }

    // ---- Eintragen -----------------------------------------------------------------------------------------------------------

    /** Inhalt eines zurückgenommenen Eintrags als Formularwerte. */
    public static function alsWerte(array $e): array {
        $personen = Verbandbuch::personen(self::$konten);
        $wem = $e['ma'] > 0 ? 'ma:' . $e['ma'] : 'k:' . $e['login'];
        $helfer = array_search($e['helfer'], $personen, true);
        $s = $t = [];
        foreach ($e['schritte'] as $i => $x) { if ($x['erledigt']) $s[$i] = '1'; $t[$i] = $x['wann']; }
        return ['art' => $e['art'], 'wem' => isset($personen[$wem]) ? $wem : '-', 'wem_name' => isset($personen[$wem]) ? '' : $e['name'], 'helfer' => $helfer !== false ? $helfer : '-', 'helfer_name' => $helfer !== false ? '' : $e['helfer'],
            'ort' => in_array($e['ort'], self::$orte, true) ? $e['ort'] : '-', 'ort_name' => in_array($e['ort'], self::$orte, true) ? '' : $e['ort'], 's' => [$e['art'] => $s], 't' => [$e['art'] => $t]]
            + array_intersect_key($e, array_flip(['tag', 'um', 'hilfe_um', 'hergang', 'verletzung', 'hilfe', 'zeugen']));
    }

    /** @param array<string,string> $werte Wert → Beschriftung */
    private static function chips(string $name, array $werte, string $ist, string $titel): string {
        $o = '<div class="vg-chips vb-chips" role="radiogroup" aria-label="' . pe_h($titel) . '">';
        foreach ($werte as $w => $text) $o .= '<label class="vg-chip"><input type="radio" name="' . $name . '" value="' . pe_h((string)$w) . '" required' . ((string)$w === $ist ? ' checked' : '') . '>' . pe_h($text) . '</label>';
        return $o . '</div>';
    }

    private static function formular(array $liste): string {
        $d = self::$werte ?? [];
        $w = static fn(string $f, string $sonst = ''): string => is_string($d[$f] ?? null) ? $d[$f] : $sonst;
        $personen = Verbandbuch::personen(self::$konten);
        $ich = Verbandbuch::ich(self::$wer['login']);
        $wem = (isset($personen[$ich]) ? [$ich => 'Mir'] : []) + $personen + ['-' => 'Andere Person'];
        $ort = $w('ort', self::$orte ? '' : '-');
        $marke = preg_match('/^[0-9a-f]{32}$/D', $w('marke')) ? $w('marke') : bin2hex(random_bytes(16));
        $o = str_replace('<form ', '<form autocomplete="off" data-nicht-merken data-vb-neu ', Ansicht::form('verband-eintragen', ['marke' => $marke], 'vb-form', Ansicht::u('/verbandbuch'))) . '<h2 class="vb-frage">Was ist passiert?</h2><div class="vb-kacheln" role="radiogroup" aria-label="Was ist passiert?">';
        foreach (Verbandbuch::ARTEN as $art => [$name, $symbol]) $o .= '<label class="vb-kachel"><input type="radio" name="art" value="' . $art . '" required' . ($w('art') === $art ? ' checked' : '') . '>' . Ansicht::ico($symbol) . '<span>' . pe_h($name) . '</span></label>';
        $o .= '</div><div class="vb-raster"><section class="card vb-angaben"><h2>Noch wenige Angaben</h2>'
            . '<h3>Wem ist es passiert?</h3>' . self::chips('wem', $wem, $w('wem', isset($personen[$ich]) ? $ich : ''), 'Wem ist es passiert?') . '<label class="vb-wem-name">Name der Person<input name="wem_name" maxlength="100" value="' . pe_h($w('wem_name')) . '"></label>'
            . '<div class="vb-zeiten">' . Ansicht::feld('Tag', 'tag', $w('tag', Zeiten::heute()), 'date', ' required max="' . Zeiten::heute() . '"') . Ansicht::feld('Uhrzeit', 'um', $w('um'), 'time', ' required') . Ansicht::feld('Erste Hilfe um', 'hilfe_um', $w('hilfe_um'), 'time', ' required') . '</div>'
            . '<h3>Wo?</h3>' . (self::$orte ? self::chips('ort', array_combine(self::$orte, self::$orte) + ['-' => 'Anderer Ort'], $ort, 'Wo?') : '<input type="hidden" name="ort" value="-">')
            . '<label class="' . (self::$orte ? 'vb-ort-name' : 'vb-ort-nur') . '">Ort<input name="ort_name" maxlength="60" value="' . pe_h($w('ort_name')) . '"' . (self::$orte ? '' : ' required') . '></label>'
            . '<label>Wie ist es passiert?<textarea name="hergang" rows="3" maxlength="2000" required>' . pe_h($w('hergang')) . '</textarea></label><p class="vb-hinweis">' . Ansicht::ico('info') . '<span>Patienten bitte nicht mit Namen nennen.</span></p>'
            . '<div class="vb-paar">' . Ansicht::feld('Welche Verletzung?', 'verletzung', $w('verletzung'), 'text', ' required maxlength="300"') . Ansicht::feld('Was wurde getan?', 'hilfe', $w('hilfe'), 'text', ' required maxlength="500"')
            . '<div class="vb-helfer">' . Ansicht::wahl('Wer hat geholfen?', 'helfer', ['' => 'Bitte wählen'] + $personen + ['-' => 'Jemand anderes'], $w('helfer'), ' required') . '<label class="vb-helfer-name">Name der helfenden Person<input name="helfer_name" maxlength="100" value="' . pe_h($w('helfer_name')) . '"></label></div>'
            . Ansicht::feld('Zeugen <small class="muted">(freiwillig)</small>', 'zeugen', $w('zeugen'), 'text', ' maxlength="200"') . '</div>'
            . '<p class="actions"><button class="primary mit-icon">' . Ansicht::ico('haken') . 'Eintragen</button><a class="button secondary" href="' . pe_h(Ansicht::u('/verbandbuch')) . '">Abbrechen</a></p></section>';
        foreach (array_keys(Verbandbuch::ARTEN) as $art) {
            $o .= '<input type="hidden" name="liste[' . $art . ']" value="' . Verbandbuch::listenMarke($art) . '">';
            $schritte = Verbandbuch::schritte($art);
            if (!$schritte) continue;
            // Liste inzwischen geändert: keine Haken an womöglich falsche Schritte setzen
            $gleich = ($d['liste'][$art] ?? Verbandbuch::listenMarke($art)) === Verbandbuch::listenMarke($art);
            $s = $gleich && is_array($d['s'][$art] ?? null) ? $d['s'][$art] : [];
            $t = $gleich && is_array($d['t'][$art] ?? null) ? $d['t'][$art] : [];
            $o .= '<section class="vb-schritte vb-nur-' . $art . '"><h2>Nächste Schritte <small>von der Praxis festgelegt</small></h2><ul>';
            foreach ($schritte as $i => $x) {
                $name = $art . '][' . $i;
                $o .= '<li><label class="vb-schritt"><input type="checkbox" name="s[' . $name . ']" value="1"' . (($s[$i] ?? '') === '1' ? ' checked' : '') . '><span><strong>' . pe_h($x['text']) . '</strong>' . self::klein($x) . '</span></label>' . self::anruf($x)
                    . ($x['tag'] ? '<input type="date" name="t[' . $name . ']" value="' . pe_h(is_string($t[$i] ?? null) ? $t[$i] : '') . '" aria-label="Tag: ' . pe_h($x['text']) . '">' : '') . '</li>';
            }
            $o .= '</ul><p class="vb-fuss">Offene Schritte stehen auf der Startseite der betroffenen Person, bis alles abgehakt ist.</p></section>';
        }
        return $o . self::fruehere($liste) . '</div></form>';
    }

    private static function klein(array $x): string {
        $t = [];
        if ($x['nummer'] !== '') $t[] = pe_h($x['nummer']);
        if ($x['tag']) $t[] = 'Tag nennt Ärztin oder Arzt';
        return $t ? '<small>' . implode(' · ', $t) . '</small>' : '';
    }

    /** Mit dem Modul Telefon wählt das eigene Telefon (personal.js), sonst öffnet der Link das Telefon des Geräts. */
    private static function anruf(array $x): string {
        if ($x['nummer'] === '') return '';
        $nr = preg_replace('/[^0-9+]/', '', $x['nummer']);
        return '<a class="ib" href="tel:' . pe_h((string)$nr) . '" data-vb-anrufen="' . pe_h((string)$nr) . '" title="Anrufen: ' . pe_h($x['nummer']) . '" aria-label="Anrufen: ' . pe_h($x['nummer']) . '">' . Ansicht::ico('telefon') . '</a>';
    }

    private static function wasSichtbar(): string {
        $nach = pe_modul()->fristen()->wert('verbandbuch');
        return '<p class="vb-hinweis">' . Ansicht::ico('schloss') . '<span>' . (self::recht() ? 'Sie sehen alle Einträge. Andere sehen nur ihre eigenen.' : 'Sie sehen nur Ihre eigenen Einträge. Alle Einträge sieht nur, wer das Recht dafür hat.') . ($nach === null ? ' Einträge werden nicht von selbst gelöscht.' : ' Nach ' . ($nach === 5 ? 'fünf' : $nach) . ' Jahren löscht Praxisherz einen Eintrag von selbst.') . '</span></p>';
    }

    private static function fruehere(array $liste): string {
        $o = '<section class="card vb-frueher"><h2>' . (self::recht() ? 'Einträge der Praxis' : 'Meine früheren Einträge') . '</h2>';
        if (!$liste) $o .= '<p class="muted leerstand">Noch keine Einträge.</p>';
        else {
            $o .= '<ul class="vb-liste">';
            foreach (array_slice($liste, 0, 5) as $e) {
                [$name, $symbol] = Verbandbuch::ARTEN[$e['art']];
                $o .= '<li><span class="vb-sym">' . Ansicht::ico($symbol) . '</span><span class="vb-was"><strong>' . pe_h($name) . '</strong><small>' . pe_h(implode(' · ', array_filter([self::wann($e, false), self::recht() ? $e['name'] : $e['ort'], self::stand($e)[0]]))) . '</small></span>'
                    . '<a class="ib" href="' . pe_h(self::link($e['id'])) . '" title="Eintrag ansehen" aria-label="Eintrag ansehen">' . Ansicht::ico('ansehen') . '</a>' . self::drucker($e['id']) . '</li>';
            }
            $o .= '</ul>' . (count($liste) > 5 ? '<p><a href="' . pe_h(self::link($liste[0]['id'])) . '">Alle ' . count($liste) . ' Einträge</a></p>' : '');
        }
        return $o . self::wasSichtbar() . '</section>';
    }

    // ---- Ansehen -------------------------------------------------------------------------------------------------------------

    private static function spalte(array $liste, int $gewaehlt): string {
        $o = '<aside class="vg-spalte vb-spalte"><div class="vg-kopf"><h2>' . (self::recht() ? 'Einträge der Praxis' : 'Meine Einträge') . '</h2><a class="ib haupt" href="' . pe_h(Ansicht::u('/verbandbuch')) . '" title="Neuer Eintrag" aria-label="Neuer Eintrag">' . Ansicht::ico('plus') . '</a></div>'
            . (count($liste) > 8 ? '<input type="search" data-vb-suche placeholder="Eintrag suchen" aria-label="Eintrag suchen" autocomplete="off">' : '') . '<div class="vg-liste">';
        foreach ($liste as $e) {
            [$name, $symbol] = Verbandbuch::ARTEN[$e['art']];
            [$text, $stufe, $farbe] = self::stand($e);
            $o .= '<a class="vg-zeile ' . $farbe . ($e['id'] === $gewaehlt ? ' aktiv" aria-current="true' : '') . '" href="' . pe_h(self::link($e['id'])) . '"><span class="vg-zeile-kopf"><span class="vb-wer"><span class="vb-sym">' . Ansicht::ico($symbol) . '</span><span class="vb-was"><strong>' . pe_h($name) . '</strong><small>'
                . pe_h(self::wann($e) . ' · ' . (self::recht() ? $e['name'] : $e['ort'])) . '</small></span></span>' . Ansicht::tag($text, $stufe) . '</span></a>';
        }
        return $o . '</div>' . self::wasSichtbar() . '</aside>';
    }

    private static function uhr(int $zeit): string { return date('Y-m-d', $zeit) === Zeiten::heute() ? date('H:i', $zeit) . ' Uhr' : date('d.m.Y, H:i', $zeit) . ' Uhr'; }

    private static function eintrag(array $e): string {
        [$name, $symbol] = Verbandbuch::ARTEN[$e['art']];
        $hier = self::link($e['id']);
        $o = '<section class="card vb-eintrag" data-vb-zeigen><header class="vb-kopf"><span class="vb-sym gross">' . Ansicht::ico($symbol) . '</span><div><h2>' . pe_h($name) . '</h2><p>' . pe_h(Zeiten::wochentag($e['tag']) . ', ' . Personal::d($e['tag']) . ', ' . $e['um'] . ' Uhr · ' . $e['ort'] . ' · ' . $e['name']) . '</p></div><a class="button secondary mit-icon" href="#nachtrag">' . Ansicht::ico('bearbeiten') . 'Ergänzen</a>' . self::drucker($e['id']) . '</header>';
        if ($e['schritte']) {
            $o .= '<div class="vb-schritte"><h3>Nächste Schritte <small>von der Praxis festgelegt</small><em>' . (count($e['schritte']) - $e['offen']) . ' von ' . count($e['schritte']) . ' erledigt</em></h3><ul>';
            foreach ($e['schritte'] as $i => $x) {
                $an = $x['erledigt'] !== null;
                $klein = $an ? '<small>' . pe_h(self::uhr($x['erledigt']['zeit']) . ' · ' . $x['erledigt']['name']) . '</small>'
                    : ($x['tag'] && $x['wann'] !== '' ? '<small>Erinnerung am ' . pe_h(Zeiten::wochentag($x['wann']) . ', ' . Personal::d($x['wann'])) . '</small>' : self::klein($x));
                if (!empty($x['wieder'])) $klein .= '<small>wieder geöffnet ' . pe_h(self::uhr($x['wieder']['zeit']) . ' · ' . $x['wieder']['name']) . '</small>';
                $o .= '<li>' . Ansicht::form('verband-haken', ['id' => $e['id'], 's' => $i, 'an' => $an ? '0' : '1'], 'vb-schritt', $hier) . '<button class="vb-haken" role="checkbox" aria-checked="' . ($an ? 'true' : 'false') . '" title="' . ($an ? 'Wieder öffnen' : 'Abhaken') . '" aria-label="' . pe_h($x['text']) . '">' . ($an ? Ansicht::ico('haken') : '') . '</button><span' . ($an ? ' class="fertig"' : '') . '><strong>' . pe_h($x['text']) . '</strong>' . $klein . '</span></form>'
                    . ($an ? '' : self::anruf($x)) . ($x['tag'] && !$an ? Ansicht::form('verband-tag', ['id' => $e['id'], 's' => $i, 'punkt' => $i], 'vb-tag', $hier) . '<input type="date" name="wann" value="' . pe_h($x['wann']) . '" min="' . $e['tag'] . '" aria-label="Tag: ' . pe_h($x['text']) . '"><button class="ib" title="Tag speichern" aria-label="Tag speichern">' . Ansicht::ico('haken') . '</button></form>' : '') . '</li>';
            }
            $o .= '</ul></div>';
        }
        $o .= '<dl class="vb-daten"><div class="breit"><dt>Hergang</dt><dd>' . nl2br(pe_h($e['hergang'])) . '</dd></div>';
        foreach (['Verletzung' => $e['verletzung'], 'Erste Hilfe' => $e['hilfe'], 'Geholfen hat' => $e['helfer'] . ', ' . Verbandbuch::hilfeZeit($e), 'Zeugen' => $e['zeugen'] !== '' ? $e['zeugen'] : 'keine angegeben', 'Eingetragen' => $e['von']['name'] . ', ' . self::uhr($e['erstellt'])] as $t => $w) $o .= '<div><dt>' . $t . '</dt><dd>' . nl2br(pe_h($w)) . '</dd></div>';
        $o .= '</dl>';
        foreach ($e['nachtraege'] as $n) $o .= '<div class="vb-nachtrag"><small>Nachtrag · ' . pe_h($n['name'] . ', ' . self::uhr($n['zeit'])) . '</small><p>' . nl2br(pe_h($n['text'])) . '</p></div>';
        $o .= '<div class="vb-ergaenzen' . (self::$nachtrag !== null ? ' offen' : '') . '" id="nachtrag">' . str_replace('<form ', '<form autocomplete="off" data-nicht-merken ', Ansicht::form('verband-nachtrag', ['id' => $e['id']], '', $hier))
            . '<label>Nachtrag<textarea name="text" rows="3" maxlength="2000" required>' . pe_h((string)self::$nachtrag) . '</textarea></label><p class="muted">Der Eintrag selbst bleibt unverändert. Ihr Name und die Zeit stehen am Nachtrag.</p><p class="actions"><button class="primary mit-icon">' . Ansicht::ico('haken') . 'Nachtrag speichern</button></p></form></div>';
        return $o . '<p class="vb-hinweis vb-frist">' . Ansicht::ico('archiv') . '<span>' . (Verbandbuch::bis($e) === '' ? 'Bleibt vertraulich gespeichert und wird nicht von selbst gelöscht.' : 'Bleibt vertraulich gespeichert, bis ' . Personal::d(Verbandbuch::bis($e)) . '. Danach löscht Praxisherz den Eintrag von selbst.') . '</span></p></section>';
    }

    // ---- Druck -----------------------------------------------------------------------------------------------------------------

    public static function druck(array $e, string $praxis): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $feld = static fn(string $t, string $w, string $k = ''): string => '<div' . ($k !== '' ? ' class="' . $k . '"' : '') . '><dt>' . $t . '</dt><dd>' . ($w !== '' ? nl2br(pe_h($w)) : '–') . '</dd></div>';
        $kreuz = static fn(bool $an, string $t): string => '<span class="vd-wahl"><i>' . ($an ? '✕' : '') . '</i>' . pe_h($t) . '</span>';
        // Titel ohne Name und Unfallart: Er steht im Tab, im Verlauf des Browsers und als Vorschlag für den Dateinamen.
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verbandbuch-Eintrag</title><link rel="stylesheet" href="' . pe_h(pe_basis()) . '/assets/nachweis.css' . $v('nachweis.css') . '">'
            . '<script src="' . pe_h(pe_basis()) . '/assets/nachweis.js' . $v('nachweis.js') . '" defer></script></head><body class="vd"><p class="nw-leiste"><button type="button" data-nw-drucken>Drucken oder als PDF speichern</button></p>'
            . '<header><p class="nw-praxis">' . pe_h($praxis) . '</p><h1>Verbandbuch</h1><p class="nw-klein">Dokumentation der Ersten Hilfe · Vertraulich</p></header><dl class="vd-kasten"><h2>Unfall</h2><div class="ganz"><dt>Was ist passiert?</dt><dd>';
        foreach (Verbandbuch::ARTEN as $art => [$name]) $o .= $kreuz($art === $e['art'], $name);
        $o .= '</dd></div>' . $feld('Name der verletzten Person', $e['name'], 'halb') . $feld('Tag und Uhrzeit', Personal::d($e['tag']) . ', ' . $e['um']) . $feld('Ort', $e['ort']) . $feld('Hergang', $e['hergang'], 'ganz') . $feld('Verletzung', $e['verletzung'], 'halb') . $feld('Zeugen', $e['zeugen'], 'halb')
            . '<h2>Erste Hilfe</h2>' . $feld('Was wurde getan?', $e['hilfe'], 'halb') . $feld('Wer hat geholfen?', $e['helfer']) . $feld('Uhrzeit', Verbandbuch::hilfeZeit($e)) . '</dl>';
        if ($e['schritte']) {
            $o .= '<h2>Nächste Schritte</h2><ul class="vd-schritte">';
            foreach ($e['schritte'] as $x) $o .= '<li>' . $kreuz($x['erledigt'] !== null, $x['text']) . '<small>' . pe_h($x['erledigt'] ? date('d.m.Y, H:i', $x['erledigt']['zeit']) . ' Uhr · ' . $x['erledigt']['name'] : ($x['wann'] !== '' ? 'am ' . Personal::d($x['wann']) : 'offen')) . '</small></li>';
            $o .= '</ul>';
        }
        foreach ($e['nachtraege'] as $i => $n) $o .= ($i === 0 ? '<h2>Nachträge</h2>' : '') . '<div class="vd-nachtrag"><p class="nw-klein">' . pe_h(date('d.m.Y, H:i', $n['zeit']) . ' Uhr · ' . $n['name']) . '</p><p>' . nl2br(pe_h($n['text'])) . '</p></div>';
        return $o . '<p class="nw-klein">Eingetragen am ' . date('d.m.Y, H:i', $e['erstellt']) . ' Uhr von ' . pe_h($e['von']['name']) . '.' . (Verbandbuch::bis($e) === '' ? '' : ' Aufbewahrung bis ' . Personal::d(Verbandbuch::bis($e)) . '.') . '</p></body></html>';
    }

    // ---- Einstellungen und Hinweis ---------------------------------------------------------------------------------------------

    public static function einstellungen(string $hier, array $get): string {
        $offen = is_string($get['vb'] ?? null) ? $get['vb'] : '';
        $o = '<details class="fold" id="verbandbuch" data-symbol="pflaster"><summary><strong>Nächste Schritte nach einem Unfall</strong></summary><p>Diese Schritte erscheinen beim Eintragen. Bitte mit Ihrem Betriebsarzt oder Ihrer Berufsgenossenschaft abstimmen. '
            . Ansicht::hilfe('Eine Telefonnummer bekommt einen Anrufknopf. „Mit Tag“ fragt nach einem Datum, zum Beispiel für eine Nachkontrolle; erinnert wird erst an diesem Tag. Ein leerer Text entfernt den Schritt. Schon gespeicherte Einträge behalten ihre Schritte.') . '</p>';
        foreach (Verbandbuch::ARTEN as $art => [$name]) {
            $liste = Verbandbuch::schritte($art);
            $o .= '<details class="how vb-art" id="vb-' . $art . '"' . ($offen === $art ? ' open' : '') . '><summary>' . pe_h($name) . ' <small class="muted">' . (count($liste) === 1 ? '1 Schritt' : count($liste) . ' Schritte') . '</small></summary>' . Ansicht::form('verband-schritte', ['art' => $art, 'punkt' => $art], 'vb-einst', $hier) . '<ul data-vb-reihe>';
            for ($i = 0, $n = min(Verbandbuch::MAX_SCHRITTE, count($liste) + 2); $i < $n; $i++) {
                $x = $liste[$i] ?? ['text' => '', 'nummer' => '', 'tag' => false];
                $nr = ' ' . ($i + 1);
                $o .= '<li class="vb-ezeile"><input name="text[]" maxlength="' . Verbandbuch::TEXT_MAX . '" value="' . pe_h($x['text']) . '" placeholder="Weiterer Schritt" aria-label="Schritt' . $nr . '"><input name="nummer[]" type="tel" maxlength="30" value="' . pe_h($x['nummer']) . '" placeholder="Telefonnummer" aria-label="Telefonnummer zu Schritt' . $nr . '">'
                    . '<select name="tag[]" aria-label="Tag zu Schritt' . $nr . '"><option value="">ohne Tag</option><option value="1"' . ($x['tag'] ? ' selected' : '') . '>mit Tag</option></select></li>';
            }
            $o .= '</ul><p class="actions"><button class="primary">Speichern</button>' . (Verbandbuch::eigeneSchritte($art) ? '<button class="secondary" name="vorgabe" value="1" formnovalidate data-frage="Vorgabe wiederherstellen?">Auf Vorgabe zurücksetzen</button>' : '') . '</p></form></details>';
        }
        return $o . '</details>';
    }

    /** Startseite der Basis (am Empfang einsehbar): nur dass etwas offen ist – nie Name, Unfallart oder Schritt. @return list<array> */
    public static function hinweise(): array {
        $n = Verbandbuch::faellig(self::$wer, self::recht());
        return $n === 0 ? [] : [['titel' => 'Verbandbuch: offene Schritte', 'text' => $n === 1 ? 'Bitte im Verbandbuch nachsehen.' : $n . ' Einträge bitte im Verbandbuch nachsehen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'link' => Ansicht::u('/verbandbuch')]];
    }
}
