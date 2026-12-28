<?php
declare(strict_types=1);
// Höchstwerte der Laborziffern (H1–H4) und Rückfrage bei fehlender Unterschrift.
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{App, Config, FhirClient, GoaeVerzeichnis, Hoechstwert, HttpClient, InvoiceReceipt, Money, Problem, Suite, Vorgaenge};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function problem(callable $fn, string $message, int $http): Problem {
    try { $fn(); } catch (Problem $e) { check($e->http === $http, $message . ' (HTTP ' . $e->http . ': ' . $e->getMessage() . ')'); return $e; }
    throw new RuntimeException($message);
}
final class NoNetwork extends HttpClient {
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array { throw new RuntimeException('Kein Netz im Test: ' . $url); }
}
function config(string $state): Config {
    $v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $v['app']['state_dir'] = $state; $v['app']['encryption_key'] = str_repeat('c', 64);
    $v['sumup'] = ['mode' => 'mock']; $v['fhir'] = ['mode' => 'mock', 'entry_code' => 'ZAHLUNG'];
    $v['practice'] = ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'];
    return new Config($v);
}
function text(string $svg): string { return (string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('</text>', "\n", $svg)), ENT_XML1, 'UTF-8')); }

$dirs = [];
try {
    // Verzeichnis: Ziffern mit Kennung, auch ohne Kennung zu finden, und die vier Höchstwert-Ziffern.
    $e = GoaeVerzeichnis::eintrag('3562');
    check($e !== null && $e['nummer'] === '3562.H1' && $e['hoechstwert'] === 'H1' && $e['punkte'] === 40, 'Cholesterin 3562.H1 fehlt: ' . json_encode($e));
    check(GoaeVerzeichnis::eintrag('3562.H1')['nummer'] === '3562.H1', 'Ziffer mit Kennung nicht gefunden');
    foreach (Hoechstwert::ZIFFERN as $g => [$ziffer, $punkte, $text]) {
        $h = GoaeVerzeichnis::eintrag($ziffer);
        check($h !== null && $h['punkte'] === $punkte && $h['hoechstwert'] === '=' . $g && $h['text'] === $text, 'Höchstwert-Ziffer weicht vom Verzeichnis ab: ' . $ziffer);
    }
    check(Hoechstwert::gruppe('3562') === 'H1' && Hoechstwert::gruppe('3562.h1') === 'H1' && Hoechstwert::gruppe('3766.H4') === 'H4' && Hoechstwert::gruppe('3560') === '' && Hoechstwert::gruppe('') === '', 'Gruppe falsch erkannt');

    // Rechnung: unter dem Höchstwert bleibt alles, darüber Einzelleistungen 0 € und die Höchstwert-Ziffer.
    $lab = static fn(string $code, int $punkte, string $faktor = '1.15', int $satz = 0) => ['id' => bin2hex(random_bytes(16)), 'label' => 'Labor ' . $code, 'goae_code' => $code, 'factor' => $faktor,
        'fee_type' => 'lab', 'on_request' => 0, 'vat_rate' => $satz, 'reason' => '', 'price_cents' => GoaeVerzeichnis::gebuehr($punkte, PraxisherzKasse\ServiceCatalog::units($faktor))];
    $wenig = [$lab('3562.H1', 40), $lab('3565.H1', 40)];
    check(Hoechstwert::anwenden($wenig) === $wenig, 'Unter dem Höchstwert verändert');
    $viele = [];
    foreach (['3562.H1', '3565.H1', '3580.H1', '3581.H1', '3584.H1', '3585.H1', '3587.H1', '3588.H1', '3589.H1', '3592.H1', '3594.H1', '3595.H1', '3596.H1'] as $c) $viele[] = $lab($c, 40);
    $viele[] = $lab('3560', 40); // ohne Kennung: zählt nicht mit
    $viele[] = ['id' => null, 'label' => 'Sonstiger Betrag', 'price_cents' => 500, 'vat_rate' => 0];
    $neu = Hoechstwert::anwenden($viele);
    $hoechst = GoaeVerzeichnis::gebuehr(480, 11500);
    check(count($neu) === count($viele) + 1, 'Höchstwert-Ziffer fehlt');
    $h = end($neu);
    check($h['goae_code'] === '3541.H' && $h['price_cents'] === $hoechst && $h['factor'] === '1.15' && $h['id'] === null && $h['hoechstwert_fuer'] === 13, 'Höchstwert-Zeile falsch: ' . json_encode($h));
    check(count(array_filter($neu, static fn($i) => ($i['hoechstwert'] ?? '') === '3541.H' && $i['price_cents'] === 0 && $i['einzeln_cents'] > 0)) === 13, 'Einzelleistungen nicht auf 0 gesetzt');
    check(Hoechstwert::summe($neu) === $hoechst + $viele[13]['price_cents'] + 500, 'Summe falsch');
    // Verschiedene Faktoren: der niedrigste gilt. Verschiedene Steuersätze: getrennt.
    $gemischt = Hoechstwert::anwenden([...array_slice($viele, 0, 12), $lab('3596.H1', 40, '1.3')]);
    check(end($gemischt)['price_cents'] === $hoechst, 'Niedrigster Faktor nicht verwendet');
    $steuer = Hoechstwert::anwenden([...array_slice($viele, 0, 13), $lab('3597.H1', 40, '1.15', 1900)]);
    check(count(array_filter($steuer, static fn($i) => ($i['goae_code'] ?? '') === '3541.H')) === 1 && ($steuer[13]['hoechstwert'] ?? '') === '' && $steuer[13]['price_cents'] > 0, 'Steuersätze nicht getrennt');

    // Gleiche Rechnung im Browser (goae-calc.js).
    $js = 'const fs=require("fs");const vm=require("vm");const c={};vm.createContext(c);vm.runInContext(fs.readFileSync(process.argv[1],"utf8")+";this.hoechstwerte=hoechstwerte;",c);'
        . 'const p=JSON.parse(process.argv[2]),t=JSON.parse(process.argv[3]);const r=c.hoechstwerte(p.map(x=>({...x,hgruppe:x.hgruppe})),t);'
        . 'console.log(JSON.stringify({summe:r.summe,zusatz:r.zusatz.map(z=>[z.goae_code,z.price_cents,z.vat_rate,z.anzahl]),null:r.posten.filter(x=>x.hoechstwert).length}));';
    $mitGruppe = array_map(static fn($i) => $i + ['hgruppe' => Hoechstwert::gruppe((string)($i['goae_code'] ?? ''))], array_slice($viele, 0, 14));
    $out = shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg(dirname(__DIR__) . '/public/assets/goae-calc.js') . ' ' . escapeshellarg(json_encode($mitGruppe)) . ' ' . escapeshellarg(json_encode(Hoechstwert::ZIFFERN)) . ' 2>&1');
    $r = json_decode((string)$out, true);
    $php = Hoechstwert::anwenden(array_slice($viele, 0, 14));
    // Ohne Node.js (z. B. Ubuntu-Container der CI) entfällt nur dieser Vergleich.
    if (trim((string)shell_exec('command -v node')) !== '') check(is_array($r) && $r['summe'] === Hoechstwert::summe($php) && $r['zusatz'] === [['3541.H', $hoechst, 0, 13]] && $r['null'] === 13, 'Browser rechnet anders: ' . $out);

    // Kassieren: Betrag, Positionen, Beleg und Akteneintrag.
    $state = sys_get_temp_dir() . '/ks-hw-' . bin2hex(random_bytes(6)); $dirs[] = $state; mkdir($state, 0700);
    $app = new App(config($state), new NoNetwork());
    $app->db->migrate();
    $besuch = function () use ($app): array {
        $launch = $app->launch(['context_id' => 'ctx-' . bin2hex(random_bytes(4)), 'oauth_token' => '', 'fhir_base_url' => '']);
        parse_str(parse_url($launch['url'], PHP_URL_FRAGMENT), $f); $e = $app->exchange($f['launch'], null);
        return $app->visit($app->browser($e['cookie']), $e['visit_id']);
    };
    $v = $besuch();
    foreach (array_slice($viele, 0, 13) as $i) $app->saveService($v, ['label' => $i['label'], 'price' => number_format($i['price_cents'] / 100, 2, ',', ''), 'goae_code' => $i['goae_code'], 'factor' => '1,15', 'fee_type' => 'lab']);
    $ids = $app->db->query('SELECT id FROM services')->fetchAll(PDO::FETCH_COLUMN);
    $stand = $app->state($v, $app->db->one('SELECT * FROM browsers LIMIT 1'));
    check($stand['hoechstwerte'] === Hoechstwert::ZIFFERN && count(array_filter($stand['services'], static fn($s) => $s['hgruppe'] === 'H1')) === 13 && $stand['signiert'] === false, 'Stand ohne Höchstwert-Angaben');
    $zahlung = $app->start($v, ['services' => $ids, 'request_id' => App::id(), 'method' => 'cash']);
    $row = $app->db->one('SELECT * FROM payments WHERE id=?', [$zahlung['id']]);
    check((int)$row['amount_cents'] === $hoechst, 'Betrag ohne Höchstwert: ' . $row['amount_cents']);
    $invoice = json_decode($row['invoice_json'], true); $invoice['number'] = $row['transaction_id']; $invoice['issued_date'] = date('Y-m-d');
    check($invoice['total_cents'] === $hoechst && end($invoice['items'])['goae_code'] === '3541.H', 'Rechnung ohne Höchstwert-Ziffer');
    $t = text(InvoiceReceipt::source($invoice, ['status' => 'successful', 'paid_date' => 'heute', 'reference' => $row['reference'], 'transaction_id' => $row['transaction_id'], 'mock' => true, 'method' => 'cash']));
    check(str_contains($t, 'GOÄ 3541.H') && str_contains($t, 'GOÄ 3562.H1') && str_contains($t, 'im Höchstwert GOÄ 3541.H enthalten'), 'Beleg ohne Höchstwert: ' . $t);
    $fhir = (new FhirClient($app->config, new NoNetwork()))->resource($v, $row)['valueString'];
    check(str_contains($fhir, 'GOÄ 3541.H') && str_contains($fhir, 'im Höchstwert 3541.H'), 'Akteneintrag ohne Höchstwert: ' . $fhir);

    // Unterschrift erforderlich: ohne eingegangene Unterschrift nur mit ausdrücklicher Bestätigung.
    $v2 = $besuch();
    $app->saveService($v2, ['label' => 'Ultraschall auf Wunsch', 'price' => '40,00', 'signature' => true]);
    $sig = (string)$app->db->one("SELECT id FROM services WHERE signature=1")['id'];
    $e = problem(fn() => $app->start($v2, ['services' => [$sig], 'request_id' => App::id(), 'method' => 'cash']), 'Zahlung ohne Unterschrift ohne Rückfrage angenommen', 409);
    check(str_contains($e->getMessage(), 'Ultraschall auf Wunsch') && str_contains($e->getMessage(), 'Unterschrift'), 'Meldung ohne Leistung: ' . $e->getMessage());
    check($app->db->one('SELECT COUNT(*) n FROM payments WHERE visit_id=?', [$v2['id']])['n'] === 0, 'Abgelehnte Zahlung gespeichert');
    $_SERVER['PRAXISHERZ_BENUTZER'] = 'anna'; $_SERVER['PRAXISHERZ_NAME'] = 'Anna%20Beispiel'; Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $ok = $app->start($v2, ['services' => [$sig], 'request_id' => App::id(), 'method' => 'cash', 'ohne_unterschrift' => true]);
    check($ok['payment_status'] === 'successful', 'Bestätigte Zahlung ohne Unterschrift abgelehnt');
    // Bestätigung mit Namen vermerkt: an der Zahlung, in den Vorgängen und im Protokoll (ohne Patientendaten).
    $zeile = $app->db->one('SELECT ohne_unterschrift_von, ohne_unterschrift_at FROM payments WHERE visit_id=?', [$v2['id']]);
    check($zeile['ohne_unterschrift_von'] === 'Anna Beispiel (anna)' && (int)$zeile['ohne_unterschrift_at'] > 0, 'Bestätigung nicht mit Namen vermerkt: ' . json_encode($zeile));
    $vg = array_values(array_filter((new Vorgaenge($app->db, $app->config))->list('tag', date('Y-m-d'))['items'], static fn($r) => $r['id'] === $ok['id']));
    check(count($vg) === 1 && ($vg[0]['ohne_unterschrift']['von'] ?? '') === 'Anna Beispiel (anna)', 'Vermerk fehlt in den Vorgängen');
    $protokoll = (string)file_get_contents($state . '/admin-audit.log');
    check(str_contains($protokoll, 'ohne_unterschrift anna ') && !str_contains($protokoll, $v2['patient_name']), 'Protokoll ohne Bestätigung: ' . $protokoll);
    // Mit eingegangener Unterschrift (Ablage aus Signatur) keine Rückfrage mehr; auch ohne Haken-Leistung keine.
    $v3 = $besuch();
    $austausch = $state . '/austausch'; mkdir($austausch . '/an-kasse', 0700, true);
    file_put_contents($austausch . '/an-kasse/7.pdf', "%PDF-1.4\n%%EOF\n");
    file_put_contents($austausch . '/an-kasse/7.json', json_encode(['vorgang' => 7, 'ref' => $v3['id'], 'titel' => 'IGeL-Vertrag']));
    $app->signaturAblage($austausch);
    $v3 = $app->db->one('SELECT * FROM visits WHERE id=?', [$v3['id']]);
    check((int)$v3['signiert_at'] > 0 && $app->signiert($v3), 'Eingegangene Unterschrift nicht gemerkt');
    check($app->start($v3, ['services' => [$sig], 'request_id' => App::id(), 'method' => 'cash'])['payment_status'] === 'successful', 'Zahlung trotz Unterschrift abgelehnt');
    // Zwei Verträge: Das erste Dokument gilt nur für seine Leistung, für die zweite fragt die Kasse weiter – mit deren Namen.
    $neu = static function (int $nr, string $ref, ?array $deckt) use ($austausch, $app): void {
        file_put_contents($austausch . "/an-kasse/$nr.pdf", "%PDF-1.4\n%%EOF\n");
        file_put_contents($austausch . "/an-kasse/$nr.json", json_encode(['vorgang' => $nr, 'ref' => $ref, 'titel' => 'Vertrag'] + ($deckt === null ? [] : ['deckt' => $deckt])));
        $app->signaturAblage($austausch);
    };
    $app->db->query('UPDATE visits SET signiert_at=0');           // Unterschriften der Besuche davor sind für den Rest des Tests vergessen
    $app->saveService($v2, ['label' => 'Akupunktur auf Wunsch', 'price' => '30,00', 'signature' => true]);
    $sig2 = (string)$app->db->one("SELECT id FROM services WHERE label='Akupunktur auf Wunsch'")['id'];
    $v5 = $besuch(); $frisch = static fn(array $v): array => $app->db->one('SELECT * FROM visits WHERE id=?', [$v['id']]);
    $stand5 = static fn(): array => array_column($app->state($frisch($v5), $app->db->one('SELECT * FROM browsers LIMIT 1'))['services'], 'unterschrieben', 'id');
    check(!$stand5()[$sig] && !$stand5()[$sig2], 'Vor der Unterschrift gilt nichts als unterschrieben');
    $neu(8, $v5['id'], [['id' => $sig, 'code' => '', 'label' => 'Ultraschall auf Wunsch']]);
    check($app->signiertFuer($frisch($v5)) === [$sig] && $stand5()[$sig] && !$stand5()[$sig2], 'Erstes Dokument zählt nicht nur für seine Leistung');
    $e = problem(fn() => $app->start($frisch($v5), ['services' => [$sig, $sig2], 'request_id' => App::id(), 'method' => 'cash']), 'Zweiter Vertrag fehlt, Kasse warnt nicht', 409);
    check(str_contains($e->getMessage(), 'Akupunktur auf Wunsch') && !str_contains($e->getMessage(), 'Ultraschall auf Wunsch'), 'Meldung nennt nicht (nur) die fehlende Leistung: ' . $e->getMessage());
    $neu(9, $v5['id'], []);                                       // z. B. Datenschutzerklärung: gilt für keine Leistung
    check($app->signiertFuer($frisch($v5)) === [$sig], 'Dokument ohne Leistung ändert nichts');
    $neu(10, $v5['id'], [['code' => '', 'label' => 'Akupunktur auf Wunsch']]);   // ohne ID: über Name und Ziffer
    check($stand5()[$sig] && $stand5()[$sig2], 'Zweites Dokument ergänzt das erste');
    // Derselbe Patient in einem neuen Aufruf: beide Unterschriften gelten 12 Stunden weiter.
    $v6 = $besuch(); $app->db->query('UPDATE visits SET patient_id=? WHERE id=?', [$v5['patient_id'], $v6['id']]); $v6 = $frisch($v6);   // im Testmodus hat jeder Aufruf eine eigene ID
    check(count($app->signiertFuer($v6)) === 2 && $app->signiertFuer($v6, time() + 13 * 3600) === [], 'Unterschriften im neuen Aufruf');
    check($app->start($frisch($v5), ['services' => [$sig, $sig2], 'request_id' => App::id(), 'method' => 'cash'])['payment_status'] === 'successful', 'Beide Verträge da, Zahlung trotzdem abgelehnt');
    // Ein Dokument für alle übergebenen Leistungen, und eine ältere Unterschrift ohne Angabe (gilt wie bisher für alles).
    $app->db->query('UPDATE visits SET signiert_at=0');
    $v7 = $besuch(); $neu(11, $v7['id'], [['id' => $sig], ['id' => $sig2]]);
    check(count($app->signiertFuer($frisch($v7))) === 2, 'Allgemeiner Vertrag gilt nicht für alle');
    $app->db->query('UPDATE visits SET signiert_at=0');
    $v8 = $besuch(); $neu(12, $v8['id'], null);
    check($app->signiertFuer($frisch($v8)) === null && $app->start($frisch($v8), ['services' => [$sig, $sig2], 'request_id' => App::id(), 'method' => 'cash'])['payment_status'] === 'successful', 'Ältere Unterschrift ohne Angabe gilt nicht mehr für alles');
    $v4 = $besuch();
    check($app->start($v4, ['services' => [$ids[0]], 'request_id' => App::id(), 'method' => 'cash'])['payment_status'] === 'successful', 'Rückfrage ohne Unterschriftsleistung');
    // Freie Eingabe ohne Patientenakte zählt keine fremde Unterschrift.
    check(!$app->signiert(['signiert_at' => 0, 'patient_id' => 'manual', 'context_id' => 'manual-x']), 'Freie Eingabe gilt als unterschrieben');

    echo "Höchstwerte und Unterschrift: OK\n";
} finally {
    foreach ($dirs as $d) if (is_dir($d)) exec('rm -r ' . escapeshellarg($d));
}
