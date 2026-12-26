<?php
declare(strict_types=1);
// Vorsorge je Vertrag: Darmkrebs-Beratung, Bauchschlagader, 1790 und Hautkrebs-Screening. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Einst, Pakete, Patienten, Patientenhinweise as H, Regelwerk};

einrichten(); praxis(); heute('2026-12-20');
const V = ['AOK' => 'AOK_BY_HZV', 'BKK' => 'BKK_BY_HZV', 'EK' => 'EK_BY_HZV', 'TK' => 'TK_HZV', 'BAHN' => 'BKK_BAHN_HZV', 'IKK' => 'SI_IKK_HZV', 'LKK' => 'LKK_BY_HZV', 'BOSCH' => 'BKK_BOSCH_BY_HZV'];
$f = $x = []; Einst::vertraegeSetzen(array_values(V)); $alle = Patienten::paket('2026-4');
/** $z = Ziffern vom 05.10.2026, '' = KV; $letzte wie in der Lieferung */
$pat = static fn(string $v, string $z, string $geburt, array $letzte = [], array $mehr = []): array => $mehr + ['nr' => '1', 'faelle' => [['q' => '2026-4', 'b' => $v === '' ? 'ebm' : 'hzv', 'v' => $v === '' ? '' : V[$v], 'd' => [], 'gesichert' => false, 'schein' => 'eigen', 'l' => [['2026-10-05', 1, explode(' ', $z), 'persoenlich']]]], 'hzv' => $v === '' ? [] : [[V[$v], 'aktiv', '2024-1']], 'letzte' => $letzte, 'geburt' => $geburt, 'geschlecht' => 'm'];
$q = ['qualifikationen' => ['haut', 'ultraschall', 'aorta']]; $h = static fn(array $p, array $e = [], ?array $pk = null): array => array_column((new H($pk ?? $alle, $e + $q + ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*']], '2026-4', '2026-12-20'))->fuer($p), null, 'kennung');
$nur = static fn(string $muster, array $l): array => array_values(preg_grep($muster, array_keys($l)));

// ---- Darmkrebs-Beratung: eigene Ziffer nur bei der BKK, sonst sagt die Frage nach der GU, wo sie steckt
$regel = static fn(string $k, string $v): array => Regelwerk::fuerVertrag(array_column($alle['regeln'], null, 'kennung')[$k], V[$v]);
foreach (array_keys(V) as $v) check($nur('/darm/', $h($pat($v, '0000', '1965-03-01'))) === ($v === 'BKK' ? ['hzv-darm-beratung'] : []), "$v: Beratung zur Darmkrebs-Früherkennung");
foreach (['AOK' => 'In der 1790', 'EK' => 'in der 01732 enthalten', 'TK' => 'in der 01732 enthalten', 'BAHN' => 'in der 01732 enthalten', 'IKK' => 'mit der Pauschale abgegolten'] as $v => $w) check(str_contains($regel('hzv-gu', $v)['warum'], $w) && str_contains($regel('hzv-gu', $v)['warum'], 'Früherkennung von Darmkrebs'), "$v: $w");
check(str_contains($regel('hzv-gu-bkk', 'LKK')['warum'], 'in der 01732 enthalten') && str_contains($regel('hzv-gu-bkk', 'BKK')['warum'], 'eigene Leistung (01740)'), 'BKK und SVLFG');

// ---- Bauchschlagader: genau eine Frage, je Vertrag mit dem richtigen Weg
foreach (['AOK' => ['hzv-aok-aorta', ['1791A']], 'TK' => ['hzv-aorta', ['01747']], 'BAHN' => ['hzv-aorta', ['01747']], '' => ['ebm-aorta', ['01747', '01748']]] + array_fill_keys(['BKK', 'EK', 'IKK', 'LKK', 'BOSCH'], ['hzv-aorta-kv', ['01747', '01748']]) as $v => [$soll, $z]) {
    $x = $h($pat($v, $v === '' ? '03000' : '0000', '1955-01-01')); check($nur('/aorta/', $x) === [$soll] && $x[$soll]['ziffern'] === $z, "Aorta, $v: " . json_encode($nur('/aorta/', $x)));
    foreach (['1791A', '1791C', '01747', '01748'] as $alt) check(!in_array($soll, $nur('/aorta/', $h($pat($v, $v === '' ? '03000' : '0000', '1955-01-01', [$alt => ['2024-05']]))), true), "Aorta, $v: $alt schon abgerechnet, auch in einem früheren Vertrag");
    check($nur('/aorta/', $h($pat($v, $v === '' ? '03000' : '0000', '1955-01-01', [], ['geschlecht' => null]))) === [] && $nur('/aorta/', $h($pat($v, $v === '' ? '03000' : '0000', '1955-01-01', [], ['geschlecht' => 'w']))) === [] && $nur('/aorta/', $h($pat($v, $v === '' ? '03000' : '0000', '1965-01-01'))) === [], "Aorta, $v: Geschlecht nicht bekannt, Frau oder zu jung");
}
check(str_contains($regel('hzv-aorta-kv', 'BKK')['warum'], 'über die KV') && str_contains($regel('hzv-aorta', 'TK')['warum'], 'bezahlt dieser Vertrag'), 'der Weg steht dabei');
foreach (['TK' => 'hzv-aorta-ultraschall', '' => 'ebm-aorta-ultraschall'] as $v => $soll) { $p = $pat($v, ($v === '' ? '03000' : '0000') . ' 01747', '1955-01-01'); check($nur('/aorta/', $h($p)) === [$soll] && $nur('/aorta/', $h($p, ['qualifikationen' => ['haut']])) === [], "Ultraschall noch offen, nur mit Genehmigung: $soll"); }
$p = $pat('EK', '0000', '1955-01-01'); $p['faelle'][] = ['b' => 'ebm', 'v' => '', 'l' => [['2026-10-06', 1, ['01747'], 'persoenlich']]] + $p['faelle'][0]; check($nur('/aorta/', $h($p)) === ['hzv-aorta-kv-ultraschall'], 'Ersatzkasse, beraten über die KV');

// ---- AOK: 1790 schon vor der Untersuchung, jedes zweite Kalenderjahr
$z = static fn(string $v, string $geburt, array $letzte = [], array $e = []): array => ($h($pat($v, '0000', $geburt, $letzte), $e)[in_array($v, ['BKK', 'LKK'], true) ? 'hzv-gu-bkk' : 'hzv-gu'] ?? ['ziffern' => []])['ziffern'];
check($z('AOK', '1970-03-01') === ['01732', '1790', '01746'] && $z('AOK', '1985-03-01') === ['01732', '01746'] && $z('AOK', '1970-03-01', ['1790' => ['2025-02'], '01745' => ['2025-03']]) === ['01732'] && $z('AOK', '1970-03-01', ['1790' => ['2024-02']]) === ['01732', '1790', '01746'], 'nennt nur, was am selben Tag wirklich geht: ' . json_encode($z('AOK', '1970-03-01')));
check(!isset($h($pat('AOK', '0000', '1970-03-01', ['01732' => ['2025-02']]))['hzv-gu']) && $z('AOK', '1970-03-01', [], ['qualifikationen' => ['ultraschall']]) === ['01732', '1790'], 'zu früh: keine Frage; ohne Genehmigung kein Hautkrebs-Screening');
$d = static fn(string $ziffern, array $letzte): array => $nur('/zuschlag/', $h($pat('AOK', $ziffern, '1970-03-01', $letzte)));
check($d('01732', []) === ['hzv-gu-zuschlag'] && $d('01732', ['1790' => ['2025-11']]) === [] && $d('01732', ['1790' => ['2024-11']]) === ['hzv-gu-zuschlag'] && $d('01732 1790', ['1790' => ['2026-10', '2025-11']]) === ['hzv-gu-zuschlag-doppelt'] && $d('01732 1790', ['1790' => ['2026-10', '2024-11']]) === [], '1790 danach: ' . json_encode($d('01732', [])));

// ---- Hautkrebs-Screening: mit der Untersuchung eine Zeile, sonst für sich
foreach (['AOK' => 'hzv-aok-haut', 'TK' => 'hzv-haut', 'BAHN' => 'hzv-haut', 'BKK' => 'hzv-haut', 'LKK' => 'hzv-haut-jahr', 'EK' => 'hzv-ek-haut', 'IKK' => null, 'BOSCH' => null] as $v => $soll) {
    $gu = ['01732' => ['2026-02']]; check($nur('/haut/', $h($pat($v, '0000', '1980-03-01', $gu))) === ($soll === null ? [] : [$soll]) && $nur('/haut/', $h($pat($v, '0000', '1980-03-01', $gu), ['qualifikationen' => ['ultraschall']])) === [], "$v: nur mit Genehmigung");
    check($nur('/haut/', $h($pat($v, '0000', '1980-03-01', $gu + ['01745' => ['2025-02']]))) === (in_array($v, ['LKK', 'EK'], true) ? [$soll] : []), "$v: im letzten Jahr gemacht"); check($nur('/haut/', $h($pat($v, '0000', '1980-03-01', $gu + ['01746' => ['2026-02']]))) === [], "$v: in diesem Jahr gemacht");
    if (in_array($v, ['AOK', 'TK', 'BAHN', 'BKK'], true)) check($z($v, '1985-03-01') === ['01732', '01746'] && $nur('/haut/', $h($pat($v, '0000', '1985-03-01'))) === [], "$v: beides fällig, eine Zeile");
}
check($nur('/haut/', $h($pat('TK', '0000 01732', '1980-03-01'))) === [], 'TK: nicht im selben Quartal wie die 01732');

// ---- Beträge und Platz
foreach (['TK' => ['01745' => 30.19, '01746' => 24.94, '01747' => 9.79, '01748' => 14.8], 'BAHN' => ['01745' => 22.53, '01746' => 17.9, '01747' => 9.12, '01748' => 13.79], 'BKK' => ['01740' => 20.0, '01745' => 20.0, '01746' => 20.0]] as $v => $l) { $d1 = end(Pakete::alle($f)['hzv/BY/' . V[$v] . '/hausarzt'])['preise']; foreach ($l as $n => $b) check((float)end($d1[$n])['betrag'] === $b, "$v $n"); }
check(count($i = H::diagnoseAnfaenge($alle)) <= 300, 'Diagnosen mit allen Verträgen: ' . count($i)); check(count($alle['letzte']) <= 40 && in_array('1790', $alle['letzte'], true) && H::gedeckt(['01640'], '1640', 'ebm') && H::gedeckt(['01640'], '1640', 'hzv') && !H::gedeckt(['01640'], '1641', 'ebm') && H::pruefen($alle) === [], 'Platz in „letzte“: ' . count($alle['letzte']));
$nurKv = Regelwerk::hinweise(end(Pakete::alle($f)['bund/hausarzt']), null, [], $x); check($nurKv['gruppen']['aorta'] === ['01747', '01748'], 'ohne den Vertrag der AOK stehen dessen Ziffern nicht im Bund');
echo "Vorsorge je Vertrag: in Ordnung.\n";
