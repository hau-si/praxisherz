<?php
declare(strict_types=1);
// Ärztliche Vertretung an einer Stelle: Seite unter „Benutzer und Gruppen“, fehlende Rechte, Weitergabe nur an Dokumente und Telefon. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{ArztVertretung, Modules, Users};

/** Umgebung mit den (erfundenen) Modulen Dokumente und Telefon; anna = Admin, dra/drb = beides, drc = nur Briefe, emma = MFA ohne Recht. */
function praxis(array $module = ['dokumente', 'telefon', 'kasse']): array {
    $env = new Env();
    $mods = $env->modules->all();
    $alle = ['kasse' => $mods['kasse']];
    foreach (['dokumente' => ['Dokumente', [['id' => 'eingang', 'label' => 'Posteingang'], ['id' => 'vidieren', 'label' => 'Vidieren']]], 'telefon' => ['Telefon', [['id' => 'vorgaenge', 'label' => 'Anliegen'], ['id' => 'ruecksprache', 'label' => 'Rückfragen']]]] as $id => [$name, $rechte]) {
        $m = $mods['kasse'];
        $m['module']['id'] = $id; $m['module']['name'] = $name; $m['web']['path'] = '/' . $id; $m['rights'] = $rechte;
        $alle[$id] = $m;
    }
    $alle = array_intersect_key($alle, array_flip($module));
    foreach ($alle as &$m) $m['web']['personen'] = true;
    unset($m);
    $env->modules = Modules::fromArray(array_values($alle));
    $env->users = new Users($env->db, $env->secrets, $env->modules);
    $ids = [];
    foreach (['dra' => 'Dr. A. Beispiel', 'drb' => 'Dr. B. Beispiel', 'drc' => 'Dr. C. Beispiel', 'emma' => 'Emma Muster'] as $l => $n) $ids[$l] = $env->users->create($l, $n, false);
    foreach (['dra', 'drb'] as $l) foreach (['dokumente' => ['vidieren'], 'telefon' => ['ruecksprache']] as $m => $r) if (isset($alle[$m])) $env->users->setAccess($ids[$l], $m, false, $r);
    if (isset($alle['dokumente'])) { $env->users->setAccess($ids['drc'], 'dokumente', false, ['vidieren']); $env->users->setAccess($ids['emma'], 'dokumente', false, ['eingang']); }
    if (isset($alle['telefon'])) $env->users->setAccess($ids['emma'], 'telefon', false, ['vorgaenge']);
    return [$env, $ids];
}

/** Personenliste, wie sie das Modul bekommt. @return array<string,array> Anmeldename => Person */
function im_modul(Browser $b, string $modul): array {
    $kopf = (string)$b->get('/_auth/' . $modul)->header('X-Praxisherz-Personen');
    return array_column((new PraxisherzModul($modul, ['PRAXISHERZ_PERSONEN' => $kopf]))->personen(), null, 'login');
}

function test_seite_und_weitergabe(): void {
    [$env, $ids] = praxis();
    [$b] = admin_browser($env);
    $s = $b->get('/verwaltung/vertretung')->body;
    check($b->last->status === 200 && str_contains($s, 'Wer vertritt wen?') && str_contains($s, 'name="v[' . $ids['dra'] . ']"') && str_contains($s, 'name="v[' . $ids['drc'] . ']"'), 'Seite');
    check(str_contains($s, '<form method="post" action="/verwaltung/vertretung">') && str_contains($s, '<button>Speichern</button>'), 'Formular');
    check(!str_contains($s, 'Emma Muster'), 'MFA ohne Recht zum Vidieren oder Antworten steht nicht zur Wahl');
    check(str_contains($s, 'Dr. C. Beispiel – ohne Recht für Rückfragen'), 'fehlendes Recht schon in der Auswahl');
    check(str_contains($s, 'Ohne dieses Modul wirkt die Vertretung nicht'), 'Hinweis ohne das Modul Personal');
    check(im_modul($b, 'dokumente')['dra']['vertretung'] === '' && isset(im_modul($b, 'telefon')['dra']), 'noch keine Vertretung');
    $r = $b->post('/verwaltung/vertretung', ['v' => [$ids['dra'] => (string)$ids['drc'], $ids['drb'] => (string)$ids['dra'], $ids['drc'] => '']]);
    check($r->status === 303, 'gespeichert: ' . $r->status);
    $s = $b->follow()->body;
    check(str_contains($s, 'Vertretung gespeichert.') && str_contains($s, 'Recht fehlt') && str_contains($s, 'Dr. C. Beispiel darf keine Rückfragen beantworten. Diese sehen dann alle Ärztinnen und Ärzte.')
        && str_contains($s, 'href="/verwaltung/benutzer/' . $ids['drc'] . '">Rechte öffnen</a>'), 'fehlendes Recht steht dort, mit Weg');
    check(substr_count($s, 'Recht fehlt') === 1, 'nur bei der einen Zeile');
    // sofort in beiden Modulen (nicht erst nach dem Zwischenspeicher), aber nirgends sonst
    $d = im_modul($b, 'dokumente');
    check($d['dra']['vertretung'] === 'drc' && $d['drb']['vertretung'] === 'dra' && $d['drc']['vertretung'] === '', 'Dokumente');
    check(im_modul($b, 'telefon')['dra']['vertretung'] === 'drc', 'Telefon');
    check(!str_contains(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Personen')), '"v":'), 'andere Module bekommen sie nicht');
    // Unsinn wird abgelehnt, die Auswahl bleibt stehen, der gespeicherte Stand auch
    foreach ([[$ids['dra'] => (string)$ids['dra']], [$ids['dra'] => (string)$ids['emma']], [$ids['emma'] => (string)$ids['dra']], [$ids['dra'] => '9999']] as $v) check($b->post('/verwaltung/vertretung', ['v' => $v])->status === 422, 'abgelehnt: ' . json_encode($v));
    $v = new ArztVertretung($env->db, $env->users, $env->modules);
    check($v->plan() === [$ids['dra'] => $ids['drc'], $ids['drb'] => $ids['dra']], 'Stand unverändert');
    check(!str_contains(implode('', file($env->dir . '/audit.log') ?: []), 'Dr. A.'), 'Protokoll ohne Namen');
}

function test_nur_ein_modul(): void {
    foreach ([['dokumente', 'Briefe (Dokumente)', 'Rückfragen (Telefon)'], ['telefon', 'Rückfragen (Telefon)', 'Briefe (Dokumente)']] as [$m, $da, $fehlt]) {
        [$env, $ids] = praxis([$m, 'kasse']);
        [$b] = admin_browser($env);
        $s = $b->get('/verwaltung/vertretung')->body;
        check(str_contains($s, 'Gilt für ' . $da . ',') && !str_contains($s, $fehlt) && !str_contains($s, 'ohne Recht für'), 'nur ' . $m);
        check($b->post('/verwaltung/vertretung', ['v' => [$ids['dra'] => (string)$ids['drb']]])->status === 303 && im_modul($b, $m)['dra']['vertretung'] === 'drb', $m . ' allein');
    }
    [$env] = praxis(['kasse']);
    [$b] = admin_browser($env);
    check(str_contains($b->get('/verwaltung/vertretung')->body, 'Dafür braucht es das Modul Dokumente oder Telefon.'), 'ohne beide Module');
}

function test_konten_und_rechte_aendern_sich(): void {
    [$env, $ids] = praxis();
    [$b] = admin_browser($env);
    $v = new ArztVertretung($env->db, $env->users, $env->modules);
    $v->speichern([$ids['dra'] => (string)$ids['drb'], $ids['drc'] => (string)$ids['drb']]);
    $env->users->setAccess($ids['drb'], 'telefon', false, []);
    $env->users->setAccess($ids['drb'], 'dokumente', false, []);
    $s = $b->get('/verwaltung/vertretung')->body;
    check(substr_count($s, 'Dr. B. Beispiel darf ') === 2 && str_contains($s, 'darf keine Briefe vidieren und keine Rückfragen beantworten'), 'Recht entzogen: steht da');
    $env->db->query('UPDATE users SET active=0 WHERE id=?', [$ids['drb']]);
    check($v->plan() === [] && $v->logins() === [], 'gesperrtes Konto vertritt nicht');
    $env->db->query('UPDATE users SET active=1 WHERE id=?', [$ids['drb']]);
    check($v->logins() === ['dra' => 'drb', 'drc' => 'drb'], 'wieder aktiv');
    $env->users->delete($ids['drb']);
    $neu = $env->users->create('neu', 'Neu Beispiel', false);
    check($v->plan() === [], 'gelöschtes Konto: Nachfolger mit derselben Kontonummer vertritt niemanden (Nummer ' . $neu . ')');
    // nur Admins
    $env->users->setPassword($ids['dra'], 'Wiesen-Blume-Fahrrad-7');
    $a = new Browser($env);
    $a->post('/anmelden', ['login' => 'dra', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $a->follow(); $a->get('/konto');
    check($a->get('/verwaltung/vertretung')->status === 403 && $a->post('/verwaltung/vertretung', ['v' => []])->status === 403, 'nur Admins');
    check($b->req('POST', '/verwaltung/vertretung', ['v' => [], 'csrf' => 'falsch'])->status === 403, 'CSRF');
}

run_tests();
