<?php
declare(strict_types=1);
namespace KienzleFragebogen;

/**
 * Seite „Bewertung“: Auswertung mit Verlauf, Fragen ändern, QR-Code und Aushang. Schaubilder sind SVG ohne Skript und ohne
 * Inline-Stile (CSP); Farben kommen über Klassen aus fragebogen.css.
 */
final class BewertungAnsicht {
    public const ANSICHTEN = ['auswertung' => 'Auswertung', 'fragen' => 'Fragen', 'aushang' => 'QR-Code und Aushang'];

    public static function seite(\KienzleModul $k, string $meldung, array $q): string {
        $ansicht = isset(self::ANSICHTEN[$q['ansicht'] ?? '']) ? (string)$q['ansicht'] : 'auswertung';
        $o = Ansicht::kopfzeile('/bewertung', 0, 'Bewertung') . $meldung . '<nav class="fb-bw-reiter" aria-label="Bewertung">';
        foreach (self::ANSICHTEN as $a => $text) {
            $o .= '<a class="button ' . ($a === $ansicht ? 'primary' : 'secondary') . '" href="' . fb_h(Ansicht::u('/bewertung', ['ansicht' => $a === 'auswertung' ? '' : $a])) . '"' . ($a === $ansicht ? ' aria-current="page"' : '') . '>' . fb_h($text) . '</a>';
        }
        $o .= '</nav>';
        $e = Bewertung::einstellungen();
        if (!Postfach::eingerichtet()) $o .= '<p class="fb-warnung">Der Briefkasten ist noch nicht verbunden' . (Ansicht::$r['admin'] ? ' (<a href="' . fb_h(Ansicht::u('/einstellungen')) . '">Einstellungen</a>)' : '') . '. Erst danach können Patienten bewerten.</p>';
        elseif (Speicher::wert('bk_tablets') === '0') $o .= '<p class="fb-warnung">Der Briefkasten auf dem Webspace ist älter und kennt die Bewertung noch nicht. Bitte dort den Ordner <code>briefkasten</code> aktualisieren.</p>';
        elseif (!$e['an']) $o .= '<p class="fb-warnung">Die Bewertung ist ausgeschaltet (Reiter „Fragen“). Patienten können zurzeit nicht bewerten.</p>';
        // Nach der Umstellung auf das Hybridverfahren passen ältere Aushänge und QR-Codes nicht mehr (neuer Schlüssel = neuer Link); 60 Tage erinnern.
        $um = Bewertung::umgestellt();
        if ($um > 0 && time() - $um < 60 * 86400) $o .= '<p class="fb-warnung" data-fb-bw-umgestellt>Die Bewertung ist seit ' . date('d.m.Y', $um)
            . ' nachquantensicher verschlüsselt (X25519 + ML-KEM-768). Dafür hat sie einen neuen Link: <b>Aushang und QR-Codes bitte neu drucken</b> (Reiter „Aushang“) – die alten führen nicht mehr zur Bewertung. Der Knopf auf der Homepage stellt sich von selbst um.</p>';
        return $o . match ($ansicht) {
            'fragen' => self::fragen($e),
            'aushang' => self::aushang($k),
            default => self::auswertung($k, $q),
        };
    }

    // ---- Auswertung ---------------------------------------------------------------------------------------------------------

    private static function auswertung(\KienzleModul $k, array $q): string {
        $zeit = isset(Bewertung::ZEITEN[(string)($q['zeit'] ?? '')]) ? (string)$q['zeit'] : '90';
        [$von, $bis, $vorVon, $vorBis] = Bewertung::zeitraum($zeit);
        $a = Bewertung::auswertung($von, $bis);
        $vor = $vorVon !== null ? Bewertung::auswertung($vorVon, $vorBis) : null;
        $o = '<div class="vg-chips fb-bw-zeit" role="group" aria-label="Zeitraum">';
        foreach (Bewertung::ZEITEN as $z => $text) $o .= '<a class="vg-chip' . ($z === $zeit ? ' on' : '') . '" href="' . fb_h(Ansicht::u('/bewertung', ['zeit' => $z])) . '"' . ($z === $zeit ? ' aria-current="true"' : '') . '>' . fb_h($text) . '</a>';
        $o .= '</div>';
        if (Bewertung::anzahl() === 0) {
            fb_modul();
            return $o . '<section class="card">' . \KienzleModul::leer('stern', 'Noch keine Bewertung eingegangen. Hängen Sie den QR-Code im Wartezimmer aus oder richten Sie ein Tablet ein.',
                '<a class="button secondary" href="' . fb_h(Ansicht::u('/bewertung', ['ansicht' => 'aushang'])) . '">QR-Code und Aushang</a>') . '</section>';
        }
        // Kacheln: Zufriedenheit mit Vergleich zum Zeitraum davor, Anzahl, Herkunft
        $trend = '';
        if ($vor !== null && $a['schnitt'] !== null && $vor['schnitt'] !== null) {
            $d = round($a['schnitt'] - $vor['schnitt'], 1);
            $trend = '<small class="fb-bw-trend ' . ($d > 0 ? 'auf' : ($d < 0 ? 'ab' : '')) . '">' . ($d > 0 ? '▲ +' : ($d < 0 ? '▼ −' : '● ±')) . number_format(abs($d), 1, ',', '') . ' gegenüber ' . ['30' => 'den 30 Tagen', '90' => 'den 90 Tagen', '365' => 'den 12 Monaten'][$zeit] . ' davor</small>';
        } elseif ($vor !== null && $vor['anzahl'] === 0) {
            $trend = '<small class="fb-bw-trend">kein Vergleich: davor keine Bewertungen</small>';
        }
        $pro = Bewertung::prozent($a['schnitt']);
        $o .= '<div class="fb-bw-kacheln"><div class="fb-bw-kachel haupt"><span>Zufriedenheit</span><b>' . ($a['schnitt'] !== null ? Bewertung::zahl($a['schnitt']) : '–')
            . ' <small>von 4</small></b>' . ($pro !== null ? '<small>' . $pro . ' % · Durchschnitt aller Gesichter</small>' : '') . $trend . '</div>'
            . '<div class="fb-bw-kachel"><span>Bewertungen</span><b>' . $a['anzahl'] . '</b><small>' . ($vor !== null ? 'davor ' . $vor['anzahl'] : 'insgesamt') . '</small></div>'
            . '<div class="fb-bw-kachel"><span>Herkunft</span><b>' . $a['tablet'] . ' <small>Tablet</small></b><small>' . 'Aushang ' . $a['aushang'] . ' · Homepage ' . $a['homepage'] . ' · Link ' . $a['link'] . '</small></div>'
            . '<div class="fb-bw-kachel"><span>Mit Text</span><b>' . $a['texte'] . '</b><small>freie Rückmeldungen</small></div></div>';

        $o .= '<section class="card"><h2>Verlauf ' . Ansicht::hilfe('Durchschnitt aller Gesichter je ' . (ctype_digit($zeit) && (int)$zeit <= 90 ? 'Woche' : 'Monat')
            . ' (4 = sehr zufrieden, 1 = unzufrieden). Die Zahl unter jedem Balken ist die Anzahl der Bewertungen; bei wenigen Bewertungen sagt ein einzelner Balken wenig.') . '</h2>'
            . self::verlaufBild(Bewertung::verlauf($zeit)) . '</section>';

        $o .= '<section class="card"><h2>Je Frage</h2>';
        if (!$a['fragen']) $o .= '<p class="muted">Keine Frage mit Gesichtern angelegt.</p>';
        foreach ($a['fragen'] as $i => $f) {
            $davor = $vor['fragen'][$i]['schnitt'] ?? null;
            $o .= '<div class="fb-bw-frage"><p><b>' . fb_h($f['text']) . '</b> <span class="muted">' . $f['n'] . ' ' . ($f['n'] === 1 ? 'Antwort' : 'Antworten') . '</span></p><div class="fb-bw-zeile">' . self::verteilung($f['verteilung'], $f['n'])
                . '<span class="fb-bw-schnitt"><b>' . Bewertung::zahl($f['schnitt']) . '</b>' . ($f['schnitt'] !== null && $davor !== null ? '<small>davor ' . Bewertung::zahl($davor) . '</small>' : '') . '</span></div></div>';
        }
        $o .= '<p class="fb-bw-legende">';
        foreach (Bewertung::STUFEN as $w => $text) $o .= '<span><i class="fb-bw-farbe w' . $w . '"></i>' . fb_h($text) . '</span>';
        $o .= '</p></section>';

        $kommentare = Bewertung::kommentare($k, $von, $bis);
        $fragen = array_column(Bewertung::einstellungen()['fragen'], 'text', 'id');
        $o .= '<section class="card"><h2>Freie Rückmeldungen ' . Ansicht::hilfe('Zu jedem Text steht nur der Monat, nicht der Tag: In einer kleinen Praxis ließe der Tag sonst auf die Person schließen. '
            . 'Beleidigende oder versehentlich persönliche Texte kann entfernen, wer Fragebögen löschen darf.') . '</h2>';
        if (!$kommentare) $o .= '<p class="muted">In diesem Zeitraum hat niemand etwas geschrieben.</p>';
        else {
            $o .= '<ul class="fb-bw-texte">';
            foreach ($kommentare as $c) {
                $o .= '<li><div>';
                foreach ($c['texte'] as $id => $t) $o .= (count($c['texte']) > 1 || count(array_filter(Bewertung::einstellungen()['fragen'], static fn($f) => $f['typ'] === 'text')) > 1 ? '<small class="muted">' . fb_h($fragen[$id] ?? 'Frühere Frage') . '</small>' : '')
                    . '<p>' . nl2br(fb_h($t)) . '</p>';
                $o .= '<small class="muted">' . fb_h($c['monat']) . ($c['wert'] !== null ? ' · ' . fb_h(Bewertung::STUFEN[$c['wert']]) : '') . '</small></div>';
                if (Ansicht::$r['loeschen']) $o .= Ansicht::form('bewertung-loeschen', ['nr' => $c['id'], 'zeit' => $zeit], 'inline')
                    . '<button class="ib rot" type="submit" title="Diese Bewertung entfernen" aria-label="Diese Bewertung entfernen" data-loeschen="Bewertung mit diesem Text entfernen?">' . Ansicht::ico('muell') . '</button></form>';
                $o .= '</li>';
            }
            $o .= '</ul>';
        }
        return $o . '</section>';
    }

    /** Gestapelter Balken der vier Gesichter (Anteile), als SVG. */
    private static function verteilung(array $v, int $n): string {
        if ($n === 0) return '<svg class="fb-bw-balken" viewBox="0 0 400 18" preserveAspectRatio="none" role="img" aria-label="Keine Antworten"><rect class="leer" width="400" height="18" rx="4"/></svg>';
        $x = 0.0;
        $teile = '';
        $titel = [];
        foreach ([4, 3, 2, 1] as $w) {
            $b = $v[$w] / $n * 400;
            if ($b > 0) $teile .= '<rect class="w' . $w . '" x="' . round($x, 2) . '" width="' . round($b, 2) . '" height="18"><title>' . fb_h(Bewertung::STUFEN[$w]) . ': ' . $v[$w] . '</title></rect>';
            $x += $b;
            $titel[] = Bewertung::STUFEN[$w] . ' ' . $v[$w];
        }
        return '<svg class="fb-bw-balken" viewBox="0 0 400 18" preserveAspectRatio="none" role="img" aria-label="' . fb_h(implode(', ', $titel)) . '">' . $teile . '</svg>';
    }

    /** Verlauf als Säulen (Höhe = Durchschnitt 1–4), darunter Zeitraum und Anzahl. */
    private static function verlaufBild(array $v): string {
        $n = count($v);
        if ($n === 0) return '<p class="muted">Noch kein Verlauf.</p>';
        $breit = 900;
        $hoch = 220;
        $links = 34;
        $unten = 44;
        $feld = ($breit - $links) / $n;
        $o = '<svg class="fb-bw-verlauf" viewBox="0 0 ' . $breit . ' ' . ($hoch + $unten) . '" role="img" aria-label="Verlauf der Zufriedenheit">';
        foreach ([1, 2, 3, 4] as $w) {
            $y = $hoch - ($w - 1) / 3 * ($hoch - 24);
            $o .= '<line class="gitter" x1="' . $links . '" x2="' . $breit . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/><text class="achse" x="' . ($links - 8) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . $w . '</text>';
        }
        $jeder = (int)ceil($n / 14);          // bei vielen Säulen nur jede zweite/dritte beschriften
        foreach ($v as $i => $f) {
            $mitte = $links + $feld * $i + $feld / 2;
            $b = min(46, $feld * 0.62);
            if ($f['schnitt'] !== null) {
                $h = max(3, ($f['schnitt'] - 1) / 3 * ($hoch - 24));
                $o .= '<rect class="saeule w' . max(1, min(4, (int)round($f['schnitt']))) . '" x="' . round($mitte - $b / 2, 1) . '" y="' . round($hoch - $h, 1) . '" width="' . round($b, 1) . '" height="' . round($h, 1) . '" rx="4"><title>'
                    . fb_h($f['text'] . ': ' . Bewertung::zahl($f['schnitt']) . ' (' . $f['n'] . ')') . '</title></rect>';
                if ($feld >= 34) $o .= '<text class="wert" x="' . round($mitte, 1) . '" y="' . round($hoch - $h - 6, 1) . '" text-anchor="middle">' . Bewertung::zahl($f['schnitt']) . '</text>';
            }
            if ($i % $jeder === 0) $o .= '<text class="achse" x="' . round($mitte, 1) . '" y="' . ($hoch + 18) . '" text-anchor="middle">' . fb_h($f['text']) . '</text>'
                . '<text class="anzahl" x="' . round($mitte, 1) . '" y="' . ($hoch + 35) . '" text-anchor="middle">' . ($f['n'] > 0 ? $f['n'] : '–') . '</text>';
        }
        return $o . '</svg>';
    }

    // ---- Fragen -------------------------------------------------------------------------------------------------------------

    private static function fragen(array $e): string {
        $darf = Ansicht::$r['vorlagen'] || Ansicht::$r['admin'];
        $aus = $darf ? '' : ' disabled';
        $o = '<section class="card">' . ($darf ? Ansicht::form('bewertung-speichern', ['ansicht' => 'fragen']) : '<form>') . '<h2>Fragen der Bewertung</h2>'
            . '<label class="fb-check"><input type="checkbox" name="an" value="1"' . ($e['an'] ? ' checked' : '') . $aus . '> Bewertung eingeschaltet <small class="muted">(Knopf am Tablet, QR-Code und Link)</small></label>'
            . '<p class="muted klein">Gesichter-Fragen beantwortet der Patient mit einem Tippen auf eines von vier Gesichtern. Kurz halten: vier bis fünf Fragen werden am häufigsten bis zum Ende beantwortet.</p>'
            . '<table class="fb-bw-fragen"><thead><tr><th>Nr.</th><th>Frage</th><th>Art</th><th>entfernen</th></tr></thead><tbody>';
        foreach ($e['fragen'] as $i => $f) {
            $n = 'f[' . $f['id'] . ']';
            $o .= '<tr><td><input type="number" name="' . $n . '[pos]" value="' . ($i + 1) . '" min="1" max="99" aria-label="Reihenfolge"' . $aus . '></td>'
                . '<td><input name="' . $n . '[text]" value="' . fb_h($f['text']) . '" maxlength="200" required aria-label="Frage"' . $aus . '></td><td>' . fb_h(Bewertung::TYPEN[$f['typ']]) . '</td>'
                . '<td><input type="checkbox" name="' . $n . '[weg]" value="1" aria-label="Frage entfernen"' . $aus . '></td></tr>';
        }
        if ($darf && count($e['fragen']) < Bewertung::FRAGEN_MAX) {
            $o .= '<tr class="neu"><td>neu</td><td><input name="neu_text" maxlength="200" placeholder="Weitere Frage, z. B. Wie zufrieden waren Sie mit der Terminvergabe?" aria-label="Neue Frage"></td><td><select name="neu_typ" aria-label="Art der neuen Frage">';
            foreach (Bewertung::TYPEN as $t => $text) $o .= '<option value="' . $t . '">' . fb_h($text) . '</option>';
            $o .= '</select></td><td></td></tr>';
        }
        $o .= '</tbody></table><p class="muted klein">Die Nummer bestimmt die Reihenfolge. Wenn Sie eine Frage inhaltlich ändern, legen Sie besser eine neue an und entfernen die alte: '
            . 'Sonst zählen die bisherigen Antworten zur neuen Frage. Entfernte Fragen verschwinden aus der Auswertung.</p><div class="fb-raster">'
            . '<label>Einleitung (über der ersten Frage und auf dem Aushang)<input name="einleitung" maxlength="400" value="' . fb_h($e['einleitung']) . '"' . $aus . '></label>'
            . '<label>Dank am Ende<input name="dank" maxlength="400" value="' . fb_h($e['dank']) . '"' . $aus . '></label></div>'
            . ($darf ? '<button class="primary">Speichern</button>' : '<p class="muted">Ändern darf, wer Fragebögen anlegen und ändern darf.</p>') . '</form></section>';
        return $o;
    }

    // ---- QR-Code und Aushang ----------------------------------------------------------------------------------------------

    private static function aushang(\KienzleModul $k): string {
        $link = Bewertung::link($k);
        $aushang = Bewertung::link($k, 'aushang');
        if ($link === '') return '<section class="card"><p class="muted">Der QR-Code steht hier, sobald der Briefkasten verbunden ist.</p></section>';
        return '<section class="card"><h2>QR-Code zur Bewertung</h2><div class="fb-qr"><div class="fb-qr-bild">' . Qr::svg($aushang, 'role="img" aria-label="QR-Code zur Bewertung"') . '</div><div>'
            . '<p>Patienten scannen den Code mit der Handykamera und bewerten die Praxis in einer Minute – ohne Namen und ohne Anmeldung. Der Code gilt dauerhaft.</p>'
            . '<p class="fb-link"><code>' . fb_h($link) . '</code></p><p class="muted klein">Den Link können Sie in eine E-Mail oder auf den Terminzettel setzen. Bitte immer vollständig, mit dem Teil hinter „#“. Für die Internetseite gibt es im Modul Homepage unter „Einrichtung“ einen fertigen Knopf.</p>'
            . '<div class="fb-aktionen"><a class="button primary mit-icon" href="' . fb_h(Ansicht::u('/bewertung/aushang.pdf')) . '" target="_blank" rel="noopener">' . Ansicht::ico('druck') . 'Aushang fürs Wartezimmer (A4)</a></div>'
            . '<p class="muted klein">Der Aushang öffnet sich als PDF zum Drucken: Name der Praxis, die Frage „Wie zufrieden sind Sie mit uns?“ und der QR-Code.</p></div></div></section>';
    }
}
