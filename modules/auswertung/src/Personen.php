<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Name, Alter, Geschlecht und Heim aus dem Patientenverzeichnis der Basis, nur lesend und nur für die Dauer der Anfrage. */
final class Personen {
    /** Angaben für die Regeln zu allen Patienten. @return array<string, array{geburt:string, geschlecht:string, heim:bool, tot:bool}> Patientennummer ohne führende Nullen → … ; doppelte Nummern fehlen */
    public static function alle(): array {
        $aus = $doppelt = [];
        foreach (self::lesen('SELECT nummer, geburt, geschlecht, heim, gestorben FROM patienten WHERE art = \'patient\' AND nummer <> \'\'') as $z) {
            $n = ltrim((string)$z['nummer'], '0'); if (isset($aus[$n])) $doppelt[$n] = true;
            $aus[$n] = ['geburt' => (string)$z['geburt'], 'geschlecht' => (string)$z['geschlecht'], 'heim' => (int)$z['heim'] > 0, 'tot' => (string)$z['gestorben'] !== ''];
        }
        return array_diff_key($aus, $doppelt);
    }
    /** Wer nicht mehr bei der Praxis ist (Kennzeichen im Verzeichnis). @return array<string,string> Patientennummer → hand | pin | beide */
    public static function nichtMehrDa(): array {
        $aus = []; foreach (self::lesen("SELECT nummer, weg FROM patienten WHERE art = 'patient' AND nummer <> '' AND weg <> ''", [], 14) as $z) $aus[ltrim((string)$z['nummer'], '0')] = (string)$z['weg'];
        return $aus;
    }
    /** Patientennummern, zu denen in Praxisherz ein Sterbedatum steht. @return array<string,true> */
    public static function verstorben(): array {
        $aus = []; foreach (self::lesen("SELECT nummer FROM patienten WHERE art = 'patient' AND nummer <> '' AND gestorben <> ''") as $z) $aus[ltrim((string)$z['nummer'], '0')] = true;
        return $aus;
    }
    /** Namen zu diesen Nummern; steht eine Nummer bei zwei Leuten, lieber kein Name als ein falscher. @param list<string> $nummern @return array<string, array<string,string>> Nummer → {rid, vorname, nachname, geburt, geschlecht} */
    public static function namen(array $nummern): array {
        $aus = $doppelt = []; $nummern = array_values(array_filter(array_map('strval', $nummern), static fn(string $n): bool => preg_match('/^[1-9]\d{0,11}$/D', $n) === 1));
        foreach (array_chunk($nummern, 500) as $l) foreach (self::lesen("SELECT rid, nummer, vorname, nachname, geburt, geschlecht FROM patienten WHERE art = 'patient' AND ltrim(nummer, '0') IN (" . implode(',', array_fill(0, count($l), '?')) . ')', $l) as $z) {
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

    private static function verzeichnis(): ?string { return class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null; }
    /** @return iterable<array<string,mixed>> */
    private static function lesen(string $sql, array $werte = [], int $ab = 13): iterable {
        $v = self::verzeichnis(); if ($v === null) return [];
        try {
            // Nur-lesend über das Attribut, nicht über „mode=ro“: Das lehnt open_basedir ab
            $pdo = new \PDO('sqlite:' . $v::$ordner . '/patienten.sqlite', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC, \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < $ab) return [];
            $st = $pdo->prepare($sql); $st->execute($werte);
            return $st->fetchAll();
        } catch (\PDOException) { return []; }
    }
}
