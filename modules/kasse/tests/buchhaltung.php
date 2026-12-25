<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Buchhaltung: Buchungen aus Zahlungen und Stornos, DATEV-Buchungsstapel (CSV und ZIP), Monatskacheln, Nachträge,
// Automatik am Monatsanfang, Lexware Office (nachgestellte Schnittstelle), Einstellungen und Datenschutz. Nur erfundene Daten.
require __DIR__ . '/lib.php';
use PraxisherzKasse\{App, Buchhaltung, Config, Lexware, LexwareFehler, Problem, Settings, SettingsPage, Zip};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function problem(callable $fn, string $message, int $http = 422): Problem {
    try { $fn(); } catch (Problem $e) { check($e->http === $http, $message . ' (HTTP ' . $e->http . ': ' . $e->getMessage() . ')'); return $e; }
    throw new RuntimeException($message);
}
function config(string $state, array $buch = []): Config {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = $state;
    $v['app']['encryption_key'] = str_repeat('b', 64);
    $v['sumup'] = ['mode' => 'mock']; $v['fhir'] = ['mode' => 'mock', 'entry_code' => 'ZAHLUNG'];
    $v['practice'] = ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'];
    $v['tax'] = ['rate' => 1900];
    $v['buchhaltung'] = $buch + ['datev' => true, 'berater' => '1234567', 'mandant' => '10001', 'kontenrahmen' => 'skr03'];
    return new Config($v);
}
function ts(string $wann): int { return (new DateTimeImmutable($wann, new DateTimeZone('Europe/Berlin')))->getTimestamp(); }
/** IGeL-Zahlung (Testmodus) mit Leistungen, bezahlt zum Zeitpunkt $paidAt. */
function pay(App $app, array $ids, int $paidAt, string $method = 'card'): array {
    $launch = $app->launch(['context_id' => 'ctx-' . bin2hex(random_bytes(4)), 'oauth_token' => '', 'fhir_base_url' => '']);
    parse_str(parse_url($launch['url'], PHP_URL_FRAGMENT), $fragment);
    $exchange = $app->exchange($fragment['launch'], null);
    $visit = $app->visit($app->browser($exchange['cookie']), $exchange['visit_id']);
    $p = $app->start($visit, ['services' => $ids, 'request_id' => App::id(), 'method' => 'card']);
    $app->mock($visit, ['payment_id' => $p['id'], 'status' => 'successful']);
    $app->db->query('UPDATE payments SET paid_at=?, payment_method=? WHERE id=?', [$paidAt, $method, $p['id']]);
    return $app->db->one('SELECT * FROM payments WHERE id=?', [$p['id']]);
}
/** Bezahlte T2med-Rechnung (ohne Umsatzsteuer) direkt anlegen; $echt = keine Testzahlung. */
function t2med(App $app, string $nummer, int $cent, int $paidAt, string $method = 'cash', bool $echt = false): string {
    $vid = App::id(); $pid = App::id();
    $app->db->query("INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?)", [$vid, 'ctx-' . $vid, 'p1', 'Mustermann, Max', '', $paidAt, $paidAt + 3600]);
    $app->db->query("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at,paid_at,t2med_invoice,payment_method,transaction_id)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [$pid, $vid, App::id(), 'h', 'ref-' . $pid, $echt ? 'rdr_beispiel' : 'mock-reader', $cent, '[]', 'successful', $paidAt, $paidAt, $nummer, $method, 'BAR-' . $pid]);
    return $pid;
}
function zeilen(string $csv): array { return array_map(static fn($z) => str_getcsv($z, ';', '"', ''), explode("\r\n", rtrim($csv, "\r\n"))); }

$dirs = [];
try {
    $state = sys_get_temp_dir() . '/ks-buch-' . bin2hex(random_bytes(6)); $dirs[] = $state; mkdir($state, 0700);
    $app = new App(config($state)); $app->db->migrate();
    check((int)$app->db->query('PRAGMA user_version')->fetchColumn() === 39, 'Datenbank nicht auf Version 39');

    // Leistungen: eine mit 19 % Umsatzsteuer, eine ohne.
    $launch = $app->launch(['context_id' => 'setup', 'oauth_token' => '', 'fhir_base_url' => '']);
    parse_str(parse_url($launch['url'], PHP_URL_FRAGMENT), $f); $e = $app->exchange($f['launch'], null);
    $v = $app->visit($app->browser($e['cookie']), $e['visit_id']);
    $app->saveService($v, ['label' => 'Reiseimpfberatung', 'price' => '59,50', 'vat' => true]);
    $app->saveService($v, ['label' => 'Untersuchung', 'price' => '20,00', 'goae_code' => '5', 'factor' => '2,3']);
    $ids = array_column($app->db->query('SELECT id,label FROM services')->fetchAll(), 'id', 'label');

    // Oktober: IGeL (Karte, gemischt), T2med (bar); November: IGeL bar.
    $p1 = pay($app, [$ids['Reiseimpfberatung'], $ids['Untersuchung']], ts('2026-10-05 10:00'));
    $t1 = t2med($app, 'RE2026-0101', 13120, ts('2026-10-07 11:00'));
    $p2 = pay($app, [$ids['Untersuchung']], ts('2026-11-03 09:00'), 'cash');
    $b = $app->buchhaltung();
    $okt = $b->liste(...$b->zeitraum('2026-10'));
    check(array_keys($okt) === ['z:' . $p1['id'], 'z:' . $t1], 'Posten im Oktober falsch: ' . json_encode(array_keys($okt)));
    check($okt['z:' . $p1['id']]['zeilen'] === [[2000, 0], [5950, 1900]], 'Aufteilung nach Steuersatz falsch: ' . json_encode($okt['z:' . $p1['id']]['zeilen']));
    check($okt['z:' . $t1]['zeilen'] === [[13120, 0]] && $okt['z:' . $t1]['t2med'], 'T2med-Rechnung nicht ohne Umsatzsteuer');

    // DATEV-CSV: Kopf, Spalten, Konten, Soll/Haben, Belegdatum, Windows-1252, ohne Patientennamen.
    $csv = $b->csv($okt, '2026-10', ts('2026-11-01 00:05'));
    check(!str_contains($csv, 'Mustermann') && !mb_check_encoding($csv, 'UTF-8'), 'Patientenname in der Datei oder Datei nicht in Windows-1252');
    check(str_contains(mb_convert_encoding($csv, 'UTF-8', 'Windows-1252'), 'Gegenkonto (ohne BU-Schlüssel)'), 'Spaltenkopf nicht in Windows-1252');
    $z = zeilen($csv);
    check($z[0][0] === 'EXTF' && $z[0][1] === '700' && $z[0][2] === '21' && $z[0][3] === 'Buchungsstapel' && $z[0][4] === '13' && count($z[0]) === 31, 'Kopfzeile falsch: ' . json_encode($z[0]));
    check($z[0][10] === '1234567' && $z[0][11] === '10001' && $z[0][12] === '20260101' && $z[0][13] === '4' && $z[0][14] === '20261001' && $z[0][15] === '20261031' && $z[0][26] === '03', 'Berater, Zeitraum oder SKR falsch');
    check(count($z[1]) === 125 && count(Buchhaltung::spalten()) === 125 && $z[1][47] === 'Zusatzinformation - Art 1' && $z[1][124] === 'Abw. Skontokonto', 'Spaltenzahl falsch: ' . count($z[1]));
    check(count($z) === 5, 'Drei Buchungszeilen erwartet');
    foreach (array_slice($z, 2) as $zeile) check(count($zeile) === 125, 'Buchungszeile mit falscher Spaltenzahl');
    check($z[2][0] === '20,00' && $z[2][1] === 'S' && $z[2][6] === '1360' && $z[2][7] === '8100' && $z[2][9] === '0510', 'IGeL ohne USt falsch: ' . json_encode(array_slice($z[2], 0, 14)));
    check($z[3][0] === '59,50' && $z[3][7] === '8400' && str_starts_with($z[3][13], 'TEST IGeL Karte'), 'IGeL 19 % falsch: ' . json_encode(array_slice($z[3], 0, 14)));
    check($z[4][0] === '131,20' && $z[4][6] === '1000' && $z[4][7] === '8100' && $z[4][10] === 'RE2026-0101' && $z[4][13] === 'TEST Privatliquidation Bar', 'T2med bar falsch: ' . json_encode(array_slice($z[4], 0, 14)));

    // Mit Patientennamen (Schalter) und SKR 04.
    $b4 = new Buchhaltung($app->db, config($state, ['namen' => true, 'kontenrahmen' => 'skr04']));
    $z4 = zeilen($b4->csv($okt, '2026-10', time()));
    check($z4[0][26] === '04' && $z4[4][6] === '1600' && $z4[4][7] === '4100' && str_contains($z4[4][13], 'Mustermann, Max'), 'SKR 04 oder Name falsch');

    // Stapel: erstellen, kein zweites Mal, ZIP mit CSV und Belegen.
    $s = $b->stapelErzeugen('2026-10', 'hand', ts('2026-11-02 08:00'));
    check($s && $s['anzahl'] === 2 && $s['summe'] === 7950 + 13120, 'Stapel falsch: ' . json_encode($s));
    check($b->stapelErzeugen('2026-10', 'hand', time()) === null, 'Leerer zweiter Stapel erzeugt');
    $zip = $b->zip($s['id']);
    $liste = sys_get_temp_dir() . '/ks-buch-zip-' . bin2hex(random_bytes(4)) . '.zip'; file_put_contents($liste, $zip['daten']);
    $namen = trim((string)shell_exec('python3 -I -c ' . escapeshellarg('import sys,zipfile; z=zipfile.ZipFile(sys.argv[1]); print(z.testzip() or "ok"); print("\n".join(z.namelist()))') . ' ' . escapeshellarg($liste)));
    unlink($liste);
    $namen = explode("\n", $namen);
    check($namen[0] === 'ok' && in_array('TEST_EXTF_Buchungsstapel_2026-10_' . $s['id'] . '.csv', $namen, true), 'ZIP ungültig: ' . json_encode($namen));
    // IGeL-Beleg wird erzeugt (wenn rsvg-convert da ist), die T2med-Rechnung hat kein PDF mehr → Liste der fehlenden.
    check(in_array('Belege/fehlende-Belege.txt', $namen, true) && end($zip['fehlend']) === 'RE2026-0101' && count($zip['fehlend']) === (is_executable('/usr/bin/rsvg-convert') ? 1 : 2), 'Fehlende Belege nicht vermerkt: ' . json_encode($zip['fehlend']));
    if (is_executable('/usr/bin/rsvg-convert')) check(count(array_filter($namen, static fn($n) => str_starts_with($n, 'Belege/') && str_ends_with($n, '.pdf'))) === 1, 'IGeL-Beleg fehlt im ZIP');
    $ohnePdf = new Buchhaltung($app->db, config($state, ['pdf' => false]), fn($k) => throw new RuntimeException('PDF trotz Schalter'));
    check($ohnePdf->zip($s['id'])['fehlend'] === [], 'ZIP ohne PDF fehlgeschlagen');
    check(Zip::bauen(['a.txt' => 'x']) !== '' && (function () { try { Zip::bauen(['../x' => '']); } catch (Problem) { return true; } return false; })(), 'ZIP nimmt unsichere Namen');

    // Storno im November auf die Oktober-Zahlung: Gegenbuchung im November (Haben), Oktober bleibt übertragen.
    $storno = $app->storno($p1['id'], 'Doppelt kassiert');
    $app->db->query('UPDATE stornos SET created_at=? WHERE id=?', [ts('2026-11-04 12:00'), $storno['id']]);
    $nov = $b->liste(...$b->zeitraum('2026-11'));
    check(array_keys($nov) === ['z:' . $p2['id'], 's:' . $storno['id']], 'Storno nicht im November: ' . json_encode(array_keys($nov)));
    $zn = zeilen($b->csv($nov, '2026-11', time()));
    check($zn[3][1] === 'H' && $zn[3][0] === '20,00' && $zn[4][1] === 'H' && $zn[4][0] === '59,50' && $zn[4][7] === '8400' && $zn[3][11] === $p1['doc_number'] && str_contains($zn[3][13], 'Storno'), 'Storno-Buchung falsch: ' . json_encode(array_slice($zn[4], 0, 14)));

    // Monatskacheln: Oktober übertragen, November bereit; dann späte Zahlung mit Datum im Oktober → Nachtrag.
    $m = array_column($b->monate(2026, ts('2026-12-02 10:00')), null, 'monat');
    check(count($m) === 12 && $m['2026-10']['zustand'] === 'uebertragen' && $m['2026-11']['zustand'] === 'bereit' && $m['2026-12']['zustand'] === 'leer' && $m['2026-01']['zustand'] === 'leer', 'Zustände falsch: ' . json_encode(array_column($m, 'zustand', 'monat')));
    check($m['2026-11']['summe'] === 2000 - 7950 && $m['2026-10']['stapel'][0]['anzahl'] === 2, 'Monatssumme oder Stapel falsch');
    check(count($b->monate(2026, ts('2026-11-15 10:00'))) === 11 && array_column($b->monate(2026, ts('2026-11-15 10:00')), 'zustand', 'monat')['2026-11'] === 'laeuft', 'Laufender Monat falsch');
    t2med($app, 'RE2026-0102', 5000, ts('2026-10-30 16:00'), 'transfer');
    $m = array_column($b->monate(2026, ts('2026-12-02 10:00')), null, 'monat');
    check($m['2026-10']['zustand'] === 'nachtrag' && $m['2026-10']['offen'] === 1, 'Nachtrag nicht erkannt');
    $nach = $b->stapelErzeugen('2026-10', 'hand', time());
    check($nach['anzahl'] === 1 && zeilen((string)$b->stapel($nach['id'])['csv'])[2][6] === '1200', 'Nachtrag nicht nur mit der neuen Buchung (Überweisung → 1200)');

    // Automatik: DATEV ab Dezember eingeschaltet → am 1. Januar entsteht die Datei für Dezember, November (vorher) nicht.
    $app->db->query("INSERT INTO settings(key,value,updated_at) VALUES('buchhaltung.datev_ab',?,0)", [(string)ts('2026-12-01 09:00')]);
    $p3 = pay($app, [$ids['Untersuchung']], ts('2026-12-10 10:00'));
    check($b->lauf(ts('2026-12-20 10:00')) === [], 'Automatik vor Monatsende');
    $lauf = $b->lauf(ts('2027-01-01 00:01'));
    check($lauf === ['DATEV 2026-12: 1 Buchungen'], 'Automatik am Monatsanfang falsch: ' . json_encode($lauf));
    check($app->db->one("SELECT art FROM buch_stapel WHERE monat='2026-11'") === null && $app->db->one("SELECT art FROM buch_stapel WHERE monat='2026-12'")['art'] === 'auto', 'Falscher Monat automatisch');
    // Nachtrag für einen Monat mit Datei geht automatisch, auch vor dem Einschalten.
    t2med($app, 'RE2026-0103', 4200, ts('2026-10-31 18:00'));
    check($b->lauf(ts('2027-01-01 00:02')) === ['DATEV 2026-10: 1 Buchungen (Nachtrag)'], 'Automatischer Nachtrag fehlt');

    // Ablage im Netzwerkspeicher: ZIP geht an die Basis; ohne gültiges Ziel bleibt die Datei zum Herunterladen, Fehler vermerkt.
    $root = suite(admin_server(), ['ablage' => ['ziele' => [['id' => 'nas', 'name' => 'NAS der Praxis']]]], [], $state); $dirs[] = $root;
    $bn = new Buchhaltung($app->db, config($state, ['datev_ziel' => 'nas', 'datev_ordner' => 'Buchhaltung/{jahr}']));
    pay($app, [$ids['Untersuchung']], ts('2027-01-05 10:00'));
    $sj = $bn->stapelErzeugen('2027-01', 'hand', time());
    $auftraege = glob("$root/ausgang/*.json");
    $meta = json_decode((string)file_get_contents($auftraege[0]), true);
    check(count($auftraege) === 1 && $meta['ziel'] === 'nas' && $meta['ordner'] === 'Buchhaltung/2027' && str_starts_with($meta['name'], 'TEST_DATEV_2027-01_'), 'Ablage falsch: ' . json_encode($meta));
    check($bn->stapel($sj['id'])['ablage'] === 'ok', 'Ablage nicht vermerkt');
    $bf = new Buchhaltung($app->db, config($state, ['datev_ziel' => 'weg']));
    pay($app, [$ids['Untersuchung']], ts('2027-01-06 10:00'));
    $sf = $bf->stapelErzeugen('2027-01', 'hand', time());
    check($bf->stapel($sf['id'])['ablage'] === 'fehler' && count($bf->hinweise('/kasse')) === 1, 'Fehlgeschlagene Ablage nicht gemeldet');

    // Vorgänge: Spalte Buchhaltung.
    $vg = (new PraxisherzKasse\Vorgaenge($app->db, config($state)))->list('monat', '2026-10-15');
    $r = array_column($vg['items'], null, 'number');
    check($vg['buchhaltung'] === ['datev' => true, 'lexware' => false] && $r['RE2026-0101']['buchung']['datev'] === true, 'Stand in den Vorgängen fehlt');

    // ---- Lexware Office (nachgestellt) ----
    $anfragen = []; $antworten = [];
    $senden = function (string $methode, string $url, array $kopf, ?string $body) use (&$anfragen, &$antworten): array {
        $anfragen[] = compact('methode', 'url', 'kopf', 'body');
        return array_shift($antworten) ?? [201, json_encode(['id' => '11111111-2222-4333-8444-555555555555'])];
    };
    $frei = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'; $ust = 'ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee';
    $lexConf = config($state, ['datev' => false, 'lexware' => true, 'lexware_key' => 'lx-geheim', 'lexware_frei' => $frei, 'lexware_ust' => $ust]);
    $lb = new Buchhaltung($app->db, $lexConf, fn($k) => "%PDF-1.4 Beispiel");
    $api = new Lexware('lx-geheim', Closure::fromCallable($senden), fn() => null);
    $jetzt = ts('2027-02-01 10:00');
    $app->db->query("INSERT INTO settings(key,value,updated_at) VALUES('buchhaltung.lexware_ab',?,0)", [(string)($jetzt - 60)]);
    $e1 = t2med($app, 'RE2027-0001', 8400, $jetzt - 30, 'card', true);
    pay($app, [$ids['Untersuchung']], $jetzt - 20);   // Testzahlung: nie an Lexware Office
    $e2 = pay($app, [$ids['Reiseimpfberatung'], $ids['Untersuchung']], $jetzt - 10);
    $app->db->query("UPDATE payments SET reader_id='rdr_beispiel', invoice_json=json_set(invoice_json,'$.mock',json('false')) WHERE id=?", [$e2['id']]);
    // Zeitgrenze (die Buchhaltung läuft im Dienst des Zahlungsabgleichs mit): je Lauf mindestens ein Beleg, der Rest beim nächsten Mal
    $lauf = $lb->lauf($jetzt, $api, 30, 0);
    check(count($lauf) === 1, 'Zeitgrenze beim Senden an Lexware Office');
    $lauf = [...$lauf, ...$lb->lauf($jetzt, $api)];
    check(count($lauf) === 2 && count($anfragen) === 4, 'Lexware: zwei Belege mit je PDF erwartet: ' . json_encode($lauf));
    $beleg = json_decode((string)$anfragen[0]['body'], true);
    check($anfragen[0]['methode'] === 'POST' && $anfragen[0]['url'] === 'https://api.lexware.io/v1/vouchers' && in_array('Authorization: Bearer lx-geheim', $anfragen[0]['kopf'], true), 'Lexware-Anfrage falsch');
    check($beleg['type'] === 'salesinvoice' && $beleg['voucherNumber'] === 'RE2027-0001' && $beleg['totalGrossAmount'] === 84.0 && $beleg['taxType'] === 'gross' && $beleg['useCollectiveContact'] === true
        && $beleg['voucherItems'] === [['amount' => 84.0, 'taxAmount' => 0.0, 'taxRatePercent' => 0.0, 'categoryId' => $frei]] && $beleg['voucherDate'] === '2027-02-01T00:00:00.000+01:00', 'Beleg falsch: ' . $anfragen[0]['body']);
    check(!str_contains((string)$anfragen[0]['body'], 'Mustermann') && $beleg['remark'] === 'Privatliquidation Karte', 'Patientenname an Lexware Office trotz ausgeschaltetem Schalter');
    check($anfragen[1]['url'] === 'https://api.lexware.io/v1/vouchers/11111111-2222-4333-8444-555555555555/files' && str_contains((string)$anfragen[1]['body'], 'name="file"') && str_contains((string)$anfragen[1]['body'], '%PDF-1.4 Beispiel'), 'PDF nicht angehängt');
    $beleg2 = json_decode((string)$anfragen[2]['body'], true);
    check($beleg2['voucherItems'][1] === ['amount' => 59.5, 'taxAmount' => 9.5, 'taxRatePercent' => 19.0, 'categoryId' => $ust] && $beleg2['totalTaxAmount'] === 9.5, 'Umsatzsteuer an Lexware falsch: ' . $anfragen[2]['body']);
    check((int)$app->db->one("SELECT COUNT(*) AS n FROM buch_lexware WHERE status='ok'")['n'] === 2 && $lb->lauf($jetzt + 60, $api) === [], 'Doppelt gesendet');
    // Unklarer Ausgang (Serverfehler, Zeitüberschreitung, Antwort ohne Beleg-Nummer, abgebrochener Lauf): nie von selbst erneut senden
    // (sonst womöglich doppelter Beleg), sondern zum Nachsehen vorlegen; erst die Entscheidung von Hand reiht neu ein oder schließt ab.
    $posts = static fn(array $a): int => count(array_filter($a, static fn($x) => $x['methode'] === 'POST' && str_ends_with($x['url'], '/v1/vouchers')));
    $anfragen = [];
    $u1 = t2med($app, 'RE2027-0003', 5000, $jetzt + 61, 'card', true);
    $antworten = [[503, '']];
    $lauf = $lb->lauf($jetzt + 62, $api);
    $zeile = $app->db->one('SELECT * FROM buch_lexware WHERE posten=?', ['z:' . $u1]);
    check($zeile['status'] === 'pruefen' && str_contains($zeile['fehler'], 'Bitte in Lexware Office nachsehen') && str_contains($lauf[0], 'unklar'), 'Serverfehler nicht als unklar vermerkt: ' . json_encode($zeile));
    check($lb->lauf($jetzt + 7 * 3600, $api) === [] && $posts($anfragen) === 1, 'Unklare Übertragung von selbst wiederholt');
    $hin = $lb->hinweise('/kasse');
    check($hin[0]['stufe'] === 'err' && $hin[0]['zahl'] === 1 && str_contains($hin[0]['titel'], 'in Lexware Office prüfen'), 'Hinweis „bitte prüfen“ fehlt: ' . json_encode($hin));
    $feb = array_column($lb->monate(2027, $jetzt + 70), null, 'monat')['2027-02']['lexware'];
    check($feb['pruefen'] === 1 && $feb['unklar'][0]['nummer'] === 'RE2027-0003' && $feb['unklar'][0]['summe'] === 5000 && !str_contains(json_encode($feb), 'Mustermann'), 'Unklare Übertragung fehlt in der Monatsansicht: ' . json_encode($feb));
    check($app->db->one("SELECT 1 AS x FROM buch_lexware WHERE posten=? AND status IN ('ok','fehler')", ['z:' . $u1]) === null, 'Unklare Übertragung gilt als erledigt');
    check(!$lb->unklarErledigen('z:' . $e1, false, $jetzt) && $app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $e1])['status'] === 'ok', 'Übertragener Beleg ließ sich neu einreihen');
    // „Nicht vorhanden – erneut senden“: neu eingereiht, dann einmal übertragen.
    check($lb->unklarErledigen('z:' . $u1, false, $jetzt + 70), 'Unklare Übertragung nicht neu eingereiht');
    $lb->lauf($jetzt + 71, $api);
    check($app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $u1])['status'] === 'ok' && $posts($anfragen) === 2, 'Nach der Prüfung nicht übertragen');
    // Zeitüberschreitung nach dem Senden → prüfen; „In Lexware Office vorhanden“ schließt ohne weitere Anfrage ab.
    $u2 = t2med($app, 'RE2027-0004', 6000, $jetzt + 72, 'card', true);
    $zeit = new Lexware('lx-geheim', function (string $methode, string $url) use (&$anfragen): array { $anfragen[] = ['methode' => $methode, 'url' => $url]; throw new LexwareFehler('Lexware Office nicht erreichbar (cURL 28).', true, true); }, fn() => null);
    $lb->lauf($jetzt + 73, $zeit);
    check($app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $u2])['status'] === 'pruefen', 'Zeitüberschreitung nicht als unklar vermerkt');
    check($lb->unklarErledigen('z:' . $u2, true, $jetzt + 74) && $lb->lauf($jetzt + 75, $api) === [] && $posts($anfragen) === 3, 'Bestätigter Beleg erneut gesendet');
    $zeile = $app->db->one('SELECT * FROM buch_lexware WHERE posten=?', ['z:' . $u2]);
    check($zeile['status'] === 'ok' && str_contains($zeile['fehler'], 'von Hand bestätigt'), 'Bestätigung von Hand nicht vermerkt');
    // Verbindung kam gar nicht zustande (nichts gesendet) oder „zu viele Anfragen“: gefahrlos später erneut.
    $u3 = t2med($app, 'RE2027-0005', 7000, $jetzt + 76, 'card', true);
    $ohneNetz = new Lexware('lx-geheim', fn() => throw new LexwareFehler('Lexware Office nicht erreichbar (cURL 7).', true, false), fn() => null);
    $lb->lauf($jetzt + 77, $ohneNetz);
    check($app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $u3])['status'] === 'offen', 'Fehlender Verbindungsaufbau nicht wiederholbar');
    // Antwort 2xx ohne Beleg-Nummer → unklar. Abgebrochener Lauf (Stand „sendet“ bleibt stehen) → beim nächsten Lauf prüfen statt senden.
    $app->db->query('UPDATE buch_lexware SET naechster=0 WHERE posten=?', ['z:' . $u3]);
    $antworten = [[201, '{}']];
    $lb->lauf($jetzt + 78, $api);
    check($app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $u3])['status'] === 'pruefen' && $posts($anfragen) === 4, 'Antwort ohne Beleg-Nummer nicht als unklar vermerkt');
    $app->db->query("UPDATE buch_lexware SET status='sendet' WHERE posten=?", ['z:' . $u3]);
    check($lb->lauf($jetzt + 79, $api) === [] && $posts($anfragen) === 4, 'Abgebrochene Übertragung erneut gesendet');
    $zeile = $app->db->one('SELECT * FROM buch_lexware WHERE posten=?', ['z:' . $u3]);
    check($zeile['status'] === 'pruefen' && str_contains($zeile['fehler'], 'abgebrochen'), 'Abgebrochene Übertragung nicht zum Prüfen vorgelegt: ' . json_encode($zeile));
    check($lb->unklarErledigen('z:' . $u3, true, $jetzt + 80), 'Abgebrochene Übertragung nicht bestätigbar');

    // Storno → Gutschrift; Ablehnung (400) endgültig, „zu viele Anfragen“ (429) später erneut, nach 8 Versuchen Fehler.
    $anfragen = [];
    $st = $app->storno($e2['id'], '');
    $app->db->query('UPDATE stornos SET created_at=? WHERE id=?', [$jetzt + 100, $st['id']]);
    $antworten = [[429, '']];
    $lauf = $lb->lauf($jetzt + 120, $api);
    $zeile = $app->db->one('SELECT * FROM buch_lexware WHERE posten=?', ['s:' . $st['id']]);
    check($zeile['status'] === 'offen' && (int)$zeile['versuche'] === 1 && (int)$zeile['naechster'] > $jetzt + 120 && json_decode((string)$anfragen[0]['body'], true)['type'] === 'salescreditnote', 'Ausfall nicht wiederholt: ' . json_encode($zeile));
    $antworten = [[400, json_encode(['IssueList' => [['i18nKey' => 'missing_entity', 'source' => 'categoryId', 'type' => 'validation_failure']]])]];
    $app->db->query('UPDATE buch_lexware SET naechster=0 WHERE posten=?', ['s:' . $st['id']]);
    $lb->lauf($jetzt + 200, $api);
    $zeile = $app->db->one('SELECT * FROM buch_lexware WHERE posten=?', ['s:' . $st['id']]);
    check($zeile['status'] === 'fehler' && str_contains($zeile['fehler'], 'categoryId missing_entity'), 'Ablehnung nicht endgültig: ' . json_encode($zeile));
    check(array_column($lb->hinweise('/kasse'), 'stufe') === ['err', 'warn'], 'Hinweis für Lexware-Fehler fehlt');
    check($lb->erneutSenden('') === 1 && $app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['s:' . $st['id']])['status'] === 'offen', 'Erneut senden geht nicht');
    $antworten = [[401, '']];
    $lb->lauf($jetzt + 300, $api);
    check(str_contains($app->db->one('SELECT fehler FROM buch_lexware WHERE posten=?', ['s:' . $st['id']])['fehler'], 'API-Schlüssel'), 'Falscher Schlüssel nicht erklärt');
    // Kategorien und Verbindung prüfen.
    $antworten = [[200, json_encode([['id' => $frei, 'name' => 'Erlöse steuerfrei', 'type' => 'income', 'groupName' => 'Einnahmen'], ['id' => $ust, 'name' => 'Miete', 'type' => 'outgo']])], [200, json_encode(['companyName' => 'Praxis Beispiel'])]];
    check($api->kategorien() === [['id' => $frei, 'name' => 'Erlöse steuerfrei', 'gruppe' => 'Einnahmen']], 'Kategorien falsch');
    check(str_contains($api->pruefen(), 'Praxis Beispiel'), 'Verbindungsprüfung falsch');
    try { new Lexware(''); check(false, 'Leerer Schlüssel angenommen'); } catch (LexwareFehler) {}

    // PDF der T2med-Rechnung bleibt, solange die Buchhaltung sie braucht.
    $app->db->query("INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,pdf) VALUES('cccccccccccccccccccccccccccccccc','RE2027-0002','2027-02-01',1000,'Muster, Erika','1980-01-01',?, '%PDF-1.4')", [$jetzt]);
    $pt = t2med($app, 'RE2027-0002', 1000, time(), 'card', true);
    $app->db->query("UPDATE payments SET inbox_id='cccccccccccccccccccccccccccccccc' WHERE id=?", [$pt]);
    check((new Buchhaltung($app->db, config($state)))->pdfGebraucht('cccccccccccccccccccccccccccccccc', time()), 'PDF für DATEV nicht zurückgehalten');
    check(!(new Buchhaltung($app->db, config($state, ['pdf' => false])))->pdfGebraucht('cccccccccccccccccccccccccccccccc', time()), 'PDF trotz ausgeschaltetem Schalter zurückgehalten');
    check(!(new Buchhaltung($app->db, config($state, ['datev' => false])))->pdfGebraucht('cccccccccccccccccccccccccccccccc', time()), 'PDF ohne Buchhaltung zurückgehalten');

    // Eingaben prüfen.
    problem(fn() => Buchhaltung::pruefen(['datev' => true, 'berater' => '12', 'mandant' => '1']), 'Kurze Beraternummer angenommen');
    problem(fn() => Buchhaltung::pruefen(['datev' => true, 'berater' => '', 'mandant' => '']), 'DATEV ohne Nummern angenommen');
    problem(fn() => Buchhaltung::pruefen(['konto_bar' => '10000']), 'Unterschiedliche Kontenlängen angenommen');
    problem(fn() => Buchhaltung::pruefen(['datev_ordner' => '../geheim']), 'Ordner mit .. angenommen');
    problem(fn() => Buchhaltung::pruefen(['lexware' => true, 'lexware_key' => 'x', 'lexware_frei' => '']), 'Lexware ohne Kategorie angenommen');
    problem(fn() => Buchhaltung::pruefen(['lexware_frei' => 'kein-uuid']), 'Ungültige Kategorie angenommen');
    Buchhaltung::pruefen(['datev' => true, 'berater' => '1001', 'mandant' => '1', 'kontenrahmen' => 'skr04', 'konto_bar' => '1610']);

    // Einstellungsseite (Admin, frisch bestätigt): speichern, Beginn merken, Kacheln, Datei erstellen; Mitarbeiter dürfen nicht.
    $base = config($state, []);
    $sv = $base->values; unset($sv['buchhaltung']); $base = new Config($sv);
    $page = new SettingsPage($base);
    $page->handle('save', ['section' => 'buchhaltung', 'values' => ['datev' => true, 'berater' => '1234567', 'mandant' => '10001', 'datev_ziel' => '', 'datev_ordner' => 'Buchhaltung/{jahr}', 'kontenrahmen' => 'skr03',
        'konto_karte' => '', 'konto_bar' => '', 'konto_ueberweisung' => '', 'konto_frei' => '', 'konto_ust19' => '', 'konto_ust7' => '', 'lexware' => false, 'lexware_key' => '', 'lexware_frei' => '', 'lexware_ust' => '', 'namen' => false, 'pdf' => true]], TEST_CSRF);
    $eff = Settings::effective($base);
    check($eff->get('buchhaltung', 'datev') === true && $eff->get('buchhaltung', 'namen') === false && $eff->get('buchhaltung', 'datev_ziel') === '', 'Buchhaltung nicht gespeichert');
    $view = array_column(array_column(Settings::view($eff), null, 'id')['buchhaltung']['fields'], null, 'key');
    check(($view['datev_ziel']['choices'][''] ?? '') === 'Keine (nur herunterladen)' && $view['lexware_key']['value'] === ['set' => false], 'Ansicht der Buchhaltung falsch');
    $stand = $page->handle('buchhaltung', ['jahr' => 2026], TEST_CSRF);
    check($stand['jahr'] === 2026 && count($stand['monate']) === 12 && $stand['datev'] === true && $stand['konten']['karte'] === '1360', 'Kacheln der Einstellungsseite falsch');
    $erz = $page->handle('buchhaltung_erzeugen', ['monat' => '2026-11'], TEST_CSRF);
    check(str_contains($erz['message'], '2 Buchungen') && $erz['stapel'] > 0, 'Datei von Hand nicht erstellt: ' . $erz['message']);
    problem(fn() => $page->handle('buchhaltung_erzeugen', ['monat' => '2026-13'], TEST_CSRF), 'Ungültiger Monat angenommen');
    // Unklare Übertragung auf der Einstellungsseite erledigen (nur Stand „pruefen“; mit Protokoll, ohne Inhalte).
    $app->db->query("UPDATE buch_lexware SET status='pruefen', fehler='Ausgang unklar.' WHERE posten=?", ['z:' . $u1]);
    $unklar = $page->handle('buchhaltung_unklar', ['posten' => 'z:' . $u1, 'vorhanden' => true], TEST_CSRF);
    check(str_contains($unklar['message'], 'übertragen') && $unklar['lexware_stand']['pruefen'] === 0 && $app->db->one('SELECT status FROM buch_lexware WHERE posten=?', ['z:' . $u1])['status'] === 'ok', 'Einstellungsseite erledigt die unklare Übertragung nicht');
    problem(fn() => $page->handle('buchhaltung_unklar', ['posten' => 'z:' . $u1, 'vorhanden' => false], TEST_CSRF), 'Erledigte Übertragung erneut eingereiht', 409);
    check(str_contains((string)file_get_contents($state . '/admin-audit.log'), 'buchhaltung_unklar'), 'Erledigen der unklaren Übertragung fehlt im Protokoll');
    $page->lexwareSenden = fn() => [403, ''];
    problem(fn() => $page->handle('test', ['kind' => 'lexware'], TEST_CSRF), 'Lexware ohne Schlüssel geprüft', 502);
    foreach (staff_server(['export']) as $k => $val) $_SERVER[$k] = $val;
    $dirs[] = suite(staff_server(['export', 'inbox']), [], [], $state);
    problem(fn() => (new SettingsPage($base))->handle('buchhaltung', [], TEST_CSRF), 'Mitarbeiter sieht die Buchhaltung', 403);

    // Dienst „zahlungen“: Scheitert der Abgleich unerwartet (hier: fehlende Spalte), läuft die Buchhaltung trotzdem; der Dienst endet mit Fehler.
    $app->db->query("DELETE FROM settings WHERE key='buchhaltung.datev_ab'");
    $app->db->query('ALTER TABLE payments RENAME COLUMN geklaert TO geklaert_weg');
    $echt = Settings::read($base); $echt['sumup'] = ['mode' => 'live', 'api_key' => 'x', 'merchant_code' => 'MC0', 'reader_id' => 'rdr_x', 'affiliate_key' => 'x', 'app_id' => 'org.example.kasse'];
    $app->db->query('UPDATE settings SET value=? WHERE key=?', [(new ReflectionMethod(Settings::class, 'encrypt'))->invoke(null, $echt, $base), 'config_overrides']);
    file_put_contents($state . '/grundwerte.json', json_encode(['encryption_key' => str_repeat('b', 64), 'invoice_key' => str_repeat('c', 64)]));
    file_put_contents($state . '/vorab.php', '<?php require_once ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; PraxisherzKasse\Suite::$data = ' . var_export($state, true) . '; PraxisherzKasse\Suite::$helper = ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';');
    exec('php -d auto_prepend_file=' . escapeshellarg($state . '/vorab.php') . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/praxisherz-kasse') . ' zahlungen 2>&1', $aus, $code);
    check($code === 1 && str_contains(implode("\n", $aus), 'Fehler beim Abgleich der Zahlungen'), 'Fehler im Abgleich nicht gemeldet: ' . $code . ' ' . implode(' | ', $aus));
    check((bool)$app->db->one("SELECT 1 FROM settings WHERE key='buchhaltung.datev_ab'"), 'Buchhaltung lief nach dem Fehler im Abgleich nicht');

    echo "Buchhaltung: OK\n";
} finally {
    foreach ($dirs as $d) rmtree($d);
}
