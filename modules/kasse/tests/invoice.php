<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// IGeL-/GOÄ-Rechnung der Kasse: Übernahme alter Datenbanken, Festpreise mit GOÄ-Angaben, Kombinationen ohne doppelte
// Positionen, Begründungen, neutrale Daten an SumUp, fester Rechnungsstand, Rechnungsnummer, Akteneintrag, Beleg als
// PDF und Bon (mit und ohne SumUp-Originalbeleg). Alle Namen, Anschriften und Beträge sind erfunden.
// Mit KS_BELEG_BEISPIELE=<Ordner> legt der Test zusätzlich Beispiel-PDFs der Belege ab.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config, Database, FhirClient, InvoiceReceipt, ReceiptPdf, ReceiptPrinter};

$ordner = testordner('rechnung');

// --- Alte Datenbank (nachgestellter Stand vor den GOÄ-Angaben) wird ohne Verlust ergänzt --------------------------------
$db = new Database($ordner);
$db->pdo->exec((string)file_get_contents(__DIR__ . '/fixtures/alter-stand.sql'));
$db->pdo->exec('PRAGMA user_version=3');
$jetzt = time();
$alteLeistung = App::id();
$db->query('INSERT INTO services(id,label,price_cents,updated_at) VALUES(?,?,?,?)', [$alteLeistung, 'Reiseimpfberatung', 2500, $jetzt]);
$alterBesuch = App::id();
$db->query('INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?)',
    [$alterBesuch, 'kontext-alt', 'patient-alt', 'Max Mustermann', 'alter-zugang', $jetzt, $jetzt + 600]);
$alteZahlung = App::id();
$db->query('INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
    [$alteZahlung, $alterBesuch, App::id(), 'pruefwert-alt', 'POS-ALT-0007', 'terminal-alt', 2500, '[{"label":"Reiseimpfberatung","price_cents":2500}]', 'successful', $jetzt]);
$db->query('INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,superseded_at) VALUES(?,?,?,?,?,?,?,?)',
    ['eingang-alt', 'ALT-0001', '2026-01-02', 4200, 'Max Mustermann', '1970-04-01', $jetzt, $jetzt]);
$eingangVorher = $db->one("SELECT * FROM invoice_inbox WHERE id='eingang-alt'");
$vorher = $db->one('SELECT * FROM payments WHERE id=?', [$alteZahlung]);
$db->migrate();
$db->migrate();   // zweimal: darf nichts doppelt anlegen
$leistung = $db->one('SELECT * FROM services WHERE id=?', [$alteLeistung]);
pruefe($leistung['price_cents'] === 2500 && $leistung['goae_code'] === '' && $leistung['factor'] === '', 'Übernahme ändert den Festpreis oder erfindet GOÄ-Angaben');
$spalten = array_column($db->query('PRAGMA table_info(payments)')->fetchAll(), 'name');
pruefe(in_array('invoice_json', $spalten, true), 'Spalte für den Rechnungsstand fehlt nach der Übernahme');
$nachher = $db->one('SELECT * FROM payments WHERE id=?', [$alteZahlung]);
foreach ($vorher as $feld => $wert) pruefe($nachher[$feld] === $wert, 'Alte Zahlung bei der Übernahme verändert: ' . $feld);
pruefe($nachher['invoice_json'] === null, 'Für eine alte Zahlung wurde nachträglich eine Rechnung erzeugt');
$eingangNachher = $db->one("SELECT * FROM invoice_inbox WHERE id='eingang-alt'");
foreach ($eingangVorher as $feld => $wert) pruefe($eingangNachher[$feld] === $wert, 'Alte Rechnung im Eingang bei der Übernahme verändert: ' . $feld);
pruefe($eingangNachher['pdf'] === null && $eingangNachher['mail_status'] === '' && $eingangNachher['lxp_duplikat'] === 0, 'Neue Spalten im Eingang ohne Vorgabewerte');
// Nach der Umstellung hat die alte Datei dieselben Tabellen, Spalten und Indizes wie eine neue: Fehlt ein Nachtrag, fällt es hier auf
$aufbau = static function (Database $d): array {
    $aus = [];
    foreach ($d->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $tabelle)
        foreach ($d->query("PRAGMA table_info($tabelle)") as $s) $aus["$tabelle.$s[name]"] = "$s[type]|$s[notnull]|$s[dflt_value]|$s[pk]";
    foreach ($d->query("SELECT name, tbl_name, sql FROM sqlite_master WHERE type='index' AND sql IS NOT NULL") as $i) $aus['Index ' . $i['name']] = $i['tbl_name'] . '|' . preg_replace('/\s+/', ' ', $i['sql']);
    ksort($aus);
    return $aus;
};
$neueDatei = new Database(testordner('rechnung-neu'));
$neueDatei->migrate();
[$alt, $neu] = [$aufbau($db), $aufbau($neueDatei)];
pruefe($alt === $neu, 'Umgestellte und neue Datenbank unterscheiden sich: ' . implode(', ', array_keys(array_diff_assoc($neu, $alt) + array_diff_assoc($alt, $neu))));
pruefe($db->one('PRAGMA user_version') === $neueDatei->one('PRAGMA user_version'), 'Stand nach der Umstellung falsch');
pruefe($db->query('PRAGMA foreign_key_check')->fetchAll() === [], 'Verweise nach der Umstellung kaputt');

// --- Praxis mit Bondrucker; T2med im Testmodus, SumUp nachgebaut ------------------------------------------------------
$praxis = ['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Beispielweg 3', 'city' => '12345 Musterstadt', 'contact' => 'Telefon 0123 456789'];
$bon = ['enabled' => true, 'share' => '//druckserver.example.org/Bon', 'width_dots' => 420, 'cut' => true];
$werte = testwerte($ordner, ['sumup' => sumupLive(), 'practice' => $praxis, 'printing' => $bon]);
$netz = new NetzNachbau();
$netz->zahlzeit = '2026-10-05T08:15:00Z';
$drucker = new DruckerNachbau(new Config($werte));
$drucker->schnittErwartet = true;
$app = new App(new Config($werte), $netz, null, $drucker);
[$besuch] = besuchOeffnen($app, 'rechnung-1');
[$fremd] = besuchOeffnen($app, 'rechnung-2');

$id = static fn(string $bezeichnung): string => (string)$db->one('SELECT id FROM services WHERE label=?', [$bezeichnung])['id'];
$app->saveService($besuch, ['label' => 'Venenblut abnehmen', 'price' => '4,20', 'goae_code' => '250', 'factor' => '1,8']);
$app->saveService($besuch, ['label' => 'Ferritin', 'price' => '5,25', 'goae_code' => '3742', 'factor' => '1,15', 'fee_type' => 'lab']);
$app->saveService($besuch, ['label' => 'Vitamin B12', 'price' => '7,05', 'goae_code' => '4140', 'factor' => '1,15', 'fee_type' => 'lab']);
[$blut, $ferritin, $b12] = [$id('Venenblut abnehmen'), $id('Ferritin'), $id('Vitamin B12')];
// Zwei Profile teilen sich dieselbe Blutentnahme; sie darf nur einmal auf die Rechnung.
$app->saveGroup($besuch, ['label' => 'Eisenprofil', 'services' => [$blut, $ferritin]]);
$app->saveGroup($besuch, ['label' => 'Vitaminprofil', 'services' => [$blut, $b12]]);
$profile = $db->query('SELECT id FROM service_groups ORDER BY label')->fetchAll(PDO::FETCH_COLUMN);
abgelehnt(fn() => $app->saveGroup($besuch, ['label' => 'Profil im Profil', 'services' => [$profile[0]]]), 'Kombination in einer Kombination angenommen');
abgelehnt(fn() => $app->deleteService($besuch, $blut), 'Leistung gelöscht, obwohl eine Kombination sie enthält');

$auswahl = ['request_id' => App::id(), 'services' => [$blut], 'groups' => $profile, 'reasons' => [], 'manual_amount' => '', 'service_date' => '2026-10-02'];
$ohnePraxis = $werte;
$ohnePraxis['practice'] = [];
abgelehnt(fn() => (new App(new Config($ohnePraxis), $netz))->start($besuch, $auswahl), 'GOÄ-Rechnung ohne Praxisname und Anschrift');
$zahlung = $app->start($besuch, $auswahl + ['amount_cents' => 5]);
pruefe($zahlung['amount_cents'] === 1650 && $zahlung['local_receipt'], 'Summe falsch (Blutentnahme doppelt?) oder Betrag aus dem Browser übernommen');
pruefe($app->start($besuch, $auswahl)['id'] === $zahlung['id'], 'Gleiche Anfrage startet eine zweite Zahlung');
$gespeichert = zahlungZeile($app, $zahlung['id']);
$rechnung = json_decode($gespeichert['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
pruefe(count($rechnung['items']) === 3 && count(array_filter($rechnung['items'], static fn(array $p): bool => $p['id'] === $blut)) === 1, 'Positionen doppelt oder fehlend');
pruefe($rechnung['service_date'] === '2026-10-02' && $rechnung['patient']['address'] === ['Musterstraße 1', '12345 Musterstadt'], 'Leistungsdatum oder Anschrift fehlt im Rechnungsstand');

// An SumUp gehen nur Betrag und neutrale Referenz.
$start = $netz->kassen['cl-1']['start'];
pruefe(array_keys($start) === ['total_amount', 'description', 'affiliate'] && $start['total_amount']['value'] === 1650, 'Unerwartete Felder an SumUp');
pruefe($start['description'] === $gespeichert['reference'] && $start['affiliate']['foreign_transaction_id'] === $gespeichert['reference'], 'Referenz an SumUp nicht neutral');
$anSumup = json_encode($start, JSON_UNESCAPED_UNICODE);
foreach (['Erika', 'Venenblut', 'Ferritin', 'Eisen', 'GOÄ', '3742', 'Musterstraße'] as $wort) pruefe(!str_contains($anSumup, $wort), 'Medizinische oder persönliche Angabe an SumUp: ' . $wort);
abgelehnt(fn() => $app->receipt($besuch, $zahlung['id']), 'Beleg vor bestätigter Zahlung');

// Erfolg ohne Transaktions-ID gilt nicht; danach Rechnungsnummer und Zahlzeit von SumUp.
$netz->amTerminal('cl-1', 'successful');
$netz->ohneTransaktionsId = true;
pruefe($app->poll($besuch, $zahlung['id'])['payment_status'] === 'pending', 'Erfolg ohne Transaktions-ID angenommen');
$netz->ohneTransaktionsId = false;
$db->query('UPDATE payments SET checked_at=0 WHERE id=?', [$zahlung['id']]);
$zahlung = $app->poll($besuch, $zahlung['id']);
pruefe($zahlung['invoice_number'] === 'IGEL-' . substr($netz->zahlzeit, 0, 4) . '-0001', 'Rechnungsnummer nicht im erwarteten Format: ' . $zahlung['invoice_number']);
pruefe(zahlungZeile($app, $zahlung['id'])['transaction_id'] === 'tx-cl-1', 'SumUp-Transaktions-ID nicht gespeichert');
pruefe($zahlung['paid_at'] === strtotime('2026-10-05T08:15:00Z'), 'Zahlzeit von SumUp durch die Abrufzeit ersetzt');

// Eigener Beleg entsteht lokal (ohne SumUp), nur für den eigenen Besuch, und wird nur einmal gedruckt.
$aufrufe = count($netz->aufrufe);
pruefe(str_starts_with($app->receipt($besuch, $zahlung['id']), '%PDF-') && count($netz->aufrufe) === $aufrufe, 'Eigener Beleg braucht SumUp oder ist kein PDF');
abgelehnt(fn() => $app->receipt($fremd, $zahlung['id']), 'Rechnung eines anderen Besuchs lesbar');
$druck = ['payment_id' => $zahlung['id'], 'request_id' => App::id()];
$app->receiptPrint($besuch, $druck);
$app->receiptPrint($besuch, $druck);
pruefe($drucker->auftraege === 1 && count($netz->aufrufe) === $aufrufe, 'Bon doppelt gedruckt oder bei SumUp angefordert');

// Mit „SumUp-Originalbeleg anhängen“: gilt auch für schon gespeicherte Rechnungen; kein halber Bon bei Abruffehlern.
$link = 'https://receipts.sumup.com/beispiel-original';
$netz->belegLinks = [['rel' => 'receipt', 'href' => $link]];
$original = '<svg xmlns="http://www.w3.org/2000/svg" width="420" height="300"><rect width="420" height="300" fill="white"/>'
    . '<g font-family="sans-serif"><text x="16" y="44" font-size="24">BEISPIEL Originalbeleg</text><text x="16" y="100" font-size="30">16,50 EUR</text>'
    . '<text x="16" y="150" font-size="20">Karte **** 0000</text></g></svg>';
$netz->belege[$link] = [200, $original];
$mitOriginal = $werte;
$mitOriginal['practice']['append_sumup_receipt'] = true;
$appOriginal = new App(new Config($mitOriginal), $netz, null, $drucker);
pruefe(str_starts_with($appOriginal->receipt($besuch, $zahlung['id']), '%PDF-') && $netz->belegAbrufe === 1, 'Originalbeleg nicht im PDF');
$druck2 = ['payment_id' => $zahlung['id'], 'request_id' => App::id()];
$netz->belege[$link] = [503, ''];
abgelehnt(fn() => $appOriginal->receiptPrint($besuch, $druck2), 'Bon ohne Originalbeleg gedruckt');
pruefe($drucker->auftraege === 1 && !$db->one('SELECT * FROM receipt_prints WHERE request_id=?', [$druck2['request_id']]), 'Fehlgeschlagener Abruf hinterlässt einen Druckauftrag');
$netz->belege[$link] = [200, $original];
$appOriginal->receiptPrint($besuch, $druck2);
$abrufe = $netz->belegAbrufe;
$appOriginal->receiptPrint($besuch, $druck2);
pruefe($drucker->auftraege === 2 && $netz->belegAbrufe === $abrufe, 'Wiederholter Klick druckt erneut oder lädt den Originalbeleg erneut');
pruefe(zahlungZeile($app, $zahlung['id'])['invoice_json'] === $gespeichert['invoice_json'], 'Belegeinstellung verändert den Rechnungsstand');
$falsch = $werte;
$falsch['practice']['append_sumup_receipt'] = 'ja';
try {
    new Config($falsch);
    throw new LogicException('Text statt Ja/Nein für append_sumup_receipt angenommen');
} catch (RuntimeException $e) {
    pruefe(str_contains($e->getMessage(), 'practice.append_sumup_receipt'), 'Fehlermeldung nennt die Einstellung nicht: ' . $e->getMessage());
}

// Spätere Änderungen an Katalog oder Patient ändern die bezahlte Rechnung nicht; der Akteneintrag nennt die GOÄ-Angaben.
$app->saveService($fremd, ['id' => $blut, 'label' => 'Umbenannt', 'price' => '88,00', 'goae_code' => '250', 'factor' => '2,3']);
$db->query('UPDATE visits SET patient_name=? WHERE id=?', ['Anderer Name', $besuch['id']]);
pruefe(zahlungZeile($app, $zahlung['id'])['invoice_json'] === $gespeichert['invoice_json'], 'Rechnungsstand nach Katalogänderung verändert');
$app->document($besuch, $zahlung['id']);
$eintrag = json_decode((string)$db->one('SELECT resource_json FROM mock_records WHERE payment_id=?', [$zahlung['id']])['resource_json'], true)['valueString'];
foreach (['GOÄ 250, Faktor 1,8', 'Venenblut abnehmen', 'Rechnungsnummer: ' . $zahlung['invoice_number'], 'Leistungsdatum: 2026-10-02'] as $teil) {
    pruefe(str_contains($eintrag, $teil), 'Fehlt im Akteneintrag: ' . $teil);
}

// Begründung über dem Schwellenwert: je Fall eingegeben oder fest an der Leistung; der Faktor ändert den Festpreis nicht.
$app->saveService($fremd, ['label' => 'Ausführliche Beratung', 'price' => '31,00', 'goae_code' => '3', 'factor' => '3,2']);
$beratung = $id('Ausführliche Beratung');
$fall = ['request_id' => App::id(), 'services' => [$beratung], 'manual_amount' => ''];
abgelehnt(fn() => $app->start($fremd, $fall), 'Faktor über dem Schwellenwert ohne Begründung');
abgelehnt(fn() => $app->saveService($fremd, ['label' => 'Laborfaktor zu hoch', 'price' => '3', 'goae_code' => '3742', 'factor' => '1,8', 'fee_type' => 'lab']),
    'Laborfaktor über dem Höchstsatz angenommen');
[$dritter] = besuchOeffnen($app, 'rechnung-3');
$app->saveService($dritter, ['label' => 'Gesundheitsuntersuchung erweitert', 'price' => '42,00', 'goae_code' => '8', 'factor' => '2,6',
    'default_reason' => 'Erhöhter Zeitaufwand bei mehreren Vorbefunden']);
pruefe($db->one('SELECT default_reason FROM services WHERE label=?', ['Gesundheitsuntersuchung erweitert'])['default_reason'] === 'Erhöhter Zeitaufwand bei mehreren Vorbefunden', 'Feste Begründung nicht gespeichert');
$mitFester = $app->start($dritter, ['request_id' => App::id(), 'services' => [$id('Gesundheitsuntersuchung erweitert')], 'manual_amount' => '']);
pruefe(str_contains((string)zahlungZeile($app, $mitFester['id'])['invoice_json'], 'Erhöhter Zeitaufwand'), 'Feste Begründung fehlt auf der Rechnung');
$db->query("UPDATE payments SET payment_status='cancelled' WHERE id=?", [$mitFester['id']]);   // Terminal wieder frei
$fall['reasons'] = [$beratung => 'Besonders schwierige Abwägung im Einzelfall'];
$begruendet = $app->start($fremd, $fall);
pruefe($begruendet['amount_cents'] === 3100, 'Faktor vervielfacht den Festpreis');
pruefe(str_contains((string)zahlungZeile($app, $begruendet['id'])['invoice_json'], 'Besonders schwierige Abwägung'), 'Begründung fehlt im Rechnungsstand');
abgelehnt(fn() => $app->receipt($fremd, $begruendet['id']), 'Beleg einer unbezahlten Rechnung');

// Anschrift aus T2med: als alt markierte Anschrift wird übergangen.
$fhirWerte = $werte;
$fhirWerte['fhir'] = ['mode' => 'live', 'base_url' => 'https://t2med.example.org/r4', 'launch_urls' => ['https://t2med.example.org/r4'], 'api_key' => 'fhir-test', 'entry_code' => 'ZAHLUNG'];
$netz->patient = ['resourceType' => 'Patient', 'id' => 'pat-42', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']],
    'address' => [['use' => 'old', 'line' => ['Früherer Weg 9'], 'postalCode' => '54321', 'city' => 'Altstadt'],
        ['use' => 'home', 'line' => ['Neue Straße 4'], 'postalCode' => '12345', 'city' => 'Musterstadt']]];
pruefe((new FhirClient(new Config($fhirWerte), $netz))->patient('kontext-x', 'zugang-x')['address'] === ['Neue Straße 4', '12345 Musterstadt'], 'Alte Anschrift aus T2med übernommen');

// Beleg als Bild: eigene Zahlungsbestätigung oder (mit Original) „Vielen Dank.“ und darunter der SumUp-Beleg; Bon ohne Zwischenschnitt.
$rechnung['number'] = $zahlung['invoice_number'];
$rechnung['issued_date'] = '2026-10-05';
$bezahlt = ['status' => 'successful', 'paid_date' => '05.10.2026 10:15', 'reference' => $gespeichert['reference'], 'transaction_id' => 'tx-cl-1', 'mock' => true];
$einfach = InvoiceReceipt::source($rechnung, $bezahlt);
pruefe(str_contains($einfach, 'ZAHLUNGSBESTÄTIGUNG'), 'Eigene Zahlungsbestätigung fehlt');
$zusammen = InvoiceReceipt::source($rechnung, $bezahlt, $original);
pruefe(!str_contains($zusammen, 'ZAHLUNGSBESTÄTIGUNG') && !str_contains($zusammen, 'Bezahlt per Karte') && substr_count($zusammen, 'Vielen Dank.') === 1, 'Zahlungsbestätigung nicht durch den Originalbeleg ersetzt');
$originalPng = ReceiptPdf::raster($original, 420);
pruefe(str_contains($zusammen, base64_encode($originalPng)) && strpos($zusammen, 'Vielen Dank.') < strpos($zusammen, '<image'), 'Originalbeleg fehlt oder steht vor „Vielen Dank.“');
pruefe(str_contains(InvoiceReceipt::source($rechnung, $bezahlt, $originalPng), '<image'), 'Originalbeleg als PNG nicht unterstützt');
$bonBild = ReceiptPdf::raster($zusammen, 420);
foreach ([true => "\x1d\x56\x42\x00", false => "\x1b\x64\x03"] as $schnitt => $schluss) {
    $daten = ReceiptPrinter::escpos($bonBild, (bool)$schnitt);
    $rest = (string)preg_replace('/^\x1b\x40/', '', $daten);
    // Nach jedem Grafikblock folgt sein Druckbefehl; dazwischen darf nichts anderes (z. B. ein Schnitt) stehen.
    while (str_starts_with($rest, "\x1d\x28\x4c") && substr($rest, 5, 2) === "\x30\x70") {
        $rest = substr($rest, 5 + unpack('v', substr($rest, 3, 2))[1]);
        pruefe(str_starts_with($rest, "\x1d\x28\x4c\x02\x00\x30\x32"), 'Druckbefehl nach einem Grafikblock fehlt');
        $rest = substr($rest, 7);
    }
    pruefe($rest === $schluss, 'Schnitt zwischen Rechnung und Originalbeleg oder falscher Abschluss');
}

// Lange Texte mit Umlauten und Sonderzeichen: kein eingeschleustes SVG, sinnvolle Bonlänge.
$rechnung['items'][0]['label'] = 'Leistung mit überlangemzusammengesetztemWortÄÖÜßohneLeerzeichenundnochmehr <script>x()</script> & "Anführung"';
$rechnung['items'][0]['reason'] = str_repeat('Ausführliche, fallbezogene Begründung mit Umlauten (äöü). ', 6);
$lang = InvoiceReceipt::source($rechnung, $bezahlt);
pruefe(!str_contains($lang, '<script>') && str_contains($lang, '&lt;script&gt;'), 'Sonderzeichen nicht maskiert');
$bild = ReceiptPdf::raster($lang, 420);
[$breite, $hoehe] = getimagesizefromstring($bild);
pruefe($breite === 420 && $hoehe > 700 && $hoehe < 12000, "Bon-Abmessungen unplausibel: $breite × $hoehe");
pruefe(str_starts_with(ReceiptPrinter::escpos($bild, true), "\x1b\x40"), 'Langer Bon nicht druckbar');
$bezahlt['status'] = 'pending';
abgelehnt(fn() => InvoiceReceipt::source($rechnung, $bezahlt), 'Unbestätigte Zahlung als bezahlt dargestellt');

// Freie Kartenzahlung ohne Patientenakte: Weder Leistung noch Betreff gehen an SumUp, in der Kasse stehen sie weiter.
$ordnerFrei = testordner('frei');
$netzFrei = new NetzNachbau();
$frei = new App(new Config(testwerte($ordnerFrei, ['sumup' => sumupLive(), 'practice' => $praxis])), $netzFrei);
$frei->db->migrate();
$freiZahlung = static function (callable $start) use ($frei): array { $start(); return $frei->db->one('SELECT * FROM payments ORDER BY rowid DESC LIMIT 1'); };
$betreff = $freiZahlung(static fn() => $frei->manualStart(['label' => 'Beratung Schwangerschaft', 'amount' => '20,00', 'request_id' => App::id()]));
$frei->db->query("UPDATE payments SET payment_status='failed'");      // Terminal wieder frei
$freiBesuch = $frei->db->one('SELECT * FROM visits ORDER BY rowid DESC LIMIT 1');
$frei->saveService($freiBesuch, ['label' => 'HIV-Test', 'price' => '15,00']);
$leistungFrei = $freiZahlung(static fn() => $frei->start($freiBesuch, ['services' => $frei->db->query('SELECT id FROM services')->fetchAll(PDO::FETCH_COLUMN), 'request_id' => App::id(), 'method' => 'card']));
pruefe(count($netzFrei->kassen) === 2 && $betreff['id'] !== $leistungFrei['id'], 'Freie Kartenzahlungen nicht gestartet');
foreach ([[$betreff, 'Schwangerschaft', 'cl-1'], [$leistungFrei, 'HIV', 'cl-2']] as [$zeile, $wort, $client]) {
    $start = $netzFrei->kassen[$client]['start'];
    pruefe($start['description'] === $zeile['reference'] && !str_contains(json_encode($netzFrei->aufrufe, JSON_UNESCAPED_UNICODE), $wort) && str_contains($zeile['services_json'], $wort), 'Freie Zahlung an SumUp nicht neutral: ' . $wort);
}

$beispiele = (string)getenv('KS_BELEG_BEISPIELE');
if ($beispiele !== '' && is_dir($beispiele)) {
    $bezahlt['status'] = 'successful';
    foreach (['beleg-einfach' => $einfach, 'beleg-mit-original' => $zusammen, 'beleg-lang' => $lang] as $name => $svg) file_put_contents("$beispiele/$name.pdf", ReceiptPdf::convert($svg));
}
echo "OK: Übernahme alter Daten, GOÄ-Festpreise, Kombinationen ohne Doppelposition, Begründungen, neutrale SumUp-Daten, fester Rechnungsstand, Rechnungsnummer und Zahlzeit, Akteneintrag, T2med-Anschrift, PDF und Bon mit und ohne Originalbeleg.\n";
