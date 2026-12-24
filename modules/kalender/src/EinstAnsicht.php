<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen: Terminarten mit Zeiten und Dauer, Anlässe, Aufbewahrung. */
final class EinstAnsicht extends Ansicht {
    private const SYMBOLE = ['kalender', 'thermometer', 'uhr', 'telefon', 'herz', 'puls', 'spritze', 'schutz', 'labor', 'lunge', 'reise', 'kind', 'schmerz', 'pflaster', 'waage', 'notiz'];
    private const ANLASS_SYMBOLE = ['notiz', 'thermometer', 'lunge', 'magen', 'schmerz', 'tropfen', 'puls', 'pflaster', 'tablette', 'spritze', 'virus', 'kind', 'info'];

    /** $wahl = Kennung der gezeigten Terminart, „neu“ = neue anlegen */
    public static function seite(\PraxisherzModul $k, string $wahl): string {
        $arten = Terminarten::liste(false);
        $art = null;
        foreach ($arten as $a) if ($a['kennung'] === $wahl) $art = $a;
        if ($wahl !== 'neu') $art ??= $arten[0] ?? null;
        $o = '<div data-einst><details class="fold" id="zeiten" data-symbol="kalender" open><summary><h2>Terminzeiten</h2></summary>';
        if (($t = Terminarten::t2medHinweis()) !== '') $o .= TagAnsicht::t2med($t);
        $o .= '<div class="vg-chips kal-arten">';
        foreach ($arten as $a) $o .= '<a class="vg-chip' . ($art && $a['kennung'] === $art['kennung'] ? ' on" aria-current="true' : '') . '" href="' . self::a('/einstellungen?art=' . $a['kennung']) . '#zeiten">' . self::ico((string)$a['symbol']) . self::h((string)$a['name']) . ((int)$a['aktiv'] ? '' : ' (aus)') . '</a>';
        $o .= '<a class="vg-chip' . ($art ? '' : ' on" aria-current="true') . '" href="' . self::a('/einstellungen?art=neu') . '#zeiten">' . self::ico('plus') . 'Neue Terminart</a></div>' . ($art ? self::art($k, $art) : self::neu()) . '</details>';
        return $o . self::anlaesse($arten)
            . '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><p>Vergangene Termine werden mit Patient, Anlass und Verlauf von selbst gelöscht. In der Akte in T2med steht davon nichts.</p>'
            . self::form('aufbewahrung', [], '<label>Löschen nach Tagen<input type="number" name="tage" min="1" max="' . Pflege::TAGE_MAX . '" value="' . Pflege::tage() . '"></label><button>Speichern</button>', 'kal-schmal') . '</details></div>';
    }

    private static function art(\PraxisherzModul $k, array $a): string {
        $art = (string)$a['kennung'];
        $z = '<h3>Zeiten je Wochentag</h3><p class="muted">Uhrzeiten wie „8-9“ oder „10-11, 15-16:30“. Leer = an diesem Tag keine Termine.</p><div class="kal-wotage">';
        foreach (Terminarten::zeiten($art) as $tag => $zeit) $z .= '<label><span>' . Zeit::TAGE[$tag] . '</span><input name="zeit[' . $tag . ']" value="' . self::h(Zeit::zeitraeumeText($zeit)) . '" placeholder="keine Termine" autocomplete="off"></label>';
        $z .= '<label><span>Höchstens je Zeitraum</span><input name="hoechstens" inputmode="numeric" maxlength="3" value="' . Terminarten::hoechstens($art) . '" placeholder="so viele wie passen"></label></div><button class="primary">Zeiten speichern</button>';
        $aus = Terminarten::ausserhalb(Oeffnung::paket($k), $art);
        $n = 0;
        foreach (Terminarten::zeiten($art) as $zeit) foreach ($zeit as [$von, $bis]) if ($bis - $von >= (int)$a['dauer']) $n += intdiv($bis - $von - (int)$a['dauer'], max(5, (int)$a['takt'])) + 1;
        return ($aus ? '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>Außerhalb der Sprechzeiten: ' . self::h(implode(', ', $aus)) . '. Das ist erlaubt, bitte nur prüfen.</div></div>' : '')
            . '<div class="form-zwei kal-einst">' . self::form('zeiten-speichern', ['art' => $art], $z, 'box') . self::form('art-speichern', ['art' => $art], '<h3>' . self::h((string)$a['name']) . '</h3><p class="muted">' . ($n ? 'Zurzeit ' . self::n($n, 'Termin', 'Termine') . ' in der Woche möglich.' : 'Noch keine Zeiten eingetragen.') . '</p>'
                . self::felder($a) . '<label>Vergeben<select name="aktiv"><option value="1"' . ((int)$a['aktiv'] ? ' selected' : '') . '>ja, wird vergeben</option><option value=""' . ((int)$a['aktiv'] ? '' : ' selected') . '>nein, ausgeschaltet</option></select></label><button class="secondary">Speichern</button>', 'box') . '</div>'
            . '<p class="muted">Urlaub, Feiertage und geschlossene Stunden aus Praxis → Öffnungszeiten gelten von selbst. Schon vergebene Termine behalten Uhrzeit und Länge.</p>';
    }

    private static function felder(array $a): string {
        $sym = '';
        foreach (array_unique([(string)$a['symbol'], ...self::SYMBOLE]) as $s) $sym .= '<label title="' . $s . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $a['symbol'] ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
        $farben = '';
        for ($i = 1; $i <= 20; $i++) $farben .= '<label class="pf-' . $i . '"><input type="radio" name="farbe" value="' . $i . '"' . ($i === (int)$a['farbe'] ? ' checked' : '') . ' aria-label="Farbe ' . $i . '"></label>';
        return '<label>Name<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="' . Terminarten::DAUER_MIN . '" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . (int)$a['dauer'] . '" required></label>'
            . '<label>Hinweis in der SMS <small class="muted">freiwillig, ohne den Grund des Termins</small><input name="hinweis" maxlength="120" value="' . self::h((string)$a['hinweis']) . '"></label>'
            . '<details class="kal-aussehen"><summary>Farbe und Symbol</summary><div class="kal-farben" role="group" aria-label="Farbe">' . $farben . '</div><div class="kal-symbole" role="group" aria-label="Symbol">' . $sym . '</div></details>';
    }

    private static function neu(): string {
        return self::form('art-speichern', ['art' => ''], '<h3>Neue Terminart</h3><p class="muted">Die Zeiten tragen Sie im nächsten Schritt ein.</p>' . self::felder(['name' => '', 'dauer' => 15, 'hinweis' => '', 'farbe' => 2, 'symbol' => 'kalender']) . '<button class="primary">Anlegen</button>', 'kal-schmal kal-einst');
    }

    /** @param list<array<string,mixed>> $arten */
    private static function anlaesse(array $arten): string {
        $wahl = static function (?string $da) use ($arten): string {
            if (count($arten) < 2 && $da === null) return '';
            $o = '<select name="terminart" aria-label="Gilt für"><option value="">alle Terminarten</option>';
            foreach ($arten as $a) $o .= '<option value="' . $a['kennung'] . '"' . ($a['kennung'] === $da ? ' selected' : '') . '>' . self::h((string)$a['name']) . '</option>';
            return $o . '</select>';
        };
        $symbol = static function (string $da): string {
            $o = '<span class="kal-symbole klein" role="group" aria-label="Symbol">';
            foreach (array_unique([$da, ...self::ANLASS_SYMBOLE]) as $s) $o .= '<label title="' . self::h($s) . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $da ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
            return $o . '</span>';
        };
        $o = '<details class="fold" id="anlaesse" data-symbol="liste"><summary><h2>Anlässe</h2></summary><p>Gründe zum Antippen beim Vergeben. Sie stehen nur in der Praxis, nie in der SMS.</p><ul class="kal-anlaesse">';
        foreach (Terminarten::anliegen('', false) as $a) {
            $id = (int)$a['id'];
            $werte = ['id' => $id, 'name' => (string)$a['name'], 'symbol' => (string)$a['symbol'], 'terminart' => (string)$a['terminart'], 'pos' => (int)$a['pos']];
            $o .= '<li>' . self::ico((string)$a['symbol']) . '<details class="kal-anlass"><summary>' . self::h((string)$a['name']) . '</summary>' . self::form('anlass-speichern', ['id' => $id, 'aktiv' => (int)$a['aktiv']], '<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required aria-label="Anlass">' . $wahl($a['terminart'] === null ? null : (string)$a['terminart'])
                . '<label>Reihenfolge<input type="number" name="pos" min="0" max="999" value="' . (int)$a['pos'] . '"></label>' . $symbol((string)$a['symbol']) . '<button>Speichern</button>') . '</details>'
                . self::form('anlass-speichern', $werte + ['aktiv' => (int)$a['aktiv'] ? 0 : 1], '<button class="schalter' . ((int)$a['aktiv'] ? ' an' : '') . '" title="' . ((int)$a['aktiv'] ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . self::h((string)$a['name']) . ((int)$a['aktiv'] ? ' ausschalten' : ' einschalten') . '"></button>')
                . self::form('anlass-loeschen', ['id' => $id], '<button class="ib rot" title="Anlass löschen" aria-label="Anlass löschen" data-loeschen="Anlass löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</li>';
        }
        return $o . '</ul>' . self::form('anlass-speichern', ['id' => 0, 'pos' => 99], '<h3>Neuer Anlass</h3><input name="name" maxlength="60" required aria-label="Neuer Anlass">' . (count($arten) > 1 ? $wahl('') : '') . $symbol('notiz') . '<button>Hinzufügen</button>', 'kal-anlass-neu') . '</details>';
    }
}
