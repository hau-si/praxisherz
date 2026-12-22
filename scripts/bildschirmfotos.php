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
$reihe = ['kasse', 'terminzettel', 'signatur', 'qm', 'tasks', 'personal', 'fragebogen', 'telefon', 'dokumente', 'sono', 'homepage'];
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
foreach (['kasse', 'signatur', 'qm', 'tasks', 'personal', 'fragebogen', 'telefon', 'dokumente', 'sono', 'terminzettel', 'homepage'] as $id) if ($env->modules->has($id)) $env->users->setAccess($bert, $id, false, $env->modules->rightIds($id));
foreach (['kasse', 'signatur', 'tasks', 'fragebogen', 'telefon', 'dokumente'] as $id) if ($env->modules->has($id)) $env->users->setAccess($clara, $id, false, $env->modules->rightIds($id));
$env->user('dora');

function seite(string $name, string $html, string $out, string $css): void {
    $html = preg_replace('#<link rel="stylesheet" href="/assets/core.css[^"]*">#', '<style>' . $css . '</style>', $html);
    $html = preg_replace('#<script[^>]*></script>#', '', (string)$html);
    // Die Testumgebung heißt intern praxisherz.example.org; auf den Bildern steht der Servername von Praxisherz.
    $html = str_replace('praxisherz.example.org', 'praxisherz.example.org', (string)$html);
    file_put_contents($out . '/' . $name . '.html', $html);
}
$cases = ['start' => '/', 'benutzer' => '/verwaltung/benutzer', 'gruppen' => '/verwaltung/gruppen', 'konto' => '/konto', 'einrichtung' => '/verwaltung/einrichtung',
    ];
foreach ($cases as $name => $url) {
    $r = $admin->get($url);
    echo str_pad($name, 14) . $r->status . "\n";
    if ($r->status === 200) seite($name, $r->body, $out, $css);
}
// Verbindungen und Updates brauchen eigene Dienste (hier mit erfundenem Status statt der root-Dienste).
[$cenv, $con] = con_env(['mail' => ['art' => 'smtp', 'absender' => 'suite@example.org', 'host' => 'smtp.example.org', 'port' => 587, 'benutzer' => 'suite@example.org', 'passwort_gesetzt' => true],
    'ablage' => [['id' => 'steuerbuero', 'name' => 'Steuerbüro', 'art' => 'sftp', 'host' => 'nas.example.org', 'freigabe' => '', 'ordner' => 'praxisherz', 'passwort_gesetzt' => false]], 'letzte' => null,
    'uebersetzung_lokal' => ['zustand' => 'aus', 'meldung' => '', 'sprachen' => [], 'sprachen_neu' => [], 'auswahl' => ['en' => 'Englisch', 'uk' => 'Ukrainisch', 'tr' => 'Türkisch']]]);
if (count($echte) === count($reihe)) { $cenv->modules = Modules::fromArray($echte); $cenv->users = new Praxisherz\Core\Users($cenv->db, $cenv->secrets, $cenv->modules); $cenv->auth = new Praxisherz\Core\Auth($cenv->db, $cenv->users, $cenv->audit, '192.0.2.10'); }
[$cb, $cbId] = admin_browser($cenv, 'anna');
foreach (array_keys($cenv->modules->all()) as $id) $cenv->users->setAccess($cbId, $id, true, []);
$cb->web = fn() => $cb->defaultWeb(null, null, $con);
$r = $cb->get('/verwaltung/verbindungen'); echo str_pad('verbindungen', 14) . $r->status . "\n"; if ($r->status === 200) seite('verbindungen', $r->body, $out, $css);
Updates::$state = $env->dir . '/update'; mkdir(Updates::$state); Updates::$unit = $env->dir . '/praxisherz-update.path'; touch(Updates::$unit);
file_put_contents(Updates::$state . '/status.json', json_encode(['state' => 'done', 'channel' => 'beta', 'checked_at' => time(), 'local' => ['0.21.4-beta.1', $env->config->version()],
    'available' => ['core' => [['version' => '99.0.0-beta.1', 'prerelease' => true, 'notes' => "Beispiel für eine Versionsmitteilung (erfundene Daten).", 'published' => '2026-11-24', 'signed' => true]]]]));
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
Praxisherz\Core\Zeiten::$heute = '2026-12-01';
$zt = new Praxisherz\Core\Zeiten($env->db);
$zt->wocheSpeichern(['mo' => '08:00-12:00, 14:00-18:00', 'di' => '08:00-12:00, 14:00-18:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00, 14:00-19:00', 'fr' => '08:00-13:00'],
    ['mo' => '08:00-11:30, 14:00-17:00', 'di' => '08:00-11:30, 14:00-17:00', 'mi' => '08:00-11:30', 'do' => '08:00-11:30, 14:00-18:00', 'fr' => '08:00-12:00']);
$pa = $zt->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789']);
$pb = $zt->praxisSpeichern(['name' => 'Hausarztpraxis Max Mustermann', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 98765']);
$zid = $zt->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1',
    'v_von' => ['2026-12-23', '2027-01-02'], 'v_bis' => ['2026-12-31', '2027-01-03'], 'v_praxis' => [$pa, $pb]]);
$zt->ereignisSpeichern(['art' => 'fortbildung', 'titel' => 'Fortbildung Dr. Beispiel', 'von' => '2026-12-11', 'homepage' => '1', 'telefon' => '1', 'v_praxis' => [$pb]]);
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
$r = $admin->get('/verwaltung/zeiten?ansicht=dienst'); echo str_pad('bereitschaft', 14) . $r->status . "\n"; if ($r->status === 200) seite('bereitschaftsdienst', $r->body, $out, $css);
$r = $admin->get('/verwaltung/zeiten?ansicht=feiertage&jahr=2027'); echo str_pad('feiertage', 14) . $r->status . "\n"; if ($r->status === 200) seite('feiertage', $r->body, $out, $css);
foreach (['aushang' => '/verwaltung/zeiten?ansicht=aushang', 'karten' => '/verwaltung/sicherheit?bereich=karte'] as $name => $url) {
    $r = $admin->get($url); echo str_pad($name, 14) . $r->status . "\n"; if ($r->status === 200) seite($name, $r->body, $out, $css);
}
// Praxis → Patienten: erfundenes Verzeichnis (Telefonbuch, Kontakte, Versandwünsche)
Praxisherz\Core\Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$pid = Praxisherz\Core\Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'geschlecht' => 'male', 'tel' => ['030 1234580', '0170 1234567'],
    'tel_art' => ['', 'Mobil'], 'email' => 'max.mustermann@example.org', 'rechnung' => 'mail', 'dokumente' => 'mail', 'passwort' => 'sms'], 'patient', 'Clara Beispiel');
Praxisherz\Core\Verzeichnis::einwilligungSetzen($pid, 'ja', 'muendlich', 'Clara Beispiel');
Praxisherz\Core\Verzeichnis::versicherungSetzen($pid, 'privat', 'Clara Beispiel');       // zeigt auch „Abrechnung über PVS“
Praxisherz\Core\Verzeichnis::einwilligungSetzen($pid, 'ja', 'hand', 'Clara Beispiel', null, 'abrechnung');
foreach ([['4712', 'Erika', 'Musterfrau', '12.05.1985', '030 1234590'], ['4713', 'Erik', 'Musterfrau', '30.09.1983', '030 1234590'], ['4714', 'Jonas', 'Beispiel', '03.02.1992', '0171 7654321']] as [$nr, $v, $n, $g, $t]) {
    Praxisherz\Core\Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $v, 'nachname' => $n, 'geburt' => $g, 'tel' => [$t]], 'patient', 'Clara Beispiel');
}
Praxisherz\Core\Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'tel' => ['030 1234591']], 'fest', 'Clara Beispiel');
$r = $admin->get('/verwaltung/patienten?art=patient&id=' . $pid); echo str_pad('patienten', 14) . $r->status . "\n"; if ($r->status === 200) seite('patienten', $r->body, $out, $css);
$anon = new Browser($env);
seite('anmelden', $anon->get('/anmelden')->body, $out, $css);
echo "Seiten in $out\n";
