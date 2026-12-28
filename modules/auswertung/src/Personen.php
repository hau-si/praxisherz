<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Name, Alter, Geschlecht und Heim aus dem Patientenverzeichnis der Basis, nur lesend und nur für die Dauer der Anfrage. */
final class Personen {
    /** Angaben für die Regeln zu allen Patienten. @return array<string, array{geburt:string, geschlecht:string, heim:bool, tot:bool, fremd_hzv?:array{0:string,1:string}}> Patientennummer ohne führende Nullen → … ; doppelte Nummern fehlen */
    public static function alle(): array {
        $aus = $doppelt = []; $fremd = self::fremdHzv();
        foreach (self::lesen('SELECT nummer, geburt, geschlecht, heim, gestorben FROM patienten WHERE art = \'patient\' AND nummer <> \'\'') as $z) {
            $n = ltrim((string)$z['nummer'], '0'); if (isset($aus[$n])) $doppelt[$n] = true;
            $aus[$n] = ['geburt' => (string)$z['geburt'], 'geschlecht' => (string)$z['geschlecht'], 'heim' => (int)$z['heim'] > 0, 'tot' => (string)$z['gestorben'] !== ''] + (isset($fremd[$n]) ? ['fremd_hzv' => $fremd[$n]] : []);
        }
        return array_diff_key($aus, $doppelt);
    }
    /** Wer nicht mehr bei der Praxis ist (Kennzeichen im Verzeichnis). @return array<string,string> Patientennummer → hand | pin | beide */
    public static function nichtMehrDa(): array {
        $aus = []; foreach (self::lesen("SELECT nummer, weg FROM patienten WHERE art = 'patient' AND nummer <> '' AND weg <> ''", [], 14) as $z) $aus[ltrim((string)$z['nummer'], '0')] = (string)$z['weg'];
        return $aus;
    }
    /** Wer als Vertretungspatient markiert ist: Er gehört zu einer anderen Praxis. Eben erst Gemeldetes zählt schon. @return array<string,true> Patientennummern */
    public static function zurVertretung(): array {
        $aus = []; if (!self::kenntVertretung()) return $aus;
        foreach (self::lesen("SELECT nummer FROM patienten WHERE art = 'patient' AND nummer <> '' AND vertretung = 1", [], 15) as $z) $aus[ltrim((string)$z['nummer'], '0')] = true;
        foreach (\PraxisherzPatienten::vertretungWartend() as $n => $an) if ($an) $aus[(string)$n] = true; else unset($aus[$n]);
        return $aus;
    }
    /** „HZV bei anderem Arzt“ der Vertretungspatienten, von Hand angegeben; ohne Angabe fehlen sie. Eben erst Gemeldetes zählt schon. @return array<string,array{0:string,1:string}> Patientennummer → [nein | Vertrag, Quartal der Angabe] */
    public static function fremdHzv(): array {
        $aus = []; if (!self::kenntHzv()) return $aus;
        foreach (self::lesen("SELECT nummer, vertretung_hzv, vertretung_hzv_ab FROM patienten WHERE art = 'patient' AND nummer <> '' AND vertretung = 1 AND vertretung_hzv <> ''", [], 16) as $z) $aus[ltrim((string)$z['nummer'], '0')] = [(string)$z['vertretung_hzv'], (string)$z['vertretung_hzv_ab']];
        foreach (\PraxisherzPatienten::vertretungHzvWartend() as $n => $w) if ($w[0] !== '') $aus[(string)$n] = $w; else unset($aus[$n]);
        return $aus;
    }
    public static function kenntHzv(): bool { $v = self::verzeichnis(); return $v !== null && method_exists($v, 'vertretungHzvSetzen') && method_exists('PraxisherzPatienten', 'vertretungHzvWartend'); }
    /** Führt die Basis dieses Kennzeichen schon? */
    public static function kenntVertretung(): bool { $v = self::verzeichnis(); return $v !== null && method_exists($v, 'vertretungSetzen') && method_exists('PraxisherzPatienten', 'vertretungWartend'); }
    /** Patientennummern, zu denen in Praxisherz ein Sterbedatum steht. @return array<string,true> */
    public static function verstorben(): array {
        $aus = []; foreach (self::lesen("SELECT nummer FROM patienten WHERE art = 'patient' AND nummer <> '' AND gestorben <> ''") as $z) $aus[ltrim((string)$z['nummer'], '0')] = true;
        return $aus;
    }
    /** Welche dieser Nummern stehen im Verzeichnis, auch doppelte? null = es ist gerade nicht lesbar oder leer. @param list<string> $nummern @return ?array<string,true> */
    public static function vorhanden(array $nummern): ?array {
        try {
            $da = false; foreach (self::lesen("SELECT 1 FROM patienten WHERE art = 'patient' LIMIT 1", [], 13, true) as $_) $da = true; if (!$da) return null;
            $aus = []; foreach (array_chunk($nummern, 500) as $l) foreach (self::lesen("SELECT nummer FROM patienten WHERE art = 'patient' AND ltrim(nummer, '0') IN (" . implode(',', array_fill(0, count($l), '?')) . ')', $l, 13, true) as $z) $aus[ltrim((string)$z['nummer'], '0')] = true;
            return $aus;
        } catch (\PDOException) { return null; }
    }
    /** Namen zu diesen Nummern; steht eine Nummer bei zwei Leuten, lieber kein Name als ein falscher. @param list<string> $nummern @return array<string, array<string,string>> Nummer → {rid, vorname, nachname, geburt, geschlecht} */
    public static function namen(array $nummern, bool $streng = false): array {
        $aus = $doppelt = []; $nummern = array_values(array_filter(array_map('strval', $nummern), static fn(string $n): bool => preg_match('/^[1-9]\d{0,11}$/D', $n) === 1));
        foreach (array_chunk($nummern, 500) as $l) foreach (self::lesen("SELECT rid, nummer, vorname, nachname, geburt, geschlecht FROM patienten WHERE art = 'patient' AND ltrim(nummer, '0') IN (" . implode(',', array_fill(0, count($l), '?')) . ')', $l, 13, $streng) as $z) {
            $n = ltrim((string)$z['nummer'], '0'); if (isset($aus[$n])) $doppelt[$n] = true;
            $aus[$n] = array_map('strval', $z);
        }
        return array_diff_key($aus, $doppelt);
    }
    /** Nummern zu einem Suchtext (Name oder Patientennummer). @return array<string,true> */
    public static function suchen(string $q): array {
        $v = self::verzeichnis(); if ($v === null) return [];
        $aus = []; foreach ($v::suchen($q, 200, 'patient') as $z) if ((string)$z['nummer'] !== '') $aus[ltrim((string)$z['nummer'], '0')] = true;
        return $aus;
    }
    public static function name(?array $p, string $kennung): string { $n = trim(implode(', ', array_filter([$p['nachname'] ?? '', $p['vorname'] ?? '']))); return $n !== '' ? $n : 'Nicht im Verzeichnis (' . Patienten::zeichen($kennung) . ')'; }
    public static function alter(string $geburt): ?int {
        if (preg_match('/^\d{4}-\d\d-\d\d$/D', $geburt) !== 1) return null;
        $h = Quartal::heute();
        return $geburt > $h ? null : (int)substr($h, 0, 4) - (int)substr($geburt, 0, 4) - (substr($h, 5) < substr($geburt, 5) ? 1 : 0);
    }

    /** Gibt es ein Patientenverzeichnis? */
    public static function da(): bool { return self::verzeichnis() !== null; }
    /**
     * Patientennummern zu Name („Nachname, Vorname“) und Geburtsdatum aus einem Bescheid; null = keiner oder nicht eindeutig. Name und Geburtsdatum bleiben im Arbeitsspeicher.
     * Zuerst zählt nur genau derselbe Name, dann derselbe mit weniger Vornamen oder Namenszusätzen, dann ein Teil des Doppelnamens oder, wenn die Spalte voll ist („voll“), ein am Ende abgeschnittener. Passen auf einer Stufe zwei, gilt keiner.
     * Führen zwei verschiedene Namen zur selben Nummer, ist sie die des genau gleichen; ist keiner genau gleich, gilt sie für keinen. Lässt sich das Verzeichnis gerade nicht lesen, kommt eine PDOException.
     * @param array<array-key, array{n:string, d:string, voll?:bool}> $leute @return array<array-key, ?string> Nummer ohne führende Nullen
     */
    public static function zuordnen(array $leute): array {
        $am = []; $v = self::verzeichnis(); $tage = array_values(array_unique(array_filter(array_column($leute, 'd')))); $aus = array_map(static fn(array $x): ?string => null, $leute); $namen = []; if ($v === null) return $aus;
        foreach (array_chunk($tage, 500) as $l) foreach (self::lesen("SELECT nummer, vorname, nachname, geburt FROM patienten WHERE art = 'patient' AND geburt IN (" . implode(',', array_fill(0, count($l), '?')) . ')', $l, 13, true) as $z) $am[(string)$z['geburt']][] = [ltrim((string)$z['nummer'], '0'), self::teile($v, (string)$z['nachname']), self::teile($v, (string)$z['vorname'])];
        foreach ($leute as $i => $x) {
            if (!isset($am[$x['d']]) || substr_count($x['n'], ',') !== 1) continue;
            [$nach, $vor] = array_map(static fn(string $t): array => self::teile($v, $t), explode(',', $x['n'])); if (!$nach || !$vor) continue;
            $teil = static fn(array $a, array $b): bool => !array_diff($a, $b) || !array_diff($b, $a); $eng = static fn(array $l): array => array_values(array_diff($l, self::VORSATZ)); $lang = ($x['voll'] ?? false) && strlen(implode('', [...$nach, ...$vor])) >= self::LANG;
            foreach ([
                static fn(array $n, array $w): bool => implode('', $n) === implode('', $nach) && implode('', $w) === implode('', $vor),
                static fn(array $n, array $w): bool => implode('', $eng($n)) === implode('', $eng($nach)) && $w[0] === $vor[0] && $teil($w, $vor),
                static fn(array $n, array $w): bool => ($w[0] === $vor[0] && $teil($w, $vor) && $eng($n) && $eng($nach) && $teil($eng($n), $eng($nach))) || ($lang && implode('', $n) === implode('', $nach) && str_starts_with(implode('', $w), implode('', $vor))),
            ] as $stufe => $passt) {
                $l = array_values(array_filter($am[$x['d']], static fn(array $k): bool => $k[1] && $k[2] && $passt($k[1], $k[2]))); if (!$l) continue;
                if (count($l) === 1 && preg_match('/^[1-9]\d{0,11}$/D', $l[0][0]) === 1) { $aus[$i] = $l[0][0]; $namen[$l[0][0]][implode(' ', $nach) . ',' . implode(' ', $vor)][] = [$i, $stufe === 0]; }
                break;
            }
        }
        foreach ($namen as $je) if (count($je) > 1) foreach ($je as $l) foreach ($l as [$i, $genau]) if (!$genau) $aus[$i] = null;
        $einmalig = self::namen(array_values(array_filter($aus)), true); return array_map(static fn(?string $n): ?string => $n !== null && isset($einmalig[$n]) ? $n : null, $aus);      // steht eine Nummer bei zwei Leuten, ist sie niemandes
    }
    private const VORSATZ = ['von', 'van', 'vom', 'zu', 'zum', 'zur', 'der', 'den', 'dem', 'de', 'di', 'da', 'del', 'la', 'le', 'el', 'al', 'und'];
    /** Ab so vielen Buchstaben kann ein Name in der Spalte abgeschnitten sein */
    private const LANG = 18;
    /** Namensteile in ihrer Reihenfolge, ohne Titel, Umlaute und Akzente. @return list<string> */
    private static function teile(string $v, string $t): array {
        $t = strtr($v::suchname('', $t), ['â' => 'a', 'ã' => 'a', 'å' => 'a', 'ă' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ď' => 'd', 'đ' => 'd', 'ê' => 'e', 'ë' => 'e', 'ě' => 'e', 'ę' => 'e', 'ğ' => 'g', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ı' => 'i', "i\u{307}" => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'oe', 'ø' => 'oe', 'œ' => 'oe', 'æ' => 'ae', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's', 'ș' => 's', 'ť' => 't', 'ţ' => 't', 'ț' => 't', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ů' => 'u', 'ű' => 'ue', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z']);
        $l = array_values(array_filter(preg_split('/[^a-z0-9]+/', $t) ?: [], static fn(string $x): bool => $x !== ''));
        // „Phil“ und „Sen“ sind auch Namen: Titel sind sie nur neben anderem, „phil“, „med“ und Ähnliches nur hinter Dr., Prof. oder Dipl.
        $titel = array_intersect($l, ['dr', 'prof', 'dipl']) ? ['dr', 'prof', 'dipl', 'med', 'dent', 'vet', 'phil', 'nat', 'rer', 'ing', 'mag', 'jun', 'sen'] : ['mag', 'jun', 'sen']; $ohne = array_values(array_diff($l, $titel));
        return $ohne ?: array_slice($l, -1);
    }
    private static function verzeichnis(): ?string { return class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null; }
    /** @param bool $streng Lesefehler weitergeben statt eine leere Liste @return iterable<array<string,mixed>> */
    private static function lesen(string $sql, array $werte = [], int $ab = 13, bool $streng = false): iterable {
        $v = self::verzeichnis(); if ($v === null) return [];
        try {
            // Nur-lesend über das Attribut, nicht über „mode=ro“: Das lehnt open_basedir ab
            $pdo = new \PDO('sqlite:' . $v::$ordner . '/patienten.sqlite', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC, \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < $ab) return $streng ? throw new \PDOException('Verzeichnis zu alt') : [];
            $st = $pdo->prepare($sql); $st->execute($werte);
            return $st->fetchAll();
        } catch (\PDOException $e) { if ($streng) throw $e; return []; }
    }
}
