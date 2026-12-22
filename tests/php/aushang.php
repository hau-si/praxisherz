<?php
declare(strict_types=1);
// Praxis → Öffnungszeiten: stundenweise Schließung (Texte, Paket für die Module) und Praxisaushang (Vorlage mit Platzhaltern, PDF,
// automatischer Druck n Praxisöffnungstage vorher, Dienst praxisherz-aushang). Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Aushang, Pdf, Zeiten};

/** Text eines PDFs (pdftotext), Leerraum vereinfacht. */
function pdf_text(string $pdf): string {
    $f = tempnam(sys_get_temp_dir(), 'aus');
    file_put_contents($f, $pdf);
    $t = (string)shell_exec('pdftotext -layout ' . escapeshellarg($f) . ' - 2>/dev/null');
    unlink($f);
    return (string)preg_replace('/\s+/u', ' ', $t);
}

function test_pdf(): void {
    $p = new Pdf();
    $p->zeile(56, 780, [['Grüße ', false], ['(fett) – 23.12.', true]], 14);
    $p->rechteck(56, 700, 200, 40, [0.9, 0.9, 0.9], [0.6, 0.2, 0.2], 2);
    $roh = $p->ausgabe('Probe (Klammer)');
    check(str_starts_with($roh, '%PDF-1.4') && str_ends_with($roh, "%%EOF\n") && str_contains(pdf_text($roh), 'Grüße (fett) – 23.12.'), 'PDF lesbar: ' . pdf_text($roh));
    check(abs(Pdf::breite('Hallo', 10) - 22.78) < 0.01 && Pdf::breite('Hallo', 10, true) > Pdf::breite('Hallo', 10), 'Breiten');
    $z = Pdf::umbrechen([['Ein ganz langer Satz, der umbrochen werden muss, weil er nicht passt.', false]], 14, 150);
    check(count($z) > 2 && implode(' ', array_map(fn($l) => implode('', array_column($l, 0)), $z)) === 'Ein ganz langer Satz, der umbrochen werden muss, weil er nicht passt.', 'Umbruch ohne Verlust');
}

function test_stundenweise(): void {
    $env = new Env();
    Zeiten::$heute = '2026-11-30';   // Montag
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00, 14:00-18:00', 'di' => '08:00-12:00, 14:00-18:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00, 14:00-18:00', 'fr' => '08:00-13:00'], []);
    check(Zeiten::abziehen(['08:00-12:00', '14:00-18:00'], ['11:00-15:00']) === ['08:00-11:00', '15:00-18:00'] && Zeiten::abziehen(['08:00-12:00'], ['07:00-13:00']) === [], 'Stunden abziehen');
    problem(fn() => $z->ereignisSpeichern(['art' => 'geschlossen', 'von' => '2026-12-04', 'stunden' => '18-14']), 422, 'ungültige Stunden');
    $id = $z->ereignisSpeichern(['art' => 'fortbildung', 'von' => '2026-12-03', 'bis' => '2026-12-04', 'stunden' => '12-18', 'telefon' => '1', 'homepage' => '1', 'google' => '1']);
    $e = $z->ereignis($id);
    check($e['stunden'] === '12:00-18:00' && Zeiten::titel($e) === 'Praxis zeitweise geschlossen', 'stundenweise gespeichert');
    check(Zeiten::satz($e) === 'Die Praxis ist vom 03.12. bis 04.12. jeweils von 12:00 bis 18:00 Uhr geschlossen.', 'Satz: ' . Zeiten::satz($e));
    check(str_contains($z->ansage($e, []), ' jeweils von 12 Uhr bis 18 Uhr geschlossen.'), 'Ansage: ' . $z->ansage($e, []));
    check($z->offenAm('2026-12-03') === ['08:00-12:00'] && $z->offenAm('2026-12-04') === ['08:00-12:00'] && $z->offenAm('2026-12-02') === ['08:00-12:00'], 'Sprechzeiten an den Tagen');
    check($z->wiederDa($e) === 'Montag, 07.12.2026, ab 08:00 Uhr', 'wieder da: ' . $z->wiederDa($e));
    $id2 = $z->ereignisSpeichern(['art' => 'geschlossen', 'von' => '2026-12-07', 'stunden' => '08:00-10:00']);
    check($z->wiederDa($z->ereignis($id2)) === 'Montag, 07.12.2026, ab 10:00 Uhr' && $z->offenAm('2026-12-07') === ['10:00-12:00', '14:00-18:00'], 'wieder da am selben Tag');
    $p = array_column($z->paket()['ereignisse'], null, 'id');
    check($p[$id]['stunden'] === ['12:00-18:00'] && (array)$p[$id]['offen'] === ['2026-12-03' => ['08:00-12:00'], '2026-12-04' => ['08:00-12:00']] && (array)$p[$id2]['offen'] === ['2026-12-07' => ['10:00-12:00', '14:00-18:00']], 'Paket mit Stunden und Sprechzeiten je Tag');
    $ganz = $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03']);
    check($p[$id]['stunden'] !== [] && array_column($z->paket()['ereignisse'], null, 'id')[$ganz]['stunden'] === [] && $z->offenAm('2026-12-28') === [], 'ganztags unverändert');
    $s = $z->ereignis($z->ereignisSpeichern(['art' => 'sonder', 'von' => '2026-12-05', 'zeiten' => '9-12', 'stunden' => '12-13']));
    check($s['stunden'] === '', 'Sonderöffnung kennt keine geschlossenen Stunden');
    Zeiten::$heute = null;
}

function test_aushang(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';   // Dienstag
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00', 'di' => '08:00-12:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00', 'fr' => '08:00-12:00'], []);
    $z->feiertageSpeichern('BY', [], [], true, true, false);
    $a = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Anna Muster', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 55555']);
    $b = $z->praxisSpeichern(['name' => 'Hausarztpraxis Max Mustermann', 'telefon' => '01234 98765']);
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'hinweis' => 'Rezepte bitte bis 22.12. bestellen.',
        'v_praxis' => [$a, $b], 'v_von' => ['', '2027-01-02'], 'v_bis' => ['2026-12-31', '']]);
    $e = $z->ereignis($id);
    $aus = new Aushang($env->db, $z);
    check($aus->einstellungen()['vorlage'] === Aushang::VORGABE && $aus->einstellungen()['tage'] === 0, 'Vorgaben');
    $w = $aus->werte($e, 'Praxis Beispiel');
    check($w['zeitraum'] === 'vom 23.12.2026 bis 03.01.2027' && $w['wieder_da'] === 'Montag, 04.01.2027, ab 08:00 Uhr' && $w['grund'] === 'Weihnachtsurlaub', 'Platzhalter: ' . json_encode($w, JSON_UNESCAPED_UNICODE));
    $text = $aus->text($e, 'Praxis Beispiel');
    check(str_starts_with($text, '# Weihnachtsurlaub') && str_contains($text, 'unsere Praxis ist vom 23.12.2026 bis 03.01.2027 geschlossen. Ab Montag, 04.01.2027, ab 08:00 Uhr sind')
        && str_contains($text, "\n{{vertretung}}\n") && str_contains($text, 'Rezepte bitte bis 22.12. bestellen.'), 'Text: ' . $text);
    $v = $aus->vertretung($e);
    check(count($v) === 2 && $v[0]['wann'] === '23.12. – 31.12.2026' && $v[0]['praxen'][0]['name'] === 'Praxis Dr. med. Anna Muster' && $v[1]['wann'] === '02.01. – 03.01.2027', 'Vertretung je Zeitraum');
    $t = pdf_text($aus->pdf($e, ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt', 'contact' => 'Tel. 01234 56789']));
    foreach (['Praxis Beispiel', 'Musterstraße 1 · 12345 Musterstadt · Tel. 01234 56789', 'Weihnachtsurlaub', 'Liebe Patientinnen und Patienten', 'VERTRETUNG', '23.12. – 31.12.2026', 'Praxis Dr. med. Anna Muster',
        'Beispielweg 7, 12345 Musterstadt · Tel. 01234 55555', 'Hausarztpraxis Max Mustermann', 'Rezepte bitte bis 22.12. bestellen.', 'Notfall: 112', '116 117'] as $soll) check(str_contains($t, $soll), "PDF enthält „{$soll}“: {$t}");
    // Eigener Text am Eintrag mit **fett** und leerem Platzhalter (Zeile fällt weg)
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'v_praxis' => [$a],
        'aushang' => "## Wir machen Pause\n**{{zeitraum}}**\n{{hinweis}}\n{{vertretung}}"]);
    $e = $z->ereignis($id);
    check($aus->text($e, 'Praxis Beispiel') === "## Wir machen Pause\n**vom 23.12.2026 bis 03.01.2027**\n{{vertretung}}", 'eigener Text: ' . $aus->text($e, 'Praxis Beispiel'));
    check(str_contains(pdf_text($aus->pdf($e, ['name' => 'Praxis Beispiel'])), 'Wir machen Pause vom 23.12.2026 bis 03.01.2027'), 'eigener Text im PDF');
    problem(fn() => $aus->speichern(['vorlage' => 'Hallo {{geheim}}'], ['Empfang']), 422, 'unbekannter Platzhalter');
    problem(fn() => $aus->speichern(['vorlage' => 'x', 'tage' => '15'], ['Empfang']), 422, 'höchstens 14 Tage');
    problem(fn() => $aus->speichern(['vorlage' => 'x', 'tage' => '3', 'drucker' => 'Fremd'], ['Empfang']), 422, 'unbekannter Drucker');
    $aus->speichern(['vorlage' => Aushang::VORGABE, 'tage' => '3', 'drucker' => 'Empfang', 'gross' => '1'], ['Empfang']);
    check($aus->einstellungen()['tage'] === 3 && $aus->einstellungen()['gross'] === true, 'gespeichert');
    // Drucktag: 3 Praxisöffnungstage vor dem 23.12. (Mi): 22.12. Di, 21.12. Mo, 18.12. Fr (Wochenende zählt nicht)
    check($aus->drucktag($e, 3) === '2026-12-18' && $aus->drucktag($e, 1) === '2026-12-22', 'Drucktag zählt nur Tage mit Sprechzeiten');
    $neujahr = $z->ereignisSpeichern(['art' => 'geschlossen', 'von' => '2027-01-07', 'bis' => '2027-01-07']);
    check($aus->drucktag($z->ereignis($neujahr), 2) === '2027-01-04' && $aus->drucktag($z->ereignis($neujahr), 3) === '2026-12-22', 'Feiertag (6.1.) und Urlaub zählen nicht: ' . $aus->drucktag($z->ereignis($neujahr), 2));
    check($aus->faellig('2026-12-17') === [] && array_column($aus->faellig('2026-12-18'), 'id') === [$id], 'fällig ab dem Drucktag');
    $aus->vermerken($e);
    check($aus->faellig('2026-12-18') === [] && array_column($aus->faellig('2026-12-23'), 'id') === [$neujahr], 'nur einmal, nicht mehr ab Beginn (dann nur die nächste Schließung)');
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-22', 'bis' => '2027-01-03', 'v_praxis' => [$a]]);
    check(array_column($aus->faellig('2026-12-19'), 'id') === [$id], 'geänderter Zeitraum: erneut drucken');
    Zeiten::$heute = null;
}

function test_seite_und_dienst(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    [$b] = admin_browser($env);
    $z = new Zeiten($env->db);
    $z->wocheSpeichern(['mo' => '08:00-12:00', 'di' => '08:00-12:00', 'mi' => '08:00-12:00', 'do' => '08:00-12:00', 'fr' => '08:00-12:00'], []);
    $seite = $b->get('/verwaltung/zeiten?ansicht=aushang')->body;
    check(str_contains($seite, 'Vorlage für den Praxisaushang') && str_contains($seite, 'data-einfuegen="{{vertretung}}"') && str_contains($seite, 'Noch kein Drucker eingerichtet'), 'Reiter Aushang');
    $r = $b->get('/verwaltung/zeiten/aushang.pdf?e=beispiel');
    check($r->status === 200 && str_starts_with($r->body, '%PDF-') && in_array(['Content-Type', 'application/pdf'], $r->headers, true) && str_contains(pdf_text($r->body), 'Urlaub'), 'Beispiel-PDF');
    check($b->get('/verwaltung/zeiten/aushang.pdf?e=gibtsnicht')->status === 404, 'unbekannter Eintrag');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'aushang', 'vorlage' => "# {{titel}}\n{{zeitraum}}", 'tage' => '2', 'drucker' => 'Empfang']);
    check($r->status === 422 && str_contains($r->body, 'bitte einen Drucker wählen'), 'ohne eingerichteten Drucker abgelehnt');
    $r = $b->post('/verwaltung/zeiten', ['aktion' => 'ereignis', 'art' => 'geschlossen', 'von' => '2026-12-04', 'stunden' => '10-12', 'aushang' => "# Betriebsausflug\n{{zeitraum}}"]);
    check($r->status === 303, 'stundenweise Schließung über die Seite');
    $e = $z->ereignisse()[0];
    check($e['stunden'] === '10:00-12:00' && $e['aushang'] === "# Betriebsausflug\n{{zeitraum}}", 'Felder gespeichert');
    $seite = $b->get('/verwaltung/zeiten?e=' . $e['id'])->body;
    check(str_contains($seite, 'aushang.pdf?e=' . $e['id']) && str_contains($seite, 'name="stunden"') && str_contains($seite, 'Betriebsausflug'), 'Eintrag mit Aushang und Stunden');
    // Dienst praxisherz-aushang: druckt fällige Aushänge mit lp (hier ein Ersatz, der die Daten ablegt)
    (new Aushang($env->db, $z))->speichern(['vorlage' => Aushang::VORGABE, 'tage' => '1', 'drucker' => 'Empfang'], ['Empfang']);
    $lp = $env->dir . '/lp';
    file_put_contents($lp, "#!/bin/sh\necho \"\$@\" > " . escapeshellarg($env->dir . '/lp-args') . "\ncat > " . escapeshellarg($env->dir . '/gedruckt.pdf') . "\n");
    chmod($lp, 0755);
    file_put_contents($env->dir . '/core.json', json_encode(['hostnames' => ['praxisherz.example.org'], 'data_dir' => $env->dir, 'secret_key' => $env->dir . '/secret.key', 'modules' => $env->dir . '/modules.json', 'practice' => 'Praxis Beispiel']));
    $aufruf = 'PRAXISHERZ_CORE_CONFIG=' . escapeshellarg($env->dir . '/core.json') . ' PRAXISHERZ_LP=' . escapeshellarg($lp) . ' PRAXISHERZ_HEUTE=2026-12-03 php ' . escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-aushang') . ' 2>&1';
    $aus = (string)shell_exec($aufruf);
    check(str_contains($aus, 'Aushang: 1 gedruckt auf Empfang.') && trim((string)file_get_contents($env->dir . '/lp-args')) === '-d Empfang -t Praxisaushang'
        && str_contains(pdf_text((string)file_get_contents($env->dir . '/gedruckt.pdf')), 'Betriebsausflug'), 'Dienst druckt: ' . $aus);
    check(trim((string)shell_exec($aufruf)) === '', 'zweiter Lauf druckt nicht erneut');
    check(($b->get('/verwaltung/zeiten?ansicht=aushang')->body) !== '' && str_contains($b->get('/verwaltung/zeiten?ansicht=aushang')->body, 'Zuletzt automatisch'), 'Stand auf der Seite');
    Zeiten::$heute = null;
}

/** Bereitschaftsdienst als eigener Kasten nach den Vertretungen; der Aushang bleibt auf einer Seite. */
function test_bereitschaftsdienst(): void {
    $env = new Env();
    Zeiten::$heute = '2026-12-01';
    $z = new Zeiten($env->db);
    $z->feiertageSpeichern('BY', [], [], true, true);
    $k = $z->praxisSpeichern(['name' => 'Bereitschaftspraxis Musterstadt', 'strasse' => 'Klinikweg 1,', 'ort' => '12345 Musterstadt', 'telefon' => '01234 11611']);
    $v = $z->praxisSpeichern(['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Beispielstr. 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'zusatz' => 'vormittags']);
    foreach (['sa', 'so', 'feiertag'] as $w) $z->dienstSpeichern(['wann' => $w, 'von' => '9:00', 'bis' => '21:00', 'praxis' => $k]);
    $aus = new Aushang($env->db, $z);
    $id = $z->ereignisSpeichern(['art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'v_praxis' => [$v], 'v_von' => [''], 'v_bis' => ['']]);
    $t = pdf_text($roh = $aus->pdf($z->ereignis($id), ['name' => 'Praxis Beispiel']));
    check(preg_match('/VERTRETUNG Praxis Dr\. med\. Erika Beispiel .*ÄRZTLICHER BEREITSCHAFTSDIENST Am Wochenende und an Feiertagen, 9–21 Uhr Bereitschaftspraxis Musterstadt Klinikweg 1, 12345 Musterstadt · Tel\. 01234 11611 Ihr Praxisteam/u', $t) === 1, 'eigener Kasten: ' . $t);
    check(preg_match_all('#/Type /Page\b#', $roh) === 1, 'eine Seite');
    // Eigener Text ohne {{vertretung}}: Kasten am Ende
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'aushang' => 'Wir machen Pause.']);
    check(preg_match('/Wir machen Pause\. ÄRZTLICHER BEREITSCHAFTSDIENST Am Wochenende/u', pdf_text($aus->pdf($z->ereignis($id), ['name' => 'Praxis Beispiel']))) === 1, 'Kasten auch bei eigenem Text');
    // Viele Vertretungen, große Schrift, verschiedene Dienste: weiter eine Seite
    $aus->speichern(['vorlage' => Aushang::VORGABE, 'gross' => '1'], []);
    $z->dienstSpeichern(['wann' => 'so', 'von' => '10:00', 'bis' => '12:00', 'praxis' => $v]);
    $z->dienstSpeichern(['wann' => 'datum', 'datum' => '2026-12-25', 'von' => '8:00', 'bis' => '12:00', 'praxis' => $v]);
    $tage = ['2026-12-23', '2026-12-24', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'];
    $z->ereignisSpeichern(['id' => $id, 'art' => 'urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'hinweis' => str_repeat('Rezepte bitte vorher bestellen. ', 6), 'v_praxis' => array_fill(0, 6, $v), 'v_von' => $tage, 'v_bis' => $tage]);
    $roh = $aus->pdf($z->ereignis($id), ['name' => 'Praxis Beispiel']);
    check(preg_match_all('#/Type /Page\b#', $roh) === 1 && str_contains(pdf_text($roh), 'Notfall: 112') && str_contains(pdf_text($roh), 'Ihr Praxisteam'), 'viele Kästen: eine Seite');
    Zeiten::$heute = null;
}

run_tests();
