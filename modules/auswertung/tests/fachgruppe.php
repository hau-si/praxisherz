<?php
declare(strict_types=1);
// Vergleich mit der Fachgruppe: PDFs der Prüfungsstelle lesen, Warnfarben genau an und knapp neben jeder Schwelle, Schätzung und Hochrechnung. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-pruefstelle.php';
use PraxisherzAuswertung\{Einst, Pakete, Pruefstatistik, Quartal, Regelstand, Speicher, VergleichAnsicht, Warnung, Zahl, Regelwerk};

$dir = einrichten(); praxis();
$gleich = static function (mixed $ist, mixed $soll, string $was): void { check($ist === $soll, "$was: " . json_encode($ist, JSON_UNESCAPED_UNICODE) . ' statt ' . json_encode($soll, JSON_UNESCAPED_UNICODE)); };

// ---- Schwellen: Regelstand, Quelle, jede Kante
$s = Warnung::schwellen('2026-3'); $z = $s['ziffer']; $g = $s['gruppe'];
check($z['abweichung'] === 200 && $z['betrag'] === 2500 && $z['praxen'] === 50 && $z['gelb'] === 70 && $g['abweichung'] === 60 && $g['betrag'] === 10000 && (int)$g['gelb_abweichung'] === 40 && (int)$g['gelb_betrag'] === 7000, 'Schwellen');
check($s['stand'] === '2026-12-25' && str_starts_with($s['quelle']['url'], 'https://') && str_contains($s['quelle']['name'], 'Prüfungsvereinbarung'), 'Quelle und Stand'); check(Warnung::schwellen('2027-1')['ziffer'] === $z, 'gleiche Schwellen im nächsten Regelstand');
$rot = static fn(int $a, int $b, ?int $p): string => Warnung::ziffer($a, $b, $p, $z);
foreach ([      // Abweichung in Hundertstel Prozent, Betrag in Cent, Praxen in Hundertstel Prozent
    [20000, 250001, 5000, 'rot', 'alle drei gerade erreicht'], [19999, 250001, 5000, 'gelb', '199,99 %'], [20000, 250000, 5000, 'gelb', 'genau 2.500 € ist nicht mehr als 2.500 €'], [20000, 250001, 4999, 'gelb', '49,99 % der Praxen'],
    [14000, 250001, 5000, 'gelb', '70 % von 200 %'], [13999, 250001, 5000, '', 'knapp unter 140 %'], [20000, 175000, 5000, 'gelb', '70 % von 2.500 €'], [20000, 174999, 5000, '', '1.749,99 €'], [20000, 250001, 3500, 'gelb', '70 % von 50 %'], [20000, 250001, 3499, '', '34,99 % der Praxen'],
    [19999, 250000, 5000, '', 'nur eins erreicht, beide anderen knapp'], [19999, 250001, 4999, '', 'nur der Betrag erreicht'], [20000, 250000, 4999, '', 'nur die Abweichung erreicht'], [99999, 100, 10000, '', 'sehr oft, aber kaum Geld'], [-9000, 9000000, 9900, '', 'viel seltener'], [0, 0, 0, '', 'nichts'],
    [90000, 9000000, null, 'gelb', 'Bundeswert: nie Rot'], [20000, 250001, null, 'gelb', 'Bundeswert, gerade erreicht'], [19999, 250001, null, '', 'Bundeswert knapp darunter'], [20000, 250000, null, '', 'Bundeswert, genau 2.500 €'],
] as [$a, $b, $p, $soll, $was]) $gleich($rot($a, $b, $p), $soll, $was);
foreach ([[6000, 1000000, 'rot', 'beides gerade'], [5999, 1000000, 'gelb', '59,99 %'], [6000, 999999, 'gelb', '9.999,99 €'], [4000, 700000, 'gelb', '40 % und 7.000 €'], [3999, 700000, '', '39,99 %'], [4000, 699999, '', '6.999,99 €'], [30000, 699999, '', 'viel Abweichung, wenig Geld'], [-5000, 9999999, '', 'weniger']] as [$a, $b, $soll, $was]) $gleich(Warnung::gruppe($a, $b, $g), $soll, "Gruppe: $was");
// Strenger stellen: nur Gelb kommt früher, Rot bleibt
Einst::setzen('warn_gelb', 40); $f = Warnung::schwellen('2026-3'); $gleich(Warnung::ziffer(8000, 250001, 5000, $f['ziffer']), 'gelb', '40 % von 200 %'); $gleich(Warnung::ziffer(7999, 250001, 5000, $f['ziffer']), '', 'knapp darunter'); $gleich(Warnung::ziffer(19999, 250001, 5000, $f['ziffer']), 'gelb', 'Rot bleibt bei 200 %');
$gleich(Warnung::gruppe(2286, 400000, $f['gruppe']), 'gelb', 'Gruppe anteilig früher'); $gleich(Warnung::gruppe(5999, 9999999, $f['gruppe']), 'gelb', 'Gruppe: Rot bleibt'); Einst::setzen('warn_gelb', 90); $gleich(Warnung::schwellen('2026-3')['ziffer']['gelb'], 70, 'lockerer geht nicht'); Einst::weg('warn_gelb');
// Kaputter Regelstand wird abgelehnt
$d = Regelstand::kv('2026-4')->daten; $gleich(Regelstand::pruefen($d), [], 'Regelstand gültig'); foreach ([['ziffer', 'abweichung', -1], ['ziffer', 'gelb', 0], ['gruppe', 'gelb_betrag', 99999]] as [$a, $b, $w]) { $x = $d; $x['pruefung'][$a][$b] = $w; check(Regelstand::pruefen($x) !== [], "falsche Schwelle $a.$b"); }

// ---- „noch x bis Gelb/Rot“: die Zahl ist die erste, die wirklich auslöst
foreach ([[0.036, 1000.0, 2459, 6230], [0.1, 1040.0, 1631, 9740], [0.036, 1000.0, 2459, 4999], [0.036, 1000.0, 2459, 1000], [0.5, 900.0, 500, 9000], [0.036, 1000.0, 2459, null], [0.001, 200.0, 20000, 6000]] as [$j, $n, $preis, $p]) {
    $ab = Warnung::ab($j, $n, $preis, $p, $z); $st = static fn(int $x): string => Warnung::ziffer((int)floor(($x / $n / $j - 1) * 10000 + 1e-6), $x * $preis, $p, $z);
    if ($p !== null && $p >= 5000) { check($ab['rot'] !== null && $st($ab['rot']) === 'rot' && ($ab['rot'] === Warnung::KLEIN || $st($ab['rot'] - 1) !== 'rot'), "Rot genau: $j/$preis"); } else check($ab['rot'] === null, 'Rot unmöglich');
    if ($p === 1000) check($ab['gelb'] === null, 'Gelb unmöglich, weil nur 10 % der Praxen die Ziffer abrechnen'); else check($st($ab['gelb']) !== '' && ($ab['gelb'] === Warnung::KLEIN || $st($ab['gelb'] - 1) === ''), "Gelb genau: $j/$preis/$p " . json_encode($ab));
}
// Von Hand: Fachgruppe 3,6 je 100 bei 1.000 Fällen = 36. +200 % = 108; 2.500 € ÷ 24,59 € = 101,7. Rot also ab 108; Gelb: 102 Stück sind mehr als 2.500 € und schon +183 %
$gleich(Warnung::ab(0.036, 1000.0, 2459, 6230, $z), ['gelb' => 102, 'rot' => 108], '35100 von Hand');

// ---- Häufigkeitsstatistik lesen
$a = Pruefstatistik::pruefen($pdf = aw_hw0021()); check($a['art'] === 'ziffern' && $a['quartal'] === '2026-2' && count($a['daten']['zeilen']) === 27 && array_map(strval(...), array_keys($a['daten']['gruppen'])) === ['10', '20', '30', '40/1', '40/2', '45/_', '50', '60'], 'HW0021 mit Untergruppen, Zwischensummen übergangen'); $gleich($a['daten']['faelle'], ['kurativ' => 1040, 'mutter' => 0, 'frueh' => 212, 'hilfen' => 0, 'impf' => 96], 'Fallzahlen');
$je = array_column($a['daten']['zeilen'], null, 'ziffer'); check($je['03230']['n'] === 512 && $je['03230']['betrag'] === 812032 && $je['03230']['abw'] === 21235 && $je['03230']['praxen'] === 9740 && $je['03230']['faelle'] === 398 && $je['03230']['art'] === 'kurativ', '03230');
check($je['03230V']['n'] === 6 && $je['03220H']['abw'] === -4480 && $je['01415']['pg'] === null && $je['01415']['abw'] === null && $je['01415']['praxen'] === null && $je['01732']['art'] === 'frueh' && $je['89111']['art'] === 'impf', 'Zusätze, Minuszeichen, Zeile ohne Prüfgruppe, Leistungsart');
foreach ([3, 7, 18] as $n) $gleich(Pruefstatistik::pruefen(aw_hw0021('2/2026', ['je_seite' => $n]))['daten'], $a['daten'], "Seitenumbruch nach $n Zeilen");
// Nichts Persönliches: weder im Ergebnis noch in der Datenbank
$b = Pruefstatistik::pruefen(aw_hw0024()); check($b['art'] === 'gruppen' && count($b['daten']['gruppen']) === 6 && $b['daten']['faelle'] === 1040, 'HW0024'); $gr = array_column($b['daten']['gruppen'], null, 'nr'); check($gr['30']['betrag'] === 1051900 && $gr['30']['abw'] === 6829 && $gr['20']['abw'] === -2955 && !isset($gr['35']) && $gr['50']['kurativ'] === false, 'Leistungsgruppen, fehlende Altersgruppe, nur Prüfgruppe');
check(!Pruefstatistik::speichern($a, 'Dr. Erika Beispiel') && !Pruefstatistik::speichern($b, 'Dr. Erika Beispiel') && Pruefstatistik::speichern($a, 'Dr. Erika Beispiel'), 'Speichern, zweites Mal ersetzt');
$roh = implode('', array_column(Speicher::zeilen('SELECT daten FROM pruefstatistik'), 'daten')); foreach (['Erika', 'Beispiel', '99999', 'Musterstra', 'Musterhausen', '7777'] as $x) check(!str_contains($roh, $x), "nicht gespeichert: $x"); check(!glob($dir . '/daten/*.pdf') && !str_contains((string)file_get_contents($dir . '/daten/auswertung.db'), 'Musterstra'), 'keine Datei');
// Altersgruppen: unter 5 Fällen nicht zeigen, auch nicht ausrechenbar
$al = $b['daten']['alter']; $gleich($al['praxis'], [596, 3731, 3577, 2096], 'Anteile'); $x = Pruefstatistik::pruefen(aw_hw0024('2/2026', ['alter' => [3, 400, 380, 257]]))['daten']['alter']; check($x['faelle'][0] === null && $x['praxis'][0] === null && $x['faelle'][3] === null && count(array_filter($x['faelle'])) === 2, 'kleine Gruppe samt der nächsten verborgen');

// ---- Ablehnen statt raten; nie mit Inhalt der Datei
$ab = static function (string $pdf, string $was, string $teil = '') : void { $m = scheitert(static fn() => Pruefstatistik::pruefen($pdf), $was); check($teil === '' || str_contains($m, $teil), "$was: $m"); foreach (['Erika', '999999900', 'Musterstra'] as $x) check(!str_contains($m, $x), "$was: Meldung nennt Angaben"); };
$ab('GIF89a', 'kein PDF', 'keine PDF'); $ab("%PDF-1.4\nkaputt", 'kaputtes PDF', 'kein lesbarer Text'); $ab(str_repeat(' ', Pruefstatistik::MAX + 1), 'zu groß', 'zu groß'); $p = new PraxisherzAuswertung\Pdf(); $p->text(40, 500, 'Irgendein Brief', 10); $ab($p->ausgabe('Brief'), 'anderes PDF', 'weder');
$ab(aw_hw0021('2/2026', ['summe' => ['20' => 1]]), 'Summe um eins falsch', 'Summe'); $ab(aw_hw0021('2/2026', ['cent' => ['20' => 3]]), 'Betrag der Gruppe falsch', 'Summe'); check(Pruefstatistik::pruefen(aw_hw0021('2/2026', ['cent' => ['20' => 1]]))['quartal'] === '2026-2', 'Rundung der Summe'); $ab(aw_hw0021('2/2026', ['statt' => ['Summe 3' => 'Summe 4']]), 'Zahl der Ziffern falsch', 'Summe'); $ab(aw_hw0021('2/2026', ['ohne_seite' => 3]), 'Seite fehlt', 'fehlen Seiten'); $ab(aw_hw0021('4/2026'), 'Quartal läuft noch', 'nicht zu Ende'); $ab(aw_hw0021('2/2026', ['statt' => ['GKV' => 'AOK']]), 'nur eine Kasse', 'GKV'); $ab(aw_hw0021('2/2026', ['statt' => ['hausärztliche Internisten' => 'Kinderärzte']]), 'andere Fachgruppe', 'Hausärzte');
$ab(aw_hw0021('2/2026', ['statt' => ['8.120,32' => '8.220,32']]), 'Ziffer vertippt', 'passen nicht'); $ab(aw_hw0021('2/2026', ['statt' => ['27,94' => 'xx']]), 'Text in der Zeile', 'nicht lesbar'); $ab(aw_hw0021('2/2026', ['statt' => ['502,92' => '']]), 'Pflichtspalte fehlt'); $ab(aw_hw0024('2/2026', ['summe' => 5000]), 'Summe kurativ falsch', 'Summe kurativ'); $ab(aw_hw0024('2/2026', ['statt' => ['Summe kurativ (4)' => 'Zwischenzeile']]), 'Summe kurativ fehlt');
scheitert(static fn() => Pruefstatistik::speichern(['quartal' => '2020-1'] + $a, 'x'), 'zu alt'); Pruefstatistik::$programm = 'gibt-es-nicht'; scheitert(static fn() => Pruefstatistik::pruefen($pdf), 'Programm fehlt', RuntimeException::class); Pruefstatistik::$programm = 'pdftotext';

// ---- Stand: genau
$w = Warnung::stand('2026-2'); $je = array_column($w['zeilen'], null, 'z'); check($w['art'] === 'genau' && $w['bezug'] === '2026-2' && !$w['laufend'] && $w['faelle'] === 1040.0, 'genauer Stand');
$gleich(array_map(static fn(string $x): string => $je[$x]['stufe'], ['03230', '35100', '35110', '03362', '03321', '01732', '01415']), ['rot', 'rot', '', '', '', '', ''], 'Farben: 03230 (+212 %, 8.120 €, 97 %), 35100 (+240 %, 3.397 €, 62 %), 35110 (+183 %, 2.081 €), 03362 (+155 %, 1.394 €), 03321 (31,7 % der Praxen, 835 €)');
$gr = array_column($w['gruppen'], 'stufe', 'nr'); check($gr['30'] === 'rot' && $gr['10'] === '', 'Sonderleistungen +68 % bei 10.519 €'); check($w['rot'] === 3 && $w['stufe'] === 'rot' && $w['zeilen'][0]['stufe'] === 'rot', 'Zähler, Rotes zuerst'); check(str_contains(Warnung::satz($w), 'Über der Schwelle: Ziffern 35100, 03230 und Leistungsgruppe Sonderleistungen.'), 'Satz: ' . Warnung::satz($w));
check(abs($je['03230']['fach'] - 512 / 1040 / 3.1235 * 100) < 1e-6 && abs($je['01732']['je100'] - 96 / 212 * 100) < 1e-6, 'Fachgruppe zurückgerechnet, Vorsorge je Vorsorgefall'); check($je['01415']['klein'] && $je['01415']['quelle'] === 'bund' && $je['01415']['stufe'] === '', 'unter 5 nicht bewertet');
check(isset($je['03040']) === false, 'Vorhaltepauschale: Regeln seit 2026 anders, kein Bundeswert'); check($je['03330']['quelle'] === 'bund' && $je['03330']['n'] === 0 && $je['03330']['stufe'] === '' && !isset($je['03020'], $je['01641']) && !isset($je['32001']), 'nie abgerechnet: neutral aus dem Bundeswert');

// ---- Geschätzt: Fachgruppe aus dem 2. Quartal, eigene Zahlen aus dem 3.
lies(aw_beispiel('ebm'), '2026-3'); $w = Warnung::stand('2026-3'); $je = array_column($w['zeilen'], null, 'z'); check($w['art'] === 'geschaetzt' && $w['bezug'] === '2026-2' && !$w['laufend'], 'geschätzt'); check($je['03230']['quelle'] === 'eigen' && $je['03230']['praxen'] === 9740 && $je['03230']['ab'] === null && abs($je['03230']['fach'] - 512 / 1040 / 3.1235 * 100) < 1e-6, 'Werte der Fachgruppe bleiben');
check($je['03230']['abw'] === (int)floor(($je['03230']['je100'] / $je['03230']['fach'] - 1) * 10000 + 1e-6), 'Abweichung aus eigener Zahl'); check($w['mitPauschale'] > 0 && abs($je['03230']['jePauschale'] - $je['03230']['n'] / $w['mitPauschale'] * 100) < 1e-9, 'Zusatzrechnung je Pauschale');
// Nur Bundeswerte: nie Rot
Pruefstatistik::entfernen('2026-2', 'ziffern'); Pruefstatistik::entfernen('2026-2', 'gruppen'); $w = Warnung::stand('2026-3'); check($w['art'] === 'bund' && $w['bezug'] === null && $w['rot'] === 0 && !$w['gruppen'] && !array_filter($w['zeilen'], static fn(array $x): bool => $x['quelle'] === 'eigen'), 'ohne eigene Werte: Bund, nie Rot');
Pruefstatistik::speichern($a, 'x'); Pruefstatistik::speichern($b, 'x');

// ---- Laufendes Quartal: hochrechnen, „noch x“
heute('2026-11-13'); check(abs(Warnung::anteil('2026-4', '2026-11-13') - 32 / 66) < 1e-9 && Warnung::anteil('2026-4', '2026-12-31') === 1.0 && Warnung::anteil('2026-4', '2026-09-30') === 0.0, 'Werktage: 32 von 66');
lies(aw_beispiel('ebm', false, 45), '2026-4', false, 'x', tag('2026-11-13')); $w = Warnung::stand('2026-4'); $v = Warnung::stand('2026-3'); $je = array_column($w['zeilen'], null, 'z'); $x = $je['35100']; check($w['laufend'] && $w['stand'] === '2026-11-13' && $w['faelle'] === $v['faelle'], 'läuft: Fälle aus dem letzten ganzen Quartal');
check($x['ende'] === (int)round($x['n'] * 66 / 32) && $x['ab'] !== null && $x['ab']['rot'] >= $x['ab']['gelb'], 'hochgerechnet'); $preis = 2392; check(Warnung::ziffer((int)floor(($x['ab']['rot'] / $w['faelle'] * 100 / $x['fach'] - 1) * 10000 + 1e-6), $x['ab']['rot'] * (int)round($x['betrag'] / ($x['n'] * 66 / 32)), $x['praxen'], $z) === 'rot', 'ab dieser Anzahl wirklich Rot');
$t = VergleichAnsicht::noch($x); check(str_contains($t, 'Bisher ' . Zahl::tausend($x['n'])) && preg_match('/noch \d+ bis Rot|Rot ist erreicht/', $t) === 1, 'Satz: ' . $t); check(!isset($je['03330']), 'im laufenden Quartal keine „nie abgerechnet“-Zeilen'); check(array_filter($w['gruppen'], static fn(array $y): bool => $y['ab'] !== null) !== [], 'Leistungsgruppen mit „noch € bis“');
// Ganz am Anfang nicht hochrechnen
Speicher::tun("UPDATE einlesungen SET stand = '2026-10-06' WHERE quartal = '2026-4'"); $w = Warnung::stand('2026-4'); check(array_column($w['zeilen'], null, 'z')['35100']['ende'] === $x['n'], 'die ersten Tage: keine Hochrechnung');

// ---- Alte Datenbank bekommt die neue Tabelle, andere KV: keine Schwellen
Speicher::zuruecksetzen(); $p = new PDO('sqlite:' . $dir . '/daten/auswertung.db'); $p->exec('DROP TABLE pruefstatistik; PRAGMA user_version = 2'); $p = null; $gleich(Pruefstatistik::bestand(), [], 'Fassung 2 → 3'); $gleich((int)Speicher::zahl('PRAGMA user_version'), Speicher::VERSION, 'Fassung');
check(str_contains(VergleichAnsicht::ausgabe('pdf', Warnung::stand('2026-3'), '')[0], (string)iconv('UTF-8', 'Windows-1252', VergleichAnsicht::HAFTUNG)) && strlen(VergleichAnsicht::ausgabe('xlsx', Warnung::stand('2026-3'), '')[0]) > 1000, 'Vergleich als PDF und Excel, mit Haftungssatz');
praxis('HE', 'Hessen'); $gleich(Warnung::schwellen('2026-3'), null, 'andere KV: keine Schwellen bekannt'); $gleich(Warnung::stand('2026-3'), null, 'kein Vergleich'); $gleich(VergleichAnsicht::warnkasten(null), '', 'kein Warnkasten');
// Paket der Bundeswerte
$p = Regelwerk::vergleichBund('ziffern'); check($p['faelle']['je_100']['03230'] === 55.4 && $p['faelle']['je_100']['01732'] === 4.7 && count($p['quellen']) === 2 && Regelwerk::vergleichBund('honorar')['haeufigkeit']['je_100']['01732'] === 4.7, 'Bundeswerte'); foreach ([$p['faelle'], $p['pauschale']] as $y) foreach ($y['je_100'] as $c => $n) check(preg_match('/^\d{5}$/D', (string)$c) === 1 && is_numeric($n) && $n >= 0, "Bund $c");
echo "Fachgruppe: ok\n";
