<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was der automatische Anruf vor dem Termin auf den Seiten zeigt; '' = dort steht nichts. */
final class ErinnerungsanrufAnsicht extends Ansicht {
    /** So fragt das Team; steht am Knopf und in der Hilfe */
    public const FRAGE = 'Dürfen wir Sie vor einem Termin automatisch anrufen? Eine Computerstimme sagt Tag und Uhrzeit.';
    private const PROBE = ['bestaetigt' => 'Termin bestätigt', 'verlegen' => 'anderer Termin gewünscht', 'abgesagt' => 'Termin abgesagt', 'keine' => 'keine Anrufe mehr', 'offen' => 'nichts gewählt', 'nicht_da' => 'nicht abgehoben',
        'still' => 'kein Geburtsdatum eingegeben', 'falsch' => 'Geburtsdatum passte nicht', 'belegt' => 'das Telefon war nicht frei oder nicht angemeldet', 'fehler' => 'der Anruf ging nicht'];

    /** Einstellungen → Erinnerung und SMS, unter der Terminerinnerung */
    public static function fold(\PraxisherzModul $k): string {
        $an = Erinnerungsanruf::eingeschaltet(); $da = Anliegen::ordnerDa(); $erinnern = Erinnerung::an();
        $titel = '<h3>Automatischer Anruf ' . \PraxisherzModul::hilfe('Für Patienten, die weder SMS noch E-Mail bekommen können. Angerufen wird nur, wer zugestimmt hat. Eine Computerstimme fragt nach dem Geburtsdatum und sagt dann Tag und Uhrzeit. Erst wer sein Geburtsdatum richtig eintippt, hört etwas zum Termin.') . '</h3>';
        $haken = '<label class="check"><input type="checkbox" name="an" value="1"' . ($an ? ' checked' : '') . ($an || ($da && $erinnern) ? '' : ' disabled') . '> <strong>Anrufen, wenn SMS und E-Mail nicht gehen</strong></label>';
        if (!$an && (!$da || !$erinnern)) return '<div class="kal-erinnern kal-anrufen" id="anrufe">' . $titel . $haken . '<p class="muted">' . ($da ? 'Geht nur zusammen mit der Terminerinnerung. Bitte zuerst oben einschalten.' : 'Dafür braucht es das Modul Telefon (Einrichtung → Module).') . '</p></div>';
        $wahl = static function (string $name, int $von, int $bis, int $ist, string $titel): string {
            $o = '';
            for ($i = $von; $i <= $bis; $i++) $o .= '<option' . ($i === $ist ? ' selected' : '') . '>' . $i . '</option>';
            return '<select name="' . $name . '" aria-label="' . $titel . '">' . $o . '</select>';
        };
        $versuche = '';
        for ($i = 1; $i <= Erinnerungsanruf::VERSUCHE_MAX; $i++) $versuche .= self::chip('radio', 'versuche', (string)$i, $i === 1 ? '1-mal' : 'bis zu ' . $i . '-mal', $i === Erinnerungsanruf::versuche());
        $z = ErinnerungsanrufDienst::zustand();
        $stand = $an ? '<p class="kal-anruf-stand"><span class="tag ' . ['an' => 'ok', 'gelb' => 'warn', 'rot' => 'err', 'aus' => ''][$z['art']] . '">' . self::h($z['text']) . '</span></p>' : '';
        return '<div class="kal-erinnern kal-anrufen" id="anrufe">' . self::form('anrufe-speichern', [], $titel . $haken . $stand . '<div class="kal-erinnern-mehr">'
            . '<fieldset><legend>Wann?</legend><div class="kal-erinnern-wann"><span>am letzten Praxistag vor dem Termin</span><label>von ' . $wahl('von', Erinnerungsanruf::UHR[0], Erinnerungsanruf::UHR[1] - 1, Erinnerungsanruf::von(), 'von Uhr') . '</label><label>bis '
            . $wahl('bis', Erinnerungsanruf::UHR[0] + 1, Erinnerungsanruf::UHR[1], Erinnerungsanruf::bis(), 'bis Uhr') . ' Uhr</label></div></fieldset>'
            . '<fieldset><legend>Wie oft, wenn niemand abhebt?</legend><div class="vg-chips">' . $versuche . '</div></fieldset>'
            . '<label class="kal-satzfeld">Höchstens <input type="number" name="je_tag" min="1" max="' . Erinnerungsanruf::JE_TAG_MAX . '" value="' . Erinnerungsanruf::jeTag() . '" required> Anrufe am Tag <small class="muted">Anrufe kosten wie jedes Gespräch</small></label>'
            . '<blockquote class="kal-wortlaut">„Guten Tag, hier ist ' . self::h((string)($k->praxis()['name'] ?? '') ?: 'Ihre Praxis') . '. Dies ist ein automatischer Anruf.“<br>Der Patient tippt sein Geburtsdatum ein und hört Tag und Uhrzeit. Dann wählt er:<ul class="kal-tasten"><li><kbd>1</kbd> ich komme</li><li><kbd>2</kbd> anderer Termin, Ihr Team ruft zurück</li><li><kbd>3</kbd> absagen</li><li><kbd>9</kbd> keine Anrufe mehr</li></ul>'
            . '<small class="muted">Der Name wird nie gesagt. Geht ein Anrufbeantworter an, legt der Computer auf, ohne etwas zum Termin zu sagen. Wen er nicht erreicht, steht in der Tagesliste unter „Bitte klären“.</small></blockquote></div>'
            . '<button class="primary">Speichern</button>', 'kal-einst') . self::probe() . '</div>';
    }

    /** Probeanruf an ein eigenes Telefon, auch solange die Anrufe aus sind */
    private static function probe(): string {
        $t = ErinnerungsanrufDienst::telefone(); $offen = Erinnerungsanruf::probe(); $letzte = Erinnerungsanruf::letzteProbe();
        $o = '';
        foreach ($t as $x) $o .= '<option value="' . self::h($x['nummer']) . '">' . self::h($x['nummer'] . ($x['name'] !== '' ? ' ' . $x['name'] : '')) . '</option>';
        $g = Erinnerungsanruf::PROBE['geburt'];
        return '<div class="kal-probeanruf"><h4>Zuerst selbst anhören</h4><p>Praxisherz ruft eines Ihrer Telefone an, mit einem erfundenen Termin. Geburtsdatum zum Eintippen: <strong>' . substr($g, 0, 2) . ' ' . substr($g, 2, 2) . ' ' . substr($g, 4) . '</strong></p>'
            . ($offen !== '' ? '<p class="muted" role="status">Das Telefon ' . self::h($offen) . ' wird gleich angerufen. Beim ersten Mal entstehen vorher noch die Ansagen.</p>'
                : ($o === '' ? '<p class="muted">Das Telefon hat noch keine Geräte gemeldet. Das dauert nach dem Einrichten etwa eine Minute.</p>'
                    : self::form('anrufe-probe', [], '<label>Telefon <select name="nummer">' . $o . '</select></label><button class="secondary mit-icon">' . self::ico('telefon') . 'Probe anrufen</button>', 'kal-probezeile')))
            . ($letzte ? '<p class="muted">Letzte Probe ' . (Zeit::tagVon($letzte['zeit']) === Zeit::heute() ? 'heute' : 'am ' . Zeit::kurz(Zeit::tagVon($letzte['zeit']))) . ' ' . Zeit::uhrVon($letzte['zeit']) . ' Uhr: ' . (self::PROBE[$letzte['ausgang']] ?? 'der Anruf ging nicht') . '.</p>' : '') . '</div>';
    }

    /** Zeile am Termin in der Tagesliste; '' = der Anruf hat hier nichts zu sagen, dann spricht die Erinnerung */
    public static function zeile(\PraxisherzModul $k, array $t): string {
        $l = Erinnerungsanruf::lage($k, $t);
        $am = static fn(): string => Zeit::tagVon($l['am']) === Zeit::heute() ? 'heute' : 'am ' . Zeit::kurz(Zeit::tagVon($l['am']));
        return match ($l['art']) {
            'laeuft' => '<small class="muted">wird gerade angerufen</small>',
            'fertig' => '<small class="' . ($l['ausgang'] === 'bestaetigt' ? 'kal-bestaetigt' : 'muted') . '" title="automatischer Anruf ' . $am() . ' um ' . Zeit::uhrVon($l['am']) . ' Uhr">' . ($l['ausgang'] === 'bestaetigt' ? self::ico('haken') : '') . Erinnerungsanruf::FERTIG[$l['ausgang']] . '</small>',
            'erfolglos' => '<small class="muted" title="automatischer Anruf ' . $am() . ' um ' . Zeit::uhrVon($l['am']) . ' Uhr">' . ($l['zahl'] > 1 ? $l['zahl'] . '-mal angerufen, ' : 'angerufen, ') . (Erinnerungsanruf::NOCHMAL[$l['ausgang']] ?? 'nicht erreicht') . ($l['kommt'] ? ', wird noch einmal angerufen' : '') . '</small>',
            'geplant' => '<small class="muted">wird ' . $am() . ' ab ' . (int)substr(Zeit::uhrVon($l['am']), 0, 2) . ' Uhr angerufen</small>',
            'frage' => '<small class="muted">keine Erinnerung: weder SMS noch E-Mail möglich. Darf automatisch angerufen werden?</small>',
            'nein' => '<small class="muted">möchte keine automatischen Anrufe</small>',
            default => '',
        };
    }

    /** Einträge im Menü „…“ am Termin: Zustimmung merken oder zurücknehmen */
    public static function menue(\PraxisherzModul $k, array $t): string {
        if (!Erinnerungsanruf::an() || !in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) return '';
        $art = Erinnerungsanruf::lage($k, $t)['art'];
        $knopf = static fn(int $ja, string $text, string $titel): string => self::form('anrufe-ja', ['id' => $t['id'], 'von_tag' => $t['tag'], 'ja' => $ja], '<button class="kal-eintrag" title="' . self::h($titel) . '">' . $text . '</button>');
        if (in_array($art, ['frage', 'nein'], true)) return $knopf(1, 'Darf automatisch angerufen werden', self::FRAGE);
        return Erinnerungsanruf::zugestimmt($k, $t['patient']) === true ? $knopf(0, 'Keine automatischen Anrufe mehr', 'Gilt für alle Termine dieses Patienten') : '';
    }

    /** Beim Vergeben: Haken, erst mit einem passenden Patienten zu sehen (erinnerung.js) */
    public static function haken(array $art): string {
        return Erinnerungsanruf::an() && Erinnerungsanruf::passt($art) ? '<div class="kal-darf" data-kal-anruf data-kal-p hidden><label class="check" hidden title="' . self::h(self::FRAGE) . '"><input type="checkbox" name="anrufen_ja" value="1" form="kal-form" disabled><span>Darf automatisch angerufen werden (bitte fragen)<small class="muted kal-klein">Eine Computerstimme sagt vor dem Termin Tag und Uhrzeit.</small></span></label><p class="muted" hidden>Wird vor dem Termin automatisch angerufen.</p></div>' : '';
    }
}
