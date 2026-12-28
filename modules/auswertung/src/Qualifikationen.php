<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Qualifikationen je Arzt und Merkmale der Praxis, die einzige Quelle für Genehmigungen (KV) und Meldungen (HZV). Was es gibt und wofür es zählt, steht in den Regelpaketen („qualifikationen“, beim HZV-Vertrag „merkmale“).
 * Gespeichert (Einst „qualifikationen“): aerzte → Kennung → {name, q, teil: {Vertrag: seit}, nicht: [Vertrag], pruefen: bool}, praxis → q, nein → [„kv:haut“, „hzv:haut“, „hzv:haut.TK_HZV“], fertig → bool, frueher → {Angabe: Zahl}, klaeren → [Qualifikation mit widersprüchlichen früheren Antworten].
 * q: Qualifikation → {kv: {ab, bis, kinder: true = auch Kinder, nur bei DMP-Genehmigungen}, hzv: {ab, bis, ohne: [Verträge, bei denen es nicht gemeldet ist], je: {Vertrag: {ab, bis}} für abweichende Daten, sonst: „offen“ und ja: [Verträge], wenn es nur bei diesen bekannt ist}, geraet}. Ein leeres „ab“ heißt „schon länger“, ein leeres „bis“ „offen“.
 * Teilnahme an der HZV (teil, nicht): Fehlt sie, gelten bei einem einzigen Arzt alle Verträge der Praxis, sonst ist sie offen. Eine Meldung zählt nur bei einem Arzt, der an diesem Vertrag teilnimmt, außer das Paket lässt den Praxispartner gelten.
 * KV und HZV sind zwei Dinge: Ein Haken auf der einen Seite setzt nie den der anderen. Fehlt ein Haken, ist die Frage offen; erst „Die Liste ist vollständig“ macht daraus ein Nein.
 */
final class Qualifikationen {
    public const NAME = 'qualifikationen';
    public const SEITEN = ['kv' => 'KV', 'hzv' => 'HZV'];
    public const PRAXIS = 'praxis';
    public const LEER = ['aerzte' => [], 'praxis' => [], 'nein' => [], 'fertig' => false, 'frueher' => [], 'klaeren' => []];

    // ---- Was es gibt
    /**
     * Alle Bezeichnungen, jede einmal. @return array<string, array{name:string, ebene:string, geraet:bool, hinweis:string, programme:list<string>, kinder:bool, kv:?array{ziffern:list<string>, quelle:?array, stelle:string, angabe:string}, hzv:array<string, array{kurz:string, ab:string, je_arzt:bool, partner:bool, angabe:string, zaehlt:?float}>}>
     */
    public static function liste(): array {
        $q = max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? ''); $p = Regelwerk::qualifikationen($q); $aus = [];
        foreach ($p['liste'] as $id => $x) $aus[(string)$id] = ['name' => $x['name'], 'ebene' => $x['ebene'] ?? (empty($x['erst_ja']) ? 'arzt' : 'praxis'), 'geraet' => ($x['geraet'] ?? false) === true, 'hinweis' => $x['hinweis'] ?? '', 'programme' => $x['programme'] ?? [], 'kinder' => ($x['kinder'] ?? false) === true,
            'kv' => ($x['ziffern'] ?? []) === [] && ($x['programme'] ?? []) === [] ? null : ['ziffern' => array_map('strval', $x['ziffern']), 'quelle' => $x['beleg'] ?? null, 'stelle' => $x['stelle'] ?? '', 'angabe' => $x['angabe'] ?? ''], 'hzv' => []];
        foreach ($p['hzv'] as $v => $d) {
            foreach ($d['eigene'] as $id) $aus[$id]['hzv'][(string)$v] = ['kurz' => $d['kurz'], 'ab' => '', 'je_arzt' => false, 'partner' => false, 'angabe' => '', 'zaehlt' => null];
            foreach ($d['merkmale'] as $m) if (isset($aus[$m['ist']])) $aus[$m['ist']]['hzv'][(string)$v] = ['kurz' => $d['kurz'], 'ab' => $m['ab'] ?? '', 'je_arzt' => ($m['je_arzt'] ?? false) === true, 'partner' => ($m['partner'] ?? false) === true, 'angabe' => $m['angabe'] ?? '', 'zaehlt' => isset($m['zaehlt']) ? (float)$m['zaehlt'] : null];
        }
        return array_filter($aus, static fn(array $x): bool => $x['kv'] !== null || $x['hzv'] !== []);
    }
    /** Angaben („napa“, „psycho“, „telemedizin“ …), die von hier kommen: Angabe → Qualifikationen. @return array<string, list<string>> */
    public static function zentral(): array {
        $aus = [];
        foreach (self::liste() as $id => $x) { if (($x['kv']['angabe'] ?? '') !== '') $aus[$x['kv']['angabe']][] = $id; foreach (array_unique(array_filter(array_column($x['hzv'], 'angabe'))) as $a) $aus[$a][] = $id; }
        return $aus;
    }

    // ---- Was eingetragen ist
    /** @return array{aerzte:array<string,array{name:string,q:array}>, praxis:array<string,array>, nein:list<string>, fertig:bool, frueher:array<string,mixed>, klaeren:list<string>} */
    public static function stand(): array { return array_replace(self::LEER, (array)Einst::lesen(self::NAME, [])); }
    private static function setzen(array $s): void { Einst::setzen(self::NAME, ['aerzte' => (object)$s['aerzte'], 'praxis' => (object)$s['praxis'], 'frueher' => (object)$s['frueher']] + $s); }
    /** Alle Einträge zu einer Qualifikation, je Arzt oder der Praxis. @return array<string, array> */
    private static function eintraege(array $s, string $id): array {
        $aus = isset($s['praxis'][$id]) ? [self::PRAXIS => $s['praxis'][$id]] : [];
        foreach ($s['aerzte'] as $a => $x) if (isset($x['q'][$id])) $aus[(string)$a] = $x['q'][$id];
        return $aus;
    }
    /** Hat die Praxis ausdrücklich nein gesagt oder die Liste abgeschlossen? */
    private static function nein(array $s, string $seite, string $id, string $v = ''): bool { return $s['fertig'] || in_array("$seite:$id", $s['nein'], true) || ($v !== '' && in_array("$seite:$id.$v", $s['nein'], true)); }
    /** Weiß die Praxis bei der KV schon eine Antwort? */
    private static function kvBekannt(array $s, string $id): bool { return self::nein($s, 'kv', $id) || array_filter(self::eintraege($s, $id), static fn(array $e): bool => isset($e['kv'])) !== []; }
    /** Ist es bei diesem Vertrag gemeldet? null = noch offen */
    public static function bei(array $hzv, string $v): ?bool { return in_array($v, $hzv['ohne'] ?? [], true) ? false : (($hzv['sonst'] ?? '') !== 'offen' || in_array($v, $hzv['ja'] ?? [], true) ? true : null); }
    /** Zeitraum bei diesem Vertrag. @return array{ab:string, bis:string} */
    public static function zeit(array $hzv, string $v): array { return $hzv['je'][$v] ?? ['ab' => $hzv['ab'] ?? '', 'bis' => $hzv['bis'] ?? '']; }

    // ---- Wer nimmt an der HZV teil?
    /** @return array<string,array> Ärzte mit Namen, ohne „noch keinem Arzt zugeordnet“ */
    private static function namentlich(array $s): array { return array_filter($s['aerzte'], static fn(array $a): bool => $a['name'] !== ''); }
    /** Seit wann nimmt dieser Arzt am Vertrag teil? '' = schon länger, false = nicht, null = noch offen */
    public static function teilnahme(array $s, string $wer, string $v): string|false|null {
        $a = $s['aerzte'][$wer] ?? null; if ($a === null || $a['name'] === '') return '';
        return $a['teil'][$v] ?? (in_array($v, $a['nicht'] ?? [], true) ? false : (count(self::namentlich($s)) === 1 ? '' : null));
    }
    /** Letzter Tag der Teilnahme, '' = läuft noch */
    public static function teilnahmeBis(array $s, string $wer, string $v): string { return $s['aerzte'][$wer]['teil_bis'][$v] ?? ''; }
    private static function vorbei(array $s, string $wer, string $v, string $tag): bool { return ($bis = self::teilnahmeBis($s, $wer, $v)) !== '' && $bis < $tag; }
    /** Nimmt überhaupt ein Arzt der Praxis teil? Solange es offen ist, ja: Die Praxis hat den Vertrag gewählt */
    private static function jemand(array $s, string $v, string $tag): bool {
        $l = self::namentlich($s); if (!$l) return true;
        foreach (array_keys($l) as $a) { $t = self::teilnahme($s, (string)$a, $v); if ($t === null || ($t !== false && $t <= $tag && !self::vorbei($s, (string)$a, $v, $tag))) return true; }
        return false;
    }
    /**
     * Zählt es bei diesem Vertrag? null = dazu fehlt eine Antwort. @param array<string,mixed> $m Merkmal aus liste() @param callable(array{ab:string,bis:string}):bool $gilt Zeitraum passt @param string $tag Tag, an dem die Teilnahme gelten muss
     */
    private static function gilt(array $s, string $id, string $v, array $m, callable $gilt, string $tag): ?bool {
        if (!self::jemand($s, $v, $tag)) return false; $offen = $weiss = false;
        foreach (self::eintraege($s, $id) as $wer => $e) {
            if (!isset($e['hzv'])) continue;
            $da = self::bei($e['hzv'], $v); $t = $wer === self::PRAXIS || $m['partner'] ? '' : self::teilnahme($s, (string)$wer, $v);
            if ($t === false) continue;      // sagt nichts über die Ärzte, die teilnehmen
            $da ??= self::nein($s, 'hzv', $id, $v) ? false : null;
            if ($da === false || ($da === true && ($t > $tag || ($wer !== self::PRAXIS && !$m['partner'] && self::vorbei($s, (string)$wer, $v, $tag)) || !$gilt(self::zeit($e['hzv'], $v))))) { $weiss = true; continue; }
            if ($da === true && $t !== null) return true;
            $offen = true;
        }
        return $offen ? null : ($weiss || self::nein($s, 'hzv', $id, $v) ? false : null);
    }
    private static function am(array $z, string $tag): bool { return ($z['ab'] ?? '') <= $tag && (($z['bis'] ?? '') === '' || $z['bis'] >= $tag); }
    /** Zählt es im ganzen Quartal? „folge“ = erst ab dem Quartal nach der Meldung; was im Quartal endet, zählt darin nicht mehr */
    private static function zaehlt(array $z, string $q, string $ab): bool { return ($ab === 'folge' ? ($z['ab'] ?? '') === '' || $z['ab'] < Quartal::beginn($q) : true) && self::am($z, Quartal::ende($q)); }
    /** Genehmigung der KV: Hat sie irgendein Arzt oder die Praxis an diesem Tag? */
    private static function kv(array $s, string $id, string $tag): bool { foreach (self::eintraege($s, $id) as $e) if (isset($e['kv']) && self::am($e['kv'], $tag)) return true; return false; }

    /**
     * Teilnahme an den Behandlungsprogrammen heute, je Programm zusammengefasst über alle Ärzte. stand: ja | offen (dazu hat noch niemand etwas gesagt, oder der Haken gilt erst später) | nein; kinder = auch Kinder; ende = letzter Tag der längsten Genehmigung ('' = offen);
     * aerzte = Namen mit gültiger Genehmigung. Programme, zu denen es keine Genehmigung gibt, fehlen. @return array<string, array{stand:string, kinder:bool, ende:string, aerzte:list<string>, id:string, name:string}>
     */
    public static function programme(?string $tag = null): array {
        $tag ??= Quartal::heute(); $s = self::stand(); $aus = [];
        foreach (self::liste() as $id => $x) if ($x['programme'] !== []) {
            $alle = array_filter(self::eintraege($s, $id), static fn(array $e): bool => isset($e['kv'])); $gilt = array_filter($alle, static fn(array $e): bool => self::am($e['kv'], $tag)); $ende = array_map(static fn(array $e): string => $e['kv']['bis'] ?? '', $gilt);
            $y = ['stand' => $gilt ? 'ja' : ($alle || self::nein($s, 'kv', $id) ? 'nein' : 'offen'), 'kinder' => array_filter($gilt, static fn(array $e): bool => ($e['kv']['kinder'] ?? false) === true) !== [], 'ende' => !$gilt || in_array('', $ende, true) ? '' : max($ende),
                'aerzte' => array_values(array_map(static fn(int|string $w): string => self::name((string)$w, $s), array_keys($gilt))), 'id' => $id, 'name' => $x['name']];
            foreach ($x['programme'] as $p) $aus[$p] = $y;
        }
        return $aus;
    }
    /** Genehmigungen, die in den nächsten $tage Tagen enden, ohne dass ein anderer Arzt weitermacht. @return list<array{name:string, ende:string, aerzte:list<string>}> */
    public static function programmeEnden(int $tage = 60): array {
        $bis = (new \DateTimeImmutable(Quartal::heute()))->modify("+$tage days")->format('Y-m-d'); $aus = [];
        foreach (self::programme() as $x) if ($x['ende'] !== '' && $x['ende'] <= $bis) $aus[$x['id']] = ['name' => $x['name'], 'ende' => $x['ende'], 'aerzte' => $x['aerzte']];
        return array_values($aus);
    }

    /**
     * Für die Hinweise je Patient, am letzten Tag des Quartals oder heute. „offen“ = dazu hat noch niemand etwas gesagt, danach wird höchstens gefragt.
     * hzv: Ist für die HZV nichts eingetragen, entscheidet die Antwort zur KV: genehmigt = fragen, ausdrücklich nein = still. ohne = Verträge, bei denen es nicht zählt, ungewiss = davon noch offen.
     * zeit: Zeiträume der Genehmigungen; eine Leistung wird an ihrem eigenen Tag geprüft.
     * @return array{qualifikationen:list<string>, qualifikationen_hzv:list<string>, qualifikationen_offen:list<string>, qualifikationen_hzv_offen:list<string>, qualifikationen_ohne:array<string,list<string>>, qualifikationen_ungewiss:array<string,list<string>>, qualifikationen_zeit:array<string,list<array{0:string,1:string}>>, vertrag_ohne?:list<string>}
     */
    public static function regeln(string $q = ''): array {
        $s = self::stand(); $tag = min(Quartal::heute(), Quartal::ende($q === '' ? Quartal::laufend() : $q)); $aus = array_fill_keys(['qualifikationen', 'qualifikationen_hzv', 'qualifikationen_offen', 'qualifikationen_hzv_offen', 'qualifikationen_ohne', 'qualifikationen_ungewiss', 'qualifikationen_zeit'], []);
        foreach (self::liste() as $id => $x) {
            $kv = $x['kv'] !== null && self::kv($s, $id, $tag); $bekannt = self::kvBekannt($s, $id); $sonst = $kv ? true : ($x['kv'] !== null && self::nein($s, 'kv', $id) ? false : null);
            if ($kv) $aus['qualifikationen'][] = $id; elseif ($x['kv'] !== null && !$bekannt) $aus['qualifikationen_offen'][] = $id;
            if ($x['kv'] !== null) $aus['qualifikationen_zeit'][$id] = array_values(array_map(static fn(array $e): array => [$e['kv']['ab'], $e['kv']['bis']], array_filter(self::eintraege($s, $id), static fn(array $e): bool => isset($e['kv']))));
            $je = []; foreach ($x['hzv'] as $v => $m) $je[(string)$v] = self::gilt($s, $id, (string)$v, $m, static fn(array $z): bool => self::am($z, $tag), $tag) ?? $sonst; if (!$je) $je = ['' => $sonst];
            if (in_array(true, $je, true)) $aus['qualifikationen_hzv'][] = $id; elseif (in_array(null, $je, true)) $aus['qualifikationen_hzv_offen'][] = $id;
            if (isset($je['']) || !in_array(true, $je, true)) continue;
            if ($o = array_map('strval', array_keys(array_filter($je, static fn(?bool $w): bool => $w !== true)))) $aus['qualifikationen_ohne'][$id] = $o;
            if ($o = array_map('strval', array_keys($je, null, true))) $aus['qualifikationen_ungewiss'][$id] = $o;
        }
        // Verträge, an denen kein Arzt der Praxis teilnimmt: Dort vertritt sie auch niemanden
        if ($o = array_values(array_filter(Einst::vertraege(), static fn(string $v): bool => !self::jemand($s, $v, $tag)))) $aus['vertrag_ohne'] = $o;
        return $aus;
    }

    /** Antworten auf die Fragen der Zuschläge, wie sie in diesem Quartal gelten; ohne Antwort fehlt der Eintrag. Weicht ein Vertrag ab, steht er extra („psycho.TK_HZV“); ist einer noch offen, stehen alle anderen einzeln. @return array<string, bool|float|string> */
    public static function angaben(string $q): array {
        $s = self::stand(); $aus = $je = $summe = $offen = [];
        foreach (self::liste() as $id => $x) {
            if (($f = $x['kv']['angabe'] ?? '') !== '' && self::kvBekannt($s, $id)) $aus[$f] = array_filter(self::eintraege($s, $id), static fn(array $y): bool => isset($y['kv']) && self::zaehlt($y['kv'], $q, '')) !== [];
            foreach ($x['hzv'] as $v => $m) if ($m['angabe'] !== '') {
                $ja = self::gilt($s, $id, (string)$v, $m, static fn(array $z): bool => self::zaehlt($z, $q, $m['ab']), Quartal::ende($q));
                if ($m['zaehlt'] !== null) { $summe[$m['angabe']] = ($summe[$m['angabe']] ?? 0.0) + ($ja === true ? $m['zaehlt'] : 0.0); $offen[$m['angabe']] = ($offen[$m['angabe']] ?? false) || $ja === null; }
                else $je[$m['angabe']][(string)$v] = $ja;
            }
        }
        foreach ($je as $f => $l) { $alle = !in_array(null, $l, true); if ($alle) $aus[$f] = in_array(true, $l, true); foreach ($l as $v => $w) if ($w !== null && (!$alle || $w !== $aus[$f])) $aus["$f.$v"] = $w; }
        $art = Regelwerk::hzvAngaben(max($q, Regelwerk::ab('hzv')[0] ?? ''));
        // Eine Summe aus einem Teil der Haken ist zu klein: Solange nicht alles beantwortet ist, geht eine frühere, höhere Zahl vor
        foreach ($summe as $f => $w) {
            $w = round($w, 2); $alt = $offen[$f] && is_numeric($s['frueher'][$f] ?? null) ? (float)$s['frueher'][$f] : null; $a = $art[$f] ?? [];
            if ($offen[$f] && $alt === null && $w < (($a['art'] ?? '') === 'wahl' ? $a['mindestens'] : 0.01)) continue;
            $w = max($w, $alt ?? 0.0); $aus[$f] = ($a['art'] ?? '') === 'wahl' ? (string)(int)$w : $w;
        }
        return $aus;
    }

    // ---- Eintragen
    /** Speichert den Block eines Arztes oder der Praxis. @param array<array-key,mixed> $in name, q[<Kennung>][kv|kinder|hzv|ab|bis|anders|hab|hbis|geraet], q[<Kennung>][v][<Vertrag>][st|ab|bis] (st: '' gemeldet, datum gemeldet mit eigenem Datum, nein, offen), hzv (alle|teil|nein), seit, ende, teil[<Vertrag>][an|seit|ende] */
    public static function speichern(string $wer, array $in): string { return Speicher::schreiben(static fn(): string => self::eintragen($wer, $in)); }
    private static function eintragen(string $wer, array $in): string {
        $s = self::stand(); $liste = self::liste(); $praxis = $wer === self::PRAXIS; $name = ''; $allein = count(self::namentlich($s)) === 1;
        if (!$praxis) {
            $name = trim((string)preg_replace('/\s+/u', ' ', is_string($in['name'] ?? null) ? $in['name'] : ''));
            if ($wer === '') { if (count($s['aerzte']) >= 30) throw new \InvalidArgumentException('Mehr als 30 Ärzte gehen nicht.'); $wer = 'a' . bin2hex(random_bytes(4)); if ($name === '') throw new \InvalidArgumentException('Bitte den Namen des Arztes eintragen.'); } elseif (!isset($s['aerzte'][$wer])) throw new \InvalidArgumentException('Diesen Arzt gibt es nicht mehr. Bitte die Seite neu laden.');
            if (mb_strlen($name) > 60) throw new \InvalidArgumentException('Ein Name darf höchstens 60 Zeichen haben.');
            foreach ($s['aerzte'] as $a => $x) if ((string)$a !== $wer && $name !== '' && $x['name'] === $name) throw new \InvalidArgumentException('Diesen Arzt gibt es schon.');
        }
        $q = $praxis ? $s['praxis'] : ($s['aerzte'][$wer]['q'] ?? []); $roh = is_array($in['q'] ?? null) ? $in['q'] : [];
        // Nur was im Formular stand, wird geändert; Einträge eines gerade abgewählten Vertrags bleiben
        foreach ($liste as $id => $x) if (($x['ebene'] === 'praxis') === $praxis && ($roh !== [] || isset($in['mit_liste']))) {
            $r = is_array($roh[$id] ?? null) ? $roh[$id] : []; $e = $q[$id] ?? []; $tag = static fn(string $n): string => self::tag($r[$n] ?? '', $x['name']); $zeit = static function (string $a, string $b) use ($x): array { if ($a !== '' && $b !== '' && $b < $a) throw new \InvalidArgumentException($x['name'] . ': „gültig bis“ liegt vor „gültig ab“.'); return ['ab' => $a, 'bis' => $b]; };
            $z = $zeit($tag('ab'), $tag('bis')); $h = isset($r['anders']) && isset($r['kv'], $r['hzv']) ? $zeit($tag('hab'), $tag('hbis')) : $z;
            if ($x['kv'] !== null) { unset($e['kv']); if (isset($r['kv'])) $e['kv'] = $z + ($x['kinder'] && isset($r['kinder']) ? ['kinder' => true] : []); }
            if ($x['hzv'] !== []) {
                $alt = $e['hzv'] ?? null; unset($e['hzv']);
                if (isset($r['hzv'])) {
                    $je = []; foreach (array_map('strval', array_keys($x['hzv'])) as $v) {
                        $y = is_array($r['v'][$v] ?? null) ? $r['v'][$v] : []; $st = match ($y['st'] ?? '') { 'nein' => false, 'offen' => null, default => true };
                        $je[$v] = ['st' => $st] + (($y['st'] ?? '') === 'datum' ? $zeit(self::tag($y['ab'] ?? '', $x['name']), self::tag($y['bis'] ?? '', $x['name'])) : $h);
                    }
                    $e['hzv'] = self::packen($je, $alt, $h);
                }
            }
            if ($x['geraet']) { unset($e['geraet']); if (($r['geraet'] ?? '') === 'gemeinschaft') $e['geraet'] = 'gemeinschaft'; }
            if (isset($e['kv']) || isset($e['hzv'])) $q[$id] = $e; else unset($q[$id]);
        }
        if ($praxis) $s['praxis'] = $q; else {
            $s['aerzte'][$wer] = ['name' => $name, 'q' => $q] + ($s['aerzte'][$wer] ?? []); $v = self::vertraege();
            // Kommt ein zweiter Arzt dazu, bleibt es beim ersten, wie es bis dahin galt; die Karte bittet, das zu prüfen
            if ($allein && count(self::namentlich($s)) > 1) foreach (self::namentlich($s) as $a => $x) if ((string)$a !== $wer && ($neu = array_filter($v, static fn(string $w): bool => !isset($x['teil'][$w]) && !in_array($w, $x['nicht'] ?? [], true)))) { $s['aerzte'][$a]['teil'] = ($x['teil'] ?? []) + array_fill_keys($neu, ''); $s['aerzte'][$a]['pruefen'] = true; }
            if ($name !== '' && is_string($in['hzv'] ?? null) && $in['hzv'] !== '') $s['aerzte'][$wer] = self::teilnahmeLesen($s['aerzte'][$wer], $in, $v);
        }
        $s['klaeren'] = array_values(array_filter($s['klaeren'], static fn(string $id): bool => !self::kvBekannt($s, $id)));
        self::setzen(self::ohneNein($s)); return $wer;
    }
    /** Gewählte HZV-Verträge der Praxis. @return list<string> */
    public static function vertraege(): array { return array_map('strval', array_values(Einst::vertraege())); }
    /** @param list<string> $v */
    private static function teilnahmeLesen(array $a, array $in, array $v): array {
        $teil = $bis = []; $l = is_array($in['teil'] ?? null) ? $in['teil'] : []; $tag = static fn(mixed $w): string => self::tag($w, 'Teilnahme an der HZV');
        if ($in['hzv'] === 'alle') { $teil = array_fill_keys($v, $tag($in['seit'] ?? '')); $bis = array_fill_keys($v, $tag($in['ende'] ?? '')); }
        elseif ($in['hzv'] === 'teil') { foreach ($v as $w) if (isset($l[$w]['an'])) { $teil[$w] = $tag($l[$w]['seit'] ?? ''); $bis[$w] = $tag($l[$w]['ende'] ?? ''); } if (!$teil) throw new \InvalidArgumentException('Bitte wenigstens einen HZV-Vertrag anhaken.'); }
        elseif ($in['hzv'] !== 'nein') throw new \InvalidArgumentException('Bitte wählen, ob der Arzt an der HZV teilnimmt.');
        foreach (array_filter($bis) as $w => $x) if ($x < $teil[$w]) throw new \InvalidArgumentException('Teilnahme an der HZV: „bis“ liegt vor „seit“.');
        // Angaben zu gerade abgewählten Verträgen bleiben
        $a['teil_bis'] = array_filter($bis) + array_diff_key($a['teil_bis'] ?? [], array_flip($v)); if (!$a['teil_bis']) unset($a['teil_bis']);
        $a['teil'] = $teil + array_diff_key($a['teil'] ?? [], array_flip($v)); $a['nicht'] = array_values(array_unique([...array_diff($a['nicht'] ?? [], $v), ...array_diff($v, array_map('strval', array_keys($teil)))])); unset($a['pruefen']); return $a;
    }
    /**
     * Stand je Vertrag kurz speichern: der häufigste Fall (überall gleich) braucht nur ein Datum. @param array<string, array{st:?bool, ab:string, bis:string}> $je @param ?array $alt bisheriger Eintrag; was er über gerade abgewählte Verträge sagt, bleibt @param ?array{ab:string, bis:string} $haupt Datum, das für alle gilt; sonst das bisherige oder das früheste
     */
    private static function packen(array $je, ?array $alt, ?array $haupt = null): array {
        $ja = array_filter($je, static fn(array $x): bool => $x['st'] === true); $z = static fn(array $x): array => ['ab' => $x['ab'], 'bis' => $x['bis']];
        if ($haupt === null && $alt !== null && in_array($z($alt), array_map($z, array_values($ja)), true)) $haupt = $z($alt);
        if ($haupt === null) { $l = array_map($z, array_values($ja)); usort($l, static fn(array $a, array $b): int => [$a['ab'], $a['bis'] === '' ? 0 : 1] <=> [$b['ab'], $b['bis'] === '' ? 0 : 1]); $haupt = $l[0] ?? ($alt === null ? ['ab' => '', 'bis' => ''] : $z($alt)); }
        $weg = static fn(array $l): array => array_values(array_filter($l, static fn(string $v): bool => !isset($je[$v]))); $kenn = static fn(array $l): array => array_map('strval', array_keys($l));
        $aus = $haupt + ['ohne' => [...$weg($alt['ohne'] ?? []), ...$kenn(array_filter($je, static fn(array $x): bool => $x['st'] === false))]];
        if ($d = array_map($z, array_filter($ja, static fn(array $x): bool => $z($x) !== $haupt)) + array_diff_key($alt['je'] ?? [], $je)) $aus['je'] = $d;
        if (($alt['sonst'] ?? '') === 'offen' || array_filter($je, static fn(array $x): bool => $x['st'] === null)) $aus += ['sonst' => 'offen', 'ja' => [...$weg($alt['ja'] ?? []), ...$kenn($ja)]];
        return $aus;
    }
    private static function tag(mixed $w, string $name): string {
        $w = is_string($w) ? trim($w) : ''; if ($w === '') return '';
        $t = preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $w, $m) ? sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]) : $w;
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $t, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $t < '1950-01-01' || $t > '2100-12-31') throw new \InvalidArgumentException($name . ': Bitte ein Datum wie 01.04.2026 eintragen.');
        return $t;
    }
    /** Ein Haken hebt ein früheres „nein“ auf */
    private static function ohneNein(array $s): array {
        $s['nein'] = array_values(array_filter(array_unique($s['nein']), static function (string $n) use ($s): bool {
            [$seite, $rest] = explode(':', $n, 2); [$id, $v] = explode('.', $rest, 2) + [1 => ''];
            return !array_filter(self::eintraege($s, $id), static fn(array $e): bool => isset($e[$seite]) && ($seite === 'kv' || ($v === '' ? ($e['hzv']['sonst'] ?? '') !== 'offen' : self::bei($e['hzv'], $v) === true)));
        }));
        return $s;
    }
    public static function entfernen(string $wer): void { Speicher::schreiben(static function () use ($wer): void { $s = self::stand(); if (!isset($s['aerzte'][$wer])) throw new \InvalidArgumentException('Diesen Arzt gibt es nicht mehr.'); unset($s['aerzte'][$wer]); self::setzen($s); BescheidTeile::aufraeumen(); }); }
    /** „Die Liste ist vollständig“: Was keinen Haken hat, hat die Praxis nicht */
    public static function fertig(bool $ja): void { Speicher::schreiben(static function () use ($ja): void { $s = self::stand(); $s['fertig'] = $ja; if ($ja) $s['frueher'] = $s['klaeren'] = []; self::setzen($s); }); }

    /** Antworten von der Seite „Offene Fragen“. Ein Ja steht beim einzigen Arzt, sonst unter „noch keinem Arzt zugeordnet“. Sie gelten nur für die Verträge, die danach fragen, und wenn dort schon etwas steht, nur für die noch offenen. @param array<string,bool> $in Angabe → ja oder nein */
    public static function antworten(array $in): void {
        if (!$in) return; $s = self::stand(); $liste = self::liste(); $heute = Quartal::heute();
        foreach ($in as $f => $ja) foreach ($liste as $id => $x) {
            if (($x['kv']['angabe'] ?? '') === $f) {
                $s['klaeren'] = array_values(array_diff($s['klaeren'], [$id]));
                if (!$ja) { $s['nein'][] = "kv:$id"; $s['praxis'] = self::ohneKv($s['praxis'], $id); foreach ($s['aerzte'] as $a => $y) $s['aerzte'][$a]['q'] = self::ohneKv($y['q'], $id); }
                elseif (!array_filter(self::eintraege($s, $id), static fn(array $e): bool => isset($e['kv']))) $s = self::dazu($s, $x['ebene'], $id, 'kv', ['ab' => '', 'bis' => '']);
            }
            $fragt = array_filter($x['hzv'], static fn(array $m): bool => $m['angabe'] === $f && $m['zaehlt'] === null); if (!$fragt) continue;
            $stand = []; foreach ($fragt as $v => $m) $stand[(string)$v] = self::gilt($s, $id, (string)$v, $m, static fn(array $z): bool => self::am($z, $heute), $heute);
            $um = array_map('strval', array_keys(in_array(null, $stand, true) ? array_filter($stand, static fn(?bool $w): bool => $w === null) : $stand));
            if ($ja) { $um = array_values(array_filter($um, static fn(string $v): bool => $stand[$v] !== true)); if ($um) $s = self::bestaetigen($s, $x['ebene'], $id, array_fill_keys($um, true)); continue; }
            foreach ($um as $v) $s['nein'][] = "hzv:$id.$v";
            $weg = static function (array $q) use ($id, $um): array { if (isset($q[$id]['hzv'])) $q[$id]['hzv'] = self::packen(array_fill_keys($um, ['st' => false, 'ab' => '', 'bis' => '']), $q[$id]['hzv'], self::zeit($q[$id]['hzv'], '')); return $q; };
            $s['praxis'] = $weg($s['praxis']); foreach ($s['aerzte'] as $a => $y) $s['aerzte'][$a]['q'] = $weg($y['q']);
        }
        self::setzen(self::ohneNein($s));
    }
    private static function ohneKv(array $q, string $id): array { unset($q[$id]['kv']); if (isset($q[$id]) && !isset($q[$id]['hzv'])) unset($q[$id]); return $q; }
    /** Gemeldet oder nicht bei genau diesen Verträgen, über die anderen ist nichts bekannt. @param array<string,bool> $um */
    private static function bestaetigen(array $s, string $ebene, string $id, array $um): array {
        $wer = self::ziel($s, $ebene); $q = $wer === self::PRAXIS ? $s['praxis'] : ($s['aerzte'][$wer]['q'] ?? []); $z = ['ab' => '', 'bis' => ''];
        $q[$id]['hzv'] = self::packen(array_map(static fn(bool $w): array => ['st' => $w] + $z, $um), $q[$id]['hzv'] ?? ['sonst' => 'offen'] + $z);
        if ($wer === self::PRAXIS) $s['praxis'] = $q; else $s['aerzte'][$wer] = ['q' => $q] + ($s['aerzte'][$wer] ?? ['name' => '']); return $s;
    }
    /** Wohin eine Antwort ohne Namen gehört: Praxis, einziger Arzt oder „noch keinem Arzt zugeordnet“ */
    private static function ziel(array $s, string $ebene): string {
        if ($ebene === 'praxis') return self::PRAXIS; if (count($s['aerzte']) === 1) return (string)array_key_first($s['aerzte']);
        foreach ($s['aerzte'] as $a => $x) if ($x['name'] === '') return (string)$a;
        return isset($s['aerzte']['offen']) ? 'a' . bin2hex(random_bytes(4)) : 'offen';
    }
    private static function dazu(array $s, string $ebene, string $id, string $seite, array $z): array {
        $a = self::ziel($s, $ebene); if ($a === self::PRAXIS) { $s['praxis'][$id][$seite] = $z; return $s; }
        $s['aerzte'][$a] ??= ['name' => '', 'q' => []]; $s['aerzte'][$a]['q'][$id][$seite] = $z; return $s;
    }
    public static function name(string $wer, ?array $s = null): string { return $wer === self::PRAXIS ? 'Praxis' : ((($s ?? self::stand())['aerzte'][$wer]['name'] ?? '') ?: 'Noch keinem Arzt zugeordnet'); }

    // ---- Aus den Abrechnungsnachweisen
    /**
     * Was die neuesten Nachweise je Vertrag melden: je Qualifikation das früheste Datum und die Verträge, bei denen sie fehlt. Fehlendes ist nie ein Nein.
     * Haben mehrere Ärzte eigene Nachweise, gelten die Merkmale nur für den Arzt, dem der Nachweis gehört ($arzt); die der Praxis kommen aus allen des neuesten Quartals. „offen“: Zahl der Ärzte, zu deren Nachweisen noch kein Name gewählt ist.
     * @return array{quartal:string, mehrere:bool, offen:int, von:array<string,string>, arzt:array<string,array>, partner:array<string,array>, praxis:array<string,array>} Kennung → {ab, bis, bei:[kurz], ohne:{Vertrag: kurz}, geraet:string, je:{Vertrag: {st, ab, bis}}}
     */
    public static function nachweise(string $arzt = ''): array {
        $mehr = BescheidTeile::mehrere('hzv'); $stand = $ohne = []; $aus = ['quartal' => '', 'mehrere' => $mehr, 'offen' => 0, 'von' => [], 'arzt' => [], 'partner' => [], 'praxis' => []]; $liste = self::liste(); $neu = $roh = [];
        foreach (Bescheid::bestand() as $q => $l) foreach ($l as $alle) if ($alle['art'] === 'hzv') foreach (Bescheid::teile($alle) as $b) if (isset($b['daten']['qm'])) {
            $k = $b['vertrag'] . ($mehr ? '|' . $b['stelle'] : ''); if (!isset($neu[$k]) || (string)$q > $neu[$k][1]) $neu[$k] = [$b['vertrag'], (string)$q, $b['daten']['qm'], $mehr ? BescheidTeile::arzt((string)$b['stelle']) : $arzt]; $stand[$b['vertrag']] = max($stand[$b['vertrag']] ?? '', (string)$q);
            if ($mehr && $neu[$k][3] === '') $ohne[$b['stelle']] = true;
        }
        $aus['offen'] = count($ohne);
        foreach ($neu as [$v, $q, $qm, $von]) foreach ($qm as [$id, $wer, $ab, $bis, $w]) if ((!$mehr || (($liste[$id]['ebene'] ?? '') === 'praxis' ? $q === $stand[$v] : $wer !== 'partner' && $von !== '' && $von === $arzt)) && isset($liste[$id]['hzv'][$w = $w === '' ? (string)$v : $w])) {
            $aus['quartal'] = max($aus['quartal'], $q); if ($w === (string)$v) $aus['von'][$w] = $liste[$id]['hzv'][$w]['kurz']; $art = $liste[$id]['ebene'] === 'praxis' ? 'praxis' : ($wer === 'partner' ? 'partner' : 'arzt'); $da = $ab !== '' && ($bis === '' || $bis >= Quartal::ende($q));
            $x = $roh[$art][$id][$w] ?? null; if ($x === null || ($da && ($x === false || $x['geraet'] !== '' && $wer !== 'geraet'))) $roh[$art][$id][$w] = $da ? ['ab' => $ab, 'bis' => $bis, 'geraet' => $wer === 'geraet' ? 'gemeinschaft' : ''] : false;
        }
        foreach ($roh as $art => $l) foreach ($l as $id => $je) {
            $da = array_filter($je); if (!$da) continue; $kurz = static fn(array $v): array => array_combine($v, array_map(static fn(string $w): string => $liste[$id]['hzv'][$w]['kurz'], $v)); $bis = array_column($da, 'bis');
            $aus[$art][$id] = ['ab' => min(array_column($da, 'ab')), 'bis' => in_array('', $bis, true) ? '' : max($bis), 'bei' => array_values($kurz(array_map('strval', array_keys($da)))), 'ohne' => $kurz(array_map('strval', array_keys(array_diff_key($je, $da)))), 'geraet' => in_array('', array_column($da, 'geraet'), true) ? '' : 'gemeinschaft',
                'je' => array_map(static fn(array|false $y): array => $y === false ? ['st' => false, 'ab' => '', 'bis' => ''] : ['st' => true, 'ab' => $y['ab'], 'bis' => $y['bis']], $je)];
        }
        return $aus;
    }
    /**
     * Unterschiede zwischen den Nachweisen und dem, was eingetragen ist, für die gewählten Ärzte. @return list<array{id:string, wer:string, q:string, name:string, alt:?array, neu:array, kurz:array<string,string>, wahl:bool, bei:list<string>, ohne:list<string>, gegen:list<string>, kv:bool}>
     * gegen: Verträge, bei denen etwas anderes eingetragen ist; dann ist nichts vorgewählt
     * kv: Die KV führt dieselbe Leistung und dort steht nichts – nur ein Hinweis, der Haken der KV wird nie aus einem HZV-Nachweis gesetzt
     */
    public static function vorschlaege(string $arzt, string $partner = ''): array {
        $n = self::nachweise($arzt); $s = self::stand(); $liste = self::liste(); $aus = [];
        foreach (['arzt' => $arzt, 'partner' => $partner, 'praxis' => self::PRAXIS] as $art => $wer) if ($wer !== '') foreach ($n[$art] as $id => $x) {
            $e = $wer === self::PRAXIS ? $s['praxis'][$id] ?? [] : $s['aerzte'][$wer]['q'][$id] ?? []; $alt = $e['hzv'] ?? null; $kurz = array_map(static fn(array $m): string => $m['kurz'], $liste[$id]['hzv']); $vorher = [];
            foreach (array_keys($kurz) as $v) $vorher[$v] = ['st' => $alt === null ? null : self::bei($alt, (string)$v)] + ($alt === null ? ['ab' => '', 'bis' => ''] : self::zeit($alt, (string)$v));
            // Nur Verträge mit eingelesenem Nachweis ändern sich; über alle anderen sagt er nichts
            $anders = array_filter($x['je'], static fn(array $y, int|string $v): bool => $y['st'] !== $vorher[$v]['st'] || ($y['st'] === true && [$y['ab'], $y['bis']] !== [$vorher[$v]['ab'], $vorher[$v]['bis']]), ARRAY_FILTER_USE_BOTH); if (!$anders) continue;
            $gegen = array_filter($anders, static fn(array $y, int|string $v): bool => $vorher[$v]['st'] !== null || ($y['st'] === true && self::nein(['fertig' => false] + $s, 'hzv', $id, (string)$v)), ARRAY_FILTER_USE_BOTH);
            $aus[] = ['id' => "$wer:$id", 'wer' => $wer, 'q' => $id, 'name' => $liste[$id]['name'], 'alt' => $alt, 'neu' => self::packen(array_replace($vorher, $x['je']), $alt ?? ['ab' => '', 'bis' => '', 'sonst' => 'offen']) + ['geraet' => $x['geraet']], 'kurz' => $kurz,
                'wahl' => !$gegen && in_array(true, array_column($anders, 'st'), true), 'bei' => $x['bei'], 'ohne' => array_values($x['ohne']), 'gegen' => array_values(array_intersect_key($kurz, $gegen)), 'kv' => $liste[$id]['kv'] !== null && !self::kv($s, $id, Quartal::heute())];
        }
        return $aus;
    }
    /** @param list<string> $ids angehakte Vorschläge @param array<string,string> $gesehen Vorschlag → Prüfwert, damit nichts übernommen wird, was so nicht auf der Seite stand */
    public static function uebernehmen(string $arzt, string $partner, array $ids, array $gesehen): int {
        if (!$ids) throw new \InvalidArgumentException('Es ist nichts angehakt.');
        return Speicher::schreiben(static function () use ($arzt, $partner, $ids, $gesehen): int {
            $l = array_column(self::vorschlaege($arzt, $partner), null, 'id'); $s = self::stand();
            foreach (array_unique($ids) as $i) {
                if (!isset($l[$i]) || self::pruefwert($l[$i]) !== ($gesehen[$i] ?? '')) throw new \InvalidArgumentException('Die Vorschläge haben sich inzwischen geändert. Bitte noch einmal ansehen.');
                $x = $l[$i]; $z = array_diff_key($x['neu'], ['geraet' => 1]); if ($x['wer'] !== self::PRAXIS && !isset($s['aerzte'][$x['wer']])) throw new \InvalidArgumentException('Diesen Arzt gibt es nicht mehr.');
                $e = $x['wer'] === self::PRAXIS ? $s['praxis'][$x['q']] ?? [] : $s['aerzte'][$x['wer']]['q'][$x['q']] ?? []; $e['hzv'] = $z; if ($x['neu']['geraet'] !== '') $e['geraet'] = $x['neu']['geraet'];
                if ($x['wer'] === self::PRAXIS) $s['praxis'][$x['q']] = $e; else $s['aerzte'][$x['wer']]['q'][$x['q']] = $e;
            }
            self::setzen(self::ohneNein($s)); return count(array_unique($ids));
        });
    }
    public static function pruefwert(array $x): string { return substr(hash('sha256', (string)json_encode([$x['id'], $x['alt'], $x['neu']])), 0, 16); }
}
