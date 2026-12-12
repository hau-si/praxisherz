<?php
// Terminzettel, Signatur, QM, Aufgaben (tasks), Telefon, Homepage, Fragebogen, Personal und Sono lokal ansehen (nur für Bildschirmfotos, erfundene Daten): php -S 127.0.0.1:8098 scripts/modul-vorschau/router.php
// Daten je Modul in $VORSCHAU_DATEN/<modul> (Standard /tmp/modul-vorschau), angelegt mit scripts/modul-vorschau/init.php.
$root = dirname(__DIR__, 2);
$daten = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/')) {
    $f = $root . '/core/public' . $path;
    if (is_file($f)) { header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript'))); readfile($f); return true; }
}
if (!preg_match('#^/(terminzettel|signatur|qm|tasks|telefon|homepage|fragebogen|personal|sono|dokumente)(/|$)#', $path, $m)) { http_response_code(404); echo 'nur /terminzettel, /signatur, /qm, /tasks, /telefon, /homepage, /fragebogen und /personal'; return true; }
$modul = $m[1];
$menu = rawurlencode(json_encode(['apps' => ['/kasse/' => 'Kasse', '/terminzettel/' => 'Terminzettel', '/signatur/' => 'Signatur', '/qm/' => 'QM', '/tasks/' => 'Aufgaben', '/telefon/' => 'Telefon', '/homepage/' => 'Homepage', '/fragebogen/' => 'Fragebogen', '/personal/' => 'Personal', '/sono/' => 'Sono', '/dokumente/' => 'Dokumente'],
    'ids' => ['/kasse/' => 'kasse', '/terminzettel/' => 'terminzettel', '/signatur/' => 'signatur', '/qm/' => 'qm', '/tasks/' => 'tasks', '/telefon/' => 'telefon', '/homepage/' => 'homepage', '/fragebogen/' => 'fragebogen', '/personal/' => 'personal', '/sono/' => 'sono', '/dokumente/' => 'dokumente'], 'admin' => true, 'login' => 'anna', 'farbe' => ($_GET['als'] ?? '') === 'carla' ? 4 : 3]));
// Erfundene Personen für „Vorlegen“ (QM); Anmeldung als „anna“ bzw. mit ?als=carla als MFA ohne Schreibrechte.
$_SERVER['KIENZLE_PERSONEN'] = rawurlencode(json_encode([['l' => 'anna', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => [], 'f' => 3],
    ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen', 'schreiben'], 'f' => 2], ['l' => 'carla', 'n' => 'Carla Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen'], 'f' => 4],
    ['l' => 'dana', 'n' => 'Dana Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']], ['l' => 'emil', 'n' => 'Emil Muster', 'g' => ['Auszubildende'], 'a' => false, 'r' => ['lesen']]]));
// Aufgaben (tasks): mit ?als=carla als MFA (abhaken und Gerätebuch pflegen), sonst als Admin des Moduls.
if ($m[1] === 'tasks' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['KIENZLE_BENUTZER' => 'carla', 'KIENZLE_NAME' => 'Carla%20Muster', 'KIENZLE_ROLLE' => 'mitarbeiter', 'KIENZLE_RECHTE' => 'abhaken,geraete,vorrat'];
// Personal: mit ?als=carla als MFA (nur der eigene Bereich), sonst als Praxisleitung.
if ($m[1] === 'personal' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['KIENZLE_BENUTZER' => 'carla', 'KIENZLE_NAME' => 'Carla%20Muster', 'KIENZLE_ROLLE' => 'mitarbeiter', 'KIENZLE_RECHTE' => 'eigenes'];
if ($m[1] === 'qm' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['KIENZLE_BENUTZER' => 'carla', 'KIENZLE_NAME' => 'Carla%20Muster', 'KIENZLE_ROLLE' => 'mitarbeiter', 'KIENZLE_RECHTE' => 'lesen'];
$_SERVER += ['KIENZLE_BENUTZER' => 'anna', 'KIENZLE_NAME' => $modul === 'qm' ? 'Dr.%20med.%20Erika%20Beispiel' : 'Anna Beispiel', 'KIENZLE_ROLLE' => 'admin', 'KIENZLE_RECHTE' => '', 'KIENZLE_CSRF' => 'x', 'KIENZLE_PFAD' => '/' . $modul,
    'KIENZLE_MENUE' => $menu, 'KIENZLE_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Musterstadt']))];
putenv('KIENZLE_DATEN=' . $daten . '/' . $modul);
putenv('KIENZLE_SUITE_HILFE=' . $root . '/core/php/modul/Kienzle.php');
// Telefon ohne laufendes Asterisk und mit eigenem Modulschlüssel; Fax: Austauschordner von Dokumente und Telefon (nur Vorschau).
putenv('KIENZLE_AUSTAUSCH=' . $daten . '/austausch');
putenv('KIENZLE_DOKUMENTE_TELEFON=' . $daten . '/austausch/dokumente_telefon');
// Dienstplan (Personal) und Arbeitsplätze (Aufgaben) teilen sich einen Austauschordner.
putenv('KIENZLE_AUSTAUSCH_FRAGEBOGEN=' . $daten . '/austausch/fragebogen_qm');   // QM liest die Zahlen der Patientenbefragung
putenv('KIENZLE_PERSONAL_AUSTAUSCH=' . $daten . '/austausch/personal_tasks');
putenv('KIENZLE_TASKS_AUSTAUSCH=' . $daten . '/austausch/personal_tasks');
putenv('KIENZLE_ASTERISK=' . $root . '/scripts/modul-vorschau/asterisk-vorschau');   // Ersatz: meldet eine laufende Anlage (erfunden)
putenv('KIENZLE_PROGRAMM=' . $root . '/modules/telefon');
if ($modul === 'telefon') {
    require_once $root . '/core/php/modul/Kienzle.php';
    $GLOBALS['tf_test_modul'] = new KienzleModul('telefon', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
    // Seite „Anrufe“: erfundener Stand statt der Verbindung zur Anlage (ein Gespräch, ein Telefon klingelt, zwei Wartende).
    require_once $root . '/modules/telefon/src/bootstrap.php';
    KienzleTelefon\Anrufe::$ami = static fn(string $name, array $felder): array => match ($name) {
        'DeviceStateList' => [['event' => 'DeviceStateChange', 'device' => 'PJSIP/201', 'state' => 'INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/202', 'state' => 'RINGING'],
            ['event' => 'DeviceStateChange', 'device' => 'PJSIP/203', 'state' => 'NOT_INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/204', 'state' => 'NOT_INUSE']],
        'CoreShowChannels' => [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/201-00000001', 'connectedlinenum' => '0301234580', 'duration' => '00:03:12', 'channelstatedesc' => 'Up'],
            ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/kfx-leitung-00000003', 'context' => 'kienzlefon-ivr', 'duration' => '00:00:20', 'channelstatedesc' => 'Up']],
        'QueueStatus' => [['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '1', 'calleridnum' => '01701234567', 'wait' => '74'],
            ['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '2', 'calleridnum' => '0301234581', 'wait' => '21']],
        default => [['response' => 'Success']],
    };
}
if ($modul === 'homepage') {
    // Öffnungszeiten der Basis aus $daten/verbindungen/homepage.json (von init.php erfunden)
    require_once $root . '/core/php/modul/Kienzle.php';
    $GLOBALS['hp_test_modul'] = new KienzleModul('homepage', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
}
if ($modul === 'personal') {
    require_once $root . '/core/php/modul/Kienzle.php';
    $GLOBALS['pe_test_modul'] = new KienzleModul('personal', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
}
if ($modul === 'fragebogen') {
    require_once $root . '/core/php/modul/Kienzle.php';
    $GLOBALS['fb_test_modul'] = new KienzleModul('fragebogen', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
}
if ($modul === 'dokumente') {
    // ?als=carla = Anmeldung (MFA), sonst Ärztin mit allen Rechten
    require_once $root . '/core/php/modul/Kienzle.php';
    if (($_GET['als'] ?? '') === 'carla') $_SERVER = ['KIENZLE_BENUTZER' => 'carla', 'KIENZLE_NAME' => 'Carla%20Muster', 'KIENZLE_ROLLE' => 'mitarbeiter', 'KIENZLE_RECHTE' => 'eingang'] + $_SERVER;
    else $_SERVER['KIENZLE_NAME'] = 'Dr.%20med.%20Erika%20Beispiel';
    $GLOBALS['dk_test_modul'] = new KienzleModul('dokumente', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
}
if ($modul === 'sono') {
    // ?als=carla = MFA (nur Aufträge anlegen und Bilder ansehen), sonst Ärztin mit allen Rechten; Arbeitsplatz „Sono-Zimmer“ (erfunden)
    require_once $root . '/core/php/modul/Kienzle.php';
    $_SERVER['KIENZLE_ARBEITSPLATZ'] = rawurlencode(json_encode(['id' => 'platz-sono', 'name' => 'Sono-Zimmer', 'online' => true]));
    $_SERVER['SERVER_ADDR'] = '192.0.2.10';
    if (($_GET['als'] ?? '') === 'carla') $_SERVER = ['KIENZLE_BENUTZER' => 'carla', 'KIENZLE_NAME' => 'Carla%20Muster', 'KIENZLE_ROLLE' => 'mitarbeiter', 'KIENZLE_RECHTE' => 'auftrag'] + $_SERVER;
    else $_SERVER['KIENZLE_NAME'] = 'Dr.%20med.%20Erika%20Beispiel';
    $GLOBALS['sono_test_modul'] = new KienzleModul('sono', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel');
}
// Die Terminzettel-Hilfe nimmt den Pfad von Praxisherz-Hilfe nur in der CLI aus der Umgebung: hier (php -S) von Hand setzen.
require_once $root . '/modules/' . $modul . '/src/bootstrap.php';
// Personal: fester Augenblick am Vormittag, damit Stempeluhr und Bilder zu jeder Tageszeit gleich aussehen.
if ($modul === 'personal') KienzlePersonal\Zeiten::$jetzt = strtotime(date('Y-m-d') . ' 11:40:00');
if ($modul === 'terminzettel') KienzleTerminzettel\Seite::$helper = $root . '/core/php/modul/Kienzle.php';
require $root . '/modules/' . $modul . '/public/index.php';
