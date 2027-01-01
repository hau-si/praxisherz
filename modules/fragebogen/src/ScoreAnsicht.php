<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Seiten der Scores (Entwurf C vom 03.12.2026 mit dem Verlauf aus B): „Scores“ = Mappe des Patienten (links Patient, gemeinsame Angaben
 * und die heutigen Scores; rechts Suche, Kategorien, Score und Verlauf) und unter Vorlagen der Reiter „Scores“ mit Liste, Editor,
 * Import und Export. Die Seiten liefern das Gerüst und die Daten als JSON; gezeichnet und gerechnet (über den Server) wird in scores.js.
 */
final class ScoreAnsicht {
    private static function json(array $d): string {
        return str_replace('</', '<\/', (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG));
    }

    /** Welche festen Angaben des Patienten (Alter, Geschlecht) die Formeln eines Scores brauchen. @return list<string> */
    public static function braucht(array $daten): array {
        $o = [];
        foreach ($daten['ergebnisse'] ?? [] as $e) {
            try {
                foreach (Formel::namen(Formel::lesen((string)$e['formel'])) as $n) {
                    if ($n === 'alter') $o['alter'] = true;
                    if ($n === 'weiblich' || $n === 'maennlich') $o['geschlecht'] = true;
                }
            } catch (\InvalidArgumentException) {
                // unlesbare Formel: zeigt sich beim Rechnen
            }
        }
        return array_keys($o);
    }

    private static function angabenListe(): array {
        $o = [];
        foreach (Scores::ANGABEN as $n => [$text, $typ, $einheit, $min, $max]) $o[$n] = ['text' => $text, 'typ' => $typ, 'einheit' => $einheit, 'min' => $min, 'max' => $max];
        return $o;
    }

    /** Seite „Scores“: Mappe des Patienten. */
    public static function seite(\PraxisherzModul $k, string $meldung, array $q): string {
        $scores = Scores::alle(true);
        $geri = ($q['geri'] ?? '') === '1';
        $o = Ansicht::kopfzeile('/scores', 0, $geri ? Geri::TITEL : 'Scores') . $meldung;
        // Das Geri-Assessment steht immer in der Liste; ist sonst kein Score eingeschaltet, sagt sie das.
        $leer = $scores ? '' : 'Noch kein anderer Score eingeschaltet. Die mitgelieferten Scores sind zunächst alle ausgeschaltet: Bitte prüfen und unter Vorlagen → Scores einschalten. Eigene legen Sie dort an oder übernehmen sie als Datei von Kolleginnen und Kollegen'
            . (Ansicht::$r['vorlagen'] ? '.' : ' (Recht „Fragebögen und Scores anlegen“).');
        $liste = [];
        foreach ($scores as $s) {
            $liste[] = ['id' => $s['id'], 'titel' => $s['titel'], 'kurz' => $s['kurz'], 'kategorien' => $s['daten']['kategorien'], 'hinweis' => $s['daten']['hinweis'], 'quelle' => $s['daten']['quelle'],
                'verfasser' => $s['daten']['verfasser'], 'felder' => $s['daten']['felder'], 'braucht' => self::braucht($s['daten'])];
        }
        $e = Scores::einstellungen();
        $daten = ['geri' => Geri::beschreibung(Geri::drucker($k) !== '', $k->amDrucker('buero')), 'geri_offen' => $geri, 'rueck' => $k->rueckSekunden(), 'scores' => $liste, 'favoriten' => Scores::favoriten($k->benutzer()), 'angaben' => self::angabenListe(), 'tage' => $e['angaben_tage'], 'loeschen' => Ansicht::$r['loeschen'],
            'offen' => (int)($q['id'] ?? 0), 'wer' => $k->name() !== '' ? $k->name() : $k->benutzer(), 'ohneAkte' => $ohne = $k->ohneAufrufBereit() || \PraxisherzGdt::an($k), 'nachlauf' => $ohne ? Start::NACHLAUF : 0];
        return $o . '<script type="application/json" id="sc-daten">' . self::json($daten) . '</script>'
            // Raster wie in allen Modulen mit Patient: oben der Patientenkopf über die ganze Breite, darunter links die Liste (Scores), rechts die Arbeitsfläche.
            // Listenspalte wie in allen Modulen (Bauteil vg-spalte): Kopf, Suche, Blasen, Liste.
            . '<div class="pk-platz"><div id="sc-pkarte" class="pk-gleich"></div><div class="sc-patient pk-anhang sc-wartet" id="sc-patient" aria-live="polite" hidden></div></div>'
            . '<div class="sc-zw' . ($geri ? ' geri-auf' : '') . '"><aside class="vg-spalte sc-spalte" id="sc-liste-karte"><div class="vg-kopf"><h2>Scores</h2></div>'
            . '<div class="vg-liste sc-fest" id="sc-geri-zeile"></div><div class="sc-fest" id="sc-liegen" hidden></div>'
            . ($scores ? '<input type="search" id="sc-suche" placeholder="Score suchen" title="Name, Stichwort oder Fachgebiet" aria-label="Score suchen" autocomplete="off">'
                . '<div class="vg-chips" id="sc-chips" role="group" aria-label="Scores filtern"></div>'
                . '<div class="vg-liste" id="sc-liste"></div>' : '<div class="vg-leer" id="sc-leer"><p>' . fb_h($leer) . '</p>'
                    . (Ansicht::$r['vorlagen'] ? '<a class="button secondary mit-icon" href="' . fb_h(Ansicht::u('/vorlagen', ['art' => 'scores'])) . '">' . Ansicht::ico('plus') . 'Score anlegen oder importieren</a>' : '') . '</div>')
            . '<p class="vg-leer sc-gewaehr">' . fb_h(Scores::HINWEIS) . '</p></aside>'
            . '<div class="sc-rechts"><div class="ge" id="sc-geri" hidden></div>'
            . '<section class="card sc-score" id="sc-score" hidden></section>'
            . '<section class="card" id="sc-angaben" hidden><h2>Angaben für alle Scores' . Ansicht::hilfe('Größe, Gewicht, Laborwerte und Vorerkrankungen geben Sie je Patient nur einmal ein; jeder Score, der sie braucht, ist damit vorbelegt. '
                . 'T2med liefert über die Schnittstelle nur Alter und Geschlecht – Messwerte darf Praxisherz dort nicht lesen. Größe und Gewicht aus einem ausgefüllten Fragebogen des Patienten werden übernommen. '
                . 'Werte, die älter als ' . $e['angaben_tage'] . ' Tage sind, werden nicht mehr vorbelegt (Einstellungen → Scores).') . '</h2><div id="sc-angaben-liste"></div></section>'
            . '<section class="card" id="sc-mappe" hidden><h2>Heute in der Mappe</h2><div id="sc-mappe-liste"></div></section>'
            . '<section class="card" id="sc-verlauf" hidden><h2>Verlauf dieses Patienten</h2><div id="sc-verlauf-liste"></div></section>'
            . '<noscript><p class="error">Die Scores brauchen JavaScript.</p></noscript></div></div>';
    }

    /** Reiter der Vorlagen-Seite: Fragebögen | Scores. */
    public static function reiter(string $aktiv): string {
        $o = '<nav class="unter-reiter" aria-label="Art der Vorlage">';
        foreach (['' => 'Fragebögen', 'scores' => 'Scores'] as $art => $text) {
            $o .= '<a href="' . fb_h(Ansicht::u('/vorlagen', ['art' => $art])) . '"' . ($art === $aktiv ? ' aria-current="page"' : '') . '>' . $text . '</a>';
        }
        return $o . '</nav>';
    }

    /** Vorlagen → Scores: Liste mit Ein/Aus, Export, Bearbeiten, Löschen; oder der Editor. */
    public static function vorlagen(string $meldung, array $q): string {
        $o = Ansicht::kopfzeile('/vorlagen', 0, 'Vorlagen') . $meldung;
        $id = (int)($q['score'] ?? 0);
        if ($id > 0 || ($q['neu'] ?? '') === '1') {
            $s = $id > 0 ? Scores::eins($id) : null;
            if ($id > 0 && !$s) return $o . self::reiter('scores') . '<p class="error">Diesen Score gibt es nicht mehr.</p>';
            return $o . self::editor($s);
        }
        $alle = Scores::alle();
        usort($alle, static fn($x, $y) => (int)$y['aktiv'] <=> (int)$x['aktiv']);   // eingeschaltete zuerst, sonst Reihenfolge wie bisher
        $o .= self::reiter('scores') . '<div class="fb-werkzeuge"><a class="button primary mit-icon" href="' . fb_h(Ansicht::u('/vorlagen', ['art' => 'scores', 'neu' => '1'])) . '">' . Ansicht::ico('plus') . 'Neuer Score</a>'
            . Ansicht::kiKnopf('score', 'Score', 'Welchen Score? z. B. „Punktesystem für das Risiko einer tiefen Beinvenenthrombose mit Einstufung niedrig/mittel/hoch“')
            . '<label class="button secondary mit-icon fb-import" data-ablage title="Datei wählen oder hierher ziehen">' . Ansicht::ico('import') . 'Importieren<input type="file" accept=".json,application/json" data-sc-import hidden></label>'
            . ($alle ? '<a class="button secondary mit-icon" href="' . fb_h(Ansicht::u('/scores/export')) . '">' . Ansicht::ico('export') . 'Alle exportieren</a>' : '') . '</div>';
        if (!$alle) {
            return $o . \PraxisherzModul::leer('statistik', 'Noch kein Score angelegt. Legen Sie einen eigenen an oder übernehmen Sie eine Datei, '
                . 'die Kolleginnen und Kollegen z. B. im Forum teilen („Importieren“).') . '<p class="muted klein">' . fb_h(Scores::HINWEIS) . '</p>';
        }
        $o .= '<section class="card">' . (count($alle) > 9 ? '<input type="search" class="fb-suchfeld" data-filtert="#fb-liste" placeholder="Score suchen" aria-label="Score suchen">' : '') . '<ul class="fb-vorlagen" id="fb-liste">';
        foreach ($alle as $s) {
            $d = $s['daten'];
            $o .= '<li' . ($s['aktiv'] ? '' : ' class="fb-aus"') . '><span class="mark-icon">' . Ansicht::ico('statistik') . '</span><div><b>' . fb_h($s['titel']) . '</b>' . '<small>' . ($s['aktiv'] ? '' : 'bitte prüfen · ') . fb_h($d['kategorien'] ? implode(', ', $d['kategorien']) . ' · ' : '') . fb_h($s['kurz'] !== '' ? $s['kurz'] . ' · ' : '') . count($d['felder']) . ' Felder'
                . ($d['verfasser'] !== '' ? ' · von ' . fb_h($d['verfasser']) : '') . ' · geändert ' . date('d.m.Y', $s['geaendert']) . '</small></div>'
                . Ansicht::schalter('score-aktiv', (int)$s['id'], (bool)$s['aktiv'], $s['titel'])
                . '<a class="ib" href="' . fb_h(Ansicht::u('/scores/export', ['id' => $s['id']])) . '" title="Als Datei zum Weitergeben sichern" aria-label="' . fb_h($s['titel']) . ' als Datei sichern">' . Ansicht::ico('export') . '</a>'
                . '<a class="ib" href="' . fb_h(Ansicht::u('/vorlagen', ['art' => 'scores', 'score' => $s['id']])) . '" title="Bearbeiten" aria-label="' . fb_h($s['titel']) . ' bearbeiten">' . Ansicht::ico('stift') . '</a>'
                . Ansicht::form('score-loeschen', ['id' => $s['id']], 'inline') . '<button class="ib rot" type="submit" title="Score „' . fb_h($s['titel']) . '“ löschen" aria-label="Score „' . fb_h($s['titel']) . '“ löschen"'
                . ' data-loeschen="Score löschen?" title="Der Verlauf der Patienten bleibt.">' . Ansicht::ico('muell') . '</button></form></li>';
        }
        return $o . '</ul></section><p class="muted klein">' . fb_h(Scores::HINWEIS) . ' Importierte Scores sind ausgeschaltet, bis Sie sie geprüft und eingeschaltet haben. '
            . 'Zum Weitergeben (z. B. im Forum) die Datei aus „Als Datei sichern“ hochladen; sie enthält nie Patientendaten. '
            . 'Weitere Scores, deren Wortlaut anderen gehört, kommen mit den Zusatzinhalten (Einrichtung → Verbindungen → Freischaltung und Forum), ebenfalls ausgeschaltet.</p>';
    }

    private static function editor(?array $s): string {
        $daten = ['id' => (int)($s['id'] ?? 0), 'titel' => (string)($s['titel'] ?? ''), 'kurz' => (string)($s['kurz'] ?? ''), 'aktiv' => (bool)($s['aktiv'] ?? false),
            'daten' => $s['daten'] ?? ['hinweis' => '', 'quelle' => '', 'verfasser' => '', 'kategorien' => [], 'felder' => [], 'ergebnisse' => [['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe', 'einheit' => '', 'stellen' => 0, 'stufen' => []]],
                'ausgabe' => Scores::AUSGABE_VORGABE],
            'typen' => Scores::TYPEN, 'angaben' => self::angabenListe(), 'arten' => Scores::ARTEN, 'fest' => Scores::FEST, 'funktionen' => array_keys(Formel::FUNKTIONEN),
            'kategorien' => self::kategorien(), 'zurueck' => Ansicht::u('/vorlagen', ['art' => 'scores'])];
        return '<script type="application/json" id="sc-editor-daten">' . self::json($daten) . '</script>'
            . '<div class="sc-editor-zw"><section class="card sc-editor" id="sc-editor"><h2>' . ($s ? 'Score bearbeiten' : 'Neuer Score') . '</h2><div id="sc-editor-form"></div>'
            . '<details class="how"><summary>So schreiben Sie eine Formel</summary><p>Eine Formel rechnet wie in der Tabellenkalkulation mit den <b>Kennungen</b> der Felder. '
            . 'Ein Ja/Nein-Feld zählt seine Punkte (Ja meist 1, Nein 0), eine Auswahl die Punkte der gewählten Antwort, ein Zahlenfeld die Zahl.</p><ul>'
            . '<li><code>summe</code> – Punkte aller Ja/Nein- und Auswahlfelder zusammen (der häufigste Fall)</li>'
            . '<li><code>gewicht / (groesse / 100) ^ 2</code> – rechnen mit + − * / ^ und Klammern, Dezimalzahlen mit Komma oder Punkt</li>'
            . '<li><code>wenn(alter >= 75; 2; wenn(alter >= 65; 1; 0))</code> – Bedingungen; mehrere Werte trennt das Semikolon</li>'
            . '<li><code>alter</code>, <code>weiblich</code>, <code>maennlich</code> – kommen vom Patienten (aus T2med oder von Hand); <code>weiblich</code> ist 1 oder 0</li>'
            . '<li>Vergleiche <code>&lt; &lt;= &gt; &gt;= = &lt;&gt;</code>, verbunden mit <code>und</code>, <code>oder</code>, <code>nicht</code></li>'
            . '<li>Funktionen: <code>min</code>, <code>max</code>, <code>runden(x; Stellen)</code>, <code>aufrunden</code>, <code>abrunden</code>, <code>abs</code>, <code>wurzel</code>, <code>ln</code>, <code>log10</code>, <code>exp</code>, <code>summe(a; b; …)</code></li>'
            . '<li>Ein späteres Ergebnis darf die Kennung eines früheren verwenden.</li></ul></details></section>'
            . '<aside class="card sc-probe" id="sc-probe"><h2>Ausprobieren' . Ansicht::hilfe('Hier sehen Sie den Score so, wie er später ausgefüllt wird, und können ihn mit Beispielwerten durchrechnen – bevor Sie speichern. '
                . 'Bitte jede Stufe und die Grenzwerte einmal prüfen.') . '</h2><div id="sc-probe-inhalt"></div></aside></div>'
            . '<noscript><p class="error">Der Editor braucht JavaScript.</p></noscript>';
    }

    /** Alle bisher vergebenen Kategorien (Vorschläge im Editor). @return list<string> */
    public static function kategorien(): array {
        $o = [];
        foreach (Scores::alle() as $s) foreach ($s['daten']['kategorien'] ?? [] as $kat) $o[mb_strtolower($kat)] = $kat;
        natcasesort($o);
        return array_values($o);
    }

    /** Karte der Einstellungen (nur Admins). */
    public static function einstellungenKarte(): string {
        $e = Scores::einstellungen();
        return '<section class="card" id="scores" data-symbol="statistik">' . Ansicht::form('score-einstellungen') . '<h2>Scores' . Ansicht::hilfe('Gemerkte Angaben (Größe, Gewicht, Laborwerte) werden in neuen Scores nur vorbelegt, solange sie nicht zu alt sind.') . '</h2><div class="fb-raster">'
            . '<label>Gemerkte Angaben vorbelegen bis (Tage)<input type="number" name="angaben_tage" min="1" max="3650" required value="' . $e['angaben_tage'] . '"></label></div>'
            . '<p class="muted klein">Wie lange der Verlauf bleibt, stellt ein Admin unter Einrichtung → Übersichten ein. Kürzel des Akteneintrags: Einstellungen → Kürzel in T2med.</p>'
            . '<p class="muted klein">Knopf in T2med: Unter Einrichtung → T2med → Drittanbieter stehen die Einstiege „Geri-Assessment“ (<code>praxisherz://?aktion=' . Start::AKTION_GERI . '&amp;…</code>) und „Scores“ (<code>praxisherz://?aktion=' . Start::AKTION_SCORES . '&amp;…</code>); damit öffnet sich der Patient gleich dort.</p>'
            . '<button class="primary">Speichern</button></form></section>';
    }
}
