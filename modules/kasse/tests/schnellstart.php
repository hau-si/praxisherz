<?php
declare(strict_types=1);
// Schneller Start aus T2med: Startlink sofort, Patient danach; Einlösen wartet; Fehler im Browser; kein zweiter Abruf
// für Kontaktdaten; Zeitmessung ohne Patientendaten (nur erfundene Daten).
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{App, Aufrufzeiten, Config, HttpClient, Problem};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
/** Antwortet auf GET /Patient?identifier=… mit einem erfundenen Patienten (oder einem Fehlerstatus) und zählt die Abrufe. */
final class PatientHttp extends HttpClient {
    public int $abrufe = 0;
    public int $status = 200;
    public string $id = 'pat-1';
    public function __construct() {}
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        if ($method !== 'GET' || !str_contains($url, '/Patient?identifier=')) throw new RuntimeException('Unerwarteter Aufruf ' . $method);
        $this->abrufe++;
        $this->zeiten = ['dns' => 1, 'verbindung' => 3, 'tls' => 20, 'antwort' => 800, 'gesamt' => 810];
        if ($this->status !== 200) return ['status' => $this->status, 'body' => null];
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => $this->id,
            'name' => [['given' => ['Erika'], 'family' => 'Musterfrau']], 'birthDate' => '1980-04-12', 'gender' => 'female',
            'identifier' => [['system' => 'https://fhir.t2med.de/identifier/patientennummer', 'value' => '1001']],
            'telecom' => [['system' => 'email', 'value' => 'erika@example.org'], ['system' => 'phone', 'value' => '+49 151 00000000']]]]]]];
    }
}
function konfig(string $state): Config {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = $state; $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['sumup'] = ['mode' => 'live', 'api_key' => 'k', 'affiliate_key' => 'a', 'app_id' => 'test.app', 'merchant_code' => 'MTEST', 'reader_id' => 'reader-test'];
    $v['fhir'] = ['mode' => 'live', 'base_url' => 'https://t2med.test/aps/fhir/api/r4', 'launch_urls' => ['https://t2med.test/aps/fhir/api/r4'], 'api_key' => 'f', 'entry_code' => 'ZAHLUNG', 'ca_file' => ''];
    return new Config($v);
}
$aufruf = ['context_id' => 'kontext-1', 'oauth_token' => 'token-geheim', 'fhir_base_url' => 'https://t2med.test/aps/fhir/api/r4'];
$code = static function (array $antwort): string { parse_str((string)parse_url($antwort['url'], PHP_URL_FRAGMENT), $f); return (string)$f['launch']; };

$dirs = [];
try {
    $dirs[] = $s = sys_get_temp_dir() . '/ks-schnell-' . bin2hex(random_bytes(6)); mkdir($s, 0700);
    $http = new PatientHttp(); $app = new App(konfig($s), $http); $app->db->migrate();

    // 1. Startlink kommt ohne Abruf bei T2med; der Platzhalter steht in keiner Liste.
    [$antwort, $weiter] = $app->launchVorbereiten($aufruf);
    check($http->abrufe === 0 && str_contains($antwort['url'], '#launch='), 'Startlink erst nach dem Abruf');
    $t2medBesuche = (new ReflectionMethod(App::class, 't2medBesuche'))->invoke($app);
    check($t2medBesuche === [], 'Platzhalter in der Liste offener Vorgänge');
    $weiter();
    check($http->abrufe === 1, 'Patient nicht geladen');
    $x = $app->exchange($code($antwort), null);
    $b = $app->browser($x['cookie']); $v = $app->visit($b, $x['visit_id']);
    check($v['patient_name'] === 'Erika Musterfrau' && $v['patient_id'] === 'pat-1' && (int)$v['laedt'] === 0, 'Besuch nicht gefüllt');
    check($app->state($v, $b)['t2med'] === true, 'kein T2med-Besuch');

    // 2. Kontaktdaten aus dem Start: kein zweiter Abruf; nach KONTAKT_FRISCH wieder frisch aus T2med.
    $k = $app->patientKontakt($v);
    check($k['email'] === 'erika@example.org' && $k['telefon'] === '+49 151 00000000' && $k['vorname'] === 'Erika' && $http->abrufe === 1, 'Kontaktdaten erneut abgerufen');
    $app->db->query('UPDATE visits SET kontakt_at=? WHERE id=?', [time() - App::KONTAKT_FRISCH - 1, $v['id']]);
    $app->patientKontakt($app->visit($b, $v['id']));
    check($http->abrufe === 2, 'alte Kontaktdaten nicht neu gelesen');

    // 3. Erneuter Aufruf desselben Patienten im selben Kontext: der offene Besuch wird fortgesetzt, der Platzhalter verschwindet.
    [$antwort2, $weiter2] = $app->launchVorbereiten($aufruf);
    $weiter2();
    $x2 = $app->exchange($code($antwort2), $x['cookie']);
    check($x2['visit_id'] === $v['id'], 'offener Besuch nicht fortgesetzt');
    check((int)$app->db->one("SELECT COUNT(*) n FROM visits WHERE patient_id=''")['n'] === 0, 'Platzhalter bleibt liegen');

    // 4. Fehler bei T2med: erscheint beim Einlösen im Browser, Platzhalter weg, Startlink verbraucht.
    $http->status = 403;
    [$antwort3, $weiter3] = $app->launchVorbereiten($aufruf);
    $weiter3();
    $meldung = '';
    try { $app->exchange($code($antwort3), null); } catch (Problem $p) { $meldung = $p->getMessage() . ' ' . $p->http; }
    check(str_contains($meldung, 'HTTP 403') && str_ends_with($meldung, '502') && !str_contains($meldung, 'token-geheim'), 'Fehler nicht gemeldet: ' . $meldung);
    check((int)$app->db->one("SELECT COUNT(*) n FROM visits WHERE patient_id=''")['n'] === 0, 'Platzhalter nach Fehler');
    try { $app->exchange($code($antwort3), null); check(false, 'zweimal eingelöst'); } catch (Problem $p) { check($p->http === 401, 'zweites Einlösen'); }

    // 5. Zeitmessung: nur Zahlen, nie Kontext, Token oder Name; höchstens MAX Einträge.
    $roh = (string)file_get_contents($s . '/aufrufzeiten.json');
    foreach (['kontext-1', 'token-geheim', 'Musterfrau', 'pat-1'] as $verboten) check(!str_contains($roh, $verboten), 'Messung enthält ' . $verboten);
    $l = (new Aufrufzeiten($s))->liste();
    check(count($l['eintraege']) === 3 && $l['eintraege'][0]['ok'] === false && $l['eintraege'][1]['antwort'] === 800 && $l['eintraege'][1]['weg'] === 'starter', 'Messung falsch');
    $z = new Aufrufzeiten($s);
    for ($i = 0; $i < Aufrufzeiten::MAX + 5; $i++) $z->merken($i, null, true, 'direkt');
    check(count($z->liste()['eintraege']) === Aufrufzeiten::MAX, 'Messliste wächst');

    // 6. Platzhalter ohne Einlösen (Tab geschlossen) räumt der nächste Start auf.
    $http->status = 200;
    [, $weiter5] = $app->launchVorbereiten($aufruf);
    $app->db->query("UPDATE visits SET expires_at=1 WHERE patient_id=''");
    $app->db->query('UPDATE launch_tickets SET expires_at=1');
    $app->launchVorbereiten($aufruf);
    check((int)$app->db->one("SELECT COUNT(*) n FROM visits WHERE patient_id='' AND expires_at=1")['n'] === 0, 'alter Platzhalter bleibt');
    echo "OK: Schneller Start aus T2med.\n";
} finally {
    foreach ($dirs as $d) exec('rm -r ' . escapeshellarg($d));
}
