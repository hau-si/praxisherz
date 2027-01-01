<?php
declare(strict_types=1);
// Rechnungs-PDF als Datei neben der Datenbank (RechnungPdf): Speichern, Löschen, Fristen, Reste, fehlende und beschädigte Dateien, gleichzeitige Drucke. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
PraxisherzKasse\Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzKasse\{App, Config, Database, HttpClient, InboxOverview, Problem, RechnungPdf};

function check(bool $ok, string $m): void { if (!$ok) throw new RuntimeException($m); }
function kasse(string $dir): App {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = $dir;
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
    $a = new App(new Config($v), new HttpClient());
    $a->db->migrate();
    return $a;
}
function rechnung(int $n): array { return ['number' => sprintf('RE2026-%04d', $n), 'invoice_date' => date('Y-m-d'), 'amount_cents' => 1000 + $n, 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-03-04']; }
function pdf(int $n, int $laenge = 60000): string { mt_srand($n); $s = "%PDF-1.4\n% erfunden $n\n"; while (strlen($s) < $laenge) $s .= pack('V', mt_rand()); return $s; }
/** Dateien im Ordner der Rechnungen, auch versteckte. */
function dateien(Database $db): array { return array_values(array_diff(@scandir($db->directory . '/rechnungen') ?: [], ['.', '..'])); }
function id(App $a, int $n): string { return (string)$a->db->one('SELECT id FROM invoice_inbox WHERE invoice_number=? AND superseded_at IS NULL', [sprintf('RE2026-%04d', $n)])['id']; }
if (($argv[1] ?? '') === 'drucken') {
    $a = kasse($argv[2]);
    echo "da\n";
    for ($i = 0; $i < 12; $i++) { $a->storeInvoice(rechnung((int)$argv[3] + $i), pdf((int)$argv[3] + $i)); RechnungPdf::aufraeumen($a->db); }
    exit(0);
}
$start = static fn(string ...$w) => proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, ...$w], [1 => ['pipe', 'w'], 2 => STDERR], $GLOBALS['rohr']);

$wurzel = sys_get_temp_dir() . '/ks-rd-' . bin2hex(random_bytes(6));
mkdir($wurzel, 0700);
try {
    // 1. Ablegen unmöglich: Der Druck scheitert ganz, es bleibt kein Eintrag ohne PDF
    $c = kasse("$wurzel/c");
    file_put_contents("$wurzel/c/rechnungen", 'im Weg');
    try { @$c->storeInvoice(rechnung(50), pdf(50)); check(false, 'Druck ohne Ablage angenommen'); } catch (Problem $e) { check(str_contains($e->getMessage(), 'nicht verfügbar'), $e->getMessage()); }
    check($c->db->one("SELECT 1 AS x FROM invoice_inbox WHERE invoice_number='RE2026-0050'") === null, 'Eintrag ohne PDF');
    unlink("$wurzel/c/rechnungen");
    $c->storeInvoice(rechnung(50), pdf(50));
    check(RechnungPdf::lesen($c->db, id($c, 50)) === pdf(50), 'Druck danach nicht angenommen');

    // 2. Neuer Druck: Prüfwert in der Datenbank, Datei daneben; abgelehnter Druck hinterlässt nichts
    $d = kasse("$wurzel/d");
    $d->storeInvoice(rechnung(1), pdf(1));
    $id = id($d, 1);
    check((fileperms("$wurzel/d/rechnungen") & 0777) === 0700 && (fileperms(RechnungPdf::datei($d->db, $id)) & 0777) === 0600, 'Rechte zu weit');
    check($d->db->one('SELECT pdf FROM invoice_inbox')['pdf'] === hash('sha256', pdf(1)) && $d->rechnungPdf('e', $id) === pdf(1), 'neuer Druck');
    $d->db->query("INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES('v','k','p','Erika Musterfrau','',1,1)");
    $d->db->query("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at,t2med_invoice,inbox_id,paid_at) VALUES('" . str_repeat('a', 32) . "','v','q','h','r','t',100,'[]','successful',1,'RE2026-0001',?,1)", [$id]);
    try { $d->storeInvoice(rechnung(1), pdf(2)); check(false, 'bezahlte Rechnung erneut angenommen'); } catch (Problem) {}
    check(dateien($d->db) === ["$id.pdf"], 'abgelehnter Druck hinterließ eine Datei');

    // 3. Löschen: von Hand sofort; nach der Frist mit dem nächsten Druck; bezahlte verlieren nur das PDF
    $d->storeInvoice(rechnung(2), pdf(2));
    InboxOverview::delete($d->db, $zwei = id($d, 2));
    check(!in_array("$zwei.pdf", dateien($d->db), true), 'von Hand gelöscht, Datei liegt noch');
    $d->storeInvoice(rechnung(3), pdf(3));
    $drei = id($d, 3);
    $d->db->query('UPDATE invoice_inbox SET received_at=?', [time() - 20 * 86400]);
    $d->storeInvoice(rechnung(4), pdf(4));
    check(dateien($d->db) === [id($d, 4) . '.pdf'], 'nach der Frist liegt noch eine Datei');
    check($d->db->one('SELECT 1 AS x FROM invoice_inbox WHERE id=?', [$drei]) === null && $d->db->one('SELECT pdf FROM invoice_inbox WHERE id=?', [$id]) === ['pdf' => null], 'Fristen der Einträge');
    try { $d->rechnungPdf('p', str_repeat('a', 32)); check(false, 'gelöschtes PDF geliefert'); } catch (Problem $e) { check($e->http === 404, 'Meldung nach der Frist'); }

    // 4. In einer offenen Transaktion wird keine Datei gelöscht (sie könnte zurückgenommen werden)
    $vier = id($d, 4);
    try { $d->db->transaction(function () use ($d, $vier): void { InboxOverview::delete($d->db, $vier); throw new RuntimeException('zurück'); }); } catch (RuntimeException) {}
    check(RechnungPdf::lesen($d->db, $vier) === pdf(4), 'zurückgenommenes Löschen kostete das PDF');

    // 5. Aufräumen verwirft nur Prüfwerte ohne Datei; ein PDF in der Spalte (auch eines, bei dem SQLite bis zum Nullbyte genau 64 Zeichen zählt) bleibt stehen
    $g = new Database("$wurzel/g");
    $g->migrate();
    mkdir("$wurzel/g/rechnungen", 0700);
    foreach (['6' => $heikel = str_pad("%PDF-1.4\n", 64, 'x') . "\0" . random_bytes(500), '7' => $lang = pdf(7, 500), '8' => hash('sha256', 'x')] as $n => $wert)
        $g->query("INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,pdf) VALUES(?,?,'2026-01-01',1,'Max Mustermann','1980-01-01',1,?)", [str_repeat((string)$n, 32), $n, $wert]);
    check((int)$g->query("SELECT length(pdf) FROM invoice_inbox WHERE invoice_number='6'")->fetchColumn() === 64, 'Beispiel mit 64 Zeichen');
    RechnungPdf::aufraeumen($g);
    check(array_column($g->query('SELECT pdf FROM invoice_inbox ORDER BY id')->fetchAll(), 'pdf') === [$heikel, $lang, null], 'Aufräumen verwarf mehr als den Prüfwert ohne Datei');
    check(RechnungPdf::lesen($g, str_repeat('7', 32)) === null, 'Inhalt der Spalte als PDF geliefert');

    // 6. Reste eines Abbruchs verschwinden, Fremdes in anderen Ordnern bleibt; fehlende Datei = „kein PDF“; beschädigte Datei wird nicht verwendet
    file_put_contents("$wurzel/d/rechnungen/" . str_repeat('f', 32) . '.pdf', '%PDF-x');
    file_put_contents("$wurzel/d/rechnungen/.halb", 'x');
    check(RechnungPdf::aufraeumen($d->db) === 2 && dateien($d->db) === ["$vier.pdf"], 'Reste liegen noch');
    $alt = ini_set('error_log', "$wurzel/protokoll");
    file_put_contents(RechnungPdf::datei($d->db, $vier), '%PDF-anders');
    check(RechnungPdf::lesen($d->db, $vier) === null && !str_contains((string)file_get_contents("$wurzel/protokoll"), 'Musterfrau'), 'beschädigtes PDF geliefert');
    ini_set('error_log', (string)$alt);
    unlink(RechnungPdf::datei($d->db, $vier));
    check(RechnungPdf::lesen($d->db, $vier) === null, 'fehlende Datei');
    RechnungPdf::aufraeumen($d->db);
    $zeile = array_values(array_filter($d->openInbox(), static fn(array $r): bool => $r['id'] === $vier))[0];
    check($zeile['postable'] === false, 'Rechnung ohne Datei als versendbar angezeigt');

    // 7. Mehrere drucken gleichzeitig, während aufgeräumt wird: Zu jedem Eintrag gibt es seine Datei und umgekehrt
    $e = kasse("$wurzel/e");
    $p = [];
    foreach ([100, 200, 300] as $ab) { $p[] = $start('drucken', "$wurzel/e", (string)$ab); $aus[] = $GLOBALS['rohr'][1]; }
    foreach ($p as $i => $x) check(stream_get_contents($aus[$i]) === "da\n" && proc_close($x) === 0, 'gleichzeitiger Druck gescheitert');
    foreach ([100, 200, 300] as $ab) for ($i = 0; $i < 12; $i++) check(RechnungPdf::lesen($e->db, id($e, $ab + $i)) === pdf($ab + $i), 'gleichzeitig gedruckt: PDF fehlt');
    check(count(dateien($e->db)) === 36, 'gleichzeitig gedruckt: überzählige Dateien');
    echo "Rechnungs-PDF als Dateien in Ordnung.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($wurzel));
}
