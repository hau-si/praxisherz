<?php
declare(strict_types=1);
// Seiten der Basis für die Bilder der Hilfe (core/hilfe) als eigenständiges HTML aus der Testumgebung mit erfundenen Daten.
// Aufruf über scripts/hilfe-bilder.py; nie Daten einer echten Installation verwenden.
require dirname(__DIR__) . '/tests/php/lib.php';
require dirname(__DIR__) . '/tests/php/browser.php';
require dirname(__DIR__) . '/tests/php/verbindungen_hilfe.php';

use Praxisherz\Core\{Auth, Backup, Config, Kalenderebenen, Lizenz, ModuleAdmin, Modules, Starter, Updates, Users, Web, Zeiten};

$out = $argv[1] ?? '';
if (!is_dir($out)) { fwrite(STDERR, "Aufruf: php scripts/hilfe-bilder.php <Zielordner>\n"); exit(2); }
$css = (string)file_get_contents(dirname(__DIR__) . '/core/public/assets/core.css');
$seite = function (string $name, Praxisherz\Core\Response $r) use ($out, $css): void {
    if ($r->status !== 200) { fwrite(STDERR, "$name: HTTP {$r->status}\n"); exit(1); }
    $html = (string)preg_replace(['#<link rel="stylesheet" href="/assets/core.css[^"]*">#', '#<script[^>]*></script>#'], ['', ''], $r->body);
    file_put_contents($out . '/' . $name . '.html', str_replace('</head>', '<style>' . $css . '</style></head>', $html));
};
$status = function (string $ordner, array $s): void { mkdir($ordner); file_put_contents($ordner . '/status.json', json_encode($s)); };

// Alle echten Module, damit Texte und Namen stimmen; installiert ist am Anfang noch keines.
$alle = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__) . '/modules')), true)['modules'] ?? [];
$alle = array_values(array_filter($alle, fn($m) => $m['module']['id'] !== 'beispiel'));
if (count($alle) < 5) { fwrite(STDERR, "Module nicht lesbar\n"); exit(1); }

// ---- Erster Aufruf ohne Konto
$leer = new Env();
$leer->users->setupToken(null);
$b = new Browser($leer);
$seite('erstes-konto', $b->get('/einrichten'));

// ---- Frisch angemeldet: noch kein Praxisname, keine Module
[$env, $con] = con_env(['t2med' => null, 'ablage' => [], 'tests' => [], 'nutzung' => [], 'letzte' => null, 'sftp_schluessel' => '']);
$env->modules = Modules::fromArray([]);
$env->users = new Users($env->db, $env->secrets, $env->modules);
$env->auth = new Auth($env->db, $env->users, $env->audit, '192.0.2.21');
[$admin, $id] = admin_browser($env, 'anna');
$env->config = Config::fromArray(['hostnames' => ['192.0.2.10', 'praxisherz'], 'data_dir' => $env->dir, 'secret_key' => $env->dir . '/secret.key', 'modules' => $env->dir . '/modules.json', 'practice' => '']);
$admin->host = '192.0.2.10';
$env->db->query("UPDATE users SET display='Anna Beispiel' WHERE id=?", [$id]);
Kalenderebenen::$ordner = $env->dir . '/kalender';   // nichts aus einer Vorschau auf diesem Rechner
Lizenz::$state = $env->dir . '/lizenz'; Lizenz::$unit = $env->dir . '/l.path'; touch(Lizenz::$unit);
$status(Lizenz::$state, ['eingerichtet' => true, 'status' => 'keiner', 'ablauf' => time() - 3600, 'schluessel' => '', 'geprueft' => 0]);
Updates::$state = $env->dir . '/update'; Updates::$unit = $env->dir . '/u.path'; touch(Updates::$unit);
$neu = (string)preg_replace('/-.*/', '', $env->config->version());
if ($neu === $env->config->version()) $neu .= '.1';
$status(Updates::$state, ['state' => 'done', 'channel' => 'stable', 'checked_at' => time(), 'local' => [$env->config->version()],
    'available' => ['core' => [['version' => $neu, 'prerelease' => false, 'notes' => 'Hier steht, was neu ist.', 'published' => date('Y-m-d'), 'signed' => true]]]]);
ModuleAdmin::$state = $env->dir . '/module'; ModuleAdmin::$unit = $env->dir . '/m.path'; touch(ModuleAdmin::$unit);
$status(ModuleAdmin::$state, ['installed' => [], 'checked_at' => time(), 'available' => array_map(fn($m) => ['id' => $m['module']['id'], 'name' => $m['module']['name'], 'version' => $m['module']['version'], 'description' => $m['module']['description'] ?? ''], $alle)]);
Backup::$state = $env->dir . '/sicherung'; Backup::$unit = $env->dir . '/s.path'; touch(Backup::$unit);
$status(Backup::$state, []);
$crt = $env->dir . '/server.crt';
exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null');
Web::$clientDist = $env->dir . '/client-dist'; mkdir(Web::$clientDist); touch(Web::$clientDist . '/SHA256SUMS');
foreach (Starter::SYSTEMS as $sys) foreach ($sys['assets'] as $datei) touch(Web::$clientDist . '/' . $datei);   // leere Dateien genügen für die Seite
$web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $admin->ip), $env->passkeys, $env->modules, $env->audit, static fn(string $uri) => '<svg/>',
    null, new Updates($env->db, $env->config), $con, new Backup($env->db, $env->modules), null, null, null, null, new ModuleAdmin($env->db), new Starter($env->db, $env->secrets, $env->config, $env->dir, $crt));
$admin->web = $web;
foreach (['startseite' => '/', 'lizenz' => '/verwaltung/lizenz', 'updates' => '/verwaltung/updates', 'assistent-praxis' => '/verwaltung/assistent?schritt=1', 'assistent-module' => '/verwaltung/assistent?schritt=3',
    'server-name' => '/verwaltung/server', 'netzwerkspeicher' => '/verwaltung/verbindungen?v=ablage', 't2med' => '/verwaltung/t2med'] as $name => $pfad) $seite($name, $admin->get($pfad));

// ---- Module sind da, der Netzwerkspeicher ist eingetragen
$env->modules = Modules::fromArray($alle);
$env->users = new Users($env->db, $env->secrets, $env->modules);
$s = json_decode((string)file_get_contents(Praxisherz\Core\Connections::$state . '/status.json'), true);
$s['ablage'] = [['id' => 'nas-sicherung', 'name' => 'NAS im Büro', 'art' => 'smb', 'host' => '192.0.2.20', 'freigabe' => 'praxis', 'ordner' => 'Praxisherz', 'passwort_gesetzt' => true]];
file_put_contents(Praxisherz\Core\Connections::$state . '/status.json', json_encode($s));
$seite('arbeitsplatz-paket', $admin->get('/hilfe/arbeitsplatz?einrichten=1'));
$seite('sicherung', $admin->get('/verwaltung/sicherung'));
$seite('verbindungen-mail', $admin->get('/verwaltung/verbindungen?v=mail'));

// ---- Eingerichtete Praxis: neue Mitarbeiterin, Praxisurlaub, vorhandene Sicherungen
$neu = $admin->post('/verwaltung/benutzer', ['login' => 'carla', 'display' => 'Carla Muster']);
$neu->body = (string)preg_replace('#(/einrichten\?t=)[A-Za-z0-9_-]+#', '$1BEISPIEL', $neu->body);
$seite('benutzer-konto', $neu);
(new Zeiten($env->db))->praxisSpeichern(['name' => 'Hausarztpraxis Max Mustermann', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '030 1234567']);
$seite('zeiten-urlaub', $admin->get('/verwaltung/zeiten?neu=1'));
$tag = strtotime('today 02:30');
file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => $tag - 90 * 86400, 'warnungen' => [], 'ziel' => ['art' => 'ziel', 'id' => 'nas-sicherung', 'ordner' => 'praxisherz-sicherung', 'name' => 'NAS im Büro'],
    'schnappschuesse' => array_map(fn($i) => ['id' => substr(hash('sha256', "beispiel $i"), 0, 8), 'zeit' => date('Y-m-d\TH:i', $tag - $i * 86400)], [3, 2, 1, 0])]));
$r = $admin->get('/verwaltung/sicherung');
$r->body = (string)preg_replace('#<details([^>]*id="wiederherstellen")#', '<details open$1', $r->body);   // das Klappfeld öffnet sonst der Klick
$seite('sicherung-zurueck', $r);
