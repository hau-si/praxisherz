<?php
declare(strict_types=1);
// Verwaltung → Module (ohne echten root-Dienst): Status lesen und bereinigen, Anfragen ablegen, Seite, Menü, Rechte.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, ModuleAdmin, Web};

function mod_env(array $status = []): array {
    $env = new Env();
    ModuleAdmin::$state = $env->dir . '/module'; mkdir(ModuleAdmin::$state);
    ModuleAdmin::$unit = $env->dir . '/praxisherz-module.path'; touch(ModuleAdmin::$unit);
    $status += ['checked_at' => time(), 'running' => null,
        'installed' => [['id' => 'kasse', 'name' => 'Kasse', 'version' => '2.0.0', 'description' => '', 'path' => '/kasse', 'update' => ['version' => '2.1.0', 'source' => 'github', 'signed' => false]]],
        'available' => [['id' => 'telefon', 'name' => 'Telefon <b>', 'version' => '1.0.0', 'description' => 'Ansagen', 'path' => '/telefon', 'source' => 'mitgeliefert', 'signed' => null]]];
    file_put_contents(ModuleAdmin::$state . '/status.json', json_encode($status));
    return [$env, new ModuleAdmin($env->db)];
}

function mreq(Env $env): array { return json_decode((string)file_get_contents($env->dir . '/anfragen/module.json'), true); }

function module_browser(Env $env, ModuleAdmin $store, string $login = 'anna'): Browser {
    [$b] = admin_browser($env, $login);
    $b->web = function () use ($b, $store, $env): Web {
        $auth = new Auth($env->db, $env->users, $env->audit, $b->ip);
        return new Web($env->config, $env->db, $env->users, $auth, $env->passkeys, $env->modules, $env->audit,
            static fn(string $uri) => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>', store: $store);
    };
    return $b;
}

function test_status_bereinigt(): void {
    [$env, $m] = mod_env(['zu_neu' => [['id' => 'sono', 'name' => 'Sono', 'version' => '2.0.0']]]);
    check(str_contains(module_browser($env, $m)->get('/verwaltung/module')->body, 'braucht neuere Basis'), 'Modul mit zu neuer Schnittstelle fehlt auf der Seite');
    [, $m] = mod_env(['available' => [['id' => '../core', 'version' => '1.0.0'], ['id' => 'gut', 'version' => 'x'], ['id' => 'telefon', 'name' => 'Telefon', 'version' => '1.0.0']]]);
    file_put_contents(ModuleAdmin::$state . '/module.log', "Zeile\x1b[31m\n");
    $s = $m->status();
    check(array_column($s['available'], 'id') === ['telefon'], 'ungültige Module übernommen: ' . json_encode($s['available']));
    check($s['log'] === ['Zeile[31m'] && $m->count() === 1, 'Protokoll oder Zählung falsch');
}

function test_anfragen(): void {
    [$env, $m] = mod_env();
    problem(fn() => $m->install('kasse'), 404, 'installiertes Modul erneut installierbar');
    problem(fn() => $m->install('gibtsnicht'), 404, 'unbekanntes Modul installierbar');
    $m->install('telefon');
    check(mreq($env) === ['action' => 'installieren', 'id' => 'telefon', 'version' => '1.0.0'], 'Installationsanfrage falsch');
    problem(fn() => $m->update('kasse'), 409, 'zweite Anfrage während der ersten');
    unlink($env->dir . '/anfragen/module.json');
    $m->update('kasse');
    check(mreq($env) === ['action' => 'aktualisieren', 'id' => 'kasse', 'version' => '2.1.0'], 'Aktualisierungsanfrage falsch');
    unlink($env->dir . '/anfragen/module.json');
    $m->remove('kasse', true);
    check(mreq($env) === ['action' => 'entfernen', 'id' => 'kasse', 'daten_loeschen' => true], 'Entfernen falsch');
    unlink($env->dir . '/anfragen/module.json');
    unlink(ModuleAdmin::$unit);
    problem(fn() => $m->check(), 503, 'ohne Dienst');
}

function test_dienststatus_und_start(): void {
    [$env, $m] = mod_env(['installed' => [['id' => 'kasse', 'name' => 'Kasse', 'version' => '2.0.0', 'description' => '', 'path' => '/kasse', 'update' => null,
        'dienste' => [['name' => 'praxisherz-kasse-php.service', 'aktiv' => false], ['name' => '../boese', 'aktiv' => true]]]]]);
    $s = $m->status();
    check($s['installed'][0]['dienste'] === [['name' => 'praxisherz-kasse-php.service', 'aktiv' => false]], 'Dienste nicht bereinigt: ' . json_encode($s['installed'][0]['dienste']));
    $b = module_browser($env, $m);
    $page = $b->get('/verwaltung/module')->body;
    check(str_contains($page, 'gestoppt') && str_contains($page, 'value="dienst-start"') && str_contains($page, 'value="dienst-neustart"'), 'Dienststatus oder Knöpfe fehlen');
    $b->post('/verwaltung/module', ['aktion' => 'dienst-start', 'id' => 'kasse']);
    check(mreq($env) === ['action' => 'dienst-start', 'id' => 'kasse'], 'Startanfrage falsch');
    check(str_contains(implode("\n", $env->audit->recent()), 'modul-dienst-start kasse'), 'Start nicht protokolliert');
    unlink($env->dir . '/anfragen/module.json');
    $b->post('/verwaltung/module', ['aktion' => 'status']);
    check(mreq($env) === ['action' => 'status'], 'Statusanfrage falsch');
}

function test_seite_menue_und_rechte(): void {
    [$env, $m] = mod_env();
    $b = module_browser($env, $m);
    $page = $b->get('/verwaltung/module');
    check($page->status === 200 && str_contains($page->body, 'Neue Version <strong>2.1.0</strong> (GitHub, nicht signiert)') && str_contains($page->body, 'Telefon &lt;b&gt;'), 'Seite unvollständig oder nicht maskiert');
    check(str_contains($page->body, 'class="card mod-liste"') && str_contains($page->body, 'mod-zeile available') && str_contains($page->body, '<span class="tag">verfügbar</span>') && str_contains($page->body, 'class="mod-remove"')
        && str_contains($page->body, '<button class="danger">') && str_contains($page->body, 'Auf 2.1.0 aktualisieren') && str_contains($page->body, ' Installieren</button>'), 'Modulliste: installiert, verfügbar, Update, rotes Entfernen');
    // Entwurf B: Seitenkopf mit Reitern und Drehpfeil, Hinweis auf Updates, Protokoll als eigener Reiter, Schalter für automatische Updates.
    check(str_contains($page->body, '<header class="seitenkopf">') && str_contains($page->body, '<main class="breit">') && str_contains($page->body, 'href="/verwaltung/module" aria-current="page"')
        && str_contains($page->body, 'Module<span class="zaehler">1</span>') && str_contains($page->body, 'href="/verwaltung/module?ansicht=protokoll"') && str_contains($page->body, 'class="secondary dreh"'), 'Seitenkopf der Modulseite');
    check(str_contains($page->body, '1 Update verfügbar') && str_contains($page->body, 'button class="schalter') && !str_contains($page->body, 'Nach Modulen sehen') && !str_contains($page->body, 'Protokoll</h2>'), 'Banner, Schalter, keine Knöpfe unten');
    $prot = $b->get('/verwaltung/module?ansicht=protokoll')->body;
    check(str_contains($prot, 'Protokoll</h2>') && str_contains($prot, 'href="/verwaltung/module?ansicht=protokoll" aria-current="page"') && !str_contains($prot, 'mod-liste'), 'Reiter Protokoll');
    check(str_contains($b->get('/')->body, 'title="Neue Modulversion verfügbar">1</span>'), 'Hinweis im Menü fehlt');
    $r = $b->post('/verwaltung/module', ['aktion' => 'installieren', 'id' => 'telefon']);
    check($r->status === 303 && mreq($env)['id'] === 'telefon', 'Installieren über die Seite');
    $w = $b->get('/verwaltung/module');
    check($w->header('Refresh') === null && str_contains($w->body, 'data-leise="4"') && str_contains($w->body, '<noscript><meta http-equiv="refresh" content="4">') && str_contains($w->body, 'disabled aria-busy="true"'), 'Seite fragt beim Warten im Hintergrund nach');
    check(str_contains(implode("\n", $env->audit->recent()), 'modul-installieren telefon'), 'nicht protokolliert');
    unlink($env->dir . '/anfragen/module.json');
    check(str_contains($page->body, 'class="t-ico mod-open" href="/kasse/"') && str_contains($page->body, 'name="bestaetigung"') && !str_contains($page->body, '>Öffnen</a>'), 'Logo öffnet nicht das Modul oder Namensbestätigung fehlt');
    $r = $b->post('/verwaltung/module', ['aktion' => 'entfernen', 'id' => 'kasse']);
    check($r->status === 409 || $r->status === 422, 'Entfernen ohne Namensbestätigung akzeptiert (' . $r->status . ')');
    check(!is_file($env->dir . '/anfragen/module.json'), 'Entfernen ohne Bestätigung wurde angefordert');
    $r = $b->post('/verwaltung/module', ['aktion' => 'entfernen', 'id' => 'kasse', 'bestaetigung' => 'falsch']);
    check(!is_file($env->dir . '/anfragen/module.json'), 'Entfernen mit falschem Namen wurde angefordert');
    $b->post('/verwaltung/module', ['aktion' => 'entfernen', 'id' => 'kasse', 'bestaetigung' => ' kasse ']);
    check(mreq($env)['daten_loeschen'] === false, 'Daten ohne Häkchen gelöscht');
    unlink($env->dir . '/anfragen/module.json');
    $env->db->query('UPDATE sessions SET confirmed_at=0');
    check(str_starts_with((string)$b->post('/verwaltung/module', ['aktion' => 'pruefen'])->header('Location'), '/bestaetigen'), 'Module ohne Bestätigung');
    $env->user('bert');
    $u = new Browser($env); $u->web = $b->web;
    $u->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($u->get('/verwaltung/module')->status === 403, 'Mitarbeiter sieht Module');
}

function test_abhaengigkeit_fax_braucht_telefon(): void {
    [$env, $m] = mod_env(['installed' => [['id' => 'telefon', 'name' => 'Telefon', 'version' => '0.1.0', 'path' => '/telefon']],
        'available' => [['id' => 'fax', 'name' => 'Fax', 'version' => '0.1.0', 'path' => '/fax', 'requires' => ['telefon']]]]);
    $page = module_browser($env, $m)->get('/verwaltung/module')->body;
    check(!str_contains($page, 'Braucht zuerst') && str_contains($page, ' Installieren</button>'), 'Fax ist installierbar, wenn Telefon da ist');
    [$env, $m] = mod_env(['installed' => [], 'available' => [['id' => 'fax', 'name' => 'Fax', 'version' => '0.1.0', 'path' => '/fax', 'requires' => ['telefon', '../x']],
        ['id' => 'telefon', 'name' => 'Telefon', 'version' => '0.1.0', 'path' => '/telefon']]]);
    $page = module_browser($env, $m)->get('/verwaltung/module')->body;
    check(str_contains($page, 'Braucht zuerst: <strong><a class="ziel" href="#m-telefon">Telefon</a></strong>') && str_contains($page, '<button disabled title="Erst Telefon installieren">'), 'Fax ohne Telefon: Hinweis und ausgegraute Schaltfläche');
    [$env, $m] = mod_env(['installed' => [['id' => 'telefon', 'name' => 'Telefon', 'version' => '0.1.0', 'path' => '/telefon'],
        ['id' => 'fax', 'name' => 'Fax', 'version' => '0.1.0', 'path' => '/fax', 'requires' => ['telefon']]], 'available' => []]);
    $page = module_browser($env, $m)->get('/verwaltung/module')->body;
    check(str_contains($page, 'Wird noch gebraucht von: <a class="ziel" href="#m-fax">Fax</a>') && str_contains($page, '<button class="danger" disabled>'), 'Telefon nicht entfernbar, solange Fax installiert ist');
}

function test_modulsymbole_vorhanden(): void {
    $fallback = Praxisherz\Core\View::icon('modul:gibt-es-nicht', 'app');
    foreach (['kasse', 'terminzettel', 'signatur', 'fax', 'telefon', 'sono', 'dokumente', 'kalender', 'auswertung', 'doku'] as $id) check(Praxisherz\Core\View::icon('modul:' . $id, 'app') !== $fallback, 'Symbol für Modul fehlt: ' . $id);
}

function test_starter_weiterleitung_im_seitenkopf(): void {
    [$env, $m] = mod_env();
    $b = module_browser($env, $m);
    check(!str_contains($b->get('/')->body, 'data-starter-map='), 'Starter ohne Modul angekündigt');
    $mods = $env->modules->all();
    $mods['kasse']['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
    $env->modules = Praxisherz\Core\Modules::fromArray(array_values($mods));
    $seite = $b->get('/')->body;
    check(str_contains($seite, 'data-starter-map=') && str_contains($seite, '/kasse'), 'Starter-Ziel fehlt im Seitenkopf');
    check(!str_contains($seite, 'data-starter="'), 'alte Weiterleitung ohne Modulangabe noch da');
}

function test_einrichtungsassistent(): void {
    // Entwurf A „Schritt für Schritt“: fünf Schritte, Zustand aus dem tatsächlichen Stand; Module werden nacheinander beauftragt.
    [$env, $store] = mod_env(['installed' => [], 'available' => [
        ['id' => 'fax', 'name' => 'Fax', 'version' => '1.0.0', 'description' => 'Papierloses Fax', 'path' => '/fax', 'source' => 'mitgeliefert', 'signed' => null, 'requires' => ['telefon']],
        ['id' => 'telefon', 'name' => 'Telefon', 'version' => '1.0.0', 'description' => 'Anlage', 'path' => '/telefon', 'source' => 'mitgeliefert', 'signed' => null],
        ['id' => 'qm', 'name' => 'QM <b>', 'version' => '1.0.0', 'description' => 'Handbuch', 'path' => '/qm', 'source' => 'mitgeliefert', 'signed' => null]]]);
    $b = module_browser($env, $store);
    $start = $b->get('/')->body;
    // Liste „Ihr Start“ (19.12.2026): Einrichtungspunkte mit Erklärung, die erste offene Zeile aufgeklappt, Tour mit dem Schritt „Einrichtung“
    check(str_contains($start, '<section class="card" id="erste-schritte">') && str_contains($start, 'href="/hilfe/arbeitsplatz?einrichten=1"') && str_contains($start, '<span class="tag err">nötig</span>')
        && substr_count($start, '<details class="es-wozu" open>') === 1 && str_contains($start, '<dt>Sie brauchen</dt>') && str_contains($start, 'Datensicherung einrichten')
        && str_contains($start, 'Konten für das Team anlegen</strong> <span class="tag warn">empfohlen</span>'), 'Startseite: Liste „Ihr Start“ mit Erklärungen');
    check(str_contains($start, 'id="ph-tour" data-auto="1"') && str_contains($start, 'a[data-menu-zeigen=\\"einrichtung\\"]'), 'Tour für Admins mit dem Schritt „Einrichtung“');
    $s = $b->get('/verwaltung/assistent?schritt=1')->body;
    check(str_contains($s, '<ol class="as-schritte">') && substr_count($s, '<li class="') === 5 && str_contains($s, 'aria-current="step"><b>') && str_contains($s, 'Schritt 1 von 5') && str_contains($s, 'name="aktion" value="praxis"'), 'Schritt 1 mit Leiste');
    check($b->post('/verwaltung/assistent', ['aktion' => 'praxis', 'praxis' => ' '])->status === 422, 'leerer Praxisname abgelehnt');
    // Schritt 2: Konto mit Gruppe, Einrichtungslink wird einmal gezeigt
    $r = $b->post('/verwaltung/assistent', ['aktion' => 'konto', 'login' => 'carla', 'display' => 'Carla Muster', 'gruppe' => 'MFA']);
    $carla = $env->db->one('SELECT id FROM users WHERE login = ?', ['carla']);
    check($r->status === 200 && $carla && $env->users->roles((int)$carla['id']) === ['MFA'] && preg_match('#<code class="secret">https://[^<]+/einrichten\?t=[A-Za-z0-9_-]{20,}</code>#', $r->body) === 1 && str_contains($r->body, 'Schritt 2 von 5'), 'Konto angelegt, Link gezeigt');
    check($b->post('/verwaltung/assistent', ['aktion' => 'konto', 'login' => 'carla', 'display' => 'Doppelt', 'gruppe' => 'MFA'])->status === 422, 'doppelter Anmeldename: Fehler auf dem Schritt');
    // Schritt 3: Auswahl, Voraussetzungen zuerst, immer nur ein Auftrag
    $s = $b->get('/verwaltung/assistent?schritt=3')->body;
    check(str_contains($s, 'name="modul[]" value="fax"') && str_contains($s, 'QM &lt;b&gt;') && !str_contains($s, 'QM <b>') && str_contains($s, 'Gewählte installieren'), 'Schritt 3 zeigt verfügbare Module');
    check($b->post('/verwaltung/assistent', ['aktion' => 'module'])->status === 422 && $b->post('/verwaltung/assistent', ['aktion' => 'module', 'modul' => ['gibtsnicht']])->status === 422, 'ohne gültige Wahl kein Auftrag');
    $r = $b->post('/verwaltung/assistent', ['aktion' => 'module', 'modul' => ['fax', 'qm']]);
    check((string)$r->header('Location') === '/verwaltung/assistent?schritt=3' && json_decode((string)$env->db->setting('assistent.module'), true) === ['telefon', 'fax', 'qm'], 'Warteschlange: Telefon vor Fax ergänzt: ' . $env->db->setting('assistent.module'));
    check(mreq($env) === ['action' => 'installieren', 'id' => 'telefon', 'version' => '1.0.0'], 'erster Auftrag: ' . json_encode(mreq($env)));
    $r = $b->get('/verwaltung/assistent?schritt=3');
    check(str_contains((string)$r->header('Refresh'), 'schritt=3') && str_contains($r->body, 'noch 3 Module') && str_contains($r->body, 'wird installiert …') && mreq($env)['id'] === 'telefon', 'solange ein Auftrag läuft, kein zweiter; Seite lädt neu');
    // Der root-Dienst hat Telefon installiert: Status ändert sich, Auftrag ist abgeholt → nächstes Modul
    unlink($env->dir . '/anfragen/module.json');
    $st = json_decode((string)file_get_contents(ModuleAdmin::$state . '/status.json'), true);
    $st['installed'][] = array_shift($st['available']) ?: [];
    $tel = array_values(array_filter($st['available'], fn($m) => $m['id'] === 'telefon'))[0];
    $st['available'] = array_values(array_filter($st['available'], fn($m) => $m['id'] !== 'telefon'));
    $st['installed'] = [$tel + ['update' => null]];
    $st['available'][] = ['id' => 'fax', 'name' => 'Fax', 'version' => '1.0.0', 'description' => 'Papierloses Fax', 'path' => '/fax', 'source' => 'mitgeliefert', 'signed' => null, 'requires' => ['telefon']];
    file_put_contents(ModuleAdmin::$state . '/status.json', json_encode($st));
    $b->get('/verwaltung/assistent?schritt=3');
    check(in_array(mreq($env)['id'], ['fax', 'qm'], true) && !in_array('telefon', json_decode((string)$env->db->setting('assistent.module'), true), true), 'nach Telefon folgt das nächste Modul: ' . json_encode(mreq($env)));
    // Abschluss: merkt sich „durchlaufen“, Startseite bietet den Assistenten nicht mehr an
    $ende = $b->get('/verwaltung/assistent?schritt=6')->body;
    check(str_contains($ende, 'Fast geschafft') && str_contains($ende, 'Noch offen: ') && str_contains($ende, 'href="/verwaltung/einrichtung"') && $env->db->setting('assistent.fertig') === '1', 'Abschlussseite nennt Offenes');
    check(str_contains($b->get('/')->body, 'Datensicherung einrichten'), 'Offenes bleibt auch nach dem Durchlauf in der Liste „Ihr Start“');
    [$bert] = $env->user('bert');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($c->get('/verwaltung/assistent')->status !== 200, 'Assistent nur für die Verwaltung');
}

run_tests();
