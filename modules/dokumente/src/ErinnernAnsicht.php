<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Oberfläche zu „Patient erinnern“ (Erinnern.php): Aufklappfeld an „Zu tun“ und im Menü „Mehr“, dazu die vorgemerkten Kontrollen mit „Rückgängig“. */
final class ErinnernAnsicht {
    /** Darf die Person hier vormerken, und gibt es den Recall? Sonst erscheint nichts. */
    public static function an(array $d): bool {
        return (Ansicht::$r['eingang'] || Ansicht::$r['vidieren']) && !in_array($d['status'], ['neu', 'papierkorb'], true) && Erinnern::anlaesse(dk_modul()) !== [];
    }

    /** Neben einem Punkt aus „Zu tun“: „Patient erinnern: 6 Monate“; ohne Zeitangabe nur bei Kontrollen und Ähnlichem. '' = passt nicht. */
    public static function punkt(array $d, string $punkt): string {
        if (!self::an($d)) return '';
        foreach (Erinnern::liste($d) as $e) if ($e['punkt'] === $punkt && !$e['fremd']) return '<span class="tag ok">Erinnerung ' . Dokumente::datumText((string)$e['termin']) . '</span>';
        if (Erinnern::vertretung(Erinnern::patient($d))) return '';            // im Menü „Mehr“ steht, warum
        $v = Erinnern::vorschlag($d, $punkt);
        if (!$v && !preg_match('/kontroll|wiedervorstell|nachsorg|verlaufs|auffrisch|impf|vorsorge/iu', $punkt)) return '';
        return '<details class="dk-erinnern"><summary>' . Ansicht::ico('glocke') . 'Patient erinnern' . ($v ? ': ' . dk_h($v['text']) : '') . '</summary>' . self::formular($d, $v, $punkt) . '</details>';
    }

    /** Inhalt der Zeile „Patient erinnern“ im Menü „Mehr“: ohne Punkt; steht im Brief eine Kontrolle mit Zeitangabe, ist sie vorbelegt. */
    public static function menue(array $d): string { return self::formular($d, Erinnern::vorschlag($d), ''); }

    private static function formular(array $d, ?array $v, string $punkt): string {
        $e = Erinnern::patient($d);
        if (!$e) return '<div class="dk-erform"><p class="dk-klein">' . ($d['p_nummer'] === '' || $d['p_geb'] === '' ? 'Dafür braucht das Dokument einen Patienten mit Patientennummer und Geburtsdatum.' : 'Der Patient ist noch nicht sicher zugeordnet oder steht so nicht im Verzeichnis. Bitte zuerst oben prüfen.') . '</p></div>';
        if (Erinnern::vertretung($e)) return '<div class="dk-erform"><p class="dk-klein">' . Erinnern::NUR_VERTRETUNG . '</p></div>';
        $heute = date('Y-m-d');
        $ab = Erinnern::ab($d, $heute);
        $o = '';
        if ($v) {
            $o .= $v['stelle'] !== '' ? '<p class="dk-ersatz"><small>So steht es im Brief:</small><q>' . dk_h($v['stelle']) . '</q></p>'
                : '<p class="dk-klein"><span class="tag warn">Bitte prüfen</span> „' . dk_h($v['text']) . '“ steht so nicht im erkannten Text des Briefs. Bitte im Dokument nachsehen.</p>';
            if ($v['vorbei'] !== '') $o .= '<p class="dk-klein"><span class="tag warn">Schon vorbei</span> Vom Briefdatum an gerechnet wäre es der ' . Dokumente::datumText($v['vorbei']) . ' gewesen.</p>';
        }
        $wahl = '';
        foreach (Erinnern::anlaesse(dk_modul()) as $a) $wahl .= '<option value="' . $a['id'] . '" data-vorlauf="' . $a['vorlauf'] . '">' . dk_h($a['name'] . ($a['wann'] !== '' ? ' (' . $a['wann'] . ')' : '')) . '</option>';
        $chips = '';
        $alle = Erinnern::ABSTAENDE;
        if ($v && !preg_match('/^\d{4}-/', $v['abstand']) && !isset($alle[$v['abstand']])) $alle = [$v['abstand'] => $v['text']] + $alle;
        foreach ($alle as $a => $name) {
            $tag = Erinnern::plus($ab, $a);
            if ($tag < $heute) continue;
            $an = $v !== null && $v['termin'] === $tag;
            $chips .= '<button type="button" class="vg-chip' . ($an ? ' on' : '') . '" data-dk-abstand="' . $tag . '" aria-pressed="' . ($an ? 'true' : 'false') . '">' . dk_h($name) . '</button>';
        }
        $stand = (string)($e['einw_erinnerung'] ?? '');
        $o .= '<p class="dk-klein">Für <strong>' . dk_h(trim($e['vorname'] . ' ' . $e['nachname'])) . '</strong>, geb. ' . Dokumente::datumText((string)$e['geburt']) . '</p>'
            . '<label class="dk-feld"><span>Anlass</span><select name="anlass">' . $wahl . '</select></label>'
            . '<div class="dk-feld"><label for="dk-er-' . ($k = (int)$d['id'] . '-' . substr(hash('sha256', $punkt), 0, 8)) . '"><span>Kontrolle am</span></label><div class="vg-chips" role="group" aria-label="Abstand' . ($ab !== $heute ? ' ab Briefdatum' : '') . '">' . $chips . '</div>'
            . '<input id="dk-er-' . $k . '" type="date" name="termin" required min="' . $heute . '" value="' . dk_h($v['termin'] ?? '') . '">' . ($ab !== $heute ? '<small class="dk-klein">Gerechnet ab Briefdatum ' . Dokumente::datumText($ab) . '.</small>' : '') . '</div>'
            . '<p class="dk-klein" data-dk-erab hidden></p>'
            . '<p class="dk-klein">' . match ($stand) {
                'ja' => 'Einwilligung in Erinnerungen liegt vor.',
                'nein' => '<span class="tag err">Keine Erinnerungen</span> Der Patient möchte keine. Vormerken geht, verschickt wird nichts.',
                default => '<span class="tag warn">Einwilligung fehlt</span> Ohne Ja zu Erinnerungen (an der Patientenkarte) wird nichts verschickt.',
            } . '</p><button class="button primary">Vormerken</button>';
        return '<div class="dk-erform">' . Ansicht::form('erinnern', (int)$d['id'], '<input type="hidden" name="punkt" value="' . dk_h($punkt) . '"><input type="hidden" name="gesehen" value="' . dk_h(Akte::patientMarke($d)) . '">' . $o, '', 'data-dk-erinnern') . '</div>';
    }

    /** Vorgemerkte Kontrollen des Dokuments, je mit „Rückgängig“. */
    public static function liste(array $d): string {
        $o = '';
        $darf = (Ansicht::$r['eingang'] || Ansicht::$r['vidieren']) && $d['status'] !== 'papierkorb';
        foreach (Erinnern::liste($d) as $e) {
            $o .= '<li' . ($e['fremd'] ? ' class="err"' : '') . '>' . Ansicht::ico('glocke') . '<span><strong>' . dk_h((string)$e['anlass']) . ' am ' . Dokumente::datumText((string)$e['termin']) . '</strong><small>' . ($e['fremd'] ? 'Danach wurde der Patient geändert. Bitte zurücknehmen und neu vormerken.'
                : 'Im Recall vorgemerkt · ' . dk_h((string)$e['wer']) . ', ' . dk_h(Ansicht::zeit((int)$e['zeit']))) . '</small></span>'
                . ($darf ? Ansicht::form('erinnern-weg', (int)$d['id'], '<input type="hidden" name="kennung" value="' . dk_h((string)$e['kennung']) . '"><button class="button secondary mit-icon">' . Ansicht::ico('rueckgaengig') . 'Rückgängig</button>', 'inline') : '') . '</li>';
        }
        return $o === '' ? '' : '<ul class="dk-erliste" aria-label="Vorgemerkte Erinnerungen">' . $o . '</ul>';
    }
}
