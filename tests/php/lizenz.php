<?php
declare(strict_types=1);
// Lizenz im Webinterface (ohne echten root-Dienst und ohne Lizenzserver): nichts wird gesperrt, Seite, Anfragen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\Lizenz;

const TEST_KEY = 'PH-ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2';

function liz_env(?array $status): Env {
    $env = new Env();
    Lizenz::$state = $env->dir . '/lizenz'; mkdir(Lizenz::$state);
    Lizenz::$unit = $env->dir . '/praxisherz-lizenz.path'; touch(Lizenz::$unit);
    if ($status !== null) file_put_contents(Lizenz::$state . '/status.json', json_encode($status));
    return $env;
}

function gueltig(array $mehr = []): array {
    return $mehr + ['eingerichtet' => true, 'status' => 'gueltig', 'praxis' => 'Praxis Dr. med. Erika Beispiel', 'typ' => 'voll', 'gueltig_bis' => 0, 'geprueft' => time() - 3600,
        'ablauf' => time() + 30 * 86400, 'schluessel' => 'PH-…-WXYZ2', 'fehler' => ''];
}

function test_nichts_wird_gesperrt(): void {
    // Praxisherz ist Open Source: Kein Stand der früheren Lizenzprüfung sperrt etwas oder zeigt einen Hinweis, auch nicht einer von vor dem Update.
    $alt = time() - 400 * 86400;
    foreach ([null, ['eingerichtet' => false], gueltig(), gueltig(['status' => 'abgelaufen', 'gueltig_bis' => $alt, 'ablauf' => $alt]), gueltig(['status' => 'gesperrt', 'ablauf' => $alt]),
        ['eingerichtet' => true, 'status' => 'keiner', 'ablauf' => $alt, 'schluessel' => '']] as $status) {
        $env = liz_env($status);
        [$b] = admin_browser($env);
        $r = $b->get('/_auth/kasse');
        check($r->status === 204 && $r->header('X-Praxisherz-Gesperrt') === null, 'Modul gesperrt bei ' . json_encode($status));
        check(!str_contains($b->get('/')->body, 'Zur Lizenz') && !str_contains($b->get('/verwaltung/einrichtung')->body, 'Lizenz gültig'), 'Hinweis zur Lizenz bei ' . json_encode($status));
        $seite = $b->get('/verwaltung/lizenz')->body;
        check(str_contains($seite, 'Praxisherz ist Open Source') && str_contains($seite, 'MIT-Lizenz') && !str_contains($seite, 'abo-') && !str_contains($seite, 'Frist'), 'Seite nennt noch Abo oder Frist bei ' . json_encode($status));
    }
    problem(fn() => (new Lizenz(liz_env(null)->db))->setKey(TEST_KEY), 409, 'Schlüssel ohne Lizenzserver angenommen');
}

function test_seite_und_anfragen(): void {
    $env = liz_env(gueltig());
    [$b] = admin_browser($env);
    $up = new Praxisherz\Core\Updates($env->db, $env->config);
    Praxisherz\Core\Updates::$state = $env->dir . '/update'; mkdir(Praxisherz\Core\Updates::$state);
    $b->web = fn() => $b->defaultWeb(null, $up);
    $seite = $b->get('/verwaltung/lizenz');
    check($seite->status === 200 && str_contains($seite->body, 'Praxis Dr. med. Erika Beispiel') && str_contains($seite->body, 'PH-…-WXYZ2')
        && str_contains($seite->body, 'unbefristet') , 'Seite unvollständig');
    check(str_contains($b->get('/verwaltung/updates')->body, 'href="/verwaltung/lizenz"'), 'Reiter „Lizenz“ auf der Update-Seite fehlt');
    $r = $b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => ' ' . strtolower(TEST_KEY) . ' ']);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true);
    check($r->status === 303 && $req === ['action' => 'schluessel', 'schluessel' => TEST_KEY], 'Anfrage „Schlüssel“ falsch: ' . json_encode($req));
    check((fileperms($env->dir . '/anfragen/lizenz.json') & 0777) === 0600, 'Anfragedatei mit Schlüssel ist für andere lesbar');
    check(!str_contains(implode("\n", $env->audit->recent()), 'WXYZ2') && str_contains(implode("\n", $env->audit->recent()), 'lizenz-schluessel'), 'Schlüssel im Protokoll oder Eintrag fehlt');
    $warten = $b->get('/verwaltung/lizenz');
    check(str_contains($warten->body, 'data-leise="3"') && str_contains($warten->body, 'Der Schlüssel wird geprüft'), 'Seite wartet nicht auf die Prüfung');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'wird noch bearbeitet'), 'zweite Anfrage während der ersten');
    unlink($env->dir . '/anfragen/lizenz.json');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => 'PH-FALSCH'])->body, 'nicht die richtige Form') && !is_file($env->dir . '/anfragen/lizenz.json'), 'falscher Schlüssel angenommen');
    $b->post('/verwaltung/lizenz', ['aktion' => 'pruefen']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'pruefen'], 'Anfrage „prüfen“ falsch');
    unlink($env->dir . '/anfragen/lizenz.json');
    unlink(Lizenz::$unit);
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'Lizenz-Dienst ist nicht eingerichtet'), 'ohne Dienst');
}

run_tests();
