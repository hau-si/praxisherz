<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * SQLite-Datenbank des Moduls (Gespräche, Aufnahmen, Aufgaben für den Empfang, Startcodes, Einstellungen); Schema über user_version. Patient, Gespräch, Entwurf und
 * T2med-Zugang liegen nur verschlüsselt (Modulschlüssel der Basis) darin, der Ton nie. Der Datenordner gehört allein ph-doku (0700).
 */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/doku';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 2;

    public static function pdo(): \PDO {
        $datei = self::$data . '/doku.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA secure_delete=ON; PRAGMA busy_timeout=5000'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        return $pdo;
    }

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

    /** Lesen, Entscheiden und Schreiben in einem Schritt: Die Schreibsperre steht, bevor $tun liest. */
    public static function ganz(\Closure $tun): mixed {
        $pdo = self::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $r = $tun($pdo);
            $pdo->exec('COMMIT');
            return $r;
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
    }

    private static function migrieren(\PDO $pdo): void {
        $fassung = static fn(): int => (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($fassung() >= self::VERSION) return;
        // Zuerst die Schreibsperre, dann die Fassung noch einmal lesen: Umstellen darf nur einer (Test tests/php/gleichzeitig_oeffnen.php).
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
            $pdo->exec('CREATE TABLE einstellungen (name TEXT PRIMARY KEY, wert TEXT NOT NULL)');
            // Start aus T2med: Patient und Zugriffstoken (beide verschlüsselt) je Kontext; Startcodes einmalig
            $pdo->exec('CREATE TABLE kontexte (kontext TEXT PRIMARY KEY, patient TEXT NOT NULL, token TEXT NOT NULL, bis INTEGER NOT NULL)');
            $pdo->exec("CREATE TABLE starts (hash TEXT PRIMARY KEY, kontext TEXT NOT NULL, bis INTEGER NOT NULL, laedt INTEGER NOT NULL DEFAULT 0, fehler TEXT NOT NULL DEFAULT '')");
            // stand: offen | uebertragen. g_nr und e_nr zählen die Fassungen von Gespräch und Entwurf (zwei Fenster). patient, gespraech, entwurf: verschlüsselt.
            // gdt = Kennung der Datei für T2med, gdt_stand = Quittung des PCs dazu ('' = noch keine, ok, fehler).
            // probe = 1: noch ohne Patient (geht so nie in die Akte, Sitzungen::zuordnen).
            // e_stand: '' | wartet | fehler; e_quelle = Prüfwert des Gesprächs, aus dem der Entwurf stammt; hand = von Hand geändert.
            $pdo->exec("CREATE TABLE sitzungen (
                id TEXT PRIMARY KEY,
                stand TEXT NOT NULL DEFAULT 'offen',
                probe INTEGER NOT NULL DEFAULT 0,
                kontext TEXT NOT NULL DEFAULT '',
                patient TEXT NOT NULL DEFAULT '',
                gespraech TEXT NOT NULL DEFAULT '',
                g_nr INTEGER NOT NULL DEFAULT 1,
                entwurf TEXT NOT NULL DEFAULT '',
                e_nr INTEGER NOT NULL DEFAULT 1,
                e_stand TEXT NOT NULL DEFAULT '',
                e_quelle TEXT NOT NULL DEFAULT '',
                e_fehler TEXT NOT NULL DEFAULT '',
                e_versuche INTEGER NOT NULL DEFAULT 0,
                e_zeit INTEGER NOT NULL DEFAULT 0,
                hand INTEGER NOT NULL DEFAULT 0,
                marke TEXT NOT NULL DEFAULT '',
                akte_weg TEXT NOT NULL DEFAULT '',
                gdt TEXT NOT NULL DEFAULT '',
                gdt_stand TEXT NOT NULL DEFAULT '',
                gdt_text TEXT NOT NULL DEFAULT '',
                fehler TEXT NOT NULL DEFAULT '',
                einverstanden INTEGER NOT NULL DEFAULT 0,
                einverstanden_von TEXT NOT NULL DEFAULT '',
                erstellt INTEGER NOT NULL,
                erstellt_von TEXT NOT NULL DEFAULT '',
                geaendert INTEGER NOT NULL,
                uebertragen INTEGER NOT NULL DEFAULT 0,
                uebertragen_von TEXT NOT NULL DEFAULT ''
            )");
            $pdo->exec('CREATE INDEX sitzungen_stand ON sitzungen (stand, geaendert)');
            // stand: laeuft | wartet (auf die KI) | fertig | leer (kein Text erkannt) | fehler | verworfen; datei = zufälliger Name im flüchtigen Ordner
            $pdo->exec("CREATE TABLE aufnahmen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sitzung TEXT NOT NULL REFERENCES sitzungen(id) ON DELETE CASCADE,
                nr INTEGER NOT NULL,
                fenster TEXT NOT NULL DEFAULT '',
                datei TEXT NOT NULL,
                stand TEXT NOT NULL DEFAULT 'laeuft',
                fehler TEXT NOT NULL DEFAULT '',
                versuche INTEGER NOT NULL DEFAULT 0,
                zeit INTEGER NOT NULL DEFAULT 0,
                beginn INTEGER NOT NULL,
                UNIQUE (sitzung, nr)
            )");
            $pdo->exec("CREATE INDEX aufnahmen_offen ON aufnahmen (stand) WHERE stand IN ('laeuft', 'wartet')");
        }
        if ($v < 2) {
            // ziel: '' = Gespräch | diktat (kommt unter das Gespräch) | Feld des Entwurfs (Diktat direkt hinein)
            $pdo->exec("ALTER TABLE aufnahmen ADD COLUMN ziel TEXT NOT NULL DEFAULT ''");
            // diktate: je Feld, was hineindiktiert wurde (verschlüsselt); ein neuer Entwurf der KI lässt es stehen
            $pdo->exec("ALTER TABLE sitzungen ADD COLUMN diktate TEXT NOT NULL DEFAULT ''");
            // Vorschläge der KI für „Danach zu tun“: a_stand, a_quelle … wie beim Entwurf, vorschlaege verschlüsselt
            foreach (['vorschlaege', 'a_stand', 'a_quelle', 'a_fehler'] as $f) $pdo->exec("ALTER TABLE sitzungen ADD COLUMN $f TEXT NOT NULL DEFAULT ''");
            foreach (['a_versuche', 'a_zeit'] as $f) $pdo->exec("ALTER TABLE sitzungen ADD COLUMN $f INTEGER NOT NULL DEFAULT 0");
            // Aufgaben für den Empfang: überleben das Gespräch. gabe = ein Klick auf „An den Empfang geben“; patient und text verschlüsselt. stand: offen | erledigt
            $pdo->exec("CREATE TABLE aufgaben (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                gabe TEXT NOT NULL,
                sitzung TEXT NOT NULL,
                patient TEXT NOT NULL,
                text TEXT NOT NULL,
                stand TEXT NOT NULL DEFAULT 'offen',
                von TEXT NOT NULL DEFAULT '',
                zeit INTEGER NOT NULL,
                erledigt INTEGER NOT NULL DEFAULT 0,
                erledigt_von TEXT NOT NULL DEFAULT ''
            )");
            $pdo->exec('CREATE INDEX aufgaben_stand ON aufgaben (stand, zeit)');
            $pdo->exec('CREATE INDEX aufgaben_sitzung ON aufgaben (sitzung)');
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
