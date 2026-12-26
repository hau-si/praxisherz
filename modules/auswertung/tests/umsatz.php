<?php
declare(strict_types=1);
// Hauptzahl mit Zuschlägen: frühere Quartale mit den Beträgen von damals, 0000 einmal je Patient und Quartal, nichts doppelt, Vergleich mit gleichem Inhalt auf beiden Seiten. Alles erfunden und von Hand nachgerechnet.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, DazuAnsicht, Einlesen, Einst, FragenAnsicht, Kennzahlen, Pakete, Preisliste, Rechnung, Regelstand, Regelwerk, Speicher, UebersichtAnsicht, VerlaufAnsicht, Zahl, ZuschlagAnsicht, Zuschlaege};

einrichten(); praxis(); heute('2026-12-20'); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung';
const E = Zahl::EURO; const AOK = 'AOK_BY_HZV_S15';
$cent = static fn(int $n): string => number_format(round($n / E, 2), 2, ',', '.');
/** @param list<array{0:string,1:string,2:int,3:float,4?:int}> $zeilen Vertrag, Ziffer, Anzahl, Betrag laut T2med, Leistungen ohne Betrag */
function speichern(string $q, string $b, array $zeilen): void {
    Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ?', [$q, $b]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,'2026-12-19',1,'x',?,?,?,'',1,'datei',?,'',0)", [$q, $b, time(), $p = bin2hex(random_bytes(8)), count($zeilen), (int)round(array_sum(array_column($zeilen, 3)) * E), $p]);
    $id = (int)Speicher::pdo()->lastInsertId();
    foreach ($zeilen as $z) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',?,?,0,?)", [$id, $z[0], $z[1], $z[2], (int)round($z[3] * E), $z[4] ?? 0]);
}
$zum = static function (string $q, array $w): void { Angaben::quartalSpeichern($q, $w, Regelstand::hzv($q)); };
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'betraege', 'aerzte', 'admin'], true);

// ---- Beträge von damals
$b = static fn(string $q, string $k): ?float => Regelstand::betraege(Regelwerk::kv($q))[$k]['wert'] ?? null; $p = static fn(string $q, string $id): ?array => array_column(Regelwerk::kv($q)['posten'], null, 'id')[$id] ?? null;
check([$b('2024-4', 'punktwert'), $b('2025-4', 'punktwert'), $b('2026-1', 'punktwert')] === [0.119339, 0.123934, 0.127404] && [$b('2024-4', 'ti'), $b('2025-2', 'ti'), $b('2026-3', 'ti')] === [246.93, 256.44, 263.62], 'Punktwert und TI-Pauschale je Jahr');
check([$b('2025-3', '97009.4'), $b('2025-3', '97009.3'), $b('2025-4', '97009.4'), $b('2025-4', '97009.3')] === [4.0, 2.0, 5.0, 3.0] && $p('2025-1', '97010A') === null && $p('2025-2', '97010A') !== null, 'Zuschläge der KVB');
check([$p('2025-4', '03040')['punkte'], $p('2025-4', '03040')['gross'], $p('2026-1', '03040')['punkte'], $p('2026-1', '03040')['gross']] === [138, 13, 128, 9] && $p('2025-4', '03041') === null && $p('2026-1', '03041') !== null && $p('2026-2', '03043') === null && $p('2026-3', '03043') !== null && $p('2025-1', '01452') === null && $p('2025-2', '01452') !== null, 'Vorhaltepauschale');
check(Regelwerk::kv('2025-4')['kriterien'] === [] && Regelwerk::kv('2025-4')['impfungen']['faktor'] === 1 && count(Regelwerk::kv('2026-1')['kriterien']) === 10 && Regelwerk::kv('2024-3') === null && Regelwerk::hzv('2024-3') === null, 'Voraussetzungen erst ab 2026, vor 4/2024 nichts');
$h = static fn(string $q, string $v, string $id): mixed => array_column(Regelwerk::hzv($q)['vertraege'][$v]['posten'], null, 'id')[$id]['betrag'] ?? null;
check([$h('2026-1', 'TK_HZV', 'p2'), $h('2026-2', 'TK_HZV', 'p2'), $h('2025-2', 'SI_IKK_HZV', 'p2'), $h('2025-3', 'SI_IKK_HZV', 'p2'), $h('2025-2', 'SI_IKK_HZV', 'p1'), $h('2025-4', 'AOK_BY_HZV', '1417'), $h('2026-1', 'AOK_BY_HZV', '1417')] == [43, 46, 42, 44, 6, null, 15] && array_values($h('2026-2', 'BKK_BY_HZV', 'p2')) == [40, 34, 47] && array_values($h('2026-3', 'BKK_BY_HZV', 'p2')) == [40, 38, 50], 'Pauschalen der Verträge');
// Was nicht belegt ist, heißt überall Näherung, mit Quartal und der Quelle, aus der es stammt
$w = Regelwerk::kv('2025-1'); check($w['betraege']['40220']['sicher'] === 'naeherung' && $w['betraege']['40220']['mit_stand'] === '2026-4' && str_contains($w['betraege']['40220']['hinweis'], 'wie im 4. Quartal 2026') && $w['quellen'][$w['betraege']['40220']['quelle']]['name'] === Regelwerk::kv('2026-4')['quellen']['wege']['name'], 'Näherung Wegepauschale');
$w = Regelwerk::kv('2024-4'); check($w['betraege']['97009.4']['mit_stand'] === '2025-1' && str_contains($w['quellen']['hvm']['name'], '01.01.2025') && $w['betraege']['punktwert']['sicher'] === 'belegt', 'Näherung 97009');
check(str_contains(Regelwerk::hzv('2025-1')['quellen']['AOK_BY_HZV.anlage']['name'], '01.05.2024') && Regelwerk::hzv('2025-1')['vertraege']['AOK_BY_HZV']['stand'] === '01.05.2024', 'Quelle und Stand von damals');
// Ein falscher Eintrag unter „frueher“ macht das Paket ungültig
$by = json_decode((string)file_get_contents(Pakete::$ordner . '/kv/BY/hausarzt/2026-4.json'), true); $bund = Pakete::reihe('bund', 'hausarzt')[0]; $hole = static fn(string $r): ?array => $r === 'bund/hausarzt' ? $bund : null;
foreach ([[['posten' => ['12345' => null]], 'gibt es nicht'], [['bis' => '2026-4'], 'vor „von“'], [['quellen' => ['hvm' => 'nix']], 'Quelle hvm'], [['naeherung' => ['40220' => 'x']], 'naeherung'], [['betraege' => ['punktwert' => ['wert' => 'viel']]], 'unvollständig'], [['tippfehler' => 1], 'Unbekannte Angabe']] as [$anders, $soll]) { $d = $by; $d['frueher'][0] = $anders + $d['frueher'][0]; check(str_contains(implode(' ', Regelwerk::pruefen($d, 'hausarzt', $hole)), $soll), "frueher: $soll"); }

// ---- Belegte Preise der KV aus 4/2025; Videofälle zählen bei 03020 und 01641 nicht; Geriatrie je Kontakt einmal
speichern('2025-4', 'ebm', [['', '03003', 100, 0], ['', '88220', 10, 0], ['', '03360', 5, 0], ['', '03362', 7, 0], ['', '40220', 2, 0, 2], ['', '88349A', 3, 0, 3], ['', '89111', 10, 110.9], ['', '89114', 1, 0, 1]]); Angaben::quartalSpeichern('2025-4', ['faelle_kv' => '100'], Regelstand::hzv('2025-4'));
$j = array_map($cent, array_column((new Zuschlaege('2025-4'))->ergebnis['kv']['posten'], 'betrag', 'id')); $e = Preisliste::zeilen(Einlesen::aktiv('2025-4', 'ebm')); $e = array_column($e, null, 'ziffer');
check([$j['03020'], $j['01641'], $j['97010A']] === ['22,31', '44,62', '21,00'] && !isset(array_column(Regelwerk::kv('2026-1')['posten'], null, 'id')['01641']), 'ohne Videofälle, je Kontakt einmal: ' . json_encode($j));
check([$cent($e['40220']['summe']), $cent($e['88349A']['summe']), $cent($e['89114']['summe']), $cent($e['89111']['summe']), $e['89111']['art']] === ['9,38', '43,80', '8,80', '107,90', 'anders'], 'Preise laut Honorarbescheid: ' . json_encode(array_map($cent, array_column($e, 'summe', 'ziffer'))));
// Impfungen der BKK: wie KV. Mit Beleg der Preis der KV, sonst der Betrag, den T2med im selben Jahr bei der KV nennt; eigener Betrag geht vor
$bv = 'BKK_BY_HZV_S15'; speichern('2025-4', 'hzv', [[$bv, '89102R', 2, 0, 2]]); speichern('2026-1', 'hzv', [[$bv, '89102R', 2, 0, 2], [$bv, '89303', 1, 0, 1], [$bv, '89105A', 1, 0, 1]]); speichern('2026-1', 'ebm', [['', '89102R', 4, 36.2]]); speichern('2026-2', 'ebm', [['', '89303', 1, 17.05]]);
$w = static fn(string $q): array => array_column(Preisliste::zeilen(Einlesen::aktiv($q, 'hzv')), null, 'ziffer'); $e = $w('2026-1');
check($cent($w('2025-4')['89102R']['summe']) === '17,60' && $cent($e['89102R']['summe']) === '18,10' && $cent($e['89303']['summe']) === '17,05' && $e['89105A']['offen'] === 1 && $e['89102R']['art'] === 'ergaenzt' && str_contains($e['89102R']['regel']['stelle'], 'wie KV'), 'BKK-Impfungen wie KV');
Speicher::tun('DELETE FROM einlesungen');

// ---- 1. Quartal 2025, ein Arzt, 600 Fälle
$ebm = [['', '03003', 600, 10000], ['', '02300', 5, 0], ['', '01410', 3, 0], ['', '03330', 2, 0], ['', '33042', 1, 0]]; $hzv = [[AOK, '0000', 250, 0], [AOK, '0003', 30, 0]];
Angaben::speichern('kv', ['aerzte' => '1', 'labor_bonus' => '0', 'ti_fehlt' => '0']); $zahlen = ['faelle_kv' => '600', 'kassenpatienten' => '700', 'hzv_patienten' => '110', 'e.AOK_BY_HZV' => '120', 'k.AOK_BY_HZV' => '100'];
foreach (['2025-1', '2026-1'] as $q) { speichern($q, 'ebm', $ebm); speichern($q, 'hzv', $hzv); $zum($q, $zahlen); }
$u = (new Zuschlaege('2025-1'))->umsatz(); $je = static fn(array $u): array => array_map($cent, array_column($u['posten'], 'betrag', 'id'));
// 600 × 138 × 0,123934; 600 × 2 × 0,123934; 600 × 4 × 0,123934 (nur bis 2025); drei Bereiche (Belastungs-EKG statt Hausbesuch): 600 × 2 €; TI 3 × 256,44
check(array_diff_assoc(['03040' => '10.261,74', '03020' => '148,72', '01641' => '297,44', '97009' => '1.200,00'], $je($u['kv'])) === [], 'KV-Posten: ' . json_encode($je($u['kv'])));
check($cent($u['kv']['t2']) === '10.000,00' && $cent($u['kv']['dazu']) === '11.907,90' && $cent($u['kv']['ti']) === '769,32' && $cent($u['kv']['summe']) === '22.677,22' && $u['kv']['gerechnet'], 'KV: ' . $cent($u['kv']['summe']));
// 120 × 4 + 100 × 53,50 + 30 × 46,50; die 250 Einträge der 0000 mit 0 € zählen nicht
check($je($u['hzv']) == ['p1a' => '480,00', 'p2' => '5.350,00', 'p3' => '1.395,00'] && $cent($u['hzv']['summe']) === '7.225,00' && $u['hzv']['fehlt'] === [], 'HZV: ' . json_encode($je($u['hzv'])));
$k = Kennzahlen::reihe('2026-1'); $x = $k['2025-1'];
check($cent($x['w']['kv']) === '22.677,22' && $cent($x['w']['umsatz']) === '29.902,22' && $cent($x['w']['umsatz_t2']) === '10.000,00' && $cent($x['w']['kv_fall']) === '36,51' && $cent($x['w']['je_kasse']) === '41,62' && $cent($x['w']['hzv_pat']) === '65,68', 'Fallwerte ohne TI-Pauschale: ' . json_encode(array_map(static fn(mixed $w): string => is_int($w) ? $cent($w) : '', array_slice($x['w'], 0, 9))));
check($cent(Kennzahlen::ausT2med('kv_fall', $x)) === '16,67' && $cent(Kennzahlen::ausT2med('umsatz', $x)) === '10.000,00' && Kennzahlen::ausT2med('hzv_pat', $x) === 0 && Kennzahlen::ausT2med('faelle', $x) === null, 'daneben die Zahl aus T2med');
$roh = Kennzahlen::quartal('2025-1'); check($cent($roh['w']['kv']) === '10.000,00' && $roh['dazu'] === [], 'Warnfarben und Grenzen rechnen weiter ohne Zuschläge');

// ---- 0000 mit Betrag je Eintrag (250 × 53,50): bezahlt wird sie einmal je Patient; das Ergebnis bleibt gleich
speichern('2025-1', 'hzv', [[AOK, '0000', 250, 13375], [AOK, '0003', 30, 0]]); $u = (new Zuschlaege('2025-1'))->umsatz()['hzv'];
check($je($u)['p2'] === '-8.025,00' && $cent($u['summe']) === '7.225,00' && str_contains(implode(' ', array_column($u['posten'], null, 'id')['p2']['weg']), 'abzüglich'), 'Regel von Praxisherz geht vor T2med');
speichern('2025-1', 'hzv', [[AOK, '0000', 250, 5350], [AOK, '0003', 30, 0]]); $z = new Zuschlaege('2025-1'); check(!isset($je($z->umsatz()['hzv'])['p2']) && $cent($z->umsatz()['hzv']['summe']) === '7.225,00' && in_array('0000', $z->ergebnis['hzv']['vertraege']['AOK_BY_HZV']['datei'], true), 'stimmt der Betrag schon, kommt nichts dazu');
speichern('2025-1', 'hzv', $hzv);

// ---- BKK bis 3/2026: 35100 und 35110 je 20 €, zusammen höchstens 25 % der Grundpauschalen (Anlage 3, S. 11); danach nur noch der Zuschlag je Eingeschriebenem
const BKK = 'BKK_BY_HZV_S15'; $bkk = [[BKK, '0000', 300, 0], [BKK, '35100', 20, 0], [BKK, '35110', 10, 0]]; $pat = ['hzv_patienten' => '103', 'e.BKK_BY_HZV' => '120', 'k1.BKK_BY_HZV' => '3', 'k2.BKK_BY_HZV' => '60', 'k3.BKK_BY_HZV' => '40'];
speichern('2026-3', 'hzv', $bkk); $u = (new Zuschlaege('2026-3'))->umsatz()['hzv']; check(!isset($je($u)['psycho_je']) && str_contains(json_encode($u['fehlt'], JSON_UNESCAPED_UNICODE), 'Psychosomatik'), 'ohne Zahl der Patienten keine Obergrenze, also noch nicht drin');
// 3 × 40 + 60 × 38 + 40 × 50; 25 % von 103 = 25 Leistungen × 20 €
$zum('2026-3', $pat); $u = (new Zuschlaege('2026-3'))->umsatz()['hzv']; check($je($u) == ['p2' => '4.400,00', 'psycho_je' => '500,00'] && $cent($u['summe']) === '4.900,00', 'BKK mit Obergrenze: ' . json_encode($je($u)));
speichern('2026-3', 'hzv', [[BKK, '0000', 300, 0], [BKK, '35100', 20, 0]]); check($je((new Zuschlaege('2026-3'))->umsatz()['hzv'])['psycho_je'] === '400,00', 'unter der Grenze zählt jede Leistung');
speichern('2026-3', 'hzv', [[BKK, '0000', 300, 0], [BKK, '35100', 20, 400]]); $u = (new Zuschlaege('2026-3'))->umsatz()['hzv']; check(!isset($je($u)['psycho_je']) && $cent($u['summe']) === '4.800,00', 'mit Betrag aus T2med nichts doppelt');
speichern('2026-4', 'hzv', $bkk); $zum('2026-4', $pat); $u = (new Zuschlaege('2026-4'))->umsatz()['hzv']; check(!isset($je($u)['psycho_je']) && $je($u)['p2'] === '4.400,00', 'ab 4/2026 nicht mehr je Leistung');
check(Regelwerk::kv('2025-4')['betraege']['vk.mit']['sicher'] === 'belegt' && Regelwerk::kv('2025-3')['betraege']['vk.mit']['sicher'] === 'naeherung' && Regelwerk::hzv('2026-2')['betraege']['abzug.andere']['sicher'] === 'naeherung' && Regelwerk::hzv('2026-3')['betraege']['abzug.andere']['sicher'] === 'belegt', 'Verwaltungskosten: belegt ab 4/2025 (KVB) und ab 3/2026 (HÄVG)');
Speicher::tun("DELETE FROM einlesungen WHERE quartal IN ('2026-3', '2026-4')");

// ---- Vergleich: in beiden Quartalen dieselben Angaben offen (NäPa, VERAH, Randzeiten …), also nichts draußen
$k = Kennzahlen::reihe('2026-1'); $paar = static function (string $n, array $a, array $b) use ($cent): ?array { $p = Kennzahlen::paar($n, $a, $b); return $p === null ? null : [$cent($p['a']), $cent($p['b']), array_column($p['ohne'], 'name')]; }; $rund = static fn(?float $x): ?float => $x === null ? null : round($x, 2);
// 19.814,52 / 22.677,22 = −12,62 %
check($paar('kv', $k['2026-1'], $x) === ['19.814,52', '22.677,22', []] && $rund(Kennzahlen::aenderung('kv', $k['2026-1'], $x)) === -12.62 && $k['2026-1']['dazu']['kv']['fehlt'] !== [], 'gleiche Lücken stören nicht: ' . json_encode($paar('kv', $k['2026-1'], $x)));
check(DazuAnsicht::saetze('umsatz', $k, '2026-1', $x) === [], 'dann auch kein Satz');
// Den Zuschlag 03041 gibt es erst seit 1/2026: echte Änderung, zählt mit. 10.000 + 600 × (76,8 + 10 + 2) × 0,127404 + 3 × 263,62
speichern('2026-1', 'ebm', [['', '03003', 600, 10000], ['', '03330', 100, 0], ['', '33042', 100, 0]]); $y = Kennzahlen::reihe('2026-1')['2026-1']; check($je($y['dazu']['kv'])['03041'] === '764,42' && $paar('kv', $y, $x) === ['17.578,95', '22.677,22', []], 'neuer Posten: ' . json_encode($paar('kv', $y, $x))); speichern('2026-1', 'ebm', $ebm);
// Patientenzahl fehlt in 1/2025: Grund- und Chronikerpauschale auf beiden Seiten draußen, es bleiben 120 × 4 €
$zum('2025-1', ['k.AOK_BY_HZV' => ''] + $zahlen); $k = Kennzahlen::reihe('2026-1'); $x = $k['2025-1']; $namen = ['AOK: Grundpauschale (P2)', 'AOK: Chronikerpauschale (P3)'];
check($cent($x['w']['hzv']) === '480,00' && $cent($k['2026-1']['w']['hzv']) === '7.225,00' && $paar('hzv', $k['2026-1'], $x) === ['480,00', '480,00', $namen] && Kennzahlen::aenderung('hzv', $k['2026-1'], $x) === 0.0, 'fehlende Angabe auf einer Seite: ' . json_encode($paar('hzv', $k['2026-1'], $x)));
// 19.814,52 + 480 und 22.677,22 + 480; je HZV-Patient 480 / 110; je Kassenpatient ohne TI-Pauschale (790,86 und 769,32) durch 700
check($paar('umsatz', $k['2026-1'], $x) === ['20.294,52', '23.157,22', $namen] && $paar('hzv_pat', $k['2026-1'], $x) === ['4,36', '4,36', $namen] && $paar('je_kasse', $k['2026-1'], $x) === [$cent(intdiv(20294_520000000 - 790_860000000, 700)), $cent(intdiv(23157_220000000 - 769_320000000, 700)), $namen] && $paar('kv_fall', $k['2026-1'], $x)[2] === [], 'Umsatz und Fallwerte: ' . json_encode([$paar('umsatz', $k['2026-1'], $x), $paar('hzv_pat', $k['2026-1'], $x), $paar('je_kasse', $k['2026-1'], $x)]));
// Andersherum bleibt im Jahr davor weg, was heute fehlt: So steht es auch in der gestrichelten Linie
$zum('2025-1', $zahlen); $zum('2026-1', ['k.AOK_BY_HZV' => ''] + $zahlen); $y = Kennzahlen::reihe('2026-1'); check($cent((int)VerlaufAnsicht::davor('hzv', $y, '2026-1')) === '480,00' && $cent($y['2025-1']['w']['hzv']) === '7.225,00', 'Linie mit demselben Inhalt'); $zum('2026-1', $zahlen); $zum('2025-1', ['k.AOK_BY_HZV' => ''] + $zahlen);
$s = implode(' ', DazuAnsicht::saetze('umsatz', $k, '2026-1', $x)); check(array_column($x['dazu']['hzv']['fehlt'], 'feld') === ['k.AOK_BY_HZV'] && str_contains($s, 'Vergleich mit dem Vorjahr ohne AOK: Grundpauschale (P2) und AOK: Chronikerpauschale (P3) (in 1/2025 fehlt: Patienten mit Kontakt).') && !str_contains($s, 'andere Angaben'), 'der Satz nennt die Posten: ' . $s);
$s = implode(' ', DazuAnsicht::saetze('umsatz', Kennzahlen::reihe('2026-1'), '2026-1', null)); check(str_contains($s, 'Nicht dasselbe drin wie in 1/2026, weil Angaben fehlen: 1/2025. AOK: Grundpauschale (P2), in 1/2025 fehlt: Patienten mit Kontakt.'), 'andere Quartale: ' . $s);
$h = glatt(strip_tags(ZuschlagAnsicht::seite(aw_modul(), ['q' => '2026-1']))); check(str_contains($h, 'Im Vergleich') && !str_contains($h, 'nicht vergleichbar') && str_contains($h, 'Auf beiden Seiten ohne AOK: Grundpauschale'), 'Seite Zuschläge vergleicht genauso');
// Leistungen ohne Betrag in 1/2025, im anderen Quartal mit Betrag. 5 von 613 sind unter 1 %; 50 sind mehr: zu 10 € wären das 500 € (über 1 % von 22.677 €), zu 1 € nur 50 €
$luecke = static function (int $offen, float $preis) use ($ebm, $paar): ?array { speichern('2025-1', 'ebm', [...$ebm, ['', '98765', $offen, 0, $offen]]); speichern('2026-1', 'ebm', [...$ebm, ['', '98765', $offen, $offen * $preis]]); $k = Kennzahlen::reihe('2026-1'); return $paar('kv', $k['2026-1'], $k['2025-1']); };
check($luecke(5, 10) === ['19.864,52', '22.677,22', []], 'kleine Lücke stört nicht: ' . json_encode($luecke(5, 10))); check($luecke(50, 10) === ['19.814,52', '22.677,22', ['98765']], 'große Lücke: Ziffer auf beiden Seiten draußen: ' . json_encode($luecke(50, 10))); check($luecke(50, 1) === ['19.864,52', '22.677,22', []], 'viele Leistungen, wenig Geld');
foreach (['2025-1', '2026-1'] as $q) speichern($q, 'ebm', $ebm);
// HZV-Zahlen fehlen in einem Quartal ganz: Der Umsatz wird ohne sie verglichen, außer es gab dort wirklich keine HZV-Patienten
Speicher::tun("UPDATE einlesungen SET aktiv = 0 WHERE quartal = '2025-1' AND bereich = 'hzv'"); $y = Kennzahlen::reihe('2026-1'); check($paar('umsatz', $y['2026-1'], $y['2025-1']) === ['19.814,52', '22.677,22', ['HZV']], 'Teil fehlt'); $zum('2025-1', ['hzv_patienten' => '0'] + $zahlen); $y = Kennzahlen::reihe('2026-1'); check($paar('umsatz', $y['2026-1'], $y['2025-1']) === ['27.039,52', '22.677,22', []], 'noch keine HZV'); speichern('2025-1', 'hzv', $hzv); $zum('2025-1', ['k.AOK_BY_HZV' => ''] + $zahlen);

// ---- Nie beantwortet ist nicht „nein“
$l = array_column((new Zuschlaege('2026-1'))->luecken(), null, 'name'); $o = static fn(array $l, string $v): array => array_map(static fn(?int $n): ?string => $n === null ? null : $cent($n), array_column($l[$v]['offen'], 'betrag', 'feld'));
// NäPa: 600 × 34 × 0,127404; PCM 120 × 6 €; VERAH 120 × 2,50 €; Telemedizin gibt es nur mit VERAH oder PCM
check(array_keys($l) === ['KV', 'AOK'] && $o($l, 'AOK') === ['pcm_std' => '720,00', 'verah_std' => '300,00', 'telemedizin' => null] && $o($l, 'KV')['napa'] === '2.599,04' && array_key_first($o($l, 'KV')) === 'napa' && $k['2026-1']['dazu']['hzv']['aus'] === [], 'offene Fragen mit Betrag, das Größte zuerst: ' . json_encode($o($l, 'AOK')));
speichern('2026-1', 'hzv', [...$hzv, [AOK, '1417', 12, 0]]); $l = array_column((new Zuschlaege('2026-1'))->luecken(), null, 'name'); $t = array_column($l['AOK']['offen'], 'tipp', 'feld'); check($t['verah_std'] === 'Besuche durch die VERAH (1417) sind 12-mal abgerechnet. Wahrscheinlich ist eine VERAH gemeldet.' && $t['pcm_std'] === '' && !isset($je((new Zuschlaege('2026-1'))->umsatz()['hzv'])['p1b']), 'nur ein Vorschlag: ' . $t['verah_std']);
$h = glatt(DazuAnsicht::karte('umsatz', Kennzahlen::reihe('2026-1')['2026-1'])); check(str_contains(strip_tags($h), 'AOK: 3 Angaben offen, etwa 1.140 €') && str_contains($h, 'ansicht=fragen#f-verah_std') && !str_contains($h, 'Laut Einstellungen nicht dabei: NäPa'), 'zusammengefasst je Vertrag');
check(Angaben::fragenSpeichern(['verah_std' => '0', 'telemedizin' => '', 'napa' => '1', 'gibtsnicht' => '1', 'aerzte' => '9']) === 2 && Angaben::dauerhaft()['aerzte'] == 1 && Angaben::dauerhaft()['napa'] === true && !isset(Angaben::dauerhaft()['telemedizin']), 'nur Beantwortetes gespeichert');
$u = (new Zuschlaege('2026-1'))->umsatz(); check($u['hzv']['aus'] === ['AOK: VERAH (P1b)'] && array_column($u['hzv']['fragen'], 'feld') === ['pcm_std', 'telemedizin'] && $je($u['kv'])['03060'] === '2.599,04', 'ausdrücklich nein: ' . json_encode($u['hzv']['aus'], JSON_UNESCAPED_UNICODE));
// Eine Antwort für alle Verträge, beim BKK-Vertrag anders: 120 × 2,50 € bei der AOK, nichts bei der BKK
speichern('2026-1', 'hzv', [...$hzv, [BKK, '0000', 9, 0], [BKK, '0003', 9, 0]]); check(isset(Angaben::jeVertrag(Angaben::vertraege())['verah_std.BKK_BY_HZV']) && count(Angaben::wer(Angaben::vertraege())['verah_std']) === 2, 'gemeinsame Frage'); Angaben::fragenSpeichern(['verah_std' => '19', 'verah_std.BKK_BY_HZV' => '0']);
$u = (new Zuschlaege('2026-1'))->umsatz()['hzv']; check($je($u)['p1b'] === '300,00' && in_array('BKK: VERAH-Zuschlag zur Chronikerpauschale', $u['aus'], true), 'je Vertrag änderbar: ' . json_encode($u['aus'], JSON_UNESCAPED_UNICODE));
speichern('2026-1', 'hzv', $hzv); $k = Kennzahlen::reihe('2026-1'); $x = $k['2025-1'];

$h = DazuAnsicht::karte('umsatz', $x); $h = DazuAnsicht::karte('umsatz', $x); check(str_contains($h, 'Noch nicht drin') && str_contains(glatt(strip_tags($h)), 'KV: 15.205 €') && str_contains($h, 'weitere Posten') && str_contains($h, '/zuschlaege?q=2025-1&amp;ansicht=zahlen#f-k-AOK_BY_HZV') && str_contains($h, 'hier eintragen') && str_contains($h, 'Quelle: ') && str_contains($h, 'Geschätzt, nicht der Honorarbescheid.') && str_contains(glatt($h), '10.261,74 €'), 'zum Aufklappen mit Rechenweg und Quelle');
speichern('2024-3', 'ebm', $ebm); $k = Kennzahlen::reihe('2025-3', 12); $s = implode(' ', DazuAnsicht::saetze('umsatz', $k, '2025-1', $k['2024-3']));
check($cent($k['2024-3']['w']['kv']) === '10.000,00' && str_contains($s, 'Ohne Zuschläge, nur Zahlen aus T2med: 3/2024') && str_contains($s, '3. Quartal 2024 ist ohne Zuschläge gerechnet.'), 'Quartal ohne geprüfte Beträge sagt es: ' . $s);
check(Kennzahlen::paar('kv', $k['2025-1'], $k['2024-3']) === null && Kennzahlen::aenderung('umsatz', $k['2025-1'], $k['2024-3']) === null && Kennzahlen::anders('kv', $k['2025-1'], $k['2024-3']), 'ein Quartal ganz ohne Zuschläge: kein Vergleich');
speichern('2024-4', 'ebm', $ebm); $s = implode(' ', DazuAnsicht::saetze('kv_fall', $k = Kennzahlen::reihe('2025-1'), '2025-1', null)); check(str_contains($s, 'Näherung in 4/2024: Einzelne Posten sind mit den Beträgen eines anderen Quartals gerechnet. Mit Beträgen von 1/2025: 4/2024.'), 'Näherung nennt Quartal und Stand: ' . $s);

// ---- Erfüllte Voraussetzungen des Vorquartals rechnet Praxisherz selbst: hier 03330 (Nr. 7), 33042 (Nr. 6), 02300 (Nr. 5)
speichern('2026-3', 'ebm', [['', '03003', 100, 0], ['', '03330', 10, 0], ['', '33042', 10, 0], ['', '02300', 10, 0]]); speichern('2026-4', 'ebm', [['', '03003', 100, 0], ['', '03110', 50, 0]]);
Angaben::speichern('kv', ['aerzte' => '1', 'randzeiten' => 'nein', 'labor_bonus' => '0', 'ti_fehlt' => '0']); $zum('2026-3', ['zirkel' => 'nein']); $e = (new Zuschlaege('2026-4'))->ergebnis['kv'];
check(!in_array('krit_vor', array_column($e['fehlt'], 'feld'), true) && $cent(array_column($e['posten'], null, 'id')['03047']['betrag']) === $cent((int)round(50 * 6 * 0.127404 * E)), 'Zuschlag im Folgequartal ohne Eintrag von Hand');
$zum('2026-3', ['zirkel' => '']); check(in_array('krit_vor', array_column((new Zuschlaege('2026-4'))->ergebnis['kv']['fehlt'], 'feld'), true), 'offene Voraussetzung im Vorquartal: nicht geraten');
// ---- Prüfung: nichts doppelt abziehen, nichts Ungleiches vergleichen
$vgl = static function (array $alt, array $neu, string $b = 'hzv', string $k = 'hzv') use ($paar): ?array { speichern('2025-1', $b, $alt); speichern('2026-1', $b, $neu); $r = Kennzahlen::reihe('2026-1'); return $paar($k, $r['2026-1'], $r['2025-1']); };
Speicher::tun("DELETE FROM einstellungen WHERE name = 'angaben'"); Angaben::fragenSpeichern(['ti_fehlt' => '0']); Angaben::speichern('kv', ['aerzte' => '1', 'labor_bonus' => '0', 'ti_fehlt' => '0']); foreach (['2025-1', '2026-1'] as $q) { $zum($q, $zahlen); speichern($q, 'ebm', $ebm); }
// Die 0003 ohne Betrag bekommt ihn vom Zuschlag P3 und ist keine Lücke: 480 + 5.350 + 30 × 46,50 auf beiden Seiten, auch wenn T2med sie 2025 selbst kennt
check(($p = $vgl([[AOK, '0000', 250, 0, 250], [AOK, '0003', 30, 1395]], [[AOK, '0000', 250, 0, 250], [AOK, '0003', 30, 0, 30]])) === ['7.225,00', '7.225,00', []], 'P3 gleicht aus: ' . json_encode($p));
// Fehlt dazu die Zahl der Patienten, bleibt P3 genau einmal draußen: übrig sind 120 × 4 €
$zum('2026-1', ['k.AOK_BY_HZV' => ''] + $zahlen); check(($p = $vgl([[AOK, '0000', 250, 0, 250], [AOK, '0003', 30, 1395]], [[AOK, '0000', 250, 0, 250], [AOK, '0003', 30, 0, 30]])) === ['480,00', '480,00', ['AOK: Grundpauschale (P2)', 'AOK: Chronikerpauschale (P3)']], 'nichts doppelt abgezogen: ' . json_encode($p));
// Zahl fehlt in beiden, T2med nennt aber nur 2025 einen Betrag (je Eintrag): nicht mit 0 vergleichen
$zum('2025-1', ['k.AOK_BY_HZV' => ''] + $zahlen); check(($p = $vgl([[AOK, '0000', 250, 13375]], [[AOK, '0000', 250, 0]])) === ['480,00', '480,00', ['AOK: Grundpauschale (P2)']], 'Betrag nur in einem Quartal: ' . json_encode($p));
$zum('2025-1', $zahlen); $zum('2026-1', $zahlen);
// Freiwillige Zahl nur in einem Quartal (4 Palliativbesuche zu 20 €) ist keine Änderung
$tk = [['TK_HZV_S12', '0000', 100, 0]]; $tz = ['e.TK_HZV' => '100', 'k.TK_HZV' => '50']; foreach (['2025-1', '2026-1'] as $q) speichern($q, 'hzv', $tk); $zum('2025-1', $tz); $zum('2026-1', ['pal.TK_HZV' => '4'] + $tz);
check(($p = $vgl($tk, $tk))[0] === $p[1] && $p[2] === ['TK: Palliativbesuche'], 'freiwillige Zahl: ' . json_encode($p));
$zum('2025-1', ['pal.TK_HZV' => '0'] + $tz); check(($p = $vgl($tk, $tk))[2] === [], 'eine eingetragene 0 ist eine Angabe');
// Psychosomatik rechnet bei der AOK jede Praxis ab: kein Hinweis auf die Meldung bei der TK
speichern('2026-1', 'hzv', [...$tk, [AOK, '35100', 20, 0]]); check((new Zuschlaege('2026-1'))->tipp('psycho') === '', 'Vorschlag nur aus Verträgen, die danach fragen'); speichern('2026-1', 'hzv', [['TK_HZV_S12', '35100', 20, 0]]); check((new Zuschlaege('2026-1'))->tipp('psycho') !== '', 'dort schon');
foreach (['2025-1', '2026-1'] as $q) { $zum($q, $zahlen); speichern($q, 'hzv', $hzv); }
// Eine von 200 Leistungen ohne Betrag im einen, alle im anderen Quartal: trotzdem draußen
check(($p = $vgl([...$ebm, ['', '98765', 200, 0, 200]], [...$ebm, ['', '98765', 200, 1990, 1]], 'ebm', 'kv')) === ['19.814,52', '22.677,22', ['98765']], 'fast alles fehlt: ' . json_encode($p));
foreach (['2025-1', '2026-1'] as $q) speichern($q, 'ebm', $ebm);
// Randzeiten oder Qualitätszirkel, eines reicht für den nächsten Zuschlag: 600 × 10 × 0,127404 zählt in der Summe nur einmal
speichern('2026-1', 'ebm', [['', '03003', 600, 10000], ['', '33042', 100, 0]]); $l = array_column((new Zuschlaege('2026-1'))->luecken(), null, 'name'); $o = array_column($l['KV']['offen'], 'betrag', 'feld');
check($cent($o['randzeiten']) === '764,42' && $cent($o['zirkel']) === '764,42' && $l['KV']['betrag'] === array_sum($o) - $o['zirkel'], 'Summe je Vertrag ohne Doppeltes: ' . json_encode($o)); speichern('2026-1', 'ebm', $ebm);
// Abweichende Antwort: bleibt sichtbar, auch wenn nur noch ein Vertrag da ist, und lässt sich auf der Seite wieder aufheben
speichern('2026-1', 'hzv', [...$hzv, [BKK, '0000', 9, 0]]); Angaben::fragenSpeichern(['verah_std.AOK_BY_HZV' => '0']); $h = glatt(FragenAnsicht::karte(aw_modul(), new Zuschlaege('2026-1')));
check(preg_match('/name="a\[verah_std\.AOK_BY_HZV\]">.*?<\/select>/s', $h, $m) === 1 && str_contains($m[0], '<option value="0" selected>'), 'gespeicherte Antwort steht da');
speichern('2026-1', 'hzv', $hzv); check(isset(Angaben::jeVertrag(Angaben::vertraege())['verah_std.AOK_BY_HZV']), 'auch mit nur einem Vertrag');
check(Angaben::fragenSpeichern(['verah_std.AOK_BY_HZV' => '']) === 1 && !isset(Angaben::dauerhaft()['verah_std.AOK_BY_HZV']) && Angaben::fragenSpeichern(['verah_std.AOK_BY_HZV' => '']) === 0, 'wieder wie oben');
// Fassung 5: Leere Haken von früher waren keine Antwort. Nur der Videoabschlag war ab Werk an, dort heißt „aus“ wirklich nein
Einst::setzen('angaben', ['aerzte' => 1.0, 'napa' => false, 'bag' => false, 'rsv' => true, 'videoabschlag' => false, 'randzeiten' => 'nein']); Speicher::tun('PRAGMA user_version = 4'); Speicher::zuruecksetzen();
check(Angaben::dauerhaft() == ['aerzte' => 1.0, 'rsv' => true, 'videoabschlag' => false, 'randzeiten' => 'nein'] && isset(Angaben::offen(Angaben::vertraege())['napa']) && !isset(Angaben::offen(Angaben::vertraege())['randzeiten']), 'leere Haken sind wieder offen: ' . json_encode(Angaben::dauerhaft()));
Angaben::fragenSpeichern(['napa' => '0']); Speicher::zuruecksetzen(); check(Angaben::dauerhaft()['napa'] === false, 'ein ausdrückliches Nein bleibt');
// Ohne das Recht „betraege“ steht nirgends ein Betrag; die Fragen selbst bleiben
$h = strip_tags(FragenAnsicht::karte(aw_modul(), new Zuschlaege('2026-1'))); check(preg_match('/(etwa|höchstens) [\d.]+.€/u', $h) === 1, 'mit Recht stehen Beträge da'); Zahl::$geld = false;
$h = strip_tags(FragenAnsicht::karte(aw_modul(), new Zuschlaege('2026-1'))) . strip_tags(ZuschlagAnsicht::seite(aw_modul(), ['q' => '2026-1', 'ansicht' => 'fragen'])); check(str_contains($h, 'VERAH: Wochenstunden') && preg_match('/\d.€/u', $h) === 0 && DazuAnsicht::saetze('umsatz', Kennzahlen::reihe('2026-1'), '2026-1', null) === [], 'ohne Recht kein Betrag'); Zahl::$geld = true;
// Fälle der HZV-Patienten zählen beim Fallwert nicht mit, und das steht dabei
$k = Kennzahlen::reihe('2026-1', 12); $k['2026-1']['nenner']['kv_fall'] = 500; check(str_contains(UebersichtAnsicht::bereiche($k, '2026-1'), 'je Fall ohne HZV') && !str_contains(UebersichtAnsicht::bereiche(Kennzahlen::reihe('2026-1', 12), '2026-1'), 'je Fall ohne HZV'), 'je Fall ohne HZV');
echo "Auswertung, Umsatz mit Zuschlägen: ok\n";
