<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** SQLite-Datenbank des Moduls (Ordner, Dokumente, Versionen, Lesebestätigungen, Verlauf, Kühlschränke, Fehlerbuch, Teambesprechung, Team-Ecke); Schema über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/qm';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 7;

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
        if ($v < 5) self::besprechung($pdo);
        if ($v < 6) { self::austausch($pdo); self::sicherheit($pdo); self::lernen($pdo); }
        if ($v < 7) self::teamecke($pdo);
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
     * Teambesprechung (Besprechung.php). serie = 0 ist ein einzelner Termin; plan = Tag nach der Regel, tag = nächster Praxistag (fest = von Hand gesetzt).
     * Nach dem Abschluss gilt nur noch inhalt (JSON, nie geändert), dazu Nachträge. Themen des Fehlerbuchs tragen nur dessen Nummer, nie Text oder Namen.
     */
    private static function besprechung(\PDO $pdo): void {
        $pdo->exec('CREATE TABLE besprechung_serien (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            art TEXT NOT NULL,
            nr TEXT NOT NULL DEFAULT \'\',
            beginn TEXT NOT NULL,
            uhr TEXT NOT NULL,
            leitung TEXT NOT NULL DEFAULT \'\',
            leitung_name TEXT NOT NULL DEFAULT \'\',
            protokoll TEXT NOT NULL DEFAULT \'\',
            protokoll_name TEXT NOT NULL DEFAULT \'\',
            aus INTEGER NOT NULL DEFAULT 0
        )');
        $pdo->exec('CREATE TABLE besprechungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            serie INTEGER NOT NULL DEFAULT 0,
            plan TEXT NOT NULL,
            tag TEXT NOT NULL,
            uhr TEXT NOT NULL,
            fest INTEGER NOT NULL DEFAULT 0,
            leitung TEXT NOT NULL DEFAULT \'\',
            leitung_name TEXT NOT NULL DEFAULT \'\',
            protokoll TEXT NOT NULL DEFAULT \'\',
            protokoll_name TEXT NOT NULL DEFAULT \'\',
            stand TEXT NOT NULL DEFAULT \'offen\',
            abgeschlossen_am INTEGER NOT NULL DEFAULT 0,
            abgeschlossen_von TEXT NOT NULL DEFAULT \'\',
            inhalt TEXT NOT NULL DEFAULT \'\',
            suchtext TEXT NOT NULL DEFAULT \'\'
        )');
        $pdo->exec('CREATE INDEX besprechungen_tag ON besprechungen (stand, tag, uhr)');
        $pdo->exec('CREATE UNIQUE INDEX besprechungen_plan ON besprechungen (serie, plan) WHERE serie > 0');
        // besprechung = 0: noch kein Termin; aus = Thema, von dem es weitergegeben wurde (vertagt)
        $pdo->exec('CREATE TABLE besprechung_themen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            besprechung INTEGER NOT NULL,
            pos INTEGER NOT NULL DEFAULT 0,
            titel TEXT NOT NULL DEFAULT \'\',
            unter TEXT NOT NULL DEFAULT \'\',
            text TEXT NOT NULL DEFAULT \'\',
            quelle TEXT NOT NULL DEFAULT \'\',
            bezug TEXT NOT NULL DEFAULT \'\',
            login TEXT NOT NULL DEFAULT \'\',
            name TEXT NOT NULL DEFAULT \'\',
            ergebnis TEXT NOT NULL DEFAULT \'\',
            vertagt INTEGER NOT NULL DEFAULT 0,
            weg INTEGER NOT NULL DEFAULT 0,
            aus INTEGER NOT NULL DEFAULT 0
        )');
        $pdo->exec('CREATE INDEX besprechung_themen_b ON besprechung_themen (besprechung, pos)');
        $pdo->exec('CREATE INDEX besprechung_themen_bezug ON besprechung_themen (quelle, bezug)');
        $pdo->exec('CREATE TABLE besprechung_aufgaben (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            besprechung INTEGER NOT NULL,
            thema INTEGER NOT NULL DEFAULT 0,
            text TEXT NOT NULL DEFAULT \'\',
            login TEXT NOT NULL DEFAULT \'\',
            name TEXT NOT NULL DEFAULT \'\',
            bis TEXT NOT NULL DEFAULT \'\',
            erledigt INTEGER NOT NULL DEFAULT 0,
            erledigt_name TEXT NOT NULL DEFAULT \'\',
            weiter INTEGER NOT NULL DEFAULT 0
        )');
        $pdo->exec('CREATE INDEX besprechung_aufgaben_wer ON besprechung_aufgaben (erledigt, login)');
        $pdo->exec('CREATE TABLE besprechung_anwesend (besprechung INTEGER NOT NULL, login TEXT NOT NULL, da INTEGER NOT NULL, PRIMARY KEY (besprechung, login)) WITHOUT ROWID');
        $pdo->exec('CREATE TABLE besprechung_lesen (
            besprechung INTEGER NOT NULL,
            login TEXT NOT NULL,
            name TEXT NOT NULL,
            am INTEGER NOT NULL,
            gelesen INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (besprechung, login)
        ) WITHOUT ROWID');
        $pdo->exec('CREATE INDEX besprechung_lesen_wer ON besprechung_lesen (login, gelesen)');
        $pdo->exec('CREATE TABLE besprechung_nachtrag (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            besprechung INTEGER NOT NULL,
            zeit INTEGER NOT NULL,
            login TEXT NOT NULL,
            name TEXT NOT NULL,
            text TEXT NOT NULL
        )');
    }

    /** Schwarzes Brett (Brett.php), Diskussionen (Diskussion.php), Wissen und Markierungen (Wissen.php) und ihre Anhänge (Dateien.php; Dateien unter dateien/<id>.<typ>). */
    private static function austausch(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE dateien (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            art TEXT NOT NULL,
            bezug INTEGER NOT NULL,
            name TEXT NOT NULL,
            typ TEXT NOT NULL,
            groesse INTEGER NOT NULL,
            sha256 TEXT NOT NULL,
            von TEXT NOT NULL DEFAULT '',
            am INTEGER NOT NULL
        )");
        $pdo->exec('CREATE INDEX dateien_bezug ON dateien (art, bezug)');
        // stand vorschlag|aktiv; bis = letzter Tag am Brett, danach nur noch nachlesbar
        $pdo->exec("CREATE TABLE brett (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            text TEXT NOT NULL DEFAULT '',
            link TEXT NOT NULL DEFAULT '',
            bis TEXT NOT NULL,
            lesen INTEGER NOT NULL DEFAULT 0,
            lesen_bis TEXT NOT NULL DEFAULT '',
            stand TEXT NOT NULL,
            login TEXT NOT NULL,
            name TEXT NOT NULL,
            angelegt INTEGER NOT NULL,
            ausgehaengt INTEGER NOT NULL DEFAULT 0,
            ausgehaengt_von TEXT NOT NULL DEFAULT ''
        )");
        $pdo->exec('CREATE INDEX brett_stand ON brett (stand, bis)');
        $pdo->exec('CREATE TABLE brett_gelesen (brett INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, am INTEGER NOT NULL, PRIMARY KEY (brett, login)) WITHOUT ROWID');
        $pdo->exec("CREATE TABLE diskussionen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            text TEXT NOT NULL DEFAULT '',
            login TEXT NOT NULL,
            name TEXT NOT NULL,
            angelegt INTEGER NOT NULL,
            letzte INTEGER NOT NULL,
            stand TEXT NOT NULL DEFAULT 'offen',
            ergebnis TEXT NOT NULL DEFAULT '',
            fertig_am INTEGER NOT NULL DEFAULT 0,
            fertig_name TEXT NOT NULL DEFAULT '',
            dokument INTEGER NOT NULL DEFAULT 0
        )");
        $pdo->exec('CREATE TABLE diskussion_beitraege (id INTEGER PRIMARY KEY AUTOINCREMENT, diskussion INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, am INTEGER NOT NULL, text TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX diskussion_beitraege_d ON diskussion_beitraege (diskussion, id)');
        // Anonym: umfrage_stimmen.wahl bleibt 0 und nur umfrage_wahl.stimmen zählt; mit Namen ist es umgekehrt.
        $pdo->exec('CREATE TABLE umfragen (id INTEGER PRIMARY KEY AUTOINCREMENT, diskussion INTEGER NOT NULL, frage TEXT NOT NULL, anonym INTEGER NOT NULL DEFAULT 0, beendet INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE INDEX umfragen_d ON umfragen (diskussion)');
        $pdo->exec('CREATE TABLE umfrage_wahl (id INTEGER PRIMARY KEY AUTOINCREMENT, umfrage INTEGER NOT NULL, text TEXT NOT NULL, stimmen INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE INDEX umfrage_wahl_u ON umfrage_wahl (umfrage)');
        $pdo->exec('CREATE TABLE umfrage_stimmen (umfrage INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, wahl INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (umfrage, login)) WITHOUT ROWID');
        $pdo->exec("CREATE TABLE wissen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            text TEXT NOT NULL,
            fuer_uns TEXT NOT NULL DEFAULT '',
            quelle TEXT NOT NULL,
            link TEXT NOT NULL DEFAULT '',
            pruefen TEXT NOT NULL DEFAULT '',
            name TEXT NOT NULL,
            angelegt INTEGER NOT NULL,
            geaendert INTEGER NOT NULL,
            geaendert_von TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE markierungen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, wann TEXT NOT NULL, weg TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '')");
    }

    /** Bereiche und Notfall am Dokument (Dokumente.php), Gefährdungsbeurteilung (Gefaehrdung.php). Deren Maßnahmen stehen in „massnahmen“ mit eintrag = −Nummer des Punkts. */
    private static function sicherheit(\PDO $pdo): void {
        $pdo->exec("ALTER TABLE dokumente ADD COLUMN bereiche TEXT NOT NULL DEFAULT ''");      // ,3,7, = Nummern der Bereiche der Basis
        $pdo->exec('ALTER TABLE dokumente ADD COLUMN notfall INTEGER NOT NULL DEFAULT 0');
        // person = 1: betrifft eine bestimmte Person; titel, gefaehrdung und getan sind dann verschlüsselt
        $pdo->exec("CREATE TABLE gefaehrdungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            person INTEGER NOT NULL DEFAULT 0,
            stand TEXT NOT NULL DEFAULT 'entwurf',
            pruefen TEXT NOT NULL DEFAULT '',
            frei_am INTEGER NOT NULL DEFAULT 0,
            frei_name TEXT NOT NULL DEFAULT '',
            geaendert INTEGER NOT NULL,
            geaendert_von TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE gefaehrdung_punkte (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            beurteilung INTEGER NOT NULL,
            gefaehrdung TEXT NOT NULL,
            risiko INTEGER NOT NULL,
            getan TEXT NOT NULL DEFAULT ''
        )");
        $pdo->exec('CREATE INDEX gefaehrdung_punkte_b ON gefaehrdung_punkte (beurteilung, id)');
    }

    /** Fortbildung und Lesepfade (Lektionen.php, Lesepfade.php), Wundauflagen (Wunde.php), Vorlagen für T2med (Vorlagen.php). */
    private static function lernen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE lektionen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            text TEXT NOT NULL DEFAULT '',
            dokument INTEGER NOT NULL DEFAULT 0,
            praxis INTEGER NOT NULL DEFAULT 0,
            monate INTEGER NOT NULL DEFAULT 0,
            stand TEXT NOT NULL DEFAULT 'entwurf',
            geaendert INTEGER NOT NULL,
            geaendert_von TEXT NOT NULL
        )");
        $pdo->exec('CREATE TABLE lektion_fragen (id INTEGER PRIMARY KEY AUTOINCREMENT, lektion INTEGER NOT NULL, frage TEXT NOT NULL, antworten TEXT NOT NULL)');      // antworten = JSON [{t, ok}]
        $pdo->exec('CREATE INDEX lektion_fragen_l ON lektion_fragen (lektion, id)');
        // Jeder Nachweis bleibt stehen (nie überschrieben), der letzte je Art gilt; art = theorie|praxis, von = wer die Praxis bestätigt hat
        $pdo->exec("CREATE TABLE lektion_nachweise (id INTEGER PRIMARY KEY AUTOINCREMENT, lektion INTEGER NOT NULL, titel TEXT NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, art TEXT NOT NULL, am INTEGER NOT NULL, von TEXT NOT NULL DEFAULT '')");
        $pdo->exec('CREATE INDEX lektion_nachweise_l ON lektion_nachweise (lektion, login, art, am)');
        $pdo->exec("CREATE TABLE pfade (id INTEGER PRIMARY KEY AUTOINCREMENT, titel TEXT NOT NULL, gruppe TEXT NOT NULL, hinweis TEXT NOT NULL DEFAULT '')");
        $pdo->exec('CREATE TABLE pfad_schritte (pfad INTEGER NOT NULL, art TEXT NOT NULL, bezug INTEGER NOT NULL, pos INTEGER NOT NULL, PRIMARY KEY (pfad, art, bezug)) WITHOUT ROWID');
        $pdo->exec("CREATE TABLE pfad_personen (pfad INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, von TEXT NOT NULL, am INTEGER NOT NULL, frist TEXT NOT NULL DEFAULT '', PRIMARY KEY (pfad, login)) WITHOUT ROWID");
        // grund, exsudat: gewählte Werte mit Komma; '' = passt immer
        $pdo->exec("CREATE TABLE wundauflagen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            grund TEXT NOT NULL DEFAULT '',
            exsudat TEXT NOT NULL DEFAULT '',
            wechsel TEXT NOT NULL DEFAULT '',
            produkt TEXT NOT NULL DEFAULT '',
            pzn TEXT NOT NULL DEFAULT '',
            lieferbar INTEGER NOT NULL DEFAULT 1,
            hinweis TEXT NOT NULL DEFAULT '',
            begruendung TEXT NOT NULL DEFAULT ''
        )");
        $pdo->exec("CREATE TABLE t2vorlagen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            bausteine TEXT NOT NULL,
            frei_am INTEGER NOT NULL DEFAULT 0,
            frei_name TEXT NOT NULL DEFAULT '',
            geaendert INTEGER NOT NULL,
            geaendert_von TEXT NOT NULL
        )");
    }

    /** Team-Ecke (Teamecke.php): Fragen mit Antworten, Danke-Karten, Ziehungen, Ziele, Steckbriefe und Fragenvorrat. */
    private static function teamecke(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE team_danke (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL, name TEXT NOT NULL, an_login TEXT NOT NULL DEFAULT '', an_name TEXT NOT NULL, text TEXT NOT NULL, angelegt INTEGER NOT NULL, gefreut INTEGER NOT NULL DEFAULT 0)");      // an_login = '': an eine Gruppe
        $pdo->exec('CREATE INDEX team_danke_an ON team_danke (an_login, angelegt)');
        // art woche|schaetz|quiz; loesung vor dem Auflösen nur, wenn sie aus dem Vorrat kommt (steht dann nirgends in der Seite)
        $pdo->exec("CREATE TABLE team_fragen (id INTEGER PRIMARY KEY AUTOINCREMENT, art TEXT NOT NULL, frage TEXT NOT NULL, gewinn TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL DEFAULT '', loesung TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL DEFAULT 'offen', gewinner TEXT NOT NULL DEFAULT '', login TEXT NOT NULL, name TEXT NOT NULL, angelegt INTEGER NOT NULL)");
        $pdo->exec('CREATE TABLE team_antworten (frage INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, text TEXT NOT NULL, am INTEGER NOT NULL, PRIMARY KEY (frage, login)) WITHOUT ROWID');
        $pdo->exec('CREATE TABLE team_held (monat TEXT PRIMARY KEY, name TEXT NOT NULL, am INTEGER NOT NULL) WITHOUT ROWID');
        $pdo->exec("CREATE TABLE team_ziele (id INTEGER PRIMARY KEY AUTOINCREMENT, titel TEXT NOT NULL, belohnung TEXT NOT NULL, art TEXT NOT NULL, angelegt INTEGER NOT NULL, geschafft INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec("CREATE TABLE team_steck (login TEXT PRIMARY KEY, name TEXT NOT NULL, als TEXT NOT NULL, freue TEXT NOT NULL DEFAULT '', weiss TEXT NOT NULL DEFAULT '', am INTEGER NOT NULL) WITHOUT ROWID");
        $pdo->exec("CREATE TABLE team_vorrat (id INTEGER PRIMARY KEY AUTOINCREMENT, art TEXT NOT NULL, frage TEXT NOT NULL, loesung TEXT NOT NULL DEFAULT '', woher TEXT NOT NULL DEFAULT '', monat INTEGER NOT NULL DEFAULT 0, verwendet INTEGER NOT NULL DEFAULT 0)");
        $st = $pdo->prepare('INSERT INTO team_vorrat (art, frage, loesung, woher, monat) VALUES (?, ?, ?, ?, ?)');
        foreach (Teamecke::GRUND as $g) $st->execute($g);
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
