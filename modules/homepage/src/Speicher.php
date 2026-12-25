<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/** SQLite-Datenbank des Moduls (Mitteilungen, Einstellungen); Schema über user_version. Keine Patientendaten. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/homepage';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 5;

    public static function pdo(): \PDO {
        $datei = self::$data . '/homepage.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        return $pdo;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; }

    public static function wert(string $name, string $vorgabe = ''): string {
        $s = self::pdo()->prepare('SELECT wert FROM einstellungen WHERE name = ?');
        $s->execute([$name]);
        $w = $s->fetchColumn();
        return is_string($w) ? $w : $vorgabe;
    }

    public static function setzen(string $name, string $wert): void {
        self::pdo()->prepare('INSERT INTO einstellungen (name, wert) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert WHERE einstellungen.wert IS NOT excluded.wert')->execute([$name, $wert]);
    }

    /** Stand eines Dienstes: Änderungen sofort, sonst nur alle fünf Minuten die neue Uhrzeit. Er läuft jede Minute, das soll die Platte nicht spüren. */
    public static function stand(string $name, array $neu, ?array $alt): void {
        $ohne = static fn(array $x): array => array_diff_key($x, ['zeit' => 1]);
        $her = (int)$neu['zeit'] - (int)($alt['zeit'] ?? 0);
        if ($alt === null || $her < 0 || $her >= 300 || $ohne($alt) !== $ohne($neu)) self::setzen($name, (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
    }

    private static function migrieren(\PDO $pdo): void {
        $fassung = static fn(): int => (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($fassung() >= self::VERSION) return;
        // Nach dem Update öffnen Seiten und Dienste die Datei gleichzeitig: Umstellen darf nur einer, die anderen warten und finden sie fertig vor.
        // Deshalb zuerst die Schreibsperre, dann die Fassung noch einmal lesen (Test tests/php/gleichzeitig_oeffnen.php).
        $pdo->exec('PRAGMA busy_timeout=30000');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if (($v = $fassung()) < self::VERSION) self::umstellen($pdo, $v);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
        $pdo->exec('PRAGMA busy_timeout=5000');
    }

    /** Von Fassung $v auf VERSION; läuft in der Transaktion von migrieren(). */
    private static function umstellen(\PDO $pdo, int $v): void {
        if ($v < 1) {
            $pdo->exec('CREATE TABLE praxen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                strasse TEXT NOT NULL DEFAULT \'\',
                ort TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\',
                zusatz TEXT NOT NULL DEFAULT \'\',
                erstellt INTEGER NOT NULL,
                geaendert INTEGER NOT NULL
            )');
            $pdo->exec('CREATE TABLE mitteilungen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                art TEXT NOT NULL,
                titel TEXT NOT NULL DEFAULT \'\',
                text TEXT NOT NULL DEFAULT \'\',
                praxen TEXT NOT NULL DEFAULT \'[]\',
                tage TEXT NOT NULL DEFAULT \'[]\',
                von TEXT NOT NULL DEFAULT \'\',
                bis TEXT NOT NULL DEFAULT \'\',
                orte TEXT NOT NULL DEFAULT \'[]\',
                aktiv INTEGER NOT NULL DEFAULT 0,
                erstellt INTEGER NOT NULL,
                geaendert INTEGER NOT NULL,
                geaendert_von TEXT NOT NULL DEFAULT \'\'
            )');
            $pdo->exec('CREATE TABLE einstellungen (name TEXT PRIMARY KEY, wert TEXT NOT NULL)');
        }
        if ($v < 2) {
            // Farbe und Symbol je Mitteilung („standard“ = passend zur Art)
            $pdo->exec('ALTER TABLE mitteilungen ADD COLUMN farbe TEXT NOT NULL DEFAULT \'standard\'');
            $pdo->exec('ALTER TABLE mitteilungen ADD COLUMN symbol TEXT NOT NULL DEFAULT \'standard\'');
        }
        if ($v < 3) {
            // Ärztlicher Bereitschaftsdienst: jede Woche gleich (mo…so), an Feiertagen oder an einem Datum (ersetzt dann die Regeln des Tages)
            $pdo->exec('CREATE TABLE dienste (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                wann TEXT NOT NULL,
                datum TEXT NOT NULL DEFAULT \'\',
                von TEXT NOT NULL,
                bis TEXT NOT NULL,
                praxis INTEGER NOT NULL,
                erstellt INTEGER NOT NULL
            )');
        }
        if ($v < 4) {
            // Vertretungspraxen gibt es nur noch in der Basis (Kennung 16 Hexzeichen): eigene Liste weg, Dienste mit Text-Kennung
            $pdo->exec('DROP TABLE IF EXISTS praxen');
            $pdo->exec('CREATE TABLE dienste_neu (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                wann TEXT NOT NULL,
                datum TEXT NOT NULL DEFAULT \'\',
                von TEXT NOT NULL,
                bis TEXT NOT NULL,
                praxis TEXT NOT NULL,
                erstellt INTEGER NOT NULL
            )');
            $pdo->exec('DROP TABLE dienste');
            $pdo->exec('ALTER TABLE dienste_neu RENAME TO dienste');
        }
        if ($v < 5) {
            // Bereitschaftsdienst und Hinweis pflegt die Basis (Praxis → Öffnungszeiten → Bereitschaftsdienst)
            $pdo->exec('DROP TABLE IF EXISTS dienste');
            $pdo->exec("DELETE FROM einstellungen WHERE name = 'notdienst'");
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
