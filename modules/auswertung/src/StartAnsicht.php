<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Übersicht: oben ein Warnkasten bei Rot, Kennzahlen und Karten (VerlaufAnsicht, UebersichtAnsicht), darunter links „Das sollten Sie ansehen“ und „Das läuft gut“, rechts die Einzelheiten und die Summen laut Statistik. */
final class StartAnsicht extends Ansicht {
    private const ZEIGEN = 8;

    public static function seite(\PraxisherzModul $k, array $in): string {
        $bestand = Einlesen::bestand(); $q = self::quartal($bestand, $in['q'] ?? null);
        $rueck = is_string($in['lauf'] ?? null) && self::$r['einlesen'] && Einlesen::lauf($in['lauf']) ? self::rueck($in['lauf'], $q) : '';
        if ($q === null) return self::kopfzeile('/') . self::leer();
        $w = new Vergleich($q, new Gruppen());
        $alle = Regeln::fuer($w); $geprueft = Regeln::geprueft();
        $offen = array_values(array_filter($alle, static fn(array $x): bool => !isset($geprueft[$x['kennung']])));
        $fertig = array_values(array_filter($alle, static fn(array $x): bool => isset($geprueft[$x['kennung']])));
        [$ansehen, $gut] = [array_values(array_filter($offen, static fn(array $x): bool => !$x['gut'])), array_values(array_filter($offen, static fn(array $x): bool => $x['gut']))];
        $wahl = $in['h'] ?? null; $x = null;
        foreach ($alle as $e) if ($e['kennung'] === $wahl) $x = $e;
        $x ??= $ansehen[0] ?? $gut[0] ?? null;
        $aktiv = $x['kennung'] ?? '';
        // Rot ganz oben, auch wenn ein anderes Quartal gewählt ist; Gelb steht als Satz bei den Grenzen
        $warn = ($n = Warnung::neuestes()) === null ? null : Warnung::stand($n);
        $o = self::kopfzeile('/') . $rueck . (($warn['stufe'] ?? '') === 'rot' ? VergleichAnsicht::warnkasten($warn, true) : '') . self::zeile($bestand, $w, '/', [], self::werkzeug($q)) . BescheidAnsicht::hinweis($q) . ErfahrungAnsicht::hinweis($q) . VerlaufAnsicht::oben($k, $q, $in) . '<div class="aw-zwei"><div class="aw-links">';
        if (!$w->hatVergleich()) $o .= self::ohneVergleich($w);
        else {
            $o .= '<h2>Das sollten Sie ansehen</h2>' . self::liste($ansehen, $q, $aktiv, $w->laufend() ? 'Solange das Quartal läuft, steht hier nur, was neu ist.' : 'Nichts Auffälliges.')
                . '<h2>Das läuft gut</h2>' . self::liste($gut, $q, $aktiv, 'Hier steht, was deutlich mehr geworden ist. Zurzeit nichts.');
            if ($fertig) $o .= '<details class="aw-fertig"' . (in_array($aktiv, array_column($fertig, 'kennung'), true) ? ' open' : '') . '><summary>Geprüft (' . count($fertig) . ')</summary>' . self::karten($fertig, $q, $aktiv, $geprueft) . '</details>';
        }
        $o .= '</div><div class="aw-rechts">' . ($x !== null ? self::einzelheit($k, $w, $x, $geprueft[$x['kennung']] ?? null) : ($w->hatVergleich() ? '' : self::posten($w))) . self::summen($w) . '</div></div>';
        return $o . ZuschlagAnsicht::start($q);
    }

    /** Rechts in der Zeile: Einlesen, Beträge ausblenden, Excel, PDF */
    private static function werkzeug(string $q): string {
        $aus = !Zahl::$geld; $o = '<div class="aw-werkzeug">' . (self::$r['einlesen'] ? '<a class="button secondary mit-icon" href="' . self::a('/einlesen') . '">' . self::ico('import') . 'Einlesen</a>' : '');
        if (self::$r['betraege']) $o .= '<form method="get" action="' . self::a('/uebersicht') . '" data-nicht-merken><input type="hidden" name="q" value="' . $q . '"><span id="aw-geld">Beträge ausblenden</span><button class="schalter' . ($aus ? ' an' : '') . '" name="betraege" value="' . ($aus ? 'an' : 'aus') . '" role="switch" aria-checked="' . ($aus ? 'true' : 'false') . '" aria-labelledby="aw-geld"></button></form>';
        foreach (['xlsx' => ['tabelle', 'Als Excel speichern'], 'pdf' => ['dokument', 'Als PDF speichern']] as $art => [$s, $t]) $o .= '<a class="ib" href="' . self::a('/uebersicht.' . $art . '?q=' . $q) . '" title="' . $t . '" aria-label="' . $t . '" download>' . self::ico($s) . '</a>';
        return $o . '</div>';
    }

    private static function rueck(string $lauf, ?string $q): string {
        return self::form('zurueck', ['lauf' => $lauf, 'q' => (string)$q], '<span role="status">Eingelesen.</span><button class="secondary mit-icon">' . self::ico('zurueck') . 'Rückgängig</button>', 'rueck', ' data-nicht-merken');
    }

    private static function liste(array $e, string $q, string $aktiv, string $leer): string {
        if (!$e) return '<p class="muted aw-nichts">' . $leer . '</p>';
        $rest = array_slice($e, self::ZEIGEN);
        return self::karten(array_slice($e, 0, self::ZEIGEN), $q, $aktiv) . ($rest ? '<details class="aw-fertig"' . (in_array($aktiv, array_column($rest, 'kennung'), true) ? ' open' : '') . '><summary>' . count($rest) . ' weitere</summary>' . self::karten($rest, $q, $aktiv) . '</details>' : '');
    }
    private static function karten(array $e, string $q, string $aktiv, array $geprueft = []): string {
        $o = '<ul class="aw-karten" data-tasten-liste>';
        foreach ($e as $x) {
            $g = $geprueft[$x['kennung']] ?? null;
            $o .= '<li><a class="aw-karte' . ($x['kennung'] === $aktiv ? ' an' : '') . '" href="' . self::a('/?' . http_build_query(['q' => $q, 'h' => $x['kennung']])) . '#aw-einzel"' . ($x['kennung'] === $aktiv ? ' aria-current="true"' : '') . '><span><strong>' . self::h($x['titel']) . '</strong><small>' . self::h($x['zeile']) . '</small></span>'
                . ($g !== null ? '<span class="tag ok">geprüft</span>' : '<span class="tag ' . ($x['marke'] === 'mehr' ? 'ok' : ($x['marke'] === 'prüfen' ? 'warn' : 'opt')) . '">' . $x['marke'] . '</span>') . '</a></li>';
        }
        return $o . '</ul>';
    }

    private static function ohneVergleich(Vergleich $w): string {
        $q = $w->quartal;
        return '<section class="card"><h2>Noch kein Vergleich</h2><p>Bitte lesen Sie frühere Quartale ein, am besten ' . Quartal::name(Quartal::minus($q, 4)) . '. Dann steht hier, was sich geändert hat.</p>'
            . (self::$r['einlesen'] ? '<p><a class="button primary mit-icon" href="' . self::a('/einlesen?q=' . Quartal::minus($q, 4)) . '">' . self::ico('import') . 'Früheres Quartal einlesen</a></p>' : '') . '</section>';
    }

    private static function einzelheit(\PraxisherzModul $k, Vergleich $w, array $x, ?array $geprueft): string {
        $o = '<section class="card aw-einzel" id="aw-einzel"><h2>' . self::h($x['kopf']) . '</h2>';
        foreach ($x['saetze'] as $i => $s) $o .= '<p' . ($i > 0 ? ' class="aw-dazu"' : '') . '>' . self::h($s) . '</p>';
        if ($x['zeilen']) {
            $b = $w->bereiche[$x['zeilen'][0]['b']]; $vq = (string)$b['vor']['quartal']; $paar = count($x['zeilen']) === 2 && $x['marke'] === 'Frage';
            $bloecke = $paar ? array_map(static fn(array $z): array => [$z['z'], [$z]], $x['zeilen']) : [['', $x['zeilen']]];
            foreach ($bloecke as [$titel, $zeilen]) {
                $je = self::$r['aerzte'] ? $w->jeArzt($zeilen) : [];
                $alle = ['name' => $je ? 'Alle zusammen' : 'Praxis', 'jetzt' => array_sum(array_column($zeilen, 'jetzt')), 'vor' => array_sum(array_column($zeilen, 'vor'))];
                // Ein Arzt mit genau diesen Zahlen: eine Zeile genügt
                if (count($je) === 1 && $je[0]['jetzt'] === $alle['jetzt'] && $je[0]['vor'] === $alle['vor']) [$alle, $je] = [$je[0], []];
                $o .= self::tabelle($je ? [...$je, $alle] : [$alle], $titel, $w->quartal, $vq, $b['laufend']);
            }
            $o .= self::legende($w->quartal, $vq);
        }
        $o .= '<p class="muted aw-grund">Den Grund zeigt die Zahl nicht. In T2med sehen Sie in der Statistik per Doppelklick auf die Anzahl, bei welchen Patienten die Ziffer steht.</p>';
        if (count($x['zeilen']) === 1) $o .= '<p><a class="mit-icon" href="' . self::a(self::ziffer($x['zeilen'][0], $w->quartal)) . '">' . self::ico('verlauf') . 'Verlauf über die Quartale</a></p>';
        if ($geprueft !== null) {
            return $o . '<div class="aw-geprueft">' . self::ico('haken') . '<span>Geprüft, ist in Ordnung: ' . self::h($geprueft['wer']) . ', ' . Quartal::tag(Quartal::tagVon($geprueft['zeit'])) . '</span>'
                . self::form('geprueft-weg', ['kennung' => $x['kennung'], 'q' => $w->quartal], '<button class="link">Aufheben</button>', 'inline') . '</div></section>';
        }
        $o .= '<div class="aw-tun">';
        if (in_array('tasks', $k->menue()['ids'], true)) $o .= '<button type="button" class="primary mit-icon" data-aw-aufgabe aria-expanded="false" aria-controls="aw-aufgabe">' . self::ico('plus') . 'Aufgabe daraus machen</button>';
        if (!$x['gut']) $o .= self::form('geprueft', ['kennung' => $x['kennung'], 'q' => $w->quartal], '<button class="secondary mit-icon">' . self::ico('haken') . 'Geprüft, ist in Ordnung</button>', 'inline');
        $o .= '</div>';
        if (in_array('tasks', $k->menue()['ids'], true)) {
            $pfad = (string)array_search('tasks', $k->menue()['ids'], true);
            $text = mb_substr('Auswertung ' . Quartal::name($w->quartal) . ': ' . $x['titel'] . ' (' . $x['zeile'] . '). Bitte prüfen.', 0, 200);
            $o .= '<form class="aw-aufgabe" id="aw-aufgabe" data-tasks="' . self::h($pfad) . '" hidden><label>Aufgabe<textarea name="text" maxlength="200" rows="3" required>' . self::h($text) . '</textarea></label><div class="form-zwei"><label>Für<select name="an"></select></label><label>Bis<select name="bis"></select></label></div>'
                . '<p><button class="primary">Aufgabe anlegen</button> <button type="button" class="secondary" data-aw-zu>Abbrechen</button></p><p class="aw-stand-aufgabe" role="status"></p></form>';
        }
        return $o . '</section>';
    }

    private static function tabelle(array $zeilen, string $titel, string $q, string $vq, bool $laufend): string {
        $max = max(1, ...array_map(static fn(array $z): int => max($z['jetzt'], (int)$z['vor']), $zeilen));
        $o = '<table class="aw-aerzte"><thead><tr><th>' . ($titel !== '' ? self::h($titel) : (self::$r['aerzte'] ? 'Arzt' : '')) . '</th><th class="z">' . Quartal::kurz($q) . '</th><th class="z">' . Quartal::kurz($vq) . '</th><th class="aw-b"></th>' . ($laufend ? '' : '<th class="z">Änderung</th>') . '</tr></thead><tbody>';
        foreach ($zeilen as $z) $o .= '<tr><td>' . self::h($z['name']) . '</td><td class="z"><strong>' . Zahl::tausend($z['jetzt']) . '</strong></td><td class="z muted">' . Zahl::tausend((int)$z['vor']) . '</td><td class="aw-b">' . Balken::paar($z['jetzt'], (int)$z['vor'], $max) . '</td>'
            . ($laufend ? '' : '<td class="z">' . ((int)$z['vor'] === 0 ? '–' : Zahl::prozent($z['jetzt'] / $z['vor'] - 1)) . '</td>') . '</tr>';
        return $o . '</tbody></table>';
    }

    /** Größte Posten je Bereich, wenn es noch nichts zu vergleichen gibt */
    private static function posten(Vergleich $w): string {
        if (!Zahl::$geld) return '';
        $o = '<section class="card"><h2>Größte Posten</h2>';
        foreach ($w->bereiche as $b => $_) {
            $z = array_values(array_filter($w->zeilen, static fn(array $x): bool => $x['b'] === $b && $x['summe'] > 0));
            usort($z, static fn(array $x, array $y): int => $y['summe'] <=> $x['summe']);
            $z = array_slice($z, 0, 5);
            if (!$z) continue;
            $o .= '<h3>' . Statistik::BEREICHE[$b] . '</h3><table class="aw-aerzte aw-posten"><thead><tr><th>Ziffer</th><th class="z">Anzahl</th><th class="aw-b"></th><th class="z">Summe</th></tr></thead><tbody>';
            foreach ($z as $x) $o .= '<tr><td><a href="' . self::a(self::ziffer($x, $w->quartal)) . '">' . self::h($x['z']) . '</a> ' . self::h($w->gruppen->name($x['b'], $x['v'], $x['z'], $x['text'], 48)) . ($b === 'ebm' ? '' : ' <small class="muted">' . self::h($b === 'hzv' ? $w->gruppen->vertrag($x['v']) : $x['a']) . '</small>') . '</td><td class="z">' . Zahl::tausend($x['jetzt']) . '</td><td class="aw-b">' . Balken::paar(intdiv($x['summe'], Zahl::EURO), null, intdiv($z[0]['summe'], Zahl::EURO)) . '</td><td class="z">' . Zahl::euro($x['summe'], false) . '</td></tr>';
            $o .= '</tbody></table>';
        }
        return $o . '</section>';
    }

    /** Summen laut Statistik: EBM, HZV je Vertrag, Privat je Abrechnungsart, IGeL für sich */
    private static function summen(Vergleich $w): string {
        if (!Zahl::$geld) return '';
        $bloecke = [];
        foreach ($w->zeilen as $z) {
            [$b, $unter] = match ($z['b']) { 'ebm' => ['EBM', ''], 'hzv' => ['HZV', $w->gruppen->vertrag($z['v'])], default => preg_match('/^igel/i', $z['a']) ? ['IGeL', ''] : ['Privat', $z['a'] !== '' ? $z['a'] : 'ohne Abrechnungsart'] };
            foreach (["$b\t", "$b\t$unter"] as $s) {
                $a = $bloecke[$b][$s] ?? ['name' => explode("\t", $s)[1], 'anzahl' => 0, 'jetzt' => 0, 'vor' => $z['vor'] === null ? null : 0, 'laufend' => $z['laufend']];
                $a['anzahl'] += $z['jetzt']; $a['jetzt'] += $z['summe']; if ($a['vor'] !== null) $a['vor'] += (int)$z['summe_vor'];
                $bloecke[$b][$s] = $a;
                if ($unter === '') break;
            }
        }
        $vq = $w->vorquartale(); $mit = $vq !== [];
        $o = '<section class="card aw-summen"><div class="kartenkopf"><h2>Zahlen aus T2med ohne Zuschläge</h2>' . \PraxisherzModul::hilfe(self::GELD) . '</div><p class="muted">Je Vertrag und Bereich. Der Umsatz mit Zuschlägen steht oben.</p><table class="aw-aerzte"><thead><tr><th>Bereich</th><th class="z">' . Quartal::kurz($w->quartal) . '</th>' . ($mit ? '<th class="z">' . (count($vq) === 1 ? Quartal::kurz($vq[0]) : 'Vergleich') . '</th><th class="z">Änderung</th>' : '') . '</tr></thead><tbody>';
        foreach (array_intersect_key(['EBM' => 1, 'HZV' => 1, 'Privat' => 1, 'IGeL' => 1], $bloecke) as $b => $_) {
            uasort($bloecke[$b], static fn(array $x, array $y): int => [$x['name'] !== '', $y['jetzt']] <=> [$y['name'] !== '', $x['jetzt']]);
            if (count($bloecke[$b]) === 2 || $b === 'HZV' && !Regelwerk::mitHzv()) $bloecke[$b] = array_slice($bloecke[$b], 0, 1);
            foreach ($bloecke[$b] as $a) $o .= '<tr' . ($a['name'] === '' ? '' : ' class="aw-unter"') . '><td>' . self::h($a['name'] === '' ? $b : $a['name']) . '</td><td class="z">' . Zahl::euro($a['jetzt'], false) . '</td>'
                . ($mit ? '<td class="z muted">' . ($a['vor'] === null ? '–' : Zahl::euro($a['vor'], false)) . '</td><td class="z">' . ($a['laufend'] ? '' : ($a['vor'] === null || $a['vor'] <= 0 ? '–' : Zahl::prozent($a['jetzt'] / $a['vor'] - 1))) . '</td>' : '') . '</tr>';
        }
        $o .= '</tbody></table>';
        $fehlt = array_diff_key(Statistik::BEREICHE, $w->bereiche);
        if ($fehlt) $o .= '<p class="muted">Für ' . Quartal::name($w->quartal) . ' nicht eingelesen: ' . implode(', ', $fehlt) . '.</p>';
        // Die Ziffer für den Arztkontakt wird jedes Mal angesetzt: Steht daran ein Betrag, ist er so oft in der Summe
        $k = array_filter($w->zeilen, static fn(array $z): bool => $z['b'] === 'hzv' && $z['bezug']);
        if ($k) {
            $e = array_sum(array_column($k, 'summe')); $n = array_sum(array_column($k, 'jetzt'));
            $o .= '<p class="hilfe-zeile muted"><span>Arztkontakte (' . self::h(implode(', ', array_unique(array_column($k, 'z')))) . '): ' . Zahl::tausend($n) . ($e > 0 ? ', in der Summe der HZV mit ' . Zahl::euro($e) . ' enthalten. Abgerechnet wird die Ziffer in der Regel nur einmal im Quartal.' : '') . '</span>' . \PraxisherzModul::hilfe(self::kontakteHilfe($w->gruppen)) . '</p>';
        }
        return $o . '</section>';
    }
}
