<?php
declare(strict_types=1);
// „Schutz prüfen“, wartende Sicherheitsupdates und Neustart nach Sicherheitsupdates von Ubuntu: nur lesen und Anfragedateien, alles mit nachgestelltem Stand.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{ModuleAdmin, Overview, Schutz, ServerNeustart, Sicherheitsupdate, Updates, Web};

function schutz_env(): array {
    $env = new Env();
    foreach (['update', 'wartung', 'module', 'ueberblick'] as $d) mkdir($env->dir . '/' . $d);
    [Updates::$state, ServerNeustart::$ordner, ModuleAdmin::$state, Overview::$state] = array_map(fn($d) => $env->dir . '/' . $d, ['update', 'wartung', 'module', 'ueberblick']);
    Updates::$unit = Web::$restartUnit = ServerNeustart::$unit = ModuleAdmin::$unit = $env->dir . '/einheit'; touch($env->dir . '/einheit');
    stand($env, 'update/status', ['state' => 'idle', 'checked_at' => time(), 'available' => []]);
    [$b] = admin_browser($env);
    $up = new Updates($env->db, $env->config);
    $b->web = fn() => $b->defaultWeb(null, $up);
    return [$env, $b, $up];
}

function stand(Env $env, string $datei, array $d): void { file_put_contents($env->dir . '/' . $datei . '.json', json_encode($d)); }
function auftrag(Env $env, string $name): ?array {
    $f = $env->dir . '/anfragen/' . $name . '.json';
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    @unlink($f);
    return $d;
}
function sicherheit(array $mehr = []): array { return ['state' => 'idle', 'checked_at' => time(), 'sicherheit' => $mehr + ['version' => '9.0.0', 'signed' => true, 'von_hand' => false, 'liste' => [['version' => '9.0.0', 'text' => 'GEHEIMER SATZ']]],
    'available' => ['core' => [['version' => '9.0.0', 'prerelease' => false, 'notes' => '', 'signed' => true]]]]; }
function mitarbeiter(Env $env, Browser $b): Browser {
    $env->user('bert');
    $m = new Browser($env); $m->web = $b->web;
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    return $m;
}

function test_liste_und_abhaken(): void {
    [$env, $b] = schutz_env();
    $s = $b->get('/verwaltung/sicherheit?bereich=schutz')->body;
    check(str_contains($s, '<h2 id="luecke">Sicherheitslücke melden</h2>') && str_contains($s, 'href="https://praxisherz.de/hilfe/support/"') && str_contains($s, 'href="https://github.com/hau-si/praxisherz/security"') && str_contains($s, 'keine Patientendaten'), 'Abschnitt „Sicherheitslücke melden“ fehlt');
    check(str_contains($s, 'Schutz prüfen</span>') && str_contains($s, 'id="sp-platte"') && str_contains($s, 'BitLocker') && str_contains($s, '72 Stunden') && str_contains($s, 'Art. 33 DSGVO'), 'Reiter mit Liste und Hilfe zum Vorfall');
    check(strpos($s, 'id="sp-app"') < strpos($s, 'id="sp-platte"') && strpos($s, 'id="sp-platte"') < strpos($s, 'id="sp-viren"'), 'Wichtigstes zuerst');
    check(!preg_match('/ist sicher\b|vollständig geschützt/', $s), 'kein Versprechen');
    foreach (array_keys(Schutz::HAND) as $h) if (!in_array($h, ['ausserhaus', 'rueckspiel', 'fristen'], true)) check(str_contains($s, 'name="punkt" value="' . $h . '"'), 'Punkt zum Abhaken fehlt: ' . $h);
    $r = $b->post('/verwaltung/schutz', ['aktion' => 'bestaetigen', 'punkt' => 'platte']);
    check($r->status === 303 && str_contains((string)$r->header('Location'), '#sp-platte'), 'Abhaken');
    $s = $b->get('/verwaltung/sicherheit?bereich=schutz')->body;
    check(preg_match('#id="sp-platte"><span class="tag ok">.*?Bestätigt von .{1,80} am ' . date('d\.m\.Y') . '#s', $s) === 1, 'Name und Datum stehen dabei');
    // nach einem Jahr wird neu gefragt
    $env->db->store('schutz.hand', json_encode(['platte' => ['zeit' => time() - 366 * 86400, 'wer' => 'Dr. Erika Beispiel']]));
    check(preg_match('#id="sp-platte"><span class="tag warn">#', $b->get('/verwaltung/sicherheit?bereich=schutz')->body) === 1, 'nach einem Jahr wieder offen');
    check($b->post('/verwaltung/schutz', ['aktion' => 'bestaetigen', 'punkt' => 'alles'])->status === 422, 'unbekannter Punkt');
    $b->post('/verwaltung/schutz', ['aktion' => 'neu']);
    check(auftrag($env, 'ueberblick') !== null, 'Neu prüfen fordert die Messwerte an');
    check(mitarbeiter($env, $b)->get('/verwaltung/sicherheit?bereich=schutz')->status === 403, 'nur für Admins');
}

function punkt(Env $env, string $id, array $adressen = []): array {
    $o = new Overview($env->db, $env->users, $env->modules);
    $l = array_column((new Schutz($env->db, $env->users, $o, new Updates($env->db, $env->config), null, [], $adressen))->punkte(), null, 'id');
    return $l[$id];
}

function test_messwerte_und_ampeln(): void {
    [$env] = schutz_env();
    check(punkt($env, 'ubuntu')['ampel'] === 'gelb' && punkt($env, 'platte')['ampel'] === 'gelb', 'ohne Messwerte nie grün');
    stand($env, 'wartung/schutz', ['zeit' => time(), 'verschluesselt' => true, 'ubuntu' => ['an' => true, 'lauf' => time(), 'offen' => 0]]);
    check(punkt($env, 'ubuntu')['ampel'] === 'gruen' && punkt($env, 'platte')['ampel'] === 'gruen' && punkt($env, 'platte')['hand'] === '', 'gemessen und gut: nichts abzuhaken');
    stand($env, 'wartung/schutz', ['zeit' => time(), 'verschluesselt' => false, 'ubuntu' => ['an' => false, 'lauf' => time(), 'offen' => 3]]);
    check(punkt($env, 'ubuntu')['ampel'] === 'rot' && punkt($env, 'platte')['hand'] === 'platte', 'ausgeschaltet ist rot');
    stand($env, 'wartung/schutz', ['zeit' => time(), 'verschluesselt' => null, 'ubuntu' => ['an' => true, 'lauf' => time(), 'offen' => 3]]);
    check(punkt($env, 'ubuntu')['ampel'] === 'gelb' && str_contains(punkt($env, 'ubuntu')['text'], '3 stehen'), 'ausstehende');
    check(punkt($env, 'router', ['10.0.0.5', '192.0.2.5'])['ampel'] === 'gelb' && punkt($env, 'router', ['8.8.8.8'])['ampel'] === 'rot', 'öffentliche Adresse ist rot');
    check(punkt($env, 'viren')['frei'] && punkt($env, 'viren')['ampel'] === 'gelb', 'Virenschutz ist freiwillig');
    stand($env, 'wartung/neustart', ['noetig' => true, 'sicherheit' => true, 'seit' => time() - 60]);
    check(punkt($env, 'neustart')['ampel'] === 'gelb', 'Neustart steht aus');
    stand($env, 'wartung/neustart', ['noetig' => true, 'sicherheit' => true, 'seit' => time() - 60, 'einstellung' => 'nie']);
    check(punkt($env, 'neustart')['ampel'] === 'rot', 'Neustart wartet auf den Admin');
    // nie grün, solange nichts festgestellt ist
    stand($env, 'wartung/neustart', []); unlink($env->dir . '/wartung/schutz.json');
    check(punkt($env, 'neustart')['ampel'] === 'gelb', 'Neustart nie gemessen');
    ServerNeustart::$unit = $env->dir . '/fehlt';
    check(punkt($env, 'neustart')['ampel'] === 'rot', 'Dienst für den Neustart fehlt');
    ServerNeustart::$unit = $env->dir . '/einheit';
    stand($env, 'update/status', sicherheit());
    check(punkt($env, 'praxisherz')['ampel'] === 'rot', 'Sicherheitsupdate ist rot');
}

function test_loeschfristen(): void {
    [$env] = schutz_env();
    $ids = array_keys(array_filter($env->modules->all(), fn($m) => !empty($m['setup']['overview'])));
    check($ids !== [] && punkt($env, 'fristen')['ampel'] === 'gelb' && str_contains(punkt($env, 'fristen')['text'], 'Noch nicht festgestellt'), 'keine Auskunft: nie grün');
    $pfad = $env->modules->all()[$ids[0]]['web']['path'];
    $melden = function (array $fristen) use ($env, $ids): array {
        foreach ($ids as $id) stand($env, "ueberblick/$id", ['zeit' => time(), 'items' => [], 'auskunft' => ['fristen' => $id === $ids[0] ? $fristen : []]]);
        return punkt($env, 'fristen');
    };
    // Belege ohne einstellbare Frist und offene Vorgänge sind keine Versäumnisse
    check($melden([['was' => 'Belege', 'nach' => '', 'link' => ''], ['was' => 'Offene Anliegen', 'nach' => '', 'link' => $pfad . '/einstellungen']])['ampel'] === 'gruen', 'bleibt mit Absicht');
    $p = $melden([['was' => 'Verlauf', 'nach' => '', 'link' => $pfad . '/einstellungen']]);
    check($p['ampel'] === 'gelb' && $p['hand'] === 'fristen', 'einstellbar, aber auf nie: abhakbar');
    $env->db->store('schutz.hand', json_encode(['fristen' => ['zeit' => time(), 'wer' => 'Dr. Erika Beispiel']]));
    check(punkt($env, 'fristen')['ampel'] === 'gruen', 'bewusst so gelassen');
}

function test_mail_fehlt(): void {
    [$env] = schutz_env();
    $o = new Overview($env->db, $env->users, $env->modules);
    $p = fn(?array $mail) => array_column((new Schutz($env->db, $env->users, $o, null, null, [], [], null, $mail))->punkte(), null, 'id')['meldung'] ?? null;
    check($p(null) === null && $p(['', ''])['ampel'] === 'gruen' && $p(['Keine Adresse.', '/x'])['ampel'] === 'gelb', 'fehlende Adresse für Meldungen steht in der Liste');
}

function test_sicherung_und_blatt(): void {
    [$env, $b, $up] = schutz_env();
    \Praxisherz\Core\Backup::$state = $env->dir . '/sicherung'; mkdir($env->dir . '/sicherung');
    \Praxisherz\Core\Backup::$unit = $env->dir . '/einheit';
    $bk = new \Praxisherz\Core\Backup($env->db, $env->modules);
    $liste = fn() => array_column((new Schutz($env->db, $env->users, new Overview($env->db, $env->users, $env->modules, backup: $bk), $up, $bk))->punkte(), null, 'id');
    $p = $liste();
    check([$p['sicherung']['ampel'], $p['blatt']['ampel'], $p['ausserhaus']['ampel'], $p['rueckspiel']['ampel']] === ['rot', 'rot', 'gelb', 'gelb'] && $p['ausserhaus']['hand'] === 'ausserhaus', 'nichts eingerichtet: ' . json_encode(array_column($p, 'ampel', 'id')));
    $gut = ['ziel' => ['art' => 'ziel', 'id' => 'nas', 'name' => 'NAS', 'ordner' => 'x'], 'eingerichtet' => true, 'letzte_sicherung' => ['ok' => true, 'zeit' => time() - 3600],
        'online' => ['anbieter' => 'hetzner', 'ort' => 'x', 'bucket' => 'x', 'ordner' => 'x'], 'online_sicherung' => ['ok' => true, 'zeit' => time() - 3600], 'letzte_probe' => ['ok' => true, 'zeit' => time() - 86400]];
    stand($env, 'sicherung/status', $gut);
    $p = $liste();
    check([$p['sicherung']['ampel'], $p['blatt']['ampel'], $p['ausserhaus']['ampel'], $p['rueckspiel']['ampel']] === ['gruen', 'gruen', 'gruen', 'gruen'], 'alles da: ' . json_encode(array_column($p, 'ampel', 'id')));
    stand($env, 'sicherung/status', ['letzte_sicherung' => ['ok' => true, 'zeit' => time() - 5 * 86400], 'online_sicherung' => ['ok' => false, 'zeit' => time()]] + $gut);
    $p = $liste();
    check($p['sicherung']['ampel'] === 'rot' && $p['ausserhaus']['ampel'] === 'rot', 'zu alt bzw. gescheitert');
}

function test_unbenutzte_und_gemeinsame_konten(): void {
    [$env, $b] = schutz_env();
    $env->user('karin');
    $env->db->query('UPDATE users SET created_at=?', [time() - 400 * 86400]);
    check(punkt($env, 'konten')['ampel'] === 'grau' && punkt($env, 'admins')['ampel'] === 'grau' && str_contains(punkt($env, 'konten')['text'], 'das Ergebnis steht ab ' . date('d.m.Y', strtotime(date('Y-m-d') . ' +90 days'))), 'noch nicht lange genug gezählt: nicht grün');
    check(str_contains($b->get('/verwaltung/sicherheit?bereich=schutz')->body, ' noch offen, '), 'in der Zeile oben genannt');
    $env->db->store('zuletzt.seit', date('Y-m-d', time() - 100 * 86400));
    check(str_contains(punkt($env, 'konten')['text'], 'karin'), 'unbenutztes Konto wird genannt');
    $b->post('/abmelden', []);
    $m = new Browser($env); $m->web = $b->web;
    $m->post('/anmelden', ['login' => 'karin', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($env->db->setting('zuletzt.' . $env->users->byLogin('karin')['id']) === date('Y-m-d') && punkt($env, 'konten')['ampel'] === 'gruen', 'nach der Anmeldung wieder benutzt (nur der Tag gespeichert)');
    $env->db->query("UPDATE users SET admin=1, login='empfang2' WHERE login='karin'");
    check(punkt($env, 'admins')['ampel'] === 'gelb' && str_contains(punkt($env, 'admins')['text'], 'empfang2'), 'gemeinsames Admin-Konto');
}

function test_diagnose_nur_ampeln(): void {
    [$env, $b] = schutz_env();
    $env->user('jana');
    $env->db->query("UPDATE users SET login='empfang7', admin=1 WHERE login='jana'");
    $t = $b->get('/verwaltung/sicherheit/diagnose.txt')->body;
    check(str_contains($t, '== Schutz prüfen ==') && str_contains($t, '- GELB: Festplatte verschlüsselt'), 'Ampeln im Diagnose-Paket');
    check(!str_contains($t, 'empfang7'), 'keine Kontonamen im Diagnose-Paket');
}

function test_sicherheitsupdate_startseite(): void {
    [$env, $b] = schutz_env();
    check(!str_contains($b->get('/')->body, 'id="sicherheitsupdate"'), 'ohne Update keine Karte');
    $m = mitarbeiter($env, $b);
    stand($env, 'update/status', sicherheit());
    $s = $b->get('/')->body;
    check(str_contains($s, 'id="sicherheitsupdate"') && str_contains($s, 'spielt es von selbst ein') && !str_contains($s, 'GEHEIMER SATZ'), 'Karte für Admins, ohne Einzelheiten');
    check(!str_contains($m->get('/')->body, 'id="sicherheitsupdate"'), 'andere erst, wenn es wartet');
    stand($env, 'update/status', sicherheit(['signed' => false]));
    check(str_contains($b->get('/')->body, 'nicht selbst prüfen') && str_contains($b->get('/')->body, 'Jetzt einspielen'), 'unsigniert: Admin muss es tun');
    $t = $m->get('/')->body;
    check(str_contains($t, 'Bitte Admin Bescheid geben') && !str_contains($t, '9.0.0'), 'ein Satz für alle anderen');
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'Sicherheitsupdate einspielen: Praxisherz'), 'Punkt im Überblick');
    stand($env, 'update/status', sicherheit(['version' => '0.0.1']));
    check(!str_contains($b->get('/')->body, 'id="sicherheitsupdate"'), 'schon eingespielt');
    // Module
    stand($env, 'module/status', ['installed' => [['id' => 'kasse', 'name' => 'Kasse', 'version' => '1.0.0', 'update' => ['version' => '1.1.0', 'source' => 'mitgeliefert', 'signed' => null, 'sicherheit' => 1, 'sicher' => ['version' => '1.1.0', 'signed' => null, 'von_hand' => false, 'kennung' => '1.1.0']]]]]);
    $o = (new Sicherheitsupdate(null, new ModuleAdmin($env->db, $env->modules)))->offen();
    check(count($o) === 1 && $o[0]['name'] === 'Modul Kasse' && !$o[0]['wartet'], 'Modul mit Sicherheitsupdate');
    // von Hand zurückgegangen: nur noch gemeldet; eine neuere Version kommt wieder von selbst
    stand($env, 'update/status', sicherheit());
    stand($env, 'update/automatik', ['zurueck_von' => '9.0.0']);
    check(str_contains($b->get('/')->body, 'zurückgewechselt'), 'Rückkehr von Hand wird erklärt');
    stand($env, 'update/automatik', ['zurueck_von' => '8.0.0', 'kennung' => '9.0.0', 'seit' => time() - 7 * 3600]);
    check(!str_contains($b->get('/')->body, 'zurückgewechselt') && str_contains($m->get('/')->body, 'Bitte Admin Bescheid geben'), 'neuere Version; wartet seit sieben Stunden');
}

function test_schalter_auf_der_updateseite(): void {
    [$env, $b] = schutz_env();
    stand($env, 'update/status', sicherheit());
    $s = $b->get('/verwaltung/updates')->body;
    check(str_contains($s, 'aria-label="Sicherheitsupdates von selbst einspielen"') && str_contains($s, 'aria-checked="true"') && str_contains($s, '<span class="tag err">Sicherheitsupdate</span>'), 'Schalter ist ab Werk an, Version gekennzeichnet');
    $b->post('/verwaltung/updates', ['aktion' => 'sicherheit', 'an' => '0']);
    check(auftrag($env, 'update') === ['action' => 'sicherheit', 'an' => false], 'Auftrag zum Abschalten');
    stand($env, 'update/einstellungen', ['sicherheit_auto' => false]);
    check(str_contains($b->get('/verwaltung/updates')->body, 'aria-checked="false"') && str_contains($b->get('/')->body, 'ausgeschaltet'), 'ausgeschaltet');
}

function test_neustart_seite_und_ankuendigung(): void {
    [$env, $b] = schutz_env();
    $seite = '/verwaltung/server?bereich=neustart';
    $s = $b->get($seite)->body;
    check(str_contains($s, 'name="wert" value="sofort" checked') && str_contains($s, 'Telefonanlage und Notfallruf') && str_contains($s, 'kein Neustart nötig'), 'Vorgabe sofort, Hinweis zur Telefonanlage');
    check(json_decode($b->get('/sitzung/stand')->body, true)['ankuendigung'] === null, 'nichts anzukündigen');
    $um = intdiv(time() + 600, 60) * 60;
    stand($env, 'wartung/neustart', ['phase' => 'angekuendigt', 'um' => $um, 'noetig' => true, 'sicherheit' => true, 'verschoben' => 1]);
    $a = json_decode(mitarbeiter($env, $b)->get('/sitzung/stand')->body, true)['ankuendigung'];
    check(str_contains($a['titel'], date('H:i', $um)) && str_contains($a['titel'], '3 Minuten') && str_contains($a['text'], 'speichern'), 'Ankündigung für alle: ' . json_encode($a));
    $s = $b->get($seite)->body;
    check(str_contains($s, 'data-loeschen="Jetzt neu starten?"') && str_contains($s, 'Um 1 Stunde verschieben') && str_contains($s, 'Noch 2-mal'), 'Knöpfe für Admins');
    check(!str_contains($s, 'Server neu starten</button>') && substr_count($s, 'data-loeschen="Jetzt neu starten?"') === 1 && str_contains($s, 'etwa 3 Minuten'), 'nur ein Knopf für denselben Neustart');
    foreach ([['verschieben', []], ['sofort', []], ['pruefen', []], ['einstellung', ['wert' => 'nachts']]] as [$art, $mehr]) {
        check($b->post('/verwaltung/neustart', ['art' => $art] + $mehr)->status === 303 && auftrag($env, 'neustart') === ['art' => $art] + $mehr, 'Auftrag ' . $art);
    }
    $b->post('/verwaltung/neustart', ['art' => 'einstellung', 'wert' => 'immer']);
    check(auftrag($env, 'neustart') === null, 'unbekannte Einstellung');
    stand($env, 'wartung/neustart', ['phase' => 'angekuendigt', 'um' => time() + 3700, 'verschoben' => 3]);
    check(ServerNeustart::ankuendigung() === null && !str_contains($b->get($seite)->body, 'Um 1 Stunde verschieben'), 'erst zehn Minuten vorher, höchstens dreimal verschieben');
    stand($env, 'wartung/neustart', ['phase' => 'angekuendigt', 'um' => time() - 60, 'wartet_auf' => 'ein Telefonat']);
    check(str_contains((string)ServerNeustart::ankuendigung()['text'], 'wartet noch auf ein Telefonat'), 'wartet');
    stand($env, 'wartung/neustart', ['nach' => ['zeit' => time() - 9 * 86400, 'ok' => false, 'fehler' => ['Modul Telefon']]]);
    check(str_contains($b->get('/')->body, 'Nach dem Neustart läuft etwas nicht') && ServerNeustart::ankuendigung() === null, 'Startseite meldet den Fehler, bis er behoben ist');
    $s = $b->get($seite)->body;
    check(str_contains($s, 'läuft etwas nicht: Modul Telefon') && str_contains($s, 'Noch einmal prüfen') && str_contains($s, 'value="server"'), 'was zu tun ist, steht dabei');
    // Telefonat: erst nachfragen, eine Sicherung nie abbrechen
    stand($env, 'wartung/neustart', ['noetig' => true, 'sicherheit' => true, 'abgelehnt' => ['zeit' => time(), 'grund' => 'ein Telefonat', 'trotzdem' => true]]);
    check(str_contains($b->get($seite)->body, 'Trotzdem jetzt') && str_contains($b->get($seite)->body, 'Gerade läuft ein Telefonat'), 'Telefonat: Rückfrage');
    $b->post('/verwaltung/neustart', ['art' => 'sofort', 'trotzdem' => '1']);
    check(auftrag($env, 'neustart') === ['art' => 'sofort', 'trotzdem' => true], 'Auftrag trotzdem');
    stand($env, 'wartung/neustart', ['noetig' => true, 'sicherheit' => true, 'abgelehnt' => ['zeit' => time(), 'grund' => 'die Sicherung', 'trotzdem' => false]]);
    check(!str_contains($b->get($seite)->body, 'Trotzdem jetzt') && str_contains($b->get($seite)->body, 'später noch einmal'), 'Sicherung: kein Trotzdem');
    stand($env, 'wartung/neustart', ['noetig' => true, 'prueft' => time()]);
    check($b->get($seite)->header('Refresh') !== null, 'die Seite wartet auf die Antwort');
    stand($env, 'wartung/neustart', []);
    stand($env, 'update/status', ['ankuendigung' => ['um' => time() + 200]] + sicherheit());
    check(str_contains((string)ServerNeustart::ankuendigung()['titel'], 'Sicherheitsupdate'), 'Update wird angekündigt');
    $py = (string)file_get_contents(dirname(__DIR__, 2) . '/core/lib/praxisherz/neustart.py');
    check(str_contains($py, 'VERSCHIEBEN_MAX = ' . ServerNeustart::VERSCHIEBEN_MAX . "\n") && str_contains($py, "EINSTELLUNGEN = ('" . implode("', '", array_keys(ServerNeustart::WAHL)) . "')"), 'gleiche Werte wie im Dienst');
}

run_tests();
