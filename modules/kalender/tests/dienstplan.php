<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Arbeitsplätze aus dem Dienstplan (dienste.json des Moduls Personal): strenges Lesen, Lücken, Pausen und Wechsel, so viele Termine zugleich wie Eingeteilte und Plätze, 20 gleichzeitige Klicks, Homepage und Telefonmenü,
// Einschieben und Rückgängig, „Termine klären“ bei zu wenigen, Wechsel des Arbeitsplatzes, Zeitumstellung, Einstellungen. Nur erfundene Daten; heute = Dienstag, 12.01.2027.
if (($argv[1] ?? '') === 'lauf') {
    require __DIR__ . '/hilfe.php';
    [, , $dir, $nr, $start, $art] = $argv;
    \PraxisherzKalender\Speicher::$data = "$dir/daten"; \PraxisherzKalender\Besetzung::$ordner = "$dir/personal"; $k = modul($dir); \PraxisherzKalender\Speicher::pdo();
    foreach (['Termine', 'Terminarten', 'Frei', 'Ressourcen', 'Dienstplan', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt'] as $c) class_exists('PraxisherzKalender\\' . $c);
    while (microtime(true) < (float)$start) usleep(100);
    try { echo \PraxisherzKalender\Termine::vergeben($k, ['patient' => ['nachname' => "Beispiel$nr"], 'terminart' => $art, 'tag' => '2027-01-14', 'uhr' => '10:00'], 'x')['id']; }
    catch (\PraxisherzKalender\Belegt $e) { if ($e->mehr) echo 'falsch'; }
    exit(0);
}
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Abgeben, Absagelink, Ausfall, Belegt, Besetzung, Dienstplan, Frei, Hinweise, MenueAngebot, Oeffnung, Online, OnlineAngebot, Pflege, Ressourcen, Speicher, T2medSperre, Terminarten, Termine, Warteliste, Wunsch, Zeit, Zeitplan, Zeitsperre};

verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
$GLOBALS['kal_test_modul'] = $k = modul($dir); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal"; mkdir("$dir/personal");
$paket = Oeffnung::paket($k); $datei = "$dir/personal/dienste.json";
/** Dienstplan melden. $tage = Tag → [Bereich → Abschnitte]; alle Wochen dieser Tage gelten als veröffentlicht, $wochen kommen dazu */
$melden = static function (array $tage, array $mehr = [], array $wochen = []) use ($datei): void {
    foreach (array_keys($tage) as $t) $wochen[Zeit::montag((string)$t)] ??= 'plan';
    file_put_contents($datei, json_encode($mehr + ['format' => 1, 'von' => '2027-01-12', 'bis' => '2028-02-16', 'standard' => true, 'wochen' => (object)$wochen, 'muster' => array_map(static fn(array $m): object => (object)$m, array_values($tage)), 'tage' => (object)array_flip(array_keys($tage))]));
};
const DO14 = '2027-01-14';
const PERSON = ['nachname' => 'Beispiel', 'vorname' => 'Ina', 'geburtsdatum' => '1970-04-01'];

// ==== 1. Lesen: Stimmt etwas nicht, gilt die ganze Datei nicht ============================================================
$muster = dirname(__DIR__, 2) . '/personal/tests/dienste-beispiel.json';
check(file_get_contents(__DIR__ . '/dienste-beispiel.json') === file_get_contents($muster), 'dieselbe Beispieldatei wie im Modul Personal');
check(Dienstplan::lesen() === null && Dienstplan::zustand() === '' && Dienstplan::stand() === '' && Dienstplan::zahl(3, DO14, 600) === null, 'ohne Datei keine Grenze');
copy($muster, $datei); $heute = Zeit::$jetzt; Zeit::$jetzt = uhr('2027-01-04', '09:00');
check(Dienstplan::zustand() === 'an' && Dienstplan::zahl(3, '2027-01-25', 480) === 2 && Dienstplan::zahl(3, '2027-01-25', 600) === 1 && Dienstplan::zahl(3, '2027-01-25', 720) === 0 && Dienstplan::zahl(5, '2027-01-25', 480) === 0
    && Dienstplan::zahl(3, '2027-01-26', 480) === 0 && Dienstplan::zahl(3, '2028-02-09', 480) === null && Dienstplan::zahl(3, '2027-01-03', 480) === null, 'Beispieldatei gelesen');
Zeit::$jetzt = $heute; check(Dienstplan::lesen() === null, 'acht Tage alt gilt sie nicht mehr');
$gut = (array)json_decode((string)file_get_contents($datei), true);
$gut = ['von' => '2027-01-12', 'wochen' => ['2027-01-11' => 'plan'], 'muster' => [['3' => [[480, 600, 2], [600, 720, 1]]]], 'tage' => ['2027-01-12' => 0]] + $gut;
$so = static function (array $mehr) use ($gut, $datei): bool { file_put_contents($datei, json_encode($mehr + $gut)); return Dienstplan::lesen() !== null; };
check($so([]), 'gültig');
foreach (['Format' => ['format' => 2], 'von' => ['von' => '12.01.2027'], 'bis vor von' => ['bis' => '2027-01-11'], 'standard' => ['standard' => 1], 'Woche kein Montag' => ['wochen' => ['2027-01-12' => 'plan']], 'Woche unbekannt' => ['wochen' => ['2027-01-11' => 'entwurf']],
    'muster fehlt' => ['muster' => null], 'Muster unbekannt' => ['tage' => ['2027-01-12' => 1]], 'Nummer als Text' => ['tage' => ['2027-01-12' => '0']], 'Tag außerhalb' => ['tage' => ['2027-01-11' => 0]], 'kein Tag' => ['tage' => ['2027-02-30' => 0]],
    'Bereich 0' => ['muster' => [['0' => [[1, 2, 1]]]]], 'Bereich als Wort' => ['muster' => [['labor' => [[1, 2, 1]]]]], 'verkehrt herum' => ['muster' => [['3' => [[600, 480, 1]]]]], 'überschneidet sich' => ['muster' => [['3' => [[480, 600, 1], [590, 700, 1]]]]],
    'unsortiert' => ['muster' => [['3' => [[600, 700, 1], [480, 600, 1]]]]], 'nach Mitternacht' => ['muster' => [['3' => [[1400, 1445, 1]]]]], 'Zahl 0' => ['muster' => [['3' => [[480, 600, 0]]]]], 'Zahl 100' => ['muster' => [['3' => [[480, 600, 100]]]]],
    'Kommazahl' => ['muster' => [['3' => [[480, 600, 1.5]]]]], 'vier Angaben' => ['muster' => [['3' => [[480, 600, 1, 1]]]]], 'zu alt' => ['von' => '2027-01-04']] as $was => $mehr) check(!$so($mehr) && Dienstplan::zahl(3, '2027-01-12', 480) === null, $was);
check($so(['von' => '2027-01-05']), 'sieben Tage alt gilt noch');
file_put_contents($datei, json_encode($gut) . str_repeat(' ', 1 << 20)); check(Dienstplan::lesen() === null, 'zu groß');
file_put_contents($datei, '{"format":1,'); check(Dienstplan::lesen() === null, 'abgeschnitten');
rename($datei, "$dir/woanders.json"); file_put_contents("$dir/woanders.json", json_encode($gut)); symlink("$dir/woanders.json", $datei); check(Dienstplan::lesen() === null, 'kein Verweis'); unlink($datei);

// ==== Einrichten ===========================================================================================================
$BEREICHE = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['bereiche' => [['id' => 3, 'name' => 'Labor', 'farbe' => 2], ['id' => 5, 'name' => 'Empfang', 'farbe' => 3]], 'bereiche_uebernommen' => true]))];
check(anfrage('/')['code'] === 200 && Dienstplan::bereiche() === null, 'ohne Angabe der Basis nichts gemerkt');
anfrage('/', null, 'kalender', $BEREICHE);
check(Dienstplan::bereiche() === [3 => 'Labor', 5 => 'Empfang'], 'Bereiche gemerkt');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]);
Terminarten::zeitenSpeichern($k, $blut, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
$labor = Ressourcen::arbeitsplatz(3, 'Labor');
check($labor === Ressourcen::arbeitsplatz(3, 'Labor') && Ressourcen::liste()[1] === ['id' => $labor, 'person' => false, 'bereich' => 3, 'name' => 'Labor', 'login' => '', 'spuren' => 1, 'aktiv' => true], 'Eintrag nur einmal');
Ressourcen::bedarfSpeichern($k, $blut, [], [], true, $labor);
check(Ressourcen::bedarf($blut) === ['personen' => [], 'dazu' => [], 'platz' => $labor] && !Zeitplan::jePerson($blut) && Ressourcen::gleichzeitig($blut) === 1 && count(Zeitplan::je(Zeitplan::normal($blut, Zeit::heute()))) === 1, 'nur der Arbeitsplatz, ohne Person');
scheitert(fn() => Ressourcen::bedarfSpeichern($k, $blut, [], []), InvalidArgumentException::class, 'nichts gewählt');
foreach ([[[$labor], [], 0], [[], [$labor], 0], [[], [], 1], [[], [], 99]] as [$p, $d, $x]) scheitert(fn() => Ressourcen::bedarfSpeichern($k, $blut, $p, $d, false, $x), InvalidArgumentException::class, json_encode([$p, $d, $x]));
scheitert(fn() => Ressourcen::loeschen($labor), InvalidArgumentException::class, 'wird gebraucht'); scheitert(fn() => Ressourcen::schalten($labor, false), InvalidArgumentException::class, 'nicht auszuschalten');
$platz = static fn(string $art, string $t, string $u): array => array_values(array_filter(Frei::tag($art, $t, $paket)['plaetze'], static fn(array $p): bool => $p['uhr'] === $u))[0] ?? ['frei' => false, 'grund' => 'keine Zeit', 'unbesetzt' => false];
$frei = static fn(string $t, string $art = ''): array => array_column(array_filter(Frei::tag($art ?: $blut, $t, $paket)['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr');
$vergeben = static fn(string $uhr, array $mehr = [], string $tag = DO14, string $art = ''): int => Termine::vergeben($k, $mehr + ['patient' => PERSON, 'terminart' => $art ?: $blut, 'tag' => $tag, 'uhr' => $uhr, 'schon' => 1], 'Carla')['id'];
$leeren = static function () use ($k): void { Speicher::tun("UPDATE termine SET stand = 'abgesagt'"); Speicher::tun('DELETE FROM zellen'); Speicher::tun('DELETE FROM klaeren_lassen'); };

// ==== 2. Wochen, Lücken, Pausen, Wechsel ===================================================================================
check(count($frei(DO14)) === 24, 'ohne Dienstplan gelten die Terminzeiten');
$melden([DO14 => [3 => [[480, 603, 1], [630, 690, 1]]]], [], ['2027-01-18' => 'standard']);
check($frei(DO14) === ['08:00', '08:10', '08:20', '08:30', '08:40', '08:50', '09:00', '09:10', '09:20', '09:30', '09:40', '09:50', '10:30', '10:40', '10:50', '11:00', '11:10', '11:20'], 'Dienst bis 10:03, Pause, Ende: ' . implode(' ', $frei(DO14)));
check($platz($blut, DO14, '10:00')['grund'] === 'Labor nicht besetzt' && $platz($blut, DO14, '10:00')['unbesetzt'] && !$platz($blut, DO14, '10:00')['mehr'] && !$platz($blut, DO14, '10:00')['offen'], json_encode($platz($blut, DO14, '10:00')));
check($frei('2027-01-15') === [] && $frei('2027-01-19') === [] && count($frei('2027-01-26')) === 24, 'Tag ohne Eintrag: niemand; Woche nicht genannt: Terminzeiten');
check(count($frei(DO14, 'akut')) === 12, 'der Akuttermin merkt davon nichts');
check(array_column(Frei::naechste($blut, $paket, 2, '2027-01-14', 'nm'), 'uhr') === [] && Frei::naechste($blut, $paket, 1, '2027-01-15')[0]['tag'] === '2027-01-25', 'die nächste freie Zeit überspringt Unbesetztes');
check(Wunsch::suchen($blut, $paket, 'do 14.1. 10:00') !== [] && !str_contains(json_encode(array_filter(Frei::tag($blut, DO14, $paket)['plaetze'], static fn(array $p): bool => $p['frei'])), 'nicht besetzt'), 'Terminwunsch rechnet mit');
$melden([DO14 => [3 => [[480, 595, 1], [595, 720, 1]]]]); check(count($frei(DO14)) === 24, 'Wechsel mitten im Termin: Der Platz bleibt besetzt');
$melden([DO14 => [3 => [[480, 540, 1]], 5 => [[540, 720, 1]]]]); $f = $frei(DO14); check(end($f) === '08:50', 'an einem anderen Arbeitsplatz eingeteilt hilft nicht');
$melden([DO14 => [3 => [[480, 720, 1]]]], ['bis' => '2027-01-20'], ['2027-01-18' => 'standard']); check(count($frei('2027-01-21')) === 24 && $frei('2027-01-20') === [], 'nach dem Ende der Meldung keine Grenze');
// Zeit davor und danach braucht niemanden zusätzlich, zählt neben anderen aber mit
Terminarten::speichern($k, $blut, ['puffer_vor' => 5, 'puffer_nach' => 5]); Terminarten::speichern($k, $blut, ['takt' => 5]);
$melden([DO14 => [3 => [[540, 560, 1]]]]); check($frei(DO14) === ['09:00', '09:05', '09:10'], 'Nachbereitung über das Dienstende hinaus: ' . implode(' ', $frei(DO14)));
Ressourcen::speichern($labor, ['spuren' => '2', 'name' => 'Anders']); check(Ressourcen::liste()[1]['name'] === 'Labor' && Ressourcen::liste()[1]['spuren'] === 2, 'nur die Plätze ändern sich');
$melden([DO14 => [3 => [[540, 600, 1]]]]);
$vergeben('09:00'); $eins = $frei(DO14); $leeren(); $vergeben('09:20');
check($eins === ['09:20', '09:25', '09:30', '09:35', '09:40', '09:45', '09:50'] && $frei(DO14) === ['09:00', '09:40', '09:45', '09:50'], 'mit einer Person nacheinander, gleich in welcher Reihenfolge: ' . implode(' ', $eins) . ' / ' . implode(' ', $frei(DO14)));
$leeren(); Terminarten::speichern($k, $blut, ['puffer_vor' => 0, 'puffer_nach' => 0]); Terminarten::speichern($k, $blut, ['takt' => 10]);

// ==== 3. So viele zugleich wie Eingeteilte und Plätze ======================================================================
foreach ([[1, 2, 1], [2, 1, 1], [2, 2, 2], [3, 2, 2], [2, 3, 2]] as [$da, $stuehle, $soll]) {
    Ressourcen::speichern($labor, ['spuren' => (string)$stuehle]); $melden([DO14 => [3 => [[480, 720, $da]]]]);
    for ($n = 0; $platz($blut, DO14, '10:00')['frei']; $n++) $vergeben('10:00');
    check($n === $soll && $platz($blut, DO14, '10:00')['grund'] === 'belegt' && $platz($blut, DO14, '10:10')['frei'], "$da eingeteilt, $stuehle Plätze: $n");
    scheitert(fn() => $vergeben('10:00'), Belegt::class, 'voll'); $leeren();
}
foreach ([1, 2] as $da) {
    Ressourcen::speichern($labor, ['spuren' => '3']); $melden([DO14 => [3 => [[480, 720, $da]]]]); Speicher::zuruecksetzen();
    $start = sprintf('%.3f', microtime(true) + 0.8); $p = []; $ids = [];
    for ($i = 0; $i < 20; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, (string)$i, $start, $blut], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    foreach ($p as [$h, $r]) { $aus = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '' && $aus !== 'falsch', "Prozess: $aus $f"); if ($aus !== '') $ids[] = $aus; }
    check(count($ids) === $da, "20 Klicks, $da eingeteilt: " . count($ids)); $leeren();
}

// ==== 4. Bereich umbenannt und gelöscht ====================================================================================
$kopf = static fn(array $b): array => ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['bereiche' => $b, 'bereiche_uebernommen' => true]))];
$melden([DO14 => [3 => [[480, 540, 1]]]]);
anfrage('/', null, 'kalender', $kopf([['id' => 3, 'name' => 'Labor 1', 'farbe' => 2], ['id' => 5, 'name' => 'Empfang', 'farbe' => 3]])); check(Ressourcen::namen([$labor]) === ['Labor 1'] && $platz($blut, DO14, '10:00')['grund'] === 'Labor 1 nicht besetzt', 'umbenannt');
anfrage('/', null, 'kalender', $kopf([['id' => 5, 'name' => 'Empfang', 'farbe' => 3]]));
check(count($frei(DO14)) === 24 && Dienstplan::fehlend() === ['Der Bereich „Labor 1“ ist gelöscht. Termine „Blutabnahme“ gehen deshalb ohne Dienstplan.'], 'gelöscht: Terminzeiten und Hinweis: ' . json_encode(Dienstplan::fehlend(), JSON_UNESCAPED_UNICODE));
check(in_array('Arbeitsplatz im Kalender fehlt', array_column(Hinweise::liste($k, ['einstellen' => true], ''), 'titel'), true) && !in_array('Arbeitsplatz im Kalender fehlt', array_column(Hinweise::liste($k, ['kalender' => true], ''), 'titel'), true), 'Hinweis nur für „einstellen“');
anfrage('/'); check(!isset(Dienstplan::bereiche()[3]), 'eine Seite ohne Angabe ändert nichts'); anfrage('/', null, 'kalender', $BEREICHE);
check(Ressourcen::namen([$labor]) === ['Labor'] && Dienstplan::fehlend() === [], 'wieder da');

// ==== 5. Person und Arbeitsplatz ===========================================================================================
Ressourcen::speichern($labor, ['spuren' => '1']);
$mfa = Ressourcen::speichern(0, ['name' => 'MFA', 'art' => 'person', 'spuren' => '1']);
Ressourcen::bedarfSpeichern($k, $blut, [$mfa], [], false, $labor); check(Ressourcen::bedarf($blut) === ['personen' => [$mfa], 'dazu' => [], 'platz' => $labor], 'beides');
$melden([DO14 => [3 => [[480, 600, 1]]]]);
$sperre = ['tag' => DO14, 'von' => '08:00', 'bis' => '09:00', 'wie' => 'einmal', 'fuer' => (string)$mfa, 'grund' => 'Teamzeit'];
Zeitsperre::setzen($sperre, 'x', $paket);
check($platz($blut, DO14, '08:30')['grund'] === 'gesperrt: Teamzeit' && $platz($blut, DO14, '09:00')['frei'] && $platz($blut, DO14, '10:00')['grund'] === 'Labor nicht besetzt', 'jede Bedingung für sich');
$beide = $vergeben('09:30'); check(Ressourcen::jeTermin(DO14)[$beide]['name'] === 'MFA', 'der Termin nennt die Person'); $leeren();
Ressourcen::bedarfSpeichern($k, $blut, [], [], false, $labor);
check($platz($blut, DO14, '08:30')['frei'], 'ohne Person trifft die Sperre einer Person nicht'); Speicher::tun('DELETE FROM zeitsperren');
$t = $vergeben('09:00'); $m = $vergeben('10:00', [], DO14, 'akut'); [$von, $bis] = [uhr(DO14, '00:00'), uhr(DO14, '23:55')];
check(Ausfall::termine($mfa, $von, $bis) === ['genau' => [], 'unklar' => [], 'da' => 0] && Ausfall::termine(1, $von, $bis)['genau'] === [$m] && Ausfall::termine(0, $von, $bis)['genau'] === [$t, $m], 'fällt eine Person aus, bleiben Termine am Arbeitsplatz; bei der ganzen Praxis nicht');
check(!isset(Ressourcen::jeTermin(DO14)[$t]), 'keine Person am Termin'); $leeren();
// Abgeben: beide am selben Arbeitsplatz geht, mit und ohne Person nicht
$impf = Terminarten::speichern($k, '', ['name' => 'Impfung', 'dauer' => 10]); Ressourcen::bedarfSpeichern($k, $impf, [], [], false, $labor);
check(Abgeben::moeglich($blut, $impf) === '' && Abgeben::moeglich('akut', $impf) === 'braucht Labor, hier ist Praxis eingeteilt' && Abgeben::moeglich($blut, 'akut') === 'braucht Praxis, hier ist Labor eingeteilt', Abgeben::moeglich('akut', $impf));
Abgeben::speichern($blut, ['reserve_tage' => '5', 'an' => [$impf]]);
check($platz($impf, DO14, '09:00')['frei'] && $platz($impf, DO14, '10:00')['grund'] === 'Labor nicht besetzt', 'geliehene Zeiten halten den Dienstplan ein');
$vergeben('09:00', [], DO14, $impf); check($platz($blut, DO14, '09:00')['grund'] === 'belegt', 'beide teilen sich den Platz'); $leeren();
Abgeben::speichern($blut, []);

// ==== 7. Einschieben, Absagen und zurück ===================================================================================
Ressourcen::speichern($labor, ['spuren' => '2']);
scheitert(fn() => $vergeben('10:30'), Belegt::class, 'unbesetzt'); $ein = $vergeben('10:30', ['einschieben' => 1]);
check(Termine::eins($k, $ein)['trotz'] === 'Labor nicht besetzt' && Termine::eins($k, $ein)['eingeschoben'] && Termine::klaeren($k) === [], 'bewusst eingeschoben: mit Grund, nichts zu klären');
$z = $vergeben('09:00'); $e = $vergeben('09:00', ['einschieben' => 1]);
check(array_column(Speicher::zeilen('SELECT DISTINCT spur FROM zellen WHERE termin IN (CAST(? AS INTEGER), CAST(? AS INTEGER)) ORDER BY spur', [$z, $e]), 'spur') === [0, 1] && Termine::eins($k, $e)['trotz'] === '', 'nimmt den freien Stuhl');
Termine::absagen($k, $z, 'Carla'); $melden([DO14 => [3 => [[540, 550, 1]]]]); unlink($datei); $melden([DO14 => [5 => [[480, 720, 1]]]]);
Termine::zurueckholen($k, $z, 'Carla'); check(Termine::eins($k, $z)['stand'] === 'gebucht' && array_column(Termine::klaeren($k), 'id') === [$z, $e], 'zurückgeholt trotz leerem Arbeitsplatz, steht zum Klären: ' . json_encode(Termine::klaeren($k), JSON_UNESCAPED_UNICODE)); $leeren();

// ==== 8. Zu viele: nur so viele, wie wirklich fehlen, zuletzt vergebene zuerst =============================================
Ressourcen::speichern($labor, ['spuren' => '3']); $melden([DO14 => [3 => [[480, 720, 3]]]]);
$ids = []; for ($i = 0; $i < 3; $i++) { Zeit::$jetzt += 60; $ids[] = $vergeben('10:00'); }
check(Termine::klaeren($k) === [], 'drei passen'); $wer = static fn(): array => array_column(Termine::klaeren($k), 'id');
$melden([DO14 => [3 => [[480, 720, 2]]]]); check(Termine::klaeren($k) === [['id' => $ids[2], 'tag' => DO14, 'uhr' => '10:00', 'grund' => 'Labor: zu wenige eingeteilt', 'art' => 'platz', 'grad' => 1, 'wer' => 0, 'platz' => $labor]], 'einer zu viel: ' . json_encode(Termine::klaeren($k), JSON_UNESCAPED_UNICODE));
check(Termine::offeneFrage($k, $ids[2]) === 'platz' && Termine::offeneFrage($k, $ids[0]) === '' && Termine::eins($k, $ids[2])['stand'] === 'gebucht', 'nur er ist zu klären, abgesagt ist nichts');
$melden([DO14 => [3 => [[480, 720, 1]]]]); check($wer() === [$ids[1], $ids[2]], 'zwei zu viel');
$melden([DO14 => [3 => [[480, 720, 1], [720, 800, 2]]]]); check($wer() === [$ids[1], $ids[2]], 'jemand anderes springt ein: Es zählt nur die Zahl');
$melden([DO14 => [3 => [[480, 605, 3]]]]); check(array_unique(array_column(Termine::klaeren($k), 'grund')) === ['Labor nicht besetzt'] && array_column(Termine::klaeren($k), 'grad') === [2, 2, 2], 'niemand bis zum Ende des Termins');
// „So lassen“ gilt, bis es schlimmer wird
$melden([DO14 => [3 => [[480, 720, 2]]]]);
Speicher::tun("INSERT INTO klaeren_lassen(termin, art, grad, wer, zeit) VALUES(CAST(? AS INTEGER), 'platz', 1, 'Carla Muster', 1)", [$ids[2]]);
check($wer() === [] && Termine::offeneFrage($k, $ids[2]) === '', 'entschieden: Auch die Erinnerung wartet nicht mehr'); $melden([DO14 => [5 => [[480, 720, 1]]]]); check($wer() === $ids, 'jetzt ist niemand mehr da: neu gefragt');
Speicher::tun('INSERT INTO ausfaelle(marke, ressource, von, bis, weiter, wer, zeit, geaendert) VALUES(\'m\', 0, 1, 2, \'wir\', \'x\', 1, 1)'); Speicher::tun('INSERT INTO ausfall_termine(termin, ausfall, behalten) VALUES(CAST(? AS INTEGER), 1, 1)', [$ids[0]]);
check($wer() === $ids, '„Behalten“ bei einem Ausfall entscheidet nicht über den Arbeitsplatz'); Speicher::tun('DELETE FROM ausfall_termine'); Speicher::tun('DELETE FROM ausfaelle');
unlink($datei); check($wer() === [], 'ohne Dienstplan ist nichts zu klären'); Speicher::tun('DELETE FROM klaeren_lassen');
// Verlegt steht hinten; wer schon da ist, wird nicht gemeldet, zählt aber mit
$melden([DO14 => [3 => [[480, 720, 3]]]]); Zeit::$jetzt += 60; $neu = Termine::verlegen($k, $ids[0], ['tag' => DO14, 'uhr' => '10:10'], 'Carla')['id']; $spaet = Termine::verlegen($k, $neu, ['tag' => DO14, 'uhr' => '10:00'], 'Carla')['id'];
$melden([DO14 => [3 => [[480, 720, 2]]]]); check($wer() === [$spaet], 'zuletzt verlegt');
Speicher::tun("UPDATE termine SET stand = 'da' WHERE id = CAST(? AS INTEGER)", [$spaet]); check($wer() === [$ids[2]], 'wer da ist, geht vor'); $leeren();
// Zwei Terminarten am selben Platz zählen zusammen
$melden([DO14 => [3 => [[480, 720, 2]]]]); Terminarten::zeitenSpeichern($k, $impf, ['do' => '8-12']); Zeit::$jetzt += 60; $a = $vergeben('10:00'); Zeit::$jetzt += 60; $b = $vergeben('10:00', [], DO14, $impf);
$melden([DO14 => [3 => [[480, 720, 1]]]]); check($wer() === [$b], 'die spätere von zwei Terminarten'); $leeren();
// Gelöschtes hinterlässt nichts
$a = $vergeben('10:00'); Speicher::tun("INSERT INTO klaeren_lassen(termin, art, grad, zeit) VALUES(CAST(? AS INTEGER), 'platz', 1, 1)", [$a]); Speicher::tun("UPDATE termine SET stand = 'abgesagt', tag = '2026-01-02', beginn = beginn - 32659200, ende = ende - 32659200 WHERE id = CAST(? AS INTEGER)", [$a]);
Pflege::loeschen($k); check(!Speicher::zahl('SELECT COUNT(*) FROM klaeren_lassen') && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'mit dem Termin gelöscht'); $leeren();

// ==== 9. Wechsel des Arbeitsplatzes: Vergebenes zieht um ==================================================================
$melden([DO14 => [3 => [[480, 720, 1]]], '2027-01-15' => [3 => [[480, 720, 1]]]]); Ressourcen::speichern($labor, ['spuren' => '1']);
Ressourcen::bedarfSpeichern($k, $blut, [1], []); $alle = [];
foreach ([DO14, '2027-01-15'] as $tag) foreach (array_slice($frei($tag), 0, 24) as $u) if ($platz($blut, $tag, $u)['frei']) $alle[] = $vergeben($u, [], $tag);
check(count($alle) === 48, count($alle) . ' vergeben'); $vor = Speicher::zeilen('SELECT id, stand, beginn, fassung FROM termine ORDER BY id');
Ressourcen::bedarfSpeichern($k, $blut, [], [], false, $labor);
$zellen = static fn(): array => array_map('array_values', Speicher::zeilen('SELECT ressource, COUNT(*) AS n FROM zellen WHERE termin IS NOT NULL GROUP BY ressource'));
check($zellen() === [[$labor, 96]] && $vor === Speicher::zeilen('SELECT id, stand, beginn, fassung FROM termine ORDER BY id') && $frei(DO14) === [] && $platz($blut, DO14, '10:00')['grund'] === 'belegt' && $wer() === [], 'alle am neuen Platz, nichts doppelt zu vergeben: ' . json_encode($zellen()));
check(count($frei(DO14, 'akut')) === 12, 'bei der Praxis wieder frei'); Ressourcen::bedarfSpeichern($k, $blut, [1], []); check($zellen() === [[1, 96]], 'und zurück'); $leeren();
// Passt nicht jeder hinein, bleibt er trotzdem und steht zum Klären
Ressourcen::speichern(1, ['name' => 'Praxis', 'spuren' => '2']); $x = $vergeben('10:00'); Zeit::$jetzt += 60; $y = $vergeben('10:00'); Ressourcen::bedarfSpeichern($k, $blut, [], [], false, $labor);
check($wer() === [$y] && Termine::eins($k, $y)['stand'] === 'gebucht', 'einer zu viel am neuen Platz'); Ressourcen::speichern(1, ['name' => 'Praxis', 'spuren' => '1']); $leeren();
// Der Überzählige hält seinen Platz: Kommt einer dazu, sind beide belegt und nicht wieder einer frei. Ohne Dienstplan ebenso
$umzug = static function () use ($k, $labor, $blut, $vergeben, $platz): array {
    Ressourcen::bedarfSpeichern($k, $blut, [1], []); Ressourcen::speichern(1, ['name' => 'Praxis', 'spuren' => '2']); $vergeben('10:00'); $vergeben('10:00'); Ressourcen::speichern($labor, ['spuren' => '1']); Ressourcen::bedarfSpeichern($k, $blut, [], [], false, $labor);
    $eins = $platz($blut, DO14, '10:00')['grund']; Ressourcen::speichern($labor, ['spuren' => '2']); $zwei = $platz($blut, DO14, '10:00')['grund']; Ressourcen::speichern($labor, ['spuren' => '3']);
    return [$eins, $zwei, $platz($blut, DO14, '10:00')['frei']];
};
$melden([DO14 => [3 => [[480, 720, 3]]]]); $x = $umzug(); check($x === ['belegt', 'belegt', true], 'mit Dienstplan: ' . json_encode($x)); $leeren();
rename($datei, "$datei.weg"); Speicher::zuruecksetzen(); $x = $umzug(); check($x === ['belegt', 'belegt', true], 'ohne Dienstplan: ' . json_encode($x)); $leeren();
// Weniger Plätze, und auf dem weggefallenen liegt noch ein Termin: Er zählt mit
foreach ([false, true] as $mit) {
    if ($mit) { rename("$datei.weg", $datei); Speicher::zuruecksetzen(); }
    Ressourcen::speichern($labor, ['spuren' => '2']); $x = $vergeben('10:00'); $y = $vergeben('10:00'); Termine::absagen($k, $x, 'x'); Ressourcen::speichern($labor, ['spuren' => '1']);
    check($platz($blut, DO14, '10:00')['grund'] === 'belegt' && $platz($blut, DO14, '10:10')['frei'], ($mit ? 'mit' : 'ohne') . ' Dienstplan: ein Platz, ein Termin'); scheitert(static fn() => $vergeben('10:00'), Belegt::class, 'kein zweiter');
    scheitert(static fn() => Termine::zurueckholen($k, $x, 'x'), Belegt::class, 'auch nicht über „Zurückholen“');
    Ressourcen::speichern($labor, ['spuren' => '2']); check($platz($blut, DO14, '10:00')['frei'], 'wieder zwei Plätze: einer frei'); $leeren();
}
Ressourcen::speichern($labor, ['spuren' => '1']); Ressourcen::speichern(1, ['name' => 'Praxis', 'spuren' => '1']);

// ==== 10. Zeitumstellung: Es zählt die Uhrzeit =============================================================================
Terminarten::zeitenSpeichern($k, $blut, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12', 'so' => '1-5']);
verbinden($dir, [['id' => 's1', 'art' => 'sonder', 'titel' => 'Notdienst', 'von' => '2027-03-28', 'bis' => '2027-03-28', 'zeiten' => ['01:00-05:00'], 'stunden' => []], ['id' => 's2', 'art' => 'sonder', 'titel' => 'Notdienst', 'von' => '2027-10-31', 'bis' => '2027-10-31', 'zeiten' => ['01:00-05:00'], 'stunden' => []]]); $paket = Oeffnung::paket($k);
foreach (['2027-03-28', '2027-10-31'] as $tag) {
    $melden([$tag => [3 => [[210, 240, 1]]]]);
    $f = array_column(array_filter(Frei::tag($blut, $tag, $paket)['plaetze'], static fn(array $p): bool => !$p['unbesetzt'] && $p['uhr'] >= '03:00'), 'uhr');
    check($f === ['03:30', '03:40', '03:50'], "$tag: " . implode(' ', $f));
}
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]); $paket = Oeffnung::paket($k);
Terminarten::zeitenSpeichern($k, $blut, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);

// ==== 11. Einstellungen ====================================================================================================
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|button|a|label|option|h[2-4])\b[^>]*>/', ' ', substr($h, (int)strpos($h, '<main')))), ENT_QUOTES)));
$satz = static fn(array $in): string => trim(strip_tags(str_replace('</p><p>', ' ', (string)(((array)json_decode(anfrage('/zeiten-probe', $in + ['aktion' => 'art-bedarf', 'art' => $blut], 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF] + $BEREICHE)['html'], true))['texte']['bedarf'] ?? 'nichts'))));
unlink($datei); $h = anfrage('/einstellungen?art=' . $blut, null, 'einstellen', $BEREICHE)['html'];
check(str_contains($h, '<select name="platz">') && str_contains($h, '<option value="3" selected>Labor</option>') && str_contains($h, '<option value="5">Empfang</option>') && str_contains($klar($h), 'Das Modul Personal meldet keinen Dienstplan. Es gelten die Terminzeiten.') && str_contains($klar($h), 'Labor Arbeitsplatz · 1 Platz für Blutabnahme, Impfung'), $klar($h));
check($satz(['platz' => '0']) === 'Bitte mindestens eine Person oder einen Arbeitsplatz wählen.' && $satz(['platz' => '3']) === 'Das Modul Personal meldet keinen Dienstplan. Es gelten die Terminzeiten. Blutabnahme und Impfung brauchen beide Labor: Sie werden nie gleichzeitig vergeben. Blutabnahme geht gleichzeitig mit Akuttermin.', $satz(['platz' => '3']));
$melden([DO14 => [3 => [[480, 720, 1]]]], ['standard' => false]);
check(str_contains($klar(anfrage('/einstellungen', null, 'einstellen', $BEREICHE)['html']), 'Für Wochen ohne veröffentlichten Dienstplan gibt es keinen Standard. Dort gelten die Terminzeiten. Festlegen: Personal → Einstellungen → Dienstplan → Musterwochen.'), 'ohne Standard');
$vergeben('10:00'); $alleWochen = []; for ($i = 0, $mo = '2027-01-11'; $i < 6; $i++, $mo = Zeit::plus($mo, 7)) $alleWochen[$mo] = 'standard';
$melden([DO14 => [3 => [[480, 720, 1]]]], [], $alleWochen);
check(!str_contains($klar(anfrage('/einstellungen', null, 'einstellen', $BEREICHE)['html']), 'gelten die Terminzeiten') && str_starts_with($satz(['platz' => '3']), 'Frei ist eine Zeit nur, wenn am Arbeitsplatz „Labor“ jemand eingeteilt ist. Blut'), $satz(['platz' => '3']));
check(str_contains($satz(['platz' => '5']), 'Achtung: Dort ist zu diesen Zeiten in den nächsten vier Wochen niemand eingeteilt. Es gäbe keine freien Zeiten. Ein vergebener Termin passt dann nicht zum Dienstplan. Er bleibt und steht unter „Termine klären“.'), $satz(['platz' => '5']));
$a = $tun(['aktion' => 'art-bedarf', 'art' => $blut, 'mehr' => 'braucht', 'platz' => '5'], 'einstellen', $BEREICHE);
check($text($a) === 'Gespeichert. Vergebene Termine bleiben. Bitte klären: Ein vergebener Termin passt nicht mehr dazu.' && Ressourcen::namen([Ressourcen::bedarf($blut)['platz']]) === ['Empfang'], $text($a));
check($text($tun(['aktion' => 'art-bedarf', 'art' => $blut, 'platz' => '9'], 'einstellen', $BEREICHE)) === 'Diesen Arbeitsplatz gibt es nicht mehr. Bitte die Seite neu laden.' && $text($tun(['aktion' => 'art-bedarf', 'art' => $blut, 'platz' => '0'], 'einstellen', $BEREICHE)) === 'Bitte mindestens eine Person oder einen Arbeitsplatz wählen.', 'unbekannt, nichts');
$empfang = Ressourcen::bedarf($blut)['platz']; $tun(['aktion' => 'art-bedarf', 'art' => $blut, 'platz' => '3'], 'einstellen', $BEREICHE);
$tun(['aktion' => 'person-speichern', 'person' => (string)$labor, 'spuren' => '2'], 'einstellen', $BEREICHE); check(array_column(Ressourcen::liste(), 'spuren', 'id')[$labor] === 2, 'Plätze ändern');
check(str_contains($klar(anfrage('/einstellungen?person=' . $labor, null, 'einstellen', $BEREICHE)['html']), 'So viele Termine gehen dort höchstens gleichzeitig') && $text($tun(['aktion' => 'person-loeschen', 'person' => (string)$empfang], 'einstellen', $BEREICHE)) === 'Eintrag gelöscht.', 'Formular; Unbenutztes lässt sich löschen');
check(str_contains($text($tun(['aktion' => 'person-speichern', 'name' => 'Labor', 'art' => 'geraet', 'spuren' => '1'], 'einstellen', $BEREICHE)), 'Hinzugefügt') && Ressourcen::namen([$labor]) === ['Labor (Arbeitsplatz)'], 'gleicher Name wie ein Gerät'); Speicher::tun("DELETE FROM ressourcen WHERE name = 'Labor' AND bereich = 0");
// Personen aus den Konten
$LEUTE = ['PRAXISHERZ_PERSONEN' => rawurlencode((string)json_encode([['l' => 'beispiel', 'n' => 'Dr. Erika Beispiel', 'g' => ['Ärzte']], ['l' => 'mia', 'n' => 'MFA'], ['l' => 'zwei', 'n' => 'MFA'], ['l' => 'carla', 'n' => 'Carla Muster']]))] + $BEREICHE;
$h = $klar(anfrage('/einstellungen?person=neu', null, 'einstellen', $LEUTE)['html']); check(str_contains($h, 'Wer bekommt Termine? Dr. Erika Beispiel Ärzte MFA MFA Carla Muster Auswahl hinzufügen Ohne Konto eintragen'), $h);
$a = $tun(['aktion' => 'personen-waehlen', 'logins' => ['beispiel', 'mia', 'zwei']], 'einstellen', $LEUTE);
check($text($a) === 'Hinzugefügt: Dr. Erika Beispiel und MFA. Welche Terminart sie braucht, wählen Sie dort unter „Wer oder was gebraucht wird“. Nicht hinzugefügt: MFA. Diesen Namen gibt es hier schon.' && str_ends_with($a['ort'], '#personen'), $text($a));
check(array_filter(array_column(Ressourcen::liste(), 'login', 'name')) === ['MFA' => 'mia', 'Dr. Erika Beispiel' => 'beispiel'], 'vorhandene Person bekommt ihr Konto: ' . json_encode(array_column(Ressourcen::liste(), 'login', 'name')));
check($text($tun(['aktion' => 'personen-waehlen'], 'einstellen', $LEUTE)) === 'Bitte mindestens eine Person wählen.' && $text($tun(['aktion' => 'personen-waehlen', 'logins' => ['fremd']], 'einstellen', $LEUTE)) === 'Dieses Konto gibt es nicht mehr.', 'nichts, fremd');
$n = count(Ressourcen::liste()); $tun(['aktion' => 'personen-waehlen', 'logins' => ['carla']], 'kalender', $LEUTE); check(count(Ressourcen::liste()) === $n, 'nur mit „einstellen“');
foreach (['/?tag=2027-01-14', '/woche?tag=2027-01-14', '/vergeben?art=' . $blut, '/druck?tag=2027-01-14'] as $s) check(anfrage($s, null, 'kalender', $BEREICHE)['code'] === 200, $s);
check(str_contains(anfrage('/woche?tag=2027-01-15', null, 'kalender', $BEREICHE)['html'], 'Labor nicht besetzt'), 'die Woche nennt den Grund'); $leeren();

// ==== 6. Homepage und Telefonmenü ==========================================================================================
mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Absagelink::setzen(true); $jeden = static fn(array $z): array => ['2027-01-12' => $z, '2027-01-13' => $z, DO14 => $z, '2027-01-15' => $z];
Terminarten::speichern($k, $impf, ['aktiv' => 0]); Ressourcen::bedarfSpeichern($k, 'akut', [], [], false, $labor); $melden($jeden([3 => [[480, 720, 2]]]));
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
$runden = static function (int $n = 3) use ($k): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); };
$halb = ['10:05', '10:15', '10:25', '10:35', '10:45', '10:55'];
Online::schritt($k); $runden(); $angeboten = static fn(): array => array_column(Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten' AND tag > '2027-01-12' ORDER BY nr"), 'nr');
check(angebot(DO14) === $halb, 'zwei eingeteilt: ' . implode(' ', angebot(DO14))); $vor = $angeboten(); $runden(4); check($angeboten() === $vor, 'das Angebot bleibt ruhig, auch wenn daneben ein Stuhl frei ist');
$vergeben('10:00', [], DO14); $melden([DO14 => [3 => [[480, 620, 1], [630, 720, 1]]]] + $jeden([3 => [[480, 720, 2]]])); Online::schritt($k); $runden();
check(angebot(DO14) === ['10:15', '10:35', '10:45', '10:55'], 'unbesetzt und neben einem Termin zu viel geht zurück: ' . implode(' ', angebot(DO14)));
check(!isset(Online::warum($k, [DO14], $paket)[DO14]['akut'][uhr(DO14, '10:20')]) && OnlineAngebot::mitZeit((array)Terminarten::eine('akut'), '2027-01-19', $paket), 'Unbesetztes braucht keine Erklärung');
check(!preg_match('/Labor|besetzt|bereich|dienstplan/i', nach_aussen(), $mm), 'nach außen geht vom Dienstplan nichts: ' . ($mm[0] ?? ''));
bucht('10:35', [], DO14); $melden([DO14 => [5 => [[480, 720, 1]]]] + $jeden([3 => [[480, 720, 2]]])); Online::schritt($k); $runden(1);
$t = (int)Speicher::zeile("SELECT id FROM termine WHERE quelle = 'homepage' ORDER BY id DESC")['id'];
check(Termine::eins($k, $t)['stand'] === 'gebucht' && in_array($t, $wer(), true) && Termine::offeneFrage($k, $t) === 'platz', 'gebucht, während der Dienst wegfiel: Termin bleibt und steht zum Klären');
$runden(); check(angebot(DO14) === [] && angebot('2027-01-15') === $halb, 'Tag ohne Besetzung: nichts online');
check(!OnlineAngebot::mitZeit((array)Terminarten::eine('akut'), DO14, $paket) && OnlineAngebot::mitZeit((array)Terminarten::eine('akut'), '2027-01-15', $paket), 'Tag mit Zeiten');
$menue = static fn(): array => array_values(array_unique(array_column(MenueAngebot::frei(['telefon' => 1] + (array)Terminarten::eine('akut'), $paket), 'tag')));
check(!in_array(DO14, $menue(), true) && in_array('2027-01-15', $menue(), true), 'das Telefonmenü kennt nur besetzte Tage: ' . implode(' ', $menue()));
// Terminlink und Warteliste
T2medSperre::bestaetigen($blut, 'x', $paket); $a = ['online' => 1, 'online_weg' => 'link', 'homepage_anteil' => 100, 'freigabe' => 'sofort'] + (array)Terminarten::eine($blut); check(OnlineAngebot::waehlbar($a, DO14, $paket) === 0 && OnlineAngebot::waehlbar($a, '2027-01-15', $paket) > 0, 'Terminlink: nur besetzte Tage');
$merk = []; $w = ['terminart' => $blut, 'von' => DO14, 'bis' => '2027-01-15', 'tage' => [], 'haelfte' => '', 'person' => 0, 'abgelehnt' => [], 'angebot' => 0];
check(array_unique(array_column(Warteliste::passend($w, $paket, 5, $merk), 'tag')) === ['2027-01-15'], 'Warteliste: nur besetzte Tage');
$leeren(); Speicher::tun("DELETE FROM online");
// Zwei Terminarten online, eine von zwei Eingeteilten fällt aus: Genau ein Angebot geht zurück, das frühere bleibt
$melden([DO14 => [3 => [[480, 720, 2]]]]); $a = (array)Terminarten::eine('akut');
$stelle = static function (string $art, int $spur, string $uhr, string $ende) use ($labor): int {
    $zellen = array_map(static fn(array $z): array => [$labor, $spur, $z[0], 'termin'], Frei::kaestchen(uhr(DO14, $uhr), uhr(DO14, $ende), ['puffer_vor' => 0, 'puffer_nach' => 0]));
    foreach ($zellen as [$r, $s, $z]) Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'homepage')", [$r, $s, $z]);
    Speicher::tun("INSERT INTO online(platz, terminart, tag, beginn, ende, bis, stand, zellen, seit) VALUES(?, ?, ?, ?, ?, ?, 'angeboten', ?, 1)", [bin2hex(random_bytes(8)), $art, DO14, uhr(DO14, $uhr), uhr(DO14, $ende), uhr(DO14, $uhr), json_encode($zellen)]);
    return (int)Speicher::pdo()->lastInsertId();
};
$eins = $stelle('akut', 0, '10:05', '10:10'); $zwei = $stelle($blut, 1, '10:05', '10:15'); $drei = $stelle($blut, 1, '10:20', '10:30');
$pruefen = static function () use ($eins, $zwei, $drei): array { $b = [$eins => 1, $zwei => 1, $drei => 1]; (new ReflectionMethod(OnlineAngebot::class, 'ueberzaehlig'))->invokeArgs(null, [&$b]); return array_keys($b); };
check($pruefen() === [$eins, $zwei, $drei], 'zwei da: alle bleiben'); $melden([DO14 => [3 => [[480, 720, 1]]]]); check($pruefen() === [$eins, $drei], 'eine da: genau eines zurück: ' . json_encode($pruefen()));
echo "Kalender: Arbeitsplätze aus dem Dienstplan in Ordnung.\n";
