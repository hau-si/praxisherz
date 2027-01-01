<?php
declare(strict_types=1);
// Datumsangaben wie die Kasse (Zeitzone Europe/Berlin); sonst scheitert der Test zwischen 23 und 24 Uhr UTC.
date_default_timezone_set('Europe/Berlin');
// Virtueller Drucker „vBriefversand“: Rechnung lesen, Textebene sicherstellen (Texterkennung), sofort per Post senden, unter Vorgänge zeigen. API nachgebildet.
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
PraxisherzKasse\Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzKasse\{App, Config, HttpClient, InvoiceExport, PdfText, Problem, TransportError, Vorgaenge};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $fn, string $message, int $http = 0): Problem {
    try { $fn(); } catch (Problem $e) { if ($http && $e->http !== $http) throw new RuntimeException($message . ' (HTTP ' . $e->http . ')'); return $e; }
    throw new RuntimeException($message);
}
final class LdFakeHttp extends HttpClient {
    public array $calls = [];
    public int $status = 200;
    public ?Closure $dabei = null;      // läuft, während die Anfrage unterwegs ist (gleichzeitiger Klick)
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        check(str_starts_with($url, 'https://api.letterxpress.de/v3/'), 'Unerwarteter Netzwerkaufruf: ' . $url);
        $this->calls[] = ['method' => $method, 'url' => $url, 'body' => $body];
        if ($this->dabei) ($this->dabei)();
        if ($this->status === 0) throw new TransportError('Zeitüberschreitung', true);
        if ($this->status !== 200) return ['status' => $this->status, 'body' => ['message' => 'Nicht möglich']];
        return ['status' => 200, 'body' => ['status' => 200, 'message' => 'OK', 'data' => ['id' => 4000 + count($this->calls)]]];
    }
}
final class LdFakeExport extends InvoiceExport {
    public array $files = [], $folders = [];
    public bool $fail = false;
    protected function deliver(string $data, string $name, string $folder): void {
        if ($this->fail) throw new Problem('Netzwerkspeicher: Ausgangsordner nicht beschreibbar.', 502);
        $this->files[$name] = $data; $this->folders[$name] = $folder;
    }
}
function values(bool $letter, bool $inbox = false, string $mode = 'test', bool $sofort = true): array {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = sys_get_temp_dir() . '/ks-ld-' . bin2hex(random_bytes(6));
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['invoice_inbox'] = ['enabled' => $inbox, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
    if ($letter) $v['letterxpress'] = ['enabled' => true, 'username' => 'praxis-test', 'api_key' => 'lxp-secret-key', 'mode' => $mode] + ($sofort ? ['bestaetigen' => false] : []);
    return $v;
}
$dirs = [];
try {
    $text = (string)file_get_contents(__DIR__ . '/fixtures/t2med-beispielrechnung.pdf');
    check(str_starts_with($text, '%PDF-') && PdfText::hasText($text), 'Beispielrechnung hat keine Textebene');

    // 1. Ausgeschaltet: kein Versand. Der Rechnungseingang muss dafür nicht eingeschaltet sein.
    $off = values(false); $dirs[] = $off['app']['state_dir'];
    $appOff = new App(new Config($off), new LdFakeHttp()); $appOff->db->migrate();
    rejects(fn() => $appOff->letterPrint($text), 'Versand bei ausgeschaltetem Letterxpress', 409);

    // 2. Text-PDF: gelesen, in den Vorgängen gespeichert, ein Auftrag an Letterxpress (Testmodus), ohne Texterkennung.
    $v = values(true); $dirs[] = $v['app']['state_dir'];
    $http = new LdFakeHttp(); $app = new App(new Config($v), $http); $app->db->migrate();
    $r = $app->letterPrint($text);
    check($r['ok'] === true && $r['ocr'] === false && str_contains($r['message'], 'Testmodus') && count($http->calls) === 1, 'Postdruck: ' . json_encode($r));
    $sent = base64_decode($http->calls[0]['body']['letter']['base64_file'], true);
    check(is_string($sent) && str_starts_with($sent, '%PDF-') && PdfText::hasText($sent), 'An Letterxpress ging kein PDF mit Text');
    check(!str_contains(json_encode($http->calls[0]['body']['letter']), 'Musterfrau'), 'Patientenname an Letterxpress gesendet');
    $list = (new Vorgaenge($app->db, new Config($v)))->list('jahr', date('Y-m-d'));
    $items = array_values(array_filter($list['items'], fn($i) => $i['number'] === $r['number']));
    check(count($items) === 1 && $items[0]['method'] === 'transfer' && $items[0]['status'] === 'per Letterxpress verschickt (Test)' && $items[0]['post'] === true && $items[0]['art'] === 'T2med', 'Vorgänge zeigen den Postversand nicht: ' . json_encode($items));

    // 3. Live: Der zweite Druck derselben Rechnung verschickt keinen zweiten Brief.
    $app->db->query("UPDATE invoice_inbox SET lxp_mode='live'");
    $e = rejects(fn() => $app->letterPrint($text), 'Zweiter Brief bei live gesendeter Rechnung', 409);
    check(str_contains($e->getMessage(), 'bereits per Post') && count($http->calls) === 1, 'Doppelversand nicht verhindert');
    $list = (new Vorgaenge($app->db, new Config($v)))->list('jahr', date('Y-m-d'));
    $live = array_values(array_filter($list['items'], fn($i) => $i['number'] === $r['number']));
    check(count($live) === 1 && $live[0]['status'] === 'per Letterxpress verschickt', 'Live-Versand falsch angezeigt');

    // 4. Bild-PDF ohne Textebene: Texterkennung ergänzt den Text, Letterxpress bekommt ein PDF mit Text.
    $ocrReady = is_executable('/usr/bin/tesseract') || is_executable('/usr/local/bin/tesseract');
    $image = $ocrReady ? shell_exec('python3 ' . escapeshellarg(__DIR__ . '/make-image-invoice.py') . ' 2>/dev/null') : null;
    if ($ocrReady && is_string($image) && str_starts_with($image, '%PDF-')) {
        check(!PdfText::hasText($image), 'Bild-PDF hat unerwartet Text');
        [$searchable, $did] = PdfText::ensure($image);
        check($did === true && PdfText::hasText($searchable), 'Texterkennung ergänzt keinen Text');
        $v2 = values(true); $dirs[] = $v2['app']['state_dir'];
        $http2 = new LdFakeHttp(); $app2 = new App(new Config($v2), $http2); $app2->db->migrate();
        $r2 = $app2->letterPrint($image);
        $sent2 = base64_decode($http2->calls[0]['body']['letter']['base64_file'], true);
        check($r2['ocr'] === true && is_string($sent2) && PdfText::hasText($sent2) && str_contains($r2['message'], 'Texterkennung'), 'Bild-PDF nicht mit Textebene gesendet');
    } else {
        echo "Texterkennung übersprungen (tesseract fehlt).\n";
    }

    // 5. Versandte Rechnungen bleiben für die Vorgänge stehen; das PDF verschwindet nach der Frist.
    $app->db->query("UPDATE invoice_inbox SET lxp_mode='test', received_at=?", [time() - 30 * 86400]);
    $other = ['number' => 'RE2026-0099', 'invoice_date' => '2026-03-16', 'amount_cents' => 1000, 'patient_name' => 'Max Mustermann', 'patient_birthdate' => '1970-01-01'];
    $app->storeInvoice($other, "%PDF-1.6\nx\n", true);
    $old = $app->db->one("SELECT lxp_status, pdf FROM invoice_inbox WHERE invoice_number=? AND superseded_at IS NULL", [$r['number']]);
    check($old !== null && $old['lxp_status'] === 'sent' && $old['pdf'] === null, 'Versandte Rechnung wurde aufgeräumt oder das PDF blieb liegen');
    // 6. Ablage für die Steuerberatung: nur mit eingeschalteter Option, Dateiname mit _Post, Fehler der Ablage stoppen den Versand nicht.
    foreach ([false, true] as $with) {
        $v3 = values(true, true); $dirs[] = $v3['app']['state_dir'];
        $v3['invoice_export'] = ['enabled' => true, 'ziel' => 'steuerbuero', 'directory' => 'Rechnungen/{jahr}/{monat}', 'when' => 'paid', 'letter' => $with];
        $export = new LdFakeExport(new Config($v3)); $http3 = new LdFakeHttp();
        $app3 = new App(new Config($v3), $http3, null, null, $export); $app3->db->migrate();
        $r3 = $app3->letterPrint($text);
        if (!$with) { check($export->files === [] && $r3['filed'] === null && count($http3->calls) === 1, 'Ablage ohne Option'); continue; }
        $names = array_keys($export->files);
        check(count($names) === 1 && str_ends_with($names[0], '_Post.pdf') && str_contains($names[0], $r3['number']) && $export->folders[$names[0]] === 'Rechnungen/2026/05' && $r3['filed'] === true
            && str_contains($r3['message'], 'Ablage gespeichert') && str_starts_with($export->files[$names[0]], '%PDF-'), 'Ablage der Postrechnung: ' . json_encode($names) . ' ' . $r3['message']);
        $export->fail = true;
        $v4 = values(true); $dirs[] = $v4['app']['state_dir'];
        $v4['invoice_export'] = $v3['invoice_export'];
        $export4 = new LdFakeExport(new Config($v4)); $export4->fail = true; $http4 = new LdFakeHttp();
        $app4 = new App(new Config($v4), $http4, null, null, $export4); $app4->db->migrate();
        $r4 = $app4->letterPrint($text);
        check(count($http4->calls) === 1 && $r4['filed'] === false && str_contains($r4['message'], 'NICHT in der Ablage'), 'Fehler der Ablage stoppt den Versand oder bleibt unbemerkt');
    }

    // 7. Ab Werk (auch ohne den Eintrag in den Einstellungen, also nach dem Update): Der Brief wartet, bis jemand „Verschicken“ klickt.
    $neu = function (string $mode = 'live', bool $inbox = true) use (&$dirs): array {
        $v = values(true, $inbox, $mode, false); $dirs[] = $v['app']['state_dir'];
        $http = new LdFakeHttp(); $app = new App(new Config($v), $http); $app->db->migrate();
        return [$app, $http, $v];
    };
    [$a, $h, $v7] = $neu();
    $r = $a->letterPrint($text);
    $liste = $a->briefe()->liste();
    check($r['wartet'] === true && $h->calls === [] && str_contains($r['message'], 'Bestätigung') && !str_contains($r['message'], 'Musterfrau'), 'Brief ging ohne Bestätigung hinaus: ' . json_encode($r));
    check(count($liste) === 1 && $liste[0]['nummer'] === $r['number'] && $liste[0]['seiten'] >= 1 && $liste[0]['anschrift'] !== [] && $liste[0]['grund'] === '', 'Wartender Brief: ' . json_encode($liste, JSON_UNESCAPED_UNICODE));
    $id = $liste[0]['id'];
    check($a->briefHinweise('/kasse')[0]['zahl'] === 1 && array_sum(array_column($a->hinweise('/kasse'), 'zahl')) === 0, 'Brief zählt in der Seitenleiste nicht genau einmal');
    $a->letterPrint($text);         // noch einmal gedruckt: ersetzt den ersten, kein zweiter Brief
    check($a->briefe()->zahl() === 1 && ($id2 = $a->briefe()->liste()[0]['id']) !== $id, 'Zweiter Druck: ein Brief');
    rejects(fn() => $a->briefSenden($id), 'Ersetzte Fassung verschickt', 409);
    $a->storeInvoice(['number' => $r['number'], 'invoice_date' => '2026-05-04', 'amount_cents' => 1000, 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1970-01-01'], $text);
    check($a->briefe()->zahl() === 1, 'Druck auf „vKasse“ lässt den wartenden Brief still verschwinden');
    $id = $a->briefe()->liste()[0]['id'];
    $vg = array_values(array_filter((new Vorgaenge($a->db, new Config($v7)))->list('tag', date('Y-m-d'))['items'], fn($i) => $i['number'] === $r['number']));
    check(($vg[0]['status'] ?? '') === 'Brief wartet auf Bestätigung', 'Vorgänge: ' . json_encode($vg));
    // Nie still gelöscht, auch nicht nach der Frist des Rechnungseingangs
    $a->db->query('UPDATE invoice_inbox SET received_at=received_at-90*86400 WHERE id=?', [$id]);
    $a->storeInvoice($other, "%PDF-1.6\nx\n");
    check($a->briefe()->wartet($id) && PraxisherzKasse\RechnungPdf::lesen($a->db, $id) !== null, 'Wartender Brief wurde aufgeräumt');
    // Abgelehnt: wartet weiter, der Grund steht dabei
    $h->status = 402;
    rejects(fn() => $a->briefSenden($id), 'Fehler von Letterxpress', 502);
    check($a->briefe()->wartet($id) && $a->briefe()->liste()[0]['fehler'] !== '', 'Nach einem Fehler wartet der Brief nicht mehr');
    // Bestätigt: genau einmal, auch wenn während der Anfrage ein zweiter PC klickt
    $h->status = 200; $n = count($h->calls); $zweiter = [];
    $b = new App(new Config($v7), $h2 = new LdFakeHttp());
    $h->dabei = function () use ($b, $id, &$zweiter): void {
        foreach ([fn() => $b->briefSenden($id), fn() => $b->briefVerwerfen($id), fn() => $b->vorgangPost($id)] as $tun) $zweiter[] = rejects($tun, 'Gleichzeitiger Klick', 409)->getMessage();
    };
    $s7 = $a->briefSenden($id); $h->dabei = null;
    check($s7['status'] === 'sent' && count($h->calls) === $n + 1 && $h2->calls === [] && count($zweiter) === 3 && $a->briefe()->zahl() === 0, 'Bestätigter Brief: ' . json_encode([$s7, $zweiter]));
    foreach ([$a, $b] as $x) rejects(fn() => $x->briefSenden($id), 'Doppelklick verschickt noch einmal', 409);
    rejects(fn() => $a->briefVerwerfen($id), 'Verschickter Brief verworfen', 409);
    rejects(fn() => $a->letterPrint($text), 'Verschickte Rechnung noch einmal angenommen', 409);
    check(count($h->calls) === $n + 1 && $a->briefHinweise('/kasse') === [], 'Doppelversand');
    // Update von Stand 41: Spalten kommen dazu, vorhandene Rechnungen warten nicht
    $a->db->pdo->exec('ALTER TABLE invoice_inbox DROP COLUMN brief_wartet; ALTER TABLE invoice_inbox DROP COLUMN brief_info; PRAGMA user_version=41');
    $a->db->migrate();
    check($a->briefe()->zahl() === 0 && (int)$a->db->one('SELECT COUNT(*) AS n FROM invoice_inbox')['n'] > 0, 'Umstellung der Datenbank');
    // Testmodus: auch dort je Bestätigung nur ein Auftrag
    [$a, $h] = $neu('test', false);
    $a->letterPrint($text); $id = $a->briefe()->liste()[0]['id'];
    $a->briefSenden($id);
    rejects(fn() => $a->briefSenden($id), 'Testbrief doppelt', 409);
    check(count($h->calls) === 1, 'Testbrief doppelt verschickt');
    // Verwerfen: geht nicht hinaus, die Rechnung bleibt offen und lässt sich später gewöhnlich „Per Post“ schicken
    [$a, $h] = $neu();
    $a->letterPrint($text); $id = $a->briefe()->liste()[0]['id'];
    check(str_contains($a->briefVerwerfen($id)['message'], 'nicht verschickt') && $a->briefe()->zahl() === 0 && $h->calls === [] && count($a->openInbox()) === 1, 'Verwerfen');
    rejects(fn() => $a->briefSenden($id), 'Verworfener Brief verschickt', 409);
    check($a->vorgangPost($id)['status'] === 'sent' && count($h->calls) === 1, '„Per Post“ nach dem Verwerfen');
    // „Per Post“ in der Kasse erledigt den wartenden Brief gleich mit, ohne zweite Bestätigung
    [$a, $h] = $neu();
    $a->letterPrint($text); $id = $a->briefe()->liste()[0]['id'];
    $a->vorgangPost($id);
    check($a->briefe()->zahl() === 0 && count($h->calls) === 1, '„Per Post“ lässt den Brief weiter warten');
    // Antwort blieb aus: unklar, nie von selbst oder per Klick ein zweites Mal
    [$a, $h] = $neu();
    $a->letterPrint($text); $id = $a->briefe()->liste()[0]['id'];
    $h->status = 0;
    rejects(fn() => $a->briefSenden($id), 'Unklarer Versand', 502);
    $h->status = 200;
    rejects(fn() => $a->briefSenden($id), 'Unklarer Brief noch einmal verschickt', 409);
    check(count($h->calls) === 1 && $a->briefe()->zahl() === 0, 'Unklarer Brief wartet noch');
    // Monatsgrenze gilt auch bei der Bestätigung; der Brief wartet weiter
    [$a, $h, $v8] = $neu();
    $a->letterPrint($text); $id = $a->briefe()->liste()[0]['id'];
    $v8['letterxpress']['grenze'] = ['briefe' => 1, 'warnung' => 80, 'mail' => ''];
    $a->db->query("INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,lxp_status,lxp_mode,lxp_sent_at) VALUES(?,?,?,?,?,?,?,?,?,?)", [str_repeat('9', 32), 'RE2026-0100', '2026-05-04', 100, 'Max Mustermann', '1970-01-01', time(), 'sent', 'live', time()]);
    $g = new App(new Config($v8), $h);
    check(str_contains(rejects(fn() => $g->briefSenden($id), 'Monatsgrenze übergangen', 409)->getMessage(), 'Monatsgrenze') && $g->briefe()->wartet($id) && $h->calls === [], 'Monatsgrenze');
    // Inzwischen bezahlt: steht dabei und geht nicht hinaus
    $a->db->query("UPDATE invoice_inbox SET mail_status='sent' WHERE id=?", [$id]);
    check($a->briefe()->liste()[0]['grund'] === 'schon per E-Mail verschickt', 'Hinweis „schon per E-Mail verschickt“');
    echo "OK: Drucker vBriefversand: Lesen, Texterkennung, Versand, Bestätigung, Schutz vor Doppelversand, Vorgänge.\n";
} finally {
    foreach ($dirs as $dir) { if (is_dir($dir)) { foreach (glob($dir . '/*') as $f) @unlink($f); @rmdir($dir); } }
}
