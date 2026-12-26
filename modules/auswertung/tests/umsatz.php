<?php
declare(strict_types=1);
// Hauptzahl mit Zuschlägen: frühere Quartale mit den Beträgen von damals, 0000 einmal je Patient und Quartal, nichts doppelt, Vergleich nur bei gleicher Rechenart. Alles erfunden und von Hand nachgerechnet.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, DazuAnsicht, Kennzahlen, Pakete, Rechnung, Regelstand, Regelwerk, Speicher, Zahl, Zuschlaege};

einrichten(); praxis(); heute('2026-12-20'); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung';
const E = Zahl::EURO; const AOK = 'AOK_BY_HZV_S15';
$cent = static fn(int $n): string => number_format(round($n / E, 2), 2, ',', '.');
/** @param list<array{0:string,1:string,2:int,3:float}> $zeilen Vertrag, Ziffer, Anzahl, Betrag laut T2med */
function speichern(string $q, string $b, array $zeilen): void {
    Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ?', [$q, $b]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,'2026-12-19',1,'x',?,?,?,'',1,'datei',?,'',0)", [$q, $b, time(), $p = bin2hex(random_bytes(8)), count($zeilen), (int)round(array_sum(array_column($zeilen, 3)) * E), $p]);
    $id = (int)Speicher::pdo()->lastInsertId();
    foreach ($zeilen as $z) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',?,?,0,0)", [$id, $z[0], $z[1], $z[2], (int)round($z[3] * E)]);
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

// ---- 1. Quartal 2025, ein Arzt, 600 Fälle
$ebm = [['', '03003', 600, 10000], ['', '02300', 5, 0], ['', '01410', 3, 0], ['', '03330', 2, 0], ['', '33042', 1, 0]]; $hzv = [[AOK, '0000', 250, 0], [AOK, '0003', 30, 0]];
Angaben::speichern('kv', ['aerzte' => '1', 'labor_bonus' => '0', 'ti_fehlt' => '0']); $zahlen = ['faelle_kv' => '600', 'kassenpatienten' => '700', 'hzv_patienten' => '110', 'e.AOK_BY_HZV' => '120', 'k.AOK_BY_HZV' => '100'];
foreach (['2025-1', '2026-1'] as $q) { speichern($q, 'ebm', $ebm); speichern($q, 'hzv', $hzv); $zum($q, $zahlen); }
$u = (new Zuschlaege('2025-1'))->umsatz(); $je = static fn(array $u): array => array_map($cent, array_column($u['posten'], 'betrag', 'id'));
// 600 × 138 × 0,123934; 600 × 2 × 0,123934; drei Bereiche (Belastungs-EKG statt Hausbesuch): 600 × 2 €; TI 3 × 256,44
check(array_diff_assoc(['03040' => '10.261,74', '03020' => '148,72', '97009' => '1.200,00'], $je($u['kv'])) === [], 'KV-Posten: ' . json_encode($je($u['kv'])));
check($cent($u['kv']['t2']) === '10.000,00' && $cent($u['kv']['dazu']) === '11.610,46' && $cent($u['kv']['ti']) === '769,32' && $cent($u['kv']['summe']) === '22.379,78' && $u['kv']['gerechnet'], 'KV: ' . $cent($u['kv']['summe']));
// 120 × 4 + 100 × 53,50 + 30 × 46,50; die 250 Einträge der 0000 mit 0 € zählen nicht
check($je($u['hzv']) == ['p1a' => '480,00', 'p2' => '5.350,00', 'p3' => '1.395,00'] && $cent($u['hzv']['summe']) === '7.225,00' && $u['hzv']['fehlt'] === [], 'HZV: ' . json_encode($je($u['hzv'])));
$k = Kennzahlen::reihe('2026-1'); $x = $k['2025-1'];
check($cent($x['w']['kv']) === '22.379,78' && $cent($x['w']['umsatz']) === '29.604,78' && $cent($x['w']['umsatz_t2']) === '10.000,00' && $cent($x['w']['kv_fall']) === '36,02' && $cent($x['w']['je_kasse']) === '41,19' && $cent($x['w']['hzv_pat']) === '65,68', 'Fallwerte ohne TI-Pauschale: ' . json_encode(array_map(static fn(mixed $w): string => is_int($w) ? $cent($w) : '', array_slice($x['w'], 0, 9))));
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

// ---- Vergleich nur bei gleicher Rechenart
check(!Kennzahlen::anders('umsatz', $k['2026-1'], $x) && Kennzahlen::aenderung('umsatz', $k['2026-1'], $x) !== null && $k['2026-1']['dazu']['kv']['fehlt'] !== [], 'gleiche Angaben: Vergleich, offene Voraussetzungen stehen als „noch nicht drin“ da');
$zum('2025-1', ['k.AOK_BY_HZV' => ''] + $zahlen); $k = Kennzahlen::reihe('2026-1'); $x = $k['2025-1'];
check($cent($x['w']['hzv']) === '480,00' && Kennzahlen::anders('umsatz', $k['2026-1'], $x) && Kennzahlen::aenderung('hzv', $k['2026-1'], $x) === null && Kennzahlen::aenderung('kv', $k['2026-1'], $x) !== null, 'Patientenzahl fehlt: kein Vergleich der HZV, nie aus den Einträgen geraten');
check(array_column($x['dazu']['hzv']['fehlt'], 'feld') === ['k.AOK_BY_HZV'] && str_contains(implode(' ', DazuAnsicht::saetze('umsatz', $k, '2026-1', $x)), 'Kein Vergleich mit dem Vorjahr: 1. Quartal 2025 ist anders gerechnet, weil andere Angaben fehlen.'), 'und der Satz dazu');
$h = DazuAnsicht::karte('umsatz', $x); check(str_contains($h, 'Noch nicht drin') && str_contains($h, '/zuschlaege?q=2025-1&amp;ansicht=zahlen#f-k-AOK_BY_HZV') && str_contains($h, 'hier eintragen') && str_contains($h, 'Quelle: ') && str_contains($h, 'Geschätzt, nicht der Honorarbescheid.') && str_contains(glatt($h), '10.261,74 €'), 'zum Aufklappen mit Rechenweg und Quelle');
speichern('2024-3', 'ebm', $ebm); $k = Kennzahlen::reihe('2025-3', 12); $s = implode(' ', DazuAnsicht::saetze('umsatz', $k, '2025-1', $k['2024-3']));
check($cent($k['2024-3']['w']['kv']) === '10.000,00' && str_contains($s, 'Ohne Zuschläge, nur Zahlen aus T2med: 3/2024') && str_contains($s, 'ohne Zuschläge.'), 'Quartal ohne geprüfte Beträge sagt es: ' . $s);
speichern('2024-4', 'ebm', $ebm); $s = implode(' ', DazuAnsicht::saetze('kv_fall', $k = Kennzahlen::reihe('2025-1'), '2025-1', null)); check(str_contains($s, 'Näherung in 4/2024: Einzelne Posten sind mit den Beträgen von 1/2025 gerechnet.'), 'Näherung nennt Quartal und Stand: ' . $s);

// ---- Erfüllte Voraussetzungen des Vorquartals rechnet Praxisherz selbst: hier 03330 (Nr. 7), 33042 (Nr. 6), 02300 (Nr. 5)
speichern('2026-3', 'ebm', [['', '03003', 100, 0], ['', '03330', 10, 0], ['', '33042', 10, 0], ['', '02300', 10, 0]]); speichern('2026-4', 'ebm', [['', '03003', 100, 0], ['', '03110', 50, 0]]);
Angaben::speichern('kv', ['aerzte' => '1', 'randzeiten' => 'nein', 'labor_bonus' => '0', 'ti_fehlt' => '0']); $zum('2026-3', ['zirkel' => 'nein']); $e = (new Zuschlaege('2026-4'))->ergebnis['kv'];
check(!in_array('krit_vor', array_column($e['fehlt'], 'feld'), true) && $cent(array_column($e['posten'], null, 'id')['03047']['betrag']) === $cent((int)round(50 * 6 * 0.127404 * E)), 'Zuschlag im Folgequartal ohne Eintrag von Hand');
$zum('2026-3', ['zirkel' => '']); check(in_array('krit_vor', array_column((new Zuschlaege('2026-4'))->ergebnis['kv']['fehlt'], 'feld'), true), 'offene Voraussetzung im Vorquartal: nicht geraten');
echo "Auswertung, Umsatz mit Zuschlägen: ok\n";
