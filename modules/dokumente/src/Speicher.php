<?php
declare(strict_types=1);
namespace KienzleDokumente;

/** SQLite-Datenbank des Moduls (Dokumente, Aufgaben, Verlauf, Einstellungen); Schema über user_version. Dateien liegen in <daten>/dateien. */
final class Speicher {
    public static string $data = '/var/lib/kienzle/dokumente';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 1;

    /** Vorgaben der Einstellungen (Tabelle werte). */
    public const VORGABE = ['leer' => '1', 'drehen' => '1', 'ocr' => '1', 'verkleinern' => '1', 'fax' => '1', 'aufbewahren' => '30', 't2med' => '', 'eintrag' => '1', 'kuerzel' => 'n',
        'dringend_arzt' => '1'];

    public static function pdo(): \PDO {
        $datei = self::$data . '/dokumente.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=8000');
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        return $pdo;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; }

    /** Unterordner des Datenordners (0700), angelegt bei Bedarf. */
    public static function ordner(string $name): string {
        $d = self::$data . '/' . $name;
        if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) throw new \RuntimeException('Ordner nicht anlegbar.');
        return $d;
    }

    public static function wert(string $schluessel, ?string $vorgabe = null): string {
        $s = self::pdo()->prepare('SELECT wert FROM werte WHERE schluessel = ?');
        $s->execute([$schluessel]);
        $w = $s->fetchColumn();
        return $w === false ? ($vorgabe ?? (self::VORGABE[$schluessel] ?? '')) : (string)$w;
    }

    public static function setzen(string $schluessel, string $wert): void {
        self::pdo()->prepare('INSERT INTO werte (schluessel, wert) VALUES (?, ?) ON CONFLICT(schluessel) DO UPDATE SET wert = excluded.wert')->execute([$schluessel, $wert]);
    }

    private static function migrieren(\PDO $pdo): void {
        $v = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($v >= self::VERSION) return;
        $pdo->beginTransaction();
        if ($v < 1) {
            // status: neu (wird aufbereitet) | lesen (wartet auf die KI) | offen (Anmeldung) | arzt (liegt bei Ärztin/Arzt) | vidiert (zurück an die Anmeldung)
            //         | erledigt | papierkorb.   p_stand: '' | ki (aus dem Dokument) | hand | gefunden (T2med) | mehrdeutig | unbekannt
            $pdo->exec('CREATE TABLE dokumente (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                quelle TEXT NOT NULL,
                herkunft TEXT NOT NULL DEFAULT \'\',
                eingang INTEGER NOT NULL,
                datei TEXT NOT NULL,
                pruef TEXT NOT NULL DEFAULT \'\',
                seiten INTEGER NOT NULL DEFAULT 0,
                groesse INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT \'neu\',
                vor_papierkorb TEXT NOT NULL DEFAULT \'\',
                schritte TEXT NOT NULL DEFAULT \'\',
                text TEXT NOT NULL DEFAULT \'\',
                art TEXT NOT NULL DEFAULT \'\',
                absender TEXT NOT NULL DEFAULT \'\',
                datum TEXT NOT NULL DEFAULT \'\',
                betreff TEXT NOT NULL DEFAULT \'\',
                zusammenfassung TEXT NOT NULL DEFAULT \'\',
                dringend INTEGER NOT NULL DEFAULT 0,
                dringend_grund TEXT NOT NULL DEFAULT \'\',
                ki_stand TEXT NOT NULL DEFAULT \'\',
                ki_versuche INTEGER NOT NULL DEFAULT 0,
                ki_zeit INTEGER NOT NULL DEFAULT 0,
                ki_fehler TEXT NOT NULL DEFAULT \'\',
                p_vorname TEXT NOT NULL DEFAULT \'\',
                p_nachname TEXT NOT NULL DEFAULT \'\',
                p_geb TEXT NOT NULL DEFAULT \'\',
                p_nummer TEXT NOT NULL DEFAULT \'\',
                p_pid TEXT NOT NULL DEFAULT \'\',
                p_stand TEXT NOT NULL DEFAULT \'\',
                p_treffer TEXT NOT NULL DEFAULT \'\',
                arzt TEXT NOT NULL DEFAULT \'\',
                arzt_name TEXT NOT NULL DEFAULT \'\',
                arzt_von TEXT NOT NULL DEFAULT \'\',
                arzt_frage TEXT NOT NULL DEFAULT \'\',
                arzt_zeit INTEGER NOT NULL DEFAULT 0,
                vidiert_von TEXT NOT NULL DEFAULT \'\',
                vidiert_name TEXT NOT NULL DEFAULT \'\',
                vidiert_zeit INTEGER NOT NULL DEFAULT 0,
                vidiert_notiz TEXT NOT NULL DEFAULT \'\',
                dok_ok INTEGER NOT NULL DEFAULT 0,
                eintrag_ok INTEGER NOT NULL DEFAULT 0,
                abgelegt INTEGER NOT NULL DEFAULT 0,
                abgelegt_von TEXT NOT NULL DEFAULT \'\',
                fehler TEXT NOT NULL DEFAULT \'\',
                erledigt INTEGER NOT NULL DEFAULT 0,
                erledigt_von TEXT NOT NULL DEFAULT \'\',
                geaendert INTEGER NOT NULL DEFAULT 0
            )');
            $pdo->exec('CREATE INDEX dokumente_status ON dokumente (status, eingang)');
            $pdo->exec('CREATE INDEX dokumente_pruef ON dokumente (pruef)');
            // fuer: Anmeldename oder leer = alle an der Anmeldung
            $pdo->exec('CREATE TABLE aufgaben (id INTEGER PRIMARY KEY AUTOINCREMENT, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, text TEXT NOT NULL,
                fuer TEXT NOT NULL DEFAULT \'\', fuer_name TEXT NOT NULL DEFAULT \'\', faellig TEXT NOT NULL DEFAULT \'\', erstellt INTEGER NOT NULL, von TEXT NOT NULL,
                erledigt INTEGER NOT NULL DEFAULT 0, erledigt_von TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE INDEX aufgaben_offen ON aufgaben (erledigt, fuer)');
            $pdo->exec('CREATE TABLE verlauf (id INTEGER PRIMARY KEY AUTOINCREMENT, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, zeit INTEGER NOT NULL, wer TEXT NOT NULL, text TEXT NOT NULL)');
            $pdo->exec('CREATE INDEX verlauf_dokument ON verlauf (dokument, id)');
            $pdo->exec('CREATE TABLE werte (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL)');
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
        $pdo->commit();
    }
}
