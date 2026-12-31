<?php
declare(strict_types=1);
// Modul qm: Teambesprechung – Migration, Termine nach Regel und Praxistagen, Vorschläge (Fehlerbuch ohne Namen, Befragung, Handbuch), Zusammenführen gleichzeitiger
// Eingaben, Aufgaben, Abschluss mit Rückgängig, Nachtrag, Lesestand, Suche, Meldungen an Aufgaben und Startseite. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzQm\{AufgabenModul, Befragung, Besprechung, Dokumente, Fehlerbuch, Gerueste, Speicher};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-besprechung-' . bin2hex(random_bytes(4));
foreach (['', '/personal', '/tasks', '/fragebogen'] as $d) mkdir($dir . $d, 0700);
Speicher::$data = $dir . '/daten';
Besprechung::$austausch = "$dir/personal";
AufgabenModul::$austausch = "$dir/tasks";
Befragung::$austausch = "$dir/fragebogen";
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$person = static fn(string $l, string $n): array => ['login' => $l, 'name' => $n, 'gruppen' => [], 'admin' => false, 'rechte' => ['lesen'], 'farbe' => 0, 'fehlt' => false, 'vertretung' => ''];
$leute = [$person('erika', 'Dr. med. Erika Beispiel'), $person('anna', 'Anna Muster'), $person('ben', 'Ben Beispiel'), $person('emil', 'Emil Muster')];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$um = static function (string $zeit): void { Besprechung::$jetzt = (int)strtotime($zeit); };
$titel = static fn(int $b): array => array_column(Besprechung::themen($b), 'titel');

// ---- Migration von Fassung 4 -------------------------------------------------------------------------------------------------
$pdo = Speicher::pdo();
$schema = static fn(PDO $p): array => $p->query("SELECT type, name, sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_NUM);
$soll = $schema($pdo);
foreach (['serien', 'themen', 'aufgaben', 'anwesend', 'lesen', 'nachtrag'] as $t) $pdo->exec("DROP TABLE besprechung_$t");
$pdo->exec('DROP TABLE team_danke; DROP TABLE team_fragen; DROP TABLE team_antworten; DROP TABLE team_held; DROP TABLE team_ziele; DROP TABLE team_steck; DROP TABLE team_vorrat;');      // Fassung 7
$pdo->exec('DROP TABLE dateien; DROP TABLE brett; DROP TABLE brett_gelesen; DROP TABLE diskussionen; DROP TABLE diskussion_beitraege; DROP TABLE umfragen; DROP TABLE umfrage_wahl; DROP TABLE umfrage_stimmen; DROP TABLE wissen; DROP TABLE markierungen; DROP TABLE gefaehrdungen; DROP TABLE gefaehrdung_punkte; DROP TABLE lektionen; DROP TABLE lektion_fragen; DROP TABLE lektion_nachweise; DROP TABLE pfade; DROP TABLE pfad_schritte; DROP TABLE pfad_personen; DROP TABLE wundauflagen; DROP TABLE t2vorlagen; ALTER TABLE dokumente DROP COLUMN bereiche; ALTER TABLE dokumente DROP COLUMN notfall');      // Fassung 6
$pdo->exec("DROP TABLE besprechungen; PRAGMA user_version = 4; INSERT INTO dokumente (titel, erstellt, geaendert, quelle) VALUES ('Teambesprechung am 01.10.2026', 1, 1, 'geruest:teambesprechung')");
unset($pdo);
Speicher::zuruecksetzen();
check($schema(Speicher::pdo()) === $soll && Dokumente::dokument(1)['titel'] === 'Teambesprechung am 01.10.2026', 'Umstellung von Fassung 4: gleiche Tabellen, altes Protokoll-Dokument unangetastet');
check(!isset(Gerueste::alle()['teambesprechung']), 'kein Gerüst mehr für neue Protokolle');
Speicher::pdo()->exec('DELETE FROM dokumente');

// ---- Termine: Regel, Schließtage, Praxisurlaub -------------------------------------------------------------------------------
Besprechung::$zeiten = ['stand' => 'a', 'woche' => ['sprech' => ['mo' => ['08:00-12:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []]],
    'ereignisse' => [['art' => 'urlaub', 'von' => '2026-12-28', 'bis' => '2027-01-01']]];
$um('2026-12-01 09:00');
$p = ['tag' => '2026-12-30', 'uhr' => '13:00', 'art' => 'monat', 'nr' => 'L', 'leitung' => 'erika', 'protokoll' => 'anna'];
foreach ([['uhr' => '25:00'], ['tag' => '2026-02-30'], ['art' => 'x'], ['nr' => '7'], ['nr' => ''], ['leitung' => 'fremd'], ['tag' => '2031-01-01']] as $falsch) wirft(static fn() => Besprechung::anlegen($falsch + $p, $leute), 'abgelehnt: ' . json_encode($falsch));
check(Besprechung::offene() === [], 'nichts angelegt');
$neu = Besprechung::anlegen($p, $leute);
$o = Besprechung::offene();
check(array_column($o, 'tag') === ['2027-01-04', '2027-01-27'] && array_column($o, 'plan') === ['2026-12-30', '2027-01-27'] && $neu === ['id' => $o[0]['id'], 'verschoben' => '2026-12-30'], 'letzter Mittwoch: im Urlaub auf den nächsten Praxistag, zwei Termine voraus');
check(Besprechung::regel((int)$o[0]['serie']) === 'jeden letzten Mittwoch' && $o[1]['leitung_name'] === 'Dr. med. Erika Beispiel' && $o[1]['protokoll'] === 'anna', 'Regel in Worten, Leitung und Protokoll');
Besprechung::$zeiten['ereignisse'] = []; Besprechung::$zeiten['stand'] = 'b';
Besprechung::pflege();
check(Besprechung::offene()[0]['tag'] === '2026-12-30', 'Schließung aufgehoben: Termin rückt zurück');
$serie = (int)$o[0]['serie'];
foreach ([['woche', '', '2026-12-02', ['2026-12-02', '2026-12-09'], 'jeden Mittwoch'], ['zweiwoche', '', '2026-12-02', ['2026-12-02', '2026-12-16'], 'alle 2 Wochen am Mittwoch'], ['quartal', '1', '2026-12-02', ['2026-12-02', '2027-03-03'], 'alle 3 Monate am ersten Mittwoch'],
    ['monat', '2', '2026-12-10', ['2026-12-10', '2027-01-14'], 'jeden zweiten Donnerstag'], ['monat', '1', '2026-12-10', ['2027-01-07', '2027-02-04'], 'jeden ersten Donnerstag']] as [$art, $nr, $ab, $sollTage, $text]) {
    Besprechung::anlegen(['art' => $art, 'nr' => $nr, 'tag' => $ab] + $p, $leute, $serie);
    $o = Besprechung::offene();
    $serie = (int)$o[0]['serie'];
    check(array_column($o, 'tag') === $sollTage && Besprechung::regel($serie) === $text, "$text: " . json_encode(array_column($o, 'tag')));
}
// Wöchentlich über zwei Wochen Praxisurlaub: danach nur eine, nicht drei am selben Tag
Besprechung::$zeiten['ereignisse'] = [['art' => 'urlaub', 'von' => '2026-12-07', 'bis' => '2026-12-22']];
Besprechung::anlegen(['art' => 'woche', 'tag' => '2026-12-09'] + $p, $leute, $serie);
check(array_column(Besprechung::offene(), 'tag') === ['2026-12-23', '2026-12-30'], 'nach dem Urlaub nur ein Termin: ' . json_encode(array_column(Besprechung::offene(), 'tag')));
// Schließung erst nachträglich eingetragen: Zwei wöchentliche Termine träfen auf denselben Tag. Einer bleibt und nimmt die Themen beider.
Besprechung::$zeiten['ereignisse'] = [];
$serie = (int)Besprechung::offene()[0]['serie'];
Besprechung::anlegen(['art' => 'woche', 'tag' => '2026-12-23'] + $p, $leute, $serie);
$zwei = Besprechung::offene();
Besprechung::vorschlagen('Vor Weihnachten', $anna, (int)$zwei[0]['id']); Besprechung::vorschlagen('Danach', $anna, (int)$zwei[1]['id']);
Besprechung::$zeiten = ['stand' => 'c', 'ereignisse' => [['art' => 'urlaub', 'von' => '2026-12-21', 'bis' => '2027-01-01']]] + Besprechung::$zeiten;
Besprechung::pflege();
$o = Besprechung::offene();
check(array_column($o, 'tag') === ['2027-01-04', '2027-01-06'] && $o[0]['id'] === $zwei[1]['id'] && !array_diff(['Vor Weihnachten', 'Danach'], $titel((int)$o[0]['id'])), 'nachträgliche Schließung: nie zwei am selben Tag, kein Thema verloren: ' . json_encode([array_column($o, 'tag'), $titel((int)$o[0]['id'])]));
Speicher::pdo()->exec('DELETE FROM besprechung_themen');
// Regel ändern, während heute schon eine Besprechung läuft: keine zweite für heute, und die laufende bleibt
$um('2027-01-04 13:10');
Besprechung::daSetzen((int)$o[0]['id'], 'ben', false, $leute);
Besprechung::anlegen(['art' => 'zweiwoche', 'tag' => '2027-01-04'] + $p, $leute, (int)$o[0]['serie']);
$o2 = Besprechung::offene();
check($o2[0]['id'] === $o[0]['id'] && array_column($o2, 'tag') === ['2027-01-04', '2027-01-18'] && Besprechung::regel((int)$o2[0]['serie']) === 'alle 2 Wochen am Montag', 'Regel geändert während der Besprechung: ' . json_encode(array_column($o2, 'tag')));
Speicher::pdo()->exec('DELETE FROM besprechung_anwesend');
$um('2026-12-01 09:00');
// Einzelner Termin am Feiertag rückt, Regel beenden nimmt künftige weg und behält Themen
$serie = (int)Besprechung::offene()[0]['serie'];
Besprechung::vorschlagen("Betriebsausflug\nWohin?", $anna);
check($titel((int)Besprechung::naechste()['id']) === ['Betriebsausflug'], 'Vorschlag steht beim nächsten Termin');
Besprechung::serieBeenden($serie);
check(Besprechung::offene() === [] && Besprechung::regel($serie) === '', 'Wiederholung beendet');
Besprechung::$zeiten['ereignisse'] = [['art' => 'feiertag', 'von' => '2026-12-03', 'bis' => '2026-12-03']];
$ein = Besprechung::anlegen(['art' => 'einmal', 'tag' => '2026-12-03'] + $p, $leute);
$b1 = $ein['id'];
check(Besprechung::eine($b1)['tag'] === '2026-12-04' && $ein['verschoben'] === '2026-12-03' && $titel($b1) === ['Betriebsausflug'], 'einzelner Termin am Feiertag rückt; wartendes Thema kommt mit');
Besprechung::$zeiten = ['stand' => 'd', 'ereignisse' => [['art' => 'urlaub', 'von' => '2026-12-03', 'bis' => '2026-12-04']]] + Besprechung::$zeiten; Besprechung::pflege();
check(Besprechung::eine($b1)['tag'] === '2026-12-07', 'einzelner Termin rückt auch bei nachträglicher Schließung');
Besprechung::aendern($b1, ['tag' => '2026-12-05', 'uhr' => '12:30', 'leitung' => 'ben', 'protokoll' => ''], $leute);
$b = Besprechung::eine($b1);
check($b['tag'] === '2026-12-05' && $b['uhr'] === '12:30' && $b['leitung_name'] === 'Ben Beispiel' && $b['protokoll'] === '', 'von Hand gesetzter Tag gilt (auch Samstag)');
Besprechung::absagen($b1);
check(Besprechung::offene() === [] && Besprechung::themen($b1) !== [], 'abgesagt');
Besprechung::absageZurueck($b1);
check(count(Besprechung::offene()) === 1 && $titel($b1) === ['Betriebsausflug'] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM besprechung_themen')->fetchColumn() === 1, 'Absage rückgängig, Thema nicht doppelt');
Besprechung::aendern($b1, ['tag' => '2026-12-02', 'uhr' => '13:00', 'leitung' => 'erika', 'protokoll' => 'anna'], $leute);
Besprechung::anlegen(['tag' => '2026-12-30'] + $p, $leute);

// ---- Vorschläge von selbst -----------------------------------------------------------------------------------------------------
Besprechung::$zeiten['ereignisse'] = [];
$um('2026-12-02 08:00');
$fehler = Fehlerbuch::eintragen(['art' => 'beinahe', 'bereich' => 'labor', 'tag' => '2026-12-01', 'text' => "Röhrchen fast verwechselt\nDas Etikett fehlte."], $anna, '2026-12-02');
$ohneNamen = Fehlerbuch::eintragen(['art' => 'fehler', 'bereich' => 'labor', 'tag' => '2026-12-01', 'text' => 'Probe zu spät', 'ohne' => '1'], $anna, '2026-12-02');
Fehlerbuch::team($fehler, true);
$frage = static fn(float $s): array => ['anzahl' => 20, 'schnitt' => $s, 'vor' => null, 'texte' => 0, 'quellen' => ['tablet' => 20, 'aushang' => 0, 'homepage' => 0, 'link' => 0], 'fragen' => ['warten' => ['n' => 20, 'schnitt' => $s, 'verteilung' => [5, 5, 5, 5]]]];
file_put_contents("$dir/fragebogen/befragung.json", json_encode(['format' => 1, 'an' => true, 'stand' => date('Y-m-d'), 'fragen' => [['id' => 'warten', 'text' => 'Wie zufrieden waren Sie mit der Wartezeit?']], 'zeit' => ['30' => $frage(2.7), '90' => $frage(2.7), '365' => $frage(2.7), 'alle' => $frage(2.7)], 'quartale' => []]));
Befragung::zieleSpeichern(['warten' => '3,0']);
$dok = Dokumente::anlegen(['titel' => 'Hygieneplan', 'ordner' => 0, 'tags' => '', 'inhalt' => '<p>x</p>'], $erika, '', $a = Besprechung::jetzt() - 86400);
Dokumente::vidieren($dok, $erika, 'EB', $a);
$alt = Dokumente::anlegen(['titel' => 'Altes Dokument', 'ordner' => 0, 'tags' => '', 'inhalt' => '<p>x</p>'], $erika, '', $a = Besprechung::jetzt() - 60 * 86400);
Dokumente::vidieren($alt, $erika, 'EB', $a);
check(Besprechung::vorschlaege(Besprechung::eine($b1)) === 0 && Besprechung::vorschlaege(Besprechung::eine($b1)) === 0, 'keine weiteren Dokumente');
$t = Besprechung::themen($b1);
check(array_column($t, 'titel') === ['Betriebsausflug', 'Röhrchen fast verwechselt', 'Wie zufrieden waren Sie mit der Wartezeit?', 'Hygieneplan'], 'Vorschläge je einmal: ' . json_encode(array_column($t, 'titel'), JSON_UNESCAPED_UNICODE));
check($t[0]['unter'] === 'vorgeschlagen von Anna Muster' && $t[0]['text'] === 'Wohin?' && $t[1]['unter'] === 'Beinahefehler · Labor · 01.12.2026' && $t[2]['unter'] === 'Patientenbefragung · 2,7 bei Ziel 3,0' && $t[3]['link'] === '/dokument/' . $dok, 'Unterzeilen und Links');
$zeile = Speicher::pdo()->query("SELECT * FROM besprechung_themen WHERE quelle = 'fehler'")->fetch();
check($zeile['titel'] === '' && $zeile['text'] === '' && $zeile['name'] === '' && $zeile['login'] === '', 'Fehlerbuch: weder Text noch Name in der Themenliste gespeichert');
$zweiter = Besprechung::naechste(Besprechung::eine($b1));
check(Besprechung::vorschlaege($zweiter) === 0 && Besprechung::themen((int)$zweiter['id']) === [], 'Vorschläge nur beim nächsten Termin');
// Herunternehmen mit einem Klick, Rückgängig; im Fehlerbuch steht der Punkt dann auch nicht mehr auf der Liste
Besprechung::weg((int)$t[1]['id'], true); Besprechung::weg((int)$t[2]['id'], true); Besprechung::weg((int)$t[3]['id'], true);
Besprechung::vorschlaege(Besprechung::eine($b1));
check($titel($b1) === ['Betriebsausflug'] && Fehlerbuch::teamListe() === [], 'heruntergenommen bleibt heruntergenommen');
Besprechung::weg((int)$t[1]['id'], false); Besprechung::weg((int)$t[2]['id'], false); Besprechung::weg((int)$t[3]['id'], false);
check(count($titel($b1)) === 4 && array_column(Fehlerbuch::teamListe(), 'id') === [$fehler], 'wieder auf der Liste, auch im Fehlerbuch');
Fehlerbuch::besprochen($fehler, true, '2026-12-02'); Besprechung::vorschlaege(Besprechung::eine($b1));
check(count($titel($b1)) === 3, 'im Fehlerbuch abgehakt: verschwindet von selbst');
Fehlerbuch::team($fehler, true); Besprechung::vorschlaege(Besprechung::eine($b1));
$t = Besprechung::themen($b1);
[$ausflug, $warten, $hygiene, $roehr] = array_column($t, 'id');
Besprechung::ordnen($roehr, $ausflug); Besprechung::ordnen($ausflug, 0);
check(array_column(Besprechung::themen($b1), 'id') === [$roehr, $warten, $hygiene, $ausflug], 'Reihenfolge');
// Jemand nimmt ein Thema herunter, während jemand anders gerade etwas dazu schreibt: Eingetragenes verschwindet nie
Besprechung::weg($roehr, true);
check(Besprechung::ergebnis($roehr, '', 'x')['wert'] === 'x' && in_array($roehr, array_column(Besprechung::themen($b1), 'id'), true) && array_column(Fehlerbuch::teamListe(), 'id') === [$fehler], 'heruntergenommenes Thema kommt mit dem Ergebnis zurück');
Besprechung::ergebnis($roehr, 'x', '');
Besprechung::weg($hygiene, true); Besprechung::aufgabeLoeschen(Besprechung::aufgabeNeu($hygiene));
check(array_column(Besprechung::themen($b1), 'id') === [$roehr, $warten, $hygiene, $ausflug], 'ebenso mit einer Aufgabe');
// Beim Absagen Heruntergenommenes schlägt die Befragung nicht gleich wieder vor
$ab = Besprechung::anlegen(['art' => 'einmal', 'tag' => '2026-12-02', 'uhr' => '08:30'] + $p, $leute)['id'];
Speicher::pdo()->exec("UPDATE besprechung_themen SET besprechung = $ab, weg = 1 WHERE id = $warten");
Besprechung::absagen($ab); Besprechung::vorschlaege(Besprechung::eine($b1));
check(!in_array('Wie zufrieden waren Sie mit der Wartezeit?', $titel($b1), true), 'heruntergenommene Frage kommt nach einer Absage nicht zurück');
Speicher::pdo()->exec("UPDATE besprechung_themen SET besprechung = $b1, weg = 0 WHERE id = $warten");
wirft(static fn() => Besprechung::vorschlagen("  \n ", $anna), 'leeres Thema', 'worüber');
wirft(static fn() => Besprechung::vorschlagen(str_repeat('x', 601), $anna), 'zu lang', '600');

// ---- Anwesenheit: Urlaubsplan nur mit Anmeldenamen ------------------------------------------------------------------------------
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => '2026-12-01', 'bis' => '2026-12-31', 'tage' => ['2026-12-02' => ['emil', '../x', 7]]]));
check(Besprechung::abwesend('2026-12-02') === ['emil'] && Besprechung::abwesend('2026-12-03') === [], 'abwesend je Tag, Fremdes verworfen');
$da = static fn(): array => array_column(Besprechung::anwesende(Besprechung::eine($b1), $leute), 'da', 'login');
check($da() === ['erika' => true, 'anna' => true, 'ben' => true, 'emil' => false] && !Besprechung::begonnen($b1), 'Anwesende vorgewählt, Abwesende nicht');
Besprechung::daSetzen($b1, 'ben', false, $leute);
check(!$da()['ben'] && Besprechung::begonnen($b1), 'abgewählt');
wirft(static fn() => Besprechung::daSetzen($b1, 'fremd', true, $leute), 'fremde Person');

// ---- Zusammenführen gleichzeitiger Eingaben -------------------------------------------------------------------------------------
foreach ([
    ['', '', 'neu', 'neu'], ['alt', 'alt', 'alt neu', 'alt neu'], ['', 'von Ben', 'von Anna', "von Ben\nvon Anna"], ['a', "a\nBen", "a\nAnna", "a\nBen\nAnna"],
    ["a\nb\nc", "a\nb\nc neu", "a neu\nb\nc", "a neu\nb\nc neu"], ['Wir b', "Wir b\nBen", 'Wir bestellen', "Wir bestellen\nBen"], ["a\nb", 'a', "a\nb anders", "a\nb anders"], ['x', 'von Ben', 'x', 'von Ben'], ["a\nb", "a\nBen", "a\nAnna", "a\nBen\nAnna"],
    ["a\nb\nc", "X\na\nb\nc", "a\nc", "X\na\nc"], ['', "eins\nzwei", 'zwei', "eins\nzwei"],
] as [$basis, $dort, $mein, $sollText]) check(($ist = Besprechung::mischen($basis, $dort, $mein)) === $sollText, 'mischen: ' . json_encode([$basis, $dort, $mein, $ist]));
// Gespeichert, aber die Antwort kam nicht an; inzwischen weitergetippt: steht einmal da, nicht doppelt
Besprechung::ergebnis($warten, '', 'Mon');
check(Besprechung::ergebnis($warten, '', 'Montag', ['Mo', 'Mon'])['wert'] === 'Montag' && Besprechung::ergebnis($warten, 'Montag', '')['wert'] === '', 'verlorene Antwort: nichts doppelt');
Besprechung::ergebnis($warten, '', 'Montag zwei Akutzeiten mehr');
check(Besprechung::ergebnis($warten, '', "Keine Vorsorge vor 10 Uhr\r\n")['wert'] === "Keine Vorsorge vor 10 Uhr\nMontag zwei Akutzeiten mehr", 'Antwort enthält beide Eingaben');
$e = Besprechung::themen($b1)[1]['ergebnis'];
check(str_contains($e, 'Montag zwei Akutzeiten mehr') && str_contains($e, 'Keine Vorsorge vor 10 Uhr'), 'zwei PCs gleichzeitig: beides steht da');
wirft(static fn() => Besprechung::ergebnis($warten, $e, str_repeat('x', 4001)), 'zu langes Ergebnis', '4000');
wirft(static fn() => Besprechung::weg($warten, true), 'mit Ergebnis nicht mehr herunterzunehmen', 'steht schon');

// Fünf Programme schreiben wirklich gleichzeitig in dasselbe Feld, jedes mit seinem veralteten Stand: Keine Zeile fehlt.
$prog = 'require $argv[1]; require $argv[2]; date_default_timezone_set("Europe/Berlin"); PraxisherzQm\\Speicher::$data = $argv[3]; PraxisherzQm\\Besprechung::$jetzt = (int)$argv[6]; $basis = "";
    for ($i = 0; $i < 8; $i++) { $basis = PraxisherzQm\\Besprechung::ergebnis((int)$argv[4], $basis, $basis . ($basis === "" ? "" : "\\n") . $argv[5] . $i)["wert"]; usleep(random_int(0, 4000)); }';
$laufend = [];
foreach (['A', 'B', 'C', 'D', 'E'] as $wer) { $laufend[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', $prog, '--', dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', dirname(__DIR__) . '/src/bootstrap.php', Speicher::$data, (string)$ausflug, $wer, (string)Besprechung::$jetzt], [1 => STDERR, 2 => STDERR], $rohre); }
foreach ($laufend as $l) check(proc_close($l) === 0, 'Schreiber beendet sich sauber');
$zeilen = explode("\n", array_column(Besprechung::themen($b1), 'ergebnis', 'id')[$ausflug]);
sort($zeilen);
$sollZeilen = []; foreach (['A', 'B', 'C', 'D', 'E'] as $wer) for ($n = 0; $n < 8; $n++) $sollZeilen[] = $wer . $n;
check($zeilen === $sollZeilen, 'gleichzeitige Programme: alle 40 Zeilen je einmal: ' . json_encode($zeilen));
Speicher::pdo()->exec("UPDATE besprechung_themen SET ergebnis = '' WHERE id = $ausflug");

// ---- Aufgaben ---------------------------------------------------------------------------------------------------------------------
$auf = Besprechung::aufgabeNeu($warten);
Besprechung::aufgabeFeld($auf, 'text', '', 'Terminplan ändern', $leute);
Besprechung::aufgabeFeld($auf, 'login', '', 'ben', $leute);
check(Besprechung::aufgabeFeld($auf, 'login', '', 'anna', $leute) === ['wert' => 'ben', 'anders' => true] && Besprechung::aufgabe($auf)['name'] === 'Ben Beispiel', 'gleichzeitige Wahl überschreibt nicht');
check(Besprechung::aufgabeFeld($auf, 'login', '', 'ben', $leute) === ['wert' => 'ben'], 'dieselbe Wahl noch einmal geschickt: keine falsche Meldung');
check(Besprechung::aufgabeFeld($auf, 'text', '', 'Terminplan ändern!', $leute, ['Terminplan ändern'])['wert'] === 'Terminplan ändern!' && Besprechung::aufgabeFeld($auf, 'text', 'Terminplan ändern!', 'Terminplan ändern', $leute)['wert'] === 'Terminplan ändern', 'auch bei Aufgaben nichts doppelt');
Besprechung::aufgabeFeld($auf, 'bis', '', '2026-12-10', $leute);
wirft(static fn() => Besprechung::aufgabeFeld($auf, 'bis', '2026-12-10', '2026-13-10', $leute), 'falsches Datum');
wirft(static fn() => Besprechung::aufgabeFeld($auf, 'login', 'ben', 'fremd', $leute), 'fremde Person');
wirft(static fn() => Besprechung::aufgabeFeld($auf, 'erledigt', '0', '1', $leute), 'unbekanntes Feld');
Besprechung::aufgabeNeu($roehr);   // leer gelassen
$ohnePerson = Besprechung::aufgabeNeu($warten); Besprechung::aufgabeFeld($ohnePerson, 'text', '', 'Aushang erneuern', $leute);
check(Besprechung::meineAufgaben('ben') === [], 'während der Besprechung noch nicht gemeldet');
Besprechung::vertagen($hygiene, true);
Besprechung::ergebnis($hygiene, '', 'Fehlt noch die Desinfektion');
Besprechung::ergebnis($roehr, '', 'Immer zwei Merkmale prüfen');

// ---- Abschluss, Rückgängig, noch einmal ----------------------------------------------------------------------------------------------
wirft(static fn() => Besprechung::abschliessen((int)$zweiter['id'], $leute, $erika), 'künftige Besprechung', 'erst am');
$um('2026-12-02 13:45');
Besprechung::abschliessen($b1, $leute, $erika);
$fertig = Besprechung::eine($b1);
$i = Besprechung::inhalt($fertig);
check($fertig['stand'] === 'abgeschlossen' && $i['da'] === ['Dr. med. Erika Beispiel', 'Anna Muster'] && $i['nicht'] === ['Ben Beispiel', 'Emil Muster'] && $i['naechster'] === '2026-12-30', 'Protokoll: Anwesende und nächster Termin');
check(array_map(static fn(array $x): array => [$x['titel'], $x['offen'], count($x['aufgaben'])], $i['themen']) === [['Röhrchen fast verwechselt', false, 0], ['Wie zufrieden waren Sie mit der Wartezeit?', false, 2], ['Hygieneplan', true, 0], ['Betriebsausflug', true, 0]], 'Themen im Protokoll, leere Aufgabe fällt weg');
check(!str_contains(json_encode($i['themen'][0], JSON_UNESCAPED_UNICODE), 'Anna'), 'Eintrag aus dem Fehlerbuch ohne Namen im Protokoll');
check($titel((int)$zweiter['id']) === ['Hygieneplan', 'Betriebsausflug'] && str_ends_with(Besprechung::themen((int)$zweiter['id'])[1]['unter'], 'vom 02.12.2026 mitgenommen') && Besprechung::themen((int)$zweiter['id'])[0]['ergebnis'] === '', 'Vertagtes und Offenes beim nächsten Termin');
check(Fehlerbuch::eintrag($fehler)['besprochen'] === '2026-12-02' && Fehlerbuch::teamListe() === [], 'Fehlerbuch: besprochen am Tag der Besprechung');
check(array_column(Besprechung::zuLesen('emil'), 'id') === [$b1] && Besprechung::zuLesen('erika') === [] && count(Besprechung::lesestand($b1)) === 4, 'allen vorgelegt, auch Abwesenden');
foreach ([static fn() => Besprechung::ergebnis($warten, $e, 'x'), static fn() => Besprechung::aufgabeFeld($auf, 'text', 'Terminplan ändern', 'x', $leute), static fn() => Besprechung::daSetzen($b1, 'ben', true, $leute), static fn() => Besprechung::vertagen($warten, true), static fn() => Besprechung::vorschlagen('x', $anna, $b1), static fn() => Besprechung::abschliessen($b1, $leute, $erika), static fn() => Besprechung::ordnen($warten, 0), static fn() => Besprechung::aufgabeLoeschen($auf)] as $n => $f) wirft($f, "nach dem Abschluss unveränderlich ($n)", 'abgeschlossen');
Besprechung::oeffnen($b1);
check(Besprechung::eine($b1)['stand'] === 'offen' && Besprechung::themen((int)$zweiter['id']) === [] && count(Besprechung::themen($b1)) === 4 && array_column(Fehlerbuch::teamListe(), 'id') === [$fehler] && Besprechung::zuLesen('emil') === [], 'Rückgängig stellt alles wieder her');
check(trim(Besprechung::themen($b1)[1]['ergebnis']) === trim($e), 'Ergebnis nach dem Rückgängig noch da');
Besprechung::abschliessen($b1, $leute, $erika);
$um('2026-12-02 13:56');
wirft(static fn() => Besprechung::oeffnen($b1), 'nach zehn Minuten nicht mehr zu öffnen', 'Nachtrag');
Besprechung::nachtragen($b1, 'Ben war doch dabei.', $anna);
check(Besprechung::nachtraege($b1)[0]['name'] === 'Anna Muster' && Besprechung::inhalt(Besprechung::eine($b1)) == ['von' => 'Dr. med. Erika Beispiel'] + $i, 'Nachtrag mit Name, Protokoll unverändert');
wirft(static fn() => Besprechung::nachtragen((int)$zweiter['id'], 'x', $anna), 'kein Nachtrag vor dem Abschluss');

// ---- Kenntnisnahme, Suche --------------------------------------------------------------------------------------------------------------
Besprechung::gelesen($b1, $anna); Besprechung::gelesen($b1, $anna);
wirft(static fn() => Besprechung::gelesen($b1, ['login' => 'fremd', 'name' => 'x']), 'nur wem es vorgelegt ist');
$pr = Besprechung::protokolle();
check(count($pr) === 1 && $pr[0]['gelesen'] === 2 && $pr[0]['alle'] === 4, '2 von 4 gelesen');
check(count(Besprechung::protokolle('AKUTZEITEN montag')) === 1 && str_contains(Besprechung::protokolle('akutzeiten')[0]['stelle'], 'Akutzeiten') && count(Besprechung::protokolle('doch dabei')) === 1 && Besprechung::protokolle('akutzeiten zebra') === [], 'Suche über Ergebnis, Aufgaben und Nachträge');

// ---- Aufgaben aus der Besprechung: Hinweise, Modul Aufgaben, letztes Mal ------------------------------------------------------------------
check(array_column(Besprechung::meineAufgaben('ben'), 'text') === ['Terminplan ändern'], 'eigene Aufgabe');
AufgabenModul::melden();
$m = json_decode((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), true)['eintraege'];
check($m === [['ab' => '2026-12-02', 'fuer' => 'u:ben', 'art' => 'aufgabe', 'n' => 1], ['ab' => '2026-12-02', 'fuer' => 'u:ben', 'art' => 'lesen', 'n' => 1], ['ab' => '2026-12-02', 'fuer' => 'u:emil', 'art' => 'lesen', 'n' => 1]], 'nur Zahlen an Aufgaben: ' . json_encode($m));
$h = Besprechung::hinweise('ben', false, '/qm');
check(array_column($h, 'titel') === ['1 Aufgabe aus der Teambesprechung', '1 Protokoll der Teambesprechung zu lesen'] && $h[0]['stufe'] === 'warn' && $h[0]['marke'] === 'bis 10.12.', 'Hinweise für Ben: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$um('2026-12-11 08:00');
check(Besprechung::hinweise('ben', false, '/qm')[0]['stufe'] === 'err', 'überfällig');
$um('2026-12-30 08:00');
$neues = Dokumente::anlegen(['titel' => 'Notfallplan', 'ordner' => 0, 'tags' => '', 'inhalt' => '<p>x</p>'], $erika, '', $a = Besprechung::jetzt() - 3600);
Dokumente::vidieren($neues, $erika, 'EB', $a);
$h = Besprechung::hinweise('emil', false, '/qm');
check($h[0]['titel'] === 'Teambesprechung heute um 13:00 Uhr' && $h[0]['text'] === '3 Themen' && $h[0]['zahl'] === 0 && !str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), 'Betriebsausflug'), 'Hinweis am Tag der Besprechung, ohne Themen');
$z = Besprechung::eine((int)$zweiter['id']);
check(array_column(Besprechung::vomLetztenMal($z), 'text') === ['Terminplan ändern', 'Aushang erneuern'], 'offene Aufgaben vom letzten Mal');
Besprechung::weiterOffen($ohnePerson, (int)$z['id']);
Besprechung::erledigt($auf, true, $anna);
check(array_column(Besprechung::vomLetztenMal($z), 'text') === ['Aushang erneuern', 'Terminplan ändern'] && Besprechung::meineAufgaben('ben') === [] && Besprechung::aufgabe($auf)['erledigt_name'] === 'Anna Muster', 'erledigt bleibt in dieser Besprechung sichtbar');
Besprechung::vorschlaege($z);
Besprechung::weg((int)Besprechung::themen((int)$z['id'])[2]['id'], true);
check($titel((int)$z['id']) === ['Hygieneplan', 'Betriebsausflug'], 'Besprochenes kommt nicht gleich wieder: ' . json_encode($titel((int)$z['id']), JSON_UNESCAPED_UNICODE));
// Begonnen, aber nicht abgeschlossen: Leitung und Protokoll werden erinnert, sonst niemand
Besprechung::ergebnis((int)Besprechung::themen((int)$z['id'])[0]['id'], '', 'gilt ab Januar');
$um('2026-12-31 08:00');
check(Besprechung::hinweise('anna', false, '/qm')[0]['titel'] === 'Teambesprechung vom 30.12. abschließen' && !str_contains(json_encode(Besprechung::hinweise('emil', true, '/qm'), JSON_UNESCAPED_UNICODE), 'abschließen'), 'Erinnerung ans Abschließen');
check(Besprechung::leitet($z, 'anna', false) && !Besprechung::leitet($z, 'ben', false) && Besprechung::leitet($z, 'ben', true) && !Besprechung::leitet(['leitung' => '', 'protokoll' => ''], '', false), 'wer leiten darf');
Besprechung::abschliessen((int)$z['id'], $leute, $anna);
// Nie begonnen: der nächste Termin übernimmt die Themen
$um('2027-01-28 09:00');
Besprechung::pflege();
check($titel((int)Besprechung::offene()[0]['id']) === ['Betriebsausflug'] && $titel((int)Besprechung::naechste()['id']) === [] && array_column(Besprechung::offene(), 'tag') === ['2027-01-27', '2027-02-24', '2027-03-31'], 'nie begonnen: Der Termin bleibt stehen, falls das Protokoll noch kommt');
$um('2027-02-24 09:00');
Besprechung::pflege();
check(array_column(Besprechung::offene(), 'tag') === ['2027-02-24', '2027-03-31'] && $titel((int)Besprechung::naechste()['id']) === ['Betriebsausflug'], 'ausgefallene Besprechung: Themen beim nächsten Mal: ' . json_encode([array_column(Besprechung::offene(), 'tag'), $titel((int)Besprechung::naechste()['id'])]));
Besprechung::vorschlaege(Besprechung::naechste());
check(!in_array('Wie zufrieden waren Sie mit der Wartezeit?', $titel((int)Besprechung::naechste()['id']), true), 'Frage der Befragung ruht 90 Tage');
$um('2027-03-31 09:00');
Besprechung::pflege();
Besprechung::vorschlaege(Besprechung::naechste());
check(in_array('Wie zufrieden waren Sie mit der Wartezeit?', $titel((int)Besprechung::naechste()['id']), true), 'danach kommt sie wieder, solange sie unter dem Ziel liegt');
echo "qm besprechung: ok\n";
