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
        return $formular('vorgang-erledigt', '<button class="' . ($kraeftig ? 'primary' : 'secondary') . ' mit-icon" type="submit" name="aktion" value="vorgang-sofort" data-wartet="Wird geschickt …"' . (($s['stimmt'] ?? '') !== '' ? ' title="' . tf_h($s['titel']) . '"' : '') . '>' . self::sym('sms') . tf_h(($s['stimmt'] ?? '') !== '' ? self::STIMMT : $s['titel']) . '</button>'
            . '<button type="button" class="ib" data-tf-auf="tf-schreiben" aria-controls="tf-schreiben" aria-expanded="' . ($feldAuf ? 'true' : 'false') . '" title="Text vor dem Senden ändern" aria-label="Text vor dem Senden ändern">' . self::sym('bearbeiten') . '</button>'
            . '<button class="secondary mit-icon" type="submit" title="Erledigen, ohne eine Nachricht zu schicken">' . self::symbol('haken') . 'Erledigt ohne SMS</button>'
            . ($akteGeht ? self::haken('akte', 'Auch in die Akte', true) : ''), 'tf-sofort', ['marke' => $s['marke']]);
    }

    /** Beschriftung, solange die Nummer beim Patienten noch fehlt: Der Klick bestätigt sie, trägt sie ein und sendet. */
    public const STIMMT = 'Nummer stimmt – eintragen und senden';
    /** Rückfrage vor einer selbst geschriebenen Nachricht an eine Nummer oder Adresse, die nicht hinterlegt ist. */
    public const UNGEPRUEFT = 'Nicht hinterlegt – senden?';

    /** Was das Team vor dem Senden wissen muss, wenn Nummer oder Adresse nicht beim Patienten hinterlegt ist ($f: hinterlegt, stimmt, bisher, an); '' = hinterlegt. */
    public static function kontaktText(array $f): string {
        if (($f['hinterlegt'] ?? true) || ($f['an'] ?? '') === '') return '';
        $mail = str_contains((string)$f['an'], '@');
        $an = $mail ? (string)$f['an'] : self::nummerLesbar((string)$f['an']);
        if (($f['stimmt'] ?? '') !== '') $t = ($mail ? 'Die Adresse ' : 'Die Handynummer ') . $an . ' ist beim Patienten noch nicht hinterlegt. Mit dem Senden bestätigen Sie, dass sie stimmt; sie wird dann eingetragen.';
        elseif (($f['bisher'] ?? '') !== '') $t = 'Beim Patienten ist eine andere ' . ($mail ? 'Adresse' : 'Nummer') . ' hinterlegt. Bis sie ersetzt ist, geht hierhin nur „Bitte rufen Sie uns an“.';
        else $t = ($mail ? 'Diese Adresse' : 'Diese Nummer') . ' ist bei keinem zugeordneten Patienten hinterlegt. Fertige Antworten gibt es hierhin nicht, nur „Bitte rufen Sie uns an“.';
        return '<p class="tf-kontakt">' . self::sym('info') . '<span>' . tf_h($t) . '</span></p>';
    }

    /**
     * Haken am Feld für selbst Geschriebenes: Nummer oder Adresse mit dem Senden beim Patienten eintragen. Ruft die Tochter an, nimmt man ihn heraus; dann fragt der
     * Senden-Knopf nach (app.js, data-sms-stimmt), und eingetragen wird nichts.
     */
    public static function stimmtHaken(array $f): string {
        return ($f['stimmt'] ?? '') === '' ? '' : '<label class="check"><input type="checkbox" name="stimmt" value="' . tf_h((string)$f['stimmt']) . '" checked data-sms-stimmt="' . tf_h(self::UNGEPRUEFT) . '"> ' . (str_contains((string)$f['an'], '@') ? 'Adresse' : 'Nummer') . ' stimmt, beim Patienten eintragen</label>';
    }

    /** Der Text, der mit einem Klick hinausgeht, und an welche Nummer. */
    public static function sofortText(array $s): string {
        return '<p class="tf-sofort-text"><small>SMS an ' . tf_h(self::nummerLesbar($s['an'])) . ', danach erledigt:</small> ' . tf_h($s['text']) . '</p>' . self::fremdText($s) . self::kontaktText(['hinterlegt' => ($s['stimmt'] ?? '') === ''] + $s);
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
        $stimmt = ($f['stimmt'] ?? '') !== '';
        $ja = $mail ? 'Adresse stimmt – ' : 'Nummer stimmt – ';
        $text = static fn(string $t, string $mehr = ''): string => '<blockquote class="tf-fertig-text"' . $mehr . '>' . nl2br($h($t)) . '</blockquote><small class="muted">Geht als ' . $was . ' an ' . $h($mail ? $f['an'] : self::nummerLesbar($f['an'])) . '.</small>' . self::fremdText($f) . ($t === ($f['neutral'] ?? '') ? '' : self::kontaktText($f));
        if ($kannAnrufen) {
            $eben = self::ebenVergeblich($v['stand']);
            $dazu('tf-nicht', 'anruf', 'Nicht erreicht', self::nichtTeil($v, $f, $formular, $eben), $eben);
        }
        $wem = (($f['fremd'] ?? '') !== '' ? ['fremd' => (string)$f['fremd']] : []) + ($stimmt ? ['stimmt' => (string)$f['stimmt']] : []);
        if (($f['karte'] ?? '') !== '') $dazu('tf-karte', 'karte', 'Karte fehlt', '<h3>Bitte mit der Versichertenkarte kommen</h3>' . $text($f['karte'])
            . $formular('vorgang-karte', '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . ($stimmt ? $ja . 'senden und warten' : $was . ' schicken und warten') . '</button>', 'tf-inline', $wem)
            . '<small class="muted">Das Anliegen wartet dann ' . Wiedervorlage::KARTE_TAGE . ' Tage unter „Später“ und kommt von selbst wieder nach oben.</small>', $post === 'vorgang-karte' && !empty($c['misslungen']));
        if (($f['termin'] ?? '') !== '') {
            $auf = $post === 'vorgang-termin' && !empty($c['misslungen']);
            $w = static fn(string $n): string => $auf && is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
            $trotzdem = $auf && str_contains((string)$c['misslungen'], 'Trotzdem');
            $titel = ($c['kasten'] ?? null) !== null || Kalendertermin::gilt($v['stand']) !== null ? 'Anderen Termin mitteilen' : 'Termin mitteilen';      // neben „Termin geben“: Termine, die nicht im Kalender stehen
            $dazu('tf-termin', 'kalender', $titel, '<h3>' . $titel . '</h3>' . $formular('vorgang-termin', '<div class="tf-termin-wann"><label>Tag<input type="date" name="tag" required min="' . Wiedervorlage::heute() . '" value="' . $h($w('tag')) . '"></label>'
                . '<label>Uhrzeit<input type="time" name="uhr" required value="' . $h($w('uhr')) . '"></label></div>'
                . $text($f['termin'], ' data-tf-termin-text')
                . '<p class="error tf-termin-warnung" data-tf-termin-warnung role="status" hidden></p>'
                . '<label class="check tf-termin-trotzdem" data-tf-termin-trotzdem' . ($trotzdem ? '' : ' hidden') . '><input type="checkbox" name="trotzdem" value="1"> Trotzdem mitteilen</label>'
                . '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . ($stimmt ? $ja . 'mitteilen und erledigt' : 'Mitteilen und erledigt') . '</button>'
                . '<small class="muted">Der Grund des Termins steht nie in der Nachricht. Den Termin bitte wie gewohnt in T2med eintragen.</small>', 'tf-form tf-termin', $wem), $auf);
        }
        if (($f['kurz']['boegen'] ?? []) !== []) {
            $wahl = '';
            foreach ($f['kurz']['boegen'] as $x) $wahl .= '<button class="secondary mit-icon" type="submit" name="bogen" value="' . (int)$x['id'] . '" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym($x['symbol']) . $h($x['titel']) . '</button>';
            $dazu('tf-kurz', 'dokument', 'Kurzfragebogen schicken', '<h3>' . ($stimmt ? $ja : '') . 'Kurzfragebogen schicken</h3>' . $formular('vorgang-kurz', '<div class="tf-kurz-wahl" role="group" aria-label="Kurzfragebogen wählen, ein Tipp schickt ihn">' . $wahl . '</div>', 'tf-kurz-form', $wem)
                . ($f['kurz']['text'] !== '' ? $text($f['kurz']['text']) : '') . '<small class="muted">Nur, wenn der Rückruf warten kann. Das Anliegen kommt mit den Antworten wieder nach oben, spätestens am nächsten Praxistag.</small>',
                $post === 'vorgang-kurz' && !empty($c['misslungen']));
        }
        if (($f['neutral'] ?? '') !== '') $dazu('tf-neutral', $mail ? 'mail' : 'sms', 'Um Rückruf bitten', '<h3>Um Rückruf bitten</h3>' . $text($f['neutral'])
            . $formular('vorgang-neutral', '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . $was . ' senden</button>', 'tf-inline', array_diff_key($wem, ['stimmt' => 1]))
            . '<small class="muted">Der Text ist für alle gleich und nennt weder Namen noch Anliegen. Das Anliegen bleibt offen.</small>', $post === 'vorgang-neutral' && !empty($c['misslungen']));
        return $knoepfe === '' ? '' : '<div class="tf-weitere" role="group" aria-label="Weitere Antworten">' . $knoepfe . '</div>' . $felder;
    }

    // ---- Termin aus dem Modul Kalender (Kalendertermin) ----------------------------------------------------------------------------------

    /**
     * Kasten „Termin geben“: Die freien Zeiten holt app.js aus dem Kalender, bis dahin ist er unsichtbar. Vor dem Klick steht da, was geschieht. $haupt = die nächste Zeit
     * ist der Hauptknopf des Anliegens. $link = darunter darf „Patient wählt selbst“ stehen (Kalenderlink; app.js zeigt es, sobald der Kalender den Weg meldet).
     * $x = Kalendertermin::kasten.
     */
    public static function terminKasten(array $x, \Closure $formular, string $csrf, bool $haupt, bool $link = false): string {
        $h = 'tf_h';
        $patient = $x['patient'];
        if ($patient === null && !$haupt) return '';
        $kopf = '<section class="tf-tg" data-tf-tg="' . ($patient === null ? 'ohne' : $x['weg']) . '" data-csrf="' . $h($csrf) . '" data-basis="' . $h(tf_basis()) . '"' . ($haupt ? ' data-haupt' : '') . ' aria-label="Termin geben" hidden';
        if ($patient === null) return $kopf . '><h3>' . self::sym('kalender') . 'Termin geben</h3><p>Erst den Patienten wählen, dann stehen hier die nächsten freien Zeiten.</p></section>';
        $an = $x['an'] !== '' ? self::nummerLesbar($x['an']) : '';
        $danach = match ($x['weg']) {
            'mail' => 'Danach teilen Sie den Termin per E-Mail mit; bis dahin bleibt das Anliegen offen.',
            'keine' => $x['grund'] . ' Es geht keine SMS hinaus. Das Anliegen bleibt offen, bis der Patient Bescheid weiß.',
            default => '',
        };
        return $kopf . ' data-patient="' . $h((string)json_encode($patient, JSON_UNESCAPED_UNICODE)) . '" data-marke="' . $x['marke'] . '"' . ($link ? ' data-an="' . $h($an) . '"' : '') . '><h3>' . self::sym('kalender') . 'Termin geben</h3><p data-tg-termine hidden></p>'
            . ($x['weg'] === 'stimmt' ? '<p class="tf-tg-stimmt" id="tf-tg-stimmt">Nummer stimmt – eintragen und vergeben:</p>' : '')
            . '<div class="tf-tg-zeiten" data-tg-zeiten role="group" aria-label="Nächste freie Zeiten, ein Klick vergibt"></div>'
            . (in_array($x['weg'], ['sms', 'stimmt'], true) ? '<p class="tf-sofort-text" data-tg-sms hidden><small>SMS an ' . $h($an) . ', danach erledigt:</small> <span></span></p>' : '')
            . ($x['weg'] === 'stimmt' ? '<p class="tf-kontakt">' . self::sym('info') . '<span>Die Handynummer ' . $h($an) . ' ist beim Patienten noch nicht hinterlegt. Mit dem Klick auf eine Zeit bestätigen Sie, dass sie stimmt; sie wird dann eingetragen.</span></p>' : '')
            . '<p class="muted" data-tg-danach' . ($danach === '' ? ' hidden' : '') . '>' . $h($danach) . '</p>'
            . ($link ? '<div class="tf-tg-link" data-tg-link role="group" aria-label="Patient wählt selbst" tabindex="-1" hidden></div>' : '')
            . '<p class="tf-tg-lauf" data-tg-lauf role="status" hidden></p><p class="error" data-tg-fehler hidden></p>' . $formular('vorgang-termin-vergeben', '', 'tf-tg-form') . '</section>';
    }

    /** Der Termin am Anliegen: wann, ob der Patient es weiß, und der Weg in den Kalender. $pfad = Modul Kalender ('' = kein Zugang), $knoepfe = was noch zu tun ist. */
    public static function terminZeile(array $v, string $pfad, ?array $patient, string $knoepfe = ''): string {
        $t = $v['stand']['termin'] ?? null;
        if ($t === null || $t['stand'] === 'zurueck') return '';
        $h = 'tf_h';
        $gilt = Kalendertermin::gilt($v['stand']) !== null;
        $vorbei = $t['beginn'] <= time();
        $offen = ($v['ort'] ?? '') === 'offen';
        $text = $t['still'] ? ' entfällt, wird im Kalender geklärt.' : (!$gilt ? ' abgesagt' . match ($t['wer']) { '' => '', Kalendertermin::PATIENT => ' vom Patienten', default => ' von ' . $t['wer'] } . '.' : ($t['stand'] === 'verlegt' ? ' (verlegt)' : '') . match (true) {
            $t['sms'] === 'wartet' => ' Die SMS wird gleich verschickt.', $t['sms'] === 'gesendet' => ' Der Patient hat eine SMS bekommen.', $vorbei => '',
            $t['sms'] === 'fehler' => ' Die SMS kam nicht an den Versand. Bitte anrufen.', $offen => ' steht. Der Patient weiß es noch nicht.', default => '',
        });
        $wem = Kalendertermin::andere(tf_modul(), $t, $patient);
        $schlecht = $gilt && !$vorbei && ($t['sms'] === 'fehler' || ($offen && $t['sms'] === 'keine'));
        return '<div class="tf-anruf-zeile tf-tz' . ($schlecht ? '' : ' gut') . '" id="tf-kalendertermin">' . self::sym('kalender') . '<span><strong>Termin ' . $h(Kalendertermin::wann($t['beginn'])) . '</strong>' . $h($text)
            . ($pfad !== '' ? ' <a href="' . $h(Kalendertermin::link($pfad, $t)) . '">Im Kalender öffnen</a>' : '')
            . ($wem !== '' ? '<small>' . $h('Der Termin gehört zum früheren Patienten: ' . $wem . '. Bitte im Kalender prüfen.') . '</small>' : '') . $knoepfe . '</span></div>';
    }

    /** Der Terminlink am Anliegen: Solange er gilt, bis wann und „Zurückziehen“; hat niemand gewählt oder kam er nicht an, in Rot, damit sich jemand kümmert. $knopf = darf zurückziehen. */
    public static function linkZeile(array $v, ?array $patient, bool $knopf, string $csrf): string {
        $st = $v['stand'];
        $l = $st['link'] ?? null;
        $offen = ($v['ort'] ?? '') === 'offen';
        $lebt = Kalenderlink::unterwegs($st);
        $was = Kalenderlink::vergeblich($st);
        if ($l === null || !($lebt || ($offen && $was !== ''))) return '';
        $bis = Wiedervorlage::datumKurz($l['bis']);
        [$fett, $text] = match (true) {
            $lebt => ['Terminlink geschickt', ', gilt bis ' . $bis . ($l['sms'] === 'wartet' ? ' Die SMS wird gleich verschickt.' : '')],
            $was === 'fehler' => ['Der Terminlink kam nicht an.', ' Bitte anrufen.'],
            $was === 'gewaehlt' => ['Der Patient hat einen Termin gewählt.', ' Bitte im Kalender nachsehen.'],
            $was === 'stumm' => ['Der Terminlink galt bis ' . $bis, ' Vom Kalender kam kein Termin.'],
            default => ['Der Patient hat keinen Termin gewählt.', ' Der Link galt bis ' . $bis],
        };
        $wv = $st['wv'] ?? null;
        $wem = Kalendertermin::andere(tf_modul(), $l, $patient);
        $kal = $was === 'gewaehlt' ? Kalendertermin::pfad(tf_modul()) : '';
        return '<div class="tf-anruf-zeile tf-tz ' . ($lebt || $was === 'gewaehlt' ? 'gut' : 'schlecht') . '" id="tf-terminlink">' . self::sym($lebt ? 'sms' : ($was === 'gewaehlt' ? 'kalender' : 'warnung')) . '<span><strong>' . tf_h($fett) . '</strong>' . tf_h($text) . ($kal !== '' ? ' <a href="' . tf_h($kal) . '">Im Kalender öffnen</a>' : '')
            . ($lebt && $offen && Kalenderlink::vomLink($wv) ? '<small>' . tf_h('Wählt der Patient nicht, steht das Anliegen am ' . Wiedervorlage::datumKurz((string)$wv['tag']) . ' wieder oben.') . '</small>' : '')
            . ($wem !== '' ? '<small>' . tf_h('Der Link ging an den früheren Patienten: ' . $wem . '.') . '</small>' : '')
            . '</span>' . ($lebt && $knopf ? self::linkZurueck($v['id'], $l['vorgang'], $csrf, '<button class="small secondary" type="submit" data-frage="Link zurückziehen?">Zurückziehen</button>', 'tf-inline') : '') . '</div>';
    }

    /** Formular zum Zurückziehen: app.js fragt zuerst den Kalender, danach liest der Server dort nach. $vorgang = Anliegen, zu dem der Kalender den Link führt. */
    public static function linkZurueck(string $id, string $vorgang, string $csrf, string $knopf, string $klasse = '', int $rest = 0): string {
        return '<form method="post" action="' . tf_h(tf_basis() . '/?id=' . rawurlencode($id)) . '" data-nicht-merken' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($rest > 0 ? ' data-rueck="' . $rest . '"' : '') . ' data-tf-link-zurueck="' . tf_h($vorgang) . '">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-link-zurueck"><input type="hidden" name="id" value="' . tf_h($id) . '">' . $knopf . '</form>';
    }

    /** „Per E-Mail mitteilen und erledigt“: der Text von „Termin mitteilen“ mit der Zeit aus dem Kalender; '' = geht hier nicht ($f = Sofort::angebote). */
    public static function terminMail(array $t, array $f, \Closure $formular): string {
        if (($f['weg'] ?? '') !== 'mail' || ($f['termin'] ?? '') === '') return '';
        $stimmt = ($f['stimmt'] ?? '') !== '';
        $text = str_replace(self::TERMIN_OFFEN, Sofort::terminText(date('Y-m-d', $t['beginn']), date('H:i', $t['beginn'])), $f['termin']);
        return '<blockquote class="tf-fertig-text">' . nl2br(tf_h($text)) . '</blockquote><small>Geht als E-Mail an ' . tf_h($f['an']) . '.</small>' . self::fremdText($f) . self::kontaktText($f)
            . $formular('vorgang-termin', '<button class="primary mit-icon" type="submit" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('senden') . ($stimmt ? 'Adresse stimmt – per E-Mail mitteilen und erledigt' : 'Per E-Mail mitteilen und erledigt') . '</button>', 'tf-inline',
                array_filter(['fassung' => (string)$t['fassung'], 'fremd' => (string)($f['fremd'] ?? ''), 'stimmt' => (string)($f['stimmt'] ?? '')], 'strlen'));
    }

    /** Warnzeichen aus den Kurzfragebögen (auch aus einem früheren): ganz oben am Anliegen, über den Knöpfen. */
    public static function kurzWarnung(array $v): string {
        if (!Kurzbogen::warnzeichen($v)) return '';
        $o = '';
        $patient = Sofort::patient(tf_modul(), $v);
        $schon = [];
        foreach (Kurzbogen::daten($v) as $x) {
            $wer = Kurzbogen::andere($x, $patient);
            $neu = array_diff($x['warn'], $schon[$wer] ?? []);      // dasselbe Zeichen aus zwei Bögen steht einmal da
            $schon[$wer] = array_merge($schon[$wer] ?? [], $neu);
            if ($neu === [] && !$x['achtung']) continue;
            $o .= ($wer !== '' ? '<p>Antworten von ' . tf_h($wer) . ':</p>' : '') . ($neu ? '<ul>' . implode('', array_map(static fn($w) => '<li>' . tf_h($w) . '</li>', $neu)) . '</ul>'
                : '<p>Der Bogen ist noch nicht freigegeben: Das Geburtsdatum passt nicht.</p>');
        }
        return '<div class="tf-kurz-warn" role="alert">' . self::sym('warnung') . '<div><strong>Warnzeichen im Kurzfragebogen</strong>' . $o . '</div></div>';
    }

    /** Kurzfragebögen des Anliegens: Antworten vollständig, sonst eine Zeile, wie es darum steht. $pfad = Modul Fragebogen ('' = kein Zugang). */
    public static function kurzTeil(array $v, string $pfad): string {
        $h = 'tf_h';
        $o = '';
        $patient = ($daten = Kurzbogen::daten($v)) ? Sofort::patient(tf_modul(), $v) : null;
        foreach ($daten as $i => $x) {
            $titel = 'Kurzfragebogen' . ($x['titel'] !== '' ? ' „' . $x['titel'] . '“' : '');
            $link = $pfad !== '' && $x['einladung'] !== '' ? ' <a href="' . $h($pfad . '?id=' . rawurlencode($x['einladung'])) . '">Im Fragebogen öffnen</a>' : '';
            // Am Anliegen steht inzwischen jemand anderes: deutlich sagen, wessen Antworten das sind
            $wer = Kurzbogen::andere($x, $patient);
            $fremd = $wer !== '' ? '<p class="tf-kurz-fremd">' . self::sym('warnung') . '<span>Der Bogen ging an ' . $h($wer) . '. Am Anliegen steht jetzt ein anderer oder kein Patient.</span></p>' : '';
            if ($x['stand'] === 'da') {
                $zeilen = '';
                foreach ($x['zeilen'] as $z) $zeilen .= '<div' . (!empty($z['hinweis']) ? ' class="hinweis"' : '') . '><dt>' . $h($z['frage']) . '</dt><dd>' . nl2br($h($z['text'])) . '</dd></div>';
                $kopf = $h($titel) . ' <small class="muted">' . $h(self::wann((int)$x['zeit'])) . '</small>';
                $inhalt = $fremd . '<dl>' . $zeilen . '</dl>' . ($link !== '' ? '<p>' . $link . '</p>' : '');
                $o .= $i === 0 ? '<section class="tf-kurz-antwort"><h3>' . $kopf . '</h3>' . $inhalt . '</section>' : '<details class="tf-kurz-antwort"><summary>' . $kopf . '</summary>' . $inhalt . '</details>';
                continue;
            }
            [$sym, $text] = match ($x['stand']) {
                'unterwegs' => ['uhr', 'geschickt ' . self::wann((int)$x['zeit']) . ', noch keine Antwort.'],
                'pruefen' => ['warnung', 'beantwortet, aber das Geburtsdatum passt nicht. Bitte im Modul Fragebogen prüfen und freigeben; danach stehen die Antworten hier.'],
                'fehler' => ['warnung', 'kam nicht an. ' . $x['grund']],
                'abgelaufen' => ['uhr', 'nicht beantwortet, der Link ist abgelaufen.'],
                default => ['uhr', 'zurückgezogen.'],
            };
            $o .= '<p class="tf-anruf-zeile">' . self::sym($sym) . '<span><strong>' . $h($titel) . '</strong> ' . $h($text) . $link . '</span></p>' . $fremd;
        }
        return $o;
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
                . (($f['nicht'] ?? '') !== '' ? '<button class="secondary mit-icon" type="submit" name="was" value="sms" data-wartet="Wird geschickt …"' . self::fremdFrage($f) . '>' . self::sym('sms') . (($f['stimmt'] ?? '') !== '' ? 'Nummer stimmt – ' : '') . 'SMS: Wir haben versucht, Sie zu erreichen</button>' : ''), 'tf-nicht-form', ($f['nicht'] ?? '') !== '' ? array_filter(['fremd' => (string)($f['fremd'] ?? ''), 'stimmt' => (string)($f['stimmt'] ?? '')], 'strlen') : []) . '</div>';
        if (($f['nicht'] ?? '') !== '') $o .= '<p class="tf-sofort-text"><small>Die SMS an ' . $h(self::nummerLesbar($f['an'])) . ':</small> ' . $h($f['nicht']) . '</p>' . self::fremdText($f) . self::kontaktText($f);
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
                . $form('vorgang-erledigt', '<button class="secondary mit-icon" type="submit"' . ($x['ohne_namen'] ?? '') . '>' . self::symbol('haken') . 'Erledigt</button>') . '</span></li>';
        }
        return $o . '</ul></section>';
    }
}
