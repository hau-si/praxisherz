<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Geschwindigkeit der Basis: Die Zahl der Abfragen wächst nicht mit Tagen, Modulen oder Einträgen, und das Merken innerhalb eines Aufrufs zeigt nie einen
// alten Stand. Gezählt werden Abfragen, keine Zeiten (hängen vom Rechner ab). Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Command, Groups, Kalenderebenen, Overview, Verzeichnis, Zeiten};

/** Zählt jede ausgeführte Abfrage der Datenbank der Basis. */
final class Zaehlend extends PDOStatement {
    public static int $n = 0;
    protected function __construct() {}
    public function execute(?array $params = null): bool { self::$n++; return parent::execute($params); }
}
function abfragen(Env $env, callable $f): int {
    $pdo = (new ReflectionProperty($env->db, 'pdo'))->getValue($env->db);
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Zaehlend::class]);
    Zaehlend::$n = 0;
    $f();
    return Zaehlend::$n;
}

function test_kalender_ohne_abfrage_je_tag(): void {
    $env = new Env();
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00', 'di' => '08:00-12:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00', 'fr' => '08:00-12:00'], []);
    $heute = date('Y-m-d');
    for ($i = 0; $i < 20; $i++) $z->ereignisSpeichern(['art' => 'fortbildung', 'titel' => "Fortbildung $i", 'von' => date('Y-m-d', strtotime("$heute +" . ($i * 9 + 1) . ' days'))]);
    [$b] = admin_browser($env);
    foreach (['', '?zeit=monat', '?zeit=woche', '?ansicht=vertretung', '?ansicht=urlaube'] as $q) {
        $n = abfragen($env, function () use ($b, $q): void { check($b->get('/verwaltung/zeiten' . $q)->status === 200, "Seite $q"); });
        check($n < 160, "Öffnungszeiten $q: $n Abfragen (früher eine Reihe je Tag)");
    }
}

function test_zeiten_am_stueck_nie_alt(): void {
    $env = new Env();
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00'], []);
    $montag = date('Y-m-d', strtotime('monday next week'));
    $einzeln = $z->offenAm($montag);
    $z->amStueck(function () use ($z, $montag, $einzeln): void {
        check($z->offenAm($montag) === $einzeln && $einzeln !== [], 'gleiches Ergebnis im Zug');
        $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Urlaub', 'von' => $montag, 'bis' => $montag]);
        check($z->offenAm($montag) === [] && $z->ereignis($id) !== null, 'Speichern im Zug wirkt sofort');
        $z->ereignisLoeschen($id);
        check($z->offenAm($montag) === $einzeln, 'Löschen im Zug wirkt sofort');
        $z->wocheSpeichern([], []);
        check($z->offenAm($montag) === [], 'neue Wochenzeiten im Zug wirken sofort');
    });
    // Außerhalb gilt immer der Stand der Datenbank, auch wenn ihn ein anderer Aufruf geschrieben hat
    (new Zeiten($env->db))->wocheSpeichern(['mo' => '09:00-10:00'], []);
    check($z->woche()['sprech']['mo'] === '09:00-10:00', 'danach frisch gelesen');
    try { $z->amStueck(static fn() => throw new RuntimeException('x')); } catch (RuntimeException) {}
    (new Zeiten($env->db))->wocheSpeichern(['mo' => '10:00-11:00'], []);
    check($z->woche()['sprech']['mo'] === '10:00-11:00', 'auch nach einem Fehler nichts gemerkt');
}

function test_rechte_nach_aenderung_sofort(): void {
    $env = new Env();
    [$id] = $env->user('carla');
    $g = new Groups($env->db, $env->modules);
    $env->users->setRoles($id, ['MFA']);
    $n = abfragen($env, static function () use ($env, $id): void { $env->users->basisRechte($id); });
    check($n <= 5, "Rechte der Basis: $n Abfragen");
    $alt = $g->all();
    check(in_array('zeiten', $env->users->basisRechte($id), true), 'MFA darf Öffnungszeiten');
    // Ein anderer Aufruf ändert die Gruppe: dieselben Objekte sehen es bei der nächsten Frage
    (new Groups($env->db, $env->modules))->set('MFA', [], []);
    check($alt['MFA']['rechte'] !== [] && $g->all()['MFA']['rechte'] === [], 'gespeicherte Gruppe sofort sichtbar');
    check(!in_array('zeiten', $env->users->basisRechte($id), true), 'entzogenes Recht gilt sofort');
    $env->users->setBasisRechte($id, ['zeiten']);
    check(in_array('zeiten', $env->users->basisRechte($id), true), 'Einzelrecht gilt sofort');
}

function test_ueberblick_merkt_nur_eine_seite(): void {
    $env = new Env();
    $env->user('anna', true, otp: true);
    $env->user('bernd', true);
    $a = $env->users->admins();
    check(array_column($a, 'otp') === [true, false] && count($a) === 2, 'Basis-Admins');
    $o = new Overview($env->db, $env->users, $env->modules);
    $o->fuerSeite(true);
    $offen = $o->open();
    check(abfragen($env, static function () use ($o): void { $o->core(); $o->modules(); }) === 0, 'zweiter Blick ohne Abfragen');
    $punkt = array_values(array_filter($o->core(), static fn($i) => Overview::needed($i)))[0];
    $o->ignore($punkt['key'], true);
    check($o->open() === $offen - 1, 'nach „ausblenden“ frisch gezählt');
}

function test_kalender_eines_tages(): void {
    $vorher = Kalenderebenen::$ordner;
    Kalenderebenen::$ordner = tmpdir();
    $team = [['name' => 'Carla Muster', 'login' => 'carla', 'art' => 'urlaub', 'halb' => '', 'von' => '2026-12-21', 'bis' => '2026-12-23'],
        ['name' => 'Anna Beispiel', 'login' => 'anna', 'art' => 'abwesend', 'halb' => '', 'von' => '2026-12-28', 'bis' => '2026-12-28']];
    $schreiben = static fn(array $t) => file_put_contents(Kalenderebenen::datei(), json_encode(['format' => 1, 'von' => '2026-10-01', 'bis' => '2027-12-01', 'personen' => [], 'team' => $t, 'dienste' => [], 'mindest' => [], 'lehr' => []]));
    $schreiben($team);
    check(count(Kalenderebenen::lesen()['team']) === 2, 'ohne Tag alles');
    check(array_column(Kalenderebenen::lesen('2026-12-22')['team'], 'login') === ['carla'] && array_column(Kalenderebenen::lesen('2026-12-28')['team'], 'login') === ['anna']
        && Kalenderebenen::lesen('2026-12-24')['team'] === [], 'nur der gefragte Tag');
    $schreiben([$team[1]]);
    check(Kalenderebenen::lesen('2026-12-22')['team'] === [], 'geänderte Datei gilt sofort');
    Kalenderebenen::$ordner = $vorher;
}

function test_verzeichnis_index_und_nummern(): void {
    $env = new Env();
    Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $pdo = new PDO('sqlite:' . Verzeichnis::datei());
    $index = static fn(): bool => (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = 'patienten_geburt'")->fetchColumn();
    check($index(), 'neue Datei mit Index auf das Geburtsdatum');
    Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.02.1950', 'tel' => ['030 1234567', '030 7654321'], 'tel_art' => ['Privat', 'Arbeit'], 'handy' => '0170 1234567'], 'patient', 'anna');
    Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Eva', 'geburt' => '03.04.1960', 'tel' => ['030 1111111'], 'tel_art' => ['Privat']], 'patient', 'anna');
    $l = array_column(Verzeichnis::liste('patient', 'mustermann'), null, 'vorname');
    foreach ($l as $e) {
        $soll = $pdo->query('SELECT original FROM telefone WHERE rid = ' . (int)$e['rid'] . ' ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
        $ist = json_encode($e, JSON_UNESCAPED_UNICODE);
        $pos = array_map(static fn($nr) => strpos($ist, (string)$nr), $soll);
        $sortiert = $pos;
        sort($sortiert);
        check($soll !== [] && !in_array(false, $pos, true) && $pos === $sortiert, 'Nummern je Eintrag in der gespeicherten Reihenfolge: ' . $ist);
    }
    check(count($l) === 2 && !str_contains((string)json_encode($l['Eva']), '1234567'), 'keine fremden Nummern');
    // Bestehende Datei ohne Index (Stand vor dem Update): die Basis legt ihn beim ersten Öffnen der Startseite an
    $pdo->exec('DROP INDEX patienten_geburt');
    $env->db->store('verzeichnis.fassung', (string)Verzeichnis::FASSUNG);
    Verzeichnis::zuruecksetzen();
    [$b] = admin_browser($env);
    check($b->get('/')->status === 200 && $index() && $env->db->setting('verzeichnis.fassung') === Verzeichnis::UMGESTELLT, 'Index nachgereicht');
}

function test_viele_namenssuchen_gleiche_treffer(): void {
    $env = new Env();
    foreach (['Eva', 'Max', 'Änne', 'Jo_', 'Mia', '100%'] as $i => $vor) foreach (['Mustermann', 'Müller', 'Beispiel', 'von Muster'] as $j => $nach)
        Verzeichnis::speichern(0, ['nachname' => $nach, 'vorname' => $vor, 'geburt' => sprintf('%02d.%02d.1960', $i + 1, $j + 1), 'tel' => ['030 11' . $i . $j . '22'], 'tel_art' => ['Privat']], 'patient', 'anna');
    $fragen = ['muster', 'Mustermann Eva', 'eva mustermann', 'müller', 'mueller änne', 'jo_ beispiel', '_', '%', '100% müller', 'max', 'gibtesnicht', 'von muster mia', "a\tb", 'Mia Mia'];
    $einzeln = $viele = [];
    Verzeichnis::$nurLesen = true;
    try {
        foreach ($fragen as $q) { Verzeichnis::zuruecksetzen(); $einzeln[$q] = Verzeichnis::suchen($q, 5, 'patient'); }
        Verzeichnis::zuruecksetzen();
        for ($i = 0; $i < 4; $i++) Verzeichnis::suchen('muster', 5, 'patient');   // ab jetzt im Speicher
        foreach ($fragen as $q) $viele[$q] = Verzeichnis::suchen($q, 5, 'patient');
    } finally { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); }
    check($viele === $einzeln && count($einzeln['mustermann'] ?? $einzeln['Mustermann Eva']) === 1 && $einzeln['gibtesnicht'] === [], 'viele Suchen liefern dasselbe wie einzelne');
}

function test_programmaufruf_wartet_nicht_unnoetig(): void {
    $kuerzeste = 9.0;   // der schnellste von zehn Aufrufen, damit ein beschäftigter Rechner den Test nicht stört
    for ($i = 0; $i < 10; $i++) {
        $t = microtime(true);
        check(Command::run(['/bin/echo', 'hallo'], '')['output'] === "hallo\n", 'Ausgabe');
        $kuerzeste = min($kuerzeste, microtime(true) - $t);
    }
    check($kuerzeste < 0.045, 'kurzer Aufruf ohne feste Wartezeit von 50 ms');
}

run_tests();
