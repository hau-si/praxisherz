<?php
declare(strict_types=1);
// Gedruckte T2med-Rechnung bar kassiert: Zahlung über die Anmeldung ohne Aufruf aus der Akte in T2med (nur erfundene Daten).
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{App, Config, HttpClient};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
/** Nimmt nur den Akteneintrag (Transaktion) an und merkt sich Token und Kontext. */
final class AkteHttp extends HttpClient {
    public array $aufrufe = [];
    public int $status = 200;
    public ?PraxisherzKasse\TransportError $fehler = null;
    public function __construct() {}
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        if ($method !== 'POST' || !str_ends_with($url, '/r4')) throw new RuntimeException('Unerwarteter Aufruf ' . $method . ' ' . $url);
        $token = ''; foreach ($headers as $h) if (str_starts_with($h, 'Authorization: Bearer ')) $token = substr($h, 22);
        $kontext = '';
        foreach ($body['entry'][0]['resource']['identifier'] ?? [] as $i) if (($i['system'] ?? '') === 'https://fhir.t2med.de/identifier/kontext') $kontext = $i['value'];
        $this->aufrufe[] = [$token, $kontext];
        if ($this->fehler !== null) throw $this->fehler;
        if ($this->status !== 200) return ['status' => $this->status, 'body' => null];
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => [['response' => ['status' => '201 Created', 'location' => 'Observation/obs-1/_history/1']]]]];
    }
}
function konfig(string $state): Config {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = $state; $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['sumup'] = ['mode' => 'live', 'api_key' => 'k', 'affiliate_key' => 'a', 'app_id' => 'test.app', 'merchant_code' => 'MTEST', 'reader_id' => 'reader-test'];
    $v['fhir'] = ['mode' => 'live', 'base_url' => 'https://t2med.test/aps/fhir/api/r4', 'launch_urls' => ['https://t2med.test/aps/fhir/api/r4'], 'api_key' => 'f', 'entry_code' => 'ZAHLUNG', 'ca_file' => ''];
    $v['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
    $v['practice'] = ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'];
    return new Config($v);
}
function besuch(App $app, string $url): array {
    parse_str((string)parse_url($url, PHP_URL_FRAGMENT), $f);
    $x = $app->exchange($f['launch'], null); $b = $app->browser($x['cookie']);
    return [$app->visit($b, $x['visit_id']), $b];
}
/** Rechnung in den Eingang, bar kassieren; liefert Vorgang, Browser und Zahlung. */
function bar(App $app, string $nummer, string $name, string $geb): array {
    $app->storeInvoice(['number' => $nummer, 'invoice_date' => date('Y-m-d'), 'amount_cents' => 2000, 'patient_name' => $name, 'patient_birthdate' => $geb]);
    $id = ''; foreach ($app->openInbox() as $o) if ($o['number'] === $nummer) $id = $o['id'];
    [$v, $b] = besuch($app, $app->inboxVisit($id)['url']);
    $z = $app->startInvoice($v, ['invoice_id' => $id, 'method' => 'cash', 'request_id' => App::id()]);
    check($z['payment_status'] === 'successful', 'Barzahlung nicht erfolgreich');
    return [$v, $b, $z];
}

$dirs = [];
try {
    check(App::namensTeile('Dr. med. Erika Maria Musterfrau') === [['Erika Maria', 'Musterfrau'], ['Erika', 'Maria Musterfrau']] && App::namensTeile('Musterfrau') === [], 'Namensteilung');

    // 1. Kein Zugang von der Basis (Einrichtung → T2med → Zugang je Modul): wie bisher nur abschließen, nichts an T2med.
    $dirs[] = $s = sys_get_temp_dir() . '/ks-oa-' . bin2hex(random_bytes(6)); mkdir($s, 0700);
    $http = new AkteHttp(); $app = new App(konfig($s), $http); $app->db->migrate();
    $app->zugangOhneAkte = fn() => null;
    $app->kontextOhneAkte = fn() => throw new RuntimeException('darf nicht aufgerufen werden');
    [$v, $b, $z] = bar($app, 'RE2026-0101', 'Erika Musterfrau', '1980-04-12');
    check($app->state($v, $b)['akte_ohne_aufruf'] === false, 'ohne Zugang kein Eintrag angekündigt');
    check($app->state($v, $b)['akte_hinweis'] === '', 'ohne Admin kein Hinweis auf die ausgeschaltete Stufe');
    check($app->state($v, $b)['auto_dokument'] === false, 'automatischer Eintrag ist ohne Zugang aus');
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && $d['error_message'] === '' && $http->aufrufe === [], 'ohne Zugang nichts an T2med');

    // 2. Mit Zugang der Basis: Suche nach Name und Geburtsdatum, Eintrag mit Zugangstoken und neuem Kontext.
    $dirs[] = $s = sys_get_temp_dir() . '/ks-oa-' . bin2hex(random_bytes(6)); mkdir($s, 0700);
    $http = new AkteHttp(); $app = new App(konfig($s), $http); $app->db->migrate();
    $gesucht = [];
    $app->zugangOhneAkte = fn() => ['token' => 'zugang-1', 'lanr' => '123456789'];
    $app->kontextOhneAkte = function (array $zugang, array $p) use (&$gesucht): string {
        $gesucht[] = array_diff_key($p, ['pruefen' => 1]);
        // die Prüfung des Aufrufers: Name in T2med muss zum Namen auf der Rechnung passen
        if (($p['nachname'] ?? '') === 'Musterfrau') check(($p['pruefen'])(['name' => 'Erika Musterfrau', 'geburtsdatum' => '1980-04-12']) && !($p['pruefen'])(['name' => 'Erika Muster', 'geburtsdatum' => '1980-04-12']), 'Namensprüfung');
        if (($p['nachname'] ?? '') === 'Musterfrau' || ($p['pid'] ?? '') === 'pat-7') return 'kx-' . count($gesucht);
        throw new RuntimeException('In T2med gibt es keinen Patienten mit diesem Namen, Geburtsdatum.');
    };
    [$v, $b, $z] = bar($app, 'RE2026-0102', 'Dr. Erika Musterfrau', '1980-04-12');
    check($app->state($v, $b)['akte_ohne_aufruf'] === true, 'Eintrag ohne Aufruf nicht angekündigt');
    // Einstellung „Nach der Bezahlung automatisch in T2med eintragen“ kommt im Zustand an (app.js schreibt dann ohne Klick)
    $werte = konfig($s)->values;
    $werte['fhir']['auto_document'] = true;
    check((new App(new Config($werte), $http))->state($v, $b)['auto_dokument'] === true, 'automatischer Eintrag nicht angekündigt');
    $werte['fhir']['auto_document'] = 'ja';
    $falsch = false; try { new Config($werte); } catch (Throwable) { $falsch = true; }
    check($falsch, 'fhir.auto_document muss true oder false sein');
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && $d['error_message'] === '' && $http->aufrufe === [['zugang-1', 'kx-1']], 'Zahlung ohne Aufruf aus der Akte eingetragen: ' . json_encode([$d, $http->aufrufe]));
    check($gesucht === [['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1980-04-12']], 'Suche: ' . json_encode($gesucht));

    // 3. Patient kam früher aus T2med: Lesen über seine T2med-ID statt Suche.
    $app->db->query("INSERT INTO visits(id, context_id, patient_id, patient_name, patient_birthdate, patient_address, oauth_cipher, created_at, expires_at) VALUES('alt1', 'ctx-alt', 'pat-7', 'Max Mustermann', '1975-01-02', '[]', '', 1, 2)");
    $gesucht = []; $http->aufrufe = [];
    [$v, , $z] = bar($app, 'RE2026-0103', 'Max Mustermann', '1975-01-02');
    $d = $app->document($v, $z['id']);
    check(print_r($d, true) && $d["error_message"] === "" && $gesucht === [["pid" => "pat-7", 'geburtsdatum' => '1975-01-02']] && $http->aufrufe === [['zugang-1', 'kx-1']], 'über T2med-ID: ' . json_encode([$d, $gesucht, $http->aufrufe]));

    // 4. Nicht gefunden: beide Namensteilungen versucht, Zahlung trotzdem abgeschlossen, Hinweis statt Eintrag.
    $gesucht = []; $http->aufrufe = [];
    [$v, , $z] = bar($app, 'RE2026-0104', 'Anna Lena Beispiel', '1990-05-06');
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && str_contains($d['error_message'], 'Nicht in T2med eingetragen') && str_contains($d['error_message'], 'von Hand') && $http->aufrufe === []
        && array_column($gesucht, 'nachname') === ['Beispiel', 'Lena Beispiel'], 'nicht gefunden: ' . json_encode([$d, $gesucht]));

    // 5. Ohne Zugang der Basis (abgemeldet): wie bisher, ohne Hinweis.
    $app->zugangOhneAkte = fn() => null;
    [$v, $b, $z] = bar($app, 'RE2026-0105', 'Erika Musterfrau', '1980-04-12');
    check($app->state($v, $b)['akte_ohne_aufruf'] === false && $app->document($v, $z['id'])['error_message'] === '', 'ohne Anmeldung nur abschließen');
    // Hinweis mit Weg zur Einstellung der Basis: eingeschaltet ohne Anmeldung für alle, ausgeschaltet nur für Admins
    $dirs[] = $vd = sys_get_temp_dir() . '/ks-ov-' . bin2hex(random_bytes(6)); mkdir($vd, 0700);
    $menue = static fn(bool $admin): array => ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_ROLLE' => $admin ? 'admin' : 'benutzer'];
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', $menue(false), $vd));
    check(PraxisherzKasse\Suite::ohneAufruf() === 'aus' && $app->state($v, $b)['akte_hinweis'] === '', 'aus: MFA bekommt keinen Hinweis');
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', $menue(true), $vd));
    check($app->state($v, $b)['akte_hinweis'] === 'zugang', 'aus: Admin bekommt den Weg zum Zugang je Modul');
    file_put_contents("$vd/kasse.json", json_encode(['t2med_geraet' => ['datei' => "$vd/zugang/kasse.json", 'client_id' => 'praxisherz']]));
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', $menue(false), $vd));
    check(PraxisherzKasse\Suite::ohneAufruf() === 'anmeldung' && $app->state($v, $b)['akte_hinweis'] === 'anmeldung', 'eingeschaltet, Anmeldung fehlt');
    PraxisherzKasse\Suite::use(null);

    // 6. T2med lehnt den Eintrag ab: abgeschlossen mit Hinweis, kein Wiederholen über die Kasse.
    $app->zugangOhneAkte = fn() => ['token' => 'zugang-2', 'lanr' => '123456789'];
    $http->status = 422; $http->aufrufe = [];
    [$v, , $z] = bar($app, 'RE2026-0106', 'Erika Musterfrau', '1980-04-12');
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && str_contains($d['error_message'], 'Nicht in T2med eingetragen') && count($http->aufrufe) === 1, 'Ablehnung: ' . json_encode($d));
    $http->status = 503;
    [$v, , $z] = bar($app, 'RE2026-0107', 'Erika Musterfrau', '1980-04-12');
    check(str_contains($app->document($v, $z['id'])['error_message'], 'ungeklärt'), 'unklarer Ausgang: in der Akte nachsehen');
    // 7. Freie Eingabe mit Patient aus dem Telefonbuch: Suche mit Name und Geburtsdatum, Patientennummer muss passen.
    $http->status = 200; $http->aufrufe = [];
    $gesucht = [];
    $app->kontextOhneAkte = function (array $zugang, array $p) use (&$gesucht): string { $gesucht[] = $p; return 'kb-1'; };
    [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
    $app->saveService($mv, ['label' => 'Attest', 'price' => '15,00']);
    $ids = $app->db->query('SELECT id FROM services')->fetchAll(PDO::FETCH_COLUMN);
    check($app->state($mv, $mb)['akte_ohne_aufruf'] === false, 'freie Eingabe ohne Patient: kein Eintrag angekündigt');
    $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12', 'patient_nummer' => '004711']);
    $mv = $app->visit($mb, $mv['id']);
    check($mv['patient_nummer'] === '4711' && $app->state($mv, $mb)['akte_ohne_aufruf'] === true, 'Telefonbuch-Patient: Eintrag angekündigt');
    $d = $app->document($mv, $z['id']);
    check($d['error_message'] === '' && $http->aufrufe === [['zugang-2', 'kb-1']] && $gesucht === [['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1980-04-12', 'nummer' => '4711']], 'freie Eingabe über die Patientennummer: ' . json_encode([$d, $gesucht, $http->aufrufe]));
    // ohne Patientennummer (von Hand) nur abschließen
    [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
    $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Jonas Probe', 'patient_birthdate' => '1991-09-03']);
    $http->aufrufe = [];
    check($app->document($app->visit($mb, $mv['id']), $z['id'])['error_message'] === '' && $http->aufrufe === [], 'freie Eingabe von Hand: nichts an T2med');
    // 8. Zugang „GDT“: freie Eingabe mit Telefonbuch-Patient geht ohne Auftrag nach Patientennummer als GDT-Ergebnis an T2med (kein FHIR).
    $dirs[] = $g = sys_get_temp_dir() . '/ks-gdt-' . bin2hex(random_bytes(6)); mkdir("$g/verb", 0700, true); mkdir("$g/erg", 0770);
    PraxisherzKasse\Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    require_once PraxisherzKasse\Suite::$helper;
    file_put_contents("$g/verb/kasse.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false, 'ordner' => "$g/erg"]]));
    $app->kontextOhneAkte = fn() => throw new RuntimeException('bei GDT kein FHIR');
    // ohne erkannten PC des Browsers: nichts an einen beliebigen Agent, Abschluss mit Hinweis
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'carla'], "$g/verb"));
    [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
    $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12', 'patient_nummer' => '004711']);
    $d = $app->document($app->visit($mb, $mv['id']), $z['id']);
    check(str_contains($d['error_message'], 'Diesen PC erkennen') && glob("$g/erg/gdt-*.json") === [], 'GDT ohne erkannten PC: nichts geschickt: ' . json_encode($d));
    $pc = ['id' => str_repeat('e', 16), 'name' => 'PC-Kasse', 'online' => false];
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode($pc))], "$g/verb"));
    [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
    $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12', 'patient_nummer' => '004711']);
    $d = $app->document($app->visit($mb, $mv['id']), $z['id']);
    check(str_contains($d['error_message'], 'meldet sich nicht') && glob("$g/erg/gdt-*.json") === [], 'GDT mit Agent ohne Verbindung: nichts geschickt');
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['online' => true] + $pc))], "$g/verb"));
    [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
    $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12', 'patient_nummer' => '004711']);
    $mv = $app->visit($mb, $mv['id']);
    check($app->state($mv, $mb)['akte_ohne_aufruf'] === true, 'GDT: Eintrag angekündigt');
    $http->aufrufe = [];
    $d = $app->document($mv, $z['id']);
    $dateien = glob("$g/erg/gdt-*.json");
    $j = json_decode((string)file_get_contents($dateien[0] ?? '/dev/null'), true);
    check($d['doc_status'] === 'written' && $d['error_message'] === '' && $http->aufrufe === [] && count($dateien) === 1 && ($j['patient']['nummer'] ?? '') === '4711'
        && ($j['patient']['nachname'] ?? '') === 'Musterfrau' && str_contains((string)($j['text'] ?? ''), 'Barzahlung') && ($j['platz'] ?? '') === str_repeat('e', 16), 'GDT ohne Auftrag an den PC des Browsers: ' . json_encode([$d, $j]));
    // 9. Aufruf aus T2med über FHIR und GDT zusätzlich an: Reihenfolge, Ablauf nach 4 Stunden, Ablehnung, ungeklärter Ausgang
    foreach (glob("$g/erg/gdt-*.json") as $f) unlink($f);
    file_put_contents("$g/verb/kasse.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$g/erg"]]));
    $kPc = new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['online' => true] + $pc))], "$g/verb");
    PraxisherzKasse\Suite::use($kPc);
    $app->zugangOhneAkte = null;
    $bezahlt = function (string $nr, int $bis) use ($app, $ids): array {
        [$mv, $mb] = besuch($app, $app->manualOpen()['url']);
        $z = $app->start($mv, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash', 'patient_name' => 'Erika Musterfrau', 'patient_birthdate' => '1980-04-12', 'patient_nummer' => $nr]);
        // als Aufruf aus T2med führen (Kontext, T2med-ID, Token)
        $c = (new ReflectionMethod($app, 'encrypt'))->invoke($app, 'tok-aufruf');
        $app->db->query('UPDATE visits SET context_id=?, patient_id=?, oauth_cipher=?, expires_at=? WHERE id=?', ['ctx-' . $nr, 'pat-' . $nr, $c, $bis, $mv['id']]);
        return [$app->visit($mb, $mv['id']), $z, $mb];
    };
    $gdt = fn(): int => count(glob("$g/erg/gdt-*.json"));
    [$v, $z] = $bezahlt('5001', time() + 3600);
    $http->aufrufe = []; $http->status = 200;
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && $d['akte_weg'] === '' && $http->aufrufe === [['tok-aufruf', 'ctx-5001']] && $gdt() === 0, 'gültiger Aufruf: über FHIR: ' . json_encode($d));
    [$v, $z, $mb] = $bezahlt('5002', time() - 60);
    $http->aufrufe = [];
    $d = $app->document($v, $z['id']);
    $j = json_decode((string)file_get_contents(glob("$g/erg/gdt-*.json")[0] ?? '/dev/null'), true);
    check($d['doc_status'] === 'written' && $http->aufrufe === [] && str_contains($d['akte_weg'], 'per GDT, weil der Zugang aus T2med abgelaufen war') && ($j['patient']['nummer'] ?? '') === '5002' && $j['platz'] === str_repeat('e', 16),
        'nach 4 Stunden per GDT an den PC des Browsers: ' . json_encode([$d, $j]));
    $weg = false; try { $app->visit($mb, $v['id']); } catch (PraxisherzKasse\Problem) { $weg = true; }
    check($weg, 'abgelaufener Vorgang ist nach dem Eintrag nicht mehr erreichbar');
    [$v, $z] = $bezahlt('5003', time() + 3600);
    $http->status = 403;
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'written' && str_contains($d['akte_weg'], 'abgelehnt') && $gdt() === 2, 'abgelehnt: per GDT weiter: ' . json_encode($d));
    [$v, $z] = $bezahlt('5004', time() + 3600);
    $http->status = 503;
    $d = $app->document($v, $z['id']);
    check($d['doc_status'] === 'unknown' && $gdt() === 2 && $app->document($v, $z['id'])['doc_status'] === 'unknown' && $gdt() === 2, 'ungeklärt: nicht per GDT und nicht ohne Bestätigung noch einmal: ' . json_encode($d));
    $http->status = 200;
    // T2med-Server nimmt keine Verbindung an (Zeitablauf vor dem Senden): sicher nicht geschrieben, GDT übernimmt
    $s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)explode(':', stream_socket_get_name($s, false))[1];
    try { (new PraxisherzKasse\HttpClient())->request('POST', "https://127.0.0.1:$port/fhir", [], ['x' => 1]); check(false, 'Antwort ohne Server'); }
    catch (PraxisherzKasse\TransportError $e) { check($e->ambiguous === false && str_contains($e->getMessage(), 'cURL 28') && !str_contains($e->getMessage(), 'offen'), 'Zeitablauf vor dem Senden ist nicht ungeklärt: ' . $e->getMessage()); $vorSenden = $e; }
    [$v, $z] = $bezahlt('5006', time() + 3600);
    $http->fehler = $vorSenden;
    $d = $app->document($v, $z['id']);
    $http->fehler = null;
    check($d['doc_status'] === 'written' && $gdt() === 3 && str_contains($d['akte_weg'], 'nicht erreichbar'), 'Server aus: per GDT: ' . json_encode($d));
    // Unterschriebenes Dokument der Signatur: Zugang abgelaufen, PDF und Eintrag per GDT an den PC, an dem der Besuch geöffnet wurde
    [$v, $z] = $bezahlt('5005', time() - 60);
    foreach (glob("$g/erg/gdt-*.json") as $f) unlink($f);
    file_put_contents("$g/9.json", json_encode(['vorgang' => 9, 'ref' => $v['id'], 'titel' => 'IGeL-Vertrag', 'akte' => 'Aufgeklärt', 'zeit' => time()]));
    file_put_contents("$g/9.pdf", "%PDF-1.4 erfunden");
    PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', [], "$g/verb"));      // Hintergrunddienst: niemand angemeldet, kein PC
    $h = (new ReflectionMethod($app, 'signaturEinzeln'))->invoke($app, "$g/9.json", "$g/9.pdf", "$g/9.marke", 9, time());
    $j = json_decode((string)file_get_contents(glob("$g/erg/gdt-*.json")[0] ?? '/dev/null'), true);
    check($gdt() === 1 && str_contains($h, 'per GDT, weil') && $j['pdf'] !== '' && $j['text'] === 'Aufgeklärt' && $j['patient']['nummer'] === '5005' && $j['platz'] === str_repeat('e', 16), 'Signatur nach Ablauf per GDT: ' . json_encode([$h, $j]));
    PraxisherzKasse\Suite::use(null);
    echo "Kasse: Zahlung ohne Aufruf aus der Akte in Ordnung.\n";
} finally {
    foreach ($dirs as $d) if (is_dir($d)) exec('rm -rf ' . escapeshellarg($d));
}
