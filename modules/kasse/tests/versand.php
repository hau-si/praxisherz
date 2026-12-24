<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Rechnungsversand: verschlüsselte E-Mail (Passwort per SMS oder Geburtsdatum), Versandweg je Patient, Duplikat per Post, Sammelversand.
// Keine echte Verbindung: Mailserver, SMS und Letterxpress sind nachgestellt; nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{App, Command, Config, Duplikat, HttpClient, Problem, RechnungMail, ReceiptMailer, Settings, Versand};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $fn, string $message, int $http = 0): Problem {
    try { $fn(); } catch (Problem $e) { if ($http && $e->http !== $http) throw new RuntimeException($message . ' (HTTP ' . $e->http . ')'); return $e; }
    throw new RuntimeException($message);
}
final class VsHttp extends HttpClient {
    public array $briefe = [];
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        if (str_contains($url, '/Patient?')) return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => 'patient-1', 'birthDate' => '1980-04-12', 'name' => [['given' => ['Erika'], 'family' => 'Musterfrau']]]];
        check(str_ends_with($url, '/printjobs'), 'Unerwarteter Netzwerkaufruf: ' . $url);
        $this->briefe[] = $body['letter'];
        return ['status' => 200, 'body' => ['status' => 200, 'message' => 'OK', 'data' => ['id' => 4700 + count($this->briefe)]]];
    }
}
final class VsMailer extends ReceiptMailer {
    public array $mails = [];
    public bool $kaputt = false;
    public function sendInvoice(string $email, string $pdf, string $nummer, string $hinweis, bool $zip = false): void {
        if ($this->kaputt) throw new Problem('Der Mailserver hat den Versand nicht bestätigt.', 502);
        $this->mails[] = ['an' => $email, 'pdf' => $pdf, 'nummer' => $nummer, 'hinweis' => $hinweis, 'zip' => $zip];
    }
}
// Verzeichnis der Basis: Für die bisherigen Abläufe hat der Patient schriftlich eingewilligt, aber dort keinen Wunsch hinterlegt.
$schriftlich = ['einw' => 'ja', 'einw_quelle' => 'fragebogen', 'rechnung' => '', 'email' => '', 'handy' => ''];
Versand::$verzeichnis = static fn(): array => $schriftlich;
function werte(array $versand, string $modus = 'mock'): array {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = sys_get_temp_dir() . '/ks-vs-' . bin2hex(random_bytes(6));
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
    $v['mail'] = ['enabled' => true, 'host' => 'mail.example.org', 'port' => 587, 'encryption' => 'starttls', 'username' => '', 'password' => '', 'from_address' => 'praxis@example.org', 'from_name' => 'Praxis Beispiel'];
    $v['letterxpress'] = ['enabled' => true, 'username' => 'praxis-test', 'api_key' => 'lxp-secret-key', 'mode' => 'test', 'duplex' => true];
    $v['versand'] = $versand;
    if ($modus === 'live') {
        $v['sumup'] = ['mode' => 'live', 'api_key' => 'sup_sk_' . str_repeat('a', 32), 'affiliate_key' => 'sup_afk_' . str_repeat('a', 32), 'app_id' => 'de.example.kasse', 'merchant_code' => 'MTEST123', 'reader_id' => 'rdr_' . str_repeat('A', 26)] + $v['sumup'];
    }
    return $v;
}
function besuch(App $app): array {
    $launch = $app->launch(['context_id' => 'test', 'oauth_token' => 'secret-token', 'fhir_base_url' => 'https://t2med.test/aps/fhir/api/r4']);
    parse_str(parse_url($launch['url'], PHP_URL_FRAGMENT), $fragment);
    $exchange = $app->exchange($fragment['launch'], null); $browser = $app->browser($exchange['cookie']);
    return [$app->visit($browser, $exchange['visit_id']), $browser];
}
/** Öffnet das PDF mit dem Passwort und liefert den Text; '' wenn das Passwort nicht passt. */
function pdfText(string $pdf, string $passwort): string {
    $f = tempnam(sys_get_temp_dir(), 'ks-vs-');
    file_put_contents($f, $pdf);
    $aus = []; $code = 0;
    exec('pdftotext -upw ' . escapeshellarg($passwort) . ' ' . escapeshellarg($f) . ' - 2>/dev/null', $aus, $code);
    unlink($f);
    return $code === 0 ? implode("\n", $aus) : '';
}
function loeschen(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
}
$dirs = [];
try {
    $pdf = (string)file_get_contents(__DIR__ . '/fixtures/t2med-beispielrechnung.pdf');
    $klartext = pdfText($pdf, '');
    check(strlen($klartext) > 100, 'Beispielrechnung nicht lesbar (pdftotext fehlt?)');
    $rechnung = ['number' => 'RE2026-0042', 'invoice_date' => '2026-03-15', 'amount_cents' => 4250, 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12'];

    // 1. Bausteine: Passwort, Handynummer, Geburtsdatum, Verschlüsselung.
    $p = RechnungMail::passwort();
    check(strlen($p) === RechnungMail::LAENGE && strspn($p, RechnungMail::ZEICHEN) === strlen($p) && $p !== RechnungMail::passwort(), 'Passwort nicht zufällig oder falsches Format');
    check(RechnungMail::handy('0170 / 123 45 67') === '+491701234567' && RechnungMail::handy('0049 170 1234567') === '+491701234567' && RechnungMail::handy('abc') === '', 'Handynummer falsch vereinheitlicht');
    check(RechnungMail::mobil('0170 1234567') && !RechnungMail::mobil('030 1234567'), 'Mobilnummer falsch erkannt');
    check(RechnungMail::geburtPasswort('1980-04-12') === '12041980', 'Geburtsdatum als Passwort falsch');
    rejects(fn() => RechnungMail::geburtPasswort(''), 'Leeres Geburtsdatum als Passwort', 409);
    $zu = RechnungMail::verschluesseln($pdf, 'geheim-wort 1');
    check(pdfText($zu, 'geheim-wort 1') === $klartext && pdfText($zu, '') === '' && pdfText($zu, 'falsch') === '', 'PDF nicht mit dem Passwort verschlüsselt');
    rejects(fn() => RechnungMail::verschluesseln('kein pdf', 'x'), 'Verschlüsselung ohne PDF', 409);
    // Ubuntu 26.04 erlaubt qpdf (AppArmor) nur Dateien mit der Endung .pdf; Argumente mit dem Passwort kommen über eine Pipe.
    $zwischen = Command::pdfDatei('ks-vs-');
    check(str_ends_with($zwischen, '.pdf') && (fileperms($zwischen) & 0777) === 0600 && filesize($zwischen) === 0, 'Zwischendatei für qpdf ohne Endung .pdf oder mit falschen Rechten');
    unlink($zwischen);
    $rohr = Command::run(['/bin/sh', '-c', 'test -p /dev/stdin && cat'], "a b\n", 5, 65536, true);
    check($rohr['code'] === 0 && $rohr['output'] === "a b\n", 'Eingabe kommt nicht über eine Pipe');
    rejects(fn() => Command::run(['/bin/cat'], str_repeat('x', Command::PIPE_MAX + 1), 5, 65536, true), 'Zu große Eingabe über die Pipe', 500);
    foreach (['RechnungMail.php' => "'ks-rm-'", 'Letterxpress.php' => "'ks-lxp-'"] as $quelle => $vorsatz) {
        $text = (string)file_get_contents(__DIR__ . '/../src/' . $quelle);
        check(substr_count($text, $vorsatz) > 0 && substr_count($text, $vorsatz) === substr_count($text, 'Command::pdfDatei(' . $vorsatz), $quelle . ' gibt qpdf eine Datei ohne Endung .pdf');
    }

    // 2. Duplikat: doppelte Seitenzahl (bei beidseitigem Druck und ungerader Seitenzahl eine Leerseite), Kopie beschriftet.
    $seiten = static function (string $d): int { $f = Command::pdfDatei('ks-vs-'); file_put_contents($f, $d); $n = (int)shell_exec('qpdf --show-npages ' . escapeshellarg($f)); unlink($f); return $n; };
    $n = $seiten($pdf);
    $dup = Duplikat::anhaengen($pdf, false);
    check($seiten($dup) === 2 * $n && substr_count(pdfText($dup, ''), 'Duplikat') === $n, 'Duplikat falsch angehängt');
    check($seiten(Duplikat::anhaengen($pdf, true)) === 2 * $n + $n % 2, 'Leerseite bei beidseitigem Druck falsch');

    // 3. Testmodus, Passwort per SMS: verschlüsselt wird, verschickt nichts.
    $v = werte(['email' => true, 'passwort' => 'sms']); $dirs[] = $v['app']['state_dir'];
    $sms = [];
    $mailer = new VsMailer(new Config($v)); $http = new VsHttp();
    $app = new App(new Config($v), $http, $mailer, null, null, null, function (string $an, string $text) use (&$sms): void { $sms[] = [$an, $text]; }, fn(): bool => true);
    $app->db->migrate();
    [$vi, $br] = besuch($app);
    $app->storeInvoice($rechnung, $pdf);
    $st = $app->state($vi, $br);
    $id = $st['invoices'][0]['id'];
    check($st['versand'] === ['email' => true, 'passwort' => 'sms', 'sms' => true, 'live' => false], 'Stand des Rechnungsversands falsch');
    check($st['invoices'][0]['versand'] == ['weg' => '', 'duplikat' => false, 'email' => '', 'handy' => '', 'passwort' => '', 'gespeichert' => false, 'quelle' => '', 'schriftlich' => true, 'abgelehnt' => false, 'rid' => 0], 'Vorgabe ohne gespeicherten Versandweg falsch');
    rejects(fn() => $app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'erika@example.org']), 'Versand ohne Handynummer', 422);
    rejects(fn() => $app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'keine-adresse', 'handy' => '0170 1234567']), 'Versand an ungültige Adresse', 422);
    $e = $app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'erika@example.org', 'handy' => '0170 1234567', 'merken' => true]);
    check($e['status'] === 'simulated' && !$mailer->mails && !$sms, 'Im Testmodus wurde etwas verschickt');
    $inv = $app->state($vi, $br)['invoices'][0];
    check($inv['mail']['status'] === 'simulated' && $inv['mail']['weg'] === 'sms', 'Versandstand nicht gespeichert');
    check($inv['versand'] == ['weg' => 'mail', 'duplikat' => false, 'gespeichert' => true, 'quelle' => '', 'email' => 'erika@example.org', 'handy' => '+491701234567', 'passwort' => '', 'schriftlich' => true, 'abgelehnt' => false, 'rid' => 0], 'Versandweg nicht für den Patienten gemerkt');
    // Kein Klartext in der Datenbank: weder Name noch Adresse noch Nummer.
    $zeile = $app->db->one('SELECT * FROM patient_versand');
    check(!str_contains(json_encode($zeile), 'example.org') && !str_contains(json_encode($zeile), '1701234567') && !str_contains(json_encode($zeile), 'Musterfrau') && strlen($zeile['schluessel']) === 64, 'Kontakt im Klartext gespeichert');
    rejects(fn() => $app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'erika@example.org', 'handy' => '0170 1234567']), 'Sofortiger zweiter Versand', 409);
    // Schon (live) per E-Mail versandt: ein zweiter Versand geht nur mit ausdrücklicher Rückfrage („nochmal“).
    $app->db->query("UPDATE invoice_inbox SET mail_status='sent', mail_sent_at=?", [time() - 3600]);
    rejects(fn() => $app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'erika@example.org', 'handy' => '0170 1234567']), 'Zweiter Versand ohne Rückfrage', 409);
    check($app->invoiceEmail($vi, ['invoice_id' => $id, 'email' => 'erika@example.org', 'handy' => '0170 1234567', 'nochmal' => true])['status'] === 'simulated', 'Zweiter Versand nach Rückfrage nicht möglich');

    // 4. Live, Passwort per SMS: E-Mail mit verschlüsseltem PDF, Passwort nur in der SMS.
    $v = werte(['email' => true, 'passwort' => 'sms'], 'live'); $dirs[] = $v['app']['state_dir'];
    $sms = []; $bereit = true; $smsFehler = false;
    $mailer = new VsMailer(new Config($v)); $http = new VsHttp();
    $app = new App(new Config($v), $http, $mailer, null, null, null, function (string $an, string $text) use (&$sms, &$smsFehler): void {
        if ($smsFehler) throw new RuntimeException('SMS ist in der Basis nicht eingerichtet.');
        $sms[] = [$an, $text];
    }, function () use (&$bereit): bool { return $bereit; });
    $app->db->migrate();
    $app->storeInvoice($rechnung, $pdf);
    $id = $app->db->one('SELECT id FROM invoice_inbox')['id'];
    $bereit = false;
    rejects(fn() => $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika@example.org']), 'Versandweg E-Mail ohne Handynummer gemerkt', 422);
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika@example.org', 'handy' => '0170 1234567']);
    $liste = $app->openInbox();
    check($liste[0]['versand']['weg'] === '' && str_contains($liste[0]['versand']['grund'], 'SMS') && $liste[0]['versand']['wunsch'] === 'mail' && !isset($liste[0]['versand']['email']), 'Plan ohne eingerichtete SMS falsch');
    $bereit = true;
    check($app->openInbox()[0]['versand']['weg'] === 'mail', 'Plan mit E-Mail falsch');
    $e = $app->versandSenden([$id]);
    check($e['mail'] === 1 && $e['post'] === 0 && $e['fehler'] === 0 && count($mailer->mails) === 1 && count($sms) === 1, 'Sammelversand per E-Mail: ' . $e['message']);
    $mail = $mailer->mails[0];
    check($mail['an'] === 'erika@example.org' && $mail['nummer'] === 'RE2026-0042' && str_contains($mail['hinweis'], 'SMS'), 'E-Mail falsch');
    check($sms[0][0] === '+491701234567' && preg_match('/lautet ([a-z2-9]{12})$/', $sms[0][1], $m) === 1, 'SMS mit Passwort falsch');
    check(pdfText($mail['pdf'], $m[1]) === $klartext && pdfText($mail['pdf'], '') === '' && !str_contains($mail['hinweis'], $m[1]), 'Anhang nicht mit dem SMS-Passwort verschlüsselt');
    check(!str_contains($sms[0][1], 'Musterfrau') && !str_contains($sms[0][1], 'RE2026'), 'SMS nennt Patient oder Rechnung');
    // Im Sammelversand geht eine schon gemailte Rechnung nicht noch einmal hinaus.
    $e = $app->versandSenden([$id]);
    check($e['mail'] === 0 && $e['fehler'] === 1 && count($mailer->mails) === 1 && str_contains($e['message'], 'Bereits per E-Mail'), 'Rechnung im Sammelversand doppelt gemailt');
    // SMS scheitert nach der E-Mail: Stand „unklar“, Meldung erklärt den nächsten Schritt.
    $app->storeInvoice(['number' => 'RE2026-0043'] + $rechnung, $pdf);
    $id2 = $app->db->one("SELECT id FROM invoice_inbox WHERE invoice_number='RE2026-0043'")['id'];
    $smsFehler = true;
    $e = $app->versandSenden([$id2]);
    check($e['fehler'] === 1 && $e['mail'] === 0 && str_contains($e['message'], 'SMS mit dem Passwort nicht') && $app->db->one('SELECT mail_status FROM invoice_inbox WHERE id=?', [$id2])['mail_status'] === 'unknown', 'Gescheiterte SMS nicht gemeldet');
    $smsFehler = false;
    // Mailserver lehnt ab: keine SMS.
    $app->storeInvoice(['number' => 'RE2026-0044'] + $rechnung, $pdf);
    $id3 = $app->db->one("SELECT id FROM invoice_inbox WHERE invoice_number='RE2026-0044'")['id'];
    $mailer->kaputt = true; $vorher = count($sms);
    $e = $app->versandSenden([$id3]);
    check($e['fehler'] === 1 && count($sms) === $vorher, 'SMS trotz gescheiterter E-Mail');
    $mailer->kaputt = false;

    // 5. Versandweg Post mit Duplikat, dauerhaft für den Patienten; anderer Patient nach der Regel der Einstellungen.
    $app->versandMerken($id3, ['weg' => 'post', 'duplikat' => true]);
    $w = $app->versandWahl($id3);
    check($w['weg'] === 'post' && $w['duplikat'] === true && $w['gespeichert'] === true && $app->versandWahl($id)['weg'] === 'post', 'Versandweg gilt nicht für alle Rechnungen des Patienten');
    $app->storeInvoice(['number' => 'RE2026-0050', 'patient_name' => 'Max Mustermann', 'patient_birthdate' => '1975-01-01'] + $rechnung, $pdf);
    $id4 = $app->db->one("SELECT id FROM invoice_inbox WHERE invoice_number='RE2026-0050'")['id'];
    check($app->versandWahl($id4)['gespeichert'] === false && $app->versandWahl($id4)['weg'] === '', 'Fremder Patient erbt den Versandweg');
    $e = $app->versandSenden([$id3, $id4]);
    check($e['post'] === 1 && $e['fehler'] === 1 && str_contains($e['message'], 'Kein Versandweg') && count($http->briefe) === 1, 'Sammelversand per Post: ' . $e['message']);
    $brief = base64_decode($http->briefe[0]['base64_file'], true);
    check($seiten($brief) === 2 * $n + $n % 2 && str_contains(pdfText($brief, ''), 'Duplikat'), 'Brief ohne Duplikat');
    check($app->db->one('SELECT lxp_duplikat FROM invoice_inbox WHERE id=?', [$id3])['lxp_duplikat'] === 1, 'Duplikat nicht vermerkt');
    $app->versandMerken($id3, ['vergessen' => true]);
    check($app->versandWahl($id3)['gespeichert'] === false && $app->db->one('SELECT COUNT(*) AS n FROM patient_versand')['n'] === 0, 'Versandweg nicht gelöscht');
    // 5b. Versandwahl aus dem Fragebogen: Datei im Austauschordner wird Voreinstellung des Patienten (Name in anderer Schreibweise, mit Titel).
    $aus = sys_get_temp_dir() . '/ks-vs-austausch-' . bin2hex(random_bytes(4)); mkdir($aus . '/versand', 0700, true); $dirs[] = $aus;
    Versand::$austausch = $aus;
    $ablegen = fn(string $n, array $d) => file_put_contents("$aus/versand/$n.json", json_encode($d));
    $ablegen('00000000000000a1', ['format' => 1, 'name' => 'Mustermann, Dr. Max', 'geburtsdatum' => '1975-01-01', 'weg' => 'post', 'duplikat' => true]);
    $ablegen('00000000000000a2', ['format' => 1, 'name' => 'Unbekannt, Ute', 'geburtsdatum' => '1980-02-02', 'weg' => 'mail', 'email' => '']);   // E-Mail ohne Adresse: Wunsch bleibt, Adresse fehlt noch
    $ablegen('00000000000000a3', ['format' => 2, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'mail', 'email' => 'x@example.org']);   // fremdes Format
    file_put_contents("$aus/versand/00000000000000a4.json", '{kaputt');
    file_put_contents("$aus/versand/fremd.txt", 'x');
    $app->openInbox();
    $w = $app->versandWahl($id4);
    check($w['weg'] === 'post' && $w['duplikat'] === true && $w['gespeichert'] === true && $w['quelle'] === 'fragebogen', 'Versandwahl aus dem Fragebogen nicht übernommen: ' . json_encode($w));
    check(glob("$aus/versand/*.json") === [] && is_file("$aus/versand/fremd.txt") && $app->db->one('SELECT COUNT(*) AS n FROM patient_versand')['n'] === 2, 'Austauschdateien nicht aufgeräumt oder Unbrauchbares übernommen');
    $ablegen('00000000000000b1', ['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'mail', 'email' => 'max@example.org', 'handy' => '0170 7654321']);
    $app->openInbox();
    $w = $app->versandWahl($id4);
    check($w['weg'] === 'mail' && $w['email'] === 'max@example.org' && $w['handy'] !== '' && $app->db->one('SELECT COUNT(*) AS n FROM patient_versand')['n'] === 2, 'Neue Wahl aus dem Fragebogen ersetzt die alte nicht: ' . json_encode($w));
    // Zweiter Vorname auf einer Seite verhindert die Zuordnung nicht.
    $ablegen('00000000000000d1', ['format' => 1, 'name' => 'Max Peter Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'post', 'duplikat' => false]);
    $app->openInbox();
    check($app->versandWahl($id4)['weg'] === 'post', 'Wahl mit zweitem Vornamen nicht zugeordnet ');
    // Auch ein Patient aus T2med (state ohne Rechnungseingang) bekommt die Wahl sofort.
    $pat = $app->state($vi, $br)['patient'];
    $ablegen('00000000000000b2', ['format' => 1, 'name' => $pat['name'], 'geburtsdatum' => $pat['birthdate'], 'weg' => 'post', 'duplikat' => false]);
    $nurState = $app->state($vi, $br)['invoices'][0]['versand'] ?? [];
    check(($nurState['weg'] ?? '') === 'post' && glob("$aus/versand/*.json") === [], 'state() übernimmt die Versandwahl nicht: ' . json_encode($nurState));
    $ablegen('00000000000000b3', ['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'mail', 'email' => 'max@example.org', 'handy' => '0170 7654321']);
    $app->openInbox();
    $app->versandMerken($id4, ['weg' => 'post']);
    check($app->versandWahl($id4)['quelle'] === '' && $app->versandWahl($id4)['weg'] === 'post', 'Wahl von Hand ersetzt die aus dem Fragebogen nicht');
    // Dieselbe Frage am Unterschriftenpad (Modul Signatur): zweiter Ordner, Quelle „signatur“.
    $aus2 = sys_get_temp_dir() . '/ks-vs-austausch2-' . bin2hex(random_bytes(4)); mkdir($aus2 . '/versand', 0700, true); $dirs[] = $aus2;
    Versand::$austauschSignatur = $aus2;
    file_put_contents("$aus2/versand/00000000000000c1.json", json_encode(['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'post', 'duplikat' => false]));
    $app->openInbox();
    $w = $app->versandWahl($id4);
    check($w['quelle'] === 'signatur' && $w['weg'] === 'post' && $w['duplikat'] === false && glob("$aus2/versand/*.json") === [], 'Versandwahl vom Unterschriftenpad nicht übernommen: ' . json_encode($w));
    $app->versandMerken($id4, ['vergessen' => true]);
    Versand::$austausch = '/nicht/vorhanden'; Versand::$austauschSignatur = '/nicht/vorhanden';
    check($app->openInbox() !== null, 'Fehlender Austauschordner stört');
    rejects(fn() => $app->versandSenden([]), 'Leerer Sammelversand', 422);
    rejects(fn() => $app->versandSenden(array_map(fn($i) => str_repeat(dechex($i % 16), 32) . $i, range(1, 51))), 'Mehr als 50 Rechnungen', 422);

    // 6. Regel „per Post“ und Ersatz, wenn E-Mail nicht möglich ist; Passwort = Geburtsdatum.
    $v = werte(['email' => true, 'passwort' => 'birthdate', 'standard' => 'post', 'duplikat' => true, 'ersatz' => true], 'live'); $dirs[] = $v['app']['state_dir'];
    $sms = [];
    $mailer = new VsMailer(new Config($v)); $http = new VsHttp();
    $app = new App(new Config($v), $http, $mailer, null, null, null, function (string $an, string $text) use (&$sms): void { $sms[] = [$an, $text]; }, fn(): bool => false);
    $app->db->migrate();
    $app->storeInvoice($rechnung, $pdf);
    $id = $app->db->one('SELECT id FROM invoice_inbox')['id'];
    check($app->openInbox()[0]['versand'] === ['weg' => 'post', 'duplikat' => true, 'grund' => '', 'gespeichert' => false, 'ohne_einwilligung' => false, 'abgelehnt' => false, 'wunsch' => 'post'], 'Regel „per Post mit Duplikat“ greift nicht');
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika@example.org']);   // Geburtsdatum als Passwort: keine Handynummer nötig
    $e = $app->versandSenden([$id]);
    check($e['mail'] === 1 && !$sms && count($mailer->mails) === 1, 'Versand mit Geburtsdatum: ' . $e['message']);
    check(pdfText($mailer->mails[0]['pdf'], '12041980') === $klartext && str_contains($mailer->mails[0]['hinweis'], 'TTMMJJJJ') && !str_contains($mailer->mails[0]['hinweis'], '12041980'), 'Geburtsdatum nicht als Passwort verwendet');
    $app->storeInvoice(['number' => 'RE2026-0060', 'patient_name' => 'Max Mustermann', 'patient_birthdate' => ''] + $rechnung, $pdf);
    $ohne = $app->db->one("SELECT id FROM invoice_inbox WHERE invoice_number='RE2026-0060'")['id'];
    rejects(fn() => $app->versandMerken($ohne, ['weg' => 'post']), 'Versandweg ohne Geburtsdatum gemerkt', 409);
    $app->db->query("UPDATE invoice_inbox SET mail_status='',mail_sent_at=NULL,pdf=NULL WHERE id=?", [$id]);
    check(str_contains($app->openInbox()[1]['versand']['grund'] . $app->openInbox()[0]['versand']['grund'], 'Original-PDF'), 'Fehlendes PDF nicht als Grund genannt');

    // 6b. ZIP-Datei mit Passwort: das PDF darin ist frei, die ZIP-Datei öffnet nur das Passwort aus der SMS.
    $v = werte(['email' => true, 'passwort' => 'sms', 'form' => 'zip'], 'live'); $dirs[] = $v['app']['state_dir'];
    $sms = [];
    $mailer = new VsMailer(new Config($v));
    $app = new App(new Config($v), new VsHttp(), $mailer, null, null, null, function (string $an, string $text) use (&$sms): void { $sms[] = [$an, $text]; }, fn(): bool => true);
    $app->db->migrate();
    $app->storeInvoice($rechnung, $pdf);
    $id = $app->db->one('SELECT id FROM invoice_inbox')['id'];
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika@example.org', 'handy' => '0170 1234567']);
    check($app->versandSenden([$id])['mail'] === 1 && $mailer->mails[0]['zip'] === true && preg_match('/lautet ([a-z2-9]{12})$/', $sms[0][1], $m) === 1, 'Versand als ZIP-Datei');
    $datei = tempnam(sys_get_temp_dir(), 'ks-vs-'); file_put_contents($datei, $mailer->mails[0]['pdf']);
    $zip = new ZipArchive(); check($zip->open($datei) === true && $zip->numFiles === 1 && $zip->getNameIndex(0) === 'Rechnung-RE2026-0042.pdf', 'ZIP-Datei falsch aufgebaut');
    check($zip->getFromIndex(0) === false, 'ZIP-Datei ohne Passwort lesbar');
    $zip->setPassword('falsch'); check($zip->getFromIndex(0) === false, 'ZIP-Datei mit falschem Passwort lesbar');
    $zip->setPassword($m[1]); $innen = $zip->getFromIndex(0); $zip->close(); unlink($datei);
    check(is_string($innen) && pdfText($innen, '') === $klartext, 'PDF in der ZIP-Datei nicht frei lesbar');
    $nachricht = (new ReceiptMailer(new Config($v)))->invoiceMessage('erika@example.org', $mailer->mails[0]['pdf'], 'RE2026-0042', 'Hinweis zum Passwort.', true);
    $anhang = $nachricht->getAttachments()[0];
    check($anhang[1] === 'Rechnung-RE2026-0042.zip' && $anhang[4] === 'application/zip' && str_contains($nachricht->Body, 'ZIP-Datei') && $nachricht->Subject === 'Ihre Rechnung', 'E-Mail mit ZIP-Anhang falsch');
    // 6c. Der Patient hat den Passwortweg selbst gewählt (Fragebogen, Unterschriftenpad): sein Wunsch geht vor der Einstellung.
    $aus = sys_get_temp_dir() . '/ks-vs-wunsch-' . bin2hex(random_bytes(4)); mkdir($aus . '/versand', 0700, true); $dirs[] = $aus;
    Versand::$austausch = $aus;
    $wunsch = ['format' => 1, 'name' => 'Erika Musterfrau', 'geburtsdatum' => '1980-04-12', 'weg' => 'mail', 'email' => 'erika@example.org'];
    file_put_contents("$aus/versand/00000000000000d1.json", json_encode($wunsch + ['passwort' => 'birthdate']));
    $app->db->query("UPDATE invoice_inbox SET mail_status='',mail_sent_at=NULL WHERE id=?", [$id]);
    $app->openInbox();
    $w = $app->versandWahl($id);
    check($w['weg'] === 'mail' && $w['passwort'] === 'birthdate' && $w['handy'] === '', 'Passwortwunsch nicht übernommen: ' . json_encode($w));
    $sms = []; $mailer->mails = [];
    $e = $app->versandSenden([$id]);
    check($e['mail'] === 1 && !$sms && count($mailer->mails) === 1 && str_contains($mailer->mails[0]['hinweis'], 'TTMMJJJJ'), 'Wunsch „Geburtsdatum“ gilt nicht vor der Einstellung „SMS“: ' . $e['message']);
    check($app->db->one('SELECT mail_weg FROM invoice_inbox WHERE id=?', [$id])['mail_weg'] === 'birthdate', 'Verwendeter Passwortweg nicht vermerkt');
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika2@example.org']);   // Adresse von Hand geändert: der Wunsch bleibt
    check($app->versandWahl($id)['passwort'] === 'birthdate' && $app->versandWahl($id)['email'] === 'erika2@example.org', 'Wunsch geht beim Ändern der Adresse verloren');
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika2@example.org', 'handy' => '0170 7654321', 'passwort' => 'sms']);   // von Hand gewählt
    check($app->versandWahl($id)['passwort'] === 'sms', 'Passwortweg von Hand nicht gemerkt');
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika2@example.org', 'handy' => '0170 7654321', 'passwort' => '']);
    check($app->versandWahl($id)['passwort'] === '', 'Passwortweg von Hand nicht zurückgesetzt');
    $app->versandMerken($id, ['weg' => 'mail', 'email' => 'erika2@example.org', 'passwort' => 'birthdate']);
    $app->versandMerken($id, ['weg' => 'post']);
    check($app->versandWahl($id)['passwort'] === '', 'Passwortwunsch bleibt bei Versand per Post');
    file_put_contents("$aus/versand/00000000000000d2.json", json_encode($wunsch + ['passwort' => 'sms']));   // SMS gewünscht, aber keine Handynummer
    $app->db->query("UPDATE invoice_inbox SET mail_status='',mail_sent_at=NULL WHERE id=?", [$id]);
    $zeile = $app->openInbox()[0];
    check($app->versandWahl($id)['passwort'] === 'sms' && $zeile['versand']['weg'] !== 'mail' && str_contains($zeile['versand']['grund'], 'Handy'), 'Wunsch „SMS“ ohne Handynummer nicht als Hindernis gemeldet: ' . json_encode($zeile['versand']));
    file_put_contents("$aus/versand/00000000000000d3.json", json_encode($wunsch + ['passwort' => 'unsinn']));
    $app->openInbox();
    check($app->versandWahl($id)['passwort'] === '', 'Unbekannter Passwortweg übernommen');
    Versand::$austausch = '/nicht/vorhanden';

    // 6d. Einstellung „ohne gültige Handynummer per Post“: nur wenn der Patient dem Geburtsdatum als Passwort nicht zugestimmt hat.
    $v = werte(['email' => true, 'passwort' => 'sms', 'ohne_handy' => true], 'live'); $dirs[] = $v['app']['state_dir'];
    $sms = [];
    $mailer = new VsMailer(new Config($v));
    $app = new App(new Config($v), new VsHttp(), $mailer, null, null, null, function (string $an, string $text) use (&$sms): void { $sms[] = [$an, $text]; }, fn(): bool => true);
    $app->db->migrate();
    $app->storeInvoice($rechnung, $pdf);
    $id = $app->db->one('SELECT id FROM invoice_inbox')['id'];
    $aus = sys_get_temp_dir() . '/ks-vs-ohne-' . bin2hex(random_bytes(4)); mkdir($aus . '/versand', 0700, true); $dirs[] = $aus;
    Versand::$austausch = $aus;
    $wunsch = ['format' => 1, 'name' => 'Erika Musterfrau', 'geburtsdatum' => '1980-04-12', 'weg' => 'mail', 'email' => 'erika@example.org'];
    $planNach = function (array $mehr) use ($app, $aus, $wunsch): array {
        file_put_contents("$aus/versand/00000000000000e1.json", json_encode($wunsch + $mehr));
        return $app->openInbox()[0]['versand'];
    };
    $pl = $planNach(['passwort' => 'sms']);
    check($pl['weg'] === 'post' && $pl['grund'] === '' && $pl['wunsch'] === 'mail', 'Ohne Handynummer nicht per Post geplant: ' . json_encode($pl));
    $pl = $planNach(['passwort' => 'sms', 'handy' => '08651 12345']);
    check($pl['weg'] === 'post', 'Festnetznummer gilt als Handynummer: ' . json_encode($pl));
    $pl = $planNach(['handy' => '030 1234567']);   // kein Wunsch: Einstellung „per SMS“ gilt
    check($pl['weg'] === 'post', 'Ohne Wunsch und ohne Handynummer nicht per Post: ' . json_encode($pl));
    $pl = $planNach(['passwort' => 'sms', 'handy' => '0170 1234567']);
    check($pl['weg'] === 'mail', 'Gültige Handynummer, trotzdem nicht per E-Mail: ' . json_encode($pl));
    $pl = $planNach(['passwort' => 'birthdate']);
    check($pl['weg'] === 'mail', 'Einwilligung in das Geburtsdatum übergangen: ' . json_encode($pl));
    $planNach(['passwort' => 'sms']);
    $e = $app->versandSenden([$id]);
    check($e['post'] === 1 && $e['mail'] === 0 && !$sms && !$mailer->mails, 'Sammelversand ohne Handynummer ging nicht per Post: ' . $e['message']);
    Versand::$austausch = '/nicht/vorhanden';
    check(isset(Settings::SCHEMA['versand']['fields']['ohne_handy']), 'Einstellung „ohne Handynummer per Post“ fehlt');
    check(!RechnungMail::mobil('030 1234567') && !RechnungMail::mobil('0170') && RechnungMail::mobil('+49 151 23456789') && RechnungMail::mobil('0043 660 1234567'), 'Prüfung der Handynummer falsch');

    // Gruppe „Versandt“ der Startseite und Rückfrage beim zweiten Versand stehen in den Skripten.
    $start = (string)file_get_contents(dirname(__DIR__) . '/public/assets/start.js');
    check(str_contains($start, "['versandt', 'Versandt']") && str_contains($start, 'versandt(i) ? \'versandt\'') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js'), 'nochmal: schon'), 'Gruppe „Versandt“ oder Rückfrage beim zweiten Versand fehlt');

    // Verzeichnis der Basis: Wunsch und Kontakt von dort; ohne schriftliche Einwilligung nur nach Bestätigung (gilt dann als mündlich).
    $app->db->query('DELETE FROM patient_versand');
    $mailer->mails = [];
    $zentral = ['einw' => '', 'einw_quelle' => '', 'rechnung' => 'mail', 'email' => 'verzeichnis@example.org', 'handy' => '', 'telefone' => ['0170 7654321'], 'passwort' => 'geb'];
    $row = $app->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$id]);
    $erwartet = [explode(' ', (string)$row['patient_name'])[0], explode(' ', (string)$row['patient_name'])[1] ?? '', (string)$row['patient_birthdate']];
    Versand::$verzeichnis = static function (string $vor, string $nach, string $geb) use (&$zentral, $erwartet): ?array { return [$vor, $nach, $geb] === $erwartet ? $zentral : null; };
    $w = (new ReflectionProperty(App::class, 'versand'))->getValue($app)->wahl($row);
    check($w['weg'] === 'mail' && $w['email'] === 'verzeichnis@example.org' && $w['handy'] === '+491707654321', 'Wunsch aus dem Verzeichnis (Name „Vorname Nachname“ geteilt): ' . json_encode($w));
    check($w['passwort'] === 'birthdate' && $w['quelle'] === 'verzeichnis' && !$w['schriftlich'], 'Passwort und Einwilligung aus dem Verzeichnis: ' . json_encode($w));
    $pl = $app->openInbox()[0]['versand'];
    check($pl['weg'] === 'mail' && $pl['ohne_einwilligung'] === true, 'Plan zeigt fehlende Einwilligung: ' . json_encode($pl));
    $e = $app->versandSenden([$id]);
    check($e['mail'] === 0 && $e['fehler'] === 1 && str_contains($e['message'], 'keine schriftliche Einwilligung') && !$mailer->mails, 'ohne Einwilligung nicht ohne Bestätigung: ' . $e['message']);
    // Bestätigt (mündlich): geht raus und wird als mündliche Einwilligung gemeldet
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $spool = $v['app']['state_dir'] . '/patienten-spool'; mkdir($spool, 0770, true);
    PraxisherzPatienten::$meldungen = $spool;
    $e = $app->versandSenden([$id], true);
    $meld = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$spool/*.json") ?: []);
    check($e['mail'] === 1 && count($meld) === 1 && $meld[0]['einwilligung'] === 'ja' && $meld[0]['einw_quelle'] === 'muendlich' && $meld[0]['patient']['nachname'] === $erwartet[1],
        'mündlich bestätigt, versendet und gemeldet: ' . $e['message'] . ' ' . json_encode($meld));
    array_map('unlink', glob("$spool/*.json") ?: []);
    $zentral['einw'] = 'ja'; $zentral['einw_quelle'] = 'signatur';
    check((new ReflectionProperty(App::class, 'versand'))->getValue($app)->plan($row)['ohne_einwilligung'] === false, 'Einwilligung am Pad: ohne Rückfrage');
    // Gemerkter Wunsch geht auch ins Verzeichnis
    $app->versandMerken($id, ['weg' => 'post', 'duplikat' => true]);
    $meld = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$spool/*.json") ?: []);
    check(count($meld) === 1 && $meld[0]['rechnung'] === 'postdup', 'Gemerkter Wunsch an das Verzeichnis: ' . json_encode($meld));
    PraxisherzPatienten::$meldungen = null;
    Versand::$verzeichnis = static fn(): array => $schriftlich;

    // Zähler der Seitenleiste ohne Versandplan je Rechnung: gleiche Zahl wie die Liste, das Verzeichnis wird dafür nicht gefragt.
    $gefragt = 0;
    Versand::$verzeichnis = static function () use (&$gefragt, $schriftlich): array { $gefragt++; return $schriftlich; };
    $offen = count(array_filter($app->openInbox(), static fn($i) => empty($i['parked']) && empty($i['transfer']) && empty($i['printed']) && ($i['letter']['status'] ?? '') !== 'sent' && !in_array($i['mail']['status'] ?? '', ['sent', 'simulated'], true)));
    $vorher = $gefragt;
    $h = $app->hinweise('/kasse');
    check($vorher > 0 && $gefragt === $vorher && array_sum(array_column($h, 'zahl')) === $offen, "Hinweise zählen $offen offene Rechnungen ohne Versandplan: " . json_encode($h));
    Versand::$verzeichnis = static fn(): array => $schriftlich;

    // 6b. Adresse oder Handynummer gehören einem Heim: im Sammelversand nie dorthin (mit Grund), einzeln nur, wenn es vorher auf dem Bildschirm stand. Eine Auskunftsperson: Hinweis genügt.
    $vz = Praxisherz\Core\Verzeichnis::class;
    PraxisherzPatienten::$ordner = sys_get_temp_dir() . '/ks-vz-' . bin2hex(random_bytes(6)); mkdir(PraxisherzPatienten::$ordner); $dirs[] = PraxisherzPatienten::$ordner;
    PraxisherzPatienten::verzeichnis(); $vz::$ordner = PraxisherzPatienten::$ordner; $vz::$nurLesen = false; $vz::zuruecksetzen();
    $vz::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
    $hRid = $vz::speichern(0, ['nummer' => '991', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.04.1980', 'handy' => '0171 4445556', 'email' => 'station@example.org'], 'patient', 'Test');
    Versand::$verzeichnis = static fn(): array => $schriftlich + ['rid' => $hRid]; $schriftlichHeim = ['rechnung' => 'mail', 'email' => 'station@example.org', 'handy' => '+491714445556', 'rid' => $hRid] + $schriftlich;
    Versand::$verzeichnis = static function () use (&$schriftlichHeim): array { return $schriftlichHeim; };
    $v = werte(['email' => true, 'passwort' => 'sms'], 'live'); $dirs[] = $v['app']['state_dir'];
    $sms = []; $mailer = new VsMailer(new Config($v));
    $app = new App(new Config($v), new VsHttp(), $mailer, null, null, null, function (string $an, string $text) use (&$sms): void { $sms[] = [$an, $text]; }, fn(): bool => true);
    $app->db->migrate(); [$hVi, $hBr] = besuch($app); $app->storeInvoice($rechnung, $pdf); $hId = $app->state($hVi, $hBr)['invoices'][0]['id'];
    $plan = $app->openInbox()[0]['versand'];
    check($plan['weg'] === '' && ($plan['fremd'] ?? false) === true && $plan['rid'] === $hRid && str_starts_with($plan['grund'], 'Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten. Die Handynummer gehört'), 'Plan nennt das Heim: ' . json_encode($plan));
    $s = $app->versandSenden([$hId]);
    check($s['fehler'] === 1 && $s['mail'] === 0 && str_contains($s['message'], 'gehört SH Beispiel') && !$mailer->mails && !$sms, 'Sammelversand ans Heim: ' . $s['message']);
    $hWerte = ['invoice_id' => $hId, 'email' => 'Station@example.org', 'handy' => '0171 4445556'];
    check(str_contains(rejects(fn() => $app->invoiceEmail($hVi, $hWerte + ['merken' => true]), 'einzeln ohne Rückfrage', 409)->getMessage(), 'Es wurde nichts verschickt') && !$mailer->mails, 'nichts verschickt');
    $f = $app->kontaktFremd($hVi, $hWerte);
    check(count($f['fremd']) === 2 && $f['fremd'][0]['frage'] === true && $app->kontaktFremd($hVi, ['invoice_id' => $hId, 'email' => 'erika@example.org', 'handy' => '0170 1234567']) === ['fremd' => [], 'aendern' => ''], 'Auskunft für die Kasse: ' . json_encode($f));
    check($app->invoiceEmail($hVi, $hWerte + ['fremd' => implode(',', array_column($f['fremd'], 'marke'))])['status'] === 'sent' && count($mailer->mails) === 1 && count($sms) === 1, 'nach der Rückfrage geht es');
    // dieselbe Nummer wie die Tochter: im Sammelversand mit Hinweis, der Patient bekommt sein Passwort dorthin
    $app->db->query('UPDATE invoice_inbox SET mail_status=\'\', mail_sent_at=NULL');
    $vz::$nurLesen = false; $vz::zuruecksetzen();
    $vz::auskunftSpeichern($hRid, 0, ['name' => 'Anna Beispiel', 'art' => 'kind', 'telefon' => '0170 7654321'], 'Test');
    $schriftlichHeim = ['email' => 'erika@example.org', 'handy' => '+491707654321'] + $schriftlichHeim;
    $plan = $app->openInbox()[0]['versand'];
    check($plan['weg'] === 'mail' && ($plan['hinweis'] ?? '') === 'Die Handynummer gehört auch Anna Beispiel.', 'Hinweis auf die Tochter: ' . json_encode($plan));
    check($app->versandSenden([$hId])['mail'] === 1, 'geht hinaus');
    PraxisherzPatienten::$ordner = null; $vz::zuruecksetzen();
    Versand::$verzeichnis = static fn(): array => $schriftlich;

    // 7. Einstellungen: E-Mail-Rechnungen nur mit eingeschaltetem E-Mail-Versand; unbekannte Auswahl abgelehnt.
    check(isset(Settings::SCHEMA['versand']['fields']['passwort']['choices']['birthdate']) && isset(Settings::SCHEMA['versand']['fields']['standard']['choices']['post']), 'Einstellungen des Rechnungsversands fehlen');
    // 8. Kasse zeigt den hinterlegten Weg: Abzeichen am Patientennamen, „Verschicken“ nimmt ihn ohne Rückfrage nach dem Weg.
    $js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
    check(str_contains($js, "wahl.gespeichert ? wahl.weg : ''") && str_contains($js, 'versand: versandMarke(st)') && str_contains($js, "if (!weg) {\n          weg = await wegFragen();"), 'Kasse wählt den hinterlegten Versandweg nicht vor');
    check(str_contains((string)file_get_contents(dirname(__DIR__) . '/seiten/start.php'), 'id="pk-versand"') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/start.js'), "'nicht festgelegt'"), 'Abzeichen für den Versandweg fehlt in der Patientenkarte');
    // 9. Hinweise nennen den Bereich so, wie er in den Einstellungen heißt.
    $quellen = array_merge(glob(dirname(__DIR__) . '/src/*.php') ?: [], glob(dirname(__DIR__) . '/seiten/*.php') ?: [], glob(dirname(__DIR__) . '/public/assets/*.js') ?: []);
    foreach ($quellen as $q) check(!str_contains((string)file_get_contents($q), 'Einstellungen → E-Mail-Versand'), 'Weg zu den Einstellungen heißt „Einstellungen → Versand“: ' . basename($q));
    echo "OK: verschlüsselte Rechnung per E-Mail (Passwort per SMS oder Geburtsdatum), Versandweg je Patient, Duplikat, Sammelversand; nichts versendet.\n";
} finally {
    foreach ($dirs as $d) loeschen($d);
}
