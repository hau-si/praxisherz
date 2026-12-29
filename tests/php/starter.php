<?php
declare(strict_types=1);
// Zentraler Arbeitsplatz-Starter: Schlüssel, Prüfpfad für nginx, Seite „Arbeitsplätze“, Paket. Nur erfundene Testdaten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Modules, Starter, Web};

function st_env(): array {
    $env = new Env();
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id === 'kasse') $m['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse'], ['aktion' => 'kasse-igel', 'label' => 'IGeL <b>']];
        $mods[] = $m;
    }
    $env->modules = Modules::fromArray($mods);
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0 && is_file($crt), 'Testzertifikat nicht erzeugt');
    copy($crt, $env->dir . '/ca.crt');   // Zertifizierungsstelle neben server.crt (im Test dasselbe selbstsignierte Zertifikat)
    $st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt);
    return [$env, $st];
}

function st_web(Env $env, Starter $st, $b): void {
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
}

/** Freigegebener PC an der Adresse des Testbrowsers: Ohne ihn nützt der Starter-Schlüssel nichts (pc_freigabe.php). */
function st_pc(Env $env, Browser $b): void {
    $env->db->query('INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,ip,erstellt) VALUES(?,?,?,?,?,?,?)', [str_repeat('9', 16), 'PC', 'PC', 'windows', hash('sha256', 'pc'), $b->ip, time()]);
}

function test_schluessel(): void {
    [$env, $st] = st_env();
    check(!$st->exists() && !$st->verify('Bearer x'), 'ohne Schlüssel darf nichts durch');
    $k = $st->key();
    check(preg_match('/^[0-9a-f]{64}$/D', $k) === 1 && $st->key() === $k, 'Schlüssel nicht stabil');
    check(!str_contains((string)$env->db->setting('starter:schluessel'), $k), 'Schlüssel im Klartext gespeichert');
    check($st->verify('Bearer ' . $k) && !$st->verify($k) && !$st->verify('Bearer ' . substr($k, 1)) && !$st->verify('Bearer '), 'Prüfung');
    $neu = $st->renew();
    check($neu !== $k && !$st->verify('Bearer ' . $k) && $st->verify('Bearer ' . $neu), 'Erneuern');
}

function test_pruefpfad(): void {
    [$env, $st] = st_env();
    $b = admin_browser($env)[0]; st_web($env, $st, $b); st_pc($env, $b);
    $k = $st->key();
    check($b->get('/_starter-pruefen', ['authorization' => 'Bearer ' . $k])->status === 204, 'richtiger Schlüssel');
    check($b->get('/_starter-pruefen', ['authorization' => 'Bearer falsch'])->status === 401, 'falscher Schlüssel');
    check($b->get('/_starter-pruefen')->status === 401, 'ohne Kopf');
    for ($i = 0; $i < 12; $i++) $b->get('/_starter-pruefen', ['authorization' => 'Bearer falsch' . $i]);
    check($b->get('/_starter-pruefen', ['authorization' => 'Bearer ' . $k])->status === 429, 'Bremse nach Fehlversuchen');
}

function test_patient_oeffnen(): void {
    // Aufruf „Patientenübersicht“ aus T2med: die Basis reicht weiter oder erklärt, was fehlt – nie die Fehlerseite des Webservers.
    $env = new Env();
    $mods = array_values($env->modules->all());
    $b = new Browser($env);
    check($b->get('/patient-oeffnen')->status === 303 && $b->last->header('Location') === '/anmelden?weiter=%2Fpatient-oeffnen', 'nicht angemeldet: nach der Anmeldung geht es hier weiter: ' . $b->last->header('Location'));
    [$b] = admin_browser($env);
    $b->get('/patient-oeffnen');
    check($b->last->status === 200 && str_contains($b->last->body, 'muss das Modul Telefon installiert sein') && str_contains($b->last->body, 'data-launch-ende'), 'ohne Modul Telefon');
    $t = $mods[1]; $t['module']['id'] = 'telefon'; $t['module']['name'] = 'Telefon'; $t['web']['path'] = '/telefon'; $t['starters'] = [['aktion' => 'telefon-patient', 'label' => 'Patientenübersicht']];
    $env->modules = Modules::fromArray([...$mods, $t]);
    $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    check($b->get('/patient-oeffnen')->status === 303 && $b->last->header('Location') === '/telefon/patient', 'weiter ins Telefon: ' . $b->last->status . $b->last->header('Location'));
    $env->user('carla');
    $c = new Browser($env, '192.0.2.31');
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $c->get('/patient-oeffnen');
    check($c->last->status === 200 && str_contains($c->last->body, 'fehlt Ihnen der Zugang zum Modul Telefon') && !str_contains($c->last->body, 'im Verzeichnis suchen'), 'ohne Zugang zum Telefon: Erklärung');
}

function test_aufruf_je_modul(): void {
    // Einrichtung → T2med → Zugang je Modul: Kasse auf GDT ⇒ Prüfpfad /_starter-pruefen/kasse nur mit GDT-Datei des Agents.
    [, $c] = con_env(['t2med_zugang' => ['kasse' => ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false, 'freigabe' => ''], 'beispiel' => ['gdt' => false, 'aufruf' => true]]]);
    [$env, $st] = st_env();
    $b = admin_browser($env)[0];
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, $c, null, null, null, null, null, null, $st);
    st_pc($env, $b);
    $k = $st->key();
    check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer ' . $k])->status === 403, 'Aufruf der Kasse trotz GDT erlaubt');
    check($b->get('/_starter-pruefen/beispiel', ['authorization' => 'Bearer ' . $k])->status === 204, 'anderes Modul gesperrt');
    check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer falsch'])->status === 401, 'falscher Schlüssel');
    check($env->db->setting('t2med.gdt.gesehen') === null, 'ohne GDT-Aufruf gilt T2med über GDT nicht als verbunden');
    // GDT: nur der Agent mit GDT-Datei (Kopf X-Praxisherz-Weg) darf; FHIR-Module nie mit diesem Kopf.
    check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'gdt'])->status === 204, 'GDT-Aufruf der Kasse abgelehnt');
    check($env->db->setting('t2med.gdt.gesehen') === '1', 'erster GDT-Aufruf: T2med gilt als verbunden');
    check($b->get('/_starter-pruefen/beispiel', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'gdt'])->status === 403, 'GDT-Aufruf bei FHIR erlaubt');
    // Beide Haken: Deep Link und GDT-Datei gehen nebeneinander; die alte Einstellung (weg = gdt mit übrigem aufruf = true) bleibt nur GDT.
    foreach ([[['gdt' => true, 'aufruf' => true], 204, 204], [['gdt' => true, 'aufruf' => true, 'ohne' => true, 'freigabe' => '2027-01-15'], 204, 204], [['gdt' => true, 'aufruf' => false, 'ohne' => true, 'freigabe' => '2027-01-15'], 403, 204],
        [['gdt' => false, 'aufruf' => true, 'ohne' => true, 'freigabe' => '2027-01-15'], 204, 403], [['gdt' => false, 'aufruf' => false], 403, 403], [['weg' => 'gdt', 'aufruf' => true], 403, 204]] as [$z, $link, $datei]) {
        [, $cz] = con_env(['t2med_zugang' => ['kasse' => $z]]);
        $b->web = fn() => new Web($env->config, $env->db, $env->users, new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
            static fn(string $uri) => '<svg/>', null, null, $cz, null, null, null, null, null, null, $st);
        check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer ' . $k])->status === $link, 'Deep Link: ' . json_encode($z));
        check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'gdt'])->status === $datei, 'GDT-Datei: ' . json_encode($z));
    }
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, $c, null, null, null, null, null, null, $st);
    // Links tel:… der PCs (Kopf X-Praxisherz-Weg: tel): nur für das Telefon-Modul, und nur wenn es installiert ist.
    check($b->get('/_starter-pruefen/kasse', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'tel'])->status === 403, 'tel-Link an ein anderes Modul erlaubt');
    check($b->get('/_starter-pruefen/telefon', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'tel'])->status === ($env->modules->has('telefon') ? 204 : 403), 'tel-Link: Telefon-Modul');
    check($b->get('/_starter-pruefen/telefon', ['authorization' => 'Bearer falsch', 'x-praxisherz-weg' => 'tel'])->status === 401, 'tel-Link mit falschem Schlüssel');
    // Die Prüfung nennt die Rechner, deren Agent gerade von dieser Adresse aus arbeitet – nur sie bekommen Anrufer und Akte
    foreach ([['a', '192.0.2.10', 0], ['b', '192.0.2.11', 0], ['c', '192.0.2.10', 3600]] as [$x, $ip, $alt])
        $env->db->query('INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,ip,zuletzt,erstellt) VALUES(?,?,?,?,?,?,?,?)', [str_repeat($x, 16), "PC $x", "PC$x", 'windows', hash('sha256', $x), $ip, time() - $alt, time()]);
    $env->modules = Modules::fromArray([...array_values($env->modules->all()), ['module' => ['id' => 'telefon', 'name' => 'Telefon', 'version' => '1'], 'web' => ['path' => '/telefon']] + array_values($env->modules->all())[0]]);
    st_web($env, $st, $b);
    $r = $b->get('/_starter-pruefen/telefon', ['authorization' => 'Bearer ' . $k, 'x-praxisherz-weg' => 'tel']);
    check($r->status === 204 && $r->header('X-Praxisherz-Plaetze') === str_repeat('a', 16), 'nur verbundene Rechner dieser Adresse: ' . $r->status . ' ' . json_encode($r->header('X-Praxisherz-Plaetze')));
    // Die Aktion bleibt im Paket: Der Agent schickt die GDT-Datei an /starter/kasse.
    $zip = $b->get('/verwaltung/arbeitsplaetze/linux.zip');
    check($zip->status === 200 && str_contains($zip->body, '"/starter/kasse"'), 'Paket ohne die GDT-Aktion');
}

function test_seite_und_paket(): void {
    [$env, $st] = st_env();
    [$b] = admin_browser($env); st_web($env, $st, $b);
    check($b->get('/verwaltung/arbeitsplaetze')->status === 303, 'alte Starter-Seite leitet zu den Arbeitsplätzen');
    $page = $b->get('/hilfe/arbeitsplatz');
    check($page->status === 200 && str_contains($page->body, 'id="paket"') && str_contains($page->body, 'href="/verwaltung/t2med?reiter=drittanbieter"') && !str_contains($page->body, 'kontextId='), 'Arbeitsplätze: nur Verweis auf Einrichtung → T2med');
    check(str_contains($page->body, '/verwaltung/arbeitsplaetze/windows.zip'), 'Paket-Link fehlt');
    $zip = $b->get('/verwaltung/arbeitsplaetze/linux.zip');
    check($zip->status === 200 && $zip->header('Content-Type') === 'application/zip' && str_starts_with($zip->body, "PK\x03\x04"), 'ZIP');
    check(str_contains($zip->body, 'install-linux.sh') && str_contains($zip->body, 'schemas.txt') && str_contains($zip->body, '"kasse-igel"') && str_contains($zip->body, '"/starter/kasse"'), 'Paketinhalt');
    check(str_contains($zip->body, '"kasse": "/starter/kasse"') && str_contains($zip->body, '"aktionen"') && !str_contains($zip->body, 'praxisherz-kasse'), 'Paket ordnet die Aktionen den Modulen zu');
    check(str_contains($zip->body, $st->key()) && str_contains($zip->body, '"server_url": "https://praxisherz.example.org"'), 'client.json');
    check(str_contains($zip->body, 'ca.crt'), 'Paket enthält die Zertifizierungsstelle');
    foreach (['linux', 'macos', 'windows'] as $system) {
        $paket = $st->files($system, ['kasse' => '/starter/kasse'], 'https://praxisherz.example.org');
        check(str_contains((string)file_get_contents($paket['LIZENZ-Go.txt']['path'] ?? ''), 'The Go Authors'), 'Lizenztext von Go im Paket: ' . $system);
        check(str_contains((string)file_get_contents($paket['LIZENZ-purego.txt']['path'] ?? ''), 'Apache License'), 'Lizenztext von purego im Paket: ' . $system);
    }
    check(preg_match('/"server_ips": \[\s*"192\.0\.2\.5"\s*\]/', $zip->body) === 1, 'Paket nennt die IP-Adresse des Servers (falls der PC den Namen nicht kennt)');
    check(!str_contains(json_encode($st->files('linux', ['praxisherz-kasse' => '/starter/kasse'], 'https://praxisherz.example.org', [], ['x', '::1'])['client.json']), 'server_ips'), 'nur gültige IPv4-Adressen');
    check($b->get('/verwaltung/arbeitsplaetze/amiga.zip')->status === 404, 'unbekanntes System');
    // Adresse beim Laden des Pakets: für die hosts-Datei des PCs (nur gültige IPv4, nie die eigene Schleife)
    $hier = fn(string $ip) => json_decode($st->files('windows', ['praxisherz-kasse' => '/starter/kasse'], 'https://praxisherz.example.org', [], [], $ip)['client.json']['data'], true);
    check(($hier('192.0.2.7')['hosts_ip'] ?? '') === '192.0.2.7' && !isset($hier('127.0.0.1')['hosts_ip']) && !isset($hier('x')['hosts_ip']) && !isset($hier('')['hosts_ip']), 'hosts_ip im Paket');
    $mitDrucker = $st->files('windows', ['praxisherz-kasse' => '/starter/kasse'], 'https://praxisherz.example.org', [['name' => 'vKasse', 'url' => 'http://praxisherz.example.org:631/printers/vKasse', 'papier' => 'A4']]);
    check(($mitDrucker['drucker.txt']['data'] ?? '') === "vKasse|http://praxisherz.example.org:631/printers/vKasse|A4\n" && isset($mitDrucker['install-drucker.ps1']), 'Paket ohne Druckerliste');
    check(!isset($st->files('windows', ['praxisherz-kasse' => '/starter/kasse'], 'https://praxisherz.example.org')['drucker.txt']), 'drucker.txt ohne Drucker');
    $alt = $st->key();
    $vorher = $st->key();
    check($b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'erneuern'])->status >= 400 && $st->key() === $vorher, 'Erneuern ohne Bestätigung darf nichts ändern');
    check($b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'erneuern', 'bestaetigt' => '1'])->status === 303 && $st->key() !== $alt, 'Erneuern über die Seite');
    check($b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'boese'])->status === 400, 'unbekannte Aktion');
    $map = $env->modules->starterMap();
    check($map === ['kasse' => '/kasse'], 'starterMap');
}

function test_ohne_startkontexte(): void {
    [$env, $st] = st_env();
    $env->modules = Modules::fromArray([]);
    [$b] = admin_browser($env); st_web($env, $st, $b);
    $page = $b->get('/hilfe/arbeitsplatz');
    check($page->status === 200 && str_contains($page->body, 'id="paket"') && str_contains($page->body, 'Ein Paket pro Arbeitsplatz'), 'Paketabschnitt auch ohne Startkontexte');
    // Ohne Modul, das aus T2med aufgerufen wird: Paket trotzdem; „aktionen“ bleibt ein Objekt, eine Liste lehnt der Agent ab
    check(str_contains($st->files('linux', [], 'https://praxisherz.example.org')['client.json']['data'], '"aktionen": {}'), 'Paket ohne Aufrufe aus T2med');
}

run_tests();
