<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * SQLite-Datenbank des Moduls (Geräte, Untersuchungen, Bilder, Messwerte, Befundbausteine, Einstellungen); Schema über user_version.
 * Befunde und T2med-Zugänge liegen nur verschlüsselt (Modulschlüssel der Basis) darin. Der Datenordner gehört allein ph-sono (0700).
 * Der Hintergrunddienst (lib/sonodienst.py) liest und schreibt dieselbe Datei; das Schema legt nur diese Klasse an.
 */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/sono';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 13;

    public static function pdo(): \PDO {
        $datei = self::$data . '/sono.db';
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
            $pdo->exec('CREATE TABLE einstellungen (name TEXT PRIMARY KEY, wert TEXT NOT NULL)');
            // Sonogeräte: „ae“ = Name, mit dem sich das Gerät meldet; „server_ae“ = Name, unter dem es diesen Server anspricht (eigene Warteliste je Gerät);
            // „plaetze“ = Arbeitsplätze der Basis (Kennungen mit Komma), an denen dieses Gerät vorgewählt ist; „profil“ = Zuordnung der Messwerte (JSON).
            $pdo->exec('CREATE TABLE geraete (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                ae TEXT NOT NULL UNIQUE,
                server_ae TEXT NOT NULL UNIQUE,
                plaetze TEXT NOT NULL DEFAULT \'\',
                zeichensatz TEXT NOT NULL DEFAULT \'latin1\',
                profil TEXT NOT NULL DEFAULT \'{}\',
                aktiv INTEGER NOT NULL DEFAULT 1,
                gesehen INTEGER NOT NULL DEFAULT 0
            )');
            // Geräte, die Bilder geschickt haben, aber nicht eingerichtet sind (nur der Name, keine Bilder)
            $pdo->exec('CREATE TABLE unbekannt (ae TEXT PRIMARY KEY, zeit INTEGER NOT NULL, zahl INTEGER NOT NULL DEFAULT 1)');
            // Start aus T2med: Patient und Zugriffstoken (verschlüsselt) je Kontext, höchstens 4 Stunden; Startcodes einmalig, 5 Minuten
            $pdo->exec('CREATE TABLE kontexte (kontext TEXT PRIMARY KEY, patient TEXT NOT NULL, token TEXT NOT NULL, bis INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE starts (hash TEXT PRIMARY KEY, kontext TEXT NOT NULL, bis INTEGER NOT NULL)');
            // status: warteliste (Auftrag steht am Gerät), bilder (Bilder da, Befund offen), befund (Befund begonnen), uebertragen, abgebrochen
            // quelle: t2med (Auftrag aus der Patientenakte), hand (von Hand angelegt), geraet (Bilder ohne Auftrag), import (aus einem alten Bilderordner übernommen)
            $pdo->exec('CREATE TABLE studien (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nr TEXT NOT NULL UNIQUE,
                uid TEXT NOT NULL UNIQUE,
                art TEXT NOT NULL,
                geraet INTEGER NOT NULL DEFAULT 0,
                quelle TEXT NOT NULL DEFAULT \'hand\',
                pid TEXT NOT NULL DEFAULT \'\',
                nummer TEXT NOT NULL DEFAULT \'\',
                name TEXT NOT NULL,
                vorname TEXT NOT NULL DEFAULT \'\',
                nachname TEXT NOT NULL DEFAULT \'\',
                geburtsdatum TEXT NOT NULL DEFAULT \'\',
                geschlecht TEXT NOT NULL DEFAULT \'\',
                kontext TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL DEFAULT \'warteliste\',
                erstellt INTEGER NOT NULL,
                erstellt_von TEXT NOT NULL DEFAULT \'\',
                bilder_zeit INTEGER NOT NULL DEFAULT 0,
                befund TEXT NOT NULL DEFAULT \'\',
                befund_von TEXT NOT NULL DEFAULT \'\',
                befund_zeit INTEGER NOT NULL DEFAULT 0,
                dok_ok INTEGER NOT NULL DEFAULT 0,
                uebertragen INTEGER NOT NULL DEFAULT 0,
                uebertragen_von TEXT NOT NULL DEFAULT \'\',
                fehler TEXT NOT NULL DEFAULT \'\',
                pdf_abgelegt INTEGER NOT NULL DEFAULT 0
            )');
            $pdo->exec('CREATE INDEX studien_status ON studien (status, erstellt)');
            $pdo->exec('CREATE INDEX studien_patient ON studien (nummer, erstellt)');
            // art: bild, clip (Film mit Standbild), einzel (Einzelbild aus einem Clip); pdf = fürs PDF gewählt; abgelegt = im Netzwerkordner (Auftrag erteilt)
            $pdo->exec('CREATE TABLE bilder (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                studie INTEGER NOT NULL REFERENCES studien(id) ON DELETE CASCADE,
                nr INTEGER NOT NULL,
                art TEXT NOT NULL DEFAULT \'bild\',
                datei TEXT NOT NULL,
                film TEXT NOT NULL DEFAULT \'\',
                sop TEXT NOT NULL DEFAULT \'\',
                zeit INTEGER NOT NULL,
                pdf INTEGER NOT NULL DEFAULT 0,
                abgelegt INTEGER NOT NULL DEFAULT 0,
                breite INTEGER NOT NULL DEFAULT 0,
                hoehe INTEGER NOT NULL DEFAULT 0
            )');
            $pdo->exec('CREATE INDEX bilder_studie ON bilder (studie, nr)');
            $pdo->exec('CREATE INDEX bilder_sop ON bilder (sop)');
            // Messwerte, die das Gerät als Messbericht mitschickt (roh, wie empfangen; die Zuordnung zu den Standardwerten steht im Geräteprofil)
            $pdo->exec('CREATE TABLE messwerte (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                studie INTEGER NOT NULL REFERENCES studien(id) ON DELETE CASCADE,
                sop TEXT NOT NULL DEFAULT \'\',
                code TEXT NOT NULL DEFAULT \'\',
                schema TEXT NOT NULL DEFAULT \'\',
                bedeutung TEXT NOT NULL DEFAULT \'\',
                wert REAL NOT NULL,
                einheit TEXT NOT NULL DEFAULT \'\',
                pfad TEXT NOT NULL DEFAULT \'\'
            )');
            $pdo->exec('CREATE INDEX messwerte_studie ON messwerte (studie)');
            // Übernahme alter Bilderordner: Patientenangaben aus GDT-Dateien, bis die Bilder dazu eingelesen sind
            $pdo->exec('CREATE TABLE import_patienten (nummer TEXT PRIMARY KEY, name TEXT NOT NULL, vorname TEXT NOT NULL DEFAULT \'\', nachname TEXT NOT NULL DEFAULT \'\', geburtsdatum TEXT NOT NULL DEFAULT \'\', geschlecht TEXT NOT NULL DEFAULT \'\')');
            // Von der Praxis geänderte Befundbausteine je Untersuchungsart (fehlt die Zeile, gilt die mitgelieferte Fassung)
            $pdo->exec('CREATE TABLE bausteine (art TEXT PRIMARY KEY, daten TEXT NOT NULL, geaendert INTEGER NOT NULL, geaendert_von TEXT NOT NULL DEFAULT \'\')');
        }
        if ($v < 2) {
            // ziel: wohin der Start aus T2med führt ('' = wie bisher, 'archiv', 'neu:<art>'); tiff_ok: Bilder-TIFF liegt schon in der Akte
            $pdo->exec("ALTER TABLE starts ADD COLUMN ziel TEXT NOT NULL DEFAULT ''");
            $pdo->exec('ALTER TABLE studien ADD COLUMN tiff_ok INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 3) {
            // Was schon an T2med ging: art dx (schluessel = ICD-Code, rel akut|dauerhaft) oder proc (schluessel = Prüfsumme des Textes); patient = n:<Nummer> | p:<Kennung> | h:<Prüfsumme>
            $pdo->exec('CREATE TABLE gesendet (id INTEGER PRIMARY KEY AUTOINCREMENT, studie INTEGER NOT NULL, patient TEXT NOT NULL, art TEXT NOT NULL, schluessel TEXT NOT NULL, rel TEXT NOT NULL DEFAULT \'\', zeit INTEGER NOT NULL)');
            $pdo->exec('CREATE INDEX gesendet_patient ON gesendet (patient, art, schluessel)');
        }
        if ($v < 4) {
            // Auslagern: nas = Ort der Datei im Netzwerkordner (JSON z = Ziel, o = Ordner, n = Dateiname); ausgelagert = Zeit, seit der die große
            // Datei nur noch dort liegt (Vorschaubild bleibt); geholt = Zeit des Zurückholens; hol_job/hol_zeit = laufende Anfrage an die Basis
            foreach (["nas TEXT NOT NULL DEFAULT ''", 'ausgelagert INTEGER NOT NULL DEFAULT 0', 'geholt INTEGER NOT NULL DEFAULT 0', "hol_job TEXT NOT NULL DEFAULT ''", 'hol_zeit INTEGER NOT NULL DEFAULT 0'] as $spalte) $pdo->exec('ALTER TABLE bilder ADD COLUMN ' . $spalte);
        }
        if ($v < 5) {
            // Kürzel des Akteneintrags: T2med führt Sonographie als Karteikartentyp „s“ (Angabe des Nutzers); die frühere Vorgabe „SONO“ kennt T2med nicht.
            $pdo->exec("UPDATE einstellungen SET wert = 's' WHERE name = 'akte_kuerzel' AND wert = 'SONO'");
        }
        if ($v < 6) {
            // Schneller Start aus T2med: Patient wird nach der Antwort an den Starter geladen (laedt), Fehler für den Browser (fehler).
            $spalten = array_column($pdo->query('PRAGMA table_info(starts)')->fetchAll(), 'name');
            if (!in_array('laedt', $spalten, true)) $pdo->exec('ALTER TABLE starts ADD COLUMN laedt INTEGER NOT NULL DEFAULT 0');
            if (!in_array('fehler', $spalten, true)) $pdo->exec("ALTER TABLE starts ADD COLUMN fehler TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 7) {
            // Frühere Einstellung „akte_tiff“ (an = Bilder zusätzlich als TIFF) einmal in „akte_bilder“ übernehmen und entfernen.
            $pdo->exec("INSERT OR IGNORE INTO einstellungen (name, wert) SELECT 'akte_bilder', 'tiff' FROM einstellungen WHERE name = 'akte_tiff' AND wert = '1'");
            $pdo->exec("DELETE FROM einstellungen WHERE name = 'akte_tiff'");
        }
        // Wie der Befund in die Akte kam, wenn nicht einfach über den Aufruf („per GDT, weil …“)
        if ($v < 8 && !in_array('akte_weg', array_column($pdo->query('PRAGMA table_info(studien)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE studien ADD COLUMN akte_weg TEXT NOT NULL DEFAULT ''");
        if ($v < 9) {
            // Patientenkarte und Übersicht des Patienten suchen über Nummer und Geburtsdatum, ohne alle Untersuchungen zu lesen
            $pdo->exec("CREATE INDEX IF NOT EXISTS studien_nummer ON studien (ltrim(nummer, '0'))");
            $pdo->exec('CREATE INDEX IF NOT EXISTS studien_geb ON studien (geburtsdatum)');
        }
        if ($v < 10) {
            // Abschnitt „Darm“ auch in eigene Bausteine des Abdomens (hinter die Aorta bzw. vor die Harnblase, sonst ans Ende); eigene Darm-Abschnitte bleiben
            $d = json_decode((string)$pdo->query("SELECT daten FROM bausteine WHERE art = 'abdomen'")->fetchColumn(), true);
            $namen = is_array($d) && is_array($d['organe'] ?? null) ? array_map(static fn($o) => (string)($o['name'] ?? ''), $d['organe']) : [];
            if ($namen && !preg_grep('/darm/iu', $namen) && !in_array('darm', array_column($d['organe'], 'id'), true)) {
                $wo = count($namen);
                foreach (['/^aorta/iu' => 1, '/^harnblase/iu' => 0] as $m => $dazu) if ($t = preg_grep($m, $namen)) { $wo = array_key_first($t) + $dazu; break; }
                array_splice($d['organe'], $wo, 0, [Bausteine::DARM + ['nur' => '']]);
                $pdo->prepare("UPDATE bausteine SET daten = ? WHERE art = 'abdomen'")->execute([(string)json_encode($d, JSON_UNESCAPED_UNICODE)]);
            }
        }
        if ($v < 11) {
            // Vereinbarte Kontrolle, die für den Recall der Basis gemeldet wurde (Recall::merken); recall_offen = 1: noch nicht übergeben
            $spalten = array_column($pdo->query('PRAGMA table_info(studien)')->fetchAll(), 'name');
            if (!in_array('recall', $spalten, true)) $pdo->exec("ALTER TABLE studien ADD COLUMN recall TEXT NOT NULL DEFAULT ''");
            if (!in_array('recall_offen', $spalten, true)) $pdo->exec('ALTER TABLE studien ADD COLUMN recall_offen INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE INDEX IF NOT EXISTS studien_recall ON studien (recall_offen) WHERE recall_offen = 1');
            $pdo->exec('CREATE TABLE IF NOT EXISTS recall_weg (kennung TEXT PRIMARY KEY)');          // gelöschte Untersuchungen, deren Rückzug noch nicht geschrieben ist
        }
        if ($v < 12) {
            // Was beim Schreiben in die Akte schon sicher steht und was offen ist (PraxisherzMarke)
            $spalten = array_column($pdo->query('PRAGMA table_info(studien)')->fetchAll(), 'name');
            if (!in_array('marke', $spalten, true)) $pdo->exec("ALTER TABLE studien ADD COLUMN marke TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 13) {
            // Adresse des Geräts: eingetragen (ip, leer = nicht geprüft), zuletzt gesehen und zuletzt abgewiesen (sein Name kam von einer anderen Adresse)
            $spalten = array_column($pdo->query('PRAGMA table_info(geraete)')->fetchAll(), 'name');
            foreach (["ip TEXT NOT NULL DEFAULT ''", "ip_gesehen TEXT NOT NULL DEFAULT ''", "ip_fremd TEXT NOT NULL DEFAULT ''", 'ip_fremd_zeit INTEGER NOT NULL DEFAULT 0'] as $neu)
                if (!in_array(strstr($neu, ' ', true), $spalten, true)) $pdo->exec("ALTER TABLE geraete ADD COLUMN $neu");
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
