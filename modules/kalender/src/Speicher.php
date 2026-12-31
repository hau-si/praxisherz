<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** SQLite-Datenbank des Moduls (kalender.db); Aufbau in lib/schema.sql, Fassung über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/kalender';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static int $tiefe = 0;
    public const VERSION = 16;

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
        // Akuttermine online (Klassen Online, Klaeren): online = jede Zeit, die je auf der Homepage stand, mit ihren Kästchen; platz = <Beginn>.<nr> kommt nie wieder.
        // bleibt = einmal vom Team geholt, geht an dem Tag nicht mehr hinaus. online_eingang = schon verarbeitete Buchungen und Absagen; frei = das Plugin darf die Zeit freigeben.
        // nachrichten.ab = SMS im gemeinsamen Takt, frühestens dann. Der Akuttermin gilt online für heute und den nächsten Termintag (vorlauf_tage 0).
        if ($v < 4) $pdo->exec("CREATE TABLE online(nr INTEGER PRIMARY KEY AUTOINCREMENT, platz TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL, tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL, bis INT NOT NULL,
                stand TEXT NOT NULL CHECK(stand IN ('angeboten','wird_geholt','geholt','gebucht','gesperrt')), folge INT NOT NULL DEFAULT 0, bleibt INT NOT NULL DEFAULT 0, zellen TEXT NOT NULL, fenster INT NOT NULL DEFAULT 0, kontingent INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', seit INT NOT NULL);
            CREATE INDEX online_tag ON online(tag, stand);
            CREATE TABLE online_eingang(buchung TEXT PRIMARY KEY, art TEXT NOT NULL, termin INT, platz TEXT NOT NULL DEFAULT '', ergebnis TEXT NOT NULL, frei INT NOT NULL DEFAULT 0, zeit INT NOT NULL) WITHOUT ROWID;
            CREATE INDEX online_eingang_termin ON online_eingang(termin);
            CREATE TABLE klaeren(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT, platz TEXT NOT NULL DEFAULT '', buchung TEXT NOT NULL DEFAULT '', grund TEXT NOT NULL, zeit INT NOT NULL, erledigt INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '');
            CREATE UNIQUE INDEX termine_link ON termine(link_hash) WHERE link_hash IS NOT NULL;
            ALTER TABLE nachrichten ADD COLUMN ab INT NOT NULL DEFAULT 0;
            UPDATE terminarten SET vorlauf_tage = 0 WHERE rowid = (SELECT MIN(rowid) FROM terminarten);
            INSERT OR IGNORE INTO einstellungen(name, wert) SELECT 'online_art', kennung FROM terminarten ORDER BY rowid LIMIT 1");      // online geht vorerst nur die mitgelieferte Terminart
        // Alltag: zeitsperren = einzelne Stunden für neue Termine gesperrt (Klasse Zeitsperre; „sperren“ meint dagegen Personen), weg = wieder freigegeben, zeitsperren_aus = nur an
        // diesem Tag freigegeben. luft = nach so vielen Zeiten bleibt eine frei. freigabe = ab wann der nächste Termintag online geht; wer schon online bucht, behält „sofort“.
        // Vorbereitet: Verzug je Tag und wer mit welchem Verzug schon informiert ist. link_kennung = Kennung, aus der der Absagelink dieses Termins entsteht; sie zieht beim Verlegen mit.
        if ($v < 5) $pdo->exec("CREATE TABLE zeitsperren(id INTEGER PRIMARY KEY AUTOINCREMENT, wochentag INT NOT NULL, woche INT NOT NULL DEFAULT 0, ab TEXT NOT NULL, bis_tag TEXT NOT NULL DEFAULT '', von INT NOT NULL, bis INT NOT NULL CHECK(bis > von),
                grund TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, weg INT NOT NULL DEFAULT 0);
            CREATE TABLE zeitsperren_aus(sperre INT NOT NULL REFERENCES zeitsperren(id), tag TEXT NOT NULL, PRIMARY KEY(sperre, tag)) WITHOUT ROWID;
            ALTER TABLE rueck ADD COLUMN sperre INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN luft INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN freigabe TEXT NOT NULL DEFAULT 'abend' CHECK(freigabe IN ('sofort','abend','tag'));
            ALTER TABLE terminarten ADD COLUMN freigabe_uhr INT NOT NULL DEFAULT 1080;
            UPDATE terminarten SET freigabe = 'sofort' WHERE online = 1;
            ALTER TABLE tage ADD COLUMN verzug INT NOT NULL DEFAULT 0;
            ALTER TABLE tage ADD COLUMN verzug_seit INT NOT NULL DEFAULT 0;
            ALTER TABLE tage ADD COLUMN verzug_wer TEXT NOT NULL DEFAULT '';
            CREATE TABLE verzug_info(termin INT NOT NULL REFERENCES termine(id), minuten INT NOT NULL, zeit INT NOT NULL, nachricht INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', PRIMARY KEY(termin, minuten)) WITHOUT ROWID;
            CREATE TABLE nachrichten_neu(id INTEGER PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('neu','verlegt','absage','verzug')), fassung INT NOT NULL, job TEXT NOT NULL DEFAULT '',
                stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler','zurueck')), meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '', ab INT NOT NULL DEFAULT 0, nummer TEXT NOT NULL DEFAULT '');
            INSERT INTO nachrichten_neu(id, termin, art, fassung, job, stand, meldung, zeit, wer, ab) SELECT id, termin, art, fassung, job, stand, meldung, zeit, wer, ab FROM nachrichten;
            DROP TABLE nachrichten;
            ALTER TABLE nachrichten_neu RENAME TO nachrichten;
            CREATE INDEX nachrichten_termin ON nachrichten(termin);
            ALTER TABLE termine ADD COLUMN link_kennung TEXT NOT NULL DEFAULT '';
            UPDATE termine SET link_kennung = COALESCE((WITH RECURSIVE v(id, ersetzt, kennung) AS (SELECT a.id, a.ersetzt, a.kennung FROM termine a WHERE a.id = termine.id
                UNION ALL SELECT b.id, b.ersetzt, b.kennung FROM termine b JOIN v ON b.id = v.ersetzt) SELECT kennung FROM v WHERE ersetzt IS NULL), '') WHERE link_hash IS NOT NULL");
        if ($v < 6) UmstellungErinnerung::tun($pdo);
        if ($v < 7) UmstellungZeiten::tun($pdo);
        if ($v < 8) UmstellungBuchung::tun($pdo);
        if ($v < 9) UmstellungAusfall::tun($pdo);
        if ($v < 10) UmstellungMenue::tun($pdo);
        if ($v < 11) UmstellungRegeln::tun($pdo);
        if ($v < 12) UmstellungTerminarten::tun($pdo);
        if ($v < 13) UmstellungEinladung::tun($pdo);
        if ($v < 14) UmstellungDienstplan::tun($pdo);
        if ($v < 15) UmstellungLabor::tun($pdo);
        if ($v < 16) UmstellungAkte::tun($pdo);
        // Schlagwörter zu den mitgelieferten Anlässen, die noch so heißen
        $st = $v < 4 ? $pdo->prepare('INSERT OR IGNORE INTO anliegen_woerter(anliegen, wort, norm) SELECT id, ?, ? FROM anliegen WHERE name = ?') : null;
        foreach ($st ? Woerter::ANLAESSE : [] as $name => $woerter) foreach ($woerter as $w) $st->execute([$w, Woerter::norm($w), $name]);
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
        self::tun('INSERT INTO einstellungen(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert WHERE einstellungen.wert IS NOT excluded.wert', [$name, $wert]);
    }

    /** Verlauf eines Termins (nur Vorgang und wer); $inhalt nur verschlüsselt. */
    public static function verlauf(\PraxisherzModul $k, int $termin, ?int $person, string $was, string $wer, string $inhalt = ''): void {
        self::tun('INSERT INTO verlauf(termin, person, zeit, wer, was, inhalt) VALUES(?, ?, ?, ?, ?, ?)', [$termin, $person, Zeit::jetzt(), mb_substr($wer, 0, 120), $was, $inhalt === '' ? '' : $k->verschluesseln($inhalt, 'termin')]);
    }

    /** Geheimer Wert dieses Kalenders (Hex); entsteht einmal mit $neu und liegt verschlüsselt in den Einstellungen. */
    public static function geheim(\PraxisherzModul $k, string $name, ?callable $neu = null): string {
        static $klar = [];
        $roh = self::wert($name);
        if ($roh === '') {
            self::tun('INSERT OR IGNORE INTO einstellungen(name, wert) VALUES(?, ?)', [$name, $k->verschluesseln($neu ? $neu() : bin2hex(random_bytes(32)), $name)]);
            $roh = self::wert($name);            // ein anderer kann schneller gewesen sein
        }
        return $klar[$roh] ??= $k->entschluesseln($roh, $name);
    }

    /** Prüfwert (HMAC) zum Wiederfinden ohne Klartext. */
    public static function pruefwert(\PraxisherzModul $k, string $klartext): string { return hash_hmac('sha256', $klartext, self::geheim($k, 'pruefwert')); }
}
