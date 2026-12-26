<?php
declare(strict_types=1);
// Notfallruf im echten Browser: die echte Basis (Web) mit erfundenen Daten im Ordner $NR_DATEN. „php … init“ legt sie an, sonst Router für php -S
// (test_notruf.py). Welche Person an welchem PC sitzt, sagt das Cookie „wer“ des Browsers; „/telefon/“ ist eine Modulseite im Rahmen der Basis.
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, AuditLog, Auth, Config, Database, Modules, Notruf, Overview, Passkeys, Request, Secrets, Starter, Users, Web};

const WER = ['anna' => ['Anna Beispiel', 'Büro', '192.0.2.20'], 'carla' => ['Carla Muster', 'Empfang links', '192.0.2.21'], 'dora' => ['Dora Probe', 'Empfang rechts', '192.0.2.22'],
    'erika' => ['Dr. Erika Beispiel', 'Sprechzimmer 2', '192.0.2.23'], 'ben' => ['Ben Muster', '', '192.0.2.90']];
$wurzel = dirname(__DIR__, 2);
$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (str_starts_with($pfad, '/assets/') && is_file($f = "$wurzel/core/public$pfad") && !str_contains($pfad, '..')) {
    header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript')));
    readfile($f);
    return true;
}
date_default_timezone_set('Europe/Berlin');
$dir = (string)getenv('NR_DATEN');
Notruf::$ordner = "$dir/notruf";
// wie nginx: der Stand kommt aus der Datei, ohne die Basis
if (preg_match('#^/notruf-stand/([0-9a-f]{32})$#D', $pfad, $m) && is_file(Notruf::$ordner . '/' . $m[1])) { header('Content-Type: text/plain'); header('Cache-Control: no-store'); readfile(Notruf::$ordner . '/' . $m[1]); return true; }
$neu = ($argv[1] ?? '') === 'init';
if ($neu) {
    file_put_contents("$dir/secret.key", Secrets::generateKey());
    $alle = json_decode((string)shell_exec(escapeshellarg("$wurzel/core/bin/praxisherz-modul-pruefen") . ' --alle --json ' . escapeshellarg("$wurzel/modules")), true);
    file_put_contents("$dir/module.txt", serialize(array_values(array_filter($alle['modules'], fn($m) => $m['module']['id'] !== 'beispiel'))));
}
Auth::$failDelay = 0;
Overview::$platte = ['frei' => 9e11, 'gesamt' => 1e12];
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
    $ap = new Arbeitsplaetze($env->db);
    $plaetze = [];
    foreach (WER as $login => [$name, $pc, $ip]) {
        [$id] = $env->user($login, $login === 'anna');
        $env->db->query('UPDATE users SET display = ? WHERE id = ?', [$name, $id]);
        foreach (['einarbeitung.aus.', 'tour.gesehen.'] as $k) $env->db->store($k . $id, '1');
        $env->db->store('neu.gelesen.' . $id, '99.0.0');
        foreach (array_keys($env->modules->all()) as $m) $env->users->setAccess($id, $m, $login === 'anna', $env->modules->rightIds($m));
        $ap->annahme(true);
        if ($pc !== '') { $a = $ap->anmelden('PC-' . $login, 'windows', $ip); $ap->umbenennen($a['id'], $pc); $plaetze[$pc] = $a; }
        $b = new Browser($env, $ip);
        $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']);
        file_put_contents("$dir/cookie-$login", (string)$b->cookie);
    }
    $a = $ap->anmelden('PC-aus', 'windows', '192.0.2.29'); $ap->umbenennen($a['id'], 'Labor');
    $n = new Notruf($env->db);
    if (getenv('NR_AUS') !== '1') {
        $n->einrichten();
        $n->raeumeSetzen([$plaetze['Empfang links']['id'] => 'Empfang', $plaetze['Empfang rechts']['id'] => 'Empfang'], 'Wartezimmer');
        Notruf::$jetzt = (int)(microtime(true) * 1000) - 3600000;
        $n->probe($n->geraet($ap->holen($plaetze['Büro']['id'])), 'anna', 'Anna Beispiel');
        $n->einschalten();
        Notruf::$jetzt = null;
        $n->lageSeite($n->geraet(null));
    }
    file_put_contents("$dir/token.json", json_encode($plaetze));
    return true;
}
$wer = isset(WER[$_COOKIE['wer'] ?? '']) ? $_COOKIE['wer'] : 'carla';
$ip = WER[$wer][2];
$env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE ip<>?', [time(), '192.0.2.29']);
$web = new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null,
    new Starter($env->db, $env->secrets, $env->config, "$wurzel/core", "$dir/server.crt"));
$anfrage = static fn(string $methode, string $p, array $query = [], array $post = [], array $kopf = [], string $body = ''): Request => new Request($methode, $p, Request::strings($query), Request::strings($post),
    [Auth::COOKIE => (string)file_get_contents("$dir/cookie-$wer")] + (isset($_COOKIE['ph_leiste']) ? ['ph_leiste' => $_COOKIE['ph_leiste']] : []),
    ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org', 'user-agent' => 'Test'] + $kopf, $ip, $body);
if ($pfad === '/telefon/') {   // Modulseite: Rahmen aus der Prüfung von nginx (Kopf X-Praxisherz-Menue), wie im Betrieb
    require_once "$wurzel/core/php/modul/Praxisherz.php";
    $r = $web->handle($anfrage('GET', '/_auth/telefon'));
    echo (new PraxisherzModul('telefon', ['PRAXISHERZ_MENUE' => (string)$r->header('X-Praxisherz-Menue'), 'PRAXISHERZ_BENUTZER' => $wer, 'REQUEST_URI' => '/telefon/'], $dir))->rahmen('Telefon', '<section class="card"><h2>Notiz</h2><p><input id="notiz" aria-label="Notiz"></p></section>');
    return true;
}
if (str_ends_with($pfad, '/hinweise')) { header('Content-Type: application/json'); echo '{"hinweise":[]}'; return true; }
$kopf = [];
foreach (['HTTP_AUTHORIZATION' => 'authorization', 'HTTP_X_PRAXISHERZ_CSRF' => 'x-praxisherz-csrf', 'HTTP_X_PRAXISHERZ_HINTERGRUND' => 'x-praxisherz-hintergrund'] as $k => $n) if (isset($_SERVER[$k])) $kopf[$n] = $_SERVER[$k];
$json = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
$web->handle($anfrage($_SERVER['REQUEST_METHOD'], $pfad, $_GET, $_POST, $kopf, $json ? (string)file_get_contents('php://input') : ''))->send();
