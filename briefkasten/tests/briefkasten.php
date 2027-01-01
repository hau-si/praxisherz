<?php
declare(strict_types=1);
// Tests des Briefkastens ohne Webspace:  php briefkasten/tests/briefkasten.php
// Der ganze Weg mit dem Modul (Einladung, Verschlüsselung im Browser, Abholen) steht in modules/fragebogen/tests/fragebogen.php.
namespace Praxisherz\Briefkasten;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../src/Briefkasten.php';
require __DIR__ . '/../src/Einrichtung.php';

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/briefkasten-test-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
$server = null;
register_shutdown_function(static function () use ($dir, &$server) { if (is_resource($server)) { proc_terminate($server); proc_close($server); } exec('rm -r ' . escapeshellarg($dir)); });

// ---- Klasse direkt -----------------------------------------------------------------------------------------------------
$config = ['geheim' => str_repeat('1', 64), 'ticket' => str_repeat('2', 64), 'salz' => str_repeat('3', 32)];
$bk = new Briefkasten("$dir/daten/t.sqlite", $config);
check((fileperms("$dir/daten/t.sqlite") & 0777) === 0600, 'Datenbank nur für den Eigentümer');
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$spki = base64_encode((string)base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', openssl_pkey_get_details($key)['key'])));
$jetzt = time();
$einl = static fn(string $id, int $ablauf, string $sms = '') => ['id' => $id, 'ablauf' => $ablauf, 'schluessel' => $spki, 'sms' => $sms, 'inhalt' => ['praxis' => 'Praxis Beispiel', 'titel' => 'Test', 'bogen' => ['bausteine' => []]]];
$a = str_repeat('A', 22);
$b = str_repeat('B', 22);
foreach ([[['id' => 'kurz'] + $einl($a, $jetzt + 99)], [$einl($a, $jetzt - 1)], [$einl($a, $jetzt + 200 * 86400)], [['schluessel' => 'xyz'] + $einl($a, $jetzt + 99)], [$einl($a, $jetzt + 99, 'klartext')]] as $falsch) {
    try { $bk->abgleich(['neu' => $falsch], $jetzt); check(false, 'ungültige Einladung angenommen: ' . json_encode($falsch)); } catch (Fehler) {}
}
$r = $bk->abgleich(['neu' => [$einl($a, $jetzt + 100), $einl($b, $jetzt + 100, password_hash('123456', PASSWORD_BCRYPT))]], $jetzt);
check($r['offen'] === [$a, $b] && $r['antworten'] === [], 'zwei Einladungen offen');
$hyb = base64_encode('PHQ1' . random_bytes(1216));
check(Briefkasten::schluesselPruefen($hyb) === $hyb, 'Hybridschlüssel (PHQ1, 1220 Byte) angenommen');
foreach ([base64_encode('PHQ1' . random_bytes(1215)), base64_encode('XXXX' . random_bytes(1216))] as $falsch) {
    try { Briefkasten::schluesselPruefen($falsch); check(false, 'falscher Hybridschlüssel angenommen'); } catch (Fehler) {}
}
[$code, $j] = $bk->oeffnen($a, '', $jetzt);
check($code === 200 && $j['titel'] === 'Test' && $j['bits'] === Briefkasten::BITS && str_contains($j['ticket'], ".$a."), 'öffnen ohne Code');
// Verschlüsselter Fragebogen: gespeichert und ausgeliefert wird nur das Paket, was sonst mitkäme, fällt weg
$um = static fn(array $p = [], array $mehr = []) => ['id' => str_repeat('U', 22), 'ablauf' => $jetzt + 100, 'sms' => '', 'inhalt' => ['praxis' => 'Praxis Beispiel', 'paket' => $p + ['v' => 2, 'kopf' => ['iv' => base64_encode(str_repeat('k', 12)), 'ct' => base64_encode(str_repeat('o', 40))], 'iv' => base64_encode(str_repeat('i', 12)), 'ct' => base64_encode(str_repeat('c', 40))]] + $mehr];
foreach ([['v' => 1], ['kopf' => null], ['kopf' => ['iv' => 'x', 'ct' => 'x']], ['kopf' => ['iv' => base64_encode(str_repeat('k', 12)), 'ct' => base64_encode(random_bytes(9000))]], ['iv' => base64_encode('kurz')], ['ct' => ''], ['ct' => '***'], ['ct' => base64_encode(random_bytes(700000))]] as $falsch) {
    try { $bk->abgleich(['neu' => [$um($falsch)]], $jetzt); check(false, 'ungültiges Paket angenommen'); } catch (Fehler) {}
}
$r = $bk->abgleich(['neu' => [$um(['mehr' => 'x'], ['titel' => 'Geheimer Titel', 'bogen' => ['bausteine' => []]]) + ['schluessel' => $spki]]], $jetzt);
check($r['umschlag'] === true && in_array(str_repeat('U', 22), $r['offen'], true), 'Briefkasten meldet, dass er verschlüsselte Fragebögen annimmt');
[$code, $j] = $bk->oeffnen(str_repeat('U', 22), '', $jetzt);
check($code === 200 && $j['praxis'] === 'Praxis Beispiel' && array_keys($j['paket']) === ['v', 'kopf', 'iv', 'ct'] && $j['bewertung'] === false && array_diff(array_keys($j), ['praxis', 'paket', 'bewertung', 'ablauf', 'ticket', 'bits']) === [], 'nur das Paket: ' . json_encode(array_keys($j)));
$bk->abgleich(['weg' => [str_repeat('U', 22)]], $jetzt);
[$code, $j] = $bk->oeffnen($b, '', $jetzt);
check($code === 403 && $j['sms'] === true && !isset($j['bogen']), 'Code verlangt');
for ($i = 0; $i < 4; $i++) $bk->oeffnen($b, '000000', $jetzt);
[$code, $j] = $bk->oeffnen($b, '000001', $jetzt);
check($code === 423, 'nach fünf falschen Codes gesperrt');
[$code] = $bk->oeffnen($b, '123456', $jetzt);
check($code === 423, 'auch der richtige Code hilft dann nicht mehr');
// Viele Anfragen gleichzeitig teilen sich die fünf Versuche; der richtige Code zählt nicht als Fehlversuch
$c = str_repeat('D', 22);
$bk->abgleich(['neu' => [$einl($c, $jetzt + 100, password_hash('123456', PASSWORD_BCRYPT, ['cost' => 8]))]], $jetzt);
for ($i = 0; $i < 7; $i++) { [$code] = $bk->oeffnen($c, '123456', $jetzt); check($code === 200, 'richtiger Code beliebig oft'); }
$roh = 'require $argv[1]; $c = str_repeat("D", 22); $k = json_decode($argv[3], true); for ($i = 0; $i < 3; $i++) { [$h, $j] = (new Praxisherz\\Briefkasten\\Briefkasten($argv[2], $k))->oeffnen($c, "00000$i", (int)$argv[4]); echo isset($j["sms"]) ? "g" : "-"; }';
$laeufe = []; $aus = '';
for ($i = 0; $i < 6; $i++) { $laeufe[$i] = proc_open([PHP_BINARY, '-r', $roh, dirname(__DIR__) . '/src/Briefkasten.php', "$dir/daten/t.sqlite", json_encode($config), (string)$jetzt], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohre[$i]); }
foreach ($laeufe as $i => $p) { $aus .= stream_get_contents($rohre[$i][1]); proc_close($p); }
check(strlen($aus) === 18 && substr_count($aus, 'g') === Briefkasten::SMS_VERSUCHE, 'gleichzeitige Anfragen unterlaufen die Grenze: ' . $aus);
[$code] = $bk->oeffnen(str_repeat('C', 22), '', $jetzt);
check($code === 404, 'unbekannt');
[$code] = $bk->oeffnen($a, '', $jetzt + 101);
check($code === 404, 'abgelaufen');
$bk->aufraeumen($jetzt + 101);
check($bk->abgleich([], $jetzt + 101)['offen'] === [], 'abgelaufene gelöscht');
// Datenschutz und Impressum: nur https, ohne Schlüssel im Abgleich bleibt der Stand
check($bk->rechtliches() === ['datenschutz' => '', 'impressum' => ''], 'ohne Links leer');
$bk->abgleich(['rechtliches' => ['datenschutz' => 'https://praxis.example.org/datenschutz/', 'impressum' => 'https://praxis.example.org/impressum/']], $jetzt);
$bk->abgleich([], $jetzt);
check($bk->rechtliches() === ['datenschutz' => 'https://praxis.example.org/datenschutz/', 'impressum' => 'https://praxis.example.org/impressum/'], 'Links gespeichert und behalten');
foreach (['http://praxis.example.org/x', 'javascript:alert(1)', 'https://a@praxis.example.org/', 'https://praxis.example.org/"x', str_repeat('https://a.example.org/', 20)] as $falsch) {
    try { $bk->abgleich(['rechtliches' => ['datenschutz' => $falsch]], $jetzt); check(false, 'ungültiger Link angenommen: ' . $falsch); } catch (Fehler) {}
}
check($bk->rechtliches()['impressum'] === 'https://praxis.example.org/impressum/', 'abgelehnter Abgleich ändert nichts');
$bk->abgleich(['rechtliches' => []], $jetzt);
check($bk->rechtliches() === ['datenschutz' => '', 'impressum' => ''], 'Links entfernen');
// Feste Links: Liste ersetzt den Bestand nur, wenn sie mitkommt; Ticket einmal, Grenze je Anschluss, Quittung löscht
$fl = ['id' => str_repeat('F', 22), 'name' => 'reise-1', 'stand' => str_repeat('a', 16), 'schluessel' => $spki, 'inhalt' => ['praxis' => 'Praxis Beispiel', 'titel' => 'Reise', 'bogen' => ['bausteine' => [['id' => 'x', 'typ' => 'text', 'frage' => 'X']]]]];
foreach ([['name' => 'Groß'], ['name' => '../x'], ['id' => 'kurz'], ['stand' => 'x'], ['schluessel' => 'xyz']] as $falsch) {
    try { $r = $bk->abgleich(['feste' => [$falsch + $fl]], $jetzt); check((array)$r['feste'] === [], 'ungültiger fester Link: ' . json_encode($falsch)); } catch (Fehler) {}
}
check((array)$bk->abgleich(['feste' => [$fl]], $jetzt)['feste'] === [$fl['id'] => $fl['stand']] && (array)$bk->abgleich([], $jetzt)['feste'] === [$fl['id'] => $fl['stand']], 'fester Link gespeichert und behalten');
[$code, $j] = $bk->festerOeffnen('reise-1', $jetzt);
check($code === 200 && $j['id'] === $fl['id'] && $j['titel'] === 'Reise' && $bk->festerOeffnen('gibtsnicht', $jetzt)[0] === 404, 'fester Link öffnet');
$fPaket = ['v' => 1, 'epk' => base64_encode(random_bytes(65)), 'iv' => base64_encode(random_bytes(12)), 'ct' => base64_encode(random_bytes(40))];
$fSende = static function (int $zeit, string $anschluss) use ($bk, $fPaket, $jetzt): array {
    [, $j] = $bk->festerOeffnen('reise-1', $jetzt);
    $n = 0; while (!Briefkasten::powOk($j['ticket'], (string)$n, Briefkasten::BITS)) $n++;
    $d = ['ticket' => $j['ticket'], 'zahl' => (string)$n, 'webseite' => '', 'paket' => $fPaket];
    return [$bk->festerSenden('reise-1', $d, $anschluss, $jetzt + $zeit), $d];
};
check($fSende(1, 'a')[0][0] === 400, 'zu schnell');
[$ant, $fd] = $fSende(20, 'a');
check($ant[0] === 200 && $bk->festerSenden('reise-1', $fd, 'a', $jetzt + 21)[0] === 200 && count($bk->abgleich([], $jetzt + 21)['feste_antworten']) === 1, 'doppelt gesendet: nur einmal angenommen ' . json_encode([$ant, $bk->festerSenden('reise-1', $fd, 'a', $jetzt + 21)]));
for ($i = 0, $codes = []; $i < Briefkasten::FESTE_STUNDE; $i++) $codes[] = $fSende(30, 'a')[0][0];
check(end($codes) === 429 && $fSende(30, 'b')[0][0] === 200, 'Grenze je Anschluss: ' . implode(' ', $codes));
$r = $bk->abgleich([], $jetzt + 40);
check(count($r['feste_antworten']) === 20 && $r['feste_mehr'] === true && $r['feste_antworten'][0]['link'] === $fl['id'], 'je Runde höchstens 20');
$r = $bk->abgleich(['feste_quittung' => array_column($r['feste_antworten'], 'kennung')], $jetzt + 41);
check(count($r['feste_antworten']) === 1 && $r['feste_mehr'] === false, 'Quittung löscht: ' . count($r['feste_antworten']));
$bk->abgleich(['feste' => []], $jetzt + 42);
check($bk->festerOeffnen('reise-1', $jetzt + 42)[0] === 404, 'Link entfernt');
$bk->aufraeumen($jetzt + 31 * 86400 + 60);
check($bk->abgleich([], $jetzt + 31 * 86400 + 61)['feste_antworten'] === [], 'nicht abgeholt: nach 30 Tagen gelöscht');
check(Briefkasten::powOk('t', '0', 0) && !Briefkasten::powOk('t', 'x', 1), 'Rechenaufgabe');
check(!$bk->erlaubt('n', 0, 10, $jetzt) && $bk->erlaubt('n', 1, 10, $jetzt), 'Bremse');
check(strlen($bk->anschluss('192.0.2.10')) === 20 && $bk->anschluss('192.0.2.10') !== $bk->anschluss('192.0.2.11'), 'Anschluss nur als Prüfwert');
check($bk->anschluss('2001:db8:1:2::1') === $bk->anschluss('2001:db8:1:2:ffff::9') && $bk->anschluss('2001:db8:1:2::1') !== $bk->anschluss('2001:db8:1:3::1')
    && $bk->anschluss('::ffff:192.0.2.10') === $bk->anschluss('192.0.2.10') && $bk->anschluss('::ffff:192.0.2.10') !== $bk->anschluss('::ffff:192.0.2.11'), 'IPv6: ein /64 ist ein Anschluss');
check($bk->zaehlen('z', 2, 60, $jetzt) && $bk->zaehlen('z', 2, 60, $jetzt) && !$bk->zaehlen('z', 2, 60, $jetzt) && $bk->zaehlen('z', 2, 60, $jetzt + 61) && $bk->zaehlen('y', 1, 60, $jetzt), 'prüfen und zählen in einem');

// ---- Über den Webserver ----------------------------------------------------------------------------------------------------
// Testserver auf einem freien Port: belegte Ports (Server endet sofort) oder fremde Dienste werden übersprungen; bis 15 s Anlauf (langsame CI).
$server = null;
for ($versuch = 0; $versuch < 5 && !$server; $versuch++) {
    $port = random_int(20000, 45000);
    if (@fsockopen('127.0.0.1', $port)) continue;   // schon belegt
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", dirname(__DIR__) . '/public/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr, dirname(__DIR__) . '/public',
        ['BRIEFKASTEN_DATEN' => "$dir/daten", 'BRIEFKASTEN_TEST' => '1', 'PATH' => '/usr/bin:/bin']);
    for ($i = 0; $i < 150; $i++) {
        if (!proc_get_status($p)['running']) break;
        if (@fsockopen('127.0.0.1', $port)) { $server = $p; break; }
        usleep(100000);
    }
    if (!$server) { proc_terminate($p); proc_close($p); }
}
check($server !== null, 'Testserver startet nicht');
function holen(int $port, string $pfad, ?array $post = null, bool $json = true): array {
    $c = curl_init("http://127.0.0.1:$port$pfad");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true] + ($post !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json ? json_encode($post) : http_build_query($post),
        CURLOPT_HTTPHEADER => [$json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded']] : []));
    $roh = (string)curl_exec($c);
    $n = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), substr($roh, 0, $n), substr($roh, $n)];
}
[$code, , $body] = holen($port, '/');
check($code === 503 && str_contains($body, 'noch nicht eingerichtet'), 'ohne Einrichtung: ' . $code . ' ' . mb_substr($body, 0, 200));
[$code] = holen($port, '/einrichten');
check($code === 404, '/einrichten nur mit Datei');
file_put_contents("$dir/daten/einrichtung.txt", "\xEF\xBB\xBFgeheimer-code-123\n");
[$code, , $body] = holen($port, '/einrichten', ['code' => 'falsch'], false);
check($code === 200 && str_contains($body, 'stimmt nicht (Versuch 1 von 10)'), 'falscher Einrichtungscode');
[$code, , $body] = holen($port, '/einrichten', ['code' => 'geheimer-code-123'], false);
check($code === 200 && preg_match('#<pre class="schluessel">([0-9a-f]{64})</pre>#', $body, $m) === 1 && !is_file("$dir/daten/einrichtung.txt"), 'eingerichtet, Schlüssel einmal angezeigt');
$cfg = require "$dir/daten/config.php";
check($cfg['geheim'] === $m[1] && (fileperms("$dir/daten/config.php") & 0777) === 0600, 'Einstellungen geschützt');
[$code, $kopf, $body] = holen($port, '/');
check($code === 200 && str_contains($body, 'Praxisherz-Briefkasten ' . trim((string)file_get_contents(dirname(__DIR__) . '/VERSION'))) && str_contains($kopf, 'Content-Security-Policy'), 'Startseite mit Fassung');
[$code, $kopf, $body] = holen($port, '/f/' . str_repeat('D', 22));
check($code === 200 && str_contains($kopf, "script-src 'self'") && str_contains($kopf, 'no-referrer') && str_contains($body, 'formular.js') && is_int(strpos($body, 'pq.js')) && strpos($body, 'pq.js') < strpos($body, 'formular.js'), 'Formularseite mit strenger CSP, pq.js vor formular.js');
(new Briefkasten(Briefkasten::datei("$dir/daten", $cfg), $cfg))->abgleich(['rechtliches' => ['datenschutz' => 'https://praxis.example.org/datenschutz/', 'impressum' => 'https://praxis.example.org/impressum/']], time());
foreach (['/', '/f/' . str_repeat('D', 22), '/b'] as $seite) {
    [$code, , $body] = holen($port, $seite);
    check($code === 200 && str_contains($body, '<footer class="rechtliches" data-tablet-text=') && str_contains($body, 'href="https://praxis.example.org/datenschutz/"')
        && str_contains($body, 'href="https://praxis.example.org/impressum/"'), 'Datenschutz und Impressum auf ' . $seite);
}
[$code, , $body] = holen($port, '/t/' . str_repeat('D', 22));
check($code === 200 && str_contains($body, 'an der Anmeldung') && !str_contains($body, 'praxis.example.org'), 'Tablet ohne Links');
[$code] = holen($port, '/f/kurz');
check($code === 404, 'ungültige Kennung');
[$code] = holen($port, '/f/' . str_repeat('D', 22) . '/oeffnen', ['code' => ''], false);
check($code === 415, 'nur JSON');
[$code] = holen($port, '/v1/abgleich', ['zeit' => time()]);
check($code === 403, 'Abgleich ohne Unterschrift');
check(is_file(dirname(__DIR__) . '/daten/.htaccess') && is_file(dirname(__DIR__) . '/src/.htaccess') && str_contains((string)file_get_contents(dirname(__DIR__) . '/daten/.gitignore'), '*'), 'daten und src gesperrt');

// ---- „Stimmen Ihre Daten?“ (Seite /d/<Kennung> am Tablet) ----------------------------------------------------------------
[$code, $kopf, $body] = holen($port, '/d/' . str_repeat('D', 22));
check($code === 200 && preg_match_all('#/([a-z]+\.(?:js|css))#', $body, $m) && array_values(array_unique($m[1])) === ['formular.css', 'daten.css', 'pq.js', 'formular.js', 'daten.js'] && !preg_match('/<script(?![^>]*\ssrc=)/', $body), 'Seite mit eigenen Dateien, ohne eingebettetes Skript: ' . json_encode($m[1] ?? null));
check(holen($port, '/d/kurz')[0] === 404, 'falsche Kennung');
check(!preg_match('/font(-size)?:[^;}]*\d+px/', (string)file_get_contents(dirname(__DIR__) . '/public/daten.css')), 'auch dort hängen die Schriftgrößen an rem');
$db3 = new Briefkasten("$dir/daten/d.sqlite", $config);
$dn = $einl($a, $jetzt + 3600); $dn['inhalt']['bogen'] = ['daten' => true];
$r = $db3->abgleich(['neu' => [$dn, $einl($b, $jetzt + 3600)]], $jetzt);
check($r['daten'] === true, 'meldet dem Praxisserver, dass er die Seite kann');
foreach ([[$a, 1, true], [$a, 2, false], [$b, 2, true]] as [$id, $nach, $langsamer]) {
    [, $j] = $db3->senden($id, ['ticket' => $db3->ticket($id, $jetzt), 'zahl' => 'x'], $jetzt + $nach);
    check(str_contains($j['fehler'], 'langsamer') === $langsamer, "kürzere Wartezeit nur bei „Stimmen Ihre Daten?“ ($nach s): " . $j['fehler']);
}
// Von der Praxis zurückgezogen: Die offene Seite erfährt es beim Nachfragen und beim Absenden, nie als „langsamer“
$tz = str_repeat('Z', 43); $tid = str_repeat('T', 22);
$db3->abgleich(['tablets' => [['id' => $tid, 'pruef' => hash('sha256', $tz), 'name' => 'Wartezimmer']]], $jetzt);
[$code, $j] = $db3->tabletAbholen($tid, ['token' => $tz, 'laeuft' => $a], $jetzt);
check($code === 200 && $j['gilt'] === true && !array_key_exists('gilt', $db3->tabletAbholen($tid, ['token' => $tz], $jetzt)[1]), 'Seite gilt noch: ' . json_encode($j));
$db3->abgleich(['weg' => [$a]], $jetzt);
check($db3->tabletAbholen($tid, ['token' => $tz, 'laeuft' => $a], $jetzt)[1]['gilt'] === false, 'zurückgezogen');
[$code, $j] = $db3->senden($a, ['ticket' => $db3->ticket($a, $jetzt), 'zahl' => 'x'], $jetzt + 1);
check($code === 404 && !str_contains($j['fehler'], 'langsamer'), 'Absenden nach dem Zurückziehen: ' . $j['fehler']);

// ---- Erinnerungen abbestellen (/a/<Kennung>) ------------------------------------------------------------------------------
$ak = str_repeat('K', 22);
$db4 = new Briefkasten("$dir/daten/e.sqlite", $config);
check($db4->abgleich([], $jetzt)['abbestellt'] === [], 'Feld gehört zur Antwort (daran erkennt der Praxisserver die Fähigkeit)');
check($db4->abbestellen($ak, 'weg', 'x', $jetzt) === [200, ['ok' => true]] && $db4->abbestellen('kurz', 'weg', 'x', $jetzt)[0] === 404 && $db4->abbestellen($ak, 'quatsch', 'x', $jetzt)[0] === 404, 'abbestellt');
check($db4->abgleich([], $jetzt)['abbestellt'] === [['id' => $ak, 'stand' => 'weg', 'zeit' => $jetzt]], 'liegt bis zur Quittung');
$db4->abbestellen($ak, 'doch', 'x', $jetzt + 5);
check(array_column($db4->abgleich(['abbestellt_quittung' => [[$ak, 'weg']]], $jetzt + 6)['abbestellt'], 'stand') === ['doch'], '„War ein Versehen“ geht bei der Quittung nicht verloren');
check($db4->abgleich(['abbestellt_quittung' => [[$ak, 'doch'], 'quatsch', [1]]], $jetzt + 7)['abbestellt'] === [], 'quittiert');
for ($i = 0, $c = 200; $i < 50 && $c === 200; $i++) [$c] = $db4->abbestellen(sprintf('%022d', $i), 'weg', 'viel', $jetzt);
check($c === 429, 'Bremse je Anschluss');
[$code, , $body] = holen($port, '/a/' . $ak);
check($code === 200 && str_contains($body, 'abmelden.js') && !str_contains((string)file_get_contents(dirname(__DIR__) . '/public/abmelden.js'), 'innerHTML'), 'Seite');
check(holen($port, '/a/' . $ak . '/weg')[0] === 405 && holen($port, '/a/kurz')[0] === 404, 'Öffnen allein bestellt nichts ab');
$ein = static function (string $koerper) use ($port, $ak): int {
    $c = curl_init("http://127.0.0.1:$port/a/$ak"); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '']); curl_exec($c); return (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
};
check($ein('List-Unsubscribe=One-Click') === 200 && $ein('x=1') === 400, 'Knopf „Abbestellen“ im Mailprogramm');

// ---- Grenzen, Fristen und Geräte ------------------------------------------------------------------------------------------
check($bk->weite('192.0.2.7') === [] && $bk->weite('::ffff:192.0.2.7') === [], 'IPv4: nur die Adresse selbst');
$w1 = $bk->weite('2001:db8:1:100::1'); $w2 = $bk->weite('2001:db8:1:1ff::1'); $w3 = $bk->weite('2001:db8:1:200::1');
check($w1 === $w2 && $w1[0][0] !== $w3[0][0] && $w1[1] === $w3[1] && $bk->anschluss('2001:db8:1:100::1') !== $bk->anschluss('2001:db8:1:1ff::1'), 'IPv6: zusätzlich je /56 und /48');
$ga = new Briefkasten("$dir/daten/g.sqlite", $config);
$ga->abgleich(['tablets' => [['id' => $tid, 'pruef' => hash('sha256', $tz), 'name' => 'Wartezimmer']], 'umfrage' => ['schluessel' => $spki, 'inhalt' => ['praxis' => 'P', 'fragen' => [['id' => 'gesamt', 'typ' => 'gesichter', 'text' => 'Wie war es?']]]]], $jetzt);
$gSende = static function (string $ip, int $zeit) use ($ga, $fPaket): int {
    [, $o] = $ga->bewertungOeffnen($zeit);
    for ($n = 0; !Briefkasten::powOk($o['ticket'], (string)$n, Briefkasten::BITS); $n++);
    return $ga->bewertungSenden(['ticket' => $o['ticket'], 'zahl' => (string)$n, 'webseite' => '', 'paket' => $fPaket], $ga->anschluss($ip), $zeit + 20, $ga->weite($ip))[0];
};
$codes = [];
for ($i = 0; $i < 41; $i++) $codes[] = $gSende(sprintf('2001:db8:1:1%02x::1', $i), $jetzt);
check(count(array_keys($codes, 200, true)) === 40 && end($codes) === 429 && $gSende('2001:db8:1:200::1', $jetzt) === 200 && $gSende('192.0.2.7', $jetzt) === 200, 'viele Netze eines Anschlusses teilen sich eine Grenze: ' . implode(' ', $codes));
// Gleichzeitig vom selben Anschluss: Prüfen und Zählen sind ein Schritt
$roh = 'require $argv[1]; $m = new ReflectionMethod("Praxisherz\\Briefkasten\\Briefkasten", "plaetze"); $o = new Praxisherz\\Briefkasten\\Briefkasten($argv[2], json_decode($argv[3], true)); for ($i = 0; $i < 5; $i++) echo $m->invoke($o, [["gleich", 7, 99]], (int)$argv[4]) ? "j" : "n";';
$laeufe = $rohre = []; $aus = '';
for ($i = 0; $i < 6; $i++) $laeufe[$i] = proc_open([PHP_BINARY, '-r', $roh, dirname(__DIR__) . '/src/Briefkasten.php', "$dir/daten/g.sqlite", json_encode($config), (string)$jetzt], [1 => ['pipe', 'w']], $rohre[$i]);
foreach ($laeufe as $i => $p) { $aus .= stream_get_contents($rohre[$i][1]); proc_close($p); }
check(strlen($aus) === 30 && substr_count($aus, 'j') === 7, 'gleichzeitig: genau so viele wie erlaubt: ' . $aus);
// Ohne Abgleich gelten die Löschfristen weiter; nach zwei Wochen nimmt er nichts Neues mehr an
$gdb = new \PDO("sqlite:$dir/daten/g.sqlite");
$ga->pflege($jetzt);
$spaet = $jetzt + Briefkasten::RUHT_NACH + 60;
check(!$ga->ruht($jetzt + 86400) && $ga->bewertungOeffnen($jetzt + 86400)[0] === 200 && $ga->ruht($spaet) && $ga->bewertungOeffnen($spaet)[0] === 404, 'ruht ohne Abgleich');
$ga->pflege($spaet);
check((int)$gdb->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn() === 42, 'vor der Frist bleibt alles');
$ga->pflege($jetzt + Briefkasten::AUFBEWAHREN + 3 * 86400);
check((int)$gdb->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn() === 0, 'nach der Frist gelöscht, auch ohne Abgleich');
$ga->abgleich([], $spaet);
check(!$ga->ruht($spaet) && $ga->bewertungOeffnen($spaet)[0] === 200, 'nach dem nächsten Abgleich geht es weiter');
// Zwei Geräte mit demselben Koppel-Code: nacheinander ist normal, nebeneinander fällt es auf
$g1 = str_repeat('g', 22); $g2 = str_repeat('h', 22);
$holt = static fn(string $g, int $zeit) => $ga->tabletAbholen($tid, ['token' => $tz] + ($g !== '' ? ['geraet' => $g] : []), $zeit)[0];
$geraete = static fn(int $zeit): int => $ga->abgleich([], $zeit)['tablets'][0]['geraete'];
for ($i = 0; $i < 200; $i += 25) check($holt($g1, $spaet + $i) === 200, 'Tablet');
for ($i = 200; $i < 600; $i += 25) $holt($g2, $spaet + $i);
check($geraete($spaet + 600) === 1, 'erst im Browser, dann vom Home-Bildschirm: ein Gerät');
for ($i = 600; $i < 900; $i += 25) { $holt($g1, $spaet + $i); $holt($g2, $spaet + $i); }
check($geraete($spaet + 900) === 2, 'zwei nebeneinander');
check(!str_contains((string)json_encode($gdb->query('SELECT * FROM tablet_geraete')->fetchAll()), $g1), 'nur ein Prüfwert der Kennung');
check($geraete($spaet + 900 + Briefkasten::GERAETE_TAGE + 60) === 1, 'nach einer Woche vergessen');
for ($i = 0; $i < 300; $i += 25) { $holt('', $spaet + $i); $holt($g2, $spaet + $i); }
check($geraete($spaet + 300) === 2, 'ohne Kennung zählt es als eigenes Gerät');
$ga->abgleich(['tablets' => [['id' => $tid, 'pruef' => hash('sha256', $tn = str_repeat('n', 43)), 'name' => 'Wartezimmer']]], $spaet + 300);
check($geraete($spaet + 300) === 1 && $holt($g1, $spaet + 301) === 403, 'neu gekoppelt: nur noch das neue Gerät');
// Wer sich jedes Mal anders nennt, fällt neben dem Tablet ebenso auf und verdrängt es nicht aus der Merkliste
$neu = static fn(string $g, int $zeit) => $ga->tabletAbholen($tid, ['token' => $tn, 'geraet' => $g], $zeit)[0];
for ($i = 0; $i < 300; $i += 25) check($neu($g1, $spaet + 400 + $i) === 200, 'neu gekoppeltes Tablet');
check($geraete($spaet + 700) === 1, 'allein: ein Gerät');
for ($i = 0; $i < 60; $i++) $neu(str_pad((string)$i, 22, 'k', STR_PAD_LEFT), $spaet + 700 + $i);
$neu($g1, $spaet + 765);
check($geraete($spaet + 765) === 2, 'wechselnde Kennungen neben dem Tablet fallen auf');
// Einrichten: falscher Dokumentstamm, Fehlversuche
check(Einrichtung::falscherOrdner('/public') && Einrichtung::falscherOrdner('/briefkasten/public/index.php') && !Einrichtung::falscherOrdner('') && !Einrichtung::falscherOrdner('/index.php') && !Einrichtung::falscherOrdner('/publicum'), 'Adresse über „public“');
mkdir("$dir/ein");
file_put_contents("$dir/ein/" . Einrichtung::DATEI, 'Erfundener-Code-1');
$pr = new \ReflectionMethod(Einrichtung::class, 'codePruefen');
$eo = new Einrichtung("$dir/ein");
$meld = '';
for ($i = 0; $i < 9; $i++) { try { $pr->invoke($eo, 'falsch'); check(false, 'falscher Code'); } catch (Fehler $x) { $meld = $x->getMessage(); } }
check(str_contains($meld, 'Versuch 9 von 10') && !str_contains($meld, 'Zeichen'), $meld);
$pr->invoke($eo, 'Erfundener-Code-1');
try { $pr->invoke($eo, 'falsch'); check(false, 'zehnter'); } catch (Fehler $x) { check(str_contains($x->getMessage(), 'gelöscht') && $eo->code() === null, 'nach zehn falschen ist die Datei weg'); }

// ---- Dokumente zu einer Einladung (/f/<id>/datei) ---------------------------------------------------------------------------
$dk = new Briefkasten("$dir/daten/k.sqlite", $config);
check($dk->abgleich(['neu' => [$einl($a, $jetzt + 7 * 86400), $einl($b, $jetzt + 7 * 86400)]], $jetzt)['dokumente'] === true, 'meldet dem Praxisserver, dass er Dokumente annimmt');
$datei = str_repeat('d', 22);
$teil = random_bytes(65536 + 28);
$lege = static fn(string $id, string $datei, string $nr, string $roh, int $nach = 0, ?string $ticket = null): array => $dk->dateiAnnehmen($id, $ticket ?? $dk->ticket($id, $jetzt), $datei, $nr, $roh, $jetzt + $nach);
$hole = static fn(string $id, string $datei, mixed $nr): ?string => $dk->dateiHolen(['einladung' => $id, 'datei' => $datei, 'teil' => $nr]);
$liegt = static fn(): array => array_values(array_filter(glob("$dir/daten/k-dateien/*") ?: [], 'is_file'));
check($lege($a, $datei, '0/2', $teil) === [200, ['ok' => true]] && $lege($a, $datei, '1/2', $teil)[0] === 200 && $lege($a, $datei, '0/2', $teil)[0] === 200 && count($liegt()) === 2, 'angenommen, doppelt nur einmal');
check((fileperms("$dir/daten/k-dateien") & 0777) === 0700 && (fileperms($liegt()[0]) & 0777) === 0600 && !str_contains(implode(' ', $liegt()), $datei) && !str_contains(implode(' ', $liegt()), $a), 'nur für den Eigentümer, Dateinamen sagen nichts');
foreach (['fremdes Ticket' => [$a, $datei, '0/2', $teil, 0, $dk->ticket($b, $jetzt)], 'kein Ticket' => [$a, $datei, '0/2', $teil, 0, 'x'], 'altes Ticket' => [$a, $datei, '0/2', $teil, 6 * 86400], 'andere Teilezahl' => [$a, $datei, '1/3', $teil], 'Teil zu hoch' => [$a, $datei, '2/2', $teil],
    'zu viele Teile' => [$a, $datei, '0/25', $teil], 'Kennung' => [$a, '../../../etc/passwd', '0/1', $teil], 'leer' => [$a, str_repeat('e', 22), '0/1', ''], 'zu groß' => [$a, str_repeat('e', 22), '0/1', str_repeat('x', Briefkasten::DATEI_TEIL + 1)]] as $was => $x) check($lege(...$x)[0] === 400, $was . ' abgelehnt: ' . $lege(...$x)[0]);
check($lege(str_repeat('C', 22), $datei, '0/1', $teil)[0] === 404 && $lege($a, $datei, '0/2', $teil, 8 * 86400)[0] === 404, 'unbekannte und abgelaufene Einladung');
for ($i = 1, $c = 200; $i < Briefkasten::DATEIEN_JE && $c === 200; $i++) [$c] = $lege($a, sprintf('%022d', $i), '0/1', str_repeat('x', 40));
check($c === 200 && $lege($a, str_repeat('z', 22), '0/1', $teil)[1]['grund'] === 'viel' && $lege($b, $datei, '0/1', $teil)[0] === 200, 'Grenze je Einladung');
$kdb = new \PDO("sqlite:$dir/daten/k.sqlite");
$kdb->exec('UPDATE dateien SET groesse = ' . Briefkasten::DATEIEN_BYTES . " WHERE einladung = '$b'");
check($lege($b, str_repeat('y', 22), '0/1', $teil)[1]['grund'] === 'viel', 'Umfang je Einladung');
$kdb->exec('UPDATE dateien SET groesse = ' . Briefkasten::DATEIEN_GESAMT . " WHERE einladung = '$b'");
check($lege($a, $datei, '0/2', $teil)[0] === 200 && $dk->abgleich(['neu' => [$einl($c = str_repeat('G', 22), $jetzt + 86400)]], $jetzt) && $lege($c, $datei, '0/1', $teil)[1]['grund'] === 'voll', 'Umfang insgesamt');
$kdb->exec('UPDATE dateien SET groesse = ' . strlen($teil) . " WHERE einladung = '$b'");
// Erst nach dem Absenden gibt er sie heraus, und nur genau diese
check($hole($b, $datei, 0) === null, 'vor dem Absenden nicht zu holen');
for ($n = 0, $ti = $dk->ticket($b, $jetzt); !Briefkasten::powOk($ti, (string)$n, Briefkasten::BITS); $n++);
check($dk->senden($b, ['ticket' => $ti, 'zahl' => (string)$n, 'webseite' => '', 'paket' => $fPaket], $jetzt + 20)[0] === 200 && $hole($b, $datei, 0) === $teil, 'nach dem Absenden geholt, unverändert');
check($lege($b, str_repeat('y', 22), '0/1', $teil, 30)[0] === 410, 'danach kommt nichts mehr dazu');
foreach ([[$a, $datei, 0], [$b, $datei, 1], [$b, $datei, '0'], [$b, '../' . $datei, 0], ['x', $datei, 0]] as $x) check($hole(...$x) === null, 'nichts anderes: ' . json_encode($x));
foreach ([null, 'x', [], ['einladung' => [], 'datei' => 1, 'teil' => []]] as $x) check($dk->dateiHolen($x) === null, 'Unsinn: ' . json_encode($x));
// Die Quittung der Antwort lässt die Dateien liegen, erst ihre eigene löscht sie
$dk->abgleich(['quittung' => [$b]], $jetzt + 40);
check($hole($b, $datei, 0) === $teil, 'Antwort geholt: Dokumente bleiben, bis sie auch geholt sind');
$dk->pflege($jetzt + 2 * 86400);
$dk->aufraeumen($jetzt + 2 * 86400);
check($hole($b, $datei, 0) === $teil && count($liegt()) === 1, 'nie abgesendet: nach einem Tag gelöscht, abgesendet bleibt');
$dk->abgleich(['dateien_quittung' => ['quatsch', [1], $b]], $jetzt + 50);
check($hole($b, $datei, 0) === null && $liegt() === [] && (int)$kdb->query('SELECT COUNT(*) FROM dateien')->fetchColumn() === 0, 'quittiert: Zeile und Datei weg');
$lege($a, $datei, '0/1', $teil);
$dk->abgleich(['weg' => [$a]], $jetzt + 60);
check($liegt() === [], 'zurückgezogen: auch die Dateien');
// Über den Webserver: nur als Rohdaten, Herausgabe nur unterschrieben
$web = new Briefkasten(Briefkasten::datei("$dir/daten", $cfg), $cfg);
$web->abgleich(['neu' => [$einl($a, time() + 3600)]], time());
$hoch = static function (array $kopf, string $roh, string $pfad = '') use ($port, $a): array {
    $c = curl_init("http://127.0.0.1:$port" . ($pfad ?: "/f/$a/datei")); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $roh, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $kopf]);
    $x = (string)curl_exec($c); return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $x];
};
$hk = ['X-Ticket: ' . $web->ticket($a, time()), 'X-Datei: ' . $datei, 'X-Teil: 0/1'];
check(holen($port, "/f/$a/datei")[0] === 405 && $hoch([...$hk, 'Content-Type: application/x-www-form-urlencoded'], $teil)[0] === 415 && $hoch([...$hk, 'Content-Type: application/octet-stream'], $teil)[0] === 200, 'Hochladen nur als Rohdaten');
check(holen($port, '/v1/datei')[0] === 405 && $hoch(['Content-Type: application/json'], '{"einladung":"' . $a . '","datei":"' . $datei . '","teil":0}', '/v1/datei')[0] === 403, 'Herausgabe nur mit Unterschrift');

// ---- Härtung --------------------------------------------------------------------------------------------------------------------
$hd = new Briefkasten("$dir/daten/h.sqlite", $config);
// Fehlversuche beim SMS-Code zählen weiter, wenn dieselbe Einladung noch einmal kommt; ein neuer Code beginnt von vorn
$sms1 = password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]);
$hd->abgleich(['neu' => [$einl($a, $jetzt + 3600, $sms1)]], $jetzt);
for ($i = 0; $i < 5; $i++) $hd->oeffnen($a, '000000', $jetzt);
$hd->abgleich(['neu' => [$einl($a, $jetzt + 3600, $sms1)]], $jetzt);
check($hd->oeffnen($a, '123456', $jetzt)[0] === 423, 'erneutes Ablegen setzt die Versuche nicht zurück');
$hd->abgleich(['neu' => [$einl($a, $jetzt + 3600, password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]))]], $jetzt);
check($hd->oeffnen($a, '123456', $jetzt)[0] === 200, 'neuer Code: neue Versuche');
// Abbestellen: viele Netze eines Anschlusses teilen sich eine Grenze
for ($i = 0, $codes = []; $i < 41; $i++) { $ip = sprintf('2001:db8:1:1%02x::1', $i); $codes[] = $hd->abbestellen(sprintf('%022d', $i), 'weg', $hd->anschluss($ip), $jetzt, $hd->weite($ip))[0]; }
check(count(array_keys($codes, 200, true)) === 40 && end($codes) === 429, 'Abbestellen: Grenze für größere Netze');
// Erfundene Kennungen halten echte Links desselben Anschlusses nicht auf
for ($i = 0; $i < 60; $i++) $hd->linkErlaubt('auf', sprintf('%022d', $i), 'wlan', 60, $jetzt);
check(!$hd->linkErlaubt('auf', str_repeat('9', 22), 'wlan', 60, $jetzt) && $hd->linkErlaubt('auf', $a, 'wlan', 60, $jetzt), 'Öffnen: nur Unbekanntes gebremst');
$hdb = new \PDO("sqlite:$dir/daten/h.sqlite");
check(str_contains(json_encode($hdb->query('EXPLAIN QUERY PLAN DELETE FROM zaehler WHERE zeit < 5')->fetchAll()), 'zaehler_zeit'), 'Aufräumen der Zähler über den Index');
// Bewertungen: auch der Umfang ist begrenzt
$hd->abgleich(['umfrage' => ['schluessel' => $spki, 'inhalt' => ['praxis' => 'P', 'fragen' => [['id' => 'gesamt', 'typ' => 'gesichter', 'text' => 'Wie war es?']]]]], $jetzt);
$hSende = static function () use ($hd, $fPaket, $jetzt): int {
    [, $o] = $hd->bewertungOeffnen($jetzt);
    for ($n = 0; !Briefkasten::powOk($o['ticket'], (string)$n, Briefkasten::BITS); $n++);
    return $hd->bewertungSenden(['ticket' => $o['ticket'], 'zahl' => $n, 'webseite' => '', 'paket' => $fPaket], 'x', $jetzt + 20)[0];
};
check($hSende() === 200, 'Bewertung (Zahl als Zahl)');
$hdb->exec('INSERT INTO bewertungen (paket, tag) VALUES (hex(zeroblob(' . intdiv(Briefkasten::BEWERTUNGEN_ZEICHEN, 2) . ')), 1)');
check($hSende() === 503, 'Bewertungen: Umfang begrenzt');
$hdb = null;
// Name der Datenbank: nicht zu erraten; die Datei mit dem festen Namen zieht einmal um, nie mitten im Schreiben
mkdir("$dir/um");
$soll = Briefkasten::datei("$dir/um", $config);
check(preg_match('#/briefkasten-[0-9a-f]{32}\.sqlite$#', $soll) === 1 && $soll !== Briefkasten::datei("$dir/um", ['salz' => 'x'] + $config), 'Name hängt am Salz');
(new Briefkasten("$dir/um/briefkasten.sqlite", $config))->abgleich(['neu' => [$einl($a, $jetzt + 3600)]], $jetzt);
touch("$dir/um/briefkasten.sqlite-journal");
check(Briefkasten::datei("$dir/um", $config) === "$dir/um/briefkasten.sqlite", 'offener Schreibvorgang: noch nicht');
unlink("$dir/um/briefkasten.sqlite-journal");
check(Briefkasten::datei("$dir/um", $config) === $soll && !is_file("$dir/um/briefkasten.sqlite") && (new Briefkasten($soll, $config))->abgleich([], $jetzt)['offen'] === [$a], 'umgezogen, Inhalt bleibt');
// Einrichtung: keine Zwischendatei bleibt liegen, Reste früherer Versuche verschwinden
touch("$dir/um/config.php.neu");
(new Einrichtung("$dir/um"))->speichern(null);
check(array_map('basename', glob("$dir/um/config.*")) === ['config.php'] && (fileperms("$dir/um/config.php") & 0777) === 0600, 'nur config.php, nur für den Eigentümer');
// Über den Webserver: Listen statt Text, Fehlversuche, Kopfzeilen
$anfrage = static function (string $pfad, ?string $koerper = null, array $kopf = []) use ($port): array {
    $c = curl_init("http://127.0.0.1:$port$pfad");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => [...($koerper !== null ? ['Content-Type: application/json'] : []), ...$kopf]] + ($koerper !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper] : []));
    $roh = (string)curl_exec($c);
    $n = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), strtolower(substr($roh, 0, $n)), substr($roh, $n)];
};
$tz2 = str_repeat('Y', 43);
$dbWeb = new Briefkasten(Briefkasten::datei("$dir/daten", $cfg), $cfg);
$dbWeb->abgleich(['neu' => [$einl($b, time() + 3600)], 'tablets' => [['id' => $tid, 'pruef' => hash('sha256', $tz2), 'name' => 'Wartezimmer']]], time());
foreach (['{"ticket":["x"]}', '{"ticket":{"a":1},"zahl":[1],"paket":{"v":1,"iv":[],"epk":{},"ct":[]}}', '[]', '7', 'x'] as $x) {
    foreach (['/f/' . $b . '/senden', '/b/senden'] as $wo) {
        [$code, $kopf, $body] = $anfrage($wo, $x);
        check($code >= 400 && $code < 500 && str_contains($kopf, 'application/json') && !str_contains($body, 'Warning') && !str_contains($body, '.php') && is_array(json_decode($body, true)), "falsche Typen an $wo: $code $body");
    }
}
check($anfrage('/f/' . $b . '/oeffnen', '{"code":["1"]}')[0] === 200, 'Code als Liste gilt als leer');
$unterschrieben = static function () use ($cfg): array {
    $zeit = time();
    $k = (string)json_encode(['zeit' => $zeit, 'nonce' => bin2hex(random_bytes(8))]);
    return [$k, ['X-Praxisherz-Zeit: ' . $zeit, 'X-Praxisherz-Signatur: ' . Briefkasten::signatur($cfg['geheim'], $zeit, $k)]];
};
for ($i = 0, $codes = []; $i < 125; $i++) $codes[] = $anfrage('/v1/abgleich', '{}')[0];
check($codes[0] === 403 && end($codes) === 429 && $anfrage('/v1/abgleich', ...$unterschrieben())[0] === 200, 'Abgleich: nur Fehlversuche werden gebremst');
for ($i = 0, $codes = []; $i < 35; $i++) $codes[] = $anfrage("/t/$tid/abholen", '{"token":"falsch"}')[0];
check($codes[0] === 403 && end($codes) === 429 && $anfrage("/t/$tid/abholen", json_encode(['token' => $tz2]))[0] === 200, 'Tablet: nur Fehlversuche werden gebremst');
[$code, $kopf, $body] = $anfrage('/sw.js', null, ['Service-Worker: script']);
check($code === 200 && str_contains($kopf, 'text/javascript') && str_contains($body, 'unregister()'), 'fremder Service Worker meldet sich ab');
check($anfrage('/sw.js')[0] === 404, 'sonst gibt es dort nichts');
check(!str_contains($anfrage('/')[1], 'strict-transport') && str_contains($anfrage('/', null, ['X-Forwarded-Proto: https'])[1], 'strict-transport-security: max-age=31536000'), 'Browser merkt sich https');
foreach (['/f/' . $b, '/b', '/t/' . $tid, '/d/' . $b, '/a/' . $b, '/n/reise-1'] as $seite) check(str_contains($anfrage($seite)[1], "worker-src 'none'; require-trusted-types-for 'script'; trusted-types 'none'"), 'Sicherheitsregel auf ' . $seite);
foreach (glob(dirname(__DIR__) . '/public/*.js') as $f) check(basename($f) === 'pq.js' || !preg_match('/\b(innerHTML|outerHTML|insertAdjacentHTML|document\.write|srcdoc)\b|\beval\(|new Function/', (string)file_get_contents($f)), 'kein Text als HTML oder Code: ' . basename($f));
check(str_contains((string)file_get_contents(__FILE__), "if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }"), 'Tests laufen nie über das Web');

// ---- Schriftgröße und Tablet-Darstellung ----------------------------------------------------------------------------------
$css = (string)file_get_contents(dirname(__DIR__) . '/public/formular.css');
$js = (string)file_get_contents(dirname(__DIR__) . '/public/formular.js');
check(str_contains($css, 'html.gr-1{') && str_contains($css, 'html.gr-2{') && str_contains($css, '@media(min-width:700px){html{font-size:125%}'), 'Schriftstufen und größere Schrift auf Tablets');
check(!preg_match('/font(-size)?:[^;}]*\d+px/', $css), 'Schriftgrößen der Patientenseite hängen an rem, nicht an festen Pixeln');
check(str_contains($js, 'k.appendChild(schriftWahl(!!tablet))') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/bewertung.js'), 'F.schriftWahl(!!tablet)'), 'Schriftwahl im Kopf von Fragebogen und Bewertung');
check(str_contains($js, "window.sessionStorage.removeItem(SCHRIFT)"), 'Tablet der Praxis: Schriftgröße endet mit dem Patienten');
if (trim((string)shell_exec('command -v node')) === '') { echo "node fehlt – Prüfung der Schriftstufen im Skript übersprungen.\n"; echo "Briefkasten: alle Tests bestanden\n"; exit(0); }
$stufen = trim((string)shell_exec('node -e ' . escapeshellarg('const f = require(process.argv[1]); process.stdout.write([f.schriftStufe("2"), f.schriftStufe("1"), f.schriftStufe("7"), f.schriftStufe(null), f.schriftStufe("x")].join(","));') . ' ' . escapeshellarg(dirname(__DIR__) . '/public/formular.js')));
check($stufen === '2,1,0,0,0', 'nur die Stufen 0 bis 2 gelten');

echo "Briefkasten: alle Tests bestanden\n";
