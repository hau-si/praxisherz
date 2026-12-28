<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/** SQLite-Datei der Kasse (payments.sqlite) mit Schema-Pflege, Transaktionen und Dateisperren. */
final class Database {
    /** Aktueller Stand des Schemas (PRAGMA user_version). */
    private const STAND = 45;

    private const TEXT = "TEXT NOT NULL DEFAULT ''";
    private const NULL_ZAHL = 'INTEGER NOT NULL DEFAULT 0';

    public readonly \PDO $pdo;

    /** Ob gerade eine Transaktion über transaction() offen ist (PDO erkennt ein eigenes BEGIN nicht sicher). */
    public bool $inTransaction = false;

    public function __construct(public readonly string $directory) {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Der Datenordner der Kasse ist nicht verfügbar.');
        }
        $this->pdo = new \PDO('sqlite:' . $directory . '/payments.sqlite', null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        foreach (['foreign_keys=ON', 'busy_timeout=5000', 'journal_mode=WAL', 'synchronous=FULL'] as $pragma) {
            // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
            for ($bis = microtime(true) + 10; ; ) try { $this->pdo->exec('PRAGMA ' . $pragma); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        }
    }

    /** Spalten, die nach und nach dazukamen; ältere Dateien bekommen sie per ALTER TABLE. */
    private static function nachtraege(): array {
        $t = self::TEXT;
        $z = self::NULL_ZAHL;
        return [
            'services' => [
                'category' => $t, 'goae_code' => $t, 'factor' => $t,
                'fee_type' => "TEXT NOT NULL DEFAULT 'standard'",
                'on_request' => $z, 'vat' => $z, 'base_cents' => $z,
                'default_reason' => $t, 'signature' => $z,
            ],
            'visits' => [
                'patient_address' => "TEXT NOT NULL DEFAULT '[]'",
                'signatur_offen' => $z, 'patient_nummer' => $t, 'signiert_at' => $z,
                'signiert_fuer' => $t,   // seit Stand 37: Leistungen (JSON-Liste ihrer IDs), die unterschrieben sind; '' = für alle (Unterschriften ohne diese Angabe)
                // Seit Stand 34: Start aus T2med lädt den Patienten nach der Antwort an den Starter (laedt = 1, Fehlertext in ladefehler);
                // Kontaktdaten aus diesem Abruf verschlüsselt für kurze Zeit (App::KONTAKT_FRISCH), damit kein zweiter Abruf nötig ist.
                'platz' => $t,      // PC, an dem der Besuch geöffnet wurde (GDT-Datei der Signatur im Hintergrund)
                'laedt' => $z, 'ladefehler' => $t, 'kontakt_cipher' => $t, 'kontakt_at' => $z,
            ],
            'payments' => [
                'doc_number' => $t, 'storno_at' => 'INTEGER', 'invoice_json' => 'TEXT', 'inbox_id' => 'TEXT', 't2med_invoice' => 'TEXT',
                'export_status' => $t, 'export_error' => $t, 'export_path' => $t,
                'auto_print' => $z, 'print_status' => $t, 'print_error' => $t, 'print_info' => $t,
                'druck_platz' => $t,   // seit Stand 40: PC, an dem die Zahlung begann; dort druckt, was danach von selbst kommt (App::amPlatz)
                'labor' => $t,   // seit Stand 45: Kennung des Auftrags „Zusatzwerte zur Blutabnahme“ (Laborauftraege), '' = keiner
                't2med_done_at' => 'INTEGER', 'payment_method' => "TEXT NOT NULL DEFAULT 'card'",
                'corrected_cents' => 'INTEGER', 'voided_at' => 'INTEGER', 'correction_note' => $t,
                'akte_weg' => $t, 'ohne_unterschrift_von' => $t, 'ohne_unterschrift_at' => 'INTEGER',
                // Seit Stand 32: seit wann SumUp zu einer laufenden Kartenzahlung keinen Umsatz kennt, und wie sie geklärt wurde
                // ('' | zeit | hand | dienst | doch | doppelt, siehe App::refreshPayment, nichtBezahlt, zahlungenAbgleichen).
                'ohne_umsatz_seit' => 'INTEGER', 'geklaert' => $t,
                // Seit Stand 37: Ausstellung der eigenen Rechnung (= Rechnungsdatum), ändert sich danach nie mehr; NULL bei früheren Rechnungen (App::ausgestellt).
                'issued_at' => 'INTEGER',
                // Seit Stand 41: wer den Haken „in T2med gebucht“ gesetzt hat, und was die letzte Datensicherung von T2med zu dieser Rechnung sagt
                // ('' | bezahlt | teilweise | offen | storniert | betrag | fehlt | unklar, T2medBezahlt); t2med_rest = was dort noch fehlt, in Cent.
                't2med_done_von' => $t, 't2med_stand' => $t, 't2med_rest' => $z,
            ],
            'admin_sessions' => [
                'role' => "TEXT NOT NULL DEFAULT 'admin'", 'remember' => $z, 'net' => $t, 'label' => $t,
                'last_used' => $z, 'confirmed_at' => $z,
            ],
            'invoice_inbox' => [
                'parked_at' => 'INTEGER', 'transfer_at' => 'INTEGER', 'printed_at' => 'INTEGER',
                'lxp_status' => $t, 'lxp_job_id' => $t, 'lxp_sent_at' => 'INTEGER', 'lxp_mode' => $t, 'lxp_error' => $t,
                'lxp_duplikat' => $z, 'mail_status' => $t, 'mail_sent_at' => 'INTEGER', 'mail_weg' => $t,
                // Seit Stand 41: „bezahlt laut T2med“ (T2medBezahlt): wann abgehakt, Tag der Zahlung, zurückgenommen (dann nie wieder von selbst), Auffälliges
                't2med_bezahlt' => 'INTEGER', 't2med_bezahlt_am' => $t, 't2med_bezahlt_nein' => $z, 't2med_hinweis' => $t,
                'pdf' => 'BLOB',   // Prüfwert der Datei (RechnungPdf)
                'export_status' => $t, 'export_error' => $t, 'export_path' => $t,
                // Seit Stand 42: Brief aus dem Drucker „vBriefversand“ wartet auf „Verschicken“ (Briefe): seit wann, Seitenzahl und Anschrift (JSON)
                'brief_wartet' => 'INTEGER', 'brief_info' => $t,
            ],
            'patient_versand' => ['quelle' => $t],
            'stornos' => ['akte' => $t],   // seit Stand 37: Eintrag „storniert“ in der T2med-Akte ('' keiner nötig | ok | hand | test)
            'vertraege' => ['bis' => $t],   // seit Stand 39: Vertrag über alle Behandlungen eines Zeitraums ('' = eine Behandlung)
        ];
    }

    public function migrate(): void {
        $lesen = fn(): int => (int)$this->pdo->query('PRAGMA user_version')->fetchColumn();
        $stand = $lesen();
        if ($stand === self::STAND) return;
        if ($stand > self::STAND) throw new \RuntimeException('Die Datenbank stammt von einer neueren Fassung der Kasse.');
        $grundschema = (string)file_get_contents(__DIR__ . '/schema.sql');
        // Seiten und Dienste öffnen die Datei nach dem Update gleichzeitig: Umstellen darf nur einer, die anderen warten und finden sie fertig vor.
        $this->pdo->exec('PRAGMA busy_timeout=30000');
        $this->transaction(function () use ($grundschema, $lesen): void {
            if ($lesen() >= self::STAND) return;
            $laborNeu = $this->one("SELECT 1 AS da FROM sqlite_master WHERE type='table' AND name='laborpakete'") === null;
            $this->pdo->exec($grundschema);
            if ($laborNeu) Laborpakete::anlegen($this);   // seit Stand 44: mitgelieferte Pakete genau einmal
            foreach (self::nachtraege() as $tabelle => $spalten) {
                $vorhanden = [];
                foreach ($this->pdo->query("PRAGMA table_info($tabelle)") as $zeile) $vorhanden[$zeile['name']] = true;
                foreach ($spalten as $spalte => $art) {
                    if (!isset($vorhanden[$spalte])) $this->pdo->exec("ALTER TABLE $tabelle ADD COLUMN $spalte $art");
                }
            }
            // Der Index braucht die Spalte t2med_invoice, deshalb erst nach den Nachträgen.
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS payment_t2med_invoice ON payments(t2med_invoice)');
            // Startseite und Aufräumen suchen nach Eingangszeit (seit Stand 33).
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS invoice_inbox_received ON invoice_inbox(received_at)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS payment_inbox ON payments(inbox_id)');
            // Patientenkarte und Übersicht des Patienten suchen über Patientennummer und Geburtsdatum (seit Stand 36).
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS visits_nummer ON visits(ltrim(patient_nummer, '0'))");
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS visits_birthdate ON visits(patient_birthdate)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS invoice_inbox_birthdate ON invoice_inbox(patient_birthdate)');
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS payment_labor ON payments(labor) WHERE labor<>''");
            // Je Vorgang höchstens eine laufende oder erfolgreiche Zahlung. Stornierte zählen nicht (seit Stand 31):
            // sonst ließe sich nach einem Storno im selben Vorgang nicht erneut kassieren. Braucht die Spalte storno_at.
            $this->pdo->exec('DROP INDEX IF EXISTS visit_unfinished_payment');
            $this->pdo->exec("CREATE UNIQUE INDEX visit_unfinished_payment ON payments(visit_id)
                WHERE payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND storno_at IS NULL");
            $this->pdo->exec('PRAGMA user_version=' . self::STAND);
        });
        $this->pdo->exec('PRAGMA busy_timeout=5000');
    }

    public function query(string $sql, array $params = []): \PDOStatement {
        $anweisung = $this->pdo->prepare($sql);
        $anweisung->execute($params);
        return $anweisung;
    }

    public function one(string $sql, array $params = []): ?array {
        $zeile = $this->query($sql, $params)->fetch();
        return is_array($zeile) ? $zeile : null;
    }

    public function transaction(callable $action): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE'); // Schreibsperre sofort holen
        $this->inTransaction = true;
        try {
            $ergebnis = $action();
        } catch (\Throwable $fehler) {
            $this->inTransaction = false;
            $this->pdo->exec('ROLLBACK');
            throw $fehler;
        }
        try {
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $fehler) {
            $this->inTransaction = false;
            $this->pdo->exec('ROLLBACK');
            throw $fehler;
        }
        $this->inTransaction = false;
        return $ergebnis;
    }

    /** Führt $action unter einer nicht blockierenden Dateisperre aus; ist sie belegt, gibt es 409. */
    public function locked(string $name, callable $action): mixed {
        $datei = $this->directory . '/lock-' . hash('sha256', $name);
        $sperre = fopen($datei, 'c');
        if ($sperre === false) throw new Problem('Dieser Vorgang läuft bereits. Bitte einen Moment warten.', 409);
        if (!flock($sperre, LOCK_EX | LOCK_NB)) {
            fclose($sperre);
            throw new Problem('Dieser Vorgang läuft bereits. Bitte einen Moment warten.', 409);
        }
        try {
            return $action();
        } finally {
            flock($sperre, LOCK_UN);
            fclose($sperre);
        }
    }
}
