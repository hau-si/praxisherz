<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Ausgang, Weg „E-Mail an Patienten“ (Entwurf A, Wahl des Nutzers 17.12.2026): der Patient steht wie im Posteingang oben über Dokument und rechter
 * Spalte (oben(), mit Telefonbuch-Suche oder von Hand), rechts E-Mail, Handy, Einwilligung, Passwortweg, Anhang und Senden (rechts()).
 */
final class PatientenpostAnsicht {
    private static function patientKarte(array $f, string $mehr = ''): string {
        $p = Patientenpost::patient($f);
        $info = implode(' · ', array_filter([$p['geburtsdatum'] !== '' ? 'geb. ' . Dokumente::datumText($p['geburtsdatum']) : '', $p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : '']));
        return \PraxisherzModul::patientKarte(($p['nachname'] !== '' ? ['nachname' => $p['nachname'], 'vorname' => $p['vorname']] : ['name' => 'Kein Patient']) + ['info' => $info, 'quelle' => $p['nachname'] === '' ? '' : ($p['quelle'] === 'telefonbuch' ? 'telefonbuch' : 'hand'),
            'akte' => $p['nummer'] !== '', 'nummer' => $p['nummer'], 'modul' => 'dokumente', 'csrf' => self::csrf(), 'geburtsdatum' => $p['geburtsdatum'],
            'etikett' => $p['nachname'] === '' ? 'Patient' : (['telefonbuch' => 'Verzeichnis', 'dokument' => 'Aus dem Dokument'][$p['quelle']] ?? 'Von Hand')], $mehr);
    }

    private static function csrf(): string { return dk_modul()->csrf(); }

    /** Patient wählen: Suche im Telefonbuch (dokumente.js, gleiche Bausteine wie im Posteingang), sonst von Hand. */
    private static function patientForm(array $f, bool $auf): string {
        $p = Patientenpost::patient($f);
        $id = (int)$f['id'];
        return '<section class="card dk-karte dk-pkform" data-dk-pkform' . ($auf ? '' : ' hidden') . '><h3>' . ($p['nachname'] === '' ? 'Patient eintragen' : 'Patient ändern') . '</h3>'
            . '<div class="dk-psuche" data-dk-psuche hidden><label class="dk-feld"><span>Im Verzeichnis suchen</span><input type="search" data-dk-psuche-feld value="' . dk_h(trim($p['nachname'] . ' ' . $p['vorname'])) . '" maxlength="100" autocomplete="off" placeholder="Name, Geburtsdatum oder Patientennummer"></label>'
            . '<p class="dk-klein" data-dk-pstand aria-live="polite"></p><button type="button" class="dk-link" data-dk-phand>Von Hand eintragen</button></div>'
            . Ansicht::form('pp-patient', $id, '<input type="hidden" name="quelle" value="" data-dk-pquelle>' . ($f['weg'] === 'fax' ? '<input type="hidden" name="empf_name" value=""><input type="hidden" name="empf_nummer" value="">' : '') . '<div data-dk-phandfelder><div class="dk-vier">'
                . Ansicht::feld('Nachname', 'nachname', $p['nachname'], 'maxlength="80" required') . Ansicht::feld('Vorname', 'vorname', $p['vorname'], 'maxlength="80"')
                . Ansicht::feld('Geburtsdatum', 'geburtsdatum', Dokumente::datumText($p['geburtsdatum']), 'placeholder="TT.MM.JJJJ" maxlength="10" inputmode="numeric"')
                . Ansicht::feld('Patientennummer', 'nummer', $p['nummer'], 'maxlength="12" inputmode="numeric"') . '</div><button class="button primary">Übernehmen</button></div>') . '</section>';
    }

    /** Stand der Einwilligung in den Versand per E-Mail und Knopf „Fragebogen zur Einwilligung schicken“. */
    private static function einwilligung(\PraxisherzModul $k, array $f, ?array $z, bool $frei): string {
        if ($frei) return '<p class="dk-klein"><span class="tag ok">Einwilligung</span> ' . dk_h(($z['einw_quelle'] ?? '') === 'signatur' ? 'Unterschrieben am Pad' : 'Im Fragebogen unterschrieben')
            . ' am ' . dk_h(date('d.m.Y', (int)($z['einw_zeit'] ?? 0))) . ' – Versand ohne Rückfrage.</p>';
        $text = match (true) {
            ($z['dokumente'] ?? '') === 'nein' => 'Der Patient möchte Dokumente nur in der Praxis bekommen.',
            ($z['einw'] ?? '') === 'nein' => 'Der Patient hat den Versand per E-Mail abgelehnt.',
            ($z['einw'] ?? '') === 'ja' => 'Nur mündlich zugestimmt (' . date('d.m.Y', (int)($z['einw_zeit'] ?? 0)) . ').',
            default => 'Keine schriftliche Einwilligung in den Versand per E-Mail.',
        };
        $o = '<div class="dk-hinweis-warn" role="note"><p><strong>' . Ansicht::ico('warnung') . dk_h($text) . '</strong> Dokumente gehen elektronisch nur mit Einwilligung des Patienten; '
            . 'ohne schriftliche nur nach dem Haken unten.</p>';
        $fb = in_array('fragebogen', array_values($k->menue()['ids'] ?? []), true);
        if ((int)($z['anfrage'] ?? 0) > 0) $o .= '<p class="dk-klein">Fragebogen zur Einwilligung angefordert am ' . dk_h(date('d.m.Y H:i', (int)$z['anfrage'])) . ' – geht in der nächsten Minute hinaus.</p>';
        elseif (($z['einw'] ?? '') === 'geschickt') $o .= '<p class="dk-klein">Fragebogen zur Einwilligung geschickt am ' . dk_h(date('d.m.Y', (int)($z['einw_zeit'] ?? 0))) . ', noch nicht ausgefüllt.</p>';
        if (($w = Patientenpost::wartet($f)) !== null) $o .= '<p role="status"><strong>' . Ansicht::ico('uhr') . 'Wartet auf die Antwort des Patienten</strong> Stimmt der Patient zu, geht dieses Dokument von selbst per E-Mail hinaus, mit dem Passwortweg, den er wählt (veranlasst von '
            . dk_h($w['wer']) . ').</p><button class="button secondary" name="dann" value="nicht-von-selbst" formnovalidate>Nicht von selbst senden</button> ';
        if ($fb && (int)($z['anfrage'] ?? 0) === 0) {
            $gruende = ['adresse' => 'keine E-Mail-Adresse und keine Handynummer', 'bogen' => 'kein Bogen zur Einwilligung eingestellt (Fragebogen → Einstellungen → Einwilligung)', 'versand' => 'Versand gescheitert', 'daten' => 'Name oder Geburtsdatum fehlt',
                'fremd' => 'die eingetragene Adresse oder Nummer gehört nicht dem Patienten'];
            if ((string)($z['anfrage_stand'] ?? '') !== '') $o .= '<p class="dk-klein">Letzter Versuch ging nicht: ' . dk_h($gruende[(string)$z['anfrage_stand']] ?? 'unbekannter Grund') . '.</p>';
            $o .= '<button class="button secondary mit-icon" name="dann" value="einwilligung" formnovalidate title="Der Patient bekommt den Fragebogen „Versand und Einwilligung“ per E-Mail, ohne E-Mail-Adresse per SMS, und unterschreibt dort.">'
                . Ansicht::ico('mail') . (($z['einw'] ?? '') === 'geschickt' ? 'Fragebogen erneut schicken' : 'Fragebogen zur Einwilligung schicken') . '</button>'
                . ($w === null ? '<p class="dk-klein">Stimmt der Patient dort zu, geht dieses Dokument danach von selbst per E-Mail hinaus.</p>' : '');
        }
        return $o . '</div>';
    }

    private static function wahl(string $name, array $werte, string $an, array $gesperrt = []): string {
        $o = '<div class="dk-wahl" role="radiogroup">';
        foreach ($werte as $w => $text) $o .= '<label class="dk-haken"><input type="radio" name="' . $name . '" value="' . dk_h($w) . '"' . ($w === $an ? ' checked' : '') . (in_array($w, $gesperrt, true) ? ' disabled' : '') . '> ' . dk_h($text) . '</label>';
        return $o . '</div>';
    }

    /** Oben über Dokument und rechter Spalte: Patientenkarte, im Entwurf mit „Patient eintragen/ändern“ und dem Formular (ohne Patient offen). */
    public static function oben(array $f): string {
        $p = Patientenpost::patient($f);
        if ($f['status'] !== 'entwurf') return self::patientKarte($f);
        $ohne = $p['nachname'] === '';
        // Fax ohne Patient: nur ein Knopf, die meisten Faxe brauchen keinen
        if ($ohne && $f['weg'] === 'fax') return '<p class="dk-pkfax"><button type="button" class="button secondary mit-icon" data-dk-pkauf aria-expanded="false">' . Ansicht::ico('person') . 'Patient wählen</button> <span class="dk-klein">Wohnt er in einem Heim, ist dessen Faxnummer vorgewählt.</span></p>' . self::patientForm($f, false);
        $mehr = '<button type="button" class="' . ($ohne ? 'button primary mit-icon' : 'ib" title="Patient ändern" aria-label="Patient ändern') . '" data-dk-pkauf aria-expanded="' . ($ohne ? 'true' : 'false') . '">' . Ansicht::ico('bearbeiten') . ($ohne ? 'Patient eintragen' : '') . '</button>';
        return self::patientKarte($f, $mehr) . self::patientForm($f, $ohne);
    }

    public static function rechts(array $f, \PraxisherzModul $k): string {
        $id = (int)$f['id'];
        $status = (string)$f['status'];
        $d = Patientenpost::daten($f);
        $p = Patientenpost::patient($f);
        if ($status === 'entwurf') {
            $o = '<section class="card dk-karte dk-pp"><h3>E-Mail an den Patienten</h3>';
            if ($p['nachname'] === '') $o .= '<p class="dk-hinweis-warn"><strong>' . Ansicht::ico('person') . 'Bitte oben zuerst den Patienten eintragen.</strong></p>';
            if (($grund = Patientenpost::warteFehler($f)) !== '') $o .= '<p class="error">' . dk_h($grund) . '</p>';
            $bereit = $k->nachrichtenBereit();
            if (!$bereit['mail']) $o .= '<p class="error">Es fehlt eine E-Mail-Adresse zum Senden. ' . $k->ziel('mail') . '</p>';
            $passwort = !$bereit['sms'] ? 'geb' : ($d['passwort'] !== '' ? $d['passwort'] : 'sms');         // ohne SMS geht nur das Geburtsdatum
            // Einwilligung laut Patientenverzeichnis der Basis: ohne schriftliche nur nach Haken „mündlich zugestimmt“; Fragebogen mit einem Klick
            // (der Knopf gehört zum Formular, damit eingetippte E-Mail-Adresse und Handynummer mitgehen)
            $z = $p['nachname'] !== '' ? Patientenpost::zentral($p) : null;
            $frei = Patientenpost::ohneRueckfrage($z);
            $fremd = Patientenpost::fremdeZiele($z, $d['email'], $d['handy'], '');       // auch die Handynummer, falls gerade noch „Geburtsdatum“ gewählt ist
            $frage = $fremd ? \PraxisherzPatienten::fremdFrage($fremd) : '';
            $o .= Ansicht::form('pp-senden', $id, Ansicht::feld('E-Mail', 'email', $d['email'], 'type="email" maxlength="254" autocomplete="off" placeholder="name@example.org"')
                . Ansicht::feld('Handy (für das Passwort per SMS)', 'handy', $d['handy'], 'type="tel" maxlength="40" autocomplete="off" placeholder="0170 1234567"')
                . ($p['nachname'] !== '' ? self::einwilligung($k, $f, $z, $frei) : '')
                . '<fieldset class="dk-fs"><legend>Passwort</legend>' . self::wahl('passwort', Patientenpost::PASSWORT, $passwort, $bereit['sms'] ? [] : ['sms'])
                    . ($bereit['sms'] ? '' : '<p class="dk-klein">SMS ist noch nicht eingerichtet. ' . $k->ziel('sms') . '</p>') . '</fieldset>'
                . '<fieldset class="dk-fs"><legend>Anhang</legend>' . self::wahl('form', Patientenpost::FORM, $d['form'] !== '' ? $d['form'] : 'zip') . '</fieldset>'
                . ($p['nachname'] !== '' && !$frei ? '<label class="dk-haken dk-warnhaken"><input type="checkbox" name="muendlich" value="1" required> Der Patient hat dem Versand per E-Mail mündlich zugestimmt <span class="dk-klein">(wird mit Ihrem Namen im Patientenverzeichnis vermerkt)</span></label>' : '')
                . ($fremd ? \PraxisherzPatienten::fremdHinweis($fremd, $z, $k) : '')
                . '<button class="button primary mit-icon"' . ($frage !== '' ? ' data-frage="' . dk_h($frage) . '"' : '') . ($bereit['mail'] && $p['nachname'] !== '' ? '' : ' disabled') . '>' . Ansicht::ico('senden') . 'Per E-Mail senden</button>'
                . '<p class="dk-klein">Betreff und Text nennen weder Titel noch Inhalt des Dokuments; die Datei heißt „Dokument ' . date('d.m.Y') . '“. ' . Textbausteine::link('Begleittext ändern', 'dokument_mail') . '</p>', 'dk-faxform')
                . '<div class="dk-reihe">' . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Entwurf löschen" aria-label="Entwurf löschen" data-loeschen="Entwurf löschen?">' . Ansicht::ico('loeschen') . '</button>')
                . '<span class="dk-klein">Entwürfe verschwinden nach ' . Faxen::ENTWURF_TAGE . ' Tagen.</span></div></section>';
            return $o;
        }
        $wie = ($d['form'] === 'pdf' ? 'PDF mit Passwort' : 'ZIP mit Passwort') . ', ' . ($d['passwort'] === 'geb' ? 'Passwort = Geburtsdatum' : 'Passwort per SMS');
        $o = '<section class="card dk-karte"><h3>E-Mail an</h3><dl class="dk-dl"><dt>E-Mail</dt><dd>' . dk_h($d['an'] !== '' ? $d['an'] : $d['email']) . '</dd>'
            . ($d['passwort'] !== 'geb' ? '<dt>Handy</dt><dd>' . dk_h($d['handy']) . '</dd>' : '') . '<dt>Versand</dt><dd>' . dk_h($wie) . '</dd></dl></section>';
        if ($status === 'wartet') {
            return $o . '<div class="dk-vorlage" role="status"><strong>' . dk_h(FaxAnsicht::STAND[$f['stand']] ?? 'Unterwegs') . '</strong><p class="dk-klein">Seit ' . dk_h(Ansicht::zeit((int)$f['auftrag_zeit']))
                . '. Die Seite aktualisiert sich von selbst.</p></div>';
        }
        if ($status === 'gesendet') $o .= '<div class="dk-vidiert"><strong>' . Ansicht::ico('haken') . 'Gesendet</strong><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig']))
            . ($d['passwort'] === 'geb' ? ' · Passwort: Geburtsdatum' : ' · Passwort per SMS verschickt') . '</p></div>';
        else $o .= '<div class="dk-dringend" role="alert"><strong>' . Ansicht::ico('warnung') . 'Nicht gesendet</strong><p>' . dk_h((string)$f['fehlertext']) . '</p><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig'])) . '</p></div>';
        $o .= '<div class="dk-reihe">';
        if (is_file(Faxen::pfad($f))) $o .= Ansicht::form('pp-nochmal', $id, '<button class="button ' . ($status === 'gesendet' ? 'secondary' : 'primary') . ' mit-icon"' . ($status === 'gesendet' ? ' data-frage="Noch einmal senden?"' : '') . '>'
            . Ansicht::ico('senden') . ($status === 'gesendet' ? 'Noch einmal senden' : 'Erneut senden') . '</button>');
        return $o . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Löschen" aria-label="Löschen" data-loeschen="Eintrag löschen?">' . Ansicht::ico('loeschen') . '</button>') . '</div>';
    }

    /** Einstellungen → E-Mail an Patienten: Drucker, Ordner und was zum Verschicken eingerichtet sein muss. */
    public static function einstFold(\PraxisherzModul $k): string {
        $bereit = $k->nachrichtenBereit();
        $stand = static fn(string $was, bool $da, string $ziel): string => '<li>' . $was . ': ' . ($da ? '<span class="tag ok">eingerichtet</span>' : '<span class="tag warn">fehlt</span> ' . $k->ziel($ziel)) . '</li>';
        return '<details class="fold" id="patientenpost" data-symbol="mail"><summary><h2>E-Mail an Patienten</h2></summary><div class="fold-body">'
            . '<p>Was am PC auf den Drucker <strong>„' . Patientenpost::DRUCKER . '“</strong> gedruckt oder in den Netzwerkordner <strong>„Patienten-Ausgang“</strong> gelegt wird (einschalten: <a href="/verwaltung/drucker#ablage">Einrichtung → Drucker → Ordner zum Ablegen</a>), erscheint im Ausgang mit dem Weg „E-Mail an Patienten“. '
            . 'Verschickt wird verschlüsselt (ZIP oder PDF mit Passwort), das Passwort kommt per SMS oder ist das Geburtsdatum.</p>'
            . '<ul class="dk-platz">' . $stand('E-Mail zum Versenden', $bereit['mail'], 'mail') . $stand('SMS für das Passwort', $bereit['sms'], 'sms') . '</ul></div></details>';
    }
}
