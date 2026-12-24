<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Fertige Antworten und Rückrufe am Anliegen (Wünsche des Nutzers 24.12.2026): Hauptknopf „SMS: Rezept ist fertig“ mit lesbarem Text, darunter ruhig „Nicht erreicht“,
 * „Karte fehlt“, „Termin mitteilen“; dazu „Meine Rückrufe“ der Ärztinnen und Ärzte. Was hinausgeht, steht immer da, bevor man klickt.
 */
final class FertigAnsicht extends Ansicht {
    /** Stelle für Tag und Uhrzeit im Text von „Termin mitteilen“, solange nichts gewählt ist (app.js setzt sie ein). */
    public const TERMIN_OFFEN = '[Tag und Uhrzeit]';

    /** Hauptknopf, Stift, „Erledigt ohne SMS“ und der Haken für die Akte in einem Formular: der Haken gilt für beide Knöpfe. */
    public static function sofortKnoepfe(array $s, \Closure $formular, bool $akteGeht, bool $kraeftig, bool $feldAuf): string {
        return $formular('vorgang-erledigt', '<button class="' . ($kraeftig ? 'primary' : 'secondary') . ' mit-icon" type="submit" name="aktion" value="vorgang-sofort" data-wartet="Wird geschickt …">' . self::sym('sms') . tf_h($s['titel']) . '</button>'
            . '<button type="button" class="ib" data-tf-auf="tf-schreiben" aria-controls="tf-schreiben" aria-expanded="' . ($feldAuf ? 'true' : 'false') . '" title="Text vor dem Senden ändern" aria-label="Text vor dem Senden ändern">' . self::sym('bearbeiten') . '</button>'
            . '<button class="secondary mit-icon" type="submit" title="Erledigen, ohne eine Nachricht zu schicken">' . self::symbol('haken') . 'Erledigt ohne SMS</button>'
            . ($akteGeht ? self::haken('akte', 'Auch in die Akte', true) : ''), 'tf-sofort', ['marke' => $s['marke']]);
    }

    /** Der Text, der mit einem Klick hinausgeht, und an welche Nummer. */
    public static function sofortText(array $s): string {
        return '<p class="tf-sofort-text"><small>SMS an ' . tf_h(self::nummerLesbar($s['an'])) . ', danach erledigt:</small> ' . tf_h($s['text']) . '</p>' . self::fremdText($s);
    }

    /** Rückfrage am Senden-Knopf, wenn die Nachricht an ein Heim ginge (Sofort::hinweis). */
    public static function fremdFrage(array $f): string { return ($f['frage'] ?? '') !== '' ? ' data-frage="' . tf_h($f['frage']) . '"' : ''; }

    /** Hinweis neben der Nummer, wenn die Nachricht nicht (nur) an den Patienten ginge, sondern an seine Auskunftsperson oder sein Heim. */
    public static function fremdText(array $f): string {
        $satz = ($f['wem'] ?? '') !== '' ? 'Die Nummer gehört ' . (($f['auch'] ?? false) ? 'auch ' : '') . $f['wem'] . (($f['auch'] ?? false) ? '' : ', nicht dem Patienten') . '.' : (string)($f['satz'] ?? '');
        return $satz === '' ? '' : '<p class="tf-sms-nein">' . self::sym('warnung') . ' ' . tf_h($satz) . '</p>';
    }

    /** „+491701234567“ → „0170 1234567“ */
    public static function nummerLesbar(string $n): string { return str_starts_with($n, '+49') ? '0' . substr($n, 3, 3) . ' ' . substr($n, 6) : $n; }

    /** Die Nummer zum Antippen: Am Handy ruft sie gleich an, ohne das Recht „Wählen“ am PC lässt sie sich ablesen. */
    public static function nummerLink(string $nr): string {
        return '<a class="button primary mit-icon" href="tel:' . tf_h((string)preg_replace('/[^0-9+]/', '', $nr)) . '" title="Anrufen">' . self::symbol('/anrufe') . tf_h(preg_match('/^01[5-7]\d/', $nr) ? substr($nr, 0, 4) . ' ' . substr($nr, 4) : $nr) . '</a>';
    }

    /** Ruhige Zeile unter den Hauptknöpfen mit den fertigen Antworten; $f = Sofort::angebote. */
    public static function weitere(array $v, array $f, bool $kannAnrufen, \Closure $formular, array $c): string {
        $h = 'tf_h';
        $knoepfe = $felder = '';
        $id = (string)$v['id'];
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['id'] ?? '') === $id ? (string)($_POST['aktion'] ?? '') : '';
        $dazu = static function (string $ziel, string $symbol, string $text, string $inhalt, bool $auf) use (&$knoepfe, &$felder): void {
            $knoepfe .= '<button type="button" class="link mit-icon" data-tf-auf="' . $ziel . '" aria-controls="' . $ziel . '" aria-expanded="' . ($auf ? 'true' : 'false') . '">' . self::sym($symbol) . $text . '</button>';
            $felder .= '<section class="tf-fertig" id="' . $ziel . '"' . ($auf ? '' : ' hidden') . '>' . $inhalt . '</section>';
        };
        $mail = ($f['weg'] ?? '') === 'mail';
        $was = $mail ? 'E-Mail' : 'SMS';
        $text = static fn(string $t, string $mehr = ''): string => '<blockquote class="tf-fertig-text"' . $mehr . '>' . nl2br($h($t)) . '</blockquote><small class="muted">Geht als ' . $was . ' an ' . $h($mail ? $f['an'] : self::nummerLesbar($f['an'])) . '.</small>' . self::fremdText($f);
        if ($kannAnrufen) {
            $eben = self::ebenVergeblich($v['stand']);
            $dazu('tf-nicht', 'anruf', 'Nicht erreicht', self::nichtTeil($v, $f, $formular, $eben), $eben);
        }
        $wem = ($f['fremd'] ?? '') !== '' ? ['fremd' => (string)$f['fremd']] : [];
        if (($f['karte'] ?? '') !== '') $dazu('tf-karte', 'karte', 'Karte fehlt', '<h3>Bitte mit der Versichertenkarte kommen</h3>' . $text($f['karte'])
            . $formular('vorgang-karte', '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . $was . ' schicken und warten</button>', 'tf-inline', $wem)
            . '<small class="muted">Das Anliegen wartet dann ' . Wiedervorlage::KARTE_TAGE . ' Tage unter „Später“ und kommt von selbst wieder nach oben.</small>', $post === 'vorgang-karte' && !empty($c['misslungen']));
        if (($f['termin'] ?? '') !== '') {
            $auf = $post === 'vorgang-termin' && !empty($c['misslungen']);
            $w = static fn(string $n): string => $auf && is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
            $trotzdem = $auf && str_contains((string)$c['misslungen'], 'Trotzdem');
            $dazu('tf-termin', 'kalender', 'Termin mitteilen', '<h3>Termin mitteilen</h3>' . $formular('vorgang-termin', '<div class="tf-termin-wann"><label>Tag<input type="date" name="tag" required min="' . Wiedervorlage::heute() . '" value="' . $h($w('tag')) . '"></label>'
                . '<label>Uhrzeit<input type="time" name="uhr" required value="' . $h($w('uhr')) . '"></label></div>'
                . $text($f['termin'], ' data-tf-termin-text')
                . '<p class="error tf-termin-warnung" data-tf-termin-warnung role="status" hidden></p>'
                . '<label class="check tf-termin-trotzdem" data-tf-termin-trotzdem' . ($trotzdem ? '' : ' hidden') . '><input type="checkbox" name="trotzdem" value="1"> Trotzdem mitteilen</label>'
                . '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . 'Mitteilen und erledigt</button>'
                . '<small class="muted">Der Grund des Termins steht nie in der Nachricht. Den Termin bitte wie gewohnt in T2med eintragen.</small>', 'tf-form tf-termin', $wem), $auf);
        }
        return $knoepfe === '' ? '' : '<div class="tf-weitere" role="group" aria-label="Weitere Antworten">' . $knoepfe . '</div>' . $felder;
    }

    /** Hat die Anlage eben einen vergeblichen Rückruf gemeldet, über den noch niemand entschieden hat? */
    public static function ebenVergeblich(array $st): bool {
        return ($st['versuch']['offen'] ?? false) === true && time() - (int)$st['versuch']['zeit'] < Vorgaenge::VERSUCH_FRIST && !Wiedervorlage::spaeter($st);
    }

    /** „Nicht erreicht“: in 1 Stunde, am nächsten Praxistag oder eine SMS. */
    public static function nichtTeil(array $v, array $f, \Closure $formular, bool $eben): string {
        $h = 'tf_h';
        $morgen = Wiedervorlage::tagText(Wiedervorlage::naechster(Wiedervorlage::paket(tf_modul()), Wiedervorlage::heute()));
        $o = '<h3>' . ($eben ? 'Nicht erreicht? Wie geht es weiter?' : 'Nicht erreicht – wie geht es weiter?') . '</h3><div class="tf-nicht">'
            . $formular('vorgang-nicht', '<button class="secondary mit-icon" type="submit" name="was" value="stunde">' . self::sym('uhr') . 'In 1 Stunde noch mal</button>'
                . '<button class="secondary mit-icon" type="submit" name="was" value="morgen">' . self::sym('kalender') . $h(mb_strtoupper(mb_substr($morgen, 0, 1)) . mb_substr($morgen, 1)) . '</button>'
                . (($f['nicht'] ?? '') !== '' ? '<button class="secondary mit-icon" type="submit" name="was" value="sms" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('sms') . 'SMS: Wir haben versucht, Sie zu erreichen</button>' : ''), 'tf-nicht-form', ($f['nicht'] ?? '') !== '' && ($f['fremd'] ?? '') !== '' ? ['fremd' => (string)$f['fremd']] : []) . '</div>';
        if (($f['nicht'] ?? '') !== '') $o .= '<p class="tf-sofort-text"><small>Die SMS an ' . $h(self::nummerLesbar($f['an'])) . ':</small> ' . $h($f['nicht']) . '</p>' . self::fremdText($f);
        return $o . '<small class="muted">Das Anliegen kommt dann von selbst wieder nach oben' . (($f['nicht'] ?? '') !== '' ? ', nach der SMS am nächsten Praxistag' : '') . '.</small>';
    }

    /** „2-mal versucht, zuletzt heute 10:12 (Anna)“ */
    public static function versuche(array $st): string {
        $v = $st['versuch'] ?? null;
        if ($v === null || isset($v['gespraech'])) return '';
        return '<p class="tf-anruf-zeile">' . self::sym('anruf') . '<span><strong>' . tf_h(ucfirst(Vorgaenge::versuchText((int)$v['n']))) . '</strong>, zuletzt ' . tf_h(self::wann((int)$v['zeit']) . ' (' . Gerade::rufname((string)$v['name']) . ')') . '</span></p>';
    }

    /** Wer das Anliegen gerade offen hat oder von hier aus anruft (app.js hält es aktuell). */
    public static function gerade(?array $g): string {
        return '<p class="tf-gerade" data-tf-gerade role="status"' . ($g === null ? ' hidden' : '') . '>' . self::sym('person') . '<span>' . tf_h($g !== null ? $g['text'] . '.' : '') . '</span></p>';
    }

    /**
     * „Meine Rückrufe“: Anliegen, bei denen die Ärztin bzw. der Arzt „Ich rufe selbst an“ gewählt hat. Steht über Liste und Anliegen.
     * $liste: id, name, frage, nummer, wann (Zeit der Zusage), spaeter ('' oder „um 15:10“), versuch
     */
    public static function rueckrufe(array $liste, string $csrf, bool $waehlen): string {
        if (!$liste) return '';
        $h = 'tf_h';
        $o = '<section class="card tf-rueckrufe" id="meine-rueckrufe"><h2>' . self::sym('anruf') . 'Meine Rückrufe <span class="n">' . count($liste) . '</span></h2><ul>';
        foreach ($liste as $x) {
            $form = static fn(string $aktion, string $knopf, array $extra = []): string => '<form method="post" action="' . $h(tf_basis()) . '/?bereich=ruecksprache&amp;id=' . $h($x['id']) . '"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $h($x['id']) . '">'
                . implode('', array_map(static fn($n, $w) => '<input type="hidden" name="' . $n . '" value="' . $h((string)$w) . '">', array_keys($extra), $extra)) . $knopf . '</form>';
            $o .= '<li><a class="tf-rueckruf-wer" href="' . $h(tf_basis()) . '/?bereich=ruecksprache&amp;id=' . $h($x['id']) . '"><strong>' . $h($x['name']) . '</strong>' . ($x['frage'] !== '' ? ' <span>' . $h(mb_strlen($x['frage']) > 140 ? mb_substr($x['frage'], 0, 138) . ' …' : $x['frage']) . '</span>' : '')
                . ' <small>zugesagt ' . $h(self::wann($x['wann'])) . ($x['versuch'] > 0 ? ' · ' . Vorgaenge::versuchText($x['versuch']) : '') . ($x['spaeter'] !== '' ? ' · wieder ' . $h($x['spaeter']) : '') . '</small></a><span class="tf-rueckruf-knoepfe">'
                . ($x['nummer'] === '' ? '<small class="muted">keine Nummer</small>' : ($waehlen ? $form('anrufen', '<button class="primary mit-icon" type="submit" title="' . $h($x['nummer'] . ' anrufen') . '">' . self::symbol('/anrufe') . 'Anrufen</button>', ['nummer' => $x['nummer']]) : self::nummerLink($x['nummer'])))
                . $form('vorgang-erledigt', '<button class="secondary mit-icon" type="submit">' . self::symbol('haken') . 'Erledigt</button>') . '</span></li>';
        }
        return $o . '</ul></section>';
    }
}
