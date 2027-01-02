<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Oberfläche zu KIM-Nachrichten am Dokument: Text der Nachricht, „Per KIM antworten“ und was aus der Antwort wurde (KimAustausch). */
final class KimAnsicht extends Ansicht {
    public const MELDUNGEN = ['kim-antwort' => 'Die Antwort geht gleich per KIM hinaus. Das Ergebnis steht hier am Dokument.', 'kim-antwort-zurueck' => 'Die Antwort wurde nicht gesendet.',
        'kim-antwort-nochmal' => 'Die Antwort wird noch einmal gesendet.', 'kim-antwort-weg' => 'Die Meldung ist weg.'];
    private const OFFEN_BIS = 600;            // so lange Texte stehen ohne Klick da
    private const OFFEN_ZEILEN = 8;

    /** Text der Nachricht, mit der das Dokument kam: kurz = gleich zu sehen, lang = zugeklappt. */
    public static function text(array $d, string $text): string {
        $kurz = mb_strlen($text) <= self::OFFEN_BIS && substr_count($text, "\n") < self::OFFEN_ZEILEN;
        $q = KimAustausch::zumDokument($d);
        $von = $q ? KimAustausch::absender((string)$q['von'], (string)$q['name']) : '';
        return '<details class="dk-unter dk-nachricht"' . ($kurz ? ' open' : '') . '><summary>' . self::ico('mail') . ($q ? 'Nachricht von ' . dk_h($von !== '' ? $von : (string)$q['von']) : 'Text der Nachricht') . '</summary><div>' . nl2br(dk_h($text)) . '</div></details>';
    }

    /** Wer antworten darf: wie beim Fax das Recht „fax“; was beim Arzt liegt, beantwortet nur, wer es dort ansehen darf. */
    public static function antwortErlaubt(array $d): bool {
        return self::$r['fax'] && (self::$r['eingang'] || self::$r['vidieren']) && ($d['status'] !== 'arzt' || self::vidierbar($d)) && KimAustausch::antwortbar($d) !== null;
    }

    /** „Antworten“ in der Knopfzeile ('' = nicht möglich oder schon eine unterwegs). */
    public static function knopf(array $d, \PraxisherzModul $k): string {
        if (!self::antwortErlaubt($d)) return '';
        foreach (KimAustausch::liste((int)$d['id']) as $a) if (in_array($a['stand'], ['wartet', 'sendet'], true)) return '';
        $q = (array)KimAustausch::antwortbar($d);
        $fax = $d['quelle'] === 'fax';
        $wege = $fax ? KimAustausch::faxKim($d) : [];
        $optionen = '';
        if (count($wege) > 1) foreach ($wege as $w) $optionen .= '<option value="' . dk_h($w['kim']) . '">' . dk_h($w['name'] . ' (' . $w['kim'] . ')') . '</option>';
        $von = KimAustausch::absender((string)$q['von'], (string)$q['name']);
        if (Post::kimSendefach() === null) $innen = '<p class="dk-klein">Senden per KIM ist noch nicht eingerichtet: Es fehlen der SMTP-Port des KIM-Clientmoduls und der Mailserver des Anbieters. <a class="ziel" href="' . dk_h(Post::basisLink('kim', (string)$q['postfach'])) . '">Einrichtung → Verbindungen → KIM</a></p>';
        else {
            $signatur = trim($k->signatur());
            $innen = self::form('kim-antwort', (int)$d['id'], '<input type="hidden" name="schluessel" value="' . bin2hex(random_bytes(16)) . '">'
                . ($optionen !== '' ? '<label class="dk-feld"><span>An</span><select name="an">' . $optionen . '</select></label>' : '<input type="hidden" name="an" value="' . dk_h((string)$q['von']) . '">'
                    . '<p class="dk-klein">an <strong>' . dk_h($von !== '' ? $von : (string)$q['von']) . '</strong>' . ($von !== '' ? '<br>' . dk_h((string)$q['von']) : '') . '</p>')
                . '<textarea name="text" rows="7" maxlength="' . (KimAustausch::TEXT_MAX - 1000) . '" required aria-label="Text der Antwort"></textarea>'
                . ($signatur !== '' ? '<div class="dk-klein">' . nl2br(dk_h($signatur)) . '</div>' : '')
                . ($fax ? '<p class="dk-klein">' . (KimAustausch::faxGehtMit($d) ? 'Das Fax geht als PDF mit.' : 'Das Fax ist für KIM zu groß. Es geht nur der Text hinaus.') . (Akte::an() ? ' In die Akte wird die Antwort nicht geschrieben.' : '') . '</p>' : '')
                . '<button class="button primary mit-icon">' . self::ico('senden') . 'Per KIM senden</button>', '', 'data-nicht-merken');
        }
        return '<details class="dk-akt dk-kimfeld"><summary class="dk-aktknopf" title="Dem Absender per KIM antworten">' . self::ico('bearbeiten') . '<span class="dk-aktwort">' . ($fax ? 'Per KIM antworten' : 'Antworten') . '</span></summary><div class="dk-aktfeld"><h3>Per KIM antworten</h3>' . $innen . '</div></details>';
    }

    /** Was aus den Antworten wurde: unterwegs, gesendet (mit Text) oder gescheitert mit den nächsten Schritten. */
    public static function stand(array $d): string {
        if (!in_array($d['quelle'], ['kim', 'fax'], true)) return '';
        $o = '';
        $id = (int)$d['id'];
        foreach (KimAustausch::liste($id) as $a) {
            $text = '<details class="dk-unter"><summary>' . self::ico('mail') . 'Ihre Antwort per KIM vom ' . dk_h(self::zeit((int)$a['zeit'])) . '</summary><div>' . nl2br(dk_h((string)$a['text'])) . '</div></details>';
            if (in_array($a['stand'], ['wartet', 'sendet'], true)) $o .= '<p class="dk-faxweg">' . self::ico('senden') . '<span>Ihre Antwort per KIM wird gesendet.</span></p>';
            elseif (in_array($a['stand'], ['fehler', 'zurueck', 'ungeklaert'], true)) {
                $nr = '<input type="hidden" name="nr" value="' . (int)$a['id'] . '">';
                $unklar = $a['stand'] === 'ungeklaert';
                $o .= '<div class="dk-faxfehler" role="alert"><strong>' . self::ico('warnung') . ['fehler' => 'Antwort per KIM nicht gesendet', 'zurueck' => 'Antwort per KIM nicht zugestellt', 'ungeklaert' => 'Antwort per KIM: Ausgang ungeklärt'][$a['stand']] . '</strong><p>' . dk_h((string)$a['grund']) . '</p>'
                    . (self::antwortErlaubt($d) ? '<div class="dk-faxschritte">' . self::form('kim-antwort-nochmal', $id, $nr . '<button class="button secondary mit-icon"' . ($unklar ? ' data-frage="Beim Empfänger nachgefragt? Sonst kommt die Antwort vielleicht doppelt an."' : '') . '>' . self::ico('aktualisieren') . 'Noch einmal senden</button>', 'inline')
                        . self::form('kim-antwort-weg', $id, $nr . '<button class="dk-link">' . ($unklar ? 'Ist angekommen' : 'Meldung schließen') . '</button>', 'inline') . '</div>' : '') . $text . '</div>';
            } else $o .= $text;
        }
        return $o;
    }
}
