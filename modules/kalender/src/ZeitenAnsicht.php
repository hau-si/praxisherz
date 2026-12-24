<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einstellungen → Terminzeiten: je Terminart die Zeiten, darunter „Mehr zu dieser Terminart“ (mehr()). Jede Zeile dort hat ihr eigenes kleines Formular mit einem „Speichern“
 * und dem versteckten Feld „mehr“ = ihrer Kennung; damit steht sie nach dem Speichern wieder offen da (Aktionen::artSeite).
 */
final class ZeitenAnsicht extends Ansicht {
    private const SYMBOLE = ['kalender', 'thermometer', 'uhr', 'telefon', 'herz', 'puls', 'spritze', 'schutz', 'labor', 'lunge', 'reise', 'kind', 'schmerz', 'pflaster', 'waage', 'notiz'];

    /** $wahl = Kennung der gezeigten Terminart, „neu“ = neue anlegen; $mehr = offene Zeile. @return array{0:string, 1:string} Inhalt, Zustand */
    public static function bereich(\PraxisherzModul $k, array $arten, string $wahl, string $mehr): array {
        $art = null;
        foreach ($arten as $a) if ($a['kennung'] === $wahl) $art = $a;
        if ($wahl !== 'neu') $art ??= $arten[0] ?? null;
        $o = ($t = T2medSperre::hinweis()) !== '' ? TagAnsicht::t2med($t) : '';
        $o .= '<div class="vg-chips kal-arten">';
        foreach ($arten as $a) $o .= '<a class="vg-chip' . ($art && $a['kennung'] === $art['kennung'] ? ' on" aria-current="true' : '') . '" href="' . self::a('/einstellungen?art=' . $a['kennung']) . '#zeiten">' . self::ico((string)$a['symbol']) . self::h((string)$a['name']) . ((int)$a['aktiv'] ? '' : ' (aus)') . '</a>';
        $o .= '<a class="vg-chip' . ($art ? '' : ' on" aria-current="true') . '" href="' . self::a('/einstellungen?art=neu') . '#zeiten">' . self::ico('plus') . 'Neue Terminart</a></div>' . ($art ? self::art($k, $art, $mehr) : self::neu());
        $mit = array_values(array_filter($arten, static fn(array $a): bool => (int)$a['aktiv'] === 1 && self::wochenzahl($a) > 0));
        return [$o, match (count($mit)) { 0 => 'noch keine Zeiten', 1 => $mit[0]['name'] . ' ' . self::n(self::wochenzahl($mit[0]), 'Zeit', 'Zeiten') . ' in der Woche', default => count($mit) . ' Terminarten mit Zeiten' }];
    }

    /** Personen und Geräte. @return array{0:string, 1:string}|null null = Bereich noch nicht da */
    public static function personen(\PraxisherzModul $k): ?array { return null; }

    /** So viele Termine sind in einer gewöhnlichen Woche möglich. */
    private static function wochenzahl(array $a): int {
        $n = 0;
        foreach (Terminarten::zeiten((string)$a['kennung']) as $zeit) foreach ($zeit as [$von, $bis]) if ($bis - $von >= (int)$a['dauer']) $n += intdiv($bis - $von - (int)$a['dauer'], max(5, (int)$a['takt'])) + 1;
        return $n;
    }

    private static function art(\PraxisherzModul $k, array $a, string $mehr): string {
        $art = (string)$a['kennung'];
        $z = '<h3>Zeiten je Wochentag</h3><p class="muted">Uhrzeiten wie „8-9“ oder „10-11, 15-16:30“. Leer = an diesem Tag keine Termine.</p><div class="kal-wotage">';
        foreach (Terminarten::zeiten($art) as $tag => $zeit) $z .= '<label><span>' . Zeit::TAGE[$tag] . '</span><input name="zeit[' . $tag . ']" value="' . self::h(Zeit::zeitraeumeText($zeit)) . '" placeholder="keine Termine" autocomplete="off"></label>';
        $z .= '<label><span>Höchstens je Zeitraum</span><input name="hoechstens" inputmode="numeric" maxlength="3" value="' . Terminarten::hoechstens($art) . '" placeholder="so viele wie passen"></label></div><button class="primary">Zeiten speichern</button>';
        $aus = Terminarten::ausserhalb(Oeffnung::paket($k), $art);
        // Bei nur einer Terminart steht die Zahl schon rechts an der Überschrift
        $n = count(Terminarten::liste(false)) > 1 || !(int)$a['aktiv'] ? self::wochenzahl($a) : 0;
        return '<p class="kal-artkopf">' . self::ico((string)$a['symbol']) . '<strong>' . self::h((string)$a['name']) . '</strong> <span class="muted">' . (int)$a['dauer'] . ' Minuten' . ($n ? ' · ' . self::n($n, 'Zeit', 'Zeiten') . ' in der Woche' : '') . '</span></p>'
            . ($aus ? '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>Außerhalb der Sprechzeiten: ' . self::h(implode(', ', $aus)) . '. Das ist erlaubt, bitte nur prüfen.</div></div>' : '')
            . self::form('zeiten-speichern', ['art' => $art], $z, 'kal-einst kal-schmal')
            . '<p class="muted">Urlaub, Feiertage und geschlossene Stunden aus Praxis → Öffnungszeiten gelten von selbst. Schon vergebene Termine behalten Uhrzeit und Länge.</p>'
            . self::mehr(self::zeilen($a), $mehr);
    }

    /** „Mehr zu dieser Terminart“ in fester Reihenfolge (docs: acht Zeilen, keine weitere). Zeilen ohne Inhalt stehen nicht da. @return list<array{id:string, name:string, wert:string, inhalt:string}> */
    private static function zeilen(array $a): array {
        $art = (string)$a['kennung']; $l = (int)$a['luft'];
        $feld = static fn(string $id, string $inhalt): string => self::form('art-speichern', ['art' => $art, 'mehr' => $id], $inhalt . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal');
        $aendern = ErinnerungAnsicht::aendern($a);
        // Der Akuttermin hat seine Einstellungen unter „Online buchen“
        if ($aendern !== '' && $art === Online::art()) $aendern = '<p><a href="#online">Einstellungen des Akuttermins</a></p>';
        return [
            ['id' => 'name', 'name' => 'Name, Dauer und Hinweise', 'wert' => (int)$a['dauer'] . ' Minuten' . ((int)$a['aktiv'] ? '' : ', ausgeschaltet'), 'inhalt' => $feld('name', self::felder($a, ErinnerungAnsicht::vorbereitung($a) . BuchungAnsicht::anruf($a))
                . '<label>Vergeben<select name="aktiv"><option value="1"' . ((int)$a['aktiv'] ? ' selected' : '') . '>ja, wird vergeben</option><option value=""' . ((int)$a['aktiv'] ? '' : ' selected') . '>nein, ausgeschaltet</option></select></label>')],
            ['id' => 'luft', 'name' => 'Pausen und Luft', 'wert' => $l ? 'Luft nach je ' . $l . ' Terminen' : 'keine Luft', 'inhalt' => $feld('luft', self::luft($a))],
            ['id' => 'absagen', 'name' => 'Online buchen und absagen', 'wert' => $aendern !== '' ? ErinnerungAnsicht::aendernWert($a) : '', 'inhalt' => $aendern],
        ];
    }

    /** Zeilen zum Aufklappen: links der Name, rechts grau der Wert, darin ein Formular mit einem „Speichern“. $offen = Kennung der offenen Zeile. @param list<array{id:string, name:string, wert:string, inhalt:string}> $zeilen */
    public static function mehr(array $zeilen, string $offen = '', string $titel = 'Mehr zu dieser Terminart'): string {
        $o = '';
        foreach ($zeilen as $z) if ($z['inhalt'] !== '') $o .= '<details class="kal-mehr" id="' . $z['id'] . '"' . ($z['id'] === $offen ? ' open' : '') . '><summary><strong>' . self::h($z['name']) . '</strong><span class="muted">' . self::h($z['wert']) . '</span></summary><div>' . $z['inhalt'] . '</div></details>';
        return $o === '' ? '' : '<div class="kal-mehrliste">' . ($titel !== '' ? '<h3>' . self::h($titel) . '</h3>' : '') . $o . '</div>';
    }

    /** „Luft lassen“: Schalter mit Zahl, darunter gleich, welche Zeiten das wären. */
    private static function luft(array $a): string {
        $an = (int)$a['luft'];
        $raeume = [];
        foreach (Terminarten::zeiten((string)$a['kennung']) as $zeiten) foreach ($zeiten as [$von, $bis]) $raeume["$von-$bis"] = [$von, $bis];
        $texte = '';
        for ($n = Terminarten::LUFT_MIN; $n <= Terminarten::LUFT_MAX; $n++) {
            $satz = [];
            foreach (array_slice($raeume, 0, 4) as [$von, $bis]) {
                $l = Frei::luftZeiten(['luft' => $n] + $a, $von, $bis);
                $satz[] = Zeit::uhr($von) . '–' . Zeit::uhr($bis) . ' Uhr: ' . self::n($l['zahl'], 'Zeit', 'Zeiten') . ', ' . ($l['luft'] ? count($l['luft']) . ' davon Luft (' . implode(', ', $l['luft']) . ')' : 'keine Luft, dafür ist der Zeitraum zu kurz') . '.';
            }
            $texte .= '<span data-kal-luft-text="' . $n . '"' . ($n === ($an ?: 5) ? '' : ' hidden') . '>' . implode('<br>', $satz) . '</span>';
        }
        return '<div class="kal-luft"><label class="check"><input type="checkbox" name="luft_an" value="1"' . ($an ? ' checked' : '') . '> Luft lassen</label><div class="kal-luft-innen"><label class="kal-luft-zahl">Nach je <input type="number" name="luft" min="' . Terminarten::LUFT_MIN . '" max="' . Terminarten::LUFT_MAX . '" value="' . ($an ?: 5) . '" aria-label="Zahl der Termine" data-kal-luft> Terminen eine Zeit frei lassen</label>'
            . ($raeume ? '<p>' . $texte . '</p>' : '') . '<p class="muted">Diese Zeiten schlägt der Kalender nie vor, und sie gehen nie online. Sie können sie jederzeit selbst vergeben.</p></div></div>';
    }

    /** Name, Dauer und Hinweise; $dazu = weitere Felder darunter (fertiges HTML) */
    private static function felder(array $a, string $dazu = ''): string {
        $sym = '';
        foreach (array_unique([(string)$a['symbol'], ...self::SYMBOLE]) as $s) $sym .= '<label title="' . $s . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $a['symbol'] ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
        $farben = '';
        for ($i = 1; $i <= 20; $i++) $farben .= '<label class="pf-' . $i . '"><input type="radio" name="farbe" value="' . $i . '"' . ($i === (int)$a['farbe'] ? ' checked' : '') . ' aria-label="Farbe ' . $i . '"></label>';
        return '<label>Name<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="' . Terminarten::DAUER_MIN . '" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . (int)$a['dauer'] . '" required></label>'
            . '<label>Hinweis in der SMS <small class="muted">freiwillig, ohne den Grund des Termins</small><input name="hinweis" maxlength="120" value="' . self::h((string)$a['hinweis']) . '"></label>'
            . $dazu . '<details class="kal-aussehen"><summary>Farbe und Symbol</summary><div class="kal-farben" role="group" aria-label="Farbe">' . $farben . '</div><div class="kal-symbole" role="group" aria-label="Symbol">' . $sym . '</div></details>';
    }

    private static function neu(): string {
        return self::form('art-speichern', ['art' => ''], '<h3>Neue Terminart</h3><p class="muted">Die Zeiten tragen Sie im nächsten Schritt ein.</p>' . self::felder(['name' => '', 'dauer' => 15, 'hinweis' => '', 'farbe' => 2, 'symbol' => 'kalender']) . '<button class="primary">Anlegen</button>', 'kal-schmal kal-einst');
    }
}
