<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Kritische Abläufe der Kasse: Betrag nur vom Server, Startcode einmalig, Zugriff nur für den eigenen Browser, Doppelstart,
// verlorene Antworten von SumUp, Mailserver, Drucker und T2med (nie blind wiederholen), Diagnosen ohne Geheimnisse,
// Belege und Beleglinks ohne Schreibvorgänge, Übernahme älterer Datenbanken. Alle Daten erfunden, kein echtes Netz.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Command, Config, HttpClient, Money, Problem, ReceiptMailer, ReceiptPrinter, TransportError};

/** Zwei Katalogleistungen (12,50 € und 3,75 €) und 1,25 € freier Betrag = 17,50 €. */
function warenkorb(App $app, array $besuch): array {
    $app->saveService($besuch, ['label' => 'Reiseberatung', 'price' => '12,50']);
    $app->saveService($besuch, ['label' => 'Kopie der Befunde', 'price' => '3.75']);
    $ids = $app->db->query('SELECT id FROM services ORDER BY label')->fetchAll(PDO::FETCH_COLUMN);
    return ['services' => $ids, 'manual_amount' => '1,25', 'request_id' => App::id()];
}

/** Mailer ohne Mailserver: zählt Sendungen, $verloren simuliert eine verlorene Antwort. */
final class MailNachbau extends ReceiptMailer {
    public int $gesendet = 0;
    public bool $verloren = false;
    public function send(string $email, string $pdf, string $reference): void {
        pruefe(str_starts_with($pdf, '%PDF-'), 'Mailanhang ist kein PDF');
        $this->gesendet++;
        if ($this->verloren) throw new Problem('Antwort des Mailservers ging verloren.', 502);
    }
}
/** Gmail-Versand ohne Google: merkt sich die Aufrufe. */
final class GmailNachbau extends ReceiptMailer {
    public array $aufrufe = [];
    protected function googlePost(string $url, string $body, array $headers): array {
        $this->aufrufe[] = ['url' => $url, 'body' => $body, 'headers' => $headers];
        return str_contains($url, 'oauth2') ? ['access_token' => 'zugang-kurz-123'] : ['id' => 'nachricht-1'];
    }
}

$FHIR = 'https://t2med.example.org:16567/aps/fhir/api/r4';

// --- Grundlagen: nur https, Beträge ------------------------------------------------------------------------------------
try {
    (new HttpClient())->request('GET', 'http://192.0.2.15/pfad?token=geheimer-wert', []);
    throw new LogicException('Unverschlüsseltes HTTP angenommen');
} catch (TransportError $e) {
    pruefe(!$e->ambiguous && str_contains($e->getMessage(), 'cURL 1'), 'Ablehnung von http:// nicht als eindeutiger cURL-Fehler');
    pruefe(!str_contains($e->getMessage(), 'geheimer-wert'), 'Teil der Adresse (Token) in der Fehlermeldung');
}
foreach (['23,40' => 2340, '7.5' => 750, '0,01' => 1, ' 99 ' => 9900] as $text => $cent) pruefe(Money::cents($text, 100000) === $cent, 'Betrag falsch gelesen: ' . $text);
foreach (['2.500', '2e2', '-3', '0', '0,00', '12,345', '1000,01', 'zehn', ''] as $text) abgelehnt(fn() => Money::cents($text, 100000), 'Ungültiger Betrag angenommen: ' . $text);

// --- Testmodus: Betrag, Startcode, Zugriff, Doppelstart, Dokumentation -------------------------------------------------
$app = new App(new Config(testwerte(testordner('kritisch-test'))));
$app->db->migrate();
[$besuch, $browser, $code] = besuchOeffnen($app, 'kontext-a');
abgelehnt(fn() => $app->exchange($code, null), 'Startcode zweimal einlösbar');
$korb = warenkorb($app, $besuch);
$zahlung = $app->start($besuch, $korb + ['amount_cents' => 1]);
pruefe($zahlung['amount_cents'] === 1750, 'Betrag aus dem Browser statt vom Server');
foreach (['receipt', 'receiptShare', 'receiptRecipient'] as $methode) abgelehnt(fn() => $app->{$methode}($besuch, $zahlung['id']), "$methode vor erfolgreicher Zahlung");
pruefe($app->start($besuch, $korb)['id'] === $zahlung['id'], 'Gleiche Anfrage startet zweimal');
abgelehnt(fn() => $app->start($besuch, ['manual_amount' => '9,99'] + $korb), 'Gleiche Anfrage-ID mit anderem Inhalt angenommen');
$app->deleteService($besuch, $korb['services'][0]);
$stand = json_decode((string)zahlungZeile($app, $zahlung['id'])['services_json'], true);
pruefe(count($stand) === 3, 'Gelöschte Leistung verändert den Stand der laufenden Zahlung');
[$anderer, $andererBrowser] = besuchOeffnen($app, 'kontext-b');
abgelehnt(fn() => $app->visit($andererBrowser, $besuch['id']), 'Anderer Browser öffnet fremden Besuch');
abgelehnt(fn() => $app->start($anderer, ['request_id' => App::id(), 'services' => [], 'manual_amount' => '2']), 'Terminal doppelt belegt');
$app->mock($besuch, ['payment_id' => $zahlung['id'], 'status' => 'successful']);
pruefe(str_starts_with($app->receipt($besuch, $zahlung['id']), '%PDF-'), 'Testbeleg ist kein PDF');
abgelehnt(fn() => $app->receipt($anderer, $zahlung['id']), 'Beleg über fremden Besuch lesbar');
abgelehnt(fn() => $app->receiptRecipient($anderer, $zahlung['id']), 'E-Mail-Vorschlag über fremden Besuch lesbar');
pruefe($app->poll($besuch, $zahlung['id'])['payment_status'] === 'successful', 'Testzahlung nicht erfolgreich');
pruefe(zeilen($app, 'mock_records') === 0, 'Abfragen des Zahlungsstands schreibt schon in die Akte');
$app->mock($besuch, ['document_fail' => true]);
$besuch = $app->visit($browser, $besuch['id']);
$fehlschlag = $app->document($besuch, $zahlung['id']);
pruefe($fehlschlag['doc_status'] === 'failed' && $fehlschlag['payment_status'] === 'successful', 'Fehler beim Akteneintrag ändert den Zahlungsstand');
$app->mock($besuch, ['document_fail' => false]);
$besuch = $app->visit($browser, $besuch['id']);
pruefe($app->document($besuch, $zahlung['id'])['doc_status'] === 'written', 'Akteneintrag lässt sich nicht wiederholen');
$app->document($besuch, $zahlung['id']);
pruefe(zeilen($app, 'mock_records') === 1, 'Akteneintrag doppelt geschrieben');
pruefe($app->db->one('SELECT oauth_cipher FROM visits WHERE id=?', [$besuch['id']])['oauth_cipher'] === '', 'T2med-Zugang nach Abschluss nicht gelöscht');
echo "OK: Testmodus – Betrag vom Server, Startcode einmalig, Leistungsstand, fremder Browser, Doppelstart, Akteneintrag wiederholbar und einmalig.\n";

// --- Live (nachgebaut): Startprüfung der FHIR-Adresse, Patient nicht erreichbar ------------------------------------------
$werte = testwerte(testordner('kritisch-live'), ['sumup' => sumupLive(), 'fhir' => ['mode' => 'live', 'base_url' => $FHIR, 'launch_urls' => [$FHIR],
    'api_key' => 'fhir-schluessel-test', 'entry_code' => 'ZAHLUNG', 'ca_file' => '']]);
$config = new Config($werte);
$netz = new NetzNachbau();
$netz->patient = ['resourceType' => 'Patient', 'id' => 'pat-77', 'gender' => 'male', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']],
    'telecom' => [['system' => 'email', 'value' => 'frueher@example.org', 'use' => 'old', 'rank' => 1], ['system' => 'email', 'value' => 'zweite@example.org', 'rank' => 3],
        ['system' => 'email', 'value' => 'max@example.org', 'rank' => 2], ['system' => 'phone', 'value' => '0123 4567']]];
$app = new App($config, $netz);
$app->db->migrate();
$token = 'zugangstoken-darf-nie-erscheinen';
$fremdeAdresse = 'http://192.0.2.20:16567/aps/fhir/api/r4';
$meldung = abgelehnt(fn() => $app->launch(['context_id' => 'k1', 'oauth_token' => $token, 'fhir_base_url' => $fremdeAdresse]), 'Nicht freigegebene FHIR-Adresse angenommen')->getMessage();
pruefe(str_contains($meldung, "Von t2med (fhirBasisUrl): $fremdeAdresse\n") && str_contains($meldung, 'Im Server erlaubt (launch_urls): ' . $FHIR), 'Diagnose nennt empfangene oder erlaubte Adresse nicht');
pruefe(!str_contains($meldung, $token), 'Token in der Diagnose');
foreach (['https://nutzer-geheim@t2med.example.org/r4' => 'nutzer-geheim', 'https://t2med.example.org/r4?oAuthToken=abfrage-geheim' => 'abfrage-geheim',
    'https://t2med.example.org/r4#anker-geheim' => 'anker-geheim', 'javascript:alert(1)' => 'alert'] as $adresse => $geheim) {
    $meldung = abgelehnt(fn() => $app->launch(['context_id' => 'k1', 'oauth_token' => $token, 'fhir_base_url' => $adresse]), 'Unsichere FHIR-Adresse angenommen')->getMessage();
    pruefe(str_contains($meldung, '[keine reine HTTP(S)-Basisadresse; Inhalt ausgeblendet]') && !str_contains($meldung, $geheim) && !str_contains($meldung, $token), 'Unsichere Adresse nicht ausgeblendet: ' . $adresse);
}
pruefe($netz->aufrufe === [] && zeilen($app, 'visits') === 0, 'Abgelehnter Start ruft T2med auf oder legt einen Besuch an');
$netz->patientGestoert = true;
$problem = abgelehnt(fn() => besuchOeffnen($app, 'k2', $token, $FHIR), 'Verbindungsfehler zu T2med nicht gemeldet');
pruefe($problem->http === 502 && str_contains($problem->getMessage(), 'cURL 60') && !str_contains($problem->getMessage(), $token), 'Ursache fehlt oder Token in der Meldung');
pruefe(zeilen($app, 'visits') === 0, 'Verbindungsfehler legt einen Besuch an');
$netz->patientGestoert = false;

// --- Live: verlorene Startantwort, Betragsabgleich, Beleg und Beleglink ohne Schreibvorgänge -------------------------------
[$besuch] = besuchOeffnen($app, 'k3', $token, $FHIR);
$korb = warenkorb($app, $besuch);
$netz->stoerung['start'] = true;
$zahlung = $app->start($besuch, $korb);
unset($netz->stoerung['start']);
pruefe($zahlung['payment_status'] === 'unknown', 'Verlorene Startantwort als Fehler gewertet');
$app->start($besuch, $korb);
pruefe($netz->schreibend('api.sumup.com') === 1, 'Zahlung trotz gleicher Anfrage erneut gestartet');
$netz->amTerminal('cl-1', 'successful');
$netz->falscherBetrag = true;
$app->poll($besuch, $zahlung['id']);
pruefe(zahlungZeile($app, $zahlung['id'])['payment_status'] === 'unknown', 'Zahlung mit anderem Betrag angenommen');
$netz->falscherBetrag = false;
$app->db->query('UPDATE payments SET checked_at=0 WHERE id=?', [$zahlung['id']]);
pruefe($app->poll($besuch, $zahlung['id'])['payment_status'] === 'successful', 'Erneuter Abgleich findet die Zahlung nicht');
$festgehalten = zahlungZeile($app, $zahlung['id']);
$posts = [$netz->schreibend('api.sumup.com'), $netz->schreibend('t2med.example.org')];
$sumupVorher = $netz->anSumup();
pruefe($app->receiptRecipient($besuch, $zahlung['id'])['email'] === 'max@example.org', 'Bevorzugte, aktuelle E-Mail-Adresse nicht vorgeschlagen');
$kontakt = $app->patientKontakt($besuch);
pruefe([$kontakt['email'], $kontakt['telefon'], $kontakt['vorname'], $kontakt['nachname'], $kontakt['geschlecht'], $kontakt['hinweis']]
    === ['max@example.org', '0123 4567', 'Max', 'Mustermann', 'male', ''], 'Kontaktdaten für Signatur falsch');
// Ohne Zugang zu T2med: Geschlecht aus dem Verzeichnis, nur bei passendem Geburtsdatum
class_exists('PraxisherzPatienten');
$gOrdner = sys_get_temp_dir() . '/ks-geschlecht-' . bin2hex(random_bytes(4)); $gVorher = PraxisherzPatienten::$ordner;
PraxisherzPatienten::$ordner = $gOrdner; PraxisherzPatienten::verzeichnis();
$gV = 'Praxisherz\\Core\\Verzeichnis'; $gV::$nurLesen = false;
$gV::speichern(0, ['nummer' => '4790', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburt' => '02.03.1960', 'geschlecht' => 'female'], 'patient', 'Test');
$gBesuch = ['patient_name' => 'Erika Beispiel', 'patient_nummer' => '4790', 'patient_birthdate' => '1960-03-02', 'oauth_cipher' => ''] + $besuch;
pruefe($app->patientKontakt($gBesuch)['geschlecht'] === 'female' && $app->patientKontakt(['patient_birthdate' => '1961-03-02'] + $gBesuch)['geschlecht'] === 'unknown', 'Geschlecht aus dem Verzeichnis');
// E-Mail für den Beleg: Vorschlag aus dem Verzeichnis, neue Adresse nur auf Klick beim Patienten speichern, vorhandene nie still ersetzen, nie eine Einwilligung
$gMeldungen = PraxisherzPatienten::$meldungen; PraxisherzPatienten::$meldungen = "$gOrdner/spool"; mkdir("$gOrdner/spool");
$gPerson = static function (array $basis): void { PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Muster', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['admin' => false, 'basis' => $basis]))])); };
$gPerson(['patienten']);
$gMerken = static fn(array $mehr, ?array $b = null): array => $app->receiptEmailMerken($b ?? $gBesuch, $mehr + ['payment_id' => $zahlung['id'], 'email' => 'Erika@Example.org']);
pruefe($app->receiptRecipient($gBesuch, $zahlung['id'])['merkbar'] === true && $app->receiptRecipient($gBesuch, $zahlung['id'])['gespeichert'] === '', 'Patient steht im Verzeichnis: Adresse merkbar');
pruefe($app->receiptRecipient(['patient_birthdate' => '1961-03-02'] + $gBesuch, $zahlung['id'])['merkbar'] === false, 'anderes Geburtsdatum: nichts anbieten');
abgelehnt(fn() => $gMerken([], ['patient_birthdate' => '1961-03-02'] + $gBesuch), 'Adresse bei fremdem Patienten gespeichert');
abgelehnt(fn() => $gMerken(['email' => 'keine-adresse']), 'Ungültige Adresse gespeichert');
abgelehnt(fn() => $gMerken(['payment_id' => str_repeat('0', 32)]), 'Adresse ohne eigene Zahlung gespeichert');
$gPerson([]);
pruefe($app->receiptRecipient($gBesuch, $zahlung['id'])['merkbar'] === false, 'ohne Recht auf das Verzeichnis kein Knopf');
abgelehnt(fn() => $gMerken([]), 'Adresse ohne Recht gespeichert');
pruefe(!glob("$gOrdner/spool/*"), 'abgelehnt und trotzdem gemeldet');
$gPerson(['patienten']);
pruefe($gMerken([])['gespeichert'] === 'erika@example.org', 'Adresse nicht gespeichert');
$gDatei = glob("$gOrdner/spool/*.json");
$gM = json_decode((string)file_get_contents($gDatei[0] ?? '/dev/null'), true);
pruefe(count($gDatei) === 1 && $gM['email'] === 'erika@example.org' && $gM['patient']['nummer'] === '4790' && $gM['wer'] !== '' && !array_intersect(array_keys($gM), ['einwilligung', 'einw_quelle', 'rechnung', 'dokumente', 'anlegen']), 'Meldung falsch oder mit Einwilligung: ' . json_encode($gM));
$gV::$nurLesen = false; $gV::zuruecksetzen(); pruefe($gV::melden($gM, 'kasse') === 'ok' && $gV::nachPatientennummer('4790')['einw'] === '', 'Verzeichnis nimmt die Adresse an, ohne Einwilligung'); $gV::$nurLesen = true; $gV::zuruecksetzen();
unlink($gDatei[0]);
$gR = $app->receiptRecipient($gBesuch, $zahlung['id']);
pruefe($gR['email'] === 'erika@example.org' && $gR['gespeichert'] === 'erika@example.org', 'Adresse aus dem Verzeichnis nicht vorgeschlagen: ' . json_encode($gR));
$gP = abgelehnt(fn() => $gMerken(['email' => 'neu@example.org']), 'Vorhandene Adresse ohne Rückfrage ersetzt');
pruefe($gP->http === 409 && str_contains($gP->getMessage(), 'erika@example.org'), 'Meldung nennt die vorhandene Adresse nicht');
abgelehnt(fn() => $gMerken(['email' => 'neu@example.org', 'bisher' => 'andere@example.org']), 'Ersetzt, obwohl eine andere Adresse bestätigt wurde');
pruefe($gMerken(['email' => 'neu@example.org', 'bisher' => 'erika@example.org'])['gespeichert'] === 'neu@example.org' && count(glob("$gOrdner/spool/*.json")) === 1, 'nach Rückfrage ersetzt');
// gleich danach noch einmal korrigiert: Es zählt die eben gespeicherte Adresse, auch bevor die Basis sie eingetragen hat
pruefe($app->receiptRecipient($gBesuch, $zahlung['id'])['gespeichert'] === 'neu@example.org' && $gMerken(['email' => 'neu3@example.org', 'bisher' => 'neu@example.org'])['gespeichert'] === 'neu3@example.org', 'zweite Korrektur sofort danach');
array_map('unlink', glob("$gOrdner/spool/*.json"));
// Adresse steht schon in T2med (Vorschlag von dort): Die Patientenkarte fragt danach nicht „in T2med übernehmen?“
$gKrypto = new ReflectionMethod($app, 'encrypt');
$gT2 = ['patient_id' => 'p-4790', 'kontakt_cipher' => $gKrypto->invoke($app, json_encode(['id' => 'p-4790', 'email' => 'eins@example.org', 'emails' => ['eins@example.org', 'zwei@example.org']])), 'kontakt_at' => time()] + $gBesuch;
$gMerken(['email' => 'zwei@example.org', 'bisher' => 'erika@example.org'], $gT2);
$gM = json_decode((string)file_get_contents(glob("$gOrdner/spool/*.json")[0]), true);
$gV::$nurLesen = false; $gV::zuruecksetzen();
$gV::melden(['email' => 'eins@example.org'] + $gM, 'kasse'); pruefe($gV::t2medOffen($gV::nachPatientennummer('4790')) === [], 'aus T2med übernommene Adresse');
pruefe($gV::melden($gM, 'kasse') === 'ok' && $gV::t2medOffen($gV::nachPatientennummer('4790')) === [], 'Adresse aus T2med: nichts zu fragen: ' . json_encode($gM));
$gV::melden(['email' => 'drei@example.org'] + $gM, 'kasse'); pruefe(array_column($gV::t2medOffen($gV::nachPatientennummer('4790')), 'wert') === ['drei@example.org'], 'neue Adresse: Frage an der Patientenkarte');
$gV::$nurLesen = true; $gV::zuruecksetzen(); array_map('unlink', glob("$gOrdner/spool/*.json"));
PraxisherzKasse\Suite::use(null); PraxisherzPatienten::$meldungen = $gMeldungen;
PraxisherzPatienten::$ordner = $gVorher ?? "$gOrdner/keine"; $gV::zuruecksetzen(); exec('rm -r ' . escapeshellarg($gOrdner));
pruefe($netz->anSumup() === $sumupVorher, 'E-Mail-Vorschlag fragt SumUp');
$link = 'https://receipts-ng.sumup.com/v0.1/receipts/tx-cl-1?mid=' . NetzNachbau::HAENDLER . '&format=svg';
$netz->belegLinks = [['rel' => 'receipt', 'href' => $link]];
$netz->belege[$link] = [200, '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200"><rect width="100%" height="100%" fill="white"/><text x="20" y="60" font-size="26">17,50 EUR</text></svg>'];
pruefe(str_starts_with($app->receipt($besuch, $zahlung['id']), '%PDF-') && str_starts_with($app->receipt($besuch, $zahlung['id']), '%PDF-'), 'SumUp-Beleg nicht als PDF');
$netz->falscherBetrag = true;
abgelehnt(fn() => $app->receipt($besuch, $zahlung['id']), 'Beleg trotz abweichender Transaktionssumme');
$netz->falscherBetrag = false;
$netz->belege[$link] = [404, ''];
abgelehnt(fn() => $app->receipt($besuch, $zahlung['id']), 'Fehlender Originalbeleg angenommen');
$netz->belege[$link][0] = 200;
$netz->belege[$link][1] = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="100"><text x="10" y="50">Beleg</text></svg>';
pruefe(str_starts_with($app->receipt($besuch, $zahlung['id']), '%PDF-'), 'Beleg nach Fehler nicht erneut abrufbar');
$teilen = $app->receiptShare($besuch, $zahlung['id']);
pruefe($teilen['url'] === $link && $teilen['email'] === 'max@example.org', 'Beleglink oder E-Mail-Adresse fehlt');
foreach (['https://example.org/beleg', 'https://receipts-ng.sumup.com.example.org/x', 'javascript:alert(1)', 'https://nutzer@receipts.sumup.com/x',
    'https://api.sumup.com/v1.1/receipts/x', 'http://receipts.sumup.com/x', 'https://receipts.sumup.com:8443/x'] as $falsch) {
    $netz->belegLinks = [['rel' => 'receipt', 'href' => $falsch]];
    pruefe($app->receiptShare($besuch, $zahlung['id'])['url'] === '', 'Unzulässiger Beleglink weitergegeben: ' . $falsch);
}
$netz->belegLinks = [['rel' => 'invoice', 'href' => $link]];
pruefe($app->receiptShare($besuch, $zahlung['id'])['url'] === '', 'Link mit anderer Bedeutung als Beleglink genommen');
$netz->belegLinks = [];
pruefe($app->receiptShare($besuch, $zahlung['id'])['url'] === '', 'Beleglink erfunden');
pruefe(zahlungZeile($app, $zahlung['id']) === $festgehalten, 'Beleg oder Beleglink verändert die Zahlung');
pruefe([$netz->schreibend('api.sumup.com'), $netz->schreibend('t2med.example.org')] === $posts, 'Beleg oder Beleglink schreibt bei SumUp oder T2med');
echo "OK: Live – FHIR-Adresse und Diagnose ohne Geheimnisse, verlorener Start, Betragsabgleich, E-Mail-Vorschlag, Beleg und Beleglink ohne Schreibvorgänge.\n";

// --- Übernahme älterer Datenbanken ---------------------------------------------------------------------------------------
$pdo = $app->db->pdo;
$pdo->exec('ALTER TABLE services DROP COLUMN signature');
$pdo->exec('PRAGMA user_version=21');
$app->db->migrate();
pruefe(in_array('signature', array_column($pdo->query('PRAGMA table_info(services)')->fetchAll(), 'name'), true), 'Spalte signature fehlt nach Übernahme von Stand 21');
$app->db->query('DROP TABLE receipt_emails');
$app->db->query('PRAGMA user_version=1');
$app->db->migrate();
pruefe(zahlungZeile($app, $zahlung['id']) === $festgehalten, 'Übernahme verändert eine Zahlung');

// --- E-Mail: einmal senden, verlorene Antwort nicht blind wiederholen ------------------------------------------------------
$mailWerte = $werte;
$mailWerte['mail'] = ['enabled' => true, 'host' => 'mail.example.org', 'port' => 587, 'encryption' => 'starttls', 'username' => 'kasse',
    'password' => 'mail-geheim', 'from_address' => 'empfang@example.org', 'from_name' => 'Praxis Dr. Beispiel'];
$mailer = new MailNachbau(new Config($mailWerte));
$mailApp = new App(new Config($mailWerte), $netz, $mailer);
$netz->belegLinks = [['rel' => 'receipt', 'href' => $link]];
$auftrag = ['payment_id' => $zahlung['id'], 'email' => 'max@example.org', 'request_id' => App::id()];
pruefe($mailApp->receiptEmail($besuch, $auftrag)['status'] === 'sent', 'Beleg nicht gemailt');
$mailApp->receiptEmail($besuch, $auftrag);
pruefe($mailer->gesendet === 1, 'Gleicher Versand zweimal ausgeführt');
// Adresse eines Heims: erst sagen, wem sie gehört, dann geht es nach der Rückfrage
$hVor = PraxisherzPatienten::$ordner; $hOrdner = sys_get_temp_dir() . '/ks-heim-' . bin2hex(random_bytes(4));
PraxisherzPatienten::$ordner = $hOrdner; PraxisherzPatienten::verzeichnis(); $gV::$ordner = $hOrdner; $gV::$nurLesen = false; $gV::zuruecksetzen();
$gV::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
$hAuftrag = ['email' => 'station@example.org', 'request_id' => App::id()] + $auftrag;
pruefe(str_contains(abgelehnt(fn() => $mailApp->receiptEmail($besuch, $hAuftrag), 'Beleg ans Heim ohne Rückfrage')->getMessage(), 'gehört SH Beispiel') && $mailer->gesendet === 1, 'Beleg ans Heim: nennt es nicht');
$hFremd = $mailApp->kontaktFremd($besuch, ['email' => 'station@example.org'])['fremd'];
pruefe($hFremd[0]['frage'] === true && $mailApp->receiptEmail($besuch, $hAuftrag + ['fremd' => $hFremd[0]['marke']])['status'] === 'sent' && $mailer->gesendet === 2, 'Beleg ans Heim nach der Rückfrage');
pruefe(str_contains(abgelehnt(fn() => $app->receiptEmailMerken($gBesuch, ['payment_id' => $zahlung['id'], 'email' => 'Station@example.org']), 'Heimadresse beim Patienten gespeichert')->getMessage(), 'gehört SH Beispiel'), 'Heimadresse speichern: nennt das Heim nicht');
$mailer->gesendet = 1;
$gV::zuruecksetzen(); PraxisherzPatienten::$ordner = $hVor; array_map(unlink(...), glob("$hOrdner/*") ?: []); rmdir($hOrdner);
abgelehnt(fn() => $mailApp->receiptEmail($besuch, ['email' => 'jemand@example.org'] + $auftrag), 'Gleiche Versand-ID mit anderem Empfänger angenommen');
$mailer->verloren = true;
$auftrag['request_id'] = App::id();
pruefe($mailApp->receiptEmail($besuch, $auftrag)['status'] === 'unknown', 'Verlorene Antwort des Mailservers als Erfolg gewertet');
$mailApp->receiptEmail($besuch, $auftrag);
pruefe($mailer->gesendet === 2, 'Unklarer Versand blind wiederholt');
$mailer->verloren = false;
$auftrag['request_id'] = App::id();
pruefe($mailApp->receiptEmail($besuch, $auftrag)['status'] === 'sent', 'Bewusst neuer Versand nicht möglich');
pruefe(zahlungZeile($app, $zahlung['id']) === $festgehalten && $netz->schreibend('t2med.example.org') === $posts[1], 'Mailversand ändert die Zahlung oder schreibt in die Akte');

// Gmail: erst Zugang erneuern, dann die Nachricht über die Gmail-Schnittstelle; Geheimnisse nur im ersten Aufruf.
$gmailWerte = $werte;
$gmailWerte['mail'] = ['enabled' => true, 'art' => 'gmail', 'client_id' => '987654321-beispiel.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-beispiel',
    'refresh_token' => 'erneuerung-beispiel', 'from_address' => 'praxis.beispiel@gmail.example', 'from_name' => ''];
$gmail = new GmailNachbau(new Config($gmailWerte));
$gmail->send('max@example.org', '%PDF-1.4 Beispielbeleg', 'POS-1');
[$tokenAufruf, $sendeAufruf] = $gmail->aufrufe + [null, null];
pruefe(count($gmail->aufrufe) === 2 && $tokenAufruf['url'] === 'https://oauth2.googleapis.com/token' && str_contains($tokenAufruf['body'], 'grant_type=refresh_token'), 'Zugang nicht über den Erneuerungsschlüssel geholt');
pruefe($sendeAufruf['url'] === 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send' && in_array('Authorization: Bearer zugang-kurz-123', $sendeAufruf['headers'], true), 'Gmail-Sendeaufruf falsch');
pruefe(!str_contains($sendeAufruf['body'], 'GOCSPX') && !str_contains($sendeAufruf['body'], 'erneuerung-beispiel'), 'Geheimnisse in der Nachricht an Gmail');
$roh = base64_decode(strtr((string)json_decode($sendeAufruf['body'], true)['raw'], '-_', '+/'));
pruefe(str_contains($roh, 'To: max@example.org') && str_contains($roh, 'From: praxis.beispiel@gmail.example') && str_contains($roh, 'application/pdf'), 'Gmail-Nachricht unvollständig');
foreach (['client_secret', 'refresh_token'] as $pflicht) {
    $ohne = $gmailWerte;
    $ohne['mail'][$pflicht] = '';
    $verweigert = false;
    try { new Config($ohne); } catch (RuntimeException) { $verweigert = true; }
    pruefe($verweigert, 'Gmail ohne ' . $pflicht . ' angenommen');
}
echo "OK: Übernahme älterer Datenbanken, Mailversand einmalig und bei verlorener Antwort nicht blind wiederholt, Gmail-Versand.\n";

// --- Bondrucker: aus = abgelehnt; Samba-Fehler verständlich, ohne Rohdaten; einmal drucken, verlorene Antwort nicht blind wiederholen ---
$app->db->query('DROP TABLE receipt_prints');
$app->db->query('PRAGMA user_version=2');
$app->db->migrate();
$bon = ['payment_id' => $zahlung['id'], 'request_id' => App::id()];
abgelehnt(fn() => $app->receiptPrint($besuch, $bon), 'Druck trotz ausgeschaltetem Bondrucker');
$druckWerte = $werte;
$druckWerte['printing'] = ['enabled' => true, 'share' => '//druckserver.example.org/Bon', 'width_dots' => 420, 'cut' => true];
$druckConfig = new Config($druckWerte);
$drucker = new DruckerNachbau($druckConfig);
$druckApp = new App($druckConfig, $netz, null, $drucker);
$samba = new class($druckConfig) extends ReceiptPrinter {
    public array $ergebnis = [];
    protected function transfer(string $data): array { return $this->ergebnis; }
};
$protokoll = $werte['app']['state_dir'] . '/druck-test.log';
$bisher = ini_get('error_log');
ini_set('error_log', $protokoll);
try {
    foreach (['STDOUT', 'STDERR'] as $kanal) {
        $samba->ergebnis = Command::run([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', 'fwrite(' . $kanal . ', "NT_STATUS_ACCESS_DENIED opening remote file VERTRAULICHER-INHALT"); exit(1);'], '');
        $meldung = abgelehnt(fn() => $samba->send('bon'), 'Fehlgeschlagene Übergabe an Samba angenommen')->getMessage();
        pruefe(str_contains($meldung, 'NT_STATUS_ACCESS_DENIED') && !str_contains($meldung, 'VERTRAULICHER-INHALT'), "Samba-Meldung ($kanal) ohne Statuscode oder mit Rohdaten");
    }
    $samba->ergebnis = ['code' => 2, 'output' => '', 'stderr' => 'VERTRAULICHER-INHALT'];
    pruefe(str_contains(abgelehnt(fn() => $samba->send('bon'), 'Samba-Fehler ohne Statuscode angenommen')->getMessage(), 'Exit-Code 2'), 'Exit-Code fehlt in der Meldung');
    $samba->ergebnis = ['code' => 0, 'output' => '', 'stderr' => 'nur ein Hinweis'];
    $samba->send('bon');
    pruefe(!str_contains((string)@file_get_contents($protokoll), 'VERTRAULICHER-INHALT'), 'Samba-Rohdaten im Protokoll');
} finally {
    ini_set('error_log', (string)$bisher);
}
pruefe($druckApp->receiptPrint($besuch, $bon)['status'] === 'submitted', 'Bon nicht an den Drucker übergeben');
$druckApp->receiptPrint($besuch, $bon);
pruefe($drucker->auftraege === 1, 'Gleicher Bon zweimal gedruckt');
$drucker->verloren = true;
$bon['request_id'] = App::id();
pruefe($druckApp->receiptPrint($besuch, $bon)['status'] === 'unknown', 'Verlorene Druckerantwort als Erfolg gewertet');
$druckApp->receiptPrint($besuch, $bon);
pruefe($drucker->auftraege === 2, 'Unklarer Druck blind wiederholt');
$drucker->verloren = false;
$bon['request_id'] = App::id();
pruefe($druckApp->receiptPrint($besuch, $bon)['status'] === 'submitted', 'Bewusster Nachdruck nicht möglich');
abgelehnt(fn() => $druckApp->receiptPrint(['id' => App::id()] + $besuch, $bon), 'Bon über fremden Besuch gedruckt');
$app->db->query("UPDATE payments SET payment_status='pending' WHERE id=?", [$zahlung['id']]);
abgelehnt(fn() => $druckApp->receiptPrint($besuch, ['payment_id' => $zahlung['id'], 'request_id' => App::id()]), 'Bon vor bestätigter Zahlung gedruckt');
$app->db->query("UPDATE payments SET payment_status='successful' WHERE id=?", [$zahlung['id']]);
pruefe(zahlungZeile($app, $zahlung['id']) === $festgehalten, 'Druck verändert die Zahlung');
pruefe([$netz->schreibend('api.sumup.com'), $netz->schreibend('t2med.example.org')] === $posts, 'Druck schreibt bei SumUp oder T2med');
echo "OK: Bondrucker – ausgeschaltet, Samba-Meldungen ohne Rohdaten, einmal drucken, verlorene Antwort, Nachdruck, fremder Besuch, unbezahlte Zahlung.\n";

// --- Datensparsamkeit gegenüber SumUp; Akteneintrag: Ablehnung, verlorene Antwort, bestätigte Wiederholung ---------------------
foreach ($netz->aufrufe as [$methode, $adresse, $koerper]) {
    if (!str_contains($adresse, 'api.sumup.com')) continue;
    $text = (string)json_encode($koerper, JSON_UNESCAPED_UNICODE);
    foreach (['Reiseberatung', 'Befunde', 'Max', 'Mustermann', 'pat-77'] as $wort) pruefe(!str_contains($text, $wort), 'Patientendaten an SumUp: ' . $wort);
}
$netz->akte = 'ablehnen';
pruefe($app->document($besuch, $zahlung['id'])['doc_status'] === 'failed', 'Klare Ablehnung durch T2med nicht als Fehler gemeldet');
$netz->akte = 'verloren';
pruefe($app->document($besuch, $zahlung['id'])['doc_status'] === 'unknown', 'Verlorene Antwort von T2med als klarer Fehler gewertet');
$schreibvorgaenge = $netz->schreibend('t2med.example.org');
$app->document($besuch, $zahlung['id']);
pruefe($netz->schreibend('t2med.example.org') === $schreibvorgaenge, 'Ungeklärter Akteneintrag blind wiederholt');
$netz->akte = 'ok';
pruefe($app->document($besuch, $zahlung['id'], true)['doc_status'] === 'written', 'Bestätigte Wiederholung schreibt nicht');
pruefe($netz->schreibend('t2med.example.org') === $schreibvorgaenge + 1, 'Bestätigte Wiederholung nicht genau einmal geschrieben');
// „Ja“ (steht schon in T2med): nur abschließen, nichts schreiben; ohne offene Frage abgelehnt
$app->db->query("UPDATE payments SET doc_status = 'writing' WHERE id = ?", [$zahlung['id']]);
$nach = $app->document($besuch, $zahlung['id'], steht: true);
pruefe($nach['doc_status'] === 'written' && $netz->schreibend('t2med.example.org') === $schreibvorgaenge + 1, '„Ja“ schreibt noch einmal');
$app->db->query("UPDATE payments SET doc_status = 'failed' WHERE id = ?", [$zahlung['id']]);
try { $app->document($besuch, $zahlung['id'], steht: true); pruefe(false, '„Ja“ ohne offene Frage angenommen'); } catch (\PraxisherzKasse\Problem) {}
$app->db->query("UPDATE payments SET doc_status = 'written' WHERE id = ?", [$zahlung['id']]);
pruefe($netz->undokumentiert === [], 'Nicht dokumentierte T2med-Funktion: ' . implode(', ', $netz->undokumentiert));
pruefe(($netz->letzterEintrag['resourceType'] ?? '') === 'Observation' && !str_contains((string)json_encode($netz->letzterEintrag), $token), 'Akteneintrag ist keine Observation oder enthält den Zugang');
echo "OK: Keine Patientendaten an SumUp; Akteneintrag bei Ablehnung, verlorener Antwort und bestätigter Wiederholung; nur dokumentierte T2med-Funktionen.\n";
