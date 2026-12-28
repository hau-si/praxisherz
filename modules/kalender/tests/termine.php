<?php
declare(strict_types=1);
// Freie Zeiten, Vergeben, Verlegen, Absagen, Stand, Angaben. Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Angaben, Belegt, Frei, Oeffnung, Pflege, Speicher, T2medSperre, Tagesplan, Tagessperre, Terminarten, Termine, Terminzeiten, Zeit};

$dir = einrichten();
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
$heute = '2027-01-12';
$uhren = static fn(string $art, string $tag, int $ohne = 0): array => array_column(array_filter(Frei::tag($art, $tag, Oeffnung::paket($k), $ohne)['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr');
$gruende = static fn(string $art, string $tag): array => array_values(array_unique(array_column(Frei::tag($art, $tag, Oeffnung::paket($k))['plaetze'], 'grund')));
$neu = static fn(string $tag, string $u, array $mehr = [], string $art = 'akut'): int => Termine::vergeben($k, $mehr + ['terminart' => $art, 'tag' => $tag, 'uhr' => $u, 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Ina']], 'Carla Muster')['id'];

// ---- Anfangs leer: eine Terminart, keine Zeiten
check(array_column(Terminarten::liste(), 'name') === ['Akuttermin'] && Terminarten::zeitenText('akut') === '' && $uhren('akut', $heute) === [] && Frei::naechste('akut', []) === [], 'mitgeliefert ohne Zeiten');
check(count(Terminarten::anliegen('akut')) === 13 && T2medSperre::hinweis() === '', 'Anlässe da, nichts in T2med zu sperren');
scheitert(fn() => $neu($heute, '10:00'), Belegt::class, 'ohne Zeiten keine Vergabe');

// ---- Zeiten eintragen
foreach (['10-9' => 'Ende', '10' => 'nicht verstanden', '10:03-11' => '5-Minuten', '8-10, 9-11' => 'überschneiden', '25-26' => 'Ende', '10-10:03' => '5-Minuten'] as $falsch => $wort)
    check(str_contains(scheitert(fn() => Terminarten::zeitenSpeichern($k, 'akut', ['mo' => (string)$falsch]), InvalidArgumentException::class, "Zeit $falsch"), $wort), "Zeit „{$falsch}“");
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(Terminarten::zeitenText('akut') === 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', Terminarten::zeitenText('akut'));
check(str_contains(T2medSperre::hinweis(), 'Mo Di Do Fr 10:00–11:00'), 'Hinweis: in T2med sperren');
T2medSperre::bestaetigen();
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(T2medSperre::hinweis() === '', 'gleiche Zeiten gespeichert: nichts zu sperren');
$a = $uhren('akut', $heute);
check(count($a) === 12 && $a[0] === '10:00' && end($a) === '10:55' && count($uhren('akut', '2027-01-13')) === 12 && $uhren('akut', '2027-01-16') === [], 'zwölf Plätze zu 5 Minuten, Mittwoch 8–9, Samstag keine');
check(Terminarten::ausserhalb(Oeffnung::paket($k), 'akut') === [], 'innerhalb der Sprechzeiten');
$d = json_decode((string)file_get_contents("$dir/arbeitsplatz/terminzeiten.json"), true);
check($d['format'] === 1 && $d['arten'][0]['tage']['mi'] === ['08:00-09:00'] && !isset($d['arten'][0]['tage']['sa']) && $d['arten'][0]['dauer'] === 5, 'Terminzeiten für die Basis');

// ---- Vergeben: verschlüsselt, belegt genau sein Kästchen, derselbe Klick zweimal ergibt einen Termin
$kennung = str_repeat('c', 32);
$in = ['kennung' => $kennung, 'terminart' => 'akut', 'beginn' => (string)uhr($heute, '10:05'), 'patient' => MAX, 'handy' => '0151 23456789', 'anliegen' => ['1', '3'], 'anlass' => 'seit Sonntag', 'rezept' => '1', 'au' => '1', 'au_ab' => '11.01.2027', 'au_tage' => '3'];
$e = Termine::vergeben($k, $in, 'Carla Muster');
check($e['neu'] && $e['hinweise'] === [] && !Termine::vergeben($k, $in, 'Carla Muster')['neu'] && kaestchen() === 1, 'zweimal derselbe Klick');
$t = Termine::eins($k, $e['id']);
check($t['uhr'] === '10:05' && $t['name'] === 'Mustermann, Max' && array_column($t['anliegen'], 'name') === ['Erkältung oder Husten', 'Fieber'] && $t['handy'] === '+4915123456789' && $t['handy_von'] === 'team' && $t['rezept'] && !$t['beratung']
    && Angaben::auText($t['au']) === 'AU ab 11.01. für 3 Tage (bis 13.01.)', 'Angaben lesbar');
// Nächster Termin für die Auswertung: nur Nummer und Tag, geschrieben nur bei einer Änderung oder nach einem Tag
$kal = \PraxisherzKalender\NaechsteTermine::class; $kal::$austausch = "$dir/kein"; check(!$kal::schreiben($k), 'ohne Auswertung nichts'); mkdir("$dir/austausch-aw"); $kal::$austausch = "$dir/austausch-aw"; $f = "$dir/austausch-aw/termine.json";
check(!$kal::schreiben($k, 900) && !is_file($f), 'ohne Wunsch der Auswertung nichts'); touch("$dir/austausch-aw/gewuenscht");
check($kal::schreiben($k, 1000) && json_decode((string)file_get_contents($f), true)['termine'] === (($nn = ltrim((string)(MAX['nummer'] ?? ''), '0')) !== '' ? [$nn => $heute] : []), 'Nummer und Tag: ' . file_get_contents($f));
check(!preg_match('/Muster|10:05|akut/', (string)file_get_contents($f)) && !$kal::schreiben($k, 2000) && $kal::schreiben($k, 1000 + 86400) && (fileperms($f) & 0777) === 0660, 'nichts weiter, nicht doppelt'); unlink("$dir/austausch-aw/gewuenscht"); check(!$kal::schreiben($k) && !is_file($f), 'nicht mehr gewünscht: Datei weg');
$roh = file_get_contents("$dir/daten/kalender.db") . @file_get_contents("$dir/daten/kalender.db-wal");
foreach (['Mustermann', '1970-04-01', '23456789', 'seit Sonntag', '2027-01-11'] as $klar) check(!str_contains($roh, $klar), "im Klartext gespeichert: $klar");
// Vier Ziffern stehen auch einmal zufällig in einem Prüfwert oder verschlüsselten Text: Die Patientennummer darf nirgends für sich stehen und in keinem Feld der ganze Inhalt sein
check(!preg_match('/(?<![A-Za-z0-9+\/=_-])4711(?![A-Za-z0-9+\/=_-])/', $roh), 'Patientennummer im Klartext gespeichert');
foreach (Speicher::zeilen("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $x) foreach (Speicher::zeilen('SELECT * FROM "' . $x['name'] . '"') as $z) foreach ($z as $feld => $wert) check(ltrim((string)$wert, '0') !== '4711', "Patientennummer steht in $x[name].$feld");
check(!in_array('10:05', $uhren('akut', $heute), true) && in_array('10:00', $uhren('akut', $heute), true), 'nur 10:05 belegt');
check(str_contains(scheitert(fn() => $neu($heute, '10:05'), Belegt::class, 'doppelt'), 'nicht mehr frei'), 'Gegenbeispiel 1: doppelt abgelehnt');
check(kaestchen() === 1 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'nichts Halbes übrig');
check(str_contains(Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => '10:00', 'patient' => ['nummer' => '04711'] + MAX], 'x')['hinweise'][0], 'schon einen Termin: Di 12.01., 10:05 Uhr'), 'zweiter Termin: nur Hinweis');
scheitert(fn() => $neu($heute, '10:20', ['patient' => ['vorname' => 'Max']]), InvalidArgumentException::class, 'ohne Nachnamen');
scheitert(fn() => $neu($heute, '10:20', ['handy' => '08921234567']), InvalidArgumentException::class, 'Festnetz');
scheitert(fn() => $neu($heute, '10:20', ['anliegen' => [999]]), InvalidArgumentException::class, 'unbekannter Anlass');

// ---- AU: höchstens 3 Tage vorher, 1 bis 14 Tage, auch beim Verlegen
foreach ([['2027-01-08', 3], ['2027-01-13', 3], ['2027-01-12', 0], ['2027-01-12', 15], ['', 3], ['2027-02-30', 3]] as [$ab, $tage]) scheitert(fn() => Angaben::au($ab, $tage, $heute), InvalidArgumentException::class, "AU ab $ab für $tage");
check(Angaben::auBis(Angaben::au('2027-01-09', 14, $heute)) === '2027-01-22' && Angaben::auBis(['ab' => '2027-03-27', 'tage' => 3]) === '2027-03-29', 'AU-Grenzen, auch über die Zeitumstellung');
$id = $neu($heute, '10:30', ['au' => 1, 'au_ab' => '2027-01-12', 'au_tage' => 2]);
$v = Termine::verlegen($k, $id, ['tag' => '2027-01-15', 'uhr' => '10:00'], 'x');
check($v['hinweise'] === [] && Termine::eins($k, $v['id'])['au'] === ['ab' => '2027-01-12', 'tage' => 2], '3 Tage später passt die AU noch');
$v = Termine::verlegen($k, $v['id'], ['tag' => '2027-01-18', 'uhr' => '10:00'], 'x');
$t = Termine::eins($k, $v['id']);
check(count($v['hinweise']) === 1 && $t['au'] === null && $t['au_fragen'], '6 Tage später: AU entfernt und nachzufragen');
scheitert(fn() => Termine::verlegen($k, $v['id'], ['tag' => '2027-01-11', 'uhr' => '10:00', 'einschieben' => 1], 'x'), InvalidArgumentException::class, 'nicht in die Vergangenheit');
Termine::absagen($k, $v['id'], 'x');
check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$v['id']]) === 0, 'abgesagt gibt frei');

// ---- Gegenbeispiel 2: Eingeschobenes schützt seine Zeit, belegt aber nur, was noch frei ist
$ein = $neu('2027-01-14', '10:00', ['einschieben' => 1]);                                            // 10:00 ist schon vergeben
check(Termine::eins($k, $ein)['eingeschoben'] && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$ein]) === 0, 'doppelt eingeschoben');
$ein = $neu('2027-01-14', '11:00', ['einschieben' => 1]);                                            // außerhalb der Terminzeiten
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-12'] + WOCHE);
check(!in_array('11:00', $uhren('akut', '2027-01-14'), true) && in_array('11:05', $uhren('akut', '2027-01-14'), true), 'Eingeschobenes ist nicht noch einmal normal zu haben');
scheitert(fn() => $neu('2027-01-14', '11:00'), Belegt::class, 'Gegenbeispiel 2');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$e = null;
try { $neu('2027-01-14', '14:00'); } catch (Belegt $e) { }
check($e instanceof Belegt && $e->einschieben && !$e->mehr, 'Rückfrage „einschieben?“ möglich');
scheitert(fn() => $neu('2027-01-14', '14:03', ['einschieben' => 1]), InvalidArgumentException::class, 'nur 5-Minuten-Schritte');

// ---- Schließung, stundenweise Schließung, Feiertag, Sonderöffnung
verbinden($dir, [['id' => 'a', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-01-18', 'bis' => '2027-01-22', 'zeiten' => [], 'stunden' => []],
    ['id' => 'b', 'art' => 'geschlossen', 'titel' => 'Teamsitzung', 'von' => '2027-01-26', 'bis' => '2027-01-26', 'zeiten' => [], 'stunden' => ['10:30-12:00']],
    ['id' => 'c', 'art' => 'sonder', 'titel' => 'Sonderöffnung', 'von' => '2027-01-28', 'bis' => '2027-01-28', 'zeiten' => ['10:15-10:45'], 'stunden' => []],
    ['id' => 'd', 'art' => 'sonder', 'titel' => 'Sonderöffnung', 'von' => '2027-01-29', 'bis' => '2027-01-29', 'zeiten' => ['10:00-11:00'], 'stunden' => []]], [['datum' => '2027-01-25', 'name' => 'Erfundener Feiertag'], ['datum' => '2027-01-29', 'name' => 'Noch ein Feiertag']]);
check($uhren('akut', '2027-01-19') === [] && $gruende('akut', '2027-01-19') === ['Praxisurlaub'], 'Schließung: keine Termine, mit Grund');
check($uhren('akut', '2027-01-26') === ['10:00', '10:05', '10:10', '10:15', '10:20', '10:25'] && in_array('Teamsitzung', $gruende('akut', '2027-01-26'), true), 'stundenweise geschlossen');
check($uhren('akut', '2027-01-25') === [] && Tagesplan::tag($k, '2027-01-25')['zu'] === 'Erfundener Feiertag', 'Feiertag');
check($uhren('akut', '2027-01-28') === ['10:15', '10:20', '10:25', '10:30', '10:35', '10:40'], 'Sonderöffnung: nur die Schnittmenge');
check($uhren('akut', '2027-01-29') === [], 'Feiertag geht vor Sonderöffnung');
scheitert(fn() => $neu('2027-01-19', '10:00'), Belegt::class, 'Vergabe im Praxisurlaub');
$e = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-19', 'uhr' => '10:00', 'einschieben' => 1, 'patient' => ['nachname' => 'Beispiel']], 'x');
check(str_contains($e['hinweise'][0], 'Praxisurlaub') && Termine::klaeren($k) === [], 'bewusst eingeschoben: Hinweis, aber nichts zu klären');
Termine::absagen($k, $e['id'], 'x');
check(array_column(Frei::naechste('akut', Oeffnung::paket($k), 1, '2027-01-18'), 'tag') === ['2027-01-26'] && Tagesplan::naechsterTag($k, '2027-01-15') === '2027-01-26', 'nächster freier Tag nach Urlaub und Feiertag');
check(array_column(Frei::naechste('akut', Oeffnung::paket($k), 2, '2027-01-12', 'nm'), 'uhr') === [], 'nur nachmittags: nichts');
// Schließung nachträglich: Gebuchtes bleibt, das Team bekommt einen Hinweis
verbinden($dir);
$id = $neu('2027-02-02', '10:00');
check(Termine::klaeren($k) === [], 'nichts zu klären: ' . json_encode(Termine::klaeren($k)));
verbinden($dir, [['id' => 'a', 'art' => 'geschlossen', 'titel' => 'Fortbildung', 'von' => '2027-02-02', 'bis' => '2027-02-02', 'zeiten' => [], 'stunden' => []]]);
check(Termine::klaeren($k) === [['id' => $id, 'tag' => '2027-02-02', 'uhr' => '10:00', 'grund' => 'Fortbildung', 'art' => 'zu', 'grad' => 2, 'wer' => 0, 'platz' => 0]] && Termine::eins($k, $id)['stand'] === 'gebucht', 'nachträglich geschlossen: nur Hinweis');
verbinden($dir);
Terminarten::zeitenSpeichern($k, 'akut', ['di' => '8-9'] + WOCHE);
check(in_array($id, array_column(Termine::klaeren($k), 'id'), true) && Termine::klaeren($k)[0]['grund'] === 'Nicht mehr in den Terminzeiten', 'Zeiten geändert: nur Hinweis');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ---- Zeitumstellung: 28.03.2027 fehlt 2–3 Uhr, 31.10.2027 gibt es 2–3 Uhr zweimal
Terminarten::zeitenSpeichern($k, 'akut', ['so' => '1-4'] + WOCHE);
Zeit::$jetzt = uhr('2027-03-01', '09:00');
$u = $uhren('akut', '2027-03-28');
check(count($u) === 23 && in_array('01:50', $u, true) && !array_filter($u, static fn(string $x): bool => $x >= '01:55' && $x < '03:00') && in_array('03:00', $u, true), 'Beginn der Sommerzeit: ' . implode(' ', $u));
$u = $uhren('akut', '2027-10-31');
check(!array_filter($u, static fn(string $x): bool => $x >= '01:55' && $x < '03:00') && in_array('03:00', $u, true), 'Ende der Sommerzeit: ' . implode(' ', $u));
check(count($uhren('akut', '2027-04-04')) === 36, 'eine Woche später normal');
scheitert(fn() => $neu('2027-03-28', '02:30', ['einschieben' => 1]), Belegt::class, 'nicht vorhandene Uhrzeit');
$id = $neu('2027-03-28', '03:00');
check(Termine::eins($k, $id)['uhr'] === '03:00' && !in_array('03:00', $uhren('akut', '2027-03-28'), true), 'nach der Umstellung stimmt die Uhrzeit');
// Lange Termine über die Umstellung hinweg: 1 bis 3 Uhr sind an diesen Tagen eine bzw. drei Stunden, nicht zwei
$lang = Terminarten::speichern($k, '', ['name' => 'Langzeit', 'dauer' => '120', 'takt' => '60']);
Terminarten::zeitenSpeichern($k, $lang, ['so' => '1-6']);
check($uhren($lang, '2027-04-04') === ['01:00', '02:00', '03:00', '04:00'] && !in_array('01:00', $uhren($lang, '2027-03-28'), true) && !in_array('01:00', $uhren($lang, '2027-10-31'), true) && in_array('04:00', $uhren($lang, '2027-10-31'), true), 'zwei Stunden sind zwei Stunden: ' . implode(' ', $uhren($lang, '2027-10-31')));
Terminarten::speichern($k, $lang, ['aktiv' => '']);
Termine::absagen($k, $id, 'x');
Zeit::$jetzt = uhr($heute, '09:00');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ---- Zweite Terminart mit 30 Minuten, nur über die Einstellungen angelegt
$gross = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => '30', 'hinweis' => 'Bitte Versichertenkarte mitbringen.']);
Terminarten::zeitenSpeichern($k, $gross, ['di' => '10-12']);
check($uhren($gross, '2027-01-19') === ['10:00', '10:30', '11:00', '11:30'], 'alle 30 Minuten');
check(!in_array('10:00', $uhren($gross, $heute), true) && in_array('10:30', $uhren($gross, $heute), true), '10:05 belegt auch 10:00 bis 10:30');
$g = $neu('2027-01-19', '10:30', [], $gross);
check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$g]) === 6 && $uhren('akut', '2027-01-19') === ['10:00', '10:05', '10:10', '10:15', '10:20', '10:25'], 'sechs Kästchen; Akut nur davor frei');
$plan = Tagesplan::tag($k, '2027-01-19');
check(array_column(array_filter($plan['zeilen'], static fn(array $z): bool => $z['typ'] === 'termin'), 'art_name') === ['Vorsorge'] && $plan['zeilen'][0]['arten'] === ['akut', $gross] && $plan['zahlen']['offen'] === 1, 'beide Arten in einer Liste');
foreach ([['name' => 'X', 'dauer' => 7], ['name' => 'X', 'dauer' => 245], ['name' => '', 'dauer' => 10], ['name' => 'akuttermin', 'dauer' => 10], ['name' => 'Blut', 'dauer' => 10, 'hinweis' => 'Ihre Blutabnahme']] as $falsch) scheitert(fn() => Terminarten::speichern($k, '', $falsch), InvalidArgumentException::class, 'Terminart ' . json_encode($falsch));
check(!preg_match("/'akut'|\"akut\"|Akuttermin/", implode('', array_map(static fn(string $f): string => (string)preg_replace('#//.*|/\*.*?\*/#s', '', (string)file_get_contents($f)), array_filter(glob(dirname(__DIR__) . '/{src,lib,public}/*.php', GLOB_BRACE), static fn(string $f): bool => basename($f) !== 'Speicher.php')))), '„Akut“ fest im Programm');

// ---- Puffer
Terminarten::speichern($k, $gross, ['puffer_nach' => '10', 'takt' => '30']);
check($uhren($gross, '2027-01-26') === ['10:00', '10:30', '11:00', '11:30'], 'Puffer: am leeren Tag alle Zeiten');
$g2 = $neu('2027-01-26', '10:30', [], $gross);
check($uhren($gross, '2027-01-26') === ['11:30'], '10 Minuten danach bleiben frei: ' . implode(' ', $uhren($gross, '2027-01-26')));
Termine::absagen($k, $g2, 'x');
Terminarten::speichern($k, $gross, ['puffer_nach' => '0', 'takt' => '']);

// ---- Dauer geändert bei vorhandenen Terminen: Uhrzeit und Länge bleiben, Neues passt sich ein
$t = $neu('2027-01-26', '10:15');
Terminarten::speichern($k, 'akut', ['dauer' => '10']);
check(Termine::eins($k, $t)['dauer'] === 5 && $uhren('akut', '2027-01-26') === ['10:00', '10:20', '10:30', '10:40', '10:50'], 'vorhandener 10:15 bleibt 5 Minuten: ' . implode(' ', $uhren('akut', '2027-01-26')));
$zehn = $neu('2027-01-26', '10:20');
Terminarten::speichern($k, 'akut', ['dauer' => '5']);
check(Termine::eins($k, $zehn)['dauer'] === 10 && !array_intersect(['10:15', '10:20', '10:25'], $uhren('akut', '2027-01-26')) && count($uhren('akut', '2027-01-26')) === 9, 'zurück auf 5: der lange belegt weiter beide Kästchen');
Termine::absagen($k, $zehn, 'x'); Termine::zurueckholen($k, $zehn, 'x');
check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$zehn]) === 2, 'zurückgeholt mit seiner alten Länge');

// ---- Gegenbeispiel 4: höchstens zwei je Zeitraum; das Team darf bewusst mehr
Terminarten::zeitenSpeichern($k, $gross, ['mo' => '8-11'], 2);
$da = 0;
foreach (['08:00', '08:30', '09:00', '09:30', '10:00', '10:30'] as $u) try { $letzte = $neu('2027-01-18', $u, [], $gross); $da++; } catch (Belegt $e) { check($e->mehr, 'Höchstzahl als Grund'); }
check($da === 2 && Speicher::zahl('SELECT COUNT(*) FROM kontingent') === 2, 'Gegenbeispiel 4');
$mehr = $neu('2027-01-18', '10:00', ['mehr' => 1], $gross);
check(Speicher::zahl('SELECT COUNT(*) FROM kontingent') === 2 && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$mehr]) === 6, 'bewusst mehr: ohne Nummer, aber geschützt');
$v = Termine::verlegen($k, $letzte, ['tag' => '2027-01-18', 'uhr' => '09:00'], 'x');
check(Speicher::zahl('SELECT COUNT(*) FROM kontingent WHERE termin = ?', [$v['id']]) === 1, 'Verlegen im vollen Zeitraum: die eigene Nummer zählt nicht mit');
Termine::absagen($k, $v['id'], 'x');
scheitert(fn() => $neu('2027-01-18', '08:30', [], $gross), Belegt::class, 'es sind noch zwei da: der bewusst zusätzliche zählt mit');
Termine::absagen($k, $mehr, 'x');
$neu('2027-01-18', '08:30', [], $gross);
// Höchstzahl erst danach eingetragen: Die schon vergebenen zählen mit
$neu('2027-02-15', '08:00', ['mehr' => 1], $gross); $neu('2027-02-15', '08:30', ['mehr' => 1], $gross); $neu('2027-02-15', '09:00', ['mehr' => 1], $gross);
Terminarten::zeitenSpeichern($k, $gross, ['mo' => '8-11'], null); Terminarten::zeitenSpeichern($k, $gross, ['mo' => '8-11'], 3);
check($uhren($gross, '2027-02-15') === [], 'Höchstzahl 3 nachträglich, drei sind vergeben: ' . implode(' ', $uhren($gross, '2027-02-15')));
Terminarten::zeitenSpeichern($k, $gross, ['mo' => '8-11'], 4);
check(count($uhren($gross, '2027-02-15')) === 3, 'mit 4 ist wieder etwas frei');

// ---- Gegenbeispiel 5: um 10 Minuten verschieben (überlappt sich selbst); scheitert es, bleibt der alte
Terminarten::zeitenSpeichern($k, $gross, ['mo' => '8-11', 'di' => '10-12']);
Terminarten::speichern($k, $gross, ['takt' => '5']);
$alt = $neu('2027-02-09', '10:00', [], $gross);
$fremd = $neu('2027-02-09', '11:00', [], $gross);
scheitert(fn() => Termine::verlegen($k, $alt, ['tag' => '2027-02-09', 'uhr' => '10:40'], 'x'), Belegt::class, 'überlappt einen fremden Termin');
check(Termine::eins($k, $alt)['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$alt]) === 6, 'gescheitert: alles beim Alten');
$v = Termine::verlegen($k, $alt, ['tag' => '2027-02-09', 'uhr' => '10:10', 'fassung' => 1], 'Carla Muster');
check(Termine::eins($k, $alt)['stand'] === 'verlegt' && Termine::eins($k, $v['id'])['uhr'] === '10:10' && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin IN (?, ?)', [$alt, $v['id']]) === 6, 'Gegenbeispiel 5: Tausch in einem Schritt');
scheitert(fn() => Termine::verlegen($k, $alt, ['tag' => '2027-02-09', 'uhr' => '11:30'], 'x'), InvalidArgumentException::class, 'Gegenbeispiel 7: zweimal verlegen');
scheitert(fn() => Termine::verlegen($k, $v['id'], ['tag' => '2027-02-09', 'uhr' => '11:30', 'fassung' => 1], 'x'), InvalidArgumentException::class, 'alte Anzeige');
check(Termine::verlegenZurueck($k, $v['id'], 'x') === $alt && Termine::eins($k, $alt)['uhr'] === '10:00' && Termine::eins($k, $v['id']) === null && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$alt]) === 6, 'Verlegung zurückgenommen');
$v = Termine::verlegen($k, $alt, ['tag' => '2027-02-09', 'uhr' => '11:30'], 'x');
$neu('2027-02-09', '10:00', [], $gross);
scheitert(fn() => Termine::verlegenZurueck($k, $v['id'], 'x'), Belegt::class, 'alte Zeit inzwischen vergeben');
check(Termine::eins($k, $v['id'])['stand'] === 'gebucht', 'dann bleibt die Verlegung');

// ---- Gegenbeispiele 3 und 6 für spätere Stufen: Die Datenbank selbst lehnt es ab
$db = Speicher::pdo();
$pers = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM personen ORDER BY id LIMIT 2'), 'id'));
$sql = static fn(string $s, array $w = []) => fn() => Speicher::tun($s, $w);
Speicher::tun("INSERT INTO rueckfragen(id, person, stand) VALUES(1, ?, 'offen')", [$pers[1]]);
$sperre = static fn(int $p, string $bis) => $sql("INSERT INTO sperren(person, rueckfrage, von, bis, begruendung, wer) VALUES(?, 1, '2027-01-12', ?, 'mehrfach nicht da', 'anna')", [$p, $bis]);
scheitert($sperre($pers[1], '2027-04-12'), PDOException::class, 'Gegenbeispiel 3: Rückfrage noch offen');
Speicher::tun("UPDATE rueckfragen SET stand = 'fertig', ergebnis = 'sperren', wer = 'anna'");
scheitert($sperre($pers[0], '2027-04-12'), PDOException::class, 'Gegenbeispiel 3: Rückfrage eines anderen');
scheitert($sperre($pers[1], '2099-01-01'), PDOException::class, 'Gegenbeispiel 3: länger als 12 Monate');
$sperre($pers[1], '2027-04-12')();
Speicher::tun('DELETE FROM sperren'); Speicher::tun('DELETE FROM rueckfragen');
$angebot = static fn(int $p) => $sql("INSERT INTO warteliste(person, terminart, angebot, stand) VALUES(?, 'akut', ?, 'angeboten')", [$p, $fremd]);
$angebot($pers[0])();
scheitert($angebot($pers[1]), PDOException::class, 'Gegenbeispiel 6: dieselbe Zeit zwei Wartenden');
Speicher::tun('DELETE FROM warteliste');
scheitert($sql("INSERT INTO zellen VALUES(1, 0, 1, 'termin', 999999)"), PDOException::class, 'Kästchen ohne Termin (Fremdschlüssel eingeschaltet)');

// ---- Stand
$id = $neu($heute, '10:15');
scheitert(fn() => Termine::stand($k, $id, 'nicht_erschienen', 'x'), InvalidArgumentException::class, 'vor der Uhrzeit');
scheitert(fn() => Termine::stand($k, $zehn, 'da', 'x'), InvalidArgumentException::class, 'an einem anderen Tag');
Termine::stand($k, $id, 'da', 'x');
scheitert(fn() => Termine::absagen($k, $id, 'x'), InvalidArgumentException::class, 'wer da ist, wird nicht abgesagt');
Zeit::$jetzt += 600;
Termine::stand($k, $id, 'fertig', 'x');
$t = Termine::eins($k, $id);
check($t['stand'] === 'fertig' && Zeit::uhrVon($t['da']) === '09:00' && Zeit::uhrVon($t['fertig']) === '09:10', 'Uhrzeiten vermerkt');
Termine::standZurueck($k, $id, 'x');
check(Termine::eins($k, $id)['stand'] === 'da' && Termine::eins($k, $id)['fertig'] === 0, 'zurück auf „ist da“');
Zeit::$jetzt = uhr($heute, '10:40');
$weg = $neu($heute, '10:40');
Termine::stand($k, $weg, 'nicht_erschienen', 'x');
check(!in_array('10:40', $uhren('akut', $heute), true) && $gruende('akut', $heute) !== [] && Speicher::zahl('SELECT COUNT(*) FROM zaehler') === 0, 'nicht erschienen: nur vermerkt, nichts gezählt');
check(!in_array('10:30', $uhren('akut', $heute), true) && in_array('10:45', $uhren('akut', $heute), true), 'Vergangenes ist nicht mehr frei');

// ---- Zurückholen nach dem Absagen
Zeit::$jetzt = uhr($heute, '09:00');
$x = $neu('2027-02-04', '10:00'); $y = $neu('2027-02-04', '10:05'); $z = $neu('2027-02-04', '10:10');
foreach ([$x, $z] as $i) Termine::absagen($k, $i, 'x');
check(Termine::eins($k, $x)['stand'] === 'abgesagt' && Termine::eins($k, $y)['stand'] === 'gebucht', 'nur diese beiden');
check(count(Termine::amTag($k, '2027-02-04')) === 1 && count(Termine::amTag($k, '2027-02-04', true)) === 3, 'Abgesagte nur auf Wunsch');
Termine::zurueckholen($k, $x, 'x');
$neu('2027-02-04', '10:10');
scheitert(fn() => Termine::zurueckholen($k, $z, 'x'), Belegt::class, 'Zeit inzwischen vergeben');
check(Termine::eins($k, $x)['stand'] === 'gebucht' && Termine::eins($k, $z)['stand'] === 'abgesagt', 'zurückgeholt');

// ---- Anlässe: benutzte werden nur ausgeschaltet
check(Terminarten::anliegenLoeschen(1) === false && Terminarten::anliegenLoeschen(2) === true && count(Terminarten::anliegen('akut')) === 11, 'Anlass löschen');
check(Terminarten::anliegenSpeichern(0, ['name' => 'Ohrenschmerzen', 'terminart' => 'akut', 'symbol' => 'schmerz']) > 0, 'Anlass anlegen');

// ---- Alle Kästchen gehören zu offenen Terminen
check(Speicher::zahl("SELECT COUNT(*) FROM zellen z JOIN termine t ON t.id = z.termin WHERE t.stand IN ('abgesagt', 'verlegt')") === 0 && Speicher::zahl("SELECT COUNT(*) FROM kontingent z JOIN termine t ON t.id = z.termin WHERE t.stand IN ('abgesagt', 'verlegt')") === 0, 'keine verwaisten Kästchen');
// ---- Dasselbe Formular noch einmal: nur derselbe Klick ist nichts Neues, sonst ginge still ein Termin verloren
$formular = ['terminart' => 'akut', 'tag' => '2027-02-18', 'uhr' => '10:00', 'patient' => MAX, 'kennung' => str_repeat('ab', 16)];
$eins = Termine::vergeben($k, $formular, 'x');
check(Termine::vergeben($k, $formular, 'x')['id'] === $eins['id'], 'Doppelklick: ein Termin');
$zwei = Termine::vergeben($k, ['uhr' => '10:20', 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Jonas']] + $formular, 'x');
check($zwei['neu'] && count(Termine::amTag($k, '2027-02-18')) === 2 && Termine::eins($k, $zwei['id'])['name'] === 'Beispiel, Jonas', 'altes Formular für jemand anderen');
scheitert(fn() => Termine::vergeben($k, ['patient' => ['nachname' => 'Beispiel', 'vorname' => 'Jonas']] + $formular, 'x'), Belegt::class, 'altes Formular, dieselbe Zeit, anderer Patient');
Termine::absagen($k, $eins['id'], 'x');
check(Termine::vergeben($k, $formular, 'x')['neu'] && count(Termine::amTag($k, '2027-02-18')) === 2, 'nach der Absage wieder vergeben');

// ---- Patientennummer gehört inzwischen jemand anderem: Der frühere Termin behält seinen Namen
$anna = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-02-19', 'uhr' => '10:00', 'patient' => ['nummer' => '4800', 'nachname' => 'Muster', 'vorname' => 'Anna', 'geburtsdatum' => '1950-01-01']], 'x')['id'];
$nora = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-02-19', 'uhr' => '10:05', 'patient' => ['nummer' => '4800', 'nachname' => 'Beispiel', 'vorname' => 'Nora', 'geburtsdatum' => '1990-01-01']], 'x')['id'];
check(Termine::eins($k, $anna)['name'] === 'Muster, Anna' && Termine::eins($k, $nora)['name'] === 'Beispiel, Nora', 'Nummer neu vergeben: ' . Termine::eins($k, $anna)['name']);
Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-02-19', 'uhr' => '10:10', 'patient' => ['nummer' => '4800', 'nachname' => 'Beispiel-Neu', 'vorname' => 'Nora', 'geburtsdatum' => '1990-01-01']], 'x');
check(Termine::eins($k, $nora)['name'] === 'Beispiel-Neu, Nora', 'gleicher Mensch, neuer Name: überall der neue');

// ---- Nummern gelöschter Termine kommen nie wieder (alte Seite an einem anderen PC)
$v = Termine::verlegen($k, $nora, ['tag' => '2027-02-19', 'uhr' => '10:30'], 'x')['id'];
Termine::verlegenZurueck($k, $v, 'x');
check($neu('2027-02-19', '10:40') > $v, 'Nummer eines zurückgenommenen Termins wieder benutzt');

// ---- Zwei ändern gleichzeitig die Angaben: Der Zweite überschreibt nichts still
$f = Termine::eins($k, $nora)['fassung'];
Termine::angabenAendern($k, $nora, ['notiz' => 'Kommt mit Rollstuhl', 'fassung' => (string)$f], 'x');
scheitert(fn() => Termine::angabenAendern($k, $nora, ['rezept' => 1, 'fassung' => (string)$f], 'y'), InvalidArgumentException::class, 'alte Anzeige');
check(Termine::eins($k, $nora)['notiz'] === 'Kommt mit Rollstuhl', 'Notiz bleibt');

// ---- Tag für neue Termine gesperrt: nichts frei, überall; vergebene bleiben, bewusst einschieben, zurückholen und verlegen gehen weiter
$do = '2027-03-04';
$da = $neu($do, '10:00');
$weg = $neu($do, '10:05'); Termine::absagen($k, $weg, 'x');
$davor = count($uhren('akut', $do));
$naechste = Frei::naechste('akut', Oeffnung::paket($k), 1, $do)[0]['tag'];
check($davor === 11 && $naechste === $do, "vorher frei: $davor $naechste");
check(Tagessperre::setzen($do, true, 'Carla Muster') && !Tagessperre::setzen($do, true, 'x') && Speicher::zeile('SELECT wer FROM tage WHERE tag = ?', [$do])['wer'] === 'Carla Muster', 'gesperrt, einmal');
check($uhren('akut', $do) === [] && in_array(Tagessperre::GRUND, $gruende('akut', $do), true) && in_array('belegt', $gruende('akut', $do), true), 'nichts mehr frei: ' . json_encode($gruende('akut', $do)));
check(Frei::naechste('akut', Oeffnung::paket($k), 1, $do)[0]['tag'] === '2027-03-05', 'nächster freier Termin: ein anderer Tag');
$plan = Tagesplan::tag($k, $do);
check($plan['sperre'] && $plan['zahlen']['frei'] === 0 && count($plan['zeilen']) === 1 && Tagesplan::woche($k, $do)[3]['zahlen']['frei'] === 0, 'Tag und Woche');
try { $neu($do, '10:10'); check(false, 'am gesperrten Tag vergeben'); } catch (Belegt $e) { check(str_contains($e->getMessage(), Tagessperre::GRUND) && $e->einschieben && !$e->mehr, $e->getMessage()); }
scheitert(fn() => $neu($do, '10:10', ['mehr' => 1]), Belegt::class, '„Höchstzahl überschreiten“ hilft nicht über die Sperre');
$fr = $neu('2027-03-05', '10:00');
scheitert(fn() => Termine::verlegen($k, $fr, ['tag' => $do, 'uhr' => '10:15'], 'x'), Belegt::class, 'dorthin verlegen');
$ein = $neu($do, '10:10', ['einschieben' => 1]);
check(Termine::eins($k, $ein)['eingeschoben'] && Termine::klaeren($k) === array_values(array_filter(Termine::klaeren($k), static fn(array $t): bool => $t['tag'] !== $do)), 'bewusst eingeschoben, nichts zu klären');
Termine::zurueckholen($k, $weg, 'x');
check(Termine::eins($k, $weg)['stand'] === 'gebucht' && Termine::verlegen($k, $da, ['tag' => '2027-03-05', 'uhr' => '10:05'], 'x')['id'] > 0, 'zurückholen und wegverlegen');
check(Tagessperre::setzen($do, false, 'x') && count($uhren('akut', $do)) === 10, 'aufgehoben: ' . count($uhren('akut', $do)));
// Ein leerer gesperrter Tag ist kein „nächster Termintag“
Tagessperre::setzen('2027-03-11', true, 'x');
check(Tagesplan::naechsterTag($k, '2027-03-10') === '2027-03-12' && Tagessperre::stand() === '2027-03-11', 'nächster Termintag');
scheitert(fn() => Tagessperre::setzen('2027-01-11', true, 'x'), InvalidArgumentException::class, 'Vergangenes');
$jetzt = Zeit::$jetzt; Zeit::$jetzt = uhr('2027-03-12', '03:00'); Pflege::loeschen(); Zeit::$jetzt = $jetzt;
check(Speicher::zahl('SELECT COUNT(*) FROM tage') === 0, 'Pflege räumt vergangene Sperren weg');

// ---- Alle Kästchen gehören noch zu offenen Terminen
check(Speicher::zahl("SELECT COUNT(*) FROM zellen z JOIN termine t ON t.id = z.termin WHERE t.stand IN ('abgesagt', 'verlegt')") === 0, 'keine verwaisten Kästchen am Ende');
echo "Kalender: freie Zeiten, Vergeben, Verlegen, Absagen und Angaben in Ordnung.\n";
