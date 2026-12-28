<?php
declare(strict_types=1);
// Abgelehnte Leistungen aus dem Abrechnungsnachweis der HÄVG: Aufgaben „Abgelehnt, bitte prüfen“ und „Einschreibung prüfen“. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, abgelehnt');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-richtigstellung.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Ansicht, Bescheid, BescheidAnsicht, BescheidHzv, Empfang, Nachmelden, NachmeldenAnsicht, Pakete, Patienten, PatientenAnsicht, Pruefstatistik, Speicher, Zahl};

$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); praxis();
$k = $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_richtig_verzeichnis("$dir/patienten");
Ansicht::$r = ['ansehen' => true, 'einlesen' => true, 'patienten' => true, 'dmp' => true, 'betraege' => true, 'aerzte' => true, 'admin' => false]; Ansicht::$csrf = $k->csrf(); Zahl::$geld = true;
const P3 = 'Zuschlag für erhöhten Betreuungsaufwand', KONTAKT = 'Persönlicher Arzt-Patienten-Kontakt';
$gruende = ['wenig' => 'Um die Leistung 0003 Chroniker-Pauschale abrechnen zu können, muss min. 2 APKs o. 1 APK und 2 Besuche durch VERAH im Quartal vorliegen.', 'definition' => "Das dokumentierte Krankheitsbild fällt in der Regel nicht unter die vertragliche Definition einer chronischen Erkrankung mit\n     kontinuierlichem Betreuungsaufwand.",
    'doppelt' => 'Die Leistung ist maximal einmal pro Arzt / Versicherter / Tag abrechenbar', 'nicht' => 'Versicherter nimmt zum Leistungsdatum nicht am HzV-Vertrag teil', 'pruefung' => 'Rückhaltung: Die Leistung befindet sich in Prüfung beim HÄVG Rechenzentrum', 'fremd' => 'Ein Grund, den niemand kennt.'];
/** Nachweis mit diesen abgelehnten Leistungen: [Name, Geburtsdatum, Leistungstag, Leistung, Betrag, Grund] */
$text = static function (array $l, array $o = []) use ($gruende): string {
    $t = Pruefstatistik::text(aw_nachweis(['listen' => false] + $o)); $s = "Fehlerhafte Abrechnungspositionen\nHausarztzentrierte Versorgung\n";
    foreach ($l as $i => [$name, $geb, $tag, $was, $betrag, $grund]) $s .= '  ' . ($i + 1) . "   $name        $geb      X999888777 $tag       $was      $betrag €\n         {$gruende[$grund]}\n";
    return $t . "\f" . $s;
};
$alle = [['Kesselflick, Traudl', '30.05.1957', '04.05.2026', P3, '0,00', 'wenig'], ['Müßiggang, Hedwig', '08.03.1941', '05.05.2026', P3, '0,00', 'definition'], ['Übelhör, Korbinian', '19.07.1950', '06.05.2026', KONTAKT, '0,00', 'doppelt'], ['Übelhör, Korbinian', '19.07.1950', '02.02.2026', 'Kontaktabh. Pausch. hausärztl. Betr. v. Palliativpatienten', '120,00', 'wenig'],
    ['Drahtbürst, Jürgen', '14.09.1949', '07.05.2026', KONTAKT, '0,00', 'nicht'], ['Drahtbürst, Jürgen', '14.09.1949', '08.05.2026', 'Behandlungskomplex sekundär heilende Wunden', '22,00', 'doppelt'], ['Schneckenbühl, Liselotte', '14.02.1951', '08.05.2026', P3, '0,00', 'wenig'], ['Zwirnstein, Anna Lena', '02.11.1962', '08.05.2026', P3, '0,00', 'pruefung'],
    ['Zwirnstein, Anna Lena', '02.11.1962', '08.05.2026', 'Eine fremde Leistung', '5,00', 'wenig'], ['Zwirnstein, Anna Lena', '02.11.1962', '09.05.2026', 'Besuch', '30,00', 'fremd']];
$geheim = [...AW_GEHEIM, 'Kesselflick', 'Traudl', 'Müßiggang', 'Hedwig', 'Übelhör', 'Drahtbürst', 'Zwirnstein', '1957-05-30', '30.05.1957', '1941-03-08', '04.05.2026', 'X999888777', '71006', '71001'];
$frei = static function (string $t, string $wo) use ($geheim): void { foreach ($geheim as $w) check(!str_contains($t, $w), "$wo: $w"); };
$l = static function () use ($k): array { Nachmelden::zuruecksetzen(); $m = Nachmelden::liste($k); return array_combine(array_map(static fn(array $a): string => $a['art'] . $a['nr'] . '.' . $a['quartal'], $m), $m); };
$ein = static fn(array $z, array $o = []): array => Bescheid::uebernehmen($text($z, $o), 'Dr. Erika Beispiel')[0];

// ---- Lesen
[$x] = Bescheid::lesen($text($alle)); $f = $x['daten']['listen']['fehler']; check($f['n'] === 10 && !isset($f['zeilen'], $x['daten']['leute']), 'alles gezählt'); $frei(json_encode($x['daten'], JSON_UNESCAPED_UNICODE), 'Daten');
check(array_map(static fn(array $y): string => $y['art'] . ' ' . $y['q'] . ' ' . array_key_first($y['gop']), $x['leute']) === ['abgelehnt 2026-2 p3|zu_wenig', 'abgelehnt 2026-2 p3|definition', 'abgelehnt 2026-1 palliativ|zu_wenig', 'einschreibung 2026-2 kontakt|nicht_dabei', 'abgelehnt 2026-2 wunden|doppelt', 'abgelehnt 2026-2 p3|zu_wenig', 'abgelehnt 2026-2 besuch|'], 'was eine Aufgabe wird: ' . json_encode(array_column($x['leute'], 'gop')));
check(!array_filter($x['leute'], static fn(array $y): bool => isset($y['tag']) || str_contains(json_encode($y), 'X999')), 'Leistungstag und Versichertennummer bleiben in der Klasse');
check(Nachmelden::mitWert(['ziffern' => ['0000']], 0) === false && Nachmelden::mitWert(['posten' => 'p3'], 0) && Nachmelden::mitWert([], 100), 'mit Wert'); check(Nachmelden::istChroniker('AOK_BY_HZV', ['posten' => 'p3']) && Nachmelden::istChroniker('TK_HZV', ['ziffern' => ['0003']]) && !Nachmelden::istChroniker('TK_HZV', ['ziffern' => ['0001']]), 'Chronikerpauschale als Posten oder Ziffer');

// ---- Aufgaben
$e = $ein($alle); check($e['stand'] === 'neu' && $e['zuordnung'] === ['da' => true, 'n' => 6, 'nicht' => 1, 'seiten' => [count(explode("\f", $text([])))]], json_encode($e)); $s = BescheidAnsicht::ergebnis($e); check(str_contains($s['titel'], 'Abrechnungsnachweis') && str_contains($s['titel'], 'AOK') && str_contains($s['text'], '6 Aufgaben') && str_contains($s['text'], 'Ein Patient ist nicht eindeutig'), 'Meldung: ' . json_encode($s, 256)); $frei(json_encode($s, 256), 'Meldung');
$stelle = static fn(): string => (string)Speicher::zeile("SELECT stelle FROM bescheide WHERE art = 'hzv' AND vertrag = 'AOK_BY_HZV'")['stelle']; $a = $l(); check(count($a) === 6 && preg_match('/^[a-p]{16}$/D', $stelle()) === 1 && $a['abgelehnt71006.2026-2']['gop'] === ['p3|zu_wenig' => [1, null]] && isset($a['abgelehnt71002.2026-1'], $a['einschreibung71007.2026-2'], $a['abgelehnt71007.2026-2'], $a['abgelehnt71004.2026-2']) && $a['abgelehnt71006.2026-2']['quelle'] === ($quelle = 'AOK_BY_HZV.2026-2.' . $stelle()), 'Quartal der Leistung: ' . implode(' ', array_keys($a)));
Speicher::pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)'); $roh = ''; foreach (glob("$dir/daten/*") as $f) if (is_file($f)) $roh .= file_get_contents($f); $frei($roh, 'Datenbank');
// Mitteilung der KV und zweiter Vertrag stehen daneben und nehmen einander nichts weg
Bescheid::uebernehmen(Pruefstatistik::text(aw_richtigstellung(), 400, ''), 'x'); $n = count($l()); check($n === 12, "beide Quellen: $n"); $ein([$alle[0]], ['vertrag' => 'TK', 'buchung' => 'TK']);
check(Speicher::zahl("SELECT COUNT(*) FROM nachmelden WHERE quelle LIKE 'TK_HZV.2026-2.%'") === 1 && Speicher::zahl('SELECT COUNT(*) FROM nachmelden') === 13, 'zwei Verträge');
Bescheid::entfernen('2026-2', 'hzv', 'TK_HZV'); check(count($l()) === 12, 'nur die Aufgaben dieses Nachweises sind weg'); Bescheid::entfernen('2026-2', 'richtig', ''); check(count($l()) === 6, 'und nur die der Mitteilung');
$c = $a['abgelehnt71006.2026-2']; scheitert(static fn() => Nachmelden::setzen('2026-2', $c['kennung'], 'abgelehnt', 'unnoetig', 'schon', 'x', $c['quelle']), 'Grund der anderen Art'); Nachmelden::setzen('2026-2', $c['kennung'], 'abgelehnt', 'erledigt', '', 'x', $c['quelle']);
check($ein($alle)['stand'] === 'da' && $l()['abgelehnt71006.2026-2']['stand'] === 'erledigt' && count($l()) === 6, 'noch einmal: nichts doppelt'); $e = $ein(array_slice($alle, 0, 6), ['datum' => '20.09.2026']); check($e['stand'] === 'ersetzt' && !isset($l()['abgelehnt71004.2026-2']) && count($l()) === 5, 'neuere Fassung: Weggefallenes ist weg');
check($ein([], ['datum' => '20.09.2026', 'leistung' => [['P2 Kontaktabhängige Grundpauschale', 3, 3, 4000]], 'kuerzung' => 0, 'haevg' => '', 'lanr' => ''])['stand'] === 'anderer' && count($l()) === 5, 'Nachweis ohne Nummer mit ganz anderen Zahlen ändert nichts');

// ---- Seite
$seite = static fn(string $n) => glatt(NachmeldenAnsicht::nachmelden($k, ['p' => ($x = $l()[$n])['quartal'] . '.' . $x['kennung']])); Nachmelden::setzen('2026-2', $c['kennung'], 'abgelehnt', 'offen', '', 'x', $c['quelle']);
$h = $seite('abgelehnt71001.2026-2'); check(str_contains($h, 'Chronikerpauschale 2/2026 abgelehnt: Mit den übermittelten Diagnosen nicht anerkannt. Besteht eine chronische Krankheit, die noch nicht als gesicherte Dauerdiagnose in der Akte steht?') && str_contains($h, 'Nur eintragen, was gemacht und dokumentiert ist') && str_contains($h, 'Quelle: HZV-Nachweis AOK Bayern') && !str_contains($h, 'In T2med steht eine gesicherte'), 'Definition: ' . strip_tags($h)); check(preg_match('/\b[A-Z]\d\d(\.\d|\b)/', strip_tags($h)) === 0, 'nie eine Diagnose');
$h = $seite('abgelehnt71006.2026-2'); check(str_contains($h, 'zu wenige Kontakte im Quartal. Gab es einen Kontakt, der nicht eingetragen ist?') && str_contains($h, 'Die 0003 braucht bei der AOK zwei Kontakte im Quartal') && !str_contains($h, 'an einem Tag'), 'zu wenige Kontakte, Regel des Vertrags');
check(str_contains($h = $seite('einschreibung71007.2026-2'), 'Einschreibung prüfen') && str_contains($h, 'laut Nachweis am Tag der Leistung nicht im Vertrag') && str_contains($h, 'Stimmt der Tag der Leistung?') && str_contains($h, 'War nicht eingeschrieben'), 'Einschreibung und Ablehnung desselben Patienten'); check(!str_contains(implode(preg_match_all('/href="([^"]*)"/', $h, $m) ? $m[1] : []), '7100'), 'Adressen ohne Nummer');
// Angaben aus T2med
$fall = static fn(string $q, string $tag, string $b, string $z, array $d = []): array => ['q' => $q, 'b' => $b, 'v' => $b === 'hzv' ? 'AOK_BY_HZV' : '', 'l' => [[$tag, 1, explode(' ', $z), 'persoenlich']], 'd' => $d, 'gesichert' => (bool)$d] + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
$zwei = $fall('2026-2', '2026-05-04', 'hzv', '0000'); $zwei['l'][] = ['2026-06-08', 1, ['0000'], 'persoenlich'];
$leute = [['nr' => '71006', 'faelle' => [$zwei]], ['nr' => '71001', 'faelle' => [$fall('2026-2', '2026-05-04', 'hzv', '0000', [['J45.9', 'G']])]], ['nr' => '71007', 'faelle' => [$fall('2026-2', '2026-05-04', 'ebm', '03003')]]];
$basis = ['marke' => '', 'hinweise' => '0123456789abcdef', 'hinweise_marke' => '']; $stand = '2026-10-04T20:00:00Z';
$leute = array_map(static fn(array $x): array => $x + ['dauer' => [], 'letzte' => new stdClass(), 'hzv' => []], $leute); $b = Empfang::antwort($k, '0123456789abcdef', $basis, ['lieferung' => 'hinweise', 'action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'stand' => $stand, 'marke' => '']);
check(Empfang::antwort($k, '0123456789abcdef', $basis, ['lieferung' => 'hinweise', 'action' => 'teil', 'lauf' => $b['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, $stand)[0], $b, 1, 1)]) === ['ok' => true, 'fertig' => true], 'Lieferung'); Ansicht::$patienten = true;
check(str_contains($h = $seite('abgelehnt71006.2026-2'), 'an 2 Tagen Kontakte in der HZV. Das wären genug.'), 'inzwischen genug Kontakte: ' . strip_tags($h)); check(str_contains($h = $seite('abgelehnt71001.2026-2'), 'In T2med steht eine gesicherte Diagnose, die zur Chronikerpauschale passen kann') && !str_contains($h, 'J45'), 'passende Diagnose, ohne sie zu nennen'); check(str_contains($seite('einschreibung71007.2026-2'), 'In T2med steht keine Teilnahme.'), 'Teilnahme laut T2med');
$v = Nachmelden::verlangt('AOK_BY_HZV', 'palliativ', '2026-2', ['faelle' => [$zwei]]); check($v['tage'] === 2 && $v['genug'] === null && !$v['chroniker'], 'ohne Regel im Paket keine Wertung');
// Beim Patienten
$n = (string)Patienten::zurNummer($k, '71001'); $h = glatt(PatientenAnsicht::seite($k, ['p' => $n])); check(str_contains($h, 'Chronikerpauschale 2/2026 abgelehnt') && str_contains($h, 'Besteht eine chronische Krankheit') && str_contains($h, 'name="nu" value="' . $quelle . '"') && str_contains($h, 'Quelle: HZV-Nachweis AOK Bayern'), 'Hinweis beim Patienten');
$h = glatt(BescheidAnsicht::seite(['q' => '2026-2'])); check(str_contains($h, 'gibt es dazu eine Aufgabe unter Patienten, Nachmelden'), 'Weg vom Nachweis'); $frei(str_replace('X999888777', '', $h), 'Seite Bescheide');
check(Bescheid::entfernen('2026-2', 'hzv', 'AOK_BY_HZV') && Nachmelden::offen() === 0, 'Nachweis gelöscht');
echo "Abgelehnte Leistungen: ok\n";
