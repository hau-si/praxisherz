<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Dateien wählen, prüfen, übernehmen; darunter, was schon da ist. Der Browser zeigt die Vorschau (auswertung.js), gerechnet wird auf dem Server. */
final class EinlesenAnsicht extends Ansicht {
    public static function seite(\PraxisherzModul $k, array $in): string {
        $bestand = Einlesen::dateien(); $vor = Quartal::gueltig($in['q'] ?? null) && in_array($in['q'], Quartal::wahl(), true) ? $in['q'] : Quartal::abgeschlossen();
        $wahl = '';
        foreach (Quartal::wahl() as $q) $wahl .= '<option value="' . $q . '"' . ($q === $vor ? ' selected' : '') . '>' . Quartal::name($q) . ($q === Quartal::laufend() ? ' (läuft noch)' : '') . '</option>';
        $o = self::kopfzeile('/einlesen') . self::wege('/einlesen') . '<div class="aw-zwei aw-ein"><div><section class="card" data-aw-einlesen data-csrf="' . self::h(self::$csrf) . '" data-basis="' . self::h(aw_basis()) . '"><h2>Dateien aus T2med</h2>' . \PraxisherzModul::quellen('datei')
            . '<label class="aw-quartal">Quartal<select data-aw-quartal>' . $wahl . '</select></label><p class="muted">Der Zeitraum steht nicht in der Datei. Bitte genau das Quartal wählen, das in T2med eingestellt war.</p>'
            . '<label class="aw-hinein" data-ablage>' . self::ico('import') . '<span><b class="aw-pc">Dateien hierher ziehen oder <u>auswählen</u></b><b class="aw-handy">Dateien auswählen</b><small>EBM, GOÄ und HZV, auch alle zusammen.' . (Regelwerk::stelle() === null ? '' : ' Dazu die PDFs der Prüfungsstelle.') . '</small></span><input type="file" multiple accept=".csv,.txt,.json,text/csv,text/plain,application/json,.pdf,application/pdf"></label>'
            . '<noscript><p class="error">Zum Einlesen bitte JavaScript einschalten.</p></noscript><p class="error" data-aw-fehler hidden role="alert"></p><ul class="aw-vorschau" data-aw-vorschau></ul>'
            . (Einst::gefragt() ? '' : self::frage()) . '<div data-aw-fertig hidden><p class="aw-tun"><button type="button" class="primary mit-icon" data-aw-uebernehmen>' . self::ico('haken') . '<span>Übernehmen</span></button><button type="button" class="secondary" data-aw-verwerfen>Verwerfen</button></p></div>'
            . '<p class="hilfe-zeile muted"><span>Gespeichert werden nur die Summen je Ziffer, nicht die Datei.</span>' . \PraxisherzModul::hilfe('Praxisherz liest Ziffer, Text, Anzahl und Summe und wie oft jeder Arzt die Ziffer eingetragen hat. Nicht übernommen werden LANR und BSNR, Behandlungsort und Privatabrechnungsgruppe. Eine Datei mit Angaben zu Patienten wird abgelehnt.') . '</p></section></div>'
            . '<div>' . self::weg($bestand === []) . self::bestand($bestand) . self::pruefstelle() . '</div></div>';
        return $o;
    }

    /** Einmal beim ersten Einlesen */
    private static function frage(): string {
        return '<fieldset class="aw-frage" data-aw-frage hidden><legend>Einmal vorweg</legend><p class="muted">Danach richten sich Leistungsgruppen und Regeln. Später änderbar in den Einstellungen.</p><label>Fachrichtung' . EinstAnsicht::wahl(null) . '</label>'
            . (Einst::land() === null ? '<p class="muted">Ihr Bundesland ist noch nicht bekannt. Ein Admin trägt es unter Praxis → Öffnungszeiten bei den Feiertagen ein.</p>' : '<p class="muted">Bundesland: ' . self::h(Einst::landName()) . ', wie bei den Feiertagen Ihrer Praxis.</p>') . '</fieldset>';
    }

    private static function weg(bool $offen): string {
        return '<details class="card aw-weg"' . ($offen ? ' open' : '') . '><summary><h2>So kommen Sie an die Dateien</h2></summary><ol class="steps"><li>In T2med <b>Statistiken</b> öffnen und <b>EBM-Ziffern</b> wählen.</li><li>Als Zeitraum das ganze Quartal einstellen und <b>Aktualisieren</b> anklicken.</li><li><b>Export</b> anklicken und die Datei speichern.</li><li>Dasselbe mit <b>GOÄ-Ziffern</b> und <b>HZV</b>, immer mit demselben Zeitraum.</li><li>Alle Dateien hier hineinziehen.</li></ol><p><a href="/hilfe/auswertung">Ausführliche Anleitung</a></p></details>';
    }

    /** PDFs der Prüfungsstelle: was da ist, und woher man sie bekommt. Nur für Praxen, deren KV sie so ausgibt. */
    private static function pruefstelle(): string {
        if (($x = Regelwerk::stelle()) === null) return '';
        $o = '<section class="card" id="pruefstelle"><div class="kartenkopf"><h2>Prüfungsstelle</h2>' . \PraxisherzModul::hilfe('Im Portal der ' . $x['stelle'] . ' liegen je Quartal zwei PDFs: die Häufigkeitsstatistik (' . $x['ziffern'] . ') und die Gesamtübersicht (' . $x['gruppen'] . '). Damit vergleicht Praxisherz jede Ziffer mit der Fachgruppe. Das Quartal steht in der Datei. Übernommen werden nur Zahlen, nicht Name, Anschrift, LANR oder BSNR; die Datei wird nicht gespeichert.') . '</div>' . \PraxisherzModul::quellen('datei');
        $b = Pruefstatistik::bestand(); if (!$b) return $o . '<p class="muted">Noch nichts. Die beiden PDFs einfach links mit hineinziehen.</p></section>';
        $l = []; $vor = '';
        foreach ($b as $z) {
            if ($z['quartal'] !== $vor) $l[] = '<li><h3>' . (self::$r['ansehen'] ? '<a href="' . self::a('/ziffern?' . http_build_query(['q' => $z['quartal'], 'ansicht' => 'vergleich'])) . '">' . Quartal::name($z['quartal']) . '</a>' : Quartal::name($z['quartal'])) . '</h3>';
            $vor = $z['quartal']; $name = Pruefstatistik::ARTEN[$z['art']];
            $l[count($l) - 1] .= '<div><span><strong>' . $name . '</strong><small>' . self::h($z['wer']) . ', ' . Quartal::tag(Quartal::tagVon((int)$z['zeit'])) . '</small></span><span class="aw-knoepfe">' . self::form('pruefstelle-weg', ['q' => $z['quartal'], 'art' => $z['art']], '<button class="ib rot" title="Entfernen" aria-label="Entfernen: ' . $name . ', ' . Quartal::name($z['quartal']) . '" data-loeschen="Entfernen?">' . self::ico('loeschen') . '</button>', 'inline') . '</span></div>';
        }
        return $o . self::bestandListe(array_map(static fn(string $z): string => $z . '</li>', $l)) . '</section>';
    }

    private static function bestand(array $bestand): string {
        $o = '<section class="card" id="bestand"><h2>Schon eingelesen</h2>';
        if (!$bestand) return $o . '<p class="muted">Noch nichts.</p></section>';
        $l = [];
        foreach ($bestand as $q => $b) {
            $z1 = '<li><h3><a href="' . self::a('/?q=' . $q) . '">' . Quartal::name((string)$q) . '</a></h3>';
            foreach (array_intersect_key(array_replace(array_flip(array_keys(Statistik::BEREICHE)), $b), $b) as $art => $z) {
                $name = Statistik::BEREICHE[$art] . ', ' . Quartal::name((string)$q);
                $z1 .= '<div><span><strong>' . Statistik::BEREICHE[$art] . '</strong> ' . Zahl::euro((int)$z['summe']) . ((int)$z['voll'] === 1 ? '' : ' <span class="tag warn">Stand ' . Quartal::tag((string)$z['stand'], false) . '</span>') . '<small>' . self::h((string)$z['wer']) . ', ' . Quartal::tag(Quartal::tagVon((int)$z['zeit'])) . '</small></span><span class="aw-knoepfe">'
                    . ((int)$z['frueher'] === 1 ? self::form('entfernen', ['id' => (int)$z['id']], '<button class="ib" title="Vorigen Stand zurückholen" aria-label="Vorigen Stand zurückholen: ' . self::h($name) . '" data-frage="Vorigen Stand holen?">' . self::ico('zurueck') . '</button>', 'inline')
                        : self::form('entfernen', ['id' => (int)$z['id']], '<button class="ib rot" title="Entfernen" aria-label="Entfernen: ' . self::h($name) . '" data-loeschen="Entfernen?">' . self::ico('loeschen') . '</button>', 'inline')) . '</span></div>';
            }
            $l[] = $z1 . '</li>';
        }
        return $o . self::bestandListe($l) . '</section>';
    }
}
