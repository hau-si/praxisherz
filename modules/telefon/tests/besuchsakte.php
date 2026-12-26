<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Modul telefon: Dokumentation eines Hausbesuchs in die Akte (Besuchsakte) – richtige Eintragsarten, richtiger Patient, nie doppelt, ungeklärter Ausgang, GDT mit Rückmeldung.
// T2med ist nachgestellt. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Akte, Anlage, Besuchsakte, T2med};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$dir = sys_get_temp_dir() . '/tf-besuch-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'gdt', 'buch'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
$pat = static fn(string $nr, string $vor, string $nach): int => zentral("$dir/buch", static fn($v) => $v::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1960'], 'patient', 'Test'));
$max = $pat('4711', 'Max', 'Mustermann'); $eva = $pat('4712', 'Eva', 'Beispiel');

final class BesuchT2med extends T2med {
    public array $post = [];
    public int|string $antwort = 200;
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
        if ($methode === 'GET') return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'p1', 'identifier' => [['system' => self::NUMMER, 'value' => '4711']],
            'name' => [['use' => 'official', 'family' => 'Mustermann', 'given' => ['Max']]], 'birthDate' => '1960-02-01']]]]];
        $this->post[] = [$token, $body];
        if ($this->antwort === 'aus') throw new RuntimeException('T2med ist nicht erreichbar.', self::KEINE_VERBINDUNG);
        if ($this->antwort !== 200) return ['status' => $this->antwort, 'body' => null];
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => array_map(static fn(): array => ['response' => ['status' => '201 Created']], $body['entry'])]];
    }
}
$url = 'https://t2med.example.org/aps/fhir/api/r4';
$t = new BesuchT2med(['base_url' => $url, 'launch_urls' => [], 'api_key' => 'test-schluessel']);
$modul = static fn(?array $pc = null): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)]
    + ($pc !== null ? ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($pc))] : []), "$dir/verbindungen", "$dir/schluessel");
$zugang = static fn(array $z) => file_put_contents("$dir/verbindungen/telefon.json", json_encode(['t2med_zugang' => $z + ['weg' => 'fhir', 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt"]]));
$zugang([]);
$k = $modul();
$paket = static fn(string $kennung, int $rid, array $texte = []): array => ['befehl' => 'schreiben', 'kennung' => $kennung, 'rid' => $rid, 'geb' => '1960-02-01', 'zeit' => time() - 600, 'kopf' => 'Hausbesuch 24.12.2026 10:30',
    'texte' => $texte ?: ['anamnese' => 'Schmerzen', 'befund' => "RR 135/80 mmHg\nHerz: rhythmisch.", 'therapie' => 'Medikation unverändert.', 'notiz' => 'Tochter ruft an']];
$ruf = static fn(array $in, ?PraxisherzModul $m = null, ?int $jetzt = null): array => Besuchsakte::antworten($m ?? $k, static fn(): T2med => $t, $in, $jetzt);
$id = static fn(int $n): string => str_pad((string)$n, 16, '0', STR_PAD_LEFT);
$oeffnen = static function () use ($t, $k, $url): void {
    $r = Akte::starten(['aktion' => Akte::AKTION, 'context_id' => 'ctx-1', 'oauth_token' => 'token-1', 'fhir_base_url' => $url], $t, $k, 'praxisherz.example.org');
    parse_str((string)parse_url($r['url'], PHP_URL_FRAGMENT), $f); Akte::einloesen((string)$f['launch'], $t, $k);
};

// ---- Ohne geöffnete Akte: nichts geschrieben, sagt, was zu tun ist ----
$r = $ruf($paket($id(1), $max));
check($r['stand'] === 'offen' && str_contains($r['text'], 'Akte dieses Patienten in T2med öffnen') && $t->post === [] && $ruf(['befehl' => 'stand', 'kennung' => $id(1)])['stand'] === 'offen', 'ohne Akte: ' . json_encode($r));

// ---- Aufruf aus der Akte: ein Klick, dokumentierte Eintragsarten, nie doppelt ----
$oeffnen();
$r = $ruf($paket($id(1), $eva));
check($r['stand'] === 'offen' && str_contains($r['text'], 'anderer Patient geöffnet') && $t->post === [], 'andere Akte offen: nichts geschrieben');
check($ruf(['geb' => '1950-01-01'] + $paket($id(1), $max))['stand'] === 'offen' && $t->post === [], 'inzwischen andere Person im Verzeichnis');
$r = $ruf($paket($id(1), $max));
check($r['stand'] === 'fertig' && count($t->post) === 1 && $t->post[0][0] === 'token-1', 'geschrieben: ' . json_encode($r));
$art = array_map(static fn(array $e): string => $e['resource']['resourceType'] . ' ' . preg_replace('#^.*/|\|.*$#', '', $e['resource']['meta']['profile'][0]), $t->post[0][1]['entry']);
check($art === ['Observation FhirApiObservationAnamnese', 'Observation FhirApiObservationBefund', 'Procedure FhirApiProcedureProcedere', 'Observation FhirApiObservationFreitext'], 'Arten: ' . json_encode($art));
[$a, $b, $c, $n] = array_column($t->post[0][1]['entry'], 'resource');
check($a['valueString'] === "Hausbesuch 24.12.2026 10:30\nSchmerzen" && $b['valueString'] === "RR 135/80 mmHg\nHerz: rhythmisch." && $c['code']['text'] === 'Medikation unverändert.' && $n['extension'][0]['valueString'] === 'n' && $a['identifier'][0]['value'] === 'ctx-1', 'Inhalt');
check($ruf($paket($id(1), $max))['stand'] === 'fertig' && $ruf(['befehl' => 'stand', 'kennung' => $id(1)])['stand'] === 'fertig' && count($t->post) === 1, 'zweiter Klick schreibt nicht noch einmal');
$r = $ruf(['n' => 2] + $paket($id(1), $max, ['befund' => 'inzwischen geändert']));
check($r['stand'] === 'fertig' && str_contains($r['text'], 'frühere Fassung') && count($t->post) === 1, 'geändert, aber die frühere Fassung steht schon dort: sagt es');
check(!preg_match('/Muster|Schmerz|4711/', (string)file_get_contents("$dir/daten/besuchsakte/{$id(1)}.json")), 'Merker ohne Text und Patient');

// ---- Nicht erreichbar: sicher nichts geschrieben, später noch einmal ----
$t->antwort = 'aus';
check($ruf($paket($id(2), $max))['stand'] === 'offen' && $ruf(['befehl' => 'stand', 'kennung' => $id(2)])['stand'] === 'offen', 'nicht erreichbar: offen');
$t->antwort = 200;
check($ruf($paket($id(2), $max))['stand'] === 'fertig', 'danach geht es');

// ---- Ungeklärter Ausgang: erst nachsehen, dann Ja oder Nein ----
$t->antwort = 500; $vor = count($t->post);
$r = $ruf($paket($id(3), $max));
check($r['stand'] === 'unklar' && $ruf($paket($id(3), $max))['stand'] === 'unklar' && count($t->post) === $vor + 1, 'ungeklärt: kein zweiter Versuch von selbst: ' . json_encode($r));
check($ruf(['befehl' => 'nein', 'kennung' => $id(3)])['stand'] === 'offen', 'Nein: darf noch einmal');
check($ruf($paket($id(3), $max))['stand'] === 'unklar' && $ruf(['befehl' => 'ja', 'kennung' => $id(3)])['stand'] === 'fertig' && $ruf($paket($id(3), $max))['stand'] === 'fertig' && count($t->post) === $vor + 2, 'Ja: steht dort');
$t->antwort = 200;

// ---- Lange Therapie: mehrere Einträge, nichts abgeschnitten ----
$lang = trim(str_repeat('Metoprolol 47,5 mg weiter einnehmen. ', 30));
$teile = Besuchsakte::stuecke($lang, 300);
check(max(array_map('mb_strlen', $teile)) <= 300 && implode(' ', $teile) === $lang && Besuchsakte::stuecke(str_repeat('x', 650), 300) === [str_repeat('x', 300), str_repeat('x', 300), str_repeat('x', 50)], 'geteilt am Satz');

// ---- GDT: Datei an diesen PC, fertig erst nach der Rückmeldung ----
Akte::vergessen($k); $zugang(['weg' => 'gdt']);
$pc = $modul(['id' => str_repeat('d', 16), 'name' => 'PC-Empfang', 'online' => true]); $vor = count($t->post);
$r = $ruf($paket($id(4), $eva));
check($r['stand'] === 'offen' && str_contains($r['text'], 'kennt diesen PC nicht'), 'unbekannter PC: ' . json_encode($r));
$r = $ruf($paket($id(4), $eva), $pc);
$dateien = glob("$dir/gdt/gdt-*.json"); $j = json_decode((string)file_get_contents($dateien[0] ?? '/dev/null'), true);
check($r['stand'] === 'unterwegs' && count($dateien) === 1 && $j['patient']['nummer'] === '4712' && $j['quittung'] === true && explode("\n", $j['text'])[2] === 'Befund: RR 135/80 mmHg / Herz: rhythmisch.' && count($t->post) === $vor, 'GDT: ' . json_encode($j));
check($ruf($paket($id(4), $eva), $pc)['stand'] === 'unterwegs' && count(glob("$dir/gdt/gdt-*.json")) === 1, 'nicht doppelt');
$kennung = substr(basename($dateien[0]), 4, 16);
$quittung = static fn(string $kennung, string $stand, string $text = '') => file_put_contents("$dir/gdt/quittung-$kennung.json", json_encode(['format' => 1, 'stand' => $stand, 'text' => $text, 'zeit' => time()]));
unlink($dateien[0]); $quittung($kennung, 'fehler', 'Ordner fehlt');
$r = $ruf(['befehl' => 'stand', 'kennung' => $id(4)], $pc);
check($r['stand'] === 'offen' && str_contains($r['text'], 'Ordner fehlt'), 'am PC gescheitert: ' . json_encode($r));
$ruf($paket($id(4), $eva), $pc); $dateien = glob("$dir/gdt/gdt-*.json"); $kennung = substr(basename($dateien[0]), 4, 16); unlink($dateien[0]); $quittung($kennung, 'ok');
check($ruf(['befehl' => 'stand', 'kennung' => $id(4)], $pc)['stand'] === 'fertig' && glob("$dir/gdt/quittung-*.json") === [], 'am PC geschrieben: fertig');
$ruf($paket($id(5), $eva), $pc); unlink(glob("$dir/gdt/gdt-*.json")[0]);
check($ruf(['befehl' => 'stand', 'kennung' => $id(5)], $pc)['stand'] === 'unklar', 'keine Spur mehr: jemand muss nachsehen');

// ---- Unsinn ----
foreach ([['befehl' => 'stand', 'kennung' => '../x'], ['befehl' => 'los', 'kennung' => $id(9)], ['texte' => ['befund' => str_repeat('x', 5000)]] + $paket($id(9), $eva), ['texte' => []] + $paket($id(9), $eva)] as $in) {
    try { $ruf($in, $pc); check(false, 'abgelehnt: ' . json_encode($in)); } catch (InvalidArgumentException) { /* gut */ }
}
// Lässt sich der Merker nicht festhalten (Platte voll), geht nichts an T2med
$zugang([]); $t->antwort = 200; $oeffnen(); $n = count($t->post);
mkdir("$dir/daten/besuchsakte/" . $id(99) . '.json.neu');
$fehler = ''; try { $ruf($paket($id(99), $max)); } catch (RuntimeException $e) { $fehler = $e->getMessage(); }
check(str_contains($fehler, 'Es wurde nichts geschrieben') && count($t->post) === $n, 'ohne Merker kein Eintrag: ' . $fehler);

echo "Besuchsakte: ok\n";
