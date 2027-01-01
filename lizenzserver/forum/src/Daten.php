<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Lizenzen;

/**
 * Daten des Forums: eigene Datei daten/forum.sqlite, getrennt von den Lizenzen. Dateien an Beiträgen liegen mit darin. Dazu Bremse, Geheimnisse (alles aus dem Salz des Lizenzservers), Fristen und Ausgaben.
 * Gelöschte Texte werden überschrieben (secure_delete). IP-Adressen und E-Mail-Adressen stehen in der Bremse nur als Prüfwert, bis zum nächsten Aufräumen nach 24 Stunden.
 */
final class Daten {
    public const DATEI = 'forum.sqlite';
    /** Tage */
    public const EINLADUNG = 30, AUFGEHOBEN = 30, VERMERKE = 365, PRAXIS_WEG = 180, SPERRE = 730;
    private const TAG = 86400;
    private \PDO $db;

    public function __construct(public readonly string $datei, private string $salz) {
        if (strlen($salz) < 16) throw new \RuntimeException('Forum: Salz fehlt.');
        $this->db = Lizenzen::verbindung($datei);
        @chmod($datei, 0600);
        $this->db->exec('PRAGMA secure_delete=ON');
        if ($this->fassung() < 1) $this->schreibend(function (): void { if ($this->fassung() < 1) $this->anlegen(); });
        if ($this->fassung() < 2) $this->schreibend(function (): void { if ($this->fassung() < 2) $this->dateienDazu(); });
        if ($this->fassung() < 3) $this->schreibend(function (): void { if ($this->fassung() < 3) $this->stimmenJePerson(); });
        if ($this->fassung() < 4) $this->schreibend(function (): void { if ($this->fassung() < 4) $this->einsprungDazu(); });
    }

    private function fassung(): int { return (int)$this->db->query('PRAGMA user_version')->fetchColumn(); }

    private function anlegen(): void {
        foreach ([
            // weg_seit: seit wann die Praxis nicht mehr freigeschaltet ist
            'praxen (nr INTEGER PRIMARY KEY, name TEXT NOT NULL, weg_seit INTEGER NOT NULL DEFAULT 0)',
            // stand: eingeladen | aktiv | gesperrt | weg (ehemaliges Mitglied: leere Zeile, E-Mail „weg:<id>“)
            // war_leitung: hatte die Leitung; geht sie auf eine andere Adresse über, fragt das Forum die neue Leitung einmal
            "konten (id INTEGER PRIMARY KEY AUTOINCREMENT, praxis INTEGER NOT NULL, email TEXT NOT NULL, name TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL, herausgeber INTEGER NOT NULL DEFAULT 0,
                regeln INTEGER NOT NULL DEFAULT 0, regeln_zeit INTEGER NOT NULL DEFAULT 0, grund TEXT NOT NULL DEFAULT '', gelesen_ab INTEGER NOT NULL DEFAULT 0, news_mail INTEGER NOT NULL DEFAULT 0,
                seit INTEGER NOT NULL, angemeldet TEXT NOT NULL DEFAULT '', war_leitung INTEGER NOT NULL DEFAULT 0, UNIQUE (praxis, email))",
            // Gesperrte Adressen, nur als Prüfwert: Die Sperre gilt in jeder Praxis und bleibt, wenn das Konto gelöscht ist
            'sperren (id INTEGER PRIMARY KEY AUTOINCREMENT, wer TEXT NOT NULL UNIQUE, grund TEXT NOT NULL, zeit INTEGER NOT NULL)',
            // vorgang: Prüfwert des Cookies; code nur als Prüfwert; mail verschlüsselt; ok = Code war richtig (Auswahl der Praxis offen)
            'anmeldungen (vorgang TEXT PRIMARY KEY, mail TEXT NOT NULL, code TEXT NOT NULL, bis INTEGER NOT NULL, versuche INTEGER NOT NULL DEFAULT 0, ok INTEGER NOT NULL DEFAULT 0)',
            // bindung: nur beim Herausgeber, hängt an Passwort und zweitem Faktor der Verwaltung
            "sitzungen (id TEXT PRIMARY KEY, konto INTEGER NOT NULL, bleibt INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL, zuletzt INTEGER NOT NULL, bindung TEXT NOT NULL DEFAULT '')",
            'eintritte (id TEXT PRIMARY KEY, bis INTEGER NOT NULL)',
            "themen (id INTEGER PRIMARY KEY AUTOINCREMENT, bereich TEXT NOT NULL, titel TEXT NOT NULL, such TEXT NOT NULL, konto INTEGER NOT NULL, zeit INTEGER NOT NULL, letzter INTEGER NOT NULL DEFAULT 0,
                letzte_zeit INTEGER NOT NULL, loesung INTEGER NOT NULL DEFAULT 0, zu INTEGER NOT NULL DEFAULT 0, oben INTEGER NOT NULL DEFAULT 0)",
            // weg: '' | selbst | moderation; dann sind text und such leer
            "beitraege (id INTEGER PRIMARY KEY AUTOINCREMENT, thema INTEGER NOT NULL, konto INTEGER NOT NULL, text TEXT NOT NULL, such TEXT NOT NULL, zeit INTEGER NOT NULL, geaendert INTEGER NOT NULL DEFAULT 0,
                weg TEXT NOT NULL DEFAULT '', vermerk TEXT NOT NULL DEFAULT '')",
            'stimmen (thema INTEGER NOT NULL, praxis INTEGER NOT NULL, konto INTEGER NOT NULL, PRIMARY KEY (thema, praxis))',
            'folgen (thema INTEGER NOT NULL, konto INTEGER NOT NULL, gemeldet INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (thema, konto))',
            'gelesen (thema INTEGER NOT NULL, konto INTEGER NOT NULL, bis INTEGER NOT NULL, PRIMARY KEY (thema, konto))',
            "meldungen (id INTEGER PRIMARY KEY AUTOINCREMENT, beitrag INTEGER NOT NULL, konto INTEGER NOT NULL, grund TEXT NOT NULL, text TEXT NOT NULL, zeit INTEGER NOT NULL, erledigt INTEGER NOT NULL DEFAULT 0, ergebnis TEXT NOT NULL DEFAULT '')",
            // aufgehoben: Text eines entfernten Beitrags für den Fall eines Widerspruchs, nur für den Herausgeber
            "moderation (id INTEGER PRIMARY KEY AUTOINCREMENT, zeit INTEGER NOT NULL, was TEXT NOT NULL, thema INTEGER NOT NULL DEFAULT 0, beitrag INTEGER NOT NULL DEFAULT 0, konto INTEGER NOT NULL DEFAULT 0, grund TEXT NOT NULL DEFAULT '', aufgehoben TEXT NOT NULL DEFAULT '')",
            // daten verschlüsselt; konto 0 = Adresse steht in den Daten
            'post (id INTEGER PRIMARY KEY, art TEXT NOT NULL, konto INTEGER NOT NULL, daten TEXT NOT NULL, zeit INTEGER NOT NULL, versuche INTEGER NOT NULL DEFAULT 0, frei INTEGER NOT NULL DEFAULT 0)',
            'texte (name TEXT PRIMARY KEY, text TEXT NOT NULL, zeit INTEGER NOT NULL)',
            'werte (name TEXT PRIMARY KEY, wert INTEGER NOT NULL)',
            'bremse (wer TEXT NOT NULL, zeit INTEGER NOT NULL)',
        ] as $t) $this->db->exec('CREATE TABLE ' . $t);
        foreach (['beitraege (thema, id)', 'beitraege (konto)', 'themen (letzte_zeit)', 'konten (email)', 'bremse (wer, zeit)', 'sitzungen (konto)'] as $i => $x) $this->db->exec("CREATE INDEX i$i ON $x");
        $this->db->exec('PRAGMA user_version=1');
    }

    /** Fassung 2: Dateien an Beiträgen. pruef = Prüfwert der hochgeladenen Datei, vorlage = Name der erkannten Vorlagenart */
    private function dateienDazu(): void {
        $this->db->exec("CREATE TABLE dateien (id INTEGER PRIMARY KEY AUTOINCREMENT, beitrag INTEGER NOT NULL, name TEXT NOT NULL, art TEXT NOT NULL, vorlage TEXT NOT NULL DEFAULT '', groesse INTEGER NOT NULL, pruef TEXT NOT NULL, zeit INTEGER NOT NULL, inhalt BLOB NOT NULL)");
        $this->db->exec('CREATE INDEX dateien_beitrag ON dateien (beitrag)');
        $this->db->exec('PRAGMA user_version=2');
    }

    /** Fassung 3: Stimmen je Person statt je Praxis, höchstens Themen::STIMMEN je Praxis und Thema. konto 0 = Stimme eines ehemaligen Mitglieds, sie zählt weiter. */
    private function stimmenJePerson(): void {
        $this->db->exec('ALTER TABLE stimmen RENAME TO stimmen_alt');
        $this->db->exec('CREATE TABLE stimmen (thema INTEGER NOT NULL, praxis INTEGER NOT NULL, konto INTEGER NOT NULL)');
        $this->db->exec('INSERT INTO stimmen (thema, praxis, konto) SELECT thema, praxis, konto FROM stimmen_alt');
        $this->db->exec('DROP TABLE stimmen_alt');
        $this->db->exec('CREATE UNIQUE INDEX stimmen_konto ON stimmen (thema, konto) WHERE konto > 0');
        $this->db->exec('CREATE INDEX stimmen_praxis ON stimmen (thema, praxis)');
        $this->db->exec('PRAGMA user_version=3');
    }

    /**
     * Fassung 4: Einsprung aus Praxisherz. nutzer = Prüfwert über Praxis und Benutzer in Praxisherz; am Konto erst, nachdem die Person sich einmal mit Code angemeldet hat.
     * eintritte.praxis 0 = Herausgeber; anmeldungen.praxis/nutzer = Verknüpfung, die mit dieser Anmeldung entsteht.
     */
    private function einsprungDazu(): void {
        foreach (['konten' => ['nutzer' => "TEXT NOT NULL DEFAULT ''"], 'eintritte' => ['praxis' => 'INTEGER NOT NULL DEFAULT 0', 'nutzer' => "TEXT NOT NULL DEFAULT ''"],
            'anmeldungen' => ['praxis' => 'INTEGER NOT NULL DEFAULT 0', 'nutzer' => "TEXT NOT NULL DEFAULT ''"]] as $t => $spalten) {
            $da = array_column($this->db->query("PRAGMA table_info($t)")->fetchAll(\PDO::FETCH_ASSOC), 'name');
            foreach ($spalten as $n => $art) if (!in_array($n, $da, true)) $this->db->exec("ALTER TABLE $t ADD COLUMN $n $art");
        }
        $this->db->exec("CREATE INDEX IF NOT EXISTS konten_nutzer ON konten (nutzer) WHERE nutzer<>''");
        $this->db->exec('PRAGMA user_version=4');
    }

    public function dateiAnlegen(int $beitrag, string $name, string $art, string $vorlage, string $pruef, string $inhalt): void {
        $q = $this->db->prepare('INSERT INTO dateien (beitrag, name, art, vorlage, groesse, pruef, zeit, inhalt) VALUES (?,?,?,?,?,?,?,?)');
        foreach ([$beitrag, $name, $art, $vorlage, strlen($inhalt), $pruef, time()] as $i => $x) $q->bindValue($i + 1, $x, is_int($x) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        $q->bindValue(8, $inhalt, \PDO::PARAM_LOB);
        $q->execute();
    }

    // ---- Abfragen (Zahlen werden als Zahlen gebunden, sonst vergleicht SQLite Ausdrücke falsch)

    private function q(string $sql, array $w): \PDOStatement {
        $q = $this->db->prepare($sql);
        foreach (array_values($w) as $i => $x) $q->bindValue($i + 1, is_bool($x) ? (int)$x : $x, is_int($x) || is_bool($x) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        $q->execute();
        return $q;
    }

    public function eins(string $sql, mixed ...$w): ?array { return $this->q($sql, $w)->fetch() ?: null; }

    public function alle(string $sql, mixed ...$w): array { return $this->q($sql, $w)->fetchAll(); }

    public function zahl(string $sql, mixed ...$w): int { return (int)$this->q($sql, $w)->fetchColumn(); }

    /** Ändern; liefert die Zahl der getroffenen Zeilen. */
    public function tun(string $sql, mixed ...$w): int { return $this->q($sql, $w)->rowCount(); }

    public function neu(): int { return (int)$this->db->lastInsertId(); }

    private bool $drin = false;

    /** Mehrere Schritte zusammen; verschachtelt gilt der äußere Block. */
    public function schreibend(\Closure $f): mixed {
        if ($this->drin) return $f();
        $this->db->exec('BEGIN IMMEDIATE');
        $this->drin = true;
        try {
            $r = $f();
            $this->db->exec('COMMIT');
            return $r;
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->drin = false;
        }
    }

    /** Gelöschtes auch aus der Nebendatei von SQLite entfernen */
    public function leeren(): void { $this->db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); }

    public function wert(string $name, int $vorgabe = 0): int { return (int)($this->eins('SELECT wert FROM werte WHERE name=?', $name)['wert'] ?? $vorgabe); }

    public function wertSetzen(string $name, int $wert): void { $this->tun('INSERT INTO werte (name, wert) VALUES (?,?) ON CONFLICT(name) DO UPDATE SET wert=excluded.wert', $name, $wert); }

    // ---- Geheimnisse

    public function pruefwert(string $zweck, string $wert): string { return hash_hmac('sha256', "forum|$zweck|$wert", $this->salz); }

    public function verschluesseln(string $klar): string {
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($n . sodium_crypto_secretbox($klar, $n, $this->schluessel()));
    }

    public function entschluesseln(string $w): string {
        $roh = (string)base64_decode($w, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = strlen($roh) > $n ? sodium_crypto_secretbox_open(substr($roh, $n), substr($roh, 0, $n), $this->schluessel()) : false;
        return $klar === false ? '' : $klar;
    }

    private function schluessel(): string { return hash_hmac('sha256', 'forum|kasten', $this->salz, true); }

    // ---- Bremse

    /** Höchstens $max in $sekunden; zählt und prüft in einem Schritt. */
    public function versuch(string $wer, int $max, int $sekunden): bool {
        $w = $this->pruefwert('bremse', $wer);
        return $this->tun('INSERT INTO bremse (wer, zeit) SELECT ?, ? WHERE (SELECT COUNT(*) FROM bremse WHERE wer=? AND zeit>?) < ?', $w, time(), $w, time() - $sekunden, $max) > 0;
    }

    // ---- Fristen

    /** Praxen mit den Freischaltungen abgleichen. Wirft $praxen, bleibt alles, wie es ist. */
    public function abgleichen(Praxen $praxen): void {
        $da = [];
        foreach ($praxen->aktive() as $p) $da[$p['nr']] = $p['praxis'];
        $this->schreibend(function () use ($da): void {
            foreach ($this->alle('SELECT * FROM praxen') as $p) {
                if (isset($da[$p['nr']])) $this->tun('UPDATE praxen SET name=?, weg_seit=0 WHERE nr=? AND (name<>? OR weg_seit<>0)', $da[$p['nr']], $p['nr'], $da[$p['nr']]);
                elseif (!$p['weg_seit']) $this->tun('UPDATE praxen SET weg_seit=? WHERE nr=?', time(), $p['nr']);
            }
            $this->tun('DELETE FROM sitzungen WHERE konto IN (SELECT k.id FROM konten k JOIN praxen p ON p.nr=k.praxis WHERE p.weg_seit>0)');
        });
    }

    /** Höchstens einmal je Stunde. Die reinen Zeitfristen laufen auch, wenn die Freischaltungen nicht lesbar sind. */
    public function aufraeumen(Praxen $praxen, bool $sofort = false): void {
        $this->fristen($sofort);
        $t = time();
        if (!$sofort && $this->wert('abgeglichen') > $t - 3600) return;
        $this->abgleichen($praxen);
        $this->wertSetzen('abgeglichen', $t);
        $weg = $this->alle("SELECT k.id FROM konten k JOIN praxen p ON p.nr=k.praxis WHERE k.stand<>'weg' AND k.herausgeber=0 AND p.weg_seit>0 AND p.weg_seit<?", $t - self::PRAXIS_WEG * self::TAG);
        foreach ($weg as $k) (new Konten($this))->entfernen((int)$k['id'], false);
        if ($weg) $this->leeren();
    }

    /** Alles, was nur an der Zeit hängt; läuft auch bei ausgeschaltetem Forum. */
    public function fristen(bool $sofort = false): void {
        $t = time();
        if (!$sofort && $this->wert('aufgeraeumt') > $t - 3600) return;
        $this->wertSetzen('aufgeraeumt', $t);
        $this->tun('DELETE FROM anmeldungen WHERE bis<?', $t);
        $this->tun('DELETE FROM eintritte WHERE bis<?', $t);
        $this->tun('DELETE FROM bremse WHERE zeit<?', $t - self::TAG);
        $this->tun('DELETE FROM post WHERE zeit<?', $t - self::TAG);
        $this->tun('DELETE FROM sitzungen WHERE (bleibt=0 AND zuletzt<?) OR erstellt<?', $t - Zugang::RUHE, $t - Zugang::BLEIBT);
        $this->tun("DELETE FROM konten WHERE stand='eingeladen' AND seit<?", $t - self::EINLADUNG * self::TAG);
        $n = $this->tun("UPDATE moderation SET aufgehoben='' WHERE aufgehoben<>'' AND zeit<?", $t - self::AUFGEHOBEN * self::TAG);
        $this->tun('DELETE FROM moderation WHERE zeit<?', $t - self::VERMERKE * self::TAG);
        $this->tun('DELETE FROM meldungen WHERE erledigt>0 AND erledigt<?', $t - self::VERMERKE * self::TAG);
        // Solange es noch ein gesperrtes Konto gibt, bleibt auch die Sperre
        foreach ($this->alle('SELECT id, wer FROM sperren WHERE zeit<?', $t - self::SPERRE * self::TAG) as $s)
            if (!array_filter($this->alle("SELECT email FROM konten WHERE stand='gesperrt'"), fn(array $k): bool => $this->pruefwert('sperre', $k['email']) === $s['wer'])) $this->tun('DELETE FROM sperren WHERE id=?', $s['id']);
        if ($n > 0) $this->leeren();
    }

    // ---- Ausgaben für den Herausgeber

    /** Alles außer Codes, Sitzungen, Warteschlange und Bremse; von Dateien nur Name und Größe, der Inhalt steht in der Sicherung */
    public function export(): string {
        $aus = ['format' => 'praxisherz-forum', 'version' => 1, 'erstellt' => date('c')];
        foreach (['praxen', 'konten', 'themen', 'beitraege', 'stimmen', 'folgen', 'meldungen', 'moderation', 'sperren', 'texte'] as $t) $aus[$t] = $this->alle("SELECT * FROM $t");
        $aus['dateien'] = $this->alle('SELECT id, beitrag, name, art, vorlage, groesse, pruef, zeit FROM dateien');
        return json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /** Eine vollständige Kopie der Datei (ohne laufende Anmeldungen); $f bekommt sie geöffnet. Der Name ist da schon gelöscht: Auch ein abgebrochener Download lässt nichts liegen. Nie als Ganzes in den Speicher: Mit Dateien kann sie groß werden. */
    public function sicherung(\Closure $f): void {
        $ziel = dirname($this->datei) . '/forum-sicherung-' . bin2hex(random_bytes(8)) . '.sqlite';
        try {
            $this->tun('VACUUM INTO ?', $ziel);
            chmod($ziel, 0600);
            $k = new \PDO('sqlite:' . $ziel, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $k->exec('PRAGMA secure_delete=ON');
            foreach (['anmeldungen', 'sitzungen', 'eintritte', 'post', 'bremse'] as $t) $k->exec('DELETE FROM ' . $t);
            $k->exec('PRAGMA journal_mode=DELETE');
            $k = null;
            $h = fopen($ziel, 'rb');
            if (!$h) throw new \RuntimeException('Forum: Sicherung nicht lesbar.');
            unlink($ziel);
            $f($h);
        } finally {
            @unlink($ziel);
        }
    }
}
