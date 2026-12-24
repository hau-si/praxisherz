<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** SQLite-Datenbank des Moduls (Ordner, Dokumente, Versionen, Lesebestätigungen, Verlauf, Kühlschränke, Fehlerbuch); Schema über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/qm';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 4;

    /** Ordner beim ersten Start (eigene Gliederung, frei änderbar). */
    public const ORDNER = ['1 Praxisführung und Organisation', '2 Hygiene und Medizinprodukte', '3 Notfallmanagement', '4 Arbeitsschutz',
        '5 Datenschutz und Informationssicherheit', '6 Abläufe (SOP)', '7 Formulare und Checklisten', '8 Mitarbeitende und Einarbeitung'];

    public static function pdo(): \PDO {
        $datei = self::$data . '/qm.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        self::ordner('');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000; PRAGMA secure_delete=ON'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }      // Gelöschtes (Fehlerbuch) auch in der Datei überschreiben
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        return $pdo;
    }

    /** Unterordner des Datenordners (0700), z. B. „bilder“ oder „tmp“. */
    public static function ordner(string $name): string {
        $d = self::$data . ($name === '' ? '' : '/' . $name);
        if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        return $d;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; }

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
            $pdo->exec('CREATE TABLE ordner (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                eltern INTEGER REFERENCES ordner(id),
                name TEXT NOT NULL,
                pos INTEGER NOT NULL DEFAULT 0
            )');
            $pdo->exec('CREATE TABLE dokumente (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ordner INTEGER REFERENCES ordner(id),
                titel TEXT NOT NULL,
                tags TEXT NOT NULL DEFAULT \'\',
                pruef_monate INTEGER NOT NULL DEFAULT 12,
                naechste_pruefung TEXT NOT NULL DEFAULT \'\',
                gueltig INTEGER,
                entwurf INTEGER,
                quelle TEXT NOT NULL DEFAULT \'\',
                archiviert INTEGER NOT NULL DEFAULT 0,
                erstellt INTEGER NOT NULL,
                geaendert INTEGER NOT NULL
            )');
            $pdo->exec('CREATE TABLE versionen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE,
                nummer INTEGER NOT NULL,
                inhalt TEXT NOT NULL,
                text TEXT NOT NULL,
                status TEXT NOT NULL,
                autor TEXT NOT NULL,
                autor_name TEXT NOT NULL,
                erstellt INTEGER NOT NULL,
                geaendert INTEGER NOT NULL,
                notiz TEXT NOT NULL DEFAULT \'\',
                eingereicht INTEGER NOT NULL DEFAULT 0,
                vidiert_von TEXT NOT NULL DEFAULT \'\',
                vidiert_name TEXT NOT NULL DEFAULT \'\',
                vidiert_kuerzel TEXT NOT NULL DEFAULT \'\',
                vidiert_am INTEGER NOT NULL DEFAULT 0,
                UNIQUE (dokument, nummer)
            )');
            $pdo->exec('CREATE TABLE lesepflicht (
                version INTEGER NOT NULL REFERENCES versionen(id) ON DELETE CASCADE,
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                frist TEXT NOT NULL DEFAULT \'\',
                von TEXT NOT NULL,
                am INTEGER NOT NULL,
                gelesen INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (version, login)
            )');
            $pdo->exec('CREATE TABLE verlauf (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE,
                zeit INTEGER NOT NULL,
                wer TEXT NOT NULL,
                was TEXT NOT NULL
            )');
            $pdo->exec('CREATE INDEX lesepflicht_login ON lesepflicht (login, gelesen)');
            $pdo->exec('CREATE INDEX versionen_status ON versionen (status)');
            $st = $pdo->prepare('INSERT INTO ordner (eltern, name, pos) VALUES (NULL, ?, ?)');
            foreach (self::ORDNER as $i => $n) $st->execute([$n, $i]);
        }
        if ($v < 2) {
            // Patientenbefragung: Ziel je Frage (Zehntel, 10–40) und beschlossene Maßnahmen. Die Zahlen selbst kommen aus dem Fragebogen.
            $pdo->exec('CREATE TABLE befragung_ziele (frage TEXT PRIMARY KEY, zehntel INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE massnahmen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                titel TEXT NOT NULL,
                frage TEXT NOT NULL DEFAULT \'\',
                beschlossen TEXT NOT NULL,
                zustaendig TEXT NOT NULL DEFAULT \'\',
                pruefung TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL DEFAULT \'offen\',
                ergebnis TEXT NOT NULL DEFAULT \'\',
                erledigt_am TEXT NOT NULL DEFAULT \'\',
                von TEXT NOT NULL DEFAULT \'\',
                angelegt INTEGER NOT NULL
            )');
        }
        if ($v < 3) self::kuehlschrank($pdo);
        if ($v < 4) self::fehlerbuch($pdo);
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }

    /**
     * Fehler- und Beschwerdebuch (Fehlerbuch.php). Bewusst nur Tage, nie Uhrzeiten, und eine zufällige Nummer statt einer laufenden: Bei Einträgen
     * ohne Namen soll nichts auf die Person oder den Augenblick schließen lassen. login und name sind dann leer.
     * Maßnahmen stehen in der Tabelle der Patientenbefragung; eintrag = 0 gehört zur Befragung.
     */
    private static function fehlerbuch(\PDO $pdo): void {
        $pdo->exec('CREATE TABLE fehlerbuch (
            id INTEGER PRIMARY KEY,
            art TEXT NOT NULL,
            bereich TEXT NOT NULL,
            tag TEXT NOT NULL,
            text TEXT NOT NULL,
            login TEXT NOT NULL DEFAULT \'\',
            name TEXT NOT NULL DEFAULT \'\',
            stand TEXT NOT NULL DEFAULT \'neu\',
            weg TEXT NOT NULL DEFAULT \'\',
            antwort TEXT NOT NULL DEFAULT \'\',
            team INTEGER NOT NULL DEFAULT 0,
            besprochen TEXT NOT NULL DEFAULT \'\',
            ergebnis TEXT NOT NULL DEFAULT \'\',
            erledigt_am TEXT NOT NULL DEFAULT \'\'
        )');
        $pdo->exec('CREATE INDEX fehlerbuch_stand ON fehlerbuch (stand, tag)');
        $pdo->exec('ALTER TABLE massnahmen ADD COLUMN eintrag INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('CREATE INDEX massnahmen_eintrag ON massnahmen (eintrag, status)');
    }

    /**
     * Kühlschranktemperaturen (Kuehl.php). Werte und Bereiche in Hundertstel Grad, Zeiten als Unix-Zeit, Tage als J-M-T.
     * kuehl_werte wird nach der Aufbewahrungsfrist geleert; Tageswerte, Ereignisse und Antworten bleiben für den Nachweis.
     */
    private static function kuehlschrank(\PDO $pdo): void {
        $pdo->exec('CREATE TABLE IF NOT EXISTS einstellungen (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID');
        $pdo->exec('CREATE TABLE kuehlschraenke (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            symbol TEXT NOT NULL DEFAULT \'spritze\',
            erwartet TEXT NOT NULL DEFAULT \'tag\',
            absender TEXT NOT NULL DEFAULT \'\',
            kennung TEXT NOT NULL DEFAULT \'\',
            abstand INTEGER NOT NULL DEFAULT 0,
            pos INTEGER NOT NULL DEFAULT 0,
            angelegt INTEGER NOT NULL,
            aus INTEGER NOT NULL DEFAULT 0
        )');
        // Sollbereich mit Beginn: Eine Änderung gilt ab ihrem Tag, frühere Nachweise bleiben, wie sie waren.
        $pdo->exec('CREATE TABLE kuehl_bereiche (
            kuehlschrank INTEGER NOT NULL REFERENCES kuehlschraenke(id) ON DELETE CASCADE,
            ab TEXT NOT NULL,
            min INTEGER NOT NULL,
            max INTEGER NOT NULL,
            toleranz INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (kuehlschrank, ab)
        ) WITHOUT ROWID');
        $pdo->exec('CREATE TABLE kuehl_werte (
            kuehlschrank INTEGER NOT NULL,
            zeit INTEGER NOT NULL,
            wert INTEGER NOT NULL,
            datei INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (kuehlschrank, zeit)
        ) WITHOUT ROWID');
        $pdo->exec('CREATE TABLE kuehl_tage (
            kuehlschrank INTEGER NOT NULL REFERENCES kuehlschraenke(id) ON DELETE CASCADE,
            tag TEXT NOT NULL,
            min INTEGER NOT NULL,
            max INTEGER NOT NULL,
            anzahl INTEGER NOT NULL,
            erste INTEGER NOT NULL,
            letzte INTEGER NOT NULL,
            PRIMARY KEY (kuehlschrank, tag)
        ) WITHOUT ROWID');
        // art warm|kalt|luecke; ende = erster Wert wieder im Bereich bzw. nach der Lücke, 0 = dauert noch an. offen = Antwort fehlt.
        $pdo->exec('CREATE TABLE kuehl_ereignisse (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kuehlschrank INTEGER NOT NULL REFERENCES kuehlschraenke(id) ON DELETE CASCADE,
            art TEXT NOT NULL,
            beginn INTEGER NOT NULL,
            ende INTEGER NOT NULL DEFAULT 0,
            letzte INTEGER NOT NULL,
            min INTEGER NOT NULL,
            max INTEGER NOT NULL,
            kurz INTEGER NOT NULL DEFAULT 0,
            offen INTEGER NOT NULL DEFAULT 1,
            erneut INTEGER NOT NULL DEFAULT 0,
            aufgehoben INTEGER NOT NULL DEFAULT 0,
            angelegt INTEGER NOT NULL
        )');
        $pdo->exec('CREATE INDEX kuehl_ereignisse_zeit ON kuehl_ereignisse (kuehlschrank, beginn)');
        $pdo->exec('CREATE INDEX kuehl_ereignisse_offen ON kuehl_ereignisse (offen, kuehlschrank)');
        // Antworten werden nie geändert oder gelöscht: Die letzte gilt, frühere stehen weiter im Nachweis. Dazu der Stand der Abweichung beim Antworten.
        $pdo->exec('CREATE TABLE kuehl_antworten (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ereignis INTEGER NOT NULL REFERENCES kuehl_ereignisse(id) ON DELETE CASCADE,
            zeit INTEGER NOT NULL,
            login TEXT NOT NULL,
            name TEXT NOT NULL,
            wahl TEXT NOT NULL,
            text TEXT NOT NULL DEFAULT \'\',
            beginn INTEGER NOT NULL,
            letzte INTEGER NOT NULL,
            min INTEGER NOT NULL,
            max INTEGER NOT NULL
        )');
        $pdo->exec('CREATE INDEX kuehl_antworten_ereignis ON kuehl_antworten (ereignis, id)');
        // status ok|wartet|fehler|beleg|zurueck|verworfen; wartet und fehler behalten die Datei unter kuehl/<id>.csv
        $pdo->exec('CREATE TABLE kuehl_dateien (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            zeit INTEGER NOT NULL,
            name TEXT NOT NULL,
            art TEXT NOT NULL,
            weg TEXT NOT NULL,
            von TEXT NOT NULL DEFAULT \'\',
            betreff TEXT NOT NULL DEFAULT \'\',
            sha256 TEXT NOT NULL,
            status TEXT NOT NULL,
            meldung TEXT NOT NULL DEFAULT \'\',
            kuehlschrank INTEGER NOT NULL DEFAULT 0,
            wunsch INTEGER NOT NULL DEFAULT 0,
            monat TEXT NOT NULL DEFAULT \'\',
            erste INTEGER NOT NULL DEFAULT 0,
            letzte INTEGER NOT NULL DEFAULT 0,
            gesamt INTEGER NOT NULL DEFAULT 0,
            neu INTEGER NOT NULL DEFAULT 0
        )');
        $pdo->exec('CREATE INDEX kuehl_dateien_sha ON kuehl_dateien (sha256)');
        // Bestätigter Aufbau einer CSV-Datei: welche Messreihe zu welchem Kühlschrank gehört
        $pdo->exec('CREATE TABLE kuehl_aufbau (
            schluessel TEXT NOT NULL,
            kuehlschrank INTEGER NOT NULL REFERENCES kuehlschraenke(id) ON DELETE CASCADE,
            reihe TEXT NOT NULL,
            zeit INTEGER NOT NULL,
            wer TEXT NOT NULL,
            PRIMARY KEY (schluessel, kuehlschrank)
        ) WITHOUT ROWID');
    }
}
