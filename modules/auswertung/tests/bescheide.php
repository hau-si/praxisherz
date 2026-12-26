<?php
declare(strict_types=1);
// Bescheide lesen, speichern, vergleichen, Werte übernehmen. Alle PDFs baut beispiel-bescheide.php; Namen und Zahlen sind erfunden.
require __DIR__ . '/hilfe.php'; require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'; require __DIR__ . '/beispiel-bescheide.php'; require __DIR__ . '/beispiel-pruefstelle.php';
use PraxisherzAuswertung\{Angaben, Ansicht, Bescheid, BescheidAnsicht, BescheidWerte, Einst, Einlesen, Pruefstatistik, RegelEinst, Regelstand, Regelwerk, Speicher, Zahl, Zuschlaege};

$dir = einrichten(); praxis(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer"); foreach (['pdftotext'] as $p) if (trim((string)shell_exec("command -v $p")) === '') { echo "Bescheide: übersprungen (pdftotext fehlt)\n"; exit; }
Ansicht::$r = ['ansehen' => true, 'einlesen' => true, 'patienten' => true, 'betraege' => true, 'aerzte' => true, 'admin' => true]; $lies = static fn(string $pdf): array => Bescheid::lesen(Pruefstatistik::text($pdf, 400)); $ein = static fn(string $pdf): array => Bescheid::einlesen($pdf, 'Dr. Erika Beispiel')[0];
/** Nichts davon darf in Texten, Datenbank oder Protokoll stehen */
$sauber = static function (string $t, string $wo): void { foreach (AW_GEHEIM as $n) check(!str_contains($t, $n), "$wo enthält „{$n}“"); };

// ---- Abrechnungsnachweis
[$x] = $lies(aw_nachweis(['frueher' => ['1/2025' => 1234], 'alt' => [['Besuch', 1, 1, 3000]]])); $d = $x['daten'];
check([$x['art'], $x['vertrag'], $x['quartal'], $x['datum']] === ['hzv', 'AOK_BY_HZV', '2026-2', '2026-09-14'] && $d['fehler'] === [], 'Art, Vertrag, Quartal, Tag: ' . json_encode($d['fehler']));
check($d['buchung']['leistung'] === 640100 && $d['buchung']['impfung'] === 10000 && $d['buchung']['kuerzung'] === 10000 && $d['buchung']['kuerzung_frueher'] === ['2025-1' => 1234] && $d['buchung']['satz'] === 300 && $d['obergrenze'] === 8500, 'erste Seite, Nachträge getrennt: ' . json_encode($d['buchung']));
$je = array_column(array_filter($d['zeilen'], static fn(array $z): bool => $z['q'] === '2026-2'), null, 'id');
check(array_keys($je) === ['p1a', 'p2', 'p3', 'besuch', 'lz_ekg', 'psy_gespraech', 'gu', 'ziffer:89138', 'grippe_60'] && $je['psy_gespraech']['n'] === 5 && $je['gu']['betrag'] === 21000 && $je['besuch']['vers'] === 6, 'umgebrochene Bezeichnungen, Zahlen in der ersten oder letzten Zeile: ' . json_encode(array_keys($je)));
check($d['faelle']['2026-2'] === [88, 2, 90, 121] && $d['verah'] === 1, 'Fälle, VERAH');
$l = $d['listen']; $g = array_map(static fn(array $y): string => $y['n'] . ' ' . $y['l'] . ' ' . $y['g'], $l['fehler']['gruppen']);
check($l['fehler']['n'] === 4 && in_array('2 kontakt doppelt', $g, true) && in_array('1 p3 zu_wenig', $g, true) && in_array('1  ', $g, true) && $l['fehler']['seiten'] === [7, 8] && $l['zurueck']['gruppen'][0]['g'] === 'pruefung' && $l['korrektur']['betrag'] === -600, 'Listen nur gezählt: ' . json_encode($l)); $sauber((string)json_encode($x['daten'], JSON_UNESCAPED_UNICODE), 'das Gelesene');
$y = $lies(aw_nachweis(['forderung' => true]))[0]['daten']; check($y['fehler'] === [] && $y['buchung']['schluss'] < 0, 'Schlussforderung');
// Text ohne feste Spalten: andere Umbrüche, ein Leerzeichen statt vieler
$t = Pruefstatistik::text(aw_nachweis()); [$a] = Bescheid::lesen($t); [$b] = Bescheid::lesen((string)preg_replace('/ {3,}/', '  ', $t)); check($a['daten'] === $b['daten'], 'Spaltenlage egal');
check(Bescheid::lesen(str_replace("\n", "\r\n", str_replace(' €', "\u{A0}€", $t)))[0]['daten'] === $a['daten'], 'Zeilenenden, geschütztes Leerzeichen');
// Unbekannte Zeile: gezählt mit Betrag, ohne Text
$fremd = aw_sp('Ganz neue Leistung für Schneckenbühl', [['2', 66], ['2', 80], ['5,00 €', 96], ['10,00 €', 116]]); $y = $lies(aw_nachweis(['zeile' => $fremd, 'falsch' => 1000, 'leistung' => [...AW_LEISTUNG]]))[0]['daten'];
check($y['unbekannt'] === [['art' => 'leistung', 'q' => '2026-2', 'n' => 1, 'betrag' => 1000]] && !str_contains((string)json_encode($y, JSON_UNESCAPED_UNICODE), 'Ganz neue'), 'unbekannte Zeile ohne Text');
check(in_array('zwischensumme', $lies(aw_nachweis(['falsch' => 5]))[0]['daten']['fehler'], true), 'Summe stimmt nicht: gesagt');
// Eine Ziffer aus der Zeile davor ist keine Leistung (dort könnte eine Postleitzahl stehen)
$y = Bescheid::verbinden([['99999 Beispielstadt', null], ['Etwas Unbekanntes', 1]], []); check($y === [['', 1]], 'keine Postleitzahl als Ziffer');
// Eine fünfstellige Zahl vor einem Namen (Patientennummer, Postleitzahl) ist keine Ziffer, auch nicht in den Listen
$fremd = aw_sp('87654 Schneckenbühl, Liselotte', [['2', 66], ['2', 80], ['5,00 €', 96], ['10,00 €', 116]]); $y = $lies(aw_nachweis(['zeile' => $fremd]))[0]['daten'];
check($y['unbekannt'][0]['n'] === 1 && $y['unbekannt'][0]['betrag'] === 1000 && !str_contains((string)json_encode($y), '87654'), 'unbekannte Zahl in der Detailübersicht');
foreach (['87654 Zwirbelmann Kunigunde', '89140 Zwirbelmann Kunigunde'] as $n) { $y = Bescheid::lesen(str_replace('Persönlicher Arzt-Patienten-Kontakt', $n, $t))[0]['daten']; check($y['listen']['fehler']['n'] === 4 && !str_contains((string)json_encode($y['listen'], JSON_UNESCAPED_UNICODE), substr($n, 0, 5)), 'keine freie Ziffer in den Listen'); }
$y = $lies(aw_honorar('2/2026', ['gop' => [['03003', 'Versichertenpausch', 24, 400, 640000, 640000], ['87654', 'Zwirbelmann', 24, 3, 500, 400], ['32004', 'Laborbeispiel', 2, 1, 100, 100]]]))[0]['daten'];
check($y['fehler'] === [] && array_column($y['gop']['gkv'], 0) === ['03003', '32004'] && $y['unbekannt'] === ['gkv' => [1, 500, 400]] && !str_contains((string)json_encode($y), '87654') && array_column(BescheidWerte::kv($y['gop']['gkv'], null, true, $y['unbekannt']['gkv']), 'betrag', 'name')['eine Zeile nicht erkannt'] === BescheidWerte::nano(500), 'unbekannte Zahl bei der KV: gezählt, nicht gezeigt');
// Tabelle über zwei Seiten: Die Folgeseite wiederholt den Titel, allein oder mit Quartal
foreach (["Detailübersicht Vertragsleistung\n", "Detailübersicht Vertragsleistung\nLeistungsquartal 2/2026\n"] as $n) check(($y = $lies(aw_nachweis(['titel' => $n]))[0]['daten']) === $a['daten'], 'Titel wiederholt: ' . json_encode([$y['fehler'], count($y['zeilen'])]));
// Fehlende Seiten, erste Seite und Detailübersicht verschieden
check($a['daten']['hinweise'] === [], 'vollständig: kein Hinweis'); check($lies(aw_nachweis(['ohne' => 'ÜBERSICHT BEHANDLUNGSFÄLLE']))[0]['daten']['hinweise'] === ['seiten', 'faelle'], 'Seite mit den Fällen fehlt');
check(Bescheid::lesen(preg_replace('/Detailübersicht Impfung.*?Gesamtsumme[^\n]*\n/su', '', $t, 1))[0]['daten']['hinweise'] === ['seite1'], 'Impfungen fehlen in der Detailübersicht');
// Andere Verträge, Verwechslung BKK und BAHN-BKK
foreach (['TK_HZV' => ['TK', 'TK'], 'EK_BY_HZV' => ['EK Bayern', 'EK BY S12'], 'BKK_BY_HZV' => ['BKK Bayern', 'BKK BY'], 'BKK_BAHN_HZV' => ['BAHN-BKK', 'BAHN-BKK'], 'SI_IKK_HZV' => ['IKK classic', 'IKK CL']] as $v => [$n, $b]) check(($y = $lies(aw_nachweis(['vertrag' => $n, 'buchung' => $b]))[0])['vertrag'] === $v && $y['daten']['fehler'] === [], "Vertrag $v");
check(str_contains(scheitert(static fn() => $lies(aw_nachweis(['vertrag' => 'Fantasiekasse', 'buchung' => 'FK'])), 'unbekannter Vertrag'), 'kennt Praxisherz noch nicht'), 'unbekannter Vertrag: gesagt, kein Rat ins Leere');
foreach (['kein PDF' => 'Hallo', 'leeres PDF' => aw_textpdf(['']), 'anderes PDF' => aw_textpdf(['Ein Brief an Schneckenbühl, Liselotte']), 'abgeschnitten' => substr(aw_nachweis(), 0, 900), 'Quartal läuft' => aw_nachweis(['quartal' => '4/2026'])] as $n => $p) $sauber(scheitert(static fn() => $ein($p), $n), $n);
check(Speicher::zahl('SELECT COUNT(*) FROM bescheide') === 0, 'nichts gespeichert');

// ---- KV
[$x] = $lies(aw_honorar()); $d = $x['daten'];
check($x['art'] === 'honorar' && $x['quartal'] === '2026-2' && $x['datum'] === '2026-09-23' && $d['fehler'] === [] && $d['summen']['gesamt'] === [510, 895000] && $d['mit_honorar'] === 500 && $d['fallwert'] === 1790, 'Honorarzusammenstellung: ' . json_encode($d['summen']));
check($d['gop']['gkv'][1] === ['03230', 24, 120, 180000, 170000] && count($d['gop']['sonst']) === 1 && array_column($d['quoten'], 2) === [944444, 1000000, 1000000], 'Ziffern und nur Quoten der Hausärzte: ' . json_encode($d['quoten'])); $sauber((string)json_encode($x, JSON_UNESCAPED_UNICODE), 'die Honorarzusammenstellung');
check($lies(aw_honorar('2/2026', ['falsch' => 5000]))[0]['daten']['fehler'] === ['zusammenfassung'], 'falsche Summe der KV');
[$x] = $lies(aw_bewertung()); check($x['art'] === 'napa' && $x['daten'] === ['fehler' => [], 'hinweise' => [], 'n' => 500, 'ebm' => 238000, 'selektiv' => 100, 'hoechst' => 204000, 'punkte' => 240000, 'quote' => 8500], 'Bewertung 03060: ' . json_encode($x['daten'])); check($lies(aw_bewertung('2/2026', 100))[0]['daten']['fehler'] === ['napa'], 'Höchstwert falsch');
$mitText = Pruefstatistik::text(aw_honorar()) . "\f" . Pruefstatistik::text(aw_bewertung()); check(array_column(Bescheid::lesen($mitText), 'art') === ['honorar', 'napa'], 'beide in einem PDF');

// ---- Viele nacheinander, eine kaputt; doppelt, neuer, älter, anderer Arzt. Hier fehlt die Nummer des Arztes auf dem Nachweis; mit Nummer: bescheide-mehrere.php
$ohneNr = ['haevg' => '', 'lanr' => ''];
$dateien = []; foreach (['1/2026', '2/2026'] as $q) foreach ([['AOK Bayern', 'AOK BY S15'], ['TK', 'TK'], ['EK Bayern', 'EK BY S12'], ['BKK Bayern', 'BKK BY'], ['BAHN-BKK', 'BAHN-BKK'], ['IKK classic', 'IKK CL']] as [$v, $b]) $dateien[] = aw_nachweis(['quartal' => $q, 'vertrag' => $v, 'buchung' => $b, 'kuerzung' => $v === 'AOK Bayern' ? 10000 : 0] + $ohneNr);
array_splice($dateien, 3, 0, ['%PDF-1.4 kaputt']); $dateien[] = aw_honorar(); $dateien[] = aw_bewertung(); $dateien[] = aw_hw0021(); $gut = $schlecht = 0;
foreach ($dateien as $p) try { check($ein($p)['stand'] === 'neu', 'neu'); $gut++; } catch (InvalidArgumentException) { $schlecht++; }
check([$gut, $schlecht] === [15, 1] && count(Bescheid::zum('2026-2')) === 8 && count(Bescheid::zum('2026-1')) === 6 && count(Pruefstatistik::bestand()) === 1, "viele Dateien: $gut gelesen, $schlecht nicht");
check($ein($dateien[0])['stand'] === 'da' && $ein(aw_hw0021())['stand'] === 'da', 'noch einmal: schon da');
$neu = ['quartal' => '1/2026', 'datum' => '20.11.2026', 'kuerzung' => 20000] + $ohneNr; check($ein(aw_nachweis($neu))['stand'] === 'ersetzt' && $ein($dateien[0])['stand'] === 'aelter' && Bescheid::zum('2026-1')[0]['daten']['buchung']['kuerzung'] === 20000, 'neuerer ersetzt, älterer nicht');
check($ein(aw_nachweis(['leistung' => array_slice(AW_LEISTUNG, 0, 6)] + $neu))['stand'] === 'anderer' && count(Bescheid::zum('2026-1')) === 6, 'gleicher Tag, andere Summen: nicht still ersetzt');
$aok = static fn(): array => array_values(array_filter(Bescheid::zum('2026-1'), static fn(array $y): bool => $y['vertrag'] === 'AOK_BY_HZV'))[0]['daten']; $wahl = static fn(): int => count(array_filter(BescheidWerte::vorschlaege(), static fn(array $y): bool => str_starts_with($y['id'], '2026-1|') && str_ends_with($y['feld'], '.AOK_BY_HZV') && $y['wahl']));
check($aok()['hinweise'] === ['ohne'] && $wahl() === 0 && $ein(aw_nachweis($neu))['stand'] === 'da', 'zweiter Arzt: danach nichts vorgewählt'); Bescheid::entfernen('2026-1', 'hzv', 'AOK_BY_HZV'); check($ein(aw_nachweis($neu))['stand'] === 'neu' && $wahl() > 0, 'gelöscht und neu gelesen: wieder vorgewählt');
$arzt2 = ['leistung' => array_slice(AW_LEISTUNG, 0, 3), 'eingeschrieben' => 40]; foreach (['19.11.2026', '22.11.2026'] as $n) check($ein(aw_nachweis(['datum' => $n] + $arzt2 + $neu))['stand'] === 'anderer' && $aok()['faelle']['2026-1'][3] === 121, 'zweiter Arzt an einem anderen Tag ersetzt nicht: ' . $n);
$y = BescheidAnsicht::ergebnis(['art' => 'hzv', 'vertrag' => 'AOK_BY_HZV', 'quartal' => '2026-1', 'stand' => 'anderer', 'stimmt' => true]); check($y['nicht'] && $y['stufe'] === 'warn' && str_contains($y['text'], 'anderen Arzt'), 'zählt nicht als gelesen');
Bescheid::entfernen('2026-1', 'hzv', 'AOK_BY_HZV'); $ein(aw_nachweis($neu));
$roh = ''; foreach (glob("$dir/daten/auswertung.db*") as $f) $roh .= file_get_contents($f); $sauber($roh, 'die Datenbank'); foreach (['kaputt', '%PDF'] as $n) check(!str_contains($roh, $n), 'keine Datei gespeichert');

// ---- Vergleich
lies(aw_beispiel('hzv'), '2026-2'); lies(aw_beispiel('ebm'), '2026-2'); $z = new Zuschlaege('2026-2'); $aok = Bescheid::zum('2026-2')[0]['daten'];
$v = BescheidWerte::hzv('AOK_BY_HZV', '2026-2', $aok, $z); $je = array_column($v['zeilen'], null, 'name');
check($v['verglichen'] && $je['Besuch']['n'] === 7 && $je['Besuch']['en'] === 44 && $je['Psychosomatik (35100, 35110)']['en'] === 39 && $je['Grundpauschale (P2)']['eigen'] === null, 'Vergleich vor dem Übernehmen'); foreach ([$v['zeilen'], BescheidWerte::kv(Bescheid::zum('2026-2')[6]['daten']['gop']['gkv'], $z)] as $l) { $u = array_map(static fn(array $y): int => abs((int)$y['betrag'] - (int)$y['eigen']), $l); $s = $u; rsort($s); check($u === $s, 'größter Unterschied oben, auch ohne Gegenstück'); } check(array_sum(array_column(array_filter($v['zeilen'], static fn(array $y): bool => $y['betrag'] !== null), 'betrag')) === BescheidWerte::nano($aok['buchung']['leistung'] + $aok['buchung']['impfung']), 'keine Zeile verloren');
$summe = 0; foreach ($z->zeilen['hzv'] as $y) if (str_starts_with($y['vertrag'], 'AOK')) $summe += (int)$y['summe']; foreach ($z->ergebnis['hzv']['vertraege']['AOK_BY_HZV']['posten'] as $p) $summe += $p['betrag']; check(array_sum(array_column($v['zeilen'], 'eigen')) === $summe, 'eigene Beträge genau einmal');
$kv = BescheidWerte::kv(Bescheid::zum('2026-2')[6]['daten']['gop']['gkv'], $z); check(array_column($kv, null, 'name')['03230']['honorar'] === 1_700_000_000_000, 'Ziffern der KV');

// ---- Werte übernehmen: gesammelt, nichts still
$l = array_column(BescheidWerte::vorschlaege(), null, 'id'); check(isset($l['2026-2|e.AOK_BY_HZV'], $l['2026-1|k.TK_HZV'], $l['2026-2|faelle_kv'], $l['a:verband']) && $l['2026-2|e.AOK_BY_HZV']['neu'] === '121' && $l['2026-2|k.AOK_BY_HZV']['neu'] === '90' && $l['2026-2|c.AOK_BY_HZV']['neu'] === '40' && $l['2026-2|e.AOK_BY_HZV']['wahl'], 'Vorschläge aus allen Verträgen und Quartalen: ' . implode(' ', array_keys($l)));
check(!array_filter($l, static fn(array $y): bool => $y['art'] === 'genehmigung') && !$l['2026-2|b:AOK_BY_HZV.p2']['wahl'] && isset($l['2026-2|b:TK_HZV.p2']) && !isset($l['2026-2|b:TK_HZV.psycho']) && !isset($l['2026-2|k1.BKK_BY_HZV'], $l['2026-2|k.BKK_BY_HZV']), 'Merkmale stehen unter Ärzte und Qualifikationen, Beträge nicht vorgewählt, Altersstufen nicht geraten');
Einst::setzen('quartal:2026-2', ['e.AOK_BY_HZV' => 99, 'krit_vor' => 8]); $l = array_column(BescheidWerte::vorschlaege(), null, 'id'); check($l['2026-2|e.AOK_BY_HZV']['alt'] === '99' && !$l['2026-2|e.AOK_BY_HZV']['wahl'], 'anderer Wert da: gezeigt, nicht vorgewählt');
scheitert(static fn() => BescheidWerte::uebernehmen([]), 'nichts angehakt'); scheitert(static fn() => BescheidWerte::uebernehmen(['2026-2|k.AOK_BY_HZV', '2026-2|krit_vor']), 'fremde Kennung'); check(!isset(Angaben::quartal('2026-2')['k.AOK_BY_HZV']), 'dann gar nichts');
$n = BescheidWerte::uebernehmen(['2026-2|k.AOK_BY_HZV', '2026-2|kz.AOK_BY_HZV', '2026-2|kb.AOK_BY_HZV', '2026-1|e.TK_HZV', '2026-2|b:AOK_BY_HZV.p2', 'a:verband']); $a = Angaben::quartal('2026-2');
check($n === 6 && $a['e.AOK_BY_HZV'] === 99 && $a['krit_vor'] === 8 && $a['k.AOK_BY_HZV'] === 90 && (float)$a['kz.AOK_BY_HZV'] === 100.0 && Angaben::quartal('2026-1')['e.TK_HZV'] === 121 && Angaben::dauerhaft()['verband'] === true && RegelEinst::alle()['qualifikationen'] === [], 'übernommen, der Rest bleibt: ' . json_encode($a));
$s = Regelstand::hzv('2026-2')->daten; check(Regelstand::betrag($s, 'AOK_BY_HZV.p2', Angaben::eigene(), '2026-2')['wert'] === 43.0 && !Regelstand::betrag($s, 'AOK_BY_HZV.p2', Angaben::eigene(), '2026-1')['eigen'], 'Betrag gilt ab dem Quartal des Nachweises');
Angaben::betraegeSpeichern($s, ['AOK_BY_HZV.p2' => '44,00'], '2026-3'); check(Regelstand::betrag($s, 'AOK_BY_HZV.p2', Angaben::eigene(), '2026-3')['wert'] === 44.0, 'in den Einstellungen änderbar'); Angaben::betragZurueck($s, 'AOK_BY_HZV.p2', '2026-3'); check(!Regelstand::betrag($s, 'AOK_BY_HZV.p2', Angaben::eigene(), '2026-3')['eigen'], 'und zurück auf die Vorgabe');
check(!isset(array_column(BescheidWerte::vorschlaege(), null, 'id')['2026-2|k.AOK_BY_HZV']) && BescheidWerte::verah(), 'Übernommenes ist weg, VERAH nur als Hinweis');
$ein(aw_nachweis(['quartal' => '3/2026', 'falsch' => 7])); check(!array_filter(BescheidWerte::vorschlaege(), static fn(array $y): bool => $y['q'] === '2026-3' && $y['wahl']), 'Summen gehen nicht auf: nichts vorgewählt');

// Ein alter Nachweis überschreibt spätere Beträge nicht
Einst::weg('betraege'); foreach (['1/2026' => 4100, '2/2026' => 4300] as $q => $c) { Bescheid::entfernen(substr($q, 2) . '-' . $q[0], 'hzv', 'AOK_BY_HZV'); $m = AW_LEISTUNG; $m[1][3] = $c; $ein(aw_nachweis(['quartal' => $q, 'leistung' => $m])); }
$gilt = static fn(string $q): array => array_slice(Regelstand::betrag(Regelstand::hzv($q)->daten, 'AOK_BY_HZV.p2', Angaben::eigene(), $q), 0, 2); $vor = $gilt('2026-2'); $l = array_column(BescheidWerte::vorschlaege(), null, 'id');
check(str_contains($l['2026-1|b:AOK_BY_HZV.p2']['hinweis'], 'nur bis zum 1. Quartal 2026'), 'gesagt, wie lange der Betrag gilt'); BescheidWerte::uebernehmen(['2026-1|b:AOK_BY_HZV.p2']); check($gilt('2026-1')['wert'] === 41.0 && $gilt('2026-2') === $vor && $gilt('2026-4') === $vor, 'gilt nur bis zum nächsten Nachweis mit anderem Betrag');
BescheidWerte::uebernehmen(['2026-2|b:AOK_BY_HZV.p2']); check($gilt('2026-1')['wert'] === 41.0 && $gilt('2026-3')['wert'] === 43.0, 'der spätere gilt weiter'); Einst::weg('betraege'); BescheidWerte::uebernehmen(['2026-1|b:AOK_BY_HZV.p2', '2026-2|b:AOK_BY_HZV.p2']); check($gilt('2026-1')['wert'] === 41.0 && $gilt('2026-3')['wert'] === 43.0, 'beide zusammen');

// ---- Seite
$h = glatt(BescheidAnsicht::seite(['q' => '2026-2'])); $sauber($h, 'die Seite');
foreach (['HZV, alle Verträge', 'Werte übernehmen', 'Zeile für Zeile', 'steht im Nachweis selbst (Seite 7 bis 9)', '2 ×</b> Persönlicher Arzt-Patienten-Kontakt: am selben Tag schon abgerechnet', 'andere Leistung: anderer Grund', 'Hausarzt-MGV <b>94,44 %', 'data-loeschen', 'Fallwert 17,90 €'] as $t) check(str_contains($h, $t), "Seite: $t");
check(str_contains(glatt(BescheidAnsicht::seite(['q' => '2026-3'])), 'Die Summen gehen nicht auf') && str_contains(glatt(BescheidAnsicht::hinweis('2026-2')), 'HZV') && BescheidAnsicht::hinweis('2025-1') === '', 'Warnung und Hinweis je Quartal');
Zahl::$geld = false; $h = glatt(BescheidAnsicht::seite(['q' => '2026-2'])); check(preg_match('/\d €/u', $h) === 0 && !str_contains($h, 'id="werte"') && BescheidAnsicht::hinweis('2026-2') === '', 'ausgeblendet: kein Betrag'); Zahl::$geld = true;
Ansicht::$r['admin'] = Ansicht::$r['einlesen'] = false; $h = BescheidAnsicht::seite([]); check(!str_contains($h, 'id="werte"') && !str_contains($h, 'data-aw-bescheide') && !str_contains($h, 'bescheid-weg'), 'ohne Recht nur ansehen');
check(Bescheid::entfernen('2026-2', 'hzv', 'AOK_BY_HZV') && !Bescheid::entfernen('2026-2', 'hzv', 'AOK_BY_HZV'), 'löschen');

// ---- Anderes Land, alte Datenbank, Aufräumen
praxis('HE', 'Hessen'); check(Regelwerk::bescheid() === null && Bescheid::namen() === '', 'ohne Pakete kein Bescheid'); scheitert(static fn() => $ein(aw_honorar()), 'Hessen kennt ihn nicht'); $h = BescheidAnsicht::seite([]); check(!preg_match('/AOK Bayern|KVB/', $h), 'nichts Bayerisches'); praxis();
Speicher::tun('DROP TABLE bescheide'); Speicher::tun('PRAGMA user_version = 5'); Speicher::zuruecksetzen(); check(Bescheid::bestand() === [] && $ein(aw_bewertung())['stand'] === 'neu', 'Fassung 5 bekommt die Tabelle');
$sp = static fn(PDO $p): string => (string)$p->query("SELECT sql FROM sqlite_master WHERE name = 'bescheide'")->fetchColumn(); $m = new PDO('sqlite::memory:'); $m->exec((string)file_get_contents(dirname(__DIR__) . '/lib/schema.sql')); check($sp($m) === $sp(Speicher::pdo()), 'gleiche Tabelle in neuer und alter Datenbank');
Einst::setzen('aufheben', 3); heute('2031-10-05'); Einlesen::aufraeumen(); check(Bescheid::bestand() === [], 'Aufbewahrungsfrist gilt auch hier');
echo "Auswertung, Bescheide: ok\n";
