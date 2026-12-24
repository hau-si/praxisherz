<?php
declare(strict_types=1);
// Seitenleiste einer Verwaltung mit allen echten Modul-Manifesten als HTML-Dateien (für leiste.test.js): start, schmal, benutzer. Nur erfundene Angaben.
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{Modules, Notruf, SystemStatus, Users};

$env = new Env();
$wurzel = dirname(__DIR__, 2);
$alle = json_decode((string)shell_exec(escapeshellarg($wurzel . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg($wurzel . '/modules')), true);
$env->modules = Modules::fromArray(array_values(array_filter($alle['modules'] ?? [], fn($m) => $m['module']['id'] !== 'beispiel')));
$env->users = new Users($env->db, $env->secrets, $env->modules);
[$b, $anna] = admin_browser($env, 'anna');
foreach (array_keys($env->modules->all()) as $id) $env->users->setAccess($anna, $id, true, []);
$env->db->store('tour.gesehen.' . $anna, '1');
// Notfallruf eingeschaltet: Seine zwei Knöpfe brauchen Platz über dem Menü.
Notruf::$ordner = $argv[1] . '/notruf';
$n = new Notruf($env->db);
$n->einrichten(); $n->probe($n->geraet(null), 'anna', 'Anna'); $n->einschalten();
$b->web = function () use ($b) { $w = $b->defaultWeb(); $w->system = new SystemStatus('/gibt/es/nicht', '/gibt/es/nicht', '/gibt/es/nicht'); return $w; };
foreach (['start' => '/', 'benutzer' => '/verwaltung/benutzer', 'schmal' => '/'] as $name => $pfad) {
    if ($name === 'schmal') $_COOKIE['ph_leiste'] = 'schmal';
    $r = $b->get($pfad);
    if ($r->status !== 200) { fwrite(STDERR, $pfad . ': ' . $r->status); exit(1); }
    file_put_contents($argv[1] . '/' . $name . '.html', $r->body);
}
