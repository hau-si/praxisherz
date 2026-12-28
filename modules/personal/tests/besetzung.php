<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: besetzung.json für das Modul Kalender (unterbesetzte Tage, wer fehlt – nie ein Grund oder Name). Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Besetzungsplan, Dienst, Personal, Speicher, Urlaub, Zeiten};

Speicher::$data = "$dir/daten";
$ordner = "$dir/kalender_personal";
$datei = "$ordner/besetzung.json";
Besetzungsplan::$ordner = $ordner;
foreach ([[Urlaub::class, 'austauschDokumente'], [Urlaub::class, 'austauschTelefon'], [Urlaub::class, 'austauschQm'], [Dienst::class, 'austausch'], [PraxisherzPersonal\Kalender::class, 'ordner']] as [$kl, $f]) $kl::$$f = "$dir/gibt-es-nicht";
$leitung = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$logins = ['mustermann', 'anna', 'ben', '123'];
$jetzt = static function (string $wann): void { Zeiten::$jetzt = (int)strtotime($wann); };
$lesen = static fn(): array => (array)json_decode((string)file_get_contents($GLOBALS['datei']), true);
$jetzt('2027-01-04 09:00');   // Montag

$neu = static function (string $vor, string $nach, string $art, string $login, array $wt) use ($leitung, $logins): array {
    $id = Personal::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'art' => $art, 'login' => $login, 'eintritt' => '2020-01-01'], $logins, $leitung);
    Personal::vertragSpeichern($id, 0, ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => (string)count($wt), 'wt' => $wt, 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '4000', 'sonder' => 'keine'], $leitung);
    return Personal::mitarbeiter($id, '2027-01-04');
};
$max = $neu('Max', 'Mustermann', 'arzt', 'mustermann', ['1', '2', '3', '4', '5']);
$anna = $neu('Anna', 'Muster', 'mfa', 'anna', ['1', '2', '3', '4', '5']);
$ohne = $neu('Olga', 'Ohnekonto', 'mfa', '', ['1', '2', '3', '4', '5']);
$frei = static fn(array $m, string $art, string $von, string $bis = '', string $halb = '', bool $genehmigt = true): int => Urlaub::beantragen($m, ['art' => $art, 'von' => $von, 'bis' => $bis ?: $von, 'halb' => $halb], $genehmigt ? $leitung : ['login' => (string)$m['login'], 'name' => 'x'], $genehmigt);

// ---- Ohne Kalender (oder ein Kalender, der den Ordner noch nicht anmeldet) -----------------------------------------------------
$krank = $frei($max, 'krank', '2027-01-12');
$halb = $frei($max, 'urlaub', '2027-01-13', '', 'nm');
Urlaub::mindestSpeichern(['urlaub_mindest' => '3']);
Besetzungsplan::melden();
Besetzungsplan::nachziehen();
check(!Besetzungsplan::da() && !file_exists($ordner), 'ohne Austauschordner wird nichts geschrieben und nichts angelegt');

// ---- Format: Byte für Byte wie die Beispieldatei, nach der sich der Kalender richtet --------------------------------------------
mkdir($ordner);
Besetzungsplan::nachziehen();
$roh = (string)file_get_contents($datei);
check($roh === trim((string)file_get_contents(__DIR__ . '/besetzung-beispiel.json')), 'gleich nach Einrichten des Kalenders gemeldet, genau wie besetzung-beispiel.json: ' . $roh);
check((fileperms($datei) & 0777) === 0660 && !is_file("$datei.neu"), 'lesbar für den Kalender, keine halbe Datei');
foreach (['krank', 'urlaub', 'arzt', 'Max', 'Muster', 'Ohnekonto', 'Beispiel'] as $wort) check(!str_contains(str_replace('mustermann', '', $roh), $wort), "„{$wort}“ darf nicht in der Datei stehen");
$inode = fileinode($datei);
Besetzungsplan::melden();
Besetzungsplan::nachziehen();
clearstatcache();
check(fileinode($datei) === $inode, 'ohne Änderung nicht neu geschrieben');

// ---- Wer fehlt -------------------------------------------------------------------------------------------------------------------
Urlaub::loeschen($krank, $leitung);
check($lesen()['weg'] === ['mustermann' => ['2027-01-13' => 'nm']] && $lesen()['knapp'] === [], 'gestrichen: sofort nicht mehr gemeldet; ein halber Tag macht den Tag nicht unterbesetzt');
$k2 = $frei($max, 'krank', '2027-01-13');
check($lesen()['weg'] === ['mustermann' => ['2027-01-13' => 'ganz']] && $lesen()['knapp'] === ['2027-01-13'], 'krank über einem halben Urlaubstag: ganzer Tag');
Urlaub::loeschen($k2, $leitung);
check($lesen()['weg']['mustermann'] === ['2027-01-13' => 'nm'], 'danach wieder der halbe Tag');
Urlaub::loeschen($halb, $leitung);
check(str_contains((string)file_get_contents($datei), '"knapp":[],"weg":{}}'), 'niemand fehlt: leere Liste und leeres Objekt');
$antrag = $frei($anna, 'urlaub', '2027-01-19', '2027-01-20', '', false);
check($lesen()['weg'] === [] && $lesen()['knapp'] === [], 'ein offener Antrag nimmt noch keine Termine weg');
Urlaub::entscheiden($antrag, true, '', $leitung);
check($lesen()['weg'] === ['anna' => ['2027-01-19' => 'ganz', '2027-01-20' => 'ganz']] && $lesen()['knapp'] === ['2027-01-19', '2027-01-20'], 'nach der Genehmigung gemeldet');
Urlaub::loeschen($antrag, $leitung);
$antrag = $frei($anna, 'urlaub', '2027-01-19', '', '', false);
Urlaub::entscheiden($antrag, false, '', $leitung);
check($lesen()['weg'] === [], 'abgelehnt: nichts gemeldet');
$o = $frei($ohne, 'krank', '2027-01-21');
check($lesen()['weg'] === [] && $lesen()['knapp'] === ['2027-01-21'], 'ohne Konto: zählt für die Besetzung, steht aber nicht in „weg“');
Urlaub::loeschen($o, $leitung);
$lang = $frei($max, 'elternzeit', '2026-12-01', '2027-11-30');
$w = $lesen()['weg']['mustermann'];
check(count($w) === 331 && array_key_first($w) === '2027-01-04' && array_key_last($w) === '2027-11-30' && array_unique(array_values($w)) === ['ganz'], 'lange Abwesenheit ab heute bis zu ihrem Ende');
check(max($lesen()['knapp']) === '2027-04-06', 'unterbesetzte Tage nur 92 Tage voraus');
check(!in_array('2027-01-09', $lesen()['knapp'], true) && in_array('2027-01-08', $lesen()['knapp'], true), 'am Wochenende arbeitet niemand: nicht unterbesetzt');
Urlaub::loeschen($lang, $leitung);
// Mehr verlangt, als überhaupt arbeiten: erst gemeldet, wenn jemand fehlt
Urlaub::mindestSpeichern(['urlaub_mindest' => '4']);
Besetzungsplan::melden();
check($lesen()['knapp'] === [], 'nach Vertrag immer zu wenige: kein Dauerzustand „unterbesetzt“');
$eins = $frei($anna, 'urlaub', '2027-01-19');
check($lesen()['knapp'] === ['2027-01-19'], 'fehlt zusätzlich jemand: gemeldet');
Urlaub::loeschen($eins, $leitung);
Urlaub::mindestSpeichern(['urlaub_mindest' => '3']);
Besetzungsplan::melden();

// ---- Mindestbesetzung, Schließtage, Verträge ---------------------------------------------------------------------------------------
$k3 = $frei($anna, 'krank', '2027-01-25', '2027-01-29');
$woche = ['2027-01-25', '2027-01-26', '2027-01-27', '2027-01-28', '2027-01-29'];
check($lesen()['knapp'] === $woche, 'jeder Tag der Woche gemeldet');
Urlaub::mindestSpeichern(['urlaub_mindest' => '0']);
check($lesen()['mindest'] === false && $lesen()['knapp'] === [] && count($lesen()['weg']['anna']) === 5, 'ohne Mindestbesetzung nie unterbesetzt; wer fehlt, steht weiter da');
Urlaub::mindestSpeichern(['urlaub_mindest_mfa' => '2']);
check($lesen()['mindest'] === true && $lesen()['knapp'] === $woche, 'Mindestbesetzung je Berufsgruppe');
Urlaub::abgleich(['format' => 1, 'feiertage' => ['von' => '2027-01-01', 'bis' => '2027-12-31', 'tage' => [['datum' => '2027-01-26', 'name' => 'Feiertag X']]], 'ereignisse' => [
    ['id' => str_repeat('a', 16), 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-01-28', 'bis' => '2027-02-05', 'stunden' => [], 'personal' => true],
    ['id' => 'z2', 'art' => 'fortbildung', 'titel' => 'Nachmittag zu', 'von' => '2027-01-25', 'bis' => '2027-01-25', 'stunden' => ['14:00-17:30']]]]);
check($lesen()['knapp'] === ['2027-01-25', '2027-01-27'], 'Feiertag und ganztägig geschlossen fallen heraus, stundenweise geschlossen nicht: ' . json_encode($lesen()['knapp']));
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM abwesenheiten WHERE praxis <> ''")->fetchColumn() > 0 && array_keys($lesen()['weg']) === ['anna'] && !isset($lesen()['weg']['anna']['2027-02-01']), 'Praxisurlaub steht nicht in „weg“');
$arztweg = [$frei($max, 'krank', '2027-01-11'), $frei($max, 'krank', '2027-01-15')];
check($lesen()['knapp'] === ['2027-01-25', '2027-01-27'], 'der Arzt fehlt, genug MFA da: nicht unterbesetzt');
Personal::vertragSpeichern((int)$ohne['id'], 0, ['ab' => '2027-01-01', 'stunden' => '8', 'tage' => '1', 'wt' => ['5'], 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '900', 'sonder' => 'keine'], $leitung);
check(in_array('2027-01-11', $lesen()['knapp'], true) && !in_array('2027-01-15', $lesen()['knapp'], true), 'geänderte Arbeitstage gelten sofort');
Personal::vertragLoeschen((int)Personal::vertrag((int)$ohne['id'], '2027-01-04')['id'], $leitung);
check($lesen()['knapp'] === ['2027-01-25', '2027-01-27'], 'Vertragsstand gelöscht: wie vorher');
foreach ($arztweg as $x) Urlaub::loeschen($x, $leitung);
$d = ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => '123', 'eintritt' => '2020-01-01'];
Personal::speichern((int)$anna['id'], $d, $logins, $leitung);
check(array_keys($lesen()['weg']) === [123] && str_contains((string)file_get_contents($datei), '"weg":{"123":{'), 'anderes Konto: neuer Anmeldename, auch aus Ziffern als Objekt');
Personal::speichern((int)$anna['id'], ['login' => 'anna', 'austritt' => '2027-01-03'] + $d, $logins, $leitung);
check($lesen()['weg'] === [] && $lesen()['knapp'] === [], 'ausgetreten: fehlt nicht mehr; zu wenige auf Dauer sind kein Ausfall');
$x = $frei($max, 'krank', '2027-01-12');
check($lesen()['knapp'] === ['2027-01-12'], 'ausgetreten: zählt nicht mehr als anwesend, sobald jemand fehlt');
Urlaub::loeschen($x, $leitung);
Personal::speichern((int)$anna['id'], ['login' => 'anna'] + $d, $logins, $leitung);

// ---- Dienstplan, Sperre, Rückgängig ----------------------------------------------------------------------------------------------
unlink($datei);
Dienst::melden();
check(is_file($datei), 'auch eine Änderung am Dienstplan meldet');
$vorher = (string)file_get_contents($datei);
try {
    Speicher::gesperrt(function () use ($anna, $vorher, $datei): void {
        Speicher::pdo()->exec("UPDATE abwesenheiten SET bis = '2027-01-25' WHERE art = 'krank'");
        Besetzungsplan::melden();
        check((string)file_get_contents($datei) === $vorher, 'mitten in einer Änderung wird nichts gemeldet');
        throw new RuntimeException('Abbruch');
    });
} catch (RuntimeException) { }
check((string)file_get_contents($datei) === $vorher, 'abgebrochene Änderung wird nie gemeldet');
Speicher::gesperrt(function (): void { Speicher::pdo()->exec("UPDATE abwesenheiten SET bis = '2027-01-25' WHERE art = 'krank'"); Besetzungsplan::melden(); });
check($lesen()['weg'] === ['anna' => ['2027-01-25' => 'ganz']], 'nach dem Speichern gemeldet');
rename($ordner, "$ordner-weg");
file_put_contents($ordner, 'kein Ordner');
$u = $frei($max, 'urlaub', '2027-03-01');
check($u > 0, 'ein kaputter Austausch verhindert nie das Eintragen');
unlink($ordner);
rename("$ordner-weg", $ordner);
Besetzungsplan::melden();
check($lesen()['weg']['mustermann'] === ['2027-03-01' => 'ganz'], 'danach wieder gemeldet');

// ---- Nachtlauf und Seiten (eigener Prozess, open_basedir) --------------------------------------------------------------------------
$sek = static fn(string $wann): string => (string)strtotime($wann);
$nacht = static function (string $wann) use ($dir, $ordner, $sek): int {
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', dirname(__DIR__) . '/lib/haken.php', 'erinnern'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PATH' => '/usr/bin:/bin', 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PERSONAL_JETZT' => $sek($wann), 'PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $ordner,
            'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_PERSONAL_SCHLUESSEL' => "$dir/schluessel"]);
    $aus = stream_get_contents($r[1]) . stream_get_contents($r[2]);
    check(!str_contains($aus, 'mustermann') && !str_contains($aus, 'Muster'), 'nichts davon im Protokoll');
    return proc_close($p);
};
check($nacht('2027-01-05 06:30') === 0 && $lesen()['von'] === '2027-01-05' && $lesen()['bis'] === '2028-02-09', 'der Nachtlauf rückt den Zeitraum weiter');
$umgebung = ['PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $ordner];
$jetzt = (int)$sek('2027-01-06 00:10');   // neuer Tag, noch kein Nachtlauf
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, '#CODE=200') && $lesen()['von'] === '2027-01-06', 'neuer Tag: die erste geöffnete Seite meldet');
check(str_contains($o, 'Im Kalender gelten Tage mit weniger Personen als „unterbesetzt“'), 'Einstellungen nennen die Folge im Kalender');
$jetzt = (int)$sek('2027-01-06 07:30');
check(str_contains(aufruf($dir, '/personal/urlaub', 'erika', '', 'admin', $post(['aktion' => 'urlaub-antrag', 'ma' => (string)$max['id'], 'art' => 'krank', 'von' => '2027-01-06', 'bis' => '2027-01-07'])), '#CODE='), 'Krankmeldung eingetragen');
check(($lesen()['weg']['mustermann'] ?? []) === ['2027-01-06' => 'ganz', '2027-01-07' => 'ganz', '2027-03-01' => 'ganz'], 'der Kalender weiß sofort, dass heute jemand ganztägig ausfällt: ' . json_encode($lesen()['weg']));
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-mindest', 'urlaub_mindest' => '0', 'urlaub_mindest_mfa' => '0', 'urlaub_mindest_azubi' => '0', 'urlaub_mindest_arzt' => '0', 'urlaub_mindest_sonst' => '0']));
check($lesen()['mindest'] === false && $lesen()['knapp'] === [], 'Mindestbesetzung über die Seite ausgeschaltet');
$umgebung = [];
check(!str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'unterbesetzt“'), 'ohne Kalender kein Wort davon');

// ---- Abbruch zwischen Speichern und Melden, Schreiben scheitert, Modul entfernt --------------------------------------------------------
$umgebung = ['PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $ordner];
$start = $jetzt;
Speicher::pdo()->prepare("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, halb, status, notiz, login, name, zeit) VALUES (?, 'krank', '2027-01-08', '2027-01-08', '', 'genehmigt', '', '', '', 0)")->execute([(int)$max['id']]);   // gespeichert, nie gemeldet
$jetzt = $start + 540;
aufruf($dir, '/personal/hinweise', 'erika', '', 'admin');
check(!isset($lesen()['weg']['mustermann']['2027-01-08']), 'nicht bei jeder Seite neu gerechnet');
$jetzt = $start + 600;
aufruf($dir, '/personal/hinweise', 'erika', '', 'admin');
check(($lesen()['weg']['mustermann']['2027-01-08'] ?? '') === 'ganz', 'nach einem Abbruch holt spätestens die nächste Abfrage nach zehn Minuten die Meldung nach');
file_put_contents($datei, substr((string)file_get_contents($datei), 0, 90));
$jetzt = $start + 1200;
aufruf($dir, '/personal/hinweise', 'erika', '', 'admin');
check(($lesen()['weg']['mustermann']['2027-01-08'] ?? '') === 'ganz', 'eine abgeschnittene Datei wird ersetzt');
unlink($datei);
mkdir($datei);   // Schreiben scheitert dauerhaft
Zeiten::$jetzt = $start + 2000;
Besetzungsplan::nachziehen();
$sperre = Speicher::$data . '/besetzung.lock';
clearstatcache();
check(is_dir($datei) && filemtime($sperre) === $start + 2000, 'Schreiben scheitert: kein Fehler nach außen');
Zeiten::$jetzt = $start + 2059;
Besetzungsplan::nachziehen();
clearstatcache();
check(filemtime($sperre) === $start + 2000, 'dann nicht bei jeder Seite ein neuer Versuch');
rmdir($datei);
Zeiten::$jetzt = $start + 2060;
Besetzungsplan::nachziehen();
check(isset($lesen()['weg']['mustermann']['2027-01-08']), 'nach einer Minute wieder gemeldet');
$entfernen = static fn(string $o): int => proc_close(proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', dirname(__DIR__) . '/lib/haken.php', 'remove'], [], $r, null, ['PATH' => '/usr/bin:/bin', 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $o]));
check($entfernen($ordner) === 0 && !file_exists($datei) && is_file("$dir/daten/personal.db"), 'Modul entfernt: Der Kalender rechnet nicht mit altem Stand weiter, die eigenen Daten bleiben');
check($entfernen("$dir/gibt-es-nicht") === 0, 'Entfernen ohne Kalender');
Besetzungsplan::melden();
$umgebung = [];
$jetzt = $start;

// ---- Gleichzeitig: Am Ende steht immer der neueste Stand -----------------------------------------------------------------------------
$kinder = [];
$code = 'require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; PraxisherzPersonal\Urlaub::beantragen(PraxisherzPersonal\Personal::mitarbeiter((int)$argv[1]), ["art" => "krank", "von" => $argv[2], "bis" => $argv[2]], ["login" => "erika", "name" => "x"], true);';
for ($i = 1; $i <= 8; $i++) $kinder[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', $code, '--', (string)$ohne['id'], "2027-02-1$i"], [1 => ['file', '/dev/null', 'w']], $r, null,
    ['PATH' => '/usr/bin:/bin', 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PERSONAL_JETZT' => (string)$jetzt, 'PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $ordner]);
foreach ($kinder as $i => $p) check(proc_close($p) === 0, 'Eintrag ' . ($i + 1) . ' gespeichert');
Zeiten::$jetzt = $jetzt;
$stand = (string)file_get_contents($datei);
Besetzungsplan::melden();
check((string)file_get_contents($datei) === $stand, 'acht Einträge zugleich: die Datei entspricht dem letzten Stand');
echo "personal: Besetzungsplan für den Kalender in Ordnung\n";
