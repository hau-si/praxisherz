<?php
declare(strict_types=1);
// Erzeugt die Seiten der Basis für die Bildschirmfotos in der README als eigenständiges HTML (Stylesheet eingebettet) aus der Testumgebung mit
// erfundenen Daten. Aufruf: php scripts/bildschirmfotos.php <Zielordner>; Aufnahme: scripts/bildschirmfotos.sh. Nie Daten einer echten Installation verwenden.
require dirname(__DIR__) . '/tests/php/lib.php';
require dirname(__DIR__) . '/tests/php/browser.php';
require dirname(__DIR__) . '/tests/php/verbindungen_hilfe.php';

use Praxisherz\Core\{Connections, Modules, Starter, Updates, Web};

$out = $argv[1] ?? sys_get_temp_dir() . '/bilder';
if (!is_dir($out)) mkdir($out, 0755, true);
$css = (string)file_get_contents(dirname(__DIR__) . '/core/public/assets/core.css');

$env = new Env();
// Alle echten Module aus modules/ (ohne Beispielmodul), damit Menü, Rechte und Einrichtung wie auf einem Server mit allen Modulen aussehen.
$alle = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__) . '/modules')), true);
$reihe = ['kasse', 'terminzettel', 'signatur', 'qm', 'tasks', 'personal', 'fragebogen', 'telefon', 'dokumente', 'sono', 'homepage', 'kalender', 'auswertung', 'doku'];
$echte = array_values(array_filter($alle['modules'] ?? [], fn($m) => in_array($m['module']['id'], $reihe, true)));
usort($echte, fn($a, $b) => array_search($a['module']['id'], $reihe, true) <=> array_search($b['module']['id'], $reihe, true));
if (count($echte) === count($reihe)) {
    $env->modules = Modules::fromArray($echte);
    $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    $env->auth = new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, '192.0.2.10');
}
[$admin, $annaId] = admin_browser($env, 'anna');
foreach (array_keys($env->modules->all()) as $id) $env->users->setAccess($annaId, $id, true, []);   // Admin sieht alle Module im Menü
[$bert] = $env->user('bert'); $env->users->setRoles($bert, ['Arzt']);
[$clara] = $env->user('clara'); $env->users->setRoles($clara, ['MFA']);
// Erfundene Zugänge: Arzt alle Module, MFA die Module am Empfang
foreach (['kasse', 'signatur', 'qm', 'tasks', 'personal', 'fragebogen', 'telefon', 'dokumente', 'sono', 'terminzettel', 'homepage', 'kalender', 'auswertung', 'doku'] as $id) if ($env->modules->has($id)) $env->users->setAccess($bert, $id, false, $env->modules->rightIds($id));
foreach (['kasse', 'signatur', 'tasks', 'fragebogen', 'telefon', 'dokumente', 'kalender'] as $id) if ($env->modules->has($id)) $env->users->setAccess($clara, $id, false, $env->modules->rightIds($id));
$env->user('dora');
// Erfundene Anzeigenamen (die Testumgebung nimmt sonst den Anmeldenamen)
$namen = ['anna' => 'Anna Beispiel', 'bert' => 'Dr. med. Bert Beispiel', 'clara' => 'Clara Muster', 'dora' => 'Dora Beispiel'];
foreach ($namen as $login => $name) $env->db->query('UPDATE users SET display=? WHERE login=?', [$name, $login]);
// Erfundene PCs mit Praxisherz-Agent, Drucker und Mitarbeiterkarten
$pcs = new Praxisherz\Core\Arbeitsplaetze($env->db);
foreach ([['EMPFANG-1', 'windows', '192.0.2.21'], ['EMPFANG-2', 'windows', '192.0.2.22'], ['LABOR', 'windows', '192.0.2.23'], ['SPRECHZIMMER-1', 'macos', '192.0.2.31'], ['SPRECHZIMMER-2', 'linux', '192.0.2.32']] as [$pc, $system, $ip]) $pcs->anmelden($pc, $system, $ip);
$agent = trim((string)@file_get_contents(dirname(__DIR__) . '/core/client/starter/VERSION')) ?: '2.19.0';
foreach (['EMPFANG-1' => 'Empfang links', 'EMPFANG-2' => 'Empfang rechts', 'LABOR' => 'Labor', 'SPRECHZIMMER-1' => 'Sprechzimmer 1', 'SPRECHZIMMER-2' => 'Sprechzimmer 2'] as $rechner => $name) {
    $env->db->query('UPDATE arbeitsplaetze SET name=?, version=?, zuletzt=? WHERE rechner=?', [$name, $agent, time() - 1, $rechner]);
}
$env->db->store('karte.an', '1');
foreach ([[$bert, 'Karte Dr. Beispiel', 'Sprechzimmer 1', 1500], [$clara, 'Karte Clara', 'Empfang links', 300]] as [$uid, $karte, $platz, $vor]) {
    $env->db->query('INSERT INTO karten(id,user_id,uid_hash,name,erstellt,zuletzt,zuletzt_platz) VALUES(?,?,?,?,?,?,?)', [bin2hex(random_bytes(8)), $uid, hash('sha256', $karte), $karte, time() - 30 * 86400, time() - $vor, $platz]);
}
Praxisherz\Core\Printers::$state = $env->dir . '/drucker'; mkdir(Praxisherz\Core\Printers::$state);
file_put_contents(Praxisherz\Core\Printers::$state . '/status.json', json_encode(['warteschlangen' => [['name' => 'Praxisdrucker', 'address' => 'ipp://192.0.2.40/ipp/print', 'state' => 'idle', 'kind' => 'office'],
    ['name' => 'Bondrucker', 'address' => 'socket://192.0.2.41:9100', 'state' => 'idle', 'kind' => 'tm-m30iii']]]));

function seite(string $name, string $html, string $out, string $css): void {
    $html = preg_replace('#<link rel="stylesheet" href="/assets/core.css[^"]*">#', '<style>' . $css . '</style>', $html);
    $html = preg_replace('#<script[^>]*></script>#', '', (string)$html);
    file_put_contents($out . '/' . $name . '.html', (string)$html);
}
// Zuerst die Einrichtung mit offenen Punkten, danach gelten alle als erledigt (keine Zahlen in der Seitenleiste der übrigen Bilder)
seite('einrichtung', $admin->get('/verwaltung/einrichtung')->body, $out, $css);
$fertig = static function (Env $env): void {
    $ov = new Praxisherz\Core\Overview($env->db, $env->users, $env->modules, null, null, null, null, $env->config);
    for ($i = 0; $i < 3; $i++) foreach ($ov->core() as $p) if ($p['state'] !== 'done') { if ($p['manuell'] ?? null) $ov->confirm($p['manuell'], true); else $ov->ignore(Praxisherz\Core\Overview::key($p['title']), true); }
};
$fertig($env);
$cases = ['benutzer' => '/verwaltung/benutzer', 'gruppen' => '/verwaltung/gruppen?name=MFA', 'konto' => '/konto'];
foreach ($cases as $name => $url) {
    $r = $admin->get($url);
    echo str_pad($name, 14) . $r->status . "\n";
    if ($r->status === 200) seite($name, $r->body, $out, $css);
}
// Verbindungen und Updates brauchen eigene Dienste (hier mit erfundenem Status statt der root-Dienste).
[$cenv, $con] = con_env(['mail' => ['art' => 'smtp', 'absender' => 'suite@example.org', 'host' => 'smtp.example.org', 'port' => 587, 'benutzer' => 'suite@example.org', 'passwort_gesetzt' => true],
    'ablage' => [['id' => 'steuerbuero', 'name' => 'Steuerbüro', 'art' => 'sftp', 'host' => 'nas.praxis.internal', 'freigabe' => '', 'ordner' => 'praxisherz', 'passwort_gesetzt' => false]], 'letzte' => null,
    'sms' => ['absender' => 'Praxis', 'schluessel_gesetzt' => true], 'letterxpress' => ['benutzer' => 'praxis@example.org', 'modus' => 'live', 'schluessel_gesetzt' => true],
    'tests' => array_fill_keys(['t2med', 'mail', 'sms', 'letterxpress'], ['ok' => true, 'meldung' => 'Verbindung steht', 'zeit' => time() - 3600]),
    'uebersetzung_lokal' => ['zustand' => 'aus', 'meldung' => '', 'sprachen' => [], 'sprachen_neu' => [], 'auswahl' => ['en' => 'Englisch', 'uk' => 'Ukrainisch', 'tr' => 'Türkisch']]]);
if (count($echte) === count($reihe)) { $cenv->modules = Modules::fromArray($echte); $cenv->users = new Praxisherz\Core\Users($cenv->db, $cenv->secrets, $cenv->modules); $cenv->auth = new Praxisherz\Core\Auth($cenv->db, $cenv->users, $cenv->audit, '192.0.2.10'); }
[$cb, $cbId] = admin_browser($cenv, 'anna');
foreach (array_keys($cenv->modules->all()) as $id) $cenv->users->setAccess($cbId, $id, true, []);
$avv = new Praxisherz\Core\Avv($cenv->db, $cenv->config->dataDir . '/avv');
foreach (['mail', 'sms', 'letterxpress'] as $v) $avv->setzen($v, 'erledigt', 'Anna Beispiel');
$cenv->db->query("UPDATE users SET display='Anna Beispiel' WHERE login='anna'");
$fertig($cenv);
$cb->web = fn() => $cb->defaultWeb(null, null, $con);
$r = $cb->get('/verwaltung/verbindungen'); echo str_pad('verbindungen', 14) . $r->status . "\n"; if ($r->status === 200) seite('verbindungen', $r->body, $out, $css);
Updates::$state = $env->dir . '/update'; mkdir(Updates::$state); Updates::$unit = $env->dir . '/praxisherz-update.path'; touch(Updates::$unit);
file_put_contents(Updates::$state . '/status.json', json_encode(['state' => 'done', 'channel' => 'stable', 'checked_at' => time(), 'local' => [$env->config->version()],
    'available' => ['core' => [['version' => '0.22.0', 'prerelease' => false, 'notes' => "Beispiel für eine Versionsmitteilung (erfunden).", 'published' => '2026-12-14', 'signed' => true]]]]));
$up = new Updates($env->db, $env->config); $admin->web = fn() => $admin->defaultWeb(null, $up);
$r = $admin->get('/verwaltung/updates'); echo str_pad('updates', 14) . $r->status . "\n"; if ($r->status === 200) seite('updates', $r->body, $out, $css);
// Arbeitsplatz-Starter: Startkontexte kommen aus den echten Modulen (Kasse, Signatur, Telefon); ein Zertifikat der erfundenen Suite.
$crt = $env->dir . '/server.crt';
exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null');
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__) . '/core', $crt);
$admin->web = fn() => new Web($env->config, $env->db, $env->users, new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, $admin->ip), $env->passkeys, $env->modules, $env->audit,
    static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
$r = $admin->get('/hilfe/arbeitsplatz'); echo str_pad('starter', 14) . $r->status . "\n"; if ($r->status === 200) seite('starter', $r->body, $out, $css);
// Öffnungszeiten: erfundene Vertretungspraxen, Weihnachtsurlaub mit zwei Vertretungen, Feiertage Baden-Württemberg
Praxisherz\Core\Zeiten::$heute = '2026-12-15';
$zt = new Praxisherz\Core\Zeiten($env->db);
$zt->wocheSpeichern(['mo' => '08:00-12:00, 14:00-18:00', 'di' => '08:00-12:00, 14:00-18:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00, 14:00-19:00', 'fr' => '08:00-13:00'],
    ['mo' => '08:00-11:30, 14:00-17:00', 'di' => '08:00-11:30, 14:00-17:00', 'mi' => '08:00-11:30', 'do' => '08:00-11:30, 14:00-18:00', 'fr' => '08:00-12:00']);
$pa = $zt->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789']);
$pb = $zt->praxisSpeichern(['name' => 'Hausarztpraxis Max Mustermann', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 98765']);
$zid = $zt->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1',
    'v_von' => ['2026-12-23', '2027-01-02'], 'v_bis' => ['2026-12-31', '2027-01-03'], 'v_praxis' => [$pa, $pb]]);
$zt->ereignisSpeichern(['art' => 'fortbildung', 'titel' => 'Fortbildung Dr. Beispiel', 'von' => '2026-12-18', 'homepage' => '1', 'telefon' => '1', 'v_praxis' => [$pb]]);
$zt->feiertageSpeichern('BW', [], [], true, true);
$pc = $zt->praxisSpeichern(['name' => 'Bereitschaftspraxis am Klinikum', 'ort' => '12345 Musterstadt', 'telefon' => '116117']);
$zt->dienstSpeichern(['wann' => 'mi', 'von' => '13:00', 'bis' => '19:00', 'praxis' => $pc]);
$zt->dienstSpeichern(['wann' => 'fr', 'von' => '14:00', 'bis' => '19:00', 'praxis' => $pa]);
$zt->dienstSpeichern(['wann' => 'feiertag', 'von' => '08:00', 'bis' => '20:00', 'praxis' => $pc]);
$pd = $zt->praxisSpeichern(['name' => 'Hausarztpraxis Erika Muster', 'ort' => '12345 Musterstadt', 'telefon' => '01234 55555', 'fax' => '01234 55556', 'hzv' => '1']);
$zt->vertretenEintragen('2027-01-04', '2027-01-08', [$pa]);
$zt->vertretenEintragen('2027-01-07', '2027-01-15', [$pd]);
$zt->vertretenEintragen('2027-03-01', '2027-03-05', [$pb]);
$zt->praxisSpeichern(['id' => $pa, 'name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'email' => 'praxis@example.org', 'stil' => 'persoenlich', 'anrede' => 'Liebe Erika']);
$zt->praxisSpeichern(['id' => $pb, 'name' => 'Hausarztpraxis Max Mustermann', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 98765', 'email' => 'info@example.org']);
$zt->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Sommerurlaub', 'von' => '2027-08-02', 'bis' => '2027-08-20', 'homepage' => '1', 'telefon' => '1', 'vnotiz' => 'Labor bitte nur Notfälle']);
$zt->anfrageMerken($zid, $pd, 'fax');
$admin->web = null;
$r = $admin->get('/verwaltung/zeiten?ansicht=vertretung'); echo str_pad('vertretung', 14) . $r->status . "\n"; if ($r->status === 200) seite('zeiten-vertretung', $r->body, $out, $css);
// Ebenen des Praxiskalenders aus dem Modul Personal (erfunden): Urlaube des Teams und Lehrpraxis
$ebenenOrdner = sys_get_temp_dir() . '/ph-bild-kalender-' . bin2hex(random_bytes(4));
mkdir($ebenenOrdner, 0700);
file_put_contents($ebenenOrdner . '/kalender.json', json_encode(['format' => 1, 'von' => '2026-10-01', 'bis' => '2028-12-01', 'personen' => [['name' => 'Ben Beispiel', 'login' => 'ben'], ['name' => 'Carla Beispiel', 'login' => 'carla'], ['name' => 'Dora Muster', 'login' => 'dora'], ['name' => 'Dr. Erika Beispiel', 'login' => 'erika']], 'team' => [
    ['name' => 'Carla Beispiel', 'login' => 'carla', 'art' => 'urlaub', 'halb' => '', 'von' => '2027-02-08', 'bis' => '2027-02-19'],
    ['name' => 'Ben Beispiel', 'login' => 'ben', 'art' => 'urlaub', 'halb' => '', 'von' => '2027-02-15', 'bis' => '2027-02-26'],
    ['name' => 'Dora Muster', 'login' => 'dora', 'art' => 'abwesend', 'halb' => '', 'von' => '2027-02-10', 'bis' => '2027-02-11'],
    ['name' => 'Carla Beispiel', 'login' => 'carla', 'art' => 'urlaub', 'halb' => '', 'von' => '2027-05-18', 'bis' => '2027-05-28'],
    ['name' => 'Ben Beispiel', 'login' => 'ben', 'art' => 'urlaub', 'halb' => 'vm', 'von' => '2027-04-09', 'bis' => '2027-04-09'],
    ['name' => 'Dora Muster', 'login' => 'dora', 'art' => 'urlaub', 'halb' => '', 'von' => '2027-06-21', 'bis' => '2027-07-02'],
], 'dienste' => (function () {
    $o = [];
    $plan = ['Dr. Erika Beispiel' => ['erika', 'arzt', [[465, 1095, ''], [465, 1095, ''], [465, 750, ''], [465, 1095, ''], [465, 750, '']]],
        'Ben Beispiel' => ['ben', 'mfa', [[450, 780, 'Empfang'], [720, 1110, 'Empfang'], [450, 780, 'Labor'], [450, 780, 'Empfang'], [450, 780, 'Empfang']]],
        'Dora Muster' => ['dora', 'mfa', [[720, 1110, 'Labor'], [450, 780, 'Labor'], null, null, [450, 780, 'Labor']]],
        'Eva Muster' => ['eva', 'mfa', [[450, 780, 'Labor'], [450, 1110, 'Empfang'], [450, 780, 'Empfang'], [720, 1110, 'Labor'], null]]];
    foreach ($plan as $name => [$login, $art, $tage]) foreach ($tage as $i => $t) if ($t) $o[] = ['name' => $name, 'login' => $login, 'art' => $art, 'tag' => sprintf('2027-02-%02d', 8 + $i), 'von' => $t[0], 'bis' => $t[1], 'platz' => $t[2]];
    return $o;
})(), 'mindest' => [['art' => 'mfa', 'name' => 'MFA', 'zahl' => 2]], 'lehr' => [
    ['name' => 'Mia Beispiel', 'art' => 'Famulatur', 'von' => '2027-03-01', 'bis' => '2027-03-26'],
    ['name' => 'Jonas Muster', 'art' => 'Blockpraktikum', 'von' => '2027-02-08', 'bis' => '2027-02-19'],
]], JSON_UNESCAPED_UNICODE));
Praxisherz\Core\Kalenderebenen::$ordner = $ebenenOrdner;
$r = $admin->get('/verwaltung/zeiten?ab=2026-12&von=2027-02-08&bis=2027-02-12'); echo str_pad('planer', 14) . $r->status . "\n"; if ($r->status === 200) seite('zeiten-planer', $r->body, $out, $css);
$r = $admin->get('/verwaltung/zeiten?zeit=monat&ab=2027-02'); echo str_pad('kal-monat', 14) . $r->status . "\n"; if ($r->status === 200) seite('zeiten-monat', $r->body, $out, $css);
$r = $admin->get('/verwaltung/zeiten?zeit=woche&woche=2027-02-08'); echo str_pad('kal-woche', 14) . $r->status . "\n"; if ($r->status === 200) seite('zeiten-woche', $r->body, $out, $css);
$r = $admin->get('/verwaltung/zeiten?e=' . $zid); echo str_pad('zeiten', 14) . $r->status . "\n"; if ($r->status === 200) seite('zeiten', $r->body, $out, $css);
// Praxisdrucker für den Aushang, der automatische Druck ist an
(new Praxisherz\Core\Aushang($env->db, $zt))->speichern(['tage' => '3', 'drucker' => 'Praxisdrucker', 'gross' => '1'], ['Praxisdrucker']);
$drucker = new Praxisherz\Core\Printers($env->db);
$admin->web = fn() => $admin->defaultWeb(null, null, null, null, $drucker);
$r = $admin->get('/verwaltung/zeiten?ansicht=dienst'); echo str_pad('bereitschaft', 14) . $r->status . "\n"; if ($r->status === 200) seite('bereitschaftsdienst', $r->body, $out, $css);
$r = $admin->get('/verwaltung/zeiten?ansicht=feiertage&jahr=2027'); echo str_pad('feiertage', 14) . $r->status . "\n"; if ($r->status === 200) seite('feiertage', $r->body, $out, $css);
foreach (['aushang' => '/verwaltung/zeiten?ansicht=aushang', 'karten' => '/verwaltung/sicherheit?bereich=karte'] as $name => $url) {
    $r = $admin->get($url); echo str_pad($name, 14) . $r->status . "\n"; if ($r->status === 200) seite($name, $r->body, $out, $css);
}
// Zuständigkeiten: wer kümmert sich um Impfungen, DMP und Abrechnung (Listen, die das Modul Auswertung anbietet)
Praxisherz\Core\Bereiche::$wurzel = $env->dir . '/spool';
mkdir($env->dir . '/spool/auswertung', 0700, true);
file_put_contents($env->dir . '/spool/auswertung/zustaendig-listen.json', json_encode(['format' => 1, 'zeit' => time(), 'marke' => '', 'listen' => ['dmp-ohne-termin', 'vorsorge', 'nachmelden'], 'zahlen' => ['dmp-ohne-termin' => 12, 'vorsorge' => 48, 'nachmelden' => 4]]));
[$eva] = $env->user('eva'); $env->users->setRoles($eva, ['MFA']);
$env->db->query("UPDATE users SET display='Eva Muster' WHERE id=?", [$eva]);
foreach ([$clara, $eva] as $uid) { $env->users->setAccess($uid, 'auswertung', false, $env->modules->rightIds('auswertung')); $env->users->setBasisRechte($uid, ['recall']); }
$zst = new Praxisherz\Core\Zustaendigkeiten($env->db, $env->users, $env->modules);
foreach ([['DMP', [$clara], $eva, ['dmp-ohne-termin']], ['Impfmanagement', [$clara, $eva], '', ['recall-impfung']], ['Vorsorge', [$eva], $clara, ['vorsorge']], ['Abrechnung', [$annaId], $bert, ['nachmelden']]] as [$n, $wer, $fuer, $listen])
    $zst->speichern(0, ['name' => $n, 'gruppe' => '', 'personen' => array_map('strval', $wer), 'vertretung' => (string)$fuer, 'listen' => $listen]);
$r = $admin->get('/verwaltung/zustaendigkeiten'); echo str_pad('zustaendig', 14) . $r->status . "\n"; if ($r->status === 200) seite('zustaendigkeiten', $r->body, $out, $css);
// Schutz prüfen: eingerichtete Praxis mit Sicherung auf dem Netzwerkspeicher; offen bleiben ein paar Punkte, die sich nur von Hand klären lassen
Praxisherz\Core\Backup::$state = $env->dir . '/sicherung'; Praxisherz\Core\Backup::$unit = $env->dir . '/s.path'; touch(Praxisherz\Core\Backup::$unit); mkdir(Praxisherz\Core\Backup::$state);
$nachts = strtotime('today 02:30');
file_put_contents(Praxisherz\Core\Backup::$state . '/status.json', json_encode(['eingerichtet' => $nachts - 90 * 86400, 'warnungen' => [], 'ziel' => ['art' => 'ziel', 'id' => 'nas', 'ordner' => 'praxisherz-sicherung', 'name' => 'NAS im Büro'], 'mail_an' => ['praxis@example.org'],
    'letzte_sicherung' => ['ok' => true, 'zeit' => $nachts], 'letzte_probe' => ['ok' => true, 'zeit' => $nachts - 20 * 86400]]));
Praxisherz\Core\ServerNeustart::$ordner = $env->dir . '/wartung'; Praxisherz\Core\ServerNeustart::$unit = $env->dir . '/n.timer'; touch(Praxisherz\Core\ServerNeustart::$unit); mkdir(Praxisherz\Core\ServerNeustart::$ordner);
file_put_contents($env->dir . '/wartung/schutz.json', json_encode(['zeit' => $nachts, 'verschluesselt' => false, 'ubuntu' => ['an' => true, 'lauf' => $nachts, 'offen' => 0]]));
file_put_contents($env->dir . '/wartung/neustart.json', json_encode(['einstellung' => 'sofort', 'noetig' => false, 'sicherheit' => false, 'letzter' => $nachts - 6 * 86400]));
file_put_contents(Updates::$state . '/status.json', json_encode(['state' => 'done', 'channel' => 'stable', 'checked_at' => time(), 'local' => [$env->config->version()], 'available' => []]));
$env->db->store('zuletzt.seit', date('Y-m-d', time() - 200 * 86400));
foreach ($env->db->query('SELECT id FROM users')->fetchAll() as $u) $env->db->store('zuletzt.' . $u['id'], date('Y-m-d'));
$avv = new Praxisherz\Core\Avv($env->db, $env->config->dataDir . '/avv');
foreach (['mail', 'sms', 'letterxpress'] as $v) $avv->setzen($v, 'erledigt', 'Anna Beispiel');
$bk = new Praxisherz\Core\Backup($env->db, $env->modules);
$admin->web = fn() => $admin->defaultWeb(null, $up, $con, $bk);
$r = $admin->get('/verwaltung/sicherheit?bereich=schutz'); echo str_pad('schutz', 14) . $r->status . "\n"; if ($r->status === 200) seite('schutz', $r->body, $out, $css);
$anon = new Browser($env);
seite('anmelden', $anon->get('/anmelden')->body, $out, $css);
echo "Seiten in $out\n";
