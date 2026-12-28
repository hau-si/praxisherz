<?php
declare(strict_types=1);
// Praxis in Baden-Württemberg: nichts Bayerisches, Verträge ohne Land im Namen, Vertrag mit Ende („bis“), KV ohne Prüfschwellen. Die Pakete hier sind erfunden, alle Beträge auch; die mitgelieferten für BY liegen daneben.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, anderes-land');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, BescheidAnsicht, DmpZiel, EinstAnsicht, Einst, EinlesenAnsicht, GrenzeAnsicht, Gruppen, Pakete, Regelwerk, Speicher, VergleichAnsicht, Warnung, Zahl, Zuschlaege, ZuschlagAnsicht};

$dir = einrichten(); $echt = Pakete::$ordner; $bestand = Pakete::$bestand; Pakete::$bestand = ''; $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung'; $o = $dir . '/pakete'; heute('2027-02-10');
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'dmp', 'betraege', 'aerzte', 'admin'], true); Zahl::$geld = true;
foreach ([$echt, $bestand] as $von) foreach (['bund/*', 'kv/BY/*', 'kranz/BY/*', 'hzv/BY/*/*'] as $m) foreach (glob("$von/$m/*.json") as $f) { $z = $o . substr($f, strlen($von)); if (!is_dir(dirname($z))) mkdir(dirname($z), 0755, true); copy($f, $z); }
$schreib = static function (array $d) use ($o): void { $f = $o . '/' . implode('/', array_filter([$d['art'], $d['land'], $d['vertrag'] ?? '', 'hausarzt', $d['von']])) . '.json'; if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true); file_put_contents($f, (string)json_encode($d, JSON_UNESCAPED_UNICODE)); };
$neu = static function () use (&$n, $o): array { Pakete::$ordner = $o . str_repeat('/.', ++$n); $f = null; Pakete::alle($f); return $f; };
$fest = static fn(mixed $w, string $e = '€'): array => ['name' => 'Erfunden', 'wert' => $w, 'einheit' => $e, 'quelle' => 'q', 'sicher' => 'belegt'];
$kopf = ['format' => 2, 'land' => 'BW', 'fach' => ['hausarzt'], 'fassung' => 1, 'von' => '2026-4', 'geprueft_bis' => '2027-1', 'geprueft_am' => '2026-12-26', 'modul_ab' => '0.1.0-beta.1', 'braucht' => ['bund/hausarzt' => 1]];
$schreib(['art' => 'kv', 'name' => 'KV Test, Hausarzt', 'quellen' => ['q' => ['name' => 'Erfundene Quelle', 'url' => '']], 'zuschlaege' => ['folgequartal' => ['ziffern' => ['03110'], 'von' => ['03100'], 'prozent' => 8]], 'ti' => ['aerzte' => 3, 'monate' => 3, 'anteil' => [1, 0.5, 0]],
    'betraege' => ['punktwert' => $fest(0.12) + ['jahr' => true], 'ti' => $fest(100.0), 'vk.mit' => $fest(2.5, '%'), 'vk.ohne' => $fest(2.5, '%')], 'hzv_kosten' => ['abzug.mitglied' => $fest(4, '%'), 'abzug.andere' => $fest(4, '%')], 'posten' => []] + $kopf);
$hzv = static fn(string $v, string $kurz, float $p, array $dazu = []): array => $dazu + ['braucht' => ['bund/hausarzt' => 1, 'kv/BW/hausarzt' => 1], 'art' => 'hzv', 'vertrag' => $v, 'name' => "$kurz BW", 'kurz' => $kurz, 'stand' => '01.10.2026', 'quellen' => ['anlage' => ['name' => "$kurz, Honoraranlage (erfunden)", 'url' => '']], 'kontakte' => ['0000'], 'chroniker' => ['0003'],
    'preise' => ['1410' => [['ab' => '2024-4', 'bis' => '2027-1', 'betrag' => 21.0, 'je' => 'leistung', 'quelle' => 'anlage', 'stelle' => 'S. 1']]], 'ziffern' => ['0000' => ['name' => 'Kontakt'], '1410' => ['name' => 'Besuch']], 'posten' => [['id' => 'p1', 'name' => 'Pauschale', 'art' => 'k', 'ziffer' => '', 'betrag' => $p], ['id' => 'team', 'name' => 'Teamzuschlag', 'art' => 'k', 'ziffer' => '', 'betrag' => 1.0, 'schalter' => 'verah'], ['id' => 'pcm', 'name' => 'PCM', 'art' => 'e', 'ziffer' => '', 'betrag' => ['38' => 5.0, '28' => 4.0, '19' => 3.0], 'schalter' => 'pcm'], ['id' => 'psy', 'name' => 'Psychosomatik', 'art' => 'je', 'ziffer' => '', 'zaehler' => ['35100'], 'betrag' => 7.0, 'anteil' => 10]]] + $kopf;
$tk = $hzv('TK_BW_HZV', 'TK', 11.0, ['zuordnung' => ['TK'], 'bis' => '2026-4']); $schreib($tk); $schreib($hzv('AOK_BW_HZV', 'AOK', 13.0)); $schreib($hzv('IKK_BW_HZV', 'IKK', 17.0, ['zuordnung' => ['IKK']]));
check(($f = $neu()) === [], 'Pakete gelten: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
$bw = static fn() => praxis('BW', 'Baden-Württemberg');
function speichern(string $q, string $b, array $zeilen): void {
    Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ?', [$q, $b]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,'2027-02-09',1,'x',?,?,0,'',1,'sicherung',?,'',0)", [$q, $b, time(), $p = bin2hex(random_bytes(8)), count($zeilen), $p]);
    $id = (int)Speicher::pdo()->lastInsertId(); foreach ($zeilen as $z) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',?,0,0,?)", [$id, $z[0], $z[1], $z[2], $z[2]]);
}

// ---- Vertragsnamen: dieselbe Kennung, je Land ein anderer Vertrag oder keiner
$namen = ['TK_HZV' => ['TK_HZV', 'TK_BW_HZV'], 'TK_HZV_S12' => ['TK_HZV', 'TK_BW_HZV'], 'SI_IKK_HZV' => ['SI_IKK_HZV', 'SI_IKK_HZV'], 'BKK_BAHN_HZV' => ['BKK_BAHN_HZV', 'BKK_BAHN_HZV'], 'IKK_HZV' => ['IKK_HZV', 'IKK_BW_HZV'], 'AOK_BY_HZV' => ['AOK_BY_HZV', 'AOK_BY_HZV'],
    'TK_BADEN_WUERTTEMBERG' => ['TK_BADEN_WUERTTEMBERG', 'TK_BW_HZV'], 'TK_Württemberg_HZV' => ['TK_Württemberg_HZV', 'TK_BW_HZV'], 'TK_BY_HZV' => ['TK_BY_HZV', 'TK_BY_HZV'], 'TKX_HZV' => ['TKX_HZV', 'TKX_HZV'], 'ARTK_HZV' => ['ARTK_HZV', 'ARTK_HZV'], 'LKK_BAYERN_HZV' => ['LKK_BY_HZV', 'LKK_BAYERN_HZV']];
foreach ($namen as $ist => [$by, $soll]) { praxis(); check(Gruppen::stamm($ist) === $by, "Bayern: $ist wird zu " . Gruppen::stamm($ist)); $bw(); check(Gruppen::stamm($ist) === $soll, "BW: $ist wird zu " . Gruppen::stamm($ist)); }
$bw(); $g = new Gruppen(); foreach (['SI_IKK_HZV', 'BKK_BAHN_HZV', 'AOK_BY_HZV', 'EK_BY_HZV'] as $v) check($g->vertrag($v) === $v && $g->bekannt('hzv', $v, '1410') === null, "BW: $v bleibt unbekannt");
check(!array_filter(array_keys(Pakete::vertraege('BW', 'hausarzt')), static fn(string $v): bool => !str_contains($v, '_BW_')), 'nur eigene Verträge zur Wahl');

// ---- Beträge: nie bayerische; ein beendeter Vertrag gilt bis zu seinem letzten Quartal
$zeilen = [['TK_HZV', '0000', 20], ['TK_HZV', '1410', 2], ['AOK_BW_HZV_S1', '0000', 30], ['AOK_BW_HZV_S1', '1417', 5], ['SI_IKK_HZV', '0000', 9], ['SI_IKK_HZV', '1410', 4], ['BKK_BAHN_HZV', '1410', 6]];
foreach (['2026-4', '2027-1'] as $q) { speichern($q, 'hzv', $zeilen); speichern($q, 'ebm', [['', '03003', 100], ['', '35100', 12], ['', '03230', 20]]); Einst::setzen('quartal:' . $q, ['k.TK_BW_HZV' => 10, 'k.AOK_BW_HZV' => 10]); }
$eigen = static function (string $q): int { foreach (Zuschlaege::zu($q)->zeilen['hzv'] as $z) if ($z['vertrag'] === 'TK_HZV' && $z['ziffer'] === '1410') return (int)$z['summe']; return -1; }; check($eigen('2026-4') === 42 * Zahl::EURO && $eigen('2027-1') === 0, 'eigener Preis bis zum letzten Quartal, danach keiner: ' . $eigen('2026-4') . ' ' . $eigen('2027-1'));
foreach (Zuschlaege::zu('2026-4')->zeilen['hzv'] as $z) check((int)$z['summe'] === 0 || $z['vertrag'] === 'TK_HZV', 'BW: kein fremder Preis bei ' . $z['vertrag'] . ' ' . $z['ziffer']);
$e = (new Zuschlaege('2026-4'))->ergebnis['hzv']; check(array_keys($e['vertraege']) === ['TK_BW_HZV', 'AOK_BW_HZV'] || array_keys($e['vertraege']) === ['AOK_BW_HZV', 'TK_BW_HZV'], 'letztes Quartal: TK gilt noch: ' . json_encode(array_keys($e['vertraege'])));
check($e['vertraege']['TK_BW_HZV']['summe'] === 110 * Zahl::EURO && $e['vertraege']['AOK_BW_HZV']['summe'] === 130 * Zahl::EURO && !array_diff(['SI_IKK_HZV', 'BKK_BAHN_HZV'], $e['ohne']), 'eigene Pauschalen, fremde Verträge ohne Regeln');
$e = (new Zuschlaege('2027-1'))->ergebnis['hzv']; check(array_keys($e['vertraege']) === ['AOK_BW_HZV'] && in_array('TK_BW_HZV', $e['ohne'], true), 'danach nicht mehr');
check(isset(Regelwerk::hzvGrenzen('2026-4')['TK_BW_HZV']) && !isset(Regelwerk::hzvGrenzen('2027-1')['TK_BW_HZV']) && in_array('TK_BW_HZV', Einst::vertraege(), true) && (new Gruppen())->vertrag('TK_HZV') === 'TK BW', 'Name und Wahl bleiben');
check(Regelwerk::grenze('2027-1')['quelle'] === 'HZV-Vertrag AOK BW, Stand 01.10.2026', 'keine erfundene Anlagennummer: ' . Regelwerk::grenze('2027-1')['quelle']);
// „bis“ wird geerbt, muss passen und lässt sich aufheben
$k = ['format' => 2, 'art' => 'hzv', 'land' => 'BW', 'fach' => ['hausarzt'], 'vertrag' => 'TK_BW_HZV'] + array_diff_key($tk, ['bis' => 1]); $ort = 'hzv/BW/TK_BW_HZV/hausarzt/2026-4';
check(Pakete::kopf(['bis' => '2026-4'] + $k, $ort) === [] && Pakete::kopf(['bis' => null] + $k, $ort) === [] && Pakete::kopf(['bis' => '2026-5'] + $k, $ort) !== [], 'bis: nur ein Quartal');
$schreib(array_diff_key(['von' => '2027-1'] + $tk, ['bis' => 1])); check(isset($neu()['hzv/BW/TK_BW_HZV/hausarzt/2027-1']), 'neuere Datei nach dem Ende: Fehler'); $schreib(['von' => '2027-1', 'bis' => null] + $tk); check($neu() === [] && Pakete::ende('BW', 'hausarzt', 'TK_BW_HZV') === '', 'geht doch weiter');
unlink("$o/" . dirname($ort) . '/2027-1.json'); check($neu() === [] && Pakete::ende('BW', 'hausarzt', 'TK_BW_HZV') === '2026-4' && Pakete::ende('BY', 'hausarzt', 'TK_HZV') === '', 'Ende nur in BW');

// ---- Fragen, die hier nichts ändern, fallen weg
$bw(); Speicher::tun('DELETE FROM einstellungen WHERE name = ?', ['angaben']); $f = array_keys(Angaben::felder(Angaben::vertraege()));
check(!array_intersect(['zone', 'einwilligung', 'verband', 'programme'], $f) && in_array('napa', $f, true) && in_array('verah_std', $f, true), 'BW-Testpaket: ' . implode(' ', $f));
check(Zuschlaege::zu('2027-1')->tipp('verah_std') === '', '1417 kennt der Vertrag nicht: kein Tipp');
praxis(); $f = array_keys(Angaben::felder(['AOK_BY_HZV', 'TK_HZV'])); check(!array_diff(['zone', 'einwilligung', 'verband', 'programme', 'napa', 'verah_std', 'psycho'], $f), 'Bayern fragt wie bisher: ' . implode(' ', $f));

check(Angaben::felder(['AOK_BY_HZV'])['pcm_std'][5] === Angaben::FELDER['pcm_std'][5] && Regelwerk::dmpTage() === [10, 52], 'Bayern: Stunden und Fristen wie bisher');
$bw(); check(array_slice(Angaben::felder(Angaben::vertraege())['pcm_std'][5], -2, null, true) === [36 => '36 bis 37', 38 => 'ab 38'], 'Stufe ab 38 Stunden: ' . json_encode(Angaben::felder(Angaben::vertraege())['pcm_std'][5]));

// ---- Keine Schwellen, keine Fristen, keine Prüfungsstelle aus Bayern
$bw(); check(Warnung::schwellen('2027-1') === null && Warnung::stand('2027-1') === null && Regelwerk::stelle() === null && Regelwerk::bescheid() === null && Regelwerk::dmpFristen('2027-1') === [], 'nichts davon ohne eigenes Paket');
check(DmpZiel::frueh('2027-1') === [[], ''] && !(new DmpZiel(null))->patient('2027-1', ['asthma'], '2027-02-10')['frueh'], 'kein früher Zieltag für Asthma');
praxis(); check((new DmpZiel(null))->patient('2027-1', ['asthma'], '2027-02-10')['frueh'], 'in Bayern schon'); $bw();

// ---- Seiten
$GLOBALS['aw_test_modul'] = $m = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
$seiten = ['Einstellungen' => EinstAnsicht::seite($m), 'Einlesen' => EinlesenAnsicht::seite($m, []), 'Bescheide' => BescheidAnsicht::seite([]), 'Vergleich' => VergleichAnsicht::seite(['q' => '2027-1'])];
foreach (['', '35100', '35110', '03230', 'aok', 'video', 'pruefzeit'] as $x) $seiten["Grenze $x"] = GrenzeAnsicht::seite(['q' => '2027-1', 'g' => $x]);
foreach (['2026-4', '2027-1'] as $q) foreach (['', 'voraussetzungen', 'zahlen', 'fragen'] as $x) $seiten["Zuschläge $q $x"] = ZuschlagAnsicht::seite($m, ['q' => $q, 'ansicht' => $x]);
foreach ($seiten as $n => $h) { check(strlen($h) > 300, "$n ist leer"); check(!preg_match('/Bayern|KVB\\b|HW002|20\. des zweiten|Anlage 3\b|AOK_BY|_BY_/u', $h, $t), "$n nennt " . ($t[0] ?? '')); }
check(str_contains($seiten['Grenze 35100'], 'gibt es für Ihre KV hier noch nicht') && str_contains($seiten['Grenze 35100'], '<strong>12</strong>') && !preg_match('/Verglichen wird mit|Schwelle|steht die Ziffer nicht/', $seiten['Grenze 35100']), '35100 ohne Schwellen: nur die eigenen Zahlen');
check(str_contains($seiten['Einstellungen'], 'beendet, galt bis zum 4. Quartal 2026') && str_contains($seiten['Zuschläge 2027-1 '], 'Der Vertrag TK BW galt nur bis zum 4. Quartal 2026') && !str_contains($seiten['Zuschläge 2026-4 '], 'galt nur bis'), 'das Ende steht da');
check(str_contains($seiten['Einlesen'], 'Dateien aus T2med') && !str_contains($seiten['Einlesen'], 'Prüfungsstelle') && !str_contains($seiten['Einstellungen'], 'Prüfungsvereinbarung'), 'keine Prüfungsstelle');

// ---- Die mitgelieferten Pakete für BW, sobald es sie gibt
Pakete::$ordner = $echt; Pakete::$bestand = $bestand; $mit = Pakete::vertraege('BW', 'hausarzt'); $by = Pakete::vertraege('BY', 'hausarzt');
if ($mit) {
    check(($f = (static function (): array { $f = null; Pakete::alle($f); return $f; })()) === [], 'mitgelieferte gelten: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
    foreach (['TK_HZV', 'SI_IKK_HZV', 'BKK_BAHN_HZV', 'AOK_BY_HZV', 'EK_BY_HZV'] as $v) { $s = Gruppen::stamm($v); check($s === $v ? !isset($mit[$v]) || Pakete::reihe('hzv', 'hausarzt', 'BW', $v)[0]['land'] === 'BW' : isset($mit[$s]), "$v wird in BW zu $s"); check((new Gruppen())->vertrag($v) !== ($by[$v] ?? '-') || isset($mit[$s]), "$v heißt in BW nicht wie in Bayern"); }
    $l = Regelwerk::dmpFristen('2026-4'); if ($l) check(Regelwerk::dmpTage()[0] === (array_column($l, 'tage', 'id')[Pakete::reihe('kv', 'hausarzt', 'BW')[0]['dmp']['bezahlt_bis']] ?? 0), 'Frist aus dem KV-Paket');
    Einst::weg('vertraege'); $h = ['Einstellungen' => EinstAnsicht::seite($m), 'Bescheide' => BescheidAnsicht::seite([]), 'Einlesen' => EinlesenAnsicht::seite($m, [])]; foreach (['', '35100', 'pruefzeit'] as $x) $h["Grenze $x"] = GrenzeAnsicht::seite(['q' => '2026-4', 'g' => $x]);
    foreach (['2026-4', '2027-1'] as $q) foreach (['', 'zahlen', 'fragen'] as $x) $h["Zuschläge $q $x"] = ZuschlagAnsicht::seite($m, ['q' => $q, 'ansicht' => $x]);
    foreach ($h as $n => $t) check(!preg_match('/.{0,60}(Bayern|bayerisch|KVB\b|_BY_|HW002).{0,60}/u', $t, $x), "$n mit den mitgelieferten Paketen nennt " . ($x[0] ?? ''));
}
echo "Auswertung, anderes Land: ok\n";
