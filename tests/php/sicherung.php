<?php
declare(strict_types=1);
// Seite „Sicherung“ (ohne root-Dienst): Anfragen, Anzeige, Schlüsselblatt, Rechte.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\Backup;

function bk_env(array $status = [], bool $sheet = false): array {
    $env = new Env();
    Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    Backup::$unit = $env->dir . '/praxisherz-sicherung.path'; touch(Backup::$unit);
    file_put_contents(Backup::$state . '/status.json', json_encode($status));
    if ($sheet) file_put_contents(Backup::$state . '/blatt.html', '<!doctype html><html><body><code>abcde-fghij</code></body></html>');
    return [$env, new Backup($env->db, $env->modules)];
}

function req_b(Env $env): array {
    $f = $env->dir . '/anfragen/sicherung.json';
    $r = json_decode((string)file_get_contents($f), true);
    check(substr(sprintf('%o', fileperms($f)), -3) === '600', 'Anfrage nicht 0600');
    unlink($f);
    return $r;
}

function test_anfragen(): void {
    [$env, $b] = bk_env();
    check(!$b->status()['eingerichtet'] && $b->count() === 1, 'ohne Status: nicht eingerichtet mit einer Warnung');
    $b->setup(['art' => 'ziel', 'id' => 'nas', 'ordner' => ''], 'Praxis Beispiel');
    check(req_b($env) === ['action' => 'einrichten', 'ziel' => ['art' => 'ziel', 'id' => 'nas', 'ordner' => 'praxisherz-sicherung'], 'praxis' => 'Praxis Beispiel'], 'Einrichten falsch');
    $b->setup(['art' => 'rest', 'url' => ' https://nas.example.org:8000/k ', 'benutzer' => 'k', 'passwort' => 'p'], 'P');
    check(req_b($env)['ziel']['url'] === 'https://nas.example.org:8000/k', 'REST-Adresse nicht bereinigt');
    problem(fn() => $b->setup(['art' => 'ftp'], 'P'), 422, 'unbekannte Art');
    problem(fn() => $b->action('loeschen'), 422, 'unbekannte Aktion');
    problem(fn() => $b->action('wiederherstellen', ['teil' => 'gibtsnicht', 'snapshot' => 'abcdef12']), 422, 'unbekannter Teil');
    problem(fn() => $b->action('wiederherstellen', ['teil' => 'core', 'snapshot' => '../x']), 422, 'ungültige Sicherung');
    $b->action('wiederherstellen', ['teil' => 'core', 'snapshot' => 'abcdef12']);
    problem(fn() => $b->action('jetzt'), 409, 'zweiter Auftrag, solange der erste wartet');
    check(req_b($env) === ['action' => 'wiederherstellen', 'teil' => 'core', 'snapshot' => 'abcdef12'], 'Wiederherstellen falsch');
    unlink(Backup::$unit);
    problem(fn() => $b->action('jetzt'), 503, 'ohne Dienst');
}

function test_unterbrochenes_wiederherstellen(): void {
    [$env, $bk] = bk_env(['eingerichtet' => time(), 'reste' => [['pfad' => '/var/lib/praxisherz/sicherung/arbeit/zurueck-x/alt', 'bytes' => 3 * 1073741824, 'zeit' => time()], 'x']]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    $p = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($p, 'id="reste"') && str_contains($p, 'arbeit/zurueck-x/alt</code> (3') && str_contains($p, 'data-loeschen="Alte Daten löschen?"'), 'Karte fehlt');
    $b->post('/verwaltung/sicherung', ['aktion' => 'reste-loeschen']);
    check(req_b($env) === ['action' => 'reste-loeschen'], 'Auftrag falsch');
    $punkte = fn() => array_column((new \Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, null, $bk))->core(), 'state', 'title');
    check(($punkte()['Unterbrochenes Wiederherstellen'] ?? '') === 'error', 'Punkt im Überblick fehlt');
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => time()]));
    check(!isset($punkte()['Unterbrochenes Wiederherstellen']) && !str_contains($b->get('/verwaltung/sicherung')->body, 'id="reste"'), 'ohne Anlass nichts');
}

function test_seite(): void {
    $ok = ['ok' => true, 'zeit' => time() - 3600];
    [$env, $bk] = bk_env(['eingerichtet' => time(), 'warnungen' => ['Hinweis <script>'], 'letzte_sicherung' => $ok + ['bytes' => 5 * 1048576, 'neu' => 1048576],
        'letzte_pruefung' => ['ok' => false, 'zeit' => time(), 'meldung' => 'pack <b>kaputt'], 'schnappschuesse' => [['id' => 'abcdef12', 'zeit' => '2026-11-22T02:30:00'], ['id' => '<x>', 'zeit' => '']]], true);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    $p = $b->get('/verwaltung/sicherung');
    check($p->status === 200 && str_contains($p->body, 'Blatt anzeigen und drucken') && substr_count($p->body, 'Blatt anzeigen und drucken') === 1 && str_contains($p->body, 'data-loeschen="Daten ersetzen?"') && str_contains($p->body, '5 MB geprüft, 1 MB neu'), 'Seite unvollständig');
    check(!str_contains($p->body, '<script>') && !str_contains($p->body, '<b>kaputt') && str_contains($p->body, 'pack &lt;b&gt;kaputt'), 'nicht maskiert');
    check(str_contains($p->body, '<code>abcdef12</code>') && !str_contains($p->body, '&lt;x&gt;'), 'Liste der Sicherungen falsch gefiltert');
    check(!str_contains($p->body, 'abcde-fghij'), 'Passwort auf der Übersichtsseite');
    // Aufbewahrung: gespeicherte Werte, Erklärung je Feld, Zeitstrahl (Wunsch des Nutzers 20.12.2026)
    check(str_contains($p->body, 'name="daily" value="7"') && substr_count($p->body, 'data-hilfe="Von den letzten so vielen') === 4 && str_contains($p->body, '<svg viewBox="0 0 1000 74" class="aufb-svg"')
        && substr_count($p->body, 'class="aufb-tag"') === 7 && str_contains($p->body, 'höchstens 26 Sicherungen bleiben'), 'Aufbewahrung mit Erklärung und Zeitstrahl');
    check(str_contains($p->body, 'Steht nach der nächsten Sicherung hier.'), 'Platzbedarf vor der ersten Sicherung');
    file_put_contents(Backup::$state . '/status.json', json_encode(json_decode((string)file_get_contents(Backup::$state . '/status.json'), true) + ['aufbewahren' => ['daily' => 14, 'weekly' => 0, 'monthly' => 24, 'yearly' => 'x'],
        'platz' => ['teile' => ['core' => 3 * 1048576, 'telefon' => 5 * 1073741824, '<x>' => 1], 'zeit' => time(), 'ziel' => ['belegt' => 2 * 1073741824, 'voll' => 40 * 1073741824, 'anzahl' => 23], 'online' => ['belegt' => 'x']]]));
    $p2 = $b->get('/verwaltung/sicherung');
    check(str_contains($p2->body, 'name="daily" value="14"') && str_contains($p2->body, 'name="weekly" value="0"') && str_contains($p2->body, 'name="yearly" value="3"') && substr_count($p2->body, 'class="aufb-monat"') === 24, 'gespeicherte Aufbewahrung angezeigt');
    check(str_contains($p2->body, '<td>Basis</td>') && str_contains($p2->body, '5,0 GB') && str_contains($p2->body, '3,0 MB') && str_contains($p2->body, '23 Sicherungen') && str_contains($p2->body, '<strong>2,0 GB</strong> belegt') && str_contains($p2->body, 'einzeln zusammen 40 GB') && !str_contains($p2->body, 'Onlinespeicher</td>')
        && !str_contains($p2->body, '&lt;x&gt;') && strpos($p2->body, '5,0 GB') < strpos($p2->body, '3,0 MB'), 'Platzbedarf je Teil, größter zuerst');
    $s = $b->get('/verwaltung/sicherung/blatt');
    check($s->status === 200 && str_contains($s->body, 'abcde-fghij') && $s->header('Cache-Control') === 'no-store', 'Blatt fehlt oder wird zwischengespeichert');
    check(str_contains((string)$s->header('Content-Security-Policy'), "default-src 'none'"), 'Blatt ohne strenge CSP');
    check(str_contains(implode("\n", $env->audit->recent()), 'sicherung-blatt-angezeigt'), 'Anzeige des Blatts nicht protokolliert');
    $r = $b->post('/verwaltung/sicherung', ['aktion' => 'aufbewahren', 'daily' => '14', 'weekly' => '4', 'monthly' => '12', 'yearly' => '3']);
    check($r->status === 303 && req_b($env)['aufbewahren'] === ['daily' => 14, 'weekly' => 4, 'monthly' => 12, 'yearly' => 3], 'Aufbewahrung');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'aufbewahren', 'daily' => '-1', 'weekly' => '4', 'monthly' => '12', 'yearly' => '3'])->status === 422, 'negative Zahl angenommen');
    $b->post('/verwaltung/sicherung', ['aktion' => 'wiederherstellen', 'snapshot' => 'abcdef12', 'teil' => 'core']);
    check(req_b($env)['teil'] === 'core', 'Wiederherstellen über die Seite');
    check(str_contains(implode("\n", $env->audit->recent()), 'sicherung-wiederherstellen core abcdef12'), 'Wiederherstellen nicht protokolliert');
    $b->post('/verwaltung/sicherung', ['aktion' => 'pruefen', 'lesen' => '1']);
    check(req_b($env) === ['action' => 'pruefen', 'lesen' => true], 'Prüfen mit Lesen');
    // Umfang mit Netzwerkordnern (Wunsch des Nutzers 20.12.2026: alles klar wählbar, damit eine Sicherung genügt)
    file_put_contents(Backup::$state . '/status.json', json_encode(json_decode((string)file_get_contents(Backup::$state . '/status.json'), true) + ['netzordner' => [
        ['id' => 'nas', 'name' => 'Praxis-NAS <b>', 'art' => 'smb', 'an' => true, 'erstes' => false, 'online' => true],
        ['id' => 'fern', 'name' => 'Zweitspeicher', 'art' => 'sftp', 'an' => false, 'erstes' => true, 'online' => true],
        ['id' => 'selbst', 'name' => 'Sicherungs-NAS', 'art' => 'smb', 'an' => false, 'erstes' => false, 'online' => false], ['id' => '../x', 'name' => 'böse']]]));
    $u = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($u, '<strong>Basis</strong> <span class="tag ok">immer dabei</span>') && str_contains($u, 'name="netz[nas]" value="1" checked> <strong>Praxis-NAS &lt;b&gt;</strong>')
        && str_contains($u, 'wird gesichert in: Onlinespeicher') && str_contains($u, 'möglich in: erste Sicherung und Onlinespeicher') && str_contains($u, 'name="netz[selbst]" value="1" disabled')
        && str_contains($u, 'liegt auf dem Gerät der Sicherung') && !str_contains($u, 'böse') && substr_count($u, 'name="aktion" value="netz-zurueck"') === 1, 'Umfang mit Netzwerkordnern');
    $b->post('/verwaltung/sicherung', ['aktion' => 'umfang', 'netz' => ['fern' => '1', 'fremd' => '1']]);
    check(req_b($env) === ['action' => 'umfang', 'umfang' => [], 'netzordner' => ['fern']], 'Umfang speichern: nur bekannte Netzwerkordner');
    $b->post('/verwaltung/sicherung', ['aktion' => 'netz-zurueck', 'id' => 'nas']);
    check(req_b($env) === ['action' => 'netz-zurueck', 'id' => 'nas'], 'Netzwerkordner zurückholen');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'netz-zurueck', 'id' => 'fern'])->status === 422, 'Zurückholen eines nicht gesicherten Ordners');
    unlink(Backup::$state . '/blatt.html');
    check($b->get('/verwaltung/sicherung/blatt')->status === 404, 'Blatt nach dem Löschen noch abrufbar');
    $env->user('bert');
    $m = new Browser($env); $m->web = fn() => $m->defaultWeb(null, null, null, $bk);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($m->get('/verwaltung/sicherung')->status === 403 && $m->get('/verwaltung/sicherung/blatt')->status === 403, 'Mitarbeiter auf der Sicherungsseite');
}

function test_einrichtungsformular(): void {
    [$env, $bk] = bk_env();
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    $p = $b->get('/verwaltung/sicherung');
    check($p->status === 200 && str_contains($p->body, 'Sicherung einrichten') && str_contains($p->body, 'Bitte zuerst den Netzwerkspeicher'), 'Einrichtungsformular');
    $r = $b->post('/verwaltung/sicherung', ['aktion' => 'einrichten', 'art' => 'lokal', 'pfad' => '/media/sicherung']);
    check($r->status === 303 && req_b($env)['ziel'] === ['art' => 'lokal', 'pfad' => '/media/sicherung'], 'Einrichten über die Seite');
}

function test_export(): void {
    [$env, $bk] = bk_env(['eingerichtet' => time()]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    check(str_contains($b->get('/verwaltung/sicherung')->body, 'Einstellungen exportieren'), 'Export-Abschnitt fehlt');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'export', 'export_passwort' => 'kurz', 'export_wiederholung' => 'kurz'])->status === 422, 'kurzes Passwort angenommen');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'export', 'export_passwort' => 'Ein-langes-Passwort-1', 'export_wiederholung' => 'Ein-langes-Passwort-2'])->status === 422, 'ungleiche Passwörter');
    $r = $b->post('/verwaltung/sicherung', ['aktion' => 'export', 'export_passwort' => 'Ein-langes-Passwort-1', 'export_wiederholung' => 'Ein-langes-Passwort-1', 'mit_sicherungspasswort' => '1']);
    check($r->status === 303 && req_b($env) === ['action' => 'export', 'passwort' => 'Ein-langes-Passwort-1', 'mit_sicherungspasswort' => true, 'mit_benutzern' => false], 'Export-Anfrage');
    check(!str_contains((string)file_get_contents($env->audit->path()), 'Ein-langes-Passwort'), 'Passwort im Protokoll');
    check($b->get('/verwaltung/sicherung/export')->status === 404, 'Download ohne Export');
    mkdir(Backup::$state . '/export');
    file_put_contents(Backup::$state . '/export/praxisherz-einstellungen-20261122-170000.kse', 'PRAXISHERZ-EINSTELLUNGEN 1 {}');
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => time(), 'export' => ['datei' => 'praxisherz-einstellungen-20261122-170000.kse', 'zeit' => time(), 'groesse' => 30, 'dateien' => 7]]));
    check(str_contains($b->get('/verwaltung/sicherung')->body, 'Herunterladen'), 'Download-Knopf fehlt');
    $d = $b->get('/verwaltung/sicherung/export');
    check($d->status === 200 && $d->body === 'PRAXISHERZ-EINSTELLUNGEN 1 {}' && str_contains((string)$d->header('Content-Disposition'), 'praxisherz-einstellungen-20261122-170000.kse'), 'Download');
    check(str_contains(implode("\n", $env->audit->recent()), 'einstellungen-export-heruntergeladen'), 'Download nicht protokolliert');
    file_put_contents(Backup::$state . '/status.json', json_encode(['export' => ['datei' => '../../etc/passwd']]));
    check($b->get('/verwaltung/sicherung/export')->status === 404, 'Pfad aus dem Status nicht geprüft');
}

function test_zeitplan_und_mail(): void {
    [$env, $bk] = bk_env(['eingerichtet' => time(), 'zeitplan' => ['haeufigkeit' => 'woechentlich', 'uhrzeit' => '23:15', 'wochentag' => 2, 'tag' => 1], 'mail_an' => ['it@example.org']]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    $p = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($p, '<option value="woechentlich" selected>') && str_contains($p, 'value="23:15"') && str_contains($p, '<option value="2" selected>Mittwoch'), 'Zeitplan nicht angezeigt');
    check(str_contains($p, 'value="it@example.org"') && str_contains($p, 'Schlüsselblatt neu erzeugen'), 'Empfänger oder Blatt fehlt');
    $b->post('/verwaltung/sicherung', ['aktion' => 'zeitplan', 'haeufigkeit' => 'monatlich', 'uhrzeit' => '01:05', 'wochentag' => '6', 'tag' => '15']);
    check(req_b($env) === ['action' => 'zeitplan', 'zeitplan' => ['haeufigkeit' => 'monatlich', 'uhrzeit' => '01:05', 'wochentag' => 6, 'tag' => 15]], 'Zeitplan-Anfrage');
    foreach ([['haeufigkeit' => 'stuendlich', 'uhrzeit' => '01:00'], ['haeufigkeit' => 'taeglich', 'uhrzeit' => '25:00'], ['haeufigkeit' => 'monatlich', 'uhrzeit' => '01:00', 'tag' => '31']] as $bad) {
        check($b->post('/verwaltung/sicherung', ['aktion' => 'zeitplan'] + $bad)->status === 422, 'ungültiger Zeitplan: ' . json_encode($bad));
    }
    $b->post('/verwaltung/sicherung', ['aktion' => 'mail-an', 'an' => 'a@example.org; b@example.org']);
    check(req_b($env) === ['action' => 'mail-an', 'an' => ['a@example.org', 'b@example.org']], 'Empfänger-Anfrage');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'mail-an', 'an' => 'kein-mail'])->status === 422, 'ungültige Adresse');
    $b->post('/verwaltung/sicherung', ['aktion' => 'blatt-neu']);
    check(req_b($env) === ['action' => 'blatt-neu', 'praxis' => 'Praxis Beispiel'], 'Blatt-Anfrage');
}

function test_onlinespeicher(): void {
    $geheim = 'ErfundenerGeheimerSchluessel0123456789';
    [$env, $bk] = bk_env(['eingerichtet' => time()]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, null, $bk);
    $p = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($p, 'id="online"') && str_contains($p, 'Onlinespeicher einrichten') && str_contains($p, 'Hetzner Object Storage – Falkenstein')
        && str_contains($p, 'Synology C2 Object Storage – Europa 1') && str_contains($p, 'IONOS Object Storage – Berlin') && str_contains($p, 'AV-Vertrag'), 'Formular Onlinespeicher fehlt');
    $gut = ['aktion' => 'online-einrichten', 'wahl' => 'hetzner|nbg1.your-objectstorage.com', 'bucket' => ' praxis-beispiel ', 'ordner' => '', 'kennung' => 'ERFUNDENEKENNUNG01', 'geheim' => $geheim];
    $r = $b->post('/verwaltung/sicherung', $gut);
    check($r->status === 303 && req_b($env) === ['action' => 'online-einrichten', 'online' => ['anbieter' => 'hetzner', 'endpunkt' => 'nbg1.your-objectstorage.com', 'region' => '',
        'bucket' => 'praxis-beispiel', 'ordner' => 'praxisherz', 'kennung' => 'ERFUNDENEKENNUNG01', 'geheim' => $geheim], 'praxis' => 'Praxis Beispiel'], 'Anfrage Onlinespeicher');
    check(!str_contains((string)file_get_contents($env->audit->path()), $geheim) && !str_contains((string)file_get_contents($env->audit->path()), 'ERFUNDENEKENNUNG01'), 'Zugangsdaten im Protokoll');
    check(str_contains(implode("\n", $env->audit->recent()), 'sicherung-online-einrichten'), 'Einrichten nicht protokolliert');
    $b->post('/verwaltung/sicherung', ['wahl' => 'andere|', 'endpunkt' => 'https://S3.example.org/', 'region' => 'de-1'] + $gut);
    $q = req_b($env)['online'];
    check($q['anbieter'] === 'andere' && $q['endpunkt'] === 's3.example.org' && $q['region'] === 'de-1', 'anderer Anbieter');
    foreach ([['wahl' => ''], ['wahl' => 'unbekannt|x'], ['wahl' => 'hetzner|hel1.your-objectstorage.com'], ['wahl' => 'hetzner|'], ['wahl' => 'andere|'], ['bucket' => ''], ['kennung' => ''], ['geheim' => '']] as $falsch) {
        check($b->post('/verwaltung/sicherung', $falsch + $gut)->status === 422, 'angenommen: ' . json_encode($falsch));
    }
    // Eingerichtet: Anzeige ohne Zugangsdaten, Prüfen und Entfernen.
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => time(), 'online' => ['anbieter' => 'hetzner', 'endpunkt' => 'nbg1.your-objectstorage.com', 'bucket' => 'praxis-<b>',
        'ordner' => 'praxisherz', 'seit' => time(), 'geheim' => $geheim], 'online_sicherung' => ['ok' => false, 'zeit' => time(), 'meldung' => 'nicht <i>erreichbar']]));
    $p = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($p, 'Hetzner Object Storage (Nürnberg)') && str_contains($p, 'praxis-&lt;b&gt;/praxisherz') && str_contains($p, 'nicht &lt;i&gt;erreichbar') && !str_contains($p, 'Onlinespeicher einrichten'), 'Anzeige Onlinespeicher');
    check(!str_contains($p, $geheim), 'geheimer Schlüssel auf der Seite');
    check(str_contains($p, '<span class="tag err">Fehler</span>') && str_contains($p, 'data-loeschen="Onlinespeicher entfernen?"'), 'Marke oder Rückfrage fehlt');
    $b->post('/verwaltung/sicherung', ['aktion' => 'online-pruefen']);
    check(req_b($env) === ['action' => 'online-pruefen'], 'Prüfen');
    $b->post('/verwaltung/sicherung', ['aktion' => 'online-entfernen']);
    check(req_b($env) === ['action' => 'online-entfernen'], 'Entfernen');
    // Speicher mit SFTP-Zugang (z. B. Storage Box) aus „Verbindungen“.
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => time()]));
    check(str_contains($b->get('/verwaltung/sicherung')->body, 'your-storagebox.de') && str_contains($b->get('/verwaltung/sicherung')->body, 'kein SFTP-Speicher eingetragen'), 'Anleitung Storage Box fehlt');
    $b->post('/verwaltung/sicherung', ['aktion' => 'online-einrichten', 'wahl' => 'sftp|box', 'ordner' => 'praxisherz', 'bucket' => '', 'kennung' => '', 'geheim' => '']);
    check(req_b($env) === ['action' => 'online-einrichten', 'online' => ['art' => 'ziel', 'id' => 'box', 'ordner' => 'praxisherz-sicherung'], 'praxis' => 'Praxis Beispiel'], 'Anfrage SFTP-Speicher');
    check($b->post('/verwaltung/sicherung', ['aktion' => 'online-einrichten', 'wahl' => 'sftp|../x'])->status === 422, 'ungültige Kennung angenommen');
    file_put_contents(Backup::$state . '/status.json', json_encode(['eingerichtet' => time(), 'online' => ['anbieter' => 'sftp', 'name' => 'SFTP-Speicher „Storage <Box>“', 'endpunkt' => 'u000000.example.org:23',
        'ordner' => 'praxisherz-sicherung', 'seit' => time()]]));
    $p = $b->get('/verwaltung/sicherung')->body;
    check(str_contains($p, 'Storage &lt;Box&gt;') && str_contains($p, '<code>u000000.example.org:23</code>') && str_contains($p, '<td>Ordner</td><td><code>praxisherz-sicherung</code>'), 'Anzeige SFTP-Speicher');
    // Ohne erste Sicherung kein Onlinespeicher.
    [$env2, $bk2] = bk_env();
    problem(fn() => $bk2->online(['wahl' => 'hetzner|nbg1.your-objectstorage.com', 'bucket' => 'praxis-beispiel', 'kennung' => 'ERFUNDENEKENNUNG01', 'geheim' => $geheim], 'P'), 422, 'Onlinespeicher ohne Sicherung');
    foreach (Backup::ANBIETER as [$name, $orte]) foreach (array_keys($orte) as $host) check(!preg_match('/^(hel1|us-|tw-)|eu-south/', $host), 'Standort außerhalb: ' . $host);
}

run_tests();
