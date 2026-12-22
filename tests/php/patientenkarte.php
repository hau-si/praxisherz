<?php
declare(strict_types=1);
// Patientenkarte: Antwort der Basis (POST /patienten/karte) und die Antworten aller Module (POST <pfad>/patient-karte) gegen die Vorschaudaten.
// Rechte je Person und Modul, CSRF, nie raten, eigener Vorgang, SMS nur an die Nummer des Verzeichnisses, nichts im Protokoll. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Modules, PatientenKarte, Request, Response, Verzeichnis, Web};

$root = dirname(__DIR__, 2);
const MAX = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];

// ---- Basis --------------------------------------------------------------------------------------------------------------
$env = new Env();
$mods = $env->modules->all();
foreach (['telefon', 'fragebogen'] as $id) { $m = $mods['kasse']; $m['module']['id'] = $id; $m['module']['name'] = ucfirst($id); $m['web']['path'] = "/$id"; $m['web']['patient'] = $id === 'telefon'; $m['connections'] = [['id' => 'patienten', 'purpose' => 'Test']]; $mods[$id] = $m; }
$env->modules = Modules::fromArray(array_values($mods));
$env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$rid = Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['0151 23456789'], 'email' => 'max@example.org', 'rechnung' => 'mail'], 'patient', 'Test');
Verzeichnis::einwilligungSetzen($rid, 'ja', 'fragebogen', 'Fragebogen');
[$a] = admin_browser($env);
[$bert] = $env->user('bert');
$env->users->setAccess($bert, 'telefon', false, ['paid']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$b->get('/konto');
$frage = static fn(Browser $b, array $j, ?string $marke = null, string $modul = 'telefon'): Response => $b->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip, json_encode($j + ['modul' => $modul, 'csrf' => $marke ?? Web::moduleCsrf($b->csrf, $modul), 'patient' => MAX])));
$r = $frage($a, []);
$j = json_decode($r->body, true);
check($r->status === 200 && array_column($j['module'], 'id') === ['telefon'] && $j['module'][0]['pfad'] === '/telefon' && $j['module'][0]['csrf'] === Web::moduleCsrf($a->csrf, 'telefon'), 'nur Module mit „patient“: ' . $r->body);
check($j['verzeichnis']['mail']['stufe'] === 'ok' && $j['verzeichnis']['mail']['quelle'] !== '' && $j['verzeichnis']['rechnung']['stufe'] === 'ok', 'Einwilligung mit Quelle: ' . $r->body);
check($frage($a, [], 'falsch')->status === 403, 'falsche CSRF-Marke');
$r = $frage($b, []);
check($r->status === 200 && json_decode($r->body, true)['verzeichnis'] === null, 'ohne Recht auf das Verzeichnis keine Einwilligungen: ' . $r->body);
check($frage($b, [], null, 'kasse')->status === 403, 'ohne Zugang zum Modul keine Antwort');
check($frage($b, ['aktion' => 'widerrufen'])->status === 422 && Verzeichnis::eintrag($rid)['einw'] === 'ja', 'ohne Recht kein Widerruf');
check(json_decode($frage($a, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']])->body, true)['verzeichnis'] === null, 'nur Nachname und Geburtsdatum: nichts');
check(json_decode($frage($a, ['patient' => ['geburtsdatum' => '1971-04-01'] + MAX])->body, true)['verzeichnis'] === null, 'Nummer mit anderem Geburtsdatum: nichts');
check(json_decode($frage($a, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann, Max', 'geburtsdatum' => '1970-04-01']])->body, true)['verzeichnis'] !== null, 'ganzer Name und Geburtsdatum: sicherer Treffer');
check($frage($a, ['aktion' => 'muendlich'])->status === 422, 'mündlich ersetzt nie eine schriftliche Einwilligung');
$j = json_decode($frage($a, ['aktion' => 'widerrufen'])->body, true);
check($j['ok'] && $j['verzeichnis']['mail']['stufe'] === 'err' && $j['verzeichnis']['rechnung']['stufe'] === 'warn' && !Verzeichnis::ohneRueckfrage(Verzeichnis::eintrag($rid)), 'widerrufen: ' . json_encode($j));
$j = json_decode($frage($a, ['aktion' => 'muendlich'])->body, true);
check($j['verzeichnis']['mail']['stufe'] === 'warn' && !Verzeichnis::ohneRueckfrage(Verzeichnis::eintrag($rid)), 'mündlich bleibt gelb, Rückfrage vor jedem Versand');
check(json_decode($frage($a, ['aktion' => 'rechnung-post'])->body, true)['ok'] && Verzeichnis::eintrag($rid)['rechnung'] === 'post', 'Rechnungen per Post');
check($frage($a, ['aktion' => 'anfordern'])->status === 200 && $frage($a, ['aktion' => 'loeschen'])->status === 422, 'anfordern; unbekannter Schritt');
check(!preg_match('/4711|Mustermann|example\.org/', (string)@file_get_contents($env->dir . '/audit.log')), 'keine Patientendaten im Protokoll');

// ---- Module (jede Anfrage in einem eigenen PHP-Prozess über die Vorschau) ------------------------------------------------------
$dir = tmpdir();
$lauf = static function (array $befehl, array $u) use ($root): void {
    $p = proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $rohre, $root, $u + getenv());
    fclose($rohre[0]); $aus = stream_get_contents($rohre[1]);
    check(proc_close($p) === 0, implode(' ', $befehl) . ": $aus");
};
$lauf([PHP_BINARY, 'scripts/kasse-vorschau/init.php'], ['VORSCHAU_DATEN' => "$dir/kasse"]);
$lauf([PHP_BINARY, 'scripts/modul-vorschau/init.php'], ['VORSCHAU_DATEN' => "$dir/module", 'OMP_THREAD_LIMIT' => '1']);
$lauf([PHP_BINARY, 'scripts/modul-vorschau/init-karte.php', "$dir/module", "$dir/kasse"], []);
$ruf = static function (string $modul, array $ein, string $rolle = 'admin', string $rechte = '', string $marke = 'x', string $methode = 'POST') use ($root, $dir): array {
    $s = ['REQUEST_URI' => "/$modul/patient-karte", 'REQUEST_METHOD' => $methode, 'HTTP_X_PRAXISHERZ_CSRF' => $marke, 'PRAXISHERZ_BENUTZER' => 'bert', 'PRAXISHERZ_NAME' => 'Bert', 'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '192.0.2.10'];
    $code = '$_SERVER = ' . var_export($s, true) . ' + $_SERVER; register_shutdown_function(function () { echo "\n#" . (http_response_code() ?: 200); }); require ' . var_export("$root/scripts/modul-vorschau/router.php", true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $r, $root, ['VORSCHAU_DATEN' => "$dir/module", 'VORSCHAU_KASSE' => "$dir/kasse"] + getenv());
    fwrite($r[0], json_encode($ein + ['patient' => MAX])); fclose($r[0]);
    $aus = stream_get_contents($r[1]); $fehler = stream_get_contents($r[2]); proc_close($p);
    check(trim($fehler) === '' , "$modul: PHP-Meldung: $fehler");
    preg_match('/^(.*)\n#(\d+)$/s', $aus, $m);
    return [(int)($m[2] ?? 0), json_decode($m[1] ?? '', true) ?? [], $aus];
};
$module = ['kasse' => ['2 offene Rechnungen', 'kassieren'], 'telefon' => ['Rezept oder Überweisung', 'vorgaenge'], 'dokumente' => ['Krankenhausbrief', 'eingang'], 'fragebogen' => ['Fragebogen ausgefüllt', 'einladen'],
    'signatur' => ['Unterschrift offen', 'vorgaenge'], 'sono' => ['Befund fehlt', 'auftrag']];
foreach ($module as $m => [$text, $recht]) {
    [$c, $j, $roh] = $ruf($m, []);
    check($c === 200 && str_contains($j['zeilen'][0]['text'] ?? '', $text) && str_starts_with($j['zeilen'][0]['link'], "/$m/") && !preg_match('/4711|ustermann|1970/', json_encode($j['zeilen'])), "$m: offene Zeile ohne Patientendaten: $roh");
    check(($ruf($m, [], 'mitarbeiter', $recht)[1]['zeilen'] ?? []) !== [], "$m: Recht $recht genügt");
    [$c, $j, $roh] = $ruf($m, [], 'mitarbeiter', 'gibtsnicht');
    check(($j['zeilen'] ?? []) === [] && !isset($j['sms']) && !isset($j['anrufen']) && !isset($j['datenschutz']), "$m: ohne Recht nichts: $roh");
    check($ruf($m, [], marke: 'falsch')[0] === 403 && in_array($ruf($m, [], methode: 'GET')[0], [403, 405], true), "$m: nur POST mit CSRF-Marke");
    // Nie raten: anderes Geburtsdatum, anderer Vorname, nur Name
    foreach ([['nummer' => '', 'geburtsdatum' => '1970-04-02'] + MAX, ['nummer' => '', 'vorname' => 'Moritz'] + MAX, ['nummer' => '9999', 'vorname' => 'Mia', 'nachname' => 'Beispiel', 'geburtsdatum' => '1990-05-05']] as $p)
        check(($ruf($m, ['patient' => $p])[1]['zeilen'] ?? []) === [], "$m: fremder Patient");
    check($ruf($m, ['patient' => ['nummer' => '', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '']])[0] === 422, "$m: nur der Name genügt nicht");
    check(($ruf($m, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann, Max', 'geburtsdatum' => '1970-04-01']])[1]['zeilen'] ?? []) !== [], "$m: ganzer Name in einem Feld");
}
// Eigener Vorgang nicht noch einmal
$id = static fn(string $m, string $muster): string => preg_match($muster, $ruf($m, [])[1]['zeilen'][0]['link'], $t) ? $t[1] : '';
check($ruf('sono', ['vorgang' => $id('sono', '/id=(\d+)/')])[1]['zeilen'] === [] && $ruf('dokumente', ['vorgang' => $id('dokumente', '/id=(\d+)/')])[1]['zeilen'] === []
    && $ruf('telefon', ['vorgang' => $id('telefon', '/id=(.+)$/')])[1]['zeilen'] === [], 'geöffneter Vorgang fehlt');
check(str_starts_with($ruf('kasse', ['vorgang' => $id('kasse', '/rechnung=([a-f0-9]{32})/')])[1]['zeilen'][0]['text'], '1 offene Rechnung,'), 'Kasse: die andere Rechnung bleibt');
// Telefon: Nummern und Texte nur mit Recht, SMS nur an die Nummer aus dem Verzeichnis
[, $j] = $ruf('telefon', []);
check(count($j['anrufen']) === 2 && $j['sms']['anzeige'] === '0151 23456789' && str_contains($j['sms']['texte'][0]['text'], 'Max Mustermann') && !str_contains(json_encode($j['sms']['texte']), '{{'), 'Anrufen, SMS, Platzhalter gefüllt');
$nur = $ruf('telefon', [], 'mitarbeiter', 'waehlen')[1];
check(isset($nur['anrufen']) && !isset($nur['sms']), 'nur wählen');
$post = static fn(): int => count(array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/module", FilesystemIterator::SKIP_DOTS)), false), static fn($f) => str_contains((string)@file_get_contents((string)$f), 'Probe der Karte')));
check($ruf('telefon', ['aktion' => 'sms', 'an' => '+4915199999999', 'text' => 'Probe der Karte'])[0] === 422 && $post() === 0, 'fremde Nummer abgelehnt');
check($ruf('telefon', ['aktion' => 'sms', 'an' => $j['sms']['kennung'], 'text' => 'Probe der Karte'], 'mitarbeiter', 'waehlen')[0] === 422 && $post() === 0, 'ohne Recht keine SMS');
[$c, $s, $roh] = $ruf('telefon', ['aktion' => 'sms', 'an' => $j['sms']['kennung'], 'text' => 'Probe der Karte']);
check($c === 200 && $s['ok'] && $post() >= 1, "SMS geht in den Ausgang: $roh");
// Signatur: Datenschutz mit Quelle und Widerruf
check($ruf('signatur', [])[1]['datenschutz']['stufe'] === 'ok' && $ruf('signatur', [])[1]['datenschutz']['quelle'] !== '', 'Datenschutz unterschrieben, mit Quelle');
check($ruf('signatur', ['aktion' => 'widerrufen'], 'mitarbeiter', 'vorlagen')[0] === 422, 'Widerruf nur mit Recht');
[$c, $s] = $ruf('signatur', ['aktion' => 'widerrufen']);
check($c === 200 && $s['datenschutz']['stufe'] !== 'ok' && $ruf('signatur', [])[1]['datenschutz']['stufe'] !== 'ok', 'Datenschutz widerrufen');
check($ruf('sono', ['aktion' => 'widerrufen'])[0] === 422, 'unbekannter Schritt');
echo "Patientenkarte in Ordnung.\n";
