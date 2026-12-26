<?php
declare(strict_types=1);
// Notfallruf der Basis (Notruf.php): auslösen, Lage je Gerät, leise im selben Raum, wer kommt, nicht erreichte PCs, Ende nach 15 Minuten, Nachfrage statt Sperre,
// Rückgängig, Datei-Stand, Schnittstellen für Seite und Agent, Einstellungen, Rahmen der Module. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Notruf, Problem, Request, Starter, Web};

function nr_env(): array {
    $env = new Env();
    Notruf::$ordner = $env->dir . '/notruf';
    Notruf::$jetzt = null;
    $ap = new Arbeitsplaetze($env->db);
    $pc = [];
    $ap->annahme(true);
    foreach (['Sprechzimmer 1' => '192.0.2.21', 'Sprechzimmer 2' => '192.0.2.22', 'Labor' => '192.0.2.23', 'Empfang links' => '192.0.2.24', 'Empfang rechts' => '192.0.2.25'] as $n => $ip) {
        $a = $ap->anmelden('PC' . count($pc), 'windows', $ip);
        $ap->umbenennen($a['id'], $n);
        $pc[$n] = $ap->holen($a['id']) + ['token' => $a['token']];
    }
    return [$env, new Notruf($env->db), $pc];
}
function an(Notruf $n, array $pc): void {
    $n->einrichten();
    $n->probe($n->geraet($pc['Labor']), 'anna', 'Anna Beispiel');
    $n->einschalten();
}
/** Zeit in Sekunden vorstellen. */
function spaeter(int $s): void { Notruf::$jetzt = (Notruf::$jetzt ?? (int)(microtime(true) * 1000)) + $s * 1000; }
function wirft(callable $f, int $status): bool { try { $f(); return false; } catch (Problem $e) { return $e->http === $status; } }

function test_einschalten_erst_nach_probe(): void {
    [, $n, $pc] = nr_env();
    $g = $n->geraet($pc['Labor']);
    check($n->conf()['stufe'] === 'aus' && $n->rahmen(null, 'x') === null && $n->fuerAgent($pc['Labor']) === null, 'Vorgabe aus: nichts in Seite und Agent');
    check(wirft(fn() => $n->ausloesen('laut', $g, 'anna', 'Anna'), 409) && wirft(fn() => $n->probe($g, 'anna', 'Anna'), 409), 'aus: kein Ruf, keine Probe');
    $n->einrichten();
    check(wirft(fn() => $n->einschalten(), 409), 'einschalten erst nach einem Probealarm');
    $r = $n->rahmen($pc['Labor'], 'x');
    check($r['an'] === false && $r['raum'] === 'Labor' && preg_match('/^[0-9a-f]{32}$/', $r['datei']) === 1, 'eingerichtet: Seiten fragen, Knöpfe fehlen');
    $n->probe($g, 'anna', 'Anna Beispiel');
    check(count($n->fuerAgent($pc['Labor'])['rufe']) === 1, 'Probealarm auch am startenden PC');
    $n->einschalten();
    check($n->rahmen(null, 'x')['an'] === true, 'eingeschaltet');
    $n->ausschalten();
    check($n->conf()['stufe'] === 'aus' && $n->conf()['probe'] === 0 && !is_file(Notruf::$ordner . '/' . $r['datei']), 'aus: Stand-Datei weg, nächstes Mal wieder mit Probe');
}

function test_laut(): void {
    [, $n, $pc] = nr_env();
    an($n, $pc);
    spaeter(60);
    $s2 = $n->geraet($pc['Sprechzimmer 2']);
    $labor = $n->geraet($pc['Labor']);
    $ruf = $n->ausloesen('laut', $s2, 'erika', 'Dr. Erika Beispiel')['id'];
    check($n->ausloesen('laut', $s2, 'erika', 'Dr. Erika Beispiel') === ['id' => $ruf], 'zweimal gedrückt: ein Ruf');
    $l = $n->lage($labor)['rufe'];
    check(count($l) === 1 && $l[0]['raum'] === 'Sprechzimmer 2' && $l[0]['name'] === 'Dr. Erika Beispiel' && !$l[0]['eigen'] && !isset($l[0]['fehlt']), 'andere PCs sehen Raum und Namen');
    $n->gezeigt($labor, [$ruf], true);
    $handy = $n->geraet(null, 'sitzung-handy', 'Ben Beispiel');
    $n->gezeigt($handy, [$ruf]);
    $eigen = $n->lage($s2)['rufe'][0];
    check($eigen['eigen'] && $eigen['gesamt'] === 4 && $eigen['erreicht'] === 1 && $eigen['weitere'] === 1 && $eigen['fehlt'] === [] && !$eigen['fertig'], 'gleich nach dem Ruf noch niemand „nicht erreicht“: ' . json_encode($eigen));
    spaeter(Notruf::NACHSICHT);
    check($n->lage($s2)['rufe'][0]['fehlt'] === ['Empfang links', 'Empfang rechts', 'Sprechzimmer 1'], 'danach mit Namen');
    $n->komme($labor, $ruf, 'carla', 'Carla Beispiel');
    $n->komme($n->geraet($pc['Empfang links']), $ruf, '', '');
    $x = $n->lage($labor)['rufe'][0];
    check($x['kommt'] === ['Carla Beispiel', 'Jemand aus Empfang links'] && $x['ich'] && $x['still'] && $x['agent'], 'wer kommt; an diesem PC ist es dann still');
    $n->raumAendern($s2, $ruf, 'labor');
    $x = $n->lage($labor)['rufe'][0];
    check($x['raum'] === 'Labor' && !$x['still'], 'neuer Raum: wieder groß und mit Ton');
    check(wirft(fn() => $n->raumAendern($labor, $ruf, 'Labor'), 403) && wirft(fn() => $n->raumAendern($s2, $ruf, 'Keller'), 422), 'Raum nur vom rufenden Gerät und nur aus der Liste');
    $n->komme($labor, $ruf, 'carla', 'Carla Beispiel', true);
    check($n->lage($labor)['rufe'][0]['kommt'] === ['Jemand aus Empfang links'], 'doch nicht');
    $n->beenden($ruf, 'beendet', 'Carla Beispiel');
    check($n->lage($labor)['rufe'] === [] && $n->lage($labor)['vorbei'][0]['name'] === 'Carla Beispiel', 'beendet, mit kurzer Meldung');
    $n->weiter($ruf);
    check(count($n->lage($labor)['rufe']) === 1, 'Rückgängig');
    $n->beenden($ruf, 'fehlalarm', 'Dr. Erika Beispiel');
    spaeter(Notruf::ZURUECK + 1);
    check(wirft(fn() => $n->weiter($ruf), 409), 'später nicht mehr');
}

function test_leise(): void {
    [, $n, $pc] = nr_env();
    an($n, $pc);
    spaeter(60);
    $n->raeumeSetzen([$pc['Empfang links']['id'] => 'Empfang', $pc['Empfang rechts']['id'] => ' empfang ', $pc['Labor']['id'] => ''], "Wartezimmer, Flur\nwartezimmer");
    check($n->raeume() === ['Empfang', 'Flur', 'Labor', 'Sprechzimmer 1', 'Sprechzimmer 2', 'wartezimmer'], 'Räume: ' . json_encode($n->raeume()));
    $links = $n->geraet($pc['Empfang links']);
    $ruf = $n->ausloesen('leise', $links, 'carla', 'Carla Beispiel')['id'];
    $rechts = $n->geraet($pc['Empfang rechts']);
    check($n->lage($rechts) === ['rufe' => [], 'vorbei' => []], 'PC im selben Raum zeigt nichts');
    $n->gezeigt($rechts, [$ruf]);
    check($n->lage($links)['rufe'][0]['eigen'] && $n->lage($links)['rufe'][0]['gesamt'] === 3 && $n->lage($links)['rufe'][0]['erreicht'] === 0, 'PCs im selben Raum zählen nicht mit');
    check($n->lage($n->geraet($pc['Labor']))['rufe'][0]['art'] === 'leise', 'andere Räume sehen ihn');
    $labor = $n->geraet($pc['Labor']);
    $n->gezeigt($labor, [$ruf], true, true);
    check($n->lage($links)['rufe'][0]['erreicht'] === 0, 'Bildschirm gesperrt: Ein leiser Ruf hat keinen Ton, der PC hat ihn nicht bemerkt');
    $n->gezeigt($labor, [$ruf], true);
    check($n->lage($links)['rufe'][0]['erreicht'] === 1, 'nach dem Entsperren schon');
    $n->beenden($ruf, 'beendet', 'Anna Beispiel');
    check($n->lage($links)['vorbei'][0]['eigen'] === true && $n->lage($labor)['vorbei'][0]['eigen'] === false && $n->lage($rechts)['vorbei'] === [], 'Ende: Der rufende PC erkennt den eigenen (und schweigt), im selben Raum steht nichts');
    $n->weiter($ruf);
    $laut = $n->ausloesen('laut', $links, 'carla', 'Carla Beispiel')['id'];
    check($laut !== $ruf && array_column($n->lage($rechts)['rufe'], 'id') === [$laut], 'aus leise wird Notfall: nur noch der laute, auch im selben Raum');
    check(wirft(fn() => $n->weiter($ruf), 409), 'der durch den Notfall ersetzte leise Ruf lässt sich nicht zurückholen');
    $n->beenden($laut, 'beendet', 'x');
    $n->ausloesen('leise', $n->geraet(null, 'h', 'Ben'), 'ben', 'Ben Beispiel', 'Empfang');
    check($n->lage($rechts)['rufe'] === [] && $n->lage($links)['rufe'] === [], 'vom Handy: Raum gewählt, dort bleibt es still');
    $u = $n->ausloesen('laut', $n->geraet(null, 'h2', 'Ben'), '', '', 'Gibt es nicht')['id'];
    check($n->lage($rechts)['rufe'][0]['raum'] === Notruf::UNBEKANNT && $u !== '', 'unbekannter Raum hält den Ruf nicht auf');
}

function test_zeit_und_bremse(): void {
    check(Notruf::DAUER === 15 * 60 && Notruf::TAGE === 30, '15 Minuten, 30 Tage');
    [$env, $n, $pc] = nr_env();
    an($n, $pc);
    spaeter(60);
    $g = $n->geraet($pc['Labor']);
    $a = $n->ausloesen('laut', $g, 'anna', 'Anna')['id'];
    $b = $n->ausloesen('laut', $n->geraet($pc['Sprechzimmer 1']), 'ben', 'Ben')['id'];
    check(count($n->lage($n->geraet($pc['Empfang links']))['rufe']) === 2, 'mehrere Rufe gleichzeitig');
    spaeter(Notruf::DAUER - 1);
    check(count($n->lage($g)['rufe']) === 2, 'kurz vor Ende noch da');
    spaeter(1);
    check($n->lage($g)['rufe'] === [], 'nach 15 Minuten von selbst zu Ende');
    check(array_column($n->protokoll(), 'ausgang') === ['zeit', 'zeit'], 'im Protokoll');
    for ($i = 0; $i < Notruf::BREMSE; $i++) { $id = $n->ausloesen('laut', $g, 'anna', 'Anna')['id'] ?? ''; check($id !== '', "Ruf $i geht durch"); $n->beenden($id, 'fehlalarm', 'Anna'); }
    check($n->ausloesen('laut', $g, 'anna', 'Anna') === ['nachfrage' => true] && $n->ausloesen('laut', $n->geraet($pc['Sprechzimmer 2']), 'anna', 'Anna') === ['nachfrage' => true], 'danach eine Nachfrage, auch an einem anderen PC');
    $still = $n->ausloesen('leise', $g, 'anna', 'Anna')['id'] ?? '';
    check($still !== '', 'ein leiser Ruf geht immer ohne sichtbare Nachfrage hinaus');
    $n->beenden($still, 'fehlalarm', 'Anna');
    check(isset($n->ausloesen('laut', $g, 'anna', 'Anna', '', true)['id']) && isset($n->ausloesen('laut', $n->geraet($pc['Sprechzimmer 2']), 'ben', 'Ben')['id']), 'nie gesperrt, andere nicht betroffen');
    spaeter(Notruf::TAGE * 86400 + 1);
    $n->rahmen(null, 'x');
    check((int)$env->db->one('SELECT COUNT(*) n FROM notrufe')['n'] === 0 && (int)$env->db->one('SELECT COUNT(*) n FROM notruf_geraete')['n'] === 0, 'nach 30 Tagen gelöscht, auch ohne Seite des Protokolls');
}

function test_datei_stand(): void {
    [$env, $n, $pc] = nr_env();
    an($n, $pc);
    spaeter(120);
    $g = $n->geraet($pc['Labor']);
    $n->lageSeite($g);
    $k = $n->conf()['schluessel'];
    $datei = Notruf::$ordner . '/' . $k;
    $lies = fn(): string => (string)file_get_contents($datei);
    check($lies() === '-' && (fileperms($datei) & 0777) === 0644, 'Ruhe: „-“, für nginx lesbar');
    $id = $n->ausloesen('laut', $g, 'anna', 'Anna')['id'];
    $s1 = $lies();
    $n->gezeigt($n->geraet($pc['Sprechzimmer 1']), [$id]);
    check($s1 !== '-' && $lies() === $s1, 'Ruf ändert den Stand, „angezeigt“ nicht (sonst fragten alle neu)');
    $n->komme($n->geraet($pc['Sprechzimmer 1']), $id, 'ben', 'Ben');
    check($lies() !== $s1, '„Ich komme“ ändert ihn');
    check(!str_contains($lies(), 'Labor') && strlen($lies()) <= 12, 'nichts Lesbares darin');
    unlink($datei);
    check($n->stand($k) !== null && is_file($datei) && $n->stand(str_repeat('0', 32)) === null, 'nach Neustart neu angelegt, falscher Schlüssel nichts');
    $n->beenden($id, 'beendet', 'Anna');
    spaeter(13);
    $n->lageSeite($g);
    check($lies() === '-', 'danach wieder Ruhe');
    check((new Browser($env))->get('/notruf-stand/' . $k)->body === '-' && (new Browser($env))->get('/notruf-stand/' . str_repeat('0', 32))->status === 404, 'Ersatzweg über PHP');
}

function test_probe_ergebnis(): void {
    [$env, $n, $pc] = nr_env();
    $n->einrichten();
    $env->db->query('UPDATE arbeitsplaetze SET version=?', [Notruf::AGENT_AB]);
    $env->db->query("UPDATE arbeitsplaetze SET version='2.28.0' WHERE id=?", [$pc['Labor']['id']]);
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=zuletzt-600 WHERE id=?', [$pc['Empfang links']['id']]);
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=1 WHERE id=?', [$pc['Empfang rechts']['id']]);
    $id = $n->probe($n->geraet($pc['Sprechzimmer 1']), 'anna', 'Anna Beispiel');
    spaeter(1);
    $n->gezeigt($n->geraet($pc['Sprechzimmer 1']), [$id]);
    $n->gezeigt($n->geraet($pc['Sprechzimmer 1']), [$id], true);
    $n->gezeigt($n->geraet($pc['Sprechzimmer 2']), [$id], true, true);
    spaeter(Notruf::NACHSICHT);
    $e = $n->probeErgebnis();
    $t = array_column($e['geraete'], 'text', 'name');
    check($e['erreicht'] === 2 && array_keys($t) === ['Empfang links', 'Labor', 'Sprechzimmer 1', 'Sprechzimmer 2'], 'lange nicht gesehene PCs zählen nicht: ' . json_encode($e));
    check($t['Empfang links'] === 'PC ist aus oder Praxisherz läuft nicht' && str_contains($t['Labor'], '2.28.0') && $t['Sprechzimmer 2'] === 'Bildschirm gesperrt, nur Ton' && $t['Sprechzimmer 1'] === '', 'Grund je PC: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
    check(abs($e['geraete'][2]['s'] - 1.0) < 0.5, 'Sekunden');
    spaeter(Notruf::PROBE_DAUER);
    check($n->lage($n->geraet($pc['Labor']))['rufe'] === [] && $n->protokoll() === [], 'Probe endet von selbst und steht nicht im Protokoll');
}

function test_schnittstellen(): void {
    [$env, $n, $pc] = nr_env();
    an($n, $pc);
    spaeter(60);
    [$b, $anna] = admin_browser($env, 'anna');
    $st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
    $web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
    $b->web = $web;
    $b->ip = '192.0.2.23';
    $seite = $b->get('/')->body;
    check(str_contains($seite, 'data-notruf="laut"') && str_contains($seite, 'data-notruf="leise"') && str_contains($seite, 'data-notruf-raum="Labor"'), 'Knöpfe auf der Seite, Raum aus dem PC');
    check(preg_match('/data-notruf-marke="([0-9a-f]{64})"/', $seite, $m) === 1, 'Marke');
    $ruf = function (string $pfad, array $j, array $kopf) use ($web, $b): array {
        $r = $web()->handle(new Request('POST', $pfad, [], [], [Auth::COOKIE => (string)$b->cookie], ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org', 'sec-fetch-site' => 'same-origin'] + $kopf, $b->ip, json_encode($j)));
        return [$r->status, json_decode($r->body, true)];
    };
    [$s] = $ruf('/notruf', ['aktion' => 'ausloesen', 'art' => 'laut'], []);
    check($s === 403 && $n->protokoll() === [], 'ohne Marke kein Ruf');
    [$s, $j] = $ruf('/notruf', ['aktion' => 'ausloesen', 'art' => 'laut'], ['x-praxisherz-csrf' => $m[1]]);
    check(json_decode($b->get('/notruf')->body, true)['marke'] === $m[1] && !isset($j['marke']), 'GET liefert die Marke für Seiten, die vor einer neuen Anmeldung geöffnet wurden');
    check($s === 200 && $j['rufe'][0]['raum'] === 'Labor' && $j['rufe'][0]['eigen'] === true && $j['rufe'][0]['name'] === 'Anna', 'ausgelöst: ' . json_encode($j));
    $niemand = new Browser($env);
    $niemand->web = $web;
    check($niemand->get('/notruf')->status === 401, 'ohne Anmeldung 401 statt Weiterleitung');
    $r = $b->get('/notruf?raeume=1');
    check(count(json_decode($r->body, true)['raeume']) === 5, 'Räume zur Auswahl');

    $zeit = fn(): int => (int)$env->db->one('SELECT MAX(expires_at) z FROM sessions')['z'];
    $env->db->query('UPDATE sessions SET expires_at=expires_at-120');
    $vor = $zeit();
    $b->get('/notruf', ['x-praxisherz-hintergrund' => '1']);
    check($zeit() === $vor, 'die Abfrage im Hintergrund hält die Sitzung nicht am Leben');
    $b->get('/notruf');
    check($zeit() > $vor, 'ein Klick schon');
    $modul = new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue'), 'PRAXISHERZ_BENUTZER' => 'anna', 'REQUEST_URI' => '/kasse/'], sys_get_temp_dir());
    check(str_contains($modul->rahmen('Kasse', '<p>x</p>'), 'data-notruf-raum="Labor"'), 'Knöpfe kommen über den Menü-Kopf in die Module');

    // Agent
    $id = $j['id'];
    $agent = function (string $ip, array $j, string $key) use ($web): array {
        $r = $web()->handle(new Request('POST', '/starter-notruf', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $key], $ip, json_encode($j)));
        return [$r->status, json_decode($r->body, true)];
    };
    $s1 = $pc['Sprechzimmer 1']['id'];
    check($agent('192.0.2.21', ['arbeitsplatz' => $s1, 'aktion' => 'gezeigt', 'ids' => [$id]], 'falsch')[0] === 401, 'Agent nur mit Starter-Schlüssel');
    check($agent('192.0.2.99', ['arbeitsplatz' => $s1, 'aktion' => 'gezeigt', 'ids' => [$id]], $st->key())[0] === 404, 'nur vom PC des Agents');
    [$s, $a] = $agent('192.0.2.21', ['arbeitsplatz' => $s1, 'aktion' => 'gezeigt', 'ids' => [$id]], $st->key());
    check($s === 200 && $a['notruf']['rufe'][0]['agent'] === true && $n->lage($n->geraet($pc['Labor']))['rufe'][0]['erreicht'] === 1, 'Agent meldet „angezeigt“');
    [$s, $a] = $agent('192.0.2.21', ['arbeitsplatz' => $s1, 'aktion' => 'lage'], $st->key());
    check($s === 200 && $a['notruf']['an'] === true && $a['notruf']['rufe'][0]['id'] === $id, 'Wache des Agents: nur die Lage, solange der Dienst beschäftigt ist');
    [$s, $a] = $agent('192.0.2.21', ['arbeitsplatz' => $s1, 'aktion' => 'komme', 'id' => $id], $st->key());
    check($a['notruf']['rufe'][0]['kommt'] === ['Jemand aus Sprechzimmer 1'], 'ohne Karte steht der Raum da');
    [$s, $a] = $agent('192.0.2.22', ['arbeitsplatz' => $pc['Sprechzimmer 2']['id'], 'aktion' => 'ausloesen', 'art' => 'leise', 'raeume' => true], $st->key());
    check($s === 200 && isset($a['id']) && count($a['raeume']) === 5, 'Agent löst aus');
    $r = $web()->handle(new Request('POST', '/agent/abholen', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $pc['Labor']['token']], '192.0.2.23', json_encode(['version' => '2.29.0', 'stand' => ''])));
    $x = json_decode($r->body, true)['notruf'];
    check($x['an'] === true && $x['raum'] === 'Labor' && count($x['rufe']) === 2 && $x['rufe'][0]['eigen'], 'der Agent bekommt die Lage mit seiner Abfrage');

    // Einstellungen
    check(str_contains($b->get('/hilfe/arbeitsplatz?ansicht=notruf')->body, 'Protokoll der letzten 30 Tage') && str_contains($b->last->body, '<kbd>N</kbd>'), 'Seite');
    check($b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'notruf-aus'])->status === 303 && !str_contains($b->get('/')->body, 'data-notruf='), 'aus: keine Knöpfe, keine Abfrage');
    check(json_decode($b->get('/notruf')->body, true) === ['aus' => true, 'rufe' => [], 'vorbei' => []], 'aus: offene Seiten räumen ihre Fenster weg');
    [$s, $j] = $ruf('/notruf', ['aktion' => 'ausloesen', 'art' => 'laut'], ['x-praxisherz-csrf' => $m[1]]);
    check($s === 409 && $j['error'] !== '', 'aus: Ein Druck auf einer alten Seite meldet einen Fehler, statt still nichts zu tun');
    check(str_contains($b->get('/')->body, 'id="notruf-hinweis"') && $b->post('/notruf/hinweis', [])->status === 303 && !str_contains($b->get('/')->body, 'id="notruf-hinweis"'), 'Hinweis für Admins, nach „Nicht jetzt“ weg');
}

function test_modulrahmen(): void {
    $menue = ['apps' => ['/kasse/' => 'Kasse'], 'ids' => ['/kasse/' => 'kasse'], 'admin' => false, 'login' => 'carla', 'name' => 'Carla Beispiel',
        'notruf' => ['an' => true, 'datei' => str_repeat('a', 32), 'csrf' => str_repeat('b', 64), 'raum' => 'Empfang "1"']];
    $seite = fn(array $m): string => (new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => rawurlencode(json_encode($m)), 'PRAXISHERZ_BENUTZER' => 'carla', 'REQUEST_URI' => '/kasse/'], sys_get_temp_dir()))->rahmen('Kasse', '<p>x</p>');
    $html = $seite($menue);
    check(str_contains($html, 'data-notruf="laut"') && str_contains($html, 'data-notruf-stand="' . str_repeat('a', 32) . '"') && str_contains($html, 'data-notruf-raum="Empfang &quot;1&quot;"'), 'Knöpfe auch auf Modulseiten');
    check(!str_contains($seite(['notruf' => ['an' => true, 'datei' => '../x', 'csrf' => 'y']] + $menue), 'data-notruf'), 'ungeprüftes bleibt weg');
}

function test_json_pfade(): void {
    // Jeder Pfad, dessen Körper Web.php als JSON liest, muss in Request::fromGlobals stehen (sonst käme er im Betrieb leer an).
    $req = (string)file_get_contents(dirname(__DIR__, 2) . '/core/php/Request.php');
    foreach (['/arbeitsplatz/akte', '/patienten/akte', '/patienten/karte', '/patienten/suche', '/notruf', '/starter-notruf', '/starter-arbeitsplatz'] as $p) check(str_contains($req, "'$p'"), "Request liest den Körper von $p");
}

foreach (['einschalten_erst_nach_probe', 'laut', 'leise', 'zeit_und_bremse', 'datei_stand', 'probe_ergebnis', 'schnittstellen', 'modulrahmen', 'json_pfade'] as $t) ('test_' . $t)();
echo "notruf.php: alles in Ordnung\n";
