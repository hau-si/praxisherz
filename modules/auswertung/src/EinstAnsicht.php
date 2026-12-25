<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Einstellungen (nur Admin): Pakete, Zuschläge der KV, HZV-Pauschalen, Beträge der Regelstände, Hinweise, Personen, Ziffergruppen, Aufbewahrung. */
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

    public static function seite(\PraxisherzModul $k, array $in = []): string {
        $g = new Gruppen(); $fach = Pakete::liste('fach')[(string)Einst::fach()] ?? 'andere'; $hzv = Pakete::liste('hzv')[(string)Einst::hzv()] ?? 'ohne';
        $belege = '';
        foreach ($g->belege() as $name => $b) $belege .= '<p class="muted"><strong>' . self::h((string)$name) . ':</strong> ' . self::h($b) . '</p>';
        $paket = self::form('paket', [], '<div class="form-zwei"><label>Fachrichtung' . self::wahl('fach', Einst::fach() ?? 'hausarzt', 'andere') . '</label><label>HZV: Bundesland' . self::wahl('hzv', Einst::hzv() ?? (Einst::landVorschlag($k) ?: null), 'anderes oder keine HZV') . '</label><label>Kassenärztliche Vereinigung' . self::kv() . '</label></div>'
            . '<p class="muted">Bestimmt Leistungsgruppen, Vertragsnamen und Abrechnungsregeln. Ohne passende Auswahl steht alles unter „Sonstige“ mit dem Text aus T2med.</p><p><button class="primary">Speichern</button></p>') . ($belege !== '' ? '<details class="how"><summary>Woher die Zuordnung kommt</summary>' . $belege . '</details>' : '');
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
            . self::zuschlaege($k, $in)
            . self::bereich('<details class="fold" id="hinweise" data-symbol="glocke"><summary><h2>Hinweise</h2>', 'ab ' . Einst::schwelle() . ' %', $hin)
            . self::bereich('<details class="fold" id="personen" data-symbol="team"><summary><h2>Ärzte und Benutzer</h2>', Einst::jeBenutzer() ? 'auch je Benutzer' : 'nur Ärzte', $leute)
            . self::bereich('<details class="fold" id="gruppen" data-symbol="liste"><summary><h2>Ziffergruppen</h2>', count($g->gruppen) . ' Leistungen', $gr)
            . self::bereich('<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2>', ($j = Einst::aufheben()) > 0 ? $j . ' Jahre' : 'nichts löschen', self::form('aufbewahrung', [], '<label>Eingelesene Quartale löschen' . self::zahlen('aufheben', Einst::AUFHEBEN, $j, static fn(int $w): string => $w === 0 ? 'nie' : 'nach ' . $w . ' Jahren') . '</label><p class="muted">Gespeichert sind nur Summen, keine Patientendaten.</p><p><button class="primary">Speichern</button></p>')) . '</div>';
    }

    private static function kv(): string {
        $w = Einst::kv(); $o = '<select name="kv">' . ($w === null ? '<option value="">Bitte wählen</option>' : '');
        foreach (Regelstand::laender() as $id => $name) $o .= '<option value="' . $id . '"' . ($id === $w ? ' selected' : '') . '>KV ' . self::h($name) . '</option>';
        return $o . '<option value=""' . ($w === '' ? ' selected' : '') . '>andere</option></select>';
    }

    /** Drei Bereiche: Zuschläge der KV, HZV-Pauschalen (nur mit HZV), Beträge */
    private static function zuschlaege(\PraxisherzModul $k, array $in): string {
        $v = Angaben::vertraege(); $a = Angaben::dauerhaft(); $zeiten = Angaben::randzeiten((array)$k->verbindung('zeiten'));
        $form = static function (string $ort) use ($v, $a, $zeiten): string {
            $o = ''; $g = '';
            foreach (Angaben::felder($v, $ort) as $n => [$gruppe, $art, $name, $hilfe, , $x]) {
                if ($gruppe !== $g) { $o .= ($g === '' ? '' : '</div>') . '<h3>' . (['Personal' => 'Gemeldetes Personal', 'Gemeldet' => 'Weitere Meldungen'][$gruppe] ?? $gruppe) . '</h3><div class="form-zwei">'; $g = $gruppe; }
                $o .= self::feld($n, $art, $name, $hilfe, $x, $a[$n] ?? null, $n === 'randzeiten' && $zeiten && !isset($a[$n]) ? 'In Ihren Öffnungszeiten steht: ' . implode(', ', $zeiten) . '. Ist das der KV gemeldet, wählen Sie „ja“.' : '');
            }
            return self::form('angaben-' . $ort, [], $o . '</div><p><button class="primary">Speichern</button></p>');
        };
        $land = Regelstand::laender()[(string)Einst::kv()] ?? null; $namen = array_map(static fn(string $x): string => (new Gruppen())->vertrag($x), $v);
        $q = Quartal::gueltig($in['q'] ?? null) ? $in['q'] : (Regelstand::fuer('kv', Einst::kv(), Einst::fach(), Quartal::laufend()) === null ? (string)(Regelstand::reihe('kv', Einst::kv(), Einst::fach())[0]['von'] ?? Quartal::laufend()) : Quartal::laufend());
        [$kv, $hzv] = [Regelstand::fuer('kv', Einst::kv(), Einst::fach(), $q), Regelstand::fuer('hzv', Einst::hzv(), Einst::fach(), $q)];
        $o = self::bereich('<details class="fold" id="zuschlaege" data-symbol="euro"><summary><h2>Zuschläge der KV</h2>', $land !== null ? 'KV ' . $land : 'keine Regeln für Ihre KV', '<p class="muted">Was nicht in der Statistik steht, aber für die Zuschläge zählt. Zahlen, die sich jedes Quartal ändern, stehen unter <a href="' . self::a('/zuschlaege?ansicht=zahlen') . '">Zuschläge, Zahlen zum Quartal</a>.</p>' . $form('kv'));
        if ($v) $o .= self::bereich('<details class="fold" id="hzvpauschalen" data-symbol="rechnung"><summary><h2>HZV-Pauschalen</h2>', implode(', ', $namen), '<p class="muted">Gefragt wird nur, was für Ihre Verträge zählt. Meldungen gelten ab dem Quartal danach.</p>' . $form('hzv'));
        return $o . self::bereich('<details class="fold" id="betraege" data-symbol="tabelle"><summary><h2>Beträge und Regelstand</h2>', $kv !== null || $hzv !== null ? 'geprüft am ' . Quartal::tag(($kv ?? $hzv)->daten['geprueft_am']) : 'keine Regeln', self::betraege($kv, $hzv, $v, $q));
    }
    private static function feld(string $n, string $art, string $name, string $hilfe, mixed $x, mixed $wert, string $dazu): string {
        $id = 'f-' . $n; $h = $hilfe !== '' ? \PraxisherzModul::hilfe($hilfe) : '';
        if ($art === 'ja') return '<div class="aw-feld"><label class="check"><input type="checkbox" id="' . $id . '" name="a[' . $n . ']" value="1"' . (($wert ?? $x) === true ? ' checked' : '') . '> ' . self::h($name) . '</label>' . $h . '</div>';
        $w = $wert === null ? '' : (is_float($wert) || is_int($wert) ? self::betrag((float)$wert, 0) : (string)$wert);
        if ($art === 'quartal') { $x = array_combine(Quartal::wahl(), array_map(Quartal::name(...), Quartal::wahl())); if ($w !== '' && !isset($x[$w])) $x[$w] = Quartal::name($w); }
        $o = '<div class="aw-feld"><label for="' . $id . '">' . self::h($name) . '</label>' . $h;
        if ($art === 'komma') $o .= '<input id="' . $id . '" name="a[' . $n . ']" inputmode="decimal" maxlength="10" autocomplete="off" value="' . self::h($w) . '">';
        else { $o .= '<select id="' . $id . '" name="a[' . $n . ']"><option value="">' . ($art === 'quartal' ? 'schon länger' : (in_array($n, ['verah_std', 'pcm_std'], true) ? 'niemand gemeldet' : 'nicht angegeben')) . '</option>'; foreach ($x as $k => $t) $o .= '<option value="' . $k . '"' . ((string)$k === $w ? ' selected' : '') . '>' . self::h($t) . '</option>'; $o .= '</select>'; }
        return $o . ($dazu !== '' ? '<p class="muted">' . self::h($dazu) . '</p>' : '') . '</div>';
    }
    /** „5,00“, „0,127404“; mindestens $n Nachkommastellen */
    private static function betrag(float $w, int $n = 2): string { [$g, $k] = explode(',', number_format($w, 6, ',', '')); $k = str_pad(rtrim($k, '0'), $n, '0'); return $g . ($k === '' ? '' : ',' . $k); }

    private static function betraege(?Regelstand $kv, ?Regelstand $hzv, array $vertraege, string $q): string {
        $ab = array_values(array_unique(array_merge(array_column(Regelstand::reihe('kv', Einst::kv(), Einst::fach()), 'von'), array_column(Regelstand::reihe('hzv', Einst::hzv(), Einst::fach()), 'von')))); sort($ab);
        if (!$ab) return '<p class="muted">Für Ihre Fachrichtung und Region gibt es noch keine Regeln. Praxisherz rechnet dann keine Zuschläge.</p>';
        $jetzt = max($kv?->daten['von'] ?? '', $hzv?->daten['von'] ?? ''); $o = '<p class="muted">Leer gilt die Vorgabe aus den veröffentlichten Regeln. Ein eigener Betrag gilt ab diesem Quartal weiter, auch wenn eine neue Vorgabe kommt.</p><nav class="vg-chips" aria-label="Regeln ab">';
        foreach ($ab as $s) $o .= '<a class="vg-chip' . ($s === $jetzt ? ' on' : '') . '" href="' . self::a('/einstellungen?q=' . $s . '#betraege') . '"' . ($s === $jetzt ? ' aria-current="true"' : '') . '>ab ' . Quartal::name($s) . '</a>';
        $o .= '</nav>';
        foreach (['kv' => $kv, 'hzv' => $hzv] as $teil => $s) {
            if ($s === null || ($teil === 'hzv' && !$vertraege)) continue;
            $d = $s->daten; $eigene = Angaben::eigene(); $bloecke = [];
            foreach (Regelstand::betraege($d) as $schl => $b) {
                if ($b['vertrag'] !== '' && !in_array($b['vertrag'], $vertraege, true)) continue;
                $schl = (string)$schl; $g = Regelstand::betrag($d, $schl, $eigene, $q); $id = 'f-' . ZuschlagAnsicht::id($schl); $vorgabe = $b['wert'] === null ? 'keine Vorgabe' : 'Vorgabe ' . self::betrag($b['wert']) . ' ' . $b['einheit'];
                $neuer = $g['eigen'] && $g['ab'] < $d['von'];
                $bloecke[$b['vertrag']][] = '<div class="aw-betrag"><label for="' . $id . '">' . self::h($b['name']) . '</label><input id="' . $id . '" name="a[' . self::h($schl) . ']" inputmode="decimal" maxlength="10" autocomplete="off" value="' . ($g['eigen'] ? self::betrag($g['wert']) : '') . '" placeholder="' . ($b['wert'] === null ? 'eintragen' : self::betrag($b['wert'])) . '"><span>' . $b['einheit'] . '</span><small>'
                    . self::h($vorgabe) . ($b['sicher'] === 'belegt' ? '' : ', ' . ($b['sicher'] === 'unsicher' ? 'unsicher' : 'Näherung')) . '. ' . ($b['hinweis'] !== '' ? self::h($b['hinweis']) . ' ' : '') . 'Quelle: ' . ZuschlagAnsicht::quelle($d['quellen'][$b['quelle']]) . ($neuer ? ' <strong>Ihr eigener Betrag gilt seit ' . Quartal::name($g['ab']) . ' weiter, obwohl es neue Regeln gibt.</strong>' : '') . '</small>'
                    . ($g['eigen'] ? '<button class="link" form="aw-zurueck-' . $teil . '" name="schluessel" value="' . self::h($schl) . '">auf Vorgabe zurück</button>' : '') . '</div>';
            }
            $innen = '';
            foreach ($bloecke as $v => $z) $innen .= $v === '' ? implode('', $z) : '<details class="aw-gruppe"><summary>' . self::h($d['vertraege'][$v]['name']) . ' <span class="muted">' . count($z) . '</span></summary>' . implode('', $z) . '</details>';
            $o .= '<h3>' . self::h($d['name']) . '</h3><p class="muted">Gilt ab ' . Quartal::name($d['von']) . ', geprüft bis ' . Quartal::name($d['geprueft_bis']) . ', zuletzt am ' . Quartal::tag($d['geprueft_am']) . '. Neue Regeln kommen mit einer neuen Version des Moduls.' . ($s->alt ? ' <strong>Für das ' . Quartal::name($q) . ' nicht geprüft.</strong>' : '') . '</p>'
                . self::form('betraege', ['teil' => $teil, 'q' => $d['von']], $innen . '<p><button class="primary">Speichern</button></p>', 'aw-betraege') . self::form('betrag-zurueck', ['teil' => $teil, 'q' => $d['von']], '', '', ' id="aw-zurueck-' . $teil . '" hidden');
        }
        return $o;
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
