<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Akuttermin online, der ganze Weg: Skript des Browsers → Plugin (echte MariaDB) → Modul Homepage → Austauschordner → Modul Kalender → SMS-Auftrag → Absage über den Link.
// Dazu verlorene Antworten, ein zurückgesetzter Webspace, falsche Schlüssel, ein stiller Kalender und beide Dauerdienste. Ohne MariaDB oder Node übersprungen. Nur erfundene Daten.
// „buehne <Ordner>“ baut alles auf und lässt beide Dienste laufen, bis die Eingabe endet (tests/browser/test_termin_ablauf.py). BUEHNE_PRAXIS=<Ordner der Vorschau> = mit deren
// Kalender, Verzeichnis und Austauschordnern (scripts/modul-vorschau/init.php), damit Telefon und Kalender dort denselben Praxisserver zeigen.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 2) . '/kalender/src/bootstrap.php';
use PraxisherzHomepage\{Anfragen, Homepage, Speicher as HpSpeicher, Termine as Bote};
use PraxisherzKalender\{Absagelink, Frage, Klaeren, Nachricht, Online, OnlineArten, Speicher, Terminarten, Terminlink, Termine, Zeit};

const PLUGIN = __DIR__ . '/../wordpress/praxisherz-hinweise';
const TAEGLICH = ['mo' => '8-10', 'di' => '8-10', 'mi' => '8-10', 'do' => '8-10', 'fr' => '8-10', 'sa' => '8-10', 'so' => '8-10'];
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

/** Ordner und Objekte der beiden Module, wie sie die Dienste sehen. @return array{0:PraxisherzModul,1:PraxisherzModul} Homepage, Kalender */
function module(string $o): array {
    [$hp, $aus, $verb] = is_dir("$o/verbindungen") ? ["$o/homepage-weg", "$o/austausch/homepage_kalender", "$o/verbindungen"] : ["$o/homepage", "$o/austausch", "$o/verb"];      // Ordner der Vorschau oder eigene
    HpSpeicher::$data = $hp; Bote::$austausch = $aus; Speicher::$data = "$o/kalender"; Online::$austausch = $aus;
    PraxisherzPatienten::$ordner = "$o/patienten"; PraxisherzPatienten::$meldungen = "$o/meldungen";
    $s = ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel', 'PRAXISHERZ_ROLLE' => 'admin'];
    $GLOBALS['hp_test_modul'] = new PraxisherzModul('homepage', $s, $verb, "$o/schluessel");
    $GLOBALS['kal_test_modul'] = new PraxisherzModul('kalender', $s, $verb, "$o/schluessel");
    return [$GLOBALS['hp_test_modul'], $GLOBALS['kal_test_modul']];
}
if (($argv[1] ?? '') === 'dienst') {      // einer der beiden Dauerdienste mit den Ordnern des Tests
    module($argv[3]);
    $argv = ['haken.php', $argv[2] === 'homepage' ? 'termine' : 'online'];
    require dirname(__DIR__, $argv[1] === 'termine' ? 1 : 2) . ($argv[1] === 'termine' ? '' : '/kalender') . '/lib/haken.php';
    exit;
}

$buehne = ($argv[1] ?? '') === 'buehne';
$node = trim((string)shell_exec('command -v node')) !== '';
$ordner = $buehne ? $argv[2] : (getenv('PRAXISHERZ_TEST_DB') ?: sys_get_temp_dir() . '/hp-weg-' . bin2hex(random_bytes(4)));
if (!is_dir($ordner)) mkdir($ordner, 0700, true);
$laeuft = [];
$ich = getmypid();
register_shutdown_function(static function () use (&$laeuft, $ordner, $ich) {
    if (getmypid() !== $ich) return;
    foreach (array_reverse($laeuft) as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
    HpSpeicher::zuruecksetzen(); Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($ordner));
});
$laeuft['db'] = proc_open(['sh', __DIR__ . '/mariadb.sh', $ordner], [], $r);
for ($t = 0; $t < 300 && !file_exists("$ordner/s"); $t++) {
    usleep(100000);
    $s = proc_get_status($laeuft['db']);
    if (!$s['running'] && $s['exitcode'] === 77) { echo "Akuttermin, ganzer Weg: übersprungen (MariaDB fehlt)\n"; exit(0); }
}
putenv("WP_DB_SOCKET=$ordner/s"); putenv('WP_DB_NAME=wp');
for ($t = 0; $t < 300 && !@mysqli_connect('localhost', 'root', '', 'wp', 0, "$ordner/s"); $t++) usleep(100000);
require __DIR__ . '/wp-nachbau.php';
require PLUGIN . '/praxisherz-hinweise.php';

$vorschau = $buehne ? (string)getenv('BUEHNE_PRAXIS') : '';
$o = $vorschau ?: "$ordner/praxis";
$verb = $vorschau !== '' ? "$o/verbindungen" : "$o/verb";
foreach ($vorschau !== '' ? ['homepage-weg', 'austausch/homepage_kalender', 'ausgang'] : ['homepage', 'kalender', 'austausch', 'verb', 'schluessel', 'patienten', 'meldungen', 'ausgang'] as $d) if (!is_dir("$o/$d")) mkdir("$o/$d", 0770, true);
if ($vorschau !== '') {      // vom vorigen Ablauf; „still“ = die nachgestellte Homepage der Vorschau hält sich heraus (scripts/modul-vorschau/kalender-homepage.php)
    foreach (array_merge(...array_map(static fn(string $m): array => glob("$o/$m") ?: [], ['homepage-weg/*', 'ausgang/*', 'austausch/homepage_kalender/*.json', 'austausch/homepage_kalender/eingang/*'])) as $f) if (is_file($f)) unlink($f);
    touch("$o/austausch/homepage_kalender/still");
}
foreach (['homepage', 'kalender'] as $m) if (!is_file("$o/schluessel/$m.key")) file_put_contents("$o/schluessel/$m.key", bin2hex(random_bytes(32)));
file_put_contents("$verb/homepage.json", '{}');
file_put_contents("$verb/kalender.json", json_encode(['zeiten' => ['format' => 1, 'woche' => ['sprech' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'], ['08:00-12:00'])], 'ereignisse' => [], 'feiertage' => ['tage' => []]],
    'nachrichten' => ['ausgang' => "$o/ausgang", 'sms' => true, 'mail' => false], 'texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]));
[$h, $k] = module($o);
for ($port = 0; !$port;) { $x = random_int(20000, 60000); if ($s = @stream_socket_server("tcp://127.0.0.1:$x")) { fclose($s); $port = $x; } }
$url = "http://127.0.0.1:$port";
$laeuft['wp'] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [1 => ['file', "$ordner/server.log", 'w'], 2 => ['file', "$ordner/server.log", 'a']], $r, __DIR__, ['WP_HOME' => $url, 'WP_ANTWORT_WEG' => "$ordner/antwort-weg", 'PATH' => '/usr/bin:/bin'] + getenv());
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
update_option('praxisherz_anfrage', ['schluessel' => base64_encode('PHQ1' . str_repeat("\x07", 1216)), 'arten' => ['rezept'], 'knopf' => true, 'termin' => '']);

/** Dauerdienst starten; $los = false: Ausgabe zurückgeben, wenn er endet. */
$dienst = static function (string $was) use (&$laeuft, $o, $ordner): void { $laeuft[$was] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'dienst', $was, $o], [1 => ['file', "$ordner/$was.log", 'a'], 2 => ['file', "$ordner/$was.log", 'a']], $r); };
Homepage::einrichten($h, $url, praxisherz_hinweise_schluessel());
Terminarten::zeitenSpeichern($k, 'akut', TAEGLICH);
/** Weitere Terminart „Blutabnahme“ mit Frage davor. @return string Kennung */
$blutabnahme = static function () use ($k): string {
    $art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'symbol' => 'labor']);
    Terminarten::zeitenSpeichern($k, $art, array_fill_keys(array_keys(TAEGLICH), '10-12'));
    Frage::speichern($art, ['frage_an' => '1', 'frage' => 'Haben wir die Blutabnahme mit Ihnen vereinbart?', 'richtig' => 'ja', 'hinweis' => 'Bitte rufen Sie uns vorher an.']);
    return $art;
};
$wer = static fn(string $art, string $weg): string => OnlineArten::speichern($k, $art, ['online' => $weg, 'online_name' => '', 'vorlauf_tage' => '14', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'Dr. Beispiel');
$ein = ['online' => '1', 'vorlauf_tage' => '2', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];

if ($buehne) {      // für den Browser-Test: beide Dienste wie im Betrieb
    check(Homepage::uebertragen($h)['ok'], 'Homepage verbunden');
    Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
    Bote::marke();
    $dienst('homepage'); $dienst('kalender');
    for ($t = 0; $t < 200 && !str_contains((string)@file_get_contents("$url/?rest_route=/praxisherz/v1/termin/frei"), '"platz"'); $t++) usleep(100000);
    echo json_encode(['url' => $url, 'ausgang' => "$o/ausgang", 'daten' => "$o/kalender/kalender.db"]) . "\n";
    $blut = '';
    // „takt“ = nächster SMS-Takt sofort, „blutabnahme alle|link|aus“ = weitere Terminart und wer sie online buchen darf, „verschieben“ = Patienten dürfen selbst verschieben, Max Mustermann steht im Verzeichnis, „praxis-sagt-ab“ = das Team sagt den gebuchten Termin ab (mit SMS), Ende der Eingabe = Schluss
    while (($zeile = fgets(STDIN)) !== false) {
        if (trim($zeile) === 'takt') Speicher::tun("UPDATE nachrichten SET ab = 1 WHERE job = '' AND ab > 1");
        elseif (trim($zeile) === 'verschieben') {
            PraxisherzPatienten::verzeichnis(); $v = \Praxisherz\Core\Verzeichnis::class; $v::$ordner = "$o/patienten"; $v::$nurLesen = false; $v::zuruecksetzen();
            $v::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567'], 'patient');
            \PraxisherzKalender\Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0']); Online::schritt($k);
        }
        elseif (preg_match('/^blutabnahme (alle|link|aus)$/', trim($zeile), $m)) { $wer($blut = $blut ?: $blutabnahme(), $m[1]); Online::schritt($k); }
        elseif (trim($zeile) === 'praxis-sagt-ab') { $id = (int)Speicher::zeile("SELECT id FROM termine WHERE stand = 'gebucht' ORDER BY id DESC LIMIT 1")['id']; Termine::absagen($k, $id, 'Carla'); Nachricht::senden($k, $id, 'absage', 'Carla'); Online::schritt($k); }
        else continue;
        echo "gut\n";
    }
    exit(0);
}
if (!$node) { echo "Akuttermin, ganzer Weg: übersprungen (Node fehlt)\n"; exit(0); }

// Immer die zweite freie Zeit: Die erste liegt an der Grenze der Vorlaufzeit und kann weg sein, bis der Test sie bucht.
$js = 'const a = require(process.argv[1]), r = process.argv[2], d = JSON.parse(process.argv[3]); (async () => { const f = await (await fetch(r + "/termin/frei")).json(), v = a.ticketVorrat(r), p = d.art === "absage" ? "" : (d.platz || f.zeiten[1].platz);'
    . 'if (p) d.platz = p; console.log(await a.terminSenden(r, v, f.schluessel, d, p, "")); })().catch(e => { console.error(e); process.exit(1); });';
$browser = static fn(array $d): string => trim((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg((string)realpath(PLUGIN . '/anfrage.js')) . ' ' . escapeshellarg("$url/?rest_route=/praxisherz/v1") . ' ' . escapeshellarg((string)json_encode($d)) . ' 2>&1'));
$frei = static fn(): array => (array)json_decode((string)file_get_contents("$url/?rest_route=/praxisherz/v1/termin/frei"), true);
$kennung = static fn(): string => bin2hex(random_bytes(16));
$person = static fn(string $id, array $mehr = []): array => $mehr + ['art' => 'buchung', 'buchung' => $id, 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'handy' => '+491701234567', 'fuer' => 'selbst', 'anlaesse' => [1], 'text' => 'Husten seit gestern', 'beratung' => true, 'rezept' => false, 'au' => null, 'einwilligung' => true];
$lauf = static function (string $msg = '') use ($h): array { $a = Bote::lauf($h); if ($msg !== '') check($a['ok'], "$msg: " . $a['meldung']); return $a; };
$ist = static fn(): array => (array)json_decode((string)file_get_contents("$o/austausch/ist.json"), true);
$termin = static fn(string $id): ?array => ($z = Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$id])) && $z['termin'] ? Termine::eins($k, (int)$z['termin']) : null;
$sms = static function () use ($k, $o): array {
    Speicher::tun("UPDATE nachrichten SET ab = 1 WHERE job = '' AND ab > 1"); Online::schritt($k);
    $a = array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$o/ausgang/*.json") ?: []);
    array_map('unlink', glob("$o/ausgang/*") ?: []);
    return $a;
};

// ---- Bis zum ersten Angebot ----
check(Bote::zustand()['art'] === 'aus' && $lauf()['ok'] === false, 'ohne Angebot des Kalenders nichts zu tun');
Bote::marke();
check(!is_file("$o/homepage/termine.an"), 'keine Marke, kein Dienst');
Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
Bote::marke();
check(is_file("$o/homepage/termine.an"), 'Marke startet den Dienst');
HpSpeicher::setzen('schluessel_versuch', (string)time());                                     // gerade erst übertragen: nicht gleich noch einmal
$a = $lauf();
check(!$a['ok'] && str_contains($a['meldung'], 'Signaturschlüssel') && $ist()['ok'] === false && $ist()['zeit'] === 0, 'ohne gemerkten Signaturschlüssel kein Angebot: ' . $a['meldung']);
HpSpeicher::setzen('schluessel_versuch', '0');
$lauf();                                                                                     // überträgt die Mitteilungen, das Plugin merkt sich den Schlüssel
$lauf('jetzt kennt es ihn');
check($ist()['tabellen'] && $ist()['plugin'] === PRAXISHERZ_HINWEISE_VERSION && $frei()['zeiten'] === [], 'Kontakt, noch keine Zeiten');
Online::schritt($k);
$lauf('erstes Angebot');
$n = count($frei()['zeiten']);
check($n >= 12 && $frei()['telefon'] === '030 23125100' && in_array('atemnot', $frei()['notfall'], true) && $frei()['anlaesse'][0]['name'] !== '', "Angebot auf der Homepage: $n Zeiten");
check(Bote::zustand()['art'] === 'ok' && Online::zustand($k)['art'] === 'an', 'beide Module zeigen: läuft');

// ---- Buchung → Termin → SMS → Absage ----
$b = $kennung();
check(($e = $browser($person($b))) === 'ok', "Buchung: $e");
check(count($frei()['zeiten']) === $n - 1 && $termin($b) === null, 'Zeit sofort weg, Praxis weiß noch nichts');
check($lauf('Abholen')['neu'] === 1, 'ein Paket');
$datei = (string)file_get_contents("$o/austausch/eingang/$b.json");
check(!preg_match('/Mustermann|seit gestern|1701234567|1970-04/', $datei . file_get_contents("$o/austausch/ist.json") . file_get_contents("$o/austausch/soll.json") . base64_decode(json_decode($datei, true)['daten'])), 'im Austauschordner kein Klartext');
check($lauf('noch einmal, bevor der Kalender dran war')['neu'] === 0, 'dieselbe Datei nicht zweimal');
check(Online::schritt($k) === 1 && ($t = $termin($b))['patient']['nachname'] === 'Mustermann' && $t['anlass'] === 'Husten seit gestern' && !glob("$o/austausch/eingang/*.json"), 'Termin im Kalender');
$lauf('Quittung');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE buchung <> '" . str_repeat('0', 32) . "' AND paket IS NOT NULL") === 0, 'Geheimtext auf dem Webspace gelöscht');
$s = $sms();
check(count($s) === 1 && $s[0]['an'] === '+491701234567' && preg_match('~^Guten Tag, Ihr Termin ist am \w+, \d+\. \w+ um \d\d:\d\d Uhr\. Absagen: ' . preg_quote($url, '~') . '/\?pt#([A-Za-z0-9_-]{22})[A-Za-z0-9_-]{4} Ihre Praxis Dr\. Beispiel$~Du', $s[0]['text'], $m) === 1, 'SMS: ' . json_encode($s));
foreach ([str_repeat('A', 22), $m[1]] as $i => $code) {
    check(($e = $browser(['art' => 'absage', 'buchung' => $kennung(), 'code' => $code])) === 'ok', "Absage: $e");
    $lauf('Absage abholen'); Online::schritt($k);
    check($termin($b)['stand'] === ['gebucht', 'abgesagt'][$i], $i ? 'mit dem Code aus der SMS abgesagt' : 'falscher Code: dieselbe Antwort, nichts geschieht');
}
check(count($s = $sms()) === 1 && str_ends_with($s[0]['text'], 'Uhr ist abgesagt. Ihre Praxis Dr. Beispiel'), 'Bestätigung der Absage');
$lauf('Freigabe');
check($ist()['buchungen'] === [], 'Zeit auf der Homepage freigegeben');
Speicher::setzen('online_sammel', '0'); Online::schritt($k); $lauf('wieder anbieten');
check(count($frei()['zeiten']) === $n, 'Zeit ist wieder zu haben');

// ---- Antwort verloren: Das Plugin hat es ausgeführt, die Praxis weiß es nicht. Nichts gilt als geholt, nichts geht verloren ----
$zeit = $frei()['zeiten'][3];
$b = $kennung();
check($browser($person($b, ['platz' => $zeit['platz']])) === 'ok', 'gebucht, bevor das Team holt');
Online::holen($k, 'akut', $zeit['beginn'], 'Carla');
touch("$ordner/antwort-weg");
$a = $lauf();
check(!$a['ok'] && !is_file("$ordner/antwort-weg") && Online::stand($k, 'akut', $zeit['beginn'])['stand'] === 'wartet', 'ohne Antwort gilt nichts als geholt: ' . $a['meldung']);
$lauf('nächster Lauf');
check(Online::stand($k, 'akut', $zeit['beginn'])['stand'] === 'gebucht' && $termin($b)['stand'] === 'gebucht', 'der Patient war schneller, sein Termin steht');
$zeit = $frei()['zeiten'][3];
Online::holen($k, 'akut', $zeit['beginn'], 'Carla');
touch("$ordner/antwort-weg"); $lauf(); $lauf('danach');
check(Online::stand($k, 'akut', $zeit['beginn'])['stand'] === 'geholt' && $browser($person($kennung(), ['platz' => $zeit['platz']])) === 'weg', 'geholt: dort nicht mehr buchbar');

// ---- Webspace auf einen alten Stand zurückgesetzt ----
$sicher = $wpdb->get_var("SELECT paket FROM wp_praxisherz_termin WHERE buchung = '" . str_repeat('0', 32) . "'");
Online::anhalten($k, 'x'); $lauf('neue Fassung'); Online::weiter($k, false); $lauf('und noch eine');
check(!Online::halt(), 'läuft');
$wpdb->query($wpdb->prepare("UPDATE wp_praxisherz_termin SET paket = %s WHERE buchung = %s", $sicher, str_repeat('0', 32)));
$lauf('nach dem Zurücksetzen'); Online::schritt($k);
check((Online::halt()['grund'] ?? '') === 'zurueckgesetzt', 'zurückgesetzter Webspace hält die Online-Buchung an');
$lauf('angehalten');
check($frei()['buchen'] === false && $frei()['zeiten'] === [], 'nichts mehr buchbar');
Online::schritt($k);
check(Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'wird_geholt'") > 0, 'bis zur Prüfung geht keine dieser Zeiten von selbst ans Team');
Online::weiter($k, true); $lauf('geprüft'); Online::schritt($k); $lauf('weiter');
check(!Online::halt() && $frei()['zeiten'] !== [], 'nach der Prüfung geht es weiter');
$wpdb->query('DROP TABLE wp_praxisherz_termin_zelle'); $wpdb->query('DROP TABLE wp_praxisherz_termin');
$lauf(); $lauf(); Online::schritt($k);
check((Online::halt()['grund'] ?? '') === 'zurueckgesetzt', 'Tabellen weg: ebenso');
check(count(array_filter(Klaeren::offen(), static fn(array $z): bool => $z['grund'] === 'fehlt')) === 0, 'Termine im Kalender bleiben');
Online::weiter($k, true); $lauf('neu angelegt'); Online::schritt($k); $lauf('Angebot');

// ---- Beschädigtes Paket, falscher Schlüssel ----
$b = $kennung(); $zeit = $frei()['zeiten'][1];
check($browser($person($b, ['platz' => $zeit['platz']])) === 'ok', 'gebucht');
$p = json_decode((string)$wpdb->get_var($wpdb->prepare('SELECT paket FROM wp_praxisherz_termin WHERE buchung = %s', $b)), true);
$p['ct'] = base64_encode(strrev((string)base64_decode($p['ct'])));
$wpdb->query($wpdb->prepare('UPDATE wp_praxisherz_termin SET paket = %s WHERE buchung = %s', json_encode($p), $b));
$lauf('beschädigt'); Online::schritt($k);
check(array_column(Klaeren::offen(), 'grund') === ['unlesbar'] && $termin($b) === null, 'beschädigtes Paket: zu klären, die Zeit bleibt gesperrt');
Klaeren::freigeben($k, Klaeren::offen()[0]['id'], 'x');

// ---- Stiller Kalender: nach zehn Minuten steht dort nichts mehr ----
$s = json_decode((string)file_get_contents("$o/austausch/soll.json"), true);
file_put_contents("$o/austausch/soll.json", json_encode(['zeit' => time() - 700] + $s));
$folge = $ist()['folge'];
$lauf('stiller Kalender');
check($frei()['buchen'] === false && $ist()['folge'] === $folge && Bote::zustand()['art'] === 'warn', 'Kalender still: kein Angebot, nichts bestätigt');
Online::schritt($k);

// ---- Uhr des Praxisservers ging zeitweise 90 Tage vor: Beide Zähler liegen in der Zukunft, das Plugin lehnt sie ab. Danach geht es ohne Zutun weiter ----
$vor = (time() + 90 * 86400) * 1000;
HpSpeicher::setzen('termin_stand', (string)json_encode(['lauf' => $vor] + json_decode(HpSpeicher::wert('termin_stand'), true)));
Speicher::setzen('online_folge', (string)$vor); Speicher::setzen('online_inhalt', '');
Online::schritt($k);
$lauf('Uhr ging vor'); $lauf('und der Lauf danach');
check($ist()['folge'] === json_decode((string)file_get_contents("$o/austausch/soll.json"), true)['folge'] && $ist()['folge'] < $vor, 'neue Fassung bestätigt');

// ---- Beide Dienste wie im Betrieb: Buchung kommt von selbst an ----
$wpdb->query("DELETE FROM wp_options WHERE option_name LIKE 'praxisherz\\_af%'");      // Zähler der Versuche je Anschluss
$dienst('kalender'); $dienst('homepage');
$warten = static function (callable $da, string|Closure $msg): void { for ($t = 0; $t < 150; $t++) { clearstatcache(); if ($da()) return; usleep(200000); } check(false, is_string($msg) ? $msg : $msg()); };
$warten(static fn(): bool => $frei()['zeiten'] !== [], 'Dienste: Angebot steht: ' . (string)@file_get_contents("$ordner/homepage.log") . (string)@file_get_contents("$ordner/kalender.log"));
$b = $kennung();
check(($e = $browser($person($b, ['nachname' => 'Musterfrau', 'vorname' => 'Lena']))) === 'ok', 'Buchung bei laufenden Diensten: ' . $e);
$warten(static fn(): bool => ($termin($b)['stand'] ?? '') === 'gebucht', 'Dienste: Termin kommt von selbst an');
// Team holt: Der Dienst überträgt die neue Fassung sofort
$zeit = $frei()['zeiten'][2]; $los = microtime(true);
Online::holen($k, 'akut', $zeit['beginn'], 'Carla');
$warten(static fn(): bool => Online::stand($k, 'akut', $zeit['beginn'])['stand'] === 'geholt', 'Dienste: geholt');
check(microtime(true) - $los < 5, 'Holen dauert unter fünf Sekunden: ' . round(microtime(true) - $los, 1));
$log = file_get_contents("$ordner/homepage.log") . file_get_contents("$ordner/kalender.log") . file_get_contents("$ordner/server.log");
check(!preg_match('/Muster(mann|frau)|seit gestern|1701234567|1970-04/', $log), 'Protokolle ohne Angaben: ' . $log);
check(!str_contains((string)json_encode($wpdb->get_results('SELECT * FROM wp_praxisherz_termin')) . json_encode($wpdb->get_results('SELECT * FROM wp_options')), 'Mustermann'), 'kein Klartext auf dem Webspace');
// ---- Absagelink in der SMS des Teams: auch wenn Akuttermin und Online-Anfrage beide aus sind ----
Online::speichern($k, 'akut', ['online' => ''] + $ein, 'Dr. Beispiel');
$warten(static fn(): bool => $frei()['buchen'] === false && (get_option('praxisherz_termin')['an'] ?? null) === false, 'Akuttermin aus');
delete_option('praxisherz_anfrage');
$wpdb->query("DELETE FROM wp_options WHERE option_name LIKE 'praxisherz\\_af%'");
array_map('unlink', glob("$o/ausgang/*") ?: []);
$morgen = Zeit::plus(Zeit::heute(), 1);
$t = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => $morgen, 'uhr' => '8:30', 'einschieben' => 1, 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Ina', 'geburtsdatum' => '1988-11-30'], 'handy' => '0151 23456789'], 'Carla')['id'];
check(Absagelink::fehlt($k) === '' && str_contains(Bote::zustand()['text'], 'Absagen über den Link') && Bote::zustand()['art'] === 'aus', 'nur Absagen: ' . Absagelink::fehlt($k) . Bote::zustand()['text']);
Nachricht::senden($k, $t, 'neu', 'Carla');
$s = array_values(array_filter($sms(), static fn(array $x): bool => $x['an'] === '+4915123456789'));
check(count($s) === 1 && preg_match('~ Absagen: ' . preg_quote($url, '~') . '/\?pt#([A-Za-z0-9_-]{22})[A-Za-z0-9_-]{4} Ihre Praxis Dr\. Beispiel$~Du', $s[0]['text'], $m) === 1, 'Link in der SMS des Teams: ' . json_encode($s));
$seite = (string)file_get_contents("$url/?pt");
check(str_contains($seite, 'ph-ab-ja') && str_contains($seite, 'tel:03023125100') && !str_contains($seite, $m[1]), 'Absageseite mit Telefonnummer, auch wenn der Akuttermin aus ist');
check(($e = $browser(['art' => 'absage', 'buchung' => $kennung(), 'code' => $m[1]])) === 'ok', 'Absage angenommen: ' . $e);
$warten(static fn(): bool => Termine::eins($k, $t)['stand'] === 'abgesagt', 'Dienste: Termin des Teams vom Patienten abgesagt');
Absagelink::setzen(false);
// ---- Weitere Terminart und „Patient wählt selbst“, der ganze Weg mit beiden Diensten (Plugin ab 0.19.0) ----
if (version_compare(PRAXISHERZ_HINWEISE_VERSION, '0.19.0', '>=')) {
    Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
    $blut = $blutabnahme();
    $art = static fn(string $weg): string => $wer($blut, $weg);
    $art('alle');
    $warten(static fn(): bool => ($frei()['arten'][0]['zeiten'] ?? []) !== [], static fn(): string => 'weitere Terminart steht auf der Homepage: ' . json_encode($frei()['arten'] ?? null) . json_encode($ist()));
    $a = $frei()['arten'][0];
    check($a['name'] === 'Blutabnahme' && $a['frage'] === ['text' => 'Haben wir die Blutabnahme mit Ihnen vereinbart?', 'richtig' => 'ja', 'hinweis' => 'Bitte rufen Sie uns vorher an.'], 'Name und Frage: ' . json_encode($a['frage']));
    $b = $kennung();
    check(($e = $browser($person($b, ['platz' => $a['zeiten'][1]['platz'], 'nachname' => 'Muster', 'vorname' => 'Lena', 'anlaesse' => [], 'text' => 'Bitte am linken Arm', 'beratung' => false]))) === 'ok', 'öffentlich gebucht: ' . $e);
    $warten(static fn(): bool => ($termin($b)['terminart'] ?? '') === $blut && $termin($b)['anlass'] === 'Bitte am linken Arm', 'im Kalender mit der richtigen Terminart');
    $art('link');
    $warten(static fn(): bool => ($frei()['arten'] ?? []) === [], 'nur mit Terminlink: Auf der Homepage steht davon nichts');
    array_map('unlink', glob("$o/ausgang/*") ?: []);
    $id = Terminlink::anlegen($k, ['terminart' => $blut, 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburtsdatum' => '1980-05-02'], 'handy' => '0152 11122233', 'handy_von' => 'team', 'kennung' => $kennung()], 'Carla');
    $link = '';
    $warten(static function () use ($o, $url, &$link): bool {
        foreach (glob("$o/ausgang/*.json") ?: [] as $f) if (preg_match('~' . preg_quote($url, '~') . '/\?pb#([A-Za-z0-9_-]{22}) ~', (string)json_decode((string)file_get_contents($f), true)['text'], $m)) $link = $m[1];
        return $link !== '';
    }, static fn(): string => 'SMS mit Terminlink: ' . json_encode(Terminlink::eins($id)));
    $jsLink = 'const a = require(process.argv[1]), r = process.argv[2], c = process.argv[3]; (async () => { const w = await a.linkWert(c), l = await (await fetch(r + "/termin/link", {method: "POST", body: JSON.stringify({link: w})})).json(), v = a.ticketVorrat(r);'
        . 'if (l.zeiten.length < 2) return console.log("nichts"); const d = {art: "buchung", buchung: process.argv[4], platz: l.zeiten[1].platz, link: c}; console.log(await a.terminSenden(r, v, l.schluessel, d, d.platz, "", w)); })().catch(e => { console.error(e); process.exit(1); });';
    $mitLink = static fn(string $id): string => trim((string)shell_exec('node -e ' . escapeshellarg($jsLink) . ' ' . escapeshellarg((string)realpath(PLUGIN . '/anfrage.js')) . ' ' . escapeshellarg("$url/?rest_route=/praxisherz/v1") . ' ' . escapeshellarg($link) . " $id 2>&1"));
    // Von außen probiert: Geratene, kaputte und fremde Links bekommen dieselbe Antwort, und mit einem Link geht nur, wofür er gilt
    $post = static fn(string $weg, string $koerper): array => array_diff_key((array)json_decode((string)file_get_contents("$url/?rest_route=/praxisherz/v1/termin/$weg", false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => $koerper, 'ignore_errors' => true]])), true), ['jetzt' => 1]);
    $wert = static fn(string $code): string => hash('sha256', 'praxisherz-terminlink-v1|' . $code);
    $nichts = $post('link', (string)json_encode(['link' => $wert(str_repeat('A', 22))]));
    check($nichts['ok'] === true && $nichts['bis'] === 0 && $nichts['zeiten'] === [] && $nichts['anruf'] === false, 'geraten: ' . json_encode($nichts));
    foreach (['', '[]', '{"link":["x"]}', '{"link":"' . $link . '"}', (string)json_encode(['link' => hash('sha256', $wert($link))]), str_repeat('x', 5000)] as $x) check($post('link', $x) === $nichts, 'dieselbe Antwort: ' . substr($x, 0, 40));
    $gilt = $post('link', (string)json_encode(['link' => $wert($link)]));
    check(array_keys($gilt) === array_keys($nichts) && $gilt['bis'] > time() && count($gilt['zeiten']) > 3 && $gilt['schluessel'] === $nichts['schluessel']
        && !preg_match('/Blut|Eva|Beispiel/', (string)json_encode(array_diff_key($gilt, ['schluessel' => 1]))), 'der echte Link nennt nur Zeiten: ' . json_encode($gilt));      // im Schlüssel stehen drei Buchstaben auch zufällig
    $sendet = static function (array $was) use ($url): array { $p = proc_open(['node', '-e', 'const a = require(process.argv[1]), r = process.argv[2], [d, w, s] = JSON.parse(process.argv[3]); (async () => console.log(await a.terminSenden(r, a.ticketVorrat(r), s, d, d.platz, "", w)))().catch(e => { console.error(e); process.exit(1); });',
        (string)realpath(PLUGIN . '/anfrage.js'), "$url/?rest_route=/praxisherz/v1", (string)json_encode($was)], [1 => ['pipe', 'w']], $r); return [$p, $r[1]]; };
    $antwort = static function (array $x): string { $t = trim((string)stream_get_contents($x[1])); fclose($x[1]); proc_close($x[0]); return $t; };
    $versuch = static fn(string $id, string $platz, string $code, string $offen): string => $antwort($sendet([['art' => 'buchung', 'buchung' => $id, 'platz' => $platz] + ($code !== '' ? ['link' => $code] : []), $offen, $gilt['schluessel']]));
    $akut = end($frei()['zeiten'])['platz']; $blutzeit = $gilt['zeiten'][0]['platz'];
    check($versuch($kennung(), $akut, $link, $wert($link)) === 'zu', 'Akutzeit mit einem Terminlink geht nicht');
    check($versuch($kennung(), $blutzeit, $link, $wert('geraten')) === 'zu' && $versuch($kennung(), $blutzeit, $link, '') === 'weg', 'ohne gültigen Link gibt es diese Zeit nicht');
    $b = $kennung();
    check($versuch($b, $akut, $link, '') === 'ok', 'der Code nur im Paket: Das Plugin kann es nicht sehen');
    $warten(static fn(): bool => $termin($b) !== null, 'im Kalender');
    check(array_column(Speicher::zeilen('SELECT grund FROM klaeren WHERE termin = ?', [$termin($b)['id']]), 'grund') === ['link'] && Terminlink::eins($id)['stand'] === 'offen', 'das Team schaut nach, der Link gilt weiter');
    // Zwei Browser zugleich, verschiedene Zeiten: genau einer bekommt seine
    $zwei = [$kennung(), $kennung()]; $rohre = [];
    foreach ($zwei as $i => $x) $rohre[] = $sendet([['art' => 'buchung', 'buchung' => $x, 'platz' => $gilt['zeiten'][$i + 1]['platz'], 'link' => $link], $wert($link), $gilt['schluessel']]);
    $antworten = array_map($antwort, $rohre); $sortiert = $antworten; sort($sortiert);
    check($sortiert[0] === 'ok' && in_array($sortiert[1], ['weg', 'zu'], true), 'zwei zugleich: ' . json_encode($antworten));
    $b = $zwei[(int)array_search('ok', $antworten, true)];
    $warten(static fn(): bool => ($termin($b)['patient']['nachname'] ?? '') === 'Beispiel' && $termin($b)['terminart'] === $blut && Terminlink::eins($id)['stand'] === 'gebucht', 'im Kalender beim richtigen Patienten, der Link ist verbraucht');
    $warten(static fn(): bool => $mitLink($kennung()) === 'nichts', 'der Link gilt nur einmal');
    $art('aus');
}
// Ausschalten: Dienste enden, wenn nichts mehr offen ist
foreach (Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht'") as $z) Termine::absagen($k, (int)$z['id'], 'x');
Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE stand = 'wartet'");
Speicher::tun("UPDATE terminlinks SET sms = 'gesendet' WHERE sms = 'wartet'");
Online::speichern($k, 'akut', ['online' => ''] + $ein, 'Dr. Beispiel');
$warten(static fn(): bool => !is_file("$o/austausch/soll.json") && !is_file("$o/homepage/termine.an") && !is_file("$o/kalender/online.an"), fn(): string => 'ausgeschaltet: Dienste und Marken enden: ' . file_get_contents("$ordner/homepage.log") . file_get_contents("$ordner/kalender.log") . json_encode($ist()));
$nach = (array)json_decode((string)file_get_contents("$url/?rest_route=/praxisherz/v1/termin/frei"), true);
check($nach['zeiten'] === [] && $nach['buchen'] === false, 'auf der Homepage steht nichts mehr');
echo "Akuttermin, ganzer Weg vom Browser bis zur Absage: alle Tests bestanden\n";
