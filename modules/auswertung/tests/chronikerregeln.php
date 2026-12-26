<?php
declare(strict_types=1);
// Chronikerregeln: 03220 mit und ohne H, Hausarztwechsel, 4-3-2-1 überall gleich, Voraussetzungen der HZV-Verträge, Übersicht aus den Paketen. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{BescheidWerte, Chronikerregeln, ChronikerListe, Empfang, Einst, Gruppen, Nachmelden, Pakete, Patienten, Patientenhinweise as H, Preisliste, Pruefzeit, Quartal, Regelwerk, Zaehler, Zuschlaege};

$dir = einrichten(); praxis(); heute('2026-12-20'); $paket = Patienten::paket('2027-1'); $regel = array_column($paket['regeln'], null, 'kennung');
$o = '2026-10-05'; $n = '2026-11-10'; $D = [['E11.90', 'G']];
$fall = static fn(string $b, string $q, array $tage, array $d = [], string $v = ''): array => ['q' => $q, 'b' => $b, 'v' => $v, 'd' => $d, 'l' => array_map(static fn(string $t, string $z): array => [$t, 1, explode(' ', $z), 'persoenlich'], array_keys($tage), $tage), 'gesichert' => $d !== []] + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
/** Quartal => Ziffern beim ersten Kontakt */
$pat = static fn(array $je, array $mehr = [], string $b = 'ebm', string $v = '', array $d = [['E11.90', 'G']]): array => $mehr + ['nr' => '1', 'faelle' => array_map(static fn(string $q, string|array $z): array => $fall($b, $q, is_array($z) ? $z : [Quartal::beginn($q) => $z], $d, $v), array_keys($je), $je), 'hzv' => $v === '' ? [] : [[$v, 'aktiv', '2024-1']], 'letzte' => [], 'geburt' => '1960-05-10', 'geschlecht' => 'w'];
const WERK = ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*']];
$h = static fn(array $p, array $e = [], string $q = '2026-4', string $heute = '2026-12-20'): array => array_column((new H($paket, $e + WERK, $q, $heute))->fuer($p), null, 'kennung');
$chr = static fn(array $p, mixed ...$r): array => array_values(array_filter(array_keys($h($p, ...$r)), static fn(string $k): bool => str_contains($k, 'chroniker')));

// ---- Hausarztwechsel
$x = $h($pat(['2026-4' => '03000']))['ebm-chroniker-wechsel'];
check($x['ziffern'] === ['03220H'] && $x['grund'] === '66 Jahre, gesichert: E11.90 · in den letzten vier Quartalen zuerst da: 4. Quartal 2026 · offen: Chronikerpauschale (03220H)', 'Wechsel, ein Kontakt: ' . $x['grund']);
check($h($pat(['2026-4' => [$o => '03000', $n => '03230']]))['ebm-chroniker-wechsel']['ziffern'] === ['03220H', '03221H'], 'zweiter persönlicher Kontakt: auch 03221H');
check($chr($pat(['2026-4' => '03000', '2026-3' => '03000'])) === ['ebm-chroniker-wechsel'] && $chr($pat(['2026-4' => '03000', '2026-2' => '03000'])) === ['ebm-chroniker-wechsel'], 'erst seit zwei oder drei Quartalen hier');
check(!in_array('ebm-chroniker-wechsel', $chr($pat(['2026-4' => '03000', '2026-3' => '03000', '2026-2' => '03000'])), true) && in_array('ebm-chroniker-neu', $chr($pat(['2026-4' => '03000', '2026-3' => '03000', '2026-2' => '03000'])), true), 'schon drei eigene Quartale: die 03220 ohne H');
foreach ([['2026-1', 'vor drei Quartalen'], ['2025-4', 'vor einem Jahr']] as [$q, $was]) check($chr($pat(['2026-4' => '03000', $q => '03000'])) === [], "$was schon hier: nicht neu");
check($chr($pat(['2026-4' => '03000'], ['letzte' => ['01732' => ['2024-03']]])) === [], 'frühere Vorsorge hier: nicht neu');
// „Neu“ nur, wenn die Zahlen weit genug zurückreichen
foreach ([[['seit' => '2026-02'], 'Sicherung beginnt erst im Lauf des Jahres'], [['ab_quartal' => '2026-2'], 'Lieferung zu kurz'], [['seit' => null], 'Beginn unbekannt']] as [$e, $was]) check($chr($pat(['2026-4' => '03000']), $e) === [], "$was: still");
check($chr($pat(['2026-4' => '03000']), ['seit' => '2026-01']) === ['ebm-chroniker-wechsel'], 'vier Quartale genügen');
// Kurz nach dem Quartalsende gilt es auch für das vorige Quartal
check($chr($pat(['2026-4' => '03000']), ['ab_quartal' => '2026-1'], '2026-4', '2027-01-10') === ['ebm-chroniker-wechsel'], 'voriges Quartal bis zur Abgabe');
foreach ([[['geburt' => '2026-02-01'], 'Säugling'], [['geburt' => null], 'Alter unbekannt']] as [$m, $was]) check($chr($pat(['2026-4' => '03000'], $m)) === [], "$was: keine Frage nach dem Vorarzt");
check($chr($pat(['2026-4' => '03000'], [], 'ebm', '', [['E11.90', 'V']])) === [] && $chr($pat(['2026-4' => '03000'], [], 'ebm', '', [])) === [], 'nur mit gesicherter Dauerdiagnose');
check($chr($pat(['2026-4' => '03000 03230', '2026-3' => '03100'])) === [], 'Versorgungspauschale im Vorquartal');

// ---- Mit H, ohne H, beides
check($chr($pat(['2026-4' => '03000 03220H'])) === [] && $chr($pat(['2026-4' => [$o => '03000 03220H', $n => '03221H']])) === [], 'mit H: keine Frage nach den Kontakten');
check($chr($pat(['2026-4' => '03000 03220'])) === ['ebm-chroniker-h-fehlt'], 'neu und ohne H: eine Frage, nicht zwei: ' . json_encode($chr($pat(['2026-4' => '03000 03220']))));
check($chr($pat(['2026-4' => [$o => '03000 03220', $n => '03230']])) === ['ebm-chroniker-h-fehlt'], 'erst das H klären, dann die 03221');
check($chr($pat(['2026-4' => '03000 03220']), ['seit' => '2026-08']) === ['ebm-chroniker-kontakte'], 'nicht sicher neu: die allgemeine Frage');
check($chr($pat(['2026-4' => '03000 03220', '2025-4' => '03000'])) === ['ebm-chroniker-kontakte'] && $chr($pat(['2026-4' => '03000 03220'], ['geburt' => '2026-02-01'])) === [], 'lange hier mit wenigen Kontakten; Säuglinge sind ausgenommen');
check($chr($pat(['2026-4' => [$o => '03000 03220H', $n => '03220']])) === ['ebm-chroniker-h-doppelt'] && $chr($pat(['2026-4' => [$o => '03000 03220 03221', $n => '03221H']]))[0] === 'ebm-chroniker-h-doppelt', 'mit und ohne H nie zusammen');
$x = $h($pat(['2026-4' => '03000 03220H', '2026-3' => '03000 03220H', '2026-2' => '03000 03220H']))['ebm-chroniker-h-drei']; check($x['wichtigkeit'] === 4 && $x['art'] === 'chroniker' && $x['ziffern'] === [], 'drittes Quartal in Folge: ruhig und nur in der Liste');
check($chr($pat(['2026-4' => '03000', '2026-3' => '03000 03220H'])) === ['ebm-chroniker-h-weiter'] && $chr($pat(['2026-4' => '03000', '2026-3' => '03000 03220H', '2026-2' => '03000 03220H'])) === ['ebm-chroniker-fehlt'], 'nächstes Quartal: H bleibt, bis die eigenen Kontakte reichen');
$x = $h($pat(['2026-4' => [$o => '03000 03220H', $n => '03230']])); check($x['ebm-chroniker-zwei-h']['ziffern'] === ['03221H'] && !isset($x['ebm-chroniker-zwei']), 'zweiter Kontakt mit H');
// Noch nicht da: kein „noch ein Kontakt für drei von vier“, wenn die Kontakte beim Vorarzt mitzählen
check($chr($pat(['2026-3' => '03000 03220H', '2026-2' => '03000 03220H'])) === ['chroniker-kontakt-h'] && $chr($pat(['2026-3' => '03000 03220', '2026-2' => '03000 03220'])) === ['chroniker-kontakt-drei'], 'noch nicht da, mit und ohne H');

// ---- Ab dem vierten Quartal kein H mehr (gezählt ab dem ersten eigenen Kontakt über die KV)
$H = '03000 03220H'; $x = $h($pat(['2026-4' => $H, '2026-2' => $H, '2026-1' => $H]));
$p = $pat(['2026-4' => $H, '2026-2' => $H, '2026-1' => $H]); check($chr($p) === ['ebm-chroniker-h-laenger'] && $x['ebm-chroniker-h-laenger']['art'] === 'gestrichen' && $x['ebm-chroniker-h-laenger']['ziffern'] === ['03220H'] && $x['ebm-chroniker-h-laenger']['grund'] === 'über die KV hier mindestens seit dem 1. Quartal 2026', 'viertes Quartal, Kontakte reichen: ' . json_encode($x));
$p = $pat(['2026-4' => [$o => $H, $n => '03230'], '2026-1' => $H]); $x = $h($p); check($chr($p) === ['ebm-chroniker-h-wenig'] && str_contains($x['ebm-chroniker-h-wenig']['warum'], 'auch die Ziffer ohne H nicht'), 'viertes Quartal, Kontakte reichen nicht: gesagt, und keine 03221H: ' . json_encode(array_keys($x)));
check($chr($pat(['2026-4' => $H, '2026-3' => $H, '2026-2' => $H, '2026-1' => $H, '2025-4' => $H])) === ['ebm-chroniker-h-laenger'] && $chr($pat(['2026-4' => $H, '2025-4' => $H])) === ['ebm-chroniker-h-wenig'], 'fünftes Quartal ebenso');
foreach ([['2026-1' => $H], ['2026-3' => $H, '2025-4' => $H]] as $je) check($chr($pat(['2026-4' => '03000'] + $je)) === [], 'H wird ab dem vierten Quartal nicht mehr vorgeschlagen');
check($chr($pat(['2026-4' => '03000', '2026-3' => $H, '2026-1' => $H])) === ['ebm-chroniker-fehlt'], 'eigene Kontakte reichen: die normale 03220'); check($chr($pat(['2026-4' => '03000', '2026-2' => $H])) === ['ebm-chroniker-h-weiter'], 'drittes Quartal: H noch möglich');
check($chr($pat(['2026-4' => $H, '2026-3' => $H])) === [] && $chr($pat(['2026-4' => $H, '2026-2' => $H])) === [], 'zweites und drittes Quartal mit H: still');
// Aus der eigenen HZV zurück: Die Kontakte dort zählen nicht wie eigene, das H bleibt richtig, bis drei Quartale bei der KV zusammen sind
$zurueck = static function (array $kv, array $hz) use ($pat, $fall, $D): array { $p = $pat($kv); foreach ($hz as $q) $p['faelle'][] = $fall('hzv', $q, [Quartal::beginn($q) => '0000 0003'], $D, 'TK_HZV'); return $p; };
check($chr($zurueck(['2026-4' => $H], ['2026-3', '2026-2', '2026-1'])) === [] && $chr($zurueck(['2026-4' => $H, '2026-1' => $H], ['2025-4'])) === [], 'aus der HZV zurück: keine Frage zum H'); check($chr($zurueck(['2026-4' => $H, '2026-3' => $H, '2026-1' => $H], ['2025-4'])) === ['ebm-chroniker-h-laenger'], 'nach drei Quartalen bei der KV schon');
// Vertretung: keine Frage nach dem H
$p = $pat(['2026-4' => '03000 03220']); $p['faelle'][0]['schein'] = 'vertretung'; check($chr($p) === ['ebm-chroniker-kontakte'], 'Vertretung, ohne H: nur die Kontakte'); $p = $pat(['2026-4' => $H, '2026-2' => $H, '2026-1' => $H]); $p['faelle'][0]['schein'] = 'vertretung'; check($chr($p) === [], 'Vertretung mit H: still');
// H nur an einer der beiden Ziffern
foreach ([['03000 03220', '03221H'], ['03000 03220H', '03221']] as [$a, $b]) foreach ([[], ['2025-4' => '03000']] as $je) check($chr($pat(['2026-4' => [$o => $a, $n => $b]] + $je)) === ['ebm-chroniker-h-doppelt'], "teils mit H: $a, $b");
check($chr($pat(['2026-4' => '03000 03220', '2025-4' => '03000'], ['geburt' => null])) === ['ebm-chroniker-kontakte'], 'Geburtsdatum unbekannt: weiter gefragt');
check($chr($pat(['2026-3' => $H, '2026-2' => $H, '2026-1' => $H])) === ['chroniker-kontakt-drei'] && $chr($pat(['2026-3' => $H, '2026-1' => $H])) === ['chroniker-kontakt-drei'], 'noch nicht da, eigene Kontakte reichen dann: Erinnerung wie ohne H');
// Nach einer langen Pause sieht der Patient genauso aus wie ein neuer: Die Frage behauptet nichts und nennt die Grenze samt 03100 beim Vorarzt
foreach (['ebm-chroniker-wechsel', 'ebm-chroniker-h-fehlt'] as $k) check(!str_contains($regel[$k]['frage'] . $regel[$k]['kurz'], 'Neu hier') && str_contains($regel[$k]['frage'], '(wieder)') && str_contains($regel[$k]['warum'], 'im vorigen Quartal die 03100'), "$k: nicht als neu ausgegeben");
check(str_contains($regel['ebm-chroniker-wechsel']['warum'], 'länger nicht da') && str_contains(Regelwerk::chroniker()['']['besonderheit'], 'andere Praxis') && str_contains(Regelwerk::chroniker()['']['besonderheit'], 'vierten Quartal'), 'Pause, 03100 und Dauer des H erklärt');

// ---- Alle anderen Regeln behandeln 03220H wie 03220
foreach ([['2026-4' => '03000 03220%s', '2026-3' => '03000', '2026-2' => '03000'], ['2026-4' => '03000 03220%s 35111', '2026-3' => '03000', '2026-2' => '03000'], ['2026-4' => '03000 03221%s', '2026-3' => '03000', '2026-2' => '03000'], ['2026-4' => '03370 03220%s', '2026-3' => '03000', '2026-2' => '03000'], ['2026-4' => '03000 03220%s 03222', '2026-3' => '03000', '2026-2' => '03000'], ['2026-4' => '03100 03220%s', '2026-3' => '03000', '2026-2' => '03000']] as $je) {
    [$a, $b] = array_map(static fn(string $z): array => array_values(array_diff(array_keys($h($pat(array_map(static fn(string $l): string => sprintf($l, $z), $je)))), ['ebm-chroniker-h-drei'])), ['', 'H']); check($a === $b, 'gleich mit und ohne H: ' . json_encode([$je, array_diff($a, $b), array_diff($b, $a)]));
}
foreach (['03220', '03221'] as $z) {
    check(H::norm($z . 'H', 'ebm') === $z && Pruefzeit::minuten([['ziffer' => $z . 'H', 'anzahl' => 3]], '2026-4') === Pruefzeit::minuten([['ziffer' => $z, 'anzahl' => 3]], '2026-4') && Pruefzeit::minuten([['ziffer' => $z, 'anzahl' => 3]], '2026-4')[0] > 0, "$z: Prüfzeit");
    check((new Zaehler([['ziffer' => $z . 'H', 'anzahl' => 2, 'summe' => 5], ['ziffer' => $z, 'anzahl' => 1, 'summe' => 3]]))->n([$z]) === 2 + 1, "$z: Zähler"); check(Preisliste::regel('ebm', '', $z . 'H', '2026-4') === Preisliste::regel('ebm', '', $z, '2026-4'), "$z: Betrag");
}
check((new Zaehler([['ziffer' => '03220H', 'anzahl' => 2, 'summe' => 5]]))->n(['03220-03222']) === 2, 'Gruppe Chroniker zählt das H mit');
// Bescheid: nennt er nur die 03220, zählt die eigene 03220H dort mit; nennt er beide, bleiben sie getrennt. Impfungen mit Buchstaben sind eigene Ziffern
$z = (new ReflectionClass(Zuschlaege::class))->newInstanceWithoutConstructor(); $eigen = [['ziffer' => '03220', 'anzahl' => 90, 'summe' => 900], ['ziffer' => '03220H', 'anzahl' => 10, 'summe' => 100], ['ziffer' => '89112', 'anzahl' => 1, 'summe' => 7], ['ziffer' => '89112Y', 'anzahl' => 1, 'summe' => 5]];
(function () use ($eigen): void { $this->zeilen = ['ebm' => $eigen]; $this->ergebnis = ['kv' => ['posten' => []]]; })->call($z);
$kv = static fn(array $l): array => array_map(static fn(array $y): array => [$y['n'], $y['en']], array_column(BescheidWerte::kv(array_map(static fn(string $g, int $n): array => [$g, 0, $n, 0, 0], array_keys($l), $l), $z), null, 'name'));
$x = $kv(['03220' => 100, '89112' => 1]); check($x['03220'] === [100, 100] && !isset($x['03220H']) && $x['89112Y'] === [null, 1], 'Bescheid ohne H: ' . json_encode($x)); $x = $kv(['03220' => 90, '03220H' => 10]); check($x['03220'] === [90, 90] && $x['03220H'] === [10, 10], 'Bescheid mit H');

// ---- 4-3-2-1 überall derselbe Satz
$satz = Regelwerk::chroniker()['']['kontakte']; check(str_contains($satz, 'vier Quartalen') && str_contains($satz, 'drei davon') && str_contains($satz, 'zwei davon persönlich') && str_contains($satz, 'Video') && str_contains($satz, 'jetzt ein persönlicher'), 'der Satz selbst');
foreach (['ebm-chroniker-fehlt', 'ebm-chroniker-neu', 'ebm-chroniker-kontakte', 'chroniker-kontakt-drei'] as $k) check(str_contains($regel[$k]['warum'], $satz), "$k erklärt es genauso");
check(str_contains($regel['ebm-chroniker-kontakte']['warum'], Chronikerregeln::satz()), 'mit denselben Ausnahmen'); foreach (['Wechsel des Hausarztes', 'dokumentieren', 'Neugeborene und Säuglinge', '03100', 'zwei Quartale zuvor'] as $w) check(str_contains(Chronikerregeln::satz(), $w), "Ausnahme: $w");

// ---- HZV: kein H, keine vier Quartale, je Vertrag die Voraussetzung aus der Anlage 3
$vertraege = array_map('strval', array_keys(Pakete::vertraege('BY', 'hausarzt'))); check(count($vertraege) === 8, 'acht Verträge');
foreach ($vertraege as $v) {
    $d = Pakete::zum(Pakete::alle()["hzv/BY/$v/hausarzt"], '2026-4'); check(Chronikerregeln::gueltig($d['chronikerregel'] ?? null, $d['quellen']) && $d['chronikerregel']['quelle'] === 'anlage', "$v: Voraussetzung mit Quelle"); check($d['chronikerregel'] === Pakete::zum(Pakete::alle()["hzv/BY/$v/hausarzt"], '2027-1')['chronikerregel'], "$v: gilt 2027 weiter");
    foreach ($d['regeln'] as $r) if (str_contains($r['kennung'], 'chroniker')) check(!preg_match('/0322[01]H|mit H\b|drei von vier/u', $r['frage'] . $r['warum'] . implode(' ', $r['um'] ?? [])) && !isset($r['wenn']['zusatz']) && !isset($r['wenn']['quartale_mit_kontakt_min']), "$v {$r['kennung']}: kein H und keine vier Quartale");
}
$dauer = [['J44.80', 'G']]; $hz = static fn(string $v, array $je): array => $h($pat($je, [], 'hzv', $v, [['J44.80', 'G']]));
foreach (['TK_HZV', 'BKK_BAHN_HZV', 'SI_IKK_HZV', 'BKK_BY_HZV', 'EK_BY_HZV'] as $v) {
    $x = $hz($v, ['2026-4' => '0000', '2026-3' => '0000', '2026-2' => '0000']); check(($x['hzv-chroniker-neu']['ziffern'] ?? null) === ['0003'], "$v: ein Kontakt und gesicherte Dauerkrankheit: 0003 möglich");
    check(!isset($hz($v, ['2026-4' => '0000 0003', '2026-3' => '0000', '2026-2' => '0000'])['hzv-chroniker-neu']), "$v: 0003 steht schon da");
    check(!isset($hz($v, ['2026-4' => '0000', '2026-3' => '0000 0003', '2026-2' => '0000'])['hzv-chroniker-neu']) && isset($hz($v, ['2026-4' => '0000', '2026-3' => '0000 0003', '2026-2' => '0000'])['hzv-chroniker-fehlt']), "$v: war schon einmal da: die andere Frage");
}
// AOK: zwei Kontakte, einen ersetzen zwei Hausbesuche der VERAH
$aok = 'AOK_BY_HZV'; $je = static fn(array $tage): array => $hz($aok, ['2026-4' => $tage, '2026-3' => '0000', '2026-2' => '0000']); $z1 = '2026-12-01'; $da = static fn(array $tage): bool => isset($je($tage)['hzv-chroniker-neu-aok']);
$ohneArt = static function (array $tage) use ($pat, $h, $aok): bool { $p = $pat(['2026-4' => $tage, '2026-3' => '0000 0003', '2026-2' => '0000'], [], 'hzv', $aok, [['J44.80', 'G']]); foreach ($p['faelle'] as &$f) foreach ($f['l'] as &$l) unset($l[3]); return isset($h($p)['hzv-chroniker-aok']); };
check(!$da([$o => '0000']) && $da([$o => '0000', $n => '03230']), 'AOK: ein Kontakt reicht nicht'); check($ohneArt([$o => '0000', $n => '1417', $z1 => '1417']) && !$ohneArt([$o => '0000', $n => '1417']) && !$ohneArt([$n => '1417', $z1 => '1417']), 'AOK: zwei VERAH-Besuche ersetzen einen Kontakt, nicht beide');
foreach ([[1, 2, true], [1, 1, false], [2, 0, true], [0, 2, false]] as [$a, $b, $soll]) { $l = []; for ($i = 0; $i < $a; $i++) $l['2026-04-0' . ($i + 6)] = '0000'; for ($i = 0; $i < $b; $i++) $l['2026-05-0' . ($i + 4)] = '1417'; check(Nachmelden::verlangt($aok, 'p3', '2026-2', ['faelle' => [$fall('hzv', '2026-2', $l, $D, $aok)]])['genug'] === $soll, "AOK, abgelehnte Pauschale: $a Kontakte, $b VERAH-Besuche"); }
// AOK: Die Diagnose muss schon im Vorquartal gesichert sein, zwei andere Quartale genügen nicht
$p = $pat(['2026-4' => [$o => '0000', $n => '03230'], '2026-3' => '0000', '2026-2' => '0000', '2026-1' => '0000'], [], 'hzv', $aok, $dauer); check(in_array('hzv-chroniker-neu-aok', $chr($p), true), 'AOK: Diagnose durchgehend'); $p['faelle'][1]['d'] = []; $p['faelle'][1]['gesichert'] = false; check(!in_array('hzv-chroniker-neu-aok', $chr($p), true), 'AOK: Diagnose fehlt im Vorquartal');
foreach (['hzv-chroniker-aok', 'hzv-chroniker-neu-aok'] as $k) check(!str_contains($regel[$k]['frage'], 'Zwei'), "$k: keine falsche Zahl, wenn VERAH-Besuche zählen");
// Eingeschriebene bekommen nie die Chronikerfragen der KV, auch nicht mit KV-Ziffern
foreach ($vertraege as $v) foreach (['03000', '03000 03220', '03000 03220H'] as $zi) check(!array_filter($chr($pat(['2026-4' => $zi], ['hzv' => [[$v, 'aktiv', '2024-1']]])), static fn(string $k): bool => str_starts_with($k, 'ebm-') || str_starts_with($k, 'chroniker-kontakt-')), "$v mit $zi: keine Chronikerfrage der KV");
// 03220H und 03221H gehören dort zum Ziffernkranz
foreach ($vertraege as $v) { if (Pakete::kranz('BY', $v, '2026-4') === null) continue;      // Bosch BKK und SVLFG: Ziffernkranz noch nicht als Daten
    [$a, $b] = [Nachmelden::kranz($v, '2026-4', ['03220H', '03221H']), Nachmelden::kranz($v, '2026-4', ['03220', '03221'])]; check($a['fremd'] === [] && $a['kv'] === [] && str_replace(['03220H', '03221H'], ['03220', '03221'], $a['text']) === $b['text'], "$v: Kranz mit H wie ohne: " . $a['text']); check(isset($h($pat(['2026-4' => '03220H'], ['hzv' => [[$v, 'aktiv', '2024-1']]]))['hzv-kranz-kv']), "$v: 03220H bei der KV fällt auf"); }

// ---- Übersicht aus den Paketen
$t = Chronikerregeln::karte(); foreach (Regelwerk::chroniker() as $k => $x) foreach (['kontakte', 'diagnose', 'stelle'] as $f) check(str_contains($t, PraxisherzAuswertung\Ansicht::h($x[$f])), "Übersicht $k: $f"); check(str_starts_with($t, '<details') && !str_contains($t, '<details class="how aw-kein-druck" id="chronikerregeln" open') && substr_count($t, '<tr>') === count(Regelwerk::chroniker()) + 2, 'zugeklappt, je Vertrag eine Zeile und eine für die 03100');
$vor = count(Regelwerk::chroniker()); Einst::setzen('vertraege', ['TK_HZV']); $l = array_keys(Regelwerk::chroniker()); check($l === ['', 'TK'] || count($l) <= $vor, 'nur die benutzten Verträge: ' . json_encode($l)); Einst::setzen('vertraege', null);
foreach ([['kontakte' => ''], ['quelle' => 'gibt_es_nicht'], ['stelle' => null], ['unsinn' => 1], ['dazu' => [['quelle' => 'anlage']]]] as $x) check(!Chronikerregeln::gueltig($x + ['kontakte' => 'a', 'diagnose' => 'b', 'quelle' => 'anlage', 'stelle' => 'S. 1'], ['anlage' => []]), 'beanstandet: ' . json_encode($x));
foreach ([['zusatz' => ['ziffern' => ['03220'], 'buchstabe' => 'h', 'wie' => 'mit']], ['zusatz' => ['ziffern' => [], 'buchstabe' => 'H', 'wie' => 'mit']], ['zusatz' => ['ziffern' => ['03220'], 'buchstabe' => 'H', 'wie' => 'beides', 'vorher' => true]], ['neu_hier' => 1], ['quartale_hier_min' => 6], ['quartale_hier_max' => 0], ['alter_offen' => false], ['kontakt_ersatz' => ['ziffern' => ['1417'], 'anzahl' => 2]]] as $x) {
    $p = $paket; $i = array_search('ebm-chroniker-kontakte', array_column($p['regeln'], 'kennung'), true); $p['regeln'][$i]['wenn'] = $x + $p['regeln'][$i]['wenn']; check(H::pruefen($p) !== [], 'falsche Bedingung beanstandet: ' . json_encode($x));
}

// ---- In der Liste
file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); $k = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_verzeichnis("$dir/patienten");
$leute = aw_patienten('2026-12-18'); $leute[] = ['nr' => '71001', 'faelle' => [$fall('ebm', '2026-3', ['2026-07-06' => '03000 03220H'], $D)], 'dauer' => $D, 'letzte' => new stdClass(), 'hzv' => []]; $leute[] = ['nr' => '71002', 'faelle' => [$fall('ebm', '2026-4', [$o => '03000 03220H'], $D), $fall('ebm', '2026-3', ['2026-07-06' => '03000 03220H'], $D), $fall('ebm', '2026-2', ['2026-04-06' => '03000 03220H'], $D)], 'dauer' => $D, 'letzte' => new stdClass(), 'hzv' => []];
$ag = static fn(array $in): array => Empfang::antwort($k, '0123456789abcdef', ['marke' => '', 'hinweise' => '0123456789abcdef', 'hinweise_marke' => ''], $in + ['lieferung' => 'hinweise']);
$a = $ag(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => '']); check($ag(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, '2026-12-19T20:00:00Z')[0], $a, 1, 1)])['fertig'], 'Lieferung angekommen');
$c = array_map(static fn(array $l): array => array_column($l, 'nr'), ChronikerListe::gruppen($k, '2026-4')); check(in_array('71001', $c['kontakt'], true) && in_array('71001', $c['weg'], true) && in_array('71002', $c['pruefen'], true), 'Gruppen mit H: ' . json_encode($c));
$s = ChronikerListe::zeigen($k, '2026-4', ['g' => 'pruefen']); check(str_contains($s, 'id="chronikerregeln"') && str_contains($s, PraxisherzAuswertung\Ansicht::h($satz)) && str_contains($s, 'Braucht es das H noch?'), 'Übersicht bei der Liste'); check(!str_contains(json_encode(PraxisherzAuswertung\Pruefliste::regeln($k, '2026-4')), 'h-drei'), 'der ruhige Hinweis steht nur in der Liste');
echo "Chronikerregeln: in Ordnung.\n";
