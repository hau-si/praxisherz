<?php
declare(strict_types=1);
// „Unterwegs“ im echten Browser: Daten legt hausbesuche-vorschau.php an (HB_DATEN, HB_LISTE=1), hier kommen Schalter, Recht und Kopplungscode dazu („php … init“ bzw. „php … code“).
// Als Router für php -S reicht er /unterwegs/… an die echte Basis und alles andere an hausbesuche-vorschau.php. Liegt im Datenordner die Datei „wartung“, antwortet er mit 503.
use Praxisherz\Core\{Auth, Bereiche, Request, Unterwegs, Verzeichnis};

$dir = (string)getenv('HB_DATEN');
$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (PHP_SAPI !== 'cli' && is_file("$dir/wartung")) { http_response_code(503); echo '<!doctype html><title>Wartung</title>'; return true; }
// Datei „stoerung“: Die Praxis antwortet im eigenen Format, aber mit einem Fehler
if (PHP_SAPI !== 'cli' && is_file("$dir/stoerung") && str_starts_with($pfad, '/unterwegs/api/')) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['format' => 1, 'zeit' => time(), 'error' => 'Störung']); return true; }
if (PHP_SAPI !== 'cli' && !str_starts_with($pfad, '/unterwegs/')) return require __DIR__ . '/hausbesuche-vorschau.php';

require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';
date_default_timezone_set('Europe/Berlin');
Verzeichnis::$ordner = "$dir/patienten"; Bereiche::$wurzel = "$dir/spool"; Praxisherz\Core\Qualifikationen::$ordner = "$dir/spool/personal"; Auth::$failDelay = 0;
$env = (new ReflectionClass(Env::class))->newInstanceWithoutConstructor();
$env->dir = $dir;
$env->config = Praxisherz\Core\Config::fromArray(['hostnames' => ['praxisherz.example.org'], 'data_dir' => $dir, 'secret_key' => "$dir/secret.key", 'modules' => "$dir/modules.json", 'practice' => 'Praxis Dr. Beispiel']);
$env->db = new Praxisherz\Core\Database($dir);
$env->secrets = Praxisherz\Core\Secrets::fromFile("$dir/secret.key");
$env->modules = Praxisherz\Core\Modules::fromArray(unserialize((string)file_get_contents("$dir/module.txt"), ['allowed_classes' => false]));
$env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
$env->audit = new Praxisherz\Core\AuditLog($dir);
$env->passkeys = new Praxisherz\Core\Passkeys($env->db, 'praxisherz.example.org', 'Praxisherz');
if (PHP_SAPI === 'cli') {
    $u = new Unterwegs($env->db, $env->users, $env->audit);
    $id = (int)$env->users->byLogin('carla')['id'];
    if (($argv[1] ?? '') === 'init') { $u->schalten(true, 'mg/dl', 'test'); $env->users->setBasisRechte($id, ['patienten', 'hausbesuche', 'unterwegs', ...(getenv('HB_DRUCKE') ? ['akte'] : [])]); }
    if (($argv[1] ?? '') === 'init') (new Praxisherz\Core\Hausbesuche($env->db, new Praxisherz\Core\Zeiten($env->db), $dir))->entfernung()->handSetzen("Hauptstr. 5a\n12345 Musterstadt", '3,4', '', 'Anna');
    if (($argv[1] ?? '') === 'sperren') { $u->alleSperren('test'); return; }
    echo $u->codeFuer($id);
    return;
}
$koepfe = ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org'];
foreach (['HTTP_AUTHORIZATION' => 'authorization', 'HTTP_USER_AGENT' => 'user-agent', 'HTTP_ACCEPT' => 'accept'] as $k => $n) if (isset($_SERVER[$k])) $koepfe[$n] = $_SERVER[$k];
$r = (new Browser($env))->defaultWeb()->handle(new Request($_SERVER['REQUEST_METHOD'], $pfad, Request::strings($_GET), [], [], $koepfe, '192.0.2.10', (string)file_get_contents('php://input')));
http_response_code($r->status);
foreach ($r->headers as [$k, $v]) header("$k: $v");
// Datei „fassung“: so tun, als wäre nach einem Update eine neue Fassung der Hülle da
echo is_file("$dir/fassung") ? str_replace("SPEICHER = 'unterwegs-", "SPEICHER = 'unterwegs-neu-", $r->body) : $r->body;
return true;
