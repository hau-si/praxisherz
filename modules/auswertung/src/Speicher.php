<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** SQLite-Datenbank des Moduls (auswertung.db); Aufbau in lib/schema.sql, Fassung über user_version. Enthält nur Summen, nie Patientendaten. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/auswertung';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static int $tiefe = 0;
    public const VERSION = 7;

    /** Fassung 3, gleich wie in lib/schema.sql */
    private const PRUEFSTATISTIK = "CREATE TABLE pruefstatistik(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('ziffern', 'gruppen')), zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art)) WITHOUT ROWID;";

    /** Fassung 6, gleich wie in lib/schema.sql */
    private const BESCHEIDE = "CREATE TABLE IF NOT EXISTS bescheide(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'honorar', 'napa', 'richtig')), vertrag TEXT NOT NULL, stelle TEXT NOT NULL, datum TEXT NOT NULL, zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art, vertrag, stelle)) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS nachmelden(quartal TEXT NOT NULL, kennung TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'chroniker', 'abgelehnt', 'einschreibung')), quelle TEXT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('offen', 'erledigt', 'unnoetig')), grund TEXT NOT NULL, wer TEXT NOT NULL, zeit INT NOT NULL, inhalt TEXT NOT NULL, PRIMARY KEY(quartal, kennung, art, quelle)) WITHOUT ROWID;";

    public static function pdo(): \PDO {
        $datei = self::$data . '/auswertung.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) {
            try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA secure_delete=ON; PRAGMA busy_timeout=10000'); break; }
            catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        }
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        self::$tiefe = 0;
        return $pdo;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; self::$tiefe = 0; }

    private static function migrieren(\PDO $pdo): void {
        $fassung = static fn(): int => (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($fassung() >= self::VERSION) return;
        // Umstellen darf nur einer, die anderen warten und finden die Datei fertig vor (Test tests/php/gleichzeitig_oeffnen.php).
        $pdo->exec('PRAGMA busy_timeout=30000');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $neu = $fassung() < 1;
            if ($neu) $pdo->exec((string)file_get_contents(dirname(__DIR__) . '/lib/schema.sql'));
            elseif ($fassung() < 2) $pdo->exec("ALTER TABLE einlesungen ADD COLUMN quelle TEXT NOT NULL DEFAULT 'datei'; ALTER TABLE einlesungen ADD COLUMN inhalt TEXT NOT NULL DEFAULT ''; ALTER TABLE einlesungen ADD COLUMN zuordnung TEXT NOT NULL DEFAULT ''; ALTER TABLE einlesungen ADD COLUMN offen INT NOT NULL DEFAULT 0;
                ALTER TABLE zeilen ADD COLUMN offen INT NOT NULL DEFAULT 0; CREATE TABLE sicherung(quartal TEXT PRIMARY KEY, daten TEXT NOT NULL) WITHOUT ROWID; PRAGMA user_version=2;");
            if ($fassung() === 2) $pdo->exec(self::PRUEFSTATISTIK);
            if (!$neu) $pdo->exec(self::BESCHEIDE);
            if ($fassung() < 4) self::landUebernehmen($pdo);
            if (!$neu && $fassung() < 5) self::leereHaken($pdo);
            if (!$neu) self::qualifikationen($pdo);
            $pdo->exec('PRAGMA user_version=' . self::VERSION);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
        $pdo->exec('PRAGMA busy_timeout=10000');
    }

    /** Fassung 4: Aus „hzv“ und „kv“ wird ein Bundesland; „keine HZV“ heißt jetzt: kein Vertrag gewählt. */
    private static function landUebernehmen(\PDO $pdo): void {
        $w = array_map(static fn(string $x): string => (string)json_decode($x, true), $pdo->query("SELECT name, wert FROM einstellungen WHERE name IN ('kv', 'hzv')")->fetchAll(\PDO::FETCH_KEY_PAIR)); $land = ($w['kv'] ?? '') ?: ($w['hzv'] ?? '');
        $neu = $pdo->prepare('INSERT OR IGNORE INTO einstellungen(name, wert) VALUES(?, ?)');
        if ($land !== '') { $neu->execute(['land', (string)json_encode(['id' => $land, 'name' => $land])]); if (($w['hzv'] ?? null) === '') $neu->execute(['vertraege', (string)json_encode([$land => []])]); }
        $pdo->exec("DELETE FROM einstellungen WHERE name IN ('kv', 'hzv')");
    }

    /** Fassung 5: Bis dahin speicherte jedes Formular auch leere Haken als „nein“, obwohl niemand geantwortet hatte. Sie gelten wieder als offen; gerechnet wird gleich. Der Videoabschlag war ab Werk an, dort bleibt das „nein“. */
    private static function leereHaken(\PDO $pdo): void {
        $a = json_decode((string)$pdo->query("SELECT wert FROM einstellungen WHERE name = 'angaben'")->fetchColumn(), true); if (!is_array($a)) return;
        $pdo->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'angaben'")->execute([(string)json_encode((object)array_filter($a, static fn(mixed $w, string $n): bool => $w !== false || $n === 'videoabschlag', ARRAY_FILTER_USE_BOTH), JSON_UNESCAPED_UNICODE)]);
    }

    /** Fassung 7: Genehmigungen und Meldungen stehen jetzt an einer Stelle, je Arzt mit Datum („Ärzte und Qualifikationen“). Einmal übernehmen, was die Praxis schon beantwortet hat. */
    private static function qualifikationen(\PDO $pdo): void {
        $w = array_map(static fn(string $x): mixed => json_decode($x, true), $pdo->query("SELECT name, wert FROM einstellungen WHERE name IN ('angaben', 'regeln.genehmigung', 'qualifikationen')")->fetchAll(\PDO::FETCH_KEY_PAIR)); if (isset($w['qualifikationen'])) return;
        $a = (array)($w['angaben'] ?? []); [$s, $rest] = Qualifikationen::ausAlt($a, array_values(array_filter((array)($w['regeln.genehmigung'] ?? []), 'is_string'))); $neu = $pdo->prepare('INSERT INTO einstellungen(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert');
        if ($s !== Qualifikationen::LEER) $neu->execute(['qualifikationen', (string)json_encode($s, JSON_UNESCAPED_UNICODE)]);
        if (count($rest) !== count($a)) $neu->execute(['angaben', (string)json_encode((object)$rest, JSON_UNESCAPED_UNICODE)]);
        $pdo->exec("DELETE FROM einstellungen WHERE name = 'regeln.genehmigung'");
    }

    /** Alles oder nichts; verschachtelt erlaubt. */
    public static function schreiben(callable $tun): mixed {
        $pdo = self::pdo();
        if (self::$tiefe > 0) return $tun($pdo);
        $pdo->exec('BEGIN IMMEDIATE');
        self::$tiefe = 1;
        try { $r = $tun($pdo); $pdo->exec('COMMIT'); return $r; }
        catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        finally { self::$tiefe = 0; }
    }

    public static function tun(string $sql, array $werte = []): int { $st = self::pdo()->prepare($sql); $st->execute($werte); return $st->rowCount(); }
    /** @return list<array<string,mixed>> */
    public static function zeilen(string $sql, array $werte = []): array { $st = self::pdo()->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    public static function zeile(string $sql, array $werte = []): ?array { return self::zeilen($sql, $werte)[0] ?? null; }
    public static function zahl(string $sql, array $werte = []): int { $st = self::pdo()->prepare($sql); $st->execute($werte); return (int)$st->fetchColumn(); }
}
