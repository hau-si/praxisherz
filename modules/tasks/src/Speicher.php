<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/** SQLite-Datenbank des Moduls (Arbeitsplätze, Funktionen, Aufgaben, Abhak-Einträge, Wochenplan, Gerätebuch); Schema über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/tasks';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 17;

    /** Gruppen der Bestellartikel und Lagerorte beim ersten Start (frei änderbar). */
    public const ARTIKELGRUPPEN = ['Medikamente', 'Medizinbedarf', 'Büro'];
    public const LAGERORTE = ['Notfallkoffer', 'Medikamentenvorrat'];

    /** Arbeitsplätze und Funktionen beim ersten Start (frei änderbar). */
    public const PLAETZE = ['Empfang', 'Labor', 'Telefon', 'Eingriffsraum'];
    public const FUNKTIONEN = ['Impfmanagement', 'Praxismanagement', 'Abrechnungsmanagement'];

    public static function pdo(): \PDO {
        $datei = self::$data . '/tasks.db';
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
            $pdo->exec('CREATE TABLE plaetze (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, pos INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            // gruppe: Name einer Gruppe der Basis (alle Mitglieder haben die Funktion); zusätzlich einzelne Personen in funktion_personen.
            $pdo->exec('CREATE TABLE funktionen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, gruppe TEXT NOT NULL DEFAULT \'\', pos INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE funktion_personen (funktion INTEGER NOT NULL REFERENCES funktionen(id) ON DELETE CASCADE, login TEXT NOT NULL, PRIMARY KEY (funktion, login))');
            // art: alle | platz | funktion (ziel = id); intervall: tag | woche | monat | quartal | halbjahr | jahr | tage (alle n Tage ab start)
            $pdo->exec('CREATE TABLE aufgaben (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                titel TEXT NOT NULL,
                hinweis TEXT NOT NULL DEFAULT \'\',
                art TEXT NOT NULL,
                ziel INTEGER NOT NULL DEFAULT 0,
                intervall TEXT NOT NULL,
                n INTEGER NOT NULL DEFAULT 0,
                start TEXT NOT NULL DEFAULT \'\',
                wochentage TEXT NOT NULL DEFAULT \'12345\',
                qm_dok INTEGER NOT NULL DEFAULT 0,
                pos INTEGER NOT NULL DEFAULT 0,
                aktiv INTEGER NOT NULL DEFAULT 1,
                erstellt INTEGER NOT NULL
            )');
            $pdo->exec('CREATE TABLE erledigt (
                aufgabe INTEGER NOT NULL REFERENCES aufgaben(id) ON DELETE CASCADE,
                periode TEXT NOT NULL,
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                kuerzel TEXT NOT NULL,
                zeit INTEGER NOT NULL,
                PRIMARY KEY (aufgabe, periode)
            )');
            $pdo->exec('CREATE INDEX erledigt_zeit ON erledigt (zeit)');
            // Wochenplan (wochentag 1 = Montag … 7 = Sonntag) und eigene Wahl für einen Tag; die Wahl geht vor.
            $pdo->exec('CREATE TABLE plan (login TEXT NOT NULL, wochentag INTEGER NOT NULL, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, wochentag))');
            $pdo->exec('CREATE TABLE wahl (login TEXT NOT NULL, datum TEXT NOT NULL, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, datum))');
            $pdo->exec('CREATE TABLE geraete (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                standort TEXT NOT NULL DEFAULT \'\',
                seriennr TEXT NOT NULL DEFAULT \'\',
                art TEXT NOT NULL DEFAULT \'\',
                monate INTEGER NOT NULL DEFAULT 0,
                letzte TEXT NOT NULL DEFAULT \'\',
                naechste TEXT NOT NULL DEFAULT \'\',
                firma TEXT NOT NULL DEFAULT \'\',
                kontakt TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL DEFAULT \'\',
                notiz TEXT NOT NULL DEFAULT \'\',
                qm_dok INTEGER NOT NULL DEFAULT 0,
                aktiv INTEGER NOT NULL DEFAULT 1
            )');
            $pdo->exec('CREATE TABLE wartungen (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                geraet INTEGER NOT NULL REFERENCES geraete(id) ON DELETE CASCADE,
                datum TEXT NOT NULL,
                notiz TEXT NOT NULL DEFAULT \'\',
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                zeit INTEGER NOT NULL
            )');
            $st = $pdo->prepare('INSERT INTO plaetze (name, pos) VALUES (?, ?)');
            foreach (self::PLAETZE as $i => $n) $st->execute([$n, $i]);
            $st = $pdo->prepare('INSERT INTO funktionen (name, pos) VALUES (?, ?)');
            foreach (self::FUNKTIONEN as $i => $n) $st->execute([$n, $i]);
        }
        if ($v < 2) {
            // Messwerte und Notizen beim Abhaken (Entwurf B, 28.11.2026); Einstellungen des Moduls (z. B. E-Mail bei Abweichung).
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN mess INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN einheit TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN soll_min REAL');
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN soll_max REAL');
            $pdo->exec('ALTER TABLE erledigt ADD COLUMN wert REAL');
            $pdo->exec('ALTER TABLE erledigt ADD COLUMN abweichung INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE erledigt ADD COLUMN notiz TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('CREATE TABLE einstellungen (name TEXT PRIMARY KEY, wert TEXT NOT NULL)');
        }
        if ($v < 3) {
            // Pinnwand im Team (Notizen je Arbeitsplatz) und Geräteakte (PDF-Dokumente je Gerät), Wahl des Nutzers 29.11.2026.
            $pdo->exec('CREATE TABLE notizen (id INTEGER PRIMARY KEY AUTOINCREMENT, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, text TEXT NOT NULL,
                login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL, erledigt INTEGER NOT NULL DEFAULT 0, erledigt_name TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE TABLE dokumente (id INTEGER PRIMARY KEY AUTOINCREMENT, geraet INTEGER NOT NULL REFERENCES geraete(id) ON DELETE CASCADE, titel TEXT NOT NULL,
                datei TEXT NOT NULL, groesse INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)');
        }
        if ($v < 4) {
            // Fälligkeit im Zeitraum (Monat/Tag bzw. Wochentag, 0 = letzter) und Vorlauf in Tagen (0 = ab Beginn des Zeitraums), Wunsch des Nutzers 01.12.2026.
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN f_monat INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN f_tag INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE aufgaben ADD COLUMN vorlauf INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 5) {
            // Bestellliste (Wahl des Nutzers 01.12.2026: Kacheln zum Melden, Bestellliste je Lieferant). mengen = Standardmengen „1, 2, 5“;
            // bestellungen: je Artikel höchstens eine offene Zeile (bestellt = 0), Bestelltes bleibt für den Verlauf.
            $pdo->exec('CREATE TABLE lieferanten (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, kundennr TEXT NOT NULL DEFAULT \'\', email TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\', notiz TEXT NOT NULL DEFAULT \'\', aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE artikel (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, lieferant INTEGER NOT NULL REFERENCES lieferanten(id), artnr TEXT NOT NULL DEFAULT \'\',
                einheit TEXT NOT NULL DEFAULT \'Stück\', mehrzahl TEXT NOT NULL DEFAULT \'\', mengen TEXT NOT NULL DEFAULT \'1\', notiz TEXT NOT NULL DEFAULT \'\', aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE bestellungen (id INTEGER PRIMARY KEY AUTOINCREMENT, artikel INTEGER NOT NULL REFERENCES artikel(id) ON DELETE CASCADE, menge INTEGER NOT NULL,
                login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL, bestellt INTEGER NOT NULL DEFAULT 0, bestellt_name TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE UNIQUE INDEX bestellungen_offen ON bestellungen (artikel) WHERE bestellt = 0');
        }
        if ($v < 6) {
            // Gruppen und Kennzeichen SSB (Sprechstundenbedarf) der Bestellartikel; Vorrat mit Ablaufdatum je Lagerort (Notfallkoffer, Medikamentenvorrat …),
            // Wahl des Nutzers 02.12.2026: Entwurf A (Liste nach Ablaufdatum). vorlauf = Monate vor Ablauf (0 = Standard aus den Einstellungen);
            // artikel = verknüpfter Bestellartikel (0 = keiner); nachbestellt = Zeit des Nachbestellens; auto = die Automatik hat diesen Ablauf schon gemeldet.
            $pdo->exec('ALTER TABLE artikel ADD COLUMN gruppe INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE artikel ADD COLUMN ssb INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE TABLE artikelgruppen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, pos INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE lagerorte (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, pos INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE vorrat (id INTEGER PRIMARY KEY AUTOINCREMENT, ort INTEGER NOT NULL REFERENCES lagerorte(id), name TEXT NOT NULL, fach TEXT NOT NULL DEFAULT \'\',
                art TEXT NOT NULL DEFAULT \'\', ssb INTEGER NOT NULL DEFAULT 0, menge TEXT NOT NULL DEFAULT \'\', charge TEXT NOT NULL DEFAULT \'\', ablauf TEXT NOT NULL DEFAULT \'\',
                vorlauf INTEGER NOT NULL DEFAULT 0, artikel INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT \'\', nachbestellt INTEGER NOT NULL DEFAULT 0,
                nachbestellt_name TEXT NOT NULL DEFAULT \'\', auto INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            $st = $pdo->prepare('INSERT INTO artikelgruppen (name, pos) VALUES (?, ?)');
            foreach (self::ARTIKELGRUPPEN as $i => $n) $st->execute([$n, $i]);
            $st = $pdo->prepare('INSERT INTO lagerorte (name, pos) VALUES (?, ?)');
            foreach (self::LAGERORTE as $i => $n) $st->execute([$n, $i]);
        }
        if ($v < 7) {
            // Scannen (Wunsch des Nutzers 02.12.2026): code = Kennung der Packung („pzn:…“, „gtin:…“, „code:…“) am Vorrat und am Bestellartikel;
            // vorrat_codes merkt je Kennung, was beim ersten Scannen von Hand eingetragen wurde (Name und Packungsgröße stehen nicht im Code).
            $pdo->exec('ALTER TABLE artikel ADD COLUMN code TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE vorrat ADD COLUMN code TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('CREATE TABLE vorrat_codes (code TEXT PRIMARY KEY, name TEXT NOT NULL, art TEXT NOT NULL DEFAULT \'\', ssb INTEGER NOT NULL DEFAULT 0, menge TEXT NOT NULL DEFAULT \'\',
                vorlauf INTEGER NOT NULL DEFAULT 0, artikel INTEGER NOT NULL DEFAULT 0, fach TEXT NOT NULL DEFAULT \'\')');
        }
        if ($v < 8) {
            // Farbe je Arbeitsplatz (Wunsch des Nutzers 05.12.2026): 1–20 = Farben der Basis, 0 = keine gewählt; der Dienstplan (Personal) zeigt sie.
            $pdo->exec('ALTER TABLE plaetze ADD COLUMN farbe INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 9 && $v >= 1) {
            // „Alle n Tage“: Der Schlüssel eines Hakens war die laufende Nummer seit dem Beginn („T3“). Nach einer Änderung von Beginn oder Abstand
            // galten alte Haken für neue Durchgänge. Jetzt ist der Schlüssel der erste Tag des Durchgangs („T2026-12-01“). Umgestellt wird nur,
            // was zum heutigen Beginn und Abstand passt (abgehakt im Durchgang oder höchstens n − 1 Tage davor = Vorlauf); alles andere
            // stammt aus einer früheren Zählung und bleibt mit dem alten Schlüssel im Verlauf, zählt aber für keinen Durchgang mehr.
            $um = $pdo->prepare('UPDATE OR IGNORE erledigt SET periode = ? WHERE aufgabe = ? AND periode = ?');
            foreach ($pdo->query("SELECT e.aufgabe, e.periode, e.zeit, a.n, a.start FROM erledigt e JOIN aufgaben a ON a.id = e.aufgabe WHERE a.intervall = 'tage' AND e.periode GLOB 'T[0-9]*'")->fetchAll() as $e) {
                $nr = substr((string)$e['periode'], 1);
                $start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$e['start']);
                $n = max(2, (int)$e['n']);
                if (!$start || !ctype_digit($nr) || strlen($nr) > 6) continue;
                $von = $start->modify('+' . ((int)$nr * $n) . ' days');
                $tag = date('Y-m-d', (int)$e['zeit']);
                if ($tag < $von->modify('-' . ($n - 1) . ' days')->format('Y-m-d') || $tag > $von->modify('+' . ($n - 1) . ' days')->format('Y-m-d')) continue;
                $um->execute(['T' . $von->format('Y-m-d'), (int)$e['aufgabe'], (string)$e['periode']]);
            }
        }
        if ($v < 10) {
            // Abläufe (Wunsch des Nutzers 11.12.2026): Schritte nacheinander, je Durchgang einmal; Werte je Durchgang und Schritt.
            // faellig: '' | tage:N | datum:MM-TT:J; quellen: Kennungen früherer Zahl-Schritte; vorschlaege: „0;+5 %;+10 %“.
            $pdo->exec('CREATE TABLE IF NOT EXISTS ablaeufe (id INTEGER PRIMARY KEY AUTOINCREMENT, titel TEXT NOT NULL, hinweis TEXT NOT NULL DEFAULT \'\', art TEXT NOT NULL, ziel INTEGER NOT NULL DEFAULT 0,
                intervall TEXT NOT NULL, start TEXT NOT NULL, aktiv INTEGER NOT NULL DEFAULT 1, muster TEXT NOT NULL DEFAULT \'\', pos INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS ablauf_schritte (id INTEGER PRIMARY KEY AUTOINCREMENT, ablauf INTEGER NOT NULL REFERENCES ablaeufe(id) ON DELETE CASCADE, pos INTEGER NOT NULL DEFAULT 0,
                titel TEXT NOT NULL, hinweis TEXT NOT NULL DEFAULT \'\', art TEXT NOT NULL, einheit TEXT NOT NULL DEFAULT \'\', quellen TEXT NOT NULL DEFAULT \'\', zusammen INTEGER NOT NULL DEFAULT 0,
                vorschlaege TEXT NOT NULL DEFAULT \'\', runden INTEGER NOT NULL DEFAULT 0, link TEXT NOT NULL DEFAULT \'\', faellig TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE TABLE IF NOT EXISTS ablauf_laeufe (id INTEGER PRIMARY KEY AUTOINCREMENT, ablauf INTEGER NOT NULL REFERENCES ablaeufe(id) ON DELETE CASCADE, schluessel TEXT NOT NULL,
                begonnen INTEGER NOT NULL, fertig INTEGER NOT NULL DEFAULT 0, UNIQUE (ablauf, schluessel))');
            $pdo->exec('CREATE TABLE IF NOT EXISTS ablauf_werte (lauf INTEGER NOT NULL REFERENCES ablauf_laeufe(id) ON DELETE CASCADE, schritt INTEGER NOT NULL REFERENCES ablauf_schritte(id) ON DELETE CASCADE,
                wert REAL, text TEXT NOT NULL DEFAULT \'\', daten TEXT NOT NULL DEFAULT \'\', login TEXT NOT NULL, name TEXT NOT NULL, kuerzel TEXT NOT NULL, zeit INTEGER NOT NULL,
                geaendert INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (lauf, schritt))');
        }
        if ($v < 11) {
            // Zeitfenster, Wochenraster und Pflicht/optional (Wunsch des Nutzers 16.12.2026, Entwurf B): Zeitfenster gelten für alle Arbeitsplätze
            // (Minuten seit Mitternacht, tage wie wochentage); einteilung = Aufgabe je Wochentag in einem Zeitfenster (0 = ganztags) mit Reihenfolge;
            // plan und wahl je Zeitfenster (0 = ganzer Tag), damit vormittags ein anderer Arbeitsplatz gelten kann als nachmittags.
            // so geschrieben, dass ein erneuter Lauf nichts doppelt anlegt (Tests stellen user_version zurück)
            $hat = static fn(string $tab, string $sp): bool => in_array($sp, array_column($pdo->query("PRAGMA table_info($tab)")->fetchAll(), 'name'), true);
            if (!$hat('aufgaben', 'pflicht')) $pdo->exec('ALTER TABLE aufgaben ADD COLUMN pflicht INTEGER NOT NULL DEFAULT 1');
            $pdo->exec('CREATE TABLE IF NOT EXISTS zeitfenster (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, von INTEGER NOT NULL, bis INTEGER NOT NULL, tage TEXT NOT NULL DEFAULT \'12345\', aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS einteilung (aufgabe INTEGER NOT NULL REFERENCES aufgaben(id) ON DELETE CASCADE, wochentag INTEGER NOT NULL, fenster INTEGER NOT NULL DEFAULT 0, pos INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (aufgabe, wochentag))');
            if (!$hat('plan', 'fenster')) {
                $pdo->exec('CREATE TABLE plan_neu (login TEXT NOT NULL, wochentag INTEGER NOT NULL, fenster INTEGER NOT NULL DEFAULT 0, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, wochentag, fenster))');
                $pdo->exec('INSERT INTO plan_neu (login, wochentag, fenster, platz) SELECT login, wochentag, 0, platz FROM plan');
                $pdo->exec('DROP TABLE plan');
                $pdo->exec('ALTER TABLE plan_neu RENAME TO plan');
            }
            if (!$hat('wahl', 'fenster')) {
                $pdo->exec('CREATE TABLE wahl_neu (login TEXT NOT NULL, datum TEXT NOT NULL, fenster INTEGER NOT NULL DEFAULT 0, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, datum, fenster))');
                $pdo->exec('INSERT INTO wahl_neu (login, datum, fenster, platz) SELECT login, datum, 0, platz FROM wahl');
                $pdo->exec('DROP TABLE wahl');
                $pdo->exec('ALTER TABLE wahl_neu RENAME TO wahl');
            }
        }
        if ($v < 12) {
            // Bereich je PC (Wunsch des Nutzers 16.12.2026): PC = Arbeitsplatz der Basis mit Agent (Kennung 16 Hex), zugeordnet am PC selbst.
            $pdo->exec('CREATE TABLE IF NOT EXISTS pc_bereich (pc TEXT PRIMARY KEY, name TEXT NOT NULL, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, geaendert INTEGER NOT NULL)');
        }
        if ($v < 13) {
            // Aufgaben einer abwesenden Person für einen Tag übernehmen (Wunsch des Nutzers 21.12.2026, Uebernahme.php)
            $pdo->exec('CREATE TABLE IF NOT EXISTS uebernahme (datum TEXT NOT NULL, aufgabe INTEGER NOT NULL REFERENCES aufgaben(id) ON DELETE CASCADE, login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL, PRIMARY KEY (datum, aufgabe))');
        }
        if ($v < 14) {
            // Lieferant aus dem Verzeichnis der Basis (fester Eintrag „<id>|<Bereich>“, '' = von Hand gepflegt)
            if (!in_array('vz', array_column($pdo->query('PRAGMA table_info(lieferanten)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE lieferanten ADD COLUMN vz TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 15) {
            // Abläufe „bei Bedarf“ (Wunsch des Nutzers 23.12.2026): von Hand gestartete Durchgänge, auf Wunsch mit Patientennummer.
            // zuletzt = zuletzt vergebener Schlüssel (nie noch einmal vergeben, auch nicht nach dem Verwerfen); loesch_tage = Tage nach dem Abschluss, 0 = nie.
            $da = static fn(string $t): array => array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name');
            foreach (['mit_nummer' => 'INTEGER NOT NULL DEFAULT 0', 'loesch_tage' => 'INTEGER NOT NULL DEFAULT 30', 'zuletzt' => "TEXT NOT NULL DEFAULT ''"] as $sp => $typ)
                if (!in_array($sp, $da('ablaeufe'), true)) $pdo->exec("ALTER TABLE ablaeufe ADD COLUMN $sp $typ");
            foreach (['nummer', 'login', 'name'] as $sp) if (!in_array($sp, $da('ablauf_laeufe'), true)) $pdo->exec("ALTER TABLE ablauf_laeufe ADD COLUMN $sp TEXT NOT NULL DEFAULT ''");
        }
        // Tage ohne Sprechzeit (Praxistage): dort gibt es keine Aufgaben
        if ($v < 16) $pdo->exec('CREATE TABLE IF NOT EXISTS praxis_zu (datum TEXT PRIMARY KEY) WITHOUT ROWID');
        if ($v < 17) {
            // Aufträge und Nachrichten im Team (Auftraege.php): an '' = egal wer; Nachrichten haben ihre Empfänger in auftrag_leser (gelesen = Zeit, 0 = noch nicht)
            $pdo->exec("CREATE TABLE IF NOT EXISTS auftraege (id INTEGER PRIMARY KEY AUTOINCREMENT, art TEXT NOT NULL, text TEXT NOT NULL, an TEXT NOT NULL DEFAULT '', an_name TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL DEFAULT '',
                von TEXT NOT NULL, von_name TEXT NOT NULL, zeit INTEGER NOT NULL, erledigt INTEGER NOT NULL DEFAULT 0, erledigt_von TEXT NOT NULL DEFAULT '', erledigt_name TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX IF NOT EXISTS auftraege_offen ON auftraege (erledigt, von)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS auftrag_leser (auftrag INTEGER NOT NULL REFERENCES auftraege(id) ON DELETE CASCADE, login TEXT NOT NULL, name TEXT NOT NULL, gelesen INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (auftrag, login)) WITHOUT ROWID');
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
