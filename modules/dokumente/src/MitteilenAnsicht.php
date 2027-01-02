<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Oberfläche zu „Befund mitteilen“ (Mitteilen.php): Feld in der Knopfzeile, Stand am Dokument und die Knöpfe beim Vidieren. */
final class MitteilenAnsicht {
    private const SYMBOL = ['unauffaellig' => 'haken', 'termin' => 'kalender', 'anrufen' => 'telefon', 'bereit' => 'tablette'];

    private static function darf(): bool { return Ansicht::$r['eingang'] || Ansicht::$r['vidieren']; }

    /** Adresse für die Anzeige: Handynummer lesbar, E-Mail wie sie ist. */
    private static function an(string $weg, string $an): string { return $weg === 'sms' ? Mitteilen::nummer($an) : $an; }

    /** Die vier Nachrichten eines Wegs: jeder Knopf zeigt seinen Text und verschickt mit einem Klick. */
    private static function nachrichten(array $d, \PraxisherzModul $k, string $weg, array $l): string {
        $o = '<input type="hidden" name="art" value="' . $weg . '"><input type="hidden" name="gesehen" value="' . dk_h(Akte::patientMarke($d)) . '"><input type="hidden" name="gezeigt" value="' . implode(',', Mitteilen::gezeigt($d, $l)) . '">';
        $frage = static fn(string $id): string => match (true) { Mitteilen::heikel($d, $id) => 'Dringend markiert. Trotzdem?', Mitteilen::schon($d, $id) => 'Schon geschickt. Noch einmal?', default => $l['frage'] };
        foreach (Mitteilen::TEXTE as $id => $titel) $o .= '<button class="dk-mt" name="text" value="' . $id . '"' . ($frage($id) !== '' ? ' data-frage="' . dk_h($frage($id)) . '"' : '') . '>' . Ansicht::ico(self::SYMBOL[$id])
            . '<span><strong>' . dk_h($titel) . '</strong><small>' . dk_h(Mitteilen::text($k, $id)) . '</small></span>' . Ansicht::ico('senden') . '</button>';
        return Ansicht::form('mitteilen', (int)$d['id'], $o, 'dk-mtform');
    }

    /** Inhalt des Aufklappfelds „Befund mitteilen“; null = gibt es an diesem Dokument nicht. */
    public static function feld(array $d, \PraxisherzModul $k): ?string {
        if (!self::darf() || !Mitteilen::passt($d)) return null;
        if (($grund = Mitteilen::sperre($d, Ansicht::$r['vidieren'])) !== '') return '<p class="dk-klein">' . dk_h($grund) . '</p>';
        $l = Mitteilen::lage($k, $d);
        if (!$l['sicher']) return '<p class="dk-klein">Der Patient ist nicht sicher zugeordnet oder steht so nicht im Verzeichnis. Bitte zuerst oben prüfen.</p>';
        $o = '';
        if ($l['weg'] !== '') {
            $o .= '<p class="dk-mtkopf">Ein Klick schickt die ' . Mitteilen::WEGE[$l['weg']] . ' an <strong>' . dk_h(self::an($l['weg'], $l[$l['weg']]['an'])) . '</strong></p>' . self::nachrichten($d, $k, $l['weg'], $l[$l['weg']]);
            if ($l['weg'] === 'sms' && $l['mail']['an'] !== '') $o .= '<details class="dk-unter"><summary>' . Ansicht::ico('mail') . 'Stattdessen per E-Mail an ' . dk_h($l['mail']['an']) . '</summary><div>' . self::nachrichten($d, $k, 'mail', $l['mail']) . '</div></details>';
            $o .= '<p class="dk-klein">Werte, Diagnosen und Name stehen nie darin.' . ($k->darfTexte() ? ' <a href="' . dk_h(\PraxisherzModul::texteAdresse('befund_unauffaellig')) . '">Texte ändern</a>' : '') . '</p>';
        } else {
            $gruende = array_unique(array_filter([$l['sms']['grund'], $l['mail']['grund']]));
            $o .= '<p class="dk-mtkopf"><strong>Verschicken geht hier nicht.</strong> ' . dk_h(implode(' ', $gruende)) . '</p>';
            if ($l['bogen']) $o .= Ansicht::form('mitteilen-bogen', (int)$d['id'], '<input type="hidden" name="gesehen" value="' . dk_h(Akte::patientMarke($d)) . '"><button class="button secondary mit-icon">' . Ansicht::ico('checkliste') . 'Fragebogen zur Einwilligung schicken</button>');
        }
        $art = $l['weg'] === '' ? 'primary' : 'secondary';
        // Ohne Modul Telefon (oder ohne Recht, das Telefonat zu vermerken) wählt das Gerät selbst
        if ($l['telefon'] === '') { if ($l['weg'] === '') $o .= '<p class="dk-klein">Im Verzeichnis steht auch keine Telefonnummer.</p>'; }
        elseif (!Ansicht::$r['eingang'] || !isset($k->menue()['apps']['/telefon/'])) $o .= '<a class="button ' . $art . ' mit-icon" href="tel:' . dk_h($l['telefon']) . '">' . Ansicht::ico('anruf') . 'Patient anrufen: ' . dk_h(Mitteilen::nummer($l['telefon'])) . '</a>';
        else $o .= Ansicht::form('telefonat', (int)$d['id'], '<input type="hidden" name="an" value="' . dk_h(mb_substr(trim($d['p_vorname'] . ' ' . $d['p_nachname']), 0, 80)) . '"><button type="button" class="button ' . $art . ' mit-icon" data-dk-anrufen="' . dk_h($l['telefon']) . '" title="Ihr Telefon wählt sofort: '
            . dk_h(Mitteilen::nummer($l['telefon'])) . '">' . Ansicht::ico('anruf') . 'Patient anrufen</button>');
        return $o;
    }

    /** Stand am Dokument: „Mitgeteilt am 24.12. 10:12 per SMS: Bitte Termin vereinbaren“; nicht Verschicktes rot mit dem nächsten Schritt. */
    public static function stand(array $d, \PraxisherzModul $k): string {
        try { Mitteilen::abgleichen($k, (int)$d['id']); } catch (\Throwable) { /* der Stand kommt mit dem Dienst */ }
        $o = '';
        $neuer = false;
        foreach (Mitteilen::liste($d) as $m) {
            $wer = '<small>' . dk_h((string)$m['wer_name']) . '</small>';
            $wann = dk_h(Ansicht::zeit((int)$m['zeit']));
            if ($m['weg'] === 'bogen') { $o .= '<p class="dk-hin dk-mitgeteilt">' . Ansicht::ico('checkliste') . '<span>Fragebogen zur Einwilligung geschickt ' . $wann . ' ' . $wer . '</span></p>'; continue; }
            $was = Mitteilen::WEGE[$m['weg']] . ': <strong>' . dk_h(Mitteilen::TEXTE[$m['text']] ?? '') . '</strong>';
            $fremd = $m['fremd'] ? ' <small>Danach wurde der Patient geändert.</small>' : '';
            if ($m['stand'] === 'fehler' && !$neuer) $o .= '<div class="dk-hin dk-unklar" role="alert">' . Ansicht::ico('warnung') . '<span><strong>Der Patient hat die Nachricht nicht bekommen</strong> ' . $wann . ' per ' . $was . ($m['meldung'] !== '' ? ' <small>' . dk_h((string)$m['meldung']) . '</small>' : '') . $fremd . '</span>'
                . (self::darf() ? Ansicht::form('mitteilen-geklaert', (int)$d['id'], '<button class="button secondary small mit-icon">' . Ansicht::ico('haken') . 'Anders erreicht</button>', 'inline') : '') . '</div>';
            elseif (!in_array($m['stand'], ['fehler', 'geklaert'], true)) {
                $o .= '<p class="dk-hin dk-mitgeteilt">' . Ansicht::ico($m['weg'] === 'sms' ? 'sms' : 'mail') . '<span>' . ($m['stand'] === 'wartet' ? 'Nachricht unterwegs,' : 'Mitgeteilt') . ' ' . $wann . ' per ' . $was . ($m['stand'] === 'unklar' ? ' <small>Ob sie ankam, ist nicht bekannt.</small>' : '') . ' ' . $wer . $fremd . '</span></p>';
                $neuer = true;
            }
        }
        return $o;
    }

    /** Knopf beim Vidieren, der dem Patienten schreibt; ohne offenen Weg wird daraus eine Aufgabe – und das steht auf dem Knopf. '' = passt nicht zu diesem Dokument. */
    public static function vidierKnopf(array $d, array $b, string $attr, ?bool &$aufgabe = null): string {
        $aufgabe = false;
        $text = Vidierknoepfe::nachricht($b['art']);
        if (!Mitteilen::passt($d) || Mitteilen::heikel($d, $text) || Mitteilen::schon($d, $text)) return '';
        $k = dk_modul();
        $m = Mitteilen::beimVidieren($k, $d, $b['art']);
        $aufgabe = $m === null;
        if ($aufgabe && !Mitteilen::lage($k, $d)['sicher']) return '';                        // erst den Patienten prüfen; „Patient anrufen“ steht ohnehin da
        [$symbol, $wort, $klein, $tipp] = $m !== null
            ? [$m['weg'], $b['text'], Mitteilen::WEGE[$m['weg']] . ': „' . Mitteilen::text($k, $text) . '“', 'Gesehen, und diese Nachricht geht sofort an den Patienten']
            : ['checkliste', 'Patient anrufen: ' . Mitteilen::TEXTE[$text], '', 'Gesehen, als Aufgabe an die Anmeldung. Keine Nachricht: ' . Mitteilen::hindernis($k, $d)];
        return '<button class="button secondary mit-icon' . ($aufgabe ? ' dk-mtauf' : ' dk-mtknopf') . '" name="knopf" value="' . dk_h($b['id'] . '|' . ($m['weg'] ?? '') . '|' . Mitteilen::marke($d)) . '"' . $attr . ' title="' . dk_h($tipp) . '">' . Ansicht::ico($symbol) . '<span>' . dk_h($wort) . '' . ($klein !== '' ? '<small>' . dk_h($klein) . '</small>' : '') . '</span></button>';
    }
}
