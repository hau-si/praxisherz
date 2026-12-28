<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen → Online buchen (Akuttermin): Zustand mit Notschalter, was hinausgeht, die beiden Haken; darunter „Wenn Patienten absagen oder verschieben“. */
final class EinstOnline extends Ansicht {
    private static function gesetzt(?array $h): string { return $h ? '<small class="muted">Bestätigt am ' . Zeit::datum(Zeit::tagVon($h['zeit'])) . substr(Zeit::tagVon($h['zeit']), 0, 4) . ', ' . Zeit::uhrVon($h['zeit']) . ' von ' . self::h($h['name']) . '</small>' : ''; }

    /** Zustand rechts am Bereich und an der Zeile „Online buchen und absagen“ des Akuttermins */
    public static function wert(): string {
        if (!(int)(Terminarten::eine(Online::art())['online'] ?? 0)) return 'Aus';
        return Online::halt() ? 'Angehalten' : 'An · ' . self::n(Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten' AND beginn > CAST(? AS INTEGER)", [Zeit::jetzt()]), 'Zeit', 'Zeiten') . ' angeboten';
    }

    /** @return array{0:string, 1:string}|null Inhalt, Zustand; null = Bereich gibt es nicht */
    public static function bereich(\PraxisherzModul $k, string $mehr = ''): ?array {
        $a = Terminarten::eine(Online::art());
        if (!$a) return null;
        $art = (string)$a['kennung']; $an = (int)$a['online'] === 1;
        $o = TagAnsicht::online($k)
            . '<p>Patienten buchen ' . self::h((string)$a['name']) . 'e selbst auf Ihrer Homepage. Bestätigt wird per SMS, mit Link zum Absagen.' . (($weitere = BuchungAnsicht::weitere()) === '' ? ' Andere Terminarten kommen später.' : '') . '</p>';
        $h = Online::halt();
        $wert = self::wert();
        $aendern = ErinnerungAnsicht::aendern($a);
        $unten = ZeitenAnsicht::mehr([['id' => 'frage', 'name' => 'Frage vor der Buchung', 'wert' => BuchungAnsicht::frageWert($a), 'inhalt' => BuchungAnsicht::frage($a)],
            ['id' => 'aendern', 'name' => 'Wenn Patienten absagen oder verschieben', 'wert' => $aendern !== '' ? ErinnerungAnsicht::aendernWert($a) : '', 'inhalt' => $aendern]], $mehr, '') . $weitere;
        $weg = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND ende > ?", [Zeit::jetzt()]);
        if ($weg && ($h || in_array(Online::zustand($k)['art'], ['gelb', 'rot'], true))) $o .= '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>' . self::n($weg, 'Zeit gehört', 'Zeiten gehören') . ' noch der Homepage. Sobald sie antwortet, kommen sie von selbst zurück. Antwortet sie lange nicht, können Sie sie zurücknehmen. Kommt danach doch noch eine Buchung an, steht sie unter „Bitte klären“.</div>'
            . self::form('online-zuruecknehmen', [], '<button class="secondary small" data-frage="Zeiten zurücknehmen?">Zeiten zurücknehmen</button>', 'inline') . '</div>';
        if (!$an && ($grund = Online::geht($k, $art)) !== '') return [$o . '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($grund) . '</div></div>' . $unten, $wert];
        $tage = '<option value="0"' . ((int)$a['vorlauf_tage'] === 0 ? ' selected' : '') . '>heute und am nächsten Termintag</option>';
        for ($i = 1; $i <= Online::TAGE_MAX; $i++) $tage .= '<option value="' . $i . '"' . ((int)$a['vorlauf_tage'] === $i ? ' selected' : '') . '>' . ($i === 1 ? 'heute und morgen' : 'heute und die nächsten ' . $i . ' Tage') . '</option>';
        $b = Online::beispiel($a, Oeffnung::paket($k));
        $chips = $satz = '';
        foreach (Online::ANTEILE as $n => $text) {
            $da = (int)$a['homepage_anteil'] === $n;
            $chips .= self::chip('radio', 'homepage_anteil', (string)$n, $text, $da, ' data-kal-anteil');
            if ($b) $satz .= '<span data-kal-anteil-text="' . $n . '"' . ($da ? '' : ' hidden') . '>' . Zeit::nah($b['tag']) . ' ' . $b['zahl'] . ' Zeiten: <strong>' . $b['online'][$n] . ' online, ' . ($b['zahl'] - $b['online'][$n] - $b['luft']) . ' sofort für Sie' . ($b['luft'] ? ', ' . $b['luft'] . ' Luft' : '') . '.</strong></span>';
        }
        $neu = T2medSperre::unbestaetigt($art, Oeffnung::paket($k));
        $haken = T2medSperre::bestaetigt($art);
        $zeiten = implode(', ', array_filter(array_map(static fn(string $t, array $z): string => $z ? ucfirst($t) . ' ' . Zeit::zeitraeumeText($z) : '', array_keys($woche = Terminarten::zeiten($art)), $woche)));
        $w = Online::woerterHaken();
        return [$o . self::form('online-speichern', ['art' => $art], '<div class="form-zwei"><label>Buchbar<select name="vorlauf_tage">' . $tage . '</select></label><label>Spätestens so viele Minuten vorher<input type="number" name="vorlauf_min" min="5" max="240" value="' . (int)$a['vorlauf_min'] . '" required></label></div>'
            . '<h3>Wie viele Zeiten gehen online?</h3><div class="vg-chips" role="group" aria-label="Anteil">' . $chips . '</div>' . ($satz !== '' ? '<p class="kal-anteil">' . $satz . '</p>' : '') . BuchungAnsicht::laenger($a)
            . '<h3 id="freigabe">Zeiten für den nächsten Termintag gehen online</h3>' . self::freigabe($a)
            . '<h3>Bitte bestätigen</h3><label class="check"><input type="checkbox" name="gesperrt" value="1"' . ($haken && $neu === '' ? ' checked' : '') . '><span>Diese Zeiten sind in T2med gesperrt: <strong>' . self::h($zeiten) . '</strong>. Sonst gibt es Termine doppelt.' . self::gesetzt($haken) . '</span></label>'
            . ($an && $neu !== '' ? '<p class="error">Noch nicht online, bitte bestätigen: ' . self::h($neu) . '</p>' : '')
            . '<label class="check"><input type="checkbox" name="woerter" value="1"' . ($w ? ' checked' : '') . '><span>Die <a href="#woerter">Notfall- und Krisenwörter</a> sind ärztlich geprüft.' . self::gesetzt($w) . '</span></label>'
            . '<div class="row-buttons"><button class="primary" name="online" value="1">' . ($an ? 'Speichern' : 'Online-Buchung einschalten') . '</button>' . ($an ? '<button class="secondary" name="online" value="0">Ausschalten</button>' : '') . '</div>', 'kal-online-form') . $unten, $wert];
    }

    private static function freigabe(array $a): string {
        $o = '<div class="kal-freigabe" role="radiogroup" aria-labelledby="freigabe">';
        foreach (Online::FREIGABE as $wie => [$text, $uhr]) {
            $an = $a['freigabe'] === $wie;
            $o .= '<div><label class="check"><input type="radio" name="freigabe" value="' . $wie . '"' . ($an ? ' checked' : '') . '> ' . $text . '</label>'
                . ($uhr === null ? '' : '<input type="time" name="freigabe_' . $wie . '" step="300" required value="' . Zeit::uhr($an ? (int)$a['freigabe_uhr'] : $uhr) . '" aria-label="' . $text . '"> Uhr') . '</div>';
        }
        return $o . '</div><p class="muted">Neue Zeiten kommen damit immer zur selben Uhrzeit auf die Homepage, auch vor einem Wochenende oder Feiertag am Kalendertag davor. Was heute noch frei ist, bleibt online.<span class="kal-nur-morgen"> Weiter als bis zum nächsten Tag kann dann niemand online buchen.</span></p>';
    }
}
