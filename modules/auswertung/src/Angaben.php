<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was die Praxis für „Dazu kommt voraussichtlich“ angibt. Dauerhafte Angaben stehen unter Einstellungen (Einst „angaben“), solche, die sich jedes Quartal ändern, beim Quartal (Einst „quartal:2026-4“).
 * Leer heißt „nicht angegeben“, Schalter sind ab Werk aus; nur der Videoabschlag ist an, damit nichts zu hoch gerechnet wird. Beträge: Rechnung „eigene“ (Einst „betraege“).
 */
final class Angaben {
    /**
     * Dauerhaft: Feld → [Gruppe, Art, Beschriftung, Hilfe, Verträge (nur dann fragen), Vorgabe/Auswahl]
     * Arten: ganz, komma (mit höchstem Wert), ja (Schalter), wahl
     */
    public const FELDER = [
        'aerzte' => ['Praxis', 'komma', 'Zahl der Ärzte', 'Nach Tätigkeitsumfang, eine halbe Stelle zählt 0,5. Leer bedeutet 1.', [], 50],
        'bag' => ['Praxis', 'ja', 'Fachgleiche Gemeinschaftspraxis (BAG) oder angestellter Arzt', 'Dann ist die Voraussetzung „Qualitätszirkel oder Zusammenarbeit“ erfüllt.', [], false],
        'randzeiten' => ['Praxis', 'wahl', 'Sprechstunde zu Randzeiten der KV gemeldet', "Mindestens alle 14 Tage 60 Minuten: mittwochs oder freitags nach 15 Uhr oder an einem Werktag nach 19 oder vor 8 Uhr.", [], ['ja' => 'ja', 'nein' => 'nein']],
        'einwilligung' => ['Praxis', 'ja', 'Digitaler Schriftverkehr mit der KVB (Einwilligung)', 'Dann sind die Verwaltungskosten niedriger. Ohne Haken gilt der höhere Satz.', [], false],
        'ti_fehlt' => ['Praxis', 'wahl', 'TI-Pauschale: fehlende Anwendungen', 'Notfalldaten, Medikationsplan, ePA, eAU, E-Rezept, eArztbrief. Fehlt eine, gibt es die Hälfte, ab zwei nichts.', [], ['0' => 'keine fehlt', '1' => 'eine fehlt', '2' => 'zwei oder mehr fehlen']],
        'napa' => ['Zuschläge', 'ja', 'NäPa von der KV genehmigt', 'Zuschlag 03060 und 03061 zu Versicherten- und Versorgungspauschale.', [], false],
        'labor_fallwert' => ['Zuschläge', 'komma', 'Laborfallwert in Euro', 'Steht im Honorarbescheid. Bis 1,42 € gibt es den vollen Laborbonus, ab 3,37 € keinen.', [], 100],
        'labor_bonus' => ['Zuschläge', 'komma', 'oder Laborbonus in Prozent', 'Geht dem Fallwert vor. 0 = kein Bonus.', [], 100],
        'labor_quote' => ['Zuschläge', 'komma', 'Auszahlungsquote des Laborbonus in Prozent', 'Leer bedeutet 100.', [], 100],
        'video_bekannt' => ['Zuschläge', 'ja', 'Zuschlag 01452 für Videofälle rechnen', 'Nur für bekannte Patienten. Gerechnet wird die Obergrenze: alle Fälle mit Kennnummer 88220.', [], false],
        'rsv' => ['Zuschläge', 'ja', 'Zuschlag 01942 zur RSV-Prophylaxe rechnen', 'Nur, wenn der Antikörper nicht über den Sprechstundenbedarf bezogen werden kann.', [], false],
        'zone' => ['Zuschläge', 'ja', 'Fehlende Wegepauschalen als kürzeste Zone rechnen', 'Trägt niemand eine Zone ein, ergänzt die KVB die 40220.', [], false],
        'videoabschlag' => ['Zuschläge', 'ja', 'Abschlag für Fälle nur mit Video rechnen', '20 % weniger auf die Versichertenpauschale. Ausschalten, wenn T2med das schon abzieht.', [], true],
        'verah_std' => ['Personal', 'wahl', 'VERAH: Wochenstunden', 'Gemeldet bei der HÄVG.', ['*'], ['1' => 'unter 19', '19' => '19 bis 27', '28' => '28 bis 35', '36' => 'ab 36']],
        'verah_seit' => ['Personal', 'quartal', 'VERAH gemeldet im', 'Zählt ab dem Quartal danach. Leer bedeutet: schon länger.', ['*'], null],
        'pcm_std' => ['Personal', 'wahl', 'PCM oder PA: Wochenstunden', 'Nicht dieselbe Person wie die VERAH.', ['AOK_BY_HZV', 'BKK_BY_HZV'], ['1' => 'unter 19', '19' => '19 bis 27', '28' => '28 bis 35', '36' => 'ab 36']],
        'pcm_seit' => ['Personal', 'quartal', 'PCM oder PA gemeldet im', 'Zählt ab dem Quartal danach. Leer bedeutet: schon länger.', ['AOK_BY_HZV', 'BKK_BY_HZV'], null],
        'psycho' => ['Gemeldet', 'ja', 'Psychosomatik gemeldet', 'Zählt ab dem Quartal nach der Meldung. BKK, TK, IKK und BAHN-BKK.', ['BKK_BY_HZV', 'TK_HZV', 'SI_IKK_HZV', 'BKK_BAHN_HZV'], false],
        'telemedizin' => ['Gemeldet', 'ja', 'AOK: telemedizinische Ausstattung gemeldet', 'Zählt ab dem Quartal nach der Meldung.', ['AOK_BY_HZV'], false],
        'arriba' => ['Gemeldet', 'ja', 'TK: arriba-Module gemeldet', '', ['TK_HZV'], false],
        'tk_siegel' => ['Gemeldet', 'ja', 'TK: Siegel „Nachhaltige Praxis“', '', ['TK_HZV'], false],
        'tk_termine' => ['Gemeldet', 'ja', 'TK: Online-Termine', '', ['TK_HZV'], false],
        'tk_vorsorge' => ['Gemeldet', 'ja', 'TK: VorsorgePlaner und KIM', '', ['TK_HZV'], false],
        'tk_amts' => ['Gemeldet', 'ja', 'TK: AMTS-Modul', '', ['TK_HZV'], false],
        'tk_impf' => ['Gemeldet', 'ja', 'TK: Impfmodul', '', ['TK_HZV'], false],
        'bahn_merkmale' => ['Gemeldet', 'wahl', 'BAHN-BKK: gemeldete Merkmale', 'TI-Paket, eArztbrief über KIM, Online-Termine, Videosprechstunde, Impfmanagement. Ab drei gibt es den Innovationszuschlag.', ['BKK_BAHN_HZV'], ['0' => 'keins', '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => 'alle 5']],
        'ikk_grippe' => ['Gemeldet', 'ja', 'IKK: Grippequote erreicht', 'Im Vertrag stehen 55 % der Eingeschriebenen ab 60 Jahren; die Quote kann angehoben worden sein.', ['SI_IKK_HZV'], false],
        'ikk_pharma' => ['Gemeldet', 'komma', 'IKK: Pharmakotherapie je Patient in Euro', 'Steht im Abrechnungsnachweis, höchstens 3,00 €.', ['SI_IKK_HZV'], 3],
        'verband' => ['Gemeldet', 'ja', 'Mitglied im Hausärzteverband', 'Mitglieder zahlen 3 % Verwaltungskosten, andere 5 %.', ['*'], false],
    ];
    public const ORT = ['Praxis' => 'kv', 'Zuschläge' => 'kv', 'Personal' => 'hzv', 'Gemeldet' => 'hzv'];

    /** Je Quartal: Feld → [Art, Beschriftung, Hilfe, höchster Wert/Auswahl]. @param list<string> $vertraege Stämme @return array<string, array<string, array{0:string,1:string,2:string,3:mixed}>> Block → Felder */
    public static function jeQuartal(array $vertraege, ?Regelstand $hzv): array {
        $aus = ['KV' => ['faelle_kv' => ['ganz', 'Behandlungsfälle laut KV', 'Freiwillig. Leer: gezählt aus der Statistik; Fälle ohne Pauschale fehlen dort.', 99999]]];
        if ($vertraege) $aus['KV']['impf_hzv'] = ['ganz', 'Impfungen bei HZV-Patienten, die in der EBM-Statistik stehen', 'Zum Beispiel COVID-19-Impfungen. Sie zählen bei den Voraussetzungen nicht mit. Keine: 0 eintragen.', 99999];
        $aus['KV'] += ['zirkel' => ['wahl', 'Qualitätszirkel in diesem oder dem Quartal davor', 'Steht die 99340 in der Statistik, ist das schon erledigt.', ['ja' => 'ja', 'nein' => 'nein']], 'krit_vor' => ['ganz', 'Erfüllte Voraussetzungen im Vorquartal', 'Davon hängt der Zuschlag im Folgequartal ab (03047 oder 03048).', 10]];
        foreach ($vertraege as $v) {
            $x = $hzv?->daten['vertraege'][$v] ?? null;
            if ($x === null) continue;
            $f = [];
            $arten = array_column($x['posten'], 'art');
            if (in_array('e', $arten, true)) $f["e.$v"] = ['ganz', 'Eingeschriebene', 'Versicherte, die im Quartal bei Ihnen eingeschrieben waren (Verzeichnis der HÄVG).', 99999];
            $stufen = Rechnung::stufen($x);
            foreach ($stufen as $i => $s) $f['k' . ($i + 1) . ".$v"] = ['ganz', 'Patienten mit Kontakt, ' . $s, $i === 0 ? self::KONTAKT : '', 99999];
            if (!$stufen) $f["k.$v"] = ['ganz', 'Patienten mit Kontakt', self::KONTAKT, 99999];
            $f["c.$v"] = ['ganz', 'Chroniker', 'Freiwillig. Leer: Anzahl der 0003 aus der Statistik.', 99999];
            if ($v === 'AOK_BY_HZV') $f["g.$v"] = ['ganz', 'Patienten mit 0001 oder 0002', 'Freiwillig, erhöht nur die Obergrenze bei der Psychosomatik.', 99999];
            foreach ($x['posten'] as $p) if ($p['art'] === 'angabe') $f["{$p['feld']}.$v"] = ['ganz', $p['name'], 'Freiwillig. Steht nicht in der Statistik.', 9999];
            $aus[$v] = $f;
        }
        return $aus;
    }
    private const KONTAKT = 'Jeder Patient einmal, der im Quartal mindestens einmal da war. Die 0000 steht bei jedem Kontakt, ihre Anzahl ist also höher.';

    /** Nur Fragen, die für die Verträge dieser Praxis gelten. @param list<string> $vertraege @return array<string, array> */
    public static function felder(array $vertraege, string $ort = ''): array {
        return array_filter(self::FELDER, static fn(array $f): bool => ($ort === '' || self::ORT[$f[0]] === $ort) && ($f[4] === [] || ($f[4] === ['*'] ? $vertraege !== [] : array_intersect($f[4], $vertraege) !== [])));
    }
    /** Verträge, die irgendwo in den eingelesenen Statistiken stehen. @return list<string> Stämme */
    public static function vertraege(): array {
        $aus = array_values(array_unique(array_map(static fn(array $z): string => Gruppen::stamm((string)$z['vertrag']), Speicher::zeilen("SELECT DISTINCT z.vertrag FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.bereich = 'hzv'"))));
        sort($aus);
        return $aus;
    }

    /** @return array<string,mixed> */
    public static function dauerhaft(): array { return (array)Einst::lesen('angaben', []); }
    /** @return array<string,mixed> */
    public static function quartal(string $q): array { return (array)Einst::lesen('quartal:' . $q, []); }
    public static function eigene(): array { return (array)Einst::lesen('betraege', []); }

    /** @param array<string, array> $felder Feld → [Art, höchster Wert/Auswahl] @param array<array-key,mixed> $in */
    private static function lesen(array $felder, array $in): array {
        $aus = [];
        foreach ($felder as $n => [$art, $name, $grenze]) {
            $w = is_string($in[$n] ?? null) ? trim($in[$n]) : '';
            if ($art === 'ja') { $aus[$n] = $w === '1'; continue; }
            if ($w === '') continue;
            if ($art === 'wahl') { if (!isset($grenze[$w])) throw new \InvalidArgumentException($name . ': Bitte einen Wert aus der Liste wählen.'); $aus[$n] = (string)$w; continue; }
            if ($art === 'quartal') { if (!in_array($w, Quartal::wahl(), true)) throw new \InvalidArgumentException($name . ': Bitte ein Quartal aus der Liste wählen.'); $aus[$n] = $w; continue; }
            if ($art === 'ganz') { $w = str_replace('.', '', preg_match('/^\d{1,3}(\.\d{3})+$/D', $w) ? $w : str_replace('.', 'x', $w)); if (!ctype_digit($w) || strlen($w) > 6 || (int)$w > $grenze) throw new \InvalidArgumentException($name . ': Bitte eine ganze Zahl bis ' . Zahl::tausend($grenze) . ' eintragen.'); $aus[$n] = (int)$w; continue; }
            $z = (float)str_replace(',', '.', self::komma($w, $name));
            if ($z > $grenze || ($n === 'aerzte' && $z < 0.25)) throw new \InvalidArgumentException($name . ': Bitte eine Zahl ' . ($n === 'aerzte' ? 'von 0,25 ' : '') . 'bis ' . Zahl::tausend($grenze) . ' eintragen.');
            $aus[$n] = $z;
        }
        return $aus;
    }
    /** „5“, „5,00“, „0.127404“ → „5,00“ */
    private static function komma(string $w, string $name): string {
        $w = trim((string)preg_replace('/[€%\s\x{A0}]+/u', '', $w));
        if (!preg_match('/^\d{1,6}([.,]\d{1,6})?$/D', $w) || preg_match('/^[1-9]\d*\.\d{3}$/D', $w)) throw new \InvalidArgumentException($name . ': Bitte eine Zahl wie 5 oder 5,50 eintragen.');
        return str_replace('.', ',', $w);
    }

    /** @param 'kv'|'hzv' $ort */
    public static function speichern(string $ort, array $in): void {
        $f = self::felder(self::vertraege(), $ort);
        $neu = self::lesen(array_map(static fn(array $x): array => [$x[1], $x[2], $x[5]], $f), $in);
        Speicher::schreiben(static function () use ($f, $neu): void { Einst::setzen('angaben', $neu + array_diff_key(self::dauerhaft(), $f)); });
    }
    public static function quartalSpeichern(string $q, array $in, ?Regelstand $hzv): void {
        $f = [];
        foreach (self::jeQuartal(self::vertraege(), $hzv) as $wo => $b) foreach ($b as $n => $x) $f[$n] = [$x[0], ($wo === 'KV' ? '' : ($hzv->daten['vertraege'][$wo]['name'] ?? $wo) . ', ') . $x[1], $x[3]];
        $neu = self::lesen($f, $in);
        Speicher::schreiben(static function () use ($q, $f, $neu): void { Einst::setzen('quartal:' . $q, $neu + array_diff_key(self::quartal($q), $f)); });
    }
    /** Eigene Beträge ab dem Stand $d; leer oder gleich der Vorgabe = Vorgabe. */
    public static function betraegeSpeichern(array $d, array $in): void {
        $neu = self::eigene(); $ab = $d['von'];
        foreach (Regelstand::betraege($d) as $k => $b) {
            $k = (string)$k;
            if (!is_string($in[$k] ?? null)) continue;
            $w = trim($in[$k]) === '' ? null : self::komma($in[$k], $b['name']);
            if ($w !== null && (float)str_replace(',', '.', $w) > ($b['einheit'] === '%' ? 100 : 10000)) throw new \InvalidArgumentException($b['name'] . ': Der Wert ist zu hoch.');
            if ($w !== null && $b['wert'] !== null && abs((float)str_replace(',', '.', $w) - $b['wert']) < 1e-9) $w = null;
            $gilt = Regelstand::betrag($d, $k, $neu, $ab);
            if ($w !== null && $gilt['eigen'] && (float)str_replace(',', '.', $w) === $gilt['wert']) continue;       // unverändert, auch aus einem früheren Stand
            self::betragSetzen($neu, $d, $k, $w);
        }
        Einst::setzen('betraege', $neu);
    }
    /** null = Vorgabe; galt vorher ein eigener Betrag weiter, wird das ab hier vermerkt */
    private static function betragSetzen(array &$neu, array $d, string $k, ?string $w): void {
        unset($neu[$k][$d['von']]);
        if ($w !== null || Regelstand::betrag($d, $k, $neu, $d['von'])['eigen']) $neu[$k][$d['von']] = $w;
        if (($neu[$k] ?? null) === []) unset($neu[$k]);
    }
    public static function betragZurueck(array $d, string $k): void {
        if (!isset(Regelstand::betraege($d)[$k])) throw new \InvalidArgumentException('Diesen Betrag gibt es nicht mehr.');
        $neu = self::eigene(); self::betragSetzen($neu, $d, $k, null); Einst::setzen('betraege', $neu);
    }

    /**
     * Zeiten aus „Praxis → Öffnungszeiten“, die als Randzeiten zählen könnten. Nur ein Vorschlag: Ob sie der KV gemeldet sind, weiß nur die Praxis.
     * @param array<string,mixed> $zeiten Paket „zeiten“ der Basis @return list<string> „Mittwoch 15:00 bis 18:00 Uhr“
     */
    public static function randzeiten(array $zeiten): array {
        $aus = [];
        foreach (['mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag'] as $t => $name) foreach ((array)($zeiten['woche']['sprech'][$t] ?? []) as $f) {
            if (!is_string($f) || !preg_match('/^(\d\d):(\d\d)-(\d\d):(\d\d)$/D', $f, $m)) continue;
            $von = (int)$m[1] * 60 + (int)$m[2]; $bis = (int)$m[3] * 60 + (int)$m[4];
            foreach ([[0, 480], [in_array($t, ['mi', 'fr'], true) ? 900 : 1140, 1440]] as [$a, $b]) {
                [$x, $y] = [max($von, $a), min($bis, $b)];
                if ($y - $x >= 60) $aus[] = sprintf('%s %02d:%02d bis %02d:%02d Uhr', $name, intdiv($x, 60), $x % 60, intdiv($y, 60), $y % 60);
            }
        }
        return $aus;
    }
}
