<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminzeiten → „Besondere Wochen“: eine Tabelle für alle Terminarten, was am Quartalsanfang und -ende und vor und nach dem Praxisurlaub gilt. Sie zeigt und ändert dieselben Zeilen wie „Andere Zeiten“
 * der einzelnen Terminart (Zeitplaene), rechnet also nichts selbst. Ein Feld öffnet sein Formular unter der Tabelle (?wochen=<Terminart>.<Regel>).
 */
final class BesondereWochenAnsicht extends ZeitenAnsicht {
    /** Regel → Kopf der Spalte, in dieser Reihenfolge */
    private const SPALTEN = ['quartal_anfang' => 'Quartalsanfang', 'quartal_ende' => 'Quartalsende', 'vor_urlaub' => 'Vor dem Urlaub', 'nach_urlaub' => 'Nach dem Urlaub'];
    /** Regel → im Satz: „Blutabnahme“ vor dem Praxisurlaub */
    public const WANN = ['quartal_anfang' => 'am Quartalsanfang', 'quartal_ende' => 'am Quartalsende', 'vor_urlaub' => 'vor dem Praxisurlaub', 'nach_urlaub' => 'nach dem Praxisurlaub'];
    private const WIE = ['immer' => 'wie immer', 'keine' => 'keine Termine', 'andere' => 'andere Zeiten'];

    /** $offen = „<Terminart>.<Regel>“, '' = kein Feld offen; ohne eine Terminart mit eigenen Zeiten gibt es die Tabelle nicht */
    public static function html(array $arten, array $paket, string $offen): string {
        $arten = array_values(array_filter($arten, static fn(array $a): bool => (int)$a['aktiv'] === 1));
        if (!array_filter($arten, static fn(array $a): bool => Zeitplan::hatEigene((string)$a['kennung']))) return '';
        [$art, $regel] = explode('.', $offen . '.', 3);
        $kopf = $zeilen = $form = '';
        foreach (self::SPALTEN as $r => $name) $kopf .= '<th scope="col">' . $name . '<small>' . self::naechste($r, $paket) . '</small></th>';
        foreach ($arten as $a) {
            $k = (string)$a['kennung'];
            $da = array_column(array_filter(Zeitplan::plaene($k), static fn(array $p): bool => (int)$p['wochen'] > 0), null, 'regel');
            $zeilen .= '<tr><th scope="row">' . self::h((string)$a['name']) . '</th>';
            if (!Zeitplan::hatEigene($k) && !$da) { $zeilen .= '<td colspan="4" class="muted">erst <a href="' . self::a('/einstellungen?art=' . $k) . '#wann">Terminzeiten eintragen</a></td></tr>'; continue; }
            foreach (self::SPALTEN as $r => $name) {
                $auf = $k === $art && $r === $regel;
                $zeilen .= '<td>' . self::feld($a, $r, $da[$r] ?? null, $paket, $auf) . '</td>';
                if ($auf) $form = self::formularFeld($a, $r, $da[$r] ?? null, $paket);
            }
            $zeilen .= '</tr>';
        }
        // Eine einzige Terminart ohne besondere Wochen: Die Tabelle ist da, drängt sich aber nicht auf
        $zu = count($arten) === 1 && $form === '' && !array_filter(Zeitplan::plaene((string)$arten[0]['kennung']), static fn(array $p): bool => (int)$p['wochen'] > 0);
        return '<section class="kal-wochen" id="wochen">' . ($zu ? '<details class="kal-andere"><summary>Besondere Wochen <small class="muted">Quartalsanfang, Quartalsende, vor und nach dem Urlaub</small></summary>' : '<h3>Besondere Wochen</h3>') . '<p class="muted">Klicken Sie ein Feld an: wie immer, keine Termine oder andere Zeiten, und für wie viele Tage oder Wochen.</p>'
            . '<div class="kal-wochentafel" tabindex="0" role="region" aria-label="Besondere Wochen je Terminart"><table><thead><tr><td></td>' . $kopf . '</tr></thead><tbody>' . $zeilen . '</tbody></table></div>' . $form
            . '<p class="muted">Gezählt werden nur Wochen und Tage, an denen die Praxis geöffnet hat. Urlaub zählt ab einer ganzen Woche. Schon vergebene Termine bleiben und werden angezeigt. Treffen Urlaub und Quartal zusammen, gilt der Urlaub.</p>' . ($zu ? '</details>' : '') . '</section>';
    }

    /** „nächste: ab Mo 04.01.“, „nächste: bis Fr 12.02.“, für die Dauer von einer Woche */
    private static function naechste(string $regel, array $paket): string {
        $s = Kalendertage::naechstes($regel, 1, $paket);
        if (!$s) return str_starts_with($regel, 'quartal') ? '' : 'keiner eingetragen';
        [$von, $bis] = Kalendertage::praxisgrenzen($s, $paket);
        if ($s['von'] <= Zeit::heute()) return 'jetzt, bis ' . Zeit::kurz($bis);
        return 'nächste: ' . ($regel === 'vor_urlaub' ? 'bis ' . Zeit::kurz($bis) : 'ab ' . Zeit::kurz($von));
    }

    /** Ein Feld: Farbe und Wort sagen dasselbe. $p = Zeile dieser Regel, null = wie immer */
    private static function feld(array $a, string $regel, ?array $p, array $paket, bool $auf): string {
        [$text, $klasse, $klein] = ['wie immer', 'leer', ''];
        if ($p) {
            $x = (int)$p['wochen']; $tage = (int)$p['tage'];
            $n = array_sum(Zeitplan::moeglich($a, Zeitplan::je((int)$p['id'])));
            $sonst = array_sum(Zeitplan::moeglich($a, Zeitplan::je(Zeitplan::normal((string)$a['kennung'], Zeit::heute()))));
            $dauer = $tage ? self::n($tage, 'Tag', 'Tage') . ($regel === 'vor_urlaub' ? ' vorher' : '') : Kalendertage::dauer($x, 0);
            if ($n === 0) [$text, $klasse] = ['Keine, ' . $dauer, 'keine']; else [$text, $klasse, $klein] = [match ($n <=> $sonst) { 1 => 'Mehr Zeiten', -1 => 'Weniger Zeiten', default => 'Andere Zeiten' }, 'andere', $dauer];
        }
        $lang = $text . ($klein !== '' ? ', ' . $klein : '');
        if ($klein === Kalendertage::dauer(1, 0)) $klein = '';                                              // die übliche Dauer; steht im Hinweis und für Vorleser da
        $titel = $p ? Zeitplaene::naechstes($regel, (int)$p['wochen'], $paket, (int)$p['tage']) : '';
        return '<a class="kal-wochenfeld ' . $klasse . '" href="' . self::a('/einstellungen?wochen=' . $a['kennung'] . '.' . $regel) . '#woche"' . ($auf ? ' aria-current="true"' : '') . ($titel !== '' ? ' title="' . self::h($titel) . '"' : '')
            . ' aria-label="' . self::h($a['name'] . ' ' . self::WANN[$regel] . ': ' . $lang . '. Ändern') . '">' . $text . ($klein !== '' ? '<small>' . $klein . '</small>' : '') . '</a>';
    }

    /** Formular eines Feldes; „andere Zeiten“ ist mit der gewöhnlichen Woche vorbelegt */
    private static function formularFeld(array $a, string $regel, ?array $p, array $paket): string {
        $art = (string)$a['kennung'];
        $je = $p ? Zeitplan::je((int)$p['id']) : [];
        $leer = !array_filter(Zeitplan::vereint($je ?: [[]]));
        $wie = !$p ? 'immer' : ($leer ? 'keine' : 'andere');
        if ($leer) $je = Zeitplan::je(Zeitplan::normal($art, Zeit::heute()));
        $leute = isset($je[0]) ? [0 => ''] : array_intersect_key(Ressourcen::personen(), $je);
        $texte = array_map(static fn(array $w): array => array_map(Zeit::zeitraeumeText(...), $w), $je);
        $in = ['art' => $art, 'regel' => $regel, 'wie' => $wie, 'zeit' => $texte[0] ?? $texte] + self::dauerAngaben($p);
        $chips = '';
        foreach (self::WIE as $w => $text) $chips .= self::chip('radio', 'wie', $w, $text, $w === $wie);
        return '<div class="kal-neuezeit" id="woche"><h4>' . self::h($a['name'] . ' ' . self::WANN[$regel]) . '</h4>'
            . self::form('woche-speichern', ['art' => $art, 'regel' => $regel], '<div class="vg-chips" role="group" aria-label="Welche Termine gibt es dann?">' . $chips . '</div><div class="kal-wochendauer">' . self::dauerFelder($regel, $in) . '</div>'
                . '<div class="kal-wochenzeiten">' . self::tageFelder($texte, $leute) . '</div></div>'
                . '<div class="kal-probe" data-kal-probetext="wochen" aria-live="polite">' . self::satz($in, $paket) . '</div>'
                . '<div class="row-buttons"><button class="primary">Speichern</button><a class="button secondary" href="' . self::a('/einstellungen') . '#wochen">Abbrechen</a></div>', 'kal-einst kal-schmal', ' novalidate' . self::probeAttr()) . '</div>';      // sonst hielte eine falsche Zahl im ausgeblendeten Feld den Knopf stumm auf; der Server prüft
    }

    // ---- Angaben des Formulars ------------------------------------------------------------------------------------------

    /** @return array{0:array<string,mixed>, 1:string, 2:string} Terminart, Regel, immer | keine | andere */
    public static function angaben(array $in): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $art = Terminarten::eine($f('art')) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        if (!isset(self::SPALTEN[$f('regel')])) throw new \InvalidArgumentException('Bitte ein Feld der Tabelle anklicken.');
        if (!isset(self::WIE[$f('wie')])) throw new \InvalidArgumentException('Bitte „wie immer“, „keine Termine“ oder „andere Zeiten“ wählen.');
        return [$art, $f('regel'), $f('wie')];
    }

    /** Dieselben Angaben, wie Zeitplaene sie nimmt; „keine Termine“ heißt überall leere Felder, auch wenn darunter noch Zeiten stehen. @return array<string,mixed> */
    public static function felder(array $in, string $wie): array {
        $o = array_intersect_key($in, ['zahl' => 1, 'einheit' => 1]);
        if ($wie === 'keine') return $o;
        $leer = true; $zeit = is_array($in['zeit'] ?? null) ? $in['zeit'] : [];
        array_walk_recursive($zeit, static function (mixed $x) use (&$leer): void { if (is_string($x) && trim($x) !== '') $leer = false; });
        if ($leer) throw new \InvalidArgumentException('Bitte Zeiten eintragen oder „keine Termine“ wählen.');
        return $o + ['zeit' => $zeit];
    }

    /** Nummer der Zeile, 0 = wie immer */
    public static function zeileVon(string $art, string $regel): int { return Speicher::zahl('SELECT COALESCE(MAX(id), 0) FROM zeitplaene WHERE terminart = ? AND regel = ?', [$art, $regel]); }

    /** Vorschau: wann das nächste Mal, welche vergebenen Termine es trifft. Schreibt nie, nennt nie Namen. */
    public static function satz(array $in, array $paket): string {
        try {
            [$art, $regel, $wie] = self::angaben($in);
            if ($wie !== 'immer') {
                $p = Zeitplaene::probe((string)$art['kennung'], $regel, self::felder($in, $wie), $paket);
                if ($wie === 'keine' && $p['fehler'] === '') $p['satz'][0] = ucfirst(self::WANN[$regel]) . ' gibt es ';
                return self::probeHtml($p);
            }
        } catch (\InvalidArgumentException $e) { return self::probeHtml(['fehler' => $e->getMessage()]); }
        $id = self::zeileVon((string)$art['kennung'], $regel);
        return self::probeHtml(['satz' => $id ? ['Es gelten wieder die gewohnten Zeiten.', '', ''] : ['Es gelten die gewohnten Zeiten.', '', ''], 'zeilen' => $id ? [Zeitplaene::probeLoeschen($id, $paket)] : [], 'naechstes' => '', 'fehler' => '']);
    }
}
