<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// 20 echte Prozesse vergeben, verlegen und sagen im selben Augenblick ab: Nie liegen zwei Termine auf derselben Zeit, nie bleibt etwas Halbes. Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Anliegen, Belegt, Speicher, Terminarten, Termine, Zeit, Zeitsperre};
const PROZESSE = 20;

if (($argv[1] ?? '') === 'lauf') {
    [, , $dir, $art, $nr, $start, $was] = $argv;
    Speicher::$data = "$dir/daten";
    $k = modul($dir);
    Speicher::pdo();
    foreach (['Termine', 'Terminarten', 'Frei', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt'] as $c) class_exists('PraxisherzKalender\\' . $c);
    mt_srand((int)$nr);
    while (microtime(true) < (float)$start) usleep(100);
    $gut = [];
    $wer = ['patient' => ['nachname' => "Beispiel$nr"]];
    if ($was === 'einer') {
        try { $gut[] = Termine::vergeben($k, $wer + ['terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => '10:20'], 'x')['id']; } catch (Belegt) { }
    } elseif ($was === 'sperren') {
        // Die Hälfte sperrt 10:20 bis 10:40, die andere vergibt darin. Wer gesperrt hat, bekommt darin danach nichts mehr
        $zeit = ['tag' => '2027-02-02', 'uhr' => Zeit::uhr(620 + 5 * ((int)$nr % 4))];
        try {
            if ((int)$nr % 2) $gut[] = Termine::vergeben($k, $wer + $zeit + ['terminart' => 'akut'], 'x')['id'];
            else { Zeitsperre::setzen(['tag' => '2027-02-02', 'von' => '10:20', 'bis' => '10:40', 'wie' => (int)$nr % 4 ? 'woche' : 'einmal'], 'x'); Termine::vergeben($k, $wer + $zeit + ['terminart' => 'akut'], 'x'); $gut[] = -1; }
        } catch (Belegt) { }
    } elseif ($was === 'anliegen') {
        // Zwei am Tresen klicken am selben Anliegen verschiedene Zeiten an
        Anliegen::$austausch = "$dir/austausch";
        try { $gut[] = Anliegen::vergeben($k, ['code' => json_decode((string)file_get_contents("$dir/codes.json"), true)[(int)$nr], 'art' => 'akut', 'beginn' => (int)Zeit::punkt('2027-01-26', 600 + 5 * (int)$nr)], 'carla', 'Carla Muster')['termin']; } catch (Belegt | InvalidArgumentException) { }
    } else for ($i = 0; $i < 15; $i++) try {
        // Bunt gemischt: zwei Terminarten (5 und 30 Minuten) im selben Zeitraum, dazu Verlegen, Absagen, Einschieben
        $m = mt_rand(0, 23) * 5; $a = mt_rand(0, 1) ? 'akut' : $art;
        $zeit = ['tag' => '2027-01-19', 'uhr' => Zeit::uhr(600 + ($a === 'akut' ? $m : intdiv($m, 30) * 30))];
        $tun = $gut ? mt_rand(0, 9) : 0;
        if ($tun < 6) $gut[] = Termine::vergeben($k, $wer + $zeit + ['terminart' => $a, 'einschieben' => mt_rand(0, 19) === 0], 'x')['id'];
        elseif ($tun < 8) { $n = array_key_last($gut); $gut[$n] = Termine::verlegen($k, $gut[$n], $zeit, 'x')['id']; }
        else Termine::absagen($k, array_pop($gut), 'x');
    } catch (Belegt | InvalidArgumentException) { }
    echo json_encode($gut);
    exit(0);
}

$dir = einrichten();
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', ['di' => '10-12']);
$gross = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => 30]);
Terminarten::zeitenSpeichern($k, $gross, ['di' => '10-12'], 3);
Speicher::zuruecksetzen();

/** @return list<list<int>> je Prozess die Nummern seiner Termine */
$alle = static function (string $was) use ($dir, $gross): array {
    $start = sprintf('%.3f', microtime(true) + 0.8);
    $p = [];
    for ($i = 0; $i < PROZESSE; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, $gross, (string)$i, $start, $was], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    return array_map(static function (array $x): array {
        $aus = (string)stream_get_contents($x[1][1]); $fehler = (string)stream_get_contents($x[1][2]);
        proc_close($x[0]);
        check($fehler === '' && is_array($d = json_decode($aus, true)), 'Prozess: ' . substr($fehler . $aus, 0, 400));
        return $d;
    }, $p);
};

// 1. Alle wollen dieselbe Zeit: genau einer bekommt sie
$e = $alle('einer');
check(count(array_filter($e)) === 1 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1 && Speicher::zahl('SELECT COUNT(*) FROM zellen') === 1, 'genau einer: ' . json_encode($e));

// 2. Durcheinander: 20 × 15 Schritte
$e = $alle('bunt');
$t = Speicher::zeilen("SELECT id, terminart, beginn, ende, eingeschoben FROM termine WHERE tag = '2027-01-19' AND stand = 'gebucht' ORDER BY beginn");
check(count($t) >= 2 && count($t) === count(array_merge(...$e)), 'Termine: ' . count($t));
$fest = array_values(array_filter($t, static fn(array $x): bool => !(int)$x['eingeschoben']));
foreach ($fest as $i => $a) foreach (array_slice($fest, $i + 1) as $b) check((int)$a['ende'] <= (int)$b['beginn'] || (int)$b['ende'] <= (int)$a['beginn'], 'zwei Termine überschneiden sich: ' . $a['id'] . ' und ' . $b['id']);
foreach ($fest as $a) check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$a['id']]) === intdiv((int)$a['ende'] - (int)$a['beginn'], 300), 'halb belegt: ' . $a['id']);
check(Speicher::zahl("SELECT COUNT(*) FROM zellen z LEFT JOIN termine t ON t.id = z.termin WHERE t.stand IS NOT 'gebucht'") === 0, 'Kästchen ohne gültigen Termin');
$n = count(array_filter($fest, static fn(array $x): bool => $x['terminart'] === $gross));
check($n <= 3 && Speicher::zahl('SELECT COUNT(*) FROM kontingent') === $n, "höchstens drei: $n");
check((string)Speicher::pdo()->query('PRAGMA integrity_check')->fetchColumn() === 'ok' && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Datenbank heil');
// Gegenprobe: Der Schlüssel der Kästchen selbst lehnt ab, auch wenn das Programm nicht mehr gefragt würde
$z = Speicher::zeile("SELECT * FROM zellen WHERE termin IS NOT NULL LIMIT 1");
scheitert(fn() => Speicher::tun('INSERT INTO zellen(ressource, spur, zelle, art, termin) VALUES(?, ?, ?, ?, ?)', array_values($z)), PDOException::class, 'einmaliger Schlüssel');
// 3. und 4. Alle vergeben am selben Anliegen, jeder eine andere freie Zeit: ein Termin, eine Standdatei. Dann hat derselbe Patient zwanzig Anliegen: auch nur ein Termin
mkdir("$dir/austausch/uebergabe", 0700, true);
foreach (['20270126_085500_ab', ''] as $vorgang) {
$codes = [];
foreach (Speicher::zeilen("SELECT id FROM termine WHERE tag = '2027-01-26' AND stand = 'gebucht'") as $x) Termine::absagen($k, (int)$x['id'], 'x');
for ($i = 0; $i < PROZESSE; $i++) {
    $codes[] = $c = bin2hex(random_bytes(16));
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $d = ['zeit' => time(), 'login' => 'carla', 'vorgang' => $vorgang ?: '20270126_09' . sprintf('%02d', $i) . '00_ab', 'kennung' => bin2hex(random_bytes(16)), 'fuer' => '', 'patient' => MAX, 'handy' => '', 'weg' => 'keine', 'stimmt' => false, 'anlass' => '', 'rezept' => false, 'au' => false];
    file_put_contents("$dir/austausch/uebergabe/" . Anliegen::name($c) . '.json', json_encode(['v' => 1, 'daten' => base64_encode($n . sodium_crypto_secretbox(json_encode($d), $n, Anliegen::schluessel($c)))]));
}
file_put_contents("$dir/codes.json", json_encode($codes));
$e = $alle('anliegen');
check(count(array_filter($e)) === 1 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = '2027-01-26' AND stand = 'gebucht'") === 1, ($vorgang !== '' ? 'ein Anliegen' : 'ein Patient, viele Anliegen') . ', ein Termin: ' . json_encode($e));
if ($vorgang !== '') check(json_decode((string)file_get_contents("$dir/austausch/termine/$vorgang.json"), true)['termin'] === array_merge(...$e)[0], 'die Standdatei nennt ihn');
}
// 5. Zeit sperren und vergeben im selben Augenblick
$e = array_merge(...$alle('sperren'));
$t2 = Speicher::zeilen("SELECT id, beginn FROM termine WHERE tag = '2027-02-02' AND stand = 'gebucht' AND eingeschoben = 0");
check(!in_array(-1, $e, true) && count($t2) === count($e) && count($t2) <= 4 && in_array(Speicher::zahl('SELECT COUNT(*) FROM zeitsperren'), [1, 2], true), 'je Art höchstens eine Sperre (war „jede Woche“ zuerst da, braucht es die andere nicht), danach nichts mehr vergeben: ' . json_encode($e) . Speicher::zahl('SELECT COUNT(*) FROM zeitsperren'));
echo 'Kalender: ' . PROZESSE . ' gleichzeitige Prozesse, ' . count($t) . " Termine ohne Überschneidung.\n";
