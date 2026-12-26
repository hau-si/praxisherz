<?php
declare(strict_types=1);
// Preisliste: geprüfte Regel vor T2med, eigene Beträge nur für Lücken, Schätzung der GOÄ getrennt, nichts doppelt, gespeicherte Zahlen unverändert. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Abgleich, Ansicht, Einlesen, Einst, Export, Gruppen, Kennzahlen, Pakete, Preise, Preishinweis, Preisliste, Speicher, Vergleich, Zahl, Zuschlaege};

einrichten(); praxis(); heute('2026-12-20');
const E = Zahl::EURO; const BKK = 'BKK_BY_HZV_S15';
/** @param list<array{0:string,1:string,2:int,3:float,4:int,5?:string}> $zeilen Vertrag, Ziffer, Anzahl, Betrag laut T2med, ohne Betrag, Abrechnungsart */
function speichern(string $q, string $b, array $zeilen, string $quelle = 'sicherung'): int {
    Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ?', [$q, $b]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,?,1,'x',?,?,?,'',1,?,?,'',?)",
        [$q, $b, time(), '2026-12-19', $p = bin2hex(random_bytes(8)), count($zeilen), (int)round(array_sum(array_column($zeilen, 3)) * E), $quelle, $p, array_sum(array_column($zeilen, 4))]);
    $id = (int)Speicher::pdo()->lastInsertId();
    foreach ($zeilen as $z) Speicher::tun('INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,?,?,?,?,0,?)', [$id, $z[0], $z[1], $z[5] ?? '', '', $z[2], (int)round($z[3] * E), $z[4]]);
    return $id;
}
$art = static function (string $q, string $b): array { $a = []; foreach (Preisliste::zeilen(Einlesen::aktiv($q, $b)) as $z) $a[$z['ziffer']] = [$z['art'], round($z['summe'] / E, 2), $z['offen']]; return $a; };
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'betraege', 'aerzte', 'admin'], true);

// ---- Regel vor T2med, je Vertrag, Ziffer und Quartal
speichern('2026-4', 'hzv', [[BKK, '0000', 90, 0, 0], [BKK, '01731', 3, 0, 3], [BKK, '1731', 2, 28.38, 0], [BKK, '1450', 4, 10, 2], [BKK, '35100', 5, 100, 0], [BKK, '35110', 6, 0, 6], [BKK, '1790', 2, 0, 2], [BKK, '89111', 7, 0, 7], ['BKK_BAHN_HZV', '89111', 2, 0, 2], ['AOK_BY_HZV_S15', '35100', 8, 0, 8]]);
$a = []; foreach (Preisliste::zeilen(Einlesen::aktiv('2026-4', 'hzv')) as $z) $a[Gruppen::stamm($z['vertrag']) . ' ' . $z['ziffer']] = [$z['art'], round($z['summe'] / E, 2), $z['offen']];
check($a == ['BKK_BY_HZV 0000' => ['', 0.0, 0], 'BKK_BY_HZV 01731' => ['ergaenzt', 60.0, 0], 'BKK_BY_HZV 1731' => ['anders', 40.0, 0], 'BKK_BY_HZV 1450' => ['ergaenzt', 20.0, 0], 'BKK_BY_HZV 35100' => ['anders', 0.0, 0], 'BKK_BY_HZV 35110' => ['enthalten', 0.0, 0],
    'BKK_BY_HZV 1790' => ['enthalten', 0.0, 0], 'BKK_BY_HZV 89111' => ['', 0.0, 7], 'BKK_BAHN_HZV 89111' => ['ergaenzt', 21.2, 0], 'AOK_BY_HZV 35100' => ['', 0.0, 8]], 'HZV im 4. Quartal 2026: ' . json_encode($a));
$b = Preisliste::werten('hzv', '2026-4', array_map(static fn(array $x): array => array_combine(['vertrag', 'ziffer', 'anzahl', 'summe', 'offen'], $x), [[BKK, '1400', 72, 0, 0], [BKK, '1400', 2, 0, 2], ['TK_HZV', '1400', 3, 0, 0]])); check(array_column($b, 'summe') === [2304 * E, 64 * E, 0] && array_column($b, 'offen') === [0, 0, 0], 'Besuchskomplex 1400 nur bei der BKK: ' . json_encode($b));
speichern('2026-3', 'hzv', [[BKK, '01731', 3, 0, 3], [BKK, '35100', 2, 0, 2], [BKK, '1790', 1, 10, 0]]); check($art('2026-3', 'hzv') == ['01731' => ['ergaenzt', 42.57, 0], '35100' => ['', 0.0, 2], '1790' => ['', 10.0, 0]] && array_column(Preisliste::zeilen(Einlesen::aktiv('2026-3', 'hzv')), 'dazu', 'ziffer')['35100'], 'Quartal davor: Preise von damals; Psychosomatik hat eine Obergrenze und steht unter „Zuschläge“');
speichern('2023-3', 'hzv', [[BKK, '01731', 3, 0, 3], [BKK, '35100', 2, 30, 0]]); check($art('2023-3', 'hzv') == ['01731' => ['', 0.0, 3], '35100' => ['', 30.0, 0]], 'ohne geprüfte Regel gilt T2med');
Einst::vertraegeSetzen(['AOK_BY_HZV']); check($art('2026-3', 'hzv')['01731'][0] === '', 'Vertrag nicht gewählt: keine Regel'); Einst::setzen('vertraege', []);

// ---- KV: Wegepauschalen aus dem Regelstand, nie zusätzlich unter „Zuschläge“
speichern('2026-4', 'ebm', [['', '03000', 100, 1600, 0], ['', '01410', 5, 135, 0], ['', '40220', 5, 0, 5], ['', '40222V', 1, 9, 0], ['', '89114', 3, 0, 3]]);
check($art('2026-4', 'ebm') == ['03000' => ['', 1600.0, 0], '01410' => ['', 135.0, 0], '40220' => ['ergaenzt', 24.2, 0], '40222V' => ['anders', 9.56, 0], '89114' => ['', 0.0, 3]], 'KV: ' . json_encode($art('2026-4', 'ebm')));
$z = new Zuschlaege('2026-4'); check(!in_array('40220', array_column($z->ergebnis['kv']['posten'], 'ziffer'), true), 'Wegepauschale kommt nicht noch einmal dazu'); $g = $z->gesamt()['ebm']; check($g['datei'] === (int)round(1768.76 * E) && $g['ergaenzt'] === (int)round(24.76 * E), 'Gesamtschätzung');
Einst::setzen('betraege', ['40220' => ['2026-4' => '5,00']]); check($art('2026-4', 'ebm')['40220'] === ['eigen', 25.0, 0], 'eigener Betrag des Regelstands gilt weiter'); Einst::weg('betraege');
speichern('2027-1', 'ebm', [['', '40220', 5, 0, 5]]); check($art('2027-1', 'ebm')['40220'] === ['', 0.0, 5] && in_array('40220', array_column((new Zuschlaege('2027-1'))->ergebnis['kv']['posten'], 'ziffer'), true), 'Näherung ist keine geprüfte Regel: bleibt unter „Zuschläge“'); Speicher::tun("DELETE FROM einlesungen WHERE quartal = '2027-1'");

// ---- Überall dieselbe Summe, gespeichert bleibt T2med
$k = Kennzahlen::quartal('2026-4'); check($k['w']['kv'] === (int)round(1768.76 * E) && $k['art']['kv'] === '+', 'Übersicht mit ergänzten Beträgen; es fehlt noch einer');
$w = new Vergleich('2026-4', new Gruppen()); check($w->finde('ebm', '', '40220', '')['summe'] === (int)round(24.2 * E) && $w->finde('ebm', '', '40220', '')['art'] === 'ergaenzt' && Vergleich::verlauf('ebm', '', '40220', '')[0]['summe'] === (int)round(24.2 * E), 'Ziffern und Verlauf');
check(Speicher::zahl("SELECT summe FROM zeilen WHERE ziffer = '40220'") === 0 && (int)Einlesen::aktiv('2026-4', 'ebm')['summe'] === 1744 * E, 'gespeichert ist, was T2med nennt');
check(Preise::ziffer('hzv', '35100', 'BKK_BY_HZV') === null && Preise::ziffer('hzv', '01731', 'BKK_BY_HZV') === 20 * E && Preise::ziffer('ebm', '40220') === (int)round(4.84 * E), 'Durchschnitt: geprüfte Regel geht vor');

// ---- Datei: Dieselben Regeln, auch wenn dort 0 € steht
speichern('2026-4', 'ebm', [['', '40220', 5, 0, 0], ['', '89114', 3, 0, 0]], 'datei'); check($art('2026-4', 'ebm') == ['40220' => ['ergaenzt', 24.2, 0], '89114' => ['', 0.0, 0]], 'Datei');

// ---- Eigene Beträge: nur für Lücken, ab einem Quartal
speichern('2026-4', 'ebm', [['', '89114', 3, 0, 3], ['', '03000', 10, 160, 0]]);
check(array_column(Preisliste::fehlend(), 'z') === ['89111', '89114'], 'was in den Einstellungen als offen steht'); Preisliste::speichern('ebm', '89114', '8,50', '2026-4'); Preisliste::speichern('hzv|BKK_BY_HZV', '89111', '10', '2026-4'); Preisliste::speichern('ebm', '03000', '99', '2026-4');
check($art('2026-4', 'ebm') == ['89114' => ['eigen', 25.5, 0], '03000' => ['', 160.0, 0]] && Preisliste::fehlend() === [], 'eigener Betrag nur, wo T2med keinen kennt');
check(array_values(array_filter(Preisliste::zeilen(Einlesen::aktiv('2026-4', 'hzv')), static fn(array $z): bool => $z['ziffer'] === '89111' && $z['art'] === 'eigen'))[0]['summe'] === 70 * E, 'eigener Betrag je Vertrag');
Preisliste::speichern('ebm', '89114', '9', '2026-3'); check($art('2026-4', 'ebm')['89114'][1] === 25.5, 'der jüngere Betrag gilt'); Preisliste::loeschen('ebm||89114', '2026-4'); check($art('2026-4', 'ebm')['89114'][1] === 27.0, 'gelöscht: der davor gilt');
foreach ([['ebm', '40220', '5', '2026-4'], ['hzv|FREMD', '89111', '5', '2026-4'], ['goae', '1', '5', '2026-4'], ['ebm', 'abc', '5', '2026-4'], ['ebm', '89114', '0', '2026-4'], ['ebm', '89114', 'x', '2026-4'], ['ebm', '89114', '5', '2030-1']] as $x) scheitert(static fn() => Preisliste::speichern(...$x), implode(' ', $x));
scheitert(static fn() => Preisliste::loeschen('ebm||1', '2026-4'), 'nicht da');

// ---- GOÄ: Schätzung nie in der Summe
check([Preisliste::goae('1'), Preisliste::goae('250'), Preisliste::goae('3501'), Preisliste::goae('3562.H1'), Preisliste::goae('3562H1'), Preisliste::goae('3562'), Preisliste::goae('A'), Preisliste::goae('IGEL1')] === [(int)(10.72 * 100) * 10_000_000, 420 * 10_000_000, 402 * 10_000_000, 268 * 10_000_000, 268 * 10_000_000, 268 * 10_000_000, 408 * 10_000_000, null], 'üblicher Satz: 2,3 | 1,8 | 1,15 | Zuschlag einfach');
speichern('2026-4', 'goae', [['', '1', 100, 0, 100, 'PRIVAT'], ['', '5', 10, 107.2, 0, 'PRIVAT'], ['', 'EIGEN', 2, 0, 2, 'IGEL']]); check(Kennzahlen::quartal('2026-4')['w']['privat'] === (int)round(107.2 * E), 'Umsatz ohne Schätzung');
$h = glatt(Preishinweis::karte(['goae' => Einlesen::aktiv('2026-4', 'goae')])); check(str_contains($h, 'Beträge unvollständig') && str_contains($h, 'Noch nicht berechnet') && str_contains($h, 'Geschätzt etwa 1.072 €') && str_contains($h, 'Bei 2 Leistungen ist keine') && !str_contains($h, 'Kein Preis bekannt'), 'GOÄ: ' . strip_tags($h));

// ---- Hinweis: je Vertrag, ergänzt und anders getrennt
Einst::weg('preise'); $h = glatt(Preishinweis::karte(['ebm' => Einlesen::aktiv('2026-4', 'ebm'), 'hzv' => Einlesen::aktiv('2026-4', 'hzv')])); $t = strip_tags($h);
check(str_contains($t, 'Kein Preis bekannt bei 10 Leistungen. KV: 89114; HZV BKK: 89111.') && str_contains($h, '/einstellungen#preise') && str_contains($t, '8 Leistungen ohne Betrag stehen nicht in der Summe') && str_contains($t, 'Ergänzt: 9 Leistungen, 91,20 €') && str_contains($t, 'Anders als T2med: 2 Ziffern, −88,38 €') && str_contains($t, 'Honoraranlage ab 01.10.2026, S. 5') && !str_contains($t, '0000'), 'Hinweis: ' . $t);
Zahl::$geld = false; $h = Preishinweis::karte(['hzv' => Einlesen::aktiv('2026-4', 'hzv')]); check(str_contains($h, 'Kein Preis bekannt') && !str_contains($h, '€') && !str_contains($h, 'Ergänzt'), 'ohne Recht kein Betrag'); Zahl::$geld = true;
speichern('2026-4', 'ebm', [['', '03000', 10, 160, 0]]); check(Preishinweis::karte(['ebm' => Einlesen::aktiv('2026-4', 'ebm')]) === '', 'nichts zu sagen');
$vor = Speicher::zahl('SELECT total_changes()'); Preishinweis::einstellung(); Kennzahlen::reihe('2026-4'); check(Speicher::zahl('SELECT total_changes()') === $vor, 'Ansehen schreibt nichts');

// ---- Aufbau der Pakete
$gut = ['ab' => '2026-1', 'bis' => '2026-4', 'betrag' => 5.0, 'je' => 'leistung', 'quelle' => 'a', 'stelle' => 'S. 1']; $da = ['a' => []]; check(Preisliste::gueltig('1450', [$gut, ['ab' => '2027-1', 'bis' => '2027-1', 'enthalten' => 'Ja.', 'quelle' => 'a', 'stelle' => 'S. 2']], $da), 'gültig');
foreach ([[], [$gut, $gut], [['betrag' => 0] + $gut], [['je' => 'quartal'] + $gut], [['quelle' => 'b'] + $gut], [['stelle' => ''] + $gut], [['enthalten' => 'Ja.'] + $gut], [['bis' => '2025-4'] + $gut], [['x' => 1] + $gut], 'x'] as $i => $x) check(!Preisliste::gueltig('1450', $x, $da), "ungültig $i");
Pakete::alle($f); check($f === [], 'Pakete');
// GOÄ-Punkte wie im Verzeichnis der Kasse; die Module bleiben unabhängig
$ks = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/kasse/public/assets/goae-verzeichnis.json'), true); $aw = json_decode((string)file_get_contents(dirname(__DIR__) . '/pakete/goae.json'), true);
$soll = []; foreach ($ks['eintraege'] as $x) if ($x[2]) $soll[$x[0]] = [$x[2], $x[6] ? 3 : ['standard' => 0, 'technical' => 1, 'lab' => 2][$x[4]]]; check($soll == $aw['ziffern'] && $ks['punktwert'] === $aw['punktwert'], 'GOÄ-Punkte wie in der Kasse');
echo "Auswertung, Preise: ok\n";
