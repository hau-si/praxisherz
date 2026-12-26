<?php
declare(strict_types=1);
// Zuordnungsdatei vom Lizenzserver: Karte unter „Zahlen aus T2med“, Auftrag an den root-Dienst, Weitergabe nur an den gewählten T2med-Server mit Zertifikat. Nur erfundene Daten.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Lizenz, Modules, Request, Response, SicherungsWeg, Starter, T2medZuordnung, Users, Web};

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
$r = $tun('laden'); check($r->status === 422 && str_contains($r->body, 'braucht es eine Lizenz') && $auftrag() === null, 'ohne Lizenzschlüssel');
$lizenz([]); touch(Lizenz::$unit);
check($tun('laden')->status === 303 && str_contains($h = $seite(), 'Wird geladen') && $b->get('/verwaltung/t2med?reiter=auswertung')->header('Refresh') !== null, 'wartet, Seite lädt neu');
check($auftrag() === ['action' => 'zuordnung', 'art' => 'laden', 'aelter' => false], 'Auftrag laden');
$tun('stand'); check($auftrag() === ['action' => 'zuordnung', 'art' => 'stand', 'aelter' => false], 'Auftrag nachsehen');
$tun('aelter'); check($auftrag() === ['action' => 'zuordnung', 'art' => 'laden', 'aelter' => true], 'ältere nur ausdrücklich');
check($tun('x')->status === 422 && $auftrag() === null, 'unbekannte Aktion');
[$id] = $env->user('carla'); $c = new Browser($env, '192.0.2.11'); $c->web = static fn(): Web => $web($c->ip); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($c->post('/verwaltung/t2med/zuordnung', ['aktion' => 'laden'])->status === 403 && $auftrag() === null, 'nur Admin');

// ---- Jeder Grund hat klare Worte
foreach (['lizenz' => 'gültige Lizenz', 'server-alt' => 'bietet die Zuordnung noch nicht an', 'keine' => 'liegt gerade keine Zuordnung bereit', 'netz' => 'nicht erreichbar', 'zuviele' => 'zu oft', 'unterschrift' => 'Unterschrift des Herstellers passt nicht', 'antwort' => 'passt nicht', 'wasneues' => 'passt nicht'] as $g => $text) {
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
$b->post('/verwaltung/t2med/auswertung', ['aktion' => 'aus']); $stand(['geladen' => $f(3, '2026-12-26')]);
check(!isset($holen($server)['zuordnung']) && $agent('/agent/zuordnung', [], $server['token'], $server['zert'])->status === 403, 'ausgeschaltet: nichts mehr');
echo "t2med_zuordnung.php: alles in Ordnung\n";
