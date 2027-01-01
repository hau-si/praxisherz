<?php
declare(strict_types=1);
// Löschfristen (Einrichtung → Übersichten) im echten Browser: die echte Basis (Web) mit erfundenen Zahlen im Ordner $FR_DATEN. „php … init“ legt sie an, sonst Router für php -S (test_fristen.py).
// Das Cookie „wer“ wählt die Person: anna (Admin) oder carla (MFA). Die Zeilen der Module kommen aus ihren echten fristen.json.
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{AuditLog, Auth, Backup, Config, Connections, Database, Hausbesuche, Modules, Overview, Passkeys, Request, Secrets, Users, Web, Zeiten};

$wurzel = dirname(__DIR__, 2);
$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (str_starts_with($pfad, '/assets/') && is_file($f = "$wurzel/core/public$pfad") && !str_contains($pfad, '..')) {
    header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript')));
    readfile($f);
    return true;
}
date_default_timezone_set('Europe/Berlin');
require_once "$wurzel/core/php/modul/Praxisherz.php";
$dir = (string)getenv('FR_DATEN');
$neu = ($argv[1] ?? '') === 'init';
if ($neu) {
    foreach (['verb', 'sicherung', 'ueberblick'] as $o) mkdir("$dir/$o", 0700);
    touch("$dir/verb.path");
    file_put_contents("$dir/secret.key", Secrets::generateKey());
    $alle = json_decode((string)shell_exec(escapeshellarg("$wurzel/core/bin/praxisherz-modul-pruefen") . ' --alle --json ' . escapeshellarg("$wurzel/modules")), true);
    file_put_contents("$dir/module.txt", serialize(array_values(array_filter($alle['modules'], fn($m) => in_array($m['module']['id'], ['kalender', 'personal', 'terminzettel'], true)))));
    file_put_contents("$dir/verb/status.json", json_encode(['fristen' => ['stand' => '', 'ruht' => false]]));
    file_put_contents("$dir/sicherung/status.json", json_encode(['eingerichtet' => time()]));
    // Terminzettel meldet sich noch wie ein älteres Modul
    file_put_contents("$dir/ueberblick/terminzettel.json", json_encode(['zeit' => time() + 86400, 'items' => [], 'auskunft' => ['fristen' => [['was' => 'Gedruckte Zettel', 'nach' => '7 Tagen', 'link' => '/terminzettel/einstellungen'], ['was' => 'Zwischendateien', 'nach' => '1 Tag', 'link' => '']]]]));
    foreach (['kalender', 'personal'] as $id) {
        $f = new PraxisherzFristen($id, json_decode((string)file_get_contents("$wurzel/modules/$id/fristen.json"), true), ['format' => 1, 'werte' => [], 'ruht' => false]);
        $zeilen = [];
        foreach ($f->namen() as $i => $name) {
            $z = $f->auskunft($name);
            // erfunden: die ersten groß, dann kleine, eine noch ohne Schätzung, eine unbekannt
            $mb = [900, 40, 0.1, 5][$i % 4] * 1048576;
            $z['zahlen'] = $i === 6 ? null : ['anzahl' => 1000 + $i, 'bytes' => (int)$mb, 'je_tag' => $i === 5 ? null : (int)($mb / 30), 'alter' => 60, 'weg' => array_fill_keys(array_filter($f->stufen($name)), 128) ?: new stdClass()];
            $zeilen[] = $z;
        }
        file_put_contents("$dir/ueberblick/$id.json", json_encode(['zeit' => time() + 86400, 'items' => [], 'auskunft' => ['fristen' => $zeilen]]));
    }
}
Auth::$failDelay = 0;
Overview::$platte = ['frei' => 40 * 1073741824.0, 'gesamt' => 200 * 1073741824.0];
Overview::$state = "$dir/ueberblick"; Backup::$state = "$dir/sicherung"; Connections::$state = "$dir/verb"; Connections::$unit = "$dir/verb.path";
$env = (new ReflectionClass(Env::class))->newInstanceWithoutConstructor();
$env->dir = $dir;
$env->config = Config::fromArray(['hostnames' => ['praxisherz.example.org'], 'data_dir' => $dir, 'secret_key' => "$dir/secret.key", 'modules' => "$dir/modules.json", 'practice' => 'Praxis Dr. Beispiel']);
$env->db = new Database($dir);
if ($neu) $env->db->migrate();
$env->secrets = Secrets::fromFile("$dir/secret.key");
$env->modules = Modules::fromArray(unserialize((string)file_get_contents("$dir/module.txt"), ['allowed_classes' => false]));
$env->users = new Users($env->db, $env->secrets, $env->modules);
$env->audit = new AuditLog($dir);
$env->auth = new Auth($env->db, $env->users, $env->audit, '192.0.2.10');
$env->passkeys = new Passkeys($env->db, 'praxisherz.example.org', 'Praxisherz');
if ($neu) {
    new Hausbesuche($env->db, new Zeiten($env->db), $dir);
    foreach (['anna' => 'Anna Beispiel', 'carla' => 'Carla Muster'] as $login => $name) {
        [$id] = $env->user($login, $login === 'anna');
        $env->db->query('UPDATE users SET display = ? WHERE id = ?', [$name, $id]);
        foreach (['einarbeitung.aus.', 'tour.gesehen.'] as $k) $env->db->store($k . $id, '1');
        $env->db->store('neu.gelesen.' . $id, '99.0.0');
        $b = new Browser($env);
        $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']);
        file_put_contents("$dir/cookie-$login", (string)$b->cookie);
    }
    return true;
}
// Der Verbindungsdienst: nimmt wartende Aufträge an und meldet ihren Stand
foreach (glob("$dir/anfragen/verbindungen-*.json") ?: [] as $a) {
    $d = json_decode((string)file_get_contents($a), true); unlink($a);
    file_put_contents("$dir/verb/status.json", json_encode(['fristen' => ['stand' => $d['daten']['stand'] ?? '', 'ruht' => false]]));
}
$wer = ($_COOKIE['wer'] ?? '') === 'carla' ? 'carla' : 'anna';
$web = new Web($env->config, $env->db, $env->users, $env->auth, $env->passkeys, $env->modules, $env->audit, static fn(string $uri) => '<svg/>', null, null, new Connections($env->db), new Backup($env->db, $env->modules));
if (str_ends_with($pfad, '/hinweise')) { header('Content-Type: application/json'); echo '{"hinweise":[]}'; return true; }
$web->handle(new Request($_SERVER['REQUEST_METHOD'], $pfad, Request::strings($_GET), Request::strings($_POST), [Auth::COOKIE => (string)file_get_contents("$dir/cookie-$wer")],
    ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org', 'user-agent' => 'Test'], '192.0.2.10', ''))->send();
