<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Akuttermin im Telefonmenü, was nie passieren darf: Wer anruft, erkennt nicht, ob jemand hier Patient ist, schon einen Termin hat oder keine SMS möchte (verglichen werden Antworten, SMS und
// freie Zeiten danach). Menü, Team und Homepage gleichzeitig: nie zwei Termine auf einer Zeit. Abbruch an jeder Stelle, belegte Datenbank, der Dienst selbst. Haltungen ändern das
// Angebot der Homepage nicht. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require __DIR__ . '/menue_hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Anliegen, Belegt, Frei, Klaeren, Menue, MenueAuftrag, Nachricht, Obergrenze, Oeffnung, Online, Speicher, Tagessperre, Terminarten, Termine, Zeit};

const HEUTE = '2027-01-12';
function neuePraxis(bool $online = false, array $woche = WOCHE, ?int $je = null, string $tag = ''): array {
    global $wp;
    Zeit::$jetzt = uhr(HEUTE, '09:00');
    $dir = einrichten();
    foreach (['homepage', 'patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', $woche, $je);
    menue_an($dir, $k);
    if ($tag !== '') Obergrenze::speichern('akut', ['max_tag' => $tag, 'max_woche' => '']);
    if ($online) {
        Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
        bote(); Online::schritt($k); bote(); Online::schritt($k);
    }
    return [$dir, $k];
}
function frei(string $tag = HEUTE): array { return array_values(array_map(static fn(array $p): string => $p['uhr'], array_filter(Frei::tag('akut', $tag, Oeffnung::paket($GLOBALS['k']))['plaetze'], static fn(array $p): bool => $p['frei']))); }
function ausgang(string $dir): array { return array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []); }
function kind(string ...$arg): array { $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'kind', ...$arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r); return [$p, $r]; }
function ende(array $k): string { $a = stream_get_contents($k[1][1]) . stream_get_contents($k[1][2]); proc_close($k[0]); return $a; }

if (($argv[1] ?? '') === 'kind') {
    [, , $was, $dir, $jetzt, $arg] = $argv;
    Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/austausch"; Zeit::$jetzt = (int)$jetzt;
    $k = modul($dir);
    if ($was === 'haelt') {                                                                          // hält die Datenbank so lange fest
        Speicher::pdo()->exec('BEGIN IMMEDIATE'); echo "da\n"; usleep((int)$arg * 1000); Speicher::pdo()->exec('COMMIT');
    } elseif ($was === 'stirbt') {
        Speicher::pdo()->sqliteCreateFunction('sterben', static function (): void { posix_kill(getmypid(), SIGKILL); });
        Speicher::pdo()->exec("CREATE TEMP TRIGGER ende $arg BEGIN SELECT sterben(); END");
        MenueAuftrag::runde($k);
        echo 'lebt';
    } elseif ($was === 'dienst') { Menue::dienst($k, (int)$arg);
    } else {
        foreach (['Termine', 'MenueAngebot', 'Frei', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt', 'Klaeren', 'Nachricht'] as $c) class_exists('PraxisherzKalender\\' . $c);
        [$s, $beginn] = explode('|', $arg);
        Speicher::pdo();
        while (microtime(true) < (float)$s) usleep(50);
        if ($was === 'menue') echo array_sum(MenueAuftrag::runde($k));
        elseif ($was === 'homepage') echo Online::schritt($k);
        else try { Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => (int)$beginn, 'patient' => ['nachname' => 'Team' . $was]], 'x'); echo 'vergeben'; } catch (Belegt) { echo 'belegt'; }
    }
    exit(0);
}

// ---- Gleich nach außen ----
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01'];
$team = static fn(PraxisherzModul $k, string $uhr, array $mehr = []): int => Termine::vergeben($k, $mehr + ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', $uhr), 'patient' => MAX], 'x')['id'];
$ohneSms = static fn() => (new PDO('sqlite:' . PraxisherzPatienten::$ordner . '/patienten.sqlite'))->exec("UPDATE patienten SET einw_sms = 'nein'");
$faelle = [
    'nicht hinterlegt' => static fn() => Verzeichnis::speichern(0, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01'], 'patient'),
    'hinterlegt' => static fn() => Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'),
    'möchte keine SMS' => static function () use ($max, $ohneSms): void { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); $ohneSms(); },
    'Nummer eines Heims' => static fn() => Verzeichnis::speichern(0, ['name' => 'Pflegeheim Beispiel', 'telefon' => '0170 1234567'], 'fest'),
    'Nummer von zweien' => static function () use ($max): void { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); Verzeichnis::speichern(0, ['nummer' => '9', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburt' => '1950-01-01', 'handy' => '0170 1234567'], 'patient'); },
    'schon ein Termin' => static function (PraxisherzModul $k) use ($max, $team): void { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); $team($k, '10:00', ['handy' => '0170 1234567']); },
    'mehrere Termine mit dieser Nummer' => static function (PraxisherzModul $k) use ($team): void { foreach (['10:00', '10:10', '10:20'] as $u) $team($k, $u, ['handy' => '0170 1234567', 'mehr' => '1', 'patient' => ['nachname' => 'Muster' . $u]]); Speicher::tun("UPDATE termine SET quelle = 'homepage'"); },
    'nicht erschienen' => static function (PraxisherzModul $k) use ($max, $team): void { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); $t = $team($k, '10:00'); Speicher::tun("UPDATE termine SET stand = 'nicht_erschienen' WHERE id = ?", [$t]); },
    'Verzeichnis nicht lesbar' => null,
];
$andere = static function (PraxisherzModul $k): int { $a = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]); Terminarten::zeitenSpeichern($k, $a, ['mi' => '8-9', 'do' => '8-9', 'fr' => '8-9']); Menue::speichern($k, ['telefon' => '1', 'gesperrt' => '1'], 'x', $a); return (int)Terminarten::eine($a)['nr']; };
foreach (['weitere Terminart', 'Akuttermin'] as $welche) {
$soll = null;
foreach ($faelle as $name => $anlegen) {
    [$dir, $k] = neuePraxis();
    $mit = $welche === 'Akuttermin' ? [] : ['terminart' => $andere($k)];
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    if ($anlegen) $anlegen($k); else file_put_contents("$dir/patienten/patienten.sqlite", 'kaputt');
    Verzeichnis::zuruecksetzen();
    $bild = [frage('halten', $a = anruf(), $mit)];
    $bild[] = frage('buchen', $a, ['nr' => 2, 'vorgang' => 'v1']);
    $bild[] = frei();
    $n = Speicher::zeile("SELECT ab FROM nachrichten WHERE wer = 'Telefon'");
    check($n && $n['ab'] >= Zeit::$jetzt + 60 && $n['ab'] <= Zeit::$jetzt + 180, "$name: Zeitpunkt der SMS");
    Zeit::$jetzt = $n['ab'] - 1; Nachricht::online($k); check(ausgang($dir) === [], "$name: vorher nichts");
    Zeit::$jetzt = uhr(HEUTE, '09:03'); Nachricht::online($k); $s = ausgang($dir);
    check(count($s) === 1, "$name: genau eine SMS");
    $bild[] = [$s[0]['an'], preg_replace('/\?pt#[A-Za-z0-9_-]{22}/', '?pt#…', $s[0]['text'])];
    // Zweiter Anruf mit derselben Nummer: bekommt wieder Zeiten, und dieselben wie jeder andere
    $bild[] = frage('halten', $a = anruf(), $mit); $bild[] = frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v2']); $bild[] = frei();
    check(!glob("$dir/meldungen/*") && $k !== null, "$name: nichts von selbst ins Verzeichnis");
    $soll ??= $bild;
    check($bild === $soll, "{$welche}, „{$name}“ sieht außen anders aus: " . json_encode([$soll, $bild], JSON_UNESCAPED_UNICODE));
}
check($soll[0]['stand'] === 'frei' && isset($soll[0]['terminart']) === ($welche !== 'Akuttermin'), $welche . ': ' . json_encode($soll[0]));
}
check($soll[3][0] === NUMMER && str_starts_with($soll[3][1], 'Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:05 Uhr.') && mb_strlen($soll[3][1]) <= 160 && $soll[4]['stand'] === 'frei', json_encode($soll, JSON_UNESCAPED_UNICODE));
PraxisherzPatienten::$ordner = '/nirgends'; Verzeichnis::zuruecksetzen();

// ---- Haltungen ändern das Angebot der Homepage nicht: nichts verschwindet, nichts bleibt für den Tag weg, nichts kommt dazu ----
$bilder = static function (PraxisherzModul $k): array { $s = soll(); unset($s['folge'], $s['zeit'], $s['gilt_bis']); foreach ($s['angebot'] as &$a) unset($a['bis']); return [$s, Speicher::zeilen("SELECT platz, stand, bleibt FROM online WHERE stand = 'angeboten' OR bleibt = 1 ORDER BY nr")]; };
foreach (['ohne Grenze' => [null, '', ''], 'Höchstzahl am Tag' => [null, '9', ''], 'in der Woche' => [null, '', '14'], 'je Zeitraum' => [9, '', '']] as $name => [$je, $tag, $woche]) {
    [$dir, $k] = neuePraxis(true, WOCHE, $je);
    if ($tag . $woche !== '') { Obergrenze::speichern('akut', ['max_tag' => $tag, 'max_woche' => $woche]); for ($i = 0; $i < 3; $i++) { Online::schritt($k); bote(); } Online::schritt($k); }
    $vorher = $bilder($k); $offen = angebot();
    check(count($offen) > 1, "$name: etwas steht auf der Homepage");
    $h = [];
    foreach ([1, 2] as $i) { $x = frage('halten', $h[$i] = anruf(), ['nummer' => '+4917012345' . $i]); check($i === 2 || ($x['stand'] === 'frei' && !array_intersect(zeiten($x), $offen)), "$name: nur Zeiten, die nicht auf der Homepage stehen " . json_encode(zeiten($x))); }
    for ($i = 0; $i < 3; $i++) { Zeit::$jetzt += 5; Online::schritt($k); melden(); }
    check($bilder($k) === $vorher, "$name: Angebot unverändert, solange jemand wählt: " . json_encode([$offen, angebot(), $bilder($k)[1] === $vorher[1]]));
    foreach ($h as $x) frage('loslassen', $x);
    Online::schritt($k);
    check($bilder($k) === $vorher, "$name: auch danach unverändert");
}
// Genau voll: zwei online, der Rest wird gehalten. Vergibt das Team jetzt noch bewusst darüber, geht trotzdem keine Zeit von der Homepage zurück: In fünf Minuten kann die Haltung schon weg sein
[$dir, $k] = neuePraxis(true, WOCHE, null, '5');
$offen = angebot(); $x = frage('halten', $a = anruf());
check(count($offen) === 2 && count(array_filter($x['zeiten'], static fn(array $z): bool => Zeit::tagVon($z['beginn']) === HEUTE)) === 3 && Obergrenze::rest('akut', HEUTE)['tag'] === 0, 'Tag voll: ' . json_encode([$offen, zeiten($x)]));
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr(HEUTE, frei()[0] ?? '10:55'), 'patient' => MAX, 'mehr' => '1'], 'x'); Online::schritt($k);
check(angebot() === $offen, 'die Homepage behält ihre Zeiten: ' . json_encode([$offen, angebot()]));
// Wird gebucht, zählt der Termin wie einer vom Team
[$dir, $k] = neuePraxis(true); $davor = angebot(); $x = bucht_am_telefon(); Online::schritt($k);
check($x['antwort']['stand'] === 'gebucht' && !in_array(Termine::eins($k, $x['termin'])['uhr'], angebot(), true), 'gebucht neben der Homepage');

// ---- Menü, Team und Homepage im selben Augenblick ----
$doppelt = static function (string $wo): void {
    check(Speicher::zahl("SELECT COUNT(*) FROM (SELECT beginn FROM termine WHERE stand = 'gebucht' AND eingeschoben = 0 GROUP BY beginn HAVING COUNT(*) > 1)") === 0, "$wo: nie zwei auf einer Zeit");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht' AND eingeschoben = 1") === 0, "$wo: niemand eingeschoben");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht' AND id NOT IN (SELECT termin FROM zellen WHERE termin IS NOT NULL)") === 0, "$wo: jeder Termin hat Kästchen");
    $soll = 0; foreach (Speicher::zeilen("SELECT zellen FROM menue WHERE stand = 'gehalten'") as $z) $soll += count(json_decode($z['zellen'], true));
    check(Speicher::zahl("SELECT COUNT(*) FROM zellen WHERE art = 'gesperrt'") === $soll, "$wo: keine übrigen Kästchen");
};
for ($i = 0; $i < 3; $i++) {
    [$dir, $k] = neuePraxis(true);
    // Zwei Anrufer wählen gerade und drücken jetzt ihre Taste; zwei neue fragen nach Zeiten; das Team vergibt dieselben Zeiten; auf der Homepage bucht jemand
    $h1 = frage('halten', $a1 = anruf()); $h2 = frage('halten', $a2 = anruf(), ['nummer' => '+491701234568']);
    $b1 = auftrag('buchen', $a1, ['nr' => 1, 'vorgang' => 'v1']); $b2 = auftrag('buchen', $a2, ['nr' => 1, 'vorgang' => 'v2', 'nummer' => '+491701234568']);
    $n1 = auftrag('halten', anruf(), ['nummer' => '+491701234569']);
    $web = angebot(); $b = $web ? bucht($web[0]) : '';
    $z = [$h1['zeiten'][0]['beginn'], $h2['zeiten'][0]['beginn'] ?? 0, uhr(HEUTE, frei()[0]), $web ? uhr(HEUTE, $web[0]) : 0];
    Speicher::zuruecksetzen();
    $s = sprintf('%.3f', microtime(true) + 0.7);
    $p = [kind('menue', $dir, (string)Zeit::$jetzt, "$s|0"), kind('homepage', $dir, (string)Zeit::$jetzt, "$s|0")];
    for ($j = 0; $j < 6; $j++) $p[] = kind((string)$j, $dir, (string)Zeit::$jetzt, "$s|" . $z[$j % 4]);
    $aus = array_map(ende(...), $p);
    check(!preg_grep('/rror|Exception/', $aus), 'Prozesse: ' . json_encode($aus));
    MenueAuftrag::runde($k); Online::schritt($k);
    $doppelt("Runde $i");
    check(antwort($b1) === ['stand' => 'gebucht', 'beginn' => $z[0], 'sms' => true] && antwort($b2)['stand'] === ($z[1] ? 'gebucht' : 'weg') && antwort($n1) !== null, "Runde $i: Was gehalten wird, bekommt auch der Anrufer " . json_encode($aus));
    check($b === '' || Speicher::zahl("SELECT COUNT(*) FROM termine WHERE quelle = 'homepage' AND beginn = ?", [$z[3]]) === 1, "Runde $i: Buchung der Homepage");
}
// Acht Runden zugleich über dieselben Aufträge: jeder wird einmal beantwortet
[$dir, $k] = neuePraxis();
$n = []; for ($i = 0; $i < 3; $i++) { frage('halten', $a = anruf(), ['nummer' => '+4917012340' . $i]); $n[] = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => "v$i", 'nummer' => '+4917012340' . $i]); }
Speicher::zuruecksetzen(); $s = sprintf('%.3f', microtime(true) + 0.7);
$aus = array_map(ende(...), array_map(static fn(int $i): array => kind('menue', $dir, (string)Zeit::$jetzt, "$s|0"), range(1, 8)));
$doppelt('acht Dienste'); check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 3 && count(array_filter(array_map(antwort(...), $n), static fn(?array $a): bool => ($a['stand'] ?? '') === 'gebucht')) === 3 && glob(Menue::ordner('arbeit/*')) === [], 'acht Dienste, drei Buchungen: ' . json_encode($aus));

// ---- Abbruch an jeder Stelle des Buchens und Haltens: nichts Halbes, der nächste Lauf holt nach ----
foreach (["AFTER UPDATE ON main.menue WHEN new.stand = 'frei'", 'AFTER DELETE ON main.zellen', 'AFTER INSERT ON main.zellen', 'AFTER INSERT ON main.termine', 'AFTER INSERT ON main.verlauf', 'AFTER INSERT ON main.vorgaenge', 'AFTER INSERT ON main.klaeren', 'AFTER INSERT ON main.nachrichten', "AFTER UPDATE ON main.menue WHEN new.stand = 'gebucht'", 'AFTER INSERT ON main.menue_auftraege'] as $wo) {
    [$dir, $k] = neuePraxis(); frage('halten', $a = anruf());
    $n = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']); Speicher::zuruecksetzen();
    check(ende(kind('stirbt', $dir, (string)Zeit::$jetzt, $wo)) === '', "Abbruch: $wo");
    check(antwort($n) === null && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 3, "$wo: keine Antwort, kein Termin, noch gehalten");
    MenueAuftrag::runde($k);
    check(antwort($n)['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 1, "$wo: genau ein Termin, eine SMS"); $doppelt($wo);
}
[$dir, $k] = neuePraxis(); $n = auftrag('halten', $a = anruf()); Speicher::zuruecksetzen();
ende(kind('stirbt', $dir, (string)Zeit::$jetzt, 'AFTER INSERT ON main.menue')); check(kaestchen() === 0, 'halten abgebrochen: nichts belegt');
Zeit::$jetzt += 20; MenueAuftrag::runde($k); check(antwort($n) === ['stand' => 'voll'] && kaestchen() === 0, 'zu spät für „halten“: Es bleibt nichts gehalten');

// ---- Datenbank belegt: Die Frist zählt erst, wenn die Sperre da ist ----
pcntl_async_signals(true);
foreach ([3000 => 'gebucht', 9500 => 'weg'] as $ms => $stand) {
    [$dir, $k] = neuePraxis(); frage('halten', $a = anruf()); $n = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']);
    $p = kind('haelt', $dir, (string)Zeit::$jetzt, (string)$ms); fgets($p[1][1]);
    $von = Zeit::$jetzt; $start = microtime(true);
    pcntl_signal(SIGALRM, static function () use ($von, $start): void { Zeit::$jetzt = $von + (int)(microtime(true) - $start); pcntl_alarm(1); }); pcntl_alarm(1);      // die Uhr läuft mit
    try { MenueAuftrag::runde($k); } catch (PDOException) { }
    MenueAuftrag::runde($k);
    pcntl_alarm(0); ende($p);
    check(antwort($n)['stand'] === $stand && Speicher::zahl('SELECT COUNT(*) FROM termine') === ($stand === 'gebucht' ? 1 : 0), "Datenbank $ms ms belegt: $stand"); $doppelt("$ms ms");
}

// ---- Der Dienst selbst ----
[$dir, $k] = neuePraxis(true); file_put_contents("$dir/homepage/plugin.txt", ''); @unlink(Menue::ordner('bereit.json')); @unlink(Online::marke());
$h = auftrag('halten', $a = anruf()); Speicher::zuruecksetzen();
$p = kind('dienst', $dir, (string)Zeit::$jetzt, '4');
$warten = static function (callable $da): float { $s = microtime(true); while (!$da() && microtime(true) - $s < 5) { usleep(20000); clearstatcache(); } return microtime(true) - $s; };
$warten(static fn(): bool => is_file(Menue::ordner("antworten/$h.json"))); check(($x = antwort($h)) && $x['stand'] === 'frei', 'der Dienst antwortet');
$b = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']);
$s = $warten(static fn(): bool => is_file(Menue::ordner("antworten/$b.json"))); check(antwort($b)['stand'] === 'gebucht' && $s < 2, "zügig ($s s)");
ordnetZu('v1', ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 1);
$aus = ende($p);
check($aus === "1 frei, 1 gebucht\n", 'Protokoll nur mit Zahlen: ' . json_encode($aus));
check(Termine::eins($k, 1)['patient'] === MAX && Menue::lebt() && json_decode((string)file_get_contents(Menue::ordner('bereit.json')), true)['an'] === true && is_file("$dir/austausch/termine/v1.json") && is_file(Online::marke()), 'zugeordnet, Lebenszeichen, Stand am Anliegen, Dienst für den Absagelink');
// Kaputte Datenbank: kein Lebenszeichen, und im Protokoll steht nichts aus dem Auftrag
unlink(Menue::ordner('bereit.json')); Speicher::zuruecksetzen(); rename("$dir/daten/kalender.db", "$dir/daten/weg.db"); foreach (['-wal', '-shm'] as $e) @unlink("$dir/daten/kalender.db$e"); file_put_contents("$dir/daten/kalender.db", str_repeat('kaputt', 500));
auftrag('halten', anruf()); $aus = ende(kind('dienst', $dir, (string)Zeit::$jetzt, '2'));
check(!is_file(Menue::ordner('bereit.json')) && !str_contains($aus, '4917') && str_contains($aus, 'kalender telefonmenü: '), 'ohne Datenbank kein Lebenszeichen: ' . $aus);
echo "Kalender: Telefonmenü nach außen immer gleich, gleichzeitig, bei Abbruch und als Dienst in Ordnung.\n";
