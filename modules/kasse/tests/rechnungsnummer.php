<?php
declare(strict_types=1);
// Eigene Rechnung (IGeL): Nummer und Datum stehen fest, sobald sie ausgestellt ist (Überweisung schon beim Anlegen), wandern beim Wechsel der Zahlart mit,
// verschwinden nie still (sonst Storno mit eigener Nummer) und überstehen Jahreswechsel, zwei PCs und Doppelklicks. Dazu das Storno auf allen Wegen. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/lib.php';
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Bank, Config, TransportError, Vorgaenge};

const FHIR = 'https://t2med.test/aps/fhir/api/r4';
function werte(string $ordner, bool $echt = false, array $mehr = []): array {
    return $mehr + testwerte($ordner, ['practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'],
        'bank' => ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => 'BYLADEM1001', 'purpose' => 'Rechnung {nummer}'],
        'invoice_inbox' => ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14],
        'printing' => ['enabled' => true, 'share' => '//druckserver.example.org/Bon', 'width_dots' => 420, 'cut' => true],
        'sumup' => $echt ? sumupLive() : ['mode' => 'mock'],
        'fhir' => $echt ? ['mode' => 'live', 'base_url' => FHIR, 'launch_urls' => [FHIR], 'api_key' => 'f', 'entry_code' => 'ZAHLUNG', 'ca_file' => ''] : ['mode' => 'mock', 'entry_code' => 'ZAHLUNG']]);
}
// Zweiter PC: legt in einem eigenen Prozess Rechnungen im selben Datenordner an (siehe unten).
if (($argv[1] ?? '') === 'pc') {
    $GLOBALS['ks_testordner'] = [];
    $app = new App(new Config(werte($argv[2])));
    for ($i = 0; $i < 8; $i++) {
        [$v] = besuchOeffnen($app, 'ctx-' . bin2hex(random_bytes(4)));
        for ($n = 0; ; $n++) {
            try { $app->start($v, ['manual_amount' => '10,00', 'request_id' => App::id(), 'method' => $i % 2 ? 'cash' : 'transfer']); break; }
            catch (PraxisherzKasse\Problem $p) { if ($p->http !== 409 || $n > 400) throw $p; usleep(5000); }   // Sperre des anderen PCs: noch einmal klicken
        }
    }
    exit(0);
}
$kasse = static function (array $werte, ?PraxisherzKasse\HttpClient $netz = null, ?DruckerNachbau $drucker = null): App { $a = new App(new Config($werte), $netz ?? new NetzNachbau(), null, $drucker); $a->db->migrate(); return $a; };
$beginn = static fn(App $a, array $v, string $art, string $betrag = '15,00', array $mehr = []): array => $a->start($v, ['manual_amount' => $betrag, 'manual_label' => 'Attest', 'request_id' => App::id(), 'method' => $art] + $mehr);
$wechsel = static fn(App $a, array $v, array $p, string $art): array => $a->switchMethod($v, ['payment_id' => $p['id'], 'request_id' => App::id(), 'method' => $art]);
$bezahlt = static function (App $a, array $v, array $p, string $stand): array { $a->mock($v, ['payment_id' => $p['id'], 'status' => $stand]); return $a->poll($v, $p['id']); };
$text = static fn(string $svg): string => html_entity_decode(strip_tags(str_replace('</text>', "\n", $svg)), ENT_XML1, 'UTF-8');
$quelle = static fn(App $a, string $id): string => $text((new ReflectionMethod($a, 'receiptSource'))->invoke($a, zahlungZeile($a, $id)));
/** Jede vergebene Nummer gehört genau zu der Rechnung, die sie trägt; je Kreis lückenlos ab 1; jede offene, bezahlte oder stornierte eigene Rechnung hat eine. */
$lueckenlos = static function (App $a, string $wo): void {
    foreach (['igel', 'storno'] as $art) {
        $kreise = [];
        foreach ($a->db->query('SELECT * FROM doc_numbers WHERE kind=?', [$art])->fetchAll() as $d) {
            preg_match('/^(.*-)(\d+)$/', $d['number'], $m); $kreise[$m[1]][] = (int)$m[2];
            $traeger = $a->db->query($art === 'igel' ? 'SELECT id FROM payments WHERE doc_number=?' : 'SELECT payment_id FROM stornos WHERE number=?', [$d['number']])->fetchAll(PDO::FETCH_COLUMN);
            pruefe($traeger === [$d['payment_id']], "$wo: {$d['number']} gehört zu " . json_encode($traeger));
        }
        foreach ($kreise as $kreis => $z) { sort($z); pruefe($z === range(1, count($z)), "$wo: Lücke im Kreis $kreis " . json_encode($z)); }
    }
    pruefe((int)$a->db->query("SELECT COUNT(*) FROM payments WHERE doc_number<>'' AND NOT (payment_status IN ('successful','transfer_open') OR storno_at IS NOT NULL)")->fetchColumn() === 0, "$wo: Nummer an einer beendeten Zahlung ohne Storno");
    pruefe((int)$a->db->query("SELECT COUNT(*) FROM payments WHERE doc_number='' AND invoice_json IS NOT NULL AND payment_status IN ('successful','transfer_open')")->fetchColumn() === 0, "$wo: ausgestellte Rechnung ohne Nummer");
};
$jahr = date('Y');

// ---- Über den Jahreswechsel: ausgestellt am 30.12., Geld am 5. Januar -------------------------------------------------------------------------------
$app = $kasse(werte(testordner('nummer'), false, ['buchhaltung' => ['datev' => true, 'berater' => '1234567', 'mandant' => '10001', 'kontenrahmen' => 'skr03']]));
$app->zeit = strtotime('2025-12-30 10:00');
[$v, $browser] = besuchOeffnen($app, 'ctx-a');
$t = $beginn($app, $v, 'transfer');
pruefe($t['payment_status'] === 'transfer_open' && $t['invoice_number'] === 'TEST-IGEL-2025-0001' && $t['invoice_date'] === '2025-12-30' && $t['transfer']['purpose'] === 'Rechnung TEST-IGEL-2025-0001', 'Nummer beim Ausstellen: ' . json_encode($t));
$beleg = $quelle($app, $t['id']);
pruefe(str_contains($beleg, "Rechnungsnummer:\nTEST-IGEL-2025-0001\nRechnungsdatum:\n30.12.2025") && str_contains($beleg, 'Attest') && str_contains($beleg, 'NOCH ZU BEZAHLEN') && str_contains($beleg, 'DE02 1203') && !str_contains($beleg, 'ZAHLUNGSBESTÄTIGUNG'), 'Rechnung mit Kontodaten: ' . $beleg);
pruefe(str_starts_with($app->receipt($v, $t['id']), '%PDF'), 'PDF der offenen Rechnung');
$app->zeit = strtotime('2026-01-07 09:00');
pruefe(str_contains(abgelehnt(fn() => $app->geldeingang($t['id'], '2025-12-29', 'anna'), 'vor der Rechnung')->getMessage(), '30.12.2025'), 'Eingang vor der Rechnung');
$app->geldeingang($t['id'], '2026-01-05', 'anna');
$z = zahlungZeile($app, $t['id']);
pruefe($z['doc_number'] === 'TEST-IGEL-2025-0001' && date('Y-m-d', (int)$z['issued_at']) === '2025-12-30' && date('Y-m-d', (int)$z['paid_at']) === '2026-01-05', 'Nummer und Datum bleiben: ' . json_encode($z));
$beleg = $quelle($app, $t['id']);
pruefe(str_contains($beleg, "Rechnungsdatum:\n30.12.2025") && str_contains($beleg, "erhalten\n05.01.2026"), 'Beleg nach dem Eingang: ' . $beleg);
$posten = $app->buchhaltung()->einzeln('z:' . $t['id']);
pruefe($posten['nummer'] === 'TEST-IGEL-2025-0001' && $posten['datum'] === '2026-01-05' && $posten['monat'] === '2026-01', 'gebucht am Tag des Eingangs mit der alten Nummer');
$datev = (string)$app->buchhaltung()->stapel($app->buchhaltung()->stapelErzeugen('2026-01', 'auto', $app->zeit)['id'])['csv'];
pruefe(str_contains($datev, ';0501;"TEST-IGEL-2025-0001"'), 'DATEV: Beleg vom 5.1. mit der Nummer aus dem alten Jahr: ' . $datev);
$zeile = (new Vorgaenge($app->db, $app->config))->list('tag', '2026-01-05')['items'][0];
pruefe($zeile['number'] === 'TEST-IGEL-2025-0001' && $zeile['rechnung_am'] === '2025-12-30' && $zeile['date'] === '2026-01-05', 'Vorgänge: ' . json_encode($zeile));
$akte = json_decode($app->db->one('SELECT resource_json FROM mock_records')['resource_json'], true)['valueString'];
pruefe(str_contains($akte, 'Rechnungsnummer: TEST-IGEL-2025-0001'), 'Akte: ' . $akte);
[$v2] = besuchOeffnen($app, 'ctx-b');
pruefe($beginn($app, $v2, 'cash')['invoice_number'] === 'TEST-IGEL-2026-0001', 'neues Jahr zählt neu');
$s = $app->storno($t['id'], 'Versehen', 'anna');
pruefe($s['number'] === 'TEST-STORNO-2026-0001' && $s['original_number'] === 'TEST-IGEL-2025-0001' && $s['akte'] === 'test', 'Storno im neuen Jahr: ' . json_encode($s));
pruefe(str_contains($text((new ReflectionMethod($app, 'stornoQuelle'))->invoke($app, $s['id'])), "TEST-IGEL-2025-0001\nvom 30.12.2025"), 'Stornorechnung nennt Nummer und Datum der Rechnung');
$lueckenlos($app, 'Jahreswechsel');

// ---- Wechsel der Zahlart: Karte erfolglos (Nummer bleibt an der offenen Rechnung), dann bezahlt ------------------------------------------------------
$app = $kasse(werte(testordner('wechsel')));
[$v, $browser] = besuchOeffnen($app, 'ctx-c');
$karte = $bezahlt($app, $v, $beginn($app, $v, 'card'), 'failed');
pruefe($karte['invoice_number'] === null && zeilen($app, 'doc_numbers') === 0, 'abgelehnte Karte verbraucht keine Nummer');
$app->discard($v, $karte['id']);
$schluessel = App::id();
$t = $app->start($v, $anfrage = ['manual_amount' => '15,00', 'manual_label' => 'Attest', 'request_id' => $schluessel, 'method' => 'transfer']);
pruefe($app->start($v, $anfrage)['id'] === $t['id'] && zeilen($app, 'doc_numbers') === 1, 'Doppelklick');
$n1 = $t['invoice_number'];
$karte = $wechsel($app, $v, $t, 'card');
pruefe($karte['payment_status'] === 'pending' && $karte['offene_rechnung'] === $n1 && zahlungZeile($app, $t['id'])['payment_status'] === 'transfer_open', 'während der Karte bleibt die Rechnung offen: ' . json_encode($karte));
pruefe(abgelehnt(fn() => $app->geldeingang($t['id'], '', 'ben'), 'Eingang während der Karte')->http === 409 && abgelehnt(fn() => $app->confirmTransfer($v, $t['id']), 'Bestätigen während der Karte')->http === 409, 'Karte läuft');
$karte = $bezahlt($app, $v, $karte, 'failed');
pruefe($karte['offene_rechnung'] === $n1 && $karte['discardable'], 'erfolglos: Rechnung weiter offen');
$app->discard($v, $karte['id']);
$jetzt = $app->state($v, $browser)['payment'];
pruefe($jetzt['id'] === $t['id'] && $jetzt['payment_status'] === 'transfer_open' && $jetzt['invoice_number'] === $n1, 'zurück zur Überweisung: ' . json_encode($jetzt));
$karte = $bezahlt($app, $v, $wechsel($app, $v, $t, 'card'), 'successful');
$alt = zahlungZeile($app, $t['id']);
pruefe($karte['invoice_number'] === $n1 && $alt['payment_status'] === 'cancelled' && $alt['doc_number'] === '' && $alt['storno_at'] === null && zeilen($app, 'doc_numbers') === 1 && zeilen($app, 'stornos') === 0, 'Karte übernimmt die Nummer: ' . json_encode($karte));
pruefe(abgelehnt(fn() => $app->geldeingang($t['id'], '', 'ben'), 'Eingang der ersetzten Überweisung')->http === 409 && abgelehnt(fn() => $app->storno($t['id'], ''), 'Storno der ersetzten Überweisung')->http === 409, 'ersetzte Überweisung ist erledigt');
$lueckenlos($app, 'Karte');
// Bar und wieder Überweisung: immer dieselbe Nummer, dasselbe Datum, auch über Mitternacht; mit erneuter Auswahl (gleicher Inhalt) ebenso.
$app->zeit = strtotime('yesterday 23:58');
[$v] = besuchOeffnen($app, 'ctx-d');
$t = $beginn($app, $v, 'transfer', '20,00', ['service_date' => date('Y-m-d', $app->zeit)]);
$app->zeit = strtotime('today 00:03');
$t2 = $wechsel($app, $v, $t, 'transfer');
$bar = $beginn($app, $v, 'cash', '20,00', ['service_date' => date('Y-m-d', strtotime('yesterday'))]);
pruefe($t2['invoice_number'] === $t['invoice_number'] && $bar['invoice_number'] === $t['invoice_number'] && $bar['invoice_date'] === date('Y-m-d', strtotime('yesterday')) && zeilen($app, 'stornos') === 0, 'gleiche Rechnung behält Nummer und Datum: ' . json_encode($bar));
pruefe(array_column($app->processed(7), 'number', 'id')[$bar['id']] === $t['invoice_number'], 'Startseite');
$app->zeit = null;
$lueckenlos($app, 'Bar');

// ---- Geänderter Betrag: alte Rechnung bekommt einen Storno, die neue eine neue Nummer ----------------------------------------------------------------
[$v, $browser] = besuchOeffnen($app, 'ctx-e');
$t = $beginn($app, $v, 'transfer', '30,00');
$karte = $bezahlt($app, $v, $beginn($app, $v, 'card', '35,00'), 'failed');
pruefe(zahlungZeile($app, $t['id'])['payment_status'] === 'transfer_open' && zeilen($app, 'stornos') === 0, 'erfolglose Karte über anderen Betrag ändert nichts an der offenen Rechnung');
$neu = $wechsel($app, $v, $karte, 'cash');
$s = $app->db->one('SELECT * FROM stornos WHERE payment_id=?', [$t['id']]);
pruefe($neu['invoice_number'] !== $t['invoice_number'] && $neu['amount_cents'] === 3500 && $s['original_number'] === $t['invoice_number'] && (int)$s['amount_cents'] === 3000 && $s['note'] === 'Ersetzt durch Rechnung ' . $neu['invoice_number'], 'Storno der ersetzten Rechnung: ' . json_encode($s));
pruefe($app->buchhaltung()->einzeln('z:' . $t['id']) === null && !array_filter($app->buchhaltung()->liste(0, time() + 1), static fn($p) => $p['payment_id'] === $t['id']), 'nie bezahlte Rechnung wird nicht gebucht');
$beleg = $quelle($app, $t['id']);
pruefe(str_contains($beleg, "STORNIERT\n") && str_contains($beleg, $s['number']) && !str_contains($beleg, 'IBAN') && str_starts_with($app->processedPdf($t['id']), '%PDF'), 'stornierte Rechnung bleibt abrufbar, ohne Kontodaten');
$lueckenlos($app, 'anderer Betrag');

// ---- „Rechnung stornieren“ an der offenen Überweisung (früher „abbrechen“): Storno statt stillem Ende, danach neue Nummer ----------------------------
[$v, $browser] = besuchOeffnen($app, 'ctx-f');
$t = $beginn($app, $v, 'transfer');
$ab = $app->cancel($v, $t['id'], 'falsche Leistung');
pruefe($ab['payment_status'] === 'cancelled' && $ab['storno']['number'] !== '' && $ab['invoice_number'] === $t['invoice_number'] && !$ab['discardable'], 'Abbruch: ' . json_encode($ab));
pruefe(abgelehnt(fn() => $app->discard($v, $t['id']), 'verwerfen')->http === 409 && $app->db->one('SELECT note FROM stornos WHERE payment_id=?', [$t['id']])['note'] === 'falsche Leistung', 'mit Nummer nie verworfen');
$neu = $wechsel($app, $v, $ab, 'transfer');
pruefe($neu['invoice_number'] !== $t['invoice_number'], 'nach dem Storno eine neue Nummer');
$lueckenlos($app, 'abgebrochen');

// ---- T2med-Rechnung im selben Besuch: die eigene offene Rechnung bleibt offen und lässt sich weiter bezahlen ------------------------------------------
$besuch = $app->db->one('SELECT * FROM visits WHERE id=?', [$v['id']]);
$rid = App::id();
$app->db->query('INSERT INTO invoice_inbox (id, invoice_number, invoice_date, amount_cents, patient_name, patient_birthdate, received_at) VALUES (?,?,?,?,?,?,?)', [$rid, 'RE-5', date('Y-m-d'), 4200, $besuch['patient_name'], $besuch['patient_birthdate'], time()]);
$r = $app->startInvoice($v, ['invoice_id' => $rid, 'request_id' => App::id(), 'method' => 'cash']);
$z = zahlungZeile($app, $neu['id']);
pruefe($r['payment_status'] === 'successful' && $z['payment_status'] === 'transfer_open' && $z['visit_id'] !== $v['id'] && $z['doc_number'] === $neu['invoice_number'], 'eigene Rechnung bleibt offen: ' . json_encode($z));
$app->geldeingang($neu['id'], '', 'anna');
pruefe(zahlungZeile($app, $neu['id'])['payment_status'] === 'successful' && $app->db->one('SELECT patient_name FROM visits WHERE id=?', [$z['visit_id']])['patient_name'] === $besuch['patient_name'], 'und lässt sich bezahlen');
$app->storno($r['id'], '');
pruefe($app->db->one('SELECT original_number FROM stornos WHERE payment_id=?', [$r['id']])['original_number'] === 'RE-5' && in_array($rid, array_column($app->openInbox(), 'id'), true), 'T2med-Rechnung nach dem Storno wieder offen');
$lueckenlos($app, 'T2med daneben');

// ---- Zwei PCs gleichzeitig: keine Nummer doppelt, keine fehlt --------------------------------------------------------------------------------------
$ordner = (string)$app->config->get('app', 'state_dir'); $vorher = zeilen($app, 'doc_numbers'); $pcs = [];
foreach ([1, 2] as $_) $pcs[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'pc', $ordner], [1 => ['file', '/dev/null', 'w'], 2 => STDERR], $rohre);
foreach ($pcs as $pc) pruefe(proc_close($pc) === 0, 'zweiter PC gescheitert');
pruefe(zeilen($app, 'doc_numbers') === $vorher + 16, 'zwei PCs: ' . (zeilen($app, 'doc_numbers') - $vorher) . ' Nummern');
$lueckenlos($app, 'zwei PCs');
// Storno, Geldeingang und Wechsel an derselben Rechnung schließen sich aus.
[$v] = besuchOeffnen($app, 'ctx-g'); $t = $beginn($app, $v, 'transfer');
$app->db->locked('payment-' . $t['id'], function () use ($app, $t, $v, $wechsel): void {
    foreach ([fn() => $app->storno($t['id'], ''), fn() => $app->geldeingang($t['id'], '', 'ben'), fn() => $wechsel($app, $v, $t, 'cash')] as $f) pruefe(abgelehnt($f, 'gleichzeitig')->http === 409, 'gleichzeitig');
});

// ---- Storno einer eigenen Rechnung auf jedem Weg: Karte, Bar, Überweisung offen und bezahlt, freie Eingabe; Beleg, Bondruck, Listen ----------------------
$werte = werte(testordner('storno')); $drucker = new DruckerNachbau(new Config($werte)); $app = $kasse($werte, null, $drucker);
$frei = static function () use ($app): array { parse_str((string)parse_url($app->manualOpen()['url'], PHP_URL_FRAGMENT), $f); $x = $app->exchange($f['launch'], null); $b = $app->browser($x['cookie']); return [$app->visit($b, $x['visit_id']), $b]; };
foreach (['card', 'cash', 'transfer', 'eingang'] as $art) foreach ([false, true] as $manuell) {
    [$v, $browser] = $manuell ? $frei() : besuchOeffnen($app, 'ctx-' . bin2hex(random_bytes(4)));
    $p = $beginn($app, $v, $art === 'eingang' ? 'transfer' : $art, '12,00', $manuell ? ['patient_name' => 'Erika Beispiel'] : []);
    if ($art === 'card') $p = $bezahlt($app, $v, $p, 'successful');
    if ($art === 'eingang') $p = $app->confirmTransfer($v, $p['id']);
    $wo = $art . ($manuell ? ', freie Eingabe' : '');
    $liste = static fn(): array => array_column((new Vorgaenge($app->db, $app->config))->list('tag', date('Y-m-d'))['items'], null, 'id')[$p['id']];
    pruefe($liste()['can_storno'] && $liste()['storno_id'] === '', "$wo: Knopf in den Vorgängen");
    $s = $app->storno($p['id'], 'Grund ä', 'anna');
    pruefe($s['akte'] === '' && !$s['hinweis'] && $s['original_number'] === $p['invoice_number'], "$wo: " . json_encode($s));
    pruefe(abgelehnt(fn() => $app->storno($p['id'], ''), 'zweites Storno')->getMessage() === 'Diese Rechnung ist schon storniert.', "$wo: zweimal");
    $st = $app->state($v, $browser)['payment'];
    pruefe($st['storno'] === ['id' => $s['id'], 'number' => $s['number']] && abgelehnt(fn() => $app->document($v, $p['id']), 'Akte')->http === 409, "$wo: Kassenansicht " . json_encode($st));
    pruefe($liste()['storno_id'] === $s['id'] && $liste()['status'] === 'storniert' && !$liste()['can_storno'] && $liste()['pdf'], "$wo: Vorgänge danach");
    $start = array_column($app->processed(7), null, 'id')[$p['id']];
    pruefe($start['storno']['id'] === $s['id'] && $start['bezahlt'] === ($art !== 'transfer'), "$wo: Startseite " . json_encode($start));
    pruefe($beginn($app, $v, 'cash', '12,00')['invoice_number'] !== $p['invoice_number'], "$wo: neu kassieren mit neuer Nummer");
}
// Storno wegen falschen Namens (freie Eingabe): neu kassiert wird auf den richtigen, die stornierte Rechnung behält ihren
[$v, $browser] = $frei();
$falsch = $beginn($app, $v, 'cash', '18,00', ['patient_name' => 'Erika Beispeil', 'patient_birthdate' => '1980-02-03']);
$app->storno($falsch['id'], 'falscher Name');
$richtig = $beginn($app, $v, 'transfer', '18,00', ['patient_name' => 'Erika Beispiel', 'patient_birthdate' => '1980-02-03']);
$namen = array_column((new Vorgaenge($app->db, $app->config))->list('tag', date('Y-m-d'))['items'], 'patient', 'id');
pruefe($namen[$falsch['id']] === 'Erika Beispeil' && $namen[$richtig['id']] === 'Erika Beispiel' && str_contains($quelle($app, $richtig['id']), 'Erika Beispiel') && str_contains($quelle($app, $falsch['id']), 'Erika Beispeil')
    && $app->state($v, $browser)['payment']['id'] === $richtig['id'], 'richtiger Name nach dem Storno: ' . json_encode($namen));
pruefe(str_contains(abgelehnt(fn() => $beginn($app, $v, 'cash', '18,00', ['patient_name' => 'Max Mustermann']), 'anderer Patient bei offener Rechnung')->getMessage(), 'Erika Beispiel') && zahlungZeile($app, $richtig['id'])['storno_at'] === null, 'offene Rechnung gehört ihrem Patienten');
$app->stornoPdf($s['id']);
$druck = ['request_id' => App::id()];
pruefe($app->stornoPrint($s['id'], $druck)['status'] === 'simulated' && $app->stornoPrint($s['id'], $druck)['status'] === 'simulated' && zeilen($app, 'receipt_prints') === 1, 'Bondruck je Auftrag einmal');
pruefe(abgelehnt(fn() => $app->stornoPrint(App::id(), $druck), 'fremde Kennung')->http === 404, 'Bondruck unbekannt');
$lueckenlos($app, 'Storno');
$protokoll = (string)file_get_contents((new PraxisherzKasse\AuditLog((string)$app->config->get('app', 'state_dir')))->path());
pruefe(str_contains($protokoll, 'storno anna ') && !str_contains($protokoll, 'Beispiel'), 'Protokoll mit Anmeldename, ohne Patient');
// Offene Überweisung nach sechs Wochen: weiter auf der Startseite, nach dem Storno noch sieben Tage mit Stornorechnung
$app->zeit = strtotime('-42 days'); [$v] = besuchOeffnen($app, 'ctx-alt'); $t = $beginn($app, $v, 'transfer'); $app->zeit = null;
pruefe(array_column($app->processed(7), null, 'id')[$t['id']]['open_transfer'], 'alte offene Überweisung auf der Startseite');
$s = $app->storno($t['id'], '');
pruefe(array_column($app->processed(7), null, 'id')[$t['id']]['storno']['id'] === $s['id'], 'frisches Storno auf der Startseite');

// ---- Echter Betrieb: Eintrag „storniert“ in der T2med-Akte, sonst Hinweis ---------------------------------------------------------------------------------
suite(staff_server(['kassieren', 'storno']));
$netz = new NetzNachbau(); $app = $kasse(werte(testordner('akte'), true), $netz, $drucker);
$app->zugangOhneAkte = static fn() => null;
$netz->patient = ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'pat-7', 'name' => [['family' => 'Mustermann', 'given' => ['Max']]], 'birthDate' => '1975-01-02']]]];
$inAkte = static function () use ($app, $beginn): array { [$v] = besuchOeffnen($app, 'ctx-' . bin2hex(random_bytes(4)), 'token', FHIR); $p = $beginn($app, $v, 'cash'); $app->document($v, $p['id']); return [$v, $p]; };
[$v, $p] = $inAkte();
$app->zugangOhneAkte = static fn() => ['token' => 'zugang-1', 'lanr' => '123456789']; $app->kontextOhneAkte = static fn(array $zugang, array $patient): string => 'kx-1';
$s = $app->storno($p['id'], 'Versehen');
$eintrag = (string)($netz->letzterEintrag['valueString'] ?? '');
pruefe($s['akte'] === 'ok' && !$s['hinweis'] && str_contains($eintrag, $p['invoice_number'] . ' ist storniert') && str_contains($eintrag, $s['number']) && str_contains($eintrag, 'Grund: Versehen') && $netz->undokumentiert === [], 'Eintrag storniert: ' . json_encode([$s, $eintrag], JSON_UNESCAPED_UNICODE));
foreach (['ablehnen', 'verloren', 'zugang'] as $fall) {
    [$v, $p] = $inAkte();
    if ($fall === 'zugang') $app->zugangOhneAkte = static fn() => null; else $netz->akte = $fall;
    $s = $app->storno($p['id'], ''); $netz->akte = 'ok';
    pruefe($s['akte'] === 'hand' && $s['hinweis'] && zahlungZeile($app, $p['id'])['storno_at'] !== null && zeilen($app, 'stornos') > 0, "$fall: Storno gilt, Hinweis: " . json_encode($s, JSON_UNESCAPED_UNICODE));
    pruefe(array_column((new Vorgaenge($app->db, $app->config))->list('tag', date('Y-m-d'))['items'], null, 'id')[$p['id']]['storno_hand'], "$fall: Marke in den Vorgängen");
}
// Echte Karte: Nummer der offenen Rechnung erst mit dem bestätigten Umsatz, in der Buchhaltung (DATEV und Lexware Office) unter derselben Nummer
[$v] = besuchOeffnen($app, 'ctx-live', 'token', FHIR);
$t = $beginn($app, $v, 'transfer'); $k = $wechsel($app, $v, $t, 'card');
$netz->amTerminal(array_key_last($netz->kassen), 'successful');
$app->db->query('UPDATE payments SET checked_at=0 WHERE id=?', [$k['id']]);
$k = $app->poll($v, $k['id']);
pruefe($k['payment_status'] === 'successful' && $k['invoice_number'] === $t['invoice_number'] && str_starts_with($t['invoice_number'], "IGEL-$jahr-") && $app->buchhaltung()->einzeln('z:' . $k['id'])['nummer'] === $t['invoice_number'], 'echte Karte übernimmt die Nummer: ' . json_encode($k));
$lueckenlos($app, 'echter Betrieb');
// Karte kurz vor Mitternacht am 31.12., bestätigt erst am 1.1.: Rechnungsdatum und Nummernkreis gehören zusammen ins alte Jahr
[$v] = besuchOeffnen($app, 'ctx-silvester', 'token', FHIR);
$k = $beginn($app, $v, 'card');
$app->db->query("UPDATE payments SET payment_status='successful', paid_at=? WHERE id=?", [strtotime('2025-12-31 23:58'), $k['id']]);
$app->zeit = strtotime('2026-01-01 00:01'); (new ReflectionMethod($app, 'numberIssued'))->invoke($app, $k['id']); $app->zeit = null;
$z = zahlungZeile($app, $k['id']);
pruefe(str_starts_with($z['doc_number'], 'IGEL-2025-') && date('Y-m-d', (int)$z['issued_at']) === '2025-12-31', 'Karte an Silvester: ' . json_encode($z));
// Eine echte offene Rechnung wird im Testmodus weder bezahlt noch durch eine Testzahlung ersetzt oder storniert
[$v] = besuchOeffnen($app, 'ctx-modus', 'token', FHIR);
$t = $beginn($app, $v, 'transfer');
$test = $kasse(werte((string)$app->config->get('app', 'state_dir')));
pruefe(str_contains(abgelehnt(fn() => $wechsel($test, $v, $t, 'cash'), 'Wechsel im Testmodus')->getMessage(), 'Testmodus') && abgelehnt(fn() => $test->confirmTransfer($v, $t['id']), 'Eingang im Testmodus')->http === 409, 'echte Rechnung im Testmodus');
$probe = $beginn($test, $v, 'cash', '99,00');
$z = zahlungZeile($app, $t['id']);
pruefe(str_starts_with($probe['invoice_number'], 'TEST-') && $z['payment_status'] === 'transfer_open' && $z['doc_number'] === $t['invoice_number'], 'Testzahlung ändert die echte Rechnung: ' . json_encode($z));
// Rechnung aus dem Testmodus verbraucht im echten Betrieb keine echte Nummer, auch nicht beim Storno
$app->db->query("UPDATE payments SET invoice_json=json_set(invoice_json, '$.mock', json('true')) WHERE id=?", [$k['id']]);
pruefe(str_starts_with($app->storno($k['id'], '')['number'], 'TEST-STORNO-'), 'Testrechnung mit echter Stornonummer');

// ---- Verwendungszweck: nur Zeichen, die jede Bank weitergibt; die Nummer wird nie abgeschnitten --------------------------------------------------------
$bank = static fn(string $zweck): Bank => new Bank(new Config(['bank' => ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'purpose' => $zweck]] + werte(testordner('bank'))));
pruefe($bank('Rechnung {nummer} über {betrag}')->purpose('Müll_2026/0001', 1505) === 'Rechnung Muell-2026/0001 ueber 15,05 EUR', 'Zeichen: ' . $bank('Rechnung {nummer} über {betrag}')->purpose('Müll_2026/0001', 1505));
pruefe($bank(str_repeat('Lang ', 26) . '{nummer}')->purpose('IGEL-2026-0001', 100) === 'Rechnung IGEL-2026-0001', 'zu lange Vorlage');

// ---- Oberfläche und Schnittstelle: Storno in Kassenansicht, Startseite und Vorgängen; Recht und CSRF-Prüfung ----------------------------------------------
$datei = static fn(string $n): string => (string)file_get_contents(dirname(__DIR__) . '/' . $n);
foreach (['app', 'start', 'vorgaenge'] as $js) pruefe(str_contains($datei("public/assets/$js.js"), 'ksStornoFrage(') && str_contains($datei("public/assets/$js.js"), "api('storno'"), "$js.js: Storno mit Rückfrage");
foreach (['stornieren', 'storno-pdf', 'storno-druck', 'switch-card'] as $id) pruefe(str_contains($datei('seiten/index.php'), "['$id',") && str_contains($datei('public/assets/app.js'), "'$id'"), "Knopf $id");
foreach (['start', 'vorgaenge'] as $js) pruefe(preg_match("/api\\('storno', \\{.*offen: /", $datei("public/assets/$js.js")) === 1, "$js.js: sagt dem Server, was die Rückfrage nannte");
$api = $datei('seiten/api.php');
pruefe(preg_match("/\\\$app->storno\\(.+, Suite::can\\('storno'\\), .+=== true\\)/", $api) === 1 && str_contains($api, 'Zum Stornieren fehlt das Recht') && strpos($api, 'csrfGueltig(') < strpos($api, '$app->storno('), 'Recht (prüft App::storno in der Transaktion, siehe versand-warten.php) und CSRF');
echo "Kasse, Rechnungsnummer beim Ausstellen und Storno eigener Rechnungen: in Ordnung\n";
