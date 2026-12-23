<?php
declare(strict_types=1);
// Fehlermeldung beim Patientenabruf aus t2med: HTTP-Status, Ursache und Auskunft von t2med (nur erfundene Daten).
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{Config, FhirClient, HttpClient, Problem};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

final class FakeHttp extends HttpClient {
    public function __construct(private int $status, private mixed $body) {}
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array { return ['status' => $this->status, 'body' => $this->body]; }
}
function client(int $status, mixed $body): FhirClient {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = sys_get_temp_dir() . '/ks-fhir-' . bin2hex(random_bytes(6));
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['sumup'] = ['mode' => 'live', 'api_key' => 'k', 'affiliate_key' => 'a', 'app_id' => 'test.app', 'merchant_code' => 'MTEST', 'reader_id' => 'reader-test'];
    $v['fhir'] = ['mode' => 'live', 'base_url' => 'https://t2med.test/aps/fhir/api/r4', 'launch_urls' => ['https://t2med.test/aps/fhir/api/r4'], 'api_key' => 'f', 'entry_code' => 'ZAHLUNG', 'ca_file' => ''];
    return new FhirClient(new Config($v), new FakeHttp($status, $body));
}
function message(int $status, mixed $body): string {
    try { client($status, $body)->patient('ctx-1', 'token'); } catch (Problem $e) { return $e->getMessage(); }
    throw new RuntimeException('Fehler nicht gemeldet');
}

$m = message(401, ['resourceType' => 'OperationOutcome', 'issue' => [['diagnostics' => 'Invalid client secret']]]);
check(str_contains($m, 'HTTP 401') && str_contains($m, 'Client Secret') && str_contains($m, 'Auskunft von T2med: Invalid client secret'), '401: ' . $m);
check(str_contains(message(404, null), 'HTTP 404') && str_contains(message(500, null), 'HTTP 500'), 'Status fehlt');
check(!str_contains($m, 'token'), 'Token in der Meldung');
echo "OK: Fehlermeldung beim Patientenabruf.\n";
// Keine eigene Kennung der Zahlung im Akteneintrag (Rückmeldung von T2med 15.12.2026): nur die Kontext-Kennung von T2med.
check(!defined(FhirClient::class . '::PAYMENT') && !str_contains((string)file_get_contents(dirname(__DIR__) . '/src/FhirClient.php'), 'praxisherz.de/fhir'), 'keine eigene Kennung der Zahlung');

// Start am Kartenterminal: verständlicher Satz mit Weg; unklar (Stand wird nachgefragt) bleibt es bei 408, 5xx und Umleitungen.
$start = function (int $status): PraxisherzKasse\TransportError {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['sumup'] = ['mode' => 'live', 'api_key' => 'k', 'affiliate_key' => 'a', 'app_id' => 'test.app', 'merchant_code' => 'MTEST', 'reader_id' => 'reader-test'];
    try {
        (new PraxisherzKasse\SumUpClient(new Config($v), new FakeHttp($status, null)))->start(['id' => 'p', 'reference' => 'ref', 'amount_cents' => 100, 'reader_id' => 'reader-test', 'description' => '']);
    } catch (PraxisherzKasse\TransportError $e) { return $e; }
    throw new RuntimeException("SumUp HTTP $status nicht gemeldet");
};
foreach ([401 => ['Einstellungen → SumUp', false], 403 => ['Einstellungen → SumUp', false], 422 => ['mit dem WLAN verbunden', false], 404 => ['mit dem WLAN verbunden', false],
    408 => ['Stand der Zahlung wird nachgefragt', true], 500 => ['Stand der Zahlung wird nachgefragt', true]] as $status => [$satz, $unklar]) {
    $e = $start($status);
    check(str_contains($e->getMessage(), $satz) && $e->ambiguous === $unklar && $e->http === $status, "SumUp $status: " . $e->getMessage());
}
echo "OK: Meldungen beim Start am Kartenterminal.\n";
