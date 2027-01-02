<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** SQLite-Datenbank des Moduls (Dokumente, Aufgaben, Verlauf, Einstellungen); Schema über user_version. Dateien liegen in <daten>/dateien, Faxe zum Senden in <daten>/ausgang. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/dokumente';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 31;

    /** Vorgaben der Einstellungen (Tabelle werte). */
    public const VORGABE = ['leer' => '1', 'drehen' => '1', 'ocr' => '1', 'verkleinern' => '1', 'eintrag' => '1', 'kuerzel' => 'n',
        'dringend_arzt' => '1', 'fax_ausland' => '', 'fax_mail' => '', 'fax_drucker' => ''];

    public static function pdo(): \PDO {
        $datei = self::$data . '/dokumente.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=8000'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        return $pdo;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; Benennung::vergessen(); Vertretung::vergessen(); }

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
        self::pdo()->prepare('INSERT INTO werte (schluessel, wert) VALUES (?, ?) ON CONFLICT(schluessel) DO UPDATE SET wert = excluded.wert WHERE werte.wert IS NOT excluded.wert')->execute([$schluessel, $wert]);
    }

    /** Hat die Praxis diesen Wert selbst eingestellt (sonst gilt die Vorgabe)? */
    public static function eigen(string $schluessel): bool {
        $s = self::pdo()->prepare('SELECT 1 FROM werte WHERE schluessel = ?');
        $s->execute([$schluessel]);
        return (bool)$s->fetchColumn();
    }

    /** Löschfrist in Tagen, die die Praxis früher hier eingestellt hat (0 = nie); null = nie eingestellt. Sie gilt, bis unter Einrichtung → Übersichten etwas anderes gewählt ist. */
    public static function fristBisher(string $schluessel): ?int { return self::eigen($schluessel) ? max(0, (int)self::wert($schluessel)) : null; }

    /** Zurück zur Vorgabe. */
    public static function vergessen(string $schluessel): void { self::pdo()->prepare('DELETE FROM werte WHERE schluessel = ?')->execute([$schluessel]); }

    /** Dieselbe Datei an einem zweiten Ort: harter Verweis (belegt nur einmal Platz), wenn der Datenträger das kann, sonst eine Kopie. Wer eine solche Datei ändert, muss sie ersetzen (rename), nie hineinschreiben. */
    public static function verweisen(string $von, string $nach): bool {
        if (file_exists($nach)) @unlink($nach);
        if (!@link($von, $nach) && !@copy($von, $nach)) { @unlink($nach); return false; }      // nie eine halbe Kopie liegen lassen
        chmod($nach, 0600);
        return true;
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
        $pdo->exec('PRAGMA busy_timeout=8000');
    }

    /** Von Fassung $v auf VERSION; läuft in der Transaktion von migrieren(). */
    private static function umstellen(\PDO $pdo, int $v): void {
        if ($v < 1) {
            // status: neu (wird aufbereitet) | lesen (wartet auf die KI) | offen (Anmeldung) | arzt (liegt bei Ärztin/Arzt) | vidiert (zurück an die Anmeldung)
            //         | erledigt | papierkorb.   p_stand: '' | ki (aus dem Dokument) | hand | telefonbuch | gefunden (T2med) | mehrdeutig | unbekannt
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
        if ($v < 2) {
            // Fax-Ausgang. status: entwurf | wartet (liegt bei der Telefonanlage) | gesendet | fehler | abgebrochen; stand: Meldung des Fax-Dienstes,
            // solange das Fax unterwegs ist (queued, preparing, calling, sending, retry, abbruch); versuche und verlauf als JSON.
            $pdo->exec('CREATE TABLE faxe (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                status TEXT NOT NULL DEFAULT \'entwurf\',
                datei TEXT NOT NULL,
                titel TEXT NOT NULL DEFAULT \'\',
                seiten INTEGER NOT NULL DEFAULT 0,
                groesse INTEGER NOT NULL DEFAULT 0,
                quelle TEXT NOT NULL DEFAULT \'\',
                herkunft TEXT NOT NULL DEFAULT \'\',
                erstellt INTEGER NOT NULL,
                von TEXT NOT NULL DEFAULT \'\',
                name TEXT NOT NULL DEFAULT \'\',
                nummer TEXT NOT NULL DEFAULT \'\',
                sofort INTEGER NOT NULL DEFAULT 0,
                job TEXT NOT NULL DEFAULT \'\',
                auftrag_zeit INTEGER NOT NULL DEFAULT 0,
                stand TEXT NOT NULL DEFAULT \'\',
                naechster INTEGER NOT NULL DEFAULT 0,
                versuche TEXT NOT NULL DEFAULT \'\',
                grund TEXT NOT NULL DEFAULT \'\',
                fehlertext TEXT NOT NULL DEFAULT \'\',
                gesendet_seiten INTEGER NOT NULL DEFAULT 0,
                fertig INTEGER NOT NULL DEFAULT 0,
                verlauf TEXT NOT NULL DEFAULT \'\',
                geaendert INTEGER NOT NULL DEFAULT 0
            )');
            $pdo->exec('CREATE INDEX faxe_status ON faxe (status, erstellt)');
            $pdo->exec('CREATE TABLE fax_kontakte (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, nummer TEXT NOT NULL UNIQUE, notiz TEXT NOT NULL DEFAULT \'\', favorit INTEGER NOT NULL DEFAULT 0)');
        }
        if ($v < 3) $pdo->exec("ALTER TABLE dokumente ADD COLUMN kurz TEXT NOT NULL DEFAULT ''");   // Kurzname des Absenders für die Benennung (Fachrichtung, Ort, Name)
        // Merkliste der Postfächer (E-Mail, KIM): je Nachricht die Kennung des Servers und was daraus wurde (alt, ok, leer, gross, warten, dienst) – nie Inhalte.
        if ($v < 4) $pdo->exec('CREATE TABLE post_gesehen (postfach TEXT NOT NULL, kennung TEXT NOT NULL, stand TEXT NOT NULL, versuche INTEGER NOT NULL DEFAULT 1, zeit INTEGER NOT NULL, PRIMARY KEY (postfach, kennung))');
        if ($v < 5) {
            // vorgabe: Angaben, die das Dokument mitbringt (eArztbrief; JSON); gleich: Nummer eines vermutlich gleichen Dokuments;
            // weg_ab: Zeitpunkt, ab dem eine Regel es in den Papierkorb legt; regel_arzt: Regel, die es noch vorlegen soll.
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN vorgabe TEXT NOT NULL DEFAULT ''");
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN gleich INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN weg_ab INTEGER NOT NULL DEFAULT 0');
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN regel_arzt TEXT NOT NULL DEFAULT ''");
            // Gelernte Absender: Faxnummer bzw. Adresse → Art, Kurzname, Absender (keine Patientendaten).
            $pdo->exec('CREATE TABLE absender_wissen (schluessel TEXT PRIMARY KEY, art TEXT NOT NULL, kurz TEXT NOT NULL, absender TEXT NOT NULL, zeit INTEGER NOT NULL)');
        }
        if ($v < 6) {
            // kern: Kernaussagen der KI (JSON: diagnosen, medikation, zu_tun, sicher, stellen); wieder: Tag der Wiedervorlage (JJJJ-MM-TT), bis dahin
            // steht das Dokument unter „Später“.
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN kern TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN wieder TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN wieder_notiz TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 7) {
            // Ausgang: weg fax | mail (an Patienten per E-Mail); patient (JSON: nachname, vorname, geburtsdatum, nummer, quelle); mail (JSON: E-Mail,
            // Handy, Passwortweg, Form, Aufträge an den Nachrichten-Ausgang, Stand der Anfrage an die Kasse); geheim: Passwort bis zur SMS (verschlüsselt).
            $pdo->exec("ALTER TABLE faxe ADD COLUMN weg TEXT NOT NULL DEFAULT 'fax'");
            $pdo->exec("ALTER TABLE faxe ADD COLUMN patient TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE faxe ADD COLUMN mail TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE faxe ADD COLUMN geheim TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 8) $pdo->exec("ALTER TABLE fax_kontakte ADD COLUMN symbol TEXT NOT NULL DEFAULT ''");   // kleines Symbol je Empfänger (Faxen::SYMBOLE)
        if ($v < 9) $pdo->exec("ALTER TABLE fax_kontakte ADD COLUMN telefon TEXT NOT NULL DEFAULT ''");   // Telefonnummer zum Anrufen (nicht die Faxnummer), freiwillig
        if ($v < 10) {   // Telefonbuch zieht ins zentrale Verzeichnis der Basis um: gemeldet = dorthin gemeldet; Favoriten bleiben hier (nach Faxnummer)
            $pdo->exec('ALTER TABLE fax_kontakte ADD COLUMN gemeldet INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE TABLE IF NOT EXISTS fax_favoriten (nummer TEXT PRIMARY KEY)');
            $pdo->exec('INSERT OR IGNORE INTO fax_favoriten (nummer) SELECT nummer FROM fax_kontakte WHERE favorit = 1');
        }
        if ($v < 11) $pdo->exec("ALTER TABLE faxe ADD COLUMN kim TEXT NOT NULL DEFAULT ''");   // Weg „kim“: Empfänger, Betreff, Text, Message-ID (JSON)
        if ($v < 12) {
            // E-Mail-Archiv (Wahl des Nutzers 20.12.2026: Ordner links, Liste, Nachricht): jede E-Mail ist ein Dokument der Quelle „mail“.
            // mail_ordner: 0 = kein Archiv-Dokument, sonst Ordner (mail_ordner.id). mail (JSON): von, name, an, kennung (Anliegen im Telefon), art, tags,
            // vorschlag (Ordner laut KI), antworten (Vorschläge der KI), verlauf (Antworten der Praxis), anhaenge, export (Zeit), telefon (Stand dort).
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN mail_ordner INTEGER NOT NULL DEFAULT 0');
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN mail TEXT NOT NULL DEFAULT ''");
            $pdo->exec('CREATE INDEX dokumente_mail ON dokumente (mail_ordner)');
            // fest: '' = eigener Ordner | eingang | rechnungen | werbung (nicht löschbar); eltern: 0 = oberste Ebene
            $pdo->exec("CREATE TABLE mail_ordner (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, eltern INTEGER NOT NULL DEFAULT 0, fest TEXT NOT NULL DEFAULT '', pos INTEGER NOT NULL DEFAULT 0)");
            $pdo->exec("INSERT INTO mail_ordner (name, fest, pos) VALUES ('Eingang', 'eingang', 1), ('Rechnungen', 'rechnungen', 2), ('Werbung', 'werbung', 3)");
        }
        if ($v < 13) $pdo->exec("INSERT INTO mail_ordner (name, fest, pos) VALUES ('Spam', 'spam', 4)");   // als Spam bewertete E-Mails liegen jetzt auch im Archiv
        if ($v < 14) {
            // Wunsch des Nutzers 21.12.2026: Text des Akteneintrags sichtbar und änderbar ('' = Vorschlag aus Titel, Zusammenfassung, Vermerk, Telefonaten);
            // Telefonate zum Dokument (JSON-Liste {zeit, wer, an, notiz}, ohne Telefonnummer).
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN akte_text TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN telefonate TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 15) {
            // titel_hand: von der Praxis geänderter Titel ('' = Vorschlag nach den Benennungsregeln); versuche: begonnene Aufbereitungen (Absturz, Zeitgrenze).
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN titel_hand TEXT NOT NULL DEFAULT ''");
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN versuche INTEGER NOT NULL DEFAULT 0');
            // Zähler und Hintergrund-Abfrage kommen damit ohne Durchlauf der ganzen Tabelle aus
            $pdo->exec('CREATE INDEX dokumente_geaendert ON dokumente (geaendert)');
            $pdo->exec('CREATE INDEX dokumente_zahlen ON dokumente (mail_ordner, status, wieder, dringend)');
            $pdo->exec('DROP INDEX IF EXISTS dokumente_mail');
            // Dringendes bleibt bei den Ärztinnen und Ärzten, bis es gesehen ist – auch erledigt; gilt für alles, was ab jetzt erledigt wird
            $pdo->prepare('INSERT OR IGNORE INTO werte (schluessel, wert) VALUES (?, ?)')->execute(['dringend_ab', (string)time()]);
        }
        if ($v < 16) {
            // Fax zum Dokument („Antworten“, „Senden“; 21.12.2026). dokument: Nummer im Posteingang (0 = keins); danach: '' | erledigt (nach der Übertragung);
            // antwort (JSON): Text, Seite und Lage, damit sie sich nach einem Fehler ändern lässt; akte: '' | text | fax | beides;
            // akte_stand: '' | wartet (Fax unterwegs) | offen (Dienst schreibt) | laeuft | fertig | hand (Knopf am Dokument); akte_platz (JSON): PC für GDT;
            // ohne (von Hand entschieden: nicht in die Akte); gemeldet: 0 = Ergebnis steht noch nicht am Dokument, 2 = nur „danach erledigt“ fehlt noch, 1 = fertig;
            // akte_dok/akte_ein: schon geschrieben (nie doppelt); schluessel: je geöffnetem Formular einmal (Doppelklick sendet nicht zweimal).
            $pdo->exec('ALTER TABLE faxe ADD COLUMN dokument INTEGER NOT NULL DEFAULT 0');
            foreach (['danach', 'antwort', 'akte', 'akte_stand', 'akte_platz', 'akte_fehler', 'schluessel'] as $s) $pdo->exec("ALTER TABLE faxe ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
            foreach (['akte_zeit', 'akte_dok', 'akte_ein'] as $s) $pdo->exec("ALTER TABLE faxe ADD COLUMN $s INTEGER NOT NULL DEFAULT 0");
            $pdo->exec('ALTER TABLE faxe ADD COLUMN gemeldet INTEGER NOT NULL DEFAULT 1');
            $pdo->exec('CREATE INDEX faxe_dokument ON faxe (dokument)');
            $pdo->exec("CREATE UNIQUE INDEX faxe_schluessel ON faxe (schluessel) WHERE schluessel != ''");
            // fax_stand: '' | wartet | gesendet | fehler (Faxe zu diesem Dokument); antworten (JSON): Vorschläge der KI für eine Antwort
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN fax_stand TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN antworten TEXT NOT NULL DEFAULT ''");
        }
        // Ablage des ganzen Dokuments mit unklarem Ausgang (Akte::unklar): „Teil|Zeit|mit Eintrag“, '' = nichts offen
        if ($v < 17) $pdo->exec("ALTER TABLE dokumente ADD COLUMN akte_unklar TEXT NOT NULL DEFAULT ''");
        if ($v < 18) {
            // Zusammenfassung direkt änderbar: zus_ki = Text der KI vor der Änderung ('' = unverändert), zus_von = wer sie zuletzt geändert hat
            foreach (['zus_ki', 'zus_von'] as $s) $pdo->exec("ALTER TABLE dokumente ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 19) {
            // Übernahme für Personen, die heute fehlen (Uebernahme.php): nur Nummern, für „Rückgängig“; Aufräumen nach zwei Tagen
            $pdo->exec("CREATE TABLE uebernahmen (id INTEGER PRIMARY KEY AUTOINCREMENT, wer TEXT NOT NULL, von TEXT NOT NULL, von_name TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, aufgaben TEXT NOT NULL DEFAULT '', vorlagen TEXT NOT NULL DEFAULT '')");
            // Das eigene Fax-Telefonbuch gibt es nicht mehr: Empfänger stehen im Verzeichnis der Praxis. Was dort noch fehlt, wartet hier, bis es angekommen
            // ist (Faxen::buchMelden); gemeldet = Zeit der letzten Meldung. Favoriten bleiben in fax_favoriten. Schon früher Übergebene (−1) gehen nicht
            // von selbst noch einmal hin – sie wurden im Verzeichnis vielleicht berichtigt oder gelöscht; was dort fehlt, entscheidet die Praxis (Faxen::entfallen).
            $pdo->exec("CREATE TABLE fax_melden (nummer TEXT PRIMARY KEY, name TEXT NOT NULL, notiz TEXT NOT NULL DEFAULT '', symbol TEXT NOT NULL DEFAULT '', telefon TEXT NOT NULL DEFAULT '', gemeldet INTEGER NOT NULL DEFAULT 0)");
            $pdo->exec('INSERT OR IGNORE INTO fax_favoriten (nummer) SELECT nummer FROM fax_kontakte WHERE favorit = 1');
            $pdo->exec('INSERT OR IGNORE INTO fax_melden (nummer, name, notiz, symbol, telefon, gemeldet) SELECT nummer, name, notiz, symbol, telefon, CASE WHEN gemeldet = 0 THEN 0 ELSE -1 END FROM fax_kontakte');
            $pdo->exec('DROP TABLE fax_kontakte');
        }
        // „Patient stimmt“ einmal bestätigt (Akte::patientMarke): gilt überall für dieses Dokument, bis der Patient geändert wird
        if ($v < 20) $pdo->exec("ALTER TABLE dokumente ADD COLUMN p_bestaetigt TEXT NOT NULL DEFAULT ''");
        if ($v < 21) {
            // Patientenkarte und Übersicht des Patienten suchen über Nummer und Geburtsdatum, ohne alle Dokumente (mit ihrem Text) zu lesen
            $pdo->exec("CREATE INDEX IF NOT EXISTS dokumente_nummer ON dokumente (ltrim(p_nummer, '0'))");
            $pdo->exec('CREATE INDEX IF NOT EXISTS dokumente_geb ON dokumente (p_geb)');
            $pdo->exec("CREATE INDEX IF NOT EXISTS faxe_patient ON faxe (patient) WHERE patient != ''");
        }
        if ($v < 22) {
            // Für den Recall der Basis von Hand vorgemerkte Kontrollen (Erinnern.php); patient = Marke des Patienten beim Vormerken, weg = zurückgenommen
            $pdo->exec("CREATE TABLE erinnerungen (kennung TEXT PRIMARY KEY, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, anlass TEXT NOT NULL, termin TEXT NOT NULL, patient TEXT NOT NULL,
                punkt TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL, zeit INTEGER NOT NULL, weg INTEGER NOT NULL DEFAULT 0)");
            $pdo->exec('CREATE INDEX erinnerungen_dokument ON erinnerungen (dokument)');
        }
        // Absender, wie ihn die KI auf einem Scan gelesen hat: Schlüssel, unter dem sich Praxisherz eine Korrektur merkt (Wissen::lernen)
        if ($v < 23) $pdo->exec("ALTER TABLE dokumente ADD COLUMN abs_ki TEXT NOT NULL DEFAULT ''");
        if ($v < 24) {
            // Aufgaben: Anmeldename dessen, der sie gegeben hat („Von mir vergeben“; '' = ältere, dort gilt der Name); bis = Frist (sofort offen, faellig = erst
            // ab diesem Tag offen); weg = von jemand anderem gelöscht: für den Auftraggeber noch einige Tage als „gelöscht“ zu sehen.
            $pdo->exec("ALTER TABLE aufgaben ADD COLUMN von_login TEXT NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE aufgaben ADD COLUMN bis TEXT NOT NULL DEFAULT ''");
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN weg INTEGER NOT NULL DEFAULT 0');
            // „Rückgängig“ (Rueck.php): je Klick, was vorher und nachher in den Spalten der Dokumente stand; nach einem Tag gelöscht
            $pdo->exec("CREATE TABLE rueck (id INTEGER PRIMARY KEY AUTOINCREMENT, wer TEXT NOT NULL, zeit INTEGER NOT NULL, art TEXT NOT NULL, posten TEXT NOT NULL, weg INTEGER NOT NULL DEFAULT 0)");
        }
        if ($v < 25) {
            // Anfragen mit Frist (Frist.php): frist = bestätigter Tag, frist_ki = Vorschlag „Tag|Stelle im Brief“ („?|“ = Anfrage ohne gefundene Frist, „-“ = keine)
            foreach (['frist', 'frist_ki', 'frist_von', 'beantwortet_von'] as $s) $pdo->exec("ALTER TABLE dokumente ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
            foreach (['frist_zeit', 'beantwortet'] as $s) $pdo->exec("ALTER TABLE dokumente ADD COLUMN $s INTEGER NOT NULL DEFAULT 0");
            // Befund mitgeteilt (Mitteilen.php): nur welcher feste Text, welcher Weg, wann und wer – nie Nummer, Adresse oder Wortlaut; patient = Prüfwert
            $pdo->exec("CREATE TABLE mitteilungen (id INTEGER PRIMARY KEY AUTOINCREMENT, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, weg TEXT NOT NULL, text TEXT NOT NULL DEFAULT '', job TEXT NOT NULL DEFAULT '',
                patient TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL, wer_name TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, stand TEXT NOT NULL DEFAULT 'wartet', meldung TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX mitteilungen_dokument ON mitteilungen (dokument)');
            // Merkblätter der Praxis (Merkblatt.php), Favoriten je Person, eben Verschicktes (nur für „Rückgängig“ und gegen doppelte Klicks; nach sieben Tagen gelöscht)
            $pdo->exec("CREATE TABLE merkblaetter (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, stichwoerter TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '', datei TEXT NOT NULL, seiten INTEGER NOT NULL DEFAULT 0, groesse INTEGER NOT NULL DEFAULT 0,
                geaendert INTEGER NOT NULL, wer TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE TABLE merkblatt_favoriten (login TEXT NOT NULL, merkblatt INTEGER NOT NULL REFERENCES merkblaetter(id) ON DELETE CASCADE, PRIMARY KEY (login, merkblatt))');
            $pdo->exec("CREATE TABLE merkblatt_versand (id INTEGER PRIMARY KEY AUTOINCREMENT, merkblatt INTEGER NOT NULL, name TEXT NOT NULL, weg TEXT NOT NULL, job TEXT NOT NULL, patient TEXT NOT NULL, wer TEXT NOT NULL, wer_name TEXT NOT NULL, zeit INTEGER NOT NULL, stand TEXT NOT NULL DEFAULT 'wartet', meldung TEXT NOT NULL DEFAULT '')");
        }
        if ($v < 26) {
            // Per GDT unterwegs an einen PC (Uebergabe.php): Kennung der Datei, was danach geschieht, welche Teile bei einem Fehler wieder offen sind; nie Inhalte
            $pdo->exec("CREATE TABLE uebergaben (kennung TEXT PRIMARY KEY, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, fax INTEGER NOT NULL DEFAULT 0, art TEXT NOT NULL,
                teile TEXT NOT NULL, pc TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, stand TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX uebergaben_dokument ON uebergaben (dokument)');
        }
        // T2med hat das ganze Dokument über die Schnittstelle angenommen (Zeit); per GDT geschrieben oder von Hand nachgesehen zählt nicht (Dokumente::aufraeumen)
        if ($v < 27) $pdo->exec('ALTER TABLE dokumente ADD COLUMN dok_bestaetigt INTEGER NOT NULL DEFAULT 0');
        if ($v < 28) {
            // Zähler und Hinweise fragt jede offene Seite jede Minute: Sie lesen nur diese Verzeichnisse, nie die Dokumente mit ihrem Text (Test tests/last.php)
            $pdo->exec('DROP INDEX IF EXISTS dokumente_zahlen');
            $pdo->exec('CREATE INDEX dokumente_zahlen ON dokumente (mail_ordner, status, wieder, fehler, dringend)');
            $pdo->exec('CREATE INDEX dokumente_frist ON dokumente (status, beantwortet, frist, frist_ki, art)');
            $pdo->exec('CREATE INDEX dokumente_dringend ON dokumente (status, eingang) WHERE dringend = 1');
            $pdo->exec("CREATE INDEX dokumente_pid ON dokumente (p_pid) WHERE p_pid != ''");
        }
        // Früher galt eine Nachricht auch dann als ganz übernommen („ok“), wenn ein Anhang fehlte: nie nachträglich im Postfach löschen (Post::umgangSpeichern)
        if ($v > 0 && $v < 29) $pdo->exec("UPDATE post_gesehen SET stand = 'gesehen' WHERE stand = 'ok'");
        if ($v < 30) {
            // Mehrere Anhänge einer Nachricht: jeder ein eigenes Dokument, „nachricht“ hält sie zusammen (Kennung aus der Nachricht berechnet, '' = einzeln)
            $pdo->exec("ALTER TABLE dokumente ADD COLUMN nachricht TEXT NOT NULL DEFAULT ''");
            $pdo->exec("CREATE INDEX dokumente_nachricht ON dokumente (nachricht) WHERE nachricht != ''");
            // Beilagen: Originaldateien zu einem Dokument, unverändert (Word, XML des Arztbriefs, Signatur …); Dateien in <daten>/beilagen
            $pdo->exec("CREATE TABLE beilagen (id INTEGER PRIMARY KEY AUTOINCREMENT, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE,
                name TEXT NOT NULL, datei TEXT NOT NULL, groesse INTEGER NOT NULL DEFAULT 0, art TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX beilagen_dokument ON beilagen (dokument)');
            // KIM-Filter: einmal an die Praxissoftware gegeben, gehört die Nachricht ihr; der Abruf übernimmt sie nicht mehr
            $pdo->exec("CREATE TABLE kim_frei (postfach TEXT NOT NULL, kennung TEXT NOT NULL, grund TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL,
                geholt INTEGER NOT NULL DEFAULT 0, dokumente INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (postfach, kennung))");
            // geholt: seit wann die Praxissoftware den Inhalt hat (schreibt der KIM-Filter); dokumente: wie viele es bei der Freigabe von Hand gab
            // Aus welcher KIM-Nachricht ein Dokument kam, solange sie im Postfach liegt („An T2med geben“); gegeben = dabei in den Papierkorb gelegt
            $pdo->exec("CREATE TABLE kim_dokumente (dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, postfach TEXT NOT NULL, kennung TEXT NOT NULL,
                gegeben INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (dokument, postfach, kennung))");
            $pdo->exec('CREATE INDEX kim_dokumente_nachricht ON kim_dokumente (postfach, kennung)');
            // KIM-Nachricht hinter einem Dokument (dokumente.kim) oder Anliegen im Telefon, und die Antworten darauf (KimAustausch)
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN kim INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE INDEX dokumente_kim ON dokumente (kim) WHERE kim > 0');
            $pdo->exec("CREATE TABLE kim_nachrichten (id INTEGER PRIMARY KEY AUTOINCREMENT, postfach TEXT NOT NULL, kennung TEXT NOT NULL, anliegen TEXT NOT NULL DEFAULT '', von TEXT NOT NULL DEFAULT '',
                name TEXT NOT NULL DEFAULT '', betreff TEXT NOT NULL DEFAULT '', msgid TEXT NOT NULL DEFAULT '', bezuege TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0, angelegt INTEGER NOT NULL)");
            $pdo->exec('CREATE INDEX kim_nachrichten_kennung ON kim_nachrichten (postfach, kennung)');
            $pdo->exec("CREATE INDEX kim_nachrichten_anliegen ON kim_nachrichten (anliegen) WHERE anliegen != ''");
            $pdo->exec("CREATE TABLE kim_antworten (id INTEGER PRIMARY KEY AUTOINCREMENT, auftrag TEXT NOT NULL UNIQUE, nachricht INTEGER NOT NULL, dokument INTEGER REFERENCES dokumente(id) ON DELETE CASCADE,
                anliegen TEXT NOT NULL DEFAULT '', art TEXT NOT NULL DEFAULT 'antwort', wer TEXT NOT NULL DEFAULT '', login TEXT NOT NULL DEFAULT '', text TEXT NOT NULL DEFAULT '', an TEXT NOT NULL DEFAULT '',
                msgid TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL, grund TEXT NOT NULL DEFAULT '', ab INTEGER NOT NULL, zeit INTEGER NOT NULL, gemeldet INTEGER NOT NULL DEFAULT 1)");
            $pdo->exec('CREATE INDEX kim_antworten_dokument ON kim_antworten (dokument) WHERE dokument IS NOT NULL');
        }
        if ($v < 31) {
            // PDFs zu einer KIM-Nachricht (KimAnhang): Eintrag im Ausgang (fax) oder Antwort; beides leer = hochgeladen, noch nicht verwendet
            $pdo->exec("CREATE TABLE kim_anhaenge (id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, fax INTEGER REFERENCES faxe(id) ON DELETE CASCADE, antwort INTEGER REFERENCES kim_antworten(id) ON DELETE CASCADE,
                name TEXT NOT NULL, datei TEXT NOT NULL, groesse INTEGER NOT NULL DEFAULT 0, login TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL)");
            $pdo->exec('CREATE INDEX kim_anhaenge_fax ON kim_anhaenge (fax) WHERE fax IS NOT NULL');
            $pdo->exec('CREATE INDEX kim_anhaenge_antwort ON kim_anhaenge (antwort) WHERE antwort IS NOT NULL');
            // Geht das beantwortete Dokument mit? Wurde es mit „Senden und erledigt“ erledigt („Rückgängig“ öffnet es wieder)?
            $pdo->exec('ALTER TABLE kim_antworten ADD COLUMN mit_dok INTEGER NOT NULL DEFAULT 1');
            $pdo->exec("ALTER TABLE kim_antworten ADD COLUMN danach TEXT NOT NULL DEFAULT ''");
            // Antwort per E-Mail an den Absender eines Dokuments (MailAntwort), mit dem Stand beim Nachrichten-Ausgang der Basis
            $pdo->exec("CREATE TABLE mail_antworten (id INTEGER PRIMARY KEY AUTOINCREMENT, schluessel TEXT NOT NULL UNIQUE, dokument INTEGER NOT NULL REFERENCES dokumente(id) ON DELETE CASCADE, wer TEXT NOT NULL DEFAULT '',
                login TEXT NOT NULL DEFAULT '', text TEXT NOT NULL, an TEXT NOT NULL, job TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL DEFAULT 'wartet', meldung TEXT NOT NULL DEFAULT '', danach TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL)");
            $pdo->exec('CREATE INDEX mail_antworten_dokument ON mail_antworten (dokument)');
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
