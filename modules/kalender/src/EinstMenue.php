<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einstellungen → Am Telefon buchen: Zustand mit Notschalter, so klingt das Menü, Akuttermin mit einem Haken und einem Knopf (Minuten vorher und Anteil stehen bei „Online buchen“, die Ansagen im Telefon),
 * darunter je weiterer eingeschalteter Terminart eine Zeile. Ein- und ausgeschaltet werden sie mit einem Klick oben in der Liste der Terminarten (ArtenListe).
 */
final class EinstMenue extends Ansicht {
    /** @return array{0:string, 1:string}|null Inhalt, Zustand; null = Bereich gibt es nicht */
    public static function bereich(\PraxisherzModul $k): ?array {
        $a = Terminarten::eine(Menue::art());
        if (!$a) return null;
        [$o, $wert] = self::akut($k, $a);
        $zahl = Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE telefon = 1');
        return [TagAnsicht::menueZustand($k) . self::klang() . $o . self::weitere(), !$zahl ? 'Aus' : (Menue::halt() ? 'Angehalten' : ($zahl === 1 && $wert === 'An' ? 'An' : self::n($zahl, 'Terminart', 'Terminarten')))];
    }

    /** @return array{0:string, 1:string} Inhalt, An oder Aus */
    private static function akut(\PraxisherzModul $k, array $a): array {
        $an = Menue::eingeschaltet(Menue::art());
        $wert = $an ? 'An' : 'Aus';
        $o = '<p><strong>' . self::h((string)$a['name']) . ':</strong> ' . ($an ? 'Wer' : 'Am Telefon ausgeschaltet. Eingeschaltet gilt: Wer') . ' krank ist, drückt nach „Termin“ die 1, wählt eine freie Zeit und spricht seinen Namen auf Band. Bestätigt wird per SMS. Ihr Team hört die Aufnahme an und ordnet den Patienten zu.</p>'
            . '<p class="muted">Terminwünsche, die Sie hier nicht einschalten, bleiben Anliegen im Telefon.</p>';
        $hinweis = static fn(string $text): string => '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . $text . '</div></div>';
        if (($grund = Menue::geht((string)$a['kennung'])) !== '') return [$o . ($an ? self::form('menue-speichern', [], '<button class="secondary" name="telefon" value="0">Ausschalten</button>') : $hinweis(self::h($grund))), $wert];
        $paket = Oeffnung::paket($k);
        $art = (string)$a['kennung'];
        $haken = T2medSperre::bestaetigt($art); $neu = T2medSperre::unbestaetigt($art, $paket);
        $zeiten = self::h(Terminarten::zeitenText($art));
        $klar = $an && $haken && $neu === '';                  // läuft, alles bestätigt: nur noch auszuschalten
        $ansagen = TagAnsicht::telefonZiel($k, 'ablauf');
        $o .= self::form('menue-speichern', [], ($klar ? '<p>In T2med gesperrt: <strong>' . $zeiten . '</strong>'
                : '<label class="check"><input type="checkbox" name="gesperrt" value="1"' . ($haken && $neu === '' ? ' checked' : '') . '><span>Diese Zeiten sind in T2med gesperrt: <strong>' . $zeiten . '</strong>. Sonst gibt es Termine doppelt.')
                . ($haken ? ($klar ? '<br>' : '') . '<small class="muted">Bestätigt am ' . Zeit::datum(Zeit::tagVon($haken['zeit'])) . substr(Zeit::tagVon($haken['zeit']), 0, 4) . ', ' . Zeit::uhrVon($haken['zeit']) . ($haken['name'] !== '' ? ' von ' . self::h($haken['name']) : '') . '</small>' : '') . ($klar ? '</p>' : '</span></label>')
                . '<div class="row-buttons">' . ($klar ? '' : '<button class="primary" name="telefon" value="1">' . ($an ? 'Speichern' : 'Einschalten') . '</button>') . ($an ? '<button class="secondary" name="telefon" value="0">Ausschalten</button>' : '') . ($ansagen !== '' ? '<a class="button secondary" href="' . self::h($ansagen) . '">Ablauf anhören</a>' : '') . '</div>', 'kal-online-form');
        if ($b = MenueAngebot::beispiel($a, $paket)) $o .= $b['telefon'] < 1
            ? $hinweis(Zeit::nah($b['tag']) . ' ' . self::n($b['zahl'], 'Zeit', 'Zeiten') . ': Für das Telefon bleibt nichts übrig. ' . ($b['online'] ? 'Wählen Sie bei der <a href="#online">Homepage</a> einen kleineren Anteil.' : 'Zwei Zeiten am Tag gehören immer Ihrem Team.'))
            : '<p class="kal-anteil">' . Zeit::nah($b['tag']) . ' ' . self::n($b['zahl'], 'Zeit', 'Zeiten') . ': ' . implode(', ', array_filter([$b['online'] ? $b['online'] . ' online' : '', $b['luft'] ? $b['luft'] . ' Luft' : '', $b['team'] . ($b['team'] === 1 ? ' bleibt' : ' bleiben') . ' fürs Team', '<strong>' . $b['telefon'] . ' am Telefon</strong>'])) . '. Gebucht wird bis ' . (int)$a['vorlauf_min'] . ' Minuten vorher, wie online.</p>';
        return [$o, $wert];
    }

    /** So klingt die Auswahl, sobald eine weitere Terminart dabei ist; '' = es bleibt bei der Frage „Sind Sie akut krank?“ */
    private static function klang(): string {
        $arten = Menue::arten();
        if (!array_filter($arten, OnlineArten::istWeitere(...))) return '';
        if (count($arten) === 1) $satz = 'Möchten Sie einen Termin für: ' . Menue::ansagename($arten[0]) . '. Dann drücken Sie die 1. Für alles andere die 2.';
        else {
            $satz = 'Welchen Termin möchten Sie?';
            foreach ($arten as $i => $a) $satz .= ' ' . (OnlineArten::istWeitere($a) ? Menue::ansagename($a) : 'Sie sind akut krank') . ': die ' . ($i + 1) . '.';
            $satz .= ' Für alles andere: die ' . (count($arten) + 1) . '.';
        }
        return '<h3>So klingt es am Telefon</h3><blockquote class="kal-wortlaut">„' . self::h($satz) . '“<small class="muted">Nur geänderte Sätze werden neu gesprochen.</small></blockquote>';
    }

    /** Je weiterer eingeschalteter Terminart: Name in der Ansage, wie weit voraus, bis wann vorher */
    private static function weitere(): string {
        $o = '';
        foreach (Terminarten::liste() as $a) {
            // Ist der Name zu lang, steht hier das Feld dafür, bevor sie eingeschaltet ist
            if (!OnlineArten::istWeitere($a) || (!(int)$a['telefon'] && mb_strlen(Menue::ansagename($a)) <= Menue::NAME_MAX)) continue;
            $tage = $min = '';
            foreach (Menue::TAGE as $w => $t) $tage .= '<option value="' . $w . '"' . ($w === (int)$a['telefon_tage'] ? ' selected' : '') . '>' . $t . '</option>';
            foreach (OnlineArten::SPAETESTENS as $w => $t) $min .= '<option value="' . $w . '"' . ($w === (int)$a['telefon_min'] ? ' selected' : '') . '>' . $t . '</option>';
            $o .= '<details class="kal-mehr" id="tel-' . $a['kennung'] . '"><summary><strong>' . self::h((string)$a['name']) . '</strong><span class="muted">' . ((int)$a['telefon'] ? Menue::TAGE[(int)$a['telefon_tage']] ?? '' : 'aus') . '</span></summary><div>'
                . self::form('menue-speichern', ['art' => $a['kennung'], 'telefon' => (int)$a['telefon']], '<label>Name in der Ansage<input name="telefon_name" maxlength="' . Menue::NAME_MAX . '" value="' . self::h((string)$a['telefon_name']) . '" placeholder="' . self::h((string)$a['name']) . '"></label>'
                    . '<div class="form-zwei"><label>Buchbar<select name="telefon_tage">' . $tage . '</select></label><label>Spätestens<select name="telefon_min">' . $min . '</select></label></div><button class="secondary">Speichern</button>', 'kal-einst kal-schmal') . '</div></details>';
        }
        return '<h3 class="kal-unterteil">Weitere Terminarten</h3>' . ($o !== '' ? '<div class="kal-mehrliste">' . $o . '</div>' : '') . '<p class="muted">Ein- und ausschalten: <a href="#zeiten">Liste der Terminarten</a>, höchstens vier zusammen. Angeboten werden die nächsten freien Zeiten an drei verschiedenen Tagen; zwei am Tag bleiben immer Ihrem Team.</p>';
    }
}
