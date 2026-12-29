<?php
declare(strict_types=1);
// Fenster „Offene Ziffern“ (Basis): Wer ist an diesem PC angemeldet? Fremder PC, falsche Adresse, Abmeldung, Recht, Karte, ohne Klick, Einmaldateien des Kalenders. Nur erfundene Daten.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Modules, OffeneZiffern, Request, Response, Starter, T2medZugang, Users, Web};

[$env, $con] = con_env();
$mods = array_values($env->modules->all()); $vorlage = $env->modules->all()['kasse']; unset($vorlage['connections']);
$modul = static fn(string $id, array $web, array $rechte, array $mehr = []): array => $mehr + ['module' => ['id' => $id, 'name' => ucfirst($id)] + $vorlage['module'], 'web' => ['path' => "/$id"] + $web + $vorlage['web'],
    'rights' => array_map(static fn(string $r): array => ['id' => $r, 'label' => $r], $rechte)] + $vorlage;
$mods[] = $modul('auswertung', ['agent' => true, 'agent_fenster' => true, 'patient' => true], ['ansehen', 'patienten'], ['starters' => [['aktion' => 'auswertung-offen', 'label' => 'Offene Ziffern']], 'connections' => [['id' => 't2med', 'purpose' => 'x', 'required' => false]]]);
$mods[] = $modul('kalender', [], ['termine']); $mods[] = $modul('tasks', [], ['abhaken']);
$env->modules = Modules::fromArray($mods); $env->users = new Users($env->db, $env->secrets, $env->modules);
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $GLOBALS['con'], null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$spool = $env->dir . '/spool'; mkdir($spool); mkdir("$spool/kalender"); Arbeitsplaetze::$anrufOrdner = $spool;
$agent = static fn(string $pfad, array $json, array $a): Response => $web($a['ip'])->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . (isset($a['zert']) ? ':8444' : ''), 'authorization' => 'Bearer ' . $a['token']], $a['ip'], (string)json_encode($json), $a['zert'] ?? null));
$pcs = [];
(new Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
foreach (['SPRECHZIMMER' => '192.0.2.50', 'EMPFANG' => '192.0.2.51'] as $n => $ip) {
    exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/$n.key") . ' -out ' . escapeshellarg("$env->dir/$n.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null');
    $a = json_decode($agent('/agent/anmelden', ['rechner' => $n, 'system' => 'windows'], ['ip' => $ip, 'token' => $st->key()])->body, true) + ['ip' => $ip, 'zert' => rawurlencode((string)file_get_contents("$env->dir/$n.crt"))];
    check($agent('/agent/zertifikat', [], $a)->status === 200, 'Zertifikat'); $pcs[] = $a;
}
[$zimmer, $empfang] = $pcs;
$holen = static fn(array $a): array => json_decode($agent('/agent/abholen', ['version' => '2.31.0'], $a)->body, true);
$fenster = static function (array $a) use ($agent): array { $r = $agent('/_agent-pruefen/auswertung-fenster', [], $a); check($r->status === 204, 'Prüfung: ' . $r->status); return json_decode(rawurldecode((string)$r->header('X-Praxisherz-Arbeitsplatz')), true)['fenster']; };
$niemand = static fn(array $f): bool => $f['person'] === '' && $f['darf'] === false && $f['aufgaben'] === false && $f['angebot'] === null;
$hinweise = static fn(array $p): Response => $b->post('/verwaltung/t2med/hinweise', $p + ['wortlaut' => (new \Praxisherz\Core\SicherungsWeg($env->db, 'hinweise'))->wortlaut()]);
$browser = static function (string $login, string $ip, string $pc = '') use ($env, $web): Browser {
    $c = new Browser($env, $ip); $c->web = static fn(): Web => $web($c->ip); if ($pc !== '') $c->weitere['ph_platz'] = $pc;
    $c->get('/anmelden'); $c->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $c->get('/konto'); return $c;
};
foreach (['carla' => ['ansehen', 'patienten'], 'dora' => ['ansehen'], 'emil' => ['patienten']] as $login => $rechte) { [$id] = $env->user($login); $env->users->setAccess($id, 'auswertung', false, $rechte); $env->users->setAccess($id, 'kalender', false, ['termine']); if ($login === 'carla') $env->users->setAccess($id, 'tasks', false, ['abhaken']); $ids[$login] = $id; }
$da = static fn(Browser $x, string $m = 'auswertung'): array => json_decode(rawurldecode((string)$x->get('/_auth/' . $m)->header('X-Praxisherz-Arbeitsplatz')), true);
$merker = static fn(): array => glob($env->config->dataDir . '/fluechtig/{person-,offen-}*', GLOB_BRACE) ?: [];

// ---- Ab Werk: Zugang aus, nichts wird gemerkt
$soll = $holen($zimmer)['soll'];
check($soll['fenster'] === ['pfad' => '/agent/auswertung/fenster', 'aktionen' => ['auswertung-offen']] && !isset($soll['aktionen']['auswertung-offen']) && !in_array('auswertung-offen', (array)$soll['gdt']['geraete'], true), 'Aufruf ab Werk aus');
check(T2medZugang::von([], 'auswertung')['aufruf'] === false && T2medZugang::von([], 'auswertung')['gdt'] === false && T2medZugang::von([], 'kasse')['aufruf'] === false && T2medZugang::von([], 'kasse')['gdt'] === true && T2medZugang::kennungen('auswertung-offen')['auftrag'] === 'PHAOT2MD.gdt' && in_array('auswertung-offen', T2medZugang::NUR_HIN, true), 'Gerät mit eigenem Kürzel, nur Hinweg');
$c = $browser('carla', '192.0.2.50', $zimmer['id']); $da($c);
check($merker() === [] && $niemand($f = $fenster($zimmer)) && $f['hinweise'] === '', 'Hinweise aus: niemand wird gemerkt');
foreach (['', '-ws'] as $x) check($agent('/_agent-pruefen/kasse-fenster' . $x, [], $zimmer)->status === 403, 'anderes Modul');
check($agent('/_agent-pruefen/auswertung-fenster', [], array_diff_key($zimmer, ['zert' => 1]))->status === 403 && $agent('/_agent-pruefen/auswertung-fenster', [], ['zert' => $empfang['zert']] + $zimmer)->status === 403, 'nie ohne das eigene Zertifikat');

// Zugang je Modul: GDT an ⇒ Gerät im Sollzustand; nur Hinweg, deshalb kein Rückweg auf der Seite
$status = Praxisherz\Core\Connections::$state . '/status.json'; $alt = (string)file_get_contents($status);
$h = $b->get('/verwaltung/t2med?reiter=zugang')->body; check(str_contains($h, 'Kein Patient per Klick. Zurück in die Akte geht nichts.') && str_contains($h, 'name="gdt_auswertung"') && !str_contains($h, 'name="ohne_auswertung"'), 'Seite Zugang je Modul');
file_put_contents($status, json_encode(['t2med_zugang' => ['auswertung' => ['gdt' => true, 'aufruf' => false]]] + json_decode($alt, true))); $con = new Praxisherz\Core\Connections($env->db);
$soll = $holen($zimmer)['soll']; check($soll['gdt']['geraete'] === ['PHAOT2MD.gdt' => 'auswertung-offen'] && $soll['aktionen']['auswertung-offen'] === '/starter/auswertung', 'GDT eingeschaltet: ' . json_encode($soll['gdt']));
$g = json_decode($b->get('/verwaltung/t2med/gdt/auswertung-offen.json')->body, true)['geraet']['konfiguration'] ?? []; check($g['name'] === 'Praxisherz Offene Ziffern' && $g['gdtKonfiguration']['gdtKuerzel'] === 'PHAO' && $g['gdtKonfiguration']['abweichendeExportdatei'] === 'PHAOT2MD.gdt', 'Gerätedatei');
file_put_contents($status, $alt); $con = new Praxisherz\Core\Connections($env->db);

// ---- Eingeschaltet: Person am PC
check($hinweise(['aktion' => 'fenster', 't2med' => '1'])->status === 422, 'ohne Hinweise kein Fenster ohne Klick');
$hinweise(['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']]);
check($niemand($fenster($zimmer)), 'noch niemand gesehen'); $da($c); $f = $fenster($zimmer);
check(preg_match('/^[0-9a-f]{16}$/D', $f['person']) === 1 && $f['darf'] && $f['aufgaben'] && $f['hinweise'] === $empfang['id'] && $niemand($fenster($empfang)), 'nur am eigenen PC');
check(count($m = $merker()) === 1 && !preg_match('/carla/', (string)file_get_contents($m[0])) && !str_contains((string)file_get_contents($m[0]), (string)$c->cookie), 'gemerkt ist nur der Prüfwert der Sitzung');
$stand = filemtime($m[0]); $vor = file_get_contents($m[0]); $da($c); check(file_get_contents($m[0]) === $vor, 'höchstens alle 30 Sekunden neu');

// ---- Andere Station gibt sich als dieser PC aus: Cookie genügt nicht
$c->post('/abmelden'); check($niemand($fenster($zimmer)), 'abgemeldet: sofort niemand mehr');
$fremd = $browser('carla', '192.0.2.99', $zimmer['id']); $da($fremd); check($niemand($fenster($zimmer)), 'Cookie von anderer Adresse zählt nicht');
$amEmpfang = $browser('carla', '192.0.2.51', $zimmer['id']); $da($amEmpfang); check($niemand($fenster($zimmer)) && $niemand($fenster($empfang)), 'Empfang wählt den PC im Sprechzimmer: gilt an keinem von beiden');

// ---- Recht, mehrere Personen, gesperrtes Konto, alte Anfrage
$d = $browser('dora', '192.0.2.50', $zimmer['id']); $da($d); $f = $fenster($zimmer); check($f['person'] !== '' && !$f['darf'] && !$f['aufgaben'], 'ohne das Recht');
$e = $browser('emil', '192.0.2.50', $zimmer['id']); $da($e); check(!$fenster($zimmer)['darf'], 'zwei angemeldet: Es zählt, was beide dürfen');
$d->post('/abmelden'); $f = $fenster($zimmer); check($f['darf'] && !$f['aufgaben'], 'nur noch Emil');
$env->db->query('UPDATE users SET active=0 WHERE id=?', [$ids['emil']]); check($niemand($fenster($zimmer)), 'Konto gesperrt'); $env->db->query('UPDATE users SET active=1 WHERE id=?', [$ids['emil']]);
$oz = new OffeneZiffern($env->db); check($oz->personen($zimmer['id'], null) === [$ids['emil']] && $oz->personen($zimmer['id'], null, time() + OffeneZiffern::DA + 40) === [], 'Seite länger zu: niemand');
check($oz->personen('../../etc/passwd', null) === [] && $oz->personen($empfang['id'], null) === [], 'nur gültige Kennungen');
// Mitarbeiterkarte auf dem Leser: Nur diese Person zählt
check($oz->personen($zimmer['id'], ['user_id' => $ids['emil'], 'karte' => 'k1']) === [$ids['emil']] && $oz->personen($zimmer['id'], ['user_id' => $ids['carla'], 'karte' => 'k2']) === [], 'Karte einer anderen Person');

// ---- Ohne Klick
check(!isset($holen($zimmer)['offen']) && !isset($da($e, 'kalender')['offene_ziffern']) && str_contains($b->get('/verwaltung/t2med?reiter=auswertung')->body, 'name="kalender" value="1"'), 'ab Werk aus');
$karte = static function (Browser $x, array $mehr, string $nummer = '61204') use ($web): array {
    $marke = (string)$x->get('/_auth/auswertung')->header('X-Praxisherz-Csrf');
    $r = $web($x->ip)->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => (string)$x->cookie] + $x->weitere, ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org', 'content-type' => 'application/json'], $x->ip,
        (string)json_encode(['modul' => 'auswertung', 'csrf' => $marke, 'patient' => ['nummer' => $nummer, 'vorname' => 'Hanna', 'nachname' => 'Muster', 'geburtsdatum' => '1951-02-14']] + $mehr)));
    check($r->status === 200, 'Karte: ' . $r->status . ' ' . $r->body); return json_decode($r->body, true);
};
$karte($e, ['frisch' => true]); check(!isset($holen($zimmer)['offen']), 'ausgeschaltet: kein Angebot');
check($hinweise(['aktion' => 'fenster', 't2med' => '1'])->status === 303, 'eingeschaltet'); $karte($e, []); check(!isset($holen($zimmer)['offen']), 'nur frisch aus T2med geöffnet');
$karte($e, ['frisch' => true]); $kennung = $holen($zimmer)['offen'] ?? '';
check(preg_match('/^[0-9a-f]{16}$/D', $kennung) === 1 && !isset($holen($empfang)['offen']) && $fenster($zimmer)['angebot'] === ['kennung' => $kennung, 'nummer' => '61204'] && $fenster($empfang)['angebot'] === null, 'Angebot nur für diesen PC, der Agent bekommt nur die Kennung');
check(!str_contains((string)json_encode($holen($zimmer)), '61204'), 'nie die Nummer an den Agent'); $karte($e, ['frisch' => true]); check($holen($zimmer)['offen'] === $kennung, 'derselbe Patient: kein zweites Fenster');
$karte($e, ['frisch' => true], '61377'); check($holen($zimmer)['offen'] !== $kennung, 'anderer Patient: neue Kennung');
$x = $browser('dora', '192.0.2.51', $empfang['id']); $karte($x, ['frisch' => true]); check(!isset($holen($empfang)['offen']), 'ohne Recht kein Angebot');
check($oz->angebot($zimmer['id'], time() + OffeneZiffern::FRIST + 1) === null && !isset($holen($zimmer)['offen']), 'verfällt und ist dann weg');
// Kalender „Ist da“
$ablegen = static function (string $platz, string $nummer = '61204', int $zeit = 0, string $name = '') use ($spool): string { $f = "$spool/kalender/offen-" . ($name ?: bin2hex(random_bytes(8))) . '.json'; file_put_contents($f, json_encode(['format' => 1, 'art' => 'offen', 'platz' => $platz, 'nummer' => $nummer, 'zeit' => $zeit ?: time()])); return $f; };
$f = $ablegen($empfang['id']); check(!isset($holen($empfang)['offen']), 'Kalender nicht gewählt'); $hinweise(['aktion' => 'fenster', 't2med' => '1']); check(!is_file($f), 'beim Speichern aufgeräumt');
$hinweise(['aktion' => 'fenster', 'kalender' => '1']); check(($da($e, 'kalender')['offene_ziffern'] ?? false) === true && !isset($da($e)['offene_ziffern']), 'nur der Kalender erfährt es');
$g = $browser('emil', '192.0.2.99', $zimmer['id']); check(!isset($da($g, 'kalender')['offene_ziffern']), 'nicht von anderer Adresse');
$f = $ablegen($empfang['id']); check(!isset($holen($zimmer)['offen']) && is_file($f) && isset($holen($empfang)['offen']) && !is_file($f), 'gehört dem PC, an dem geklickt wurde, und gilt einmal');
$alt = $ablegen($zimmer['id'], '61204', time() - 600); $kaputt = $ablegen($zimmer['id'], 'x'); symlink('/etc/passwd', "$spool/kalender/offen-0123456789abcdef.json"); $holen($empfang);
check(!is_file($alt) && !is_file($kaputt) && is_link("$spool/kalender/offen-0123456789abcdef.json") && !isset($holen($zimmer)['offen']), 'alt, kaputt, Verweis');
$karte($e, ['frisch' => true]); check(!isset($holen($zimmer)['offen']), 'T2med abgewählt');

// ---- Ausschalten und Protokoll
$hinweise(['aktion' => 'aus']); check($merker() === [] && $niemand($fenster($zimmer)) && $fenster($zimmer)['hinweise'] === '', 'aus: nichts bleibt');
$protokoll = (string)file_get_contents($env->config->dataDir . '/audit.log'); check(!preg_match('/61204|61377|Muster/', $protokoll) && str_contains($protokoll, 't2med-hinweise fenster'), 'Protokoll ohne Patienten');
Arbeitsplaetze::$anrufOrdner = null;
echo "offene_ziffern.php: alles in Ordnung\n";
