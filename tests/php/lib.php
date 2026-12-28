<?php
declare(strict_types=1);
// Gemeinsame Hilfen für die PHP-Tests der Basis. Nur erfundene Testdaten, Adressen aus 192.0.2.0/24 und example.org.
require dirname(__DIR__, 2) . '/core/php/bootstrap.php';

use Praxisherz\Core\{AuditLog, Auth, Config, Database, Modules, Passkeys, Problem, Secrets, Users};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

/** Erwartet Problem mit HTTP-Status; liefert die Meldung. */
function problem(callable $fn, int $http, string $message): string {
    try { $fn(); } catch (Problem $e) {
        check($e->http === $http, $message . ' (HTTP ' . $e->http . ': ' . $e->getMessage() . ')');
        return $e->getMessage();
    }
    throw new RuntimeException($message . ' (kein Fehler)');
}

/** Erfundene Regeln eines Hausarztvertrags für Hausbesuche in diesen Ordner legen (Ziffern::$zusatz); die echten liegen nie im Repository. */
function hzv_beispiel(string $ordner): array {
    $weg = ['von' => 'arzt', 'besuch' => ['01410', '01411', '01412', '01415', '01418']];
    $kv = ['system' => 'ebm', 'land' => 'BY', 'gruppe' => 'weg', 'grund' => 'erfunden', 'offen' => true, 'vor' => true, 'nicht' => ['01413'], 'quelle' => 'BSP', 'rang' => 1];
    $d = ['format' => 'praxisherz-ziffern', 'version' => 1, 'gueltig_ab' => '2027-01-01', 'geprueft' => '2026-12-28', 'stand' => 'erfunden', 'quellen' => ['BSP' => 'erfunden'],
    'nie' => ['09999' => 'Setzt die KV zu (erfunden).'],
    'zonen' => ['land' => 'BY', 'stand' => 'erfunden', 'quelle' => 'erfundene Zonen', 'kvb' => [[2500, 'Z1'], [5500, 'Z2'], [null, 'Z3']], 'hzv' => [[4000, 'A'], [9000, 'B'], [14000, 'C'], [null, 'D (Beispiel: C)']]], 'regeln' => [
    ...array_map(static fn(string $z, int $i): array => ['ziffer' => $z, 'name' => "Weg $z", 'wenn' => $weg + ['weg' => 'neu', 'zone_kvb' => $z], 'wert' => ['tag' => $i . ',00 € (erfunden)', 'nacht' => $i . ',50 € (erfunden)']] + $kv, ['Z1', 'Z2', 'Z3'], [1, 2, 3]),
    ['ziffer' => '9039', 'name' => 'Kein weiterer Weg', 'wenn' => $weg + ['weg' => 'mit'], 'rang' => 2] + $kv,
    ['system' => 'ebm', 'land' => 'BY', 'rang' => 47, 'ziffer' => '', 'name' => 'Wegezone', 'grund' => 'erfunden', 'wenn' => $weg + ['weg' => 'neu', 'zone_kvb' => ['fehlt' => true]], 'unklar' => 'Bitte die Entfernung eintragen.', 'quelle' => 'BSP'],
    // tritt an die Stelle der bundesweiten Regel mit derselben Ziffer, demselben Rang und derselben Bedingung
    ['system' => 'ebm', 'land' => 'BY', 'ziffer' => '01410', 'gruppe' => 'besuch', 'rang' => 61, 'name' => 'Hausbesuch', 'grund' => 'erfunden', 'wenn' => ['von' => 'arzt', 'dienst' => false, 'kreis' => 'betreut'], 'punkte' => 212, 'nacht' => 'N', 'ersatz' => ['01411', '01412', '01415'], 'strittig' => 'Auslegung der KV (erfunden).', 'mit' => ['9039'], 'quelle' => 'BSP'],
    ['system' => ['hzv-aok'], 'ziffer' => '9001', 'gruppe' => 'besuch', 'name' => 'Besuch', 'grund' => 'erfunden', 'wenn' => ['von' => 'arzt'], 'cent' => 100, 'vor' => true, 'quelle' => 'BSP'],
    ['system' => ['hzv-aok'], 'ziffer' => '37102H', 'name' => 'Heim', 'grund' => 'erfunden', 'wenn' => ['von' => 'arzt', 'ort' => 'heim'], 'punkte' => 10, 'vor' => true, 'ueber' => 'kvb', 'quelle' => 'BSP']]];
    file_put_contents("$ordner/2027-01-01.json", json_encode($d));
    return $d;
}

/** Läuft alle Funktionen test_* einer Datei; Ausgabe wie unittest. */
function run_tests(): void {
    $fail = 0; $n = 0;
    foreach (get_defined_functions()['user'] as $f) {
        if (!str_starts_with($f, 'test_')) continue;
        $n++;
        try { $f(); echo '.'; }
        catch (Throwable $e) { $fail++; echo "\nFEHLER $f: " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n"; }
    }
    echo "\n$n Tests, " . ($fail ? "$fail fehlgeschlagen" : 'alle grün') . "\n";
    exit($fail ? 1 : 0);
}

function tmpdir(): string {
    $d = sys_get_temp_dir() . '/praxisherz-test-' . bin2hex(random_bytes(6));
    mkdir($d, 0700, true);
    register_shutdown_function(static function () use ($d): void { exec('rm -rf ' . escapeshellarg($d)); });
    return $d;
}

/** Module für Tests: beispiel (aus dem Repository) und ein erfundenes „kasse“ mit eigenen Rechten. */
function sample_modules(): Modules {
    $json = shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules'));
    $data = json_decode((string)$json, true);
    check(is_array($data), 'Modulverzeichnis nicht erzeugt');
    // Nur das Beispielmodul aus dem Repository; das echte Modul kasse hat eigene Tests (modules/kasse/tests).
    $data['modules'] = array_values(array_filter($data['modules'], fn($m) => $m['module']['id'] === 'beispiel'));
    $kasse = $data['modules'][0];
    $kasse['module']['id'] = 'kasse'; $kasse['module']['name'] = 'Kasse'; $kasse['module']['core_api'] = '20'; $kasse['web']['path'] = '/kasse';
    $kasse['rights'] = [['id' => 'paid', 'label' => 'Bezahlt-Liste abhaken'], ['id' => 'catalog', 'label' => 'Leistungen bearbeiten']];
    $data['modules'][] = $kasse;
    return Modules::fromArray($data['modules']);
}

/** Vollständige Umgebung: Datenbank, Schlüssel, Benutzer, Anmeldung. */
final class Env {
    public Database $db; public Secrets $secrets; public Modules $modules; public Users $users; public AuditLog $audit; public Auth $auth; public Config $config;
    public Passkeys $passkeys; public string $dir;
    public function __construct(string $client = '192.0.2.10') {
        Auth::$failDelay = 0;
        \Praxisherz\Core\Overview::$platte = ['frei' => 9e11, 'gesamt' => 1e12];      // unabhängig von der Festplatte des Prüfrechners
        $this->dir = tmpdir();
        // Patientenverzeichnis nie unter /var/lib (die Tests laufen teils als root)
        \Praxisherz\Core\Verzeichnis::$ordner = $this->dir . '/patienten';
        \Praxisherz\Core\Verzeichnis::$meldungen = $this->dir . '/patienten-meldungen';
        \Praxisherz\Core\Verzeichnis::zuruecksetzen();
        \Praxisherz\Core\Qualifikationen::$ordner = $this->dir . '/akten';
        file_put_contents($this->dir . '/secret.key', Secrets::generateKey());
        $this->config = Config::fromArray(['hostnames' => ['praxisherz.example.org', '192.0.2.5'], 'data_dir' => $this->dir, 'secret_key' => $this->dir . '/secret.key',
            'modules' => $this->dir . '/modules.json', 'practice' => 'Praxis Beispiel']);
        $this->db = new Database($this->dir); $this->db->migrate();
        $this->secrets = Secrets::fromFile($this->dir . '/secret.key');
        $this->modules = sample_modules();
        $this->users = new Users($this->db, $this->secrets, $this->modules);
        $this->audit = new AuditLog($this->dir);
        $this->auth = new Auth($this->db, $this->users, $this->audit, $client);
        $this->passkeys = new Passkeys($this->db, 'praxisherz.example.org', 'Praxisherz');
    }
    /** Konto mit Passwort; bei $otp mit eingerichtetem OTP. Liefert [id, secret]. */
    public function user(string $login, bool $admin = false, string $password = 'Wiesen-Blume-Fahrrad-7', bool $otp = false): array {
        $id = $this->users->create($login, ucfirst($login), $admin);
        $this->users->setPassword($id, $password);
        $secret = '';
        if ($otp) {
            // „000000“ dient in den Tests als falscher Code: Er darf auch zu keiner Uhrzeit der nächsten und letzten Tage passen (Totp::skew), sonst scheitert etwa jeder 170. Lauf
            do $secret = Praxisherz\Core\Totp::generateSecret(); while (Praxisherz\Core\Totp::skew($secret, '000000', null, 48) !== null);
            $this->users->enableOtp($id, $secret, 0);
        }
        return [$id, $secret];
    }
}

/** Nachgebauter Authenticator (nur Tests): erzeugt echte Schlüssel und signiert wie ein Gerät. */
final class SoftAuthenticator {
    public string $credentialId; public int $count = 0; public string $handle = '';
    private $ec; private string $edSecret = '';
    public function __construct(public string $alg = 'es256', public string $rpId = 'praxisherz.example.org', public bool $uv = true) {
        $this->credentialId = random_bytes(32);
        if ($alg === 'es256') $this->ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        elseif ($alg === 'rs256') $this->ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        else { $kp = sodium_crypto_sign_keypair(); $this->edSecret = sodium_crypto_sign_secretkey($kp); }
    }
    public static function b64(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
    public static function cbor(mixed $v): string {
        $head = static function (int $major, int $n): string {
            if ($n < 24) return chr($major << 5 | $n);
            if ($n < 256) return chr($major << 5 | 24) . chr($n);
            if ($n < 65536) return chr($major << 5 | 25) . pack('n', $n);
            return chr($major << 5 | 26) . pack('N', $n);
        };
        if ($v === true) return "\xf5";
        if ($v === false) return "\xf4";
        if ($v === null) return "\xf6";
        if (is_int($v)) return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
        if ($v instanceof Praxisherz\Core\CborBytes) return $head(2, strlen($v->bytes)) . $v->bytes;
        if (is_string($v)) return $head(3, strlen($v)) . $v;
        if (is_array($v) && array_is_list($v)) return $head(4, count($v)) . implode('', array_map([self::class, 'cbor'], $v));
        if (is_array($v)) { $o = $head(5, count($v)); foreach ($v as $k => $x) $o .= self::cbor($k) . self::cbor($x); return $o; }
        throw new LogicException('cbor');
    }
    private function cose(): string {
        $B = fn($s) => new Praxisherz\Core\CborBytes($s);
        if ($this->alg === 'es256') {
            $d = openssl_pkey_get_details($this->ec)['ec'];
            return self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => $B(str_pad($d['x'], 32, "\0", STR_PAD_LEFT)), -3 => $B(str_pad($d['y'], 32, "\0", STR_PAD_LEFT))]);
        }
        if ($this->alg === 'rs256') {
            $d = openssl_pkey_get_details($this->ec)['rsa'];
            return self::cbor([1 => 3, 3 => -257, -1 => $B($d['n']), -2 => $B($d['e'])]);
        }
        return self::cbor([1 => 1, 3 => -8, -1 => 6, -2 => $B(sodium_crypto_sign_publickey_from_secretkey($this->edSecret))]);
    }
    private function flags(bool $at): int { return 0x01 | ($this->uv ? 0x04 : 0) | 0x08 | 0x10 | ($at ? 0x40 : 0); }
    public function clientData(string $type, string $challenge, string $origin = ''): string {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?: 'https://' . $this->rpId, 'crossOrigin' => false]);
    }
    public function create(array $options, string $origin = ''): array {
        $this->handle = $options['user']['id'];
        $auth = hash('sha256', $this->rpId, true) . chr($this->flags(true)) . pack('N', $this->count) . str_repeat("\0", 16)
            . pack('n', strlen($this->credentialId)) . $this->credentialId . $this->cose();
        $att = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => new Praxisherz\Core\CborBytes($auth)]);
        return ['id' => self::b64($this->credentialId), 'type' => 'public-key', 'response' => [
            'clientDataJSON' => self::b64($this->clientData('webauthn.create', $options['challenge'], $origin)), 'attestationObject' => self::b64($att)]];
    }
    public function get(array $options, string $origin = '', ?int $count = null): array {
        $this->count = $count ?? $this->count + 1;
        $auth = hash('sha256', $this->rpId, true) . chr($this->flags(false)) . pack('N', $this->count);
        $client = $this->clientData('webauthn.get', $options['challenge'], $origin);
        $data = $auth . hash('sha256', $client, true);
        if ($this->alg === 'ed25519') $sig = sodium_crypto_sign_detached($data, $this->edSecret);
        else openssl_sign($data, $sig, $this->ec, OPENSSL_ALGO_SHA256);
        return ['id' => self::b64($this->credentialId), 'type' => 'public-key', 'response' => [
            'clientDataJSON' => self::b64($client), 'authenticatorData' => self::b64($auth), 'signature' => self::b64($sig), 'userHandle' => $this->handle]];
    }
}
