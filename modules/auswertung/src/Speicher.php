<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** SQLite-Datenbank des Moduls (auswertung.db); Aufbau in lib/schema.sql, Fassung über user_version. Enthält nur Summen, nie Patientendaten. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/auswertung';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static int $tiefe = 0;
    public const VERSION = 8;

    /** Fassung 3, gleich wie in lib/schema.sql */
    private const PRUEFSTATISTIK = "CREATE TABLE pruefstatistik(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('ziffern', 'gruppen')), zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art)) WITHOUT ROWID;";

    /** Fassung 6, gleich wie in lib/schema.sql */
    private const BESCHEIDE = "CREATE TABLE IF NOT EXISTS bescheide(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'honorar', 'napa', 'richtig')), vertrag TEXT NOT NULL, stelle TEXT NOT NULL, datum TEXT NOT NULL, zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art, vertrag, stelle)) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS nachmelden(quartal TEXT NOT NULL, kennung TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'chroniker', 'abgelehnt', 'einschreibung')), quelle TEXT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('offen', 'erledigt', 'unnoetig')), grund TEXT NOT NULL, wer TEXT NOT NULL, zeit INT NOT NULL, inhalt TEXT NOT NULL, PRIMARY KEY(quartal, kennung, art, quelle)) WITHOUT ROWID;";

    /** Fassung 8, gleich wie in lib/schema.sql */
    private const DMP = 'CREATE TABLE IF NOT EXISTS dmp_vermerk(kennung TEXT PRIMARY KEY, inhalt TEXT NOT NULL) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS dmp_vorher(folge INTEGER PRIMARY KEY, id TEXT NOT NULL, zeit INT NOT NULL, inhalt TEXT NOT NULL);';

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
    public static function zuruecksetzen(): void { Merken::verwerfen(); self::$pdo = null; self::$pfad = ''; self::$tiefe = 0; }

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
            if (!$neu) $pdo->exec(self::BESCHEIDE . self::DMP);
            $pdo->exec('PRAGMA user_version=' . self::VERSION);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
        $pdo->exec('PRAGMA busy_timeout=10000');
    }

    /** Alles oder nichts; verschachtelt erlaubt. */
    public static function schreiben(callable $tun): mixed {
        $pdo = self::pdo();
        if (self::$tiefe > 0) return $tun($pdo);
        $pdo->exec('BEGIN IMMEDIATE');
        self::$tiefe = 1; Merken::verwerfen();
        try { $r = $tun($pdo); $pdo->exec('COMMIT'); return $r; }
        catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        finally { self::$tiefe = 0; Merken::verwerfen(); }
    }

    public static function tun(string $sql, array $werte = []): int { $st = self::pdo()->prepare($sql); $st->execute($werte); Merken::verwerfen(); return $st->rowCount(); }
    /** Läuft gerade eine Transaktion? */
    public static function mitten(): bool { return self::$tiefe > 0; }
    /** @return list<array<string,mixed>> */
    public static function zeilen(string $sql, array $werte = []): array { $st = self::pdo()->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    public static function zeile(string $sql, array $werte = []): ?array { return self::zeilen($sql, $werte)[0] ?? null; }
    public static function zahl(string $sql, array $werte = []): int { $st = self::pdo()->prepare($sql); $st->execute($werte); return (int)$st->fetchColumn(); }
}
