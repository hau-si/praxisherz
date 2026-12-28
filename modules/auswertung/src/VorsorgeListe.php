<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Listen → Vorsorge: Wann steht Eingeschriebenen die nächste Gesundheitsuntersuchung (oder das Hautkrebs-Screening) zu, und mit einem Klick alle in den Recall. */
final class VorsorgeListe extends PatientenAnsicht {
    public const NAMEN = ['gu' => 'Gesundheitsuntersuchung', 'haut' => 'Hautkrebs-Screening'];
    private const SATZ = ['gu' => 'Nächste Gesundheitsuntersuchung für alle eingeschriebenen Patienten vormerken', 'haut' => 'Nächstes Hautkrebs-Screening für alle eingeschriebenen Patienten vormerken'];
    private const ZEIGEN = 200;

    public static function wahl(array $in): string { return ($in['g'] ?? '') === 'haut' && Abstand::da('haut') ? 'haut' : 'gu'; }

    public static function zeigen(\PraxisherzModul $k, string $q, array $in): string {
        $g = self::wahl($in); $d = Abstand::eingeschriebene($k, $g); $l = $d['liste']; $heute = Quartal::heute(); $n = count($l); $jetzt = count(array_filter($l, static fn(array $x): bool => $x['naechste'] <= $heute));
        $o = '';
        if (Abstand::da('haut')) {
            $o = '<nav class="vg-chips aw-schalter" aria-label="Untersuchung">';
            foreach (self::NAMEN as $id => $t) $o .= '<a class="vg-chip' . ($id === $g ? ' on' : '') . '" href="' . self::a('/patienten/listen?' . http_build_query(['q' => $q, 'l' => 'vorsorge', 'g' => $id])) . '"' . ($id === $g ? ' aria-current="true"' : '') . '>' . $t . '</a>';
            $o .= '</nav>';
        }
        $o .= '<div class="kartenkopf"><h2>Nächste' . ($g === 'haut' ? 's' : '') . ' ' . self::NAMEN[$g] . '</h2>' . \PraxisherzModul::hilfe("Eingeschriebene Patienten. Wie oft die Untersuchung zusteht, steht im HZV-Vertrag.\n\nEs zählt das Kalenderjahr: Sie steht ab dem 1. Januar wieder zu, nicht erst auf den Tag genau.\n\nEine Untersuchung in einer anderen Praxis kennt Praxisherz nur, wenn der Patient sie im Aufnahmebogen angegeben hat oder jemand sie bei ihm unter „Laut Patient“ eingetragen hat.") . '</div>';
        $unklar = $d['unklar'] === 0 ? '' : '<p class="muted">' . ($d['unklar'] === 1 ? 'Ein weiterer fehlt' : Zahl::tausend($d['unklar']) . ' weitere fehlen') . ' hier: Die Zahlen aus T2med reichen nicht weit genug zurück. Ob sie schon untersucht sind, bitte in T2med nachsehen.</p>';
        if ($n === 0) return $o . \PraxisherzModul::leer('haken', 'Niemand auf dieser Liste.') . $unklar;
        $o .= '<p>' . ($n === 1 ? 'Ein eingeschriebener Patient' : Zahl::tausend($n) . ' eingeschriebene Patienten') . ', davon ' . Zahl::tausend($jetzt) . ' jetzt fällig' . ($jetzt > 0 && ($rest = Abstand::offen($k, $g, $l)) < $jetzt ? ', ' . ($rest === 0 ? 'alle schon vorgemerkt oder mit Termin' : 'davon ' . Zahl::tausend($rest) . ' noch nicht vorgemerkt') : '') . '.' . ($d['weg'] > 0 ? ' ' . Zahl::tausend($d['weg']) . ' nicht mehr bei Ihnen oder nur zur Vertretung hier, nicht dabei.' : '') . '</p>' . $unklar . self::knopf($k, $q, $g, $n);
        $namen = Personen::namen(array_column($v = array_slice($l, 0, self::ZEIGEN), 'nr'));
        $o .= ($n > self::ZEIGEN ? '<p class="muted aw-treffer">Die ersten ' . self::ZEIGEN . ', wer am längsten wartet zuerst.</p>' : '') . '<div class="aw-rolle"><table class="aw-tab aw-leute aw-vorsorge"><thead><tr><th>Patient</th><th>Alter</th><th>Zuletzt</th><th>Steht zu</th><th>Wieder ab</th>' . self::AKTE . '</tr></thead><tbody data-tasten-liste>';
        foreach ($v as $x) {
            $p = $namen[$x['nr']] ?? null; $letzte = $x['abstand'][1]; $name = Personen::name($p, $x['kennung']);
            $o .= '<tr><td><a href="' . self::a('/patienten?' . http_build_query(['q' => $q, 'b' => 'quartal', 'p' => $x['kennung'], 'l' => 'vorsorge'])) . '#aw-patient"><strong>' . self::h($name) . '</strong></a> <small class="muted">Nr. ' . self::h($x['nr']) . '</small></td><td data-t="Alter">' . (Personen::alter($p['geburt'] ?? '') ?? '–')
                . '</td><td data-t="Zuletzt">' . ($x['bogen'] !== '' ? Bogenangaben::text('checkup', $x['bogen']) . ' <small class="muted">laut Patient</small>' : ($letzte === '' ? 'keine bekannt' : (strlen($letzte) === 7 ? substr($letzte, 5) . '/' . substr($letzte, 0, 4) : Quartal::tag($letzte)))) . '</td><td data-t="Steht zu">' . Abstand::text($x['abstand'][0]) . '</td><td data-t="Wieder ab">' . ($x['naechste'] <= $heute ? 'jetzt' : Quartal::tag($x['naechste'])) . '</td><td class="aw-akte">' . self::akte($p, (string)$x['nr'], $name) . '</td></tr>';
        }
        return $o . '</tbody></table></div>';
    }

    private static function knopf(\PraxisherzModul $k, string $q, string $g, int $n): string {
        if (!Uebergabe::darf($k)) return '';
        if (!in_array($g, Uebergabe::anlassFuer($k), true)) return '<p class="muted">Zum Vormerken fehlt im Recall der Anlass „' . self::NAMEN[$g] . '“. <a class="ziel" href="/verwaltung/recall?ansicht=einstellungen#anlaesse">Dort anlegen</a></p>';
        $auto = Uebergabe::vonSelbst($k, $g);
        return '<div class="aw-vormerken"><div data-meldung-hier>' . self::form('vormerken-alle', ['q' => $q, 'l' => 'vorsorge', 'g' => $g], '<button class="primary mit-icon">' . self::ico('glocke') . self::SATZ[$g] . '</button>', '', ' data-frage="' . ($n === 1 ? 'Einen Patienten' : Zahl::tausend($n) . ' Patienten') . ' vormerken?"')
            . '</div><p class="muted">Vormerken verschickt nichts. ' . ($auto ? 'Dieser Anlass geht aber von selbst hinaus, wenn er fällig ist. ' : 'Wer fällig ist, steht im Recall zum Verschicken. ') . 'Schon Vorgemerkte bekommen den Abstand ihres Vertrags.</p></div>';
    }
}
