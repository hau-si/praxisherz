<?php
declare(strict_types=1);
// Verwaltung des Lizenzservers über den echten Eingang (public/index.php, eingebauter PHP-Server):
// Reiter, Schlüssel, Zwei-Faktor-Anmeldung (App, SMS über nachgestelltes seven.io, Wiederherstellungscodes).
//   php lizenzserver/tests/verwaltung.php
namespace Praxisherz\Lizenzserver;

foreach (['Lizenzen', 'Quelle', 'Protokoll', 'Totp', 'Sms', 'Einrichtung'] as $k) require __DIR__ . '/../src/' . $k . '.php';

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
// Einstellungen einer früheren Fassung stören nicht
$config += ['zahlung' => 'stripe', 'stripe_geheim' => 'sk_test_' . str_repeat('k', 30), 'stripe_webhook' => 'whsec_x', 'steuer' => 19];
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export($config, true) . ";\n");

function server(string $skript, array $env): int {
    require_once __DIR__ . '/ports.php';
    $port = freierPort();
    $p = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $skript], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $_, dirname($skript), $env + getenv());
    register_shutdown_function(static function () use ($p) { proc_terminate($p); });
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
    return $port;
}
$smsPort = server(__DIR__ . '/sms-nachbau.php', ['SMS_NACHBAU' => $d . '/sms.json']);
$port = server(dirname(__DIR__) . '/public/index.php', ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten',
    'LIZENZSERVER_SMS_API' => 'http://127.0.0.1:' . $smsPort . '/api/']);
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
foreach (['/freischaltungen' => 'Gerade gibt es keine offene Anfrage', '/regelpakete' => 'Regelpakete und Zusatzinhalte</h2>', '/einstellungen' => 'Zwei-Faktor-Anmeldung', '/protokoll' => 'Protokoll'] as $p => $text) {
    [$code, $html] = anfrage('/verwaltung' . $p);
    pruefe($code === 200 && str_contains($html, $text) && str_contains($html, 'aria-current="page"'), 'Reiter ' . $p);
}
pruefe(str_contains(anfrage('/verwaltung/gibtsnicht')[1], 'Schlüssel ausstellen') && str_contains(anfrage('/verwaltung/tarife')[1], 'Schlüssel ausstellen'), 'unbekannter Reiter zeigt Lizenzen');
pruefe(!str_contains(anfrage('/verwaltung/einstellungen')[1], str_repeat('k', 30)), 'alte Zugangsdaten nirgends sichtbar');
$seite = anfrage('/verwaltung')[1];
aktion('/verwaltung', ['aktion' => 'ausstellen', 'praxis' => 'Praxis Dr. med. Erika Beispiel', 'typ' => 'demo', 'bis' => date('Y-m-d', time() + 5 * 86400)]);
preg_match('/class="schluessel">(PH(?:-[A-Z2-9]{5}){5})</', $seite, $m);
$schluessel = $m[1] ?? '';
pruefe($schluessel !== '', 'Schlüssel ausgestellt');

// Prüfung durch den Praxisserver; aufgegebene Adressen gibt es nicht mehr
$kopf = ['X-Praxisherz-Lizenz: ' . $schluessel, 'X-Praxisherz-Server: ' . str_repeat('e', 32), 'Content-Type: application/json'];
[$code, $j] = anfrage('/v1/pruefen', null, $kopf, json_encode(['nonce' => str_repeat('ab', 16)]));
$daten = json_decode(base64_decode((string)(json_decode($j, true)['daten'] ?? '')), true);
pruefe($code === 200 && $daten['status'] === 'gueltig' && $daten['typ'] === 'demo' && !isset($daten['abo']), 'Prüfung: ' . $j);
foreach (['/v1/releases', '/v1/datei/core-v1.2.3/x', '/v1/abo/start', '/zahlung/stripe', '/zahlung/fertig', '/zahlung/test'] as $p) pruefe(anfrage($p, null, $kopf)[0] === 404, "$p gibt es noch");
pruefe(!str_contains(anfrage('/download?ref=BEISPIEL')[1], 'BEISPIEL'), 'Zusatz an der Adresse der Download-Seite');

// Zwei-Faktor mit App: einrichten (falscher Code, richtiger Code), Wiederherstellungscodes werden einmal gezeigt
$cfgLesen = static fn(): array => (static fn() => require $GLOBALS['d'] . '/daten/config.php')();
$sms = static fn(): array => is_file($d . '/sms.json') ? json_decode((string)file_get_contents($d . '/sms.json'), true) : [];
$smsCode = static fn(): string => preg_match('/\b(\d{6})\b/', (string)(end($GLOBALS['smsListe'])['text'] ?? ''), $m) ? $m[1] : '';
$seite = anfrage('/verwaltung/einstellungen')[1];
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-start', 'id' => 0]);
preg_match('/von Hand eingeben: <code>([A-Z2-7 ]+)<\/code>/', $seite, $m);
$geheim = str_replace(' ', '', $m[1] ?? '');
pruefe(strlen($geheim) === 32 && str_contains($seite, '<svg') && str_contains($seite, 'name="aktion" value="totp-an"'), 'QR-Code und Geheimnis');
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-an', 'code' => '000000', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Code aus der App stimmt nicht') && !isset($cfgLesen()['totp']), 'falscher Code');
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-an', 'code' => Totp::code($geheim, intdiv(time(), 30)), 'passwort' => PASSWORT]);
preg_match_all('/<li><code>([A-Z2-9]{4}-[A-Z2-9]{4})<\/code><\/li>/', $seite, $m);
$codes = $m[1];
pruefe(str_contains($seite, 'Authenticator-App eingerichtet') && ($cfgLesen()['totp'] ?? '') === $geheim, 'App eingeschaltet');
pruefe(count($codes) === 10 && count(array_unique($codes)) === 10 && count($cfgLesen()['wiederherstellung'] ?? []) === 10 && !str_contains((string)file_get_contents($d . '/daten/config.php'), $codes[0]),
    'zehn Wiederherstellungscodes, gespeichert nur als Prüfwert');
pruefe(!str_contains(anfrage('/verwaltung/einstellungen')[1], $codes[0]) && str_contains($seite = anfrage('/verwaltung/einstellungen')[1], '10 übrig'), 'Codes nur einmal gezeigt');

// Anmeldung in zwei Schritten
aktion('/verwaltung', ['aktion' => 'abmelden']);
pruefe(!str_contains($seite, 'name="code"'), 'erste Seite fragt nur nach dem Passwort');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Zweiter Schritt') && str_contains($seite, 'value="zweit-app"') && !str_contains($seite, 'zweit-sms-senden') && !str_contains($seite, 'nav class="reiter"'), 'zweiter Schritt mit App');
aktion('/verwaltung', ['aktion' => 'zweit-app', 'code' => '000000']);
pruefe(str_contains($seite, 'Code aus der App stimmt nicht') && str_contains($seite, 'Zweiter Schritt'), 'falscher App-Code');
aktion('/verwaltung', ['aktion' => 'zweit-app', 'code' => Totp::code($geheim, intdiv(time(), 30) + 1)]);
pruefe(str_contains($seite, 'nav class="reiter"'), 'Anmeldung mit App-Code');

// SMS: Zugang, Nummer bestätigen, Anmeldung per SMS
$seite = anfrage('/verwaltung/einstellungen')[1];
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-zugang', 'schluessel' => 'kurz', 'absender' => '', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'nicht die richtige Form') && !isset($cfgLesen()['sms_schluessel']), 'falscher seven.io-Schlüssel');
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-zugang', 'schluessel' => str_repeat('s', 32), 'absender' => 'Praxisherz', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'SMS-Zugang gespeichert') && !str_contains($seite, str_repeat('s', 32)) && str_contains($seite, 'value="sms-nummer"'), 'SMS-Zugang gespeichert');
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-nummer', 'nummer' => '0170 1234567', 'passwort' => PASSWORT]);
$smsListe = $sms();
pruefe(count($smsListe) === 1 && $smsListe[0]['an'] === '+491701234567' && $smsListe[0]['von'] === 'Praxisherz' && $smsListe[0]['schluessel'] === str_repeat('s', 32) && $smsCode() !== ''
    && str_contains($seite, '+49 … 67') && str_contains($seite, 'value="sms-bestaetigen"') && !isset($cfgLesen()['sms_nummer']), 'Bestätigungscode verschickt');
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-bestaetigen', 'code' => $smsCode() === '000000' ? '111111' : '000000']);
pruefe(str_contains($seite, 'Code aus der SMS stimmt nicht') && !isset($cfgLesen()['sms_nummer']), 'falscher SMS-Code');
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-bestaetigen', 'code' => $smsCode()]);
pruefe(str_contains($seite, 'bestätigt') && ($cfgLesen()['sms_nummer'] ?? '') === '+491701234567' && count($cfgLesen()['wiederherstellung']) === 10 && !str_contains($seite, '<ol class="codes">'),
    'Nummer bestätigt, Codes bleiben');
aktion('/verwaltung', ['aktion' => 'abmelden']);
aktion('/verwaltung', ['aktion' => 'zweit-sms-senden']);
pruefe(count($sms()) === 1 && str_contains($seite, 'erneut mit dem Passwort'), 'ohne Passwort keine SMS');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'value="zweit-app"') && str_contains($seite, 'Code per SMS an +49 … 67 schicken'), 'zweiter Schritt mit App und SMS');
aktion('/verwaltung', ['aktion' => 'zweit-sms-senden']);
$smsListe = $sms();
pruefe(count($smsListe) === 2 && str_contains($smsListe[1]['text'], 'Anmeldecode') && str_contains($seite, 'value="zweit-sms"'), 'Anmeldecode per SMS');
aktion('/verwaltung', ['aktion' => 'zweit-sms', 'code' => $smsCode()]);
pruefe(str_contains($seite, 'nav class="reiter"'), 'Anmeldung mit SMS-Code');

// Wiederherstellungscode: ersetzt den zweiten Schritt einmal
aktion('/verwaltung', ['aktion' => 'abmelden']);
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
aktion('/verwaltung', ['aktion' => 'zweit-code', 'code' => 'AAAA-AAAA']);
pruefe(str_contains($seite, 'Wiederherstellungscode stimmt nicht') && !str_contains($seite, 'nav class="reiter"'), 'falscher Wiederherstellungscode');
aktion('/verwaltung', ['aktion' => 'zweit-code', 'code' => strtolower(str_replace('-', ' ', $codes[0]))]);
pruefe(str_contains($seite, 'nav class="reiter"') && str_contains($seite, 'noch 9 übrig') && count($cfgLesen()['wiederherstellung']) === 9, 'Anmeldung mit Wiederherstellungscode');
pruefe(str_contains(anfrage('/verwaltung/protokoll')[1], 'Wiederherstellungscode'), 'Protokoll nennt die Anmeldung mit Code');
aktion('/verwaltung', ['aktion' => 'abmelden']);
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
aktion('/verwaltung', ['aktion' => 'zweit-code', 'code' => $codes[0]]);
pruefe(str_contains($seite, 'Wiederherstellungscode stimmt nicht'), 'derselbe Wiederherstellungscode gilt nur einmal');
aktion('/verwaltung', ['aktion' => 'zweit-abbrechen']);
pruefe(!str_contains($seite, 'Zweiter Schritt') && str_contains($seite, 'name="passwort"'), 'zweiter Schritt abgebrochen');
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
aktion('/verwaltung', ['aktion' => 'zweit-code', 'code' => $codes[1]]);
pruefe(str_contains($seite, 'nav class="reiter"'), 'zweiter Wiederherstellungscode');

// Neue Codes, Wege ausschalten; ohne zweiten Faktor gibt es keine Codes mehr
$seite = anfrage('/verwaltung/einstellungen')[1];
aktion('/verwaltung/einstellungen', ['aktion' => 'codes-neu', 'passwort' => PASSWORT]);
preg_match_all('/<li><code>([A-Z2-9]{4}-[A-Z2-9]{4})<\/code><\/li>/', $seite, $m);
pruefe(count($m[1]) === 10 && !in_array($codes[2], $m[1], true) && count($cfgLesen()['wiederherstellung']) === 10, 'neue Wiederherstellungscodes');
aktion('/verwaltung/einstellungen', ['aktion' => 'totp-aus', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Authenticator-App entfernt.') && !isset($cfgLesen()['totp']) && isset($cfgLesen()['wiederherstellung']), 'App entfernt, SMS bleibt');
aktion('/verwaltung/einstellungen', ['aktion' => 'sms-aus', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'nur noch das Passwort') && !isset($cfgLesen()['sms_nummer']) && !isset($cfgLesen()['wiederherstellung']), 'SMS aus, Codes entfernt');
$alles = anfrage('/verwaltung/einstellungen')[1] . anfrage('/verwaltung/protokoll')[1];
pruefe(!str_contains($alles, str_repeat('s', 32)) && !str_contains($alles, '1701234567'), 'Schlüssel und volle Handynummer nirgends sichtbar');
aktion('/verwaltung', ['aktion' => 'abmelden']);
aktion('/verwaltung', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'nav class="reiter"'), 'ohne zweiten Faktor nur Passwort');

echo $fehler === 0 ? "Lizenzserver (Verwaltung): alle Tests grün\n" : "Lizenzserver (Verwaltung): $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
