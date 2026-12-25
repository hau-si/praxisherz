<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/** SQLite-Datenbank des Moduls (Mitarbeiter, Verträge, Tarife, Nachweise, Gespräche, Dokumente, Fristen, Verlauf, Arbeitszeiten, Urlaub und Stundenkonto); Schema über user_version. */
final class Speicher {
    public static string $data = '/var/lib/praxisherz/personal';
    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    public const VERSION = 27;

    public static function pdo(): \PDO {
        $datei = self::$data . '/personal.db';
        if (self::$pdo && self::$pfad === $datei) return self::$pdo;
        if (!is_dir(self::$data) && !mkdir(self::$data, 0700, true) && !is_dir(self::$data)) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($datei, 0600);
        // Nur bei einer neuen Datei wechselt das Journal; dabei wartet SQLite nicht auf andere, die sie im selben Augenblick anlegen.
        for ($bis = microtime(true) + 10; ; ) try { $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000'); break; } catch (\PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0, [5, 6, 15], true) || microtime(true) > $bis) throw $e; usleep(20000); }
        self::migrieren($pdo);
        self::$pdo = $pdo;
        self::$pfad = $datei;
        self::$einstellungen = [];
        return $pdo;
    }

    /** Für Tests: Verbindung schließen, damit ein anderer Datenordner gilt. */
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = ''; self::$einstellungen = []; }

    /** Aufgaben nach dem Speichern (Kennung → Aufruf); null = gerade läuft kein gesperrt(). @var array<string,callable>|null */
    private static ?array $danach = null;

    /**
     * Prüfen und Schreiben als ein Schritt: Die Datenbank ist für andere Schreibende gesperrt, bis $f fertig ist; eine zweite Anfrage wartet und
     * sieht dann den neuen Stand. Läuft schon eine Transaktion, gehört $f dazu. Nichts darin darf selbst eine Transaktion beginnen.
     */
    public static function gesperrt(callable $f): mixed {
        $p = self::pdo();
        if ($p->inTransaction()) return $f();
        $p->beginTransaction();
        self::$danach = [];
        try {
            // Gleich als Erstes schreiben (ändert nichts): Damit hält diese Anfrage die Schreibsperre, bevor sie liest; eine zweite wartet (busy_timeout).
            $p->exec('UPDATE einstellungen SET wert = wert WHERE 0');
            $r = $f();
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            self::$danach = null;
            throw $e;
        }
        $danach = self::$danach ?? [];
        self::$danach = null;
        foreach ($danach as $g) $g();
        return $r;
    }

    /** Läuft gerade gesperrt()? Dann $f erst nach dem Speichern ausführen (je Kennung einmal) und true melden; sonst false. */
    public static function nachher(string $kennung, callable $f): bool {
        if (self::$danach === null) return false;
        self::$danach[$kennung] = $f;
        return true;
    }

    /** In diesem Aufruf schon gelesene Einstellungen (false = nicht gesetzt). @var array<string,string|false> */
    private static array $einstellungen = [];

    /** Wert einer Einstellung; je Aufruf nur einmal gelesen. In einer Transaktion immer frisch – dort zählt der Stand nach dem Warten auf die Schreibsperre. */
    public static function einstellung(string $name, string $vorgabe = ''): string {
        $p = self::pdo();
        $w = $p->inTransaction() ? null : (self::$einstellungen[$name] ?? null);
        if ($w === null) {
            $st = $p->prepare('SELECT wert FROM einstellungen WHERE name = ?');
            $st->execute([$name]);
            $w = $st->fetchColumn();
            if ($w !== false) $w = (string)$w;
            if (!$p->inTransaction()) self::$einstellungen[$name] = $w;
        }
        return $w === false ? $vorgabe : $w;
    }

    public static function einstellen(string $name, string $wert): void {
        unset(self::$einstellungen[$name]);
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
            // login: Konto der Basis (leer = ohne Konto); art: mfa | azubi | arzt | sonst; berufsjahre_ab: Beginn des 1. Berufsjahrs (Tarifstufe).
            $pdo->exec('CREATE TABLE mitarbeiter (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                login TEXT NOT NULL DEFAULT \'\',
                vorname TEXT NOT NULL,
                nachname TEXT NOT NULL,
                art TEXT NOT NULL DEFAULT \'mfa\',
                beruf TEXT NOT NULL DEFAULT \'\',
                personalnr TEXT NOT NULL DEFAULT \'\',
                geburt TEXT NOT NULL DEFAULT \'\',
                eintritt TEXT NOT NULL DEFAULT \'\',
                austritt TEXT NOT NULL DEFAULT \'\',
                probezeit_bis TEXT NOT NULL DEFAULT \'\',
                befristet_bis TEXT NOT NULL DEFAULT \'\',
                berufsjahre_ab TEXT NOT NULL DEFAULT \'\',
                strasse TEXT NOT NULL DEFAULT \'\',
                ort TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL DEFAULT \'\',
                notfall TEXT NOT NULL DEFAULT \'\',
                notiz TEXT NOT NULL DEFAULT \'\',
                erstellt INTEGER NOT NULL
            )');
            $pdo->exec('CREATE UNIQUE INDEX mitarbeiter_login ON mitarbeiter (login) WHERE login <> \'\'');
            // Vertragsstände mit „gültig ab“ (Stunden erhöhen oder senken, Gruppe wechseln): der jüngste Stand bis zum Stichtag gilt.
            // modus: tarif (Gehalt aus der Tariftabelle) | azubi (Ausbildungsvergütung nach Tarif) | frei (eigenes Monatsgehalt bei den eingetragenen Stunden)
            // sonder: tarif (Sonderzahlung nach Tarif) | keine | betrag (sonder_cent im Jahr)
            $pdo->exec('CREATE TABLE vertraege (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE,
                ab TEXT NOT NULL,
                stunden REAL NOT NULL,
                tage INTEGER NOT NULL DEFAULT 5,
                urlaub INTEGER NOT NULL DEFAULT 0,
                modus TEXT NOT NULL DEFAULT \'tarif\',
                gruppe INTEGER NOT NULL DEFAULT 1,
                gehalt_cent INTEGER NOT NULL DEFAULT 0,
                zulage_cent INTEGER NOT NULL DEFAULT 0,
                sonder TEXT NOT NULL DEFAULT \'tarif\',
                sonder_cent INTEGER NOT NULL DEFAULT 0,
                minijob INTEGER NOT NULL DEFAULT 0,
                notiz TEXT NOT NULL DEFAULT \'\',
                login TEXT NOT NULL DEFAULT \'\',
                name TEXT NOT NULL DEFAULT \'\',
                zeit INTEGER NOT NULL DEFAULT 0,
                UNIQUE (mitarbeiter, ab)
            )');
            // Fassungen des Tarifs mit „gültig ab“; daten = JSON (Tarif::pruefen). Frühere Fassungen bleiben für Rückblicke erhalten.
            $pdo->exec('CREATE TABLE tarife (id INTEGER PRIMARY KEY AUTOINCREMENT, ab TEXT NOT NULL UNIQUE, daten TEXT NOT NULL, zeit INTEGER NOT NULL)');
            // bereich: fortbildung | unterweisung | nachweis; monate: Auffrischung alle n Monate (0 = einmalig); alle: für jede Person Pflicht
            $pdo->exec('CREATE TABLE arten (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, bereich TEXT NOT NULL DEFAULT \'fortbildung\', monate INTEGER NOT NULL DEFAULT 0,
                alle INTEGER NOT NULL DEFAULT 0, hinweis TEXT NOT NULL DEFAULT \'\', aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE nachweise (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE,
                art INTEGER NOT NULL REFERENCES arten(id),
                datum TEXT NOT NULL,
                bis TEXT NOT NULL DEFAULT \'\',
                stunden REAL NOT NULL DEFAULT 0,
                anbieter TEXT NOT NULL DEFAULT \'\',
                kosten_cent INTEGER NOT NULL DEFAULT 0,
                notiz TEXT NOT NULL DEFAULT \'\',
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                zeit INTEGER NOT NULL
            )');
            // inhalt und ziele sind mit dem Modulschlüssel verschlüsselt (Gespraeche).
            $pdo->exec('CREATE TABLE gespraeche (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE,
                datum TEXT NOT NULL,
                art TEXT NOT NULL,
                mit TEXT NOT NULL DEFAULT \'\',
                inhalt TEXT NOT NULL DEFAULT \'\',
                ziele TEXT NOT NULL DEFAULT \'\',
                naechstes TEXT NOT NULL DEFAULT \'\',
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                zeit INTEGER NOT NULL
            )');
            $pdo->exec('CREATE TABLE dokumente (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, kategorie TEXT NOT NULL,
                titel TEXT NOT NULL, datei TEXT NOT NULL, groesse INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE fristen (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, titel TEXT NOT NULL, datum TEXT NOT NULL,
                erledigt INTEGER NOT NULL DEFAULT 0, erledigt_name TEXT NOT NULL DEFAULT \'\', login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)');
            // Wer hat wann was an einer Akte geändert (ohne Inhalte wie Gehalt oder Gesprächstext).
            $pdo->exec('CREATE TABLE verlauf (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL, zeit INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, text TEXT NOT NULL)');
            $pdo->exec('CREATE INDEX verlauf_ma ON verlauf (mitarbeiter, zeit)');
            // Schon per E-Mail gemeldete Fristen (Schlüssel = Art, Person, Datum), damit jede nur einmal gemeldet wird.
            $pdo->exec('CREATE TABLE gemeldet (schluessel TEXT PRIMARY KEY, zeit INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE einstellungen (name TEXT PRIMARY KEY, wert TEXT NOT NULL)');
            $st = $pdo->prepare('INSERT INTO arten (name, bereich, monate, alle, hinweis) VALUES (?, ?, ?, ?, ?)');
            foreach (Nachweise::GRUNDAUSSTATTUNG as [$name, $bereich, $monate, $alle, $hinweis]) $st->execute([$name, $bereich, $monate, $alle, $hinweis]);
            $st = $pdo->prepare('INSERT INTO tarife (ab, daten, zeit) VALUES (?, ?, ?)');
            foreach (Tarif::FASSUNGEN as $ab => $daten) $st->execute([$ab, json_encode($daten, JSON_UNESCAPED_UNICODE), time()]);
        }
        if ($v < 2) {
            // Zeiterfassung. zeit: nimmt an der Zeiterfassung teil; chip: SHA-256 der Chip-Nummer (die Nummer selbst wird nicht gespeichert).
            $pdo->exec('ALTER TABLE mitarbeiter ADD COLUMN zeit INTEGER NOT NULL DEFAULT 1');
            $pdo->exec('ALTER TABLE mitarbeiter ADD COLUMN chip TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('CREATE UNIQUE INDEX mitarbeiter_chip ON mitarbeiter (chip) WHERE chip <> \'\'');
            // Ein Eintrag = eine Anwesenheit (Kommen bis Gehen), Zeiten als Unix-Zeit auf volle Minuten. kommt/geht gelten (mit Umkleidezeit, nach Korrekturen),
            // kommt_roh/geht_roh sind der Augenblick des Stempelns und werden nie geändert (0 = nachgetragen). geht = 0: noch anwesend.
            // quelle: klick | anmeldung | chip | nachtrag; pause_frei: Pflichtpause an diesem Tag nicht ergänzen (nur Praxisleitung, mit Grund).
            $pdo->exec('CREATE TABLE zeiten (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE,
                tag TEXT NOT NULL,
                kommt INTEGER NOT NULL,
                geht INTEGER NOT NULL DEFAULT 0,
                kommt_roh INTEGER NOT NULL DEFAULT 0,
                geht_roh INTEGER NOT NULL DEFAULT 0,
                um_kommt INTEGER NOT NULL DEFAULT 0,
                um_geht INTEGER NOT NULL DEFAULT 0,
                quelle TEXT NOT NULL DEFAULT \'klick\',
                quelle_geht TEXT NOT NULL DEFAULT \'\',
                pause_frei INTEGER NOT NULL DEFAULT 0,
                geaendert INTEGER NOT NULL DEFAULT 0,
                geloescht INTEGER NOT NULL DEFAULT 0,
                erstellt INTEGER NOT NULL
            )');
            $pdo->exec('CREATE INDEX zeiten_ma ON zeiten (mitarbeiter, tag)');
            $pdo->exec('CREATE TABLE pausen (id INTEGER PRIMARY KEY AUTOINCREMENT, zeit INTEGER NOT NULL REFERENCES zeiten(id) ON DELETE CASCADE, von INTEGER NOT NULL, bis INTEGER NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE INDEX pausen_zeit ON pausen (zeit)');
            // Jede Korrektur, jeder Nachtrag und jedes Löschen: wer, wann, warum, Fassung vorher und nachher. Wird nie geändert.
            $pdo->exec('CREATE TABLE zeit_aenderungen (id INTEGER PRIMARY KEY AUTOINCREMENT, eintrag INTEGER NOT NULL, mitarbeiter INTEGER NOT NULL, tag TEXT NOT NULL, wann INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL,
                art TEXT NOT NULL, grund TEXT NOT NULL, vorher TEXT NOT NULL DEFAULT \'\', nachher TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE INDEX zeit_aenderungen_ma ON zeit_aenderungen (mitarbeiter, tag)');
        }
        if ($v < 3) {
            // Urlaub und Abwesenheiten. art: urlaub | ausgleich | fortbildung | schule | krank (nie mit Grund); halb: '' | vm | nm (nur ein einzelner Tag);
            // status: beantragt | genehmigt | abgelehnt | zurueck; e_*: wer entschieden hat; gesehen = 0: die Person hat die Entscheidung noch nicht gesehen.
            $pdo->exec('CREATE TABLE abwesenheiten (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE,
                art TEXT NOT NULL,
                von TEXT NOT NULL,
                bis TEXT NOT NULL,
                halb TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL DEFAULT \'beantragt\',
                notiz TEXT NOT NULL DEFAULT \'\',
                antwort TEXT NOT NULL DEFAULT \'\',
                login TEXT NOT NULL,
                name TEXT NOT NULL,
                zeit INTEGER NOT NULL,
                e_login TEXT NOT NULL DEFAULT \'\',
                e_name TEXT NOT NULL DEFAULT \'\',
                e_zeit INTEGER NOT NULL DEFAULT 0,
                gesehen INTEGER NOT NULL DEFAULT 1
            )');
            $pdo->exec('CREATE INDEX abwesenheiten_ma ON abwesenheiten (mitarbeiter, von)');
            // Urlaubskonto je Jahr: uebertrag NULL = Rest automatisch aus dem Vorjahr; zusatz = Korrektur in Tagen.
            $pdo->exec('CREATE TABLE urlaub_jahr (mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, jahr INTEGER NOT NULL, uebertrag REAL, zusatz REAL NOT NULL DEFAULT 0,
                notiz TEXT NOT NULL DEFAULT \'\', PRIMARY KEY (mitarbeiter, jahr))');
            // Feiertage und ganztägige Schließungen aus Praxis → Öffnungszeiten (art: feiertag | zu); vergangene Tage bleiben stehen.
            $pdo->exec('CREATE TABLE praxistage (datum TEXT NOT NULL, art TEXT NOT NULL, name TEXT NOT NULL DEFAULT \'\', PRIMARY KEY (datum, art))');
            // Stundenkonto: Startwert, Auszahlung, Korrektur (Minuten, mit Grund).
            $pdo->exec('CREATE TABLE konto_buchungen (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, datum TEXT NOT NULL, minuten INTEGER NOT NULL,
                grund TEXT NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)');
            $pdo->exec('CREATE INDEX konto_buchungen_ma ON konto_buchungen (mitarbeiter, datum)');
            // Arbeitstage des Vertragsstands als „1,2,4“ (1 = Montag); leer = die ersten „tage“ Tage ab Montag.
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN wochentage TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 4) {
            // Dienstplan. Uhrzeiten als Minuten seit Mitternacht; platz = Kennung des Arbeitsplatzes im Modul Aufgaben (0 = keiner).
            $pdo->exec('CREATE TABLE schichten (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, von INTEGER NOT NULL, bis INTEGER NOT NULL, pause INTEGER NOT NULL DEFAULT 0, aktiv INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('CREATE TABLE dienste (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, datum TEXT NOT NULL, von INTEGER NOT NULL, bis INTEGER NOT NULL,
                pause INTEGER NOT NULL DEFAULT 0, platz INTEGER NOT NULL DEFAULT 0, schicht INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE INDEX dienste_tag ON dienste (datum, mitarbeiter)');
            // Veröffentlichte Wochen (Montag); ohne Zeile ist die Woche ein Entwurf, den nur die Praxisleitung sieht.
            $pdo->exec('CREATE TABLE dienst_wochen (montag TEXT PRIMARY KEY, zeit INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL)');
            // Noch nicht angesehene neue (neu) oder geänderte (anders) Wochen je Person.
            $pdo->exec('CREATE TABLE dienst_neu (mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, montag TEXT NOT NULL, art TEXT NOT NULL, PRIMARY KEY (mitarbeiter, montag))');
            // Musterwochen (mehrere, mit Namen – z. B. „Normal“, „Unterbesetzt“): Dienste je Person und Wochentag.
            $pdo->exec('CREATE TABLE dienst_vorlagen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
            $pdo->exec('CREATE TABLE dienst_vorlage (id INTEGER PRIMARY KEY AUTOINCREMENT, vorlage INTEGER NOT NULL REFERENCES dienst_vorlagen(id) ON DELETE CASCADE, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, wochentag INTEGER NOT NULL, von INTEGER NOT NULL, bis INTEGER NOT NULL,
                pause INTEGER NOT NULL DEFAULT 0, platz INTEGER NOT NULL DEFAULT 0, schicht INTEGER NOT NULL DEFAULT 0)');
            // Tausch: status offen | angenommen | bestaetigt | abgelehnt | zurueck; gesehen/gesehen_von: wer die Entscheidung schon gesehen hat.
            // Korrekturen eigener Zeiten: erst ein Antrag, gültig wird er mit der Freigabe (Recht „zeiten“).
            $pdo->exec('CREATE TABLE zeit_antraege (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, eintrag INTEGER NOT NULL DEFAULT 0,
                art TEXT NOT NULL, tag TEXT NOT NULL, daten TEXT NOT NULL, vorher TEXT NOT NULL DEFAULT \'\', nachher TEXT NOT NULL DEFAULT \'\', grund TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'offen\',
                erstellt INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, entschieden INTEGER NOT NULL DEFAULT 0, von_name TEXT NOT NULL DEFAULT \'\', bemerkung TEXT NOT NULL DEFAULT \'\', gesehen INTEGER NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE INDEX zeit_antraege_ma ON zeit_antraege (mitarbeiter, status)');
            $pdo->exec('CREATE TABLE tausch (id INTEGER PRIMARY KEY AUTOINCREMENT, dienst INTEGER NOT NULL REFERENCES dienste(id) ON DELETE CASCADE, von INTEGER NOT NULL, von_name TEXT NOT NULL, an INTEGER NOT NULL DEFAULT 0,
                an_name TEXT NOT NULL DEFAULT \'\', notiz TEXT NOT NULL DEFAULT \'\', status TEXT NOT NULL DEFAULT \'offen\', zeit INTEGER NOT NULL, e_name TEXT NOT NULL DEFAULT \'\', e_zeit INTEGER NOT NULL DEFAULT 0,
                gesehen INTEGER NOT NULL DEFAULT 1, gesehen_von INTEGER NOT NULL DEFAULT 0)');
            // Feste Stunden je Wochentag im Vertragsstand als „1:480,2:360“ (Minuten); leer = Wochenstunden gleichmäßig auf die Arbeitstage.
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN tagstunden TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 5) {
            // Urlaub im Vertragsstand: urlaub_voll = 1 heißt, die Urlaubstage gelten für die 5-Tage-Woche und werden auf die Arbeitstage umgerechnet
            // (0 = wie eingetragen, so standen alle Stände bisher); urlaub_sb = Zusatzurlaub bei Schwerbehinderung in Tagen der 5-Tage-Woche.
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN urlaub_voll INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN urlaub_sb INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 6) {
            // Praxisurlaub aus Praxis → Öffnungszeiten: praxis = Kennung des Eintrags dort ('' = von Hand eingetragen oder beantragt).
            $pdo->exec('ALTER TABLE abwesenheiten ADD COLUMN praxis TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 7) {
            // Abschnitte des Berufswegs für den Beginn der Berufsjahre: anteil = 100 (zählt ganz), 50 (zur Hälfte) oder 0 (zählt nicht); bis leer = läuft noch.
            $pdo->exec('CREATE TABLE werdegang (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL, art TEXT NOT NULL, von TEXT NOT NULL, bis TEXT NOT NULL DEFAULT \'\', '
                . 'anteil INTEGER NOT NULL DEFAULT 100, notiz TEXT NOT NULL DEFAULT \'\')');
            $pdo->exec('CREATE INDEX werdegang_ma ON werdegang (mitarbeiter, von)');
        }
        if ($v < 8) {
            // Schichten für alle (mitarbeiter = 0) oder nur für eine Person; Muster über mehrere Wochen: wochen = Länge des Wechsels,
            // beginn = Montag, an dem zuletzt Woche 1 begann (leer = noch nie angewendet), woche = Woche des Wechsels je Zeile.
            $pdo->exec('ALTER TABLE schichten ADD COLUMN mitarbeiter INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE dienst_vorlagen ADD COLUMN wochen INTEGER NOT NULL DEFAULT 1');
            $pdo->exec('ALTER TABLE dienst_vorlagen ADD COLUMN beginn TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE dienst_vorlage ADD COLUMN woche INTEGER NOT NULL DEFAULT 1');
        }
        if ($v < 9) {
            // Pausen mit Uhrzeit („720-780,900-915“, Minuten seit Mitternacht; pause bleibt die Summe) und Arbeitsplatz je Block zwischen den Pausen
            // („3,5“; leer = überall der Platz aus „platz“). Schichten bekommen dazu einen eigenen Arbeitsplatz.
            foreach (['schichten', 'dienste', 'dienst_vorlage'] as $t) {
                $pdo->exec('ALTER TABLE ' . $t . ' ADD COLUMN pausen TEXT NOT NULL DEFAULT \'\'');
                $pdo->exec('ALTER TABLE ' . $t . ' ADD COLUMN plaetze TEXT NOT NULL DEFAULT \'\'');
            }
            $pdo->exec('ALTER TABLE schichten ADD COLUMN platz INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 10) {
            // Urlaub im Vertragsstand einzeln: urlaub_alter = Zuschlag wegen Alter in Tagen (-1 = automatisch nach der Einstellung, so rechneten alle Stände bisher),
            // urlaub_extra = weitere Urlaubstage mit eigener Bezeichnung (z. B. Betriebszugehörigkeit).
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN urlaub_alter INTEGER NOT NULL DEFAULT -1');
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN urlaub_extra INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN urlaub_extra_text TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 11) {
            // Tariftabellen je Bereich (mfa | aerzte) mit „gültig ab“ und freiwillig „gültig bis“ (Wunsch des Nutzers 05.12.2026); je Bereich und Datum eine Fassung.
            // vertraege.tarif = Bereich der Tabelle, nach der ein Stand mit modus „tarif“ gerechnet wird.
            $pdo->exec('CREATE TABLE tarife_neu (id INTEGER PRIMARY KEY AUTOINCREMENT, bereich TEXT NOT NULL DEFAULT \'mfa\', ab TEXT NOT NULL, bis TEXT NOT NULL DEFAULT \'\', daten TEXT NOT NULL, zeit INTEGER NOT NULL, UNIQUE (bereich, ab))');
            $pdo->exec('INSERT INTO tarife_neu (id, bereich, ab, bis, daten, zeit) SELECT id, \'mfa\', ab, \'\', daten, zeit FROM tarife');
            $pdo->exec('DROP TABLE tarife');
            $pdo->exec('ALTER TABLE tarife_neu RENAME TO tarife');
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN tarif TEXT NOT NULL DEFAULT \'mfa\'');
        }
        if ($v < 12) {
            // Heiligabend und Silvester je Vertragsstand: '' = Vorgabe (nach Tarif, sonst Einstellung der Praxis) | ganz | halb | frei (Wunsch des Nutzers 05.12.2026).
            // Neu ist außerdem modus „ohne“ (kein Gehalt, z. B. Gesellschafterin/Gesellschafter) – dafür braucht es keine Spalte.
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN h2412 TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN h3112 TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 13) {
            // Hinweis „Resturlaub verfällt“: dauerhafter Nachweis, dass die Person ihn erhalten hat (je Person und Jahr einmal).
            // art: selbst (am Bildschirm bestätigt) | leitung (von der Praxisleitung vermerkt, z. B. auf Papier übergeben); text = Wortlaut des Hinweises.
            $pdo->exec('CREATE TABLE urlaub_kenntnis (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, jahr INTEGER NOT NULL, '
                . 'tage REAL NOT NULL, verfall TEXT NOT NULL, text TEXT NOT NULL, art TEXT NOT NULL DEFAULT \'selbst\', zeit INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, UNIQUE (mitarbeiter, jahr))');
        }
        if ($v < 14) {
            // Zeitmodelle = Wertungsrahmen der Arbeitszeit (Wunsch des Nutzers 10.12.2026, Entwurf C): Arbeitszeit zählt frühestens ab / höchstens bis (Minuten seit Mitternacht, −1 = ohne Grenze).
            // mitarbeiter.zeitmodell: 0 = Vorgabe der Praxis (Einstellung zeit_modell), −1 = ohne Rahmen. zeit_freigaben: von der Leitung als Überstunden freigegebene Minuten außerhalb des Rahmens je Tag.
            $pdo->exec('CREATE TABLE zeitmodelle (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, ab INTEGER NOT NULL DEFAULT -1, bis INTEGER NOT NULL DEFAULT -1, zeit INTEGER NOT NULL)');
            $pdo->exec('ALTER TABLE mitarbeiter ADD COLUMN zeitmodell INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE TABLE zeit_freigaben (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, tag TEXT NOT NULL, '
                . 'minuten INTEGER NOT NULL, zeit INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, UNIQUE (mitarbeiter, tag))');
        }
        if ($v < 15) {
            // Zeiterfassung rechtssicherer (Wunsch des Nutzers 11.12.2026):
            // zeit_freigaben.art: frei = als Überstunden gewertet | nicht = ausdrücklich nicht gewertet (mit Grund); minuten = entschiedene Zeit außerhalb des Rahmens.
            $pdo->exec('ALTER TABLE zeit_freigaben ADD COLUMN art TEXT NOT NULL DEFAULT \'frei\'');
            $pdo->exec('ALTER TABLE zeit_freigaben ADD COLUMN grund TEXT NOT NULL DEFAULT \'\'');
            // Monatsabschluss: bestaetigt = die Person hat ihre Zeiten bestätigt; zu = von der Leitung abgeschlossen (danach keine Änderung mehr); ist/soll = Minuten beim Abschluss.
            $pdo->exec('CREATE TABLE zeit_monate (mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, monat TEXT NOT NULL, bestaetigt INTEGER NOT NULL DEFAULT 0, bestaetigt_name TEXT NOT NULL DEFAULT \'\', '
                . 'zu INTEGER NOT NULL DEFAULT 0, zu_login TEXT NOT NULL DEFAULT \'\', zu_name TEXT NOT NULL DEFAULT \'\', ist INTEGER NOT NULL DEFAULT 0, soll INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (mitarbeiter, monat))');
            // Stundenkonto: Art der Buchung (start | auszahlung | verfall | korrektur), damit das Lohnbüro ausgezahlte Stunden sieht.
            $pdo->exec('ALTER TABLE konto_buchungen ADD COLUMN art TEXT NOT NULL DEFAULT \'korrektur\'');
            // Krankheit: Vermerk zur Arbeitsunfähigkeitsbescheinigung ('' = offen | eau = elektronisch abgerufen | papier = liegt vor | ohne = nicht nötig); nie ein Grund.
            $pdo->exec('ALTER TABLE abwesenheiten ADD COLUMN au TEXT NOT NULL DEFAULT \'\'');
            // Stundenlohn statt Monatsgehalt (modus „stunde“): Cent je Stunde.
            $pdo->exec('ALTER TABLE vertraege ADD COLUMN lohn_cent INTEGER NOT NULL DEFAULT 0');
            // Schutzzeit (Schwangerschaft, Stillzeit): In diesem Zeitraum prüft die Zeiterfassung die Grenzen des Mutterschutzgesetzes. Kein Grund, nur der Zeitraum.
            $pdo->exec('ALTER TABLE mitarbeiter ADD COLUMN schutz_von TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE mitarbeiter ADD COLUMN schutz_bis TEXT NOT NULL DEFAULT \'\'');
        }
        if ($v < 16) {
            // Urlaubssperren (Wunsch des Nutzers 12.12.2026): In diesem Zeitraum lässt sich kein Urlaub und kein Freizeitausgleich beantragen. fuer: '' = alle, sonst eine Art der Akte (mfa, azubi …).
            $pdo->exec('CREATE TABLE urlaubssperren (id INTEGER PRIMARY KEY AUTOINCREMENT, von TEXT NOT NULL, bis TEXT NOT NULL, grund TEXT NOT NULL DEFAULT \'\', fuer TEXT NOT NULL DEFAULT \'\', zeit INTEGER NOT NULL, name TEXT NOT NULL DEFAULT \'\')');
        }
        if ($v < 17) {
            // Dokument gehört zu einem Fortbildungseintrag (Zertifikat, Rechnung): nachweise.id, 0 = ohne Bezug (Wunsch des Nutzers 12.12.2026).
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN nachweis INTEGER NOT NULL DEFAULT 0');
        }
        if ($v < 18) {
            // Auftrag des Nutzers 12.12.2026 (Fortbildung melden, Gesprächsprotokolle, Checklisten für Einarbeitung und Austritt, Arbeitszeugnis):
            // Eigene Fristen aus einer Checkliste: gruppe = einarbeitung | austritt ('' = von Hand); selbst = die Person darf den Punkt selbst abhaken.
            $pdo->exec('ALTER TABLE fristen ADD COLUMN gruppe TEXT NOT NULL DEFAULT \'\'');
            $pdo->exec('ALTER TABLE fristen ADD COLUMN selbst INTEGER NOT NULL DEFAULT 0');
            // Dokument gehört zu einem Gespräch (Protokoll; nur mit dem Recht „gespraeche“ sichtbar) oder zu einer noch nicht bestätigten Fortbildungsmeldung.
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN gespraech INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('ALTER TABLE dokumente ADD COLUMN meldung INTEGER NOT NULL DEFAULT 0');
            // Punkte der Checklisten (Einstellungen): tage = Abstand zum Eintritt bzw. Austritt in Tagen (negativ = davor).
            $pdo->exec('CREATE TABLE checkpunkte (id INTEGER PRIMARY KEY AUTOINCREMENT, liste TEXT NOT NULL, titel TEXT NOT NULL, tage INTEGER NOT NULL DEFAULT 0, selbst INTEGER NOT NULL DEFAULT 0, reihenfolge INTEGER NOT NULL DEFAULT 0)');
            $st = $pdo->prepare('INSERT INTO checkpunkte (liste, titel, tage, selbst, reihenfolge) VALUES (?, ?, ?, ?, ?)');
            foreach (Checklisten::GRUND as $liste => $punkte) foreach ($punkte as $i => [$titel, $tage, $selbst]) $st->execute([$liste, $titel, $tage, $selbst, $i + 1]);
            // Von der Person selbst gemeldete Fortbildung; gilt erst nach Bestätigung durch das Recht „fortbildungen“. status: offen | abgelehnt (bestätigte werden zum Eintrag und gelöscht).
            $pdo->exec('CREATE TABLE nachweis_meldungen (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL REFERENCES mitarbeiter(id) ON DELETE CASCADE, art INTEGER NOT NULL, datum TEXT NOT NULL, stunden REAL NOT NULL DEFAULT 0, '
                . 'anbieter TEXT NOT NULL DEFAULT \'\', notiz TEXT NOT NULL DEFAULT \'\', zeit INTEGER NOT NULL, status TEXT NOT NULL DEFAULT \'offen\', antwort TEXT NOT NULL DEFAULT \'\', entschieden INTEGER NOT NULL DEFAULT 0, entschieden_name TEXT NOT NULL DEFAULT \'\')');
            // Entwurf des Arbeitszeugnisses je Person (Angaben als verschlüsseltes JSON, Zweck „zeugnis“).
            $pdo->exec('CREATE TABLE zeugnisse (mitarbeiter INTEGER PRIMARY KEY REFERENCES mitarbeiter(id) ON DELETE CASCADE, daten TEXT NOT NULL, zeit INTEGER NOT NULL, name TEXT NOT NULL DEFAULT \'\')');
        }
        if ($v < 19) {
            // Arbeitsplatz je Block in der früheren Form „1,2“ (ein Platz je Block zwischen den Pausen) auf Wechsel zu einer Uhrzeit umstellen
            // (Personal beta.49, Auftrag des Nutzers 12.12.2026): ab dem Ende jeder Pause, nach der der Platz anders ist.
            foreach (['dienste', 'schichten', 'dienst_vorlage'] as $t) {
                $st = $pdo->prepare('UPDATE ' . $t . ' SET platz = ?, plaetze = ? WHERE rowid = ?');
                foreach ($pdo->query('SELECT rowid AS r, von, bis, platz, pausen, plaetze FROM ' . $t . " WHERE plaetze <> '' AND plaetze NOT LIKE '%:%'")->fetchAll() as $z) {
                    $st->execute([...self::plaetzeAusBloecken($z), (int)$z['r']]);
                }
            }
        }
        if ($v < 20) {
            // Rohbuchungen als eigenes, nur wachsendes Protokoll (auch Pausen), Prüfsummenkette für Rohbuchungen und Änderungsprotokoll,
            // Namen gelöschter Akten für das Protokoll (Personal beta.51, Auftrag des Nutzers 13.12.2026).
            $neu = !$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'zeit_roh'")->fetchColumn();
            $pdo->exec("CREATE TABLE IF NOT EXISTS zeit_roh (id INTEGER PRIMARY KEY AUTOINCREMENT, mitarbeiter INTEGER NOT NULL, eintrag INTEGER NOT NULL DEFAULT 0, art TEXT NOT NULL, zeit INTEGER NOT NULL,
                quelle TEXT NOT NULL DEFAULT '', herkunft TEXT NOT NULL DEFAULT 'stempel', wann INTEGER NOT NULL, kette TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX IF NOT EXISTS zeit_roh_ma ON zeit_roh (mitarbeiter, zeit)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS zeit_personen (id INTEGER PRIMARY KEY, name TEXT NOT NULL, nummer TEXT NOT NULL DEFAULT '', geloescht INTEGER NOT NULL)");
            if (!in_array('kette', array_column($pdo->query('PRAGMA table_info(zeit_aenderungen)')->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE zeit_aenderungen ADD COLUMN kette TEXT NOT NULL DEFAULT ''");
            // Vorhandene Stempelzeiten übernehmen (Kommen/Gehen sind die unveränderten Rohwerte; Pausen können korrigiert sein: herkunft „uebernahme“).
            $alt = [];
            foreach ($pdo->query('SELECT id, mitarbeiter, kommt_roh, geht_roh, quelle, quelle_geht FROM zeiten')->fetchAll() as $z) {
                if ((int)$z['kommt_roh'] > 0) $alt[] = [(int)$z['kommt_roh'], (int)$z['mitarbeiter'], (int)$z['id'], 'kommt', (string)$z['quelle']];
                if ((int)$z['geht_roh'] > 0) $alt[] = [(int)$z['geht_roh'], (int)$z['mitarbeiter'], (int)$z['id'], 'geht', (string)$z['quelle_geht']];
            }
            foreach ($pdo->query('SELECT p.von, p.bis, z.id, z.mitarbeiter FROM pausen p JOIN zeiten z ON z.id = p.zeit')->fetchAll() as $z) {
                $alt[] = [(int)$z['von'], (int)$z['mitarbeiter'], (int)$z['id'], 'pause', ''];
                if ((int)$z['bis'] > 0) $alt[] = [(int)$z['bis'], (int)$z['mitarbeiter'], (int)$z['id'], 'weiter', ''];
            }
            usort($alt, static fn($a, $b) => $a[0] <=> $b[0]);
            $st = $pdo->prepare("INSERT INTO zeit_roh (zeit, mitarbeiter, eintrag, art, quelle, herkunft, wann) VALUES (?, ?, ?, ?, ?, 'uebernahme', ?)");
            if ($neu) foreach ($alt as $a) $st->execute([...$a, $a[0]]);
        }
        if ($v < 21) {
            // Lehrpraxis (Blockpraktikum, Famulatur, PJ): eigene Tabellen, getrennt von den Personalakten (Personal beta.52, Auftrag des Nutzers 13.12.2026).
            $pdo->exec("CREATE TABLE IF NOT EXISTS lehr_personen (id INTEGER PRIMARY KEY AUTOINCREMENT, vorname TEXT NOT NULL, nachname TEXT NOT NULL, art TEXT NOT NULL, uni TEXT NOT NULL DEFAULT '',
                telefon TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '', notiz TEXT NOT NULL DEFAULT '', archiv INTEGER NOT NULL DEFAULT 0, zusage INTEGER NOT NULL DEFAULT 0, zusage_name TEXT NOT NULL DEFAULT '', login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lehr_zeiten (id INTEGER PRIMARY KEY AUTOINCREMENT, person INTEGER NOT NULL, von TEXT NOT NULL, bis TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'geplant')");
            $pdo->exec('CREATE INDEX IF NOT EXISTS lehr_zeiten_von ON lehr_zeiten (von, bis)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS lehr_sperren (id INTEGER PRIMARY KEY AUTOINCREMENT, von TEXT NOT NULL, bis TEXT NOT NULL, grund TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE TABLE IF NOT EXISTS lehr_dokumente (id INTEGER PRIMARY KEY AUTOINCREMENT, person INTEGER NOT NULL, kategorie TEXT NOT NULL, titel TEXT NOT NULL, datei TEXT NOT NULL,
                groesse INTEGER NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, zeit INTEGER NOT NULL)');
        }
        if ($v < 22) {
            // Stellen und Bewerbungen (Personal beta.55, Auftrag des Nutzers 13.12.2026).
            $pdo->exec("CREATE TABLE IF NOT EXISTS stellen (id INTEGER PRIMARY KEY AUTOINCREMENT, titel TEXT NOT NULL, art TEXT NOT NULL, umfang TEXT NOT NULL, stunden TEXT NOT NULL DEFAULT '',
                beginn TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL DEFAULT '', text TEXT NOT NULL DEFAULT '', aufgaben TEXT NOT NULL DEFAULT '', profil TEXT NOT NULL DEFAULT '', bieten TEXT NOT NULL DEFAULT '',
                kontakt TEXT NOT NULL DEFAULT '', online INTEGER NOT NULL DEFAULT 0, online_seit INTEGER NOT NULL DEFAULT 0, archiv INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL, geaendert INTEGER NOT NULL)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS bewerbungen (id INTEGER PRIMARY KEY AUTOINCREMENT, stelle INTEGER NOT NULL DEFAULT 0, vorname TEXT NOT NULL, nachname TEXT NOT NULL, email TEXT NOT NULL DEFAULT '',
                telefon TEXT NOT NULL DEFAULT '', nachricht TEXT NOT NULL DEFAULT '', quelle TEXT NOT NULL, stand TEXT NOT NULL DEFAULT 'eingang', termin TEXT NOT NULL DEFAULT '', eingang INTEGER NOT NULL,
                bestaetigt INTEGER NOT NULL DEFAULT 0, gesehen INTEGER NOT NULL DEFAULT 0, bewertung INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', akte INTEGER NOT NULL DEFAULT 0,
                abgesagt INTEGER NOT NULL DEFAULT 0, extern TEXT NOT NULL DEFAULT '')");
            $pdo->exec('CREATE INDEX IF NOT EXISTS bewerbungen_stand ON bewerbungen (stand, eingang)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS bewerbung_dateien (id INTEGER PRIMARY KEY AUTOINCREMENT, bewerbung INTEGER NOT NULL, titel TEXT NOT NULL, datei TEXT NOT NULL, groesse INTEGER NOT NULL, zeit INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS bewerbung_verlauf (id INTEGER PRIMARY KEY AUTOINCREMENT, bewerbung INTEGER NOT NULL, zeit INTEGER NOT NULL, text TEXT NOT NULL, name TEXT NOT NULL)');
        }
        if ($v < 23) {
            // Anschrift der Studierenden in der Lehrpraxis (Personal beta.56, Wunsch des Nutzers 14.12.2026).
            $spalten = array_column($pdo->query('PRAGMA table_info(lehr_personen)')->fetchAll(\PDO::FETCH_ASSOC), 'name');
            if (!in_array('adresse', $spalten, true)) $pdo->exec("ALTER TABLE lehr_personen ADD COLUMN adresse TEXT NOT NULL DEFAULT ''");
        }
        if ($v < 24) {
            // Bewerbungen für die Lehrpraxis über die Homepage, Bereich „Verdacht“ und eigene Textvorlagen (Auftrag des Nutzers 22.12.2026).
            // lehr_personen.famulatur: 0 = keine Angabe, 1–4 = die wievielte, 5 = weitere; offen = 1: Bewerbung ohne Zeitraum, noch nicht bearbeitet;
            // geschlossen: zuletzt abgesagt oder ins Archiv gelegt (Löschfrist).
            // angaben: Fachgebiet, Monate Weiterbildung, Beginn, Umfang, Ziele (JSON, nur ärztliche Stellen).
            // pruef: Prüfwert des Textes (wortgleiche Doppelte erkennen), extern: Kennung aus dem Austauschordner.
            foreach (['lehr_personen' => ['famulatur INTEGER NOT NULL DEFAULT 0', "ziele TEXT NOT NULL DEFAULT ''", "nachricht TEXT NOT NULL DEFAULT ''", "quelle TEXT NOT NULL DEFAULT ''",
                    "extern TEXT NOT NULL DEFAULT ''", "pruef TEXT NOT NULL DEFAULT ''", 'offen INTEGER NOT NULL DEFAULT 0', 'bestaetigt INTEGER NOT NULL DEFAULT 0', 'geschlossen INTEGER NOT NULL DEFAULT 0'],
                'bewerbungen' => ["pruef TEXT NOT NULL DEFAULT ''", "angaben TEXT NOT NULL DEFAULT ''"], 'stellen' => ["knopf TEXT NOT NULL DEFAULT ''"]] as $t => $neu) {
                $da = array_column($pdo->query('PRAGMA table_info(' . $t . ')')->fetchAll(\PDO::FETCH_ASSOC), 'name');
                foreach ($neu as $s) if (!in_array(explode(' ', $s)[0], $da, true)) $pdo->exec('ALTER TABLE ' . $t . ' ADD COLUMN ' . $s);
            }
            // Jede Kennung von der Homepage nur einmal (falls gleichzeitige Läufe früher doppelt übernommen haben: die spätere verliert nur ihre Kennung).
            foreach (['bewerbungen', 'lehr_personen'] as $t) {
                $pdo->exec("UPDATE $t SET extern = '' WHERE extern <> '' AND id NOT IN (SELECT MIN(id) FROM $t GROUP BY extern)");
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS {$t}_extern ON $t (extern) WHERE extern <> ''");
            }
            // platz: '' = Bewerbung auf eine Stelle, sonst Art des Lehrplatzes; daten = Angaben als JSON; dateien = JSON-Liste der Namen (PDFs: <daten>/verdacht/<kennung>-<n>.pdf).
            $pdo->exec("CREATE TABLE IF NOT EXISTS verdacht (id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, platz TEXT NOT NULL DEFAULT '', daten TEXT NOT NULL, dateien TEXT NOT NULL DEFAULT '[]',
                gruende TEXT NOT NULL, pruef TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL)");
            // gruppe: stelle | lehre | mail:<Art der E-Mail>
            $pdo->exec('CREATE TABLE IF NOT EXISTS textvorlagen (id INTEGER PRIMARY KEY AUTOINCREMENT, gruppe TEXT NOT NULL, name TEXT NOT NULL, daten TEXT NOT NULL, zeit INTEGER NOT NULL, UNIQUE (gruppe, name))');
        }
        if ($v < 25) {
            // Verbandbuch (Verbandbuch.php). inhalt = verschlüsselt, auch wen es betrifft und welche Unfallart; marke = Zufall gegen doppeltes Absenden.
            $pdo->exec('CREATE TABLE IF NOT EXISTS verbandbuch (id INTEGER PRIMARY KEY AUTOINCREMENT, marke TEXT NOT NULL UNIQUE, erstellt INTEGER NOT NULL, inhalt TEXT NOT NULL)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS verbandbuch_zusatz (id INTEGER PRIMARY KEY AUTOINCREMENT, eintrag INTEGER NOT NULL, inhalt TEXT NOT NULL)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS verbandbuch_zusatz_eintrag ON verbandbuch_zusatz (eintrag)');
        }
        if ($v < 26) {
            // Die Mails der Lehrpraxis duzen jetzt: Wer den früheren mitgelieferten Text unverändert gespeichert hat, bekommt den neuen; Eigenes bleibt.
            $weg = $pdo->prepare('DELETE FROM einstellungen WHERE name = ? AND wert = ?');
            foreach (['lehr_eingang_betreff' => Lehrpraxis::EINGANG_BETREFF_SIE, 'lehr_eingang_text' => Lehrpraxis::EINGANG_TEXT_SIE, 'lehr_zusage_text' => Lehrpraxis::ZUSAGE_TEXT_SIE] as $n => $alt) $weg->execute([$n, $alt]);
        }
        if ($v < 27) {
            // Qualifikationen.php: Datum JJJJ-MM-TT oder leer, Haken 0|1. Eine Zeile je Person, erst mit der ersten Angabe.
            $pdo->exec("CREATE TABLE IF NOT EXISTS qualifikationen (mitarbeiter INTEGER PRIMARY KEY REFERENCES mitarbeiter(id) ON DELETE CASCADE, naepa TEXT NOT NULL DEFAULT '', verah TEXT NOT NULL DEFAULT '', tele TEXT NOT NULL DEFAULT '',
                geri INTEGER NOT NULL DEFAULT 0, palli_zusatz INTEGER NOT NULL DEFAULT 0, kurs40 INTEGER NOT NULL DEFAULT 0, palli_kvb TEXT NOT NULL DEFAULT '')");
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }

    /**
     * Frühere Form „1,2“ (Arbeitsplatz je Block zwischen den Pausen) als [platz, plaetze] in der heutigen Form „Minute:Platz,…“.
     * Nur für die Umstellung der Datenbank (Fassung 19). @return array{0:int, 1:string}
     */
    public static function plaetzeAusBloecken(array $z): array {
        $l = array_map('intval', explode(',', (string)$z['plaetze']));
        $pausen = [];
        foreach (explode(',', (string)$z['pausen']) as $p) if (preg_match('/^(\d{1,4})-(\d{1,4})$/D', $p, $m) && (int)$m[1] < (int)$m[2]) $pausen[] = [(int)$m[1], (int)$m[2]];
        sort($pausen);
        $ab = [];                                       // Beginn jedes Blocks nach einer Pause
        $start = (int)$z['von'];
        foreach ($pausen as [$von, $bis]) {
            if ($von > $start && $bis < (int)$z['bis']) $ab[] = $bis;
            $start = max($start, $bis);
        }
        $teile = [];
        $vor = $l[0];
        foreach ($ab as $i => $um) {
            $platz = $l[$i + 1] ?? $vor;
            if ($platz !== $vor) $teile[] = $um . ':' . $platz;
            $vor = $platz;
        }
        return [$l[0], implode(',', $teile)];
    }
}
