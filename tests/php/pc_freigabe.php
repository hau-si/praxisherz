<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Neue PCs (Praxisherz-Agent) erst nach Freigabe durch einen Admin: anmelden, warten, freigeben, ablehnen, Zeitfenster, Starter-Schlüssel ohne freigegebenen PC.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Database, Modules, Overview, Request, Response, Starter, Web};

function pf_env(): array {
    $env = new Env();
    $mods = $env->modules->all(); $mods['kasse']['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
    $env->modules = Modules::fromArray(array_values($mods));
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout /dev/null -out ' . escapeshellarg($env->dir . '/server.crt') . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null');
    $st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
    [$b] = admin_browser($env);
    $b->web = pf_web($env, $st, $b);
    return [$env, $st, $b, new Arbeitsplaetze($env->db)];
}
function pf_web(Env $env, Starter $st, Browser $b): callable {
    return static fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
}
function pf_req(Browser $b, string $pfad, array $json, string $schluessel, string $ip = '192.0.2.50', array $kopf = []): Response {
    return ($b->web)()->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $schluessel] + $kopf, $ip, (string)json_encode($json)));
}
function pf_neu(Browser $b, Starter $st, string $rechner, string $ip = '192.0.2.50'): array {
    $r = pf_req($b, '/agent/anmelden', ['rechner' => $rechner, 'system' => 'windows'], $st->key(), $ip);
    check($r->status === 200, 'anmelden: ' . $r->body);
    return json_decode($r->body, true);
}
/** Alter Agent dieses Eintrags läuft nicht mehr. */
function pf_still(Env $env, string $id): void {
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() - 3600, $id]);
    $env->db->fluechtig->verwerfen('platz-');
}

function test_warten_und_freigeben(): void {
    [$env, $st, $b, $ap] = pf_env();
    $a = pf_neu($b, $st, 'EMPFANG-PC');
    check($a['wartet'] === true && preg_match('/^[0-9a-f]{64}$/D', $a['token']) === 1, 'neuer PC wartet');
    // Kein Endpunkt gibt etwas heraus; der Text sagt, was fehlt. Warten ist kein Fehlversuch (sonst sperrte sich ein wartender PC selbst).
    for ($i = 0; $i < 25; $i++) foreach (['abholen', 'zertifikat', 'karte', 'ergebnis', 'verzeichnis', 'programm/praxisherz-starter-windows-amd64.exe'] as $p) {
        $r = pf_req($b, '/agent/' . $p, ['version' => '2.31.0'], $a['token']);
        $j = json_decode($r->body, true);
        check($r->status === 403 && $j['wartet'] === true && str_contains($j['error'], 'wartet auf die Freigabe') && count($j) === 2, $p . ': ' . $r->status . $r->body);
    }
    check($ap->liste() === [] && $ap->vonAdresse('192.0.2.50') === [] && $ap->fuerBrowser('192.0.2.50', $a['id']) === null && !str_contains((string)json_encode($env->db->query('SELECT * FROM arbeitsplaetze_wartend')->fetchAll()), $a['token']), 'zählt nirgends als Arbeitsplatz');
    foreach (['/starter-arbeitsplatz', '/starter-notruf'] as $p) check(pf_req($b, $p, ['arbeitsplatz' => $a['id'], 'aktion' => 'lage'], $st->key())->status >= 400, $p);
    // Admin: Startseite, Arbeitsplätze ganz oben, Überblick
    $start = $b->get('/')->body; $seite = $b->get('/hilfe/arbeitsplatz')->body;
    foreach ([$start, $seite] as $s) check(str_contains($s, 'Ein neuer PC wartet auf Freigabe') && str_contains($s, 'EMPFANG-PC') && str_contains($s, '192.0.2.50') && str_contains($s, 'value="platz-freigeben"') && str_contains($s, 'data-loeschen="PC ablehnen?"'), 'Karte');
    check(strpos($seite, 'id="wartend"') < strpos($seite, 'id="plaetze"') && strpos($seite, 'id="wartend"') < strpos($seite, 'class="offen-kasten"') && !str_contains($seite, '<strong>Neue PCs freigeben'), 'ganz oben, nicht doppelt');
    $punkt = static fn(): array => array_values(array_filter((new Overview($env->db, $env->users, $env->modules))->core(), static fn($i) => $i['title'] === 'Neue PCs freigeben'));
    check(count($punkt()) === 1 && $punkt()[0]['state'] === 'error' && $punkt()[0]['link'] === '/hilfe/arbeitsplatz#wartend', 'Punkt im Überblick');
    // Andere Personen sehen nichts davon und können nichts freigeben; ohne Formular-Marke geht es auch als Admin nicht
    $env->user('carla');
    $c = new Browser($env, '192.0.2.31'); $c->web = pf_web($env, $st, $c);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(!str_contains($c->get('/')->body, 'EMPFANG-PC'), 'Startseite nur für Admins');
    foreach (['platz-freigeben', 'platz-ablehnen', 'annahme-an'] as $x) $c->post('/verwaltung/arbeitsplaetze', ['aktion' => $x, 'id' => $a['id']]);
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-freigeben', 'id' => $a['id'], 'csrf' => 'falsch']);
    check(count($ap->wartend()) === 1 && $ap->liste() === [] && $ap->annahmeBis() === 0, 'nur Admin mit gültiger Marke');
    // Freigeben: der Zugang gilt sofort, der Agent läuft ohne neue Anmeldung weiter; doppelt geklickt bleibt es dabei
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-freigeben', 'id' => $a['id'], 'zurueck' => 'start']);
    check($b->last->header('Location') === '/' && str_contains($b->get('/')->body, '„EMPFANG-PC“ ist freigegeben'), 'zurück zur Startseite');
    $r = json_decode(pf_req($b, '/agent/abholen', ['version' => '2.31.0'], $a['token'])->body, true);
    check(isset($r['soll']['launcher_key']) && $r['id'] === $a['id'] && $ap->wartend() === [] && $punkt() === [], 'läuft nach der Freigabe weiter');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-freigeben', 'id' => $a['id']]);
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, 'ist schon freigegeben') && count($ap->liste()) === 1, 'zweiter Klick');
    $p = implode("\n", $env->audit->recent());
    check(str_contains($p, 'arbeitsplatz-wartet') && substr_count($p, 'arbeitsplatz-freigegeben') === 1, 'im Protokoll');
}

function test_ablehnen_und_neu(): void {
    [$env, $st, $b, $ap] = pf_env();
    $a = pf_neu($b, $st, 'LABOR');
    $a2 = pf_neu($b, $st, 'LABOR');       // dasselbe Paket noch einmal: nur der jüngste Zugang zählt, der alte Knopf trifft nichts
    check(count($ap->wartend()) === 1 && $a2['id'] !== $a['id'] && $ap->freigeben($a['id']) === null && pf_req($b, '/agent/abholen', [], $a['token'])->status === 401, 'ersetzt');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-ablehnen', 'id' => $a2['id']]);
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, 'ist abgelehnt') && $ap->wartend() === [] && pf_req($b, '/agent/abholen', [], $a2['token'])->status === 401, 'abgelehnt');
    check($ap->freigeben($a2['id']) === null, 'nach dem Ablehnen nicht mehr freizugeben');
}

function test_neuinstallation(): void {
    [$env, $st, $b, $ap] = pf_env();
    $ap->annahme(true);
    $a = pf_neu($b, $st, 'EMPFANG');
    check($a['wartet'] === false, 'im Zeitfenster ohne Rückfrage');
    $ap->umbenennen($a['id'], 'Empfang links');
    $env->db->query('INSERT INTO arbeitsplatz_zertifikate(platz,sha256,seit) VALUES(?,?,?)', [$a['id'], str_repeat('a', 64), time()]);
    // Einen vorhandenen Eintrag übernimmt auch im Zeitfenster niemand allein mit dem Schlüssel
    $n = pf_neu($b, $st, 'EMPFANG');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() + 5, $a['id']]);
    check($n['wartet'] === true && $ap->wartend()[0]['ersetzt'] === '', 'der alte Agent läuft noch: zwei PCs');
    pf_still($env, $a['id']);
    check($ap->wartend()[0]['ersetzt'] === 'Empfang links' && str_contains($b->get('/hilfe/arbeitsplatz')->body, 'führt „Empfang links“ weiter'), 'sagt, was passiert');
    check($ap->freigeben($n['id']) === 'Empfang links' && count($ap->liste()) === 1 && $ap->zertifikat($a['id']) === null, 'Name und Zuordnungen bleiben, neues Zertifikat möglich');
    check(json_decode(pf_req($b, '/agent/abholen', [], $n['token'])->body, true)['id'] === $a['id'] && pf_req($b, '/agent/abholen', [], $a['token'])->status === 401, 'neuer Zugang, alte Kennung');
    // Arbeitet der alte Agent weiter, sind es zwei PCs mit demselben Namen
    $z = pf_neu($b, $st, 'EMPFANG');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() + 5, $a['id']]);
    $ap->freigeben($z['id']);
    check(count($ap->liste()) === 2 && pf_req($b, '/agent/abholen', [], $n['token'])->status === 200, 'zweiter PC daneben');
}

function test_zeitfenster(): void {
    [$env, $st, $b, $ap] = pf_env();
    check(str_contains($b->get('/hilfe/arbeitsplatz?einrichten=1')->body, 'Neue PCs 60 Minuten lang ohne Rückfrage annehmen'), 'Knopf beim Paket');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'annahme-an']);
    $s = $b->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($s, 'Neue PCs werden ohne Rückfrage angenommen') && str_contains($s, 'Noch 60 Minuten') && str_contains($s, 'Jetzt beenden'), 'sichtbar mit Restzeit');
    check(pf_neu($b, $st, 'PC-A')['wartet'] === false, 'ohne Rückfrage');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'annahme-aus']);
    check($ap->annahmeBis() === 0 && pf_neu($b, $st, 'PC-B', '192.0.2.51')['wartet'] === true, 'vorzeitig beendet');
    $ap->annahme(true); $bis = $ap->annahmeBis();
    check($ap->annahmeBis($bis - 1) === $bis && $ap->annahmeBis($bis) === 0 && $ap->annahmeBis($bis - Arbeitsplaetze::ANNAHME - 60) === 0, 'abgelaufen; eine zurückgestellte Uhr verlängert nicht');
}

function test_grenzen(): void {
    [$env, $st, $b, $ap] = pf_env();
    for ($i = 0; $i < Arbeitsplaetze::WARTEND_JE_ADRESSE; $i++) pf_neu($b, $st, 'A' . $i);
    $r = pf_req($b, '/agent/anmelden', ['rechner' => 'ZUVIEL'], $st->key());
    check($r->status === 409 && str_contains($r->body, 'zu viele neue PCs'), 'je Adresse begrenzt');
    for ($i = 0; count($ap->wartend()) < Arbeitsplaetze::WARTEND_MAX; $i++) $ap->anmelden('B' . $i, 'windows', '198.51.100.' . $i);
    check(pf_req($b, '/agent/anmelden', ['rechner' => 'ZUVIEL'], $st->key(), '192.0.2.77')->status === 409, 'insgesamt begrenzt');
    $env->db->query('UPDATE arbeitsplaetze_wartend SET zuletzt=?', [time() - Arbeitsplaetze::WARTEND_TAGE * 86400 - 5]);
    $env->db->fluechtig->verwerfen('platz-');
    check(pf_neu($b, $st, 'WIEDER', '192.0.2.77')['wartet'] === true && count($ap->wartend()) === 1, 'Verfallene machen Platz');
    // Dauerndes Neuanmelden wird gebremst
    $codes = [];
    for ($i = 0; $i < 25; $i++) $codes[] = pf_req($b, '/agent/anmelden', ['rechner' => 'SCHLEIFE'], $st->key(), '192.0.2.88')->status;
    check($codes[0] === 200 && end($codes) === 429, 'gebremst: ' . implode(',', $codes));
}

function test_starter_schluessel(): void {
    [$env, $st, $b, $ap] = pf_env();
    $k = $st->key();
    $ruf = static fn(string $ip, array $kopf = []): int => ($b->web)()->handle(new Request('GET', '/_starter-pruefen/beispiel', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $k] + $kopf, $ip, ''))->status;
    check($ruf('192.0.2.50') === 403, 'Schlüssel allein genügt nicht');
    $a = pf_neu($b, $st, 'EMPFANG');
    check($ruf('192.0.2.50') === 403 && $ruf('192.0.2.50', ['x-praxisherz-platz' => $a['id']]) === 403, 'wartender PC');
    $ap->freigeben($a['id']);
    check($ruf('192.0.2.50') === 204 && $ruf('::ffff:192.0.2.50') === 204, 'freigegeben');
    // Agent und Aufruf mit verschiedenen Adressen: mit Kennung immer, ohne nur, solange ältere Agents da sind
    pf_req($b, '/agent/abholen', ['version' => Arbeitsplaetze::STARTER_AGENT], $a['token']);
    check($ruf('2001:db8::5') === 403 && $ruf('2001:db8::5', ['x-praxisherz-platz' => $a['id']]) === 204, 'Kennung genügt');
    check($ruf('192.0.2.50', ['x-praxisherz-platz' => str_repeat('0', 16)]) === 204, 'veraltete Kennung sperrt einen freigegebenen PC nicht aus');
    pf_req($b, '/agent/abholen', ['version' => '2.31.0'], $a['token']);
    check($ruf('2001:db8::5') === 204 && $ruf('2001:db8::5', ['x-praxisherz-platz' => str_repeat('0', 16)]) === 403, 'Übergang mit älterem Agent, aber nicht mit fremder Kennung');
    check(!$ap->starterDarf('2001:db8::5', '', static fn(string $id): bool => $id === $a['id']) && $ap->starterDarf('192.0.2.50', '', static fn(string $id): bool => $id === $a['id']), 'ein Rechner ohne Selbstaktualisierung hält die Ausnahme nicht offen');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=?', [time() - 31 * 86400]);
    check($ruf('2001:db8::5') === 403, 'ein lange stiller PC auch nicht');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=?', [time()]);
    pf_neu($b, $st, 'FREMD', '192.0.2.66');
    check($ruf('192.0.2.66') === 403, 'wartender PC auch im Übergang nicht');
    for ($i = 0; $i < 15; $i++) $ruf('192.0.2.66');
    $ap->freigeben($ap->wartend()[0]['id']);
    check($ruf('192.0.2.66') === 204, 'Warten zählt nicht als Fehlversuch');
}

/** Vorhandene PCs gelten nach dem Update als freigegeben. */
function test_umstellung(): void {
    $env = new Env();
    $env->db->query('INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,ip,erstellt) VALUES(?,?,?,?,?,?,?)', [str_repeat('a', 16), 'Empfang', 'PC1', 'windows', hash('sha256', str_repeat('b', 64)), '192.0.2.50', time()]);
    $env->db->pdo->exec('DROP TABLE arbeitsplaetze_wartend; PRAGMA user_version=11');
    $db = new Database($env->db->directory); $db->migrate();
    $ap = new Arbeitsplaetze($db);
    check((int)$db->one('PRAGMA user_version')['user_version'] === Database::VERSION && $ap->wartend() === [] && $ap->pruefen('Bearer ' . str_repeat('b', 64)) !== null && $ap->starterDarf('192.0.2.50', ''), 'läuft unverändert weiter');
}

run_tests();
