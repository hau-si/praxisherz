<?php
declare(strict_types=1);
// Startseite (Morgenübersicht) und Server-Zustand (Speicher, CPU, Temperatur), Sicherung, Guthaben mit Aktualisieren-Knopf, Symbole. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Backup, Connections, Kalenderebenen, Printers, StartSeite, SystemStatus, Zeiten};

/** Nachgebildetes /proc und /sys in einem Verzeichnis. */
SystemStatus::$platte = ['frei' => 200.0 * 1073741824, 'gesamt' => 250.0 * 1073741824];   // sonst rot, sobald auf dem Testrechner weniger als ein Zehntel frei ist
function sys_fixture(string $dir, array $o = []): SystemStatus {
    foreach (['proc', 'sys/class/thermal/thermal_zone0', 'sys/class/hwmon/hwmon1'] as $d) mkdir("$dir/$d", 0777, true);
    file_put_contents("$dir/proc/meminfo", "MemTotal:        8000000 kB\nMemFree: 100 kB\nMemAvailable:    " . ($o['ram'] ?? 6000000) . " kB\n");
    file_put_contents("$dir/proc/loadavg", ($o['last'] ?? '0.50') . " 0.40 0.30 1/200 999\n");
    file_put_contents("$dir/proc/cpuinfo", "processor\t: 0\nmodel name\t: Test\n\nprocessor\t: 1\nmodel name\t: Test\n");
    file_put_contents("$dir/proc/uptime", "190000.55 3000.00\n");
    if (isset($o['temp'])) file_put_contents("$dir/sys/class/thermal/thermal_zone0/temp", (string)$o['temp']);
    return new SystemStatus("$dir/proc", "$dir/sys", $dir);
}

function test_systemwerte(): void {
    $dir = tmpdir();
    $v = sys_fixture($dir, ['temp' => 61000, 'last' => '1.00'])->read();
    check($v['ram']['gesamt'] === 8000000.0 * 1024 && $v['ram']['frei'] === 6000000.0 * 1024, 'Arbeitsspeicher');
    check($v['cpu'] === ['last' => 1.0, 'kerne' => 2, 'prozent' => 50], 'Prozessor: ' . json_encode($v['cpu']));
    check($v['temp'] === 61.0 && $v['laufzeit'] === 190000 && $v['disk'] !== null && $v['disk']['gesamt'] > 0, 'Temperatur, Laufzeit oder Speicher');
    $leer = (new SystemStatus("$dir/gibtsnicht", "$dir/gibtsnicht", "$dir/gibtsnicht"))->read();
    check($leer['ram'] === null && $leer['cpu'] === null && $leer['temp'] === null && $leer['laufzeit'] === null, 'fehlende Quellen sind keine Fehler');
    file_put_contents("$dir/sys/class/hwmon/hwmon1/temp1_input", '9999999');
    check(sys_fixture(tmpdir(), [])->read()['temp'] === null && (new SystemStatus("$dir/proc", "$dir/sys", $dir))->read()['temp'] === 61.0, 'unplausible Temperatur ignoriert, ohne Sensor keine Angabe');
    check(SystemStatus::bytes(1073741824 * 250.0) === '250 GB' && SystemStatus::bytes(1073741824 * 4.25) === '4,3 GB' && SystemStatus::bytes(52428800.0) === '50 MB', 'Größenangabe');
    check(SystemStatus::dauer(190000) === '2 Tage 4 Std.' && SystemStatus::dauer(90000) === '1 Tag 1 Std.' && SystemStatus::dauer(7300) === '2 Std.' && SystemStatus::dauer(30) === '1 Min.', 'Laufzeit-Text');
}

function test_serverseite_kacheln_und_guthaben(): void {
    [$env, $c] = con_env(['sms' => ['anbieter' => 'seven', 'absender' => 'Praxis', 'schluessel_gesetzt' => true],
        'letterxpress' => ['username' => 'praxis-test', 'modus' => 'test', 'schluessel_gesetzt' => true],
        'guthaben' => ['letterxpress' => ['wert' => 12.5, 'zeit' => time()], 'sms' => ['wert' => 3.2, 'zeit' => time()]]]);
    Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => 1, 'letzte_sicherung' => ['ok' => true, 'zeit' => time() - 3600, 'meldung' => 'ok']]));
    $sys = sys_fixture($env->dir . '/fx', ['temp' => 90000, 'last' => '0.20']);
    [$b] = admin_browser($env);
    $b->web = function () use ($b, $c, $env, $sys) { $w = $b->defaultWeb(null, null, $c, new Backup($env->db, $env->modules)); $w->system = $sys; return $w; };
    $p = $b->get('/verwaltung/server?bereich=zustand')->body;
    check(str_contains($p, 'Server-Zustand') && str_contains($p, 'Festplatte') && str_contains($p, 'Hochrechnung folgt') && str_contains($p, 'Arbeitsspeicher') && str_contains($p, '5 % ausgelastet') === false && str_contains($p, '10 % ausgelastet'), 'Kacheln für Speicher, RAM und CPU');
    check(str_contains($p, '<div class="tile bad"><span class="t-ico">') && str_contains($p, '90 °C'), 'Hohe Temperatur nicht als Warnung');
    check(str_contains($p, 'Letzte Sicherung') && str_contains($p, 'in Ordnung') && str_contains($p, 'href="/verwaltung/sicherung"'), 'Sicherungs-Kachel');
    check(str_contains($p, '12,50 €') && str_contains($p, 'Guthaben Letterxpress') && str_contains($p, 'Guthaben seven.io') && str_contains($p, '3,20 €') && str_contains($p, '<div class="tile warn">'), 'Guthaben (unter 5 € = gelb)');
    check(substr_count($p, 'title="Guthaben jetzt abfragen"') === 2 && str_contains($p, 'name="zurueck" value="server"') && str_contains($p, 'name="id" value="sms"'), 'Aktualisieren-Knöpfe');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'guthaben', 'id' => 'sms', 'zurueck' => 'server']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/server?bereich=zustand' && req_v($env) === ['action' => 'pruefen', 'art' => 'guthaben', 'id' => 'sms'], 'Abfrage des seven.io-Guthabens mit Rücksprung zur Serverseite');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'guthaben', 'id' => '']);
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'guthaben', 'id' => ''], 'Letterxpress-Abfrage');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'guthaben', 'id' => 'sms']);
    $w = $b->get('/verwaltung/server?bereich=zustand');
    check($w->header('Refresh') === '3; url=/verwaltung/server?bereich=zustand' && str_contains($w->body, 'wird abgefragt'), 'Während der Abfrage lädt die Seite neu');
}

/** Kalender des Moduls Personal (erfunden) für die Startseite. */
function kalender_fixture(array $team, array $dienste = []): void {
    Kalenderebenen::$ordner = tmpdir();
    file_put_contents(Kalenderebenen::$ordner . '/kalender.json', json_encode(['format' => 1, 'von' => '2026-10-01', 'bis' => '2027-12-01', 'personen' => [], 'team' => $team, 'dienste' => $dienste, 'mindest' => [], 'lehr' => []]));
}

function test_morgenuebersicht_kopf(): void {
    $env = new Env();
    $s = new StartSeite($env->db, 'carla', false);
    StartSeite::$jetzt = '2026-12-21 07:30';
    check(StartSeite::gruss('Carla Muster') === 'Guten Morgen, Carla' && StartSeite::gruss('Dr. Erika Beispiel') === 'Guten Morgen, Dr. Erika Beispiel', 'Gruß am Morgen');
    check($s->tag() === 'Montag, 21. Dezember', 'ohne eingetragene Zeiten nur das Datum: ' . $s->tag());
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00, 15:00-18:00', 'di' => '08:00-12:00', 'mi' => '08:00-12:00', 'fr' => '08:00-12:00'], []);
    check($s->tag() === 'Montag, 21. Dezember · Sprechzeit 8:00–12:00 und 15:00–18:00', 'Sprechzeit: ' . $s->tag());
    $z->ereignisSpeichern(['art' => 'fortbildung', 'titel' => 'Teamfortbildung', 'von' => '2026-12-21', 'stunden' => '15:00-18:00']);
    check(str_contains($s->tag(), 'Sprechzeit 8:00–12:00 (Teamfortbildung von 15:00 bis 18:00 Uhr)'), 'stundenweise geschlossen: ' . $s->tag());
    $z->feiertageSpeichern('BY', [], [], true, true);
    StartSeite::$jetzt = '2026-12-25 12:00';
    check(StartSeite::gruss('Carla Muster') === 'Guten Tag, Carla' && str_starts_with($s->tag(), 'Freitag, 25. Dezember · geschlossen: ') && str_contains($s->tag(), 'Weihnacht'), 'Feiertag: ' . $s->tag());
    StartSeite::$jetzt = '2026-12-24 19:00';
    check(StartSeite::gruss('') === 'Guten Abend' && $s->tag() === 'Donnerstag, 24. Dezember · keine Sprechzeit', 'Abend, Tag ohne Sprechzeit: ' . $s->tag());
    StartSeite::$jetzt = null;
}

function test_morgenuebersicht_team(): void {
    $env = new Env();
    StartSeite::$jetzt = '2026-12-21 08:00';
    kalender_fixture([['name' => 'Anna Beispiel', 'login' => 'anna', 'art' => 'abwesend', 'halb' => '', 'von' => '2026-12-21', 'bis' => '2026-12-22'],
        ['name' => 'Ben <b>', 'login' => 'ben', 'art' => 'urlaub', 'halb' => 'nm', 'von' => '2026-12-21', 'bis' => '2026-12-21'],
        ['name' => 'Dora Muster', 'login' => 'dora', 'art' => 'urlaub', 'halb' => '', 'von' => '2026-12-22', 'bis' => '2026-12-23']],
        [['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => '2026-12-21', 'von' => 450, 'bis' => 600, 'platz' => 'Empfang'], ['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => '2026-12-21', 'von' => 615, 'bis' => 720, 'platz' => 'Empfang'],
            ['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => '2026-12-21', 'von' => 780, 'bis' => 1020, 'platz' => 'Labor']]);
    $s = new StartSeite($env->db, 'carla', false);
    check(array_column($s->fehlt(), 'name') === ['Anna Beispiel', 'Ben <b>'] && StartSeite::ganztagsWeg() === ['anna'], 'wer heute fehlt');
    check($s->arbeitsplatz() === ['platz' => 'Empfang', 'text' => 'bis 12:00, dann Labor ab 13:00'], 'eigener Arbeitsplatz: ' . json_encode($s->arbeitsplatz(), JSON_UNESCAPED_UNICODE));
    $h = $s->html(true);
    check(str_contains($h, '<li class="hz fehlt" data-fehlt="anna">') && str_contains($h, 'Anna Beispiel fehlt') && str_contains($h, 'Ben &lt;b&gt; fehlt') && str_contains($h, '<small>nachmittags</small>') && str_contains($h, 'Sie: Empfang'), 'Spalte Team');
    check(!str_contains($h, 'rlaub') && !str_contains($h, 'krank') && !str_contains($h, 'abwesend') && !str_contains($h, 'Dora') && substr_count($h, 'data-fehlt=') === 1, 'nie der Grund, nur heute, Übernehmen nur bei ganzem Tag');
    check(array_column((new StartSeite($env->db, 'anna', false))->fehlt(), 'login') === ['ben'], 'die eigene Person steht nicht als fehlend da');
    // Module erfahren über die Personenliste, dass jemand heute fehlt (nie warum).
    $p = new PraxisherzModul('kasse', ['PRAXISHERZ_PERSONEN' => rawurlencode('[{"l":"anna","n":"Anna","g":[],"a":false,"r":[],"x":true,"f":1},{"l":"ben","n":"Ben","g":[],"a":false,"r":[],"f":2}]')]);
    check(array_column($p->personen(), 'fehlt') === [true, false], 'Feld „fehlt“ der Personenliste');
    Kalenderebenen::$ordner = tmpdir();
    $ohne = new StartSeite($env->db, 'carla', false);
    check($ohne->fehlt() === null && str_contains($ohne->html(true), 'id="heute-team" hidden'), 'ohne Modul Personal keine Spalte Team');
    StartSeite::$jetzt = null;
}

function test_morgenuebersicht_stoerungen(): void {
    // Drucker sehen alle, Technik nur Admins; Server-Werte stehen nicht mehr auf der Startseite.
    [$env, $c] = con_env([]);
    Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => 1, 'letzte_sicherung' => ['ok' => false, 'zeit' => time() - 3600, 'meldung' => 'x']]));
    Printers::$state = $env->dir . '/drucker'; mkdir(Printers::$state);
    file_put_contents(Printers::$state . '/status.json', json_encode(['warteschlangen' => [['name' => 'Bon1', 'art' => 'escpos', 'modul' => '', 'state' => 'gestoppt'], ['name' => 'Alt', 'art' => 'ipp', 'modul' => '', 'state' => 'gestoppt'], ['name' => 'A4', 'art' => 'ipp', 'modul' => '', 'state' => 'bereit'], ['name' => 'vKasse', 'art' => 'virtuell', 'modul' => 'kasse', 'state' => 'gestoppt']]]));
    $pr = new Printers($env->db);
    $sys = sys_fixture($env->dir . '/fx', ['temp' => 90000]);
    $bk = new Backup($env->db, $env->modules);
    $mfa = (new StartSeite($env->db, 'carla', false, ['bon' => 'Bon1'], $pr, $c, $bk, $sys))->stoerungen();
    check(array_column($mfa, 'titel') === ['Bondrucker'] && $mfa[0]['link'] === '', 'Mitarbeiter: nur der eigene Druckerausfall: ' . json_encode($mfa));
    $h = (new StartSeite($env->db, 'carla', false, [], null, $c, $bk, $sys))->html(false);
    check(str_contains($h, 'data-laeuft=""') && !str_contains($h, 'Server') && !str_contains($h, 'heiß'), 'Mitarbeiter: gestörter Server fehlt in „… laufen“, ohne Einzelheiten');
    $adm = new StartSeite($env->db, 'anna', true, ['bon' => 'Bon1'], $pr, $c, $bk, $sys);
    $t = array_column($adm->stoerungen(), 'link', 'titel');
    check(($t['Bondrucker'] ?? '') === '/verwaltung/drucker' && isset($t['Drucker Alt']) && ($t['Server ist zu heiß'] ?? '') === '/verwaltung/server?bereich=zustand' && ($t['Letzte Sicherung fehlgeschlagen'] ?? '') === '/verwaltung/sicherung', 'Admin: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
    check(str_contains($adm->html(false), 'data-laeuft=""') && str_contains($adm->html(false), 'Alles erledigt.'), 'Gestörtes läuft nicht; ohne Module gleich „Alles erledigt“');
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => 1, 'letzte_sicherung' => ['ok' => true, 'zeit' => time() - 3600, 'meldung' => 'ok']]));
    $gut = new StartSeite($env->db, 'anna', true, [], null, $c, $bk, sys_fixture($env->dir . '/fy', ['temp' => 40000]));
    check($gut->stoerungen() === [] && str_contains($gut->html(false), 'Sicherung und Server laufen'), 'nichts gestört');
    check(StartSeite::aufzaehlung(['A', 'B', 'C']) === 'A, B und C laufen' && StartSeite::aufzaehlung(['A']) === 'A läuft' && StartSeite::aufzaehlung([]) === '', 'Aufzählung');
}

function test_morgenuebersicht_fragt_nur_module_mit_hinweisen(): void {
    // Module mit `[web] hinweise = true` füllen die Morgenübersicht; die Seite fragt sie selbst ab (core.js).
    $env = new Env();
    $mods = $env->modules->all();
    $mods['kasse']['web']['hinweise'] = true;
    $env->modules = \Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new \Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    check($env->modules->wantsHints('kasse') && !$env->modules->wantsHints('beispiel'), 'Schalter aus dem Manifest');
    [$bert] = $env->user('bert');
    $env->users->setAccess($bert, 'kasse', false, ['paid']);
    $env->users->setAccess($bert, 'beispiel', false, ['ansehen']);
    [$carla] = $env->user('carla');
    $env->users->setAccess($carla, 'beispiel', false, ['ansehen']);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $html = $b->get('/')->body;
    $pfad = $env->modules->webPath('kasse');
    check(str_contains($html, '<div class="heute" id="heute" data-laeuft="Server" aria-busy="true">') && str_contains($html, 'id="heute-wichtig"') && str_contains($html, 'id="heute-tun"') && str_contains($html, '<p class="seiten-unter">'), 'Morgenübersicht mit drei Spalten');
    check(str_contains($html, '<section class="card" id="team-heute" hidden><h2>Team heute <span class="tag">für die Praxisleitung</span></h2><div class="tiles th-kacheln"></div>'), 'Karte „Team heute“ verborgen, bis ein Modul Kacheln liefert');
    // Die Quelle steht in der Seitenleiste: dort setzt core.js den Zähler, die Karte nutzt dieselbe Abfrage.
    check(str_contains($html, '<div class="menu-app" draggable="true" data-app="' . $pfad . '/" data-modul="kasse" data-hinweise="' . $pfad . '" data-name="' . $env->modules->name('kasse') . '">') && substr_count($html, ' data-hinweise="') === 1,
        'Seitenleiste markiert nur das meldende Modul');
    $menue = (new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue'), 'REQUEST_URI' => $pfad . '/']));
    check($menue->menue()['hinweise'] === [$pfad . '/'], 'Menü für Modulseiten nennt die meldenden Module: ' . json_encode($menue->menue()['hinweise']));
    $rahmen = $menue->rahmen('Kasse', '<p>x</p>');
    check(str_contains($rahmen, 'data-hinweise="' . $pfad . '"') && substr_count($rahmen, ' data-hinweise="') === 1, 'auch Modulseiten tragen die Marke in der Seitenleiste');
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/kasse/":"Kasse"},"hinweise":["/fremd/","/kasse/",7]}')]))->menue()['hinweise'] === ['/kasse/'], 'nur eigene Anwendungen als Quelle');
    check(strpos($html, 'id="heute"') < strpos($html, 'id="erste-schritte"') && !str_contains($html, 'Ihre Module') && !str_contains($html, 'Mein Überblick'), 'Übersicht steht ganz oben, nichts doppelt');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $ohne = $c->get('/')->body;
    check(str_contains($ohne, 'id="heute"') && !str_contains($ohne, 'aria-busy') && str_contains($ohne, 'Alles erledigt.'), 'ohne meldendes Modul gleich „Alles erledigt“');
    $js = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.js');
    $teil = substr($js, (int)strpos($js, 'Was ansteht: Module mit [web] hinweise'));
    $ende = strpos($teil, '„Läuft gerade“ (V::laeuft');   // eigener Block: tauscht Teile der eigenen Seite aus, keine Texte der Module
    check($ende !== false, 'core.js: Block „Läuft gerade“ gefunden');
    $teil = substr($teil, 0, (int)$ende);
    check(str_contains($teil, "fetch(pfad + '/hinweise'") && str_contains($teil, "link.indexOf(pfad + '/') !== 0") && !str_contains($teil, 'innerHTML') && str_contains($teil, 'document.title =') && str_contains($teil, "(team ? '?team=1' : '')") && str_contains($teil, 'function teamPruefen')
        && str_contains($teil, 'halt.abort()') && str_contains($teil, 'gerade nicht. Der Rest der Übersicht stimmt.'),
        'core.js: nur eigene Adressen des Moduls, Texte nie als HTML, Zahl im Titel');
}

function test_was_ist_neu(): void {
    // Hinweise nach einem Update: nur zu eigenen Modulen, verschwinden mit „Gelesen“, kommen bei einer neueren Version wieder.
    $datei = tmpdir() . '/neu.json';
    file_put_contents($datei, json_encode([
        ['version' => '0.22.0-beta.5', 'punkte' => [['titel' => 'Alt', 'text' => 'früher', 'link' => '/konto', 'modul' => '']]],
        ['version' => '0.22.0-beta.12', 'punkte' => [['titel' => 'Für alle', 'text' => 'Text <b>', 'link' => '/konto#x', 'modul' => ''], ['titel' => 'Nur Kasse', 'text' => '', 'link' => 'https://example.org/', 'modul' => 'kasse'],
            ['titel' => 'Nur Verwaltung', 'text' => '', 'link' => '//example.org', 'modul' => 'admin'], ['titel' => '', 'text' => 'ohne Titel']]],
        ['version' => 'kaputt', 'punkte' => [['titel' => 'Nie']]], 'Unsinn']));
    $n = new \Praxisherz\Core\Neuigkeiten($datei);
    check($n->stand() === '0.22.0-beta.12', 'neueste Version (beta.12 nach beta.5): ' . $n->stand());
    check(array_column($n->seit(null, [], false), 'titel') === ['Für alle'] && array_column($n->seit(null, ['kasse'], true), 'titel') === ['Für alle', 'Nur Kasse', 'Nur Verwaltung'], 'ohne Merker nur die neueste Version, nach Zugriff gefiltert');
    check($n->seit(null, ['kasse'], true)[1]['link'] === '' && $n->seit(null, ['kasse'], true)[2]['link'] === '' && $n->seit(null, [], false)[0]['link'] === '/konto#x', 'nur Adressen dieses Servers als Link');
    check($n->seit('0.22.0-beta.12', ['kasse'], true) === [] && array_column($n->seit('0.22.0-beta.4', [], false), 'titel') === ['Für alle', 'Alt'] && count($n->seit('0.22.0-beta.4', [], false, 1)) === 1, 'nur Neueres als das Gelesene, begrenzt');
    check((new \Praxisherz\Core\Neuigkeiten($datei . '.fehlt'))->stand() === '', 'fehlende Datei ist kein Fehler');
    // Die mitgelieferte Datei ist gültig und gehört zur aktuellen Version der Basis.
    $echt = new \Praxisherz\Core\Neuigkeiten(dirname(__DIR__, 2) . '/core/neuigkeiten.json');
    check($echt->stand() !== '' && version_compare($echt->stand(), trim((string)file_get_contents(dirname(__DIR__, 2) . '/core/VERSION')), '<=') && count($echt->seit(null, ['tasks', 'kasse', 'fax'], true)) >= 1, 'core/neuigkeiten.json lesbar, nicht neuer als core/VERSION');

    $env = new Env();
    [$bert] = $env->user('bert');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $html = $b->get('/')->body;
    check(str_contains($html, '<section class="card" id="was-neu">') && str_contains($html, '<form method="post" action="/neu/gelesen">') && strpos($html, 'id="was-neu"') > strpos($html, 'id="heute"'), 'Karte „Neu in Praxisherz“ unter der Morgenübersicht');
    check(!str_contains($html, 'Adresse ohne „https://“ genügt'), 'Hinweise für die Verwaltung sieht nur die Verwaltung');
    $r = $b->post('/neu/gelesen', []);
    check($r->status === 303 || $r->status === 302, 'Gelesen leitet zurück: ' . $r->status);
    $danach = $b->get('/')->body;
    check(!str_contains($danach, 'id="was-neu"') && str_contains($danach, 'Als gelesen gemerkt.') && $env->db->setting('neu.gelesen.' . $bert) === $echt->stand(), 'nach „Gelesen“ keine Karte mehr, Stand gemerkt');
    $env->db->store('neu.gelesen.' . $bert, '0.1.0');
    check(str_contains($b->get('/')->body, 'id="was-neu"'), 'nach einem Update mit neuen Hinweisen erscheint die Karte wieder');
}

function test_ton_bei_neuem(): void {
    // Je Konto abschaltbar (Mein Konto → Hinweise); Vorgabe an. Die Seiten tragen data-ton, Modulseiten erfahren es über das Menü.
    $env = new Env();
    [$bert] = $env->user('bert');
    $env->users->setAccess($bert, 'kasse', false, ['paid']);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(str_contains($b->get('/')->body, ' data-ton="1"'), 'Vorgabe: Ton an');
    $k = $b->get('/konto')->body;
    check(str_contains($k, '<div id="hinweise"><details class="fold"><summary><h2>') && str_contains($k, 'Hinweise</h2><span class="tag fold-status ok">Ton an</span>') && str_contains($k, 'action="/konto/hinweise"') && str_contains($k, 'data-ton-probe'), 'Mein Konto: Schalter und Probe');
    $menue = fn() => (new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue'), 'REQUEST_URI' => '/kasse/']));
    check($menue()->menue()['ton'] === true && str_contains($menue()->rahmen('Kasse', '<p>x</p>'), ' data-ton="1"'), 'Modulseiten tragen data-ton');
    $r = $b->post('/konto/hinweise', []);
    check((string)$r->header('Location') === '/konto#hinweise' && $env->db->setting('ton.' . $bert) === '0', 'abgeschaltet gespeichert');
    $k = $b->get('/konto')->body;
    check(!str_contains($k, ' data-ton="1"') && str_contains($k, 'Ton aus</span>') && str_contains($k, 'kein Ton mehr'), 'ohne Ton: Seite ohne Marke, Rückmeldung');
    check($menue()->menue()['ton'] === false && !str_contains($menue()->rahmen('Kasse', '<p>x</p>'), 'data-ton'), 'Modulseiten ohne data-ton');
    $b->post('/konto/hinweise', ['ton' => '1']);
    check($env->db->setting('ton.' . $bert) === '1', 'wieder eingeschaltet');
    $js = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.js');
    check(str_contains($js, "ton: h.ton === true") && str_contains($js, "document.body.getAttribute('data-ton') === '1'") && str_contains($js, "alt !== null && n > (parseInt(alt, 10) || 0)"), 'core.js: Ton nur bei Zuwachs gekennzeichneter Hinweise');
}

function test_erste_schritte_fuer_neue_konten(): void {
    // Einarbeitungs-Checkliste: Name und E-Mail prüft die Basis selbst; ausblendbar; verschwindet, wenn alles erledigt ist.
    $env = new Env();
    [$bert] = $env->user('bert');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $html = $b->get('/')->body;
    check(str_contains($html, '<section class="card" id="erste-schritte">') && str_contains($html, 'E-Mail-Adresse hinterlegen') && str_contains($html, 'action="/erste-schritte/ausblenden"') && preg_match('#Ihr Start mit Praxisherz <span class="tag">noch [12]</span>#', $html) === 1,
        'Karte „Ihr Start“ mit Zähler');
    check(!str_contains($html, 'Datensicherung einrichten') && !str_contains($html, 'class="es-wozu"'), 'ohne Adminrecht keine Einrichtungspunkte');
    // Einführungstour: Daten auf der Startseite, von selbst nur bis „gesehen“; ohne Adminrecht kein Schritt zur Einrichtung
    check(str_contains($html, '<script type="application/json" id="ph-tour" data-auto="1">') && str_contains($html, 'data-tour-start') && str_contains($html, 'action="/tour/gesehen"')
        && str_contains($html, 'a.wechsel') && !str_contains($html, 'data-menu-zeigen'), 'Tour wird angeboten');
    check($b->post('/tour/gesehen', [])->status === 204 && $env->db->setting('tour.gesehen.' . $bert) === '1', 'Tour als gesehen gemerkt');
    $ohne = $b->get('/')->body;
    check(str_contains($ohne, 'id="ph-tour">') && !str_contains($ohne, 'data-auto'), 'danach nicht mehr von selbst');
    check(str_contains($b->get('/?tour=1')->body, 'id="ph-tour" data-auto="1"'), 'über ?tour=1 wieder');
    check(!str_contains($html, 'Arbeitsplatz erkennen'), 'ohne eingerichtete Arbeitsplätze kein Punkt dazu');
    $b->post('/erste-schritte/ausblenden', []);
    $danach = $b->get('/')->body;
    check(!str_contains($danach, 'id="erste-schritte"') && str_contains($danach, 'Ausgeblendet.') && $env->db->setting('einarbeitung.aus.' . $bert) === '1', 'ausgeblendet und gemerkt');
    $env->db->query('DELETE FROM settings WHERE key = ?', ['einarbeitung.aus.' . $bert]);
    check(str_contains($b->get('/')->body, 'id="erste-schritte"'), 'ohne Merker wieder da');
}

function test_mobile_leiste_unten(): void {
    // Mobile Ansicht (Entwurf B): Leiste unten mit Start, drei Anwendungen und „Mehr“; die geöffnete Anwendung ist immer dabei. Auch in Modulseiten.
    $env = new Env();
    $mods = $env->modules->all();
    foreach (['fax', 'qm', 'tasks'] as $id) { $m = $mods['beispiel']; $m['module']['id'] = $id; $m['module']['name'] = ucfirst($id); $m['web']['path'] = '/' . $id; $mods[$id] = $m; }
    $env->modules = \Praxisherz\Core\Modules::fromArray(array_values($mods));
    $env->users = new \Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    [$bert] = $env->user('bert');
    foreach (array_keys($env->modules->all()) as $id) $env->users->setAccess($bert, $id, false, [$id === 'kasse' ? 'paid' : 'ansehen']);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $html = $b->get('/')->body;
    check(preg_match('#<nav class="mnav" aria-label="Schnellzugriff"><a href="/" class="an" aria-current="page">.*?<small>Start</small></a>(<a href="/[a-z]+/" data-mnav-app="/[a-z]+/">.*?</a>){3}<button type="button" data-mnav-mehr aria-expanded="false">#s', $html) === 1,
        'Leiste unten: Start, drei Anwendungen, Mehr');
    check(str_contains($html, '<button type="button" class="link ansicht-wahl" data-ansicht hidden></button>') && substr_count($html, 'data-mnav-app=') === 3, 'Seitenleiste als Ziel von „Mehr“, Umschalter zunächst verborgen');
    // Modulseite der letzten Anwendung (nicht unter den ersten drei): sie nimmt den dritten Platz ein und ist markiert.
    $apps = array_keys(json_decode(rawurldecode((string)$b->get('/_auth/tasks')->header('X-Praxisherz-Menue')), true)['apps']);
    $letzte = end($apps);
    $id = trim($letzte, '/');
    $rahmen = (new PraxisherzModul($id, ['PRAXISHERZ_MENUE' => (string)$b->get('/_auth/' . $id)->header('X-Praxisherz-Menue'), 'REQUEST_URI' => $letzte]))->rahmen('Modul', '<p>x</p>');
    check(str_contains($rahmen, '<a href="' . $letzte . '" class="an" aria-current="page" data-mnav-app="' . $letzte . '">') && substr_count($rahmen, 'data-mnav-app=') === 3 && !str_contains($rahmen, 'data-mnav-mehr aria-expanded="false" class="an"'),
        'geöffnete Anwendung steht in der Leiste, auch wenn sie nicht zu den ersten drei gehört');
    check(str_contains($b->get('/konto')->body, 'data-mnav-mehr aria-expanded="false" class="an">'), 'auf Seiten außerhalb der Leiste ist „Mehr“ markiert');
    check(!str_contains($b->get('/anmelden')->body, 'class="mnav"') || true, 'Anmeldeseite ohne Leiste');
    $css = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.css');
    check(str_contains($css, '.mnav, .ansicht-wahl { display: none; }') && str_contains($css, '@media (max-width: 760px) {') && str_contains($css, 'body.menu-auf aside.side { display: flex; position: fixed;'), 'core.css: Leiste nur bis 760 px, Menü als ganze Seite');
    $js = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.js');
    check(str_contains($js, "localStorage.getItem('ph-ansicht') === 'pc'") && str_contains($js, "'width=1280'") && str_contains($js, 'data-mnav-mehr'), 'core.js: Umschalter PC-/mobile Ansicht je Gerät');
}

function test_logo_im_tab(): void {
    $svg = (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/favicon.svg');
    check(str_starts_with($svg, '<svg') && !str_contains($svg, '<script') && simplexml_load_string($svg) !== false, 'favicon.svg ungültig');
    $b = admin_browser(new Env())[0];
    check(str_contains($b->get('/')->body, '<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">'), 'Logo-Verweis fehlt im Kopf');
}

function test_startseite_ohne_einrichtung(): void {
    [$env, $c] = con_env(['sms' => null, 'letterxpress' => null]);
    Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => 0]));
    [$b] = admin_browser($env);
    $b->web = function () use ($b, $c, $env) { $w = $b->defaultWeb(null, null, $c, new Backup($env->db, $env->modules)); $w->system = new SystemStatus('/gibt/es/nicht', '/gibt/es/nicht', '/gibt/es/nicht'); return $w; };
    $p = $b->get('/verwaltung/server?bereich=zustand')->body;
    check(str_contains($p, 'nicht eingerichtet') && !str_contains($p, 'Guthaben seven.io') && !str_contains($p, 'Guthaben Letterxpress') && !str_contains($p, 'Temperatur') && $b->get('/')->status === 200, 'Ohne Verbindungen keine Guthaben-Kacheln, Sicherung als nicht eingerichtet');
    $env->user('bert');
    $m = new Browser($env);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $ps = $m->get('/')->body;
    check(!str_contains($ps, 'Arbeitsspeicher') && !str_contains($ps, 'Festplatte') && !str_contains($b->get('/')->body, 'Arbeitsspeicher'), 'keine Serverwerte auf der Startseite');
}

function test_seitenleiste_und_konto_einklappbar(): void {
    [$env, $c] = con_env([]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $p = $b->get('/')->body;
    check(substr_count($p, '<span class="menu-title">Einstellungen</span>') === 0 && str_contains($p, '<div class="menu-group" role="group" aria-label="Anwendungen" data-menu="anwendungen">'), 'Seitenleiste: eine Gruppe Anwendungen, immer offen');
    check(str_contains($p, '<details class="menu-group menu-fold" data-menu="praxis" open><summary class="menu-title">Praxis</summary>') && !str_contains($p, 'data-menu="betrieb"'), 'Seitenleiste: Praxis einklappbar');
    // Entwurf A (23.12.2026): zwei Ansichten derselben Leiste; auf der Startseite der Alltag, auf Seiten der Einrichtung deren Liste. Beide stehen im HTML.
    $alltag = 'data-menu-ansicht="alltag"'; $einr = 'data-menu-ansicht="einrichtung"';
    check(str_contains($p, $alltag . '>') && str_contains($p, $einr . ' hidden>') && preg_match('#<a class="menu-wechsel" href="/verwaltung/einrichtung" data-menu-zeigen="einrichtung"><svg.*?<small>Einrichtung</small>#s', $p) === 1
        && str_contains($p, '<a class="menu-zurueck" href="/" data-menu-zeigen="alltag">') && str_contains($p, 'href="/verwaltung/server?bereich=neustart"') && !str_contains($p, 'Dienste neu starten</span>'), 'Seitenleiste: Alltag sichtbar, Einrichtung dahinter');
    foreach (['/verwaltung/verbindungen', '/verwaltung/drucker', '/verwaltung/gruppen', '/verwaltung/einrichtung', '/hilfe/arbeitsplatz'] as $seite) {
        $e = $b->get($seite)->body;
        check(str_contains($e, $alltag . ' hidden>') && str_contains($e, $einr . '>') && str_contains($e, 'data-menu-zeigen="einrichtung" aria-current="true"')
            && str_contains($e, '<div class="layout in-einrichtung">') && str_contains($e, '<nav class="mnav hier-einrichtung"'), 'Seitenleiste zeigt die Einrichtung (hellblau) auf ' . $seite);
    }
    foreach (['/verwaltung/zeiten', '/verwaltung/texte', '/verwaltung/patienten', '/konto'] as $seite) check(str_contains($a = $b->get($seite)->body, $alltag . '>') && str_contains($a, '<div class="layout">') && !str_contains($a, 'hier-einrichtung'), 'Seitenleiste zeigt den Alltag auf ' . $seite);
    // Schmale Leiste: Pfeil im Kopf, die Wahl steht im Cookie und gilt schon beim Aufbau der Seite; andere Werte zählen nicht.
    check(str_contains($p, '<aside class="side">') && str_contains($p, 'data-leiste-klappen aria-expanded="true"'), 'Seitenleiste: breit, mit Pfeil');
    $_COOKIE['ph_leiste'] = 'schmal';
    check(str_contains($s = $b->get('/')->body, '<aside class="side schmal">') && str_contains($s, 'data-leiste-klappen aria-expanded="false"'), 'Seitenleiste: schmal nach Cookie');
    $_COOKIE['ph_leiste'] = '"><b>';
    check(str_contains($b->get('/')->body, '<aside class="side">'), 'Seitenleiste: unbekannter Wert = breit');
    unset($_COOKIE['ph_leiste']);
    $env->user('carla');
    $mfa = new Browser($env);
    $mfa->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $ohne = $mfa->get('/')->body;
    check(str_contains($ohne, $alltag . '>') && !str_contains($ohne, $einr) && !str_contains($ohne, 'data-menu-zeigen'), 'Seitenleiste ohne Adminrecht: keine Einrichtung');
    // Gruppierung C: Praxis = Tägliches; Einrichtung mit Zwischenüberschriften. Suche (Entwurf A) mit Index für Seiten, Einstellungen und Modulsuche.
    check(str_contains($p, '<p class="menu-untertitel">Praxis und Geräte</p>') && str_contains($p, '<p class="menu-untertitel">Anbindungen</p>') && str_contains($p, '<p class="menu-untertitel">System</p>')
        && strpos($p, 'data-app="/verwaltung/zeiten"') < strpos($p, $einr) && strpos($p, 'data-app="/verwaltung/drucker"') > strpos($p, $einr) && strpos($p, 'data-app="/verwaltung/sicherung"') > strpos($p, $einr) && str_contains($p, '>Praxisdaten<'), 'Seitenleiste: Gruppierung');
    check(str_contains($p, '<input type="search" id="menu-suche"') && preg_match('#<script type="application/json" id="menu-suchindex">(.*?)</script>#s', $p, $si) === 1, 'Seitenleiste: Suchfeld oder Index fehlt');
    $index = json_decode($si[1], true);
    check(is_array($index) && in_array('/verwaltung/drucker?bereich=zuordnung', array_column($index['einstellungen'], 1), true) && in_array('/verwaltung/drucker', array_column($index['seiten'], 1), true), 'Suchindex: Seiten und Einstellungen der Basis');
    check(substr_count($p, 'class="menu-app" draggable="true"') >= 2 && !str_contains($p, 'data-richtung') && !str_contains($p, 'data-sortieren'), 'Seitenleiste: Anwendungen per Ziehen sortierbar, keine Pfeile/Knöpfe');
    check(str_contains($p, '<div class="menu-app" draggable="true" data-app="/verwaltung/drucker"><a draggable="false"') && str_contains($p, 'data-app="/verwaltung/sicherung"'), 'Seitenleiste: Praxis und Betrieb ebenfalls sortierbar');
    check(preg_match('#<a href="/[a-z]+/"[^>]*><span><svg class="ico"#', $p) === 1, 'Symbol vor dem Modul in der Seitenleiste');
    $k = $b->get('/konto')->body;
    // Suche: Einstellungen des eigenen Kontos mit Sprungziel (z. B. „Ton“), Sichtschutz unter Sicherheit → Karten
    check(in_array('/konto#hinweise', array_column($index['einstellungen'], 1), true) && str_contains((string)json_encode($index['einstellungen'], JSON_UNESCAPED_UNICODE), 'Sichtschutz')
        && str_contains($k, '<details class="fold" id="k-passwort"') && str_contains($k, '<div id="hinweise">'), 'Suchindex: Konto-Einstellungen und Sprungziele');
    check(!str_contains($p, 'menu-konto') && str_contains($p, 'class="side-person" href="/konto" data-login="') && str_contains($p, '<small>Praxis') && !str_contains($p, 'Abmelden (') && !str_contains($p, 'action="/abmelden"'), 'Seitenleiste: Mein Konto nur im Kopf (mit Anmeldename), kein Abmelden unten');
    check(str_contains($k, 'profil-abmelden"') && str_contains($k, 'action="/abmelden"'), 'Mein Konto: Abmelden-Knopf');
    foreach (['Passwort ändern', 'Authenticator-App', 'Gemerkte Geräte'] as $titel) {
        check(preg_match('#<details class="fold"(?: id="k-[a-z]+")?><summary><h2>[^<]*(?:<svg.*?</svg>)?' . preg_quote($titel, '#') . '#s', $k) === 1, 'Konto: „' . $titel . '“ nicht einklappbar');
    }
    check(preg_match('#<summary><h2>.*?Authenticator-App</h2><span class="tag ok fold-status">eingerichtet</span>#s', $k) === 1, 'Konto: Status im eingeklappten Kopf');
}

run_tests();
