<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Aufruf „Patientenübersicht“ aus T2med (FHIR und GDT) – richtige Seite, Widerspruch, neuer Patient, Rechte. T2med ist nachgestellt, nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use Praxisherz\Core\Verzeichnis as V;
use PraxisherzTelefon\{Akte, Anlage, Patientenaufruf, Sms, T2med};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $text): void {
    try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $text), "Meldung mit „{$text}“ erwartet: " . $e->getMessage()); return; }
    check(false, "nicht abgelehnt: $text");
}

$dir = sys_get_temp_dir() . '/tf-aufruf-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'patienten', 'meldungen'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => [], 'api_key' => 'test-schluessel']]));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
PraxisherzPatienten::$meldungen = "$dir/meldungen";

final class AufrufT2med extends T2med {
    public array $p = ['4711', 'Max', 'Mustermann', '1960-02-01'];
    public array $tel = ['030 7654321', '0170 1234567'];
    public bool $weg = false;
    protected function senden(string $url, string $token, string $methode = 'GET', ?array $koerper = null, string $profil = ''): array {
        if ($this->weg) throw new RuntimeException('T2med ist nicht erreichbar (nachgestellt).');
        [$nr, $vor, $nach, $geb] = $this->p;
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => array_filter(['resourceType' => 'Patient', 'id' => 'p1', 'identifier' => [['system' => T2med::PATIENTENNUMMER, 'value' => $nr]],
            'name' => [['use' => 'official', 'family' => $nach, 'given' => [$vor]]], 'birthDate' => $geb, 'telecom' => array_map(fn($t) => ['system' => 'phone', 'value' => $t], $this->tel)])]]]];
    }
}
// Alle Telefonnummern und Adressen: Die Patientenkarte fragt nicht nach etwas, das in T2med schon steht
$alle = T2med::patienten(['entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'p1', 'telecom' => [['system' => 'phone', 'value' => '030 5550100'], ['system' => 'email', 'value' => 'a@example.org'], ['system' => 'email', 'value' => 'alt@example.org', 'use' => 'old'],
    ['system' => 'email', 'value' => 'keine'], ['system' => 'email', 'value' => ' b@example.org '], ['system' => 'phone', 'value' => '0171 5550101']]]]]])[0];
check($alle['telefone'] === ['030 5550100', '0171 5550101'] && $alle['email'] === 'a@example.org' && $alle['emails'] === ['a@example.org', 'b@example.org'], 'Kontaktdaten aus T2med: ' . json_encode($alle));
$mitG = static fn(?string $g): string => T2med::patienten(['entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'p1', 'gender' => $g]]]])[0]['geschlecht'];
check([$mitG('female'), $mitG('other'), $mitG('unknown'), $mitG(null)] === ['female', 'other', '', ''], 'Geschlecht aus T2med');
$basis = 'https://t2med.example.org/aps/fhir/api/r4';
$t = new AufrufT2med(['base_url' => $basis, 'launch_urls' => [], 'api_key' => 'test-schluessel']);
$umgebung = static fn(array $rechte, bool $verzeichnis): array => ['PRAXISHERZ_BENUTZER' => 'bea', 'PRAXISHERZ_NAME' => 'Bea%20Beispiel', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('d', 32),
    'PRAXISHERZ_RECHTE' => implode(',', $rechte), 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $verzeichnis ? ['patienten'] : []]))];
$person = static fn(array $rechte, bool $verzeichnis): PraxisherzModul => new PraxisherzModul('telefon', $umgebung($rechte, $verzeichnis), "$dir/verbindungen", "$dir/schluessel");
$k = $person([], true);
$ein = ['aktion' => Patientenaufruf::AKTION, 'context_id' => 'ctx-1', 'oauth_token' => 'token-1', 'fhir_base_url' => $basis];
$start = static function (?array $e = null) use ($ein, $t, $k): string {
    $u = Akte::starten($e ?? $ein, $t, $k, 'praxisherz.example.org', null, Akte::zielZurAktion(Patientenaufruf::AKTION))['url'];
    check(preg_match('#^https://praxisherz\.example\.org/patient-oeffnen\#launch=([0-9a-f]{64})&m=telefon$#D', $u, $m) === 1, 'Adresse ohne Angaben, über die Basis: ' . $u);
    return $m[1];
};
zentral("$dir/patienten", static function ($v) {
    foreach ([['04711', 'Max', 'Mustermann', '01.02.1960'], ['4712', 'Lena', 'Beispiel', '02.03.1980'], ['', 'Ole', 'Neumann', '09.09.1999'], ['0815', 'Eva', 'Doppelt', '05.05.1955'], ['815', 'Eva', 'Doppelt', '05.05.1955']] as [$nr, $vor, $nach, $geb]) {
        if ($nr === '815') { $v::speichern(0, ['nummer' => '9999', 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb], 'patient'); }
        else $v::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb], 'patient');
    }
});
$db = new PDO("sqlite:$dir/patienten/patienten.sqlite");
$db->exec("UPDATE patienten SET nummer = '04711' WHERE nachname = 'Mustermann'");
$ridZu = static fn(string $nach): int => (int)$db->query("SELECT rid FROM patienten WHERE nachname = " . $db->quote($nach))->fetchColumn();
$p = static fn(string $nr, string $vor = 'Max', string $nach = 'Mustermann', string $geb = '1960-02-01'): array => ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'telefone' => []];

// ---- Zuordnung
$ziel = '/verwaltung/patienten?id=' . $ridZu('Mustermann') . '&ansicht=uebersicht';
check(Patientenaufruf::lage($k, $p('4711'))['ziel'] === $ziel && Patientenaufruf::lage($k, $p('0004711'))['ziel'] === $ziel, 'führende Nullen zählen nicht');
check(Patientenaufruf::lage($k, $p('4711', 'Max', 'Mustermann-Neu'))['ziel'] === $ziel, 'Nummer und Geburtsdatum entscheiden, nicht der geänderte Name');
$l = Patientenaufruf::lage($k, $p('4711', geb: '1961-02-01'));
check($l['art'] === 'meldung' && $l['ziel'] === '' && str_contains($l['meldung'], 'nichts geöffnet') && $l['eintrag'] === $ridZu('Mustermann'), 'anderes Geburtsdatum: nicht öffnen');
check(Patientenaufruf::lage($person(['vorgaenge'], false), $p('4711', geb: '1961-02-01'))['eintrag'] === 0, 'ohne Recht kein Verweis ins Verzeichnis');
check(str_contains(Patientenaufruf::lage($k, $p(''))['meldung'], 'Patientennummer'), 'ohne Nummer: nie über den Namen');
check(str_contains(Patientenaufruf::lage($person(['vorgaenge'], false), $p('4711'))['meldung'], 'Recht „Verzeichnis“'), 'ohne Recht und ohne offenes Anliegen');
$l = Patientenaufruf::lage($k, $p('5001', 'Ole', 'Neumann', '1999-09-09'));
check($l['art'] === 'meldung' && $l['eintrag'] === $ridZu('Neumann') && str_contains($l['meldung'], 'ohne Patientennummer'), 'Eintrag ohne Nummer: nicht doppelt anlegen');
$l = Patientenaufruf::lage($k, $p('4713', 'Lena', 'Beispiel', '1980-03-02'));
check($l['art'] === 'neu' && $l['hinweis'] !== '' && $l['eintrag'] === $ridZu('Beispiel'), 'gleicher Name, andere Nummer: neuer Patient mit Hinweis');
$db->exec("UPDATE patienten SET nummer = '0815' WHERE nummer = '815'");
$db->exec("UPDATE patienten SET nummer = '815' WHERE nummer = '9999'");
check(str_contains(Patientenaufruf::lage($k, $p('815', 'Eva', 'Doppelt', '1955-05-05'))['meldung'], 'mehrfach'), 'Nummer doppelt (mit und ohne Null)');
check(Patientenaufruf::lage($k, $p('6001', 'Nele', 'Neu', '2001-01-01')) === ['art' => 'neu', 'ziel' => '', 'meldung' => '', 'eintrag' => 0, 'hinweis' => ''], 'nicht im Verzeichnis');
check(str_contains(Patientenaufruf::lage($person(['vorgaenge'], false), $p('6001', 'Nele', 'Neu', '2001-01-01'))['meldung'], 'Zum Anlegen fehlt'), 'Anlegen nur mit Recht');
check(Patientenaufruf::lage($k, $p('6001', 'Nele', 'Neu', ''))['art'] === 'meldung', 'ohne Geburtsdatum kein Anlegen');

// ---- Anlegen: Meldung an die Basis, einmal, streng nach Nummer
$dienst = static function () use ($dir): array { return zentral("$dir/patienten", static function ($v) use ($dir) { $v::$meldungen = "$dir/meldungen"; $v::$besitzerVon = static fn() => 'telefon'; return $v::meldungen(['telefon']); }); };
$neu = ['geschlecht' => 'female', 'telefone' => ['030 5550100', '0171 5550101', '0171 5550102']] + $p('006001', 'Nele', 'Neu', '2001-01-01');
wirft(fn() => Patientenaufruf::anlegen($person(['vorgaenge'], false), $neu), 'fehlt Ihnen das Recht');
wirft(fn() => Patientenaufruf::anlegen($k, $p('4711', geb: '1961-02-01')), 'nichts geöffnet');
Patientenaufruf::anlegen($k, $neu);
Patientenaufruf::anlegen($k, $neu);      // Doppelklick
$datei = glob("$dir/meldungen/*.json");
check(count($datei) === 2 && !preg_match('/6001|Neu|2001-01/', basename($datei[0])), 'Meldung ohne Angaben im Dateinamen');
$e = $dienst();
check(($e['neu'] ?? 0) === 1 && ($e['gleich'] ?? 0) === 1, 'einmal angelegt: ' . json_encode($e));
$e = V::nachPatientennummer('6001');
check($e['vorname'] === 'Nele' && $e['geburt'] === '2001-01-01' && $e['geschlecht'] === 'female' && $e['handy'] === '+491715550101' && str_contains((string)json_encode(V::eintrag((int)$e['rid'])), '5550100'), 'Angaben aus T2med: ' . json_encode($e));
check(Patientenaufruf::lage($k, $neu)['ziel'] === '/verwaltung/patienten?id=' . $e['rid'] . '&ansicht=uebersicht', 'danach die Übersicht');
Patientenaufruf::anlegen($k, $neu);
check(glob("$dir/meldungen/*.json") === [], 'schon da: keine weitere Meldung');
Patientenaufruf::anlegen($k, $p('4713', 'Lena', 'Beispiel', '1980-03-02'));
check(($dienst()['neu'] ?? 0) === 1 && V::nachPatientennummer('4712')['nachname'] === 'Beispiel' && V::nachPatientennummer('4713')['rid'] !== V::nachPatientennummer('4712')['rid'], 'zweiter Mensch mit gleichem Namen: eigener Eintrag');
$streng = static fn(string $nr, string $geb): string => zentral("$dir/patienten", static fn($v) => $v::melden(['format' => 1, 'patient' => ['nummer' => $nr, 'vorname' => 'Nele', 'nachname' => 'Neu', 'geburtsdatum' => $geb], 'anlegen' => true, 'nur_nummer' => true, 'handy' => '0171 9990000'], 'telefon'));
check($streng('6001', '2002-02-02') === 'nummer' && $streng('', '2001-01-01') === 'nummer' && $streng('815', '1955-05-05') === 'nummer' && V::nachPatientennummer('6001')['handy'] === '+491715550101', 'Basis: Widerspruch ändert nichts');
PraxisherzPatienten::$meldungen = "$dir/gibtsnicht";
wirft(fn() => Patientenaufruf::anlegen($k, $p('6002', 'Nils', 'Neu', '2002-01-01')), 'nimmt gerade nichts an');
PraxisherzPatienten::$meldungen = "$dir/meldungen";

// ---- Start aus T2med: einmaliger Code, Fehler verständlich
$t->p[0] = '0004711';
$c = $start();
check(Akte::startZiel($c, $k) === 'patient' && Akte::istStart($c), 'Ziel ansehen verbraucht den Code nicht');
$ziel2 = '';
check(Akte::einloesen($c, $t, $k, null, $ziel2)['nummer'] === '4711' && $ziel2 === 'patient', 'eingelöst, führende Nullen weg');
$t->p[0] = '4711';
wirft(fn() => Akte::einloesen($c, $t, $k), 'in T2med noch einmal');
$t->weg = true;
wirft(fn() => Akte::einloesen($start(), $t, $k), 'T2med ist nicht erreichbar');
$t->weg = false;
check(str_starts_with(Akte::starten(['aktion' => Sms::AKTION] + $ein, $t, $k, 'praxisherz.example.org', null, 'sms')['url'], 'https://praxisherz.example.org/telefon/#launch='), 'SMS wie bisher direkt ins Telefon');

// ---- Seiten über den echten Router
$aufruf = static function (string $uri, array $rechte, bool $verzeichnis, array $post = [], ?array $json = null) use ($dir, $umgebung): array {
    $server = $umgebung($rechte, $verzeichnis) + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post || $json !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'HTTP_HOST' => 'praxisherz.example.org', 'HTTP_X_PRAXISHERZ_CSRF' => str_repeat('d', 32)];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_COOKIE = ["tf_platz" => str_repeat("b", 64)]; $_POST = ' . var_export($post, true) . '; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true)
        . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true)
        . '); register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); ' . ($json === null ? '' : 'final class Koerper { public $context; private string $t = ""; public function stream_open($p, $m, $o, &$x): bool { $this->t = ' . var_export((string)json_encode($json), true) . '; return true; }'
        . ' public function stream_read(int $n): string { $r = substr($this->t, 0, $n); $this->t = substr($this->t, $n); return $r; } public function stream_eof(): bool { return $this->t === ""; } public function stream_stat(): array { return []; } }'
        . ' stream_wrapper_unregister("php"); stream_wrapper_register("php", "Koerper");') . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';      // php://input auf der Kommandozeile
    $env = ['PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_PATIENTEN_MELDUNGEN' => "$dir/meldungen", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PRAXISHERZ_AUSTAUSCH' => "$dir/fehlt", 'PATH' => getenv('PATH')];
    $proc = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . dirname(__DIR__, 3) . PATH_SEPARATOR . sys_get_temp_dir(), '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null, $env);
    $o = (string)stream_get_contents($r[1]); $err = (string)stream_get_contents($r[2]); proc_close($proc);
    check($err === '', "$uri: PHP-Meldung $err");
    preg_match('/#CODE=(\d+)$/', $o, $m);
    return [(int)$m[1], $o];
};
[$code, $o] = $aufruf('/telefon/patient', [], false);
check($code === 200 && str_contains($o, 'id="tf-laden"') && str_contains($o, 'aus T2med geladen'), 'Ladeseite auch ohne Rechte, keine Fehlerseite');
check($aufruf('/telefon/', [], false)[0] === 403 && $aufruf('/telefon/sms', [], false)[0] === 403, 'sonst bleibt das Telefon zu');
Akte::$platz = str_repeat('b', 64);      // wie das Cookie der Seitenaufrufe unten
Akte::vergessen($k);
$marke = Patientenaufruf::marke('ctx-1');
[$code, $o] = $aufruf("/telefon/patient?k=$marke", [], true);
check($code === 200 && str_contains($o, 'gilt nicht mehr'), 'ohne geöffneten Patienten');
$t->p = ['6003', 'Nina', 'Neuling', '2003-03-03'];
Akte::einloesen($start(), $t, $k);
$x = glob("$dir/meldungen/*.json");
check(count($x) === 1 && json_decode((string)file_get_contents($x[0]), true)['patient']['nummer'] === '6003', 'neuer Patient gleich beim Aufruf ans Verzeichnis gemeldet');
unlink($x[0]);      // Basis nimmt gerade nichts an: dann bleibt der Weg über den Knopf
[$code, $o] = $aufruf("/telefon/patient?k=$marke", [], true);
check($code === 200 && str_contains($o, 'Anlegen und Übersicht öffnen') && str_contains($o, 'Nina Neuling') && str_contains($o, '03.03.2003'), 'Seite „Neuer Patient“');
check(str_contains($aufruf('/telefon/patient?k=' . Patientenaufruf::marke('ctx-2'), [], true)[1], 'gilt nicht mehr'), 'Adresse eines anderen Aufrufs zeigt nicht diesen Patienten');
$form = ['k' => $marke, 'praxisherz-csrf' => str_repeat('d', 32)];
check($aufruf('/telefon/patient', [], true, ['praxisherz-csrf' => 'falsch'] + $form)[0] === 422 && glob("$dir/meldungen/*.json") === [], 'ohne gültige Marke nichts anlegen');
check($aufruf('/telefon/patient', ['vorgaenge'], false, $form)[0] === 422 && glob("$dir/meldungen/*.json") === [], 'ohne Recht nichts anlegen');
check($aufruf('/telefon/patient', [], true, $form)[0] === 303 && count(glob("$dir/meldungen/*.json")) === 1, 'angelegt');
check(str_contains($aufruf("/telefon/patient?k=$marke&w=1", [], true)[1], 'wird angelegt'), 'wartet auf die Basis');
check(str_contains($aufruf("/telefon/patient?k=$marke&w=" . (Patientenaufruf::WARTEN_MAX + 1), [], true)[1], 'noch nicht im Verzeichnis angekommen'), 'gibt nach einer Weile auf');
$dienst();
check($aufruf("/telefon/patient?k=$marke&w=2", [], true)[0] === 303, 'da: weiter zur Übersicht');
// Einlösen über den Browserweg
$schritt = static fn(string $code, array $rechte, bool $vz): array => (static function (array $r): array { return [$r[0], json_decode((string)preg_replace('/\n#CODE=\d+$/', '', $r[1]), true)]; })($aufruf('/telefon/verzeichnis/schritt', $rechte, $vz, [], ['code' => $code]));
$t->p = ['4711', 'Max', 'Mustermann', '1960-02-01'];
$c = $start();
[$code, $j] = $schritt($c, [], false);
check($code === 403 && str_contains($j["fehler"] ?? "", "Recht „Verzeichnis“") && Akte::istStart($c), "ohne Recht: Meldung, Patient ungelesen " . $code . json_encode($j));
[$code, $j] = $schritt($c, [], true);
check($code === 200 && $j['weiter'] === $ziel && $j['nummer'] === '4711' && $j['vorname'] === 'Max' && $j['kontext'] === 'ctx-1', 'gleich zur Übersicht: ' . json_encode($j));
check($schritt($c, [], true)[0] >= 400, 'Code nur einmal');
$t->p[3] = '1961-02-01';
[, $j] = $schritt($start(), [], true);
check($j['weiter'] === "/telefon/patient?k=$marke" && str_contains($aufruf($j['weiter'], [], true)[1], 'nichts geöffnet'), 'Widerspruch: Meldung statt Übersicht');
$t->p = ['6004', 'Nora', 'Neuer', '2004-04-04'];
[, $j] = $schritt($start(), [], true);
check($j['weiter'] === "/telefon/patient?k=$marke&w=1" && str_contains($aufruf($j['weiter'], [], true)[1], 'wird angelegt') && ($dienst()['neu'] ?? 0) === 1 && $aufruf($j['weiter'], [], true)[0] === 303, 'neuer Patient: von selbst zur Übersicht');
$t->p = ['4711', 'Max', 'Mustermann', '1961-02-01'];
$sms = Akte::starten(['aktion' => Sms::AKTION] + $ein, $t, $k, 'praxisherz.example.org', null, 'sms')['url'];
check(preg_match('/launch=([0-9a-f]{64})/', $sms, $m) === 1 && $schritt($m[1], [], true)[0] === 403, 'SMS weiter nur mit dem Recht „Anliegen“');

// ---- GDT-Weg
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt"]]));
$zeilen = '';
foreach (['8000' => '6302', '8100' => '00000', '9218' => '02.10', '3000' => '0004711', '3101' => 'Mustermann', '3102' => 'Max', '3103' => '01021960'] as $f => $w) $zeilen .= sprintf('%03d', strlen((string)$w) + 9) . $f . $w . "\r\n";
$kg = $person([], true);
$g = ['aktion' => Patientenaufruf::AKTION, 'gdt' => base64_encode($zeilen), 'arbeitsplatz' => str_repeat('d', 16)];
check(PraxisherzGdt::istAufruf($kg, $g), 'GDT-Aufruf erkannt');
$u = Akte::ausGdt($g, $kg, 'praxisherz.example.org', null, Akte::zielZurAktion($g['aktion']))['url'];
check(preg_match('~/patient-oeffnen#launch=([0-9a-f]{64})~', $u, $m) === 1, 'GDT: gleicher Weg');
[$code, $j] = $schritt($m[1], [], true);
check($code === 200 && $j['weiter'] === $ziel, 'GDT: Übersicht ' . json_encode($j));
echo "patientenaufruf.php: alles in Ordnung\n";
