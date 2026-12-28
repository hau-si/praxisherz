<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Uhr des Servers geht falsch: Erkennung über den Code der App und Angebot, die Uhr zu stellen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Server, Totp};

function test_einrichtung_mit_falscher_uhr(): void {
    $env = new Env();
    Server::$state = $env->dir . '/servername'; mkdir(Server::$state);
    Server::$unit = $env->dir . '/praxisherz-servername.path'; touch(Server::$unit);
    $env->user('anna', true);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $page = $b->get('/konto/otp');
    check(preg_match('#<code class="secret">([A-Z2-7 ]+)</code>#', $page->body, $m) === 1, 'Schlüssel nicht angezeigt');
    $secret = str_replace(' ', '', $m[1]);
    // Telefon geht richtig, Server eine Stunde nach: Code des Telefons entspricht Serverzeit + 3600 s.
    $r = $b->post('/konto/otp', ['code' => Totp::code($secret, Totp::step(time() + 3600))]);
    check($r->status === 422 && str_contains($r->body, 'Uhr des Servers geht um etwa 60 Minuten nach') && str_contains($r->body, 'Uhrzeit des Servers korrigieren'), 'Abweichung nicht erkannt');
    check(str_contains($r->body, $m[1]), 'nach dem Fehlschlag neuer Schlüssel (neu scannen nötig)');
    $fix = $b->post('/uhrzeit/korrigieren', []);
    check($fix->status === 200, 'Korrektur');
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/servername.json'), true);
    check($req['aktion'] === 'uhrzeit' && abs($req['delta'] - 3600) <= 30, 'Anfrage an den Dienst: ' . json_encode($req));
    check(str_contains(implode("\n", $env->audit->recent()), 'uhrzeit-korrigiert'), 'nicht protokolliert');
    unlink($env->dir . '/anfragen/servername.json');
    // Abweichung gilt einmal: zweites Absenden ohne neuen Code tut nichts.
    $b->post('/uhrzeit/korrigieren', []);
    check(!is_file($env->dir . '/anfragen/servername.json'), 'Korrektur ohne erneuten Code');
    // Völlig falscher Code: keine Korrektur angeboten.
    $r = $b->post('/konto/otp', ['code' => '000000']);
    check(!str_contains($r->body, 'Uhrzeit des Servers korrigieren') || Totp::skew($secret, '000000') !== null, 'Korrektur ohne passenden Code angeboten');
    // Fremde Seite kann die Uhr nicht stellen.
    check($b->post('/uhrzeit/korrigieren', [], ['origin' => 'https://evil.example'])->status === 403, 'fremde Herkunft');
}

function test_anmeldung_mit_falscher_uhr(): void {
    $env = new Env();
    Server::$state = $env->dir . '/servername'; mkdir(Server::$state);
    Server::$unit = $env->dir . '/praxisherz-servername.path'; touch(Server::$unit);
    [, $secret] = $env->user('anna', true, otp: true);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $r = $b->post('/anmelden/code', ['code' => Totp::code($secret, Totp::step(time() - 600))]);
    check(str_contains($r->body, 'Uhr des Servers geht um etwa 10 Minuten vor'), 'Abweichung bei der Anmeldung nicht erkannt');
    $b->post('/uhrzeit/korrigieren', []);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/servername.json'), true);
    check(abs($req['delta'] + 600) <= 30, 'Anfrage bei der Anmeldung');
}

/** Code passt nicht (Uhr weit daneben): Auf der Code-Seite Abgleich mit dem Zeitserver und Eingabe von Hand anbieten (Wunsch des Nutzers 17.12.2026). */
function test_uhr_stellen_auf_der_code_seite(): void {
    $env = new Env();
    Server::$state = $env->dir . '/servername'; mkdir(Server::$state);
    Server::$unit = $env->dir . '/praxisherz-servername.path'; touch(Server::$unit);
    $env->user('anna', true, otp: true);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(!str_contains($b->get('/anmelden/code')->body, 'id="uhr-hilfe"'), 'Hilfe schon vor dem ersten Code');
    $r = $b->post('/anmelden/code', ['code' => '000000']);
    check(str_contains($r->body, 'id="uhr-hilfe"') && str_contains($r->body, 'action="/uhrzeit/abgleichen"') && str_contains($r->body, 'name="zeit"')
        && str_contains($r->body, 'sudo praxisherz-admin uhrzeit'), 'Hilfe zur Uhrzeit fehlt nach falschem Code');
    $r = $b->post('/uhrzeit/abgleichen', []);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/servername.json'), true);
    check($r->status === 200 && $req === ['aktion' => 'ntp'], 'Abgleich: ' . json_encode($req));
    unlink($env->dir . '/anfragen/servername.json');
    check($b->post('/uhrzeit/stellen', ['zeit' => 'morgen'])->status === 422, 'ungültige Zeit');
    $r = $b->post('/uhrzeit/stellen', ['zeit' => '2026-12-17T14:30']);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/servername.json'), true);
    check($r->status === 200 && $req['aktion'] === 'uhrzeit_setzen' && $req['ziel'] === strtotime('2026-12-17T14:30'), 'von Hand: ' . json_encode($req));
    check(str_contains(implode("\n", $env->audit->recent()), 'uhrzeit-von-hand'), 'nicht protokolliert');
    check($b->post('/uhrzeit/stellen', ['zeit' => '2026-12-17T14:35'])->status === 429, 'zweimal hintereinander von Hand');
    // Nach dem Stellen weiter nur mit Code
    check($b->get('/')->header('Location') === '/anmelden/code', 'Uhr stellen ersetzt den Code');
    // Fremde Herkunft
    check($b->post('/uhrzeit/abgleichen', [], ['origin' => 'https://evil.example'])->status === 403, 'fremde Herkunft');
    // Ohne Admin-Rolle (voll angemeldet): nicht erlaubt
    $env->user('carla');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $c->get('/konto');
    check($c->post('/uhrzeit/stellen', ['zeit' => '2026-12-17T14:30'])->status === 403, 'Konto ohne Admin-Rolle stellt die Uhr');
}

/** Die Uhr stellt nur ein Basis-Admin: Wer seine App selbst einrichtet, wählt den Code – und könnte sonst die Server-Uhr verschieben. */
/** Uhr stellen hebt keine Sperre gegen das Raten von Codes auf; ohne passenden Code geht es höchstens dreimal. */
function test_uhr_hebt_keine_sperre_auf(): void {
    $env = new Env();
    Server::$state = $env->dir . '/servername'; mkdir(Server::$state);
    Server::$unit = $env->dir . '/praxisherz-servername.path'; touch(Server::$unit);
    $env->user('anna', true, otp: true);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->post('/anmelden/code', ['code' => '000000']);
    $anfrage = $env->dir . '/anfragen/servername.json';
    for ($i = 1; $i <= 4; $i++) {
        $env->db->query('DELETE FROM settings WHERE key=?', ['uhr.von_hand']);
        $r = $b->post('/uhrzeit/stellen', ['zeit' => '2026-12-17T14:3' . $i]);
        check($i <= 3 ? $r->status === 200 && is_file($anfrage) : $r->status === 429 && !is_file($anfrage) && str_contains($r->body, 'praxisherz-admin uhrzeit'), "Versuch $i: " . $r->status . substr(strip_tags($r->body), 0, 300));
        if (is_file($anfrage)) unlink($anfrage);
    }
    $env->db->query("DELETE FROM settings WHERE key IN ('uhr.von_hand') OR key LIKE 'uhr.vor_code.%'");
    for ($i = 0; $i < 11; $i++) {
        $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
        $b->post('/anmelden/code', ['code' => '000000']);
    }
    $r = $b->post('/uhrzeit/stellen', ['zeit' => '2026-12-18T14:30']);
    check($r->status !== 200 && !is_file($anfrage), 'Uhr trotz Sperre gestellt: ' . $r->status);
}

/** Uhr zurückgestellt: eine gespeicherte Sperre dauert nie länger als die Höchstdauer. */
function test_sperre_nach_zurueckgestellter_uhr(): void {
    $env = new Env();
    $t = new Praxisherz\Core\Throttle($env->db, 'probe');
    $t->fail('x', 1, 900);
    $env->db->query("UPDATE settings SET value=json_set(value, '$.until', ?) WHERE key LIKE 'throttle:x:%'", [time() + 10 * 86400]);
    try { $t->check('x'); check(false, 'keine Sperre'); } catch (Praxisherz\Core\Problem $e) { check($e->getMessage() !== '', 'Meldung'); }
    $z = json_decode((string)$env->db->one("SELECT value FROM settings WHERE key LIKE 'throttle:x:%'")['value'], true);
    check($z['until'] <= time() + Praxisherz\Core\Throttle::HOECHSTENS, 'Sperre dauert nach dem Zurückstellen der Uhr Tage');
}

function test_uhr_stellt_nur_ein_admin(): void {
    $env = new Env();
    Server::$state = $env->dir . '/servername'; mkdir(Server::$state);
    Server::$unit = $env->dir . '/praxisherz-servername.path'; touch(Server::$unit);
    $env->user('carla');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $page = $b->get('/konto/otp');
    check(preg_match('#<code class="secret">([A-Z2-7 ]+)</code>#', $page->body, $m) === 1, 'Schlüssel nicht angezeigt');
    $r = $b->post('/konto/otp', ['code' => Totp::code(str_replace(' ', '', $m[1]), Totp::step(time() + 20 * 3600))]);
    check(!str_contains($r->body, 'Uhrzeit des Servers korrigieren') && str_contains($r->body, 'einen Admin bitten'), 'Angebot, die Uhr zu stellen, für ein Konto ohne Admin-Rolle');
    $fix = $b->post('/uhrzeit/korrigieren', []);
    check($fix->status === 403 && !is_file($env->dir . '/anfragen/servername.json'), 'Konto ohne Admin-Rolle hat die Uhr gestellt: ' . $fix->status);
    check(!str_contains(implode("\n", $env->audit->recent()), 'uhrzeit-korrigiert'), 'Korrektur protokolliert, obwohl abgelehnt');
}

/** Zweiter Faktor: Das richtige Passwort setzt den Fehlzähler nicht zurück; falsche Codes zählen je Konto über alle Anmeldungen. */
function test_zweiter_faktor_laesst_sich_nicht_durchprobieren(): void {
    $env = new Env();
    $env->user('anna', true, otp: true);
    $gesperrt = 0;
    for ($i = 0; $i < 14 && $gesperrt === 0; $i++) {
        $b = new Browser($env);
        $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
        if ($b->last->status !== 303) { $gesperrt = $i; break; }
        $b->follow();
        $r = $b->post('/anmelden/code', ['code' => '000000']);
        if ($r->status === 429 || str_contains($r->body, 'Zu viele Fehlversuche')) $gesperrt = $i;
    }
    check($gesperrt > 0 && $gesperrt <= 6, 'falsche Codes mit zwischendurch richtigem Passwort werden nicht gebremst (gesperrt nach ' . $gesperrt . ')');
    // Auch von einer anderen Adresse aus bleibt das Konto für Codes gesperrt, sobald die Grenze je Konto erreicht ist.
    $zaehler = new Praxisherz\Core\Throttle($env->db, 'otp-konto:' . $env->users->byLogin('anna')['id']);
    for ($i = 0; $i < Praxisherz\Core\Auth::OTP_KONTO_VERSUCHE; $i++) $zaehler->fail('otp', Praxisherz\Core\Auth::OTP_KONTO_VERSUCHE, 900);
    $env2 = clone $env;
    $env2->auth = new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, '192.0.2.77');
    try { $t = $env2->auth->login('anna', 'Wiesen-Blume-Fahrrad-7', false, 'test'); $env2->auth->otp($env2->auth->session($t['token'], 'otp'), '000000'); check(false, 'Code trotz Sperre des Kontos geprüft'); }
    catch (Praxisherz\Core\Problem $e) { check($e->http === 429, 'Sperre je Konto: ' . $e->getMessage()); }
}

/** „Passwort ändern“ ist gebremst wie die Anmeldung. */
function test_passwort_aendern_ist_gebremst(): void {
    $env = new Env();
    $env->user('carla');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->get('/konto');
    for ($i = 0; $i < 5; $i++) $b->post('/konto/passwort', ['current' => 'falsch-' . $i, 'password' => 'Neues-Passwort-Wiese-9', 'password2' => 'Neues-Passwort-Wiese-9']);
    $r = $b->post('/konto/passwort', ['current' => 'Wiesen-Blume-Fahrrad-7', 'password' => 'Neues-Passwort-Wiese-9', 'password2' => 'Neues-Passwort-Wiese-9']);
    check(str_contains($r->body, 'Zu viele Fehlversuche') && $env->users->verifyPassword($env->users->byLogin('carla'), 'Wiesen-Blume-Fahrrad-7'), 'Passwort nach fünf Fehlversuchen noch änderbar');
}

/** Admin-Rolle über eine Gruppe: Wer dadurch den zweiten Faktor braucht, wird abgemeldet (die offene Sitzung hatte keinen Code). */
function test_admin_rolle_ueber_gruppe_meldet_ab(): void {
    $env = new Env();
    $env->db->store('sicherheit.otp_pflicht', '1');
    [$carla] = $env->user('carla');
    [$b] = admin_browser($env);
    $b->post('/verwaltung/gruppen', ['aktion' => 'speichern', 'name' => 'Empfang', 'recht' => ['kasse:paid']]);
    $b->post('/verwaltung/benutzer/' . $carla, ['display' => 'Carla', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['Empfang'], 'recht' => ['kasse:paid']]);
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->get('/konto');
    check($c->get('/konto')->status === 200 && !$env->users->needsOtp($env->users->find($carla)), 'Carla ist angemeldet');
    $b->post('/verwaltung/gruppen', ['aktion' => 'speichern', 'name' => 'Empfang', 'modul_admin' => ['kasse'], 'recht' => ['kasse:paid']]);
    check($env->users->needsOtp($env->users->find($carla)), 'Gruppe gibt keine Admin-Rolle: ' . json_encode($env->users->access($carla)));
    check((int)$env->db->query('SELECT COUNT(*) FROM sessions WHERE user_id=?', [$carla])->fetchColumn() === 0, 'Sitzung bleibt trotz neuer Admin-Rolle ohne zweiten Faktor offen');
    check($b->get('/verwaltung/benutzer')->status === 200, 'die handelnde Admin wurde selbst abgemeldet');
    check(str_contains(implode("\n", $env->audit->recent()), 'sitzungen-beendet'), 'Abmelden nicht protokolliert');
}

function test_bremse_je_anschluss(): void {
    $n = [Praxisherz\Core\Throttle::class, 'normalize'];
    check($n('2001:db8:1:2::1') === $n('2001:db8:1:2:9::1') && $n('2001:db8:1:2::1') !== $n('2001:db8:1:3::1'), 'IPv6: ein /64 ist ein Absender');
    check($n('::ffff:192.0.2.7') === '192.0.2.7' && $n('192.0.2.7') === '192.0.2.7', 'verpackte IPv4-Adresse: nicht alle ein Absender');
}

run_tests();
