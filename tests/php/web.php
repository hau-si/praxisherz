<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Webinterface der Basis über simulierte Anfragen: Einrichtung, Anmeldung mit OTP und Passkey, Rechte, /_auth, Schutz.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Auth, Connections, PasswordPolicy, Totp};

function test_ersteinrichtung_ohne_app_mit_empfehlung(): void {
    // Vorgabe (Wunsch des Nutzers 17.12.2026): App für Admins dringend empfohlen und rot markiert, aber keine Pflicht.
    $env = new Env();
    $token = $env->users->setupToken(null);
    $b = new Browser($env);
    $b->post('/einrichten', ['t' => $token, 'login' => 'anna', 'display' => 'Anna Beispiel', 'password' => 'Wiesen-Blume-Fahrrad-7', 'password2' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/konto/otp?empfohlen=1&weiter=%2F', 'Empfehlung nicht gezeigt: ' . $b->last->header('Location'));
    $page = $b->get('/konto/otp?empfohlen=1&weiter=%2F');
    check($page->status === 200 && str_contains($page->body, 'id="otp-empfehlung"') && str_contains($page->body, 'Später einrichten') && str_contains($page->body, 'href="/"'), 'Empfehlungsseite');
    check($b->get('/')->status === 200 && str_contains($b->last->body, 'Anna Beispiel'), 'ohne App nicht angemeldet');
    check(str_contains($b->get('/konto')->body, 'dringend empfohlen'), 'Mein Konto ohne rote Markierung');
    $b->post('/bestaetigen', ['password' => 'Wiesen-Blume-Fahrrad-7', 'weiter' => '/verwaltung/benutzer']);
    check($b->last->header('Location') === '/verwaltung/benutzer', 'Bestätigung ohne App nicht möglich');
    check(str_contains($b->get('/verwaltung/benutzer')->body, '>App fehlt</span>'), 'Benutzerliste ohne rote Markierung');
    // Nach dem Einrichten verlangt die Anmeldung den Code.
    $page = $b->get('/konto/otp');
    preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $page->body, $m);
    $b->post('/konto/otp', ['code' => code_now(str_replace(' ', '', $m[1])), 'weiter' => '/']);
    check($b->last->status === 200 && str_contains($b->last->body, 'href="/"'), 'Einrichtung aus der Empfehlung');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($c->last->header('Location') === '/anmelden/code', 'mit App kein Code verlangt');
}

function test_ersteinrichtung_mit_link_und_otp(): void {
    $env = new Env();
    $env->db->store('sicherheit.otp_pflicht', '1');
    $token = $env->users->setupToken(null);
    $b = new Browser($env);
    check($b->get('/einrichten?t=' . $token)->status === 200, 'Einrichtungsseite fehlt');
    $b->post('/einrichten', ['t' => $token, 'login' => 'anna', 'display' => 'Anna Beispiel', 'password' => 'Kurz-1', 'password2' => 'Kurz-1']);
    check($b->last->status === 422 && str_contains($b->last->body, 'mindestens 10'), 'zu kurzes Passwort angenommen');
    $b->post('/einrichten', ['t' => $token, 'login' => 'anna', 'display' => 'Anna Beispiel', 'password' => 'Wiesen-Blume-Fahrrad-7', 'password2' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/konto/otp', 'Erster Admin nicht zur OTP-Einrichtung geschickt');
    // Ohne OTP ist nichts anderes erreichbar.
    check($b->get('/')->header('Location') === '/konto/otp', 'Startseite ohne OTP erreichbar');
    check($b->get('/verwaltung/benutzer')->header('Location') === '/konto/otp', 'Verwaltung ohne OTP erreichbar');
    $page = $b->get('/konto/otp');
    check(preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $page->body, $m) === 1, 'Schlüssel nicht angezeigt');
    $secret = str_replace(' ', '', $m[1]);
    $b->post('/konto/otp', ['code' => '000000']);
    check($b->last->status === 422, 'falscher Einrichtungscode angenommen');
    $b->get('/konto/otp');
    preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $b->last->body, $m);
    $secret = str_replace(' ', '', $m[1]);
    $r = $b->post('/konto/otp', ['code' => code_now($secret)]);
    check($r->status === 200 && substr_count($r->body, '<li><code>') === 10, 'Wiederherstellungscodes nicht angezeigt');
    check($b->get('/')->status === 200 && str_contains($b->last->body, 'Anna Beispiel'), 'nach Einrichtung nicht angemeldet');
    // Link ist verbraucht, und es gibt jetzt einen Admin.
    check($b->get('/einrichten?t=' . $token)->status === 404, 'Einrichtungslink zweimal nutzbar');
    problem(fn() => $env->users->setupToken(null), 409, 'zweiter Erst-Admin-Link möglich');
}

function test_anmelden_mit_code_und_wiederherstellungscode(): void {
    $env = new Env();
    [$id, $secret] = $env->user('anna', true, otp: true);
    $codes = $env->users->newRecoveryCodes($id);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'falsch-falsch-falsch']);
    check($b->last->status === 401 && $b->cookie === null, 'falsches Passwort angenommen');
    $b->post('/anmelden', ['login' => 'Anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/anmelden/code', 'Code-Schritt fehlt');
    check($b->get('/konto')->header('Location') === '/anmelden/code', 'Konto ohne Code erreichbar');
    check($b->get('/_auth/kasse')->status === 401, '/_auth ohne Code erfolgreich');
    $b->post('/anmelden/code', ['code' => $codes[0]]);
    check($b->last->header('Location') === '/', 'Wiederherstellungscode nicht angenommen');
    check($env->users->recoveryLeft($id) === 9, 'Wiederherstellungscode nicht verbraucht');
    // Derselbe Code ein zweites Mal: nein.
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $c->post('/anmelden/code', ['code' => $codes[0]]);
    check($c->last->status === 401, 'Wiederherstellungscode zweimal angenommen');
    $c->post('/anmelden/code', ['code' => code_now($secret)]);
    check($c->last->header('Location') === '/', 'gültiger Code nach Fehlversuch abgelehnt');
}

function test_otp_wiederverwendung_und_fehlversuche(): void {
    $env = new Env();
    [, $secret] = $env->user('anna', true, otp: true);
    $a = new Browser($env);
    $a->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $code = code_now($secret);
    $a->post('/anmelden/code', ['code' => $code]);
    $b = new Browser($env, '192.0.2.11');
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->post('/anmelden/code', ['code' => $code]);
    check($b->last->status === 401, 'OTP-Code zweimal angenommen');
    $c = new Browser($env, '192.0.2.12');
    $c->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    for ($i = 0; $i < Auth::OTP_TRIES; $i++) $c->post('/anmelden/code', ['code' => '123456']);
    check($c->cookie === null && $c->last->header('Location') === '/anmelden', 'Sitzung nach 5 falschen Codes nicht beendet');
}

function test_sperre_nach_fehlversuchen(): void {
    $env = new Env();
    $env->user('anna', true, otp: true);
    $b = new Browser($env, '192.0.2.20');
    for ($i = 0; $i < 5; $i++) $b->post('/anmelden', ['login' => 'anna', 'password' => 'falsch-falsch-' . $i]);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->status === 401 && str_contains($b->last->body, 'Zu viele'), 'keine Sperre nach 5 Fehlversuchen');
    $other = new Browser($env, '192.0.2.21');
    $other->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($other->last->header('Location') === '/anmelden/code', 'Sperre trifft auch andere Absender');
    check(str_contains(implode("\n", $env->audit->recent()), 'anmelden-fehlgeschlagen'), 'Fehlversuch nicht protokolliert');
    check(!str_contains(implode("\n", $env->audit->recent()), 'falsch-falsch'), 'Passwort im Protokoll');
}

/** Das eigene Passwort zwischendurch setzt nur den Zähler des Absenders zurück, nicht den des fremden Kontos. */
function test_eigene_anmeldung_loest_die_kontobremse_nicht(): void {
    $env = new Env();
    $env->user('anna');
    $env->user('bert');
    $b = new Browser($env, '192.0.2.20');
    for ($i = 0; $i < 12; $i++) {
        if ($i % 4 === 0) $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
        $r = (new Browser($env, '192.0.2.20'))->post('/anmelden', ['login' => 'Anna', 'password' => 'falsch-falsch-' . $i]);
        check($i >= Praxisherz\Core\Auth::PASSWORT_KONTO_VERSUCHE || !str_contains($r->body, 'Zu viele'), 'zu früh gesperrt: ' . $i);
    }
    $r = (new Browser($env, '192.0.2.20'))->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($r->status === 401 && str_contains($r->body, 'Zu viele'), 'fremdes Konto lässt sich mit eigenen Anmeldungen dazwischen weiter durchprobieren');
    check((new Browser($env, '192.0.2.21'))->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'])->status === 303, 'Person von einem anderen PC aus gesperrt');
}

function test_unbekanntes_konto_gleiche_meldung(): void {
    $env = new Env();
    $env->user('anna');
    $b = new Browser($env);
    $x = $b->post('/anmelden', ['login' => 'niemand', 'password' => 'Wiesen-Blume-Fahrrad-7'])->body;
    $y = $b->post('/anmelden', ['login' => 'anna', 'password' => 'falsch-falsch-falsch'])->body;
    check(str_contains($x, 'Anmeldename oder Passwort falsch') && str_contains($y, 'Anmeldename oder Passwort falsch'), 'Meldungen verraten gültige Konten');
    // Der Ersatz-Prüfwert für unbekannte Namen entsteht einmal und bleibt; die Prüfung jeder Anfrage rechnet keinen Passwort-Hash mehr.
    $ersatz = (string)$env->db->setting(Auth::ERSATZ);
    check(password_get_info($ersatz)['algo'] !== null, 'Ersatz-Prüfwert fehlt nach Anmeldung mit unbekanntem Namen');
    $b->post('/anmelden', ['login' => 'niemand-sonst', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($env->db->setting(Auth::ERSATZ) === $ersatz, 'Ersatz-Prüfwert bei jeder Anmeldung neu berechnet');
    $t = microtime(true);
    for ($i = 0; $i < 20; $i++) new Auth($env->db, $env->users, $env->audit, '192.0.2.10');
    check(microtime(true) - $t < 0.5, 'Anmeldeprüfung rechnet bei jeder Anfrage einen Passwort-Hash');
    $leer = new Env();
    (new Browser($leer))->get('/anmelden');
    check($leer->db->setting(Auth::ERSATZ) === null, 'Ersatz-Prüfwert ohne Anmeldeversuch berechnet');
}

function test_mitarbeiter_ohne_otp_und_rechte_je_modul(): void {
    $env = new Env();
    [$id] = $env->user('bert');
    $env->users->setAccess($id, 'kasse', false, ['paid']);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/', 'Mitarbeiter braucht kein OTP');
    $auth = $b->get('/_auth/kasse');
    check($auth->status === 204 && $auth->header('X-Praxisherz-Benutzer') === 'bert' && $auth->header('X-Praxisherz-Rolle') === 'mitarbeiter'
        && $auth->header('X-Praxisherz-Rechte') === 'paid', 'Weitergabe an Modul falsch');
    check(strlen((string)$auth->header('X-Praxisherz-Csrf')) === 64, 'Modul-CSRF fehlt');
    check(is_array(json_decode(rawurldecode((string)$auth->header('X-Praxisherz-Praxis')), true)), 'Praxisdaten fehlen in der Weitergabe');
    // Menü für die Seitenleiste in Modulseiten: schlank, ohne Sitzungs-CSRF, nur Module mit Zugang
    $menu = json_decode(rawurldecode((string)$auth->header('X-Praxisherz-Menue')), true);
    check(is_array($menu) && array_keys($menu['apps']) === ['/kasse/'] && $menu['login'] === 'bert' && $menu['admin'] === false, 'Menü für Modulseiten falsch');
    $k = new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => $auth->header('X-Praxisherz-Menue'), 'PRAXISHERZ_PRAXIS' => $auth->header('X-Praxisherz-Praxis'), 'PRAXISHERZ_BENUTZER' => 'bert', 'REQUEST_URI' => '/kasse/settings.php']);
    $seite = $k->rahmen('Kasse', '<p id="inhalt">Hallo</p>', ['roh' => true, 'kopf' => '<link rel="stylesheet" href="/kasse/assets/x.css">']);
    check(str_contains($seite, '<aside class="side">') && str_contains($seite, 'href="/kasse/" class="current"') && str_contains($seite, '<p id="inhalt">Hallo</p>') && str_contains($seite, '/kasse/assets/x.css')
        && !str_contains($seite, '/verwaltung/server') && !str_contains($seite, 'action="/abmelden"') && str_contains($seite, 'class="modul"'), 'Rahmen für Modulseiten falsch');
    check(str_contains($seite, 'href="/verwaltung/zeiten?ansicht=urlaube"') && !str_contains($seite, 'href="/verwaltung/zeiten"'), 'Modulseite ohne Recht: Menüpunkt „Urlaube“');
    $env->users->setBasisRechte($id, ['zeiten']);
    $mz = new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => $b->get('/_auth/kasse')->header('X-Praxisherz-Menue'), 'PRAXISHERZ_BENUTZER' => 'bert', 'REQUEST_URI' => '/kasse/']);
    check(str_contains($mz->rahmen('Kasse', '<p>x</p>', ['roh' => true]), 'href="/verwaltung/zeiten">'), 'Modulseite mit Recht: Öffnungszeiten in der Seitenleiste');
    $env->users->setBasisRechte($id, []);
    $start = $b->get('/')->body;
    check(str_contains($start, 'data-menu="anwendungen"') && !str_contains($start, '<span class="menu-title">Einstellungen</span>'), 'Anwendungen fehlen oder Einstellungen stehen doppelt in der Seitenleiste');
    check($b->get('/_auth/beispiel')->status === 403, 'Zugang zu nicht freigegebenem Modul');
    $env->users->setAccess($id, 'kasse', false, []);
    $env->db->store('erstadmin:kasse', (string)$id);
    $ra = $b->get('/_auth/kasse');
    check($ra->header('X-Praxisherz-Rolle') === 'admin' && $env->db->setting('erstadmin:kasse') === null, 'Installierender wird nicht Modul-Admin: ' . $ra->status . ' ' . $ra->header('X-Praxisherz-Rolle') . ' ' . var_export($env->db->setting('erstadmin:kasse'), true));
    check($b->get('/_auth/unbekannt')->status === 404, 'unbekanntes Modul nicht abgewiesen');
    check($b->get('/verwaltung/benutzer')->status === 403, 'Mitarbeiter in der Verwaltung');
    check(str_contains($b->get('/')->body, 'href="/kasse/"') && !str_contains($b->last->body, 'href="/beispiel/"'), 'Menü zeigt falsche Module');
}

function test_basis_admin_darf_in_modulen_alles(): void {
    $env = new Env();
    [$b, $id] = admin_browser($env);
    $r = $b->get('/_auth/kasse');
    check($r->status === 204 && $r->header('X-Praxisherz-Rolle') === 'admin', 'Basis-Admin ist nicht automatisch Modul-Admin');
    check($r->header('X-Praxisherz-Rechte') !== '' && count(explode(',', $r->header('X-Praxisherz-Rechte'))) === count($env->modules->rightIds('kasse')), 'Basis-Admin hat nicht alle Rechte');
    [$uid] = $env->user('bert');
    check($b->get('/_auth/kasse')->status === 204 && $env->users->access($uid) === [], 'Mitarbeiter ohne Zugang bekommt Zugang');
    // Seitenleiste in Modulen wie in der Basis: Admins bekommen Zähler und offene Punkte, zwischengespeichert; Mitarbeiter nichts davon
    $menu = json_decode(rawurldecode((string)$r->header('X-Praxisherz-Menue')), true);
    check(is_array($menu) && $menu['admin'] === true && isset($menu['zaehler']['updates'], $menu['zaehler']['einrichtung']) && is_array($menu['offen']) && is_array($menu['todo']), 'Menü der Module ohne Zähler für Admins');
    $env->db->fluechtig->schreiben('menue.hinweise', json_encode(['t' => time(), 'zaehler' => ['updates' => 2, 'module' => 1, 'sicherung' => 0, 'einrichtung' => 3], 'offen' => ['/kasse/']]));
    $menu = json_decode(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue')), true);
    check($menu['zaehler'] === ['updates' => 2, 'module' => 1, 'sicherung' => 0, 'einrichtung' => 3], 'Zähler nicht aus dem Zwischenspeicher');
    $k = new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => $b->last->header('X-Praxisherz-Menue'), 'PRAXISHERZ_BENUTZER' => 'admin', 'REQUEST_URI' => '/kasse/']);
    $seite = $k->rahmen('Kasse', '<p>x</p>', ['roh' => true]);
    check(str_contains($seite, 'class="badge" title="Neue Version verfügbar">2<') && str_contains($seite, 'class="logo-dot"'), 'Zähler fehlen in der Seitenleiste des Moduls');
}

function test_anzeigename_im_konto_aendern(): void {
    $env = new Env();
    [$b, $id] = admin_browser($env);
    $seite = $b->get('/konto')->body;
    check(str_contains($seite, 'action="/konto/name"') && str_contains($seite, '<details class="fold">') && str_contains($seite, 'class="name-edit"') && str_contains($seite, 'aria-label="Namen ändern"'), 'Konto: Namensfeld (Stift) oder Ausklappzeilen fehlen');
    $b->post('/konto/name', ['display' => "  Anna Beispiel\x01 "]);
    check($env->users->find($id)['display'] === 'Anna Beispiel' && str_contains($b->last->body, 'Name gespeichert.') && str_contains($b->last->body, 'value="Anna Beispiel"'), 'Anzeigename nicht gespeichert');
    $login = $env->users->find($id)['login'];
    check($login !== 'Anna Beispiel', 'Benutzername darf sich nicht ändern');
    $b->post('/konto/name', ['display' => str_repeat('a', 81)]);
    check($b->last->status === 422 && $env->users->find($id)['display'] === 'Anna Beispiel', 'Zu langer Name wird angenommen');
    $b->post('/konto/name', ['display' => '']);
    check($env->users->find($id)['display'] === '', 'Name lässt sich nicht leeren');
    $b->get('/konto');
    check(str_contains($b->last->body, 'Benutzername ' . $login), 'Benutzername wird nicht angezeigt');
}

function test_modul_admin_braucht_otp(): void {
    $env = new Env();
    $env->db->store('sicherheit.otp_pflicht', '1');
    [$id] = $env->user('bert');
    $env->users->setAccess($id, 'kasse', true, []);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/konto/otp', 'Modul-Admin ohne OTP angemeldet');
    check($b->get('/_auth/kasse')->status === 401, 'Modul-Admin ohne OTP an Modul weitergereicht');
}

function test_verwaltung_braucht_bestaetigung_und_csrf(): void {
    $env = new Env();
    [$b, , $secret] = admin_browser($env);
    check($b->get('/verwaltung/benutzer')->status === 200, 'Verwaltung direkt nach Anmeldung nicht erreichbar');
    $page = $b->get('/verwaltung/benutzer')->body;
    check(str_contains($page, 'Gruppen</h2>') && str_contains($page, 'Benutzer</h2>'), 'Benutzer und Gruppen nicht auf einer Seite');
    // Entwurf C: Benutzerliste, Gruppen als Kacheln darunter, „Benutzer anlegen“ und „Gruppe hinzufügen“ oben rechts.
    check(str_contains($page, 'class="benutzer-zeile" href="/verwaltung/benutzer/') && str_contains($page, 'class="card gruppen-kachel" href="/verwaltung/gruppen?name=MFA"')
        && str_contains($page, 'class="ib haupt" href="/verwaltung/benutzer/neu"') && str_contains($page, 'class="ib haupt" href="/verwaltung/gruppen?neu=1"'), 'Benutzer und Gruppen: Liste, Kacheln oder das runde „+“ fehlen');
    $g1 = $b->get('/verwaltung/gruppen?name=MFA')->body;
    check(str_contains($g1, ' MFA</h2>') && !str_contains($g1, ' Arzt</h2>') && !str_contains($g1, 'Neue Gruppe</h2>'), 'Einzelne Gruppe');
    $g2 = $b->get('/verwaltung/gruppen?neu=1')->body;
    check(str_contains($g2, 'Neue Gruppe</h2>') && !str_contains($g2, ' MFA</h2>'), 'Gruppe hinzufügen');
    check(str_contains($b->get('/verwaltung/praxis?bereich=konto')->body, 'Kontodaten für Überweisungen'), 'Seite Praxis fehlt');
    check(str_contains($b->get('/verwaltung/praxis')->body, 'href="/verwaltung/praxis?bereich=konto"') && str_contains($b->get('/verwaltung/praxis')->body, 'href="/verwaltung/praxis" aria-current="page"'), 'Praxis: Reiter fehlen');
    check($b->post('/verwaltung/praxis', ['aktion' => 'konto', 'holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 52'])->status === 422, 'falsche IBAN angenommen');
    check($b->post('/verwaltung/praxis', ['aktion' => 'konto', 'holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51'])->status === 200 && str_contains($b->get('/verwaltung/praxis?bereich=konto')->body, 'DE02 1203 0000 0000 2020 51'), 'Kontodaten nicht gespeichert');
    check($b->post('/verwaltung/praxis', ['aktion' => 'steuer', 'tax_id' => '12/345/67890', 'small_business' => '1'])->status === 200 && str_contains($b->get('/verwaltung/praxis?bereich=steuer')->body, '12/345/67890'), 'Steuerangaben nicht gespeichert');
    check(Connections::phone('0151 123 456 78') === '+4915112345678' && Connections::phone('0049 151 12345678') === '+4915112345678' && Connections::phone('+43 660 1234567') === '+436601234567', 'Handynummer nicht normalisiert');
    foreach (['030 1234567', '030 123456', '+49 30 1234567'] as $fest) { try { Connections::phone($fest); check(false, 'Festnetznummer als Handynummer angenommen'); } catch (\Praxisherz\Core\Problem $e) { } }
    check(Connections::mobil('+4915112345678') && Connections::mobil('+436601234567') && !Connections::mobil('+49301234567') && !Connections::mobil('015112345678'), 'Prüfung der Handynummer falsch');
    try { Connections::phone('12345'); check(false, 'zu kurze Nummer angenommen'); } catch (\Praxisherz\Core\Problem $e) { }
    $fake = ['token_hash' => 'sms-test'];
    $code = $env->auth->smsCodeIssue($fake);
    check(preg_match('/^\d{6}$/D', $code) === 1, 'SMS-Code ohne 6 Ziffern');
    try { $env->auth->smsCodeIssue($fake); check(false, 'zweiter Code binnen einer Minute'); } catch (\Praxisherz\Core\Problem $e) { }
    check(str_contains($b->get('/verwaltung/benutzer')->body, 'Neu starten</span></a>'), 'Neustart nicht im Menü');
    check(str_contains($b->get('/verwaltung/neustart?art=server')->body, 'Server jetzt neu starten'), 'Neustart-Seite fehlt');
    check(str_contains($b->post('/verwaltung/neustart', ['art' => 'dienste'])->body, 'nicht eingerichtet'), 'Neustart ohne Dienst nicht abgelehnt');
    \Praxisherz\Core\Web::$restartUnit = __FILE__;
    check($b->post('/verwaltung/neustart', ['art' => 'wasanderes'])->status === 422, 'unbekannte Art angenommen');
    check($b->post('/verwaltung/neustart', ['art' => 'dienste'])->status === 200 && is_file($env->dir . '/anfragen/neustart.json'), 'Neustart-Anfrage nicht geschrieben');
    check(str_contains(implode("\n", $env->audit->recent()), 'neustart dienste'), 'Neustart nicht protokolliert');
    unlink($env->dir . '/anfragen/neustart.json');
    // Update-Seite: jede Karte muss geschlossen sein (ein h2 im Update-Kasten zerriss früher den Aufbau und schob die Seitenleiste weg).
    $upd = $b->get('/verwaltung/updates')->body;
    check(substr_count($upd, '<div') === substr_count($upd, '</div') && substr_count($upd, '<section') === substr_count($upd, '</section'), 'Updates-Seite: ungleich viele öffnende und schließende Tags');
    $home = $b->get('/')->body;
    check(str_contains($home, 'todo-dot'), 'Keine Markierung für offene Schritte im Menü');
    // Offene Punkte (Entwurf A mit Zahl): Zahl in der Seitenleiste, Kasten auf der Seite mit Erklärung und „Erledigt“ an Ort und Stelle.
    check(preg_match('#<span class="todo-dot todo-zahl" title="\\d+ Punkte? noch offen[^"]*">\\d+</span>#', $home) === 1, 'Seitenleiste: Anzahl offener Punkte fehlt');
    $ap = $b->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($ap, 'class="offen-kasten"') && str_contains($ap, 'Auf dieser Seite noch offen (') && str_contains($ap, 'name="punkt" value="name"') && str_contains($ap, 'name="zurueck" value="/hilfe/arbeitsplatz"')
        && str_contains($ap, 'href="/hilfe/arbeitsplatz#name">Zeigen</a>'), 'Kasten „Auf dieser Seite noch offen“ fehlt oder ohne Erledigt/Zeigen');
    $r = $b->post('/verwaltung/einrichtung', ['aktion' => 'bestaetigen', 'punkt' => 'name', 'erledigt' => '1', 'zurueck' => '/hilfe/arbeitsplatz']);
    check($r->header('Location') === '/hilfe/arbeitsplatz' && !str_contains($b->get('/hilfe/arbeitsplatz')->body, 'name="punkt" value="name"'), 'Erledigt im Kasten: zurück auf die Seite, Punkt verschwindet');
    check($b->post('/verwaltung/einrichtung', ['aktion' => 'bestaetigen', 'punkt' => 'name', 'erledigt' => '0', 'zurueck' => 'https://example.org/'])->header('Location') === '/verwaltung/einrichtung', 'Fremdes Rücksprungziel abgelehnt');
    check(!str_contains($b->get('/verwaltung/einrichtung')->body, 'offen-kasten'), 'Kein Kasten auf der Einrichtungsseite selbst');
    check(str_contains($b->get('/verwaltung/drucker')->body, '<summary><h2>Drucker suchen</h2></summary>') || !str_contains($b->get('/verwaltung/drucker')->body, 'Drucker suchen'), 'Drucker suchen nicht eingeklappt');
    // Solange „Ihr Start“ dasteht, gibt es keine zweite Karte zur Einrichtung.
    check(str_contains($home, 'id="erste-schritte"') && !str_contains($home, 'setup-card'), 'Einrichtung steht nicht doppelt auf der Startseite');
    $b->post('/erste-schritte/ausblenden', []);
    $home = $b->get('/')->body;
    check(str_contains($home, 'setup-card') && str_contains($home, 'nötigen Schritten erledigt') && str_contains($home, 'Offene Punkte</span>'), 'Einrichtungskarte auf der Startseite oder „Offene Punkte“ in der Leiste fehlt');
    check(str_contains($home, '<svg class="ico"'), 'Menüsymbole fehlen');
    $setup = $b->get('/verwaltung/einrichtung')->body;
    // Oben Nötiges, dann Freiwilliges, Erledigtes zugeklappt; keine Legende, keine Marke „optional“ an jeder Zeile.
    check(strpos($setup, 'id="noetig"') < strpos($setup, 'Servername festgelegt') && strpos($setup, 'Servername festgelegt') < strpos($setup, 'id="freiwillig"') && strpos($setup, 'id="freiwillig"') < strpos($setup, 'Mindestens zwei Admins')
        && strpos($setup, 'Mindestens zwei Admins') < strpos($setup, '<details class="card group klappkarte" id="erledigt" data-wandert>') && !str_contains($setup, 'class="legend"') && !str_contains($setup, '>optional</span>'), 'Einrichtung: Reihenfolge nötig, freiwillig, erledigt');
    // Update-Seite: Status als Symbol in einer einzigen Karte; roter Punkt am Logo; Einrichtungspunkte ignorieren.
    check(str_contains($home, 'logo-dot'), 'Roter Punkt am Logo fehlt bei offener Einrichtung');
    check(preg_match('/name="aktion" value="ignorieren"><input type="hidden" name="punkt" value="([0-9a-f]{12})"/', $setup, $mi) === 1, 'Ignorieren-Knopf fehlt');
    $openBefore = $b->get('/')->body; preg_match('/(\\d+) von (\\d+) nötigen/', $openBefore, $c0);
    $b->post('/verwaltung/einrichtung', ['aktion' => 'ignorieren', 'punkt' => $mi[1], 'an' => '1']);
    preg_match('/(\\d+) von (\\d+) nötigen/', $b->get('/')->body, $c1);
    check($c1[2] === (string)((int)$c0[2] - 1), 'Ignorierter Punkt zählt weiter als nötig');
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'Wieder beachten'), '„Wieder beachten“ fehlt');
    $b->post('/verwaltung/einrichtung', ['aktion' => 'ignorieren', 'punkt' => $mi[1], 'an' => '0']);
    preg_match('/(\\d+) von (\\d+) nötigen/', $b->get('/')->body, $c2);
    check($c2[2] === $c0[2], 'Wieder beachten wirkt nicht');
    $prax = $b->get('/verwaltung/praxis')->body . $b->get('/verwaltung/praxis?bereich=konto')->body;
    check(str_contains($prax, 'class="h-ico"') && str_contains($prax, 'Name und Anschrift <span class="tag opt">Anschrift fehlt</span>') && str_contains($prax, 'Kontodaten für Überweisungen <span class="tag ok">✓ ausgefüllt</span>'), 'Praxis und Daten: Symbole oder Statusschilder fehlen');
    check(str_contains($b->get('/konto')->body, 'Authenticator-App</h2><span class="tag ok fold-status">eingerichtet</span>'), 'Konto: Statusschild der Authenticator-App fehlt');
    // Sicherheit (Entwurf A): Reiter Firewall | Zugang | Passwörter | Protokoll, je Reiter ein Bereich.
    // Ohne Angabe öffnet sich der erste Punkt der Liste, „Schutz prüfen“.
    check(preg_match('#<a href="/verwaltung/sicherheit" aria-current="page"[^>]*>.*?<span>Schutz prüfen</span>#s', $b->get('/verwaltung/sicherheit')->body) === 1, 'Sicherheit: „Schutz prüfen“ zuerst');
    $page = $b->get('/verwaltung/sicherheit?bereich=firewall')->body;
    check(str_contains($page, 'class="einst-nav"') && str_contains($page, 'href="/verwaltung/sicherheit?bereich=firewall" aria-current="page"') && str_contains($page, 'href="/verwaltung/sicherheit?bereich=zugang"')
        && str_contains($page, 'href="/verwaltung/sicherheit?bereich=passwoerter"') && str_contains($page, 'href="/verwaltung/sicherheit?bereich=protokoll"') && str_contains($page, 'Firewall <span class="tag'), 'Sicherheit: Reiter oder Firewall fehlen');
    // Sieben Bereiche als Liste links (wie in den Einstellungen der Module): jeder mit Symbol und ein Klick entfernt
    preg_match('#<nav class="einst-nav" aria-label="Sicherheit">(.*?)</nav>#s', $page, $leiste);
    check(substr_count($leiste[1] ?? '', '<a href="/verwaltung/sicherheit') === 8 && substr_count($leiste[1], '<svg') === 8, 'Sicherheit: Bereiche links mit Symbolen');
    check(str_contains($b->get('/verwaltung/sicherheit?bereich=zugang')->body, 'name="idle_einheit"') && str_contains($b->get('/verwaltung/sicherheit?bereich=protokoll')->body, 'class="log"'), 'Sicherheit: Zugang oder Protokoll fehlen');
    $page = $b->get('/verwaltung/sicherheit?bereich=passwoerter')->body;
    check(str_contains($page, 'id="passwoerter"') && str_contains($page, 'name="staerke"') && str_contains($page, 'Mindestlänge'), 'Sicherheit: Abschnitt Passwörter fehlt');
    check($b->post('/verwaltung/passwortregeln', ['min' => '4', 'klassen' => '1', 'staerke' => '0'])->status === 422, 'Mindestlänge 4 angenommen');
    $pr = $b->post('/verwaltung/passwortregeln', ['min' => '6', 'klassen' => '1', 'staerke' => '0']);
    check($pr->status === 200 && str_contains($pr->body, 'Warnung:') && str_contains($pr->body, '<span>Passwörter</span><span class="einst-pkt gelb"'), 'Zu lockere Regeln ohne Warnung');
    check($b->post('/verwaltung/passwortregeln', ['min' => '14', 'klassen' => '2', 'staerke' => '2', 'schwach' => '1', 'login' => '1'])->status === 200 && PasswordPolicy::load($env->db)['min'] === 14, 'Passwortregeln nicht gespeichert');
    check(str_contains($b->get('/konto')->body, 'data-staerke="1"') && str_contains($b->get('/konto')->body, 'data-min="14"'), 'Konto: Stärkebalken fehlt');
    check($b->post('/verwaltung/passwortregeln', ['min' => '10', 'klassen' => '1', 'staerke' => '0', 'schwach' => '1', 'login' => '1'])->status === 200, 'Regeln zurücksetzen');
    check($b->post('/verwaltung/zugang', ['idle' => '2', 'idle_einheit' => 'd', 'max' => '3', 'max_einheit' => 'd'])->status === 200 && $env->auth->idleSeconds() === 172800, 'Zugang in Tagen nicht gespeichert');
    check($b->post('/verwaltung/zugang', ['idle' => '400', 'idle_einheit' => 'd', 'max' => '400', 'max_einheit' => 'd'])->status === 422, 'mehr als ein Jahr angenommen');
    check($b->post('/verwaltung/zugang', ['idle' => '365', 'idle_einheit' => 'd', 'max' => '365', 'max_einheit' => 'd'])->status === 200, 'ein Jahr abgelehnt');
    $env->db->query('UPDATE sessions SET confirmed_at=?', [time() - Auth::CONFIRM_SECONDS - 1]);
    check(str_starts_with((string)$b->get('/verwaltung/benutzer')->header('Location'), '/bestaetigen'), 'Verwaltung ohne erneute Bestätigung');
    $b->get('/bestaetigen?weiter=/verwaltung/benutzer');
    $b->post('/bestaetigen', ['password' => 'Wiesen-Blume-Fahrrad-7', 'code' => '000000', 'weiter' => '/verwaltung/benutzer']);
    check($b->last->status === 403, 'Bestätigung mit falschem Code');
    $b->post('/bestaetigen', ['password' => 'Wiesen-Blume-Fahrrad-7', 'code' => code_now($secret, 1), 'weiter' => '/verwaltung/benutzer']);
    check($b->last->header('Location') === '/verwaltung/benutzer', 'Bestätigung nicht angenommen: ' . $b->last->status);
    $b->get('/verwaltung/benutzer/neu');
    $r = $b->req('POST', '/verwaltung/benutzer', ['login' => 'carla', 'csrf' => 'falsch']);
    check($r->status === 403 && !$env->users->byLogin('carla'), 'Anlegen ohne gültige CSRF-Marke');
}

function test_rollen_matrix_speichern(): void {
    $env = new Env();
    [$b] = admin_browser($env);
    $b->get('/verwaltung/benutzer/neu');   // die Sitzungsmarke steht im Formular (die Seitenleiste hat kein Abmelden-Formular mehr)
    $b->post('/verwaltung/benutzer', ['login' => 'dora', 'display' => 'Dora']);
    $id = (int)$env->users->byLogin('dora')['id'];
    // Rolle MFA, aber „paid“ einzeln abgewählt und „catalog“ einzeln dazu
    $b->post('/verwaltung/benutzer/' . $id, ['display' => 'Dora', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['MFA'], 'recht' => ['core:zeiten', 'core:patienten', 'core:recall', 'core:hausbesuche', 'core:texte', 'kasse:catalog']]);
    check($env->users->roles($id) === ['MFA'], 'Rolle nicht gespeichert');
    check($env->users->overrides($id) === ['kasse:catalog' => true, 'kasse:paid' => false], 'Einzeländerungen falsch: ' . json_encode($env->users->overrides($id)));
    $b->get('/verwaltung/benutzer/' . $id);
    check(str_contains($b->last->body, 'class="matrix"') && str_contains($b->last->body, 'recht abw') && str_contains($b->last->body, 'data-rolle checked'), 'Matrix zeigt Rolle/Abweichung nicht');
    // Durchsicht vom 19.12.2026 (Punkte 8 und 9): Reiter Benutzer | Gruppen auch beim einzelnen Benutzer, Rechte je Modul einklappbar mit Zähler
    // (offen, wo etwas von der Rolle abweicht), Speichern oben und unten, Formular in zwei Spalten.
    $seite = $b->last->body;
    check(str_contains($seite, 'href="/verwaltung/gruppen"') && preg_match('#<details class="fold rechte-modul" id="rechte-kasse" open><summary><h3>Kasse <span class="tag ok">\d+ von \d+</span> <span class="tag warn">2 einzeln geändert</span>#', $seite) === 1
        && preg_match('#<details class="fold rechte-modul" id="rechte-core"><summary><h3>Praxisherz \(Basis\) <span class="tag ok">5 von \d+</span></h3>#', $seite) === 1
        && substr_count($seite, '<button>Speichern</button>') === 1 && str_contains($seite, '<button class="secondary">Speichern</button>') && str_contains($seite, 'class="box wide"') && str_contains($seite, '<div class="form-zwei">'), 'Benutzer bearbeiten: Reiter, Aufklappbereiche mit Zähler, zweimal Speichern, nur eines grün');
    $neu = $b->get('/verwaltung/benutzer/neu')->body;
    check(str_contains($neu, 'href="/verwaltung/gruppen"') && str_contains($neu, '<div class="form-zwei">') && str_contains($neu, 'hilfe-knopf'), 'Benutzer anlegen: Reiter, zwei Spalten, Erklärung hinter „?“');
    // Punkte 1 und 5–7: Praxisdaten in zwei Spalten ohne losen Satz; Server: rote Knöpfe fragen nach, Erklärung hinter „?“
    foreach (['konto', 'steuer'] as $bereich) {
        $pd = $b->get('/verwaltung/praxis?bereich=' . $bereich)->body;
        check(str_contains($pd, '<div class="kartenkopf">') && str_contains($pd, '<div class="form-zwei">') && !str_contains($pd, 'Diese Angaben gelten für alle Module (Rechnungen'), "Praxisdaten $bereich: zwei Spalten, Erklärung hinter „?“");
    }
    $ns = $b->get('/verwaltung/server?bereich=neustart')->body;
    check(str_contains($ns, 'data-loeschen="Dienste neu starten?"') && str_contains($ns, 'data-loeschen="Server neu starten?"'), 'Neustart fragt nach');
    $sn = $b->get('/verwaltung/server')->body;
    check(preg_match('#<p class="muted hilfe-zeile">Unter diesem Namen[^<]*<strong>[^<]*</strong>\. ?<[a-z]+[^>]*hilfe-knopf#', $sn) === 1, 'Servername: Erklärung hinter „?“');
    $b->get('/verwaltung/benutzer');
    check(str_contains($b->last->body, 'title="MFA"'), 'Rollen-Symbol fehlt in der Benutzerliste');
    $b->post('/verwaltung/benutzer/' . $id, ['display' => 'Dora', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['Gibtesnicht']]);
    check($b->last->status === 422, 'unbekannte Rolle angenommen');
}

function test_benutzer_anlegen_rechte_und_link(): void {
    $env = new Env();
    [$b] = admin_browser($env);
    $b->get('/verwaltung/benutzer/neu');
    $r = $b->post('/verwaltung/benutzer', ['login' => 'carla', 'display' => 'Carla']);
    check(preg_match('#/einrichten\?t=([A-Za-z0-9_-]{43})#', $r->body, $m) === 1, 'Einrichtungslink nicht angezeigt');
    $carla = $env->users->byLogin('carla');
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'recht' => ['kasse:paid', 'kasse:catalog', 'beispiel:ansehen']]);
    check($env->users->access((int)$carla['id']) === ['beispiel' => ['admin' => false, 'rights' => ['ansehen']], 'kasse' => ['admin' => false, 'rights' => ['paid', 'catalog']]],
        'Rechte nicht gespeichert: ' . json_encode($env->users->access((int)$carla['id'])));
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'recht' => ['kasse:loeschen']]);
    check($b->last->status === 422, 'unbekanntes Recht angenommen');
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'recht' => ['fremd:x']]);
    check($b->last->status === 422, 'unbekanntes Modul angenommen');
    // Gruppen: Vorgaben Admin/Arzt/MFA, Anwenden beim Speichern, eigene Änderung
    $b->get('/verwaltung/gruppen');
    check($b->last->status === 200 && str_contains($b->last->body, ' MFA</h2>') && str_contains($b->last->body, ' Arzt</h2>') && str_contains($b->last->body, ' Admin</h2>'), 'Vorgabe-Gruppen fehlen');
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['Arzt'], 'recht' => (new Praxisherz\Core\Groups($env->db, $env->modules))->get('Arzt')['rechte']]);
    $acc = $env->users->access((int)$carla['id']);
    check($acc['kasse']['admin'] === false && $acc['kasse']['rights'] === ['paid', 'catalog'] && $acc['beispiel']['rights'] === ['ansehen', 'bearbeiten'], 'Gruppe Arzt nicht angewendet: ' . json_encode($acc));
    $b->post('/verwaltung/gruppen', ['aktion' => 'speichern', 'name' => 'Empfang', 'recht' => ['kasse:paid']]);
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['Empfang'], 'recht' => ['kasse:paid']]);
    check(array_keys($env->users->access((int)$carla['id'])) === ['kasse'] && $env->users->access((int)$carla['id'])['kasse']['rights'] === ['paid'], 'eigene Gruppe nicht angewendet');
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['Gibtsnicht']]);
    check($b->last->status === 422, 'unbekannte Gruppe angenommen');
    $b->post('/verwaltung/gruppen', ['aktion' => 'speichern', 'name' => '<b>x</b>']);
    check($b->last->status === 422, 'ungültiger Gruppenname angenommen');
    $b->post('/verwaltung/gruppen', ['aktion' => 'zuruecksetzen', 'name' => 'Empfang']);
    $b->post('/verwaltung/benutzer/' . $carla['id'], ['display' => 'Carla', 'active' => '1', 'recht' => ['kasse:paid', 'kasse:catalog', 'beispiel:ansehen']]);
    // Carla richtet ihr Passwort über den Link ein.
    $c = new Browser($env, '192.0.2.30');
    $c->post('/einrichten', ['t' => $m[1], 'password' => 'Sonnen-Uhr-Garten-3', 'password2' => 'Sonnen-Uhr-Garten-3']);
    check($c->last->header('Location') === '/', 'Mitarbeiterin nach Einrichtung nicht angemeldet');
    check(str_contains(implode("\n", $env->audit->recent()), 'benutzer-geaendert carla'), 'Rechteänderung nicht protokolliert');
}

function test_admin_konten_nur_an_der_konsole_zuruecksetzen(): void {
    $env = new Env();
    [$b] = admin_browser($env);
    [$bert] = $env->user('bert', true, otp: true);
    $b->get('/verwaltung/benutzer/' . $bert);
    check(!str_contains($b->last->body, '/link"'), 'Link-Knopf für Admin-Konto angeboten');
    check($b->post('/verwaltung/benutzer/' . $bert . '/link')->status === 403, 'Admin-Konto über das Webinterface zurückgesetzt');
}

function test_letzter_admin_und_eigenes_konto(): void {
    $env = new Env();
    [$b, $id] = admin_browser($env);
    $b->get('/verwaltung/benutzer/' . $id);
    $b->post('/verwaltung/benutzer/' . $id, ['display' => 'Anna']);   // ohne admin/active: bleibt trotzdem Admin
    $me = $env->users->find($id);
    check((int)$me['admin'] === 1 && (int)$me['active'] === 1, 'eigenes Konto entmachtet');
    check($b->post('/verwaltung/benutzer/' . $id . '/loeschen')->status === 409, 'eigenes Konto gelöscht');
    problem(fn() => $env->users->delete($id), 409, 'letzter Admin löschbar');
    problem(fn() => $env->users->update($id, 'Anna', false, true), 409, 'letztem Admin die Rolle entzogen');
}

function test_herkunft_und_servername(): void {
    $env = new Env();
    $env->user('anna');
    $b = new Browser($env);
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => 'https://evil.example'])->status === 403, 'fremde Herkunft angenommen');
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => null])->status === 403, 'POST ohne Herkunft angenommen');
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => 'null'])->status === 403, 'Origin null ohne Sec-Fetch-Site angenommen');
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => 'null', 'sec-fetch-site' => 'cross-site'])->status === 403, 'Origin null von fremder Seite angenommen');
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => 'null', 'sec-fetch-site' => 'same-origin'])->status === 303, 'Origin null bei gleicher Seite abgelehnt (Browser nach Weiterleitung)');
    check($b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7'], ['origin' => null, 'sec-fetch-site' => 'same-origin'])->status === 303, 'Sec-Fetch-Site same-origin abgelehnt');
    check($b->get('/anmelden', ['host' => 'evil.example'])->status === 421, 'fremder Servername angenommen');
    $ip = new Browser($env); $ip->host = '192.0.2.5';
    check($ip->get('/anmelden')->status === 200, 'Zugriff über die IP-Adresse aus der Konfiguration gesperrt');
}

function test_weiterleitung_nur_auf_eigene_pfade(): void {
    $env = new Env();
    $env->user('bert');
    foreach (['https://evil.example/', '//evil.example', '/\\evil.example', '/_auth/kasse', '/../x', 'javascript:alert(1)'] as $bad) {
        $b = new Browser($env);
        $b->req('POST', '/anmelden?weiter=' . rawurlencode($bad), ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
        check($b->last->header('Location') === '/', "Weiterleitung auf $bad");
    }
    $b = new Browser($env);
    $b->req('POST', '/anmelden?weiter=' . rawurlencode('/kasse/liste'), ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/kasse/liste', 'eigener Pfad nicht übernommen');
    // nach Abmeldung wegen Untätigkeit wieder an derselben Stelle (Bereich, Anliegen)
    $b = new Browser($env);
    $b->req('POST', '/anmelden?weiter=' . rawurlencode('/telefon/?bereich=neu&id=20261211_080000_a1'), ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->last->header('Location') === '/telefon/?bereich=neu&id=20261211_080000_a1', 'Abfrage hinter dem Pfad nicht übernommen');
    foreach (['/x?a=<b>', '/x?a="b', '/x?a=1#"b', '/x?a=1#a#b', '/x??a'] as $bad) {
        $b = new Browser($env);
        $b->req('POST', '/anmelden?weiter=' . rawurlencode($bad), ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
        check($b->last->header('Location') === '/', "Weiterleitung auf $bad");
    }
}

function test_schutz_kopfzeilen_und_cookie(): void {
    $env = new Env();
    $env->user('bert');
    $b = new Browser($env);
    $r = $b->get('/anmelden');
    check(str_contains((string)$r->header('Content-Security-Policy'), "frame-ancestors 'none'") && $r->header('Cache-Control') === 'no-store'
        && $r->header('X-Content-Type-Options') === 'nosniff', 'Schutz-Kopfzeilen fehlen');
    $r = $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $cookie = (string)$r->header('Set-Cookie');
    check(str_contains($cookie, 'Secure') && str_contains($cookie, 'HttpOnly') && str_contains($cookie, 'SameSite=Strict') && !str_contains($cookie, 'Max-Age'), 'Cookie unsicher: ' . $cookie);
    $r = (new Browser($env))->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7', 'remember' => '1']);
    check(str_contains((string)$r->header('Set-Cookie'), 'Max-Age=15811200'), 'gemerktes Gerät ohne Laufzeit');
}

function test_gemerktes_geraet_nur_aus_dem_netz(): void {
    $env = new Env();
    $env->user('bert');
    $b = new Browser($env, '192.0.2.40');
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7', 'remember' => '1']);
    check($b->get('/')->status === 200, 'gemerktes Gerät nicht angemeldet');
    $b->ip = '198.51.100.7';
    check($b->get('/')->status === 303, 'gemerktes Cookie aus fremdem Netz gültig');
    $b->ip = '192.0.2.99';
    check($b->get('/')->status === 200, 'gleiches /24-Netz abgelehnt');
}

function test_sitzung_laeuft_ab(): void {
    $env = new Env();
    $env->user('bert');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $env->db->query('UPDATE sessions SET expires_at=?', [time() - 1]);
    check($b->get('/')->status === 303, 'abgelaufene Sitzung gültig');
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $env->db->query('UPDATE sessions SET created_at=?', [time() - 13 * 3600]);
    check($b->get('/')->status === 303, 'Höchstdauer überschritten, Sitzung gültig');
}

/** Die gleitende Verlängerung schreibt nicht bei jeder Anfrage, verlängert aber weiter. */
function test_sitzung_schreibt_selten(): void {
    $env = new Env();
    $env->user('bert');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->get('/');
    $ende = (int)$env->db->one('SELECT expires_at FROM sessions')['expires_at'];
    $env->db->query('UPDATE sessions SET expires_at=?', [$ende - 5]);
    $b->get('/');
    check((int)$env->db->one('SELECT expires_at FROM sessions')['expires_at'] === $ende - 5, 'schreibt wegen weniger Sekunden');
    $env->db->query('UPDATE sessions SET expires_at=?', [$ende - 120]);
    $b->get('/');
    check((int)$env->db->one('SELECT expires_at FROM sessions')['expires_at'] >= $ende, 'Sitzung nicht verlängert');
}

function test_neuer_sitzungsschluessel_nach_code(): void {
    $env = new Env();
    [, $secret] = $env->user('anna', true, otp: true);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $before = $b->cookie;
    $b->post('/anmelden/code', ['code' => code_now($secret)]);
    check($b->cookie !== null && $b->cookie !== $before, 'Sitzungsschlüssel nach Code nicht erneuert');
    $old = new Browser($env); $old->cookie = $before;
    check($old->get('/')->status === 303, 'alter Schlüssel nach Code noch gültig');
}

function test_passwort_aendern_meldet_andere_geraete_ab(): void {
    $env = new Env();
    $env->user('bert');
    $a = new Browser($env); $a->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']); $a->get('/konto');
    $c = new Browser($env, '192.0.2.50'); $c->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $a->post('/konto/passwort', ['current' => 'falsch-falsch-falsch', 'password' => 'Sonnen-Uhr-Garten-3', 'password2' => 'Sonnen-Uhr-Garten-3']);
    check($a->last->status === 422, 'falsches bisheriges Passwort angenommen');
    $a->post('/konto/passwort', ['current' => 'Wiesen-Blume-Fahrrad-7', 'password' => 'Sonnen-Uhr-Garten-3', 'password2' => 'Sonnen-Uhr-Garten-3']);
    check($a->last->status === 200 && $a->get('/')->status === 200, 'eigene Sitzung nach Passwortwechsel weg');
    check($c->get('/')->status === 303, 'anderes Gerät nach Passwortwechsel noch angemeldet');
}

function test_passkey_anmelden_ersetzt_passwort_und_code(): void {
    $env = new Env();
    [$b, $id] = admin_browser($env);
    $b->get('/konto');
    $opt = $b->post('/konto/passkey/optionen', [], ['x-praxisherz-csrf' => $b->csrf]);
    check($opt->status === 200, 'Passkey-Optionen: ' . $opt->body);
    $device = new SoftAuthenticator();
    $reg = $b->post('/konto/passkey', ['json' => json_encode($device->create(json_decode($opt->body, true)) + ['label' => 'Laptop Empfang'])]);
    check($reg->status === 200 && $env->passkeys->count($id) === 1, 'Passkey nicht registriert: ' . $reg->body);
    // Neuer Browser: nur mit Passkey, ohne Passwort und Code.
    $n = new Browser($env, '192.0.2.60');
    $o = json_decode($n->post('/anmelden/passkey/optionen')->body, true);
    $r = $n->post('/anmelden/passkey', ['json' => json_encode($device->get($o) + ['weiter' => '/konto'])]);
    check($r->status === 200 && json_decode($r->body, true)['weiter'] === '/konto' && $n->cookie !== null, 'Passkey-Anmeldung fehlgeschlagen: ' . $r->body);
    check($n->get('/konto')->status === 200, 'nach Passkey nicht angemeldet');
    check(str_contains(implode("\n", $env->audit->recent()), 'passkey-ok'), 'Passkey-Anmeldung nicht protokolliert');
}

function test_passkey_nur_unter_dem_servernamen(): void {
    $env = new Env();
    $env->user('bert');
    $b = new Browser($env); $b->host = '192.0.2.5';
    $r = $b->post('/anmelden/passkey/optionen');
    check($r->status === 409 && str_contains($r->body, 'https://praxisherz.example.org'), 'Passkey über IP-Adresse angeboten');
}

function test_passkey_hinzufuegen_braucht_bestaetigung(): void {
    $env = new Env();
    [$b] = admin_browser($env);
    $b->get('/konto');
    $env->db->query('UPDATE sessions SET confirmed_at=0');
    check($b->post('/konto/passkey/optionen', [], ['x-praxisherz-csrf' => $b->csrf])->status === 403, 'Passkey ohne frische Bestätigung hinzufügbar');
    check($b->req('POST', '/konto/passkey/optionen', [], ['x-praxisherz-csrf' => 'falsch'])->status === 403, 'Passkey-Optionen ohne CSRF');
}

function test_passkey_bestaetigt_heikle_aktion(): void {
    $env = new Env();
    [$b, $id] = admin_browser($env);
    $b->get('/konto');
    $device = new SoftAuthenticator();
    $opt = json_decode($b->post('/konto/passkey/optionen', [], ['x-praxisherz-csrf' => $b->csrf])->body, true);
    $b->post('/konto/passkey', ['json' => json_encode($device->create($opt))]);
    $env->db->query('UPDATE sessions SET confirmed_at=0');
    $b->get('/bestaetigen?weiter=/verwaltung/benutzer');
    check(str_contains($b->last->body, 'data-passkey-confirm'), 'Passkey-Bestätigung nicht angeboten');
    $o = json_decode($b->post('/bestaetigen/passkey/optionen', [], ['x-praxisherz-csrf' => $b->csrf])->body, true);
    $r = $b->post('/bestaetigen/passkey', ['json' => json_encode($device->get($o) + ['weiter' => '/verwaltung/benutzer'])], ['x-praxisherz-csrf' => $b->csrf]);
    check($r->status === 200 && $b->get('/verwaltung/benutzer')->status === 200, 'Passkey-Bestätigung wirkt nicht: ' . $r->body);
}

function test_zurueck_an_dieselbe_stelle(): void {
    $env = new Env();
    [$b] = admin_browser($env);
    $b->get('/verwaltung/verbindungen');
    $html = ['accept' => 'text/html,application/xhtml+xml'];
    $von = $html + ['referer' => 'https://' . $b->host . '/verwaltung/sicherheit?bereich=zugang'];
    // Abgelehntes Formular: zurück auf seine Seite, die Meldung steht dort als Fehler – keine Sackgasse „Zur Startseite“
    $r = $b->req('POST', '/verwaltung/zugang', ['csrf' => 'veraltet', 'idle' => '2'], $von);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/sicherheit?bereich=zugang', 'Fehler führt nicht zurück zum Formular: ' . $r->status . ' ' . $r->header('Location'));
    $seite = $b->get('/verwaltung/sicherheit?bereich=zugang')->body;
    check(str_contains($seite, '<p class="error" role="alert">') && !str_contains($b->get('/verwaltung/sicherheit?bereich=zugang')->body, '<p class="error" role="alert">'), 'Fehlermeldung fehlt oder bleibt stehen');
    // Fremde Herkunft oder Skript: wie bisher
    check($b->req('POST', '/verwaltung/zugang', ['csrf' => 'veraltet'], $html + ['referer' => 'https://fremd.example.org/x'])->status === 403, 'fremde Herkunft als Ziel genommen');
    check($b->req('POST', '/verwaltung/zugang', ['csrf' => 'veraltet'], ['accept' => 'application/json', 'referer' => $von['referer']])->status === 403, 'Skript bekommt eine Weiterleitung');
    // Passwortabfrage: danach zurück mit Reiter und Auswahl
    $env->db->query('UPDATE sessions SET confirmed_at=0');
    check($b->get('/verwaltung/verbindungen?v=mail&a=neu')->header('Location') === '/bestaetigen?weiter=' . rawurlencode('/verwaltung/verbindungen?v=mail&a=neu'), 'Bestätigung vergisst die Auswahl (GET)');
    check($b->post('/verwaltung/zugang', ['idle' => '2', 'idle_einheit' => 'd'], $von)->header('Location') === '/bestaetigen?weiter=' . rawurlencode('/verwaltung/sicherheit?bereich=zugang'), 'Bestätigung vergisst die Seite (POST)');
    check($b->post('/verwaltung/zugang', ['idle' => '2'], $html + ['referer' => 'https://fremd.example.org/x'])->header('Location') === '/bestaetigen?weiter=' . rawurlencode('/verwaltung/zugang'), 'fremde Herkunft bei der Bestätigung');
}

function test_admin_mit_passkey_ohne_otp_muss_otp_einrichten(): void {
    $env = new Env();
    $env->db->store('sicherheit.otp_pflicht', '1');
    [$id] = $env->user('dora', true);
    $user = $env->users->find($id);
    $device = new SoftAuthenticator();
    $env->passkeys->finishRegistration($user, $device->create($env->passkeys->registrationOptions($user, $env->passkeys->handle($user))), 'x');
    $b = new Browser($env);
    $o = json_decode($b->post('/anmelden/passkey/optionen')->body, true);
    $r = $b->post('/anmelden/passkey', ['json' => json_encode($device->get($o))]);
    check(json_decode($r->body, true)['weiter'] === '/konto/otp', 'Admin ohne OTP per Passkey voll angemeldet');
}

function test_health(): void {
    $env = new Env();
    $r = (new Browser($env))->get('/_health', ['host' => 'localhost']);
    check($r->status === 200 && json_decode($r->body, true)['status'] === 'ok', 'Gesundheitsprüfung fehlgeschlagen');
}

function test_keine_geheimnisse_in_seiten_und_protokoll(): void {
    $env = new Env();
    [$b, $id, $secret] = admin_browser($env);
    $env->users->newRecoveryCodes($id);
    $pages = '';
    foreach (['/', '/konto', '/verwaltung/benutzer', '/verwaltung/benutzer/' . $id, '/verwaltung/protokoll'] as $p) $pages .= $b->get($p)->body;
    $hash = $env->users->find($id)['password_hash'];
    check(!str_contains($pages, $secret) && !str_contains($pages, $hash) && !str_contains($pages, 'Wiesen-Blume-Fahrrad-7'), 'Geheimnis in einer Seite');
    $log = (string)file_get_contents($env->audit->path());
    check(!str_contains($log, 'Wiesen') && !str_contains($log, $secret), 'Geheimnis im Protokoll');
    $stored = $env->users->find($id)['totp_secret'];
    check(str_starts_with($stored, 'v1:') && !str_contains($stored, $secret), 'OTP-Geheimnis unverschlüsselt gespeichert');
    check(substr(sprintf('%o', fileperms($env->audit->path())), -3) === '600', 'Protokoll nicht 0600');
}

function test_personenliste_nur_fuer_module_die_sie_anfordern(): void {
    $env = new Env();
    $mods = $env->modules->all();
    $mods['kasse']['web']['personen'] = true;
    $env->modules = \Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new \Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    [$bert] = $env->user('bert');
    $env->users->setAccess($bert, 'kasse', false, ['paid']);
    [$carla] = $env->user('carla');
    $env->users->setAccess($carla, 'kasse', true, []);
    [$dora] = $env->user('dora');
    $env->users->setAccess($dora, 'beispiel', true, []);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $auth = $b->get('/_auth/kasse');
    $k = new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => (string)$auth->header('X-Praxisherz-Personen')]);
    $p = $k->personen();
    check(array_column($p, 'login') === ['bert', 'carla'] && $p[0]['rechte'] === ['paid'] && $p[1]['admin'] === true && $p[0]['name'] === 'Bert', 'Personenliste für das Modul falsch');
    check($b->get('/_auth/beispiel')->status === 403 && (string)$auth->header('X-Praxisherz-Personen') !== '', 'Personenliste fehlt');
    $env->users->setAccess($dora, 'beispiel', false, []);
    $env->users->setAccess($dora, 'kasse', false, ['paid']);
    check(count((new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Personen')]))->personen()) === 2, 'Liste wird kurz zwischengespeichert');
    $env->users->setAccess($bert, 'beispiel', true, []);
    check((string)$b->get('/_auth/beispiel')->header('X-Praxisherz-Personen') === '', 'Personenliste an ein Modul ohne [web] personen');
    // personen = "alle": auch Konten ohne Zugang zum Modul, dann ohne Rechte (z. B. Personal: Akte mit einem Konto verknüpfen)
    $mods['kasse']['web']['personen'] = 'alle';
    $env->modules = \Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new \Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    [$emil] = $env->user('emil');
    $env->db->fluechtig->verwerfen('personen.');
    $p = (new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Personen')]))->personen();
    $e = array_values(array_filter($p, fn($x) => $x['login'] === 'emil'));
    check(count($e) === 1 && $e[0]['rechte'] === [] && $e[0]['admin'] === false && in_array('bert', array_column($p, 'login'), true), 'personen = "alle" liefert auch Konten ohne Zugang: ' . json_encode(array_column($p, 'login')));
    check(!array_key_exists('email', $e[0]) && !str_contains(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Personen')), '"e":'), 'ohne personen = "kontakt" keine Kontaktdaten');
    // personen = "kontakt": dazu bestätigte E-Mail-Adresse und Handynummer (Personal: Kontaktdaten der Akte kommen aus dem Konto)
    $mods['kasse']['web']['personen'] = 'kontakt';
    $env->modules = \Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new \Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    $env->db->store('mail.adresse.' . $emil, 'emil@example.org');
    $env->users->handySetzen($emil, '0151 23456789');
    $env->db->fluechtig->verwerfen('personen.');
    $p = (new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Personen')]))->personen();
    $e = array_values(array_filter($p, fn($x) => $x['login'] === 'emil'));
    $bp = array_values(array_filter($p, fn($x) => $x['login'] === 'bert'));
    check(count($e) === 1 && $e[0]['email'] === 'emil@example.org' && $e[0]['handy'] === '0151 23456789' && $bp[0]['email'] === '' && $bp[0]['handy'] === '', 'personen = "kontakt" liefert E-Mail und Handynummer: ' . json_encode($e));
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => rawurlencode('[{"l":"eva","n":"Eva","e":"keine adresse","m":"<b>"}]')]))->personen()[0] + [] === ['login' => 'eva', 'name' => 'Eva', 'gruppen' => [], 'admin' => false, 'rechte' => [], 'farbe' => 0, 'fehlt' => false, 'vertretung' => '', 'email' => '', 'handy' => ''], 'Kontaktdaten werden geprüft');
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => rawurlencode('[{"l":"eva","n":"Eva","f":3},{"l":"udo","n":"Udo","f":21}]')]))->personen()[0]['farbe'] === 3
        && (new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => rawurlencode('[{"l":"udo","n":"Udo","f":21}]')]))->personen()[0]['farbe'] === 0 && $e[0]['farbe'] === $env->users->farbe($emil), 'Farbe der Person in der Personenliste, Unsinn verworfen');
    $menue = (new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue')]))->menue();
    check($menue['farbe'] >= 1 && $menue['farbe'] <= 10 && $menue['login'] !== '', 'Menü der Module nennt die Farbe der Person');
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => rawurlencode('[{"l":"../x","n":"X"},{"l":"eva","n":"","g":[1,"MFA"]}]')]))->personen()
        === [['login' => 'eva', 'name' => 'eva', 'gruppen' => ['MFA'], 'admin' => false, 'rechte' => [], 'farbe' => 0, 'fehlt' => false, 'vertretung' => '']], 'Personenliste wird nicht geprüft');
}

function test_benutzer_wechseln_und_personen_dieses_pcs(): void {
    $env = new Env();
    [$bert] = $env->user('bert');
    $env->db->query('UPDATE users SET display=? WHERE id=?', ['Ben Beispiel', $bert]);
    $env->user('carla');
    $b = new Browser($env);
    check(!str_contains($b->get('/anmelden')->body, 'pk-reihe') && str_contains($b->last->body, '<h1>Anmelden</h1>'), 'ohne frühere Anmeldung keine Kacheln');
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(isset($b->weitere['ph_personen']) && str_contains(implode('|', array_map(fn($h) => $h[1], $b->last->headers)), 'ph_personen=') , 'Anmeldung merkt die Person an diesem PC');
    check(str_contains(implode('|', array_map(fn($h) => $h[1], $b->last->headers)), 'Path=/anmelden; Secure; HttpOnly; SameSite=Strict'), 'Cookie nur für die Anmeldeseite, nicht für Skripte');
    $html = $b->get('/konto')->body;
    check(str_contains($html, '<a class="wechsel" href="/wechseln"') && str_contains($html, 'aria-label="Benutzer wechseln"'), 'Knopf neben dem Namen in der Seitenleiste');
    check(preg_match('/<body[^>]* data-sitzung="1800"/', $html) === 1, 'Seite kennt die Zeit bis zur Abmeldung');
    $alt = $b->cookie;
    $r = $b->get('/wechseln?weiter=/konto');
    check($r->status === 303 && $r->header('Location') === '/anmelden?wechsel=1' && $b->cookie === null, 'Wechseln meldet ab, danach die Startseite: ' . $r->header('Location'));
    check($env->db->one('SELECT COUNT(*) AS n FROM sessions')['n'] == 0, 'Sitzung auf dem Server beendet');
    $html = $b->follow()->body;
    check(str_contains($html, '<h1>Wer arbeitet jetzt?</h1>') && str_contains($html, 'href="/anmelden?weiter=%2F&amp;als=bert"') && str_contains($html, '<strong>Ben Beispiel</strong>')
        && str_contains($html, 'Jetzt kann sich die nächste Person anmelden') && str_contains($html, 'name="login"'), 'Anmeldeseite mit Kachel und normalem Formular');
    $html = $b->get('/anmelden?weiter=/konto&als=bert')->body;
    check(str_contains($html, '<input type="hidden" name="login" value="bert">') && str_contains($html, 'Passwort für Ben Beispiel') && str_contains($html, 'class="card pk gew" aria-current="true"')
        && str_contains($html, '>Andere Person</a>'), 'gewählte Person: nur noch das Passwort');
    check(!str_contains($b->get('/anmelden?als=carla')->body, 'Passwort für'), 'nur Personen dieses PCs lassen sich vorwählen');
    $r = $b->post('/anmelden?weiter=/konto&als=bert', ['login' => 'bert', 'password' => 'falsch']);
    check($r->status === 401 && str_contains($r->body, 'Passwort für Ben Beispiel'), 'falsches Passwort: Person bleibt gewählt');
    $r = $b->post('/anmelden?weiter=/konto&als=bert', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($r->header('Location') === '/konto' && $b->cookie !== null && $b->cookie !== $alt, 'nach der Anmeldung zurück an dieselbe Stelle, neue Sitzung');
    // Zweite Person am selben PC: neueste zuerst
    $b->get('/wechseln');
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->get('/wechseln');
    $html = $b->get('/anmelden')->body;
    check(strpos($html, 'als=carla') !== false && strpos($html, 'als=carla') < strpos($html, 'als=bert'), 'zuletzt angemeldete Person steht vorn');
    // Unterschrift: ein gefälschtes Cookie verrät keine Namen
    $echt = $b->weitere['ph_personen'];
    $b->weitere['ph_personen'] = rtrim(strtr(base64_encode('["bert","carla"]'), '+/', '-_'), '=') . '.' . str_repeat('0', 64);
    check(!str_contains($b->get('/anmelden')->body, 'Ben Beispiel'), 'Cookie ohne gültige Unterschrift wird ignoriert');
    $b->weitere['ph_personen'] = $echt;
    // Gesperrtes Konto verschwindet, „nicht mehr zeigen“ löscht die Liste
    $env->db->query('UPDATE users SET active=0 WHERE id=?', [$bert]);
    check(!str_contains($b->get('/anmelden')->body, 'Ben Beispiel') && str_contains($b->last->body, 'als=carla'), 'gesperrte Konten erscheinen nicht');
    $b->get('/anmelden?vergessen=1');
    check(!isset($b->weitere['ph_personen']) && !str_contains($b->get('/anmelden')->body, 'pk-reihe'), 'Namen an diesem PC nicht mehr zeigen');
    // Abschaltbar durch den Admin
    $env->db->store('login_personen', '0');
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(!isset($b->weitere['ph_personen']), 'ausgeschaltet: nichts wird gemerkt');
    check($b->get('/wechseln')->status === 303 && (new Browser($env))->get('/wechseln?weiter=//boese.example.org')->header('Location') === '/anmelden?wechsel=1', 'Wechseln ohne Anmeldung und mit fremdem Ziel');
}

function test_restzeit_der_sitzung_und_hintergrundabfragen(): void {
    $env = new Env();
    [$bert] = $env->user('bert');
    $env->users->setAccess($bert, 'kasse', false, ['paid']);
    $b = new Browser($env);
    check($b->get('/sitzung/stand')->status === 401, 'ohne Anmeldung keine Restzeit');
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $ablauf = fn(): int => (int)$env->db->one('SELECT expires_at FROM sessions')['expires_at'];
    Auth::$now = time() + 600;
    $vorher = $ablauf();
    $j = json_decode($b->get('/sitzung/stand')->body, true);
    check($b->last->status === 200 && $j['rest'] >= 1190 && $j['rest'] <= 1200 && $ablauf() === $vorher, 'Restzeit fragen verlängert die Sitzung nicht: ' . $b->last->body);
    check($b->get('/_auth/kasse', ['X-Praxisherz-Hintergrund' => '1'])->status === 204 && $ablauf() === $vorher, 'Zähler der Seitenleiste halten die Sitzung nicht am Leben');
    check($b->get('/_auth/kasse')->status === 204 && $ablauf() > $vorher, 'echte Anfragen an ein Modul verlängern');
    Auth::$now = time() + 1200;
    $vorher = $ablauf();
    $j = json_decode($b->get('/sitzung/stand?bleiben=1')->body, true);
    check($j['rest'] >= 1795 && $ablauf() > $vorher, '„Angemeldet bleiben“ verlängert: ' . $b->last->body);
    check(str_contains((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue'), rawurlencode('"sitzung":1800')), 'Modulseiten erfahren die Zeit bis zur Abmeldung');
    Auth::$now = time() + 1200 + 1801;
    check($b->get('/sitzung/stand')->status === 401, 'nach Ablauf: abgemeldet');
    Auth::$now = null;
    $js = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.js');
    check(str_contains($js, "'X-Praxisherz-Hintergrund': '1'") && str_contains($js, "fetch('/sitzung/stand'") && str_contains($js, 'Angemeldet bleiben'), 'core.js: Hintergrund-Kennung und Leiste');
}

function test_symbolnamen_der_basis(): void {
    // V::icon() zeigt bei einem unbekannten Namen still vier Kacheln: Der Stift hieß in Listen „st:stift“ und sah deshalb wie ein Modul aus.
    $r = new ReflectionClass(\Praxisherz\Core\View::class);
    [$alias, $eigene, $kopf] = [$r->getConstant('ALIAS'), $r->getConstant('ICONS'), $r->getConstant('HEADINGS')];
    $da = fn(string $n): bool => isset(\Praxisherz\Core\Symbole::ALLE[$alias[$n] ?? $n]) || isset($eigene[$n]);
    foreach (glob(dirname(__DIR__, 2) . '/core/php/*.php') ?: [] as $datei) {
        preg_match_all("/V::icon\\('([^']+)'\\)/", (string)file_get_contents($datei), $m);
        foreach (array_unique($m[1]) as $name) check($da($name), 'Symbol „' . $name . '“ in ' . basename($datei) . ' gibt es nicht');
    }
    foreach ($kopf as $wort => $name) check($da($name), 'Symbol „' . $name . '“ für „' . $wort . '“ gibt es nicht');
}

function test_diagnose_paket(): void {
    // Diagnose-Paket: nur Technik; Adressen, E-Mail-Adressen und Rechnernamen aus freiem Text werden unkenntlich.
    check(\Praxisherz\Core\Diagnose::sauber("Fehler bei 192.0.2.17:443 und 2001:db8:0:1::5, max@example.org, praxisherz.praxis.internal, core-0.22.0.tar.gz\x07") === 'Fehler bei [Adresse]:443 und [Adresse], [E-Mail], [Name], core-0.22.0.tar.gz' && \Praxisherz\Core\Diagnose::sauber('um 12:30:45 Uhr') === 'um 12:30:45 Uhr',
        'Unkenntlich: ' . \Praxisherz\Core\Diagnose::sauber('Fehler bei 192.0.2.17:443 und 2001:db8:0:1::5, max@example.org, praxisherz.praxis.internal, core-0.22.0.tar.gz'));
    $t = \Praxisherz\Core\Diagnose::text('0.22.0-beta.78', ['kasse' => ['module' => ['version' => '2.3.4-beta.75', 'core_api' => '2']]], ['ram' => ['frei' => 6.0 * 1073741824, 'gesamt' => 8.0 * 1073741824], 'cpu' => ['prozent' => 12, 'kerne' => 4, 'last' => 0.5], 'laufzeit' => 7300],
        [['title' => 'Sicherung eingerichtet', 'state' => 'done'], ['title' => 'Mail an chef@example.org', 'state' => 'error'], ['title' => 'Logo', 'state' => 'open', 'optional' => true]],
        ['channel' => 'beta', 'state' => 'idle', 'step' => '', 'message' => '', 'available' => [['version' => '0.22.0-beta.79']], 'log' => ['Lade von 192.0.2.9']], ['eingerichtet' => true, 'letzte_sicherung' => ['zeit' => 1795000000, 'ok' => false], 'warnungen' => ['Ziel nas.praxis.internal nicht erreichbar']], 'active', 1795000000);
    foreach (['Basis: 0.22.0-beta.78', 'Modul kasse: 2.3.4-beta.75 (core_api 2)', 'Arbeitsspeicher: 6,0 GB frei von 8,0 GB', 'Prozessor: 12 % Last, 4 Kerne', 'Temperatur: kein Sensor', '1 von 3 Punkten erledigt.', '- FEHLER: Mail an [E-Mail]', '- offen (freiwillig): Logo',
        'Verfügbar: 0.22.0-beta.79', '  Lade von [Adresse]', '(fehlgeschlagen)', '- Warnung: Ziel [Name] nicht erreichbar', 'Firewall: active'] as $teil) check(str_contains($t, $teil), 'Diagnose enthält „' . $teil . '“: ' . $t);
    check(!str_contains($t, '192.0.2') && !str_contains($t, 'example.org') && !str_contains($t, php_uname('n') . ' '), 'keine Adressen, kein Rechnername');

    $env = new Env();
    [$b] = admin_browser($env);
    $seite = $b->get('/verwaltung/sicherheit?bereich=diagnose')->body;
    check(str_contains($seite, 'Diagnose-Paket</h2>') && str_contains($seite, 'href="/verwaltung/sicherheit/diagnose.txt" download') && str_contains($seite, '<pre class="diagnose"') && str_contains($seite, 'Praxisherz – Diagnose-Paket'), 'Reiter Diagnose zeigt den Inhalt vorab');
    $r = $b->get('/verwaltung/sicherheit/diagnose.txt');
    check($r->status === 200 && str_starts_with((string)$r->header('Content-Type'), 'text/plain') && str_contains((string)$r->header('Content-Disposition'), 'praxisherz-diagnose-' . date('Y-m-d') . '.txt')
        && str_contains($r->body, '== Versionen ==') && !str_contains($r->body, 'admin'), 'Download als Textdatei, ohne Anmeldenamen');
    check(str_contains(implode("\n", $env->audit->recent(5)), 'diagnose-paket-geladen'), 'Download steht im Protokoll');
    [$bert] = $env->user('bert');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($c->get('/verwaltung/sicherheit/diagnose.txt')->status !== 200, 'ohne Verwaltungsrecht kein Diagnose-Paket');
}

function test_neues_recht_wie_ein_anderes(): void {
    // Ein Modul trennt „Beträge“ von „ansehen“ ab (module.toml: wie). Niemand verliert etwas, der Admin wird gefragt.
    $env = new Env();
    $g = new Praxisherz\Core\Groups($env->db, $env->modules);
    $g->set('Arzt', [], ['beispiel:ansehen', 'kasse:paid']);
    $g->set('MFA', [], ['kasse:paid']);
    $g->set('Büro', [], ['beispiel:ansehen']);
    [$a] = $env->user('arzt1'); [$b] = $env->user('extra'); [$c] = $env->user('ohne'); $env->users->setRoles($a, ['Arzt']); $env->users->setRoles($b, ['MFA']); $env->users->setRoles($c, ['Arzt']);
    $env->users->setAccess($b, 'beispiel', false, ['ansehen']); $env->users->setAccess($c, 'beispiel', false, []);
    $mods = $env->modules->all();
    $mods['beispiel']['rights'] = [['id' => 'ansehen', 'label' => 'Beispiel: ansehen', 'mfa' => false, 'wie' => ''], ['id' => 'betraege', 'label' => 'Beispiel: Beträge', 'mfa' => false, 'wie' => 'ansehen']];
    $env->modules = Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    $g = new Praxisherz\Core\Groups($env->db, $env->modules);
    $darf = static fn(int $id): array => $env->users->access($id)['beispiel']['rights'] ?? [];
    check($darf($a) === ['ansehen', 'betraege'] && $darf($b) === ['ansehen', 'betraege'] && $darf($c) === [], 'nach der Aktualisierung hat jeder, was er vorher sah: ' . json_encode([$darf($a), $darf($b), $darf($c)]));
    $v = array_values(array_filter($g->vorschlaege(), fn($x) => $x['behalten']));
    check(array_column($v, 'gruppe') === ['Arzt', 'Büro'] && $v[0]['rechte'] === ['beispiel:betraege'] && $v[0]['texte'] === ['Beispiel: Beträge'], 'gefragt wird für beide Gruppen: ' . json_encode($v));
    [$s] = admin_browser($env);
    $seite = $s->get('/verwaltung/benutzer')->body;
    check(str_contains($seite, 'id="rechte-neu"') && str_contains($seite, '>Behalten</button>') && str_contains($seite, '>Entziehen</button>'), 'Kasten auf der Seite');
    $s->post('/verwaltung/gruppen', ['aktion' => 'vorschlag-nein', 'name' => 'Arzt', 'modul' => 'beispiel']);
    $s->post('/verwaltung/gruppen', ['aktion' => 'vorschlag-ja', 'name' => 'Büro', 'modul' => 'beispiel']);
    $g = new Praxisherz\Core\Groups($env->db, $env->modules);
    check($g->get('Arzt')['rechte'] === ['beispiel:ansehen', 'kasse:paid'] || $g->get('Arzt')['rechte'] === ['kasse:paid', 'beispiel:ansehen'], 'entzogen: nur das neue Recht: ' . json_encode($g->get('Arzt')));
    check(in_array('beispiel:betraege', $g->get('Büro')['rechte'], true) && $darf($a) === ['ansehen'] && !array_filter($g->vorschlaege(), fn($x) => $x['behalten']), 'entschieden: keine Frage mehr');
    // Einzeln: ansehen ja, Beträge nein
    $env->users->setAccess($b, 'beispiel', false, ['ansehen']);
    check($darf($b) === ['ansehen'], 'Einzeländerung ohne Beträge'); $env->users->setAccess($b, 'beispiel', false, ['betraege', 'ansehen']); check($darf($b) === ['ansehen', 'betraege'], 'mit Beträgen');
    $env->users->setAccess($b, 'beispiel', false, []); check($darf($b) === [], 'nichts');
    $env->users->setAccess($a, 'beispiel', false, []); check($darf($a) === [], 'Rolle einzeln entzogen'); $env->users->setAccess($a, 'beispiel', false, ['betraege']); check($darf($a) === ['betraege'], 'nur Beträge');
    // Wer eine Gruppe speichert, hat entschieden
    $g->set('MFA', [], ['beispiel:ansehen']); check($g->get('MFA')['rechte'] === ['beispiel:ansehen'] && !array_filter($g->vorschlaege(), fn($x) => $x['behalten']), 'gespeichert ohne Beträge bleibt ohne Beträge');
}

function test_rechte_vorlagen_fuer_neue_module(): void {
    // Module schlagen mit „mfa = true“ vor, was die MFA braucht. Unveränderte Gruppen enthalten es von selbst; für angepasste Gruppen
    // fragt die Basis nach dem Installieren nach (übernehmen oder ablehnen).
    $env = new Env();
    $g = new Praxisherz\Core\Groups($env->db, $env->modules);
    check($g->vorschlaege() === [], 'ohne angepasste Gruppen kein Vorschlag');
    $g->set('MFA', [], $g->get('MFA')['rechte']);       // Admin hat die Gruppe einmal gespeichert
    $mods = $env->modules->all();
    $neu = $mods['beispiel'];
    $neu['module']['id'] = 'aufgaben'; $neu['module']['name'] = 'Aufgaben'; $neu['web']['path'] = '/aufgaben';
    $neu['rights'] = [['id' => 'abhaken', 'label' => 'Aufgaben: abhaken', 'mfa' => true], ['id' => 'listen', 'label' => 'Aufgaben: Listen pflegen', 'mfa' => false]];
    $mods['aufgaben'] = $neu;
    $env->modules = Praxisherz\Core\Modules::fromArray(array_values($mods));
    $g = new Praxisherz\Core\Groups($env->db, $env->modules);
    check(in_array('aufgaben:abhaken', $g->defaults()['MFA']['rechte'], true) && !in_array('aufgaben:listen', $g->defaults()['MFA']['rechte'], true) && in_array('aufgaben:listen', $g->defaults()['Arzt']['rechte'], true), 'Vorgabe: MFA bekommt das vorgeschlagene Recht, Arzt alle');
    check(!array_filter($g->get('MFA')['rechte'], fn($r) => str_starts_with($r, 'aufgaben:')), 'angepasste Gruppe bekommt neue Module nicht von selbst');
    $v = $g->vorschlaege();
    check(count($v) === 1 && $v[0]['gruppe'] === 'MFA' && $v[0]['modul'] === 'aufgaben' && $v[0]['rechte'] === ['aufgaben:abhaken'] && $v[0]['texte'] === ['Aufgaben: abhaken'] && !$v[0]['admin'], 'Vorschlag: ' . json_encode($v));
    $threw = false;
    try { $g->vorschlagErledigen('MFA', 'kasse', true); } catch (Praxisherz\Core\Problem) { $threw = true; }
    check($threw, 'unbekannter Vorschlag abgelehnt');
    $g->vorschlagErledigen('MFA', 'aufgaben', true);
    check(in_array('aufgaben:abhaken', $g->get('MFA')['rechte'], true) && in_array('kasse:paid', $g->get('MFA')['rechte'], true) && $g->vorschlaege() === [], 'angenommen: Recht ergänzt, Vorhandenes bleibt');
    // Ablehnen: nicht mehr fragen
    $g->set('Arzt', [], ['kasse:paid']);
    $v = $g->vorschlaege();
    check(array_column($v, 'modul') === ['aufgaben', 'beispiel'] || array_column($v, 'modul') === ['beispiel', 'aufgaben'], 'Arzt angepasst: Vorschläge für die übrigen Module: ' . json_encode(array_column($v, 'modul')));
    $g->vorschlagErledigen('Arzt', 'aufgaben', false);
    $g->vorschlagErledigen('Arzt', 'beispiel', false);
    check($g->vorschlaege() === [] && $g->get('Arzt')['rechte'] === ['kasse:paid'], 'abgelehnt: keine Frage mehr, Gruppe unverändert');

    // Seite „Benutzer und Gruppen“: Kasten mit beiden Knöpfen
    $g->set('Admin', ['kasse'], []);
    [$b] = admin_browser($env);
    $seite = $b->get('/verwaltung/benutzer')->body;
    check(str_contains($seite, '<section class="card" id="rechte-vorschlag">') && str_contains($seite, 'Aufgaben → Gruppe Admin') && str_contains($seite, 'value="vorschlag-ja"') && str_contains($seite, 'value="vorschlag-nein"'), 'Kasten auf der Benutzerseite');
    $b->post('/verwaltung/gruppen', ['aktion' => 'vorschlag-ja', 'name' => 'Admin', 'modul' => 'aufgaben']);
    check((string)$b->last->header('Location') === '/verwaltung/benutzer' && in_array('aufgaben', (new Praxisherz\Core\Groups($env->db, $env->modules))->get('Admin')['admin'], true), 'Annahme über die Seite: Admin des Moduls');
    $b->post('/verwaltung/gruppen', ['aktion' => 'vorschlag-nein', 'name' => 'Admin', 'modul' => 'beispiel']);
    check(!str_contains($b->get('/verwaltung/benutzer')->body, 'id="rechte-vorschlag"'), 'nach Annahme und Ablehnung kein Kasten mehr');
}

run_tests();
