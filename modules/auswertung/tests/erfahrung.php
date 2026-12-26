<?php
declare(strict_types=1);
// Berechnung und Bescheid: Abweichung je Teil, Vorschlag für Quartale ohne Bescheid, übernehmen, anwenden nur in der Anzeige. Alles erfunden und von Hand nachgerechnet.
require __DIR__ . '/hilfe.php'; require __DIR__ . '/beispiel-erfahrung.php'; require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, Bescheid, BescheidAnsicht, BescheidWerte, Einst, Erfahrung, ErfahrungAnsicht, Export, Kennzahlen, Regeln, Gruppen, Regelstand, Speicher, StartAnsicht, UebersichtAnsicht, Vergleich, VerlaufAnsicht, Zahl, ZuschlagAnsicht, Zuschlaege};

$dir = einrichten(); praxis(); heute('2027-01-05'); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung'; $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer");
const E = Zahl::EURO; const AOK = 'AOK_BY_HZV'; const BKK = 'BKK_BY_HZV';
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'betraege', 'aerzte', 'admin'], true);
$teil = static fn(string $t): array => Erfahrung::uebersicht()[$t]; $m = static fn(string $t, string $q): array => array_column($teil($t)['quartale'], null, 'q')[$q]; $glatt = static fn(string $h): string => glatt(html_entity_decode((string)preg_replace('/\s+/', ' ', strip_tags($h))));
Einst::vertraegeSetzen([AOK, BKK]);

// ---- Vorschlag, nur Rechnen
$v = static fn(float ...$w): array => Erfahrung::vorschlag(array_map(static fn(int $i, float $x): array => ['q' => Zuschlag($i), 'prozent' => $x], array_keys($w), $w)); function Zuschlag(int $i): string { return PraxisherzAuswertung\Quartal::minus('2026-3', $i); }
$kurz = static fn(array $x): array => [$x['art'], $x['p'], $x['wahl']];
check($kurz($v()) === ['keine', null, false], 'nichts vergleichbar');
check($kurz($x = $v(-2.4)) === ['vorschlag', -24, false] && $x['warum'] === 'aus einem Quartal, noch unsicher', 'ein Quartal: nicht vorgewählt');
check($kurz($v(-2.0, -3.0)) === ['vorschlag', -25, true] && $kurz($v(2.0, 6.9)) === ['vorschlag', 45, true] && $kurz($v(1.0, 6.0))[2] === true, 'zwei Quartale, Mitte: (−2,0 − 3,0) / 2 = −2,5');
check($kurz($x = $v(1.0, 6.1)) === ['vorschlag', 36, false] && glatt($x['warum']) === 'die Quartale liegen weit auseinander: +1,0 % bis +6,1 %', 'Spanne über 5 Punkte: ' . json_encode($x));
check($kurz($x = $v(-1.0, 3.0)) === ['vorschlag', 10, false] && glatt($x['warum']) === 'mal mehr, mal weniger: −1,0 % bis +3,0 %', 'Vorzeichenwechsel');
// Vier: sortiert −4,0 −3,0 −2,0 −1,6, Mitte (−3,0 − 2,0) / 2; das fünfte zählt nicht
check($kurz($x = $v(-2.0, -4.0, -1.6, -3.0, 50.0)) === ['vorschlag', -25, true] && $x['aus'] === ['2026-3', '2026-2', '2026-1', '2025-4'], 'vier Quartale, Median: ' . json_encode($x));
check($kurz($x = $v(-10.0, 10.0)) === ['schwankt', 0, false] && $x['warum'] !== '' && $kurz($v(-2.0, 2.0))[0] === 'passt', 'große Streuung ist nicht „passt“'); check($kurz($v(0.46))[0] === 'passt' && $kurz($v(15.04, 15.04)) === ['vorschlag', 150, true] && $v(-2.5, -4.0, -3.0, -2.0)['p'] === -28, 'an den Grenzen');
check($kurz($v(0.4, 0.3)) === ['passt', 4, false] && $kurz($v(-0.49))[0] === 'passt' && $kurz($v(0.5, 0.5)) === ['vorschlag', 5, true], 'unter 0,5 % passt die Berechnung');
check($kurz($v(15.0, 15.0))[0] === 'vorschlag' && $kurz($v(15.1, 15.2)) === ['gross', 152, false] && $kurz($v(-22.0))[0] === 'gross', 'über 15 % keine Pauschale');
check([Erfahrung::anteil(1000 * E, -24), Erfahrung::anteil(1000 * E, 300), Erfahrung::anteil(5, 100), Erfahrung::anteil(4, 100), Erfahrung::anteil(-5, 100)] === [-24 * E, 300 * E, 1, 0, -1], 'Zehntelprozent, kaufmännisch gerundet');

// ---- HZV: BKK hat 1.000 € in der Statistik, sonst nichts gerechnet; im Nachweis stehen 960 € und eine Korrektur für 4/2024, die nicht zählt
foreach (['2025-4', '2026-1', '2026-2', '2026-3', '2026-4'] as $q) statistik($q, 'hzv', [['BKK_BY_HZV', '89138', 10, 1000.0], ['AOK_BY_HZV_S15', '89138', 10, 2000.0]]);
$posten = static fn(string $q, string $t): int => array_sum(array_column((new Zuschlaege($q))->ergebnis['hzv']['vertraege'][$t]['posten'], 'betrag')); check($posten('2026-3', BKK) === 0 && $posten('2026-3', AOK) === 0, 'ohne Angaben nur die Statistik');
foreach (['2025-4', '2026-3', '2026-4'] as $q) { $u = (new Zuschlaege($q))->umsatz(); check(Erfahrung::basis(AOK, $u) + Erfahrung::basis(BKK, $u) === $u['hzv']['summe'], "Verträge ergeben zusammen die HZV, $q"); }
nachweis('2026-3', BKK, 96000); $x = $m(BKK, '2026-3');
check([$x['grund'], $x['bescheid'], $x['eigen'], round($x['prozent'], 6)] === ['', 960 * E, 1000 * E, -4.0] && $kurz($teil(BKK)['vorschlag']) === ['vorschlag', -40, false] && !$teil(BKK)['neu'], '960 von 1.000 = −4 %: ' . json_encode($x));
nachweis('2026-2', BKK, 98000); check($kurz($teil(BKK)['vorschlag']) === ['vorschlag', -30, true] && $teil(BKK)['neu'], 'zwei Quartale: −4 und −2, Mitte −3');
nachweis('2026-1', BKK, 97000); nachweis('2025-4', BKK, 97500); check($kurz($teil(BKK)['vorschlag']) === ['vorschlag', -28, true], 'vier Quartale: −4 −3 −2,5 −2, Mitte −2,75: ' . json_encode($teil(BKK)['vorschlag']));

// ---- Abzug wegen Mengenbegrenzung: 2.000 € gerechnet, 2.000 € Leistungen, davon 100 € gekürzt. Er steht auf beiden Seiten, ob übernommen oder nicht, und steckt nie in der Pauschale
foreach (['2026-2', '2026-3'] as $q) nachweis($q, AOK, 200000, 10000); $x = $m(AOK, '2026-3');
check([$x['bescheid'], $x['eigen'], (float)$x['prozent']] === [1900 * E, 1900 * E, 0.0] && $teil(AOK)['vorschlag']['art'] === 'passt' && Erfahrung::abweichungen(AOK, '2026-3') === [] && Erfahrung::basis(AOK, (new Zuschlaege('2026-4'))->umsatz()) === 2000 * E, 'Abzug noch nicht übernommen: ' . json_encode($x));
foreach (['2026-2', '2026-3'] as $q) Angaben::quartalSpeichern($q, ['kz.' . AOK => '100', 'kb.' . AOK => '2000'], Regelstand::hzv($q)); $x = $m(AOK, '2026-3');
check([$x['bescheid'], $x['eigen'], (float)$x['prozent']] === [1900 * E, 1900 * E, 0.0] && $teil(AOK)['vorschlag']['art'] === 'passt', 'Abzug übernommen: ' . json_encode($x));
check(Erfahrung::basis(AOK, (new Zuschlaege('2026-4'))->umsatz()) === 1900 * E, 'das Quartal ohne Nachweis schätzt dieselben 5 %');
// Holt ein späterer Nachweis 50 € für 3/2026 nach, sinken beide Seiten; die Karte wählt deshalb nichts vor
$d = array_values(array_filter(Bescheid::zum('2026-2'), static fn(array $b): bool => $b['vertrag'] === AOK))[0]['daten']; $alt = $d; $d['buchung']['kuerzung_frueher'] = ['2026-3' => 5000]; ablegen('2026-2', 'hzv', AOK, $d); $x = $m(AOK, '2026-3'); check([$x['bescheid'], $x['eigen']] === [1850 * E, 1850 * E] && $teil(AOK)['vorschlag']['art'] === 'passt', 'nachgeholter Abzug: ' . json_encode($x)); ablegen('2026-2', 'hzv', AOK, $alt);
// 95 € weniger als gerechnet (1.805 statt 1.900) sind −5 % vom Rest nach dem Abzug; für 4/2026: 2.000 − 100 (Abzug) − 95 (Pauschale)
foreach (['2026-2', '2026-3'] as $q) nachweis($q, AOK, 190500, 10000); check($kurz($teil(AOK)['vorschlag']) === ['vorschlag', -50, true], 'Pauschale nach dem Abzug: ' . json_encode($teil(AOK))); Erfahrung::setzen(AOK, '-5', 'x'); check(Erfahrung::fuer('2026-4', (new Zuschlaege('2026-4'))->umsatz())[0]['betrag'] === -95 * E, 'erst der Abzug, dann die Pauschale'); Einst::weg('erfahrung'); foreach (['2026-2', '2026-3'] as $q) nachweis($q, AOK, 200000, 10000);

// ---- Ist für denselben Unterschied noch ein Wert zu übernehmen, geht er vor: P2 zu 48,15 € statt 53,50 €, 40 Patienten
foreach (['2026-2', '2026-3', '2026-4'] as $q) Angaben::quartalSpeichern($q, ['k.' . AOK => '40', 'kz.' . AOK => '', 'kb.' . AOK => ''], Regelstand::hzv($q)); $p2 = static fn(int $cent): array => ['zeilen' => [['art' => 'leistung', 'q' => '', 'id' => 'ziffer:89138', 'n' => 10, 'vers' => 10, 'einzel' => 20000, 'betrag' => 200000], ['art' => 'leistung', 'q' => '', 'id' => 'p2', 'n' => 40, 'vers' => 40, 'einzel' => $cent, 'betrag' => 40 * $cent]]];
foreach (['2026-2', '2026-3'] as $q) { $z = $p2(4815); foreach ($z['zeilen'] as &$y) $y['q'] = $q; unset($y); nachweis($q, AOK, 392600, 0, $z); }
$x = $teil(AOK); check($kurz($x['vorschlag']) === ['vorschlag', -52, false] && str_contains($x['vorschlag']['warum'], 'zuerst oben die Werte aus dem Bescheid übernehmen (Betrag: ') && !$x['neu'] && !str_contains(ErfahrungAnsicht::hinweis('2026-4'), 'AOK'), '−214 von 4.140 = −5,2 %, aber der Einzelbetrag geht vor: ' . json_encode($x['vorschlag'], JSON_UNESCAPED_UNICODE));
Erfahrung::setzen(AOK, '-5,2', 'x'); $w = array_filter(BescheidWerte::vorschlaege(), static fn(array $y): bool => $y['art'] === 'betrag'); check($w !== [], 'Einzelbetrag steht zur Übernahme'); BescheidWerte::uebernehmen(array_column($w, 'id')); $t = $glatt(ErfahrungAnsicht::hinweis('2026-4'));
check($teil(AOK)['vorschlag']['art'] === 'passt' && str_contains($t, 'HZV AOK: Die Berechnung passt inzwischen auch ohne Pauschale. Bitte ausschalten, sonst zählt der Unterschied doppelt.') && str_contains($glatt(ErfahrungAnsicht::karte()), 'Bitte ausschalten, sonst zählt'), 'beides übernommen: am Quartal deutlich gesagt: ' . $t);
Erfahrung::ausschalten(AOK, 'x'); check(!str_contains(ErfahrungAnsicht::hinweis('2026-4'), 'AOK'), 'danach still'); Einst::weg('erfahrung'); Einst::weg('betraege'); foreach (['2026-2', '2026-3', '2026-4'] as $q) Angaben::quartalSpeichern($q, ['k.' . AOK => ''], Regelstand::hzv($q)); foreach (['2026-2', '2026-3'] as $q) nachweis($q, AOK, 200000, 10000);

// ---- Nicht vergleichbar, jedes Mal mit Grund
$grund = static function (string $q, array $mehr, string $soll) use ($m, $teil): void { nachweis($q, BKK, 96000, 0, $mehr); $x = $m(BKK, $q); check(str_contains($x['grund'], $soll) && $x['prozent'] === null && !in_array($q, $teil(BKK)['vorschlag']['aus'], true), "$soll: " . json_encode($x, JSON_UNESCAPED_UNICODE)); };
$grund('2026-3', ['fehler' => ['gesamtsumme']], 'Summen'); $grund('2026-3', ['hinweise' => ['mehrere']], 'weiteren Arztes'); $grund('2026-3', ['hinweise' => ['seiten', 'faelle']], 'fehlt vermutlich ein Teil'); $grund('2026-3', ['unbekannt' => [['art' => 'leistung', 'q' => '2026-3', 'n' => 1, 'betrag' => 500]]], 'nicht kennt');
nachweis('2026-3', BKK, 96000, 0, ['hinweise' => ['faelle'], 'unbekannt' => [['art' => 'leistung', 'q' => '2026-1', 'n' => 1, 'betrag' => 500]]]); check($m(BKK, '2026-3')['grund'] === '', 'nur die Fallübersicht fehlt, Unbekanntes aus einem anderen Quartal: vergleichbar');
statistik('2026-3', 'hzv', [['BKK_BY_HZV', '89138', 10, 1000.0], ['AOK_BY_HZV_S15', '89138', 10, 2000.0]], 0); $grund('2026-3', [], 'unvollständig'); statistik('2026-3', 'hzv', [['BKK_BY_HZV', '89138', 10, 1000.0], ['AOK_BY_HZV_S15', '89138', 10, 2000.0]]);
nachweis('2025-3', BKK, 96000); Speicher::tun("DELETE FROM bescheide WHERE vertrag = ? AND quartal IN ('2025-4','2026-1')", [BKK]); check(str_contains($m(BKK, '2025-3')['grund'], 'fehlt'), 'ohne Statistik'); Speicher::tun("DELETE FROM bescheide WHERE quartal = '2025-3'");
Einst::vertraegeSetzen([AOK]); check(str_contains($m(BKK, '2026-3')['grund'], 'nicht gewählt'), 'Vertrag nicht gewählt'); Einst::vertraegeSetzen([AOK, BKK]); nachweis('2026-3', BKK, 96000);

// ---- KV: gegen die gesetzlichen Kassen, ohne TI-Pauschale und ohne sonstige Kostenträger
foreach (['2026-2', '2026-3', '2026-4'] as $q) { statistik($q, 'ebm', [['', '03003', 100, 5000.0], ['', '03230', 60, 1000.0], ['', '35110', 10, 200.0]]); Angaben::quartalSpeichern($q, ['faelle_kv' => '100'], Regelstand::hzv($q)); }
Einst::setzen('angaben', ['ti_fehlt' => '0'] + (array)Einst::lesen('angaben', [])); $z = new Zuschlaege('2026-3'); $u = $z->umsatz(); $e = 6200 * E + array_sum(array_column($z->ergebnis['kv']['posten'], 'betrag')); check($u['kv']['ti'] > 0 && Erfahrung::basis('kv', $u) === $e, 'KV: Statistik 6.200 € und Zuschläge, ohne TI-Pauschale');
/** Bescheid wie die eigene Rechnung, dann eine Ziffer geändert */
$wie = static function (string $q, array $anders) { $z = new Zuschlaege($q); $je = ['03003' => [100, 500000], '03230' => [60, 100000], '35110' => [10, 20000]]; foreach ($z->ergebnis['kv']['posten'] as $p) { preg_match('/\d{5}[A-Z]?/', $p['ziffer'], $m); $je[$m[0]] ??= [$p['n'] ?? 1, 0]; $je[$m[0]][1] += (int)round($p['betrag'] / 10_000_000); }
    $l = []; foreach ($je as $k => [$n, $c]) $l[] = [(string)$k, $n, $c, $c]; foreach ($anders as $k => $x) { $l = array_values(array_filter($l, static fn(array $y): bool => $y[0] !== (string)$k)); if ($x) $l[] = [(string)$k, ...($x === 'quote' ? [60, $je[$k][1], $je[$k][1] - 10000] : $x)]; } honorar($q, $l); };
$wie('2026-3', []); check(abs($m('kv', '2026-3')['prozent']) < 0.001 && $teil('kv')['vorschlag']['art'] === 'passt' && Erfahrung::abweichungen('kv', '2026-3') === [], 'KV gleich: ' . json_encode([$m('kv', '2026-3'), Erfahrung::abweichungen('kv', '2026-3')], JSON_UNESCAPED_UNICODE));
// Quote bei 03230: 100 € weniger ausgezahlt; 35110 fehlt im Bescheid; 02300 mit 150 € nur im Bescheid
$wie('2026-3', ['03230' => 'quote', '35110' => [], '02300' => [15, 15000, 15000]]); $l = Erfahrung::abweichungen('kv', '2026-3');
check(array_map(static fn(array $y): array => [substr($y['name'], 0, 5), $y['art']], $l) === [['35110', 'zuviel'], ['02300', 'fehlt'], ['03230', 'quote']] && round($m('kv', '2026-3')['bescheid'] / E) === round(($e / E) - 200 + 150 - 100), 'die drei größten: ' . json_encode($l));
$t = $glatt($h = ErfahrungAnsicht::karte()); check(str_contains($t, 'nicht den vollen Betrag aus (Quote)') && str_contains($t, 'ist das besser als eine Pauschale') && str_contains($t, 'aus einem Quartal, noch unsicher') && str_contains($h, 'Trotzdem übernehmen') && !preg_match('/ style="|<script/', $h), 'Karte: ' . $t);
honorar('2026-3', [['03003', 100, 200000, 200000]]); $t = $glatt($h = ErfahrungAnsicht::karte()); check(str_contains($t, 'Hier fehlt vermutlich etwas Bestimmtes') && str_contains($h, 'Trotzdem eine Zahl eintragen') && str_contains($h, '/auswertung/einstellungen?q=2026-3#zuschlaege') && $teil('kv')['vorschlag']['art'] === 'gross', 'große Abweichung: ' . $t);
honorar('2026-3', [['03003', 100, 200000, 200000]], ['unbekannt' => ['gkv' => [1, 500, 400]]]); check(str_contains($m('kv', '2026-3')['grund'], 'nicht kennt (5,00'), 'KV mit unbekannter Leistung'); Speicher::tun("DELETE FROM bescheide WHERE art = 'honorar'");

// ---- Übernehmen: von selbst nichts; gilt ab dem ersten Quartal ohne Bescheid
$vor = json_encode([array_diff_key(Kennzahlen::quartal('2026-4', true), ['dazu' => 1]), Regeln::fuer(new Vergleich('2026-4', new Gruppen()))]); check(Erfahrung::gespeichert() === [] && Erfahrung::fuer('2026-4', (new Zuschlaege('2026-4'))->umsatz()) === [], 'nichts von selbst');
check(str_contains(ErfahrungAnsicht::hinweis('2026-4'), 'neuer Vorschlag für HZV BKK') && ErfahrungAnsicht::hinweis('2026-3') === '', 'Hinweis nur am Quartal ohne Bescheid: ' . ErfahrungAnsicht::hinweis('2026-4'));
foreach (['' => 'Zahl', 'abc' => 'Zahl', '2,45' => 'Zahl', '1e1' => 'Zahl', '30,1' => '-30 bis +30', '-31' => '-30 bis +30', '0' => 'Null', '--2' => 'Zahl'] as $w => $soll) check(str_contains(scheitert(static fn() => Erfahrung::setzen(BKK, (string)$w, 'x'), "Prozent $w"), $soll), "Prozent $w");
scheitert(static fn() => Erfahrung::setzen('TK_HZV', '1', 'x'), 'Teil ohne Bescheid'); scheitert(static fn() => Erfahrung::setzen('kv', '1', 'x'), 'KV ohne Bescheid');
foreach (['+30' => 300, '−30,0' => -300, '1.5 %' => 15, '–2,4' => -24] as $w => $p) check(Erfahrung::setzen(BKK, (string)$w, 'x') === $p, "Prozent $w");
Erfahrung::setzen(BKK, '-3,0', 'Dr. Erika Beispiel'); $g = Erfahrung::gespeichert()[BKK]; check([$g['p'], $g['ab'], $g['aus']] === [-30, '2026-4', ['2026-3', '2026-2']] && !$teil(BKK)['neu'], 'gespeichert: ' . json_encode($g));
$u4 = (new Zuschlaege('2026-4'))->umsatz(); $l = Erfahrung::fuer('2026-4', $u4); check(count($l) === 1 && [$l[0]['name'], $l[0]['betrag']] === [Erfahrung::name(BKK), -30 * E], '−3 % von 1.000 € = −30 €'); check(Erfahrung::fuer('2026-3', (new Zuschlaege('2026-3'))->umsatz()) === [], 'Quartal mit Bescheid ohne Pauschale');

// ---- Anzeige: eigene Zeile, Summe, Quelle; die reine Berechnung bleibt
Angaben::quartalSpeichern('2026-4', ['faelle_kv' => '100', 'hzv_patienten' => '50', 'kassenpatienten' => '140'], Regelstand::hzv('2026-4')); $x = Kennzahlen::quartal('2026-4', true); $w = $x['w'];
$d = ErfahrungAnsicht::dazu('umsatz', $x); check($d['wert'] === $w['umsatz'] - 30 * E && ErfahrungAnsicht::dazu('kv_fall', $x) === null && ErfahrungAnsicht::dazu('hzv_pat', $x)['wert'] === $w['hzv_pat'] - intdiv(30 * E, 50) && ErfahrungAnsicht::dazu('je_kasse', $x)['wert'] === $w['je_kasse'] - intdiv(30 * E, 140), 'Umsatz und Fallwerte');
$t = $glatt(ErfahrungAnsicht::zeilen('hzv_pat', $x)); check(str_contains($t, 'Erfahrung aus Bescheiden, HZV') && str_contains($t, '−3,0 %') && str_contains($t, 'nach 2/2026, 3/2026') && str_contains($t, '0,60 €'), 'Zeile: ' . $t);
$in = ['q' => '2026-4']; $s = $glatt(StartAnsicht::seite($GLOBALS['aw_test_modul'], $in)); foreach (['Erfahrung aus Bescheiden, HZV', 'nach 2/2026, 3/2026', 'voraussichtlich ' . glatt(Kennzahlen::text('umsatz', $d['wert'])), 'aus T2med'] as $n) check(str_contains($s, $n), "Startseite zeigt „{$n}“");
$s = $glatt(ZuschlagAnsicht::seite($GLOBALS['aw_test_modul'], $in)); check(str_contains($s, 'Erfahrung aus Bescheiden, HZV'), 'Zuschläge: ' . mb_substr($s, -900)); check(str_contains(glatt(ErfahrungAnsicht::saetze(Kennzahlen::reihe('2026-4', 4))[0]), 'Umsatz voraussichtlich 4/2026'), 'Satz für Tabelle, Excel, PDF'); check(str_starts_with(Export::datei('pdf', '2026-4', 'Praxis')[0], '%PDF'), 'PDF');
Erfahrung::setzen(BKK, '-30', 'x'); check(ErfahrungAnsicht::dazu('hzv', Kennzahlen::quartal('2026-4', true))['wert'] === $w['hzv'] - 300 * E, 'nur der Teil der BKK');
// Warnfarben, Prüfregeln, Fachgruppe und Vorjahr rechnen nie damit
Angaben::quartalSpeichern('2026-4', ['faelle_kv' => '100', 'hzv_patienten' => '', 'kassenpatienten' => ''], Regelstand::hzv('2026-4')); check(json_encode([array_diff_key(Kennzahlen::quartal('2026-4', true), ['dazu' => 1]), Regeln::fuer(new Vergleich('2026-4', new Gruppen()))]) === $vor, 'Kennzahlen, Grenzen und Prüfregeln unverändert');
foreach (['Kennzahlen', 'Warnung', 'Regeln', 'Vergleich', 'Pruefzeit', 'Zuschlaege', 'Rechnung', 'Regelwerk'] as $k) check(!str_contains((string)file_get_contents(dirname(__DIR__) . "/src/$k.php"), 'Erfahrung'), "$k kennt die Pauschale nicht");
Zahl::$geld = false; check(Erfahrung::fuer('2026-4', $u4) === [] && ErfahrungAnsicht::karte() === '' && ErfahrungAnsicht::hinweis('2026-4') === '' && ErfahrungAnsicht::saetze([]) === [], 'ohne das Recht auf Beträge nichts'); Zahl::$geld = true;

// ---- Neuer Bescheid: alter Wert bleibt, neuer Vorschlag daneben, im Quartal selbst wirkt die Pauschale nicht mehr
Erfahrung::setzen(BKK, '-3', 'x'); nachweis('2026-4', BKK, 92000); $x = $teil(BKK); check(Erfahrung::gespeichert()[BKK]['p'] === -30 && $x['neu'] && $kurz($x['vorschlag']) === ['vorschlag', -40, false], 'neuer Bescheid: −8, −4, −2, Mitte −4: ' . json_encode($x['vorschlag']));
check(Erfahrung::gespeichert()[BKK]['p'] === -30 && $x['neu'] && Erfahrung::fuer('2026-4', $u4) === [] && $x['ab'] === '2027-1' && Erfahrung::fuer('2027-1', $u4)[0]['betrag'] === -30 * E, 'bleibt −3 %, gilt für 1/2027 weiter');
$t = $glatt(ErfahrungAnsicht::karte()); check(str_contains($t, 'an −3,0 % ab dem 4. Quartal 2026') && str_contains($t, 'neu Vorschlag: −4,0 %'), 'alt und neu nebeneinander: ' . $t); check(str_contains(ErfahrungAnsicht::hinweis('2027-1'), 'HZV BKK'), 'Hinweis am laufenden Quartal');
Erfahrung::setzen(BKK, '-4', 'x'); check(!$teil(BKK)['neu'] && Erfahrung::gespeichert()[BKK]['ab'] === '2027-1' && ErfahrungAnsicht::hinweis('2027-1') === '', 'übernommen: kein Hinweis mehr');
nachweis('2026-4', BKK, 100000); nachweis('2026-3', BKK, 100000); $t = $glatt(ErfahrungAnsicht::karte()); check(str_contains($t, 'passt inzwischen auch ohne Pauschale') && Erfahrung::gespeichert()[BKK]['p'] === -40, 'passt inzwischen: ' . $t);
// Ausschalten; danach kommt derselbe Vorschlag nicht wieder
nachweis('2026-4', BKK, 96000); nachweis('2026-3', BKK, 97000); Erfahrung::ausschalten(BKK, 'x'); check(Erfahrung::gespeichert()[BKK]['p'] === null && Erfahrung::fuer('2027-1', $u4) === [] && !$teil(BKK)['neu'], 'ausgeschaltet'); nachweis('2026-3', BKK, 99000); check($teil(BKK)['neu'], 'anderer Vorschlag meldet sich wieder');
// Im Mittel ausgeglichen, aber weit auseinander: nie „passt“
nachweis('2026-4', BKK, 110000); nachweis('2026-3', BKK, 90000); Speicher::tun("DELETE FROM bescheide WHERE quartal = '2026-2'"); $t = $glatt(ErfahrungAnsicht::karte()); check(str_contains($t, 'Schwankt, im Mittel ausgeglichen, mal mehr, mal weniger: −10,0 % bis +10,0 %') && !preg_match('/HZV BKK[^A-Z]*Ihre Berechnung passt/u', $t), 'schwankt: ' . $t);
// Von Hand geändert: keine Quartale als Quelle
nachweis('2026-4', BKK, 97000); nachweis('2026-3', BKK, 97000); Erfahrung::setzen(BKK, '+8', 'x'); $t = $glatt(ErfahrungAnsicht::karte()); check(Erfahrung::gespeichert()[BKK]['aus'] === [] && str_contains($t, '+8,0 % ab dem 1. Quartal 2027, von Hand eingetragen'), 'von Hand: ' . $t); Erfahrung::setzen(BKK, '-3', 'x'); check(Erfahrung::gespeichert()[BKK]['aus'] === ['2026-4', '2026-3'], 'der Vorschlag selbst nennt seine Quartale');
// Alle Bescheide gelöscht: Die Pauschale bleibt sichtbar, lässt sich nicht ändern, aber ausschalten
Speicher::tun('DELETE FROM bescheide'); check(Erfahrung::fuer('2027-1', $u4) !== [], 'gilt weiter'); $h = BescheidAnsicht::seite([]); $t = $glatt($h); check(str_contains($t, 'Die Bescheide dazu sind gelöscht') && str_contains($h, 'bescheid-erfahrung-aus') && !str_contains($h, 'Trotzdem eine Zahl') && ErfahrungAnsicht::hinweis('2027-1') === '', 'ohne Bescheide ausschaltbar: ' . $t);
scheitert(static fn() => Erfahrung::setzen(BKK, '1', 'x'), 'ohne Bescheid nicht zu ändern'); Erfahrung::ausschalten(BKK, 'x'); check(Erfahrung::gespeichert() === [] && ErfahrungAnsicht::karte() === '', 'aufgeräumt');
echo "Erfahrung aus Bescheiden: ok\n";
