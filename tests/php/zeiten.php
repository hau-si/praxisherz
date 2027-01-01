<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Praxis → Öffnungszeiten: Feiertage, Prüfung der Eingaben, Texte, Paket für die Module, Seite mit Recht „core:zeiten“ (MFA). Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Schliessungsstand, StartSeite, Bereiche, Connections, FesteEintraege, Verzeichnis, Feiertage, Groups, Problem, Terminzeiten, Zeiten, ZeitenSeite};

function test_verzeichnis(): void {
    $env = new Env();
    $z = new Zeiten($env->db);
    Bereiche::$wurzel = $env->dir . '/arbeitsplatz'; mkdir(Bereiche::$wurzel . '/tasks', 0700, true);
    $f = new FesteEintraege($env->db);
    check($f->nachziehen($z) === false && FesteEintraege::alle() === [], 'ohne Verzeichnis nichts');
    if (!is_dir(Verzeichnis::$ordner)) mkdir(Verzeichnis::$ordner, 0700, true);
    $rid = Verzeichnis::speichern(0, ['name' => 'Praxis Dr. Beispiel', 'gruppe' => 'Praxis', 'telefon' => '030 1234567', 'fax' => '030 1234570', 'email_fest' => 'praxis@example.org'], 'fest', 'anna');
    $vz = array_key_first(FesteEintraege::alle());
    check(is_string($vz) && str_starts_with($vz, 'h:') && str_ends_with($vz, '|'), 'Schlüssel');
    $id = $z->praxisSpeichern(['vz' => $vz, 'name' => 'egal', 'strasse' => 'Musterweg 1', 'ort' => '12345 Beispielstadt']);
    $p = $z->praxis($id);
    check($p['name'] === 'Praxis Dr. Beispiel' && $p['fax'] === '030 1234570' && $p['email'] === 'praxis@example.org' && $p['strasse'] === 'Musterweg 1', 'Vertretungspraxis aus dem Verzeichnis');
    problem(fn() => $z->praxisSpeichern(['vz' => $vz]), 422, 'nicht doppelt');
    problem(fn() => $z->praxisSpeichern(['vz' => 'h:gibtesnicht|']), 422, 'unbekannter Eintrag');
    $f->nachziehen($z);
    $datei = Bereiche::$wurzel . '/tasks/verzeichnis.json';
    $d = json_decode((string)file_get_contents($datei), true);
    check($d['eintraege'][$vz]['name'] === 'Praxis Dr. Beispiel' && (fileperms($datei) & 0777) === 0644, 'Liste für Aufgaben');
    // Patienten kommen nie in die Liste
    Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.02.1950', 'handy' => '0170 1234567'], 'patient', 'anna');
    Verzeichnis::speichern($rid, ['name' => 'Praxis Dr. Beispiel-Neu', 'telefon' => '030 7654321', 'fax' => '', 'email_fest' => ''], 'fest', 'anna');
    touch(Verzeichnis::$ordner . '/patienten.sqlite', time() + 5);
    check($f->nachziehen($z) === true && $z->praxis($id)['name'] === 'Praxis Dr. Beispiel-Neu' && $z->praxis($id)['fax'] === '', 'Änderung wirkt in den Vertretungspraxen');
    check(!str_contains((string)file_get_contents($datei), 'Mustermann'), 'keine Patienten für Aufgaben');
    check($f->nachziehen($z) === false, 'ohne Änderung nichts zu tun');
    [$b] = admin_browser($env);
    $s = $b->get('/verwaltung/zeiten?ansicht=praxen&p=' . $id)->body;
    check(str_contains($s, 'data-fest-wahl="name telefon fax email"') && str_contains($s, 'selected data-fest='), 'Auswahl im Formular');
    Verzeichnis::entfernen($rid);
    touch(Verzeichnis::$ordner . '/patienten.sqlite', time() + 9);
    $f->nachziehen($z);
    check($z->praxis($id)['vz'] === '' && $z->praxis($id)['name'] === 'Praxis Dr. Beispiel-Neu', 'gelöscht: Praxis bleibt');
    Bereiche::$wurzel = null;
}

function test_schliessungsstand(): void {
    $env = new Env();
    Zeiten::$heute = '2027-03-01';      // Montag
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '08:00-12:00'), []);
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2027-03-08', 'bis' => '2027-03-12', 'telefon' => '1', 'homepage' => '1', 'google' => '1']);
    $id = is_array($id) ? $id['id'] : $id;
    Bereiche::$wurzel = $env->dir . '/arbeitsplatz-stand';
    foreach (['telefon', 'homepage'] as $m) mkdir(Bereiche::$wurzel . '/' . $m, 0700, true);
    $e = $z->paket('Praxis')['ereignisse'][0]; $stand = $z->paket('Praxis')['stand'];
    check($e['id'] === $id, 'Eintrag im Paket');
    // Prüfwert in Basis, Telefon und Homepage gleich, auch nach dem Weg über die Verbindungsdatei
    require_once dirname(__DIR__, 2) . '/modules/telefon/src/Ansagenstand.php';
    require_once dirname(__DIR__, 2) . '/modules/homepage/src/Zeiten.php';
    $weg = json_decode((string)json_encode($e), true); $p = Schliessungsstand::pruef($e);
    check($p === PraxisherzTelefon\Ansagenstand::pruef($weg) && $p === PraxisherzHomepage\Zeiten::pruef($weg) && strlen($p) === 16, 'Prüfwert überall gleich');
    $google = ['ort' => 'locations/1', 'special' => true, 'letzte' => ['ok' => true, 'stand' => $stand]];
    $neu = static fn(array $pfade = ['telefon' => '/telefon', 'homepage' => '/homepage'], array $verwaltet = ['basis', 'telefon'], ?array $g = null, ?array $fehler = null, array $nutzer = ['telefon' => 'Telefon', 'homepage' => 'Homepage']): Schliessungsstand
        => new Schliessungsstand($z, 'Praxis', $nutzer, $g ?? $google, $fehler, $pfade, $verwaltet);
    $melden = static function (string $modul, string $stand, string $grund = '', ?string $pruef = null) use ($id, $p): void {
        file_put_contents(Bereiche::ordner($modul) . ($modul === 'telefon' ? '/ansagen.json' : '/homepage.json'), json_encode(['format' => 1, 'ereignisse' => [$id => ['pruef' => $pruef ?? $p, 'stand' => $stand, 'grund' => $grund]]]));
        clearstatcache();
    };
    $s = static fn(Schliessungsstand $x): array => array_column($x->fuer($id), 'stand', 'ziel');
    check($s($neu()) === ['telefon' => 'unbekannt', 'homepage' => 'unbekannt', 'google' => 'fertig'], 'noch keine Meldung');
    $melden('telefon', 'fertig'); $melden('homepage', 'fertig');
    $z1 = $neu()->fuer($id);
    check($s($neu()) === ['telefon' => 'fertig', 'homepage' => 'fertig', 'google' => 'fertig'] && $z1[0]['hoeren'] === '/telefon/ansage-schliessung/' . $id . '.wav', 'alles fertig, Ansage anhören');
    check($neu([])->fuer($id)[0]['hoeren'] === '' && array_keys($s($neu(nutzer: ['homepage' => 'Homepage'], g: ['ort' => '']))) === ['homepage'], 'ohne Zugang zum Telefon kein Anhören; was es nicht gibt, fehlt');
    Zeiten::$heute = '2027-03-04';       // zwei Praxistage vor Montag, 8. März
    check($neu()->offen() === [], 'nichts offen');
    $melden('telefon', 'fertig', '', 'aaaaaaaaaaaaaaaa');
    check($s($neu())['telefon'] === 'laeuft' && $neu()->offen() === [], 'geänderter Eintrag: vorige Fassung ist nicht fertig, aber auch keine Störung');
    $melden('telefon', 'laeuft');
    check($neu()->offen() === [], 'kein Alarm, solange gesprochen wird');
    $melden('telefon', 'fehlt', 'stimme');
    $o = $neu()->offen();
    check(count($o) === 1 && $o[0]['titel'] === 'Praxisurlaub ab 08.03.: Telefonansage fehlt' && str_contains($o[0]['text'], 'Keine Stimme') && $o[0]['link'] === '/telefon/einstellungen?b=sprachmenue', 'Punkt mit direktem Weg: ' . json_encode($o, JSON_UNESCAPED_UNICODE));
    check($neu(verwaltet: [])->offen()[0]['link'] === '/verwaltung/zeiten#k-' . $id, 'ohne Verwaltung des Telefons führt er zur Karte');
    Zeiten::$heute = '2027-03-03';
    check($neu()->offen() === [], 'drei Praxistage vorher noch nicht');
    Zeiten::$heute = '2027-03-10';
    check(str_contains($neu()->offen()[0]['titel'] ?? '', 'läuft: Telefonansage fehlt'), 'auch während des Urlaubs');
    Zeiten::$heute = '2027-03-05';
    $google['letzte'] = ['ok' => false, 'stand' => $stand];
    $o = $neu(g: $google)->offen();
    check(count($o) === 1 && str_contains($o[0]['titel'], 'Telefonansage und Google fehlen') && $o[0]['link'] === '/verwaltung/zeiten#k-' . $id, 'zwei Ziele: eine Zeile');
    check($s($neu(fehler: ['meldung' => 'x'])) === ['telefon' => 'fehlt', 'homepage' => 'fehlt', 'google' => 'fehlt'], 'nicht verteilt');
    touch(Bereiche::ordner('telefon') . '/ansagen.json', time() - 7200); clearstatcache();
    check($s($neu())['telefon'] === 'unbekannt', 'alter Stand zählt nicht');
    // Startseite: für Personen mit dem Recht, auch ohne Admin; die Karte im Kalender zeigt den Stand
    touch(Bereiche::ordner('telefon') . '/ansagen.json'); clearstatcache();
    $start = new StartSeite($env->db, 'carla', false);
    check(!str_contains($start->html(true), 'Telefonansage'), 'ohne Recht keine Zeile');
    $start->schliessung = $neu(verwaltet: []);
    check(str_contains($start->html(true), 'Praxisurlaub ab 08.03.: Telefonansage fehlt') && !str_contains($start->html(true), 'data-admin'), 'Startseite');
    $melden('telefon', 'fertig');
    $seite = new ZeitenSeite($z, 'tok'); $seite->stand = $neu();
    $h = $seite->kalenderSeite([], null, null);
    check(str_contains($h, 'data-hoeren="/telefon/ansage-schliessung/' . $id . '.wav"') && str_contains($h, '<span>Homepage</span>') && str_contains($h, 'übertragen</span>'), 'Karte zeigt Telefonansage, Homepage und Google');
    Bereiche::$wurzel = null; Zeiten::$heute = null;
}

/** Karte „Terminzeiten“ aus dem Modul Kalender: nur anzeigen, jede Angabe geprüft. */
function test_terminzeiten(): void {
    $env = new Env();
    $z = new Zeiten($env->db);
    $ordner = $env->dir . '/terminzeiten';
    mkdir($ordner);
    Terminzeiten::$ordner = $ordner;
    $schreiben = static function (mixed $d) use ($ordner): void { file_put_contents("$ordner/terminzeiten.json", is_string($d) ? $d : json_encode($d)); };
    $seite = static function () use ($z): string { $s = new ZeitenSeite($z, 'tok'); $s->terminzeiten = Terminzeiten::lesen(); return $s->wocheSeite(null, null); };
    check(Terminzeiten::lesen() === null && !str_contains($seite(), 'id="terminzeiten"'), 'ohne Datei keine Karte');
    $schreiben(['format' => 1, 'arten' => [['kennung' => 'akut', 'name' => 'Akuttermin', 'dauer' => 5, 'symbol' => 'thermometer', 'farbe' => 7, 'tage' => ['mo' => ['10:00-11:00'], 'di' => ['10:00-11:00'], 'mi' => ['08:00-09:00']]],
        ['kennung' => 'vorsorge', 'name' => '<b>Vorsorge</b>', 'dauer' => 30, 'symbol' => 'gibtesnicht', 'farbe' => 99, 'tage' => ['mo' => ['11:00-10:00', 'morgens', 7], 'xx' => ['08:00-09:00']]],
        ['kennung' => '../weg', 'name' => 'Böse', 'dauer' => 5], ['kennung' => 'x', 'name' => '', 'dauer' => 5], ['kennung' => 'y', 'name' => 'Ohne Dauer', 'dauer' => '5']]]);
    $a = Terminzeiten::lesen();
    check(array_column($a, 'kennung') === ['akut', 'vorsorge'] && $a[1]['tage'] === [] && $a[1]['farbe'] === 0 && $a[1]['symbol'] === 'kalender', 'geprüft: ' . json_encode($a));
    check(Terminzeiten::text($a[0]['tage']) === 'Mo, Di 10:00–11:00 · Mi 08:00–09:00', Terminzeiten::text($a[0]['tage']));
    $h = $seite();
    check(str_contains($h, 'id="terminzeiten"') && str_contains($h, 'href="/kalender/einstellungen?art=akut#zeiten"') && str_contains($h, '5 Min.') && str_contains($h, '30 Min.') && str_contains($h, 'noch keine Zeiten') && str_contains($h, 'Gespeichert nur im Kalender.'), 'Karte');
    check(!str_contains($h, '<b>Vorsorge') && !str_contains($h, 'Böse') && !str_contains(strstr($h, 'id="terminzeiten"'), '<input') && !str_contains(strstr($h, 'id="terminzeiten"'), '<form'), 'nur Anzeige, nichts Fremdes');
    foreach (['kaputt', ['format' => 2, 'arten' => []], ['format' => 1], '{"format":1,"arten":[],"x":"' . str_repeat('x', 70000) . '"}'] as $d) { $schreiben($d); clearstatcache(); check(Terminzeiten::lesen() === null, 'unbrauchbare Datei'); }
    // Auf der echten Seite nur, wenn das Modul installiert ist
    $schreiben(['format' => 1, 'arten' => [['kennung' => 'akut', 'name' => 'Akuttermin', 'dauer' => 5, 'symbol' => 'thermometer', 'farbe' => 7, 'tage' => ['mo' => ['10:00-11:00']]]]]);
    [$browser] = admin_browser($env, 'anna');
    check(!str_contains($browser->get('/verwaltung/zeiten?ansicht=woche')->body, 'id="terminzeiten"'), 'ohne Modul Kalender keine Karte');
    $alle = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules')), true);
    $env->modules = Praxisherz\Core\Modules::fromArray(array_values(array_filter($alle['modules'], static fn(array $m): bool => $m['module']['id'] === 'kalender')));
    check(str_contains($browser->get('/verwaltung/zeiten?ansicht=woche')->body, 'Mo 10:00–11:00'), 'mit Modul Kalender');
    Terminzeiten::$ordner = null;
}

function test_feiertage(): void {
    check(Feiertage::ostern(2026) === '2026-04-05' && Feiertage::ostern(2027) === '2027-03-28' && Feiertage::ostern(2030) === '2030-04-21', 'Ostern falsch');
    $bw = array_column(Feiertage::liste('BW', 2027), null, 'id');
    check($bw['fronleichnam']['datum'] === '2027-05-27' && $bw['fronleichnam']['art'] === 'gesetzlich', 'Fronleichnam BW');
    check($bw['drei-koenige']['art'] === 'gesetzlich' && !isset($bw['reformationstag']), 'Länderliste BW');
    check($bw['bruecke-himmelfahrt']['datum'] === '2027-05-07' && $bw['bruecke-himmelfahrt']['art'] === 'zusatz', 'Brückentag nach Himmelfahrt');
    check($bw['rosenmontag']['datum'] === '2027-02-08', 'Rosenmontag');
    $sn = array_column(Feiertage::liste('SN', 2026), null, 'id');
    check($sn['buss-und-bettag']['datum'] === '2026-11-18' && $sn['fronleichnam']['art'] === 'regional', 'Sachsen');
    check(array_column(Feiertage::liste('SN', 2027), null, 'id')['buss-und-bettag']['datum'] === '2027-11-17', 'Buß- und Bettag 2027');
    check(Feiertage::liste('XX', 2027) === [], 'unbekanntes Land');
    check(Feiertage::aktiv(['id' => 'neujahr', 'art' => 'gesetzlich'], [], []) && !Feiertage::aktiv(['id' => 'silvester', 'art' => 'zusatz'], [], []), 'Vorgaben');
    check(!Feiertage::aktiv(['id' => 'neujahr', 'art' => 'gesetzlich'], [], ['neujahr']) && Feiertage::aktiv(['id' => 'silvester', 'art' => 'zusatz'], ['silvester'], []), 'Auswahl');
}

function test_eingaben_und_texte(): void {
    $env = new Env();
    Zeiten::$heute = '2026-11-28';
    $z = new Zeiten($env->db);
    check(Zeiten::fenster('8-12, 14:00 – 18:30', 'x') === ['08:00-12:00', '14:00-18:30'], 'Zeiten einheitlich');
    check(Zeiten::fenster('8-12, 13-16 uhr', 'x') === ['08:00-12:00', '13:00-16:00'] && Zeiten::fenster('8 bis 12 Uhr und 14.30–18 h', 'x') === ['08:00-12:00', '14:30-18:00'], 'freie Schreibweisen');
    problem(fn() => Zeiten::fenster('14-12', 'x'), 422, 'Ende vor Beginn');
    problem(fn() => Zeiten::fenster('08:00-12:00, 11:00-13:00', 'x'), 422, 'Überschneidung');
    problem(fn() => Zeiten::fenster('abends', 'x'), 422, 'Unsinn');
    $z->wocheSpeichern(['mo' => '08:00-12:00, 14:00-18:00', 'sa' => ''], ['mo' => '08:00-11:30']);
    $w = $z->woche();
    check($w['sprech']['mo'] === '08:00-12:00, 14:00-18:00' && $w['telefon']['mo'] === '08:00-11:30' && $w['sprech']['sa'] === '', 'Woche gespeichert');
    $a = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789']);
    $b = $z->praxisSpeichern(['name' => 'Hausarztpraxis Max Mustermann', 'telefon' => '01234/98765']);
    problem(fn() => $z->praxisSpeichern(['name' => '<script>']), 422, 'Zeichen im Namen');
    problem(fn() => $z->praxisSpeichern(['name' => 'X', 'telefon' => 'ruf an']), 422, 'Telefon');
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '23.12.2026', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1',
        'v_von' => ['2026-12-23', '', ''], 'v_bis' => ['2026-12-31', '', ''], 'v_praxis' => [$a, '', '']]);
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1',
        'v_von' => ['2026-12-23', '2027-01-02'], 'v_bis' => ['2026-12-31', '2027-01-03'], 'v_praxis' => [$a, $b]]);
    $e = $z->ereignis($id);
    check(count($z->ereignisse()) === 1 && count($e['vertretung']) === 2 && $e['vertretung'][1]['praxen'] === [$b], 'Vertretung je Zeitraum');
    problem(fn() => $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2026-12-20']), 422, 'Bis vor Von');
    // Praxisurlaub für alle Mitarbeiter (Modul Personal): nur Art „Urlaub“, nur ganztags; steht als „personal“ im Paket
    check($e['personal'] === false && $z->paket()['ereignisse'][0]['personal'] === false, 'ohne Haken kein Urlaub bei den Mitarbeitern');
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1', 'personal' => '1',
        'v_von' => ['2026-12-23', '2027-01-02'], 'v_bis' => ['2026-12-31', '2027-01-03'], 'v_praxis' => [$a, $b]]);
    check($z->ereignis($id)['personal'] === true && $z->paket()['ereignisse'][0]['personal'] === true, 'Haken „Urlaub bei allen Mitarbeitern“ gespeichert und im Paket');
    problem(fn() => $z->ereignisSpeichern(['art' => 'fortbildung', 'von' => '2026-12-28', 'personal' => '1']), 422, 'Urlaub für alle nur bei Art Urlaub');
    problem(fn() => $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-28', 'stunden' => '14-18', 'personal' => '1']), 422, 'Urlaub für alle nur ganztags');
    problem(fn() => $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'v_von' => ['2026-12-01'], 'v_bis' => [''], 'v_praxis' => [$a]]), 422, 'Vertretung außerhalb');
    problem(fn() => $z->ereignisSpeichern(['art' => 'sonder', 'von' => '2026-12-31']), 422, 'Sonderöffnung ohne Zeiten');
    problem(fn() => $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '31.02.2026']), 422, 'ungültiges Datum');
    problem(fn() => $z->praxisLoeschen($a), 409, 'Praxis in Benutzung gelöscht');
    $ansage = $z->ansage($e, [$a => $z->praxis($a), $b => $z->praxis($b)]);
    check(str_contains($ansage, 'vom 23. Dezember bis 3. Januar geschlossen') && str_contains($ansage, 'Vom 23. Dezember bis 31. Dezember vertritt uns Praxis Dr. med. Erika Beispiel, Telefon 0 1 2 3 4, 5 6 7 8 9')
        && str_contains($ansage, 'Hausarztpraxis Max Mustermann, Telefon 0 1 2 3 4, 9 8 7 6 5') && str_contains($ansage, '1 1 6, 1 1 7'), 'Ansage: ' . $ansage);
    check(Zeiten::satz($e) === 'Die Praxis ist vom 23.12. bis 03.01. geschlossen.', 'Satz Homepage');
    $s = $z->ereignisSpeichern(['art' => 'sonder', 'von' => '2026-12-30', 'zeiten' => '8-12']);
    check(str_contains($z->ansage($z->ereignis($s), []), 'nur von 8 Uhr bis 12 Uhr geöffnet') && !str_contains($z->ansage($z->ereignis($s), []), '116'), 'Ansage Sonderöffnung');
    // Feiertage: Land wählen, Rosenmontag dazu, Neujahr ab
    $z->feiertageSpeichern('BW', [], [], true, true);
    $z->feiertageSpeichern('BW', ['rosenmontag', 'neujahr', 'heiligabend'], ['rosenmontag', 'heiligabend'], true, false);
    $f = $z->feiertage();
    check($f['land'] === 'BW' && $f['an'] === ['rosenmontag', 'heiligabend'] && $f['aus'] === ['neujahr'] && !$f['homepage'], 'Feiertagsauswahl: ' . json_encode($f));
    $p = $z->paket('Praxis Beispiel');
    $ids = array_column($p['ereignisse'], 'id');
    check($p['format'] === 1 && preg_match('/^[0-9a-f]{32}$/', $p['stand']) && $p['woche']['telefon']['mo'] === ['08:00-11:30'] && $p['woche']['telefon']['di'] === [], 'Paket Woche');
    check(in_array('f-rosenmontag-2027', $ids, true) && !in_array('f-neujahr-2027', $ids, true), 'Feiertage im Paket nach Auswahl');
    check(!in_array('f-weihnachten-1-2026', $ids, true) && !in_array('f-heiligabend-2026', $ids, true), 'Feiertag im Urlaub doppelt');
    check(in_array('f-weihnachten-1-2028', $ids, true), 'Feiertage der nächsten Jahre fehlen');
    // Vollständige Feiertagsliste (für Urlaubstage im Modul Personal): auch vergangene und solche im Praxisurlaub, abgewählte nicht
    $ft = array_column($p['feiertage']['tage'], 'name', 'datum');
    $jahr0 = (int)substr(Zeiten::heute(), 0, 4);
    check($p['feiertage']['von'] === ($jahr0 - 1) . '-01-01' && $p['feiertage']['bis'] === ($jahr0 + 2) . '-12-31' && isset($ft[$jahr0 . '-12-25'], $ft[($jahr0 - 1) . '-12-25'], $ft[$jahr0 . '-12-24'])
        && !isset($ft[$jahr0 . '-01-01']) && !isset($ft[($jahr0 + 1) . '-01-01']) && array_keys($ft) === array_unique(array_keys($ft)), 'Feiertagsliste im Paket: ' . json_encode(array_slice($ft, 0, 4)));
    $u = $p['ereignisse'][array_search($id, $ids, true)];
    check($u['vertretung'][0]['praxen'][0]['name'] === 'Praxis Dr. med. Erika Beispiel' && !isset($u['vertretung'][0]['praxen'][0]['id']) && $u['homepage'] && $u['ansage'] !== '', 'Vertretung im Paket');
    check(strlen(json_encode($p, JSON_UNESCAPED_UNICODE)) < 60000, 'Paket zu groß');
    // Vergangenes fällt heraus
    Zeiten::$heute = '2027-02-01';
    check(!in_array($id, array_column($z->paket()['ereignisse'], 'id'), true), 'Vergangenes im Paket');
    Zeiten::$heute = null;
}

function test_seite_und_recht(): void {
    [$env, $c] = con_env(['mail' => ['host' => 'smtp.example.org', 'port' => 587, 'absender' => 'praxis@example.org']]);
    Zeiten::$heute = '2026-11-28';
    $mods = [];
    foreach ($env->modules->all() as $id => $m) { if ($id === 'kasse') $m['connections'][] = ['id' => 'zeiten', 'purpose' => 'Test', 'required' => false]; $mods[] = $m; }
    $env->modules = Praxisherz\Core\Modules::fromArray($mods);
    $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
    check(in_array('core:zeiten', (new Groups($env->db, $env->modules))->get('MFA')['rechte'], true), 'MFA ohne Recht Öffnungszeiten');
    // MFA (ohne Basis-Admin): sieht nur Öffnungszeiten unter Praxis
    [$cid] = $env->user('carla');
    $env->users->setRoles($cid, ['MFA']);
    $m = new Browser($env);
    $m->web = fn() => $m->defaultWeb(null, null, $c);
    $m->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $m->get('/konto');
    $p = $m->get('/verwaltung/zeiten');
    check($p->status === 200 && str_contains($p->body, 'Öffnungszeiten') && str_contains($p->body, 'href="/verwaltung/zeiten"') && !str_contains($p->body, 'href="/verwaltung/benutzer"'), 'MFA: Seite/Menü ' . $p->status);
    check($m->get('/verwaltung/praxis')->status === 403, 'MFA in der Verwaltung');
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'praxis', 'name' => 'Praxis Dr. med. Erika Beispiel', 'telefon' => '01234 56789']);
    check($r->status === 303, 'Praxis anlegen: ' . $r->status . substr($r->body, 0, 300));
    $q = req_v($env);
    check($q['action'] === 'zeiten' && $q['daten']['format'] === 1, 'Verteilung nicht angestoßen');
    $pid = (new Zeiten($env->db))->praxen()[0]['id'];
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'ereignis', 'art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'titel' => 'Weihnachtsurlaub', 'homepage' => '1', 'telefon' => '1',
        'v_von' => ['', ''], 'v_bis' => ['', ''], 'v_praxis' => [$pid, '']]);
    // Nach dem Speichern schließt das Formular: leeres Formular für den nächsten Eintrag, Kalender im Monat des Eintrags.
    check($r->status === 303 && $r->header('Location') === '/verwaltung/zeiten?neu=1&monat=2026-12', 'Schließung speichern: ' . $r->header('Location'));
    req_v($env);
    $p = $m->follow();
    check(str_contains($p->body, 'Neue Schließung') && !str_contains($p->body, 'name="id"') && str_contains($p->body, 'class="t u') && str_contains($p->body, 'Gespeichert.'), 'Seite nach dem Speichern');
    $eid = (new Zeiten($env->db))->ereignisse()[0]['id'];
    $p = $m->get('/verwaltung/zeiten?e=' . $eid);
    check(str_contains($p->body, 'So hört es der Anrufer') && str_contains($p->body, 'In dieser Zeit vertritt uns Praxis Dr. med. Erika Beispiel') && str_contains($p->body, 'data-zt-ansage'), 'Eintrag öffnen');
    // Vorschau beim Tippen: rechnet aus der Eingabe, speichert nichts
    $vs = $m->post('/verwaltung/zeiten', ['aktion' => 'vorschau', 'art' => 'urlaub', 'von' => '2027-02-01', 'bis' => '2027-02-05', 'titel' => '', 'telefon' => '1',
        'v_von' => [''], 'v_bis' => [''], 'v_praxis' => [$pid]]);
    $j = json_decode($vs->body, true);
    check($vs->status === 200 && $j['ok'] === true && str_contains($j['ansage'], 'vertritt uns Praxis Dr. med. Erika Beispiel') && str_contains($j['satz'], '01.02. bis 05.02.')
        && count((new Zeiten($env->db))->ereignisse()) === 1, 'Vorschau: ' . $vs->body);
    $vf = json_decode($m->post('/verwaltung/zeiten', ['aktion' => 'vorschau', 'art' => 'urlaub', 'von' => '2027-02-05', 'bis' => '2027-02-01'])->body, true);
    check($vf['ok'] === false && str_contains($vf['fehler'], 'liegt vor'), 'Vorschau mit Fehler');
    // Vorbelegt aus dem Kalender („Arzt fällt aus“): Art, Zeitraum und Stunden; Unbekanntes fällt weg
    $vor = $m->get('/verwaltung/zeiten?neu=1&art=geschlossen&von=2026-12-07&bis=2026-12-08&stunden=10:00-13:30')->body;
    check(preg_match('/<option value="geschlossen" selected/', $vor) === 1 && preg_match('/name="von"[^>]*value="2026-12-07"/', $vor) === 1 && preg_match('/name="bis"[^>]*value="2026-12-08"/', $vor) === 1 && preg_match('/name="stunden"[^>]*value="10:00-13:30"/', $vor) === 1, 'Schließung vorbelegt');
    $vor = $m->get('/verwaltung/zeiten?neu=1&art=xyz&stunden=%3Cb%3E')->body;
    check(preg_match('/<option value="urlaub" selected/', $vor) === 1 && preg_match('/name="stunden"[^>]*value="[^"]/', $vor) === 0, 'Unbekanntes fällt weg');
    check($m->get('/verwaltung/zeiten?neu=1&art[]=x&stunden[]=x')->status === 200, 'Listen in der Adresse');
    $neuSeite = $m->get('/verwaltung/zeiten?neu=1')->body;
    check(str_contains($neuSeite, 'data-zt-vorschau') && str_contains($neuSeite, 'So hört es der Anrufer'), 'Vorschau auch bei neuem Eintrag');
    // Jahresplaner (Entwurf C): Zeitraum wählen, „Wir vertreten“ eintragen, Tag öffnen, Zeitraum entfernen, „Praxis geschlossen“
    $jp = $m->get('/verwaltung/zeiten?von=2027-01-22&bis=2027-01-18')->body;
    check(str_contains($jp, 'data-zt-jahr') && str_contains($jp, 'zt-umschalter') && str_contains($jp, 'name="praxen[]" value="' . $pid . '"') && str_contains($jp, 'value="2027-01-18"')
        && str_contains($jp, 'class="t sel" data-d="2027-01-18"'), 'Auswahl im Jahresplaner');
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'vertreten', 'von' => '2027-01-18', 'bis' => '2027-01-22', 'praxen' => [$pid], 'neue_praxis' => 'Praxis am Markt', 'notiz' => '']);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/zeiten?tag=2027-01-18' && count((new Zeiten($env->db))->vertretungen()) === 2, 'Wir vertreten eintragen: ' . $r->status);
    req_v($env);
    $vt = $m->follow()->body;
    check(str_contains($vt, 'Wir vertreten am 18.01.2027') && str_contains($vt, 'Praxis am Markt') && str_contains($vt, 'class="t v') && str_contains($vt, 'Vertretung für 2 Praxen eingetragen.'), 'Tag mit Vertretung');
    // Mehrere Praxen am selben Tag: dunkler (Wunsch des Nutzers 21.12.2026)
    check(str_contains($vt, 'class="t v v2') && !str_contains($vt, ' v3') && str_contains($vt, 'dunkler = mehrere Praxen'), 'Jahr: zwei Praxen dunkler');
    check(str_contains($m->get('/verwaltung/zeiten?zeit=monat&ab=2027-01')->body, '<i class="vt v2"'), 'Monat: Balken für zwei Praxen dunkler');
    check(str_contains($m->get('/verwaltung/zeiten?zeit=woche&woche=2027-01-18')->body, '<small class="vt v2">Wir vertreten:'), 'Woche: zwei Praxen dunkler');
    check(ZeitenSeite::vStufe(1) === '' && ZeitenSeite::vStufe(2) === 'v2' && ZeitenSeite::vStufe(3) === 'v3' && ZeitenSeite::vStufe(5) === 'v3', 'Stufen je Zahl der Praxen');
    $start = $m->get('/')->body;
    check(str_contains($start, 'id="praxiskalender"') && str_contains($start, 'Vertretung für 2 Praxen: 5 Tage') && str_contains($start, 'ab 18.01.') && str_contains($start, 'Weihnachtsurlaub'), 'Startseite: Praxiskalender');
    $v = (new Zeiten($env->db))->vertretungen()[0];
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'vertreten-weg', 'id' => $v['id'], 'von' => '2027-01-18', 'bis' => '2027-01-22']);
    check($r->status === 303 && count((new Zeiten($env->db))->vertretungen()) === 1, 'Zeitraum entfernt');
    req_v($env);
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'schliessen', 'art' => 'fortbildung', 'von' => '2027-03-15', 'bis' => '2027-03-16', 'titel' => '', 'homepage' => '1']);
    $neuE = array_values(array_filter((new Zeiten($env->db))->ereignisse(), fn($x) => $x['art'] === 'fortbildung'));
    check($r->status === 303 && count($neuE) === 1 && $r->header('Location') === '/verwaltung/zeiten?e=' . $neuE[0]['id'] && $neuE[0]['homepage'] && !$neuE[0]['telefon'], 'Praxis geschlossen aus dem Planer');
    req_v($env);
    check($m->post('/verwaltung/zeiten', ['aktion' => 'vertreten', 'von' => '2027-01-18', 'bis' => '2027-01-22'])->status === 422, 'ohne Praxis abgelehnt');
    // Reiter „Vertretung“: Matrix, Anfrage per E-Mail (Ton der Praxis) und per Fax-Bogen, Antwort von Hand
    $zz = new Zeiten($env->db);
    $zz->wocheSpeichern(['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12'], []);
    $pm = $zz->praxisSpeichern(['name' => 'Praxis Dr. med. Max Beispiel', 'email' => 'praxis@example.org', 'stil' => 'persoenlich', 'anrede' => 'Liebe Erika', 'hzv' => '1']);
    $pf = $zz->praxisSpeichern(['name' => 'Hausarztpraxis Erika Muster', 'fax' => '030 1234571']);
    $mx = $m->get('/verwaltung/zeiten?ansicht=vertretung')->body;
    check(str_contains($mx, 'zt-matrix') && str_contains($mx, 'name="w[]" value="' . $eid . '|' . $pm . '"') && str_contains($mx, 'data-zt-weg="fax"') && str_contains($mx, 'Liebe Erika,')
        && str_contains($mx, 'HZV-Patientinnen') && str_contains($mx, 'aria-current="page"'), 'Matrix mit Haken und Anschreiben');
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'vertretung-senden', 'w' => [$eid . '|' . $pm, $eid . '|' . $pf], 'notiz' => [$eid => 'Labor bitte nur Notfälle'],
        'absender' => 'Carla Muster', 'fax' => '030 1234567', 'tage' => '14']);
    $mail = [];
    foreach (anfragen_v($env) as $f) { $x = json_decode((string)file_get_contents($f), true); if ($x['action'] === 'mail-senden') $mail = $x; }
    anfragen_v_leeren($env);
    check($r->status === 303 && $r->header('Location') === '/verwaltung/zeiten?ansicht=vertretung&fax=' . $pf && $mail['action'] === 'mail-senden' && $mail['an'] === 'praxis@example.org'
        && str_contains($mail['text'], 'Liebe Erika,') && str_contains($mail['text'], 'Labor bitte nur Notfälle') && str_contains($mail['text'], 'Carla Muster') && str_starts_with($mail['betreff'], 'Vertretung gesucht: 23.12.'),
        'Anfrage per E-Mail: ' . json_encode($mail, JSON_UNESCAPED_UNICODE));
    $st = array_column(Zeiten::anfragen((new Zeiten($env->db))->ereignis($eid)), 'weg', 'praxis');
    check($st[$pm] === 'mail' && $st[$pf] === 'fax', 'Anfragen vermerkt');
    $fx = $m->follow()->body;
    check(str_contains($fx, 'Fax-Bögen bereit') && str_contains($fx, 'vertretung.pdf?p=' . $pf) && str_contains($fx, 'offen'), 'Fax-Bogen bereit');
    $pdf = $m->get('/verwaltung/zeiten/vertretung.pdf?p=' . $pf);
    check($pdf->status === 200 && str_starts_with($pdf->body, '%PDF-') && str_contains($pdf->body, 'Vertretungsanfrage') && str_contains($pdf->body, 'Ausgef'), 'Fax-Bogen als PDF');
    check($m->get('/verwaltung/zeiten/vertretung.pdf?p=' . $pid)->status === 404, 'ohne offene Anfrage kein Bogen');
    $an = $m->get('/verwaltung/zeiten?ansicht=vertretung&a=' . $eid . '&p=' . $pf)->body;
    check(str_contains($an, 'Antwort von Hausarztpraxis Erika Muster') && str_contains($an, 'name="tage[]" value="2026-12-23"'), 'Antwort-Karte');
    $r = $m->post('/verwaltung/zeiten', ['aktion' => 'vertretung-antwort', 'a' => $eid, 'p' => $pf, 'stand' => 'teil', 'tage' => ['2026-12-28', '2026-12-29'], 'notiz' => 'nur vormittags']);
    anfragen_v_leeren($env);
    $e = (new Zeiten($env->db))->ereignis($eid);
    check($r->status === 303 && in_array(['von' => '2026-12-28', 'bis' => '2026-12-29', 'praxen' => [$pf]], $e['vertretung'], true) && array_column(Zeiten::anfragen($e), 'stand', 'praxis')[$pf] === 'teil', 'Antwort eingetragen');
    check(str_contains($m->get('/verwaltung/zeiten?ansicht=vertretung')->body, '28.12. – 29.12.'), 'Zelle zeigt die Zusage');
    $f = $m->post('/verwaltung/zeiten', ['aktion' => 'ereignis', 'art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2026-12-01', 'titel' => '<b>x']);
    check($f->status === 422 && str_contains($f->body, 'liegt vor') && str_contains($f->body, '&lt;b&gt;x'), 'Fehler mit Eingabe zurück');
    $w = $m->post('/verwaltung/zeiten', ['aktion' => 'woche', 'sprech' => ['08:00-12:00', '08-12', '', '', '', '', ''], 'telefon' => array_fill(0, 7, '')]);
    check($w->status === 303 && (new Zeiten($env->db))->woche()['sprech']['di'] === '08:00-12:00', 'Woche über die Seite');
    req_v($env);
    $ft = $m->post('/verwaltung/zeiten', ['aktion' => 'feiertage', 'land' => 'BY', 'jahr' => '2027', 'f_telefon' => '1']);
    check($ft->status === 303 && (new Zeiten($env->db))->feiertage()['land'] === 'BY', 'Feiertage über die Seite');
    req_v($env);
    $fs = $m->get('/verwaltung/zeiten?ansicht=feiertage&jahr=2027')->body;
    check(str_contains($fs, 'Mariä Himmelfahrt') && str_contains($fs, 'nur in Teilen des Landes') && str_contains($fs, 'name="haken[]" value="neujahr" checked'), 'Feiertagsliste Bayern');
    check(str_contains($m->get('/verwaltung/zeiten?ansicht=praxen')->body, 'Praxis Dr. med. Erika Beispiel'), 'Praxenliste');
    $ein = $m->get('/verwaltung/zeiten?ansicht=dienst')->body;
    check(str_contains($ein, '>Einstellungen</a>') && str_contains($ein, 'nav class="unter-reiter"') && str_contains($ein, 'href="/verwaltung/zeiten?ansicht=dienst" aria-current="page"')
        && str_contains($ein, 'href="/verwaltung/zeiten?ansicht=praxen"') && !str_contains($ein, 'mit-icon" href="/verwaltung/zeiten?ansicht=praxen"'), 'Reiter Einstellungen mit Unterreitern (Entwurf A)');
    check(!str_contains($m->get('/verwaltung/zeiten?ansicht=woche')->body, 'unter-reiter'), 'Unterreiter nur unter Einstellungen');
    $ul = $m->get('/verwaltung/zeiten?ansicht=urlaube')->body;
    check(str_contains($ul, 'Urlaube und Schließungen') && str_contains($ul, '>Weihnachtsurlaub</a>') && str_contains($ul, '12 Tage') && str_contains($ul, '<td>Praxis Dr. med. Erika Beispiel')
        && str_contains($ul, 'aria-current="page"') && !str_contains($ul, 'mit-icon" href="/verwaltung/zeiten?ansicht=urlaube"'), 'Urlaube als Liste, gehört zum Reiter Kalender');
    // Kalender (19.12.2026): höchstens fünf Knöpfe, „+“ fragt „Praxis geschlossen“ oder „Wir vertreten“, links die nächsten Schließungen mit Abdeckung
    $kal = $m->get('/verwaltung/zeiten')->body;
    check(substr_count($kal, 'class="button primary mit-icon"') + substr_count($kal, 'class="button secondary mit-icon" href="/verwaltung/zeiten?ansicht=') === 3
        && str_contains($kal, 'class="plus-menue"') && str_contains($kal, 'href="/verwaltung/zeiten?neu=1"') && str_contains($kal, 'href="/verwaltung/zeiten?wir=1"'), 'Kopf: Kalender, Zeiten, Einstellungen und das „+“ mit Auswahl');
    check(str_contains($kal, 'Nächste Schließungen') && str_contains($kal, 'class="zt-deckung"') && str_contains($kal, '>Weihnachtsurlaub</a>') && str_contains($kal, 'Praxistagen vertreten')
        && str_contains($kal, '?ansicht=vertretung#u-') && str_contains($kal, 'Wir vertreten</h2>') && str_contains($kal, 'class="zt-grid zt-kal"'), 'Kalender: Karten mit Abdeckung und Weg zum Anfragen');
    check(str_contains($m->get('/verwaltung/zeiten?wir=1')->body, 'id="zt-art-vt" checked'), '„+“ → Wir vertreten wählt den Teil vor');
    // Ebenen aus dem Modul Personal: ohne Datei keine Chips; mit Datei Striche, Wortlaut am Tag und in der Auswahl; Ungültiges fällt weg
    $eo = sys_get_temp_dir() . '/ph-kal-' . bin2hex(random_bytes(4));
    mkdir($eo, 0700);
    \Praxisherz\Core\Kalenderebenen::$ordner = $eo;
    check(!str_contains($m->get('/verwaltung/zeiten')->body, 'data-zt-ebenen'), 'ohne Datei des Moduls Personal keine Ebenen');
    $t1 = \Praxisherz\Core\Zeiten::plus(\Praxisherz\Core\Zeiten::heute(), 20);
    while ((int)date('N', (int)strtotime($t1 . ' 12:00:00')) !== 1) $t1 = \Praxisherz\Core\Zeiten::plus($t1, 1);   // Montag: am Wochenende zeigt der Kalender keine Striche
    $t2 = \Praxisherz\Core\Zeiten::plus($t1, 2);
    file_put_contents($eo . '/kalender.json', json_encode(['format' => 1, 'team' => [
        ['name' => 'Carla Beispiel', 'login' => 'carla', 'art' => 'urlaub', 'halb' => '', 'von' => $t1, 'bis' => $t2],
        ['name' => 'Ben <b>Beispiel', 'login' => 'Nicht Gültig', 'art' => 'krank', 'halb' => 'vm', 'von' => $t1, 'bis' => $t1],
        ['name' => 'Ohne Datum', 'art' => 'urlaub', 'von' => 'morgen', 'bis' => $t1], 'kaputt',
    ], 'lehr' => [['name' => 'Mia Beispiel', 'art' => 'Famulatur', 'von' => $t2, 'bis' => $t2]]]));
    $eb = \Praxisherz\Core\Kalenderebenen::lesen();
    check(count($eb['team']) === 2 && $eb['team'][1]['art'] === 'abwesend' && $eb['team'][1]['login'] === '' && count($eb['lehr']) === 1, 'Ebenen geprüft: fremde Art wird „abwesend“, ungültige Zeilen fallen weg');
    $kal = $m->get('/verwaltung/zeiten')->body;
    check(str_contains($kal, 'data-zt-ebenen') && str_contains($kal, 'data-ebene="team"') && str_contains($kal, 'data-ebene="lehr"') && str_contains($kal, 'class="zt-str zt-e-team"')
        && str_contains($kal, 'Urlaub: Carla Beispiel · abwesend: Ben &lt;b&gt;Beispiel (vormittags)') && str_contains($kal, 'Lehrpraxis: Mia Beispiel (Famulatur)')
        && !str_contains($kal, 'Ben <b>'), 'Kalender zeigt Team und Lehrpraxis, Namen maskiert');
    check(str_contains($m->get('/verwaltung/zeiten?von=' . $t1 . '&bis=' . $t2)->body, 'class="zt-wahl-team small">In dieser Zeit – Urlaub: Carla Beispiel'), 'Auswahl nennt, wer in der Zeit fehlt');
    // Monat als Zeitstrahl und Woche als Zeitraster (Wahl des Nutzers 19.12.2026: Monat B, Woche A)
    $eb2 = json_decode((string)file_get_contents($eo . '/kalender.json'), true);
    $eb2['personen'] = [['name' => 'Dora Muster', 'login' => 'dora'], ['name' => 'Carla Beispiel', 'login' => 'carla'], 'kaputt', ['name' => '']];
    file_put_contents($eo . '/kalender.json', json_encode($eb2));
    check(count(\Praxisherz\Core\Kalenderebenen::lesen()['personen']) === 2, 'Personenliste geprüft');
    $mo = $m->get('/verwaltung/zeiten?zeit=monat&ab=' . substr($t1, 0, 7))->body;
    $n = (int)date('t', (int)strtotime($t1 . ' 12:00:00'));
    check(str_contains($mo, 'class="zt-zs tage-' . $n . '"') && str_contains($mo, 'data-zt-jahr="/verwaltung/zeiten?zeit=monat&amp;ab=' . substr($t1, 0, 7) . '"') && substr_count($mo, ' data-d="') === $n
        && str_contains($mo, '>Dora Muster</span>') && str_contains($mo, '>Carla Beispiel</span>') && str_contains($mo, 'title="Urlaub"') && str_contains($mo, '>Mia Beispiel (Famulatur)</span>')
        && str_contains($mo, '<a href="/verwaltung/zeiten?zeit=monat&amp;ab=' . substr($t1, 0, 7) . '" aria-current="true"') && str_contains($mo, 'zt-grid zt-kal zt-weit'), 'Monat: Zeile je Person (auch ohne Abwesenheit) und Lehrpraxis, Tage anklickbar');
    $wo = $m->get('/verwaltung/zeiten?zeit=woche&woche=' . $t2)->body;
    check(str_contains($wo, 'class="zt-wo spalten-') && str_contains($wo, 'data-zt-jahr="/verwaltung/zeiten?zeit=woche&amp;woche=' . $t1 . '"') && str_contains($wo, 'data-d="' . $t1 . '"')
        && str_contains($wo, '<small class="zt-e-team">Urlaub: Carla Beispiel') && str_contains($wo, '<span class="c o') && str_contains($wo, '<span class="c"'), 'Woche: beginnt am Montag, Sprechzeiten hell, Team im Tageskopf');
    $aw = $m->get('/verwaltung/zeiten?zeit=woche&von=' . $t1 . '&bis=' . $t2)->body;
    check(str_contains($aw, 'data-d="' . $t1 . '"') && str_contains($aw, 'href="/verwaltung/zeiten?zeit=woche&amp;woche=' . $t1 . '">Abbrechen'), 'Auswahl in der Woche: „Abbrechen“ führt in dieselbe Woche zurück');
    check(str_contains($m->get('/verwaltung/zeiten?zeit=unsinn')->body, 'class="zt-jahr"'), 'unbekannte Ansicht zeigt das Jahr');
    // Beantragtes, zu wenig Personal und Bereitschaftsdienst in Jahr, Monat und Woche
    $eb4 = $eb2;
    $eb4['offen'] = [['name' => 'Dora Muster', 'login' => 'dora', 'art' => 'krank', 'halb' => '', 'von' => $t1, 'bis' => $t1], ['name' => '', 'von' => $t1, 'bis' => $t1]];
    $eb4['knapp'] = [['tag' => $t1, 'text' => 'MFA 1 von 2 <i>'], ['tag' => 'morgen', 'text' => 'x'], 'x'];
    file_put_contents($eo . '/kalender.json', json_encode($eb4));
    $gel = \Praxisherz\Core\Kalenderebenen::lesen();
    check(count($gel['offen']) === 1 && $gel['offen'][0]['art'] === 'abwesend' && $gel['knapp'] === [$t1 => 'MFA 1 von 2 <i>'] && count($gel['team']) === 2, 'Beantragtes getrennt vom Team, knappe Tage geprüft');
    $ja = $m->get('/verwaltung/zeiten?ab=' . substr($t1, 0, 7))->body;
    $zelle = static function (string $html, string $d): string { return preg_match('#<a class="[^"]*" data-d="' . $d . '".*?</a>#s', $html, $x) ? $x[0] : ''; };
    check(str_contains($zelle($ja, $t1), 'beantragt: Dora Muster – zu wenig Personal: MFA 1 von 2 &lt;i&gt;') && str_contains($zelle($ja, $t1), '<i class="fr"></i>') && str_contains($zelle($ja, $t1), 'zt-e-knapp')
        && !str_contains($zelle($ja, $t2), 'zt-e-knapp'), 'Jahr: Beantragtes gestrichelt, rote Marke bei zu wenig Personal');
    $mo = $m->get('/verwaltung/zeiten?zeit=monat&ab=' . substr($t1, 0, 7))->body;
    check(str_contains($mo, '>Zu wenig Personal</span>') && str_contains($mo, '<i class="kn" title="MFA 1 von 2 &lt;i&gt;"></i>') && str_contains($mo, '<i class="fr" title="beantragt"></i>'), 'Monat: eigene Zeile und umrandeter Balken');
    check(str_contains($m->get('/verwaltung/zeiten?zeit=woche&woche=' . $t1)->body, ' · beantragt: Dora Muster</small>')
        && str_contains($m->get('/verwaltung/zeiten?von=' . $t1 . '&bis=' . $t2)->body, 'beantragt: Dora Muster'), 'Woche und Auswahl nennen Beantragtes');
    $zd = new \Praxisherz\Core\Zeiten($env->db);
    check(($zd->dienste() !== []) === str_contains($ja, 'data-ebene="bereit"'), 'Chip „Bereitschaftsdienst“ nur mit eingetragenem Dienst');
    $sa = \Praxisherz\Core\Zeiten::plus($t1, 5);
    $vorDienst = $env->db->setting('zeiten.dienste'); $vorPraxen = $env->db->setting('zeiten.praxen');
    $env->db->store('zeiten.praxen', json_encode([['id' => str_repeat('d', 16), 'name' => 'Praxis Dienst', 'strasse' => '', 'ort' => '', 'telefon' => '', 'homepage' => '', 'hinweis' => '']]));
    $env->db->store('zeiten.dienste', json_encode([['id' => 'dsa', 'wann' => 'sa', 'datum' => '', 'von' => '09:00', 'bis' => '21:30', 'praxis' => str_repeat('d', 16)],
        ['id' => 'dmo', 'wann' => 'mo', 'datum' => '', 'von' => '18:00', 'bis' => '08:00', 'praxis' => str_repeat('d', 16)]]));
    $ja = $m->get('/verwaltung/zeiten?ab=' . substr($sa, 0, 7))->body;
    check(str_contains($zelle($ja, $sa), 'Bereitschaftsdienst: Praxis Dienst 9–21:30 Uhr') && str_contains($zelle($ja, $sa), 'zt-e-bereit'), 'Jahr: Bereitschaftsdienst am freien Tag');
    check(!str_contains($m->get('/verwaltung/zeiten?ab=' . substr($t1, 0, 7))->body, 'Praxis Dienst 18–8 Uhr"><span') && !str_contains($zelle($m->get('/verwaltung/zeiten?ab=' . substr($t1, 0, 7))->body, $t1), 'Bereitschaftsdienst:'), 'Jahr: an Praxistagen keine Marke');
    $mo = $m->get('/verwaltung/zeiten?zeit=monat&ab=' . substr($t1, 0, 7))->body;
    check(str_contains($mo, '>Bereitschaftsdienst</span>') && str_contains($mo, 'data-ebene="bereit"') && str_contains($mo, 'title="Praxis Dienst 18–8 Uhr"'), 'Monat: Zeile „Bereitschaftsdienst“ an jedem Tag mit Dienst');
    $env->db->store('zeiten.dienste', (string)$vorDienst); $env->db->store('zeiten.praxen', (string)$vorPraxen);
    file_put_contents($eo . '/kalender.json', json_encode($eb2));
    // Dienste aus dem Dienstplan in der Woche: Balken je Person, Warnung bei zu wenig Personal während der Sprechzeit
    $K = '\\Praxisherz\\Core\\Kalenderebenen';
    $dz = fn(string $n, string $art, int $von, int $bis) => ['name' => $n, 'login' => '', 'art' => $art, 'tag' => '2027-01-04', 'von' => $von, 'bis' => $bis, 'platz' => ''];
    check($K::knapp([$dz('A', 'mfa', 450, 780), $dz('B', 'mfa', 480, 600), $dz('C', 'arzt', 480, 1080)], [[480, 720], [900, 1080]], [['art' => 'mfa', 'name' => 'MFA', 'zahl' => 2]])
        === ['10:00–12:00 nur 1 MFA', '15:00–18:00 ohne MFA'], 'knapp: Zeiten unter der Mindestbesetzung, nur in der Sprechzeit');
    check($K::knapp([$dz('A', 'mfa', 450, 780)], [[480, 720]], []) === [] && $K::knapp([], [[480, 540]], [['art' => '', 'name' => 'Personen', 'zahl' => 1]]) === ['8:00–9:00 niemand im Dienst'], 'knapp: ohne Vorgabe keine Warnung; niemand im Dienst');
    $eb3 = json_decode((string)file_get_contents($eo . '/kalender.json'), true);
    $eb3['dienste'] = [['name' => 'Carla Beispiel', 'login' => 'carla', 'art' => 'mfa', 'tag' => $t1, 'von' => 450, 'bis' => 780, 'platz' => 'Empfang'], ['name' => 'Kaputt', 'tag' => $t1, 'von' => 900, 'bis' => 800], 'x'];
    $eb3['mindest'] = [['art' => 'mfa', 'name' => 'MFA', 'zahl' => 2], ['art' => 'mfa', 'name' => 'MFA', 'zahl' => 0]];
    file_put_contents($eo . '/kalender.json', json_encode($eb3));
    $gel = \Praxisherz\Core\Kalenderebenen::lesen();
    check(count($gel['dienste']) === 1 && count($gel['mindest']) === 1, 'Dienste und Mindestbesetzung geprüft');
    $wo = $m->get('/verwaltung/zeiten?zeit=woche&woche=' . $t2)->body;
    check(str_contains($wo, 'data-ebene="dienst"') && str_contains($wo, 'class="zt-db zt-e-dienst"') && str_contains($wo, 'title="Carla Beispiel 7:30–13:00 · Empfang">CB</i>')
        && str_contains($wo, '<div class="zeitkopf"><h2>') && str_contains($wo, '</h2><span class="zeitkopf-knoepfe"><p class="zeitwahl"')
        && str_contains($wo, '<small class="knapp zt-e-dienst">') && str_contains($wo, 'nur 1 MFA'), 'Woche: Balken mit Anfangsbuchstaben, Zeit und Arbeitsplatz im Hinweis, Warnung im Tageskopf');
    check(!str_contains($m->get('/verwaltung/zeiten?zeit=woche&woche=' . \Praxisherz\Core\Zeiten::plus($t2, 14))->body, 'data-ebene="dienst"'), 'Woche ohne Dienste: kein Chip');
    file_put_contents($eo . '/kalender.json', '{"format":2}');
    check(\Praxisherz\Core\Kalenderebenen::lesen() === null, 'unbekanntes Format wird nicht gelesen');
    unlink($eo . '/kalender.json'); rmdir($eo);
    \Praxisherz\Core\Kalenderebenen::$ordner = null;
    check(str_contains($m->get('/verwaltung/zeiten?ansicht=aushang')->body, 'unter-reiter') && str_contains($m->get('/verwaltung/zeiten?ansicht=vertretung')->body, ' id="u-'), 'Aushang unter Einstellungen, Urlaubszeilen der Anfrage anspringbar');
    $wo = $m->get('/verwaltung/zeiten?ansicht=woche')->body;
    check(str_contains($wo, 'value="08:00-12:00"') && str_contains($wo, 'data-zeiten data-tag="mo" data-art="sprech"') && str_contains($wo, 'details class="zt-kopie" data-kopie="di"')
        && substr_count($wo, 'data-kopie-ziel') === 42, 'Wochenansicht mit Kopieren');
    $w2 = $m->post('/verwaltung/zeiten', ['aktion' => 'woche', 'sprech' => ['8-12, 13-16 uhr', '', '', '', '', '', ''], 'telefon' => array_fill(0, 7, '')]);
    check($w2->status === 303 && (new Zeiten($env->db))->woche()['sprech']['mo'] === '08:00-12:00, 13:00-16:00', 'freie Eingabe gespeichert');
    req_v($env);
    // Recht einzeln entziehen
    $env->users->setBasisRechte($cid, []);
    check($m->get('/verwaltung/zeiten')->status === 403, 'ohne Recht erreichbar');
    // Ohne Recht: Urlaube nur ansehen (Wunsch des Nutzers), Menüpunkt „Urlaube“ statt „Öffnungszeiten“
    $nur = $m->get('/verwaltung/zeiten?ansicht=urlaube');
    check($nur->status === 200 && str_contains($nur->body, 'Weihnachtsurlaub') && !str_contains($nur->body, '?e=') && str_contains($nur->body, 'href="/verwaltung/zeiten?ansicht=urlaube"')
        && !str_contains($nur->body, 'href="/verwaltung/zeiten"') && !str_contains($nur->body, '>Schließung</a>'), 'Urlaube ohne Recht nur lesen');
    check($m->post('/verwaltung/zeiten?ansicht=urlaube', ['aktion' => 'ereignis-loeschen', 'id' => 'x'])->status === 403, 'ohne Recht nichts ändern');
    // Admin: Matrix zeigt das Basis-Recht, Speichern übernimmt es
    [$admin] = admin_browser($env);
    $admin->web = fn() => $admin->defaultWeb(null, null, $c);
    $e = $admin->get('/verwaltung/benutzer/' . $cid)->body;
    check(str_contains($e, 'Praxisherz (Basis)') && str_contains($e, 'value="core:zeiten"'), 'Matrix ohne Basis-Recht');
    $admin->post('/verwaltung/benutzer/' . $cid, ['display' => 'Carla', 'active' => '1', 'rollen_gesendet' => '1', 'rolle' => ['MFA'], 'recht' => ['core:zeiten']]);
    check($env->users->basisRechte($cid) === ['zeiten'], 'Recht über die Matrix nicht gesetzt');
    check(str_contains($admin->get('/verwaltung/zeiten')->body, 'href="/verwaltung/benutzer"'), 'Admin: volles Menü');
    // Lehnt der Dienst das Paket ab, zeigt die Seite die Meldung statt endlos „wird verteilt …“.
    while (anfragen_v($env)) req_v($env);
    $st = json_decode((string)file_get_contents(Connections::$state . '/status.json'), true);
    file_put_contents(Connections::$state . '/status.json', json_encode(['zeiten' => ['stand' => 'alt'], 'zeiten_fehler' => ['meldung' => 'Öffnungszeiten: Aufbau <ungültig>.', 'zeit' => time()]] + $st));
    $fb = $admin->get('/verwaltung/zeiten')->body;
    check(str_contains($fb, 'nicht verteilt</span> Öffnungszeiten: Aufbau &lt;ungültig&gt;.') && !str_contains($fb, 'wird verteilt'), 'Fehler beim Verteilen nicht angezeigt');
    Zeiten::$heute = null;
}

/** Was fehlt, steht mit dem Weg dorthin da: keine Schließung, kein Bundesland, keine Vertretungspraxis, kein Versandweg. */
function test_direkte_wege(): void {
    [$env, $c] = con_env([]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $s = $b->get('/verwaltung/zeiten')->body;
    check(str_contains($s, 'href="/verwaltung/zeiten?neu=1">Schließung eintragen</a>') && str_contains($s, 'ansicht=feiertage">Bundesland für Feiertage wählen</a>') && !str_contains($s, 'Vertretungspraxis anlegen'), 'leerer Kalender');
    check(str_contains($b->get('/verwaltung/zeiten?ansicht=urlaube')->body, 'Nichts geplant. <a class="ziel" href="/verwaltung/zeiten?neu=1">'), 'leere Liste der Schließungen');
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12'], []);
    $ids = [];
    foreach ([30, 60] as $tage) {
        $mo = date('Y-m-d', strtotime('monday', strtotime(Zeiten::heute() . " +$tage days")));
        $ids[] = $z->ereignisSpeichern(['art' => 'urlaub', 'von' => $mo, 'bis' => Zeiten::plus($mo, 4)]);
    }
    check(substr_count($b->get('/verwaltung/zeiten')->body, '?ansicht=praxen">Vertretungspraxis anlegen</a>') === 1, 'ohne Vertretungspraxis: Weg nur an der ersten Karte');
    $ohne = $z->praxisSpeichern(['name' => 'Praxis Ohne']); $mail = $z->praxisSpeichern(['name' => 'Praxis Mail', 'email' => 'praxis@example.org']);
    check(!str_contains($b->get('/verwaltung/zeiten')->body, 'Vertretungspraxis anlegen'), 'mit Praxis: Vertretung anfragen');
    foreach ([$ohne => 'Bitte E-Mail-Adresse oder Faxnummer eintragen (Praxis → Öffnungszeiten → Vertretungspraxen)', $mail => 'Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail)'] as $p => $text) {
        $r = $b->post('/verwaltung/zeiten', ['aktion' => 'vertretung-senden', 'w' => [$ids[0] . '|' . $p], 'notiz' => [], 'absender' => 'Carla Muster', 'fax' => '030 1234567', 'tage' => '14']);
        check($r->status === 422 && str_contains($r->body, $text), 'kein Versandweg: ' . $r->status . ' ' . $text);
    }
    check(isset(Praxisherz\Core\Ziele::wege(true, [], [])['Praxis → Öffnungszeiten → Vertretungspraxen']), 'Weg steht in der Tabelle');
}

function test_bereitschaftsdienst(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-20';
    $z = new Zeiten($env->db);
    $a = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'telefon' => '01234 56789']);
    $c = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis am Klinikum', 'telefon' => '116117']);
    problem(fn() => $z->dienstSpeichern(['wann' => 'xx', 'von' => '13:00', 'bis' => '19:00', 'praxis' => $a]), 422, 'Wann Pflicht');
    problem(fn() => $z->dienstSpeichern(['wann' => 'datum', 'datum' => '', 'von' => '13:00', 'bis' => '19:00', 'praxis' => $a]), 422, 'Datum Pflicht');
    problem(fn() => $z->dienstSpeichern(['wann' => 'mi', 'von' => '25:00', 'bis' => '19:00', 'praxis' => $a]), 422, 'Uhrzeit');
    problem(fn() => $z->dienstSpeichern(['wann' => 'mi', 'von' => '13:00', 'bis' => '13:00', 'praxis' => $a]), 422, 'gleich');
    problem(fn() => $z->dienstSpeichern(['wann' => 'mi', 'von' => '13:00', 'bis' => '19:00', 'praxis' => 'cccccccccccccccc']), 422, 'Praxis Pflicht');
    $mi = $z->dienstSpeichern(['wann' => 'mi', 'von' => '13', 'bis' => '19.00', 'praxis' => $a]);
    $ft = $z->dienstSpeichern(['wann' => 'feiertag', 'von' => '08:00', 'bis' => '20:00', 'praxis' => $c]);
    $hl = $z->dienstSpeichern(['wann' => 'datum', 'datum' => '24.12.2026', 'von' => '18:00', 'bis' => '08:00', 'praxis' => $c]);
    $alt = $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2026-12-10', 'von' => '08:00', 'bis' => '18:00', 'praxis' => $c]);
    check($z->dienst($mi)['von'] === '13:00' && $z->dienst($mi)['bis'] === '19:00' && $z->dienst($hl)['datum'] === '2026-12-24', 'Uhrzeit und Datum vereinheitlicht');
    check(array_column($z->dienste(), 'id') === [$mi, $ft, $alt, $hl], 'Reihenfolge: Wochentage, Feiertage, Daten');
    check(Zeiten::wannText('mi') === 'jeden Mittwoch' && Zeiten::wannText('feiertag') === 'an Feiertagen' && Zeiten::wannText('datum', '2026-12-24') === 'Do, 24.12.2026', 'Texte');
    problem(fn() => $z->praxisLoeschen($a), 409, 'Praxis im Dienst gelöscht');
    $p = $z->paket();
    check(count($p['dienste']) === 3 && !isset($p['dienste'][0]['id']) && $p['dienste'][0]['praxis'] === $a && $p['notdienst'] === Zeiten::NOTDIENST, 'Paket: alte Tage weg, Kennung der Praxis');
    $z->notdienstSpeichern('  Notruf   112 ');
    check($z->notdienst() === 'Notruf 112', 'Hinweis');
    $z->notdienstSpeichern('');
    check($z->notdienst() === '' && $z->paket()['notdienst'] === '', 'leerer Hinweis bleibt leer');
    problem(fn() => $z->notdienstSpeichern(str_repeat('x', 161)), 422, 'Hinweis zu lang');
    $z->dienstLoeschen($mi);
    $z->praxisLoeschen($a);
    check($z->praxis($a) === null && count($z->dienste()) === 3, 'gelöscht');
    // Seite
    [$b] = admin_browser($env);
    $s = $b->get('/verwaltung/zeiten?ansicht=dienst')->body;
    check(str_contains($s, 'Ärztlicher Bereitschaftsdienst') && str_contains($s, 'an Feiertagen') && str_contains($s, 'Bereitschaftspraxis am Klinikum') && str_contains($s, 'aria-current="page"'), 'Reiter Bereitschaftsdienst');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'dienst', 'wann' => 'fr', 'von' => '14:00', 'bis' => '19:00', 'praxis' => $c]);
    check($r->status === 303 && in_array('fr', array_column((new Zeiten($env->db))->dienste(), 'wann'), true) && count((new Zeiten($env->db))->dienste()) === 3, 'Dienst über die Seite, alter Tag aufgeräumt');
    $f = $b->post('/verwaltung/zeiten', ['aktion' => 'dienst', 'wann' => 'fr', 'von' => '14:00', 'bis' => '14:00', 'praxis' => $c]);
    check($f->status === 422 && str_contains($f->body, 'Beginn und Ende sind gleich') && str_contains($f->body, 'value="14:00"'), 'Fehler mit Eingabe');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'notdienst', 'notdienst' => 'Bereitschaftsdienst 116 117']);
    check($r->status === 303 && (new Zeiten($env->db))->notdienst() === 'Bereitschaftsdienst 116 117', 'Hinweis über die Seite');
    Zeiten::$heute = null;
}

function test_google(): void {
    [$env, $c] = con_env(['google' => ['ort' => 'locations/222', 'titel' => 'Praxis <b>Beispiel', 'orte' => [['name' => 'locations/222', 'titel' => 'Praxis <b>Beispiel', 'adresse' => 'Musterstraße 1']],
        'regular' => true, 'special' => true, 'letzte' => ['ok' => false, 'meldung' => 'Google lehnt ab (HTTP 403).', 'zeit' => time()]]]);
    Zeiten::$heute = '2026-11-28';
    problem(fn() => $c->googleStart('x'), 422, 'Client-ID kurz');
    $c->googleStart('1234567890.apps.googleusercontent.com');
    $p = $c->googlePending();
    check(str_contains($c->googleUrl($p), 'scope=https%3A%2F%2Fwww.googleapis.com%2Fauth%2Fbusiness.manage') && str_contains($c->googleUrl($p), 'redirect_uri=http%3A%2F%2Flocalhost'), 'Anmeldeadresse');
    problem(fn() => $c->saveGoogle('geheim', 'http://localhost/?state=falsch&code=4%2Fabc'), 422, 'fremder Zustand');
    $c->saveGoogle('geheim', 'http://localhost/?state=' . $p['state'] . '&code=4%2Fabc');
    $q = req_v($env);
    check($q === ['action' => 'google', 'daten' => ['client_id' => '1234567890.apps.googleusercontent.com', 'client_secret' => 'geheim', 'code' => '4/abc']] && $c->googlePending() === null, 'Anfrage Anmeldung');
    problem(fn() => $c->googleOrt('../x', true, true), 422, 'Standort geprüft');
    $c->googleOrt('locations/222', true, false);
    check(req_v($env)['daten'] === ['ort' => 'locations/222', 'regular' => true, 'special' => false], 'Standort');
    $c->googleSync(true);
    check(req_v($env) === ['action' => 'google-sync', 'orte' => true], 'Standorte laden');
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $v = $b->get('/verwaltung/verbindungen?v=google')->body;
    check(str_contains($v, 'Google-Unternehmensprofil') && str_contains($v, 'Praxis &lt;b&gt;Beispiel') && str_contains($v, '>Fehler</span>') && str_contains($v, '<section class="card"><h2><svg class="h-ico"') && str_contains($v, 'Application for Basic API Access'), 'Abschnitt Verbindungen');
    $r = $b->post('/verwaltung/verbindungen', ['aktion' => 'google-sync']);
    check($r->status === 303 && req_v($env)['action'] === 'google-sync', 'Jetzt übertragen');
    $b->post('/verwaltung/verbindungen', ['aktion' => 'entfernen', 'was' => 'google']);
    check(req_v($env) === ['action' => 'google', 'loeschen' => true], 'Trennen');
    $z = $b->get('/verwaltung/zeiten?neu=1')->body;
    anfragen_v_leeren($env);
    check(str_contains($z, 'name="google" value="1" checked') && str_contains($z, 'Google-Unternehmensprofil: <span class="tag err">'), 'Haken Google und Stand');
    // Einmal am Tag von selbst verteilen, auch ohne Besuch der Seite (Module wie Personal brauchen die Feiertage)
    $zt = new Zeiten($env->db);
    $env->db->store('zeiten.verteilt', 'alt|2000-01-01');
    $env->db->store('zeiten.versuch', '');
    check($zt->taeglich(null, fn() => true) === false && $zt->taeglich($c, fn() => false, '', 1000000) === false && anfragen_v($env) === [], 'ohne Dienst oder ohne Modul wird nichts verteilt');
    check($zt->taeglich($c, fn() => true, 'Praxis Beispiel', 1000000) === true && ($q = req_v($env))['action'] === 'zeiten' && isset($q['daten']['feiertage']) && !$zt->ausstehend(), 'tägliches Verteilen schreibt das Paket');
    check($zt->taeglich($c, fn() => true, '', 1000001) === false && anfragen_v($env) === [], 'am selben Tag nicht noch einmal');
    $env->db->store('zeiten.ausstehend', '1');
    check($zt->taeglich($c, fn() => true, '', 1000100) === false && $zt->taeglich($c, fn() => true, '', 1000700) === true && req_v($env)['action'] === 'zeiten', 'nach einem Versuch zehn Minuten Ruhe, dann erneut');
    $id = $zt->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'google' => '1']);
    $zt->feiertageSpeichern('BW', [], [], true, true, false);
    $paket = $zt->paket();
    $e = array_values(array_filter($paket['ereignisse'], fn($x) => $x['id'] === $id))[0];
    check($e['google'] === true && $zt->feiertage()['google'] === false && array_values(array_filter($paket['ereignisse'], fn($x) => $x['art'] === 'feiertag'))[0]['google'] === false, 'Google im Paket');
    Zeiten::$heute = null;
}

function test_wir_vertreten(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-17';   // Donnerstag
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true, false);
    $a = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Max Beispiel', 'email' => 'Praxis@Example.org', 'fax' => '030 1234570']);
    $b = $z->praxisSpeichern(['name' => 'Hausarztpraxis Erika Muster', 'fax' => '+49 30 1234571']);
    $c = $z->praxisSpeichern(['name' => 'Praxis am Markt']);
    check($z->praxis($a)['email'] === 'praxis@example.org' && $z->praxis($b)['fax'] === '+49 30 1234571' && $z->praxis($c)['email'] === '', 'E-Mail und Fax der Praxis');
    problem(fn() => $z->praxisSpeichern(['name' => 'X', 'email' => 'keine-adresse']), 422, 'E-Mail ungültig');
    problem(fn() => $z->praxisSpeichern(['name' => 'X', 'fax' => 'per Fax']), 422, 'Fax ungültig');
    $h = $z->praxisSpeichern(['name' => 'Praxis Erika Freundin', 'hzv' => '1', 'stil' => 'persoenlich', 'anrede' => 'Liebe Erika']);
    check($z->praxis($h)['hzv'] === true && $z->praxis($h)['stil'] === 'persoenlich' && $z->praxis($a)['stil'] === 'kollegial' && $z->praxis($a)['hzv'] === false, 'HZV und Ton');
    problem(fn() => $z->praxisSpeichern(['name' => 'X', 'stil' => 'persoenlich']), 422, 'persönlich ohne Anrede');
    $z->praxisLoeschen($h);
    check(!isset($z->paket()['praxen'][0]['email']) && !isset($z->paket()['praxen'][0]['fax']), 'E-Mail und Fax gehen nicht an die Homepage');
    problem(fn() => $z->vertretungSpeichern(['praxis' => 'gibtsnicht', 'z_von' => ['2026-12-21']]), 422, 'unbekannte Praxis');
    problem(fn() => $z->vertretungSpeichern(['praxis' => $a]), 422, 'ohne Zeitraum');
    problem(fn() => $z->vertretungSpeichern(['praxis' => $a, 'z_von' => ['2026-12-22'], 'z_bis' => ['2026-12-21']]), 422, 'Bis vor Von');
    $v1 = $z->vertretungSpeichern(['praxis' => $a, 'z_von' => ['2026-12-17', '2027-02-01'], 'z_bis' => ['2026-12-23', '2027-02-05'], 'notiz' => 'Schlüssel liegt bereit']);
    $z->vertretungSpeichern(['praxis' => $b, 'z_von' => ['2026-12-21'], 'z_bis' => ['2026-12-30']]);
    $z->vertretungSpeichern(['praxis' => $c, 'z_von' => ['2027-03-01'], 'z_bis' => ['']]);
    check(count($z->vertretungen()) === 3 && $z->vertretung($v1)['notiz'] === 'Schlüssel liegt bereit', 'Einträge gespeichert');
    check(array_column($z->vertretenAm('2026-12-22'), 'name') === ['Praxis Dr. med. Max Beispiel', 'Hausarztpraxis Erika Muster'] && $z->vertretenAm('2026-12-31') === [], 'wen wir an einem Tag vertreten');
    $l = $z->vertretenLage();
    // Block 17.12.–30.12.: Werktage 17., 18., 21.–24., 28.–30. = 9; 25./26. Feiertag, Wochenenden zählen nicht.
    check($l['praxen'] === 3 && $l['heute'] && $l['block']['von'] === '2026-12-17' && $l['block']['bis'] === '2026-12-30' && $l['block']['tage'] === 9, 'Lage ab heute: ' . json_encode($l));
    check(count($l['block']['namen']) === 2 && $l['tage'] === 9 + 5 + 1, 'alle kommenden Werktage');
    $p = $z->paket();
    check(count($p['vertreten']) === 4 && $p['vertreten'][0] === ['von' => '2026-12-17', 'bis' => '2026-12-23', 'praxis' => 'Praxis Dr. med. Max Beispiel'], 'Paket mit „Wir vertreten“');
    problem(fn() => $z->praxisLoeschen($c), 409, 'Praxis mit kommender Vertretung nicht löschen');
    $z->vertretungLoeschen($v1);
    check(count($z->vertretungen()) === 2, 'gelöscht');
    Zeiten::$heute = null;
}

function test_vertretungsanfrage(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true, false);
    $z->wocheSpeichern(['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12'], []);
    $a = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Max Beispiel', 'email' => 'praxis@example.org']);
    $b = $z->praxisSpeichern(['name' => 'Hausarztpraxis Erika Muster', 'fax' => '030 1234571']);
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Winterurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'vnotiz' => 'Labor bitte nur Notfälle']);
    $e = $z->ereignis($id);
    // Praxistage: 23., 24., 28.–31.12. (25./26. Feiertag, 1.1. Feiertag, Wochenenden zu)
    check($z->praxistageIn($e) === ['2026-12-23', '2026-12-24', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'] && $e['vnotiz'] === 'Labor bitte nur Notfälle', 'Praxistage des Urlaubs');
    $z->anfrageMerken($id, $a, 'mail');
    $z->anfrageMerken($id, $b, 'fax');
    check(array_column(Zeiten::anfragen($z->ereignis($id)), 'stand') === ['offen', 'offen'], 'Anfragen vermerkt');
    // Speichern des Formulars behält Anfragen und Notiz
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'titel' => 'Winterurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03']);
    check(count(Zeiten::anfragen($z->ereignis($id))) === 2 && $z->ereignis($id)['vnotiz'] === 'Labor bitte nur Notfälle', 'Formular behält Anfragen');
    problem(fn() => $z->antwortEintragen($id, $a, 'teil', ['2026-12-25'], '', 'mail'), 422, 'Feiertag gehört nicht dazu');
    problem(fn() => $z->antwortEintragen($id, $a, 'teil', [], '', 'mail'), 422, 'teilweise ohne Tage');
    $e = $z->antwortEintragen($id, $a, 'teil', ['2026-12-23', '2026-12-24', '2026-12-28', '2026-12-30'], 'Sprechstunde nur vormittags', 'mail');
    // 23./24./28. hängen über Feiertage und Wochenende zusammen, 30. allein (29. fehlt)
    check($e['vertretung'] === [['von' => '2026-12-23', 'bis' => '2026-12-28', 'praxen' => [$a]], ['von' => '2026-12-30', 'bis' => '2026-12-30', 'praxen' => [$a]]], 'Teilweise als Zeiträume: ' . json_encode($e['vertretung']));
    check($z->abgedeckt($e) === ['tage' => 4, 'von' => 6], 'abgedeckt 4 von 6');
    $e = $z->antwortEintragen($id, $b, 'ganz', [], '', 'fax');
    check($z->abgedeckt($e) === ['tage' => 6, 'von' => 6] && count($e['vertretung']) === 3, 'ganz dazu');
    $e = $z->antwortEintragen($id, $a, 'nein', [], '', 'mail');
    check($e['vertretung'] === [['von' => '2026-12-23', 'bis' => '2027-01-03', 'praxen' => [$b]]], 'Absage entfernt nur diese Praxis');
    $st = array_column(Zeiten::anfragen($e), 'stand', 'praxis');
    check($st[$a] === 'nein' && $st[$b] === 'ganz', 'Stand je Praxis');
    $e = $z->antwortEintragen($id, $a, 'teil', $z->praxistageIn($e), '', 'hand');
    check(array_column(Zeiten::anfragen($e), 'stand', 'praxis')[$a] === 'ganz', 'alle Tage = ganz');
    $sonder = $z->ereignisSpeichern(['art' => 'sonder', 'von' => '2026-12-12', 'zeiten' => '9-12']);
    problem(fn() => $z->anfrageMerken($sonder, $a, 'mail'), 422, 'keine Anfrage bei Sonderöffnung');
    Zeiten::$heute = null;
}

function test_vertretung_ueber_fragebogen(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true, false);
    $z->wocheSpeichern(['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12'], []);
    $p = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Max Beispiel', 'email' => 'praxis@example.org', 'stil' => 'foermlich']);
    $eid = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Winterurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'vnotiz' => 'Labor bitte nur Notfälle']);
    $va = new Praxisherz\Core\Vertretungsanfrage($z, $env->db);
    Praxisherz\Core\Vertretungsanfrage::$ordner = $env->dir . '/fb';
    mkdir($env->dir . '/fb');
    $mods = [];
    foreach ($env->modules->all() as $id => $m) $mods[] = $m;
    $mods[] = ['module' => ['id' => 'fragebogen', 'name' => 'Fragebogen'], 'connections' => [['id' => 'zeiten'], ['id' => 'arbeitsplatz']]];
    check(Praxisherz\Core\Vertretungsanfrage::fragebogenDa(Praxisherz\Core\Modules::fromArray($mods)) && !Praxisherz\Core\Vertretungsanfrage::fragebogenDa($env->modules), 'Fragebogen erkannt');
    $z->anfrageMerken($eid, $p, 'mail');
    $k = $va->auftrag($z->praxis($p), $va->offeneFuer($p), 'Carla Muster', '2026-12-15', 'Praxis Beispiel', '030 1234567');
    $z->anfrageMerken($eid, $p, 'mail', $k);
    $pk = $z->paket('Praxis Beispiel')['anfragen'];
    check(count($pk) === 1 && $pk[0]['kennung'] === $k && $pk[0]['email'] === 'praxis@example.org' && str_contains($pk[0]['text_online'], '{{link}}') && str_contains($pk[0]['text_online'], 'Sehr geehrte Damen und Herren')
        && !str_contains($pk[0]['text'], '{{link}}') && $pk[0]['urlaube'][0]['tage'] === ['2026-12-23', '2026-12-24', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'] && $pk[0]['urlaube'][0]['notiz'] === 'Labor bitte nur Notfälle'
        && !isset($pk[0]['seit']), 'Auftrag im Paket: ' . json_encode($pk, JSON_UNESCAPED_UNICODE));
    check(!$va->einsammeln(), 'nichts einzusammeln');
    file_put_contents($env->dir . "/fb/vertretung-$k.stand.json", json_encode(['format' => 1, 'kennung' => $k, 'ok' => true, 'online' => true]));
    file_put_contents($env->dir . '/fb/vertretung-ffffffffffffffff.json', json_encode(['format' => 1, 'kennung' => 'ffffffffffffffff', 'antworten' => []]));
    check($va->einsammeln() && $va->auftraege()[$k]['stand'] === 'verschickt' && $va->auftraege()[$k]['online'] && $z->paket()['anfragen'] === [] && glob($env->dir . '/fb/*') === [], 'Stand übernommen, Fremdes gelöscht');
    file_put_contents($env->dir . "/fb/vertretung-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'antworten' => [['urlaub' => $eid, 'stand' => 'teil', 'tage' => ['2026-12-23', '2026-12-24', '2026-12-25']],
        ['urlaub' => 'gibtsnicht', 'stand' => 'ganz']], 'notiz' => 'nur vormittags', 'name' => 'Max Muster']));
    check($va->einsammeln(), 'Antwort eingesammelt');
    $e = $z->ereignis($eid);
    $a = Zeiten::anfragen($e)[0];
    check($a['stand'] === 'teil' && $a['weg'] === 'mail' && ($a['neu'] ?? false) && $a['notiz'] === 'nur vormittags (Max Muster)' && $e['vertretung'] === [['von' => '2026-12-23', 'bis' => '2026-12-24', 'praxen' => [$p]]],
        'Antwort im Urlaub (Feiertag 25.12. fällt weg): ' . json_encode($a, JSON_UNESCAPED_UNICODE) . json_encode($e['vertretung']));
    check($va->neueAntworten() === 1 && $va->auftraege()[$k]['stand'] === 'beantwortet', 'neue Antwort gezählt');
    $z->antwortenGesehen();
    check($va->neueAntworten() === 0, 'gesehen');
    Praxisherz\Core\Vertretungsanfrage::$ordner = null;
    Zeiten::$heute = null;
}

/** Bereitschaftsdienst an Wochenenden und Feiertagen einer Schließung: eine Rechnung in der Basis, eigenes Feld im Paket, Ansage, Seiten. */
function test_bereitschaft_bei_schliessung(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt', 'strasse' => 'Klinikweg 1,', 'ort' => ', 12345 Musterstadt', 'telefon' => '01234 11611']);
    $v = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Beispielstr. 1, , Hinterhaus ,']);
    check($z->praxis($k)['strasse'] === 'Klinikweg 1' && $z->praxis($k)['ort'] === '12345 Musterstadt' && $z->praxis($v)['strasse'] === 'Beispielstr. 1, Hinterhaus', 'Kommas der Anschrift bereinigt');
    // Früher gespeicherte Anschriften werden beim Lesen bereinigt
    $roh = json_decode((string)$env->db->setting('zeiten.praxen'), true);
    foreach ($roh as &$p) if ($p['id'] === $k) $p['strasse'] = 'Klinikweg 1,';
    unset($p);
    $env->db->store('zeiten.praxen', json_encode($roh));
    check($z->praxis($k)['strasse'] === 'Klinikweg 1', 'alter Bestand bereinigt');
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => '1', 'telefon' => '1',
        'v_praxis' => [$v], 'v_von' => [''], 'v_bis' => ['']]);
    $kurz = fn(?array $e = null): array => array_map(fn($b) => Zeiten::dienstZeile($b, false), $z->bereitschaft($e ?? $z->ereignis($id)));
    $feld = fn(): array => array_column($z->paket()['ereignisse'], 'bereitschaft', 'id')[$id];
    check($kurz() === [] && $feld() === [] && !str_contains($z->ansage($z->ereignis($id), []), 'übernimmt'), 'ohne eingetragenen Dienst keine Vermutung');
    $dienst = fn(string $wann, string $von, string $bis, string $p, string $datum = ''): string => $z->dienstSpeichern(['wann' => $wann, 'datum' => $datum, 'von' => $von, 'bis' => $bis, 'praxis' => $p]);
    $dienst('mi', '14:00', '21:00', $k);
    check($kurz() === [], 'Dienst nur an einem Werktag: nichts');
    $sa = $dienst('sa', '9:00', '21:00', $k); $so = $dienst('so', '9:00', '21:00', $k);
    // Ohne Eintrag „an Feiertagen“ gilt der Wochentag: 26.12. (Sa) ist mit dabei, 25.12. und 01.01. (Freitag) haben keinen Dienst
    check($kurz() === ['Am Wochenende und am 26.12.: Bereitschaftspraxis Musterstadt, 9–21 Uhr'], 'ohne Feiertagsregel: ' . implode(' | ', $kurz()));
    $ft = $dienst('feiertag', '9:00', '21:00', $k);
    $e = $z->ereignis($id);
    $b = $z->bereitschaft($e);
    check(count($b) === 1 && Zeiten::dienstZeile($b[0]) === 'Am Wochenende und an Feiertagen: Bereitschaftspraxis Musterstadt, Klinikweg 1, 12345 Musterstadt, 9–21 Uhr', 'eine Zeile: ' . json_encode($b, JSON_UNESCAPED_UNICODE));
    $pk = array_column($z->paket()['ereignisse'], null, 'id')[$id];
    check($pk['bereitschaft'] === [['wann' => 'Am Wochenende und an Feiertagen', 'zeit' => '9–21 Uhr', 'praxis' => $k]] && count($pk['vertretung']) === 1 && $pk['vertretung'][0]['praxen'][0]['name'] === 'Praxis Dr. med. Erika Beispiel',
        'eigenes Feld im Paket, Vertretung bleibt');
    $a = $pk['ansage'];
    check(str_contains($a, 'vertritt uns Praxis Dr. med. Erika Beispiel') && str_contains($a, ' Am Wochenende und an Feiertagen übernimmt den ärztlichen Bereitschaftsdienst von 9 Uhr bis 21 Uhr: '
        . 'Bereitschaftspraxis Musterstadt, Klinikweg 1, 1 2 3 4 5 Musterstadt, Telefon 0 1 2 3 4, 1 1 6 1 1. In dringenden Fällen') && substr_count($a, 'Bereitschaftspraxis') === 1, 'Ansage: ' . $a);
    // Nur Wochenende, nur Feiertage, ein Tag, Werktage, stundenweise, Sonderöffnung
    $probe = fn(string $von, string $bis, array $mehr = []): array => $kurz($mehr + ['art' => 'geschlossen', 'von' => $von, 'bis' => $bis, 'stunden' => '']);
    check($probe('2027-01-11', '2027-01-24')[0] === 'Am Wochenende: Bereitschaftspraxis Musterstadt, 9–21 Uhr', 'nur Wochenende');
    check($probe('2026-12-24', '2026-12-26')[0] === 'An Feiertagen: Bereitschaftspraxis Musterstadt, 9–21 Uhr', 'nur Feiertage');
    check($probe('2026-12-25', '2026-12-25', ['art' => 'feiertag'])[0] === 'Am 25.12.: Bereitschaftspraxis Musterstadt, 9–21 Uhr', 'ein Feiertag');
    check($probe('2027-01-11', '2027-01-15') === [] && $probe('2026-12-25', '2026-12-26', ['stunden' => '08:00-12:00']) === [] && $probe('2026-12-26', '2026-12-26', ['art' => 'sonder']) === [], 'Werktage, stundenweise, Sonderöffnung: nichts');
    $fp = array_column($z->paket()['ereignisse'], null, 'id')['f-drei-koenige-2027'] ?? null;
    check($fp !== null && $fp['bereitschaft'][0]['wann'] === 'Am 06.01.', 'einzelner Feiertag im Paket');
    // Andere Zeiten am Sonntag, zwei Zeiten am Samstag, Datum geht vor, über Nacht
    $z->dienstSpeichern(['id' => $so, 'wann' => 'so', 'von' => '10:30', 'bis' => '18:00', 'praxis' => $k]);
    $sa2 = $dienst('sa', '22:00', '8:00', $k);
    check($probe('2027-01-11', '2027-01-24') === ['Samstags: Bereitschaftspraxis Musterstadt, 9–21 und 22–8 Uhr', 'Sonntags: Bereitschaftspraxis Musterstadt, 10:30–18 Uhr'], 'Samstag und Sonntag verschieden: ' . implode(' | ', $probe('2027-01-11', '2027-01-24')));
    check($probe('2027-01-15', '2027-01-18') === ['Am 16.01.: Bereitschaftspraxis Musterstadt, 9–21 und 22–8 Uhr', 'Am 17.01.: Bereitschaftspraxis Musterstadt, 10:30–18 Uhr'], 'ein Wochenende mit Datum');
    $z->dienstLoeschen($sa2);
    $z->dienstSpeichern(['id' => $so, 'wann' => 'so', 'von' => '9:00', 'bis' => '21:00', 'praxis' => $k]);
    $dt = $dienst('datum', '8:00', '20:00', $v, '2026-12-25');
    check($kurz() === ['Am 25.12.: Praxis Dr. med. Erika Beispiel, 8–20 Uhr', 'Am Wochenende, am 26.12. und 01.01.: Bereitschaftspraxis Musterstadt, 9–21 Uhr']
        || $kurz() === ['Am 25.12.: Praxis Dr. med. Erika Beispiel, 8–20 Uhr', 'Am Wochenende und am 26.12. und 01.01.: Bereitschaftspraxis Musterstadt, 9–21 Uhr'], 'Datum geht vor, chronologisch: ' . implode(' | ', $kurz()));
    $z->dienstLoeschen($dt);
    // Bis Mitternacht: „8–24 Uhr“, nicht „8–0 Uhr“
    $z->dienstSpeichern(['id' => $sa, 'wann' => 'sa', 'von' => '8', 'bis' => '0', 'praxis' => $k]);
    $b = $z->bereitschaft(['art' => 'geschlossen', 'von' => '2027-01-16', 'bis' => '2027-01-16']);
    check($b[0]['zeit'] === '8–24 Uhr' && str_ends_with($b[0]['ansage'], 'von 8 Uhr bis 24 Uhr'), 'bis Mitternacht: ' . json_encode($b, JSON_UNESCAPED_UNICODE));
    $z->dienstSpeichern(['id' => $sa, 'wann' => 'sa', 'von' => '9', 'bis' => '21', 'praxis' => $k]);
    // Lange Ansage: die Notrufnummern am Ende bleiben immer
    for ($i = 1; $i <= 20; $i++) $dienst('datum', '9:00', '21:00', $i % 2 ? $k : $v, Zeiten::plus('2027-02-06', 7 * $i));
    $lang = $z->ansage(['art' => 'geschlossen', 'titel' => '', 'von' => '2027-02-01', 'bis' => '2027-05-30', 'hinweis' => str_repeat('Hinweis ', 25), 'vertretung' => []], []);
    check(mb_strlen($lang) <= 2000 && str_ends_with($lang, 'wählen Sie 1 1 2.'), 'Ansage höchstens 2000 Zeichen: ' . mb_strlen($lang));
    Zeiten::$heute = null;
}

/** Viele Dienste: Die Ansage nennt Anschrift und Telefon je Praxis einmal, wird sonst kürzer, lässt den Dienst aber nie ganz weg. */
function test_bereitschaft_lange_ansage(): void {
    $env = new Env();
    Zeiten::$heute = '2027-08-01';
    $z = new Zeiten($env->db);
    $ps = [];
    foreach (range(1, 6) as $i) $ps[] = $z->praxisSpeichern(['name' => 'Hausarztpraxis Dr. med. Muster ' . $i, 'strasse' => 'Klinikweg 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 11611']);
    $e = ['art' => 'urlaub', 'titel' => '', 'von' => '2027-08-07', 'bis' => '2027-08-22', 'hinweis' => '', 'vertretung' => []];
    $ansage = fn(array $e): string => $z->ansage($e, array_column($z->praxen(), null, 'id'));
    $tag = 0;
    $dienst = function (string $d, string $von, string $bis) use ($z, $ps, &$tag): void { $z->dienstSpeichern(['wann' => 'datum', 'datum' => $d, 'von' => $von, 'bis' => $bis, 'praxis' => $ps[$tag++ % 6]]); };
    foreach (['2027-08-07', '2027-08-08', '2027-08-14'] as $d) $dienst($d, '9', '21');
    $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2027-08-15', 'von' => '10', 'bis' => '12', 'praxis' => $ps[0]]);
    $a = $ansage($e);
    check(substr_count($a, 'Muster 1') === 2 && substr_count($a, 'Klinikweg 1') === 3 && substr_count($a, 'Telefon') === 3, 'Anschrift und Telefon je Praxis einmal: ' . $a);
    $a = $ansage(['vertretung' => [['von' => $e['von'], 'bis' => $e['bis'], 'praxen' => [$ps[1]]]]] + $e);
    check(substr_count($a, 'Muster 2') === 2 && substr_count($a, 'Telefon') === 3, 'in der Vertretung genannte Praxis nur noch mit Namen: ' . $a);
    foreach (['2027-08-07', '2027-08-08', '2027-08-14', '2027-08-15', '2027-08-21', '2027-08-22'] as $d) foreach ([['8', '9'], ['22', '23']] as [$von, $bis]) $dienst($d, $von, $bis);
    $a = $ansage(['hinweis' => str_repeat('Hinweis ', 25)] + $e);
    check(mb_strlen($a) <= 2000 && str_contains($a, 'Muster 6') && !str_contains($a, 'Klinikweg'), 'zu lang: nur die Namen: ' . $a);
    for ($i = 1; $i <= 10; $i++) foreach ([0, 1] as $t) $dienst(Zeiten::plus('2027-08-21', 7 * $i + $t), 8 + $i . ':15', '21');
    $a = $ansage(['bis' => '2027-10-31'] + $e);
    check(mb_strlen($a) <= 2000 && str_contains($a, 'Den ärztlichen Bereitschaftsdienst übernehmen im Wechsel in dieser Zeit: Hausarztpraxis Dr. med. Muster ') && str_contains($a, 'Muster 6') && str_ends_with($a, 'wählen Sie 1 1 2.'), 'sehr lang: ein Satz: ' . $a);
    Zeiten::$heute = null;
}

/** „Jedes Jahr wiederholen“: Tag und Monat in jedem Jahr, genaues Datum geht vor, fällt nie weg, im Paket fertig mit Datum. */
function test_dienst_jedes_jahr(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('NW', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt']);
    $v = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel']);
    $dienst = fn(string $wann, string $von, string $datum = '', array $mehr = []): string => $z->dienstSpeichern($mehr + ['wann' => $wann, 'datum' => $datum, 'von' => $von, 'bis' => '21', 'praxis' => $k]);
    $am = fn(string $d): array => array_column($z->diensteAm($d), 'von');
    $paket = fn(string $mt): array => array_column(array_filter($z->paket()['dienste'], fn($x) => str_ends_with($x['datum'], $mt)), 'von', 'datum');
    $kurz = fn(string $von, string $bis): array => array_map(fn($b) => Zeiten::dienstZeile($b, false), $z->bereitschaft(['art' => 'urlaub', 'von' => $von, 'bis' => $bis]));
    foreach (['sa' => '9', 'so' => '9', 'feiertag' => '9', 'do' => '18', 'fr' => '16'] as $w => $von) $dienst($w, $von, '', ['jaehrlich' => '1']);
    check(!array_filter(array_column($z->dienste(), 'jaehrlich')), 'Haken gilt nur bei „an einem Datum“');
    $id = $dienst('datum', '10', '2020-12-24', ['jaehrlich' => '1']);
    check($z->dienst($id)['jaehrlich'] === true && Zeiten::wannText('datum', '2020-12-24', true) === 'jedes Jahr am 24.12.' && Zeiten::wannText('datum', '2026-12-24') === 'Do, 24.12.2026', 'Text der Liste');
    check($am('2026-12-24') === ['10:00'] && $am('2027-12-24') === ['10:00'] && $am('2026-12-31') === ['18:00'], 'jedes Jahr, auch vor und nach dem eingetragenen Jahr');
    check($paket('-12-24') === ['2026-12-24' => '10:00', '2027-12-24' => '10:00', '2028-12-24' => '10:00'] && $paket('-12-31') === [], 'im Paket fertig mit Datum');
    foreach ($z->paket()['dienste'] as $x) check(array_keys($x) === ['wann', 'datum', 'von', 'bis', 'praxis'], 'Aufbau im Paket unverändert');
    // Ersetzt auch einen Feiertag; ein genaues Datum geht vor
    $dienst('datum', '11', '2026-12-25', ['jaehrlich' => '1']);
    check($am('2026-12-25') === ['11:00'] && $am('2026-12-26') === ['09:00'], 'ersetzt den Feiertag');
    $genau = $dienst('datum', '12', '2027-12-24', ['praxis' => $v]);
    check($am('2027-12-24') === ['12:00'] && $am('2026-12-24') === ['10:00'] && $paket('-12-24') == ['2026-12-24' => '10:00', '2027-12-24' => '12:00', '2028-12-24' => '10:00'], 'genaues Datum geht vor: ' . json_encode($paket('-12-24')));
    $z->dienstLoeschen($genau);
    check($kurz('2026-12-23', '2026-12-27') === ['Am 24.12.: Bereitschaftspraxis Musterstadt, 10–21 Uhr', 'Am 25.12.: Bereitschaftspraxis Musterstadt, 11–21 Uhr', 'Am Wochenende und am 26.12.: Bereitschaftspraxis Musterstadt, 9–21 Uhr'], 'Schließung: ' . implode(' | ', $kurz('2026-12-23', '2026-12-27')));
    // Fällt nach dem Datum nicht weg, einmalige schon
    $alt = $dienst('datum', '9', '2026-12-05');
    $schalt = $dienst('datum', '13', '2024-02-29', ['jaehrlich' => '1']);
    Zeiten::$heute = '2027-06-01';
    $dienst('mi', '14');
    check($z->dienst($id) !== null && $z->dienst($schalt) !== null && $z->dienst($alt) === null, 'Wiederholtes bleibt, Vergangenes fällt weg');
    check($paket('-12-24') === ['2027-12-24' => '10:00', '2028-12-24' => '10:00', '2029-12-24' => '10:00'], 'im nächsten Jahr weiter: ' . json_encode($paket('-12-24')));
    // 29.02. nur in Schaltjahren
    check($paket('-02-29') === ['2028-02-29' => '13:00'] && $am('2028-02-29') === ['13:00'] && $am('2027-02-28') === ['09:00'] && $am('2027-03-01') === [], '29.02. nur im Schaltjahr: ' . json_encode($paket('-02-29')));
    // Haken wieder entfernt
    $z->dienstSpeichern(['id' => $id, 'wann' => 'datum', 'datum' => '2027-12-24', 'von' => '10', 'bis' => '21', 'praxis' => $k]);
    check($z->dienst($id)['jaehrlich'] === false && $paket('-12-24') === ['2027-12-24' => '10:00'], 'ohne Haken nur einmal');
    Zeiten::$heute = null;
}

/** 24.12. und 31.12.: in Bayern Feiertag auch für den Dienst, wenn die Praxis sie gewählt hat; in anderen Ländern der Wochentag. */
function test_dienst_heiligabend_bayern(): void {
    foreach (['BY' => true, 'NW' => false] as $land => $feiertag) {
        $env = new Env();
        Zeiten::$heute = '2026-12-01';
        $z = new Zeiten($env->db);
        $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt']);
        foreach (['mi' => '16', 'fr' => '16', 'sa' => '9', 'so' => '9', 'feiertag' => '9'] as $w => $von) $z->dienstSpeichern(['wann' => $w, 'von' => $von, 'bis' => '21', 'praxis' => $k]);
        $z->feiertageSpeichern($land, [], [], true, true);
        $am = fn(string $d): array => array_column($z->diensteAm($d), 'von');
        $tage = fn(): array => array_values(array_filter(array_column($z->paket()['dienste'], 'datum')));
        $kurz = fn(): string => implode(' | ', array_map(fn($b) => $b['wann'], $z->bereitschaft(['art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03'])));
        check($am('2026-12-24') === [] && $tage() === [] && $am('2026-12-25') === ['09:00'] && $kurz() === 'Am Wochenende und an Feiertagen', "$land: nicht gewählt: " . $kurz());
        $z->feiertageSpeichern($land, ['heiligabend', 'silvester'], ['heiligabend', 'silvester'], true, true);
        check($am('2026-12-24') === ($feiertag ? ['09:00'] : []) && $am('2027-12-31') === ($feiertag ? ['09:00'] : ['16:00']), "$land: gewählt");
        check($tage() === ($feiertag ? ['2026-12-24', '2026-12-31', '2027-12-24', '2027-12-31', '2028-12-24', '2028-12-31'] : []), "$land: im Paket " . json_encode($tage()));
        check($kurz() === ($feiertag ? 'Am Wochenende, an Feiertagen und am 24.12. und 31.12.' : 'Am Wochenende und am 25.12., 26.12. und 01.01.'), "$land: Schließung: " . $kurz());
        // Rosenmontag gewählt: Praxis zu, der Bereitschaftsdienst läuft wie an jedem Montag
        $z->dienstSpeichern(['wann' => 'mo', 'von' => '18', 'bis' => '21', 'praxis' => $k]);
        $z->feiertageSpeichern($land, ['rosenmontag'], ['rosenmontag', 'heiligabend', 'silvester'], true, true);
        $rm = array_column($z->paket()['feiertage']['tage'], null, 'datum');
        check($am('2027-02-08') === ['18:00'] && $rm['2027-02-08']['dienst'] === false && !isset($rm['2026-12-25']['dienst']), "$land: Rosenmontag");
        $z->feiertageSpeichern($land, ['heiligabend', 'silvester'], ['rosenmontag', 'heiligabend', 'silvester'], true, true);
        // Eintrag mit Datum bzw. „jedes Jahr“ geht vor
        $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2026-12-24', 'jaehrlich' => '1', 'von' => '14', 'bis' => '20', 'praxis' => $k]);
        $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2027-12-24', 'von' => '15', 'bis' => '20', 'praxis' => $k]);
        check($am('2026-12-24') === ['14:00'] && $am('2027-12-24') === ['15:00'], "$land: Datum geht vor");
        $n = array_count_values($tage());
        check($n['2026-12-24'] === 1 && $n['2027-12-24'] === 1 && $n['2028-12-24'] === 1, "$land: je Tag einmal");
    }
    Zeiten::$heute = null;
}

/** Bereitschaftspraxis steht noch von Hand als Vertretung da: am selben Tag nur einmal genannt, Hinweis auf der Seite. */
function test_bereitschaft_schon_als_vertretung(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt', 'telefon' => '01234 11611']);
    $v = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel']);
    foreach (['sa', 'so', 'feiertag'] as $w) $z->dienstSpeichern(['wann' => $w, 'von' => '9', 'bis' => '21', 'praxis' => $k]);
    $e = fn(array $zeilen): array => $z->ereignis($z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'v_praxis' => array_column($zeilen, 0), 'v_von' => array_column($zeilen, 1), 'v_bis' => array_column($zeilen, 2)]));
    $praxen = array_column($z->praxen(), null, 'id');
    $a = $e([[$k, '2026-12-24', '2026-12-27'], [$k, '2026-12-31', '2027-01-03']]);
    check($z->bereitschaft($a) === [] && $z->dienstDoppelt($a) === [] && substr_count($z->ansage($a, $praxen), 'Bereitschaftspraxis') === 2, 'je Tag einmal; kein Hinweis, weil der 24.12. und der 31.12. sonst unvertreten wären');
    $b = $e([[$k, '2026-12-25', '2026-12-27'], [$v, '2026-12-28', '2026-12-30']]);
    check(array_column($z->bereitschaft($b), 'wann') === ['Am 01.01., 02.01. und 03.01.'] && $z->dienstDoppelt($b) === ['Bereitschaftspraxis Musterstadt'], 'nur die übrigen Tage: ' . json_encode($z->bereitschaft($b), JSON_UNESCAPED_UNICODE));
    // Eine Vertretung, die nur an einem Tag auch Dienst hat, bleibt mit ihrem Dienst genannt
    $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2026-12-25', 'von' => '8', 'bis' => '20', 'praxis' => $v]);
    $c = $e([[$v, '', '']]);
    check($z->dienstDoppelt($c) === [] && $z->bereitschaft($c)[0]['wann'] === 'Am 25.12.' && count($z->bereitschaft($c)) === 2, 'beides genannt');
    foreach ($z->ereignisse() as $x) if ($x['id'] !== $b['id']) $z->ereignisLoeschen($x['id']);
    foreach ($z->dienste() as $x) if ($x['wann'] === 'datum') $z->dienstLoeschen($x['id']);
    [$br] = admin_browser($env);
    check(str_contains($br->get('/verwaltung/zeiten')->body, 'Ihr Eintrag bei der Vertretung kann entfallen: Bereitschaftspraxis Musterstadt'), 'Hinweis auf der Seite');
    Zeiten::$heute = null;
}

/** Das Paket bleibt auch mit vielen Schließungen und Feiertagen unter der Grenze des root-Dienstes (ZEITEN_MAX in verbindungen.py). */
function test_bereitschaft_paketgroesse(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Ärztliche Bereitschaftspraxis am Klinikum Musterstadt', 'strasse' => 'Lange Klinikstraße 123', 'ort' => '12345 Musterstadt am See', 'telefon' => '01234 567890']);
    foreach (['sa', 'so', 'feiertag'] as $w) $z->dienstSpeichern(['wann' => $w, 'von' => '9:00', 'bis' => '21:00', 'praxis' => $k]);
    $v = $z->praxisSpeichern(['name' => 'Gemeinschaftspraxis Dres. Muster und Beispiel', 'strasse' => 'Lange Musterstraße 123', 'ort' => '12345 Musterstadt am See', 'telefon' => '01234 567891']);
    for ($i = 1; $i <= 90; $i++) $z->dienstSpeichern(['wann' => 'datum', 'datum' => Zeiten::plus('2027-03-01', $i), 'jaehrlich' => '1', 'von' => '9', 'bis' => '21', 'praxis' => $k]);
    for ($i = 0; $i < Zeiten::MAX_EREIGNISSE; $i++) $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Urlaub ' . $i, 'von' => Zeiten::plus('2027-01-11', 14 * $i), 'bis' => Zeiten::plus('2027-01-24', 14 * $i), 'homepage' => '1', 'telefon' => '1',
        'v_praxis' => [$v], 'v_von' => [''], 'v_bis' => ['']]);
    $n = mb_strlen((string)json_encode($z->paket('Praxis Beispiel'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    check(preg_match('/^ZEITEN_MAX = ([\d_]+)/m', (string)file_get_contents(dirname(__DIR__, 2) . '/core/lib/praxisherz/verbindungen.py'), $m) === 1 && $n > 60000 && $n < (int)str_replace('_', '', $m[1]), 'Paketgröße: ' . $n);
    Zeiten::$heute = null;
}

/** Nach einem Update mit neuem Aufbau verteilt der erste Seitenaufruf neu, nicht erst der nächste Tag. */
function test_neue_fassung_wird_verteilt(): void {
    [$env, $c] = con_env([]);
    $z = new Zeiten($env->db);
    $env->db->store('zeiten.verteilt', 'alt|' . Zeiten::heute());   // heute schon verteilt, aber von der Fassung vor dem Update
    check($z->ausstehend() && $z->taeglich($c, fn() => true) && req_v($env)['action'] === 'zeiten', 'nach dem Update neu verteilt');
    check(!$z->ausstehend() && !$z->taeglich($c, fn() => true, '', time() + 3600), 'danach Ruhe');
}

/** Seiten: „Jedes Jahr wiederholen“ auf „Bereitschaftsdienst“, Karten im Kalender, Auswahl, Reiter „Vertretung“ und Liste. */
function test_bereitschaft_seiten(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'), []);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt', 'fax' => '030 1234571']);
    foreach (['sa', 'so', 'feiertag'] as $w) $z->dienstSpeichern(['wann' => $w, 'von' => '9:00', 'bis' => '21:00', 'praxis' => $k]);
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03']);
    [$b] = admin_browser($env);
    $s = $b->get('/verwaltung/zeiten?ansicht=dienst')->body;
    check(str_contains($s, 'name="jaehrlich" value="1"> Jedes Jahr wiederholen') && str_contains($s, '<div class="zt-nur-datum">') && str_contains($s, 'In Bayern haben die Bereitschaftspraxen am 24.12. und 31.12. meist Feiertagszeiten (116117.de)')
        && !str_contains($s, 'wie ein Feiertag'), 'Haken „Jedes Jahr wiederholen“, Vorgabe aus');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'dienst', 'wann' => 'datum', 'datum' => '2026-12-24', 'jaehrlich' => '1', 'von' => '09:00', 'bis' => '21:00', 'praxis' => $k]);
    $d = array_values(array_filter($z->dienste(), fn($x) => $x['jaehrlich']))[0]['id'];
    check($r->status === 303 && str_contains($b->follow()->body, '<td>jedes Jahr am 24.12.</td>') && str_contains($b->get('/verwaltung/zeiten?ansicht=dienst&d=' . $d)->body, 'name="jaehrlich" value="1" checked'), 'gespeichert, in der Liste und im Formular');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'dienst', 'wann' => 'datum', 'datum' => '', 'jaehrlich' => '1', 'von' => '09:00', 'bis' => '21:00', 'praxis' => $k]);
    check($r->status === 422 && str_contains($r->body, 'name="jaehrlich" value="1" checked'), 'Haken bleibt nach einem Fehler');
    $z->dienstLoeschen($d);
    $zeile = '<strong>Bereitschaftsdienst</strong><ul><li>Am Wochenende und an Feiertagen: Bereitschaftspraxis Musterstadt, 9–21 Uhr</li>';
    $s = $b->get('/verwaltung/zeiten')->body;
    check(str_contains($s, $zeile) && str_contains($s, '0 von 6 Praxistagen vertreten'), 'Karte: Dienst gezeigt, Praxistage zählen wie bisher');
    foreach (['?ansicht=vertretung', '?ansicht=urlaube'] as $q) check(str_contains($b->get('/verwaltung/zeiten' . $q)->body, $zeile), 'Dienst auf ' . $q);
    $s = $b->get('/verwaltung/zeiten?von=2027-01-15&bis=2027-01-18')->body;
    check(str_contains($s, '<strong>Bereitschaftsdienst</strong><ul><li>Am Wochenende: Bereitschaftspraxis Musterstadt, 9–21 Uhr</li>'), 'Auswahl im Jahreskalender');
    Zeiten::$heute = null;
}

/** Paketfeld `zu`: Tage ohne Sprechzeit für Aufgaben (keine Aufgaben, wenn die Praxis zu ist). */
function test_tage_ohne_sprechzeit(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    check(array_key_exists('zu', $z->paket()) && $z->paket()['zu'] === null, 'ohne Sprechzeiten: unbekannt, nicht „immer zu“');
    $z->wocheSpeichern(array_fill_keys(['mo', 'di', 'do', 'fr'], '8-12'), []);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2026-12-28', 'bis' => '2026-12-30']);
    $z->ereignisSpeichern(['art' => 'fortbildung', 'titel' => 'Fortbildung', 'von' => '2026-12-10', 'bis' => '2026-12-10', 'stunden' => '10-12']);
    $z->ereignisSpeichern(['art' => 'sonder', 'titel' => 'Impfsamstag', 'von' => '2026-12-12', 'bis' => '2026-12-12', 'zeiten' => '9-12']);
    $z->ereignisSpeichern(['art' => 'sonder', 'titel' => 'Dreikönig offen', 'von' => '2027-01-06', 'bis' => '2027-01-06', 'zeiten' => '9-12']);
    $t = microtime(true);
    $zu = $z->paket()['zu'];
    $ms = (microtime(true) - $t) * 1000;
    $tage = array_flip($zu['tage']);
    check($zu['von'] === '2025-11-26' && $zu['bis'] === '2028-01-05', 'Zeitraum: ' . $zu['von'] . ' bis ' . $zu['bis']);
    check(isset($tage['2026-12-02'], $tage['2026-12-05'], $tage['2026-12-06']), 'Mittwoch ohne Sprechzeit und Wochenende');
    check(isset($tage['2026-12-25'], $tage['2026-12-28'], $tage['2026-12-29'], $tage['2027-01-01']), 'Feiertag und Praxisurlaub');
    check(!isset($tage['2026-12-10']) && !isset($tage['2026-12-01']), 'stundenweise geschlossen und gewöhnlicher Tag: offen');
    check(!isset($tage['2026-12-12']) && !isset($tage['2027-01-06']), 'Sonderöffnung am Samstag und am Feiertag: offen');
    $stand = $z->paket()['stand'];
    Zeiten::$heute = '2026-12-02';
    check((new Zeiten($env->db))->paket()['stand'] === $stand, 'am nächsten Tag derselbe Stand: sonst übertrügen Homepage und Telefon jeden Tag');
    check($ms < 400, 'Paket schnell genug: ' . round($ms) . ' ms');
    Zeiten::$heute = null;
}

run_tests();
