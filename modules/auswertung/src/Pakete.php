<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Regelpakete als Dateien (docs/REGELPAKETE.md), je Reihe eine Datei ab einem Quartal:
 *   bund/<fach>/<q>.json · kv/<LAND>/<fach>/<q>.json · hzv/<LAND>/<VERTRAG>/<fach>/<q>.json · kranz/<LAND>/<VERTRAG>/<q>.json (Ziffernkranz, für jedes Fach gleich)
 * Eine neuere Datei übernimmt jeden Abschnitt, den sie nicht selbst nennt, aus der vorigen derselben Reihe. Was die Prüfung beanstandet, gilt nicht; alles andere bleibt davon unberührt.
 * Vorbereitet, noch ohne Abruf: Dateien unter <daten>/pakete gehen vor, aber nur mit gültiger Signatur (<datei>.sig, Ed25519) eines Schlüssels aus $schluessel und nicht mit älterer Fassung als die mitgelieferte.
 */
final class Pakete {
    public static string $ordner = __DIR__ . '/../pakete';
    /** Öffentliche Schlüssel (Base64), deren Signatur gilt. Noch gibt es keinen, deshalb wird aus <daten>/pakete nichts benutzt. @var list<string> */
    public static array $schluessel = [];
    private const KOPF = ['format', 'art', 'land', 'fach', 'vertrag', 'name', 'kurz', 'fachname', 'stand', 'fassung', 'von', 'geprueft_bis', 'geprueft_am', 'modul_ab', 'braucht', 'quellen', 'zuordnung'];
    private const ABSCHNITTE = [
        'bund' => ['chronikerregel', 'versorgungsregel', 'leistungsgruppen', 'namen', 'fallziffern', 'verwandt', 'beleg', 'diagnosegruppen', 'gruppen', 'gesperrt', 'qualifikationen', 'nie', 'letzte', 'kein_kontakt', 'kontaktart', 'woerter', 'suche', 'impfungen', 'abstaende', 'regeln', 'neu', 'zuschlaege', 'betraege', 'posten', 'nicht', 'pruefzeiten', 'vergleich', 'frueher'],
        'kv' => ['chronikerregel', 'diagnosegruppen', 'gruppen', 'qualifikationen', 'nie', 'letzte', 'impfungen', 'regeln', 'neu', 'dazu', 'pruefung', 'bescheid', 'zuschlaege', 'sicherstellung', 'ti', 'dmp', 'betraege', 'hzv_kosten', 'preise', 'posten', 'nicht', 'vergleich', 'frueher'],
        'hzv' => ['ziffern', 'preise', 'wie_kv', 'kontakte', 'chroniker', 'chronikerregel', 'leistungsgruppen', 'verwandt', 'beleg', 'diagnosegruppen', 'gruppen', 'ergaenzt', 'qualifikationen', 'letzte', 'kein_kontakt', 'kontaktart', 'grundkrankheit', 'suche', 'liste_palliativ', 'hinweis_chroniker', 'abstaende', 'regeln', 'neu', 'angaben', 'betraege', 'posten', 'warnung', 'obergrenze', 'quoten', 'nachweis', 'merkmale', 'nicht', 'frueher'],
        'kranz' => ['ziffern', 'eigene', 'kv'],
    ];
    /** Wie ein Abschnitt aufgebaut ist: Text, Liste von Texten, Name → Liste von Texten, Liste von Einträgen; alle anderen sind Name → Wert. */
    private const TEXT = ['beleg', 'hinweis_chroniker'], LISTE = ['fallziffern', 'gesperrt', 'nie', 'letzte', 'kein_kontakt', 'kontakte', 'chroniker', 'grundkrankheit', 'eigene', 'kv'], TAFEL = ['diagnosegruppen', 'gruppen', 'ergaenzt'],
        EINTRAEGE = ['leistungsgruppen', 'regeln', 'neu', 'posten', 'verwandt', 'quoten', 'merkmale', 'nicht', 'frueher'];
    /** Behandlungsprogramme wie in lib/summen.schema.json */
    public const PROGRAMME = ['dm1', 'dm2', 'khk', 'asthma', 'copd', 'herz', 'osteo', 'brust'];
    private const JE = ['leistung', 'kontakt', 'tag', 'quartal', 'jahr'];
    /** Wie eine Ziffer der KV im Ziffernkranz steckt: in der Pauschale, als Zuschlag, als Einzelleistung unter „hzv“ oder in der Einzelleistung „hzv“ enthalten. */
    private const KRANZ = ['pauschale' => false, 'zuschlag' => false, 'einzel' => true, 'enthalten' => true];

    /** @return array<string, list<array<string,mixed>>> Reihe („hzv/HE/BEISPIEL_HZV/hausarzt“) → gültige Dateien, die älteste zuerst, jede schon mit dem ergänzt, was sie von der vorigen übernimmt. @param array<string,list<string>> $fehler Datei → Beanstandungen */
    public static function alle(?array &$fehler = null): array {
        static $gemerkt = [];
        $s = self::$ordner . '|' . Speicher::$data . '|' . implode(',', self::$schluessel);
        $fehler = ($gemerkt[$s] ??= self::laden())[1];
        return $gemerkt[$s][0];
    }
    /** @return array{0:array<string,list<array>>, 1:array<string,list<string>>} */
    private static function laden(): array {
        $roh = $dazu = $fehler = [];
        // Ein falsch aufgebautes Paket darf nie die Seite anhalten: Hinweise von PHP gelten hier als Fehler der Datei
        set_error_handler(static function (int $n, string $t, string $f, int $l): bool { if (!(error_reporting() & $n)) return false; throw new \ErrorException($t, 0, $n, $f, $l); }, E_ALL & ~E_DEPRECATED);
        try { return self::lesen($roh, $dazu, $fehler); } finally { restore_error_handler(); }
    }
    /** @return array{0:array<string,list<array>>, 1:array<string,list<string>>} */
    private static function lesen(array $roh, array $dazu, array $fehler): array {
        foreach ([self::$ordner, Speicher::$data . '/pakete'] as $eigen => $o) foreach (['bund/*/*', 'kv/*/*/*', 'kranz/*/*/*', 'hzv/*/*/*/*'] as $muster) foreach (glob("$o/$muster.json") ?: [] as $f) {
            $n = substr($f, strlen($o) + 1, -5); $t = (string)@file_get_contents($f);
            if ($eigen === 1 && !self::signiert($t, $f)) { $fehler["daten: $n"] = ['Die Signatur fehlt oder ist ungültig. Die Datei wird nicht benutzt.']; continue; }
            $d = json_decode($t, true); try { $m = is_array($d) ? self::kopf($d, $n) : ['Die Datei ist kein gültiges JSON.']; } catch (\Throwable $e) { $m = ['Der Aufbau stimmt nicht: ' . $e->getMessage()]; }
            if ($m === [] && isset($roh[$n]) && $d['fassung'] < $roh[$n]['fassung']) $m = ['Eine neuere Fassung ist schon mitgeliefert.'];
            if ($m) { $fehler[($eigen === 1 ? 'daten: ' : '') . $n] = $m; continue; }
            if ($eigen === 1) $dazu[$n] = $d; else $roh[$n] = $d;
        }
        // Besteht eine Datei aus dem Datenordner die ganze Prüfung nicht, gilt wieder die mitgelieferte. Macht sie eine mitgelieferte ungültig, gilt keine aus dem Datenordner.
        $ohne = $fehler; if ($dazu) self::reihen($roh, $ohne);
        do {
            $m = $fehler; $aus = self::reihen(array_replace($roh, $dazu), $m); $weg = array_intersect_key($m, $dazu);
            if (!$weg && $dazu && array_diff_key($m, $ohne)) $weg = array_fill_keys(array_keys($dazu), ['Passt nicht zu den mitgelieferten Paketen. Die Datei wird nicht benutzt.']);
            foreach ($weg as $n => $x) { $fehler["daten: $n"] = $x; unset($dazu[$n]); }
        } while ($weg);
        return [$aus, $m];
    }
    /** @param array<string,array> $roh @param array<string,list<string>> $fehler */
    private static function reihen(array $roh, array &$fehler): array {
        $aus = []; ksort($roh); $rang = ['bund' => 0, 'kv' => 1, 'kranz' => 2, 'hzv' => 3];
        uksort($roh, static fn(string $a, string $b): int => [$rang[strstr($a, '/', true)], $a] <=> [$rang[strstr($b, '/', true)], $b]);
        foreach ($roh as $n => $datei) foreach ($datei['fach'] ?? [''] as $fach) {
            $r = implode('/', array_filter([$datei['art'], $datei['land'] ?? '', $datei['vertrag'] ?? '', $fach])); $d = $datei; $vor = isset($aus[$r]) ? end($aus[$r]) : [];
            if ("$r/{$d['von']}" !== $n && isset($roh["$r/{$d['von']}"])) continue;      // eine Datei nur für dieses Fach geht vor
            $d = array_replace($vor, $d); $d['quellen'] += $vor['quellen'] ?? [];
            $m = isset($vor['von'], $datei['frueher']) ? ['frueher gehört in die älteste Datei der Reihe.'] : []; if ($vor) unset($d['frueher']);
            foreach ($d['braucht'] ?? [] as $w => $f) if (!isset($aus[$w]) || max(array_column($aus[$w], 'fassung')) < $f) $m[] = "Braucht $w ab Fassung $f.";
            if (!$m && $datei['art'] !== 'kranz') $m = Regelwerk::pruefen($d, $fach, static fn(string $reihe): ?array => self::zum($aus[$reihe] ?? [], $d['von']));
            if ($m) { $fehler[$n] = $m; continue; }
            $aus[$r][] = $d;
        }
        return $aus;
    }
    /** Was im Quartal gilt: die jüngste Datei, die dann oder davor beginnt; davor die älteste. @param list<array> $reihe */
    public static function zum(array $reihe, string $q): ?array { $best = $reihe[0] ?? null; foreach ($reihe as $d) if ($d['von'] <= $q) $best = $d; return $best; }

    /** @return list<array<string,mixed>> */
    public static function reihe(string $art, string $fach, string $land = '', string $vertrag = ''): array { return $fach === '' ? [] : self::alle()[implode('/', array_filter([$art, $land, $vertrag, $fach]))] ?? []; }
    /** Der Ziffernkranz eines Vertrags, wie er im ganzen Quartal gilt: Ziffer → [art, hzv?, mit?, unklar?, strittig?]. Wechselt eine Ziffer mitten im Quartal, fehlt sie. @return array{ziffern:array<string,array<string,mixed>>, kv:list<string>, geprueft_bis:string}|null */
    public static function kranz(string $land, string $vertrag, string $q): ?array { return self::kranzIm(self::zum(self::alle()["kranz/$land/$vertrag"] ?? [], $q), $q); }
    /** @param array<string,mixed>|null $d */
    public static function kranzIm(?array $d, string $q): ?array {
        if ($d === null) return null;
        if ($d['von'] > $q) $d = ['ziffern' => [], 'kv' => []] + $d;      // davor ist der Kranz nicht bekannt
        $aus = []; [$von, $bis] = [Quartal::beginn($q), Quartal::ende($q)];
        foreach ($d['ziffern'] as $z => $l) foreach ($l as $x) if (($x['von'] ?? '') <= $von && ($x['bis'] ?? '9') >= $bis) $aus[(string)$z] = $x;
        return ['ziffern' => $aus, 'kv' => $d['kv'] ?? [], 'geprueft_bis' => $d['geprueft_bis']];
    }
    /** Fachrichtungen mit Bundesregeln. @return array<string,string> */
    public static function faecher(): array { $aus = []; foreach (self::alle() as $r => $l) if (str_starts_with($r, 'bund/')) $aus[substr($r, 5)] = end($l)['fachname'] ?? substr($r, 5); asort($aus); return $aus; }
    /** Verträge, die es für dieses Land und Fach gibt. @return array<string,string> Kürzel → Name */
    public static function vertraege(string $land, string $fach): array {
        $aus = []; if ($land === '' || $fach === '') return $aus;
        foreach (self::alle() as $r => $l) if (preg_match('~^hzv/' . preg_quote($land, '~') . '/([^/]+)/' . preg_quote($fach, '~') . '$~D', $r, $m)) $aus[$m[1]] = end($l)['name'];
        return $aus;
    }

    /** Verträge, die diese Frage zu ihren Zuschlägen stellen (ja oder nein), gleich in welchem Land. @return list<string> */
    public static function fragt(string $angabe): array {
        $aus = []; foreach (self::alle() as $r => $l) if (str_starts_with($r, 'hzv/')) foreach (end($l)['merkmale'] ?? [] as $m) if (($m['angabe'] ?? '') === $angabe && !isset($m['zaehlt'])) $aus[explode('/', $r)[2]] = true;
        return array_map('strval', array_keys($aus));
    }

    /** Verträge, deren Kennung in T2med nicht belegt ist, mit den Wörtern, an denen man sie erkennt. @return array<string,list<string>> Kürzel → Wörter */
    public static function zuordnung(string $land, string $fach): array {
        static $gemerkt = []; $s = self::$ordner . '|' . Speicher::$data . '|' . implode(',', self::$schluessel) . "|$land|$fach";
        if (isset($gemerkt[$s])) return $gemerkt[$s];
        $aus = []; foreach (self::vertraege($land, $fach) as $v => $_) if ($w = self::reihe('hzv', $fach, $land, (string)$v)[0]['zuordnung'] ?? []) $aus[(string)$v] = $w;
        return $gemerkt[$s] = $aus;
    }

    /** Alle Wörter aus „zuordnung“, gleich in welchem Land. @return list<string> */
    public static function woerter(): array {
        static $gemerkt = []; $s = self::$ordner . '|' . Speicher::$data . '|' . implode(',', self::$schluessel);
        return $gemerkt[$s] ??= array_values(array_unique(array_merge([], ...array_map(static fn(array $l): array => $l[0]['zuordnung'] ?? [], array_values(self::alle())))));
    }

    // ---- Prüfen
    private static function signiert(string $inhalt, string $datei): bool {
        $s = base64_decode(trim((string)@file_get_contents($datei . '.sig')), true);
        if ($s === false || strlen($s) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        foreach (self::$schluessel as $k) if (strlen($k = (string)base64_decode($k, true)) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && sodium_crypto_sign_verify_detached($s, $inhalt, $k)) return true;
        return false;
    }
    /** @param array<mixed> $d @return list<string> */
    public static function kopf(array $d, string $pfad): array {
        $m = []; foreach (['art', 'land', 'vertrag'] as $n) if (isset($d[$n]) && !is_string($d[$n])) return ["$n muss ein Text sein."];
        $soll = static function (bool $ok, string $was) use (&$m): void { if (!$ok) $m[] = $was; }; $text = static fn(mixed $x): bool => is_string($x) && trim($x) !== ''; $art = $d['art'] ?? '';
        if (($d['format'] ?? 0) !== 2 || !isset(self::ABSCHNITTE[$art])) return ['format oder art stimmt nicht.'];
        if ($x = array_diff(array_keys($d), self::KOPF, self::ABSCHNITTE[$art])) $m[] = 'Unbekannter Abschnitt: ' . implode(', ', $x) . '.';
        $kranz = $art === 'kranz'; $fach = $d['fach'] ?? null; $soll($kranz ? $fach === null : is_array($fach) && array_is_list($fach) && $fach !== [] && !array_filter($fach, static fn(mixed $x): bool => !is_string($x) || preg_match('/^[a-z]{3,30}$/D', $x) !== 1), 'fach muss eine Liste sein.');
        $soll(($art === 'bund') === !isset($d['land']) && ($art === 'bund' || preg_match('/^[A-Z]{2}(-[A-Z]{2})?$/D', (string)($d['land'] ?? '')) === 1), 'land stimmt nicht.');
        $soll(($kranz || $art === 'hzv') === isset($d['vertrag']) && (!isset($d['vertrag']) || (preg_match('/^[A-Z0-9][A-Z0-9_]{2,40}$/D', (string)$d['vertrag']) === 1 && $text($d['stand'] ?? null) && ($kranz || $text($d['kurz'] ?? null)))), 'vertrag, kurz oder stand stimmt nicht.');
        $soll($text($d['name'] ?? null) && is_int($d['fassung'] ?? null) && $d['fassung'] > 0, 'name oder fassung fehlt.');
        $soll(Quartal::gueltig($d['von'] ?? null) && Quartal::gueltig($d['geprueft_bis'] ?? null) && $d['von'] <= $d['geprueft_bis'], 'von und geprueft_bis müssen Quartale sein, von zuerst.');
        $soll(is_string($d['geprueft_am'] ?? null) && ($t = \DateTimeImmutable::createFromFormat('!Y-m-d', $d['geprueft_am'])) !== false && $t->format('Y-m-d') === $d['geprueft_am'], 'geprueft_am muss ein Tag sein.');
        $soll($kranz ? !isset($d['braucht']) : is_array($d['braucht'] ?? null) && !array_filter($d['braucht'], static fn(mixed $f, int|string $w): bool => !is_int($f) || $f < 1 || preg_match('~^((bund|kv/[A-Z-]+)/[a-z]+|kranz/[A-Z-]+/[A-Z0-9_]+)$~D', (string)$w) !== 1, ARRAY_FILTER_USE_BOTH), 'braucht: je Paket die Mindestfassung.');
        $soll($text($d['modul_ab'] ?? null) && version_compare(self::modul(), (string)$d['modul_ab'], '>='), 'Braucht eine neuere Version des Moduls.');
        $soll(is_array($d['quellen'] ?? null) && $d['quellen'] !== [], 'quellen fehlen.');
        foreach ((array)($d['quellen'] ?? []) as $k => $x) $soll(is_array($x) && $text($x['name'] ?? null) && is_string($x['url'] ?? null) && ($x['url'] === '' || str_starts_with($x['url'], 'https://')), "Quelle $k ist unvollständig.");
        if ($m || ($m = self::form($d))) return $m;
        $soll(in_array($pfad, array_map(static fn(string $f): string => implode('/', array_filter([$art, $d['land'] ?? '', $d['vertrag'] ?? '', $f, $d['von']])), $fach ?? ['']), true), 'Der Ort der Datei passt nicht zu art, land, vertrag, fach und von.');
        if (isset($d['zuordnung'])) $soll($art === 'hzv' && is_array($d['zuordnung']) && array_is_list($d['zuordnung']) && $d['zuordnung'] !== [] && !array_filter($d['zuordnung'], static fn(mixed $x): bool => !is_string($x) || preg_match('/^[A-Z0-9]{3,20}$/D', $x) !== 1), 'zuordnung: Liste von Wörtern in Großbuchstaben, nur beim HZV-Vertrag.');
        if ($art === 'kv') foreach ((array)($d['preise'] ?? []) as $z => $l) $soll(Preisliste::gueltig((string)$z, $l, $d['quellen']), "preise: Ziffer $z ist unvollständig, oder zwei Zeiträume überschneiden sich.");
        if (isset($d['dmp'])) {
            $soll($gut = self::fristen($d['dmp']['fristen'] ?? [], $d['quellen']), 'dmp: Jede Frist braucht id, name, quelle und entweder tage oder monat und tag.');
            $soll($gut && self::bezahlt($d['dmp']), 'dmp: bezahlt_bis und verfallen nennen Fristen, ziffern und keine sind Listen.');
        }
        if (isset($d['versorgungsregel'])) $soll(Chronikerregeln::gueltigVersorgung($d['versorgungsregel'], $d['quellen']), 'versorgungsregel: braucht name, kontakte, diagnose, krankheiten, besonderheit, punkte, hzv, quelle und stelle, dazu freiwillig dazu.');
        if (isset($d['chronikerregel'])) $soll(Chronikerregeln::gueltig($d['chronikerregel'], $d['quellen'], $art !== 'kv'), 'chronikerregel: braucht kontakte, diagnose, quelle und stelle, dazu freiwillig ausnahmen, besonderheit und dazu; bei der KV nur besonderheit, quelle und stelle.');
        if ($kranz) foreach ((array)($d['ziffern'] ?? []) as $z => $l) $soll(preg_match('/^\d{5}[A-Z]?$/D', (string)$z) === 1 && self::kranzZiffer($l), "Ziffernkranz: Ziffer $z ist unvollständig, oder zwei Zeiträume überschneiden sich.");
        if ($kranz) $soll(($d['ziffern'] ?? []) !== [] && isset($d['quellen']['kranz']) && !array_filter($d['kv'] ?? [], static fn(string $z): bool => self::offen($d['ziffern'][$z] ?? [], $d['von'])), 'Ziffernkranz: Es fehlen Ziffern oder die Quelle „kranz“, oder eine Ziffer steht zugleich unter „kv“.');
        if (isset($d['bescheid'])) $soll(self::bescheid($d['bescheid']), 'bescheid: braucht geprueft, honorar (titel, gkv, sonst, quoten, summen, arten) und, wenn vorhanden, napa (titel, posten) und richtig (titel, eingeschrieben, alles, chroniker, worte, kassen, faelle, nachreichen).');
        if (isset($d['nachweis'])) $soll(self::nachweis($d['nachweis'], array_column($d['posten'] ?? [], 'id')), 'nachweis: braucht geprueft und erkennung; zeilen und gruende haben je Eintrag feste Angaben, ihre Posten muss es geben.');
        if ($art === 'hzv') {
            $soll(isset($d['quellen']['anlage']), 'Quelle „anlage“ fehlt.');
            if (($o = $d['obergrenze'] ?? null) !== null) { $zahl = static fn(mixed $x): bool => is_float($x) || is_int($x); $soll(is_array($o) && $zahl($o['von'] ?? null) && $zahl($o['bis'] ?? null) && $o['von'] > 0 && $o['bis'] >= $o['von'] && $text($o['folge'] ?? null) && isset($d['quellen'][$o['quelle'] ?? '']) && !array_diff_key($o, array_flip(['von', 'bis', 'ohne', 'voll', 'folge', 'quelle'])), 'obergrenze braucht von, bis, folge und quelle.');
                foreach ([...$o['ohne']['posten'] ?? [], ...$o['voll']['posten'] ?? []] as $x) $soll(in_array($x, array_column($d['posten'] ?? [], 'id'), true), 'obergrenze: Posten „' . $x . '“ gibt es nicht.'); }
            foreach ($d['quoten'] ?? [] as $o) $soll(is_array($o) && $text($o['name'] ?? null) && $text($o['satz'] ?? null) && ($o['ziffern'] ?? []) !== [] && ($o['bezug'] ?? []) !== [] && is_int($o['prozent'] ?? null) && $o['prozent'] > 0 && $o['prozent'] <= 100 && isset($d['quellen'][$o['quelle'] ?? '']), 'quoten: je Eintrag name, ziffern, bezug, prozent, satz und quelle.');
            if (isset($d['wie_kv'])) $soll(is_array($d['wie_kv']) && array_keys($d['wie_kv']) === ['gruppe', 'quelle', 'stelle'] && isset($d['gruppen'][$d['wie_kv']['gruppe']], $d['quellen'][$d['wie_kv']['quelle']]) && $text($d['wie_kv']['stelle']), 'wie_kv braucht gruppe, quelle und stelle.');
            foreach ((array)($d['preise'] ?? []) as $z => $l) $soll(Preisliste::gueltig((string)$z, $l, $d['quellen']), "preise: Ziffer $z ist unvollständig, oder zwei Zeiträume überschneiden sich.");
            foreach ((array)($d['ziffern'] ?? []) as $z => $x) $soll(is_array($x) && preg_match('/^\d{1,6}[A-Z]?$/D', (string)$z) === 1 && !array_diff(array_keys($x), ['name', 'betrag', 'je', 'auch', 'quelle']) && (!isset($x['name']) || $text($x['name'])) && !array_filter((array)($x['auch'] ?? []), static fn(mixed $y): bool => !is_string($y))
                && (!isset($x['betrag']) || ((is_int($x['betrag']) || is_float($x['betrag']) || (is_array($x['betrag']) && $x['betrag'] !== [])) && in_array($x['je'] ?? '', self::JE, true) && isset($d['quellen'][$x['quelle'] ?? '']))), "Ziffer $z ist unvollständig.");
        }
        return $m;
    }
    /** Wortlaut der Richtigstellungsmitteilung und Fristen fürs Nachreichen in der HZV */
    private static function richtig(mixed $d, \Closure $t): bool {
        $liste = static fn(mixed $l): bool => is_array($l) && array_is_list($l) && $l !== [] && !array_filter($l, static fn(mixed $x): bool => !$t($x)); $n = $d['nachreichen'] ?? null;
        return is_array($d) && !array_diff(array_keys($d), ['titel', 'eingeschrieben', 'alles', 'chroniker', 'worte', 'kassen', 'faelle', 'nachreichen']) && $t($d['titel'] ?? null) && $t($d['alles'] ?? null) && $liste($d['eingeschrieben'] ?? null) && $liste($d['kassen'] ?? null)
            && $liste($d['chroniker'] ?? null) && !preg_grep('/^\d{5}$/D', $d['chroniker'], PREG_GREP_INVERT) && array_keys($d['worte'] ?? []) === ['ersetzt', 'weg', 'dazu'] && !array_filter($d['worte'], static fn(mixed $l): bool => !$liste($l)) && is_array($d['faelle'] ?? null) && $liste(array_values($d['faelle']))
            && ($n === null || (is_array($n) && array_keys($n) === ['quelle', 'url', 'quartale'] && $t($n['quelle']) && str_starts_with((string)$n['url'], 'https://') && is_array($n['quartale']) && $n['quartale'] !== [] && !array_filter($n['quartale'], static fn(mixed $x): bool => !is_int($x) || $x < 1 || $x > 8)));
    }
    /** Bezeichnungen im Honorarbescheid der KV */
    private static function bescheid(mixed $d): bool {
        $t = static fn(mixed $x): bool => is_string($x) && trim($x) !== ''; $h = $d['honorar'] ?? null; $n = $d['napa'] ?? null;
        return is_bool($d['geprueft'] ?? null) && !array_diff(array_keys($d), ['geprueft', 'honorar', 'napa', 'richtig']) && (!isset($d['richtig']) || self::richtig($d['richtig'], $t)) && is_array($h) && !array_diff(array_keys($h), ['titel', 'gkv', 'sonst', 'quoten', 'summen', 'arten', 'ziffern']) && (!isset($h['ziffern']) || (is_array($h['ziffern']) && array_is_list($h['ziffern']) && !array_filter($h['ziffern'], static fn(mixed $x): bool => !is_string($x) || preg_match('/^(?:\d{5}|\d{2,4}\*)$/D', $x) !== 1))) && $t($h['titel'] ?? null) && $t($h['gkv'] ?? null) && $t($h['sonst'] ?? null) && $t($h['quoten'] ?? null)
            && is_array($h['summen'] ?? null) && array_keys($h['summen']) === ['ersatz', 'regional', 'gkv', 'sonst', 'gesamt'] && !array_filter($h['summen'], static fn(mixed $x): bool => !$t($x)) && is_array($h['arten'] ?? null) && array_is_list($h['arten']) && !array_filter($h['arten'], static fn(mixed $x): bool => !$t($x))
            && ($n === null || (is_array($n) && array_keys($n) === ['titel', 'posten'] && $t($n['titel']) && $t($n['posten'])));
    }
    /** Bezeichnungen im Abrechnungsnachweis eines HZV-Vertrags. @param list<string> $posten */
    private static function nachweis(mixed $d, array $posten): bool {
        $t = static fn(mixed $x): bool => is_string($x) && trim($x) !== ''; $texte = static fn(mixed $l): bool => is_array($l) && array_is_list($l) && $l !== [] && !array_filter($l, static fn(mixed $x): bool => !$t($x)); $da = [];
        if (!is_array($d) || array_diff(array_keys($d), ['geprueft', 'erkennung', 'kassen', 'zeilen', 'gruende']) || !is_bool($d['geprueft'] ?? null) || !$texte($d['erkennung'] ?? null) || (isset($d['kassen']) && !$texte($d['kassen']))) return false;
        foreach (['zeilen', 'gruende'] as $n) if (isset($d[$n]) && (!is_array($d[$n]) || !array_is_list($d[$n]) || array_filter($d[$n], static fn(mixed $x): bool => !is_array($x)))) return false;
        foreach ($d['zeilen'] ?? [] as $x) { if (array_diff(array_keys($x), ['id', 'texte', 'posten', 'ziffern', 'zaehlt']) || (isset($x['zaehlt']) && (!is_string($x['zaehlt']) || preg_match('/^(c|k[1-9]?)$/D', $x['zaehlt']) !== 1)) || preg_match('/^[a-z][a-z0-9_]{1,29}$/D', is_string($x['id'] ?? null) ? $x['id'] : '') !== 1 || isset($da[$x['id']]) || !$texte($x['texte'] ?? null) || (isset($x['posten']) && !in_array($x['posten'], $posten, true)) || (isset($x['ziffern']) && (!$texte($x['ziffern']) || isset($x['posten'])))) return false; $da[$x['id']] = true; }
        foreach ($d['gruende'] ?? [] as $x) if (array_keys($x) !== ['id', 'name', 'text'] || array_filter($x, static fn(mixed $y): bool => !$t($y))) return false;
        return true;
    }
    /** Fristen für den Export einer DMP-Dokumentation; dieselben Grenzen wie in lib/vorgaben.schema.json */
    private static function fristen(mixed $l, array $quellen): bool {
        if (!is_array($l) || !array_is_list($l) || count($l) > 8) return false;
        $zahl = static fn(mixed $n, int $von, int $bis): bool => is_int($n) && $n >= $von && $n <= $bis; $da = [];
        foreach ($l as $f) {
            if (!is_array($f) || array_diff(array_keys($f), ['id', 'name', 'programme', 'tage', 'monat', 'tag', 'quelle', 'hinweis']) || preg_match('/^[a-z][a-z0-9_]{0,29}$/D', is_string($f['id'] ?? null) ? $f['id'] : '') !== 1 || isset($da[$f['id']])) return false;
            $tage = $zahl($f['tage'] ?? null, 0, 366) && !isset($f['monat']) && !isset($f['tag']); $tag = !isset($f['tage']) && $zahl($f['monat'] ?? null, 1, 9) && $zahl($f['tag'] ?? null, 1, 28);
            if ((!$tage && !$tag) || !is_string($f['name'] ?? null) || $f['name'] === '' || !is_string($f['quelle'] ?? null) || !isset($quellen[$f['quelle']]) || !is_string($f['hinweis'] ?? '')) return false;
            if (isset($f['programme']) && (!is_array($f['programme']) || $f['programme'] === [] || array_filter($f['programme'], static fn(mixed $p): bool => !in_array($p, self::PROGRAMME, true)))) return false;
            $da[$f['id']] = true;
        }
        return true;
    }
    /** Bis zu welcher Frist die KV sicher bezahlt und nach welcher sicher nicht mehr */
    private static function bezahlt(array $d): bool {
        $da = array_column($d['fristen'] ?? [], 'id'); $v = $d['verfallen'] ?? []; $liste = static fn(mixed $z): bool => is_array($z) && array_is_list($z) && !array_filter($z, static fn(mixed $x): bool => !is_string($x));
        return !array_diff(array_keys($d), ['fristen', 'bezahlt_bis', 'verfallen', 'ziffern', 'keine']) && (!isset($d['bezahlt_bis']) || in_array($d['bezahlt_bis'], $da, true))
            && is_array($v) && !array_diff(array_keys($v), ['erst', 'folge']) && !array_filter($v, static fn(mixed $x): bool => !in_array($x, $da, true)) && $liste($d['ziffern'] ?? []) && $liste($d['keine'] ?? []);
    }
    /** Gilt eine der Zeilen noch im Quartal? */
    private static function offen(array $l, string $q): bool { foreach ($l as $x) if (($x['bis'] ?? '9') >= Quartal::beginn($q)) return true; return false; }
    private static function kranzZiffer(mixed $l): bool {
        if (!is_array($l) || !array_is_list($l) || $l === []) return false;
        $tag = static fn(mixed $t): bool => $t === null || (is_string($t) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/D', $t) === 1); $ziffer = static fn(mixed $h): bool => is_string($h) && preg_match('/^\d{4,5}(\.\d|_?[A-Z])?$/D', $h) === 1;
        foreach ($l as $i => $x) {
            if (!is_array($x) || array_diff(array_keys($x), ['art', 'hzv', 'mit', 'von', 'bis', 'seite', 'unklar', 'strittig']) || !isset(self::KRANZ[$x['art'] ?? '']) || self::KRANZ[$x['art']] !== isset($x['hzv']) || !$tag($x['von'] ?? null) || !$tag($x['bis'] ?? null) || ($x['von'] ?? '') > ($x['bis'] ?? '9')) return false;
            if (isset($x['hzv']) && (!(array)$x['hzv'] || array_filter((array)$x['hzv'], static fn(mixed $h): bool => !$ziffer($h))) || (isset($x['mit']) && !$ziffer($x['mit'])) || !is_int($x['seite'] ?? null) || (isset($x['unklar']) && !is_string($x['unklar'])) || (isset($x['strittig']) && $x['strittig'] !== 'Pauschale' && !$ziffer($x['strittig']))) return false;
            foreach ($l as $k => $y) if ($k > $i && is_array($y) && ($x['von'] ?? '') <= ($y['bis'] ?? '9') && ($y['von'] ?? '') <= ($x['bis'] ?? '9')) return false;
        }
        return true;
    }
    /** @return list<string> */
    private static function form(array $d): array {
        $m = []; $liste = static fn(mixed $x): bool => is_array($x) && array_is_list($x) && !array_filter($x, static fn(mixed $y): bool => !is_string($y));
        foreach (array_diff_key($d, array_flip(self::KOPF)) as $n => $x) {
            $ok = match (true) {
                in_array($n, self::TEXT, true) => is_string($x), in_array($n, self::LISTE, true) => $liste($x), in_array($n, self::TAFEL, true) => is_array($x) && !array_filter($x, static fn(mixed $y): bool => !$liste($y)),
                in_array($n, self::EINTRAEGE, true) => is_array($x) && array_is_list($x) && !array_filter($x, static fn(mixed $y): bool => !is_array($y)), default => is_array($x),
            };
            if (!$ok) $m[] = "$n ist falsch aufgebaut.";
        }
        if ($m) return $m;
        foreach ($d['leistungsgruppen'] ?? [] as $g) if (!is_string($g['id'] ?? null) || !is_string($g['name'] ?? null) || !$liste($g['ebm'] ?? []) || !$liste($g['goae'] ?? []) || !$liste($g['hzv'] ?? [])) $m[] = 'leistungsgruppen: Jede Gruppe braucht id und name, ihre Ziffern sind Listen.';
        foreach (['namen', 'vergleich', 'kontaktart', 'suche', 'angaben', 'betraege', 'qualifikationen', 'hzv_kosten', 'abstaende'] as $n) foreach ($d[$n] ?? [] as $k => $x) if ($n === 'namen' ? !is_string($x) : !is_array($x)) $m[] = "$n: $k ist falsch aufgebaut.";
        foreach ($d['posten'] ?? [] as $p) foreach (['id', 'name', 'gruppe', 'art', 'satz'] as $n) if (isset($p[$n]) && !is_string($p[$n])) $m[] = "posten: $n muss ein Text sein.";
        if (isset($d['vergleich']['honorar']) && (!is_string($d['vergleich']['honorar']['name'] ?? null) || !is_string($d['vergleich']['honorar']['quelle'] ?? null) || !is_array($d['vergleich']['honorar']['quartale'] ?? null))) $m[] = 'vergleich: honorar braucht name, quelle und quartale.';
        if (isset($d['liste_palliativ']) && (!is_string($d['liste_palliativ']['regel'] ?? null) || !is_string($d['liste_palliativ']['satz'] ?? null))) $m[] = 'liste_palliativ braucht regel und satz.';
        return array_values(array_unique($m));
    }
    private static function modul(): string { static $v = null; return $v ??= trim((string)@file_get_contents(__DIR__ . '/../VERSION')); }
}
