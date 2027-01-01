<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * „Unterwegs“: Hausbesuche ohne Netz am eigenen Handy (Adresse /unterwegs/, eigene kleine Web-App in core/public/unterwegs).
 *
 * Ein Handy wird gekoppelt, nicht angemeldet. Es hat zwei Zugänge: Der Lesezugang holt die Tour von heute und liegt am Handy nur hinter dem Code der Person. Der
 * Abgabezugang kann nur versiegelte Umschläge abgeben und geht deshalb auch nach einer Sperre; was dann kommt, ändert in der Praxis nichts von selbst.
 * Umschläge öffnet nur die Praxis: einmaliges P-256-Paar → ECDH → HKDF-SHA-256 → AES-256-GCM.
 *
 * unterwegs.sqlite (0600) enthält Geräte, Kopplungscodes und Touren – nur Kennungen, keine Namen von Patienten – und gehört nicht in die Sicherung: Sonst wäre nach dem
 * Zurückspielen ein gesperrtes Handy wieder frei. Der Schalter unterwegs.an ist ab Werk aus. Protokoll: gekoppelt, gesperrt, Anzahl geholt, Anzahl abgegeben.
 */
final class Unterwegs {
    public const PFAD = '/unterwegs/';
    public const RECHT = 'unterwegs';
    public const FORMAT = 1;
    public const KOERPER_MAX = 921600;            // 900 KB; nginx nimmt an dieser Stelle höchstens 1 MB
    public const KOPPELN_SEKUNDEN = 600;
    public const VERSUCHE = 5;
    public const HANDYS_MAX = 3;                  // je Person
    public const TOUR_MAX = 25;
    public const TOUR_SEKUNDEN = 86400;
    public const AUSDRUCKE_MAX = 20 * 1024 * 1024;          // Seitenbilder je Tour
    public const KONTAKT_TAGE = 30;               // ohne Kontakt erlischt der Lesezugang
    private const UMSCHLAG_MAX = 60000;           // Zeichen je Umschlag
    private const JE_TAG = 200;                   // neue Berichte je Handy und Tag
    private const FASSUNG = 2;                    // 2 = Ausdrucke je Tour (touren.drucke)
    private const ZEICHEN = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';          // ohne Verwechsler (I, L, O, 0, 1)
    public const INFO = 'praxisherz-unterwegs-v1';
    /** Dateien der Hülle: feste Liste, nie ein Pfad aus der Anfrage. */
    private const HUELLE = ['' => ['index.html', 'text/html; charset=utf-8'], 'app.js' => ['app.js', 'text/javascript; charset=utf-8'], 'app.css' => ['app.css', 'text/css; charset=utf-8'], 'sw.js' => ['sw.js', 'text/javascript; charset=utf-8'],
        'manifest.webmanifest' => ['manifest.webmanifest', 'application/manifest+json; charset=utf-8'], 'symbol-180.png' => ['symbol-180.png', 'image/png'], 'symbol-512.png' => ['symbol-512.png', 'image/png']];
    private const CSP = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; manifest-src 'self'; worker-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'; "
        . "require-trusted-types-for 'script'; trusted-types unterwegs";

    private \PDO $pdo;
    private ?array $paar = null;

    public function __construct(private Database $db, private Users $users, private AuditLog $audit) {
        $datei = self::datei($db);
        $neu = !is_file($datei);
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        if ((int)$this->pdo->query('PRAGMA user_version')->fetchColumn() < self::FASSUNG) $this->sperre(function (): void {
            $da = (int)$this->eins('PRAGMA user_version');
            if ($da < 1) {
                $this->pdo->exec("CREATE TABLE geraete (id TEXT PRIMARY KEY, benutzer INTEGER NOT NULL, name TEXT NOT NULL, lesen TEXT NOT NULL, abgabe TEXT NOT NULL, seit INTEGER NOT NULL, zuletzt INTEGER NOT NULL,
                    stand TEXT NOT NULL DEFAULT 'aktiv', gesperrt INTEGER NOT NULL DEFAULT 0, unlesbar INTEGER NOT NULL DEFAULT 0)");
                $this->pdo->exec('CREATE TABLE kopplung (benutzer INTEGER PRIMARY KEY, kennung TEXT NOT NULL UNIQUE, pruefwert TEXT NOT NULL, bis INTEGER NOT NULL, versuche INTEGER NOT NULL DEFAULT 0)');
                $this->pdo->exec("CREATE TABLE touren (id TEXT PRIMARY KEY, geraet TEXT NOT NULL, besuche TEXT NOT NULL, geholt INTEGER NOT NULL, ablauf INTEGER NOT NULL, stand TEXT NOT NULL DEFAULT 'offen')");
                $this->pdo->exec('CREATE INDEX touren_geraet ON touren (geraet, stand)');
            }
            // Mitgegebene Ausdrucke: {Besuch: {rid, l: [[Kennung, Art, dabei]]}}; '' = diese Tour hat keine bekommen dürfen
            if ($da < 2) $this->pdo->exec("ALTER TABLE touren ADD COLUMN drucke TEXT NOT NULL DEFAULT ''");
            $this->pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
        });
    }

    private static function datei(Database $db): string { return $db->directory . '/unterwegs.sqlite'; }

    /** Datei nur ansehen, nie anlegen; null = gibt es (noch) nicht. */
    private static function nurOeffnen(Database $db): ?\PDO {
        if (!is_file(self::datei($db))) return null;
        $pdo = new \PDO('sqlite:' . self::datei($db), null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout=5000');
        return (int)$pdo->query('PRAGMA user_version')->fetchColumn() > 0 ? $pdo : null;
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function eins(string $sql, array $werte = []): mixed { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchColumn(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    // ---- Schalter und Einstellungen -------------------------------------------------------------------------------------------

    public static function an(Database $db): bool { return $db->setting('unterwegs.an') === '1'; }
    /** Gab es je ein Handy? Dann bleiben Hülle und Abgabe erreichbar, auch wenn die Funktion inzwischen aus ist. */
    public static function bekannt(Database $db): bool { return (int)self::nurOeffnen($db)?->query('SELECT COUNT(*) FROM geraete')->fetchColumn() > 0; }
    /** Ausdrucke aus T2med (Besuchsdruck) mitnehmen? Ab Werk ja, abschaltbar. */
    public static function mitAusdrucken(Database $db): bool { return $db->setting('unterwegs.ausdrucke') !== '0'; }
    public static function ausdruckeSchalten(Database $db, bool $an): void { $db->store('unterwegs.ausdrucke', $an ? '1' : '0'); }

    public static function einheit(Database $db): string { return $db->setting('unterwegs.einheit') === 'mmol/l' ? 'mmol/l' : 'mg/dl'; }

    /** Ein- oder ausschalten; ausschalten sperrt alle Handys. */
    public function schalten(bool $an, string $einheit, string $wer): void {
        $this->db->store('unterwegs.einheit', $einheit === 'mmol/l' ? 'mmol/l' : 'mg/dl');
        if ($an === self::an($this->db)) return;
        $this->db->store('unterwegs.an', $an ? '1' : '0');
        $this->audit->write($wer, $an ? 'unterwegs-an' : 'unterwegs-aus');
        if (!$an) $this->alleSperren($wer);
    }

    // ---- Hülle ----------------------------------------------------------------------------------------------------------------

    /** Datei der Web-App; null = gibt es nicht. Der Service Worker trägt den Prüfwert aller Dateien: Jede Änderung ist eine neue Fassung. */
    public static function huelle(string $name): ?Response {
        if (!isset(self::HUELLE[$name])) return null;
        $ordner = dirname(__DIR__) . '/public/unterwegs/';
        $text = (string)file_get_contents($ordner . self::HUELLE[$name][0]);
        if ($name === 'sw.js') {
            $summe = '';
            foreach (self::HUELLE as [$datei]) $summe .= hash_file('sha256', $ordner . $datei);
            $text = str_replace('__FASSUNG__', substr(hash('sha256', $summe), 0, 16), $text);
        }
        return new Response(200, $text, [['Content-Type', self::HUELLE[$name][1]], ['Content-Security-Policy', self::CSP], ['Cache-Control', 'no-cache']]);
    }

    // ---- Rechte ---------------------------------------------------------------------------------------------------------------

    /** Darf diese Person Besuche mitnehmen? Aktives Konto und beide Rechte. */
    private function person(int $uid): ?array {
        $u = $this->users->find($uid);
        if (!$u || (int)$u['active'] !== 1) return null;
        $r = $this->users->basisRechte($uid);
        return in_array(self::RECHT, $r, true) && in_array('hausbesuche', $r, true) ? $u : null;
    }

    private static function anzeige(?array $u): string { return $u ? ((string)$u['display'] !== '' ? (string)$u['display'] : (string)$u['login']) : 'gelöschtes Konto'; }

    // ---- Schlüssel der Praxis -------------------------------------------------------------------------------------------------

    /** @return array{offen:string, geheim:string} öffentlicher Punkt (65 Byte) und geheimer Schlüssel (PEM); entsteht beim ersten Gebrauch, geheimer Teil verschlüsselt in den Einstellungen */
    private function schluessel(): array {
        return $this->paar ??= $this->db->transaction(function (): array {
            $d = json_decode((string)$this->db->setting('unterwegs.schluessel'), true);
            if (is_array($d) && is_string($d['offen'] ?? null) && is_string($d['geheim'] ?? null)) return ['offen' => (string)base64_decode($d['offen'], true), 'geheim' => $this->users->secrets()->decrypt($d['geheim'], 'unterwegs-schluessel')];
            $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            if (!$k || !openssl_pkey_export($k, $pem)) throw new Problem('Der Schlüssel der Praxis lässt sich nicht erzeugen.', 500);
            $ec = openssl_pkey_get_details($k)['ec'];
            $offen = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
            $this->db->store('unterwegs.schluessel', (string)json_encode(['offen' => base64_encode($offen), 'geheim' => $this->users->secrets()->encrypt($pem, 'unterwegs-schluessel')]));
            return ['offen' => $offen, 'geheim' => $pem];
        });
    }

    private static function b64(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
    private static function unb64(mixed $t, int $max = self::UMSCHLAG_MAX): string { return is_string($t) && strlen($t) <= $max && preg_match('/^[A-Za-z0-9_-]+$/D', $t) ? (string)base64_decode(strtr($t, '-_', '+/'), true) : ''; }

    /** Umschlag eines Handys öffnen; '' = passt nicht zu diesem Schlüssel, diesem Handy, diesem Bericht oder diesem n. */
    private function oeffnen(array $u, string $geraet): string {
        $epk = self::unb64($u['epk'] ?? null, 100); $iv = self::unb64($u['iv'] ?? null, 20); $ct = self::unb64($u['ct'] ?? null);
        if (strlen($epk) !== 65 || $epk[0] !== "\x04" || strlen($iv) !== 12 || strlen($ct) < 17) return '';
        $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $epk), 64, "\n") . "-----END PUBLIC KEY-----\n");
        $z = $peer ? openssl_pkey_derive($peer, openssl_pkey_get_private($this->schluessel()['geheim']), 32) : false;
        while (openssl_error_string() !== false) { /* Fehlerliste leeren: gehört nicht ins Protokoll */ }
        if ($z === false) return '';
        return (string)openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', hash_hkdf('sha256', $z, 32, self::INFO, $epk), OPENSSL_RAW_DATA, $iv, substr($ct, -16), self::INFO . '|' . $geraet . '|' . $u['bericht'] . '|' . $u['n']);
    }

    // ---- Koppeln und sperren --------------------------------------------------------------------------------------------------

    /** Neuer Kopplungscode für diese Person; ein früherer gilt nicht mehr. @return string „ABCDE-FGHJK“ */
    public function codeFuer(int $uid, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!self::an($this->db)) throw new \InvalidArgumentException('„Unterwegs“ ist ausgeschaltet.');
        if (!$this->person($uid)) throw new \InvalidArgumentException('Dafür fehlt das Recht „Hausbesuche aufs eigene Handy mitnehmen“ (Einrichtung → Benutzer und Gruppen).');
        if ((int)$this->eins("SELECT COUNT(*) FROM geraete WHERE benutzer = CAST(? AS INTEGER) AND stand = 'aktiv'", [$uid]) >= self::HANDYS_MAX) throw new \InvalidArgumentException('Höchstens ' . self::HANDYS_MAX . ' Handys je Person. Bitte zuerst eines sperren.');
        $code = '';
        for ($i = 0; $i < 10; $i++) $code .= self::ZEICHEN[random_int(0, strlen(self::ZEICHEN) - 1)];
        // Die ersten drei Zeichen sagen nur, welcher Code gemeint ist (damit falsche Versuche gegen ihn zählen), geheim sind die sieben danach
        $this->sperre(function () use ($uid, $code, $jetzt): void {
            $this->tun('DELETE FROM kopplung WHERE benutzer = CAST(? AS INTEGER) OR kennung = ? OR bis < CAST(? AS INTEGER)', [$uid, substr($code, 0, 3), $jetzt]);
            $this->tun('INSERT INTO kopplung (benutzer, kennung, pruefwert, bis) VALUES (?, ?, ?, ?)', [$uid, substr($code, 0, 3), $this->pruefwert($code), $jetzt + self::KOPPELN_SEKUNDEN]);
        });
        return substr($code, 0, 5) . '-' . substr($code, 5);
    }

    private function pruefwert(string $wert): string { return $this->users->secrets()->mac($wert, 'unterwegs-zugang'); }

    /** Handy koppeln. @return array Antwort für das Handy oder null = Code falsch, verbraucht oder abgelaufen */
    private function koppeln(string $eingabe, string $agent, int $jetzt): ?array {
        $code = (string)preg_replace('/[^A-Z0-9]/', '', strtoupper($eingabe));
        $uid = $this->sperre(function () use ($code, $jetzt): int {
            $k = $this->alle('SELECT * FROM kopplung WHERE kennung = ? AND bis >= CAST(? AS INTEGER)', [substr($code, 0, 3), $jetzt])[0] ?? null;
            if (!$k) return 0;
            if (strlen($code) === 10 && hash_equals((string)$k['pruefwert'], $this->pruefwert($code))) { $this->tun('DELETE FROM kopplung WHERE benutzer = CAST(? AS INTEGER)', [(int)$k['benutzer']]); return (int)$k['benutzer']; }
            if ((int)$k['versuche'] + 1 >= self::VERSUCHE) $this->tun('DELETE FROM kopplung WHERE benutzer = CAST(? AS INTEGER)', [(int)$k['benutzer']]);
            else $this->tun('UPDATE kopplung SET versuche = versuche + 1 WHERE benutzer = CAST(? AS INTEGER)', [(int)$k['benutzer']]);
            return 0;
        });
        $u = $uid > 0 ? $this->person($uid) : null;
        if (!$u) return null;
        $id = bin2hex(random_bytes(16)); $lesen = self::b64(random_bytes(32)); $abgabe = self::b64(random_bytes(32));
        $name = match (true) { str_contains($agent, 'iPhone') => 'iPhone', str_contains($agent, 'iPad') => 'iPad', str_contains($agent, 'Android') => 'Android-Handy', default => 'Handy' };
        $this->tun('INSERT INTO geraete (id, benutzer, name, lesen, abgabe, seit, zuletzt) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $uid, $name, $this->pruefwert($lesen), $this->pruefwert($abgabe), $jetzt, $jetzt]);
        $this->audit->write((string)$u['login'], 'handy-gekoppelt', $name);
        return ['geraet' => $id, 'lesen' => $lesen, 'abgabe' => $abgabe, 'schluessel' => self::b64($this->schluessel()['offen'])];
    }

    /** Ein Handy sperren; $uid > 0: nur ein eigenes. */
    public function sperren(string $id, string $wer, int $uid = 0): void {
        if ($this->tun("UPDATE geraete SET stand = 'gesperrt', gesperrt = ? WHERE id = ? AND stand = 'aktiv'" . ($uid > 0 ? ' AND benutzer = CAST(? AS INTEGER)' : ''), [time(), $id, ...($uid > 0 ? [$uid] : [])]) === 0) return;
        $this->audit->write($wer, 'handy-gesperrt');
    }

    public function alleSperren(string $wer): void {
        $this->tun('DELETE FROM kopplung');
        foreach ($this->alle("SELECT id FROM geraete WHERE stand = 'aktiv'") as $g) $this->sperren((string)$g['id'], $wer);
    }

    /** Passwort geändert, Konto gesperrt oder gelöscht: Handys der Person mitsperren. Ohne die Datei geschieht nichts. */
    public static function personSperren(Database $db, int $uid): void {
        if (!($pdo = self::nurOeffnen($db))) return;
        $pdo->prepare('DELETE FROM kopplung WHERE benutzer = CAST(? AS INTEGER)')->execute([$uid]);
        $pdo->prepare("UPDATE geraete SET stand = 'gesperrt', gesperrt = CAST(? AS INTEGER) WHERE benutzer = CAST(? AS INTEGER) AND stand = 'aktiv'")->execute([time(), $uid]);
    }

    // ---- Schnittstelle fürs Handy ---------------------------------------------------------------------------------------------

    private static function antwort(array $d, int $status = 200): Response { return Response::json(['format' => self::FORMAT, 'zeit' => time()] + $d, $status); }
    private static function fehler(string $text, int $status, array $dazu = []): Response { return self::antwort($dazu + ['error' => $text], $status); }

    /**
     * POST /unterwegs/api/<was>. Antwort immer JSON mit format und zeit; Fehler nie mit Patientendaten. $bremse zählt falsche Kopplungscodes je Anschluss.
     * $h und $liste = Hausbesuche und Kontaktliste der Praxis (Liste nur für Personen mit dem Recht auf das Verzeichnis, sonst null).
     */
    public function api(string $was, Request $r, Throttle $bremse, Hausbesuche $h, ?Kontaktliste $liste): Response {
        try {
            if (!in_array($was, ['koppeln', 'auswahl', 'tour', 'seite', 'abgeben'], true)) return self::fehler('Gibt es nicht.', 404);
            if (strlen($r->body) > self::KOERPER_MAX) return self::fehler('Zu groß.', 413);
            $in = json_decode($r->body, true, 32);
            if (!is_array($in) || ($in['format'] ?? null) !== self::FORMAT) return self::fehler('Die App ist älter oder neuer als Praxisherz. Bitte einmal in der Praxis öffnen.', 400);
            if ($was === 'koppeln') {
                if (!self::an($this->db)) return self::fehler('„Unterwegs“ ist ausgeschaltet.', 404);
                if (filter_var(trim((string)preg_replace('/:\d+$/', '', $r->header('host')), '[]'), FILTER_VALIDATE_IP)) return self::fehler('Bitte über den Namen öffnen, nicht über die Zahlenadresse.', 409);
                $bremse->check('unterwegs-koppeln');
                $o = $this->koppeln(is_string($in['code'] ?? null) ? mb_substr($in['code'], 0, 40) : '', $r->header('user-agent'), time());
                if ($o === null) { $bremse->fail('unterwegs-koppeln', self::VERSUCHE); return self::fehler('Der Code stimmt nicht oder ist abgelaufen. In Praxisherz einen neuen anzeigen lassen.', 403); }
                $bremse->clear('unterwegs-koppeln');
                return self::antwort($o);
            }
            $g = $this->geraet($r->header('authorization'), $was === 'abgeben' ? 'abgabe' : 'lesen');
            if (!$g) return self::fehler('Dieses Handy ist nicht gekoppelt.', 401, ['stand' => 'unbekannt']);
            return $was === 'abgeben' ? $this->abgeben($g, $in, $h, $liste) : $this->lesen($g, $was, $in, $h, $liste);
        } catch (Problem $e) { return self::fehler($e->getMessage(), $e->http); }
    }

    /** Gerät zum Zugang „Bearer <Gerät>.<Zugang>“, mit person (null = darf nicht mehr); null = unbekannt. */
    private function geraet(string $kopf, string $art): ?array {
        if (!preg_match('/^Bearer ([0-9a-f]{32})\.([A-Za-z0-9_-]{43})$/D', $kopf, $m)) return null;
        $g = $this->alle('SELECT * FROM geraete WHERE id = ?', [$m[1]])[0] ?? null;
        if (!$g || !hash_equals((string)$g[$art], $this->pruefwert($m[2]))) return null;
        $u = $this->person((int)$g['benutzer']);
        // Konto oder Recht weg, Funktion aus, zu lange nicht gemeldet: für das Handy dasselbe wie gesperrt
        if ($g['stand'] === 'aktiv' && (!$u || !self::an($this->db) || (int)$g['zuletzt'] < time() - self::KONTAKT_TAGE * 86400)) { $this->sperren((string)$g['id'], (string)($u['login'] ?? '')); $g['stand'] = 'gesperrt'; }
        $this->tun('UPDATE geraete SET zuletzt = ? WHERE id = ?', [time(), $g['id']]);
        return $g + ['person' => $u ?? $this->users->find((int)$g['benutzer'])];
    }

    /** Auswahl für heute bzw. die gewählte Tour. */
    private function lesen(array $g, string $was, array $in, Hausbesuche $h, ?Kontaktliste $liste): Response {
        if ($g['stand'] !== 'aktiv') return self::fehler('Dieses Handy ist gesperrt.', 403, ['stand' => 'gesperrt']);
        if ($was === 'seite') return $this->seite($g, $in, $h);
        $heute = $h->uebersicht()['heute'];
        if ($was === 'auswahl') {
            $o = [];
            foreach ($heute as $ort) foreach ($ort['besuche'] as $b) $o[] = ['id' => (int)$b['id'], 'name' => (string)$b['name'], 'geb' => (string)$b['e']['geburt'], 'ort' => (string)$ort['name'], 'dringend' => (int)$b['dringend'] > 0];
            return self::antwort(['stand' => 'aktiv', 'hoechstens' => self::TOUR_MAX, 'besuche' => $o]);
        }
        $ids = array_values(array_unique(array_filter(is_array($in['besuche'] ?? null) ? $in['besuche'] : [], 'is_int')));
        if (!$ids) return self::fehler('Bitte mindestens einen Besuch wählen.', 422);
        if (count($ids) > self::TOUR_MAX) return self::fehler('Höchstens ' . self::TOUR_MAX . ' Besuche auf einmal.', 422);
        $verzeichnis = in_array('patienten', $this->users->basisRechte((int)$g['benutzer']), true);
        $jetzt = time();
        $o = [];
        foreach ($heute as $i => $ort) foreach ($ort['besuche'] as $b) if (in_array((int)$b['id'], $ids, true)) $o[] = $this->fuersHandy($b, $ort, $i, $verzeichnis ? $liste : null, $h->entfernung());
        if (!$o) return self::fehler('Diese Besuche stehen nicht mehr bei heute. Bitte neu wählen.', 409);
        $darf = $this->darfAusdrucke((int)$g['benutzer']);
        $drucke = $darf ? $this->drucke(array_column($o, 'rid'), $h) : [];
        $merk = [];
        foreach ($o as $i => $b) {
            $o[$i]['drucke'] = $l = $drucke[$b['rid']] ?? [];
            $merk[$b['id']] = ['rid' => $b['rid'], 'l' => array_map(static fn(array $x): array => [$x['k'], $x['art'], $x['mit']], $l)];
        }
        $gibt = Besuchsdruck::drucker() || array_filter($drucke);          // ohne den Drucker sagt das Handy dazu nichts
        $tour = ['id' => bin2hex(random_bytes(16)), 'geholt' => $jetzt, 'ablauf' => $jetzt + self::TOUR_SEKUNDEN];
        $this->sperre(function () use ($g, $tour, $o, $darf, $merk): void {
            $this->tun("UPDATE touren SET stand = 'zurueck' WHERE geraet = ? AND stand = 'offen'", [$g['id']]);
            $this->tun('INSERT INTO touren (id, geraet, besuche, geholt, ablauf, drucke) VALUES (?, ?, ?, ?, ?, ?)', [$tour['id'], $g['id'], json_encode(array_column($o, 'id')), $tour['geholt'], $tour['ablauf'], $darf ? json_encode((object)$merk) : '']);
        });
        $this->audit->write((string)$g['person']['login'], 'handy-tour-geholt', (string)count($o));
        return self::antwort(['stand' => 'aktiv', 'tour' => $tour, 'einheit' => self::einheit($this->db), 'bausteine' => $h->bausteine(), 'ausdrucke' => $gibt ? ($darf ? 'mit' : 'nein') : '', 'besuche' => $o]);
    }

    private function darfAusdrucke(int $uid): bool { return self::mitAusdrucken($this->db) && in_array(AkteLesen::RECHT, $this->users->basisRechte($uid), true); }

    /**
     * Ausdrucke aus T2med für die Tour (nur, wenn darfAusdrucke). Hier stehen nur Art, Datum und Seitenzahl; die Bilder holt das Handy danach einzeln (seite).
     * Zusammen höchstens AUSDRUCKE_MAX: zuerst alle Medikationspläne, dann Impflisten, dann der Rest; was nicht passt, steht mit „mit: false“ da, mit „fehlt“, wenn ein Bild fehlt. @return array<int, list<array>>
     */
    private function drucke(array $rids, Hausbesuche $h): array {
        $d = $h->drucke($this->users->secrets());
        $alle = $d->geltende($rids);
        $platz = self::AUSDRUCKE_MAX;
        $mit = $fehlt = [];
        foreach (array_keys(Besuchsdruck::ARTEN) as $art) foreach ($alle as $l) foreach ($l as $z) if ($z['art'] === $art) {
            if ($d->ansehbar($z) !== (int)$z['seiten']) $fehlt[$z['kennung']] = true;
            elseif ((int)$z['groesse'] <= $platz) { $platz -= (int)$z['groesse']; $mit[$z['kennung']] = true; }
        }
        return array_map(static fn(array $l): array => array_map(static fn(array $z): array => ['k' => $z['kennung'], 'art' => $z['art'], 'vom' => (int)$z['gedruckt'], 'laut' => $z['laut'], 'alt' => Besuchsdruck::alt($z), 'seiten' => (int)$z['seiten'], 'mit' => isset($mit[$z['kennung']])] + (isset($fehlt[$z['kennung']]) ? ['fehlt' => true] : []), $l), $alle);
    }

    /**
     * Beim Abgleich: Welche mitgegebenen Ausdrucke gelten nicht mehr? weg = gelöst, umgehängt, gelöscht oder Recht entzogen: Das Handy löscht sie sofort, sonst stünde dort weiter ein
     * fremder Plan beim falschen Patienten. anders = neuer gedruckt oder andere Art: bleibt, mit Hinweis. $bestaetigt = hat das Handy gelöscht. null = nichts zu sagen.
     */
    private function druckeStand(array $g, mixed $tour, mixed $bestaetigt, Hausbesuche $h): ?array {
        $t = is_string($tour) && $tour !== '' ? ($this->alle("SELECT id, drucke FROM touren WHERE id = ? AND geraet = ? AND stand = 'offen' AND drucke <> ''", [$tour, $g['id']])[0] ?? null) : null;
        if (!$t) return null;
        $merk = (array)json_decode((string)$t['drucke'], true);
        if (is_array($bestaetigt) && $bestaetigt) {
            foreach ($merk as $b => $x) $merk[$b]['l'] = array_values(array_filter($x['l'], static fn(array $d): bool => !in_array($d[0], $bestaetigt, true)));
            $this->tun('UPDATE touren SET drucke = ? WHERE id = ?', [json_encode((object)$merk), $t['id']]);
        }
        $darf = $this->darfAusdrucke((int)$g['benutzer']);
        $d = $h->drucke($this->users->secrets());
        $o = ['tour' => $t['id'], 'weg' => [], 'anders' => []];
        foreach ($merk as $x) foreach ($x['l'] as [$k, $art, $mit]) if ($mit) {
            $z = $darf ? $d->eins($k) : null;
            if (!$z || (int)$z['rid'] !== $x['rid']) $o['weg'][] = $k; elseif ((int)$z['ersetzt'] > 0 || $z['art'] !== $art) $o['anders'][] = $k;
        }
        return $o;
    }

    /** Offene Touren, die das Handy noch nicht selbst gelöscht hat (24 Stunden), mit ihren Ausdrucken. @return list<array{wer:string, drucke:array}> */
    private function druckTouren(): array {
        $o = [];
        foreach ($this->alle("SELECT t.drucke, g.benutzer FROM touren t JOIN geraete g ON g.id = t.geraet WHERE t.stand = 'offen' AND g.stand <> 'leer' AND t.drucke <> '' AND t.ablauf > CAST(? AS INTEGER) ORDER BY t.geholt", [time()]) as $t)
            $o[] = ['wer' => self::anzeige($this->users->find((int)$t['benutzer'])), 'drucke' => (array)json_decode((string)$t['drucke'], true)];
        return $o;
    }

    /** Stimmen die Ausdrucke dieses Besuchs auf den Handys noch? falsch = dort steht etwas, das hier gelöst oder gelöscht ist; alt = hier gibt es Neueres. @return array{falsch:list<string>, alt:list<string>} Personen */
    public function druckHinweis(int $besuch, Besuchsdruck $d): array {
        $o = ['falsch' => [], 'alt' => []];
        foreach ($this->druckTouren() as $t) if ($x = $t['drucke'][$besuch] ?? null) {
            foreach ($x['l'] as [$k, , $mit]) if ($mit && (int)($d->eins($k)['rid'] ?? 0) !== $x['rid']) { $o['falsch'][] = $t['wer']; continue 2; }
            $da = array_map(static fn(array $l): string => $l[0] . $l[1], $x['l']); $soll = array_map(static fn(array $l): string => $l[0]['kennung'] . $l[0]['art'], $d->gueltig($x['rid']));
            if (array_diff($soll, $da) || array_diff($da, $soll)) $o['alt'][] = $t['wer'];
        }
        return array_map(static fn(array $l): array => array_values(array_unique($l)), $o);
    }

    /** Wer hat gerade genau diesen Ausdruck auf dem Handy? @return list<string> */
    public function mitDruck(string $kennung): array {
        $o = [];
        foreach ($this->druckTouren() as $t) foreach ($t['drucke'] as $x) foreach ($x['l'] as [$k, , $mit]) if ($mit && $k === $kennung) $o[$t['wer']] = true;
        return array_map('strval', array_keys($o));
    }

    /** Ein Seitenbild für die offene Tour dieses Handys. Jede Bedingung wird neu geprüft; passt eine nicht, heißt es ohne Einzelheiten „gibt es nicht“. */
    private function seite(array $g, array $in, Hausbesuche $h): Response {
        $nein = self::fehler('Diesen Ausdruck gibt es nicht mehr.', 404, ['stand' => 'aktiv']);
        $k = is_string($in['k'] ?? null) ? $in['k'] : ''; $n = is_int($in['seite'] ?? null) ? $in['seite'] : 0;
        if (!is_string($in['tour'] ?? null) || !$this->darfAusdrucke((int)$g['benutzer'])) return $nein;
        $t = $this->alle("SELECT besuche FROM touren WHERE id = ? AND geraet = ? AND stand = 'offen' AND ablauf > CAST(? AS INTEGER)", [$in['tour'], $g['id'], time()])[0] ?? null;
        $d = $h->drucke($this->users->secrets());
        $z = $t ? $d->eins($k) : null;
        if (!$z || (int)$z['ersetzt'] > 0 || $n < 1 || $n > (int)$z['seiten'] || !in_array((int)$z['rid'], $h->ridsVon((array)json_decode((string)$t['besuche'], true)), true)) return $nein;
        $b = $d->bild($k, $n);
        return $b === null ? $nein : self::antwort(['stand' => 'aktiv', 'k' => $k, 'seite' => $n, 'bild' => self::b64($b)]);
    }

    /** Ein Besuch, so wie ihn das Handy bekommt: nur, was unterwegs gebraucht wird. Nie Patientennummer, Versicherung, E-Mail, Angehörige, frühere Besuche, palliativ, Diagnosen, Ziffern oder Dokumente aus dem Posteingang; Ausdrucke aus T2med (drucke) nur mit dem Recht „Akte“. */
    private function fuersHandy(array $b, array $ort, int $platz, ?Kontaktliste $liste, Entfernung $entfernung): array {
        $vorwahl = Verzeichnis::einstellungen()['ortsvorwahl'];
        $w = $b['wohnt'];
        // Weg zur Tür und Entfernung, nur zum Ansehen; fehlt sie, fragt das Handy niemanden
        $tuer = ['stock' => (string)$b['platz']['stock'], 'tuer' => Besuchsdaten::tuerText((string)$b['platz']['tuer']), 'klingel' => (string)$b['platz']['klingel'], 'weg' => (string)$b['platz']['weg']];
        // Nur die Kilometer: Zone und Stufe sind Ziffern und verrieten die Art der Versicherung
        $f = $entfernung->fuer((string)$b['anschrift'], false);
        $weit = $f['m'] !== null ? Entfernung::km($f['m']) . ' Luftlinie' . ($f['ungefaehr'] || $f['umzug'] ? ' (bitte prüfen)' : '') : '';
        $rufe = [];
        foreach (array_slice($b['rufe'], 0, 6) as $r) {
            $ganz = Verzeichnis::schluessel((string)$r['nummer'], $vorwahl);
            $rufe[] = ['art' => (string)$r['art'], 'nummer' => (string)$r['nummer'], 'wahl' => $ganz !== null ? Verzeichnis::anzeige($ganz) : (string)preg_replace('/(?!^\+)\D/', '', trim(str_replace('(0)', '', (string)$r['nummer'])))];
        }
        return ['id' => (int)$b['id'], 'rid' => (int)$b['rid'], 'fassung' => (int)$b['fassung'], 'name' => (string)$b['name'], 'geb' => (string)$b['e']['geburt'],
            'ort' => ['nr' => $platz + 1, 'name' => (string)$ort['name']], 'heim' => $w ? ['name' => (string)$w['heim'], 'bereich' => (string)$w['bereich'], 'zimmer' => (string)preg_replace('/^zi(mmer|\.)?\s*/iu', '', (string)$w['zimmer'])] : null,
            'anschrift' => (string)$b['anschrift'], 'karte' => (string)$b['karte'], 'rufe' => $rufe, 'dringend' => (int)$b['dringend'] > 0, 'grund' => (string)$b['grund'], 'mitnehmen' => array_values($b['mitnehmen']), 'danach' => (string)$b['danach'],
            'liste' => array_map(static fn(array $p): array => ['id' => (int)$p['id'], 'text' => (string)$p['text'], 'woher' => (string)$p['woher']], $liste?->punkte((int)$b['rid'], [], true) ?? []),
            'platz' => implode('', $tuer) !== '' ? $tuer : null, 'entfernung' => $weit,
            // Anschlussstellen, noch leer (docs/PLAN-HAUSBESUCHE-OFFLINE.md): Ziffern rechnet nur die Praxis, einen Auszug aus der Akte gibt T2med nicht frei
             'ziffern' => [], 'akte' => null];
    }

    /** Umschläge annehmen: quittiert wird erst, was dauerhaft gespeichert ist. Danach meldet das Handy mit „tour“, ob es die Besuche noch hat, und nach einer Sperre mit „leer“, dass alles gelöscht ist. */
    private function abgeben(array $g, array $in, Hausbesuche $h, ?Kontaktliste $liste): Response {
        $gesperrt = $g['stand'] !== 'aktiv';
        $berichte = $h->berichte($this->users->secrets(), in_array('patienten', $this->users->basisRechte((int)$g['benutzer']), true) ? $liste : null);
        $berichte->nachholen($this->geladen(...));
        $ja = $nein = []; $neu = 0;
        foreach (array_slice(is_array($in['umschlaege'] ?? null) ? array_values($in['umschlaege']) : [], 0, self::TOUR_MAX) as $u) {
            if (!is_array($u) || !is_string($u['bericht'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $u['bericht']) || !is_int($u['n'] ?? null) || $u['n'] < 1) { $nein[] = ['bericht' => '', 'n' => 0]; continue; }
            $kurz = ['bericht' => $u['bericht'], 'n' => $u['n']];
            // Nach einer neuen Kopplung kann noch ein Umschlag der alten dabei sein: annehmen, aber ohne Wirkung
            $von = is_string($u['geraet'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $u['geraet']) ? $u['geraet'] : $g['id'];
            $m = Handyberichte::pruefen(json_decode($this->oeffnen($u, $von), true, 16));
            if ($m === null || ++$neu > self::TOUR_MAX || $berichte->anzahl($von, $u['bericht'], time() - 86400, $von !== $g['id']) >= self::JE_TAG) { $nein[] = $kurz; continue; }
            $fremd = $von !== $g['id'];
            if ($berichte->annehmen($u['bericht'], $u['n'], $m, ['id' => $von, 'wer' => $fremd ? $this->frueher($von, $g['person']) : self::anzeige($g['person']), 'von' => $gesperrt || $fremd ? '' : Besuchsdaten::selbst($this->db, (int)$g['benutzer']), 'gesperrt' => $gesperrt || $fremd], $this->geladen($g['id'], $m['tour'], $m['besuch']['id']))) $ja[] = $kurz; else $nein[] = $kurz;
        }
        if (isset($in['umschlaege']) && $in['umschlaege'] !== []) $this->tun('UPDATE geraete SET unlesbar = ? WHERE id = ?', [count($nein), $g['id']]);
        if (($in['tour'] ?? null) === '') $this->tun("UPDATE touren SET stand = 'zurueck' WHERE geraet = ? AND stand = 'offen'", [$g['id']]);
        if (($in['leer'] ?? null) === true && !$nein) $this->tun("UPDATE geraete SET stand = 'leer', gesperrt = CASE WHEN gesperrt = 0 THEN ? ELSE gesperrt END, unlesbar = 0 WHERE id = ?", [time(), $g['id']]);
        if ($ja) $this->audit->write((string)($g['person']['login'] ?? ''), 'handy-abgegeben', (string)count($ja));
        $drucke = $gesperrt ? null : $this->druckeStand($g, $in['tour'] ?? null, $in['druck_weg'] ?? null, $h);
        return self::antwort(['stand' => $gesperrt ? 'gesperrt' : 'aktiv', 'quittung' => $ja, 'fehler' => $nein] + ($drucke ? ['drucke' => $drucke] : []));
    }

    /** Wer hat geschrieben, wenn ein anderes Handy abgibt? Nie die Person, die inzwischen gekoppelt ist: Eine Notiz bekäme sonst den falschen Namen. */
    private function frueher(string $geraet, ?array $abgeber): string {
        $uid = (int)$this->eins('SELECT benutzer FROM geraete WHERE id = ?', [$geraet]);
        return $uid > 0 ? self::anzeige($this->users->find($uid)) : mb_substr('unbekannt, abgegeben von ' . self::anzeige($abgeber), 0, 80);
    }

    /** Wann hat dieses Handy diesen Besuch geladen? 0 = nie. */
    public function geladen(string $geraet, string $tour, int $besuch): int {
        $t = $this->alle('SELECT besuche, geholt FROM touren WHERE id = ? AND geraet = ?', [$tour, $geraet])[0] ?? null;
        return $t && in_array($besuch, (array)json_decode((string)$t['besuche'], true), true) ? (int)$t['geholt'] : 0;
    }

    // ---- Für die Seiten in Praxisherz -----------------------------------------------------------------------------------------

    /** @return list<array> Handys einer Person ($uid) oder aller (0): id, name, wer, seit, zuletzt, stand, unlesbar, tour (null oder [geholt, ablauf, anzahl]) */
    public function handys(int $uid = 0): array {
        $o = [];
        foreach ($this->alle("SELECT * FROM geraete WHERE stand <> 'leer'" . ($uid > 0 ? ' AND benutzer = CAST(? AS INTEGER)' : '') . " ORDER BY stand = 'aktiv' DESC, zuletzt DESC", $uid > 0 ? [$uid] : []) as $g) {
            $t = $this->alle("SELECT * FROM touren WHERE geraet = ? AND stand = 'offen' ORDER BY geholt DESC LIMIT 1", [$g['id']])[0] ?? null;
            $o[] = ['id' => (string)$g['id'], 'name' => (string)$g['name'], 'benutzer' => (int)$g['benutzer'], 'wer' => self::anzeige($this->users->find((int)$g['benutzer'])), 'seit' => (int)$g['seit'], 'zuletzt' => (int)$g['zuletzt'], 'stand' => (string)$g['stand'],
                'unlesbar' => (int)$g['unlesbar'], 'tour' => $t ? ['geholt' => (int)$t['geholt'], 'ablauf' => (int)$t['ablauf'], 'anzahl' => count((array)json_decode((string)$t['besuche'], true))] : null];
        }
        return $o;
    }

    public function gekoppelt(): int { return (int)$this->eins("SELECT COUNT(*) FROM geraete WHERE stand <> 'leer'"); }

    /** Wer hat diesen Besuch gerade dabei? @return list<array{text:string, fehlt:bool}> */
    public function dabei(int $besuch, ?int $jetzt = null): array {
        $jetzt ??= time();
        $o = [];
        foreach ($this->alle("SELECT t.*, g.benutzer FROM touren t JOIN geraete g ON g.id = t.geraet WHERE t.stand = 'offen' AND g.stand <> 'leer' ORDER BY t.geholt") as $t) if (in_array($besuch, (array)json_decode((string)$t['besuche'], true), true)) {
            $fehlt = (int)$t['ablauf'] < $jetzt;
            $o[] = ['fehlt' => $fehlt, 'text' => 'Unterwegs mit ' . self::anzeige($this->users->find((int)$t['benutzer'])) . ', geladen ' . date(date('Y-m-d', (int)$t['geholt']) === date('Y-m-d', $jetzt) ? 'H:i' : 'd.m. H:i', (int)$t['geholt']) . ($fehlt ? '. Vom Handy noch nichts zurück.' : '')];
        }
        return $o;
    }

    /** Touren, die nach 24 Stunden noch nicht zurück sind: So fällt ein verlorenes Handy auf. */
    public function ueberfaellig(?int $jetzt = null): int { return (int)$this->eins("SELECT COUNT(*) FROM touren t JOIN geraete g ON g.id = t.geraet WHERE t.stand = 'offen' AND g.stand <> 'leer' AND t.ablauf < CAST(? AS INTEGER)", [$jetzt ?? time()]); }

    /** Alte Codes, zurückgemeldete Touren nach der Löschfrist „unterwegs-touren“ (solange bleibt auch ihr Handy in der Liste), leere Handys nach 90 Tagen, nie mehr gemeldete gesperrte nach einem Jahr. */
    public function aufraeumen(?int $jetzt = null): void {
        $jetzt ??= time();
        $this->tun('DELETE FROM kopplung WHERE bis < CAST(? AS INTEGER)', [$jetzt]);
        if (($grenze = (new Fristen($this->db))->grenze('unterwegs-touren', $jetzt)) !== null) $this->tun("DELETE FROM touren WHERE stand <> 'offen' AND geholt < CAST(? AS INTEGER)", [$grenze]);
        $this->tun("DELETE FROM geraete WHERE ((stand = 'leer' AND gesperrt < CAST(? AS INTEGER)) OR (stand = 'gesperrt' AND zuletzt < CAST(? AS INTEGER)))
            AND NOT EXISTS (SELECT 1 FROM touren t WHERE t.geraet = geraete.id AND t.stand <> 'offen')", [$jetzt - 90 * 86400, $jetzt - 365 * 86400]);
        $this->tun('DELETE FROM touren WHERE geraet NOT IN (SELECT id FROM geraete)');
    }
}
