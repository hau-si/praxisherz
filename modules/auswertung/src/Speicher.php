<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** SQLite-Datenbank des Moduls (auswertung.db); Aufbau in lib/schema.sql, Fassung über user_version. Enthält nur Summen, nie Patientendaten. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/auswertung';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static int $tiefe = 0;
    public const VERSION = 1;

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
            if ($fassung() < 1) $pdo->exec((string)file_get_contents(dirname(__DIR__) . '/lib/schema.sql'));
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
