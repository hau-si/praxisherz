<?php
declare(strict_types=1);
// Verwaltung des Lizenzservers über den echten Eingang (public/index.php, eingebauter PHP-Server) mit nachgestelltem Stripe:
// Reiter, Tarife, Partner, Stripe einrichten, Meldung von Stripe, Download-Link mit Partnercode, Zwei-Faktor-Anmeldung.
//   php lizenzserver/tests/verwaltung.php
namespace Praxisherz\Lizenzserver;

foreach (['Lizenzen', 'Quelle', 'Preis', 'Abos', 'Zahlung', 'Tarife', 'Partner', 'Protokoll', 'Stripe', 'Totp', 'Einrichtung'] as $k) require __DIR__ . '/../src/' . $k . '.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
$d = sys_get_temp_dir() . '/verwaltung-test-' . bin2hex(random_bytes(6));
mkdir($d . '/daten', 0700, true);
mkdir($d . '/quelle', 0700);
register_shutdown_function(static function () use ($d) { exec('rm -r ' . escapeshellarg($d)); });
file_put_contents($d . '/quelle/releases.json', '[]');
const PASSWORT = 'Testpasswort-für-die-Verwaltung';
$config = (new Einrichtung($d . '/daten'))->speichern([], PASSWORT, '', '', 'https://lizenz.example.org');
$config['quelle'] = 'ordner:' . $d . '/quelle';
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export($config, true) . ";\n");

function server(string $skript, array $env): int {
    $port = random_int(20000, 45000);
    $p = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $skript], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $_, dirname($skript), $env + getenv());
    register_shutdown_function(static function () use ($p) { proc_terminate($p); });
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
    return $port;
}
$stripePort = server(__DIR__ . '/stripe-nachbau.php', ['STRIPE_NACHBAU' => $d . '/stripe.json']);
$port = server(dirname(__DIR__) . '/public/index.php', ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten', 'LIZENZSERVER_STRIPE_API' => 'http://127.0.0.1:' . $stripePort]);
$keks = $d . '/kekse.txt';

/** Anfrage an den Lizenzserver; liefert [HTTP-Status, Körper]. */
function anfrage(string $pfad, ?array $post = null, array $kopf = [], ?string $roh = null): array {
    global $port, $keks;
    $c = curl_init('http://127.0.0.1:' . $port . $pfad);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $keks, CURLOPT_COOKIEFILE => $keks, CURLOPT_HTTPHEADER => $kopf, CURLOPT_TIMEOUT => 20]);
    if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    if ($roh !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $roh);
    $text = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    return [$code, $text];
}
function csrf(string $html): string { return preg_match('/name="csrf" value="([0-9a-f]{32})"/', $html, $m) ? $m[1] : ''; }
$seite = anfrage('/verwaltung')[1];
/** POST auf eine Seite der Verwaltung mit der CSRF-Marke der zuletzt gelesenen Seite. */
function aktion(string $pfad, array $felder): string {
    global $seite;
    $seite = anfrage($pfad, ['csrf' => csrf($seite)] + $felder)[1];
    return $seite;
}

// Anmelden; ohne Anmeldung keine Reiter
pruefe(str_contains($seite, 'name="passwort"') && !str_contains($seite, 'nav class="reiter"') && !str_contains($seite, 'name="code"'), 'Anmeldeseite');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'nav class="reiter"') && str_contains($seite, 'Schlüssel ausstellen') && str_contains($seite, 'aria-current="page">Lizenzen'), 'nach der Anmeldung: Lizenzen');
foreach (['/tarife' => 'Neuer Tarif', '/empfehlungen' => 'Vertriebspartner', '/zahlungen' => 'Monatssummen', '/einstellungen' => 'Zwei-Faktor-Anmeldung', '/protokoll' => 'Protokoll'] as $p => $text) {
    [$code, $html] = anfrage('/verwaltung' . $p);
    pruefe($code === 200 && str_contains($html, $text) && str_contains($html, 'aria-current="page"'), 'Reiter ' . $p);
}
pruefe(str_contains(anfrage('/verwaltung/gibtsnicht')[1], 'Schlüssel ausstellen'), 'unbekannter Reiter zeigt Lizenzen');
$seite = anfrage('/verwaltung')[1];
aktion('/verwaltung', ['aktion' => 'ausstellen', 'praxis' => 'Praxis Dr. med. Erika Beispiel', 'typ' => 'demo', 'bis' => date('Y-m-d', time() + 5 * 86400)]);
preg_match('/class="schluessel">(PH(?:-[A-Z2-9]{5}){5})</', $seite, $m);
$schluessel = $m[1] ?? '';
pruefe($schluessel !== '' && str_contains($seite, 'name="aktion" value="tarif-setzen"'), 'Schlüssel ausgestellt, Tarifauswahl je Lizenz');
$lid = (int)(preg_match('/name="aktion" value="sperren"><input type="hidden" name="id" value="(\d+)"/', $seite, $m) ? $m[1] : 0);

// Tarife: anlegen, falsche Eingaben, neue Fassung, Tarif einer Lizenz setzen
$seite = anfrage('/verwaltung/tarife')[1];
aktion('/verwaltung/tarife', ['aktion' => 'tarif-neu', 'name' => 'Gründungspreis', 'grund' => '29,00', 'stelle' => '16', 'nachlass' => '20']);
pruefe(str_contains($seite, 'Tarif angelegt') && str_contains($seite, '29,00 € im Monat, je weitere Stelle 16,00 €, Jahresabo −20 %'), 'Tarif anlegen');
aktion('/verwaltung/tarife', ['aktion' => 'tarif-neu', 'name' => 'Falsch', 'grund' => '29,00', 'stelle' => '16,01', 'nachlass' => '20']);
pruefe(str_contains($seite, 'in Viertel teilen'), 'Stellenpreis muss durch vier teilbar sein');
preg_match('/name="aktion" value="tarif-standard"><input type="hidden" name="id" value="(\d+)"/', $seite, $m);
$sonder = (int)($m[1] ?? 0);
$seite = anfrage('/verwaltung')[1];
aktion('/verwaltung', ['aktion' => 'tarif-setzen', 'id' => $lid, 'tarif' => $sonder]);
pruefe(str_contains($seite, 'Tarif gesetzt'), 'Tarif je Lizenz');
$seite = anfrage('/verwaltung/tarife')[1];
preg_match('/name="aktion" value="tarif-fassung"><input type="hidden" name="id" value="(\d+)"/', $seite, $m);
aktion('/verwaltung/tarife', ['aktion' => 'tarif-fassung', 'id' => $m[1] ?? 0, 'name' => 'Standard 2027', 'grund' => '45', 'stelle' => '20', 'nachlass' => '10']);
pruefe(str_contains($seite, 'Neue Fassung gespeichert') && str_contains($seite, 'abgelöst') && preg_match('/Standard 2027<\/strong>[^<]*<small>Nr\. \d+, löst Nr\. \d+ ab<\/small><br><span class="marke gruen">Standard/', $seite) === 1, 'neue Fassung des Standards');

// Partner und Download-Link
$seite = anfrage('/verwaltung/empfehlungen')[1];
aktion('/verwaltung/empfehlungen', ['aktion' => 'partner-neu', 'name' => 'Beratung <b>Beispiel</b>', 'code' => 'beispiel', 'prozent' => '10', 'notiz' => '']);
pruefe(str_contains($seite, 'Partner angelegt') && str_contains($seite, 'Beratung &lt;b&gt;Beispiel&lt;/b&gt;') && str_contains($seite, 'https://lizenz.example.org/download?ref=BEISPIEL'), 'Partner anlegen');
[$code, $dl] = anfrage('/download?ref=beispiel');
pruefe($code === 200 && str_contains($dl, 'Empfohlen von <b>Beratung &lt;b&gt;Beispiel&lt;/b&gt;</b>') && str_contains($dl, '<code>BEISPIEL</code>'), 'Download-Seite zeigt den Partnercode');
pruefe(!str_contains(anfrage('/download?ref=UNBEKANNT')[1], 'Empfohlen von') && !str_contains(anfrage('/download?ref=%3Cscript%3E')[1], 'Empfohlen von'), 'unbekannter Code wird nicht gezeigt');

// Einstellungen: Stripe nur mit Passwort, nur Testschlüssel; einrichten; einschalten
$seite = anfrage('/verwaltung/einstellungen')[1];
pruefe(!str_contains($seite, '<option value="stripe"'), 'Stripe ohne Schlüssel nicht wählbar');
aktion('/verwaltung/einstellungen', ['aktion' => 'stripe-schluessel', 'schluessel' => 'sk_test_' . str_repeat('k', 30), 'steuer' => '19', 'passwort' => 'falsch']);
pruefe(str_contains($seite, 'Passwort falsch'), 'Stripe-Schlüssel ohne Passwort');
aktion('/verwaltung/einstellungen', ['aktion' => 'stripe-schluessel', 'schluessel' => 'sk_live_' . str_repeat('k', 30), 'steuer' => '19', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Echte Schlüssel sind noch nicht freigegeben'), 'Live-Schlüssel abgelehnt');
aktion('/verwaltung/einstellungen', ['aktion' => 'stripe-schluessel', 'schluessel' => 'sk_test_' . str_repeat('k', 30), 'steuer' => '19', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Schlüssel gespeichert') && str_contains($seite, 'sk_test_…kkkk') && !str_contains($seite, str_repeat('k', 30)), 'Schlüssel gespeichert und nur gekürzt angezeigt');
aktion('/verwaltung/einstellungen', ['aktion' => 'bezahlung', 'zahlung' => 'stripe', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Stripe eingeschaltet') && str_contains($seite, 'noch nicht eingerichtet'), 'Stripe ohne Webhook: Warnung');
aktion('/verwaltung/einstellungen', ['aktion' => 'stripe-einrichten', 'id' => 0]);
pruefe(str_contains($seite, 'Bei Stripe eingerichtet') && str_contains($seite, 'https://lizenz.example.org/zahlung/stripe') && !str_contains($seite, 'noch nicht eingerichtet')
    && str_contains($seite, 'Stripe im Testmodus'), 'Stripe einrichten: ' . (preg_match('/<p class="fehler"[^>]*>([^<]*)/', $seite, $m) ? $m[1] : ''));
$cfg = (string)file_get_contents($d . '/daten/config.php');
pruefe(str_contains($cfg, "'stripe_webhook' => 'whsec_") && str_contains($cfg, "'zahlung' => 'stripe'"), 'Einstellungen gespeichert');
pruefe(str_contains(aktion('/verwaltung/einstellungen', ['aktion' => 'stripe-pruefen', 'id' => 0]), 'Stripe antwortet'), 'Verbindung prüfen');
$webhook = preg_match("/'stripe_webhook' => '(whsec_[A-Za-z0-9]+)'/", $cfg, $m) ? $m[1] : '';

// Praxisserver schließt ein Abo ab (Bezahlseite von Stripe), Stripe meldet die bezahlte Rechnung
$server = str_repeat('e', 32);
$kopf = ['X-Praxisherz-Lizenz: ' . $schluessel, 'X-Praxisherz-Server: ' . $server, 'Content-Type: application/json'];
[$code, $j] = anfrage('/v1/pruefen', null, $kopf, json_encode(['nonce' => str_repeat('ab', 16)]));
$abo = json_decode(base64_decode((string)(json_decode($j, true)['daten'] ?? '')), true)['abo'] ?? [];
pruefe($code === 200 && $abo['bezahlung'] === true && $abo['tarif'] === ['grund_cent' => 2900, 'viertel_cent' => 400, 'nachlass' => 20], 'Auskunft mit Tarif der Lizenz: ' . json_encode($abo));
[$code, $j] = anfrage('/v1/abo/start', null, $kopf, json_encode(['stellen' => ['voll' => 1], 'zahlweise' => 'monat', 'zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz']));
pruefe($code === 200 && str_starts_with((string)(json_decode($j, true)['url'] ?? ''), 'https://checkout.stripe.example/'), 'Abo starten über Stripe: ' . $j);
$roh = json_encode(['id' => 'evt_http1', 'type' => 'invoice.paid', 'data' => ['object' => ['id' => 'in_http1', 'subscription' => 'sub_http', 'billing_reason' => 'subscription_create',
    'subscription_details' => ['metadata' => ['lizenz' => (string)$lid]], 'total_excluding_tax' => 2900, 'lines' => ['data' => [['period' => ['end' => time() + 31 * 86400]]]]]]]);
$t = time();
pruefe(anfrage('/zahlung/stripe', null, ['Stripe-Signature: t=' . $t . ',v1=' . str_repeat('0', 64)], $roh)[0] === 400, 'Meldung mit falscher Signatur');
[$code, $j] = anfrage('/zahlung/stripe', null, ['Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $roh, $webhook)], $roh);
pruefe($code === 200 && json_decode($j, true)['ergebnis'] === 'verlängert', 'Meldung von Stripe: ' . $j);
[$code, $j] = anfrage('/v1/pruefen', null, $kopf, json_encode(['nonce' => str_repeat('cd', 16)]));
$daten = json_decode(base64_decode((string)(json_decode($j, true)['daten'] ?? '')), true);
pruefe($daten['abo']['stand'] === 'aktiv' && $daten['typ'] === 'voll' && $daten['gueltig_bis'] > time() + 30 * 86400, 'Lizenz nach der Meldung verlängert');
$seite = anfrage('/verwaltung/zahlungen')[1];
pruefe(str_contains($seite, '29,00 €') && str_contains($seite, 'https://dashboard.stripe.com/test/invoices/in_http1'), 'Zahlung in der Übersicht');
$seite = anfrage('/verwaltung/protokoll')[1];
pruefe(str_contains($seite, 'Rechnung bezahlt') && str_contains($seite, 'Stripe eingerichtet') && !str_contains($seite, 'whsec_') && !str_contains($seite, str_repeat('k', 30)), 'Protokoll');
pruefe(str_contains(anfrage('/zahlung/fertig')[1], 'Sie können dieses Fenster schließen'), 'Seite nach der Bezahlung');

// Zwei-Faktor: einrichten (falscher Code, richtiger Code), danach Anmeldung nur mit Code
$seite = anfrage('/verwaltung/einstellungen')[1];
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-start', 'id' => 0]);
preg_match('/von Hand eingeben: <code>([A-Z2-7 ]+)<\/code>/', $seite, $m);
$geheim = str_replace(' ', '', $m[1] ?? '');
pruefe(strlen($geheim) === 32 && str_contains($seite, '<svg') && str_contains($seite, 'name="aktion" value="totp-an"'), 'QR-Code und Geheimnis');
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-an', 'code' => '000000', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Code aus der App stimmt nicht') && !str_contains((string)file_get_contents($d . '/daten/config.php'), "'totp'"), 'falscher Code');
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-an', 'code' => Totp::code($geheim, intdiv(time(), 30)), 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Zwei-Faktor-Anmeldung eingeschaltet') && str_contains((string)file_get_contents($d . '/daten/config.php'), "'totp' => '" . $geheim . "'"), 'Zwei-Faktor eingeschaltet');
aktion('/verwaltung', ['aktion' => 'abmelden']);
pruefe(str_contains($seite, 'name="code"') && !str_contains($seite, 'nav class="reiter"'), 'Anmeldung fragt nach dem Code');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(!str_contains($seite, 'nav class="reiter"') && str_contains($seite, 'Code aus der App stimmt nicht'), 'ohne Code keine Anmeldung');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT, 'code' => Totp::code($geheim, intdiv(time(), 30))]);
pruefe(str_contains($seite, 'Code aus der App stimmt nicht'), 'derselbe Code gilt nur einmal');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT, 'code' => Totp::code($geheim, intdiv(time(), 30) + 1)]);
pruefe(str_contains($seite, 'nav class="reiter"'), 'Anmeldung mit Passwort und neuem Code');

echo $fehler === 0 ? "Lizenzserver (Verwaltung): alle Tests grün\n" : "Lizenzserver (Verwaltung): $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
