<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Oberfläche zum Faxen direkt am Dokument: „Antworten“ (Text auf dem Fax, Entwurf A vom 21.12.2026), Aufklappfeld „Senden“, Meldungen zu Faxen eines
 * Dokuments und die Einstellungen der Textbausteine. Bedienung in antwort.js; keine Inline-Styles (CSP), Lagen setzt das Skript.
 */
final class AntwortAnsicht extends Ansicht {
    public const MELDUNGEN = ['antwort-gesendet' => 'Die Antwort ist unterwegs. Das Ergebnis steht hier am Dokument, sobald sie angekommen ist.', 'dok-gesendet' => 'Das Fax ist unterwegs. Das Ergebnis steht hier am Dokument, sobald es angekommen ist.',
        'dok-kim-gesendet' => 'Per KIM gesendet: an das Clientmodul übergeben. Der Eintrag steht im Ausgang unter „Gesendet“.', 'dok-fax-erneut' => 'Das Fax wird noch einmal gesendet.', 'dok-fax-weg' => 'Die Meldung ist weg.', 'antwort-akte' => 'Die Antwort liegt in der T2med-Akte.', 'antwort-ohne' => 'Die Antwort wird nicht in die Akte geschrieben.', 'antwort-teil' => 'Vermerkt. Der Rest der Antwort fehlt noch in der Akte.',];

    /** „Danach erledigt“: nur anbieten, wenn das Dokument danach wirklich erledigt wird; sonst steht der Grund da. $gesehen = Antwort einer Ärztin, eines Arztes. */
    private static function erledigtHaken(array $d, bool $an, bool $gesehen = false): string {
        if ($gesehen) $d['dringend'] = 0;
        $grund = Faxen::bleibtOffen($d);
        if ($grund !== '') return '<p class="dk-klein">Das Dokument bleibt danach offen: ' . dk_h($grund) . '.</p>';
        return '<label class="dk-haken"><input type="checkbox" name="erledigt" value="1"' . ($an ? ' checked' : '') . '> Danach erledigt</label>';
    }

    /** Darf die angemeldete Person auf dieses Fax antworten? Was beim Arzt liegt, beantwortet nur, wer es dort ansehen darf. */
    public static function darfAntworten(array $d): bool {
        return self::$r['fax'] && (self::$r['eingang'] || self::$r['vidieren']) && Antwort::moeglich($d) && ($d['status'] !== 'arzt' || self::vidierbar($d));
    }

    /** Empfänger eines Faxes: Name und Nummer groß, „ändern“ zeigt die Felder mit Suche im Telefonbuch (nur Einträge mit Faxnummer). */
    private static function empfaenger(array $e, string $leer, ?array $heim = null): string {
        $da = $e['nummer'] !== '';
        $h = $heim && $heim['nummer'] !== '' ? $heim : null;
        return '<div class="dk-empf" data-dk-empf="' . dk_h(self::u('/kontakte')) . '"><p class="dk-empf-wer" data-dk-empf-wer' . ($da ? '' : ' hidden') . '><strong data-dk-empf-name>' . dk_h($e['name'] !== '' ? $e['name'] : 'Absender ohne Namen') . '</strong>'
            . ($h ? '<small data-dk-empf-heim="' . dk_h(Faxen::anzeige($h['nummer'])) . '"' . ($h['nummer'] === $e['nummer'] ? '' : ' hidden') . '>(Heim des Patienten)</small>' : '') . '<b data-dk-empf-nr>' . dk_h(Faxen::anzeige($e['nummer'])) . '</b>'
            . '<button type="button" class="dk-link" data-dk-empf-aendern>Empfänger ändern</button></p>'
            . '<div class="dk-empf-felder" data-dk-empf-felder' . ($da ? ' hidden' : '') . '>' . ($da ? '' : '<p class="dk-klein">' . dk_h($leer) . '</p>')
            . '<label class="dk-feld"><span>Empfänger</span><input name="name" maxlength="80" autocomplete="off" value="' . dk_h($e['name']) . '" placeholder="Name im Verzeichnis suchen" data-dk-empf-fname></label><ul class="dk-empf-liste" data-dk-empf-liste hidden></ul>'
            . '<label class="dk-feld"><span>Faxnummer</span><input name="nummer" type="tel" inputmode="tel" maxlength="30" autocomplete="off" required value="' . dk_h(Faxen::anzeige($e['nummer'])) . '" data-dk-empf-fnr></label></div></div>'
            . ($h && $h['nummer'] !== $e['nummer'] ? '<div class="vg-chips" aria-label="Heim des Patienten"><button type="button" class="vg-chip" data-dk-empf-wahl data-name="' . dk_h($h['name']) . '" data-nr="' . dk_h(Faxen::anzeige($h['nummer'])) . '">' . dk_h($h['name']) . ' (Heim des Patienten)</button></div>' : '')
            . ($heim && !$h ? self::heimOhneFax($heim) : '');
    }

    private static function fuer(array $d, ?array $heim): string { return $heim ? '<input type="hidden" name="fuer" value="' . Faxen::markeDokument($d) . '">' : ''; }

    /** Heimpatient, aber weder am Wohnbereich noch am Heim steht eine Faxnummer: kurz sagen, wo sie hingehört. */
    public static function heimOhneFax(array $heim): string {
        return '<p class="dk-klein">Heim des Patienten: ' . dk_h($heim['name']) . ', dort steht noch keine Faxnummer. ' . (dk_modul()->darfPatienten()
            ? '<a class="ziel" href="' . dk_h(FaxAnsicht::ZENTRAL . '?art=fest&id=' . $heim['rid'] . ($heim['bid'] > 0 ? '&b=' . $heim['bid'] : '')) . '">Faxnummer eintragen</a>' : 'Eintragen kann sie, wer das Verzeichnis bearbeiten darf.') . '</p>';
    }

    /** Aufklappfeld „Senden“ an jedem Dokument: per Fax (Absender vorgewählt, Favoriten) oder per KIM, sofort. Die Auswahl steht nur da, wenn beides geht. */
    public static function senden(array $d): string {
        if (!self::$r['fax'] || in_array($d['status'], ['neu', 'papierkorb'], true)) return '';
        $id = (int)$d['id'];
        $kim = Kim::bereit() ? self::sendenKim($d) : '';
        $fax = Faxen::bereit();
        if (!$fax) $innen = $kim !== '' ? '' : '<p class="dk-klein">Zum Faxen fehlt das Modul Telefon. ' . dk_modul()->ziel('modul', 'telefon', 'Telefon installieren') . '</p>';
        else {
            $e = Antwort::absender($d);
            $heim = Faxen::heimZumDokument($d);
            // Kein Absender, an den es zurückginge: Heim des Patienten vorgewählt, sonst steht es als ein Klick daneben
            if ($e['nummer'] === '' && $heim && $heim['nummer'] !== '') $e = ['name' => $heim['name'], 'nummer' => $heim['nummer']];
            $chips = '';
            $n = 0;
            foreach (Faxen::kontakte() as $c) {
                if (!(int)$c['favorit'] || $n++ >= 6) break;
                $chips .= '<button type="button" class="vg-chip" data-dk-empf-wahl data-name="' . dk_h((string)$c['name']) . '" data-nr="' . dk_h(Faxen::anzeige((string)$c['nummer'])) . '">' . FaxAnsicht::kontaktSymbol($c) . dk_h((string)$c['name']) . '</button>';
            }
            $innen = self::form('dok-senden', $id, '<input type="hidden" name="schluessel" value="' . Faxen::neuerSchluessel() . '"><p class="dk-klein">Das Dokument wird sofort gefaxt' . ((int)$d['seiten'] > 0 ? ' (' . (int)$d['seiten'] . ((int)$d['seiten'] === 1 ? ' Seite' : ' Seiten') . ')' : '') . ':</p>'
                . self::empfaenger($e, $d['quelle'] === 'fax' ? 'Der Absender hat keine Nummer übermittelt. Bitte den Empfänger wählen.' : 'Bitte den Empfänger wählen oder die Faxnummer eintragen.', $heim)
                . self::fuer($d, $heim)
                . ($chips !== '' ? '<div class="vg-chips" aria-label="Favoriten">' . $chips . '</div>' : '')
                . (self::$r['eingang'] && in_array($d['status'], ['offen', 'vidiert'], true) ? self::erledigtHaken($d, false) : '')
                . '<button class="button primary mit-icon">' . self::ico('senden') . 'Jetzt faxen</button>', '', 'data-dk-senden');
        }
        if ($kim !== '') $innen = (!$fax ? '' : '<div class="ph-aw-wege" role="group" aria-label="Weg"><button type="button" data-dk-sendeweg="fax" aria-pressed="true">Fax</button><button type="button" data-dk-sendeweg="kim" aria-pressed="false">KIM</button></div><div data-dk-sendeteil="fax">' . $innen . '</div>')
            . '<div data-dk-sendeteil="kim"' . ($fax ? ' hidden' : '') . '>' . $kim . '</div>';
        $wie = $kim === '' ? 'faxen' : ($fax ? 'per Fax oder KIM senden' : 'per KIM senden');
        return '<details class="dk-akt rechts" data-dk-sendefeld><summary class="dk-aktknopf" title="Dieses Dokument ' . $wie . '" aria-label="Senden">' . self::ico('senden') . '<span class="dk-aktwort">Senden</span></summary><div class="dk-aktfeld">' . $innen . '</div></details>';
    }

    /** Dieses Dokument per KIM an eine Praxis, Klinik oder Einrichtung: Empfänger aus dem Verzeichnis, sofort; es steht danach im Ausgang unter „Gesendet“. */
    private static function sendenKim(array $d): string {
        if ((int)@filesize(Dokumente::pfad($d)) > Kim::PDF_MAX) return '<p class="dk-klein">Das Dokument ist für KIM zu groß (höchstens 10 MB).</p>';
        return self::form('dok-kim-senden', (int)$d['id'], '<input type="hidden" name="schluessel" value="' . Faxen::neuerSchluessel() . '"><p class="dk-klein">Das Dokument wird sofort als PDF per KIM gesendet:</p>'
            . FaxAnsicht::kimEmpfaenger('', 'dk-kimbuch')
            . (self::$r['eingang'] && in_array($d['status'], ['offen', 'vidiert'], true) ? self::erledigtHaken($d, false) : '')
            . '<button class="button primary mit-icon">' . self::ico('senden') . 'Per KIM senden</button>', '', 'data-dk-einmal');
    }

    /** Meldungen am Dokument: Fax unterwegs, gescheitert (rot, mit den nächsten Schritten) und eine Antwort, die noch in die Akte gehört. */
    public static function faxHinweise(array $d): string {
        $o = '';
        $id = (int)$d['id'];
        foreach (Faxen::zumDokument($id) as $f) {
            $antwort = $f['antwort'] !== '';
            $was = $antwort ? 'Ihre Antwort' : 'Das Fax';
            $wer = dk_h($f['name']) . ' (' . dk_h(Faxen::anzeige((string)$f['nummer'])) . ')';
            $fid = '<input type="hidden" name="fax" value="' . (int)$f['id'] . '">';
            if ($f['status'] === 'wartet') $o .= '<p class="dk-faxweg">' . self::ico('senden') . '<span>' . $was . ' an ' . $wer . ' ist unterwegs.' . ($f['danach'] !== 'erledigt' ? '' : (($bleibt = Faxen::bleibtOffen($d)) === '' ? ' Danach wird das Dokument erledigt.' : ' Das Dokument bleibt danach offen: ' . dk_h($bleibt) . '.')) . '</span></p>';
            elseif (in_array($f['status'], ['fehler', 'abgebrochen'], true)) {
                $o .= '<div class="dk-faxfehler" role="alert"><strong>' . self::ico('warnung') . ($f['status'] === 'fehler' ? ($antwort ? 'Antwort nicht angekommen' : 'Fax nicht angekommen') : ($antwort ? 'Antwort abgebrochen' : 'Fax abgebrochen')) . '</strong><p>' . $was . ' an ' . $wer
                    . ($f['status'] === 'fehler' ? ': ' . dk_h(Faxen::GRUND[$f['grund']] ?? 'Unbekannter Fehler') : ' wurde abgebrochen') . '.</p>';
                if (self::$r['fax']) $o .= '<div class="dk-faxschritte">' . self::form('dok-fax-erneut', $id, $fid . '<button class="button secondary mit-icon">' . self::ico('aktualisieren') . 'Erneut senden</button>', 'inline')
                    . ($antwort && self::darfAntworten($d) ? '<a class="button secondary mit-icon" href="' . dk_h(AntwortFeld::hier($d, '1')) . '">' . self::ico('bearbeiten') . 'Antwort ändern</a>' : '')
                    . self::form('dok-fax-weg', $id, $fid . '<button class="dk-link" data-loeschen="Fax verwerfen?" title="Das gescheiterte Fax löschen' . ($antwort ? ', der Text der Antwort geht dabei verloren' : '') . '">Fax verwerfen</button>', 'inline') . '</div>';
                $o .= '</div>';
            } elseif (in_array($f['akte_stand'], ['offen', 'laeuft'], true)) $o .= '<p class="dk-faxweg">' . self::ico('ordner') . '<span>' . $was . ' ist angekommen und wird in die Akte geschrieben.</span></p>';
            elseif ($f['akte_stand'] === 'hand') {
                $passt = $d['p_stand'] === 'gefunden' ? Akte::zweifel($d) : '';
                $o .= '<div class="dk-pruefen" role="alert"><strong>' . self::ico('warnung') . 'Antwort angekommen, aber noch nicht in der Akte</strong><p>' . (Akte::antwortUnklar($f) ? '<strong>' . \PraxisherzMarke::FRAGE . '</strong> ' : '') . dk_h($f['akte_fehler']) . '</p>'
                    . (self::$r['eingang'] || self::$r['vidieren'] ? self::form('antwort-akte', $id, $fid . ($passt !== '' ? '<label class="dk-haken"><input type="checkbox" name="trotzdem" value="1" required> Der Patient stimmt – ich habe das Dokument geprüft</label>' : '')
                        . '<button class="button primary mit-icon"' . (Akte::antwortUnklar($f) ? ' data-frage="In T2med nachgesehen?"' : '') . '>' . self::ico('ordner') . (Akte::antwortUnklar($f) ? \PraxisherzMarke::NEIN : 'Antwort in die Akte') . '</button>')
                        . self::form('antwort-ohne', $id, $fid . '<button class="dk-link"' . (Akte::antwortUnklar($f) ? '' : ' data-frage="Wirklich nicht in die Akte?"') . '>' . (Akte::antwortUnklar($f) ? \PraxisherzMarke::JA : 'Nicht in die Akte') . '</button>', 'inline') : '') . '</div>';
            }
        }
        return $o;
    }

    /** Das Dokument im Antwortmodus: links die Seiten mit dem Textfeld, rechts Bausteine, Empfänger, Akte und „Zurückfaxen“. */
    public static function seite(array $d, \PraxisherzModul $k): string {
        $id = (int)$d['id'];
        $titel = Dokumente::titel($d);
        $o = '<section class="card dk-dok dk-antwort"><header class="dk-dokkopf"><div class="dk-dokname"><h2>Antwort auf: ' . dk_h($titel) . '</h2><p class="muted">Schreiben Sie direkt auf das ' . ($d['quelle'] === 'fax' ? 'Fax' : 'Dokument, es geht als Fax hinaus') . '. Das Original bleibt unverändert.</p></div>'
            . '<a class="button secondary mit-icon" href="' . dk_h(AntwortFeld::hier($d, '')) . '" data-dk-af-abbrechen>' . self::ico('schliessen') . 'Abbrechen</a></header>' . AntwortFeld::faxLeiste($d, $k);
        if (!Faxen::bereit()) return $o . '<p class="error">Die Telefonanlage ist nicht erreichbar. Zum Faxen muss das Modul Telefon installiert sein. ' . $k->ziel('modul', 'telefon', 'Telefon installieren') . '</p></section>';
        try { $plaetze = Antwort::plaetze($d); } catch (\Throwable) { $plaetze = []; }
        $alt = null;
        $f = Antwort::letzte($id);
        if ($f !== null && in_array($f['status'], ['fehler', 'abgebrochen'], true)) $alt = Antwort::inhalt($f);          // nach einem Fehler geht es mit dem Text weiter
        $praxis = trim((string)($k->praxis()['name'] ?? ''));
        $daten = Antwort::daten() + ['id' => $id, 'schluessel' => Faxen::neuerSchluessel(), 'senden' => self::u('/antwort/senden'), 'ki' => self::u('/antwort/ki'), 'ziel' => AntwortFeld::hier($d, ''), 'csrf' => self::$csrf,
            'fuss' => Antwort::fuss($praxis, $k->name() !== '' ? $k->name() : $k->benutzer()), 'kopf' => Antwort::kopfEigen($d, $praxis), 'seiten' => (object)$plaetze, 'alt' => $alt];
        $v = is_file($pdf = Dokumente::pfad($d)) ? substr(sha1(filemtime($pdf) . '|' . filesize($pdf) . '|150'), 0, 8) : '0';
        $n = (int)$d['seiten'];
        $o .= '<script type="application/json" id="dk-antwort-daten">' . json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script><div class="dk-innen"><div class="dk-seiten' . ($n <= 1 ? ' eine' : '') . '" data-dk-af-seiten>'
            . '<figure class="dk-seite" data-dk-af-eigene hidden><div class="dk-blatt dk-af-blatt" data-dk-af-seite="0"></div><figcaption><span>Eigene Seite vor dem Fax</span></figcaption></figure>';
        for ($s = 1; $s <= $n; $s++) $o .= '<figure class="dk-seite"><div class="dk-blatt" data-dk-af-seite="' . $s . '"><img src="' . dk_h(self::u('/seite/' . $id . '/' . $s . '.png', ['v' => $v])) . '" alt="Seite ' . $s . '"></div><figcaption><span>Seite ' . $s . '</span>'
            . '<button type="button" class="dk-link" data-dk-af-hierher="' . $s . '">Antwort hierher</button></figcaption></figure>';
        $chips = '';
        foreach (Textbausteine::liste() as $b) $chips .= '<button type="button" class="vg-chip" data-dk-af-text="' . dk_h($b['text']) . '" title="' . dk_h($b['text']) . '">' . dk_h($b['titel']) . '</button>';
        $o .= '</div><form class="dk-rechts dk-af-karte" data-dk-af-form novalidate>';
        // Kurz und zuerst: weiter unten läge die Wahl in niedrigen Fenstern hinter der haftenden Zeile zum Senden
        $o .= '<fieldset class="dk-af-wahl"><legend>Wohin schreiben</legend><div class="vg-chips"><label class="dk-chipwahl"><input type="radio" name="wo" value="fax" checked> Auf das Fax</label><label class="dk-chipwahl"><input type="radio" name="wo" value="eigen"> Eigene Seite davor</label></div>'
            . '<label class="dk-haken" data-dk-af-nur' . ($n > 1 ? '' : ' hidden') . '><input type="checkbox" name="nur" value="1"> <span data-dk-af-nurtext>Nur die beantwortete Seite senden</span></label></fieldset>';
        // Am Handy steht das Fax erst unter dem Textfeld: dort die Frage in Kürze darüber
        $o .= '<section class="dk-af-schreiben"><h3>' . self::ico('bearbeiten') . 'Antworten</h3>' . (trim((string)$d['zusammenfassung']) !== '' ? '<p class="dk-af-zus">' . nl2br(dk_h((string)$d['zusammenfassung'])) . '</p>' : '') . '<div data-dk-af-handfeld></div>'
            . '<p class="dk-klein" data-dk-af-hinweis>Das Feld liegt im größten leeren Bereich. Text tippen oder einen Baustein wählen.</p><div class="vg-chips" aria-label="Textbausteine">' . $chips . '</div>' . (($l = Textbausteine::link('Bausteine ändern', '', 'fax')) !== '' ? '<p class="dk-klein">' . $l . '</p>' : '') . self::ki($d, $k) . '</section>';
        $o .= self::akteWahl($d, $k, $alt);
        $e = Antwort::empfaenger($d);
        if ($alt !== null && $f !== null) $e = ['name' => (string)$f['name'], 'nummer' => (string)$f['nummer']];
        $haken = self::$r['eingang'] ? self::erledigtHaken($d, $alt === null || !empty($alt['erledigt']), self::vidierbar($d)) : '';
        $erledigt = str_contains($haken, ' checked');
        $heim = Faxen::heimZumDokument($d);
        $o .= '<section class="dk-af-ab"><h3>Zurückfaxen an</h3>' . self::empfaenger($e, 'Der Absender hat keine Nummer übermittelt. Bitte den Empfänger wählen.', $heim) . self::fuer($d, $heim)
            . $haken
            . '<p class="error" role="alert" data-dk-af-fehler hidden></p>'
            . '<button class="button primary mit-icon" data-dk-af-senden>' . self::ico('senden') . '<span data-dk-af-sendetext>' . ($erledigt ? 'Zurückfaxen und erledigt' : 'Zurückfaxen') . '</span></button></section>';
        return $o . '</form></div></section>';
    }

    /** Vorschläge der KI: vorbereitete als Blasen, sonst ein Knopf. Ohne KI nichts. */
    private static function ki(array $d, \PraxisherzModul $k): string {
        if (!Ki::zustand($k)['an'] || trim((string)$d['text']) === '') return '';
        $a = Ki::antwortStand($d);
        $chips = '';
        foreach ($a['stand'] === 'ok' ? $a['liste'] : [] as $v) $chips .= '<button type="button" class="vg-chip dk-ki-chip" data-dk-af-text="' . dk_h((string)$v['text']) . '" title="' . dk_h((string)$v['text']) . '">' . dk_h((string)$v['titel']) . '</button>';
        return '<div class="dk-af-ki" data-dk-af-ki><p class="dk-klein">Vorschläge der KI – bitte prüfen, „…“ ausfüllen:</p><div class="vg-chips" data-dk-af-kichips>' . $chips . '</div>'
            . '<button type="button" class="dk-link" data-dk-af-kiknopf data-neu="' . ($chips !== '' ? 'Andere Vorschläge' : 'Vorschläge der KI holen') . '">' . ($chips !== '' ? 'Andere Vorschläge' : 'Vorschläge der KI holen') . '</button><p class="dk-klein" role="status" data-dk-af-kistand></p></div>';
    }

    private static function akteWahl(array $d, \PraxisherzModul $k, ?array $alt): string {
        if (!Akte::an()) return '';
        $wahl = $alt !== null && isset(Antwort::AKTE[(string)($alt['akte'] ?? '')]) ? (string)$alt['akte'] : 'text';
        $o = '<fieldset class="dk-af-wahl" data-dk-af-akte><legend>Danach in die Akte</legend><div class="vg-chips">';
        foreach (Antwort::AKTE as $w => $text) $o .= '<label class="dk-chipwahl"><input type="radio" name="akte" value="' . $w . '"' . ($w === $wahl ? ' checked' : '') . '> ' . $text . '</label>';
        $o .= '</div>';
        $passt = $d['p_stand'] === 'gefunden' ? Akte::zweifel($d) : '';
        $grund = Akte::antwortHindernis($k, $d, true);
        if ($grund !== '') $o .= '<p class="dk-grund" data-dk-af-aktegrund>' . self::ico('info') . '<span>' . dk_h($grund) . '</span></p>';
        elseif ($passt !== '') $o .= '<p class="dk-klein">' . dk_h($passt) . '</p><label class="dk-haken"><input type="checkbox" name="trotzdem" value="1"' . (!empty($alt['trotzdem']) ? ' checked' : '') . '> Der Patient stimmt – ich habe das Dokument geprüft</label>';
        return $o . '<p class="dk-klein">Geschrieben wird erst, wenn das Fax angekommen ist.</p></fieldset>';
    }

    /** Einstellungen → Antworten auf Faxe: Die Textbausteine stehen in der Basis. */
    public static function einstFold(): string {
        $n = count(Textbausteine::liste());
        return '<details class="fold" id="antworten" data-symbol="bearbeiten"><summary><h2>Antworten auf Faxe</h2><span class="tag opt">' . $n . ($n === 1 ? ' Baustein' : ' Bausteine') . '</span></summary><div class="fold-body">'
            . '<p>Die Textbausteine und die E-Mail-Signatur stehen für alle Module an einer Stelle.</p><p><a class="button secondary mit-icon" href="' . dk_h(\PraxisherzModul::texteAdresse('', 'fax')) . '">' . self::ico('bearbeiten') . 'Textbausteine ändern</a></p></div></details>';
    }
}
