<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was die Praxis für „Dazu kommt voraussichtlich“ angibt. Dauerhafte Angaben stehen unter Einstellungen (Einst „angaben“), solche, die sich jedes Quartal ändern, beim Quartal (Einst „quartal:2026-4“).
 * Leer heißt „nicht angegeben“; eine Ja/Nein-Frage ohne Antwort zählt wie nein, steht aber überall als offen da. Nur der Videoabschlag ist ab Werk an, damit nichts zu hoch gerechnet wird. Beträge: Rechnung „eigene“ (Einst „betraege“).
 */
final class Angaben {
    /**
     * Dauerhaft: Feld → [Gruppe, Art, Beschriftung, Hilfe, wann fragen, Vorgabe/Auswahl]; wann: leer = immer, * = mit HZV, sonst nur, wenn ein Vertrag der Praxis diesen Schalter benutzt.
     * Was nur ein Vertrag wissen will, steht in dessen Paket („angaben“).
     * Arten: ganz, komma (mit höchstem Wert), ja (ja oder nein; mit Vorgabe true ein Haken), wahl
     */
    public const FELDER = [
        'aerzte' => ['Praxis', 'komma', 'Zahl der Ärzte', 'Nach Tätigkeitsumfang, eine halbe Stelle zählt 0,5. Leer bedeutet 1.', [], 50],
        'bag' => ['Praxis', 'ja', 'Fachgleiche Gemeinschaftspraxis (BAG) oder angestellter Arzt', 'Dann ist die Voraussetzung „Qualitätszirkel oder Zusammenarbeit“ erfüllt.', [], false],
        'randzeiten' => ['Praxis', 'wahl', 'Sprechstunde zu Randzeiten der KV gemeldet', "Mindestens alle 14 Tage 60 Minuten: mittwochs oder freitags nach 15 Uhr oder an einem Werktag nach 19 oder vor 8 Uhr.", [], ['ja' => 'ja', 'nein' => 'nein']],
        'einwilligung' => ['Praxis', 'ja', 'Digitaler Schriftverkehr mit der KV (Einwilligung)', 'Dann sind die Verwaltungskosten niedriger. Ohne Haken gilt der höhere Satz.', [], false],
        'ti_fehlt' => ['Praxis', 'wahl', 'TI-Pauschale: fehlende Anwendungen', 'Notfalldaten, Medikationsplan, ePA, eAU, E-Rezept, eArztbrief. Fehlt eine, gibt es die Hälfte, ab zwei nichts.', [], ['0' => 'keine fehlt', '1' => 'eine fehlt', '2' => 'zwei oder mehr fehlen']],
        'napa' => ['Zuschläge', 'ja', 'NäPa von der KV genehmigt', 'Zuschlag 03060 und 03061 zu Versicherten- und Versorgungspauschale.', [], false],
        'programme' => ['Zuschläge', 'ja', 'Die Praxis nimmt an Behandlungsprogrammen (DMP) teil', 'Zum Beispiel für Diabetes, KHK, Asthma oder COPD. Bei „nein“ fragt Praxisherz nicht mehr nach den Dokumentationen.', [], false],
        'labor_fallwert' => ['Zuschläge', 'komma', 'Laborfallwert in Euro', 'Steht im Honorarbescheid. Bis 1,42 € gibt es den vollen Laborbonus, ab 3,37 € keinen.', [], 100],
        'labor_bonus' => ['Zuschläge', 'komma', 'oder Laborbonus in Prozent', 'Geht dem Fallwert vor. 0 = kein Bonus.', [], 100],
        'labor_quote' => ['Zuschläge', 'komma', 'Auszahlungsquote des Laborbonus in Prozent', 'Leer bedeutet 100.', [], 100],
        'video_bekannt' => ['Zuschläge', 'ja', 'Zuschlag 01452 für Videofälle rechnen', 'Nur für bekannte Patienten. Gerechnet wird die Obergrenze: alle Fälle mit Kennnummer 88220.', [], false],
        'rsv' => ['Zuschläge', 'ja', 'Zuschlag 01942 zur RSV-Prophylaxe rechnen', 'Nur, wenn der Antikörper nicht über den Sprechstundenbedarf bezogen werden kann.', [], false],
        'zone' => ['Zuschläge', 'ja', 'Fehlende Wegepauschalen als kürzeste Zone rechnen', 'Trägt niemand eine Zone ein, ergänzt die KV die 40220.', [], false],
        'videoabschlag' => ['Zuschläge', 'ja', 'Abschlag für Fälle nur mit Video rechnen', '20 % weniger auf die Versichertenpauschale. Ausschalten, wenn T2med das schon abzieht.', [], true],
        'verah_std' => ['Personal', 'wahl', 'VERAH: Wochenstunden', 'Gemeldet bei der HÄVG.', ['*'], ['0' => 'niemand gemeldet', '1' => 'unter 19', '19' => '19 bis 27', '28' => '28 bis 35', '36' => 'ab 36']],
        'verah_seit' => ['Personal', 'quartal', 'VERAH gemeldet im', 'Zählt ab dem Quartal danach. Leer bedeutet: schon länger.', ['*'], null],
        'pcm_std' => ['Personal', 'wahl', 'PCM oder PA: Wochenstunden', 'Nicht dieselbe Person wie die VERAH.', ['pcm'], ['0' => 'niemand gemeldet', '1' => 'unter 19', '19' => '19 bis 27', '28' => '28 bis 35', '36' => 'ab 36']],
        'pcm_seit' => ['Personal', 'quartal', 'PCM oder PA gemeldet im', 'Zählt ab dem Quartal danach. Leer bedeutet: schon länger.', ['pcm'], null],
        'psycho' => ['Gemeldet', 'ja', 'Psychosomatik gemeldet', 'Je Arzt und mit Datum unter „Ärzte und Qualifikationen“.', ['psycho'], false],
        'verband' => ['Gemeldet', 'ja', 'Mitglied im Hausärzteverband', 'Mitglieder zahlen weniger Verwaltungskosten.', ['*'], false],
    ];
    public const ORT = ['Praxis' => 'kv', 'Zuschläge' => 'kv', 'Personal' => 'hzv', 'Gemeldet' => 'hzv'];

    /** Je Quartal: Feld → [Art, Beschriftung, Hilfe, höchster Wert/Auswahl]. @param list<string> $vertraege Stämme @return array<string, array<string, array{0:string,1:string,2:string,3:mixed}>> Block → Felder */
    public static function jeQuartal(array $vertraege, ?Regelstand $hzv): array {
        $aus = ['KV' => ['faelle_kv' => ['ganz', 'Behandlungsfälle laut KV', 'Freiwillig. Bitte ohne reine HZV-Fälle, also ohne Fälle, in denen nur eine Kennnummer für HZV-Patienten steht. Leer: gezählt aus der Statistik; Fälle ohne Pauschale fehlen dort.', 99999]]];
        $aus['KV'] += self::uebersicht($vertraege !== []);
        if ($vertraege) $aus['KV']['impf_hzv'] = ['ganz', 'Impfungen bei HZV-Patienten, die in der EBM-Statistik stehen', 'Zum Beispiel COVID-19-Impfungen. Sie zählen bei den Voraussetzungen nicht mit. Keine: 0 eintragen.', 99999];
        $z = self::kriterium('zirkel');
        $aus['KV'] += ['zirkel' => ['wahl', 'Qualitätszirkel in diesem oder dem Quartal davor', ($z['ziffern'] ?? []) ? 'Steht die ' . $z['ziffern'][0] . ' in der Statistik, ist das schon erledigt.' : (($n = self::verneint('zirkel')) !== '' ? 'Die KV nimmt es an, solange die ' . $n . ' nicht abgerechnet ist.' : ''), ['ja' => 'ja', 'nein' => 'nein']], 'krit_vor' => ['ganz', 'Erfüllte Voraussetzungen im Vorquartal', 'Davon hängt der Zuschlag im Folgequartal ab (03047 oder 03048).', 10]];
        foreach ($vertraege as $v) {
            $x = $hzv?->daten['vertraege'][$v] ?? null;
            if ($x === null) continue;
            $f = [];
            $arten = array_column($x['posten'], 'art');
            if (in_array('e', $arten, true)) $f["e.$v"] = ['ganz', 'Eingeschriebene', 'Versicherte, die im Quartal bei Ihnen eingeschrieben waren (Verzeichnis der HÄVG).', 99999];
            $stufen = Rechnung::stufen($x);
            foreach ($stufen as $i => $s) $f['k' . ($i + 1) . ".$v"] = ['ganz', 'Patienten mit Kontakt, ' . $s, $i === 0 ? self::KONTAKT : '', 99999];
            if (!$stufen) $f["k.$v"] = ['ganz', 'Patienten mit Kontakt', self::KONTAKT, 99999];
            $f["c.$v"] = ['ganz', 'Chroniker', $x['chroniker'] ? 'Freiwillig. Leer: Anzahl der ' . implode(', ', $x['chroniker']) . ' aus der Statistik.' : 'Patienten mit Chronikerpauschale. T2med meldet diese Zahl für den Vertrag nicht.', 99999];
            foreach ($x['posten'] as $p) if (isset($p['anteil'], $p['auch'])) $f["g.$v"] = ['ganz', 'Patienten mit ' . implode(' oder ', $p['auch']), 'Freiwillig, erhöht nur die Obergrenze bei der Psychosomatik.', 99999];
            if ($x['deckel'] ?? false) $f += ["kz.$v" => ['komma', 'Kürzung wegen der Obergrenze', 'Freiwillig. Euro laut Abrechnungsnachweis, erste Seite: „Kürzung aufgrund vertraglicher Obergrenze“. Wurde nichts gekürzt: 0 eintragen.', 999999],
                "kb.$v" => ['komma', 'Gesamtsumme vor der Kürzung', 'Freiwillig. Euro laut Abrechnungsnachweis, erste Seite: „Gesamtsumme“. Daraus rechnet Praxisherz den Anteil und schätzt damit Quartale ohne Nachweis.', 999999],
                "kg.$v" => ['komma', 'Obergrenze je Eingeschriebenem', 'Freiwillig. Euro laut Abrechnungsnachweis. Geht dem Betrag aus dem Vertrag vor.', 1000]];
            foreach ($x['posten'] as $p) if ($p['art'] === 'angabe') $f["{$p['feld']}.$v"] = ['ganz', $p['name'], 'Freiwillig. Steht nicht in der Statistik.', 9999];
            foreach ($x['posten'] as $p) if (isset($p['hilfe'])) { $n = $stufen ? "k1.$v" : "k.$v"; $f[$n][2] .= ' ' . $p['hilfe']; }
            $aus[$v] = $f;
        }
        return $aus;
    }
    /** Nur für die Übersicht; aus der T2med-Sicherung kommen diese Zahlen von selbst. @return array<string, array{0:string,1:string,2:string,3:mixed}> */
    public static function uebersicht(bool $hzv): array {
        return ['kassenpatienten' => ['ganz', 'Kassenpatienten im Quartal', 'Freiwillig, für die Übersicht. Alle Patienten der KV und der HZV mit einer Leistung, jeder einmal.', 99999]]
            + ($hzv ? ['hzv_patienten' => ['ganz', 'davon HZV-Patienten', 'Freiwillig, für die Übersicht. HZV-Patienten mit einer Leistung im Quartal, alle Verträge zusammen, jeder einmal.', 99999],
                'hzv_satz' => ['komma', 'HZV: Euro je Patient laut HÄVG', 'Freiwillig, für die Übersicht. Steht im Abrechnungsnachweis der HÄVG: ausgezahlter Betrag geteilt durch die Zahl der Patienten.', 1000]] : []);
    }
    private const KONTAKT = 'Jeder Patient einmal, der im Quartal mindestens einmal da war. Die Ziffer für den Kontakt steht jedes Mal da, ihre Anzahl ist also höher.';

    /** Nur Fragen, die für die Verträge dieser Praxis gelten. @param list<string> $vertraege @return array<string, array> */
    public static function felder(array $vertraege, string $ort = ''): array {
        $da = array_intersect_key(Regelwerk::hzv(max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? ''))['vertraege'] ?? [], array_flip($vertraege)); $schalter = $eigene = $je = [];
        foreach ($da as $x) {
            foreach (array_column($x['posten'], 'schalter') as $n) { $schalter[$n] = true; $je[$n][] = $x['kurz']; }
            foreach ($x['angaben'] as $n => $f) $eigene[$n] = ['Gemeldet', $f['art'], $f['name'], $f['hilfe'] ?? '', [], $f['werte'] ?? $f['hoechstens'] ?? false];
        }
        $aus = [];
        $kv = Regelwerk::ab('kv') !== [];
        foreach (self::FELDER as $n => $f) {
            // Ohne Regeln der KV wirken nur noch diese beiden: Auslastung bei der Prüfzeit und Ziffern nur für Einzelpraxen
            if (!$kv && self::ORT[$f[0]] === 'kv') { if (!in_array($n, ['aerzte', 'bag'], true)) continue; if ($n === 'bag') $f[3] = 'Dann fehlen unter „Noch nie abgerechnet“ die Ziffern, die nur für Einzelpraxen gelten.'; }
            if ($n === 'programme' && Regelwerk::dmpFristen(max(Quartal::laufend(), Regelwerk::ab('kv')[0] ?? '')) === []) continue;
            if ($n === 'zone' && !in_array('zone', array_column(Regelwerk::kv(max(Quartal::laufend(), Regelwerk::ab('kv')[0] ?? ''))['posten'] ?? [], 'schalter'), true)) continue;      // nicht jede KV ergänzt sie
            if ($n === 'einwilligung' && !self::anders(Regelwerk::kv(max(Quartal::laufend(), Regelwerk::ab('kv')[0] ?? '')), 'vk.mit', 'vk.ohne')) continue;
            if ($n === 'verband') { $aus += $eigene; if ($da && !self::anders(Regelwerk::hzv(max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? '')), 'abzug.mitglied', 'abzug.andere', array_map('strval', array_keys($da)))) continue; }
            if ($f[4] !== [] && !($f[4] === ['*'] ? $da : array_intersect_key(array_flip($f[4]), $schalter))) continue;
            if (in_array($n, ['verah_std', 'pcm_std'], true)) $f[5] = self::stunden($f[5], $da, substr($n, 0, -4));
            if ($n === 'randzeiten' && self::verneint($n) !== '') $f[2] = 'Sprechstunde zu Randzeiten';      // hier muss niemand sie melden
            if ($n === 'psycho') $f[3] .= ' Gilt für ' . implode(', ', array_unique($je['psycho'])) . '.';
            $aus[$n] = $f;
        }
        return array_filter($aus, static fn(array $f): bool => $ort === '' || self::ORT[$f[0]] === $ort);
    }
    /** Beginnt eine Stufe eines Vertrags später als die höchste der Liste (ab 38 statt ab 36 Stunden), kommt sie dazu. @param array<array-key,string> $wahl @param array<string,array> $da @return array<array-key,string> */
    private static function stunden(array $wahl, array $da, string $schalter): array {
        $ab = []; foreach ($da as $x) foreach ($x['posten'] as $p) if (($p['schalter'] ?? '') === $schalter) $ab = [...$ab, ...(is_array($p['betrag'] ?? null) ? array_keys($p['betrag']) : []), ...array_keys($p['deckel'] ?? [])];
        $ab = array_values(array_unique(array_filter(array_map(intval(...), $ab), static fn(int $h): bool => $h > max(array_map(intval(...), array_keys($wahl)))))); sort($ab);
        foreach ($ab as $h) { $vor = array_key_last($wahl); $wahl[$vor] = (int)$vor === $h - 1 ? (string)$vor : $vor . ' bis ' . ($h - 1); $wahl[(string)$h] = 'ab ' . $h; }
        return $wahl;
    }
    /** Voraussetzung der KV ohne Schwelle: zirkel oder randzeiten. @return array<string,mixed> */
    private static function kriterium(string $art): array { return array_column(Regelwerk::kv(max(Quartal::laufend(), Regelwerk::ab('kv')[0] ?? ''))['kriterien'] ?? [], null, 'art')[$art] ?? []; }
    /** Kennnummer, mit der die Praxis meldet, dass sie eine angenommene Voraussetzung nicht erfüllt */
    private static function verneint(string $art): string { return (string)(self::kriterium($art)['verneint'][0] ?? ''); }
    /** Unterscheiden sich zwei Sätze, allgemein oder bei einem dieser Verträge? Sonst ändert die Frage nichts. @param list<string> $vertraege */
    private static function anders(?array $d, string $a, string $b, array $vertraege = []): bool {
        $w = static fn(string $k): mixed => $d['betraege'][$k]['wert'] ?? null;
        foreach (['', ...array_map(static fn(string $v): string => "$v.", $vertraege)] as $vor) if ($w($vor . $a) !== $w($vor . $b)) return true;
        return false;
    }
    // ---- Ja/Nein-Fragen
    /** Fragen, die mehrere Verträge stellen; eine Antwort für alle, je Vertrag änderbar („psycho.TK_HZV“) */
    private const GEMEINSAM = ['verah' => 'verah_std', 'pcm' => 'pcm_std', 'psycho' => 'psycho'];
    /** Beschriftung einer Frage. @param array<string,array> $angaben eigene Angaben des Vertrags */
    public static function frage(string $feld, array $angaben): string { return $angaben[$feld]['name'] ?? ['verah_std' => 'VERAH gemeldet', 'pcm_std' => 'PCM oder PA gemeldet'][$feld] ?? self::FELDER[$feld][2] ?? $feld; }
    /** Wer stellt welche Frage? Frage → Vertrag → kurzer Name. @param list<string> $vertraege @return array<string, array<string,string>> */
    public static function wer(array $vertraege): array {
        $aus = [];
        foreach (array_intersect_key(Regelwerk::hzv(max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? ''))['vertraege'] ?? [], array_flip($vertraege)) as $v => $x) {
            foreach (array_unique(array_column($x['posten'], 'schalter')) as $n) if (isset(self::GEMEINSAM[$n])) $aus[self::GEMEINSAM[$n]][(string)$v] = $x['kurz'];
            foreach ($x['angaben'] as $n => $_) $aus[$n][(string)$v] = $x['kurz'];
        }
        return $aus;
    }
    /** Alles, was man mit ja, nein oder einer kurzen Auswahl beantwortet, dazu Beträge, die nur ein Vertrag wissen will. @param list<string> $vertraege @return array<string, array> */
    public static function fragen(array $vertraege): array { return array_filter(self::felder($vertraege), static fn(array $f): bool => $f[1] === 'wahl' || ($f[1] === 'ja' && $f[5] !== true) || ($f[1] === 'komma' && $f[0] === 'Gemeldet')); }
    /** Davon noch nie beantwortet @param list<string> $vertraege @return array<string, array> */
    public static function offen(array $vertraege): array {
        $a = self::dauerhaft(); $wer = self::wer($vertraege);
        return array_filter(self::fragen($vertraege), static fn(string $n): bool => !isset($a[$n]) && (!isset($wer[$n]) || array_filter(array_keys($wer[$n]), static fn(string $v): bool => !isset($a["$n.$v"])) !== []), ARRAY_FILTER_USE_KEY);
    }
    /** Abweichende Antwort für einen einzelnen Vertrag, nur bei Fragen, die mehrere stellen oder die schon eine haben. @param list<string> $vertraege @return array<string, array> */
    public static function jeVertrag(array $vertraege): array {
        $aus = []; $f = self::felder($vertraege); $a = self::dauerhaft();
        foreach (self::wer($vertraege) as $n => $l) if (isset($f[$n]) && !self::zentral($n)) foreach ($l as $v => $kurz) if (count($l) > 1 || isset($a["$n.$v"])) $aus["$n.$v"] = [$f[$n][0], $f[$n][1], $f[$n][2] . ', ' . $kurz, '', [], $f[$n][5]];
        return $aus;
    }
    /** Seite „Offene Fragen“: speichert nur, was beantwortet ist; alles andere bleibt, wie es ist. „wie oben“ hebt die Antwort für einen Vertrag auf. Gibt zurück, wie viele Antworten sich geändert haben. */
    public static function fragenSpeichern(array $in): int {
        $v = self::vertraege(); $weg = array_filter(array_intersect_key(self::selbst(), self::jeVertrag($v)), static fn(string $n): bool => ($in[$n] ?? null) === '', ARRAY_FILTER_USE_KEY); $f = array_intersect_key(self::fragen($v) + self::jeVertrag($v), array_filter($in, static fn(mixed $w): bool => is_string($w) && trim($w) !== ''));
        $neu = self::lesen(array_map(static fn(array $x): array => [$x[1], $x[2], $x[5]], $f), $in);
        $q = array_filter(array_filter($neu, static fn(int|string $n): bool => self::zentral((string)$n), ARRAY_FILTER_USE_KEY), 'is_bool'); $hier = array_filter($neu, static fn(int|string $n): bool => !self::zentral((string)$n), ARRAY_FILTER_USE_KEY);
        if ($neu || $weg) Speicher::schreiben(static function () use ($hier, $weg, $q): void { Qualifikationen::antworten($q); if ($hier || $weg) Einst::setzen('angaben', $hier + array_diff_key(self::selbst(), $weg)); });
        return count($q) + count($hier) + count($weg);
    }

    /** Benutzte Verträge, die irgendwo in den eingelesenen Statistiken stehen. @return list<string> Stämme */
    public static function vertraege(): array {
        $aus = array_values(array_intersect(Einst::vertraege(), array_map(static fn(array $z): string => Gruppen::stamm((string)$z['vertrag']), Speicher::zeilen("SELECT DISTINCT z.vertrag FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.bereich = 'hzv'"))));
        sort($aus);
        return $aus;
    }

    /** Antworten der Praxis, dazu die Qualifikationen, wie sie im Quartal gelten (leer = das laufende). @return array<string,mixed> */
    public static function dauerhaft(string $q = ''): array {
        // Sitzt bei einem Arzt der Haken für ein Behandlungsprogramm, nimmt die Praxis teil; bis dahin gilt die Antwort von früher
        $tag = $q === '' ? Quartal::heute() : min(Quartal::heute(), Quartal::ende($q)); $dmp = array_filter(Qualifikationen::programme($tag), static fn(array $x): bool => $x['stand'] === 'ja') !== [];
        return ($dmp ? ['programme' => true] : []) + Qualifikationen::angaben($q === '' ? Quartal::laufend() : $q) + self::selbst();
    }
    /** Nur was hier gespeichert ist, ohne die Qualifikationen. @return array<string,mixed> */
    private static function selbst(): array { return (array)Einst::lesen('angaben', []); }
    /** Diese Angabe kommt aus „Ärzte und Qualifikationen“ */
    public static function zentral(string $n): bool { return isset(Qualifikationen::zentral()[explode('.', $n)[0]]); }
    /** @return array<string,mixed> */
    public static function quartal(string $q): array { return (array)Einst::lesen('quartal:' . $q, []); }
    public static function eigene(): array { return (array)Einst::lesen('betraege', []); }

    /** @param array<string, array> $felder Feld → [Art, höchster Wert/Auswahl] @param array<array-key,mixed> $in */
    private static function lesen(array $felder, array $in): array {
        $aus = [];
        foreach ($felder as $n => [$art, $name, $grenze]) {
            $w = is_string($in[$n] ?? null) ? trim($in[$n]) : '';
            if ($art === 'ja' && $grenze === true) { $aus[$n] = $w === '1'; continue; }      // Haken, ab Werk an
            if ($w === '') continue;
            if ($art === 'ja') { if (!in_array($w, ['0', '1'], true)) throw new \InvalidArgumentException($name . ': Bitte ja oder nein wählen.'); $aus[$n] = $w === '1'; continue; }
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
    public static function komma(string $w, string $name): string {
        $w = trim((string)preg_replace('/[€%\s\x{A0}]+/u', '', $w)); if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/D', $w)) $w = str_replace('.', '', $w);      // „2.145,50“
        if (!preg_match('/^\d{1,6}([.,]\d{1,6})?$/D', $w) || preg_match('/^[1-9]\d*\.\d{3}$/D', $w)) throw new \InvalidArgumentException($name . ': Bitte eine Zahl wie 5 oder 5,50 eintragen.');
        return str_replace('.', ',', $w);
    }

    /** @param 'kv'|'hzv' $ort */
    public static function speichern(string $ort, array $in): void {
        $v = self::vertraege(); $f = array_filter(self::felder($v, $ort), static fn(string $n): bool => !self::zentral($n), ARRAY_FILTER_USE_KEY) + ($ort === 'hzv' ? self::jeVertrag($v) : []);
        $neu = self::lesen(array_map(static fn(array $x): array => [$x[1], $x[2], $x[5]], $f), $in);
        Speicher::schreiben(static function () use ($f, $neu): void { Einst::setzen('angaben', $neu + array_diff_key(self::selbst(), $f)); });
    }
    public static function quartalSpeichern(string $q, array $in, ?Regelstand $hzv): void {
        $f = [];
        foreach (self::jeQuartal(self::vertraege(), $hzv) as $wo => $b) foreach ($b as $n => $x) $f[$n] = [$x[0], ($wo === 'KV' ? '' : ($hzv->daten['vertraege'][$wo]['name'] ?? $wo) . ', ') . $x[1], $x[3]];
        if (!Zahl::$geld) $f = array_filter($f, static fn(string|int $n): bool => !self::euro((string)$n), ARRAY_FILTER_USE_KEY);      // steht dann nicht im Formular und bleibt, wie es ist
        $neu = self::lesen($f, $in);
        foreach ($neu as $n => $w) if (str_starts_with((string)$n, 'kz.') && $w > 0 && isset($neu[$b = 'kb.' . substr((string)$n, 3)]) && $w >= $neu[$b]) throw new \InvalidArgumentException($f[$n][1] . ': Die Kürzung muss kleiner sein als die Gesamtsumme.');
        Speicher::schreiben(static function () use ($q, $f, $neu): void { Einst::setzen('quartal:' . $q, $neu + array_diff_key(self::quartal($q), $f)); });
    }
    /** Einzelne Zahlen zum Quartal aus einem Bescheid; alle anderen bleiben, wie sie sind. @param array<string,string> $in Feld → Text wie im Formular @param list<string> $vertraege */
    public static function quartalErgaenzen(string $q, array $in, ?Regelstand $hzv, array $vertraege): void {
        $f = array_intersect_key(self::quartalsfelder($vertraege, $hzv), $in); if (count($f) !== count($in)) throw new \InvalidArgumentException('Eine dieser Zahlen gibt es nicht mehr. Bitte die Seite neu laden.');
        $neu = self::lesen(array_map(static fn(array $x): array => [$x[0], $x[1], $x[3]], $f), $in);
        Speicher::schreiben(static function () use ($q, $neu): void { Einst::setzen('quartal:' . $q, $neu + self::quartal($q)); });
    }
    /** Alle Felder eines Quartals ohne die Blöcke des Formulars. @return array<string, array{0:string,1:string,2:string,3:mixed}> */
    public static function quartalsfelder(array $vertraege, ?Regelstand $hzv): array { $aus = []; foreach (self::jeQuartal($vertraege, $hzv) as $b) $aus += $b; return $aus; }
    /** Eigene Beträge ab einem Quartal. @param array<string,string> $neu Schlüssel → „4,10“ @param array<string,string> $bis Schlüssel → Quartal, ab dem wieder gilt, was bisher galt */
    public static function betraegeErgaenzen(string $q, array $neu, array $bis = []): void {
        Speicher::schreiben(static function () use ($q, $neu, $bis): void {
            $e = self::eigene();
            foreach ($neu as $k => $w) {
                $b = $bis[$k] ?? ''; $da = array_map(strval(...), array_keys($e[$k] ?? []));
                if ($b !== '' && !array_filter($da, static fn(string $x): bool => $x > $q && $x <= $b)) { $ab = array_filter($da, static fn(string $x): bool => $x <= $q); $e[$k][$b] = $ab ? $e[$k][max($ab)] : null; }
                $e[$k][$q] = $w;
            }
            Einst::setzen('betraege', $e);
        });
    }
    /** Euro-Angaben zum Quartal: nur mit dem Recht auf Beträge */
    public static function euro(string $n): bool { return $n === 'hzv_satz' || preg_match('/^k[zbg]\./', $n) === 1; }
    /** Abzug eines HZV-Vertrags wegen Mengenbegrenzung: aus dem Nachweis dieses Quartals, sonst von Hand oder geschätzt; null = unbekannt. Aufbau und Rechenweg: Kuerzung::fuer() @return array<string,mixed>|null */
    public static function kuerzung(string $v, string $q): ?array { return Kuerzung::fuer($v, $q); }
    /** Obergrenze laut Nachweis; aus einem früheren Quartal nur, wenn sie damals vom Vertrag abwich. @return array{wert:float, quartal:string}|null */
    public static function obergrenze(string $v, string $q): ?array {
        for ($i = 0; $i <= 8; $i++) {
            $w = self::quartal($x = Quartal::minus($q, $i))["kg.$v"] ?? null; if ($w === null || $w <= 0) continue;
            $o = $i === 0 ? null : (Regelwerk::hzvGrenzen($x)[$v]['obergrenze'] ?? null);
            return $o !== null && $w >= $o['von'] && $w <= $o['bis'] ? null : ['wert' => (float)$w, 'quartal' => $x];
        }
        return null;
    }
    /** Eigener Wert der Fachgruppe je KV-Fall; leer = der veröffentlichte gilt */
    public static function vergleichSpeichern(string $wert, string $q): void {
        if (trim($wert) === '') { Einst::weg('vergleich'); return; }
        $w = (float)str_replace(',', '.', self::komma($wert, 'Euro je Fall'));
        if ($w < 1 || $w > 1000) throw new \InvalidArgumentException('Euro je Fall: Bitte eine Zahl von 1 bis 1.000 eintragen.');
        if (!in_array($q, Quartal::wahl(), true)) throw new \InvalidArgumentException('Bitte ein Quartal aus der Liste wählen.');
        Einst::setzen('vergleich', ['wert' => $w, 'quartal' => $q]);
    }
    /** Eigene Beträge ab dem Stand $d; leer oder gleich der Vorgabe = Vorgabe. */
    public static function betraegeSpeichern(array $d, array $in, string $q = ''): void { Speicher::schreiben(static fn() => self::betraegeEintragen($d, $in, $q)); }
    private static function betraegeEintragen(array $d, array $in, string $q): void {
        $neu = self::eigene(); $ab = max($d['von'], $q);
        foreach (Regelstand::betraege($d) as $k => $b) {
            $k = (string)$k;
            if (!is_string($in[$k] ?? null)) continue;
            $w = trim($in[$k]) === '' ? null : self::komma($in[$k], $b['name']);
            if ($w !== null && (float)str_replace(',', '.', $w) > ($b['einheit'] === '%' ? 100 : 10000)) throw new \InvalidArgumentException($b['name'] . ': Der Wert ist zu hoch.');
            if ($w !== null && $b['wert'] !== null && abs((float)str_replace(',', '.', $w) - $b['wert']) < 1e-9) $w = null;
            $gilt = Regelstand::betrag($d, $k, $neu, $ab);
            if ($w !== null && $gilt['eigen'] && (float)str_replace(',', '.', $w) === $gilt['wert']) continue;       // unverändert, auch aus einem früheren Stand
            self::betragSetzen($neu, $d, $k, $w, $ab);
        }
        Einst::setzen('betraege', $neu);
    }
    /** null = Vorgabe; galt vorher ein eigener Betrag weiter, wird das ab hier vermerkt. $q: Quartal, dessen Beträge gezeigt wurden; ein Betrag aus einem Bescheid kann mitten im Stand beginnen, dann wird dieser geändert */
    private static function betragSetzen(array &$neu, array $d, string $k, ?string $w, string $q = ''): void {
        $von = max($d['von'], $q === '' ? '' : Regelstand::betrag($d, $k, $neu, $q)['ab']); unset($neu[$k][$von]);
        if ($w !== null || Regelstand::betrag($d, $k, $neu, $von)['eigen']) $neu[$k][$von] = $w;
        if (($neu[$k] ?? null) === []) unset($neu[$k]);
    }
    public static function betragZurueck(array $d, string $k, string $q = ''): void {
        if (!isset(Regelstand::betraege($d)[$k])) throw new \InvalidArgumentException('Diesen Betrag gibt es nicht mehr.');
        Speicher::schreiben(static function () use ($d, $k, $q): void { $neu = self::eigene(); self::betragSetzen($neu, $d, $k, null, $q); Einst::setzen('betraege', $neu); });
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
