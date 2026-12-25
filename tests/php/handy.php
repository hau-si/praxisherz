<?php
declare(strict_types=1);
// Handy oder Tablet verbinden (HandySeite): Anleitung ohne Anmeldung, je Gerät nur die eigenen Schritte, Zertifikat als Profil für iPhone und iPad.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{HandySeite, Web};

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Mobile/15E148 Safari/604.1';
const ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36';

function handy_zertifikat(Env $env): string {
    Web::$caFile = $env->dir . '/ca.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg(Web::$caFile) . ' -subj ' . escapeshellarg('/O=Praxisherz/CN=Praxisherz Beispiel') . ' -days 2 2>/dev/null');
    return (string)file_get_contents(Web::$caFile);
}

function test_anleitung_je_geraet_ohne_anmeldung(): void {
    $env = new Env();
    $b = new Browser($env);
    $pc = $b->get('/hilfe/handy');
    check($pc->status === 200 && str_contains($pc->body, 'class="qr"') && str_contains($pc->body, 'https://192.0.2.5/hilfe/handy'), 'PC: QR-Code mit der IP-Adresse');
    check(str_contains($pc->body, 'id="iphone"') && str_contains($pc->body, 'id="android"') && str_contains($pc->body, 'data-handy-ipad="/hilfe/handy?geraet=iphone"'), 'PC: beide Anleitungen, Weiche fürs iPad');
    check(!str_contains($pc->body, 'class="side') && !str_contains($pc->body, 'name="csrf"'), 'ohne Anmeldung kein Menü');
    foreach ([IPHONE => ['iphone', 'android', HandySeite::PROFIL], ANDROID => ['android', 'iphone', '/ca.crt']] as $browser => [$eigen, $anderes, $datei]) {
        $h = $b->get('/hilfe/handy', ['user-agent' => $browser])->body;
        check(str_contains($h, "id=\"$eigen\"") && !str_contains($h, "id=\"$anderes\"") && !str_contains($h, 'class="qr"') && !str_contains($h, 'id="oeffnen"'), "$eigen: nur die eigenen Schritte");
        check(preg_match('#<a class="button primary mit-icon" href="' . preg_quote($datei, '#') . '"[^>]*>.*?Zertifikat laden</a>#s', $h) === 1, "$eigen: Knopf zum Laden");
        check(str_contains($h, 'href="https://praxisherz.example.org/"') && str_contains($h, "?geraet=$anderes\""), "$eigen: Praxisherz öffnen, Wechsel des Geräts");
        check(str_contains($h, 'privater Schlüssel') === ($eigen === 'android') && str_contains($h, 'nennt das Profil ungültig') === ($eigen === 'iphone') && str_contains($h, 'Der Server wird nicht gefunden'), "$eigen: nur eigene Probleme");
        check(str_contains($h, 'id="verloren"') && str_contains($h, 'id="probleme"'), "$eigen: Hilfe bei Problemen und Verlust");
    }
    check(str_contains($b->get('/hilfe/handy', ['user-agent' => str_replace('Version/26.0', 'CriOS/142.0', IPHONE)])->body, 'Bitte öffnen Sie diese Seite in Safari'), 'Chrome am iPhone');
    check(!str_contains($b->get('/hilfe/handy', ['user-agent' => IPHONE])->body, 'Bitte öffnen Sie diese Seite in Safari'), 'Safari ohne Hinweis');
    check(str_contains($b->get('/hilfe/handy', ['user-agent' => str_replace('Chrome/', 'SamsungBrowser/29.0 Chrome/', ANDROID)])->body, 'Bitte öffnen Sie diese Seite in Chrome'), 'Samsung Internet');
    check(!str_contains($b->get('/hilfe/handy', ['user-agent' => ANDROID])->body, 'Bitte öffnen Sie diese Seite in Chrome'), 'Chrome ohne Hinweis');
    check(HandySeite::geraet(IPHONE, 'android') === 'android' && HandySeite::geraet(IPHONE, '<x>') === 'iphone' && HandySeite::geraet('') === 'pc', 'Wahl des Geräts');
}

function test_profil_fuer_iphone(): void {
    $env = new Env();
    Web::$caFile = $env->dir . '/fehlt.crt';
    $b = new Browser($env);
    check($b->get(HandySeite::PROFIL)->status === 404, 'ohne Zertifikat kein leeres Profil');
    $pem = handy_zertifikat($env);
    $r = $b->get(HandySeite::PROFIL);
    // Safari bietet das Profil nur mit genau diesem Typ an.
    check($r->status === 200 && $r->header('Content-Type') === 'application/x-apple-aspen-config' && !str_contains((string)$r->header('Content-Disposition'), 'attachment'), 'Auslieferung');
    $datei = $env->dir . '/p.mobileconfig';
    file_put_contents($datei, $r->body);
    $p = json_decode((string)shell_exec('python3 -c ' . escapeshellarg('import base64,json,plistlib,sys; print(json.dumps(plistlib.load(open(sys.argv[1],"rb")), default=lambda b: base64.b64encode(b).decode()))') . ' ' . escapeshellarg($datei)), true);
    $z = $p['PayloadContent'][0] ?? [];
    preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END/s', $pem, $m);
    check(($p['PayloadType'] ?? '') === 'Configuration' && ($z['PayloadType'] ?? '') === 'com.apple.security.root' && count($p['PayloadContent']) === 1, 'nur ein Stammzertifikat');
    check(($z['PayloadContent'] ?? '') === preg_replace('/\s+/', '', $m[1]), 'Zertifikat stimmt');
    foreach ([$p, $z] as $t) check(preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-5[0-9A-F]{3}-8[0-9A-F]{3}-[0-9A-F]{12}$/D', $t['PayloadUUID'] ?? '') === 1 && ($t['PayloadVersion'] ?? 0) === 1 && ($t['PayloadIdentifier'] ?? '') !== '', 'Kennungen');
    check($p['PayloadUUID'] !== $z['PayloadUUID'] && $b->get(HandySeite::PROFIL)->body === $r->body, 'Kennungen verschieden und beim zweiten Laden gleich');
    check(!str_contains($r->body, 'PRIVATE KEY'), 'nie der geheime Schlüssel');
    check(str_contains((string)HandySeite::profil($pem, 'Praxis <Müller> & Söhne'), '<string>Praxis &lt;Müller&gt; &amp; Söhne</string>'), 'Praxisname als Text');
    check(HandySeite::profil('kein Zertifikat', '') === null, 'Unlesbares');
}

function test_wege_im_programm(): void {
    $env = new Env();
    [$admin] = admin_browser($env);
    $h = $admin->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($h, '<section class="card handy-karte" id="handy">') && str_contains($h, 'class="qr"') && str_contains($h, 'Volles Vertrauen einschalten') && str_contains($h, 'CA-Zertifikat'), 'Karte unter Arbeitsplätze mit beiden Anleitungen');
    check(str_contains($h, 'href="#handy"'), 'Knopf oben');
    preg_match_all('/ id="([^"]+)"/', $h, $ids);
    check(count($ids[1]) === count(array_unique($ids[1])), 'Kennung doppelt: ' . implode(', ', array_diff_assoc($ids[1], array_unique($ids[1]))));
    check(!str_contains($admin->get('/hilfe/arbeitsplatz', ['user-agent' => IPHONE])->body, 'class="qr"'), 'am iPhone kein QR-Code, sondern gleich die Schritte');
    // Mitarbeiterin ohne Rechte
    $env->user('carla');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $k = $b->get('/konto')->body;
    check(str_contains($k, 'id="k-am-handy"') && str_contains($k, 'class="qr"') && str_contains($k, 'href="/hilfe/handy"'), 'Mein Konto für alle');
    check(str_contains($b->get('/konto', ['user-agent' => ANDROID])->body, 'Anleitung für dieses Gerät'), 'Mein Konto am Handy');
    $s = $b->get('/hilfe/handy');
    check($s->status === 200 && str_contains($s->body, 'class="side-person') && str_contains($s->body, 'class="qr"'), 'Hilfe mit Menü');
    foreach (['iphone', 'handy', 'zertifikat', 'vertrauen', 'home-bildschirm', 'app'] as $wort) check(isset(array_column(Praxisherz\Core\Hilfe::suchen($wort), 'name', 'name')['handy']), "Suche „{$wort}“");
}

run_tests();
