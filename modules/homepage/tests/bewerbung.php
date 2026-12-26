<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Stellen und Bewerbungen. Stellen aus dem Austauschordner (wie vom Modul Personal), Anzeige im Plugin (nachgebautes WordPress,
// Kurzcode mit JobPosting), Verschlüsselung im Browser (anfrage.js unter Node), Hochladen in Teilen an WordPress (php -S), Abholen und Ablage
// für das Modul Personal. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Anfragen, Bewerbungen, Homepage, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function rechnen(string $ticket, int $bits): string {
    for ($n = 0; ; $n++) if (praxisherz_anfrage_pow_ok($ticket, (string)$n, $bits)) return (string)$n;
}
/** Bewerbung wie im Browser verschlüsseln (anfrage.js unter Node, Eingabe über stdin wegen der Größe). */
function im_browser(array $angaben, array $dateien, string $schluessel): array {
    $js = 'const a = require(process.argv[1]); let e = ""; process.stdin.on("data", d => e += d).on("end", () => { const x = JSON.parse(e);'
        . ' a.bewerbungVerschluesseln(x.angaben, x.dateien.map(d => ({name: d.name, inhalt: Uint8Array.from(Buffer.from(d.inhalt, "base64"))})), x.schluessel)'
        . '.then(v => process.stdout.write(JSON.stringify({paket: v.paket, dateien: v.dateien.map(d => Buffer.from(d).toString("base64"))})), f => { console.error(f); process.exit(1); }); });';
    $p = proc_open(['node', '-e', $js, dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr);
    fwrite($rohr[0], json_encode(['angaben' => $angaben, 'dateien' => array_map(fn($d) => ['name' => $d[0], 'inhalt' => base64_encode($d[1])], $dateien), 'schluessel' => $schluessel]));
    fclose($rohr[0]);
    $aus = stream_get_contents($rohr[1]);
    $fehler = stream_get_contents($rohr[2]);
    check(proc_close($p) === 0, 'node: ' . $fehler);
    $j = json_decode((string)$aus, true);
    $j['dateien'] = array_map('base64_decode', $j['dateien']);
    return $j;
}

$dir = sys_get_temp_dir() . '/hp-bewerbung-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
mkdir("$dir/personal", 0770, true);      // nur der Austauschordner, wie ihn die Basis anlegt; den Unterordner legt das Modul selbst an
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
Bewerbungen::$austausch = "$dir/fehlt";
ini_set('error_log', "$dir/fehler.log");
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    Speicher::zuruecksetzen();
    if (!getenv("BEHALTEN")) exec("rm -r " . escapeshellarg($dir)); else fwrite(STDERR, $dir . "\n");
});
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");

check(Bewerbungen::MAX_DATEIEN === PRAXISHERZ_BEWERBUNG_DATEIEN && Bewerbungen::MAX_DATEI === PRAXISHERZ_BEWERBUNG_DATEI && Bewerbungen::TEIL === PRAXISHERZ_BEWERBUNG_TEIL, 'Grenzen gleich in Modul und Plugin');

// ---- Stellen aus dem Austauschordner ----
check(!Bewerbungen::da() && Bewerbungen::stellen() === [] && Bewerbungen::fuerHomepage($k) === null && Speicher::wert('bewerbung_geheim') === '', 'ohne Modul Personal nichts');
Bewerbungen::$austausch = "$dir/personal";
check(Bewerbungen::fuerHomepage($k) === null, 'ohne Stellen nichts (und kein Schlüssel)');
$stelle = ['id' => 4, 'titel' => 'Medizinische Fachangestellte (m/w/d)', 'art' => 'mfa', 'umfang' => 'voll_teil', 'arbeitszeit' => ['FULL_TIME', 'PART_TIME', 'X'],
    'stunden' => '20–38 Stunden', 'beginn' => '2027-04-01', 'bis' => '', 'seit' => '2027-03-01', 'text' => "Wir suchen Verstärkung.\nGern auch Wiedereinstieg.",
    'aufgaben' => ['Empfang', 'Labor'], 'profil' => ['Ausbildung als MFA'], 'bieten' => ['Tarif', '<b>nett</b>'], 'kontakt' => 'Dr. med. Erika Beispiel'];
file_put_contents("$dir/personal/stellen.json", json_encode(['format' => 1, 'stellen' => [$stelle, ['id' => 'x', 'titel' => 'kaputt'], ['id' => 5, 'titel' => '', 'art' => 'mfa']]]));
$st = Bewerbungen::stellen();
check(count($st) === 1 && $st[0]['arbeitszeit'] === ['FULL_TIME', 'PART_TIME'] && $st[0]['text'] === "Wir suchen Verstärkung.\nGern auch Wiedereinstieg.", 'Stellen geprüft');
Bewerbungen::praxisMerken(['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Beispielweg 1', 'city' => '12345 Musterstadt']);
check(Bewerbungen::praxis() === ['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Beispielweg 1', 'plz' => '12345', 'ort' => 'Musterstadt'], 'Praxis gemerkt');
$fh = Bewerbungen::fuerHomepage($k);
check(is_array($fh) && $fh['schluessel'] === Anfragen::schluessel($k, 'bewerbung')['oeffentlich'] && Speicher::wert('bewerbung_geheim') !== '' && Speicher::wert('anfrage_geheim') === '', 'eigenes Schlüsselpaar für Bewerbungen');
$p1 = Bewerbungen::pruefwert();
file_put_contents("$dir/personal/stellen.json", json_encode(['format' => 1, 'stellen' => [['titel' => 'MFA'] + $stelle]]));
check(Bewerbungen::pruefwert() !== $p1 && Bewerbungen::abgleich($k) === 'Homepage nicht eingerichtet', 'Änderung erkannt');
file_put_contents("$dir/personal/stellen.json", json_encode(['format' => 1, 'stellen' => [$stelle]]));

// ---- Plugin: Bereinigen, Liste, Einzelansicht mit JobPosting ----
check(praxisherz_stellen_bereinigen(['schluessel' => 'kaputt', 'stellen' => [$stelle]]) === null && praxisherz_stellen_bereinigen(['stellen' => []] + $fh) === null, 'Unsinn abgelehnt');
update_option('praxisherz_stellen', praxisherz_stellen_bereinigen($fh));
$kurz = $GLOBALS['wp_kurzcodes']['praxisherz_stellen'];
$o = $kurz([]);
check(str_contains($o, 'Offene Stellen') && str_contains($o, '?ph_stelle=4') && str_contains($o, 'Vollzeit oder Teilzeit, 20–38 Stunden · ab 01.04.2027') && str_contains($o, '>Bewerbung schicken</a>') && !str_contains($o, 'JobPosting'), 'Liste');
$_GET['ph_stelle'] = '4';
$o = $kurz([]);
unset($_GET['ph_stelle']);
check(str_contains($o, '"@type":"JobPosting"') && str_contains($o, '"employmentType":["FULL_TIME","PART_TIME"]') && str_contains($o, '"postalCode":"12345"') && str_contains($o, '"datePosted":"2027-03-01"')
    && str_contains($o, '&lt;b&gt;nett&lt;/b&gt;') && !str_contains($o, '<b>nett</b>') && str_contains($o, 'class="ph-anfrage ph-bewerbung"') && str_contains($o, 'data-stelle="4"'), 'Einzelansicht mit JobPosting und Formular');
preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $o, $ld);
check(isset($ld[1]) && !str_contains($ld[1], '<') && json_decode($ld[1], true)['hiringOrganization']['name'] === 'Praxis Dr. med. Erika Beispiel', 'JSON-LD ohne spitze Klammern, lesbar');
// Stellen, die noch ein älteres Plugin gespeichert hat (ohne Art und Knopf): Seite bleibt lesbar
$altes = praxisherz_stellen_bereinigen($fh);
unset($altes['stellen'][0]['art'], $altes['stellen'][0]['knopf'], $altes['lehre']);
update_option('praxisherz_stellen', $altes);
$_GET['ph_stelle'] = '4';
check(str_contains($kurz([]), 'Bewerbung schicken') && str_contains($kurz([]), '<form'), 'ältere gespeicherte Stelle: Ansicht');
unset($_GET['ph_stelle']);
check(str_contains($kurz([]), '>Bewerbung schicken</a>'), 'ältere gespeicherte Stelle: Liste');
update_option('praxisherz_stellen', praxisherz_stellen_bereinigen($fh));
$_GET['ph_stelle'] = '99';
check(!str_contains($kurz([]), 'JobPosting') && str_contains($kurz([]), '?ph_stelle=4'), 'unbekannte Stelle: Liste');
unset($_GET['ph_stelle']);
update_option('praxisherz_stellen', praxisherz_stellen_bereinigen(['stellen' => [['bis' => '2020-01-01'] + $stelle]] + $fh));
check(str_contains($kurz([]), 'Zurzeit sind keine Stellen ausgeschrieben'), 'abgelaufene Stelle nicht gezeigt');

// ---- Lehrpraxis: Bereinigen, Listen, Ansicht mit passenden Fragen ----
$montag = static fn(int $n): string => date('Y-m-d', (int)strtotime(($n + 1) . ' weeks', (int)strtotime('monday this week 12:00:00')));
$tag = static fn(string $d): string => date('d.m.Y', (int)strtotime("$d 12:00:00"));
$platz = static fn(string $art, string $titel, string $zeitraum): array => ['art' => $art, 'titel' => $titel, 'text' => "Kommen Sie zu uns.\n<b>Gern</b>", 'knopf' => 'Bewerbung schicken', 'zeitraum' => $zeitraum];
$lehre = ['plaetze' => [$platz('famulatur', 'Famulatur', 'wochen'), $platz('pj', 'Praktisches Jahr (PJ)', 'text'), $platz('famulatur', 'doppelt', 'text'), ['art' => 'x', 'titel' => 'kaputt'], 'x'],
    'wochen' => [$montag(3), $montag(-2), $montag(0), date('Y-m-d', (int)strtotime($montag(1) . ' 12:00:00 +1 day')), '2027-13-01', 7, $montag(3)]];
file_put_contents("$dir/personal/stellen.json", json_encode(['format' => 1, 'stellen' => [], 'lehre' => $lehre]));
$le = Bewerbungen::lehre();
check(array_column($le['plaetze'], 'art') === ['famulatur', 'pj'] && $le['wochen'] === [$montag(-2), $montag(0), $montag(3)], 'Lehrplätze und Montage geprüft: ' . json_encode($le));
$nurLehre = Bewerbungen::fuerHomepage($k);
$bereinigt = praxisherz_stellen_bereinigen(['lehre' => $lehre] + $nurLehre);
check($nurLehre['stellen'] === [] && $bereinigt['lehre'] === $nurLehre['lehre'], 'Plugin bereinigt genauso');
update_option('praxisherz_stellen', $bereinigt);
$nurStudium = $GLOBALS['wp_kurzcodes']['praxisherz_lehrpraxis'];
$o = $kurz([]);
check(str_contains($o, 'Zurzeit sind keine Stellen ausgeschrieben') && str_contains($o, '<h2>Lehrpraxis</h2>') && str_contains($o, 'nächste freie Woche ab ' . $tag($montag(0))) && str_contains($o, '<small>auf Anfrage</small>')
    && str_contains($o, 'href="/stellen/?ph_platz=famulatur#ph-bewerben"') && !str_contains($kurz(['lehrpraxis' => 'nein']), 'Lehrpraxis'), 'Lehrpraxis unter den Stellen: ' . $o);
check(str_contains($nurStudium([]), 'Praktisches Jahr (PJ)') && !str_contains($nurStudium([]), 'Stellen ausgeschrieben'), 'eigener Kurzcode');
$_GET['ph_platz'] = 'famulatur';
$o = $nurStudium([]);
check($o === str_replace('ph-bw' . ($GLOBALS['praxisherz_stellen_nr'] + 1), 'ph-bw' . $GLOBALS['praxisherz_stellen_nr'], $kurz([])), 'Ansicht in beiden Kurzcodes');
check(!str_contains($o, 'JobPosting') && str_contains($o, '&lt;b&gt;Gern') && str_contains($o, 'data-stelle="0" data-platz="famulatur"') && str_contains($o, 'Die wievielte Famulatur ist es?') && str_contains($o, 'Ihre persönlichen Ziele')
    && str_contains($o, 'data-hoechstens="6"') && substr_count($o, 'name="wochen"') === 2 && !str_contains($o, $montag(-2)) && !str_contains($o, 'name="zeitraum"') && preg_match('/name="telefon"[^>]* required/', $o) === 1 && preg_match('/name="uni"[^>]* required/', $o) === 1
    && !str_contains($o, 'name="fach"') && str_contains($o, 'für diese Bewerbung und die Planung'), 'Formular Famulatur: ' . $o);
$_GET['ph_platz'] = 'pj';
$o = $nurStudium([]);
check(str_contains($o, 'name="zeitraum"') && !str_contains($o, 'name="wochen"') && !str_contains($o, 'name="famulatur"') && !str_contains($o, 'name="ziele"'), 'Formular PJ: Zeitraum als Text');
$_GET['ph_platz'] = 'block';
check(!str_contains($nurStudium([]), '<form'), 'ausgeschalteter Lehrplatz: Liste');
unset($_GET['ph_platz']);
delete_option('praxisherz_stellen');
check(praxisherz_stellen_bereinigen(['lehre' => ['plaetze' => []]] + $nurLehre) === null && str_contains($nurStudium([]), 'keine Lehrplätze'), 'ohne alles nichts');

// ---- Ärztliche Stellen: zusätzliche Fragen ----
update_option('praxisherz_stellen', praxisherz_stellen_bereinigen(['stellen' => [['id' => 6, 'art' => 'wba', 'titel' => 'Weiterbildung', 'knopf' => 'Melden Sie sich'] + $stelle, ['id' => 7, 'art' => 'arzt'] + $stelle, $stelle]] + $fh));
$felder = static function (int $id) use ($kurz): array {
    $_GET['ph_stelle'] = (string)$id;
    $h = $kurz([]);
    check(formular_offen($h) === [] && str_contains($h, '<noscript>') && preg_match('/<form class="ph-bw" method="post" autocomplete="off"/', $h) === 1, 'ohne Skript gesperrt: ' . json_encode(formular_offen($h)));
    preg_match_all('/<(?:input|select|textarea)[^>]* name="([a-z]+)"/', $h, $m);
    unset($_GET['ph_stelle']);
    return array_values(array_intersect(['fach', 'monate', 'ab', 'umfang', 'ziele', 'uni', 'nachricht'], $m[1]));
};
check($felder(6) === ['fach', 'monate', 'ab', 'umfang', 'ziele', 'nachricht'] && $felder(7) === ['fach', 'ab', 'umfang', 'nachricht'] && $felder(4) === ['nachricht'] && str_contains($kurz([]), '>Melden Sie sich</a>'), 'Fragen je Art der Stelle');
delete_option('praxisherz_stellen');

// ---- Keine Internetadressen: gleiche Regel im Formular und im Modul Personal, gleiche Beispiele ----
$personal = dirname(__DIR__, 2) . '/personal';
require "$personal/src/Verdacht.php";
$beispiele = json_decode((string)file_get_contents("$personal/tests/links.json"), true);
$p = proc_open(['node', '-e', 'const a = require(process.argv[1]); process.stdout.write(JSON.stringify({l: JSON.parse(process.argv[2]).map(a.hatLink), q: a.LINK.source, f: a.LINK.flags, a: a.ADRESSE.source + a.ADRESSE.flags, g: a.GETRENNT.source + a.GETRENNT.flags}))',
    dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js', json_encode(array_merge($beispiele['links'], $beispiele['frei']))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr);
$js = json_decode((string)stream_get_contents($rohr[1]), true);
check(proc_close($p) === 0 && $js['l'] === array_merge(array_fill(0, count($beispiele['links']), true), array_fill(0, count($beispiele['frei']), false)), 'Beispiele im Formular: ' . json_encode($js['l']));
require "$personal/src/Lehrpraxis.php";
check(PRAXISHERZ_LEHRE_WAHL + ['pj' => 0] === \PraxisherzPersonal\Lehrpraxis::MAX_WUNSCH, 'gleiche Höchstzahl der Wochen im Formular und in Personal');
foreach ($beispiele as $art => $l) foreach ($l as $t) check(\PraxisherzPersonal\Verdacht::hatLink($t) === ($art === 'links'), "Beispiel $art in Personal: $t");
check('~' . str_replace('\/', '/', $js['q']) . '~iu' === \PraxisherzPersonal\Verdacht::LINK && $js['f'] === 'iu'
    && '~' . str_replace('\/', '/', $js['a']) === str_replace('~u', 'u', \PraxisherzPersonal\Verdacht::ADRESSE) && '~' . str_replace('\/', '/', $js['g']) === str_replace('~u', 'gu', \PraxisherzPersonal\Verdacht::GETRENNT), 'gleiche Regeln im Formular und in Personal');

// ---- Angaben nach dem Entschlüsseln ----
$roh = ['einwilligung' => true, 'k' => base64_encode(random_bytes(32)), 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'email' => 'lena@example.org', 'telefon' => 'mobil 0170', 'nachricht' => 'https://a.example https://b.example https://c.example'];
$m = Bewerbungen::pruefen(['platz' => 'famulatur', 'stelle' => 4, 'uni' => 'Universität Musterstadt', 'semester' => '7', 'adresse' => "Weg 1\n12345 Musterstadt", 'famulatur' => 2, 'ziele' => 'Ultraschall', 'wochen' => [$montag(3), 'x', $montag(0)], 'fach' => 'x'] + $roh)['meta'];
check($m['platz'] === 'famulatur' && $m['stelle'] === 0 && $m['famulatur'] === 2 && $m['wochen'] === [$montag(0), $montag(3)] && $m['zeitraum'] === '' && $m['telefon'] === 'mobil 0170' && !isset($m['fach']) && str_contains($m['nachricht'], 'https://c.example'), 'Lehrbewerbung geprüft, Internetadressen gehen an Personal weiter');
check(Bewerbungen::pruefen(['platz' => 'famulatur', 'email' => 'lena@@example.org'] + $roh)['meta']['email'] === 'lena@@example.org', 'ungültige E-Mail-Adresse geht mit an Personal');
$m = Bewerbungen::pruefen(['platz' => 'pj', 'famulatur' => 2, 'ziele' => 'x', 'zeitraum' => 'Herbst'] + $roh)['meta'];
check($m['famulatur'] === 0 && $m['ziele'] === '' && $m['zeitraum'] === 'Herbst' && $m['wochen'] === [], 'PJ ohne Famulatur und Ziele');
$m = Bewerbungen::pruefen(['platz' => 'x', 'stelle' => 6, 'fach' => 'Innere Medizin', 'monate' => 0, 'ab' => 'sofort', 'umfang' => 'x', 'uni' => 'x'] + $roh)['meta'];
check($m['platz'] === '' && $m['stelle'] === 6 && $m['fach'] === 'Innere Medizin' && $m['monate'] === 0 && !isset($m['umfang'], $m['uni']) && $m['telefon'] === '', 'ärztliche Stelle');
file_put_contents("$dir/personal/stellen.json", json_encode(['format' => 1, 'stellen' => [$stelle]]));

// ---- Echt: WordPress (php -S), Bewerbung aus dem Browser in Teilen, Abholen ----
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
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'PATH' => '/usr/bin:/bin']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
check(Homepage::uebertragen($k)['ok'], 'übertragen');
check(Bewerbungen::abgleich($k) === 'übertragen' && Bewerbungen::abgleich($k) === 'unverändert', 'Abgleich der Stellen');
$wp = json_decode((string)file_get_contents($optionen), true);
$pub = $wp['praxisherz_stellen']['schluessel'] ?? '';
check($pub === Anfragen::schluessel($k, 'bewerbung')['oeffentlich'] && ($wp['praxisherz_stellen']['stellen'][0]['id'] ?? 0) === 4, 'Stellen und Schlüssel in WordPress');
$http = function (string $methode, string $route, ?array $koerper = null) use ($port): array {
    $c = curl_init("http://127.0.0.1:$port/?rest_route=/praxisherz/v1$route");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode] + ($koerper !== null ? [CURLOPT_POSTFIELDS => json_encode($koerper), CURLOPT_HTTPHEADER => ['Content-Type: application/json']] : []));
    $a = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    return [$code, json_decode($a, true)];
};
[$code, $tk] = $http('GET', '/bewerbung/ticket');
check($code === 200 && $tk['ok'], 'Ticket geholt');
$ticket = function () use ($optionen): string {
    $wp = json_decode((string)file_get_contents($optionen), true);
    $t = (time() - 20) . '.' . bin2hex(random_bytes(8));
    return $t . '.' . hash_hmac('sha256', $t, $wp['praxisherz_anfrage_geheim']);
};
$lebenslauf = "%PDF-1.4\n% Lebenslauf Lea Muster\n" . random_bytes(1500000);
$zeugnis = "%PDF-1.7\n% Zeugnis\n";
$angaben = ['stelle' => 4, 'vorname' => 'Lea', 'nachname' => 'Muster', 'email' => 'lea@example.org', 'telefon' => '0151 00000001', 'nachricht' => "Guten Tag,\nich bewerbe mich gern.", 'einwilligung' => true];
$v = im_browser($angaben, [['Lebenslauf', $lebenslauf], ['Zeugnis', $zeugnis]], $pub);
check(strlen((string)base64_decode($v['paket']['ct'])) === 8192 + 16, 'Angaben auf feste Länge gebracht');
check(!str_contains(json_encode($v['paket']), 'Muster') && strlen($v['dateien'][0]) === strlen($lebenslauf) + 16 && !str_contains($v['dateien'][1], 'Zeugnis'), 'im Browser verschlüsselt');
$teile = array_map(fn($d) => (int)ceil(strlen($d) / PRAXISHERZ_BEWERBUNG_TEIL), $v['dateien']);
$t = $ticket();
[$code, $start] = $http('POST', '/bewerbung', ['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v['paket'], 'teile' => $teile]);
check($code === 200 && $start['ok'] && preg_match('/^[0-9a-f]{16}$/', $start['id']) === 1, 'Bewerbung angelegt: ' . json_encode($start));
[$code, $a] = $http('POST', '/bewerbung', ['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v['paket'], 'teile' => $teile]);
check($code === 400 && str_contains($a['message'], 'abgelaufen'), 'Ticket nur einmal');
[$code, $a] = $http('POST', '/bewerbung/fertig', ['id' => $start['id'], 'token' => $start['token']]);
check($code === 400 && str_contains($a['message'], 'nicht vollständig'), 'fertig erst mit allen Teilen');
[$code, $a] = $http('POST', '/bewerbung/teil', ['id' => $start['id'], 'token' => str_repeat('0', 32), 'datei' => 0, 'teil' => 0, 'daten' => base64_encode('x')]);
check($code === 400, 'falsches Token abgelehnt');
[$code, $a] = $http('POST', '/bewerbung/teil', ['id' => $start['id'], 'token' => $start['token'], 'datei' => 1, 'teil' => 1, 'daten' => base64_encode('x')]);
check($code === 400, 'Teil außerhalb abgelehnt');
foreach ($v['dateien'] as $i => $d) {
    for ($j = 0; $j < $teile[$i]; $j++) {
        [$code, $a] = $http('POST', '/bewerbung/teil', ['id' => $start['id'], 'token' => $start['token'], 'datei' => $i, 'teil' => $j, 'daten' => base64_encode(substr($d, $j * PRAXISHERZ_BEWERBUNG_TEIL, PRAXISHERZ_BEWERBUNG_TEIL))]);
        check($code === 200 && $a["ok"], "Teil $i/$j: $code " . json_encode($a));
    }
}
// Vor „fertig“ holt der Praxisserver nichts
$s = Bewerbungen::abholen($k);
check($s['ok'] && $s['neu'] === 0 && glob("$dir/personal/bewerbung/*") === [], 'unfertige Bewerbung bleibt liegen');
check(is_dir("$dir/personal/bewerbung") && decoct(fileperms("$dir/personal/bewerbung") & 0777) === '770', 'Unterordner für Personal beim ersten Abholen angelegt');
// Fremder Schlüssel im Bewerbungsformular: gemeldet und ersetzt (gleicher Vergleich wie bei der Online-Anfrage)
$o = json_decode((string)file_get_contents($optionen), true);
$o['praxisherz_stellen']['schluessel'] = base64_encode('PHQ1' . random_bytes(1216));
file_put_contents($optionen, json_encode($o));
check(Bewerbungen::abholen($k)['ok'] && (Homepage::schluesselFremd()['was'] ?? []) === ['bewerbung'] && json_decode((string)file_get_contents($optionen), true)['praxisherz_stellen']['schluessel'] === $pub, 'fremder Schlüssel für Bewerbungen');
Homepage::schluesselGesehen();
[$code, $a] = $http('POST', '/bewerbung/fertig', ['id' => $start['id'], 'token' => $start['token']]);
check($code === 200 && $a['ok'], 'fertig');
[$code, $a] = $http('POST', '/bewerbung/teil', ['id' => $start['id'], 'token' => $start['token'], 'datei' => 0, 'teil' => 0, 'daten' => base64_encode('x')]);
check($code === 400, 'nach „fertig“ keine Teile mehr');
$wp = (string)file_get_contents($optionen);
check(!str_contains($wp, 'lea@example.org') && !str_contains($wp, 'Lebenslauf') && !str_contains($wp, 'bewerbe mich'), 'in WordPress nur Geheimtext');
$s = Bewerbungen::abholen($k);
check($s['ok'] && $s['neu'] === 1 && $s['verworfen'] === 0, 'abgeholt: ' . json_encode($s));
$j = json_decode((string)file_get_contents("$dir/personal/bewerbung/{$start['id']}.json"), true);
check($j['format'] === 1 && $j['kennung'] === $start['id'] && $j['stelle'] === 4 && $j['nachname'] === 'Muster' && $j['email'] === 'lea@example.org'
    && $j['dateien'] === [['name' => 'Lebenslauf'], ['name' => 'Zeugnis']] && !isset($j['einwilligung']), 'Angaben für das Modul Personal');
check(file_get_contents("$dir/personal/bewerbung/{$start['id']}-0.pdf") === $lebenslauf && file_get_contents("$dir/personal/bewerbung/{$start['id']}-1.pdf") === $zeugnis
    && decoct(fileperms("$dir/personal/bewerbung/{$start['id']}-0.pdf") & 0777) === '660', 'PDFs unverändert, Rechte 0660');
Bewerbungen::abholen($k);   // quittiert
check(preg_grep('/^praxisherz_bw[eft]_/', array_keys(json_decode((string)file_get_contents($optionen), true))) === [], 'in WordPress gelöscht');

// Verfälschte Datei wird verworfen (und gelöscht)
$v2 = im_browser($angaben, [['Zeugnis', $zeugnis]], $pub);
$v2['dateien'][0][3] = chr(ord($v2['dateien'][0][3]) ^ 1);
$t = $ticket();
[, $start2] = $http('POST', '/bewerbung', ['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v2['paket'], 'teile' => [1]]);
$http('POST', '/bewerbung/teil', ['id' => $start2['id'], 'token' => $start2['token'], 'datei' => 0, 'teil' => 0, 'daten' => base64_encode($v2['dateien'][0])]);
$http('POST', '/bewerbung/fertig', ['id' => $start2['id'], 'token' => $start2['token']]);
$s = Bewerbungen::abholen($k);
check($s['ok'] && $s['neu'] === 0 && $s['verworfen'] === 1 && !is_file("$dir/personal/bewerbung/{$start2['id']}.json"), 'verfälschte Datei verworfen');
// Grenze je Anschluss: drei Bewerbungen am Tag (zwei sind schon da)
$t = $ticket();
[$code] = $http('POST', '/bewerbung', ['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v2['paket'], 'teile' => []]);
$t = $ticket();
[$code, $a] = $http('POST', '/bewerbung', ['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v2['paket'], 'teile' => []]);
check($code === 400 && str_contains($a['message'], 'mehrere Bewerbungen'), 'höchstens drei je Anschluss und Tag');

// Angefangene ohne alle Dateien haben eine eigene Grenze und sperren keine fertigen aus; nach einer halben Stunde sind sie weg
$voll = static function (int $zeit, string $ip) use ($v2): array { $t = praxisherz_anfrage_ticket($zeit - 60); return praxisherz_bewerbung_pruefen(['ticket' => $t, 'zahl' => rechnen($t, PRAXISHERZ_ANFRAGE_BITS), 'webseite' => '', 'paket' => $v2['paket'], 'teile' => []], $zeit, $ip); };
foreach ([PRAXISHERZ_BEWERBUNG_EINTRAG, PRAXISHERZ_BEWERBUNG_FERTIG, PRAXISHERZ_BEWERBUNG_STUECK] as $x) praxisherz_ablage_aelter($x, 9999999999);
$da = time();
for ($i = 0; $i < 29; $i++) { $x = sprintf('%016x', $i + 1); praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_EINTRAG . $x, sprintf('%010d', $da) . ':{"paket":null,"teile":[],"token":"x"}'); praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_FERTIG . $x, sprintf('%010d', $da)); }
for ($i = 0; $i < 29; $i++) praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_EINTRAG . sprintf('%016x', $i + 100), sprintf('%010d', $da) . ':{"paket":null,"teile":[],"token":"x"}');
check($voll($da, '192.0.2.41')[0] === 'ok', '29 fertige und 29 angefangene: noch Platz');
check($voll($da, '192.0.2.42')[0] === 'fehler' && $voll($da + 1900, '192.0.2.42')[0] === 'ok', 'angefangene haben eine eigene Grenze und eine kürzere Frist');

// Unterordner nicht anlegbar: liegen lassen und den wahren Grund nennen
mkdir("$dir/voll", 0700);
file_put_contents("$dir/voll/bewerbung", '');
Bewerbungen::$austausch = "$dir/voll";
$s = Bewerbungen::abholen($k);
check(!$s['ok'] && str_contains($s['meldung'], 'nicht beschreibbar') && !str_contains($s['meldung'], 'fehlt'), 'Ordner nicht beschreibbar: ' . $s['meldung']);
// Ohne Modul Personal: liegen lassen, Hinweis
Bewerbungen::$austausch = "$dir/fehlt";
$s = Bewerbungen::abholen($k);
check(!$s['ok'] && str_contains($s['meldung'], 'Personal') && (Bewerbungen::hinweise('/homepage')[0]['stufe'] ?? '') === 'err', 'ohne Personal: Hinweis');

echo "homepage: Bewerbungen in Ordnung\n";
