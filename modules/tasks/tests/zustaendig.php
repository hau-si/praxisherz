<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul tasks: Funktionen ziehen als „Zuständigkeiten“ in die Basis um (echte Klasse der Basis auf der anderen Seite), Karte in „Mein Tag“. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/bootstrap.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use Praxisherz\Core\{Bereiche, Database, Modules, Secrets, Users, Zustaendigkeiten};
use PraxisherzTasks\{Ablaeufe, Aufgaben, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tasks-zust-' . bin2hex(random_bytes(4));
foreach (['daten', 'spool/tasks', 'spool/auswertung', 'verbindungen', 'basis'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/verbindungen/tasks.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/spool/tasks"]]));
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), "$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));

/** Seite des Moduls im eigenen PHP-Prozess; $zust = was die Basis im Kopf mitschickt (null = ältere Basis). */
function aufruf(string $dir, string $uri, string $wer, bool $admin, ?array $zust, ?array $post = null): string {
    $personen = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['abhaken']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['Labor'], 'a' => false, 'r' => ['abhaken']], ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => [], 'a' => true, 'r' => []]];
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post === null ? 'GET' : 'POST', 'PRAXISHERZ_PFAD' => '/tasks', 'PRAXISHERZ_BENUTZER' => $wer, 'PRAXISHERZ_NAME' => $wer, 'PRAXISHERZ_ROLLE' => $admin ? 'admin' : 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => 'abhaken', 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($personen)), 'PRAXISHERZ_ARBEITSPLATZ' => $zust === null ? '' : rawurlencode(json_encode($zust)),
        'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/tasks/' => 'Aufgaben'], 'ids' => ['/tasks/' => 'tasks'], 'admin' => $admin, 'login' => $wer]))];
    $hilfe = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_POST = ' . var_export($post ?? [], true) . '; require ' . var_export($hilfe, true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["tk_ort"] ?? ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => $hilfe, 'PATH' => '/usr/bin:/bin', 'PRAXISHERZ_TASKS_WURZEL' => "$dir/austausch", 'PRAXISHERZ_TASKS_VERBINDUNGEN' => "$dir/verbindungen"]);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}

// Bisheriger Stand: eigene Funktionen mit Aufgabe und Grippe-Ablauf
Speicher::$data = "$dir/daten";
aufruf($dir, '/tasks/', 'erika', true, null);
$logins = ['anna', 'ben', 'erika'];
$fid = array_column(Aufgaben::funktionen(), 'id', 'name');
$impf = (int)$fid['Impfmanagement'];
Aufgaben::funktionSpeichern($impf, 'Impfmanagement', '', ['anna'], $logins);
$dmp = Aufgaben::funktionSpeichern(0, 'DMP', 'Labor', ['erika'], $logins);
aufruf($dir, '/tasks/listen', 'erika', true, null, ['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Impfstoff zählen', 'ziel' => 'funktion:' . $impf, 'intervall' => 'tag', 'wochentage' => ['1', '2', '3', '4', '5', '6', '7'], 'praxisherz-csrf' => str_repeat('b', 64)]);
$ablauf = static fn(): array => Speicher::pdo()->query("SELECT art, ziel FROM ablaeufe WHERE titel LIKE '%rippe%'")->fetch(PDO::FETCH_ASSOC) ?: [];
check($ablauf() == ['art' => 'funktion', 'ziel' => $impf], 'Grippe-Ablauf hängt am Impfmanagement: ' . json_encode($ablauf()));
$vorher = Aufgaben::funktionen();

// Ältere Basis: nichts geht verloren, alles bleibt hier änderbar
$o = aufruf($dir, '/tasks/listen', 'erika', true, null);
check(str_contains($o, 'Neue Funktion') && Aufgaben::funktionen() === $vorher, 'ohne neue Basis wie bisher');
$datei = json_decode((string)file_get_contents("$dir/spool/tasks/funktionen.json"), true);
check($datei['format'] === 1 && in_array(['id' => $dmp, 'name' => 'DMP', 'gruppe' => 'Labor', 'personen' => ['erika']], $datei['funktionen'], true) && $datei['aufgaben'] === [(string)$impf => 2], 'gemeldet mit Zahl aus Aufgabe und Ablauf: ' . json_encode($datei));
check(!is_file("$dir/spool/tasks/funktionen.json.neu"), 'keine Zwischendatei');

// Die Basis übernimmt (echte Klasse) und schickt ihre Liste zurück
$db = new Database("$dir/basis"); $db->migrate();
$roh = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__, 3) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 3) . '/modules')), true)['modules'];
$module = Modules::fromArray(array_values(array_filter($roh, static fn(array $m): bool => in_array($m['module']['id'], ['tasks', 'auswertung'], true))));
$users = new Users($db, Secrets::fromKey(random_bytes(32)), $module);
$ids = [];
foreach ($logins as $l) { $ids[$l] = $users->create($l, ucfirst($l), false); $users->setAccess($ids[$l], 'tasks', false, ['abhaken']); }
$users->setAccess($ids['anna'], 'auswertung', false, ['patienten']);
(new Praxisherz\Core\Groups($db, $module))->set('Labor', [], []);
Bereiche::$wurzel = "$dir/spool";
$basis = static fn(): Zustaendigkeiten => new Zustaendigkeiten($db, $users, $module);
$basis()->einsammeln();
$kopf = static fn(string $l): array => $basis()->kopf('tasks', $ids[$l]);
check($kopf('anna')['zustaendig_uebernommen'] === true && array_column($kopf('anna')['zustaendigkeiten'], 'id') === array_map('intval', array_column($vorher, 'id')), 'Kennungen bleiben');
aufruf($dir, '/tasks/', 'anna', false, $kopf('anna'));
$gleich = static fn(array $f): array => array_map(static fn(array $x): array => [(int)$x['id'], $x['name'], $x['gruppe'], $x['personen']], $f);
check($gleich(Aufgaben::funktionen()) === $gleich($vorher), 'nach dem Umzug unverändert: ' . json_encode(Aufgaben::funktionen()));
$o = aufruf($dir, '/tasks/', 'anna', false, $kopf('anna'));
check(str_contains($o, 'Impfstoff zählen') && str_contains($o, 'Zuständig für:') && $ablauf() == ['art' => 'funktion', 'ziel' => $impf], 'Aufgabe und Ablauf behalten ihre Zuordnung');
$o = aufruf($dir, '/tasks/listen', 'erika', true, $kopf('erika'));
check(!str_contains($o, 'Neue Funktion') && !str_contains($o, 'funktion-speichern') && str_contains($o, 'href="/verwaltung/zustaendigkeiten">Zuständigkeiten ändern</a>'), 'nur noch der Verweis');
foreach (['funktion-speichern', 'funktion-loeschen'] as $a) check(str_contains(rawurldecode(aufruf($dir, '/tasks/listen', 'erika', true, $kopf('erika'), ['aktion' => $a, 'id' => (string)$impf, 'name' => 'X', 'praxisherz-csrf' => str_repeat('b', 64)])), 'fehler=Zuständigkeiten+legen+Admins'), "$a gesperrt");

// Umbenannt, Person gewechselt, gelöscht, neu
$form = static fn(string $n, array $p): array => ['name' => $n, 'gruppe' => '', 'vertretung' => '', 'personen' => array_map(static fn(string $l): string => (string)$ids[$l], $p), 'listen' => []];
$basis()->speichern($impf, $form('Impfungen', ['ben']));
$basis()->loeschen($dmp);
$neu = $basis()->speichern(0, $form('Chroniker', ['anna']));
aufruf($dir, '/tasks/', 'anna', false, $kopf('anna'));
$f = array_column(Aufgaben::funktionen(), null, 'id');
check($f[$impf]['name'] === 'Impfungen' && $f[$impf]['personen'] === ['ben'] && !isset($f[$dmp]) && $f[$neu]['personen'] === ['anna'] && $neu >= Zustaendigkeiten::START_ID, 'Änderungen der Basis gelten hier');
check(str_contains(aufruf($dir, '/tasks/', 'ben', false, $kopf('ben')), 'Impfstoff zählen') && !str_contains(aufruf($dir, '/tasks/', 'anna', false, $kopf('anna')), 'Impfstoff zählen'), 'die Aufgabe folgt der Person');
try { $basis()->loeschen($impf); check(false, 'mit Aufgaben gelöscht'); } catch (Praxisherz\Core\Problem $e) { check(str_contains($e->getMessage(), 'gehören noch 2 Aufgaben'), $e->getMessage()); }

// Karte in „Mein Tag“: dieselbe wie auf der Startseite, in den Hinweisen des Moduls nicht noch einmal
$basis()->speichern($neu, $form('DMP', ['anna', 'ben']));
file_put_contents("$dir/spool/auswertung/zustaendig-listen.json", json_encode(['format' => 1, 'zeit' => time(), 'listen' => ['dmp-ohne-termin'], 'zahlen' => ['dmp-ohne-termin' => 1234]]));
$o = aufruf($dir, '/tasks/', 'anna', false, $kopf('anna'));
$teil = static fn(string $h): string => preg_match('#<section class="card zk".*?</section>#s', $h, $m) === 1 ? $m[0] : '';
check($teil($o) !== '' && $teil($o) === $teil($basis()->karte($ids['anna'])) && str_contains($teil($o), '<strong>1.234</strong> im DMP noch dran'), 'gleiche Karte wie auf der Startseite: ' . $teil($o));
check(strpos($o, 'class="card zk"') < strpos($o, 'tk-platzwahl'), 'ganz oben');
check(str_contains($teil(aufruf($dir, '/tasks/', 'ben', false, $kopf('ben'))), 'Ihnen fehlt das Recht dafür.'), 'ohne Recht für die Auswertung');
check(!str_contains(aufruf($dir, '/tasks/hinweise', 'anna', false, $kopf('anna')), '1.234'), 'nicht doppelt in den Hinweisen');
$boese = $kopf('anna'); $boese['zustaendig_karte']['karten'][0]['zeilen'][0] = ['link' => 'https://example.org/', 'n' => 5, 'was' => '<b>x', 'dazu' => '', 'tun' => 'y', 'darf' => true];
check(!str_contains(aufruf($dir, '/tasks/', 'anna', false, $boese), 'https://example.org/'), 'nur Links in Praxisherz');
// Fehlen die Zahlen, gibt es keine Entwarnung; erst eine frische Null sagt, dass nichts mehr offen ist
unlink("$dir/spool/auswertung/zustaendig-listen.json");
check($teil(aufruf($dir, '/tasks/', 'anna', false, $kopf('anna'))) === '', 'ohne Zahlen nichts');
file_put_contents("$dir/spool/auswertung/zustaendig-listen.json", json_encode(['format' => 1, 'zeit' => time(), 'listen' => ['dmp-ohne-termin'], 'zahlen' => ['dmp-ohne-termin' => 0]]));
$db->store('recall.gruppen', json_encode(['zeit' => time(), 'anlaesse' => []]));
$ohneBild = static fn(string $h): string => (string)preg_replace('#<svg.*?</svg>#s', '', $h);
$o = $teil(aufruf($dir, '/tasks/', 'anna', false, $kopf('anna')));
check(str_contains($o, '<h2>DMP</h2>') && str_contains($o, 'nichts mehr offen') && $ohneBild($o) === $ohneBild($teil($basis()->karte($ids['anna']))) && $teil(aufruf($dir, '/tasks/', 'erika', true, $kopf('erika'))) === '', 'danach „nichts mehr offen“ mit Namen, bei anderen nichts: ' . $o);
// In der Basis gelöscht, während dieses Modul entfernt war: Aufgaben und Personen bleiben sichtbar
$ohne = new Zustaendigkeiten($db, $users, Modules::fromArray(array_values(array_filter($roh, static fn(array $m): bool => $m['module']['id'] === 'auswertung'))));
$ohne->loeschen($impf);
check(str_contains(aufruf($dir, '/tasks/', 'ben', false, $kopf('ben')), 'Impfstoff zählen') && in_array($impf, array_map('intval', array_column(Aufgaben::funktionen(), 'id')), true), 'keine Aufgabe verwaist');
echo "tasks Zuständigkeiten: in Ordnung\n";
