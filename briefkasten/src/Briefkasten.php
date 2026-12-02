<?php
declare(strict_types=1);
namespace Praxisherz\Briefkasten;

final class Fehler extends \RuntimeException {}

/**
 * Briefkasten für Fragebögen (Modul „Fragebogen“ von Praxisherz). Liegt auf einer eigenen Subdomain der Praxis und kennt keine
 * Patientendaten im Klartext:
 *  - Der Praxisserver legt Einladungen ab (Kennung, Ablauf, öffentlicher Schlüssel nur für diese Einladung, Aufbau des Fragebogens,
 *    ggf. Prüfwert des SMS-Codes) und holt die Antworten ab (POST /v1/abgleich, HMAC-unterschrieben, ausgehend vom Praxisserver).
 *  - Der Browser des Patienten verschlüsselt seine Antworten (ECDH P-256, HKDF-SHA-256, AES-256-GCM). Hier liegt nur Geheimtext.
 *  - Nach der Quittung des Praxisservers wird alles gelöscht; Einladungen enden mit ihrem Ablauf, nicht abgeholte Antworten nach 30 Tagen.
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
    public const AUFBEWAHREN = 30 * 86400;  // nicht abgeholte Antworten
    public const EINLADUNGEN_MAX = 5000;
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private \PDO $pdo;

    /** @param array{geheim:string, ticket:string, salz:string} $config */
    public function __construct(string $datei, private array $config) {
        $neu = !is_file($datei);
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS einladungen (id TEXT PRIMARY KEY, inhalt TEXT NOT NULL, schluessel TEXT NOT NULL, ablauf INTEGER NOT NULL,
            sms TEXT NOT NULL DEFAULT \'\', versuche INTEGER NOT NULL DEFAULT 0, eingegangen INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS antworten (id TEXT PRIMARY KEY, paket TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS zaehler (name TEXT NOT NULL, zeit INTEGER NOT NULL)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS zaehler_name ON zaehler (name, zeit)');
    }

    // ---- Bremse (Adressen nur als gekürzter Prüfwert mit geheimem Salz) ------------------------------------------------------

    public function anschluss(string $ip): string { return substr(hash_hmac('sha256', $ip, (string)$this->config['salz']), 0, 20); }

    public function erlaubt(string $name, int $max, int $dauer, int $jetzt): bool {
        $this->pdo->prepare('DELETE FROM zaehler WHERE zeit < ?')->execute([$jetzt - 86400]);
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM zaehler WHERE name = ? AND zeit >= ?');
        $s->execute([$name, $jetzt - $dauer]);
        return (int)$s->fetchColumn() < $max;
    }

    public function merken(string $name, int $jetzt): void { $this->pdo->prepare('INSERT INTO zaehler (name, zeit) VALUES (?, ?)')->execute([$name, $jetzt]); }

    // ---- Abgleich mit dem Praxisserver ---------------------------------------------------------------------------------------

    public static function signatur(string $geheim, int $zeit, string $koerper): string { return hash_hmac('sha256', $zeit . "\n" . $koerper, $geheim); }

    /** Unterschrift prüfen (5 Minuten Spielraum, jede Unterschrift nur einmal). Wirft Fehler mit Grund. */
    public function pruefen(string $koerper, string $zeit, string $signatur, int $jetzt): void {
        if (!preg_match('/^\d{9,11}$/D', $zeit) || abs($jetzt - (int)$zeit) > 300) throw new Fehler('Uhrzeit des Praxisservers weicht ab oder fehlt.');
        if (!preg_match('/^[0-9a-f]{64}$/D', $signatur) || !hash_equals(self::signatur((string)$this->config['geheim'], (int)$zeit, $koerper), $signatur)) throw new Fehler('Unterschrift stimmt nicht (Verbindungsschlüssel prüfen).');
        $merk = 'sig:' . substr($signatur, 0, 32);
        if (!$this->erlaubt($merk, 1, 900, $jetzt)) throw new Fehler('Diese Anfrage wurde schon verarbeitet.');
        $this->merken($merk, $jetzt);
        $d = json_decode($koerper, true);
        if (!is_array($d) || (int)($d['zeit'] ?? 0) !== (int)$zeit) throw new Fehler('Ungültige Anfrage.');
    }

    /** Öffentlicher Schlüssel als SPKI (Base64) einer P-256-Kurve, sonst Fehler. */
    public static function schluesselPruefen(mixed $s): string {
        $der = is_string($s) ? base64_decode($s, true) : false;
        if ($der === false || strlen($der) !== 91 || !str_starts_with(bin2hex($der), self::SPKI_P256)) throw new Fehler('Schlüssel ungültig.');
        return base64_encode($der);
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
            }
            $anzahl = (int)$this->pdo->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
            foreach (array_slice(is_array($d['neu'] ?? null) ? $d['neu'] : [], 0, 200) as $e) {
                if (!is_array($e) || !is_string($e['id'] ?? null) || !preg_match(self::ID, $e['id'])) throw new Fehler('Einladung ungültig.');
                $ablauf = (int)($e['ablauf'] ?? 0);
                if ($ablauf <= $jetzt || $ablauf > $jetzt + 120 * 86400) throw new Fehler('Ablauf der Einladung ungültig.');
                $inhalt = $e['inhalt'] ?? null;
                if (!is_array($inhalt) || !is_array($inhalt['bogen'] ?? null)) throw new Fehler('Fragebogen fehlt.');
                $json = (string)json_encode(['praxis' => mb_substr((string)($inhalt['praxis'] ?? ''), 0, 120), 'titel' => mb_substr((string)($inhalt['titel'] ?? ''), 0, 120), 'bogen' => $inhalt['bogen']],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (strlen($json) > self::BOGEN_MAX) throw new Fehler('Fragebogen zu groß.');
                $sms = (string)($e['sms'] ?? '');
                if ($sms !== '' && (!str_starts_with($sms, '$2y$') && !str_starts_with($sms, '$argon2') || strlen($sms) > 200)) throw new Fehler('Prüfwert des SMS-Codes ungültig.');
                $alt = $this->pdo->prepare('SELECT eingegangen FROM einladungen WHERE id = ?');
                $alt->execute([$e['id']]);
                $war = $alt->fetchColumn();
                if ($war !== false && (int)$war > 0) continue;                        // schon beantwortet: nicht überschreiben
                if ($war === false && ++$anzahl > self::EINLADUNGEN_MAX) throw new Fehler('Zu viele offene Einladungen im Briefkasten.');
                $this->pdo->prepare('INSERT OR REPLACE INTO einladungen (id, inhalt, schluessel, ablauf, sms, versuche, eingegangen, erstellt) VALUES (?, ?, ?, ?, ?, 0, 0, ?)')
                    ->execute([$e['id'], $json, self::schluesselPruefen($e['schluessel'] ?? null), $ablauf, $sms, $jetzt]);
            }
            $this->aufraeumen($jetzt);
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
        return ['ok' => true, 'antworten' => $liste, 'offen' => array_map('strval', $offen), 'mehr' => $mehr];
    }

    public function aufraeumen(int $jetzt): void {
        $this->pdo->prepare('DELETE FROM einladungen WHERE eingegangen = 0 AND ablauf < ?')->execute([$jetzt]);
        $this->pdo->prepare('DELETE FROM antworten WHERE zeit < ?')->execute([$jetzt - self::AUFBEWAHREN]);
        $this->pdo->exec('DELETE FROM einladungen WHERE eingegangen > 0 AND id NOT IN (SELECT id FROM antworten)');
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
            if ((int)$e['versuche'] >= self::SMS_VERSUCHE) return [423, ['fehler' => 'Der Code wurde zu oft falsch eingegeben. Bitte wenden Sie sich an Ihre Praxis.']];
            $code = preg_replace('/\D/', '', $code) ?? '';
            if ($code === '') return [403, ['sms' => true, 'praxis' => (string)($inhalt['praxis'] ?? '')]];
            if (!password_verify($code, $e['sms'])) {
                $this->pdo->prepare('UPDATE einladungen SET versuche = versuche + 1 WHERE id = ?')->execute([$id]);
                $rest = self::SMS_VERSUCHE - (int)$e['versuche'] - 1;
                return [$rest > 0 ? 403 : 423, ['sms' => true, 'praxis' => (string)($inhalt['praxis'] ?? ''),
                    'fehler' => $rest > 0 ? 'Der Code stimmt nicht. Noch ' . $rest . ($rest === 1 ? ' Versuch.' : ' Versuche.') : 'Der Code wurde zu oft falsch eingegeben. Bitte wenden Sie sich an Ihre Praxis.']];
            }
        }
        return [200, ['praxis' => (string)($inhalt['praxis'] ?? ''), 'titel' => (string)($inhalt['titel'] ?? ''), 'bogen' => $inhalt['bogen'] ?? [], 'schluessel' => $e['schluessel'],
            'ablauf' => (int)$e['ablauf'], 'ticket' => $this->ticket($id, $jetzt), 'bits' => self::BITS]];
    }

    /** Verschlüsselte Antwort annehmen (einmal je Einladung). @return array{0:int, 1:array} */
    public function senden(string $id, mixed $d, int $jetzt): array {
        if (!is_array($d)) return [400, ['fehler' => 'Ungültige Anfrage.']];
        if (($d['webseite'] ?? '') !== '') return [200, ['ok' => true]];                     // Fangfeld: still verwerfen
        $ticket = (string)($d['ticket'] ?? '');
        if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{22})\.([0-9a-f]{64})$/D', $ticket, $m) || $m[2] !== $id
            || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], (string)$this->config['ticket']), $m[3])) return [400, ['fehler' => 'Die Sitzung ist ungültig. Bitte den Link neu öffnen.']];
        $alter = $jetzt - (int)$m[1];
        if ($alter < self::MINDEST) return [400, ['fehler' => 'Bitte etwas langsamer – erneut auf „Absenden“ tippen.']];
        if ($alter > self::TICKET_DAUER) return [400, ['fehler' => 'Die Sitzung ist abgelaufen. Bitte den Link neu öffnen; Ihre Angaben bleiben auf dieser Seite erhalten.']];
        if (!self::powOk($ticket, (string)($d['zahl'] ?? ''), self::BITS)) return [400, ['fehler' => 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut absenden.']];
        $p = $d['paket'] ?? null;
        $epk = is_array($p) ? base64_decode((string)($p['epk'] ?? ''), true) : false;
        $iv = is_array($p) ? base64_decode((string)($p['iv'] ?? ''), true) : false;
        $ct = is_array($p) && is_string($p['ct'] ?? null) && strlen($p['ct']) <= self::ANTWORT_MAX ? base64_decode($p['ct'], true) : false;
        if (($p['v'] ?? null) !== 1 || $epk === false || strlen($epk) !== 65 || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17) return [400, ['fehler' => 'Die Angaben sind unvollständig verschlüsselt.']];
        $e = $this->einladung($id, $jetzt);
        if ($e === null) return [404, ['fehler' => 'Dieser Link ist abgelaufen. Bitte wenden Sie sich an Ihre Praxis.']];
        if ((int)$e['eingegangen'] > 0) return [410, ['fehler' => 'Dieser Fragebogen wurde bereits an die Praxis geschickt.']];
        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT OR REPLACE INTO antworten (id, paket, zeit) VALUES (?, ?, ?)')
            ->execute([$id, (string)json_encode(['v' => 1, 'epk' => base64_encode($epk), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct)]), $jetzt]);
        $this->pdo->prepare('UPDATE einladungen SET eingegangen = ?, inhalt = \'{}\', sms = \'\' WHERE id = ?')->execute([$jetzt, $id]);
        $this->pdo->commit();
        return [200, ['ok' => true]];
    }
}
