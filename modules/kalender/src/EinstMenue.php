<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen → Am Telefon buchen (Akuttermin): Zustand mit Notschalter, ein Haken, ein Knopf. Mehr gibt es nicht; Minuten vorher und Anteil stehen bei „Online buchen“, die Ansagen im Telefon. */
final class EinstMenue extends Ansicht {
    /** @return array{0:string, 1:string}|null Inhalt, Zustand; null = Bereich gibt es nicht */
    public static function bereich(\PraxisherzModul $k): ?array {
        $a = Terminarten::eine(Menue::art());
        if (!$a) return null;
        $an = Menue::eingeschaltet();
        $wert = !$an ? 'Aus' : (Menue::halt() ? 'Angehalten' : 'An');
        $o = TagAnsicht::menueZustand($k) . '<p><strong>' . self::h(Menue::name()) . ':</strong> Wer krank ist, drückt nach „Termin“ die 1, wählt eine freie Zeit und spricht seinen Namen auf Band. Bestätigt wird per SMS. Ihr Team hört die Aufnahme an und ordnet den Patienten zu.</p>'
            . '<p class="muted">Alle anderen Terminwünsche bleiben Anliegen im Telefon.</p>';
        $hinweis = static fn(string $text): string => '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . $text . '</div></div>';
        if (($grund = Menue::geht()) !== '') return [$o . ($an ? self::form('menue-speichern', [], '<button class="secondary" name="telefon" value="0">Ausschalten</button>') : $hinweis(self::h($grund))), $wert];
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
}
