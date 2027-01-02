<?php
declare(strict_types=1);
// Hausbesuche im echten Browser: die echte Basis (Web) mit erfundenen Daten im Ordner $HB_DATEN. „php … init“ legt sie an, sonst Router für php -S (test_hausbesuche.py).
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{AuditLog, Auth, Bereiche, Besuchsdaten, Config, Database, Hausbesuche, Kontaktliste, Modules, Passkeys, Recall, Request, Secrets, Users, Verzeichnis, Zeiten};

$wurzel = dirname(__DIR__, 2);
$pfad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (str_starts_with($pfad, '/assets/') && is_file($f = "$wurzel/core/public$pfad") && !str_contains($pfad, '..')) {
    header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript')));
    readfile($f);
    return true;
}
date_default_timezone_set('Europe/Berlin');
if (getenv('HB_UHR')) require __DIR__ . '/uhr-vorschau.php';
$dir = (string)getenv('HB_DATEN');
$neu = ($argv[1] ?? '') === 'init';
if ($neu) {
    foreach (['', '/patienten', '/spool', '/spool/tasks', '/recall'] as $o) if (!is_dir($dir . $o)) mkdir($dir . $o, 0700, true);
    file_put_contents("$dir/secret.key", Secrets::generateKey());
    $alle = json_decode((string)shell_exec(escapeshellarg("$wurzel/core/bin/praxisherz-modul-pruefen") . ' --alle --json ' . escapeshellarg("$wurzel/modules")), true);
    file_put_contents("$dir/module.txt", serialize(array_values(array_filter($alle['modules'], fn($m) => in_array($m['module']['id'], ['tasks', 'telefon', 'dokumente', ...(getenv('HB_PERSONAL') ? ['personal'] : [])], true)))));
}
Verzeichnis::$ordner = "$dir/patienten"; Bereiche::$wurzel = "$dir/spool"; Praxisherz\Core\Qualifikationen::$ordner = "$dir/spool/personal"; Auth::$failDelay = 0;
Praxisherz\Core\Kalenderebenen::$ordner = "$dir/recall"; Recall::$meldungen = Recall::$ausgang = Recall::$sono = Recall::$dokumente = "$dir/recall"; Recall::$tagesstand = "$dir/recall/tag.json";
Praxisherz\Core\Overview::$platte = ['frei' => 9e11, 'gesamt' => 1e12];
Praxisherz\Core\Ziffern::$zusatz = ["$dir/zusatz"];
if ($neu) { mkdir("$dir/zusatz", 0700); hzv_beispiel("$dir/zusatz"); }
if (getenv('HB_KIM')) { require __DIR__ . '/kim-ergebnis.php'; kim_an("$dir/kimsuche"); if (!$neu) kim_vorschau(); }          // test_kim_suche.py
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
    [$id] = $env->user('carla');
    $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Carla Muster', $id]);
    $env->users->setRoles($id, ['MFA']);
    $env->users->setAccess($id, 'telefon', false, $env->modules->rightIds('telefon'));
    if (getenv('HB_KIM')) $env->users->setAccess($id, 'dokumente', false, ['fax']);
    foreach (['einarbeitung.aus.', 'tour.gesehen.'] as $k) $env->db->store($k . $id, '1');
    $env->db->store('neu.gelesen.' . $id, '99.0.0');
    $heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Anna');
    $wb = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => 'WB 1', 'telefon' => '030 5550120', 'fax' => ''], 'Anna');
    $pat = static fn(string $nr, string $vor, string $nach, string $geb, string $anschrift = '', string $tel = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'anschrift' => $anschrift, 'tel' => [$tel]], 'patient', 'Test');
    $erika = $pat('815', 'Erika', 'Musterfrau', '12.08.1935'); $udo = $pat('816', 'Udo', 'Beispielmann', '03.02.1938'); $kai = $pat('817', 'Kai', 'Probe', '09.09.1931');
    foreach ([[$erika, '12'], [$udo, '7'], [$kai, '3']] as [$p, $z]) Verzeichnis::heimSetzen($p, $heim, $wb, $z, 'Anna');
    $max = $pat('4711', 'Max', 'Mustermann', '01.04.1940', "Hauptstr. 5a\n12345 Musterstadt", '030 1234580'); $ina = $pat('818', 'Ina', 'Beispiel', '05.05.1944', "Dorfplatz 2\n12399 Beispielhausen", '030 1234590');
    $ohne = $pat('819', 'Otto', 'Muster', '06.06.1946', '', '030 1234591');
    $h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
    $d = $h->daten();
    $d->stockwerkSetzen($wb, '2');
    $d->speichern($max, ['wohnform' => 'wohnung', 'stock' => '3. OG', 'tuer' => 'links', 'klingel' => 'Musterfamilie', 'weg' => 'Eingang im Hof'], 'Carla Muster');
    $d->speichern($erika, ['pflegegrad' => 1, 'geri' => 'syndrom', 'palliativ' => Zeiten::plus(Zeiten::heute(), -40)], 'Carla Muster');
    Besuchsdaten::personSpeichern($env->db, $id, Besuchsdaten::personPruefen(['rolle' => 'mfa']));
    [$doc] = $env->user('beispiel');
    $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Dr. Beispiel', $doc]);
    Besuchsdaten::personSpeichern($env->db, $doc, Besuchsdaten::personPruefen(['rolle' => 'arzt', 'palli_zusatz' => '1']));
    $h->vormerken($erika, ['tag' => 'heute', 'grund' => 'Heute Nacht aus dem Bett gestürzt, Schmerzen an der Hüfte rechts', 'dringend' => true, 'mitnehmen' => ['Verbandmaterial'], 'danach' => 'Rezept', 'modul' => 'dokumente', 'kennung' => '3'], 'Carla Muster');
    $h->vormerken($udo, ['tag' => 'heute', 'grund' => 'Verbandwechsel', 'routine' => '4'], 'Carla Muster');
    $h->vormerken($max, ['tag' => 'heute', 'grund' => 'Blutdruck', 'modul' => 'telefon', 'kennung' => 'a1'], 'Carla Muster');
    $h->vormerken($ina, ['tag' => 'heute', 'grund' => 'Blutabnahme'], 'Carla Muster');
    $h->vormerken($ohne, ['tag' => '', 'grund' => 'Kontrolle nach dem Krankenhaus'], 'Carla Muster');
    (new Recall($env->db, new Zeiten($env->db), $dir, []))->vormerken($kai, 2, Zeiten::lang(Zeiten::heute()), 'Carla Muster');
    if (getenv('HB_LISTE')) {          // test_kontaktliste.py: eine gefüllte Liste, eine überfällige, eine leere
        $l = new Kontaktliste($env->db, $dir);
        $l->dazu($erika, ['text' => 'Rezept Metoprolol erneuern', 'modul' => 'telefon', 'kennung' => 'a1', 'woher' => 'Anliegen der Tochter'], 'Carla Muster');
        $l->dazu($erika, ['texte' => ['Neue Medikation laut Klinik eintragen', 'Blutbild kontrollieren'], 'modul' => 'dokumente', 'kennung' => '3', 'woher' => 'Brief der Kardiologie'], 'Carla Muster');
        $l->dazu($erika, ['text' => 'Verordnung Krankengymnastik mitbringen', 'faellig' => Zeiten::plus(Zeiten::heute(), 6)], 'Carla Muster');
        $l->dazu($udo, ['text' => 'Impfpass ansehen'], 'Carla Muster');
        $l->dazu($max, ['text' => 'Ergebnis der Magenspiegelung besprechen', 'modul' => 'dokumente', 'kennung' => '9'], 'Carla Muster');
        $p = new PDO("sqlite:$dir/kontaktliste.sqlite"); $p->exec('UPDATE punkte SET zeit = zeit - ' . (31 * 86400) . " WHERE rid IN ($udo, $max)"); $p = null;
        $l->merken();
        (new Recall($env->db, new Zeiten($env->db), $dir, []))->vormerken($erika, 2, Zeiten::lang(Zeiten::heute()), 'Carla Muster');
    }
    if (getenv('HB_AKTE')) {          // test_akte_karte.py: Karte „Medikamente und Impfungen“, zwei Testpatienten
        foreach (['/verb', '/probelesen'] as $o) mkdir($dir . $o, 0700, true);
        file_put_contents("$dir/verb/status.json", json_encode(['t2med_api' => ['frei' => true, 'wann' => 1], 't2med_akte' => ['an' => false, 'freigabe' => '', 'test' => ['815', '4711']]]));
        $env->db->query("INSERT INTO user_overrides(user_id,perm,allow) VALUES(?,'core:akte',1)", [$id]);
    }
    if (getenv('HB_DRUCKE')) {          // Ausdrucke aus T2med (Drucker „Hausbesuch“): Erika mit Plan und alter Impfliste, Max mit Plan, zwei ohne Patienten
        $env->db->query("INSERT OR IGNORE INTO user_overrides(user_id,perm,allow) VALUES(?,'core:akte',1)", [$id]);
        (require __DIR__ . '/ausdrucke-vorschau.php')($h->drucke($env->secrets));
    }
    $b = new Browser($env);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    file_put_contents("$dir/cookie", (string)$b->cookie);
    [$a, $aid] = admin_browser($env);          // für „Benutzer und Gruppen“; sonst mit Cookie als=admin
    foreach (['einarbeitung.aus.', 'tour.gesehen.'] as $k) $env->db->store($k . $aid, '1');
    $env->db->store('neu.gelesen.' . $aid, '99.0.0');
    file_put_contents("$dir/cookie-admin", (string)$a->cookie);
    if (getenv('HB_ENTFERNUNG')) {          // test_entfernung.py: Anschrift der Praxis, Versicherungen
        $env->db->store('praxis.anschrift', json_encode(['street' => 'Praxisweg 2', 'city' => '12345 Musterstadt', 'contact' => '']));
        Verzeichnis::speichern($max, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'versicherung' => 'gesetzlich', 'anschrift' => "Hauptstr. 5a\n12345 Musterstadt", 'tel' => ['030 1234580']], 'patient', 'Anna');
        Verzeichnis::speichern($ina, ['nummer' => '818', 'vorname' => 'Ina', 'nachname' => 'Beispiel', 'geburt' => '05.05.1944', 'versicherung' => 'privat', 'anschrift' => "Dorfplatz 2\n12399 Beispielhausen", 'tel' => ['030 1234590']], 'patient', 'Anna');
    }
    if (getenv('HB_ZIFFERN')) {          // Ziffern zum Hausbesuch: Versicherungen, Heim mit Vertrag; eingeschaltet wird im Test. Otto bleibt ohne Versicherung, Erikas Palliativ-Angabe ohne
        foreach ([[$erika, 'gesetzlich'], [$udo, 'hzv'], [$max, 'gesetzlich'], [$ina, 'privat']] as [$p, $v]) Verzeichnis::versicherungSetzen($p, $v, 'Anna');
        $d->speichern($udo, ['hzv' => 'aok'], 'Anna'); $d->speichern($erika, ['palliativ' => ''], 'Anna');
        $d->heimSpeichern($heim, ['koop' => 1, 'koop_ab' => '2026-01-01', 'kvb' => '2026-02-01'], 'Anna');
        Besuchsdaten::personSpeichern($env->db, $doc, Besuchsdaten::personPruefen(['rolle' => 'arzt', 'palli_zusatz' => '1', 'palli_kvb' => '2026-05-01']));
        $h->vormerken($ohne, ['tag' => 'heute'], 'Anna');
    }
    echo json_encode(['max' => $max, 'erika' => $erika, 'kai' => $kai, 'ohne' => $ohne, 'udo' => $udo, 'ina' => $ina, 'heim' => $heim, 'wb' => $wb, 'doc' => $doc]);
    return true;
}
if (!str_starts_with($pfad, '/verwaltung/') && !in_array($pfad, ['/', '/patienten/karte', '/patienten/akte', '/patienten/suche', '/patienten/kim-suche', '/patienten/kim-uebernehmen', '/patienten/wahl'], true) && !str_starts_with($pfad, '/patienten/ausdruck/')) { http_response_code(404); header('Content-Type: application/json'); echo '{}'; return true; }
$b = new Browser($env);
$verbindungen = null;
if (is_dir("$dir/probelesen")) {
    Praxisherz\Core\AkteProbe::$ordner = "$dir/probelesen"; Praxisherz\Core\Connections::$state = "$dir/verb";
    $verbindungen = new Praxisherz\Core\Connections($env->db);
}
$json = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
$r = $b->defaultWeb(connections: $verbindungen)->handle(new Request($_SERVER['REQUEST_METHOD'], $pfad, Request::strings($_GET), Request::strings($_POST), [Auth::COOKIE => (string)file_get_contents("$dir/cookie" . (($_COOKIE['als'] ?? '') === 'admin' || str_starts_with($pfad, '/verwaltung/benutzer') ? '-admin' : ''))],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test'] + ($json ? ['content-type' => 'application/json', 'x-praxisherz-suche' => (string)($_SERVER['HTTP_X_PRAXISHERZ_SUCHE'] ?? '')] : []), $b->ip, $json ? (string)file_get_contents('php://input') : ''));
http_response_code($r->status);
foreach ($r->headers as [$k, $v]) if (strcasecmp($k, 'Set-Cookie') !== 0) header("$k: $v");
echo $r->body;
return true;
