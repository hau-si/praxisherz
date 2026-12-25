<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Einstellungen (nur Admin): Pakete, Hinweise, Personen, Ziffergruppen, Aufbewahrung. */
final class EinstAnsicht extends Ansicht {
    /** Auswahl der Pakete; $wert null = noch nichts gewählt */
    public static function wahl(string $art, ?string $wert, string $andere): string {
        $o = '<select name="' . $art . '" required>' . ($wert === null ? '<option value="-">Bitte wählen</option>' : '');
        foreach (Pakete::liste($art) as $id => $name) $o .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === $wert ? ' selected' : '') . '>' . self::h($name) . '</option>';
        return $o . '<option value=""' . ($wert === '' ? ' selected' : '') . '>' . $andere . '</option></select>';
    }
    private static function bereich(string $kopf, string $stand, string $inhalt): string {
        return $kopf . '<span class="muted">' . self::h($stand) . '</span></summary><div class="fold-body">' . $inhalt . '</div></details>';
    }
    private static function zahlen(string $name, array $werte, int $wert, callable $text): string {
        return '<select name="' . $name . '">' . implode('', array_map(static fn(int $w): string => '<option value="' . $w . '"' . ($w === $wert ? ' selected' : '') . '>' . $text($w) . '</option>', $werte)) . '</select>';
    }

    public static function seite(\PraxisherzModul $k): string {
        $g = new Gruppen(); $fach = Pakete::liste('fach')[(string)Einst::fach()] ?? 'andere'; $hzv = Pakete::liste('hzv')[(string)Einst::hzv()] ?? 'ohne';
        $belege = '';
        foreach ($g->belege() as $name => $b) $belege .= '<p class="muted"><strong>' . self::h((string)$name) . ':</strong> ' . self::h($b) . '</p>';
        $paket = self::form('paket', [], '<div class="form-zwei"><label>Fachrichtung' . self::wahl('fach', Einst::fach() ?? 'hausarzt', 'andere') . '</label><label>HZV: Bundesland' . self::wahl('hzv', Einst::hzv() ?? (Einst::landVorschlag($k) ?: null), 'anderes oder keine HZV') . '</label></div>'
            . '<p class="muted">Bestimmt Leistungsgruppen und Vertragsnamen. Ohne passende Auswahl steht alles unter „Sonstige“ mit dem Text aus T2med.</p><p><button class="primary">Speichern</button></p>') . ($belege !== '' ? '<details class="how"><summary>Woher die Zuordnung kommt</summary>' . $belege . '</details>' : '');
        $hin = self::form('hinweise', [], '<div class="form-zwei"><label>Hinweis ab einer Änderung von' . self::zahlen('schwelle', Einst::SCHWELLEN, Einst::schwelle(), static fn(int $w): string => $w . ' %') . '</label><label>Nur bei Ziffern mit mindestens' . self::zahlen('mindest', Einst::MINDEST, Einst::mindest(), static fn(int $w): string => $w . ' Einträgen') . '</label></div>'
            . '<p class="hilfe-zeile muted"><span>Kleinere Änderungen und seltene Ziffern sind oft Zufall.</span>' . \PraxisherzModul::hilfe("Beim EBM muss sich nicht nur die Anzahl so stark ändern, sondern auch die Anzahl je Versichertenpauschale. So gibt es keinen Hinweis, nur weil insgesamt mehr oder weniger Patienten da waren. Bei der HZV zählt dafür die Anzahl je Arztkontakt (0000). Bei Privat steht keine solche Zahl in der Datei.\n\n" . self::KONTAKTE) . '</p><p><button class="primary">Speichern</button></p>');
        $gr = '<p class="muted">Eine Leistung fasst gleiche Ziffern aus EBM, HZV-Verträgen und Privat zusammen. Je Zeile ein Bereich.</p><details class="how"><summary>Schreibweise</summary><p><code>EBM: 03230</code> auch mit Buchstaben dahinter (03230V)<br><code>EBM: 03001-03005</code> von bis<br><code>EBM: 89*</code> alles, was so beginnt<br><code>HZV: 1410</code> alle Verträge, mit und ohne führende Null<br><code>HZV AOK_BY_HZV: 4401-4403</code> nur dieser Vertrag<br><code>Privat: 410</code></p></details>';
        foreach ($g->gruppen as $id => $x) $gr .= '<details class="aw-gruppe"><summary>' . self::h($x['name']) . ' <span class="muted">' . count($x['muster']) . '</span></summary>' . self::gruppe((string)$id, $x['name'], Gruppen::alsText($x['muster']))
            . self::form('gruppe-weg', ['id' => (string)$id], '<button class="ib rot" title="Leistung löschen" aria-label="Leistung löschen: ' . self::h($x['name']) . '" data-loeschen="Leistung löschen?">' . self::ico('loeschen') . '</button>', 'inline aw-gw') . '</details>';
        $gr .= '<details class="aw-gruppe"><summary>' . self::ico('plus') . 'Neue Leistung</summary>' . self::gruppe('', '', '') . '</details>';
        if (Einst::lesen('gruppen') !== null) $gr .= self::form('gruppen-vorgabe', [], '<button class="secondary" data-frage="Alle Änderungen verwerfen?">Auf Vorgabe zurücksetzen</button>');
        $leute = self::leute($k);
        return self::kopfzeile('/einstellungen') . '<div data-einst>'
            . self::bereich('<details class="fold" id="paket" data-symbol="arztpraxis" open><summary><h2>Fachrichtung und HZV</h2>', $fach . ', HZV ' . $hzv, $paket)
            . self::bereich('<details class="fold" id="hinweise" data-symbol="glocke"><summary><h2>Hinweise</h2>', 'ab ' . Einst::schwelle() . ' %', $hin)
            . self::bereich('<details class="fold" id="personen" data-symbol="team"><summary><h2>Ärzte und Benutzer</h2>', Einst::jeBenutzer() ? 'auch je Benutzer' : 'nur Ärzte', $leute)
            . self::bereich('<details class="fold" id="gruppen" data-symbol="liste"><summary><h2>Ziffergruppen</h2>', count($g->gruppen) . ' Leistungen', $gr)
            . self::bereich('<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2>', ($j = Einst::aufheben()) > 0 ? $j . ' Jahre' : 'nichts löschen', self::form('aufbewahrung', [], '<label>Eingelesene Quartale löschen' . self::zahlen('aufheben', Einst::AUFHEBEN, $j, static fn(int $w): string => $w === 0 ? 'nie' : 'nach ' . $w . ' Jahren') . '</label><p class="muted">Gespeichert sind nur Summen, keine Patientendaten.</p><p><button class="primary">Speichern</button></p>')) . '</div>';
    }

    private static function gruppe(string $id, string $name, string $text): string {
        return self::form('gruppe', ['id' => $id], '<label>Name<input name="name" maxlength="40" required value="' . self::h($name) . '"></label><label>Ziffern<textarea name="muster" rows="' . max(3, min(9, substr_count($text, "\n") + 2)) . '" spellcheck="false">' . self::h($text) . '</textarea></label><button class="primary">Speichern</button>');
    }

    private static function leute(\PraxisherzModul $k): string {
        $konten = array_values(array_unique(array_column($k->personen(), 'name'))); sort($konten);
        $o = '<datalist id="aw-konten">' . implode('', array_map(static fn(string $n): string => '<option value="' . self::h($n) . '">', $konten)) . '</datalist>';
        $zeile = static fn(string $x): string => '<label class="aw-person"><span>' . self::h($x) . '</span><input name="name[' . self::h($x) . ']" list="aw-konten" maxlength="60" value="' . self::h(Einst::personen()[$x]['name'] ?? '') . '" placeholder="Name eintragen" autocomplete="off"></label>';
        $liste = static fn(string $art): array => array_map('strval', array_column(Speicher::zeilen('SELECT DISTINCT kuerzel FROM anteile WHERE art = ? ORDER BY kuerzel LIMIT 100', [$art]), 'kuerzel'));
        $aerzte = $liste('arzt'); $nutzer = array_values(array_diff($liste('benutzer'), $aerzte));
        $o .= $aerzte || $nutzer ? self::form('personen', [], '<p class="muted">Freiwillig: So heißen die Kürzel aus T2med in der Auswertung.</p>' . implode('', array_map($zeile, $aerzte)) . ($nutzer ? '<h3>Benutzer</h3>' . implode('', array_map($zeile, $nutzer)) : '') . '<p><button class="primary">Speichern</button></p>')
            : '<p class="muted">Sobald eine Statistik eingelesen ist, stehen hier die Kürzel der Ärzte und lassen sich Personen zuordnen.</p>';
        $an = Einst::jeBenutzer();
        return $o . '<h3>Zahlen je Benutzer</h3><p>Die Datei enthält auch, wie oft jede Person eine Ziffer eingetragen hat, also auch MFA. Das ist eine Leistungskontrolle von Beschäftigten. Deshalb liest Praxisherz diese Zahlen ab Werk nicht ein. Klären Sie das vor dem Einschalten im Team und mit Ihrem Datenschutz.</p>'
            . self::form('je-benutzer', ['an' => $an ? '0' : '1'], '<button class="secondary" ' . ($an ? 'data-frage="Ausschalten und Zahlen löschen?">Ausschalten und Zahlen je Benutzer löschen' : 'data-frage="Zahlen je Benutzer einlesen?">Zahlen je Benutzer einschalten') . '</button>') . '<p class="muted">Gilt für Dateien, die Sie danach einlesen; frühere dafür noch einmal einlesen. Beträge je Person gibt es nie.</p>';
    }
}
