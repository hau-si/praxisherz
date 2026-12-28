<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Online-Anfrage (Rezept, Überweisung, Sonstiges). Verschlüsselung im Browser (anfrage.js unter Node), Spamschutz und
// Speicher im Plugin (nachgebautes WordPress), Abholen durch den Praxisserver (echte Übertragung an php -S) und Übergabe an das Telefon.
// Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Anfragen, Bewertung, Homepage, Mlkem, Speicher};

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
/** Anfrage in der Form des Browsers (Stammdaten oben, je Anliegen ein Eintrag); $aenderung trifft die Stammdaten bzw. das erste Anliegen. */
function anfrage(array $basis, array $aenderung = []): array {
    foreach ($aenderung as $feld => $wert) {
        if (in_array($feld, ['vorname', 'nachname', 'geburtsdatum', 'telefon', 'einwilligung'], true)) $basis[$feld] = $wert;
        else $basis['anliegen'][0][$feld] = $wert;
    }
    return $basis;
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
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");

// ---- Einstellungen und Schlüssel ----
check(Anfragen::einstellungen() === ['aktiv' => false, 'knopf' => true, 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'termin' => '', 'eigen' => '', 'kachel' => true] && Anfragen::fuerHomepage($k) === null, 'aus: nichts an die Homepage');
// Terminbuchung aus Einrichtung → Praxisdaten → Internet; eigener Link bleibt möglich
$tz = 'https://termine.example.org/praxis';
Anfragen::praxisMerken(['termin' => $tz]);
check(Anfragen::einstellungen()['termin'] === $tz && Anfragen::einstellungen()['eigen'] === '' && Speicher::wert('praxis_web_neu') !== '1', 'Termin aus den Praxisdaten');
Anfragen::speichern($k, true, true, [], $tz);
check(Anfragen::einstellungen()['eigen'] === '', 'gleiche Adresse wird nicht doppelt geführt');
Anfragen::praxisMerken(['termin' => $tz . '/neu']);
check(Anfragen::einstellungen()['termin'] === $tz . '/neu' && Speicher::wert('praxis_web_neu') === '1', 'Änderung wird zur Übertragung vorgemerkt');
Anfragen::speichern($k, true, true, [], 'https://anders.example.org');
check(Anfragen::einstellungen()['termin'] === 'https://anders.example.org', 'eigener Link geht vor');
Anfragen::praxisMerken(['termin' => 'https://anders.example.org']);
check(Anfragen::einstellungen()['eigen'] === '', 'übernommener eigener Wert entfällt');
Anfragen::speichern($k, true, true, ['rezept'], '', false);
check(Anfragen::einstellungen()['termin'] === '', 'Kachel aus');
Anfragen::praxisMerken([]);
foreach (['anfrage', 'praxis_termin', 'praxis_web_neu'] as $s) Speicher::setzen($s, '');
wirft(fn() => Anfragen::speichern($k, true, true, ['gibtsnicht']), 'ohne Art', 'mindestens eine Art');
Anfragen::speichern($k, true, false, ['rezept', 'sonstiges', 'x']);
$fh = Anfragen::fuerHomepage($k);
check($fh['arten'] === ['rezept', 'sonstiges'] && $fh['knopf'] === false && strlen((string)base64_decode($fh['schluessel'])) === 91, 'Einstellungen und öffentlicher Schlüssel');
check(str_starts_with(Speicher::wert('anfrage_geheim'), 'v1:') && !str_contains(Speicher::wert('anfrage_geheim'), 'PRIVATE'), 'geheimer Schlüssel nur verschlüsselt');
check(Anfragen::schluessel($k)['oeffentlich'] === $fh['schluessel'], 'Schlüssel bleibt');
// Link zur Terminbuchung (T2med): nur https; allein (ohne Art) genügt er auch.
foreach (['http://termine.example.org', 'https://termine.example.org/a b', 'javascript:alert(1)', 'https://termine.example.org/"x', 'https://' . str_repeat('a', 500)] as $falsch) {
    wirft(fn() => Anfragen::speichern($k, true, true, ['rezept'], $falsch), 'Terminlink abgelehnt: ' . substr($falsch, 0, 40), 'https://');
}
Anfragen::speichern($k, true, true, [], 'https://termine.example.org/praxis-beispiel?ort=1#buchen');
check(Anfragen::fuerHomepage($k)['termin'] === 'https://termine.example.org/praxis-beispiel?ort=1#buchen' && Anfragen::fuerHomepage($k)['arten'] === [], 'nur Terminbuchung');
Anfragen::speichern($k, true, true, ['rezept', 'ueberweisung', 'sonstiges'], 'https://termine.example.org/praxis-beispiel');
$geheim = openssl_pkey_get_private($k->entschluesseln(Speicher::wert('anfrage_geheim'), 'anfrage'));

// ---- Verschlüsselung im Browser, Entschlüsseln auf dem Praxisserver ----
$rezept = ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1960-02-01', 'telefon' => '0123 456789', 'einwilligung' => true, 'anliegen' => [['art' => 'rezept',
    'medikamente' => [['name' => 'Ramipril', 'staerke' => '5 mg', 'menge' => 'N3'], ['name' => 'Metformin', 'staerke' => '1000 mg', 'menge' => '']], 'abgabe' => 'karte']]];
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

// Feste Längen: Der Geheimtext verrät nicht, was oder wie viel jemand schreibt. Gezählt wird in Byte (Umlaute und Bildzeichen sind länger als ein Byte).
$laenge = static fn(array $d): int => strlen((string)base64_decode(im_browser($d, $fh['schluessel'])['ct']));
$text = static fn(string $t): array => ['anliegen' => [['art' => 'sonstiges', 'nachricht' => $t]]] + $rezept;
$l = array_map($laenge, [$rezept, $text('Bitte um Rückruf.'), $text(str_repeat('ü', 1500)), $text(str_repeat('😀', 1500)), ['nachname' => 'Ö'] + $text('"\\' . "\n")]);
check(array_unique($l) === [8192 + 16], 'kurze und lange Anfragen gleich lang: ' . json_encode($l));
$l = array_map($laenge, [$text(str_repeat('ü', 4500)), $text(str_repeat('a', 16000)), $text(str_repeat('a', 16300))]);
check($l === [16384 + 16, 16384 + 16, 19968 + 16], 'längere auf die nächste Stufe, nie über die Grenze des Plugins: ' . json_encode($l));
foreach ([$text(str_repeat('ü', 1500)), $text(str_repeat('a', 16300))] as $d) {
    $p = im_browser($d, $fh['schluessel']);
    check(praxisherz_anfrage_paket($p) !== null && Anfragen::entschluesseln($p, $geheim) === $d, 'aufgefülltes Paket angenommen, Füllzeichen wieder entfernt');
}

$repo = dirname(__DIR__, 3);
check(file_get_contents(dirname(__DIR__) . '/lib/mlkem.py') === file_get_contents($repo . '/modules/fragebogen/lib/mlkem.py'), 'lib/mlkem.py gleich wie im Fragebogen');
$ohneKopf = static fn(string $js): string => substr($js, strpos($js, '*/') + 2, strlen((string)file_get_contents($repo . '/briefkasten/public/pq.js')) - strpos((string)file_get_contents($repo . '/briefkasten/public/pq.js'), '*/') - 2);
check($ohneKopf((string)file_get_contents(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js')) === $ohneKopf((string)file_get_contents($repo . '/briefkasten/public/pq.js')), 'Bündel in anfrage.js gleich briefkasten/public/pq.js');
// ---- Hybridverfahren (X25519 + ML-KEM-768): erst, wenn das Plugin es kennt ----
check(Anfragen::verfahren()['hybrid'] === false && !Anfragen::istHybrid(Anfragen::schluessel($k)['oeffentlich']), 'Plugin-Version unbekannt: P-256 bleibt');
if (Mlkem::verfuegbar()) {
    Speicher::setzen('plugin_wp', json_encode(['version' => Anfragen::PLUGIN_HYBRID]));
    $hy = Anfragen::fuerHomepage($k)['schluessel'];
    check(Anfragen::istHybrid($hy) && Anfragen::schluessel($k)['oeffentlich'] === $hy, 'Plugin 0.9.0: Hybridschlüssel');
    $p2 = im_browser($rezept, $hy);
    check($p2['v'] === 2 && strlen(base64_decode($p2['epk'])) === 32 && strlen(base64_decode($p2['kem'])) === 1088 && !str_contains(json_encode($p2), 'Mustermann'), 'Browser verschlüsselt hybrid');
    $neuGeheim = $k->entschluesseln(Speicher::wert('anfrage_geheim'), 'anfrage');
    check(Anfragen::entschluesseln($p2, $neuGeheim) === $rezept, 'hybrid entschlüsselt');
    wirft(fn() => Anfragen::entschluesseln($paket, $neuGeheim), 'Fassung 1 nicht mit dem Hybridschlüssel');
    wirft(fn() => Anfragen::entschluesseln($p2, $geheim), 'Fassung 2 nicht mit dem P-256-Schlüssel');
    $f2 = $p2;
    $f2['kem'] = base64_encode(random_bytes(1088));
    wirft(fn() => Anfragen::entschluesseln($f2, $neuGeheim), 'verändertes ML-KEM-Chiffrat');
    $f2 = $p2;
    $f2['epk'] = base64_encode(str_repeat("\0", 32));
    wirft(fn() => Anfragen::entschluesseln($f2, $neuGeheim), 'X25519-Punkt niedriger Ordnung');
    Mlkem::$python = '/nonexistent/python3';
    check(Anfragen::verfahren()['grund'] === 'mlkem' && Anfragen::schluessel($k)['oeffentlich'] === $hy, 'ohne ML-KEM: Schlüssel bleibt, Grund gemeldet');
    Mlkem::$python = null;
}

// ---- Prüfen und ins Format der Anliegen ----
$t = strtotime('2026-11-30 07:12:00');
$v = Anfragen::pruefen($rezept, $t);
check($v['typ'] === 'rezeptbestellung' && $v['payload']['quelle'] === 'homepage' && $v['payload']['geburtsdatum'] === '01.02.1960'
    && $v['payload']['medikamente'] === "Ramipril – 5 mg N3\nMetformin – 1000 mg" && $v['payload']['abgabe'] === 'E-Rezept auf die Versichertenkarte', 'Rezept: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
$ue = Anfragen::pruefen(['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1971-03-04', 'telefon' => '+49 1512 3456789', 'einwilligung' => true,
    'anliegen' => [['art' => 'ueberweisung', 'fachrichtung' => 'Kardiologie', 'grund' => "Kontrolle\nnach Katheter", 'abgabe' => 'post']]], $t);
check($ue['typ'] === 'ueb_req' && $ue['payload']['grund'] === "Kontrolle\nnach Katheter" && $ue['payload']['abgabe'] === 'In der Praxis abholen', 'Überweisung: nur zum Abholen, auch wenn ein älteres Formular „per Post“ schickt');
check(Anfragen::pruefen(['vorname' => 'Jürgen', 'nachname' => "O'Neill-Groß", 'geburtsdatum' => '1950-12-31', 'telefon' => '0123/45678', 'einwilligung' => true,
    'anliegen' => [['art' => 'sonstiges', 'nachricht' => 'Bitte AU in Kopie.']]], $t)['payload']['anliegen'] === 'Bitte AU in Kopie.', 'Sonstiges, Namen mit Umlaut und Apostroph');
// Verworfen wird nur, was sicher kein Anliegen ist (Einwilligung fehlt, unbekannte Art, Spam-Links) ...
foreach ([
    'ohne Einwilligung' => ['einwilligung' => false], 'Art' => ['art' => 'termin'],
    'Spam-Links' => ['medikamente' => [['name' => 'http://a.example.org http://b.example.org www.c.example.org']]],
] as $was => $aenderung) wirft(fn() => Anfragen::pruefen(anfrage($rezept, $aenderung), $t), 'abgelehnt: ' . $was);
wirft(fn() => Anfragen::pruefen(['art' => 'rezept'] + $rezept['anliegen'][0] + array_diff_key($rezept, ['anliegen' => 1]), $t), 'frühere Form ohne „anliegen“ (bis Plugin 0.7.x) abgelehnt', 'Art');
// ... fehlerhafte Angaben kommen mit Hinweis „Bitte prüfen“ im Telefon an (Wunsch des Nutzers: keine Anfrage von Patienten geht verloren).
foreach ([
    'Name mit Ziffern' => [['vorname' => 'M4x'], 'Vorname enthält ungewöhnliche Zeichen'], 'Geburtsdatum in der Zukunft' => [['geburtsdatum' => '2099-01-01'], 'Geburtsdatum ungültig'],
    'Geburtsdatum ungültig' => [['geburtsdatum' => '1960-02-30'], 'Geburtsdatum ungültig'], 'Telefon' => [['telefon' => 'abc'], 'Telefonnummer ungültig'],
    'ohne Medikament' => [['medikamente' => [['name' => '']]], 'kein Medikament angegeben'], 'zu viele Medikamente' => [['medikamente' => array_fill(0, 11, ['name' => 'A'])], 'mehr als 10 Medikamente'],
    'Abgabe' => [['abgabe' => 'post'], 'Abgabe nicht gewählt'], 'Nachname fehlt' => [['nachname' => ''], 'Nachname fehlt'],
] as $was => [$aenderung, $text]) {
    $mit = Anfragen::pruefen(anfrage($rezept, $aenderung), $t)['payload'];
    check(str_starts_with((string)($mit['pruefen'] ?? ''), 'Bitte prüfen: ') && str_contains($mit['pruefen'], $text), 'mit Hinweis statt verworfen: ' . $was . ' → ' . json_encode($mit['pruefen'] ?? null, JSON_UNESCAPED_UNICODE));
}
check(!isset(Anfragen::pruefen($rezept, $t)['payload']['pruefen']), 'gute Anfrage ohne Hinweis');
check(Anfragen::pruefen(anfrage($rezept, ['geburtsdatum' => '<b>1960']), $t)['payload']['geburtsdatum'] === '1960', 'ungültiges Geburtsdatum nur mit Ziffern übernommen');
// Mehrere Anliegen in einer Anfrage (Plugin ab 0.8.0, Aufbau wie datenAus in anfrage.js): im Telefon eine Karte „Mehrere Anliegen“.
$stamm = ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1960-02-01', 'telefon' => '0123 456789', 'einwilligung' => true];
$mehr = $stamm + ['anliegen' => [
    ['art' => 'rezept', 'medikamente' => [['name' => 'Ramipril', 'staerke' => '5 mg', 'menge' => 'N3']], 'abgabe' => 'abholen'],
    ['art' => 'ueberweisung', 'fachrichtung' => 'Kardiologie', 'grund' => 'Kontrolle', 'abgabe' => 'post'],
    ['art' => 'ueberweisung', 'fachrichtung' => 'Orthopädie', 'grund' => '', 'abgabe' => 'post'],
    ['art' => 'sonstiges', 'nachricht' => 'Bitte AU in Kopie.'],
]];
$v = Anfragen::pruefen($mehr, $t);
$l = $v['payload']['anliegen_liste'] ?? [];
check($v['typ'] === 'mehrere_anliegen' && $v['payload']['nachname'] === 'Mustermann' && count($l) === 4 && !isset($v['payload']['pruefen'])
    && $l[0] === ['typ' => 'rezeptbestellung', 'medikamente' => 'Ramipril – 5 mg N3', 'abgabe' => 'In der Praxis abholen']
    && $l[1] === ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie', 'grund' => 'Kontrolle', 'abgabe' => 'In der Praxis abholen'] && $l[2]['fachrichtung'] === 'Orthopädie'
    && $l[3] === ['typ' => 'sonstiges', 'anliegen' => 'Bitte AU in Kopie.'], 'mehrere Anliegen gebündelt: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
$eins = Anfragen::pruefen($stamm + ['anliegen' => [['art' => 'ueberweisung', 'fachrichtung' => 'Kardiologie', 'grund' => '', 'abgabe' => 'abholen']]], $t);
check($eins['typ'] === 'ueb_req' && $eins['payload']['fachrichtung'] === 'Kardiologie' && !isset($eins['payload']['anliegen_liste']), 'ein Anliegen in neuer Form wie bisher');
$viele = Anfragen::pruefen($stamm + ['anliegen' => array_merge(array_fill(0, 7, ['art' => 'ueberweisung', 'fachrichtung' => 'Kardiologie', 'abgabe' => 'post']),
    [['art' => 'rezept', 'medikamente' => [['name' => 'A']], 'abgabe' => 'karte'], ['art' => 'rezept', 'medikamente' => [['name' => 'B']], 'abgabe' => 'karte']])], $t)['payload'];
check(count($viele['anliegen_liste']) === Anfragen::MAX_UEBERWEISUNGEN + 1 && str_contains($viele['pruefen'], 'zu viele Anliegen'), 'höchstens 5 Überweisungen und ein Rezept, Rest mit Hinweis');
wirft(fn() => Anfragen::pruefen($stamm + ['anliegen' => [['art' => 'termin']]], $t), 'unbekannte Art in der Liste', 'Art');
wirft(fn() => Anfragen::pruefen($stamm + ['anliegen' => [
    ['art' => 'sonstiges', 'nachricht' => 'http://a.example.org http://b.example.org'], ['art' => 'ueberweisung', 'fachrichtung' => 'www.c.example.org']]], $t), 'Spam-Links über mehrere Anliegen');

// ---- Plugin: Einstellungen, Ticket, Rechenaufgabe, Spamschutz ----
check(praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => ['sonstiges', 'termin'], 'knopf' => true]) === ['schluessel' => $fh['schluessel'], 'arten' => ['sonstiges'], 'knopf' => true, 'termin' => ''], 'Plugin übernimmt Einstellungen');
check(praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => [], 'knopf' => true, 'termin' => 'https://termine.example.org/x']) === ['schluessel' => $fh['schluessel'], 'arten' => [], 'knopf' => true, 'termin' => 'https://termine.example.org/x']
    && praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => [], 'termin' => 'http://termine.example.org/x']) === null
    && praxisherz_anfrage_bereinigen(['schluessel' => $fh['schluessel'], 'arten' => ['rezept'], 'termin' => 'javascript:alert(1)'])['termin'] === '', 'Plugin: Terminlink nur https');
foreach (['https://termine.example.org/praxis?x=1#a', 'http://termine.example.org', 'https://a.example.org/<b>', 'https://a.example.org/ x'] as $u) {
    check(Anfragen::terminGueltig($u) === praxisherz_anfrage_termin($u), 'Terminlink gleich geprüft in Modul und Plugin: ' . $u);
}
check(PRAXISHERZ_ANFRAGE_UEBERWEISUNGEN === Anfragen::MAX_UEBERWEISUNGEN && PRAXISHERZ_ANFRAGE_TERMIN_MAX === Anfragen::TERMIN_MAX, 'Grenzen gleich in Modul und Plugin');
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
// Dasselbe Ticket bleibt nach einer Ablehnung wegen der Grenze gültig, eingelöst ist es erst mit der Annahme (oben für .11).
check(str_contains(praxisherz_anfrage_pruefen(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS)] + $gut, $jetzt, '192.0.2.11')[1], 'abgelaufen'), 'eingelöstes Ticket gilt auch für einen anderen Anschluss nicht mehr');
// Plätze je Anschluss und Tickets sind eigene Zeilen, die sich nur einmal anlegen lassen (kein Zähler zum Lesen und Zurückschreiben).
$zeilen = array_keys(wp_optionen());
check(count(preg_grep('/^praxisherz_afz_h_[0-9a-f]{24}_\d+_[0-4]$/', $zeilen)) === 6 && count(preg_grep('/^praxisherz_afz_d_[0-9a-f]{24}_\d$/', $zeilen)) === 6
    && count(preg_grep('/^praxisherz_aft_[0-9a-f]{16}$/', $zeilen)) === 6 && !preg_grep('/^_transient_ph_af_[thd]_/', $zeilen), 'Tickets und Plätze als eigene Zeilen: ' . json_encode(array_values(preg_grep('/^praxisherz_af/', $zeilen))));
check(praxisherz_ablage_neu('praxisherz_aft_' . str_repeat('0', 16), '0000000001') && !praxisherz_ablage_neu('praxisherz_aft_' . str_repeat('0', 16), '0000000002')
    && wp_optionen()['praxisherz_aft_' . str_repeat('0', 16)] === '0000000001', 'eine Zeile lässt sich nur einmal anlegen, der erste Wert bleibt');
check(in_array('INSERT IGNORE', $GLOBALS['wpdb']->anweisungen, true), 'angelegt wird mit INSERT IGNORE');
// Die Grenze von 5 je Stunde hält auch, wenn die Vorabprüfung nichts gesehen hätte: der sechste Platz lässt sich nicht nehmen.
check(praxisherz_anfrage_platz('h_test_1', 2, $jetzt + 60) && praxisherz_anfrage_platz('h_test_1', 2, $jetzt + 60) && !praxisherz_anfrage_platz('h_test_1', 2, $jetzt + 60)
    && praxisherz_anfrage_platz('h_test_2', 2, $jetzt + 60), 'Plätze: nie mehr als die Grenze, je Stunde eigene');
// Aufräumen: abgelaufene Tickets und Plätze fallen weg, gültige bleiben
praxisherz_anfragen_aufraeumen($jetzt + 100);
$zeilen = array_keys(wp_optionen());
check(!preg_grep('/^praxisherz_afz_h_test_/', $zeilen) && !isset(wp_optionen()['praxisherz_aft_' . str_repeat('0', 16)]) && count(preg_grep('/^praxisherz_aft_/', $zeilen)) === 6, 'abgelaufene Tickets und Plätze aufgeräumt');
praxisherz_anfragen_aufraeumen($jetzt + 2 * 86400);
check(!preg_grep('/^praxisherz_af[tz]_/', array_keys(wp_optionen())), 'nach Ablauf bleibt nichts liegen');

// ---- Ablage: jede Anfrage eine eigene Zeile ----
// Frühere Ablage (eine Liste in einer Option) wird beim ersten Lauf übernommen: Kennungen bleiben, Reihenfolge bleibt, Altes fällt weg.
$idA = str_repeat('a1', 8); $idB = str_repeat('b2', 16);
update_option('praxisherz_anfragen', [$idA => ['zeit' => $jetzt - 50, 'paket' => $paket], 'alt' => ['zeit' => $jetzt - 8 * 86400, 'paket' => $paket], $idB => ['zeit' => $jetzt - 40, 'paket' => $paket], 'kaputt' => 'x']);
$l = praxisherz_anfragen_liste($jetzt);
check(array_keys($l) === [$idA, $idB] && $l[$idA] === ['zeit' => $jetzt - 50, 'paket' => $paket] && get_option('praxisherz_anfragen', null) === null, 'alte Liste übernommen, nach 7 Tagen gelöscht: ' . json_encode(array_keys($l)));
check(is_string(wp_optionen()['praxisherz_afe_' . $idA]) && praxisherz_anfragen_zahl($jetzt) === 2, 'je Anfrage eine Zeile');
update_option('praxisherz_anfragen', [$idA => ['zeit' => $jetzt - 50, 'paket' => $paket]]);   // zweiter Lauf zur selben Zeit: nichts doppelt
check(praxisherz_anfragen_zahl($jetzt) === 2 && get_option('praxisherz_anfragen', null) === null, 'Übernahme zweimal: nichts doppelt');
// Annehmen und Abholen über die Routen (Unterschrift wie der Praxisserver)
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['rezept'], 'knopf' => false]);
$absenden = function (string $ip = '192.0.2.20') use ($jetzt, $paket) {
    $tk = praxisherz_anfrage_ticket($jetzt - 30);
    $_SERVER['REMOTE_ADDR'] = $ip;
    return praxisherz_anfrage_empfangen(new WP_REST_Request(json_encode(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $paket]), []));
};
$abholen = function (array $quittung) {
    $koerper = json_encode(['format' => 1, 'quittung' => $quittung]);
    $zeit = (string)time();
    $r = praxisherz_anfragen_abgeben(new WP_REST_Request($koerper, ['X-Praxisherz-Zeit' => $zeit, 'X-Praxisherz-Signatur' => hash_hmac('sha256', $zeit . "\n" . $koerper, praxisherz_hinweise_schluessel())]));
    return $r->data;
};
$a1 = $abholen([]);
check($a1['ok'] && array_column($a1['anfragen'], 'id') === [$idA, $idB] && $a1['offen'] === 2 && $a1['anfragen'][0]['paket'] === $paket && praxisherz_anfragen_zahl() === 2, 'Abholen ohne Quittung löscht nichts');
// Während der Praxisserver die ersten beiden verarbeitet, geht eine neue Anfrage ein: Die Quittung darf sie nicht mitnehmen.
check($absenden()->data['ok'] === true && praxisherz_anfragen_zahl() === 3, 'neue Anfrage zwischen Abholen und Quittung');
$a2 = $abholen([$idA, 'unbekannt', '../x', str_repeat('c3', 8), 7]);
check(array_column($a2['anfragen'], 'id')[0] === $idB && count($a2['anfragen']) === 2 && $a2['offen'] === 2 && !isset(wp_optionen()['praxisherz_afe_' . $idA]), 'nur die quittierte Anfrage ist gelöscht');
$idC = $a2['anfragen'][1]['id'];
check(preg_match('/^[0-9a-f]{16}$/D', $idC) === 1 && $a2['anfragen'][1]['paket'] === $paket && abs($a2['anfragen'][1]['zeit'] - time()) < 5, 'die neue Anfrage ist noch da');
// Zwei Absendungen, die beide vom selben alten Stand ausgehen (früher: letzte gewinnt): beide bleiben.
check($absenden('192.0.2.21')->data['ok'] && $absenden('192.0.2.22')->data['ok'] && praxisherz_anfragen_zahl() === 4, 'mehrere Absendungen überschreiben sich nicht');
$a3 = $abholen([$idB, $idC]);
check(count($a3['anfragen']) === 2 && $a3['offen'] === 2 && !array_intersect([$idA, $idB, $idC], array_column($a3['anfragen'], 'id')), 'Quittung löscht genau das Quittierte');
$a4 = $abholen(array_column($a3['anfragen'], 'id'));
check($a4['anfragen'] === [] && $a4['offen'] === 0 && !preg_grep('/^praxisherz_afe_/', array_keys(wp_optionen())), 'alles abgeholt');
// Speichert die Datenbank nicht, gibt es keine Bestätigung (früher: Erfolg gemeldet, Anfrage weg).
$echt = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class extends Wpdb_Nachbau { public function query($sql) { return strpos((string)$sql, 'praxisherz_afe_') !== false && strpos((string)$sql, 'INSERT') === 0 ? false : parent::query($sql); } };
$r = $absenden('192.0.2.23');
$GLOBALS['wpdb'] = $echt;
check($r->status === 503 && $r->data['ok'] === false && str_contains($r->data['message'], 'nicht gespeichert'), 'ohne Speichern keine Bestätigung');
// Deinstallation nimmt auch die eigenen Zeilen mit
praxisherz_anfrage_speichern($paket, $jetzt);
check(praxisherz_anfragen_zahl() === 1 && count(preg_grep('/^praxisherz_af[etz]_/', array_keys(wp_optionen()))) > 1, 'Zeilen vor der Deinstallation');
foreach (['bwe_', 'bwt_', 'bwf_'] as $x) praxisherz_ablage_neu('praxisherz_' . $x . str_repeat('a', 16), sprintf('%010d', $jetzt) . ':{}');      // eine nicht abgeholte Bewerbung
$geheimVorher = praxisherz_anfrage_geheim(); $schluesselVorher = praxisherz_hinweise_schluessel();
praxisherz_hinweise_entfernen();
check(!preg_grep('/^praxisherz_/', array_keys(wp_optionen())), 'Deinstallation entfernt alle Zeilen: ' . json_encode(array_values(preg_grep('/^praxisherz_/', array_keys(wp_optionen())))));
update_option('praxisherz_anfrage_geheim', $geheimVorher); update_option('praxisherz_hinweise_schluessel', $schluesselVorher);
// Das Plugin muss mit PHP 7.4 laufen: keine neueren Sprachmittel in der Ablage
$quelle = (string)file_get_contents(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php');
check(!preg_match('/\b(str_contains|str_starts_with|str_ends_with|array_is_list)\(|\?->|\bmatch\s*\(/', $quelle), 'Plugin ohne Sprachmittel ab PHP 8');
unset($_SERVER['REMOTE_ADDR']);
check(praxisherz_anfrage_netz('2001:db8:1:2::1') === praxisherz_anfrage_netz('2001:db8:1:2:9::1') && praxisherz_anfrage_netz('::ffff:192.0.2.7') === '192.0.2.7'
    && praxisherz_anfrage_netz('192.0.2.7') === '192.0.2.7' && praxisherz_anfrage_netz('2001:db8:1:3::1') !== praxisherz_anfrage_netz('2001:db8:1:2::1'), 'IPv6: ein /64 ist ein Anschluss');
// Prüfsumme des Anschlusses: hängt am Salz aus der wp-config.php, mit den Werten der Datenbank allein ist sie nicht nachzurechnen. Tickets bleiben davon unberührt.
$a = praxisherz_anfrage_anschluss('192.0.2.7', $jetzt);
$tk = praxisherz_anfrage_ticket($jetzt - 30);
$nurDb = substr(hash_hmac('sha256', '192.0.2.7|' . gmdate('Y-m-d', $jetzt), praxisherz_anfrage_geheim()), 0, 24);
$GLOBALS['wp_salz'] = 'anderes';
check($a !== $nurDb && praxisherz_anfrage_anschluss('192.0.2.7', $jetzt) !== $a, 'Anschluss nicht allein aus der Datenbank berechenbar');
check(praxisherz_anfrage_pruefen(['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $paket], $jetzt, '192.0.2.7')[0] === 'ok', 'Ticket gilt auch nach einem neuen Salz');
unset($GLOBALS['wp_salz']);
check(praxisherz_anfrage_anschluss('192.0.2.7', $jetzt) === $a, 'gleicher Anschluss, gleiche Prüfsumme');

// ---- Formular und schwebender Knopf ----
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]);
$form = ($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])();
check(str_contains($form, 'data-schluessel="' . $fh['schluessel'] . '"') && str_contains($form, 'data-route="https://www.example.org/?rest_route=/praxisherz/v1"')
    && substr_count($form, 'name="art"') === 3 && substr_count($form, 'class="ph-af-sym"') >= 6 && str_contains($form, 'name="webseite" tabindex="-1"') && str_contains($form, 'name="einwilligung" required')
    && str_contains($form, 'data-art="ueberweisung"') && str_contains($form, 'Im Notfall 112'), 'Formular');
// Ohne laufendes Skript lässt sich nichts eintragen und nichts absenden; der Hinweis steht über den Kacheln.
check(formular_offen($form) === [] && strpos($form, '<noscript>') < strpos($form, 'ph-af-kacheln'), 'ohne Skript gesperrt: ' . json_encode(formular_offen($form)));
check(preg_match('/<form class="ph-af" id="[^"]+" method="post" autocomplete="off">/', $form) === 1, 'Eingaben bietet der Browser später nicht wieder an');
check(preg_match('/name="vorname"[^>]*autocomplete="given-name"/', $form) === 1 && preg_match('/<(?:input|textarea)[^>]*name="(?:med_name|grund|nachricht)"[^>]*autocomplete/', $form) === 0, 'Name und Telefon darf der Browser weiter ausfüllen');
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, '<span class="ph-lang">Rezept · Überweisung · Anfrage</span><span class="ph-kurz">Anfrage</span></button>') && str_contains($fuss, '<dialog class="ph-af-fenster"') && !str_contains($fuss, 'Termin buchen'), 'Knopf und Fenster');
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['rezept', 'ueberweisung'], 'knopf' => true, 'termin' => 'https://termine.example.org/praxis?a=1&b=2']);
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, '<span class="ph-lang">Termin · Rezept · Überweisung</span><span class="ph-kurz">Termin &amp; Anfrage</span></button></div><dialog') && substr_count($fuss, 'href="https://termine.example.org/praxis?a=1&amp;b=2" target="_blank" rel="noopener"') === 2
    && str_contains($fuss, 'class="ph-af-neu">+ Weiteres Anliegen') && str_contains($fuss, '+ weitere Überweisung') && str_contains($fuss, 'data-max="' . Anfragen::MAX_UEBERWEISUNGEN . '"')
    && substr_count($fuss, 'type="checkbox" name="art"') === 2 && str_contains($fuss, 'form="ph-af-f-form"') && str_contains($fuss, '<form class="ph-af" id="ph-af-f-form"'), 'Kacheln mit Termin (neue Seite), mehrere Überweisungen, weiteres Anliegen');
check(!str_contains($fuss, 'ph-af-feedback'), 'ohne Bewertung keine Kachel Feedback');
check(formular_offen($fuss) === [], 'auch das Fenster gesperrt');
update_option('praxisherz_bewertung', ['link' => 'https://briefkasten.example.org/b#' . str_repeat('A', 22) . '.h', 'text' => 'Praxis bewerten', 'knopf' => false]);
$mitFb = ($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])();
check(str_contains($mitFb, 'class="ph-af-kachel ph-af-feedback" href="https://briefkasten.example.org/b#' . str_repeat('A', 22) . '.h" target="_blank" rel="noopener nofollow"') && str_contains($mitFb, '<b>Praxis bewerten'), 'Kachel Feedback zur anonymen Bewertung');
delete_option('praxisherz_bewertung');
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => [], 'knopf' => true, 'termin' => 'https://termine.example.org/praxis']);
$nur = ($GLOBALS['wp_kurzcodes']['praxisherz_anfrage'])();
check(str_contains($nur, 'Termin buchen') && !str_contains($nur, '<form'), 'nur Terminbuchung: Kachel ohne Formular');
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
// Knöpfe unten (ab 0.22.0): ein Behälter, das Fenster daneben; freigehaltene Höhe = Text des schwebenden Knopfs
check(praxisherz_unten() === '<div class="ph-unten" data-platz="Wie war b es /b ?">' . $fuss . '</div>', 'nur Bewerten: kein Fenster');
update_option('praxisherz_anfrage', ['schluessel' => $fh['schluessel'], 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]);
check(str_starts_with(praxisherz_unten(), '<div class="ph-unten" data-platz="Anfrage"><button') && str_contains(praxisherz_unten(), $fuss . '</div><dialog'), 'beide Knöpfe im Behälter, Fenster daneben');
update_option('praxisherz_texte', ['af_knopf' => 'Online & "Anfrage"']);
check(str_contains(praxisherz_unten(), 'data-platz="Online &amp; &quot;Anfrage&quot;"') && !str_contains(praxisherz_unten(), 'ph-kurz') && str_contains(praxisherz_unten(), '<span>Online &amp; &quot;Anfrage&quot;</span>'), 'eigener Text gilt auch am Handy, maskiert');
delete_option('praxisherz_texte');
delete_option('praxisherz_anfrage');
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
$server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']],
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'PATH' => '/usr/bin:/bin', 'PHP_CLI_SERVER_WORKERS' => '6']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
$st = Homepage::uebertragen($k);
check($st['ok'], 'übertragen: ' . json_encode($st));
$wp = json_decode((string)file_get_contents($optionen), true);
check(($wp['praxisherz_anfrage']['schluessel'] ?? '') === Anfragen::schluessel($k)['oeffentlich'], 'Schlüssel der Online-Anfrage in WordPress (hybrid angenommen)');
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
[$code, $a] = $http('POST', '/anfrage', ['ticket' => $tkAlt, 'zahl' => rechnen($tkAlt, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => im_browser($rezept, Anfragen::schluessel($k)['oeffentlich'])]);
check($code === 200 && $a['ok'] && preg_match('/^[0-9A-F]{6}$/', $a['nummer']) === 1, 'Anfrage angenommen: ' . json_encode($a));
$wp = json_decode((string)file_get_contents($optionen), true);
$zeilen = fn(): array => preg_grep('/^praxisherz_afe_[0-9a-f]{16,32}$/', array_keys(json_decode((string)file_get_contents($optionen), true)));
check(count($zeilen()) === 1 && !isset($wp['praxisherz_anfragen']) && !str_contains(json_encode($wp), 'Mustermann'), 'in WordPress nur Geheimtext, als eigene Zeile');
// ohne Telefon: liegen lassen
$s = Anfragen::abholen($k);
check(!$s['ok'] && str_contains($s['meldung'], 'Telefon') && count($zeilen()) === 1, 'ohne Telefon bleibt die Anfrage');
check((Anfragen::hinweise('/homepage')[0]['stufe'] ?? '') === 'err', 'Hinweis bei Störung');
// Telefon stellt seinen öffentlichen Schlüssel bereit (wie Vorgaenge::einsammeln)
$tel = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents("$dir/austausch/telefon-schluessel.pem", openssl_pkey_get_details($tel)['key']);
$s = Anfragen::abholen($k);
check($s['ok'] && $s['neu'] === 1 && $s['verworfen'] === 0 && Anfragen::hinweise('/homepage') === [], 'abgeholt: ' . json_encode($s));
check($zeilen() === [], 'in WordPress nach dem Abholen gelöscht');
$dateien = glob("$dir/austausch/anfragen/*.json.enc");
check(count($dateien) === 1 && preg_match('/^\d{8}_\d{6}_web-[0-9a-f]{12}\.json\.enc$/', basename($dateien[0])) === 1 && decoct(fileperms($dateien[0]) & 0777) === '660', 'für das Telefon abgelegt: ' . json_encode($dateien));
$w = json_decode((string)file_get_contents($dateien[0]), true);
check($w['v'] === 2 && !str_contains((string)file_get_contents($dateien[0]), 'Mustermann'), 'für das Telefon verschlüsselt');
openssl_private_decrypt(base64_decode($w['ek']), $sk, $tel, OPENSSL_PKCS1_OAEP_PADDING);
$klar = json_decode((string)openssl_decrypt(base64_decode($w['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($w['iv']), base64_decode($w['tag']), 'praxisherz-vorgang-v2'), true);
check($klar['typ'] === 'rezeptbestellung' && $klar['payload']['nachname'] === 'Mustermann' && $klar['payload']['quelle'] === 'homepage', 'Telefon kann lesen: ' . json_encode($klar, JSON_UNESCAPED_UNICODE));
// Unsinn (anderer Schlüssel) wird verworfen und gelöscht – hier in der früheren Ablage (eine Liste), die das Plugin beim Abholen übernimmt
$opt = json_decode((string)file_get_contents($optionen), true);
$fremdPub = base64_encode((string)base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', openssl_pkey_get_details($fremd)['key'])));
$opt['praxisherz_anfragen'] = ['00112233445566778899aabbccddeeff' => ['zeit' => time(), 'paket' => im_browser($rezept, $fremdPub)]];
file_put_contents($optionen, json_encode($opt));
$s = Anfragen::abholen($k);
check($s['ok'] && $s['neu'] === 0 && $s['verworfen'] === 1 && $zeilen() === [] && !array_key_exists('praxisherz_anfragen', json_decode((string)file_get_contents($optionen), true)), 'unlesbare Anfrage aus der früheren Ablage übernommen, verworfen, gelöscht: ' . json_encode($s));
check(count(Anfragen::verworfen()) === 1 && Anfragen::verworfen()[0]['grund'] === 'nicht lesbar oder beschädigt', 'Grund des Verwerfens gemerkt (ohne Inhalt)');
$karte = (new ReflectionMethod(PraxisherzHomepage\Ansicht::class, 'anfrageKarte'))->invoke(null);
check(str_contains($karte, 'Verworfen in den letzten 30 Tagen: <b>1</b> (1× nicht lesbar oder beschädigt') && str_contains($karte, 'Bitte prüfen'), 'Einrichtung zeigt Verworfene');
// ---- Gleichzeitig: mehrere Arbeitsprozesse des Servers (PHP_CLI_SERVER_WORKERS), Anfragen wirklich parallel ----
$parallel = function (array $koerper) use ($port): array {
    $mh = curl_multi_init();
    $hs = [];
    foreach ($koerper as $kk) {
        $c = curl_init("http://127.0.0.1:$port/?rest_route=/praxisherz/v1/anfrage");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => json_encode($kk), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 30]);
        curl_multi_add_handle($mh, $c);
        $hs[] = $c;
    }
    do { $st = curl_multi_exec($mh, $laeuft); if ($laeuft) curl_multi_select($mh, 1.0); } while ($laeuft && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $c) { $out[] = [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode((string)curl_multi_getcontent($c), true)]; curl_multi_remove_handle($mh, $c); curl_close($c); }
    curl_multi_close($mh);
    return $out;
};
$geheimWp = json_decode((string)file_get_contents($optionen), true)['praxisherz_anfrage_geheim'];
$ticketFuer = function () use ($geheimWp): string { $t = (time() - 20) . '.' . bin2hex(random_bytes(8)); return $t . '.' . hash_hmac('sha256', $t, $geheimWp); };
$sendung = function (string $tk) use ($rezept, $k): array { return ['ticket' => $tk, 'zahl' => rechnen($tk, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => im_browser($rezept, Anfragen::schluessel($k)['oeffentlich'])]; };
// Die Grenze je Anschluss zählt ab hier neu (bisher eine Anfrage von 127.0.0.1 in dieser Stunde): Zeilen der Plätze entfernen.
// Die Plätze gelten je volle Stunde: Kurz vor dem Wechsel erst die neue abwarten, sonst zählt die Grenze mittendrin von vorn.
if (3600 - time() % 3600 < 30) sleep(3601 - time() % 3600);
$o = json_decode((string)file_get_contents($optionen), true);
foreach (array_keys($o) as $name) if (str_starts_with((string)$name, 'praxisherz_afz_')) unset($o[$name]);
file_put_contents($optionen, json_encode($o));
// 1. Ein Ticket, eine gelöste Rechenaufgabe, acht gleichzeitige Absendungen: genau eine kommt durch.
$eine = $sendung($ticketFuer());
$erg = $parallel(array_fill(0, 8, $eine));
$okN = count(array_filter($erg, fn($e) => $e[0] === 200 && ($e[1]['ok'] ?? false) === true));
check($okN === 1 && count($zeilen()) === 1 && count(array_filter($erg, fn($e) => $e[0] === 400 && str_contains((string)($e[1]['message'] ?? ''), 'abgelaufen'))) === 7, 'ein Ticket gleichzeitig nur einmal: ' . json_encode(array_column($erg, 0)));
// 2. Acht gleichzeitige Absendungen mit eigenen Tickets vom selben Anschluss: höchstens 5 je Stunde (eine ist schon gezählt), und jede
//    bestätigte Anfrage ist gespeichert – keine überschreibt eine andere.
$erg = $parallel(array_map(fn() => $sendung($ticketFuer()), range(1, 8)));
$okN = count(array_filter($erg, fn($e) => $e[0] === 200 && ($e[1]['ok'] ?? false) === true));
check($okN === 4 && count($zeilen()) === 5, 'Grenze je Anschluss hält auch gleichzeitig, jede bestätigte Anfrage ist gespeichert: ' . $okN . ' bestätigt, ' . count($zeilen()) . ' gespeichert');
check(count(array_filter($erg, fn($e) => $e[0] === 400 && str_contains((string)($e[1]['message'] ?? ''), 'viele Anfragen'))) === 4, 'die übrigen bekommen die Meldung zur Grenze');
// 3. Abholen, während weitere Anfragen eingehen: alles kommt an, nichts doppelt, am Ende ist WordPress leer.
$o = json_decode((string)file_get_contents($optionen), true);
foreach (array_keys($o) as $name) if (str_starts_with((string)$name, 'praxisherz_afz_')) unset($o[$name]);
file_put_contents($optionen, json_encode($o));
$vorher = count(glob("$dir/austausch/anfragen/*.json.enc"));
$mh = curl_multi_init();
$hs = [];
foreach (range(1, 4) as $i) {
    $c = curl_init("http://127.0.0.1:$port/?rest_route=/praxisherz/v1/anfrage");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => json_encode($sendung($ticketFuer())), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 30]);
    curl_multi_add_handle($mh, $c);
    $hs[] = $c;
}
curl_multi_exec($mh, $laeuft);               // Absendungen sind unterwegs …
$s = Anfragen::abholen($k);                  // … während der Praxisserver abholt und quittiert
do { $st = curl_multi_exec($mh, $laeuft); if ($laeuft) curl_multi_select($mh, 1.0); } while ($laeuft && $st === CURLM_OK);
$best = 0;
foreach ($hs as $c) { $best += (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 ? 1 : 0; curl_multi_remove_handle($mh, $c); curl_close($c); }
curl_multi_close($mh);
$s2 = Anfragen::abholen($k);
check($s['ok'] && $s2['ok'] && $best === 4 && $s['neu'] + $s2['neu'] === 9 && $zeilen() === [] && count(glob("$dir/austausch/anfragen/*.json.enc")) === $vorher + 9,
    'Abholen neben neuen Absendungen: nichts verloren, nichts doppelt (' . $s['neu'] . ' + ' . $s2['neu'] . ' von 9, ' . $best . ' bestätigt)');
// ---- Öffentlicher Schlüssel auf der Homepage: Praxisserver vergleicht bei jedem Abholen ----
$wpLesen = static fn(): array => json_decode((string)file_get_contents($optionen), true);
$wpSetzen = static function (callable $f) use ($optionen, $wpLesen): void { $o = $wpLesen(); $f($o); file_put_contents($optionen, json_encode($o)); };
$eigen = Anfragen::schluessel($k)['oeffentlich'];
check($wpLesen()['praxisherz_anfrage']['schluessel'] === $eigen && Homepage::schluesselFremd() === null && Homepage::schluesselHinweise('/homepage') === [], 'eigener Schlüssel: keine Meldung');
$stand = Speicher::wert('stand');
$vorhin = json_encode(['zeit' => 1000] + json_decode($stand, true));
Speicher::setzen('stand', $vorhin);
Anfragen::abholen($k);
check(Speicher::wert('stand') === $vorhin, 'Schlüssel stimmt: keine neue Übertragung');
$wpSetzen(function (array &$o) use ($fremdPub) { $o['praxisherz_anfrage']['schluessel'] = $fremdPub; });
$s = Anfragen::abholen($k);
$f = Homepage::schluesselFremd();
check($s['ok'] && $f !== null && $f['was'] === ['anfrage'] && $wpLesen()['praxisherz_anfrage']['schluessel'] === $eigen, 'ausgetauschter Schlüssel erkannt und sofort ersetzt');
check((Homepage::schluesselHinweise('/homepage')[0]['stufe'] ?? '') === 'err' && mb_strlen(Homepage::schluesselHinweise('/homepage')[0]['text']) <= 200, 'rot gemeldet: ' . json_encode(Homepage::schluesselHinweise('/homepage'), JSON_UNESCAPED_UNICODE));
Anfragen::abholen($k);
check(Homepage::schluesselFremd() === $f, 'Meldung bleibt, bis sie jemand schließt');
$wpSetzen(function (array &$o) use ($fremdPub) { $o['praxisherz_anfrage']['schluessel'] = $fremdPub; });
Anfragen::abholen($k);
check($wpLesen()['praxisherz_anfrage']['schluessel'] === $eigen, 'auch beim nächsten Mal sofort ersetzt (keine Pause)');
Homepage::schluesselGesehen();
// Schlüssel auf der Homepage weg (Plugin neu eingerichtet): still neu übertragen, höchstens alle 15 Minuten
Speicher::setzen('schluessel_versuch', '');
$wpSetzen(function (array &$o) { unset($o['praxisherz_anfrage']); });
Anfragen::abholen($k);
check(($wpLesen()['praxisherz_anfrage']['schluessel'] ?? '') === $eigen && Homepage::schluesselFremd() === null, 'fehlender Schlüssel: neu übertragen, keine Warnung');
$wpSetzen(function (array &$o) { unset($o['praxisherz_anfrage']); });
Anfragen::abholen($k);
check(!isset($wpLesen()['praxisherz_anfrage']), 'nicht jede Minute');
Speicher::setzen('schluessel_versuch', '');
// „Signaturschlüssel neu lernen“ in WordPress: Der Praxisserver merkt es beim Abholen und überträgt von selbst
$wpSetzen(function (array &$o) { unset($o['praxisherz_hinweise_signaturschluessel']); });
Anfragen::abholen($k);
check(($wpLesen()['praxisherz_hinweise_signaturschluessel'] ?? '') === Homepage::signaturPaar($k)[1] && isset($wpLesen()['praxisherz_anfrage']), 'Signaturschlüssel von selbst neu gelernt');
// Online-Anfrage ausgeschaltet: Dort steht kein Schlüssel, und das ist richtig so.
$einst = Speicher::wert('anfrage');
Anfragen::speichern($k, false, false, []);
check(Homepage::uebertragen($k)['ok'] && !isset($wpLesen()['praxisherz_anfrage']), 'ausgeschaltet');
Speicher::setzen('schluessel_versuch', '');
Anfragen::abholen($k);
check(Speicher::wert('schluessel_versuch') === '' && Homepage::schluesselFremd() === null, 'ausgeschaltet: nichts neu übertragen');
$wpSetzen(function (array &$o) use ($fremdPub) { $o['praxisherz_anfrage'] = ['schluessel' => $fremdPub, 'arten' => ['rezept'], 'knopf' => true, 'termin' => '']; });
Anfragen::abholen($k);
check(Homepage::schluesselFremd() !== null && !isset($wpLesen()['praxisherz_anfrage']), 'Formular mit fremdem Schlüssel trotz „aus“: gemeldet und entfernt');
Homepage::schluesselGesehen();
Speicher::setzen('anfrage', $einst);
check(Homepage::uebertragen($k)['ok'], 'wieder an');
// Ältere Plugins melden keinen Prüfwert: nichts zu vergleichen
Homepage::schluesselPruefen($k, 'anfrage', ['ok' => true, 'anfragen' => []]);
check(Homepage::schluesselFremd() === null && Speicher::wert('schluessel_versuch') !== '', 'ohne Prüfwert keine Meldung');
// Abholen ohne gültige Unterschrift lehnt WordPress ab
[$code] = $http('POST', '/anfragen', ['zeit' => time(), 'quittung' => []]);
check($code === 403, 'Abholen nur mit Unterschrift');
$html = \PraxisherzHomepage\Ansicht::einrichtung('');
check(str_contains($html, 'id="anfrage"') && str_contains($html, 'name="arten[]" value="ueberweisung" checked') && str_contains($html, 'Zuletzt abgeholt'), 'Einrichtungsseite');
echo "Online-Anfrage: alle Tests bestanden.\n";
