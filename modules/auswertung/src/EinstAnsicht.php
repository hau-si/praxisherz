<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Einstellungen (nur Admin): Regelpakete, Zuschläge der KV, HZV-Pauschalen, Beträge der Regelstände, Hinweise, Personen, Ziffergruppen, Aufbewahrung. */
final class EinstAnsicht extends Ansicht {
    /** Fachrichtungen, zu denen es Regeln gibt; $wert null = noch nichts gewählt: das erste Fach ist vorgewählt */
    public static function wahl(?string $wert): string {
        $o = '<select name="fach" required>'; $wert ??= (string)array_key_first(Pakete::faecher());
        foreach (Pakete::faecher() as $id => $name) $o .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === $wert ? ' selected' : '') . '>' . self::h($name) . '</option>';
        return $o . '<option value=""' . ($wert === '' ? ' selected' : '') . '>andere, noch keine Regeln</option></select>';
    }
    private static function bereich(string $kopf, string $stand, string $inhalt): string {
        return $kopf . '<span class="muted">' . self::h($stand) . '</span></summary><div class="fold-body">' . $inhalt . '</div></details>';
    }
    private static function zahlen(string $name, array $werte, int $wert, callable $text): string {
        return '<select name="' . $name . '">' . implode('', array_map(static fn(int $w): string => '<option value="' . $w . '"' . ($w === $wert ? ' selected' : '') . '>' . $text($w) . '</option>', $werte)) . '</select>';
    }

    public static function seite(\PraxisherzModul $k, array $in = []): string {
        $g = new Gruppen();
        $hin = self::form('hinweise', [], '<div class="form-zwei"><label>Hinweis ab einer Änderung von' . self::zahlen('schwelle', Einst::SCHWELLEN, Einst::schwelle(), static fn(int $w): string => $w . ' %') . '</label><label>Nur bei Ziffern mit mindestens' . self::zahlen('mindest', Einst::MINDEST, Einst::mindest(), static fn(int $w): string => $w . ' Einträgen') . '</label></div><label>Altes Quartal unter „Prüfen“ zuerst zeigen<select name="abgabe"><option value="0">' . (Abgabe::kv(Quartal::laufend()) ? 'bis zur Abgabefrist der KV' : 'bis zum 10.') . '</option>' . implode('', array_map(static fn(int $t): string => '<option value="' . $t . '"' . ($t === Abgabe::eigener() ? ' selected' : '') . '>bis zum ' . $t . '. des neuen Quartals</option>', Abgabe::TAGE)) . '</select></label>'
            . '<p class="hilfe-zeile muted"><span>Kleinere Änderungen und seltene Ziffern sind oft Zufall.</span>' . \PraxisherzModul::hilfe("Beim EBM muss sich nicht nur die Anzahl so stark ändern, sondern auch die Anzahl je Versichertenpauschale. So gibt es keinen Hinweis, nur weil insgesamt mehr oder weniger Patienten da waren. Bei Privat steht keine solche Zahl in der Datei." . (Regelwerk::mitHzv() ? "\n\nBei der HZV zählt die Anzahl je Arztkontakt. " . self::kontakteHilfe($g) : '')) . '</p>' . '<p><button class="primary">Speichern</button></p>');
        $gr = '<p class="muted">Eine Leistung fasst gleiche Ziffern aus EBM, HZV-Verträgen und Privat zusammen. Je Zeile ein Bereich.</p><details class="how"><summary>Schreibweise</summary><p><code>EBM: 03230</code> auch mit Buchstaben dahinter (03230V)<br><code>EBM: 03001-03005</code> von bis<br><code>EBM: 89*</code> alles, was so beginnt<br><code>HZV: 1410</code> alle Verträge, mit und ohne führende Null<br>' . (($b = array_key_first(Pakete::vertraege((string)Einst::land(), (string)Einst::fach()))) !== null ? '<code>HZV ' . self::h((string)$b) . ': 4401-4403</code> nur dieser Vertrag<br>' : '') . '<code>Privat: 410</code></p></details>';
        foreach ($g->gruppen as $id => $x) $gr .= '<details class="aw-gruppe"><summary>' . self::h($x['name']) . ' <span class="muted">' . count($x['muster']) . '</span></summary>' . self::gruppe((string)$id, $x['name'], Gruppen::alsText($x['muster']))
            . self::form('gruppe-weg', ['id' => (string)$id], '<button class="ib rot" title="Leistung löschen" aria-label="Leistung löschen: ' . self::h($x['name']) . '" data-loeschen="Leistung löschen?">' . self::ico('loeschen') . '</button>', 'inline aw-gw') . '</details>';
        $gr .= '<details class="aw-gruppe"><summary>' . self::ico('plus') . 'Neue Leistung</summary>' . self::gruppe('', '', '') . '</details>';
        if (Einst::lesen('gruppen') !== null) $gr .= self::form('gruppen-vorgabe', [], '<button class="secondary" data-frage="Alle Änderungen verwerfen?">Auf Vorgabe zurücksetzen</button>');
        $leute = self::leute($k);
        return self::kopfzeile('/einstellungen') . '<div data-einst>'
            . self::bereich('<details class="fold" id="paket" data-symbol="arztpraxis" open><summary><h2>Regelpakete</h2>', implode(', ', array_filter([Pakete::faecher()[(string)Einst::fach()] ?? '', Einst::landName(), ($n = count(Einst::vertraege())) > 0 ? $n . ($n === 1 ? ' HZV-Vertrag' : ' HZV-Verträge') : ''])) ?: 'noch nichts gewählt', self::pakete($k, $g))
            . self::bereich('<details class="fold" id="qualifikationen" data-symbol="arzt"><summary><h2>Ärzte und Qualifikationen</h2>', QualifikationAnsicht::stand(), QualifikationAnsicht::karte($k, $in))
            . self::zuschlaege($k, $in)
            . self::bereich('<details class="fold" id="ziffern-aus" data-symbol="schliessen"><summary><h2>' . ZifferAusAnsicht::TITEL . '</h2>', ZifferAusAnsicht::stand(), ZifferAusAnsicht::liste('einst'))
            . self::bereich('<details class="fold" id="preise" data-symbol="tabelle"><summary><h2>Eigene Beträge je Ziffer</h2>', ($n = count(Preisliste::eigene())) === 0 ? 'keine' : $n . ($n === 1 ? ' Ziffer' : ' Ziffern'), Preishinweis::einstellung())
            . self::bereich('<details class="fold" id="hinweise" data-symbol="glocke"><summary><h2>Hinweise</h2>', 'ab ' . Einst::schwelle() . ' %', $hin)
            . self::bereich('<details class="fold" id="uebersicht" data-symbol="statistik"><summary><h2>Übersicht</h2>', Pruefzeit::jeArzt() ? 'Prüfzeit auch je Arzt' : 'Prüfzeit nur für die Praxis', self::uebersicht())
            . (Empfang::basis($_SERVER)['hinweise'] !== '' ? self::bereich('<details class="fold" id="termine" data-symbol="kalender"><summary><h2>Nächste Termine</h2>', Termine::an() ? 'nächster Termin wird gelesen' : 'aus', self::termine()) : '')
            . (Empfang::basis($_SERVER)['hinweise'] !== '' ? self::bereich('<details class="fold" id="dmp" data-symbol="puls"><summary><h2>DMP</h2>', DmpEinladung::vonSelbst() ? 'lädt von selbst ein' : 'einladen auf Klick', DmpEinst::karte($k)) : '')
            . self::bereich('<details class="fold" id="personen" data-symbol="team"><summary><h2>Ärzte und Benutzer</h2>', Einst::jeBenutzer() ? 'auch je Benutzer' : 'nur Ärzte', $leute)
            . self::bereich('<details class="fold" id="gruppen" data-symbol="liste"><summary><h2>Ziffergruppen</h2>', count($g->gruppen) . ' Leistungen', $gr)
            . self::bereich('<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2>', ($j = $k->fristen()->wert('quartale', Einst::fristBisher())) !== null ? $j . ' Jahre' : 'nichts löschen', '<p>' . ($j !== null ? 'Eingelesene Quartale werden nach ' . $j . ' Jahren gelöscht.' : 'Eingelesene Quartale werden nicht von selbst gelöscht.') . ' Ein Admin ändert das in der Basis unter Einrichtung → Übersichten.</p><p class="muted">Gespeichert sind nur Summen, keine Patientendaten.</p>') . '</div>';
    }

    /** Prüfzeit je Arzt (ab Werk aus) und eigener Vergleichswert der Fachgruppe */
    private static function uebersicht(): string {
        $an = Pruefzeit::jeArzt(); $e = (array)Einst::lesen('vergleich', []); $f = Kennzahlen::fachgruppe();
        $o = '<h3>Prüfzeit je Arzt</h3>' . \PraxisherzModul::quellen(['datei', 'sicherung']) . '<p>Zeigt je Arzt die Stunden nach den Prüfzeiten der KV und, aus der T2med-Sicherung, die Zahl der Tage mit mehr als ' . Pruefzeit::paket()['stunden_tag'] . ' Stunden. Bei angestellten Ärzten ist das eine Leistungskontrolle. Klären Sie das vor dem Einschalten im Team und mit Ihrem Datenschutz. Sehen kann es nur, wer das Recht „Zahlen je Arzt“ hat.</p>'
            . self::form('pruefzeit-arzt', ['an' => $an ? '0' : '1'], '<button class="secondary" ' . ($an ? 'data-frage="Ausschalten und Tage löschen?">Ausschalten und Tage je Arzt löschen' : 'data-frage="Prüfzeit je Arzt zeigen?">Prüfzeit je Arzt einschalten') . '</button>');
        if (($s = Warnung::schwellen(Quartal::laufend())) !== null) $o .= '<h3>Warnfarben im Vergleich mit der Fachgruppe</h3><p class="muted">Rot richtet sich nach der Prüfungsvereinbarung und lässt sich nicht ändern. Gelb warnt vorher; Sie können es noch früher kommen lassen.</p>'
            . self::form('warn-gelb', [], '<label>Gelb ab<select name="gelb">' . implode('', array_map(static fn(int $g): string => '<option value="' . $g . '"' . ($g === $s['ziffer']['gelb'] ? ' selected' : '') . '>' . $g . ' % der Schwelle' . ($g === Warnung::GELB[0] ? ' (Vorgabe)' : '') . '</option>', Warnung::GELB)) . '</select></label><p><button class="primary">Speichern</button></p>');
        return $o . '<h3>KV je Fall: Vergleich mit der Fachgruppe</h3><p class="muted">' . ($f !== null && !$f['eigen'] ? 'Veröffentlicht: ' . self::h($f['name']) . '. ' : '') . 'Steht in Ihrem Honorarbescheid ein neuerer Wert, tragen Sie ihn ein. Er geht vor.</p>'
            . self::form('vergleich', [], '<div class="form-zwei"><label>Euro je Fall in der Fachgruppe<input name="wert" inputmode="decimal" maxlength="8" autocomplete="off" value="' . (isset($e['wert']) ? self::betrag((float)$e['wert']) : '') . '"></label><label>Aus dem<select name="vq">' . implode('', array_map(static fn(string $w): string => '<option value="' . $w . '"' . ($w === ($e['quartal'] ?? '') ? ' selected' : '') . '>' . Quartal::name($w) . '</option>', Quartal::wahl())) . '</select></label></div><p class="muted">Leer: Der veröffentlichte Wert gilt.</p><p><button class="primary">Speichern</button></p>');
    }

    /** Nächster Termin aus der T2med-Sicherung, ab Werk aus; Terminarten abwählbar */
    private static function termine(): string {
        $an = Termine::an(); $arten = Termine::arten(); $aus = Termine::aus();
        $o = \PraxisherzModul::quellen('sicherung') . '<p>Der Agent schickt mit den Hinweisen je Patient den Tag des nächsten Termins, sonst nichts: keine Uhrzeit, keinen Grund, keine Terminart. In Suche und Listen steht dann der nächste Termin, und Sie können nach „Ohne Termin“ filtern. Stand ist immer die letzte Sicherung.</p>';
        if (!$an) return $o . '<p class="muted">Für die Auswahl unten kommen dazu die Namen der Terminarten, die mindestens fünfmal vorkommen.</p>' . self::form('termine', ['an' => '1'], '<button class="primary" data-frage="Nächsten Termin lesen?">Einschalten</button>');
        $l = '';
        foreach ($arten as $a) $l .= '<label class="check"><input type="checkbox" name="mit[]" value="' . self::h($a['k']) . '"' . (in_array($a['k'], $aus, true) ? '' : ' checked') . '> ' . self::h($a['name']) . ' <span class="muted">' . Zahl::tausend((int)$a['n']) . '</span></label>';
        return $o . ($l === '' ? '<p class="muted">Die Terminarten stehen hier nach der nächsten Sicherung. Bis dahin zählen alle.</p>' : self::form('termine', ['an' => '1'], '<h3>Diese Terminarten zählen</h3><p class="muted">Haken weg bei allem, was kein Besuch ist, zum Beispiel interne Notizen.</p>' . $l . '<p><button class="primary">Speichern</button></p>')) . self::form('termine', ['an' => '0'], '<button class="secondary" data-frage="Ausschalten?">Ausschalten</button>');
    }
    /** Welche Regeln hier gelten: Fach, Land aus der Basis, HZV-Verträge dieses Landes. Verträge anderer Länder stehen hier nie. */
    private static function pakete(\PraxisherzModul $k, Gruppen $g): string {
        $fach = (string)Einst::fach(); $land = Einst::land(); $name = Einst::landName(); $neu = Einst::landAbgleichen($k); $o = '';
        if ($neu !== null) $o .= '<div class="aw-kasten"><div><p><strong>Das Bundesland hat sich geändert: ' . self::h($neu['name']) . '.</strong> Hier gelten noch die Regeln für ' . self::h($name) . '. Nach dem Umstellen sind sie abgeschaltet, nicht gelöscht.</p>' . self::form('land', [], '<button class="primary" data-frage="Auf ' . self::h($neu['name']) . ' umstellen?">Auf ' . self::h($neu['name']) . ' umstellen</button>') . '</div></div>';
        $f = '<div class="form-zwei"><label>Fachrichtung' . self::wahl(Einst::fach()) . '</label><div><p><strong>Bundesland: ' . ($land === null ? 'noch nicht bekannt' : self::h($name)) . '</strong></p><p class="muted">Kommt aus Praxis → Öffnungszeiten, Feiertage.</p></div></div>';
        if ($bezirke = Pakete::bezirke((string)$land, $fach)) {
            $f .= '<label>Kassenärztliche Vereinigung<select name="kv"><option value="">bitte wählen</option>';
            foreach ($bezirke as $id => $n) $f .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === Einst::kvLand() ? ' selected' : '') . '>' . self::h($n) . '</option>';
            $f .= '</select></label>' . (Einst::kvOffen() ? '<p class="muted">In ' . self::h($name) . ' gibt es ' . count($bezirke) . ' KVen mit eigenen Ziffern und Beträgen. Ohne Wahl gelten nur die Regeln des Bundes und der HZV-Verträge.</p>' : '');
        }
        $v = Pakete::vertraege((string)$land, $fach); $da = Einst::vorkommen(); $gewaehlt = Einst::vertraegeGewaehlt(); $an = $gewaehlt ? Einst::vertraege() : (array_values(array_intersect(array_map('strval', array_keys($v)), $da)) ?: Einst::vertraege());
        $erst = $gewaehlt ? [] : array_values(array_diff_key($v, array_flip(Einst::vertraege())));
        if ($v) {
            $f .= '<fieldset><legend>HZV-Verträge</legend><p class="muted">' . ($gewaehlt ? 'Regeln und Beträge gelten nur für die Verträge mit Haken.' : ($erst ? 'Noch nicht festgelegt. Bis dahin gelten alle außer ' . self::h(implode(' und ', $erst)) . '. ' . (count($erst) === 1 ? 'Dieser zählt, sobald er in Ihrer HZV-Statistik vorkommt' : 'Diese zählen, sobald sie in Ihrer HZV-Statistik vorkommen') . ' oder Sie den Haken setzen.' : 'Noch nicht festgelegt, bis dahin gelten alle.') . (array_intersect($da, array_keys($v)) ? ' Vorgeschlagen sind die, die in Ihren Zahlen vorkommen.' : '')) . '</p><input type="hidden" name="mit_vertraegen" value="1"><div class="aw-haken">';
            foreach ($v as $id => $n) $f .= '<label class="check"><input type="checkbox" name="vertrag[]" value="' . self::h((string)$id) . '"' . (in_array((string)$id, $an, true) ? ' checked' : '') . '> <span>' . self::h($n) . (in_array((string)$id, $da, true) ? ' <small class="muted">kommt in Ihren Zahlen vor</small>' : '') . (($bis = Pakete::ende((string)$land, $fach, (string)$id)) !== '' ? ' <small class="muted">' . ($bis < Quartal::laufend() ? 'beendet, galt' : 'gilt') . ' bis zum ' . Quartal::name($bis) . '</small>' : '') . '</span></label>';
            $f .= '</div></fieldset>';
        } elseif ($land !== null && isset(Pakete::faecher()[$fach])) $f .= '<p class="muted">' . (in_array('hzv', Pakete::fehlt($land, $fach), true) ? 'Die HZV-Verträge gehören zu den Zusatzinhalten. <a href="' . Pakete::HOLEN . '">Zusatzinhalte laden</a>' : 'Für dieses Bundesland gibt es noch kein HZV-Paket.') . '</p>';
        $o .= self::form('paket', [], $f . '<p><button class="primary">Speichern</button></p>');
        if (isset(Pakete::faecher()[$fach])) {
            if ($land !== null && !Einst::kvOffen() && Regelwerk::ab('kv') === []) $o .= '<p class="muted">' . self::h(Zuschlaege::ohneKv()) . '</p>';
            $o .= '<h3>Was hier gilt</h3><ul class="aw-bestand">';
            foreach ([['bund', '', ''], ['kv', Einst::kvLand(), ''], ...array_map(static fn(string $x): array => ['hzv', (string)$land, $x], Einst::vertraege())] as [$art, $l, $x]) {
                if ($art !== 'bund' && $l === '' || ($d = Pakete::zum(Pakete::reihe($art, $fach, $l, $x), Quartal::laufend())) === null) continue;
                $quelle = $d['quellen']['anlage'] ?? null;
                $o .= '<li><div><span><strong>' . self::h($d['name']) . '</strong><small>Gilt ab ' . Quartal::name($d['von']) . ', geprüft bis ' . Quartal::name($d['geprueft_bis']) . ', zuletzt am ' . Quartal::tag($d['geprueft_am']) . '. ' . (['geladen' => 'Geladen', 'bestand' => 'Aus Ihrer früheren Version übernommen'][$d['woher']] ?? 'Mitgeliefert') . ', Fassung ' . $d['fassung'] . '. Quelle: ' . ($quelle !== null ? ZuschlagAnsicht::quelle($quelle) : implode(', ', array_unique(array_map(ZuschlagAnsicht::quelle(...), array_slice(array_values(array_column($d['quellen'], null, 'name')), 0, 3))))) . ($art === 'hzv' && ($k = Pakete::zum(Pakete::alle()["kranz/$l/$x"] ?? [], Quartal::laufend())) !== null ? '; ' . ZuschlagAnsicht::quelle($k['quellen']['kranz']) : '') . '</small></span></div></li>';
            }
            $o .= '</ul>';
        } elseif (Einst::gefragt()) $o .= '<p class="muted">Für Ihre Fachrichtung gibt es noch kein Paket. Alles steht unter „Sonstige“ mit dem Text aus T2med.</p>';
        Pakete::alle($fehler); if (preg_grep('/^geladen: /', array_keys($fehler))) $o .= '<p class="error" role="alert">Ein geladenes Regelpaket hat einen Fehler. Es gilt weiter, was vorher galt. Bitte melden Sie es dem Hersteller von Praxisherz. Was genau nicht stimmt, steht unten.</p>';
        elseif (preg_grep('/^bestand: /', array_keys($fehler))) $o .= '<p class="error" role="alert">Ein Regelpaket aus Ihrer früheren Version passt nicht mehr und wird nicht benutzt. <a href="' . Pakete::HOLEN . '">Zusatzinhalte laden</a></p>';
        if ($fehler) $o .= '<details class="how"><summary>' . (count($fehler) === 1 ? 'Eine Datei wird nicht benutzt' : count($fehler) . ' Dateien werden nicht benutzt') . '</summary>' . implode('', array_map(static fn(string $n, array $m): string => '<p class="muted"><strong>' . self::h($n) . ':</strong> ' . self::h($m[0]) . '</p>', array_keys($fehler), $fehler)) . '</details>';
        $belege = '';
        foreach ($g->belege() as $n => $b) $belege .= '<p class="muted"><strong>' . self::h((string)$n) . ':</strong> ' . self::h($b) . '</p>';
        return $o . ($belege !== '' ? '<details class="how"><summary>Woher die Zuordnung kommt</summary>' . $belege . '</details>' : '');
    }

    /** Drei Bereiche: Zuschläge der KV (ohne deren Regeln nur „Angaben zur Praxis“), HZV-Pauschalen (nur mit HZV), Beträge */
    private static function zuschlaege(\PraxisherzModul $k, array $in): string {
        $v = Angaben::vertraege(); $a = Angaben::dauerhaft(); $zeiten = Angaben::randzeiten((array)$k->verbindung('zeiten')); $wer = Angaben::wer($v);
        $form = static function (string $ort) use ($v, $a, $zeiten, $wer): string {
            $o = ''; $g = '';
            foreach (Angaben::felder($v, $ort) as $n => $f) {
                [$gruppe, $art, $name, $hilfe, , $x] = $f;
                if ($gruppe !== $g) { $o .= ($g === '' ? '' : '</div>') . '<h3>' . (['Personal' => 'Gemeldetes Personal', 'Gemeldet' => 'Weitere Meldungen'][$gruppe] ?? $gruppe) . '</h3><div class="form-zwei">'; $g = $gruppe; }
                if (Angaben::zentral((string)$n)) { $o .= QualifikationAnsicht::verweis((string)$n, $name, $a, $wer[$n] ?? []); continue; }
                $o .= self::feld($n, $art, $name, $hilfe, $x, $a[$n] ?? null, $n === 'randzeiten' && $zeiten && !isset($a[$n]) ? 'In Ihren Öffnungszeiten steht: ' . implode(', ', $zeiten) . '. Ist das der KV gemeldet, wählen Sie „ja“.' : '', FragenAnsicht::jeVertrag($n, $f, $wer[$n] ?? [], $a));
            }
            return self::form('angaben-' . $ort, [], $o . '</div><p><button class="primary">Speichern</button></p>');
        };
        $land = Regelwerk::ab('kv') ? Einst::landName() : null; $namen = array_map(static fn(string $x): string => (new Gruppen())->vertrag($x), $v);
        $q = Quartal::gueltig($in['q'] ?? null) ? $in['q'] : (Regelstand::kv(Quartal::laufend()) === null ? (string)(Regelwerk::ab('kv')[0] ?? Quartal::laufend()) : Quartal::laufend());
        [$kv, $hzv] = [Regelstand::kv($q), Regelstand::hzv($q)];
        $o = self::bereich($land !== null ? '<details class="fold" id="zuschlaege" data-symbol="euro"><summary><h2>Zuschläge der KV</h2>' : '<details class="fold" id="zuschlaege" data-symbol="arztpraxis"><summary><h2>Angaben zur Praxis</h2>', $land !== null ? 'KV ' . $land : '', ($land === null ? '' : '<p class="muted">Was nicht in der Statistik steht, aber für die Zuschläge zählt. Alles, was noch offen ist, steht auf einer Seite: <a href="' . self::a('/zuschlaege?ansicht=fragen') . '">Offene Fragen</a>. Zahlen, die sich jedes Quartal ändern, stehen unter <a href="' . self::a('/zuschlaege?ansicht=zahlen') . '">Zuschläge, Zahlen zum Quartal</a>.</p>') . $form('kv'));
        if ($v) $o .= self::bereich('<details class="fold" id="hzvpauschalen" data-symbol="rechnung"><summary><h2>HZV-Pauschalen</h2>', implode(', ', $namen), '<p class="muted">Gefragt wird nur, was für Ihre Verträge zählt. Gemeldetes Personal zählt ab dem Quartal danach.</p>' . $form('hzv'));
        return $o . self::bereich('<details class="fold" id="betraege" data-symbol="tabelle"><summary><h2>Beträge und Regelstand</h2>', $kv !== null || $hzv !== null ? 'geprüft am ' . Quartal::tag(($kv ?? $hzv)->daten['geprueft_am']) : 'keine Regeln', self::betraege($kv, $hzv, $v, $q));
    }
    private static function feld(string $n, string $art, string $name, string $hilfe, mixed $x, mixed $wert, string $dazu, string $je = ''): string {
        $id = 'f-' . $n; $h = $hilfe !== '' ? \PraxisherzModul::hilfe($hilfe) : '';
        if ($art === 'ja' && $x === true) return '<div class="aw-feld"><label class="check"><input type="checkbox" id="' . $id . '" name="a[' . $n . ']" value="1"' . ($wert ?? $x ? ' checked' : '') . '> ' . self::h($name) . '</label>' . $h . '</div>';
        if ($art === 'ja') [$x, $wert] = [['1' => 'ja', '0' => 'nein'], is_bool($wert) ? (string)(int)$wert : null];
        $w = $wert === null ? '' : (is_float($wert) || is_int($wert) ? self::betrag((float)$wert, 0) : (string)$wert);
        if ($art === 'quartal') { $x = array_combine(Quartal::wahl(), array_map(Quartal::name(...), Quartal::wahl())); if ($w !== '' && !isset($x[$w])) $x[$w] = Quartal::name($w); }
        $o = '<div class="aw-feld"><label for="' . $id . '">' . self::h($name) . '</label>' . $h;
        if ($art === 'komma') $o .= '<input id="' . $id . '" name="a[' . $n . ']" inputmode="decimal" maxlength="10" autocomplete="off" value="' . self::h($w) . '">';
        else { $o .= '<select id="' . $id . '" name="a[' . $n . ']"><option value="">' . ($art === 'quartal' ? 'schon länger' : 'nicht angegeben') . '</option>'; foreach ($x as $k => $t) $o .= '<option value="' . $k . '"' . ((string)$k === $w ? ' selected' : '') . '>' . self::h($t) . '</option>'; $o .= '</select>'; }
        return $o . ($dazu !== '' ? '<p class="muted">' . self::h($dazu) . '</p>' : '') . $je . '</div>';
    }
    /** „5,00“, „0,127404“; mindestens $n Nachkommastellen */
    private static function betrag(float $w, int $n = 2): string { [$g, $k] = explode(',', number_format($w, 6, ',', '')); $k = str_pad(rtrim($k, '0'), $n, '0'); return $g . ($k === '' ? '' : ',' . $k); }

    private static function betraege(?Regelstand $kv, ?Regelstand $hzv, array $vertraege, string $q): string {
        $ab = array_values(array_unique([...Regelwerk::ab('kv'), ...Regelwerk::ab('hzv')])); sort($ab);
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
                . self::form('betraege', ['teil' => $teil, 'q' => max($q, $d['von'])], $innen . '<p><button class="primary">Speichern</button></p>', 'aw-betraege') . self::form('betrag-zurueck', ['teil' => $teil, 'q' => max($q, $d['von'])], '', '', ' id="aw-zurueck-' . $teil . '" hidden');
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
        $o .= $aerzte || $nutzer ? self::form('personen', [], \PraxisherzModul::quellen('hand') . '<p class="muted">Freiwillig: So heißen die Kürzel aus T2med in der Auswertung.</p>' . implode('', array_map($zeile, $aerzte)) . ($nutzer ? '<h3>Benutzer</h3>' . implode('', array_map($zeile, $nutzer)) : '') . '<p><button class="primary">Speichern</button></p>')
            : '<p class="muted">Sobald eine Statistik eingelesen ist, stehen hier die Kürzel der Ärzte und lassen sich Personen zuordnen.</p>';
        $an = Einst::jeBenutzer();
        return $o . '<h3>Zahlen je Benutzer</h3><p>Die Datei enthält auch, wie oft jede Person eine Ziffer eingetragen hat, also auch MFA. Das ist eine Leistungskontrolle von Beschäftigten. Deshalb liest Praxisherz diese Zahlen ab Werk nicht ein. Klären Sie das vor dem Einschalten im Team und mit Ihrem Datenschutz.</p>'
            . self::form('je-benutzer', ['an' => $an ? '0' : '1'], '<button class="secondary" ' . ($an ? 'data-frage="Ausschalten und Zahlen löschen?">Ausschalten und Zahlen je Benutzer löschen' : 'data-frage="Zahlen je Benutzer einlesen?">Zahlen je Benutzer einschalten') . '</button>') . '<p class="muted">Gilt für Dateien, die Sie danach einlesen; frühere dafür noch einmal einlesen. Beträge je Person gibt es nie.</p>';
    }
}
