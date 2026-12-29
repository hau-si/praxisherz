<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Woche: je Tag eine Spalte, je Terminzeit ein Block. Kurze Termine als Kästchen, längere als Zeilen mit Namen. Freie Zeit anklicken = vergeben. */
final class WocheAnsicht extends Ansicht {
    /** Bis zu diesem Abstand (Minuten) stehen die Zeiten als Kästchen nebeneinander. */
    private const KAESTCHEN = 10;
    /** @var array<string, array<string, array<int, array<string,string>>>> Online::warum() für die Tage der Woche */
    private static array $warum = [];
    /** @var array<string,string> kurze Worte in den Kästchen → Erklärung in der Legende */
    private static array $worte = [];
    /** Person je Termin des Tages, der gerade gezeichnet wird @var array<int, array{id:int, name:string}> */
    private static array $wer = [];

    public static function seite(\PraxisherzModul $k, string $tag): string {
        $paket = Oeffnung::paket($k);
        $mo = Zeit::montag($tag);
        $arten = Terminarten::liste();
        if (!self::mitZeiten() && !Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand NOT IN ('abgesagt', 'verlegt')")) return self::ohneZeiten();
        $spalten = [];
        self::$warum = Online::warum($k, array_values(array_filter(array_map(static fn(int $i): string => Zeit::plus($mo, $i), range(0, 6)), static fn(string $t): bool => $t >= Zeit::heute())), $paket);
        self::$worte = [];
        for ($i = 0; $i < 7; $i++) {
            $am = Zeit::plus($mo, $i);
            $s = self::spalte($k, $am, $arten, $paket);
            if ($i < 5 || $s['etwas']) $spalten[] = $s['html'];
        }
        $so = Zeit::plus($mo, count($spalten) > 5 ? 6 : 4);
        $gleicherMonat = substr($mo, 0, 7) === substr($so, 0, 7);
        return AusfallAnsicht::kasten($k) . '<section class="card kal-woche"><div class="zeitkopf"><h2>' . ($gleicherMonat ? (int)substr($mo, 8, 2) . '.' : Zeit::tagMonat($mo)) . ' bis ' . Zeit::tagMonat($so, true) . '</h2>'
            . '<a class="ib" href="' . self::a('/woche?tag=' . Zeit::plus($mo, -7)) . '" title="Woche davor" aria-label="Woche davor">' . self::ico('zurueck') . '</a><a class="ib" href="' . self::a('/woche?tag=' . Zeit::plus($mo, 7)) . '" title="Woche danach" aria-label="Woche danach">' . self::ico('weiter') . '</a><a class="ib" href="' . self::a('/zahlen') . '" title="Zahlen je Woche" aria-label="Zahlen je Woche">' . self::ico('tabelle') . '</a>'
            . ($mo !== Zeit::montag(Zeit::heute()) ? '<a class="button secondary small" href="' . self::a('/woche') . '">Diese Woche</a>' : '')
            . '<form method="get" action="' . self::a('/woche') . '" class="kal-datum"><input type="date" name="tag" value="' . $tag . '" aria-label="Woche wählen" title="Woche wählen" data-kal-datum></form>' . self::auge() . '</div>'
            . '<div class="kal-wo sp-' . count($spalten) . '">' . implode('', $spalten) . '</div>'
            . '<p class="kal-legende"><span><i class="frei"></i>frei: anklicken und vergeben</span><span><i class="belegt"></i>vergeben: anklicken und ansehen</span>' . (Online::arten() ? '<span><i class="online"></i>online angeboten: anklicken und holen</span>' : '') . (Menue::an() ? '<span><i class="online"></i>Tel.: ' . Frei::TELEFON . '</span>' : '') . (array_filter(array_column($arten, 'luft')) ? '<span><i class="luft"></i>Luft: soll frei bleiben</span>' : '') . '<span><i class="zu"></i>geschlossen oder gesperrt</span></p>' . self::worte() . '</section>'
            . '<p hidden data-kal-stand="' . self::a('/stand') . '" data-kal-jetzt="' . TagAnsicht::stand($k) . '"></p>';
    }

    /** @return array{html:string, etwas:bool} */
    private static function spalte(\PraxisherzModul $k, string $am, array $arten, array $paket): array {
        $heute = Zeit::heute();
        $termine = [];
        foreach (Termine::amTag($k, $am) as $t) $termine[$t['id']] = $t;
        self::$wer = Ressourcen::mehrere() ? Ressourcen::jeTermin($am) : [];
        $lage = Oeffnung::tag($paket, $am);
        $frei = 0;
        $bloecke = [];
        foreach ($arten as $a) {
            $f = Frei::tag((string)$a['kennung'], $am, $paket);
            $plaene[(string)$a['kennung']] = $f['plan']; $bleibt[(string)$a['kennung']] = $f['bleibt'];
            foreach ($f['fenster'] as $x) {
                $plaetze = array_values(array_filter($f['plaetze'], static fn(array $p): bool => $p['fenster'] === $x['id']));
                if (!$plaetze) continue;                                             // zwei Personen mit denselben eigenen Zeiten: ein Block genügt
                $n = count(array_filter($plaetze, static fn(array $p): bool => $p['frei']));
                // Geliehene Zeiten ohne freien Platz und ohne eigenen Termin sagen nichts: Sie stehen schon bei der anderen Terminart
                if ($x['geliehen'] !== '' && !$n && !array_filter($plaetze, static fn(array $p): bool => $p['online'] || $p['mehr']) && !array_filter($termine, static fn(array $t): bool => $t['terminart'] === $a['kennung'] && in_array($t['beginn'], array_column($plaetze, 'beginn'), true))) continue;
                $frei += $n;
                $bloecke[] = [$x['von'], self::block($a, $x, $plaetze, $n, $termine, $am < $heute, $am)];
            }
        }
        // Was in keinem Block steht: eingeschoben, oder die Terminzeiten wurden geändert
        foreach ($termine as $t) $bloecke[] = [Zeit::minuteVon($t['beginn']), '<a class="kal-wt pf-' . $t['farbe'] . ' ' . $t['stand'] . '" href="' . self::ziel($t) . '">' . BuchungAnsicht::vorUhr($t) . '<b>' . $t['uhr'] . '</b> ' . self::name($t['name'], 'span') . '<small>' . self::h($t['art_name']) . ($t['eingeschoben'] ? ', eingeschoben' : '') . '</small></a>'];
        usort($bloecke, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $zu = array_filter([$lage['zu'], ...array_map(static fn(array $s): string => Zeit::uhr($s[0]) . '–' . Zeit::uhr($s[1]) . ' ' . $s[2], $lage['sperren'])]);
        $noch = $am >= $heute && $lage['zu'] === '' && $bloecke && !Tagessperre::gilt($am) && (int)Zeit::punkt($am, 1440) > Zeit::jetzt();
        $html = '<div class="kal-wspalte' . ($am === $heute ? ' heute' : ($am < $heute ? ' vorbei' : '')) . '">' . ($noch ? '<details class="plus-menue kal-wmenue"><summary class="ib" title="Mehr" aria-label="Mehr zu ' . Zeit::kurz($am) . '">' . self::ico('mehr') . '</summary><div class="plus-menue-liste"><a href="' . SperrAnsicht::adresse($am, '', 'woche') . '">Zeit sperren</a>' . AusfallAnsicht::woche($am) . '</div></details>' : '') . '<a class="kal-wkopf" href="' . self::a('/?tag=' . $am) . '"><strong>' . Zeit::kurz($am) . '</strong>' . ($am === $heute ? ' <span class="tag ok">heute</span>' : '')
            . '<small>' . ($am < $heute ? 'vorbei' : ($bloecke && $lage['zu'] === '' ? '<b>' . ($frei ?: 'nichts') . ' frei</b>' : '&nbsp;')) . '</small>' . TagZeiten::woche($am, $plaene, $bleibt) . '</a>';
        $html .= self::tagesmarken(Mitanzeige::marken($paket, $am, 'woche', $lage['zu'] !== '', str_contains($html, 'unterbesetzt')));
        foreach ($zu as $g) $html .= '<p class="kal-wzu">Geschlossen: ' . self::h($g) . '</p>';
        if ($am >= $heute && Tagessperre::gilt($am)) $html .= '<p class="kal-wzu">' . Tagessperre::GRUND . '</p>';
        if (!$bloecke && !$zu) $html .= '<p class="kal-wleer">keine Termine</p>';
        return ['html' => $html . implode('', array_column($bloecke, 1)) . '</div>', 'etwas' => (bool)$bloecke];
    }

    /** Was die kleinen Worte in den Kästchen bedeuten; nur die, die gerade dastehen */
    private static function worte(): string {
        $o = '';
        foreach (self::$worte as $kurz => $satz) $o .= '<div><dt>' . self::h($kurz) . '</dt><dd>' . self::h($satz) . '</dd></div>';
        return $o === '' ? '' : '<dl class="kal-worte"><dt class="vorn">Warum nicht online?</dt>' . $o . '</dl>';
    }

    /** „, Dr. Muster“, wenn es mehrere Personen gibt */
    private static function bei(int $termin): string { return isset(self::$wer[$termin]) ? ', ' . self::$wer[$termin]['name'] : ''; }

    private static function ziel(array $t): string { return self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id']; }

    /** Ein Zeitraum einer Terminart. Termine, die darin stehen, fallen aus $termine heraus. */
    private static function block(array $a, array $x, array $plaetze, int $frei, array &$termine, bool $vorbei, string $am): string {
        $kurz = max(5, (int)$a['takt']) <= self::KAESTCHEN;
        $o = ''; $gesehen = [];
        foreach ($plaetze as $p) {
            $dort = array_filter($termine, static fn(array $y): bool => $y['terminart'] === $a['kennung'] && $y['beginn'] === $p['beginn'] && !$y['eingeschoben']);
            $uhr = $kurz ? substr($p['uhr'], 2) : $p['uhr'];
            if (!$dort && $p['sperre']) {
                if (isset($gesehen[$p['sperre']])) continue;
                $s = array_values(array_filter(Zeitsperre::amTag($am), static fn(array $x): bool => $x['id'] === $p['sperre']))[0];
                $gesehen[$s['id']] = true;
                $o .= '<a class="sperre" href="' . self::a('/?tag=' . $am) . '#s' . $s['id'] . '" title="' . self::h(Zeitsperre::spanne($s) . ' ' . Zeitsperre::text($s)) . '">' . self::ico('schloss') . '<span>' . Zeitsperre::spanne($s) . ($s['grund'] !== '' ? ' ' . self::h($s['grund']) : ' gesperrt') . '</span></a>';
                continue;
            }
            $w = self::$warum[$am][(string)$a['kennung']][$p['beginn']] ?? null;
            if ($w && ($p['frei'] || $p['mehr'])) self::$worte[$w['kurz']] ??= $w['satz'];
            $klein = $w ? '<small>' . self::h($kurz ? $w['kurz'] : $w['wort']) . '</small>' : '';
            foreach ($dort as $t) {
                unset($termine[$t['id']]);
                $um = Anruf::istAnruf($t) ? 'Anruf ab ' . $t['uhr'] : $t['uhr'];
                $o .= $kurz ? '<a class="belegt ' . $t['stand'] . '" href="' . self::ziel($t) . '" title="' . $um . ' ' . self::h($t['name'] . self::bei($t['id'])) . '" aria-label="' . $um . ' ' . self::h($t['name']) . '" data-kal-kurz="' . $um . ' vergeben">' . $uhr . '</a>' : '<a class="belegt ' . $t['stand'] . '" href="' . self::ziel($t) . '">' . BuchungAnsicht::vorUhr($t) . '<b>' . $uhr . '</b> ' . self::name($t['name'], 'span') . (($b = self::bei($t['id'])) !== '' ? '<small>' . self::h(substr($b, 2)) . '</small>' : '') . '</a>';
            }
            // Neben einem vergebenen Termin steht nur, was bei einer anderen Person noch frei ist
            if ($dort && !$p['frei']) continue;
            if ($p['frei']) $o .= '<a class="frei" href="' . self::a('/vergeben?art=' . $a['kennung'] . '&beginn=' . $p['beginn']) . '" aria-label="' . $p['uhr'] . ' frei, eintragen"' . ($w ? ' title="' . $p['uhr'] . ' frei. ' . self::h($w['satz']) . '"' : '') . '>' . ($kurz ? $uhr . $klein : '<b>' . $uhr . '</b> frei' . $klein . self::ico('plus')) . '</a>';
            elseif ($p['mehr'] && $p['grund'] === Frei::LUFT) $o .= '<a class="luft" href="' . self::a('/vergeben?art=' . $a['kennung'] . '&beginn=' . $p['beginn']) . '" title="' . $p['uhr'] . ' Luft: soll frei bleiben" aria-label="' . $p['uhr'] . ' Luft, trotzdem eintragen">' . ($kurz ? $uhr . '<small>Luft</small>' : '<b>' . $uhr . '</b> Luft') . '</a>';
            elseif ($p['mehr'] && $p['grund'] === Frei::KNAPP) $o .= '<a class="luft" href="' . self::a('/vergeben?art=' . $a['kennung'] . '&beginn=' . $p['beginn']) . '" title="' . $p['uhr'] . ' unterbesetzt: bleibt frei" aria-label="' . $p['uhr'] . ' unterbesetzt, trotzdem eintragen">' . ($kurz ? $uhr . '<small>knapp</small>' : '<b>' . $uhr . '</b> unterbesetzt') . '</a>';
            elseif (VergebenAnsicht::holbar($p)) $o .= TagAnsicht::holenWoche((string)$a['kennung'], $p, $kurz ? $uhr . '<small>online</small>' : '<b>' . $uhr . '</b> online' . self::ico('plus'));
            elseif ($p['online']) $o .= '<span class="online" title="' . $p['uhr'] . ' online angeboten">' . ($kurz ? $uhr . '<small>online</small>' : '<b>' . $uhr . '</b> online angeboten') . '</span>';
            elseif ($p['grund'] === Frei::TELEFON) $o .= '<span class="online" title="' . $p['uhr'] . ' ' . Frei::TELEFON . '">' . ($kurz ? $uhr . '<small>Tel.</small>' : '<b>' . $uhr . '</b> ' . Frei::TELEFON) . '</span>';
            elseif ($kurz || $p['grund'] !== 'belegt') $o .= '<span class="nicht" title="' . $p['uhr'] . ' ' . self::h($p['grund']) . '">' . ($kurz ? $uhr : '<b>' . $uhr . '</b> ' . self::h($p['grund'])) . '</span>';
        }
        return '<div class="kal-wblock pf-' . (int)$a['farbe'] . '"><p>' . self::ico((string)$a['symbol']) . '<strong>' . self::h((string)$a['name']) . '</strong>' . ($x['geliehen'] !== '' ? '<small>von ' . self::h($x['geliehen']) . '</small>' : '') . '<span>' . Zeit::uhr($x['von']) . '–' . Zeit::uhr($x['bis']) . ($vorbei ? '' : ' ·&nbsp;' . ($frei ?: 'nichts') . '&nbsp;frei') . '</span></p><div class="' . ($kurz ? 'raster' : 'zeilen') . '">' . $o . '</div></div>';
    }
}
