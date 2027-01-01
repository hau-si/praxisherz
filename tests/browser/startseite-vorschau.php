<?php
declare(strict_types=1);
// Startseite einer MFA mit den echten Modul-Manifesten und erfundenem Dienstplan als HTML-Datei (für heute.test.js und die Bilder der Startseite).
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{Kalenderebenen, Modules, Printers, StartSeite, SystemStatus, Users, Zeiten};

$env = new Env();
$wurzel = dirname(__DIR__, 2);
$alle = json_decode((string)shell_exec(escapeshellarg($wurzel . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg($wurzel . '/modules')), true);
$env->modules = Modules::fromArray(array_values(array_filter($alle['modules'] ?? [], fn($m) => in_array($m['module']['id'], ['tasks', 'telefon', 'dokumente', 'personal', 'qm'], true))));
$env->users = new Users($env->db, $env->secrets, $env->modules);
[$carla] = $env->user('carla');
$env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Carla Muster', $carla]);
$env->db->store('einarbeitung.aus.' . $carla, '1');
$env->db->store('tour.gesehen.' . $carla, '1');
$env->db->store('neu.gelesen.' . $carla, '99.0.0');
foreach (['tasks', 'telefon', 'dokumente', 'personal', 'qm'] as $id) $env->users->setAccess($carla, $id, false, $env->modules->rightIds($id));
StartSeite::$jetzt = '2026-12-21 07:30';
Zeiten::$heute = '2026-12-21';
(new Zeiten($env->db))->wocheSpeichern(['mo' => '08:00-12:00, 15:00-18:00', 'di' => '08:00-12:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00', 'fr' => '08:00-12:00'], []);
$dienst = static fn(int $von, int $bis, string $platz): array => ['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => '2026-12-21', 'von' => $von, 'bis' => $bis, 'platz' => $platz];
Kalenderebenen::$ordner = $env->dir . '/personal';
mkdir(Kalenderebenen::$ordner);
file_put_contents(Kalenderebenen::$ordner . '/kalender.json', json_encode(['format' => 1, 'von' => '2026-10-01', 'bis' => '2027-12-01', 'personen' => [], 'mindest' => [], 'lehr' => [],
    'team' => [['name' => 'Anna Beispiel', 'login' => 'anna', 'art' => 'abwesend', 'halb' => '', 'von' => '2026-12-21', 'bis' => '2026-12-21']], 'dienste' => [$dienst(450, 720, 'Empfang'), $dienst(720, 1020, 'Labor')]]));
Printers::$state = $env->dir . '/drucker';
mkdir(Printers::$state);
file_put_contents(Printers::$state . '/status.json', json_encode(['warteschlangen' => [['name' => 'Bondrucker', 'modul' => '', 'state' => 'gestoppt']]]));
Praxisherz\Core\SystemStatus::$platte = ['frei' => 9e11, 'gesamt' => 1e12];      // unabhängig von der Festplatte des Prüfrechners
$env->db->store('drucker.rollen', json_encode(['bon' => 'Bondrucker']));
$b = new Browser($env);
$b->web = function () use ($b, $env) { $w = $b->defaultWeb(printers: new Printers($env->db)); $w->system = new SystemStatus('/gibt/es/nicht', '/gibt/es/nicht', '/gibt/es/nicht'); return $w; };
$b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$r = $b->get('/');
if ($r->status !== 200) { fwrite(STDERR, 'Startseite: ' . $r->status); exit(1); }
file_put_contents($argv[1], $r->body);
