<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul tasks: Fachlogik (Zeiträume, Abhaken, Arbeitsplatz heute, Funktionen, Gerätebuch). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTasks\{Aufgaben, Geraete, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];

// Grundausstattung
check(array_column(Aufgaben::plaetze(), 'name') === Speicher::PLAETZE && count(Aufgaben::funktionen()) === 3, 'Arbeitsplätze und Funktionen beim ersten Start');
check(substr(sprintf('%o', fileperms("$dir/tasks.db")), -3) === '600', 'Datenbank nur für das Modul lesbar');
check(Aufgaben::kuerzel('Dr. med. Erika Beispiel') === 'EB' && Aufgaben::kuerzel('anna') === 'A', 'Kürzel');

// Zeiträume (28.11.2026 ist ein Samstag, 27.11. ein Freitag)
$z = static fn(array $a, string $tag) => Aufgaben::zeitraum($a + ['n' => 0, 'start' => '', 'wochentage' => '12345'], $tag);
check($z(['intervall' => 'tag'], '2026-11-27') === ['schluessel' => '2026-11-27', 'von' => '2026-11-27', 'bis' => '2026-11-27'], 'täglich am Freitag');
check($z(['intervall' => 'tag'], '2026-11-28') === null, 'täglich (Mo–Fr) nicht am Samstag');
check($z(['intervall' => 'tag', 'wochentage' => '6'], '2026-11-28') !== null, 'täglich mit Samstag');
check($z(['intervall' => 'woche'], '2026-11-28') === ['schluessel' => '2026-W48', 'von' => '2026-11-23', 'bis' => '2026-11-29'], 'Woche');
check($z(['intervall' => 'woche'], '2027-01-01')['schluessel'] === '2026-W53', 'Kalenderwoche über den Jahreswechsel');
check($z(['intervall' => 'monat'], '2026-02-10') === ['schluessel' => '2026-02', 'von' => '2026-02-01', 'bis' => '2026-02-28'], 'Monat');
check($z(['intervall' => 'quartal'], '2026-11-28') === ['schluessel' => '2026-Q4', 'von' => '2026-10-01', 'bis' => '2026-12-31'], 'Quartal');
check($z(['intervall' => 'halbjahr'], '2026-06-30') === ['schluessel' => '2026-H1', 'von' => '2026-01-01', 'bis' => '2026-06-30'], 'Halbjahr');
check($z(['intervall' => 'jahr'], '2026-11-28') === ['schluessel' => '2026', 'von' => '2026-01-01', 'bis' => '2026-12-31'], 'Jahr');
$t = ['intervall' => 'tage', 'n' => 14, 'start' => '2026-11-02'];
check($z($t, '2026-11-01') === null && $z($t, '2026-11-15')['schluessel'] === 'T2026-11-02' && $z($t, '2026-11-16') === ['schluessel' => 'T2026-11-16', 'von' => '2026-11-16', 'bis' => '2026-11-29'], 'alle 14 Tage ab Beginn');

// Aufgaben anlegen und prüfen
[$empfang, $labor] = array_column(Aufgaben::plaetze(), 'id');
$impf = (int)Aufgaben::funktionen()[0]['id'];
$alleTage = ['1', '2', '3', '4', '5', '6', '7'];
$kuehl = Aufgaben::speichern(0, ['titel' => 'Kühlschrank-Temperatur ablesen', 'ziel' => "platz:$labor", 'intervall' => 'tag', 'wochentage' => $alleTage, 'qm_dok' => '7']);
$kasse = Aufgaben::speichern(0, ['titel' => 'Kasse zählen', 'ziel' => "platz:$empfang", 'intervall' => 'tag', 'wochentage' => $alleTage]);
$bestand = Aufgaben::speichern(0, ['titel' => 'Impfstoffbestand zählen', 'ziel' => "funktion:$impf", 'intervall' => 'woche']);
$quartal = Aufgaben::speichern(0, ['titel' => 'Impfdokumentation prüfen', 'ziel' => "funktion:$impf", 'intervall' => 'quartal']);
$fenster = Aufgaben::speichern(0, ['titel' => 'Fenster schließen', 'hinweis' => 'abends', 'ziel' => 'alle', 'intervall' => 'tag', 'wochentage' => $alleTage]);
foreach (['' => 0, '0' => 0, '7' => 7, ' 7 ' => 7, '/qm/dokument/12' => 12, 'https://praxisherz.example.org/qm/dokument/12?ansicht=entwurf#mappe' => 12] as $ein => $aus) check(Aufgaben::qmDokument((string)$ein) === $aus, "QM-Dokument aus „{$ein}“");
foreach (['Notfallplan', '-3', '/qm/handbuch', 'https://example.org/qm/dokument/', '/qm/dokument/1234567890', '7abc', ['7']] as $ein) check(fehler(fn() => Aufgaben::qmDokument($ein), 'Link aus der Adresszeile'), 'QM-Dokument: falsche Eingabe wird gemeldet');
check((int)Aufgaben::aufgabe($kuehl)['qm_dok'] === 7, 'QM-Dokument gespeichert');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => '', 'ziel' => 'alle', 'intervall' => 'tag', 'wochentage' => ['1']]), 'Titel fehlt'), 'Titel ist Pflicht');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'platz:999', 'intervall' => 'tag', 'wochentage' => ['1']]), 'Gilt für'), 'unbekannter Arbeitsplatz');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'stunde']), 'Intervall'), 'unbekanntes Intervall');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'tag']), 'Wochentag'), 'täglich ohne Wochentag');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'tage', 'n' => '1']), '2 bis 730'), 'alle n Tage: Grenzen');
check(Aufgaben::intervallText(Aufgaben::aufgabe($bestand)) === 'wöchentlich' && Aufgaben::intervallText(['intervall' => 'tag', 'wochentage' => '135', 'n' => 0]) === 'Mo, Mi, Fr', 'Intervalltext');

// Arbeitsplatz heute: eigene Wahl vor Wochenplan
$heute = date('Y-m-d');
check(Aufgaben::platzVon('anna') === ['platz' => 0, 'quelle' => ''], 'ohne Plan und Wahl kein Arbeitsplatz');
Aufgaben::planSpeichern(['anna' => array_fill_keys(range(1, 7), $labor), 'fremd' => [1 => $labor], 'ben' => [1 => 999]], ['anna', 'ben']);
check(Aufgaben::platzVon('anna') === ['platz' => $labor, 'quelle' => 'plan'] && Aufgaben::plan() === ['anna' => array_fill_keys(range(1, 7), [0 => $labor])], 'Wochenplan (nur bekannte Personen und Arbeitsplätze)');
Aufgaben::platzWaehlen('anna', $empfang);
check(Aufgaben::platzVon('anna') === ['platz' => $empfang, 'quelle' => 'wahl'], 'eigene Wahl geht vor');
Aufgaben::platzWaehlen('anna', 0);
check(Aufgaben::platzVon('anna')['quelle'] === 'plan', 'Wahl zurückgenommen');
check(fehler(fn() => Aufgaben::platzWaehlen('anna', 999), 'gibt es nicht'), 'unbekannter Arbeitsplatz bei der Wahl');
// Dienstplan des Moduls Personal: geht vor dem Wochenplan, die eigene Wahl vor beidem
\PraxisherzTasks\Dienstplan::melden();
check(!is_file(\PraxisherzTasks\Dienstplan::$austausch . '/plaetze.json'), 'ohne Austauschordner wird nichts gemeldet');
$aus = sys_get_temp_dir() . '/tasks-austausch-' . bin2hex(random_bytes(4));
mkdir($aus, 0700);
register_shutdown_function(static function () use ($aus) { exec('rm -r ' . escapeshellarg($aus)); });
\PraxisherzTasks\Dienstplan::$austausch = $aus;
\PraxisherzTasks\Dienstplan::melden();
$gemeldet = json_decode((string)file_get_contents("$aus/plaetze.json"), true);
check($gemeldet['format'] === 1 && in_array(['id' => $labor, 'name' => 'Labor'], $gemeldet['plaetze'], true) && count($gemeldet['plaetze']) === count(Aufgaben::plaetze()), 'Arbeitsplätze für den Dienstplan gemeldet');
Aufgaben::platzSpeichern($labor, 'Labor', 12);
\PraxisherzTasks\Dienstplan::melden();
check(in_array(['id' => $labor, 'name' => 'Labor', 'farbe' => 12], json_decode((string)file_get_contents("$aus/plaetze.json"), true)['plaetze'], true), 'Farbe des Arbeitsplatzes gemeldet');
try { Aufgaben::platzSpeichern($labor, 'Labor', 21); check(false, 'unbekannte Farbe angenommen'); } catch (InvalidArgumentException $e) { check(true, ''); }
Aufgaben::platzSpeichern($labor, 'Labor');
check((int)array_column(Aufgaben::plaetze(), 'farbe', 'id')[$labor] === 12, 'Umbenennen ohne Farbangabe lässt die Farbe stehen');
Aufgaben::platzSpeichern($labor, 'Labor', 0);
$morgen = date('Y-m-d', strtotime('+1 day'));
file_put_contents("$aus/dienstplan.json", json_encode(['format' => 1, 'tage' => [$heute => ['anna' => [[450, 780, $empfang], [900, 1080, $labor], 'unsinn', [1, 2, 0]], 'ben' => [[450, 780, 999]]], $morgen => ['anna' => [[900, 1080, $labor], [450, 780, $empfang]]]]]));
\PraxisherzTasks\Dienstplan::vergessen();
\PraxisherzTasks\Dienstplan::$minute = 600;
check(Aufgaben::platzVon('anna') === ['platz' => $empfang, 'quelle' => 'dienst'], 'Dienstplan vor dem Wochenplan: laufender Dienst');
\PraxisherzTasks\Dienstplan::$minute = 800;
check(Aufgaben::platzVon('anna')['platz'] === $labor, 'zwischen zwei Diensten gilt der nächste');
\PraxisherzTasks\Dienstplan::$minute = 1200;
check(Aufgaben::platzVon('anna') === ['platz' => $labor, 'quelle' => 'dienst'] && Aufgaben::platzVon('anna', $morgen)['platz'] === $labor, 'nach dem letzten Dienst der letzte; an anderen Tagen der erste gemeldete');
check(Aufgaben::platzVon('ben')['quelle'] !== 'dienst' && Aufgaben::platzVon('carla')['quelle'] !== 'dienst', 'unbekannter Arbeitsplatz oder niemand gemeldet: Dienstplan zählt nicht');
Aufgaben::platzWaehlen('anna', $empfang);
check(Aufgaben::platzVon('anna') === ['platz' => $labor, 'quelle' => 'dienst'], 'Dienstplan geht vor der eigenen Wahl');
// Bereich je PC: nach Dienstplan und eigener Wahl, vor dem Wochenplan; nur für die Person am PC und nur heute
$pc = str_repeat('ab', 8);
\PraxisherzTasks\Einteilung::pcZuordnen($pc, 'Empfang-PC', $labor);
check(fehler(fn() => \PraxisherzTasks\Einteilung::pcZuordnen('fremd', 'x', $labor), 'keinem PC') && fehler(fn() => \PraxisherzTasks\Einteilung::pcZuordnen($pc, 'x', 999), 'nicht gefunden'), 'PC-Zuordnung prüft Kennung und Arbeitsplatz');
\PraxisherzTasks\Einteilung::pcSetzen('ben', ['id' => $pc, 'name' => 'Empfang-PC', 'online' => true]);
check(Aufgaben::platzVon('ben') === ['platz' => $labor, 'quelle' => 'pc'], 'Bereich des PCs gilt ohne Dienst und Wahl');
check(Aufgaben::platzVon('ben', $morgen)['quelle'] !== 'pc' && Aufgaben::platzVon('carla')['quelle'] !== 'pc', 'Bereich des PCs nur heute und nur für die Person am PC');
Aufgaben::platzWaehlen('ben', $empfang);
check(Aufgaben::platzVon('ben') === ['platz' => $empfang, 'quelle' => 'wahl'], 'eigene Wahl geht vor dem Bereich des PCs');
Aufgaben::platzWaehlen('ben', 0);
check(count(\PraxisherzTasks\Einteilung::pcListe()) === 1 && \PraxisherzTasks\Einteilung::pcListe()[0]['name'] === 'Empfang-PC', 'Liste der PCs');
\PraxisherzTasks\Einteilung::pcZuordnen($pc, '', 0);
check(Aufgaben::platzVon('ben')['quelle'] !== 'pc' && \PraxisherzTasks\Einteilung::pcListe() === [], 'Zuordnung entfernt');
\PraxisherzTasks\Einteilung::pcSetzen('ben', null);
Aufgaben::platzWaehlen('anna', 0);
\PraxisherzTasks\Dienstplan::$austausch = '/var/spool/praxisherz/austausch/personal_tasks';
\PraxisherzTasks\Dienstplan::vergessen();
\PraxisherzTasks\Dienstplan::$minute = null;
check(Aufgaben::besetzung([$anna, $ben]) === [$labor => ['Anna Muster']], 'Besetzung heute');

// Funktionen: einzelne Personen und Gruppe der Basis
Aufgaben::funktionSpeichern($impf, 'Impfmanagement', 'Ärzte', ['anna', 'fremd'], ['anna', 'ben']);
check(Aufgaben::funktionenVon('anna', ['MFA']) === [$impf] && Aufgaben::funktionenVon('ben', ['MFA']) === [] && Aufgaben::funktionenVon('ben', ['Ärzte']) === [$impf], 'Funktion über Person oder Gruppe');
check(fehler(fn() => Aufgaben::funktionSpeichern(0, 'impfmanagement', '', [], []), 'gibt es schon'), 'doppelte Funktion');
check(fehler(fn() => Aufgaben::funktionLoeschen($impf), 'noch Aufgaben') && fehler(fn() => Aufgaben::platzLoeschen($labor), 'noch Aufgaben'), 'Löschen nur ohne Aufgaben');

// Was sieht wer?
$sicht = static fn(string $login, array $gruppen) => array_map('intval', array_column(Aufgaben::anstehend(['platz' => Aufgaben::platzVon($login)['platz'], 'funktionen' => Aufgaben::funktionenVon($login, $gruppen)]), 'id'));
check($sicht('anna', []) === [$fenster, $bestand, $quartal, $kuehl], 'Anna: alle, Impfmanagement, Labor – nicht Empfang: ' . json_encode($sicht('anna', [])));
check($sicht('ben', []) === [$fenster], 'Ben ohne Arbeitsplatz: nur Aufgaben für alle');
check(count(Aufgaben::anstehend()) === 5, 'Team sieht alles');

// Abhaken und Zurücknehmen
Aufgaben::abhaken($kuehl, $anna);
Aufgaben::abhaken($kuehl, $ben);
$a = array_values(array_filter(Aufgaben::anstehend(), fn($x) => (int)$x['id'] === $kuehl))[0];
check($a['erledigt']['login'] === 'anna' && $a['erledigt']['kuerzel'] === 'AM' && $a['gruppe'] === 'heute', 'wer zuerst abhakt, steht drin');
check(fehler(fn() => Aufgaben::zuruecknehmen($kuehl, $ben, false), 'jemand anderes'), 'fremden Haken nicht zurücknehmen');
Aufgaben::zuruecknehmen($kuehl, $ben, true);
// Stichtag mitten im Quartal und nie vor dem Anlegen der Aufgaben (ein festes Datum lag irgendwann in der Vergangenheit)
$mitte = new DateTimeImmutable($heute);
$quartalsende = static fn(DateTimeImmutable $d) => $d->setDate((int)$d->format('Y'), (int)ceil((int)$d->format('n') / 3) * 3, 1)->modify('last day of this month');
if ((int)$mitte->diff($quartalsende($mitte))->days <= 14) $mitte = $mitte->modify('+21 days');
$st = Aufgaben::stand(Aufgaben::anstehend(['platz' => $labor, 'funktionen' => [$impf]], $mitte->format('Y-m-d')));
check($st === ['offen' => 3, 'gesamt' => 3], 'Zählung: heute und diese Woche, das Quartal erst in den letzten 7 Tagen: ' . json_encode($st));
check(Aufgaben::stand(Aufgaben::anstehend(['platz' => $labor, 'funktionen' => [$impf]], $quartalsende($mitte)->modify('-3 days')->format('Y-m-d')))['gesamt'] === 4, 'Quartalsaufgabe zählt kurz vor dem Ende mit');
Aufgaben::abhaken($kuehl, $anna, strtotime('yesterday 08:00'));
check(array_values(array_filter(Aufgaben::anstehend(), fn($x) => (int)$x['id'] === $kuehl))[0]['erledigt'] === null, 'Haken von gestern gilt heute nicht');
Aufgaben::abhaken($bestand, $anna);
check(count(Aufgaben::verlauf(7)) === 2, 'Verlauf');
Aufgaben::loeschen($bestand);
check(Aufgaben::aufgabe($bestand) === null && count(Aufgaben::verlauf(7)) === 2 && fehler(fn() => Aufgaben::abhaken($bestand, $anna), 'steht heute nicht an'), 'gelöschte Aufgabe: Verlauf bleibt, kein Abhaken');

// Versäumtes: abgelaufene Zeiträume ohne Haken, erst ab dem Anlegen der Aufgabe; Quote je „Gilt für“
Speicher::pdo()->exec('UPDATE aufgaben SET erstellt = ' . strtotime('-3 days 00:00'));
$v = Aufgaben::versaeumt(2);
$titel = array_map(fn($x) => $x['titel'] . '@' . $x['zeitraum']['bis'], $v['liste']);
$g1 = date('Y-m-d', strtotime('-1 day'));
$g2 = date('Y-m-d', strtotime('-2 days'));
check(in_array("Kasse zählen@$g1", $titel, true) && in_array("Kasse zählen@$g2", $titel, true) && in_array("Kühlschrank-Temperatur ablesen@$g2", $titel, true)
    && !in_array("Kühlschrank-Temperatur ablesen@$g1", $titel, true), 'gestern abgehakt zählt nicht als versäumt: ' . json_encode($titel, JSON_UNESCAPED_UNICODE));
check(!array_filter($v['liste'], fn($x) => $x['zeitraum']['bis'] >= date('Y-m-d')) && !array_filter($v['liste'], fn($x) => $x['titel'] === 'Impfstoffbestand zählen'), 'laufende Zeiträume und gelöschte Aufgaben nicht');
check($v['quoten']["platz:$labor"] === ['art' => 'platz', 'ziel' => $labor, 'faellig' => 2, 'erledigt' => 1] && $v['quoten']["platz:$empfang"]['erledigt'] === 0, 'Quote je Arbeitsplatz: ' . json_encode($v['quoten']));
Speicher::pdo()->exec('UPDATE aufgaben SET erstellt = ' . time());
check(Aufgaben::versaeumt(7) === ['liste' => [], 'quoten' => []], 'vor dem Anlegen der Aufgabe ist nichts versäumt');

// Messwerte und Notizen (Entwurf B): Zahl mit Komma, Sollbereich, Notiz bei Abweichung Pflicht, E-Mail-Text
check(Aufgaben::zahl('9,25', 'x') === 9.25 && Aufgaben::zahl(' -3 ', 'x') === -3.0 && Aufgaben::zahl('', 'x') === null && fehler(fn() => Aufgaben::zahl('warm', 'x'), 'Zahl') && Aufgaben::zahlText(8.0) === '8' && Aufgaben::zahlText(5.4) === '5,4', 'Zahlen lesen und zeigen');
$temp = Aufgaben::speichern(0, ['titel' => 'Kühlschrank Impfstoffe', 'ziel' => "platz:$labor", 'intervall' => 'tag', 'wochentage' => $alleTage, 'mess' => '1', 'einheit' => '°C', 'soll_min' => '2', 'soll_max' => '8']);
check(Aufgaben::sollText(Aufgaben::aufgabe($temp)) === '2 bis 8 °C' && Aufgaben::sollText(['einheit' => 'bar', 'soll_min' => 1.5, 'soll_max' => null]) === 'mindestens 1,5 bar' && Aufgaben::sollText(['einheit' => '', 'soll_min' => null, 'soll_max' => null]) === '', 'Sollbereich als Text');
check(fehler(fn() => Aufgaben::abhaken($temp, $anna), 'Messwert eintragen') && fehler(fn() => Aufgaben::abhaken($temp, $anna, null, '9,2'), 'außerhalb des Sollbereichs') && fehler(fn() => Aufgaben::abhaken($temp, $anna, null, 'kalt'), 'Zahl'), 'Messwert Pflicht, Abweichung nur mit Notiz');
$erg = Aufgaben::abhaken($temp, $anna, null, '9,2', 'Tür stand offen');
check($erg['neu'] && $erg['abweichung'] && $erg['wert'] === 9.2 && count(Aufgaben::abweichungenHeute()) === 1 && Aufgaben::abhaken($temp, $ben, null, '5', '')['neu'] === false, 'Abweichung eingetragen; zweites Abhaken zählt nicht');
[$betreff, $text] = Aufgaben::abweichungMail($erg, 'Labor', $anna, 'Praxis Dr. med. Erika Beispiel');
check(str_contains($betreff, 'Kühlschrank Impfstoffe') && str_contains($text, 'Messwert: 9,2 °C') && str_contains($text, 'Sollbereich: 2 bis 8 °C') && str_contains($text, 'Notiz: Tür stand offen') && str_contains($text, 'Anna Muster'), 'Text der E-Mail');
check(fehler(fn() => Aufgaben::notizSetzen($temp, $ben, false, 'x'), 'wer abgehakt hat') && fehler(fn() => Aufgaben::notizSetzen($temp, $anna, false, ''), 'muss die Notiz bleiben'), 'Notiz ändern: nur eigene, bei Abweichung nicht leeren');
Aufgaben::notizSetzen($temp, $ben, true, 'Techniker war da');
check(Aufgaben::messreihen()[0]['werte'][0]['wert'] == 9.2 && (int)Aufgaben::messreihen()[0]['werte'][0]['abweichung'] === 1 && Aufgaben::verlauf(1)[0]['notiz'] === 'Techniker war da', 'Messreihe und Verlauf');
Aufgaben::zuruecknehmen($temp, $anna, false);
check(Aufgaben::abhaken($temp, $anna, null, '5,4')['abweichung'] === false && Aufgaben::abweichungenHeute() === [], 'Wert im Sollbereich ohne Notiz');
check(fehler(fn() => Aufgaben::meldeAdressenSpeichern('a@example.org, falsch'), 'gültige') && fehler(fn() => Aufgaben::meldeAdressenSpeichern(implode(',', array_map(fn($i) => "p$i@example.org", range(1, 6)))), 'Höchstens fünf'), 'Adressen geprüft');
Aufgaben::meldeAdressenSpeichern(" leitung@example.org;\npraxis@example.org ");
check(Aufgaben::meldeAdressen() === ['leitung@example.org', 'praxis@example.org'], 'Adressen gespeichert');
Aufgaben::loeschen($temp);
Speicher::pdo()->exec("DELETE FROM erledigt WHERE aufgabe = $temp");

// Gerätebuch
check(Geraete::faelligkeit('2026-11-12', '2026-11-28') === ['err', 'überfällig seit 16 Tagen'] && Geraete::faelligkeit('2026-12-14', '2026-11-28') === ['warn', 'in 16 Tagen']
    && Geraete::faelligkeit('2027-06-03', '2026-11-28')[0] === 'ok' && Geraete::faelligkeit('', '2026-11-28')[0] === '' && Geraete::faelligkeit('2026-11-28', '2026-11-28') === ['warn', 'heute fällig'], 'Fälligkeit');
$steri = Geraete::speichern(0, ['name' => 'Sterilisator „Steri 1“', 'standort' => 'Eingriffsraum', 'seriennr' => '4711-0001', 'monate' => '12', 'naechste' => date('Y-m-d', time() - 16 * 86400),
    'firma' => 'Medizintechnik Beispiel GmbH', 'kontakt' => 'Herr Muster', 'telefon' => '030 555 0101', 'email' => 'service@example.org']);
$ekg = Geraete::speichern(0, ['name' => 'EKG-Gerät', 'monate' => '24', 'naechste' => date('Y-m-d', time() + 200 * 86400)]);
check(fehler(fn() => Geraete::speichern(0, ['name' => 'X', 'email' => 'keine-adresse']), 'E-Mail') && fehler(fn() => Geraete::speichern(0, ['name' => 'X', 'telefon' => '<b>']), 'Telefon')
    && fehler(fn() => Geraete::speichern(0, ['name' => 'X', 'monate' => '999']), 'Intervall') && fehler(fn() => Geraete::speichern(0, ['name' => 'X', 'naechste' => '31.12.2026']), 'Datum'), 'Eingaben im Gerätebuch geprüft');
check(Geraete::zaehlung() === ['ueberfaellig' => 1, 'bald' => 0] && (int)Geraete::liste()[0]['id'] === $steri, 'Überfälliges zuerst');
check(fehler(fn() => Geraete::wartung($steri, date('Y-m-d', time() + 5 * 86400), '', $anna), 'Zukunft'), 'Wartung nicht in der Zukunft');
Geraete::wartung($steri, date('Y-m-d'), 'Prüfung ohne Befund', $anna);
$g = Geraete::geraet($steri);
check($g['letzte'] === date('Y-m-d') && $g['naechste'] === date('Y-m-d', strtotime('+12 months')) && $g['stufe'] === 'ok' && Geraete::zaehlung()['ueberfaellig'] === 0, 'Wartung berechnet die nächste Fälligkeit');
Geraete::wartung($steri, date('Y-m-d', time() - 400 * 86400), 'nachgetragen', $anna);
check(Geraete::geraet($steri)['letzte'] === date('Y-m-d') && count(Geraete::wartungen($steri)) === 2 && count(Geraete::verlauf()) === 2, 'nachgetragene alte Wartung ändert die Fälligkeit nicht');
Geraete::loeschen($ekg);
check(Geraete::geraet($ekg) === null && count(Geraete::liste()) === 1, 'Gerät gelöscht');

// Einmalige Aufgaben: stehen bis zum Abhaken da, danach überfällig; am Tag des Abhakens mit Haken, später nicht mehr; nach 7 Tagen aus den Listen
$t0 = (int)strtotime('2026-11-23 09:00:00');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'Zu spät', 'ziel' => 'alle', 'intervall' => 'einmal', 'faellig' => '2026-11-20'], $t0), 'Vergangenheit'), 'einmalig: Fälligkeit nicht in der Vergangenheit');
$ein = Aufgaben::speichern(0, ['titel' => 'Toner bestellen', 'ziel' => 'alle', 'intervall' => 'einmal', 'faellig' => '2026-11-25'], $t0);
$ea = Aufgaben::aufgabe($ein);
check($ea['start'] === '2026-11-25' && Aufgaben::intervallText($ea) === 'einmalig' && Aufgaben::zeitraum($ea, '2026-11-22') === null
    && Aufgaben::zeitraum($ea, '2026-11-30') === ['schluessel' => 'einmal', 'von' => '2026-11-23', 'bis' => '2026-11-25'], 'einmalig: ein Zeitraum vom Anlegen bis zur Fälligkeit');
$finde = static fn(string $tag) => array_values(array_filter(Aufgaben::anstehend(null, $tag), fn($x) => (int)$x['id'] === $ein))[0] ?? null;
check($finde('2026-11-23')['gruppe'] === 'woche' && $finde('2026-11-23')['rest'] === 2 && !$finde('2026-11-23')['ueberfaellig'], 'einmalig: vor der Fälligkeit unter „Diese Woche“');
check($finde('2026-11-25')['gruppe'] === 'heute' && !$finde('2026-11-25')['ueberfaellig'], 'einmalig: am Fälligkeitstag unter „Heute“');
check($finde('2026-11-27')['gruppe'] === 'heute' && $finde('2026-11-27')['ueberfaellig'] && $finde('2026-11-27')['rest'] === 0, 'einmalig: danach überfällig, bleibt stehen');
$v = Aufgaben::versaeumt(7, '2026-11-27');
check(count(array_filter($v['liste'], fn($x) => (int)$x['id'] === $ein)) === 1 && !array_filter(Aufgaben::versaeumt(7, '2026-12-20')['liste'], fn($x) => (int)$x['id'] === $ein), 'einmalig: im Versäumten nur im Fenster um die Fälligkeit');
$t1 = (int)strtotime('2026-11-27 10:00:00');
check(Aufgaben::abhaken($ein, $anna, $t1)['neu'] && $finde('2026-11-27')['erledigt']['login'] === 'anna' && !$finde('2026-11-27')['ueberfaellig'], 'einmalig: abgehakt, am selben Tag mit Haken');
check($finde('2026-11-28') === null && Aufgaben::einmaligeErledigt()[$ein] === $t1 && Aufgaben::aufgabe($ein) !== null, 'einmalig: am nächsten Tag nicht mehr in „Mein Tag“, in den Listen noch da');
Aufgaben::anstehend(null, '2026-12-04');
check(Aufgaben::aufgabe($ein) !== null, 'einmalig: genau 7 Tage lang noch in den Listen');
Aufgaben::anstehend(null, '2026-12-05');
check(Aufgaben::aufgabe($ein) === null && count(array_filter(Aufgaben::verlauf(3000), fn($x) => $x['titel'] === 'Toner bestellen')) === 1, 'einmalig: nach 7 Tagen aus den Listen, Verlauf bleibt');

// Mustervorlagen: übernehmen, nichts doppelt, Messwert-Aufgaben mit Sollbereich
$vor = count(Aufgaben::liste());
check(fehler(fn() => PraxisherzTasks\Muster::uebernehmen('gibtsnicht', 'alle'), 'gibt es nicht') && fehler(fn() => PraxisherzTasks\Muster::uebernehmen('labor', 'platz:999'), 'Gilt für') && count(Aufgaben::liste()) === $vor, 'Muster: falsche Angaben legen nichts an');
$erg = PraxisherzTasks\Muster::uebernehmen('impfstoffe', "funktion:$impf");
$mt = array_values(array_filter(Aufgaben::liste(), fn($x) => $x['titel'] === 'Kühlschrank Impfstoffe: Temperatur ablesen'))[0] ?? null;
check($erg['neu'] + $erg['vorhanden'] === 3 && $erg['neu'] >= 2 && $mt && (int)$mt['mess'] === 1 && $mt['einheit'] === '°C' && (float)$mt['soll_min'] === 2.0 && (float)$mt['soll_max'] === 8.0 && $mt['art'] === 'funktion', 'Muster übernommen, Messwert mit Sollbereich');
check(PraxisherzTasks\Muster::uebernehmen('impfstoffe', "funktion:$impf") === ['neu' => 0, 'vorhanden' => 3] && PraxisherzTasks\Muster::uebernehmen('impfstoffe', 'alle')['neu'] === 3, 'Muster: am selben Ort nicht doppelt, an anderem Ort neu');
foreach (PraxisherzTasks\Muster::VORLAGEN as $mk => $mv) foreach ($mv['aufgaben'] as $m) check(isset(Aufgaben::INTERVALLE[$m[1]]) && mb_strlen($m[0]) <= 120 && $m[1] !== 'tage' && $m[1] !== 'einmal', "Muster $mk: gültige Aufgabe " . $m[0]);

// Pinnwand: Notizen je Arbeitsplatz, bleiben bis zum Abhaken
check(fehler(fn() => PraxisherzTasks\Notizen::anlegen(999, 'x', $anna), 'Arbeitsplatz') && fehler(fn() => PraxisherzTasks\Notizen::anlegen($empfang, '  ', $anna), 'fehlt'), 'Notiz: Arbeitsplatz und Text nötig');
$n1 = PraxisherzTasks\Notizen::anlegen($empfang, 'Toner fast leer, Ersatz bestellt.', $anna, time() - 3600);
$n2 = PraxisherzTasks\Notizen::anlegen($empfang, 'Schlüssel liegt im Fach.', $anna);
$of = PraxisherzTasks\Notizen::offen();
check(array_column($of[$empfang], 'id') == [$n1, $n2] && !isset($of[$labor]) && PraxisherzTasks\Notizen::anzahl() === 2, 'offene Notizen je Arbeitsplatz, älteste zuerst');
PraxisherzTasks\Notizen::erledigen($n1, ['login' => 'ben', 'name' => 'Ben Beispiel']);
check(fehler(fn() => PraxisherzTasks\Notizen::erledigen($n1, $anna), 'schon abgehakt') && PraxisherzTasks\Notizen::anzahl() === 1 && PraxisherzTasks\Notizen::erledigt()[0]['erledigt_name'] === 'Ben Beispiel', 'abgehakt: verschwindet, bleibt im Verlauf');
Speicher::pdo()->exec('UPDATE notizen SET erledigt = ' . (time() - 40 * 86400) . " WHERE id = $n1");
PraxisherzTasks\Notizen::anlegen($labor, 'Techniker kommt Donnerstag.', $anna);
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM notizen WHERE id = $n1")->fetchColumn() === 0, 'alte abgehakte Notizen werden gelöscht');

// Geräteakte: PDF-Dokumente
$pdf = "%PDF-1.4\n% erfundenes Beispiel\n";
check(fehler(fn() => Geraete::dokumentSpeichern($steri, 'x.pdf', 'kein PDF', $anna), 'Nur PDF') && fehler(fn() => Geraete::dokumentSpeichern($steri, 'x.pdf', '', $anna), 'leer')
    && fehler(fn() => Geraete::dokumentSpeichern(99999, 'x.pdf', $pdf, $anna), 'gibt es nicht') && fehler(fn() => Geraete::dokumentSpeichern($steri, 'x.pdf', '%PDF-' . str_repeat('a', Geraete::DOK_MAX), $anna), 'zu groß'), 'Dokument: nur PDF, nicht leer, Gerät vorhanden, Größe');
$d1 = Geraete::dokumentSpeichern($steri, 'C:\\Ablage\\Bedienungs<anleitung>.PDF', $pdf, $anna);
$liste = Geraete::dokumente($steri);
$dd = Geraete::dokument($d1);
check(count($liste) === 1 && $liste[0]['titel'] === 'Bedienungs<anleitung>' && (int)$liste[0]['groesse'] === strlen($pdf) && $dd && file_get_contents($dd['pfad']) === $pdf && preg_match('#/dokumente/[0-9a-f]{64}\.pdf$#', $dd['pfad']) === 1
    && (fileperms($dd['pfad']) & 0777) === 0600, 'Dokument gespeichert: Titel ohne Pfad und Endung, Datei unter Prüfsumme, nur für das Modul lesbar');
$d2 = Geraete::dokumentSpeichern($steri, 'Kopie.pdf', $pdf, $anna);
check(Geraete::dokumentLoeschen($d1) === $steri && is_file($dd['pfad']) && Geraete::dokument($d1) === null, 'gleiche Datei zweimal: beim ersten Löschen bleibt sie');
Geraete::dokumentLoeschen($d2);
check(!is_file($dd['pfad']) && Geraete::dokumente($steri) === [] && fehler(fn() => Geraete::dokumentLoeschen($d2), 'gibt es nicht'), 'letzter Verweis gelöscht: Datei weg');
$q = PraxisherzTasks\Qr::matrix('https://praxis.example.org/tasks/geraete?geraet=1');
check(count($q) >= 21 && count($q) === count($q[0]) && $q[0][0] === true && str_starts_with(PraxisherzTasks\Qr::svg('x'), '<svg'), 'QR-Code für das Etikett');

// Fälligkeit im Zeitraum und Vorlauf (Wunsch des Nutzers 01.12.2026)
$basis = ['n' => 0, 'start' => '', 'wochentage' => '12345', 'erstellt' => 0];
$dg = static fn(array $a, string $tag) => Aufgaben::durchgang($a + $basis, $tag);
check($dg(['intervall' => 'quartal'], '2026-11-28') === ['schluessel' => '2026-Q4', 'von' => '2026-10-01', 'bis' => '2026-12-31', 'ende' => '2026-12-31'], 'ohne Wahl wie bisher: ganzer Zeitraum, fällig am Ende');
$q2 = ['intervall' => 'quartal', 'f_monat' => 2, 'f_tag' => 15, 'vorlauf' => 7];
check($dg($q2, '2026-11-07') === ['schluessel' => '2026-Q3', 'von' => '2026-08-08', 'bis' => '2026-08-15', 'ende' => '2026-11-07'] && $dg($q2 + ['erstellt' => strtotime('2026-09-01')], '2026-11-07') === null,
    'Quartal, fällig 15. im 2. Monat, 7 Tage vorher: am 7.11. noch der Q3-Durchgang (nur wenn die Aufgabe damals schon bestand)');
check($dg($q2, '2026-11-08') === ['schluessel' => '2026-Q4', 'von' => '2026-11-08', 'bis' => '2026-11-15', 'ende' => '2027-02-07'], 'ab 8.11. sichtbar, fällig 15.11., bleibt bis zum nächsten Durchgang');
check($dg($q2, '2027-02-07')['schluessel'] === '2026-Q4' && $dg($q2, '2027-02-08')['schluessel'] === '2027-Q1', 'nächster Durchgang ersetzt den alten erst mit seinem Vorlauf');
$q1 = ['intervall' => 'quartal', 'f_monat' => 1, 'f_tag' => 1, 'vorlauf' => 14];
check($dg($q1, '2026-12-18') === ['schluessel' => '2027-Q1', 'von' => '2026-12-18', 'bis' => '2027-01-01', 'ende' => '2027-03-17'] && $dg($q1, '2026-12-17')['schluessel'] === '2026-Q4', 'Vorlauf reicht ins vorige Quartal');
check($dg(['intervall' => 'monat', 'f_tag' => 31], '2026-02-10')['bis'] === '2026-02-28' && $dg(['intervall' => 'monat', 'f_tag' => 10, 'vorlauf' => 3], '2026-02-06')['schluessel'] === '2026-01' && $dg(['intervall' => 'monat', 'f_tag' => 10, 'vorlauf' => 3], '2026-02-07')['von'] === '2026-02-07', 'Monat: Tag 31 im Februar = letzter Tag; Vorlauf');
check($dg(['intervall' => 'woche', 'f_tag' => 3, 'vorlauf' => 2], '2026-11-23') === ['schluessel' => '2026-W48', 'von' => '2026-11-23', 'bis' => '2026-11-25', 'ende' => '2026-11-29'], 'Woche: fällig Mittwoch, ab Montag sichtbar');
check($dg(['intervall' => 'jahr', 'f_monat' => 3, 'f_tag' => 31, 'vorlauf' => 30], '2026-03-01')['bis'] === '2026-03-31' && $dg(['intervall' => 'jahr', 'f_monat' => 3, 'f_tag' => 31, 'vorlauf' => 30, 'erstellt' => strtotime('2026-01-05')], '2026-02-28') === null, 'Jahr: fällig 31. März, 30 Tage vorher');
check($dg(['intervall' => 'halbjahr', 'f_monat' => 6, 'f_tag' => 0], '2026-06-01')['bis'] === '2026-06-30' && $dg(['intervall' => 'halbjahr'], '2026-08-01')['schluessel'] === '2026-H2', 'Halbjahr');
$tg = ['intervall' => 'tage', 'n' => 14, 'start' => '2026-11-02', 'vorlauf' => 3];
check($dg($tg, '2026-11-11') === null && $dg($tg, '2026-11-12')['bis'] === '2026-11-15' && $dg($tg, '2026-11-26')['schluessel'] === 'T2026-11-16', 'alle 14 Tage mit Vorlauf');
check(Aufgaben::faelligText(['intervall' => 'quartal'] + $q2) === 'fällig 15. im 2. Monat des Quartals, sichtbar 1 Woche vorher' && Aufgaben::faelligText(['intervall' => 'quartal']) === ''
    && Aufgaben::faelligText(['intervall' => 'jahr', 'f_monat' => 3, 'f_tag' => 31, 'vorlauf' => 14]) === 'fällig am 31. März, sichtbar 2 Wochen vorher', 'Fälligkeit in Worten');
$t9 = (int)strtotime('2026-11-01 08:00:00');
check(fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'monat', 'vorlauf' => '28'], $t9), 'höchstens 27') && fehler(fn() => Aufgaben::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'monat', 'vorlauf' => 'bald'], $t9), 'Zahl'), 'Vorlauf: Grenze je Intervall');
$hyg = Aufgaben::speichern(0, ['titel' => 'Hygieneplan prüfen', 'ziel' => 'alle', 'intervall' => 'quartal', 'f_monat_quartal' => '2', 'f_tag' => '15', 'vorlauf' => '7', 'f_wochentag' => '3'], $t9);
$ha = Aufgaben::aufgabe($hyg);
check((int)$ha['f_monat'] === 2 && (int)$ha['f_tag'] === 15 && (int)$ha['vorlauf'] === 7, 'Fälligkeit gespeichert (Monatsfeld je Intervall)');
$fh = static fn(string $tag) => array_values(array_filter(Aufgaben::anstehend(null, $tag), fn($x) => (int)$x['id'] === $hyg))[0] ?? null;
check($fh('2026-11-07') === null && $fh('2026-11-08')['gruppe'] === 'spaeter' && $fh('2026-11-08')['rest'] === 7 && $fh('2026-11-12')['gruppe'] === 'woche' && $fh('2026-11-15')['gruppe'] === 'heute', 'Mein Tag: erst mit Vorlauf, dann nach Fälligkeit gruppiert');
check($fh('2026-11-20')['ueberfaellig'] && $fh('2026-11-20')['gruppe'] === 'heute' && !array_filter(Aufgaben::versaeumt(7, '2026-11-20')['liste'], fn($x) => (int)$x['id'] === $hyg), 'nach der Fälligkeit überfällig, aber noch nicht versäumt');
check(fehler(fn() => Aufgaben::abhaken($hyg, $anna, (int)strtotime('2026-11-05 09:00:00')), 'nicht an'), 'vor dem Vorlauf nicht abhakbar');
check(Aufgaben::abhaken($hyg, $anna, (int)strtotime('2026-11-20 09:00:00'))['neu'] && !$fh('2026-11-20')['ueberfaellig'], 'verspätet abgehakt');
check(count(array_filter(Aufgaben::versaeumt(7, '2027-05-12')['liste'], fn($x) => (int)$x['id'] === $hyg)) === 1, 'Q1-Durchgang ohne Haken: versäumt, sobald Q2 erscheint');
Aufgaben::loeschen($hyg);

// Umstellung einer Datenbank von Version 1 (beta.1 bis beta.3) auf die aktuelle Version: Spalten für Messwert und Notiz, Tabelle Einstellungen
$alt = Speicher::pdo();
foreach (['aufgaben' => ['mess', 'einheit', 'soll_min', 'soll_max', 'f_monat', 'f_tag', 'vorlauf', 'pflicht'], 'erledigt' => ['wert', 'abweichung', 'notiz'], 'plaetze' => ['farbe']] as $tab => $spalten) foreach ($spalten as $sp) $alt->exec("ALTER TABLE $tab DROP COLUMN $sp");
$alt->exec('DROP TABLE einstellungen');
// Wochenplan und Tageswahl in der alten Form (ohne Zeitfenster), keine Zeitfenster und kein Wochenraster
$alt->exec('DROP TABLE zeitfenster');
$alt->exec('DROP TABLE einteilung');
$alt->exec('DROP TABLE plan');
$alt->exec('DROP TABLE wahl');
$alt->exec('CREATE TABLE plan (login TEXT NOT NULL, wochentag INTEGER NOT NULL, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, wochentag))');
$alt->exec('CREATE TABLE wahl (login TEXT NOT NULL, datum TEXT NOT NULL, platz INTEGER NOT NULL REFERENCES plaetze(id) ON DELETE CASCADE, PRIMARY KEY (login, datum))');
$alt->exec("INSERT INTO plan VALUES ('anna', 2, $labor)");
$alt->exec("INSERT INTO wahl VALUES ('anna', '2026-11-30', $empfang)");
$alt->exec('DROP TABLE notizen');
$alt->exec('DROP TABLE dokumente');
foreach (['ablauf_werte', 'ablauf_laeufe', 'ablauf_schritte', 'ablaeufe', 'bestellungen', 'vorrat', 'vorrat_codes', 'artikel', 'lieferanten', 'artikelgruppen', 'lagerorte'] as $t) $alt->exec("DROP TABLE $t");
$alt->exec('PRAGMA user_version = 1');
$vorher = (int)$alt->query('SELECT COUNT(*) FROM erledigt')->fetchColumn();
unset($alt);
Speicher::zuruecksetzen();
$neu = Speicher::pdo();
check((int)$neu->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION && (int)$neu->query('SELECT COUNT(*) FROM lagerorte')->fetchColumn() === 2 && (int)$neu->query('SELECT COUNT(*) FROM artikel')->fetchColumn() === 0 && (int)$neu->query('SELECT COUNT(*) FROM notizen')->fetchColumn() === 0 && (int)$neu->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === 0 && (int)$neu->query('SELECT COUNT(*) FROM erledigt WHERE wert IS NULL AND abweichung = 0 AND notiz = \'\'')->fetchColumn() === $vorher
    && (int)$neu->query('SELECT COUNT(*) FROM ablauf_laeufe')->fetchColumn() === 0 && (int)$neu->query('SELECT COUNT(*) FROM aufgaben WHERE pflicht = 1')->fetchColumn() > 0
    && $neu->query('SELECT login, wochentag, fenster, platz FROM plan')->fetchAll() === [['login' => 'anna', 'wochentag' => 2, 'fenster' => 0, 'platz' => $labor]]
    && $neu->query('SELECT login, datum, fenster, platz FROM wahl')->fetchAll() === [['login' => 'anna', 'datum' => '2026-11-30', 'fenster' => 0, 'platz' => $empfang]]
    && (int)$neu->query('SELECT COUNT(*) FROM aufgaben WHERE mess = 0 AND vorlauf = 0 AND f_monat = 0')->fetchColumn() > 0 && Aufgaben::meldeAdressen() === [], 'Datenbank von Version 1 umgestellt, Einträge bleiben');

// „Alle n Tage“: Haken gelten nur für ihren Durchgang – auch wenn Beginn oder Abstand später geändert werden
$tz = static fn(string $tag): int => (int)strtotime($tag . ' 09:00:00');
$filter = Aufgaben::speichern(0, ['titel' => 'Wasserfilter wechseln', 'ziel' => 'alle', 'intervall' => 'tage', 'n' => '14', 'start' => '2026-09-01'], $tz('2026-09-01'));
$ft = static fn(string $tag) => array_values(array_filter(Aufgaben::anstehend(null, $tag), fn($x) => (int)$x['id'] === $filter))[0] ?? null;
check(Aufgaben::abhaken($filter, $anna, $tz('2026-09-02'))['neu'] && Aufgaben::abhaken($filter, $anna, $tz('2026-09-16'))['neu'] && $ft('2026-09-17')['erledigt'] !== null, 'alle 14 Tage: zwei Durchgänge abgehakt');
check(!Aufgaben::abhaken($filter, $ben, $tz('2026-09-17'))['neu'], 'alle 14 Tage: im selben Durchgang kein zweiter Haken');
Aufgaben::speichern($filter, ['titel' => 'Wasserfilter wechseln', 'ziel' => 'alle', 'intervall' => 'tage', 'n' => '14', 'start' => '2026-12-01'], $tz('2026-11-30'));
check($ft('2026-12-01') !== null && $ft('2026-12-01')['erledigt'] === null && $ft('2026-12-16')['erledigt'] === null, 'neuer Beginn: alte Haken gelten nicht für die neuen Durchgänge');
$neu = Aufgaben::abhaken($filter, $ben, $tz('2026-12-02'));
check($neu['neu'] && $ft('2026-12-03')['erledigt']['name'] === 'Ben Beispiel' && $ft('2026-12-15')['erledigt'] === null, 'neuer Beginn: neuer Haken wird angenommen und gilt nur für seinen Durchgang');
Aufgaben::speichern($filter, ['titel' => 'Wasserfilter wechseln', 'ziel' => 'alle', 'intervall' => 'tage', 'n' => '10', 'start' => '2026-12-05'], $tz('2026-12-03'));
check($ft('2026-12-05')['erledigt'] === null && Aufgaben::abhaken($filter, $anna, $tz('2026-12-05'))['neu'], 'neuer Abstand und Beginn: Durchgang ist offen');
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM erledigt WHERE aufgabe = $filter")->fetchColumn() === 4, 'frühere Haken bleiben im Verlauf');

// Umstellung der Haken (DB 18): ohne doppelten Schlüssel, Inhalt, Verlauf und „schon abgehakt“ wie vorher
$p = Speicher::pdo();
$p->exec("CREATE TABLE alt (aufgabe INTEGER NOT NULL REFERENCES aufgaben(id) ON DELETE CASCADE, periode TEXT NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, kuerzel TEXT NOT NULL, zeit INTEGER NOT NULL, wert REAL,
    abweichung INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', PRIMARY KEY (aufgabe, periode))");
$p->exec('INSERT INTO alt SELECT * FROM erledigt');
$p->exec('DROP TABLE erledigt');
$p->exec('ALTER TABLE alt RENAME TO erledigt');
$p->exec('CREATE INDEX erledigt_zeit ON erledigt (zeit)');
$p->exec("INSERT INTO erledigt SELECT $filter, 'X' || value, 'ben', 'Ben Beispiel', 'BB', " . (time() - 5000) . " + value, value / 7.0, value % 2, 'Notiz ' || value FROM json_each('[" . implode(',', range(1, 300)) . "]')");
$haken = fn(): array => [Speicher::pdo()->query('SELECT * FROM erledigt ORDER BY aufgabe, periode')->fetchAll(), Aufgaben::verlauf(1100, 2000), Aufgaben::anstehend(null, '2026-12-06')];
$vorher = $haken();
$p->exec('PRAGMA user_version = 17');
unset($p);
Speicher::zuruecksetzen();
check($haken() == $vorher && count($vorher[0]) > 300, 'Haken nach der Umstellung anders');
check(str_contains((string)Speicher::pdo()->query("SELECT sql FROM sqlite_master WHERE name = 'erledigt'")->fetchColumn(), 'WITHOUT ROWID')
    && !Speicher::pdo()->query("SELECT 1 FROM sqlite_master WHERE name LIKE 'sqlite_autoindex_erledigt%'")->fetchColumn(), 'Schlüssel liegt noch doppelt');
check(!Aufgaben::abhaken($filter, $ben, $tz('2026-12-05'))['neu'], 'nach der Umstellung: kein zweiter Haken im selben Durchgang');
check(str_contains(implode(' ', array_column(Speicher::pdo()->query("EXPLAIN QUERY PLAN SELECT * FROM erledigt WHERE aufgabe = 1 AND periode = 'x'")->fetchAll(), 'detail')), 'PRIMARY KEY'), 'Suche nach Aufgabe und Zeitraum ohne Verzeichnis');
Speicher::pdo()->exec("DELETE FROM erledigt WHERE periode LIKE 'X%'");
Speicher::pdo()->prepare('DELETE FROM aufgaben WHERE id = ?')->execute([$filter]);
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM erledigt WHERE aufgabe = $filter")->fetchColumn() === 0, 'Haken gelöschter Aufgaben bleiben liegen');

// Einrichtungs-Überblick
$u = Aufgaben::ueberblick();
check(count($u) === 3 && $u[0]['state'] === 'done' && $u[2]['state'] === 'done' && !array_filter($u, fn($x) => empty($x['optional'])), 'Überblick: alles optional');
echo "tasks: in Ordnung\n";
