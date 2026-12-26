<?php
declare(strict_types=1);
// Bereiche der Praxis und Bereich/Telefon je PC (Einrichtung → Arbeitsplätze): Liste, Übernahme aus Aufgaben und Telefon, Kopf für die Module,
// Seite mit den Reitern „Bereiche“ und „PCs“. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Bereiche, Modules, Starter, Web};

function be_env(): array {
    $env = new Env();
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id === 'kasse') $m['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
        $mods[] = $m;
    }
    $env->modules = Modules::fromArray($mods);
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0, 'Testzertifikat');
    Bereiche::$wurzel = $env->dir . '/spool';
    foreach (['tasks', 'telefon'] as $m) mkdir($env->dir . '/spool/' . $m, 0777, true);
    return [$env, new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt)];
}

function be_web(Env $env, Starter $st, Browser $b): void {
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
}

function test_liste(): void {
    [$env] = be_env();
    $be = new Bereiche($env->db);
    check(!$be->gesetzt() && $be->alle() === [] && $be->kopf(null) === [], 'anfangs keine Liste, nichts im Kopf');
    $a = $be->speichern(0, '  Empfang ', 2);
    $b = $be->speichern(0, 'Labor', 5);
    check($a === Bereiche::START_ID && $b === Bereiche::START_ID + 1 && $be->gesetzt(), 'neue Kennungen ab ' . Bereiche::START_ID);
    foreach ([['empfang', 0], ['', 0], ['Neu', 21]] as [$n, $f]) {
        try { $be->speichern(0, $n, $f); check(false, 'angenommen: ' . $n . '/' . $f); } catch (InvalidArgumentException) {}
    }
    $be->speichern($b, 'Labor 1', 6);
    check($be->alle()[1] === ['id' => $b, 'name' => 'Labor 1', 'farbe' => 6], 'umbenannt');
    check($be->kopf(null) === ['bereiche' => $be->alle(), 'bereiche_uebernommen' => false], 'Kopf ohne PC');
    check($be->loeschen($a) === 'Empfang' && count($be->alle()) === 1, 'gelöscht');
}

function test_uebernahme(): void {
    [$env] = be_env();
    $be = new Bereiche($env->db);
    $be->speichern(0, 'Labor', 0);   // schon angelegt: gleichnamiger aus Aufgaben bleibt weg
    $pc = 'a1b2c3d4e5f60718';
    file_put_contents(Bereiche::ordner('tasks') . '/bereiche.json', json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Empfang', 'farbe' => 2], ['id' => 4, 'name' => 'labor', 'farbe' => 0],
        ['id' => 'x', 'name' => 'Falsch']], 'pcs' => [$pc => 3, '../boese' => 3], 'aufgaben' => ['3' => 2]]));
    file_put_contents(Bereiche::ordner('telefon') . '/telefone.json', json_encode(['format' => 1, 'telefone' => [['nummer' => '201', 'name' => 'Empfang'], ['nummer' => 'x9', 'name' => 'Falsch']],
        'plaetze' => [$pc => '201', 'b2' => '999']]));
    $be->einsammeln();
    $namen = array_column($be->alle(), 'name', 'id');
    check($namen === [Bereiche::START_ID => 'Labor', 3 => 'Empfang'], 'Aufgaben übernommen mit Kennung, gleicher Name ausgelassen: ' . json_encode($namen));
    check($be->zuordnung() === [$pc => ['bereich' => 3, 'telefon' => '201']], 'PC-Bereich und Telefon übernommen: ' . json_encode($be->zuordnung()));
    check($be->telefone() === [['nummer' => '201', 'name' => 'Empfang']], 'Telefonliste geprüft');
    $tel = json_decode((string)file_get_contents(Bereiche::ordner('telefon') . '/pc-telefon.json'), true);
    check($tel === ['format' => 1, 'telefone' => [$pc => '201']], 'pc-telefon.json für das Modul Telefon');
    check($be->kopf($pc) === ['bereiche' => $be->alle(), 'bereiche_uebernommen' => true, 'bereich' => 3, 'telefon' => '201'], 'Kopf mit Bereich und Telefon des PCs');
    // nur einmal: spätere Änderungen in Aufgaben überschreiben nichts
    file_put_contents(Bereiche::ordner('tasks') . '/bereiche.json', json_encode(['format' => 1, 'plaetze' => [['id' => 7, 'name' => 'Neu']], 'aufgaben' => ['3' => 2]]));
    $be->einsammeln();
    check(count($be->alle()) === 2, 'Übernahme nur einmal');
    try { $be->loeschen(3); check(false, 'Bereich mit Aufgaben gelöscht'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), '2 Aufgaben'), 'Grund nennt die Aufgaben'); }
    // Zuordnung ändern; unbekannter Bereich/Telefon abgelehnt
    $be->zuordnen([$pc], [$pc => (string)Bereiche::START_ID], [$pc => '']);
    check($be->zuordnung() === [$pc => ['bereich' => Bereiche::START_ID, 'telefon' => '']], 'neu zugeordnet');
    check(json_decode((string)file_get_contents(Bereiche::ordner('telefon') . '/pc-telefon.json'), true)['telefone'] === [], 'Telefon entfernt (leere Liste)');
    foreach ([[[$pc => '77'], [$pc => '']], [[$pc => '0'], [$pc => '555']]] as [$bz, $tz]) {
        try { $be->zuordnen([$pc], $bz, $tz); check(false, 'unbekannt angenommen'); } catch (InvalidArgumentException) {}
    }
    // Letzte Anrufer im Fenster des Agenten: Vorgabe an, je PC abschaltbar
    $datei = fn(): array => json_decode((string)file_get_contents(Bereiche::ordner('telefon') . '/pc-telefon.json'), true);
    check($be->ohneAnrufer() === [] && !isset($datei()['ohne_anrufer']), 'Vorgabe: Anrufer überall');
    $be->anruferSetzen([$pc, 'b2'], ['b2']);
    check($be->ohneAnrufer() === [$pc] && $datei()['ohne_anrufer'] === [$pc], 'ein PC ohne Anrufer');
    check($be->abWarteschlange() === [] && !isset($datei()['warteschlange']), 'Vorgabe: Fenster „Anruf“ erst beim Klingeln');
    $be->abWarteschlangeSetzen([$pc, 'b2'], [$pc, '../x']);
    check($be->abWarteschlange() === [$pc] && $datei()['warteschlange'] === [$pc], 'ein PC ab Warteschlange');
    $be->pcEntfernt($pc);
    check($be->abWarteschlange() === [] && !isset($datei()['warteschlange']), 'mit dem PC verschwindet auch dieser Haken');
    check($be->ohneAnrufer() === [], 'mit dem PC verschwindet auch der Haken');
    check($be->zuordnung() === [], 'entfernter PC verliert seine Zuordnung');
}

function test_seite_und_kopf(): void {
    [$env, $st] = be_env();
    [$b] = admin_browser($env);
    be_web($env, $st, $b);
    $ap = new Arbeitsplaetze($env->db);
    $ap->annahme(true);
    $p = $ap->anmelden('EMPFANG-PC', 'windows', $b->ip);
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt = ?', [time()]);
    file_put_contents(Bereiche::ordner('telefon') . '/telefone.json', json_encode(['format' => 1, 'telefone' => [['nummer' => '201', 'name' => 'Empfang']], 'plaetze' => (object)[]]));
    $s = $b->get('/hilfe/arbeitsplatz?ansicht=bereiche')->body;
    check(str_contains($s, 'Noch kein Bereich') && str_contains($s, 'href="/hilfe/arbeitsplatz?ansicht=bereiche&amp;neu=1#neu"') && str_contains($s, 'aria-current="page"'), 'Reiter Bereiche leer mit „+“');
    check(str_contains($b->get('/hilfe/arbeitsplatz?ansicht=bereiche&neu=1')->body, 'name="aktion" value="bereich-speichern"'), 'Formular für einen neuen Bereich');
    $r = $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'bereich-speichern', 'id' => '0', 'name' => 'Empfang', 'farbe' => '2']);
    check($r->status === 303 && str_contains((string)$r->header('Location'), 'ansicht=bereiche'), 'Bereich angelegt: ' . $r->status);
    $s = $b->follow()->body;
    check(str_contains($s, 'Bereich gespeichert.') && str_contains($s, '<span class="bereich-punkt pf-2"') && str_contains($s, 'Noch ohne Bereich: EMPFANG-PC'), 'Bereich in der Liste, PC noch ohne');
    $id = (string)Bereiche::START_ID;
    // Reiter PCs: Bereich und Telefon je PC
    $s = $b->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($s, 'id="zuordnung"') && str_contains($s, 'name="bereich[' . $p['id'] . ']"') && str_contains($s, 'name="telefon[' . $p['id'] . ']"') && str_contains($s, '201 Empfang'), 'Reiter PCs mit Bereich und Telefon');
    $r = $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'pc-zuordnen', 'pc' => [$p['id'], 'fremd'], 'bereich' => [$p['id'] => $id], 'telefon' => [$p['id'] => '201']]);
    check($r->status === 303, 'PC zugeordnet: ' . $r->status);
    $be = new Bereiche($env->db);
    check($be->ohneAnrufer() === [] && str_contains($s, 'name="anrufer[]" value="' . $p['id'] . '" checked'), 'Haken „Letzte Anrufer“ an; Formular ohne das Feld ändert nichts');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'pc-zuordnen', 'pc' => [$p['id']], 'bereich' => [$p['id'] => $id], 'telefon' => [$p['id'] => '201'], 'anrufer_da' => '1']);
    check($be->ohneAnrufer() === [$p['id']] && !str_contains($b->get('/hilfe/arbeitsplatz')->body, 'value="' . $p['id'] . '" checked'), 'Haken weggenommen');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'pc-zuordnen', 'pc' => [$p['id']], 'bereich' => [$p['id'] => $id], 'telefon' => [$p['id'] => '201'], 'anrufer_da' => '1', 'anrufer' => [$p['id']]]);
    check($be->ohneAnrufer() === [] && $be->abWarteschlange() === [], 'Haken wieder gesetzt');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'pc-zuordnen', 'pc' => [$p['id']], 'bereich' => [$p['id'] => $id], 'telefon' => [$p['id'] => '201'], 'anrufer_da' => '1', 'anrufer' => [$p['id']], 'warteschlange' => [$p['id']]]);
    check($be->abWarteschlange() === [$p['id']] && str_contains($b->get('/hilfe/arbeitsplatz')->body, 'name="warteschlange[]" value="' . $p['id'] . '" checked'), '„ab Warteschlange“ gespeichert');
    check($be->zuordnung() === [$p['id'] => ['bereich' => (int)$id, 'telefon' => '201']], 'gespeichert, fremder PC übergangen');
    check(str_contains($b->get('/hilfe/arbeitsplatz?ansicht=bereiche')->body, 'EMPFANG-PC</span>'), 'PC erscheint beim Bereich');
    // Kopf für die Module
    $kopf = json_decode(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Arbeitsplatz')), true);
    check(($kopf['bereich'] ?? 0) === (int)$id && ($kopf['telefon'] ?? '') === '201' && ($kopf['bereiche'][0]['name'] ?? '') === 'Empfang' && $kopf['id'] === $p['id'], 'Kopf: ' . json_encode($kopf));
    require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
    $m = new PraxisherzModul('kasse', ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($kopf))]);
    check($m->arbeitsplatz()['bereich'] === (int)$id && $m->arbeitsplatz()['telefon'] === '201' && $m->bereiche() === ['liste' => [['id' => (int)$id, 'name' => 'Empfang', 'farbe' => 2]], 'uebernommen' => false], 'Modulhilfe liest Bereich und Telefon');
    check((new PraxisherzModul('kasse', []))->bereiche() === null, 'ohne Kopf: keine Bereiche');
    // „erkannt“ nur, wenn Agent und Browser dieselbe Adresse haben und der Agent verbunden ist
    $ip = (string)$env->db->one('SELECT ip FROM arbeitsplaetze WHERE id = ?', [$p['id']])['ip'];
    $jetzt = ['ip' => $ip, 'zuletzt' => time()];
    check(Arbeitsplaetze::erkannt($jetzt, $ip) && !Arbeitsplaetze::erkannt($jetzt, '192.0.2.222') && !Arbeitsplaetze::erkannt($jetzt, '') && !Arbeitsplaetze::erkannt(['zuletzt' => time() - 600] + $jetzt, $ip), 'PC erkannt');
    check(is_bool($kopf['erkannt'] ?? null) && $m->arbeitsplatz()['erkannt'] === $kopf['erkannt'] && $m->arbeitsplatz()['online'] === $kopf['online'], 'Kopf mit „erkannt“');
    // Gerät für „Daten prüfen“ je PC: Auswahl erst, wenn Fragebogen oder Signatur Geräte melden
    $seite = static fn(): string => $b->get('/hilfe/arbeitsplatz')->body;
    check(!str_contains($seite(), 'pruefgeraet') && !isset($kopf['pruefgeraet']) && $m->arbeitsplatz()['pruefgeraet'] === '', 'ohne Geräte keine Auswahl');
    foreach (['fragebogen' => [['id' => 'tablet:Ab12_x', 'name' => 'iPad Anmeldung'], ['id' => 'pad:9', 'name' => 'fremde Art'], ['id' => 'tablet:"><b>', 'name' => 'böse']], 'signatur' => [['id' => 'pad:3', 'name' => 'Pad Labor']]] as $mod => $g) {
        mkdir(Bereiche::$wurzel . '/' . $mod, 0777, true);
        file_put_contents(Bereiche::$wurzel . "/$mod/pruefgeraete.json", json_encode(['format' => 1, 'geraete' => $g]));
    }
    check($be->pruefgeraete() === [['id' => 'tablet:Ab12_x', 'name' => 'iPad Anmeldung'], ['id' => 'pad:3', 'name' => 'Pad Labor']], 'geprüfte Geräteliste: ' . json_encode($be->pruefgeraete()));
    check(str_contains($seite(), 'name="pruefgeraet[' . $p['id'] . ']"') && str_contains($seite(), 'Daten prüfen an'), 'Auswahl je PC');
    $zu = ['aktion' => 'pc-zuordnen', 'pc' => [$p['id']], 'bereich' => [$p['id'] => $id], 'telefon' => [$p['id'] => '201']];
    $b->post('/verwaltung/arbeitsplaetze', $zu + ['pruefgeraet_da' => '1', 'pruefgeraet' => [$p['id'] => 'pad:3']]);
    $kopf = json_decode(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Arbeitsplatz')), true);
    check(($kopf['pruefgeraet'] ?? '') === 'pad:3' && (new PraxisherzModul('kasse', ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($kopf))]))->arbeitsplatz()['pruefgeraet'] === 'pad:3', 'Kopf mit Gerät');
    $b->post('/verwaltung/arbeitsplaetze', $zu);
    check($be->pruefgeraetJePc() === [$p['id'] => 'pad:3'], 'Formular ohne das Feld ändert nichts');
    check($b->post('/verwaltung/arbeitsplaetze', $zu + ['pruefgeraet_da' => '1', 'pruefgeraet' => [$p['id'] => 'pad:77']])->status === 422 && $be->pruefgeraetJePc() === [$p['id'] => 'pad:3'], 'unbekanntes Gerät abgelehnt');
    unlink(Bereiche::$wurzel . '/signatur/pruefgeraete.json');
    check(str_contains($seite(), 'Gerät nicht mehr da'), 'verschwundenes Gerät bleibt sichtbar');
    // Dieser Rechner ist das Telefon: erst, wenn das Modul Telefon es kann; Nebenstelle und Kopf kommen von dort
    $tel = Bereiche::$wurzel . '/telefon/telefone.json';
    $melden = static fn(array $mehr, array $pc = []) => file_put_contents($tel, json_encode(['format' => 1, 'telefone' => array_merge([['nummer' => '201', 'name' => 'Empfang']], $pc), 'plaetze' => new stdClass()] + $mehr));
    $melden([]);
    $selbst = ['telefon' => [$p['id'] => 'pc']] + $zu;
    check(!str_contains($seite(), 'Dieser Rechner ist das Telefon') && $b->post('/verwaltung/arbeitsplaetze', $selbst)->status === 422, 'ohne das Modul keine Auswahl');
    $melden(['pc_moeglich' => true]);
    check(str_contains($seite(), 'Dieser Rechner ist das Telefon'), 'Auswahl');
    $b->post('/verwaltung/arbeitsplaetze', $selbst);
    $d = json_decode((string)file_get_contents(Bereiche::$wurzel . '/telefon/pc-telefon.json'), true);
    check(($d['pc_telefone'] ?? null) === [$p['id'] => 'EMPFANG-PC'] && $d['telefone'] === [], 'Auftrag an das Telefon: ' . json_encode($d));
    check(str_contains($seite(), 'wird angelegt'), 'noch ohne Nebenstelle');
    $melden(['pc_moeglich' => true], [['nummer' => '202', 'name' => 'EMPFANG-PC', 'pc' => $p['id']], ['nummer' => '203', 'name' => 'Frei', 'pc' => '-']]);
    $kopf = json_decode(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Arbeitsplatz')), true);
    check(($kopf['telefon'] ?? '') === '202' && str_contains($seite(), 'Nebenstelle 202') && !str_contains($seite(), '<option value="202"') && !str_contains($seite(), '<option value="203"'), 'eigene Nebenstelle');
    $melden(['pc_moeglich' => true, 'pc_fehler' => 'Höchstens 100 <Telefone>.']);
    check(str_contains($seite(), 'Höchstens 100 &lt;Telefone&gt;.'), 'Grund sichtbar');
    $b->post('/verwaltung/arbeitsplaetze', $zu);
    check(!str_contains((string)file_get_contents(Bereiche::$wurzel . '/telefon/pc-telefon.json'), 'pc_telefone'), 'wieder Tischtelefon');
    // Löschen mit Rückfrage am Knopf
    check(str_contains($b->get('/hilfe/arbeitsplatz?ansicht=bereiche')->body, 'data-loeschen="Bereich „Empfang“ löschen?"'), 'Löschen mit Rückfrage');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'bereich-loeschen', 'id' => $id]);
    check($be->alle() === [] && ($be->zuordnung()[$p['id']]['bereich'] ?? -1) === 0, 'gelöscht, PC ohne Bereich (Telefon bleibt)');
    $r = $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'bereich-speichern', 'id' => '0', 'name' => '', 'farbe' => '0']);
    check($r->status === 422, 'leerer Name abgelehnt: ' . $r->status);
}

test_liste();
test_uebernahme();
test_seite_und_kopf();
echo "bereiche.php: alles in Ordnung\n";
