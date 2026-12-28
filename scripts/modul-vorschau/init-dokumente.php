<?php
declare(strict_types=1);
// Vorschau des Moduls Dokumente: erfundene Briefe in mehreren Zuständen (braucht gs und qpdf; sonst bleibt der Posteingang leer).
require_once dirname(__DIR__, 2) . '/modules/dokumente/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/dokumente/tests/hilfe.php';
use PraxisherzDokumente\{Dokumente, Faxen, Speicher, Verarbeitung};
if (!is_dir("$ziel/dokumente")) mkdir("$ziel/dokumente", 0755, true);
if (!is_file("$ziel/schluessel/dokumente.key")) file_put_contents("$ziel/schluessel/dokumente.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/dokumente.json")) file_put_contents("$ziel/verbindungen/dokumente.json", '{}');
Speicher::$data = "$ziel/dokumente";
Faxen::$austausch = "$ziel/austausch/dokumente_telefon";
if (!is_dir(Faxen::$austausch)) mkdir(Faxen::$austausch, 0770, true);
if (is_file("$ziel/dokumente/dokumente.db") || !is_executable('/usr/bin/gs') || !is_executable('/usr/bin/qpdf')) return;
$anna = ['login' => 'anna', 'name' => 'Anna Beispiel'];
$personen = [['login' => 'anna', 'name' => 'Dr. med. Erika Beispiel', 'gruppen' => [], 'admin' => true, 'rechte' => [], 'farbe' => 3], ['login' => 'ben', 'name' => 'Ben Beispiel', 'gruppen' => [], 'admin' => false, 'rechte' => [], 'farbe' => 2]];
// Die Musterbriefe der Tests stehen ohne Umlaute; in der Vorschau sollen sie wie echte Briefe aussehen
$umlaute = static fn(array $seite): array => str_replace(['fuer ', 'ueber ', 'stationaeren', 'Gruessen', 'Rueckruf', 'strasse', ' - '], ['für ', 'über ', 'stationären', 'Grüßen', 'Rückruf', 'straße', ' – '], $seite);
$neu = static function (string $quelle, array $seiten, string $herkunft, int $vor, array $angaben, array $patient = []) use ($anna, $umlaute): int {
    $id = Dokumente::anlegen($quelle, dk_text_pdf(array_map($umlaute, $seiten)), $herkunft, time() - $vor);
    Verarbeitung::aufbereiten($id);
    Dokumente::setzen($id, Dokumente::angaben($angaben) + ['ki_stand' => 'ok']);
    if ($patient) Dokumente::setzen($id, ['p_nachname' => $patient[0], 'p_vorname' => $patient[1], 'p_geb' => $patient[2], 'p_nummer' => $patient[3] ?? '', 'p_stand' => ($patient[3] ?? '') !== '' ? 'gefunden' : 'ki', 'p_pid' => ($patient[3] ?? '') !== '' ? 'p-' . $patient[3] : '']);
    return $id;
};
$a = $neu('fax', [DK_BRIEF_KLINIK, ['Laborwerte bei Entlassung', '', 'Hb 10,8 g/dl, Leukozyten 7,2 /nl, CRP 12 mg/l']], '0305550100', 1500,
    ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'kurz' => 'Beispielstadt', 'datum' => '2026-12-08', 'betreff' => 'Kolonkarzinom neu - OP geplant', 'dringend' => true, 'dringend_grund' => 'Neue Krebsdiagnose (Kolonkarzinom)',
        'zusammenfassung' => "Stationär 01.–08.12.2026.\nNeu diagnostiziertes Kolonkarzinom, Operation geplant.\nMedikation: Pantoprazol 40 mg, Metamizol bei Bedarf.\nBitte um zeitnahe Wiedervorstellung und Kontrolle des Blutbildes."], ['Mustermann', 'Max', '1970-04-01', '4711']);
Dokumente::aufgabeNeu($a, 'Patient anrufen, Termin diese Woche', 'ben', date('Y-m-d', time() + 86400), $anna, $personen);
$b = $neu('fax', [DK_BRIEF_HEIM], '0305550177', 4000, ['art' => 'pflegeheim', 'absender' => 'Seniorenheim Am Beispielpark', 'kurz' => 'Am Beispielpark', 'datum' => '2026-12-10', 'betreff' => 'starker Husten - Bitte um Rückruf', 'dringend' => true, 'dringend_grund' => 'Eilige Anfrage aus dem Pflegeheim',
    'zusammenfassung' => 'Bewohnerin seit heute Morgen verwirrt, trinkt kaum. Bitte um Hausbesuch oder Rückruf noch heute.'], ['Beispiel', 'Berta', '1938-03-03']);
$c = $neu('scan', [DK_BRIEF_FACHARZT], 'scan-0012.pdf', 9000, ['art' => 'facharzt', 'absender' => 'Kardiologische Praxis Dr. Muster', 'kurz' => 'Kardiologie', 'datum' => '2026-12-05', 'betreff' => 'Echokardiographie - Ramipril erhöht auf 5mg 1-0-0',
    'zusammenfassung' => "Echokardiographie ohne relevanten Befund.\nEmpfehlung: Kontrolle in einem Jahr."], ['Musterfrau', 'Erika', '1955-08-12', '815']);
Dokumente::anArzt($c, 'anna', 'Kontrolle schon einplanen?', $anna, $personen);
// Carla fehlt heute: ihre Aufgaben bietet der Posteingang zum Übernehmen an
$mitCarla = [...$personen, ['login' => 'carla', 'name' => 'Carla Muster', 'gruppen' => ['MFA'], 'admin' => false, 'rechte' => ['eingang'], 'farbe' => 4]];
Dokumente::aufgabeNeu($b, 'Heim zurückrufen', 'carla', date('Y-m-d'), $anna, $mitCarla);
Dokumente::aufgabeNeu($c, 'Medikationsplan ausdrucken', 'carla', '', $anna, $mitCarla);
if (!is_dir("$ziel/austausch/dokumente_personal")) mkdir("$ziel/austausch/dokumente_personal", 0755, true);
file_put_contents("$ziel/austausch/dokumente_personal/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d', time() + 30 * 86400), 'tage' => [date('Y-m-d') => ['carla', 'drmuster']]]));
// Beim Arzt seit gestern, vom Arzt zurück mit Auftrag, dazu „Von mir vergeben“: offen und schon erledigt (alles erfunden)
$erika = ['login' => 'anna', 'name' => 'Dr. med. Erika Beispiel'];
$gelb = $neu('scan', [['Hausarztpraxis Dr. Muster', '', 'Betrifft: Paul Probst, geb. 19.09.1961', '', 'Bitte um Beurteilung der Schilddrüsenwerte: TSH 6,1 mU/l, fT4 im Normbereich.']], 'scan-0010.pdf', 90000,
    ['art' => 'labor', 'absender' => 'Labor Beispiel', 'kurz' => 'Labor', 'datum' => '2026-12-04', 'betreff' => 'TSH erhöht', 'zusammenfassung' => 'TSH 6,1 mU/l, fT4 im Normbereich. Kontrolle in sechs Wochen empfohlen.'], ['Probst', 'Paul', '1961-09-19', '907']);
Dokumente::anArzt($gelb, 'anna', '', $anna, $personen);
Dokumente::setzen($gelb, ['arzt_zeit' => strtotime('yesterday 15:20')]);
$auftrag = static function (string $nach, string $vor, string $geb, string $betreff, string $knopf, string $notiz) use ($neu, $anna, $erika, $personen): int {
    $id = $neu('scan', [['Praxis für Orthopädie Dr. Beispiel', '', "Betrifft: $vor $nach, geb. " . date('d.m.Y', (int)strtotime($geb)), '', $betreff . '.', 'Mit freundlichen Grüßen']], 'scan-0011.pdf', 40000,
        ['art' => 'facharzt', 'absender' => 'Orthopädie Dr. Beispiel', 'kurz' => 'Orthopädie', 'datum' => '2026-12-03', 'betreff' => $betreff, 'zusammenfassung' => $betreff . '.'], [$nach, $vor, $geb]);
    Dokumente::anArzt($id, 'anna', '', $anna, $personen);
    Dokumente::vidierenMitAufgaben($id, $notiz, [], false, $erika, $personen, $knopf);
    return $id;
};
$auftrag('Muster', 'Petra', '1964-06-21', 'MRT Knie links - Meniskusriss', 'termin', 'diese Woche');
$auftrag('Beispiel', 'Otto', '1949-01-30', 'Gonarthrose - Einlagen verordnet', '', 'Bitte Einlagen-Rezept vorbereiten');
$fertig = $auftrag('Musterfrau', 'Lena', '1982-11-02', 'Epicondylitis - Physiotherapie empfohlen', 'anrufen', '');
Dokumente::aufgabeErledigt((int)Dokumente::aufgaben($fertig)[0]['id'], true, 'Carla Muster');
Dokumente::erledigen($fertig, 'Carla Muster');
$neu('scan', [DK_BRIEF_WERBUNG], 'scan-0013.pdf', 20000, ['art' => 'werbung', 'absender' => 'Musterversand Praxisbedarf', 'betreff' => 'Angebot', 'zusammenfassung' => 'Werbung für Untersuchungsliegen.']);

// Anfrage eines Pflegeheims mit viel freiem Platz: dafür ist „Antworten“ gedacht (Vorschläge der KI liegen schon bereit, alles erfunden)
$anfrage = $neu('fax', [['Seniorenheim Am Beispielpark', 'Fax an: Praxis Dr. Beispiel, ' . date('d.m.Y'), '', 'Betrifft: Berta Beispiel, geb. 03.03.1938', '', 'Blutdruck seit drei Tagen um 170/95 unter Ramipril 5 mg 1-0-0.', 'Bitte um Rückmeldung, ob die Medikation angepasst werden soll.',
    '', 'Mit freundlichen Grüßen', 'Wohnbereich 2']], '0305550177', 600, ['art' => 'pflegeheim', 'absender' => 'Seniorenheim Am Beispielpark', 'kurz' => 'Am Beispielpark', 'datum' => date('Y-m-d'), 'betreff' => 'Blutdruck erhöht - Medikation anpassen?',
    'zusammenfassung' => 'Blutdruck seit drei Tagen um 170/95 unter Ramipril 5 mg. Das Heim fragt, ob die Medikation angepasst werden soll.'], ['Beispiel', 'Berta', '1938-03-03', '812']);
Dokumente::setzen($anfrage, ['kern' => (string)json_encode(Dokumente::kernPruefen(['zu_tun' => ['Medikation prüfen', 'Blutdruckprotokoll anfordern']]), JSON_UNESCAPED_UNICODE),
    'antworten' => (string)json_encode(['stand' => 'ok', 'job' => '', 'zeit' => time(), 'liste' => [['titel' => 'Medikation wie bisher', 'text' => 'Bitte Ramipril 5 mg 1-0-0 unverändert geben und den Blutdruck weiter täglich messen.'],
        ['titel' => 'Dosis ändern', 'text' => 'Bitte Ramipril ab morgen auf … mg erhöhen. Den Blutdruck bitte täglich messen und uns die Werte am … faxen.'], ['titel' => 'Hausbesuch', 'text' => 'Wir kommen am … zum Hausbesuch. Bitte bis dahin den Blutdruck morgens und abends messen.']]], JSON_UNESCAPED_UNICODE)]);

// ---- Fax-Ausgang: Empfänger im Verzeichnis der Praxis, Entwürfe, ein Fax unterwegs, ein Fehler, ein gesendetes (Nummern aus dem Bereich 030 123…) ----
dk_verzeichnis("$ziel/patienten", [
    ['name' => 'Labor Beispiel', 'fax' => '030 1234570', 'telefon' => '030 1234575', 'notiz' => 'Probenversand', 'symbol' => 'labor'],
    ['name' => 'Klinik Musterstadt, Aufnahme', 'fax' => '030 1234571', 'symbol' => 'krankenhaus'],
    ['name' => 'Apotheke am Markt', 'fax' => '030 1234572', 'symbol' => 'apotheke'],
    ['name' => 'Dr. med. Max Beispiel (Kardiologie)', 'fax' => '030 1234573', 'notiz' => 'Befunde', 'symbol' => 'arztpraxis'],
    ['name' => 'Seniorenheim Am Beispielpark', 'fax' => '030 5550177', 'telefon' => '030 5550170', 'symbol' => 'pflegeheim'],
    ['name' => 'Pflegedienst Muster', 'fax' => '030 1234574', 'symbol' => 'pflegedienst']]);
// Wohnbereich mit Stockwerk-Zeichen
(static function () use ($ziel): void {
    $v = Praxisherz\Core\Verzeichnis::class;
    [$v::$ordner, $v::$nurLesen] = ["$ziel/patienten", false];
    $v::zuruecksetzen();
    foreach ($v::festWege('Beispielpark') as $w) if ((int)$w['pos'] === 0) $v::bereichSpeichern((int)$w['rid'], 0, ['name' => 'Wohnbereich 2', 'kurz' => 'WB 2', 'fax' => '030 5550178', 'symbol' => '2'], 'Anna Beispiel');
    $v::zuruecksetzen();
})();
foreach (['030 1234570', '030 1234571', '030 1234572'] as $n) Faxen::favoritSetzen($n, true);
Faxen::druckerSpeichern([['name' => 'vFax'], ['name' => 'vFaxLabor', 'bezeichnung' => 'Labor Beispiel', 'nummer' => '030 1234570']]);
$fx = static function (string $titel, array $zeilen, string $quelle, array $felder) : int {
    $id = Faxen::entwurf(dk_text_pdf([$zeilen]), $quelle, $titel, 'Anna Beispiel', [], false, $quelle === 'drucker' ? 'vFax' : '');
    if ($felder) Speicher::pdo()->prepare('UPDATE faxe SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?')->execute([...array_values($felder), $id]);
    return $id;
};
$t = time();
$versuch = fn(int $nr, int $vor, string $grund, int $rate = 9600, string $ecm = 'yes', string $fehler = '') => ['nr' => $nr, 'zeit' => date('c', $t - $vor), 'grund' => $grund, 'ecm' => $ecm, 'rate' => $rate, 'faxerror' => $fehler, 'dialstatus' => '', 'seiten' => 0];
$fx('Überweisung Kardiologie', ['Überweisung', 'Patient: Max Mustermann, geb. 01.04.1970', 'An: Kardiologie', 'Fragestellung: Belastungs-EKG', '', 'Dr. med. Erika Beispiel'], 'drucker', ['erstellt' => $t - 300]);
$fx('Medikationsplan', ['Medikationsplan', 'Patientin: Erika Musterfrau', 'Ibuprofen 400 mg  1-0-1', 'Pantoprazol 20 mg  1-0-0'], 'upload', ['erstellt' => $t - 1800]);
$fx('Laborauftrag', ['Laborauftrag', 'Patient: Max Mustermann', 'Kleines Blutbild, CRP', 'Abholung bis 16 Uhr'], 'drucker', ['status' => 'wartet', 'name' => 'Labor Beispiel', 'nummer' => '49301234570', 'job' => 'JOB-20261212-101500-abc001',
    'auftrag_zeit' => $t - 400, 'stand' => 'retry', 'naechster' => $t + 120, 'versuche' => json_encode([$versuch(1, 380, 'BUSY')])]);
$fx('Rückfrage zur Verordnung', ['Rückfrage zur Verordnung', 'Bitte Dosierung bestätigen', 'Praxis Dr. med. Erika Beispiel'], 'dokument', ['status' => 'fehler', 'name' => 'Apotheke am Markt', 'nummer' => '49301234572', 'auftrag_zeit' => $t - 5400,
    'fertig' => $t - 4200, 'grund' => 'FAX', 'fehlertext' => 'T30_ERR_PHASEB', 'versuche' => json_encode([$versuch(1, 5300, 'FAX', 9600, 'yes', 'T30_ERR_PHASEB'), $versuch(2, 5000, 'FAX', 7200, 'yes', 'T30_ERR_PHASEB'), $versuch(3, 4700, 'FAX', 7200, 'no', 'T30_ERR_PHASEB'), $versuch(4, 4300, 'FAX', 4800, 'no', 'T30_ERR_PHASEB')])]);
$fx('Einweisung', ['Einweisung', 'Patientin: Berta Beispiel, geb. 03.03.1938', 'Klinik Musterstadt, Aufnahme'], 'drucker', ['status' => 'gesendet', 'name' => 'Klinik Musterstadt, Aufnahme', 'nummer' => '49301234571', 'auftrag_zeit' => $t - 9000,
    'fertig' => $t - 8800, 'grund' => 'OK', 'gesendet_seiten' => 1, 'versuche' => json_encode([$versuch(1, 8900, 'OK', 14400)])]);
// Auftrag des Faxes, das unterwegs ist (damit der Abgleich es nicht als verloren meldet)
$jd = Faxen::$austausch . '/queue/JOB-20261212-101500-abc001';
if (!is_dir($jd)) mkdir($jd, 0770, true);
file_put_contents("$jd/job.json", json_encode(['job_id' => basename($jd), 'status' => 'retry', 'retry' => ['next_try_at' => date('c', $t + 120)], 'versuche' => [$versuch(1, 380, 'BUSY')]]));
// Postfächer für die Einstellungsseite, wie die Basis sie verteilt (erfunden, Abruf ausgeschaltet – die Vorschau ruft nichts ab)
dk_postfaecher("$ziel/verbindungen/dokumente.json", [
    ['id' => '0a1b2c3d', 'art' => 'kim', 'an' => false, 'host' => '192.0.2.10', 'port' => 995, 'adresse' => 'praxis.beispiel@kv.dox.kim.telematik', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Anmeldung1'],
    ['id' => '4e5f6a7b', 'art' => 'email', 'name' => 'eingang@example.org', 'an' => false, 'host' => 'imap.example.org', 'adresse' => 'eingang@example.org']]);
// Regeln ohne KI und ein vermutlich doppeltes Dokument (erfunden).
if (PraxisherzDokumente\Wissen::regeln() === []) {
    Speicher::setzen('regeln', (string)json_encode([
        ['id' => '1a2b3c4d', 'name' => 'Klinik Beispielstadt', 'quelle' => 'fax', 'herkunft' => '+4930123456', 'wort' => '', 'art' => 'krankenhaus', 'kurz' => 'Beispielstadt', 'absender' => 'Klinik Beispielstadt', 'arzt' => '*', 'arzt_name' => '', 'papierkorb' => 0],
        ['id' => '5e6f7a8b', 'name' => 'Newsletter', 'quelle' => '', 'herkunft' => '', 'wort' => 'newsletter', 'art' => 'werbung', 'kurz' => '', 'absender' => '', 'arzt' => '', 'arzt_name' => '', 'papierkorb' => 3],
    ], JSON_UNESCAPED_UNICODE));
    $offen = Dokumente::liste('offen');
    if (count($offen) >= 2) Dokumente::setzen((int)$offen[0]['id'], ['gleich' => (int)$offen[1]['id']]);
}
// Kernaussagen, eine Wiedervorlage und ein früheres Dokument desselben Patienten (erfunden).
if (!Dokumente::kern(Dokumente::eins(1) ?? [])['diagnosen']) {
    $kern = static fn(array $k): string => (string)json_encode(Dokumente::kernPruefen($k), JSON_UNESCAPED_UNICODE);
    Dokumente::setzen(1, ['kern' => $kern(['diagnosen' => ['Kolonkarzinom, Erstdiagnose 12/2026'], 'medikation' => [['art' => 'neu', 'text' => 'Pantoprazol 40 mg 1-0-0'], ['art' => 'geaendert', 'text' => 'Ramipril 2,5 mg → 5 mg 1-0-0'], ['art' => 'abgesetzt', 'text' => 'Ibuprofen 600 mg']], 'zu_tun' => ['Zeitnahe Wiedervorstellung', 'Blutbild kontrollieren'],
        'sicher' => ['patient' => 'hoch', 'datum' => 'hoch', 'absender' => 'hoch'], 'stellen' => ['diagnose' => 'Neu diagnostiziertes Kolonkarzinom', 'medikation' => 'Pantoprazol 40 mg 1-0-0']])]);
    Dokumente::setzen(2, ['kern' => $kern(['diagnosen' => ['Akute Verwirrtheit, trinkt kaum'], 'zu_tun' => ['Hausbesuch oder Rückruf noch heute'], 'sicher' => ['patient' => 'mittel', 'datum' => 'hoch', 'absender' => 'niedrig'], 'stellen' => ['diagnose' => 'verwirrt und trinkt kaum']])]);
    Dokumente::setzen(3, ['kern' => $kern(['diagnosen' => ['Normale systolische Funktion'], 'zu_tun' => ['Kontrolle in einem Jahr'], 'stellen' => ['diagnose' => 'normale systolische Funktion']])]);
    $alt = $neu('kim', [['Klinikum Beispielstadt - Notaufnahme', 'Beispielstadt, 20.11.2026', 'Kurzbrief', 'Patient: Mustermann, Max, geb. 01.04.1970', 'Vorstellung wegen Bauchschmerzen, Koloskopie empfohlen.']], 'notaufnahme@example.org', 20 * 86400,
        ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'kurz' => 'Beispielstadt', 'datum' => '2026-11-20', 'betreff' => 'Bauchschmerzen - Koloskopie empfohlen', 'zusammenfassung' => 'Vorstellung wegen Bauchschmerzen. Koloskopie empfohlen.'], ['Mustermann', 'Max', '1970-04-01', '4711']);
    Dokumente::erledigen($alt, 'Anna Beispiel');
    $spaeter = $neu('scan', [['Labor Beispielstadt', 'Beispielstadt, 09.12.2026', 'Laborbericht', 'Patientin: Musterfrau, Erika, geb. 12.08.1955', 'TSH 5,8 mU/l (erhöht), Kontrolle in vier Wochen empfohlen.']], 'scan-0014.pdf', 30000,
        ['art' => 'labor', 'absender' => 'Labor Beispielstadt', 'kurz' => 'Beispielstadt', 'datum' => '2026-12-09', 'betreff' => 'TSH erhöht - Kontrolle in 4 Wochen', 'zusammenfassung' => 'TSH leicht erhöht. Kontrolle in vier Wochen.'], ['Musterfrau', 'Erika', '1955-08-12', '815']);
    Dokumente::wiedervorlage($spaeter, date('Y-m-d', time() + 28 * 86400), 'TSH-Kontrolle da?', 'Anna Beispiel');
}
if (count(\PraxisherzDokumente\Mailarchiv::ordner()) === 4) {
    // E-Mail-Archiv (erfunden): Eingang mit dringendem Anliegen und Vorschlag der KI, Rechnung, Werbung, eigener Ordner
    $m = \PraxisherzDokumente\Mailarchiv::class;
    $kollegen = $m::ordnerAnlegen('Kollegen');
    $m::ordnerAnlegen('Kardiologie', $kollegen);
    $kv = $m::ordnerAnlegen('Kassen und KV');
    $mail = static function (string $von, string $name, string $betreff, string $text, int $vor, array $mehr = [], array $spalten = []) use ($m): int {
        $id = $m::aufnehmen(['kennung' => date('Ymd_His', time() - $vor) . '_mail-' . substr(md5($betreff), 0, 12), 'von' => $von, 'name' => $name, 'betreff' => $betreff, 'text' => $text, 'an' => ['praxis@example.org'], 'anhaenge' => []], time() - $vor);
        $d = Dokumente::eins($id);
        Dokumente::setzen($id, ['mail' => (string)json_encode($mehr + (array)json_decode((string)$d['mail'], true), JSON_UNESCAPED_UNICODE), 'ki_stand' => 'ok'] + $spalten);
        return $id;
    };
    $mail('max@example.org', 'Max Mustermann', 'Atemnot seit gestern', "Guten Morgen,\nseit gestern Abend bekomme ich schlecht Luft, vor allem beim Treppensteigen.\nKann ich heute noch kommen?\n\nMit freundlichen Grüßen\nMax Mustermann", 1800,
        ['art' => 'patient', 'tags' => ['Atemnot', 'Termin heute'], 'antworten' => ['Bitte kommen Sie heute um 10:30 Uhr in die Praxis. Bei stärkerer Atemnot wählen Sie bitte sofort den Notruf 112.']],
        ['dringend' => 1, 'dringend_grund' => 'Atemnot seit gestern', 'zusammenfassung' => 'Patient berichtet über Atemnot seit gestern Abend und bittet um einen Termin heute.']);
    $mail('rechnung@labor.example.org', 'Labor Beispiel GmbH', 'Rechnung 2026-1187', "Sehr geehrte Damen und Herren,\nanbei erhalten Sie unsere Rechnung für November.\n\nMit freundlichen Grüßen\nLabor Beispiel GmbH", 3000,
        ['art' => 'rechnung', 'tags' => ['Labor', '184,20 €'], 'vorschlag' => $m::fest('rechnungen'), 'telefon' => 'zurueck', 'antworten' => ['Vielen Dank, die Rechnung ist eingegangen.']], ['zusammenfassung' => 'Rechnung des Labors über 184,20 €, zahlbar bis 10.01.2027.']);
    $mail('kv@example.org', 'KV Beispielland', 'Rundschreiben 12/2026', "Sehr geehrte Damen und Herren,\nbitte beachten Sie die neuen Abrechnungshinweise.", 90000, ['art' => 'behoerde', 'tags' => ['Abrechnung'], 'vorschlag' => $kv, 'telefon' => 'zurueck'], ['zusammenfassung' => 'Rundschreiben der KV mit neuen Abrechnungshinweisen.']);
    $w = $mail('news@pharma.example.org', 'Pharma News', 'Neue Fortbildung', 'Jetzt anmelden.', 95000, ['art' => 'werbung', 'telefon' => 'zurueck'], ['zusammenfassung' => 'Werbung für eine Fortbildung.']);
    $m::verschieben($w, (string)$m::fest('werbung'), 'KI');
    $k = $mail('kollege@example.org', 'Dr. Erika Beispiel', 'Rückfrage zu Überweisung', 'Können Sie mir den letzten Befund schicken?', 100000, ['art' => 'kollegen', 'telefon' => 'zurueck'], ['zusammenfassung' => 'Kollegin bittet um den letzten Befund.']);
    $m::verschieben($k, (string)$kollegen, 'Anna Beispiel');
}
// Anfrage einer Kasse mit Frist (bestätigt und als Vorschlag) und eigene Merkblätter der Praxis (erfunden).
if (PraxisherzDokumente\Merkblatt::alle('anna') === []) {
    $bis = date('d.m.Y', strtotime('+1 day'));
    $kasse = $neu('fax', [['Beispielkasse, Fallmanagement', 'Beispielstadt, ' . date('d.m.Y', strtotime('-9 days')), 'Anfrage zur Versicherten Berta Beispiel, geb. 03.03.1938', '', 'Sehr geehrte Damen und Herren,',
        'wir bitten um einen kurzen Bericht zum Verlauf.', 'Bitte antworten Sie bis zum ' . $bis . '.', '', 'Mit freundlichen Grüßen', 'Beispielkasse']], '0305550188', 2400,
        ['art' => 'anfrage', 'absender' => 'Beispielkasse, Fallmanagement', 'kurz' => 'Beispielkasse', 'datum' => date('Y-m-d', strtotime('-9 days')), 'betreff' => 'Bericht zum Verlauf', 'zusammenfassung' => 'Die Kasse bittet um einen kurzen Bericht zum Verlauf.'], ['Beispiel', 'Berta', '1938-03-03', '812']);
    PraxisherzDokumente\Frist::setzen($kasse, date('Y-m-d', strtotime('+1 day')), 0, $anna);
    $neu('scan', [['Versorgungsamt Beispielland', 'Beispielstadt, ' . date('d.m.Y', strtotime('-2 days')), 'Befundbericht zu Erika Musterfrau, geb. 12.08.1955', '', 'Bitte senden Sie uns den Befundbericht innerhalb von 4 Wochen zu.', '', 'Versorgungsamt Beispielland']], 'scan-0016.pdf', 2700,
        ['art' => 'sonstiges', 'absender' => 'Versorgungsamt Beispielland', 'kurz' => 'Versorgungsamt', 'datum' => date('Y-m-d', strtotime('-2 days')), 'betreff' => 'Befundbericht', 'zusammenfassung' => 'Das Amt bittet um einen Befundbericht.'], ['Musterfrau', 'Erika', '1955-08-12', '815']);
    foreach ([['Rückenübungen für zu Hause', 'Rücken, Kreuz, Übungen, Bewegung', 'https://www.example.org/ruecken'], ['Vor der Blutabnahme', 'nüchtern, Labor', ''], ['Blutdruck selbst messen', 'Blutdruck, Protokoll', 'https://www.example.org/blutdruck']] as $i => [$n, $w, $l]) {
        $id = PraxisherzDokumente\Merkblatt::hochladen(dk_text_pdf([[$n, '', 'Merkblatt der Praxis Dr. Beispiel (erfunden)']]), $n . '.pdf', 0, $anna);
        PraxisherzDokumente\Merkblatt::speichern($id, $n, $w, $l, $anna);
        if ($i === 0) PraxisherzDokumente\Merkblatt::favorit($id, 'anna', true);
    }
}
