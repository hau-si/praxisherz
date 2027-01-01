<?php
declare(strict_types=1);
namespace Praxisherz\Briefkasten;

final class Fehler extends \RuntimeException {}

/**
 * Briefkasten für Fragebögen (Modul „Fragebogen“ von Praxisherz). Liegt auf einer eigenen Subdomain der Praxis und kennt keine
 * Patientendaten im Klartext:
 *  - Der Praxisserver legt Einladungen ab (Kennung, Ablauf, ggf. Prüfwert des SMS-Codes und den Fragebogen als verschlüsseltes Paket mit dem
 *    öffentlichen Schlüssel für die Antwort; der Schlüssel dazu steht nur im Link hinter „#“ und kommt nie hierher) und holt die Antworten ab (POST /v1/abgleich, HMAC-unterschrieben, ausgehend vom Praxisserver).
 *  - Der Browser des Patienten verschlüsselt seine Antworten (ECDH P-256, HKDF-SHA-256, AES-256-GCM). Hier liegt nur Geheimtext.
 *  - Nach der Quittung des Praxisservers wird alles gelöscht; Einladungen enden mit ihrem Ablauf, nicht abgeholte Antworten nach 30 Tagen.
 *  - Tablet in der Praxis (/t/<id>): Der Praxisserver legt für ein gekoppeltes Tablet einen Auftrag ab („diesen Fragebogen zeigen“).
 *    Der Auftrag ist mit einem Schlüssel verschlüsselt, den nur Praxisserver und Tablet kennen (aus dem Koppel-QR-Code, hinter „#“);
 *    hier liegt vom Tablet nur ein Prüfwert seines Zugangs.
 *  - Anonyme Bewertung der Praxis (/b): Fragen der Praxis, Antworten ebenfalls im Browser verschlüsselt, ohne Kennung und nur mit dem
 *    Tag (nicht der Uhrzeit) gespeichert; ausgeliefert in zufälliger Reihenfolge.
 *  - Feste Links der Praxis (/n/<name>): ein Bogen für alle, mit eigenem öffentlichem Schlüssel je Link. Wer ihn ausfüllt, steht nur im Geheimtext;
 *    begrenzt wird je Anschluss und Tag, und nach der Quittung ist der Eingang hier gelöscht.
 *  - Dokumente zu einer Einladung (/f/<id>/datei): kommen schon verschlüsselt in Teilen an und liegen als Dateien neben der Datenbank. Schlüssel, Art und Bezeichnung
 *    stehen nur in der verschlüsselten Antwort. Gelöscht wird nach dem Abholen, ohne Absenden nach einem Tag.
 * Protokolliert wird nichts außer Fehlern ohne Inhalt.
 */
final class Briefkasten {
    public const ID = '/^[A-Za-z0-9_-]{22}$/D';
    public const BITS = 14;                 // Rechenaufgabe gegen massenhaftes Absenden
    public const MINDEST = 8;               // Sekunden zwischen Öffnen und Absenden
    public const TICKET_DAUER = 12 * 3600;
    public const SMS_VERSUCHE = 5;
    public const ANTWORT_MAX = 400000;      // Zeichen des Geheimtexts (Unterschriften als Bild)
    public const BOGEN_MAX = 600000;      // mit Sprachfassungen
    public const UMSCHLAG_MAX = 900000;     // Zeichen des Geheimtexts eines verschlüsselten Fragebogens (auf feste Stufen aufgefüllt)
    public const AUFBEWAHREN = 30 * 86400;  // nicht abgeholte Antworten
    public const EINLADUNGEN_MAX = 5000;
    public const TABLETS_MAX = 20;
    public const CODE_MAX = 24 * 3600;      // so lange darf ein Koppel-Code höchstens gelten (der Praxisserver gibt 60 Minuten vor)
    public const AUFTRAG_MAX = 4 * 3600;    // so lange darf ein Auftrag am Tablet höchstens stehen
    public const AUFTRAG_ZEICHEN = 60000;    // Geheimtext eines Auftrags (die Art „daten“ trägt die vorbelegten Angaben, doppelt verschlüsselt)
    public const DATEN_MINDEST = 2;         // „Stimmen Ihre Daten?“: Alles stimmt mit einem Tipp – weniger Wartezeit als bei einem Fragebogen
    /** Kennung der Bewertung in Ticket und Verschlüsselung (statt der Kennung einer Einladung). */
    public const BEWERTUNG_ID = 'bewertung-------------';
    public const BEWERTUNG_MINDEST = 3;
    public const BEWERTUNG_DAUER = 2 * 3600;
    public const BEWERTUNG_PAKET = 20000;
    public const BEWERTUNGEN_MAX = 20000;
    public const BEWERTUNGEN_ZEICHEN = 20 * 1024 * 1024;      // und ihr Umfang
    public const FRAGEN_MAX = 12;
    /** Feste Links (/n/<name>): ein Bogen ohne Einladung, Eingang ohne Patientenbezug; Ticket, Rechenaufgabe und Bremse wie bei der Bewertung. */
    public const FESTE_NAME = '/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])$/D';
    public const FESTE_MAX = 60;
    public const FESTE_EINGANG_MAX = 2000;                    // nicht abgeholte Bögen aller festen Links zusammen …
    public const FESTE_EINGANG_ZEICHEN = 150 * 1024 * 1024;   // … und ihr Umfang
    public const FESTE_STUNDE = 20;
    public const FESTE_TAG = 60;
    /** Höchstens so viele Bögen bzw. Bewertungen je Stunde und Tag aus einem größeren IPv6-Netz: Ein Hausanschluss kann viele /64 haben. */
    public const WEITE = [['56', 40, 120], ['48', 200, 600]];
    public const RUHT_NACH = 14 * 86400;                      // so lange ohne Abgleich, dann schließen feste Links und Bewertung
    public const GERAETE_MAX = 30;                            // gemerkte Geräte je Tablet
    public const GERAETE_TAGE = 7 * 86400;
    public const GERAETE_KURZ = 5;                            // so viele kurze Kennungen neben einem durchgehend laufenden Gerät fallen auf
    public const GERAETE_ZUGLEICH = 120;                      // Sekunden, die sich zwei Geräte überschneiden müssen
    public const ABBESTELLT_MAX = 5000;                       // noch nicht abgeholte Abbestellungen von Erinnerungen
    public const DATEI_TEIL = 786432 + 28;                    // verschlüsselter Teil: 768 KiB, dazu IV und Prüfsumme (unter der Vorgabe 1 MB vieler Webserver)
    public const DATEI_TEILE = 24;                            // Teile je Datei
    public const DATEIEN_JE = 80;                             // Dateien je Einladung …
    public const DATEIEN_BYTES = 48 * 1024 * 1024;            // … und ihr Umfang
    public const DATEIEN_GESAMT = 1024 * 1024 * 1024;         // alle Einladungen zusammen
    public const DATEIEN_OHNE = 86400;                        // hochgeladen, aber nie abgesendet
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private \PDO $pdo;
    private string $dateien;

    /**
     * Datenbank mit einem Namen, den niemand errät (aus dem geheimen Salz): Stünde der Ordner „daten“ einmal im Web, wäre sie trotzdem nicht abrufbar. Die Datei
     * mit dem früheren festen Namen wird einmal umbenannt, aber nie mitten in einem Schreibvorgang.
     */
    public static function datei(string $ordner, array $config): string {
        $alt = $ordner . '/briefkasten.sqlite';
        $neu = $ordner . '/briefkasten-' . substr(hash_hmac('sha256', 'datei', (string)$config['salz']), 0, 32) . '.sqlite';
        if (is_file($neu) || !is_file($alt)) return $neu;
        if (is_file($alt . '-journal')) return $alt;
        return @rename($alt, $neu) || is_file($neu) ? $neu : $alt;
    }

    /** @param array{geheim:string, ticket:string, salz:string} $config */
    public function __construct(string $datei, private array $config) {
        $neu = !is_file($datei);
        $this->dateien = (string)preg_replace('/\.sqlite$/D', '', $datei) . '-dateien';      // so wenig zu erraten wie die Datenbank
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS einladungen (id TEXT PRIMARY KEY, inhalt TEXT NOT NULL, schluessel TEXT NOT NULL, ablauf INTEGER NOT NULL,
            sms TEXT NOT NULL DEFAULT \'\', versuche INTEGER NOT NULL DEFAULT 0, eingegangen INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS antworten (id TEXT PRIMARY KEY, paket TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS dateien (einladung TEXT NOT NULL, datei TEXT NOT NULL, teil INTEGER NOT NULL, teile INTEGER NOT NULL, groesse INTEGER NOT NULL, zeit INTEGER NOT NULL,
            gesendet INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (einladung, datei, teil))');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS zaehler (name TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS zaehler_name ON zaehler (name, zeit)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS zaehler_zeit ON zaehler (zeit)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS tablets (id TEXT PRIMARY KEY, name TEXT NOT NULL, praxis TEXT NOT NULL DEFAULT \'\', pruef TEXT NOT NULL, gesehen INTEGER NOT NULL DEFAULT 0,
            auftrag TEXT NOT NULL DEFAULT \'\', einladung TEXT NOT NULL DEFAULT \'\', bis INTEGER NOT NULL DEFAULT 0)');
        // Fassung beta.13: verschlüsselter Abdruck der Bewertung je Tablet (nur das Tablet kann ihn lesen).
        $spalten = array_column($this->pdo->query('PRAGMA table_info(tablets)')->fetchAll(\PDO::FETCH_ASSOC), 'name');
        if (!in_array('bw', $spalten, true)) $this->pdo->exec('ALTER TABLE tablets ADD COLUMN bw TEXT NOT NULL DEFAULT \'\'');
        // Einmal-Code: „code_bis“ > 0 = der Zugang gehört zu einem noch nicht benutzten Koppel-Code (gilt nur zum Koppeln, bis dahin); „code“ und „kopplung“ = eingelöster
        // Code und das verschlüsselte Geheimnis des Tablets, bis der Praxisserver es übernommen hat.
        foreach (['code_bis INTEGER NOT NULL DEFAULT 0', 'code TEXT NOT NULL DEFAULT \'\'', 'kopplung TEXT NOT NULL DEFAULT \'\''] as $neu_spalte) {
            if (!in_array(strstr($neu_spalte, ' ', true), $spalten, true)) $this->pdo->exec('ALTER TABLE tablets ADD COLUMN ' . $neu_spalte);
        }
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS umfrage (nr INTEGER PRIMARY KEY CHECK (nr = 1), inhalt TEXT NOT NULL, schluessel TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS bewertungen (id INTEGER PRIMARY KEY AUTOINCREMENT, paket TEXT NOT NULL, tag INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS feste (id TEXT PRIMARY KEY, name TEXT NOT NULL UNIQUE, stand TEXT NOT NULL, inhalt TEXT NOT NULL, schluessel TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS feste_antworten (nr INTEGER PRIMARY KEY AUTOINCREMENT, link TEXT NOT NULL, kennung TEXT NOT NULL, paket TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS abbestellt (id TEXT PRIMARY KEY, stand TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS zeiten (name TEXT PRIMARY KEY, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS tablet_geraete (tablet TEXT NOT NULL, geraet TEXT NOT NULL, zuerst INTEGER NOT NULL, zuletzt INTEGER NOT NULL, PRIMARY KEY (tablet, geraet))');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS rechtliches (nr INTEGER PRIMARY KEY CHECK (nr = 1), datenschutz TEXT NOT NULL, impressum TEXT NOT NULL)');
    }

    // ---- Bremse (Adressen nur als gekürzter Prüfwert mit geheimem Salz) ------------------------------------------------------

    /**
     * Adresse für die Bremse: IPv6 auf das /64-Netz gekürzt (so viel hat jeder Anschluss; sonst wäre jede Adresse daraus ein neuer Absender),
     * in IPv6 verpackte IPv4-Adressen (::ffff:…) wie die IPv4-Adresse selbst.
     */
    public static function netz(string $ip): string {
        $b = str_contains($ip, ':') ? @inet_pton($ip) : false;
        if ($b === false || strlen($b) !== 16) return $ip;
        if (str_starts_with($b, str_repeat("\0", 10) . "\xff\xff")) return (string)inet_ntop(substr($b, 12));
        return bin2hex(substr($b, 0, 8)) . '::/64';
    }

    public function anschluss(string $ip): string { return substr(hash_hmac('sha256', self::netz($ip), (string)$this->config['salz']), 0, 20); }

    /** Prüfwerte der größeren IPv6-Netze um diese Adresse: [[Name, je Stunde, je Tag], …]; bei IPv4 keine. */
    public function weite(string $ip): array {
        $n = self::netz($ip);
        if (!str_ends_with($n, '::/64')) return [];
        return array_map(fn(array $w): array => [$w[0] . ':' . substr(hash_hmac('sha256', $w[0] . '|' . substr($n, 0, intdiv((int)$w[0], 4)), (string)$this->config['salz']), 0, 20), $w[1], $w[2]], self::WEITE);
    }

    /** Je Eintrag [Name, je Stunde, je Tag] einen Platz nehmen, alle oder keinen, in einem Schritt. false = irgendwo ist die Grenze erreicht. */
    private function plaetze(array $grenzen, int $jetzt): bool {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            foreach ($grenzen as [$name, $stunde, $tag]) {
                if ($this->erlaubt($name, $stunde, 3600, $jetzt) && $this->erlaubt($name, $tag, 86400, $jetzt)) continue;
                $this->pdo->exec('COMMIT');
                return false;
            }
            foreach ($grenzen as [$name]) $this->merken($name, $jetzt);
            $this->pdo->exec('COMMIT');
            return true;
        } catch (\Throwable $t) {
            $this->pdo->exec('ROLLBACK');
            throw $t;
        }
    }

    public function erlaubt(string $name, int $max, int $dauer, int $jetzt): bool {
        $this->pdo->prepare('DELETE FROM zaehler WHERE zeit < ?')->execute([$jetzt - 86400]);
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM zaehler WHERE name = ? AND zeit >= ?');
        $s->execute([$name, $jetzt - $dauer]);
        return (int)$s->fetchColumn() < $max;
    }

    public function merken(string $name, int $jetzt): void { $this->pdo->prepare('INSERT INTO zaehler (name, zeit) VALUES (?, ?)')->execute([$name, $jetzt]); }

    /** Prüfen und zählen in einem Schritt: Gleichzeitige Anfragen können die Grenze nicht gemeinsam unterlaufen. false = Grenze erreicht. */
    public function zaehlen(string $name, int $max, int $dauer, int $jetzt): bool {
        $this->pdo->prepare('DELETE FROM zaehler WHERE zeit < ?')->execute([$jetzt - 86400]);
        $s = $this->pdo->prepare('INSERT INTO zaehler (name, zeit) SELECT ?, CAST(? AS INTEGER) WHERE (SELECT COUNT(*) FROM zaehler WHERE name = ? AND zeit >= CAST(? AS INTEGER)) < CAST(? AS INTEGER)');
        $s->execute([$name, $jetzt, $name, $jetzt - $dauer, $max]);
        return $s->rowCount() === 1;
    }

    // ---- Abgleich mit dem Praxisserver ---------------------------------------------------------------------------------------

    public static function signatur(string $geheim, int $zeit, string $koerper): string { return hash_hmac('sha256', $zeit . "\n" . $koerper, $geheim); }

    /** Unterschrift prüfen (5 Minuten Spielraum, jede Unterschrift nur einmal). Wirft Fehler mit Grund. */
    public function pruefen(string $koerper, string $zeit, string $signatur, int $jetzt): void {
        if (!preg_match('/^\d{9,11}$/D', $zeit) || abs($jetzt - (int)$zeit) > 300) throw new Fehler('Uhrzeit des Praxisservers weicht ab oder fehlt.');
        if (!preg_match('/^[0-9a-f]{64}$/D', $signatur) || !hash_equals(self::signatur((string)$this->config['geheim'], (int)$zeit, $koerper), $signatur)) throw new Fehler('Unterschrift stimmt nicht (Verbindungsschlüssel prüfen).');
        $merk = 'sig:' . substr($signatur, 0, 32);
        if (!$this->zaehlen($merk, 1, 900, $jetzt)) throw new Fehler('Diese Anfrage wurde schon verarbeitet.');
        $d = json_decode($koerper, true);
        if (!is_array($d) || (int)($d['zeit'] ?? 0) !== (int)$zeit) throw new Fehler('Ungültige Anfrage.');
    }

    /** Öffentlicher Schlüssel: SPKI einer P-256-Kurve (Fassung 1) oder „PHQ1“ + X25519 (32) + ML-KEM-768 (1184 Byte) (Fassung 2); sonst Fehler. */
    public static function schluesselPruefen(mixed $s): string {
        $der = is_string($s) && strlen($s) <= 2200 ? base64_decode($s, true) : false;
        $v1 = $der !== false && strlen($der) === 91 && str_starts_with(bin2hex($der), self::SPKI_P256);
        $v2 = $der !== false && strlen($der) === 1220 && str_starts_with($der, 'PHQ1');
        if (!$v1 && !$v2) throw new Fehler('Schlüssel ungültig.');
        return base64_encode($der);
    }

    /**
     * Verschlüsselter Fragebogen {v: 2, kopf: {iv, ct}, iv, ct}: nur die Form prüfen, lesen kann ihn erst der Browser mit dem Schlüssel aus dem Link. Ob dazu auch das
     * Geburtsdatum nötig ist, steht verschlüsselt im Kopf – hier sieht jedes Paket gleich aus.
     */
    private static function umschlagPruefen(mixed $p): array {
        if (!is_array($p) || ($p['v'] ?? null) !== 2) throw new Fehler('Fragebogen ungültig oder zu groß.');
        return ['v' => 2, 'kopf' => self::teilPruefen($p['kopf'] ?? null, 4000)] + self::teilPruefen($p, self::UMSCHLAG_MAX);
    }
    /** @return array{iv:string, ct:string} */
    private static function teilPruefen(mixed $p, int $max): array {
        $iv = is_array($p) && is_string($p['iv'] ?? null) ? base64_decode($p['iv'], true) : false;
        $ct = is_array($p) && is_string($p['ct'] ?? null) && strlen($p['ct']) <= $max ? base64_decode($p['ct'], true) : false;
        if ($iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17) throw new Fehler('Fragebogen ungültig oder zu groß.');
        return ['iv' => base64_encode($iv), 'ct' => base64_encode($ct)];
    }

    /** Angabe als Text; Listen und Objekte gelten als fehlend. */
    public static function text(array $d, string $feld): string { return is_scalar($d[$feld] ?? null) ? (string)$d[$feld] : ''; }

    /** Verschlüsseltes Paket prüfen und in Normalform bringen (Fassung 1: P-256; Fassung 2: X25519 + ML-KEM-768); null = unvollständig. */
    private function paketPruefen(mixed $p, int $max): ?array {
        if (!is_array($p)) return null;
        $v = $p['v'] ?? null;
        $iv = base64_decode(self::text($p, 'iv'), true);
        $ct = is_string($p['ct'] ?? null) && strlen($p['ct']) <= $max ? base64_decode($p['ct'], true) : false;
        $epk = base64_decode(self::text($p, 'epk'), true);
        if ($iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || $epk === false) return null;
        if ($v === 1 && strlen($epk) === 65) return ['v' => 1, 'epk' => base64_encode($epk), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct)];
        $kem = base64_decode(self::text($p, 'kem'), true);
        if ($v === 2 && strlen($epk) === 32 && $kem !== false && strlen($kem) === 1088) return ['v' => 2, 'epk' => base64_encode($epk), 'kem' => base64_encode($kem), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct)];
        return null;
    }

    /**
     * Ein Abgleich: neue Einladungen ablegen, zurückgezogene und quittierte löschen, Antworten liefern (höchstens 20 je Runde).
     * @return array{ok:true, antworten:list<array{id:string,paket:array,zeit:int}>, offen:list<string>, mehr:bool}
     */
    public function abgleich(array $d, int $jetzt): array {
        $this->pdo->beginTransaction();
        try {
            foreach (array_slice(is_array($d['quittung'] ?? null) ? $d['quittung'] : [], 0, 500) as $id) {
                if (!is_string($id) || !preg_match(self::ID, $id)) continue;
                $this->pdo->prepare('DELETE FROM antworten WHERE id = ?')->execute([$id]);
                $this->pdo->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$id]);
            }
            foreach (array_slice(is_array($d['weg'] ?? null) ? $d['weg'] : [], 0, 500) as $id) {
                if (!is_string($id) || !preg_match(self::ID, $id)) continue;
                $this->pdo->prepare('DELETE FROM antworten WHERE id = ?')->execute([$id]);
                $this->pdo->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$id]);
                $this->dateienWeg($id);
            }
            foreach (array_slice(is_array($d['dateien_quittung'] ?? null) ? $d['dateien_quittung'] : [], 0, 500) as $id) if (is_string($id) && preg_match(self::ID, $id)) $this->dateienWeg($id);
            foreach (array_slice(is_array($d['abbestellt_quittung'] ?? null) ? $d['abbestellt_quittung'] : [], 0, 500) as $q) {
                // Mit dem Stand quittiert: „War ein Versehen“, das inzwischen dazukam, bleibt für die nächste Runde liegen.
                if (is_array($q) && is_string($q[0] ?? null) && is_string($q[1] ?? null)) $this->pdo->prepare('DELETE FROM abbestellt WHERE id = ? AND stand = ?')->execute([$q[0], $q[1]]);
            }
            $anzahl = (int)$this->pdo->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
            foreach (array_slice(is_array($d['neu'] ?? null) ? $d['neu'] : [], 0, 200) as $e) {
                if (!is_array($e) || !is_string($e['id'] ?? null) || !preg_match(self::ID, $e['id'])) throw new Fehler('Einladung ungültig.');
                $ablauf = (int)($e['ablauf'] ?? 0);
                if ($ablauf <= $jetzt || $ablauf > $jetzt + 120 * 86400) throw new Fehler('Ablauf der Einladung ungültig.');
                $inhalt = $e['inhalt'] ?? null;
                if (!is_array($inhalt)) throw new Fehler('Fragebogen fehlt.');
                $praxis = mb_substr((string)($inhalt['praxis'] ?? ''), 0, 120);
                if (isset($inhalt['paket'])) {
                    // Verschlüsselt: Titel, Fragen und Schlüssel für die Antwort stehen nur im Paket. Was sonst mitkäme, wird nicht gespeichert.
                    $json = (string)json_encode(['praxis' => $praxis, 'paket' => self::umschlagPruefen($inhalt['paket'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $schluessel = '';
                } else {
                    // „Stimmen Ihre Daten?“ (sagt nur die Art) und Einladungen aus der Zeit, als dieser Briefkasten noch keine Umschläge kannte
                    if (!is_array($inhalt['bogen'] ?? null)) throw new Fehler('Fragebogen fehlt.');
                    $json = (string)json_encode(['praxis' => $praxis, 'titel' => mb_substr((string)($inhalt['titel'] ?? ''), 0, 120), 'bogen' => $inhalt['bogen']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (strlen($json) > self::BOGEN_MAX) throw new Fehler('Fragebogen zu groß.');
                    $schluessel = self::schluesselPruefen($e['schluessel'] ?? null);
                }
                $sms = (string)($e['sms'] ?? '');
                if ($sms !== '' && (!str_starts_with($sms, '$2y$') && !str_starts_with($sms, '$argon2') || strlen($sms) > 200)) throw new Fehler('Prüfwert des SMS-Codes ungültig.');
                $alt = $this->pdo->prepare('SELECT eingegangen, sms, versuche FROM einladungen WHERE id = ?');
                $alt->execute([$e['id']]);
                $war = $alt->fetch();
                if ($war !== false && (int)$war['eingegangen'] > 0) continue;                        // schon beantwortet: nicht überschreiben
                if ($war === false && ++$anzahl > self::EINLADUNGEN_MAX) throw new Fehler('Zu viele offene Einladungen im Briefkasten.');
                $this->pdo->prepare('INSERT OR REPLACE INTO einladungen (id, inhalt, schluessel, ablauf, sms, versuche, eingegangen, erstellt) VALUES (?, ?, ?, ?, ?, CAST(? AS INTEGER), 0, ?)')
                    ->execute([$e['id'], $json, $schluessel, $ablauf, $sms, $war !== false && $war['sms'] === $sms ? (int)$war['versuche'] : 0, $jetzt]);      // derselbe SMS-Code: Fehlversuche zählen weiter
            }
            $this->tabletsAbgleichen($d, $jetzt);
            $this->umfrageAbgleichen($d);
            $this->rechtlichesAbgleichen($d);
            $this->festeAbgleichen($d);
            $this->aufraeumen($jetzt);
            if ($jetzt - $this->zeit('abgleich') >= 3600) $this->zeitSetzen('abgleich', $jetzt);
            $this->pdo->commit();
        } catch (\Throwable $t) {
            $this->pdo->rollBack();
            throw $t;
        }
        $liste = [];
        $groesse = 0;
        $mehr = false;
        foreach ($this->pdo->query('SELECT id, paket, zeit FROM antworten ORDER BY zeit') as $a) {
            if (count($liste) >= 20 || $groesse > 3 * 1024 * 1024) { $mehr = true; break; }
            $groesse += strlen($a['paket']);
            $liste[] = ['id' => $a['id'], 'paket' => json_decode($a['paket'], true), 'zeit' => (int)$a['zeit']];
        }
        $offen = $this->pdo->query('SELECT id FROM einladungen WHERE eingegangen = 0 ORDER BY erstellt')->fetchAll(\PDO::FETCH_COLUMN);
        $tablets = [];
        foreach ($this->pdo->query('SELECT id, gesehen, einladung, code, kopplung FROM tablets ORDER BY id') as $t) {
            $tablets[] = ['id' => $t['id'], 'gesehen' => (int)$t['gesehen'], 'auftrag' => (string)$t['einladung'], 'geraete' => $this->geraeteZugleich((string)$t['id'], $jetzt)]
                + ((string)$t['kopplung'] !== '' ? ['kopplung' => ['code' => (string)$t['code'], 'paket' => json_decode((string)$t['kopplung'], true)]] : []);
        }
        // Bewertungen in zufälliger Reihenfolge (die Reihenfolge des Eingangs soll nichts verraten), höchstens 200 je Runde.
        $bewertungen = [];
        foreach ($this->pdo->query('SELECT id, paket, tag FROM bewertungen ORDER BY RANDOM() LIMIT 200') as $b) $bewertungen[] = ['id' => (int)$b['id'], 'paket' => json_decode($b['paket'], true), 'tag' => (int)$b['tag']];
        // Bögen über feste Links: höchstens 20 je Runde; „kennung“ ist zufällig und bleibt bei jeder Lieferung gleich (der Praxisserver zählt nichts doppelt).
        $feste = [];
        $festeMehr = false;
        foreach ($this->pdo->query('SELECT kennung, link, paket, zeit FROM feste_antworten ORDER BY nr') as $a) {
            if (count($feste) >= 20 || $groesse > 3 * 1024 * 1024) { $festeMehr = true; break; }
            $groesse += strlen($a['paket']);
            $feste[] = ['kennung' => $a['kennung'], 'link' => $a['link'], 'paket' => json_decode($a['paket'], true), 'zeit' => (int)$a['zeit']];
        }
        return ['ok' => true, 'antworten' => $liste, 'offen' => array_map('strval', $offen), 'mehr' => $mehr, 'tablets' => $tablets, 'bewertungen' => $bewertungen,
            'bewertungen_mehr' => (int)$this->pdo->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn() > count($bewertungen), 'umfrage' => $this->umfrage() !== null,
            // Feste Links, die hier liegen (Kennung → Stand); fehlt das Feld, kann dieser Briefkasten keine festen Links
            'feste' => (object)array_column($this->pdo->query('SELECT id, stand FROM feste')->fetchAll(), 'stand', 'id'), 'feste_antworten' => $feste, 'feste_mehr' => $festeMehr,
            // Erinnerungen mit einem Klick abbestellen (/a/<Kennung>); fehlt das Feld, verschickt der Praxisserver keine
            'abbestellt' => array_map(static fn(array $a): array => ['id' => $a['id'], 'stand' => $a['stand'], 'zeit' => (int)$a['zeit']], $this->pdo->query('SELECT id, stand, zeit FROM abbestellt ORDER BY zeit LIMIT 500')->fetchAll()),
            'umschlag' => true,     // nimmt Fragebögen verschlüsselt an; fehlt das Feld, hält der Praxisserver verschlüsselte Einladungen zurück
            'abrechnung' => true,   // dort auch mit dem Einwilligungstext der Verrechnungsstelle (größerer Auftrag)
            'versicherung' => true, // fragt dort nach der Versicherung, danach nur bei „Privat“ nach Rechnungsweg und Verrechnungsstelle
            'koppeln' => true,      // Koppel-Code nur einmal gültig (/t/<id>/koppeln); fehlt das Feld, gibt der Praxisserver Codes nach der früheren Art aus
            'dokumente' => true,    // nimmt Dokumente zu einer Einladung an (/f/<id>/datei) und gibt sie über /v1/datei heraus
            'daten' => true];       // kann die Seite „Stimmen Ihre Daten?“ (/d/<id>); fehlt das Feld, bietet der Praxisserver sie nicht an
    }

    // ---- Tablets und Bewertung: Abgleich -------------------------------------------------------------------------------------

    /** Liste der Tablets ersetzen (nur wenn der Praxisserver sie mitschickt), Aufträge ablegen und zurücknehmen. */
    private function tabletsAbgleichen(array $d, int $jetzt): void {
        if (is_array($d['tablets'] ?? null)) {
            $bleibt = [];
            foreach (array_slice($d['tablets'], 0, self::TABLETS_MAX) as $t) {
                if (!is_array($t) || !is_string($t['id'] ?? null) || !preg_match(self::ID, $t['id']) || !is_string($t['pruef'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $t['pruef'])) throw new Fehler('Tablet ungültig.');
                $name = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($t['name'] ?? ''))), 0, 40);
                $praxis = mb_substr((string)($t['praxis'] ?? ''), 0, 120);
                $codeBis = is_array($t['koppeln'] ?? null) ? max(1, min($jetzt + self::CODE_MAX, (int)($t['koppeln']['bis'] ?? 0))) : 0;
                $alt = $this->pdo->prepare('SELECT * FROM tablets WHERE id = ?');
                $alt->execute([$t['id']]);
                $war = $alt->fetch();
                if ($war === false) $this->pdo->prepare('INSERT INTO tablets (id, name, praxis, pruef, code_bis) VALUES (?, ?, ?, ?, ?)')->execute([$t['id'], $name, $praxis, $t['pruef'], $codeBis]);
                // Der Code ist hier schon eingelöst, der Praxisserver weiß es nur noch nicht: Das Tablet behält seinen neuen Zugang.
                elseif ((string)$war['code'] !== '' && hash_equals((string)$war['code'], $t['pruef'])) $t['pruef'] = (string)$war['pruef'];
                // Neu gekoppelt (anderer Zugang): ein alter Auftrag wäre für das neue Gerät nicht lesbar.
                elseif (!hash_equals((string)$war['pruef'], $t['pruef'])) {
                    $this->pdo->prepare('UPDATE tablets SET name = ?, praxis = ?, pruef = ?, gesehen = 0, auftrag = \'\', einladung = \'\', bis = 0, code_bis = ?, code = \'\', kopplung = \'\' WHERE id = ?')
                        ->execute([$name, $praxis, $t['pruef'], $codeBis, $t['id']]);
                    $this->pdo->prepare('DELETE FROM tablet_geraete WHERE tablet = ?')->execute([$t['id']]);
                }
                // Übernommen: eingelösten Code und Geheimnis löschen. Ein Tablet, das mit einem Code früherer Art schon läuft, bleibt, wie es ist.
                elseif ((string)$war['code'] !== '') $this->pdo->prepare('UPDATE tablets SET code = \'\', kopplung = \'\', code_bis = 0 WHERE id = ?')->execute([$t['id']]);
                elseif ((int)$war['code_bis'] !== $codeBis && !((int)$war['code_bis'] === 0 && (int)$war['gesehen'] > 0)) $this->pdo->prepare('UPDATE tablets SET code_bis = ? WHERE id = ?')->execute([$codeBis, $t['id']]);
                if ($war !== false) $this->pdo->prepare('UPDATE tablets SET name = ?, praxis = ? WHERE id = ? AND (name <> ? OR praxis <> ?)')->execute([$name, $praxis, $t['id'], $name, $praxis]);
                $bw = $this->tabletBewertung($t['bw'] ?? null);
                if ($bw !== null) $this->pdo->prepare('UPDATE tablets SET bw = ? WHERE id = ? AND bw <> ?')->execute([$bw, $t['id'], $bw]);
                $bleibt[$t['id']] = true;
            }
            foreach ($this->pdo->query('SELECT id FROM tablets')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                if (!isset($bleibt[$id])) foreach (['tablets WHERE id', 'tablet_geraete WHERE tablet'] as $wo) $this->pdo->prepare("DELETE FROM $wo = ?")->execute([$id]);
            }
        }
        foreach (array_slice(is_array($d['tablet_weg'] ?? null) ? $d['tablet_weg'] : [], 0, 100) as $w) {
            if (!is_array($w) || !is_string($w['tablet'] ?? null) || !is_string($w['einladung'] ?? null)) continue;
            $this->pdo->prepare('UPDATE tablets SET auftrag = \'\', einladung = \'\', bis = 0 WHERE id = ? AND einladung = ?')->execute([$w['tablet'], $w['einladung']]);
        }
        foreach (array_slice(is_array($d['tablet_auftrag'] ?? null) ? $d['tablet_auftrag'] : [], 0, 100) as $a) {
            if (!is_array($a) || !is_string($a['tablet'] ?? null) || !is_string($a['einladung'] ?? null) || !preg_match(self::ID, $a['einladung'])) throw new Fehler('Auftrag für das Tablet ungültig.');
            $p = $a['paket'] ?? null;
            $iv = is_array($p) ? base64_decode((string)($p['iv'] ?? ''), true) : false;
            $ct = is_array($p) && is_string($p['ct'] ?? null) && strlen($p['ct']) <= self::AUFTRAG_ZEICHEN ? base64_decode($p['ct'], true) : false;
            $bis = (int)($a['bis'] ?? 0);
            if ($iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || $bis <= $jetzt || $bis > $jetzt + self::AUFTRAG_MAX) throw new Fehler('Auftrag für das Tablet ungültig.');
            $this->pdo->prepare('UPDATE tablets SET auftrag = ?, einladung = ?, bis = ? WHERE id = ?')
                ->execute([(string)json_encode(['iv' => base64_encode($iv), 'ct' => base64_encode($ct)]), $a['einladung'], $bis, $a['tablet']]);
        }
    }

    /** Verschlüsselter Abdruck der Bewertung für ein Tablet: nur Form prüfen (lesen kann ihn nur das Tablet); null = nicht mitgeschickt. */
    private function tabletBewertung(mixed $p): ?string {
        if ($p === null) return null;
        $iv = is_array($p) && is_string($p['iv'] ?? null) ? base64_decode($p['iv'], true) : false;
        $ct = is_array($p) && is_string($p['ct'] ?? null) && strlen($p['ct']) <= 200 ? base64_decode($p['ct'], true) : false;
        if ($iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || strlen($ct) > 100) throw new Fehler('Tablet ungültig.');
        return (string)json_encode(['iv' => base64_encode($iv), 'ct' => base64_encode($ct)]);
    }

    /** Fragen der Bewertung ersetzen oder (null) die Bewertung schließen; abgeholte Bewertungen löschen. */
    private function umfrageAbgleichen(array $d): void {
        foreach (array_slice(is_array($d['bewertung_quittung'] ?? null) ? $d['bewertung_quittung'] : [], 0, 1000) as $id) {
            if (is_int($id)) $this->pdo->prepare('DELETE FROM bewertungen WHERE id = ?')->execute([$id]);
        }
        if (!array_key_exists('umfrage', $d)) return;
        $u = $d['umfrage'];
        if (!is_array($u)) { $this->pdo->exec('DELETE FROM umfrage'); return; }
        $in = is_array($u['inhalt'] ?? null) ? $u['inhalt'] : [];
        $fragen = [];
        foreach (array_slice(is_array($in['fragen'] ?? null) ? $in['fragen'] : [], 0, self::FRAGEN_MAX) as $f) {
            if (!is_array($f) || !is_string($f['id'] ?? null) || !preg_match('/^[a-z0-9]{2,12}$/D', $f['id']) || !in_array($f['typ'] ?? '', ['gesichter', 'text'], true)) throw new Fehler('Frage der Bewertung ungültig.');
            $text = mb_substr(trim((string)($f['text'] ?? '')), 0, 200);
            if ($text === '' || isset($fragen[$f['id']])) throw new Fehler('Frage der Bewertung ungültig.');
            $fragen[$f['id']] = ['id' => $f['id'], 'typ' => $f['typ'], 'text' => $text];
        }
        if (!$fragen) throw new Fehler('Die Bewertung hat keine Fragen.');
        $json = (string)json_encode(['praxis' => mb_substr((string)($in['praxis'] ?? ''), 0, 120), 'einleitung' => mb_substr((string)($in['einleitung'] ?? ''), 0, 400),
            'dank' => mb_substr((string)($in['dank'] ?? ''), 0, 400), 'fragen' => array_values($fragen)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $schluessel = self::schluesselPruefen($u['schluessel'] ?? null);
        $alt = $this->pdo->query('SELECT inhalt, schluessel FROM umfrage WHERE nr = 1')->fetch();
        if ($alt && $alt['inhalt'] === $json && $alt['schluessel'] === $schluessel) return;
        $this->pdo->prepare('INSERT OR REPLACE INTO umfrage (nr, inhalt, schluessel) VALUES (1, ?, ?)')->execute([$json, $schluessel]);
    }

    /**
     * Feste Links ersetzen (nur wenn der Praxisserver die Liste mitschickt): Was nicht mehr darin steht, ist sofort zu; schon Eingegangenes bleibt bis zur
     * Quittung liegen. Den Bogen schickt der Praxisserver nur mit, wenn hier ein anderer Stand liegt.
     */
    private function festeAbgleichen(array $d): void {
        foreach (array_slice(is_array($d['feste_quittung'] ?? null) ? $d['feste_quittung'] : [], 0, 500) as $kennung) {
            if (is_string($kennung) && preg_match(self::ID, $kennung)) $this->pdo->prepare('DELETE FROM feste_antworten WHERE kennung = ?')->execute([$kennung]);
        }
        if (!is_array($d['feste'] ?? null)) return;
        $liste = [];
        foreach (array_slice($d['feste'], 0, self::FESTE_MAX) as $f) {
            if (!is_array($f) || !is_string($f['id'] ?? null) || !preg_match(self::ID, $f['id']) || !is_string($f['name'] ?? null) || !preg_match(self::FESTE_NAME, $f['name'])
                || !is_string($f['stand'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $f['stand']) || isset($liste[$f['id']])) throw new Fehler('Fester Link ungültig.');
            $liste[$f['id']] = $f;
        }
        $da = array_column($this->pdo->query('SELECT id, name, stand FROM feste')->fetchAll(), null, 'id');
        foreach ($da as $id => $alt) {
            if (!isset($liste[$id]) || $liste[$id]['name'] !== $alt['name']) { $this->pdo->prepare('DELETE FROM feste WHERE id = ?')->execute([$id]); unset($da[$id]); }
        }
        foreach ($liste as $id => $f) {
            $inhalt = $f['inhalt'] ?? null;
            if (!is_array($inhalt) || ($da[$id]['stand'] ?? '') === $f['stand']) continue;
            if (!is_array($inhalt['bogen'] ?? null)) throw new Fehler('Fragebogen fehlt.');
            $json = (string)json_encode(['praxis' => mb_substr((string)($inhalt['praxis'] ?? ''), 0, 120), 'titel' => mb_substr((string)($inhalt['titel'] ?? ''), 0, 120), 'bogen' => $inhalt['bogen']],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (strlen($json) > self::BOGEN_MAX) throw new Fehler('Fragebogen zu groß.');
            $this->pdo->prepare('INSERT OR REPLACE INTO feste (id, name, stand, inhalt, schluessel) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $f['name'], $f['stand'], $json, self::schluesselPruefen($f['schluessel'] ?? null)]);
        }
    }

    /** Höchstlänge einer Adresse für Datenschutz oder Impressum. */
    public const LINK_MAX = 300;

    /** Adresse für Datenschutz oder Impressum: leer oder https://… ohne Zugangsdaten (sonst Fehler). */
    public static function linkPruefen(mixed $url): string {
        $url = trim(is_string($url) ? $url : '');
        if ($url === '') return '';
        $t = parse_url($url);
        if (strlen($url) > self::LINK_MAX || !is_array($t) || strtolower((string)($t['scheme'] ?? '')) !== 'https' || (string)($t['host'] ?? '') === '' || isset($t['user']) || isset($t['pass'])
            || preg_match('/[\s"<>\\\\]/', $url)) throw new Fehler('Adresse für Datenschutz oder Impressum ungültig.');
        return $url;
    }

    /** Links zu Datenschutzerklärung und Impressum der Praxis (kommen mit jedem Abgleich; fehlt der Schlüssel, bleibt der alte Stand). */
    private function rechtlichesAbgleichen(array $d): void {
        if (!array_key_exists('rechtliches', $d)) return;
        $r = is_array($d['rechtliches']) ? $d['rechtliches'] : [];
        $ds = self::linkPruefen($r['datenschutz'] ?? '');
        $im = self::linkPruefen($r['impressum'] ?? '');
        $alt = $this->rechtliches();
        if ($alt['datenschutz'] === $ds && $alt['impressum'] === $im) return;
        $this->pdo->prepare('INSERT OR REPLACE INTO rechtliches (nr, datenschutz, impressum) VALUES (1, ?, ?)')->execute([$ds, $im]);
    }

    /** @return array{datenschutz:string, impressum:string} */
    public function rechtliches(): array {
        $z = $this->pdo->query('SELECT datenschutz, impressum FROM rechtliches WHERE nr = 1')->fetch();
        return ['datenschutz' => $z ? (string)$z['datenschutz'] : '', 'impressum' => $z ? (string)$z['impressum'] : ''];
    }

    /** Das Angebot „Praxis bewerten“ am Ende eines Bogens (bogen.bewertung = Abdruck) nur zeigen, solange die Bewertung geöffnet ist. */
    private function bewertungAnbieten(array $inhalt): array {
        if (isset($inhalt['bogen']['bewertung']) && $this->umfrage() === null) unset($inhalt['bogen']['bewertung']);
        return $inhalt;
    }

    /** @return array{inhalt:array, schluessel:string}|null */
    private function umfrage(): ?array {
        $u = $this->pdo->query('SELECT inhalt, schluessel FROM umfrage WHERE nr = 1')->fetch();
        return $u ? ['inhalt' => (array)json_decode($u['inhalt'], true), 'schluessel' => (string)$u['schluessel']] : null;
    }

    // ---- Tablet in der Praxis ---------------------------------------------------------------------------------------------------

    /** Zugang eines Tablets prüfen (der Prüfwert ist SHA-256 über den Zugang; der Zugang selbst liegt hier nie). */
    private function tablet(string $id, mixed $token): ?array {
        if (!preg_match(self::ID, $id) || !is_string($token) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) return null;
        $s = $this->pdo->prepare('SELECT * FROM tablets WHERE id = ?');
        $s->execute([$id]);
        $t = $s->fetch();
        return $t && (int)$t['code_bis'] === 0 && hash_equals((string)$t['pruef'], hash('sha256', $token)) ? $t : null;
    }

    /**
     * Koppel-Code einlösen (nur einmal, nur bis zu seinem Ablauf): Das Tablet hat sich selbst ein Geheimnis ausgedacht und schickt den Prüfwert des neuen Zugangs und das
     * Geheimnis, verschlüsselt mit dem Code (lesen kann es nur der Praxisserver). Ab sofort gilt nur noch der neue Zugang. Kommt dieselbe Anfrage noch einmal
     * (Antwort verloren), ist die Antwort wieder „ok“. @return array{0:int, 1:array}
     */
    public function tabletKoppeln(string $id, mixed $d, int $jetzt): array {
        $weg = 'Bitte in Praxisherz unter Fragebogen → Einstellungen → Tablets auf „Neuen Code zeigen“ klicken und den neuen Code scannen.';
        $token = is_array($d) ? ($d['token'] ?? null) : null;
        $neu = is_array($d) ? ($d['neu'] ?? null) : null;
        $p = is_array($d) ? ($d['paket'] ?? null) : null;
        $iv = is_array($p) && is_string($p['iv'] ?? null) ? base64_decode($p['iv'], true) : false;
        $ct = is_array($p) && is_string($p['ct'] ?? null) ? base64_decode($p['ct'], true) : false;
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) || !is_string($neu) || !preg_match('/^[0-9a-f]{64}$/D', $neu)
            || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) !== 48) return [400, ['fehler' => 'Der QR-Code ist unvollständig. Bitte erneut scannen.']];
        $code = hash('sha256', $token);
        $s = $this->pdo->prepare('UPDATE tablets SET pruef = ?, code = ?, kopplung = ?, code_bis = 0, gesehen = ?, auftrag = \'\', einladung = \'\', bis = 0, bw = \'\' WHERE id = ? AND pruef = ? AND code_bis >= CAST(? AS INTEGER) AND code_bis > 0');
        $s->execute([$neu, $code, (string)json_encode(['iv' => base64_encode($iv), 'ct' => base64_encode($ct)]), $jetzt, $id, $code, $jetzt]);
        if ($s->rowCount() === 1) {
            $this->pdo->prepare('DELETE FROM tablet_geraete WHERE tablet = ?')->execute([$id]);
            return [200, ['ok' => true]];
        }
        $s = $this->pdo->prepare('SELECT * FROM tablets WHERE id = ?');
        $s->execute([$id]);
        $t = $s->fetch();
        if (!$t) return [404, ['fehler' => 'Dieses Tablet ist hier noch nicht bekannt.']];
        if ((int)$t['code_bis'] === 0 && hash_equals((string)$t['pruef'], $neu)) return [200, ['ok' => true]];
        return [403, ['fehler' => (hash_equals((string)$t['pruef'], $code) && (int)$t['code_bis'] > 0 ? 'Dieser Code ist abgelaufen. ' : 'Dieser Code wurde schon benutzt oder durch einen neuen ersetzt. ') . $weg]];
    }

    /** Welches Gerät fragt? Es schickt eine Zufallskennung mit; hier bleiben davon nur ein Prüfwert und die Zeiten. Wer keine schickt, zählt als eigenes Gerät. */
    private function geraetMerken(string $tablet, mixed $kennung, int $jetzt): void {
        $g = is_string($kennung) && preg_match(self::ID, $kennung) ? substr(hash('sha256', $kennung), 0, 16) : '';
        $s = $this->pdo->prepare('SELECT zuletzt FROM tablet_geraete WHERE tablet = ? AND geraet = ?');
        $s->execute([$tablet, $g]);
        $zuletzt = $s->fetchColumn();
        if ($zuletzt !== false && $jetzt - (int)$zuletzt < 20) return;
        if ($zuletzt === false) {
            $this->pdo->prepare('DELETE FROM tablet_geraete WHERE tablet = ? AND geraet NOT IN (SELECT geraet FROM tablet_geraete WHERE tablet = ? ORDER BY zuletzt - zuerst >= ' . self::GERAETE_ZUGLEICH . ' DESC, zuletzt DESC LIMIT ' . (self::GERAETE_MAX - 1) . ')')->execute([$tablet, $tablet]);
        }
        $this->pdo->prepare('INSERT INTO tablet_geraete (tablet, geraet, zuerst, zuletzt) VALUES (?, ?, ?, ?) ON CONFLICT(tablet, geraet) DO UPDATE SET zuletzt = excluded.zuletzt')->execute([$tablet, $g, $jetzt, $jetzt]);
    }

    /** Wie viele Geräte nutzten dieses Tablet in den letzten Tagen nebeneinander? Nacheinander (Browser, dann Home-Bildschirm) ist normal und zählt nicht. */
    private function geraeteZugleich(string $tablet, int $jetzt): int {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM tablet_geraete a WHERE a.tablet = ? AND a.zuletzt >= CAST(? AS INTEGER) AND EXISTS (SELECT 1 FROM tablet_geraete b WHERE b.tablet = a.tablet AND b.geraet <> a.geraet
            AND b.zuletzt >= CAST(? AS INTEGER) AND MIN(a.zuletzt, b.zuletzt) - MAX(a.zuerst, b.zuerst) >= ' . self::GERAETE_ZUGLEICH . ')');
        $s->execute([$tablet, $jetzt - self::GERAETE_TAGE, $jetzt - self::GERAETE_TAGE]);
        $n = max(1, (int)$s->fetchColumn());
        if ($n > 1) return $n;
        // Viele kurze Kennungen, während ein anderes Gerät durchgehend läuft: Da fragt jemand mit, der sich jedes Mal anders nennt.
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM tablet_geraete a WHERE a.tablet = ? AND EXISTS (SELECT 1 FROM tablet_geraete b WHERE b.tablet = a.tablet AND b.geraet <> a.geraet
            AND b.zuletzt - b.zuerst >= ' . self::GERAETE_ZUGLEICH . ' AND a.zuerst > b.zuerst AND a.zuletzt < b.zuletzt)');
        $s->execute([$tablet]);
        return (int)$s->fetchColumn() >= self::GERAETE_KURZ ? 2 : 1;
    }

    public function tabletBekannt(string $id): bool {
        $s = $this->pdo->prepare('SELECT 1 FROM tablets WHERE id = ?');
        $s->execute([$id]);
        return $s->fetchColumn() !== false;
    }

    /**
     * Das Tablet fragt, ob etwas für es da ist (alle paar Sekunden). „fertig“ nimmt den Auftrag weg (falsches Geburtsdatum zu oft). „laeuft“ = Kennung der
     * Seite „Stimmen Ihre Daten?“, die gerade offen ist: Die Antwort „gilt“ sagt, ob die Praxis sie inzwischen zurückgezogen hat.
     * @return array{0:int, 1:array}
     */
    public function tabletAbholen(string $id, mixed $d, int $jetzt): array {
        $t = $this->tablet($id, is_array($d) ? ($d['token'] ?? null) : null);
        if ($t === null) return [$this->tabletBekannt($id) ? 403 : 404, ['fehler' => 'Dieses Tablet ist nicht (mehr) mit der Praxis verbunden. Bitte den QR-Code in Praxisherz erneut scannen.']];
        if ($jetzt - (int)$t['gesehen'] >= 20) $this->pdo->prepare('UPDATE tablets SET gesehen = ? WHERE id = ?')->execute([$jetzt, $id]);
        $this->geraetMerken($id, $d['geraet'] ?? null, $jetzt);
        $auftrag = null;
        if ($t['einladung'] !== '') {
            $e = $this->einladung((string)$t['einladung'], $jetzt);
            $erledigt = is_string($d['fertig'] ?? null) && hash_equals((string)$t['einladung'], $d['fertig']);
            if ($erledigt || (int)$t['bis'] < $jetzt || $e === null || (int)$e['eingegangen'] > 0) {
                $this->pdo->prepare('UPDATE tablets SET auftrag = \'\', einladung = \'\', bis = 0 WHERE id = ?')->execute([$id]);
            } else {
                $auftrag = ['einladung' => (string)$t['einladung'], 'paket' => json_decode((string)$t['auftrag'], true)];
            }
        }
        $gilt = is_array($d) && is_string($d['laeuft'] ?? null) ? ['gilt' => $this->einladung($d['laeuft'], $jetzt) !== null] : [];
        return [200, ['ok' => true, 'name' => (string)$t['name'], 'praxis' => (string)$t['praxis'], 'bewertung' => $this->umfrage() !== null && !$this->ruht($jetzt), 'auftrag' => $auftrag] + $gilt
            + ((string)($t['bw'] ?? '') !== '' ? ['bw' => json_decode((string)$t['bw'], true)] : [])];
    }

    // ---- Anonyme Bewertung ------------------------------------------------------------------------------------------------------

    /** @return array{0:int, 1:array} */
    public function bewertungOeffnen(int $jetzt): array {
        $u = $this->ruht($jetzt) ? null : $this->umfrage();
        if ($u === null) return [404, ['fehler' => 'Die Bewertung ist zurzeit nicht geöffnet.']];
        // Ticket mit Zufallsteil: Jedes gilt nur einmal, und zwei Patienten in derselben Sekunde bekommen verschiedene.
        $t = $jetzt . '.' . self::BEWERTUNG_ID . '.' . bin2hex(random_bytes(8));
        return [200, $u['inhalt'] + ['schluessel' => $u['schluessel'], 'ticket' => $t . '.' . hash_hmac('sha256', $t, (string)$this->config['ticket']), 'bits' => self::BITS]];
    }

    /**
     * Verschlüsselte Bewertung annehmen. Gespeichert wird nur der Tag, keine Uhrzeit und kein Anschluss; die Bremse zählt je
     * Anschluss (gekürzter Prüfwert) oder je Tablet der Praxis. @return array{0:int, 1:array}
     */
    public function bewertungSenden(mixed $d, string $anschluss, int $jetzt, array $weite = []): array {
        if (!is_array($d)) return [400, ['fehler' => 'Ungültige Anfrage.']];
        if (($d['webseite'] ?? '') !== '') return [200, ['ok' => true]];
        $ticket = self::text($d, 'ticket');
        if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{22})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', $ticket, $m) || $m[2] !== self::BEWERTUNG_ID
            || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2] . '.' . $m[3], (string)$this->config['ticket']), $m[4])) return [400, ['fehler' => 'Die Sitzung ist ungültig. Bitte die Seite neu öffnen.']];
        $alter = $jetzt - (int)$m[1];
        if ($alter < self::BEWERTUNG_MINDEST) return [400, ['fehler' => 'Bitte etwas langsamer – erneut auf „Absenden“ tippen.']];
        if ($alter > self::BEWERTUNG_DAUER) return [400, ['fehler' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu öffnen.']];
        if (!self::powOk($ticket, self::text($d, 'zahl'), self::BITS)) return [400, ['fehler' => 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut absenden.']];
        $paket = $this->paketPruefen($d['paket'] ?? null, self::BEWERTUNG_PAKET);
        if ($paket === null) return [400, ['fehler' => 'Die Angaben sind unvollständig verschlüsselt.']];
        if ($this->ruht($jetzt) || $this->umfrage() === null) return [404, ['fehler' => 'Die Bewertung ist zurzeit nicht geöffnet.']];
        // Ein Tablet der Praxis (viele Patienten, ein Anschluss) hat seine eigene, großzügigere Bremse.
        $tab = is_array($d['tablet'] ?? null) ? $this->tablet(self::text($d['tablet'], 'id'), $d['tablet']['token'] ?? null) : null;
        $einmal = 'tk:' . substr($m[4], 0, 32);
        $voll = $this->pdo->query('SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(paket)), 0) AS z FROM bewertungen')->fetch();
        if ((int)$voll['n'] >= self::BEWERTUNGEN_MAX || (int)$voll['z'] >= self::BEWERTUNGEN_ZEICHEN) return [503, ['fehler' => 'Die Bewertung ist gerade nicht möglich. Bitte später erneut.']];
        if (!$this->erlaubt($einmal, 1, self::BEWERTUNG_DAUER, $jetzt)) return [200, ['ok' => true]];             // doppelt gesendet: nur einmal zählen
        if (!$this->plaetze($tab !== null ? [['bw:t:' . $tab['id'], 60, 400]] : [['bw:' . $anschluss, 20, 60], ...self::mit('bw', $weite)], $jetzt)) return [429, ['fehler' => 'Von hier kamen gerade sehr viele Bewertungen. Bitte später erneut.']];
        if (!$this->zaehlen($einmal, 1, self::BEWERTUNG_DAUER, $jetzt)) return [200, ['ok' => true]];
        $this->pdo->prepare('INSERT INTO bewertungen (paket, tag) VALUES (?, ?)')
            ->execute([(string)json_encode($paket), $jetzt - $jetzt % 86400]);
        return [200, ['ok' => true]];
    }

    // ---- Feste Links ohne Einladung -------------------------------------------------------------------------------------------------

    private const FESTE_ZU = 'Dieser Fragebogen ist zurzeit nicht geöffnet. Bitte wenden Sie sich an Ihre Praxis.';

    /** Eigene Zähler je Art für die größeren Netze. */
    private static function mit(string $art, array $weite): array { return array_map(static fn(array $w): array => [$art . $w[0], $w[1], $w[2]], $weite); }

    private function fester(string $name): ?array {
        if (!preg_match(self::FESTE_NAME, $name)) return null;
        $s = $this->pdo->prepare('SELECT * FROM feste WHERE name = ?');
        $s->execute([$name]);
        return $s->fetch() ?: null;
    }

    /** Bogen eines festen Links mit eigenem Ticket (Zufallsteil: jedes gilt nur einmal). @return array{0:int, 1:array} */
    public function festerOeffnen(string $name, int $jetzt): array {
        $f = $this->ruht($jetzt) ? null : $this->fester($name);
        if ($f === null) return [404, ['fehler' => self::FESTE_ZU]];
        $t = $jetzt . '.' . $f['id'] . '.' . bin2hex(random_bytes(8));
        return [200, $this->bewertungAnbieten((array)json_decode((string)$f['inhalt'], true)) + ['id' => $f['id'], 'stand' => $f['stand'], 'schluessel' => $f['schluessel'],
            'ticket' => $t . '.' . hash_hmac('sha256', $t, (string)$this->config['ticket']), 'bits' => self::BITS]];
    }

    /**
     * Verschlüsselten Bogen annehmen. Der Briefkasten weiß nicht, von wem er ist, und sagt es auch nicht: Die Antwort ist für bekannte und neue Patienten
     * gleich. @return array{0:int, 1:array}
     */
    public function festerSenden(string $name, mixed $d, string $anschluss, int $jetzt, array $weite = []): array {
        if (!is_array($d)) return [400, ['fehler' => 'Ungültige Anfrage.']];
        if (($d['webseite'] ?? '') !== '') return [200, ['ok' => true]];
        $f = $this->ruht($jetzt) ? null : $this->fester($name);
        if ($f === null) return [404, ['fehler' => self::FESTE_ZU]];
        $ticket = self::text($d, 'ticket');
        if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{22})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', $ticket, $m) || $m[2] !== $f['id']
            || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2] . '.' . $m[3], (string)$this->config['ticket']), $m[4])) return [400, ['fehler' => 'Die Sitzung ist ungültig. Bitte die Seite neu öffnen.']];
        $alter = $jetzt - (int)$m[1];
        if ($alter < self::MINDEST) return [400, ['fehler' => 'Bitte etwas langsamer – erneut auf „Absenden“ tippen.']];
        if ($alter > self::TICKET_DAUER) return [400, ['fehler' => 'Die Sitzung ist abgelaufen. Bitte den Link neu öffnen.']];
        if (!self::powOk($ticket, self::text($d, 'zahl'), self::BITS)) return [400, ['fehler' => 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut absenden.']];
        $paket = $this->paketPruefen($d['paket'] ?? null, self::ANTWORT_MAX);
        if ($paket === null) return [400, ['fehler' => 'Die Angaben sind unvollständig verschlüsselt.']];
        $voll = $this->pdo->query('SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(paket)), 0) AS z FROM feste_antworten')->fetch();
        if ((int)$voll['n'] >= self::FESTE_EINGANG_MAX || (int)$voll['z'] >= self::FESTE_EINGANG_ZEICHEN) return [503, ['fehler' => 'Das Absenden ist gerade nicht möglich. Bitte später erneut.']];
        $einmal = 'tk:' . substr($m[4], 0, 32);
        if (!$this->erlaubt($einmal, 1, self::TICKET_DAUER, $jetzt)) return [200, ['ok' => true]];             // doppelt gesendet: nur einmal annehmen
        if (!$this->plaetze([['fl:' . $anschluss, self::FESTE_STUNDE, self::FESTE_TAG], ...self::mit('fl', $weite)], $jetzt)) return [429, ['fehler' => 'Von hier kamen gerade sehr viele Fragebögen. Bitte später erneut.']];
        if (!$this->zaehlen($einmal, 1, self::TICKET_DAUER, $jetzt)) return [200, ['ok' => true]];
        $this->pdo->prepare('INSERT INTO feste_antworten (link, kennung, paket, zeit) VALUES (?, ?, ?, ?)')
            ->execute([$f['id'], rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), (string)json_encode($paket), $jetzt]);
        return [200, ['ok' => true]];
    }

    // ---- Aufräumen auch ohne Abgleich ---------------------------------------------------------------------------------------

    private function zeit(string $name): int {
        $s = $this->pdo->prepare('SELECT zeit FROM zeiten WHERE name = ?');
        $s->execute([$name]);
        return (int)$s->fetchColumn();
    }

    private function zeitSetzen(string $name, int $zeit): void { $this->pdo->prepare('INSERT OR REPLACE INTO zeiten (name, zeit) VALUES (?, ?)')->execute([$name, $zeit]); }

    /** Holt der Praxisserver seit Tagen nichts mehr ab? Dann soll niemand glauben, sein Bogen sei angekommen. */
    public function ruht(int $jetzt): bool { $z = $this->zeit('abgleich'); return $z > 0 && $z < $jetzt - self::RUHT_NACH; }

    /** Höchstens einmal je Stunde bei gewöhnlichen Aufrufen: Die Löschfristen gelten auch, wenn der Praxisserver aus ist oder sich nicht mehr meldet. */
    public function pflege(int $jetzt): void {
        if (abs($jetzt - $this->zeit('pflege')) < 3600) return;
        $this->zeitSetzen('pflege', $jetzt);
        if ($this->zeit('abgleich') === 0) $this->zeitSetzen('abgleich', $jetzt);       // aus der Zeit vor diesem Merker
        $this->aufraeumen($jetzt);
    }

    public function aufraeumen(int $jetzt): void {
        $this->pdo->prepare('DELETE FROM bewertungen WHERE tag < ?')->execute([$jetzt - self::AUFBEWAHREN - 86400]);
        $this->pdo->prepare('DELETE FROM tablet_geraete WHERE zuletzt < ?')->execute([$jetzt - self::GERAETE_TAGE]);
        $this->pdo->prepare('UPDATE tablets SET auftrag = \'\', einladung = \'\', bis = 0 WHERE einladung <> \'\' AND bis < ?')->execute([$jetzt]);
        $this->pdo->prepare('DELETE FROM feste_antworten WHERE zeit < ?')->execute([$jetzt - self::AUFBEWAHREN]);
        $this->pdo->prepare('DELETE FROM einladungen WHERE eingegangen = 0 AND ablauf < ?')->execute([$jetzt]);
        $this->pdo->prepare('DELETE FROM antworten WHERE zeit < ?')->execute([$jetzt - self::AUFBEWAHREN]);
        $this->pdo->exec('DELETE FROM einladungen WHERE eingegangen > 0 AND id NOT IN (SELECT id FROM antworten)');
        // Dokumente: abgesendete so lange wie eine Antwort, nie abgesendete einen Tag und nie länger als ihre Einladung
        $s = $this->pdo->prepare('SELECT DISTINCT einladung FROM dateien WHERE (gesendet = 1 AND zeit < CAST(? AS INTEGER)) OR (gesendet = 0 AND (zeit < CAST(? AS INTEGER) OR einladung NOT IN (SELECT id FROM einladungen)))');
        $s->execute([$jetzt - self::AUFBEWAHREN, $jetzt - self::DATEIEN_OHNE]);
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) $this->dateienWeg((string)$id);
    }

    // ---- Dokumente zu einer Einladung -------------------------------------------------------------------------------------------

    private function dateiPfad(string $einladung, string $datei, int $teil): string { return $this->dateien . '/' . hash('sha256', $einladung . '|' . $datei . '|' . $teil); }

    /** Alle Teile zu einer Einladung löschen, auch angefangene. */
    private function dateienWeg(string $einladung): void {
        $s = $this->pdo->prepare('SELECT datei, teil FROM dateien WHERE einladung = ?');
        $s->execute([$einladung]);
        $teile = $s->fetchAll();
        foreach ($teile as $t) @unlink($this->dateiPfad($einladung, (string)$t['datei'], (int)$t['teil']));
        if ($teile) $this->pdo->prepare('DELETE FROM dateien WHERE einladung = ?')->execute([$einladung]);
    }

    /**
     * Einen verschlüsselten Teil annehmen, nur vor dem Absenden und mit dem Ticket der geöffneten Seite. Kommt derselbe Teil noch einmal (Antwort verloren), ist er schon da.
     * @return array{0:int, 1:array}
     */
    public function dateiAnnehmen(string $id, string $ticket, string $datei, string $teil, string $roh, int $jetzt): array {
        if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{22})\.([0-9a-f]{64})$/D', $ticket, $m) || $m[2] !== $id
            || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], (string)$this->config['ticket']), $m[3])) return [400, ['fehler' => 'Die Sitzung ist ungültig. Bitte den Link neu öffnen.']];
        $e = $this->einladung($id, $jetzt);
        if ($e === null) return [404, ['fehler' => 'Dieser Link ist abgelaufen. Bitte wenden Sie sich an Ihre Praxis.']];
        if ((int)$e['eingegangen'] > 0) return [410, ['fehler' => 'Dieser Fragebogen wurde bereits an die Praxis geschickt.']];
        if ($jetzt - (int)$m[1] > self::TICKET_DAUER) return [400, ['fehler' => 'Die Sitzung ist abgelaufen. Bitte den Link neu öffnen; Ihre Angaben bleiben auf dieser Seite erhalten.']];
        if (!preg_match(self::ID, $datei) || !preg_match('#^(\d{1,2})/(\d{1,2})$#D', $teil, $t) || (int)$t[2] < 1 || (int)$t[2] > self::DATEI_TEILE || (int)$t[1] >= (int)$t[2]
            || strlen($roh) < 29 || strlen($roh) > self::DATEI_TEIL) return [400, ['fehler' => 'Ungültige Anfrage.']];
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $s = $this->pdo->prepare('SELECT COUNT(*) AS n, COUNT(DISTINCT datei) AS d, COALESCE(SUM(groesse), 0) AS z, COALESCE(SUM(datei = ?), 0) AS hier, COALESCE(SUM(datei = ? AND teil = CAST(? AS INTEGER)), 0) AS da,
                COALESCE(SUM(datei = ? AND teile <> CAST(? AS INTEGER)), 0) AS anders FROM dateien WHERE einladung = ?');
            $s->execute([$datei, $datei, (int)$t[1], $datei, (int)$t[2], $id]);
            $da = $s->fetch();
            $pfad = $this->dateiPfad($id, $datei, (int)$t[1]);
            $fehler = null;
            if ((int)$da['anders'] > 0) $fehler = [400, ['fehler' => 'Ungültige Anfrage.']];
            elseif ((int)$da['da'] > 0 && is_file($pfad)) $fehler = [200, ['ok' => true]];
            elseif ((int)$da['hier'] === 0 && (int)$da['d'] >= self::DATEIEN_JE || (int)$da['z'] + strlen($roh) > self::DATEIEN_BYTES) $fehler = [413, ['fehler' => 'Das sind zu viele oder zu große Dokumente.', 'grund' => 'viel']];
            elseif ((int)$this->pdo->query('SELECT COALESCE(SUM(groesse), 0) FROM dateien')->fetchColumn() + strlen($roh) > self::DATEIEN_GESAMT) $fehler = [503, ['fehler' => 'Dokumente lassen sich gerade nicht übertragen. Bitte später erneut.', 'grund' => 'voll']];
            if ($fehler === null) $this->pdo->prepare('INSERT OR REPLACE INTO dateien (einladung, datei, teil, teile, groesse, zeit) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $datei, (int)$t[1], (int)$t[2], strlen($roh), $jetzt]);
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $x) {
            $this->pdo->exec('ROLLBACK');
            throw $x;
        }
        if ($fehler !== null) return $fehler;
        if (!is_dir($this->dateien)) @mkdir($this->dateien, 0700);
        $tmp = $pfad . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $roh) === strlen($roh) && @chmod($tmp, 0600) && @rename($tmp, $pfad)) return [200, ['ok' => true]];
        @unlink($tmp);
        $this->pdo->prepare('DELETE FROM dateien WHERE einladung = ? AND datei = ? AND teil = CAST(? AS INTEGER)')->execute([$id, $datei, (int)$t[1]]);
        return [503, ['fehler' => 'Dokumente lassen sich gerade nicht übertragen. Bitte später erneut.', 'grund' => 'voll']];
    }

    /** Einen Teil für den Praxisserver (Anfrage ist schon geprüft). Nur Abgesendetes; null = gibt es hier nicht (mehr). */
    public function dateiHolen(mixed $d): ?string {
        $id = is_array($d) ? self::text($d, 'einladung') : '';
        $datei = is_array($d) ? self::text($d, 'datei') : '';
        $teil = is_array($d) && is_int($d['teil'] ?? null) ? $d['teil'] : -1;
        if (!preg_match(self::ID, $id) || !preg_match(self::ID, $datei)) return null;
        $s = $this->pdo->prepare('SELECT groesse FROM dateien WHERE einladung = ? AND datei = ? AND teil = CAST(? AS INTEGER) AND gesendet = 1');
        $s->execute([$id, $datei, $teil]);
        $groesse = $s->fetchColumn();
        $roh = $groesse === false ? false : @file_get_contents($this->dateiPfad($id, $datei, $teil));
        return is_string($roh) && strlen($roh) === (int)$groesse ? $roh : null;
    }

    // ---- Erinnerungen abbestellen ---------------------------------------------------------------------------------------------

    /**
     * „Keine Erinnerungen mehr“ ($stand weg) bzw. „War ein Versehen“ (doch). Der Briefkasten kennt weder Namen noch gültige Kennungen; der Praxisserver
     * übernimmt nur Kennungen, die er selbst verschickt hat. Deshalb klingt die Antwort immer gleich.
     */
    public function abbestellen(string $id, string $stand, string $anschluss, int $jetzt, array $weite = []): array {
        if (!preg_match(self::ID, $id) || !in_array($stand, ['weg', 'doch'], true)) return [404, ['fehler' => 'Unbekannte Adresse.']];
        if (!$this->plaetze([['abm:' . $anschluss, 40, 200], ...self::mit('abm', $weite)], $jetzt)) return [429, ['fehler' => 'Zu viele Versuche. Bitte später erneut.']];
        $this->pdo->prepare('DELETE FROM abbestellt WHERE zeit < ?')->execute([$jetzt - self::AUFBEWAHREN]);
        $s = $this->pdo->prepare('INSERT INTO abbestellt (id, stand, zeit) SELECT ?, ?, CAST(? AS INTEGER) WHERE (SELECT COUNT(*) FROM abbestellt WHERE id <> ?) < CAST(? AS INTEGER) ON CONFLICT(id) DO UPDATE SET stand = excluded.stand, zeit = excluded.zeit');
        $s->execute([$id, $stand, $jetzt, $id, self::ABBESTELLT_MAX]);
        return $s->rowCount() === 1 ? [200, ['ok' => true]] : [503, ['fehler' => 'Das hat gerade nicht geklappt. Bitte rufen Sie uns an.']];
    }

    // ---- Patientenseite -------------------------------------------------------------------------------------------------------

    private function einladung(string $id, int $jetzt): ?array {
        if (!preg_match(self::ID, $id)) return null;
        $s = $this->pdo->prepare('SELECT * FROM einladungen WHERE id = ?');
        $s->execute([$id]);
        $e = $s->fetch();
        if (!$e) return null;
        if ((int)$e['eingegangen'] === 0 && (int)$e['ablauf'] < $jetzt) return null;
        return $e;
    }

    /**
     * Bremse für Öffnen und Absenden einer Einladung: Unbekannte Kennungen zählen für sich, bekannte je Link. So kann niemand im selben WLAN (gleiche Internetadresse
     * wie die Praxis) mit erfundenen Adressen die echten Fragebögen aufhalten.
     */
    public function linkErlaubt(string $art, string $id, string $anschluss, int $max, int $jetzt): bool {
        return $this->zaehlen($art . ':' . $anschluss . ($this->einladung($id, $jetzt) !== null ? ':' . $id : ''), $max, 3600, $jetzt);
    }

    /** Auftrag „Stimmen Ihre Daten?“ (nur am Tablet)? Der Inhalt sagt nur die Art, nie Angaben. */
    private static function istDaten(array $e): bool {
        return (json_decode((string)$e['inhalt'], true)['bogen']['daten'] ?? false) === true;
    }

    public function ticket(string $id, int $jetzt): string {
        $t = $jetzt . '.' . $id;
        return $t . '.' . hash_hmac('sha256', $t, (string)$this->config['ticket']);
    }

    public static function powOk(string $ticket, string $zahl, int $bits): bool {
        if (!preg_match('/^\d{1,9}$/D', $zahl)) return false;
        $h = hash('sha256', $ticket . ':' . $zahl, true);
        $voll = intdiv($bits, 8);
        for ($i = 0; $i < $voll; $i++) if ($h[$i] !== "\0") return false;
        $rest = $bits % 8;
        return $rest === 0 || (ord($h[$voll]) >> (8 - $rest)) === 0;
    }

    /**
     * Fragebogen öffnen. Mit SMS-Code erst nach richtigem Code (höchstens 5 Versuche, danach gesperrt).
     * @return array{0:int, 1:array} HTTP-Status und Antwort
     */
    public function oeffnen(string $id, string $code, int $jetzt): array {
        $e = $this->einladung($id, $jetzt);
        if ($e === null) return [404, ['fehler' => 'Dieser Link ist abgelaufen oder ungültig. Bitte wenden Sie sich an Ihre Praxis.']];
        if ((int)$e['eingegangen'] > 0) return [410, ['fehler' => 'Dieser Fragebogen wurde bereits ausgefüllt und an die Praxis geschickt. Vielen Dank!']];
        $inhalt = json_decode($e['inhalt'], true);
        if ($e['sms'] !== '') {
            $gesperrt = [423, ['fehler' => 'Der Code wurde zu oft falsch eingegeben. Bitte wenden Sie sich an Ihre Praxis.']];
            if ((int)$e['versuche'] >= self::SMS_VERSUCHE) return $gesperrt;
            $code = preg_replace('/\D/', '', $code) ?? '';
            if ($code === '') return [403, ['sms' => true, 'praxis' => (string)($inhalt['praxis'] ?? '')]];
            // Zuerst den Versuch belegen, dann prüfen: Viele gleichzeitige Anfragen bekommen so zusammen nicht mehr als SMS_VERSUCHE Versuche.
            $s = $this->pdo->prepare('UPDATE einladungen SET versuche = versuche + 1 WHERE id = ? AND versuche < ' . self::SMS_VERSUCHE);
            $s->execute([$id]);
            if ($s->rowCount() !== 1) return $gesperrt;
            if (password_verify($code, $e['sms'])) {
                $this->pdo->prepare('UPDATE einladungen SET versuche = versuche - 1 WHERE id = ? AND versuche > 0')->execute([$id]);   // richtig: kein Fehlversuch
            } else {
                $rest = self::SMS_VERSUCHE - (int)$e['versuche'] - 1;
                return [$rest > 0 ? 403 : 423, ['sms' => true, 'praxis' => (string)($inhalt['praxis'] ?? ''),
                    'fehler' => $rest > 0 ? 'Der Code stimmt nicht. Noch ' . $rest . ($rest === 1 ? ' Versuch.' : ' Versuche.') : 'Der Code wurde zu oft falsch eingegeben. Bitte wenden Sie sich an Ihre Praxis.']];
            }
        }
        $rest = ['ablauf' => (int)$e['ablauf'], 'ticket' => $this->ticket($id, $jetzt), 'bits' => self::BITS];
        // Verschlüsselt: ob die Bewertung geöffnet ist, sagt „bewertung“; der Browser bietet sie danach an
        if (isset($inhalt['paket'])) return [200, ['praxis' => (string)($inhalt['praxis'] ?? ''), 'paket' => $inhalt['paket'], 'bewertung' => $this->umfrage() !== null] + $rest];
        $inhalt = $this->bewertungAnbieten($inhalt);
        return [200, ['praxis' => (string)($inhalt['praxis'] ?? ''), 'titel' => (string)($inhalt['titel'] ?? ''), 'bogen' => $inhalt['bogen'] ?? [], 'schluessel' => $e['schluessel']] + $rest];
    }

    /** Verschlüsselte Antwort annehmen (einmal je Einladung). @return array{0:int, 1:array} */
    public function senden(string $id, mixed $d, int $jetzt): array {
        if (!is_array($d)) return [400, ['fehler' => 'Ungültige Anfrage.']];
        if (($d['webseite'] ?? '') !== '') return [200, ['ok' => true]];                     // Fangfeld: still verwerfen
        $ticket = self::text($d, 'ticket');
        if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{22})\.([0-9a-f]{64})$/D', $ticket, $m) || $m[2] !== $id
            || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], (string)$this->config['ticket']), $m[3])) return [400, ['fehler' => 'Die Sitzung ist ungültig. Bitte den Link neu öffnen.']];
        // Zuerst, ob es sie noch gibt: Wer eine zurückgezogene Seite absendet, soll nicht lesen, er sei zu schnell gewesen.
        $e = $this->einladung($id, $jetzt);
        if ($e === null) return [404, ['fehler' => 'Dieser Link ist abgelaufen. Bitte wenden Sie sich an Ihre Praxis.']];
        if ((int)$e['eingegangen'] > 0) return [410, ['fehler' => 'Dieser Fragebogen wurde bereits an die Praxis geschickt.']];
        $alter = $jetzt - (int)$m[1];
        if ($alter < self::DATEN_MINDEST || $alter < self::MINDEST && !self::istDaten($e)) return [400, ['fehler' => 'Bitte etwas langsamer – erneut auf „Absenden“ tippen.']];
        if ($alter > self::TICKET_DAUER) return [400, ['fehler' => 'Die Sitzung ist abgelaufen. Bitte den Link neu öffnen; Ihre Angaben bleiben auf dieser Seite erhalten.']];
        if (!self::powOk($ticket, self::text($d, 'zahl'), self::BITS)) return [400, ['fehler' => 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut absenden.']];
        $paket = $this->paketPruefen($d['paket'] ?? null, self::ANTWORT_MAX);
        if ($paket === null) return [400, ['fehler' => 'Die Angaben sind unvollständig verschlüsselt.']];
        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT OR REPLACE INTO antworten (id, paket, zeit) VALUES (?, ?, ?)')
            ->execute([$id, (string)json_encode($paket), $jetzt]);
        $this->pdo->prepare('UPDATE einladungen SET eingegangen = ?, inhalt = \'{}\', sms = \'\' WHERE id = ?')->execute([$jetzt, $id]);
        $this->pdo->prepare('UPDATE tablets SET auftrag = \'\', einladung = \'\', bis = 0 WHERE einladung = ?')->execute([$id]);
        $this->pdo->prepare('UPDATE dateien SET gesendet = 1, zeit = ? WHERE einladung = ?')->execute([$jetzt, $id]);
        $this->pdo->commit();
        return [200, ['ok' => true]];
    }
}
