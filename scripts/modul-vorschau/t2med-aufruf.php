<?php
// Aufruf „Patientenübersicht“ aus T2med in der Vorschau nachstellen (T2med antwortet nicht wirklich, erfundene Daten): gibt den Pfad mit Code aus.
// php scripts/modul-vorschau/t2med-aufruf.php <Ordner der Module> <Nummer> <Vorname> <Nachname> <JJJJ-MM-TT>   (genutzt von tests/browser/test_t2med_uebersicht.py)
// php scripts/modul-vorschau/t2med-aufruf.php <Ordner der Module> uebernehmen                                  Meldungen ins Verzeichnis übernehmen (wie der Dienst der Basis)
$root = dirname(__DIR__, 2);
$ziel = $argv[1];
if (($argv[2] ?? '') === 'uebernehmen') {
    require $root . '/core/php/Verzeichnis.php';
    $v = Praxisherz\Core\Verzeichnis::class;
    $v::$ordner = "$ziel/patienten"; $v::$meldungen = "$ziel/meldungen"; $v::$besitzerVon = static fn(): string => 'telefon';
    $v::meldungen(['telefon']);
    exit;
}
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/modules/telefon/src/bootstrap.php';
if (!is_dir("$ziel/meldungen")) mkdir("$ziel/meldungen", 0755);
PraxisherzTelefon\Anlage::$data = "$ziel/telefon";
final class VorschauT2med extends PraxisherzTelefon\T2med {
    public array $p = [];
    protected function senden(string $url, string $token, string $methode = 'GET', ?array $koerper = null, string $profil = ''): array {
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'p-' . $this->p[0], 'identifier' => [['system' => self::PATIENTENNUMMER, 'value' => $this->p[0]]],
            'name' => [['use' => 'official', 'family' => $this->p[2], 'given' => [$this->p[1]]]], 'birthDate' => $this->p[3]]]]]];
    }
}
$basis = 'https://t2med.example.org/aps/fhir/api/r4';
$t = new VorschauT2med(['base_url' => $basis, 'launch_urls' => [], 'api_key' => 'vorschau']);
$t->p = array_slice($argv, 2, 4);
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Beispiel', 'PRAXISHERZ_CSRF' => 'x'], "$ziel/verbindungen", "$ziel/schluessel");
$url = PraxisherzTelefon\Akte::starten(['context_id' => 'vorschau-' . bin2hex(random_bytes(6)), 'oauth_token' => 'vorschau', 'fhir_base_url' => $basis], $t, $k, 'vorschau.example.org', null, 'patient')['url'];
echo substr($url, strlen('https://vorschau.example.org'));
