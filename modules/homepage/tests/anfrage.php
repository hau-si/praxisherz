<?php
declare(strict_types=1);
// Modul homepage: Online-Anfrage (Rezept, Überweisung, Sonstiges). Verschlüsselung im Browser (anfrage.js unter Node), Spamschutz und
// Speicher im Plugin (nachgebautes WordPress), Abholen durch den Praxisserver (echte Übertragung an php -S) und Übergabe an das Telefon.
// Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use KienzleHomepage\{Anfragen, Bewertung, Homepage, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($text === '' || str_contains($e->getMessage(), $text), "$msg: " . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
/** Paket wie im Browser: anfrage.js unter Node (Web Crypto). */
function im_browser(array $daten, string $schluessel): array {
    $js = 'const a = require(process.argv[1]); a.verschluesseln(JSON.parse(process.argv[2]), process.argv[3]).then(p => process.stdout.write(JSON.stringify(p)), e => { console.error(e); process.exit(1); });';
    $p = proc_open(['node', '-e', $js, dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js', json_encode($daten), $schluessel], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr);
    $aus = stream_get_contents($rohr[1]);
    $fehler = stream_get_contents($rohr[2]);
    check(proc_close($p) === 0, 'node: ' . $fehler);
    return json_decode((string)$aus, true);
}
/** Rechenaufgabe wie im Browser lösen. */
function rechnen(string $ticket, int $bits): string {
    for ($n = 0; ; $n++) if (praxisherz_anfrage_pow_ok($ticket, (string)$n, $bits)) return (string)$n;
}

$dir = sys_get_temp_dir() . '/hp-anfrage-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
mkdir("$dir/austausch", 0770);
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
Anfragen::$austausch = "$dir/austausch";
ini_set('error_log', "$dir/fehler.log");
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($dir));
});
$k = new KienzleModul('homepage', ['KIENZLE_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");

// ---- Einstellungen und Schlüssel ----
check(Anfragen::einstellungen() === ['aktiv' => false, 'knopf' => true, 'arten' => ['rezept', 'ueberweisung', 'sonstiges']] && Anfragen::fuerHomepage($k) === null, 'aus: nichts an die Homepage');
wirft(fn() => Anfragen::speichern($k, true, true, ['gibtsnicht']), 'ohne Art', 'mindestens eine Art');
Anfragen::speichern($k, true, false, ['rezept', 'sonstiges', 'x']);
$fh = Anfragen::fuerHomepage($k);
check($fh['arten'] === ['rezept', 'sonstiges'] && $fh['knopf'] === false && strlen((string)base64_decode($fh['schluessel'])) === 91, 'Einstellungen und öffentlicher Schlüssel');
check(str_starts_with(Speicher::wert('anfrage_geheim'), 'v1:') && !str_contains(Speicher::wert('anfrage_geheim'), 'PRIVATE'), 'geheimer Schlüssel nur verschlüsselt');
check(Anfragen::schluessel($k)['oeffentlich'] === $fh['schluessel'], 'Schlüssel bleibt');
Anfragen::speichern($k, true, true, ['rezept', 'ueberweisung', 'sonstiges']);
$geheim = openssl_pkey_get_private($k->entschluesseln(Speicher::wert('anfrage_geheim'), 'anfrage'));

// ---- Verschlüsselung im Browser, Entschlüsseln auf dem Praxisserver ----
$rezept = ['art' => 'rezept', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1960-02-01', 'telefon' => '0123 456789', 'einwilligung' => true,
    'medikamente' => [['name' => 'Ramipril', 'staerke' => '5 mg', 'menge' => 'N3'], ['name' => 'Metformin', 'staerke' => '1000 mg', 'menge' => '']], 'abgabe' => 'karte'];
$paket = im_browser($rezept, $fh['schluessel']);
check($paket['v'] === 1 && strlen(base64_decode($paket['epk'])) === 65 && !str_contains(json_encode($paket), 'Mustermann'), 'im Browser verschlüsselt');
check(Anfragen::entschluesseln($paket, $geheim) === $rezept, 'auf dem Praxisserver entschlüsselt');
$falsch = $paket;
$ct = base64_decode($paket['ct']);
$ct[3] = chr(ord($ct[3]) ^ 1);
$falsch['ct'] = base64_encode($ct);
wirft(fn() => Anfragen::entschluesseln($falsch, $geheim), 'veränderter Geheimtext');
$falsch = $paket;
$falsch['epk'] = base64_encode("\x04" . random_bytes(64));
wirft(fn() => Anfragen::entschluesseln($falsch, $geheim), 'kein Punkt der Kurve');
$fremd = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
wirft(fn() => Anfragen::entschluesseln($paket, $fremd), 'anderer Schlüssel');

// ---- Prüfen und ins Format der Anliegen ----
$t = strtotime('2026-11-30 07:12:00');
$v = Anfragen::pruefen($rezept, $t);
check($v['typ'] === 'rezeptbestellung' && $v['payload']['quelle'] === 'homepage' && $v['payload']['geburtsdatum'] === '01.02.1960'
    && $v['payload']['medikamente'] === "Ramipril – 5 mg N3\nMetformin – 1000 mg" && $v['payload']['abgabe'] === 'E-Rezept auf die Versichertenkarte', 'Rezept: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
$ue = Anfragen::pruefen(['art' => 'ueberweisung', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1971-03-04', 'telefon' => '+49 1512 3456789', 'einwilligung' => true,
    'fachrichtung' => 'Kardiologie', 'grund' => "Kontrolle\nnach Katheter", 'abgabe' => 'post'], $t);
check($ue['typ'] === 'ueb_req' && $ue['payload']['grund'] === "Kontrolle\nnach Katheter" && $ue['payload']['abgabe'] === 'Per Post', 'Überweisung');
check(Anfragen::pruefen(['art' => 'sonstiges', 'vorname' => 'Jürgen', 'nachname' => "O'Neill-Groß", 'geburtsdatum' => '1950-12-31', 'telefon' => '0123/45678', 'einwilligung' => true,
    'nachricht' => 'Bitte AU in Kopie.'], $t)['payload']['anliegen'] === 'Bitte AU in Kopie.', 'Sonstiges, Namen mit Umlaut und Apostroph');
// Verworfen wird nur, was sicher kein Anliegen ist (Einwilligung fehlt, unbekannte Art, Spam-Links) ...
foreach ([
    'ohne Einwilligung' => ['einwilligung' => false], 'Art' => ['art' => 'termin'],
    'Spam-Links' => ['medikamente' => [['name' => 'http://a.example.org http://b.example.org www.c.example.org']]],
] as $was => $aenderung) wirft(fn() => Anfragen::pruefen(array_replace($rezept, $aenderung), $t), 'abgelehnt: ' . $was);
// ... fehlerhafte Angaben kommen mit Hinweis „Bitte prüfen“ im Telefon an (Wunsch des Nutzers: keine Anfrage von Patienten geht verloren).
foreach ([
    'Name mit Ziffern' => [['vorname' => 'M4x'], 'Vorname enthält ungewöhnliche Zeichen'], 'Geburtsdatum in der Zukunft' => [['geburtsdatum' => '2099-01-01'], 'Geburtsdatum ungültig'],
    'Geburtsdatum ungültig' => [['geburtsdatum' => '1960-02-30'], 'Geburtsdatum ungültig'], 'Telefon' => [['telefon' => 'abc'], 'Telefonnummer ungültig'],
    'ohne Medikament' => [['medikamente' => [['name' => '']]], 'kein Medikament angegeben'], 'zu viele Medikamente' => [['medikamente' => array_fill(0, 11, ['name' => 'A'])], 'mehr als 10 Medikamente'],
    'Abgabe' => [['abgabe' => 'post'], 'Abgabe nicht gewählt'], 'Nachname fehlt' => [['nachname' => ''], 'Nachname fehlt'],
] as $was => [$aenderung, $text]) {
    $mit = Anfragen::pruefen(array_replace($rezept, $aenderung), $t)['payload'];
    check(str_starts_with((string)($mit['pruefen'] ?? ''), 'Bitte prüfen: ') && str_contains($mit['pruefen'], $text), 'mit Hinweis statt verworfen: ' . $was . ' → ' . json_encode($mit['pruefen'] ?? null, JSON_UNESCAPED_UNICODE));
}
check(!isset(Anfragen::pruefen($rezept, $t)['payload']['pruefen']), 'gute Anfrage ohne Hinweis');
check(Anfragen::pruefen(array_replace($rezept, ['geburtsdatum' => '<b>1960']), $t)['payload']['geburtsdatum'] === '1960', 'ungültiges Geburtsdatum nur mit Ziffern übernommen');

// ---- Plugin: Einstellungen, Ticket, Rechenaufgabe, Spamschutz ----
check(praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => ['sonstiges', 'termin'], 'knopf' => true]) === ['schluessel' => $fh['schluessel'], 'arten' => ['sonstiges'], 'knopf' => true], 'Plugin übernimmt Einstellungen');
check(praxisherz_anfrage_bereinigen(['schluessel' => base64_encode(random_bytes(91)), 'arten' => ['rezept']]) === null && praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => []]) === null, 'Plugin verwirft fremden Schlüssel, leere Arten');
check(praxisherz_anfrage_pow_ok('t', rechnen('t', 12), 12) && !praxisherz_anfrage_pow_ok('t', 'x', 1), 'Rechenaufgabe');
$jsZahl = trim((string)shell_exec('node -e ' . escapeshellarg('require(process.argv[1]).rechnen("abc.1", 10).then(n => process.stdout.write(n))') . ' ' . escapeshellarg(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js')));
check($jsZahl === rechnen('abc.1', 10), 'Rechenaufgabe im Browser gleich wie im Plugin: ' . $jsZahl);
$jetzt = time();
$ticket = praxisherz_anfrage_ticket($jetzt - 30);
$gut = ['ticket' => $ticket, 'zahl' => rechnen($ticket, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $paket];
check(praxisherz_anfrage_pruefen(['webseite' => 'https://spam.example.org'] + $gut, $jetzt, '192.0.2.10') === ['still'], 'Fangfeld: still verworfen');
check(praxisherz_anfrage_pruefen(['ticket' => 'x' . substr($ticket, 1)] + $gut, $jetzt, '192.0.2.10')[0] === 'fehler', 'gefälschtes Ticket');
$jung = praxisherz_anfrage_ticket($jetzt - 1);
check(str_contains(praxisherz_anfrage_pruefen(['ticket' => $jung, 'zahl' => rechnen($jung, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.10')[1], 'warten'), 'zu schnell ausgefüllt');
$alt = praxisherz_anfrage_ticket($jetzt - 8000);
check(str_contains(praxisherz_anfrage_pruefen(['ticket' => $alt, 'zahl' => rechnen($alt, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.10')[1], 'abgelaufen'), 'Ticket zu alt');
check(str_contains(praxisherz_anfrage_pruefen(['zahl' => '0'] + $gut, $jetzt, '192.0.2.10')[1], 'Sicherheitsprüfung') || praxisherz_anfrage_pow_ok($ticket, '0', PRAXISHERZ_ANFRAGE_BITS), 'falsche Lösung');
check(praxisherz_anfrage_pruefen(['paket' => ['v' => 1, 'epk' => 'x']] + $gut, $jetzt, '192.0.2.10')[0] === 'fehler', 'Paket ohne Aufbau');
$e = praxisherz_anfrage_pruefen($gut, $jetzt, '192.0.2.10');
check($e[0] === 'ok' && $e[1] === $paket, 'angenommen');
check(str_contains(praxisherz_anfrage_pruefen($gut, $jetzt, '192.0.2.10')[1], 'abgelaufen'), 'Ticket nur einmal');
for ($i = 0; $i < 4; $i++) {
    $tk = praxisherz_anfrage_ticket($jetzt - 30);
    check(praxisherz_anfrage_pruefen(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.10')[0] === 'ok', 'weitere Anfrage ' . $i);
}
$tk = praxisherz_anfrage_ticket($jetzt - 30);
check(str_contains(praxisherz_anfrage_pruefen(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.10')[1], 'viele Anfragen')
    && praxisherz_anfrage_pruefen(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.11')[0] === 'ok', 'höchstens 5 je Stunde und Anschluss');
check(!str_contains(json_encode(wp_optionen()), '192.0.2'), 'Anschluss nur als Prüfsumme gespeichert');
update_option('praxisherz_anfragen', ['alt' => ['zeit' => $jetzt - 8 * 86400, 'paket' => $paket], 'neu' => ['zeit' => $jetzt, 'paket' => $paket]]);
check(array_keys(praxisherz_anfragen_liste($jetzt)) === ['neu'], 'nach 7 Tagen gelöscht');

// ---- Formular und schwebender Knopf ----
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]);
$form = ($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])();
check(str_contains($form, 'data-schluessel="' . $fh['schluessel'] . '"') && str_contains($form, 'data-route="https://www.example.org/?rest_route=/praxisherz/v1"')
    && substr_count($form, 'name="art"') === 3 && str_contains($form, 'name="webseite" tabindex="-1"') && str_contains($form, 'name="einwilligung" required')
    && str_contains($form, 'data-art="ueberweisung"') && str_contains($form, 'Im Notfall 112'), 'Formular');
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, '<button type="button" class="ph-af-knopf" aria-haspopup="dialog">Rezept · Überweisung · Anfrage</button>') && str_contains($fuss, '<dialog class="ph-af-fenster"'), 'Knopf und Fenster');
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['sonstiges'], 'knopf' => false]);
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(!str_contains($fuss, 'ph-af-knopf') && str_contains(($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])(), 'ph-af-einzeln'), 'ohne Knopf; eine Art ohne Reiter');
delete_option('praxisherz_anfrage');
check(($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])() === '' && praxisherz_anfrage_ticket_route(null)->status === 404, 'aus: kein Formular, kein Ticket');

// ---- Praxis bewerten: Link aus dem Modul Fragebogen, Knopf und Kurzcode im Plugin ----
Bewertung::$austausch = "$dir/austausch-fragebogen";
mkdir(Bewertung::$austausch, 0770, true);
$bwLink = 'https://fragebogen.example.org/b#AbCdEfGhIjKlMnOpQrStUv.h';
check(Bewertung::link() === '' && Bewertung::fuerHomepage() === null, 'ohne Meldung des Fragebogens: kein Link');
try { Bewertung::speichern(true, true, ''); check(false, 'ohne Link nicht einschaltbar'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Fragebogen'), 'Hinweis auf das Modul Fragebogen'); }
foreach (['http://fragebogen.example.org/b#AbCdEfGhIjKlMnOpQrStUv.h', 'https://fragebogen.example.org/b#AbCdEfGhIjKlMnOpQrStUv', 'https://fragebogen.example.org/f/x#AbCdEfGhIjKlMnOpQrStUv.h', 'javascript:alert(1)//b#AbCdEfGhIjKlMnOpQrStUv.h'] as $falsch) {
    file_put_contents(Bewertung::$austausch . '/bewertung.json', json_encode(['format' => 1, 'an' => true, 'link' => $falsch]));
    check(Bewertung::link() === '' && praxisherz_bewertung_bereinigen(['link' => $falsch, 'text' => 'x', 'knopf' => true]) === null, 'falscher Link abgelehnt: ' . $falsch);
}
file_put_contents(Bewertung::$austausch . '/bewertung.json', json_encode(['format' => 1, 'an' => false, 'link' => $bwLink]));
check(Bewertung::link() === '', 'Bewertung im Fragebogen aus: kein Link');
file_put_contents(Bewertung::$austausch . '/bewertung.json', json_encode(['format' => 1, 'an' => true, 'link' => $bwLink]));
check(Bewertung::link() === $bwLink && Bewertung::fuerHomepage() === null, 'Link da, auf der Homepage noch aus');
try { Bewertung::speichern(true, true, str_repeat('x', 41)); check(false, 'zu lange Beschriftung'); } catch (InvalidArgumentException) { check(true, 'Beschriftung begrenzt'); }
Bewertung::speichern(true, true, ' Wie war <b>es</b>? ');
$fb = Bewertung::fuerHomepage();
check($fb === ['link' => $bwLink, 'text' => 'Wie war b es /b ?', 'knopf' => true], 'für die Homepage: ' . json_encode($fb, JSON_UNESCAPED_UNICODE));
update_option('praxisherz_bewertung', praxisherz_bewertung_bereinigen($fb));
$fuss = praxisherz_bewertung_knopf(true);
check(str_contains($fuss, 'ph-bw-schwebend') && str_contains($fuss, 'href="' . $bwLink . '"') && str_contains($fuss, 'rel="noopener nofollow"') && str_contains($fuss, 'Wie war b es /b ?'), 'schwebender Knopf: ' . $fuss);
$kurz = ($GLOBALS['wp_kurzcodes']['praxisherz_bewertung'])(['text' => 'Ihre <i>Meinung</i>']);
check(!str_contains($kurz, 'ph-bw-schwebend') && str_contains($kurz, 'Ihre &lt;i&gt;Meinung&lt;/i&gt;'), 'Kurzcode mit eigener Beschriftung, maskiert: ' . $kurz);
update_option('praxisherz_bewertung', praxisherz_bewertung_bereinigen(['knopf' => false] + $fb));
check(praxisherz_bewertung_knopf(true) === '' && ($GLOBALS['wp_kurzcodes']['praxisherz_bewertung'])([]) !== '', 'ohne schwebenden Knopf bleibt der Kurzcode');
delete_option('praxisherz_bewertung');
check(($GLOBALS['wp_kurzcodes']['praxisherz_bewertung'])([]) === '', 'aus: Kurzcode leer');

// ---- Echt: WordPress (php -S) nimmt an, der Praxisserver holt ab und gibt an das Telefon ----
$port = 0;
for ($versuch = 0; $versuch < 5 && !$port; $versuch++) {
    $p = random_int(20000, 60000);
    $s = @stream_socket_server("tcp://127.0.0.1:$p");
    if ($s) { fclose($s); $port = $p; }
}
check($port > 0, 'freier Port');
$schluessel = bin2hex(random_bytes(32));
$optionen = "$dir/wp-optionen.json";
file_put_contents($optionen, json_encode(['praxisherz_hinweise_schluessel' => $schluessel]));
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']],
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'PATH' => '/usr/bin:/bin']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
$st = Homepage::uebertragen($k);
check($st['ok'], 'übertragen: ' . json_encode($st));
$wp = json_decode((string)file_get_contents($optionen), true);
check(($wp['praxisherz_anfrage']['schluessel'] ?? '') === $fh['schluessel'], 'Schlüssel der Online-Anfrage in WordPress');
check(($wp['praxisherz_bewertung']['link'] ?? '') === $bwLink && ($wp['praxisherz_bewertung']['knopf'] ?? null) === true, 'Bewertungslink in WordPress');
$http = function (string $methode, string $route, ?array $koerper = null) use ($port): array {
    $c = curl_init("http://127.0.0.1:$port/?rest_route=/praxisherz/v1$route");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode] + ($koerper !== null ? [CURLOPT_POSTFIELDS => json_encode($koerper), CURLOPT_HTTPHEADER => ['Content-Type: application/json']] : []));
    $a = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    return [$code, json_decode($a, true)];
};
[$code, $tk] = $http('GET', '/anfrage/ticket');
check($code === 200 && $tk['ok'] && $tk['bits'] === PRAXISHERZ_ANFRAGE_BITS, 'Ticket geholt');
// Mindestzeit abwarten wäre langsam: Ticket mit älterer Zeit aus demselben Geheimnis bilden (WordPress kennt es aus den Optionen).
$wp = json_decode((string)file_get_contents($optionen), true);
$r = bin2hex(random_bytes(8));
$tkAlt = ($jetzt - 20) . '.' . $r;
$tkAlt .= '.' . hash_hmac('sha256', $tkAlt, $wp['praxisherz_anfrage_geheim']);
[$code, $a] = $http('POST', '/anfrage', ['ticket' => $tkAlt, 'zahl' => rechnen($tkAlt, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => im_browser($rezept, $fh['schluessel'])]);
check($code === 200 && $a['ok'] && preg_match('/^[0-9A-F]{6}$/', $a['nummer']) === 1, 'Anfrage angenommen: ' . json_encode($a));
$wp = json_decode((string)file_get_contents($optionen), true);
check(count($wp['praxisherz_anfragen']) === 1 && !str_contains(json_encode($wp), 'Mustermann'), 'in WordPress nur Geheimtext');
// ohne Telefon: liegen lassen
$s = Anfragen::abholen($k);
check(!$s['ok'] && str_contains($s['meldung'], 'Telefon') && count(json_decode((string)file_get_contents($optionen), true)['praxisherz_anfragen']) === 1, 'ohne Telefon bleibt die Anfrage');
check((Anfragen::hinweise('/homepage')[0]['stufe'] ?? '') === 'err', 'Hinweis bei Störung');
// Telefon stellt seinen öffentlichen Schlüssel bereit (wie Vorgaenge::einsammeln)
$tel = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents("$dir/austausch/telefon-schluessel.pem", openssl_pkey_get_details($tel)['key']);
$s = Anfragen::abholen($k);
check($s['ok'] && $s['neu'] === 1 && $s['verworfen'] === 0 && Anfragen::hinweise('/homepage') === [], 'abgeholt: ' . json_encode($s));
check(json_decode((string)file_get_contents($optionen), true)['praxisherz_anfragen'] === [], 'in WordPress nach dem Abholen gelöscht');
$dateien = glob("$dir/austausch/anfragen/*.json.enc");
check(count($dateien) === 1 && preg_match('/^\d{8}_\d{6}_web-[0-9a-f]{12}\.json\.enc$/', basename($dateien[0])) === 1 && decoct(fileperms($dateien[0]) & 0777) === '660', 'für das Telefon abgelegt: ' . json_encode($dateien));
$w = json_decode((string)file_get_contents($dateien[0]), true);
check($w['v'] === 2 && !str_contains((string)file_get_contents($dateien[0]), 'Mustermann'), 'für das Telefon verschlüsselt');
openssl_private_decrypt(base64_decode($w['ek']), $sk, $tel, OPENSSL_PKCS1_OAEP_PADDING);
$klar = json_decode((string)openssl_decrypt(base64_decode($w['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($w['iv']), base64_decode($w['tag']), 'praxisherz-vorgang-v2'), true);
check($klar['typ'] === 'rezeptbestellung' && $klar['payload']['nachname'] === 'Mustermann' && $klar['payload']['quelle'] === 'homepage', 'Telefon kann lesen: ' . json_encode($klar, JSON_UNESCAPED_UNICODE));
// Unsinn (anderer Schlüssel) wird verworfen und gelöscht
$opt = json_decode((string)file_get_contents($optionen), true);
$fremdPub = base64_encode((string)base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', openssl_pkey_get_details($fremd)['key'])));
$opt['praxisherz_anfragen'] = ['00112233445566778899aabbccddeeff' => ['zeit' => time(), 'paket' => im_browser($rezept, $fremdPub)]];
file_put_contents($optionen, json_encode($opt));
$s = Anfragen::abholen($k);
check($s['ok'] && $s['neu'] === 0 && $s['verworfen'] === 1 && json_decode((string)file_get_contents($optionen), true)['praxisherz_anfragen'] === [], 'unlesbare Anfrage verworfen: ' . json_encode($s));
check(count(Anfragen::verworfen()) === 1 && Anfragen::verworfen()[0]['grund'] === 'nicht lesbar oder beschädigt', 'Grund des Verwerfens gemerkt (ohne Inhalt)');
$karte = (new ReflectionMethod(KienzleHomepage\Ansicht::class, 'anfrageKarte'))->invoke(null);
check(str_contains($karte, 'Verworfen in den letzten 30 Tagen: <b>1</b> (1× nicht lesbar oder beschädigt') && str_contains($karte, 'Bitte prüfen'), 'Einrichtung zeigt Verworfene');
// Abholen ohne gültige Unterschrift lehnt WordPress ab
[$code] = $http('POST', '/anfragen', ['zeit' => time(), 'quittung' => []]);
check($code === 403, 'Abholen nur mit Unterschrift');
$html = \KienzleHomepage\Ansicht::einrichtung('');
check(str_contains($html, 'id="anfrage"') && str_contains($html, 'name="arten[]" value="ueberweisung" checked') && str_contains($html, 'Zuletzt abgeholt'), 'Einrichtungsseite');
echo "Online-Anfrage: alle Tests bestanden.\n";
