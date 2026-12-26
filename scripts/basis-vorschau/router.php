<?php
declare(strict_types=1);
// Basis mit echtem JavaScript ansehen (nur für Bildschirmfotos, erfundene Daten): Startseite, Hausbesuche, Recall und Verzeichnis.
// BASIS_DATEN=<Ordner> php scripts/basis-vorschau/router.php init legt die Daten an, danach BASIS_DATEN=<Ordner> php -S 127.0.0.1:8097 scripts/basis-vorschau/router.php
// Die Hinweise der Module („Heute“) reicht scripts/bildschirmfotos-seiten.py aus der Modul-Vorschau weiter.
$wurzel = dirname(__DIR__, 2);
require $wurzel . '/tests/php/lib.php';
require $wurzel . '/tests/php/browser.php';

use Praxisherz\Core\{AuditLog, Auth, Bereiche, Config, Database, Hausbesuche, Modules, Passkeys, Recall, Request, Secrets, Users, Verzeichnis, Zeiten};

$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
// Ankündigung und Sitzung (core.js): in der Vorschau gibt es keine
if ($pfad === '/sitzung/stand') { header('Content-Type: application/json'); echo '{"rest":0,"ankuendigung":null}'; exit; }
if (str_starts_with($pfad, '/assets/') && !str_contains($pfad, '..') && is_file($f = "$wurzel/core/public$pfad")) {
    header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript')));
    readfile($f);
    return true;
}
date_default_timezone_set('Europe/Berlin');
$dir = (string)getenv('BASIS_DATEN');
$neu = ($argv[1] ?? '') === 'init';
if ($neu) {
    foreach (['', '/patienten', '/spool', '/recall', '/recall/leer', '/kalender'] as $o) if (!is_dir($dir . $o)) mkdir($dir . $o, 0700, true);
    file_put_contents("$dir/secret.key", Secrets::generateKey());
    $alle = json_decode((string)shell_exec(escapeshellarg("$wurzel/core/bin/praxisherz-modul-pruefen") . ' --alle --json ' . escapeshellarg("$wurzel/modules")), true);
    file_put_contents("$dir/module.txt", serialize(array_values(array_filter($alle['modules'], static fn(array $m): bool => $m['module']['id'] !== 'beispiel'))));
}
Verzeichnis::$ordner = "$dir/patienten"; Bereiche::$wurzel = "$dir/spool"; Auth::$failDelay = 0;
Praxisherz\Core\Kalenderebenen::$ordner = "$dir/kalender";
Recall::$meldungen = "$dir/recall"; Recall::$ausgang = Recall::$sono = Recall::$dokumente = "$dir/recall/leer"; Recall::$tagesstand = "$dir/recall/tag.json";
Praxisherz\Core\Overview::$platte = ['frei' => 9e11, 'gesamt' => 1e12];
$env = (new ReflectionClass(Env::class))->newInstanceWithoutConstructor();
$env->dir = $dir;
$env->config = Config::fromArray(['hostnames' => ['praxisherz.example.org'], 'data_dir' => $dir, 'secret_key' => "$dir/secret.key", 'modules' => "$dir/modules.json", 'practice' => 'Praxis Dr. Beispiel']);
$env->db = new Database($dir);
if ($neu) $env->db->migrate();
$env->secrets = Secrets::fromFile("$dir/secret.key");
$env->modules = Modules::fromArray(unserialize((string)file_get_contents("$dir/module.txt"), ['allowed_classes' => false]));
$env->users = new Users($env->db, $env->secrets, $env->modules);
$env->audit = new AuditLog($dir);
$env->auth = new Auth($env->db, $env->users, $env->audit, '192.0.2.10');
$env->passkeys = new Passkeys($env->db, 'praxisherz.example.org', 'Praxisherz');
if ($neu) {
    [$carla] = $env->user('carla');
    $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Carla Muster', $carla]);
    $env->users->setRoles($carla, ['MFA']);
    foreach (array_keys($env->modules->all()) as $id) $env->users->setAccess($carla, $id, false, $env->modules->rightIds($id));
    foreach (['einarbeitung.aus.', 'tour.gesehen.'] as $k) $env->db->store($k . $carla, '1');
    $env->db->store('neu.gelesen.' . $carla, '99.0.0');
    (new Zeiten($env->db))->wocheSpeichern(array_fill_keys(['mo', 'di', 'do'], '08:00-12:00, 14:00-18:00') + ['mi' => '08:00-12:00', 'fr' => '08:00-13:00'], []);
    // Kalender aus dem Modul Personal: Dana fehlt heute, Carla arbeitet am Empfang
    $heute = Zeiten::heute();
    file_put_contents("$dir/kalender/kalender.json", json_encode(['format' => 1, 'von' => Zeiten::plus($heute, -30), 'bis' => Zeiten::plus($heute, 300), 'personen' => [['name' => 'Carla Muster', 'login' => 'carla'], ['name' => 'Dana Beispiel', 'login' => 'dana']],
        'team' => [['name' => 'Dana Beispiel', 'login' => 'dana', 'art' => 'urlaub', 'halb' => '', 'von' => $heute, 'bis' => Zeiten::plus($heute, 3)]], 'lehr' => [], 'mindest' => [],
        'dienste' => [['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => $heute, 'von' => 450, 'bis' => 780, 'platz' => 'Empfang'], ['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'mfa', 'tag' => $heute, 'von' => 840, 'bis' => 1020, 'platz' => 'Labor']]], JSON_UNESCAPED_UNICODE));
    // Verzeichnis: Patienten mit und ohne Heim, feste Einträge
    Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Carla Muster');
    $wb = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => 'WB 1', 'telefon' => '030 5550120', 'fax' => ''], 'Carla Muster');
    foreach ([['Apotheke am Markt', 'apotheke', '030 1234591'], ['Labor Beispiel', 'labor', '030 1234594'], ['Klinik Musterstadt', 'krankenhaus', '030 1234571']] as [$n, $s, $t]) Verzeichnis::speichern(0, ['name' => $n, 'kurz' => '', 'symbol' => $s, 'telefon' => $t, 'fax' => ''], 'fest', 'Carla Muster');
    $rid = [];
    foreach ([['4711', 'Max', 'Mustermann', '01.04.1970', 'male', "Hauptstr. 5a\n12345 Musterstadt", '030 1234580', 'privat'], ['815', 'Erika', 'Musterfrau', '12.08.1935', 'female', '', '', 'hzv'], ['816', 'Udo', 'Beispielmann', '03.02.1938', 'male', '', '', 'hzv'],
        ['817', 'Kai', 'Probe', '09.09.1931', 'male', '', '', 'gesetzlich'], ['818', 'Ina', 'Beispiel', '05.05.1944', 'female', "Dorfplatz 2\n12399 Beispielhausen", '030 1234590', 'hzv'], ['819', 'Otto', 'Muster', '06.06.1946', 'male', "Am Bach 11\n12345 Musterstadt", '030 1234595', 'gesetzlich'],
        ['820', 'Lena', 'Beispiel', '02.11.1982', 'female', '', '0170 7654323', 'gesetzlich'], ['821', 'Jonas', 'Beispiel', '14.02.1968', 'male', '', '0170 7654321', 'hzv'], ['822', 'Petra', 'Muster', '21.06.1964', 'female', '', '0170 7654324', 'hzv'], ['823', 'Paul', 'Probst', '19.09.1961', 'male', '', '0170 7654325', 'gesetzlich'],
        ['824', 'Berta', 'Beispiel', '03.03.1938', 'female', '', '', 'hzv'], ['825', 'Erik', 'Musterfrau', '30.09.1983', 'male', '', '0170 7654322', 'privat'], ['826', 'Tom', 'Beispiel', '03.03.1962', 'male', '', '0170 7654326', 'gesetzlich']] as [$nr, $vor, $nach, $geb, $g, $adr, $tel, $art]) {
        $rid[$nr] = Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'geschlecht' => $g, 'anschrift' => $adr, 'tel' => $tel === '' ? [] : [$tel], 'tel_art' => ['']]
            + ($nr === '4711' ? ['tel' => ['030 1234580', '0170 1234567'], 'tel_art' => ['Privat', ''], 'handy' => '0170 1234567', 'email' => 'max.mustermann@example.org', 'rechnung' => 'mail', 'dokumente' => 'mail', 'passwort' => 'sms'] : []), 'patient', 'Carla Muster');
        Verzeichnis::versicherungSetzen($rid[$nr], $art, 'Carla Muster');
    }
    Verzeichnis::einwilligungSetzen($rid['4711'], 'ja', 'fragebogen', 'Fragebogen');
    Verzeichnis::einwilligungSetzen($rid['4711'], 'ja', 'hand', 'Carla Muster', null, 'abrechnung');
    foreach ([['815', '12'], ['816', '7'], ['817', '3'], ['824', '9']] as [$nr, $zimmer]) Verzeichnis::heimSetzen($rid[$nr], $heim, $wb, $zimmer, 'Carla Muster');
    // Liste aus T2med eingelesen, Einwilligungen liegen vor
    foreach (['email', 'sms', 'erinnerung'] as $art) foreach ($art === 'email' ? ['821', '822'] : ['4711', '820', '821', '822', '823', '826', '817'] as $nr) Verzeichnis::einwilligungSetzen($rid[$nr], 'ja', 'fragebogen', 'Fragebogen', null, $art);
    $pat = new PDO('sqlite:' . Verzeichnis::datei());
    $pat->exec("UPDATE patienten SET quelle = 't2med', hand = 0 WHERE art = 'patient'");
    $pat = null;
    // Hausbesuche von heute: Heim und zu Hause, einer dringend
    $h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
    $h->vormerken($rid['815'], ['tag' => 'heute', 'grund' => 'Heute Nacht aus dem Bett gestürzt, Schmerzen an der Hüfte rechts', 'dringend' => true, 'mitnehmen' => ['Verbandmaterial'], 'danach' => 'Rezept', 'modul' => 'dokumente', 'kennung' => '3'], 'Carla Muster');
    $h->vormerken($rid['816'], ['tag' => 'heute', 'grund' => 'Verbandwechsel', 'routine' => '4'], 'Carla Muster');
    $h->vormerken($rid['818'], ['tag' => 'heute', 'grund' => 'Blutabnahme'], 'Carla Muster');
    $h->vormerken($rid['819'], ['tag' => 'heute', 'grund' => 'Blutdruck, Kontrolle nach dem Krankenhaus'], 'Carla Muster');
    // Recall: fällige und spätere Kontrollen, eine Handynummer fehlt
    $r = new Recall($env->db, new Zeiten($env->db), $dir, []);
    $tage = static fn(int $n): string => Zeiten::lang(Zeiten::plus($heute, $n));
    $anlass = array_keys($r->anlaesse());
    foreach ([['4711', 0, -20], ['821', 0, -5], ['822', 0, 0], ['820', 0, 25], ['823', 1, -12], ['826', 1, -3], ['817', 1, 12], ['825', 2, -8], ['824', 2, 40], ['822', 3, -30], ['821', 3, 60]] as [$nr, $a, $n]) if (isset($anlass[$a])) $r->vormerken($rid[$nr], $anlass[$a], $tage($n), 'Carla Muster');
    file_put_contents("$dir/recall/recall-briefkasten.json", json_encode(['format' => 1, 'abbestellen' => true, 'url' => 'https://briefkasten.example.org', 'zeit' => time() + 86400]));   // immer „frisch“
    // Ein paar sind schon erinnert (vor einer Woche), andere waren inzwischen da
    $db = new PDO('sqlite:' . $dir . '/recall.sqlite');
    foreach ([['822', 0, 'gesendet'], ['820', 0, 'erledigt'], ['823', 1, 'gesendet'], ['821', 3, 'erledigt']] as [$nr, $a, $was]) {
        $s = $db->prepare('SELECT id FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER)');
        $s->execute([$rid[$nr], $anlass[$a]]);
        $id = (int)$s->fetchColumn(); $s = null;
        if ($was === 'erledigt') $r->schritt($id, 'erledigt', 'Carla Muster');
        else $db->prepare("UPDATE posten SET stand = 'gesendet', weg = 'sms', gesendet = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)")->execute([time() - 7 * 86400, $id]);
    }
    $db = null;
    // Zuständigkeiten: Carla kümmert sich um DMP und Impfungen (Karte auf der Startseite), Zahlen der Auswertung erfunden
    if (!is_dir("$dir/spool/auswertung")) mkdir("$dir/spool/auswertung", 0700);
    file_put_contents("$dir/spool/auswertung/zustaendig-listen.json", json_encode(['format' => 1, 'zeit' => time(), 'marke' => '', 'listen' => ['dmp-ohne-termin', 'vorsorge', 'nachmelden'], 'zahlen' => ['dmp-ohne-termin' => 12, 'vorsorge' => 48, 'nachmelden' => 4]]));
    $zst = new Praxisherz\Core\Zustaendigkeiten($env->db, $env->users, $env->modules);
    foreach (['DMP' => [], 'Impfmanagement' => ['recall-impfung']] as $n => $l) $zst->speichern(0, ['name' => $n, 'gruppe' => '', 'personen' => [(string)$carla], 'vertretung' => '', 'listen' => $l]);
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    file_put_contents("$dir/cookie", (string)$b->cookie);
    echo json_encode($rid);
    return true;
}
$b = new Browser($env);
$json = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
$r = $b->defaultWeb()->handle(new Request($_SERVER['REQUEST_METHOD'], $pfad, Request::strings($_GET), Request::strings($_POST), [Auth::COOKIE => (string)file_get_contents("$dir/cookie")],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Vorschau'] + ($json ? ['content-type' => 'application/json'] : []), $b->ip, $json ? (string)file_get_contents('php://input') : ''));
http_response_code($r->status);
foreach ($r->headers as [$k, $v]) if (strcasecmp($k, 'Set-Cookie') !== 0) header("$k: $v");
echo $r->body;
return true;
