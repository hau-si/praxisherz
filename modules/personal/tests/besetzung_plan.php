<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: plan.json für Tag, Woche und Jahr des Moduls Kalender (wer abwesend ist, Praktikanten, weniger Personal – nie warum). Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
use PraxisherzPersonal\{Besetzungsplan, Dienst, Lehrpraxis, Personal, Speicher, Urlaub, Zeiten};

Speicher::$data = "$dir/daten";
$ordner = "$dir/kalender_personal"; $datei = "$ordner/plan.json"; mkdir($ordner);
Besetzungsplan::$ordner = $ordner;
foreach ([[Urlaub::class, 'austauschDokumente'], [Urlaub::class, 'austauschTelefon'], [Urlaub::class, 'austauschQm'], [Dienst::class, 'austausch'], [PraxisherzPersonal\Kalender::class, 'ordner'], [Lehrpraxis::class, 'austausch']] as [$kl, $f]) $kl::$$f = "$dir/gibt-es-nicht";
$leitung = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
Zeiten::$jetzt = (int)strtotime('2027-01-04 09:00'); Lehrpraxis::$heute = '2027-01-04';   // Montag
$lesen = static fn(): array => (array)json_decode((string)file_get_contents($datei), true);
$neu = static function (string $vor, string $nach) use ($leitung): array {
    $id = Personal::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'art' => 'mfa', 'login' => '', 'eintritt' => '2020-01-01'], [], $leitung);
    Personal::vertragSpeichern($id, 0, ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => '5', 'wt' => ['1', '2', '3', '4', '5'], 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '3000', 'sonder' => 'keine'], $leitung);
    return Personal::mitarbeiter($id, '2027-01-04');
};
$frei = static fn(array $m, string $art, string $von, string $bis = '', string $halb = '', bool $ja = true): int => Urlaub::beantragen($m, ['art' => $art, 'von' => $von, 'bis' => $bis ?: $von, 'halb' => $halb], $ja ? $leitung : ['login' => (string)$m['login'], 'name' => $m['vorname']], $ja);
$zeilen = static fn(string $was): array => array_map(static fn(array $z): string => implode('|', $z), $lesen()[$was]);

$carla = $neu('Carla', 'Muster'); $tom = $neu('Tom', 'Beispiel');
Urlaub::mindestSpeichern(['urlaub_mindest' => '2']);
$frei($carla, 'urlaub', '2027-02-08', '2027-02-12');
$frei($tom, 'urlaub', '2027-03-01', '', 'nm');
$frei($tom, 'fortbildung', '2027-10-05');
$jonas = Lehrpraxis::personSpeichern(0, ['vorname' => 'Jonas', 'nachname' => 'Muster', 'art' => 'pj', 'email' => 'jonas@example.org'], $leitung);
Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-02-15', '2027-03-12');
Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-05-03', '2027-05-07', 'anfrage');
Lehrpraxis::wochenMelden();
$roh = (string)file_get_contents($datei);
check($roh === trim((string)file_get_contents(__DIR__ . '/plan-beispiel.json')), 'genau wie plan-beispiel.json: ' . $roh);
check((fileperms($datei) & 0777) === 0660, 'lesbar für den Kalender');
foreach (['urlaub', 'krank', 'fortbildung', 'Beispiel', 'Muster"', 'example.org'] as $wort) check(!str_contains($roh, $wort), "„{$wort}“ darf nicht in der Datei stehen");
check(!str_contains((string)json_encode($lesen()['lehr']), '2027-05'), 'eine Anfrage ist noch kein Praktikum');

// ---- Zusammenfassen, gleiche Kurznamen, offene Anträge, Austritt, vergangene Tage ----
$frei($carla, 'krank', '2027-02-13', '2027-02-16');
check($zeilen('team')[2] === 'Carla M.||2027-02-08|2027-02-16' || in_array('Carla M.||2027-02-08|2027-02-16', $zeilen('team'), true), 'zwei Gründe hintereinander sind ein Zeitraum: ' . json_encode($zeilen('team')));
$frei($tom, 'krank', '2027-03-01');
check(in_array('Tom B.||2027-03-01|2027-03-01', $zeilen('team'), true), 'krank über einem halben Urlaubstag: ganzer Tag');
$offen = $frei($tom, 'urlaub', '2027-06-01', '', '', false);
check(!str_contains((string)json_encode($lesen()['team']), '2027-06-01'), 'offener Antrag steht nicht da');
Urlaub::entscheiden($offen, true, '', $leitung);
check(in_array('Tom B.||2027-06-01|2027-06-01', $zeilen('team'), true), 'genehmigt: sofort gemeldet');
$zwei = $neu('Carla', 'Mohn'); $frei($zwei, 'urlaub', '2027-07-01');
check(in_array('Carla Mohn||2027-07-01|2027-07-01', $zeilen('team'), true) && in_array('Carla Muster||2027-02-08|2027-02-16', $zeilen('team'), true), 'gleiche Kurznamen: beide mit vollem Namen');
$frei($carla, 'urlaub', '2028-12-28', '2029-01-05');
check(in_array('Carla Muster||2028-12-28|2028-12-31', $zeilen('team'), true) && $lesen()['bis'] === '2028-12-31', 'bis zum Ende des nächsten Jahres');
Lehrpraxis::zeitraumLoeschen((int)Lehrpraxis::person($jonas)['zeiten'][0]['id']); Lehrpraxis::wochenMelden();
check($lesen()['lehr'] === [], 'Praktikum gestrichen');

// ---- Jeden Tag neu, ohne Änderung nicht; entfernen ----
clearstatcache(); $inode = fileinode($datei);
Besetzungsplan::melden(); Besetzungsplan::nachziehen(); clearstatcache();
check(fileinode($datei) === $inode, 'ohne Änderung nicht neu geschrieben');
Urlaub::mindestSpeichern(['urlaub_mindest' => '3']); Zeiten::$jetzt = (int)strtotime('2027-02-10 06:00');
Besetzungsplan::nachziehen();
check($lesen()['stand'] === '2027-02-10' && $lesen()['von'] === '2027-01-01' && min($lesen()['knapp']) >= '2027-02-10' && in_array('Carla Muster||2027-02-08|2027-02-16', $zeilen('team'), true), 'am nächsten Tag: vergangene Abwesenheiten bleiben, weniger Personal ab heute');
Besetzungsplan::entfernen(); check(!file_exists($datei), 'Modul entfernt: nichts bleibt liegen');
echo "personal: Plan für den Kalender in Ordnung\n";
