<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Seite „Kühlschrank“ (Wahl des Nutzers 23.12.2026: Monatskalender aus Entwurf A mit den Ampelkarten aus Entwurf C): oben je Kühlschrank eine
 * Ampel, darunter der Monat mit niedrigstem und höchstem Wert je Tag, rechts der gewählte Tag mit Verlauf und der Frage, was unternommen
 * wurde, unten die Monatsnachweise. Dazu „Datei prüfen“ und die Einstellungen. Diagramme sind SVG mit Attributen (CSP: keine style-Attribute).
 */
final class KuehlAnsicht {
    private const AMPEL = ['rot' => 'warnung', 'gelb' => 'uhr', 'gruen' => 'haken', 'grau' => 'thermometer'];
    private static int $nr = 0;

    private static function darf(): bool { return !empty(Ansicht::$r['kuehlschrank']); }
    private static function sym(string $s): string { return Ansicht::sym($s); }
    private static function form(string $aktion, array $felder = [], string $klasse = '', string $ziel = '', string $mehr = ''): string {
        $o = '<form method="post"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($ziel !== '' ? ' action="' . qm_h($ziel) . '"' : '') . $mehr . '>' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . qm_h($aktion) . '">';
        foreach ($felder as $k => $w) foreach ((array)$w as $x) $o .= '<input type="hidden" name="' . qm_h((string)$k) . (is_array($w) ? '[]' : '') . '" value="' . qm_h((string)$x) . '">';
        return $o;
    }
    private static function wann(int $t): string { return \PraxisherzModul::wann($t, true, Kuehl::jetzt()) . ' Uhr'; }
    private static function bereich(array $b): string { return Kuehl::rund($b['min']) . ' bis ' . Kuehl::rund($b['max']) . ' °C'; }

    // ---- Diagramme ---------------------------------------------------------------------------------------------------

    /** Linienzug; mehrere Werte je Abschnitt ($buendel Sekunden) werden zum Mittel, Werte außerhalb des Bereichs bleiben immer einzeln sichtbar. */
    private static function zug(array $z, array $w, callable $x, callable $y, array $b, int $buendel, int $grenze): string {
        $d = ''; $vor = null; $n = count($z);
        $punkt = static function (int $t, float $v) use (&$d, &$vor, $x, $y, $grenze): void {
            $d .= ($vor === null || $t - $vor > $grenze ? 'M' : 'L') . round($x($t), 1) . ' ' . round($y($v), 1);
            $vor = $t;
        };
        for ($i = 0; $i < $n; ) {
            if ($buendel <= 0) { $punkt($z[$i], $w[$i]); $i++; continue; }
            $topf = intdiv($z[$i], $buendel); $j = $i; $sum = 0; $lo = $hi = $i;
            while ($j < $n && intdiv($z[$j], $buendel) === $topf) { $sum += $w[$j]; if ($w[$j] < $w[$lo]) $lo = $j; if ($w[$j] > $w[$hi]) $hi = $j; $j++; }
            if ($w[$hi] > $b['max'] || $w[$lo] < $b['min']) {
                $m = array_unique([$i, $hi, $lo, $j - 1]);
                sort($m);
                foreach ($m as $k) $punkt($z[$k], $w[$k]);
            } else $punkt(intdiv($z[$i] + $z[$j - 1], 2), $sum / ($j - $i));
            $i = $j;
        }
        return $d;
    }

    /** Grenzen der Skala in Hundertstel */
    private static function skala(array $w, array $b): array {
        $u = min($b['min'] - 200, $w ? min($w) - 50 : $b['min']); $o = max($b['max'] + 400, $w ? max($w) + 70 : $b['max']);
        return [(int)floor($u / 100) * 100, (int)ceil($o / 100) * 100];
    }

    private static function linien(string $d, float $oben, float $unten, float $breite, float $hoehe, string $klasse = ''): string {
        if ($d === '') return '';
        $id = 'ks' . (++self::$nr);
        return '<clipPath id="' . $id . 'a"><rect x="0" y="' . round($oben, 1) . '" width="' . $breite . '" height="' . round($unten - $oben, 1) . '"/></clipPath>'
            . '<clipPath id="' . $id . 'b"><rect x="0" y="-20" width="' . $breite . '" height="' . round($oben + 20, 1) . '"/><rect x="0" y="' . round($unten, 1) . '" width="' . $breite . '" height="' . round($hoehe - $unten + 20, 1) . '"/></clipPath>'
            . '<path class="linie' . $klasse . '" clip-path="url(#' . $id . 'a)" d="' . $d . '"/><path class="linie rot' . $klasse . '" clip-path="url(#' . $id . 'b)" d="' . $d . '"/>';
    }

    /** Die letzten 14 Tage in der Ampelkarte: Fläche dehnt sich auf jede Breite, die Beschriftung bleibt unverzerrt. */
    private static function zweiWochen(array $k): string {
        $heute = Kuehl::tagVon(Kuehl::jetzt());
        $von = Kuehl::tagBeginn(Kuehl::naechsterTag($heute, -13)); $bis = Kuehl::tagBeginn(Kuehl::naechsterTag($heute));
        [$z, $w] = Kuehl::werte($k['id'], $von, $bis);
        if (!$z) return '';
        [$u, $o] = self::skala($w, $k);
        $h = 110;
        $x = static fn(float $t): float => ($t - $von) / ($bis - $von) * 1400;
        $y = static fn(float $v): float => 6 + (1 - ($v - $u) / ($o - $u)) * ($h - 12);
        $s = '<rect class="band" x="0" y="' . round($y($k['max']), 1) . '" width="1400" height="' . round($y($k['min']) - $y($k['max']), 1) . '"/>';
        foreach (['min', 'max'] as $g) $s .= '<line class="grenze" x1="0" x2="1400" y1="' . round($y($k[$g]), 1) . '" y2="' . round($y($k[$g]), 1) . '"/>';
        $grenze = max(Kuehl::LUECKE_AB, 3 * $k['abstand']);
        foreach (Kuehl::ereignisse($k['id'], $von, $bis) as $e) if ($e['art'] === 'luecke') $s .= '<rect class="loch" x="' . round($x(max($von, $e['beginn'])), 1) . '" y="0" width="' . round($x(min($bis, $e['bis'])) - $x(max($von, $e['beginn'])), 1) . '" height="' . $h . '"/>';
        $s .= self::linien(self::zug($z, $w, $x, $y, $k, 7200, $grenze + 7200), $y($k['max']), $y($k['min']), 1400, $h, ' fein');
        $achse = '<svg class="ks-achse" viewBox="0 0 30 ' . $h . '" aria-hidden="true">';
        foreach (['max', 'min'] as $g) $achse .= '<text x="24" y="' . round($y($k[$g]) + 4, 1) . '" text-anchor="end">' . Kuehl::rund($k[$g]) . '°</text>';
        $tage = '';
        for ($i = 0; $i < 14; $i += 2) { $t = Kuehl::tagBeginn(Kuehl::naechsterTag($heute, $i - 13)); $tage .= '<span>' . mb_substr(Kuehl::WOCHENTAGE[(int)date('N', $t)], 0, 2) . ' ' . date('j.', $t) . '</span>'; }
        return '<div class="ks-spk"><small>Letzte 14 Tage</small><div class="ks-14">' . $achse . '</svg><svg class="ks-svg" viewBox="0 0 1400 ' . $h . '" preserveAspectRatio="none" role="img" aria-label="Verlauf der letzten 14 Tage">' . $s . '</svg></div><div class="ks-14t" aria-hidden="true">' . $tage . '</div></div>';
    }

    /** Verlauf eines Tages von 0 bis 24 Uhr */
    private static function tagKurve(array $k, string $tag, array $ereignisse): string {
        $von = Kuehl::tagBeginn($tag); $bis = Kuehl::tagBeginn(Kuehl::naechsterTag($tag));
        [$z, $w] = Kuehl::werte($k['id'], $von, $bis);
        if (!$z) return $von < Kuehl::werteAb() ? '<p class="muted">Die einzelnen Werte dieses Tages sind nach ' . Kuehl::jahre() . ' Jahren gelöscht, die Tageswerte bleiben.</p>' : '';
        $b = Kuehl::bereich($k['id'], $tag);
        [$u, $o] = self::skala($w, $b);
        $B = 370; $H = 196; $l = 30; $r = 32; $ob = 10; $un = 26;
        $x = static fn(float $t): float => $l + ($t - $von) / ($bis - $von) * ($B - $l - $r);
        $y = static fn(float $v): float => $ob + (1 - ($v - $u) / ($o - $u)) * ($H - $ob - $un);
        $s = '<rect class="band" x="' . $l . '" y="' . round($y($b['max']), 1) . '" width="' . ($B - $l - $r) . '" height="' . round($y($b['min']) - $y($b['max']), 1) . '"/>';
        foreach (array_unique([$b['min'], $b['max'], $o]) as $g) $s .= '<line class="' . ($g === $o ? 'gitter' : 'grenze') . '" x1="' . $l . '" x2="' . ($B - $r) . '" y1="' . round($y($g), 1) . '" y2="' . round($y($g), 1) . '"/><text' . ($g === $o ? '' : ' class="fett"') . ' x="' . ($l - 8) . '" y="' . round($y($g) + 4, 1) . '" text-anchor="end">' . Kuehl::rund($g) . ($g === $o ? '' : '°') . '</text>';
        foreach ([0, 6, 12, 18, 24] as $st) $s .= '<text x="' . round($st === 24 ? $B - $r : $x(Kuehl::tagBeginn($tag) + ($bis - $von) * $st / 24), 1) . '" y="' . ($H - 6) . '" text-anchor="middle">' . $st . ($st === 24 ? ' Uhr' : '') . '</text>';
        foreach ($ereignisse as $e) if ($e['art'] === 'luecke') $s .= '<rect class="loch" x="' . round($x(max($von, $e['beginn'])), 1) . '" y="' . $ob . '" width="' . round($x(min($bis, $e['bis'])) - $x(max($von, $e['beginn'])), 1) . '" height="' . ($H - $ob - $un) . '"/>';
        $s .= self::linien(self::zug($z, $w, $x, $y, $b, count($z) > 500 ? 300 : 0, max(Kuehl::LUECKE_AB, 3 * $k['abstand'])), $y($b['max']), $y($b['min']), $B, $H);
        // Beschriftet wird der schlimmste Wert des Tages.
        $hi = array_search(max($w), $w, true); $lo = array_search(min($w), $w, true);
        $m = $w[$hi] > $b['max'] ? $hi : ($w[$lo] < $b['min'] ? $lo : null);
        if ($m !== null) { $rechts = $x($z[$m]) > $B * 0.7; $s .= '<text class="rot-t" x="' . round($x($z[$m]) + ($rechts ? -10 : 10), 1) . '" y="' . round($y($w[$m]) + 5, 1) . '"' . ($rechts ? ' text-anchor="end"' : '') . '>' . Kuehl::grad($w[$m]) . ' °C</text>'; }
        return '<svg class="ks-svg ks-tagk" viewBox="0 0 ' . $B . ' ' . $H . '" role="img" aria-label="Verlauf des Tages, ' . Kuehl::grad(min($w)) . ' bis ' . Kuehl::grad(max($w)) . ' Grad">' . $s . '</svg>';
    }

    // ---- Seite -------------------------------------------------------------------------------------------------------

    public static function seite(array $q, string $meldung): string {
        $darf = self::darf();
        $o = '<div class="qm ks">' . Ansicht::seitenkopf('kuehlschrank', 'QM', 'Kühlschrank') . $meldung;
        $alle = Kuehl::liste();
        $gewaehlt = isset($q['k']) && is_string($q['k']) && ctype_digit($q['k']) ? Kuehl::kuehlschrank((int)$q['k']) : null;
        if (!$alle && !$gewaehlt) {
            return $o . '<section class="card">' . \PraxisherzModul::leer('thermometer', 'Temperaturen von Impfstoff- und Laborkühlschrank lückenlos nachweisen: Praxisherz liest die CSV-Dateien Ihres Messgeräts, fragt bei Abweichungen nach und schreibt den Monatsnachweis.',
                $darf ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/kuehlschrank/einstellungen', ['neu' => '1'])) . '#kuehlschraenke">' . self::sym('plus') . 'Kühlschrank anlegen</a>' : '') . '</section>' . (KuehlEingang::zuPruefen() && $darf ? self::warten() : '') . '</div>';
        }
        $staende = [];
        foreach ($alle as $k) $staende[$k['id']] = Kuehl::stand($k);
        if (!$gewaehlt) {
            foreach (['rot', 'gelb', 'gruen', 'grau'] as $f) foreach ($alle as $k) if ($staende[$k['id']]['farbe'] === $f) { $gewaehlt = $k; break 2; }
        }
        $k = $gewaehlt;
        if ($darf && KuehlEingang::zuPruefen()) $o .= self::warten();
        if ($k['aus']) $o .= '<section class="card ks-alt"><p>' . self::sym('archiv') . '<span><b>' . qm_h($k['name']) . '</b> wird seit ' . Ansicht::d($k['aus']) . ' nicht mehr benutzt. Die Nachweise bleiben abrufbar.</span></p>' . ($alle ? '<a href="' . qm_h(Ansicht::u('/kuehlschrank')) . '">Zu den benutzten Kühlschränken</a>' : '') . '</section>';
        else {
            $o .= '<div class="ks-ampeln' . (count($alle) === 1 ? ' eine' : '') . '">';
            foreach ($alle as $x) $o .= self::ampel($x, $staende[$x['id']], count($alle) > 1, $x['id'] === $k['id']);
            $o .= '</div>';
        }
        [$monat, $tag, $offene] = self::auswahl($k, $q);
        $o .= self::leiste($k, $monat);
        $grenzen = Kuehl::monate($k['id']);
        if (!$grenzen) return $o . self::ersteSchritte($k) . '</div>';
        $e = Kuehl::ereignisse($k['id'], Kuehl::tagBeginn($monat . '-01'), Kuehl::tagBeginn(Kuehl::monatDazu($monat, 1) . '-01'));
        $frage = false;
        foreach ($e as $x) if ($x['offen'] && $x['beginn'] < Kuehl::tagBeginn(Kuehl::naechsterTag($tag)) && $x['schluss'] >= Kuehl::tagBeginn($tag)) $frage = true;
        $o .= '<div class="ks-zwei' . ($frage ? ' frage' : '') . '">' . self::kalender($k, $monat, $tag, $e, $grenzen) . self::tag($k, $tag, $offene) . '</div>';
        return $o . self::nachweise($k, $grenzen, $monat) . '</div>';
    }

    /** Monat und Tag, die gezeigt werden: gewählt, sonst die älteste offene Frage, sonst der letzte Tag mit Werten. */
    private static function auswahl(array $k, array $q): array {
        $offen = Kuehl::offen($k['id']);
        // Abweichungen vor Lücken, je älteste zuerst
        usort($offen, static fn(array $a, array $b): int => ($a['art'] === 'luecke') <=> ($b['art'] === 'luecke') ?: $a['beginn'] <=> $b['beginn']);
        $heute = Kuehl::tagVon(Kuehl::jetzt());
        $tag = is_string($q['tag'] ?? null) && preg_match('/^20\d{2}-\d{2}-\d{2}$/D', $q['tag']) && date('Y-m-d', (int)strtotime($q['tag'] . ' 12:00:00')) === $q['tag'] && $q['tag'] <= $heute ? $q['tag'] : '';
        $monat = Kuehl::monatGueltig($q['monat'] ?? null) && $q['monat'] <= substr($heute, 0, 7) ? $q['monat'] : '';
        if ($tag !== '') return [substr($tag, 0, 7), $tag, $offen];
        foreach ($offen as $e) { $t = Kuehl::tagVon($e['beginn']); if ($monat === '' || substr($t, 0, 7) === $monat) return [substr($t, 0, 7), $t, $offen]; }
        $m = Kuehl::eine('SELECT MAX(tag) AS t FROM kuehl_tage WHERE kuehlschrank = ?' . ($monat !== '' ? ' AND tag LIKE ?' : ''), $monat !== '' ? [$k['id'], $monat . '-%'] : [$k['id']])['t'] ?? null;
        $tag = $m ?? ($monat !== '' && $monat !== substr($heute, 0, 7) ? $monat . '-01' : $heute);
        return [substr($tag, 0, 7), $tag, $offen];
    }

    private static function warten(): string {
        $w = KuehlEingang::wartende();
        return '<div class="ks-warte" role="status">' . self::sym('warnung') . '<span><b>' . (count($w) === 1 ? '1 Datei wartet' : count($w) . ' Dateien warten') . '.</b> ' . qm_h((string)$w[0]['meldung']) . '</span><a class="button secondary" href="' . qm_h(Ansicht::u('/kuehlschrank/datei', ['id' => (int)$w[0]['id']])) . '">Datei prüfen</a></div>';
    }

    private static function ampel(array $k, array $s, bool $wahl, bool $an): string {
        $tag = $wahl ? 'a' : 'section';
        $ab = $wahl ? ' href="' . qm_h(Ansicht::u('/kuehlschrank', ['k' => $k['id']])) . '"' . ($an ? ' aria-current="true"' : '') : '';
        $inhalt = '<span class="ks-licht">' . self::sym(self::AMPEL[$s['farbe']]) . '</span><span class="ks-at"><span class="ks-name">' . self::sym($k['symbol']) . qm_h($k['name']) . '</span><span class="ks-gross">' . qm_h($s['satz']) . '</span></span>';
        if ($s['wert'] !== null) $inhalt .= '<span class="ks-aw"><span class="ks-wert' . ($s['lage'] !== '' ? ' ks-rot' : '') . '">' . Kuehl::grad($s['wert']) . ' °C</span><small>' . qm_h(self::wann($s['zeit'])) . '</small></span>';
        return '<' . $tag . ' class="card ks-ampel ' . $s['farbe'] . '"' . $ab . '>' . $inhalt . self::zweiWochen($k) . '</' . $tag . '>';
    }

    /** Woher die Werte kommen, Datei von Hand, Nachweis des gezeigten Monats, Zahnrad */
    private static function leiste(array $k, string $monat): string {
        $l = KuehlEingang::letzte($k['id']);
        $o = '<div class="ks-leiste"><p class="ks-dat">' . self::sym($l && $l['weg'] === 'mail' ? 'mail' : 'import') . '<span>' . ($l ? 'Daten zuletzt ' . qm_h(self::wann((int)$l['zeit'])) . ' ' . ($l['weg'] === 'mail' ? 'aus der E-Mail gelesen' : 'hochgeladen') : 'Noch keine Datei eingelesen')
            . '<small>Kein Alarm: Praxisherz sieht die Werte erst mit der Datei. Den Alarm gibt das Messgerät.</small></span></p>';
        if (self::darf() && !$k['aus']) $o .= self::ablage($k, $monat, 'Nur nötig, wenn einmal keine E-Mail kam.');
        $o .= '<span class="ks-rechts">' . (Kuehl::monate($k['id']) ? '<a class="button secondary mit-icon" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/kuehlschrank/druck', ['k' => $k['id'], 'monat' => $monat])) . '">' . self::sym('drucken') . 'Monatsnachweis drucken</a>' : '');
        if (self::darf()) $o .= '<a class="ib" href="' . qm_h(Ansicht::u('/kuehlschrank/einstellungen')) . '" title="Kühlschränke, Sollbereich und E-Mail-Empfang einstellen" aria-label="Einstellungen">' . self::sym('einstellungen') . '</a>';
        return $o . '</span></div>';
    }

    private static function ablage(array $k, string $monat, string $klein): string {
        $empfang = $k['absender'] !== '' && KuehlEingang::postabruf() !== null;
        return '<label class="ks-hinein" data-ablage data-ks-hoch data-k="' . $k['id'] . '" data-monat="' . qm_h($monat) . '">' . self::sym('import') . '<span><span class="ks-pcz"><b>CSV-Datei hierher ziehen</b> oder <u>auswählen</u></span><b class="ks-hz">CSV-Datei auswählen</b>'
            . '<small data-ks-stand>' . qm_h($empfang ? $klein : 'Ein PDF des Messgeräts geht als Beleg.') . '</small></span><input type="file" multiple accept=".csv,.txt,.tsv,.pdf,text/csv,application/pdf"></label>';
    }

    /** Kühlschrank ohne Werte: die zwei Wege, wie sie kommen */
    private static function ersteSchritte(array $k): string {
        if (!self::darf()) return '<section class="card">' . \PraxisherzModul::leer('thermometer', 'Noch keine Messwerte.') . '</section>';
        return '<section class="card"><h2>So kommen die Werte hierher</h2><ol class="steps"><li><b>Eine CSV-Datei hochladen</b> (oben hineinziehen), am besten vom letzten Monat. Beim ersten Mal zeigt Praxisherz, welcher Wert der Fühler im Kühlschrank ist, und Sie bestätigen das.</li>'
            . '<li><b>Danach von selbst per E-Mail:</b> Das Messgerät schickt die Datei an Ihr Postfach, Praxisherz liest sie ein. <a href="' . qm_h(Ansicht::u('/kuehlschrank/einstellungen')) . '#empfang">E-Mail-Empfang einrichten</a></li></ol></section>';
    }

    // ---- Kalender ----------------------------------------------------------------------------------------------------

    private static function kalender(array $k, string $monat, string $tag, array $ereignisse, array $grenzen): string {
        $jetzt = Kuehl::jetzt(); $heute = Kuehl::tagVon($jetzt);
        $erster = $monat . '-01'; $letzter = date('Y-m-t', Kuehl::tagBeginn($erster));
        $tage = Kuehl::tage($k['id'], $erster, $letzter);
        $bereiche = Kuehl::bereiche($k['id']);
        $vor = Kuehl::monatDazu($monat, -1); $nach = Kuehl::monatDazu($monat, 1);
        $pfeil = static fn(string $m, string $sym, bool $da, string $grund): string => $da ? '<a class="ib" href="' . qm_h(Ansicht::u('/kuehlschrank', ['k' => $k['id'], 'monat' => $m])) . '" title="' . Kuehl::monatText($m) . '" aria-label="' . Kuehl::monatText($m) . '">' . self::sym($sym) . '</a>'
            : '<span class="ib ks-aus" title="' . $grund . '" aria-hidden="true">' . self::sym($sym) . '</span>';
        $o = '<section class="card ks-kalender" id="monat"><div class="zeitkopf ks-monat"><h2>' . Kuehl::monatText($monat) . '</h2>' . $pfeil($vor, 'zurueck', $vor >= $grenzen[0], 'Keine früheren Werte') . $pfeil($nach, 'weiter', $nach <= substr($heute, 0, 7), Kuehl::monatText($nach) . ' hat noch nicht begonnen') . '</div>';
        $o .= '<div class="ks-wt" aria-hidden="true"><span>' . implode('</span><span>', ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']) . '</span></div><div class="ks-tage">' . str_repeat('<span class="ks-tag leer"></span>', (int)date('N', Kuehl::tagBeginn($erster)) - 1);
        $warm = $kalt = $fehlt = false;
        for ($t = $erster; $t <= $letzter; $t = Kuehl::naechsterTag($t)) {
            if ($t > $heute) { $o .= '<span class="ks-tag leer zukunft"><span class="ks-nr">' . (int)substr($t, 8) . '</span></span>'; continue; }
            $a = Kuehl::tagBeginn($t); $e = Kuehl::tagBeginn(Kuehl::naechsterTag($t));
            $w = $tage[$t] ?? null; $b = Kuehl::bereich(0, $t, $bereiche);
            $rand = $w ? Kuehl::teilweise($k, $w, $ereignisse) : '';
            $offen = $geklaert = $luecke = $loffen = false;
            foreach ($ereignisse as $x) {
                if ($x['beginn'] >= $e || $x['schluss'] < $a) continue;
                if ($x['art'] === 'luecke') { $luecke = true; if ($x['offen']) $loffen = true; else $geklaert = true; }
                elseif ($x['offen']) $offen = true; else $geklaert = true;
            }
            $zuWarm = $w && $w['max'] > $b['max']; $zuKalt = $w && $w['min'] < $b['min'];
            $warm = $warm || $zuWarm; $kalt = $kalt || $zuKalt; $fehlt = $fehlt || $luecke || !$w || ($rand !== '' && $t !== $heute);
            $kl = array_filter(['ks-tag', $offen ? 'offen' : '', $luecke || ($rand !== '' && $t !== $heute) || (!$w && $t >= $grenzen[0] . '-01') ? 'luecke' : '', $loffen && !$offen ? 'loffen' : '', $t === $heute ? 'heute' : '', $t === $tag ? 'gewaehlt' : '', $zuWarm ? 'warm' : '', $zuKalt ? 'kalt' : '']);
            $stand = $offen ? '<span class="ks-st rot">offen</span>' : ($loffen ? '<span class="ks-st gelb">offen</span>' : ($geklaert ? '<span class="ks-st">' . self::sym('haken') . '<span>geklärt</span></span>' : ($rand !== '' && ($t !== $heute || str_contains($rand, 'ab')) ? '<span class="ks-st' . (str_contains($rand, 'ab') ? '' : ' gelb zeit') . '">' . (str_contains($rand, 'ab') ? 'ab ' : 'bis ') . date('H:i', str_contains($rand, 'ab') ? $w['erste'] : $w['letzte']) . '</span>' : ($t === $heute && $w ? '<span class="ks-st"><span>bis </span>' . date('H:i', $w['letzte']) . '</span>' : ''))));
            $text = Kuehl::WOCHENTAGE[(int)date('N', $a)] . ', ' . (int)substr($t, 8) . '. ' . Kuehl::MONATSNAMEN[(int)substr($t, 5, 2)] . ': ' . ($w ? Kuehl::grad($w['min']) . ' bis ' . Kuehl::grad($w['max']) . ' Grad' : 'keine Werte') . ($offen || $loffen ? ', Antwort fehlt' : ($geklaert ? ', geklärt' : '')) . ($rand !== '' ? ', nur ' . $rand : '');
            $o .= '<a class="' . implode(' ', $kl) . '" data-ks-tag href="' . qm_h(Ansicht::u('/kuehlschrank', ['k' => $k['id'], 'tag' => $t])) . '" aria-label="' . qm_h($text) . '"' . ($t === $tag ? ' aria-current="date"' : '') . '><span class="ks-nr">' . (int)substr($t, 8) . '</span>' . $stand
                . '<span class="ks-w">' . ($w ? '<span' . ($zuKalt ? ' class="r"' : '') . '>' . Kuehl::grad($w['min']) . '</span><i>–</i><b' . ($zuWarm ? ' class="r"' : '') . '>' . Kuehl::grad($w['max']) . '</b>' : '<i class="nichts">–</i>') . '</span>' . ($w ? self::balken($w, $b) : '') . '</a>';
        }
        $rest = (7 - (int)date('N', Kuehl::tagBeginn($letzter))) % 7;
        $b = Kuehl::bereich(0, $letzter, $bereiche);
        $o .= str_repeat('<span class="ks-tag leer"></span>', $rest) . '</div><p class="ks-leg"><span>Je Tag: <span class="ks-pc">niedrigster –</span> höchster Wert in °C</span><span><i class="l soll"></i>Sollbereich ' . self::bereich($b) . '</span><span><i class="l ist"></i>gemessen</span>'
            . ($warm || $kalt ? '<span><i class="l zu"></i>' . implode(' oder ', array_filter([$warm ? 'zu warm' : '', $kalt ? 'zu kalt' : ''])) . '</span>' : '') . ($fehlt ? '<span><i class="l grau"></i>Werte fehlten</span>' : '') . '</p>';
        return $o . '</section>';
    }

    /** Balken einer Kachel: Sollbereich hell, gemessener Bereich dunkel, außerhalb rot */
    private static function balken(array $w, array $b): string {
        $u = $b['min'] - 200; $o = $b['max'] + 400;
        $x = static fn(int $v): float => round(max(0, min(120, ($v - $u) / ($o - $u) * 120)), 1);
        $teil = static fn(string $k, int $v1, int $v2): string => $v2 > $v1 && $x($v2) - $x($v1) > 0 ? '<rect class="' . $k . '" x="' . $x($v1) . '" width="' . ($x($v2) - $x($v1)) . '" height="6"/>' : '';
        return '<svg class="ks-bar" viewBox="0 0 120 6" preserveAspectRatio="none" aria-hidden="true"><rect class="hg" width="120" height="6"/>' . $teil('soll', $b['min'], $b['max'])
            . $teil('ist', max($w['min'], $b['min']), min($w['max'], $b['max'])) . $teil('zu', max($w['min'], $b['max']), $w['max']) . $teil('zu', $w['min'], min($w['max'], $b['min'])) . '</svg>';
    }

    // ---- Der gewählte Tag --------------------------------------------------------------------------------------------

    private static function tag(array $k, string $tag, array $offene): string {
        $a = Kuehl::tagBeginn($tag); $b = Kuehl::tagBeginn(Kuehl::naechsterTag($tag)); $heute = $tag === Kuehl::tagVon(Kuehl::jetzt());
        $e = array_values(array_filter(Kuehl::ereignisse($k['id'], $a, $b, true), static fn(array $x): bool => $x['beginn'] < $b && $x['schluss'] >= $a));
        $w = Kuehl::tage($k['id'], $tag, $tag)[$tag] ?? null;
        $rand = $w ? Kuehl::teilweise($k, $w, $e) : '';   // z. B. „Werte bis 08:10 Uhr“
        $offen = array_values(array_filter($e, static fn(array $x): bool => $x['offen'] === 1));
        $lang = array_values(array_filter($e, static fn(array $x): bool => !$x['kurz']));
        $kurz = array_values(array_filter($e, static fn(array $x): bool => (bool)$x['kurz']));
        $marke = $offen ? Ansicht::tag('Antwort fehlt', array_filter($offen, static fn(array $x): bool => $x['art'] !== 'luecke') ? 'err' : 'warn') : ($lang ? Ansicht::tag('geklärt', 'ok') : ($rand !== '' ? Ansicht::tag($heute ? 'bisher in Ordnung' : 'unvollständig', $heute ? 'ok' : (str_contains($rand, 'bis') ? 'warn' : '')) : ($w ? Ansicht::tag('in Ordnung', 'ok') : Ansicht::tag('keine Werte'))));
        $o = '<section class="card ks-detail" id="tag"><div class="kartenkopf"><h2>' . Kuehl::WOCHENTAGE[(int)date('N', $a)] . ', ' . (int)substr($tag, 8) . '. ' . Kuehl::MONATSNAMEN[(int)substr($tag, 5, 2)] . '</h2>' . $marke . '</div>';
        foreach ($lang as $x) $o .= '<p class="ks-satz">' . self::satz($x, $tag) . '</p>';
        if (!$lang) $o .= '<p class="ks-satz">' . ($w ? ($rand !== '' ? 'Gemessene Zeit' : ($heute ? 'Bisher' : 'Den ganzen Tag')) . ($kurz ? ' in Ordnung' : ' im Sollbereich') . ': ' . Kuehl::grad($w['min']) . ' bis ' . Kuehl::grad($w['max']) . ' °C.' : 'An diesem Tag gibt es keine Messwerte.') . '</p>';
        if ($rand !== '') $o .= '<p class="muted ks-kurz">Nur ' . $rand . '.' . ($heute || !str_contains($rand, 'bis') ? '' : ' Für den Rest des Tages ist noch keine Datei da.') . '</p>';
        if ($kurz) $o .= '<p class="muted ks-kurz">' . (count($kurz) === 1 ? 'Einmal kurz' : count($kurz) . '-mal kurz') . ' außerhalb (bis ' . Kuehl::bereich($k['id'], $tag)['toleranz'] . ' Min. ohne Rückfrage).</p>';
        $o .= self::tagKurve($k, $tag, $lang);
        $darf = self::darf();
        // Mehrere offene Abweichungen eines Tages beantwortet ein Klick (häufig: Kühlschrank eingeräumt); Lücken haben eigene Antworten.
        foreach ([array_filter($offen, static fn(array $x): bool => $x['art'] !== 'luecke'), array_filter($offen, static fn(array $x): bool => $x['art'] === 'luecke')] as $gruppe) {
            if (!$gruppe) continue;
            $gruppe = array_values($gruppe);
            if (!$darf) { $o .= '<p class="muted">Die Antwort trägt ein, wer das Recht „Kühlschrank“ hat.</p>'; continue; }
            $erneut = array_values(array_filter($gruppe, static fn(array $x): bool => (bool)$x['erneut']));
            $o .= '<div class="ks-form">' . ($erneut ? '<p class="ks-neu">' . self::sym('info') . '<span>Nach der Antwort kamen weitere Werte dazu, es dauerte länger oder war schlimmer. Frühere Antwort: ' . qm_h(self::antwort($erneut[0]['antworten'][0])) . '</span></p>' : '')
                . self::frage($k, $gruppe) . '</div>';
        }
        foreach ($lang as $x) if (!$x['offen'] && $x['antworten']) {
            $l = $x['antworten'][0];
            $o .= '<div class="ks-fertig"><p><b>' . qm_h(KuehlNachweis::was($l)) . '</b><small>' . (count($lang) > 1 ? 'zu ' . date('H:i', max($a, $x['beginn'])) . ' Uhr, ' : '') . qm_h($l['name']) . ', ' . qm_h(self::wann($l['zeit'])) . '</small></p>';
            foreach (array_slice($x['antworten'], 1) as $alt) $o .= '<p class="ks-frueher"><small>Früher: ' . qm_h(self::antwort($alt)) . '</small></p>';
            if ($darf) $o .= '<details class="ks-aendern"><summary class="ib" title="Antwort ändern (die bisherige bleibt sichtbar)" aria-label="Antwort ändern">' . self::sym('bearbeiten') . '</summary><div class="ks-form">' . self::frage($k, [$x], $l) . '</div></details>';
            $o .= '</div>';
        }
        // Wartet anderswo noch eine Frage: gleich dorthin
        $andere = array_values(array_filter($offene, static fn(array $x): bool => !($x['beginn'] < $b && $x['schluss'] >= $a)));
        if (!$offen && $andere) $o .= '<p class="ks-naechste"><a class="button secondary" href="' . qm_h(Ansicht::u('/kuehlschrank', ['k' => $k['id'], 'tag' => Kuehl::tagVon($andere[0]['beginn'])])) . '#tag">Zur offenen Frage am ' . date('d.m.', $andere[0]['beginn']) . '</a></p>';
        return $o . '</section>';
    }

    private static function antwort(array $a): string { return KuehlNachweis::was($a) . ' (' . $a['name'] . ', ' . date('d.m.Y H:i', $a['zeit']) . ')'; }

    /** „Zu warm von 12:50 bis 13:10 Uhr, höchstens 11,3 °C. Danach wieder im Sollbereich.“ */
    private static function satz(array $e, string $tag): string {
        $u = static fn(int $t): string => (Kuehl::tagVon($t) === $tag ? '' : date('d.m. ', $t)) . date('H:i', $t);
        $zeit = '<b>' . $u($e['beginn']) . ' bis ' . $u($e['bis']) . ' Uhr</b>';
        if ($e['art'] === 'luecke') return 'Keine Werte von ' . $zeit . ' (' . Kuehl::dauer($e['bis'] - $e['beginn']) . '). Davor ' . Kuehl::grad($e['min']) . ', danach ' . Kuehl::grad($e['max']) . ' °C.';
        $grad = $e['art'] === 'warm' ? ', höchstens <b class="ks-rot">' . Kuehl::grad($e['max']) : ', niedrigster Wert <b class="ks-rot">' . Kuehl::grad($e['min']);
        if ($e['ende'] === 0) return 'Zu ' . $e['art'] . ' seit <b>' . $u($e['beginn']) . ' Uhr</b>' . $grad . '&nbsp;°C</b>. Letzter Wert um ' . $u($e['letzte']) . ' Uhr.';
        $luecke = $e['ende'] === $e['letzte'];   // endete mit einer Lücke
        return 'Zu ' . $e['art'] . ($luecke && $e['ende'] === $e['beginn'] ? ' um <b>' . $u($e['beginn']) . ' Uhr</b>' : ' von ' . $zeit) . $grad . '&nbsp;°C</b>. ' . ($luecke ? 'Danach fehlen Werte.' : 'Danach wieder im Sollbereich.');
    }

    private static function frage(array $k, array $gruppe, ?array $alt = null): string {
        $art = $gruppe[0]['art'];
        foreach ($gruppe as $x) if ($x['art'] === 'warm') $art = 'warm';
        $wahl = [];
        foreach ($gruppe as $x) $wahl += Kuehl::auswahl($k, $x['art']);
        foreach ($alt['wahl'] ?? [] as $t) $wahl += [$t => 'haken'];
        $o = self::form('kuehl-antwort', ['ereignis' => array_column($gruppe, 'id'), 'k' => $k['id'], 'aendern' => $alt ? '1' : ''], '', Ansicht::u('/kuehlschrank'), ' data-ks-frage')
            . '<fieldset class="ks-fs"><legend class="ks-frage">Was wurde unternommen?' . (count($gruppe) > 1 ? ' <small>gilt für alle ' . count($gruppe) . '</small>' : '') . '</legend><div class="ks-antw">';
        foreach ($wahl as $t => $s) $o .= '<label class="ks-a"><input type="checkbox" name="wahl[]" value="' . qm_h($t) . '"' . (in_array($t, $alt['wahl'] ?? [], true) ? ' checked' : '') . '>' . self::sym($s) . '<span>' . qm_h($t) . '</span></label>';
        $o .= '</div><input type="text" class="ks-text" name="text" maxlength="' . Kuehl::TEXT_MAX . '" value="' . qm_h($alt['text'] ?? '') . '" placeholder="' . ($art === 'luecke' ? 'Eigener Text, z. B. abgelesener Wert' : 'Eigener Text (freiwillig)') . '" aria-label="Eigener Text"></fieldset>';
        if (!$alt && $art !== 'luecke' && $k['symbol'] !== 'thermometer') {
            $was = ['spritze' => 'Impfstoffe', 'tablette' => 'Medikamente'][$k['symbol']] ?? 'Inhalte';
            $o .= '<p class="ks-hin">Betroffene ' . $was . ' bis zur Klärung nicht verwenden. Was noch brauchbar ist, steht in der Fachinformation oder sagt der Hersteller.</p>';
        }
        return $o . '<div class="ks-ab"><button class="button primary mit-icon ks-ok">' . self::sym('haken') . ($alt ? 'Ändern' : 'Eintragen') . '</button><small data-ks-fehlt hidden>Bitte zuerst eine Antwort wählen oder schreiben.</small><small data-ks-wer>als ' . qm_h(Ansicht::$name) . ',<br>' . qm_h(self::wann(Kuehl::jetzt())) . '</small></div></form>';
    }

    // ---- Monatsnachweise ---------------------------------------------------------------------------------------------

    private static function nachweise(array $k, array $grenzen, string $monat): string {
        $kachel = static function (string $m) use ($k, $monat): string {
            $s = Kuehl::monatStand($k, $m); $t = Kuehl::monatText($m); $q = ['k' => $k['id'], 'monat' => $m];
            $o = '<li class="ks-m' . ($m === $monat ? ' an' : '') . '"><a class="ks-mn" href="' . qm_h(Ansicht::u('/kuehlschrank', $q)) . '#monat"><b>' . $t . '</b></a><span class="ks-kn">';
            foreach (KuehlEingang::belege($k['id'], $m) as $b) $o .= '<a class="ib" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/kuehlschrank/beleg/' . (int)$b['id'] . '.pdf')) . '" title="Bericht des Messgeräts: ' . qm_h($b['name']) . '" aria-label="Bericht des Messgeräts ' . $t . '">' . self::sym('beleg') . '</a>';
            if ($s['art'] !== 'leer') $o .= '<a class="ib" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/kuehlschrank/druck', $q)) . '" title="' . $t . ' drucken" aria-label="' . $t . ' drucken">' . self::sym('drucken') . '</a><a class="ib" href="' . qm_h(Ansicht::u('/kuehlschrank/nachweis.pdf', $q)) . '" title="' . $t . ' als PDF" aria-label="' . $t . ' als PDF">' . self::sym('pdf') . '</a>';
            return $o . '</span>' . Ansicht::tag($s['text'], $s['stufe']) . '</li>';
        };
        $liste = [];
        for ($m = $grenzen[1]; $m >= $grenzen[0] && count($liste) < 240; $m = Kuehl::monatDazu($m, -1)) $liste[] = $m;
        $o = '<section class="card" id="nachweise"><div class="kartenkopf"><h2>Monatsnachweis</h2>' . \PraxisherzModul::hilfe('Entsteht von selbst aus den eingelesenen Werten: Tageswerte, Abweichungen und was unternommen wurde. „Vollständig“ heißt: keine offene Frage, keine unbeantwortete Lücke, Werte bis zum Monatsende.') . '</div><ul class="ks-mk">';
        foreach (array_slice($liste, 0, 4) as $m) $o .= $kachel($m);
        $o .= '</ul>';
        if (count($liste) > 4) {
            $o .= '<details class="ks-mehr"' . (array_search($monat, $liste, true) > 3 ? ' open' : '') . '><summary>Ältere Monate</summary><ul class="ks-mk">';
            foreach (array_slice($liste, 4) as $m) $o .= $kachel($m);
            $o .= '</ul></details>';
        }
        return $o . '</section>';
    }

    // ---- Datei prüfen ------------------------------------------------------------------------------------------------

    public static function datei(array $d, string $meldung): string {
        $o = '<div class="qm ks">' . Ansicht::seitenkopf('kuehlschrank', 'QM', 'Kühlschrank') . $meldung;
        $hier = Ansicht::u('/kuehlschrank/datei', ['id' => $d['id']]);
        $o .= '<section class="card ks-datei"><div class="kartenkopf"><h2>' . qm_h($d['name']) . '</h2>' . Ansicht::tag($d['weg'] === 'mail' ? 'aus der E-Mail' : 'hochgeladen') . '</div><p class="ks-satz">' . qm_h($d['meldung']) . '</p>'
            . '<p class="muted">' . qm_h(self::wann($d['zeit'])) . ($d['von'] !== '' ? ' · von ' . qm_h($d['von']) : '') . ($d['betreff'] !== '' ? ' · „' . qm_h($d['betreff']) . '“' : '') . '</p>';
        $weg = self::form('kuehl-verwerfen', ['id' => $d['id']], 'inline', $hier) . '<button class="secondary mit-icon" data-loeschen="Datei verwerfen?">' . self::sym('loeschen') . 'Verwerfen</button></form>';
        $alle = Kuehl::liste();
        if (!in_array($d['status'], ['wartet', 'fehler'], true)) return $o . '<p>Diese Datei ist erledigt.</p></section></div>';
        if (!$alle) return $o . '<p><a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/kuehlschrank/einstellungen', ['neu' => '1'])) . '#kuehlschraenke">' . self::sym('plus') . 'Kühlschrank anlegen</a> ' . $weg . '</p></section></div>';
        if (!KuehlEingang::pfad($d['id'])) return $o . '<p>' . $weg . '</p></section></div>';
        if ($d['art'] === 'pdf') {
            $o .= self::form('kuehl-bestaetigen', ['id' => $d['id']], '', $hier) . '<div class="form-zwei"><label>Kühlschrank<select name="wahl[kuehlschrank]">';
            foreach ($alle as $k) $o .= '<option value="' . $k['id'] . '">' . qm_h($k['name']) . '</option>';
            return $o . '</select></label><label class="feld-kurz">Monat<input type="month" name="wahl[monat]" required value="' . qm_h($d['monat']) . '"></label></div><div class="ks-ab"><button class="primary mit-icon">' . self::sym('haken') . 'Als Beleg ablegen</button></div></form><div class="ks-verwerfen">' . $weg . '</div></section></div>';
        }
        try { $v = KuehlEingang::vorschau($d); } catch (\InvalidArgumentException $e) {
            return $o . ($e->getMessage() !== $d['meldung'] ? '<p class="error">' . qm_h($e->getMessage()) . '</p>' : '') . '<p>Hilft das nicht, schicken Sie uns bitte einen kurzen Ausschnitt der Datei (Kopfzeile und zwei, drei Zeilen).</p><p>' . $weg . '</p></section></div>';
        }
        $eins = count($alle) === 1;
        $o .= self::form('kuehl-bestaetigen', ['id' => $d['id']], '', $hier);
        foreach ($alle as $k) {
            $o .= '<fieldset class="ks-wahl"><legend>' . ($eins ? 'Welcher Wert ist der Fühler im Kühlschrank „' . qm_h($k['name']) . '“?' : self::sym($k['symbol']) . qm_h($k['name'])) . '</legend>';
            foreach ($v['reihen'] as $key => $r) {
                $o .= '<label class="ks-r"><input type="radio" name="wahl[' . $k['id'] . ']" value="' . qm_h($key) . '"' . ($v['wahl'][$k['id']] === $key ? ' checked' : '') . '><span><b>' . qm_h($r['name']) . '</b><small>' . Kuehl::grad($r['min']) . ' bis ' . Kuehl::grad($r['max']) . ' °C, meist um ' . Kuehl::grad($r['median'])
                    . ' °C · ' . number_format($r['anzahl'], 0, ',', '.') . ($r['anzahl'] === 1 ? ' Wert' : ' Werte') . ' vom ' . date('d.m.Y H:i', $r['erste']) . ' bis ' . date('d.m.Y H:i', $r['letzte']) . '</small></span>'
                    . ($r['median'] < $k['min'] - 100 || $r['median'] > $k['max'] + 100 ? Ansicht::tag('eher nicht', 'warn') : Ansicht::tag('passt zum Sollbereich', 'ok')) . '</label>';
            }
            if (!$eins) $o .= '<label class="ks-r"><input type="radio" name="wahl[' . $k['id'] . ']" value=""' . ($v['wahl'][$k['id']] === '' ? ' checked' : '') . '><span>nicht in dieser Datei</span></label>';
            $o .= '</fieldset>';
        }
        $weiter = [];
        if ($v['fahrenheit']) $weiter[] = 'Die Datei nennt Fahrenheit, hier steht alles schon in °C.';
        if ($v['mittel']) $weiter[] = 'In der Datei stehen auch Kleinst- und Höchstwerte je Zeile: Die gewählte Spalte ist wahrscheinlich ein Mittelwert, kurze Spitzen fehlen darin. Bitte am Messgerät möglichst Einzelwerte ausgeben lassen.';
        if ($v['utc']) $weiter[] = 'Die Zeiten stehen in der Datei als UTC und werden in Ortszeit umgerechnet.';
        if ($v['unlesbar'] + $v['zukunft'] > 0) $weiter[] = ($v['unlesbar'] + $v['zukunft']) . ' Zeilen sind nicht lesbar oder liegen in der Zukunft und werden ausgelassen.';
        return $o . '<p class="muted">Bitte auch Datum und Uhrzeit vergleichen. Gleich aufgebaute Dateien liest Praxisherz danach von selbst ein. ' . qm_h(implode(' ', $weiter)) . '</p><div class="ks-ab"><button class="primary mit-icon">' . self::sym('haken') . 'Stimmt, einlesen</button></div></form><div class="ks-verwerfen">' . $weg . '</div></section></div>';
    }

    // ---- Einstellungen -----------------------------------------------------------------------------------------------

    public static function einstellungen(array $q, string $meldung): string {
        $hier = Ansicht::u('/kuehlschrank/einstellungen');
        $admin = !empty(Ansicht::$r['admin']);
        $alle = Kuehl::liste(true);
        $bearb = isset($q['k']) && is_string($q['k']) && ctype_digit($q['k']) ? Kuehl::kuehlschrank((int)$q['k']) : null;
        $neu = !$bearb && (($q['neu'] ?? '') === '1' || !$alle);
        $o = '<div class="qm ks">' . Ansicht::seitenkopf('kuehlschrank', 'QM', 'Kühlschrank') . $meldung . '<p class="ks-zurueck"><a href="' . qm_h(Ansicht::u('/kuehlschrank')) . '">' . self::sym('zurueck') . 'Zum Kühlschrank</a></p><div data-einst>';

        // Kühlschränke
        $o .= '<section class="card" id="kuehlschraenke" data-symbol="thermometer"><div class="kartenkopf"><h2>Kühlschränke</h2>' . ($neu || $bearb ? '' : '<a class="ib haupt" href="' . qm_h($hier) . '?neu=1#kuehlschraenke" title="Kühlschrank anlegen" aria-label="Kühlschrank anlegen">' . self::sym('plus') . '</a>') . '</div>';
        if ($neu || $bearb) $o .= self::formular($bearb, $hier, $admin);
        $o .= '<ul class="ks-liste">';
        foreach ($alle as $k) {
            if ($bearb && $bearb['id'] === $k['id']) continue;
            $o .= '<li><span class="ks-ls">' . self::sym($k['symbol']) . '</span><span class="ks-lt"><b>' . qm_h($k['name']) . '</b><small>' . self::bereich($k) . ', Werte ' . Kuehl::ERWARTET[$k['erwartet']] . ($k['absender'] !== '' ? ', per E-Mail von ' . qm_h($k['absender']) : '') . '</small></span>'
                . ($k['aus'] ? Ansicht::tag('nicht mehr benutzt') . '<a class="ib" href="' . qm_h(Ansicht::u('/kuehlschrank', ['k' => $k['id']])) . '" title="Nachweise ansehen" aria-label="Nachweise ansehen">' . self::sym('ansehen') . '</a>' : '')
                . '<a class="ib" href="' . qm_h($hier) . '?k=' . $k['id'] . '#kuehlschraenke" title="Bearbeiten" aria-label="' . qm_h($k['name']) . ' bearbeiten">' . self::sym('bearbeiten') . '</a></li>';
        }
        $o .= '</ul></section>';

        // E-Mail
        $o .= self::empfang(Kuehl::liste(), $hier, $admin);

        $o .= '<details class="fold" id="messgeraet" data-symbol="geraet"><summary><h2>Messgerät</h2></summary><p>Praxisherz arbeitet mit jedem Messgerät, das seine Werte als <b>CSV-Datei</b> ausgibt oder per E-Mail schickt. Gebraucht werden Datum, Uhrzeit und Temperatur je Messung.</p>'
            . '<ul><li>Der Fühler gehört in die Mitte des Kühlschranks, nicht an die Rückwand oder in die Tür. Ein Metallblock am Fühler (Zubehör) dämpft kurze Schwankungen beim Öffnen der Tür.</li>'
            . '<li>Den <b>Alarm</b> bei falscher Temperatur oder Stromausfall gibt das Messgerät oder seine App. Bitte dort einschalten und die Handynummer oder E-Mail-Adresse eintragen, die auch am Wochenende gelesen wird.</li>'
            . '<li>Ein PDF des Messgeräts wird als Beleg zum Monat abgelegt. Die Werte liest Praxisherz nur aus der CSV-Datei, weil die Kurve im PDF vereinfacht ist.</li></ul>'
            . '<details class="how"><summary>TFA Dostmann WeatherHub mit Observer</summary><ol class="steps"><li>Nötig sind das Gateway am Netzwerkkabel und ein Sender mit Kabelfühler, der für „Observer“ geeignet ist. Mit den einfachen Sendern gibt es Meldungen in der App, aber keine regelmäßigen Dateien.</li>'
            . '<li>Im Observer-Portal den regelmäßigen Bericht als <b>CSV</b> einschalten, am besten täglich, sonst wöchentlich oder monatlich. Als Empfänger die E-Mail-Adresse eintragen, die Praxisherz abruft.</li><li>Die Absenderadresse dieser E-Mails beim Kühlschrank eintragen, dazu als Kennung den Namen des Senders, wenn mehrere Kühlschränke überwacht werden.</li></ol>'
            . '<p class="muted">Diese Anleitung ist noch nicht an einem Gerät geprüft, die Bezeichnungen im Portal können abweichen.</p></details></details>';

        // Dateien
        $dateien = KuehlEingang::verlauf();
        $o .= '<details class="fold" id="dateien" data-symbol="verlauf"><summary><h2>Eingelesene Dateien</h2>' . (($n = KuehlEingang::zuPruefen()) ? Ansicht::tag($n . ' zu prüfen', 'warn') : '') . '</summary>';
        if (!$dateien) $o .= '<p class="leerstand">Noch keine Dateien.</p>';
        $o .= '<ul class="ks-liste">';
        foreach ($dateien as $d) {
            $st = $d['status'];
            $o .= '<li><span class="ks-ls">' . self::sym($d['weg'] === 'mail' ? 'mail' : 'import') . '</span><span class="ks-lt"><b>' . qm_h($d['name']) . '</b><small>' . qm_h(self::wann((int)$d['zeit'])) . ($d['kname'] ? ' · ' . qm_h($d['kname']) : '') . ((int)$d['erste'] ? ' · Werte ' . date('d.m.', (int)$d['erste']) . ' bis ' . date('d.m.Y', (int)$d['letzte']) : '') . '<br>' . qm_h($d['meldung']) . '</small></span>';
            if (in_array($st, ['wartet', 'fehler'], true)) $o .= Ansicht::tag('zu prüfen', 'warn') . '<a class="ib" href="' . qm_h(Ansicht::u('/kuehlschrank/datei', ['id' => (int)$d['id']])) . '" title="Datei prüfen" aria-label="Datei prüfen">' . self::sym('ansehen') . '</a>';
            elseif ($st === 'beleg') $o .= '<a class="ib" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/kuehlschrank/beleg/' . (int)$d['id'] . '.pdf')) . '" title="PDF ansehen" aria-label="PDF ansehen">' . self::sym('ansehen') . '</a>' . self::form('kuehl-beleg-loeschen', ['id' => (int)$d['id']], 'inline', $hier) . '<button class="ib rot" data-loeschen="Beleg löschen?" title="Beleg löschen" aria-label="Beleg löschen">' . self::sym('loeschen') . '</button></form>';
            elseif ($st === 'ok' && $admin && (int)$d['neu'] > 0) $o .= self::form('kuehl-zuruecknehmen', ['id' => (int)$d['id']], 'inline', $hier) . '<button class="ib" data-frage="Werte wieder entfernen?" title="Zurücknehmen: falscher Kühlschrank oder Fühler" aria-label="Zurücknehmen">' . self::sym('rueckgaengig') . '</button></form>';
            elseif ($st === 'zurueck' || $st === 'verworfen') $o .= Ansicht::tag($st === 'zurueck' ? 'zurückgenommen' : 'verworfen');
            $o .= '</li>';
        }
        $o .= '</ul></details>';

        // Aufbewahrung
        $o .= '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><p>Einzelne Messwerte und die PDF-Belege werden nach dieser Zeit gelöscht. Tageswerte, Abweichungen und Antworten bleiben, der Monatsnachweis also auch.</p>';
        $o .= $admin ? self::form('kuehl-jahre', [], '', $hier . '#aufbewahrung') . '<label class="feld-kurz">Einzelne Messwerte aufbewahren (Jahre)<input type="number" name="jahre" min="1" max="20" required value="' . Kuehl::jahre() . '"></label><button class="primary">Speichern</button></form>'
            : '<p class="muted">Zurzeit ' . Kuehl::jahre() . ' Jahre. Ändern können das Admins.</p>';
        return $o . '</details></div></div>';
    }

    private static function formular(?array $k, string $hier, bool $admin): string {
        $w = static fn(string $f, string $v = ''): string => qm_h((string)($k[$f] ?? $v));
        $o = self::form('kuehl-speichern', ['id' => $k['id'] ?? 0], 'ks-kform', $hier . ($k ? '?k=' . $k['id'] : '?neu=1')) . '<label class="feld-mittel">Name<input type="text" name="name" maxlength="60" required value="' . $w('name', Kuehl::liste(true) ? '' : 'Impfstoffkühlschrank') . '"></label>'
            . '<fieldset class="ks-sym"><legend>Inhalt</legend>';
        foreach (Kuehl::SYMBOLE as $s => $t) $o .= '<label><input type="radio" name="symbol" value="' . $s . '"' . (($k['symbol'] ?? 'spritze') === $s ? ' checked' : '') . '>' . self::sym($s) . $t . '</label>';
        $o .= '</fieldset><div class="ks-von"><label>Sollbereich von<input type="text" inputmode="decimal" name="min" required value="' . Kuehl::rund($k['min'] ?? 200) . '"></label><label>bis (°C)<input type="text" inputmode="decimal" name="max" required value="' . Kuehl::rund($k['max'] ?? 800) . '"></label></div>'
            . '<label class="feld-mittel">Werte kommen<select name="erwartet">';
        foreach (Kuehl::ERWARTET as $s => $t) $o .= '<option value="' . $s . '"' . (($k['erwartet'] ?? 'tag') === $s ? ' selected' : '') . '>' . $t . '</option>';
        $o .= '</select><small>Bleiben sie aus, erscheint am nächsten Praxistag ein gelber Hinweis.</small></label>'
            . '<label class="feld-mittel">Absender der E-Mails<input type="text" name="absender" maxlength="600" value="' . $w('absender') . '" placeholder="z. B. bericht@example.org" autocomplete="off"><small>Adresse, von der das Messgerät schickt. Leer = nur von Hand hochladen.</small></label>';
        $weitere = $k && ($k['kennung'] !== '' || $k['toleranz'] > 0);
        $o .= '<details class="how"' . ($weitere || count(Kuehl::liste()) > ($k ? 1 : 0) ? ' open' : '') . '><summary>Weitere Angaben</summary><label class="feld-mittel">Kennung des Geräts<input type="text" name="kennung" maxlength="60" value="' . $w('kennung') . '" autocomplete="off"><small>Bei mehreren Kühlschränken: Name oder Nummer des Senders, wie sie in Datei, Dateiname oder Betreff steht.</small></label>'
            . '<label class="feld-mittel">Kurze Abweichungen ohne Rückfrage (Minuten)<input type="number" name="toleranz" min="0" max="120" value="' . (int)($k['toleranz'] ?? 0) . '"><small>0 = bei jeder nachfragen. Kürzere stehen nur als Anzahl im Nachweis.</small></label></details>';
        if ($k && $admin && Kuehl::monate($k['id'])) $o .= '<label class="check"><input type="checkbox" name="rueckwirkend" value="1"> Sollbereich und Minuten auch für frühere Werte (sonst ab heute)</label>';
        $o .= '<div class="ks-ab"><button class="primary">' . ($k ? 'Speichern' : 'Anlegen') . '</button><a class="button secondary" href="' . qm_h(Kuehl::liste(true) ? $hier : Ansicht::u('/kuehlschrank')) . '">Abbrechen</a></div></form>';
        if ($k) {
            $o .= '<div class="ks-verwerfen">' . self::form('kuehl-aus', ['id' => $k['id'], 'aus' => $k['aus'] ? '0' : '1'], 'inline', $hier) . '<button class="secondary">' . ($k['aus'] ? 'Wieder benutzen' : 'Nicht mehr benutzen') . '</button></form>'
                . ($admin ? self::form('kuehl-loeschen', ['id' => $k['id']], 'inline', $hier) . '<button class="danger" data-loeschen="Mit allen Nachweisen löschen?" title="Löscht Werte, Antworten und Nachweise endgültig">Endgültig löschen</button></form>' : '')
                . '<small>„Nicht mehr benutzen“ behält alle Werte und Nachweise. „Endgültig löschen“ entfernt auch sie.</small></div>';
        }
        return $o;
    }

    private static function empfang(array $alle, string $hier, bool $admin): string {
        $k = qm_modul();
        $dokumente = @is_dir(KuehlEingang::$austausch) || in_array('dokumente', $k->menue()['ids'], true);
        $post = KuehlEingang::postabruf();
        $mit = array_filter($alle, static fn(array $x): bool => $x['absender'] !== '');
        $ok = $post !== null && $mit;
        $o = '<details class="fold" id="empfang" data-symbol="mail"><summary><h2>E-Mail-Empfang</h2>' . ($ok ? Ansicht::tag('läuft', 'ok') : Ansicht::tag('nicht eingerichtet')) . '</summary><p>Das Messgerät schickt seine Datei per E-Mail, das Modul Dokumente ruft das Postfach ab und gibt CSV und PDF der eingetragenen Absender hierher weiter. Alle anderen E-Mails bleiben, wie sie sind.</p><ol class="ks-schritte">';
        $schritt = static fn(bool $da, string $text, string $tun): string => '<li class="' . ($da ? 'ok' : '') . '">' . self::sym($da ? 'haken' : 'uhr') . '<span>' . $text . '</span>' . ($da ? '' : $tun) . '</li>';
        $o .= $schritt($dokumente, $dokumente ? 'Modul Dokumente ist da.' : 'Das Modul Dokumente fehlt.', $k->ziel('modul', 'dokumente') ?: '<small>Bitte einen Admin fragen.</small>');
        if ($dokumente) $o .= $schritt($post !== null, $post !== null ? 'Das Postfach wird abgerufen, zuletzt ' . qm_h(self::wann($post)) . '.' : 'Noch kein Postfach verbunden oder noch nicht abgerufen.',
            $admin ? '<a class="button secondary" href="/verwaltung/verbindungen?v=mail&amp;a=neu#mail-neu">Postfach verbinden</a>' : '<small>Das macht ein Admin unter Einrichtung → Verbindungen.</small>');
        $erster = $alle ? reset($alle) : null;
        $o .= $schritt((bool)$mit, $mit ? 'Absender eingetragen: ' . qm_h(implode('; ', array_map(static fn(array $x): string => $x['name'] . ' – ' . $x['absender'], $mit))) : 'Noch kein Absender beim Kühlschrank eingetragen.',
            '<a class="button secondary" href="' . qm_h($hier . ($erster ? '?k=' . $erster['id'] : '?neu=1')) . '#kuehlschraenke">Absender eintragen</a>');
        return $o . '</ol><p class="muted">Ohne E-Mail geht alles auch von Hand: Datei am Messgerät oder im Portal speichern und auf der Seite Kühlschrank hineinziehen.</p></details>';
    }
}
