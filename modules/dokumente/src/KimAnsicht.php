<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Oberfläche zu KIM-Nachrichten am Dokument: Text der Nachricht und was aus einer Antwort per KIM wurde (KimAustausch). Geschrieben wird im gemeinsamen Schreibfeld (AntwortFeld). */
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

    /** Was aus den Antworten wurde: unterwegs, gesendet (mit Text) oder gescheitert mit den nächsten Schritten. */
    public static function stand(array $d): string {
        if (!in_array($d['quelle'], ['kim', 'fax', 'email'], true)) return '';
        $o = '';
        $id = (int)$d['id'];
        foreach (KimAustausch::liste($id) as $a) {
            $mit = [...($d['quelle'] !== 'kim' && (int)$a['mit_dok'] ? [KimAustausch::dokName($d)] : []), ...array_column(KimAnhang::liste('antwort', (int)$a['id']), 'name')];
            $text = '<details class="dk-unter"><summary>' . self::ico('mail') . 'Ihre Antwort per KIM vom ' . dk_h(self::zeit((int)$a['zeit'])) . '</summary><div>' . nl2br(dk_h((string)$a['text'])) . ($mit ? '<p class="dk-klein">Anhang: ' . dk_h(implode(', ', $mit)) . '</p>' : '') . '</div></details>';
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
