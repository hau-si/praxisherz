<?php
declare(strict_types=1);
// Erste Einrichtung direkt im Browser (ohne Link von der Konsole): nur ohne Admin und nur solange der Link des Installers gilt (3 Tage), aus jedem Netz.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

function test_erste_einrichtung_ohne_link(): void {
    $env = new Env();
    $b = new Browser($env, '192.0.2.20');
    check($b->get('/anmelden')->status === 200, 'ohne Installer-Link bleibt die Anmeldeseite');
    $env->users->setupToken(null);   // wie install.sh
    $r = $b->get('/anmelden');
    check($r->status === 303 && $r->header('Location') === '/einrichten', 'frisch installiert: Anmeldung führt zur Einrichtung');
    check(str_contains($b->get('/einrichten')->body, 'Ersten Admin anlegen'), 'Formular ohne Link');
    check(str_contains((new Browser($env, '198.51.100.7'))->get('/einrichten')->body, 'Ersten Admin anlegen'), 'auch aus anderem Netz');
    $r = $b->post('/einrichten', ['t' => '', 'login' => 'anna', 'display' => 'Anna Beispiel', 'password' => 'Wiesen-Blume-Fahrrad-7', 'password2' => 'Wiesen-Blume-Fahrrad-7']);
    check($r->status === 303 && $env->users->activeAdmins() === 1, 'erster Admin angelegt: ' . $r->status);
    $c = new Browser($env, '192.0.2.21');
    check($c->get('/anmelden')->status === 200 && !$env->users->ersteEinrichtungOffen(), 'nach dem ersten Admin geschlossen');
    check($c->post('/einrichten', ['t' => '', 'login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-8', 'password2' => 'Wiesen-Blume-Fahrrad-8'])->status !== 303
        && $env->users->byLogin('bert') === null, 'zweiter Admin ohne Link abgelehnt');
}

function test_erste_einrichtung_nach_drei_tagen_zu(): void {
    $env = new Env();
    $env->users->setupToken(null);
    $env->db->query('UPDATE setup_tokens SET expires_at=?', [time() - 1]);
    $b = new Browser($env, '192.0.2.20');
    check($b->get('/anmelden')->status === 200 && !str_contains($b->get('/einrichten')->body, 'Ersten Admin anlegen'), 'nach Ablauf nur über die Konsole');
}

run_tests();
