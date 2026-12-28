<?php
declare(strict_types=1);
// Schalter „Zahlen aus T2med“: ab Werk aus, nur Admin mit bestätigter Warnung, nur der gewählte Rechner, „Jetzt lesen“, Hinweis auf einen älteren Agent. Nur erfundene Daten.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Modules, Request, Response, SicherungsWeg, Starter, Users, Web};

[$env, $con] = con_env();
$mods = array_values($env->modules->all()); $vorlage = $env->modules->all()['kasse'];
$vorlage['module'] = ['id' => 'auswertung', 'name' => 'Auswertung'] + $vorlage['module']; $vorlage['web'] = ['path' => '/auswertung', 'agent' => true] + $vorlage['web'];
$vorlage['rights'] = [['id' => 'ansehen', 'label' => 'Ansehen'], ['id' => 'einlesen', 'label' => 'Einlesen']]; $mods[] = $vorlage;
$ohne = $env->modules; $env->modules = Modules::fromArray($mods); $env->users = new Users($env->db, $env->secrets, $env->modules);
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con, null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$agent = static function (string $pfad, array $json, string $token, ?string $zert = null) use ($web): Response {
    return $web('192.0.2.50')->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . ($zert === null ? '' : ':8444'), 'authorization' => 'Bearer ' . $token], '192.0.2.50', (string)json_encode($json), $zert));
};
$zert = static function (string $n) use ($env): string {
    exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/$n.key") . ' -out ' . escapeshellarg("$env->dir/$n.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null', $o, $code);
    check($code === 0, 'Zertifikat'); return rawurlencode((string)file_get_contents("$env->dir/$n.crt"));
};
$pcs = [];
(new \Praxisherz\Core\Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
foreach (['T2MED-SERVER', 'EMPFANG-PC'] as $n) {
    $a = json_decode($agent('/agent/anmelden', ['rechner' => $n, 'system' => 'windows'], $st->key())->body, true); $a['zert'] = $zert($n);
    check($agent('/agent/zertifikat', [], $a['token'], $a['zert'])->status === 200, 'Zertifikat eingetragen'); $pcs[] = $a;
}
[$server, $empfang] = $pcs;
$holen = static fn(array $a, string $v = '2.31.0'): array => json_decode($agent('/agent/abholen', ['version' => $v], $a['token'], $a['zert'])->body, true);
$darf = static fn(array $a, string $ziel = 'auswertung'): int => $agent('/_agent-pruefen/' . $ziel, [], $a['token'], $a['zert'])->status;
$seite = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body;
$stand = static function () use ($b): array { $r = $b->get('/_auth/auswertung'); check($r->status === 204, 'Zugang zum Modul: ' . $r->status); return json_decode(rawurldecode((string)$r->header('X-Praxisherz-Arbeitsplatz')), true)['t2med_zahlen']; };
$schalter = static fn(array $p): Response => $b->post('/verwaltung/t2med/auswertung', $p);

// ---- Ab Werk aus
check(!isset($holen($server)['auswertung']) && $darf($server) === 403 && $stand() === ['an' => false], 'ab Werk aus');
$h = $seite();
check(str_contains($h, 'mit-icon" href="/verwaltung/t2med?reiter=auswertung"'), 'Reiter');
check(str_contains($h, 'Bitte vor dem Einschalten lesen') && str_contains($h, 'Diagnosen und Freitexte kurz durch den Arbeitsspeicher') && str_contains($h, 'name="gelesen" value="1" required') && str_contains($h, 'T2MED-SERVER') && str_contains($h, 'action="/verwaltung/t2med/auswertung"'), 'Warnung, Haken, Auswahl');
foreach ([['aktion' => 'an', 'pc' => $server['id']], ['aktion' => 'an', 'gelesen' => '1'], ['aktion' => 'an', 'gelesen' => '1', 'pc' => str_repeat('0', 16)], ['aktion' => 'x']] as $i => $p) check($schalter($p)->status === 422 && !(new SicherungsWeg($env->db))->conf()['an'], "unvollständig bleibt aus: $i");

// ---- Einschalten: nur dieser Rechner
$r = $schalter(['aktion' => 'an', 'gelesen' => '1', 'pc' => $server['id']]);
check($r->status === 303 && $r->header('Location') === '/auswertung/sicherung', 'weiter zur Seite des Moduls');
$x = $holen($server)['auswertung'] ?? null;
check(is_array($x) && array_keys($x) === ['pfad', 'marke'] && $x['pfad'] === '/agent/auswertung' && preg_match('/^[0-9a-f]{8}$/D', $x['marke']) === 1, 'Feld für den gewählten Rechner');
check(!isset($holen($empfang)['auswertung']) && !isset($holen($server)['soll']['auswertung']) && $darf($server) === 204 && $darf($empfang) === 403 && $darf($server, 'auswertung-ws') === 403, 'kein anderer Rechner');
$env->db->query('DELETE FROM arbeitsplatz_zertifikate WHERE platz=?', [$server['id']]); check($darf($server) === 403, 'nie ohne eingetragenes Zertifikat');
$agent('/agent/zertifikat', [], $server['token'], $server['zert']);
$s = $stand(); check($s['an'] && $s['pc'] === 'T2MED-SERVER' && $s['online'] && !$s['alt'] && $s['neu'] === '2.31.0' && $s['lesen'] === 0, 'Stand für das Modul: ' . json_encode($s));
check(!isset(json_decode(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Arbeitsplatz')), true)['t2med_zahlen']), 'andere Module sehen nichts');
$protokoll = (string)file_get_contents($env->config->dataDir . '/audit.log');
check(str_contains($protokoll, 't2med-zahlen an T2MED-SERVER'), 'festgehalten, wer es eingeschaltet hat');

// ---- Leerlauf: Abfragen schreiben den Schalter nicht neu
$vor = $env->db->one("SELECT value, updated_at FROM settings WHERE key='auswertung.sicherung'"); for ($i = 0; $i < 3; $i++) { $holen($server); $darf($server); $stand(); }
check($env->db->one("SELECT value, updated_at FROM settings WHERE key='auswertung.sicherung'") === $vor, 'Abfragen schreiben nichts');

// ---- Älterer Agent
$holen($server, '2.30.0'); $h = $seite();
check($stand()['alt'] && str_contains($h, 'Agent auf dem T2med-Server ist älter') && str_contains($h, 'Praxisherz-Setup.exe') && str_contains($h, 'sudo bash install-linux.sh'), 'älterer Agent mit Anleitung');
check(!SicherungsWeg::alt('2.31.0', '') && !SicherungsWeg::alt('', '2.31.0') && SicherungsWeg::alt('2.9.0', '2.10.0'), 'Versionen vergleichen'); $holen($server);

// ---- Jetzt lesen (Marke und Recht des Moduls); gleich nach dem Einschalten wird schon gelesen
$b->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => (string)$b->get('/_auth/auswertung')->header('X-Praxisherz-Csrf')]); check($holen($server)['auswertung'] === $x, 'nach dem Einschalten läuft es schon');
(static function () use ($env): void { $w = json_decode($env->db->setting('auswertung.sicherung'), true); $env->db->store('auswertung.sicherung', json_encode(['gestellt' => time() - 700] + $w)); })();
$marke = static fn(Browser $x): string => (string)$x->get('/_auth/auswertung')->header('X-Praxisherz-Csrf');
check($b->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => str_repeat('a', 64)])->status === 403 && $holen($server)['auswertung'] === $x, 'fremde Marke');
$r = $b->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => $marke($b)]);
$y = $holen($server)['auswertung']; check($r->status === 303 && $r->header('Location') === '/auswertung/sicherung' && $y['marke'] !== $x['marke'] && $stand()['lesen'] > 0, 'neue Marke');
$b->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => $marke($b)]); check($holen($server)['auswertung'] === $y, 'Doppelklick zählt einmal');
[$id] = $env->user('carla'); $env->users->setAccess($id, 'auswertung', false, ['ansehen']);
$c = new Browser($env, '192.0.2.11'); $c->web = static fn(): Web => $web($c->ip); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($marke($c) !== '' && $c->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => $marke($c)])->status === 403, 'nur mit dem Recht einzulesen');

// ---- Hinweise je Patient: eigener Schalter, eigene Warnung, derselbe Eingang
$wort = (new SicherungsWeg($env->db, 'hinweise'))->wortlaut();
$hinweise = static fn(array $p): Response => $b->post('/verwaltung/t2med/hinweise', $p + ['wortlaut' => $wort]);
check(!isset($holen($server)['hinweise']) && !isset($stand()['hinweise']) && str_contains($h = $seite(), 'action="/verwaltung/t2med/hinweise"') && str_contains($h, 'Gesundheitsdaten zu einzelnen Patienten'), 'Hinweise ab Werk aus, mit eigener Warnung');
check($hinweise(['aktion' => 'an', 'pc' => $empfang['id']])->status === 422 && $b->post('/verwaltung/t2med/lesen', ['art' => 'hinweise'])->status === 422 && $darf($empfang) === 403, 'nur mit Haken');
check($hinweise(['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']])->status === 303, 'eingeschaltet'); $w = $holen($empfang);
check($w['hinweise']['pfad'] === '/agent/auswertung' && !isset($w['auswertung']) && !isset($holen($server)['hinweise']) && $darf($empfang) === 204 && $stand()['hinweise'] === $empfang['id'] && $stand()['an'], 'zwei Schalter, zwei Rechner');
$zahlen = static fn(array $a): array => json_decode(rawurldecode((string)$agent('/_agent-pruefen/auswertung', [], $a['token'], $a['zert'])->header('X-Praxisherz-Arbeitsplatz')), true)['t2med_zahlen'];
check($zahlen($empfang)['an'] === false && $zahlen($empfang)['hinweise'] === $empfang['id'] && $zahlen($server)['an'] === true && $zahlen($server)['hinweise'] === '', 'jeder Rechner darf nur seine Lieferung');
// Neuer Wortlaut (Stand der DMP-Dokumentation, Arztkürzel): einmal neu bestätigen, bis dahin läuft alles wie vorher
check($w['hinweise']['dmp'] === true && $stand()['hinweise_neu'] === false && !str_contains($seite(), 'id="hinweise-neu"'), 'frisch eingeschaltet: bestätigt');
$c0 = json_decode((string)$env->db->setting('hinweise.sicherung'), true); $env->db->store('hinweise.sicherung', (string)json_encode(['warnung' => '0123456789abcdef'] + $c0));
$h = $seite(); check($holen($empfang)['hinweise'] == ['dmp' => false] + $w['hinweise'] && $darf($empfang) === 204 && $stand()['hinweise_neu'] === true && str_contains($h, 'id="hinweise-neu"') && str_contains($h, 'Ohne Ihre Bestätigung bleibt alles wie bisher') && str_contains($h, 'Arztkürzel und ob sie unterschrieben'), 'früher eingeschaltet: Wortlaut zeigen, ohne DMP weiter');
check($hinweise(['aktion' => 'an', 'pc' => $empfang['id']])->status === 422 && $holen($empfang)['hinweise']['dmp'] === false, 'Bestätigen nur mit Haken');
foreach ([[], ['wortlaut' => '0123456789abcdef']] as $x) { $r = $b->post('/verwaltung/t2med/hinweise', ['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']] + $x); check($r->status === 422 && str_contains($r->body, 'Der Text hat sich geändert') && str_contains($r->body, 'id="hinweise-neu"') && str_contains($r->body, 'name="wortlaut" value="' . $wort . '"') && preg_match('/name="gelesen"[^>]* checked/', $r->body) === 0 && $holen($empfang)['hinweise']['dmp'] === false, 'Seite von vor dem Update: keine Zustimmung zum neuen Text'); }
check(substr_count($h, 'name="gelesen" value="1" required data-nicht-merken') === 1, 'der Haken wird nach einer Fehlermeldung nicht von selbst wieder gesetzt');
check($hinweise(['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']])->status === 303 && $holen($empfang)['hinweise']['dmp'] === true && $holen($empfang)['hinweise']['marke'] !== $w['hinweise']['marke'] && !str_contains($h = $seite(), 'id="hinweise-neu"') && str_contains($h, 'Bestätigt.'), 'bestätigt: Der Agent liest neu');
check($hinweise(['aktion' => 'lesen'])->status === 422 && $c->post('/verwaltung/t2med/hinweise', ['aktion' => 'aus'])->status === 403, 'nur Admin; gelesen wird über den Kasten (t2med_lesen.php)');
check($hinweise(['aktion' => 'aus'])->header('Location') === '/auswertung/patienten' && $darf($empfang) === 403 && !isset($holen($empfang)['hinweise']) && !isset($stand()['hinweise']) && $darf($server) === 204, 'ausschalten: weiter ins Modul, das dort löscht');
check(str_contains((string)file_get_contents($env->config->dataDir . '/audit.log'), 't2med-hinweise aus'), 'festgehalten');

// ---- Bezahlte Rechnungen: dritter Schalter, derselbe Eingang, wieder ab Werk aus
$rechnungen = static fn(array $p): Response => $b->post('/verwaltung/t2med/rechnungen', $p);
check(!isset($holen($server)['rechnungen']) && !isset($stand()['rechnungen']) && str_contains($h = $seite(), 'action="/verwaltung/t2med/rechnungen"') && str_contains($h, 'Keine Namen, keine Patientennummern'), 'Rechnungen ab Werk aus, mit eigener Warnung');
check($rechnungen(['aktion' => 'an', 'pc' => $empfang['id']])->status === 422 && $rechnungen(['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']])->status === 303, 'nur mit Haken');
check($holen($empfang)['rechnungen']['pfad'] === '/agent/auswertung' && !isset($holen($empfang)['hinweise']) && $darf($empfang) === 204 && $stand()['rechnungen'] === $empfang['id'], 'eingeschaltet');
check($zahlen($empfang)['rechnungen'] === $empfang['id'] && $zahlen($empfang)['an'] === false && $zahlen($empfang)['hinweise'] === '' && $zahlen($server)['rechnungen'] === '', 'jeder Rechner nur seine Lieferung');
check($c->post('/verwaltung/t2med/rechnungen', ['aktion' => 'aus'])->status === 403 && $rechnungen(['aktion' => 'aus'])->status === 303 && $darf($empfang) === 403 && !isset($holen($empfang)['rechnungen']), 'nur Admin, ausgeschaltet');

// ---- Rechner entfernt, ausschalten, Modul fehlt
$env->db->query('DELETE FROM arbeitsplaetze WHERE id=?', [$server['id']]);
check($stand()['da'] === false && str_contains($seite(), 'nicht mehr eingerichtet'), 'Rechner entfernt');
check($schalter(['aktion' => 'an', 'gelesen' => '1', 'pc' => $empfang['id']])->status === 303 && $darf($empfang) === 204, 'anderer Rechner gewählt');
check($schalter(['aktion' => 'aus'])->status === 303 && $darf($empfang) === 403 && !isset($holen($empfang)['auswertung']) && $stand() === ['an' => false], 'ausschalten wirkt sofort');
check($b->req('POST', '/arbeitsplatz/auswertung-lesen', ['praxisherz-csrf' => $marke($b)])->header('Location') !== '/auswertung/sicherung', 'ausgeschaltet: kein Lesen');
$env->modules = $ohne;
check(str_contains($seite(), 'braucht es das Modul') && str_contains($seite(), 'id="verzeichnis"') && $darf($empfang) === 403, 'ohne Modul bleibt nur das Patientenverzeichnis');
echo "sicherungsweg.php: alles in Ordnung\n";
