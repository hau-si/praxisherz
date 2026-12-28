<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was die DMP-Datenstelle laut ihrer Liste weiß, je Arzt und Quartal. Liegt als ein verschlüsselter Eintrag in auswertung.db (wie DmpMerker), braucht deshalb keine neue Fassung der Datenbank und ist in der Datensicherung.
 * „Rückgängig“ nach einer Zuordnung: Name und Geburtsdatum liegen dafür RUECK Sekunden lang verschlüsselt im flüchtigen Ordner, nie in der Datenbank.
 * Gespeichert: Patientennummer, Programm, Art, Tag, Grund, Quartal und Listentag. Nie Versichertennummer, Kasse, PDF oder Text; LANR und BSNR nur als Prüfwert, dazu der Name des Arztes, wie er auf der Liste steht. Name und Geburtsdatum nur von denen, die sich nicht zuordnen ließen, bis jemand sie zuordnet, höchstens OFFEN_TAGE.
 *
 * Aufbau (ausgepackt): s = Schlüssel für Prüfwerte | nr = letzte vergebene Person
 *   l: „Arzt|Quartal“ → {tag, bis, zeit, wer, b: Prüfwerte ihrer Betriebsstätten, z: [[Person, ab, art, Programm, Tag, Grund, erledigt {wer, zeit} | null]], e: [[Person, Programm, Quartal, Tag, Listentag]]}; z = Stand der neuesten Liste, e sammelt sich über alle Listen des Quartals
 *   p: Person → {nr, geb, w?: von Hand zugeordnet, eigener Eintrag auch bei gleicher Nummer} oder, solange nicht zugeordnet, {n, d, zeit, x?} | w: Prüfwert über Name und Geburtsdatum → {nr, geb, wer, zeit}, nr '' = gehört nicht zu uns
 *   a: Arzt (Prüfwert der LANR) → {k: Kürzel in T2med oder '', platz, hand: bool, n: Name auf der Liste} | b: Prüfwerte bekannter Betriebsstätten
 */
final class DatenstelleStand {
    public const OFFEN_TAGE = 30;
    /** So viele Quartale zurück bleiben Listen, wie die Vermerke zum DMP */
    public const QUARTALE = 4;
    public const RUECK = 900;
    /** Ab so vielen Patienten im DMP sagt der Kasten, dass die Liste dieses Arztes fehlt */
    public const FEHLT_AB = 3;
    /** Vorschläge je Person */
    private const VORSCHLAEGE = 4;
    private const NAME = 'dmp.datenstelle';
    private const ZWECK = 'auswertung-datenstelle';
    private const LEER = ['s' => '', 'nr' => 0, 'l' => [], 'p' => [], 'w' => [], 'a' => [], 'b' => []];
    /** Gründe zum Nachreichen, das Wichtigste zuerst */
    public const GRUENDE = ['te', 'ed', '3g', '3f'];

    public static function da(): bool { return Einst::lesen(self::NAME) !== null; }
    private static function roh(\PraxisherzModul $k): array {
        return Merken::je('datenstelle', static function () use ($k): array {
            $w = Einst::lesen(self::NAME); if (!is_string($w)) return self::LEER;
            try { $t = @gzuncompress((string)base64_decode($k->entschluesseln($w, self::ZWECK), true), 32_000_000); return array_replace(self::LEER, (array)json_decode((string)$t, true)); } catch (\RuntimeException) { return self::LEER; }      // Schlüssel passt nicht mehr: wie nie eingelesen
        });
    }
    private static function ablegen(\PraxisherzModul $k, array $d): void {
        // Personen, zu denen nichts mehr dasteht, gehen mit
        $da = []; foreach ($d['l'] as $l) { foreach ($l['z'] as $z) $da[$z[0]] = true; foreach ($l['e'] as $z) $da[$z[0]] = true; } $d['p'] = array_intersect_key($d['p'], $da);
        if (!$d['l'] && !$d['w'] && !$d['a']) { if (self::da()) Einst::weg(self::NAME); return; }
        Einst::setzen(self::NAME, $k->verschluesseln(base64_encode((string)gzcompress(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))), self::ZWECK));
        if (!is_file(Patienten::marke())) @touch(Patienten::marke());      // damit die Pflege aufräumt, auch ohne Hinweise je Patient
    }
    /** Lesen, ändern, schreiben in einem Zug. @param callable(array):array{0:array, 1:mixed} $neu */
    private static function aendern(\PraxisherzModul $k, callable $neu): mixed {
        return Speicher::schreiben(static function () use ($k, $neu): mixed { [$d, $r] = $neu(self::roh($k)); self::ablegen($k, $d); return $r; });
    }

    // ---- Einlesen
    /**
     * PDF lesen und übernehmen; sie bleibt im Arbeitsspeicher. @param bool $fremdOk die Rückfrage nach einer anderen Betriebsstätte ist bejaht
     * @return list<array{art:'datenstelle', vertrag:'', stimmt:true, quartal:string, stand:'neu'|'ersetzt'|'da'|'aelter'|'rueckfrage', arzt:string, stelle:string, tag:string, n:array{erwartet:int, droht:int, eingegangen:int, nachreichen:int}, offen:int, arztname:string, ersetzt?:?array{tag:string, erwartet:int}}>
     *   je Arzt eine; aelter = eine neuere war schon da, nur Eingegangenes kam dazu; rueckfrage = andere Betriebsstätte als bisher oder als auf der vorhandenen Liste desselben Arztes, nichts übernommen (nur diese Listen kommen zurück), noch einmal mit $fremdOk; ersetzt = diese Liste fiele dabei weg; offen = Personen dieser Liste, die noch niemandem zugeordnet sind; stelle = Kennung des Arztes für arztWaehlen()
     */
    public static function einlesen(\PraxisherzModul $k, string $pdf, string $wer, bool $fremdOk = false): array {
        if (strlen($pdf) > Bescheid::MAX) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens 8 MB).');
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Das ist keine PDF-Datei.');
        if (!str_contains(substr($pdf, -2048), '%%EOF')) throw new \InvalidArgumentException('Die PDF-Datei ist nicht vollständig. Bitte noch einmal herunterladen. Es wurde nichts übernommen.');
        return self::uebernehmen($k, Pruefstatistik::text($pdf, 400, 'Bitte die Datei so nehmen, wie Sie sie herunterladen konnten, keinen Scan und kein Foto.'), $wer, $fremdOk);
    }
    /** Dasselbe mit dem Text der PDF: für die gemeinsame Ablage der Bescheide, die ihn schon hat. @return list<array<string,mixed>> */
    public static function uebernehmen(\PraxisherzModul $k, string $text, string $wer, bool $fremdOk = false): array {
        $listen = Datenstelle::lesen($text); $grenze = Quartal::minus(Quartal::laufend(), self::QUARTALE);
        foreach ($listen as $x) if ($x['quartal'] < $grenze) throw new \InvalidArgumentException('Diese Liste ist über ein Jahr alt. Es wurde nichts übernommen.');
        if (!Personen::da()) throw new \InvalidArgumentException('Zum Zuordnen fehlt das Patientenverzeichnis (Praxis → Patienten). Es wurde nichts übernommen.');
        return self::aendern($k, static function (array $d) use ($k, $listen, $wer, $fremdOk): array {
            if ($d['s'] === '') $d['s'] = bin2hex(random_bytes(32)); $aus = [];
            // Alles oder nichts: Erst fragen, dann schreiben
            $kennt = $d['b'] ?: array_column(Speicher::zeilen("SELECT DISTINCT stelle FROM bescheide WHERE art <> 'hzv' AND stelle <> ''"), 'stelle'); $neu = [];
            foreach ($listen as $i => $x) {
                $orte = self::orte($x); $s = BescheidTeile::ausHzv('LANR: ' . $x['lanr'])['lanr']; $alt = $d['l'][$s . '|' . $x['quartal']] ?? null; if ($alt !== null && $x['tag'] < $alt['tag']) $alt = null;      // eine ältere ersetzt nichts
                if ($kennt && array_diff($orte, $kennt) || $orte && ($alt['b'] ?? []) && !array_intersect($orte, $alt['b'])) $neu[] = ['stand' => 'rueckfrage', 'offen' => 0, 'ersetzt' => $alt === null ? null : ['tag' => $alt['tag'], 'erwartet' => count(array_filter($alt['z'], static fn(array $z): bool => $z[1] === 'erwartet'))]] + self::ergebnis($x, '', $d['a'][$s]['k'] ?? '');
            }
            if ($neu && !$fremdOk) return [$d, $neu];
            foreach ($listen as $x) $aus[] = self::eine($k, $d, $x, mb_substr($wer, 0, 80));
            return [$d, $aus];
        });
    }
    /** Prüfwerte der Betriebsstätten einer Liste. @return list<string> */
    private static function orte(array $x): array { return array_values(array_unique(array_filter(array_map(static fn(string $b): string => BescheidTeile::ausKv("Betriebsstättennummer: $b"), $x['bsnr'])))); }
    private static function ergebnis(array $x, string $stelle, string $arzt): array {
        $n = ['erwartet' => 0, 'droht' => 0, 'eingegangen' => 0, 'nachreichen' => 0]; foreach ($x['zeilen'] as $z) { $n[in_array($z['ab'], ['te', 'ed'], true) ? 'nachreichen' : $z['ab']]++; if ($z['grund'] === 'droht') $n['droht']++; }
        return ['art' => 'datenstelle', 'vertrag' => '', 'stimmt' => true, 'quartal' => $x['quartal'], 'arzt' => $arzt, 'arztname' => mb_substr($x['arztname'], 0, 80), 'stelle' => $stelle, 'tag' => $x['tag'], 'n' => $n];
    }
    /** @param array<string,mixed> $d wird ergänzt @param array<string,mixed> $x Datenstelle::lesen */
    private static function eine(\PraxisherzModul $k, array &$d, array $x, string $wer): array {
        $stelle = BescheidTeile::ausHzv('LANR: ' . $x['lanr'])['lanr']; if ($stelle === '') throw new \InvalidArgumentException('Die Arztnummer (LANR) lässt sich nicht verwenden. Es wurde nichts übernommen.');
        $orte = self::orte($x); $d['b'] = array_values(array_unique([...$d['b'], ...$orte]));
        $d['a'][$stelle] ??= ['k' => '', 'platz' => max([0, ...array_column($d['a'], 'platz')]) + 1, 'hand' => false]; if ($x['arztname'] !== '') $d['a'][$stelle]['n'] = mb_substr($x['arztname'], 0, 80); if ($d['a'][$stelle]['k'] === '' && !$d['a'][$stelle]['hand']) $d['a'][$stelle]['k'] = self::arztAus($k, $stelle, $x['arztname'], $d['a']);
        $s = $stelle . '|' . $x['quartal']; $alt = $d['l'][$s] ?? null; $da = self::personen($d, array_map(static fn(array $y): array => isset($y['x']) ? ['x' => "$y[x]|$x[tag]|$stelle"] + $y : $y, $x['zeilen'])); $z = $e = [];
        foreach ($x['zeilen'] as $i => $y) if ($y['ab'] === 'eingegangen') $e[] = [$da[$i], $y['p'], $y['quartal'], $y['tag'], $x['tag']]; else $z[] = [$da[$i], $y['ab'], $y['art'], $y['p'], $y['tag'], $y['grund'], null];
        $aelter = $alt !== null && $x['tag'] < $alt['tag'];
        // „Nachgereicht“ bleibt, solange es dieselbe Liste ist; steht es auf einer neueren noch, fehlt es weiter
        if ($alt !== null && $alt['tag'] === $x['tag']) foreach ($z as $i => $y) foreach ($alt['z'] as $v) if (array_slice($v, 0, 6) === array_slice($y, 0, 6)) $z[$i][6] = $v[6];
        $alleE = self::sammeln($alt['e'] ?? [], $e); $kopf = ['tag' => $x['tag'], 'bis' => $x['bis']];
        $stand = match (true) { $alt === null => 'neu', $aelter => 'aelter', $alt['tag'] === $x['tag'] && $alt['z'] === $z && $alleE === $alt['e'] => 'da', default => 'ersetzt' };
        $d['l'][$s] = ($aelter ? ['e' => $alleE] : ['z' => $z, 'e' => $alleE, 'b' => $orte] + $kopf + ['zeit' => Quartal::jetzt(), 'wer' => $wer]) + ($alt ?? []);
        $offen = count(array_filter(array_unique($da), static fn(int $p): bool => !isset($d['p'][$p]['nr'])));
        return ['stand' => $stand, 'offen' => $offen] + self::ergebnis($x, $stelle, $d['a'][$stelle]['k']);
    }
    /** Eingegangenes je Person, Programm und Quartal einmal, das Neueste gilt. @return list<array> */
    private static function sammeln(array $alt, array $neu): array {
        $je = []; foreach ([...$alt, ...$neu] as $z) { $s = "$z[0]|$z[1]|$z[2]"; if (!isset($je[$s]) || [$z[4], $z[3]] > [$je[$s][4], $je[$s][3]]) $je[$s] = $z; } ksort($je, SORT_STRING); return array_values($je);
    }

    // ---- Wer ist es?
    /** @param array{n:string, d:string, x?:string} $y x = einer von zweien mit gleichem Namen und Geburtsdatum, gilt nur für eine Liste: Wer beim nächsten Mal der erste ist, weiß niemand */
    private static function pruefwert(array $d, array $y): string { return substr(hash_hmac('sha256', implode('|', array_map(Bescheid::norm(...), explode(',', $y['n']))) . '|' . $y['d'] . (isset($y['x']) ? '|' . $y['x'] : ''), (string)$d['s']), 0, 24); }
    /**
     * Zeilen → Personen: zuerst die Wahl von früher, dann das Verzeichnis (genau ein Treffer), sonst offen. Einer von zweien mit gleichem Namen und Geburtsdatum bleibt immer offen. @param list<array<string,mixed>> $zeilen
     * @param bool $frei nur Nummern, die noch niemand hat: Ohne die übrigen Zeilen der Liste fiele nicht auf, dass sie schon dem anderen Namen gehört @return list<int>
     */
    private static function personen(array &$d, array $zeilen, bool $frei = false): array {
        $leute = []; foreach ($zeilen as $y) $leute[self::pruefwert($d, $y)] ??= array_intersect_key($y, ['n' => 1, 'd' => 1, 'x' => 1]);
        try { $nummern = Personen::zuordnen($leute); } catch (\PDOException) { throw new \InvalidArgumentException('Das Patientenverzeichnis lässt sich gerade nicht lesen. Bitte in einer Minute noch einmal. Es wurde nichts übernommen.'); }
        $vergeben = $frei ? array_filter(array_column($d['p'], 'nr', 'nr')) : []; foreach ($leute as $w => $y) if (isset($y['x']) || isset($vergeben[$nummern[$w] ?? ''])) $nummern[$w] = null;
        // Steht hinter einer früher gewählten Nummer jetzt jemand anderes, gilt die Wahl nicht mehr
        $jetzt = Personen::namen(array_column(array_intersect_key($d['w'], $leute), 'nr')); foreach (array_intersect_key($d['w'], $leute) as $w => $x) if ($x['nr'] !== '' && $x['geb'] !== '' && ($jetzt[$x['nr']]['geburt'] ?? $x['geb']) !== $x['geb']) unset($d['w'][$w]);
        $nr = array_filter(array_map(static fn(string $w): ?string => $d['w'][$w]['nr'] ?? $nummern[$w], array_combine(array_keys($leute), array_map(strval(...), array_keys($leute)))), static fn(?string $n): bool => $n !== null && $n !== '');
        $geb = array_map(static fn(array $p): string => $p['geburt'], Personen::namen(array_values($nr))); $je = $hand = $offen = $fremd = [];
        foreach ($d['p'] as $i => $p) if (($p['nr'] ?? '') !== '') { if (isset($p['w'])) $hand[$p['w']] = $i; else $je[$p['nr']] = $i; } elseif (isset($p['n'])) $offen[self::pruefwert($d, $p)] = $i; else $fremd[$p['w'] ?? ''] = $i;
        $id = [];
        foreach ($leute as $w => $y) {
            $w = (string)$w; $n = $nr[$w] ?? ''; $kein = ($d['w'][$w]['nr'] ?? null) === ''; $wahl = isset($d['w'][$w]);
            $i = $n !== '' ? ($wahl ? $hand[$w] ?? null : $je[$n] ?? null) : ($kein ? $fremd[$w] ?? null : $offen[$w] ?? null); if ($i === null) $i = ++$d['nr'];
            if ($n !== '') { $d['p'][$i] = ['nr' => $n, 'geb' => $geb[$n] ?? ''] + ($wahl ? ['w' => $w] : []); if ($wahl) $hand[$w] = $i; else $je[$n] = $i; if (isset($offen[$w])) self::zusammen($d, $offen[$w], $i); }      // stand bisher offen: jetzt gefunden
            elseif ($kein) $d['p'][$i] = ['nr' => '', 'w' => $w]; else $d['p'][$i] ??= $y + ['zeit' => Quartal::jetzt()];
            $id[$w] = $i;
        }
        return array_map(static fn(array $y): int => $id[self::pruefwert($d, $y)], $zeilen);
    }
    /** Zwei Personen sind dieselbe */
    private static function zusammen(array &$d, int $von, int $nach): void {
        if ($von === $nach) return;
        foreach ($d['l'] as $s => $l) { foreach (['z', 'e'] as $n) foreach ($l[$n] as $i => $z) if ($z[0] === $von) $d['l'][$s][$n][$i][0] = $nach; $d['l'][$s]['e'] = self::sammeln($d['l'][$s]['e'], []); }
        unset($d['p'][$von]);
    }
    /** Noch einmal im Verzeichnis nachsehen: Vielleicht steht inzwischen jemand mehr darin. @return int so viele kamen dazu */
    public static function nachziehen(\PraxisherzModul $k): int {
        if (!self::offeneRoh($k)) return 0;
        return self::aendern($k, static function (array $d): array {
            $l = array_filter($d['p'], static fn(array $p): bool => isset($p['n'])); $vor = count($l); $zeilen = array_values($l);
            try { self::personen($d, $zeilen, true); } catch (\InvalidArgumentException) { return [$d, 0]; }
            return [$d, $vor - count(array_filter($d['p'], static fn(array $p): bool => isset($p['n'])))];
        });
    }
    /** @return array<int, array{n:string, d:string, zeit:int}> */
    private static function offeneRoh(\PraxisherzModul $k): array { return self::da() ? array_filter(self::roh($k)['p'], static fn(array $p): bool => isset($p['n'])) : []; }
    /** Für Zähler und Kasten „Bitte zuordnen“ */
    public static function offenZahl(\PraxisherzModul $k): int { return count(self::offeneRoh($k)); }
    /**
     * „Bitte zuordnen“, nach Name. @return list<array{id:int, name:string, geburt:string, seit:int, programme:list<string>, droht:bool, gleich:bool, vorschlaege:list<array{nr:string, name:string, geburt:string, warum:'geburt'|'name'}>}> warum: gleiches Geburtsdatum oder gleicher Name; gleich = auf der Liste stehen zwei mit diesem Namen und Geburtsdatum, die Wahl gilt nur für diese Liste. Nie in Adresse oder Protokoll.
     */
    public static function offene(\PraxisherzModul $k): array {
        $l = self::offeneRoh($k); if (!$l) return []; $d = self::roh($k); $prog = $droht = [];
        foreach ($d['l'] as $x) { foreach ($x['z'] as $z) { $prog[$z[0]][$z[3]] = true; if ($z[5] === 'droht') $droht[$z[0]] = true; } foreach ($x['e'] as $z) $prog[$z[0]][$z[1]] = true; }
        $aus = []; foreach ($l as $i => $p) $aus[] = ['id' => $i, 'name' => implode(', ', array_map(trim(...), explode(',', $p['n'], 2))), 'geburt' => $p['d'], 'seit' => $p['zeit'], 'programme' => array_map(strval(...), array_keys($prog[$i] ?? [])), 'droht' => isset($droht[$i]), 'gleich' => isset($p['x']), 'vorschlaege' => self::vorschlaege($p['n'], $p['d'])];
        usort($aus, static fn(array $a, array $b): int => [$b['droht'], $a['name']] <=> [$a['droht'], $b['name']]); return $aus;
    }
    /** Wer im Verzeichnis ähnlich heißt: gleicher Nachname; passt auch das Geburtsdatum, steht er oben. @return list<array{nr:string, name:string, geburt:string, warum:string}> */
    private static function vorschlaege(string $n, string $geb): array {
        $treffer = []; $worte = static fn(string $t): array => array_values(array_filter(preg_split('/[^\p{L}]+/u', $t) ?: [], static fn(string $w): bool => mb_strlen($w) > 2)); [$nach, $vor] = array_map($worte, array_pad(explode(',', $n, 2), 2, ''));
        foreach ([...array_map(static fn(string $w): string => implode(' ', [$w, ...array_slice($vor, 0, 1)]), $nach), ...$nach, ...array_slice($vor, 0, 1)] as $q) foreach (self::suchen($q, 200) as $p) {
            $tag = $p['geburt'] === $geb; $voll = str_contains($q, ' '); if (!$tag && !$voll) continue;      // nur Nachname oder nur Vorname: dann muss das Geburtsdatum stimmen
            $treffer[$p['nr']] ??= $p + ['warum' => $tag ? 'geburt' : 'name'];
        }
        usort($treffer, static fn(array $a, array $b): int => [$a['warum'], $a['name'], $a['nr']] <=> [$b['warum'], $b['name'], $b['nr']]); return array_slice($treffer, 0, self::VORSCHLAEGE);
    }
    /** Suche von Hand (Name oder Patientennummer), Text nur per POST. @return list<array{nr:string, name:string, geburt:string}> nie Telefonnummern */
    public static function suchen(string $q, int $max = 20): array {
        if (mb_strlen(trim($q)) < 2 || !Personen::da()) return []; $nummern = array_map(strval(...), array_keys(Personen::suchen($q))); $aus = [];
        foreach (Personen::namen($nummern) as $nr => $p) $aus[] = ['nr' => (string)$nr, 'name' => implode(', ', array_filter([$p['nachname'], $p['vorname']])), 'geburt' => $p['geburt']];
        usort($aus, static fn(array $a, array $b): int => [$a['name'], $a['nr']] <=> [$b['name'], $b['nr']]); return array_slice($aus, 0, $max);
    }
    /** Die Wahl gilt auch für künftige Listen; Name und Geburtsdatum sind danach weg. @param string $nr Patientennummer, '' = gehört nicht zu uns @return string Kennung für zuordnungWeg() */
    public static function zuordnen(\PraxisherzModul $k, int $id, string $nr, string $wer): string {
        $nr = ltrim($nr, '0'); $p = $nr === '' ? null : Personen::namen([$nr])[$nr] ?? null; if ($nr !== '' && $p === null) throw new \InvalidArgumentException('Diese Patientennummer steht nicht eindeutig im Verzeichnis.');
        [$w, $y] = self::aendern($k, static function (array $d) use ($id, $nr, $p, $wer): array {
            $x = $d['p'][$id] ?? []; if (!isset($x['n'])) throw new \InvalidArgumentException('Das ist schon zugeordnet. Bitte die Seite neu laden.');
            $w = self::pruefwert($d, $x); $d['w'][$w] = ['nr' => $nr, 'geb' => $p['geburt'] ?? '', 'wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt()]; $d['p'][$id] = ['nr' => $nr, 'w' => $w] + ($nr === '' ? [] : ['geb' => $p['geburt']]);
            return [$d, [$w, $x]];
        });
        self::rueck($k, static fn(array $l): array => [$w => $y + ['bis' => Quartal::jetzt() + self::RUECK]] + $l); return $w;
    }
    /** Namen für „Rückgängig“: verschlüsselt im flüchtigen Ordner, Abgelaufenes fällt bei jedem Zugriff weg. @param ?callable(array):array $neu @return array<string, array{n:string, d:string, x?:string, bis:int}> */
    private static function rueck(\PraxisherzModul $k, ?callable $neu = null): array {
        $f = \PraxisherzModul::fluechtig(Speicher::$data) . '/ds-rueck'; $l = [];
        if (@is_file($f) && !is_link($f)) try { $l = (array)json_decode($k->entschluesseln((string)@file_get_contents($f), self::ZWECK), true); } catch (\RuntimeException) { /* wie abgelaufen */ }
        $da = count($l); $l = array_filter($l, static fn(mixed $y): bool => is_array($y) && ($y['bis'] ?? 0) > Quartal::jetzt()); if ($neu !== null) $l = $neu($l); elseif ($da === count($l)) return $l;
        if (!$l) { if (@is_file($f)) @unlink($f); return []; }
        $t = $k->verschluesseln((string)json_encode($l, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::ZWECK); $w = "$f." . bin2hex(random_bytes(4));
        if (@file_put_contents($w, $t) !== strlen($t) || !@chmod($w, 0600) || !@rename($w, $f)) @unlink($w);
        return $l;
    }
    /** Von Hand zugeordnet, das Neueste zuerst. @return list<array{w:string, nr:string, name:string, geburt:string, wer:string, zeit:int}> nr '' = gehört nicht zu uns, dann ohne Namen */
    public static function gewaehlt(\PraxisherzModul $k): array {
        if (!self::da()) return []; $l = self::roh($k)['w']; $namen = Personen::namen(array_column($l, 'nr')); $aus = [];
        foreach ($l as $w => $x) { $p = $namen[$x['nr']] ?? null; $aus[] = ['w' => (string)$w, 'nr' => $x['nr'], 'name' => $x['nr'] === '' ? '' : implode(', ', array_filter([$p['nachname'] ?? '', $p['vorname'] ?? ''])), 'geburt' => $p['geburt'] ?? '', 'wer' => $x['wer'], 'zeit' => $x['zeit']]; }
        usort($aus, static fn(array $a, array $b): int => $b['zeit'] <=> $a['zeit']); return $aus;
    }
    /** Eine Zuordnung zurücknehmen, auch „gehört nicht zu uns“. @return bool true = steht wieder unter „Bitte zuordnen“; false = der Name ist nicht mehr bekannt, er kommt mit dem nächsten Einlesen derselben oder einer neueren Liste wieder */
    public static function zuordnungWeg(\PraxisherzModul $k, string $w): bool {
        $y = self::rueck($k)[$w] ?? null;
        $da = self::aendern($k, static function (array $d) use ($w, $y): array {
            if (!isset($d['w'][$w])) throw new \InvalidArgumentException('Diese Zuordnung gibt es nicht mehr. Bitte die Seite neu laden.'); unset($d['w'][$w]);
            $weg = array_filter($d['p'], static fn(array $p): bool => ($p['w'] ?? '') === $w); if ($y === null) return [self::ohne($d, $weg), false];
            foreach ($weg as $i => $_) $d['p'][$i] = array_diff_key($y, ['bis' => 1]); return [$d, $weg !== []];
        });
        self::rueck($k, static fn(array $l): array => array_diff_key($l, [$w => 1])); return $da;
    }
    /** Eigener Schlüssel für Kennungen, solange es keine Lieferung aus T2med gibt (Patienten::kennungen) */
    public static function schluessel(\PraxisherzModul $k): string { return (string)hex2bin(self::roh($k)['s']); }

    // ---- Wessen Liste ist es?
    /** Kürzel aus T2med, wenn es sicher ist: Name auf der Liste = Name zum Kürzel (Einstellungen → Kürzel), und kein anderer Arzt hat es schon. */
    private static function arztAus(\PraxisherzModul $k, string $stelle, string $name, array $schon): string {
        $worte = static fn(string $t): array => array_values(array_diff(array_filter(preg_split('/[^a-z]+/', strtr(mb_strtolower($t), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])) ?: [], static fn(string $w): bool => strlen($w) > 1), ['dr', 'med', 'dres', 'prof', 'priv', 'doz', 'dipl', 'habil', 'univ', 'herr', 'frau', 'dent', 'rer', 'nat', 'phil', 'mudr']));
        $liste = [$worte($name)]; if (($a = BescheidTeile::arzt(BescheidTeile::finden('', $stelle))) !== '') $liste[] = $worte(BescheidTeile::aerzte()[$a]);      // aus dem HZV-Nachweis desselben Arztes schon bekannt
        $l = []; foreach (Einst::personen() as $kuerzel => $p) { $w = $worte((string)$p['name']); foreach ($liste as $da) if (count($w) > 1 && !array_diff($w, $da)) $l[(string)$kuerzel] = true; }
        $k1 = count($l) === 1 ? (string)array_key_first($l) : ''; return $k1 !== '' && !in_array($k1, array_column($schon, 'k'), true) ? $k1 : '';
    }
    /**
     * Ärzte mit Listen. @return list<array{stelle:string, platz:int, arzt:string, name:string, vorschlag:string}> name = wie auf der Liste; arzt = Kürzel in T2med, '' = bitte wählen; vorschlag = wer bei den meisten Patienten dieser Listen zuletzt dokumentiert hat (mindestens fünf, vier von fünf)
     */
    public static function aerzte(\PraxisherzModul $k): array {
        $d = self::roh($k); $aus = []; $wer = null;
        foreach ($d['a'] as $s => $a) {
            $vor = '';
            if ($a['k'] === '' && !$a['hand']) {
                if ($wer === null) { $wer = []; if (Patienten::da()) foreach (Patienten::dmp($k) as $x) foreach ($x['doku'] ?? [] as $l) if (($l[0]['arzt'] ?? '') !== '') $wer[$x['nr']][$l[0]['arzt']] = true; }
                $n = $gesehen = []; foreach ($d['l'] as $q => $l) if (str_starts_with((string)$q, $s . '|')) foreach ([...$l['z'], ...$l['e']] as $z) if (!isset($gesehen[$z[0]])) { $gesehen[$z[0]] = true; foreach ($wer[$d['p'][$z[0]]['nr'] ?? ''] ?? [] as $y => $_) $n[$y] = ($n[$y] ?? 0) + 1; }
                arsort($n); if ($n && ($m = reset($n)) >= 5 && $m * 5 >= array_sum($n) * 4) $vor = (string)array_key_first($n);
            }
            $aus[] = ['stelle' => (string)$s, 'platz' => $a['platz'], 'arzt' => $a['k'], 'name' => $a['n'] ?? '', 'vorschlag' => $vor];
        }
        return $aus;
    }
    /** @param string $kuerzel aus T2med, '' = keiner davon */
    public static function arztWaehlen(\PraxisherzModul $k, string $stelle, string $kuerzel): void {
        if (mb_strlen($kuerzel) > 40) throw new \InvalidArgumentException('Bitte einen Arzt aus der Liste wählen.');
        self::aendern($k, static function (array $d) use ($stelle, $kuerzel): array {
            if (!isset($d['a'][$stelle])) throw new \InvalidArgumentException('Diese Liste gibt es nicht mehr. Bitte die Seite neu laden.');
            foreach ($d['a'] as $s => $a) if ($kuerzel !== '' && (string)$s !== $stelle && $a['k'] === $kuerzel) throw new \InvalidArgumentException('Zu diesem Arzt gehört schon eine andere Liste.');
            $d['a'][$stelle] = ['k' => $kuerzel, 'hand' => true] + $d['a'][$stelle]; return [$d, null];
        });
    }

    // ---- Abfragen
    /** Eingelesene Listen, die neueste zuerst. @return list<array{stelle:string, arzt:string, name:string, platz:int, quartal:string, tag:string, bis:string, zeit:int, wer:string, n:array{erwartet:int, droht:int, eingegangen:int, nachreichen:int}}> */
    public static function listen(\PraxisherzModul $k): array {
        $d = self::roh($k); $aus = [];
        foreach ($d['l'] as $s => $l) { [$a, $q] = explode('|', (string)$s); $z = $l['z']; $n = static fn(callable $f): int => count(array_filter($z, $f)); $aus[] = ['stelle' => $a, 'arzt' => $d['a'][$a]['k'] ?? '', 'name' => $d['a'][$a]['n'] ?? '', 'platz' => $d['a'][$a]['platz'] ?? 0, 'quartal' => $q, 'tag' => $l['tag'], 'bis' => $l['bis'], 'zeit' => $l['zeit'], 'wer' => $l['wer'], 'n' => ['erwartet' => $n(static fn(array $y): bool => $y[1] === 'erwartet'), 'droht' => $n(static fn(array $y): bool => $y[5] === 'droht'), 'eingegangen' => count($l['e']), 'nachreichen' => $n(static fn(array $y): bool => $y[1] !== 'erwartet')]]; }
        usort($aus, static fn(array $a, array $b): int => [$b['quartal'], $b['tag'], $a['platz']] <=> [$a['quartal'], $a['tag'], $b['platz']]); return $aus;
    }
    /** Die Liste dieses Arztes für dieses Quartal. @param string $kuerzel in T2med @return ?array{tag:string, bis:string} null = keine, oder nicht bekannt, welche ihm gehört */
    public static function liste(\PraxisherzModul $k, string $kuerzel, string $q): ?array {
        if ($kuerzel === '') return null; $d = self::roh($k);
        foreach ($d['a'] as $s => $a) if ($a['k'] === $kuerzel && isset($d['l']["$s|$q"])) return ['tag' => $d['l']["$s|$q"]['tag'], 'bis' => $d['l']["$s|$q"]['bis']];
        return null;
    }
    /** Welcher Hinweis steht oben? tag = neueste Liste für dieses Quartal, '' = keine; letzte = die neueste überhaupt; alt = keine da oder die neueste ist aus einem früheren Quartal; ohneArzt = Listen, deren Arzt noch zu wählen ist; fehlt = Ärzte (Kürzel), von denen keine da ist, obwohl die der anderen da sind; leer, solange nicht bei jeder Liste klar ist, wem sie gehört. @return array{tag:string, letzte:string, alt:bool, offen:int, ohneArzt:int, fehlt:list<string>} */
    public static function kasten(\PraxisherzModul $k): array {
        $l = self::listen($k); $q = Quartal::laufend(); $jetzt = array_column(array_filter($l, static fn(array $x): bool => $x['quartal'] === $q), 'tag');
        $ohne = count(array_filter(self::roh($k)['a'], static fn(array $a): bool => $a['k'] === '' && !$a['hand'])); $fehlt = [];
        if ($jetzt && $ohne === 0 && Patienten::da()) {
            $n = []; $ab = Quartal::minus($q, 2);      // wer länger nichts dokumentiert hat, ist vielleicht nicht mehr in der Praxis; ein, zwei können eine Vertretung sein
            foreach (Patienten::dmp($k) as $x) { $a = []; foreach ($x['doku'] ?? [] as $y) if (($y[0]['arzt'] ?? '') !== '' && $y[0]['q'] >= $ab) $a[$y[0]['arzt']] = true; foreach ($a as $y => $_) $n[$y] = ($n[$y] ?? 0) + 1; }
            $fehlt = array_map(strval(...), array_keys(array_filter(array_diff_key($n, array_flip(array_column(array_filter($l, static fn(array $x): bool => $x['quartal'] === $q), 'arzt'))), static fn(int $z): bool => $z >= self::FEHLT_AB))); sort($fehlt);
        }
        return ['tag' => $jetzt ? max($jetzt) : '', 'letzte' => $l ? max(array_column($l, 'tag')) : '', 'alt' => $jetzt === [], 'offen' => self::offenZahl($k), 'ohneArzt' => $ohne, 'fehlt' => $fehlt];
    }
    /**
     * Alles je Patient und Programm. Erwartet und Fehlendes kommen nur aus der neuesten Liste eines Arztes; Eingegangenes sammelt sich. Steht dasselbe Quartal in der neueren Liste wieder als erwartet, gilt das Neuere.
     * @return array<array-key, array<string, array{erwartet:string, droht:bool, letzte:string, eingegangen:array<string,string>, fehlt:string, gruende:list<string>, fehltTag:string, stand:string, eingangBis:string, quartal:string, arzt:string, nachgereicht?:array{wer:string, zeit:int}}>>
     *   Patientennummer → Programm → …; erwartet = Quartal oder ''; letzte = Tag der letzten Dokumentation laut Datenstelle, '' = nicht bekannt; eingegangen = Quartal → Tag der Dokumentation; fehlt = '' | te | ed | 3f | 3g, das Wichtigste, gruende alle; fehltTag = Tag der betroffenen Dokumentation;
     *   stand = Listentag; eingangBis = was die Datenstelle bis dahin wissen konnte (Posteingang, sonst Listentag); quartal = Quartal dieser Liste; arzt = Kürzel in T2med oder ''
     */
    public static function je(\PraxisherzModul $k): array { return self::da() ? Merken::je('datenstelleje', static fn(): array => self::rechnen($k)) : []; }
    /** @return array<string, array<string,mixed>> Programm → … wie je() */
    public static function zu(\PraxisherzModul $k, string $nr): array { return self::je($k)[ltrim($nr, '0')] ?? []; }
    private static function rechnen(\PraxisherzModul $k): array {
        $d = self::roh($k); $aus = $seit = $neueste = $wart = $fehlt = []; $namen = Personen::namen(array_column($d['p'], 'nr'));
        // Steht hinter der Nummer jetzt jemand anderes, zählt es nicht
        $nr = array_filter(array_map(static fn(array $p): string => ($p['nr'] ?? '') !== '' && (($p['geb'] ?? '') === '' || ($namen[$p['nr']]['geburt'] ?? '') === '' || $namen[$p['nr']]['geburt'] === $p['geb']) ? $p['nr'] : '', $d['p']));
        uksort($d['l'], static fn(string $a, string $b): int => [substr($a, -6), $d['l'][$a]['tag']] <=> [substr($b, -6), $d['l'][$b]['tag']]);      // älteste zuerst, das Neuere überschreibt
        foreach ($d['l'] as $s => $l) $neueste[explode('|', $s)[0]] = $s;
        $leer = static fn(array $l, string $s): array => ['erwartet' => '', 'droht' => false, 'letzte' => '', 'eingegangen' => [], 'fehlt' => '', 'gruende' => [], 'fehltTag' => '', 'stand' => $l['tag'], 'eingangBis' => $l['bis'] ?: $l['tag'], 'quartal' => substr($s, -6), 'arzt' => $d['a'][explode('|', $s)[0]]['k'] ?? ''];
        $frisch = static function (array &$x, array $l, string $s) use ($leer): void { if ($l['tag'] >= $x['stand']) $x = array_intersect_key($leer($l, $s), ['stand' => 1, 'eingangBis' => 1, 'quartal' => 1, 'arzt' => 1]) + $x; };
        foreach ($d['l'] as $s => $l) {
            $s = (string)$s; $gilt = in_array($s, $neueste, true);
            usort($l['e'], static fn(array $a, array $b): int => [$a[4], $a[3]] <=> [$b[4], $b[3]]);      // zwei Einträge können zum selben Patienten gehören: das Neueste gilt
            foreach ($l['e'] as [$p, $prog, $q, $tag, $am]) { if (!isset($nr[$p])) continue; $x = &$aus[$nr[$p]][$prog]; $x ??= $leer($l, $s); $frisch($x, $l, $s); $x['eingegangen'][$q] = $tag; $seit[$nr[$p]][$prog][$q] = $am; $x['letzte'] = max($x['letzte'], $tag); unset($x); }
            foreach ($l['z'] as [$p, $ab, , $prog, $tag, $grund, $fertig]) {
                if (!isset($nr[$p])) continue; $x = &$aus[$nr[$p]][$prog]; $x ??= $leer($l, $s); $frisch($x, $l, $s);
                if ($ab === 'erwartet') { $x['letzte'] = max($x['letzte'], $tag); if ($gilt) { $y = &$wart[$nr[$p]][$prog]; if (($y['s'] ?? '') !== $s) $y = ['s' => $s, 'tag' => '', 'droht' => false]; $y['tag'] = max($y['tag'], $tag); $y['droht'] = $y['droht'] || $grund === 'droht'; unset($y); } }      // „droht“ und Tag nur aus derselben Liste
                elseif ($gilt && $fertig !== null) $x['nachgereicht'] = $fertig;
                elseif ($gilt) { $x['gruende'][] = $grund; $x['fehltTag'] = max($x['fehltTag'], $tag); $fehlt[$nr[$p]][$prog] = $s; }
                unset($x);
            }
        }
        foreach ($aus as $n => $je) foreach ($je as $prog => $x) {
            $y = $wart[$n][$prog] ?? null; $s = $y['s'] ?? $fehlt[$n][$prog] ?? '';
            if ($y !== null) {
                $q = substr($s, -6); $tag = $d['l'][$s]['tag']; $ein = $x['eingegangen']; $am = $seit[$n][$prog] ?? [];
                // Seitdem eingegangen, für dieses Quartal oder ein späteres: erledigt
                if (array_filter(array_keys($ein), static fn(string $w): bool => $w > $q || ($w === $q && $am[$w] >= $tag))) $s = $fehlt[$n][$prog] ?? '';
                else { unset($x['eingegangen'][$q]); $x['erwartet'] = $q; $x['droht'] = $y['droht']; $x['letzte'] = max($y['tag'], ...array_values(array_filter($x['eingegangen'], static fn(string $w): bool => $am[$w] >= $tag, ARRAY_FILTER_USE_KEY)), ...['']); }
            }
            // Was sie wissen konnte, sagt die Liste, auf der es steht, nicht die jüngere eines anderen Arztes
            if ($s !== '') $x = array_intersect_key($leer($d['l'][$s], $s), ['stand' => 1, 'eingangBis' => 1, 'quartal' => 1, 'arzt' => 1]) + $x;
            $x['gruende'] = array_values(array_intersect(self::GRUENDE, $x['gruende'])); $x['fehlt'] = $x['gruende'][0] ?? ''; krsort($x['eingegangen']); $aus[$n][$prog] = $x;
        }
        return $aus;
    }

    // ---- Vermerk, Löschen, Pflege
    /** „Nachgereicht“: Teilnahmeerklärung oder Erstdokumentation ist hinausgegangen; gilt bis zur nächsten Liste. @param bool $doch zurücknehmen */
    public static function nachgereicht(\PraxisherzModul $k, string $nr, string $prog, string $wer, bool $doch = false): void {
        $nr = ltrim($nr, '0');
        self::aendern($k, static function (array $d) use ($nr, $prog, $wer, $doch): array {
            $n = 0; foreach ($d['l'] as $s => $l) foreach ($l['z'] as $i => $z) if ($z[1] !== 'erwartet' && $z[3] === $prog && ($d['p'][$z[0]]['nr'] ?? '') === $nr && ($z[6] === null) !== $doch) { $d['l'][$s]['z'][$i][6] = $doch ? null : ['wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt()]; $n++; }
            if ($nr === '' || $n === 0) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr. Bitte die Seite neu laden.'); return [$d, null];
        });
    }
    /** „Eingelesene Liste entfernen“: auch das damit gesammelte Eingegangene dieses Quartals. Welchem Arzt sie gehört und wen die Praxis zugeordnet hat, bleibt. */
    public static function entfernen(\PraxisherzModul $k, string $stelle, string $q): bool {
        return self::da() && self::aendern($k, static function (array $d) use ($stelle, $q): array { $da = isset($d['l']["$stelle|$q"]); unset($d['l']["$stelle|$q"]); return [$d, $da]; });
    }
    /** Alle „gehört nicht zu uns“ zurücknehmen: Beim nächsten Einlesen, auch derselben Liste, stehen sie wieder unter „Bitte zuordnen“. @return int so viele */
    public static function fremdeVergessen(\PraxisherzModul $k): int {
        return !self::da() ? 0 : self::aendern($k, static function (array $d): array {
            $n = count($d['w']); $d['w'] = array_filter($d['w'], static fn(array $x): bool => $x['nr'] !== ''); $weg = array_filter($d['p'], static fn(array $p): bool => ($p['nr'] ?? null) === '');
            return [self::ohne($d, $weg), $n - count($d['w'])];
        });
    }
    /** Zeilen dieser Personen entfernen. @param array<int,mixed> $weg */
    private static function ohne(array $d, array $weg): array {
        foreach ($d['l'] as $s => $x) foreach (['z', 'e'] as $n) $d['l'][$s][$n] = array_values(array_filter($x[$n], static fn(array $z): bool => !isset($weg[$z[0]]))); return $d;
    }
    /** Alles weg, auch gemerkte Zuordnungen */
    public static function loeschen(): void { if (self::da()) Einst::weg(self::NAME); }
    /** Einmal am Tag */
    public static function pflege(\PraxisherzModul $k): void {
        self::rueck($k); if (!self::da()) return; self::nachziehen($k); $grenze = Quartal::minus(Quartal::laufend(), self::QUARTALE); $ab = Quartal::jetzt() - self::OFFEN_TAGE * 86400; $wahl = Quartal::jetzt() - 3 * 366 * 86400;
        $tot = Personen::verstorben();
        $neu = static function (array $d) use ($grenze, $ab, $wahl, $tot): array {
            $weg = array_filter($d['p'], static fn(array $p): bool => (isset($p['n']) && $p['zeit'] <= $ab) || isset($tot[$p['nr'] ?? '']));
            $d['l'] = array_filter($d['l'], static fn(string $s): bool => substr($s, -6) >= $grenze, ARRAY_FILTER_USE_KEY); $d['w'] = array_filter($d['w'], static fn(array $x): bool => $x['zeit'] > $wahl && !isset($tot[$x['nr']]));
            return [self::ohne($d, $weg), $weg !== []];
        };
        // Erst nachsehen, ob es etwas zu tun gibt; gerechnet wird beim Schreiben noch einmal, denn inzwischen kann jemand eine Liste eingelesen haben
        $alt = self::roh($k); [$d, $weg] = $neu($alt); if ($weg || count($d['l']) !== count($alt['l']) || count($d['w']) !== count($alt['w'])) self::aendern($k, $neu);
    }
}
