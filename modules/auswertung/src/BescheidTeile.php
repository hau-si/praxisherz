<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Mehrere Bescheide zum selben Quartal: je teilnehmender Arzt ein Abrechnungsnachweis der HÄVG, je Betriebsstätte ein Honorarbescheid und eine Richtigstellungsmitteilung der KV. Sie zählen zusammen.
 * Unterschieden werden sie nach der HÄVG-ID (sonst LANR) bzw. der Betriebsstättennummer im Kopf. Gespeichert wird davon nur ein Prüfwert mit eigenem Schlüssel („stelle“), nie die Nummer und nie der Name aus dem Bescheid.
 * Welcher Arzt aus „Ärzte und Qualifikationen“ dazu gehört, steht als Kennung in Einst „bescheide.teile“: Seite (hzv, kv) → Prüfwert → {nr, arzt, lanr und haevg als weitere Prüfwerte desselben Arztes}. Wer nur Bescheide eines Arztes hat, sieht davon nichts.
 */
final class BescheidTeile {
    private const ZWECK = 'bescheide', SCHLUESSEL = 'bescheide.schluessel', LISTE = 'bescheide.teile';
    private const TITEL = ['dr', 'med', 'dres', 'prof', 'priv', 'doz', 'dipl', 'habil', 'univ', 'herr', 'herrn', 'frau', 'dent', 'rer', 'nat', 'phil', 'dott', 'mudr'];
    public static function seite(string $art): string { return $art === 'hzv' ? 'hzv' : 'kv'; }

    // ---- Beim Lesen: nur im Arbeitsspeicher
    /** Prüfwerte des Arztes aus dem Kopf eines Nachweises. @return array{stelle:string, haevg:string, lanr:string} stelle: HÄVG-ID, sonst LANR; '' = keine oder keine eindeutige Nummer */
    public static function ausHzv(string $text): array {
        $l = []; foreach (['haevg' => '/HÄVG-ID:\h*(\d{4,10})\b/u', 'lanr' => '/LANR:\h*(\d{7})\d{2}\b/u'] as $art => $muster) $l[$art] = preg_match_all($muster, $text, $m) ? self::pruefwert($art, $m[1]) : null;      // die letzten zwei Ziffern der LANR sind die Fachgruppe
        $stelle = $l['haevg'] ?? $l['lanr'] ?? ''; return ['stelle' => $stelle, 'haevg' => (string)$l['haevg'], 'lanr' => $stelle === '' ? '' : (string)$l['lanr']];
    }
    /** Prüfwerte zu einer Stelle: HÄVG-ID und LANR, '' = noch auf keinem Nachweis gestanden. @return array{0:string, 1:string} */
    private static function nummern(string $s): array { $x = self::liste('hzv')[$s] ?? []; $lanr = $x['lanr'] ?? ''; return [$lanr === $s ? $x['haevg'] ?? '' : $s, $lanr]; }
    /** Lässt sich nicht sagen, ob es derselbe Arzt ist? So ist es, wenn auf einem jede Nummer fehlt oder der eine nur die HÄVG-ID und der andere nur die LANR nennt */
    public static function unklar(string $s, string $haevg, string $lanr): bool { if ($s === '') return true; [$h, $l] = self::nummern($s); return ($h === '' || $haevg === '') && ($l === '' || $lanr === ''); }
    public static function unklarZu(string $a, string $b): bool { return $b === '' || self::unklar($a, ...self::nummern($b)); }
    /** Kennen wir von beiden die LANR und sind es zwei? Dann sind es sicher zwei Ärzte */
    public static function andereLanr(string $s, string $lanr): bool { $l = $s === '' ? '' : self::nummern($s)[1]; return $l !== '' && $lanr !== '' && $l !== $lanr; }
    /** Unter welcher Stelle steht dieser Arzt schon? Zeigt ein Nachweis mit beiden Nummern, dass zwei Stellen derselbe Arzt sind, werden sie eine. */
    public static function finden(string $haevg, string $lanr): string {
        $h = $l = []; foreach (self::liste('hzv') as $s => $x) if ($haevg !== '' && in_array($haevg, [self::nummern($s)[0], $x['haevg'] ?? ''], true)) $h[] = $s; elseif ($lanr !== '' && self::nummern($s)[1] === $lanr) $l[] = $s;
        $l = [...$h, ...$l]; if (!$l) return $haevg !== '' ? $haevg : $lanr; $ziel = array_shift($l);
        foreach ($l as $weg) if (self::unklarZu($ziel, $weg)) self::vereinen($ziel, $weg);
        return $ziel;
    }
    private static function vereinen(string $ziel, string $weg): void {
        $l = self::liste('hzv'); [$h, $n] = self::nummern($weg); if ($l[$ziel]['arzt'] === '') $l[$ziel]['arzt'] = $l[$weg]['arzt']; if ($n !== '') $l[$ziel]['lanr'] ??= $n; if ($h !== '') $l[$ziel]['haevg'] ??= $h; unset($l[$weg]); self::setzen('hzv', $l);
        Speicher::tun("UPDATE OR IGNORE bescheide SET stelle = ? WHERE stelle = ? AND art = 'hzv'", [$ziel, $weg]);
        foreach (array_column(Speicher::zeilen("SELECT DISTINCT quelle FROM nachmelden WHERE quelle LIKE '%.' || ?", [$weg]), 'quelle') as $x) Nachmelden::umziehen((string)$x, substr((string)$x, 0, -strlen($weg)) . $ziel);
    }
    /** Prüfwert der Betriebsstätte aus den Seitenköpfen eines Bescheids der KV */
    public static function ausKv(string $kopf): string { return preg_match_all('/Betriebsstättennummer:?\h+(\d{9})\b/u', $kopf, $m) ? self::pruefwert('bsnr', $m[1]) : ''; }
    /** 16 Buchstaben, damit aus einem Prüfwert nie eine Zahl wird. @param list<string> $nummern alle Fundstellen; verschiedene = nicht zu entscheiden */
    private static function pruefwert(string $art, array $nummern): string {
        $l = array_unique(array_map(static fn(string $n): string => ltrim($n, '0'), $nummern)); if (count($l) !== 1 || ($n = reset($l)) === '') return '';
        try { return strtr(substr(hash_hmac('sha256', "$art:$n", self::schluessel()), 0, 16), '0123456789', 'ghijklmnop'); }
        catch (\RuntimeException) { error_log('Auswertung: Schlüssel für Bescheide nicht lesbar'); return ''; }
    }
    private static function schluessel(): string {
        $k = aw_modul(); $s = Einst::lesen(self::SCHLUESSEL);
        if (!is_string($s)) $s = Speicher::schreiben(static function () use ($k): string { $s = Einst::lesen(self::SCHLUESSEL); if (!is_string($s)) Einst::setzen(self::SCHLUESSEL, $s = $k->verschluesseln(bin2hex(random_bytes(32)), self::ZWECK)); return $s; });
        return $k->entschluesseln($s, self::ZWECK);
    }
    /** @return list<string> Wörter eines Namens ohne Titel */
    private static function worte(string $t): array {
        $l = preg_split('/[^a-z]+/', (string)preg_replace('/[^a-z ,.\-\/]/', '', strtr(mb_strtolower($t), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'ć' => 'c', 'č' => 'c', 'š' => 's', 'ž' => 'z']))) ?: [];
        return array_values(array_unique(array_filter($l, static fn(string $w): bool => strlen($w) > 1 && !in_array($w, self::TITEL, true))));
    }
    /** Wem gehört der Nachweis? Kennung des einzigen Arztes aus „Ärzte und Qualifikationen“, dessen Vor- und Nachname in der Anschrift oder im Stammdatenblatt steht; sonst '' */
    public static function arztIm(string $text): string {
        $da = []; if (preg_match_all('/^\s*Vorname, Name:\s+(\S.*?)(?:\s{3,}|\s+HÄVG-ID|$)/mu', $text, $m)) $da = $m[1]; elseif (preg_match('/^\s*(?:Herrn?|Frau)\b[^\n]*\n\s*(\S.*?)(?:\s{3,}|$)/mu', $text, $m)) $da = [$m[1]];
        $worte = self::worte(implode(' ', array_unique($da))); $aus = [];
        foreach (self::aerzte() as $a => $name) if (count($n = self::worte($name)) > 1 && !array_diff($n, $worte)) $aus[] = (string)$a;
        return count($aus) === 1 ? $aus[0] : '';
    }

    // ---- Wer ist es?
    /** @return array<string,string> Ärzte aus „Ärzte und Qualifikationen“: Kennung → Name */
    public static function aerzte(): array { return array_filter(array_map(static fn(array $a): string => $a['name'], Qualifikationen::stand()['aerzte']), static fn(string $n): bool => $n !== ''); }
    /** @return array<string, array{nr:int, arzt:string, lanr?:string}> */
    private static function liste(string $seite): array { return Einst::lesen(self::LISTE, [])[$seite] ?? []; }
    private static function setzen(string $seite, array $l): void { Einst::setzen(self::LISTE, [$seite => $l] + Einst::lesen(self::LISTE, [])); }
    /** Stellen, zu denen gerade ein Bescheid da ist. @return array<string, mixed> */
    private static function da(): array { return array_flip(array_column(Speicher::zeilen('SELECT DISTINCT stelle FROM bescheide'), 'stelle')); }
    /** Neuer Prüfwert bekommt die nächste Nummer. Ein erkannter Arzt gilt nur, solange niemand gewählt hat und er nicht schon zu einem anderen gehört. */
    public static function merken(string $seite, string $stelle, string $arzt = '', string $haevg = '', string $lanr = ''): void {
        if ($stelle === '') return; $l = self::liste($seite); $alt = $l[$stelle] ?? null; $l[$stelle] ??= ['nr' => max([0, ...array_column($l, 'nr')]) + 1, 'arzt' => ''];
        if (self::arzt($stelle) === '' && $arzt !== '' && !in_array($arzt, array_column(array_intersect_key($l, self::da()), 'arzt'), true)) { $l = array_filter($l, static fn(array $x): bool => $x['arzt'] !== $arzt); $l[$stelle]['arzt'] = $arzt; }
        if ($lanr !== '') $l[$stelle]['lanr'] ??= $lanr; if ($haevg !== '' && $haevg !== $stelle) $l[$stelle]['haevg'] = $haevg;
        if ($l[$stelle] !== $alt) self::setzen($seite, $l);
    }
    /** Die Praxis wählt, wessen Nachweis es ist; '' = keiner */
    public static function waehlen(string $stelle, string $arzt): void { Speicher::schreiben(static fn() => self::zuordnen($stelle, $arzt)); }
    private static function zuordnen(string $stelle, string $arzt): void {
        $l = self::liste('hzv'); if (!isset($l[$stelle])) throw new \InvalidArgumentException('Diesen Nachweis gibt es nicht mehr. Bitte die Seite neu laden.');
        if ($arzt !== '' && !isset(self::aerzte()[$arzt])) throw new \InvalidArgumentException('Bitte einen Arzt aus der Liste wählen.');
        $da = self::da(); foreach ($l as $s => $x) if ($arzt !== '' && $s !== $stelle && $x['arzt'] === $arzt) if (!isset($da[$s])) unset($l[$s]); else throw new \InvalidArgumentException('Zu diesem Arzt gehört schon ein anderer Nachweis. Bitte dort zuerst ändern.');
        $l[$stelle]['arzt'] = $arzt; self::setzen('hzv', $l);
    }
    /** Kennung des Arztes zu einem Nachweis; '' = nicht bekannt */
    public static function arzt(string $stelle): string { $a = self::liste('hzv')[$stelle]['arzt'] ?? ''; return isset(self::aerzte()[$a]) ? $a : ''; }
    /** Gibt es nur Nachweise eines Arztes und ist er bekannt: seine Kennung */
    public static function einziger(): string { $l = array_keys(array_intersect_key(self::liste('hzv'), self::da())); return count($l) === 1 ? self::arzt((string)$l[0]) : ''; }
    /** „Dr. Erika Beispiel“, „2. Arzt“, „1. Betriebsstätte“; '' = nicht bekannt */
    public static function name(string $seite, string $stelle): string {
        if (($a = $seite === 'hzv' ? self::arzt($stelle) : '') !== '') return self::aerzte()[$a]; $nr = self::liste($seite)[$stelle]['nr'] ?? 0;
        return $nr === 0 ? '' : $nr . ($seite === 'hzv' ? '. Arzt' : '. Betriebsstätte');
    }
    /** Dasselbe ohne Namen, für alle ohne das Recht „Zahlen je Arzt sehen“ */
    public static function nummer(string $stelle): string { $nr = self::liste('hzv')[$stelle]['nr'] ?? 0; return $nr === 0 ? '' : $nr . '. Nachweis'; }
    /** Gibt es Bescheide von mehr als einem Arzt bzw. einer Betriebsstätte? Nur dann zeigt sich davon etwas */
    public static function mehrere(string $seite): bool { return Speicher::zahl("SELECT COUNT(DISTINCT stelle) FROM bescheide WHERE stelle <> '' AND (art = 'hzv') = CAST(? AS INTEGER)", [$seite === 'hzv' ? 1 : 0]) > 1; }
    /** Aus wessen Bescheid stammt eine Aufgabe? '' = eindeutig oder nicht mehr da. @param string $quelle Bescheid::quelle() */
    public static function zurQuelle(string $quelle, bool $name = true): string { [$v, , $s] = explode('.', $quelle) + ['', '', '']; $seite = $v === 'kv' ? 'kv' : 'hzv'; return $s !== '' && self::mehrere($seite) ? ($name || $seite === 'kv' ? self::name($seite, $s) : self::nummer($s)) : ''; }
    /** Zu gelöschten Bescheiden bleibt nur stehen, welchem Arzt der Praxis sie gehören: Nach „löschen und neu einlesen“ soll niemand noch einmal wählen müssen. Ohne den Arzt geht auch der Prüfwert. */
    public static function aufraeumen(): void { Speicher::schreiben(self::ohneAlte(...)); }
    private static function ohneAlte(): void {
        $da = self::da(); foreach (['hzv', 'kv'] as $n) { $l = self::liste($n); $neu = array_filter($l, static fn(string $s): bool => isset($da[$s]) || ($n === 'hzv' && self::arzt($s) !== ''), ARRAY_FILTER_USE_KEY); if ($neu !== $l) self::setzen($n, $neu); }
    }

    // ---- Fehlt vermutlich einer?
    /** Zahlen eines Bescheids zum Weiterrechnen: Fehlt vermutlich der Nachweis eines weiteren Arztes, steht „mehrere“ in den Hinweisen. @return array<string,mixed> */
    public static function daten(array $b): array {
        $d = $b['daten']; if (!in_array('mehrere', $d['hinweise'], true) && (in_array('ohne', $d['hinweise'], true) || self::fehlt($b) !== null)) $d['hinweise'][] = 'mehrere';
        return $d;
    }
    /**
     * Ärzte, die laut „Ärzte und Qualifikationen“ an diesem Vertrag teilnehmen, von denen für das Quartal aber kein Nachweis da ist. Es zählt nur, wer das ganze Quartal dabei war. Offene Teilnahme zählt nicht mit.
     * @param array<string,mixed> $b Eintrag aus Bescheid::bestand() @return ?list<string> Namen; leere Liste = einer fehlt, welcher ist nicht bekannt; null = keiner
     */
    public static function fehlt(array $b): ?array {
        $s = Qualifikationen::stand(); $tag = Quartal::beginn((string)$b['quartal']); $ende = Quartal::ende((string)$b['quartal']); $da = $offen = []; $l = self::aerzte(); if ($b['art'] !== 'hzv' || count($l) < 2) return null;
        foreach ($l as $a => $_) { $t = Qualifikationen::teilnahme($s, (string)$a, (string)$b['vertrag']); if ($t === null || $t === false || $t > $tag || (($bis = Qualifikationen::teilnahmeBis($s, (string)$a, (string)$b['vertrag'])) !== '' && $bis < $ende)) unset($l[$a]); }
        foreach (Bescheid::teile($b) as $t) if (($a = self::arzt((string)$t['stelle'])) !== '') $da[$a] = true; else $offen[] = $t;
        $l = array_diff_key($l, $da); if (count($l) <= count($offen)) return null;
        return $offen ? [] : array_values($l);
    }

    // ---- Zusammenzählen
    /**
     * Aus mehreren Bescheiden einen: Beträge und Anzahlen addiert, Preise, Quoten und Obergrenzen nie; nennen zwei verschiedene, steht dort nichts. „teile“ = die einzelnen. @param list<array<string,mixed>> $l Zeilen von bescheide, daten ausgepackt @return array<string,mixed>
     */
    public static function zusammen(array $l): array {
        $nr = self::liste(self::seite($l[0]['art'])); usort($l, static fn(array $a, array $b): int => ($nr[$a['stelle']]['nr'] ?? 0) <=> ($nr[$b['stelle']]['nr'] ?? 0));
        $d = array_column($l, 'daten'); $daten = match ($l[0]['art']) { 'hzv' => self::hzv($d, (string)$l[0]['quartal']), 'honorar' => self::honorar($d), 'richtig' => self::richtig($d), default => self::napa($d) };
        return ['stelle' => '', 'datum' => max(array_column($l, 'datum')), 'zeit' => max(array_column($l, 'zeit')), 'daten' => ['fehler' => self::alle($d, 'fehler'), 'hinweise' => self::alle($d, 'hinweise')] + $daten, 'teile' => $l] + $l[0];
    }
    private static function alle(array $d, string $n): array { return array_values(array_unique(array_merge(...array_column($d, $n)))); }
    /** Verkettete Listen */
    private static function hinter(array $d, string $n): array { return array_merge(...array_map(static fn(array $x): array => $x[$n] ?? [], $d)); }
    /** Fehlt eine Zahl, fehlt auch die Summe */
    private static function summe(array $w): ?int { return in_array(null, $w, true) ? null : array_sum($w); }
    /** Preise, Quoten, Grenzen: nur wenn alle, die etwas nennen, dasselbe nennen */
    private static function gleich(array $w): mixed { $w = array_values(array_unique(array_filter($w, static fn(mixed $x): bool => $x !== null), SORT_REGULAR)); return count($w) === 1 ? $w[0] : null; }
    /** Zahlen je Schlüssel addieren. @param list<array<array-key,int>> $l */
    private static function je(array $l): array { $aus = []; foreach ($l as $x) foreach ($x as $k => $n) $aus[$k] = ($aus[$k] ?? 0) + $n; return $aus; }
    /** Reihen fester Länge je Schlüssel addieren. @param list<array<array-key,list<?int>>> $l */
    private static function reihen(array $l): array { $aus = []; foreach ($l as $x) foreach ($x as $k => $r) $aus[$k] = isset($aus[$k]) ? array_map(static fn(?int $a, ?int $b): ?int => $a === null || $b === null ? null : $a + $b, $aus[$k], $r) : $r; return $aus; }

    private static function hzv(array $d, string $q): array {
        $b = array_column($d, 'buchung'); $bu = ['kuerzung_frueher' => self::je(array_column($b, 'kuerzung_frueher')), 'satz' => self::gleich(array_column($b, 'satz')), 'gesamt' => self::summe(array_column($b, 'gesamt'))];
        foreach (['leistung', 'impfung', 'vk', 'abschlag', 'kuerzung', 'offen', 'schluss', 'unbekannt'] as $n) $bu[$n] = array_sum(array_column($b, $n));
        // Ein Quartal, das nicht jeder Nachweis nennt, wäre nur ein Teil
        $faelle = self::reihen(array_column($d, 'faelle')); foreach ($d as $x) $faelle = array_intersect_key($faelle, $x['faelle']);
        $kassen = []; foreach ($d as $x) foreach ($x['obergrenzen'] ?? [] as $k => $c) $kassen[$k][] = $c;
        $rest = []; foreach (self::hinter($d, 'unbekannt') as $u) { $k = $u['art'] . '|' . $u['q']; if (isset($rest[$k])) { $rest[$k]['n'] += $u['n']; $rest[$k]['betrag'] += $u['betrag']; } else $rest[$k] = $u; }
        return ['buchung' => $bu, 'obergrenze' => self::gleich(array_column($d, 'obergrenze')), 'obergrenzen' => array_filter(array_map(self::gleich(...), $kassen), static fn(?int $c): bool => $c !== null), 'zeilen' => self::hinter($d, 'zeilen'), 'unbekannt' => array_values($rest),
            'summen' => self::je(array_column($d, 'summen')), 'faelle' => $faelle, 'verah' => ($v = array_filter(array_column($d, 'verah'), 'is_int')) ? max($v) : null, 'listen' => [], 'qm' => []];      // VERAH-Stellen gehören der Betriebsstätte, jeder Nachweis nennt dieselben; Listen und Merkmale gehören zu ihrem Nachweis
    }
    private static function honorar(array $d): array {
        $gop = []; foreach ($d as $x) foreach ($x['gop'] as $n => $l) $gop[$n] = [...$gop[$n] ?? [], ...$l];
        $rest = self::reihen(array_column($d, 'unbekannt')); $schluss = self::reihen(array_column($d, 'gop_summen')); $summen = self::reihen(array_column($d, 'summen')); foreach ($d as $x) if (!isset($x['summen']['gesamt'])) $summen = [];
        $mit = self::summe(array_column($d, 'mit_honorar')); $quoten = []; foreach (self::hinter($d, 'quoten') as $x) $quoten[implode('|', $x)] = $x;
        return ['summen' => $summen, 'mit_honorar' => $mit, 'fallwert' => $mit > 0 && isset($summen['gesamt']) ? (int)round($summen['gesamt'][1] / $mit) : null, 'gop' => $gop, 'unbekannt' => $rest, 'gop_summen' => $schluss, 'quoten' => array_values($quoten)];
    }
    /** Jede Betriebsstätte hat ihren eigenen Höchstwert; bezahlt wird je Betriebsstätte, eine gemeinsame Quote gibt es nur, wenn beide gleich sind */
    private static function napa(array $d): array { $aus = ['quote' => self::gleich(array_column($d, 'quote'))]; foreach (['n', 'ebm', 'selektiv', 'hoechst', 'punkte'] as $n) $aus[$n] = array_sum(array_column($d, $n)); return $aus; }
    private static function richtig(array $d): array {
        $je = [];
        foreach (self::hinter($d, 'regeln') as $r) {
            $k = $r['k'] . '|' . $r['art']; if (!isset($je[$k])) { $je[$k] = $r; continue; }
            $x = &$je[$k]; $x['n'] = $x['n'] === null && $r['n'] === null ? null : (int)$x['n'] + (int)$r['n']; $x['s'] = self::summe([$x['s'], $r['s']]); $x['gop'] = self::reihen([$x['gop'], $r['gop']]); ksort($x['gop'], SORT_STRING); $x['hzv'] = $x['hzv'] || $r['hzv']; if ($x['t'] === '') $x['t'] = $r['t']; unset($x);
        }
        return ['regeln' => array_values($je), 'gesamt' => self::summe(array_column($d, 'gesamt')), 'gestrichen' => self::je(array_column($d, 'gestrichen')), 'faelle' => self::je(array_column($d, 'faelle'))];
    }
}
