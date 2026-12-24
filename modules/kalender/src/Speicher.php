<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** SQLite-Datenbank des Moduls (kalender.db); Aufbau in lib/schema.sql, Fassung über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/kalender';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static int $tiefe = 0;
    public const VERSION = 3;

    /** Anlässe beim ersten Start (frei änderbar): Name, Symbol der Basis. */
    private const ANLAESSE = [['Erkältung oder Husten', 'virus'], ['Halsschmerzen', 'schmerz'], ['Fieber', 'thermometer'], ['Durchfall oder Erbrechen', 'magen'], ['Bauchschmerzen', 'schmerz'],
        ['Rücken- oder Gelenkschmerzen', 'knochen'], ['Kopfschmerzen', 'gehirn'], ['Brennen beim Wasserlassen', 'harnblase'], ['Schwindel oder Blutdruck', 'puls'], ['Hautausschlag oder Insektenstich', 'schutz'],
        ['Ohr oder Auge', 'ansehen'], ['Kleine Verletzung', 'pflaster'], ['Etwas anderes Akutes', 'notiz']];

    public static function pdo(): \PDO {
        $datei = self::$data . '/kalender.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        // foreign_keys: ohne diese Zeile griffen die Verweise der Kästchen auf ihre Termine nicht.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA secure_delete=ON; PRAGMA busy_timeout=10000'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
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
            if (($v = $fassung()) < self::VERSION) self::umstellen($pdo, $v);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
        $pdo->exec('PRAGMA busy_timeout=10000');
    }

    /** Von Fassung $v auf VERSION; läuft in der Transaktion von migrieren(). */
    private static function umstellen(\PDO $pdo, int $v): void {
        if ($v < 1) {
            $pdo->exec((string)file_get_contents(dirname(__DIR__) . '/lib/schema.sql'));
            $pdo->exec("INSERT INTO ressourcen(id, art, name) VALUES(1, 'praxis', 'Praxis')");
            $pdo->exec("INSERT INTO muster(kennung, name, regel) VALUES('normal', 'Normal', 'normal')");
            // Erste Terminart, ohne Zeiten: Die trägt die Praxis selbst ein. Im Programm hängt nichts an ihrer Kennung.
            $pdo->exec("INSERT INTO terminarten(kennung, name, farbe, symbol, pos, aktiv, dauer, takt, dringend, warn_minuten, aendern_bis, hinweis)
                VALUES('akut', 'Akuttermin', 6, 'thermometer', 0, 1, 5, 5, 1, 0, 15, 'Nur für akute Beschwerden, keine anderen Anliegen.')");
            $pdo->exec("INSERT INTO bedarf(terminart, gruppe, ressource) VALUES('akut', 1, 1)");
            $st = $pdo->prepare("INSERT INTO anliegen(name, symbol, terminart, pos) VALUES(?, ?, 'akut', ?)");
            foreach (self::ANLAESSE as $i => [$name, $symbol]) $st->execute([$name, $symbol, $i]);
        }
        // Termin am Anliegen (Klasse Anliegen): Je Anliegen des Telefons höchstens ein Termin; fuer = Marke des Telefons, nur dort lesbar. uebergaben = Seite „Andere Zeit“
        if ($v < 2) $pdo->exec("CREATE TABLE vorgaenge(vorgang TEXT PRIMARY KEY, termin INT NOT NULL UNIQUE REFERENCES termine(id), fuer TEXT NOT NULL DEFAULT '', fassung INT NOT NULL DEFAULT 0, gemeldet TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
            CREATE TABLE uebergaben(id TEXT PRIMARY KEY, login TEXT NOT NULL, daten TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID");
        // Hinweissatz der SMS als ganzer Satz; ein selbst geänderter bleibt
        if ($v < 3) $pdo->exec("UPDATE terminarten SET hinweis = 'Nur für akute Beschwerden, keine anderen Anliegen.' WHERE hinweis = 'Nur Akutabklärung, keine anderen Anliegen.'");
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }

    /** Alles in einem Schritt: $tun läuft mit Schreibsperre; jeder Fehler nimmt alles zurück. Verschachtelt gilt die äußere Sperre. */
    public static function schreiben(callable $tun): mixed {
        $pdo = self::pdo();
        if (self::$tiefe > 0) return $tun($pdo);
        $pdo->exec('BEGIN IMMEDIATE');
        self::$tiefe = 1;
        try {
            $aus = $tun($pdo);
            $pdo->exec('COMMIT');
            return $aus;
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        } finally { self::$tiefe = 0; }
    }

    /** @param list<mixed> $w @return list<array<string,mixed>> */
    public static function zeilen(string $sql, array $w = []): array { $st = self::pdo()->prepare($sql); $st->execute($w); return $st->fetchAll(); }
    /** @param list<mixed> $w @return array<string,mixed>|null */
    public static function zeile(string $sql, array $w = []): ?array { return self::zeilen($sql, $w)[0] ?? null; }
    /** @param list<mixed> $w */
    public static function zahl(string $sql, array $w = []): int { $st = self::pdo()->prepare($sql); $st->execute($w); return (int)$st->fetchColumn(); }
    /** @param list<mixed> $w */
    public static function tun(string $sql, array $w = []): int { $st = self::pdo()->prepare($sql); $st->execute($w); return $st->rowCount(); }

    public static function wert(string $name, string $sonst = ''): string {
        $z = self::zeile('SELECT wert FROM einstellungen WHERE name = ?', [$name]);
        return $z ? (string)$z['wert'] : $sonst;
    }
    public static function setzen(string $name, string $wert): void {
        self::tun('INSERT INTO einstellungen(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert', [$name, $wert]);
    }

    /** Verlauf eines Termins (nur Vorgang und wer); $inhalt nur verschlüsselt. */
    public static function verlauf(\PraxisherzModul $k, int $termin, ?int $person, string $was, string $wer, string $inhalt = ''): void {
        self::tun('INSERT INTO verlauf(termin, person, zeit, wer, was, inhalt) VALUES(?, ?, ?, ?, ?, ?)', [$termin, $person, Zeit::jetzt(), mb_substr($wer, 0, 120), $was, $inhalt === '' ? '' : $k->verschluesseln($inhalt, 'termin')]);
    }

    /** Prüfwert (HMAC) zum Wiederfinden ohne Klartext. Der Schlüssel entsteht einmal und liegt verschlüsselt in den Einstellungen. */
    public static function pruefwert(\PraxisherzModul $k, string $klartext): string {
        static $schluessel = [];
        $roh = self::wert('pruefwert');
        if ($roh === '') {
            self::tun("INSERT OR IGNORE INTO einstellungen(name, wert) VALUES('pruefwert', ?)", [$k->verschluesseln(bin2hex(random_bytes(32)), 'pruefwert')]);
            $roh = self::wert('pruefwert');      // ein anderer kann schneller gewesen sein
        }
        return hash_hmac('sha256', $klartext, $schluessel[$roh] ??= $k->entschluesseln($roh, 'pruefwert'));
    }
}
