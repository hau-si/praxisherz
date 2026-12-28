<?php
declare(strict_types=1);
// Versorgungspauschale 03100 bei nur einer Dauerkrankheit: Voraussetzungen, Folgequartal, Hausarztwechsel, HZV, Höchstanteil der 03110 und Übersicht. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, versorgung');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Ansicht, Chronikerregeln, ChronikerListe, Einst, Empfang, Pakete, Patienten, Patientenhinweise as H, Pruefliste, Quartal, Rechnung, Regelstand, Regelwerk, Zahl};

$dir = einrichten(); praxis(); Einst::vertraegeSetzen(array_map('strval', array_keys(Pakete::vertraege('BY', 'hausarzt')))); heute('2026-12-20'); $paket = Patienten::paket('2027-1'); $regel = array_column($paket['regeln'], null, 'kennung'); $icd = H::diagnoseAnfaenge($paket);
$o = '2026-10-05'; $n = '2026-11-10'; $D = [['I10.90', 'G']];
/** Quartal => Ziffern beim ersten Kontakt oder [Tag => Ziffern]; $d = Diagnosen in jedem Quartal oder je Quartal */
$pat = static fn(array $je, array $d = [['I10.90', 'G']], array $mehr = [], string $art = 'persoenlich'): array => $mehr + ['nr' => '1', 'faelle' => array_map(static function (string $q, string|array $z) use ($d, $art): array {
    $x = $d[$q] ?? (isset($d[0]) ? $d : []); $z = is_array($z) ? $z : [Quartal::beginn($q) => $z];
    return ['q' => $q, 'b' => 'ebm', 'v' => '', 'd' => $x, 'gesichert' => $x !== [], 'schein' => 'eigen', 'l' => array_map(static fn(string $t, string $y): array => [$t, 1, explode(' ', $y), $art], array_keys($z), $z)];
}, array_keys($je), $je), 'hzv' => [], 'letzte' => [], 'geburt' => '1970-05-10', 'geschlecht' => 'w'];
// Geliefert wird, was die Regeln verlangen, nicht alles
$h = static fn(array $p, array $e = [], string $q = '2026-4', string $heute = '2026-12-20'): array => array_column((new H($paket, $e + ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => $icd], $q, $heute))->fuer($p), null, 'kennung');
$vp = static fn(array $p, mixed ...$r): array => array_values(array_filter(array_keys($h($p, ...$r)), static fn(string $k): bool => str_contains($k, 'versorgung')));
$drei = static fn(string $z = '03000 03220'): array => ['2026-4' => $z, '2026-3' => '03000 03220', '2026-2' => '03000 03220'];

// ---- Nur eine Dauerkrankheit: ruhige Frage nach dem Dauermittel
$x = $h($pat($drei()))['ebm-versorgung-pruefen'] ?? null; check($x !== null && $x['ziffern'] === [] && $x['grund'] === '56 Jahre, gesichert: I10.90', 'eine Krankheit: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
$r = $regel['ebm-versorgung-pruefen']; check(Pruefliste::gruppe($r) === '' && Pruefliste::gruppe($regel['ebm-versorgung-wieder']) === '' && $r['wichtigkeit'] === 4 && !isset($r['kurz']) && str_contains($r['warum'], 'sieht keine Medikamente') && str_contains($r['warum'], 'Kombipräparat'), 'nur in der Liste, mit ehrlichem Satz zu den Medikamenten');
foreach (['I10.00', 'E03.9', 'E06.3', 'E78.5', 'E78.81', 'M10.00'] as $c) check($vp($pat($drei(), [[$c, 'G']])) === ['ebm-versorgung-pruefen'], "$c steht in der Liste");
foreach (['I10.01', 'I10.91', 'E78.1', 'E78.3', 'E03.2', 'M10.9'] as $c) check($vp($pat($drei(), [[$c, 'G']])) === [], "$c steht nicht in der Liste");
check($vp($pat($drei(), [['I10.90', 'G'], ['J06.9', 'G'], ['Z26.9', 'G']])) === ['ebm-versorgung-pruefen'] && $vp($pat($drei(), [['E03.9', 'G'], ['E06.3', 'G']])) === ['ebm-versorgung-pruefen'], 'Infekt und Vorsorge stören nicht; zwei Codes derselben Krankheit sind eine');
foreach ([[['I10.90', 'G'], ['E78.0', 'G']], [['I10.90', 'G'], ['E11.90', 'G']], [['I10.90', 'G'], ['E78.0', 'V']], [['I10.90', 'G'], ['I48.0', 'Z']], [['I10.90', 'G'], ['C50.9', 'G']]] as $d) check($vp($pat($drei(), $d)) === [], 'zweite Krankheit, auch nur im Zweifel: ' . json_encode($d));
check($vp($pat($drei(), ['2026-4' => $D, '2026-3' => $D, '2026-2' => [...$D, ['J44.90', 'G']]])) === [] && $vp($pat($drei(), $D, ['dauer' => [['N18.3', 'G']]])) === [], 'zweite Krankheit in einem Vorquartal oder nur als Dauerdiagnose');
check($vp($pat($drei(), ['2026-4' => $D, '2026-3' => $D])) === [] && $vp($pat($drei(), [['I10.90', 'V']])) === [], 'nicht oft genug oder nicht gesichert');
foreach ([['2008-10-01', true], ['2009-02-01', false], ['1952-01-01', true], ['1951-10-01', false], [null, false]] as [$g, $soll]) check(($vp($pat($drei(), $D, ['geburt' => $g])) === ['ebm-versorgung-pruefen']) === $soll, 'Alter: ' . json_encode($g));
foreach (['03000', '03000 03220 01630', '03370 03220'] as $z) check(!in_array('ebm-versorgung-pruefen', $vp($pat($drei($z))), true), "$z: keine Frage nach der 03100");
check($vp($pat(['2026-4' => '03000 03220H', '2026-3' => '03000 03220H'])) === [], 'nach Hausarztwechsel zu wenige eigene Kontakte: keine 03100'); check($vp($pat($drei()), ['icd' => array_values(array_diff($icd, ['I48']))]) === [], 'nicht alle Diagnosen geliefert: still');

// ---- 03100 abgerechnet
check($vp($pat(['2026-4' => '03100', '2026-3' => '03000 03220', '2026-2' => '03000'])) === [], 'alles passt: still'); check($vp($pat(['2026-4' => '03100', '2026-3' => '03000'])) === ['ebm-versorgung-kontakte'] && str_contains($regel['ebm-versorgung-kontakte']['warum'], 'Vorarzt zählen für die 03100 nicht') && str_contains($regel['ebm-versorgung-kontakte']['warum'], '03220H'), 'zu wenige eigene Kontakte');
// Erneut: Beispiel der KBV, 4. Quartal 2026 und wieder 4. Quartal 2027; erst im 1. Quartal 2028 nicht mehr
$p28 = $paket; foreach ($p28['regeln'] as &$y) $y['geprueft_bis'] = '2028-4'; unset($y); $spaeter = static fn(array $je, string $q): array => array_column((new H($p28, ['ab_quartal' => Quartal::minus($q, 4), 'seit' => '2019-01', 'icd' => $icd], $q, Quartal::ende($q)))->fuer($pat($je)), 'kennung');
check(!in_array('ebm-versorgung-kontakte', $spaeter(['2027-4' => '03100', '2026-4' => '03100'], '2027-4'), true) && in_array('ebm-versorgung-kontakte', $spaeter(['2028-1' => '03100', '2026-4' => '03100'], '2028-1'), true), 'höchstens drei Quartale ohne Kontakt dazwischen');
check(in_array('ebm-versorgung-wieder', $spaeter(['2027-4' => '03000', '2026-4' => '03100'], '2027-4'), true) && !in_array('ebm-versorgung-wieder', $spaeter(['2028-1' => '03000', '2026-4' => '03100'], '2028-1'), true), 'die Frage nach der erneuten 03100 ebenso');
foreach ([['2008-10-05', []], ['2008-10-06', ['ebm-versorgung-jung']], ['1951-10-06', []], ['1951-10-05', ['ebm-versorgung-alt']]] as [$g, $soll]) check($vp($pat(['2026-4' => [$o => '03100'], '2026-3' => '03000', '2026-2' => '03000'], $D, ['geburt' => $g])) === $soll, "03100 am 05.10.2026, geboren $g");
$x = $h($pat(['2026-4' => '03100', '2026-3' => '03000', '2026-2' => '03000'], [['I10.90', 'G'], ['E11.90', 'G']])); check(($x['ebm-versorgung-weitere']['grund'] ?? '') === 'mehrfach gesichert: E11.90, I10.90' && Pruefliste::gruppe($regel['ebm-versorgung-weitere']) === 'pruefen', 'weitere Dauerkrankheit: ' . json_encode($x['ebm-versorgung-weitere'] ?? null, JSON_UNESCAPED_UNICODE));
check($vp($pat(['2026-4' => '03100', '2026-3' => '03000', '2026-2' => '03000'], [['I10.90', 'G'], ['E11.90', 'V']])) === [], 'Verdacht auf eine weitere: keine Behauptung');
foreach (['persoenlich' => [], 'video' => [], 'telefon' => ['ebm-versorgung-persoenlich']] as $art => $soll) { $p = $pat(['2026-4' => '03100', '2026-3' => '03000', '2026-2' => '03000'], $D, [], $art); foreach ([1, 2] as $i) $p['faelle'][$i]['l'][0][3] = 'persoenlich'; check(array_values(array_intersect($vp($p), ['ebm-versorgung-persoenlich'])) === $soll, "03100, Kontakt: $art"); }

// ---- Folgequartal
$folge = static fn(string $z): array => $pat(['2026-4' => $z, '2026-3' => '03100', '2026-2' => '03000', '2026-1' => '03000']);
check($vp($folge('03110 03230')) === [] && $vp($folge('03230')) === ['ebm-versorgung-kennzeichen'] && $vp($folge('03230 88230')) === [] && $vp($folge('03110 88230')) === ['ebm-versorgung-kennzeichen-neben'], '03110 oder 88230, nicht beides: ' . json_encode([$vp($folge('03110 03230')), $vp($folge('03230')), $vp($folge('03110 88230'))]));
foreach (['03000', '03000 03220', '03100', '01435', '01437', '35111'] as $z) check(in_array('ebm-versorgung-folge', $vp($folge($z)), true), "$z geht im Folgequartal nicht"); check(!in_array('ebm-versorgung-kontakte', $vp($folge('03100')), true), 'zweimal hintereinander: eine Frage');
check($vp($pat(['2026-4' => '03110', '2026-3' => '03000', '2026-2' => '03000'])) === ['ebm-versorgung-zuschlag'] && $vp($pat(['2026-4' => '03110', '2026-3' => '03110', '2026-2' => '03100'])) === ['ebm-versorgung-zuschlag'], '03110 nur direkt nach der 03100, nie zweimal hintereinander');
check(!array_filter(array_keys($h($pat(['2026-3' => '03100', '2026-2' => '03000 03220']))), static fn(string $k): bool => str_contains($k, 'chroniker')), 'im Folgequartal nicht da: Niemand muss kommen');
// Zwei Quartale nach der 03100 geht die 03220 wegen derselben Krankheit auch ohne drei Kontakte
$x = array_keys($h($pat(['2026-4' => '03000 03220', '2026-2' => '03100']))); check(!array_filter($x, static fn(string $k): bool => str_starts_with($k, 'ebm-chroniker')) && in_array('ebm-versorgung-wieder', $x, true), 'erste 03220 zwei Quartale danach: ' . json_encode($x));
check($vp($pat(['2026-4' => '03000', '2026-2' => '03100', '2026-1' => '03000'], [...$D, ['E11.90', 'G']])) === [], 'weitere Krankheit dazugekommen: keine Frage nach der 03100');
$x = $h($pat(['2026-4' => '03000 03220', '2026-3' => '03000', '2026-2' => '03100'])); check(isset($x['ebm-versorgung-pruefen']) && !isset($x['ebm-versorgung-wieder']), 'nur eine der beiden ruhigen Fragen');
check($vp($pat(['2026-4' => '03110', '2026-3' => '03100']), ['ab_quartal' => '2026-4']) === [], 'Vorquartal da: still');

// ---- Nur eine Frage je Ursache, und die richtige. $alles = auch Fragen ohne „versorgung“ im Namen
$alles = static fn(array $p, string $muster, mixed ...$r): array => array_values(preg_grep($muster, array_keys($h($p, ...$r))));
foreach (['telefon' => [], 'persoenlich' => ['ebm-versorgung-kennzeichen'], 'video' => ['ebm-versorgung-kennzeichen'], 'unbekannt' => []] as $art => $soll) { $p = $folge('01434 03230'); if ($art === 'unbekannt') unset($p['faelle'][0]['l'][0][3]); else $p['faelle'][0]['l'][0][3] = $art; check($alles($p, '/kennzeichen/') === $soll, "88230 nur bei persönlichem Kontakt oder Video: $art " . json_encode($alles($p, '/versorgung|pauschale/'))); }
foreach (['03000', '03000 03220', '03100'] as $z) check($alles($folge($z), '/versorgung|pauschale/') === ['ebm-versorgung-folge'], "Folgequartal mit $z: eine Frage, " . json_encode($alles($folge($z), '/versorgung|pauschale/')));
$zwei = ['2026-4' => '03000', '2026-3' => '03230 88230', '2026-2' => '03100', '2026-1' => '03000 03220']; check($alles($pat($zwei), '/versorgung|chroniker/') === ['ebm-versorgung-wieder'], 'zwei Quartale nach der 03100: die Frage nach der 03100, nicht nach der 03220: ' . json_encode($alles($pat($zwei), '/versorgung|chroniker/')));
check($alles($pat($zwei, [...$D, ['E11.90', 'G']]), '/versorgung|chroniker/') === ['ebm-chroniker-fehlt'] && str_contains($regel['ebm-chroniker-fehlt']['warum'], '03100') && str_contains($regel['ebm-pauschale-fehlt']['warum'], 'wieder gelten'), 'mit zweiter Krankheit bleibt die 03220, beide Texte nennen die 03100: ' . json_encode($alles($pat($zwei, [...$D, ['E11.90', 'G']]), '/versorgung|chroniker/')));
check($alles($pat(['2026-4' => '03110', '2026-3' => '03000 03220', '2026-2' => '03000 03220']), '/versorgung|pauschale/') === ['ebm-versorgung-zuschlag'] && $alles($pat(['2026-4' => '03100 03110', '2026-3' => '03000 03220', '2026-2' => '03000 03220']), '/versorgung|pauschale/') === ['ebm-versorgung-neben'], '03110 ohne oder neben der 03100: je eine Frage');
// Eine Krankheit, zwei Schlüssel; Vorübergehendes. Im Zweifel hält es nur die Frage nach dem Dauermittel zurück
$gilt = static fn(string ...$c): array => $vp($pat(['2026-4' => '03100', '2026-3' => '03000', '2026-2' => '03000'], array_map(static fn(string $x): array => [$x, 'G'], $c)));
foreach ([['I10.90', 'I11.90'], ['I10.90', 'I15.0'], ['E03.9', 'E05.0'], ['E03.9', 'E89.0'], ['I10.90', 'C44.3'], ['I10.90', 'I63.9'], ['I10.90', 'F32.1'], ['I10.90', 'K21.0'], ['I10.90', 'M17.1']] as $c) check($gilt(...$c) === [] && $vp($pat($drei(), array_map(static fn(string $x): array => [$x, 'G'], $c))) === [], implode(' und ', $c) . ': weder zweite Krankheit noch Frage nach dem Dauermittel');
foreach (['F33.1', 'F31.9', 'I42.0', 'I35.0', 'J47', 'G62.9', 'M32.9', 'Z94.0', 'I50.9'] as $c) check($gilt('I10.90', $c) === ['ebm-versorgung-weitere'] && $vp($pat($drei(), [['I10.90', 'G'], [$c, 'G']])) === [], "$c ist eine zweite Dauerkrankheit");
foreach (['F32.9', 'F41.1', 'F45.41', 'I34.0', 'I71.4', 'H40.1', 'M16.1', 'E89.0'] as $c) check($vp($pat($drei(), [['I10.90', 'G'], [$c, 'G']])) === [], "$c: im Zweifel keine Frage nach dem Dauermittel");
// Palliativ und Geriatrie bleiben neben der 03100 und im Quartal danach möglich, nur nicht beim selben Kontakt
foreach (['03000', '03100'] as $z) check($alles($pat(['2026-4' => $z, '2026-3' => '03000', '2026-2' => '03000'], [...$D, ['Z51.5', 'G']]), '/palliativ/') === ['ebm-palliativ-fehlt'], "$z: palliativ behandelt?");
check($alles($pat(['2026-4' => '03230 88230', '2026-3' => '03100', '2026-2' => '03000'], [...$D, ['R26.8', 'G']], ['geburt' => '1954-05-10']), '/geri/') === ['ebm-geri-assessment'] && str_contains($regel['ebm-geri-assessment']['warum'], '03100') && str_contains($regel['ebm-palliativ-fehlt']['warum'], 'Kontakt wie 03100'), 'Geriatrie im Folgequartal');
foreach (['ebm-versorgung-folge', 'ebm-versorgung-neben'] as $x) check(str_contains($regel[$x]['warum'], '01430, 01435, 01437 und 37314 gilt das nur für denselben Arzt'), "$x: Praxis oder Arzt");

// ---- HZV: keine eigene Regel, aber über die KV abgerechnet fällt die 03100 auf
$alle = ['03100', '03103', '03104', '03110', '03113', '03114', '03043', '03044', '03045', '03046', '03047', '03048'];
foreach (['AOK_BY_HZV', 'BKK_BY_HZV', 'EK_BY_HZV', 'TK_HZV', 'BKK_BAHN_HZV', 'LKK_BY_HZV'] as $v) {
    $k = Pakete::kranz('BY', $v, '2026-4')['ziffern'] ?? []; foreach ($alle as $z) check(($k[$z]['art'] ?? '') === 'pauschale', "$v: $z steht im Ziffernkranz und ist mit der Pauschale abgegolten: " . json_encode($k[$z] ?? null));
    foreach (['03100', '03103', '03110', '03113'] as $z) { $x = $h($pat(['2026-4' => $z, '2026-3' => '03000'], $D, ['hzv' => [[$v, 'aktiv', '2024-1']]])); check(isset($x['hzv-kranz-kv']) && !array_filter(array_keys($x), static fn(string $y): bool => str_contains($y, 'versorgung')), "$v: $z über die KV, keine Regel der KV: " . json_encode(array_keys($x))); }
    check(!isset($h($pat($drei(), $D, ['hzv' => [[$v, 'aktiv', '2024-1']]]))['ebm-versorgung-pruefen']), "$v: keine Frage nach der 03100");
}
check(isset(Pakete::kranz('BY', 'AOK_BY_HZV', '2026-3')['ziffern']['03100']) && !array_intersect($alle, array_map('strval', array_keys(Pakete::kranz('BY', 'SI_IKK_HZV', '2026-4')['ziffern']))), 'AOK ab dem 3. Quartal 2026; im Ziffernkranz der IKK classic steht keine davon');
check(!array_filter($paket['regeln'], static fn(array $r): bool => $r['versorgung'] === 'hzv' && preg_match('/031[01][034]/', (string)json_encode([$r['wenn'], $r['um'] ?? []])) === 1), 'keine eigene HZV-Regel');

// ---- 03110: höchstens 8 % der 03100 des Vorquartals, kaufmännisch gerundet
$z = static fn(string $ziffer, int $anzahl): array => ['ziffer' => $ziffer, 'vertrag' => '', 'anzahl' => $anzahl, 'summe' => 1, 'punkte' => 0]; $s = Regelstand::kv('2026-4')->daten;
$satz = static fn(int $vor, int $n): string => implode(' ', array_filter(Rechnung::rechnen(['quartal' => '2026-4', 'kv' => $s, 'hzv' => null, 'ebm' => [$z('03003', 100), $z('03110', $n)], 'ebm_vor' => $vor > 0 ? [$z('03100', $vor)] : null, 'hzv_zeilen' => null, 'a' => []])['kv']['hinweise'], static fn(string $t): bool => str_starts_with($t, '03110')));
foreach ([[10, 1, '1 von höchstens 1'], [10, 2, '1 von 2'], [200, 16, '16 von höchstens 16'], [200, 17, '16 von 17'], [93, 7, '7 von höchstens 7'], [94, 8, '8 von höchstens 8'], [6, 1, '0 von 1']] as [$vor, $n1, $soll]) check(str_contains($satz($vor, $n1), $soll), "03110: $vor Fälle im Vorquartal, $n1-mal: " . $satz($vor, $n1));
check($satz(0, 5) === '' && $satz(100, 0) === '' && str_contains($satz(10, 2), 'nicht eingerechnet'), 'ohne Zahlen des Vorquartals keine Aussage');

// ---- Vorgaben an den Agent und falsche Bedingungen
check(count($icd) <= 280 && array_diff(['I48', 'I50', 'E78', 'E03', 'I10'], $icd) === [] && !preg_grep('/^(F1[0-689]|B2)/', $icd), 'Diagnosen: genug, unter der Grenze, keine gesperrten: ' . count($icd));
$i = array_search('ebm-versorgung-weitere', array_column($paket['regeln'], 'kennung'), true);
foreach ([['gruppen' => ['dauer_fett'], 'hoechstens' => 1], ['gruppen' => ['dauer_fett', 'dauer_gicht']], ['gruppen' => ['dauer_fett', 'gibt_es_nicht'], 'hoechstens' => 1], ['gruppen' => ['dauer_fett', 'dauer_gicht'], 'mindestens' => 2], ['gruppen' => ['dauer_fett', 'dauer_gicht'], 'hoechstens' => 0], 'dauer_fett'] as $x) { $p = $paket; $p['regeln'][$i]['wenn']['diagnose_arten'] = $x; check(H::pruefen($p) !== [], 'beanstandet: ' . json_encode($x)); }
$p = $paket; $p['regeln'][$i]['wenn']['kontakte_gesehen_max'] = '0'; check(H::pruefen($p) !== [], 'beanstandet: Zahl als Text'); $p = $paket; $p['regeln'][$i]['wenn']['kontakte_gesehen_min'] = 0; check(H::pruefen($p) !== [], 'beanstandet: mindestens null Kontakte');

// ---- Übersicht: Voraussetzungen, Krankheiten in Worten, Betrag aus Punkten und Punktwert
$t = Chronikerregeln::karte(); $x = Regelwerk::versorgung(); foreach (['name', 'kontakte', 'diagnose', 'besonderheit', 'hzv'] as $f) check(str_contains($t, Ansicht::h($x[$f])), "Übersicht: $f");
foreach (['18 bis 53 Jahre 45,36 €', '54 bis 74 Jahre 51,34 €', 'Hashimoto', 'Bluthochdruck', 'Blutfette', 'Gicht', 'zwei Quartale', 'Im Ziffernkranz steht die 03100 bei: '] as $w) check(str_contains(str_replace("\u{A0}", ' ', $t), $w), "Übersicht nennt: $w");
Zahl::$geld = false; check(!str_contains(Chronikerregeln::karte(), '45,36') && str_contains(Chronikerregeln::karte(), '356 Punkte'), 'ohne Recht auf Beträge nur Punkte'); Zahl::$geld = true;
Einst::vertraegeSetzen(['SI_IKK_HZV']); $t = Chronikerregeln::karte(); check(str_contains($t, Ansicht::h($x['hzv'])) && !str_contains($t, 'Im Ziffernkranz steht'), 'IKK allein: kein Satz zum Ziffernkranz'); Einst::vertraegeSetzen([]); check(!str_contains(Chronikerregeln::karte(), 'In der HZV') && str_contains(Chronikerregeln::karte(), '45,36'), 'ohne HZV kein Satz dazu'); Einst::setzen('vertraege', null);
heute('2027-01-10'); check(!str_contains(Chronikerregeln::karte(), '45,36') && str_contains(Chronikerregeln::karte(), Zahl::euro(Regelwerk::versorgung()['betraege']['18 bis 53 Jahre'])), '2027 gilt der neue Punktwert: ' . Zahl::euro(Regelwerk::versorgung()['betraege']['18 bis 53 Jahre'])); heute('2026-12-20');
$quellen = ['ebm' => []]; $gut = array_diff_key($x, ['quellen' => 1, 'betraege' => 1, 'dazu' => 1]); check(Chronikerregeln::gueltigVersorgung($gut, $quellen), 'Abschnitt gültig');
foreach ([['punkte' => []], ['punkte' => ['18 bis 53 Jahre' => '356']], ['krankheiten' => 'Gicht'], ['hzv' => ''], ['quelle' => 'x'], ['unsinn' => 1]] as $y) check(!Chronikerregeln::gueltigVersorgung($y + $gut, $quellen), 'beanstandet: ' . json_encode($y));

// ---- Praxis ohne 03100: Auch die beiden Fragen, die sie nur im Satz nennen, fallen weg
$ohne = ['ziffern_aus' => ['ebm||03100' => ['z' => '03100']]]; $wieder = $pat(['2026-4' => '03000', '2026-2' => '03100']); check($vp($pat($drei())) === ['ebm-versorgung-pruefen'] && $vp($wieder) === ['ebm-versorgung-wieder'] && $vp($pat($drei()), $ohne) === [] && $vp($wieder, $ohne) === [] && $vp($wieder, ['ziffern_aus' => ['ebm||03220' => ['z' => '03220']]]) === ['ebm-versorgung-wieder'], '03100 nicht benutzt'); foreach (array_keys(H::NACH) as $x) check(isset($regel[$x]) && ($regel[$x]['um'] ?? []) === [] && str_contains($regel[$x]['frage'], H::NACH[$x][0]), "$x nennt die Ziffer nur im Satz");
// ---- In der Liste, und nur dort
file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); $k = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_verzeichnis("$dir/patienten");
$neu = array_intersect_key($pat($drei()), ['faelle' => 1]); $leute = aw_patienten('2026-12-18'); $leute = array_values(array_filter($leute, static fn(array $x): bool => $x['nr'] !== '61926')); $leute[] = ['nr' => '61926'] + $neu + ['dauer' => $D, 'letzte' => new stdClass(), 'hzv' => []];
$ag = static fn(array $in): array => Empfang::antwort($k, '0123456789abcdef', ['marke' => '', 'hinweise' => '0123456789abcdef', 'hinweise_marke' => ''], $in + ['lieferung' => 'hinweise']);
$a = $ag(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => '']); check($ag(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, '2026-12-19T20:00:00Z')[0], $a, 1, 1)])['fertig'], 'Lieferung angekommen');
$l = ChronikerListe::gruppen($k, '2026-4'); check(array_column($l['mittel'], 'nr') === ['61926'] && !in_array('61926', array_column($l['pruefen'], 'nr'), true), 'eigene Gruppe: ' . json_encode(array_map(static fn(array $x): array => array_column($x, 'nr'), $l)));
$t = ChronikerListe::zeigen($k, '2026-4', ['g' => 'mittel']); check(str_contains($t, 'Nur ein Dauermittel? (1)') && str_contains($t, 'Praxisherz sieht keine Medikamente') && str_contains($t, Ansicht::h($regel['ebm-versorgung-pruefen']['frage'])), 'Liste zeigt die Frage'); check(str_contains($t, 'Ziffer 03100 bei uns nicht benutzt') && isset(PraxisherzAuswertung\ZifferAus::gefragt()['ebm||03100']), 'und lässt die 03100 ausschalten');
check(!str_contains((string)json_encode(Pruefliste::regeln($k, '2026-4')), 'ebm-versorgung-pruefen'), 'nicht unter „Abrechnung prüfen“'); check(str_contains(ChronikerListe::csv($k, ['q' => '2026-4', 'g' => 'mittel'])[0], '61926'), 'als Tabelle');
echo "Versorgungspauschale: in Ordnung.\n";
