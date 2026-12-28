<?php
declare(strict_types=1);
// Regeln je Patient: für wen eine Terminart ist, Höchstzahl je Quartal, „Bitte ansprechen“, Online-Sperre nur nach einem Gespräch. Alles nur Hinweise für das Team, ab Werk aus.
// Dass es außen immer gleich aussieht, prüft online_gleich.php. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, EinstAnsicht, Klaeren, Pflege, Regeln, RegelnAnsicht, Speicher, TagAnsicht, Terminarten, Termine, VergebenAnsicht, Zaehler, Zeit};

$dir = einrichten(); mkdir("$dir/patienten"); mkdir("$dir/meldungen"); verbinden($dir);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender,absagen_alle,einstellen,sperren']);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
foreach ([['4711', 'Max', 'Mustermann', '1970-04-01', 'gesetzlich'], ['4712', 'Erika', 'Beispiel', '2012-06-30', 'privat'], ['4713', 'Jonas', 'Probe', '1990-01-13', '']] as [$n, $v, $na, $g, $x]) Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $v, 'nachname' => $na, 'geburt' => $g, 'versicherung' => $x], 'patient');
Verzeichnis::zuruecksetzen();
$erika = ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburtsdatum' => '2012-06-30']; $jonas = ['nummer' => '4713', 'vorname' => 'Jonas', 'nachname' => 'Probe', 'geburtsdatum' => '1990-01-13']; $fremd = ['nummer' => '', 'vorname' => 'Karin', 'nachname' => 'Neu', 'geburtsdatum' => '1960-01-01'];
Ansicht::$r = ['kalender' => true, 'einstellen' => true, 'sperren' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$V = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => '20']); Terminarten::zeitenSpeichern($k, $V, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
$neu = static fn(string $tag, string $uhr, array $p): array => $tun(['aktion' => 'vergeben', 'terminart' => $V, 'beginn' => (string)uhr($tag, $uhr), 'patient' => $p]);
$hin = static fn(array $p, string $tag = '', string $art = ''): string => implode(' ', Regeln::hinweise($k, $p, $art ?: $V, $tag));

// ---- Ab Werk aus
check(Regeln::wert((array)Terminarten::eine($V)) === 'alle' && $hin(MAX) === '' && $hin($fremd) === '' && Regeln::ansprechen() === [] && RegelnAnsicht::ansprechen($k) === '' && $neu('2027-01-12', '10:00', $fremd)[0] === 'Termin vergeben.', 'ohne Einstellung kein Hinweis');

// ---- Für wen: Es bleibt ein Hinweis, vergeben geht immer
$tun(['aktion' => 'art-patienten', 'art' => $V, 'bekannt' => '1', 'versicherung' => ['privat', 'x'], 'alter_von' => '18', 'alter_bis' => '', 'grenze' => []]);
check(Regeln::wert((array)Terminarten::eine($V)) === 'bekannte Patienten, Privat, ab 18 Jahren', Regeln::wert((array)Terminarten::eine($V)));
check($hin(MAX) === 'Diese Terminart ist für Privat. Hinterlegt ist Gesetzlich.', $hin(MAX));
check($hin($erika) === 'Alter passt nicht: 14 Jahre, gedacht ab 18.' && $hin($jonas) === 'Versicherung ist nicht hinterlegt. Bitte klären.' && $hin($fremd) === 'Diese Terminart ist nur für bekannte Patienten. Er steht so nicht im Verzeichnis.', $hin($erika) . $hin($jonas) . $hin($fremd));
$a = $neu('2027-01-13', '10:00', MAX);
check($a[0] === 'Termin vergeben. Diese Terminart ist für Privat. Hinterlegt ist Gesetzlich.', $a[0]);
check(VergebenAnsicht::auskunft($k, MAX, '', $V)['regeln'] === [$hin(MAX)] && str_contains(VergebenAnsicht::vergeben($k, $V, 0, ''), 'data-kal-regeln') && !str_contains(VergebenAnsicht::vergeben($k, 'akut', 0, ''), 'data-kal-regeln'), 'schon beim Wählen des Patienten');
// Geburtstag zählt am Tag des Termins
$tun(['aktion' => 'art-patienten', 'art' => $V, 'alter_von' => '37', 'alter_bis' => '40']);
check($hin($jonas, '2027-01-12') !== '' && $hin($jonas, '2027-01-13') === '', 'Alter am Tag des Termins');
foreach ([['alter_von' => '50', 'alter_bis' => '40'], ['alter_von' => '-1'], ['alter_bis' => '200'], ['grenze' => ['privat' => '100']], ['grenze' => ['privat' => 'x']]] as $falsch) scheitert(fn() => $tun(['aktion' => 'art-patienten', 'art' => $V] + $falsch), InvalidArgumentException::class, json_encode($falsch));
// Dringendes ist ausgenommen
scheitert(fn() => $tun(['aktion' => 'art-patienten', 'art' => 'akut', 'bekannt' => '1']), InvalidArgumentException::class, 'Akuttermin ohne Regeln');
Speicher::tun("UPDATE terminarten SET fuer_wen = '{\"bekannt\":1}' WHERE kennung = 'akut'");
check($hin($fremd, '', 'akut') === '' && !str_contains(EinstAnsicht::seite($k, 'akut'), 'Für welche Patienten') && str_contains($html = EinstAnsicht::seite($k, $V, 'patienten'), 'Für welche Patienten') && str_contains($html, 'rechtlich prüfen lassen. Weniger Termine'), 'Einstellung');

// ---- Höchstzahl je Quartal: nach dem Tag des Termins, über das Löschen hinweg
check(Regeln::quartal('2027-01-12') === ['2027-01-01', '2027-03-31'] && Regeln::quartal('2027-12-31') === ['2027-10-01', '2027-12-31'] && Regeln::quartal('2027-05-05') === ['2027-04-01', '2027-06-30'], 'Quartal');
$tun(['aktion' => 'art-patienten', 'art' => $V, 'grenze' => ['gesetzlich' => '1', 'privat' => '']]);
check($hin(MAX) === 'Das wäre der 2. Termin in diesem Quartal, vorgesehen ist einer.' && $hin(MAX, '2027-04-05') === '' && $hin($erika) === '' && $hin($jonas) === '', $hin(MAX));
$a = $neu('2027-01-14', '10:00', MAX); $zwei = Speicher::zahl('SELECT MAX(id) FROM termine');
check(str_contains($a[0], 'Das ist der 2. Termin in diesem Quartal'), $a[0]);
Termine::absagen($k, $zwei, 'x');
check(Regeln::imQuartal($k, MAX, $V, '2027-02-01') === 1, 'abgesagt zählt nicht');
Zeit::$jetzt = uhr('2027-02-10', '09:00'); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Regeln::imQuartal($k, MAX, $V, '2027-02-11') === 1 && Zaehler::fuer($k, MAX) === [], 'gelöscht und doch gezählt, ohne im Zähler zu stehen');
Zaehler::einschalten(); Zaehler::ausschalten();
check(Regeln::imQuartal($k, MAX, $V, '2027-02-11') === 1, 'Zähler aus: Höchstzahl bleibt');
Zeit::$jetzt = uhr('2027-04-01', '09:00'); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM zaehler') === 0, 'neues Quartal: weg');

// ---- Bitte ansprechen: nur mit Schwelle, nach dem Gespräch erst wieder, wenn etwas dazukommt
$person = Speicher::schreiben(fn() => Termine::person($k, MAX));
$fehlt = static function (string $tag) use ($person): void { static $n = 0; Speicher::tun("INSERT INTO zaehler(person, tag, was, terminart, termin_kennung) VALUES(?, ?, 'nicht_erschienen', 'akut', ?)", [$person, $tag, 'x' . $n++]); };
Zaehler::einschalten(); $fehlt('2027-03-01'); $fehlt('2027-03-08');
check(Regeln::ansprechen() === [], 'ohne Schwelle nichts');
scheitert(fn() => $tun(['aktion' => 'schwellen-speichern', 'nicht' => '21']), InvalidArgumentException::class, 'Schwelle');
$tun(['aktion' => 'schwellen-speichern', 'nicht' => '2', 'kurz' => '']);
check(Regeln::ansprechen() === [['person' => $person, 'nicht' => 2, 'kurz' => 0]] && str_contains($html = TagAnsicht::seite($k, '2027-04-01'), 'Bitte ansprechen') && str_contains($html, '2 × nicht erschienen') && str_contains($html, 'Online sperren'), 'Karte');
Ansicht::$r['sperren'] = false; check(!str_contains(RegelnAnsicht::ansprechen($k), 'Online sperren'), 'ohne Recht kein Sperren'); Ansicht::$r['sperren'] = true;
scheitert(fn() => Aktionen::tun(modul($dir), ['aktion' => 'online-sperren', 'id' => (string)$person], 'ben', 'Ben'), InvalidArgumentException::class, 'Recht sperren');
$tun(['aktion' => 'gesprochen', 'id' => (string)$person, 'gesprochen' => '1']);
check(Regeln::ansprechen() === [], 'besprochen');
$fehlt('2027-04-05'); check(Regeln::ansprechen() === [], 'einer allein genügt nicht'); $fehlt('2027-04-12'); check(count(Regeln::ansprechen()) === 1, 'zwei neue: wieder da');

// ---- Online-Sperre: nur nach dem Gespräch, mit Begründung und Frist
$sperre = ['aktion' => 'online-sperren', 'id' => (string)$person, 'gesprochen' => '1', 'begruendung' => 'Drei Termine ohne Absage versäumt', 'monate' => '3'];
foreach (['gesprochen' => '', 'begruendung' => 'kurz', 'monate' => '24'] as $f => $w) scheitert(fn() => $tun([$f => $w] + $sperre), InvalidArgumentException::class, "ohne $f");
scheitert(fn() => Speicher::tun("INSERT INTO sperren(person, rueckfrage, von, bis, begruendung, wer) VALUES(?, 99, '2027-04-01', '2027-05-01', 'ohne Rückfrage direkt', 'x')", [$person]), PDOException::class, 'auch die Datenbank verlangt das Gespräch');
$tun($sperre);
check(Regeln::gesperrt($k, MAX) !== null && Regeln::gesperrt($k, MAX)['bis'] === '2027-07-01' && Regeln::gesperrt($k, $erika) === null && $hin(MAX) !== '' && str_starts_with($hin(MAX), 'Online-Sperre bis ') && $hin(MAX, '', 'akut') === '', 'gesperrt; Akuttermine nie');
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM sperren'), JSON_UNESCAPED_UNICODE), 'versäumt') && str_contains(RegelnAnsicht::einstellung($k), 'Drei Termine ohne Absage'), 'Begründung nur verschlüsselt');
$t = Termine::vergeben($k, ['terminart' => $V, 'beginn' => uhr('2027-04-02', '10:00'), 'patient' => MAX], 'x')['id'];
Regeln::gebucht($k, $t); $z = array_values(array_filter(Klaeren::offen(), static fn(array $x): bool => $x['grund'] === 'regel'));
check(count($z) === 1 && str_starts_with(Klaeren::text($z[0]), 'Online-Sperre bis') && str_contains(TagAnsicht::seite($k, '2027-04-02'), 'So lassen'), 'online gebucht: „Bitte klären“');
$tun(['aktion' => 'sperre-aufheben', 'id' => (string)Regeln::gesperrt($k, MAX)['id']]);
check(Regeln::gesperrt($k, MAX) === null, 'aufgehoben');
Speicher::tun("UPDATE rueckfragen SET zeit = zeit - 100000"); $tun($sperre);
Zeit::$jetzt = uhr('2027-07-01', '09:00'); check(Regeln::gesperrt($k, MAX) === null && Regeln::sperren($k) === [], 'läuft von selbst ab');
Zeit::$jetzt = uhr('2028-07-05', '09:00'); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM sperren') === 0 && Speicher::zahl('SELECT COUNT(*) FROM rueckfragen') === 0 && Speicher::zahl('SELECT COUNT(*) FROM personen') === 0, 'nach einem Jahr gelöscht');
echo "Regeln je Patient: für wen, Höchstzahl je Quartal, Bitte ansprechen, Online-Sperre in Ordnung.\n";
