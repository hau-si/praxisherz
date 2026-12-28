<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul tasks: Zeitfenster, Wochenraster (Einteilung), Pflicht/optional, Arbeitsplatz je Zeitfenster. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTasks\{Aufgaben, Dienstplan, Einteilung, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-einteilung-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
Dienstplan::$austausch = "$dir/austausch";
[$empfang, $labor, $telefon] = array_map('intval', array_slice(array_column(Aufgaben::plaetze(), 'id'), 0, 3));
$alleTage = ['1', '2', '3', '4', '5', '6', '7'];
$mo = '2026-12-14';   // Montag
$mi = '2026-12-16';   // Mittwoch

// Zeitfenster
check(Einteilung::fenster() === [] && Einteilung::aktuell($mo) === 0, 'ohne Zeitfenster: keine');
Einteilung::vorschlag();
[$vm, $nm] = array_column(Einteilung::fenster(), 'id');
check(array_column(Einteilung::fenster(), 'name') === ['Vormittag', 'Nachmittag'] && Einteilung::fenster()[0]['von'] === 450 && Einteilung::fenster()[1]['tage'] === '12345', 'Vorschlag angelegt');
check(fehler(fn() => Einteilung::vorschlag(), 'schon'), 'Vorschlag nur ohne Zeitfenster');
check(fehler(fn() => Einteilung::fensterSpeichern(0, ['name' => 'Mittag', 'von' => '12:00', 'bis' => '14:00', 'tage' => ['1']]), 'überschneidet'), 'Überschneidung an gemeinsamen Tagen abgelehnt');
check(fehler(fn() => Einteilung::fensterSpeichern(0, ['name' => 'X', 'von' => '14:00', 'bis' => '13:00', 'tage' => ['1']]), 'nach „von“'), 'bis nach von');
check(fehler(fn() => Einteilung::fensterSpeichern(0, ['name' => 'X', 'von' => '25:00', 'bis' => '26:00', 'tage' => ['1']]), 'Uhrzeit'), 'Uhrzeit geprüft');
check(fehler(fn() => Einteilung::fensterSpeichern(0, ['name' => 'Abend', 'von' => '19:00', 'bis' => '20:00']), 'Wochentag'), 'Tage Pflicht');
// Mittwochnachmittag geschlossen
Einteilung::fensterSpeichern($nm, ['name' => 'Nachmittag', 'von' => '14:00', 'bis' => '18:00', 'tage' => ['1', '2', '4', '5']]);
check(array_column(Einteilung::fensterAm(3), 'id') === [$vm] && array_column(Einteilung::fensterAm(1), 'id') === [$vm, $nm], 'Zeitfenster je Wochentag');
check(Einteilung::aktuell($mo) === $vm, 'an einem anderen Tag gilt das erste Zeitfenster');
Einteilung::$minute = 15 * 60;
$heute = date('Y-m-d');
$hn = (int)date('N');
$heuteF = Einteilung::fensterAm($hn);
check(Einteilung::aktuell($heute) === ($heuteF ? ($hn === 3 ? $vm : $nm) : 0), 'heute nachmittags: Nachmittag bzw. das letzte Fenster');

// Arbeitsplatz je Zeitfenster: Wochenplan (Fenster vor ganzem Tag), eigene Wahl, Dienstplan
Aufgaben::planSpeichern(['anna' => [1 => [0 => $empfang, $nm => $labor], 3 => $empfang], 'ben' => [1 => [0 => $labor, $nm => $labor]]], ['anna', 'ben']);
check(Aufgaben::plan() === ['anna' => [1 => [0 => $empfang, $nm => $labor], 3 => [0 => $empfang]], 'ben' => [1 => [0 => $labor]]], 'Wochenplan je Zeitfenster; gleicher Platz wie ganzer Tag wird nicht doppelt gespeichert');
$je = Einteilung::plaetzeVon('anna', $mo);
check($je[0]['platz'] === $empfang && $je[$vm] === ['platz' => $empfang, 'quelle' => 'plan'] && $je[$nm] === ['platz' => $labor, 'quelle' => 'plan'], 'Montag: vormittags Empfang, nachmittags Labor');
check(array_keys(Einteilung::plaetzeVon('anna', $mi)) === [0, $vm], 'Mittwoch nur Vormittag');
Aufgaben::platzWaehlen('anna', $telefon, $mo, $nm);
check(Einteilung::platzIm('anna', $mo, $nm) === ['platz' => $telefon, 'quelle' => 'wahl'] && Einteilung::platzIm('anna', $mo, $vm)['platz'] === $empfang, 'eigene Wahl nur für den Nachmittag');
Aufgaben::platzWaehlen('anna', $labor, $mo);
check(Einteilung::platzIm('anna', $mo, $nm) === ['platz' => $labor, 'quelle' => 'wahl'] && Einteilung::platzIm('anna', $mo, $vm) === ['platz' => $labor, 'quelle' => 'wahl'], 'Wahl für den ganzen Tag ersetzt die Wahl je Fenster');
Aufgaben::platzWaehlen('anna', 0, $mo);
check(Einteilung::platzIm('anna', $mo, $nm)['quelle'] === 'plan', 'Wahl zurückgenommen');
check(fehler(fn() => Aufgaben::platzWaehlen('anna', $labor, $mo, 999), 'Zeitfenster'), 'unbekanntes Zeitfenster');
mkdir("$dir/austausch");
file_put_contents("$dir/austausch/dienstplan.json", json_encode(['format' => 1, 'tage' => [$mo => ['ben' => [[450, 750, $telefon], [840, 1080, $empfang]]]]]));
Dienstplan::vergessen();
check(Einteilung::platzIm('ben', $mo, $vm) === ['platz' => $telefon, 'quelle' => 'dienst'] && Einteilung::platzIm('ben', $mo, $nm) === ['platz' => $empfang, 'quelle' => 'dienst'], 'Dienstplan je Zeitfenster (größte Überschneidung)');
check(Dienstplan::platzIm('ben', $mo, 1200, 1300) === 0, 'Zeitfenster ohne Dienst');
$bes = Aufgaben::besetzung([['login' => 'anna', 'name' => 'Anna'], ['login' => 'ben', 'name' => 'Ben']], $mo);
// Genau ein Plan (Wahl des Nutzers 21.12.2026): führt das Modul Personal den Dienstplan, gilt der Wochenplan hier nicht – Anna ohne Dienst hat keinen Platz.
check($bes[$empfang] === ['Ben (Nachmittag)'] && ($bes[$labor] ?? []) === [] && $bes[$telefon] === ['Ben (Vormittag)'], 'Besetzung mit Zeitfenstern (nur Dienstplan): ' . json_encode($bes));
check(Dienstplan::aktiv() && Einteilung::platzIm('anna', $mo, $vm) === ['platz' => 0, 'quelle' => ''], 'Wochenplan gilt nicht, wenn Personal den Dienstplan führt');
$dpInhalt = (string)file_get_contents("$dir/austausch/dienstplan.json");
unlink("$dir/austausch/dienstplan.json");
Dienstplan::vergessen();
$bes = Aufgaben::besetzung([['login' => 'anna', 'name' => 'Anna'], ['login' => 'ben', 'name' => 'Ben']], $mo);
check(!Dienstplan::aktiv() && in_array('Anna (Vormittag)', $bes[$empfang] ?? [], true) && in_array('Anna (Nachmittag)', $bes[$labor] ?? [], true), 'ohne Personal gilt der Wochenplan: ' . json_encode($bes));
// weiter mit Dienstplan; Anna bekommt dort dieselben Plätze wie im Wochenplan (mit Personal gilt nur der Dienstplan)
$dp = json_decode($dpInhalt, true);
$dp['tage'][$mo]['anna'] = [[450, 750, $empfang], [840, 1080, $labor]];
file_put_contents("$dir/austausch/dienstplan.json", json_encode($dp));
Dienstplan::vergessen();

// Wochenraster: Aufgaben des Empfangs
$ab = Aufgaben::speichern(0, ['titel' => 'Telefon vom AB umstellen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage]);
$kasse = Aufgaben::speichern(0, ['titel' => 'Kasse abrechnen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage]);
$post = Aufgaben::speichern(0, ['titel' => 'Post holen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage, 'pflicht' => '0']);
$woche = Aufgaben::speichern(0, ['titel' => 'Wochenabschluss', 'ziel' => "platz:$empfang", 'intervall' => 'woche'], (int)strtotime('2026-12-01 08:00'));   // fest angelegt: sonst hängt der Test vom Tag des Laufs ab
$frei = Aufgaben::speichern(0, ['titel' => 'Wartezimmer ordnen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage]);
$labAufgabe = Aufgaben::speichern(0, ['titel' => 'Kühlschrank ablesen', 'ziel' => "platz:$labor", 'intervall' => 'tag', 'wochentage' => $alleTage]);
check((int)Aufgaben::aufgabe($post)['pflicht'] === 0 && (int)Aufgaben::aufgabe($ab)['pflicht'] === 1, 'Pflicht/optional gespeichert');
check(fehler(fn() => Einteilung::speichern($empfang, [[$labAufgabe, 1, 0]]), 'nicht zu diesem Arbeitsplatz'), 'fremde Aufgabe abgelehnt');
check(fehler(fn() => Einteilung::speichern($empfang, [[$ab, 1, 0], [$ab, 1, $vm]]), 'einmal je Tag'), 'höchstens einmal je Tag');
check(fehler(fn() => Einteilung::speichern($empfang, [[$ab, 3, $nm]]), 'an diesem Tag nicht'), 'Zeitfenster nur an seinen Tagen');
Einteilung::speichern($empfang, [[$post, 1, $vm], [$ab, 1, $vm], [$kasse, 1, $nm], [$woche, 5, $nm], [$ab, 3, $vm], [$kasse, 3, 0]]);
$z = Einteilung::zeilen();
check($z[$post][1] === ['fenster' => $vm, 'pos' => 1] && $z[$ab][1] === ['fenster' => $vm, 'pos' => 2] && $z[$kasse][3] === ['fenster' => 0, 'pos' => 1] && !isset($z[$frei]), 'Raster gespeichert mit Reihenfolge je Zelle');
check(Aufgaben::aufgabe($ab)['wochentage'] === '13' && Aufgaben::aufgabe($kasse)['wochentage'] === '13' && Aufgaben::aufgabe($frei)['wochentage'] === '1234567', 'tägliche Aufgaben: Wochentage folgen dem Raster');

// Meine Aufgaben: Anna montags vormittags Empfang, nachmittags Labor
$f = ['plaetze' => array_map(fn($x) => $x['platz'], Einteilung::plaetzeVon('anna', $mo)), 'funktionen' => []];
$liste = array_column(Aufgaben::anstehend($f, $mo), null, 'id');
check(isset($liste[$ab], $liste[$post], $liste[$frei], $liste[$labAufgabe]) && !isset($liste[$kasse]) && !isset($liste[$woche]), 'Montag: Vormittag am Empfang, Nachmittag im Labor; Kasse (Empfang, Nachmittag) nicht');
check($liste[$ab]['fenster'] === $vm && $liste[$post]['epos'] === 1 && $liste[$ab]['epos'] === 2 && $liste[$frei]['fenster'] === null && $liste[$labAufgabe]['fenster'] === null, 'Zeitfenster und Stelle je Aufgabe');
check(Aufgaben::stand(array_values($liste)) === ['offen' => 3, 'gesamt' => 3], 'optionale Aufgaben zählen nicht mit');
$b = ['plaetze' => array_map(fn($x) => $x['platz'], Einteilung::plaetzeVon('ben', $mo)), 'funktionen' => []];
$liste = array_column(Aufgaben::anstehend($b, $mo), null, 'id');
check(isset($liste[$kasse]) && !isset($liste[$ab]) && isset($liste[$frei]), 'Ben (vormittags Telefon, nachmittags Empfang) sieht die Kasse und Ganztägiges');
$team = array_column(Aufgaben::anstehend(null, '2026-12-15'), null, 'id');
check(!isset($team[$ab]) && !isset($team[$woche]) && isset($team[$frei]), 'Dienstag: eingeteilte Aufgaben ohne Zeile erscheinen nicht');
$team = array_column(Aufgaben::anstehend(null, '2026-12-18'), null, 'id');
check(isset($team[$woche]) && $team[$woche]['fenster'] === $nm, 'Wochenaufgabe am Freitag nachmittags');
check(isset(array_column(Aufgaben::anstehend(null, '2026-12-21'), null, 'id')[$woche]) === false, 'nächster Montag: Wochenaufgabe der neuen Woche noch nicht eingeteilt');
// Versäumt: nur Pflicht
Speicher::pdo()->exec('UPDATE aufgaben SET erstellt = ' . strtotime('2026-12-01'));   // feste Tage: unabhängig davon, wann der Test läuft
$v = array_column(Aufgaben::versaeumt(7, '2026-12-22')['liste'], 'id');
check(!in_array($post, $v, true) && in_array($ab, $v, true), 'optionale Aufgaben gelten nie als versäumt');
check(!Aufgaben::pflichtUmschalten($ab) && Aufgaben::pflichtUmschalten($ab), 'Pflicht umschalten');

// Auf andere Tage übernehmen
$erg = Einteilung::kopieren($empfang, 1, -1, ['2', '3', '4']);
$z = Einteilung::zeilen();
check($erg === ['tage' => 3, 'ausgelassen' => 1] && $z[$ab][2] === ['fenster' => $vm, 'pos' => 2] && $z[$kasse][4]['fenster'] === $nm && !isset($z[$kasse][3]) && $z[$ab][3]['fenster'] === $vm, 'ganzer Tag übernommen; Mittwoch ohne Nachmittag ausgelassen');
check(Aufgaben::aufgabe($kasse)['wochentage'] === '124', 'Wochentage nach dem Übernehmen angeglichen');
Einteilung::kopieren($empfang, 1, $vm, ['5']);
$z = Einteilung::zeilen();
check($z[$post][5] === ['fenster' => $vm, 'pos' => 1] && $z[$ab][5] === ['fenster' => $vm, 'pos' => 2] && $z[$woche][5]['fenster'] === $nm && !isset($z[$kasse][5]), 'nur ein Zeitfenster übernommen; das andere Fenster des Zieltags bleibt');
Einteilung::kopieren($empfang, 1, $nm, ['5']);
$z = Einteilung::zeilen();
check($z[$kasse][5]['fenster'] === $nm && !isset($z[$woche]), 'Zeitfenster des Zieltags wird ersetzt');
check(fehler(fn() => Einteilung::kopieren($empfang, 1, -1, ['1']), 'anderen Tag'), 'Übernehmen braucht einen anderen Tag');

// Aufgabe aus einer Zelle angelegt („+“), Wochentage geändert, Arbeitsplatz gewechselt
$neu = Aufgaben::speichern(0, ['titel' => 'Prospekte auffüllen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => ['2']]);
Einteilung::anhaengen($neu, 2, $nm);
check(Einteilung::zeilen()[$neu] === [2 => ['fenster' => $nm, 'pos' => 2]], 'neue Aufgabe ans Ende der Zelle');
Aufgaben::speichern($neu, ['titel' => 'Prospekte auffüllen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => ['2', '4']]);
check(Einteilung::zeilen()[$neu] === [2 => ['fenster' => $nm, 'pos' => 2], 4 => ['fenster' => $nm, 'pos' => 2]], 'neuer Wochentag in der Aufgabe bekommt eine Zeile');
Aufgaben::speichern($neu, ['titel' => 'Prospekte auffüllen', 'ziel' => "platz:$labor", 'intervall' => 'tag', 'wochentage' => ['2', '4']]);
check(!isset(Einteilung::zeilen()[$neu]), 'anderer Arbeitsplatz: Einteilung entfällt');

// Zeitfenster löschen: Aufgaben stehen ganztags, Wochenplan dieses Fensters entfällt
Einteilung::fensterLoeschen($nm);
check(Einteilung::zeilen()[$kasse][1]['fenster'] === 0 && !isset(Aufgaben::plan()['anna'][1][$nm]) && count(Einteilung::fenster()) === 1, 'Zeitfenster gelöscht');
Aufgaben::loeschen($ab);
check(!isset(Einteilung::zeilen()[$ab]), 'gelöschte Aufgabe verlässt das Raster');
// Bereiche aus der Basis (Einrichtung → Arbeitsplätze, Wunsch des Nutzers 21.12.2026)
mkdir("$dir/basis");
Aufgaben::bereicheMelden("$dir/basis");
$m = json_decode((string)file_get_contents("$dir/basis/bereiche.json"), true);
check($m['format'] === 1 && array_column($m['plaetze'], 'id') === array_map('intval', array_column(Aufgaben::plaetze(), 'id')) && ($m['aufgaben'][(string)$empfang] ?? 0) >= 1, 'Meldung an die Basis mit Kennungen und Aufgaben je Bereich');
Aufgaben::bereicheUebernehmen([['id' => $empfang, 'name' => 'Anmeldung', 'farbe' => 2], ['id' => 1001, 'name' => 'Wundversorgung', 'farbe' => 7]]);
$pl = array_column(Aufgaben::plaetze(), 'name', 'id');
check($pl === [$empfang => 'Anmeldung', 1001 => 'Wundversorgung'], 'Liste der Basis gilt (umbenannt, neu, fehlende nicht mehr aktiv): ' . json_encode($pl));
check(!isset(Aufgaben::plan()['anna'][1][0]) || Aufgaben::plan()['anna'][1][0] !== $labor, 'Wochenplan des entfernten Bereichs entfällt');
Aufgaben::bereicheUebernehmen([['id' => $empfang, 'name' => 'Anmeldung', 'farbe' => 2], ['id' => 1001, 'name' => 'Wundversorgung', 'farbe' => 7]]);
check(Aufgaben::einstellung('bereiche_pruef') !== '', 'zweites Mal ohne Änderung: nichts zu tun');
// Bereich des PCs ist nur ein Vorschlag
Einteilung::pcSetzen('anna', ['id' => '0123456789abcdef', 'name' => 'EMPFANG-PC', 'bereich' => 1001], true);
check(Einteilung::pcVorschlag('anna') === 1001 && Einteilung::pcVorschlag('ben') === 0, 'Vorschlag nur für die Person an diesem PC');
check(Einteilung::platzIm('anna', date('Y-m-d'), 0)['quelle'] !== 'pc', 'PC bestimmt den Platz nicht von selbst');
Einteilung::pcSetzen('anna', ['id' => '0123456789abcdef', 'name' => 'EMPFANG-PC'], false);
check(Einteilung::pcVorschlag('anna') === 0 && Einteilung::$pcBasis === null, 'ohne Bereiche der Basis kein Vorschlag (frühere Zuordnung gilt)');
echo "tasks einteilung: in Ordnung\n";
