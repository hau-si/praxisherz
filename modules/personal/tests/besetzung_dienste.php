<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: dienste.json für das Modul Kalender (wie viele Personen wann an welchem Arbeitsplatz) und der Standarddienstplan. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Besetzungsplan, Dienst, Luecken, Personal, Speicher, Umplanen, Urlaub, Zeiten};

Speicher::$data = "$dir/daten";
$ordner = "$dir/kalender_personal";
$datei = "$ordner/dienste.json";
Besetzungsplan::$ordner = $ordner;
foreach ([[Urlaub::class, 'austauschDokumente'], [Urlaub::class, 'austauschTelefon'], [Urlaub::class, 'austauschQm'], [Dienst::class, 'austausch'], [PraxisherzPersonal\Kalender::class, 'ordner']] as [$kl, $f]) $kl::$$f = "$dir/gibt-es-nicht";
$leitung = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
Zeiten::$jetzt = (int)strtotime('2027-01-04 09:00');   // Montag
$fehler = static function (callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; };
$lesen = static fn(): array => (array)json_decode((string)file_get_contents($GLOBALS['datei']), true);
/** Abschnitte je Arbeitsplatz an einem Tag; null = niemand eingeteilt */
$am = static function (string $tag) use ($lesen): ?array { $d = $lesen(); return isset($d['tage'][$tag]) ? $d['muster'][$d['tage'][$tag]] : null; };
$gemeldet = static function (string $was) use ($datei): void { check(is_file($datei), "$was meldet an den Kalender"); unlink($datei); };

const LABOR = 3;
const EMPFANG = 5;
$bereiche = static fn(array $l): array => ['uebernommen' => true, 'liste' => array_map(static fn($id, $n) => ['id' => $id, 'name' => $n, 'farbe' => 0], array_keys($l), $l)];
Dienst::bereicheSetzen($bereiche([LABOR => 'Labor', EMPFANG => 'Empfang']));
$neu = static function (string $vor, string $nach, string $login = '', array $mehr = []) use ($leitung): array {
    $id = Personal::speichern(0, $mehr + ['vorname' => $vor, 'nachname' => $nach, 'art' => 'mfa', 'login' => $login, 'eintritt' => '2020-01-01'], ['anna', 'ben'], $leitung);
    Personal::vertragSpeichern($id, 0, ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => '5', 'wt' => ['1', '2', '3', '4', '5'], 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '3000', 'sonder' => 'keine'], $leitung);
    return Personal::mitarbeiter($id, '2027-01-04');
};
$anna = $neu('Anna', 'Muster', 'anna');
$ben = $neu('Ben', 'Beispiel', 'ben');
$olga = $neu('Olga', 'Ohnekonto');
$dienst = static fn(array $m, string $tag, string $von, string $bis, int $platz, array $mehr = []): int => Dienst::speichern(0, $m, $mehr + ['datum' => $tag, 'von' => $von, 'bis' => $bis, 'platz' => $platz > 0 ? (string)$platz : '']);
$frei = static fn(array $m, string $art, string $von, string $bis = '', string $halb = '', bool $ja = true): int => Urlaub::beantragen($m, ['art' => $art, 'von' => $von, 'bis' => $bis ?: $von, 'halb' => $halb], $ja ? $leitung : ['login' => (string)$m['login'], 'name' => 'x'], $ja);

// ---- Musterwochen aus zwei Entwurfswochen im Februar: Woche 1 Mo und Mi, Woche 2 nur Di ------------------------------------------------
$weg = [$dienst($anna, '2027-02-01', '8:00', '12:00', LABOR), $dienst($ben, '2027-02-01', '8:00', '10:00', LABOR), $dienst($olga, '2027-02-03', '8:00', '14:00', LABOR)];
$muster = Dienst::vorlageSpeichern('2027-02-01', 0, 'Normal');
$weg[] = $dienst($anna, '2027-02-09', '8:00', '12:00', LABOR);
Dienst::vorlageSpeichern('2027-02-08', $muster, '', 2);
$eine = Dienst::vorlageSpeichern('2027-02-01', 0, 'Eine Woche');
foreach ($weg as $x) Dienst::loeschen($x);

// ---- Diese Woche veröffentlicht: Pausen, Wechsel, ohne Platz, dieselbe Person zweimal ----------------------------------------------------
$dienst($anna, '2027-01-04', '8:00', '16:30', LABOR, ['p1von' => '12:00', 'p1bis' => '13:00', 'w1um' => '15:00', 'w1platz' => (string)EMPFANG]);
$dienst($ben, '2027-01-04', '8:00', '10:00', LABOR);
$dienst($olga, '2027-01-04', '9:00', '15:00', LABOR, ['pause' => '30']);
$dienst($ben, '2027-01-05', '8:00', '12:00', 0);
$frei($olga, 'krank', '2027-01-13');
Besetzungsplan::melden();
check(!file_exists($ordner), 'ohne Kalender wird nichts angelegt');
mkdir($ordner);
Besetzungsplan::melden();
check($lesen()['standard'] === false && str_contains((string)file_get_contents($datei), '"standard":false,"wochen":{},"muster":[],"tage":{}}'), 'ein Entwurf ohne Standard: nichts gemeldet, der Kalender sperrt nichts');
Dienst::veroeffentlichen('2027-01-04', $leitung);
check($lesen()['wochen'] === ['2027-01-04' => 'plan'] && $lesen()['standard'] === false, 'ohne Standard nur die veröffentlichte Woche');
check($am('2027-01-04') === [LABOR => [[480, 540, 2], [540, 600, 3], [600, 720, 2], [720, 780, 1], [780, 900, 2]], EMPFANG => [[900, 990, 1]]], 'Pause mit Uhrzeit und Wechsel zählen, eine Pause nur in Minuten nicht, ohne Konto zählt mit: ' . json_encode($am('2027-01-04')));
check($am('2027-01-05') === null, 'ohne Arbeitsplatz: niemand gezählt, der Tag fehlt');

// ---- Standard wählen ---------------------------------------------------------------------------------------------------------------------
check(Dienst::standard() === null && $fehler(fn() => Dienst::standardSetzen(999), 'nicht mehr') && $fehler(fn() => Dienst::standardSetzen($muster), 'welche Woche') && $fehler(fn() => Dienst::standardSetzen($muster, 3), 'welche Woche') && Dienst::standard() === null, 'unbekanntes Muster und fehlende Woche abgelehnt');
Dienst::standardSetzen($muster, 2);
check((int)Dienst::standard()['id'] === $muster && Dienst::standard()['beginn'] === '2026-12-28', 'laufende Woche ist Woche 2');
$d = $lesen();
check($d['standard'] === true && count($d['wochen']) === 58 && $d['wochen']['2027-01-04'] === 'plan' && $d['wochen']['2027-01-11'] === 'standard' && array_key_last($d['wochen']) === '2028-02-07', 'veröffentlichte Woche geht vor, sonst gilt überall der Standard');
check($am('2027-01-11') === [LABOR => [[480, 600, 2], [600, 720, 1]]] && $am('2027-01-13') === null && $am('2027-01-20') === null && $am('2027-01-27') === [LABOR => [[480, 840, 1]]], 'Woche 1 mit Abwesenheit; ein Tag ohne Personen fehlt');
check($am('2027-01-19') === [LABOR => [[480, 720, 1]]] && $am('2027-01-18') === null, 'danach Woche 2');
check($am('2027-12-27') !== null && $am('2028-01-04') !== null && $am('2028-01-10') !== null && $am('2028-01-03') === null, 'der Wechsel läuft über den Jahreswechsel weiter');
check($d['von'] === '2027-01-04' && $d['bis'] === '2028-02-08' && $am('2028-02-08') === null && max(array_keys($d['tage'])) === '2028-02-07', 'nichts nach dem letzten gemeldeten Tag');
$roh = (string)file_get_contents($datei);
check($roh === trim((string)file_get_contents(__DIR__ . '/dienste-beispiel.json')), 'genau wie dienste-beispiel.json, nach der sich der Kalender richtet: ' . $roh);
check((fileperms($datei) & 0777) === 0660 && glob("$ordner/*.neu") === [], 'lesbar für den Kalender, keine halbe Datei');
foreach (['anna', 'ben', 'olga', 'muster"', 'Beispiel', 'krank', 'Labor', 'Empfang', 'Normal'] as $wort) check(!str_contains(str_replace('"muster":', '', $roh), $wort), "„{$wort}“ darf nicht in der Datei stehen");
check(count($d['muster']) === 4 && array_unique($d['muster'], SORT_REGULAR) === $d['muster'], 'gleiche Tage stehen nur einmal da');

// ---- Zurückziehen, Entwurf ---------------------------------------------------------------------------------------------------------------
Dienst::zurueckziehen('2027-01-04');
check($lesen()['wochen']['2027-01-04'] === 'standard' && $am('2027-01-04') === null && $am('2027-01-05') === [LABOR => [[480, 720, 1]]], 'zurückgezogen: sofort gilt wieder der Standard');
Dienst::veroeffentlichen('2027-01-04', $leitung);

// ---- Abwesenheiten im Standard und im Plan -------------------------------------------------------------------------------------------------
$vm = $frei($anna, 'urlaub', '2027-01-11', '', 'vm');
check($am('2027-01-11') === [LABOR => [[480, 600, 1]]], 'vormittags frei: Dienst bis 12 Uhr fällt weg');
$nm = $frei($anna, 'ausgleich', '2027-01-25', '', 'nm');
check($am('2027-01-25') === [LABOR => [[480, 600, 2], [600, 720, 1]]], 'nachmittags frei: der Vormittag bleibt');
$antrag = $frei($anna, 'urlaub', '2027-02-08', '', '', false);
check($am('2027-02-08') === [LABOR => [[480, 600, 2], [600, 720, 1]]], 'ein offener Antrag zählt nicht');
Urlaub::entscheiden($antrag, true, '', $leitung);
check($am('2027-02-08') === [LABOR => [[480, 600, 1]]], 'genehmigt: abgezogen');
foreach ([$vm, $nm, $antrag] as $x) Urlaub::loeschen($x, $leitung);
check($am('2027-02-08')[LABOR][0][2] === 2, 'gestrichen: wieder da');
$o = $frei($olga, 'urlaub', '2027-01-27', '', 'nm');
check($am('2027-01-27') === [LABOR => [[480, 720, 1]]], 'nachmittags frei schneidet um 12 Uhr');
$o2 = $frei($olga, 'krank', '2027-01-27', '', '');
check($am('2027-01-27') === null, 'ganztags krank geht vor');
Urlaub::loeschen($o2, $leitung);
Urlaub::loeschen($o, $leitung);
$h = $frei($olga, 'urlaub', '2027-01-04', '', 'vm');
check($am('2027-01-04')[LABOR] === [[480, 600, 2], [600, 720, 1], [720, 780, 1], [780, 900, 2]] || $am('2027-01-04')[LABOR] === [[480, 600, 2], [600, 780, 1], [780, 900, 2]], 'halber Tag im veröffentlichten Plan: ' . json_encode($am('2027-01-04')));
Urlaub::loeschen($h, $leitung);
$k = $frei($ben, 'krank', '2027-01-04');
check($am('2027-01-04')[LABOR][0] === [480, 540, 1], 'krank im veröffentlichten Plan');
Urlaub::loeschen($k, $leitung);
check($am('2027-01-04')[LABOR][0] === [480, 540, 2], 'gestrichen: der Dienst zählt wieder');

// ---- Feiertag, Schließung, Sonderöffnung, Praxisurlaub ---------------------------------------------------------------------------------------
$paket = static fn(array $ereignisse): array => ['format' => 1, 'feiertage' => ['von' => '2027-01-01', 'bis' => '2028-12-31', 'tage' => [['datum' => '2027-01-11', 'name' => 'Feiertag X'], ['datum' => '2027-01-25', 'name' => 'Feiertag Y']]], 'ereignisse' => $ereignisse];
$ferien = ['id' => str_repeat('a', 16), 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-02-15', 'bis' => '2027-02-19', 'stunden' => []];
$sonder = ['id' => 's1', 'art' => 'sonder', 'titel' => 'Offen', 'von' => '2027-01-25', 'bis' => '2027-01-25', 'zeiten' => ['08:00-12:00']];
Urlaub::abgleich($paket([$ferien, $sonder]));
check($am('2027-01-11') === null && $am('2027-01-25') !== null && $am('2027-02-16') === null && $am('2027-02-22') !== null, 'im Standard fehlen Feiertag und Schließung, eine Sonderöffnung nicht');
$dienst($anna, '2027-01-11', '9:00', '10:00', LABOR);
Dienst::veroeffentlichen('2027-01-11', $leitung);
check($am('2027-01-11') === [LABOR => [[540, 600, 1]]], 'im veröffentlichten Plan bleibt ein von Hand eingetragener Dienst am Feiertag');
Dienst::zurueckziehen('2027-01-11');
unlink($datei);
Urlaub::abgleich($paket([['personal' => true] + $ferien, $sonder]));
check(is_file($datei) && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM abwesenheiten WHERE praxis <> ''")->fetchColumn() === 3, 'Praxisurlaub nur bei den Personen nachgetragen: meldet auch ohne geänderte Schließung');
Urlaub::abgleich($paket([]));
check($am('2027-01-25') === null && $am('2027-02-16') === [LABOR => [[480, 720, 1]]], 'Schließung und Sonderöffnung entfallen');

// ---- Ausgetreten, noch nicht da, Akte gelöscht -----------------------------------------------------------------------------------------------
$akte = ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'eintritt' => '2020-01-01'];
Personal::speichern((int)$ben['id'], ['austritt' => '2027-02-10'] + $akte, ['anna', 'ben'], $leitung);
check($am('2027-02-08')[LABOR][0][2] === 2 && $am('2027-02-22')[LABOR] === [[480, 720, 1]], 'nach dem Austritt nicht mehr gezählt');
Personal::speichern((int)$ben['id'], ['eintritt' => '2027-02-20'] + $akte, ['anna', 'ben'], $leitung);
check($am('2027-02-08')[LABOR] === [[480, 720, 1]] && $am('2027-02-22')[LABOR][0][2] === 2, 'vor dem Eintritt noch nicht gezählt');
Personal::speichern((int)$ben['id'], $akte, ['anna', 'ben'], $leitung);

// ---- Jeder Schreibweg meldet ---------------------------------------------------------------------------------------------------------------------
unlink($datei);
$x = $dienst($ben, '2027-01-12', '8:00', '12:00', LABOR); $gemeldet('Dienst eintragen');
Dienst::speichern($x, $ben, ['von' => '8:00', 'bis' => '13:00', 'platz' => (string)LABOR]); $gemeldet('Dienst ändern');
Dienst::platzWaehlen($x, (string)EMPFANG); $gemeldet('Arbeitsplatz wählen');
Dienst::veroeffentlichen('2027-01-11', $leitung);
check($am('2027-01-12') === [EMPFANG => [[480, 780, 1]]], 'Stand vor dem Tausch');
$t = Dienst::anbieten($x, $ben, '');
Dienst::uebernehmen($t, $anna);
$vorher = (string)file_get_contents($datei);
$frei($ben, 'krank', '2027-01-15');
Dienst::tauschEntscheiden($t, true, $leitung);
check((string)file_get_contents($datei) === $vorher, 'nach einem Tausch sind genauso viele eingeteilt: Für den Kalender ändert sich nichts');
unlink($datei);
check(Umplanen::bewegen($x, (int)$ben['id'], '2027-01-14', '', '') !== null, 'Dienst verschoben'); $gemeldet('Dienst verschieben');
$k = Umplanen::merken([[(int)$ben['id'], '2027-01-14']], 'erika', static function () use ($x): string { Dienst::loeschen($x); return 'gelöscht'; }); $gemeldet('Dienst löschen');
Umplanen::zurueck($k, 'erika'); $gemeldet('Rückgängig');
$aus = $frei($ben, 'krank', '2027-01-14');
unlink($datei);
Dienst::abwesenheit((int)$ben['id'], '2027-01-14', '2027-01-14', $aus); $gemeldet('Ausfall');
$l = array_values(array_filter(Luecken::woche('2027-01-11'), static fn($l) => $l['tag'] === '2027-01-14'));
check(count($l) > 0, 'Lücke nach dem Ausfall');
Luecken::fuellen($l[0]['key'], 0, 'neu', (int)$olga['id'], 0);
check($am('2027-01-14') === [EMPFANG => [[480, 780, 1]]], 'Ersatz eingeteilt: so viele wie vorher');
unlink($datei);
Dienst::vorwocheKopieren('2027-01-18'); $gemeldet('Vorwoche kopieren');
Dienst::vorlageAnwenden('2027-03-01', $eine, 0, 3); $gemeldet('Musterwoche anwenden');
Dienst::zurueckziehen('2027-01-11'); $gemeldet('Zurückziehen');
Dienst::bereicheSetzen($bereiche([LABOR => 'Labor'])); $gemeldet('Geänderte Bereiche');
Besetzungsplan::melden();
check(!str_contains((string)file_get_contents($datei), '"' . EMPFANG . '":'), 'gelöschter Bereich kommt nicht vor');

// ---- Musterwochen ändern --------------------------------------------------------------------------------------------------------------------------
check($am('2027-01-19') !== null, 'vor dem Anwenden: die Woche ab 18.01. ist Woche 2');
Dienst::vorlageAnwenden('2027-01-18', $muster, 1);
check($am('2027-01-19') === null && $am('2027-01-18') !== null && $am('2027-01-26') !== null, 'Muster mit anderer Woche angewendet: der Wechsel im Standard verschiebt sich');
$x = $dienst($anna, '2027-06-07', '7:00', '8:00', LABOR);
Dienst::vorlageSpeichern('2027-06-07', $muster, '', 1);
check($am('2027-01-18') === [LABOR => [[420, 480, 1]]], 'Standard ersetzt: gilt sofort');
Dienst::vorlageKuerzen($muster);
check($am('2027-01-18') !== null && $am('2027-02-08') !== null, 'nur noch eine Woche: jede Woche gleich');
Dienst::standardSetzen($eine);
check((int)Dienst::standard()['id'] === $eine && Dienst::standard()['beginn'] === '' && $am('2027-02-08') === [LABOR => [[480, 600, 2], [600, 720, 1]]] && $am('2027-02-01') === $am('2027-02-08'), 'anderes Muster als Standard; bei einer Woche ohne weitere Frage');
Dienst::vorlageSpeichern('2027-06-07', $eine, '', 2);
check(Dienst::standard()['beginn'] === '2027-05-31' && $am('2027-06-07') === [LABOR => [[420, 480, 1]]] && $am('2027-06-14') === [LABOR => [[480, 600, 2], [600, 720, 1]]], 'zweite Woche an den Standard gehängt: der Wechsel läuft gleich');
Dienst::vorlageLoeschen($muster);
check((int)Dienst::standard()['id'] === $eine, 'ein anderes Muster gelöscht: der Standard bleibt');
Dienst::vorlageLoeschen($eine);
check(Dienst::standard() === null && Speicher::einstellung('dienst_standard') === '' && $lesen()['standard'] === false && $lesen()['wochen'] === ['2027-01-04' => 'plan'], 'Standard gelöscht: Es gibt keinen mehr');
$muster = Dienst::vorlageSpeichern('2027-01-04', 0, 'Neu');
Dienst::standardSetzen($muster);
check($am('2027-03-29') === $am('2027-01-04') && $am('2027-03-29') !== null, 'am Montag nach der Umstellung auf Sommerzeit dieselben Minuten');
Dienst::standardSetzen(0);
check(Dienst::standard() === null && !isset($lesen()['wochen']['2027-03-29']), 'Standard aufgehoben');
Dienst::standardSetzen($muster);

// ---- Dieselbe Person zweimal zur selben Zeit (nur mit Altdaten möglich) ------------------------------------------------------------------------------
Speicher::pdo()->prepare("INSERT INTO dienste (mitarbeiter, datum, von, bis, pause, pausen, platz, plaetze, schicht, notiz) VALUES (?, '2027-01-06', 480, 600, 0, '', 3, '', 0, ''), (?, '2027-01-06', 540, 660, 0, '', 3, '', 0, '')")->execute([(int)$anna['id'], (int)$anna['id']]);
Besetzungsplan::melden();
check($am('2027-01-06') === [LABOR => [[480, 660, 1]]], 'eine Person zählt nur einmal');

// ---- Schreiben: nur Geändertes, fehlende Datei, Bereiche nur aus Aufgaben, Entfernen --------------------------------------------------------------------
$andere = fileinode("$ordner/besetzung.json");
$diese = fileinode($datei);
$dienst($ben, '2027-01-07', '8:00', '12:00', LABOR);
clearstatcache();
check(fileinode("$ordner/besetzung.json") === $andere && $am('2027-01-07') !== null, 'nur dienste.json geändert: nur sie neu');
unlink($datei);
Zeiten::$jetzt += Besetzungsplan::ERNEUT;
Besetzungsplan::nachziehen();
check(is_file($datei), 'fehlt nur dienste.json (nach dem Update), schreibt die nächste Seite sie');
Dienst::bereicheSetzen(null);
check($lesen()['wochen'] === [] && $lesen()['tage'] === [] && $lesen()['standard'] === true, 'Arbeitsplätze nur aus dem Modul Aufgaben: nichts gemeldet, andere Nummern wären möglich');
Dienst::bereicheSetzen($bereiche([LABOR => 'Labor']));
check($lesen()['wochen'] !== [], 'mit Bereichen der Basis wieder gemeldet');
touch("$datei.neu");
Besetzungsplan::entfernen();
check(glob("$ordner/*") === [], 'Modul entfernt: beide Dateien weg');

// ---- Gleich viele Abfragen bei 3 und 30 Personen --------------------------------------------------------------------------------------------------------
$zaehler = new class extends PDOStatement { public static int $n = 0; public function execute(?array $params = null): bool { self::$n++; return parent::execute($params); } };
Speicher::pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [$zaehler::class]);
$messen = static function () use ($zaehler): int { Urlaub::vergessen(); Dienst::vergessen(); $zaehler::$n = 0; Besetzungsplan::dienste(); return $zaehler::$n; };
$messen();   // Einstellungen gelesen
$wenige = $messen();
for ($i = 0; $i < 27; $i++) {
    Speicher::pdo()->prepare("INSERT INTO mitarbeiter (vorname, nachname, art, eintritt, erstellt) VALUES ('Test', ?, 'mfa', '2020-01-01', 0)")->execute(["Person $i"]);
    $id = (int)Speicher::pdo()->lastInsertId();
    Speicher::pdo()->prepare("INSERT INTO dienst_vorlage (vorlage, mitarbeiter, wochentag, von, bis, pause, pausen, platz, plaetze, schicht, woche) VALUES (?, ?, 1, 480, 720, 0, '', 3, '', 0, 1)")->execute([$muster, $id]);
    Speicher::pdo()->prepare("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, halb, status, notiz, login, name, zeit) VALUES (?, 'urlaub', '2027-03-01', '2027-03-05', '', 'genehmigt', '', '', '', 0)")->execute([$id]);
}
check($wenige > 0 && $messen() === $wenige, 'mehr Personen, nicht mehr Abfragen');
Speicher::pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);

// ---- Einstellungen: Knöpfe und Rechte (eigener Prozess, open_basedir) ----------------------------------------------------------------------------------------
$jetzt = Zeiten::$jetzt;
$umgebung = ['PRAXISHERZ_PERSONAL_AUSTAUSCH_KALENDER' => $ordner];
$kopf = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['bereiche' => [['id' => LABOR, 'name' => 'Labor', 'farbe' => 0]], 'bereiche_uebernommen' => true]))];
$seite = static fn(string $rechte = 'dienstplan'): string => aufruf($dir, '/personal/einstellungen', 'ben', $rechte, 'mitarbeiter', null, $kopf);
$senden = static fn(array $d, string $rechte = 'dienstplan'): string => aufruf($dir, '/personal/einstellungen', 'ben', $rechte, 'mitarbeiter', $post(['aktion' => 'dienst-standard'] + $d), $kopf);
$o = $seite();
check(str_contains($o, '>Standard</span>') && str_contains($o, 'zum Beispiel für die Termine im Kalender') && str_contains($o, 'data-frage="Kein Standard mehr?"') && str_contains($o, 'name="vorlage" value="0"') && !str_contains($o, 'Noch kein Standard'), 'gewählter Standard mit Knopf zum Aufheben');
check(!str_contains($seite('urlaub'), 'dienst-standard') && str_contains(urldecode(ort($senden(['vorlage' => '0'], 'urlaub'))), 'fehlt Ihnen das Recht') && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'dienst_standard'")->fetchColumn() === (string)$muster, 'nur mit dem Recht „Dienstplan“');
check(ort($senden(['vorlage' => '0'])) === '/personal/einstellungen?ok=dienst-standard-aus#musterwochen', 'Standard über die Seite aufgehoben');
$o = $seite();
check(str_contains($o, 'Noch kein Standard gewählt.') && str_contains($o, 'value="dienst-standard"') && str_contains($o, '>Als Standard</button>') && !str_contains($o, 'Kein Standard mehr?'), 'ohne Standard: Hinweis und Knopf');
check(ort($senden(['vorlage' => (string)$muster])) === '/personal/einstellungen?ok=dienst-standard#musterwochen' && $lesen()['standard'] === true, 'Standard über die Seite gewählt und gemeldet');
Dienst::vergessen();
Dienst::vorlageSpeichern('2027-01-11', $muster, '', 2);
$o = $seite();
check(preg_match('/Diese Woche ist Woche [12]\./', $o) === 1 && str_contains($o, 'name="woche"') && str_contains($o, 'aria-label="Laufende Woche ändern"'), 'mehrere Wochen: laufende Woche genannt und änderbar');
check(str_contains(urldecode(ort($senden(['vorlage' => (string)$muster]))), 'welche Woche') && ort($senden(['vorlage' => (string)$muster, 'woche' => '2'])) === '/personal/einstellungen?ok=dienst-standard#musterwochen' && str_contains($seite(), 'Diese Woche ist Woche 2.'), 'laufende Woche geändert');
$umgebung = [];
check(!str_contains($seite(), 'zum Beispiel für die Termine im Kalender'), 'ohne Kalender kein Wort davon');
foreach (['dienst_vorlage', 'dienst_vorlagen'] as $x) db($dir)->exec("DELETE FROM $x");
check(str_contains($seite(), 'Speichern Sie zuerst eine Musterwoche. Danach können Sie sie hier als Standard wählen.') && !str_contains($seite(), 'dienst-standard'), 'ohne Musterwoche steht da, was zu tun ist');
echo "personal: Dienste und Standarddienstplan für den Kalender in Ordnung\n";
