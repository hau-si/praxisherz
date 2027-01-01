<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente, E-Mail an Patienten: Weg je Entwurf (Drucker, Ordner, Umschalter), Patient, ZIP und PDF mit Passwort, E-Mail über den
// Nachrichten-Ausgang (nachgestellt), SMS mit dem Passwort erst nach verschickter E-Mail, Fehler, noch einmal senden. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Faxen, Patientenpost, PatientenpostAnsicht, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf'] as $p) if (!is_executable($p)) { echo "dokumente: E-Mail an Patienten übersprungen ($p fehlt)\n"; exit(0); }
if (!class_exists(ZipArchive::class) || !defined('ZipArchive::EM_AES_256')) { echo "dokumente: E-Mail an Patienten übersprungen (php-zip fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-pp-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten', 'zip'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
$verbindung = fn(bool $mail, bool $sms, int $rueck = 5) => file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'mail' => $mail, 'sms' => $sms], 'texte' => ['rueck' => $rueck]]));
/** Dauer von „Rückgängig“ in der Basis (0 = aus); $k liest die Verbindung neu. */
$rueck = static function (int $s) use (&$k, $verbindung, $dir): void {
    $verbindung(true, true, $s);
    $GLOBALS['dk_test_modul'] = $k = new PraxisherzModul('dokumente', ['PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
};
$verbindung(true, true);
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/austausch";
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
// Patientenverzeichnis der Basis (nachgestellt): für die bisherigen Abläufe hat der Patient schriftlich eingewilligt
$zentral = ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'dokumente' => 'mail', 'email' => '', 'handy' => '', 'passwort' => '', 'anfrage' => 0, 'anfrage_stand' => ''];
Patientenpost::$verzeichnis = static function () use (&$zentral): array { return $zentral; };
mkdir("$dir/patienten-spool", 0770);
PraxisherzPatienten::$meldungen = "$dir/patienten-spool";
$meldungen = static function () use ($dir): array {
    $o = [];
    foreach (glob("$dir/patienten-spool/*.json") ?: [] as $f) { $o[] = json_decode((string)file_get_contents($f), true); unlink($f); }
    return $o;
};
$brief = dk_text_pdf([['Laborbefund', 'Herrn Max Mustermann, geb. 01.04.1970', 'HbA1c 6,1 %']]);

/** Nachgestellter Nachrichten-Dienst der Basis: Auftrag erledigen (gesendet oder Fehler), Anhang mitnehmen. */
function nachricht_fertig(string $ausgang, string $job, string $stand, string $meldung = ''): array {
    $a = json_decode((string)file_get_contents("$ausgang/$job.json"), true);
    $anhang = is_file("$ausgang/$job.anhang") ? (string)file_get_contents("$ausgang/$job.anhang") : '';
    unlink("$ausgang/$job.json"); @unlink("$ausgang/$job.anhang");
    file_put_contents("$ausgang/$job.ergebnis", json_encode(['stand' => $stand, 'meldung' => $meldung, 'zeit' => time()]));
    return [$a, $anhang];
}
// --- Weg folgt Drucker und Ordner ---
$fax = Faxen::druckAblegen('vFax', $brief, 'Laborauftrag');
$mail = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Laborbefund Mustermann');
check(Faxen::eins($fax)['weg'] === 'fax' && Faxen::eins($mail)['weg'] === 'mail' && Faxen::eins($mail)['herkunft'] === 'vPatient', 'Drucker vPatient ⇒ Weg E-Mail');
file_put_contents(Speicher::ordner('patientenablage') . '/Befund.pdf', $brief);
file_put_contents(Speicher::ordner('faxablage') . '/Auftrag.pdf', $brief);
touch(Speicher::ordner('patientenablage') . '/Befund.pdf', time() - 10);
touch(Speicher::ordner('faxablage') . '/Auftrag.pdf', time() - 10);
check(Faxen::ordnerHolen() === 2, 'beide Ordner übernommen');
$wege = array_column(Faxen::liste('offen'), 'weg', 'titel');
$quellen = array_column(Faxen::liste('offen'), 'quelle', 'titel');
check($wege['Befund'] === 'mail' && $wege['Auftrag'] === 'fax' && $quellen['Befund'] === 'patientordner', 'Ordner „Patienten-Ausgang“ ⇒ E-Mail, „Fax-Ausgang“ ⇒ Fax');
// Umschalten
Patientenpost::wegSetzen($fax, 'mail', 'Anna Muster');
check(Faxen::eins($fax)['weg'] === 'mail' && Faxen::eins($fax)['name'] === '', 'Fax ⇒ E-Mail');
Patientenpost::wegSetzen($fax, 'fax', 'Anna Muster');
check(Faxen::eins($fax)['weg'] === 'fax', 'zurück zu Fax');
wirft(fn() => Patientenpost::wegSetzen($fax, 'brief', 'x'), 'unbekannter Weg');
check(str_contains(wirft(fn() => Faxen::senden($mail, [['name' => 'Labor', 'nummer' => '030 9876543']], [], $anna), 'E-Mail-Entwurf nicht faxen'), 'E-Mail'), 'E-Mail-Entwurf wird nicht gefaxt');

// --- Patient ---
check(str_contains(wirft(fn() => Patientenpost::senden($k, $mail, ['email' => 'max@example.org', 'passwort' => 'geb'], $anna), 'ohne Patient'), 'Patienten'), 'ohne Patient kein Versand');
wirft(fn() => Patientenpost::patientSetzen($mail, ['nachname' => 'Mustermann', 'geburtsdatum' => '1970-99'], 'x'), 'Geburtsdatum falsch');
Patientenpost::patientSetzen($mail, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '12345', 'quelle' => 'telefonbuch'], 'Anna Muster');
$f = Faxen::eins($mail);
check($f['name'] === 'Max Mustermann' && Patientenpost::patient($f)['geburtsdatum'] === '1970-04-01', 'Patient gesetzt');
$ohne = Faxen::entwurf($brief, 'upload', 'Attest', 'Anna Muster', [], false, '', 'mail', ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '02.03.1980']);
check(Faxen::eins($ohne)['name'] === 'Erika Beispiel' && Patientenpost::patient(Faxen::eins($ohne))['geburtsdatum'] === '1980-03-02', 'Entwurf mit Patient');

// --- Verschlüsseln ---
$zip = Patientenpost::zip($brief, 'Dokument.pdf', 'geheim123456');
file_put_contents("$dir/zip/a.zip", $zip);
$z = new ZipArchive();
check($z->open("$dir/zip/a.zip") === true && $z->getFromName('Dokument.pdf') === false, 'ZIP ohne Passwort nicht lesbar');
$z->setPassword('geheim123456');
check($z->getFromName('Dokument.pdf') === $brief && $z->statName('Dokument.pdf')['encryption_method'] === ZipArchive::EM_AES_256, 'ZIP mit Passwort: AES-256, PDF unverändert');
$z->close();
$pdf = Patientenpost::pdfVerschluesseln($brief, '01041970');
check(str_contains($pdf, '/Encrypt') && !str_contains($pdf, 'HbA1c'), 'PDF verschlüsselt');
check(Patientenpost::geburtPasswort('1970-04-01') === '01041970' && strlen(Patientenpost::passwort()) === Patientenpost::LAENGE, 'Passwörter');
check(!glob(Speicher::ordner('arbeit') . '/pp-*'), 'keine Zwischendateien');

// --- Senden: ZIP, Passwort per SMS ---
$verbindung(false, true);
check(str_contains(wirft(fn() => Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip'], $anna), 'ohne E-Mail der Basis'), 'nicht eingerichtet'), 'E-Mail der Basis fehlt');
$verbindung(true, true);
check(str_contains(wirft(fn() => Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '030 1234567', 'passwort' => 'sms', 'form' => 'zip'], $anna), 'Festnetz'), 'Handynummer'), 'Festnetz ist keine Handynummer');
check(Patientenpost::daten(Faxen::eins($mail))['handy'] === '030 1234567', 'Eingabe bleibt nach Fehler stehen');
Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip'], $anna);
$f = Faxen::eins($mail);
$d = Patientenpost::daten($f);
check($f['status'] === 'wartet' && $f['stand'] === 'mail' && $f['geheim'] !== '' && !str_contains((string)$f['mail'], $k->entschluesseln((string)$f['geheim'], 'patientenpost')), 'unterwegs, Passwort nur verschlüsselt');
$pw = $k->entschluesseln((string)$f['geheim'], 'patientenpost');
[$auftrag, $anhang] = nachricht_fertig("$dir/nachrichten", $d['mail_job'], 'gesendet', 'E-Mail verschickt.');
check($auftrag['an'] === ['max.mustermann@example.org'] && $auftrag['anhang'] === ['name' => 'Dokument ' . date('d.m.Y') . '.zip', 'typ' => 'application/zip'], 'E-Mail-Auftrag mit Anhang');
foreach (['Mustermann', 'Laborbefund', 'HbA1c', $pw] as $nie) check(!str_contains(json_encode($auftrag, JSON_UNESCAPED_UNICODE), $nie), "E-Mail nennt nicht $nie");
check(str_contains($auftrag['text'], 'per SMS') && str_contains($auftrag['text'], 'Praxis Dr. Beispiel'), 'Text der E-Mail');
file_put_contents("$dir/zip/b.zip", $anhang);
$z = new ZipArchive(); $z->open("$dir/zip/b.zip"); $z->setPassword($pw);
check($z->getFromName('Dokument ' . date('d.m.Y') . '.pdf') === $brief, 'Anhang lässt sich mit dem Passwort öffnen');
$z->close();
// E-Mail verschickt ⇒ SMS mit dem Passwort; erst dann wird das Passwort gelöscht
check(Patientenpost::abgleichen($k) === 0, 'SMS unterwegs, noch nicht fertig');
$f = Faxen::eins($mail);
check($f['stand'] === 'sms' && $f['geheim'] === '', 'SMS abgelegt, Passwort gelöscht');
[$sms] = nachricht_fertig("$dir/nachrichten", Patientenpost::daten($f)['sms_job'], 'gesendet', 'SMS verschickt.');
check($sms['an'] === '+491701234567' && str_contains($sms['text'], $pw) && str_starts_with($sms['text'], 'Praxis Dr. Beispiel:'), 'SMS mit Passwort');
check(Patientenpost::abgleichen($k) === 1 && Faxen::eins($mail)['status'] === 'gesendet', 'gesendet');
wirft(fn() => Faxen::erneut($mail, $anna), 'E-Mail nicht als Fax erneut senden');

// --- Passwort = Geburtsdatum, PDF ---
Patientenpost::nochmal($mail, 'Anna Muster');
check(Faxen::eins($mail)['status'] === 'entwurf', 'noch einmal: Entwurf');
Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '', 'passwort' => 'geb', 'form' => 'pdf'], $anna);
$f = Faxen::eins($mail);
check($f['geheim'] === '', 'Geburtsdatum: nichts zu merken');
[$auftrag, $anhang] = nachricht_fertig("$dir/nachrichten", Patientenpost::daten($f)['mail_job'], 'gesendet');
check($auftrag['anhang']['typ'] === 'application/pdf' && str_contains($anhang, '/Encrypt') && str_contains($auftrag['text'], 'TTMMJJJJ'), 'PDF mit Geburtsdatum');
check(Patientenpost::abgleichen($k) === 1 && Faxen::eins($mail)['status'] === 'gesendet' && !glob("$dir/nachrichten/*.json"), 'ohne SMS gleich fertig');

// --- Fehler: E-Mail scheitert; E-Mail geht, SMS scheitert ---
Patientenpost::nochmal($mail, 'Anna Muster');
Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip'], $anna);
nachricht_fertig("$dir/nachrichten", Patientenpost::daten(Faxen::eins($mail))['mail_job'], 'fehler', 'Versand fehlgeschlagen: Server antwortet nicht');
check(Patientenpost::abgleichen($k) === 1 && Faxen::eins($mail)['status'] === 'fehler' && str_contains(Faxen::eins($mail)['fehlertext'], 'Server antwortet nicht') && Faxen::eins($mail)['geheim'] === '', 'E-Mail gescheitert: Fehler, kein Passwort übrig, keine SMS');
check(!glob("$dir/nachrichten/*.json"), 'keine SMS ohne E-Mail');
Patientenpost::nochmal($mail, 'Anna Muster');
Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip'], $anna);
nachricht_fertig("$dir/nachrichten", Patientenpost::daten(Faxen::eins($mail))['mail_job'], 'gesendet');
Patientenpost::abgleichen($k);
nachricht_fertig("$dir/nachrichten", Patientenpost::daten(Faxen::eins($mail))['sms_job'], 'fehler', 'seven.io nicht erreichbar');
check(Patientenpost::abgleichen($k) === 1 && Faxen::eins($mail)['status'] === 'fehler' && str_contains(Faxen::eins($mail)['fehlertext'], 'SMS mit dem Passwort nicht'), 'SMS gescheitert: deutlich gemeldet');
Faxen::loeschen($ohne);
check(Faxen::eins($ohne) === null, 'Entwurf löschbar');
// Faxe unterwegs werden vom Fax-Abgleich nicht angefasst, E-Mails nicht von ihm verworfen
Patientenpost::nochmal($mail, 'Anna Muster');
Patientenpost::senden($k, $mail, ['email' => 'max.mustermann@example.org', 'passwort' => 'geb', 'form' => 'zip'], $anna);
Faxen::abgleichen();
check(Faxen::eins($mail)['status'] === 'wartet', 'Fax-Abgleich lässt E-Mails in Ruhe');
check(str_contains(wirft(fn() => Faxen::loeschen($mail), 'unterwegs löschen'), 'gerade verschickt'), 'unterwegs nicht löschbar');

// --- Einwilligung laut Patientenverzeichnis der Basis ---
$meldungen();
$ew = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Beispiel');
$zentral = ['einw' => '', 'einw_quelle' => '', 'dokumente' => '', 'email' => 'erika@example.org', 'handy' => '+491701112223', 'passwort' => 'geb', 'anfrage' => 0, 'anfrage_stand' => ''];
Patientenpost::patientSetzen($ew, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '12.05.1985', 'quelle' => 'telefonbuch'], 'Anna Muster');
$ewD = Patientenpost::daten(Faxen::eins($ew));
check($ewD['email'] === 'erika@example.org' && $ewD['handy'] === '+491701112223' && $ewD['passwort'] === 'geb', 'E-Mail, Handy und Passwortweg aus dem Verzeichnis vorbelegt');
$s = PatientenpostAnsicht::rechts(Faxen::eins($ew), $k);
check(str_contains($s, 'Keine schriftliche Einwilligung') && str_contains($s, 'name="muendlich"') && !str_contains($s, 'name="dann" value="einwilligung"'), 'Warnung und Haken; ohne Modul Fragebogen kein Knopf');
check(str_contains(wirft(fn() => Patientenpost::senden($k, $ew, ['email' => 'erika@example.org', 'passwort' => 'geb', 'form' => 'zip'], $anna), 'ohne Einwilligung'), 'nicht schriftlich'), 'ohne Einwilligung nicht ohne Haken');
// Ein Klick: Fragebogen zur Einwilligung anfordern (die Basis merkt es, das Modul Fragebogen schickt)
$kf = new PraxisherzModul('dokumente', ['PRAXISHERZ_MENUE' => rawurlencode(json_encode(['apps' => ['/fragebogen/' => 'Fragebogen'], 'ids' => ['/fragebogen/' => 'fragebogen']]))], "$dir/verbindungen", "$dir/schluessel");
check(str_contains(PatientenpostAnsicht::rechts(Faxen::eins($ew), $kf), 'name="dann" value="einwilligung"'), 'Knopf „Fragebogen zur Einwilligung schicken“');
Patientenpost::einwilligungAnfordern($ew, [], $anna);
$m = $meldungen();
check(count($m) === 1 && $m[0]['anfordern'] === true && $m[0]['email'] === 'erika@example.org' && $m[0]['patient']['geburtsdatum'] === '1985-05-12' && $m[0]['wer'] === 'Anna Muster', 'Anforderung an die Basis: ' . json_encode($m));
check(Patientenpost::anforderungRest($k, Faxen::eins($ew)) === 5 && Patientenpost::anforderungRest($k, Faxen::eins($ew), time() + 7) === 0, 'Rückgängig nur kurz');
check(str_contains(wirft(fn() => Patientenpost::anforderungZurueck($k, $ew, $anna, time() + 30), 'zu spät'), 'Zu spät') && $meldungen() === [], 'zu spät: nichts gemeldet');
$rueck(0);
check(Patientenpost::anforderungRest($k, Faxen::eins($ew)) === 0 && str_contains(wirft(fn() => Patientenpost::anforderungZurueck($k, $ew, $anna), 'ausgeschaltet'), 'Zu spät'), 'Rückgängig ausgeschaltet: kein Knopf, kein Zurück');
$rueck(20);
check(Patientenpost::anforderungRest($k, Faxen::eins($ew)) === 20 && Patientenpost::anforderungRest($k, Faxen::eins($ew), time() + 15) >= 5, 'Dauer aus der Basis');
$rueck(5);
Patientenpost::anforderungZurueck($k, $ew, $anna);
$m = $meldungen();
check(count($m) === 1 && $m[0]['anfordern'] === false && Patientenpost::anforderungRest($k, Faxen::eins($ew)) === 0, 'Rückgängig an die Basis');
Patientenpost::einwilligungAnfordern($ew, [], $anna); $meldungen();
$zentral['anfrage'] = time();
check(str_contains(PatientenpostAnsicht::rechts(Faxen::eins($ew), $kf), 'angefordert am') && !str_contains(PatientenpostAnsicht::rechts(Faxen::eins($ew), $kf), 'name="dann" value="einwilligung"'), 'angefordert: kein zweiter Knopf');
// Mündlich zugestimmt: geht raus, die Basis vermerkt die mündliche Einwilligung mit Namen
Patientenpost::senden($k, $ew, ['email' => 'erika@example.org', 'passwort' => 'geb', 'form' => 'zip', 'muendlich' => '1'], $anna);
$m = $meldungen();
check(Faxen::eins($ew)['status'] === 'wartet' && count($m) === 1 && $m[0]['einwilligung'] === 'ja' && $m[0]['einw_quelle'] === 'muendlich' && $m[0]['wer'] === 'Anna Muster', 'mündlich: gesendet und gemeldet: ' . json_encode($m));
// Nach der Antwort auf den Fragebogen geht das Dokument von selbst hinaus, so wie der Patient es gewählt hat
$offen = ['einw' => '', 'einw_quelle' => '', 'einw_zeit' => 0, 'dokumente' => '', 'email' => 'erika@example.org', 'handy' => '', 'passwort' => '', 'anfrage' => 0, 'anfrage_stand' => ''];
$warten = static function (string $titel) use (&$zentral, $offen, $brief, $anna, $meldungen): int {
    $zentral = $offen;
    $id = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, $titel);
    Patientenpost::patientSetzen($id, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '12.05.1985', 'quelle' => 'telefonbuch'], 'Anna Muster');
    Patientenpost::einwilligungAnfordern($id, ['email' => 'erika@example.org', 'passwort' => 'geb', 'form' => 'pdf'], $anna, 'Praxis Dr. Beispiel');
    $meldungen();
    return $id;
};
$w1 = $warten('Befund wartet');
check(Patientenpost::wartet(Faxen::eins($w1))['wer'] === 'Anna Muster' && str_contains(PatientenpostAnsicht::rechts(Faxen::eins($w1), $kf), 'Wartet auf die Antwort des Patienten'), 'wartet und zeigt es');
foreach ([['einw' => 'geschickt', 'einw_quelle' => 'fragebogen', 'einw_zeit' => time()], ['einw' => 'ja', 'einw_quelle' => 'muendlich', 'einw_zeit' => time()], ['einw' => 'nein', 'einw_quelle' => 'fragebogen', 'einw_zeit' => time() - 86400], ['dokumente' => 'nein']] as $x) {
    $zentral = $x + $offen;
    Patientenpost::abgleichen($k);
    check(Faxen::eins($w1)['status'] === 'entwurf' && Patientenpost::wartet(Faxen::eins($w1)) !== null, 'ohne neue schriftliche Antwort wartet es weiter: ' . json_encode($x));
}
$zentral = ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'einw_zeit' => time(), 'dokumente' => 'mail', 'email' => 'neu@example.org', 'handy' => '+491701112223', 'passwort' => 'sms'] + $offen;
$ohnePraxis = new PraxisherzModul('dokumente', [], "$dir/verbindungen", "$dir/schluessel");       // Dienst im Hintergrund kennt den Namen der Praxis nicht
Patientenpost::abgleichen($ohnePraxis);
$f1 = Faxen::eins($w1); $d1 = Patientenpost::daten($f1); $n1 = count(glob("$dir/nachrichten/*.json") ?: []);
check($f1['status'] === 'wartet' && $d1['an'] === 'neu@example.org' && $d1['passwort'] === 'sms' && $d1['form'] === 'pdf' && $d1['praxis'] === 'Praxis Dr. Beispiel' && $f1['von'] === 'Anna Muster', 'von selbst gesendet wie gewählt: ' . json_encode($d1));
Patientenpost::abgleichen($ohnePraxis);
check(count(glob("$dir/nachrichten/*.json") ?: []) === $n1, 'nur einmal');
$meldungen();
// Abgelehnt: bleibt Entwurf mit Hinweis
$w2 = $warten('Befund abgelehnt');
$zentral = ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'einw_zeit' => time(), 'dokumente' => 'nein'] + $offen;
Patientenpost::abgleichen($k);
$f2 = Faxen::eins($w2);
check($f2['status'] === 'entwurf' && Patientenpost::wartet($f2) === null && str_contains(PatientenpostAnsicht::rechts($f2, $kf), 'nicht per E-Mail. Bitte in der Praxis') && str_contains((string)json_encode(Faxen::hinweise('/dokumente'), JSON_UNESCAPED_UNICODE), '1 Dokument ging nicht von selbst'), 'abgelehnt: Hinweis, nichts verschickt');
Faxen::loeschen($w2);
// Zugestimmt, aber für die gewählte SMS fehlt die Handynummer: Hinweis, kein anderer Weg
$w3 = $warten('Befund ohne Handy');
$zentral = ['einw' => 'ja', 'einw_quelle' => 'signatur', 'einw_zeit' => time(), 'dokumente' => 'mail', 'passwort' => 'sms'] + $offen;
Patientenpost::abgleichen($k);
check(Faxen::eins($w3)['status'] === 'entwurf' && str_contains(Patientenpost::warteFehler(Faxen::eins($w3)), 'Handynummer'), 'es fehlt etwas: ' . Patientenpost::warteFehler(Faxen::eins($w3)));
Faxen::loeschen($w3);
// Abgebrochen, anderer Patient, anderer Weg: geht nicht mehr von selbst hinaus
foreach ([fn($i) => Patientenpost::nichtVonSelbst($i, $anna), fn($i) => Patientenpost::patientSetzen($i, ['nachname' => 'Anders', 'vorname' => 'Max'], 'Anna Muster'), fn($i) => Patientenpost::wegSetzen($i, 'fax', 'Anna Muster'), fn($i) => Patientenpost::anforderungZurueck($k, $i, $anna)] as $nr => $tun) {
    $w4 = $warten('Befund Abbruch');
    $tun($w4);
    $zentral = ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'einw_zeit' => time(), 'dokumente' => 'mail', 'passwort' => 'geb'] + $offen;
    Patientenpost::abgleichen($k);
    check(Faxen::eins($w4)['status'] === 'entwurf', "nicht mehr von selbst ($nr)");
    Faxen::loeschen($w4);
}
$meldungen();
// „Rückgängig“: Die E-Mail bleibt kurz liegen; zurückgenommen ist der Eintrag wieder derselbe Entwurf
$rg = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Rückgängig');
Patientenpost::patientSetzen($rg, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '12.05.1985'], 'Berta Vorher');
$vorher = Faxen::eins($rg);
$eingabe = ['email' => 'erika@example.org', 'handy' => '0170 1112223', 'passwort' => 'sms', 'form' => 'pdf', 'muendlich' => '1'];
$da = glob("$dir/nachrichten/*") ?: [];
Patientenpost::senden($k, $rg, $eingabe, $anna, $k->rueckWarten());
$f = Faxen::eins($rg);
$job = Patientenpost::daten($f)['mail_job'];
$a = json_decode((string)file_get_contents("$dir/nachrichten/$job.json"), true);
check($k->rueckWarten() === 12 && $a['ab'] >= time() + 10 && Patientenpost::rueckRest($k, $f) === 5 && Patientenpost::rueckRest($k, $f, time() + 7) === 0, 'E-Mail wartet, Knopf nur kurz');
check(Patientenpost::abgleichen($k) >= 0 && Faxen::eins($rg)['status'] === 'wartet', 'Abgleich wartet mit');
$meldungen();
Patientenpost::zuruecknehmen($k, $rg, $anna);
$f = Faxen::eins($rg);
$d = Patientenpost::daten($f);
check($f['status'] === 'entwurf' && $f['stand'] === '' && $f['geheim'] === '' && $d['mail_job'] === '' && $f['von'] === $vorher['von'] && (int)$f['auftrag_zeit'] === (int)$vorher['auftrag_zeit']
    && [$d['email'], $d['handy'], $d['passwort'], $d['form']] === ['erika@example.org', '+491701112223', 'sms', 'pdf'], 'wieder Entwurf mit denselben Angaben: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
$vl = Faxen::verlauf($f);
check(end($vl)['t'] === 'Zurückgenommen, nicht verschickt' && (glob("$dir/nachrichten/*") ?: []) === $da && $meldungen() === [], 'nichts mehr im Ausgang (auch kein Anhang), Einwilligung bleibt');
wirft(fn() => Patientenpost::zuruecknehmen($k, $rg, $anna), 'zweimal zurücknehmen');
// Abgleich (Ausgang offen, Minutendienst) genau während des Zurücknehmens: Er hat den Eintrag noch als „unterwegs“ gelesen – der Entwurf bleibt trotzdem.
// Nachgestellt: Während er den ersten Eintrag speichert, stellt ein Auslöser der Datenbank den zweiten auf Entwurf (wie zuruecknehmen in einer anderen Anfrage).
$zwei = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Zweiter Befund');
Patientenpost::patientSetzen($zwei, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '12.05.1985'], 'Anna Muster');
foreach ([$rg, $zwei] as $i) {
    Patientenpost::senden($k, $i, $eingabe, $anna, $k->rueckWarten());
    check($k->nachrichtZurueck(Patientenpost::daten(Faxen::eins($i))['mail_job']), 'Auftrag gelöscht, Eintrag steht noch auf unterwegs');
}
$ohneJob = Speicher::pdo()->quote((string)json_encode(['mail_job' => ''] + json_decode(Faxen::eins($zwei)['mail'], true)));
Speicher::pdo()->exec("CREATE TEMP TRIGGER rennen AFTER UPDATE ON main.faxe WHEN NEW.id = $rg AND NEW.status = 'fehler' BEGIN UPDATE faxe SET status = 'entwurf', stand = '', geheim = '', mail = $ohneJob WHERE id = $zwei; END");
$n = Patientenpost::abgleichen($k);
Speicher::pdo()->exec('DROP TRIGGER rennen');
$f = Faxen::eins($zwei);
check($n === 1 && Faxen::eins($rg)['status'] === 'fehler', 'verlorener Auftrag bleibt ein Fehler');
check($f['status'] === 'entwurf' && $f['fehlertext'] === '' && !str_contains((string)$f['verlauf'], 'nicht verschickt'), 'Abgleich während des Zurücknehmens: kein Fehler');
Faxen::loeschen($zwei);
Patientenpost::nochmal($rg, 'Anna Muster');
$meldungen();
// Zu spät: schon verschickt – der Eintrag bleibt unterwegs
Patientenpost::senden($k, $rg, $eingabe, $anna, $k->rueckWarten());
nachricht_fertig("$dir/nachrichten", Patientenpost::daten(Faxen::eins($rg))['mail_job'], 'gesendet');
check(str_contains(wirft(fn() => Patientenpost::zuruecknehmen($k, $rg, $anna), 'schon verschickt'), 'Zu spät') && Faxen::eins($rg)['status'] === 'wartet' && Faxen::eins($rg)['geheim'] !== '', 'zu spät: nichts geändert');
Patientenpost::abgleichen($k);
nachricht_fertig("$dir/nachrichten", Patientenpost::daten(Faxen::eins($rg))['sms_job'], 'gesendet');
Patientenpost::abgleichen($k);
check(Faxen::eins($rg)['status'] === 'gesendet', 'danach wie immer zu Ende');
// Ohne Wartezeit (0 = aus): Auftrag ohne „ab“, kein Knopf
Patientenpost::nochmal($rg, 'Anna Muster');
Patientenpost::senden($k, $rg, $eingabe, $anna);
$f = Faxen::eins($rg);
check(!isset(json_decode((string)file_get_contents("$dir/nachrichten/" . Patientenpost::daten($f)['mail_job'] . '.json'), true)['ab']) && Patientenpost::rueckRest($k, $f) === 0, 'ausgeschaltet: sofort wie bisher');
wirft(fn() => Patientenpost::zuruecknehmen($k, $rg, $anna), 'ohne Wartezeit nicht zurückzunehmen');
$meldungen();
// Verzeichnis ohne eigenes Handyfeld: erste Handynummer unter den Telefonnummern (aus dem Telefonbuch eingelesen)
$zentral = ['handy' => '', 'email' => '', 'telefone' => ['030 1234567', '0171 2223334']] + $zentral;
check((Patientenpost::zentral(['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1985-05-12', 'nummer' => ''])['handy'] ?? '') === '+491712223334', 'Handy aus den Telefonnummern des Verzeichnisses');
$tb = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Telefonbuch');
Patientenpost::patientSetzen($tb, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '12.05.1985', 'quelle' => 'telefonbuch'], 'Anna Muster');
check(Patientenpost::daten(Faxen::eins($tb))['handy'] === '+491712223334', 'Handy aus dem Telefonbuch vorbelegt');
// Erst E-Mail eingetippt (Einwilligungs-Knopf im Senden-Formular), dann Patient: die Eingabe bleibt
$vor = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Hand');
wirft(fn() => Patientenpost::einwilligungAnfordern($vor, ['email' => 'hand@example.org', 'handy' => '0170 5556667'], $anna), 'ohne Patient');
Patientenpost::$verzeichnis = fn(array $p) => null;
Patientenpost::patientSetzen($vor, ['nachname' => 'Neu', 'vorname' => 'Nina', 'geburtsdatum' => '01.02.1990'], 'Anna Muster');
$vd = Patientenpost::daten(Faxen::eins($vor));
check($vd['email'] === 'hand@example.org' && $vd['handy'] === '+491705556667', 'von Hand eingetippte E-Mail und Handynummer bleiben beim Eintragen des Patienten: ' . json_encode($vd));
Patientenpost::$verzeichnis = fn(array $p) => $zentral;
check(str_contains(PatientenpostAnsicht::oben(Faxen::eins($vor)), 'data-dk-pkform') && str_contains(PatientenpostAnsicht::oben(Faxen::eins($vor)), 'Anderer Patient'), 'Patientenleiste oben mit Formular');
// Schriftlich, aber „Dokumente nur in der Praxis“: wieder nur nach Haken
$zentral = ['einw' => 'ja', 'einw_quelle' => 'signatur', 'dokumente' => 'nein'] + $zentral;
check(!Patientenpost::ohneRueckfrage($zentral) && Patientenpost::ohneRueckfrage(['dokumente' => 'mail'] + $zentral), 'Wunsch „nur in der Praxis“ geht vor');
Patientenpost::$verzeichnis = null; PraxisherzPatienten::$meldungen = null;
// Zwei Abgleiche gleichzeitig (Dienst und offene Seite): der zweite tut nichts, sonst ginge die SMS mit dem Passwort zweimal hinaus
$sperre = fopen(Speicher::$data . '/.postabgleich.lock', 'c'); flock($sperre, LOCK_EX);
Speicher::pdo()->prepare("UPDATE faxe SET weg = 'mail', status = 'wartet', stand = 'mail', mail = ? WHERE id = ?")->execute([json_encode(['mail_job' => 'gibtesnicht'] + Patientenpost::daten(Faxen::eins($vor))), $vor]);
check(Patientenpost::abgleichen($k) === 0 && Faxen::eins($vor)['status'] === 'wartet', 'gesperrt: kein zweiter Abgleich');
flock($sperre, LOCK_UN); fclose($sperre);
check(Patientenpost::abgleichen($k) === 1 && Faxen::eins($vor)['status'] === 'fehler', 'danach läuft der Abgleich');

// Entwurf wartet auf die Einwilligung, dann geht die Patientennummer beim Einlesen aus T2med an jemand anderen, und der willigt ein: nichts geht hinaus, schon gar nicht an ihn
$v = \Praxisherz\Core\Verzeichnis::class;
mkdir("$dir/buch"); PraxisherzPatienten::$ordner = "$dir/buch"; PraxisherzPatienten::$meldungen = "$dir/patienten-spool"; PraxisherzPatienten::verzeichnis();
$schreiben = static function (callable $f) use ($v, $dir): void { $v::$ordner = "$dir/buch"; $v::$nurLesen = false; $v::zuruecksetzen(); $f(); PraxisherzPatienten::verzeichnis(); };
$einlesen = static fn(string $zeile) => $schreiben(static function () use ($v, $zeile): void { $v::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat);E-Mail\n$zeile\n"); $v::abgleich(true); });
$einlesen('4711;Pia;Vorher;01.02.1950;;vorher@example.org');
$w = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Vorher');
Patientenpost::patientSetzen($w, ['nachname' => 'Vorher', 'vorname' => 'Pia', 'geburtsdatum' => '01.02.1950', 'nummer' => '4711', 'quelle' => 'telefonbuch'], 'Anna Muster');
Patientenpost::einwilligungAnfordern($w, ['email' => 'vorher@example.org', 'handy' => ''], $anna, 'Praxis Dr. Beispiel');
$meldungen();
$einlesen('4711;Max;Nachfolger;09.09.1980;;nachfolger@example.org');
$schreiben(static fn() => $v::einwilligungSetzen((int)$v::nachPatientennummer('4711')['rid'], 'ja', 'fragebogen', 'Patient', time() + 5, 'email'));
foreach (glob("$dir/nachrichten/*") ?: [] as $f) unlink($f);
Patientenpost::abgleichen($k);
check(Patientenpost::ohneRueckfrage(Patientenpost::zentral(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Nachfolger', 'geburtsdatum' => '1980-09-09'])), 'der Neue hat eingewilligt');
check(Faxen::eins($w)['status'] === 'entwurf' && !glob("$dir/nachrichten/*.json") && Patientenpost::zentral(Patientenpost::patient(Faxen::eins($w))) === null, 'nichts an die andere Person');

// Adresse oder Handynummer eines Heims beim Patienten: vorher sichtbar, nur nach Rückfrage; von selbst nie
$schreiben(static function () use ($v): void {
    $v::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
    $rid = $v::speichern(0, ['nummer' => '4800', 'vorname' => 'Rita', 'nachname' => 'Heim', 'geburt' => '01.01.1935', 'email' => 'station@example.org', 'handy' => '0171 4445556', 'dokumente' => 'mail'], 'patient', 'Test');
    $v::einwilligungSetzen($rid, 'ja', 'fragebogen', 'Patient', time(), 'email');
});
$leeren = static function () use ($dir): void { foreach (glob("$dir/nachrichten/*") ?: [] as $f) unlink($f); };
$rita = ['nachname' => 'Heim', 'vorname' => 'Rita', 'geburtsdatum' => '01.01.1935', 'nummer' => '4800', 'quelle' => 'telefonbuch'];
$h = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund Heim'); Patientenpost::patientSetzen($h, $rita, 'Anna Muster'); $leeren();
$html = PatientenpostAnsicht::rechts(Faxen::eins($h), $k);
check(str_contains($html, 'Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten. Die Handynummer gehört SH Beispiel') && str_contains($html, 'data-frage="Trotzdem dorthin senden?"') && preg_match('/name="fremd" value="([0-9a-f,]+)"/', $html, $mm) === 1, 'steht vor dem Senden da');
$ein = ['email' => 'station@example.org', 'handy' => '0171 4445556', 'passwort' => 'sms', 'form' => 'zip'];
check(str_contains(wirft(fn() => Patientenpost::senden($k, $h, $ein, $anna), 'ohne Rückfrage'), 'Es wurde nichts verschickt') && !glob("$dir/nachrichten/*.json"), 'Formular von früher: nichts geht hinaus');
check(str_contains(wirft(fn() => Patientenpost::senden($k, $h, ['email' => 'Station@example.org', 'handy' => '0170 1234567'] + $ein, $anna), 'umgetippt'), 'gehört SH Beispiel') && !str_contains(wirft(fn() => Patientenpost::senden($k, $h, ['email' => 'rita@example.org', 'passwort' => 'sms'] + $ein, $anna), 'nur die Nummer'), 'E-Mail-Adresse'), 'geprüft wird, was abgeschickt wurde');
Patientenpost::senden($k, $h, $ein + ['fremd' => $mm[1]], $anna);
check(count(glob("$dir/nachrichten/*.json")) === 1 && Faxen::eins($h)['status'] === 'wartet', 'nach der Rückfrage geht es hinaus');
$leeren(); $h2 = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund eigene'); Patientenpost::patientSetzen($h2, $rita, 'Anna Muster');
Patientenpost::senden($k, $h2, ['email' => 'rita@example.org', 'handy' => '0170 1234567'] + $ein, $anna);
check(count(glob("$dir/nachrichten/*.json")) === 1, 'eigene Adresse und Nummer: wie bisher ohne Frage');
$h3 = Faxen::druckAblegen(Patientenpost::DRUCKER, $brief, 'Befund wartet'); Patientenpost::patientSetzen($h3, $rita, 'Anna Muster');
check(str_contains(wirft(fn() => Patientenpost::einwilligungAnfordern($h3, ['email' => 'station@example.org', 'handy' => '0171 4445556'], $anna), 'Fragebogen ans Heim'), 'seine eigene Adresse'), 'der Fragebogen geht nicht ans Heim');
Speicher::pdo()->prepare('UPDATE faxe SET mail = ? WHERE id = ?')->execute([json_encode(['danach' => ['zeit' => time() - 60, 'wer' => 'Anna Muster', 'praxis' => 'Praxis Dr. Beispiel']] + json_decode(Faxen::eins($h3)['mail'], true)), $h3]);
$leeren(); Patientenpost::abgleichen($k);
check(Faxen::eins($h3)['status'] === 'entwurf' && Patientenpost::wartet(Faxen::eins($h3)) === null && str_contains(Patientenpost::warteFehler(Faxen::eins($h3)), 'gehört SH Beispiel') && str_contains(PatientenpostAnsicht::rechts(Faxen::eins($h3), $k), 'nicht von selbst hinaus'), 'von selbst nie: ' . Patientenpost::warteFehler(Faxen::eins($h3)));

echo "dokumente: E-Mail an Patienten ok\n";
