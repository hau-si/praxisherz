<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/** SQLite-Datenbank der Basis (Datei core.sqlite im Datenordner, Schema in schema.sql, Stand in PRAGMA user_version). */
final class Database {
    public const VERSION = 11;
    private const DATEI = 'core.sqlite';
    /** Einstellungen je Verbindung: Fremdschlüssel prüfen, bei Sperren warten, WAL, sicheres Schreiben. */
    private const PRAGMAS = ['foreign_keys' => 'ON', 'busy_timeout' => '5000', 'journal_mode' => 'WAL', 'synchronous' => 'FULL'];

    /** Offene Verbindung (Fehler als Ausnahme, Zeilen als assoziative Arrays). */
    public readonly \PDO $pdo;
    /** Kurzlebige Stände im Arbeitsspeicher statt in der Datenbank. */
    public readonly Fluechtig $fluechtig;
    /** Tiefe laufender transaction()-Aufrufe; nur die äußerste beginnt und beendet die SQLite-Transaktion. */
    private int $ebene = 0;

    /** Fehlt die Datei, ist das in Ordnung. Schließt gerade ein anderer, verschwinden -wal und -shm zwischen zwei Blicken: Erst wer mehrmals hintereinander da und gesperrt ist, zählt. */
    private static function beschreibbar(string $datei): bool {
        for ($i = 0; $i < 15; $i++) {
            clearstatcache(true, $datei);
            if (!file_exists($datei) || is_writable($datei)) return true;
            usleep(random_int(500, 3000));      // ungleichmäßig, damit es nicht im Takt des anderen immer wieder danebengeht
        }
        return false;
    }

    public function __construct(
        public readonly string $directory,
    ) {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Datenverzeichnis nicht verfügbar.');
        }
        $this->fluechtig = new Fluechtig($directory);
        $pfad = $directory . '/' . self::DATEI;
        foreach (['', '-wal', '-shm'] as $endung) {
            $datei = $pfad . $endung;
            if (self::beschreibbar($datei)) continue;
            throw new \RuntimeException('Die Datenbankdatei ' . basename($datei) . ' ist für den Dienst nicht beschreibbar (Besitzer oder Rechte falsch). Reparatur: sudo chown -R ph-core:ph-core ' . $directory . ' && sudo chmod 700 ' . $directory);
        }
        $this->pdo = new \PDO('sqlite:' . $pfad, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        foreach (self::PRAGMAS as $name => $wert) {
            // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
            for ($bis = microtime(true) + 10; ; ) try { $this->pdo->exec("PRAGMA $name=$wert"); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        }
    }

    /** Bringt die Datenbank auf VERSION. Eine neuere Datenbank (spätere Basis) wird nicht angefasst. */
    public function migrate(): void {
        $lesen = fn(): int => (int)$this->pdo->query('PRAGMA user_version')->fetchColumn();
        $stand = $lesen();
        if ($stand === self::VERSION) return;
        if ($stand > self::VERSION) throw new \RuntimeException('Datenbank ist neuer als die Basis.');
        // Seiten und Dienste öffnen die Datei nach dem Update gleichzeitig: Umstellen darf nur einer, die anderen warten und finden sie fertig vor.
        $this->pdo->exec('PRAGMA busy_timeout=30000');
        $this->transaction(function () use ($lesen): void {
            $stand = $lesen();
            if ($stand >= self::VERSION) return;
            $schema = file_get_contents(__DIR__ . '/schema.sql');
            $this->pdo->exec($schema === false ? '' : $schema);
            if ($stand > 0 && $stand < 3) $this->modulrechteUebernehmen();
            if ($stand > 0 && $stand < 8) $this->patientenRechtGeben();
            if ($stand > 0 && $stand < 9) $this->texteRechtGeben();
            if ($stand > 0 && $stand < 10) $this->rueckVorgabeLoesen();
            $this->pdo->exec('PRAGMA user_version=' . self::VERSION);
        });
        $this->pdo->exec('PRAGMA busy_timeout=' . self::PRAGMAS['busy_timeout']);
    }

    /** Bis Version 2 gab es nur kopierte Rechte je Modul (user_modules): sie gelten jetzt als Einzelrechte ohne Rolle, nichts ändert sich für die Benutzer. */
    private function modulrechteUebernehmen(): void {
        $eintragen = $this->pdo->prepare('INSERT OR IGNORE INTO user_overrides(user_id,perm,allow) VALUES(?,?,1)');
        foreach ($this->pdo->query('SELECT user_id,module,admin,rights FROM user_modules')->fetchAll() as $zeile) {
            $rechte = [];
            if ((int)$zeile['admin'] === 1) $rechte[] = '@admin';
            $liste = json_decode((string)$zeile['rights'], true);
            if (is_array($liste)) {
                foreach ($liste as $recht) if (is_string($recht)) $rechte[] = $recht;
            }
            foreach ($rechte as $recht) $eintragen->execute([$zeile['user_id'], $zeile['module'] . ':' . $recht]);
        }
    }

    /**
     * Version 8 (Basis 0.22.0-beta.358): Das Telefonbuch steht jetzt in der Basis (Praxis → Verzeichnis, Recht „core:patienten“). Gespeicherte
     * Gruppen und Einzelrechte, die im Telefon das Telefonbuch durchsuchen oder bearbeiten durften, bekommen das Recht der Basis dazu –
     * sonst fände z. B. eine angepasste MFA-Gruppe in keinem Modul mehr einen Patienten.
     */
    private function patientenRechtGeben(): void {
        $alt = ['telefon:patienten', 'telefon:telefonbuch'];
        $gruppen = json_decode((string)$this->setting('benutzer.gruppen'), true);
        if (is_array($gruppen)) {
            foreach ($gruppen as $name => $g) {
                $rechte = is_array($g) ? (array)($g['rechte'] ?? []) : [];
                if (array_intersect($alt, $rechte) && !in_array('core:patienten', $rechte, true)) $gruppen[$name]['rechte'][] = 'core:patienten';
            }
            $this->query('UPDATE settings SET value=?, updated_at=? WHERE key=?', [json_encode($gruppen, JSON_UNESCAPED_UNICODE), time(), 'benutzer.gruppen']);
        }
        $this->pdo->exec("INSERT OR IGNORE INTO user_overrides(user_id,perm,allow) SELECT DISTINCT user_id,'core:patienten',1 FROM user_overrides
            WHERE perm IN ('telefon:patienten','telefon:telefonbuch') AND allow=1");
    }

    /**
     * Version 9: Antworttexte und E-Mail-Signatur stehen jetzt in der Basis (Praxis → Texte und Signatur, Recht „core:texte“). Wer sie bisher ändern durfte,
     * darf es weiter: im Telefon das Recht „vorgaenge“ (einzeln entzogen bleibt entzogen), dazu die Admins der Module Telefon und Dokumente (Faxbausteine).
     */
    private function texteRechtGeben(): void {
        $gruppen = json_decode((string)$this->setting('benutzer.gruppen'), true);
        if (is_array($gruppen)) {
            foreach ($gruppen as $name => $g) {
                $rechte = is_array($g) ? (array)($g['rechte'] ?? []) : [];
                if ((in_array('telefon:vorgaenge', $rechte, true) || array_intersect(['telefon', 'dokumente'], is_array($g) ? (array)($g['admin'] ?? []) : [])) && !in_array('core:texte', $rechte, true)) $gruppen[$name]['rechte'][] = 'core:texte';
            }
            $this->query('UPDATE settings SET value=?, updated_at=? WHERE key=?', [json_encode($gruppen, JSON_UNESCAPED_UNICODE), time(), 'benutzer.gruppen']);
        }
        $this->pdo->exec("INSERT OR IGNORE INTO user_overrides(user_id,perm,allow) SELECT DISTINCT user_id,'core:texte',1 FROM user_overrides
            WHERE perm IN ('telefon:vorgaenge','telefon:@admin','dokumente:@admin') AND allow=1");
        $this->pdo->exec("INSERT OR IGNORE INTO user_overrides(user_id,perm,allow) SELECT DISTINCT user_id,'core:texte',0 FROM user_overrides WHERE perm='telefon:vorgaenge' AND allow=0");
    }

    /**
     * Version 10: „Rückgängig nach dem Verschicken“ ist mit 10 statt 5 Sekunden vorgegeben. Bis dahin stand die frühere Vorgabe 5 schon dann in den
     * Texten, wenn jemand irgendeinen Text geändert hatte. Gewählt ist sie nur, wenn auch das Verzeichnis sie kennt (Web::texte, Aktion „rueck“).
     */
    private function rueckVorgabeLoesen(): void {
        $texte = json_decode((string)$this->setting('praxis.texte'), true);
        if (!is_array($texte) || ($texte['rueck'] ?? null) !== 5) return;
        try { if (Verzeichnis::rueckGewaehlt()) return; } catch (\Throwable) { return; }   // Verzeichnis gerade nicht lesbar: Zeit lassen, wie sie ist – nie die Umstellung der Basis aufhalten
        unset($texte['rueck']);
        $this->store('praxis.texte', (string)json_encode($texte, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** Vorbereitete Anweisung mit Parametern, bereits ausgeführt. */
    public function query(string $sql, array $params = []): \PDOStatement {
        $anweisung = $this->pdo->prepare($sql);
        $anweisung->execute($params);
        return $anweisung;
    }

    /** Erste Zeile des Ergebnisses oder null. */
    public function one(string $sql, array $params = []): ?array {
        $zeile = $this->query($sql, $params)->fetch();
        return is_array($zeile) ? $zeile : null;
    }

    /**
     * Führt $action in einer Schreibtransaktion aus und gibt ihr Ergebnis zurück. Verschachtelte Aufrufe laufen in der
     * äußeren Transaktion mit; eine Ausnahme an beliebiger Stelle macht dann alles rückgängig.
     */
    public function transaction(callable $action): mixed {
        if ($this->ebene > 0) {
            $this->ebene++;
            try {
                return $action();
            } finally {
                $this->ebene--;
            }
        }
        $this->ebene = 1;
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            try {
                $ergebnis = $action();
                $this->pdo->exec('COMMIT');
            } catch (\Throwable $fehler) {
                // Hat SQLite die Transaktion schon selbst beendet, scheitert ROLLBACK; maßgeblich bleibt der ursprüngliche Fehler.
                try { $this->pdo->exec('ROLLBACK'); } catch (\PDOException) { }
                throw $fehler;
            }
            return $ergebnis;
        } finally {
            $this->ebene = 0;
        }
    }

    public function setting(string $key): ?string {
        $row = $this->one('SELECT value FROM settings WHERE key=?', [$key]);
        return $row ? $row['value'] : null;
    }

    public function store(string $key, string $value): void {
        $this->query('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at WHERE settings.value IS NOT excluded.value OR excluded.updated_at-settings.updated_at NOT BETWEEN 0 AND 59',
            [$key, $value, time()]);
    }
}
