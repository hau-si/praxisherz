<?php
declare(strict_types=1);
// Regelstände (strenge Prüfung, welcher Stand gilt) und Rechnung: „Dazu kommt voraussichtlich“, zehn Voraussetzungen. Alle Zahlen erfunden; das große Beispiel ist von Hand nachgerechnet und muss auf den Cent stimmen.
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{Angaben, Pakete, Rechnung, Regelstand, Zahl, Regelwerk};

$cent = static fn(int $nano): string => number_format($nano / Zahl::EURO, 2, ',', '.');
// ---- Dateien
einrichten(); praxis(); Pakete::alle($fehler); $alle = ['hzv-BY-hausarzt-2026-4' => Regelwerk::hzv('2026-4'), 'kv-BY-hausarzt-2026-4' => Regelwerk::kv('2026-4'), 'kv-BY-hausarzt-2027-1' => Regelwerk::kv('2027-1')];
check($fehler === [] && !in_array(null, $alle, true) && Regelwerk::ab('kv') === ['2024-4', '2025-1', '2025-2', '2025-3', '2025-4', '2026-1', '2026-2', '2026-3', '2026-4', '2027-1'], 'alle Stände gültig: ' . json_encode($fehler, JSON_UNESCAPED_UNICODE));
$fuer = static fn(string $q, string $teil = 'kv'): ?Regelstand => Regelstand::fuer($teil, $q);
check($fuer('2024-3') === null && $fuer('2026-3')->daten['von'] === '2026-3' && !$fuer('2026-3')->alt && $fuer('2026-4')->daten['von'] === '2026-4' && !$fuer('2026-4')->alt && $fuer('2027-1')->daten['von'] === '2027-1' && !$fuer('2027-1')->alt && $fuer('2027-2')->daten['von'] === '2027-1' && $fuer('2027-2')->alt, 'Das Quartal bestimmt den Stand; dahinter gilt er als alt, davor keiner');
check(!$fuer('2027-1', 'hzv')->alt && $fuer('2027-2', 'hzv')->alt && array_map(static function (array $x): bool { praxis(...$x); $n = Regelstand::kv('2026-4') === null && Regelstand::hzv('2026-4') === null; praxis(); return $n; }, [['HE', 'Hessen'], ['BY', 'Bayern', '']]) === [true, true], 'HZV, andere KV, anderes Fach');
$s = $alle['kv-BY-hausarzt-2026-4'];
foreach ([['format', 2], ['von', '2026-5'], ['geprueft_bis', '2026-3'], ['geprueft_am', '2026-13-01'], ['quellen', []], ['kriterien', array_slice($s['kriterien'], 1)], ['stufen', [2]], ['faelle', []], ['posten', []], ['land', ''], ['betraege', array_diff_key($s['betraege'], ['ti' => 1])]] as [$n, $w]) check(Regelstand::pruefen([$n => $w] + $s) !== [], "$n falsch: beanstandet");
foreach ([['posten', 0, 'art', 'raten'], ['posten', 0, 'quelle', 'x'], ['posten', 0, 'basis', 'XX'], ['posten', 8, 'zaehler', ['3062x']], ['betraege', 'punktwert', 'wert', '0,12'], ['betraege', 'ti', 'sicher', 'ja'], ['quellen', 'ebm', 'url', 'http://x'], ['posten', 1, 'id', '03040'], ['kriterien', 0, 'schwelle', null]] as [$a, $b, $c, $w]) { $t = $s; $t[$a][$b][$c] = $w; check(Regelstand::pruefen($t) !== [], "$a.$b.$c: beanstandet"); }
$h = $alle['hzv-BY-hausarzt-2026-4']; $t = $h; unset($t['vertraege']['TK_HZV']['posten'][0]['betrag']); check(Regelstand::pruefen($t) !== [] && Regelstand::pruefen(['vertraege' => []] + $h) !== [], 'HZV beanstandet');
foreach ($s['posten'] as $p) check(isset($s['quellen'][$p['quelle']]) && in_array($p['sicher'], Regelstand::SICHER, true), 'je Posten Quelle und Sicherheit');
check(!in_array('03020', array_column($alle['kv-BY-hausarzt-2027-1']['posten'], 'id'), true) && in_array('03020', array_column($s['posten'], 'id'), true) && $alle['kv-BY-hausarzt-2027-1']['betraege']['97010E']['wert'] == 5 && $s['betraege']['97010E']['wert'] == 15, 'zum 01.01.2027 gestrichen und geändert');

// Behandlungsprogramme: Ein Posten braucht bekannte Programme, Beträge und eine Frist, bis zu der die KV bezahlt
$i = array_search('dmp_lunge', array_column($s['posten'], 'id'), true); $t = static function (callable $tun) use ($s): array { $tun($s); return Regelstand::pruefen($s); };
check($t(static function (array &$x) use ($i): void { $x['posten'][$i]['programme'] = ['husten']; }) !== [] && $t(static function (array &$x): void { unset($x['betraege']['dmp_lunge.folge']); }) !== [] && $t(static function (array &$x): void { unset($x['dmp']['bezahlt_bis']); }) !== [], 'DMP: Programme, Betrag, Frist');
// Genau die Ziffern der Dokumentationen: Ein Stamm träfe auch Schulungen (92698A) und den Knöchel-Arm-Index (92276G)
foreach (Pakete::alle() as $l) foreach ($l as $x) foreach ($x['posten'] ?? [] as $p) if (($p['art'] ?? '') === 'dmp') foreach ($p['ziffern'] as $z) check(preg_match('/^92\d{3}[EFWM]$/D', $z) === 1, "{$p['id']}: $z");
check($t(static function (array &$x) use ($i): void { $x['posten'][$i]['zusatz']['frist'] = 'nie'; }) !== [] && $t(static function (array &$x): void { $x['betraege']['dmp_khk.erst']['mit_stand'] = '4/2025'; }) !== [] && $t(static function (array &$x): void {}) === [], 'DMP: Zusatz und Quartal der Näherung');

// ---- Beispiel aus der Fachgrundlage (Abschnitt 6): 1 Arzt, F = 850, sieben Voraussetzungen
$z = static fn(string $n, int $anzahl, int $summe = 0, int $punkte = 0, string $v = ''): array => ['vertrag' => $v, 'ziffer' => $n, 'anzahl' => $anzahl, 'summe' => $summe * Zahl::EURO, 'punkte' => $punkte];
$ebm = [$z('03003', 400, 5000, 45000), $z('03004', 220, 3000, 25000), $z('03100', 170, 1), $z('03100H', 10, 1), $z('03110', 30, 1), $z('88230', 20), $z('88220', 12), $z('88194', 300), $z('88192', 310), $z('03062', 10, 1), $z('03063', 4, 1), $z('03220', 140, 1), $z('03220H', 10, 1), $z('03362', 10, 1), $z('03360', 90, 1),
    $z('01410', 28, 1), $z('01412', 2, 1), $z('01413', 1, 1), $z('37300', 8, 1), $z('30984', 2, 1), $z('37102', 6, 1), $z('37105H', 0, 1), $z('89112', 150, 1), $z('89112A', 55, 1), $z('88349B', 40), $z('02300', 12, 1), $z('02310', 8, 1), $z('33042', 30, 1), $z('03330', 15, 1), $z('03321', 25, 1), $z('01450', 12, 1), $z('99340', 1), $z('40220', 30)];
$hz = [$z('0000', 700, 0, 0, 'AOK_BY_HZV_S15'), $z('0003', 90, 0, 0, 'AOK_BY_HZV_S15'), $z('1417', 12, 200, 0, 'AOK_BY_HZV_S15'), $z('35110', 20, 0, 0, 'AOK_BY_HZV_S15'), $z('0000', 100, 0, 0, 'TK_HZV'), $z('0003', 15, 300, 0, 'TK_HZV'), $z('0000', 90, 0, 0, 'BKK_BY_HZV'), $z('0003', 14, 300, 0, 'BKK_BY_HZV'), $z('0000', 60, 0, 0, 'EK_BY_HZV_S12'), $z('0003', 12, 300, 0, 'EK_BY_HZV_S12'),
    $z('0000', 30, 0, 0, 'SI_IKK_HZV'), $z('0003', 6, 150, 0, 'SI_IKK_HZV'), $z('0000', 8, 0, 0, 'BKK_BAHN_HZV'), $z('0003', 2, 50, 0, 'BKK_BAHN_HZV')];
$a = ['aerzte' => 1.0, 'impf_hzv' => 30, 'randzeiten' => 'nein', 'krit_vor' => 6, 'napa' => true, 'labor_bonus' => 100.0, 'video_bekannt' => true, 'videoabschlag' => true, 'ti_fehlt' => '0', 'einwilligung' => true, 'verah_std' => '36', 'telemedizin' => true, 'psycho' => true, 'tk_termine' => true, 'tk_impf' => true, 'bahn_merkmale' => '2', 'verband' => true,
    'e.AOK_BY_HZV' => 250, 'k.AOK_BY_HZV' => 190, 'e.TK_HZV' => 60, 'k.TK_HZV' => 45, 'e.BKK_BY_HZV' => 50, 'k1.BKK_BY_HZV' => 2, 'k2.BKK_BY_HZV' => 20, 'k3.BKK_BY_HZV' => 18, 'k.EK_BY_HZV' => 35, 'e.SI_IKK_HZV' => 20, 'k.SI_IKK_HZV' => 15, 'e.BKK_BAHN_HZV' => 5, 'k.BKK_BAHN_HZV' => 4];
$eigene = ['88349' => ['2026-4' => '16,00']];
$ein = ['quartal' => '2026-4', 'kv' => $s, 'hzv' => $h, 'ebm' => $ebm, 'ebm_vor' => null, 'hzv_zeilen' => $hz, 'a' => $a, 'eigene' => $eigene, 'dmp' => ['liste' => []]];
$r = Rechnung::rechnen($ein); $kv = $r['kv'];
$soll = ['2026-4' => ['03040' => '10.110,78', '03041' => '789,90', '03043' => '4.104,96', '03044' => '321,06', '03046' => '294,30', '03047' => '22,93', 'video1' => '-42,20', 'video2' => '-34,52', '03060' => '1.732,69', '03064' => '25,48', '03065' => '7,13', '03222' => '178,37', '03020' => '213,53', '01452' => '45,87', '32001' => '2.778,94', '97009' => '3.100,00',
        '97010A' => '270,00', '97010B' => '40,00', '97010C' => '30,00', '97010D' => '70,00', '40220' => '145,20', '88349' => '640,00'],
    '2027-1' => ['03040' => '10.333,23', '03041' => '807,28', '03043' => '4.195,27', '03044' => '328,12', '03046' => '300,78', '03047' => '70,31', 'video1' => '-43,12', 'video2' => '-35,28', '03060' => '1.770,82', '03064' => '26,04', '03065' => '7,29', '03222' => '182,29', '01452' => '46,87', '32001' => '2.840,08', '97009' => '4.150,00',
        '97010A' => '270,00', '97010B' => '40,00', '97010C' => '30,00', '97010D' => '70,00', '40220' => '145,20', '88349' => '640,00']];
$ist = static function (array $kv) use ($cent): array { $aus = []; foreach ($kv['posten'] as $p) $aus[$p['id']] = $cent($p['betrag']); return $aus; };
$gleich = static function (array $ist, array $soll, string $was): void { ksort($ist); ksort($soll); check($ist == $soll, "$was: " . json_encode([array_diff_assoc($ist, $soll), array_diff_assoc($soll, $ist)])); };
$gleich($ist($kv), $soll['2026-4'], 'Q4/2026');
check($cent($kv['zwischensumme']) === '24.844,42' && $cent($kv['vk']) === '-720,49' && $cent($kv['ti']['betrag']) === '790,86' && $cent($kv['dazu']) === '24.914,80', 'Summen Q4: ' . json_encode([$cent($kv['zwischensumme']), $cent($kv['vk']), $cent($kv['dazu'])]));
check($kv['faelle']['n'] === 850 && $kv['erfuellt'] === 7 && $kv['offen'] === 0 && $kv['mehr'] === ['ab' => 8, 'betrag' => $kv['mehr']['betrag']] && $cent($kv['mehr']['betrag']) === '2.221,93' && $kv['fehlt'] === [], 'sieben Voraussetzungen, höherer Zuschlag');
$k = array_column($kv['kriterien'], null, 'nr'); $je = static fn(int $n): array => [$k[$n]['zaehler'], $k[$n]['anteil'] === null ? null : round($k[$n]['anteil'], 2), $k[$n]['stand'], $k[$n]['noch']];
check([$je(1), $je(2), $je(3), $je(4), $je(5), $je(6), $je(7), $je(8), $je(9), $je(10)] === [[45, 5.29, 'ja', 0], [110, 12.94, 'ja', 0], [6, 0.71, 'nein', 3], [215, 25.29, 'ja', 0], [20, 2.35, 'nein', 6], [30, 3.53, 'ja', 0], [40, 4.71, 'ja', 0], [12, 1.41, 'ja', 0], [null, null, 'ja', 0], [null, null, 'nein', 0]], 'Voraussetzungen: ' . json_encode(array_map($je, range(1, 10))));
check($k[1]['knapp'] && $k[1]['reicht'] === 900 && !$k[2]['knapp'] && $k[3]['knapp'] && $k[3]['reicht'] === null && $k[8]['reicht'] === 1200 && $k[4]['schwelle'] === 25, 'knapp und „reicht bis“');
$r27 = Rechnung::rechnen(['quartal' => '2027-1', 'kv' => $alle['kv-BY-hausarzt-2027-1'], 'a' => ['krit_vor' => 8] + $a] + $ein)['kv'];
$gleich($ist($r27), $soll['2027-1'], 'Q1/2027');
check($cent($r27['zwischensumme']) === '26.175,17' && $cent($r27['vk']) === '-759,08' && $cent($r27['ti']['betrag']) === '808,26' && $cent($r27['dazu']) === '26.224,35' && $r27['kriterien'][3]['schwelle'] === 7, 'Summen Q1');
$hv = $r['hzv']; $sum = array_map(static fn(array $v): string => $cent($v['summe']), $hv['vertraege']);
$gleich($sum, ['AOK_BY_HZV' => '17.135,00', 'TK_HZV' => '2.970,00', 'BKK_BY_HZV' => '2.080,00', 'EK_BY_HZV' => '1.496,00', 'SI_IKK_HZV' => '877,00', 'BKK_BAHN_HZV' => '208,00'], 'HZV');
check($cent($hv['summe']) === '24.766,00' && $cent($hv['abzug']) === '-742,98' && $cent($hv['dazu']) === '24.023,02', 'HZV-Summe');
$aok = array_column($hv['vertraege']['AOK_BY_HZV']['posten'], null, 'id'); check($cent($aok['p1b']['betrag']) === '625,00' && $cent($aok['p1d']['betrag']) === '500,00' && $cent($aok['p2']['betrag']) === '10.165,00' && $cent($aok['p3']['betrag']) === '4.185,00' && $cent($aok['psycho']['betrag']) === '360,00', 'AOK einzeln');

// ---- Nichts doppelt, nichts geraten
$mit = static fn(array $e): array => Rechnung::rechnen($e + $ein);
$x = $mit(['ebm' => [...$ebm, $z('03040', 620, 9000), $z('97009A', 1, 0), $z('40220', 5, 24)]])['kv']; $i = $ist($x);
check(!isset($i['03040']) && $x['datei'] === ['03040'] && isset($i['03041'], $i['97009']) && $i['40220'] === '145,20' && $i['video1'] === '-3,06', 'steht der Betrag in der Datei, kommt nichts dazu; bei 0 € schon: ' . json_encode($i));
check(!isset($ist($mit(['ebm' => [...$ebm, $z('97010B', 8, 40)]])['kv'])['97010B']) && isset($ist($mit(['ebm' => [...$ebm, $z('97010B', 8, 40)]])['kv'])['97010A']), 'je Buchstabe');
$x = $mit(['a' => [], 'eigene' => []]); $f = array_column($x['kv']['fehlt'], 'feld');
check($f === ['krit_vor', 'labor_fallwert', 'betrag:88349'] && $x['kv']['ti']['feld'] === 'ti_fehlt' && $x['kv']['vk_satz'] === 3.1 && $x['hzv']['satz'] === 5.0, 'ohne Angaben: Felder statt Beträge, höhere Abzüge ' . json_encode($f));
check(!isset($ist($x['kv'])['03060']) && isset($x['kv']['fragen']['napa']) && $x['kv']['aus'] === [] && isset($ist($x['kv'])['video2']) && $x['hzv']['summe'] === 180 * Zahl::EURO, 'NäPa aus, Videoabschlag an, HZV nur je Leistung: ' . $cent($x['hzv']['summe']));
$y = $x['hzv']['vertraege']['AOK_BY_HZV']['fehlt']; check(array_column($y, 'feld') === ['e.AOK_BY_HZV', 'k.AOK_BY_HZV'] && $y[1]['hoechstens'] === 700 && count($y[1]['fuer']) === 3 && $x['hzv']['vertraege']['BKK_BY_HZV']['fehlt'][0]['feld'] === 'k1.BKK_BY_HZV', 'Patienten nie aus der 0000: ' . json_encode($y));
$k = array_column($x['kv']['kriterien'], null, 'nr'); check($k[4]['stand'] === 'offen' && $k[4]['feld'] === 'impf_hzv' && $k[10]['stand'] === 'offen' && $k[9]['stand'] === 'ja' && $x['kv']['erfuellt'] === 6 && $x['kv']['offen'] === 2, 'Impfungen erst mit Angabe erfüllt');
check($mit(['a' => [], 'hzv_zeilen' => null, 'ebm' => array_values(array_filter($ebm, static fn(array $q): bool => !str_starts_with($q['ziffer'], '8819')))])['kv']['kriterien'][3]['stand'] === 'ja', 'ohne HZV keine Frage nach HZV-Impfungen');

// ---- Hinweise, die vor falschem Vertrauen in die Zahl schützen
$x = $mit(['a' => ['faelle_kv' => 85] + $a])['kv']; check(str_contains(implode($x['hinweise']), '85 Behandlungsfälle laut KV') && !str_contains(implode($kv['hinweise']), 'laut KV'), 'Fälle laut KV kleiner als die Pauschalen: nachfragen');
$x = $mit(['a' => array_diff_key($a, ['randzeiten' => 1])])['kv']; check($x['erfuellt'] === 7 && $x['offen'] === 1 && str_contains(implode($x['hinweise']), 'Eine Voraussetzung ist noch offen und zählt nicht mit') && !str_contains(implode($kv['hinweise']), 'noch offen'), 'offene Voraussetzung könnte den Zuschlag ändern');
check($mit(['ebm' => [...$ebm, $z('03042', 620, 2000)]])['kv']['mehr'] === null && $kv['je_fall'] === ['Versichertenpauschalen'] && count($r27['je_fall']) === 3, 'Zuschlag schon in der Datei; 97009 ab 2027 auch je Versorgungspauschale');

// ---- Grenzen
$nur = static fn(int $vp, array $dazu = [], array $a = []): array => Rechnung::rechnen(['quartal' => '2026-4', 'kv' => $s, 'hzv' => null, 'ebm' => [$z('03000', $vp, 0, $vp * 100), ...$dazu], 'hzv_zeilen' => null, 'a' => $a])['kv'];
$p = static fn(array $kv, string $id): ?float => array_column($kv['posten'], 'punkte', 'id')[$id] ?? null;
check(abs($p($nur(399, [$z('89112', 10)]), '03040') - 399 * 115) < 1e-6 && abs($p($nur(400, [$z('89112', 10)]), '03040') - 400 * 128) < 1e-6 && abs($p($nur(1200, [$z('89112', 10)]), '03040') - 1200 * 128) < 1e-6 && abs($p($nur(1201, [$z('89112', 10)]), '03040') - 1201 * 137) < 1e-6, 'Praxisgröße: 399, 400, 1.200, 1.201');
check(abs($p($nur(1201, [$z('89112', 10)], ['aerzte' => 2.0]), '03040') - 1201 * 128) < 1e-6 && abs($p($nur(500, [$z('89112', 9)]), '03040') - 500 * 128 * 0.6) < 1e-6 && str_contains(implode($nur(500, [$z('89112', 9)])['hinweise']), '40 %') && $p($nur(500), '03041') === null, 'je Arzt; unter zehn Impfungen; ohne Voraussetzungen kein Zuschlag');
$b = [$z('01410', 25), $z('33042', 10), $z('01450', 5)]; $x = $nur(500, $b); check($x['kriterien'][0]['stand'] === 'ja' && $x['kriterien'][0]['reicht'] === 500 && $x['kriterien'][5]['stand'] === 'ja' && $x['kriterien'][7]['stand'] === 'ja' && $x['erfuellt'] === 3 && $x['mehr']['ab'] === 8, 'genau auf der Schwelle ist erfüllt');
check($nur(501, $b)['kriterien'][0]['noch'] === 1 && $nur(0, $b)['kriterien'][0]['weil'] !== '' && $nur(0)['posten'] === [], 'eine zu wenig; keine Fälle');
check($nur(500, $b, ['faelle_kv' => 600])['kriterien'][0]['noch'] === 5, 'Fälle laut KV gehen vor');
$lab = static fn(array $a): ?float => $p($nur(500, [], $a), '32001');
check(abs($lab(['labor_fallwert' => 1.42]) - 9500) < 1e-6 && $lab(['labor_fallwert' => 3.37]) === null && abs($lab(['labor_fallwert' => 2.395]) - 4750) < 1e-6 && abs($lab(['labor_bonus' => 50.0, 'labor_quote' => 90.0, 'labor_fallwert' => 9.0]) - 4275) < 1e-6 && $lab(['labor_bonus' => 0.0]) === null, 'Laborbonus');
check($nur(500, [], ['ti_fehlt' => '1'])['ti']['betrag'] === (int)round(395.43 * Zahl::EURO) && $nur(500, [], ['ti_fehlt' => '2'])['ti']['betrag'] === 0 && $nur(500, [], ['ti_fehlt' => '0', 'aerzte' => 4.0])['ti']['betrag'] === null, 'TI-Pauschale');
$x = $nur(100, [$z('03230', 60, 0, 7000), $z('01450', 20, 0, 800), $z('40110', 10, 10)]); check(abs($p($x, 'd03230') + 600) < 1e-6 && abs($p($x, 'd01450') + 100) < 1e-6 && $ist($x)['dporto'] === '-2,32', 'Höchstwerte');
$b4 = [$z('02300', 1), $z('01410', 4), $z('03330', 1), $z('33012', 1)]; check($cent(array_column($nur(500, $b4)['posten'], 'betrag', 'id')['97009']) === '2.500,00' && $cent(array_column(Rechnung::rechnen(['quartal' => '2027-1', 'kv' => $alle['kv-BY-hausarzt-2027-1'], 'hzv' => null, 'ebm' => [$z('03000', 500), ...$b4], 'hzv_zeilen' => null, 'a' => []])['kv']['posten'], 'betrag', 'id')['97009']) === '1.500,00', '97009: ab 2027 fünf Besuche');
$x = $nur(500, [$z('37100', 3), $z('37100H', 9)]); check($ist($x)['97010C'] === '15,00' && $x['kriterien'][2]['zaehler'] === 12, '97010 ohne „H“, Voraussetzung mit');
$x = Rechnung::rechnen(['quartal' => '2026-4', 'kv' => $s, 'hzv' => null, 'ebm' => $ebm, 'ebm_vor' => [$z('03100', 200, 1), $z('99340', 1)], 'hzv_zeilen' => null, 'a' => []])['kv']; check(str_contains(implode($x['hinweise']), '16 von 30'), '03110 über 8 %: Hinweis');
check($mit(['ebm' => array_values(array_filter($ebm, static fn(array $q): bool => $q['ziffer'] !== '99340')), 'ebm_vor' => [$z('99340', 1)]])['kv']['kriterien'][8]['stand'] === 'ja', '99340 im Vorquartal genügt');

// ---- HZV: Meldung, Stunden, Obergrenzen, unbekannter Vertrag
$v = static fn(array $a, ?array $zeilen = null): array => $mit(['a' => $a + ['ti_fehlt' => '0']] + ($zeilen === null ? [] : ['hzv_zeilen' => $zeilen]))['hzv']['vertraege']; $id = static fn(array $x): array => array_map($cent, array_column($x['posten'], 'betrag', 'id'));
check(!isset($id($v(['verah_seit' => '2026-4'] + $a)['AOK_BY_HZV'])['p1b']) && isset($id($v(['verah_seit' => '2026-3'] + $a)['AOK_BY_HZV'])['p1b']), 'VERAH zählt ab dem Quartal nach der Meldung');
check(!isset($id($v(['verah_std' => '1'] + $a)['AOK_BY_HZV'])['p1b']) && !isset($id($v(['verah_std' => '1'] + $a)['TK_HZV'])['verah']) && isset($id($v(['verah_std' => '1'] + $a)['EK_BY_HZV'])['verah']) && $id($v(['verah_std' => '19', 'e.AOK_BY_HZV' => 900] + $a)['AOK_BY_HZV'])['p1b'] === '875,00', 'Stunden und Obergrenze');
$x = $v(['pcm_std' => '28', 'bahn_merkmale' => '3', 'ikk_grippe' => true, 'ikk_pharma' => 1.5, 'pal.SI_IKK_HZV' => 2, 'ger.TK_HZV' => 3, 'pal.EK_BY_HZV' => 4] + $a);
check($id($x['BKK_BY_HZV'])['pcm'] === '131,50' && $id($x['BKK_BAHN_HZV'])['innovation'] === '32,00' && $id($x['SI_IKK_HZV'])['grippe'] === '10,00' && $id($x['SI_IKK_HZV'])['pharma'] === '22,50' && $id($x['SI_IKK_HZV'])['palliativ'] === '290,00' && $id($x['TK_HZV'])['geriatrie'] === '45,00' && $id($x['EK_BY_HZV'])['palliativ'] === '80,00' && $id($x['AOK_BY_HZV'])['p1d'] === '1.000,00', 'weitere Zuschläge');
$x = $v(['k.AOK_BY_HZV' => 60] + $a)['AOK_BY_HZV']; check($id($x)['p3'] === '2.790,00' && $id($x)['psycho'] === '270,00' && str_contains(implode($x['hinweise']), 'mehr Chronikerpauschalen'), 'Chroniker höchstens so viele wie Patienten');
check($id($v(['c.TK_HZV' => 1000, 'k.TK_HZV' => 2000] + $a)['TK_HZV'])['verah'] === $cent((int)floor(1000 * 750 / 1124) * 8 * Zahl::EURO), 'TK: höchstens 750 Chroniker über alle Verträge');
$x = $v($a, [...$hz, $z('0000', 5, 200, 0, 'EK_BY_HZV_S12'), $z('35100', 3, 60, 0, 'BKK_BY_HZV'), $z('0000', 9, 0, 0, 'NEU_HZV')]); check($id($x['EK_BY_HZV'])['p2'] === '1.200,00' && str_contains(implode(' ', array_column($x['EK_BY_HZV']['posten'], null, 'id')['p2']['weg']), 'abzüglich 200,00') && str_contains(implode($x['BKK_BY_HZV']['hinweise']), '4,00 €'), '0000 mit Betrag: nicht noch einmal');
check($mit(['hzv_zeilen' => [$z('0000', 9, 0, 0, 'NEU_HZV')]])['hzv']['ohne'] === ['NEU_HZV'], 'Vertrag ohne Regeln wird genannt');

// ---- Eigene Beträge: gelten ab ihrem Stand weiter, der Punktwert nur in seinem Jahr
$s27 = $alle['kv-BY-hausarzt-2027-1']; $e = ['punktwert' => ['2026-4' => '0,13'], '97009.4' => ['2026-4' => '4,00', '2027-1' => null], '97009.3' => ['2026-4' => '2,00']];
check(Regelstand::betrag($s, 'punktwert', $e, '2026-4') === ['wert' => 0.13, 'eigen' => true, 'ab' => '2026-4'] && Regelstand::betrag($s27, 'punktwert', $e, '2027-1')['wert'] === 0.130207 && Regelstand::betrag($s27, '97009.4', $e, '2027-1')['eigen'] === false && Regelstand::betrag($s27, '97009.3', $e, '2027-1') === ['wert' => 2.0, 'eigen' => true, 'ab' => '2026-4'], 'eigene Beträge');
$x = array_column($mit(['eigene' => $eigene + ['97009.4' => ['2026-4' => '4,00']]])['kv']['posten'], null, 'id')['97009']; check($cent($x['betrag']) === '2.480,00' && $x['eigen'] && str_contains($x['hinweis'], 'eigener Betrag'), 'eigener Betrag steht dabei');

// ---- Öffnungszeiten als Vorschlag
$zt = static fn(array $w): array => Angaben::randzeiten(['woche' => ['sprech' => $w]]);
check($zt(['mi' => ['08:00-12:00', '14:00-16:30'], 'fr' => ['14:00-15:30'], 'di' => ['17:00-20:00'], 'do' => ['07:00-12:00'], 'mo' => ['16:00-19:30'], 'sa' => ['07:00-20:00']]) === ['Dienstag 19:00 bis 20:00 Uhr', 'Mittwoch 15:00 bis 16:30 Uhr', 'Donnerstag 07:00 bis 08:00 Uhr'] && Angaben::randzeiten([]) === [], 'Randzeiten: ' . json_encode($zt(['mi' => ['14:00-16:30']]), JSON_UNESCAPED_UNICODE));
echo "Auswertung, Regeln: ok\n";
