<?php
declare(strict_types=1);
// Übersicht: Kennzahlen mit von Hand gerechneten Werten, Grenzen, Prüfzeit, Marken, Fachgruppe, Diagramm, Excel und PDF. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, kennzahlen');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, Diagramm, Einst, Export, Kennzahlen, Marken, Pakete, Pdf, Pruefzeit, Sicherung, Speicher, VerlaufAnsicht, Zahl};

einrichten(); praxis();
$euro = Zahl::EURO; $ein = static fn(int $e, int $voll = 1, int $offen = 0): array => ['summe' => $e * Zahl::EURO, 'voll' => $voll, 'offen' => $offen];
$z = static fn(string $ziffer, int $n, string $v = ''): array => ['ziffer' => $ziffer, 'vertrag' => $v, 'anzahl' => $n, 'summe' => 0, 'punkte' => 0];
$gleich = static function (mixed $ist, mixed $soll, string $was): void { check(is_float($soll) ? is_numeric($ist) && abs($ist - $soll) < 1e-6 : $ist === $soll, "$was: " . json_encode($ist) . ' statt ' . json_encode($soll)); };

// ---- Ein Quartal aus der Sicherung, von Hand gerechnet
$s = ['faelle' => [['b' => 'ebm', 'v' => '', 'faelle' => 1000, 'patienten' => 980, 'raus' => 20, 'hzv' => 130, 'schein' => ['eigen' => 950, 'notfall' => 30, 'beleg' => 20]]], 'kasse' => ['nur_kv' => 850, 'nur_hzv' => 520, 'beide' => 130],
    'hzv' => [['v' => 'AOK_BY_HZV', 'aktiv' => 500, 'neu' => 15, 'weg' => 6], ['v' => 'TK_HZV', 'aktiv' => 200, 'neu' => 6, 'weg' => 2]],
    'gruppen' => [['id' => 'chronisch_kv', 'v' => '', 'patienten' => 294], ['id' => 'kontakt', 'v' => 'AOK_BY_HZV', 'patienten' => 400], ['id' => 'kontakt', 'v' => 'TK_HZV', 'patienten' => 200], ['id' => 'chronisch_hzv', 'v' => 'AOK_BY_HZV', 'patienten' => 180], ['id' => 'chronisch_hzv', 'v' => 'TK_HZV', 'patienten' => 102], ['id' => 'grund', 'v' => 'AOK_BY_HZV', 'patienten' => 319]], 'bg' => ['n' => 9, 's' => 1100 * $euro, 'o' => 0]];
$ebm = [$z('03230', 340), $z('03230V', 10), $z('03003', 500), $z('03005', 300), $z('35100', 60), $z('35110', 40), $z('32025', 999)]; $hzv = [$z('35100', 30, 'AOK_BY_HZV_S15'), $z('35110', 44, 'AOK_BY_HZV_S15'), $z('35110', 12, 'EK_BY_HZV_S12'), $z('0003', 9, 'TK_HZV')];
$x = Kennzahlen::rechnen('2026-4', ['ebm' => $ein(78400), 'hzv' => $ein(59150), 'goae' => $ein(14600)], ['ebm' => $ebm, 'hzv' => $hzv], $s, [], ['aerzte' => 2.0], true); $w = $x['w'];
$gleich($w['umsatz'], (78400 + 59150 + 14600 + 1100) * $euro, 'zusammen');
$gleich($w['faelle'], 980, '1000 Fälle, 20 nicht abzurechnen'); $gleich($w['kv_fall'], intdiv(78400 * $euro, 850), '78.400 € ÷ (980 − 130 Fälle von HZV-Patienten)');
$gleich($w['kasse'], 1500, '850 + 520 + 130, jeder einmal'); $gleich($w['je_kasse'], 91_700_000_000, '(78.400 + 59.150) ÷ 1.500 = 91,70 €');
$gleich($w['hzv_pat'], 91 * $euro, '59.150 ÷ (520 + 130)'); $gleich($w['hzv_anteil'], 650 / 15, '650 von 1.500 = 43,3 %'); $gleich($w['hzv_ein'], 700, 'eingeschrieben'); check($x['neu'] === 21 && $x['weg'] === 8, 'Zu- und Abgänge');
$gleich($w['chronik_kv'], 30.0, '294 von 980 KV-Patienten'); $gleich($w['chronik_hzv'], 47.0, '282 von 600');
// 980 − 30 Notfall − 20 beleg − 130 HZV-Patienten = 800 zählende Fälle; davon die Hälfte
$g = $x['grenzen']; check($g['gespraeche'] === ['ist' => 350, 'faelle' => 800, 'hoechstens' => 400, 'frei' => 50, 'art' => 'sicherung'], '800 Fälle, 350 Gespräche: 50 frei: ' . json_encode($g['gespraeche'])); $gleich($w['gespraeche'], 43.75, 'je 100 Fälle');
$gleich($w['psycho_kv'], 12.5, '100 von 800'); check($g['psycho_aok']['hoechstens'] === 79 && $g['psycho_aok']['ist'] === 74 && $g['psycho_aok']['frei'] === 5, '25 % von 319 = 79, 74 abgerechnet, 5 frei; andere Verträge zählen nicht');
// 350 × 10 + 500 × 9 + 300 × 16 + 60 × 15 + 40 × 15 = 14.300 Minuten
$gleich($g['pruefzeit']['ist'], 14300 / 60, 'Prüfzeit'); $gleich($g['pruefzeit']['hoechstens'], 1560.0, 'zwei Ärzte');
check(array_column(VerlaufAnsicht::grenzenListe($x), 'marke') === ['etwa 50 frei', 'noch 5 frei', 'im Rahmen'] && array_column(VerlaufAnsicht::grenzenListe($x), 'warn') === [false, true, false], 'Marken der Grenzen');
check(Kennzahlen::text('umsatz', $w['umsatz']) === "153,3 Tsd.\u{A0}€" && glatt(Kennzahlen::text('je_kasse', $w['je_kasse'])) === '91,70 €' && glatt(Kennzahlen::text('hzv_anteil', $w['hzv_anteil'])) === '43,3 %', 'Texte');

// ---- Eigene Zahlen gehen vor
$y = Kennzahlen::rechnen('2026-4', ['ebm' => $ein(78400), 'hzv' => $ein(59150)], ['ebm' => $ebm, 'hzv' => $hzv], $s, ['faelle_kv' => 700, 'kassenpatienten' => 1400, 'hzv_patienten' => 700, 'hzv_satz' => 95.99, 'k.AOK_BY_HZV' => 300, 'g.AOK_BY_HZV' => 4], ['aerzte' => 0.5], true);
$gleich($y['w']['kv_fall'], 112 * $euro, '78.400 ÷ 700'); $gleich($y['w']['hzv_pat'], 95_990_000_000, 'Satz der HÄVG'); $gleich($y['w']['hzv_anteil'], 50.0, '700 von 1.400');
check($y['grenzen']['gespraeche']['frei'] === 0 && $y['grenzen']['psycho_aok']['hoechstens'] === 76 && $y['grenzen']['pruefzeit']['hoechstens'] === 390.0, 'halbe Stelle: 390 Stunden');
check(Kennzahlen::aenderung('hzv_pat', $x, $y) === null && Kennzahlen::aenderung('umsatz', $x, $y) === null, 'anders gerechnet: nicht verglichen');

// ---- Nur Dateien: Fehlendes bleibt „fehlt“, nie 0
$y = Kennzahlen::rechnen('2026-3', ['ebm' => $ein(50000)], ['ebm' => [$z('03004', 400), $z('03100', 60), $z('03110', 30), $z('88230', 10), $z('03230', 251), $z('03220', 200), $z('03220H', 5)]], [], [], [], true);
$gleich($y['w']['faelle'], 500, 'gezählt'); $gleich($y['w']['kv_fall'], 100 * $euro, '50.000 ÷ 500'); $gleich($y['w']['chronik_kv'], 41.0, '205 von 500'); check($y['grenzen']['gespraeche']['frei'] === -1 && VerlaufAnsicht::grenzenListe($y)[0]['marke'] === 'etwa 1 darüber', 'über dem Volumen');
foreach (['hzv', 'privat', 'bg', 'je_kasse', 'kasse', 'hzv_ein', 'hzv_anteil', 'hzv_pat', 'chronik_hzv', 'psycho_aok'] as $n) check($y['w'][$n] === null, "$n fehlt"); check(Kennzahlen::text('kasse', null) === 'fehlt' && $y['grenzen']['pruefzeit']['hoechstens'] === null, 'ohne Zahl der Ärzte keine Grenze');
check(Kennzahlen::rechnen('2026-3', [], [], [], [], [], true)['w'] === array_fill_keys(array_keys(Kennzahlen::REIHEN), null), 'Quartal ohne Daten'); foreach (['2026-3' => true, '2024-3' => false] as $x => $soll) check(isset(Kennzahlen::rechnen($x, ['hzv' => $ein(1)], ['hzv' => $hzv], $s, [], [], true)['grenzen']['psycho_aok']) === $soll, "Höchstzahl für die AOK erst ab dem belegten Quartal: $x");
$ohne = Kennzahlen::rechnen('2026-3', ['ebm' => $ein(1000)], ['ebm' => []], [], ['kassenpatienten' => 20], [], false); $gleich($ohne['w']['je_kasse'], 50 * $euro, 'Praxis ohne HZV'); check(Kennzahlen::rechnen('2026-3', ['ebm' => $ein(1000)], ['ebm' => []], [], ['kassenpatienten' => 20], [], true)['w']['je_kasse'] === null, 'mit HZV, aber HZV nicht eingelesen: fehlt');

// ---- Vergleich: läuft noch, Punkte
$a = Kennzahlen::rechnen('2026-4', ['ebm' => $ein(103)], [], $s, [], [], true); $b = Kennzahlen::rechnen('2025-4', ['ebm' => $ein(100)], [], ['kasse' => ['nur_kv' => 900, 'nur_hzv' => 500, 'beide' => 100]] + $s, [], [], true);
check(glatt(Kennzahlen::aenderungText('kv', Kennzahlen::aenderung('kv', $a, $b))) === '+3,0 %' && Kennzahlen::aenderungText('hzv_anteil', Kennzahlen::aenderung('hzv_anteil', $a, $b)) === '+3,3 Punkte', 'Prozent und Punkte');
check(Kennzahlen::aenderung('umsatz', ['laufend' => true] + $a, $b) === null && Kennzahlen::aenderung('umsatz', $a, null) === null, 'laufend und ohne Vorjahr');
$offen = Kennzahlen::rechnen('2026-4', ['ebm' => $ein(103, 1, 5)], [], $s, [], [], true); check(Kennzahlen::aenderung('umsatz', $offen, $b) === null, 'Beträge unvollständig: kein Vergleich');

// ---- Prüfzeit
check(Pruefzeit::minuten([$z('03230V', 2), $z('03000', 10), $z('99999', 5), $z('01480', 1)], '2026-4') === [2 * 10 + 90 + Pruefzeit::paket()['ziffern']['01480']['min'], 2 * 10 + 160 + Pruefzeit::paket()['ziffern']['01480']['min']], 'Pauschale ohne Alter: 9 bis 16 Minuten'); check(Pruefzeit::minuten([$z('01480', 1)], '2027-1') === [0, 0], 'ab 2027 nicht mehr im Anhang');
$ohneZeit = Sicherung::vorgaben(); check(!isset(json_decode($ohneZeit, true)['zeit']), 'ab Werk fragt niemand nach Zeiten je Arzt'); Pruefzeit::schalten(true); $v = json_decode($t = Sicherung::vorgaben()); PraxisherzAuswertung\Schema::pruefen(dirname(__DIR__) . '/lib/vorgaben.schema.json', $v);
check($v->zeit->grenze === 720 && $v->zeit->minuten->{'03230'} === 10 && $v->zeit->minuten->{'35140'} === 55 && !isset($v->zeit->minuten->{'03003'}), 'nur Ziffern des Tagesprofils, eigene Tageswerte');
Speicher::tun('INSERT INTO sicherung(quartal, daten) VALUES(?, ?)', ['2026-3', json_encode(['zeit' => [['arzt' => 'EB', 'tage' => 4]], 'offen' => 0])]); check(Pruefzeit::tage('2026-3') === ['EB' => 4], 'Tage je Arzt');
Pruefzeit::schalten(false); check(Pruefzeit::tage('2026-3') === [] && Sicherung::quartal('2026-3') === ['offen' => 0] && Sicherung::vorgaben() === $ohneZeit, 'aus: sofort weg'); Speicher::tun('DELETE FROM sicherung');

// ---- Acht Quartale aus Dateien, Marke
foreach ([['2025-1', 90], ['2025-2', 100], ['2025-3', 100], ['2025-4', 110], ['2026-1', 99], ['2026-2', 120], ['2026-3', 130]] as [$q, $f]) foreach (['ebm', 'hzv', 'goae'] as $art) lies(aw_beispiel($art, false, $f), $q); lies(aw_beispiel('ebm', false, 30), '2026-4');
$r = Kennzahlen::reihe('2026-3'); check(array_keys($r) === ['2024-4', '2025-1', '2025-2', '2025-3', '2025-4', '2026-1', '2026-2', '2026-3'] && !$r['2024-4']['da'], 'acht Quartale, auch leere');
Marken::speichern('', '2026-2', '  Vorsorge   durch MFA '); $m = Marken::alle()[0]; check($m['text'] === 'Vorsorge durch MFA' && $m['q'] === '2026-2', 'Marke');
$v = Marken::vergleich($r, '2026-2', 'faelle'); $n = array_map(static fn(string $q): int => $r[$q]['w']['faelle'], ['2025-2', '2025-3', '2026-2', '2026-3']); check($v['quartale'] === ['2026-2', '2026-3'] && $v['vorher'] === ($n[0] + $n[1]) / 2 && $v['danach'] === ($n[2] + $n[3]) / 2 && $n === [1184, 1184, 1419, 1537], 'gleiche Quartale davor und danach: ' . json_encode([$v, $n]));
check(Marken::vergleich($r, '2026-4', 'faelle') === null && Marken::vergleich(Kennzahlen::reihe('2026-4'), '2026-4', 'faelle') === null, 'noch kein ganzes Quartal');
scheitert(static fn() => Marken::speichern('', '2026-2', ''), 'leer'); scheitert(static fn() => Marken::speichern('', '1999-1', 'x'), 'Quartal'); scheitert(static fn() => Marken::speichern('gibtsnicht', '2026-2', 'x'), 'weg'); for ($i = 1; $i < Marken::MAX; $i++) Marken::speichern('', '2026-1', "M$i"); scheitert(static fn() => Marken::speichern('', '2026-1', 'zu viel'), 'höchstens'); foreach (array_slice(Marken::alle(), 0, Marken::MAX - 1) as $x) Marken::loeschen($x['id']); check(array_column(Marken::alle(), 'text') === ['Vorsorge durch MFA'], 'gelöscht');

// ---- Fachgruppe
$by = fachgruppe_by(); $f = Kennzahlen::fachgruppe(); check($f['wert'] === (int)round($by['je_fall'] * Zahl::EURO) && $f['name'] === $by['name'] && $f['faelle'] === $by['faelle_je_arzt'] && !$f['eigen'], json_encode($f)); praxis('MV', 'Mecklenburg-Vorpommern'); check(Kennzahlen::fachgruppe()['wert'] === 72_780_000_000, 'andere KV: Bund'); praxis();
Angaben::vergleichSpeichern('81,40', '2025-4'); check(($f = Kennzahlen::fachgruppe())['eigen'] && $f['wert'] === 81_400_000_000 && $f['name'] === 'Fachgruppe, 4/2025', 'eigener Wert geht vor'); scheitert(static fn() => Angaben::vergleichSpeichern('viel', '2025-4'), 'Zahl'); Angaben::vergleichSpeichern('', '2025-4'); check(!Kennzahlen::fachgruppe()['eigen'], 'leer: veröffentlichter Wert');

// ---- Diagramm
check(Diagramm::achse(76.7, 96.0, false) === [70.0, 100.0, 10.0] && Diagramm::achse(3.0, 145.0, true) === [0.0, 150.0, 50.0] && Diagramm::achse(5.0, 5.0, false)[0] < 5.0, json_encode(Diagramm::achse(76.7, 96.0, false)));
$svg = Diagramm::zeichnen([['q' => '2026-2', 'laufend' => false], ['q' => '2026-3', 'laufend' => false], ['q' => '2026-4', 'laufend' => true]], [['klasse' => 'aw-c-kv', 'werte' => [1, null, 3]]], false, '2026-3', [['q' => '2026-3', 'text' => '<b>']], null, static fn(float $w): string => (string)$w, 'x');
check(!str_contains($svg, 'aw-linie') && substr_count($svg, '<circle') === 2 && str_contains($svg, 'Neu: &lt;b&gt;') && !str_contains($svg, 'style='), 'Lücke bleibt Lücke, Text bleibt Text'); check(Diagramm::zeichnen([['q' => '2026-2', 'laufend' => false]], [['klasse' => 'x', 'werte' => [null]]], false, '2026-2', [], null, strval(...), 'x') === '', 'ohne Werte kein Diagramm');

// ---- Excel und PDF; ohne das Recht kein Betrag, kein Arzt
Ansicht::$r = ['aerzte' => true] + Ansicht::$r; $ausgepackt = static function (string $b): string { $f = tempnam(sys_get_temp_dir(), 'awx'); file_put_contents($f, $b); $t = (string)shell_exec('python3 -I -c ' . escapeshellarg('import sys,zipfile,xml.dom.minidom as m
z=zipfile.ZipFile(sys.argv[1]); assert z.testzip() is None
for n in z.namelist(): m.parseString(z.read(n))
print(z.read("xl/worksheets/sheet1.xml").decode())') . ' ' . escapeshellarg($f)); unlink($f); return $t; };
[$b, $art, $name] = Export::datei('xlsx', '2026-3', 'Praxis Beispiel'); $t = $ausgepackt($b); check($name === 'Auswertung-2026-3.xlsx' && str_contains($t, 'Je Kassenpatient') && str_contains($t, '>Zusammen<') && preg_match('~s="2"><v>' . sprintf('%.6F', round($r['2026-3']['w']['kv'] / $euro, 2)) . '</v>~', $t) === 1 && !str_contains($t, 'Prüfzeit EB'), 'Excel mit Beträgen als Zahl');
Pruefzeit::schalten(true); check(str_contains($ausgepackt(Export::datei('xlsx', '2026-3', '')[0]), 'Prüfzeit EB'), 'je Arzt eingeschaltet'); Ansicht::$r['aerzte'] = false; check(!str_contains($ausgepackt(Export::datei('xlsx', '2026-3', '')[0]), 'Prüfzeit EB'), 'ohne Recht kein Arzt');
$pdf = Export::datei('pdf', '2026-3', 'Praxis Beispiel')[0]; $roh = static fn(string $x): string => (string)iconv('UTF-8', 'Windows-1252', $x); check(str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, $roh('Je Kassenpatient, €')) && str_contains($pdf, '[0 0 841.89 595.28]'), 'PDF quer');
check(str_contains($t, Ansicht::HAFTUNG) && str_contains($pdf, $roh(Ansicht::HAFTUNG)), 'Haftungssatz in Excel und PDF');
Zahl::$geld = false; $t = $ausgepackt(Export::datei('xlsx', '2026-3', '')[0]); $pdf = Export::datei('pdf', '2026-3', '')[0]; check(!preg_match('/s="2"|Tsd|Zusammen|je Fall</', $t) && str_contains($t, 'KV-Fälle') && !str_contains($pdf, "\x80") && Zahl::euro(5) === Zahl::VERBORGEN && Kennzahlen::text('kv', 5) === Zahl::VERBORGEN, 'ohne Beträge'); Zahl::$geld = true;
echo "Kennzahlen: in Ordnung.\n";
