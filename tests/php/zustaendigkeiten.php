<?php
declare(strict_types=1);
// Zuständigkeiten (früher „Funktionen“ des Moduls Aufgaben): Übernahme, Seite, Rechte, Karte auf der Startseite, Vertretung, Kopf für die Module. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Bereiche, Groups, Kalenderebenen, Modules, Recall, StartSeite, Users, Zeiten, Zustaendigkeiten};

date_default_timezone_set('Europe/Berlin');

const ALLE_DMP = ['dmp-ohne-termin', 'dmp-versand', 'dmp-kandidaten', 'recall-dmp'];

/** Umgebung mit erfundenen Modulen; carla = MFA mit Recht für Auswertung und Recall, emma = MFA nur mit Recall, paul ohne beides. */
function zs_env(array $module = ['tasks', 'auswertung', 'personal']): array {
    $env = new Env();
    $kasse = $env->modules->all()['kasse'];
    $alle = [$kasse];
    foreach (['tasks' => ['Aufgaben', ['abhaken']], 'auswertung' => ['Auswertung', ['ansehen', 'patienten']], 'personal' => ['Personal', ['eigenes', 'akte']]] as $id => [$name, $rechte]) {
        if (!in_array($id, $module, true)) continue;
        $m = $kasse;
        $m['module']['id'] = $id; $m['module']['name'] = $name; $m['web']['path'] = '/' . $id; $m['web']['personen'] = 'alle';
        $m['rights'] = array_map(static fn(string $r): array => ['id' => $r, 'label' => $r === 'patienten' ? 'Auswertung: Hinweise je Patient ansehen' : $r], $rechte);
        $alle[] = $m;
    }
    $env->modules = Modules::fromArray($alle);
    $env->users = new Users($env->db, $env->secrets, $env->modules);
    Bereiche::$wurzel = $env->dir . '/spool';
    foreach ($module as $m) mkdir($env->dir . '/spool/' . $m, 0777, true);
    Kalenderebenen::$ordner = tmpdir();
    StartSeite::$jetzt = null;
    $ids = [];
    foreach (['carla' => 'Carla Muster', 'emma' => 'Emma Probe', 'paul' => 'Paul Beispiel'] as $l => $n) $ids[$l] = $env->users->create($l, $n, false);
    if (in_array('tasks', $module, true)) foreach ($ids as $id) $env->users->setAccess($id, 'tasks', false, ['abhaken']);
    if (in_array('auswertung', $module, true)) $env->users->setAccess($ids['carla'], 'auswertung', false, ['ansehen', 'patienten']);
    $env->users->setBasisRechte($ids['carla'], ['recall']);
    $env->users->setBasisRechte($ids['emma'], ['recall']);
    return [$env, $ids];
}
function zs(Env $env): Zustaendigkeiten { return new Zustaendigkeiten($env->db, $env->users, $env->modules); }
function rein(string $name, array $personen = [], string $gruppe = '', string $vertretung = '', array $listen = []): array { return ['name' => $name, 'gruppe' => $gruppe, 'vertretung' => $vertretung, 'personen' => array_map('strval', $personen), 'listen' => $listen]; }
function funktionen(array $f, array $aufgaben = []): void { file_put_contents(Bereiche::ordner('tasks') . '/funktionen.json', json_encode(['format' => 1, 'funktionen' => $f, 'aufgaben' => (object)$aufgaben])); }
function zahlen(array $z, ?int $zeit = null, ?array $listen = null): void {
    file_put_contents(Bereiche::ordner('auswertung') . '/zustaendig-listen.json', json_encode(['format' => 1, 'zeit' => $zeit ?? time(), 'marke' => 'x', 'listen' => $listen ?? ['dmp-ohne-termin', 'chroniker-kontakt', 'nachmelden', 'vorsorge', 'hzv-ohne-kontakt'], 'zahlen' => (object)$z]));
}
function recall_zahlen(Env $env, array $a, ?int $zeit = null): void { $env->db->store('recall.gruppen', json_encode(['zeit' => $zeit ?? time(), 'anlaesse' => $a])); }
function fehlen(string ...$logins): void {
    file_put_contents(Kalenderebenen::$ordner . '/kalender.json', json_encode(['format' => 1, 'von' => date('Y-m-d', time() - 86400 * 9), 'bis' => date('Y-m-d', time() + 86400 * 60), 'personen' => [],
        'team' => array_map(static fn(string $l): array => ['name' => $l, 'login' => $l, 'art' => 'urlaub', 'von' => date('Y-m-d'), 'bis' => date('Y-m-d'), 'halb' => ''], $logins), 'dienste' => [], 'mindest' => [], 'lehr' => []]));
}
function kopf_von(Browser $b, string $modul): PraxisherzModul { return new PraxisherzModul($modul, ['PRAXISHERZ_ARBEITSPLATZ' => (string)$b->get('/_auth/' . $modul)->header('X-Praxisherz-Arbeitsplatz')]); }
function anmelden(Env $env, int $id, string $login): Browser {
    $env->users->setPassword($id, 'Wiesen-Blume-Fahrrad-7');
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $b->follow();
    return $b;
}

function test_uebernahme_aus_aufgaben(): void {
    [$env, $ids] = zs_env();
    (new Groups($env->db, $env->modules))->set('Labor', [], []);
    $z = zs($env);
    check(!$z->gesetzt() && $z->kopf('tasks', $ids['carla']) === [] && $z->karte($ids['carla']) === '', 'anfangs nichts');
    // Vor der Übernahme hier schon angelegt: bekommt Kennung und Personen aus Aufgaben dazu
    $eigen = $z->speichern(0, rein('impfmanagement', [$ids['emma']]));
    check($eigen === Zustaendigkeiten::START_ID, 'neue Kennung');
    funktionen([['id' => 1, 'name' => 'Impfmanagement', 'gruppe' => '', 'personen' => ['carla', 'weg']], ['id' => 3, 'name' => 'Abrechnungsmanagement', 'gruppe' => 'Labor', 'personen' => []],
        ['id' => 7, 'name' => 'DMP-Betreuung', 'gruppe' => 'gibt es nicht', 'personen' => ['paul']], ['id' => 'x', 'name' => 'Falsch']], ['1' => 2]);
    check($z->kopf('tasks', 0)['zustaendig_uebernommen'] === false, 'noch nicht übernommen: Aufgaben behält seine Liste');
    $z->einsammeln();
    $l = array_column($z->alle(), null, 'id');
    check(array_keys($l) === [1, 3, 7] && $l[1]['name'] === 'impfmanagement' && $l[1]['personen'] === [$ids['emma'], $ids['carla']] && $l[3]['gruppe'] === 'Labor' && $l[7]['gruppe'] === '' && $l[7]['personen'] === [$ids['paul']], 'Kennungen, Personen, Gruppe: ' . json_encode($l));
    check($l[7]['listen'] === null && $z->gewaehlt($l[7]) === ALLE_DMP && $z->gewaehlt($l[1]) === [], 'DMP von selbst angehakt');
    // Danach pflegt nur noch die Basis: Ein zweiter Lauf und eine geänderte Datei ändern nichts
    $z->speichern(1, rein('Impfungen', [$ids['carla']]));
    funktionen([['id' => 1, 'name' => 'Impfmanagement', 'gruppe' => '', 'personen' => []], ['id' => 9, 'name' => 'Neu', 'gruppe' => '', 'personen' => []]], ['1' => 2]);
    zs($env)->einsammeln(); zs($env)->einsammeln();
    check(array_column(zs($env)->alle(), 'name', 'id') === [1 => 'Impfungen', 3 => 'Abrechnungsmanagement', 7 => 'DMP-Betreuung'], 'zweimal starten');
    problem(fn() => $z->loeschen(1), 409, 'mit Aufgaben nicht löschen');
    check($z->loeschen(3) === 'Abrechnungsmanagement' && $z->speichern(0, rein('Neu')) === Zustaendigkeiten::START_ID, 'gelöscht, neue Kennung nie eine alte');
}

function test_haken(): void {
    [$env, $ids] = zs_env();
    $z = zs($env);
    $id = $z->speichern(0, rein('DMP-Beauftragte', [$ids['carla']]));
    check($z->eins($id)['listen'] === null, 'neu ohne Haken: von selbst');
    $z->speichern($id, rein('DMP', [$ids['carla']], '', '', ALLE_DMP));
    check($z->eins($id)['listen'] === null, 'unverändert gespeichert: weiter von selbst');
    $z->speichern($id, rein('DMP', [$ids['carla']]));
    check($z->eins($id)['listen'] === [] && $z->gewaehlt($z->eins($id)) === [], 'abgewählt bleibt abgewählt');
    $z->speichern($id, rein('DMP', [$ids['carla']], '', '', ['nachmelden', 'gibt-es-nicht']));
    check($z->eins($id)['listen'] === ['nachmelden'], 'nur bekannte Listen');
    $a = $z->speichern(0, rein('Abrechnung')); $z->speichern($a, rein('DMP Team'));
    check($z->gewaehlt($z->eins($a)) === ALLE_DMP, 'umbenannt zu DMP: von selbst');
    check($z->eins($z->speichern(0, rein('DMP plus', [], '', '', ['vorsorge'])))['listen'] === [...ALLE_DMP, 'vorsorge'], 'neu mit weiterem Haken: DMP kommt dazu');
    // Modul fehlt gerade: seine Haken sind nicht zu sehen, gehen aber nicht verloren
    $ohne = new Zustaendigkeiten($env->db, $env->users, Modules::fromArray([$env->modules->all()['kasse']]));
    check(array_keys($ohne->listen()) === ['recall-dmp', 'recall-vorsorge', 'recall-impfung'], 'ohne Auswertung nur der Recall');
    $ohne->speichern($id, rein('DMP', [$ids['carla']], '', '', ['recall-dmp']));
    check(zs($env)->eins($id)['listen'] === ['recall-dmp', 'nachmelden'], 'Haken des fehlenden Moduls bleibt');
    zahlen([], null, ['dmp-ohne-termin', 'chroniker-kontakt', 'nachmelden']);
    check(!isset($z->listen()['hzv-ohne-kontakt'], $z->listen()['vorsorge']) && isset($z->listen()['nachmelden']), 'nur, was es dort gibt');
    foreach ([rein(''), rein('dmp'), rein('X', [999]), rein('X', [], 'gibt es nicht'), rein('X', [], '', '999'), rein('X', [$ids['carla']], '', (string)$ids['carla'])] as $i => $in) problem(fn() => $z->speichern(0, $in), 422, 'abgelehnt ' . $i);
}

function test_karte(): void {
    [$env, $ids] = zs_env();
    $z = zs($env);
    $dmp = $z->speichern(0, rein('DMP', [$ids['carla'], $ids['paul']], '', (string)$ids['emma']));
    $z->speichern(0, rein('Nachmelden & Co', [$ids['carla']], '', '', ['nachmelden', 'dmp-ohne-termin', 'vorsorge']));
    check(zs($env)->karte($ids['carla']) === '', 'ohne Zahlen keine Karte, auch nicht „nichts offen“');
    zahlen(['dmp-ohne-termin' => 12, 'nachmelden' => 1, 'vorsorge' => 0, 'vorsorge-haut' => 3, 'erfunden' => 9]);
    recall_zahlen($env, [['id' => 4, 'name' => 'DMP-Kontrolle', 'gruppe' => 'dmp', 'anrufen' => 5, 'faellig' => 1, 'ohne' => 3], ['id' => 1, 'name' => 'Grippeimpfung', 'gruppe' => 'impfung', 'anrufen' => 8, 'faellig' => 0, 'ohne' => 0]]);
    $h = zs($env)->karte($ids['carla']);
    check(substr_count($h, 'im DMP noch dran') === 1 && str_contains($h, '<strong>12</strong> im DMP noch dran</span><a class="button secondary small" href="/auswertung/dmp">Einladen oder anrufen</a>'), 'DMP-Liste einmal, mit Knopf: ' . $h);
    check(str_contains($h, '<strong>5</strong> bitte anrufen <small>DMP-Kontrolle, davon 3 ohne Antwort</small></span><a class="button secondary small" href="/verwaltung/recall?anlass=4&amp;gruppe=anrufen">Anrufliste</a>')
        && str_contains($h, '<strong>1</strong> Erinnerung fällig') && !str_contains($h, 'gruppe=geschickt') && !str_contains($h, 'Grippeimpfung'), 'Recall schon gefiltert, nur DMP');
    check(str_contains($h, '<h2>Nachmelden &amp; Co</h2>') && str_contains($h, '<strong>3</strong> Hautkrebs-Screenings fällig, noch nicht vorgemerkt') && !str_contains($h, '<strong>0</strong>') && !str_contains($h, '>9<'), 'zweite Zuständigkeit, keine Nullen');
    // Ohne Recht: Zahl und Satz statt Knopf
    $p = zs($env)->karte($ids['paul']);
    check(str_contains($p, '<strong>12</strong>') && substr_count($p, 'Ihnen fehlt das Recht dafür. Bitte bei der Praxisleitung melden.') === 3 && !str_contains($p, 'href='), 'ohne Recht: ' . $p);
    // Vertretung erst, wenn alle fehlen
    check(zs($env)->karte($ids['emma']) === '', 'Vertretung: noch nicht');
    fehlen('carla'); check(zs($env)->karte($ids['emma']) === '', 'eine von zwei fehlt');
    fehlen('carla', 'paul');
    $e = zs($env)->karte($ids['emma']);
    check(str_contains($e, 'in Vertretung für Carla Muster, Paul Beispiel') && str_contains($e, '>Anrufliste</a>') && str_contains($e, 'Ihnen fehlt das Recht dafür'), 'Vertretung sieht die Karte: ' . $e);
    // Zu alt zählt nicht und ist keine Entwarnung; fehlt nur eine der Listen, wird diese Zuständigkeit nicht genannt
    zahlen(['dmp-ohne-termin' => 12, 'nachmelden' => 1], time() - 3 * 86400 - 60);
    recall_zahlen($env, [['id' => 4, 'name' => 'DMP-Kontrolle', 'gruppe' => 'dmp', 'anrufen' => 5, 'faellig' => 0, 'ohne' => 0]], time() - 4 * 86400);
    check(zs($env)->karte($ids['carla']) === '', 'alte Zahlen: keine Karte, kein „nichts mehr offen“');
    recall_zahlen($env, []); unlink(Bereiche::ordner('auswertung') . '/zustaendig-listen.json');
    check(zs($env)->karte($ids['carla']) === '', 'Zahlen fehlen: keine Entwarnung');
    zahlen(['dmp-ohne-termin' => 0]);
    check(($h = zs($env)->karte($ids['carla'])) !== '' && str_contains($h, '<h2>DMP</h2>') && str_contains($h, 'nichts mehr offen') && zs($env)->fuer($ids['carla'])['fertig'] === 'DMP', 'nur, was sicher erledigt ist: ' . $h);
    zahlen(['dmp-ohne-termin' => 0, 'nachmelden' => 0, 'vorsorge' => 0]);
    check(zs($env)->fuer($ids['carla'])['fertig'] === 'DMP, Nachmelden & Co', 'beide erledigt');
    $env->db->fluechtig->schreiben('zustaendig-da.' . $ids['carla'], '2026-01-01');
    check(zs($env)->karte($ids['carla']) === '', 'am nächsten Tag nichts');
    // Gruppe statt Personen
    $env->users->setRoles($ids['paul'], ['MFA']);
    $z->speichern($dmp, rein('DMP', [], 'MFA', '', ['dmp-ohne-termin', 'recall-dmp']));
    zahlen(['dmp-ohne-termin' => 2]);
    check(str_contains(zs($env)->karte($ids['paul']), '<strong>2</strong>') && zs($env)->karte($ids['emma']) === '', 'über die Gruppe');
}

/** Abschicken und Ansprechen: eigenes Recht dmp, sobald das Modul es kennt; Ansprechen immer leise. */
function test_dmp_versand_und_kandidaten(): void {
    [$env, $ids] = zs_env();
    $z = zs($env);
    $z->speichern(0, rein('DMP', [$ids['carla'], $ids['paul']]));
    zahlen(['dmp-ohne-termin' => 0, 'dmp-versand' => 1, 'dmp-kandidaten' => 7], null, ['dmp-ohne-termin', 'dmp-versand', 'dmp-kandidaten']);
    recall_zahlen($env, []);
    $h = zs($env)->karte($ids['carla']);
    check(str_contains($h, '<strong>1</strong> DMP-Dokumentation zum Abschicken oder Nachreichen</span><a class="button secondary small" href="/auswertung/dmp?r=ab">Abschicken</a>'), 'Abschicken: ' . $h);
    check(str_contains($h, '<li class="leise"><span class="zk-text"><strong>7</strong> Patienten für ein DMP infrage') && str_contains($h, 'href="/auswertung/dmp?r=kandidaten">Ansprechen</a>') && substr_count($h, 'class="leise"') === 1, 'Ansprechen leise');
    check(substr_count(zs($env)->karte($ids['paul']), 'Ihnen fehlt das Recht dafür') === 2, 'ohne Recht ohne Knopf');
    // Kennt die Auswertung das Recht „dmp“, zählt nur dieses
    $alle = array_values($env->modules->all());
    foreach ($alle as &$m) if ($m['module']['id'] === 'auswertung') $m['rights'][] = ['id' => 'dmp', 'label' => 'Auswertung: DMP-Listen ansehen und bearbeiten'];
    unset($m);
    $env->modules = Modules::fromArray($alle); $env->users = new Users($env->db, $env->secrets, $env->modules);
    check(!str_contains(zs($env)->karte($ids['carla']), 'href="/auswertung/dmp'), 'Recht patienten genügt dann nicht mehr');
    $env->users->setAccess($ids['paul'], 'auswertung', false, ['ansehen', 'dmp']);
    check(str_contains(zs($env)->karte($ids['paul']), 'href="/auswertung/dmp?r=ab"'), 'Recht dmp genügt');
}

function test_kopf_und_startseite(): void {
    [$env, $ids] = zs_env();
    funktionen([['id' => 2, 'name' => 'DMP', 'gruppe' => '', 'personen' => ['carla']]]);
    zahlen(['dmp-ohne-termin' => 4]);
    $b = anmelden($env, $ids['carla'], 'carla');
    check(str_contains($b->get('/')->body, '<section class="card zk" data-zustaendig><h2>DMP</h2>'), 'Karte auf der Startseite, schon vor dem ersten Aufruf von Aufgaben');
    $t = kopf_von($b, 'tasks');
    check($t->zustaendigkeiten() === ['liste' => [['id' => 2, 'name' => 'DMP', 'gruppe' => '', 'personen' => ['carla'], 'vertretung' => '']], 'uebernommen' => true] && $t->zustaendigFuer('carla') === ['DMP'] && $t->zustaendigFuer('emma', ['MFA']) === [], 'Liste für die Module');
    $roh = json_decode(rawurldecode((string)$b->last->header('X-Praxisherz-Arbeitsplatz')), true);
    check($roh['zustaendig_karte']['karten'][0]['zeilen'][0]['n'] === 4 && !isset($roh['zustaendig_zeigt']), 'Karte nur für Aufgaben');
    check(kopf_von($b, 'auswertung')->zustaendigZeigt() === ['dmp-ohne-termin'], 'Auswertung meldet dieselbe Zahl nicht noch einmal');
    zahlen(['dmp-ohne-termin' => 4], time() - 9 * 86400);
    check(kopf_von($b, 'auswertung')->zustaendigZeigt() === [], 'ohne Karte bleibt ihr Hinweis');
    // Ohne Aufgaben und ohne Auswertung
    [$env, $ids] = zs_env(['personal']);
    zs($env)->speichern(0, rein('DMP', [$ids['emma']]));
    recall_zahlen($env, [['id' => 4, 'name' => 'DMP-Kontrolle', 'gruppe' => 'dmp', 'anrufen' => 2, 'faellig' => 0, 'ohne' => 0]]);
    check(str_contains(anmelden($env, $ids['emma'], 'emma')->get('/')->body, '<strong>2</strong> bitte anrufen'), 'ohne Aufgaben und Auswertung: Karte auf der Startseite');
}

function test_seite(): void {
    [$env, $ids] = zs_env(['tasks', 'auswertung']);
    [$b] = admin_browser($env);
    $p = Zustaendigkeiten::PFAD;
    $s = $b->get($p)->body;
    check($b->last->status === 200 && str_contains($s, 'Noch keine Zuständigkeit.') && str_contains($s, 'href="' . $p . '?neu=1#neu"') && str_contains($s, 'Ohne dieses Modul zählt nur das gesperrte Konto'), 'leer');
    check(str_contains($b->get('/verwaltung/benutzer')->body, 'href="' . $p . '"') && str_contains($b->get('/verwaltung/gruppen')->body, 'href="' . $p . '"'), 'Reiter');
    $s = $b->get($p . '?neu=1')->body;
    check(str_contains($s, '<form method="post" action="' . $p . '">') && str_contains($s, '<button class="primary">Hinzufügen</button>') && str_contains($s, 'name="listen[]" value="dmp-ohne-termin"') && str_contains($s, 'Beginnt der Name mit „DMP“'), 'Formular');
    $r = $b->post($p, ['aktion' => 'speichern', 'id' => '0', 'name' => 'DMP', 'gruppe' => '', 'vertretung' => (string)$ids['emma'], 'personen' => [(string)$ids['paul'], (string)$ids['carla']]]);
    check($r->status === 303, 'gespeichert: ' . $r->status);
    $s = $b->follow()->body;
    check(str_contains($s, 'Zuständigkeit gespeichert.') && str_contains($s, 'Listen: DMP: einladen, DMP: abschicken, DMP: ansprechen, Recall: DMP (von selbst)') && str_contains($s, 'Vertretung: Emma Probe'), 'Zeile');
    $l = static fn(string $wer, string $name, string $m): string => '<a href="/verwaltung/benutzer/' . $ids[$wer] . '#rechte-' . $m . '" title="Rechte öffnen">' . $name . '</a>';
    check(substr_count($s, 'Recht fehlt') === 2 && str_contains($s, '„Hinweise je Patient ansehen“ (Auswertung): ' . $l('paul', 'Paul Beispiel', 'auswertung') . ', ' . $l('emma', 'Emma Probe', 'auswertung') . '</p>')
        && str_contains($s, '„Recall“ (Praxisherz (Basis)): ' . $l('paul', 'Paul Beispiel', 'core') . '</p>'), 'fehlende Rechte mit ihrem Namen und Weg, auch bei der Vertretung: ' . $s);
    check(str_contains($u = $b->get('/verwaltung/benutzer/' . $ids['paul'])->body, 'id="rechte-auswertung"') && str_contains($u, 'id="rechte-core"') && str_contains($u, 'Hinweise je Patient ansehen'), 'Sprungziel auf der Rechteseite');
    $b->get($p);
    check(!in_array('recall', $env->users->basisRechte($ids['paul']), true), 'Rechte nie von selbst');
    $b->post($p, ['aktion' => 'speichern', 'id' => '0', 'name' => 'Abrechnung']); $s = $b->follow()->body;
    check(str_contains($s, 'noch niemand') && str_contains($s, 'data-loeschen="Löschen?"'), 'noch niemand, Löschen mit Rückfrage');
    $r = $b->post($p, ['aktion' => 'speichern', 'id' => '0', 'name' => 'abrechnung', 'personen' => [(string)$ids['carla']]]);
    check($r->status === 422 && str_contains($r->body, 'Diese Zuständigkeit gibt es schon.') && preg_match('/value="' . $ids['carla'] . '" checked/', $r->body) === 1, 'Fehler: Eingaben bleiben');
    $id = zs($env)->alle()[1]['id'];
    check(str_contains($b->get($p . '?z=' . $id)->body, 'name="id" value="' . $id . '"'), 'Bearbeiten');
    check($b->post($p, ['aktion' => 'loeschen', 'id' => (string)$id])->status === 303 && count(zs($env)->alle()) === 1, 'gelöscht');
    check(!str_contains(implode('', file($env->dir . '/audit.log') ?: []), 'Paul'), 'Protokoll ohne Namen');
    check($b->req('POST', $p, ['aktion' => 'loeschen', 'id' => '1', 'csrf' => 'falsch'])->status === 403, 'CSRF');
    $c = anmelden($env, $ids['carla'], 'carla'); $c->get('/konto');
    check($c->get($p)->status === 403 && $c->post($p, ['aktion' => 'speichern', 'id' => '0', 'name' => 'X'])->status === 403, 'nur Admins');
}

function test_konto_und_gruppe_weg(): void {
    [$env, $ids] = zs_env();
    $g = new Groups($env->db, $env->modules);
    $g->set('Labor', [], []);
    $z = zs($env);
    $z->speichern(0, rein('DMP', [$ids['paul'], $ids['carla']], 'Labor', (string)$ids['emma']));
    $env->db->query('UPDATE users SET active=0 WHERE id=?', [$ids['paul']]);
    check(zs($env)->zustaendige(zs($env)->alle()[0]) === [$ids['carla']] && zs($env)->kopf('tasks', 0)['zustaendigkeiten'][0]['personen'] === ['carla'], 'gesperrtes Konto zählt nicht');
    zs($env)->speichern(zs($env)->alle()[0]['id'], rein('DMP', [$ids['carla']], 'Labor', (string)$ids['emma']));
    check(in_array($ids['paul'], zs($env)->alle()[0]['personen'], true), 'bleibt aber eingetragen');
    $env->users->delete($ids['paul']); $env->users->delete($ids['emma']);
    $g->reset('Labor');
    $x = zs($env)->alle()[0];
    check($x['personen'] === [$ids['carla']] && $x['vertretung'] === 0 && $x['gruppe'] === '', 'gelöschtes Konto und gelöschte Gruppe: ' . json_encode($x));
}

function test_recall_zahlen(): void {
    [$env] = zs_env();
    $dir = tmpdir(); foreach (['aus', 'meld', 'sono', 'dok', 'ausw', 'patienten'] as $d) mkdir("$dir/$d");
    \Praxisherz\Core\Verzeichnis::$ordner = "$dir/patienten"; \Praxisherz\Core\Verzeichnis::zuruecksetzen();
    Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw";
    $rid = \Praxisherz\Core\Verzeichnis::speichern(0, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => 'eva@example.org', 'tel' => ['']], 'patient', 'Test');
    \Praxisherz\Core\Verzeichnis::einwilligungSetzen($rid, 'ja', 'muendlich', 'Test', null, 'erinnerung');
    $r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => '']);
    $r->vormerken($rid, 1, Zeiten::lang(Zeiten::heute()), 'Carla');
    $r->merken();
    $d = json_decode((string)$env->db->setting('recall.gruppen'), true);
    check(array_column($d['anlaesse'], 'gruppe', 'name') === ['Grippeimpfung' => 'impfung', 'Gesundheitsuntersuchung' => 'vorsorge', 'Aortenscreening' => 'vorsorge', 'Impfung auffrischen' => 'impfung'] && $d['anlaesse'][0]['faellig'] === 1, 'Gruppen: ' . json_encode($d));
    check(!str_contains((string)$env->db->setting('recall.gruppen'), 'Eva'), 'nie Namen');
    // Verschickt ist nicht „ohne Antwort“; das ist erst, wer nach der letzten Nachricht wieder auf der Anrufliste steht
    $p = new PDO("sqlite:$dir/recall.sqlite"); $stand = static function () use ($r, $env): array { $r->merken(); return json_decode((string)$env->db->setting('recall.gruppen'), true)['anlaesse'][0]; };
    $p->exec("UPDATE posten SET stand = 'gesendet'"); $x = $stand(); check($x['ohne'] === 0 && $x['anrufen'] === 0 && $x['faellig'] === 0, 'gerade verschickt: nichts zu tun: ' . json_encode($x));
    $p->exec("UPDATE posten SET stand = 'offen', fehler = '" . Recall::OHNE_ANTWORT . "'"); $x = $stand(); check($x['ohne'] === 1 && $x['anrufen'] === 1, 'zweimal erinnert: ' . json_encode($x));
    $p->exec("UPDATE posten SET fehler = '', stand = 'offen'"); $r->merken(); $d = json_decode((string)$env->db->setting('recall.gruppen'), true);
    $env->db->store('recall.gruppen', json_encode(['zeit' => time() - 60] + $d)); $r->merken();
    check(json_decode((string)$env->db->setting('recall.gruppen'), true)['zeit'] <= time() - 60, 'ohne Änderung nicht jede Minute geschrieben');
}

/** Zusammenlegen beim Umzug: Gruppe und Schreibweise. */
function test_uebernahme_gruppe_und_umlaut(): void {
    [$env, $ids] = zs_env();
    $g = new Groups($env->db, $env->modules); $g->set('Labor', [], []); $g->set('Empfang', [], []);
    $env->users->setRoles($ids['paul'], ['Labor']);
    $z = zs($env); $z->speichern(0, rein('Impfmanagement', [$ids['emma']], 'Empfang'));
    funktionen([['id' => 1, 'name' => 'Impfmanagement', 'gruppe' => 'Labor', 'personen' => ['carla']], ['id' => 2, 'name' => 'Überweisungen', 'gruppe' => '', 'personen' => ['carla']], ['id' => 4, 'name' => 'überweisungen', 'gruppe' => '', 'personen' => ['paul']]], ['1' => 1, '2' => 2, '4' => 1]);
    $z->einsammeln(); $l = array_column(zs($env)->alle(), null, 'id');
    check(array_keys($l) === [1, 2, 4] && $l[2]['personen'] === [$ids['carla']] && $l[4]['personen'] === [$ids['paul']], 'zwei aus Aufgaben bleiben zwei: ' . json_encode($l));
    check($l[1]['gruppe'] === 'Empfang' && $l[1]['personen'] === [$ids['emma'], $ids['carla'], $ids['paul']], 'Mitglieder der zweiten Gruppe kommen einzeln dazu');
}

function test_umbenennen_behaelt_haken(): void {
    [$env, $ids] = zs_env();
    $z = zs($env); $id = $z->speichern(0, rein('DMP', [$ids['carla']]));
    $z->speichern($id, rein('Chronikerbetreuung', [$ids['carla']], '', '', ['dmp-ohne-termin', 'recall-dmp']));
    check($z->gewaehlt($z->eins($id)) === ['dmp-ohne-termin', 'recall-dmp'], 'gesetzte Haken bleiben beim Umbenennen');
    $z->speichern($id, rein('DMP', [$ids['carla']], '', '', ['dmp-ohne-termin', 'recall-dmp']));
    check($z->gewaehlt($z->eins($id)) === ['dmp-ohne-termin', 'recall-dmp'], 'und zurück');
}

function test_vertretung_bei_gesperrtem_konto(): void {
    [$env, $ids] = zs_env(['tasks', 'auswertung']);
    $id = zs($env)->speichern(0, rein('DMP', [$ids['carla']], '', (string)$ids['emma']));
    zahlen(['dmp-ohne-termin' => 7]);
    check(zs($env)->karte($ids['emma']) === '', 'Carla ist da');
    $env->db->query('UPDATE users SET active=0 WHERE id=?', [$ids['carla']]);
    check(str_contains($h = zs($env)->karte($ids['emma']), 'in Vertretung für Carla Muster') && str_contains($h, '<strong>7</strong>'), 'Konto gesperrt: Vertretung sieht die Karte: ' . $h);
    [$b] = admin_browser($env); check(str_contains($b->get(Zustaendigkeiten::PFAD)->body, 'zurzeit niemand (Konto gesperrt)'), 'steht im Reiter');
    // Nur eine Vertretung eingetragen, sonst niemand
    zs($env)->speichern(0, rein('Abrechnung', [], '', (string)$ids['paul'], ['nachmelden'])); zahlen(['nachmelden' => 2]);
    check(str_contains(zs($env)->karte($ids['paul']), '<span class="tag">in Vertretung</span>'), 'ohne Zuständige');
}

function test_viele_anlaesse(): void {
    [$env, $ids] = zs_env();
    zs($env)->speichern(0, rein('Impfen', [$ids['carla']], '', '', ['nachmelden', 'recall-impfung']));
    zahlen(['nachmelden' => 1]);
    recall_zahlen($env, array_map(static fn(int $i): array => ['id' => $i, 'name' => "Impfung $i", 'gruppe' => 'impfung', 'anrufen' => 2, 'faellig' => 3, 'ohne' => 0], range(1, 8)));
    $z = zs($env)->fuer($ids['carla'])['karten'][0]['zeilen'];
    check(count($z) === 12 && array_sum(array_column($z, 'n')) === 1 + 8 * 5 && $z[11]['was'] === 'weitere im Recall' && $z[11]['n'] === 15 && $z[11]['link'] === '/verwaltung/recall', 'nichts fällt still weg: ' . json_encode($z[11]));
}

/** Fehlt einer ganzen Gruppe das Recht: eine Zeile, Namen aufklappbar, Weg zur Gruppe. */
function test_recht_fehlt_gruppe(): void {
    [$env, $ids] = zs_env(['tasks', 'auswertung']);
    (new Groups($env->db, $env->modules))->set('Team', [], []);
    for ($i = 1; $i <= 20; $i++) $env->users->setRoles($env->users->create("mfa$i", "Person $i", false), ['Team']);
    zs($env)->speichern(0, rein('Abrechnung', [], 'Team', '', ['nachmelden']));
    [$b] = admin_browser($env); $s = $b->get(Zustaendigkeiten::PFAD)->body;
    check(substr_count($s, 'Recht fehlt') === 1 && str_contains($s, '<summary>20 von 20 Personen</summary>') && str_contains($s, 'href="/verwaltung/gruppen?name=Team#rechte-auswertung">Rechte der Gruppe Team öffnen</a>'), 'eine Zeile: ' . $s);
    check(substr_count($b->get('/verwaltung/gruppen?name=Team')->body, 'id="rechte-auswertung"') === 1 && !str_contains($b->get('/verwaltung/gruppen')->body, 'id="rechte-'), 'Sprungziel in der Gruppe, nie doppelt');
}

run_tests();
