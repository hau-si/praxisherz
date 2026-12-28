<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Blutabnahme: Vorschlag und Schalter in den Einstellungen, Wunsch nach Zusatzwerten am Termin (Klassen Blutabnahme und Laborwunsch). '' = dort steht nichts. */
final class LaborAnsicht extends Ansicht {
    /** Kasten unter der Liste der Terminarten, solange es keine zur Blutabnahme gibt */
    public static function vorschlag(): string {
        if (!Blutabnahme::fehlt()) return '';
        $b = Blutabnahme::bogen();
        return '<div class="kal-vorschlag" id="blutabnahme">' . self::ico('tropfen') . '<div><strong>Blutabnahme anlegen</strong><p>Fertiger Vorschlag: ' . Blutabnahme::DAUER . ' Minuten, ausgeschaltet, die SMS sagt „' . self::h(Blutabnahme::HINWEIS) . '“ '
            . ($b ? 'Dazu gehört „' . self::h($b['titel']) . '“ mit Ihren Zusatzwerten.' : 'Für Zusatzwerte zuerst den Fragebogen „Blutabnahme“ im Modul Fragebogen einschalten.') . '</p></div>' . self::form('blutabnahme', [], '<button aria-label="Blutabnahme anlegen">Anlegen</button>', 'inline') . '</div>';
    }

    /** Schalter „noch etwas ergänzen“ unter „Erinnerung und SMS“, sobald es eine Terminart zur Blutabnahme gibt */
    public static function einstellung(): string {
        if (Blutabnahme::fehlt()) return '';
        $b = Blutabnahme::bogen();
        return self::schalter('labor_erinnern', Blutabnahme::an(), 'Vor der Blutabnahme fragen, ob etwas fehlt', 'Zwei Praxistage vorher kommt der Fragebogen noch einmal per SMS, neutral und nur an Patienten, die Erinnerungen zugestimmt haben. Die neue Antwort ersetzt den Wunsch, solange nichts unterschrieben ist.',
            Blutabnahme::an() && !$b ? '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>Zurzeit geht nichts hinaus: Der Fragebogen „Blutabnahme“ ist im Modul Fragebogen nicht eingeschaltet.</div></div>' : '');
    }

    private static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }

    /** Unter dem Termin: Grund und Wunsch. Ein Wunsch ist kein Vertrag; das steht dabei. @param array<string,mixed> $t Termine::eins() */
    public static function zeile(array $t): string {
        $w = Laborwunsch::am(\kal_modul(), $t['id']);
        $namen = $w ? Laborauftrag::namen($w) : [];
        if (!$w || (!$namen && $w['anlass']['name'] === '' && $w['frei'] === '')) return '';
        $ungeklaert = Laborauftrag::ungeklaert($w) !== ''; $keine = Laborauftrag::keine($w);
        $p = implode(', ', array_map(static fn(array $p): string => self::h($p['name']) . ($p['labor'] ? ' <span class="tag warn">Labor</span>' : ''), $namen));
        $teile = array_filter([$w['anlass']['name'] !== '' ? '<strong>' . self::h($w['anlass']['name']) . '</strong>' : '', $p !== '' ? 'Wunsch: ' . $p : ($w['frei'] !== '' ? '' : ($keine === 'Nein, danke' ? 'möchte keine Zusatzwerte' : 'keine Zusatzwerte')), $w['frei'] !== '' ? 'anderer Wert: ' . self::h($w['frei']) . ($ungeklaert ? ' (noch klären)' : '') : '']);
        return '<small class="kal-labor" data-kal-p>' . self::ico('tropfen') . '<span>' . implode(' · ', $teile) . ($p !== '' && $w['vertrag'] === '' && !$w['ohne'] ? ' <span class="muted">(noch nicht unterschrieben)</span>' : '') . '</span></small>';
    }

    /** Rückfrage vor „Blut abgenommen“; '' = keine nötig */
    private static function frage(array $t, array $l): string {
        return match (true) { $l['zusatz'] && !$l['vertrag'] => 'Ohne Zusatzwerte abnehmen?', Laborauftrag::ungeklaert($l['w']) !== '' => 'Wunsch des Patienten geklärt?', $l['nachtragen'] => 'Am ' . Zeit::kurz($t['tag']) . ' abgenommen?', default => '' };
    }
    /** „Vertrag ans Pad“ gibt es am Termintag, danach nur noch, wenn das Blut schon vermerkt ist */
    private static function vertragOffen(array $l): bool { return $l['kasse'] !== '' && $l['zusatz'] && !$l['vertrag'] && !$l['ohne'] && ($l['heute'] || $l['abgenommen']); }

    // ---- Schritte am Termintag ----------------------------------------------------------------------------------------

    /** Unter dem Termin: Stand und der nächste Schritt; an anderen Tagen nur „Werte ändern“ und die Laborliste. @param array<string,mixed> $t Termine::eins() */
    public static function schritte(array $t, string $seite = ''): string {
        $l = Laborauftrag::lage(\kal_modul(), $t);
        if (!$l || !$l['gilt']) return '';
        $o = implode('', array_map(static fn(array $m): string => '<span class="tag ' . ($m[1] === '' ? 'opt' : $m[1]) . '">' . self::h($m[0]) . '</span>', array_slice(Laborauftrag::marken($l), $seite === 'laborliste' && $l['zusatz'] && !$l['ohne'] ? 1 : 0)));      // auf der Laborliste hat die Unterschrift ihre eigene Spalte
        $kasse = static fn(string $text, string $symbol, bool $haupt): string => '<a class="button ' . ($haupt ? 'primary' : 'secondary') . ' small mit-icon" href="' . self::h($l['kasse']) . '">' . self::ico($symbol) . $text . '</a>';
        $feld = ['id' => $t['id'], 'von_tag' => $t['tag']] + ($seite !== '' ? ['seite' => $seite] : []);
        if (self::vertragOffen($l)) $o .= $kasse('Vertrag ans Pad', 'unterschrift', $l['naechster'] === 'vertrag');
        if (($l['heute'] || $l['nachtragen']) && !$l['abgenommen']) {
            $ohne = $l['zusatz'] && !$l['vertrag']; $frage = self::frage($t, $l);
            $o .= self::form('labor-blut', $feld + ($ohne ? ['ohne' => 1] : []), '<button class="' . ($l['naechster'] === 'blut' ? 'primary' : 'secondary') . ' small mit-icon"' . ($frage !== '' ? ' data-frage="' . self::h($frage) . '"' : '') . '>' . self::ico('tropfen') . ($l['nachtragen'] ? 'Blut abgenommen nachtragen' : 'Blut abgenommen') . '</button>', 'inline');
        }
        if ($l['kasse'] !== '' && $l['naechster'] === 'zahlung') $o .= $kasse('Rechnung und Zahlung', 'karte', true);
        if ($l['ohne'] && !$l['gesperrt']) $o .= self::form('labor-doch', $feld, '<button class="secondary small" data-frage="Bestimmt das Labor sie doch?">Doch angefordert</button>', 'inline');
        if ($l['abgenommen'] && !$l['gesperrt']) $o .= self::form('labor-blut-zurueck', $feld, '<button class="ib" title="Blut doch nicht abgenommen" aria-label="Blut doch nicht abgenommen">' . self::ico('rueckgaengig') . '</button>', 'inline');
        $werte = self::a('/labor?id=' . $t['id'] . ($seite !== '' ? '&seite=' . $seite : ''));
        if (!$l['gesperrt'] && Laborauftrag::liste()) $o .= Laborauftrag::keine($l['w']) === 'noch nicht gefragt' && !$l['abgenommen'] && !$l['nachtragen'] && $seite === '' ? '<a class="button secondary small" href="' . $werte . '">Werte wählen</a>' : '<a class="ib" href="' . $werte . '" title="Werte ändern" aria-label="Werte ändern">' . self::ico('bearbeiten') . '</a>';
        elseif ($l['gesperrt'] && $l['kasse'] !== '') $o .= '<a class="ib" href="' . self::h($l['kasse']) . '" title="In der Kasse öffnen" aria-label="In der Kasse öffnen">' . self::ico('karte') . '</a>';
        if ($seite === '') $o .= '<a class="ib" href="' . self::a('/laborliste?tag=' . $t['tag']) . '" title="Laborliste für diesen Tag" aria-label="Laborliste für diesen Tag">' . self::ico('liste') . '</a>';
        return '<div class="kal-lab">' . $o . '</div>';
    }

    /** Merkmal in der Übersicht des Patienten: der Termin von heute, sonst der nächste, sonst einer, bei dem noch etwas offen ist. Nie Grund oder Namen der Werte. @param list<array> $termine Termine::fuerPatient() @return list<array> */
    public static function merkmal(\PraxisherzModul $k, string $base, array $termine): array {
        $da = null; $rang = 9;
        foreach ($termine as $t) {
            if (!($l = Laborauftrag::lage($k, $t))) continue;
            $offen = $l['naechster'] === 'zahlung' || ($l['nachtragen'] && $l['zusatz']) || (!$l['gilt'] && Laborauftrag::marken($l));
            $r = !$l['gilt'] ? ($offen ? 1 : 9) : ($t['tag'] === Zeit::heute() ? 0 : ($t['tag'] > Zeit::heute() ? 3 : ($offen ? 2 : 9)));
            if ($r < $rang) [$da, $rang] = [[$t, $l], $r];
        }
        if (!$da || !defined('PraxisherzKarte::MAX_MERKMALE')) return [];
        [$t, $l] = $da;
        $id = (string)$t['id']; $knoepfe = [];
        if ($l['gilt']) {
            if (self::vertragOffen($l)) $knoepfe[] = ['text' => 'Vertrag ans Pad', 'symbol' => 'unterschrift', 'link' => $l['kasse'], 'haupt' => $l['naechster'] === 'vertrag'];
            $ohne = $l['zusatz'] && !$l['vertrag'];
            if (($l['heute'] || $l['nachtragen']) && !$l['abgenommen']) $knoepfe[] = ['text' => $l['nachtragen'] ? 'Blut abgenommen nachtragen' : 'Blut abgenommen', 'symbol' => 'tropfen', 'aktion' => 'labor-blut', 'kennung' => $id . ($ohne ? '-ohne' : ''), 'frage' => self::frage($t, $l), 'haupt' => $l['naechster'] === 'blut'];
            if ($l['kasse'] !== '' && $l['naechster'] === 'zahlung') $knoepfe[] = ['text' => 'Rechnung und Zahlung', 'symbol' => 'karte', 'link' => $l['kasse'], 'haupt' => true];
            if ($l['ohne'] && !$l['gesperrt']) $knoepfe[] = ['text' => 'Doch angefordert', 'aktion' => 'labor-doch', 'kennung' => $id, 'frage' => 'Bestimmt das Labor sie doch?'];
            if ($l['abgenommen'] && !$l['gesperrt']) $knoepfe[] = ['text' => 'Doch nicht abgenommen', 'symbol' => 'rueckgaengig', 'aktion' => 'labor-blut-zurueck', 'kennung' => $id];
            if (!$l['gesperrt'] && Laborauftrag::liste()) $knoepfe[] = ['text' => 'Werte ändern', 'symbol' => 'bearbeiten', 'link' => $base . '/labor?id=' . $id];
        } elseif ($l['kasse'] !== '') $knoepfe[] = ['text' => 'In der Kasse öffnen', 'symbol' => 'karte', 'link' => $l['kasse']];
        return [\PraxisherzKarte::merkmal((string)$t['art_name'], ['symbol' => 'tropfen', 'text' => ($t['tag'] === Zeit::heute() ? 'heute' : Zeit::kurz($t['tag'])) . ', ' . $t['uhr'] . ' Uhr' . ($l['gilt'] ? '' : ', ' . Termine::STAENDE[$t['stand']]),
            'dazu' => $l['zusatz'] ? self::n($l['zusatz'], 'Zusatzwert', 'Zusatzwerte') . ($l['vertrag'] ? '' : ($l['ohne'] ? ' gewünscht, nicht angefordert' : ' gewünscht, noch nicht unterschrieben')) : (Laborauftrag::ungeklaert($l['w']) !== '' ? 'Wunsch des Patienten noch klären' : ($l['abgenommen'] ? 'Keine Zusatzwerte' : ['noch nicht gefragt' => 'Zusatzwerte: noch nicht gefragt', 'Nein, danke' => 'Möchte keine Zusatzwerte'][Laborauftrag::keine($l['w'])] ?? 'Keine Zusatzwerte')), 'marken' => Laborauftrag::marken($l), 'knoepfe' => $knoepfe])];
    }

    // ---- „Werte ändern“ -----------------------------------------------------------------------------------------------

    /** Grund, Versicherung, Pakete und einzelne Werte an einem Termin. Beträge zählt erst die Kasse zusammen: Doppelte Werte zählen dort nur einmal. */
    public static function werte(\PraxisherzModul $k, array $t, string $seite = ''): string {
        $l = Laborauftrag::lage($k, $t); $liste = Laborauftrag::liste();
        $zurueck = $seite === 'laborliste' ? '/laborliste?tag=' . $t['tag'] . '#l' . $t['id'] : '/?tag=' . $t['tag'] . '&id=' . $t['id'];
        $kopf = '<section class="card kal-lw"><div class="zeitkopf"><h2>' . self::h(self::kurzname($t)) . '</h2><p class="muted">' . self::h($t['art_name'] . ', ' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr') . '</p></div>';
        $fuss = '<a class="button secondary" href="' . self::a($zurueck) . '">Zurück</a>';
        if (!$l || !$liste) return $kopf . \PraxisherzModul::leer('tropfen', !$l ? 'Dieser Termin ist keine Blutabnahme.' : 'Zusatzwerte brauchen das Modul Kasse. Dort stehen die Pakete.') . $fuss . '</section>';
        if ($l['gesperrt']) return $kopf . \PraxisherzModul::leer('karte', $l['zahlung'] === 'laeuft' ? 'Die Kartenzahlung läuft gerade. Bitte kurz warten.' : 'Schon bezahlt oder berechnet. Zum Ändern bitte zuerst in der Kasse stornieren.') . $fuss . '</section>';
        $w = $l['w'] ?? Laborwunsch::LEER + Laborauftrag::team(null) + ['fassung' => 0];
        $g = Laborauftrag::geschlecht($t['patient']);
        $anl = '<option value="">nicht angegeben</option>';
        foreach ($liste['anlaesse'] + ($w['anlass']['id'] !== '' ? [$w['anlass']['id'] => $w['anlass']] : []) as $a) $anl .= '<option value="' . self::h($a['id']) . '"' . ($a['id'] === $w['anlass']['id'] ? ' selected' : '') . '>' . self::h($a['name']) . '</option>';
        $vers = '';
        foreach ($liste['versicherungen'] as $id => $name) $vers .= self::chip('radio', 'versicherung', $id, self::h($name), $w['versicherung'] === $id);
        // Zuerst, was zum Grund gehört; Pakete, die nicht passen, fehlen ganz. Was schon gewählt war und nicht mehr geht, steht als Hinweis da.
        $vorn = array_flip($liste['anlaesse'][$w['anlass']['id']]['pakete'] ?? []); $da = array_column($w['pakete'], null, 'id'); $gruppen = ['praxis' => ['', ''], 'labor' => ['', '']]; $weg = []; $reden = false;
        foreach ($da as $id => $p) if (!isset($liste['pakete'][$id])) $weg[] = '„' . $p['name'] . '“ gibt es nicht mehr.';
        foreach ($liste['pakete'] as $id => $p) {
            if (($warum = Laborauftrag::passtNicht($p, $t['patient'], $g, $t['tag'])) !== '') { if (isset($da[$id])) $weg[] = '„' . $p['name'] . '“ geht nicht: ' . $warum . '.'; continue; }
            $reden = $reden || $p['gespraech'];
            $gelesen = isset($da[$id]) && !in_array($id, $w['eigene'], true) && $da[$id]['preis_cents'] !== $p['preis_cents'] ? ', gelesen: ' . self::euro($da[$id]['preis_cents']) : '';
            $gruppen[$p['rechnung']][isset($vorn[$id]) || isset($da[$id]) ? 0 : 1] .= '<label class="kal-lp"><input type="checkbox" name="pakete[]" value="' . self::h($id) . '"' . (isset($da[$id]) ? ' checked' : '') . '><span>' . self::h($p['name']) . ($p['gespraech'] ? '<small>nur nach Gespräch mit dem Arzt</small>' : '') . '</span><small>' . self::euro($p['preis_cents']) . $gelesen . '</small></label>';
        }
        $paket = static fn(string $art): string => ($gruppen[$art][0] . $gruppen[$art][1] === '' ? '<p class="muted">Keine Pakete.</p>' : '<div class="kal-lps">' . $gruppen[$art][0] . '</div>') . ($gruppen[$art][0] !== '' && $gruppen[$art][1] !== '' ? '<details class="kal-lw-mehr"><summary>Weitere Pakete</summary><div class="kal-lps">' . $gruppen[$art][1] . '</div></details>' : ($gruppen[$art][0] === '' ? '<div class="kal-lps">' . $gruppen[$art][1] . '</div>' : ''));
        $suche = '';
        foreach ($liste['werte'] as $x) $suche .= '<option value="' . self::h(Laborauftrag::beschriftung($x)) . '">' . ($x['preis_cents'] !== null ? self::euro($x['preis_cents']) : '') . '</option>';
        $einzel = '';
        foreach ([...array_map(static fn(string $z): string => isset($liste['werte']['z' . $z]) ? Laborauftrag::beschriftung($liste['werte']['z' . $z]) : $z, $w['werte']), '', ''] as $i => $x) $einzel .= '<input name="werte[]" list="kal-lw-werte" maxlength="80" autocomplete="off" value="' . self::h($x) . '" aria-label="Einzelner Wert ' . ($i + 1) . '" placeholder="Wert suchen">';
        $frei = '';
        foreach ([...$w['laborwerte'], ['name' => '', 'preis_cents' => null], ['name' => '', 'preis_cents' => null]] as $i => $x) $frei .= '<div class="kal-lw-frei"><input name="laborname[]" maxlength="80" autocomplete="off" value="' . self::h($x['name']) . '" aria-label="Weiterer Wert ' . ($i + 1) . '" placeholder="Name des Wertes"><input name="laborpreis[]" maxlength="10" inputmode="decimal" autocomplete="off" value="'
            . ($x['preis_cents'] === null ? '' : number_format($x['preis_cents'] / 100, 2, ',', '')) . '" aria-label="Preis zu Wert ' . ($i + 1) . ', freiwillig" placeholder="Preis"></div>';
        $hin = [...$weg, ...($w['frei'] !== '' ? ['Der Patient hat dazu geschrieben: „' . $w['frei'] . '“' . (Laborauftrag::ungeklaert($w + ['quelle' => '']) !== '' ? '. Mit „Speichern“ gilt das als geklärt.' : '')] : []), ...($l['vertrag'] ? ['Schon unterschrieben. Ändern Sie etwas, braucht es eine neue Unterschrift.'] : []), ...($g === '' ? ['Im Patientenverzeichnis fehlt das Geschlecht. PSA steht deshalb nicht zur Wahl.'] : [])];
        return $kopf . implode('', array_map(static fn(string $x): string => '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($x) . '</div></div>', $hin))
            . self::form('labor-speichern', ['id' => $t['id'], 'fassung' => $w['fassung'], 'von_tag' => $t['tag']] + ($seite !== '' ? ['seite' => $seite] : []), '<div class="kal-lw-oben"><label>Grund<select name="anlass">' . $anl . '</select></label><div role="group" aria-label="Versicherung"><span class="kal-lw-name">Versicherung</span><div class="vg-chips">' . $vers . '</div><small class="muted">Für Zusatzwerte nötig</small></div></div>'
                . '<div class="kal-lw-zwei"><section class="praxis"><h3>Rechnung von der Praxis</h3>' . $paket('praxis') . '<h4>Einzelne Werte</h4><div class="kal-lw-einzel">' . $einzel . '</div></section>'
                . '<section class="labor"><h3>Rechnung vom Labor</h3>' . $paket('labor') . '<h4>Andere Werte</h4>' . $frei . '<small class="muted">Preis freiwillig. Er steht als Richtwert im Vertrag.</small></section></div><datalist id="kal-lw-werte">' . $suche . '</datalist>'
                . ($reden ? '<label class="check"><input type="checkbox" name="gespraech" value="1"' . ($w['gespraech'] ? ' checked' : '') . '> Gespräch mit dem Arzt geführt</label>' : ($w['gespraech'] ? '<input type="hidden" name="gespraech" value="1">' : ''))
                . '<p class="muted">Ein Wunsch, noch kein Vertrag. Den genauen Betrag nennt die Kasse; doppelte Werte zählen nur einmal.</p><div class="kal-lw-fuss"><button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button>' . $fuss . '</div>', 'kal-lw-form') . '</section>';
    }
    private static function kurzname(array $t): string { return $t['name'] !== '' ? $t['name'] : 'Patient'; }
}
