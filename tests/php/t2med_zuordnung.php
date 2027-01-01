<?php
declare(strict_types=1);
// Zuordnungsdatei vom Lizenzserver: Karte unter „Zahlen aus T2med“, Auftrag an den root-Dienst, Weitergabe nur an den gewählten T2med-Server mit Zertifikat. Nur erfundene Daten.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Lizenz, Modules, Request, Response, SicherungsWeg, Starter, T2medZuordnung, Users, Web, ZuordnungDatei};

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
    check($code === 0, 'Zertifikat'); $a['zert'] = rawurlencode((string)file_get_contents("$env->dir/$n.crt"));
    check($agent('/agent/zertifikat', [], $a['token'], $a['zert'])->status === 200, 'eingetragen'); $pcs[] = $a;
}
[$server, $empfang] = $pcs;
$holen = static fn(array $a, ?array $z = ['nummer' => 0, 'pruef' => '', 'bereit' => 0]): array => json_decode($agent('/agent/abholen', ['version' => '2.31.0'] + ($z === null ? [] : ['zuordnung' => $z]), $a['token'], $a['zert'])->body, true);
$seite = static function () use ($b): string { $h = $b->get('/verwaltung/t2med?reiter=auswertung')->body; return preg_match('#<h2[^>]*>(?:(?!</h2>).)*Zuordnung.*?(?=<h2)#s', $h, $m) ? $m[0] : ''; };
$auftrag = static function () use ($env): ?array { $f = $env->config->dataDir . '/anfragen/lizenz.json'; $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; @unlink($f); return $j; };
$tun = static fn(string $aktion): Response => $b->post('/verwaltung/t2med/zuordnung', ['aktion' => $aktion]);
$lizenz = static fn(array $s) => file_put_contents(Lizenz::$state . '/status.json', json_encode($s + ['eingerichtet' => true, 'status' => 'gueltig', 'ablauf' => time() + 86400, 'schluessel' => 'PH-…-ABCDE']));
$stand = static fn(array $s) => file_put_contents(Lizenz::$state . '/zuordnung-stand.json', json_encode($s));
$f = static fn(int $nr, string $tag, string $notiz = ''): array => ['nummer' => $nr, 'fassung' => $tag, 'pruef' => hash('sha256', "Datei $nr"), 'notiz' => $notiz, 'zeit' => 1798272000];

// ---- Vor dem Einschalten gibt es die Karte nicht
check($seite() === '', 'erst nach dem Einschalten');
check($b->post('/verwaltung/t2med/auswertung', ['aktion' => 'an', 'gelesen' => '1', 'pc' => $server['id']])->status === 303, 'eingeschaltet');
$h = $seite();
check(str_contains($h, 'Zuordnung laden') && str_contains($h, 'action="/verwaltung/t2med/zuordnung"') && !str_contains($h, 'Nach neuer Fassung'), 'Knopf „Zuordnung laden“: ' . $h);
check(str_contains($h, 'Datei von Hand einspielen') && str_contains($h, '--sicherung-einrichten') && !str_contains($h, '<details class="how" open'), 'von Hand nur als zugeklappter Ersatz');

// ---- Auftrag: ohne Lizenz mit klarer Meldung, sonst eine Datei für den root-Dienst
$r = $tun('laden'); check($r->status === 422 && str_contains($r->body, 'braucht es eine Freischaltung') && $auftrag() === null, 'ohne Lizenzschlüssel');
$lizenz([]); touch(Lizenz::$unit);
check($tun('laden')->status === 303 && str_contains($h = $seite(), 'Wird geladen') && $b->get('/verwaltung/t2med?reiter=auswertung')->header('Refresh') !== null, 'wartet, Seite lädt neu');
check($auftrag() === ['action' => 'zuordnung', 'art' => 'laden', 'aelter' => false], 'Auftrag laden');
$tun('stand'); check($auftrag() === ['action' => 'zuordnung', 'art' => 'stand', 'aelter' => false], 'Auftrag nachsehen');
$tun('aelter'); check($auftrag() === ['action' => 'zuordnung', 'art' => 'laden', 'aelter' => true], 'ältere nur ausdrücklich');
check($tun('x')->status === 422 && $auftrag() === null, 'unbekannte Aktion');
[$id] = $env->user('carla'); $c = new Browser($env, '192.0.2.11'); $c->web = static fn(): Web => $web($c->ip); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($c->post('/verwaltung/t2med/zuordnung', ['aktion' => 'laden'])->status === 403 && $auftrag() === null, 'nur Admin');

// ---- Jeder Grund hat klare Worte
foreach (['lizenz' => 'eine aktive', 'server-alt' => 'bietet die Zuordnung noch nicht an', 'keine' => 'liegt gerade keine Zuordnung bereit', 'netz' => 'nicht erreichbar', 'zuviele' => 'zu oft', 'unterschrift' => 'Unterschrift des Herstellers passt nicht', 'antwort' => 'passt nicht', 'wasneues' => 'passt nicht'] as $g => $text) {
    $stand(['fehler' => $g]); check(str_contains($seite(), $text), "Meldung $g");
}
preg_match_all("/Nein\\('([a-z-]+)'\\)|: '([a-z-]+)'[,}]/", (string)file_get_contents(dirname(__DIR__, 2) . '/core/lib/praxisherz/zuordnung.py'), $m);
foreach (array_unique(array_filter([...$m[1], ...$m[2]])) as $g) check(array_key_exists($g, (new ReflectionClass(T2medZuordnung::class))->getConstant('GRUND')), "Wörter zum Grund $g");

// ---- Ohne geladene Datei bekommt niemand etwas; mit nur der gewählte Rechner
$stand([]); check(!isset($holen($server)['zuordnung']) && $agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 404, 'nichts geladen');
$paket = ['daten' => base64_encode('{"erfunden":1}'), 'signatur' => base64_encode(str_repeat('s', 64))];
file_put_contents(Lizenz::$state . '/zuordnung.json', json_encode($paket));
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(3, '2026-12-26', 'für <b>Demo</b>'), 'hoechste' => 3, 'fehler' => '']);
check($holen($server)['zuordnung'] === ['pfad' => '/agent/zuordnung', 'nummer' => 3, 'pruef' => hash('sha256', 'Datei 3')] && !isset($holen($empfang)['zuordnung']), 'Feld nur für den T2med-Server');
$x = $agent('/agent/zuordnung', [], $server['token'], $server['zert']);
check($x->status === 200 && json_decode($x->body, true) === $paket && $agent('/agent/zuordnung', [], $empfang['token'], $empfang['zert'])->status === 403, 'Paket unverändert, nur für ihn');
check($agent('/agent/zuordnung', [], $server['token'])->status === 401, 'nie ohne sein Zertifikat');
$env->db->query('DELETE FROM arbeitsplatz_zertifikate WHERE platz=?', [$server['id']]); check($agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 403, 'nie ohne eingetragenes Zertifikat');
$agent('/agent/zertifikat', [], $server['token'], $server['zert']);

// ---- Die Seite nennt den nächsten Schritt
$h = $seite(); check(str_contains($h, 'Fassung 26.12.2026') && str_contains($h, 'für &lt;b&gt;Demo') && str_contains($h, 'holt die Zuordnung gerade'), 'Agent holt');
$holen($server, ['nummer' => 0, 'pruef' => '', 'bereit' => 3]); $h = $seite();
check(str_contains($h, 'Nächster Schritt am T2med-Server') && str_contains($h, 'Zuordnung bereit – hier klicken') && str_contains($h, 'mit „Ja“ zustimmen') && !str_contains($h, 'eingespielt</span>'), 'am T2med-Server zustimmen');
$ablage = (string)$env->config->dataDir . '/fluechtig/zuordnung-' . $server['id']; $vor = fileinode($ablage); $holen($server, ['nummer' => 0, 'pruef' => '', 'bereit' => 3]); clearstatcache();
check(fileinode($ablage) === $vor, 'gleiche Meldung schreibt nichts');
$holen($server, ['nummer' => 3, 'pruef' => hash('sha256', 'Datei 3'), 'bereit' => 0]); check(str_contains($h = $seite(), 'eingespielt</span> auf T2MED-SERVER') && str_contains($h, 'Nach neuer Fassung sehen'), 'eingespielt');
$holen($server, ['nummer' => 0, 'pruef' => '', 'bereit' => 0, 'fehler' => 'unterschrift']); check(str_contains($seite(), 'nimmt die Zuordnung nicht an'), 'vom Agent abgelehnt');
check(!isset($holen($server, null)['zuordnung'], $holen($server, null)['datensicherung']) && str_contains($h = $seite(), 'zu alt dafür') && str_contains($h, 'Praxisherz-Setup.exe'), 'älterer Agent: verständlicher Hinweis, kein Feld');

// ---- Neue, ältere, zurückgezogene Fassung; von Hand eingespielt
$holen($server, ['nummer' => 3, 'pruef' => hash('sha256', 'Datei 3'), 'bereit' => 0]);
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(4, '2027-01-15', 'neu'), 'hoechste' => 3]);
check(str_contains($h = $seite(), 'Neue Fassung verfügbar') && str_contains($h, '15.01.2027') && str_contains($h, 'Neue Fassung laden') && !str_contains($h, 'Ältere Fassung'), 'neue Fassung');
check($holen($server)['zuordnung']['nummer'] === 3, 'bis zum Laden bekommt der Agent die bisherige');
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(2, '2026-11-01'), 'hoechste' => 3, 'fehler' => 'aelter']);
check(str_contains($h = $seite(), 'wieder eine ältere Fassung') && str_contains($h, 'data-frage="Ältere Fassung laden?"') && !str_contains($h, 'class="error"'), 'ältere nur mit Rückfrage');
$stand(['geladen' => null, 'da' => null, 'zurueckgezogen' => true, 'hoechste' => 3, 'fehler' => 'keine']);
check(str_contains($h = $seite(), 'zurückgezogen') && str_contains($h, 'läuft weiter') && !str_contains($h, 'class="error"') && !isset($holen($server)['zuordnung']) && $agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 404, 'zurückgezogen: Agent bekommt sie nicht mehr');
$holen($server, ['nummer' => 3, 'pruef' => hash('sha256', 'Datei 3'), 'bereit' => 0]); check(str_contains($h = $seite(), 'eingespielt</span> auf T2MED-SERVER (Nr. 3)') && !str_contains($h, 'von Hand. Wenn'), 'zurückgezogen, aber geladen eingespielt');
// Zurückgezogen, danach gilt eine frühere: „Zuordnung laden“ lehnte der Dienst immer ab, ohne den eigenen Knopf ginge es nie weiter
$stand(['geladen' => null, 'da' => $f(2, '2026-11-01'), 'zurueckgezogen' => true, 'hoechste' => 3, 'fehler' => 'aelter']);
check(str_contains($h = $seite(), 'Ältere Fassung laden</button>') && !str_contains($h, 'value="laden"') && !str_contains($h, 'hat die Zuordnung zurückgezogen') && !str_contains($h, 'class="error"'), 'ältere nach dem Zurückziehen: ' . $h);
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(3, '2026-12-26'), 'hoechste' => 3, 'geprueft' => 1798272000]); check(str_contains($seite(), 'Sie ist aktuell, nachgesehen am'), 'nachgesehen, nichts Neues');
$stand([]); $holen($server, ['nummer' => 0, 'pruef' => hash('sha256', 'von Hand'), 'bereit' => 0]); check(str_contains($seite(), 'von Hand'), 'von Hand eingespielt');
check((new SicherungsWeg($env->db))->conf()['an'] && str_contains((string)file_get_contents($env->config->dataDir . '/audit.log'), 't2med-zuordnung laden'), 'festgehalten, wer geladen hat');
// ---- Selbst hochgeladen, ohne Lizenzserver
check(file_get_contents(dirname(__DIR__, 2) . '/core/t2med/zuordnung.schema.json') === file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/testdaten/zuordnung.schema.json'), 'Schema wie im Agent');
preg_match('/sHandFormat\s*=\s*"([^"]+)"/', (string)file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/sicherung_hand.go'), $m); check($m[1] === ZuordnungDatei::FORMAT, 'Format wie im Agent');
$demo = (string)file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/testdaten/zuordnung-demo.json');
$d = json_decode($demo); unset($d->sicherung->ordner, $d->sicherung->werkzeug, $d->sicherung->zeiten); $klein = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $hash = hash('sha256', $klein); $kurz = implode('&nbsp;', str_split(substr($hash, 0, 16), 4));
$hoch = static fn(string $roh, ?Browser $wer = null): Response => ($wer ?? $b)->post('/verwaltung/t2med/zuordnung', ['aktion' => 'hochladen', 'daten' => base64_encode($roh)]);
$agentHand = ['nummer' => 0, 'pruef' => '', 'bereit' => 0, 'hand' => true];
$stand([]); $holen($server, $agentHand); $h = $seite();
check(str_contains($h, 'data-zu-ablage') && str_contains($h, 'data-zu-datei') && str_contains($h, 'name="csrf"') && str_contains($h, 'value="hochladen"') && str_contains($h, 'Oder die Datei selbst hochladen') && !str_contains($h, 'value="entfernen"'), 'Fläche zum Hochladen');
foreach (['' => 'leer', '{' => 'keine Zuordnungsdatei', '{"art":"x"}' => 'nicht aus T2med', '{"art":"praxisherz-auswertung-summen","format":1}' => 'Auswertung → Übersicht → Einlesen', '{"art":"praxisherz-auswertung-summen"' . str_repeat(' ', 300000) . '}' => 'Auswertung → Übersicht → Einlesen',
    str_repeat(' ', 262145) => 'zu groß', '{"art":"praxisherz-sicherung-zuordnung","format":2}' => 'zuerst Praxisherz aktualisieren', '{"art":"praxisherz-sicherung-zuordnung","format":1}' => 'unvollständig', str_replace('"mal"', '"geheimwort"', $klein) => 'unvollständig',
    str_replace('2026-12-26', '2099-01-01', $klein) => 'Datum'] as $roh => $text) {
    $r = $hoch((string)$roh); $j = json_decode($r->body, true); check($r->status === 400 && $j['ok'] === false && str_contains($j['meldung'], $text) && !str_contains($j['meldung'], 'geheimwort'), "abgelehnt mit klarer Meldung ($text): " . $r->body);
}
check($hoch($klein, $c)->status === 403 && $b->post('/verwaltung/t2med/zuordnung', ['aktion' => 'hochladen', 'daten' => '%%%'])->status === 400 && !str_contains($seite(), 'value="entfernen"'), 'nur Admin, nur heile Daten');
check($b->post('/verwaltung/t2med/zuordnung', ['csrf' => str_repeat('0', 64), 'aktion' => 'hochladen', 'daten' => base64_encode($klein)])->status === 403 && !is_file($env->config->dataDir . '/zuordnung-hand.json'), 'nur mit Marke der Sitzung');
check($hoch($klein)->status === 200 && $auftrag() === null, 'hochgeladen, ohne Lizenzserver'); $h = $seite();
check(str_contains($h, 'Es gilt</span> Von Hand hochgeladen: <strong>Fassung 26.12.2026') && str_contains($h, $kurz) && str_contains($h, 'nicht vom Hersteller unterschrieben') && str_contains($h, 'data-loeschen="Datei entfernen?"') && !str_contains($h, 'demo-lesen'), 'Seite zeigt Herkunft und Prüfsumme: ' . $h);
$ablage = $env->config->dataDir . '/zuordnung-hand.json'; check((fileperms($ablage) & 0777) === 0600 && file_get_contents($ablage) === $klein, 'geschützt, unverändert');
check(str_contains((string)file_get_contents($env->config->dataDir . '/audit.log'), 't2med-zuordnung hochgeladen ' . substr($hash, 0, 16)), 'festgehalten, wer was hochgeladen hat');
// Agent: angekündigt als von Hand, Paket ohne Unterschrift; ältere bekommen nichts
check($holen($server, $agentHand)['zuordnung'] === ['pfad' => '/agent/zuordnung', 'nummer' => 0, 'pruef' => $hash, 'hand' => true] && !isset($holen($empfang, $agentHand)['zuordnung']), 'nur der T2med-Server');
check(json_decode($agent('/agent/zuordnung', [], $server['token'], $server['zert'])->body, true) === ['format' => ZuordnungDatei::FORMAT, 'inhalt' => base64_encode($klein)], 'Paket trägt keine Unterschrift');
check(str_contains($seite(), 'holt die Zuordnung gerade'), 'Agent holt');
$holen($server, $agentHand + ['bereit_pruef' => $hash]); $h = $seite(); check(str_contains($h, 'Nächster Schritt am T2med-Server') && substr_count($h, $kurz) === 2 && str_contains($h, 'Vergleichen Sie dort die Prüfsumme'), 'zustimmen und vergleichen');
foreach (['abgelehnt' => 'abgelehnt', 'pause' => 'nach einer Stunde', 'gesperrt' => 'schon drei', 'aufbau' => 'Entweder fehlt etwas darin'] as $g => $text) { $holen($server, $agentHand + ['fehler' => $g]); check(str_contains($seite(), $text), "Agent: $g"); }
check(!isset($holen($server, ['nummer' => 0, 'pruef' => '', 'bereit' => 0])['zuordnung']) && str_contains($h = $seite(), 'zu alt für hochgeladene Dateien') && str_contains($h, 'Praxisherz-Setup.exe'), 'Agent bis 2.32.0: erst aktualisieren');
$holen($server, ['pruef' => $hash] + $agentHand); check(str_contains($seite(), 'eingespielt</span> auf T2MED-SERVER'), 'eingespielt');
// Später vom Lizenzserver geladen: Die gilt, die hochgeladene nicht mehr, auch nicht nach dem Zurückziehen
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(3, '2026-12-26'), 'hoechste' => 3, 'zuletzt' => 1798272000]); $h = $seite();
check(str_contains($h, 'Gilt nicht mehr</span> Von Hand hochgeladen') && str_contains($h, 'Es gilt</span> Vom Hersteller geladen') && $holen($server, $agentHand)['zuordnung'] === ['pfad' => '/agent/zuordnung', 'nummer' => 3, 'pruef' => hash('sha256', 'Datei 3')], 'Hersteller gilt');
check(isset(json_decode($agent('/agent/zuordnung', [], $server['token'], $server['zert'])->body, true)['signatur']), 'Paket des Herstellers');
$stand(['geladen' => null, 'da' => null, 'zurueckgezogen' => true, 'hoechste' => 3, 'zuletzt' => 1798272000, 'fehler' => 'keine']); check(!isset($holen($server, $agentHand)['zuordnung']), 'zurückgezogen: die alte Datei lebt nicht wieder auf');
// Danach hochgeladen: die gilt, die vom Hersteller steht daneben; Angaben einer einzelnen Praxis bleiben draußen
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(4, '2027-01-15'), 'hoechste' => 3, 'zuletzt' => 1798272000]);
check($hoch("\xEF\xBB\xBF" . $demo)->status === 200, 'mit Ordner und Programm'); $h = $seite();
check(str_contains($h, 'Es gilt</span> Von Hand') && str_contains($h, '(ohne Ordner der Sicherungen, Leseprogramm, Uhrzeiten)') && str_contains($h, 'Sie gilt wieder, wenn Sie Ihre Datei entfernen') && str_contains($h, 'Vom Hersteller laden</button>') && !str_contains($h, 'Vom Hersteller geladen: <strong>'), 'hochgeladene gilt: ' . $h);
check(!str_contains((string)file_get_contents($ablage), 'demo-lesen') && !isset(json_decode((string)file_get_contents($ablage))->sicherung->ordner) && ($holen($server, $agentHand)['zuordnung']['hand'] ?? false) === true, 'ohne Ordner und Programm weitergegeben');
file_put_contents($ablage, 'x'); check($agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 404, 'veränderte Datei geht nicht hinaus');
// Während Praxisherz noch beim Hersteller lädt: sagen, was danach gilt
$tun('laden'); check($hoch($klein)->status === 200 && str_contains($b->get('/verwaltung/t2med?reiter=auswertung')->body, 'Wird dabei eine Fassung geladen, gilt die.'), 'gleichzeitig laden und hochladen'); $auftrag();
check($tun('entfernen')->status === 303 && !is_file($ablage) && !str_contains($h = $seite(), 'Von Hand hochgeladen') && $holen($server, $agentHand)['zuordnung']['nummer'] === 3, 'entfernt: Hersteller gilt wieder');
$stand(['geladen' => ['pruef' => $hash] + $f(3, '2026-12-26'), 'hoechste' => 3]); check($hoch($klein)->status === 409 && !is_file($ablage), 'dieselbe wie vom Hersteller: nicht nötig');

// ---- Agent dort älter als der in Praxisherz: steht oben auf der Karte, vor den Knöpfen, und wird gleich beim Hochladen und Laden gesagt
$mit = static function (string $v, ?array $z) use ($agent, $server): array { return json_decode($agent('/agent/abholen', ['version' => $v, 'zuordnung' => $z], $server['token'], $server['zert'])->body, true); };
$gesagt = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body;
$dort = ['pruef' => str_repeat('c', 64)] + $agentHand;      // dort ist schon eine (andere) eingespielt
file_put_contents(Web::$clientDist . '/VERSION', "2.36.0\n"); $stand([]); $r = $mit('2.33.0', $dort);
check($r['soll']['agent_version'] === '2.36.0', 'Sollzustand nennt die Version der Programme');
$h = $seite(); check(str_contains($h, 'Agent auf T2MED-SERVER: dort 2.33.0, neu ist 2.36.0') && strpos($h, 'dort 2.33.0') < strpos($h, 'value="laden"') && strpos($h, 'dort 2.33.0') < strpos($h, 'data-zu-ablage') && str_contains($h, 'href="#agent-neu"') && !str_contains($h, 'class="error"'), 'Hinweis vor dem Laden: ' . $h);
check(!str_contains($seite(), 'EMPFANG-PC'), 'andere PCs aktualisieren sich selbst');
$tun('laden'); $auftrag(); check(str_contains($gesagt(), 'Dort läuft Version 2.33.0, neu ist 2.36.0'), 'beim Laden gesagt');
$tun('stand'); $auftrag(); check(!str_contains($gesagt(), 'Die Zuordnung wird geladen.'), 'Nachsehen allein sagt nichts');
$d = json_decode($klein); $d->tabellen->dmp->spalten->erst = 'erstmals'; $neuer = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $nh = hash('sha256', $neuer);
check(ZuordnungDatei::brauchtAgent($klein) === '' && ZuordnungDatei::brauchtAgent($neuer) === '2.34.0' && ZuordnungDatei::brauchtAgent('x') === '', 'nötige Version aus der Datei');
foreach (['id', 'arzt', 'intervall', 'geprueft', 'unterschrift', 'versandfehler'] as $x) { $e = json_decode($neuer); $e->tabellen->dmp->spalten->$x = 'erfunden'; check(ZuordnungDatei::brauchtAgent((string)json_encode($e)) === '2.36.0', 'neue Spalte ' . $x); }
foreach (['dmp_versand' => ['id' => 'nr', 'status' => 'lage'], 'dmp_versand_dok' => ['versand' => 'paket', 'dok' => 'bogen']] as $x => $sp) { $e = json_decode($klein); $e->tabellen->$x = (object)['tabelle' => 'erfunden', 'spalten' => (object)$sp, 'aufbau' => str_repeat('0', 64)]; $e->werte->{'dmp_versand.status'} = (object)['Angenommen (0)' => 'ok']; $e = (string)json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); check(ZuordnungDatei::brauchtAgent($e) === '2.36.0' && ZuordnungDatei::pruefen($e)['roh'] !== '', 'neue Tabelle ' . $x); }
$e = json_decode($klein); $e->werte->{'dmp.intervall'} = (object)['jedes Quartal' => '1']; check(ZuordnungDatei::brauchtAgent((string)json_encode($e)) === '2.36.0', 'neue Werte');
foreach (['Übertragen, gut!', '[ok]', '100%', 'Fehler #3', 'empfangen?', 'A&B', '\\"x"'] as $x) { $e->werte->{'dmp.intervall'} = (object)[$x => '1']; $j = (string)json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); check(ZuordnungDatei::pruefen($j)['roh'] === $j, 'Satzzeichen angenommen: ' . $x); }
foreach ([[' ok' => '1'], ['ok ' => '1'], ['jedes Quartal' => '3'], ["a\nb" => '1'], [str_repeat('a', 51) => '1']] as $x) { $e->werte->{'dmp.intervall'} = (object)$x; try { ZuordnungDatei::pruefen((string)json_encode($e)); $ab = false; } catch (Praxisherz\Core\Problem) { $ab = true; } check($ab, 'unpassender Wert abgelehnt'); }
check($hoch($klein)->status === 200 && !str_contains($gesagt(), 'noch nicht lesen'), 'lesbar: kein Hinweis');
check($hoch($neuer)->status === 200 && str_contains($gesagt(), 'Dort läuft Version 2.33.0, nötig ist mindestens 2.34.0'), 'beim Hochladen gesagt');
$h = $seite(); check(str_contains($h, 'kann die hochgeladene Datei nicht lesen') && str_contains($h, 'braucht dafür noch einmal die Setup-Datei') && str_contains($h, 'Praxisherz-Setup.exe') && !str_contains($h, 'Neue Agent-Version') && !str_contains($h, 'holt die Zuordnung gerade') && str_contains($h, 'wartet</span> auf den neuen Agent'), 'zuerst aktualisieren, bis 2.34 mit der Setup-Datei: ' . $h);
$mit('2.35.0', $dort + ['fehler' => 'aufbau']); $h = $seite();
check(str_contains($h, 'dort 2.35.0, neu ist 2.36.0') && str_contains($h, 'Neue Agent-Version … bereit – hier klicken') && str_contains($h, '--agent-aktualisieren') && strpos($h, 'Neue Agent-Version') < strpos($h, 'Praxisherz-Setup.exe'), 'ab 2.35.0 zuerst der Klick: ' . $h);
$mit('2.35.0', ['pruef' => $nh] + $agentHand); check(str_contains($h = $seite(), 'eingespielt</span> auf T2MED-SERVER') && !str_contains($h, 'class="error"'), 'eingespielt: nur noch ein Hinweis');
// Vom Hersteller geladen: Praxisherz sieht in der Datei nach, bevor der Agent sie ablehnt
file_put_contents(Lizenz::$state . '/zuordnung.json', json_encode(['daten' => base64_encode((string)json_encode(['inhalt' => base64_encode($neuer)])), 'signatur' => 'x'])); $tun('entfernen');
$stand(['geladen' => $f(5, '2026-12-26'), 'da' => $f(5, '2026-12-26'), 'hoechste' => 5]); $mit('2.33.0', $dort);
check(str_contains($seite(), 'kann die geladene Zuordnung nicht lesen'), 'geladene braucht den neuen Agent');
$mit('2.36.0', $dort + ['fehler' => 'aufbau']); check(str_contains($h = $seite(), 'zuerst Praxisherz aktualisieren') && !str_contains($h, 'neu ist'), 'Agent ist der neueste: Praxisherz aktualisieren');
$mit('2.33.0', $dort); $p = $b->get('/hilfe/arbeitsplatz')->body; check(substr_count($p, 'neu ist 2.36.0') === 1 && str_contains($p, 'reiter=auswertung#agent-neu'), 'Arbeitsplätze: nur beim T2med-Server');
// Noch nichts eingespielt: Dort aktualisiert er sich von selbst, also keine Anleitung und nichts zum Anklicken
$mit('2.33.0', $agentHand + ['fehler' => 'aufbau']); $h = $seite(); $alles = $gesagt();
check(str_contains($h, 'dort 2.33.0, neu ist 2.36.0') && str_contains($h, 'aktualisiert sich gleich von selbst') && str_contains($h, 'Danach holt er die geladene Zuordnung von selbst') && str_contains($h, 'neuen Agent auf T2MED-SERVER') && !str_contains($h, 'Setup.exe') && !str_contains($h, 'Neue Agent-Version') && !str_contains($h, 'class="error"') && !str_contains($h, 'einschalten'), 'von selbst: ' . $h);
check(!str_contains($alles, 'Agent auf dem T2med-Server ist älter') && !str_contains($alles, 'id="agent-neu" open'), 'auch die anderen Karten verlangen nichts');
check(!str_contains($b->get('/hilfe/arbeitsplatz')->body, 'neu ist 2.36.0'), 'Arbeitsplätze: dann keine Marke');
$tun('laden'); $auftrag(); check(!str_contains($gesagt(), 'Die Zuordnung wird geladen.'), 'beim Laden dann kein Hinweis');
check($hoch($neuer)->status === 200 && str_contains($gesagt(), 'nötig ist mindestens 2.34.0. Er aktualisiert sich gleich von selbst.'), 'beim Hochladen gesagt, ohne Aufforderung'); $tun('entfernen');
$env->db->query('UPDATE arbeitsplaetze SET zuletzt = 1 WHERE id = ?', [$server['id']]); check(str_contains($seite(), 'von selbst. Bitte den Rechner einschalten.'), 'aus: einschalten');
file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); $holen($server);

// ---- Schalter am T2med-Server: Praxisherz zeigt sie nur. Steht der zweite auf „an“, holt es eine neuere Zuordnung ohne Klick, mit Pause und ohne Fehlermeldung an den Agent
$env->db->query('UPDATE arbeitsplaetze SET zuletzt = ? WHERE id = ?', [time(), $server['id']]); @unlink($env->config->dataDir . '/anfragen/lizenz.json');
$mitAuto = static fn(bool $a, bool $z, array $dazu = []): array => ['pruef' => hash('sha256', 'Datei 3'), 'nummer' => 3, 'auto' => ['agent' => $a, 'zuordnung' => $z]] + $dazu + $agentHand;
$stand(['geladen' => $f(3, '2026-12-26'), 'da' => $f(4, '2027-01-15'), 'hoechste' => 3]);
$mit('2.38.0', ['pruef' => hash('sha256', 'Datei 3'), 'nummer' => 3] + $agentHand); check(!str_contains($h = $seite(), 'Ohne Bestätigung auf') && $auftrag() === null, 'älterer Agent: keine Angabe, nichts von selbst: ' . $h);
$mit('2.39.0', $mitAuto(false, false)); $h = $seite(); check(substr_count($h, '<span class="tag">aus</span>') === 2 && str_contains($h, 'Umschalten kann das nur ein Administrator direkt an diesem Rechner') && str_contains($h, '--automatik') && str_contains($h, 'Mac: <code>sudo ') && str_contains($h, '/Library/Application Support/Praxisherz/praxisherz-starter') && $auftrag() === null, 'beide aus: ' . $h);
$mit('2.39.0', $mitAuto(true, false)); $h = $seite(); check(str_contains($h, 'neue Agent-Versionen <span class="tag ok">an</span> neue Zuordnungen <span class="tag">aus</span>') && $auftrag() === null, 'nur der Agent: ' . $h);
$z = new T2medZuordnung($env->db, new Lizenz($env->db)); check($z->vonSelbst($server['id']), 'Agent aktualisiert sich dort von selbst');
$kasten = static fn(): string => explode('</details>', explode('id="agent-neu"', $b->get('/verwaltung/t2med?reiter=auswertung')->body)[1])[0];
check(str_contains($k = $kasten(), 'Dieser Agent aktualisiert sich selbst.') && str_contains($k, 'install-linux.sh') && !str_contains($k, 'hier klicken') && !str_contains($k, 'nicht mehr von selbst'), 'Kasten passt zum Schalter: ' . $k);
$mit('2.39.0', $mitAuto(false, false)); check(str_contains($k = $kasten(), 'ab Werk nicht mehr von selbst') && str_contains($k, 'hier klicken') && str_contains($k, 'install-linux.sh'), 'ausgeschaltet: Klick am T2med-Server: ' . $k);
$mit('2.39.0', ['auto' => ['agent' => 'ja', 'zuordnung' => 1], 'auto_grund' => '<b>'] + $mitAuto(false, false)); $h = $seite(); check(substr_count($h, '<span class="tag">aus</span>') === 2 && !str_contains($h, '<b>'), 'nur echte Angaben zählen');
$z->fuerAgent($server['id'], $mitAuto(false, true)); check($auftrag() === null, 'nie ohne eingetragenes Zertifikat');
$mit('2.39.0', ['nummer' => 0] + $mitAuto(false, true)); check($auftrag() === null, 'dort von Hand eingespielt: Der Agent fragt ohnehin');
check(str_contains($h = $seite(), 'wurde dort von Hand eingespielt. Die nächste laden Sie einmal selbst'), 'und die Seite sagt warum: ' . $h);
$mit('2.39.0', ['nummer' => 0] + $mitAuto(false, false)); check(!str_contains($seite(), 'Die nächste laden Sie einmal selbst'), 'nur bei eingeschaltetem Schalter');
check($hoch($klein)->status === 200, 'hochgeladen'); $mit('2.39.0', $mitAuto(false, true)); check($auftrag() === null, 'Hochgeladenes gilt: nicht ersetzen'); check(str_contains($h = $seite(), 'Solange Ihre hochgeladene Datei gilt, holt Praxisherz keine'), 'sagt warum: ' . $h); $tun('entfernen');
$mit('2.39.0', $mitAuto(false, true)); check($auftrag() === ['action' => 'zuordnung', 'art' => 'nachladen', 'aelter' => false], 'holt die neuere ohne Klick');
$mit('2.39.0', $mitAuto(false, true)); check($auftrag() === null, 'dann Pause');
$env->db->store('zuordnung.selbst', (string)(time() - T2medZuordnung::SELBST_PAUSE)); unlink(Lizenz::$unit); check(isset($mit('2.39.0', $mitAuto(false, true))['zuordnung']) && $auftrag() === null, 'Dienst fehlt: der Agent merkt nichts davon'); touch(Lizenz::$unit);
$env->db->store('zuordnung.selbst', '1'); $stand(['geladen' => $f(4, '2027-01-15') + ['selbst' => true], 'da' => $f(4, '2027-01-15'), 'hoechste' => 4]);
$mit('2.39.0', $mitAuto(false, true, ['bereit' => 4])); $h = $seite(); check($auftrag() === null && str_contains($h, ', von selbst.') && str_contains($h, 'spielt die Zuordnung gleich von selbst ein') && !str_contains($h, 'Nächster Schritt am T2med-Server'), 'nichts mehr zu tun: ' . $h);
foreach ((new ReflectionClass(T2medZuordnung::class))->getConstant('WARUM') as $w => $text) { $mit('2.39.0', $mitAuto(false, true, ['bereit' => 4, 'auto_grund' => $w])); check(str_contains($h = $seite(), 'Diese braucht Ihre Zustimmung: ' . $text) && str_contains($h, 'Nächster Schritt am T2med-Server'), "Grund $w: $h"); }

$b->post('/verwaltung/t2med/auswertung', ['aktion' => 'aus']); $stand(['geladen' => $f(3, '2026-12-26')]);
check(!isset($holen($server)['zuordnung']) && $agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 403, 'ausgeschaltet: nichts mehr');
echo "t2med_zuordnung.php: alles in Ordnung\n";
