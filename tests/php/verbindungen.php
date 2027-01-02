<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Verbindungen im Webinterface (ohne root-Dienst) und Hilfsdatei für Module (core/php/modul/Praxisherz.php).
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\Connections;

/** Seit Basis beta.61 zeigt /verwaltung/verbindungen Kacheln; jede Verbindung steht unter ?v=… . Für die Prüfungen alles zusammen. */
function verb_alle(Browser $b): string {
    $o = $b->get('/verwaltung/verbindungen')->body;
    foreach (['mail', 'kim', 'sms', 'letterxpress', 'uebersetzung', 'lokal', 'ki', 'ablage', 'google', 'nutzung'] as $v) $o .= $b->get('/verwaltung/verbindungen?v=' . $v)->body;
    return $o;
}

function test_anfragen(): void {
    [$env, $c] = con_env();
    $c->saveT2med(['base_url' => ' https://t2med.example.org:16567/fhir ', 'launch_urls' => "https://a.example.org/x\n\n", 'api_key' => '', 'pin' => false]);
    check(req_v($env) === ['action' => 't2med', 'daten' => ['base_url' => 'https://t2med.example.org:16567/fhir', 'launch_urls' => ['https://a.example.org/x'], 'api_key' => '', 'pin' => false]],
        'T2med-Anfrage falsch (ohne ca_pem = Zertifikat unverändert)');
    $c->saveT2med(['base_url' => 'https://t2med.example.org/fhir', 'ca_entfernen' => true]);
    check(array_key_exists('ca_pem', req_v($env)['daten']), 'Zertifikat entfernen nicht übermittelt');
    problem(fn() => $c->saveT2med(['base_url' => 'http://t2med.example.org']), 422, 'http angenommen');
    $c->fetchCertificate();
    check(req_v($env)['action'] === 'zertifikat-holen', 'Zertifikat abrufen nicht übermittelt');
    $c->acceptCertificate(str_repeat('ab', 32));
    check(req_v($env)['fingerprint'] === str_repeat('ab', 32), 'Fingerabdruck beim Übernehmen nicht übermittelt');
    $c->saveMailAdresse(['adresse' => 'p@example.org', 'senden' => true, 'host' => 'smtp.example.org', 'port' => '587', 'sicherheit' => 'starttls', 'passwort' => 'x']);
    check(req_v($env)['daten']['port'] === 587, 'Port nicht als Zahl');
    problem(fn() => $c->saveMailAdresse(['senden' => true, 'port' => '58a']), 422, 'Port ohne Zahl');
    problem(fn() => $c->saveMailAdresse(['empfangen' => true, 'e_port' => '']), 422, 'Port zum Empfangen fehlt');
    $c->saveTarget(['id' => 'sicherung', 'name' => 'NAS', 'art' => 'sftp', 'host' => 'nas.example.org', 'port' => '2222', 'ordner' => 'praxisherz', 'benutzer' => 'k']);
    $t = req_v($env)['daten'];
    check($t['port'] === 2222 && !isset($t['passwort']) && !isset($t['hostkey']), 'SFTP-Ziel: Passwort oder Serverschlüssel mitgeschickt');
    problem(fn() => $c->saveTarget(['art' => 'ftp']), 422, 'unbekannte Art');
    problem(fn() => $c->test('alles'), 422, 'unbekannte Prüfung');
    problem(fn() => $c->remove('ablage'), 422, 'unbekanntes Entfernen');
    $c->test('ziel', 'sicherung');
    // Je Auftrag eine eigene Datei: Ein zweiter Auftrag überschreibt den ersten nicht und scheitert nicht (früher 409).
    $c->test('t2med');
    $c->sendMail('max@example.org', 'Betreff', "Text\n");
    check(count(anfragen_v($env)) === 3 && $c->status()['pending'], 'wartende Aufträge nicht nebeneinander abgelegt');
    foreach (anfragen_v($env) as $f) {
        check(preg_match('#/verbindungen-\d{16}-[0-9a-f]{16}\.json$#D', $f) === 1, 'Dateiname eines Auftrags: ' . basename($f));
        check(substr(sprintf('%o', fileperms($f)), -3) === '600', 'Auftrag nicht 0600');
    }
    check(glob($env->dir . '/anfragen/.verbindungen.*') === [], 'halbe Datei blieb liegen');
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'ziel', 'id' => 'sicherung'] && req_v($env)['art'] === 't2med' && req_v($env)['action'] === 'mail-senden',
        'Aufträge nicht in der Reihenfolge des Eingangs');
    check(!$c->status()['pending'], 'ohne Auftrag wartet nichts');
    // Der Dienst löscht den Auftrag schon beim Start; solange er arbeitet (Marke „arbeitet.json“), gilt der Auftrag weiter als wartend.
    file_put_contents(Connections::$state . '/arbeitet.json', json_encode(['seit' => time()]));
    [$wb] = admin_browser($env);
    $wb->web = fn() => $wb->defaultWeb(null, null, $c);
    $p = $wb->get('/verwaltung/verbindungen?v=mail');
    check($c->status()['pending'] && str_contains($p->body, 'Wird übernommen') && in_array(['Refresh', '2'], $p->headers, true), 'Dienst arbeitet: Seite wartet weiter und lädt neu');
    file_put_contents(Connections::$state . '/arbeitet.json', json_encode(['seit' => time() - 600]));
    check(!$c->status()['pending'], 'liegengebliebene Marke zählt nicht');
    unlink(Connections::$state . '/arbeitet.json');
    // Läuft der Dienst nicht, sammelt sich nicht beliebig viel an.
    for ($i = 0; $i < Connections::MAX_WARTEND; $i++) $c->test('t2med');
    problem(fn() => $c->test('t2med'), 503, 'mehr Aufträge als erlaubt angenommen');
    anfragen_v_leeren($env);
}

function test_seite(): void {
    [$env, $c] = con_env();
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id === 'kasse') $m['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse'], ['aktion' => 'kasse-igel', 'label' => 'IGeL <b>']];
        $mods[] = $m;
    }
    $env->modules = Praxisherz\Core\Modules::fromArray($mods);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $p = $b->get('/verwaltung/verbindungen');
    check(str_contains($p->body, 'class="card verb-kachel" href="/verwaltung/verbindungen?v=mail"') && str_contains($p->body, 'href="/verwaltung/verbindungen?v=ablage"') && !str_contains($p->body, 'name="host"'), 'Verbindungen als Kacheln');
    check(str_contains($b->get('/verwaltung/verbindungen?v=mail')->body, 'name="host"') && str_contains($b->get('/verwaltung/verbindungen?v=mail')->body, 'Alle Verbindungen</a>'), 'Verbindung öffnet sich allein');
    // Fehler seit 23.11.2026: dem SMTP-Formular fehlte die öffnende Klammer – „Speichern“ hing an keinem Formular, ein Stück Code stand als Text auf der Seite.
    $m = $b->get('/verwaltung/verbindungen?v=mail')->body;
    check(preg_match('#<form method="post" action="/verwaltung/verbindungen" class="box wide mail-form">(?:(?!</form>).)*name="aktion" value="mail-adresse"(?:(?!</form>).)*name="adresse"(?:(?!</form>).)*name="senden"(?:(?!</form>).)*name="host"(?:(?!</form>).)*name="empfangen"(?:(?!</form>).)*name="e_host"(?:(?!</form>).)*<button>Speichern und prüfen</button></form>#s', $m) === 1
        && !str_contains($m, '>form method='), 'SMTP-Formular ist kein Formular');
    check(str_contains($m, '<div class="form-zwei">') && str_contains($p->body, 'class="muted hilfe-zeile verb-intro"') && !str_contains($m, 'verb-intro'), 'Verbindungen: zwei Spalten, Einleitung nur in der Übersicht');
    $ab = $b->get('/verwaltung/verbindungen?v=ablage')->body;
    check(preg_match('#<details class="fold" id="ziel-neu"( open)?>#', $ab) === 1 && str_contains($ab, 'id="ziel-form"'), 'Netzwerkspeicher: Formular nicht im Aufklappbereich');
    $p->body = verb_alle($b);
    check($p->status === 200 && !str_contains($p->body, 'name="base_url"') && str_contains($p->body, 'href="/verwaltung/t2med"'), 'Verbindungen: T2med steht jetzt unter Einrichtung → T2med');
    check(!str_contains($p->body, '<script>') && !str_contains($p->body, 'Steuer<b>') && str_contains($p->body, 'Steuer&lt;b&gt;büro'), 'Inhalte nicht maskiert');
    check(str_contains($p->body, 'Patient lesen') && str_contains($p->body, 'ssh-ed25519 AAAATEST'), 'Nutzung oder SFTP-Schlüssel fehlen');
    check(str_contains($p->body, '<section class="card"><h2><svg class="h-ico"'), 'Verbindungen: gewählte Verbindung ohne Karte oder Symbol');
    // Einrichtung → T2med: Reiter FHIR-Verbindung, GDT, Funktionsleiste
    $p = $b->get('/verwaltung/t2med');
    check($p->status === 200 && str_contains($p->body, '<nav class="start-tools" aria-label="T2med">') && preg_match('#<nav class="start-tools" aria-label="T2med">(.*?)</nav>#s', $p->body, $leiste) === 1 && substr_count($leiste[1], 'class="button ') === 6 && !str_contains($leiste[1], 'Drittanbieter-Anbindung') && strpos($leiste[1], 'Drittanbieter') < strpos($leiste[1], 'Funktionsleiste'), 'T2med: Reiterleiste fehlt');
    check(preg_match('#<a class="button primary mit-icon" href="/verwaltung/t2med" aria-current="page">#', $p->body) === 1, 'T2med: Reiter FHIR nicht gewählt');
    check(str_contains($p->body, 'value="https://t2med.example.org:16567/fhir"') && str_contains($p->body, 'gespeichert – leer lassen') && str_contains($p->body, 'name="zurueck" value="t2med"') && str_contains($p->body, '<div class="form-zwei">') && str_contains($p->body, 'data-hilfe="Schlüssel der FHIR-Schnittstelle'), 'T2med: Formular unvollständig');
    check(str_contains($p->body, 'FHIR-Server antwortet') && preg_match('#<h2><svg class="h-ico"[^>]*>.*?</svg>Verbindung zu T2med \(FHIR\) <span class="tag ok">✓ eingerichtet</span></h2>#s', $p->body) === 1, 'T2med: Prüfung oder Status fehlt');
    check(!str_contains($p->body, '<script>') && str_contains($p->body, 'data-menu="praxis"') && !str_contains($p->body, 'data-menu="einrichten"'), 'T2med: Seitenleiste ohne Gruppe Einrichten');
    $p = $b->get('/verwaltung/t2med?reiter=funktionsleiste');
    check(!str_contains($p->body, 'id="t2med"') && str_contains($p->body, 'Aktion hinzufügen') && str_contains($p->body, 'href="/verwaltung/t2med?reiter=drittanbieter"'), 'Funktionsleiste: nur Knopf, Verweis auf Drittanbieter-Anbindung');
    $p = $b->get('/verwaltung/t2med?reiter=drittanbieter');
    check(str_contains($p->body, 'id="t2med"') && str_contains($p->body, 'praxisherz://?kontextId=${kontextId}&amp;fhirBasisUrl=${fhirBasisUrl}&amp;oAuthToken=${oAuthToken}') && str_contains($p->body, 'praxisherz://?aktion=kasse-igel&amp;kontextId=') && str_contains($p->body, 'IGeL &lt;b&gt;') && !str_contains($p->body, 'praxisherz-kasse://'), 'Drittanbieter-Anbindung: alle Aufrufadressen');
    check(!str_contains($p->body, 'name="base_url"'), 'Drittanbieter-Anbindung: kein Formular');
    check(!str_contains($p->body, 'IGeL <b>') && str_contains($p->body, 'IGeL &lt;b&gt;'), 'Kontext nicht maskiert');
    $p = $b->get('/verwaltung/t2med?reiter=gdt');
    check(str_contains($p->body, 'C:\\Praxisherz\\GDT\\AUFRUFi.gdt') && str_contains($p->body, 'T2MED_PX') && str_contains($p->body, 'Noch kein Arbeitsplatz'), 'GDT: Anleitung fehlt');
    check(str_contains($p->body, 'id="gdt-dateien"') && !str_contains($p->body, 'Noch kein Modul nutzt GDT') && str_contains($p->body, 'gdt/alle.zip'), 'GDT ist ohne eigene Wahl an: Gerätedateien fehlen');
    [, $aus] = con_env(['t2med_zugang' => array_fill_keys(array_keys(\Praxisherz\Core\T2medZugang::module($env->modules)), ['gdt' => false, 'aufruf' => false])]);
    $vorher = $b->web; $b->web = fn() => $b->defaultWeb(null, null, $aus);
    $p = $b->get('/verwaltung/t2med?reiter=gdt');
    check(str_contains($p->body, 'Noch kein Modul nutzt GDT') && !str_contains($p->body, 'gdt/alle.zip'), 'GDT ohne Modul: Hinweis fehlt');
    $b->web = $vorher;
    check($b->get('/verwaltung/t2med?reiter=<x>')->status === 200, 'unbekannter Reiter → FHIR');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 't2med', 'zurueck' => 't2med']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/t2med', 'Rückweg zur Seite T2med');
    anfragen_v_leeren($env);
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ziel', 'id' => 'steuerbuero', 'name' => 'Steuerbüro', 'art' => 'smb', 'host' => 'nas.example.org', 'freigabe' => 'praxis',
        'ordner' => 'Praxisherz', 'benutzer' => 'k', 'passwort' => '']);
    check($r->status === 303 && req_v($env)['daten']['passwort'] === '', 'Ziel speichern über die Seite');
    check(str_contains(implode("\n", $env->audit->recent()), 'verbindung ziel steuerbuero'), 'nicht protokolliert');
    check(!str_contains((string)file_get_contents($env->audit->path()), 'Passwort'), 'Passwort im Protokoll');
    $env->user('bert');
    $m = new Browser($env); $m->web = fn() => $m->defaultWeb(null, null, $c);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($m->get('/verwaltung/verbindungen')->status === 403, 'Mitarbeiter auf der Verbindungsseite');
}

/** Anmeldung ohne Aufruf aus der Akte (Device Flow, vorbereitet): Anfragen, Seite, Hilfen für Module. */
function test_zugang_je_modul(): void {
    [$env, $c] = con_env(['t2med_zugang' => ['kasse' => ['weg' => 'gdt', 'aufruf' => true, 'ohne' => false, 'freigabe' => '']]]);   // alte Einstellung: nur GDT, trotz aufruf = true
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id === 'kasse') {
            $m['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
            $m['connections'] = [['id' => 't2med', 'purpose' => 'Akte', 'required' => false], ['id' => 't2med_geraet', 'purpose' => 'ohne Aufruf', 'required' => false]];
        }
        $mods[] = $m;
    }
    $env->modules = Praxisherz\Core\Modules::fromArray($mods);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $p = $b->get('/verwaltung/t2med?reiter=zugang');
    check($p->status === 200 && str_contains($p->body, 'Zugang je Modul') && str_contains($p->body, 'name="gdt_kasse" value="1" checked') && !str_contains($p->body, 'name="fhir_kasse" value="1" checked') && str_contains($p->body, '<tr id="zugang-kasse"'), 'Zugang: GDT der Kasse nicht gewählt');
    check(str_contains($p->body, '<span class="t2-ohne">') && str_contains($p->body, 'class="small t2-freigabe"') && str_contains($p->body, '<details class="how"><summary>Was geht womit?</summary>'), 'Zugang: Datum nur mit Haken, Erklärungen zugeklappt');
    check(str_contains($p->body, 'href="/verwaltung/t2med/gdt/kasse.json"') && str_contains($p->body, 'PHKAT2MD.gdt'), 'Zugang: Gerätedatei fehlt');
    $p = $b->get('/verwaltung/t2med?reiter=gdt');
    check(str_contains($p->body, 'id="gdt-dateien"') && str_contains($p->body, 'href="/verwaltung/t2med/gdt/kasse.json"') && str_contains($p->body, 'href="/verwaltung/t2med/gdt/alle.zip"')
        && str_contains($p->body, 'PRAXHZKA'), 'Reiter GDT: Gerätedateien zum Herunterladen fehlen');
    // Gerätedatei im Aufbau der Exporte von T2med
    $r = $b->get('/verwaltung/t2med/gdt/kasse.json');
    $j = json_decode($r->body, true);
    check($r->status === 200 && str_contains((string)$r->header('Content-Disposition'), 'GDTGeraet_Praxisherz_Kasse_Konfiguration.json'), 'Gerätedatei: Download');
    $g = $j['geraet']['konfiguration']['gdtKonfiguration'] ?? [];
    check(($g['gdtId'] ?? '') === 'PRAXHZKA' && strlen($g['gdtId']) <= 8 && $g['gdtKuerzel'] === 'PHKA' && $g['abweichendeImportdatei'] === 'T2MDPHKA.gdt' && $g['abweichendeExportdatei'] === 'PHKAT2MD.gdt'
        && $g['gdtAbsender'] === 'T2MED_PX' && $g['satzart'] === 1 && $g['betriebsmodus'] === 1, 'Gerätedatei: Kennungen');
    check(($j['geraet']['stationZuordnung']['importverzeichnis'] ?? '') === 'C:\\Praxisherz\\GDT' && $j['geraet']['stationZuordnung']['programm'] === null
        && $j['geraet']['konfiguration']['telefonUebertragen'] === true, 'Gerätedatei: Station');
    $so = Praxisherz\Core\T2medZugang::geraetDatei(['aktion' => 'sono', 'modul' => 'sono', 'name' => 'Sono'])['geraet']['konfiguration'];
    check($so['telefonUebertragen'] === true && $so['emailUebertragen'] === true, 'Telefon und E-Mail bei jedem Gerät');
    // Je Gerät eine eigene Gerätegruppe (T2med nimmt je Arbeitsplatz nur ein Gerät je Gruppe)
    $gr = (string)($j['geraet']['konfiguration']['gruppe'] ?? '');
    check($gr !== 'Praxisherz' && str_contains($gr, 'PH') && mb_strlen($gr) <= 16, 'Gerätedatei: eigene Gruppe, höchstens 16 Zeichen');
    $gruppen = [];
    foreach (array_keys(\Praxisherz\Core\T2medZugang::KUERZEL) as $akt) $gruppen[] = 'Praxisherz ' . \Praxisherz\Core\T2medZugang::kennungen($akt)['kuerzel'];
    check(count(array_unique($gruppen)) === count($gruppen) && max(array_map('mb_strlen', $gruppen)) <= 16, 'Gerätegruppen eindeutig und kurz genug');
    check($b->get('/verwaltung/t2med/gdt/gibt-es-nicht.json')->status === 404, 'unbekanntes Gerät');
    // Sono-Befunde haben je Organ eine Zeile: mehr Befundzeilen als die Vorgabe
    $sono = \Praxisherz\Core\T2medZugang::geraetDatei(['aktion' => 'sono', 'modul' => 'sono', 'name' => 'Sono']);
    check(($sono['geraet']['konfiguration']['anzahlDerZeilen'] ?? 0) >= 50 && ($j['geraet']['konfiguration']['anzahlDerZeilen'] ?? 0) === 5, 'Gerätedatei: Befundzeilen Sono');
    foreach (['fragebogen', 'fragebogen-scores', 'fragebogen-geri'] as $akt) {
        $fb = \Praxisherz\Core\T2medZugang::geraetDatei(['aktion' => $akt, 'modul' => 'fragebogen', 'name' => 'Fragebogen']);
        check(($fb['geraet']['konfiguration']['anzahlDerZeilen'] ?? 0) >= 50, 'Gerätedatei: Befundzeilen ' . $akt);
    }
    $geri = \Praxisherz\Core\T2medZugang::kennungen('fragebogen-geri');
    check($geri['auftrag'] === 'PHFGT2MD.gdt' && $geri['ergebnis'] === 'T2MDPHFG.gdt', 'Geri-Assessment: eigenes Gerät mit festem Kürzel');
    // Speichern: ohne Aufruf ohne Datum abgelehnt, mit Datum als Auftrag an den root-Dienst
    anfragen_v_leeren($env);
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-zugang', 'zurueck' => 'zugang', 'fhir_kasse' => '1', 'ohne_kasse' => '1', 'freigabe_kasse' => '']);
    check($r->status === 422 && str_contains($r->body, 'freigegeben') && anfragen_v($env) === [], 'ohne Aufruf ohne Freigabe angenommen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-zugang', 'zurueck' => 'zugang', 'fhir_kasse' => '1', 'ohne_kasse' => '1', 'freigabe_kasse' => '2027-01-15']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/t2med?reiter=zugang', 'Rückweg Zugang');
    $a = req_v($env);
    check($a['action'] === 't2med-zugang' && $a['daten']['kasse'] === ['weg' => 'fhir', 'gdt' => false, 'aufruf' => true, 'ohne' => true, 'freigabe' => '2027-01-15'], 'Auftrag Zugang: ' . json_encode($a));
    // Drei unabhängige Haken: GDT und FHIR zugleich geht; alles aus = kein Aufruf und kein Zugang
    $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-zugang', 'zurueck' => 'zugang', 'gdt_kasse' => '1', 'fhir_kasse' => '1']);
    check(req_v($env)['daten']['kasse'] === ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'freigabe' => ''], 'GDT und FHIR zugleich');
    $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-zugang', 'zurueck' => 'zugang', 'gdt_kasse' => '1', 'ohne_kasse' => '1', 'freigabe_kasse' => '2027-01-15']);
    check(req_v($env)['daten']['kasse'] === ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => true, 'freigabe' => '2027-01-15'], 'GDT mit Device Flow');
    $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-zugang', 'zurueck' => 'zugang']);
    $a = req_v($env)['daten']['kasse'];
    check($a['weg'] === 'fhir' && $a['aufruf'] === false && $a['ohne'] === false, 'alles aus: ' . json_encode($a));
    // Neue Kontaktdaten: Rückfrage als Einstellung für alle Module, Vorgabe an, mit Hinweis auf das Risiko
    $p = $b->get('/verwaltung/t2med')->body;
    check(preg_match('/name="rueckfrage" value="1"[^>]*checked/', $p) === 1 && str_contains($p, 'value="t2med-kontakt"') && str_contains($p, 'unbemerkt verloren gehen'), 'Einstellung Rückfrage fehlt oder ist nicht an');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-kontakt', 'zurueck' => 't2med']);
    $a = req_v($env);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/t2med' && $a['action'] === 't2med-kontakt' && $a['daten']['rueckfrage'] === false && $a['daten']['wer'] !== '', 'Rückfrage aus: ' . json_encode($a));
    $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-kontakt', 'zurueck' => 't2med', 'rueckfrage' => '1']);
    check(req_v($env)['daten']['rueckfrage'] === true, 'Rückfrage an');
    // Alle acht Kombinationen: jeder Haken bedeutet, was er sagt; Satz und gelbe Marke
    $Z = \Praxisherz\Core\T2medZugang::class;
    foreach ([false, true] as $g) foreach ([false, true] as $f) foreach ([false, true] as $o) {
        $z = $Z::von(['kasse' => ['gdt' => $g, 'aufruf' => $f, 'ohne' => $o, 'freigabe' => '2027-01-15']], 'kasse');
        check([$z['gdt'], $z['aufruf'], $z['ohne']] === [$g, $f, $o] && $z['weg'] === ($g && !$f ? 'gdt' : 'fhir'), 'Kombination ' . json_encode([$g, $f, $o]));
        [, $c2] = con_env(['t2med_zugang' => ['kasse' => $z]]);
        $b->web = fn() => $b->defaultWeb(null, null, $c2);
        $p = $b->get('/verwaltung/t2med?reiter=zugang')->body;
        check(str_contains($p, 'Kein Aufruf per Klick aus T2med') === (!$g && !$f) && str_contains($p, $Z::zustand($z, true)), 'Zustand ' . json_encode([$g, $f, $o]));
        check(str_contains($p, 'name="gdt_kasse" value="1" checked') === $g && str_contains($p, 'name="fhir_kasse" value="1" checked') === $f, 'Haken ' . json_encode([$g, $f, $o]));
    }
    $z = ['gdt' => true, 'aufruf' => true, 'ohne' => false];
    check($Z::zustand($z, true) === 'Patient per Klick: FHIR und GDT-Gerät. Zurück: FHIR, sonst GDT.', 'Satz: ' . $Z::zustand($z, true));
    check($Z::zustand(['ohne' => true] + $z, true) === 'Patient per Klick: FHIR und GDT-Gerät. Zurück: FHIR, sonst Device Flow, sonst GDT.', 'Satz mit Device Flow');
    check($Z::zustand(['gdt' => true, 'aufruf' => false, 'ohne' => true], false) === 'Zurück: Device Flow, sonst GDT.', 'Satz ohne Einstiege');
    check(!str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/core/public/assets/core.js'), 'data-t2-stufen'), 'kein gegenseitiges Ausschließen mehr im Browser');
}

function test_t2med_geraet(): void {
    [$env, $c] = con_env();
    $c->saveT2medGeraet(['client_id' => ' praxisherz ', 'client_secret' => 'Geheim-1', 'auth_url' => '']);
    check(req_v($env) === ['action' => 't2med-geraet', 'daten' => ['client_id' => 'praxisherz', 'client_secret' => 'Geheim-1', 'auth_url' => '', 'lanr' => '', 'bsnr' => '']], 'Device Flow: Anfrage');
    $c->saveT2medGeraet(['client_id' => 'praxisherz', 'lanr' => ' 123456789 ', 'bsnr' => '']);
    check(req_v($env)['daten']['lanr'] === '123456789', 'Device Flow: LANR');
    foreach (['lanr' => '12345', 'bsnr' => 'abc'] as $feld => $wert) {
        try { $c->saveT2medGeraet(['client_id' => 'praxisherz', $feld => $wert]); throw new LogicException('ungültige ' . $feld . ' angenommen'); } catch (\Praxisherz\Core\Problem) {}
    }
    problem(fn() => $c->saveT2medGeraet(['client_id' => 'a b']), 422, 'Client-ID mit Leerzeichen');
    problem(fn() => $c->saveT2medGeraet(['client_id' => 'x', 'auth_url' => 'http://t2med.example.org']), 422, 'Anmeldeserver ohne https');
    foreach (['starten', 'pruefen', 'trennen'] as $w) { $c->t2medGeraet($w); check(req_v($env) === ['action' => 't2med-geraet-' . $w], "Device Flow: $w"); }
    $c->t2medGeraet('entfernen');
    check(req_v($env) === ['action' => 't2med-geraet', 'loeschen' => true], 'Device Flow: entfernen');
    problem(fn() => $c->t2medGeraet('alles'), 422, 'unbekannter Schritt');
    $c->t2medGeraetZertifikat();
    check(req_v($env) === ['action' => 't2med-geraet-zertifikat-holen'], 'Device Flow: Zertifikat abrufen');
    $c->t2medGeraetZertifikat(str_repeat('ab', 32));
    check(req_v($env) === ['action' => 't2med-geraet-zertifikat-uebernehmen', 'fingerprint' => str_repeat('ab', 32)], 'Device Flow: Zertifikat übernehmen');
    problem(fn() => $c->t2medGeraetZertifikat('xyz'), 422, 'Fingerabdruck ungültig');

    // Seite: ohne Einrichtung zugeklappt mit Hinweis auf die Freigabe, mit laufender Anmeldung offen mit Code und Adresse
    foreach ([null, ['client_id' => 'praxisherz', 'secret_gesetzt' => true, 'auth_url' => '', 'verbunden' => false, 'seit' => 0, 'zugang_bis' => 0,
        'vorgang' => ['user_code' => 'ABCD-EFGH', 'uri' => 'https://t2med.example.org:16596/geraet?code=<x>', 'bis' => time() + 300], 'fehler' => '']] as $g) {
        [$env, $c] = con_env(['t2med_geraet' => $g] + ($g ? ['zertifikate' => ['t2med_geraet' => ['fingerprint' => str_repeat('cd', 32)]]] : []));
        [$b] = admin_browser($env);
        $b->web = fn() => $b->defaultWeb(null, null, $c);
        $p = $b->get('/verwaltung/t2med')->body;
        check(str_contains($p, 'id="t2med-geraet"') && str_contains($p, 'freigegeben hat') && str_contains($p, 'name="client_secret"'), 'Device Flow: Bereich fehlt');
        if ($g === null) check(str_contains($p, '<details class="fold" id="t2med-geraet">') && str_contains($p, 'nicht eingerichtet') && !str_contains($p, 'value="starten"'), 'Device Flow: ohne Einrichtung');
        else check(str_contains($p, '<details class="fold" open id="t2med-geraet">') && str_contains($p, 'ABCD-EFGH') && str_contains($p, 'code=&lt;x&gt;')
            && str_contains($p, 'value="pruefen"') && str_contains($p, 'value="trennen"') && !str_contains($p, 'Geheim')
            && str_contains($p, 'Benutzerdaten aus T2med') && str_contains($p, 'Zertifikat des Anmeldeservers abrufen') && str_contains($p, str_repeat('cd', 32)) && str_contains($p, 'Übernehmen und fest hinterlegen'), 'Device Flow: laufende Anmeldung');
    }
    // Zugangsdaten verschlüsselt: nur wenn etwas nicht stimmt, steht auf der Seite, was zu tun ist
    foreach ([[[], [], ''], [['t2med.api_key'], [], 'Bitte den API-Schlüssel neu eintragen.'], [['t2med.api_key', 't2med_geraet.client_secret', 't2med_geraet.refresh_token'], [], 'Bitte den API-Schlüssel und das Client-Secret neu eintragen und danach „Anmelden“ klicken.'],
        [['t2med_geraet.client_secret', 't2med_geraet.refresh_token'], [], 'Bitte das Client-Secret neu eintragen und danach'], [['t2med_geraet.refresh_token'], [], 'Bitte neu anmelden.'], [[], ['t2med.api_key'], 'noch nicht verschlüsselt']] as [$zu, $klar, $text]) {
        [$env2, $c2] = con_env(['t2med_speicher' => ['verschlossen' => $zu, 'klartext' => $klar]]);
        check(\Praxisherz\Core\Connections::t2medGeheimText($c2->status()) === '' ? $text === '' : $text !== '' && str_contains(\Praxisherz\Core\Connections::t2medGeheimText($c2->status()), $text), 'Hinweis Zugangsdaten: ' . $text);
        [$b2] = admin_browser($env2);
        $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
        check($text === '' ? !str_contains($b2->get('/verwaltung/t2med')->body, 'Zugangsdaten für T2med') : str_contains($b2->get('/verwaltung/t2med')->body, $text), 'Hinweis auf der Seite T2med: ' . $text);
    }
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 't2med-geraet-schritt', 'schritt' => 'starten', 'zurueck' => 't2med']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/t2med' && req_v($env) === ['action' => 't2med-geraet-starten'], 'Device Flow: Knopf Anmelden');

    // Hilfen für Module: Zugang nur aus der eigenen Datei und nur, solange gültig
    $dir = tmpdir();
    mkdir("$dir/verb"); mkdir("$dir/zugang");
    file_put_contents("$dir/verb/zeit.json", json_encode(['t2med_geraet' => ['datei' => "$dir/zugang/zeit.json", 'client_id' => 'praxisherz']]));
    $k = new PraxisherzModul('zeit', ['X' => '1'], "$dir/verb", $dir);
    check($k->t2medZugang() === null, 'ohne Datei kein Zugang');
    check($k->ohneAufruf() && !$k->ohneAufrufBereit() && str_contains($k->ohneAufrufMarke(), 'Anmeldung bei T2med fehlt'), 'eingeschaltet ohne Anmeldung: nicht als bereit melden');
    check(!(new PraxisherzModul('anderes', ['X' => '1'], "$dir/verb", $dir))->ohneAufruf() && str_contains((new PraxisherzModul('anderes', ['X' => '1'], "$dir/verb", $dir))->ohneAufrufZeile('Satz.'), '>aus<'), 'nicht eingeschaltet: aus');
    file_put_contents("$dir/zugang/zeit.json", json_encode(['token' => 'zugang-1', 'bis' => time() + 300, 'base_url' => 'https://t2med.example.org/fhir']));
    check($k->t2medZugang() === ['token' => 'zugang-1', 'bis' => time() + 300, 'base_url' => 'https://t2med.example.org/fhir', 'lanr' => '', 'bsnr' => ''], 'Zugang gelesen');
    check($k->ohneAufrufBereit() && str_contains($k->ohneAufrufMarke(), 'tag ok">an<') && !str_contains($k->ohneAufrufZeile('Satz.'), 'fehlt'), 'eingeschaltet und angemeldet');
    file_put_contents("$dir/verb/zeit.json", json_encode(['t2med_geraet' => ['datei' => "$dir/zugang/zeit.json", 'client_id' => 'praxisherz', 'lanr' => '123456789', 'bsnr' => '12345678x']]));
    check(($k->t2medZugang()['lanr'] ?? '') === '123456789' && ($k->t2medZugang()['bsnr'] ?? 'x') === '', 'LANR aus der Basis, ungültige BSNR verworfen');
    file_put_contents("$dir/zugang/zeit.json", json_encode(['token' => 'zugang-1', 'bis' => time() + 10]));
    check($k->t2medZugang() === null, 'bald abgelaufener Zugang');
    file_put_contents("$dir/verb/zeit.json", json_encode(['t2med_geraet' => ['datei' => "$dir/zugang/kasse.json"]]));
    check($k->t2medZugang() === null, 'fremde Datei');
    check(PraxisherzT2med::patientSuche('Muster mann', 'Max', '1970-04-01') === '/Patient?family=Muster%20mann&given=Max&birthdate=1970-04-01', 'Patientensuche');
    check(PraxisherzT2med::patientSuche('Mustermann', '', '1970-04-01') === '/Patient?family=Mustermann&birthdate=1970-04-01', 'Patientensuche ohne Vorname');
    foreach ([['', 'Max', '1970-04-01'], ['Mustermann', 'Max', '1970-02-30'], ['Mus' . "\n" . 'ter', 'Max', '1970-04-01']] as [$n, $v, $d]) {
        try { PraxisherzT2med::patientSuche($n, $v, $d); throw new LogicException('ungültige Suche angenommen'); } catch (InvalidArgumentException) {}
    }
    check(PraxisherzT2med::arztSuche('Beispiel', '123456789') === '/Practitioner?name=Beispiel&identifier=123456789' && PraxisherzT2med::ortSuche('arzt-1') === '/Organization?practitioner=arzt-1', 'Arzt- und Ortssuche');
    $e = PraxisherzT2med::kontextRessource('pat-1', 'arzt-1', 'ort-1');
    check($e['resourceType'] === 'Encounter' && $e['meta']['profile'] === [PraxisherzT2med::ENCOUNTER] && $e['subject']['reference'] === 'Patient/pat-1'
        && $e['participant'][0]['individual']['reference'] === 'Practitioner/arzt-1' && $e['serviceProvider']['reference'] === 'Organization/ort-1' && !isset($e['episodeOfCare']), 'Encounter');
    check(PraxisherzT2med::kontextRessource('p', 'a', 'o', 'fall-1')['episodeOfCare'] === [['reference' => 'EpisodeOfCare/fall-1']], 'Encounter mit Behandlungsfall');
    try { PraxisherzT2med::kontextRessource('../x', 'a', 'o'); throw new LogicException('ungültige Kennung angenommen'); } catch (InvalidArgumentException) {}
    check(PraxisherzT2med::kontextAusLocation('https://t2med.example.org/aps/fhir/api/r4/Encounter/K-4711/_history/0') === 'K-4711'
        && PraxisherzT2med::kontextAusLocation('/Patient/1') === null, 'Kontext aus Location');
}

function test_modul_hilfen(): void {
    $dir = tmpdir();
    mkdir("$dir/verb"); mkdir("$dir/keys");
    file_put_contents("$dir/keys/kasse.key", bin2hex(random_bytes(32)));
    file_put_contents("$dir/keys/zeit.key", bin2hex(random_bytes(32)));
    file_put_contents("$dir/verb/kasse.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/fhir']]));
    $server = ['PRAXISHERZ_BENUTZER' => 'bert', 'PRAXISHERZ_NAME' => 'Bert%20Beispiel', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'paid,inbox',
        'PRAXISHERZ_CSRF' => str_repeat('a', 64), 'PRAXISHERZ_BESTAETIGT' => (string)(time() - 100), 'HTTP_X_PRAXISHERZ_BENUTZER' => 'anna'];
    $k = new PraxisherzModul('kasse', $server, "$dir/verb", "$dir/keys");
    check($k->benutzer() === 'bert' && $k->name() === 'Bert Beispiel' && !$k->istAdmin() && $k->recht('paid') && !$k->recht('catalog'), 'Benutzer/Rechte falsch');
    check($k->csrfGueltig(str_repeat('a', 64)) && !$k->csrfGueltig('b') && !$k->csrfGueltig(null), 'CSRF-Prüfung falsch');
    check(!(new PraxisherzModul('kasse', ['X' => '1']))->csrfGueltig(''), 'leere CSRF-Marke gültig');
    check($k->frischBestaetigt() && !$k->frischBestaetigt(50), 'Bestätigung falsch');
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_ROLLE' => 'admin']))->recht('catalog'), 'Admin hat nicht alle Rechte');
    check($k->verbindung('t2med')['base_url'] === 'https://t2med.example.org/fhir' && $k->verbindung('mail') === null, 'Verbindung lesen falsch');
    $enc = $k->verschluesseln('letterxpress-schluessel', 'letterxpress');
    check($k->entschluesseln($enc, 'letterxpress') === 'letterxpress-schluessel' && !str_contains($enc, 'letterxpress'), 'Ver-/Entschlüsseln');
    $zeit = new PraxisherzModul('zeit', ['X' => '1'], "$dir/verb", "$dir/keys");
    foreach ([fn() => $k->entschluesseln($enc, 'kasse'), fn() => $zeit->entschluesseln($enc, 'letterxpress')] as $n => $bad) {
        try { $bad(); throw new LogicException("Fall {$n} entschlüsselt"); } catch (RuntimeException) {}
    }
    try { new PraxisherzModul('../x'); throw new LogicException('ungültige ID'); } catch (InvalidArgumentException) {}
}

function test_ablegen(): void {
    $dir = tmpdir();
    mkdir("$dir/spool");
    file_put_contents("$dir/kasse.json", json_encode(['ablage' => ['ausgang' => "$dir/spool", 'ziele' => [['id' => 'steuerbuero', 'name' => 'Steuerbüro']]]]));
    $k = new PraxisherzModul('kasse', ['X' => '1'], $dir, $dir);
    $job = $k->ablegen('steuerbuero', '%PDF-1.4 erfunden', '2026-03-15_RE-42.pdf', 'Rechnungen/{jahr}/{monat}', new DateTimeImmutable('2026-03-15'));
    $meta = json_decode((string)file_get_contents("$dir/spool/$job.json"), true);
    check($meta === ['ziel' => 'steuerbuero', 'ordner' => 'Rechnungen/{jahr}/{monat}', 'name' => '2026-03-15_RE-42.pdf', 'jahr' => '2026', 'monat' => '03'], 'Auftrag falsch');
    check(file_get_contents("$dir/spool/$job.daten") === '%PDF-1.4 erfunden' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $job) === 1, 'Datei fehlt oder Kennung ungültig');
    check(!glob("$dir/spool/.*.json"), 'halbfertiger Auftrag liegt herum');
    try { $k->ablegen('unbekannt', 'x', 'a.pdf'); throw new LogicException('unbekanntes Ziel angenommen'); } catch (RuntimeException) {}
    try { (new PraxisherzModul('zeit', ['X' => '1'], $dir, $dir))->ablegen('steuerbuero', 'x', 'a.pdf'); throw new LogicException('ohne Verbindung abgelegt'); } catch (RuntimeException) {}
}

function test_nachrichten(): void {
    $dir = tmpdir();
    mkdir("$dir/ausgang");
    file_put_contents("$dir/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => false]]));
    $k = new PraxisherzModul('telefon', ['X' => '1'], $dir, $dir);
    check($k->nachrichtenBereit() === ['sms' => true, 'mail' => false], 'Bereitschaft');
    $job = $k->smsSenden('+491701234567', 'Ihr Rezept liegt bereit.');
    check(json_decode((string)file_get_contents("$dir/ausgang/$job.json"), true) === ['art' => 'sms', 'an' => '+491701234567', 'text' => 'Ihr Rezept liegt bereit.'], 'SMS-Auftrag');
    check(decoct(fileperms("$dir/ausgang/$job.json") & 0777) === '640' && !glob("$dir/ausgang/.*.neu"), 'Rechte oder halbfertiger Auftrag');
    check($k->nachricht($job) === ['stand' => 'wartet', 'meldung' => 'Wird verschickt …'], 'wartet');
    touch("$dir/ausgang/$job.json", time() - 300);
    check(str_contains($k->nachricht($job)['meldung'], 'klappt gerade nicht'), 'wartet lange: Versand scheitert');
    $k->nachrichtMerken("$dir/letzte.json", $job);
    check($k->nachrichtGemerkt("$dir/letzte.json")['stand'] === 'wartet' && $k->nachrichtGemerkt("$dir/fehlt.json") === null, 'gemerkt: wartet');
    $k->nachrichtMerken("$dir/letzte.json", '', 'E-Mail ist in der Basis nicht eingerichtet.');
    $g = $k->nachrichtGemerkt("$dir/letzte.json");
    check($g['stand'] === 'fehler' && $g['meldung'] === 'E-Mail ist in der Basis nicht eingerichtet.' && $g['zeit'] >= time() - 5 && (fileperms("$dir/letzte.json") & 0777) === 0600, 'gemerkt: Fehler');
    $k->nachrichtMerken("$dir/letzte.json", $job);
    unlink("$dir/ausgang/$job.json");
    file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => 'gesendet', 'meldung' => 'SMS verschickt.', 'zeit' => 1]));
    check($k->nachricht($job) === ['stand' => 'gesendet', 'meldung' => 'SMS verschickt.'], 'Ergebnis');
    check(array_intersect_key($k->nachrichtGemerkt("$dir/letzte.json"), ['stand' => 1, 'meldung' => 1]) === ['stand' => 'gesendet', 'meldung' => 'SMS verschickt.'], 'gemerkt: gesendet');
    check($k->nachricht('../x')['stand'] === 'unbekannt', 'Pfad im Auftrag');
    check(PraxisherzModul::handy('0170 / 123 45 67') === '+491701234567' && PraxisherzModul::handy('030 1234567') === '' && PraxisherzModul::handy('+43 660 1234567') === '+436601234567' && PraxisherzModul::handy('') === '', 'PraxisherzModul::handy falsch');
    foreach ([fn() => $k->smsSenden('0170123', 'x'), fn() => $k->smsSenden('+49301234567', 'x'), fn() => $k->smsSenden('+491701234567', str_repeat('x', 321)), fn() => $k->mailSenden('keine', 'a', 'b')] as $f) {
        try { $f(); throw new LogicException('ungültig angenommen'); } catch (InvalidArgumentException) {}
    }
    try { $k->mailSenden('fax@example.org', 'Neues Fax', 'Text'); throw new LogicException('Mail ohne Zugang angenommen'); } catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail)'), 'Meldung'); }
    try { (new PraxisherzModul('fax', ['X' => '1'], $dir, $dir))->smsSenden('+491701234567', 'x'); throw new LogicException('ohne Verbindung angenommen'); } catch (RuntimeException) {}
    // E-Mail mit Anhang (core_api 10): Anhang liegt vor dem Auftrag als <auftrag>.anhang; Grenze gleich der des Dienstes
    check(preg_match('/^MAX_ANHANG = (\\d+) \\* 1024 \\* 1024/m', (string)file_get_contents(dirname(__DIR__, 2) . '/core/lib/praxisherz/nachrichten.py'), $m) === 1 && (int)$m[1] * 1048576 === PraxisherzModul::ANHANG_MAX, 'ANHANG_MAX gleich MAX_ANHANG');
    file_put_contents("$dir/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
    $k = new PraxisherzModul('telefon', ['X' => '1'], $dir, $dir);
    $zip = "PK\x03\x04" . str_repeat('x', 50);
    $job = $k->mailSenden('patient@example.org', 'Ihr Dokument', 'Im Anhang.', ['name' => 'Laborbefund 17.12.2026.zip', 'typ' => 'application/zip', 'daten' => $zip]);
    $a = json_decode((string)file_get_contents("$dir/ausgang/$job.json"), true);
    check($a['anhang'] === ['name' => 'Laborbefund 17.12.2026.zip', 'typ' => 'application/zip'] && !isset($a['anhang']['daten']), 'Auftrag mit Anhang');
    check(file_get_contents("$dir/ausgang/$job.anhang") === $zip && decoct(fileperms("$dir/ausgang/$job.anhang") & 0777) === '640', 'Anhang abgelegt');
    foreach ([['name' => 'a.exe', 'typ' => 'application/zip', 'daten' => $zip], ['name' => '../a.zip', 'typ' => 'application/zip', 'daten' => $zip], ['name' => 'a.pdf', 'typ' => 'application/pdf', 'daten' => $zip],
              ['name' => 'a.zip', 'typ' => 'text/plain', 'daten' => 'x'], ['name' => 'a.zip', 'typ' => 'application/zip', 'daten' => $zip . str_repeat('0', PraxisherzModul::ANHANG_MAX)]] as $falsch) {
        try { $k->mailSenden('patient@example.org', 'x', 'x', $falsch); throw new LogicException('falscher Anhang angenommen: ' . $falsch['name']); } catch (InvalidArgumentException) {}
    }
}

// E-Mail senden und empfangen an einer Stelle, KIM als eigene Kachel (Wunsch des Nutzers 21.12.2026).
function test_postfaecher(): void {
    $fach = ['id' => '0a0b0c0d', 'art' => 'email', 'name' => 'Praxis', 'an' => true, 'adresse' => 'praxis@example.org', 'protokoll' => 'imap', 'host' => 'imap.example.org', 'port' => 993, 'sicher' => 'tls', 'abdruck' => '',
        'nutzer' => 'praxis', 'ordner' => 'INBOX', 'eigen' => false, 'passwort_gesetzt' => true];
    $kim = ['id' => '01020304', 'art' => 'kim', 'name' => 'KIM', 'an' => true, 'adresse' => 'praxis@beispiel.kim.telematik', 'protokoll' => 'pop3', 'host' => '192.0.2.10', 'port' => 995, 'sicher' => 'tls', 'abdruck' => '', 'nutzer' => 'x',
        'ordner' => 'INBOX', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'A1', 'smtp_port' => 0, 'smtp_fachdienst' => '', 'passwort_gesetzt' => true];
    [$env, $c] = con_env(['mail' => ['art' => 'smtp', 'host' => 'smtp.example.org', 'port' => 587, 'sicherheit' => 'starttls', 'benutzer' => 'praxis', 'absender' => 'Praxis@example.org', 'passwort_gesetzt' => true],
        'postfaecher' => [$fach, ['id' => '0e0e0e0e', 'adresse' => 'efax@example.org', 'an' => false] + $fach, $kim],
        'postfach_offen' => [['id' => '0a0b0c0d', 'text' => 'Postfach „eFax“ aus Dokumente nicht übernommen: Passwort fehlt.']],
        'tests' => ['postfach:01020304' => ['ok' => false, 'meldung' => 'Zertifikat', 'zeit' => 1764000000, 'zertifikat' => str_repeat('ab', 32)]],
        'nutzung' => [['modul' => 'dokumente', 'name' => 'Dokumente', 'verbindung' => 'postfaecher', 'zweck' => 'Abruf', 'pflicht' => false]]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $m = $b->get('/verwaltung/verbindungen?v=mail')->body;
    check(substr_count($m, '<details class="fold" id="adr-') === 2 && !str_contains($m, 'id="adr-haupt"'), 'Senden und Empfangen derselben Adresse stehen in einem Eintrag');
    check(preg_match('#name="konto" value="haupt"(?:(?!</form>).)*name="fach" value="0a0b0c0d"(?:(?!</form>).)*name="senden" value="1" checked(?:(?!</form>).)*name="empfangen" value="1" checked#s', $m) === 1, 'beide Schalter an');
    check(str_contains($m, '✓ Senden</span>') && str_contains($m, 'Empfangen aus</span>') && str_contains($m, 'href="/dokumente/einstellungen?post=0a0b0c0d#post"'), 'Marken und Link zu dem, was mit den Nachrichten geschieht');
    $k = $b->get('/verwaltung/verbindungen?v=kim')->body;
    check(str_contains($k, 'id="kim-01020304" open') && str_contains($k, 'AB:AB:AB') && str_contains($k, 'Diesem Zertifikat vertrauen') && str_contains($k, 'value="mail.kv.dox.kim.telematik:995"') && str_contains($k, 'name="ohne_passwort"')
        && str_contains($k, 'id="kim-neu"'), 'KIM-Konto mit Zertifikat zum Bestätigen');
    check(str_contains($b->get('/verwaltung/verbindungen')->body, '?v=kim"'), 'Kachel KIM');
    check(!str_contains($k, 'kim-testnachricht'), 'ohne Angaben zum Senden keine Testnachricht');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'postfach-zertifikat', 'v' => 'kim', 'id' => '01020304', 'abdruck' => str_repeat('ab', 32)]);
    check($r->header('Location') === '/verwaltung/verbindungen?v=kim&a=01020304' && req_v($env) === ['action' => 'postfach-zertifikat', 'id' => '01020304', 'abdruck' => str_repeat('ab', 32)], 'Zertifikat bestätigen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'kim', 'id' => '01020304', 'an' => '1', 'passwort' => ' x '] + array_intersect_key($kim, array_flip(['adresse', 'host', 'port', 'sicher', 'fachdienst', 'mandant', 'client', 'platz'])));
    $a = req_v($env);
    check($a['action'] === 'kim' && $a['daten']['id'] === '01020304' && $a['daten']['an'] === true && $a['daten']['ohne_passwort'] === false && $a['daten']['passwort'] === ' x ', 'KIM speichern');
    check(str_contains($b->get('/verwaltung/verbindungen')->body, 'Postfach „eFax“ aus Dokumente nicht übernommen'), 'nicht übernommenes Postfach steht auf der Seite');
    $o = array_values(array_filter((new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, $c))->core(), fn($i) => $i['title'] === 'Postfach aus Dokumente neu eintragen'));
    check(count($o) === 1 && $o[0]['state'] === 'error' && $o[0]['link'] === '/verwaltung/verbindungen', 'und als Punkt in der Einrichtung');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'postfach-offen-erledigt', 'id' => '0a0b0c0d']);
    check(req_v($env) === ['action' => 'postfach-offen-erledigt', 'id' => '0a0b0c0d'], 'Hinweis erledigt');
    check($b->post('/verwaltung/verbindungen', ['aktion' => 'postfach-entfernen', 'id' => 'x'])->status === 422, 'falsche Kennung abgelehnt');
    $c2 = con_env(['postfaecher' => [$kim]])[1];
    check(!isset(\Praxisherz\Core\Avv::bedarf($c2->status())['mail']) && \Praxisherz\Core\Avv::bedarf(['postfaecher' => [$fach]] + $c2->status())['mail']['noetig'] === true, 'AVV: Empfang beim Anbieter ja, KIM nein');
}

// Unterpunkt „Konnektor“ bei KIM: Suche im KIM-Verzeichnis, ab Werk aus. Gesucht wird im root-Dienst (tests/core/test_kim_suche.py).
function test_kim_konnektor(): void {
    $url = '/verwaltung/verbindungen';
    [$env, $c] = con_env([]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $k = $b->get("$url?v=kim")->body;
    check(str_contains($k, 'id="kim-konnektor">') && str_contains($k, 'nicht eingerichtet</span>') && preg_match('#<form[^>]*data-konnektor-form.*name="aktion" value="kim-konnektor".*data-konnektor-senden>Speichern und prüfen</button></form>#s', $k) === 1, 'Unterpunkt mit Formular und Knopf');
    check(str_contains($k, 'src="/assets/kim-konnektor.js') && !str_contains($k, 'kim-konnektor-entfernen') && !$c->status()['kim_suche'], 'ab Werk aus');
    check(preg_match('#<details class="fold kim-kontext" open>.*name="mandant".*name="client".*name="platz"#s', $k) === 1, 'neues Konto: Aufrufkontext aufgeklappt');
    $voll = ['id' => '01020304', 'art' => 'kim', 'name' => 'KIM', 'an' => true, 'adresse' => 'praxis@beispiel.kim.telematik', 'protokoll' => 'pop3', 'host' => '192.0.2.10', 'port' => 995, 'sicher' => 'tls', 'abdruck' => '', 'nutzer' => 'x',
        'ordner' => 'INBOX', 'fachdienst' => 'mail.beispiel.kim.telematik:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'A1', 'smtp_port' => 0, 'smtp_fachdienst' => '', 'passwort_gesetzt' => true];
    $kontext = function (array $f) use ($b) { $x = con_env(['postfaecher' => [$f]])[1]; $b->web = fn() => $b->defaultWeb(null, null, $x); return $b->get('/verwaltung/verbindungen?v=kim')->body; };
    check(preg_match('#id="kim-01020304".*?<details class="fold kim-kontext"><summary>.*?value="M1".*?value="C1".*?value="A1"#s', $kontext($voll)) === 1, 'ausgefüllt: zugeklappt, Werte stehen im Formular');
    check(preg_match('#id="kim-01020304".*?<details class="fold kim-kontext" open>#s', $kontext(['platz' => ''] + $voll)) === 1, 'leeres Pflichtfeld: aufgeklappt');
    $b->web = fn() => $b->defaultWeb(null, null, $c);

    $p12 = base64_encode(str_repeat('x', 65536));
    $r = $b->post($url, ['aktion' => 'kim-konnektor', 'v' => 'kim', 'host' => ' 192.0.2.20 ', 'port' => '636', 'sicher' => 'tls', 'p12' => $p12, 'kennwort' => ' geheim ']);
    check($r->header('Location') === "$url?v=kim&a=konnektor#kim-konnektor", 'zurück zum Unterpunkt');
    check(req_v($env) === ['action' => 'kim-konnektor', 'daten' => ['host' => '192.0.2.20', 'port' => '636', 'sicher' => 'tls', 'p12' => $p12, 'kennwort' => ' geheim ', 'client_entfernen' => false]], 'größtes Zertifikat kommt ganz an');
    foreach ([['p12' => $p12 . 'AAAA'], ['p12' => '<b>'], ['kennwort' => 'x']] as $falsch) {
        $r = $b->post($url, $falsch + ['aktion' => 'kim-konnektor', 'v' => 'kim', 'host' => '192.0.2.20', 'port' => '636', 'sicher' => 'tls']);
        check($r->status === 422 && str_contains($r->body, 'id="kim-konnektor" open') && str_contains($r->body, '.p12-Datei'), 'abgelehnt mit Meldung, Abschnitt bleibt offen');
    }
    $ab = str_repeat('ab', 32);
    $b->post($url, ['aktion' => 'kim-konnektor-zertifikat', 'v' => 'kim', 'abdruck' => $ab]);
    check(req_v($env) === ['action' => 'kim-konnektor-zertifikat', 'abdruck' => $ab], 'Zertifikat bestätigen');
    check($b->post($url, ['aktion' => 'kim-konnektor-zertifikat', 'v' => 'kim', 'abdruck' => 'x'])->status === 422, 'falscher Abdruck abgelehnt');
    foreach (['pruefen', 'entfernen'] as $w) { $b->post($url, ['aktion' => "kim-konnektor-$w", 'v' => 'kim']); check(req_v($env) === ['action' => "kim-konnektor-$w"], $w); }

    $seite = function (array $st) use ($b) { $x = con_env($st)[1]; $b->web = fn() => $b->defaultWeb(null, null, $x); return $b->get('/verwaltung/verbindungen?v=kim')->body; };
    $kon = ['host' => '192.0.2.20', 'port' => 636, 'sicher' => 'tls', 'abdruck' => '', 'client_gesetzt' => true, 'client_bis' => time() - 86400];
    $s = $seite(['kim_konnektor' => $kon, 'tests' => ['kim-konnektor' => ['ok' => false, 'meldung' => 'Bitte <b> vergleichen', 'zeit' => 1764000000, 'zertifikat' => $ab]]]);
    check(str_contains($s, 'id="kim-konnektor" open') && str_contains($s, 'AB:AB') && str_contains($s, 'Diesem Zertifikat vertrauen') && str_contains($s, 'Zertifikat bestätigen</span>') && str_contains($s, 'abgelaufen') && str_contains($s, 'name="client_entfernen"')
        && !str_contains($s, 'Bitte <b>'), 'Zertifikat zum Bestätigen, abgelaufenes Client-Zertifikat');
    $s = $seite(['kim_suche' => true, 'kim_konnektor' => ['abdruck' => $ab, 'client_gesetzt' => false, 'client_bis' => 0] + $kon, 'tests' => ['kim-konnektor' => ['ok' => true, 'meldung' => 'Verbindung in Ordnung.', 'zeit' => 1764000000]]]);
    check(str_contains($s, '✓ eingerichtet</span>') && str_contains($s, 'id="kim-konnektor">') && str_contains($s, 'Zertifikat vergessen') && str_contains($s, 'kim-konnektor-entfernen'), 'eingerichtet: zugeklappt');
}

// Scheitert der Versand für die Module (z. B. abgelaufene Google-Anmeldung), sieht man es sofort: rot unter Verbindungen und im Überblick.
function test_kim_testnachricht(): void {
    $kim = ['id' => '01020304', 'art' => 'kim', 'name' => 'KIM', 'an' => true, 'adresse' => 'praxis@beispiel.kim.telematik', 'protokoll' => 'pop3', 'host' => '192.0.2.10', 'port' => 995, 'sicher' => 'tls', 'abdruck' => '', 'nutzer' => 'x',
        'ordner' => 'INBOX', 'fachdienst' => 'mail.beispiel.kim.telematik:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'A1', 'smtp_port' => 465, 'smtp_fachdienst' => 'mail.beispiel.kim.telematik:465', 'passwort_gesetzt' => true];
    [$env, $c] = con_env(['postfaecher' => [$kim], 'tests' => ['kimsenden:01020304' => ['ok' => false, 'meldung' => 'Anmeldung abgelehnt', 'zeit' => 1764000000]]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $k = $b->get('/verwaltung/verbindungen?v=kim')->body;
    check(str_contains($k, 'Testnachricht an mich selbst</button>') && str_contains($k, 'Senden: Fehler') && str_contains($k, 'Anmeldung abgelehnt'), 'Knopf und letztes Ergebnis');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'kim-testnachricht', 'id' => '01020304']);
    check(str_starts_with((string)$r->header('Location'), '/verwaltung/verbindungen?v=kim') && req_v($env) === ['action' => 'kim-testnachricht', 'id' => '01020304'], 'Auftrag ohne Adresse und ohne Text');
    check($b->post('/verwaltung/verbindungen', ['aktion' => 'kim-testnachricht', 'id' => 'x'])->status === 422, 'falsche Kennung abgelehnt');
}

function test_versand_fehler(): void {
    [$env, $c] = con_env(['mail' => ['art' => 'gmail', 'client_id' => '1234567890-abc.apps.googleusercontent.com', 'absender' => 'praxis@gmail.example', 'secret_gesetzt' => true, 'verbunden' => true]]);
    check($c->versandFehler() === [], 'ohne Stand-Datei kein Fehler');
    file_put_contents(Connections::$nachrichtenStand, json_encode(['mail' => ['ok' => false, 'meldung' => 'Die Anmeldung bei Google ist abgelaufen <b>.', 'seit' => 1764000000, 'zeit' => time()],
        'sms' => ['ok' => true, 'meldung' => '', 'seit' => 0, 'zeit' => time()]]));
    check(array_keys($c->versandFehler()) === ['mail'] && $c->versandFehler()['mail']['seit'] === 1764000000, 'nur Fehlschläge');
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $v = $b->get('/verwaltung/verbindungen?v=mail')->body;
    check(str_contains($v, 'E-Mails der Module werden nicht verschickt (seit ') && str_contains($v, 'abgelaufen &lt;b&gt;.'), 'Fehler unter E-Mail-Versand');
    check(str_contains($b->get('/verwaltung/verbindungen')->body, 'verb-kachel mit-avv fehler"><a class="verb-ziel" href="/verwaltung/verbindungen?v=mail"'), 'Kachel rot');
    $o = new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, $c);
    $p = array_values(array_filter($o->core(), fn($i) => str_starts_with($i['title'], 'Versand von E-Mail und SMS')));
    check(count($p) === 1 && $p[0]['state'] === 'error' && $p[0]['link'] === '/verwaltung/verbindungen?v=mail', 'Punkt im Überblick');
    file_put_contents(Connections::$nachrichtenStand, json_encode(['mail' => ['ok' => true, 'meldung' => '', 'seit' => 0, 'zeit' => time()]]));
    check(!array_filter($o->core(), fn($i) => str_starts_with($i['title'], 'Versand von E-Mail')), 'nach Erfolg kein Punkt');
}

// Eigenes SMS-Gerät (Handy mit App oder USB-Stick): Formular, Auftrag, Stand, Störung und Suche nach dem richtigen Weg (Wunsch des Nutzers 24.12.2026).
function test_sms_geraet(): void {
    [$env, $c] = con_env();
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    (new \Praxisherz\Core\PraxisInternet($env->db))->speichern(['homepage' => 'https://praxis.example.org', 'impressum' => '', 'datenschutz' => '', 'termin' => '']);
    $p = $b->get('/verwaltung/verbindungen?v=sms')->body;
    check(str_contains($p, 'id="sms-seven" open') && str_contains($p, 'name="aktion" value="sms-geraet"') && str_contains($p, 'nutzen Sie unsere Homepage https://praxis.example.org'), 'Formular mit Vorschlag für die Antwort');
    check(str_contains($p, 'value="anliegen" disabled') && !str_contains($p, 'value="testsms"') && !$c->status()['sms_bereit'], 'ohne Modul Telefon kein Anliegen, ohne Weg keine Test-SMS');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'sms-geraet', 'art' => 'handy', 'adresse' => '192.0.2.20:8080', 'nutzer' => 'sms', 'passwort' => 'geheim', 'sim' => '1', 'stick_passwort' => 'stickgeheim', 'an' => '1', 'je_stunde' => '20', 'je_tag' => '100', 'empfang' => 'antwort', 'antwort' => "Nicht\ngelesen"]);
    check($r->status === 303 && str_contains((string)$r->header('Location'), 'v=sms'), 'zurück zu SMS');
    check(req_v($env) === ['action' => 'sms-geraet', 'daten' => ['art' => 'handy', 'adresse' => '192.0.2.20:8080', 'nutzer' => 'sms', 'passwort' => 'geheim', 'sim' => '1', 'stick_passwort' => 'stickgeheim', 'je_stunde' => '20', 'je_tag' => '100', 'empfang' => 'antwort',
        'antwort' => "Nicht\ngelesen", 'an' => true, 'ersatz' => false]], 'Auftrag des Geräts');

    $g = ['art' => 'handy', 'adresse' => '192.0.2.20', 'port' => 8080, 'nutzer' => 'sms', 'passwort_gesetzt' => true, 'sim' => 0, 'an' => true, 'ersatz' => true, 'empfang' => 'aus', 'antwort' => '', 'je_stunde' => 20, 'je_tag' => 100];
    [$env, $c] = con_env(['sms_geraet' => $g, 'sms_bereit' => true, 'sms' => ['anbieter' => 'seven', 'absender' => '', 'schluessel_gesetzt' => true]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $stand = fn(array $d) => file_put_contents($env->dir . '/geraet.json', json_encode($d + ['ok' => true, 'meldung' => '', 'seit' => 0, 'akku' => 80, 'laedt' => true]));
    $stand([]);
    $p = $b->get('/verwaltung/verbindungen?v=sms')->body;
    check(str_contains($p, 'das eigene Handy (Ersatz: seven.io)') && str_contains($p, 'Akku 80 %, lädt') && str_contains($p, 'value="testsms"') && str_contains($p, 'value="192.0.2.20:8080"'), 'Seite mit Handy');
    check($c->versandFehler() === [], 'keine Störung');
    $stand(['ok' => false, 'meldung' => 'Das Handy ist nicht erreichbar.', 'seit' => time() - 60]);
    check($c->versandFehler() === [], 'kurzer Aussetzer ist keine Störung');
    $stand(['ok' => false, 'meldung' => 'Das Handy ist nicht erreichbar.', 'seit' => time() - 700]);
    check(str_contains($b->get('/verwaltung/verbindungen?v=sms')->body, 'Eigenes SMS-Gerät (seit ') && str_contains($b->get('/verwaltung/verbindungen')->body, 'fehler"><a class="verb-ziel" href="/verwaltung/verbindungen?v=sms"'), 'Störung rot, auch mit Ersatz');
    $o = new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, $c);
    check((bool)array_filter($o->core(), fn($i) => str_contains($i['title'], 'eigenes SMS-Gerät gestört') && $i['link'] === '/verwaltung/verbindungen?v=sms'), 'Punkt im Überblick');
    $stand(['akku' => 9, 'laedt' => false]);
    check(str_contains($c->versandFehler()['geraet']['meldung'], '9 %'), 'Akku fast leer');
    check(\Praxisherz\Core\Avv::bedarf(['sms_geraet' => $g])['sms']['noetig'] === false && \Praxisherz\Core\Avv::bedarf(['sms_geraet' => $g, 'sms' => ['x' => 1]])['sms']['noetig'], 'AVV nur für seven.io');
    [$env, $c] = con_env(['sms_geraet' => ['art' => 'stick', 'an' => true, 'ersatz' => false, 'empfang' => 'anliegen', 'passwort_gesetzt' => true], 'sms_bereit' => true, 'sms_stick' => ['zustand' => 'laeuft']]);
    file_put_contents($env->dir . '/geraet.json', json_encode(['ok' => true, 'netz' => 'Netz<b>', 'signal' => 60]));
    file_put_contents(Connections::$smsDienst, json_encode(['liste' => [['von' => 'Anbieter', 'text' => 'Tarif <script>', 'zeit' => time()]]]));
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $r = $b->get('/verwaltung/verbindungen?v=sms');
    check($r->header('Refresh') === '5' && str_contains($r->body, 'Tarif &lt;script&gt;') && str_contains($r->body, 'Netz&lt;b&gt;') && str_contains($r->body, 'name="aktion" value="sms-stick"'), 'Stick: Einrichten, Netz, SMS des Anbieters');
    check(str_contains($r->body, 'Huawei E3372-325 oder Quectel EC25') && preg_match('/name="stick_passwort"[^>]*placeholder="gespeichert/', $r->body) === 1 && !preg_match('/name="passwort"[^>]*placeholder="gespeichert/', $r->body), 'Stick: beide Sticks, Passwort nur beim Stick');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'entfernen', 'was' => 'sms-geraet']);
    check(req_v($env) === ['action' => 'sms-geraet', 'loeschen' => true], 'Entfernen');
}

function test_letterxpress(): void {
    [$env, $c] = con_env(['letterxpress' => ['username' => 'praxis-test', 'modus' => 'live', 'schluessel_gesetzt' => true]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $page = verb_alle($b);
    check(str_contains($page, 'Letterxpress (Briefversand)') && str_contains($page, 'value="praxis-test"') && str_contains($page, 'gespeichert – leer lassen') && str_contains($page, 'Zugang prüfen')
        && str_contains($page, '<option value="live" selected>'), 'Letterxpress-Abschnitt unvollständig');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'letterxpress', 'username' => ' praxis-test ', 'api_key' => ' lxp-1 ', 'modus' => 'live']);
    check($r->status === 303 && req_v($env) === ['action' => 'letterxpress', 'daten' => ['username' => 'praxis-test', 'api_key' => 'lxp-1', 'modus' => 'live']], 'Speicher-Anfrage falsch');
    check(str_contains($page, 'Guthaben noch nicht abgefragt') && str_contains($page, 'Guthaben abfragen') && str_contains($page, '<span class="tag ok">Live</span>'), 'Guthaben-Knopf oder Live-Schild fehlt');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'guthaben']);
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'guthaben', 'id' => ''], 'Guthaben-Anfrage falsch');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'letterxpress']);
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'letterxpress', 'id' => ''], 'Prüf-Anfrage falsch');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'entfernen', 'was' => 'letterxpress']);
    check(req_v($env) === ['action' => 'letterxpress', 'loeschen' => true], 'Entfernen-Anfrage falsch');
    [$env2, $c2] = con_env(['letterxpress' => ['username' => 'praxis-test', 'modus' => 'test', 'schluessel_gesetzt' => true], 'guthaben' => ['letterxpress' => ['wert' => 12.5, 'zeit' => time()]]]);
    [$b2] = admin_browser($env2);
    $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
    $page2 = verb_alle($b2);
    check(str_contains($page2, '<strong>12,50 €</strong>') && str_contains($page2, '(abgefragt ') && str_contains($page2, '<span class="tag warn">Testbetrieb</span>'), 'Guthaben mit Zeit oder gelbes Testbetrieb-Schild fehlt');
}

function test_uebersetzung(): void {
    [$env, $c] = con_env(['uebersetzung' => ['anbieter' => 'deepl', 'gratis' => true, 'schluessel_gesetzt' => true]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $page = verb_alle($b);
    check(str_contains($page, 'Übersetzung (DeepL)') && str_contains($page, 'DeepL API Free') && str_contains($page, 'gespeichert – leer lassen') && str_contains($page, 'Schlüssel prüfen'), 'DeepL-Abschnitt unvollständig');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'uebersetzung', 'api_key' => ' 0000-beispiel:fx ']);
    check($r->status === 303 && req_v($env) === ['action' => 'uebersetzung', 'daten' => ['api_key' => '0000-beispiel:fx']], 'DeepL: Speicher-Anfrage falsch');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'uebersetzung']);
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'uebersetzung', 'id' => ''], 'DeepL: Prüf-Anfrage falsch');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'entfernen', 'was' => 'uebersetzung']);
    check(req_v($env) === ['action' => 'uebersetzung', 'loeschen' => true], 'DeepL: Entfernen-Anfrage falsch');
}

function test_ki_anbieter(): void {
    // Empfehlungen je Aufgabe der Modulhilfe = Vorschläge der Seite KI-Anbieter
    check(PraxisherzModul::KI_VORSCHLAEGE['text'] === array_merge(array_keys(\Praxisherz\Core\KiSeite::IONOS_TEXT), array_keys(\Praxisherz\Core\KiSeite::STACKIT_TEXT)) && PraxisherzModul::KI_VORSCHLAEGE['ton'] === array_keys(\Praxisherz\Core\KiSeite::IONOS_TON), 'Vorschläge ungleich KiSeite');
    foreach (PraxisherzModul::KI_EMPFEHLUNG as $art => $liste)
        foreach ($liste as $aufgabe => $m)
            check(in_array($m, PraxisherzModul::KI_VORSCHLAEGE[$aufgabe === 'ton' ? 'ton' : 'text'], true), 'Empfehlung nicht in den Vorschlägen: ' . $art . '/' . $aufgabe);
    check(PraxisherzModul::kiModell('', ['art' => 'stackit'], 'lang') === 'openai/gpt-oss-120b' && PraxisherzModul::kiModell('', ['art' => 'stackit'], 'ton') === ''
        && PraxisherzModul::kiModell('', ['art' => 'noirdoc'], 'kurz') === '', 'kiModell STACKIT/noirdoc');
    check(PraxisherzModul::kiModell('', ['art' => 'ionos'], 'lang') === 'meta-llama/Llama-3.3-70B-Instruct' && PraxisherzModul::kiModell('eigenes', ['art' => 'ionos'], 'lang') === 'eigenes'
        && PraxisherzModul::kiModell('', ['art' => 'lokal'], 'lang') === '' && PraxisherzModul::kiModell('', null, 'kurz') === '', 'kiModell');
    check(str_contains(PraxisherzModul::kiVorschlagsliste('x', 'ton'), '<datalist id="x"><option value="openai/whisper-large-v3">'), 'Vorschlagsliste');
    [$env, $c] = con_env(['ki' => ['anbieter' => [
        ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'url' => 'http://192.0.2.20:11434/v1', 'ziel' => 'http://192.0.2.20:11434/v1', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bestaetigt' => null, 'schluessel_gesetzt' => false],
        ['id' => '0a0a0a0a', 'name' => 'Extern <b>', 'art' => 'openai', 'url' => '', 'ziel' => 'https://api.openai.com/v1', 'extern' => true, 'modell' => 'gpt-4.1', 'modell_ton' => '', 'bestaetigt' => ['von' => 'admin', 'name' => 'Erika Beispiel', 'zeit' => time(), 'ziel' => 'https://api.openai.com/v1'], 'schluessel_gesetzt' => true]],
        'vorrang' => []],
        'nutzung' => [['modul' => 'telefon', 'name' => 'Telefon', 'verbindung' => 'ki', 'zweck' => 'Anliegen zusammenfassen', 'pflicht' => false],
            ['modul' => 'dokumente', 'name' => 'Dokumente', 'verbindung' => 'ki', 'zweck' => 'Dokumente erfassen', 'pflicht' => false]]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $seite = $b->get('/verwaltung/verbindungen?v=ki')->body;
    check(str_contains($seite, 'KI-Anbieter') && str_contains($seite, 'KI-Server') && str_contains($seite, 'Extern &lt;b&gt;') && !str_contains($seite, 'Extern <b>'), 'KI-Anbieter fehlen oder sind nicht maskiert');
    check(str_contains($seite, 'Erika Beispiel') && str_contains($seite, 'An die erste Stelle') && str_contains($seite, 'Dokumente'), 'Bestätigung oder Reihenfolge fehlt');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => ' Praxis-KI ', 'art' => 'lokal', 'url' => 'http://192.0.2.21:8000/v1', 'modell' => 'modell-a', 'schluessel' => ' geheim-beispiel ']);
    $a = req_v($env);
    check($r->status === 303 && $a['action'] === 'ki' && $a['daten']['name'] === 'Praxis-KI' && $a['daten']['schluessel'] === 'geheim-beispiel' && $a['daten']['datenschutz'] === false && $a['wer']['login'] !== '', 'KI: Speicher-Anfrage falsch: ' . json_encode($a));
    check(str_contains($seite, 'name="zeiten" value="praxis"') && str_contains($seite, 'name="vorlauf"') && str_contains($seite, 'name="wol"'), 'Felder „Nur zu den Praxiszeiten“ fehlen');
    // Ersatz bei Ausfall (22.12.2026)
    $ki = ['aktion' => 'ki', 'id' => '0a0a0a0a', 'name' => 'Extern', 'art' => 'openai', 'modell' => 'gpt-4.1', 'datenschutz' => '1'];
    $b->post('/verwaltung/verbindungen', $ki + ['ersatz' => 'a1b2c3d4', 'ersatz_nach' => '15']);
    $a = req_v($env);
    check($a['daten']['ersatz'] === 'a1b2c3d4' && $a['daten']['ersatz_nach'] === '15', 'KI: Ersatz geht an die Basis: ' . json_encode($a['daten']));
    foreach ([['ersatz' => '0a0a0a0a', 'ersatz_nach' => '5'], ['ersatz' => 'a1b2c3d4', 'ersatz_nach' => '7'], ['ersatz' => 'xyz', 'ersatz_nach' => '5']] as $falsch)
        check($b->post('/verwaltung/verbindungen', $ki + $falsch)->status !== 303, 'KI: ungültiger Ersatz angenommen');
    // Eigener Server nur zu den Praxiszeiten (17.12.2026): Felder gehen an ki.py, ohne Wahl nicht
    check(!isset($a['daten']['zeiten']), 'zeiten ohne Wahl gesetzt');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'Keller', 'art' => 'lokal', 'url' => 'http://192.0.2.21:8000/v1', 'modell' => 'modell-a', 'zeiten' => 'praxis', 'vorlauf' => '45', 'wol' => 'AA:BB:CC:DD:EE:01']);
    $a = req_v($env);
    check(($a['daten']['zeiten'] ?? '') === 'praxis' && $a['daten']['vorlauf'] === '45' && $a['daten']['wol'] === 'AA:BB:CC:DD:EE:01', 'KI: Praxiszeiten nicht übergeben: ' . json_encode($a));
    check(!isset($a['daten']['denken']), 'Denkmodus ohne Haken gesetzt');
    // MAC-Adresse auch bei „Immer“ (21.12.2026)
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'Keller', 'art' => 'lokal', 'url' => 'http://192.0.2.21:8000/v1', 'modell' => 'modell-a', 'zeiten' => '', 'wol' => 'AA:BB:CC:DD:EE:01']);
    $a = req_v($env);
    check(!isset($a['daten']['zeiten']) && ($a['daten']['wol'] ?? '') === 'AA:BB:CC:DD:EE:01', 'KI: MAC bei „Immer“ nicht übergeben: ' . json_encode($a));
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'Gründlich', 'art' => 'lokal', 'url' => 'http://192.0.2.21:8000/v1', 'modell' => 'modell-a', 'denken' => '1']);
    check((req_v($env)['daten']['denken'] ?? null) === true, 'Denkmodus nicht übergeben');
    check(str_contains($seite, 'name="denken"'), 'Haken Denkmodus fehlt');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'id' => '0a0a0a0a', 'name' => 'Extern', 'art' => 'openai', 'modell' => 'gpt-4.1', 'datenschutz' => '1']);
    $a = req_v($env);
    check($a['daten']['id'] === '0a0a0a0a' && $a['daten']['datenschutz'] === true && $a['daten']['schluessel'] === '', 'KI: Bestätigung wird nicht übergeben');
    // IONOS: leere Modellfelder bekommen die vorgeschlagenen Vorgaben, eigene Angaben bleiben.
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'IONOS', 'art' => 'ionos', 'modell' => '', 'datenschutz' => '1']);
    $a = req_v($env);
    check($a['daten']['modell'] === 'mistralai/Mistral-Small-24B-Instruct' && $a['daten']['modell_ton'] === 'openai/whisper-large-v3', 'KI: IONOS-Vorgaben fehlen: ' . json_encode($a['daten']));
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'IONOS', 'art' => 'ionos', 'modell' => 'Qwen/Qwen3.5-397B-A17B', 'modell_ton' => '', 'datenschutz' => '1']);
    check(req_v($env)['daten']['modell'] === 'Qwen/Qwen3.5-397B-A17B', 'KI: eigenes IONOS-Modell überschrieben');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'STACKIT', 'art' => 'stackit', 'modell' => '', 'datenschutz' => '1']);
    $a = req_v($env);
    check($a['daten']['art'] === 'stackit' && $a['daten']['modell'] === 'cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic' && $a['daten']['modell_ton'] === '', 'KI: STACKIT-Vorgaben falsch: ' . json_encode($a['daten']));
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'noirdoc', 'art' => 'noirdoc', 'modell' => 'modell-beispiel', 'datenschutz' => '1']);
    $a = req_v($env);
    check($a['daten']['art'] === 'noirdoc' && $a['daten']['modell'] === 'modell-beispiel' && $a['daten']['modell_ton'] === '', 'KI: noirdoc falsch: ' . json_encode($a['daten']));
    $seite = $b->get('/verwaltung/verbindungen?v=ki&neu=1')->body . $b->get('/verwaltung/verbindungen?v=ki')->body;
    check(str_contains($seite, 'datalist id="ki-ionos-text"') && str_contains($seite, 'datalist id="ki-stackit-text"') && str_contains($seite, 'value="noirdoc"') && str_contains($seite, 'value="meta-llama/Llama-3.3-70B-Instruct"') && str_contains($seite, 'value="openai/whisper-large-v3"'), 'KI: Vorschlagsliste der IONOS-Modelle fehlt');
    foreach ([['art' => 'fremd', 'modell' => 'x'], ['art' => 'lokal', 'modell' => ''], ['art' => 'lokal', 'modell' => 'x', 'id' => '../x']] as $falsch) {
        $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ki', 'name' => 'X'] + $falsch);
        check($r->status === 422 && anfragen_v($env) === [], 'KI: falsche Angabe angenommen: ' . json_encode($falsch));
    }
    $b->post('/verwaltung/verbindungen', ['aktion' => 'pruefen', 'art' => 'ki', 'id' => 'a1b2c3d4']);
    check(req_v($env) === ['action' => 'pruefen', 'art' => 'ki', 'id' => 'a1b2c3d4'], 'KI: Prüf-Anfrage falsch');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-vorrang', 'modul' => 'dokumente']);
    check(req_v($env) === ['action' => 'ki-vorrang', 'module' => ['dokumente', 'telefon']], 'KI: Reihenfolge-Anfrage falsch');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-vorrang', 'modul' => 'kasse']);
    check($r->status === 422 && anfragen_v($env) === [], 'KI: fremdes Modul in der Reihenfolge');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-entfernen', 'id' => '0a0a0a0a']);
    check(req_v($env) === ['action' => 'ki-entfernen', 'id' => '0a0a0a0a'], 'KI: Entfernen-Anfrage falsch');
}

function test_virenschutz(): void {
    // Virenschutz (ClamAV) aus der Weboberfläche: Einrichtung → Sicherheit → Virenschutz, ein Knopf legt den Auftrag ab
    [$env, $c] = con_env([]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $page = $b->get('/verwaltung/sicherheit?bereich=viren')->body;
    check(str_contains($page, 'nicht eingerichtet') && str_contains($page, '>Virenschutz einrichten</button>') && str_contains($page, 'name="aktion" value="virenschutz"') && !str_contains($page, 'Virenschutz entfernen'), 'Virenschutz: Knopf zum Einrichten');
    check(str_contains($b->get('/verwaltung/sicherheit')->body, '/verwaltung/sicherheit?bereich=viren'), 'Reiter Virenschutz');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'virenschutz', 'zurueck' => 'viren']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/sicherheit?bereich=viren' && req_v($env) === ['action' => 'virenschutz', 'daten' => ['entfernen' => false]], 'Auftrag zum Einrichten');
    [$env2, $c2] = con_env(['virenschutz' => ['zustand' => 'laeuft_einrichtung', 'meldung' => '', 'zeit' => time(), 'signaturen' => 0]]);
    [$b2] = admin_browser($env2);
    $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
    $r = $b2->get('/verwaltung/sicherheit?bereich=viren');
    check(str_contains($r->body, 'wird eingerichtet') && !str_contains($r->body, '<button class="primary"') && str_contains((string)$r->header('Refresh'), 'bereich=viren'), 'während der Einrichtung lädt die Seite von selbst neu');
    [$env3, $c3] = con_env(['virenschutz' => ['zustand' => 'bereit', 'meldung' => '', 'zeit' => time(), 'signaturen' => time() - 5 * 86400]]);
    [$b3] = admin_browser($env3);
    $b3->web = fn() => $b3->defaultWeb(null, null, $c3);
    $page = $b3->get('/verwaltung/sicherheit?bereich=viren')->body;
    check(str_contains($page, '✓ eingerichtet') && str_contains($page, 'älter als drei Tage') && str_contains($page, 'data-loeschen="Virenschutz entfernen?"'), 'eingerichtet: Alter der Signaturen, Entfernen mit Rückfrage');
    $b3->post('/verwaltung/verbindungen', ['aktion' => 'virenschutz-weg', 'zurueck' => 'viren']);
    check(req_v($env3) === ['action' => 'virenschutz', 'daten' => ['entfernen' => true]], 'Auftrag zum Entfernen');
    [$env4, $c4] = con_env(['virenschutz' => ['zustand' => 'fehler', 'meldung' => 'apt-get scheiterte: kein Netz', 'zeit' => time(), 'signaturen' => 0]]);
    [$b4] = admin_browser($env4);
    $b4->web = fn() => $b4->defaultWeb(null, null, $c4);
    $page = $b4->get('/verwaltung/sicherheit?bereich=viren')->body;
    check(str_contains($page, 'apt-get scheiterte: kein Netz') && str_contains($page, '>Virenschutz einrichten</button>'), 'Fehler mit Grund, neuer Versuch möglich');
}

function test_uebersetzung_lokal(): void {
    $auswahl = ['tr' => 'Türkisch', 'ar' => 'Arabisch', 'ru' => 'Russisch'];
    [$env, $c] = con_env(['uebersetzung_lokal' => ['zustand' => 'aus', 'meldung' => '', 'sprachen' => [], 'sprachen_neu' => [], 'auswahl' => $auswahl]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $page = $b->get('/verwaltung/verbindungen?v=lokal')->body;
    check(str_contains($page, 'Übersetzung auf diesem Server') && str_contains($page, 'value="tr"') && str_contains($page, '>Einrichten</button>') && !str_contains($page, 'Deinstallieren</button>'), 'Abschnitt lokale Übersetzung');
    check(str_contains($b->get('/verwaltung/verbindungen')->body, '?v=lokal'), 'Kachel lokale Übersetzung');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'uebersetzung-lokal', 'sprachen' => ['tr', 'ar', '../x']]);
    check($r->status === 303 && req_v($env) === ['action' => 'uebersetzung_lokal', 'daten' => ['sprachen' => ['tr', 'ar']]], 'Einrichten-Anfrage');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'uebersetzung-lokal-weg']);
    check(req_v($env) === ['action' => 'uebersetzung_lokal', 'daten' => ['entfernen' => true]], 'Entfernen-Anfrage');
    [$env2, $c2] = con_env(['uebersetzung_lokal' => ['zustand' => 'bereit', 'meldung' => '', 'sprachen' => ['de', 'en', 'tr'], 'sprachen_neu' => [], 'auswahl' => $auswahl]]);
    [$b2] = admin_browser($env2);
    $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
    $page = $b2->get('/verwaltung/verbindungen?v=lokal')->body;
    check(str_contains($page, 'Bereit. Sprachen: Türkisch') && str_contains($page, 'value="tr" checked') && str_contains($page, 'Sprachen übernehmen') && str_contains($page, 'Deinstallieren</button>'), 'bereit');
    foreach (['laeuft_einrichtung' => true, 'fehler' => true, 'wird_entfernt' => false] as $zustand => $knopf) {
        [$env3, $c3] = con_env(['uebersetzung_lokal' => ['zustand' => $zustand, 'meldung' => 'runuser fehlt', 'sprachen' => [], 'sprachen_neu' => ['de', 'en'], 'auswahl' => $auswahl]]);
        [$b3] = admin_browser($env3);
        $b3->web = fn() => $b3->defaultWeb(null, null, $c3);
        check(str_contains($b3->get('/verwaltung/verbindungen?v=lokal')->body, 'Deinstallieren</button>') === $knopf, "Deinstallieren bei $zustand");
    }
}

function test_gmail(): void {
    [$env, $c] = con_env([]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'gmail-start', 'client_id' => 'kurz', 'absender' => 'praxis@gmail.example']);
    check($r->status === 422, 'Ungültige Client-ID angenommen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'gmail-start', 'client_id' => '1234567890-abc.apps.googleusercontent.com', 'absender' => 'praxis@gmail.example']);
    $page = verb_alle($b);
    check(preg_match('#href="(https://accounts\.google\.com/o/oauth2/v2/auth\?[^"]+)"#', $page, $m) === 1, 'Anmelde-Link fehlt');
    $url = html_entity_decode($m[1]);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
    check($q['scope'] === 'https://www.googleapis.com/auth/gmail.send' && $q['redirect_uri'] === 'http://localhost' && $q['access_type'] === 'offline' && strlen($q['state']) === 32, 'Anmelde-Adresse falsch');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'gmail', 'client_secret' => 'GOCSPX-geheim', 'adresse' => 'http://localhost/?state=falsch&code=4/abc']);
    check($r->status === 422 && anfragen_v($env) === [], 'Falscher Zustandswert angenommen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'gmail', 'client_secret' => 'GOCSPX-geheim', 'adresse' => 'http://localhost/?state=' . $q['state'] . '&code=4%2Fabc&scope=x']);
    check($r->status === 303 && req_v($env) === ['action' => 'gmail', 'daten' => ['client_id' => '1234567890-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-geheim', 'absender' => 'praxis@gmail.example', 'code' => '4/abc']], 'Gmail-Anfrage falsch');
    check(!str_contains(verb_alle($b), 'accounts.google.com'), 'Anmeldung nach Abschluss noch offen');
    [$env2, $c2] = con_env(['mail' => ['art' => 'gmail', 'client_id' => '1234567890-abc.apps.googleusercontent.com', 'absender' => 'praxis@gmail.example', 'secret_gesetzt' => true, 'verbunden' => true]]);
    [$b2] = admin_browser($env2);
    $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
    $page2 = verb_alle($b2);
    check(str_contains($page2, 'status-ok">Mit Google verbunden: praxis@gmail.example') && str_contains($page2, 'Gmail-Konto zum Senden verbinden <span class="tag ok">✓ eingerichtet</span>') && str_contains($page2, 'Erneut einrichten oder anderes Konto verbinden') && !str_contains($page2, 'GOCSPX'), 'Gmail-Status falsch');
}

function test_testnachricht(): void {
    [$env, $c] = con_env(['mail' => ['host' => 'smtp.example.org', 'port' => 587, 'sicherheit' => 'starttls', 'benutzer' => 'p@example.org', 'absender' => 'p@example.org', 'passwort_gesetzt' => true]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    check(str_contains(verb_alle($b), 'Testnachricht senden'), 'Testnachricht fehlt');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'testmail', 'an' => 'it@example.org']);
    check($r->status === 303 && req_v($env) === ['action' => 'pruefen', 'art' => 'testmail', 'an' => 'it@example.org'], 'Testnachricht-Anfrage');
    $page = $b->post('/verwaltung/verbindungen', ['aktion' => 'testmail', 'an' => 'kein-mail']);
    check(str_contains($page->body, 'gültige Empfängeradresse'), 'ungültiger Empfänger');
}

function test_praxislogo(): void {
    [$env, $c] = con_env();
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $seite = $b->get('/verwaltung/praxis')->body;
    check(str_contains($seite, 'Praxislogo für Briefkopf') && str_contains($seite, 'data-logo-datei') && !str_contains($seite, 'Logo entfernen'), 'Karte Praxislogo fehlt');
    $bild = imagecreatetruecolor(40, 20);
    ob_start(); imagepng($bild); $png = (string)ob_get_clean();
    foreach ([['typ' => 'png', 'daten' => base64_encode('kein Bild')], ['typ' => 'jpeg', 'daten' => base64_encode($png)], ['typ' => 'gif', 'daten' => base64_encode($png)], ['typ' => 'png', 'daten' => '%%%']] as $falsch) {
        $r = $b->post('/verwaltung/praxis', ['aktion' => 'logo'] + $falsch);
        check($r->status === 422 && anfragen_v($env) === [], 'falsches Logo angenommen: ' . $falsch['typ']);
    }
    $r = $b->post('/verwaltung/praxis', ['aktion' => 'logo', 'typ' => 'png', 'daten' => base64_encode($png)]);
    check($r->status === 200 && req_v($env) === ['action' => 'briefkopf', 'daten' => ['typ' => 'png', 'daten' => base64_encode($png)]], 'Logo-Anfrage');
    $seite = $b->get('/verwaltung/praxis')->body;
    check(str_contains($seite, 'src="data:image/png;base64,' . base64_encode($png) . '"') && str_contains($seite, 'Logo entfernen'), 'Logo wird nicht gezeigt');
    $r = $b->post('/verwaltung/praxis', ['aktion' => 'logo-entfernen']);
    check($r->status === 200 && req_v($env) === ['action' => 'briefkopf', 'daten' => ['entfernen' => true]] && !str_contains($b->get('/verwaltung/praxis')->body, 'praxis-logo'), 'Logo entfernen');
}

function test_monatsgrenzen(): void {
    [$env, $c] = con_env(['grenzen' => ['sms' => 10, 'briefe' => 5, 'ki' => 0, 'warnung' => 80, 'mail' => 'leitung@example.org']]);
    Connections::$kiStand = $env->dir . '/ki/stand.json'; @mkdir($env->dir . '/ki');
    file_put_contents($env->dir . '/monat.json', json_encode(['monat' => date('Y-m'), 'sms' => 10]));      // neben nachrichten-stand.json
    file_put_contents($env->dir . '/ki/monat.json', json_encode(['monat' => date('Y-m'), 'anzahl' => 7]));
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $seite = $b->get('/verwaltung/verbindungen?v=grenzen')->body;
    check(str_contains($seite, 'Monatsgrenzen') && str_contains($seite, 'SMS der Module: 10 von 10') && str_contains($seite, 'Grenze erreicht') && str_contains($seite, 'KI-Anfragen: 7 (ohne Grenze)')
        && str_contains($seite, 'value="leitung@example.org"'), 'Seite Monatsgrenzen');
    check(str_contains($b->get('/verwaltung/verbindungen')->body, 'verbindungen?v=grenzen'), 'Kachel Monatsgrenzen fehlt');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'grenzen', 'sms' => 'x', 'briefe' => '', 'ki' => '', 'warnung' => '80', 'mail' => '']);
    check($r->status === 422 && anfragen_v($env) === [], 'ungültige Grenze angenommen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'grenzen', 'sms' => '100', 'briefe' => '', 'ki' => '500', 'warnung' => '30', 'mail' => '']);
    check($r->status === 422 && anfragen_v($env) === [], 'Warnung unter 50 % angenommen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'grenzen', 'sms' => '100', 'briefe' => '', 'ki' => '500', 'warnung' => '75', 'mail' => 'leitung@example.org']);
    check(req_v($env) === ['action' => 'grenzen', 'daten' => ['sms' => '100', 'briefe' => '', 'ki' => '500', 'warnung' => '75', 'mail' => 'leitung@example.org', 'guthaben_sms' => '', 'guthaben_briefe' => '']], 'Auftrag Monatsgrenzen');
}

function test_guthaben_schwelle(): void {
    // Wunsch des Nutzers 19.12.2026: Schwelle je Anbieter; darunter roter Hinweis bei der Verbindung, in der Kachel und auf der Startseite.
    [$env, $c] = con_env(['grenzen' => ['sms' => 0, 'briefe' => 0, 'ki' => 0, 'warnung' => 80, 'mail' => 'leitung@example.org', 'guthaben_sms' => 20, 'guthaben_briefe' => 50],
        'sms' => ['anbieter' => 'seven', 'absender' => 'Praxis', 'schluessel_gesetzt' => true], 'letterxpress' => ['username' => 'praxis', 'modus' => 'live', 'schluessel_gesetzt' => true],
        'guthaben' => ['sms' => ['wert' => 12.5, 'zeit' => time()], 'letterxpress' => ['wert' => 80.0, 'zeit' => time()]]]);
    check(array_keys($c->guthabenNiedrig()) === ['sms'] && $c->guthabenNiedrig()['sms']['schwelle'] === 20, 'niedriges Guthaben nicht erkannt');
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $s = $b->get('/verwaltung/verbindungen?v=sms')->body;
    check(str_contains($s, 'Guthaben bei seven.io: 12,50 € – unter der Schwelle von 20 €') && str_contains($s, 'href="/verwaltung/verbindungen?v=grenzen#guthaben"'), 'Hinweis bei der SMS-Verbindung fehlt');
    check(!str_contains($b->get('/verwaltung/verbindungen?v=letterxpress')->body, 'unter der Schwelle'), 'Letterxpress über der Schwelle gewarnt');
    $alle = $b->get('/verwaltung/verbindungen')->body;
    check(str_contains($alle, 'verb-kachel fehler" href="/verwaltung/verbindungen?v=sms"') || str_contains($alle, 'fehler"><a class="verb-ziel" href="/verwaltung/verbindungen?v=sms"'), 'Kachel SMS nicht rot');
    $g = $b->get('/verwaltung/verbindungen?v=grenzen')->body;
    check(str_contains($g, 'name="guthaben_sms" value="20"') && str_contains($g, 'name="guthaben_briefe" value="50"') && str_contains($g, 'einmal am Tag'), 'Felder der Schwellen fehlen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'grenzen', 'sms' => '', 'briefe' => '', 'ki' => '', 'warnung' => '80', 'mail' => '', 'guthaben_sms' => '-3', 'guthaben_briefe' => '']);
    check($r->status === 422 && anfragen_v($env) === [], 'ungültige Schwelle angenommen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'grenzen', 'sms' => '', 'briefe' => '', 'ki' => '', 'warnung' => '80', 'mail' => 'leitung@example.org', 'guthaben_sms' => '25', 'guthaben_briefe' => '40']);
    $auftrag = req_v($env)['daten'];
    check($auftrag['guthaben_sms'] === '25' && $auftrag['guthaben_briefe'] === '40', 'Auftrag ohne Schwellen');
}

function test_neuestes_ergebnis_zaehlt(): void {
    // Meldung des Nutzers 24.12.2026: Die Kachel blieb auf „Fehler“, obwohl die KI wieder ging.
    $ki = ['anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Rechner Text', 'art' => 'lokal', 'url' => 'http://192.0.2.30:11434/v1', 'extern' => false]], 'vorrang' => []];
    $lage = function (array $stand, array $tests, array $versand = []) use ($ki): array {
        [$env, $c] = con_env(['ki' => $ki, 'tests' => $tests]);
        Connections::$kiStand = $env->dir . '/ki/stand.json'; @mkdir($env->dir . '/ki');
        file_put_contents(Connections::$kiStand, json_encode($stand));
        file_put_contents(Connections::$nachrichtenStand, json_encode($versand));
        [$b] = admin_browser($env);
        $b->web = fn() => $b->defaultWeb(null, null, $c);
        return [preg_match('#verb-kachel[^"]* fehler"[^>]*>(<a class="verb-ziel")?[^>]*v=ki"#', str_replace(' href=', ' ', $b->get('/verwaltung/verbindungen')->body)) === 1, $b->get('/verwaltung/verbindungen?v=ki')->body, $c];
    };
    $jetzt = time();
    $schlecht = ['a1b2c3d4' => ['ok' => false, 'meldung' => 'Modell fehlt', 'seit' => $jetzt - 900, 'zeit' => $jetzt - 600]];
    [$rot, $s] = $lage($schlecht, []);
    check($rot && str_contains($s, 'Anfragen der Module scheitern'), 'Fehlschlag macht die Kachel nicht rot');
    [$rot, $s] = $lage($schlecht, ['ki:a1b2c3d4' => ['ok' => true, 'meldung' => 'antwortet', 'zeit' => $jetzt - 60]]);
    check(!$rot && !str_contains($s, 'Anfragen der Module scheitern') && str_contains($s, 'antwortet'), 'gelungene Prüfung löscht den Fehler nicht');
    [$rot] = $lage($schlecht, ['ki:a1b2c3d4' => ['ok' => true, 'meldung' => 'antwortet', 'zeit' => $jetzt - 700]]);
    check($rot, 'eine Prüfung vor dem Fehlschlag darf ihn nicht verdecken');
    // 25.12.2026: Kachel „Fehler“, auf der Seite war nichts zu sehen. Der Anbieter klappt auf und trägt die Marke.
    $alt = ['ki:a1b2c3d4' => ['ok' => false, 'meldung' => 'nicht erreichbar', 'zeit' => $jetzt - 700]];
    [$rot, $s] = $lage([], $alt);
    check($rot && preg_match('#<details class="fold" open><summary><h3>KI-Rechner Text <span class="tag err">Fehler</span>#', $s) === 1, 'gescheiterte Prüfung ist sichtbar');
    // Planmäßig aus (heute zu oder nach Praxisende): kein Fehler, weder an der Kachel noch beim Anbieter; läuft er oder müsste er laufen, bleibt es einer
    $ki['anbieter'][0]['zeiten'] = 'praxis';
    $mit = function (array $r) use (&$ki, &$alt): array {
        [$env, $c] = con_env(['ki' => $ki, 'tests' => $alt]);
        Connections::$kiStand = $env->dir . '/ki/stand.json'; Connections::$kiRechner = $env->dir . '/ki/rechner.json'; @mkdir($env->dir . '/ki');
        file_put_contents(Connections::$kiStand, '{}');
        file_put_contents(Connections::$kiRechner, json_encode(['rechner' => ['192.0.2.30' => $r + ['anbieter' => ['KI-Rechner Text'], 'mac' => 'aa:bb:cc:dd:ee:01']]]));
        [$b] = admin_browser($env);
        $b->web = fn() => $b->defaultWeb(null, null, $c);
        return [preg_match('#verb-kachel[^"]* fehler"[^>]*>(<a class="verb-ziel")?[^>]*v=ki"#', str_replace(' href=', ' ', $b->get('/verwaltung/verbindungen')->body)) === 1, $b->get('/verwaltung/verbindungen?v=ki')->body];
    };
    foreach ([[['an' => false, 'heute_an' => null, 'heute_aus' => null], false], [['an' => false, 'heute_an' => $jetzt - 9000, 'heute_aus' => $jetzt - 10], false],
        [['an' => false, 'heute_an' => $jetzt - 9000, 'heute_aus' => $jetzt + 900], true], [['an' => true, 'heute_an' => null, 'heute_aus' => null], true]] as [$r, $soll]) {
        [$rot, $s] = $mit($r);
        check($rot === $soll && str_contains($s, 'gerade planmäßig aus') === !$soll, 'KI-Rechner ' . json_encode($r));
    }
    // Herunterfahren gescheitert: Hinweis am Rechner, die Verbindung ist deshalb nicht gestört
    $alt = [];
    [$rot, $s] = $mit(['an' => true, 'letzte' => ['zeit' => $jetzt, 'was' => 'automatisch aus', 'ok' => false, 'meldung' => 'Permission denied']]);
    check(!$rot && str_contains($s, 'Herunterfahren hat nicht geklappt. Permission denied'), 'Herunterfahren ist kein Fehler der Verbindung');
    $gut = ['a1b2c3d4' => ['ok' => true, 'meldung' => '', 'seit' => 0, 'zeit' => $jetzt - 60]];
    [$rot, $s] = $lage($gut, ['ki:a1b2c3d4' => ['ok' => false, 'meldung' => 'nicht <b>', 'zeit' => $jetzt - 600]]);
    check(!$rot && str_contains($s, 'klappt es wieder') && str_contains($s, 'nicht &lt;b&gt;'), 'alte gescheiterte Prüfung bleibt trotz laufender Aufträge rot');
    [$rot] = $lage($gut, ['ki:a1b2c3d4' => ['ok' => false, 'meldung' => 'x', 'zeit' => $jetzt]]);
    check($rot, 'neue gescheiterte Prüfung muss rot sein');
    $v = ['ok' => false, 'meldung' => 'x', 'seit' => 5, 'zeit' => $jetzt - 600];
    check(array_keys($lage([], ['sms' => ['ok' => true, 'zeit' => $jetzt]], ['mail' => $v, 'sms' => $v])[2]->versandFehler()) === ['mail'], 'SMS nach gelungener Prüfung');
    check($lage([], ['mail:abcdef12' => ['ok' => true, 'zeit' => $jetzt]], ['mail' => $v])[2]->versandFehler() === [], 'E-Mail nach gelungener Prüfung');
}

function test_ki_rechner(): void {
    // Karte je KI-Rechner (Entwurf B, 19.12.2026): Zustand aus dem KI-Dienst, Knöpfe, automatisch aus, Einrichtung mit dem öffentlichen Schlüssel.
    [$env, $c] = con_env(['ki' => ['anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Rechner Text', 'art' => 'lokal', 'url' => 'http://192.0.2.30:11434/v1', 'extern' => false]],
        'vorrang' => [], 'rechner' => ['192.0.2.30' => ['aus' => true]]]]);
    Connections::$kiRechner = $env->dir . '/ki/rechner.json'; @mkdir($env->dir . '/ki');
    $pub = 'ssh-ed25519 ' . str_repeat('A', 68) . ' praxisherz-ki';
    file_put_contents(Connections::$kiRechner, json_encode(['schluessel' => $pub, 'nutzer' => 'ph-aus', 'rechner' => ['192.0.2.30' => [
        'an' => true, 'wartend' => 2, 'anbieter' => ['KI-Rechner Text'], 'mac' => 'aa:bb:cc:dd:ee:01', 'aus' => true, 'heute_an' => mktime(7, 30), 'heute_aus' => mktime(18, 0),
        'letzte' => ['zeit' => time(), 'was' => 'aus', 'ok' => false, 'meldung' => 'Der Rechner kennt den Schlüssel <b> nicht']]]]));
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $seite = $b->get('/verwaltung/verbindungen?v=ki')->body;
    check(str_contains($seite, 'KI-Rechner 192.0.2.30') && str_contains($seite, 'läuft') && str_contains($seite, '2 Aufträge warten') && str_contains($seite, ', wenn leer'), 'Karte KI-Rechner');
    check(str_contains($seite, 'Schlüssel &lt;b&gt; nicht') && !str_contains($seite, 'Schlüssel <b> nicht'), 'Meldung nicht maskiert');
    check(str_contains($seite, 'restrict ' . $pub) && str_contains($seite, 'sudo useradd -m -s /bin/sh ph-aus') && str_contains($seite, 'name="aus" value="1" checked'), 'Einrichtung fehlt');
    check($b->get('/verwaltung/verbindungen?v=ki')->header('Refresh') === null, 'Ruhender Rechner: kein Neuladen');
    check(str_contains($seite, '>Einschalten</button>') && !str_contains($seite, 'Zum Einschalten fehlt'), 'Einschalten mit MAC-Adresse');
    $rs = json_decode((string)file_get_contents(Connections::$kiRechner), true);
    file_put_contents(Connections::$kiRechner, json_encode(['rechner' => ['192.0.2.30' => ['mac' => ''] + $rs['rechner']['192.0.2.30']]] + $rs));
    $ohne = $b->get('/verwaltung/verbindungen?v=ki')->body;
    check(!str_contains($ohne, '>Einschalten</button>') && str_contains($ohne, 'Zum Einschalten fehlt die MAC-Adresse. <a class="ziel" href="#ki-wol-a1b2c3d4">') && str_contains($ohne, ' id="ki-wol-a1b2c3d4"'), 'ohne MAC-Adresse: Weg zum Feld');
    $rs['rechner']['192.0.2.30']['lage'] = 'faehrt';
    file_put_contents(Connections::$kiRechner, json_encode($rs));
    $unterwegs = $b->get('/verwaltung/verbindungen?v=ki');
    check(str_contains($unterwegs->body, 'fährt herunter …') && $unterwegs->header('Refresh') === '5', 'Fährt herunter: Zustand sichtbar, Seite lädt neu');
    $rs['rechner']['192.0.2.30']['lage'] = 'startet';
    file_put_contents(Connections::$kiRechner, json_encode($rs));
    check(str_contains($b->get('/verwaltung/verbindungen?v=ki')->body, 'startet …'), 'Startet: Zustand sichtbar');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-rechner', 'host' => '192.0.2.30', 'aus' => '1']);
    check(req_v($env) === ['action' => 'ki-rechner', 'host' => '192.0.2.30', 'aus' => true], 'Auftrag automatisch aus');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-rechner-befehl', 'host' => '192.0.2.30', 'tun' => 'aus']);
    check(req_v($env) === ['action' => 'ki-rechner-befehl', 'host' => '192.0.2.30', 'tun' => 'aus'], 'Auftrag herunterfahren');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ki-rechner-befehl', 'host' => 'x;rm', 'tun' => 'aus']);
    check($r->status === 422 && anfragen_v($env) === [], 'ungültige Adresse angenommen');
    // Ohne gültigen Schlüssel keine Befehle zum Kopieren
    file_put_contents(Connections::$kiRechner, json_encode(['schluessel' => "ssh-ed25519 x' ; rm", 'rechner' => ['192.0.2.30' => ['an' => false]]]));
    $seite = $b->get('/verwaltung/verbindungen?v=ki')->body;
    check(str_contains($seite, 'wird gerade erzeugt') && !str_contains($seite, 'sudo useradd'), 'ungültiger Schlüssel angezeigt');
}

function test_avv(): void {
    // Bedarf: externe Dienste brauchen einen AVV, Geräte im eigenen Netz und Google-Öffnungszeiten nicht.
    $b = \Praxisherz\Core\Avv::bedarf(['mail' => ['art' => 'smtp', 'host' => '192.168.1.5'], 'sms' => ['absender' => 'Praxis'], 'google' => ['ort' => 'x'],
        'ki' => ['anbieter' => [['art' => 'lokal', 'url' => 'http://10.0.0.10:8080/v1'], ['art' => 'ionos', 'name' => 'IONOS']]],
        'ablage' => [['host' => 'nas.local'], ['host' => '10.0.0.4']]]);
    check(!$b['mail']['noetig'] && $b['sms']['noetig'] && !$b['google']['noetig'] && $b['ki']['noetig'] && $b['ki']['anbieter'] === 'IONOS' && !$b['ablage']['noetig']
        && !isset($b['letterxpress']), 'AVV-Bedarf');
    check(\Praxisherz\Core\Avv::bedarf(['ki' => ['anbieter' => [['art' => 'lokal', 'url' => 'http://ki.lan/v1']]]])['ki']['noetig'] === false, 'lokale KI braucht keinen AVV');
    check(\Praxisherz\Core\Avv::intern('192.168.0.2') && \Praxisherz\Core\Avv::intern('nas') && !\Praxisherz\Core\Avv::intern('smtp.example.org'), 'intern');

    [$env, $c] = con_env(['sms' => ['absender' => 'Praxis', 'schluessel_gesetzt' => true], 'google' => ['ort' => 'locations/1', 'titel' => 'Praxis Beispiel']]);
    [$br] = admin_browser($env);
    $br->web = fn() => $br->defaultWeb(null, null, $c);
    $p = $br->get('/verwaltung/verbindungen')->body;
    check(str_contains($p, 'class="card verb-kachel mit-avv"><a class="verb-ziel" href="/verwaltung/verbindungen?v=sms"') && str_contains($p, 'data-avv-hochladen="sms"')
        && str_contains($p, '<b>Vertrag (AVV) fehlt</b> <small>mit seven.io</small>') && str_contains($p, 'Vertrag (AVV) nicht nötig'), 'AVV-Leiste fehlt');
    // Google zeigt auf der Kachel seinen genauen Stand, nie „Fehler“, wenn nur der Standort fehlt
    $kachel = static fn(string $s): string => preg_match('#<strong>Google-Unternehmensprofil</strong></span><span class="muted">[^<]*</span>(<span class="tag[^>]*>[^<]*</span>)#', $s, $m) ? $m[1] : '';
    check($kachel($p) === '<span class="tag ok">✓ eingerichtet</span>', 'Google eingerichtet: ' . $kachel($p));
    $o = new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, $c, null, $env->config);
    $punkt = fn() => array_values(array_filter($o->core(), fn($i) => str_starts_with($i['title'], 'Verträge zur Auftragsverarbeitung')))[0] ?? null;
    check(($punkt()['state'] ?? '') === 'open' && str_contains($punkt()['hint'], 'SMS') && str_contains($punkt()['hint'], 'Netzwerkspeicher'), 'AVV offen im Überblick');

    // Ignorieren und Erledigt (ohne Datei)
    $br->post('/verwaltung/verbindungen', ['aktion' => 'avv-ignorieren', 'v' => 'ablage']);
    $r = $br->post('/verwaltung/verbindungen', ['aktion' => 'avv-erledigt', 'v' => 'sms']);
    check($r->status === 303 && str_contains($br->get('/verwaltung/verbindungen')->body, 'Als erledigt vermerkt.'), 'Erledigt ohne Rückmeldung');
    $p = $br->get('/verwaltung/verbindungen')->body;
    check(str_contains($p, 'Vertrag (AVV) erledigt') && str_contains($p, 'ohne Datei') && str_contains($p, 'Vertrag (AVV) ignoriert'), 'Stand der AVV');
    check(($punkt()['state'] ?? '') === 'done', 'AVV erledigt im Überblick');
    check($br->post('/verwaltung/verbindungen', ['aktion' => 'avv-erledigt', 'v' => 'fremd'])->status === 422, 'unbekannte Verbindung angenommen');

    // Hochladen in Teilen
    $pdf = '%PDF-1.4' . "\n" . str_repeat('A', 700000) . "\n%%EOF";
    $teil = fn(int $von, string $d, string $name = 'AVV seven.pdf') => $br->post('/verwaltung/verbindungen', ['aktion' => 'avv-teil', 'v' => 'sms', 'von' => (string)$von,
        'gesamt' => (string)strlen($pdf), 'name' => $name, 'daten' => rtrim(strtr(base64_encode($d), '+/', '-_'), '=')]);
    $r = $br->post('/verwaltung/verbindungen', ['aktion' => 'avv-teil', 'v' => 'sms', 'von' => '0', 'gesamt' => '20', 'name' => 'x.pdf', 'daten' => base64_encode('kein pdf, nur Text')]);
    check($r->status === 422 && str_contains($r->body, 'Bitte ein PDF'), 'kein PDF angenommen');
    $r = $teil(0, substr($pdf, 0, \Praxisherz\Core\Avv::TEIL));
    check($r->status === 200 && json_decode($r->body, true) === ['ok' => true, 'fertig' => false], 'erster Teil');
    check($teil(5, 'xyz')->status === 409, 'Lücke angenommen');
    $r = $teil(\Praxisherz\Core\Avv::TEIL, substr($pdf, \Praxisherz\Core\Avv::TEIL), '../böse<b>.pdf');
    check(json_decode($r->body, true) === ['ok' => true, 'fertig' => true], 'letzter Teil');
    check(is_file($env->dir . '/avv/sms.pdf') && (string)file_get_contents($env->dir . '/avv/sms.pdf') === $pdf && (fileperms($env->dir . '/avv/sms.pdf') & 0777) === 0600, 'PDF gespeichert');
    $p = $br->get('/verwaltung/verbindungen')->body;
    check(str_contains($p, 'Vertrag (AVV) hinterlegt') && str_contains($p, 'böse_b_.pdf') && !str_contains($p, '<b>.pdf') && str_contains($p, '/verwaltung/verbindungen/avv?v=sms'), 'hinterlegter AVV');
    $d = $br->get('/verwaltung/verbindungen/avv?v=sms');
    check($d->status === 200 && $d->body === $pdf, 'AVV ansehen');
    check($br->get('/verwaltung/verbindungen/avv?v=mail')->status === 404 && $br->get('/verwaltung/verbindungen/avv?v=../x')->status === 404, 'fremde Datei geliefert');
    check(str_contains($br->get('/verwaltung/verbindungen?v=sms')->body, 'avv-einzeln'), 'AVV in der geöffneten Verbindung');
    $br->post('/verwaltung/verbindungen', ['aktion' => 'avv-zuruecksetzen', 'v' => 'sms', 'zurueck' => 'einzeln']);
    check(!is_file($env->dir . '/avv/sms.pdf') && str_contains($br->get('/verwaltung/verbindungen')->body, 'data-avv-hochladen="sms"'), 'Zurücksetzen');

    // zuletzt: con_env legt jeweils neue Ordner an
    foreach ([['<span class="tag warn">Standort wählen</span>', ['google' => ['ort' => '', 'titel' => '']]], ['<span class="tag err">Fehler</span>', ['google' => ['ort' => 'locations/1', 'titel' => 'Praxis Beispiel', 'letzte' => ['ok' => false, 'zeit' => 1764000000, 'meldung' => 'x']]]], ['<span class="tag opt">nicht eingerichtet</span>', []]] as [$soll, $stand]) {
        [$env2, $c2] = con_env($stand);
        [$b2] = admin_browser($env2);
        $b2->web = fn() => $b2->defaultWeb(null, null, $c2);
        $ist = $kachel($b2->get('/verwaltung/verbindungen')->body);
        check($ist === $soll, 'Google-Kachel: ' . $ist);
    }
}

/** Mehrere Absenderadressen: verwalten, Zuordnung, Modulhilfe. */
function test_mehrere_absender(): void {
    [$env, $c] = con_env(['mail' => ['art' => 'smtp', 'host' => 'smtp.example.org', 'port' => 587, 'sicherheit' => 'starttls', 'benutzer' => 'praxis', 'absender' => 'praxis@example.org', 'passwort_gesetzt' => true],
        'mail_weitere' => [['id' => '0a1b2c3d', 'art' => 'smtp', 'host' => 'smtp.example.org', 'port' => 465, 'sicherheit' => 'smtps', 'benutzer' => 'rezept', 'absender' => 'rezept@example.org', 'passwort_gesetzt' => true]],
        'mail_wahl' => ['system' => '', 'module' => ['fragebogen' => '0a1b2c3d']],
        'nutzung' => [['modul' => 'fragebogen', 'name' => 'Fragebogen', 'verbindung' => 'nachrichten', 'zweck' => 'Einladungen', 'pflicht' => false],
            ['modul' => 'beispiel', 'name' => 'Beispielmodul', 'verbindung' => 't2med', 'zweck' => 'Patient lesen', 'pflicht' => true]]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $m = $b->get('/verwaltung/verbindungen?v=mail')->body;
    check(str_contains($m, 'id="adr-haupt"') && str_contains($m, 'id="adr-0a1b2c3d"') && str_contains($m, 'rezept@example.org') && str_contains($m, 'id="mail-neu"')
        && preg_match('#name="aktion" value="mail-adresse"(?:(?!</form>).)*name="konto" value="0a1b2c3d"(?:(?!</form>).)*value="rezept@example.org"(?:(?!</form>).)*<button>Speichern und prüfen</button></form>#s', $m) === 1
        && !str_contains($m, 'Mail-Passwort'), 'weitere Adresse mit eigenem Formular');
    check(preg_match('#name="aktion" value="mail-wahl"(?:(?!</form>).)*<select name="system">(?:(?!</form>).)*<label>Fragebogen<select name="modul\[fragebogen\]">(?:(?!</select>).)*<option value="0a1b2c3d" selected>rezept@example.org</option>(?:(?!</form>).)*<button>Speichern</button></form>#s', $m) === 1
        && !str_contains($m, 'modul[beispiel]'), 'Zuordnung: Systemmails und Module mit Versand, gespeicherte Wahl vorgewählt');
    check(str_contains($m, 'data-loeschen="Adresse entfernen?"'), 'Entfernen fragt nach');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'mail-adresse', 'konto' => '', 'fach' => '', 'adresse' => 'bogen@example.org', 'benutzer' => 'bogen', 'passwort' => 'Geheim-3', 'senden' => '1', 'host' => 'smtp.example.org',
        'port' => '587', 'sicherheit' => 'starttls', 'empfangen' => '1', 'e_protokoll' => 'imap', 'e_host' => 'imap.example.org', 'e_port' => '993', 'e_sicher' => 'tls', 'e_ordner' => 'INBOX']);
    $a = req_v($env);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/verbindungen?v=mail' && $a['action'] === 'mail-adresse' && $a['daten']['adresse'] === 'bogen@example.org' && $a['daten']['port'] === 587
        && $a['daten']['senden'] === true && $a['daten']['empfang']['port'] === 993 && $a['daten']['empfang']['eigen'] === false, 'Adresse anlegen: ' . json_encode($a['action']));
    $b->post('/verwaltung/verbindungen', ['aktion' => 'mail-wahl', 'system' => '0a1b2c3d', 'modul' => ['fragebogen' => '', 'telefon' => '0a1b2c3d', 'x y' => '0a1b2c3d']]);
    $a = req_v($env);
    check($a['action'] === 'mail-wahl' && $a['daten'] === ['system' => '0a1b2c3d', 'module' => ['telefon' => '0a1b2c3d']], 'Zuordnung speichern: ' . json_encode($a['daten']));
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'mail-adresse-entfernen', 'konto' => '0a1b2c3d', 'fach' => '']);
    check(req_v($env) === ['action' => 'mail-adresse-entfernen', 'konto' => '0a1b2c3d', 'fach' => ''], 'Adresse entfernen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'mail-pruefen', 'konto' => '0a1b2c3d', 'fach' => '']);
    check($r->header('Location') === '/verwaltung/verbindungen?v=mail&a=0a1b2c3d' && req_v($env) === ['action' => 'mail-pruefen', 'konto' => '0a1b2c3d', 'fach' => ''], 'Verbindung einer Adresse prüfen, danach wieder aufgeklappt');
    check($b->post('/verwaltung/verbindungen', ['aktion' => 'mail-adresse-entfernen', 'konto' => '../x'])->status === 422, 'falsche Kennung abgelehnt');
    // Modulhilfe: Adressen ohne Zugangsdaten, Wunsch-Absender nur aus der Liste
    $dir = $env->dir . '/mk';
    mkdir("$dir/ausgang", 0770, true);
    file_put_contents("$dir/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => false, 'mail' => true,
        'konten' => [['id' => '', 'absender' => 'praxis@example.org'], ['id' => '0a1b2c3d', 'absender' => 'rezept@example.org']], 'standard' => '0a1b2c3d']]));
    $k = new PraxisherzModul('telefon', ['X' => '1'], $dir, $dir);
    check($k->mailKonten() === [['id' => '', 'absender' => 'praxis@example.org', 'standard' => false], ['id' => '0a1b2c3d', 'absender' => 'rezept@example.org', 'standard' => true]], 'mailKonten');
    $job = $k->mailSenden('patient@example.org', 'Re: Frage', 'Text', null, '0a1b2c3d');
    check(json_decode((string)file_get_contents("$dir/ausgang/$job.json"), true)['von'] === '0a1b2c3d', 'Auftrag mit Wunsch-Absender');
    $job = $k->mailSenden('patient@example.org', 'Hinweis', 'Text');
    check(!isset(json_decode((string)file_get_contents("$dir/ausgang/$job.json"), true)['von']), 'ohne Wunsch entscheidet die Basis');
    try { $k->mailSenden('patient@example.org', 'x', 'x', null, 'ffffffff'); throw new LogicException('unbekannter Absender angenommen'); } catch (InvalidArgumentException) {}
}

function test_liegengebliebenes_und_volle_platte(): void {
    [$env, $c] = con_env();
    $o = new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, $c);
    $punkte = fn() => array_column(array_filter($o->core(), fn($i) => $i['state'] === 'error'), 'hint', 'title');
    $liegt = 'Dateien liegen noch auf dem Server statt auf dem Netzwerkspeicher'; $voll = 'Festplatte des Servers fast voll';
    check(!isset($punkte()[$liegt]) && !isset($punkte()[$voll]), 'ohne Anlass kein Punkt');
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    check(!str_contains($b->get('/verwaltung/verbindungen?v=ablage')->body, 'ablage-liegt'), 'ohne Stand keine Karte');
    $stand = fn(int $seit, array $weg) => file_put_contents(Connections::$ablageStand, json_encode(['wartend' => ['kasse' => ['zahl' => 1, 'bytes' => 2097152, 'seit' => $seit, 'meldung' => 'Kontingent <voll>']], 'aufgegeben' => $weg]));
    $stand(time() - 600, []);
    check(!isset($punkte()[$liegt]), 'seit zehn Minuten wartend ist noch kein Problem');
    $p = $b->get('/verwaltung/verbindungen?v=ablage')->body;
    check(str_contains($p, '<strong>Kasse</strong>: 1 Datei (') && str_contains($p, 'wartet') && str_contains($p, 'Zuletzt: Kontingent &lt;voll&gt;') && !str_contains($p, 'Erneut versuchen') && !str_contains($p, 'Jetzt versuchen'), 'wartende Dateien angezeigt');
    $stand(time() - 90000, ['kasse' => ['zahl' => 3, 'bytes' => 1048576, 'seit' => 1], '../x' => ['zahl' => 9]]);
    check(str_starts_with($punkte()[$liegt] ?? '', '4 Dateien ('), 'Punkt im Überblick: ' . json_encode($punkte()));
    $p = $b->get('/verwaltung/verbindungen?v=ablage')->body;
    check(str_contains($p, 'aufgegeben') && str_contains($p, 'data-loeschen="Diese Dateien löschen?"') && !str_contains($p, '../x'), 'Aufgegebenes mit Knöpfen');
    check(str_contains($p, 'Jetzt versuchen') && str_contains($p, 'data-loeschen="Wartende Dateien löschen?"'), 'seit über einem Tag Wartendes mit Knöpfen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'ablage-aufgegeben', 'tun' => 'verwerfen', 'modul' => 'kasse']);
    check(req_v($env)['tun'] === 'verwerfen', 'Wartendes löschen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'ablage-aufgegeben', 'tun' => 'erneut', 'modul' => 'kasse']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/verbindungen?v=ablage' && req_v($env) === ['action' => 'ablage-aufgegeben', 'tun' => 'erneut', 'modul' => 'kasse'], 'Erneut versuchen: ' . $r->header('Location'));
    check($b->post('/verwaltung/verbindungen', ['aktion' => 'ablage-aufgegeben', 'tun' => 'loeschen', 'modul' => '../x'])->status === 422, 'fremdes Modul abgelehnt');
    \Praxisherz\Core\Overview::$platte = ['frei' => 3 * 1073741824, 'gesamt' => 200 * 1073741824];
    check(str_contains($punkte()[$voll] ?? '', 'Nur noch 3'), 'Warnung vor voller Platte');
}

run_tests();
