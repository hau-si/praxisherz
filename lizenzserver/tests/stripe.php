<?php
declare(strict_types=1);
// Tarife, Partner und Stripe-Anbindung des Lizenzservers gegen ein nachgestelltes Stripe (tests/stripe-nachbau.php, eingebauter PHP-Server).
//   php lizenzserver/tests/stripe.php
namespace Praxisherz\Lizenzserver;

foreach (['Lizenzen', 'Quelle', 'Preis', 'Abos', 'Zahlung', 'Tarife', 'Partner', 'Protokoll', 'Stripe', 'Totp'] as $k) require __DIR__ . '/../src/' . $k . '.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
$d = sys_get_temp_dir() . '/stripe-test-' . bin2hex(random_bytes(6));
mkdir($d, 0700);
register_shutdown_function(static function () use ($d) { exec('rm -r ' . escapeshellarg($d)); });

// Nachgestelltes Stripe starten
$zustand = $d . '/stripe.json';
$port = random_int(20000, 45000);
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/stripe-nachbau.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $_, null, ['STRIPE_NACHBAU' => $zustand] + getenv());
register_shutdown_function(static function () use ($proc) { proc_terminate($proc); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$nachbau = static fn(): array => json_decode((string)file_get_contents($zustand), true);
$letzte = static fn(string $pfad): ?array => array_values(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === $pfad))[count(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === $pfad)) - 1] ?? null;

$paar = sodium_crypto_sign_keypair();
$db = $d . '/l.sqlite';
$l = new Lizenzen($db, sodium_crypto_sign_secretkey($paar));
$abos = new Abos($db, $l);
$l->abo = static fn(int $nr): array => $abos->auskunft($nr);
$prot = new Protokoll($db);

// --- Tarife: Standard aus Preis.php, neue Fassung löst ab, Preise je Tarif, Cent aus dem Formular
$t = $abos->tarife;
$std = $t->standard();
pruefe($std['name'] === 'Standard' && $std['grund_cent'] === 3900 && $std['viertel_cent'] === 475 && $std['nachlass'] === 15 && count($t->liste()) === 1, 'Standardtarif fehlt');
foreach ([['39', 3900], ['39,00', 3900], ['19.5', 1950], ['0,9', 90], [' 12,34 € ', 1234]] as [$ein, $cent]) pruefe(Tarife::cent($ein) === $cent, 'Betrag ' . $ein);
foreach (['', 'abc', '1,234', '-5', '1.000,00'] as $ein) { try { Tarife::cent($ein); pruefe(false, 'falscher Betrag angenommen: ' . $ein); } catch (Fehler) {} }
foreach ([['', 3900, 1900, 15], ['X', 3900, 1901, 15], ['X', 3900, 1900, 60], ['X', -1, 1900, 0]] as $w) { try { $t->anlegen(...$w); pruefe(false, 'falscher Tarif angenommen: ' . json_encode($w)); } catch (Fehler) {} }
$sonder = $t->anlegen('Gründungspreis', 2900, 1600, 20);
pruefe($t->eine($sonder)['viertel_cent'] === 400 && !$t->eine($sonder)['standard'], 'Sondertarif');
$bsp = ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1];
pruefe(Preis::monat($bsp, $t->eine($sonder)) === 2900 + 9 * 400 && Preis::jahr(['voll' => 1], $t->eine($sonder)) === 27840 && Preis::monat($bsp) === 8175, 'Preis mit Tarif');
pruefe(Tarife::text($std) === '39,00 € im Monat, je weitere Stelle 19,00 €, Jahresabo −15 %', 'Tariftext: ' . Tarife::text($std));

// --- Abo auf Standard, dann neue Fassung des Standards: bestehendes Abo bleibt, neue Abos bekommen die neue Fassung
$kA = $l->ausstellen('Praxis Dr. med. Erika Beispiel', 'demo', time() + 5 * 86400);
$kB = $l->ausstellen('Praxis Max Mustermann', 'demo', time() + 5 * 86400);
$idA = (int)$l->stand($kA, str_repeat('a', 32))['nr'];
$idB = (int)$l->stand($kB, str_repeat('b', 32))['nr'];
$abos->beginnen($idA, ['voll' => 1], 'monat');
pruefe($abos->von($idA)['tarif'] === $std['id'], 'Abo bekommt den Standardtarif');
$neuStd = $t->neueFassung($std['id'], 'Standard 2027', 4500, 2000, 10);
pruefe($t->standard()['id'] === $neuStd && $t->eine($std['id'])['abgeloest'] === 1 && $t->neueste($std['id']) === $neuStd, 'neue Fassung wird Standard');
try { $t->neueFassung($std['id'], 'x', 1, 4, 0); pruefe(false, 'abgelösten Tarif erneut abgelöst'); } catch (Fehler) {}
try { $t->standardSetzen($std['id']); pruefe(false, 'abgelöster Tarif als Standard'); } catch (Fehler) {}
pruefe($abos->auskunft($idA)['preis_cent'] === 3900 && $abos->auskunft($idA)['tarif'] === ['grund_cent' => 3900, 'viertel_cent' => 475, 'nachlass' => 15], 'bestehendes Abo behält den Preis');
pruefe($abos->auskunft($idB)['tarif']['grund_cent'] === 4500, 'ohne Abo zeigt die Auskunft den aktuellen Standard');
pruefe($abos->jeTarif() === [$std['id'] => 1] && $abos->aufTarif($std['id']) === [$idA], 'Abos je Tarif');

// --- Partner: Code, Abo mit Partnercode, Zahlungen nur einmal je Beleg, Abrechnung
$p = $abos->partner;
$pid = $p->anlegen('Beratung Beispiel', 'beispiel10', 10, '', fn($c) => $abos->zuCode($c) > 0);
pruefe($p->eine($pid)['code'] === 'BEISPIEL10' && $p->zuCode('beispiel10')['id'] === $pid, 'Partnercode');
try { $p->anlegen('Doppelt', 'BEISPIEL10', 5, '', fn($c) => false); pruefe(false, 'doppelter Partnercode'); } catch (Fehler) {}
try { $p->anlegen('Wie Praxis', $abos->von($idA)['code'], 5, '', fn($c) => $abos->zuCode($c) > 0); pruefe(false, 'Partnercode gleich einem Praxiscode'); } catch (Fehler) {}
pruefe(preg_match(Partner::MUSTER, $p->eine($p->anlegen('Automatisch', '', 5, '', fn($c) => false))['code']) === 1, 'automatischer Code');
$abos->beginnen($idB, ['voll' => 2], 'monat', 'Beispiel10');
pruefe($abos->von($idB)['partner'] === $pid && $abos->von($idB)['geworben_von'] === 0 && $abos->von($idB)['tarif'] === $neuStd, 'Abo mit Partnercode und neuem Standard');
$p->aktiv($pid, false);
pruefe($p->zuCode('BEISPIEL10') === null, 'ausgesetzter Partner gilt nicht mehr');
$abos->bezahlt($idB, 0, 6500, 'in_eins');
pruefe($abos->bezahlt($idB, 0, 6500, 'in_eins') === [] && $abos->von($idB)['monate'] === 1, 'dieselbe Rechnung zählt nur einmal');
$ab = $p->abrechnung($pid, $abos->zahlungen($pid));
pruefe(count($ab) === 1 && $ab[0]['umsatz_cent'] === 6500 && $ab[0]['provision_cent'] === 650 && $ab[0]['ausgezahlt'] === 0, 'Abrechnung: ' . json_encode($ab));
try { $p->auszahlen($pid, $ab[0]['monat'], 650); pruefe(false, 'laufender Monat ausgezahlt'); } catch (Fehler) {}
$p->auszahlen($pid, '2026-01', 100);

// --- Stripe: Schlüsselprüfung, Kodierung
try { new StripeApi('pk_test_abc'); pruefe(false, 'öffentlicher Schlüssel angenommen'); } catch (Fehler) {}
pruefe(StripeApi::kodieren(['a' => true, 'b' => ['c' => [['d' => 1]]], 'e' => '']) === 'a=true&b%5Bc%5D%5B0%5D%5Bd%5D=1&e=', 'Kodierung: ' . StripeApi::kodieren(['a' => true, 'b' => ['c' => [['d' => 1]]], 'e' => '']));
$api = new StripeApi('sk_test_' . str_repeat('x', 24), 'http://127.0.0.1:' . $port);
pruefe($api->modus() === 'test', 'Modus');
try { (new StripeApi('sk_test_' . str_repeat('y', 24), 'http://127.0.0.1:' . $port))->anfrage('GET', '/v1/gibtsnicht'); pruefe(false, 'Fehler von Stripe nicht gemeldet'); }
catch (Fehler $e) { pruefe(str_contains($e->getMessage(), 'Unrecognized request URL') && $e->getCode() === 502, 'Fehlermeldung: ' . $e->getMessage()); }

$zs = new ZahlungStripe($api, $abos, $prot, 19, 'https://lizenz.example.org');
$dienst = new AboDienst($abos, $zs);
// Einrichten: Produkt, Steuersatz, Preise des Standards, Kundenportal, Webhook
$geheim = $zs->einrichten('https://lizenz.example.org/zahlung/stripe');
pruefe(str_starts_with($geheim, 'whsec_'), 'Webhook-Geheimnis');
$we = $letzte('/v1/webhook_endpoints');
pruefe($we['daten']['url'] === 'https://lizenz.example.org/zahlung/stripe' && $we['daten']['api_version'] === StripeApi::VERSION && in_array('invoice.paid', $we['daten']['enabled_events'], true)
    && $we['version'] === StripeApi::VERSION, 'Webhook angelegt: ' . json_encode($we));
pruefe(($letzte('/v1/tax_rates')['daten']['percentage'] ?? '') === '19' && ($letzte('/v1/tax_rates')['daten']['inclusive'] ?? '') === 'false', 'Steuersatz');
pruefe(($letzte('/v1/billing_portal/configurations')['daten']['features']['subscription_cancel']['mode'] ?? '') === 'at_period_end', 'Kundenportal');
$preise = $t->stripePreise($neuStd, 'test');
pruefe(count($preise) === 4, 'Preise des Standardtarifs angelegt');
$preisDaten = static fn(string $id): array => $nachbau()['objekte'][$id];
pruefe($preisDaten($preise['grund_monat'])['unit_amount'] === '4500' && $preisDaten($preise['grund_jahr'])['unit_amount'] === (string)(4500 * 12 * 90 / 100)
    && $preisDaten($preise['viertel_monat'])['unit_amount'] === '500' && $preisDaten($preise['viertel_jahr'])['recurring']['interval'] === 'year'
    && $preisDaten($preise['grund_monat'])['tax_behavior'] === 'exclusive', 'Beträge der Preise');
$zahlPreise = count(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === '/v1/prices'));
$zs->einrichten('https://lizenz.example.org/zahlung/stripe');
pruefe(count(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === '/v1/prices')) === $zahlPreise && count(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === '/v1/products')) === 1, 'erneutes Einrichten legt nichts doppelt an');
pruefe(count(array_filter($nachbau()['anfragen'], fn($a) => $a['methode'] === 'DELETE')) === 1, 'alter Webhook wird ersetzt');

// Abo starten: Kunde, Bezahlseite mit Posten, Steuer, Rücksprung
$kC = $l->ausstellen('Praxis Dr. Beispiel & Partner', 'demo', time() + 5 * 86400);
$idC = (int)$l->stand($kC, str_repeat('c', 32))['nr'];
$r = $dienst->start(['id' => $idC, 'praxis' => 'Praxis Dr. Beispiel & Partner'], ['stellen' => ['voll' => 1, 'halb' => 1], 'zahlweise' => 'monat', 'zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz']);
pruefe(str_starts_with($r['url'], 'https://checkout.stripe.example/'), 'Bezahlseite: ' . json_encode($r));
$cs = $letzte('/v1/checkout/sessions')['daten'];
$kunde = $abos->von($idC)['kunde'];
pruefe(str_starts_with($kunde, 'cus_') && $cs['customer'] === $kunde && $cs['client_reference_id'] === (string)$idC && $cs['mode'] === 'subscription'
    && $cs['line_items'] === [['price' => $preise['grund_monat'], 'quantity' => '1'], ['price' => $preise['viertel_monat'], 'quantity' => '2']]
    && $cs['subscription_data']['metadata']['lizenz'] === (string)$idC && str_starts_with($cs['subscription_data']['default_tax_rates'][0], 'txr_')
    && $cs['success_url'] === 'https://praxisherz.example.org/verwaltung/lizenz?abo=bezahlt' && $cs['cancel_url'] === 'https://praxisherz.example.org/verwaltung/lizenz', 'Bezahlvorgang: ' . json_encode($cs));
pruefe($letzte('/v1/customers')['daten']['name'] === 'Praxis Dr. Beispiel & Partner' && $letzte('/v1/customers')['daten']['metadata']['lizenz'] === (string)$idC, 'Kunde');
$dienst->start(['id' => $idC, 'praxis' => 'x'], ['stellen' => ['voll' => 1], 'zahlweise' => 'jahr']);
pruefe(count(array_filter($nachbau()['anfragen'], fn($a) => $a['pfad'] === '/v1/customers')) === 1 && str_ends_with($letzte('/v1/checkout/sessions')['daten']['success_url'], '/zahlung/fertig?abo=bezahlt')
    && $letzte('/v1/checkout/sessions')['daten']['line_items'] === [['price' => $preise['grund_jahr'], 'quantity' => '1']], 'zweiter Versuch: gleicher Kunde, Jahrespreis, Rücksprung auf den Lizenzserver');
$dienst->start(['id' => $idC, 'praxis' => 'x'], ['stellen' => ['voll' => 1, 'halb' => 1], 'zahlweise' => 'monat']);   // doch monatlich

// Meldungen: Signatur, Reihenfolge, Verlängerung, nur einmal
$wh = 'whsec_' . str_repeat('t', 24);
$meldungen = new StripeMeldungen($wh, $abos, $dienst, $prot, $api);
$senden = static function (string $typ, array $objekt, ?string $id = null, ?int $zeit = null, string $geheim = '') use ($meldungen, $wh): string {
    $roh = json_encode(['id' => $id ?? 'evt_' . bin2hex(random_bytes(6)), 'type' => $typ, 'data' => ['object' => $objekt]]);
    $t = $zeit ?? time();
    return $meldungen->verarbeiten($roh, 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $roh, $geheim ?: $wh));
};
foreach (['falsches Geheimnis' => fn() => $senden('invoice.paid', [], null, null, 'whsec_falsch'), 'zu alt' => fn() => $senden('invoice.paid', [], null, time() - 400),
          'ohne Kopf' => fn() => $meldungen->verarbeiten('{}', '')] as $name => $f) {
    try { $f(); pruefe(false, 'Meldung angenommen: ' . $name); } catch (Fehler $e) { pruefe($e->getCode() === 400, 'Fehlercode ' . $name); }
}
pruefe(StripeMeldungen::signaturPruefen('x', 't=100,v1=' . hash_hmac('sha256', '100.x', 'g') . ',v0=abc', 'g', 300) && !StripeMeldungen::signaturPruefen('x', 't=100,v1=' . hash_hmac('sha256', '100.y', 'g'), 'g', 100), 'Signaturprüfung');
// Abo bei Stripe anlegen (wie nach dem Bezahlen); invoice.paid kommt vor checkout.session.completed: Zuordnung über die Kennzeichnung des Abos
$sub = $api->anfrage('POST', '/v1/subscriptions', ['customer' => $kunde, 'metadata' => ['lizenz' => (string)$idC], 'items' => [['price' => $preise['grund_monat'], 'quantity' => 1], ['price' => $preise['viertel_monat'], 'quantity' => 2]]])['id'];
$ende = time() + 31 * 86400;
$rechnung = ['id' => 'in_erste', 'customer' => $kunde, 'subscription' => $sub, 'billing_reason' => 'subscription_create', 'total_excluding_tax' => 5450, 'lines' => ['data' => [['period' => ['start' => time(), 'end' => $ende]]]]];
pruefe($senden('invoice.paid', $rechnung, 'evt_erste') === 'verlängert', 'erste Rechnung');
pruefe($abos->von($idC)['stand'] === 'aktiv' && $abos->von($idC)['vertrag'] === $sub && $abos->von($idC)['bezahlt_bis'] === $ende && (int)$l->eine($idC)['gueltig_bis'] === $ende + Abos::PUFFER_TAGE * 86400
    && $l->eine($idC)['typ'] === 'voll', 'Lizenz nach der ersten Rechnung');
$x = $senden('invoice.paid', $rechnung, 'evt_erste'); pruefe($x === 'schon verarbeitet' && $abos->von($idC)['monate'] === 1, 'Meldung doppelt verarbeitet: ' . $x . ' ' . $abos->von($idC)['monate']);
pruefe($senden('invoice.paid', $rechnung, 'evt_ersteNochmal') === 'verlängert' && $abos->von($idC)['monate'] === 1, 'gleiche Rechnung mit anderer Meldung zählt nicht doppelt');
pruefe($senden('checkout.session.completed', ['mode' => 'subscription', 'client_reference_id' => (string)$idC, 'subscription' => $sub, 'customer' => $kunde]) === 'Abo zugeordnet', 'Checkout danach');
pruefe($senden('invoice.paid', ['id' => 'in_x', 'subscription' => 'sub_unbekannt', 'billing_reason' => 'subscription_cycle']) === 'Fehler: Stripe: No such subscription (HTTP 404)', 'unbekanntes Abo');
// Anpassung (anteilig) verlängert nicht
pruefe($senden('invoice.paid', ['id' => 'in_anteilig', 'subscription' => $sub, 'billing_reason' => 'subscription_update', 'total_excluding_tax' => 300, 'lines' => ['data' => []]]) === 'gemerkt'
    && $abos->von($idC)['monate'] === 1 && count($abos->zahlungen()) === 3, 'Anpassungsrechnung');

// Stellen ändern: Posten bei Stripe angleichen (Viertelstellen entfernen, neue Stückzahl, anteilig)
$dienst->aendern(['id' => $idC], ['stellen' => ['voll' => 1]]);
$s = $api->anfrage('GET', '/v1/subscriptions/' . $sub);
pruefe(count($s['items']['data']) === 1 && $s['items']['data'][0]['price']['id'] === $preise['grund_monat'] && $s['proration_behavior'] === 'create_prorations', 'Stellen verringert: ' . json_encode($s['items']));
$dienst->aendern(['id' => $idC], ['stellen' => ['voll' => 3]]);
$s = $api->anfrage('GET', '/v1/subscriptions/' . $sub);
pruefe(array_column(array_map(fn($i) => ['p' => $i['price']['id'], 'q' => $i['quantity']], $s['items']['data']), 'q', 'p') === [$preise['grund_monat'] => 1, $preise['viertel_monat'] => 8], 'Stellen erhöht: ' . json_encode($s['items']));
// Tarif von Hand: Posten wechseln auf die Preise des Sondertarifs
$dienst->tarifSetzen($idC, $sonder);
$sp = $t->stripePreise($sonder, 'test');
$s = $api->anfrage('GET', '/v1/subscriptions/' . $sub);
pruefe(count($sp) === 4 && array_column(array_map(fn($i) => ['p' => $i['price']['id'], 'q' => $i['quantity']], $s['items']['data']), 'q', 'p') === [$sp['grund_monat'] => 1, $sp['viertel_monat'] => 8], 'Tarifwechsel: ' . json_encode($s['items']));
pruefe($abos->auskunft($idC)['preis_cent'] === 2900 + 8 * 400, 'Preis nach Tarifwechsel');
// Pause und Fortsetzen
$dienst->pause(['id' => $idC], ['pause' => true]);
pruefe($api->anfrage('GET', '/v1/subscriptions/' . $sub)['pause_collection'] === ['behavior' => 'void'] && $l->stand($kC, str_repeat('c', 32))['status'] === 'pausiert', 'Pause bei Stripe');
$dienst->pause(['id' => $idC], ['pause' => false]);
pruefe(($api->anfrage('GET', '/v1/subscriptions/' . $sub)['pause_collection'] ?? null) === null, 'Fortsetzen bei Stripe');
// Kundenportal
$u = $dienst->portal(['id' => $idC], ['zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz'])['url'];
$ps = $letzte('/v1/billing_portal/sessions')['daten'];
pruefe(str_starts_with($u, 'https://billing.stripe.example/') && $ps['customer'] === $kunde && str_starts_with($ps['configuration'], 'bpc_') && $ps['return_url'] === 'https://praxisherz.example.org/verwaltung/lizenz', 'Kundenportal: ' . json_encode($ps));

// Praxis wirbt Praxis über Stripe: nach drei bezahlten Monaten Guthaben bei beiden (brutto), Einlösen mit der nächsten Rechnung
$kD = $l->ausstellen('Praxis Erika Musterfrau', 'demo', time() + 5 * 86400);
$idD = (int)$l->stand($kD, str_repeat('d', 32))['nr'];
$dienst->start(['id' => $idD, 'praxis' => 'Praxis Erika Musterfrau'], ['stellen' => ['voll' => 1], 'zahlweise' => 'monat', 'code' => $abos->von($idC)['code']]);
$subD = $api->anfrage('POST', '/v1/subscriptions', ['customer' => $abos->von($idD)['kunde'], 'metadata' => ['lizenz' => (string)$idD], 'items' => [['price' => $preise['grund_monat'], 'quantity' => 1]]])['id'];
foreach (['subscription_create', 'subscription_cycle', 'subscription_cycle'] as $i => $grund) {
    $senden('invoice.paid', ['id' => 'in_d' . $i, 'customer' => $abos->von($idD)['kunde'], 'subscription' => $subD, 'billing_reason' => $grund, 'total_excluding_tax' => 4500,
        'lines' => ['data' => [['period' => ['end' => time() + ($i + 1) * 31 * 86400]]]]]);
}
$gut = array_values(array_filter($nachbau()['anfragen'], fn($a) => str_ends_with($a['pfad'], '/balance_transactions')));
pruefe(count($gut) === 2 && $gut[0]['daten']['amount'] === (string)(-intdiv(4500 * 119 + 50, 100)) && $gut[1]['daten']['amount'] === (string)(-intdiv(Preis::monat(['voll' => 3], $t->eine($sonder)) * 119 + 50, 100)),
    'Gutschrift brutto für beide: ' . json_encode($gut));
pruefe($abos->von($idD)['gutschrift_monate'] === 1 && $abos->von($idC)['gutschrift_monate'] === 1, 'Gratismonate vermerkt');
pruefe($gut[0]['einmal'] === 'werbung-' . $idD . '-' . $idD && $gut[1]['einmal'] === 'werbung-' . $idD . '-' . $idC, 'Gutschrift mit Kennung gegen doppelte Buchung: ' . json_encode(array_column($gut, 'einmal')));
$senden('invoice.paid', ['id' => 'in_d9', 'subscription' => $subD, 'billing_reason' => 'subscription_cycle', 'starting_balance' => -5355, 'total_excluding_tax' => 4500, 'lines' => ['data' => []]]);
pruefe($abos->von($idD)['gutschrift_monate'] === 0, 'Gratismonat nach Verrechnung eingelöst');
// Vorübergehender Fehler (Stripe nicht erreichbar): nichts gebucht, Meldung nicht als verarbeitet gemerkt, Code 503 – die Wiederholung bucht dann
$tot = new StripeMeldungen($wh, $abos, $dienst, $prot, new StripeApi('sk_test_' . str_repeat('x', 24), 'http://127.0.0.1:1'));
$sendenTot = static function (string $typ, array $objekt, string $id) use ($tot, $wh): string {
    $roh = json_encode(['id' => $id, 'type' => $typ, 'data' => ['object' => $objekt]]);
    return $tot->verarbeiten($roh, 't=' . time() . ',v1=' . hash_hmac('sha256', time() . '.' . $roh, $wh));
};
$vorher = [$abos->von($idD)['monate'], count($abos->zahlungen())];
// (ein Abo, das der Lizenzserver noch nicht kennt: die Zuordnung fragt bei Stripe nach)
$subNeu = $api->anfrage('POST', '/v1/subscriptions', ['customer' => $abos->von($idD)['kunde'], 'metadata' => ['lizenz' => (string)$idD], 'items' => [['price' => $preise['grund_monat'], 'quantity' => 1]]])['id'];
$spaeter = ['id' => 'in_d10', 'subscription' => $subNeu, 'billing_reason' => 'subscription_cycle', 'total_excluding_tax' => 4500, 'lines' => ['data' => [['period' => ['end' => time() + 6 * 31 * 86400]]]]];
try { $sendenTot('invoice.paid', $spaeter, 'evt_spaeter'); pruefe(false, 'Meldung trotz nicht erreichbarem Stripe angenommen'); }
catch (Fehler $e) { pruefe($e->getCode() === 503, 'vorübergehender Fehler muss 503 liefern: ' . $e->getCode()); }
pruefe(!$abos->ereignisBekannt('evt_spaeter') && [$abos->von($idD)['monate'], count($abos->zahlungen())] === $vorher, 'nach vorübergehendem Fehler darf nichts gebucht und nichts gemerkt sein');
pruefe($senden('invoice.paid', $spaeter, 'evt_spaeter') === 'verlängert' && $abos->von($idD)['monate'] === $vorher[0] + 1 && $abos->ereignisBekannt('evt_spaeter'), 'Wiederholung der Meldung bucht');
pruefe($senden('invoice.paid', $spaeter, 'evt_spaeter') === 'schon verarbeitet' && $abos->von($idD)['monate'] === $vorher[0] + 1, 'danach nicht noch einmal');
// Bricht die Buchung mittendrin ab, bleibt nichts halb stehen
try { $abos->transaktion(function () use ($abos, $idD) { $abos->bezahlt($idD, time() + 400 * 86400, 4500, 'in_abbruch'); $abos->ereignisMerken('evt_abbruch'); throw new \RuntimeException('Abbruch'); }); } catch (\RuntimeException) {}
pruefe(!$abos->ereignisBekannt('evt_abbruch') && $abos->von($idD)['monate'] === $vorher[0] + 1 && !in_array('in_abbruch', array_column($abos->zahlungen(), 'beleg'), true), 'abgebrochene Buchung wird ganz zurückgenommen');
// Kündigung vorgemerkt, dann beendet
pruefe($senden('customer.subscription.updated', ['id' => $sub, 'cancel_at_period_end' => true]) === 'gemerkt', 'Kündigung vorgemerkt');
pruefe($senden('customer.subscription.deleted', ['id' => $sub]) === 'beendet' && $abos->von($idC)['stand'] === 'gekuendigt', 'Abo beendet');
pruefe($senden('invoice.payment_failed', ['subscription' => $subD, 'attempt_count' => 2]) === 'gemerkt', 'fehlgeschlagene Zahlung');
pruefe($senden('charge.refunded', ['id' => 'ch_1']) === 'übergangen', 'unbekannte Meldung');
// Protokoll ohne Geheimnisse
$text = json_encode($prot->liste(500), JSON_UNESCAPED_UNICODE);
pruefe(str_contains($text, 'Rechnung bezahlt') && str_contains($text, 'Abo beendet') && !str_contains($text, 'sk_test_') && !str_contains($text, 'whsec_'), 'Protokoll');
// Kein Schlüssel im Klartext der Anfragen außer im Kopf Authorization
pruefe(!str_contains(json_encode(array_column($nachbau()['anfragen'], 'daten')), 'sk_test_'), 'Schlüssel in Anfragedaten');

// --- Zwei-Faktor: Codes nach RFC 6238, jeder nur einmal
pruefe(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1) === '287082' && Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(1111111109, 30)) === '081804', 'RFC-6238-Testwerte');
$g = Totp::geheim();
pruefe(preg_match('/^[A-Z2-7]{32}$/', $g) === 1, 'Geheimnis');
$jetzt = 1800000000;
$schritt = Totp::pruefen($g, Totp::code($g, intdiv($jetzt, 30) - 1), $jetzt);
pruefe($schritt === intdiv($jetzt, 30) - 1 && Totp::pruefen($g, Totp::code($g, $schritt), $jetzt, $schritt) === 0 && Totp::pruefen($g, Totp::code($g, intdiv($jetzt, 30) - 3), $jetzt) === 0
    && Totp::pruefen($g, '12345', $jetzt) === 0, 'Codeprüfung');
pruefe(str_starts_with(Totp::adresse($g, 'Verwaltung'), 'otpauth://totp/Praxisherz%20Lizenzen%3AVerwaltung?secret=' . $g), 'otpauth-Adresse');

echo $fehler === 0 ? "Lizenzserver (Tarife, Partner, Stripe): alle Tests grün\n" : "Lizenzserver (Stripe): $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
