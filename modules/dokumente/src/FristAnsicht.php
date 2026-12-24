<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Oberfläche zu Anfragen mit Frist (Frist.php): Kasten am Dokument (Vorschlag bestätigen, Frist, „Beantwortet“) und die Marke in den Listen. */
final class FristAnsicht {
    private static function darf(array $d): bool { return (Ansicht::$r['eingang'] || Ansicht::$r['vidieren']) && !in_array($d['status'], ['neu', 'papierkorb'], true); }

    /** Marke in Listen: „Frist 12.01.“ (grau, gelb ab drei Praxistagen vorher, rot am Tag); mit Fragezeichen, solange niemand sie bestätigt hat. '' = keine. */
    public static function marke(array $d): string {
        $tag = Frist::gilt($d);
        if ($tag === '') return Frist::vorschlag($d) !== null ? '<span class="tag warn" title="Sieht nach einer Anfrage aus, aber ohne Frist">Frist?</span>' : '';
        $s = Frist::stufe($tag);
        $fest = (string)$d['frist'] !== '';
        return '<span class="tag ' . ($s !== '' ? $s : 'opt') . '" title="' . dk_h('Antwort bis ' . Dokumente::datumText($tag) . ', ' . Frist::rest($tag) . ($fest ? '' : ' – noch nicht bestätigt')) . '">Frist ' . dk_h(Frist::kurz($tag)) . ($fest ? '' : '?') . '</span>';
    }

    /** Schnellwahl und Datum: ein Klick auf „2 Wochen“ trägt die Frist ein. */
    private static function wahl(array $d, string $tag = ''): string {
        $o = '<div class="vg-chips" role="group" aria-label="Frist ab heute">';
        foreach (Frist::WOCHEN as $n => $text) $o .= '<button class="vg-chip" name="wochen" value="' . $n . '" formnovalidate title="Frist ' . Dokumente::datumText(Praxistage::plus(date('Y-m-d'), 7 * $n)) . '">' . $text . '</button>';
        return Ansicht::form('frist', (int)$d['id'], '<input type="hidden" name="art" value="wahl">' . $o . '</div><span class="dk-fristtag"><input type="date" name="tag" required aria-label="Frist am" value="' . dk_h($tag) . '"><button class="button secondary small" name="wochen" value="">Eintragen</button></span>', 'dk-fristwahl');
    }

    private static function knopf(string $aktion, array $d, string $innen): string { return Ansicht::form($aktion, (int)$d['id'], $innen, 'inline'); }

    /** Kasten über dem Dokument; '' = keine Anfrage. */
    public static function kasten(array $d): string {
        $darf = self::darf($d);
        $ohne = $darf ? self::knopf('frist-ohne', $d, '<button class="dk-link">Keine Frist</button>') : '';
        if ((string)$d['frist'] !== '') {
            $tag = (string)$d['frist'];
            if ((int)$d['beantwortet'] > 0) return '<p class="dk-hin dk-frist fertig">' . Ansicht::ico('haken') . '<span><strong>Beantwortet</strong> <small>am ' . dk_h(date('d.m.Y', (int)$d['beantwortet'])) . ' von ' . dk_h((string)$d['beantwortet_von']) . ', Frist war ' . Dokumente::datumText($tag) . '</small></span></p>';
            if ($d['status'] === 'papierkorb') return '';
            $s = Frist::stufe($tag);
            $f = Frist::antwortDa($d);
            // Antwort ist angekommen: gleich fragen; mit einem Klick ist auch das Dokument fertig, wenn sonst nichts offen ist
            $erledigen = Ansicht::$r['eingang'] && in_array($d['status'], ['offen', 'vidiert'], true) && !Dokumente::aufgabeOffen((int)$d['id']) && !Dokumente::dringendOffen($d) && !array_filter(Faxen::zumDokument((int)$d['id']), Faxen::akteOffen(...));
            $o = '<div class="dk-hin dk-frist ' . $s . '">' . Ansicht::ico($s === 'err' ? 'warnung' : 'uhr') . '<span><strong>Frist ' . Dokumente::datumText($tag) . '</strong> <small>' . dk_h(Frist::rest($tag)) . '</small>'
                . ($f ? '<br>Das Fax an ' . dk_h((string)$f['name'] !== '' ? (string)$f['name'] : Faxen::anzeige((string)$f['nummer'])) . ' ist angekommen. Ist die Anfrage damit beantwortet?' : '') . '</span>';
            if ($darf) {
                $o .= ($f && $erledigen ? self::knopf('frist-beantwortet', $d, '<input type="hidden" name="art" value="erledigt"><input type="hidden" name="erledigen" value="1"><button class="button primary small mit-icon">' . Ansicht::ico('haken') . 'Ja, beantwortet und erledigt</button>') : '')
                    . self::knopf('frist-beantwortet', $d, '<button class="button secondary small mit-icon" title="Beendet die Frist; das Dokument bleibt, wo es ist">' . Ansicht::ico('haken') . 'Beantwortet</button>')
                    . '<details class="dk-fristmehr"><summary>Ändern</summary><div>' . self::wahl($d, $tag) . self::knopf('frist-ohne', $d, '<button class="dk-link" data-frage="Frist streichen?">Keine Frist</button>') . '</div></details>';
            }
            return $o . '</div>';
        }
        $v = Frist::vorschlag($d);
        if ($v === null) return '';
        $wer = $d['art'] === Frist::ART ? '' : Frist::stelle($d);
        if ($v['tag'] === '') {
            return '<div class="dk-hin dk-frist frage">' . Ansicht::ico('uhr') . '<span><strong>Bis wann antworten?</strong> <small>' . dk_h($wer !== '' ? 'Sieht nach einer Anfrage aus (' . $wer . '). Eine Frist war nicht zu finden.' : 'Eine Frist war nicht zu finden.') . '</small></span>' . ($darf ? self::wahl($d) . $ohne : '') . '</div>';
        }
        return '<div class="dk-hin dk-frist frage ' . Frist::stufe($v['tag']) . '">' . Ansicht::ico('uhr') . '<span><strong>Anfrage' . ($wer !== '' ? ' (' . dk_h($wer) . ')' : '') . ', Antwort bis ' . Dokumente::datumText($v['tag']) . '?</strong> <small>' . dk_h(Frist::rest($v['tag'])) . '</small>'
            . ($v['stelle'] !== '' ? '<q>' . dk_h($v['stelle']) . '</q>' : '<small class="dk-fristpruef">So steht es nicht wörtlich im Text. Bitte im Dokument nachsehen.</small>') . '</span>'
            . ($darf ? self::knopf('frist', $d, '<input type="hidden" name="art" value="vorschlag"><input type="hidden" name="tag" value="' . dk_h($v['tag']) . '"><button class="button primary small mit-icon">' . Ansicht::ico('haken') . 'Frist ' . dk_h(Frist::kurz($v['tag'])) . ' stimmt</button>')
                . '<details class="dk-fristmehr"><summary>Andere Frist</summary><div>' . self::wahl($d) . '</div></details>' . $ohne : '') . '</div>';
    }
}
