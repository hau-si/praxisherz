<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Terminerinnerung, wenn etwas dazwischenkommt: Versand gestört oder ausgelastet, Absage und Widerruf, während sie noch im Ausgang liegt, zwei Dienste zugleich, geschlossene Praxis,
// geänderte Nummer, Antwort auf einen Klick ohne Nummer am Termin. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Erinnerung, ErinnerungAnsicht, Klaeren, Nachricht, Online, Speicher, Terminarten, Termine, Verschieben, Zeit};

const TEXTE = ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']];
$jetzt = Zeit::$jetzt;
if (($argv[1] ?? '') === 'kind') {                                                                    // zweiter Dienst im selben Augenblick
    $dir = $argv[2]; Zeit::$jetzt = (int)$argv[3];
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $k = modul($dir);
    while (microtime(true) < (float)$argv[4]) usleep(500);
    echo Erinnerung::lauf($k);
    exit(0);
}
$auf = static function (string $tag, string $uhr): void { Zeit::$jetzt = uhr($tag, $uhr); };
$db = static function (string $sql): void { (new PDO('sqlite:' . $GLOBALS['dir'] . '/patienten/patienten.sqlite'))->exec($sql); Verzeichnis::zuruecksetzen(); };
$ausgang = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
/** Dienst der Basis: alles, was im Ausgang liegt (oder nur eine Art), verschickt oder gescheitert */
$basis = static function (string $stand, string $nur = ''): void {
    foreach (glob($GLOBALS['dir'] . '/ausgang/*.json') ?: [] as $f) if ($nur === '' || json_decode((string)file_get_contents($f), true)['art'] === $nur) { file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => $stand === 'fehler' ? 'Nicht erreichbar.' : ''])); unlink($f); }
};
const LEUTE = [['4711', 'Max', 'Mustermann', '1970-04-01', '0170 1234567', 'max@example.org'], ['12', 'Eva', 'Beispiel', '1980-01-01', '0171 7654321', ''], ['13', 'Kim', 'Muster', '1990-02-02', '', 'kim@example.org'], ['14', 'Jonas', 'Beispiel', '1960-03-03', '0172 1112223', '']];
/** Frische Praxis, Erinnerung an, alle haben zugestimmt */
$praxis = static function (array $ereignisse = []) use ($jetzt, $db): PraxisherzModul {
    global $dir, $wp;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, $ereignisse, [], ['texte' => TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = $jetzt;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    foreach (LEUTE as [$n, $v, $name, $geb, $handy, $mail]) Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $v, 'nachname' => $name, 'geburt' => $geb, 'handy' => $handy, 'email' => $mail], 'patient');
    $db("UPDATE patienten SET einw_erinnerung = 'ja'");
    ErinnerungAnsicht::$modul = $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $GLOBALS['B'] = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
    Terminarten::zeitenSpeichern($k, $GLOBALS['B'], ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
    Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => [$GLOBALS['B']]]);
    return $k;
};
$wer = static fn(int $i): array => ['nummer' => LEUTE[$i][0], 'vorname' => LEUTE[$i][1], 'nachname' => LEUTE[$i][2], 'geburtsdatum' => LEUTE[$i][3]];
$neu = static function (string $uhr, int $i = 0, array $mehr = [], string $tag = '2027-01-15') use (&$k, $wer): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $wer($i), 'handy' => '', 'schon' => 1], 'Carla')['id']; };
$lage = static function (int $id) use (&$k): array { return Erinnerung::lage($k, (array)Termine::eins($k, $id)); };
$zeile = static function (int $id) use (&$k): string { return strip_tags(ErinnerungAnsicht::zeile((array)Termine::eins($k, $id))); };
$zahl = static fn(string $wo = '1'): int => Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE $wo");

// ---- Der SMS-Dienst ist gestört: Die Basis versucht es 30 Minuten lang. So lange kommt nichts dazu, sonst scheiterten nacheinander alle ----
$k = $praxis();
foreach (['08:00', '08:10', '08:20', '08:30', '08:40', '08:50'] as $i => $u) $neu($u, $i % 2 ? 1 : 0);
$kim = $neu('09:30', 2);
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 2 && $zahl() === 2, 'die ersten beiden');
for ($m = 5; $m <= 25; $m += 5) { $auf('2027-01-14', sprintf('10:%02d', $m)); check(Erinnerung::lauf($k) === ($m === 5 ? 1 : 0), "gestört, 10:$m"); }
check($zahl("weg = 'sms'") === 2 && $zahl("weg = 'mail'") === 1 && $zeile($kim) === 'heute erinnert', 'nur die E-Mail ging hinaus: Ihr Weg ist nicht gestört');
$basis('fehler', 'sms'); $basis('gesendet', 'mail');
$auf('2027-01-14', '10:35'); check(Erinnerung::lauf($k) === 0, 'gescheitert: Pause');
$auf('2027-01-14', '11:00'); check(Erinnerung::lauf($k) === 1 && Erinnerung::lauf($k) === 0, 'eine als Probe'); $basis('gesendet');
$auf('2027-01-14', '11:05'); check(Erinnerung::lauf($k) === 2, 'geht wieder'); $basis('gesendet');
$auf('2027-01-14', '11:10'); check(Erinnerung::lauf($k) === 1 && $zahl("stand = 'fehler'") === 2 && $zahl() === 7, 'alle anderen kamen an: ' . $zahl());

// ---- Viele SMS in dieser Stunde (Absagen eines Tages): Erinnerungen warten, statt an der Grenze der Basis zu scheitern ----
$k = $praxis(); $t = $neu('08:00');
$auf('2027-01-14', '10:00');
for ($i = 0; $i < 40; $i++) Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, job) VALUES(?, 'absage', ?, 'gesendet', ?, 'x', 'x')", [$t, $i, Zeit::jetzt() - 600]);
check(Erinnerung::lauf($k) === 0 && $zahl() === 0, 'wartet, nichts beansprucht');
$auf('2027-01-14', '10:51'); check(Erinnerung::lauf($k) === 1, 'danach');
$k = $praxis(); $t = $neu('08:00'); $x = $neu('09:00', 0, ['handy' => '0170 1234567']); $auf('2027-01-14', '09:50'); Nachricht::senden($k, $x, 'neu', 'x');
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 0, 'im Ausgang liegt seit zehn Minuten eine Bestätigung: Sie geht vor'); $basis('gesendet'); check(Erinnerung::lauf($k) === 2, 'und nun');

// ---- Während sie noch im Ausgang liegt: abgesagt, verlegt, widerrufen. Sie wird zurückgeholt ----
foreach (['absagen', 'verlegen', 'widerrufen', 'nummer'] as $was) {
    $k = $praxis(); $t = $neu('10:00', 0, $was === 'nummer' ? ['handy' => '0170 1234567'] : []);
    $auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 1 && count($ausgang()) === 1, "$was: liegt im Ausgang");
    $auf('2027-01-14', '10:05');
    match ($was) {
        'absagen' => Termine::absagen($k, $t, 'x'),
        'verlegen' => Termine::verlegen($k, $t, ['tag' => '2027-01-20', 'uhr' => '09:00', 'schon' => 1], 'x'),
        'widerrufen' => $db("UPDATE patienten SET einw_erinnerung = 'nein'"),
        'nummer' => Termine::angabenAendern($k, $t, ['anliegen' => [], 'handy' => '0172 9998887'], 'x'),
    };
    if ($was === 'widerrufen') check(Erinnerung::lauf($k) === 0, 'der Dienst sieht noch einmal nach');
    check($ausgang() === [], "$was: zurückgeholt");
    if ($was === 'widerrufen') check($zeile($t) === 'keine Erinnerung: möchte keine', $zeile($t));
    if ($was === 'verlegen') check($zeile((int)Speicher::zeile("SELECT id FROM termine WHERE stand = 'gebucht'")['id']) === 'wird am Di 19.01. ab 10 Uhr erinnert', 'der neue Termin wird erinnert');
    $auf('2027-01-14', '10:15'); Erinnerung::lauf($k);
    if ($was === 'nummer') check(array_column($ausgang(), 'art') === ['mail'], 'andere Nummer: jetzt über den anderen hinterlegten Weg');
    else check($zahl() === 0 && $ausgang() === [], "$was: keine Spur, keine zweite");
}
// Zurückgenommen: Der Termin wurde nie erinnert, also kommt sie noch
$k = $praxis(); $t = $neu('10:00'); $auf('2027-01-14', '10:00'); Erinnerung::lauf($k); Termine::absagen($k, $t, 'x'); Termine::zurueckholen($k, $t, 'x', false, false);
check($zeile($t) === 'wird heute ab 10 Uhr erinnert' && Erinnerung::lauf($k) === 0, 'noch nicht: Sie könnte gerade doch hinausgegangen sein'); $auf('2027-01-14', '10:05'); check(Erinnerung::lauf($k) === 1 && count($ausgang()) === 1, 'dann genau eine');
// Der Dienst der Basis hatte sie schon in der Hand
$k = $praxis(); $t = $neu('10:00'); $auf('2027-01-14', '10:00'); Erinnerung::lauf($k); $job = (string)Speicher::zeile('SELECT job FROM erinnerungen')['job'];
Termine::absagen($k, $t, 'x'); Termine::zurueckholen($k, $t, 'x', false, false); file_put_contents("$dir/ausgang/$job.ergebnis", '{"stand":"gesendet","meldung":""}');
$auf('2027-01-14', '10:10'); check(Erinnerung::lauf($k) === 0 && $zeile($t) === 'heute erinnert' && $ausgang() === [], 'ging doch hinaus: keine zweite');

// ---- Nie in der Nacht, auch nicht, wenn der Versand stockt ----
$k = $praxis(); $neu('15:00', 0, ['einschieben' => '1']); $auf('2027-01-14', '19:40'); $los = time(); check(Erinnerung::lauf($k) === 1, 'abends');
check(abs($ausgang()[0]['bis'] - $los - 1200) < 5, 'nach 20 Uhr geht sie nicht mehr hinaus');

// ---- Zeitumstellung in der Nacht vor der Erinnerung (Sonntag, 31.10.2027): zehn Uhr bleibt zehn Uhr, abends und morgens ist Ruhe ----
$k = $praxis(); $neu('08:00', 0, [], '2027-11-01');
foreach (['09:59' => 0, '10:00' => 1] as $u => $n) { $auf('2027-10-31', $u); check(Erinnerung::lauf($k) === $n, "Zeitumstellung, $u"); }
$k = $praxis(); $neu('11:30'); foreach ([['2027-01-14', '20:00', 0], ['2027-01-15', '07:59', 0], ['2027-01-15', '08:00', 1]] as [$d, $u, $n]) { $auf($d, $u); check(Erinnerung::lauf($k) === $n, "Server war aus: $d $u"); }
$job = (string)Speicher::zeile('SELECT job FROM erinnerungen')['job']; check(!$k->nachrichtZurueck($job) && $k->nachrichtZurueck($job, true) && !$k->nachrichtZurueck($job, true), 'ohne Wartezeit nur, wenn es ausdrücklich verlangt ist');

// ---- Zwei Dienste im selben Augenblick ----
$k = $praxis(); foreach (['08:00', '08:10', '08:20'] as $i => $u) $neu($u, $i % 2); $auf('2027-01-14', '10:00');
$los = (string)(microtime(true) + 1.5); $kinder = [];
for ($i = 0; $i < 4; $i++) $kinder[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'kind', $dir, (string)Zeit::$jetzt, $los], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
$summe = 0; foreach ($kinder as [$p, $r]) { $x = stream_get_contents($r[1]); $f = stream_get_contents($r[2]); check($f === '' && ctype_digit($x), "Dienst: $x $f"); $summe += (int)$x; proc_close($p); }
check($summe === $zahl() && $summe === count($ausgang()) && Speicher::zahl('SELECT COUNT(DISTINCT termin) FROM erinnerungen') === $summe && $summe <= 3, "jede genau einmal: $summe");

// ---- Die Praxis hat dann inzwischen geschlossen und niemand hat es geklärt ----
$k = $praxis(); $t = $neu('08:00');
verbinden($dir, [['art' => 'schliessung', 'von' => '2027-01-15', 'bis' => '2027-01-15', 'titel' => 'Fortbildung', 'zeiten' => [], 'stunden' => []]], [], ['texte' => TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]); $k = modul($dir); ErinnerungAnsicht::$modul = $k;
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 0 && $zeile($t) === 'keine Erinnerung: Praxis hat dann geschlossen', $zeile($t));

// ---- Die Nummer hat sich geändert ----
$k = $praxis(); $t = $neu('08:00', 0, ['handy' => '0170 1234567']);
$rid = (int)PraxisherzPatienten::finden('4711', 'Max', 'Mustermann', '1970-04-01')['rid'];
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); Verzeichnis::speichern($rid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0172 9998887', 'email' => ''], 'patient'); Verzeichnis::zuruecksetzen();
check($zeile($t) === 'wird am Do 14.01. ab 10 Uhr erinnert', $zeile($t));
$auf('2027-01-14', '10:00'); Erinnerung::lauf($k);
check(array_column($ausgang(), 'an') === ['+491729998887'], 'an die Nummer, die jetzt beim Patienten steht, nie an die frühere: ' . json_encode($ausgang()));

// ---- Kein Handy am Termin: Wer über den Link verschiebt, erfährt es trotzdem; ohne jedes Handy führt der Link nur zum Absagen ----
$online = static function () use (&$k, &$wp): void { Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k); Speicher::tun('UPDATE terminarten SET online = 1, verschieben = 1'); $wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.18.0']); };
$k = $praxis(); $online(); $t = $neu('10:00'); $auf('2027-01-14', '10:00'); $wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.18.0']); Erinnerung::lauf($k);
check(preg_match('~\?pt#([A-Za-z0-9_-]{22})[A-Za-z0-9_-]{4} ~', $s = $ausgang()[0]['text'], $m) === 1, $s); $basis('gesendet');
$n = Verschieben::annehmen($k, ['code' => $m[1], 'von' => uhr('2027-01-15', '10:00')], str_repeat('a', 32), $platz = ['nr' => 0, 'platz' => 'x', 'terminart' => $B, 'beginn' => uhr('2027-01-18', '11:00'), 'ende' => uhr('2027-01-18', '11:10'), 'zellen' => '[]', 'fenster' => 0, 'kontingent' => 0, 'tag' => '2027-01-18'], uhr('2027-01-18', '11:00'), Zeit::jetzt());
Verschieben::annehmen($k, ['code' => $m[1], 'von' => uhr('2027-01-15', '10:00')], str_repeat('b', 32), null, uhr('2027-01-18', '11:30'), Zeit::jetzt());
Zeit::$jetzt += 240; Nachricht::online($k); $s = $ausgang();
check(count($s) === 1 && $s[0]['an'] === '+491701234567' && str_contains($s[0]['text'], 'ist jetzt am Montag, 18. Januar um 11:00 Uhr'), 'eine SMS an die hinterlegte Nummer, auch nach zwei Klicks: ' . json_encode($s, JSON_UNESCAPED_UNICODE));
check(in_array('verschieben_alt', array_column(Klaeren::offen(), 'grund'), true), 'der zweite Wunsch steht beim Team');
$k = $praxis(); $online(); $t = $neu('10:00', 2); $auf('2027-01-14', '10:00'); $wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.18.0']); Erinnerung::lauf($k); $s = $ausgang()[0];
check($s['art'] === 'mail' && preg_match('~\n\nAbsagen: https://www\.example\.org/\?pt#([A-Za-z0-9_-]{22})\n~', $s['text'], $m) === 1 && !str_contains($s['text'], 'Ändern'), $s['text']);
check(Termine::absagenPerLink($k, $m[1], Zeit::jetzt()) === $t && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0, 'abgesagt, ohne Handy auch keine SMS');
// Möchte keine SMS: Auch die Antwort auf den Klick kommt nicht als SMS
$k = $praxis(); $online(); $db("UPDATE patienten SET einw_sms = 'nein'"); $t = $neu('10:00', 0, ['handy' => '0170 1234567']); $auf('2027-01-14', '10:00'); $wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.18.0']); Erinnerung::lauf($k);
check($ausgang()[0]['art'] === 'mail' && preg_match('~#([A-Za-z0-9_-]{22})\n~', $ausgang()[0]['text'], $m) === 1 && Termine::absagenPerLink($k, $m[1], Zeit::jetzt()) === $t && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0, 'möchte keine SMS');

// ---- Wunsch zu verschieben, während der Praxisserver aus war: Das Team erfährt es ----
$k = $praxis(); $online(); $t = $neu('10:00', 0, ['handy' => '0170 1234567']); Termine::linkGeben($k, $t); $c = Termine::absageCode($k, (string)Termine::eins($k, $t)['link']); $auf('2027-01-15', '11:00');
Verschieben::annehmen($k, ['code' => $c, 'von' => uhr('2027-01-15', '10:00')], str_repeat('a', 32), $platz, uhr('2027-01-18', '11:00'), uhr('2027-01-14', '22:00'));
check(count($o = Klaeren::offen()) === 1 && Klaeren::text($o[0]) === 'wollte online auf Mo 18.01., 11:00 verschieben. Der Wunsch kam erst nach der Uhrzeit des Termins hier an. Bitte anrufen.' && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0, json_encode($o));

// ---- Die Praxis hat abgesagt, der Patient hat am Telefon schon einen neuen, dann wählt er über den Link noch einen ----
$k = $praxis(); $online(); $t = $neu('10:00', 0, ['handy' => '0170 1234567']); Termine::linkGeben($k, $t); $c = Termine::absageCode($k, (string)Termine::eins($k, $t)['link']);
Termine::absagen($k, $t, 'x'); $neu('08:00', 0, ['handy' => '0170 1234567'], '2027-01-19');
$n = Verschieben::annehmen($k, ['code' => $c, 'von' => uhr('2027-01-15', '10:00')], str_repeat('a', 32), ['terminart' => $B] + $platz, uhr('2027-01-18', '11:00'), Zeit::jetzt());
check(in_array(['doppelt', $n['termin']], array_map(static fn(array $o): array => [$o['grund'], $o['termin']], Klaeren::offen()), true), '„hat schon einen Termin“: ' . json_encode(Klaeren::offen()));
// ---- Einstellungen: nur eine dringende Terminart, ihr Name bleibt, wie er ist; Zeiten eines Tages von früh nach spät ----
$k = $praxis(); Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-9', 'di' => '8-9', 'mi' => '', 'do' => '', 'fr' => '']);
check(\PraxisherzKalender\Tagesplan::tag($k, '2027-01-18')['zeiten'] === [$B => '08:00–09:00', 'akut' => '10:00–11:00'], 'früh vor spät');
Speicher::tun("UPDATE terminarten SET aktiv = 0 WHERE kennung <> 'akut'");
check(str_contains(strip_tags(ErinnerungAnsicht::fold($k)), 'Bisher gibt es nur die Terminart „Akuttermin“. Für sie lohnt sich eine Erinnerung meist nicht.'), strip_tags(ErinnerungAnsicht::fold($k)));
echo "Terminerinnerung bei Störung, Absage und Widerruf: ok\n";
