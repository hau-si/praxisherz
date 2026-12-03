<?php
declare(strict_types=1);
namespace KienzleTelefon;

/**
 * Telefonbuch: Patienten (aus einer Liste von T2med eingelesen oder von Hand) und feste Nummern (Apotheken, Labor …) mit Name,
 * Geburtsdatum und Telefonnummern in <daten>/t2med/patienten.sqlite (0600). Der übliche Weg ist die CSV-Liste aus der Patientensuche
 * von T2med (Seite „Telefonbuch“, csvLesen/abgleich). Der frühere Weg über FHIR ist ausgesetzt:
 * Geladen wird es über den Aufruf „praxisherz-telefonverzeichnis://…“ aus T2med (zentraler Starter der Basis): Der Starter legt einen
 * Ladeauftrag an (Token verschlüsselt), die Seite holt die Patienten danach schrittweise (je Anfrage einige Seiten, mit Fortschritt).
 * Erst wenn alles geladen ist, ersetzt die neue Datei die alte. Genutzt für: Suche, Namen in „Anrufe“, Anrufername am Telefon
 * (lib/anrufername.agi liest dieselbe Datei).
 */
final class Verzeichnis {
    public const GUELTIG = 4 * 3600;      // T2med-Kontext gilt höchstens 4 Stunden
    public const MAX_PATIENTEN = 200000;
    public const FASSUNG = 2;
    /** Liste aus T2med (CSV) höchstens so groß; Module nehmen Anfragen bis 8 MB an. */
    public const IMPORT_MAX = 7_500_000;
    /** Eine hochgeladene, noch nicht eingelesene Liste wird nach dieser Zeit gelöscht. */
    public const IMPORT_FRIST = 3600;
    public const MAX_TELEFONE = 8;

    /**
     * Vorübergehend ausgesetzt (03.12.2026): Die Funktionsübersicht https://fhir.t2med.de/funktionsumfang/ erlaubt bei Patient nur
     * „Suche über Kontext-Identifier, Suche nach Name und Geburtsdatum, Lesen per ID“ – kein ungefiltertes Auflisten aller Patienten
     * („Alles, was nicht in Abschnitt 1 steht, wird derzeit nicht unterstützt“). Dieses Verzeichnis holt aber genau das: GET
     * {basis}/Patient ohne jeden Parameter, nur über Bundle-„next“ komplett durchgeblättert. Bei T2med muss erst geklärt werden, ob
     * und wie ein Verzeichnisabgleich für Anrufername/Suche freigegeben werden kann; bis dahin keine neuen Ladevorgänge anstoßen
     * (Risiko sonst: T2med sperrt den API-Schlüssel oder den ganzen Drittanbieter-Zugriff). Bereits geladene Daten bleiben nutzbar.
     */
    public static bool $ausgesetzt = true;

    private static function ordner(): string {
        $d = Anlage::$data . '/t2med';
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d;
    }

    public static function datei(): string { return self::ordner() . '/patienten.sqlite'; }

    // ---- Einstellungen -------------------------------------------------------------------------------------------
    public static function einstellungen(): array {
        $d = json_decode((string)@file_get_contents(self::ordner() . '/einstellungen.json'), true);
        $d = is_array($d) ? $d : [];
        return ['ortsvorwahl' => preg_match('/^0[1-9][0-9]{1,5}$/D', (string)($d['ortsvorwahl'] ?? '')) ? (string)$d['ortsvorwahl'] : '', 'anrufername' => ($d['anrufername'] ?? true) !== false];
    }

    public static function einstellungenSpeichern(array $p): void {
        $vw = preg_replace('/\D/', '', (string)($p['ortsvorwahl'] ?? '')) ?? '';
        if ($vw !== '' && !preg_match('/^0[1-9][0-9]{1,5}$/D', $vw)) throw new \InvalidArgumentException('Ortsvorwahl: mit 0 beginnen, z. B. 030 oder 02331.');
        file_put_contents(self::ordner() . '/einstellungen.json', (string)json_encode(['ortsvorwahl' => $vw, 'anrufername' => !empty($p['anrufername'])]));
        @chmod(self::ordner() . '/einstellungen.json', 0644);         // Asterisk (gleicher Benutzer) liest sie im AGI
    }

    // ---- Nummern ---------------------------------------------------------------------------------------------------
    /**
     * Einheitlicher Schlüssel einer Telefonnummer (wie kienzlefon-t2med Phone::key, gleich in lib/anrufername.agi): Ziffern ohne +,
     * deutsch mit 49. 030 1234567, +49 30 1234567, 0049…, 49301234567 und „+49 (0)30 …“ ergeben 49301234567. Ohne Vorwahl nur mit
     * eingestellter Ortsvorwahl. null, wenn sich nichts Eindeutiges ergibt.
     */
    public static function schluessel(string $roh, string $ortsvorwahl = ''): ?string {
        $s = trim(str_ireplace(['tel:', '(0)'], '', $roh));
        if (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $s)) return null;
        $plus = str_starts_with($s, '+');
        $d = preg_replace('/\D/', '', $s) ?? '';
        $k = match (true) {
            $plus => $d,
            str_starts_with($d, '00') => substr($d, 2),
            str_starts_with($d, '0') => '49' . substr($d, 1),
            str_starts_with($d, '49') && strlen($d) >= 10 => $d,
            $ortsvorwahl !== '' && strlen($d) >= 3 && strlen($d) <= 9 => '49' . substr($ortsvorwahl, 1) . $d,
            default => '',
        };
        return preg_match('/^[1-9][0-9]{5,14}$/D', $k) ? $k : null;
    }

    /** Anzeige: 49301234567 → 030 1234567, sonst +… */
    public static function anzeige(string $schluessel): string { return str_starts_with($schluessel, '49') ? '0' . substr($schluessel, 2) : '+' . $schluessel; }

    public static function suchname(string $vorname, string $nachname): string {
        $s = mb_strtolower($vorname . ' ' . $nachname);
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a']);
    }

    // ---- Laden aus T2med -------------------------------------------------------------------------------------------
    private static function auftragDatei(): string { return self::ordner() . '/laden.json'; }

    /** Aufruf aus T2med über den Starter: Ladeauftrag anlegen; liefert den Link (#launch=…) für den Browser. */
    public static function starten(array $eingabe, T2med $t2med, \KienzleModul $k, string $host, ?int $jetzt = null): array {
        if (self::$ausgesetzt) throw new \RuntimeException('Das Laden des Telefonverzeichnisses ist vorübergehend ausgesetzt: Bei T2med muss erst geklärt werden, '
            . 'ob ein Komplettabgleich aller Patienten erlaubt ist. Bereits geladene Namen und die Suche funktionieren weiter.');
        $jetzt ??= time();
        $kontext = (string)($eingabe['context_id'] ?? '');
        $token = (string)($eingabe['oauth_token'] ?? '');
        $url = rtrim((string)($eingabe['fhir_base_url'] ?? ''), '/');
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if ($token === '' || strlen($token) > 16000 || preg_match('/\s|\$\{/', $token)) throw new \InvalidArgumentException('T2med hat kein gültiges Zugriffstoken übergeben.');
        if ($t2med->ohneSchluessel()) throw new \InvalidArgumentException(T2med::OHNE_SCHLUESSEL);
        if (!$t2med->erlaubt($url)) throw new \InvalidArgumentException('Die von T2med übergebene FHIR-Adresse ist in Praxisherz nicht freigegeben (Einrichtung → T2med).');
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $code = bin2hex(random_bytes(32));
        @unlink(self::ordner() . '/neu.sqlite');
        $auftrag = ['code' => hash('sha256', $code), 'basis' => $url, 'naechste' => $url . '/Patient', 'token' => $k->verschluesseln($token, 't2med-token'),
            'seiten' => 0, 'anzahl' => 0, 'start' => $jetzt, 'bis' => $jetzt + self::GUELTIG, 'fehler' => ''];
        self::auftragSchreiben($auftrag);
        return ['url' => 'https://' . $host . '/#launch=' . $code . '&m=telefon'];
    }

    private static function auftragSchreiben(array $a): void {
        $tmp = self::auftragDatei() . '.neu';
        file_put_contents($tmp, (string)json_encode($a));
        chmod($tmp, 0600);
        rename($tmp, self::auftragDatei());
    }

    private static function auftrag(?int $jetzt = null): ?array {
        $a = json_decode((string)@file_get_contents(self::auftragDatei()), true);
        if (!is_array($a)) return null;
        if ((int)($a['bis'] ?? 0) < ($jetzt ?? time())) { self::abbrechen(); return null; }
        return $a;
    }

    public static function abbrechen(): void { @unlink(self::auftragDatei()); @unlink(self::ordner() . '/neu.sqlite'); }

    /** Läuft gerade ein Laden? [seiten, anzahl, fehler] oder null. */
    public static function laden(): ?array {
        $a = self::auftrag();
        return $a ? ['seiten' => (int)$a['seiten'], 'anzahl' => (int)$a['anzahl'], 'fehler' => (string)$a['fehler']] : null;
    }

    private static function neueDb(string $datei): \PDO {
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $pdo->exec('CREATE TABLE IF NOT EXISTS patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
        self::schema($pdo);
        @chmod($datei, 0600);
        return $pdo;
    }

    /**
     * Fassung 2 (Telefonbuch, Telefon beta.65): Einträge sind Patienten (art = patient; quelle t2med = aus einer Liste oder aus T2med
     * geladen, hand = hier angelegt) oder feste Nummern (art = fest, z. B. Apotheken; Name steht in nachname, dazu gruppe und notiz).
     * hand = 1: hier von Hand geändert; t2stand = Prüfsumme der zuletzt eingelesenen Fassung aus T2med (für die Rückfrage beim
     * erneuten Einlesen). Die Spalten kommen nur dazu: lib/anrufername.agi liest weiter patienten und telefone.
     */
    private static function schema(\PDO $pdo): void {
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= self::FASSUNG) return;
        $hat = static fn(string $tabelle): array => array_column($pdo->query("PRAGMA table_info($tabelle)")->fetchAll(), 'name');
        $p = $hat('patienten');
        foreach (['art' => "'patient'", 'quelle' => "'t2med'", 'hand' => '0', 'gruppe' => "''", 'notiz' => "''", 't2stand' => "''"] as $spalte => $vorgabe) {
            if (!in_array($spalte, $p, true)) $pdo->exec("ALTER TABLE patienten ADD COLUMN $spalte " . ($spalte === 'hand' ? 'INTEGER' : 'TEXT') . " NOT NULL DEFAULT $vorgabe");
        }
        if (!in_array('art', $hat('telefone'), true)) $pdo->exec("ALTER TABLE telefone ADD COLUMN art TEXT NOT NULL DEFAULT ''");
        $pdo->exec('CREATE INDEX IF NOT EXISTS telefone_schluessel ON telefone(schluessel)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS telefone_rid ON telefone(rid)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_nummer ON patienten(nummer)');
        $pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
    }

    /**
     * Ein Schritt des Ladens (aufgerufen von der Seite, bis „fertig“): höchstens $maxSeiten Seiten oder $sekunden Sekunden.
     * Der Code aus dem Aufruf muss passen (nur der Browser, der aus T2med kam, lädt weiter).
     */
    public static function schritt(string $code, T2med $t2med, \KienzleModul $k, int $maxSeiten = 20, int $sekunden = 12): array {
        $a = self::auftrag();
        if (!$a || !preg_match('/^[0-9a-f]{64}$/D', $code) || !hash_equals((string)$a['code'], hash('sha256', $code))) {
            throw new \InvalidArgumentException('Kein Laden des Telefonverzeichnisses offen. Bitte frisch aus T2med starten.');
        }
        $token = $k->entschluesseln((string)$a['token'], 't2med-token');
        $neu = self::ordner() . '/neu.sqlite';
        $pdo = self::neueDb($neu);
        $start = time();
        try {
            $begrenzt = false;
            for ($i = 0; $i < $maxSeiten && $a['naechste'] !== '' && time() - $start < $sekunden; $i++) {
                $bundle = $t2med->seite((string)$a['naechste'], $token);
                $liste = T2med::patienten($bundle);
                self::einfuegen($pdo, $liste, self::einstellungen()['ortsvorwahl']);
                $a['anzahl'] += count($liste);
                $a['seiten']++;
                $a['naechste'] = T2med::naechste($bundle, (string)$a['basis']) ?? '';
                if ($a['anzahl'] > self::MAX_PATIENTEN || $a['seiten'] > 20000) throw new \RuntimeException('Zu viele Patienten oder Seiten; Laden abgebrochen.');
            }
        } catch (\RuntimeException $e) {
            $pdo = null;
            self::abbrechen();
            throw $e;
        }
        if ($a['naechste'] === '') {
            self::mitnehmen($pdo);
            $anzahl = (int)$pdo->query("SELECT COUNT(*) FROM patienten WHERE art = 'patient' AND quelle = 't2med'")->fetchColumn();
            $pdo->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['stand', (string)time()]);
            $pdo->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['anzahl', (string)$anzahl]);
            $pdo->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['begrenzt', $begrenzt ? '1' : '0']);
            $pdo = null;
            self::zuruecksetzen();
            rename($neu, self::datei());
            @unlink(self::auftragDatei());
            return ['fertig' => true, 'anzahl' => $anzahl, 'seiten' => (int)$a['seiten'], 'begrenzt' => $begrenzt];
        }
        $pdo = null;
        self::auftragSchreiben($a);
        return ['fertig' => false, 'anzahl' => (int)$a['anzahl'], 'seiten' => (int)$a['seiten']];
    }

    /** @param list<array> $liste aus T2med::patienten */
    public static function einfuegen(\PDO $pdo, array $liste, string $ortsvorwahl = ''): void {
        $pdo->beginTransaction();
        $p = $pdo->prepare('INSERT OR IGNORE INTO patienten (id, nummer, vorname, nachname, geburt, suchname) VALUES (?, ?, ?, ?, ?, ?)');
        $t = $pdo->prepare('INSERT INTO telefone (rid, original, schluessel) VALUES (?, ?, ?)');
        foreach ($liste as $x) {
            $p->execute([$x['id'], $x['nummer'], $x['vorname'], $x['nachname'], $x['geburt'], self::suchname($x['vorname'], $x['nachname'])]);
            if ($p->rowCount() === 0) continue;
            $rid = (int)$pdo->lastInsertId();
            foreach ($x['telefone'] as $tel) $t->execute([$rid, $tel, self::schluessel($tel, $ortsvorwahl) ?? '']);
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS telefone_schluessel ON telefone(schluessel)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_nummer ON patienten(nummer)');
        $pdo->commit();
    }

    // ---- Lesen -------------------------------------------------------------------------------------------------
    private static ?\PDO $lesen = null;

    private static function db(): ?\PDO {
        if (self::$lesen) return self::$lesen;
        if (!is_file(self::datei())) return null;
        // Schreibend geöffnet (kein „sqlite:file:…?mode=ro“, das lehnt open_basedir ab): ältere Dateien bekommen hier die neuen Spalten.
        return self::$lesen = self::neueDb(self::datei());
    }

    /** Verbindung zum Schreiben; legt die Datei an, wenn es noch kein Telefonbuch gibt. */
    private static function schreiben(): \PDO { return self::db() ?? (self::$lesen = self::neueDb(self::datei())); }

    /** Feste Nummern und von Hand angelegte Patienten aus dem bisherigen Telefonbuch in eine frisch geladene Datei übernehmen. */
    private static function mitnehmen(\PDO $neu): void {
        $alt = self::db();
        if (!$alt) return;
        $zeilen = $alt->query("SELECT * FROM patienten WHERE art = 'fest' OR quelle = 'hand'")->fetchAll();
        $tel = $alt->prepare('SELECT original, schluessel, art FROM telefone WHERE rid = ?');
        $p = $neu->prepare('INSERT OR IGNORE INTO patienten (id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, gruppe, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $t = $neu->prepare('INSERT INTO telefone (rid, original, schluessel, art) VALUES (?, ?, ?, ?)');
        foreach ($zeilen as $z) {
            $p->execute([$z['id'], $z['nummer'], $z['vorname'], $z['nachname'], $z['geburt'], $z['suchname'], $z['art'], $z['quelle'], (int)$z['hand'], $z['gruppe'], $z['notiz']]);
            if ($p->rowCount() === 0) continue;
            $rid = (int)$neu->lastInsertId();
            $tel->execute([$z['rid']]);
            foreach ($tel->fetchAll() as $x) $t->execute([$rid, $x['original'], $x['schluessel'], $x['art']]);
        }
    }

    public static function zuruecksetzen(): void { self::$lesen = null; }

    /** Stand des Verzeichnisses: anzahl, zeit (0 = keins). */
    public static function stand(): array {
        $db = self::db();
        if (!$db) return ['anzahl' => 0, 'zeit' => 0, 'begrenzt' => false, 'patienten' => 0, 'fest' => 0];
        $m = $db->query('SELECT k, v FROM meta')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $n = $db->query('SELECT art, COUNT(*) FROM patienten GROUP BY art')->fetchAll(\PDO::FETCH_KEY_PAIR);
        return ['anzahl' => (int)array_sum($n), 'zeit' => (int)($m['stand'] ?? 0), 'begrenzt' => ($m['begrenzt'] ?? '0') === '1', 'patienten' => (int)($n['patient'] ?? 0), 'fest' => (int)($n['fest'] ?? 0)];
    }

    /** Alle Patienten löschen (Einstellungen); feste Nummern bleiben. */
    public static function loeschen(): void {
        self::abbrechen();
        self::importAbbrechen();
        $db = self::db();
        if (!$db) return;
        $db->beginTransaction();
        $db->exec("DELETE FROM telefone WHERE rid IN (SELECT rid FROM patienten WHERE art = 'patient')");
        $db->exec("DELETE FROM patienten WHERE art = 'patient'");
        $db->exec("DELETE FROM meta WHERE k IN ('stand', 'anzahl', 'begrenzt')");
        $db->commit();
    }

    private static function mitTelefonen(array $zeilen): array {
        $db = self::db();
        $st = $db->prepare('SELECT original FROM telefone WHERE rid = ?');
        foreach ($zeilen as &$z) {
            $st->execute([$z['rid']]);
            $z['telefone'] = array_column($st->fetchAll(), 'original');
            unset($z['suchname']);
        }
        return $zeilen;
    }

    /**
     * Suche: nur Ziffern (bis 12) = Patientennummer genau; sieht es nach Telefonnummer aus, auch über die Nummer; sonst müssen alle
     * Wörter im Namen vorkommen (Reihenfolge egal, ä = ae). Höchstens $max Treffer, nach Nachname sortiert.
     */
    public static function suchen(string $q, int $max = 30, string $art = ''): array {
        $db = self::db();
        $q = trim(mb_substr($q, 0, 100));
        if (!$db || $q === '') return [];
        $treffer = [];
        $digits = preg_replace('/\D/', '', $q) ?? '';
        if (preg_match('/^\+?[0-9 ()\/.-]+$/D', $q) && $digits !== '') {
            if (strlen($digits) <= 12 && ctype_digit(str_replace(' ', '', $q))) {
                $st = $db->prepare('SELECT * FROM patienten WHERE nummer = ?');
                $st->execute([$digits]);
                foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
            }
            $k = self::schluessel($q, self::einstellungen()['ortsvorwahl']);
            if ($k !== null || strlen($digits) >= 5) {
                $st = $db->prepare("SELECT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? OR (? <> '' AND t.schluessel LIKE ?) LIMIT ?");
                $st->execute([$k ?? '', strlen($digits) >= 5 ? '1' : '', '%' . (str_starts_with($digits, '0') ? substr($digits, 1) : $digits), $max]);
                foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
            }
        } else {
            $woerter = array_slice(array_filter(preg_split('/[\s,]+/u', self::suchname($q, '')) ?: [], fn($w) => $w !== ''), 0, 5);
            if (!$woerter) return [];
            $sql = 'SELECT * FROM patienten WHERE ' . ($art !== '' ? 'art = ? AND ' : '') . implode(' AND ', array_fill(0, count($woerter), "suchname LIKE ? ESCAPE '\\'")) . ' ORDER BY nachname, vorname LIMIT ' . (int)$max;
            $st = $db->prepare($sql);
            $st->execute([...($art !== '' ? [$art] : []), ...array_map(fn($w) => '%' . addcslashes($w, '%_\\') . '%', $woerter)]);
            foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
        }
        $liste = array_values($art === '' ? $treffer : array_filter($treffer, fn($z) => $z['art'] === $art));
        usort($liste, fn($a, $b) => [$a['nachname'], $a['vorname']] <=> [$b['nachname'], $b['vorname']]);
        return self::mitTelefonen(array_slice($liste, 0, $max));
    }

    /** Patient zu einer Anrufernummer; null, wenn keiner oder mehrere verschiedene. */
    public static function nachNummer(string $nummer): ?array {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return null;
        $st = $db->prepare('SELECT DISTINCT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? LIMIT 3');
        $st->execute([$k]);
        $z = $st->fetchAll();
        return count($z) === 1 ? self::mitTelefonen($z)[0] : null;
    }

    /** Alle Patienten zu einer Nummer (gemeinsame Festnetznummern ergeben mehrere Treffer, wie in der Middleware von Kienzlefon-T2med). */
    public static function alleNachNummer(string $nummer, int $max = 10): array {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return [];
        $st = $db->prepare('SELECT DISTINCT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? ORDER BY p.nachname, p.vorname LIMIT ' . max(1, min(50, $max)));
        $st->execute([$k]);
        return self::mitTelefonen($st->fetchAll());
    }

    /** Geburtsdatum aus der Spracherkennung („12.05.1985“, „12. Mai 1985“, „1985-05-12“) als JJJJ-MM-TT, sonst ''. */
    public static function datum(string $text): string {
        $t = mb_strtolower(trim($text));
        $monate = ['januar' => 1, 'jänner' => 1, 'februar' => 2, 'märz' => 3, 'maerz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12];
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) [$j, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $t, $m)) [$d, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.?\s+([a-zäöü]+)\s+(\d{4})/u', $t, $m) && isset($monate[$m[2]])) [$d, $mo, $j] = [(int)$m[1], $monate[$m[2]], (int)$m[3]];
        else return '';
        return checkdate($mo, $d, $j) ? sprintf('%04d-%02d-%02d', $j, $mo, $d) : '';
    }

    /**
     * Passende Patienten zu einem Anliegen: über die Nummern (Rückruf- und Anrufernummer, alle Treffer) und über Vor-/Nachname,
     * mit Geburtsdatum genauer. Nur das lokale Verzeichnis, keine Abfrage an T2med. Je Treffer `gruende` (nummer, name, geburt)
     * und `sicher` (zwei Merkmale passen). Beste zuerst; reine Namenstreffer nur, wenn nichts Besseres da ist.
     */
    public static function passende(array $nummern, string $vorname, string $nachname, string $geburt, int $max = 8): array {
        if (!self::db()) return [];
        $treffer = [];
        $merken = static function (array $p, string $grund) use (&$treffer): void {
            $treffer[$p['rid']] ??= $p + ['gruende' => []];
            $treffer[$p['rid']]['gruende'][$grund] = true;
        };
        foreach (array_unique(array_filter(array_map('trim', $nummern))) as $n) foreach (self::alleNachNummer($n) as $p) if ($p['art'] === 'patient') $merken($p, 'nummer');
        $geb = self::datum($geburt);
        $vorname = trim($vorname);
        $nachname = trim($nachname);
        // Namenstreffer: Vor- und Nachname; falsch verstandener Nachname: Vorname + Geburtsdatum.
        if ($nachname !== '') foreach (self::suchen(trim("$vorname $nachname"), 30, 'patient') as $p) $merken($p, 'name');
        if ($geb !== '' && ($vorname !== '' || $nachname !== '')) foreach (self::suchen($vorname !== '' ? $vorname : $nachname, 50, 'patient') as $p) if ($p['geburt'] === $geb) $merken($p, 'name');
        foreach ($treffer as &$p) {
            if ($geb !== '' && $p['geburt'] === $geb) $p['gruende']['geburt'] = true;
            $g = $p['gruende'];
            $p['punkte'] = (isset($g['nummer']) ? 2 : 0) + (isset($g['name']) ? 2 : 0) + (isset($g['geburt']) ? 3 : 0);
            $p['sicher'] = count($g) >= 2;
            $p['gruende'] = array_keys($g);
        }
        unset($p);
        $liste = array_values($treffer);
        usort($liste, fn($a, $b) => [$b['punkte'], $a['nachname'], $a['vorname']] <=> [$a['punkte'], $b['nachname'], $b['vorname']]);
        if ($liste && $liste[0]['punkte'] > 2) $liste = array_values(array_filter($liste, fn($p) => $p['punkte'] > 2));
        return array_slice($liste, 0, $max);
    }

    // ---- Telefonbuch: ansehen und bearbeiten --------------------------------------------------------------------------
    /** Ein Eintrag mit seinen Nummern (`nummern` = [original, art]) oder null. */
    public static function eintrag(int $rid): ?array {
        $db = self::db();
        if (!$db) return null;
        $st = $db->prepare('SELECT * FROM patienten WHERE rid = ?');
        $st->execute([$rid]);
        $z = $st->fetch();
        if (!$z) return null;
        $t = $db->prepare('SELECT original, art FROM telefone WHERE rid = ? ORDER BY rowid');
        $t->execute([$rid]);
        $z['nummern'] = $t->fetchAll();
        $z['telefone'] = array_column($z['nummern'], 'original');
        unset($z['suchname']);
        return $z;
    }

    /** Gruppen der festen Nummern mit Anzahl (Apotheke => 2 …), nach Namen sortiert. */
    public static function gruppen(): array {
        $db = self::db();
        if (!$db) return [];
        return array_map('intval', $db->query("SELECT gruppe, COUNT(*) FROM patienten WHERE art = 'fest' AND gruppe <> '' GROUP BY gruppe ORDER BY gruppe COLLATE NOCASE")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /**
     * Liste für die Seite „Telefonbuch“: feste Nummern (alle, wahlweise eine Gruppe) oder Patienten (ohne Suchwort die ersten $max
     * nach Namen). Mit Suchwort wie suchen().
     */
    public static function liste(string $art, string $q = '', string $gruppe = '', int $max = 200): array {
        $db = self::db();
        if (!$db) return [];
        $art = $art === 'fest' ? 'fest' : 'patient';
        if (trim($q) !== '') $zeilen = self::suchen($q, $max, $art);
        else {
            $st = $db->prepare('SELECT * FROM patienten WHERE art = ? ORDER BY nachname COLLATE NOCASE, vorname COLLATE NOCASE LIMIT ' . max(1, min(1000, $max)));
            $st->execute([$art]);
            $zeilen = self::mitTelefonen($st->fetchAll());
        }
        return $gruppe === '' ? $zeilen : array_values(array_filter($zeilen, fn($z) => $z['gruppe'] === $gruppe));
    }

    private static function text(mixed $v, int $max): string {
        $t = is_scalar($v) ? trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$v) ?? '') : '';
        return mb_substr($t, 0, $max);
    }

    /** Nummern aus dem Formular (tel[] und tel_art[]): leere Zeilen fallen weg, jede Nummer nur einmal. */
    private static function nummernPruefen(array $p): array {
        $o = [];
        $arten = is_array($p['tel_art'] ?? null) ? array_values($p['tel_art']) : [];
        foreach (array_values(is_array($p['tel'] ?? null) ? $p['tel'] : []) as $i => $roh) {
            $n = self::text($roh, 40);
            if ($n === '') continue;
            if (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $n)) throw new \InvalidArgumentException('Telefonnummer „' . $n . '“: nur Ziffern, Leerzeichen, + ( ) / . und -.');
            $o[preg_replace('/\D/', '', $n)] = ['original' => $n, 'art' => self::text($arten[$i] ?? '', 30)];
        }
        if (count($o) > self::MAX_TELEFONE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_TELEFONE . ' Nummern je Eintrag.');
        return array_values($o);
    }

    private static function nummernSchreiben(\PDO $db, int $rid, array $nummern, string $vorwahl): void {
        $db->prepare('DELETE FROM telefone WHERE rid = ?')->execute([$rid]);
        $t = $db->prepare('INSERT INTO telefone (rid, original, schluessel, art) VALUES (?, ?, ?, ?)');
        foreach ($nummern as $n) $t->execute([$rid, $n['original'], self::schluessel($n['original'], $vorwahl) ?? '', $n['art']]);
    }

    /**
     * Eintrag anlegen ($rid = 0) oder ändern. Feste Nummer: name, gruppe, notiz, tel[]. Patient: vorname, nachname, geburt (TT.MM.JJJJ),
     * nummer (Patientennummer, nur bei von Hand angelegten änderbar), tel[]. Ein Patient aus T2med gilt danach als „von Hand geändert“.
     */
    public static function speichern(int $rid, array $p, string $art): int {
        $art = $art === 'fest' ? 'fest' : 'patient';
        $alt = $rid > 0 ? self::eintrag($rid) : null;
        if ($rid > 0 && (!$alt || $alt['art'] !== $art)) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $nummern = self::nummernPruefen($p);
        $notiz = self::text($p['notiz'] ?? '', 200);
        if ($art === 'fest') {
            [$vor, $nach, $geb, $nr, $gruppe] = ['', self::text($p['name'] ?? '', 80), '', '', self::text($p['gruppe'] ?? '', 40)];
            if ($nach === '') throw new \InvalidArgumentException('Bitte einen Namen eintragen.');
            if (!$nummern) throw new \InvalidArgumentException('Bitte mindestens eine Telefonnummer eintragen.');
        } else {
            [$vor, $nach, $gruppe] = [self::text($p['vorname'] ?? '', 80), self::text($p['nachname'] ?? '', 80), ''];
            if ($nach === '') throw new \InvalidArgumentException('Bitte den Nachnamen eintragen.');
            $roh = self::text($p['geburt'] ?? '', 20);
            $geb = $roh === '' ? '' : self::datum($roh);
            if ($roh !== '' && $geb === '') throw new \InvalidArgumentException('Geburtsdatum bitte als TT.MM.JJJJ.');
            $nr = $alt && $alt['quelle'] === 't2med' ? (string)$alt['nummer'] : self::text($p['nummer'] ?? '', 12);
            if ($nr !== '' && !ctype_digit($nr)) throw new \InvalidArgumentException('Patientennummer: nur Ziffern.');
        }
        $db = self::schreiben();
        if ($art === 'patient' && $nr !== '') {
            $st = $db->prepare("SELECT rid FROM patienten WHERE art = 'patient' AND nummer = ? AND rid <> ?");
            $st->execute([$nr, $rid]);
            if ($st->fetchColumn() !== false) throw new \InvalidArgumentException('Die Patientennummer ' . $nr . ' steht schon im Telefonbuch.');
        }
        $vorwahl = self::einstellungen()['ortsvorwahl'];
        $db->beginTransaction();
        if ($alt) {
            $db->prepare('UPDATE patienten SET nummer = ?, vorname = ?, nachname = ?, geburt = ?, suchname = ?, gruppe = ?, notiz = ?, hand = ? WHERE rid = ?')
                ->execute([$nr, $vor, $nach, $geb, self::suchname($vor, $nach), $gruppe, $notiz, $alt['quelle'] === 't2med' ? 1 : (int)$alt['hand'], $rid]);
        } else {
            $db->prepare("INSERT INTO patienten (id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, gruppe, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, 'hand', 0, ?, ?)")
                ->execute(['h:' . bin2hex(random_bytes(8)), $nr, $vor, $nach, $geb, self::suchname($vor, $nach), $art, $gruppe, $notiz]);
            $rid = (int)$db->lastInsertId();
        }
        self::nummernSchreiben($db, $rid, $nummern, $vorwahl);
        $db->commit();
        return $rid;
    }

    public static function entfernen(int $rid): void {
        $db = self::db();
        if (!$db) return;
        $db->beginTransaction();
        $db->prepare('DELETE FROM telefone WHERE rid = ?')->execute([$rid]);
        $db->prepare('DELETE FROM patienten WHERE rid = ?')->execute([$rid]);
        $db->commit();
    }

    // ---- Liste aus T2med einlesen (CSV aus der Patientensuche) ------------------------------------------------------------
    private static function importDatei(): string { return self::ordner() . '/import.csv'; }

    /**
     * CSV aus T2med lesen (Patientensuche → Export): Trennzeichen ; (auch , oder Tab), Textfelder in Anführungszeichen, UTF-8 mit oder
     * ohne BOM (sonst Windows-1252). Gebraucht werden die Spalten Patientennummer, Vorname, Nachname; dazu Geburtsdatum, Namensvorsatz
     * und alle Spalten „Telefon (…)“. Die Nummern bleiben, wie sie in T2med stehen. Verstorbene und Zeilen ohne Patientennummer
     * fallen weg. Liefert zeilen (nach Patientennummer), verstorben, ohne_nummer, doppelt.
     */
    public static function csvLesen(string $bytes): array {
        if (strlen($bytes) > self::IMPORT_MAX) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens 7,5 MB). Bitte die Suche in T2med in zwei Teilen ausgeben.');
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) $bytes = substr($bytes, 3);
        if (str_starts_with($bytes, "PK\x03\x04")) throw new \InvalidArgumentException('Das ist eine Excel-Datei (.xlsx). Bitte in T2med als CSV ausgeben oder in Excel als „CSV UTF-8“ speichern.');
        if (!mb_check_encoding($bytes, 'UTF-8')) $bytes = (string)mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        if (str_contains($bytes, "\0")) throw new \InvalidArgumentException('Die Datei ist keine CSV-Liste.');
        $f = fopen('php://memory', 'w+');
        fwrite($f, $bytes);
        rewind($f);
        $erste = (string)fgets($f);
        rewind($f);
        $trenn = ';';
        foreach ([';', "\t", ','] as $t) if (substr_count($erste, $t) > substr_count($erste, $trenn)) $trenn = $t;
        $kopf = array_map(fn($x) => trim((string)$x), fgetcsv($f, null, $trenn, '"', '') ?: []);
        $spalte = array_flip($kopf);
        foreach (['Patientennummer', 'Vorname', 'Nachname'] as $pflicht) {
            if (!isset($spalte[$pflicht])) throw new \InvalidArgumentException('In der Datei fehlt die Spalte „' . $pflicht . '“. Erwartet wird die Liste aus der Patientensuche von T2med (CSV).');
        }
        $tel = [];
        foreach ($kopf as $i => $name) if (preg_match('/^Telefon\s*\((.+)\)$/u', $name, $m)) $tel[$i] = self::text($m[1], 30);
        if (!$tel) throw new \InvalidArgumentException('In der Datei fehlen die Spalten mit den Telefonnummern („Telefon (Privat)“, „Telefon (Mobil)“ …).');
        $o = ['zeilen' => [], 'verstorben' => 0, 'ohne_nummer' => 0, 'doppelt' => 0];
        $feld = static fn(array $z, string $name): string => isset($spalte[$name]) ? self::text($z[$spalte[$name]] ?? '', 80) : '';
        while (($z = fgetcsv($f, null, $trenn, '"', '')) !== false) {
            if ($z === [null] || $z === []) continue;
            $nr = $feld($z, 'Patientennummer');
            if (!preg_match('/^[0-9]{1,12}$/D', $nr)) { $o['ohne_nummer']++; continue; }
            if ($feld($z, 'Sterbedatum') !== '' || in_array(mb_strtolower($feld($z, 'Verstorben')), ['ja', 'true', '1', 'x', 'j', 'verstorben'], true)) { $o['verstorben']++; continue; }
            $nummern = [];
            foreach ($tel as $i => $art) {
                $n = self::text($z[$i] ?? '', 40);
                if ($n !== '' && preg_match('/[0-9]{3}/', $n)) $nummern[preg_replace('/\D/', '', $n)] ??= ['original' => $n, 'art' => $art];
            }
            if (isset($o['zeilen'][$nr])) $o['doppelt']++;
            $o['zeilen'][$nr] = ['nummer' => $nr, 'vorname' => $feld($z, 'Vorname'), 'nachname' => trim($feld($z, 'Namensvorsatz') . ' ' . $feld($z, 'Nachname')),
                'geburt' => self::datum($feld($z, 'Geburtsdatum')), 'nummern' => array_slice(array_values($nummern), 0, self::MAX_TELEFONE)];
            if (count($o['zeilen']) > self::MAX_PATIENTEN) throw new \InvalidArgumentException('Zu viele Patienten in der Datei.');
        }
        fclose($f);
        if (!$o['zeilen']) throw new \InvalidArgumentException('Die Datei enthält keine Patienten mit Patientennummer.');
        return $o;
    }

    /** Hochgeladene Liste prüfen und bis zur Entscheidung ablegen (0600, höchstens IMPORT_FRIST). Liefert die Zahl der Patienten. */
    public static function importAblegen(string $bytes): int {
        $n = count(self::csvLesen($bytes)['zeilen']);
        $tmp = self::importDatei() . '.neu';
        file_put_contents($tmp, $bytes);
        chmod($tmp, 0600);
        rename($tmp, self::importDatei());
        return $n;
    }

    public static function importAbbrechen(): void { @unlink(self::importDatei()); }

    /** Liegt eine hochgeladene Liste bereit? (Zu alte wird gelöscht.) */
    public static function importOffen(?int $jetzt = null): bool {
        $zeit = @filemtime(self::importDatei());
        if ($zeit === false) return false;
        if ($zeit < ($jetzt ?? time()) - self::IMPORT_FRIST) { self::importAbbrechen(); return false; }
        return true;
    }

    private static function gleich(array $eintrag, array $csv): bool {
        $n = static function (array $l): array { $x = array_map(fn($t) => preg_replace('/\D/', '', $t['original']), $l); sort($x); return $x; };
        return [$eintrag['vorname'], $eintrag['nachname'], $eintrag['geburt']] === [$csv['vorname'], $csv['nachname'], $csv['geburt']] && $n($eintrag['nummern']) === $n($csv['nummern']);
    }

    /**
     * Die abgelegte Liste mit dem Telefonbuch vergleichen und – mit $anwenden – einlesen. Je Patient (Schlüssel: Patientennummer):
     * neu → ergänzen; Fassung aus T2med seit dem letzten Einlesen gleich → nichts (eigene Änderungen bleiben); hier nicht von Hand
     * geändert → aus T2med übernehmen; von Hand geändert und in T2med anders → „abweichend“, es gilt $wahl für alle:
     * t2med = übernehmen, hand = verwerfen (eigene Fassung bleibt), beide = zusammenführen (Name und Geburtsdatum aus T2med, Nummern
     * beider Seiten). Patienten aus T2med, die in der Liste fehlen, bleiben, außer $fehlendeEntfernen. Feste Nummern werden nie berührt.
     * Liefert Zahlen (neu, gleich, geaendert, abweichend, fehlen, verstorben, ohne_nummer, ohne_telefon, unklar) und Beispiele.
     */
    public static function abgleich(bool $anwenden = false, string $wahl = 't2med', bool $fehlendeEntfernen = false): array {
        if (!self::importOffen()) throw new \InvalidArgumentException('Es liegt keine Liste zum Einlesen bereit. Bitte die Datei noch einmal hochladen.');
        if (!in_array($wahl, ['t2med', 'hand', 'beide'], true)) throw new \InvalidArgumentException('Bitte wählen, was mit den abweichenden Einträgen geschehen soll.');
        $csv = self::csvLesen((string)file_get_contents(self::importDatei()));
        $db = self::schreiben();
        $vorwahl = self::einstellungen()['ortsvorwahl'];
        $alt = [];
        foreach ($db->query("SELECT rid, nummer, vorname, nachname, geburt, quelle, hand, t2stand FROM patienten WHERE art = 'patient' AND nummer <> '' ORDER BY rid DESC") as $z) $alt[$z['nummer']] = $z + ['nummern' => []];
        $nachRid = [];
        foreach ($alt as $nr => $z) $nachRid[(int)$z['rid']] = (string)$nr;
        foreach ($db->query("SELECT t.rid, t.original, t.art FROM telefone t JOIN patienten p ON p.rid = t.rid WHERE p.art = 'patient' ORDER BY t.rowid") as $t) {
            if (isset($nachRid[(int)$t['rid']])) $alt[$nachRid[(int)$t['rid']]]['nummern'][] = ['original' => $t['original'], 'art' => $t['art']];
        }
        $o = ['zeilen' => count($csv['zeilen']), 'neu' => 0, 'gleich' => 0, 'geaendert' => 0, 'abweichend' => 0, 'fehlen' => 0, 'verstorben' => $csv['verstorben'], 'ohne_nummer' => $csv['ohne_nummer'],
            'doppelt' => $csv['doppelt'], 'ohne_telefon' => 0, 'unklar' => 0, 'beispiele' => [], 'fehlende' => []];
        if ($anwenden) $db->beginTransaction();
        $neuP = $db->prepare("INSERT INTO patienten (id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, t2stand) VALUES (?, ?, ?, ?, ?, ?, 'patient', 't2med', 0, ?)");
        $aendern = $db->prepare("UPDATE patienten SET vorname = ?, nachname = ?, geburt = ?, suchname = ?, quelle = 't2med', hand = ?, t2stand = ? WHERE rid = ?");
        $merken = $db->prepare("UPDATE patienten SET quelle = 't2med', hand = ?, t2stand = ? WHERE rid = ?");
        foreach ($csv['zeilen'] as $nr => $c) {
            $nr = (string)$nr;
            if (!$c['nummern']) $o['ohne_telefon']++;
            foreach ($c['nummern'] as $t) if (self::schluessel($t['original'], $vorwahl) === null) $o['unklar']++;
            $stand = hash('sha256', (string)json_encode([$c['vorname'], $c['nachname'], $c['geburt'], $c['nummern']]));
            $a = $alt[$nr] ?? null;
            unset($alt[$nr]);
            if ($a === null) {
                $o['neu']++;
                if ($anwenden) {
                    $neuP->execute(['nr:' . $nr, $nr, $c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), $stand]);
                    if ($neuP->rowCount() > 0) self::nummernSchreiben($db, (int)$db->lastInsertId(), $c['nummern'], $vorwahl);
                }
                continue;
            }
            $rid = (int)$a['rid'];
            $eigen = (int)$a['hand'] === 1 || $a['quelle'] === 'hand';
            if (self::gleich($a, $c)) {
                $o['gleich']++;
                if ($anwenden && ($a['t2stand'] !== $stand || $eigen)) $merken->execute([0, $stand, $rid]);
                continue;
            }
            if ($a['t2stand'] === $stand) { $o['gleich']++; continue; }      // T2med unverändert, die eigene Änderung bleibt ohne Rückfrage
            if (!$eigen) {
                $o['geaendert']++;
                if ($anwenden) {
                    $aendern->execute([$c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), 0, $stand, $rid]);
                    self::nummernSchreiben($db, $rid, $c['nummern'], $vorwahl);
                }
                continue;
            }
            $o['abweichend']++;
            if (count($o['beispiele']) < 50) $o['beispiele'][] = ['rid' => $rid, 'nummer' => $nr, 'hier' => ['vorname' => $a['vorname'], 'nachname' => $a['nachname'], 'geburt' => $a['geburt'], 'telefone' => array_column($a['nummern'], 'original')],
                't2med' => ['vorname' => $c['vorname'], 'nachname' => $c['nachname'], 'geburt' => $c['geburt'], 'telefone' => array_column($c['nummern'], 'original')]];
            if (!$anwenden) continue;
            if ($wahl === 'hand') { $merken->execute([1, $stand, $rid]); continue; }
            $nummern = $c['nummern'];
            if ($wahl === 'beide') {
                $da = array_map(fn($t) => preg_replace('/\D/', '', $t['original']), $nummern);
                foreach ($a['nummern'] as $t) if (!in_array(preg_replace('/\D/', '', $t['original']), $da, true)) $nummern[] = $t;
                $nummern = array_slice($nummern, 0, self::MAX_TELEFONE);
            }
            $aendern->execute([$c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), $wahl === 'beide' && count($nummern) > count($c['nummern']) ? 1 : 0, $stand, $rid]);
            self::nummernSchreiben($db, $rid, $nummern, $vorwahl);
        }
        // Übrig: stehen im Telefonbuch, fehlen in der Liste. Von Hand angelegte Patienten bleiben immer.
        foreach ($alt as $nr => $a) {
            if ($a['quelle'] !== 't2med') continue;
            $o['fehlen']++;
            if (count($o['fehlende']) < 50) $o['fehlende'][] = ['nummer' => (string)$nr, 'vorname' => $a['vorname'], 'nachname' => $a['nachname']];
            if ($anwenden && $fehlendeEntfernen) {
                $db->prepare('DELETE FROM telefone WHERE rid = ?')->execute([(int)$a['rid']]);
                $db->prepare('DELETE FROM patienten WHERE rid = ?')->execute([(int)$a['rid']]);
            }
        }
        if ($anwenden) {
            $db->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['stand', (string)time()]);
            $db->commit();
            self::importAbbrechen();
        }
        return $o;
    }

    /** Anzeigename „Nachname, Vorname“. */
    public static function name(array $p): string {
        return trim($p['nachname'] . ($p['vorname'] !== '' ? ', ' . $p['vorname'] : ''), ', ') ?: 'Patient';
    }
}
