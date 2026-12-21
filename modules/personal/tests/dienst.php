<?php
declare(strict_types=1);
// Modul personal: Dienstplan (Schichten, Dienste, Musterwoche, Veröffentlichen, Tausch, Austausch mit dem Modul Aufgaben) und feste Stunden je Wochentag. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Dienst, Konto, Personal, Speicher, Urlaub, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-dienst-' . bin2hex(random_bytes(4));
mkdir("$dir/austausch", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
Dienst::$austausch = "$dir/austausch";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$jetzt = static function (string $wann): void { Zeiten::$jetzt = (int)strtotime($wann); };
$jetzt('2027-02-01 09:00');   // Montag

check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === 23, 'Schema 23');
$a = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01'], ['anna', 'ben'], $erika);
$b = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'geburt' => '1995-01-01', 'eintritt' => '2021-01-01', 'berufsjahre_ab' => '2018-01-01'], ['anna', 'ben'], $erika);

// ---- Feste Stunden je Wochentag: 30 Wochenstunden als Mo 8, Di 6, Do 8, Fr 8 -------------------------------------------------
$vertrag = ['ab' => '2020-03-01', 'stunden' => '30', 'tage' => '5', 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'];
check(fehler(fn() => Personal::vertragSpeichern($a, 0, $vertrag + ['ts' => [1 => '8', 2 => '6', 4 => '8', 5 => '7']], $erika), '29'), 'Stunden je Tag müssen die Wochenstunden ergeben');
check(fehler(fn() => Personal::vertragSpeichern($a, 0, $vertrag + ['ts' => [1 => 'x']], $erika), 'Stunden am'), 'Unsinn bei den Tagesstunden abgelehnt');
Personal::vertragSpeichern($a, 0, $vertrag + ['wt' => ['1', '2', '3'], 'ts' => [1 => '8', 2 => '6', 3 => '', 4 => '8:00', 5 => '8,0']], $erika);
$v = Personal::vertrag($a, '2027-02-01');
check($v['tagstunden'] === '1:480,2:360,4:480,5:480' && $v['wochentage'] === '1,2,4,5' && (int)$v['tage'] === 4, 'Tagesstunden gespeichert; die Arbeitstage richten sich danach');
check(Urlaub::tagstunden($v) === [1 => 480, 2 => 360, 4 => 480, 5 => 480] && Urlaub::tagstunden(['tagstunden' => '9:1,x,1:99999']) === [], 'Tagesstunden lesen, Unsinn verwerfen');
Personal::vertragSpeichern($b, 0, ['ab' => '2021-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
Urlaub::vergessen();
$anna = Personal::mitarbeiter($a, '2027-02-01');
$ben = Personal::mitarbeiter($b, '2027-02-01');
check(Urlaub::soll($anna, '2027-02-01') === 480 && Urlaub::soll($anna, '2027-02-02') === 360 && Urlaub::soll($anna, '2027-02-03') === 0 && Urlaub::soll($ben, '2027-02-03') === 480, 'Soll je Tag aus den festen Stunden, sonst gleichmäßig');
check(!Urlaub::arbeitstag($anna, '2027-02-03') && Urlaub::arbeitstag($anna, '2027-02-04'), 'Arbeitstag nach den Tagesstunden');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [['id' => 'f1', 'art' => 'feiertag', 'titel' => 'Erfundener Feiertag', 'von' => '2027-02-12', 'bis' => '2027-02-12']]]);
check(Urlaub::soll($anna, '2027-02-12') === 0 && Urlaub::tagSoll($anna, '2027-02-12') === 480, 'Feiertag: kein Soll, aber der Tag hätte 8 Stunden');

// ---- Uhrzeiten und Schichten ---------------------------------------------------------------------------------------------------
check(Dienst::uhr('7:30', 'x') === 450 && Dienst::uhr('07.30', 'x') === 450 && Dienst::uhr('730', 'x') === 450 && Dienst::uhr('8', 'x') === 480 && Dienst::uhr('24:00', 'x') === 1440 && Dienst::uhr(' ', 'x') === null, 'Uhrzeiten lesen');
check(fehler(fn() => Dienst::uhr('25:00', 'Beginn'), 'Beginn') && fehler(fn() => Dienst::uhr('7:61', 'Ende'), 'Ende') && fehler(fn() => Dienst::uhr('24:30', 'Ende'), 'Ende'), 'falsche Uhrzeiten abgelehnt');
$frueh = Dienst::schichtSpeichern(0, ['name' => 'Früh', 'von' => '7:30', 'bis' => '13:00', 'pause' => '15']);
$spaet = Dienst::schichtSpeichern(0, ['name' => 'Spät', 'von' => '15:00', 'bis' => '18:00']);
check(fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'früh', 'von' => '8', 'bis' => '12']), 'gibt es schon') && fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'Kurz', 'von' => '12', 'bis' => '12']), 'nach dem Beginn')
    && fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'Pause', 'von' => '8', 'bis' => '9', 'pause' => '60']), 'länger'), 'Schichten geprüft');
check(count(Dienst::schichten()) === 2 && Dienst::schichten()[0]['name'] === 'Früh' && Dienst::spanne(Dienst::schicht($frueh)) === '7:30–13:00', 'Schichten nach Beginn');

// ---- Arbeitsplätze aus dem Austauschordner -------------------------------------------------------------------------------------
check(Dienst::plaetze() === [], 'ohne Meldung des Moduls Aufgaben keine Arbeitsplätze');
file_put_contents("$dir/austausch/plaetze.json", json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Anmeldung'], ['id' => 5, 'name' => 'Labor'], ['id' => 'x', 'name' => 'kaputt'], 'unsinn']]));
Dienst::vergessen();
check(Dienst::plaetze() === [3 => 'Anmeldung', 5 => 'Labor'] && Dienst::farbe(3) === 1 && Dienst::farbe(5) === 2 && Dienst::farbe(0) === 0, 'Arbeitsplätze gelesen, Unsinn verworfen');

// ---- Dienste eintragen (Woche 08.–14.02.2027) ----------------------------------------------------------------------------------
$w = '2027-02-08';
check(Dienst::woche('2027-02-10') === $w && Dienst::woche('quatsch') === '2027-02-01' && str_contains(Dienst::wocheText($w), 'Woche 6'), 'Woche aus einem Datum');
$d1 = Dienst::speichern(0, $anna, ['datum' => '2027-02-08', 'schicht' => (string)$frueh, 'platz' => '3']);
$x = Dienst::dienst($d1);
check((int)$x['von'] === 450 && (int)$x['bis'] === 780 && (int)$x['pause'] === 15 && (int)$x['platz'] === 3 && Dienst::dauer($x) === 315, 'Dienst aus der Schicht mit ihrer Pause');
$d2 = Dienst::speichern(0, $anna, ['datum' => '2027-02-08', 'von' => '15', 'bis' => '18:00', 'platz' => '5', 'notiz' => 'Blutabnahmen']);
check(fehler(fn() => Dienst::speichern(0, $anna, ['datum' => '2027-02-08', 'von' => '12:30', 'bis' => '14']), 'schon ein Dienst') && fehler(fn() => Dienst::speichern(0, $anna, ['datum' => '2027-02-09']), 'Schicht wählen')
    && fehler(fn() => Dienst::speichern(0, $anna, ['datum' => '2027-02-09', 'von' => '8', 'bis' => '12', 'platz' => '99']), 'Arbeitsplatz') && fehler(fn() => Dienst::speichern(0, $anna, ['datum' => '2019-01-07', 'von' => '8', 'bis' => '12']), 'nicht beschäftigt')
    && fehler(fn() => Dienst::speichern($d1, $ben, ['von' => '8', 'bis' => '12']), 'gibt es nicht mehr'), 'Überschneidung, fehlende Zeit, fremder Platz, vor dem Eintritt, falsche Person abgelehnt');
Dienst::speichern($d1, $anna, ['von' => '7:30', 'bis' => '13:30', 'pause' => '30', 'platz' => '3']);
check(Dienst::dauer(Dienst::dienst($d1)) === 330, 'Dienst geändert');
$d3 = Dienst::speichern(0, $ben, ['datum' => '2027-02-09', 'schicht' => (string)$frueh, 'von' => '8:00', 'bis' => '12:00']);
check((int)Dienst::dienst($d3)['pause'] === 0 && (int)Dienst::dienst($d3)['von'] === 480, 'eigene Uhrzeit geht vor der Schicht, deren Pause gilt dann nicht');
$d4 = Dienst::speichern(0, $ben, ['datum' => '2027-02-10', 'schicht' => (string)$spaet, 'platz' => '5']);
// Abwesenheit: Anna am Donnerstag im Urlaub
Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-11', 'bis' => '2027-02-11'], $erika, true);
check(fehler(fn() => Dienst::speichern(0, $anna, ['datum' => '2027-02-11', 'von' => '8', 'bis' => '12']), 'abwesend'), 'kein Dienst an einem Urlaubstag');

// Stunden der Woche: Anna Mo 5:30 + 3:00 geplant, Do Urlaub 8:00, Fr Feiertag 8:00; Soll bleibt 30:00
$s = Dienst::stunden($anna, $w, Dienst::wochenDienste($w)[$a], Urlaub::belegung($w, '2027-02-14'));
check($s === ['plan' => 510, 'frei' => 960, 'soll' => 1800], 'geplant, frei und festes Wochensoll');

// ---- Entwurf, Veröffentlichen, Meldung an Aufgaben ------------------------------------------------------------------------------
check(Dienst::veroeffentlicht($w) === null && !is_file("$dir/austausch/dienstplan.json") || json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage'] === [], 'Entwurf: nichts an Aufgaben gemeldet');
check(fehler(fn() => Dienst::veroeffentlichen('2027-03-01', $erika), 'noch kein Dienst'), 'leere Woche wird nicht veröffentlicht');
$jetzt('2027-02-05 10:00');
Dienst::veroeffentlichen($w, $erika);
check(Dienst::veroeffentlicht($w)['name'] === 'Dr. med. Erika Beispiel' && Dienst::ungesehen($a) === [['montag' => $w, 'art' => 'neu']] && count(Dienst::ungesehen($b)) === 1, 'veröffentlicht; Hinweis für alle mit Diensten');
$plan = json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true);
// Praxiskalender der Basis: nur veröffentlichte Dienste, je Block eine Zeile mit Namen, Zeit und Arbeitsplatz
PraxisherzPersonal\Kalender::$ordner = "$dir/kal";
mkdir("$dir/kal");
PraxisherzPersonal\Kalender::melden();
$kalD = json_decode((string)file_get_contents("$dir/kal/kalender.json"), true);
check(count($kalD['dienste']) > 0 && array_filter($kalD['dienste'], fn($x) => $x['tag'] < $w || $x['tag'] > Zeiten::plus($w, 6) || $x['von'] >= $x['bis'] || $x['name'] === '' || !isset(Personal::ARTEN[$x['art']])) === []
    && is_array($kalD['mindest']), 'Kalender: veröffentlichte Dienste der Woche gemeldet: ' . json_encode($kalD['dienste']));
Speicher::pdo()->prepare('DELETE FROM dienst_wochen WHERE montag = ?')->execute([$w]);
PraxisherzPersonal\Kalender::melden();
check(json_decode((string)file_get_contents("$dir/kal/kalender.json"), true)['dienste'] === [], 'Kalender: Entwürfe werden nicht gemeldet');
Dienst::veroeffentlichen($w, $erika);
check($plan['format'] === 1 && $plan['tage']['2027-02-08'] === ['anna' => [[450, 810, 3], [900, 1080, 5]]] && $plan['tage']['2027-02-10'] === ['ben' => [[900, 1080, 5]]] && !isset($plan['tage']['2027-02-09']), 'Aufgaben bekommt Dienste mit Arbeitsplatz');
check(Dienst::ungesehen($a, $w) === [], 'Woche angesehen: Hinweis weg');
Dienst::speichern($d2, $anna, ['von' => '15', 'bis' => '17', 'platz' => '5']);
check(Dienst::ungesehen($a) === [['montag' => $w, 'art' => 'anders']] && json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage']['2027-02-08']['anna'][1] === [900, 1020, 5], 'Änderung nach dem Veröffentlichen: Hinweis und neue Meldung');
Dienst::ungesehen($a, $w);

// ---- Musterwoche und Vorwoche kopieren -------------------------------------------------------------------------------------------
check(Dienst::vorlagen() === [] && fehler(fn() => Dienst::vorlageSpeichern('2027-05-03', 0, 'Leer'), 'leer') && fehler(fn() => Dienst::vorlageSpeichern($w, 0, ' '), 'Name'), 'leere Musterwoche und fehlender Name abgelehnt');
$normal = Dienst::vorlageSpeichern($w, 0, 'Normal');
check(Dienst::vorlagen() === [['id' => $normal, 'name' => 'Normal', 'dienste' => 4, 'wochen' => 1, 'beginn' => '']] && fehler(fn() => Dienst::vorlageSpeichern($w, 0, 'normal'), 'gibt es schon') && fehler(fn() => Dienst::vorlageSpeichern($w, 99, ''), 'nicht mehr'), 'Musterwoche mit Namen; Name nur einmal');
// zweite Musterwoche „Unterbesetzt“: ohne Ben – aus einer Woche, in der nur Anna Dienst hat
$nurAnna = Dienst::speichern(0, $anna, ['datum' => '2027-06-07', 'von' => '7', 'bis' => '14', 'pause' => '30']);
$knapp = Dienst::vorlageSpeichern('2027-06-07', 0, 'Unterbesetzt');
check(array_column(Dienst::vorlagen(), 'dienste', 'name') === ['Normal' => 4, 'Unterbesetzt' => 1], 'mehrere Musterwochen nebeneinander');
Dienst::speichern($nurAnna, $anna, ['von' => '7', 'bis' => '15', 'pause' => '30']);
check(Dienst::vorlageSpeichern('2027-06-07', $knapp, '') === $knapp && count(Dienst::vorlagen()) === 2, 'vorhandene Musterwoche ersetzt');
check(Dienst::vorlageAnwenden('2027-06-14', $knapp) === 1 && (int)Dienst::wochenDienste('2027-06-14')[$a]['2027-06-14'][0]['bis'] === 900 && !isset(Dienst::wochenDienste('2027-06-14')[$b]), 'gewählte Musterwoche angewendet (ersetzter Inhalt)');
Dienst::loeschen($nurAnna);
foreach (Dienst::wochenDienste('2027-06-14')[$a]['2027-06-14'] as $x) Dienst::loeschen((int)$x['id']);
check(fehler(fn() => Dienst::vorlageAnwenden($w, 99), 'nicht mehr'), 'unbekannte Musterwoche');
$w2 = '2027-02-15';
Dienst::speichern(0, $ben, ['datum' => '2027-02-16', 'von' => '9', 'bis' => '11']);
Urlaub::beantragen($ben, ['art' => 'krank', 'von' => '2027-02-17', 'bis' => '2027-02-17'], $erika, true);
check(Dienst::vorlageAnwenden($w2, $normal) === 2, 'Musterwoche: nur freie Tage, nicht an Tagen mit Abwesenheit');
$n = Dienst::wochenDienste($w2);
check(count($n[$a]['2027-02-15']) === 2 && count($n[$b]['2027-02-16']) === 1 && (int)$n[$b]['2027-02-16'][0]['von'] === 540 && !isset($n[$b]['2027-02-17']), 'vorhandener Dienst bleibt, kranker Tag bleibt leer');
check(Dienst::vorlageAnwenden($w2, $normal) === 0, 'zweites Anwenden trägt nichts doppelt ein');
check(Dienst::vorwocheKopieren('2027-02-22') === 3 && count(Dienst::wochenDienste('2027-02-22')[$a]['2027-02-22']) === 2, 'Vorwoche kopiert');
$jetzt('2027-02-25 10:00');
check(Dienst::vorwocheKopieren('2027-02-22') === 0 && Dienst::vorlageAnwenden('2027-02-22', $normal) === 0, 'in vergangene Tage wird nichts eingetragen');
$jetzt('2027-02-05 10:00');

// ---- Tausch ---------------------------------------------------------------------------------------------------------------------
check(fehler(fn() => Dienst::anbieten($d1, $ben, ''), 'nicht Ihr Dienst') && fehler(fn() => Dienst::anbieten((int)$n[$a]['2027-02-15'][0]['id'], $anna, ''), 'noch nicht veröffentlicht'), 'nur eigene Dienste veröffentlichter Wochen');
$t = Dienst::anbieten($d1, $anna, 'Arzttermin');
check(fehler(fn() => Dienst::anbieten($d1, $anna, ''), 'schon angeboten') && count(Dienst::tauschListe(['offen'])) === 1 && Dienst::tauschZu($d1)['notiz'] === 'Arzttermin', 'angeboten, nicht doppelt');
check(fehler(fn() => Dienst::uebernehmen($t, $anna), 'eigener Dienst') && Dienst::hindernis(Dienst::tausch($t), $ben) === '', 'eigenen Dienst kann man nicht übernehmen');
$dx = Dienst::speichern(0, $ben, ['datum' => '2027-02-08', 'von' => '13', 'bis' => '14']);
check(str_contains(Dienst::hindernis(Dienst::tausch($t), $ben), 'schon ein eigener Dienst'), 'Überschneidung hindert');
Dienst::loeschen($dx);
Dienst::uebernehmen($t, $ben);
check(Dienst::tausch($t)['status'] === 'angenommen' && Dienst::tausch($t)['an_name'] === 'Ben Beispiel' && fehler(fn() => Dienst::uebernehmen($t, $ben), 'gibt es nicht mehr'), 'übernommen, wartet auf Bestätigung');
Dienst::tauschZurueck($t, $ben);
check(Dienst::tausch($t)['status'] === 'offen' && (int)Dienst::tausch($t)['an'] === 0, 'Zusage zurückgenommen: wieder offen');
Dienst::uebernehmen($t, $ben);
check(fehler(fn() => Dienst::tauschEntscheiden(999, true, $erika), 'wartet nicht'), 'unbekannter Tausch');
$vorher = [Dienst::stunden($anna, $w, Dienst::wochenDienste($w)[$a] ?? [], [])['soll'], Dienst::stunden($ben, $w, Dienst::wochenDienste($w)[$b] ?? [], [])['soll']];
Dienst::tauschEntscheiden($t, true, $erika);
$nach = Dienst::wochenDienste($w);
check((int)Dienst::dienst($d1)['mitarbeiter'] === $b && Dienst::tausch($t)['status'] === 'bestaetigt' && count($nach[$a]['2027-02-08']) === 1, 'bestätigt: der Dienst gehört jetzt Ben');
check(fehler(fn() => Dienst::tauschEntscheiden($t, false, $erika), 'wartet nicht') && Dienst::tausch($t)['status'] === 'bestaetigt' && (int)Dienst::dienst($d1)['mitarbeiter'] === $b && !PraxisherzPersonal\Speicher::pdo()->inTransaction(), 'zweite Entscheidung ändert nichts mehr');
check([Dienst::stunden($anna, $w, $nach[$a], [])['soll'], Dienst::stunden($ben, $w, $nach[$b], [])['soll']] === $vorher && Urlaub::soll($anna, '2027-02-08') === 480 && Urlaub::soll($ben, '2027-02-08') === 480, 'Wochensoll und Tagessoll bleiben nach dem Tausch gleich');
check(json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage']['2027-02-08'] === ['ben' => [[450, 810, 3]], 'anna' => [[900, 1020, 5]]], 'Aufgaben kennt den neuen Stand');
check(count(Dienst::tauschUngesehen($a, true)) === 1 && Dienst::tauschUngesehen($a) === [] && count(Dienst::tauschUngesehen($b, true)) === 1 && Dienst::tauschUngesehen($b) === [], 'beide sehen die Entscheidung je einmal');
// Ablehnen und Zurückziehen
$t2 = Dienst::anbieten($d2, $anna, '');
Dienst::tauschZurueck($t2, $anna);
check(Dienst::tausch($t2)['status'] === 'zurueck' && Dienst::tauschZu($d2) === null && fehler(fn() => Dienst::tauschZurueck($t2, $anna), 'gibt es nicht mehr'), 'Angebot zurückgezogen');
$t3 = Dienst::anbieten($d2, $anna, '');
check(fehler(fn() => Dienst::tauschZurueck($t3, $ben), 'nicht Ihr Angebot'), 'fremdes Angebot bleibt');
Dienst::uebernehmen($t3, $ben);
Dienst::tauschEntscheiden($t3, false, $erika);
check(Dienst::tausch($t3)['status'] === 'abgelehnt' && (int)Dienst::dienst($d2)['mitarbeiter'] === $a, 'abgelehnt: der Dienst bleibt');
// Änderung des Dienstes beendet das Angebot; Löschen nimmt es mit
$t4 = Dienst::anbieten($d2, $anna, '');
Dienst::speichern($d2, $anna, ['von' => '15', 'bis' => '18']);
check(Dienst::tausch($t4)['status'] === 'zurueck', 'geänderter Dienst: Angebot beendet');
$t5 = Dienst::anbieten($d2, $anna, '');
Dienst::loeschen($d2);
check(Dienst::tausch($t5) === null && Dienst::tauschListe() === [], 'gelöschter Dienst: Angebot weg');
$jetzt('2027-02-08 08:00');
check(fehler(fn() => Dienst::anbieten($d1, $ben, ''), 'künftige'), 'heutiger Dienst lässt sich nicht mehr abgeben');
$jetzt('2027-02-05 10:00');

// ---- Abwesenheit räumt künftige Dienste, Zurück in den Entwurf -------------------------------------------------------------------
check(Dienst::abwesenheit($b, '2027-02-09', '2027-02-10') === 2 && !isset(Dienst::wochenDienste($w)[$b]['2027-02-09']), 'genehmigte Abwesenheit nimmt die Dienste dieser Tage heraus');
Dienst::zurueckziehen($w);
check(Dienst::veroeffentlicht($w) === null && Dienst::ungesehen($b) === [] && json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage'] === [], 'zurück im Entwurf: keine Hinweise, nichts mehr bei Aufgaben');
Dienst::schichtLoeschen($frueh);
check(count(Dienst::schichten()) === 1 && Dienst::dienst($d1) !== null, 'Schicht gelöscht, Dienste bleiben');
Dienst::vorlageLoeschen($knapp);
check(array_column(Dienst::vorlagen(), 'name') === ['Normal'] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM dienst_vorlage WHERE vorlage = ' . $knapp)->fetchColumn() === 0, 'Musterwoche gelöscht, mit ihren Zeilen');

// ---- Stundenkonto rechnet mit den festen Tagesstunden ----------------------------------------------------------------------------
Speicher::einstellen('zeit_an', '1');
Speicher::einstellen('konto_ab', '2027-02-01');
Speicher::pdo()->prepare('UPDATE mitarbeiter SET zeit = 1 WHERE id = ?')->execute([$a]);
$anna = Personal::mitarbeiter($a, '2027-02-05');
$mo = Konto::monat($anna, '2027-02', '2027-02-04');
check($mo['soll'] === 840 && $mo['tage'] === 2, 'Stundenkonto: Mo 8 + Di 6 Stunden Soll, Mittwoch frei');
// Ruhezeit und Höchstarbeitszeit (Woche ab Montag, 08.03.2027): der Plan warnt, er sperrt nicht
$ben = Personal::mitarbeiter($b, '2027-03-08');
foreach ([['2027-03-08', '12', '22', '0'], ['2027-03-09', '7', '18:30', '30'], ['2027-03-10', '8', '18:30', '30'], ['2027-03-11', '8', '18:30', '30'], ['2027-03-12', '8', '18:30', '30'], ['2027-03-14', '14', '22', '0'], ['2027-03-15', '6', '10', '0']] as [$tag, $von, $bis, $pause])
    Dienst::speichern(0, $ben, ['datum' => $tag, 'von' => $von, 'bis' => $bis, 'pause' => $pause]);
$team = Personal::liste(true, '2027-03-08');
$pr = Dienst::pruefung('2027-03-08', $team);
$w = array_map(fn($x) => $x['tag'] . ':' . $x['art'], $pr[$b] ?? []);
check($w === ['2027-03-09:ruhe', '2027-03-09:tag', '2027-03-14:ruhe', ':woche'], 'Prüfung: Ruhezeit, über 10 Stunden, Ruhezeit zum Montag danach, über 48 Stunden: ' . implode(' ', $w));
check(str_contains($pr[$b][0]['text'], 'nur 9:00 Std. (mindestens 11)') && str_contains($pr[$b][1]['text'], '11:00 Std.') && str_contains($pr[$b][2]['text'], 'Montag danach nur 8:00') && str_contains($pr[$b][3]['text'], '59:00 Std. in der Woche'), 'Prüfung: Texte');
check(!isset($pr[$a]) && array_map(fn($x) => $x['tag'] . ':' . $x['art'], Dienst::pruefung('2027-03-15', $team)[$b] ?? []) === ['2027-03-15:ruhe'], 'Prüfung: ohne Dienste nichts; Ruhezeit zum Sonntag davor zählt in der Folgewoche');
// unter 18: 12 Stunden Ruhe, 8 Stunden am Tag
$j = Personal::speichern(0, ['vorname' => 'Jule', 'nachname' => 'Jung', 'art' => 'azubi', 'login' => 'jule', 'geburt' => '2010-06-01', 'eintritt' => '2026-09-01'], ['anna', 'ben', 'jule'], $erika);
$jule = Personal::mitarbeiter($j, '2027-03-08');
Dienst::speichern(0, $jule, ['datum' => '2027-03-08', 'von' => '8', 'bis' => '17', 'pause' => '30']);
Dienst::speichern(0, $jule, ['datum' => '2027-03-09', 'von' => '4:30', 'bis' => '8', 'pause' => '0']);
$w = array_map(fn($x) => $x['tag'] . ':' . $x['art'] . ':' . $x['kurz'], Dienst::pruefung('2027-03-08', Personal::liste(true, '2027-03-08'))[$j] ?? []);
check($w === ['2027-03-08:tag:über 8 Std.', '2027-03-09:ruhe:Ruhezeit 11:30'], 'Prüfung unter 18: ' . implode(' ', $w));
// Tausch: Warnung für die übernehmende Person, so als wäre schon bestätigt (Anna hat in der Woche ab 22.03.2027 nur einen frühen Dienst am Mittwoch)
$anna = Personal::mitarbeiter($a, '2027-03-22');
$ben = Personal::mitarbeiter($b, '2027-03-22');
Dienst::speichern(0, $anna, ['datum' => '2027-03-24', 'von' => '6', 'bis' => '12']);
$spaet = Dienst::speichern(0, $ben, ['datum' => '2027-03-23', 'von' => '14', 'bis' => '22']);
$frueh2 = Dienst::speichern(0, $ben, ['datum' => '2027-03-25', 'von' => '8', 'bis' => '12']);
$t = ['dienst' => $spaet, 'datum' => '2027-03-23'];
$w = Dienst::tauschWarnungen($t, $anna);
check(count($w) === 1 && $w[0]['tag'] === '2027-03-24' && $w[0]['art'] === 'ruhe' && str_contains($w[0]['text'], 'nur 8:00 Std.'), 'Tausch: Ruhezeit der Übernehmenden nach dem späten Dienst');
check(Dienst::tauschWarnungen(['dienst' => $frueh2, 'datum' => '2027-03-25'], $anna) === [] && Dienst::pruefung('2027-03-22', [$anna, $ben]) === [], 'Tausch ohne Folgen: keine Warnung; der Plan selbst bleibt unberührt');

// ---- Schichten für alle oder nur für eine Person ----------------------------------------------------------------------------------
$eig = Dienst::schichtSpeichern(0, ['name' => 'Annas Vormittag', 'von' => '8', 'bis' => '12', 'mitarbeiter' => (string)$a]);
$spaetId = (int)Dienst::schichten()[0]['id'];
check((int)Dienst::schicht($eig)['mitarbeiter'] === $a && (int)Dienst::schichten()[0]['mitarbeiter'] === 0, 'Schicht nur für eine Person; in der Gesamtliste stehen die für alle zuerst');
check(array_column(Dienst::schichten($a), 'name') === ['Annas Vormittag', 'Spät'] && array_column(Dienst::schichten($b), 'name') === ['Spät'], 'Auswahl: zuerst die eigenen Schichten, dann die für alle; fremde fehlen');
check(fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'spät', 'von' => '9', 'bis' => '10', 'mitarbeiter' => (string)$a]), 'gibt es schon')
    && fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'Annas Vormittag', 'von' => '9', 'bis' => '10']), 'gibt es schon')
    && fehler(fn() => Dienst::schichtSpeichern(0, ['name' => 'X', 'von' => '9', 'bis' => '10', 'mitarbeiter' => '999']), 'Personalakte'), 'Namen eindeutig je Auswahl, unbekannte Person abgelehnt');
$eigB = Dienst::schichtSpeichern(0, ['name' => 'Annas Vormittag', 'von' => '9', 'bis' => '11', 'mitarbeiter' => (string)$b]);
check($eigB > 0 && count(Dienst::schichten($b)) === 2, 'gleicher Name bei einer anderen Person ist erlaubt');
$anna = Personal::mitarbeiter($a, '2027-09-06');
$ben = Personal::mitarbeiter($b, '2027-09-06');
check(fehler(fn() => Dienst::speichern(0, $ben, ['datum' => '2027-09-07', 'schicht' => (string)$eig]), 'andere Person'), 'fremde Schicht lässt sich nicht eintragen');
$m1 = Dienst::speichern(0, $anna, ['datum' => '2027-09-06', 'schicht' => (string)$eig]);
check((int)Dienst::dienst($m1)['von'] === 480 && (int)Dienst::dienst($m1)['schicht'] === $eig, 'eigene Schicht eingetragen');
check(Dienst::schichtSpeichern($eig, ['name' => 'Vormittag', 'von' => '8', 'bis' => '12', 'mitarbeiter' => '0']) === $eig && array_column(Dienst::schichten($b), 'name') === ['Annas Vormittag', 'Vormittag', 'Spät'], 'Schicht nachträglich für alle freigegeben');

// ---- Muster über mehrere Wochen (Wechsel) ------------------------------------------------------------------------------------------
$wechsel = Dienst::vorlageSpeichern('2027-09-06', 0, 'Wechsel');
Dienst::speichern(0, $ben, ['datum' => '2027-09-14', 'von' => '14', 'bis' => '18']);
check(fehler(fn() => Dienst::vorlageSpeichern('2027-09-13', $wechsel, '', 3), 'gibt es in dem Muster nicht') && fehler(fn() => Dienst::vorlageSpeichern('2027-09-13', $wechsel, '', 0), 'gibt es in dem Muster nicht'), 'Wochen nur der Reihe nach anhängen');
check(Dienst::vorlageSpeichern('2027-09-13', $wechsel, '', 2) === $wechsel && (int)Dienst::vorlage($wechsel)['wochen'] === 2 && (int)Dienst::vorlage($wechsel)['dienste'] === 2, 'zweite Woche angehängt');
check(Dienst::vorlageWoche(Dienst::vorlage($wechsel), '2027-10-04') === 1, 'noch nie angewendet: beginnt mit Woche 1');
check(fehler(fn() => Dienst::vorlageAnwenden('2027-10-04', $wechsel, 3), 'gibt es in dem Muster nicht') && fehler(fn() => Dienst::vorlageAnwenden('2027-10-04', $wechsel, 0, 0), '1 bis') && fehler(fn() => Dienst::vorlageAnwenden('2027-10-04', $wechsel, 0, 27), '1 bis'), 'Anwenden geprüft');
check(Dienst::vorlageAnwenden('2027-10-04', $wechsel, 0, 4) === 4, 'vier Wochen auf einmal eingetragen');
$da = fn(string $mo) => array_map('array_keys', Dienst::wochenDienste($mo));
check($da('2027-10-04') === [$a => ['2027-10-04']] && $da('2027-10-11') === [$b => ['2027-10-12']] && $da('2027-10-18') === [$a => ['2027-10-18']] && $da('2027-10-25') === [$b => ['2027-10-26']], 'die Wochen wechseln sich ab und beginnen wieder von vorn');
$v = Dienst::vorlage($wechsel);
check($v['beginn'] === '2027-10-04' && Dienst::vorlageWoche($v, '2027-11-01') === 1 && Dienst::vorlageWoche($v, '2027-11-08') === 2 && Dienst::vorlageWoche($v, '2027-09-27') === 2, 'welche Woche an der Reihe ist, ergibt sich aus dem bisherigen Lauf');
check(Dienst::vorlageAnwenden('2027-11-08', $wechsel) === 1 && $da('2027-11-08') === [$b => ['2027-11-09']], 'der Reihe nach: in die zweite Woche fällt Woche 2');
check(Dienst::vorlageAnwenden('2027-11-15', $wechsel, 2) === 1 && $da('2027-11-15') === [$b => ['2027-11-16']] && Dienst::vorlageWoche(Dienst::vorlage($wechsel), '2027-11-22') === 1, 'Lauf verschoben: bewusst mit Woche 2 begonnen, danach folgt Woche 1');
// Drei Wochen, die dritte ist frei
check(Dienst::vorlageSpeichern('2028-01-03', $wechsel, '', 3) === $wechsel && (int)Dienst::vorlage($wechsel)['wochen'] === 3 && (int)Dienst::vorlage($wechsel)['dienste'] === 2, 'eine freie Woche lässt sich anhängen');
check(Dienst::vorlageAnwenden('2028-02-07', $wechsel, 1, 6) === 4 && $da('2028-02-21') === [] && $da('2028-02-28') === [$a => ['2028-02-28']] && $da('2028-03-13') === [], 'Wechsel über drei Wochen mit freier Woche');
Dienst::vorlageKuerzen($wechsel);
Dienst::vorlageKuerzen($wechsel);
check((int)Dienst::vorlage($wechsel)['wochen'] === 1 && (int)Dienst::vorlage($wechsel)['dienste'] === 1 && fehler(fn() => Dienst::vorlageKuerzen($wechsel), 'nur eine Woche') && Dienst::vorlageWoche(Dienst::vorlage($wechsel), '2028-05-01') === 1, 'letzte Wochen entfernt');
check(Dienst::vorlageSpeichern('2027-09-13', $wechsel, '', 1) === $wechsel && fehler(fn() => Dienst::vorlageSpeichern('2028-01-03', $wechsel, '', 1), 'leer'), 'einzelne Woche ersetzt; ein Muster mit nur einer Woche darf nicht leer sein');
// ---- Pausen mit Uhrzeit und Arbeitsplatz je Block (05.12.2026) ---------------------------------------------------------------------
$jetzt('2027-04-05 09:00');   // Montag
$pl = array_keys(Dienst::plaetze());
check(count($pl) >= 2, 'Arbeitsplätze für die Blöcke vorhanden');
[$p1, $p2] = [(string)$pl[0], (string)$pl[1]];
$lang = Dienst::speichern(0, $anna, ['datum' => '2027-04-05', 'von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => $p1, 'w1um' => '13:00', 'w1platz' => $p2]);
$d = Dienst::amTag($a, '2027-04-05')[0];
check((int)$d['pause'] === 60 && $d['pausen'] === '720-780' && $d['plaetze'] === "780:$p2" && (int)$d['platz'] === (int)$p1 && Dienst::dauer($d) === 480, 'Pause mit Uhrzeit: Summe bleibt in „pause“, Wechsel nach der Pause');
check(Dienst::bloecke($d) === [['von' => 450, 'bis' => 720, 'platz' => (int)$p1], ['von' => 780, 'bis' => 990, 'platz' => (int)$p2]] && Dienst::pausenText($d) === '12:00–13:00' && Dienst::platzFolge($d) === [(int)$p1, (int)$p2], 'Blöcke um die Pause');
check(fehler(fn() => Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00']), 'Beginn und Ende der Pause')
    && fehler(fn() => Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '13:00', 'p1bis' => '12:00']), 'nach ihrem Beginn')
    && fehler(fn() => Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '7:30', 'p1bis' => '8:00']), 'innerhalb')
    && fehler(fn() => Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'p2von' => '13:00', 'p2bis' => '13:30']), 'Arbeitszeit liegen'), 'Pausen geprüft');
// Zwei Pausen (in beliebiger Reihenfolge eingetragen), dritter Block ohne Arbeitsplatz; gleiche Plätze überall ⇒ kein Wechsel gespeichert
Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '17:00', 'p1von' => '15:00', 'p1bis' => '15:15', 'p2von' => '12:00', 'p2bis' => '12:45', 'platz' => $p1, 'w1um' => '15:15', 'w1platz' => '0', 'pause' => '99']);
$d = Dienst::amTag($a, '2027-04-05')[0];
check($d['pausen'] === '720-765,900-915' && (int)$d['pause'] === 60 && $d['plaetze'] === '915:0' && array_column(Dienst::bloecke($d), 'platz') === [(int)$p1, (int)$p1, 0], 'zwei Pausen geordnet, dritter Block „ohne“');
Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => $p1, 'w1um' => '13:00', 'w1platz' => $p1]);
check(Dienst::amTag($a, '2027-04-05')[0]['plaetze'] === '', 'überall derselbe Platz: nichts je Block gespeichert');
Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'pause' => '30', 'platz' => $p1]);
$d = Dienst::amTag($a, '2027-04-05')[0];
check($d['pausen'] === '' && (int)$d['pause'] === 30 && count(Dienst::bloecke($d)) === 1 && Dienst::pausenText($d) === '30 Min.', 'Pause ohne Uhrzeit bleibt möglich');
// Schicht mit Pause und Platzwechsel: gilt beim Eintragen ohne eigene Angaben; eigene Angaben gehen vor
$ganz = Dienst::schichtSpeichern(0, ['name' => 'Ganztags', 'von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => $p1, 'w1um' => '13:00', 'w1platz' => $p2]);
$s = Dienst::schicht($ganz);
check($s['pausen'] === '720-780' && (int)$s['pause'] === 60 && $s['plaetze'] === "780:$p2" && Dienst::schichtNamen()[$ganz] === 'Ganztags', 'Schicht mit Pause und Plätzen');
$mitSchicht = Dienst::speichern(0, $ben, ['datum' => '2027-04-05', 'schicht' => (string)$ganz]);
$d = Dienst::amTag($b, '2027-04-05')[0];
check($d['pausen'] === '720-780' && $d['plaetze'] === "780:$p2" && (int)$d['schicht'] === $ganz, 'Dienst übernimmt Pause und Plätze der Schicht');
$eigen = Dienst::speichern(0, $ben, ['datum' => '2027-04-06', 'schicht' => (string)$ganz, 'platz' => $p2]);
$d = Dienst::amTag($b, '2027-04-06')[0];
check($d['pausen'] === '720-780' && $d['plaetze'] === '' && (int)$d['platz'] === (int)$p2, 'eigener Arbeitsplatz geht vor, die Pause der Schicht bleibt');
// Aufgaben bekommt je Block den Platz; ohne Wechsel eine Zeile für den ganzen Dienst
Dienst::speichern($lang, $anna, ['von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => '', 'w1um' => '13:00', 'w1platz' => $p2]);
Dienst::veroeffentlichen('2027-04-05', $erika);
$tage = json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage'];
check($tage['2027-04-05'] === ['anna' => [[780, 990, (int)$p2]], 'ben' => [[450, 720, (int)$p1], [780, 990, (int)$p2]]] && $tage['2027-04-06'] === ['ben' => [[450, 990, (int)$p2]]], 'dienstplan.json je Block');
// Musterwoche und Vorwoche tragen Pausen und Plätze mit
$vid = Dienst::vorlageSpeichern('2027-04-05', 0, 'Mit Pausen');
Dienst::vorlageAnwenden('2027-04-12', $vid);
$d = Dienst::amTag($b, '2027-04-12')[0];
check($d['pausen'] === '720-780' && $d['plaetze'] === "780:$p2", 'Musterwoche mit Pausen und Plätzen');
Dienst::vorwocheKopieren('2027-04-19');
$d = Dienst::amTag($a, '2027-04-19')[0];
check($d['pausen'] === '720-780' && $d['plaetze'] === "780:$p2" && (int)$d['platz'] === 0, 'Vorwoche kopieren mit Pausen und Plätzen');
// ---- Arbeitsplatz wechselt zu einer Uhrzeit, unabhängig von der Pause -------------------------------------------------------------
$wd = Dienst::speichern(0, $anna, ['datum' => '2027-04-26', 'von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => $p1, 'w2um' => '14:30', 'w2platz' => '', 'w1um' => '10:00', 'w1platz' => $p2]);
$d = Dienst::amTag($a, '2027-04-26')[0];
check($d['plaetze'] === "600:$p2,870:0" && (int)$d['platz'] === (int)$p1, 'Wechsel mit Uhrzeit gespeichert, nach Uhrzeit geordnet: ' . $d['plaetze']);
check(Dienst::bloecke($d) === [['von' => 450, 'bis' => 600, 'platz' => (int)$p1], ['von' => 600, 'bis' => 720, 'platz' => (int)$p2], ['von' => 780, 'bis' => 870, 'platz' => (int)$p2], ['von' => 870, 'bis' => 990, 'platz' => 0]], 'Blöcke: an Pause und Wechsel geteilt');
check(Dienst::wechselListe($d) === [[600, (int)$p2], [870, 0]] && Dienst::platzFolge($d) === [(int)$p1, (int)$p2, 0], 'Wechsel für das Formular');
check(PraxisherzPersonal\Speicher::plaetzeAusBloecken(['von' => 450, 'bis' => 990, 'pausen' => '720-780', 'plaetze' => '3,5']) === [3, '780:5']
    && PraxisherzPersonal\Speicher::plaetzeAusBloecken(['von' => 450, 'bis' => 1020, 'pausen' => '900-915,720-765', 'plaetze' => '3,3,0']) === [3, '915:0']
    && PraxisherzPersonal\Speicher::plaetzeAusBloecken(['von' => 450, 'bis' => 990, 'pausen' => '', 'plaetze' => '4']) === [4, ''], 'Umstellung der früheren Form „1,2“ (Datenbank 19): Wechsel am Ende der Pause');
// Die Umstellung läuft beim Öffnen einer Datenbank der Fassung 18 über alle drei Tabellen (Dienste, Schichten, Musterwochen).
Speicher::pdo()->prepare('UPDATE dienste SET platz = 3, pausen = ?, plaetze = ? WHERE id = ?')->execute(['', '3,5', $wd]);
Speicher::pdo()->exec('PRAGMA user_version = 18');
Speicher::zuruecksetzen();
$umgestellt = Speicher::pdo()->query('SELECT platz, plaetze FROM dienste WHERE id = ' . (int)$wd)->fetch();
check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === 23 && (int)$umgestellt['platz'] === 3 && $umgestellt['plaetze'] === '', 'Datenbank 19 stellt um (Dienst ohne Pause: ein Block, kein Wechsel)');
Speicher::pdo()->prepare('UPDATE dienste SET pausen = ?, plaetze = ? WHERE id = ?')->execute(['720-780', '3,5', $wd]);
Speicher::pdo()->exec('PRAGMA user_version = 18');
Speicher::zuruecksetzen();
check(Speicher::pdo()->query('SELECT plaetze FROM dienste WHERE id = ' . (int)$wd)->fetchColumn() === '780:5', 'Datenbank 19 stellt einen Dienst mit Pause um');
foreach ([['w1um' => '7:30', 'w1platz' => $p2], ['w1um' => '17:00', 'w1platz' => $p2], ['w1um' => '10:00', 'w1platz' => $p2, 'w2um' => '10:00', 'w2platz' => '']] as $falsch) {
    try { Dienst::speichern($wd, $anna, ['von' => '7:30', 'bis' => '16:30', 'platz' => $p1] + $falsch); check(false, 'falscher Wechsel angenommen'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Wechsel'), 'Meldung zum Wechsel'); }
}
Dienst::speichern($wd, $anna, ['von' => '7:30', 'bis' => '16:30', 'platz' => $p1, 'w1um' => '10:00', 'w1platz' => $p1]);
check(Dienst::amTag($a, '2027-04-26')[0]['plaetze'] === '', 'Wechsel zum selben Platz: nichts gespeichert');
$ws = Dienst::schichtSpeichern(0, ['name' => 'Wechsel', 'von' => '8:00', 'bis' => '12:00', 'platz' => $p1, 'w1um' => '10:00', 'w1platz' => $p2]);
Dienst::speichern(0, $anna, ['datum' => '2027-04-27', 'schicht' => (string)$ws]);
check(Dienst::amTag($a, '2027-04-27')[0]['plaetze'] === "600:$p2", 'Dienst übernimmt den Wechsel der Schicht');
// Farbe der Arbeitsplätze aus Aufgaben
file_put_contents("$dir/austausch/plaetze.json", json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Anmeldung', 'farbe' => 12], ['id' => 5, 'name' => 'Labor', 'farbe' => 99]]]));
Dienst::vergessen();
check(Dienst::farbKlasse(3) === 'pf-12' && Dienst::farbKlasse(5) === 'f2' && Dienst::farbKlasse(0) === 'f0', 'gewählte Farbe des Arbeitsplatzes, sonst die Stufe nach der Reihenfolge');
// Bereiche direkt aus der Basis: gelten vor den Arbeitsplätzen aus Aufgaben, bleiben für Hintergrunddienste gemerkt; vor der Übernahme durch die Basis noch nicht
Dienst::bereicheSetzen(['liste' => [['id' => 3, 'name' => 'Empfang', 'farbe' => 4], ['id' => 9, 'name' => 'Labor neu', 'farbe' => 0]], 'uebernommen' => false]);
check((Dienst::plaetze()[3] ?? '') === 'Anmeldung', 'Basis hat die Arbeitsplätze aus Aufgaben noch nicht übernommen: es bleibt bei ihnen');
Dienst::bereicheSetzen(['liste' => [['id' => 3, 'name' => 'Empfang', 'farbe' => 4], ['id' => 9, 'name' => 'Labor neu', 'farbe' => 0]], 'uebernommen' => true]);
Dienst::vergessen();
check(Dienst::plaetze() === [3 => 'Empfang', 9 => 'Labor neu'] && Dienst::farbKlasse(3) === 'pf-4' && Dienst::farbKlasse(9) === 'f2', 'Bereiche der Basis mit Farbe');
unlink("$dir/austausch/plaetze.json");
Dienst::bereicheSetzen(null);
Dienst::vergessen();
check(Dienst::plaetze() === [], 'ohne Basis-Liste und ohne Aufgaben: keine Arbeitsplätze');
Dienst::bereicheSetzen(['liste' => [['id' => 1, 'name' => 'Empfang', 'farbe' => 0]], 'uebernommen' => false]);
check(Dienst::plaetze() === [1 => 'Empfang'], 'ohne Modul Aufgaben gilt die Liste der Basis sofort');

// Musterwoche und Vorwoche lassen Schließtage frei und sagen das
$heuteMo = Zeiten::montag(Zeiten::plus(Zeiten::heute(), 21));
Speicher::pdo()->prepare('DELETE FROM dienste WHERE datum >= ?')->execute([$heuteMo]);
Speicher::pdo()->prepare('DELETE FROM abwesenheiten WHERE bis >= ?')->execute([$heuteMo]);
Speicher::pdo()->prepare('DELETE FROM praxistage WHERE datum >= ?')->execute([$heuteMo]);
foreach ([0, 1, 2] as $i) Dienst::speichern(0, $anna, ['datum' => Zeiten::plus($heuteMo, $i), 'von' => '8:00', 'bis' => '12:00', 'platz' => '1']);
$ein = Speicher::pdo()->prepare('INSERT INTO praxistage (datum, art, name) VALUES (?, ?, ?)');
$ein->execute([Zeiten::plus($heuteMo, 8), 'zu', 'Praxisurlaub']);
$ein->execute([Zeiten::plus($heuteMo, 9), 'feiertag', 'Testfeiertag']);
Urlaub::vergessen();
$n = Dienst::vorwocheKopieren(Zeiten::plus($heuteMo, 7));
$t = Dienst::uebernommenText($n);
check($n === 1 && str_starts_with($t, '1 Dienst übernommen. Ausgelassen, weil die Praxis geschlossen ist: ') && substr_count($t, '.') >= 5 && Dienst::geschlossen(Zeiten::plus($heuteMo, 8)) === 'Praxis geschlossen' && Dienst::geschlossen(Zeiten::plus($heuteMo, 9)) === 'Testfeiertag', 'Schließtag und Feiertag bleiben frei: ' . $t);
check(Dienst::uebernommenText(0) === 'Nichts übernommen: Es gibt keine passenden Dienste, oder die Tage sind schon belegt, vergangen oder mit Abwesenheit.', 'Meldung ohne Schließtage');

// Abwesenheit: weggefallene Dienste stehen in der Meldung und kommen beim Zurücknehmen wieder
$wer = ['login' => 'erika', 'name' => 'Dr. Erika Beispiel'];
$bis = Zeiten::plus($heuteMo, 2);
check(count(Dienst::betroffen($a, $heuteMo, $bis)) === 3 && str_contains(Dienst::kurzListe(Dienst::betroffen($a, $heuteMo, $heuteMo)), 'Empfang'), 'betroffene Dienste vorher bekannt');
$krank = Urlaub::beantragen($anna, ['art' => 'krank', 'von' => $heuteMo, 'bis' => $bis], $wer, true);
check(Dienst::abwesenheit($a, $heuteMo, $bis, $krank) === 3 && Dienst::betroffen($a, $heuteMo, $bis) === [] && count(Dienst::weggefallen($krank)['dienste']) === 3, 'krank: drei Dienste weg und gemerkt');
check(Urlaub::zuruecknehmen($krank, $wer) === 3 && Urlaub::eintrag($krank) === null && count(Dienst::betroffen($a, $heuteMo, $bis)) === 3 && Dienst::weggefallen($krank) === null, 'zurückgenommen: Eintrag gestrichen, Dienste wieder da');
Speicher::pdo()->prepare("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, halb, status, notiz, login, name, zeit) VALUES (?, 'fortbildung', ?, ?, '', 'beantragt', '', 'anna', 'Anna Muster', ?)")->execute([$a, $heuteMo, $heuteMo, time()]);
$antrag = (int)Speicher::pdo()->lastInsertId();
Urlaub::entscheiden($antrag, true, '', $wer);
check(Dienst::abwesenheit($a, $heuteMo, $heuteMo, $antrag, true) === 1 && Urlaub::zuruecknehmen($antrag, $wer) === 1 && Urlaub::eintrag($antrag)['status'] === 'beantragt', 'Genehmigung zurückgenommen: Antrag wieder offen');
try { Urlaub::zuruecknehmen($antrag, $wer); check(false, 'zweimal zurückgenommen'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'nicht mehr'), 'zweites Zurücknehmen abgelehnt'); }
// Tauschangebot am weggefallenen Dienst: kommt mit ihm zurück, unter derselben Kennung
$d1 = (int)Dienst::betroffen($a, $heuteMo, $heuteMo)[0]['id'];
Speicher::pdo()->prepare("INSERT INTO tausch (dienst, von, von_name, an, an_name, notiz, status, zeit) VALUES (?, ?, 'Anna Muster', 77, 'Ben Muster', 'Zahnarzt', 'angenommen', ?)")->execute([$d1, $a, time()]);
$t1 = (int)Speicher::pdo()->lastInsertId();
$k2 = Urlaub::beantragen($anna, ['art' => 'krank', 'von' => $heuteMo, 'bis' => $heuteMo], $wer, true);
Dienst::abwesenheit($a, $heuteMo, $heuteMo, $k2);
check(Dienst::tauschZu($d1) === null && Dienst::dienst($d1) === null, 'mit dem Dienst ist auch das Angebot weg');
Urlaub::zuruecknehmen($k2, $wer);
check((int)(Dienst::tauschZu($d1)['id'] ?? 0) === $t1 && Dienst::tauschZu($d1)['status'] === 'angenommen' && Dienst::tauschZu($d1)['an_name'] === 'Ben Muster', 'Tauschangebot wieder da');

// Praxisurlaub aus den Öffnungszeiten: Dienste gemerkt, Hinweis für die Leitung, Rückkehr mit der Schließung
Speicher::pdo()->prepare('DELETE FROM abwesenheiten WHERE bis >= ?')->execute([$heuteMo]);
Speicher::pdo()->prepare('DELETE FROM praxistage WHERE datum >= ?')->execute([$heuteMo]);
Speicher::pdo()->prepare('DELETE FROM dienste WHERE datum > ?')->execute([$bis]);
Urlaub::vergessen();
$vorher = array_column(Dienst::betroffen($a, $heuteMo, $bis), 'id');
$schl = static fn(array $e): array => ['format' => 1, 'ereignisse' => $e];
$pu = ['id' => 'aaaaaaaaaaaaaaaa', 'art' => 'urlaub', 'titel' => '', 'von' => $heuteMo, 'bis' => $bis, 'stunden' => [], 'personal' => true];
Urlaub::abgleich($schl([$pu]));
check(count($vorher) === 3 && count(Dienst::betroffen($a, $heuteMo, $bis)) === 1 && Dienst::praxisurlaubHinweis() === ['n' => 2, 'tag' => $heuteMo], 'Praxisurlaub: Mo und Di weg (Mi ist kein Arbeitstag), Leitung erfährt es: ' . json_encode(Dienst::praxisurlaubHinweis()));
Urlaub::vergessen();
Urlaub::abgleich($schl([['bis' => $heuteMo] + $pu]));
check(count(Dienst::betroffen($a, $heuteMo, $bis)) === 2 && Dienst::praxisurlaubHinweis()['n'] === 1, 'Schließung gekürzt: Dienstag wieder da');
Urlaub::vergessen();
Urlaub::abgleich($schl([]));
check(array_column(Dienst::betroffen($a, $heuteMo, $bis), 'id') === $vorher && Dienst::praxisurlaubHinweis() === null, 'Schließung gelöscht: alle Dienste zurück, kein Hinweis mehr');
echo "personal: Dienstplan in Ordnung\n";
