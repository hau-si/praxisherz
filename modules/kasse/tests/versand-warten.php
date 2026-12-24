<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Versand, der auf „Rückgängig“ wartete, während weitergearbeitet wurde (rueckfrage.js schickt „wartete“ mit): Er zählt, als wäre er beim Klick hinausgegangen –
// inzwischen bezahlt oder abgeschlossen stört nicht. Inzwischen storniert oder schon verschickt: nie. Dazu das Recht zum Stornieren (offene Überweisung ohne,
// bezahlte Rechnung nur mit dem Recht). Mailserver und Letterxpress sind nachgestellt; nur erfundene Daten.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config, HttpClient, ReceiptMailer, Versand, Vorgaenge};

final class WartenNetz extends HttpClient {
    public int $briefe = 0; public bool $stumm = false;
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        if (str_contains($url, '/Patient?')) return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => 'patient-1', 'birthDate' => '1980-04-12', 'name' => [['given' => ['Erika'], 'family' => 'Musterfrau']]]];
        pruefe(str_ends_with($url, '/printjobs'), 'unerwarteter Aufruf ' . $url);
        $this->briefe++;
        if ($this->stumm) throw new \PraxisherzKasse\TransportError('Zeitüberschreitung');
        return ['status' => 200, 'body' => ['status' => 200, 'message' => 'OK', 'data' => ['id' => 4700 + $this->briefe]]];
    }
}
Versand::$verzeichnis = static fn(): array => ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'rechnung' => 'post', 'email' => 'erika@example.org', 'handy' => ''];
$jetzt = time();
$kasse = static function (array $mehr = []): array {
    $werte = testwerte(testordner('warten'), $mehr + ['practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'],
        'invoice_inbox' => ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14],
        'mail' => ['enabled' => true, 'host' => 'mail.example.org', 'port' => 587, 'encryption' => 'starttls', 'username' => '', 'password' => '', 'from_address' => 'praxis@example.org', 'from_name' => 'Praxis Beispiel'],
        'letterxpress' => ['enabled' => true, 'username' => 'praxis-test', 'api_key' => 'schluessel-test', 'mode' => 'test'], 'versand' => ['email' => true, 'passwort' => 'birthdate'],
        'bank' => ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51']]);
    $app = new App(new Config($werte), $netz = new WartenNetz()); $app->db->migrate();
    return [$app, $netz];
};
$pdf = (string)file_get_contents(__DIR__ . '/fixtures/t2med-beispielrechnung.pdf');
$rechnung = static function (App $app, string $nummer) use ($pdf): string {
    $app->storeInvoice(['number' => $nummer, 'invoice_date' => date('Y-m-d'), 'amount_cents' => 4250, 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12'], $pdf);
    return $app->db->one('SELECT id FROM invoice_inbox WHERE invoice_number=? AND superseded_at IS NULL', [$nummer])['id'];
};
$bar = static fn(App $app, array $v, string $id): array => $app->startInvoice($v, ['invoice_id' => $id, 'method' => 'cash', 'request_id' => bin2hex(random_bytes(8))]);
/** Alles bisher Geschehene liegt $s Sekunden weiter zurück. */
$spaeter = static function (App $app, int $s): void {
    $app->db->query('UPDATE payments SET created_at=created_at-?, paid_at=paid_at-?', [$s, $s]); $app->db->query('UPDATE stornos SET created_at=created_at-?', [$s]);
    $app->db->query('UPDATE invoice_inbox SET lxp_sent_at=lxp_sent_at-?, mail_sent_at=mail_sent_at-?', [$s, $s]); $app->db->query('UPDATE visits SET completed_at=completed_at-?', [$s]);
};

// ---- Verschickt, gleich danach bar bezahlt und abgeschlossen: Der Brief bzw. die E-Mail geht nach der Wartezeit trotzdem hinaus -------------------------
[$app, $netz] = $kasse(); [$v] = besuchOeffnen($app, 'a', 'token', 'https://t2med.example.org/aps/fhir/api/r4');
$r1 = $rechnung($app, 'RE-1'); $post = ['invoice_id' => $r1, 'wartete' => 10];
$p1 = $bar($app, $v, $r1);
pruefe($p1['payment_status'] === 'successful', 'bar bezahlt');
$app->db->query('UPDATE visits SET completed_at=? WHERE id=?', [time(), $v['id']]);
pruefe(str_contains(abgelehnt(fn() => $app->invoiceLetter($v, ['invoice_id' => $r1]), 'ohne Wartezeit: abgeschlossen')->getMessage(), 'abgeschlossen'), 'ohne Wartezeit wie bisher');
pruefe($app->invoiceLetter($v, $post)['status'] === 'sent' && $netz->briefe === 1, 'wartender Brief geht nach dem Bezahlen hinaus');
// Dieselbe Rechnung nie zweimal, auch nicht auf einem anderen Weg oder von einem zweiten PC aus
foreach (['Post' => fn() => $app->invoiceLetter($v, $post + ['nochmal' => true]), 'E-Mail' => fn() => $app->invoiceEmail($v, $post + ['email' => 'erika@example.org']), 'Vorgänge' => fn() => $app->vorgangPost($r1, 10)] as $weg => $f)
    pruefe(($m = abgelehnt($f, "zweimal: $weg")->getMessage()) === 'Rechnung RE-1 wurde inzwischen schon per Post verschickt und geht deshalb nicht noch einmal hinaus.', "$weg: $m");
$s = $app->versandSenden([$r1], false, 10);
pruefe($s['fehler'] === 1 && $s['post'] === 0 && str_contains($s['message'], 'Rechnung RE-1 wurde inzwischen schon per Post verschickt') && $netz->briefe === 1, 'Sammelversand: ' . $s['message']);
// Bezahlt schon vor dem Klick (anderer PC): bleibt abgelehnt
$r2 = $rechnung($app, 'RE-2'); [$w] = besuchOeffnen($app, 'b', 'token', 'https://t2med.example.org/aps/fhir/api/r4'); $bar($app, $w, $r2); $spaeter($app, 60);
abgelehnt(fn() => $app->invoiceLetter($w, ['invoice_id' => $r2, 'wartete' => 10]), 'vorher bezahlt');
abgelehnt(fn() => $app->vorgangPost($r2, 10), 'vorher bezahlt, Vorgänge');
$s = $app->versandSenden([$r2], false, 10);
pruefe($s['fehler'] === 1 && str_contains($s['message'], 'Rechnung RE-2: Diese Rechnung ist bezahlt') && $netz->briefe === 1, 'Fehler nennt die Nummer: ' . $s['message']);
foreach ([-5, 'x', 1.5, true] as $falsch) abgelehnt(fn() => $app->invoiceLetter($w, ['invoice_id' => $r2, 'wartete' => $falsch]), 'ungültige Wartezeit');
$spaeter($app, 120);
abgelehnt(fn() => $app->invoiceLetter($w, ['invoice_id' => $r2, 'wartete' => 999999]), 'Wartezeit zählt höchstens zwei Minuten');

// ---- Storniert, während der Versand wartete: nichts geht hinaus; später (neuer Klick) wieder möglich --------------------------------------------------
$r3 = $rechnung($app, 'RE-3'); [$x] = besuchOeffnen($app, 'c', 'token', 'https://t2med.example.org/aps/fhir/api/r4'); $p3 = $bar($app, $x, $r3);
$app->storno($p3['id'], '');
$vor = $netz->briefe;
foreach (['Post' => fn() => $app->invoiceLetter($x, ['invoice_id' => $r3, 'wartete' => 10]), 'E-Mail' => fn() => $app->invoiceEmail($x, ['invoice_id' => $r3, 'wartete' => 10, 'email' => 'erika@example.org']), 'Vorgänge' => fn() => $app->vorgangPost($r3, 10)] as $weg => $f)
    pruefe(($m = abgelehnt($f, "storniert: $weg")->getMessage()) === 'Rechnung RE-3 wurde inzwischen storniert und deshalb nicht verschickt.', "$weg: $m");
pruefe($app->versandSenden([$r3], false, 10)['fehler'] === 1 && $netz->briefe === $vor, 'storniert: Sammelversand');
$spaeter($app, 60);
pruefe($app->invoiceLetter($x, ['invoice_id' => $r3, 'wartete' => 10])['status'] === 'sent', 'nach dem Storno neu verschickt: wieder möglich');
// Zwei Wege gleichzeitig: eine Sperre für alle
$r4 = $rechnung($app, 'RE-4');
$app->db->locked('versand-' . $r4, function () use ($app, $r4, $x): void {
    foreach ([fn() => $app->invoiceLetter($x, ['invoice_id' => $r4]), fn() => $app->invoiceEmail($x, ['invoice_id' => $r4, 'email' => 'erika@example.org']), fn() => $app->vorgangPost($r4)] as $f) pruefe(abgelehnt($f, 'gleichzeitig')->http === 409, 'gleichzeitig');
});

// Ob der Brief angenommen wurde, ist unklar: Die E-Mail, die an einem anderen PC schon wartete, geht nicht auch noch hinaus
$r6 = $rechnung($app, 'RE-6'); $netz->stumm = true;
abgelehnt(fn() => $app->vorgangPost($r6), 'Letterxpress antwortet nicht'); $netz->stumm = false;
pruefe(str_contains(abgelehnt(fn() => $app->invoiceEmail($x, ['invoice_id' => $r6, 'wartete' => 10, 'email' => 'erika@example.org']), 'nach unklarem Brief')->getMessage(), 'inzwischen schon per Post'), 'unklarer Brief sperrt den wartenden Versand');

// ---- Zahlungsbeleg: nach dem Storno nicht mehr ------------------------------------------------------------------------------------------------------------
[$b] = besuchOeffnen($app, 'd', 'token', 'https://t2med.example.org/aps/fhir/api/r4'); $p4 = $bar($app, $b, $r4);
$beleg = fn(string $schluessel, int $wartete = 10): array => $app->receiptEmail($b, ['payment_id' => $p4['id'], 'email' => 'erika@example.org', 'request_id' => $schluessel, 'wartete' => $wartete]);
pruefe($beleg('beleg-0000000000000001')['status'] === 'simulated' && $beleg('beleg-0000000000000001')['status'] === 'simulated', 'Beleg, gleicher Auftrag noch einmal');
pruefe(str_contains(abgelehnt(fn() => $beleg('beleg-0000000000000002'), 'zweiter Tab')->getMessage(), 'inzwischen schon'), 'Beleg nur einmal je Klick');
pruefe($beleg('beleg-0000000000000003', 0)['status'] === 'simulated', 'neuer Klick: wieder möglich');
$app->storno($p4['id'], '');
pruefe(str_contains(abgelehnt(fn() => $beleg('beleg-0000000000000004'), 'Beleg nach Storno')->getMessage(), 'Rechnung RE-4 ist storniert'), 'Beleg nach dem Storno');

// ---- Stornieren ohne das Recht: nur die noch offene Überweisung; der Stand zählt auf dem Server ---------------------------------------------------------
$ueberweisung = static function (string $betrag) use ($app): array {
    $offen = $app->manualOpen(); parse_str((string)parse_url($offen['url'], PHP_URL_FRAGMENT), $f);
    $t = $app->exchange($f['launch'], null); $v = $app->visit($app->browser($t['cookie']), $t['visit_id']);
    return [$v, $app->start($v, ['manual_amount' => $betrag, 'manual_label' => 'Attest', 'method' => 'transfer', 'request_id' => App::id(), 'patient_name' => 'Max Mustermann'])];
};
[$v1, $u1] = $ueberweisung('20,00');
pruefe($u1['payment_status'] === 'transfer_open', 'Überweisung offen');
$s1 = $app->storno($u1['id'], '', 'carla', false);
pruefe($s1['number'] !== '' && zahlungZeile($app, $u1['id'])['payment_status'] === 'cancelled', 'offene Überweisung ohne das Recht');
pruefe(abgelehnt(fn() => $app->storno($u1['id'], '', 'carla', false), 'zweimal')->getMessage() === 'Diese Rechnung ist schon storniert.', 'zweimal: klare Meldung');
[$v2, $u2] = $ueberweisung('30,00'); $nummer = $u2['invoice_number'];
$app->geldeingang($u2['id'], '', 'ben');   // ging gerade ein, die Seite zeigt sie noch als offen
$f = abgelehnt(fn() => $app->storno($u2['id'], '', 'carla', false), 'inzwischen bezahlt');
pruefe($f->http === 403 && str_contains($f->getMessage(), "Zur Rechnung $nummer ist das Geld eingegangen") && str_contains($f->getMessage(), '„Rechnungen stornieren“') && str_contains($f->getMessage(), 'nichts storniert'), $f->getMessage());
$f = abgelehnt(fn() => $app->cancel($v2, $u2['id'], '', 'carla'), 'im geöffneten Vorgang');
pruefe($f->http === 403 && str_contains($f->getMessage(), 'Geld eingegangen') && zahlungZeile($app, $u2['id'])['storno_at'] === null, 'Kassenansicht: ' . $f->getMessage());
$z = array_column((new Vorgaenge($app->db, $app->config))->list('tag', date('Y-m-d'))['items'], null, 'id')[$u2['id']];
pruefe($z['can_storno'] && !$z['can_geld'], 'Vorgänge: Knopf nur noch mit dem Recht');
$f = abgelehnt(fn() => $app->storno($bar($app, besuchOeffnen($app, 'e', 'token', 'https://t2med.example.org/aps/fhir/api/r4')[0], $rechnung($app, 'RE-5'))['id'], '', 'carla', false), 'bar bezahlt');
pruefe($f->http === 403 && str_starts_with($f->getMessage(), 'Die Rechnung RE-5 ist bezahlt.'), $f->getMessage());
// Mit dem Recht, aber die Rückfrage nannte sie noch offen („bezahlt ist noch nichts“): erst ablehnen, sonst merkt niemand, dass Geld zurückzuzahlen ist
foreach (['Liste' => fn() => $app->storno($u2['id'], '', 'anna', true, true), 'Vorgang' => fn() => $app->cancel($v2, $u2['id'], '', 'anna', true)] as $wo => $f) {
    $f = abgelehnt($f, "$wo: als offen bestätigt");
    pruefe($f->http === 409 && str_contains($f->getMessage(), 'nichts storniert') && str_contains($f->getMessage(), 'Geld zurückzahlen') && !str_contains($f->getMessage(), 'Admin'), "$wo: " . $f->getMessage());
}
pruefe($app->storno($u2['id'], '', 'anna', true)['number'] !== '', 'mit dem Recht: auch bezahlte');
[, $u3] = $ueberweisung('35,00');
pruefe($app->storno($u3['id'], '', 'anna', true, true)['number'] !== '', 'mit dem Recht, noch offen');

echo "Kasse, Versand nach dem Warten und Recht zum Stornieren: in Ordnung\n";
