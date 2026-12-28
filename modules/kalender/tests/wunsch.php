<?php
declare(strict_types=1);
// Modul kalender: Wunschzeit („in 6 Wochen“, „nach dem 15.03.“), Tageszeit, Wochentage und das Nächstliegende, wenn nichts passt.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Oeffnung, Speicher, Terminarten, Termine, Wunsch, Zeit};

$dir = einrichten();
Speicher::$data = "$dir/daten";
verbinden($dir);
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$paket = Oeffnung::paket($k);

// ---- Was verstanden wird (heute = Dienstag, 12.01.2027) ----
foreach (['in 6 Wochen' => ['2027-02-23', '2027-02-16', '2027-03-02', 'um Di, 23.02.'], '6 Wo' => ['2027-02-23', '2027-02-16', '2027-03-02', 'um Di, 23.02.'], '6w' => ['2027-02-23'], 'in sechs Wochen' => ['2027-02-23'], 'ca. 2 Wochen' => ['2027-01-26', '2027-01-19', '2027-02-02'],
    'in 1 Woche' => ['2027-01-19', '2027-01-12', '2027-01-26'], 'in 3 Monaten' => ['2027-04-12', '2027-03-29', '2027-04-26', 'um Mo, 12.04.'], '6 Mon' => ['2027-07-12'], 'in 12 Monaten' => ['2028-01-12', '2027-12-29', '2028-01-26', 'um Mi, 12.01.2028'], 'in einem Jahr' => ['2028-01-12'],
    'in 10 Tagen' => ['2027-01-22', '2027-01-19', '2027-01-25'], 'nach dem 15.03.' => ['2027-03-16', '2027-03-16', '2027-04-05', 'nach dem 15.03.'], 'ab 15.3.' => ['2027-03-15', '2027-03-15', '2027-04-05'], 'bis 20.01.' => ['2027-01-20', '2027-01-12', '2027-01-20'],
    '15.03.' => ['2027-03-15', '2027-03-15', '2027-03-15', 'am Mo, 15.03.'], '15.03.27' => ['2027-03-15'], '15. März' => ['2027-03-15'], '2027-03-15' => ['2027-03-15'], '05.01.' => ['2028-01-05'], 'um den 15.03.' => ['2027-03-15', '2027-03-08', '2027-03-22'],
    'morgen' => ['2027-01-13', '2027-01-13', '2027-01-13'], 'In 6 Wochen.' => ['2027-02-23'], 'in einem halben Jahr' => ['2027-07-12'], 'halbes Jahr' => ['2027-07-12'], 'nächste Woche' => ['2027-01-18', '2027-01-18', '2027-01-24'], 'Mitte März' => ['2027-03-10', '2027-03-10', '2027-03-21'], 'im April' => ['2027-04-01', '2027-04-01', '2027-04-30']] as $text => $soll) {
    $w = Wunsch::lesen($text);
    check($w !== null && array_slice([$w['ziel'], $w['von'], $w['bis'], $w['text']], 0, count($soll)) === $soll, "„{$text}“: " . json_encode($w, JSON_UNESCAPED_UNICODE));
}
$w = Wunsch::lesen('in 6 Wochen dienstags oder donnerstags vormittags');
check($w['ziel'] === '2027-02-23' && $w['tage'] === [2, 4] && $w['haelfte'] === 'vm', 'Wochentage und Tageszeit im Text');
$w = Wunsch::lesen('nachmittags, Mi');
check($w['ziel'] === '' && $w['tage'] === [3] && $w['haelfte'] === 'nm', 'nur Tageszeit und Wochentag: so bald wie möglich');
foreach (['', 'so bald wie möglich', 'so schnell wie möglich!', 'bald'] as $t) check(Wunsch::lesen($t)['ziel'] === '', "„{$t}“ = so bald wie möglich");
foreach (['irgendwann', 'in 90 Monaten', '31.02.', 'in 0 Wochen', 'gestern', '40.13.', 'wenn die Blumen blühen', 'maler'] as $t) check(Wunsch::lesen($t) === null, "„{$t}“ nicht verstanden");
Zeit::$jetzt = uhr('2027-01-31', '09:00');
check(Wunsch::lesen('in 1 Monat')['ziel'] === '2027-02-28', 'der 31. fehlt: letzter Tag des Monats');
Zeit::$jetzt = uhr('2027-01-12', '09:00');

// Jahreswechsel, Schaltjahr und Zeitumstellung
foreach (['2026-12-30' => ['in 1 Woche' => '2027-01-06', '05.01.' => '2027-01-05', 'nächste Woche' => '2027-01-04', 'im Januar' => '2027-01-01'], '2027-01-31' => ['29.02.' => '2028-02-29', 'in 12 Monaten' => '2028-01-31'],
    '2027-03-27' => ['morgen' => '2027-03-28', 'in 1 Woche' => '2027-04-03'], '2027-10-30' => ['in 1 Woche' => '2027-11-06']] as $heute => $alle) foreach ($alle as $text => $ziel) {
    Zeit::$jetzt = uhr($heute, '09:00');
    check(Wunsch::lesen($text)['ziel'] === $ziel, "am $heute „{$text}“: " . json_encode(Wunsch::lesen($text)));
}
Zeit::$jetzt = uhr('2026-12-30', '09:00');
verbinden($dir, [], [['datum' => '2027-01-06', 'name' => 'Heilige Drei Könige']]);
$r = Wunsch::suchen('akut', Oeffnung::paket($k), 'in 1 Woche');
check(!in_array('Mi 06.01.2027', array_column($r['tage'], 'tag'), true) && in_array($r['beste'], [uhr('2027-01-05', '10:00'), uhr('2027-01-07', '10:00')], true), 'Feiertag über den Jahreswechsel: der Tag daneben: ' . json_encode([$r['beste'], array_column($r['tage'], 'tag')]));
verbinden($dir);
Zeit::$jetzt = uhr('2027-01-12', '09:00');

// ---- Passende Zeiten ----
$r = Wunsch::suchen('akut', $paket, 'in 6 Wochen');
check($r['verstanden'] === 'um Di, 23.02.' && $r['hinweis'] === '' && count($r['tage']) === 11 && $r['tage'][0]['tag'] === 'Di 16.02.' && count($r['tage'][0]['zeiten']) === 12, 'alle Tage im Zeitraum, je Tag alle Zeiten: ' . json_encode(array_column($r['tage'], 'tag')));
check($r['beste'] === uhr('2027-02-23', '10:00'), 'gleicher Wochentag zuerst');
$r = Wunsch::suchen('akut', $paket, 'in 6 Monaten', '', [3]);
check(array_column($r['tage'], 'tag') === ['Mi 30.06.', 'Mi 07.07.', 'Mi 14.07.', 'Mi 21.07.'] && $r['beste'] === uhr('2027-07-14', '08:00') && $r['verstanden'] === 'um Mo, 12.07., mittwochs', 'weit voraus, nur mittwochs: ' . json_encode($r['tage'][0] ?? null));
check(count(Wunsch::suchen('akut', $paket, 'in 3 Monaten')['tage']) === Wunsch::TAGE, 'höchstens so viele Tage auf einmal');
$r = Wunsch::suchen('akut', $paket, '', '', [4]);
check($r['tage'][0]['tag'] === 'Do 14.01.' && $r['beste'] === uhr('2027-01-14', '10:00'), 'so bald wie möglich, donnerstags');
// Vergebenes fehlt und wird nicht genannt
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-02-23', '10:00'), 'patient' => MAX], 'Carla Muster');
$r = Wunsch::suchen('akut', $paket, 'in 6 Wochen');
check($r['beste'] === uhr('2027-02-23', '10:05') && !str_contains(json_encode($r), 'Mustermann') && !str_contains(json_encode($r), '"10:00","wann":"Di 23.02.'), 'vergebene Zeit fehlt, nie ein Name');

// ---- Passt nichts: das Nächstliegende mit Hinweis, nichts vorgewählt ----
$r = Wunsch::suchen('akut', $paket, 'in 6 Wochen', 'nm', [2]);
check($r['beste'] === 0 && $r['hinweis'] === 'Dienstags nachmittags ist um Di, 23.02. nichts frei. Am nächsten dran:' && array_column($r['tage'], 'tag') === ['Mo 22.02.', 'Di 23.02.', 'Mi 24.02.'], 'Nächstliegendes: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
verbinden($dir, [['id' => 'u', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-02-15', 'bis' => '2027-03-05', 'stunden' => []]]);
$r = Wunsch::suchen('akut', Oeffnung::paket($k), 'in 6 Wochen');
check($r['beste'] === 0 && str_starts_with($r['hinweis'], 'Um Di, 23.02. ist nichts frei.') && array_column($r['tage'], 'tag') === ['Do 11.02.', 'Fr 12.02.', 'Mo 08.03.'], 'Urlaub: davor und danach: ' . json_encode(array_column($r['tage'], 'tag')));
$r = Wunsch::suchen('akut', Oeffnung::paket($k), '20.02.');
check($r['beste'] === 0 && $r['tage'] !== [] && str_starts_with($r['hinweis'], 'Am Sa, 20.02. ist nichts frei.'), 'genauer Tag ohne freie Zeit');
$r = Wunsch::suchen('akut', $paket, 'irgendwann');
check($r['fehler'] === Wunsch::NICHT && $r['tage'] === [] && $r['verstanden'] === '', 'nicht verstanden: sagt, wie man schreibt');
// Verlegen: Die eigene Zeit gilt als frei, steht aber nicht zur Wahl
$t = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:00'), 'patient' => MAX, 'schon' => 1], 'Carla Muster')['id'];
$r = Wunsch::suchen('akut', $paket, 'morgen', '', [], $t);
check($r['tage'][0]['zeiten'][0]['uhr'] === '08:05' && $r['beste'] === uhr('2027-01-13', '08:05'), 'verlegen: ohne die eigene Zeit');
echo "Kalender: Wunschzeiten in Ordnung.\n";
