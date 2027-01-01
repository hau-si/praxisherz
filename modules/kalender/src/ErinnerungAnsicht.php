<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Was Erinnerung, Verschieben, Vorbereitung und Zähler auf den Seiten zeigen; '' = dort steht nichts. Was sich beim Klicken sofort ändern soll, macht erinnerung.js.
 */
final class ErinnerungAnsicht extends Ansicht {
    /** Kleine Angaben an der Tagesliste: Lage je Termin, zwischen „…“-Menü und Zeile gemerkt, und der Termin, an dem gerade der Zähler steht. */
    private static array $lage = [];
    private static array $termin = [];
    /** Nur Tests: anderes Modulobjekt für die Tagesliste */
    public static ?\PraxisherzModul $modul = null;

    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Abschnitt „Terminerinnerung“ oben in „Erinnerung und SMS“ (EinstAnsicht) */
    public static function fold(\PraxisherzModul $k): string {
        $arten = Terminarten::liste();
        $an = Erinnerung::an(); $bereit = Erinnerung::bereit($k);
        $titel = '<h3>Terminerinnerung ' . \PraxisherzModul::hilfe('Erinnert wird nur, wer Erinnerungen zugestimmt hat (Patienten → Wünsche und Einwilligungen). Wer zu kurzfristig einen Termin bekommt, bekommt keine Erinnerung.') . '</h3>';
        $haken = '<label class="check"><input type="checkbox" name="an" value="1"' . ($an ? ' checked' : '') . ($bereit || $an ? '' : ' disabled') . '> <strong>Patienten automatisch an Termine erinnern</strong></label>';
        $fehlt = $bereit ? '' : '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>Bitte zuerst SMS oder E-Mail einrichten: <a href="/verwaltung/verbindungen">Einrichtung → Verbindungen</a>.</div></div>';
        if (!$bereit && !$an) return '<div class="kal-erinnern">' . $titel . $haken . $fehlt . '</div>';
        // Vorgewählt sind alle, die nicht dringend sind; danach gilt, was gespeichert ist
        $mit = array_filter($arten, static fn(array $a): bool => Erinnerung::stufen($a) !== []) ?: array_filter($arten, static fn(array $a): bool => (int)$a['dringend'] === 0);
        $tage = $wege = $liste = $uhren = '';
        foreach (Erinnerung::TAGE as $w => [, $text]) $tage .= self::chip('radio', 'tage', (string)$w, $text, (string)$w === Erinnerung::wahl());
        foreach (Erinnerung::WEGE as $w => $text) $wege .= self::chip('radio', 'weg', $w, $text, $w === Erinnerung::weg());
        for ($u = Erinnerung::UHR[0]; $u <= Erinnerung::UHR[1]; $u++) $uhren .= '<option' . ($u === Erinnerung::uhr() ? ' selected' : '') . '>' . $u . '</option>';
        foreach ($arten as $a) $liste .= '<label class="check"><input type="checkbox" name="arten[]" value="' . self::h((string)$a['kennung']) . '"' . (isset($mit[array_search($a, $arten, true)]) ? ' checked' : '') . '><span>' . self::h((string)$a['name']) . ((int)$a['dringend'] ? ' <small class="muted">meist zu kurzfristig</small>' : '') . '</span></label>';
        $dringend = $arten && !array_filter($arten, static fn(array $a): bool => (int)$a['dringend'] === 0);
        $zahlen = $dringend ? [] : Erinnerung::zahlen($k);
        $folge = $dringend ? (count($arten) === 1 ? 'Bisher gibt es nur die Terminart „' . self::h((string)$arten[array_key_first($arten)]['name']) . '“. Für sie' : 'Bisher gibt es nur dringende Termine. Für sie') . ' lohnt sich eine Erinnerung meist nicht.' : self::folge($zahlen, array_column($mit, 'kennung'), Erinnerung::wahl());
        $a = reset($mit) ?: (reset($arten) ?: ['name' => 'Termin', 'kennung' => '']);
        $weg = $k->nachrichtenBereit()['sms'] ? 'sms' : 'mail';
        $text = Erinnerung::text($k, ['tag' => Zeit::plus(Zeit::heute(), 1), 'uhr' => '10:30', 'terminart' => (string)$a['kennung'], 'art_name' => (string)$a['name'], 'anruf' => !empty($a['anruf']), 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max']], $weg);
        $n = mb_strlen($text);
        return self::form('erinnerung-speichern', [], $titel . $haken . $fehlt . '<div class="kal-erinnern-mehr"><fieldset><legend>Wann?</legend><div class="kal-erinnern-wann"><div class="vg-chips">' . $tage . '</div><label>ab <select name="uhr" aria-label="Uhrzeit">' . $uhren . '</select> Uhr</label></div></fieldset>'
            . '<fieldset><legend>Wie?</legend><div class="vg-chips">' . $wege . '</div></fieldset><fieldset><legend>Bei diesen Terminarten</legend>' . $liste . '</fieldset>'
            . '<p class="kal-folge" data-kal-folge' . ($dringend ? '' : '="' . self::h((string)json_encode($zahlen)) . '"') . ' aria-live="polite">' . $folge . '</p>'
            . '<blockquote class="kal-wortlaut">' . nl2br(self::vorschau($text)) . '<small class="muted">' . ($weg === 'mail' ? 'So lautet die E-Mail.' : self::laenge($n)) . ' Der Grund des Termins steht nie darin.</small></blockquote></div>'
            . '<button class="primary">Speichern</button>', 'kal-einst kal-erinnern');
    }

    /** „In den nächsten 7 Tagen 14 Termine: …“; genauso in erinnerung.js. @param array<string, array<string, array<string,int>>> $zahlen Erinnerung::zahlen() */
    private static function folge(array $zahlen, array $arten, string $wahl): string {
        $s = ['ja' => 0, 'einw' => 0, 'ohne' => 0, 'zeit' => 0];
        foreach ($arten as $a) foreach ($s as $n => $_) $s[$n] += $zahlen[$a][$wahl][$n] ?? 0;
        $nein = $s['einw'] + $s['ohne'] + $s['zeit'];
        if (!$s['ja'] && !$nein) return 'In den nächsten 7 Tagen ist noch kein solcher Termin vergeben.';
        $warum = array_filter([$s['einw'] ? $s['einw'] . ' ohne Einwilligung' : '', $s['ohne'] ? $s['ohne'] . ' ohne hinterlegte Handynummer oder E-Mail' : '', $s['zeit'] ? $s['zeit'] . ' zu kurzfristig' : '']);
        return 'In den nächsten 7 Tagen ' . self::n($s['ja'] + $nein, 'Termin', 'Termine') . ': ' . self::n($s['ja'], 'Patient wird', 'Patienten werden') . ' erinnert' . ($nein ? ', ' . $nein . ' nicht (' . implode(', ', $warum) . ')' : '') . '.';
    }

    /** Zustand rechts an „Erinnerung und SMS“ */
    public static function wert(): string { return Erinnerung::an() ? 'An, ' . Erinnerung::TAGE[Erinnerung::wahl()][1] . ' ab ' . Erinnerung::uhr() . ' Uhr' : 'Aus'; }

    /** Bereich „Verpasste Termine“ (#zaehler). @return array{0:string, 1:string}|null Inhalt, Zustand */
    public static function verpasst(\PraxisherzModul $k): ?array {
        $an = Zaehler::an(); $z = Zaehler::zahlen();
        $knopf = $an ? '<button class="secondary small" data-loeschen="Zähler löschen und ausschalten?">Ausschalten</button>' : '<button class="schalter" title="Einschalten" aria-label="Verpasste und kurzfristig abgesagte Termine zählen: einschalten"></button>';
        return ['<div class="kal-schalter"><div><h3>Verpasste und kurzfristig abgesagte Termine zählen</h3><p>Bitte vorher rechtlich prüfen lassen, ob und wie Sie Patienten darüber informieren müssen. Praxisherz sperrt niemanden und sagt dem Patienten nichts davon.</p></div>' . self::form('zaehler-speichern', ['an' => $an ? 0 : 1], $knopf, $an ? 'inline' : 'kal-schaltform')
            . ($an ? '<p>Seit ' . Zeit::datum($z['seit']) . ' gezählt: ' . $z['verpasst'] . ' nicht erschienen, ' . $z['kurz'] . ' kurzfristig abgesagt oder verschoben.</p>' : '') . '</div>'
            . '<p class="muted">Die Zahl steht grau am Termin, nur für Ihr Team, und ' . (kal_modul()->fristen()->wert('zaehler') === null ? 'bleibt' : 'verschwindet nach ' . kal_modul()->fristen()->text('zaehler', null, true)) . '. Gezählt wird nie, was die Praxis absagt oder verlegt. Kurzfristig heißt: Der Patient hat vorher die Warnung gesehen (Terminzeiten → Online buchen und absagen).</p>' . RegelnAnsicht::einstellung($k), $an ? 'An' : 'Aus'];
    }

    /** „Wenn Patienten absagen oder verschieben“: fertiges Formular dieser Terminart (EinstOnline beim Akuttermin, sonst ZeitenAnsicht) */
    public static function aendern(array $a): string {
        $geht = Verschieben::buchbar($a);
        return self::form('aendern-speichern', ['art' => (string)$a['kennung']] + ($geht ? ['wahl' => 1] : []), ($geht
            ? '<label class="check"><input type="checkbox" name="verschieben" value="1"' . ((int)$a['verschieben'] ? ' checked' : '') . '> Patienten dürfen selbst verschieben</label><label class="kal-satzfeld kal-nur-verschieben">bis <input type="number" name="aendern_bis" min="0" max="' . Verschieben::BIS_MAX . '" value="' . (int)$a['aendern_bis'] . '" required data-kal-bis> Minuten vorher</label>'
            : '<p class="muted">Selbst verschieben geht nur bei Terminarten, die online buchbar sind. Absagen geht immer.</p>')
            . '<label class="kal-satzfeld">Warnen, wenn es weniger als <input type="number" name="warn" min="0" max="' . intdiv(Verschieben::WARN_MAX, 60) . '" value="' . intdiv((int)$a['warn_minuten'], 60) . '" required data-kal-warnen> Stunden vorher ist <small class="muted">0 = nie</small></label>'
            . '<p class="kal-folge" data-kal-frist aria-live="polite">' . self::frist($geht && (int)$a['verschieben'] ? (int)$a['aendern_bis'] : -1, intdiv((int)$a['warn_minuten'], 60) * 60) . '</p>'
            . '<label>Text der Warnung <small class="muted">leer = unser Vorschlag</small><textarea name="warn_text" rows="4" maxlength="' . Verschieben::TEXT_MAX . '" placeholder="' . self::WARNUNG . '">' . self::h((string)$a['warn_text']) . '</textarea></label><button class="secondary">Speichern</button>', 'kal-einst kal-schmal kal-aendern');
    }

    /** Text der Warnung, wenn die Praxis keinen eigenen hat; er steht im Plugin auf der Homepage (Anzeige hier nur als Vorschlag im Feld). */
    public const WARNUNG = 'Es kann etwas dazwischenkommen. Aber so kurz vorher können wir den Platz oft nicht mehr vergeben. Das führt zu Ausfällen in der Praxis. Können Sie doch kommen? Danke!';

    /** Folge der beiden Zahlen am Beispiel eines Montagstermins; genauso in erinnerung.js. $bis < 0 = Verschieben geht nicht */
    private static function frist(int $bis, int $warn): string {
        $wann = static function (int $minuten): string {
            $m = 11 * 60 - $minuten;
            $tage = (int)floor($m / 1440);
            $uhr = Zeit::uhr($m - $tage * 1440) . ' Uhr';
            return $tage === 0 ? $uhr : ($tage > -7 ? array_values(Zeit::TAGE)[$tage + 7] : self::n(-$tage, 'Tag', 'Tage') . ' vorher') . ' ' . $uhr;
        };
        return ($bis >= 0 ? 'Ein Termin am Montag um 11:00 Uhr lässt sich bis ' . $wann($bis) . ' verschieben.' : 'Ein Termin am Montag um 11:00 Uhr lässt sich absagen, aber nicht verschieben.') . ' ' . ($warn ? 'Ab ' . $wann($warn) . ' kommt vorher die Warnung.' : 'Eine Warnung kommt nie.');
    }

    /** Zustand rechts an dieser Zeile, z. B. „bis 60 Minuten vorher“ */
    public static function aendernWert(array $a): string { return Verschieben::erlaubt($a) ? 'verschieben bis ' . self::n((int)$a['aendern_bis'], 'Minute', 'Minuten') . ' vorher' : 'nur absagen'; }

    /** Felder „Vorbereitung“ in „Name, Dauer und Hinweise“; gespeichert mit art-speichern (Verschieben::speichern) */
    public static function vorbereitung(array $a): string {
        return '<label>Vorbereitung <small class="muted">freiwillig, sagt Ihr Team beim Vergeben</small><input name="vorbereitung" maxlength="' . Verschieben::VORBEREITUNG_MAX . '" placeholder="Bitte nüchtern kommen." value="' . self::h((string)$a['vorbereitung']) . '"></label>'
            . '<label class="check"><input type="checkbox" name="vorbereitung_link" value="1"' . ((int)$a['vorbereitung_link'] ? ' checked' : '') . '><span>Auch auf der Homepage nach dem Buchen und hinter dem Link zeigen<small class="muted kal-klein">Dort kann den Satz lesen, wer das Handy in der Hand hat. In der SMS steht er nie.</small></span></label>';
    }

    // ---- Tagesliste (TagAnsicht) ------------------------------------------------------------------------------------

    private static function lage(array $t): array { return self::$lage[$t['id']] ??= Erinnerung::lage(self::$modul ?? \kal_modul(), $t); }

    /** Graue Zeile am offenen Termin: „wird am Mo 04.01. ab 10 Uhr erinnert“ oder warum nicht. Heute nur, was war: Die Liste bleibt ruhig. */
    public static function zeile(array $t): string {
        self::$termin = ['id' => $t['id'], 'tag' => $t['tag']];
        $l = self::lage($t);
        unset(self::$lage[$t['id']]);                                                                 // das Menü steht vor der Zeile; danach gilt wieder, was in der Datenbank steht
        if (!in_array($l['art'], ['fehler', 'verschickt', 'geplant'], true) && ($o = ErinnerungsanrufAnsicht::zeile(self::$modul ?? \kal_modul(), $t)) !== '') return $o;
        $am = static fn(): string => Zeit::tagVon($l['am']) === Zeit::heute() ? 'heute' : 'am ' . Zeit::kurz(Zeit::tagVon($l['am']));
        if ($l['art'] === 'fehler') return '<small class="kal-fehler" title="' . self::h($l['grund'] ?: 'Nicht verschickt.') . '">Erinnerung nicht verschickt</small>';
        if ($l['art'] === 'verschickt') return '<small class="muted" title="um ' . Zeit::uhrVon($l['am']) . ' Uhr">' . $am() . ' erinnert</small>';
        if ($t['tag'] === Zeit::heute()) return '';
        return match ($l['art']) {
            'geplant' => '<small class="muted">wird ' . $am() . ' ab ' . (int)substr(Zeit::uhrVon($l['am']), 0, 2) . ' Uhr erinnert</small>',
            'gemeldet' => '<small class="muted">Erinnerung: zugestimmt, wird eingetragen</small>',
            'keine' => '<small class="muted">keine Erinnerung: ' . self::h($l['grund']) . '</small>',
            default => '',
        };
    }

    /** Einträge im Menü „…“ vor „Absagen“: Zustimmung zur Erinnerung und die Vorbereitung */
    public static function menue(array $t): string {
        $offen = in_array($t['stand'], ['gebucht', 'vorgemerkt'], true);
        $v = $offen ? (string)(Terminarten::eine($t['terminart'])['vorbereitung'] ?? '') : '';
        return ($offen && self::lage($t)['frage'] ? self::form('erinnerung-ja', ['id' => $t['id'], 'von_tag' => $t['tag']], '<button class="kal-eintrag" title="Dürfen wir Sie per SMS oder E-Mail an Termine erinnern?">Hat Erinnerungen zugestimmt</button>') : '') . ($offen ? ErinnerungsanrufAnsicht::menue(self::$modul ?? \kal_modul(), $t) : '')
            . ($v !== '' ? '<p class="kal-vorbereitung">Vorbereitung: ' . self::h($v) . '</p>' : '');
    }

    /** Haken im Formular „Absagen“ über dem Knopf; ausgewertet in ErinnerungAktionen::nachAbsagen */
    public static function absagen(array $t): string {
        $z = Zaehler::an() && Zaehler::kurzfristig($t, Zeit::jetzt()) ? Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$t['id']]) : null;
        return $z && Zaehler::sicher($z) ? '<label class="check"><input type="checkbox" name="selbst" value="1"> Als kurzfristig abgesagt zählen</label>' : '';
    }

    /** Zähler am offenen Termin; antippen zeigt die Tage. @param list<array{id:int, tag:string, was:string}> $e Zaehler::fuer() */
    public static function zaehler(array $e): string {
        $o = '';
        foreach ($e as $z) $o .= '<li><span>' . Zeit::kurz($z['tag']) . substr($z['tag'], 0, 4) . ' ' . Zaehler::WAS[$z['was']] . '</span>' . self::form('zaehler-entschuldigt', ['eintrag' => $z['id'], 'id' => self::$termin['id'] ?? 0, 'von_tag' => self::$termin['tag'] ?? Zeit::heute()], '<button class="secondary small" title="Eintrag löschen">Entschuldigt</button>', 'inline') . '</li>';
        return '<details class="kal-zaehler" data-kal-p><summary>' . self::h(Zaehler::satz($e)) . '</summary><ul>' . $o . '</ul></details>';
    }

    // ---- Termin vergeben (VergebenAnsicht) --------------------------------------------------------------------------

    /** Unter der SMS: Haken „Darf an Termine erinnert werden“; erst mit dem Patienten zu sehen (erinnerung.js), ausgewertet in ErinnerungAktionen::nachVergeben. Darunter der Zähler. */
    public static function haken(\PraxisherzModul $k, array $art): string {
        $stufen = Erinnerung::an() && Erinnerung::bereit($k) ? Erinnerung::stufen($art) : [];
        return RegelnAnsicht::platz($art) . ($stufen ? '<div class="kal-darf" data-kal-darf="' . self::h((string)json_encode($stufen)) . '" data-uhr="' . Erinnerung::uhr() . '" data-kal-p hidden><label class="check" hidden><input type="checkbox" name="erinnern_ja" value="1" form="kal-form" disabled> Darf an Termine erinnert werden (bitte fragen)</label><p class="muted"></p></div>' : '') . ErinnerungsanrufAnsicht::haken($art)
            . (Zaehler::an() ? '<p class="muted" data-kal-zaehler data-kal-p hidden></p>' : '');
    }

    /** Über dem Knopf „Termin vergeben“ oder „Termin verlegen“: „Bitte sagen: …“ */
    public static function sagen(array $art): string { return ($v = (string)($art['vorbereitung'] ?? '')) !== '' ? '<p class="kal-sagen">' . self::ico('info') . '<span>Bitte sagen: <strong>' . self::h($v) . '</strong></span></p>' : ''; }

    /** Zusätzliche Felder der Antwort auf die Wahl des Patienten (POST /patient, im Browser Ereignis kal:patient). $termin = 0 beim Vergeben. @return array<string,mixed> */
    public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array {
        return ['erinnern' => !$termin && Erinnerung::an() && Erinnerung::stufen(Terminarten::eine($art)) ? Erinnerung::patient($k, $patient) : '', 'anruf' => !$termin && Erinnerungsanruf::passt(Terminarten::eine($art)) ? Erinnerungsanruf::patient($k, $patient) : '', 'zaehler' => $termin ? '' : Zaehler::satz(Zaehler::fuer($k, $patient)), 'regeln' => $termin ? [] : Regeln::hinweise($k, $patient, $art)];
    }
}
