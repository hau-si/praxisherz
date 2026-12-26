<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Kasse in Praxisherz: Adressen unter /kasse/, Rechte und CSRF-Marke von Praxisherz, Starter ohne Anmeldung (/api.php),
// Ablage über den Netzwerkspeicher der Basis, Einrichtungs-Überblick, Haken und virtueller Drucker. Nur Beispieldaten.
require __DIR__ . '/lib.php';
use PraxisherzKasse\{App, Config, Database, InvoiceExport, Module, Problem, Settings, Suite};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
/** Seite aufrufen; liefert [Code, Inhalt]. */
function page(string $root, array $server, string $body = '', array $cookies = [], array $get = []): array {
    $job = tempnam(sys_get_temp_dir(), 'ks-job-');
    file_put_contents($job, json_encode(['root' => $root, 'server' => $server, 'body' => $body, 'cookies' => $cookies, 'get' => $get]));
    $out = (string)shell_exec('php ' . escapeshellarg(__DIR__ . '/page.php') . ' ' . escapeshellarg($job) . ' 2>&1');
    unlink($job);
    if (!preg_match('/\nHTTP (\d+)\n$/', $out, $m)) throw new RuntimeException('Seite ohne Statuszeile: ' . substr($out, -300));
    return [(int)$m[1], substr($out, 0, -strlen($m[0]))];
}
$dirs = [];
try {
    $t2med = ['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => [], 'api_key' => 'k-beispiel', 'ca_pem' => '', 'pin' => ''],
        'letterxpress' => ['username' => 'praxis-test', 'api_key' => 'lxp-geheim', 'modus' => 'live'],
        'ablage' => ['ausgang' => '', 'ziele' => [['id' => 'steuerbuero', 'name' => 'Steuerbüro']]]];
    $dirs[] = $root = suite(admin_server(), $t2med, [['name' => 'vKasse', 'description' => 'Praxisherz', 'state' => 'bereit'], ['name' => 'Praxisdrucker', 'description' => '', 'state' => 'bereit']]);

    (new Database(Suite::$data))->migrate();   // wie der Haken install

    // Grundwerte: einmal erzeugt, 0600, und Basis-Konfiguration aus den Verbindungen von Praxisherz.
    $g = Suite::grundwerte();
    check(preg_match('/^[a-f0-9]{64}$/D', $g['encryption_key']) === 1 && !isset($g['launcher_key']) && (fileperms(Suite::$data . '/grundwerte.json') & 0777) === 0600, 'Grundwerte falsch angelegt');
    Suite::ensureGrundwerte();
    check(Suite::grundwerte() === $g, 'Grundwerte beim zweiten Mal ersetzt');
    // Ältere Grundwerte enthalten noch den früheren Starter-Schlüssel der Kasse: wird nicht mehr genutzt, darf aber nicht stören.
    $datei = Suite::$data . '/grundwerte.json';
    $alt = (string)file_get_contents($datei);
    file_put_contents($datei, json_encode($g + ['launcher_key' => str_repeat('f', 64)]));
    check(Suite::baseConfig()->get('app', 'launcher_key') === null, 'Alter Starter-Schlüssel der Kasse wird noch übernommen');
    file_put_contents($datei, $alt);
    $base = Suite::baseConfig();
    check($base->get('app', 'base_url') === 'https://kasse.example.org' && $base->get('app', 'state_dir') === Suite::$data, 'Adresse oder Datenordner falsch');
    check($base->get('fhir', 'launch_urls') === ['https://t2med.example.org/aps/fhir/api/r4'] && $base->get('invoice_export', 'ziel') === 'steuerbuero', 'Verbindungen nicht übernommen');
    check($base->get('letterxpress', 'username') === 'praxis-test' && $base->get('letterxpress', 'api_key') === 'lxp-geheim' && $base->get('letterxpress', 'mode') === 'live', 'Letterxpress nicht aus der Verbindung übernommen');
    check($base->get('printing', 'transport') === 'cups', 'Bondrucker nicht über Praxisherz');
    $_SERVER['HTTP_HOST'] = 'evil"name'; check(Suite::host() === 'localhost', 'Unsicherer Servername übernommen'); $_SERVER['HTTP_HOST'] = 'kasse.example.org';

    // Ablage: Auftrag an den Netzwerkspeicher der Basis, ohne Zugangsdaten, ohne Patientendaten im Namen.
    $v = $base->values; $v['invoice_export'] = ['enabled' => true, 'ziel' => 'steuerbuero', 'directory' => 'Rechnungen/{jahr}/{monat}', 'when' => 'paid'];
    $v['invoice_inbox']['enabled'] = true;
    $path = (new InvoiceExport(new Config($v)))->export(['invoice_number' => 'RE2026-0042', 'invoice_date' => '2026-03-15', 'amount_cents' => 4250], "%PDF-1.4\n%Beispiel\n", true);
    check($path === 'Rechnungen/2026/03/TEST_2026-03-15_RE2026-0042_42,50EUR_Karte.pdf', 'Ablagepfad falsch: ' . $path);
    $jobs = glob("$root/ausgang/*.json");
    check(count($jobs) === 1, 'Kein Ablage-Auftrag');
    $meta = json_decode((string)file_get_contents($jobs[0]), true);
    check($meta['ziel'] === 'steuerbuero' && $meta['ordner'] === 'Rechnungen/2026/03' && $meta['name'] === 'TEST_2026-03-15_RE2026-0042_42,50EUR_Karte.pdf', 'Ablage-Auftrag falsch');
    check(str_starts_with((string)file_get_contents(substr($jobs[0], 0, -5) . '.daten'), '%PDF-'), 'PDF nicht übergeben');
    $v['invoice_export']['ziel'] = 'gibtsnicht';
    try { (new InvoiceExport(new Config($v)))->check(); throw new RuntimeException('Unbekanntes Ziel geprüft'); } catch (Problem $e) { check($e->http === 409, 'Falscher Fehler bei unbekanntem Ziel'); }

    // Einrichtungs-Überblick: Format von Praxisherz (state done/open/error, Links unter /kasse).
    $items = Module::overview(Settings::effective($base));
    check($items !== [] && count($items) <= 30, 'Überblick leer');
    foreach ($items as $i) check(in_array($i['state'], ['done', 'open', 'error'], true) && str_starts_with($i['link'], '/kasse/') && mb_strlen($i['title']) <= 120, 'Überblick-Punkt ungültig: ' . json_encode($i));
    $konto = array_values(array_filter($items, fn($i) => $i['title'] === 'Kontodaten für Überweisungen'))[0] ?? [];
    check(($konto['optional'] ?? false) && str_contains($konto['hint'] ?? '', 'Einrichtung → Praxisdaten → Konto') && str_ends_with($konto['link'], '#s-bank'), 'Überblick nennt fehlende Kontodaten nicht');
    check(in_array('T2med-Verbindung von Praxisherz vorhanden', array_column($items, 'title'), true), 'T2med-Verbindung nicht erkannt');

    // Seiten: Kasse nur mit Recht „kassieren“, Einstellungen nur mit Rechten, unbekannte Adressen 404, Dateien aus assets.
    [$code, $html] = page($root, admin_server(['REQUEST_URI' => '/kasse/']));
    check(preg_match('~</header>\s*<div class="pk-platz" id="pk-platz"><div id="patient-karte".*id="pk-wahl"[^>]*></div></div>\s*<div class="start-grid">\s*<aside~s', $html) === 1, 'Patientenkopf steht nicht über Liste und Kassenansicht');
    check($code === 200 && str_contains($html, '/kasse/assets/start.js') && str_contains($html, 'id="inv-search"') && str_contains($html, 'id="work"') && str_contains($html, 'name="praxisherz-csrf" content="' . TEST_CSRF . '"'), 'Startseite der Kasse fehlt');
    check(preg_match('/ data-rueck="\d+"/', $html) === 1, '„Rückgängig“: Sekunden fehlen an der Startseite');
    // Klingel des Rechnungseingangs: nur ein Wert, nur mit Recht „kassieren“, nur GET
    [$code, $klingel] = page($root, admin_server(['REQUEST_URI' => '/kasse/eingang-stand']));
    check($code === 200 && preg_match('/^\{"stand":"[^"]*"\}$/', trim($klingel)) === 1, 'Klingel des Eingangs: ' . $klingel);
    [$code] = page($root, staff_server(['paid']) + ['REQUEST_URI' => '/kasse/eingang-stand']);
    check($code === 403, 'Klingel ohne Recht kassieren');
    $server = admin_server(['REQUEST_URI' => '/kasse/kassieren']);
    [$code, $html] = page($root, $server);
    check($code === 200 && str_contains($html, 'data-base="/kasse/"') && str_contains($html, 'name="praxisherz-csrf" content="' . TEST_CSRF . '"') && str_contains($html, '/kasse/assets/app.js'), 'Kasse nicht unter /kasse/');
    check(str_contains($html, 'Testpatient öffnen') && !preg_match('/id="demo"[^>]*hidden/', $html), 'Testpatient im Testmodus nicht angeboten');
    check(str_contains($html, 'class="seitenkopf"') && str_contains($html, 'data-signatur=') && !str_contains($html, 'class="top"'), 'Kassenansicht (Aufruf aus T2med) nicht im Rahmen von Praxisherz');
    [$code, $emb] = page($root, admin_server(['REQUEST_URI' => '/kasse/kassieren?neu=1']), '', [], ['neu' => '1']);
    [$code, $emb2] = page($root, admin_server(['REQUEST_URI' => '/kasse/kassieren?eingebettet=1']), '', [], ['eingebettet' => '1']);
    check($code === 200 && str_contains($emb2, 'class="embed"') && !str_contains($emb2, 'class="seitenkopf"'), 'Aufruf aus T2med: Kassenansicht eingebettet in der Startseite');
    check(preg_match('/ data-rueck="\d+"/', $emb2) === 1 && str_contains($emb2, 'rueckfrage.js'), '„Rückgängig“: Sekunden fehlen an der Kassenansicht');
    $sj = (string)file_get_contents(dirname(__DIR__) . '/public/assets/start.js');
    check(str_contains($sj, 'kassieren?eingebettet=1') && !str_contains($sj, "location.replace(BASE + 'kassieren'"), 'start.js: Aufruf aus T2med bleibt in der Startseite');
    check($code === 200 && str_contains($emb, 'class="top"') && !str_contains($emb, 'class="seitenkopf"'), 'Eingebettete Ansicht bleibt schlank');
    [$code] = page($root, staff_server(['paid']) + ['REQUEST_URI' => '/kasse/kassieren']);
    check($code === 403, 'Kasse ohne Recht „kassieren“');
    // Eingebettet läuft kein core.js: app.js holt beide Verlinker („Einstellungen → …“, „Einrichtung → …“) aus der Startseite.
    $app = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
    check(str_contains($app, "bauteil(document.body, {ziel: '_top'})") && str_contains($app, 'verlinken(document.body)'), 'Menüwege in der Kassenansicht nicht verlinkt');
    $js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/settings.js');
    check(!str_contains($js, 'renderClients') && !str_contains($js, 'CLIENT_STEPS'), 'settings.js: altes Starter-Paket der Kasse ist entfernt');
    [$code, $html] = page($root, staff_server(['inbox']) + ['REQUEST_URI' => '/kasse/settings.php']);
    check($code === 200 && str_contains($html, 'settings.js') && !str_contains($html, 'id="letter-printer-help"'), 'Einstellungen für Mitarbeiter mit Recht nicht erreichbar');
    [, $html] = page($root, ['REQUEST_URI' => '/kasse/settings.php'] + $server);
    check(str_contains($html, 'id="letter-printer-help"') && str_contains($html, 'id="s-vorlagen"') && !str_contains($html, 'id="tabs"'), 'Karten der Einstellungen fehlen');
    $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/settings.js');
    check(str_contains($js, "'s-letterxpress', 'letter-printer-help'"), 'vBriefversand nicht beim Versand eingeordnet');
    // Acht Themen; jede Karte steht in genau einem Thema, keine fehlt.
    preg_match('/const GROUPS = \[(.*?)\n\];/s', $js, $g);
    preg_match_all("/\{id: '([a-z]+)', label: '([^']+)'/", $g[1] ?? '', $t);
    check($t[2] === ['Überblick', 'Bezahlen', 'Drucken', 'Rechnungen aus T2med', 'In die Akte', 'Eigene Rechnungen', 'Versand', 'Buchhaltung'], 'Themen der Einstellungen');
    preg_match_all("/'((?:s-|invoice-|letter-)[a-z0-9_-]+)'/", $g[1] ?? '', $k);
    preg_match_all('/<section class="card[^"]*" id="([a-z-]+)"/', $html, $fest);
    $soll = [...array_map(fn($s) => 's-' . $s, array_keys(PraxisherzKasse\Settings::SCHEMA)), 's-drucken', ...$fest[1]];
    sort($soll); $ist = $k[1]; sort($ist);
    check($ist === $soll, 'Karten ohne Thema oder doppelt: ' . implode(', ', [...array_diff($soll, $ist), ...array_diff($ist, $soll)]));
    [$code] = page($root, staff_server(['paid', 'export', 'periods']) + ['REQUEST_URI' => '/kasse/settings.php']);
    check($code === 403, 'Rechte der Vorgänge öffnen die Einstellungen');
    [$code] = page($root, staff_server([]) + ['REQUEST_URI' => '/kasse/settings.php']);
    check($code === 403, 'Einstellungen ohne Recht');
    [$code] = page($root, ['REQUEST_URI' => '/kasse/../etc/passwd'] + $server);
    check($code === 404, 'Unbekannte Adresse nicht abgewiesen');
    [$code, $css] = page($root, ['REQUEST_URI' => '/kasse/assets/style.css'] + $server);
    check($code === 200 && str_contains($css, '--teal'), 'Stylesheet nicht ausgeliefert');
    // Eingebettete Kassenansicht: Karte, Bar, Rechnung drucken und Verschicken liegen als eigene Knöpfe offen (keine Zahlungsart-Auswahl davor).
    $ajs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
    foreach (['invoice-pay', 'invoice-cash', 'invoice-later', 'invoice-print', 'invoice-send'] as $k) check(str_contains($ajs, $k), "Knopf $k fehlt an der Rechnung");
    check(!str_contains($ajs, 'name="pay-method"') && !str_contains($ajs, 'zahlartWaehlen'), 'Zahlungsart steht wieder als Auswahl vor den Knöpfen');
    [$code] = page($root, ['REQUEST_URI' => '/kasse/assets/..%2fsrc%2fSuite.php'] + $server);
    check($code === 404, 'Datei außerhalb von assets ausgeliefert');
    // Dateien über PraxisherzDatei der Basis (Seiten hängen ?v=<Version> an): dann ein Jahr gültig; ppd als Anhang.
    $ordner = dirname(__DIR__) . '/public/assets';
    $ver = Module::version();
    $arten = ['css', 'js', 'json', 'svg', 'png', 'ppd'];
    [$s, $k] = PraxisherzDatei::antwort($ordner, 'app.js', $arten, $ver, $ver, '', 'gzip');
    check($s === 200 && $k['Cache-Control'] === PraxisherzDatei::LANG && ($k['Content-Encoding'] ?? '') === 'gzip', 'app.js mit Version nicht lange gültig');
    check(PraxisherzDatei::antwort($ordner, 'vBriefversand-PDF.ppd', $arten)[1]['Content-Disposition'] === 'attachment; filename="vBriefversand-PDF.ppd"', 'ppd nicht als Anhang');
    $index = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
    check(strpos($index, 'PraxisherzDatei::senden') < strpos($index, 'Suite::syncBasis();'), 'Dateien erst nach dem Abgleich mit der Basis ausgeliefert');
    $sjs = (string)file_get_contents(dirname(__DIR__) . '/public/assets/start.js');
    check(str_contains($sjs, "Promise.all([api('open_inbox', {}, still), api('processed', {}, still)") && str_contains($sjs, 'listeNochmal = true')
        && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js'), 'if (EINGEBETTET && Z.geladen) parent.postMessage'), 'Startseite lädt die Listen nicht gleichzeitig');
    // Klingel: in der Startseite fragt nur die Startseite und gibt die Änderung an die eingebettete Kassenansicht weiter
    $ajs = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
    check(str_contains($sjs, "postMessage({typ: 'ks-klingel'}, location.origin)") && str_contains($ajs, "if (d.typ === 'ks-klingel')")
        && str_contains($ajs, 'if (EINGEBETTET) setInterval(async () => { if (Z.klingelOffen') && str_contains($ajs, "else setInterval(async () => {\n    if (document.hidden || !Z.stand?.patient) return;"), 'Klingel doppelt abgefragt');
    [$code, $help] = page($root, ['REQUEST_URI' => '/kasse/hilfe/t2med'] + $server);
    check($code === 200 && str_contains($help, '/kasse/hilfe/bilder/t2med-1-suche.png') && !str_contains($help, '<script'), 'Anleitung T2med fehlt');

    // Kasse-API: Recht und CSRF-Marke von Praxisherz.
    $post = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/kasse/api.php', 'CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'https://kasse.example.org', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
    [$code, $out] = page($root, $post + $server, json_encode(['action' => 'demo']));
    check($code === 403, 'Testpatient ohne CSRF-Marke von Praxisherz: ' . $out);
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $server, json_encode(['action' => 'demo']));
    $demo = json_decode($out, true);
    check($code === 200 && preg_match('~^https://kasse\.example\.org/kasse/#launch=[0-9a-f]{64}$~D', (string)($demo['url'] ?? '')) === 1, 'Testpatient: falscher Startlink ' . $out);
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + staff_server(['paid']), json_encode(['action' => 'demo']));
    check($code === 403, 'Kasse-API ohne Recht');
    [$code, $out] = page($root, ['HTTP_ORIGIN' => 'https://fremd.example.org', 'HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $post + $server, json_encode(['action' => 'demo']));
    check($code === 403, 'Fremder Ursprung akzeptiert');

    // Startseite: Zähler für offene Einrichtung nur für Admins; freie Eingabe und Tageswerte.
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $server, json_encode(['action' => 'setup_count']));
    $count = json_decode($out, true);
    check($code === 200 && isset($count['count'], $count['red']) && $count['count'] >= $count['red'], 'Einrichtungszähler fehlt: ' . $out);
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + staff_server(['kassieren', 'catalog', 'inbox']), json_encode(['action' => 'setup_count']));
    check($code === 200 && (json_decode($out, true)['count'] ?? -1) === 0, 'Zähler ohne Admin nicht 0: ' . $out);
    [$code, $out] = page($root, ['REQUEST_URI' => '/kasse/einstellungen'] + staff_server(['kassieren', 'inbox']));
    check($code === 200 && str_contains($out, 'id="s-inbox-list"') && !str_contains($out, 'id="s-checklist"') && !str_contains($out, 'id="s-clients"') && !str_contains($out, 'id="s-audit"'), 'Admin-Bereiche in den Einstellungen für Mitarbeiter');
    check(str_contains(page($root, ['REQUEST_URI' => '/kasse/einstellungen'] + $server)[1], 'id="s-audit"'), 'Protokoll fehlt dem Admin');
    // Vorgänge: Tag und Woche für jeden mit Kassenrecht, Monat und Jahr nur mit dem Recht „periods“, Excel nur mit „export“, Abhaken nur mit „paid“.
    $vg = fn(array $rights, array $in) => page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + staff_server($rights), json_encode($in));
    [$code, $out] = $vg(['kassieren'], ['action' => 'vorgaenge', 'art' => 'tag', 'date' => date('Y-m-d')]);
    check($code === 200 && (json_decode($out, true)['rights']['periods'] ?? null) === false, 'Tagesansicht ohne Zusatzrecht: ' . $out);
    check((json_decode($out, true)['rights']['storno'] ?? null) === false, 'Storno-Recht ohne Recht angezeigt: ' . $out);
    // Stornieren aus der Vorgänge-Liste: mit „storno“ (auch ohne „kassieren“, mit ungültiger Zahlung 422) oder „kassieren“ (dann nur offene Überweisungen), sonst 403.
    [$code, $out] = $vg(['storno'], ['action' => 'vorgaenge', 'art' => 'tag', 'date' => date('Y-m-d')]);
    check($code === 200 && (json_decode($out, true)['rights']['storno'] ?? null) === true, 'Vorgänge mit Recht „storno“: ' . $code);
    [$code] = $vg(['storno'], ['action' => 'storno', 'payment_id' => 'x', 'note' => '']);
    check($code === 422, 'Storno mit Recht „storno“ und ungültiger Zahlung: ' . $code);
    [$code] = $vg(['export'], ['action' => 'storno', 'payment_id' => str_repeat('a', 32), 'note' => '']);
    check($code === 403, 'Storno ohne Recht „storno“: ' . $code);
    // „Geld ist da“ an einer offenen Überweisung: Recht „kassieren“ (wie beim Bestätigen in der Kassenansicht) und Marke von Praxisherz.
    $geld = ['action' => 'geldeingang', 'payment_id' => str_repeat('0', 32), 'datum' => date('Y-m-d')];
    [$code, $out] = $vg(['export', 'paid', 'periods', 'storno'], $geld);
    check($code === 403, 'Geldeingang ohne Recht „kassieren“: ' . $code . ' ' . $out);
    [$code] = page($root, $post + staff_server(['kassieren']), json_encode($geld));
    check($code === 403, 'Geldeingang ohne CSRF-Marke: ' . $code);
    [$code, $out] = $vg(['kassieren'], $geld);
    check($code === 404, 'Geldeingang zu unbekannter Zahlung: ' . $code . ' ' . $out);
    // Briefe zur Bestätigung (Drucker „vBriefversand“): Seite, Verschicken und Verwerfen nur mit dem Recht „letter“ (auch ohne „kassieren“) und mit Marke.
    [$code, $out] = page($root, ['REQUEST_URI' => '/kasse/briefe'] + staff_server(['letter']));
    check($code === 200 && str_contains($out, 'Kein Brief wartet') && str_contains($out, 'assets/briefe.js'), 'Seite „Briefe“: ' . $code);
    check(page($root, ['REQUEST_URI' => '/kasse/briefe'] + staff_server(['kassieren', 'inbox', 'storno']))[0] === 403, 'Seite „Briefe“ ohne Recht „letter“');
    foreach (['brief_senden', 'brief_verwerfen'] as $a) {
        $in = ['action' => $a, 'invoice_id' => str_repeat('0', 32)];
        check($vg(['kassieren', 'inbox', 'storno'], $in)[0] === 403, $a . ' ohne Recht „letter“');
        check($vg(['letter'], $in)[0] === 409, $a . ' zu unbekanntem Brief: ' . $vg(['letter'], $in)[1]);
        check($vg(['letter'], ['invoice_id' => 'x'] + $in)[0] === 422, $a . ' mit ungültiger Kennung');
        check(page($root, $post + staff_server(['letter']), json_encode($in))[0] === 403, $a . ' ohne CSRF-Marke');
    }
    check(page($root, ['REQUEST_URI' => '/kasse/hinweise'] + staff_server(['letter']))[1] === '{"hinweise":[]}', 'Hinweise nur mit dem Recht „letter“');
    $appJs = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
    $indexPhp = (string)file_get_contents(dirname(__DIR__) . '/seiten/index.php');
    check(str_contains($appJs, '#uebergabe=') && str_contains($appJs, 'signaturSenden') && str_contains($indexPhp, 'id="sign-send"') && str_contains($indexPhp, "=== 'signatur'"), 'Knopf „Zur Unterschrift“ (Übergabe an Signatur) fehlt');
    check(str_contains($appJs, 's.signature') && str_contains($appJs, '!noetig'), 'Knopf „Zur Unterschrift“ nur bei Leistungen mit Unterschrift');
    $seiten = dirname(__DIR__) . '/seiten/';
    // Leistungen und Preise ändert auch über die Schnittstelle der Kassenansicht nur, wer das Recht „catalog“ hat.
    $api = (string)file_get_contents($seiten . 'api.php');
    $ab = strpos($api, 'if (isset($pflege[$aktion])) {');
    check($ab !== false && ($recht = strpos($api, "if (!Suite::can('catalog')) throw new Problem(", $ab)) !== false && $recht < strpos($api, '$app->{$methode}(', $ab), 'api.php: Katalogpflege ohne Prüfung des Rechts „catalog“');
    check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js'), "feld('manage-toggle').hidden = !st.katalog;"), 'app.js blendet „Leistungen verwalten“ ohne Recht nicht aus');
    check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/index.php'), "'/igel' => 'igel.php'") && str_contains((string)file_get_contents($seiten . 'igel.php'), 'id="s-catalog"') && !str_contains((string)file_get_contents($seiten . 'settings.php'), 'id="s-catalog"'), 'IGeL-Liste liegt nicht auf eigener Seite');
    foreach (['start', 'vorgaenge', 'settings', 'igel'] as $seite) check(str_contains((string)file_get_contents($seiten . $seite . '.php'), 'Kopf::knoepfe('), 'Seitenkopf mit Symbolen fehlt: ' . $seite);
    check(str_contains((string)file_get_contents($seiten . 'start.php'), 'id="inv-refresh"') && str_contains((string)file_get_contents($seiten . 'start.php'), 'id="free-entry" class="ib haupt"') && str_contains((string)file_get_contents($seiten . 'settings.php'), 'id="s-checklist" data-symbol="checkliste"'), 'Aktualisieren-Knopf oder Überblick der Einrichtung fehlt');
    $kopf = \PraxisherzKasse\Kopf::knoepfe('igel', '/kasse/', true, true);
    check(substr_count($kopf, '<svg') === 4 && str_contains($kopf, 'aria-current="page"') && !str_contains(\PraxisherzKasse\Kopf::knoepfe('start', '/kasse/', false, false), 'IGeL'), 'Kopfknöpfe falsch');
    $js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/vorgaenge.js');
    check(str_contains($js, 'sortieren(') && str_contains($js, "api('storno'") && str_contains((string)file_get_contents(dirname(__DIR__) . '/seiten/vorgaenge.php'), 'data-key="number"'), 'Sortierung und Storno in der Vorgänge-Liste');
    [$code] = $vg(['kassieren'], ['action' => 'vorgaenge', 'art' => 'woche', 'date' => date('Y-m-d')]);
    check($code === 200, 'Wochenansicht ohne Zusatzrecht');
    foreach (['monat', 'jahr'] as $art) { [$code] = $vg(['kassieren'], ['action' => 'vorgaenge', 'art' => $art, 'date' => date('Y-m-d')]); check($code === 403, $art . 'sansicht ohne Recht „periods“'); }
    [$code] = $vg(['periods'], ['action' => 'vorgaenge', 'art' => 'monat', 'date' => date('Y-m-d')]);
    check($code === 200, 'Monatsansicht mit Recht „periods“');
    [$code] = $vg(['kassieren'], ['action' => 'storno', 'payment_id' => str_repeat('0', 32)]);
    check($code === 409 || $code === 404, 'Storno ohne Recht „storno“: Den Zustand prüft App::storno (offene Überweisung ja, bezahlte Rechnung nein): ' . $code);
    [$code] = $vg(['kassieren', 'storno'], ['action' => 'storno', 'payment_id' => str_repeat('0', 32)]);
    check($code !== 403, 'Storno mit Recht „storno“ abgelehnt');
    [$code] = $vg(['kassieren'], ['action' => 'vorgaenge_post', 'invoice_id' => str_repeat('0', 32)]);
    check($code === 403, 'Postversand aus den Vorgängen ohne Recht „letter“');
    [$code] = $vg(['kassieren', 'letter'], ['action' => 'vorgaenge_post', 'invoice_id' => str_repeat('0', 32)]);
    check($code === 404 || $code === 409, 'Postversand unbekannter Rechnung abgelehnt: ' . $code);
    [$code] = $vg(['kassieren'], ['action' => 'vorgaenge_done', 'ids' => [], 'done' => true]);
    check($code === 403, 'Abhaken ohne Recht „paid“');
    [$code] = $vg(['paid'], ['action' => 'vorgaenge_done', 'ids' => [], 'done' => true]);
    check($code === 200, 'Abhaken mit Recht „paid“');
    [$code] = page($root, ['REQUEST_URI' => '/kasse/vorgaenge-export.php', 'REQUEST_METHOD' => 'GET'] + staff_server(['kassieren']), '', [], ['art' => 'tag', 'date' => date('Y-m-d')]);
    check($code === 403, 'Excel ohne Recht „export“');
    [$code] = page($root, ['REQUEST_URI' => '/kasse/vorgaenge-export.php', 'REQUEST_METHOD' => 'GET'] + staff_server(['export']), '', [], ['art' => 'monat', 'date' => date('Y-m-d')]);
    check($code === 403, 'Monats-Excel ohne Recht „periods“');
    [$code, $out] = page($root, ['REQUEST_URI' => '/kasse/vorgaenge-export.php', 'REQUEST_METHOD' => 'GET'] + staff_server(['export', 'periods']), '', [], ['art' => 'monat', 'date' => date('Y-m-d'), 'pay' => 'cash']);
    check($code === 200 && str_starts_with($out, 'PK'), 'Monats-Excel mit Rechten: ' . $code);
    // „Noch in T2med buchen“: nur mit dem Recht zum Abhaken, abschaltbar; ohne Recht erscheint die Ansicht nicht.
    [$code] = $vg(['kassieren', 'periods'], ['action' => 'vorgaenge_buchen']);
    check($code === 403, '„Noch in T2med buchen“ ohne Recht „paid“');
    [$code, $out] = $vg(['paid'], ['action' => 'vorgaenge_buchen']);
    check($code === 200 && str_contains($out, '"zahl":') && !str_contains($out, 'transfer_open'), '„Noch in T2med buchen“ mit Recht: ' . $out);
    $ansicht = fn(array $rechte) => page($root, ['REQUEST_URI' => '/kasse/vorgaenge?ansicht=buchen'] + staff_server($rechte), '', [], ['ansicht' => 'buchen'])[1];
    check(str_contains($ansicht(['paid']), 'data-ansicht="buchen"') && str_contains($ansicht(['paid']), 'id="vg-buchen-zahl"'), 'Reiter „Noch in T2med buchen“');
    check(str_contains($ansicht(['kassieren']), 'data-ansicht="alle"') && !str_contains($ansicht(['kassieren']), 'Noch in T2med buchen <'), 'Reiter ohne Recht');
    [$code] = page($root, ['REQUEST_URI' => '/kasse/vorgaenge'] + staff_server(['letter']), '', [], []);
    check($code === 403, 'Vorgänge-Seite ohne Kassenrecht erreichbar');
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $server, json_encode(['action' => 'day_stats']));
    check($code === 200 && ($out !== '') && isset(json_decode($out, true)['total_cents']), 'Tageswerte fehlen: ' . $out);

    // Starter (POST /starter/kasse ohne Anmeldung von Praxisherz): nur mit Prüfung durch die Basis, nur „launch“, Startlink auf „/“ mit Modulkennung.
    $starter = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/starter/kasse', 'CONTENT_TYPE' => 'application/json', 'PRAXISHERZ_OEFFENTLICH' => 'starter',
        'PRAXISHERZ_PFAD' => '/kasse', 'HTTP_HOST' => 'kasse.example.org'];
    $launch = json_encode(['action' => 'launch', 'context_id' => 'kontext-1', 'fhir_base_url' => '', 'oauth_token' => '']);
    [$code] = page($root, ['PRAXISHERZ_STARTER_GEPRUEFT' => '1', 'HTTP_SEC_FETCH_SITE' => 'cross-site'] + $starter, $launch);
    check($code === 403, 'Starter-Adresse aus dem Browser erreichbar');
    [$code, $out] = page($root, ['PRAXISHERZ_STARTER_GEPRUEFT' => '1'] + $starter, $launch);
    $r = json_decode($out, true);
    check($code === 200 && preg_match('~^https://kasse\.example\.org/kasse/#launch=[0-9a-f]{64}&m=kasse$~D', (string)($r['url'] ?? '')) === 1, 'Starter: Startlink mit Modulkennung: ' . $out);
    [$code] = page($root, ['PRAXISHERZ_STARTER_GEPRUEFT' => '0'] + $starter, $launch);
    check($code === 401, 'Starter ohne Prüfung durch die Basis');
    [$code] = page($root, $starter, $launch);
    check($code === 401, 'Starter ohne Merkmal der Basis');
    // Der Startcode gilt 5 Minuten und nur einmal; Austausch nur mit Anmeldung an Praxisherz.
    $ticket = substr(explode('&m=', (string)$r['url'])[0], -64);
    $db = new Database(Suite::$data);
    $left = (int)$db->one('SELECT expires_at FROM launch_tickets WHERE hash=?', [hash('sha256', $ticket)])['expires_at'] - time();
    check($left > 240 && $left <= 300, 'Startcode-Laufzeit falsch: ' . $left);
    [$code, $out] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $server, json_encode(['action' => 'exchange', 'ticket' => $ticket]));
    $ex = json_decode($out, true);
    check($code === 200 && preg_match('/^[0-9a-f]{32}$/', (string)($ex['visit_id'] ?? '')) === 1, 'Startcode nicht eingelöst: ' . $out);
    [$code] = page($root, $post + ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF] + $server, json_encode(['action' => 'exchange', 'ticket' => $ticket]));
    check($code === 401, 'Startcode zweimal eingelöst');

    // Virtueller Drucker „vKasse“: nur PDF/PostScript, Auftrag wird danach gelöscht, ausgeschaltet abgelehnt.
    $env = 'PRAXISHERZ_DATEN=' . escapeshellarg(Suite::$data) . ' PRAXISHERZ_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
    $job = Suite::$data . '/auftrag.bin'; file_put_contents($job, "kein PDF");
    exec($env . ' php ' . escapeshellarg(dirname(__DIR__) . '/printer/praxisherz-kasse-rechnung') . ' ' . escapeshellarg($job) . ' 2>&1', $o, $rc);
    check($rc === 1 && str_contains(implode("\n", $o), 'Unbekanntes Druckformat') && !is_file($job), 'Drucker nimmt Unbekanntes an oder lässt den Auftrag liegen');

    // Virtueller Drucker „vBriefversand“: gleiche Formatprüfung, Auftrag wird gelöscht; ohne eingeschaltetes Letterxpress kein Versand.
    $job = Suite::$data . '/auftrag2.bin'; file_put_contents($job, "kein PDF");
    $o = [];
    exec($env . ' php ' . escapeshellarg(dirname(__DIR__) . '/printer/praxisherz-letterxpress') . ' ' . escapeshellarg($job) . ' 2>&1', $o, $rc);
    check($rc === 1 && str_contains(implode("\n", $o), 'Unbekanntes Druckformat') && !is_file($job), 'Drucker vBriefversand nimmt Unbekanntes an oder lässt den Auftrag liegen');
    $toml = (string)file_get_contents(dirname(__DIR__) . '/module.toml');
    check(substr_count($toml, '[[printers]]') === 2 && str_contains($toml, 'command = "printer/praxisherz-letterxpress"') && is_executable(dirname(__DIR__) . '/printer/praxisherz-letterxpress')
        && is_file(dirname(__DIR__) . '/public/assets/vBriefversand-PDF.ppd'), 'Drucker vBriefversand nicht vollständig angelegt');

    // Haken: install legt Grundwerte und Datenbank an; busy meldet laufende Zahlungen (75); Überblick als JSON.
    $fresh = sys_get_temp_dir() . '/ks-haken-' . bin2hex(random_bytes(5)); mkdir($fresh, 0700); $dirs[] = $fresh;
    $env = 'PRAXISHERZ_DATEN=' . escapeshellarg($fresh) . ' PRAXISHERZ_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
    $hook = fn(string $h) => [exec($env . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/' . $h) . ' 2>&1', $out2, $code2), $code2, implode("\n", $out2)];
    [, $rc, $out] = $hook('install');
    check($rc === 0 && is_file("$fresh/grundwerte.json") && is_file("$fresh/payments.sqlite"), 'Haken install: ' . $out);
    check($hook('health')[1] === 0 && $hook('busy')[1] === 0, 'Haken health/busy');
    $pdo = new PDO('sqlite:' . $fresh . '/payments.sqlite'); $pdo->exec('PRAGMA foreign_keys=OFF');
    $pdo->exec("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at) VALUES('p1','v1','q1','h1','r1','rdr',100,'[]','pending'," . time() . ")");
    check($hook('busy')[1] === 75, 'Haken busy meldet laufende Zahlung nicht');
    $pdo->exec("UPDATE payments SET payment_status='successful'");
    check($hook('busy')[1] === 0, 'Haken busy nach Zahlung noch beschäftigt');
    [, $rc, $out] = $hook('setup-overview');
    $ov = json_decode(substr($out, (int)strpos($out, '{')), true);
    check($rc === 0 && is_array($ov['items'] ?? null) && $ov['items'] !== [], 'Haken setup-overview: ' . $out);
    // Zweite Kopie der Datenbank aus früheren Fassungen: beim Update weg, aber nie, wenn eine Zahlung nur dort steht
    mkdir("$fresh/sicherung", 0700);
    $pdo->exec("VACUUM INTO '$fresh/sicherung/payments.sqlite'");
    $alt = new PDO("sqlite:$fresh/sicherung/payments.sqlite");
    $alt->exec("UPDATE payments SET id='nur-hier'");
    check($hook('update')[1] === 0 && is_file("$fresh/sicherung/payments.sqlite"), 'Update löscht eine Kopie mit einer Zahlung, die sonst fehlt');
    $alt->exec("UPDATE payments SET id='p1'"); $alt = null;
    check($hook('update')[1] === 0 && !file_exists("$fresh/sicherung") && (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn() === 1, 'zweite Kopie der Datenbank nach dem Update noch da');
    mkdir("$fresh/sicherung"); file_put_contents("$fresh/sicherung/payments.sqlite", 'keine Datenbank');
    check($hook('update')[1] === 0 && is_file("$fresh/sicherung/payments.sqlite"), 'unlesbare Datei: Update scheitert oder löscht sie');
    echo "OK: Kasse in Praxisherz: Adressen, Rechte, CSRF, Starter, Ablage, Überblick, Drucker und Haken.\n";
} finally {
    foreach ($dirs as $dir) rmtree($dir);
}
