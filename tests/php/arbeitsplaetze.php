<?php
declare(strict_types=1);
// Praxisherz-Agent: Anmeldung der PCs, Abholen, Sollzustand, „Akte öffnen“ (GDT), Zuordnung Browser → PC, Seiten. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Modules, Request, Response, Starter, Web};

function st_env(): array {
    $env = new Env();
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id === 'kasse') $m['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
        $mods[] = $m;
    }
    $env->modules = Modules::fromArray($mods);
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0 && is_file($crt), 'Testzertifikat nicht erzeugt');
    copy($crt, $env->dir . '/ca.crt');   // Zertifizierungsstelle neben server.crt (im Test dasselbe selbstsignierte Zertifikat)
    return [$env, new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt)];
}

function st_web(Env $env, Starter $st, Browser $b): void {
    (new Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage; die Freigabe selbst prüft pc_freigabe.php
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
}

function ap_req(Browser $b, string $method, string $path, array $json = [], array $headers = [], string $ip = '192.0.2.50', array $cookies = []): Response {
    $h = ['host' => 'praxisherz.example.org', 'accept' => 'application/json'] + $headers;
    parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
    return ($b->web)()->handle(new Request($method, (string)parse_url($path, PHP_URL_PATH), $query, [], $cookies, $h, $ip, $json ? (string)json_encode($json) : ''));
}

function test_gdt(): void {
    $g = Arbeitsplaetze::gdt('12345');
    // Gleicher Aufbau wie kienzlefon-t2med (Satz 6301, Gesamtlänge 97 Byte bei fünfstelliger Nummer)
    check($g === "01380006301\r\n014810000097\r\n0178315T2MED_PX\r\n0158316AUFRUF\r\n01092062\r\n014921802.10\r\n014300012345\r\n" && strlen($g) === 97, 'GDT-Satz');
    foreach (['0', '0123', 'abc', '1234567890123', '12 3'] as $falsch) {
        try { Arbeitsplaetze::gdt($falsch); check(false, 'GDT ungültige Nummer angenommen: ' . $falsch); } catch (Praxisherz\Core\Problem) {}
    }
}

/** Frisch installiert, kein Modul mit Aufruf aus T2med: Der Knopf führt trotzdem zum Paket, und es lässt sich laden. */
function test_paket_ohne_modul(): void {
    foreach ([false, true] as $mitModul) {
        [$env, $st] = st_env();
        $env->modules = Modules::fromArray($mitModul ? [$env->modules->all()['beispiel']] : []);
        check($env->modules->starters() === [], 'Test ohne Aufrufe aus T2med');
        [$b] = admin_browser($env); st_web($env, $st, $b);
        Web::$clientDist = $env->dir . '/dist';
        mkdir(Web::$clientDist);
        file_put_contents(Web::$clientDist . '/praxisherz-starter-windows-amd64.exe', 'MZ-Testprogramm');
        $s = $b->get('/hilfe/arbeitsplatz?einrichten=1')->body;
        check(str_contains($s, '<details class="fold" id="paket" open>') && str_contains($s, '/verwaltung/arbeitsplaetze/' . Web::SETUP_DATEI) && !str_contains($s, 'Aufrufe aus T2med</h3>'), 'Paket ohne Modul angeboten');
        foreach ([Web::SETUP_DATEI, 'windows.zip', 'macos.zip', 'linux.zip'] as $datei) {
            $r = $b->get('/verwaltung/arbeitsplaetze/' . $datei);
            check($r->status === 200 && str_contains($r->body, 'client.json'), 'Laden ohne Modul: ' . $datei . ' ' . $r->status);
        }
    }
}

function test_agent(): void {
    [$env, $st] = st_env();
    [$b] = admin_browser($env); st_web($env, $st, $b);
    Web::$clientDist = $env->dir . '/dist';
    mkdir(Web::$clientDist);
    file_put_contents(Web::$clientDist . '/praxisherz-starter-windows-amd64.exe', 'MZ-Testprogramm');
    file_put_contents(Web::$clientDist . '/SHA256SUMS', hash('sha256', 'MZ-Testprogramm') . "  praxisherz-starter-windows-amd64.exe\n" . str_repeat('a', 64) . "  praxisherz-starter-gibtsnicht.exe\n");
    // Selbstentpackendes Setup: Programm + angehängtes Paket mit Einrichtungs- und Deinstallationsskript
    $setup = $b->get('/verwaltung/arbeitsplaetze/' . Web::SETUP_DATEI);
    check($setup->status === 200 && str_starts_with($setup->body, 'MZ-Testprogramm' . "PK\x03\x04") && str_contains($setup->body, 'install-windows.ps1')
        && str_contains($setup->body, 'deinstallieren.ps1') && str_contains($setup->body, 'client.json') && str_contains((string)$setup->header('Content-Disposition'), 'Praxisherz-Setup.exe'), 'Setup-Datei');
    $hilfe = $b->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($hilfe, '/verwaltung/arbeitsplaetze/Praxisherz-Setup.exe') && str_contains($hilfe, 'Deinstallieren'), 'Setup auf der Seite angeboten');
    // Entwurf B: Liste der Arbeitsplätze zuerst, Einrichtung eingeklappt, „PC einrichten“ oben rechts, die Leiste ist auf allen drei Ansichten gleich.
    check(str_contains($hilfe, 'id="plaetze"') && str_contains($hilfe, '<details class="fold" id="paket">') && str_contains($hilfe, 'href="/hilfe/arbeitsplatz?einrichten=1#paket"')
        && strpos($hilfe, 'id="plaetze"') < strpos($hilfe, 'id="paket"'), 'Arbeitsplätze: Liste zuerst, Paket eingeklappt');
    foreach (['', '?ansicht=bereiche', '?ansicht=notruf'] as $q) {
        preg_match('#<[a-z]+ class="start-tools"[^>]*>(.*?)</(?:nav|div)>#s', $b->get('/hilfe/arbeitsplatz' . $q)->body, $leiste);
        check(substr_count($leiste[1] ?? '', '<a ') === 5 && substr_count($leiste[1], 'button primary') === 1 && str_contains($leiste[1], 'Handy verbinden') && str_contains($leiste[1], 'PC einrichten'), 'Arbeitsplätze: Knopfleiste ' . $q);
    }
    check(str_contains($b->get('/hilfe/arbeitsplatz?einrichten=1')->body, '<details class="fold" id="paket" open>'), 'PC einrichten klappt das Paket auf');
    // Durchsicht vom 19.12.2026 (Punkte 2–4): nur ein grüner Hauptknopf, Erklärung hinter „?“, Schlüssel erneuern fragt nach
    $ein = $b->get('/hilfe/arbeitsplatz?einrichten=1')->body;
    check(str_contains($ein, '<a class="button secondary" href="/verwaltung/arbeitsplaetze/') && !str_contains($ein, '<a class="button" href="/verwaltung/arbeitsplaetze/')
        && str_contains($ein, '<p class="hilfe-zeile">Ein Paket pro Arbeitsplatz') && str_contains($ein, 'data-loeschen="Schlüssel erneuern?"'), 'Arbeitsplätze: ZIP-Knöpfe zweitrangig, Erklärung hinter „?“, Rückfrage beim Schlüssel');
    check((new Browser($env))->get('/verwaltung/arbeitsplaetze/' . Web::SETUP_DATEI)->status !== 200, 'Setup nur für Admins');
    $k = $st->key();
    check(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'EMPFANG-PC'], ['authorization' => 'Bearer falsch'])->status === 401, 'Anmelden mit falschem Schlüssel');
    $r = ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'EMPFANG-PC<script>', 'system' => 'windows'], ['authorization' => 'Bearer ' . $k]);
    $a = json_decode($r->body, true);
    check($r->status === 200 && preg_match('/^[0-9a-f]{16}$/D', $a['id']) && preg_match('/^[0-9a-f]{64}$/D', $a['token']) && $a['name'] === 'EMPFANG-PCscript', 'Agent angemeldet: ' . $r->body);
    check(!str_contains((string)json_encode($env->db->query('SELECT * FROM arbeitsplaetze')->fetchAll()), $a['token']), 'Zugang nur als Hash gespeichert');
    $auth = ['authorization' => 'Bearer ' . $a['token']];
    check(ap_req($b, 'POST', '/agent/abholen', [], ['authorization' => 'Bearer ' . str_repeat('0', 64)])->status === 401, 'unbekannter Agent');
    $r = json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true);
    check($r['auftraege'] === [] && $r['name'] === 'EMPFANG-PCscript' && $r['soll']['aktionen'] === ['kasse' => '/starter/kasse'] && !isset($r['soll']['kontexte']), 'erste Abfrage mit Sollzustand: ' . json_encode($r['soll']['aktionen'] ?? null));
    check($r['soll']['programme'] === ['praxisherz-starter-windows-amd64.exe' => hash('sha256', 'MZ-Testprogramm')] && $r['soll']['gdt']['ordner'] === 'C:\\Praxisherz\\GDT', 'Programme nur mit Datei, GDT-Ordner fest');
    check(($r['soll']['server_ips'] ?? null) === ['192.0.2.5'], 'Sollzustand nennt die IP-Adresse des Servers');
    $r2 = json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0', 'stand' => $r['stand']], $auth)->body, true);
    check(!isset($r2['soll']) && $r2['stand'] === $r['stand'], 'Sollzustand nur bei Änderung');
    $prog = ap_req($b, 'GET', '/agent/programm/praxisherz-starter-windows-amd64.exe', [], $auth);
    check($prog->status === 200 && $prog->body === 'MZ-Testprogramm' && $prog->header('X-Praxisherz-Groesse') === '15', 'Programm laden (mit Größe für die Prozentanzeige)');
    check(ap_req($b, 'GET', '/agent/programm/anderes-programm.exe', [], $auth)->status === 404, 'unbekanntes Programm wird abgelehnt');
    // Ohne gebaute Programme (Server per git aktualisiert): leere Zuordnung als Objekt, sonst lesen Agents bis 2.7.1 keinen Sollzustand
    $dist = Web::$clientDist;
    Web::$clientDist = $env->dir . '/leer';
    $roh = ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body;
    check(str_contains($roh, '"programme":{}') && !str_contains($roh, '"programme":[]'), 'leere Programme als {}: ' . substr($roh, 0, 300));
    Web::$clientDist = $dist;
    check(ap_req($b, 'GET', '/agent/programm/praxisherz-starter-gibtsnicht.exe', [], $auth)->status === 404 && ap_req($b, 'GET', '/agent/programm/praxisherz-starter-windows-amd64.exe')->status === 401, 'Programm nur vorhanden und mit Zugang');
    // Neuinstallation am selben PC: gleicher Eintrag, neuer Zugang
    $a2 = json_decode(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'EMPFANG-PC<script>'], ['authorization' => 'Bearer ' . $k])->body, true);
    check($a2['wartet'] === true && $a2['token'] !== $a['token'] && ap_req($b, 'POST', '/agent/abholen', [], $auth)->status === 200, 'Neuinstallation wartet auf Freigabe, der bisherige Zugang gilt weiter');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() - 60, $a['id']]);   // der alte Agent läuft nicht mehr
    (new Praxisherz\Core\Fluechtig($env->db->directory))->verwerfen('platz-');
    check((new Arbeitsplaetze($env->db))->freigeben($a2['id']) === $a['name'], 'freigegeben');
    check(ap_req($b, 'POST', '/agent/abholen', [], $auth)->status === 401, 'Neuinstallation ersetzt den Zugang');
    $auth = ['authorization' => 'Bearer ' . $a2['token']];
    check(json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['id'] === $a['id'], 'gleicher Eintrag, der Agent erfährt seine Kennung');
    ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth);

    // Anruf am Telefon dieses Arbeitsplatzes (Verbindung „arbeitsplatz“ des Moduls Telefon): „Akte öffnen“ mit bis zu drei Patienten
    $ordner = $env->dir . '/arbeitsplatz';
    Arbeitsplaetze::$anrufOrdner = $ordner;
    @mkdir($ordner . '/telefon', 0777, true);
    $jetzt = time();
    $anruf = ['format' => 1, 'art' => 'anruf', 'kennung' => 'a1b2c3d4e5f60718', 'zeit' => $jetzt, 'bis' => $jetzt + 900, 'nummer' => '+4930123456',
        'patienten' => [['nummer' => '4711', 'name' => 'Mustermann, Max', 'geburtsdatum' => '1960-02-01'], ['nummer' => '4712', 'name' => 'Mustermann, Erika', 'geburtsdatum' => '']]];
    file_put_contents($ordner . '/telefon/' . $a['id'] . '.json', json_encode($anruf));
    $r = json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true);
    check(($r['anruf']['kennung'] ?? '') === 'a1b2c3d4e5f60718' && $r['anruf']['titel'] === 'Anruf von +4930123456' && count($r['anruf']['patienten']) === 2
        && $r['anruf']['patienten'][0]['text'] === 'Mustermann, Max · geb. 01.02.1960' && $r['anruf']['patienten'][1]['text'] === 'Mustermann, Erika'
        && $r['anruf']['patienten'][0]['gdt'] === Arbeitsplaetze::gdt('4711'), 'Anruf mit Patienten an den Agent: ' . json_encode($r['anruf'] ?? null));
    check((new Arbeitsplaetze($env->db))->anruf('anderer-platz') === null, 'Anruf nur für den eigenen Arbeitsplatz');
    $falsch = static function (array $aenderung) use ($ordner, $a, $b, $auth, $anruf): bool {
        file_put_contents($ordner . '/telefon/' . $a['id'] . '.json', json_encode(array_replace($anruf, $aenderung)));
        return !isset(json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['anruf']);
    };
    $p4 = array_fill(0, 4, ['nummer' => '4711', 'name' => 'Muster, Max', 'geburtsdatum' => '']);
    check($falsch(['bis' => $jetzt - 1]) && $falsch(['patienten' => $p4]) && $falsch(['patienten' => []]) && $falsch(['kennung' => 'x'])
        && $falsch(['patienten' => [['nummer' => '0815', 'name' => 'A', 'geburtsdatum' => '']]]) && $falsch(['patienten' => [['nummer' => '1', 'name' => "A\nB", 'geburtsdatum' => '']]])
        && $falsch(['bis' => $jetzt + 7200]) && $falsch(['art' => 'anderes']), 'ungültige, abgelaufene oder zu viele Patienten: nichts anzeigen');
    // Auskunftsperson: Der Titel sagt, wer für wen anruft; Unbrauchbares im Feld gilt als nicht da
    $aus = static function (mixed $name, string $umfang = '') use ($falsch, $anruf, $ordner, $a, $b, $auth): array {
        $falsch(['auskunft' => $name, 'patienten' => [['umfang' => $umfang] + $anruf['patienten'][0]]]);
        return json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['anruf'];
    };
    $r1 = $aus('Anna Beispiel', 'termine');
    check($r1['titel'] === 'Anna Beispiel ruft an für' && $r1['patienten'][0]['text'] === 'Mustermann, Max · geb. 01.02.1960 · nur Termine und Rezepte', 'ruft an für: ' . json_encode($r1));
    check($aus('')['titel'] === '+4930123456 ruft an für' && $aus("A\nB")['titel'] === 'Anruf von +4930123456' && $aus(['x'])['titel'] === 'Anruf von +4930123456' && $aus(str_repeat('x', 61), 'termine')['patienten'][0]['text'] === 'Mustermann, Max · geb. 01.02.1960', 'mehrere Namen, Unbrauchbares');
    // „In Praxisherz öffnen“: nur wenn das Modul es kennt, dann auch ohne Patientennummer; der PC bekommt weder Patientennummer noch Verzeichnisnummer
    $ohneNr = [['rid' => 987654, 'nummer' => '4711', 'name' => 'Mustermann, Max', 'geburtsdatum' => ''], ['rid' => 987655, 'nummer' => '', 'name' => 'Neu, Nora', 'geburtsdatum' => '']];
    check($falsch(['patienten' => $ohneNr]) && !isset($r['anruf']['praxisherz']), 'ohne „oeffnen“ wie bisher');
    check(!$falsch(['patienten' => $ohneNr, 'oeffnen' => true]), 'mit „oeffnen“');
    $r = json_decode($roh = ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['anruf'];
    check($r['praxisherz'] === true && $r['patienten'][1] === ['text' => 'Neu, Nora', 'gdt' => ''] && $r['patienten'][0]['gdt'] === Arbeitsplaetze::gdt('4711') && !str_contains($roh, '98765'), 'Anruf mit „In Praxisherz öffnen“');
    // Mehr als drei Patienten und Knöpfe am Tischtelefon: erst ab Agent 2.22.0, ohne GDT-Sätze, der Klick geht über das Modul
    $neu = static function (array $aenderung, string $version = '2.22.0') use ($ordner, $a, $b, $auth, $anruf): ?array {
        file_put_contents($ordner . '/telefon/' . $a['id'] . '.json', json_encode(array_replace($anruf, $aenderung)));
        return json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => $version], $auth)->body, true)['anruf'] ?? null;
    };
    $viele = array_map(static fn(int $i): array => ['rid' => 900000 + $i, 'nummer' => $i % 2 ? (string)(4700 + $i) : '', 'name' => "Muster, Anna $i", 'geburtsdatum' => '1960-02-01'], range(1, 50));
    $r = $neu(['patienten' => $viele, 'oeffnen' => true]);
    check(count($r['patienten']) === 50 && $r['server'] === true && $r['patienten'][0] === ['text' => 'Muster, Anna 1 · geb. 01.02.1960', 'gdt' => '', 't2med' => true] && $r['patienten'][1]['t2med'] === false
        && !str_contains((string)json_encode($r), '4701') && !str_contains((string)json_encode($r), '90000'), 'Liste ohne Patientennummern');
    check($neu(['patienten' => $viele, 'oeffnen' => true], '2.20.9') === null && $neu(['patienten' => [...$viele, $viele[0]], 'oeffnen' => true]) === null, 'älterer Agent und mehr als 50: nichts');
    check(!isset($neu([])['server']) && $neu([])['patienten'][0]['gdt'] !== '', 'bis drei wie bisher');
    $tel = ['lage' => 'klingelt', 'annehmen' => true, 'kanal' => 'PJSIP/201-1'];
    check($neu(['telefon' => $tel])['telefon'] === ['lage' => 'klingelt', 'annehmen' => true] && !isset($neu(['telefon' => $tel], '2.20.0')['telefon']) && !isset($neu(['telefon' => ['lage' => 'x']])['telefon']), 'Knöpfe am Tischtelefon');
    check($neu(['patienten' => [], 'nummer' => '', 'zeile' => 'Wartet in der Warteschlange'])['zeile'] === 'Wartet in der Warteschlange' && !isset($neu(['zeile' => "a\nb"])['zeile'], $neu([])['zeile'])
        && $neu(['patienten' => [], 'zeile' => "a\nb"]) === null, 'wartet in der Warteschlange: auch ohne Telefon und ohne Treffer');
    check($neu(['patienten' => [], 'telefon' => $tel])['patienten'] === [] && $neu(['patienten' => [], 'nummer' => '', 'telefon' => $tel])['titel'] === 'Anruf – Nummer unterdrückt'
        && $neu(['patienten' => []]) === null && $neu(['nummer' => '', 'telefon' => $tel]) === null && $neu(['patienten' => [], 'telefon' => $tel], '2.20.0') === null, 'unbekannte Nummer nur mit Knöpfen');
    unlink($ordner . '/telefon/' . $a['id'] . '.json');
    check(!isset(json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['anruf']), 'ohne Datei kein Anruf');
    // „Akte öffnen“ aus dem Fenster des Agenten: einmal, nur an diesem PC, nur frisch und nur vom Modul Telefon
    if (!is_dir("$ordner/telefon")) mkdir("$ordner/telefon", 0700, true);
    if (!is_dir("$ordner/kasse")) mkdir("$ordner/kasse", 0700, true);
    $akte = function (array $d, string $modul = 'telefon') use ($ordner): string {
        file_put_contents($f = "$ordner/$modul/akte-" . bin2hex(random_bytes(8)) . '.json', json_encode($d + ['format' => 1, 'art' => 'akte', 'nummer' => '4711', 'zeit' => time()]));
        return $f;
    };
    $holen = fn(): array => json_decode(ap_req($b, 'POST', '/agent/abholen', ['version' => '1.0.0'], $auth)->body, true)['auftraege'];
    $f = $akte(['platz' => $a['id']]);
    $l = $holen();
    check(count($l) === 1 && $l[0]['typ'] === 'gdt' && $l[0]['daten'] === ['datei' => 'AUFRUFi.gdt', 'inhalt' => Arbeitsplaetze::gdt('4711')] && !is_file($f), 'Akte öffnen: GDT-Aufruf');
    check($holen() === [], 'nur einmal');
    $f1 = $akte(['platz' => 'fremd']); $f2 = $akte(['platz' => $a['id'], 'zeit' => time() - 61]); $f3 = $akte(['platz' => $a['id'], 'nummer' => '47x']); $f4 = $akte(['platz' => $a['id']], 'kasse');
    check($holen() === [] && is_file($f1) && !is_file($f2) && !is_file($f3) && is_file($f4), 'fremder PC, veraltet, unzulässig, anderes Modul');
    unlink($f1); unlink($f4);
    check(!str_contains((string)file_get_contents($env->dir . '/audit.log'), '4711'), 'Patientennummer nie im Protokoll');

    // „Akte öffnen“ aus einer Modulseite: Browser mit derselben Adresse wie der Agent
    $csrfModul = Web::moduleCsrf($b->csrf, 'kasse');
    $sitzung = [Auth::COOKIE => $b->cookie];
    $o = ['origin' => 'https://praxisherz.example.org'];
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => 'falsch', 'patientennummer' => '4711'], $o, '192.0.2.50', $sitzung);
    check($r->status === 403, 'Akte: falsche CSRF-Marke');
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => $csrfModul, 'patientennummer' => '4711'], $o, '192.0.2.99', $sitzung);
    check($r->status === 409 && str_contains($r->body, 'Mein Arbeitsplatz'), 'Akte: anderer PC ohne Agent wird nicht erkannt');
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => $csrfModul, 'patientennummer' => '4711'], [], '192.0.2.50', $sitzung);
    check($r->status === 403, 'Akte: ohne Origin abgelehnt');
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => $csrfModul, 'patientennummer' => '4711'], $o, '192.0.2.50', $sitzung);
    $j = json_decode($r->body, true);
    check($r->status === 200 && $j['ok'] && $j['platz'] === 'EMPFANG-PCscript', 'Akte: Auftrag an den PC: ' . $r->body);
    check(!str_contains((string)file_get_contents($env->dir . '/audit.log'), '4711'), 'Patientennummer nicht im Protokoll');
    $r = json_decode(ap_req($b, 'POST', '/agent/abholen', ['stand' => 'x'], $auth)->body, true);
    check(count($r['auftraege']) === 1 && $r['auftraege'][0]['typ'] === 'gdt' && $r['auftraege'][0]['daten']['datei'] === 'AUFRUFi.gdt'
        && str_contains($r['auftraege'][0]['daten']['inhalt'], "30004711\r\n"), 'Agent holt den GDT-Auftrag');
    check(json_decode(ap_req($b, 'POST', '/agent/abholen', [], $auth)->body, true)['auftraege'] === [], 'Auftrag nur einmal');
    $daten = fn(): string => (string)$env->db->one('SELECT daten FROM arbeitsplatz_auftraege WHERE id=?', [$j['auftrag']])['daten'];
    check(str_contains($daten(), '4711'), 'ohne Rückmeldung bleibt der Inhalt');
    ap_req($b, 'POST', '/agent/ergebnis', ['auftrag' => $j['auftrag'], 'ok' => true, 'text' => 'geschrieben'], $auth);
    check($daten() === '', 'nach „ok“ ist der Inhalt weg, die Zeile bleibt');
    check(!str_contains((string)file_get_contents($env->dir . '/audit.log'), 'akte-oeffnen') && str_contains((string)file_get_contents($env->dir . '/audit.log'), 'arbeitsplatz-angemeldet'), '„Akte öffnen“ steht nicht im Protokoll');
    check(json_decode(ap_req($b, 'GET', '/arbeitsplatz/stand?id=' . $j['auftrag'], [], [], '192.0.2.50', $sitzung)->body, true)['stand'] === 'ok: geschrieben', 'Stand abfragbar');
    // Verfallene Aufrufe werden nicht mehr ausgeliefert
    $env->db->query('INSERT INTO arbeitsplatz_auftraege(id,platz,typ,daten,erstellt) VALUES(?,?,?,?,?)', ['alt0000000000000', $a['id'], 'gdt', '{}', time() - 300]);
    check(json_decode(ap_req($b, 'POST', '/agent/abholen', [], $auth)->body, true)['auftraege'] === [], 'alter Aufruf verfällt');

    // Zweiter Agent mit derselben Adresse (Terminalserver): nicht eindeutig → Wahl
    $a3 = json_decode(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'TS-2'], ['authorization' => 'Bearer ' . $k])->body, true);
    ap_req($b, 'POST', '/agent/abholen', [], ['authorization' => 'Bearer ' . $a3['token']]);
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => $csrfModul, 'patientennummer' => '4711'], $o, '192.0.2.50', $sitzung);
    check($r->status === 409, 'zwei Agents gleicher Adresse: nicht eindeutig');
    $r = ap_req($b, 'POST', '/arbeitsplatz/akte', ['modul' => 'kasse', 'csrf' => $csrfModul, 'patientennummer' => '4711'], $o, '192.0.2.50', $sitzung + [Arbeitsplaetze::COOKIE => $a3['id']]);
    check($r->status === 200 && json_decode($r->body, true)['platz'] === 'TS-2', 'gewählter Arbeitsplatz (Cookie) gilt');

    // Mein Konto: Auswahl und Cookie
    $konto = $b->get('/konto');
    check(str_contains($konto->body, 'Mein Arbeitsplatz') && str_contains($konto->body, 'value="' . $a3['id'] . '"'), 'Mein Konto zeigt die Arbeitsplätze');
    $r = $b->post('/konto/arbeitsplatz', ['platz' => $a3['id']]);
    check($r->status === 303 && str_contains((string)$r->header('Set-Cookie'), Arbeitsplaetze::COOKIE . '=' . $a3['id']) && str_contains((string)$r->header('Set-Cookie'), 'HttpOnly'), 'Wahl als Cookie');
    check($b->post('/konto/arbeitsplatz', ['platz' => 'ffffffffffffffff'])->status === 404, 'unbekannter Arbeitsplatz');

    // Seite Arbeitsplätze: Liste, Umbenennen, Entfernen
    $seite = $b->get('/hilfe/arbeitsplatz');
    check(str_contains($seite->body, 'id="plaetze"') && str_contains($seite->body, 'EMPFANG-PCscript') && str_contains($seite->body, 'verbunden'), 'Liste der Arbeitsplätze');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-umbenennen', 'id' => $a['id'], 'name' => 'Empfang']);
    check($b->last->status === 303 && (new Arbeitsplaetze($env->db))->holen($a['id'])['name'] === 'Empfang', 'umbenannt');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-umbenennen', 'id' => $a['id'], 'name' => '<b>']);
    check($b->last->status === 400, 'Name geprüft');
    $b->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-entfernen', 'id' => $a3['id']]);
    check(ap_req($b, 'POST', '/agent/abholen', [], ['authorization' => 'Bearer ' . $a3['token']])->status === 401, 'entfernter Agent hat keinen Zugang');
    // Bremse
    for ($i = 0; $i < 22; $i++) ap_req($b, 'POST', '/agent/abholen', [], ['authorization' => 'Bearer ' . str_repeat('1', 64)], '192.0.2.77');
    check(ap_req($b, 'POST', '/agent/abholen', [], $auth, '192.0.2.77')->status === 429, 'Bremse nach Fehlversuchen');
    Web::$clientDist = '';
}

/** Eigenes Zertifikat des Agents: am Zertifikats-Port eintragen, danach nur noch mit genau diesem Zertifikat (Basis beta.228). */
function test_agent_zertifikat(): void {
    [$env, $st] = st_env();
    [$b] = admin_browser($env); st_web($env, $st, $b);
    $zert = function (string $name) use ($env): string {
        exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg($env->dir . "/$name.key") . ' -out ' . escapeshellarg($env->dir . "/$name.crt")
            . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null', $o, $code);
        check($code === 0, 'Agent-Zertifikat nicht erzeugt');
        return rawurlencode((string)file_get_contents($env->dir . "/$name.crt"));   // so gibt nginx es weiter ($ssl_client_escaped_cert)
    };
    $eins = $zert('eins'); $zwei = $zert('zwei');
    $pem = (string)file_get_contents($env->dir . '/eins.crt');
    check(Arbeitsplaetze::zertAbdruck($eins) === openssl_x509_fingerprint($pem, 'sha256') && Arbeitsplaetze::zertAbdruck('') === '' && Arbeitsplaetze::zertAbdruck('kaputt') === '', 'Fingerabdruck wie OpenSSL');
    $port = function (string $method, string $path, array $h, ?string $z, array $json = []) use ($b): Response {
        return ($b->web)()->handle(new Request($method, $path, [], [], [], ['host' => 'praxisherz.example.org:8444'] + $h, '192.0.2.50', $json ? (string)json_encode($json) : '{}', $z));
    };
    $a = json_decode(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'LABOR-PC', 'system' => 'windows'], ['authorization' => 'Bearer ' . $st->key()])->body, true);
    $auth = ['authorization' => 'Bearer ' . $a['token']];
    check(ap_req($b, 'POST', '/agent/abholen', [], $auth)->status === 200, 'ohne eingetragenes Zertifikat wie bisher');
    check(ap_req($b, 'POST', '/agent/zertifikat', [], $auth)->status === 400, 'über Port 443 nicht eintragbar');
    check($port('POST', '/agent/zertifikat', $auth, '')->status === 400, 'ohne vorgelegtes Zertifikat nicht eintragbar');
    check($port('POST', '/agent/zertifikat', ['authorization' => 'Bearer ' . str_repeat('1', 64)], $eins)->status === 401, 'ohne gültigen Zugang nicht eintragbar');
    check($port('POST', '/agent/zertifikat', $auth, $eins)->status === 200 && $port('POST', '/agent/zertifikat', $auth, $eins)->status === 200, 'eintragen (zweimal gleich: ok)');
    check($port('POST', '/agent/zertifikat', $auth, $zwei)->status === 409, 'anderes Zertifikat ersetzt das eingetragene nicht');
    check(ap_req($b, 'POST', '/agent/abholen', [], $auth)->status === 401, 'danach über 443 abgelehnt');
    check($port('POST', '/agent/abholen', $auth, $zwei)->status === 401 && $port('POST', '/agent/abholen', $auth, '')->status === 401, 'fremdes oder fehlendes Zertifikat abgelehnt');
    check($port('POST', '/agent/abholen', $auth, $eins)->status === 200 && $port('POST', '/agent/karte', $auth, $eins, ['ereignis' => 'entfernt'])->status === 200, 'mit eigenem Zertifikat angenommen');
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, '>Zertifikat</span>'), 'Liste zeigt das Zertifikat');
    // Telefonieren im Agent (nginx fragt vor /agent/telefon und /agent/telefon/ws): nur mit eingetragenem Zertifikat; der Platz kommt allein aus dem Zugang
    Praxisherz\Core\Bereiche::$wurzel = $env->dir . '/ap';
    mkdir($env->dir . '/ap/telefon', 0777, true);
    $pruef = static fn(string $ziel, array $h, ?string $z, string $m = 'POST'): Response => $port($m, '/_agent-pruefen/' . $ziel, $h + ['cookie' => 'ph_platz=andere'], $z);
    $r = $pruef('kasse', $auth, $eins);
    if ($r->status === 204) {
        $p = json_decode(rawurldecode((string)$r->header('X-Praxisherz-Arbeitsplatz')), true);
        check($p['id'] === $a['id'] && $p['erkannt'] === true && $p['name'] === 'LABOR-PC', 'Prüfung nennt den Rechner: ' . json_encode($p));
    } else check(false, 'Prüfung mit eigenem Zertifikat: ' . $r->status);
    foreach ([[$auth, $zwei], [$auth, ''], [['authorization' => 'Bearer ' . str_repeat('1', 64)], $eins], [[], $eins]] as $i => [$h, $z]) check($pruef('kasse', $h, $z)->status === 403, "Prüfung lehnt ab: $i");
    check($pruef('gibtsnicht', $auth, $eins)->status === 403, 'fremdes Modul');
    check($pruef('kasse-ws', $auth, $eins, 'GET')->status === 403, 'WebSocket nur für Rechner mit eigener Nebenstelle');
    file_put_contents($env->dir . '/ap/telefon/telefone.json', json_encode(['format' => 1, 'telefone' => [['nummer' => '202', 'name' => 'Labor', 'pc' => $a['id']]]]));
    check($pruef('kasse-ws', $auth, $eins, 'GET')->status === 204, 'WebSocket mit Nebenstelle');
    // Ein Rechner mit laufendem Agent lässt sich mit dem Starter-Schlüssel nicht übernehmen
    check(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'LABOR-PC', 'system' => 'windows'], ['authorization' => 'Bearer ' . $st->key()])->status === 200
        && $port('POST', '/agent/abholen', $auth, $eins)->status === 200, 'laufender Agent bleibt angemeldet');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() - 60, $a['id']]);
    // Paket neu ausführen (Anmelden mit dem Starter-Schlüssel): Eintrag gelöscht, neues Zertifikat eintragbar.
    $a2 = json_decode(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'LABOR-PC', 'system' => 'windows'], ['authorization' => 'Bearer ' . $st->key()])->body, true);
    $auth2 = ['authorization' => 'Bearer ' . $a2['token']];
    check((new Arbeitsplaetze($env->db))->freigeben($a2['id']) === 'LABOR-PC', 'freigegeben');
    check($port('POST', '/agent/zertifikat', $auth2, $zwei)->status === 200 && $port('POST', '/agent/abholen', $auth2, $zwei)->status === 200, 'Neuanmeldung erlaubt neues Zertifikat');
}

/** Starterprogramm holt einen einmaligen Code, der Browser löst ihn ein und kennt danach seinen Arbeitsplatz. */
function test_koppeln(): void {
    [$env, $st] = st_env();
    [$b] = admin_browser($env); st_web($env, $st, $b);
    $k = $st->key();
    $a = json_decode(ap_req($b, 'POST', '/agent/anmelden', ['rechner' => 'EMPFANG-PC', 'system' => 'windows'], ['authorization' => 'Bearer ' . $k])->body, true);
    ap_req($b, 'POST', '/agent/abholen', ['version' => '2.10.3'], ['authorization' => 'Bearer ' . $a['token']]);
    $code = fn(string $ip = '192.0.2.50', string $schluessel = '') => ap_req($b, 'POST', '/starter-arbeitsplatz', ['arbeitsplatz' => $a['id']], ['authorization' => 'Bearer ' . ($schluessel ?: $k)], $ip);
    check($code('192.0.2.50', 'falsch')->status === 401, 'falscher Starter-Schlüssel');
    check($code('192.0.2.77')->status === 404, 'andere Adresse als der Agent: kein Code');
    check(ap_req($b, 'POST', '/starter-arbeitsplatz', ['arbeitsplatz' => '0123456789abcdef'], ['authorization' => 'Bearer ' . $k])->status === 404, 'unbekannter Arbeitsplatz');
    $r = $code();
    $c = (string)(json_decode($r->body, true)['code'] ?? '');
    check($r->status === 200 && preg_match('/^[0-9a-f]{32}$/D', $c) === 1, 'Code für den eigenen PC: ' . $r->body);
    $weiter = '/kasse/#launch=' . str_repeat('ab', 32) . '&m=kasse';
    $los = fn(string $code, string $weiter, string $ip = '192.0.2.50') => ap_req($b, 'GET', '/arbeitsplatz/koppeln?' . http_build_query(['code' => $code, 'weiter' => $weiter]), [], [], $ip);
    $x = $los($c, $weiter, '192.0.2.77');
    check($x->status === 303 && $x->header('Location') === $weiter && $x->header('Set-Cookie') === null, 'Browser an anderer Adresse: weiter ohne Arbeitsplatz');
    check($los($c, $weiter)->header('Set-Cookie') === null, 'Code gilt nur einmal (auch nach dem Fehlversuch)');
    $c = (string)json_decode($code()->body, true)['code'];
    $x = $los($c, $weiter);
    check($x->status === 303 && $x->header('Location') === $weiter && str_starts_with((string)$x->header('Set-Cookie'), Arbeitsplaetze::COOKIE . '=' . $a['id'] . ';'), 'Arbeitsplatz gemerkt, weiter zur Seite mit #launch');
    check($los($c, $weiter)->header('Set-Cookie') === null, 'zweites Einlösen wirkt nicht');
    foreach (['//example.org/x', 'https://example.org/', '/\\example.org', "/x\r\nX: y", ''] as $boese) check($los('0', $boese)->header('Location') === '/', 'fremdes Ziel abgelehnt: ' . json_encode($boese));
    $ap = new Arbeitsplaetze($env->db);
    $c = (string)$ap->koppelCode($a['id'], '192.0.2.50');
    check($ap->koppeln($c, '192.0.2.50', time() + Arbeitsplaetze::KOPPEL_FRIST + 5) === null, 'nach zwei Minuten abgelaufen');
    check(Arbeitsplaetze::gleicheAdresse('::ffff:192.0.2.50', '192.0.2.50') && Arbeitsplaetze::gleicheAdresse('2001:db8::1', '2001:0db8:0:0::1') && !Arbeitsplaetze::gleicheAdresse('', ''), 'Adressen vergleichen');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() - Arbeitsplaetze::ONLINE - 10, $a['id']]);
    check($code()->status === 404, 'Agent nicht verbunden: kein Code');
}

test_gdt();
test_paket_ohne_modul();
test_agent();
test_agent_zertifikat();
test_koppeln();
echo "arbeitsplaetze.php: alles in Ordnung\n";
