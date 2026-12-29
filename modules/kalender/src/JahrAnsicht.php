<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Jahr als Wandkalender: je Monat eine Zeile mit 31 Spalten, Zeiträume als Balken. In schmalen Fenstern macht jahr.css aus demselben Inhalt Monatsblätter mit Punkten.
 * Gezeigt werden das laufende und das nächste Jahr; nie Termine oder Patienten.
 */
final class JahrAnsicht extends Ansicht {
    private const FARBEN = ['team' => 'abwesend', 'lehr' => 'Praktikant', 'vertreten' => 'Wir vertreten', 'knapp' => 'weniger Personal'];

    /** Ohne Angabe das Jahr, in dem der Tag in einem Monat liegt: Im Dezember plant man schon das nächste. */
    public static function jahr(?string $tag): int {
        $dieses = (int)substr(Zeit::heute(), 0, 4);
        return max($dieses, min($dieses + 1, (int)substr($tag ?? Zeit::plus(Zeit::heute(), 31), 0, 4)));
    }

    public static function seite(\PraxisherzModul $k, ?string $tag): string {
        $paket = Oeffnung::paket($k);
        $jahr = self::jahr($tag);
        $dieses = (int)substr(Zeit::heute(), 0, 4);
        $knapp = Mitanzeige::knappe("$jahr-01-01", "$jahr-12-31", 'jahr');
        $alle = Mitanzeige::zeitraeume($paket, "$jahr-01-01", "$jahr-12-31", 'jahr');
        $pfeil = static fn(int $j, string $titel, string $symbol): string => '<a class="ib" href="' . self::a('/jahr?tag=' . $j . '-01-01') . '" title="' . $titel . '" aria-label="' . $titel . '">' . self::ico($symbol) . '</a>';
        $o = '<section class="card kal-jahr"><div class="zeitkopf"><h2>' . $jahr . '</h2>' . ($jahr > $dieses ? $pfeil($jahr - 1, 'Jahr davor', 'zurueck') : $pfeil($jahr + 1, 'Jahr danach', 'weiter')) . '</div>'
            . '<div class="kal-jm-alle"><div class="kal-jzahlen" aria-hidden="true"><span></span>' . implode('', array_map(static fn(int $t): string => "<span>$t</span>", range(1, 31))) . '</div>';
        for ($m = 1; $m <= 12; $m++) $o .= self::monat(sprintf('%d-%02d', $jahr, $m), $paket, $alle, $knapp);
        $o .= '</div><p class="kal-legende">';
        foreach (self::FARBEN as $art => $wort) if (Mitanzeige::an($art, 'jahr')) $o .= '<span><i class="m-' . $art . '"></i>' . $wort . '</span>';
        return $o . '<span><i class="m-zu"></i>Praxis zu</span><span><i class="m-ft"></i>Feiertag</span></p><p class="muted kal-jsatz">Ein Klick auf einen Tag öffnet die Tagesansicht.'
            . ($jahr === $dieses ? ' Vergangene Schließungen und Vertretungen stehen hier nicht mehr.' : '') . '</p></section>';
    }

    /** @param list<array{art:string, kurz:string, text:string, von:string, bis:string}> $alle @param array<string,true> $knapp */
    private static function monat(string $monat, array $paket, array $alle, array $knapp): string {
        $heute = Zeit::heute();
        $erster = $monat . '-01';
        $tage = (int)date('t', (int)strtotime($erster . ' 12:00'));
        $hier = array_values(array_filter($alle, static fn(array $z): bool => $z['von'] <= "$monat-$tage" && $z['bis'] >= $erster));
        $name = Zeit::monat($erster);
        $o = '<section class="kal-jm"><h3><span class="kurz" aria-hidden="true">' . mb_substr($name, 0, 3) . '</span><span class="lang">' . $name . '</span></h3><div class="kal-jwt" aria-hidden="true">';
        foreach (array_keys(Zeit::TAGE) as $w) $o .= '<span>' . ucfirst($w) . '</span>';
        $o .= '</div><div class="kal-jtage v' . Zeit::wochentag($erster) . '">';
        for ($t = 1; $t <= $tage; $t++) {
            $am = sprintf('%s-%02d', $monat, $t);
            $wt = Zeit::wochentag($am);
            $feiertag = Oeffnung::feiertag($paket, $am) !== null;
            $zu = Oeffnung::tag($paket, $am)['zu'];
            $da = array_values(array_filter($hier, static fn(array $z): bool => $z['von'] <= $am && $z['bis'] >= $am));
            $knappHier = isset($knapp[$am]) && $zu === '';
            $worte = [...($zu !== '' ? [($feiertag ? 'Feiertag: ' : 'Praxis zu: ') . $zu] : []), ...($knappHier ? ['weniger Personal'] : []), ...array_column($da, 'text')];
            $satz = self::h(Zeit::kurz($am) . ($worte ? ' ' . implode(', ', $worte) : ''));
            $klasse = implode(' ', array_filter([$wt > 5 ? 'we' : '', $feiertag ? 'ft' : ($zu !== '' ? 'zu' : ''), $am === $heute ? 'heute' : ($am < $heute ? 'vorbei' : '')]));
            $punkte = '';
            foreach (array_unique(array_column($da, 'art')) as $art) $punkte .= '<i class="m-' . $art . '"></i>';
            $o .= '<a' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ' href="' . self::a('/?tag=' . $am) . '" title="' . $satz . '" aria-label="' . $satz . '"><b>' . $t . '</b><small>' . ucfirst(array_keys(Zeit::TAGE)[$wt - 1]) . '</small>'
                . ($knappHier ? '<i class="m-knapp"></i>' : '') . ($punkte !== '' ? '<span>' . $punkte . '</span>' : '') . '</a>';
        }
        $o .= '</div><div class="kal-jbalken" aria-hidden="true">';
        foreach ($hier as $z) {
            $von = $z['von'] < $erster ? 1 : (int)substr($z['von'], 8, 2);
            $bis = $z['bis'] > "$monat-$tage" ? $tage : (int)substr($z['bis'], 8, 2);
            $o .= '<span class="m-' . $z['art'] . ' a' . $von . ' l' . ($bis - $von + 1) . '">' . self::h($z['kurz']) . '</span>';
        }
        return $o . '</div></section>';
    }
}
