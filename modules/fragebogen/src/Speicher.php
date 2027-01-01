<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * SQLite-Datenbank des Moduls (Fragebögen, Einladungen, Einstellungen); Schema über user_version. Antworten und geheime Schlüssel
 * liegen nur verschlüsselt (Modulschlüssel der Basis) darin. Der Datenordner gehört allein ph-fragebogen (0700).
 */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/fragebogen';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 27;

    public static function pdo(): \PDO {
        $datei = self::$data . '/fragebogen.db';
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

    /** Stand eines Dienstes: Änderungen sofort, sonst nur alle fünf Minuten die neue Uhrzeit. Er läuft jede Minute, das soll die Platte nicht spüren. */
    public static function stand(string $name, array $neu, ?array $alt): void {
        $ohne = static fn(array $x): array => array_diff_key($x, ['zeit' => 1]);
        $her = (int)$neu['zeit'] - (int)($alt['zeit'] ?? 0);
        if ($alt === null || $her < 0 || $her >= 300 || $ohne($alt) !== $ohne($neu)) self::setzen($name, (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
    }

    /** Verschlüsseltes Paket vormerken. false = genau dieses war schon da. Der Schlüssel des Absenders (epk, kem) ist je Sendung neu und geht in die Verschlüsselung ein. */
    public static function paketNeu(array $paket): bool {
        $teil = static fn(string $f): string => (string)base64_decode(is_string($paket[$f] ?? null) ? $paket[$f] : '', true);
        $s = self::pdo()->prepare('INSERT OR IGNORE INTO pakete (pruef, zeit) VALUES (?, CAST(? AS INTEGER))');
        $s->execute([hash('sha256', $teil('epk') . $teil('kem')), time()]);
        return $s->rowCount() === 1;
    }

    /** Mehrere Angaben zusammen speichern: scheitert eine, bleibt alles, wie es war. */
    public static function zusammen(callable $tun): void {
        self::pdo()->beginTransaction();
        try { $tun(); self::pdo()->commit(); } catch (\Throwable $x) { self::pdo()->rollBack(); throw $x; }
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
            $pdo->exec('CREATE TABLE boegen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                titel TEXT NOT NULL,
                kurz TEXT NOT NULL DEFAULT \'\',
                daten TEXT NOT NULL,
                aktiv INTEGER NOT NULL DEFAULT 1,
                muster TEXT NOT NULL DEFAULT \'\',
                version INTEGER NOT NULL DEFAULT 1,
                geaendert INTEGER NOT NULL,
                geaendert_von TEXT NOT NULL DEFAULT \'\'
            )');
            // status: neu (noch nicht im Briefkasten), offen, ausgefuellt, abgelegt, abgelaufen, zurueckgezogen
            $pdo->exec('CREATE TABLE einladungen (
                id TEXT PRIMARY KEY,
                bogen_id INTEGER NOT NULL,
                titel TEXT NOT NULL,
                bogen TEXT NOT NULL,
                pid TEXT NOT NULL DEFAULT \'\',
                name TEXT NOT NULL,
                geburtsdatum TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL DEFAULT \'\',
                schluessel TEXT NOT NULL,
                geheim TEXT NOT NULL,
                sms_hash TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL DEFAULT \'neu\',
                weg_offen INTEGER NOT NULL DEFAULT 0,
                wege TEXT NOT NULL DEFAULT \'\',
                ablauf INTEGER NOT NULL,
                erstellt INTEGER NOT NULL,
                erstellt_von TEXT NOT NULL DEFAULT \'\',
                ausgefuellt INTEGER NOT NULL DEFAULT 0,
                antworten TEXT NOT NULL DEFAULT \'\',
                geb_ok INTEGER NOT NULL DEFAULT -1,
                freigegeben_von TEXT NOT NULL DEFAULT \'\',
                punkte INTEGER,
                abgelegt INTEGER NOT NULL DEFAULT 0,
                abgelegt_von TEXT NOT NULL DEFAULT \'\',
                geaendert INTEGER NOT NULL
            )');
            $pdo->exec('CREATE INDEX einladungen_status ON einladungen (status, geaendert)');
            // Start aus T2med: Patient und Zugriffstoken (verschlüsselt) je Kontext, höchstens 4 Stunden; Startcodes einmalig, 5 Minuten
            $pdo->exec('CREATE TABLE kontexte (kontext TEXT PRIMARY KEY, patient TEXT NOT NULL, token TEXT NOT NULL, bis INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE starts (hash TEXT PRIMARY KEY, kontext TEXT NOT NULL, bis INTEGER NOT NULL)');
        }
        if ($v < 2) {
            // Geschlecht des Patienten (w/m/d/''), für Fragen nur für bestimmte Patienten; geht nie in den Briefkasten.
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN geschlecht TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 3) {
            // Aufträge an den Nachrichten-Ausgang der Basis (art, job, zeit), damit der Stand jeder SMS/E-Mail sichtbar ist.
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN nachrichten TEXT NOT NULL DEFAULT \'[]\'');
        }
        if ($v < 4) {
            // Archiv: ausgeblendet aus den übrigen Reitern, bleibt bis zur eingestellten Löschfrist.
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN archiviert INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 5) {
            // QR-Code am Unterschriftenpad: Kennung des letzten Auftrags, damit „Vom Pad nehmen“ ihn beenden kann.
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN pad TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 6) {
            // Automatische Übertragung nach T2med: abweichende Kontaktdaten zur Entscheidung (JSON, verschlüsselt), letzter Fehler, letzter Versuch.
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN kontakt_offen TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN auto_fehler TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN auto_versuch INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 7) {
            // Tablets der Praxis (Geheimnis verschlüsselt; „gesehen“ und „auftrag“ meldet der Briefkasten), Post an den Briefkasten
            // (Aufträge und Rücknahmen bis zum nächsten Abgleich) und die anonymen Bewertungen (nur Tag, Zahlenwerte offen, Freitext verschlüsselt).
            $pdo->exec('ALTER TABLE einladungen ADD COLUMN tablet TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('CREATE TABLE tablets (id TEXT PRIMARY KEY, name TEXT NOT NULL, geheim TEXT NOT NULL, erstellt INTEGER NOT NULL, gesehen INTEGER NOT NULL DEFAULT 0, auftrag TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE TABLE tablet_post (nr INTEGER PRIMARY KEY AUTOINCREMENT, art TEXT NOT NULL, daten TEXT NOT NULL)');
            $pdo->exec('CREATE TABLE bewertungen (id INTEGER PRIMARY KEY AUTOINCREMENT, tag TEXT NOT NULL, quelle TEXT NOT NULL DEFAULT \'\', werte TEXT NOT NULL, text TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE INDEX bewertungen_tag ON bewertungen (tag)');
        }
        if ($v < 8) {
            // Scores (Beschreibung als JSON), Favoriten je Benutzer, gemerkte Angaben je Patient (verschlüsselt) und der
            // Verlauf der gerechneten Scores. „patient“ ist nur ein Abdruck (T2med-Kennung bzw. Name und Geburtsdatum), der Inhalt ist verschlüsselt.
            $pdo->exec('CREATE TABLE scores (id INTEGER PRIMARY KEY AUTOINCREMENT, titel TEXT NOT NULL, kurz TEXT NOT NULL DEFAULT \'\', daten TEXT NOT NULL,
                aktiv INTEGER NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1, geaendert INTEGER NOT NULL, geaendert_von TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE TABLE score_favoriten (benutzer TEXT NOT NULL, score_id INTEGER NOT NULL, PRIMARY KEY (benutzer, score_id))');
            $pdo->exec('CREATE TABLE score_angaben (patient TEXT PRIMARY KEY, daten TEXT NOT NULL, geaendert INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE score_ergebnisse (id INTEGER PRIMARY KEY AUTOINCREMENT, patient TEXT NOT NULL, score_id INTEGER NOT NULL, zeit INTEGER NOT NULL,
                von TEXT NOT NULL DEFAULT \'\', daten TEXT NOT NULL, abgelegt INTEGER NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE INDEX score_ergebnisse_patient ON score_ergebnisse (patient, zeit)');
            // Start aus T2med mit dem Knopf „Scores“ (Schema praxisherz-scores) führt gleich auf die Score-Seite.
            $pdo->exec('ALTER TABLE starts ADD COLUMN ziel TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 9) {
            // Mitgelieferte Scores (Ordner „scores“ des Moduls): Merkliste, welche schon angelegt wurden, damit gelöschte nicht wiederkommen.
            $pdo->exec('CREATE TABLE score_muster (name TEXT PRIMARY KEY)');
        }
        if ($v < 10) {
            // Schneller Start aus T2med: Patient wird nach der Antwort an den Starter geladen (laedt), Fehler für den Browser (fehler).
            $spalten = array_column($pdo->query('PRAGMA table_info(starts)')->fetchAll(), 'name');
            if (!in_array('laedt', $spalten, true)) $pdo->exec('ALTER TABLE starts ADD COLUMN laedt INTEGER NOT NULL DEFAULT 0');
            if (!in_array('fehler', $spalten, true)) $pdo->exec("ALTER TABLE starts ADD COLUMN fehler TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 11) {
            // Mehrere Fragebögen in einer Einladung: „teile“ = Teile des Sammelbogens (JSON), „gruppe“ = Kennung der ursprünglichen Einladung
            // bei den nach dem Eingang aufgeteilten Bögen. Favoriten und Reihenfolge der Kacheln je Benutzer; gespeicherte Gruppen für alle.
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('teile', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN teile TEXT NOT NULL DEFAULT ''");
            if (!in_array('gruppe', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN gruppe TEXT NOT NULL DEFAULT ''");
            $pdo->exec('CREATE TABLE IF NOT EXISTS bogen_wahl (benutzer TEXT NOT NULL, bogen_id INTEGER NOT NULL, pos INTEGER NOT NULL DEFAULT 0, favorit INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (benutzer, bogen_id))');
            $pdo->exec('CREATE TABLE IF NOT EXISTS gruppen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, boegen TEXT NOT NULL, geaendert INTEGER NOT NULL, geaendert_von TEXT NOT NULL DEFAULT \'\')');
        }
        if ($v < 12) {
            // Patient aus dem Telefonbuch (Patientenwahl der Basis): Patientennummer für die Ablage ohne Aufruf aus der Akte.
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('nummer', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN nummer TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 13) {
            // Vertretungsanfrage der Basis: Einladung an eine andere Praxis (Kennung des Auftrags, Urlaube mit Praxistagen; JSON). Nie in den Listen.
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('vertretung', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN vertretung TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 14) {
            // Meldung ans Verzeichnis gescheitert, wird nachgeholt (Zentral::nachholen)
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('zentral_offen', $spalten, true)) $pdo->exec('ALTER TABLE einladungen ADD COLUMN zentral_offen INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 15) {
            // wie der Bogen in die Akte kam, wenn nicht einfach über den Aufruf aus T2med („per GDT, weil …“)
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('akte_weg', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN akte_weg TEXT NOT NULL DEFAULT ''");
            // Ausgang der letzten Ablage ungeklärt (Zeit; 0 = nein) und PC, an dem der Bogen verschickt wurde (GDT-Datei im Hintergrund)
            if (!in_array('unklar', $spalten, true)) $pdo->exec('ALTER TABLE einladungen ADD COLUMN unklar INTEGER NOT NULL DEFAULT 0');
            if (!in_array('platz', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN platz TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 16) {
            // „Daten prüfen“ am Tablet: Auftrag und Antwort (verschlüsselt) an der internen Einladung (Daten::MARKE in „vertretung“), nie in den Listen.
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('daten', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN daten TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 17) {
            // Feste Links ohne Patientenbezug (FesteLinks): eine Adresse je Bogen mit eigenem Schlüsselpaar, die Stände des Bogens, mit denen noch Antworten
            // unterwegs sein können, und an der Einladung „fest“ = neuer Patient, abgelehnte Vorschläge (JSON).
            $pdo->exec('CREATE TABLE IF NOT EXISTS feste_links (id TEXT PRIMARY KEY, bogen_id INTEGER NOT NULL UNIQUE, name TEXT NOT NULL UNIQUE, schluessel TEXT NOT NULL, geheim TEXT NOT NULL,
                an INTEGER NOT NULL DEFAULT 1, erstellt INTEGER NOT NULL, monat TEXT NOT NULL DEFAULT \'\', zahl INTEGER NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS feste_staende (link TEXT NOT NULL, stand TEXT NOT NULL, titel TEXT NOT NULL, bogen TEXT NOT NULL, gesehen INTEGER NOT NULL, PRIMARY KEY (link, stand))');
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('fest', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN fest TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 18) {
            // Entwürfe des Editors (Entwurf): gespeichert von selbst, gültig für Patienten erst nach „Übernehmen“. bogen_id 0 = neuer Bogen.
            $pdo->exec('CREATE TABLE IF NOT EXISTS entwuerfe (id INTEGER PRIMARY KEY AUTOINCREMENT, bogen_id INTEGER NOT NULL DEFAULT 0, stand INTEGER NOT NULL DEFAULT 1, daten TEXT NOT NULL,
                geaendert INTEGER NOT NULL, geaendert_von TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS entwurf_bogen ON entwuerfe (bogen_id) WHERE bogen_id > 0');
        }
        if ($v < 19) {
            // Datenschutz-Unterschriften (Datenschutz): nur Prüfwerte und Zeiten, bleiben nach dem Löschen des Bogens. ds_offen = noch nicht angesehen (auch alle vorhandenen Bögen).
            $pdo->exec("CREATE TABLE IF NOT EXISTS datenschutz (einladung TEXT PRIMARY KEY, nummer_hash TEXT NOT NULL DEFAULT '', person_hash TEXT NOT NULL DEFAULT '',
                unterschrieben INTEGER NOT NULL, widerrufen INTEGER NOT NULL DEFAULT 0)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS datenschutz_nummer ON datenschutz (nummer_hash)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS datenschutz_person ON datenschutz (person_hash)');
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('ds_offen', $spalten, true)) $pdo->exec('ALTER TABLE einladungen ADD COLUMN ds_offen INTEGER NOT NULL DEFAULT 1');
        }
        if ($v < 20) {
            // Früherer Merker zur Einwilligung für die Verrechnungsstelle; nicht mehr benutzt (Zentral meldet gleich nach dem Ausfüllen)
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('pvs_offen', $spalten, true)) $pdo->exec('ALTER TABLE einladungen ADD COLUMN pvs_offen INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 21) {
            // Warnzeichen, die noch niemand gesehen hat (Warnzeichen)
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            foreach (['warn' => 'INTEGER NOT NULL DEFAULT 0', 'warn_von' => "TEXT NOT NULL DEFAULT ''", 'warn_zeit' => 'INTEGER NOT NULL DEFAULT 0'] as $n => $art)
                if (!in_array($n, $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN $n $art");
            $pdo->exec('CREATE INDEX IF NOT EXISTS einladungen_warn ON einladungen (warn) WHERE warn <> 0');
        }
        if ($v < 22) {
            // Zufallsschlüssel des verschlüsselten Bogens (Umschlag), selbst verschlüsselt; '' = Einladung alter Art, der Link trägt den Abdruck
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('anhang', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN anhang TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 23) {
            // Was beim Schreiben in die Akte schon sicher steht und was offen ist (PraxisherzMarke)
            $spalten = array_column($pdo->query('PRAGMA table_info(einladungen)')->fetchAll(), 'name');
            if (!in_array('marke', $spalten, true)) $pdo->exec("ALTER TABLE einladungen ADD COLUMN marke TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 24) {
            // Wie viele Geräte ein Tablet in den letzten Tagen nebeneinander nutzten (meldet der Briefkasten); mehr als eines = Koppel-Code auch anderswo in Gebrauch
            $spalten = array_column($pdo->query('PRAGMA table_info(tablets)')->fetchAll(), 'name');
            if (!in_array('geraete', $spalten, true)) $pdo->exec('ALTER TABLE tablets ADD COLUMN geraete INTEGER NOT NULL DEFAULT 1');
        }
        if ($v < 25) {
            // Koppel-Code nur einmal gültig: bis wann der Code gilt und seit wann das Tablet ein eigenes Geheimnis hat (0 = noch nicht bzw. mit einem Code früherer Art gekoppelt)
            $spalten = array_column($pdo->query('PRAGMA table_info(tablets)')->fetchAll(), 'name');
            foreach (['koppel_bis', 'gekoppelt'] as $s) if (!in_array($s, $spalten, true)) $pdo->exec("ALTER TABLE tablets ADD COLUMN $s INTEGER NOT NULL DEFAULT 0");
        }
        if ($v < 26) {
            // Schon übernommene Pakete von festen Links und Bewertungen (nur Prüfwert): dasselbe Paket zählt kein zweites Mal
            $pdo->exec('CREATE TABLE IF NOT EXISTS pakete (pruef TEXT PRIMARY KEY, zeit INTEGER NOT NULL) WITHOUT ROWID');
        }
        if ($v < 27) {
            // Dokumente, die Patienten mit dem Fragebogen hochladen (Anlagen): „daten“ verschlüsselt (Bezeichnung, bis zum Abholen auch Schlüssel und Dateiliste), die PDF daneben im Ordner anlagen
            $pdo->exec("CREATE TABLE IF NOT EXISTS anlagen (id TEXT PRIMARY KEY, einladung TEXT NOT NULL, quelle TEXT NOT NULL, stand TEXT NOT NULL, pdf INTEGER NOT NULL DEFAULT 0, seiten INTEGER NOT NULL DEFAULT 0,
                groesse INTEGER NOT NULL DEFAULT 0, daten TEXT NOT NULL DEFAULT '', grund TEXT NOT NULL DEFAULT '', marke TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0,
                erstellt INTEGER NOT NULL, versuche INTEGER NOT NULL DEFAULT 0, quittiert INTEGER NOT NULL DEFAULT 0, viren TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX IF NOT EXISTS anlagen_einladung ON anlagen (einladung)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS anlagen_quelle ON anlagen (quelle)');
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
