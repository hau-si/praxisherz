<?php
// Terminzettel, Signatur, QM, Aufgaben (tasks), Telefon, Homepage, Fragebogen, Personal und Sono lokal ansehen (nur für Bildschirmfotos, erfundene Daten): php -S 127.0.0.1:8098 scripts/modul-vorschau/router.php
// Daten je Modul in $VORSCHAU_DATEN/<modul> (Standard /tmp/modul-vorschau), angelegt mit scripts/modul-vorschau/init.php.
$root = dirname(__DIR__, 2);
$daten = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
$fristenOrdner = $daten; require __DIR__ . '/fristen.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Ankündigung und Sitzung (core.js): in der Vorschau gibt es keine
if ($path === '/sitzung/stand') { header('Content-Type: application/json'); echo '{"rest":0,"ankuendigung":null}'; exit; }
if (str_starts_with($path, '/assets/')) {
    $f = $root . '/core/public' . $path;
    if (is_file($f)) { header('Content-Type: ' . (str_ends_with($f, '.css') ? 'text/css' : (str_ends_with($f, '.svg') ? 'image/svg+xml' : 'text/javascript'))); readfile($f); return true; }
}
// Patientenkarte: Antwort der Basis (POST /patienten/karte) mit dem erfundenen Verzeichnis; antwortende Module wie in ihren module.toml.
if ($path === '/patienten/karte') {
    spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
    Praxisherz\Core\Verzeichnis::$ordner = $daten . '/patienten';
    $ein = (array)json_decode((string)file_get_contents('php://input'), true);
    // Recall nur, wenn init-recall.php ihn angelegt hat; Meldungen aus Dokumente holt die Vorschau gleich hier (sonst der Dienst praxisherz-recall)
    $recall = !is_dir("$daten/recall") ? null : static function () use ($daten): Praxisherz\Core\Recall {
        date_default_timezone_set('Europe/Berlin');
        Praxisherz\Core\Recall::$dokumente = "$daten/dokumente-recall";
        $db = new Praxisherz\Core\Database("$daten/recall");
        $r = new Praxisherz\Core\Recall($db, new Praxisherz\Core\Zeiten($db), "$daten/recall");
        $r->briefMeldungen();
        return $r;
    };
    // Hausbesuche nur, wenn es den Ordner gibt (tests/browser/test_hausbesuche.py)
    $besuche = !is_dir("$daten/hausbesuche") ? null : static function () use ($daten): Praxisherz\Core\Hausbesuche {
        date_default_timezone_set('Europe/Berlin');
        Praxisherz\Core\Bereiche::$wurzel = "$daten/hausbesuche/spool";
        $db = new Praxisherz\Core\Database("$daten/hausbesuche");
        $db->migrate();
        return new Praxisherz\Core\Hausbesuche($db, new Praxisherz\Core\Zeiten($db), "$daten/hausbesuche");
    };
    // Liste „Für den nächsten Kontakt“ nur, wenn es den Ordner gibt (tests/browser/test_kontaktliste.py); Stand für die Module in kontaktliste/spool/<modul>
    $liste = !is_dir("$daten/kontaktliste") ? null : static function (bool $anlegen) use ($daten): ?Praxisherz\Core\Kontaktliste {
        date_default_timezone_set('Europe/Berlin');
        if (!$anlegen && !is_file("$daten/kontaktliste/kontaktliste.sqlite")) return null;
        Praxisherz\Core\Bereiche::$wurzel = "$daten/kontaktliste/spool";
        $db = new Praxisherz\Core\Database("$daten/kontaktliste");
        $db->migrate();
        return new Praxisherz\Core\Kontaktliste($db, "$daten/kontaktliste");
    };
    $karte = new Praxisherz\Core\PatientenKarte(true, true, $recall, null, $besuche, $liste);
    header('Content-Type: application/json');
    $rid = ($ein['modul'] ?? '') === 'core' && is_int($ein['rid'] ?? null) ? $ein['rid'] : 0;
    try {
        if (($ein['aktion'] ?? '') !== '') { echo json_encode(['ok' => true] + $karte->aktion($ein, 'Anna Beispiel', $rid), JSON_UNESCAPED_UNICODE); return true; }
        $da = array_values(array_filter(array_merge(['kasse', 'telefon', 'kalender', 'dokumente', 'fragebogen', 'signatur', 'sono'], getenv('VORSCHAU_AUSWERTUNG_DMP') ? ['auswertung'] : []),
            static fn(string $m): bool => ($m !== 'kasse' || (string)getenv('VORSCHAU_KASSE') !== '') && ($m !== 'kalender' || ((in_array($ein['modul'] ?? '', ['telefon', 'kalender'], true) || is_dir("$daten/zettel")) && ($_COOKIE['vorschau_ohne'] ?? '') !== 'kalender'))));
        echo json_encode(['module' => array_map(static fn(string $m): array => ['id' => $m, 'name' => ucfirst($m), 'pfad' => '/' . $m, 'csrf' => 'x'], $da), 'verzeichnis' => $stand = $rid ? $karte->standVon($rid, (array)($ein['patient'] ?? [])) : $karte->stand((array)($ein['patient'] ?? []))]
            + (!$stand && !$rid && $karte->aufnehmbar((array)($ein['patient'] ?? [])) ? ['aufnehmen' => true] : []), JSON_UNESCAPED_UNICODE);
    } catch (InvalidArgumentException $e) { http_response_code(422); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
    return true;
}
// „Vertretungspatient“ auf der Übersicht (Web::patienten, tests/browser/test_vertretung.py)
if ($path === '/verwaltung/patienten' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'vertretung') {
    spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
    Praxisherz\Core\Verzeichnis::$ordner = $daten . '/patienten';
    if (($j = (int)getenv('PRAXISHERZ_AUSWERTUNG_JETZT')) > 0) Praxisherz\Core\Verzeichnis::$quartal = date('Y', $j) . '-' . intdiv((int)date('n', $j) + 2, 3);
    if ($_POST['an'] === 'hzv') Praxisherz\Core\Verzeichnis::vertretungHzvSetzen((int)$_POST['rid'], (string)$_POST['hzv'], 'Anna Beispiel'); else Praxisherz\Core\Verzeichnis::vertretungSetzen((int)$_POST['rid'], $_POST['an'] === '1', 'Anna Beispiel');
    header('Location: ' . Praxisherz\Core\PatientenSeite::uebersichtAdresse((int)$_POST['rid']), true, 303);
    return true;
}
// Übersicht des Patienten (Seite der Basis)
if ($path === '/verwaltung/patienten' && ($_GET['ansicht'] ?? '') === 'uebersicht') {
    date_default_timezone_set('Europe/Berlin');
    spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
    $v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = $daten . '/patienten';
    if (($j = (int)getenv('PRAXISHERZ_AUSWERTUNG_JETZT')) > 0) Praxisherz\Core\Verzeichnis::$quartal = date('Y', $j) . '-' . intdiv((int)date('n', $j) + 2, 3);
    $seite = new Praxisherz\Core\PatientenSeite('x', true, true, true); $seite->land = 'BY'; $seite->teilnahme = static fn(int $rid): array => (string)($v::eintrag($rid)['nummer'] ?? '') === '62801' ? ['hzv_stand' => 'vertretung', 'hzv_name' => 'AOK_BY_HZV', 'hzv_quartal' => $v::quartal()] : [];
    $namen = ['doku' => 'Doku', 'dokumente' => 'Dokumente', 'fragebogen' => 'Fragebogen', 'homepage' => 'Homepage', 'kalender' => 'Kalender', 'kasse' => 'Kasse', 'personal' => 'Personal', 'qm' => 'QM', 'signatur' => 'Signatur',
        'sono' => 'Sono', 'tasks' => 'Aufgaben', 'telefon' => 'Telefon', 'terminzettel' => 'Terminzettel'];
    $leiste = [[], []];
    foreach (getenv('VORSCHAU_BILDER') ? $namen : ['telefon' => 'Telefon', 'sono' => 'Sono'] as $id => $name) { $leiste[0]["/$id/"] = $name; $leiste[1]["/$id/"] = ['id' => $id]; }
    echo Praxisherz\Core\View::page('Patient', $seite->uebersicht((array)$v::eintrag((int)($_GET['id'] ?? 0))),
        ['admin' => true, 'apps' => $leiste[0], 'appmeta' => $leiste[1], 'name' => 'Anna Beispiel', 'login' => 'anna', 'farbe' => 3, 'csrf' => 'x', 'pfad' => $path], 'Praxis Dr. Beispiel', null,
        ['werkzeuge' => Praxisherz\Core\PatientenSeite::werkzeuge('', 'patient'), 'breit' => true]);
    return true;
}
// Unterschriebenes PDF einer Auskunftsperson hochladen (tests/browser/test_auskunft.py)
if ($path === '/verwaltung/patienten/auskunft') {
    spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
    Praxisherz\Core\Verzeichnis::$ordner = $daten . '/patienten';
    header('Content-Type: application/json');
    try {
        echo json_encode(['ok' => true, 'fertig' => Praxisherz\Core\Auskunft::teil((int)$_POST['rid'], (int)$_POST['aid'], (int)$_POST['von'], (int)$_POST['gesamt'], (string)base64_decode(strtr($_POST['daten'], '-_', '+/')), 'Anna', 'x')]);
    } catch (InvalidArgumentException $e) { http_response_code(422); echo json_encode(['ok' => false, 'meldung' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
    return true;
}
// Verzeichnis (Seite der Basis) ansehen und die Suche der Module; Heimpatienten legt tests/browser/test_heim.py an, Auskunftspersonen test_auskunft.py
if (in_array($path, ['/verwaltung/patienten', '/patienten/wahl', '/patienten/suche'], true)) {
    date_default_timezone_set('Europe/Berlin');
    spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
    $v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = $daten . '/patienten';
    if ($path === '/patienten/wahl') { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'verzeichnis' => true, 'treffer' => $v::patientWahl((string)($_GET['q'] ?? ''))], JSON_UNESCAPED_UNICODE); return true; }
    // Suche in der Leiste (Web::patientenSuche): Suchtext im Körper, höchstens sechs, ohne Nummern
    if ($path === '/patienten/suche') {
        $q = trim((string)(json_decode((string)file_get_contents('php://input'), true)['q'] ?? ''));
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'treffer' => array_map(static fn(array $t): array => ['id' => $t['rid'], 'name' => trim($t['nachname'] . ', ' . $t['vorname'], ', '), 'geburt' => $t['geburt']], mb_strlen($q) < 3 ? [] : $v::patientWahl($q, 6))], JSON_UNESCAPED_UNICODE);
        return true;
    }
    $g = static fn(string $n): string => (string)($_GET[$n] ?? '');
    $art = $g('art') === 'fest' ? 'fest' : 'patient';
    $e = $g('id') !== '' ? $v::eintrag((int)$g('id')) : null;
    echo Praxisherz\Core\View::page('Verzeichnis', (new Praxisherz\Core\PatientenSeite('x', true))->liste(['art' => $art, 'q' => $g('q'), 'filter' => $g('filter'), 'gruppe' => '', 'gruppen' => $v::gruppen(), 'zahlen' => $v::zahlen(), 'stand' => $v::stand(),
        'eintrag' => $e, 'neu' => $g('neu') === '1', 'verlauf' => $e ? $v::verlauf((int)$e['rid']) : [], 'bereich' => (int)$g('b'), 'bneu' => $g('bneu') === '1', 'pad' => true, 'auskunft' => (int)$g('a'), 'vor' => ['name' => '', 'fax' => '', 'symbol' => $g('symbol')], 'liste' => $v::liste($art, $g('q'), '', 200, $g('filter'))]),
        ['admin' => true, 'apps' => ['/telefon/' => 'Telefon'], 'appmeta' => ['/telefon/' => ['id' => 'telefon']], 'name' => 'Anna Beispiel', 'login' => 'anna', 'farbe' => 3, 'csrf' => 'x', 'pfad' => $path], 'Praxis Dr. Beispiel', 'Praxis',
        ['werkzeuge' => Praxisherz\Core\PatientenSeite::werkzeuge('', $art), 'breit' => true]);
    return true;
}
// Aufruf „Patientenübersicht“ aus T2med: die Basis reicht ans Telefon weiter
if ($path === '/patient-oeffnen') { header('Location: /telefon/patient', true, 303); return true; }
// Kasse unter derselben Adresse (Daten aus scripts/kasse-vorschau/init.php in $VORSCHAU_KASSE)
if (str_starts_with($path, '/kasse') && (string)getenv('VORSCHAU_KASSE') !== '') {
    putenv('VORSCHAU_DATEN=' . getenv('VORSCHAU_KASSE'));
    putenv('PRAXISHERZ_PATIENTEN_ORDNER=' . $daten . '/patienten');
    putenv('PRAXISHERZ_PATIENTEN_MELDUNGEN=' . $daten . '/meldungen');
    putenv('VORSCHAU_KASSE_SONO=' . $daten . '/austausch/kasse_sono');
    putenv('VORSCHAU_KASSE_KALENDER=' . $daten . '/austausch/kalender_kasse');
    return require $root . '/scripts/kasse-vorschau/router.php';
}
if (!preg_match('#^/(terminzettel|signatur|qm|tasks|telefon|homepage|fragebogen|personal|sono|doku|dokumente|kalender|auswertung)(/|$)#', $path, $m)) { http_response_code(404); echo 'nur /terminzettel, /signatur, /qm, /tasks, /telefon, /homepage, /fragebogen und /personal'; return true; }
// Browsertests: ?als=… auch als Cookie, damit die Person über Weiterleitungen hinweg bleibt
if (!isset($_GET['als']) && is_string($_COOKIE['vorschau_als'] ?? null)) $_GET['als'] = $_COOKIE['vorschau_als'];
$modul = $m[1];
$druckerliste = is_file($daten . '/drucker.json') ? $daten . '/drucker.json' : '/var/lib/praxisherz/drucker/status.json';   // init-bilder.php
$menu = rawurlencode(json_encode(['apps' => ['/kalender/' => 'Kalender', '/auswertung/' => 'Auswertung', '/kasse/' => 'Kasse', '/terminzettel/' => 'Terminzettel', '/signatur/' => 'Signatur', '/qm/' => 'QM', '/tasks/' => 'Aufgaben', '/telefon/' => 'Telefon', '/homepage/' => 'Homepage', '/fragebogen/' => 'Fragebogen', '/personal/' => 'Personal', '/sono/' => 'Sono', '/dokumente/' => 'Dokumente', '/doku/' => 'Doku'],
    'ids' => ['/kalender/' => 'kalender', '/auswertung/' => 'auswertung', '/kasse/' => 'kasse', '/terminzettel/' => 'terminzettel', '/signatur/' => 'signatur', '/qm/' => 'qm', '/tasks/' => 'tasks', '/telefon/' => 'telefon', '/homepage/' => 'homepage', '/fragebogen/' => 'fragebogen', '/personal/' => 'personal', '/sono/' => 'sono', '/dokumente/' => 'dokumente', '/doku/' => 'doku'], 'admin' => true, 'login' => 'anna', 'farbe' => ($_GET['als'] ?? '') === 'carla' ? 4 : 3]));
// Erfundene Personen für „Vorlegen“ (QM); Anmeldung als „anna“ bzw. mit ?als=carla als MFA ohne Schreibrechte.
$_SERVER['PRAXISHERZ_PERSONEN'] = rawurlencode(json_encode([['l' => 'anna', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => [], 'f' => 3],
    ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen', 'schreiben'], 'f' => 2], ['l' => 'carla', 'n' => 'Carla Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen'], 'f' => 4],
    ['l' => 'dana', 'n' => 'Dana Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']], ['l' => 'emil', 'n' => 'Emil Muster', 'g' => ['Auszubildende'], 'a' => false, 'r' => ['lesen']]]));
if ($m[1] === 'fragebogen') date_default_timezone_set('Europe/Berlin');   // wie im Betrieb; sonst ist kurz nach Mitternacht noch gestern
// Telefon: Anna am Empfang, zwei Ärzte für Rückfragen; mit ?als=arzt als Dr. Beispiel (nur Rückfragen), ?als=carla als MFA.
if ($m[1] === 'telefon') {
    date_default_timezone_set('Europe/Berlin');   // wie im Betrieb (php-fpm der Module)
    $_SERVER['PRAXISHERZ_PERSONEN'] = rawurlencode(json_encode([['l' => 'anna', 'n' => 'Anna Beispiel', 'g' => ['MFA'], 'a' => true, 'r' => ['vorgaenge'], 'f' => 3], ['l' => 'carla', 'n' => 'Carla Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['vorgaenge'], 'f' => 4],
        ['l' => 'drbeispiel', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => false, 'r' => ['ruecksprache'], 'f' => 5], ['l' => 'drmuster', 'n' => 'Dr. med. Tom Muster', 'g' => ['Arzt'], 'a' => false, 'r' => ['ruecksprache'], 'f' => 6, 'v' => 'drbeispiel']]));
    if (($_GET['als'] ?? '') === 'arzt') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'drbeispiel', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'ruecksprache'];
    if (($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'vorgaenge,patienten,waehlen'];
}
// Dokumente: zweiter Arzt, der heute fehlt und eine Vertretung hat („An Arzt“ zeigt das); im Kalender als Konto unter „Personen, Arbeitsplätze und Geräte“.
if (in_array($m[1], ['dokumente', 'kalender'], true)) $_SERVER['PRAXISHERZ_PERSONEN'] = rawurlencode(json_encode([['l' => 'anna', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => [], 'f' => 3],
    ['l' => 'drmuster', 'n' => 'Dr. med. Tom Muster', 'g' => ['Arzt'], 'a' => false, 'r' => ['vidieren'], 'f' => 6, 'v' => 'anna'], ['l' => 'carla', 'n' => 'Carla Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eingang'], 'f' => 4]]));
// Aufgaben (tasks): mit ?als=carla als MFA (abhaken und Gerätebuch pflegen), sonst als Admin des Moduls.
if ($m[1] === 'tasks' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'abhaken,geraete,vorrat'];
// Personal: mit ?als=carla als MFA (nur der eigene Bereich), sonst als Praxisleitung.
if ($m[1] === 'personal' && ($_GET['als'] ?? '') === 'emil') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'emil', 'PRAXISHERZ_NAME' => 'Emil%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'eigenes'];
if ($m[1] === 'personal' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'eigenes'];
// Auswertung: mit ?als=carla als Person, die nur ansehen darf.
if ($m[1] === 'auswertung' && ($_GET['als'] ?? '') === 'dmp') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'dmp'];
if ($m[1] === 'auswertung' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'ansehen'];
// Kalender: mit ?als=carla als MFA (Termine, keine Einstellungen).
if ($m[1] === 'kalender' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'kalender'];
// Kalender mit Dienstplan (VORSCHAU_KALENDER_DIENST=1 beim Anlegen): Bereiche der Praxis
if ($m[1] === 'kalender' && is_file($daten . '/bereiche-kalender.json')) $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode((string)json_encode(['bereiche' => json_decode((string)file_get_contents($daten . '/bereiche-kalender.json'), true), 'bereiche_uebernommen' => true]));
// Verbandbuch: Bereiche der Praxis als Orte zur Auswahl (sonst ohne, damit der Dienstplan der Vorschau seine eigenen Arbeitsplätze behält)
if ($m[1] === 'kalender' && getenv('VORSCHAU_KALENDER_AKTE') === '1') $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode((string)json_encode(['id' => '0123456789abcdef', 'name' => 'Anmeldung', 'online' => true]));
if ($path === '/personal/verbandbuch') $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode(json_encode(['bereiche' => [['id' => 1, 'name' => 'Labor'], ['id' => 2, 'name' => 'Sprechzimmer 1'], ['id' => 3, 'name' => 'Anmeldung']]]));
// Zuständigkeiten der Basis (init-tasks.php) mit der Karte zum Abarbeiten in „Mein Tag“ und „Zuständig für …“ in der Personalakte
if (in_array($m[1], ['tasks', 'personal'], true) && !isset($_SERVER['PRAXISHERZ_ARBEITSPLATZ']) && is_file($daten . '/zustaendig.json')) $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode((string)json_encode([
    'zustaendigkeiten' => json_decode((string)file_get_contents($daten . '/zustaendig.json'), true), 'zustaendig_uebernommen' => true] + ($m[1] === 'tasks' ? ['zustaendig_karte' => ['fertig' => '', 'karten' => [['name' => 'DMP', 'vertretung' => false, 'fuer' => [], 'zeilen' => [
        ['n' => 12, 'was' => 'im DMP noch dran', 'dazu' => '', 'tun' => 'Einladen oder anrufen', 'link' => '/auswertung/dmp', 'darf' => true],
        ['n' => 3, 'was' => 'DMP-Kontrolle: bitte anrufen', 'dazu' => '', 'tun' => 'Öffnen', 'link' => '/verwaltung/recall', 'darf' => true]]]]]] : [])));
if ($m[1] === 'qm') date_default_timezone_set('Europe/Berlin');   // wie im Betrieb
if ($m[1] === 'qm' && ($_GET['als'] ?? '') === 'carla') $_SERVER += ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'lesen,kuehlschrank'];
// Bildschirmfotos (init-bilder.php): Drucker der Praxis zugeordnet, bei ?als=carla auch das Menü von Carla
if ((string)getenv('VORSCHAU_BILDER') !== '') {
    $_SERVER['PRAXISHERZ_DRUCKER'] = rawurlencode(json_encode(['buero' => 'Praxisdrucker', 'bon' => 'Bondrucker', 'etikett' => 'Etiketten']));
    if (($_GET['als'] ?? '') === 'carla') $menu = rawurlencode(json_encode(['login' => 'carla', 'admin' => false] + json_decode(rawurldecode($menu), true)));
}
// Terminzettel aus dem Kalender (init-kalender-zettel.php): zugeordneter Bondrucker
if ($m[1] === 'kalender' && is_dir($daten . '/zettel')) $_SERVER['PRAXISHERZ_DRUCKER'] = rawurlencode((string)json_encode(['bon' => 'Bondrucker', 'bonbreite' => 80]));
$_SERVER += ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => $modul === 'qm' ? 'Dr.%20med.%20Erika%20Beispiel' : 'Anna Beispiel', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_RECHTE' => '', 'PRAXISHERZ_CSRF' => 'x', 'PRAXISHERZ_PFAD' => '/' . $modul,
    'PRAXISHERZ_MENUE' => $menu, 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Musterstadt']))];
putenv('PRAXISHERZ_DATEN=' . $daten . '/' . $modul);
putenv('PRAXISHERZ_SUITE_HILFE=' . $root . '/core/php/modul/Praxisherz.php');
// Telefon ohne laufendes Asterisk und mit eigenem Modulschlüssel; Fax: Austauschordner von Dokumente und Telefon (nur Vorschau).
putenv('PRAXISHERZ_AUSTAUSCH=' . $daten . '/austausch');
putenv('PRAXISHERZ_DOKUMENTE_TELEFON=' . $daten . '/austausch/dokumente_telefon');
// Dienstplan (Personal) und Arbeitsplätze (Aufgaben) teilen sich einen Austauschordner.
putenv('PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN=' . $daten . '/austausch/fragebogen_qm');   // QM liest die Zahlen der Patientenbefragung
putenv('PRAXISHERZ_AUSTAUSCH_DOKUMENTE=' . $daten . '/austausch/dokumente_qm');   // QM: Messdaten der Kühlschränke aus E-Mails
putenv('PRAXISHERZ_QM_PERSONAL=' . $daten . '/austausch/personal_qm');   // QM: Abwesende in der Teambesprechung
putenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_QM=' . $daten . '/austausch/personal_qm');
putenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER=' . $daten . '/austausch/kalender_personal');   // unterbesetzte Tage und wer fehlt (nur, wenn es den Ordner gibt)
putenv('PRAXISHERZ_AUSTAUSCH_SIGNATUR=' . $daten . '/austausch/fragebogen_signatur');   // Datenschutz-Unterschrift in Fragebogen und Signatur
putenv('PRAXISHERZ_SIGNATUR_AUSTAUSCH_FRAGEBOGEN=' . $daten . '/austausch/fragebogen_signatur');
putenv('PRAXISHERZ_TELEFON_FRAGEBOGEN=' . $daten . '/austausch/fragebogen_telefon');   // Kurzfragebögen am Anliegen (tests/browser/test_kurzbogen.py legt den Ordner an)
putenv('PRAXISHERZ_AUSTAUSCH_TELEFON=' . $daten . '/austausch/fragebogen_telefon');
putenv('PRAXISHERZ_SONO_KASSE=' . $daten . '/austausch/kasse_sono');   // Leistungsliste für „An die Kasse“ (tests/browser/test_recall_termin.py)
putenv('PRAXISHERZ_KALENDER_PERSONAL=' . $daten . '/austausch/kalender_personal');
putenv('PRAXISHERZ_KALENDER_FRAGEBOGEN=' . $daten . '/austausch/fragebogen_kalender');                  // Fragebogen zum Termin (nur, wenn es den Ordner gibt)
putenv('PRAXISHERZ_KALENDER_KASSE=' . $daten . '/austausch/kalender_kasse');   // Zusatzwerte zur Blutabnahme (init-kalender-labor.php)
putenv('PRAXISHERZ_TELEFON_KALENDER=' . $daten . '/austausch/kalender_telefon');   // „Termin geben“ am Anliegen (Telefon und Kalender)
putenv('PRAXISHERZ_KALENDER_TELEFON=' . $daten . '/austausch/kalender_telefon');
putenv('PRAXISHERZ_KALENDER_HOMEPAGE=' . $daten . '/austausch/homepage_kalender');   // „Online buchen“ (nur mit VORSCHAU_KALENDER_ONLINE=1 beim Anlegen)
putenv('PRAXISHERZ_HOMEPAGE_KALENDER=' . $daten . '/austausch/homepage_kalender');
putenv('PRAXISHERZ_PERSONAL_KALENDER=' . $daten . '/austausch/basis_personal');   // sonst gälte der echte Ordner des Servers
putenv('PRAXISHERZ_PERSONAL_AUSTAUSCH=' . $daten . '/austausch/personal_tasks');
putenv('PRAXISHERZ_TASKS_AUSTAUSCH=' . $daten . '/austausch/personal_tasks');
putenv('PRAXISHERZ_PERSONAL_AUSTAUSCH_HOMEPAGE=' . $daten . '/austausch/homepage_personal');   // Stellen, Lehrplätze und Bewerbungen
putenv('PRAXISHERZ_DOKUMENTE_PERSONAL=' . $daten . '/austausch/dokumente_personal');   // dasselbe für Dokumente
putenv('PRAXISHERZ_TELEFON_PERSONAL=' . $daten . '/austausch/personal_telefon');   // wer heute fehlt
putenv('PRAXISHERZ_ASTERISK=' . $root . '/scripts/modul-vorschau/asterisk-vorschau');   // Ersatz: meldet eine laufende Anlage (erfunden)
putenv('PRAXISHERZ_PROGRAMM=' . $root . '/modules/telefon');
putenv('PRAXISHERZ_PATIENTEN_ORDNER=' . $daten . '/patienten');      // Patientenverzeichnis der Basis (Telefonbuch), angelegt von init-fax-telefon.php
putenv('PRAXISHERZ_PATIENTEN_MELDUNGEN=' . $daten . '/meldungen');
// Statt des Dienstes praxisherz-patienten: Meldungen übernehmen, sobald die Seite zum zweiten Mal nachfragt.
if ($path === '/telefon/patient' && (int)($_GET['w'] ?? 0) > 1) exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/t2med-aufruf.php') . ' ' . escapeshellarg($daten) . ' uebernehmen');
if ($modul === 'telefon') {
    require_once $root . '/core/php/modul/Praxisherz.php';
    $GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    // Seite „Anrufe“: erfundener Stand statt der Verbindung zur Anlage (ein Gespräch, ein Telefon klingelt, zwei Wartende).
    $listeSpool = $daten . '/kontaktliste/spool/telefon';      // vor bootstrap.php merken: es belegt $daten womöglich neu
    $kimAustausch = $daten . '/austausch/dokumente_telefon';
    require_once $root . '/modules/telefon/src/bootstrap.php';
    // KIM aus dem Anliegen (init-telefon-antworten.php, tests/browser/test_telefon_antworten.py), wenn es den Ordner gibt
    if (is_dir($kimAustausch . '/kim/auftraege')) PraxisherzTelefon\Vorgaenge::$austauschDokumente = $kimAustausch;
    PraxisherzTelefon\Anrufe::$ami = static fn(string $name, array $felder): array => match ($name) {
        'DeviceStateList' => [['event' => 'DeviceStateChange', 'device' => 'PJSIP/201', 'state' => 'INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/202', 'state' => 'RINGING'],
            ['event' => 'DeviceStateChange', 'device' => 'PJSIP/203', 'state' => 'NOT_INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/204', 'state' => 'NOT_INUSE']],
        'CoreShowChannels' => [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/201-00000001', 'connectedlinenum' => '0301234580', 'duration' => '00:03:12', 'channelstatedesc' => 'Up'],
            ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/kfx-leitung-00000003', 'context' => 'kienzlefon-ivr', 'duration' => '00:00:20', 'channelstatedesc' => 'Up']],
        'QueueStatus' => [['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '1', 'calleridnum' => '01701234567', 'wait' => '74'],
            ['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '2', 'calleridnum' => '0301234581', 'wait' => '21']],
        default => [['response' => 'Success']],
    };
    // Stand der Liste „Für den nächsten Kontakt“ (tests/browser/test_liste_telefon.py), wenn es den Ordner gibt
    if (is_dir($listeSpool)) PraxisherzTelefon\Anrufe::$basisOrdner = $listeSpool;
}
if ($modul === 'homepage') {
    // Öffnungszeiten der Basis aus $daten/verbindungen/homepage.json (von init.php erfunden)
    require_once $root . '/core/php/modul/Praxisherz.php';
    $GLOBALS['hp_test_modul'] = new PraxisherzModul('homepage', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    $austausch = $daten . '/austausch/homepage_personal';   // vor bootstrap.php merken: es belegt $daten neu
    require_once $root . '/modules/homepage/src/bootstrap.php';
    PraxisherzHomepage\Bewerbungen::$austausch = $austausch;
}
if ($modul === 'auswertung') {
    $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode(json_encode(['t2med_zahlen' => ['marke' => '', 'hinweise' => 'platz-t2med-vorschau', 'rechnungen' => 'platz-t2med-vorschau']]));
    date_default_timezone_set('Europe/Berlin');
    require_once $root . '/core/php/modul/Praxisherz.php';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    [$awkal, $awbogen] = [$daten . '/auswertung-kal', $daten . '/auswertung-bogen'];   // vor bootstrap.php merken: es belegt $daten neu
    require_once __DIR__ . '/regelpakete.php';
    require_once $root . '/modules/auswertung/src/bootstrap.php';
    PraxisherzAuswertung\Termine::$austausch = $awkal; PraxisherzAuswertung\Bogenangaben::$austausch = $awbogen;
}
if ($modul === 'kalender') {
    date_default_timezone_set('Europe/Berlin');
    require_once $root . '/core/php/modul/Praxisherz.php';
    $GLOBALS['kal_test_modul'] = new PraxisherzModul('kalender', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    // Statt der Dienste der Module Homepage und Kalender: bei jedem Aufruf einmal austauschen
    if (is_dir($daten . '/austausch/homepage_kalender')) {
        $vk = $GLOBALS['kal_test_modul']; $zettel = $daten . '/zettel';     // bootstrap.php belegt $daten neu
        require_once $root . '/modules/kalender/src/bootstrap.php';
        require_once __DIR__ . '/kalender-homepage.php';
        kalender_homepage();
        PraxisherzKalender\Online::schritt($vk);
        if (is_dir($zettel)) PraxisherzKalender\Bon::$austausch = $zettel;
    }
}
if ($modul === 'personal') {
    require_once $root . '/core/php/modul/Praxisherz.php';
    $GLOBALS['pe_test_modul'] = new PraxisherzModul('personal', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
}
if ($modul === 'fragebogen') {
    require_once $root . '/core/php/modul/Praxisherz.php';
    if (is_file("$daten/stiftdaten.json")) { require_once $root . '/modules/fragebogen/src/Stiftdaten.php'; PraxisherzFragebogen\Stiftdaten::$datei = "$daten/stiftdaten.json"; }      // Strichverlauf der Unterschrift (tests/browser/test_daten_pruefen.py)
    $GLOBALS['fb_test_modul'] = new PraxisherzModul('fragebogen', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
}
if (in_array($modul, ['signatur', 'fragebogen'], true) && is_dir($daten . ($modul === 'signatur' ? '/austausch/kasse_signatur' : '/austausch/fragebogen_kasse'))) {
    // Austausch mit der Kasse (Leistungsliste, Verträge); vor bootstrap.php merken: es belegt $daten womöglich neu
    $austauschKasse = $daten . ($modul === 'signatur' ? '/austausch/kasse_signatur' : '/austausch/fragebogen_kasse');
    require_once $root . '/modules/' . $modul . '/src/bootstrap.php';
    if ($modul === 'signatur') PraxisherzSignatur\Ablage::$austausch = $austauschKasse; else PraxisherzFragebogen\Rechnungsversand::$austausch = $austauschKasse;
}
if ($modul === 'dokumente') {
    // ?als=carla = Anmeldung (MFA), sonst Ärztin mit allen Rechten
    require_once $root . '/core/php/modul/Praxisherz.php';
    if (($_GET['als'] ?? '') === 'carla') $_SERVER = ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'eingang'] + $_SERVER;
    else $_SERVER['PRAXISHERZ_NAME'] = 'Dr.%20med.%20Erika%20Beispiel';
    $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    $listeSpool = $daten . '/kontaktliste/spool/dokumente';      // vor bootstrap.php merken: es belegt $daten womöglich neu
    require_once $root . '/modules/dokumente/src/bootstrap.php';
    if (is_dir($listeSpool)) PraxisherzDokumente\Liste::$ordner = $listeSpool;
}
if ($modul === 'sono') {
    // ?als=carla = MFA (nur Aufträge anlegen und Bilder ansehen), sonst Ärztin mit allen Rechten; Arbeitsplatz „Sono-Zimmer“ (erfunden)
    require_once $root . '/core/php/modul/Praxisherz.php';
    $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode(json_encode(['id' => 'platz-sono', 'name' => 'Sono-Zimmer', 'online' => true]));
    $_SERVER['SERVER_ADDR'] = '192.0.2.10';
    if (($_GET['als'] ?? '') === 'carla') $_SERVER = ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'auftrag'] + $_SERVER;
    else $_SERVER['PRAXISHERZ_NAME'] = 'Dr.%20med.%20Erika%20Beispiel';
    $GLOBALS['sono_test_modul'] = new PraxisherzModul('sono', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
}
if ($modul === 'doku') {
    // ?als=carla = darf aufnehmen, aber nicht übertragen; sonst Ärztin mit allen Rechten. Die KI antwortet sofort mit erfundenem Text.
    date_default_timezone_set('Europe/Berlin');
    require_once $root . '/core/php/modul/Praxisherz.php';
    putenv('PRAXISHERZ_FLUECHTIG=' . $daten . '/doku-ram');
    $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode((string)json_encode(['id' => '0123456789abcdef', 'name' => 'Zimmer 1', 'online' => true]));
    if (($_GET['als'] ?? '') === 'carla') $_SERVER = ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'aufnehmen'] + $_SERVER;
    else $_SERVER['PRAXISHERZ_NAME'] = 'Dr.%20med.%20Erika%20Beispiel';
    $GLOBALS['doku_test_modul'] = new PraxisherzModul('doku', $_SERVER, $daten . '/verbindungen', $daten . '/schluessel', $druckerliste);
    PraxisherzModul::$kiNachbau = static fn(array $x, ?string $datei): string => $x['art'] === 'ton' ? "[Sprecher 1] Was führt Sie her?\n[Sprecher 2] Seit drei Tagen Husten.\n[Sprecher 1] Bitte Ibuprofen 400 bei Bedarf."
        : (string)json_encode(str_contains((string)($x['anweisung'] ?? ''), '"aufgaben"') ? ['aufgaben' => ['Überweisung zum Röntgen Thorax', 'Blutabnahme']] : ['anamnese' => 'Husten seit 3 Tagen.', 'befund' => '', 'therapie' => 'Ibuprofen 400 mg bei Bedarf.', 'prozedere' => ''], JSON_UNESCAPED_UNICODE);
}
// Die Terminzettel-Hilfe nimmt den Pfad von Praxisherz-Hilfe nur in der CLI aus der Umgebung: hier (php -S) von Hand setzen.
require_once $root . '/modules/' . $modul . '/src/bootstrap.php';
// Personal: fester Augenblick am Vormittag, damit Stempeluhr und Bilder zu jeder Tageszeit gleich aussehen.
if ($modul === 'personal') PraxisherzPersonal\Zeiten::$jetzt = strtotime(date('Y-m-d') . ' 11:40:00');
if ($modul === 'terminzettel') PraxisherzTerminzettel\Seite::$helper = $root . '/core/php/modul/Praxisherz.php';
require $root . '/modules/' . $modul . '/public/index.php';
