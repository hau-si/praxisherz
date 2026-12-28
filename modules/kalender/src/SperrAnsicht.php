<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Gesperrte Zeiten (Zeitsperre): Formular in der Karte des Tages, eine Zeile je Sperre, Liste in den Einstellungen. */
final class SperrAnsicht extends Ansicht {
    /** Adresse des Formulars; $spanne = „10:20-10:40“ vorbelegt, $seite = woche: danach dorthin zurück */
    public static function adresse(string $tag, string $spanne = '', string $seite = ''): string { return self::a('/?tag=' . $tag . '&sperren=' . ($spanne ?: '1') . ($seite !== '' ? '&seite=' . $seite : '')) . '#sperren'; }

    /** Lässt sich an diesem Tag noch etwas sperren? $p = Tagesplan::tag() */
    public static function geht(array $p): bool { return $p['zu'] === '' && $p['zeiten'] && !$p['sperre'] && $p['tag'] >= Zeit::heute() && array_filter($p['zeilen'], static fn(array $z): bool => $z['ende'] > Zeit::jetzt()); }

    /** Von, bis, nur dieses Mal oder jede Woche, Grund. $spanne aus der Adresse, sonst ab der nächsten freien Zeit bis zum Ende des Zeitraums. */
    public static function formular(array $paket, string $tag, string $spanne, string $seite): string {
        $von = $bis = '';
        if (preg_match('/^(\d\d:\d\d)-(\d\d:\d\d)$/D', $spanne, $m)) [, $von, $bis] = $m;
        else foreach (Terminarten::liste() as $a) {
            $f = Frei::tag((string)$a['kennung'], $tag, $paket);
            foreach ($f['plaetze'] as $p) if (($p['frei'] || $p['mehr'] || $p['online']) && $p['ende'] > Zeit::jetzt() && ($von === '' || $p['uhr'] < $von)) { $von = $p['uhr']; $bis = Zeit::uhr(array_column($f['fenster'], 'bis', 'id')[$p['fenster']]); }
        }
        $chips = '';
        foreach (Zeitsperre::VORSCHLAEGE as $v) $chips .= '<button type="button" class="vg-chip" data-kal-grund="' . $v . '">' . $v . '</button>';
        try { $lage = $von !== '' ? Zeitsperre::vorschau(['tag' => $tag, 'von' => $von, 'bis' => $bis], $paket) : ''; } catch (\InvalidArgumentException) { $lage = ''; }
        return '<section class="kal-zsperre" id="sperren"><h3>' . self::ico('schloss') . 'Zeit sperren</h3>' . self::form('zeit-sperren', ['tag' => $tag, 'von_tag' => $tag] + ($seite === 'woche' ? ['seite' => 'woche'] : []),
            '<div class="kal-zs-zeile"><label>Von<input type="time" name="von" step="300" required value="' . $von . '"></label><label>Bis<input type="time" name="bis" step="300" required value="' . $bis . '"></label>'
            . '<div class="vg-chips" role="group" aria-label="Wie oft?">' . self::chip('radio', 'wie', 'einmal', 'nur am ' . Zeit::kurz($tag), true) . self::chip('radio', 'wie', 'woche', 'jeden ' . array_values(Zeit::TAGE)[Zeit::wochentag($tag) - 1]) . '</div>'
            . '<label class="kal-zs-bis">Letztes Mal am <small class="muted">freiwillig</small><input type="date" name="bis_tag" min="' . $tag . '"></label></div>'
            . self::wahl() . '<label>Grund <small class="muted">freiwillig, ohne Patientennamen</small><input name="grund" maxlength="' . Zeitsperre::GRUND_MAX . '" autocomplete="off"></label><div class="vg-chips" role="group" aria-label="Vorschläge für den Grund">' . $chips . '</div>'
            . '<p class="kal-lage" role="status" data-kal-lage' . ($lage === '' ? ' hidden' : '') . '>' . self::h($lage) . '</p>'
            . '<div class="row-buttons"><button class="primary">Sperren</button><a href="' . self::a($seite === 'woche' ? '/woche?tag=' . $tag : '/?tag=' . $tag) . '">Abbrechen</a></div>', '', ' data-kal-zsperre="' . self::a('/zeit-lage') . '"') . '</section>';
    }

    /** „, nur Dr. Muster“ */
    private static function fuer(string $name): string { return $name === '' ? '' : ', nur ' . self::h($name); }

    /** Freigeben mit einem Klick; bei „jede Woche“ die Wahl zwischen diesem Tag und ganz. $tag '' = Einstellungen (nur ganz) */
    private static function freigeben(int $id, bool $woche, string $tag, string $seite = ''): string {
        $f = ['id' => $id, 'von_tag' => $tag !== '' ? $tag : Zeit::heute()] + ($seite !== '' ? ['seite' => $seite] : []);
        if (!$woche || $tag === '') return self::form('zeit-freigeben', $f, '<button class="secondary small">Freigeben</button>', 'inline');
        return '<details class="plus-menue"><summary class="button secondary small">Freigeben</summary><div class="plus-menue-liste">' . self::form('zeit-freigeben', $f + ['tag' => $tag, 'wie' => 'einmal'], '<button class="kal-eintrag">Nur am ' . Zeit::kurz($tag) . '</button>')
            . self::form('zeit-freigeben', $f, '<button class="kal-eintrag">Ganz, jede Woche</button>') . '</div></details>';
    }

    /** „Für: alle · Dr. Beispiel · Dr. Muster“, erst mit mehreren Personen */
    private static function wahl(): string {
        if (!Ressourcen::mehrere()) return '';
        $o = self::chip('radio', 'fuer', '0', 'alle', true);
        foreach (Ressourcen::personen() as $id => $name) $o .= self::chip('radio', 'fuer', (string)$id, self::h($name));
        return '<div class="vg-chips" role="group" aria-label="Für wen?"><span class="muted">Für:</span>' . $o . '</div>';
    }

    /** „10:15, 10:25 können noch online gebucht werden, längstens bis 08:15.“ (bis die Homepage bestätigt) @param list<string> $uhren */
    public static function draussen(array $uhren, int $bis): string {
        return !$uhren ? '' : '<small class="kal-draussen">' . implode(', ', $uhren) . (count($uhren) === 1 ? ' kann' : ' können') . ' noch online gebucht werden, längstens bis ' . Zeit::uhrVon($bis) . '.</small>';
    }

    /** Zeile der Tagesliste. $kurz = schmale Karte des nächsten Tages */
    public static function zeile(array $z, string $tag, bool $kurz = false, array $paket = []): string {
        $bis = substr($z['spanne'], -5);
        if ($kurz) return '<li class="kal-z gesperrt"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">gesperrt bis ' . $bis . self::fuer($z['fuer']) . ($z['grund'] !== '' ? '<small>' . self::h($z['grund']) . '</small>' : '') . '</div></li>';
        $art = '';
        foreach (Terminarten::liste() as $a) if ($art === '' && array_filter(Frei::tag((string)$a['kennung'], $tag, $paket)['plaetze'], static fn(array $p): bool => $p['sperre'] === $z['sperre'])) $art = (string)$a['kennung'];
        $platz = $art === '' ? null : array_values(array_filter(Frei::tag($art, $tag, $paket)['plaetze'], static fn(array $p): bool => $p['sperre'] === $z['sperre'] && $p['ressourcen']))[0] ?? null;
        return '<li class="kal-z gesperrt" id="s' . $z['sperre'] . '"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer"><strong>' . self::ico('schloss') . 'Gesperrt bis ' . $bis . self::fuer($z['fuer']) . '</strong>' . ($z['grund'] !== '' ? ' ' . self::h($z['grund']) : '')
            . '<small class="muted">' . self::h(implode(' · ', array_filter([$z['woche'] ? $z['wann'] : '', $z['wer']]))) . ($platz ? ' · <a href="' . self::a('/vergeben?art=' . $art . '&beginn=' . $platz['beginn'] . '&trotz=einschieben') . '">Trotzdem einschieben</a>' : '') . '</small>' . self::draussen($z['draussen'], $z['draussen_bis']) . '</div>'
            . '<div class="kal-knoepfe">' . self::freigeben($z['sperre'], $z['woche'], $tag) . '</div></li>';
    }

    /** Einstellungen → Gesperrte Zeiten: alles, was jede Woche oder demnächst gesperrt ist. @return array{0:string, 1:string} Inhalt, Zustand */
    public static function bereich(): array {
        $darf = !empty(self::$r['kalender']);
        $o = '';
        $l = Zeitsperre::kommende();
        if (!$l) $o .= '<p class="muted">Zurzeit ist keine einzelne Zeit gesperrt.</p>';
        else {
            $o .= '<ul class="kal-sperrliste">';
            foreach ($l as $s) $o .= '<li><div><strong>' . self::h(ucfirst(Zeitsperre::wann($s))) . ', ' . Zeitsperre::spanne($s) . self::fuer($s['person'] ? Ressourcen::namen([$s['person']])[0] ?? '' : '') . '</strong>' . ($s['grund'] !== '' ? ' ' . self::h($s['grund']) : '') . '<small class="muted">' . self::h($s['wer']) . ($s['aus'] ? ($s['wer'] !== '' ? ' · ' : '') . 'nicht am ' . implode(', ', array_map(Zeit::kurz(...), $s['aus'])) : '') . '</small></div>'
                . ($darf ? self::freigeben($s['id'], $s['woche'], '', 'einstellungen') : '') . '</li>';
            $o .= '</ul>';
        }
        $woche = count(array_filter($l, static fn(array $s): bool => (bool)$s['woche']));
        $wert = implode(', ', array_filter([$woche ? $woche . ' jede Woche' : '', count($l) - $woche ? (count($l) - $woche) . ' einzeln' : '']));
        return [$o . '<p class="muted">Gesperrt wird in der Tagesliste über „Zeit sperren“. Das gilt nur für neue Termine in diesem Kalender.</p>', $wert ?: 'keine'];
    }
}
