<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Aufgaben: Ist die Praxis zu, gibt es keine Aufgaben; was länger als einen Tag Zeit hat, ist am nächsten Praxistag fällig (Praxistage.php).
// Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTasks\{Ablaeufe, Aufgaben, Einteilung, Praxistage, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-praxistage-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
Ablaeufe::$musterAn = false;
$plus = fn(string $d, int $n): string => date('Y-m-d', (int)strtotime("$d 12:00 $n days"));
/** Paket der Basis: Wochenenden 2026/27 und Zusätzliches zu, $offen trotzdem offen (Sonderöffnung). */
$paket = function (array $dazu = [], array $offen = []) use ($plus): array {
    $tage = $dazu;
    for ($d = '2026-01-01'; $d <= '2027-12-31'; $d = $plus($d, 1)) if ((int)date('N', (int)strtotime($d)) >= 6) $tage[] = $d;
    return ['format' => 1, 'zu' => ['von' => '2026-01-01', 'bis' => '2027-12-31', 'tage' => array_values(array_diff(array_unique($tage), $offen))]];
};
$t0 = (int)strtotime('2026-11-01 08:00');
$uhr = fn(string $d): int => (int)strtotime("$d 09:00");
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$alleTage = ['1', '2', '3', '4', '5', '6', '7'];
$tag = Aufgaben::speichern(0, ['titel' => 'Kühlschrank ablesen', 'ziel' => 'alle', 'intervall' => 'tag', 'wochentage' => $alleTage, 'mess' => '1', 'einheit' => '°C', 'soll_min' => '2', 'soll_max' => '8'], $t0);
$woche = Aufgaben::speichern(0, ['titel' => 'Notfallkoffer prüfen', 'ziel' => 'alle', 'intervall' => 'woche'], $t0);
$monat = Aufgaben::speichern(0, ['titel' => 'Bestand prüfen', 'ziel' => 'alle', 'intervall' => 'monat', 'f_tag' => '24'], $t0);
$ein = Aufgaben::speichern(0, ['titel' => 'Filter wechseln', 'ziel' => 'alle', 'intervall' => 'einmal', 'faellig' => '2026-12-26'], $t0);
$da = fn(string $d): array => array_column(Aufgaben::anstehend(null, $d), null, 'id');
$offen = fn(int $id, int $tage, string $heute): int => count(array_filter(Aufgaben::versaeumt($tage, $heute)['liste'], fn($x) => (int)$x['id'] === $id));

// ---- Nichts bekannt: wie bisher ----
foreach ([null, ['format' => 1], ['format' => 1, 'zu' => null], ['format' => 2] + $paket(), ['format' => 1, 'zu' => ['von' => 'x', 'bis' => '', 'tage' => 'nein']]] as $p) {
    Praxistage::abgleich($p, '2026-12-01');
    check(!Praxistage::bekannt() && !Praxistage::zu('2026-12-05') && Praxistage::naechster('2026-12-05') === '2026-12-05', 'nicht bekannt');
}
check(isset($da('2026-12-05')[$tag]) && $da('2026-12-05')[$woche]['zeitraum']['bis'] === '2026-12-06', 'ohne Sprechzeiten: Samstag wie jeder Tag');
$ohne = $offen($tag, 7, '2026-12-07');

// ---- Wochenende, Sonderöffnung ----
$feiertage = ['2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01'];        // Feiertage und Praxisurlaub
Praxistage::abgleich($paket($feiertage, ['2026-12-12']), '2026-12-01');
check(Praxistage::bekannt() && Praxistage::zu('2026-12-05') && !Praxistage::zu('2026-12-12') && Praxistage::naechster('2026-12-24') === '2027-01-04', 'Schließtage übernommen, Sonderöffnung ist offen');
check(Praxistage::davor('2026-12-07') === ['2026-12-06', '2026-12-05'] && Praxistage::davor('2026-12-08') === [] && Praxistage::davor('2026-12-05') === [], 'Schließtage davor');
check(Praxistage::wieder('2026-12-24') === 'am Montag, 04.01.', 'Text: ' . Praxistage::wieder('2026-12-24'));
check($da('2026-12-05') === [] && $da('2026-12-25') === [], 'Praxis zu: keine Aufgaben, auch keine Messung');
check(isset($da('2026-12-12')[$tag]), 'Sonderöffnung am Samstag: Aufgaben wie sonst');
check(fehler(fn() => Aufgaben::abhaken($tag, $anna, $uhr('2026-12-05'), '5'), 'Praxis ist heute zu'), 'nicht abhakbar');
check($offen($tag, 7, '2026-12-07') === $ohne - 2, 'Wochenende zählt nicht als versäumt');
check($offen($tag, 11, '2027-01-04') === 0, 'im Praxisurlaub nichts versäumt');

// ---- Länger als ein Tag Zeit: am nächsten Praxistag fällig ----
$w = $da('2026-12-04')[$woche];
check($w['zeitraum']['bis'] === '2026-12-07' && $w['rest'] === 3 && !$w['ueberfaellig'], 'Woche endet am Sonntag: fällig am Montag');
$w = $da('2026-12-07')[$woche];
check($w['zeitraum']['schluessel'] === '2026-W49' && $w['gruppe'] === 'heute' && !$w['ueberfaellig'], 'am Montag noch die Aufgabe der alten Woche: ' . json_encode($w['zeitraum']));
$per = fn(int $id, int $tage, string $heute): array => array_column(array_column(array_filter(Aufgaben::versaeumt($tage, $heute)['liste'], fn($x) => (int)$x['id'] === $id), 'zeitraum'), 'schluessel');
check($per($woche, 6, '2026-12-07') === [] && $per($woche, 6, '2026-12-08') === ['2026-W49'], 'versäumt erst nach dem Montag');
check(Aufgaben::abhaken($woche, $anna, $uhr('2026-12-07'))['neu'] && $da('2026-12-07')[$woche]['erledigt'] !== null, 'am Montag abgehakt, Haken bleibt heute stehen');
Aufgaben::zuruecknehmen($woche, $anna, false, $uhr('2026-12-07'));
check($da('2026-12-07')[$woche]['erledigt'] === null, 'und lässt sich zurücknehmen');
Aufgaben::abhaken($woche, $anna, $uhr('2026-12-07'));
check($da('2026-12-08')[$woche]['zeitraum']['schluessel'] === '2026-W50' && $da('2026-12-08')[$woche]['erledigt'] === null, 'ab Dienstag die der neuen Woche');
Aufgaben::abhaken($woche, $anna, $uhr('2026-12-10'));
check($da('2026-12-14')[$woche]['zeitraum']['schluessel'] === '2026-W51', 'schon vorher erledigt: am Montag gleich die neue');
check($da('2026-12-15')[$woche]['gruppe'] === 'woche', 'einmal in der Woche bleibt „diese Woche“, auch wenn am Montag noch Zeit ist');
check($da('2026-12-04')[$woche]['gruppe'] === 'woche', 'ebenso am Freitag');
check(Praxistage::sonstZu('2026-12-01') === [6, 7], 'Wochentage ohne Sprechzeit: ' . json_encode(Praxistage::sonstZu('2026-12-01')));
// Praxisurlaub 24.12.–01.01.: Monatliches (24.) und Einmaliges (26.12.) am 04.01.; Dezember geht nicht verloren, der Januar folgt
$m = $da('2027-01-04')[$monat];
check($m['zeitraum']['schluessel'] === '2026-12' && $m['zeitraum']['bis'] === '2027-01-04' && !$m['ueberfaellig'], 'monatlich: ' . json_encode($m['zeitraum']));
check($da('2026-12-23')[$monat]['zeitraum']['bis'] === '2027-01-04' && $offen($monat, 30, '2027-01-04') === 0, 'vor dem Urlaub steht schon der verschobene Tag da');
check($da('2027-01-05')[$monat]['zeitraum']['schluessel'] === '2027-01', 'danach der Januar');
$e = $da('2027-01-04')[$ein];
check($e['zeitraum']['bis'] === '2027-01-04' && !$e['ueberfaellig'] && $da('2027-01-05')[$ein]['ueberfaellig'], 'einmalig: am ersten Praxistag fällig, danach überfällig');
// Mehrere Wochen in einer Schließung: am ersten Praxistag genügt einmal, die übrigen sind nicht versäumt
$w = $da('2027-01-04')[$woche];
check($w['zeitraum']['schluessel'] === '2026-W53' && $w['zeitraum']['bis'] === '2027-01-04', 'nur die neueste Woche: ' . json_encode($w['zeitraum']));
$l = $per($woche, 18, '2027-01-05');
check($l === ['2026-W53', '2026-W51'], 'die Woche ganz im Urlaub ist nicht versäumt: ' . json_encode($l));
// „alle 2 Tage“: der neue Durchgang ist am selben Tag fällig, also nichts doppelt
$zwei = Aufgaben::speichern(0, ['titel' => 'Blumen gießen', 'ziel' => 'alle', 'intervall' => 'tage', 'n' => '2', 'start' => '2026-12-04'], $t0);
check($da('2026-12-07')[$zwei]['zeitraum']['schluessel'] === 'T2026-12-06', 'alle 2 Tage: nur der laufende Durchgang');

// ---- Wochenraster: am Schließtag eingeteilt, danach nachgeholt ----
[$empfang] = array_map('intval', array_column(Aufgaben::plaetze(), 'id'));
$do = Aufgaben::speichern(0, ['titel' => 'Wochenabschluss', 'ziel' => "platz:$empfang", 'intervall' => 'monat'], $t0);
$tdo = Aufgaben::speichern(0, ['titel' => 'Kasse', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage], $t0);
Einteilung::speichern($empfang, [[$do, 4, 0], [$tdo, 4, 0]]);
check(!isset($da('2026-12-14')[$do]) && isset($da('2026-12-17')[$do]), 'nur am eingeteilten Donnerstag');
$j = $da('2027-01-04');
check(isset($j[$do]) && !isset($j[$tdo]) && !isset($da('2027-01-05')[$do]), 'Donnerstag im Urlaub: am ersten Praxistag, Tägliches nicht');

// ---- Abläufe: Frist auf den nächsten Praxistag ----
$ab = Ablaeufe::speichern(0, ['titel' => 'Impfstoff', 'ziel' => 'alle', 'intervall' => 'jahr', 'start' => '2026-12-01']);
Ablaeufe::schrittSpeichern($ab, 0, ['titel' => 'Melden', 'art' => 'haken', 'faellig_art' => 'datum', 'faellig_datum' => '24.12.']);
$abl = array_values(array_filter(Ablaeufe::liste(), fn($x) => (int)$x['id'] === $ab))[0];
$st = Ablaeufe::stand($abl, '2026-12-01', '2026-12-28');
check($st['schritte'][0]['ab'] === '2027-01-04' && !$st['bereit'] && Ablaeufe::stand($abl, '2026-12-01', '2027-01-04')['bereit'], 'Ablauf: Schritt am nächsten Praxistag');

// ---- Neues Paket: Vergangenes bleibt, wie es war ----
$p = $paket([], ['2026-12-05']);
$p['zu']['tage'] = array_values(array_diff($p['zu']['tage'], ['2026-12-19']));
Praxistage::abgleich($p, '2026-12-22');
check(Praxistage::zu('2026-12-05') && !Praxistage::zu('2026-12-19') && !Praxistage::zu('2026-12-24'), 'älter als 14 Tage unverändert, Neueres und Künftiges ersetzt');
Praxistage::abgleich(null, '2026-12-22');
check(!Praxistage::bekannt() && isset($da('2026-12-25')[$tag]), 'Basis meldet nichts mehr: wie ohne Schließtage');
echo "tasks: Praxistage ok\n";
