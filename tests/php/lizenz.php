<?php
declare(strict_types=1);
// Lizenz im Webinterface (ohne echten root-Dienst und ohne Lizenzserver): Stand lesen, Frist, Sperre der Module, Seite, Anfragen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Kienzle\Core\Lizenz;

const TEST_KEY = 'PH-ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2';

function liz_env(?array $status): Env {
    $env = new Env();
    Lizenz::$state = $env->dir . '/lizenz'; mkdir(Lizenz::$state);
    Lizenz::$unit = $env->dir . '/kienzle-lizenz.path'; touch(Lizenz::$unit);
    if ($status !== null) file_put_contents(Lizenz::$state . '/status.json', json_encode($status));
    return $env;
}

function gueltig(array $mehr = []): array {
    return $mehr + ['eingerichtet' => true, 'status' => 'gueltig', 'praxis' => 'Praxis Dr. med. Erika Beispiel', 'typ' => 'voll', 'gueltig_bis' => 0, 'geprueft' => time() - 3600,
        'ablauf' => time() + 30 * 86400, 'schluessel' => 'PH-…-WXYZ2', 'fehler' => ''];
}

function test_ohne_lizenzpruefung_bleibt_alles_wie_bisher(): void {
    foreach ([null, ['eingerichtet' => false]] as $status) {
        $env = liz_env($status);
        $l = new Lizenz($env->db);
        check($l->stand()['zustand'] === 'aus' && !$l->aktiv() && !$l->gesperrt('kasse') && $l->hinweis() === '', 'ohne Einrichtung nicht „aus“');
        problem(fn() => $l->setKey(TEST_KEY), 409, 'Schlüssel ohne Lizenzprüfung angenommen');
        [$b] = admin_browser($env);
        check($b->get('/_auth/kasse')->status === 204, 'Modul ohne Lizenzprüfung gesperrt');
        check(!str_contains($b->get('/')->body, 'lizenz-hinweis'), 'Hinweis ohne Lizenzprüfung');
        check(str_contains($b->get('/verwaltung/lizenz')->body, 'keine Lizenzprüfung eingerichtet'), 'Seite ohne Lizenzprüfung');
    }
}

function test_zustaende_und_frist(): void {
    $l = new Lizenz(liz_env(gueltig())->db);
    check($l->stand()['zustand'] === 'ok' && $l->hinweis() === '' && !$l->gesperrt('kasse'), 'gültige Lizenz');
    $l = new Lizenz(liz_env(gueltig(['typ' => 'demo', 'gueltig_bis' => time() + 5 * 86400, 'ablauf' => time() + 5 * 86400]))->db);
    check($l->stand()['zustand'] === 'ok' && $l->stand()['bald'] && str_contains($l->hinweis(), 'läuft am'), 'Demo kurz vor Ablauf ohne Hinweis');
    // Abgelaufen vor 3 Tagen: Frist läuft noch 18 Tage, nichts gesperrt.
    $l = new Lizenz(liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 3 * 86400, 'ablauf' => time() - 3 * 86400]))->db);
    $s = $l->stand();
    check($s['zustand'] === 'frist' && $s['rest_tage'] === 18 && !$l->gesperrt('kasse') && str_contains($l->hinweis(), 'In 18 Tagen') && str_contains($s['grund'], 'abgelaufen'), 'Frist falsch: ' . json_encode($s));
    // Frist vorbei: alles außer Telefon und Fax gesperrt.
    $l = new Lizenz(liz_env(gueltig(['status' => 'gesperrt', 'ablauf' => time() - 22 * 86400]))->db);
    check($l->stand()['zustand'] === 'gesperrt' && $l->gesperrt('kasse') && $l->gesperrt('signatur') && !$l->gesperrt('telefon') && !$l->gesperrt('fax'), 'Sperre nach der Frist falsch');
    // Monatliche Prüfung gelingt nicht mehr (Server nicht erreichbar): Status bleibt „gueltig“, ablauf = letzte Prüfung + 31 Tage.
    $l = new Lizenz(liz_env(gueltig(['geprueft' => time() - 40 * 86400, 'ablauf' => time() - 9 * 86400, 'fehler' => 'Lizenzserver nicht erreichbar']))->db);
    check($l->stand()['zustand'] === 'frist' && str_contains($l->stand()['grund'], 'monatliche Lizenzprüfung'), 'ausgefallene Prüfung nicht erkannt');
    $l = new Lizenz(liz_env(['eingerichtet' => true, 'status' => 'keiner', 'ablauf' => time() - 86400, 'schluessel' => ''])->db);
    check($l->stand()['zustand'] === 'frist' && str_contains($l->stand()['grund'], 'kein Lizenzschlüssel'), 'ohne Schlüssel keine Frist');
    foreach (['anderer-server' => 'anderen Server', 'unbekannt' => 'nicht bekannt', 'ungeprueft' => 'noch nicht geprüft'] as $status => $text) {
        check(str_contains((new Lizenz(liz_env(['eingerichtet' => true, 'status' => $status, 'ablauf' => time() - 60])->db))->stand()['grund'], $text), "Grund für $status fehlt");
    }
}

function test_sperre_der_module_und_hinweise(): void {
    $env = liz_env(gueltig(['status' => 'abgelaufen', 'typ' => 'demo', 'gueltig_bis' => time() - 30 * 86400, 'ablauf' => time() - 30 * 86400]));
    [$b] = admin_browser($env);
    $r = $b->get('/_auth/kasse');
    check($r->status === 403 && $r->header('X-Kienzle-Gesperrt') === 'lizenz' && $r->header('X-Kienzle-Benutzer') === null, 'Modul trotz abgelaufener Lizenz erreichbar');
    $seite = $b->get('/gesperrt');
    check($seite->status === 200 && str_contains($seite->body, 'Diese Anwendung ist gesperrt') && str_contains($seite->body, 'Telefon und Fax laufen weiter') && str_contains($seite->body, 'href="/verwaltung/lizenz"'), 'Erklärseite fehlt');
    $start = $b->get('/')->body;
    check(str_contains($start, 'lizenz-hinweis') && str_contains($start, 'Die Module außer Telefon und Fax sind gesperrt'), 'Hinweis für Admins fehlt');
    check($b->get('/verwaltung/benutzer')->status === 200, 'Verwaltung muss erreichbar bleiben');
    // Mitarbeiter: Modul gesperrt, Erklärseite ohne Link in die Verwaltung, kein Hinweis auf der Startseite.
    [$id] = $env->user('bert');
    $env->users->setAccess($id, 'kasse', false, ['paid']);
    $m = new Browser($env);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($m->get('/_auth/kasse')->status === 403 && $m->get('/_auth/beispiel')->header('X-Kienzle-Gesperrt') === null, 'Sperre für Mitarbeiter bzw. Kopfzeile ohne Zugang');
    $g = $m->get('/gesperrt')->body;
    check(str_contains($g, 'Praxisleitung') && !str_contains($g, 'href="/verwaltung/lizenz"') && !str_contains($m->get('/')->body, 'lizenz-hinweis'), 'Mitarbeiter sieht Verwaltungslink oder Hinweis');
    check($m->get('/verwaltung/lizenz')->status === 403, 'Mitarbeiter auf der Lizenzseite');
    // In der Frist: nichts gesperrt, Admin sieht den Hinweis, /gesperrt führt zur Startseite.
    file_put_contents(Lizenz::$state . '/status.json', json_encode(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400])));
    [$b2] = admin_browser(liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400])));
    check($b2->get('/_auth/kasse')->status === 204 && str_contains($b2->get('/')->body, 'In 20 Tagen') && $b2->get('/gesperrt')->status === 303, 'Verhalten in der Frist falsch');
}

function test_seite_und_anfragen(): void {
    $env = liz_env(gueltig());
    [$b] = admin_browser($env);
    $up = new Kienzle\Core\Updates($env->db, $env->config);
    Kienzle\Core\Updates::$state = $env->dir . '/update'; mkdir(Kienzle\Core\Updates::$state);
    $b->web = fn() => $b->defaultWeb(null, $up);
    $seite = $b->get('/verwaltung/lizenz');
    check($seite->status === 200 && str_contains($seite->body, 'Lizenz gültig') && str_contains($seite->body, 'Praxis Dr. med. Erika Beispiel') && str_contains($seite->body, 'PH-…-WXYZ2')
        && str_contains($seite->body, 'unbefristet') && !str_contains($seite->body, 'lizenz-hinweis'), 'Seite unvollständig');
    check(str_contains($b->get('/verwaltung/updates')->body, 'href="/verwaltung/lizenz"'), 'Reiter „Lizenz“ auf der Update-Seite fehlt');
    $r = $b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => ' ' . strtolower(TEST_KEY) . ' ']);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true);
    check($r->status === 303 && $req === ['action' => 'schluessel', 'schluessel' => TEST_KEY], 'Anfrage „Schlüssel“ falsch: ' . json_encode($req));
    check((fileperms($env->dir . '/anfragen/lizenz.json') & 0777) === 0600, 'Anfragedatei mit Schlüssel ist für andere lesbar');
    check(!str_contains(implode("\n", $env->audit->recent()), 'WXYZ2') && str_contains(implode("\n", $env->audit->recent()), 'lizenz-schluessel'), 'Schlüssel im Protokoll oder Eintrag fehlt');
    $warten = $b->get('/verwaltung/lizenz');
    check($warten->header('Refresh') === '3' && str_contains($warten->body, 'Die Lizenz wird geprüft'), 'Seite wartet nicht auf die Prüfung');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'wird noch bearbeitet'), 'zweite Anfrage während der ersten');
    unlink($env->dir . '/anfragen/lizenz.json');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => 'PH-FALSCH'])->body, 'nicht die richtige Form') && !is_file($env->dir . '/anfragen/lizenz.json'), 'falscher Schlüssel angenommen');
    $b->post('/verwaltung/lizenz', ['aktion' => 'pruefen']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'pruefen'], 'Anfrage „prüfen“ falsch');
    unlink($env->dir . '/anfragen/lizenz.json');
    unlink(Lizenz::$unit);
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'Lizenz-Dienst ist nicht eingerichtet'), 'ohne Dienst');
}

function test_ueberblick(): void {
    $env = liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400]));
    [$b] = admin_browser($env);
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'Lizenz gültig'), 'Punkt im Einrichtungs-Überblick fehlt');
}

run_tests();
