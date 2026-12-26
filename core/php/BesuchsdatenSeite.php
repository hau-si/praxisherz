<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Felder der Stammdaten für Hausbesuche im Verzeichnis (Patient, Heim, Wohnbereich) und am Benutzer. Nur Ausgabe; Regeln und Speichern in Besuchsdaten.
 * Aufgeklappt wird nur per CSS (:has), was zur Wahl gehört. $daten = null, solange es noch keine Datei gibt; $besuch = Recht auf Patienten und Hausbesuche: Nur dann
 * gibt es den Bereich „Für Hausbesuche“ mit den Gesundheitsangaben überhaupt.
 */
final class BesuchsdatenSeite {
    public function __construct(private ?Besuchsdaten $daten, private bool $besuch, private string $csrf) {}

    private function angaben(?array $e): array { return $e && $this->daten ? $this->daten->patient((int)$e['rid']) : Besuchsdaten::leer(); }

    private static function datum(string $name, string $label, string $wert, string $extra = ''): string { return V::input($name, $label, 'date', $wert, $extra); }

    private static function haken(string $name, string $label, bool $an, string $hilfe = ''): string {
        return '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . ($an ? ' checked' : '') . '> ' . V::h($label) . ($hilfe !== '' ? ' ' . V::hilfe($hilfe) : '') . '</label>';
    }

    /** Knopfreihe wie im übrigen Verzeichnis. */
    private static function seg(string $titel, string $name, array $werte, string $an, string $hilfe = ''): string {
        $o = '<div><span class="vz-wt">' . V::h($titel) . ($hilfe !== '' ? ' ' . V::hilfe($hilfe) : '') . '</span><div class="vz-seg" role="radiogroup" aria-label="' . V::h($titel) . '">';
        foreach ($werte as $w => $text) $o .= '<label><input type="radio" name="' . $name . '" value="' . V::h((string)$w) . '"' . ((string)$w === $an ? ' checked' : '') . '><span>' . V::h($text) . '</span></label>';
        return $o . '</div></div>';
    }

    private static function stockFeld(string $name, string $wert, string $platzhalter): string {
        return '<label>Stockwerk<input type="text" name="' . $name . '" maxlength="' . Besuchsdaten::KURZ_MAX . '" value="' . V::h($wert) . '" autocomplete="off" list="vz-stockwerke" placeholder="' . V::h($platzhalter) . '"></label>';
    }

    public static function stockListe(): string { return '<datalist id="vz-stockwerke">' . implode('', array_map(static fn(string $s): string => '<option value="' . $s . '">', Besuchsdaten::STOCKWERKE)) . '</datalist>'; }

    // ---- Patient --------------------------------------------------------------------------------------------------------------

    /** Versteckte Felder: Stand beim Laden, damit an zwei Plätzen nichts verloren geht. */
    public function vorher(?array $e): string {
        $o = '';
        foreach (Besuchsdaten::vorher($this->angaben($e), $e, $this->besuch) as $k => $w) $o .= '<input type="hidden" name="ang_vorher[' . $k . ']" value="' . V::h($w) . '">';
        return $o;
    }

    /** HZV-Verträge der Praxis (Codes aus Besuchsdaten::HZV, aus der letzten Lieferung der Datensicherung); leer = nicht bekannt, dann stehen alle gleichberechtigt da. @var list<string> */
    public array $vertraege = [];

    /** Teilnahme aus der Datensicherung unter „Versicherung“: Vertretung, zuletzt bestätigt. */
    public function teilnahme(?array $e): string {
        $t = $e ? Besuchsdaten::teilnahmeText($this->angaben($e), (string)$e['versicherung']) : null;
        return $t ? '<small class="vz-her"><span class="tag ' . $t[0] . '">' . V::h($t[1]) . '</span> aus der T2med-Sicherung</small>' : '';
    }

    /** Unter „Versicherung“, sichtbar nur bei HZV. */
    public function hzv(?array $e): string {
        $a = $this->angaben($e);
        $o = '<div class="zf-klapp zf-hzv"><label>HZV-Vertrag<select name="ang[hzv]">';
        $opt = static fn(string $k): string => '<option value="' . $k . '"' . ($k === $a['hzv'] ? ' selected' : '') . '>' . V::h(Besuchsdaten::HZV[$k]) . '</option>';
        $unsere = array_values(array_filter(array_keys(Besuchsdaten::HZV), fn(string $k): bool => $k === '' || !$this->vertraege || in_array($k, $this->vertraege, true)));
        $o .= implode('', array_map($opt, $unsere));
        if ($rest = array_diff(array_keys(Besuchsdaten::HZV), $unsere)) $o .= '<optgroup label="Kein Vertrag unserer Praxis">' . implode('', array_map($opt, $rest)) . '</optgroup>';
        return $o . '</select></label>' . self::haken('ang[betreuarzt]', 'Wir sind Betreuarzt', $a['betreuarzt'] === 1) . '</div>';
    }

    /** „Wohnt“: Wohnform als Chips. */
    public function wohnform(?array $e): string {
        $an = Besuchsdaten::wohnform($this->angaben($e), $e);
        $o = '<div class="zf-feld"><span class="vz-wt">Wohnt</span><div class="vg-chips zf-chips" role="radiogroup" aria-label="Wohnt">';
        foreach (Besuchsdaten::WOHNFORM as $k => $text) $o .= '<label class="vg-chip"><input type="radio" name="wohnform" value="' . $k . '"' . ($k === $an ? ' checked' : '') . '><span>' . V::h($text) . '</span></label>';
        return $o . '</div></div>';
    }

    /** Zur eigenen Anschrift: Stockwerk, Tür, Klingel, Hinweis zum Weg. */
    public function daheim(?array $e): string {
        $a = $this->angaben($e);
        $f = static fn(string $k, string $label, int $max, string $ph): string => '<label>' . $label . '<input type="text" name="ang[' . $k . ']" maxlength="' . $max . '" value="' . V::h($a[$k]) . '" autocomplete="off" placeholder="' . $ph . '"></label>';
        return '<div class="zf-ort">' . self::stockFeld('ang[stock]', $a['stock'], 'z. B. 2') . $f('tuer', 'Tür', Besuchsdaten::KURZ_MAX, 'z. B. links') . $f('klingel', 'Klingel', Besuchsdaten::KLINGEL_MAX, 'falls anderer Name')
            . $f('weg', 'Hinweis zum Weg', Besuchsdaten::WEG_MAX, 'z. B. Eingang im Hof') . '</div>';
    }

    /** Im Heim: eigenes Stockwerk; leer gilt das des Wohnbereichs. */
    public function heimStock(?array $e): string {
        $a = $this->angaben($e);
        $wohnt = $e ? Verzeichnis::heimVon($e) : null;
        $eigen = $a['h_rid'] === (int)($e['heim'] ?? 0) ? $a['h_stock'] : '';
        $vom = $wohnt && $eigen === '' && $this->daten ? $this->daten->platz($e, $wohnt)['stock'] : '';
        return self::stockFeld('ang[h_stock]', $eigen, $vom !== '' ? $vom . ' (Wohnbereich)' : 'z. B. 2');
    }

    /** Zugeklappt „Für Hausbesuche“: Gesundheitsangaben, nur mit beiden Rechten. */
    public function gesundheit(?array $e): string {
        if (!$this->besuch) return '';
        $a = $this->angaben($e);
        $heute = Zeiten::heute();
        return '<details class="fold zf-besuch"><summary>Für Hausbesuche <span class="muted small">bleibt in Praxisherz</span></summary><input type="hidden" name="ang[besuch_da]" value="1"><div class="zf-innen">'
            . self::seg('Pflegegrad', 'ang[pflegegrad]', Besuchsdaten::PFLEGEGRAD, (string)$a['pflegegrad'])
            . ($a['chronisch'] === 1 ? '<p class="muted small">Chronisch krank laut Akte in T2med.</p>' : '')
            . self::seg('Geriatrische Diagnose', 'ang[geri]', Besuchsdaten::GERI, $a['geri'], 'Syndrom: zum Beispiel Stürze, Immobilität, Inkontinenz. Demenz / Parkinson: F00–F02, G30, G20.1, G20.2; das zählt auch unter 70 Jahren.')
            . '<div>' . self::haken('ang[pall]', 'Palliativpatient', $a['palliativ'] !== '') . '<div class="zf-klapp zf-pall">' . self::datum('ang[palliativ]', 'Seit', $a['palliativ'] !== '' ? $a['palliativ'] : $heute, 'max="' . $heute . '"')
            . self::haken('ang[sapv]', 'Mit SAPV', $a['sapv'] === 1, 'Spezialisierte ambulante Palliativversorgung durch ein eigenes Team.')
            . self::haken('ang[anlage30]', 'Bedingungen der Anlage 30 erfüllt', $a['anlage30'] === 1, 'Besonders qualifizierte Palliativversorgung nach § 2 der Anlage 30 zum Bundesmantelvertrag.') . '</div></div>'
            . '<div class="zf-datum">' . self::datum('ang[assess]', 'Letztes geriatrisches Assessment', $a['assess'], 'max="' . $heute . '"') . '</div>'
            . ($a['zeit'] > 0 ? '<p class="muted small">Zuletzt geändert ' . date('d.m.Y', $a['zeit']) . ($a['wer'] !== '' ? ' von ' . V::h($a['wer']) : '') . '</p>' : '') . '</div></details>';
    }

    // ---- Heim und Wohnbereich -------------------------------------------------------------------------------------------------

    /** Karte am Eintrag eines Pflegeheims. */
    public function heim(array $e): string {
        $rid = (int)$e['rid'];
        $h = $this->daten ? $this->daten->heim($rid) : Besuchsdaten::heimLeer();
        $marke = ['gilt' => ['ok', 'Vertrag gilt'], 'ohne' => ['warn', 'Berechtigung der KVB fehlt'], 'kuenftig' => ['opt', 'Vertrag beginnt später'], 'vorbei' => ['err', 'Vertrag abgelaufen']][Besuchsdaten::vertrag($h, Zeiten::heute())] ?? null;
        return '<section class="card" id="heimdaten"><h2>' . V::icon('hausbesuch') . ' Für Hausbesuche' . ($marke ? ' <span class="tag ' . $marke[0] . '">' . $marke[1] . '</span>' : '') . '</h2>'
            . '<form method="post" action="' . PatientenSeite::PFAD . '" class="vz-form zf-heim">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="heim-daten"><input type="hidden" name="art" value="fest"><input type="hidden" name="rid" value="' . $rid . '">'
            . self::haken('koop', 'Kooperationsvertrag mit unserer Praxis', $h['koop'] === 1, 'Vertrag nach § 119b SGB V. Die Zuschläge gelten erst ab der Berechtigung der KVB.')
            . '<div class="zf-klapp zf-koop"><div class="zf-ort">' . self::datum('koop_ab', 'Gültig ab', $h['koop_ab']) . self::datum('koop_bis', 'Gültig bis (leer = unbefristet)', $h['koop_bis']) . self::datum('kvb', 'Berechtigung der KVB vom', $h['kvb']) . '</div>'
            . self::haken('koord', 'Wir koordinieren die Versorgung', $h['koord'] === 1) . '</div>'
            . self::haken('personal', 'Pflegepersonal im Haus', $h['personal'] === 1)
            . self::haken('stationen', 'Wohnbereiche sind eigene Stationen', $h['stationen'] === 1, 'Ein Stockwerk allein ist keine eigene Station.')
            . '<div class="zf-klapp zf-stat"><div class="zf-datum">' . self::datum('auskunft', 'Auskunft der KVB zu 01410 je Station vom', $h['auskunft']) . '</div><p class="muted small">Ohne Auskunft gilt jeder weitere Bewohner als Mitbesuch (01413).</p></div>'
            . '<button class="primary">Speichern</button></form></section>';
    }

    /** Stockwerk am Wohnbereich; ohne eigene Angabe zählt ein Stockwerk-Zeichen (EG, 1, 2 …). */
    public function bereich(?array $b): string {
        $s = $b && $this->daten ? ($this->daten->stockwerke([$b])[(int)$b['bid']] ?? '') : '';
        return '<div class="zf-datum">' . self::stockFeld('stock', $s, 'z. B. 2') . '</div>' . self::stockListe();
    }

    /** Bewohner in der Reihenfolge des Wegs, mit Stockwerk. */
    public function ordnen(int $heim, array $liste): array { return $this->daten ? $this->daten->ordnen($heim, $liste) : $liste; }

    // ---- Benutzer (nur Admin) -------------------------------------------------------------------------------------------------

    /** Angaben aus der Personalakte zum Lesen. */
    private const QUALI = ['naepa' => 'NäPa: Genehmigung der KVB vom', 'verah' => 'VERAH seit', 'tele' => 'VERAH: Telemedizin gemeldet am', 'geri' => 'Qualifikation Geriatrie gemeldet (HZV)', 'palli_zusatz' => 'Zusatzbezeichnung Palliativmedizin',
        'kurs40' => '40-Stunden-Kurs Palliativmedizin (HZV)', 'palli_kvb' => 'Genehmigung der KVB nach Anlage 30 vom'];

    /** @return list<string> */
    private static function texte(array $p): array {
        $o = [];
        foreach (self::QUALI as $k => $name) if ($p[$k] !== '' && $p[$k] !== false) $o[] = $name . (is_string($p[$k]) ? ' ' . Zeiten::lang($p[$k]) : '');
        return $o;
    }

    private const DATUM_FEHLT = '<p class="muted small zf-ohne"><span class="tag warn">Datum fehlt</span> Ohne Datum gilt die NäPa-Genehmigung der KVB nicht. Vorgeschlagen werden dann 38100 und 38105.</p>';

    /** Bereich „Bei Hausbesuchen“, solange das Modul Personal da ist: Qualifikationen nur lesen, mit Weg in die Akte. $gilt = Besuchsdaten::person(), $konto = Besuchsdaten::konto() */
    private static function ausAkte(array $gilt, array $konto, string $login, bool $darf, bool $alt, bool $kaputt): string {
        $o = '<h2 id="hausbesuch">Bei Hausbesuchen</h2><div class="zf-person">';
        // Die Rolle bleibt hier, solange sie nicht aus der Akte folgt: Auch wer keine Akte hat, macht Besuche
        $fest = $gilt['rolle'] !== '' && ($gilt['rolle'] !== $konto['rolle'] || $gilt['naepa'] . $gilt['verah'] !== '' || ($gilt['rolle'] === 'arzt' && self::texte($gilt)));
        $zwei = $gilt['naepa'] !== '' && $gilt['verah'] !== '';
        if ($zwei) $o .= '<input type="hidden" name="hb[da]" value="1">' . self::seg('Rolle', 'hb[rolle]', ['naepa' => Besuchsdaten::ROLLEN['naepa'], 'verah' => Besuchsdaten::ROLLEN['verah']], $gilt['rolle']);
        elseif ($fest) $o .= '<p>Rolle: <strong>' . V::h(Besuchsdaten::ROLLEN[$gilt['rolle']] ?? 'Keine') . '</strong> <span class="muted small">aus der Personalakte</span></p>';
        else $o .= '<input type="hidden" name="hb[da]" value="1">' . self::seg('Rolle', 'hb[rolle]', ['' => 'Keine'] + Besuchsdaten::ROLLEN, $gilt['rolle']);
        $da = self::texte($gilt);
        $o .= '<div class="zf-klapp zf-akte-quali"><strong>Qualifikationen aus der Personalakte</strong>';
        if ($alt) $o .= '<p><span class="tag err">Stand zu alt</span> Das Modul Personal hat die Angaben seit ' . Qualifikationen::FRIST_TAGE . ' Tagen nicht geprüft. Bis dahin gilt keine davon. Bitte unter Einrichtung → Module nachsehen, ob es läuft.</p>';
        elseif ($kaputt) $o .= '<p><span class="tag err">Nicht lesbar</span> Die Angaben aus dem Modul Personal kommen nicht richtig an. Bis dahin gilt keine davon. Bitte eine Personalakte öffnen und speichern. Hilft das nicht, Praxisherz und das Modul Personal aktualisieren.</p>';
        elseif ($da) $o .= '<ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $da)) . '</ul>';
        else $o .= '<p class="muted">Keine eingetragen.</p>';
        if (!$alt && !$kaputt && $gilt['rolle'] === 'naepa' && $gilt['naepa'] === '') $o .= self::DATUM_FEHLT;
        $rest = array_diff(self::texte($konto), $da);
        if ($rest && !$alt && !$kaputt) $o .= '<p><span class="tag warn">gilt nicht mehr</span> Hier am Konto stand früher: ' . V::h(implode(', ', $rest)) . '. Stimmt das noch, bitte in die Akte eintragen.</p>';
        return $o . ($darf ? '<p><a class="ziel" href="/personal/team?konto=' . rawurlencode($login) . '">In der Personalakte ändern</a></p>' : '<p class="muted small">Ändern: Personal → Team → Akte → Stammdaten → Qualifikationen.</p>') . '</div></div>';
    }

    /** Für Web::userEdit. @param bool $darf darf diese Person Akten öffnen (Recht „akte“ im Modul Personal)? */
    public static function benutzer(Database $db, int $uid, string $login, bool $darf): string {
        $akten = Qualifikationen::lesen();
        return $akten === null ? self::person(Besuchsdaten::konto($db, $uid)) : self::ausAkte(Besuchsdaten::person($db, $uid), Besuchsdaten::konto($db, $uid), $login, $darf, $akten['alt'], $akten['kaputt']);
    }

    /** Bereich „Bei Hausbesuchen“ im Formular des Benutzers, ohne das Modul Personal. */
    public static function person(array $p): string {
        $heute = 'max="' . Zeiten::heute() . '"';
        return '<h2 id="hausbesuch">Bei Hausbesuchen</h2><div class="zf-person"><input type="hidden" name="hb[da]" value="1">' . self::seg('Rolle', 'hb[rolle]', ['' => 'Keine'] + Besuchsdaten::ROLLEN, $p['rolle'])
            . '<div class="zf-klapp zf-arzt">' . self::haken('hb[palli_zusatz]', 'Zusatzbezeichnung Palliativmedizin', $p['palli_zusatz']) . self::haken('hb[kurs40]', '40-Stunden-Kurs Palliativmedizin (HZV)', $p['kurs40']) . self::haken('hb[geri]', 'Qualifikation Geriatrie gemeldet (HZV)', $p['geri'])
            . '<div class="zf-datum">' . self::datum('hb[palli_kvb]', 'Genehmigung der KVB nach Anlage 30 vom', $p['palli_kvb'], $heute) . '</div><p class="muted small">Für 37300 und 37302 braucht es diese Genehmigung. Die Zusatzbezeichnung allein genügt nicht.</p></div>'
            . '<div class="zf-klapp zf-team"><div class="zf-ort">' . self::datum('hb[naepa]', 'NäPa: Genehmigung der KVB vom', $p['naepa'], $heute) . self::datum('hb[verah]', 'VERAH: Nachweis vom', $p['verah'], $heute) . self::datum('hb[tele]', 'VERAH: Telemedizin gemeldet am', $p['tele'], $heute) . '</div>' . ($p['rolle'] === 'naepa' && $p['naepa'] === '' ? self::DATUM_FEHLT : '') . '</div></div>';
    }
}
