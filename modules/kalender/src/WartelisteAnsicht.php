<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Warteliste (Klasse Warteliste): Knopf oben auf jeder Seite, Feld unter „Termin vergeben“, Marke am Termin, Einstellung. Die Seite selbst baut WartelisteTabelle. */
final class WartelisteAnsicht extends Ansicht {
    /** Knopf oben auf jeder Seite? Auch ausgeschaltet, solange noch jemand darauf steht. */
    public static function zeigen(): bool { return Warteliste::an() || array_sum(Warteliste::zahlen()) > 0; }
    /** Zahl am Knopf: alle, die warten oder ein Angebot haben */
    public static function zahl(): string { return ($n = array_sum(Warteliste::zahlen())) ? '<span class="zaehler leise">' . $n . '</span>' : ''; }

    /** Unter „Termin vergeben“: vormerken, wenn keine Zeit passt. '' = ausgeschaltet */
    public static function vormerken(array $art): string {
        if (!Warteliste::an()) return '';
        $bis = $tage = $h = '';
        foreach (WartelisteFrist::BIS as $t => $text) $bis .= self::chip('radio', 'warte_bis', (string)$t, $text, $t === WartelisteFrist::vorwahl($art), ' form="kal-form"');
        foreach (array_slice(array_keys(Zeit::TAGE), 0, 5) as $i => $t) $tage .= self::chip('checkbox', 'warte_tage[]', (string)($i + 1), ucfirst((string)$t), false, ' form="kal-form"');
        foreach (['' => 'egal', 'vm' => 'vormittags', 'nm' => 'nachmittags'] as $w => $text) $h .= self::chip('radio', 'warte_haelfte', $w, $text, $w === '', ' form="kal-form"');
        return '<details class="kal-selbst kal-warte-neu" id="warteliste"><summary class="button secondary mit-icon">' . self::ico('uhr') . 'Auf die Warteliste</summary><div>'
            . '<h3>Auf die Warteliste: ' . self::h((string)$art['name']) . '</h3><h4>Wartet höchstens</h4><div class="vg-chips" role="group" aria-label="Wartet höchstens">' . $bis . '</div><p class="muted">Nach 6 Monaten fragt Praxisherz einmal nach: „Noch aktuell?“ Es verschwindet niemand unbemerkt.</p>'
            . '<label class="kal-warte-ab">Frühestens ab<input type="date" name="warte_ab" min="' . Zeit::heute() . '" form="kal-form"><small class="muted">leer: sofort</small></label>'
            . '<h4>Wann passt es?</h4><div class="vg-chips" role="group" aria-label="Tageszeit">' . $h . '</div><div class="vg-chips" role="group" aria-label="Wochentage">' . $tage . '</div><p class="muted">Kein Tag angetippt: alle Tage passen.</p>'
            . '<label>Notiz <small class="muted">freiwillig</small><input name="warte_notiz" maxlength="200" autocomplete="off" form="kal-form"></label>'
            . '<button class="primary mit-icon" form="kal-form" name="aktion" value="warte-neu" formnovalidate>' . self::ico('uhr') . '<span>Vormerken</span></button></div></details>';
    }

    /** Marke am Termin: „Angebot bis 12:00“ mit Weg zur Warteliste */
    public static function marke(int $termin): string { return ($bis = Warteliste::bisFuer($termin)) ? ' <a class="tag warn" href="' . self::a('/warteliste') . '">Angebot bis ' . Zeit::uhrVon($bis) . '</a>' : ''; }

    /** Abschnitt unter „Erinnerung und SMS“ */
    public static function einstellung(\PraxisherzModul $k): string {
        $modus = Warteliste::modus(); $w = $f = '';
        foreach (Warteliste::MODI as $m => $text) $w .= self::chip('radio', 'modus', $m, $text, $m === $modus);
        foreach (Warteliste::FRISTEN as $m => $text) $f .= '<option value="' . $m . '"' . ($m === Warteliste::frist() ? ' selected' : '') . '>' . $text . '</option>';
        $morgen = (int)Zeit::punkt(Zeit::plus(Zeit::heute(), 1), 630);
        $text = Warteliste::text($k, $morgen, (int)Zeit::punkt(Zeit::heute(), 720));
        return self::form('warte-einstellen', [], '<h3>Warteliste ' . \PraxisherzModul::hilfe('Wer gern früher käme, wird unter „Termin vergeben“ mit seinen Wunschzeiten vorgemerkt. Ein Angebot hält die Zeit bis zur Frist frei. Meldet sich der Patient nicht, wird sie wieder frei und der nächste ist dran.') . '</h3>'
            . '<div class="vg-chips" role="group" aria-label="Warteliste">' . $w . '</div>' . ($modus === '' ? '<input type="hidden" name="frist" value="' . Warteliste::frist() . '">' : '<label>Ein Angebot gilt<select name="frist">' . $f . '</select></label>' . self::wortlaut($text, mb_strlen($text))
            . ($modus === 'selbst' ? '<p class="muted">Verschickt wird nur, solange die Praxis bis zum Ende der Frist offen ist, und höchstens ' . Warteliste::VERSUCHE . ' Angebote je Patient.</p>' : '')) . '<button>Speichern</button>', 'kal-einst', ' id="warteliste"');
    }
}
