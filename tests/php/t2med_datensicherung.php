<?php
declare(strict_types=1);
// Datensicherung auf dem T2med-Server: Ordner, Leseprogramm und Uhrzeiten je Rechner, Suche auf Knopfdruck, Meldungen. Nur erfundene Pfade.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Fluechtig, Lizenz, Modules, Problem, Request, Response, Starter, T2medDatensicherung, Users, Web};

[$env, $con] = con_env();
(new \Praxisherz\Core\Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
$mods = array_values($env->modules->all()); $vorlage = $env->modules->all()['kasse'];
$vorlage['module'] = ['id' => 'auswertung', 'name' => 'Auswertung'] + $vorlage['module']; $vorlage['web'] = ['path' => '/auswertung', 'agent' => true] + $vorlage['web'];
$mods[] = $vorlage; $env->modules = Modules::fromArray($mods); $env->users = new Users($env->db, $env->secrets, $env->modules);
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
Lizenz::$state = $env->dir . '/lizenz'; mkdir(Lizenz::$state); Lizenz::$unit = $env->dir . '/lizenz.path';
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con, null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$agent = static fn(string $pfad, array $json, string $token, ?string $zert = null): Response =>
    $web('192.0.2.50')->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . ($zert === null ? '' : ':8444'), 'authorization' => 'Bearer ' . $token], '192.0.2.50', (string)json_encode($json), $zert));
$pcs = [];
foreach (['T2MED-SERVER', 'EMPFANG-PC'] as $n) {
    $a = json_decode($agent('/agent/anmelden', ['rechner' => $n, 'system' => 'windows'], $st->key())->body, true);
    exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/$n.key") . ' -out ' . escapeshellarg("$env->dir/$n.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null', $o, $code);
    $a['zert'] = rawurlencode((string)file_get_contents("$env->dir/$n.crt")); $agent('/agent/zertifikat', [], $a['token'], $a['zert']); $pcs[] = $a;
}
[$server, $empfang] = $pcs; $id = $server['id'];
const ORDNER = 'E:\Beispiel\Sicherungen'; const PROG = 'E:\Beispiel\bin\pg_restore.exe';
$holen = static fn(array $a, ?array $d = []): ?array => json_decode($agent('/agent/abholen', ['version' => '2.31.0', 'zuordnung' => ['nummer' => 3, 'pruef' => str_repeat('a', 64), 'bereit' => 0]] + ($d === null ? [] : ['datensicherung' => (object)$d]), $a['token'], $a['zert'])->body, true)['datensicherung'] ?? null;
$ganz = static fn(): Response => $b->get('/verwaltung/t2med?reiter=auswertung');
$seite = static function () use ($ganz): string { return preg_match('#<h3 id="datensicherung">.*?(?=<h2)#s', $ganz()->body, $m) ? $m[0] : ''; };
$tun = static fn(array $f): Response => $b->post(T2medDatensicherung::PFAD, $f + ['pc' => $id]);
$speichern = static fn(string $o, string $w, string $z): Response => $tun(['aktion' => 'speichern', 'ordner' => $o, 'werkzeug' => $w, 'zeiten' => $z]);
$ds = new T2medDatensicherung($env->db);
$wert = static fn(string $h, string $n): string => preg_match('/name="' . $n . '"[^>]* value="([^"]*)"/', $h, $m) ? html_entity_decode($m[1]) : '?';
$eigen = ['ordner' => '/srv/demo/sicherung', 'werkzeug' => '/usr/local/bin/demo-lesen', 'zeiten' => ['12:00', '20:00']]; $leer = ['ordner' => '', 'werkzeug' => '', 'zeiten' => []];

// ---- Erst nach dem Einschalten, nur der gewählte Rechner, nur Admin
check($seite() === '' && $holen($server) === null && $tun(['aktion' => 'suchen'])->status === 422, 'vor dem Einschalten nichts');
$b->post('/verwaltung/t2med/auswertung', ['aktion' => 'an', 'gelesen' => '1', 'pc' => $id]);
check(str_contains($seite(), 'noch nicht gemeldet'), 'noch keine Meldung');
check($holen($server, null) === null && str_contains($h = $seite(), 'So aktualisieren Sie ihn</summary>') && str_contains($h, '<ol class="steps">') && !str_contains($h, '<form') && str_contains($ganz()->body, 'id="agent-neu"'), 'älterer Agent: Hinweis statt Formular');
check($holen($server) === ['ordner' => '', 'werkzeug' => '', 'zeiten' => [], 'kennung' => '', 'suchen' => 'erst'] && $holen($empfang) === null, 'nur der T2med-Server; sucht einmal nach dem Einschalten');
check(json_decode($agent('/agent/abholen', ['version' => '2.31.0', 'datensicherung' => (object)[]], $server['token'])->body, true)['datensicherung'] ?? null === null, 'nie ohne sein Zertifikat');
[$uid] = $env->user('carla'); $c = new Browser($env, '192.0.2.11'); $c->web = static fn(): Web => $web($c->ip); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($c->post(T2medDatensicherung::PFAD, ['aktion' => 'suchen', 'pc' => $id])->status === 403, 'nur Admin');
check($b->post(T2medDatensicherung::PFAD, ['aktion' => 'suchen', 'pc' => $empfang['id']])->status === 422 && $tun(['aktion' => 'x'])->status === 422, 'anderer Rechner, unbekannte Aktion');

// ---- Datei für alle Praxen: Angaben sind Pflicht, vorbelegt mit dem Gefundenen
$jetzt = time();
$fund = ['marke' => 'erst', 'programme' => [PROG, "C:\\x\"><script>", 5], 'ordner' => [['ordner' => ORDNER, 'zahl' => 12, 'neueste' => $jetzt - 3600, 'zeiten' => ['06:30', '18:00', 'x']], ['ordner' => '\\\\server\\x', 'zahl' => 1, 'neueste' => 1, 'zeiten' => []]]];
$m = ['stand' => 'fehlt', 'eigen' => $leer, 'ordner' => '', 'werkzeug' => '', 'zeiten' => [], 'seit' => 0];
check(!isset($holen($server, $m + ['fund' => $fund])['suchen']), 'Ergebnis angekommen, nicht noch einmal suchen');
$h = $seite(); $sauber = $ds->conf($id)['fund'];
check(str_contains($h, 'Es fehlt noch: der Ordner der Sicherungen, das Leseprogramm, die Uhrzeiten.') && substr_count($h, ' required') === 3 && str_contains($h, 'mit dem ausgefüllt, was der Agent dort gefunden hat'), 'Pflicht: ' . $h);
check($wert($h, 'ordner') === ORDNER && $wert($h, 'werkzeug') === PROG && $wert($h, 'zeiten') === '06:30, 18:00' && str_contains($h, '12 Sicherungen') && !str_contains($h, '<script') && !str_contains($h, '\\\\server'), 'vorbelegt, Ungültiges verworfen');
check(!str_contains(json_encode($ds->conf($id)), 'script') && $ds->conf($id)['ordner'] === '' && $ds->offen($id) && str_contains($ganz()->body, 'Datensicherung prüfen'), 'Fund ist nur ein Vorschlag, Karte bleibt offen');

// ---- Prüfen der Eingaben
foreach ([['', PROG, '12:00', 'Bitte „Ordner der Sicherungen“ ausfüllen'], [ORDNER, '', '12:00', 'Bitte „Leseprogramm“ ausfüllen'], [ORDNER, PROG, '', 'Bitte die Uhrzeiten eintragen'], ['\\\\server\\sicherung', PROG, '12:00', 'Adressen im Netzwerk'], ['Sicherungen', PROG, '12:00', 'den ganzen Pfad'],
    ['E:\\', PROG, '12:00', 'kein ganzes Laufwerk'], ['/srv/../etc', PROG, '12:00', 'den ganzen Pfad'], ["/srv/\u{202e}a", PROG, '12:00', 'den ganzen Pfad'], [ORDNER, 'E:\Beispiel\bin', '12:00', 'nicht nur seinen Ordner'], [ORDNER, 'C:\Windows\cmd.exe', '12:00', 'nicht das Leseprogramm'],
    [ORDNER, PROG, 'abends', 'so eintragen: 12:00, 20:00'], [ORDNER, PROG, '24:00', 'so eintragen'], [ORDNER, PROG, implode(' ', range(0, 13)), 'höchstens zwölf']] as [$o, $w, $z, $text]) {
    $r = $speichern($o, $w, $z); check($r->status === 422 && str_contains($r->body, 'class="error"') && str_contains($r->body, $text) && !$ds->conf($id)['da'], "abgelehnt: $o | $w | $z");
}
check(T2medDatensicherung::zeiten('20.30 Uhr, 7 und 12:00;12') === ['07:00', '12:00', '20:30'] && T2medDatensicherung::zeiten('') === [], 'Uhrzeiten, wie man sie schreibt');
foreach (['/', 'E:', '/srv/a|b', 'E:\a:b', "/srv/a\n", "/srv/\u{a0}x", '//server/x', '/\\server\x', '\\/server/x'] as $p) check(!T2medDatensicherung::pfad($p) || $p === '/', "Pfad $p");

// ---- Speichern: geht an den Agent, wartet auf die Zustimmung dort
check($speichern('"' . ORDNER . '\\"', ' "' . PROG . '" ', '18 Uhr, 6:30')->status === 303, 'gespeichert');
$soll = $holen($server, $m); check($soll['ordner'] === ORDNER && $soll['werkzeug'] === PROG && $soll['zeiten'] === ['06:30', '18:00'] && strlen($soll['kennung']) === 16 && !isset($soll['suchen']), 'an den Agent, ohne Anführungszeichen');
$r = $ganz(); check($r->header('Refresh') !== null && str_contains($seite(), 'holt die Angaben gerade'), 'Seite lädt kurz nach');
$ablage = $env->config->dataDir . '/fluechtig/datensicherung-' . $id; $k = ['kennung' => $soll['kennung']];
$holen($server, $w = ['stand' => 'wartet', 'zahl' => 12, 'neueste' => $jetzt - 3600] + $k + $m); $vor = fileinode($ablage); $holen($server, $w); clearstatcache();
check(fileinode($ablage) === $vor && $ganz()->header('Refresh') === null, 'gleiche Meldung schreibt nichts, Seite steht still');
$h = $seite(); check(str_contains($h, 'wartet auf Zustimmung') && str_contains($h, 'Nächster Schritt am T2med-Server T2MED-SERVER') && str_contains($h, 'mit „Ja“ zustimmen') && str_contains($h, '12 Datensicherungen') && !str_contains($h, 'Weiter zum Lesen'), 'wartet: ' . $h);

// ---- Es gilt: seit wann, wie viele, nächster Schritt „Jetzt lesen“
$gilt = ['stand' => 'gilt', 'ordner' => ORDNER, 'werkzeug' => PROG, 'zeiten' => ['06:30', '18:00'], 'seit' => $jetzt, 'zahl' => 12, 'neueste' => $jetzt - 3600] + $k + $m;
$holen($server, $gilt); $h = $seite();
check(str_contains($h, 'gilt seit ') && str_contains($h, 'href="/verwaltung/t2med?reiter=auswertung#lesen">Weiter zum Lesen') && !$ds->offen($id) && str_contains($ganz()->body, 'eingespielt'), 'gilt: ' . $h);
foreach ([[['zahl' => 0], 'liegt keine Datensicherung'], [['neueste' => $jetzt - 9 * 86400], 'älter als 7 Tage'], [['programm' => 'fehlt'], 'Leseprogramm fehlt'], [['programm' => 'alt'], 'zu alt für diese Sicherungen'], [['stand' => 'fehler', 'fehler' => 'ordner'], 'gibt es dort nicht'],
    [['stand' => 'fehler', 'fehler' => 'name'], 'nicht das Leseprogramm'], [['stand' => 'fehler', 'fehler' => 'netz'], 'auf einem Netzlaufwerk'], [['stand' => 'fehler', 'fehler' => 'neu'], 'kann der Agent nicht lesen'], [['stand' => 'zuordnung'], 'gilt dann für beides']] as [$x, $text]) {
    $holen($server, $x + $gilt); $h = $seite(); check(str_contains($h, $text) && !str_contains($h, 'Weiter zum Lesen') && $ds->offen($id), "Meldung: $text");
}

// ---- Datei mit Angaben: Felder bleiben leer, die Angabe der Datei steht daneben; leer ist erlaubt
$env->db->store('t2med.datensicherung.' . $id, (string)json_encode(['fund' => $sauber]));
$holen($server, ['stand' => 'gilt', 'eigen' => $eigen, 'zahl' => 3, 'neueste' => $jetzt] + $eigen + $m); $h = $seite();
check($wert($h, 'ordner') === '' && $wert($h, 'zeiten') === '' && !str_contains($h, ' required') && str_contains($h, '<code>/srv/demo/sicherung</code>') && str_contains($h, '12:00, 20:00') && !str_contains($h, 'mit dem ausgefüllt'), 'läuft mit der Datei: nichts vorbelegt');
$holen($server, ['stand' => 'fehler', 'fehler' => 'ordner', 'eigen' => $eigen] + $eigen + $m); $h = $seite();
check($wert($h, 'ordner') === ORDNER && $wert($h, 'werkzeug') === '' && $wert($h, 'zeiten') === '06:30, 18:00', 'Ordner stimmt hier nicht: Fund vorgeschlagen');
check($speichern('', '', '')->status === 303 && $speichern('', '/opt/demo/demo-lesen', '')->status === 303, 'leer erlaubt; Programmname aus der Datei');

// ---- Suchen auf Knopfdruck
check($tun(['aktion' => 'suchen'])->status === 303, 'suchen'); $marke = $holen($server, $m)['suchen'] ?? '';
check(preg_match('/^[0-9a-f]{8}$/D', $marke) === 1 && str_contains($seite(), 'disabled>Der Agent sucht') && str_contains($seite(), 'wartet der Agent, bis es fertig ist') && $ganz()->header('Refresh') !== null, 'sucht gerade');
check(isset($holen($server, $m + ['fund' => $fund])['suchen']), 'altes Ergebnis zählt nicht');
check(!isset($holen($server, $m + ['fund' => ['marke' => $marke, 'programme' => [], 'ordner' => []]])['suchen']) && str_contains($seite(), 'nichts gefunden'), 'nichts gefunden');

// ---- Protokoll ohne Pfade; ausgeschaltet bekommt der Agent nichts mehr
$log = (string)file_get_contents($env->config->dataDir . '/audit.log'); check(str_contains($log, 't2med-datensicherung') && !str_contains($log, 'Beispiel') && !str_contains($log, 'demo-lesen'), 'festgehalten ohne Pfade');
$b->post('/verwaltung/t2med/auswertung', ['aktion' => 'aus']); check($holen($server, $m) === null, 'ausgeschaltet');

// ---- Kennwörter wie im Agent
$go = (string)file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/sicherung_server.go');
preg_match('/sOrtText = map.*?\n}/s', $go, $t); preg_match_all('/^\t"([a-z]+)":/m', $t[0], $w); $php = array_keys((new ReflectionClass(T2medDatensicherung::class))->getConstant('FEHLER')); sort($php); sort($w[1]);
check($php === $w[1], 'gleiche Kennwörter wie der Agent');
echo "t2med_datensicherung.php: alles in Ordnung\n";
