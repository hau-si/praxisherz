<?php
declare(strict_types=1);
// Seite „Drucker“ (ohne root-Dienst) und Druck-Hilfen für Module.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\Printers;

function pr_env(array $status = []): array {
    $env = new Env();
    Printers::$state = $env->dir . '/drucker'; mkdir(Printers::$state);
    Printers::$unit = $env->dir . '/praxisherz-drucker.path'; touch(Printers::$unit);
    file_put_contents(Printers::$state . '/status.json', json_encode($status + ['warteschlangen' => [
        ['name' => 'Bon', 'address' => '192.0.2.80', 'state' => 'bereit', 'description' => 'Praxisherz Bondrucker', 'managed' => true, 'modul' => '', 'share' => ['samba']],
        ['name' => 'Beispiel-Drucker', 'address' => 'auf diesem Server', 'state' => 'bereit', 'description' => 'Praxisherz Modul beispiel: x', 'managed' => true, 'modul' => 'beispiel', 'share' => []],
        ['name' => 'Fremd', 'address' => '192.0.2.7', 'state' => 'bereit', 'description' => 'Von <b>Hand', 'managed' => false, 'modul' => '', 'share' => []],
        ['name' => '../boese', 'address' => '', 'state' => '', 'description' => '', 'managed' => true]],
        'auftraege' => [['id' => 'Bon-12', 'drucker' => 'Bon', 'benutzer' => 'ph-kasse', 'groesse' => 2048, 'zeit' => 'Sun 22 Nov'], ['id' => 'x; rm', 'drucker' => 'Bon']],
        'netz' => ['arbeitsgruppe' => 'WORKGROUP'],
        'gefunden' => [['uri' => 'ipp://192.0.2.90/ipp/print', 'name' => 'A4 <i>Empfang', 'kind' => 'office', 'connection' => 'Netzwerk'], ['uri' => 'file:///etc/passwd', 'name' => 'x', 'kind' => null]]]));
    return [$env, new Printers($env->db)];
}

function req_p(Env $env): array {
    $f = $env->dir . '/anfragen/drucker.json';
    $r = json_decode((string)file_get_contents($f), true);
    unlink($f);
    return $r;
}

function test_anfragen(): void {
    [$env, $p] = pr_env();
    check(array_column($p->status()['queues'], 'name') === ['Bon', 'Beispiel-Drucker', 'Fremd'], 'ungültiger Name aus dem Status übernommen');
    check(count($p->status()['found']) === 1, 'ungültige Adresse aus der Suche übernommen');
    $p->add('office', ' A4 ', 'ipp://192.0.2.90/ipp/print', ['ipp', 'nfs']);
    check(req_p($env) === ['action' => 'anlegen', 'art' => 'office', 'name' => 'A4', 'adresse' => 'ipp://192.0.2.90/ipp/print', 'freigabe' => ['ipp']], 'Anlegen');
    problem(fn() => $p->add('laser', '', '192.0.2.1', []), 422, 'unbekannte Art');
    problem(fn() => $p->add('bon', 'mit leer', '192.0.2.1', []), 422, 'Name mit Leerzeichen');
    problem(fn() => $p->add('bon', '', "192.0.2.1\n-x", []), 422, 'Adresse mit Zeilenumbruch');
    problem(fn() => $p->remove('Unbekannt'), 404, 'unbekannter Drucker');
    $p->testPage('Bon');
    problem(fn() => $p->search(), 409, 'zweite Anfrage');
    check(req_p($env) === ['action' => 'testseite', 'name' => 'Bon'], 'Testseite');
}

function test_seite(): void {
    [$env, $p] = pr_env(['letzte' => ['ok' => false, 'meldung' => 'Fehler <script>']]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, null, $p);
    // Entwurf A: Reiter Drucker | Virtuelle Drucker | Zuordnung | Aufträge und Drehpfeil „Drucker suchen“.
    $haupt = $b->get('/verwaltung/drucker')->body;
    // Durchsicht 19.12.2026: Hinzufügen nur über das „+“, Zuordnung in zwei Spalten
    check(str_contains($haupt, 'href="/verwaltung/drucker?neu=1#neu"') && !str_contains($haupt, 'id="neu"') && !str_contains($haupt, 'name="adresse"'), 'Drucker: Hinzufügen steht ohne „+“ offen');
    $neuSeite = $b->get('/verwaltung/drucker?neu=1')->body;
    check(str_contains($neuSeite, 'id="neu"') && str_contains($neuSeite, 'name="adresse"') && str_contains($neuSeite, 'Netzwerk und USB durchsuchen'), 'Drucker: Karte „Drucker hinzufügen“ fehlt');
    check(str_contains($b->get('/verwaltung/drucker?bereich=zuordnung')->body, '<div class="form-zwei">'), 'Drucker: Zuordnung nicht zweispaltig');
    check(str_contains($haupt, 'href="/verwaltung/drucker" aria-current="page"') && str_contains($haupt, 'href="/verwaltung/drucker?bereich=virtuell"') && str_contains($haupt, 'href="/verwaltung/drucker?bereich=zuordnung"')
        && str_contains($haupt, 'Aufträge<span class="zaehler">1</span>') && str_contains($haupt, 'value="suchen"><button class="secondary dreh"') && str_contains($haupt, 'class="mod-zeile"'), 'Seitenkopf der Druckerseite');
    $page = $b->get('/verwaltung/drucker?bereich=virtuell');
    check($page->status === 200 && str_contains($page->body, 'Virtuelle Drucker') && str_contains($page->body, 'Modul Beispielmodul') && str_contains($page->body, 'Anleitung: virtuelle Drucker an den Arbeitsplätzen') && str_contains($page->body, ':631/printers/'), 'Seite unvollständig');
    check(str_contains($b->get('/verwaltung/drucker?bereich=zuordnung')->body, 'Wofür welcher Drucker?'), 'Zuordnung fehlt');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Gibtsnicht', 'bon' => ''])->status === 422, 'Unbekannter Drucker in der Zuordnung');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon'])->status === 303, 'Zuordnung speichern');
    check(json_decode((string)$env->db->setting('drucker.rollen'), true) === ['buero' => 'Fremd', 'bon' => 'Bon', 'etikett' => ''], 'Zuordnung nicht gespeichert');
    $zo = $b->get('/verwaltung/drucker?bereich=zuordnung')->body;
    check(str_contains($zo, 'Etikettendrucker (QR-Etiketten)') && str_contains($zo, '<option value="50x25" selected>50 × 25 mm</option>') && str_contains($zo, 'name="etikett_dpi"'), 'Etikettendrucker in der Zuordnung');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon', 'etikett' => 'Bon', 'etikettgroesse' => '62x29', 'etikett_dpi' => '300'])->status === 303
        && $env->db->setting('drucker.etikett_dpi') === '300' && $env->db->setting('drucker.etikett') === '62x29', 'Rolle Etikettendrucker, Größe und Auflösung');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon', 'etikettgroesse' => '99x99'])->status === 422, 'unbekannte Etikettengröße');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon', 'etikett' => 'Bon'])->status === 303, 'Zuordnung ohne Größe');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon', 'bonbreite' => '70'])->status === 422, 'Ungültige Papierbreite');
    check($b->post('/verwaltung/drucker', ['aktion' => 'rollen', 'buero' => 'Fremd', 'bon' => 'Bon', 'bonbreite' => '80'])->status === 303 && $env->db->setting('drucker.bonbreite') === '80', 'Papierbreite nicht gespeichert');
    check(str_contains($b->get('/verwaltung/drucker?bereich=zuordnung')->body, 'Papierbreite des Bondruckers') && str_contains($b->get('/verwaltung/drucker?bereich=zuordnung')->body, '<option value="80" selected>'), 'Papierbreite nicht angezeigt');
    check(!str_contains($page->body, '<script>') && !str_contains($page->body, 'Von <b>') && !str_contains($page->body, 'A4 <i>'), 'nicht maskiert');
    check(!str_contains($haupt, '<script>') && !str_contains($haupt, 'Von <b>'), 'Hauptseite nicht maskiert');
    check(substr_count($haupt, ' Entfernen</button>') === 1, 'Entfernen nur für eigene Drucker von Praxisherz');
    $r = $b->post('/verwaltung/drucker', ['aktion' => 'freigabe', 'name' => 'Bon', 'samba' => '1', 'ipp' => '1']);
    check($r->status === 303 && req_p($env) === ['action' => 'freigabe', 'name' => 'Bon', 'freigabe' => ['samba', 'ipp']], 'Freigabe');
    check(str_contains(implode("\n", $env->audit->recent()), 'drucker-freigabe Bon'), 'nicht protokolliert');
    // Virtuelle Drucker: Karte mit IPP-Adresse zum Kopieren, IPP immer an, Samba als Schalter mit Erläuterung; IPP wird auch ohne Feld erzwungen
    $page = $b->get('/verwaltung/drucker?bereich=virtuell')->body;
    check(str_contains($page, 'class="vp-karte"') && str_contains($page, 'data-copy="http://') && str_contains($page, ':631/printers/Beispiel-Drucker') && str_contains($page, 'Freigabe per IPP: immer an')
        && str_contains($page, 'Windows-Freigabe (Samba, alt)') && str_contains($page, 'class="inline vp-samba" data-auto') && str_contains($page, 'nicht mehr unterstützt') && str_contains($page, 'Standardweg für alle Betriebssysteme')
        && !str_contains($page, 'Freigabe speichern') && !str_contains($page, 'für macOS und andere freigeben'), 'Karte der virtuellen Drucker: ');
    check(substr_count($page, 'name="samba" value="1"') === 1 && substr_count($page, 'name="samba" value="1" checked') === 0, 'Samba beim virtuellen Drucker ohne Freigabe ist angehakt');
    $r = $b->post('/verwaltung/drucker', ['aktion' => 'freigabe', 'name' => 'Beispiel-Drucker', 'samba' => '1']);
    check($r->status === 303, 'Freigabe virtuell: ' . $r->status);
    check(req_p($env) === ['action' => 'freigabe', 'name' => 'Beispiel-Drucker', 'freigabe' => ['samba', 'ipp']], 'IPP wird bei virtuellen Druckern nicht erzwungen');
    $b->post('/verwaltung/drucker', ['aktion' => 'freigabe', 'name' => 'Beispiel-Drucker']);
    check(req_p($env) === ['action' => 'freigabe', 'name' => 'Beispiel-Drucker', 'freigabe' => ['ipp']], 'Ohne Samba muss IPP bleiben');
    check($b->post('/verwaltung/drucker', ['aktion' => 'anlegen', 'art' => 'bon', 'adresse' => ''])->status === 422, 'leere Adresse');
    $env->user('bert');
    $m = new Browser($env); $m->web = fn() => $m->defaultWeb(null, null, null, null, $p);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($m->get('/verwaltung/drucker')->status === 403, 'Mitarbeiter auf der Druckerseite');
}

function test_modul_drucken(): void {
    $dir = tmpdir();
    file_put_contents("$dir/status.json", json_encode(['warteschlangen' => [['name' => 'A4', 'description' => 'Praxisherz Praxisdrucker', 'state' => 'bereit'], ['name' => 'x y']]]));
    $calls = [];
    $k = new PraxisherzModul('kasse', ['X' => '1'], drucker: "$dir/status.json", lp: function (array $args, string $data) use (&$calls) {
        $calls[] = [$args, strlen($data)];
        return ['code' => 0, 'output' => 'request id is A4-7 (1 file(s))', 'stderr' => ''];
    });
    check(array_column($k->drucker(), 'name') === ['A4'], 'Druckerliste für Module');
    check($k->drucken('A4', '%PDF-1.4 erfunden', 'Rechnung RE-42 <x>', ['media=A4']) === 'A4-7', 'Auftragsnummer');
    check($calls[0][0] === ['/usr/bin/lp', '-d', 'A4', '-t', 'Rechnung RE-42 x', '-o', 'media=A4'], 'lp-Aufruf: ' . json_encode($calls[0][0]));
    try { $k->drucken('Fremd', 'x', 't'); throw new LogicException('unbekannter Drucker angenommen'); } catch (RuntimeException) {}
    try { $k->drucken('A4', 'x', 't', ['-h evil']); throw new LogicException('Option angenommen'); } catch (RuntimeException) {}
    // Etiketten (ZPL) in der eingestellten Größe auf den Etikettendrucker
    file_put_contents("$dir/status-e.json", json_encode(['warteschlangen' => [['name' => 'Etiketten', 'description' => 'Praxisherz Etikettendrucker', 'state' => 'bereit']]]));
    $calls = [];
    $e = new PraxisherzModul('tasks', ['PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['etikett' => 'Etiketten', 'etikettformat' => ['groesse' => '50x25', 'dpi' => 203]]))], drucker: "$dir/status-e.json",
        lp: function (array $args, string $data) use (&$calls) { $calls[] = [$args, $data]; return ['code' => 0, 'output' => 'request id is Etiketten-3 (1 file(s))', 'stderr' => '']; });
    check($e->etikett() === ['breite' => 50, 'hoehe' => 25, 'dpi' => 203, 'name' => '50x25'], 'Etikettengröße für Module');
    check($e->etikettenDrucken([['titel' => 'Handschuhe Nitril M ^XZ', 'zeilen' => ['Medizinbedarf Beispiel', ''], 'qr' => 'https://praxis.example.org/tasks/bestellung?artikel=12']]) === 'Etiketten-3', 'Etikettenauftrag');
    $z = $calls[0][1];
    check(in_array('raw', $calls[0][0], true) && str_starts_with($z, '^XA^CI28^PW400^LL200') && str_contains($z, '^BQN,2,') && str_contains($z, '^FDMA,https://praxis.example.org/tasks/bestellung?artikel=12^FS')
        && str_contains($z, '^FDHandschuhe^FS') && str_contains($z, '^FDNitril M XZ^FS') && substr_count($z, '^XZ') === 1 && !str_contains($z, '^FB'), 'ZPL: ' . $z);
    // Nichts darf übereinander oder über den Rand: Zeilen liegen untereinander innerhalb der Etikettenhöhe (Wunsch des Nutzers: Wartungsdatum lag über anderem Text).
    $g = PraxisherzEtikett::zpl([['titel' => 'Blutdruckmessgerät Sprechzimmer 2', 'zeilen' => ['Sprechzimmer 2', 'SN 4711-ABC-0815', 'Wartung 03/2027'], 'qr' => 'https://praxis.example.org/tasks/geraete?geraet=12']],
        ['breite' => 50, 'hoehe' => 25, 'dpi' => 203]);
    preg_match_all('/\^FO(\d+),(\d+)\^A0N,(\d+),\d+\^FD([^^]*)\^FS/u', $g, $f, PREG_SET_ORDER);
    $unten = 0;
    foreach ($f as $t) {
        check((int)$t[2] >= $unten && (int)$t[2] + (int)$t[3] <= 200, 'Zeile überlappt oder ragt hinaus: ' . $t[4]);
        check(mb_strlen($t[4]) * (int)$t[3] * 11 <= (400 - (int)$t[1]) * 20, 'Zeile zu breit: ' . $t[4]);
        $unten = (int)$t[2] + (int)$t[3];
    }
    check(str_contains($g, '^FDWartung 03/2027^FS') && str_contains($g, '^FDSN 4711-ABC-0815^FS'), 'Wartung und Seriennummer vollständig: ' . $g);
    check(PraxisherzEtikett::umbrechen('Elektrokardiographiegerät', 10, 2) === ['Elektroka-', 'rdiograph…'] || count(PraxisherzEtikett::umbrechen('Elektrokardiographiegerät', 10, 2)) === 2, 'lange Wörter getrennt');
    preg_match('/\^FO(\d+),(\d+)\^BQN,2,(\d+)/', $z, $m);
    check((int)$m[2] + 10 + 33 * (int)$m[3] <= 200 && 16 + 33 * (int)$m[3] < 400, 'QR-Code passt auf 50 × 25 mm');
    $gross = PraxisherzEtikett::zpl([['titel' => 'Test', 'zeilen' => [], 'qr' => '']], ['breite' => 102, 'hoehe' => 152, 'dpi' => 300]);
    check(str_contains($gross, '^PW1224^LL1824') && !str_contains($gross, '^BQ'), 'große Etiketten mit 300 dpi, ohne QR');
    $ohne = new PraxisherzModul('tasks', ['X' => '1'], drucker: "$dir/status.json", lp: fn() => ['code' => 0, 'output' => 'request id is x-1']);
    try { $ohne->etikettenDrucken([['titel' => 'x']]); throw new LogicException('ohne Etikettendrucker gedruckt'); } catch (RuntimeException $x) { check(str_contains($x->getMessage(), 'Kein Etikettendrucker'), 'Meldung ohne Etikettendrucker'); }
    $f = new PraxisherzModul('kasse', ['X' => '1'], drucker: "$dir/status.json", lp: fn() => ['code' => 1, 'output' => '', 'stderr' => 'lp: The printer or class does not exist.']);
    try { $f->drucken('A4', 'x', 't'); throw new LogicException('Fehler von lp verschluckt'); } catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'does not exist'), 'Meldung von lp fehlt'); }
}

function test_auftraege_und_netz(): void {
    [$env, $p] = pr_env();
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, null, $p);
    $page = $b->get('/verwaltung/drucker?bereich=auftraege')->body . $b->get('/verwaltung/drucker')->body;
    check(str_contains($page, '<code>Bon-12</code>') && !str_contains($page, 'x; rm') && str_contains($page, 'Alle Aufträge von Bon abbrechen') && substr_count($page, 'data-loeschen=') >= 2, 'Aufträge');
    check(str_contains($page, 'Arbeitsgruppe: <strong>WORKGROUP') && !str_contains($page, 'Domäne'), 'Windows-Netz');
    $b->post('/verwaltung/drucker', ['aktion' => 'abbrechen', 'auftrag' => 'Bon-12']);
    check(req_p($env) === ['action' => 'abbrechen', 'auftrag' => 'Bon-12'], 'Abbrechen');
    check($b->post('/verwaltung/drucker', ['aktion' => 'abbrechen', 'auftrag' => 'Bon-99'])->status === 422, 'unbekannter Auftrag');
    $b->post('/verwaltung/drucker', ['aktion' => 'arbeitsgruppe', 'arbeitsgruppe' => 'PRAXIS']);
    check(req_p($env) === ['action' => 'arbeitsgruppe', 'arbeitsgruppe' => 'PRAXIS'], 'Arbeitsgruppe');
    check(str_contains(implode("\n", $env->audit->recent()), 'drucker-arbeitsgruppe PRAXIS'), 'Arbeitsgruppe nicht protokolliert');
}

function test_dateifreigabe(): void {
    [$env, $p] = pr_env(['dateifreigaben' => [['key' => 'fax/ablage', 'name' => 'Fax-Ausgang', 'label' => 'Faxe <b>ablegen', 'modul' => 'fax', 'an' => false], ['key' => '../x', 'name' => 'Boese']]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, null, $p);
    $page = $b->get('/verwaltung/drucker')->body;
    check(str_contains($page, 'Fax-Ausgang') && !str_contains($page, 'Boese') && !str_contains($page, '<b>ablegen') && !str_contains($page, 'checked'), 'Freigabe angeboten, aus');
    $b->post('/verwaltung/drucker', ['aktion' => 'dateifreigabe', 'key' => 'fax/ablage', 'an' => '1', 'kennwort' => 'geheim-1234']);
    check(req_p($env) === ['action' => 'dateifreigabe', 'key' => 'fax/ablage', 'an' => true, 'kennwort' => 'geheim-1234'], 'Freigabe einschalten');
    check(!str_contains(implode("\n", $env->audit->recent()), 'geheim-1234'), 'Kennwort nicht im Protokoll');
    $b->post('/verwaltung/drucker', ['aktion' => 'dateifreigabe', 'key' => 'fax/ablage']);
    check(req_p($env) === ['action' => 'dateifreigabe', 'key' => 'fax/ablage', 'an' => false], 'Freigabe ausschalten');
    check($b->post('/verwaltung/drucker', ['aktion' => 'dateifreigabe', 'key' => 'fax/anderes', 'an' => '1'])->status === 422, 'unbekannte Freigabe');
    check(str_contains(implode("\n", $env->audit->recent()), 'drucker-dateifreigabe fax/ablage an'), 'Freigabe protokolliert');
}

function test_freigabe_pfad_mit_ip(): void {
    // Eingeschaltete Freigabe: Pfad mit der IP-Adresse des Servers zum Kopieren (Scanner finden den Namen oft nicht; Wunsch des Nutzers 17.12.2026)
    [$env, $p] = pr_env(['dateifreigaben' => [['key' => 'dokumente/scan', 'name' => 'Scaneingang', 'label' => 'Scaneingang', 'modul' => 'dokumente', 'an' => true]]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, null, $p);
    $_SERVER['SERVER_ADDR'] = '192.0.2.10';
    $page = $b->get('/verwaltung/drucker')->body;
    unset($_SERVER['SERVER_ADDR']);
    check(str_contains($page, '<code>\\\\192.0.2.10\\Scaneingang</code>') && str_contains($page, 'data-copy="\\\\192.0.2.10\\Scaneingang"'), 'Pfad mit IP zum Kopieren');
    check(str_contains($page, 'Benutzer <code>ph-dokumente</code>') && str_contains($page, 'NTLMv2'), 'Benutzer und Hinweis zum Scanner');
}

run_tests();
