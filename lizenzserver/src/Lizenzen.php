<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Lizenzen des Lizenzservers: Schlüssel ausstellen, prüfen, sperren. Gespeichert wird nur der SHA-256-Wert des Schlüssels,
 * der Schlüssel selbst wird genau einmal beim Ausstellen angezeigt. Antworten an Praxisserver sind mit Ed25519 signiert.
 */
final class Lizenzen {
    public const FORMAT = 'praxisherz-lizenz-1';
    public const MUSTER = '/^PH(-[A-HJ-NP-Z2-9]{5}){5}$/D';
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private \PDO $db;
    /** Liefert zu einer Lizenz-Nummer die Abo-Auskunft (Abos::auskunft); gesetzt von public/index.php. Ohne sie gibt es keine Abo-Angaben. */
    public ?\Closure $abo = null;

    /**
     * Eine gemeinsame Verbindung je Datenbankdatei für alle Klassen des Lizenzservers (Lizenzen, Abos, Tarife, Partner, Protokoll).
     * Getrennte Verbindungen zur selben Datei sperrten sich gegenseitig („database is locked“).
     */
    public static function verbindung(string $datei): \PDO {
        static $offen = [];
        if (!isset($offen[$datei])) {
            $db = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
            $db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
            $offen[$datei] = $db;
        }
        return $offen[$datei];
    }

    public function __construct(string $datei, private string $signierschluessel) {
        $this->db = self::verbindung($datei);
        $this->db->exec('CREATE TABLE IF NOT EXISTS lizenzen (id INTEGER PRIMARY KEY, hash TEXT NOT NULL UNIQUE, kurz TEXT NOT NULL, praxis TEXT NOT NULL, typ TEXT NOT NULL,
            gueltig_bis INTEGER NOT NULL DEFAULT 0, gesperrt INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT \'\', erstellt INTEGER NOT NULL,
            server TEXT NOT NULL DEFAULT \'\', zuletzt INTEGER NOT NULL DEFAULT 0, version TEXT NOT NULL DEFAULT \'\')');
        $this->db->exec('CREATE TABLE IF NOT EXISTS bremse (wer TEXT NOT NULL, zeit INTEGER NOT NULL)');
        // Höchste je vergebene Lizenznummer: Nummern gelöschter Lizenzen werden nie neu vergeben (Abo, Zahlungen, Werbung hängen an der Nummer).
        $this->db->exec('CREATE TABLE IF NOT EXISTS lizenz_nummer (nr INTEGER NOT NULL)');
        @chmod($datei, 0600);
    }

    public static function hash(string $schluessel): string { return hash('sha256', 'praxisherz-lizenz:' . $schluessel); }

    /** Neue Lizenz; liefert den Schlüssel (nur jetzt sichtbar). $bis: letzter gültiger Tag als Zeitstempel (Tagesende) oder 0 = unbefristet. */
    public function ausstellen(string $praxis, string $typ, int $bis, string $notiz = ''): string {
        $praxis = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $praxis) ?? '');
        if ($praxis === '' || mb_strlen($praxis) > 120) throw new Fehler('Bitte einen Praxisnamen angeben (höchstens 120 Zeichen).');
        if (!in_array($typ, ['demo', 'voll'], true)) throw new Fehler('Unbekannte Art der Lizenz.');
        if ($typ === 'demo' && $bis <= 0) throw new Fehler('Ein Demo-Schlüssel braucht ein Ablaufdatum.');
        if ($bis !== 0 && $bis < time()) throw new Fehler('Das Ablaufdatum liegt in der Vergangenheit.');
        $s = 'PH';
        for ($i = 0; $i < 25; $i++) $s .= ($i % 5 === 0 ? '-' : '') . self::ALPHABET[random_int(0, 31)];
        $eigene = !$this->db->inTransaction();
        if ($eigene) $this->db->beginTransaction();
        try {
            $nr = $this->hoechsteNummer() + 1;
            $this->db->prepare('INSERT INTO lizenzen (id,hash,kurz,praxis,typ,gueltig_bis,notiz,erstellt) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$nr, self::hash($s), substr($s, -5), $praxis, $typ, $bis, mb_substr(trim($notiz), 0, 500), time()]);
            $this->nummerMerken($nr);
            if ($eigene) $this->db->commit();
        } catch (\Throwable $f) {
            if ($eigene && $this->db->inTransaction()) $this->db->rollBack();
            throw $f;
        }
        return $s;
    }

    /** Höchste je vergebene Nummer – auch aus Tabellen, die an einer (vielleicht früher gelöschten) Lizenz hängen. */
    private function hoechsteNummer(): int {
        $nr = max((int)$this->db->query('SELECT COALESCE(MAX(nr),0) FROM lizenz_nummer')->fetchColumn(), (int)$this->db->query('SELECT COALESCE(MAX(id),0) FROM lizenzen')->fetchColumn());
        foreach (['abos' => 'lizenz', 'zahlungen' => 'lizenz'] as $tabelle => $spalte) {
            try { $nr = max($nr, (int)$this->db->query("SELECT COALESCE(MAX($spalte),0) FROM $tabelle")->fetchColumn()); } catch (\PDOException) {}
        }
        return $nr;
    }

    private function nummerMerken(int $nr): void {
        $this->db->exec('DELETE FROM lizenz_nummer');
        $this->db->prepare('INSERT INTO lizenz_nummer (nr) VALUES (?)')->execute([$nr]);
    }

    public function liste(): array { return $this->db->query('SELECT * FROM lizenzen ORDER BY erstellt DESC, id DESC')->fetchAll(); }

    public function eine(int $id): ?array {
        $q = $this->db->prepare('SELECT * FROM lizenzen WHERE id=?');
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    public function sperren(int $id, bool $gesperrt): void { $this->db->prepare('UPDATE lizenzen SET gesperrt=? WHERE id=?')->execute([(int)$gesperrt, $id]); }

    public function verlaengern(int $id, int $bis): void {
        $l = $this->eine($id) ?? throw new Fehler('Lizenz nicht gefunden.');
        if ($l['typ'] === 'demo' && $bis <= 0) throw new Fehler('Ein Demo-Schlüssel braucht ein Ablaufdatum.');
        $this->db->prepare('UPDATE lizenzen SET gueltig_bis=? WHERE id=?')->execute([max(0, $bis), $id]);
    }

    /** Demo in Vollschlüssel umwandeln (der Schlüssel bleibt gleich). */
    public function umwandeln(int $id, int $bis = 0): void { $this->db->prepare("UPDATE lizenzen SET typ='voll', gueltig_bis=? WHERE id=?")->execute([max(0, $bis), $id]); }

    /** Bindung an einen Server lösen (Praxis hat den Server neu aufgesetzt). */
    public function serverLoesen(int $id): void { $this->db->prepare("UPDATE lizenzen SET server='' WHERE id=?")->execute([$id]); }

    public function loeschen(int $id): void {
        $this->nummerMerken($this->hoechsteNummer());
        $this->db->prepare('DELETE FROM lizenzen WHERE id=?')->execute([$id]);
    }

    /**
     * Stand eines Schlüssels für den Server `$server` (32 Hex-Zeichen): gueltig | abgelaufen | gesperrt | anderer-server | unbekannt.
     * Ein gültiger Schlüssel wird beim ersten Mal an den Server gebunden.
     */
    public function stand(string $schluessel, string $server, string $version = ''): array {
        $leer = ['status' => 'unbekannt', 'praxis' => '', 'typ' => '', 'gueltig_bis' => 0];
        if (!preg_match(self::MUSTER, $schluessel) || !preg_match('/^[0-9a-f]{32}$/D', $server)) return $leer;
        $q = $this->db->prepare('SELECT * FROM lizenzen WHERE hash=?');
        $q->execute([self::hash($schluessel)]);
        $l = $q->fetch();
        $q->closeCursor();      // sonst bliebe das Lesen offen, und das Schreiben unten scheiterte bei gleichzeitigen Anfragen („database is locked“)
        if (!$l) return $leer;
        $out = ['praxis' => $l['praxis'], 'typ' => $l['typ'], 'gueltig_bis' => (int)$l['gueltig_bis']];
        $out['nr'] = (int)$l['id'];
        if ((int)$l['gesperrt'] === 1) return ['status' => 'gesperrt'] + $out;
        // Zuerst, zu welchem Server der Schlüssel gehört: Auch eine abgelaufene Lizenz verwaltet nur er.
        if ($l['server'] !== '' && !hash_equals($l['server'], $server)) return ['status' => 'anderer-server'] + $out;
        if ((int)$l['gueltig_bis'] !== 0 && time() > (int)$l['gueltig_bis']) return ['status' => 'abgelaufen'] + $out;
        $this->db->prepare('UPDATE lizenzen SET server=?, zuletzt=?, version=? WHERE id=?')
            ->execute([$server, time(), preg_match('/^[0-9A-Za-z.-]{1,40}$/D', $version) ? $version : $l['version'], $l['id']]);
        // Abo pausiert: Die Lizenz ist dem Datum nach gültig, die Praxis hat die Nutzung aber ausgesetzt (die Basis sperrt sofort, ohne Frist).
        if ($this->abo && (($this->abo)((int)$l['id'])['stand'] ?? '') === 'pausiert') return ['status' => 'pausiert'] + $out;
        return ['status' => 'gueltig'] + $out;
    }

    /** Vom Abo: Laufzeit der Lizenz auf das bezahlte Ende (mit Puffer) setzen; ein Demo-Schlüssel wird dabei zum Vollschlüssel. Nie verkürzen. */
    public function laufzeit(int $id, int $bis): void {
        $this->db->prepare("UPDATE lizenzen SET typ='voll', gueltig_bis=MAX(gueltig_bis, ?) WHERE id=? AND gueltig_bis<>0")->execute([$bis, $id]);
    }

    /** Signierte Antwort für den Praxisserver: {daten: Base64 des JSON-Texts, signatur: Base64 der Ed25519-Signatur über genau diesen Text}. */
    public function antwort(string $schluessel, string $server, string $nonce, string $version = ''): array {
        $stand = $this->stand($schluessel, $server, $version);
        $nr = (int)($stand['nr'] ?? 0);
        unset($stand['nr']);
        if ($nr > 0 && $this->abo) $stand['abo'] = ($this->abo)($nr);
        $daten = json_encode(['format' => self::FORMAT, 'server' => $server, 'nonce' => $nonce, 'geprueft' => time()] + $stand, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return ['daten' => base64_encode($daten), 'signatur' => base64_encode(sodium_crypto_sign_detached($daten, $this->signierschluessel))];
    }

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

    /** Bremse gegen Ausprobieren: höchstens $max Einträge je $wer in $sekunden. true = noch erlaubt. */
    public function erlaubt(string $wer, int $max, int $sekunden): bool {
        $this->db->prepare('DELETE FROM bremse WHERE zeit < ?')->execute([time() - 86400]);
        $q = $this->db->prepare('SELECT COUNT(*) AS n FROM bremse WHERE wer=? AND zeit>?');
        $q->execute([$wer, time() - $sekunden]);
        return (int)$q->fetch()['n'] < $max;
    }

    /** Prüfen und zählen in einem Schritt, damit gleichzeitige Versuche einzeln zählen. 0 = Grenze erreicht, sonst die Nummer des Eintrags (für erlassen()). */
    public function versuch(string $wer, int $max, int $sekunden): int {
        $q = $this->db->prepare('INSERT INTO bremse (wer,zeit) SELECT ?, CAST(? AS INTEGER) WHERE (SELECT COUNT(*) FROM bremse WHERE wer=? AND zeit>CAST(? AS INTEGER)) < CAST(? AS INTEGER)');
        $q->execute([$wer, time(), $wer, time() - $sekunden, $max]);
        return $q->rowCount() > 0 ? (int)$this->db->lastInsertId() : 0;
    }

    /** Der Versuch war richtig und zählt nicht. */
    public function erlassen(int $nr): void { $this->db->prepare('DELETE FROM bremse WHERE rowid=?')->execute([$nr]); }

    public function merken(string $wer): void { $this->db->prepare('INSERT INTO bremse (wer,zeit) VALUES (?,?)')->execute([$wer, time()]); }

    /** Öffentlicher Schlüssel als PEM (für installer/lizenz/keys im Repository). */
    public static function pem(string $oeffentlich): string {
        return "-----BEGIN PUBLIC KEY-----\n" . base64_encode(hex2bin('302a300506032b6570032100') . $oeffentlich) . "\n-----END PUBLIC KEY-----\n";
    }
}

final class Fehler extends \RuntimeException {}
