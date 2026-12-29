<?php
declare(strict_types=1);
// Sperre der T2med-API auf der Oberfläche: FHIR ausgegraut, Codefeld, GDT bleibt wählbar; der Code kommt nie ins Protokoll.
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\Modules;

function api_seite(array $stand): array {
    [$env, $c] = con_env($stand + ['letzte' => null, 't2med_zugang' => ['kasse' => ['weg' => 'fhir', 'gdt' => false, 'aufruf' => true, 'ohne' => true, 'freigabe' => '2027-01-15']],
        't2med_akte' => ['an' => true, 'freigabe' => '2027-01-15', 'test' => ['4711']]]);
    $env->modules = Modules::fromArray([['module' => ['id' => 'kasse', 'name' => 'Kasse', 'version' => '1.0.0'], 'web' => ['path' => '/kasse', 'socket' => '/x.sock'],
        'connections' => [['id' => 't2med', 'purpose' => 'x'], ['id' => 't2med_geraet', 'purpose' => 'x']], 'starters' => [['aktion' => 'kasse', 'label' => 'Kasse', 'handler' => '/starter']]]]);
    $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    return [$env, $c, $b];
}

function test_gesperrt_ist_grau_mit_codefeld(): void {
    [, , $b] = api_seite(['t2med_api' => []]);
    $s = $b->get('/verwaltung/t2med')->body;
    check(str_contains($s, 'name="aktion" value="t2med-api"') && str_contains($s, 'name="code"') && str_contains($s, 'data-nicht-merken'), 'Codefeld da');
    check(!str_contains($s, 'value="t2med-api-sperren"'), 'nichts zu sperren');
    foreach (['t2med', 'zertifikat-holen', 'pruefen', 't2med-kontakt', 't2med-geraet', 't2med-akte', 'akte-probelesen'] as $a) {
        check(preg_match('#<fieldset class="api-zu" disabled>(?:(?!</fieldset>).)*name="aktion" value="' . $a . '"#s', $s) === 1, "Formular $a ausgegraut");
    }
    check(preg_match('#<fieldset class="api-zu" disabled>(?:(?!</fieldset>).)*value="entfernen"#s', $s) === 0 && str_contains($s, 'value="entfernen"'), 'Entfernen geht weiter');
    check(preg_match('#<fieldset class="api-zu" disabled>(?:(?!</fieldset>).)*value="t2med-api"#s', $s) === 0, 'das Codefeld selbst ist nicht gesperrt');
    $z = $b->get('/verwaltung/t2med?reiter=zugang')->body;
    check(str_contains($z, 'name="grau" value="1"'), 'der gezeigte Stand geht mit');
    check(preg_match('#name="gdt_kasse" value="1" checked aria#', $z) === 1, 'GDT wählbar');
    check(preg_match('#name="fhir_kasse" value="1" disabled#', $z) === 1 && preg_match('#name="ohne_kasse" value="1" disabled#', $z) === 1, 'FHIR und Device Flow gesperrt und aus');
    check(str_contains($z, 'sind gesperrt, bis T2med'), 'Grund lesbar');
    foreach (['drittanbieter', 'funktionsleiste'] as $r) check(str_contains($b->get('/verwaltung/t2med?reiter=' . $r)->body, 'href="/verwaltung/t2med#t2med-api"'), "Reiter $r nennt die Sperre");
    check(!str_contains($b->get('/verwaltung/t2med?reiter=auswertung')->body, 'api-zu'), 'Zahlen aus T2med bleiben frei');
}

function test_freigeschaltet(): void {
    [, $c, $b] = api_seite(['t2med_api' => ['frei' => true, 'wann' => 1700000000]]);
    $s = $b->get('/verwaltung/t2med')->body;
    check(!str_contains($s, 'api-zu') && !str_contains($s, 'api-grau') && !str_contains($s, 'name="code"'), 'nichts grau');
    check(str_contains($s, 'value="t2med-api-sperren"') && str_contains($s, 'data-frage="T2med-API sperren?'), 'wieder sperren mit Rückfrage');
    check(preg_match('#name="fhir_kasse" value="1" checked aria#', $b->get('/verwaltung/t2med?reiter=zugang')->body) === 1, 'gespeicherte Wahl gilt');
    check($c->status()['t2med_akte']['an'] === true, 'Akte wie eingestellt');
}

function test_code_senden_und_stand(): void {
    [$env, $c, $b] = api_seite(['t2med_api' => 'ja']);
    $st = $c->status();
    check($st['t2med_api'] === false && $st['t2med_zugang']['kasse']['aufruf'] === false && $st['t2med_zugang']['kasse']['ohne'] === false && $st['t2med_zugang']['kasse']['gdt'] === true && $st['t2med_akte'] === [], 'Unklares heißt gesperrt');
    $b->get('/verwaltung/t2med');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-api', 'zurueck' => 't2med', 'code' => ' Erfundener-Code ']);
    check($r->status === 303 || $r->status === 302, 'angenommen');
    $a = req_v($env);
    check($a['action'] === 't2med-api' && $a['code'] === 'Erfundener-Code', 'an den root-Dienst');
    $p = implode("\n", $env->audit->recent());
    check(str_contains($p, 't2med-api') && !str_contains($p, 'Erfundener'), 'Code nie im Protokoll');
    check($b->post('/verwaltung/verbindungen', ['aktion' => 't2med-api', 'zurueck' => 't2med', 'code' => '  '])->status === 422 && anfragen_v($env) === [], 'leer abgelehnt');
    $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-api-sperren', 'zurueck' => 't2med']);
    check(req_v($env)['sperren'] === true, 'wieder sperren');
}

run_tests();
