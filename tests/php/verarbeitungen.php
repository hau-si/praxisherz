<?php
declare(strict_types=1);
// Einrichtung → Übersichten → Verarbeitungen: Verzeichnis nach Art. 30 DSGVO aus der Auskunft der Module, den Verbindungen und eigenen Einträgen. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Overview, Problem, Verarbeitungen};

$melden = static fn(string $nach, bool $extern = false): array => [['id' => 'telefon', 'name' => 'Telefon', 'auskunft' => ['fristen' => [['was' => 'Anliegen', 'nach' => $nach, 'link' => ''], ['was' => 'Sperrliste', 'nach' => '', 'link' => '']],
    'ki' => [['aufgabe' => 'Zusammenfassen', 'anbieter' => 'Extern AG', 'extern' => $extern, 'an' => true]]]]];

function test_vorschlaege_und_pruefen(): void {
    global $melden;
    $db = (new Env())->db;
    $v = new Verarbeitungen($db, $melden('90 Tage'), [['kennung' => 'basis.hausbesuche', 'was' => 'Erledigte Hausbesuche', 'nach' => '30 Tage', 'link' => ''], ['kennung' => 'basis.ziffern', 'was' => 'Gemerkte Ziffern der Hausbesuche', 'nach' => '9 Quartale', 'link' => '']], ['mail' => null], ['hausbesuche' => true]);
    check(array_column($v->alle(), 'id') === ['basis-behandlung', 'basis-konten', 'basis-verzeichnis', 'basis-hausbesuche', 'telefon'], 'nur, was es hier gibt: ' . json_encode(array_column($v->alle(), 'id')));
    $t = $v->eintrag('telefon');
    check($t['stand'] === 'vorschlag' && $t['auto_fristen'] === ['Anliegen: 90 Tage', 'Sperrliste: wird nicht von selbst gelöscht'] && $t['auto_empfaenger'] === [] && $v->eintrag('basis-hausbesuche')['auto_fristen'] === ['Erledigte Hausbesuche: 30 Tage'], json_encode($t, JSON_UNESCAPED_UNICODE));
    check($v->zahl() === [0, 5] && $db->setting('verarbeitungen') === null, 'Ansehen schreibt nichts');
    check(str_contains(\Praxisherz\Core\View::reiter('/x', 'Verarbeitungen', 'liste', false, 19, true), '<span class="zaehler leise">19</span>')
        && str_contains(\Praxisherz\Core\View::reiter('/x', 'E-Mails', 'mail', false, 2), '<span class="zaehler">2</span>'), 'freiwilliger Zähler grau, nötiger rot');
    $v->speichern('telefon', array_intersect_key($t, Verarbeitungen::FELDER) + ['name' => $t['name']], 'Anna Beispiel');
    $t = $v->eintrag('telefon');
    check($t['stand'] === 'geprueft' && $t['von'] === 'Anna Beispiel' && $v->zahl() === [1, 5], 'geprüft');
    // Andere Frist, neuer Empfänger: wieder zur Prüfung, der eigene Text bleibt; ohne Auskunft des Moduls keine falsche Meldung
    check((new Verarbeitungen($db, $melden('30 Tage')))->eintrag('telefon')['stand'] === 'geaendert', 'Frist geändert');
    $x = (new Verarbeitungen($db, $melden('90 Tage', true)))->eintrag('telefon');
    check($x['stand'] === 'geaendert' && $x['auto_empfaenger'] === ['KI (Zusammenfassen): Extern AG'], 'Empfänger dazu');
    check((new Verarbeitungen($db, [['id' => 'telefon', 'name' => 'Telefon', 'auskunft' => null]]))->eintrag('telefon')['stand'] === 'geprueft', 'Modul ohne Auskunft');
    check((new Verarbeitungen($db, []))->eintrag('telefon') === null, 'Modul entfernt: nicht mehr im Verzeichnis');
}

function test_eigene(): void {
    $v = new Verarbeitungen((new Env())->db, []);
    $gut = ['name' => 'Lohnabrechnung', 'zweck' => 'Gehälter berechnen', 'personen' => 'Beschäftigte', 'daten' => 'Name, Gehalt', 'empfaenger' => 'Steuerbüro Beispiel'];
    $id = $v->speichern('', $gut, 'anna');
    check(preg_match('/^eigen-[0-9a-f]{12}$/', $id) === 1 && $v->eintrag($id)['empfaenger'] === 'Steuerbüro Beispiel' && $v->eintrag($id)['stand'] === 'geprueft', $id);
    foreach ([['zweck' => ''], ['name' => ''], ['name' => str_repeat('x', 121)], ['daten' => "a\x00b"], ['personen' => ['x']]] as $falsch) {
        try { $v->speichern('', $falsch + $gut, 'anna'); check(false, 'hätte scheitern müssen: ' . json_encode($falsch)); } catch (Problem $e) { check($e->http === 422, (string)$e->http); }
    }
    foreach ([fn() => $v->speichern('telefon', $gut, 'anna'), fn() => $v->loeschen('basis-konten'), fn() => $v->wegSetzen($id, true)] as $f)
        try { $f(); check(false, 'hätte scheitern müssen'); } catch (Problem $e) { check($e->http === 422, (string)$e->http); }
    $v->wegSetzen('basis-verzeichnis', true);
    check($v->eintrag('basis-verzeichnis')['stand'] === 'weg' && $v->zahl() === [1, 3], json_encode($v->zahl()));
    $v->wegSetzen('basis-verzeichnis', false);
    check($v->eintrag('basis-verzeichnis')['stand'] === 'vorschlag', 'wieder da');
    $v->loeschen($id);
    check($v->eintrag($id) === null, 'gelöscht');
}

function test_seite_und_recht(): void {
    [$env, $con] = con_env();
    Overview::$state = $env->dir . '/ueberblick'; mkdir(Overview::$state);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con);
    $p = '/verwaltung/verarbeitungen';
    $s = $b->get($p);
    check($s->status === 200 && str_contains($s->body, 'Benutzerkonten und Anmeldung') && str_contains($s->body, 'href="/verwaltung/uebersichten?ansicht=ki"') && str_contains($s->body, 'Löschfristen'), 'Liste mit Reitern: ' . $s->status);
    check(str_contains($b->get('/verwaltung/uebersichten')->body, 'href="' . $p . '"') && str_contains($b->get('/verwaltung/einrichtung')->body, 'Verzeichnis der Verarbeitungstätigkeiten'), 'Reiter und Punkt der Einrichtung');
    $eigen = ['aktion' => 'speichern', 'id' => '', 'name' => 'Lohn <b>', 'zweck' => 'Gehälter <i>', 'personen' => 'Beschäftigte', 'daten' => 'Gehalt'];
    $r = $b->post($p, ['daten' => ''] + $eigen);
    check($r->status === 422 && str_contains($r->body, 'Welche Daten? fehlt.') && str_contains($r->body, 'value="Lohn &lt;b&gt;"'), 'Eingabe bleibt stehen: ' . $r->status);
    check($b->post($p, $eigen)->status === 303, 'gespeichert');
    $s = $b->get($p)->body;
    check(str_contains($s, 'Lohn &lt;b&gt;') && !str_contains($s, '<i>') && preg_match('/\?e=(eigen-[0-9a-f]{12})/', $s, $m) === 1, 'maskiert');
    check(str_contains($b->get($p . '?e=' . $m[1])->body, 'data-loeschen=') && $b->get($p . '?e=gibtesnicht')->status === 404, 'Formular');
    check($b->post($p, ['aktion' => 'weg', 'id' => 'basis-konten'])->status === 303 && $b->post($p, ['aktion' => 'allgemein', 'beauftragt' => 'Dora Beispiel, 030 000000', 'schutz' => 'Rechte'])->status === 303, 'weg und Angaben');
    $d = $b->get($p . '?ansicht=druck')->body;
    check(str_contains($d, 'Dora Beispiel') && str_contains($d, 'Lohn &lt;b&gt;') && !str_contains($d, 'Benutzerkonten und Anmeldung') && str_contains($d, 'noch nicht geprüft') && str_contains($d, 'data-print'), 'Ausdruck');
    $log = (string)file_get_contents($env->config->dataDir . '/audit.log');
    check(str_contains($log, 'verarbeitungen') && !str_contains($log, 'Lohn') && !str_contains($log, 'Dora'), 'Protokoll ohne Inhalte');
    check($b->post($p, ['aktion' => 'loeschen', 'id' => $m[1]])->status === 303 && !str_contains($b->get($p)->body, 'Lohn &lt;') && $b->post($p, ['aktion' => 'quatsch'])->status === 400, 'gelöscht');
    // Ohne Basis-Admin: nur mit dem Recht, dann mit Eintrag im Menü und ohne die Reiter der Admins
    [$id] = $env->user('carla', false);
    $env->users->setRoles($id, ['MFA']);
    $c = new Browser($env);
    $c->web = fn() => $c->defaultWeb(null, null, $con);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $c->get('/konto');
    check($c->get($p)->status === 403 && $c->post($p, ['aktion' => 'allgemein'])->status === 403 && !str_contains($c->get('/')->body, 'href="' . $p . '"'), 'MFA ohne Recht');
    $env->users->setBasisRechte($id, ['verarbeitungen']);
    $s = $c->get($p);
    check($s->status === 200 && str_contains($s->body, 'href="' . $p . '"') && !str_contains($s->body, '/verwaltung/uebersichten') && $c->get('/verwaltung/uebersichten')->status === 403, 'nur das Recht: ' . $s->status);
}

run_tests();
