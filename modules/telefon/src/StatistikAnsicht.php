<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/** Seite „Statistik“ des Moduls Telefon (aus Ansicht.php herausgelöst; Bausteine des Seitenrahmens erbt sie von dort). */
final class StatistikAnsicht extends Ansicht {
    /** Seite „Statistik“: Kennzahlen, Verlauf der letzten 14 Tage, Anliegen und Wochenmuster (Uhrzeit × Wochentag). */
    public static function statistik(array $a, string $zeitraum): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<div class="tf">' . self::kopfzeile('/statistik') . self::anrufeReiter('/statistik');
        $o .= '<nav class="zeitwahl tf-zeitraum" aria-label="Zeitraum">';
        foreach (['woche' => 'Letzte 7 Tage', 'monat' => 'Letzte 30 Tage', 'quartal' => 'Letzte 3 Monate'] as $z => $t) {
            $o .= '<a href="' . $b . '/statistik?zeitraum=' . $z . '"' . ($z === $zeitraum ? ' aria-current="true"' : '') . '>' . $t . '</a>';
        }
        $o .= '</nav>';
        if (!$a['daten']) {
            return $o . '<section class="card"><p class="muted leerstand">Noch keine Anrufe erfasst. Die Statistik beginnt mit dem ersten Anruf nach dem Einrichten. '
                . 'Gespeichert werden nur Zeitpunkte, gewählte Anliegen und Wartezeiten – keine Nummern oder Namen.</p></section></div>';
        }
        $o .= '<div class="tf-kpi"><div class="card"><span class="muted">Heute</span><strong>' . (int)$a['heute'] . '</strong></div>'
            . '<div class="card"><span class="muted">Im Zeitraum</span><strong>' . (int)$a['zeitraum'] . '</strong></div>'
            . '<div class="card"><span class="muted">Angenommen</span><strong>' . ($a['angenommen'] === null ? '–' : (int)$a['angenommen'] . ' %') . '</strong>'
            . ($a['aufgelegt'] ? '<span class="muted klein">' . (int)$a['aufgelegt'] . ' vorher aufgelegt</span>' : '')
            . (($a['rueckruf'] ?? 0) ? '<span class="muted klein">' . (int)$a['rueckruf'] . '-mal Rückruf gewünscht</span>' : '') . '</div>'
            . '<div class="card"><span class="muted">Ø Wartezeit</span><strong>' . Statistik::dauer($a['warten']) . '</strong></div></div>';
        $max = max(1, ...array_values($a['verlauf']));
        $o .= '<div class="tf-statgrid"><section class="card"><h2>Anrufe je Tag (letzte 14 Tage)</h2><div class="tf-balken" role="img" aria-label="Anrufe je Tag, letzte 14 Tage">';
        foreach ($a['verlauf'] as $tag => $n) {
            $d = new \DateTimeImmutable($tag);
            $we = (int)$d->format('N') >= 6;
            $o .= '<div class="tf-bt' . ($we ? ' we' : '') . '" title="' . $h($d->format('d.m.') . ': ' . $n) . '"><span class="tf-bz">' . ($n ?: '') . '</span><span class="tf-b h' . (int)(5 * round(20 * $n / $max)) . '"></span><span class="tf-bl">' . ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)$d->format('N')] . '</span></div>';
        }
        $o .= '</div></section><section class="card"><h2>Anliegen</h2>';
        if (!$a['routen']) $o .= '<p class="muted leerstand">Keine Angaben: Welche Anliegen Anrufer haben, weiß das Telefon nur mit Sprachmenü.' . (self::$admin ? ' <a href="' . $b . '/einstellungen?b=sprachmenue">Sprachmenü öffnen</a>' : '') . '</p>';
        else {
            $rmax = max($a['routen']);
            $o .= '<table class="tf-anliegen">';
            foreach ($a['routen'] as $r => $n) $o .= '<tr><td>' . $h($r) . '</td><td><span class="tf-rb w' . (int)(5 * round(20 * $n / $rmax)) . '"></span></td><td>' . (int)$n . '</td></tr>';
            $o .= '</table>';
        }
        $o .= '</section></div><section class="card"><h2>Wann rufen die meisten an?</h2><p class="muted">Anrufe je Wochentag und Stunde im Zeitraum (dunkler = mehr).</p>';
        $mmax = 1;
        foreach ($a['muster'] as $st) $mmax = max($mmax, ...array_values($st));
        $o .= '<table class="tf-muster"><tr><th></th>';
        for ($std = 7; $std <= 18; $std++) $o .= '<th>' . $std . '</th>';
        $o .= '</tr>';
        foreach ([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa'] as $wt => $name) {
            $o .= '<tr><th>' . $name . '</th>';
            for ($std = 7; $std <= 18; $std++) {
                $n = (int)($a['muster'][$wt][$std] ?? 0);
                $stufe = $n === 0 ? 0 : (int)min(4, ceil(4 * $n / $mmax));
                $o .= '<td class="s' . $stufe . '" title="' . $name . ' ' . $std . ' Uhr: ' . $n . '"></td>';
            }
            $o .= '</tr>';
        }
        return $o . '</table></section><p class="muted klein">Gespeichert werden nur Zeitpunkte, gewählte Anliegen und Wartezeiten, keine Nummern oder Namen; ' . tf_h(Vorgaenge::fristSatz('statistik', 'nach {frist} gelöscht.', 'sie werden nicht gelöscht.', true)) . '</p></div>';
    }
}
