<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/** SQLite-Datenbank des Moduls (Vorlagen und Vorgänge); Schema über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/signatur';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 30;

    public static function pdo(): \PDO {
        $datei = self::$data . '/signatur.db';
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

    /** Schlüssel für die Zugriffstoken: eigene Datei im Datenordner, nur für dieses Modul lesbar. */
    private static function schluessel(): string {
        $datei = self::$data . '/token.key';
        if (!is_file($datei)) {
            if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
            $fd = fopen($datei, 'xb');
            if ($fd) { fwrite($fd, bin2hex(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))); fclose($fd); }
            @chmod($datei, 0600);
        }
        $hex = trim((string)@file_get_contents($datei));
        $key = ctype_xdigit($hex) && strlen($hex) === 64 ? hex2bin($hex) : false;
        if ($key === false) throw new \RuntimeException('Der Schlüssel für Zugriffstoken ist nicht lesbar.');
        return $key;
    }

    /**
     * Token zu einem T2med-Kontext ablegen (verschlüsselt, bis $bis); überschreibt einen älteren Eintrag.
     * $patient = Patient, den T2med zu diesem Kontext genannt hat (id, name, geburtsdatum, nummer): Vorgänge mit diesem Kontext
     * gelten nur für ihn (Seite::vorgangAnlegen), damit kein Dokument in der Akte eines anderen Patienten landet.
     * @param array<string,mixed> $patient
     */
    public static function tokenMerken(string $kontext, string $token, int $bis, array $patient = []): void {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, self::schluessel()));
        self::pdo()->prepare('INSERT OR REPLACE INTO tokens (kontext, cipher, bis, pid, patient, geburtsdatum, nummer) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$kontext, $cipher, $bis, (string)($patient['id'] ?? ''), (string)($patient['name'] ?? ''), (string)($patient['geburtsdatum'] ?? ''), ltrim((string)($patient['nummer'] ?? ''), '0')]);
    }

    /**
     * Patient eines gültigen T2med-Kontexts; null, wenn der Kontext unbekannt oder abgelaufen ist oder kein Patient dazu gemerkt wurde.
     * @return array{id:string,name:string,geburtsdatum:string,nummer:string}|null
     */
    public static function kontextPatient(string $kontext, ?int $jetzt = null): ?array {
        $jetzt ??= time();
        // Auftrag aus T2med als GDT-Datei: Patient aus dem gemerkten Auftrag (PraxisherzGdt der Basis).
        if (class_exists('PraxisherzGdt') && \PraxisherzGdt::istKontext($kontext)) {
            $g = \PraxisherzGdt::holen(self::$data, $kontext, $jetzt);
            return $g === null ? null : ['id' => '', 'name' => (string)$g['patient']['name'], 'geburtsdatum' => (string)$g['patient']['geburtsdatum'], 'nummer' => (string)$g['patient']['nummer']];
        }
        $st = self::pdo()->prepare('SELECT pid, patient, geburtsdatum, nummer FROM tokens WHERE kontext = ? AND bis >= ?');
        $st->execute([$kontext, $jetzt]);
        $z = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$z || (string)$z['patient'] === '') return null;
        return ['id' => (string)$z['pid'], 'name' => (string)$z['patient'], 'geburtsdatum' => (string)$z['geburtsdatum'], 'nummer' => (string)$z['nummer']];
    }

    /** Ablauf des Tokens zu einem Kontext (Unix-Zeit, 0 = keins). */
    public static function tokenBis(string $kontext): int {
        $st = self::pdo()->prepare('SELECT bis FROM tokens WHERE kontext = ?');
        $st->execute([$kontext]);
        return (int)$st->fetchColumn();
    }

    /** Token zu einem Kontext; null, wenn es keines gibt oder es abgelaufen ist. */
    public static function tokenHolen(string $kontext, ?int $jetzt = null): ?string {
        $jetzt ??= time();
        self::pdo()->prepare('DELETE FROM tokens WHERE bis < ?')->execute([$jetzt]);
        $st = self::pdo()->prepare('SELECT cipher FROM tokens WHERE kontext = ? AND bis >= ?');
        $st->execute([$kontext, $jetzt]);
        $c = $st->fetchColumn();
        $roh = is_string($c) ? base64_decode($c, true) : false;
        if ($roh === false || strlen($roh) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + 16) return null;
        $t = sodium_crypto_secretbox_open(substr($roh, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($roh, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::schluessel());
        return $t === false ? null : $t;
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
            $pdo->exec('CREATE TABLE vorlagen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                art TEXT NOT NULL,
                titel TEXT NOT NULL,
                text TEXT NOT NULL,
                aktiv INTEGER NOT NULL DEFAULT 1,
                muster INTEGER NOT NULL DEFAULT 0,
                geaendert INTEGER NOT NULL
            )');
            $pdo->exec('CREATE TABLE vorgaenge (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                vorlage_id INTEGER,
                art TEXT NOT NULL,
                titel TEXT NOT NULL,
                text TEXT NOT NULL,
                patient TEXT NOT NULL,
                kontext TEXT NOT NULL DEFAULT "",
                kontext_bis INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT "wartet",
                druck_vorher INTEGER NOT NULL DEFAULT 0,
                druck_nachher INTEGER NOT NULL DEFAULT 0,
                erstellt INTEGER NOT NULL,
                erstellt_von TEXT NOT NULL DEFAULT "",
                unterschrieben INTEGER NOT NULL DEFAULT 0,
                meldung TEXT NOT NULL DEFAULT ""
            )');
            $pdo->exec('CREATE INDEX vorgaenge_status ON vorgaenge(status, erstellt)');
            self::musterAnlegen($pdo);
        }
        if ($v < 2) {
            // Mehrere Pads (je Arbeitsplatz eines); der Vorgang merkt sich, an welchem Pad er unterschrieben wird.
            $pdo->exec('CREATE TABLE pads (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                arbeitsplatz TEXT NOT NULL DEFAULT "",
                adresse TEXT NOT NULL,
                port INTEGER NOT NULL DEFAULT 1002,
                aktiv INTEGER NOT NULL DEFAULT 1
            )');
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN pad_id INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 3) {
            // Startcodes aus T2med (praxisherz://?aktion=signatur): einmalig, 5 Minuten gültig; enthalten den Patienten für die Startseite.
            $pdo->exec('CREATE TABLE starts (
                hash TEXT PRIMARY KEY,
                patient TEXT NOT NULL,
                geburtsdatum TEXT NOT NULL DEFAULT "",
                kontext TEXT NOT NULL,
                bis INTEGER NOT NULL
            )');
        }
        if ($v < 4) {
            // Vorgänge aus der Kasse: Herkunft, Verweis auf den Kassenvorgang und die übergebene Leistungsliste (JSON).
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN quelle TEXT NOT NULL DEFAULT ""');
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN quelle_ref TEXT NOT NULL DEFAULT ""');
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN leistungen TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 5) {
            // Kontaktdaten des Patienten aus T2med für die Platzhalter {{telefon}}, {{email}}, {{adresse}}.
            foreach (['telefon', 'email', 'adresse'] as $spalte) $pdo->exec('ALTER TABLE starts ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 6) {
            // Namen und Geschlecht für Anrede-Platzhalter; Patienten-ID und Zugriffstoken (verschlüsselt, höchstens 4 h) für „In T2med übernehmen“.
            foreach (['vorname', 'nachname', 'geschlecht', 'pid'] as $spalte) $pdo->exec('ALTER TABLE starts ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
            $pdo->exec('CREATE TABLE tokens (kontext TEXT PRIMARY KEY, cipher TEXT NOT NULL, bis INTEGER NOT NULL)');
            foreach (['patient_id', 'kontakt_alt', 'kontakt_neu', 'kontakt_status', 'kontakt_meldung'] as $spalte) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 7) {
            // Für das PDF (Entwurf C): Geburtsdatum des Patienten und Praxisangaben (Name, Anschrift) zum Zeitpunkt des Anlegens.
            foreach (['geburtsdatum', 'praxis'] as $spalte) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 8) {
            // Ablage des PDFs in T2med (direkt oder über die Kasse): '', an_kasse, erledigt, fehler, manuell.
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ablage TEXT NOT NULL DEFAULT ""');
            // Schon übertragene Vorgänge gelten als erledigt, schon unterschriebene ältere nicht automatisch (kein Nachholen ohne Wunsch).
            $pdo->exec("UPDATE vorgaenge SET ablage='erledigt' WHERE status='uebertragen'");
            $pdo->exec("UPDATE vorgaenge SET ablage='manuell' WHERE status='unterschrieben'");
        }
        if ($v < 9) {
            // Archiv (Startseite: Vorgang aus der linken Spalte nehmen, bleibt unter „Vorgänge“ mit Filter „Archiv“).
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN archiviert INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 10) {
            // Baustein-Editor (Editor C): Bausteine als JSON, Fassung je Vorlage; der Vorgang merkt sich Fassung, Bausteine und Antworten.
            $pdo->exec('ALTER TABLE vorlagen ADD COLUMN bloecke TEXT NOT NULL DEFAULT ""');
            $pdo->exec('ALTER TABLE vorlagen ADD COLUMN version INTEGER NOT NULL DEFAULT 1');
            foreach (['bloecke', 'antworten'] as $spalte) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
            $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN vorlage_version INTEGER NOT NULL DEFAULT 0');
            $st = $pdo->prepare('UPDATE vorlagen SET bloecke=? WHERE id=?');
            foreach ($pdo->query('SELECT id, text FROM vorlagen')->fetchAll() as $r) $st->execute([json_encode(Bausteine::ausAltemText((string)$r['text']), JSON_UNESCAPED_UNICODE), (int)$r['id']]);
        }
        if ($v < 11) {
            // Akteneintrag je Baustein (Wunsch des Nutzers): Kürzel der Vorlage in T2med; der Vorgang merkt sich Kürzel und Eintragstext.
            $pdo->exec('ALTER TABLE vorlagen ADD COLUMN kuerzel TEXT NOT NULL DEFAULT ""');
            foreach (['kuerzel', 'akte'] as $spalte) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 12) {
            // Vorlagenliste mit Favoriten und Gruppen (Wunsch des Nutzers, wie im Fax); Gruppen aus der Dokumentart vorbelegt.
            $pdo->exec('ALTER TABLE vorlagen ADD COLUMN favorit INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE vorlagen ADD COLUMN gruppen TEXT NOT NULL DEFAULT ""');
            $st = $pdo->prepare('UPDATE vorlagen SET gruppen=? WHERE id=?');
            foreach ($pdo->query('SELECT id, art FROM vorlagen')->fetchAll() as $r) $st->execute([Seite::gruppeZurArt((string)$r['art']), (int)$r['id']]);
        }
        if ($v < 13) {
            // Signatur 4: Vorlage je IGeL-Leistung, Einwilligungen mit Ablauf, zweite Unterschrift, Sprachfassungen.
            foreach (['leistungen TEXT NOT NULL DEFAULT ""', 'ablauf INTEGER NOT NULL DEFAULT 0', 'zweite TEXT NOT NULL DEFAULT ""', 'sprache TEXT NOT NULL DEFAULT "de"', 'original INTEGER NOT NULL DEFAULT 0'] as $s)
                $pdo->exec('ALTER TABLE vorlagen ADD COLUMN ' . $s);
            $pdo->exec("UPDATE vorlagen SET ablauf=1 WHERE art='datenschutz'");
            foreach (['zweite TEXT NOT NULL DEFAULT ""', 'sprache TEXT NOT NULL DEFAULT "de"', 'ablauf INTEGER NOT NULL DEFAULT 0', 'patient_schluessel TEXT NOT NULL DEFAULT ""'] as $s)
                $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $s);
            // Einwilligungen bleiben länger als die Vorgänge (30 Tage): nur Schlüssel des Patienten, Vorlage und Zeitraum, kein Inhalt.
            $pdo->exec('CREATE TABLE einwilligungen (vorgang_id INTEGER PRIMARY KEY, schluessel TEXT NOT NULL, vorlage_id INTEGER NOT NULL, original INTEGER NOT NULL DEFAULT 0,
                titel TEXT NOT NULL, unterschrieben INTEGER NOT NULL, bis INTEGER NOT NULL)');
            $pdo->exec('CREATE INDEX einwilligungen_schluessel ON einwilligungen(schluessel)');
            $pdo->exec('CREATE TABLE einstellungen (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL)');
        }
        if ($v < 14) {
            // Patient je T2med-Kontext (ID, Name, Geburtsdatum): Vorgänge mit Kontext werden dagegen geprüft.
            foreach (['pid', 'patient', 'geburtsdatum'] as $spalte) $pdo->exec('ALTER TABLE tokens ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 15) {
            // Schneller Start aus T2med: Patient wird nach der Antwort an den Starter geladen (laedt), Fehler für den Browser (fehler).
            $spalten = array_column($pdo->query('PRAGMA table_info(starts)')->fetchAll(), 'name');
            if (!in_array('laedt', $spalten, true)) $pdo->exec('ALTER TABLE starts ADD COLUMN laedt INTEGER NOT NULL DEFAULT 0');
            if (!in_array('fehler', $spalten, true)) $pdo->exec("ALTER TABLE starts ADD COLUMN fehler TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 16) {
            // Patient aus dem Telefonbuch (Patientenwahl der Basis): Patientennummer und Namensteile für die Ablage ohne Aufruf aus der Akte.
            foreach (['nummer', 'vorname', 'nachname'] as $spalte) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ' . $spalte . ' TEXT NOT NULL DEFAULT ""');
        }
        if ($v < 17 && $v > 0) {
            // Erklärungen für Team und Praktikum (Modul Personal): Muster einmal anlegen; neue Installationen bekommen es mit den anderen Mustern.
            [$art, $titel, $text] = Seite::TEAM_MUSTER;
            $pdo->prepare('INSERT INTO vorlagen (art, titel, text, aktiv, muster, geaendert) VALUES (?, ?, ?, 1, 1, ?)')->execute([$art, $titel, $text, time()]);
        }
        if ($v < 18) {
            // Patientennummer aus T2med beim Start: Klick auf das Herz der Patientenkarte öffnet die Akte (gleich in allen Modulen).
            $spalten = array_column($pdo->query('PRAGMA table_info(starts)')->fetchAll(), 'name');
            if (!in_array('nummer', $spalten, true)) $pdo->exec("ALTER TABLE starts ADD COLUMN nummer TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 19) self::einwilligungsMuster($pdo);   // Muster „Versand und Einwilligung“ (Basis beta.359), neu und vorhanden je einmal
        if ($v < 20) {
            // Symbol und Farbe je Vorlage (Startseite wie im Fragebogen, Wahl des Nutzers 19.12.2026: Entwurf A); leer = Vorgabe nach Dokumentart.
            $spalten = array_column($pdo->query('PRAGMA table_info(vorlagen)')->fetchAll(), 'name');
            if (!in_array('symbol', $spalten, true)) $pdo->exec("ALTER TABLE vorlagen ADD COLUMN symbol TEXT NOT NULL DEFAULT ''");
            if (!in_array('farbe', $spalten, true)) $pdo->exec('ALTER TABLE vorlagen ADD COLUMN farbe INTEGER NOT NULL DEFAULT 0');
            // Blättern vom PC aus: die Praxis drückt „Weiter“/„Zurück“ für den Patienten; der Pad-Dienst liest die Spalte und leert sie.
            if (!in_array('fern', array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE vorgaenge ADD COLUMN fern TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 21) {
            // Drucken vor und nach der Unterschrift (Wunsch des Nutzers 19.12.2026): Zeit des Drucks; gedruckt_nach −1 = fehlgeschlagen.
            $spalten = array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name');
            if (!in_array('gedruckt_vor', $spalten, true)) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN gedruckt_vor INTEGER NOT NULL DEFAULT 0');
            if (!in_array('gedruckt_nach', $spalten, true)) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN gedruckt_nach INTEGER NOT NULL DEFAULT 0');
            // Bisher wurde nie gedruckt: alte Haken nicht nachträglich ausführen.
            $pdo->exec('UPDATE vorgaenge SET druck_nachher = 0, druck_vorher = 0');
        }
        if ($v < 22) {
            // Ersatzweg GDT nach mehr als 4 Stunden: Patientennummer aus dem Aufruf über FHIR und PC, an dem der Vorgang angelegt wurde.
            if (!in_array('nummer', array_column($pdo->query('PRAGMA table_info(tokens)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE tokens ADD COLUMN nummer TEXT NOT NULL DEFAULT ''");
            if (!in_array('platz', array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE vorgaenge ADD COLUMN platz TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 23) {
            // Patientenkarte der Basis: Einwilligungen auch über Patientennummer bzw. Name mit Geburtsdatum finden (nur Prüfwerte), Widerruf mit Zeit.
            $spalten = array_column($pdo->query('PRAGMA table_info(einwilligungen)')->fetchAll(), 'name');
            foreach (["nummer_hash TEXT NOT NULL DEFAULT ''", "person_hash TEXT NOT NULL DEFAULT ''", 'widerrufen INTEGER NOT NULL DEFAULT 0'] as $s)
                if (!in_array(explode(' ', $s)[0], $spalten, true)) $pdo->exec('ALTER TABLE einwilligungen ADD COLUMN ' . $s);
            $setzen = $pdo->prepare('UPDATE einwilligungen SET nummer_hash = ?, person_hash = ? WHERE vorgang_id = ?');
            foreach ($pdo->query('SELECT v.* FROM vorgaenge v JOIN einwilligungen e ON e.vorgang_id = v.id')->fetchAll() as $z) $setzen->execute([...Karte::vomVorgang($z), (int)$z['id']]);
        }
        // „Daten prüfen“ am Pad (src/Daten.php): Auftrag und Antwort nur verschlüsselt, stand offen | vergleich.
        if ($v < 24) $pdo->exec('CREATE TABLE IF NOT EXISTS datenpruefung (kennung TEXT PRIMARY KEY, vorgang_id INTEGER NOT NULL, stand TEXT NOT NULL, daten TEXT NOT NULL, erstellt INTEGER NOT NULL)');
        if ($v < 25) {
            // Patientenkarte und Übersicht des Patienten suchen über Nummer und Geburtsdatum, ohne alle Vorgänge zu lesen
            $pdo->exec("CREATE INDEX IF NOT EXISTS vorgaenge_nummer ON vorgaenge (ltrim(nummer, '0'))");
            $pdo->exec('CREATE INDEX IF NOT EXISTS vorgaenge_geb ON vorgaenge (geburtsdatum)');
        }
        if ($v < 26) {
            // Leistungen der Kasse, für die das Dokument gilt (Seite::deckt; JSON, '' = keine Angabe): Die Kasse fragt nur noch nach dem, was fehlt.
            if (!in_array('deckt', array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE vorgaenge ADD COLUMN deckt TEXT NOT NULL DEFAULT ''");
            // Zeitpunkt des letzten „Erneut ablegen“: Ab da läuft die Ablage wieder normal und wird eine Stunde lang nicht gemeldet.
            if (!in_array('ablage_seit', array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name'), true)) $pdo->exec('ALTER TABLE vorgaenge ADD COLUMN ablage_seit INTEGER NOT NULL DEFAULT 0');
            // Hinweis „noch nicht in der Akte“ für Dokumente ohne Weg in die Akte erst ab jetzt, nicht rückwirkend für alles Frühere (Fehlgeschlagenes meldet er immer).
            $pdo->prepare('INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES (?, ?)')->execute(['akte_hinweis_ab', (string)($v > 0 ? time() : 0)]);
        }
        if ($v < 27) {
            // Leistungen aus der Liste der Kasse und Betrag im Vertrag (Vertrag.php): an der Vorlage gewählt, am Vorgang festgehalten (leistungen, betrag), '' = kein Vertrag.
            $da = array_column($pdo->query('PRAGMA table_info(vorlagen)')->fetchAll(), 'name');
            if (!in_array('kassenleistungen', $da, true)) $pdo->exec("ALTER TABLE vorlagen ADD COLUMN kassenleistungen TEXT NOT NULL DEFAULT ''");
            if (!in_array('preis', $da, true)) $pdo->exec('ALTER TABLE vorlagen ADD COLUMN preis INTEGER NOT NULL DEFAULT 0');
            if (!in_array('vertrag', array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE vorgaenge ADD COLUMN vertrag TEXT NOT NULL DEFAULT ''");
        }
        // Vertrag gilt für alle Behandlungen innerhalb von so vielen Monaten ab der Unterschrift (Vertrag::MONATE); 0 = eine Behandlung.
        if ($v < 28 && !in_array('gilt', array_column($pdo->query('PRAGMA table_info(vorlagen)')->fetchAll(), 'name'), true)) $pdo->exec('ALTER TABLE vorlagen ADD COLUMN gilt INTEGER NOT NULL DEFAULT 0');
        if ($v < 29 && $v > 0) {
            // „Wer darf Auskunft bekommen?“ (Verzeichnis der Basis): Muster einmal anlegen; neue Installationen bekommen es mit den anderen Mustern.
            [$art, $titel, $text] = Seite::AUSKUNFT_MUSTER;
            $pdo->prepare('INSERT INTO vorlagen (art, titel, text, aktiv, muster, geaendert) VALUES (?, ?, ?, 1, 1, ?)')->execute([$art, $titel, $text, time()]);
        }
        if ($v < 30) {
            // marke: was beim Schreiben in die Akte schon sicher steht und was offen ist (PraxisherzMarke); kontakt_frage: bisherige Kontaktdaten, wie die Rückfrage sie zeigt (JSON)
            $da = array_column($pdo->query('PRAGMA table_info(vorgaenge)')->fetchAll(), 'name');
            foreach (['marke', 'kontakt_frage'] as $n) if (!in_array($n, $da, true)) $pdo->exec("ALTER TABLE vorgaenge ADD COLUMN $n TEXT NOT NULL DEFAULT ''");
        }
        $pdo->exec('PRAGMA user_version=' . self::VERSION);
    }

    private static function musterAnlegen(\PDO $pdo): void {
        $st = $pdo->prepare('INSERT INTO vorlagen (art, titel, text, aktiv, muster, geaendert) VALUES (?, ?, ?, 1, 1, ?)');
        foreach ([...Seite::muster(), Seite::TEAM_MUSTER, Seite::AUSKUNFT_MUSTER] as [$art, $titel, $text]) $st->execute([$art, $titel, $text, time()]);
    }

    /** Muster „Versand und Einwilligung“ mit Bausteinen: Wahl von Rechnungen und Dokumenten, Einwilligung in den E-Mail-Versand (Verzeichnis). */
    public static function einwilligungsMuster(\PDO $pdo): void {
        $spalten = array_column($pdo->query('PRAGMA table_info(vorlagen)')->fetchAll(), 'name');
        if (!in_array('bloecke', $spalten, true)) return;
        $bl = Bausteine::pruefen(Zentral::musterBloecke());
        $pdo->prepare('INSERT INTO vorlagen (art, titel, text, aktiv, muster, geaendert, bloecke) VALUES (?, ?, ?, 1, 1, ?, ?)')
            ->execute(['datenschutz', 'Versand und Einwilligung (Muster)', Bausteine::alsText($bl), time(), json_encode($bl, JSON_UNESCAPED_UNICODE)]);
    }
}
