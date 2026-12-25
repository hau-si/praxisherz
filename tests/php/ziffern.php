<?php
declare(strict_types=1);
// Ziffern für Hausbesuche: Regeldatei, Rechnung für EBM, HZV Bayern und GOÄ, Wege, Ausschlüsse, Merker. Die Fälle 1–41 (EBM) und 1–28 (HZV) sind die der Gegenprüfung
// vom 24.12.2026. Nur erfundene Daten.
require __DIR__ . '/lib.php';

use Praxisherz\Core\{Besuchsdaten, Entfernung, Hausbesuche, Verzeichnis, Zeiten, Ziffern as Z, Ziffernlage as L, Ziffernmerker as M};

date_default_timezone_set('Europe/Berlin');
$satz = Z::satz('2027-03-01');
$feier = static fn(string $d): bool => in_array(substr($d, 5), ['01-01', '01-06', '05-01', '10-03', '11-01', '12-25', '12-26'], true) || in_array($d, ['2027-03-26', '2027-03-29', '2027-05-06', '2027-05-17', '2027-05-27'], true);
$heim = static fn(array $x = []): array => $x + Besuchsdaten::heimLeer();
$koop = ['koop' => 1, 'koop_ab' => '2026-01-01', 'kvb' => '2026-02-01'];

/** Lage aus Kurzangaben; Dringendes ist, wenn nichts anderes dasteht, am selben Tag bestellt und unverzüglich gefahren. */
$lage = static function (string $system, string $wann, array $x = []) use ($feier): array {
    $t = new DateTimeImmutable($wann);
    $x += ['von' => 'arzt', 'ort' => 'wohnung', 'alter' => 80, 'meter' => 3000.0, 'patient' => [], 'angaben' => []];
    if (!empty($x['dringend'])) { $x += ['bestellt' => $t->modify('-1 hour')]; $x['angaben'] += ['unverz' => true]; }
    return L::rechnen(['system' => $system, 'zeit' => $t, 'id' => 99] + $x, $feier);
};
$vor = static fn(string $system = 'ebm', string $ort = 'wohnung', int $bereich = 0, string $tuer = '', string $stock = ''): array => ['system' => $system, 'ort' => $ort, 'tuer' => $tuer, 'stock' => $stock, 'bereich' => $bereich];
$merker = static fn(string $ziffer, string $tag, string $system = 'ebm', int $anzahl = 1, int $besuch = 1): array => ['system' => $system, 'ziffer' => $ziffer, 'tag' => $tag, 'besuch' => $besuch, 'anzahl' => $anzahl];
$rechne = static fn(array $lage, array $merker = [], array $wahl = []): array => Z::vorschlag($lage, $merker, $satz, $wahl);
/** „01410 Z1“: was angehakt ist, mit Anzahl; dahinter ohne Haken „?“ strittig, „!“ unklar, „-“ belegt, „x“ gesperrt. */
$kurz = static function (array $o, bool $an): string {
    $t = [];
    foreach ($o['zeilen'] as $z) if ($z['an'] === $an && $z['ziffer'] !== '') $t[] = ($z['mal'] > 1 ? $z['mal'] . 'x' : '') . $z['anzeige'] . ($an ? '' : ($z['gesperrt'] !== '' ? 'x' : ['belegt' => '-', 'strittig' => '?', 'unklar' => '!'][$z['stand']]));
    return implode(' ', $t);
};
$alle = static fn(array $o): array => array_merge(array_column($o['zeilen'], 'ziffer'), ...array_map(static fn(array $w): array => array_column($w['zeilen'], 'ziffer'), $o['wege']));
$warum = static fn(array $o, string $ziffer): string => implode(' ', array_column(array_filter($o['warum'], static fn(array $w): bool => $w['ziffer'] === $ziffer), 'text'));
/** Fall prüfen: angehakt genau $soll, ohne Haken mindestens $dazu, keine der Ziffern in $nie irgendwo. */
$fall = static function (string $name, array $o, string $soll, string $dazu = '', string $nie = '') use ($kurz, $alle): void {
    check($o['fehlt'] === [], "$name: gefragt wird nach " . implode(', ', $o['fehlt']));
    check($kurz($o, true) === $soll, "$name: vorgeschlagen „{$kurz($o, true)}“ statt „{$soll}“ (ohne Haken: {$kurz($o, false)})");
    foreach (array_filter(explode(' ', $dazu)) as $z) check(in_array($z, explode(' ', $kurz($o, false)), true), "$name: „{$z}“ fehlt ohne Haken ({$kurz($o, false)})");
    foreach (array_filter(explode(' ', $nie)) as $z) check(!in_array($z, $alle($o), true), "$name: „{$z}“ darf nicht erscheinen");
    foreach ($o['zeilen'] as $z) check(!$z['an'] || $z['stand'] === 'belegt', "$name: {$z['ziffer']} ist {$z['stand']} und trotzdem angehakt");
};

// ---- EBM, Fälle der Gegenprüfung ----
// 2027: 06.01. Mittwoch (Feiertag), 13.01. Mittwoch, 12.01. Dienstag, 14.01. Donnerstag, 16.01. Samstag, 17.01. Sonntag
$o = $rechne($lage('ebm', '2027-01-13 14:00', ['meter' => 1500.0]));
$fall('EBM 1', $o, '01410 Z1', '03000-', '01411 01412 01413 01415');
check(array_column($o['zeilen'], 'punkte', 'ziffer')['03000'] === 200 && $o['summe']['punkte'] === 212, 'EBM 1: 03000 mit 200 Punkten, nicht in der Summe');
$fall('EBM 2', $rechne($lage('ebm', '2027-01-13 14:00', ['dringend' => true])), '01410 Z2', '', '01411 01412 01415');
$fall('EBM 3', $rechne($lage('ebm', '2027-01-12 10:00', ['dringend' => true, 'angaben' => ['unterbrochen' => true]])), '01412 Z2', '', '01410 01411');
$fall('EBM 4', $rechne($lage('ebm', '2027-01-16 10:00', ['dringend' => true, 'meter' => 6000.0])), '01411 Z3', '', '01102 01410');
$fall('EBM 5', $rechne($lage('ebm', '2027-01-14 23:00', ['dringend' => true, 'meter' => 1000.0])), '01412N Z1', '', '01101 01411');
$fall('EBM 6', $rechne($lage('ebm', '2027-01-14 20:00', ['meter' => 1000.0])), '01410N Z1', '', '01411 01412');
$fall('EBM 7', $rechne($lage('ebm', '2027-12-24 11:00', ['dringend' => true])), '01411 Z2', '', '01410');
$fall('EBM 8a', $rechne($lage('ebm', '2027-01-13 14:00', ['ort' => 'haushalt'])), '01410 Z2');
$fall('EBM 8b', $rechne($lage('ebm', '2027-01-13 14:10', ['ort' => 'haushalt', 'vorher' => [$vor('ebm', 'haushalt')]])), '01413', '', 'Z1 Z2 Z3 99039 01410');
$imHeim = ['ort' => 'heim', 'heim' => $heim()];
$fall('EBM 9a', $rechne($lage('ebm', '2027-01-13 15:00', ['dringend' => true] + $imHeim)), '01415 Z2', '', '37100 37102 37105 37113 01410 01411');
$fall('EBM 9b', $rechne($lage('ebm', '2027-01-13 15:15', ['vorher' => [$vor('ebm', 'heim')]] + $imHeim)), '01413', '', 'Z2 99039 37113 01410 01415');
$zwei = ['dringend' => true, 'bestellt' => new DateTimeImmutable('2027-01-13 12:00'), 'vorher' => [$vor('ebm', 'heim') + ['zeit' => new DateTimeImmutable('2027-01-13 15:00')]]] + $imHeim;
$o = $rechne($lage('ebm', '2027-01-13 15:15', $zwei));
$fall('EBM 10', $o, '01413', '01415?', 'Z2');
check(array_values(array_filter($o['zeilen'], static fn($z) => $z['ziffer'] === '01415'))[0]['mit'] === ['99039'], 'EBM 10: zweite 01415 mit 99039');
$fall('EBM 11', $rechne($lage('ebm', '2027-01-13 15:15', ['bestellt' => new DateTimeImmutable('2027-01-13 15:05')] + $zwei)), '01413', '', '01415 Z2');
$runde = static fn(array $h, int $bereich, string $stock = ''): array => ['ort' => 'heim', 'heim' => $h, 'bereich' => $bereich, 'stock' => $stock, 'vorher' => [$vor('ebm', 'heim', 1, '', 'EG')]];
$o = $rechne($lage('ebm', '2027-01-13 15:15', $runde($heim(), 1, '2. OG')));
$fall('EBM 12', $o, '01413', '', '01410 99039 Z2');
$o = $rechne($lage('ebm', '2027-01-13 15:15', $runde($heim(['stationen' => 1]), 2, '2. OG')));
$fall('EBM 12, andere Station ohne Auskunft', $o, '01413', '', '01410');
check(str_contains($warum($o, '01410'), 'Auskunft der KVB') && str_contains($warum($o, '01410'), 'Stockwerk zählt nie'), 'EBM 12: Begründung');
$fall('EBM 13a', $rechne($lage('ebm', '2027-01-13 14:00', ['ort' => 'betreut'])), '01410 Z2');
$o = $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => 'betreut', 'tuer' => '4', 'vorher' => [$vor('ebm', 'betreut', 0, '3')]]));
$fall('EBM 13b', $o, '', '01410? 01413?', 'Z2');
check(array_column($o['zeilen'], 'mit', 'ziffer')['01410'] === ['99039'] && $o['summe']['punkte'] === 0, 'EBM 13b: 01410 mit 99039, keine vorgewählt');
$fall('EBM 14', $rechne($lage('ebm', '2027-01-13 14:15', ['stock' => '3. OG', 'vorher' => [$vor('ebm', 'wohnung', 0, '', 'EG')]])), '01410 99039', '', '01413 Z2');
$fall('EBM 15', $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => 'wg', 'vorher' => [$vor('ebm', 'wg')]])), '', '01413?', 'Z2 01410');
$fall('EBM 16', $rechne($lage('ebm', '2027-01-13 11:00', ['ort' => 'betreut', 'dringend' => true])), '01410 Z2', '01415!');
$fall('EBM 16, mit Pflegepersonal', $rechne($lage('ebm', '2027-01-13 11:00', ['ort' => 'betreut', 'dringend' => true, 'angaben' => ['personal' => true]])), '01415 Z2', '', '01410');
$o = $rechne($lage('ebm', '2027-01-13 20:00', ['dringend' => true, 'meter' => 1000.0, 'zweiter' => true]), [$merker('01410', '2027-01-13'), $merker('Z1', '2027-01-13')]);
$fall('EBM 17', $o, '01411N Z1');
check((bool)preg_grep('/Uhrzeit angeben/', $o['hinweise']), 'EBM 17: beide mit Uhrzeit');
$fall('EBM 18', $rechne($lage('ebm', '2027-01-13 15:15', ['heim' => $heim($koop + ['koord' => 1]), 'vorher' => [$vor('ebm', 'heim')]] + $imHeim)), '01413 37105 37113', '', '37102 37100');
$fall('EBM 19', $rechne($lage('ebm', '2027-01-13 15:00', ['heim' => $heim($koop)] + $imHeim)), '01410 Z2 37102', '', '37100 37105 37113');
$o = $rechne($lage('ebm', '2027-01-13 15:00', ['dringend' => true, 'heim' => $heim($koop)] + $imHeim));
$fall('EBM 20', $o, '01415 Z2', '37100-', '37102 37105');
$o = $rechne($lage('ebm', '2027-01-13 15:00', ['heim' => $heim(['kvb' => ''] + $koop)] + $imHeim));
$fall('EBM 21', $o, '01410 Z2', '', '37100 37102 37105 37113');
check(str_contains($warum($o, '37102'), 'Berechtigung der KVB'), 'EBM 21: Begründung');
$palli = ['patient' => ['palliativ' => '2026-11-01']];
$o = $rechne($lage('ebm', '2027-01-13 14:00', ['angaben' => ['minuten' => 35, 'chronisch' => true, 'anlass' => 'gespraech']] + $palli));
$fall('EBM 22', $o, '01410 Z2 2x03372', '03370-', '03220 03230 37305');
check(array_column($o['zeilen'], 'punkte', 'ziffer')['03372'] === 248 && str_contains($warum($o, '03230'), '03372') && str_contains($warum($o, '03220'), '03372'), 'EBM 22: Punkte und Begründung');
$fall('EBM 23', $rechne($lage('ebm', '2027-01-13 14:00', ['dringend' => true, 'angaben' => ['minuten' => 40]] + $palli + $imHeim)), '01415 Z2 03373', '', '03372');
$o = $rechne($lage('ebm', '2027-01-17 11:00', ['dringend' => true, 'angaben' => ['kontakt' => 'einziger', 'chronisch' => true]]));
$fall('EBM 24', $o, '01411 Z2', '03030-', '03000 03220');
$o = $rechne($lage('ebm', '2027-02-10 11:00', ['angaben' => ['kontakt' => 'weiterer']]), [$merker('03030', '2027-01-17')]);
$fall('EBM 25', $o, '01410 Z2', '03000-', '03030');
check(array_column($o['zeilen'], 'hinweis', 'ziffer')['03000'] === 'Ersetzt 03030 vom 17.01.', 'EBM 25: Korrektur');
$sa = ['vorher' => [$vor('ebm', 'heim')]] + $imHeim;
$fall('EBM 26', $rechne($lage('ebm', '2027-01-16 11:00', ['angaben' => ['anforderung' => true]] + $sa)), '01413 01102');
$fall('EBM 27', $rechne($lage('ebm', '2027-01-16 11:00', ['angaben' => ['anforderung' => false]] + $sa)), '01413', '', '01102');
$fall('EBM 27, nicht angegeben', $rechne($lage('ebm', '2027-01-16 11:00', $sa)), '01413', '01102!');
$o = $rechne($lage('ebm', '2027-01-14 21:00', ['dringend' => true, 'angaben' => ['dienst' => true]] + $palli));
$fall('EBM 28a', $o, '01418N Z2', '', '01411 01412 01415 03000 03030 03373');
$fall('EBM 28b', $rechne($lage('ebm', '2027-01-14 21:15', ['ort' => 'haushalt', 'dringend' => true, 'vorher' => [$vor('ebm', 'haushalt')], 'angaben' => ['dienst' => true]])), '01413', '', '01418 Z2 01411 03000');
$fall('EBM 28c', $rechne($lage('ebm', '2027-01-14 21:15', ['vorher' => [$vor('ebm', 'heim')], 'angaben' => ['dienst' => true]] + $imHeim)), '01413', '', '01418 Z2');
$naepa = ['von' => 'naepa', 'person' => ['naepa' => '2026-05-01']];
$fall('EBM 29a', $rechne($lage('ebm', '2027-01-13 10:00', $naepa + $imHeim)), '03062', '', 'Z2 01410 01413 38100 38200 03360 03000');
$fall('EBM 29b', $rechne($lage('ebm', '2027-01-13 10:15', ['vorher' => [$vor('ebm', 'heim')]] + $naepa + $imHeim)), '03063', '', 'Z2 99039 01410 01413 38105');
$fall('EBM 30', $rechne($lage('ebm', '2027-01-13 10:00', ['angaben' => ['transport' => 25]])), '01410 Z2 2x01416');
$beide = ['ort' => 'betreut', 'dringend' => true, 'angaben' => ['personal' => true]];
$fall('EBM 31a', $rechne($lage('ebm', '2027-01-13 11:00', $beide)), '01415 Z2');
$o = $rechne($lage('ebm', '2027-01-13 11:15', ['tuer' => '4', 'vorher' => [$vor('ebm', 'betreut', 0, '3')]] + $beide));
$fall('EBM 31b', $o, '', '01415? 01413?', 'Z2 01410');
check(array_column($o['zeilen'], 'mit', 'ziffer')['01415'] === ['99039'], 'EBM 31b: mit 99039');
$o = $rechne($lage('ebm', '2027-01-13 15:15', $runde($heim(['stationen' => 1, 'auskunft' => '2026-12-01']), 2, 'EG')));
$fall('EBM 32', $o, '01413', '01410?', 'Z2');
$fall('EBM 32, dieselbe Station', $rechne($lage('ebm', '2027-01-13 15:15', $runde($heim(['stationen' => 1, 'auskunft' => '2026-12-01']), 1, '2. OG'))), '01413', '', '01410');
$o = $rechne($lage('ebm', '2027-01-17 15:00', ['dringend' => true, 'angaben' => ['kontakt' => 'einziger']] + $imHeim));
$fall('EBM 33', $o, '01415 Z2', '03030-', '01411 01102 03000');
check(str_contains($warum($o, '01411'), 'höher bewertet'), 'EBM 33: Begründung');
$fall('EBM 34', $rechne($lage('ebm', '2027-01-14 23:00', ['dringend' => true] + $imHeim)), '01412N Z2', '01415N-');
$fall('EBM 35', $rechne($lage('ebm', '2027-01-16 05:00', ['dringend' => true])), '01412N Z2');
$sechzig = ['alter' => 60, 'angaben' => ['versorgung' => true, 'chronisch' => true]];
$o = $rechne($lage('ebm', '2027-01-13 14:00', $sechzig));
$fall('EBM 36', $o, '01410 Z2', '03100-', '03000 03220');
check(array_column($o['zeilen'], 'punkte', 'ziffer')['03100'] === 403, 'EBM 36: 403 Punkte');
$o = $rechne($lage('ebm', '2027-04-14 14:00', $sechzig), [$merker('03100', '2027-01-13')]);
$fall('EBM 37', $o, '01410 Z2', '88230- 03110!', '03000 03030 03100');
$fall('EBM 38', $rechne($lage('ebm', '2027-01-13 14:00', ['patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1], 'angaben' => ['minuten' => 35]])), '01410 Z2 2x37305', '', '03372');
$mfa = ['von' => 'naepa', 'angaben' => ['genehm_38' => true]] + $imHeim;          // qualifiziert, aber nicht für 03062 genehmigt
$fall('EBM 39a', $rechne($lage('ebm', '2027-01-13 10:00', $mfa)), '38100 38200', '', 'Z2 03062');
$fall('EBM 39b', $rechne($lage('ebm', '2027-01-13 10:15', ['vorher' => [$vor('ebm', 'heim')]] + $mfa)), '38105 38205', '', 'Z2 03063 38100');
$fall('EBM 39, Genehmigung unbekannt', $rechne($lage('ebm', '2027-01-13 10:00', ['angaben' => []] + $mfa)), '38100', '38200!');
$o = $rechne($lage('ebm', '2027-01-13 10:00', ['von' => 'mfa'] + $mfa));
$fall('EBM 39, MFA ohne Zusatz', $o, '38100', '', '38200 38205'); check(str_contains($warum($o, '38200'), 'qualifizierte'), 'EBM 39: Begründung');
$fall('EBM 40', $rechne($lage('ebm', '2027-01-13 10:00', ['angaben' => ['einweisung' => true]])), '01410 Z2 99011');
$fall('EBM 41', $rechne($lage('ebm', '2027-01-13 10:00')), '01410 Z2', '', '01420');
check(str_contains(Z::nie('01420', $satz), 'Versichertenpauschale'), 'EBM 41: Begründung');

// ---- HZV, Fälle der Gegenprüfung ----
$fall('HZV 1', $rechne($lage('hzv-aok', '2027-01-12 20:15', ['dringend' => true, 'meter' => 7000.0])), '1410 4402 1410Z', '', '01100 01411');
$fall('HZV 2', $rechne($lage('hzv-aok', '2027-01-12 18:30', ['dringend' => true, 'meter' => 7000.0])), '1410 4402', '', '1410Z');
$fall('HZV 3', $rechne($lage('hzv-aok', '2027-01-16 11:00', ['dringend' => true, 'meter' => 12000.0])), '1410 4403', '', '1410Z 4404');
$fall('HZV 3, 20 km', $rechne($lage('hzv-aok', '2027-01-16 11:00', ['dringend' => true, 'meter' => 20000.0])), '1410 4403', '', '4404');
$mitVertrag = ['heim' => $heim($koop)] + $imHeim;
$o = $rechne($lage('hzv-aok', '2027-01-12 11:00', ['dringend' => true] + $mitVertrag));
$fall('HZV 4', $o, '1410 4401', '37100H?', '37102H 01415');
$o = $rechne($lage('hzv-aok', '2027-01-12 11:00', $mitVertrag));
$fall('HZV 5', $o, '1410 4401', '37102H?', '37100H 37105H 01415');
check(array_column($o['zeilen'], 'ueber', 'ziffer')['37102H'] === 'kvb', 'HZV 5: über die KVB');
$stationen = ['meter' => 4000.0, 'ort' => 'heim', 'heim' => $heim(['stationen' => 1])];
$fall('HZV 6a', $rechne($lage('hzv-aok', '2027-01-12 11:00', ['bereich' => 1] + $stationen)), '1410 4401');
$fall('HZV 6b', $rechne($lage('hzv-aok', '2027-01-12 11:10', ['bereich' => 1, 'vorher' => [$vor('hzv-aok', 'heim', 1)]] + $stationen)), '1413', '', '4401 1410');
$fall('HZV 6c', $rechne($lage('hzv-aok', '2027-01-12 11:20', ['bereich' => 2, 'vorher' => [$vor('hzv-aok', 'heim', 1), $vor('hzv-aok', 'heim', 1)]] + $stationen)), '1410', '4401!', '1413');
$verah = ['von' => 'verah', 'person' => ['verah' => '2026-05-01'], 'angaben' => ['chronisch' => true, 'arztkontakt' => true]];
$fall('VERAH AOK', $rechne($lage('hzv-aok', '2027-03-01 10:00', $verah), [$merker('1417', '2027-01-12', 'hzv-aok'), $merker('1417', '2027-02-12', 'hzv-aok')]), '1417', '', '1410 4401');
$o = $rechne($lage('hzv-aok', '2027-03-01 10:00', $verah), [$merker('1417', '2027-01-12', 'hzv-aok', 1, 1), $merker('1417', '2027-02-02', 'hzv-aok', 1, 2), $merker('1417', '2027-02-12', 'hzv-aok', 1, 3)]);
$fall('HZV 7', $o, '', '1417x');
check(str_contains($o['zeilen'][0]['gesperrt'], 'Höchstzahl erreicht: 3-mal im Quartal'), 'HZV 7: Hinweis');
$fall('HZV 8a', $rechne($lage('hzv-bkk', '2027-01-13 15:00', ['ort' => 'haushalt', 'meter' => 12000.0])), '1400', '', '4401 4402 4403 1413');
$fall('HZV 8b', $rechne($lage('hzv-bkk', '2027-01-13 15:10', ['ort' => 'haushalt', 'meter' => 12000.0, 'vorher' => [$vor('hzv-bkk', 'haushalt')]])), '1400', '', '01413 1413');
$fall('HZV 9', $rechne($lage('hzv-bkk', '2027-01-16 10:00', ['dringend' => true])), '1400 01100');
$fall('HZV 10', $rechne($lage('hzv-bkk', '2027-01-13 10:00', ['angaben' => ['koop_hzv' => true]] + $mitVertrag)), '1400 0008K', '', '37100 37102 37100H 37102H');
$fall('HZV 10, nicht angegeben', $rechne($lage('hzv-bkk', '2027-01-13 10:00', $mitVertrag)), '1400', '0008K!', '37102H');
$o = $rechne($lage('hzv-bkk', '2027-01-13 10:00', ['angaben' => ['arztkontakt' => false]] + $verah));
$fall('HZV 11', $o, '1400');
check((bool)preg_grep('/Arztkontakt/', $o['hinweise']), 'HZV 11: Hinweis');
$fall('HZV 12', $rechne($lage('hzv-ek', '2027-01-14 11:00', ['dringend' => true, 'meter' => 16000.0])), '1410 4404 1410Z');
$fall('HZV 13', $rechne($lage('hzv-ek', '2027-01-12 11:00', ['dringend' => true] + $imHeim)), '1410 4401 1410Z', '', '01415');
$fall('HZV 14', $rechne($lage('hzv-ek', '2027-01-13 16:00', ['dringend' => true])), '1410 4401', '', '1410Z');
$fall('HZV 15', $rechne($lage('hzv-ek', '2027-01-17 14:00', ['dringend' => true])), '1410 4401 01100', '', '1410Z');
$fall('HZV 16', $rechne($lage('hzv-ek', '2027-01-12 20:00', ['dringend' => true])), '1410 4401 01100', '1410Z!');
$o = $rechne($lage('hzv-ek', '2027-01-12 11:00', $imHeim));
$fall('HZV 17', $o, '', '', '1410 4401');
check($o['zeilen'][0]['stand'] === 'unklar' && str_contains($o['zeilen'][0]['frage'], '1410'), 'HZV 17: Hinweis');
$fall('HZV 18', $rechne($lage('hzv-tk', '2027-01-17 14:00', ['dringend' => true, 'meter' => 8000.0])), '01410', '', '01100 01101 4402');
$fall('HZV 19', $rechne($lage('hzv-tk', '2027-01-13 14:00', ['vorher' => [$vor('hzv-tk', 'heim')]] + $imHeim)), '1413', '', '01413 01410');
$zehn = [$merker('1417', '2027-01-12', 'hzv-tk', 6), $merker('1416', '2027-02-12', 'hzv-tk', 4)];
$o = $rechne($lage('hzv-tk', '2027-03-01 10:00', $verah), $zehn);
$fall('HZV 20', $o, '', '1417x');
check(str_contains($o['zeilen'][0]['gesperrt'], 'Höchstzahl erreicht: 10-mal'), 'HZV 20: Hinweis');
$fall('HZV 21', $rechne($lage('hzv-bahn', '2027-01-15 23:00', ['dringend' => true])), '01410 01101');
$fall('HZV 22a', $rechne($lage('hzv-ikk', '2027-01-18 20:00', ['ort' => 'haushalt', 'dringend' => true])), '01410 01100');
$ehe = ['ort' => 'haushalt', 'vorher' => [$vor('hzv-ikk', 'haushalt')]];
$fall('HZV 22b', $rechne($lage('hzv-ikk', '2027-01-18 20:10', $ehe)), '01413', '', '01100 01410 1413');
$fall('HZV 22c', $rechne($lage('hzv-ikk', '2027-01-18 20:10', ['dringend' => true] + $ehe)), '01413 01100');
$o = $rechne($lage('hzv-bosch', '2027-01-12 10:00', ['angaben' => ['koop_hzv' => true]] + $mitVertrag));
$fall('HZV 23', $o, '0008K', '', '01410 1410 01413 37102H 37100H');
check((bool)preg_grep('/P2/', $o['hinweise']), 'HZV 23: Hinweis');
$fall('HZV 24', $rechne($lage('hzv-svlfg', '2027-01-12 11:00', ['dringend' => true, 'meter' => 7000.0])), '1419 4402', '', '1410 1418');
$fall('HZV 25', $rechne($lage('hzv-svlfg', '2027-01-12 20:00', ['dringend' => true, 'meter' => 7000.0])), '1410 4402', '01100!', '1419');
$fall('HZV 26', $rechne($lage('hzv-svlfg', '2027-01-12 11:00', ['dringend' => true, 'meter' => 6000.0] + $imHeim)), '1419 4402 0008');
$fall('HZV 27', $rechne($lage('hzv-svlfg', '2027-01-12 11:00', ['meter' => 6000.0] + $imHeim)), '1418 0008', '', '4402 1410');
$o = $rechne($lage('hzv-svlfg', '2027-03-02 11:00', $imHeim), [$merker('1418', '2027-01-12', 'hzv-svlfg', 5), $merker('0008', '2027-01-12', 'hzv-svlfg')]);
$fall('HZV 28', $o, '', '1418x 0008x', '1410');

// ---- GOÄ: Beträge der Gegenprüfung (erst am Ende gerundet), Zuschläge, Wegegeld ----
foreach ([[320, 2.3, 4290], [250, 2.3, 3352], [120, 2.3, 1609], [150, 2.3, 2011], [160, 2.3, 2145], [260, 2.3, 3486], [300, 2.3, 4022], [180, 1.8, 1889], [160, 1.0, 933], [260, 1.0, 1515], [450, 1.0, 2623], [340, 1.0, 1982], [120, 1.0, 699],
    [160, 0.5, 466], [260, 0.5, 758], [450, 0.5, 1311], [340, 0.5, 991], [100, 1.0, 583]] as [$p, $f, $c]) check(Z::gebuehr($p, $f) === $c, "GOÄ $p Punkte × $f: " . Z::gebuehr($p, $f) . " statt $c");
$cent = static fn(array $o): array => array_column(array_filter($o['zeilen'], static fn(array $z): bool => $z['an']), 'cent', 'ziffer');
$o = $rechne($lage('goae', '2027-01-13 14:00', ['dringend' => true]));
$fall('GOÄ Tag dringend', $o, '50 Wegegeld E', '', 'F G H 1 3 5');
check($cent($o) === [50 => 4290, 'Wegegeld' => 665, 'E' => 933] && $o['summe'] === ['punkte' => 0, 'cent' => 5888], 'GOÄ Tag: ' . json_encode($cent($o)));
$o = $rechne($lage('goae', '2027-01-16 21:00', ['dringend' => true, 'meter' => 1500.0]));
$fall('GOÄ Samstag 21 Uhr', $o, '50 Wegegeld F H', '', 'E G');
check($cent($o) === [50 => 4290, 'Wegegeld' => 716, 'F' => 1515, 'H' => 1982], 'GOÄ F und H: ' . json_encode($cent($o)));
$fall('GOÄ 23 Uhr', $rechne($lage('goae', '2027-01-13 23:00', ['dringend' => true])), '50 Wegegeld G', '', 'E F H');
$fall('GOÄ 7 Uhr', $rechne($lage('goae', '2027-01-13 07:00')), '50 Wegegeld F');
$fall('GOÄ 19:45, 30 Minuten', $rechne($lage('goae', '2027-01-13 19:45', ['angaben' => ['minuten' => 30]])), '50 Wegegeld F');
$fall('GOÄ 5:45, 30 Minuten', $rechne($lage('goae', '2027-01-13 05:45', ['angaben' => ['minuten' => 30]])), '50 Wegegeld G', '', 'F');
$fall('GOÄ über Mitternacht in den Samstag', $rechne($lage('goae', '2027-01-15 23:45', ['angaben' => ['minuten' => 30]])), '50 Wegegeld G H');
$fall('GOÄ Heiligabend ist kein Feiertag', $rechne($lage('goae', '2027-12-24 11:00')), '50 Wegegeld', '', 'H');
$paar = ['ort' => 'haushalt', 'haus' => 2, 'vorher' => [$vor('goae', 'haushalt')]];
$o = $rechne($lage('goae', '2027-01-16 21:00', $paar));
$fall('GOÄ Ehepaar', $o, '51 Wegegeld F H', '', '50');
check($cent($o) === [51 => 3352, 'Wegegeld' => 512, 'F' => 758, 'H' => 991], 'GOÄ 51 mit halben Zuschlägen, Weg geteilt: ' . json_encode($cent($o)));
$fall('GOÄ, vorher nur ein Kassenpatient', $rechne($lage('goae', '2027-01-13 14:00', ['ort' => 'haushalt', 'haus' => 2, 'vorher' => [$vor('ebm', 'haushalt')]])), '50 Wegegeld', '', '51');
$fall('GOÄ im Heim', $rechne($lage('goae', '2027-01-13 14:00', ['haus' => 3, 'vorher' => [$vor('goae', 'heim')]] + $imHeim)), '50 Wegegeld', '48!', '51');
$fall('GOÄ Visite', $rechne($lage('goae', '2027-01-16 14:00', ['angaben' => ['visite' => true, 'bezugsperson' => true]] + $imHeim)), '48 Wegegeld', '4?', '50 51 E H');
$fall('GOÄ Wohngruppe', $rechne($lage('goae', '2027-01-13 14:00', ['ort' => 'wg', 'vorher' => [$vor('goae', 'wg')]])), 'Wegegeld', '50? 51?');
$fall('GOÄ MFA', $rechne($lage('goae', '2027-01-16 21:00', ['von' => 'mfa'])), '52', '', 'Wegegeld F H 50');
$fall('GOÄ Kleinkind', $rechne($lage('goae', '2027-01-13 14:00', ['alter' => 3])), '50 Wegegeld K2');
$fall('GOÄ Untersuchung und Gespräch', $rechne($lage('goae', '2027-01-13 14:00', ['angaben' => ['untersuchung' => '7', 'anlass' => 'gespraech', 'minuten' => 25, 'verweilen' => 31]])), '50 Wegegeld 7 34', '2x56?');
foreach ([[2000.0, '2027-01-13 14:00', 358], [2001.0, '2027-01-13 14:00', 665], [5000.0, '2027-01-13 19:59', 665], [5000.0, '2027-01-13 20:00', 1023], [10000.0, '2027-01-13 07:59', 1534], [10000.0, '2027-01-13 08:00', 1023], [25000.0, '2027-01-13 14:00', 1534], [25000.0, '2027-01-13 22:00', 2556]] as [$m, $w, $c])
    check(($cent($rechne($lage('goae', $w, ['meter' => $m])))['Wegegeld'] ?? 0) === $c, "Wegegeld GOÄ $m m, $w");
$o = $rechne($lage('goae', '2027-01-13 14:00', ['meter' => 25001.0]));
check(!isset($cent($o)['Wegegeld']) && (bool)array_filter($o['zeilen'], static fn($z) => str_contains($z['frage'], '§ 9')), 'GOÄ über 25 km: § 9 selbst rechnen');

// ---- Wegezonen: Grenzen eingeschlossen, Wert mit Jahr; Entfernung unbekannt ----
foreach ([[2000.0, 'Z1'], [2001.0, 'Z2'], [5000.0, 'Z2'], [5001.0, 'Z3'], [30000.0, 'Z3']] as [$m, $z]) $fall("KVB $m m", $rechne($lage('ebm', '2027-01-13 14:00', ['meter' => $m])), "01410 $z");
$o = $rechne($lage('ebm', '2027-01-14 20:00')); check(array_column($o['zeilen'], 'wert', 'ziffer')['Z2'] === '14,78 € (Wert 2026)', 'Weg nachts');
$o = $rechne($lage('ebm', '2027-01-14 18:59')); check(array_column($o['zeilen'], 'wert', 'ziffer')['Z2'] === '9,56 € (Wert 2026)', 'Weg tags');
foreach (['ebm' => '01410', 'hzv-aok' => '1410', 'goae' => '50'] as $s => $z) { $o = $rechne($lage($s, '2027-01-13 14:00', ['meter' => null])); $fall("$s ohne Entfernung", $o, $z); check((bool)array_filter($o['zeilen'], static fn($x) => $x['stand'] === 'unklar' && str_contains($x['frage'], 'Entfernung')), "$s: Entfernung fehlt"); }
$fall('Zone von Hand', $rechne($lage('ebm', '2027-01-13 14:00', ['meter' => null, 'zone' => 'Z3'])), '01410 Z3');
foreach ([[5000.0, '4401'], [5001.0, '4402'], [10000.0, '4402'], [15000.0, '4403'], [15001.0, '4404']] as [$m, $z]) $fall("EK $m m", $rechne($lage('hzv-ek', '2027-01-13 10:00', ['meter' => $m])), "1410 $z");

// ---- Uhrzeiten ----
$z = static fn(string $t): array => L::zeiten(new DateTimeImmutable($t), $feier);
foreach ([['2027-01-13 18:59', 0], ['2027-01-13 19:00', 1], ['2027-01-13 21:59', 1], ['2027-01-13 22:00', 2], ['2027-01-13 06:59', 2], ['2027-01-13 07:00', 0], ['2027-01-16 07:00', 1], ['2027-01-16 19:00', 2], ['2027-12-31 12:00', 1], ['2027-01-06 12:00', 1]] as [$t, $u]) check($z($t)['unzeit'] === $u, "Unzeit $t: " . $z($t)['unzeit']);
foreach ([['2027-01-12 19:00', true], ['2027-01-12 18:59', false], ['2027-01-16 13:59', false], ['2027-01-16 14:00', true], ['2027-01-17 10:00', true], ['2027-12-24 10:00', true]] as [$t, $u]) check($z($t)['unzeit_aok'] === $u, "Unzeit AOK $t");
foreach ([['2027-01-15 12:59', false], ['2027-01-15 13:00', true], ['2027-01-18 07:59', true], ['2027-01-18 08:00', false], ['2027-01-13 13:00', true], ['2027-01-14 07:59', true], ['2027-01-14 08:00', false], ['2027-01-12 20:00', false], ['2027-02-09 10:00', true], ['2027-05-05 18:00', true], ['2027-05-05 12:00', false], ['2027-05-07 07:30', true]] as [$t, $u]) check($z($t)['ek_sperre'] === $u, "Ersatzkassen $t");
foreach ([['2027-01-12 17:59', false], ['2027-01-12 18:00', true], ['2027-01-13 12:59', false], ['2027-01-13 13:00', true], ['2027-02-09 10:00', false]] as [$t, $u]) check($z($t)['kvdienst'] === $u, "Bereitschaftsdienst $t");

// ---- Fehlende Angaben: fragen, nichts vorwählen, nie raten ----
$o = $rechne($lage('ebm', '2027-01-16 10:00', ['dringend' => true, 'angaben' => ['unverz' => null]]));
check(isset($o['fehlt']['unverz']) && $kurz($o, true) === '', 'unverzüglich nicht angegeben: keine Besuchsziffer');
$fall('nicht unverzüglich', $rechne($lage('ebm', '2027-01-16 10:00', ['dringend' => true, 'angaben' => ['unverz' => false]])), '01410 Z2', '', '01411');
$fall('Sprechstunde vielleicht unterbrochen', $rechne($lage('ebm', '2027-01-12 10:00', ['dringend' => true, 'sprechzeit' => true])), '01410 Z2', '01412!');
$o = $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => '', 'vorher' => [$vor('ebm', '')]])); check(isset($o['fehlt']['kreis']) && $kurz($o, true) === '', 'Wohnform unbekannt');
$o = $rechne($lage('ebm', '2027-01-13 14:00', $palli)); check(isset($o['fehlt']['minuten']) && $kurz($o, true) === '01410 Z2', 'Minuten fehlen');
$o = $rechne($lage('ebm', '2027-01-13 14:00', ['angaben' => ['minuten' => 14]] + $palli)); check($kurz($o, true) === '01410 Z2' && str_contains($warum($o, '03372'), 'vollen 15'), '14 Minuten');
check($rechne($lage('ebm', '2027-01-13 14:00', ['von' => '']))['fehlt'] === ['von' => 'Besucht von'], 'niemand gewählt');
check(array_keys($rechne($lage('', '2027-01-13 14:00'))['fehlt']) === ['system'] && L::system('hzv', '') === '' && L::system('hzv', 'tk') === 'hzv-tk' && L::system('gesetzlich', '') === 'ebm' && L::system('', '') === '', 'Versicherung oder Vertrag fehlt');
$fall('vorher nur ein HZV-Patient', $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-aok', 'haushalt')]])), '', '01410! 01413!', 'Z2 99039');
$fall('Heim ohne Pflegepersonal', $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => 'heim', 'heim' => $heim(['personal' => 0]), 'vorher' => [$vor('ebm', 'heim')]])), '', '01410! 01413!');
$fall('HZV mit anderem Vertrag im Haushalt', $rechne($lage('hzv-tk', '2027-01-13 14:15', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-aok', 'haushalt')]])), '', '01410? 1413?');
$o = $rechne($lage('hzv-aok', '2027-01-13 14:15', ['ort' => 'haushalt', 'patient' => ['betreuarzt' => 0], 'vorher' => [$vor('hzv-aok', 'haushalt')]])); $fall('Mitbesuch, nicht Betreuarzt', $o, '', '', '1413'); check(str_contains($o['zeilen'][0]['frage'], 'Betreuarzt'), 'Betreuarzt');
$fall('Bereitschaftsdienst bei HZV', $rechne($lage('hzv-aok', '2027-01-14 21:00', ['angaben' => ['dienst' => true]])), '', '01418N!', '1410 1410Z');
$fall('HZV, dringend: nie 01415 über die KVB', $rechne($lage('hzv-tk', '2027-01-12 11:00', ['dringend' => true] + $mitVertrag)), '01410', '37100H?', '01415');

// ---- Zwei Wege im Quartal: beide mit Punkten, keiner vorgewählt ----
$zweiWege = $lage('ebm', '2027-01-13 15:15', ['vorher' => [$vor('ebm', 'heim')], 'heim' => $heim($koop), 'patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1], 'person' => ['palli_kvb' => '2026-05-01'], 'angaben' => ['minuten' => 30]] + $imHeim);
$o = $rechne($zweiWege);
check($kurz($o, true) === '01413' && array_column($o['wege'], 'punkte', 'id') === ['koop' => 479, 'palliativ' => 523], 'zwei Wege: ' . json_encode(array_column($o['wege'], 'punkte', 'id')) . ' ' . $kurz($o, true));
check(array_column($o['wege'], 'sicher', 'id') === ['koop' => 479, 'palliativ' => 248] && array_column($o['wege'][1]['zeilen'], 'ziffer') === ['37305', '37302'], '37302 nur, wer koordiniert: ohne Haken');
check(array_column($o['wege'][0]['zeilen'], 'ziffer') === ['37102', '37113', '03372'] && $o['wege'][0]['titel'] === 'Kooperationsvertrag' && str_contains($o['wege'][0]['folge'], '37305'), 'Weg Kooperation');
$o = $rechne($zweiWege, [], ['weg' => 'koop']); $fall('Weg Kooperation', $o, '01413 37102 37113 2x03372', '', '37302 37305'); check($o['wege'] === [] && str_contains($warum($o, '37305'), 'anderen Weg'), 'nur ein Weg');
$fall('Weg Palliativ', $rechne($zweiWege, [], ['weg' => 'palliativ']), '01413 2x37305', '37302-', '37102 37113 03372');
$o = $rechne($zweiWege, [$merker('37305', '2027-01-08')]); $fall('Weg im Quartal schon entschieden', $o, '01413 2x37305', '37302-', '37102 37113'); check($o['wege'] === [] && str_contains($warum($o, '37102'), '37305'), 'Begründung');
$o = $rechne($zweiWege, [$merker('37102', '2027-01-08')]); $fall('umgekehrt', $o, '01413 37113 2x03372', '', '37102 37305 37302'); check(str_contains($warum($o, '37305'), '37102') || str_contains($warum($o, '37305'), '37113'), 'umgekehrt: Begründung ' . $warum($o, '37305'));
check($rechne($zweiWege, [$merker('37102', '2026-12-29')])['wege'] !== [], 'neues Quartal: beide Wege wieder offen');
$fall('SAPV', $rechne($lage('ebm', '2027-01-13 14:00', ['patient' => ['palliativ' => '2026-11-01', 'sapv' => 1, 'anlage30' => 1], 'angaben' => ['minuten' => 30]])), '01410 Z2', '', '03372 37305');
$fall('Zusatzbezeichnung allein', $rechne($lage('ebm', '2027-01-13 14:00', ['patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1], 'person' => ['palli_zusatz' => true], 'angaben' => ['minuten' => 30]])), '01410 Z2 2x37305', '', '37300 37302');

// ---- Ausschlüsse und Grenzen aus Merkern: Tag, Quartal, Krankheitsfall, beidseitig; weich ----
$geri = ['patient' => ['pflegegrad' => 1]];
$mitGeri = static fn(string $tag, array $m, array $x = []): array => $rechne($lage('ebm', "$tag 14:00", $x + $geri), $m);
$fall('Assessment', $mitGeri('2027-01-13', []), '01410 Z2', '03360-');
$fall('Assessment im selben Quartal', $mitGeri('2027-03-30', [$merker('03360', '2027-01-13')]), '01410 Z2', '03360x');
$fall('Assessment im nächsten Quartal', $mitGeri('2027-04-01', [$merker('03360', '2027-03-31')]), '01410 Z2', '03360-');
$fall('Assessment zweimal im Krankheitsfall', $mitGeri('2027-10-01', [$merker('03360', '2027-03-31'), $merker('03360', '2027-04-02')]), '01410 Z2', '03360x');
$fall('fünftes Quartal', $mitGeri('2027-10-01', [$merker('03360', '2026-12-31'), $merker('03360', '2027-04-02')]), '01410 Z2', '03360-');
$fall('Assessment neben Palliativ', $mitGeri('2027-01-13', [], ['patient' => ['pflegegrad' => 1, 'palliativ' => '2026-11-01'], 'angaben' => ['minuten' => 15]]), '01410 Z2 03372', '', '03360');
$fall('Betreuung nach Assessment', $mitGeri('2027-01-13', [], ['assess' => '2026-02-01']), '01410 Z2', '03362-');
$fall('Assessment älter als vier Quartale', $mitGeri('2027-04-13', [], ['assess' => '2026-02-01']), '01410 Z2', '', '03362');
$fall('ohne geriatrische Angaben', $rechne($lage('ebm', '2027-01-13 14:00')), '01410 Z2', '', '03360 03362');
$fall('unter 70 mit Demenz', $rechne($lage('ebm', '2027-01-13 14:00', ['alter' => 64, 'patient' => ['geri' => 'demenz']])), '01410 Z2', '03360-');
$fall('NäPa: nie Assessment', $rechne($lage('ebm', '2027-01-13 14:00', $geri + $naepa)), '03062', '', '03360 03362 Z2');
$o = $rechne($lage('ebm', '2027-02-13 14:00', ['heim' => $heim($koop + ['koord' => 1])] + $imHeim), [$merker('37102', '2027-01-13')]); $fall('37102 sperrt 37105', $o, '01410 Z2', '', '37105'); check(str_contains($warum($o, '37105'), '37102'), 'Begründung 37105');
$fall('eigener Besuch zählt nicht gegen sich selbst', $rechne($lage('ebm', '2027-01-13 15:00', ['heim' => $heim($koop)] + $imHeim), [$merker('37102', '2027-01-13', 'ebm', 1, 99)]), '01410 Z2 37102');
$fall('Merker anderer Systeme zählen nicht', $rechne($lage('hzv-aok', '2027-03-01 11:00', $geri), [$merker('03360', '2027-01-13')]), '1410 4401', '03360-');
$fall('KVB-Ziffer des HZV-Patienten zählt mit', $rechne($lage('hzv-aok', '2027-03-01 11:00', $mitVertrag), [$merker('37102', '2027-01-13')]), '1410 4401', '', '37102H');
$fall('Kalenderjahr', $rechne($lage('hzv-aok', '2027-12-01 11:00', $geri), [$merker('03360', '2027-01-13', 'hzv-aok')]), '1410 4401', '03360x');
// Ohne gemeldete Qualifikation Geriatrie: weder 3250 noch die Zuschläge dazu, mit Begründung; das Assessment (03360 im EBM, 03240 HZV) braucht sie nicht
$t70 = ['alter' => 82, 'assess' => '2027-01-13'] + $geri;
foreach (['tk' => 'Z5', 'ikk' => 'Z6'] as $v => $zu) {
    $m = [$merker('03240', '2027-01-13', "hzv-$v"), $merker('3250', '2027-01-14', "hzv-$v")];
    $o = $rechne($lage("hzv-$v", '2027-04-13 11:00', $t70), $m);
    check(!in_array('3250', $alle($o), true) && !str_contains(implode(' ', $o['hinweise']), $zu) && str_contains($warum($o, '3250'), 'Qualifikation Geriatrie') && str_contains($warum($o, '3250'), "Zuschlag $zu") && in_array('03240', $alle($o), true), "$v ohne Qualifikation: " . json_encode([$alle($o), $o['hinweise'], $o['warum']]));
    $o = $rechne($lage("hzv-$v", '2027-04-13 11:00', ['person' => ['geri' => true]] + $t70), $m);
    check(in_array('3250', $alle($o), true) && str_contains(implode(' ', $o['hinweise']), $zu) && $warum($o, '3250') === '', "$v mit Qualifikation: " . json_encode([$alle($o), $o['hinweise']]));
    check($warum($rechne($lage("hzv-$v", '2027-04-13 11:00', ['alter' => 82])), '3250') === '' && $warum($rechne($lage("hzv-$v", '2027-04-13 11:00', ['alter' => 82] + $geri + $naepa)), '3250') === '', "$v: ohne geriatrischen Patienten oder ohne Arzt keine Begründung");
}
foreach ([[], ['geri' => true]] as $q) { $o = $rechne($lage('ebm', '2027-01-13 14:00', ['person' => $q] + $t70)); check(in_array('03360', $alle($o), true) && in_array('03362', $alle($o), true) && $warum($o, '3250') === '', '03360 hängt nicht an der Qualifikation'); }
// Jede Regel, die sie verlangt, kennt der Test: neue Regeln hier ergänzen
check(array_values(array_unique(array_map(static fn(array $r): string => implode(',', $r['system']) . ' ' . $r['ziffer'], array_filter($satz['regeln'], static fn(array $r): bool => ($r['wenn']['quali_geri'] ?? false) === true)))) === ['hzv-tk ', 'hzv-ikk ', 'hzv-tk,hzv-ikk 3250'], 'Regeln mit Qualifikation Geriatrie');

// NäPa ohne Datum der Genehmigung: 38100 und „Datum fehlt“
$o = $rechne($lage('ebm', '2027-01-13 14:00', ['von' => 'naepa'])); $fall('NäPa ohne Datum', $o, '38100', '', '03062 03063'); check(str_contains($warum($o, '03062'), 'Datum fehlt'), 'Datum fehlt: ' . $warum($o, '03062'));
$o = $rechne($lage('ebm', '2027-01-13 14:00', ['von' => 'naepa', 'person' => ['naepa' => '2027-01-14']])); $fall('NäPa, Genehmigung einen Tag später', $o, '38100', '', '03062'); check(!str_contains($warum($o, '03062'), 'Datum fehlt') && str_contains($warum($o, '03062'), 'nach diesem Besuch'), 'erst danach');
check($warum($rechne($lage('ebm', '2027-01-13 14:00', $naepa)), '03062') === '' && $warum($rechne($lage('ebm', '2027-01-13 14:00', ['von' => 'mfa'])), '03062') === '', 'mit Genehmigung und bei der MFA nichts');
$fall('Teilnahmejahr nur als Hinweis', $rechne($lage('hzv-tk', '2027-12-01 11:00', $geri), [$merker('03240', '2027-01-13', 'hzv-tk', 5)]), '01410', '03240-');
$fall('Krankheitsfall 37300 und 03370', $rechne($lage('ebm', '2027-06-13 14:00', ['patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1], 'person' => ['palli_kvb' => '2026-05-01'], 'angaben' => ['minuten' => 15]]), [$merker('03370', '2027-01-13')]), '01410 Z2 37305', '37300x 03370x');

// ---- Haken der Person: Der jüngste Klick gilt, was dafür herausfällt, steht da ----
$dringendHeim = $lage('ebm', '2027-01-13 15:15', $zwei);
$o = $rechne($dringendHeim, [], ['an' => ['01415' => 1]]); $fallK = $kurz($o, true); check($fallK === '01415 99039' && $o['zeilen'][1]['mit'] === [] && $o['zeilen'][0]['ziffer'] === '01413' && !$o['zeilen'][0]['an'], "strittige 01415 angehakt: $fallK");
$o = $rechne($lage('ebm', '2027-01-13 14:15', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-aok', 'haushalt')]]), [], ['an' => ['01413' => 1, '01410' => 1]]); check($kurz($o, true) === '01410', 'zuletzt 01410: ' . $kurz($o, true));
$mitGespraech = $lage('ebm', '2027-01-13 14:00', ['angaben' => ['minuten' => 20, 'anlass' => 'gespraech'], 'patient' => ['palliativ' => '2026-11-01']]);
$o = $rechne($mitGespraech, [], ['an' => ['03370' => 1]]); check($kurz($o, true) === '01410 Z2 03372 03370', '03370 neben 03372: ' . $kurz($o, true));
$koopDring = $lage('ebm', '2027-01-13 15:00', ['heim' => $heim($koop), 'alter' => 60, 'angaben' => ['versorgung' => true]] + $imHeim);
$o = $rechne($koopDring, [], ['an' => ['03100' => 1]]); check(!in_array('37102', array_filter(explode(' ', $kurz($o, true))), true) || !in_array('03100', array_column($o['zeilen'], 'ziffer'), true), '03100 und 37102 nie zusammen');
$o = $rechne($lage('ebm', '2027-01-13 14:00'), [], ['an' => ['Z2' => 0]]); check($kurz($o, true) === '01410' && $o['summe']['punkte'] === 212, 'Haken weg');

// ---- Vierzig weitere Fälle, am Verordnungs- bzw. Vertragstext von Hand nachgerechnet (Gegenprüfung vom 25.12.2026) ----
$sum = static fn(array $o): array => [$o['summe']['punkte'], $o['summe']['cent']];
$pr = static function (string $name, array $o, array $soll) use ($sum): void { check($sum($o) === $soll, "$name: Summe " . json_encode($sum($o)) . ' statt ' . json_encode($soll)); };
$nr = 0; $f40 = static function (string $was, array $o, string $soll, array $summe, string $dazu = '', string $nie = '') use ($fall, $pr, &$nr): void { $n = 'Fall ' . (++$nr) . ", $was"; $fall($n, $o, $soll, $dazu, $nie); $pr($n, $o, $summe); };
// Heim, drei Kassenpatienten mit Vertrag: 212 + 125, dann je 106 + 125 + 106; im selben Quartal ein zweites Mal ohne 37102
$hv = ['heim' => $heim($koop)] + $imHeim; $danach = ['vorher' => [$vor('ebm', 'heim')]];
$f40('Heim, erster', $rechne($lage('ebm', '2027-02-03 14:00', $hv)), '01410 Z2 37102', [337, 0]);
$f40('Heim, zweiter', $rechne($lage('ebm', '2027-02-03 14:15', $danach + $hv)), '01413 37102 37113', [337, 0], '', 'Z2 99039 01410');
$f40('Heim, dritter, 37102 im Januar', $rechne($lage('ebm', '2027-02-03 14:30', $danach + $hv), [$merker('37102', '2027-01-20')]), '01413 37113', [212, 0], '', '37102 37100');
// Quartalswechsel: 31.03. und 01.04.
$f40('Quartalsende', $rechne($lage('ebm', '2027-03-31 14:00', $hv), [$merker('37102', '2027-01-04')]), '01410 Z2', [212, 0], '', '37102');
$f40('Quartalsanfang', $rechne($lage('ebm', '2027-04-01 14:00', $hv), [$merker('37102', '2027-03-31')]), '01410 Z2 37102', [337, 0]);
// Ehepaar, dringend, Samstag 11 Uhr: 469, der Partner 106 (kein eigener Weg, 01102 nur im Heim)
$f40('Ehepaar, erster', $rechne($lage('ebm', '2027-02-06 11:00', ['ort' => 'haushalt', 'dringend' => true])), '01411 Z2', [469, 0]);
$f40('Ehepaar, Partner', $rechne($lage('ebm', '2027-02-06 11:20', ['ort' => 'haushalt', 'dringend' => true, 'vorher' => [$vor('ebm', 'haushalt')]])), '01413', [106, 0], '', '01102 01411 Z2 99039');
// Grenzen der Zeiten: 21:59 ist noch 01411, 22:00 und 06:59 sind 01412, 07:00 werktags ist keine Unzeit; Sonntag 19:00 ist 01412
$f40('21:59 Uhr', $rechne($lage('ebm', '2027-02-04 21:59', ['dringend' => true])), '01411N Z2', [469, 0]);
$f40('06:59 Uhr', $rechne($lage('ebm', '2027-02-04 06:59', ['dringend' => true])), '01412N Z2', [626, 0]);
$f40('07:00 Uhr', $rechne($lage('ebm', '2027-02-04 07:00', ['dringend' => true])), '01410 Z2', [212, 0], '', '01411 01412');
$f40('Sonntag 19:00 Uhr', $rechne($lage('ebm', '2027-02-07 19:00', ['dringend' => true])), '01412N Z2', [626, 0]);
// Palliativ: 01413 + 5 × 124 bei 90 Minuten (Höchstwert), nach Anlage 30 6 × 124; dringend einmal 124 ohne Rücksicht auf die Dauer
$f40('Palliativ, 90 Minuten', $rechne($lage('ebm', '2027-02-04 10:00', ['angaben' => ['minuten' => 90]] + $palli)), '01410 Z2 5x03372', [832, 0]);
$f40('Palliativ nach Anlage 30, 100 Minuten', $rechne($lage('ebm', '2027-02-04 10:00', ['patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1], 'angaben' => ['minuten' => 100]])), '01410 Z2 6x37305', [956, 0], '', '03372 37302');
$f40('Palliativ, dringend in der Nacht', $rechne($lage('ebm', '2027-02-04 23:00', ['dringend' => true, 'angaben' => ['minuten' => 60]] + $palli)), '01412N Z2 03373', [750, 0], '', '03372');
$o = $rechne($lage('ebm', '2027-02-04 10:00', ['patient' => ['palliativ' => '2026-11-01', 'sapv' => 1], 'angaben' => ['minuten' => 60]]));
$f40('SAPV', $o, '01410 Z2', [212, 0], '03370-', '03372 37305'); check(str_contains($warum($o, '03372'), 'Vollversorgung') && str_contains($warum($o, '03372'), 'Teilversorgung'), 'SAPV: Begründung');
$f40('nach 37305 im Quartal kein 37102', $rechne($lage('ebm', '2027-03-02 10:00', $hv), [$merker('37305', '2027-01-08')]), '01410 Z2', [212, 0], '', '37102 37100');
// NäPa und MFA: Am Behandlungstag geht 38100 nicht neben 03062/03063 und 38105 (EBM S. 192, 1026), auch nicht beim zweiten Besuch am selben Tag
$f40('NäPa im Haushalt', $rechne($lage('ebm', '2027-02-04 10:00', $naepa + ['ort' => 'haushalt'])), '03062', [166, 0]);
$f40('NäPa, Partner', $rechne($lage('ebm', '2027-02-04 10:10', $naepa + ['ort' => 'haushalt', 'vorher' => [$vor('ebm', 'haushalt')]])), '03063', [122, 0]);
$f40('MFA am selben Tag nach NäPa', $rechne($lage('ebm', '2027-02-04 16:00', ['von' => 'mfa', 'zweiter' => true]), [$merker('03062', '2027-02-04')]), '', [0, 0], '38100x');
$f40('MFA am Tag darauf', $rechne($lage('ebm', '2027-02-05 16:00', ['von' => 'mfa']), [$merker('03062', '2027-02-04')]), '38100', [76, 0]);
// Versorgungspauschale: einziger, unvorhergesehener Kontakt am Wochenende ist 03030 statt 03100 (EBM S. 179, 181)
$einzig = ['alter' => 60, 'dringend' => true, 'angaben' => ['versorgung' => true, 'kontakt' => 'einziger']];
$f40('Versorgungspauschale, einziger Kontakt', $rechne($lage('ebm', '2027-02-07 11:00', $einzig)), '01411 Z2', [469, 0], '03030-', '03100 03000');
$f40('Versorgungspauschale, erster Kontakt', $rechne($lage('ebm', '2027-02-07 11:00', ['angaben' => ['versorgung' => true, 'kontakt' => 'erster']] + $einzig)), '01411 Z2', [469, 0], '03100!', '03030 03000');
// AOK: 32 € + 15 €, Samstag 14 Uhr dazu 18 €; Mitbesuch 11,50 € und nie am selben Tag wie der Besuch
$f40('AOK Samstag 14 Uhr', $rechne($lage('hzv-aok', '2027-02-06 14:00', ['meter' => 5001.0])), '1410 4402 1410Z', [0, 6500]);
$f40('AOK Ehepartner', $rechne($lage('hzv-aok', '2027-02-04 10:10', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-aok', 'haushalt')]])), '1413', [0, 1150], '', '1410 4401');
$f40('AOK Mitbesuch am Tag des eigenen Besuchs', $rechne($lage('hzv-aok', '2027-02-04 17:00', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-aok', 'haushalt')]]), [$merker('1410', '2027-02-04', 'hzv-aok')]), '', [0, 0], '1413x');
$f40('AOK VERAH, zweimal am Tag', $rechne($lage('hzv-aok', '2027-03-01 16:00', $verah), [$merker('1417', '2027-03-01', 'hzv-aok')]), '', [0, 0], '1417x');
// BKK: 32 € je Besuch, auch der Partner; nachts dringend 40 € dazu
$f40('BKK nachts', $rechne($lage('hzv-bkk', '2027-02-04 23:00', ['dringend' => true])), '1400 01101', [0, 7200]);
$f40('BKK, Mitbesuch durch die MFA', $rechne($lage('hzv-bkk', '2027-02-04 10:00', ['von' => 'mfa', 'ort' => 'haushalt', 'vorher' => [$vor('hzv-bkk', 'haushalt')], 'angaben' => ['arztkontakt' => true]])), '1400', [0, 3200]);
// Ersatzkassen: 30 + 20 + 25 €; Mitbesuch 11 €, nicht am Tag des Besuchs; Karfreitag gesperrt für 1410Z, dafür 01100
$f40('EK akut, 12 km', $rechne($lage('hzv-ek', '2027-02-04 10:00', ['dringend' => true, 'meter' => 12000.0])), '1410 4403 1410Z', [0, 7500]);
$f40('EK Karfreitag', $rechne($lage('hzv-ek', '2027-03-26 10:00', ['dringend' => true])), '1410 4401 01100', [0, 6497], '', '1410Z');
$f40('EK Mitbesuch am Tag des eigenen Besuchs', $rechne($lage('hzv-ek', '2027-02-04 17:00', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-ek', 'haushalt')]]), [$merker('1410', '2027-02-04', 'hzv-ek')]), '', [0, 0], '1413x');
// TK, IKK: Mitbesuch nicht am Tag des Besuchs; BAHN: 30 + 25 €
$f40('TK Mitbesuch am Tag des eigenen Besuchs', $rechne($lage('hzv-tk', '2027-02-04 17:00', ['vorher' => [$vor('hzv-tk', 'heim')]] + $imHeim), [$merker('01410', '2027-02-04', 'hzv-tk')]), '', [0, 0], '1413x');
$f40('IKK Mitbesuch am Tag des eigenen Besuchs', $rechne($lage('hzv-ikk', '2027-02-04 17:00', ['ort' => 'haushalt', 'vorher' => [$vor('hzv-ikk', 'haushalt')]]), [$merker('01410', '2027-02-04', 'hzv-ikk')]), '', [0, 0], '01413x');
$f40('BAHN Sonntag', $rechne($lage('hzv-bahn', '2027-02-07 11:00', ['dringend' => true])), '01410 01100', [0, 5500], '', '4401');
// SVLFG: Heimbesuch 20 € + 25 €; nicht am selben Tag wie 1410; dringend 72 € + 15 €, aber Mittwoch ab 13 Uhr nur 1410
$f40('SVLFG Heimbesuch', $rechne($lage('hzv-svlfg', '2027-02-04 10:00', $imHeim)), '1418 0008', [0, 4500], '', '4401 1410');
$f40('SVLFG Heimbesuch am Tag von 1410', $rechne($lage('hzv-svlfg', '2027-02-04 16:00', $imHeim), [$merker('1410', '2027-02-04', 'hzv-svlfg'), $merker('0008', '2027-02-04', 'hzv-svlfg')]), '', [0, 0], '1418x');
$f40('SVLFG Mittwoch 13 Uhr', $rechne($lage('hzv-svlfg', '2027-02-03 13:00', ['dringend' => true, 'meter' => 6000.0])), '1410 4402', [0, 4700], '', '1419');
// Privat: Heim mit zwei Privatpatienten am Sonntag 7 Uhr: je 42,90 € + 15,15 € + 19,82 € und halbes Wegegeld nachts (10,23 € / 2)
$f40('GOÄ Heim, Sonntag 7 Uhr, zwei Patienten', $rechne($lage('goae', '2027-02-07 07:00', ['haus' => 2] + $imHeim)), '50 Wegegeld F H', [0, 4290 + 512 + 1515 + 1982], '48!', '51 E G');
// Nr. 4 einmal in einem Monat ab dem ersten Mal, nicht je Kalendermonat; neben Nr. 34 nie
$bezug = ['angaben' => ['bezugsperson' => true]];
$f40('GOÄ Nr. 4 am 01.02. nach dem 20.01.', $rechne($lage('goae', '2027-02-01 10:00', $bezug), [$merker('4', '2027-01-20', 'goae')]), '50 Wegegeld', [0, 4290 + 665], '4x');
$f40('GOÄ Nr. 4 nach einem Monat', $rechne($lage('goae', '2027-02-22 10:00', $bezug), [$merker('4', '2027-01-20', 'goae')]), '50 Wegegeld 4', [0, 4290 + 665 + 2949]);
check($nr === 40, "$nr Fälle statt 40");
$o = $rechne($lage('goae', '2027-02-20 10:00', ['angaben' => ['bezugsperson' => true, 'anlass' => 'gespraech', 'minuten' => 25]])); check(count(array_intersect(['4', '34'], explode(' ', $kurz($o, true)))) === 1, 'GOÄ 4 und 34 nie zusammen');

// ---- Zu jeder Zeile eine Quelle und ein Grund; Strittiges und Unklares sagt, warum; nie Verbotenes ----
$n = 0;
foreach (Z::SYSTEME as $system) foreach (['2027-01-13 14:00', '2027-01-14 23:00', '2027-01-16 11:00', '2027-01-12 20:00'] as $wann) foreach (['arzt', 'naepa', 'verah', 'mfa'] as $von) foreach (['wohnung', 'haushalt', 'betreut', 'heim', 'wg'] as $ort) foreach ([[], [$vor($system, $ort)], [$vor('ebm', $ort)], [$vor('hzv-aok', $ort)]] as $vorher) foreach ([false, true] as $dringend) {
    $r = ['von' => $von, 'ort' => $ort, 'vorher' => $vorher, 'dringend' => $dringend, 'person' => ['naepa' => '2026-01-01', 'verah' => '2026-01-01', 'tele' => '2026-01-01', 'palli_kvb' => '2026-01-01', 'geri' => true], 'patient' => ['palliativ' => '2026-11-01', 'anlage30' => 1, 'pflegegrad' => 1],
        'angaben' => ['minuten' => 45, 'chronisch' => true]] + ($ort === 'heim' ? ['heim' => $heim($koop)] : []);
    $o = $rechne($lage($system, $wann, $r));
    $wo = "$system $wann $von $ort " . count($vorher) . ($dringend ? ' dringend' : '');
    foreach (array_merge($o['zeilen'], ...array_column($o['wege'], 'zeilen')) as $x) {
        $n++;
        check($x['quelle'] !== '' && $x['grund'] !== '' && !preg_match('/[{}]/', $x['grund']) && ($x['stand'] === 'belegt' || $x['frage'] !== '') && !($x['an'] && $x['stand'] !== 'belegt') && !str_contains($x['frage'], '{'), "$wo: Zeile {$x['ziffer']}");
        check($x['kvb'] ? Z::nie($x['ziffer'], $satz) === '' : true, "$wo: {$x['ziffer']} darf nie erscheinen");
        check($system === 'ebm' || $system === 'goae' || !in_array($x['ziffer'], ['01415', '01415H'], true), "$wo: 01415 bei HZV");
        check($von === 'arzt' || !in_array($x['gruppe'], ['weg', 'koop'], true) && !preg_match('/^(37|0141[0-8]$|0336|141[0389])/', $system === 'hzv-bkk' ? '' : $x['ziffer']), "$wo: {$x['ziffer']} ohne Arzt");
        check($x['ziffer'] !== '03360' && $x['ziffer'] !== '03240' || !$x['an'], "$wo: Assessment nie von selbst");
        check(!in_array($x['art'], ['quartal'], true) || !$x['an'], "$wo: Pauschale nie von selbst");
    }
    $an = array_column(array_filter($o['zeilen'], static fn(array $x): bool => $x['an']), 'ziffer');
    check(count($an) === count(array_unique($an)) && count(array_filter($o['zeilen'], static fn(array $x): bool => $x['an'] && $x['gruppe'] === 'besuch')) <= 1, "$wo: doppelt " . implode(' ', $an));
}
check($n > 2000, "Zeilen geprüft: $n");
foreach (['01414', '01420', '01440', '03003', '38202', '38207', '01101'] as $x) check(Z::nie($x, $satz) !== '', "nie: $x");

// ---- Regeldatei: gültig ab, Prüfung beim Laden ----
check(Z::satz('2026-12-25')['zu_alt'] && !$satz['zu_alt'] && (bool)preg_grep('/Werte ab 01\.01\.2027\./', Z::vorschlag($lage('ebm', '2026-12-28 14:00'), [], Z::satz('2026-12-28'))['hinweise']), 'Besuch vor dem ersten Stand');
$ord = tmpdir();
$klein = ['format' => 1, 'gueltig_ab' => '2027-01-01', 'stand' => 'Test', 'quellen' => ['EBM' => 'Test'], 'nie' => ['01420' => 'nie'], 'wege' => ['koop' => ['titel' => 'K', 'folge' => 'F']], 'regeln' => [['system' => 'ebm', 'ziffer' => '01410', 'name' => 'Besuch', 'wenn' => ['von' => 'arzt'], 'punkte' => 1, 'vor' => true, 'quelle' => 'EBM S. 1']]];
file_put_contents("$ord/2027-01-01.json", json_encode($klein)); file_put_contents("$ord/2027-04-01.json", json_encode(['gueltig_ab' => '2027-04-01'] + $klein)); file_put_contents("$ord/2027-07-01.json", json_encode($klein));
foreach (['2027-03-31' => '2027-01-01', '2027-04-01' => '2027-04-01', '2027-06-30' => '2027-04-01'] as $t => $ab) check(Z::satz($t, $ord)['gueltig_ab'] === $ab, "Stand am $t");
$falsch = static function (callable $f, string $text): void { try { $f(); } catch (UnexpectedValueException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$falsch(static fn() => Z::satz('2027-07-02', $ord), 'passen nicht zusammen');
foreach ([[['wen' => []], 'unbekannter Schlüssel wen'], [['wenn' => ['vonn' => 'arzt']], 'unbekanntes Merkmal vonn'], [['wenn' => ['alter' => ['mix' => 3]]], 'unbekannte Bedingung bei alter'], [['quelle' => 'Hörensagen'], 'unbekannte Quelle'], [['quelle' => ''], 'ist leer'], [['system' => 'xyz'], 'unbekanntes System'], [['unklar' => 'offen'], 'nie vorgewählt'],
    [['ziffer' => '01420'], 'Liste „nie“'], [['je' => ['woche' => 1]], 'unbekannte Angabe in je'], [['wahlweg' => 'x'], 'unbekannter Weg'], [['faktor' => 'x'], 'unbekannter Faktor']] as [$x, $text]) $falsch(static fn() => Z::pruefen(['regeln' => [$x + $klein['regeln'][0]]] + $klein), $text);
$falsch(static fn() => Z::pruefen(['format' => 2] + $klein), 'unbekannter Aufbau');

// ---- Angaben am Besuch prüfen ----
check(M::angabenPruefen(['unverz' => '1', 'dienst' => '0', 'minuten' => '30', 'untersuchung' => '9', 'anlass' => 'gespraech', 'faktor' => '1,8', 'fremd' => 'x', 'transport' => '-5', 'visite' => 'ja', 'verweilen' => ['a']]) === ['unverz' => true, 'dienst' => false, 'minuten' => 30, 'anlass' => 'gespraech', 'faktor' => 1.8], 'Angaben: ' . json_encode(M::angabenPruefen(['unverz' => '1', 'dienst' => '0', 'minuten' => '30', 'faktor' => '1,8', 'anlass' => 'gespraech'])));
check(M::wahlPruefen(['an' => ['01410' => '1', '1410' => 0, '<b>' => 1, '03360' => 5], 'weg' => 'x']) === ['an' => ['01410' => 1, 1410 => 0], 'weg' => ''], 'Wahl geprüft');
check(M::assessment([$merker('03360', '2027-02-01', 'ebm', 1, 7), $merker('03362', '2027-03-01')], '2026-05-01', '2027-03-02') === '2027-02-01' && M::assessment([$merker('03360', '2027-02-01', 'ebm', 1, 7)], '2026-05-01', '2027-03-02', 7) === '2026-05-01', 'letztes Assessment');

// ---- Mit der Datei der Hausbesuche: Fahrt, Vorschlag, Merker, Zurücknehmen, Aufräumen ----
$env = new Env(); $dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Praxisherz\Core\Bereiche::$wurzel = $spool;
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$pdo = new PDO("sqlite:$dir/hausbesuche.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$hid = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Anna');
$west = Verzeichnis::bereichSpeichern($hid, 0, ['name' => 'West', 'kurz' => '', 'telefon' => '030 5550120', 'fax' => '', 'symbol' => ''], 'Anna');
$pat = static fn(string $nr, string $nach, string $vers, string $anschrift = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => 'Alex', 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => $anschrift, 'versicherung' => $vers, 'tel' => ['']], 'patient', 'Test');
$haus = "Hauptstr. 5a\n12345 Musterstadt";
[$ada, $ben, $cem, $dan, $eva] = [$pat('1', 'Aal', 'gesetzlich', $haus), $pat('2', 'Bär', 'gesetzlich', $haus), $pat('3', 'Chamäleon', 'gesetzlich'), $pat('4', 'Dachs', 'gesetzlich'), $pat('5', 'Elch', 'hzv')];
foreach ([$cem, $dan, $eva] as $i => $p) Verzeichnis::heimSetzen($p, $hid, $west, (string)($i + 1), 'Test');
foreach ([$ada, $ben] as $p) $h->daten()->speichern($p, ['wohnform' => 'haushalt'], 'Test');
$h->daten()->speichern($ada, ['palliativ' => '2026-01-05', 'pflegegrad' => 1], 'Test'); $h->daten()->speichern($eva, ['hzv' => 'aok'], 'Test');
$h->daten()->heimSpeichern($hid, $koop, 'Test');
$h->entfernung()->handSetzen("Parkweg 1\n12345 Musterstadt", '3,2', '', 'Test'); $h->entfernung()->handSetzen($haus, '1,2', '', 'Test');
/** Besuch anlegen und als erledigt setzen: Uhrzeit frei, damit der Test nicht vom Tag abhängt. */
$besuch = static function (int $rid, string $um, string $bestellt = '', string $von = 'arzt') use ($h, $pdo): int {
    $id = (int)$h->vormerken($rid, ['tag' => 'heute', 'dringend' => $bestellt !== ''], 'Carla')['id'];
    $h->erledigen($id, 'Carla', $von);
    $pdo->prepare('UPDATE besuche SET erledigt = CAST(? AS INTEGER), dringend = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)')->execute([strtotime($um), $bestellt === '' ? 0 : strtotime($bestellt), $id]);
    return $id;
};
$ziffern = static fn(int $id): string => $kurz($h->ziffern($id), true);
$tag = '2026-12-16';          // Mittwoch, vor dem ersten Stand der Regeln: gleiche Rechnung mit Hinweis
$a = $besuch($ada, "$tag 10:00"); $b = $besuch($ben, "$tag 10:15"); $c = $besuch($cem, "$tag 10:40"); $d = $besuch($dan, "$tag 11:00", "$tag 09:30"); $e = $besuch($eva, "$tag 11:20");
check($ziffern($a) === '01410 Z1' && isset($h->ziffern($a)['fehlt']['minuten']), 'Ada: ' . $ziffern($a));
check($ziffern($b) === '01413', 'Ben im selben Haushalt: ' . $ziffern($b));
$h->ziffernSpeichern($a, ['minuten' => 30], [], 'Anna');
check($ziffern($a) === '01410 Z1 2x03372' && array_column($h->merker()->fuer($ada), 'anzahl', 'ziffer') === ['01410' => 1, '03372' => 2, 'Z1' => 1], 'Merker: ' . json_encode($h->merker()->fuer($ada)));
$h->ziffernMerken($a); check(count($h->merker()->fuer($ada)) === 3, 'zweimal merken: nichts doppelt');
// Dans Besuch war schon vor der Ankunft dringend bestellt: Er führt, Cem ist der weitere Patient
$h->ziffernSpeichern($d, ['unverz' => 1], [], 'Anna');
check($ziffern($d) === '01415 Z2' && $ziffern($c) === '01413 37102 37113', 'Dringender führt: ' . $ziffern($d) . ' | ' . $ziffern($c));
check($ziffern($e) === '1410' && $h->ziffern($e)['system'] === 'hzv-aok', 'Eva, HZV AOK, erste ihres Vertrags: ' . $ziffern($e));
$l = $h->ziffernLage($a)['lage']; check($l['alter'] === 86 && $l['tag'] === $tag && $l['palliativ'] && $l['zone_kvb'] === 'Z1' && $l['von'] === 'arzt', 'Lage aus der Datei');
// Dazwischen ein anderes Haus: neue Fahrt
$f = $besuch($pat('6', 'Fuchs', 'gesetzlich', $haus), "$tag 12:00"); $h->daten()->speichern((int)$h->besuch($f)['rid'], ['wohnform' => 'haushalt'], 'Test');
check($ziffern($f) === '01410 Z1', 'zweite Fahrt ins selbe Haus: ' . $ziffern($f));
$g = $besuch($pat('7', 'Gans', 'gesetzlich', $haus), "$tag 12:10", '', 'mfa'); check($ziffern($g) === '38100', 'andere Person, eigene Fahrt: ' . $ziffern($g));
// offener Besuch: Uhrzeit von jetzt, Person aus der Vorauswahl; ohne Person wird gefragt
$offen = (int)$h->vormerken($pat('8', 'Hase', 'gesetzlich', "Weg 9\n12345 Musterstadt"), ['tag' => 'heute'], 'Carla')['id'];
check($kurz($h->ziffern($offen, 'arzt', strtotime('2027-01-13 14:00')), true) === '01410' && $h->ziffern($offen)['fehlt'] === ['von' => 'Besucht von'], 'offener Besuch');
$h->ziffernSpeichern($offen, ['minuten' => 15], [], 'Anna'); check($h->merker()->fuer((int)$h->besuch($offen)['rid']) === [], 'offen: noch kein Merker');
// ohne „Besucht von“ kein Merker; Tag berichtigt zieht mit
$h->besuchtSetzen($a, ['besucht' => '2026-12-17T10:00', 'von' => 'arzt']); check(array_unique(array_column($h->merker()->fuer($ada), 'tag')) === ['2026-12-17'], 'Tag berichtigt');
$h->merker()->vonHand($ada, 'ebm', '03000', '2026-12-01', true); check(count($h->merker()->fuer($ada)) === 4, 'von Hand');
$o = $h->ziffern($a); check(str_contains($warum($o, '03000'), 'Schon abgerechnet, von Hand vermerkt.'), 'von Hand zählt: ' . $warum($o, '03000'));
$h->oeffnen($a); check(array_column($h->merker()->fuer($ada), 'ziffer') === ['03000'], 'wieder geöffnet: nur der Handeintrag bleibt');
$h->merker()->vonHand($ada, 'ebm', '03000', '2026-12-01', false); check($h->merker()->fuer($ada) === [], 'Handeintrag entfernt');
foreach ([['ebm', '<b>', '2026-12-01'], ['xyz', '03000', '2026-12-01'], ['ebm', '03000', '2099-01-01']] as [$s, $x, $t]) { $gut = false; try { $h->merker()->vonHand($ada, $s, $x, $t, true); } catch (InvalidArgumentException) { $gut = true; } check($gut, "abgelehnt: $s $x $t"); }
// „Rückgängig“ nach „Besuch erledigt“
$r = $h->vormerken($ben, ['tag' => 'heute'], 'Carla')['id']; $fas = $h->erledigen($r, 'Carla', 'arzt')['fassung']; $h->ziffernMerken($r); $vorher = count($h->merker()->fuer($ben));
$h->zurueck($r, $fas); check($vorher > 0 && $h->merker()->fuer($ben) === [], 'Rückgängig nimmt die Merker mit');
// Aufräumen: Der Besuch geht nach seiner Frist, die Merker erst nach neun Quartalen; gelöschter Patient sofort
$h->ziffernMerken($d); $alt = $pdo->prepare('INSERT INTO merker (rid, system, ziffer, tag, besuch) VALUES (?, ?, ?, ?, 0)');
foreach (['2024-12-31', '2025-01-01'] as $t) $alt->execute([$dan, 'ebm', '03360', $t]);
$h->aufraeumen(strtotime('2027-01-10')); check(array_column($h->merker()->fuer($dan), 'tag') === ['2025-01-01', '2026-12-16', '2026-12-16'], 'neun Quartale: ' . json_encode($h->merker()->fuer($dan)));
$h->aufraeumen(strtotime('2027-04-20')); check($h->besuch($d) === null && count($h->merker()->fuer($dan)) === 2 && (int)$pdo->query("SELECT COUNT(*) FROM ziffern WHERE besuch = $d")->fetchColumn() === 0, 'Besuch weg, Merker bleiben');
// Nichts davon außerhalb der eigenen Datei
$aussen = ''; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Verzeichnis::$ordner, FilesystemIterator::SKIP_DOTS)) as $x) $aussen .= file_get_contents((string)$x);
foreach (glob("$spool/tasks/*") ?: [] as $x) $aussen .= file_get_contents($x);
$aussen .= json_encode($env->db->query('SELECT key, value FROM settings')->fetchAll());
check(!preg_match('/palliativ|03372|01415|37102/i', $aussen), 'keine Ziffern und kein palliativ außerhalb von hausbesuche.sqlite');
Verzeichnis::entfernen($dan, 'Test'); $h->aufraeumen(strtotime('2027-04-20')); check($h->merker()->fuer($dan) === [], 'Patient gelöscht');
$h->ziffernMerken($h->erledigen($offen, 'Carla', 'arzt') ? $offen : 0); $h->leeren(); check((int)$pdo->query('SELECT (SELECT COUNT(*) FROM merker) + (SELECT COUNT(*) FROM ziffern)')->fetchColumn() === 0, 'alles geleert');
echo "Ziffern: ok ($n Zeilen durchprobiert)\n";
