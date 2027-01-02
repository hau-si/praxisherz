<?php
// Legt die Grundwerte für die Kasse-Vorschau an (erfundene Daten): php scripts/kasse-vorschau/init.php
require dirname(__DIR__, 2) . '/modules/kasse/src/bootstrap.php';
$daten = getenv('VORSCHAU_DATEN') ?: '/tmp/kasse-vorschau';
if (!is_dir($daten)) mkdir($daten, 0755, true);
$fristenOrdner = $daten; require dirname(__DIR__) . '/modul-vorschau/fristen.php';
\PraxisherzKasse\Suite::$data = $daten;
\PraxisherzKasse\Suite::$helper = dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
// VORSCHAU_VERSAND=1: Drucken und Verschicken an der Rechnung zeigen (Praxisdrucker, Letterxpress und E-Mail im Testmodus, erfundene Werte; für tests/browser).
$versand = (bool)getenv('VORSCHAU_VERSAND');
if ($versand) {
    if (!is_dir("$daten/verbindungen")) mkdir("$daten/verbindungen", 0755, true);
    file_put_contents("$daten/verbindungen/kasse.json", json_encode(['letterxpress' => ['username' => 'beispiel', 'api_key' => 'beispiel', 'modus' => 'test'],
        'mail' => ['host' => 'mail.example.org', 'port' => 587, 'sicherheit' => 'starttls', 'benutzer' => 'praxis', 'passwort' => 'beispiel', 'absender' => 'praxis@example.org']]));
    $_SERVER['PRAXISHERZ_DRUCKER'] = rawurlencode(json_encode(['buero' => 'Buero']));
}
require_once \PraxisherzKasse\Suite::$helper;
$_SERVER += ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_RECHTE' => '', 'PRAXISHERZ_CSRF' => 'x', 'PRAXISHERZ_PFAD' => '/kasse'];
if ($versand) \PraxisherzKasse\Suite::use(new \PraxisherzModul('kasse', $_SERVER, "$daten/verbindungen"), $daten);
\PraxisherzKasse\Suite::ensureGrundwerte();
ks_app()->db->migrate();   // im Betrieb legt das Installationsprogramm die Tabellen an
// Beispieldaten für die Bildschirmfotos: Leistungen und drei Rechnungen im Eingang (alles erfunden).
$app = ks_app(); $catalog = new \PraxisherzKasse\Catalog($app->db, $app->config);
if (!$app->db->one('SELECT 1 AS x FROM services LIMIT 1')) {
    foreach ([['Beratung, auch telefonisch', '10,72', '1'], ['Untersuchung, Organsystem', '21,45', '7'], ['Befundbericht, ausführlich', '17,43', '75'], ['Sehtest', '7,91', '1200'], ['Farbsinnprüfung', '8,18', '1228'], ['Hörprüfung', '10,19', '1400'], ['Attest', '15,00', '']] as [$label, $price, $code]) {
        $catalog->saveService(['label' => $label, 'price' => $price, 'goae_code' => $code, 'factor' => '2,3', 'fee_type' => 'standard']);
    }
}
if (!$app->db->one('SELECT 1 AS x FROM invoice_inbox LIMIT 1')) {
    \PraxisherzKasse\Settings::save($app->db, ks_base_config(), 'invoice_inbox', ['enabled' => true, 'max_age_days' => 14]);
    $now = time();
    foreach ([['IG2026-0003', 'Mustermann, Max', '1970-04-01', 7588, $now - 180, null, null], ['IG2026-0002', 'Musterfrau, Erika', '1975-06-12', 4250, $now - 7200, null, null],
              ['IG2026-0001', 'Beispiel, Hans', '1962-03-30', 3120, $now - 86400, $now - 80000, null], ['IG2025-0099', 'Probe, Lisa', '2001-11-05', 1863, $now - 172800, null, $now - 170000]] as [$n, $name, $birth, $cents, $at, $parked, $transfer]) {
        $app->db->query('INSERT INTO invoice_inbox (id, invoice_number, invoice_date, amount_cents, patient_name, patient_birthdate, received_at, parked_at, transfer_at) VALUES (?,?,?,?,?,?,?,?,?)', [bin2hex(random_bytes(16)), $n, date('Y-m-d', $at), $cents, $name, $birth, $at, $parked, $transfer]);
    }
}
// Bezahlte Vorgänge für die Liste „Vorgänge“ (Karte, bar, Überweisung offen; alles erfunden).
if (!$app->db->one("SELECT 1 AS x FROM payments LIMIT 1")) {
    $now = time();
    foreach ([['Probe, Klaus', '1985-02-14', 8400, 'successful', 'card', 'RE2026-0104', $now - 900], ['Test, Anja', '1979-09-03', 4250, 'successful', 'cash', 'RE2026-0103', $now - 5400],
              ['Versuch, Tom', '1968-12-20', 3120, 'transfer_open', 'transfer', 'RE2026-0102', $now - 7800], ['Probe, Lisa', '2001-11-05', 1500, 'successful', 'card', null, $now - 9000]] as $i => [$name, $birth, $cents, $st, $method, $nr, $at]) {
        $at = max($at, (int)strtotime('today') + 60 * (4 - $i));      // kurz nach Mitternacht: trotzdem heute, sonst fehlen sie in „Tag“ und montags in „Woche“
        $v = bin2hex(random_bytes(16));
        $app->db->query('INSERT INTO visits(id,context_id,patient_id,patient_name,patient_birthdate,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?)', [$v, 'vorschau-' . $i, 'p' . $i, $name, $birth, 'x', $at, $at + 3600]);
        $app->db->query('INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at,paid_at,transaction_id,t2med_invoice,payment_method,t2med_done_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [bin2hex(random_bytes(16)), $v, bin2hex(random_bytes(8)), 'h' . $i, 'POS-' . $i, 'reader', $cents, '[]', $st, $at, $st === 'successful' ? $at + 60 : null, $st === 'successful' ? 'TX' . (1000 + $i) : null, $nr, $method, $i === 1 ? $at + 120 : null]);
    }
}
if ($versand) {
    $beispiel = (string)file_get_contents(dirname(__DIR__, 2) . '/modules/kasse/tests/fixtures/t2med-beispielrechnung.pdf');
    foreach (array_column($app->db->query('SELECT id FROM invoice_inbox')->fetchAll(), 'id') as $id)
        \PraxisherzKasse\RechnungPdf::speichern($app->db, $id, $beispiel, static fn(?string $wert) => $app->db->query('UPDATE invoice_inbox SET pdf=? WHERE id=?', [$wert, $id]));
    foreach (['office_printing' => ['enabled' => true], 'letterxpress' => ['enabled' => true], 'mail' => ['enabled' => true, 'from_name' => 'Praxis Dr. Beispiel'], 'versand' => ['email' => true, 'passwort' => 'birthdate']] as $bereich => $werte)
        \PraxisherzKasse\Settings::save($app->db, ks_base_config(), $bereich, $werte);
}
echo "Daten in $daten\n";
