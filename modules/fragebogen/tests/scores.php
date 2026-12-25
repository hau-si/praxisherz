<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Fragebogen – Scores: Formelsprache, Prüfen und Rechnen eines Scores, Ausgabetext, Import/Export, Mappe (gemerkte Angaben, Verlauf,
// Ablage in T2med mit nachgestellter FHIR-Schnittstelle). Nur erfundene Daten und ein erfundener Beispiel-Score.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Einladungen, Fhir, Formel, FormelFehlt, Mappe, ScoreAnsicht, Scores, Speicher, Start};

Scores::$musterOrdner = '';   // die mitgelieferten Scores kommen erst am Ende dran
$dir = sys_get_temp_dir() . '/fragebogen-scores-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");

// ---- Formelsprache -------------------------------------------------------------------------------------------------------
$f = static fn(string $formel, array $werte = []): float => Formel::rechnen(Formel::lesen($formel), $werte);
$gleich = static fn(float $a, float $b): bool => abs($a - $b) < 1e-9;
foreach ([
    ['1 + 2 * 3', 7.0], ['(1 + 2) * 3', 9.0], ['10 / 4', 2.5], ['2 ^ 3 ^ 2', 512.0], ['-2 ^ 2', -4.0], ['2 ^ -1', 0.5], ['1,5 + 1.5', 3.0], ['- (2 - 5)', 3.0], ['7 - 2 - 1', 4.0], ['8 / 2 / 2', 2.0],
    ['3 > 2', 1.0], ['3 <= 2', 0.0], ['2 = 2', 1.0], ['2 <> 2', 0.0], ['2 != 3', 1.0], ['1 und 0', 0.0], ['1 oder 0', 1.0], ['nicht 0', 1.0], ['nicht 1 oder 1', 1.0], ['1 > 0 und 2 > 1', 1.0],
    ['wenn(2 > 1; 10; 20)', 10.0], ['wenn(0; 10; 20)', 20.0], ['WENN(1; 2; 3)', 2.0], ['min(4; 2; 9)', 2.0], ['max(4; 2; 9)', 9.0], ['runden(2,345; 2)', 2.35], ['runden(1,005; 2)', 1.01], ['runden(2,5)', 3.0],
    ['runden(-2,5)', -3.0], ['aufrunden(2,1)', 3.0], ['abrunden(2,9)', 2.0], ['abs(-3)', 3.0], ['wurzel(16)', 4.0], ['ln(exp(2))', 2.0], ['log10(1000)', 3.0], ['summe(1; 2; 3)', 6.0],
    ['0,1 + 0,2 = 0,3', 1.0],
] as [$formel, $soll]) check($gleich($f($formel), $soll), "Formel $formel = $soll, ist " . $f($formel));
check($gleich($f('gewicht / (groesse / 100) ^ 2', ['gewicht' => 84.0, 'groesse' => 172.0]), 84 / 1.72 ** 2), 'Formel mit Namen');
check($gleich($f('Gewicht + ALTER', ['gewicht' => 1.0, 'alter' => 2.0]), 3.0), 'Namen ohne Rücksicht auf Groß-/Kleinschreibung');
check($gleich($f('summe + 1', ['summe' => 4.0]), 5.0), '„summe“ ohne Klammer ist ein Name');
check($gleich($f('wenn(a >= 75; 2; wenn(a >= 65; 1; 0))', ['a' => 70.0]), 1.0), 'verschachteltes wenn');
check($gleich($f('wenn(1; 5; x)', ['x' => null]), 5.0), 'wenn rechnet nur den gewählten Zweig (fehlende Angabe im anderen stört nicht)');
check(Formel::namen(Formel::lesen('wenn(a > 1; b; max(c; 2)) + d oder nicht a')) === ['a', 'b', 'c', 'd'], 'verwendete Namen');
$wirft = static function (callable $c, string $klasse, string $teil = ''): bool {
    try { $c(); } catch (Throwable $e) { return $e instanceof $klasse && ($teil === '' || str_contains($e->getMessage(), $teil)); }
    return false;
};
foreach ([['', 'leer'], ['1 +', 'fehlt'], ['(1 + 2', 'Klammer'], ['1 2', 'unerwartetes'], ['a b', 'unerwartetes'], ['max(1, 2)', 'Semikolon'], ['gibtsnicht(1)', 'gibt es nicht'], ['wenn(1; 2)', '3 Angaben'],
    ['1 < 2 < 3', 'und'], ['2 $ 3', 'nicht erlaubt'], ['system("x")', 'nicht erlaubt'], ['wurzel', 'Klammer'], ['a.b', 'nicht erlaubt'], [str_repeat('1+', 400) . '1', 'zu lang'], [str_repeat('(', 60) . '1' . str_repeat(')', 60), 'verschachtelt'],
    [str_repeat('-', 60) . '1', 'verschachtelt'], ['1e5', 'unerwartetes'], ['[1]', 'nicht erlaubt'], ['`ls`', 'nicht erlaubt'], ['$x', 'nicht erlaubt']] as [$formel, $teil]) {
    check($wirft(static fn() => Formel::lesen($formel), InvalidArgumentException::class, $teil), "Formel „" . substr($formel, 0, 30) . "“ wird abgelehnt ($teil)");
}
check($wirft(static fn() => $f('1 / 0'), RuntimeException::class, 'durch 0'), 'Teilen durch 0');
check($wirft(static fn() => $f('wurzel(0 - 4)'), RuntimeException::class, 'Wurzel'), 'Wurzel aus negativer Zahl');
check($wirft(static fn() => $f('ln(0)'), RuntimeException::class, 'Logarithmus'), 'Logarithmus von 0');
check($wirft(static fn() => $f('exp(1000)'), RuntimeException::class, 'keine Zahl'), 'unendlich ist kein Ergebnis');
check($wirft(static fn() => $f('10 ^ 400'), RuntimeException::class), 'Überlauf');
check($wirft(static fn() => $f('0 ^ -1'), RuntimeException::class), '0 hoch -1');
check($wirft(static fn() => $f('(0 - 8) ^ 0,5'), RuntimeException::class), 'gebrochene Potenz einer negativen Zahl');
check($wirft(static fn() => $f('a + 1', ['a' => null]), FormelFehlt::class), 'fehlende Angabe');
check($wirft(static fn() => $f('a + 1'), RuntimeException::class, 'Unbekannter Name'), 'unbekannter Name');

// ---- Score prüfen ----------------------------------------------------------------------------------------------------------
// Erfundener Beispiel-Score (kein echter klinischer Score): Punkte aus Ja/Nein, Auswahl und Mehrfachauswahl, dazu ein Rechenwert.
$muster = ['hinweis' => "Nur ein Beispiel.\nKein echter Score.", 'quelle' => 'erfunden', 'verfasser' => 'Dr. med. Erika Beispiel', 'kategorien' => ['Beispiel', 'Herz', 'beispiel'],
    'felder' => [
        ['id' => 'hochdruck', 'typ' => 'janein', 'frage' => 'Bluthochdruck', 'angabe' => 'hypertonie'],
        ['id' => 'sturz', 'typ' => 'janein', 'frage' => 'Sturz im letzten Jahr', 'punkte' => 2],
        ['id' => 'gehen', 'typ' => 'auswahl', 'frage' => 'Gehen', 'optionen' => [['text' => 'sicher', 'punkte' => 0], ['text' => 'unsicher', 'punkte' => 1], ['text' => 'nur mit Hilfe', 'punkte' => 3]]],
        ['id' => 'mittel', 'typ' => 'mehrfach', 'frage' => 'Medikamente', 'optionen' => [['text' => 'Schlafmittel', 'punkte' => 1], ['text' => 'Blutdrucksenker', 'punkte' => 1]]],
        ['id' => 'gewicht', 'typ' => 'zahl', 'frage' => 'Gewicht', 'angabe' => 'gewicht'],
        ['id' => 'groesse', 'typ' => 'zahl', 'frage' => 'Größe', 'angabe' => 'groesse'],
        ['id' => 'notiz', 'typ' => 'zahl', 'frage' => 'Schritte am Tag', 'einheit' => 'Schritte', 'min' => 0, 'max' => 100000, 'freiwillig' => true],
    ],
    'ergebnisse' => [
        ['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe + wenn(alter >= 75; 2; wenn(alter >= 65; 1; 0)) + weiblich', 'einheit' => 'Punkte',
            'stufen' => [['ab' => 4, 'text' => 'hoch', 'art' => 'err'], ['ab' => 0, 'text' => 'gering', 'art' => 'ok'], ['ab' => 2, 'text' => 'mittel', 'art' => 'warn'], ['ab' => 'x', 'text' => 'kaputt']]],
        ['id' => 'bmi', 'titel' => 'BMI', 'formel' => 'gewicht / (groesse / 100) ^ 2', 'einheit' => 'kg/m²', 'stellen' => 1, 'stufen' => []],
        ['id' => 'beides', 'titel' => 'Punkte mal zwei', 'formel' => 'punkte * 2', 'stellen' => '0'],
    ],
    'ausgabe' => "{{titel}} vom {{datum}}: {{ergebnis}} ({{stufe}}), BMI {{bmi}} ({{bmi.stufe}})\nGehen: {{gehen}}; Medikamente: {{mittel}}; Alter {{alter}}, {{geschlecht}}"];
$d = Scores::pruefen($muster);
check($d['kategorien'] === ['Beispiel', 'Herz'], 'Kategorien ohne Doppelte');
check($d['felder'][0]['punkte'] === 1.0 && $d['felder'][0]['punkte_nein'] === 0.0 && $d['felder'][1]['punkte'] === 2.0, 'Punkte der Ja/Nein-Felder');
check($d['felder'][4]['einheit'] === 'kg' && $d['felder'][4]['min'] === 1.0 && $d['felder'][4]['max'] === 400.0 && $d['felder'][5]['einheit'] === 'cm', 'gemeinsame Angabe bringt Einheit und Grenzen mit');
check(array_column($d['ergebnisse'][0]['stufen'], 'ab') === [0.0, 2.0, 4.0], 'Stufen sortiert, unlesbare fallen weg');
check($d['ergebnisse'][1]['stellen'] === 1 && $d['ergebnisse'][2]['stellen'] === 0, 'Nachkommastellen');
check(ScoreAnsicht::braucht($d) === ['alter', 'geschlecht'], 'Score braucht Alter und Geschlecht');
$mit = static fn(array $aenderung): array => array_replace_recursive($muster, $aenderung);
foreach ([
    [['felder' => []], 'mindestens ein Feld'],
    [$mit(['ergebnisse' => [0 => ['formel' => 'summe +']]]), 'Punkte'],
    [$mit(['ergebnisse' => [0 => ['formel' => 'gibtsnicht + 1']]]), 'gibt es nicht'],
    [$mit(['ergebnisse' => [0 => ['formel' => 'bmi + 1']]]), 'gibt es nicht'],             // späteres Ergebnis ist noch nicht bekannt
    [$mit(['ergebnisse' => [1 => ['id' => 'punkte']]]), 'zweimal'],
    [$mit(['felder' => [1 => ['id' => 'hochdruck']]]), 'zweimal'],
    [$mit(['felder' => [1 => ['id' => 'alter']]]), 'vergeben'],
    [$mit(['felder' => [1 => ['id' => 'wenn']]]), 'vergeben'],
    [$mit(['felder' => [1 => ['id' => 'Böse Kennung']]]), 'Kennung'],
    [$mit(['felder' => [1 => ['frage' => '']]]), 'Frage fehlt'],
    [$mit(['felder' => [1 => ['typ' => 'text']]]), 'unbekannte Art'],
    [$mit(['felder' => [0 => ['angabe' => 'gewicht']]]), 'passt nur'],
    [$mit(['felder' => [0 => ['angabe' => 'gibtsnicht']]]), 'kennt Praxisherz nicht'],
    [$mit(['felder' => [6 => ['min' => 10, 'max' => 5]]]), 'kleinste Zahl'],
    [$mit(['ausgabe' => 'Wert {{gibtsnicht}}']), 'Platzhalter'],
    [['felder' => $muster['felder'], 'ergebnisse' => []], 'mindestens ein Ergebnis'],
    [['felder' => [['id' => 'a', 'typ' => 'auswahl', 'frage' => 'x', 'optionen' => ['nur eine']]], 'ergebnisse' => $muster['ergebnisse']], 'Antwortmöglichkeiten'],
    [['felder' => array_map(static fn($i) => ['id' => 'f' . $i, 'typ' => 'janein', 'frage' => 'x'], range(1, 61)), 'ergebnisse' => $muster['ergebnisse']], 'Höchstens 60'],
] as [$daten, $teil]) check($wirft(static fn() => Scores::pruefen($daten), InvalidArgumentException::class, $teil), "Score abgelehnt: $teil");
check(Scores::pruefen(['felder' => [['id' => 'a', 'typ' => 'janein', 'frage' => 'A']], 'ergebnisse' => [['id' => 'p', 'titel' => 'P', 'formel' => 'summe']]])['ausgabe'] === Scores::AUSGABE_VORGABE, 'Ausgabetext: Vorgabe');

// ---- Rechnen ---------------------------------------------------------------------------------------------------------------
$jetzt = strtotime('2026-12-03 10:00:00');
$frau = ['alter' => 71, 'geschlecht' => 'w', 'name' => 'Erika Musterfrau'];
$r = Scores::rechnen('Beispiel-Score', $d, [], $frau, $jetzt);
check(!$r['fertig'] && $r['offen'] === ['hochdruck', 'sturz', 'gehen', 'mittel', 'gewicht', 'groesse'] && $r['ergebnisse'][0]['wert'] === null && $r['ausgabe'] === '', 'leer: alles offen, freiwilliges Feld nicht');
$antworten = ['hochdruck' => 'ja', 'sturz' => 'nein', 'gehen' => 1, 'mittel' => [1, 0, 1, 7], 'gewicht' => '84', 'groesse' => 172];
$r = Scores::rechnen('Beispiel-Score', $d, $antworten, $frau, $jetzt);
check($r['fertig'] && $r['offen'] === [] && $r['fehlt'] === [], 'vollständig');
// 1 (Hochdruck) + 0 + 1 (unsicher) + 2 (beide Medikamente) + 1 (Alter 65–74) + 1 (weiblich) = 6
check($r['ergebnisse'][0]['wert'] === 6.0 && $r['ergebnisse'][0]['text'] === '6 Punkte' && $r['ergebnisse'][0]['stufe'] === 'hoch' && $r['ergebnisse'][0]['art'] === 'err', 'Punkte mit Stufe');
// Einzahl: „1 Punkt“, nicht „1 Punkte“
$eins = Scores::rechnen('Beispiel-Score', $d, ['hochdruck' => 'nein', 'sturz' => 'nein', 'gehen' => 0, 'mittel' => [], 'gewicht' => '84', 'groesse' => 172], ['alter' => 50, 'geschlecht' => 'w', 'name' => 'Erika Musterfrau'], $jetzt);
check($eins['ergebnisse'][0]['wert'] === 1.0 && $eins['ergebnisse'][0]['text'] === '1 Punkt' && str_contains($eins['ausgabe'], '1 Punkt (') && !str_contains($eins['ausgabe'], '1 Punkte'), 'ein Punkt in der Einzahl: ' . $eins['ausgabe']);
check($r['ergebnisse'][1]['text'] === '28,4 kg/m²' && $r['ergebnisse'][2]['wert'] === 12.0, 'BMI gerundet, Ergebnis aus früherem Ergebnis');
check($r['antworten']['mittel'] === [0, 1] && $r['antworten']['gewicht'] === 84.0, 'Antworten bereinigt');
check($r['ausgabe'] === "Beispiel-Score vom 03.12.2026: 6 Punkte (hoch), BMI 28,4 kg/m²\nGehen: unsicher; Medikamente: Schlafmittel, Blutdrucksenker; Alter 71, weiblich", 'Ausgabetext (leere Klammer fällt weg): ' . $r['ausgabe']);
$rk = Scores::rechnen('Beispiel-Score', $d, $antworten, $frau, $jetzt, "  Kontrolle in\n3 Monaten  ");
check($rk['kommentar'] === 'Kontrolle in 3 Monaten' && str_ends_with($rk['ausgabe'], "weiblich\nKommentar: Kontrolle in 3 Monaten"), 'Kommentar steht als eigene Zeile am Ende: ' . $rk['ausgabe']);
check($r['kommentar'] === '' && !str_contains($r['ausgabe'], 'Kommentar'), 'ohne Kommentar keine Zeile');
$dk = Scores::pruefen($mit(['ausgabe' => '{{ergebnis}} [{{kommentar}}]']));
check(Scores::rechnen('B', $dk, $antworten, $frau, $jetzt, 'Testkommentar')['ausgabe'] === '6 Punkte [Testkommentar]', 'Platzhalter {{kommentar}}');
check(mb_strlen(Scores::rechnen('B', $dk, $antworten, $frau, $jetzt, str_repeat('ä', 900))['kommentar']) === Scores::KOMMENTAR_MAX && Scores::rechnen('B', $dk, $antworten, $frau, $jetzt, ['x'])['kommentar'] === '', 'Kommentar gekürzt, Unsinn zählt als leer');
$r = Scores::rechnen('Beispiel-Score', $d, ['hochdruck' => 'nein', 'sturz' => 'nein', 'gehen' => 0, 'mittel' => [], 'gewicht' => 60, 'groesse' => 170], ['alter' => 40, 'geschlecht' => 'm'], $jetzt);
check($r['fertig'] && $r['ergebnisse'][0]['wert'] === 0.0 && $r['ergebnisse'][0]['stufe'] === 'gering' && str_contains($r['ausgabe'], 'Medikamente: nichts davon'), 'null Punkte, leere Mehrfachauswahl ist eine Antwort');
$r = Scores::rechnen('Beispiel-Score', $d, ['hochdruck' => 'ja', 'sturz' => 'ja', 'gehen' => 0, 'mittel' => [], 'gewicht' => 60, 'groesse' => 170], ['alter' => 40, 'geschlecht' => 'm'], $jetzt);
check($r['ergebnisse'][0]['wert'] === 3.0 && $r['ergebnisse'][0]['stufe'] === 'mittel', 'Stufe genau an der Grenze darunter/darüber');
$r = Scores::rechnen('Beispiel-Score', $d, $antworten, ['alter' => null, 'geschlecht' => 'd'], $jetzt);
check(!$r['fertig'] && $r['fehlt'] === ['alter'] && $r['ergebnisse'][1]['wert'] !== null, 'ohne Alter: Punkte fehlen, BMI steht');
$r = Scores::rechnen('Beispiel-Score', $d, $antworten, ['alter' => 50, 'geschlecht' => ''], $jetzt);
check(!$r['fertig'] && $r['fehlt'] === ['geschlecht'], 'ohne Geschlecht (auch „divers“) rechnet eine Formel mit „weiblich“ nicht');
check($wirft(static fn() => Scores::rechnen('x', $d, ['gewicht' => 900] + $antworten, $frau), InvalidArgumentException::class, 'Zahl von 1 bis 400 kg'), 'Zahl außerhalb der Grenzen');
$r = Scores::rechnen('x', $d, ['gehen' => 9, 'hochdruck' => 'vielleicht', 'gewicht' => 'abc'] + $antworten, $frau);
check($r['offen'] === ['hochdruck', 'gehen', 'gewicht'], 'ungültige Antworten zählen als offen');
$null = Scores::pruefen(['felder' => [['id' => 'a', 'typ' => 'zahl', 'frage' => 'A'], ['id' => 'b', 'typ' => 'zahl', 'frage' => 'B']], 'ergebnisse' => [['id' => 'q', 'titel' => 'Quotient', 'formel' => 'a / b']]]);
$r = Scores::rechnen('x', $null, ['a' => 1, 'b' => 0], []);
check(!$r['fertig'] && str_contains($r['ergebnisse'][0]['fehler'], 'durch 0'), 'Teilen durch 0 ist ein gemeldeter Fehler, kein Ergebnis');
check(Scores::zahlText(2.345, 2) === '2,35' && Scores::zahlText(-0.4, 0) === '0' && Scores::zahlText(12.0, 1) === '12,0', 'Zahlen mit Komma, nie „-0“');

// ---- Speichern, Favoriten, Export, Import ----------------------------------------------------------------------------------
check(Scores::alle() === [], 'ohne Ordner keine mitgelieferten Scores');
$id = Scores::speichern(0, ' Beispiel-Score ', 'erfundenes Beispiel', true, $muster, 'Erika');
$s = Scores::eins($id);
check($s && $s['titel'] === 'Beispiel-Score' && $s['aktiv'] && $s['version'] === 1 && $s['daten'] == $d, 'gespeichert');
Scores::speichern($id, 'Beispiel-Score', 'erfundenes Beispiel', true, $muster, 'Erika');
check(Scores::eins($id)['version'] === 2, 'Version zählt hoch');
check($wirft(static fn() => Scores::speichern(0, '', '', true, $muster, 'x'), InvalidArgumentException::class, 'Namen'), 'Name Pflicht');
check($wirft(static fn() => Scores::speichern(999, 'x', '', true, $muster, 'x'), InvalidArgumentException::class, 'gibt es nicht'), 'unbekannter Score');
Scores::favorit('erika', $id, true);
Scores::favorit('erika', $id, true);
Scores::favorit('erika', 999, true);
check(Scores::favoriten('erika') === [$id] && Scores::favoriten('carla') === [], 'Favoriten je Benutzer');
$datei = Scores::export([Scores::eins($id)]);
$roh = json_decode($datei, true);
check($roh['format'] === 'praxisherz-score' && $roh['version'] === 1 && count($roh['scores']) === 1 && $roh['scores'][0]['titel'] === 'Beispiel-Score' && str_contains($roh['hinweis'], 'Ohne Gewähr'), 'Exportdatei');
check(!str_contains($datei, 'erika') && !isset($roh['scores'][0]['id']) && !isset($roh['scores'][0]['aktiv']), 'Export ohne Nummern, Zustand oder Benutzer');
$neu = Scores::import($roh, 'Carla');
check(count($neu) === 1 && ($i = Scores::eins($neu[0])) && $i['titel'] === 'Beispiel-Score (2)' && !$i['aktiv'] && $i['daten'] == $d, 'Import: neuer Name, ausgeschaltet, gleicher Inhalt');
check(count(Scores::alle()) === 2 && count(Scores::alle(true)) === 1, 'importierte Scores stehen nicht zur Auswahl');
$zwei = $roh;
$zwei['scores'][] = ['titel' => 'Kaputt', 'felder' => [], 'ergebnisse' => []];
check($wirft(static fn() => Scores::import($zwei, 'Carla'), InvalidArgumentException::class, '„Kaputt“') && count(Scores::alle()) === 2, 'Import: alles oder nichts');
foreach ([[null, 'keine Score-Datei'], [['format' => 'praxisherz-fragebogen'], 'keine Score-Datei'], [['format' => 'praxisherz-score', 'version' => 2, 'scores' => [[]]], 'neueren Fassung'],
    [['format' => 'praxisherz-score', 'version' => 1, 'scores' => []], 'keinen Score']] as [$daten, $teil]) check($wirft(static fn() => Scores::import($daten, 'x'), InvalidArgumentException::class, $teil), "Import abgelehnt: $teil");
Scores::einschalten($neu[0], true);
check(count(Scores::alle(true)) === 2, 'einschalten');
Scores::loeschen($neu[0]);
check(count(Scores::alle()) === 1, 'gelöscht');
check(Scores::einstellungen() === ['verlauf_tage' => 730, 'angaben_tage' => 180, 'kuerzel' => 'SCORE'], 'Einstellungen: Vorgaben');
check($wirft(static fn() => Scores::einstellungenSpeichern(['verlauf_tage' => '0', 'angaben_tage' => '30', 'score_kuerzel' => 'SC']), InvalidArgumentException::class, 'Verlaufs'), 'Einstellungen geprüft');
Scores::einstellungenSpeichern(['verlauf_tage' => '365', 'angaben_tage' => '30', 'score_kuerzel' => 'RISIKO']);
check(Scores::einstellungen() === ['verlauf_tage' => 365, 'angaben_tage' => 30, 'kuerzel' => 'RISIKO'], 'Einstellungen gespeichert');
foreach (['verlauf_tage' => '400', 'angaben_tage' => '40', 'score_kuerzel' => 'SC'] as $n => $w) {
    $vor = Scores::einstellungen();
    Scores::einstellungenSpeichern([$n => $w]);
    check(array_keys(array_diff_assoc(Scores::einstellungen(), $vor)) === [$n === 'score_kuerzel' ? 'kuerzel' : $n], "$n allein: das andere bleibt");
}
Scores::einstellungenSpeichern(['verlauf_tage' => '365', 'angaben_tage' => '30', 'score_kuerzel' => 'RISIKO']);

// ---- Mappe: Patient, Angaben, Verlauf ----------------------------------------------------------------------------------------
check(Mappe::patient('x') === null, 'Patient: nur Felder');
$p = Mappe::patient(['name' => '  Erika   Musterfrau ', 'geburtsdatum' => '1955-06-15', 'geschlecht' => 'w'], $jetzt);
check($p['name'] === 'Erika Musterfrau' && $p['alter'] === 71 && $p['geschlecht'] === 'w' && str_starts_with($p['schluessel'], 'h:') && $p['kontext'] === '', 'Patient von Hand');
check(Mappe::patient(['name' => 'erika musterfrau', 'geburtsdatum' => '1955-06-15'], $jetzt)['schluessel'] === $p['schluessel'], 'gleicher Patient, gleiche Mappe');
$ohne = Mappe::patient(['geburtsdatum' => '1955-06-15', 'geschlecht' => 'x'], $jetzt);
check($ohne['schluessel'] === '' && $ohne['alter'] === 71 && $ohne['geschlecht'] === '', 'ohne Namen: rechnen ja, merken nein');
check(Mappe::patient(['name' => 'A', 'geburtsdatum' => '2999-01-01'], $jetzt)['alter'] === null && Mappe::patient(['name' => 'A', 'geburtsdatum' => '1800-01-01'], $jetzt)['schluessel'] === '', 'unmögliches Geburtsdatum');
check($wirft(static fn() => Mappe::patient(['kontext' => 'gibtsnicht']), InvalidArgumentException::class, 'nicht mehr geöffnet'), 'abgelaufener T2med-Kontext');

check(Mappe::angabeWert('gewicht', '84,5') === 84.5 && Mappe::angabeWert('diabetes', 'ja') === 1.0 && Mappe::angabeWert('diabetes', 'nein') === 0.0 && Mappe::angabeWert('gewicht', '') === null, 'Angabe prüfen');
check($wirft(static fn() => Mappe::angabeWert('gewicht', '900'), InvalidArgumentException::class, 'Gewicht') && $wirft(static fn() => Mappe::angabeWert('x', '1'), InvalidArgumentException::class), 'Angabe außerhalb der Grenzen');
Mappe::angabenSetzen($k, $p['schluessel'], ['gewicht' => 84.0, 'kreatinin' => 1.3, 'gibtsnicht' => 5.0], 'eingabe', $jetzt - 86400);
$a = Mappe::angaben($k, $p['schluessel']);
check(array_keys($a) === ['gewicht', 'kreatinin'] && $a['gewicht'] === ['w' => 84.0, 'z' => $jetzt - 86400, 'q' => 'eingabe'], 'Angaben gemerkt');
$zeile = Speicher::pdo()->query('SELECT * FROM score_angaben')->fetch();
check(!str_contains($zeile['daten'], 'gewicht') && !str_contains($zeile['patient'], 'Musterfrau'), 'Angaben verschlüsselt, Patient nur als Abdruck');
Mappe::angabenSetzen($k, '', ['gewicht' => 1.0], 'eingabe');
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM score_angaben')->fetchColumn() === 1, 'ohne Patient wird nichts gemerkt');

$score = Scores::eins($id);
check($wirft(static fn() => Mappe::speichern($k, $ohne, $score, $antworten, 'Erika', $jetzt), InvalidArgumentException::class, 'Name und Geburtsdatum'), 'Mappe nur mit Patient');
check($wirft(static fn() => Mappe::speichern($k, $p, $score, ['gehen' => 1], 'Erika', $jetzt), InvalidArgumentException::class, 'vollständig'), 'unvollständiger Score kommt nicht in die Mappe');
$z = Mappe::speichern($k, $p, $score, $antworten, 'Erika', $jetzt, 'Testkommentar');
check(str_ends_with($z['text'], "\nKommentar: Testkommentar") && !str_contains((string)Speicher::pdo()->query('SELECT daten FROM score_ergebnisse')->fetchColumn(), 'Testkommentar'), 'Kommentar im Verlauf, verschlüsselt gespeichert');
check($z['titel'] === 'Beispiel-Score' && $z['wert'] === '6 Punkte' && $z['stufe'] === 'hoch' && $z['art'] === 'err' && $z['abgelegt'] === 0 && str_contains($z['text'], '6 Punkte (hoch)'), 'Eintrag im Verlauf');
$a = Mappe::angaben($k, $p['schluessel']);
check($a['gewicht']['z'] === $jetzt && $a['gewicht']['q'] === 'eingabe' && $a['groesse'] === ['w' => 172.0, 'z' => $jetzt, 'q' => 'score'] && $a['hypertonie']['w'] === 1.0 && isset($a['kreatinin']),
    'Score merkt seine gemeinsamen Angaben; gleicher Wert bekommt nur ein neues Datum');
Mappe::speichern($k, $p, $score, ['hochdruck' => 'nein', 'gewicht' => 80] + $antworten, 'Carla', $jetzt + 60);
$v = Mappe::verlauf($k, $p['schluessel']);
check(count($v) === 2 && $v[0]['von'] === 'Carla' && $v[0]['wert'] === '5 Punkte' && $v[1]['id'] === $z['id'] && Mappe::angaben($k, $p['schluessel'])['gewicht']['w'] === 80.0, 'Verlauf: jüngster zuerst');
check(Mappe::verlauf($k, 'h:anderer') === [] && Mappe::verlauf($k, '') === [], 'Verlauf nur des eigenen Patienten');
$roh = Speicher::pdo()->query('SELECT daten FROM score_ergebnisse')->fetchColumn();
check(!str_contains($roh, 'Punkte') && !str_contains($roh, 'Beispiel'), 'Verlauf verschlüsselt');
check($wirft(static fn() => Mappe::loeschen($k, $p['schluessel'], $z['id'], 'Carla', false, $jetzt), InvalidArgumentException::class, 'Recht'), 'fremden Eintrag löschen nur mit Recht');
check($wirft(static fn() => Mappe::loeschen($k, $p['schluessel'], $z['id'], 'Erika', false, $jetzt + 2 * 86400), InvalidArgumentException::class), 'eigenen Eintrag nur am selben Tag');
Mappe::loeschen($k, 'h:anderer', $z['id'], 'Erika', true, $jetzt);
check(count(Mappe::verlauf($k, $p['schluessel'])) === 2, 'Löschen nur in der eigenen Mappe');
Mappe::loeschen($k, $p['schluessel'], $v[0]['id'], 'Carla', false, $jetzt);
check(count(Mappe::verlauf($k, $p['schluessel'])) === 1, 'eigener Eintrag von heute gelöscht');
Scores::loeschen($id);
check(count(Mappe::verlauf($k, $p['schluessel'])) === 1 && Mappe::verlauf($k, $p['schluessel'])[0]['titel'] === 'Beispiel-Score', 'Verlauf bleibt, wenn der Score gelöscht wird');
$id = Scores::speichern(0, 'Beispiel-Score', '', true, $muster, 'Erika');
$score = Scores::eins($id);

// Größe und Gewicht aus einem Fragebogen, den der Patient selbst ausgefüllt hat
$bogenId = Boegen::speichern(0, 'Maße', '', true, ['einleitung' => '', 'bausteine' => [['id' => 'gr', 'typ' => 'zahl', 'frage' => 'Größe', 't2med' => 'groesse'], ['id' => 'gw', 'typ' => 'zahl', 'frage' => 'Gewicht', 't2med' => 'gewicht']],
    'wertung' => ['aktiv' => false, 'stufen' => []]], 'Erika');
$e = Einladungen::anlegen($k, $bogenId, ['name' => 'Erika Musterfrau', 'geburtsdatum' => '1955-06-15', 'telefon' => '', 'email' => ''], false, 'Erika', $jetzt);
Speicher::pdo()->prepare('UPDATE einladungen SET status = \'ausgefuellt\', ausgefuellt = ?, geb_ok = 1, antworten = ? WHERE id = ?')
    ->execute([$jetzt + 3600, $k->verschluesseln((string)json_encode(['antworten' => ['gr' => '1,71', 'gw' => 79]]), 'antworten'), $e['id']]);
Mappe::ausFragebogen($k, $p);
$a = Mappe::angaben($k, $p['schluessel']);
check($a['groesse'] === ['w' => 171.0, 'z' => $jetzt + 3600, 'q' => 'fragebogen'] && $a['gewicht']['w'] === 79.0, 'Größe (in Metern angegeben) und Gewicht aus dem Fragebogen des Patienten');
Mappe::angabenSetzen($k, $p['schluessel'], ['gewicht' => 81.0], 'eingabe', $jetzt + 7200);
Mappe::ausFragebogen($k, $p);
check(Mappe::angaben($k, $p['schluessel'])['gewicht']['w'] === 81.0, 'neuere Eingabe der Praxis geht vor');
Mappe::ausFragebogen($k, Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1955-06-15'], $jetzt));
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM score_angaben')->fetchColumn() === 1, 'Fragebogen eines anderen Patienten wird nicht übernommen');

// ---- Start aus T2med und Ablage als Akteneintrag (nachgestellte FHIR-Schnittstelle) ----------------------------------------
final class TestFhir extends Fhir {
    public array $anfragen = [];
    public int $status = 200;
    public function __construct() { parent::__construct(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => ['https://t2med.example.org/aps/fhir/api/r4']]); }
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = ''): array {
        $this->anfragen[] = ['url' => $url, 'methode' => $methode, 'body' => $body, 'token' => $token];
        if ($methode === 'GET') return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => 'pat-7', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']], 'birthDate' => '1955-06-15', 'gender' => 'male']];
        return ['status' => $this->status, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => $this->status === 200 ? '201 Created' : '500']]]]];
    }
    public array $ohneAkte = [];
    public function kontextOhneAkte(array $zugang, array $patient): array {
        $this->ohneAkte[] = [$zugang['token'], $patient];
        return ['kontext' => 'ga-' . $patient['nummer'], 'patient' => ['id' => 'pat-9', 'nummer' => $patient['nummer']]];
    }
}
$fhir = new TestFhir();
$start = Start::anlegen($k, ['context_id' => 'ctx-1', 'oauth_token' => 'geheimes-token', 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'aktion' => 'fragebogen-scores'], $fhir, 'praxis.example.org', $jetzt);
check(preg_match('/#launch=([0-9a-f]{64})&m=fragebogen$/', $start['url'], $m) === 1, 'Startlink');
$t2 = Start::einloesen($m[1], $jetzt);
check($t2 && $t2['ziel'] === 'scores' && $t2['name'] === 'Max Mustermann' && $t2['geschlecht'] === 'm' && Start::einloesen($m[1], $jetzt) === null, 'Start mit dem Knopf „Scores“ führt auf die Score-Seite, Code nur einmal');
$start = Start::anlegen($k, ['context_id' => 'ctx-2', 'oauth_token' => 't', 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4'], $fhir, 'praxis.example.org', $jetzt);
preg_match('/#launch=([0-9a-f]{64})/', $start['url'], $m);
check(Start::einloesen($m[1], $jetzt)['ziel'] === '', 'Start mit „Fragebogen“ bleibt auf der Startseite');
$pt = Mappe::patient(['kontext' => 'ctx-1', 'name' => 'Jemand Anderes', 'geburtsdatum' => '2000-01-01', 'geschlecht' => 'w'], $jetzt);
check($pt['name'] === 'Max Mustermann' && $pt['geschlecht'] === 'm' && $pt['alter'] === 71 && str_starts_with($pt['schluessel'], 'p:') && !str_contains($pt['schluessel'], 'pat-7'), 'mit T2med-Kontext gelten nur die Daten aus T2med');
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $p, [1], $jetzt), InvalidArgumentException::class, 'in T2med öffnen'), 'Ablegen nur mit T2med-Patient');
$z1 = Mappe::speichern($k, $pt, $score, $antworten, 'Erika', $jetzt);
$z2 = Mappe::speichern($k, $pt, $score, ['sturz' => 'ja'] + $antworten, 'Erika', $jetzt + 10);
check($z1['wert'] === '5 Punkte', 'Mann, 71: ein Punkt weniger');
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [], $jetzt), InvalidArgumentException::class, 'nichts abzulegen'), 'nichts gewählt');
$fhir->status = 500;
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [$z1['id'], $z2['id']], $jetzt), InvalidArgumentException::class, 'unklar') && Mappe::verlauf($k, $pt['schluessel'])[0]['abgelegt'] === 0, 'Fehler von T2med: nichts als abgelegt vermerkt');
$fhir->status = 200;
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [$z1['id'], $z2['id']], $jetzt), InvalidArgumentException::class, 'Steht der Eintrag in T2med?'), 'ungeklärter Ausgang: nie ohne Nachsehen noch einmal');
// Abbruch vor und nach dem Schreiben: vorher ist „unklar“ gemerkt; „Ja“ vermerkt nur, sicher Abgelehntes darf gleich wieder
foreach ([false, true] as $da) {
    $weg = new class([], $da) extends PraxisherzFragebogen\Fhir {
        public int $n = 0;
        public function __construct(array $v, private bool $da) { parent::__construct($v); }
        public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { if ($this->da) $this->n++; throw new Error('Abbruch'); }
    };
    $zx = Mappe::speichern($k, $pt, $score, $antworten, 'Erika', $jetzt + 11);
    try { Mappe::ablegen($k, $weg, $pt, [$zx['id']], $jetzt + 12); check(false, 'kein Abbruch'); } catch (Error) {}
    $fhir->anfragen = [];
    check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [$zx['id']], $jetzt + 13), InvalidArgumentException::class, 'Steht der Eintrag in T2med?') && $fhir->anfragen === [], 'Abbruch mitten im Schreiben: erst nachsehen');
    if ($da) check(Mappe::steht($k, $pt, [$zx['id']], $jetzt + 14) === 1 && $fhir->anfragen === [], '„Ja“: nur vermerkt');
    else check(Mappe::ablegen($k, $fhir, $pt, [$zx['id']], $jetzt + 14, true) === 1 && count($fhir->anfragen) === 1, '„Nein, erneut schreiben“');
    check($wirft(static fn() => Mappe::steht($k, $pt, [$zx['id']], $jetzt + 15), InvalidArgumentException::class, 'nichts mehr'), 'beantwortet');
    Speicher::pdo()->prepare('DELETE FROM score_ergebnisse WHERE id = ?')->execute([$zx['id']]);
}
$fhir->status = 422; $zx = Mappe::speichern($k, $pt, $score, $antworten, 'Erika', $jetzt + 11);
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [$zx['id']], $jetzt + 12), InvalidArgumentException::class, 'nicht abgelegt') && Mappe::verlauf($k, $pt['schluessel'])[0]['unklar'] === 0, 'sicher abgelehnt: keine Frage');
Speicher::pdo()->prepare('DELETE FROM score_ergebnisse WHERE id = ?')->execute([$zx['id']]); $fhir->status = 200;
$fhir->anfragen = [];
check(Mappe::ablegen($k, $fhir, $pt, [$z1['id'], $z2['id'], 99999, $z['id']], $jetzt + 20, true) === 2, 'zwei Scores abgelegt (fremde Nummern zählen nicht)');
$b = $fhir->anfragen[0]['body']['entry'][0]['resource'];
check(count($fhir->anfragen) === 1 && $fhir->anfragen[0]['token'] === 'geheimes-token' && $b['resourceType'] === 'Observation' && $b['identifier'][0]['value'] === 'ctx-1'
    && $b['extension'][0]['valueString'] === 'RISIKO' && substr_count($b['valueString'], 'Beispiel-Score vom') === 2 && strpos($b['valueString'], '5 Punkte') < strpos($b['valueString'], '7 Punkte'),
    'ein Akteneintrag mit beiden Scores in der Reihenfolge des Ausfüllens, Kürzel aus den Einstellungen');
check(array_column(Mappe::verlauf($k, $pt['schluessel']), 'abgelegt') === [$jetzt + 20, $jetzt + 20], 'als abgelegt vermerkt');
check($wirft(static fn() => Mappe::ablegen($k, $fhir, $pt, [$z1['id']], $jetzt + 30), InvalidArgumentException::class, 'nichts abzulegen'), 'nicht doppelt ablegen');
check($wirft(static fn() => Mappe::patient(['kontext' => 'ctx-1'], $jetzt + Start::KONTEXT_DAUER + 1), InvalidArgumentException::class), 'Kontext nach 4 Stunden abgelaufen');

// Patient aus dem Telefonbuch: Ablegen über den automatischen Abgleich (Patientennummer + Geburtsdatum), nur mit Zugang der Basis
$pb = Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1955-06-15', 'nummer' => '004711', 'quelle' => 'telefonbuch', 'geschlecht' => 'm'], $jetzt);
$ph = Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1955-06-15', 'nummer' => '4711', 'quelle' => 'hand'], $jetzt);
check($pb['nummer'] === '4711' && $ph['nummer'] === '' && in_array($ph['schluessel'], $pb['auch'], true), 'Nummer nur aus dem Telefonbuch, von Hand Gespeichertes gehört dazu');
$zb = Mappe::speichern($k, $pb, $score, $antworten, 'Erika', $jetzt + 40);
check(!Mappe::ablegbar($pb) && $wirft(static fn() => Mappe::ablegen($k, $fhir, $pb, [$zb['id']], $jetzt + 41), InvalidArgumentException::class, 'in T2med öffnen'), 'ohne Zugang der Basis: nichts');
mkdir("$dir/zugang");
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['t2med_geraet' => ['datei' => "$dir/zugang/fragebogen.json", 'lanr' => '123456789']]));
file_put_contents("$dir/zugang/fragebogen.json", json_encode(['token' => 'zugang-sc', 'bis' => time() + 600, 'base_url' => 'https://t2med.example.org/fhir']));
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");
$fhir->anfragen = [];
check(Mappe::ablegbar($pb, $k) && !Mappe::ablegbar($ph, $k), 'mit Zugang der Basis ablegbar, von Hand nie');
check(Mappe::ablegen($k, $fhir, $pb, [$zb['id']], $jetzt + 43) === 1, 'Telefonbuch-Patient abgelegt');
check($fhir->ohneAkte[0][0] === 'zugang-sc' && $fhir->ohneAkte[0][1]['nummer'] === '4711' && $fhir->ohneAkte[0][1]['nachname'] === 'Mustermann' && $fhir->ohneAkte[0][1]['geburtsdatum'] === '1955-06-15'
    && $fhir->anfragen[0]['token'] === 'zugang-sc' && $fhir->anfragen[0]['body']['entry'][0]['resource']['identifier'][0]['value'] === 'ga-4711', 'Kontext aus Nummer und Geburtsdatum, Token der Basis');
// Aufruf abgelaufen, GDT an: derselbe Patient bleibt wählbar, der Score geht per GDT; Token ist dann schon gelöscht
$scVerb = (string)file_get_contents("$dir/verbindungen/fragebogen.json");
@mkdir("$dir/gdt-erg", 0770);
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt-erg"]]));
$kg = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => str_repeat('ab', 8), 'name' => 'Labor', 'online' => true]))], "$dir/verbindungen", "$dir/schluessel");
$zg = Mappe::speichern($kg, $pt, $score, $antworten, 'Erika', $jetzt + 50);
$spaet = $jetzt + Start::KONTEXT_DAUER + 60;
Speicher::pdo()->exec("UPDATE kontexte SET patient = json_set(patient, '$.nummer', '4711')");
Start::aufraeumen(Speicher::pdo(), $spaet);
$pg = ['nummer' => '4711'] + $pt;
$fhir->anfragen = [];
check($wirft(static fn() => Mappe::ablegen(new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel"), $fhir, $pg, [$zg['id']], $spaet), InvalidArgumentException::class, 'Diesen PC erkennen') && !glob("$dir/gdt-erg/gdt-*.json"), 'PC unbekannt: keine GDT-Datei');
check(Mappe::ablegen($kg, $fhir, $pg, [$zg['id']], $spaet) === 1 && $fhir->anfragen === [] && str_contains(Mappe::$weg, 'per GDT, weil der Zugang aus T2med abgelaufen war'), 'Score per GDT: ' . Mappe::$weg);
$gj = json_decode((string)file_get_contents(glob("$dir/gdt-erg/gdt-*.json")[0] ?? '/dev/null'), true);
check(($gj['aktion'] ?? '') === 'fragebogen-scores' && $gj['patient']['nummer'] === '4711' && $gj['platz'] === str_repeat('ab', 8) && str_contains($gj['text'], 'Punkte'), 'GDT-Datei der Scores an diesen PC');
check(Start::patient('ctx-1', $spaet) === null && Start::token($kg, 'ctx-1', $spaet) === null && Start::patient('ctx-1', $spaet, Start::NACHLAUF) !== null, 'abgelaufen: Token weg, Patient noch bekannt');
file_put_contents("$dir/verbindungen/fragebogen.json", $scVerb);
Speicher::pdo()->exec('DELETE FROM score_ergebnisse WHERE id = ' . (int)$zg['id']);
Einladungen::einstellungenSpeichern('ablage', ['automatisch' => '1']);

// ---- Löschfristen ----------------------------------------------------------------------------------------------------------
Mappe::aufraeumen($jetzt + 300 * 86400);
check(count(Mappe::verlauf($k, $pt['schluessel'])) === 2 && Mappe::angaben($k, $pt['schluessel']) !== [], 'innerhalb der Frist bleibt alles');
Mappe::aufraeumen($jetzt + 366 * 86400);
check(Mappe::verlauf($k, $pt['schluessel']) === [] && Mappe::angaben($k, $pt['schluessel']) === [] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM score_ergebnisse')->fetchColumn() === 0, 'nach der Frist gelöscht');

// ---- Mitgelieferte Scores: lesbar, ohne Verfasser, einmal und ausgeschaltet angelegt -----------------------------------------
Scores::$musterOrdner = null;
$dateien = Scores::musterDateien();
check(count($dateien) === 51, 'mitgelieferte Scores: ' . count($dateien));
$titel = [];
foreach ($dateien as $name => $datei) {
    $roh = (string)file_get_contents($datei);
    $d = json_decode($roh, true);
    check(is_array($d) && $d['format'] === 'praxisherz-score' && $d['version'] === 1 && count($d['scores']) === 1, "$name: Austauschformat mit genau einem Score");
    check(stripos($roh, 'claude') === false && ($d['scores'][0]['verfasser'] ?? '') === '', "$name: kein Verfasser");
    $s = $d['scores'][0];
    $p = Scores::pruefen($s);
    check($p['felder'] !== [] && $p['ergebnisse'] !== [] && trim((string)$s['titel']) !== '' && $p['quelle'] !== '' && str_contains($p['hinweis'], 'Vor dem Einschalten'), "$name: vollständig, mit Quelle und Prüfhinweis");
    $titel[] = mb_strtolower($s['titel']);
}
check(count(array_unique($titel)) === 51, 'Namen der mitgelieferten Scores sind eindeutig');
Speicher::pdo()->exec('DELETE FROM scores');
check(Scores::musterAnlegen(true) === 51 && count(Scores::alle()) === 51 && Scores::alle(true) === [], 'alle angelegt, alle ausgeschaltet');
$bmi = array_values(array_filter(Scores::alle(), static fn($s) => $s['titel'] === 'BMI'))[0];
check($bmi['geaendert_von'] === 'Praxisherz' && $bmi['daten']['verfasser'] === '', 'angelegt von Praxisherz, ohne Verfasser');
$r = Scores::rechnen('BMI', $bmi['daten'], [], ['angaben' => ['groesse' => 172.0, 'gewicht' => 84.0]]);
Scores::einschalten($bmi['id'], true);
$erster = Scores::alle()[0];
Scores::loeschen($erster['id']);
check(Scores::musterAnlegen(true) === 0 && count(Scores::alle()) === 50 && count(Scores::alle(true)) === 1, 'gelöschte kommen nicht wieder, eingeschaltete bleiben an');
// Gibt es den Namen schon (früher aus einer Datei übernommen), wird nichts doppelt angelegt.
Speicher::pdo()->exec('DELETE FROM scores WHERE titel <> \'BMI\'');
Speicher::pdo()->exec('DELETE FROM score_muster');
check(Scores::musterAnlegen(true) === 50 && count(Scores::alle()) === 51 && count(Scores::alle(true)) === 1, 'vorhandener Name bleibt, wie er ist');
// Unlesbare Datei: übergangen, der Rest kommt.
$ordner = "$dir/muster";
mkdir($ordner);
copy($dateien['bmi'], "$ordner/bmi.json");
file_put_contents("$ordner/kaputt.json", '{"format":"praxisherz-score","version":1,"scores":[{"titel":"Kaputt","felder":[],"ergebnisse":[]}]}');
file_put_contents("$ordner/Nicht so.json", '{}');
Speicher::pdo()->exec('DELETE FROM scores');
Speicher::pdo()->exec('DELETE FROM score_muster');
Scores::$musterOrdner = $ordner;
check(Scores::musterAnlegen(true) === 1 && array_column(Scores::alle(), 'titel') === ['BMI'], 'unlesbare Dateien werden übergangen');

// Alte Datenbank (Fassung 8) mit früher importiertem Score: Der Verfasser-Vermerk entfällt, alles andere bleibt.
Scores::$musterOrdner = '';
$alt = Scores::speichern(0, 'Alt', '', true, ['verfasser' => 'Erstellt mit Hilfe von Beispiel – ohne Gewähr'] + $muster, 'Erika');
$eigen = Scores::speichern(0, 'Eigen', '', true, $muster, 'Erika');
Speicher::pdo()->exec('DROP TABLE score_muster');
Speicher::pdo()->exec('PRAGMA user_version = 8');
Speicher::zuruecksetzen();
check(Scores::eins($alt)['daten']['verfasser'] === '' && Scores::eins($alt)['aktiv'] && Scores::eins($eigen)['daten']['verfasser'] === 'Dr. med. Erika Beispiel'
    && (int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'Umstellung: Vermerk entfernt, eigener Verfasser und Zustand bleiben');

echo "Fragebogen-Scores: OK\n";
