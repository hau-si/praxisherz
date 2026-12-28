<?php
declare(strict_types=1);
// Regelpakete: Schichten, Kopf, Signatur, zwei Verträge mit gleicher Ziffer, Land ohne Pakete, Anleitung und Programm im Gleichschritt. Alle Länder-, Vertrags- und Betragsangaben unter „HE“ sind erfunden.
require __DIR__ . '/hilfe.php'; require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use PraxisherzAuswertung\{Ansicht, Einst, Gruppen, Kennzahlen, Pakete, Patienten, Patientenhinweise, Quartal, Rechnung, Regelstand, Regelwerk, Speicher, Vergleich, Warnung, Zuschlaege, Ziffernsuche};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3); $echt = Pakete::$ordner; heute('2027-02-10');
// ---- Mitgeliefertes
$alle = Pakete::alle($fehler); check($fehler === [] && count($alle) >= (AW_ZUSATZ === '' ? 2 : 18), 'alle mitgelieferten Pakete gelten: ' . json_encode($fehler, JSON_UNESCAPED_UNICODE));
foreach ($alle as $r => $l) foreach ($l as $d) check($d['quellen'] !== [] && $d['geprueft_am'] !== '' && $d['fassung'] >= 1, "$r: Stand und Quelle");
foreach ($alle as $r => $l) if (str_starts_with($r, 'hzv/') || str_starts_with($r, 'kranz/')) { $v = explode('/', $r)[2]; $t = (string)json_encode($l); foreach (Pakete::vertraege('BY', 'hausarzt') as $x => $_) check($x === $v || !str_contains($t, (string)$x), "$v kennt $x"); }
check(!preg_match('/Bayern|"BY"|_HZV/', (string)json_encode(array_map(static fn(array $d): array => array_diff_key($d, ['quellen' => 1]), $alle['bund/hausarzt']), JSON_UNESCAPED_UNICODE)), 'Bund ohne Bayerisches');
// Kein Land, kein Fach und kein Vertrag im Programm, nur in den Paketen (Kommentare ausgenommen)
$kuerzel = implode('|', array_map(preg_quote(...), array_keys(Praxisherz\Core\Verzeichnis::HZV_VERTRAEGE['BY'])));
foreach ([...glob("$wurzel/modules/auswertung/{src,lib,public}/*.php", GLOB_BRACE), ...glob("$wurzel/modules/auswertung/public/assets/*.js")] as $f) {
    $t = str_ends_with($f, '.js') ? (string)file_get_contents($f) : implode('', array_map(static fn(array|string $x): string => is_array($x) ? (in_array($x[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $x[1]) : $x, token_get_all((string)file_get_contents($f))));
    check(preg_match("/[\"']BY[\"']|[\"']hausarzt|$kuerzel|\\bAOK\\b|\\bBKK\\b|\\bIKK\\b|KVB\\b|Bayern/u", $t, $m) === 0, basename($f) . ' nennt ' . ($m[0] ?? ''));
}
// Der Haftungssatz: ein Wortlaut, in der Basis gleich, nie im Agent
check(str_contains((string)file_get_contents("$wurzel/core/php/SicherungsWeg.php"), "'" . Ansicht::HAFTUNG . "'"), 'Basis: gleicher Wortlaut');
foreach (['SicherungsSeite', 'HinweiseSeite', 'RechnungenSeite'] as $s) check(str_contains((string)file_get_contents("$wurzel/core/php/$s.php"), 'SicherungsWeg::HAFTUNG'), "$s zeigt ihn beim Einschalten");
check(str_contains((string)file_get_contents("$wurzel/modules/kasse/public/assets/vorgaenge.js"), "'" . Ansicht::HAFTUNG . "'"), 'Kasse, Noch in T2med buchen: gleicher Wortlaut');
foreach (['docs/REGELPAKETE.md', 'modules/auswertung/README.md', 'core/hilfe/auswertung.md'] as $f) check(substr_count((string)file_get_contents("$wurzel/$f"), Ansicht::HAFTUNG) === 1, "$f nennt den Haftungssatz einmal");
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$wurzel/core/client", FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile() && $f->getSize() < 3_000_000) check(!str_contains((string)file_get_contents($f->getPathname()), 'Ohne Gewähr auf Richtigkeit'), 'nicht im Agent: ' . $f->getFilename());

// ---- Anleitung und Programm kennen dieselben Wörter
$text = (string)file_get_contents("$wurzel/docs/REGELPAKETE.md"); $klasse = new ReflectionClass(Patientenhinweise::class);
foreach (['WENN', 'BRAUCHT', 'ZEITRAUM', 'ARTEN'] as $wo) foreach ($klasse->getConstant($wo) as $x) check(str_contains($text, "`$x`"), "die Anleitung kennt $x nicht");

// ---- Die Beispiele der Anleitung laufen durch die echte Prüfung
preg_match_all('/```json\n(.*?)```/s', (string)file_get_contents("$wurzel/docs/REGELPAKETE.md"), $m); $teile = array_values(array_filter($m[1], static fn(string $x): bool => str_contains($x, '"teile"'))); $b = array_values(array_filter(array_diff($m[1], $teile), static fn(string $x): bool => !str_contains($x, '"praxisherz-ziffern"'))); check(count($teile) === 1 && count($b) === 8, 'Beispiele in der Anleitung: ' . count($b));
$b2 = json_decode((string)file_get_contents("$echt/bund/hausarzt/2026-4.json"), true); $echtes = Regelwerk::hinweise($b2, null, []); $x = json_decode('{' . $teile[0] . '}', true); check(is_array($x), 'Beispiel zu „teile“ ist JSON'); $w = ['diagnosegruppen' => ['diabetes' => ['E11*']] + $echtes['diagnosegruppen'], 'qualifikationen' => ['geraet' => ['name' => 'Gerät', 'ziffern' => []]] + $echtes['qualifikationen']] + $echtes;
$w['regeln'][] = $x + ['kennung' => 'beispiel-teile', 'art' => 'moeglich', 'wichtigkeit' => 3, 'bereich' => 'X', 'versorgung' => 'hzv', 'vertrag' => ['TK_HZV'], 'frage' => 'Offen?', 'warum' => 'x', 'quelle' => 'x', 'sicher' => 'belegt', 'an' => true, 'ab' => '', 'bis' => '']; check(Patientenhinweise::pruefen($w) === [], 'Beispiel zu „teile“ besteht die Prüfung: ' . json_encode(Patientenhinweise::pruefen($w), JSON_UNESCAPED_UNICODE));
$teil = static function (string $t): array { $d = json_decode(str_starts_with(trim($t), '{') ? $t : '{' . $t . '}', true); check(is_array($d), 'kein JSON: ' . substr($t, 0, 80)); return $d; };
[$kopf, $za, $zb, $regel, $posten, $kosten, $preise, $pruefung] = array_map($teil, $b);
Pakete::$bestand = ''; $o = $dir . '/pakete'; $schreib = static function (array $d, ?string $wohin = null) use ($o): string { $f = ($wohin ?? $o) . '/' . implode('/', array_filter([$d['art'], $d['land'] ?? '', $d['vertrag'] ?? '', $d['fach'][0], $d['von']])) . '.json'; if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true); file_put_contents($f, (string)json_encode($d, JSON_UNESCAPED_UNICODE)); return $f; };
$neu = static function () use (&$n, $o): array { Pakete::$ordner = $o . str_repeat('/.', ++$n); Pakete::alle($f); return $f; };      // anderer Name desselben Ordners: neu laden
foreach (glob("$echt/bund/hausarzt/*.json") as $f) $schreib(json_decode((string)file_get_contents($f), true));
$anl = ['regeln' => [$regel]] + $posten + $kosten + array_diff_key($preise, ["vertrag" => 1]) + $kopf; $schreib($anl); check(($f = $neu()) === [], 'Anleitung: Kopf, Regel, Vergütung: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
$kv = ['art' => 'kv', 'name' => 'KV Hessen, Hausarzt', 'quellen' => ['vereinbarung' => ['name' => 'Prüfungsvereinbarung (erfunden)', 'url' => '']]] + $pruefung + array_diff_key($kopf, array_flip(['vertrag', 'kurz', 'stand', 'kontakte', 'chroniker', 'diagnosegruppen', 'gruppen', 'ziffern', 'regeln', 'posten']));
$schreib($kv); check(($f = $neu()) === [], 'Anleitung: Prüfschwellen: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
praxis('HE', 'Hessen'); check(Einst::vertraege() === ['BEISPIEL_HZV'] && Warnung::schwellen('2027-1')['ziffer'] === ['gelb' => 70, 'abweichung' => 150, 'betrag' => 2000, 'praxen' => 40] && Regelstand::kv('2027-1') === null, 'Hessen mit kleinem KV-Paket: Schwellen, aber keine Zuschläge');
check(in_array($regel['kennung'], array_column(Patienten::paket('2027-1')['regeln'], 'kennung'), true), 'die Regel der Anleitung arbeitet');
// Das Rechenbeispiel der Anleitung
$z = static fn(string $v, string $x, int $n, int $euro = 0): array => ['vertrag' => $v . '_S1', 'ziffer' => $x, 'anzahl' => $n, 'summe' => $euro * 1_000_000_000, 'punkte' => 0];
$r = Rechnung::rechnen(['quartal' => '2027-1', 'kv' => null, 'hzv' => Regelwerk::hzv('2027-1'), 'ebm' => [], 'ebm_vor' => [], 'hzv_zeilen' => [$z('BEISPIEL_HZV', '9000', 150), $z('BEISPIEL_HZV', '9003', 70), $z('BEISPIEL_HZV', '9035', 45)], 'a' => ['e.BEISPIEL_HZV' => 200, 'k.BEISPIEL_HZV' => 150, 'k1.BEISPIEL_HZV' => 5, 'k2.BEISPIEL_HZV' => 85, 'k3.BEISPIEL_HZV' => 60], 'eigene' => []])['hzv'];
check(array_column($r['vertraege']['BEISPIEL_HZV']['posten'], 'betrag', 'id') === ['struktur' => 1000 * 1_000_000_000, 'grund' => 6175 * 1_000_000_000, 'chronisch' => 2100 * 1_000_000_000, 'gespraech' => 740 * 1_000_000_000], 'Rechenbeispiel der Anleitung: ' . json_encode($r['vertraege']));

// Fristen für DMP-Dokumentationen: nur im KV-Paket, vollständig und mit Quelle
preg_match('/"dmp": (\{ "fristen".*?\n\] \})/s', $text, $m); $dmp = ['dmp' => json_decode($m[1] ?? '', true)];
$schreib($kv + $dmp); check(($f = $neu()) === [] && array_column(Regelwerk::dmpFristen('2027-1'), 'id') === ['puenktlich', 'frueh'], 'Fristen der Anleitung: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
foreach ([['tage' => 400], ['monat' => 1], ['quelle' => 'x'], ['id' => 'A'], ['name' => ''], ['programme' => ['x']], ['betrag' => 5]] as $x) { $falsch = $dmp; $falsch['dmp']['fristen'][0] = $x + $falsch['dmp']['fristen'][0]; $schreib($kv + $falsch); check(str_contains((string)json_encode($neu()), 'dmp: Jede Frist'), 'Frist: ' . json_encode($x)); }
foreach ([['bezahlt_bis' => 'nie'], ['verfallen' => ['folge' => 'nie']], ['verfallen' => ['x' => 'puenktlich']], ['ziffern' => '92*'], ['keine' => '92*'], ['betrag' => 5]] as $x) { $falsch = $dmp; $falsch['dmp'] = $x + $falsch['dmp']; $schreib($kv + $falsch); check(str_contains((string)json_encode($neu()), 'bezahlt_bis'), 'beanstandet: ' . json_encode($x)); }
$schreib($kv); $neu(); check(Regelwerk::dmpFristen('2027-1') === [], 'ohne Angabe keine Frist');

// ---- Zwei Verträge, gleiche Ziffer, anderer Name und Betrag
foreach (['A' => $za, 'B' => $zb] as $n1 => $x) $schreib($x + ['name' => "Kasse $n1", 'kurz' => "Kasse $n1", 'posten' => [['id' => 'zuschlag', 'name' => 'Zuschlag', 'art' => 'je', 'betrag' => '9003', 'zaehler' => ['9003']]], 'leistungsgruppen' => $n1 === 'A' ? [['id' => 'chroniker', 'name' => 'Chroniker', 'hzv' => ['9003']]] : [], 'chroniker' => $n1 === 'A' ? ['9003'] : [], 'regeln' => []] + $kosten + $kopf);
check(($f = $neu()) === [], 'zwei Verträge: ' . json_encode($f, JSON_UNESCAPED_UNICODE)); $g = new Gruppen();
check($g->name('hzv', 'BEISPIEL_A_HZV_S3', '9003', 'x') === 'Chronikerpauschale' && $g->name('hzv', 'BEISPIEL_B_HZV', '9003', 'x') === 'Betreuungszuschlag ab 65 Jahren' && $g->name('hzv', 'ANDERER_HZV', '9003', 'Text der Datei') === 'Text der Datei', 'Name nur aus dem eigenen Vertrag');
check($g->gruppe('hzv', 'BEISPIEL_A_HZV', '9003') === 'chroniker' && $g->gruppe('hzv', 'BEISPIEL_B_HZV', '9003') === 'sonstige', 'Gruppe nur aus dem eigenen Vertrag');
// Eine EBM-Ziffer mit Namen bekommt in der HZV keinen geliehenen
check($g->name('ebm', '', '03000', 'x') !== 'x' || $g->name('ebm', '', '03230', 'x') !== 'x', 'EBM hat Namen'); check($g->name('hzv', 'BEISPIEL_A_HZV', '03230', 'x') === 'x' && $g->gruppe('hzv', 'BEISPIEL_A_HZV', '03230') === 'sonstige', 'nichts aus dem EBM geliehen');
$r = Rechnung::rechnen(['quartal' => '2027-1', 'kv' => null, 'hzv' => Regelwerk::hzv('2027-1'), 'ebm' => [], 'ebm_vor' => [], 'hzv_zeilen' => [$z('BEISPIEL_A_HZV', '9003', 2), $z('BEISPIEL_B_HZV', '9003', 2)], 'a' => ['verband' => true], 'eigene' => []])['hzv']['vertraege'];
check(array_column($r['BEISPIEL_A_HZV']['posten'], 'betrag') === [60 * 1_000_000_000] && array_column($r['BEISPIEL_B_HZV']['posten'], 'betrag') === [25 * 1_000_000_000], 'Betrag je Vertrag: ' . json_encode($r));
$hz = "Vertrag;Ziffer;Leistungstext;Anzahl;Betrag;Summe\nBEISPIEL_A_HZV;9003;Text;10;30;300\nBEISPIEL_B_HZV;9003;Text;4;12,5;50\n"; lies($hz, '2026-4'); $w = new Vergleich('2026-4', $g);
check($w->finde('hzv', 'BEISPIEL_A_HZV', '9003', '')['jetzt'] === 10 && $w->finde('hzv', 'BEISPIEL_B_HZV', '9003', '')['jetzt'] === 4, 'nie über Verträge zusammengezählt');
// Gleiche Kennung in zwei Verträgen: je Vertrag die eigenen Ziffern; widersprechen darf sie sich nicht
$schreib(['regeln' => [['kennung' => 'he-gleich', 'vertrag' => ['BEISPIEL_A_HZV'], 'quelle' => 'A'] + $regel]] + $za + ['name' => 'Kasse A', 'kurz' => 'Kasse A', 'posten' => []] + $kopf);
$schreib(['regeln' => [['kennung' => 'he-gleich', 'vertrag' => ['BEISPIEL_B_HZV'], 'quelle' => 'B', 'um' => ['9035'], 'wenn' => ['hat_nicht' => ['9035']] + $regel['wenn']] + $regel]] + $zb + ['name' => 'Kasse B', 'kurz' => 'Kasse B', 'posten' => []] + $kopf);
check($neu() === [], 'gleiche Regel zweimal'); $x = array_column(Patienten::paket('2027-1')['regeln'], null, 'kennung')['he-gleich'];
check($x['vertrag'] === ['BEISPIEL_A_HZV', 'BEISPIEL_B_HZV'] && Regelwerk::fuerVertrag($x, 'BEISPIEL_A_HZV')['um'] === ['9003'] && Regelwerk::fuerVertrag($x, 'BEISPIEL_B_HZV')['um'] === ['9035'] && Regelwerk::fuerVertrag($x, 'BEISPIEL_B_HZV')['quelle'] === 'B', 'je Vertrag eigene Ziffern und Quelle');

// ---- Kopf und Aufbau
$schlecht = static function (array $d, string $soll) use ($schreib, $neu, $o): void { $f = $schreib($d); $x = $neu(); check(str_contains((string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $soll), "$soll: " . json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); unlink($f); };
$rt = ['vertrag' => ['TEST_HZV']] + $regel;
foreach ([[['format' => 1], 'format oder art'], [['unsinn' => []], 'Unbekannter Abschnitt'], [['braucht' => ['bund/hausarzt' => 9]], 'ab Fassung 9'], [['braucht' => ['bund/zahnarzt' => 1]], 'Braucht bund/zahnarzt'], [['braucht' => ['bund/hausarzt']], 'Mindestfassung'], [['modul_ab' => '99.0.0'], 'neuere Version'], [['quellen' => ['x' => ['name' => 'x', 'url' => '']]], 'anlage'], [['geprueft_bis' => '2026-1'], 'von zuerst'], [['kurz' => ''], 'kurz oder stand'], [['quellen' => ['anlage' => ['name' => 'x', 'url' => 'http://example.org']]], 'unvollständig'],
    [['regeln' => [['vertrag' => ['ANDERER_HZV']] + $regel]], 'nur in ihrem Vertrag'], [['regeln' => [$rt, $rt]], 'doppelt'], [['regeln' => [['sicher' => 'unklar'] + $rt]], 'nicht belegt'], [['regeln' => [['um' => ['@gibtsnicht'], 'wenn' => ['hat_nicht' => ['@gibtsnicht']] + $regel['wenn']] + $rt]], 'unbekannt'], [['ziffern' => ['9003' => ['name' => 'x', 'betrag' => 3]]], 'Ziffer 9003']] as [$anders, $soll]) $schlecht(['vertrag' => 'TEST_HZV'] + $anders + ['regeln' => []] + $kopf, $soll);
// Falscher Aufbau: verständlich abgelehnt, nie ein Abbruch der Seite
foreach ([[['land' => ['HE']], 'land muss ein Text sein'], [['posten' => 'x'], 'posten ist falsch aufgebaut'], [['neu' => 0], 'neu ist falsch aufgebaut'], [['kontakte' => ['9000', 5]], 'kontakte ist falsch aufgebaut'], [['gruppen' => ['a' => '9003']], 'gruppen ist falsch aufgebaut'], [['leistungsgruppen' => [['name' => 'x']]], 'braucht id und name'],
    [['ziffern' => ['9003' => ['name' => 'x', 'betrag' => 3, 'je' => 'tag', 'quelle' => ['a']]]], 'Aufbau stimmt nicht'], [['liste_palliativ' => ['satz' => 'x']], 'braucht regel und satz']] as [$anders, $soll]) { $f = $schreib(['land' => 'HE', 'regeln' => []] + $anders + $kopf); file_put_contents($f, (string)json_encode($anders + ['regeln' => []] + $kopf, JSON_UNESCAPED_UNICODE)); $x = json_encode($neu(), JSON_UNESCAPED_UNICODE); check(str_contains((string)$x, $soll), "$soll: $x"); unlink($f); }
$schlecht(['regeln' => [$regel]] + $kv, 'gehören in das Paket ihres Vertrags'); $schreib($kv);
// KV mit Zuschlägen, aber ohne Sicherstellung: gilt und rechnet
if (AW_ZUSATZ !== '') {
$by = json_decode((string)file_get_contents(AW_ZUSATZ . '/kv/BY/hausarzt/2026-4.json'), true); $ohne = ['land' => 'HE', 'name' => 'KV Hessen, Hausarzt', 'posten' => array_values(array_filter($by['posten'], static fn(array $p): bool => !str_starts_with($p['id'], '97'))), 'betraege' => array_filter($by['betraege'], static fn(string $k): bool => !str_starts_with($k, '97'), ARRAY_FILTER_USE_KEY)] + array_diff_key($by, ['sicherstellung' => 1, 'dazu' => 1, 'frueher' => 1]);
$f = $schreib($ohne); check(($x = $neu()) === [], 'KV ohne Sicherstellung: ' . json_encode($x, JSON_UNESCAPED_UNICODE)); $x = Rechnung::rechnen(['quartal' => '2027-1', 'kv' => Regelwerk::kv('2027-1'), 'hzv' => null, 'ebm' => [['ziffer' => '03003', 'anzahl' => 500, 'summe' => 0, 'punkte' => 0]], 'ebm_vor' => [], 'hzv_zeilen' => [], 'a' => [], 'eigene' => []])['kv'];
check($x['bereiche'] === [] && !preg_match('/"97(009|010)/', (string)json_encode($x['posten'] ?? $x)), 'nichts aus Bayern dazu'); unlink($f); $schreib($kv);
}
$f = $schreib($kopf); mkdir("$o/hzv/BW/BEISPIEL_HZV/hausarzt", 0755, true); rename($f, "$o/hzv/BW/BEISPIEL_HZV/hausarzt/2027-1.json"); check(str_contains((string)json_encode($neu()), 'Der Ort der Datei'), 'falscher Ort'); unlink("$o/hzv/BW/BEISPIEL_HZV/hausarzt/2027-1.json");
// Neuere Datei übernimmt, was sie nicht nennt; alte Quartale behalten ihre Werte
$schreib(['regeln' => []] + $kosten + ['ziffern' => $za['ziffern'], 'posten' => [['id' => 'z', 'name' => 'Zuschlag', 'art' => 'je', 'betrag' => '9003', 'zaehler' => ['9003']]]] + $kopf);
$schreib(['von' => '2027-3', 'geprueft_bis' => '2027-3', 'fassung' => 2, 'ziffern' => ['9003' => ['name' => 'Neu', 'betrag' => 31, 'je' => 'quartal', 'quelle' => 'anlage']]] + array_diff_key($kopf, array_flip(['regeln', 'posten', 'gruppen', 'diagnosegruppen'])));
check($neu() === [], 'zweite Datei'); $preis = static fn(string $q): mixed => Regelwerk::hzv($q)['vertraege']['BEISPIEL_HZV']['posten'][0]['betrag'] ?? null; check($preis('2027-1') == 30 && $preis('2027-2') == 30 && $preis('2027-3') == 31, 'jedes Quartal mit seinem Stand');

// ---- Geladene Pakete (die Basis legt sie ab): nur mit gültiger Signatur, nie eine ältere Fassung. Ab Werk gilt genau der Schlüssel des Lizenzservers.
$pem = array_map(static fn(string $f): string => base64_encode(substr((string)base64_decode((string)preg_replace('/-----[^-]+-----|\s/', '', (string)file_get_contents($f))), -32)), glob("$wurzel/installer/lizenz/keys/*.pem"));
$werk = Pakete::$schluessel; $ab = array_map(static fn(string $n): string => (string)(new ReflectionProperty(Pakete::class, $n))->getDefaultValue(), ['geladen', 'bestand']); $py = (string)file_get_contents("$wurzel/core/lib/praxisherz/module.py");
check($werk === $pem && $ab === ['/var/lib/praxisherz/lizenz/regelpakete', '/var/lib/praxisherz/lizenz/regelpakete-bestand'] && str_contains($py, "'$ab[0]/'") && str_contains($py, "'$ab[1]/'"), 'Schlüssel und Ordner wie in der Basis');
$da = Pakete::$geladen = $dir . '/geladen'; $paar = sodium_crypto_sign_keypair(); $f = $schreib(['name' => 'Aus dem Datenordner', 'fassung' => 5] + $kopf, $da);
$name = static fn(): string => (string)(Pakete::vertraege('HE', 'hausarzt')['BEISPIEL_HZV'] ?? ''); $sig = static function (string $f) use ($paar): void { file_put_contents("$f.sig", base64_encode(sodium_crypto_sign_detached((string)file_get_contents($f), sodium_crypto_sign_secretkey($paar)))); };
check(str_contains((string)json_encode($neu(), JSON_UNESCAPED_UNICODE), 'Signatur') && $name() !== 'Aus dem Datenordner', 'ohne Signatur nicht benutzt'); $sig($f); check($neu() !== [] && $name() !== 'Aus dem Datenordner', 'Signatur eines unbekannten Schlüssels');
Pakete::$schluessel = [base64_encode(sodium_crypto_sign_publickey($paar))]; check($neu() === [], 'mit Schlüssel gültig'); check(Pakete::zum(Pakete::reihe('hzv', 'hausarzt', 'HE', 'BEISPIEL_HZV'), '2027-1')['name'] === 'Aus dem Datenordner', 'geht vor');
file_put_contents($f, str_replace('Datenordner', 'Datenordnex', (string)file_get_contents($f))); check(str_contains((string)json_encode($neu(), JSON_UNESCAPED_UNICODE), 'Signatur') && Pakete::zum(Pakete::reihe('hzv', 'hausarzt', 'HE', 'BEISPIEL_HZV'), '2027-1')['fassung'] === 1, 'verändert: es gilt wieder das mitgelieferte');
// Gültig signiert, aber fehlerhaft: Die mitgelieferte gilt weiter, eine gute daneben auch
$f2 = $schreib(['name' => 'Fremde Regel', 'fassung' => 7, 'regeln' => [['vertrag' => ['ANDERER_HZV']] + $regel]] + $kopf, $da); $sig($f2); $x = (string)json_encode($neu(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $jetzt = static fn(): ?array => Pakete::zum(Pakete::reihe('hzv', 'hausarzt', 'HE', 'BEISPIEL_HZV'), '2027-1');
check(str_contains($x, 'geladen: hzv/HE/BEISPIEL_HZV/hausarzt/2027-1') && str_contains($x, 'nur in ihrem Vertrag') && $jetzt()['fassung'] === 1, "fehlerhafte Datei: es gilt wieder die mitgelieferte: $x");
$schreib(['name' => 'Braucht Neues', 'fassung' => 8, 'braucht' => ['bund/hausarzt' => 9]] + $kopf, $da); $sig($f2); $x = (string)json_encode($neu(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); check(str_contains($x, 'ab Fassung 9') && $jetzt()['fassung'] === 1, "fehlende Voraussetzung: $x");
$bu = json_decode((string)file_get_contents("$echt/bund/hausarzt/2026-4.json"), true); $fb = $schreib(['fassung' => 7, 'diagnosegruppen' => [], 'regeln' => [], 'neu' => []] + $bu, $da); $sig($fb); $x = $neu(); check(Pakete::reihe('bund', 'hausarzt') !== [] && $jetzt() !== null, 'Bund ohne Gruppen lässt den Vertrag nicht verschwinden: ' . json_encode($x, JSON_UNESCAPED_UNICODE)); unlink($fb);
$schreib(['name' => 'Aus dem Datenordner', 'fassung' => 5] + $kopf, $da); $sig($f);
$schreib(['fassung' => 9] + $kopf); $sig($f); check($neu() === [] && $jetzt()['fassung'] === 9 && $jetzt()['woher'] === '', 'ältere Fassung nicht zurückspielen, ohne Meldung');
$schreib(['fassung' => 5] + $kopf); check($neu() === [] && $jetzt()['woher'] === '', 'gleiche Fassung: die mitgelieferte'); $schreib(['fassung' => 1] + $kopf); check($neu() === [] && $jetzt()['fassung'] === 5 && $jetzt()['woher'] === 'geladen', 'geladen geht vor');
// Fehlerhafte neue Fassung über einer guten geladenen: Die vorige gilt weiter, die Meldung bleibt; auch wenn nur das Zusammenspiel nicht passt oder gerade die Unterschrift fehlt
$v = substr($f, 0, -5) . '.5.vorher'; copy($f, $v); copy("$f.sig", "$v.sig");
foreach (['nur in ihrem Vertrag' => ['regeln' => [['vertrag' => ['ANDERER_HZV']] + $regel]], 'ab Fassung 9' => ['braucht' => ['bund/hausarzt' => 9]], 'Unbekannter Abschnitt' => ['programm' => 'x']] as $was => $x) { $schreib($x + ['name' => 'Neu und falsch', 'fassung' => 6] + $kopf, $da); $sig($f); $m = $neu();
    check(str_contains((string)json_encode($m, JSON_UNESCAPED_UNICODE), $was) && count($m) === 1 && $jetzt()['fassung'] === 5 && $jetzt()['woher'] === 'geladen', "vorige gilt: $was"); }
// Auch die Fassung dazwischen war schon falsch, und 10 kommt nach 9: Die letzte gute gilt weiter
$w = array_map(static fn(int $n): string => substr($f, 0, -5) . ".$n.vorher", [9, 10]); foreach ([9, 10] as $i => $n) { $schreib(['programm' => 'x', 'name' => 'Falsch', 'fassung' => $n] + $kopf, $da); $sig($f); rename($f, $w[$i]); rename("$f.sig", "$w[$i].sig"); }
$schreib(['programm' => 'x', 'name' => 'Falsch', 'fassung' => 11] + $kopf, $da); $sig($f); check($neu() !== [] && $jetzt()['fassung'] === 5 && $jetzt()['woher'] === 'geladen', 'drei falsche hintereinander');
$x = (new ReflectionMethod(PraxisherzAuswertung\EinstAnsicht::class, 'pakete'))->invoke(null, $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], "$dir/verb", "$dir/schluessel"), new Gruppen()); check(str_contains($x, 'Ein geladenes Regelpaket hat einen Fehler. Es gilt weiter, was vorher galt.') && strpos($x, 'Ein geladenes') < strpos($x, 'Unbekannter Abschnitt'), 'erst ein einfacher Satz, dann die Einzelheiten');
$schreib(['name' => 'Gut', 'fassung' => 10] + $kopf, $da); $sig($f); rename($f, $w[1]); rename("$f.sig", "$w[1].sig"); $schreib(['programm' => 'x', 'name' => 'Falsch', 'fassung' => 11] + $kopf, $da); $sig($f); check($neu() !== [] && $jetzt()['fassung'] === 10, 'die neueste gute');
foreach ($w as $x) { unlink($x); unlink("$x.sig"); }
file_put_contents("$f.sig", 'x'); check($neu() !== [] && $jetzt()['fassung'] === 5, 'Unterschrift passt gerade nicht: vorige'); file_put_contents("$v.sig", 'x'); check($neu() !== [] && $jetzt()['fassung'] === 1, 'keine passt: mitgeliefert');
unlink($v); unlink("$v.sig"); unlink($f); unlink("$f.sig"); Pakete::$geladen = '/root/gibt-es-nicht'; check($neu() === [], 'ohne Ordner still'); Pakete::$geladen = $da; Pakete::$schluessel = [];

// ---- Bestand: Was eine frühere Version des Moduls noch mitbrachte, gilt weiter. Geladen > Bestand > mitgeliefert, nie eine kleinere Fassung; ohne Signatur, aber mit voller Prüfung.
unlink("$o/hzv/HE/BEISPIEL_HZV/hausarzt/2027-3.json"); $werkseitig = "$o/hzv/HE/BEISPIEL_HZV/hausarzt/2027-1.json"; $nur = (string)file_get_contents($werkseitig); $alt = "$dir/bestand-he"; Pakete::$bestand = $alt; $woher = static fn(): array => [$jetzt()['fassung'] ?? 0, $jetzt()['woher'] ?? '-'];
check(Pakete::$ordner !== $alt && $neu() === [] && $woher() === [1, ''], 'ohne Bestandsordner still'); $b = $schreib(['name' => 'Aus dem Bestand', 'fassung' => 3] + $kopf, $alt); check($neu() === [] && $woher() === [3, 'bestand'] && $jetzt()['name'] === 'Aus dem Bestand', 'Bestand ohne Signatur, höhere Fassung: ' . json_encode($woher()));
unlink($werkseitig); check($neu() === [] && $woher() === [3, 'bestand'], 'nicht mehr mitgeliefert: der Bestand gilt'); $schreib(['fassung' => 3] + $kopf); check($neu() === [] && $woher() === [3, ''], 'gleiche Fassung mitgeliefert: die mitgelieferte'); unlink($werkseitig);
Pakete::$schluessel = [base64_encode(sodium_crypto_sign_publickey($paar))]; $f = $schreib(['name' => 'Geladen', 'fassung' => 3] + $kopf, $da); check($neu() !== [] && $woher() === [3, 'bestand'], 'geladen ohne Signatur: Bestand'); $sig($f); check($neu() === [] && $woher() === [3, 'geladen'], 'geladen geht dem Bestand vor');
$schreib(['fassung' => 2] + $kopf, $da); $sig($f); check($neu() === [] && $woher() === [3, 'bestand'], 'ältere geladene Fassung nicht zurückspielen');
$schreib(['programm' => 'x', 'fassung' => 6] + $kopf, $da); $sig($f); check($neu() !== [] && $woher() === [3, 'bestand'], 'geladene ist falsch: Bestand'); $schreib(['braucht' => ['bund/hausarzt' => 9], 'fassung' => 6] + $kopf, $da); $sig($f); check($neu() !== [] && $woher() === [3, 'bestand'], 'geladene passt nicht zum Bund: Bestand');
foreach (['programm' => ['programm' => 'x'], 'Zusammenspiel' => ['braucht' => ['bund/hausarzt' => 9]]] as $was => $x) { $schreib($x + ['fassung' => 4] + $kopf, $alt); $schreib(['name' => 'Geladen', 'fassung' => 5] + $kopf, $da); $sig($f); check($neu() === [] && $woher() === [5, 'geladen'], "Bestand falsch ($was), geladen gut: nichts mehr zu melden: " . json_encode($neu()));
    unlink($f); unlink("$f.sig"); $m = $neu(); check(array_keys($m) === ['bestand: hzv/HE/BEISPIEL_HZV/hausarzt/2027-1'] && $jetzt() === null, "Bestand falsch ($was): gilt nicht: " . json_encode($m)); }
$x = (new ReflectionMethod(PraxisherzAuswertung\EinstAnsicht::class, 'pakete'))->invoke(null, $GLOBALS['aw_test_modul'], new Gruppen()); check(str_contains($x, 'aus Ihrer früheren Version passt nicht mehr') && str_contains($x, Pakete::HOLEN), 'falscher Bestand: Weg zu den Zusatzinhalten');
file_put_contents($werkseitig, $nur); check(count($neu()) === 1 && $woher() === [1, ''], 'falscher Bestand: das Mitgelieferte'); unlink($b); Pakete::$bestand = ''; Pakete::$schluessel = []; $neu();

// ---- Ziffernkranz: eigene Datei ohne Fach, dieselbe Prüfung und Signatur; Zeiträume gelten nur, wenn sie das ganze Quartal decken
$kz = static function (array $mehr, string $wo) use ($sig, $da): string {
    $d = $mehr + ['format' => 2, 'art' => 'kranz', 'land' => 'HE', 'vertrag' => 'BEISPIEL_HZV', 'name' => 'Beispiel, Ziffernkranz', 'stand' => '01.01.2027', 'fassung' => 1, 'von' => '2027-1', 'geprueft_bis' => '2027-1', 'geprueft_am' => '2026-12-20', 'modul_ab' => '0.1.0-beta.6', 'quellen' => ['kranz' => ['name' => 'Ziffernkranz', 'url' => 'https://example.org/kranz.pdf']],
        'ziffern' => ['95001' => [['art' => 'pauschale', 'seite' => 1]], '95002' => [['art' => 'einzel', 'hzv' => '9002', 'bis' => '2027-02-15', 'seite' => 1], ['art' => 'pauschale', 'von' => '2027-02-16', 'seite' => 1]], '95003' => [['art' => 'einzel', 'hzv' => ['9003', '9004'], 'unklar' => 'Zwei Quellen, zwei Angaben.', 'seite' => 2]]], 'eigene' => ['9005'], 'kv' => ['95009']];
    @mkdir("$wo/kranz/HE/BEISPIEL_HZV", 0777, true); file_put_contents($f = "$wo/kranz/HE/BEISPIEL_HZV/2027-1.json", (string)json_encode($d)); if ($wo === $da) $sig($f); return $f;
};
$k = static fn(string $q = '2027-1'): array => array_keys(Pakete::kranz('HE', 'BEISPIEL_HZV', $q)['ziffern'] ?? []);
$fk = $kz([], $o); check($neu() === [] || !str_contains((string)json_encode($neu()), 'kranz'), 'Kranz gilt'); check($k() === [95001, 95003] && $k('2027-2') === [95001, 95002, 95003] && $k('2026-4') === [], 'Kranz je Quartal: ' . json_encode([$k(), $k('2027-2')]));
$zi = json_decode((string)file_get_contents($fk), true)['ziffern'];
foreach (['ohne HZV-Ziffer' => ['ziffern' => ['95002' => [['art' => 'einzel', 'seite' => 1]]] + $zi], 'überschneidet sich' => ['ziffern' => ['95002' => [['art' => 'pauschale', 'seite' => 1], ['art' => 'pauschale', 'von' => '2027-01-01', 'seite' => 1]]] + $zi], 'strittig ohne Ziffer' => ['ziffern' => ['95002' => [['art' => 'pauschale', 'strittig' => 'vielleicht woanders', 'seite' => 1]]] + $zi], 'zugleich KV' => ['kv' => ['95001']], 'mit Fach' => ['fach' => ['hausarzt']], 'fremdes Feld' => ['regeln' => []], 'ohne Quelle' => ['quellen' => ['x' => ['name' => 'X', 'url' => '']]]] as $was => $x) { $kz($x, $o); check(str_contains((string)json_encode($neu(), JSON_UNESCAPED_SLASHES), 'kranz/HE/BEISPIEL_HZV') && $k() === [], "Kranz $was abgelehnt"); }
$kz([], $o); $fd = $kz(['fassung' => 2, 'ziffern' => ['95007' => [['art' => 'zuschlag', 'seite' => 3]]]], $da); Pakete::$schluessel = []; $neu(); check($k() === [95001, 95003], 'Kranz aus dem Datenordner ohne Schlüssel nicht benutzt');
Pakete::$schluessel = [base64_encode(sodium_crypto_sign_publickey($paar))]; $neu(); check($k() === [95007], 'signierter Kranz geht vor'); file_put_contents($fd, ' ', FILE_APPEND); $neu(); check($k() === [95001, 95003], 'veränderter Kranz nicht'); Pakete::$schluessel = [];

// ---- Land ganz ohne Pakete: Bund läuft, nichts Bayerisches, HZV-Umsatz bleibt
Pakete::$ordner = $echt; check(Einst::vertraege() === [] && !Regelwerk::mitHzv() && Warnung::schwellen('2027-1') === null && Regelwerk::stelle() === null && Regelwerk::grenze('2027-1') === null, 'Hessen: keine Verträge, Schwellen, Grenzen');
$p = Patienten::paket('2027-1'); check(count($p['regeln']) > 80 && !preg_match('/_HZV"/', (string)json_encode($p)) && !array_filter($p['regeln'], static fn(array $x): bool => isset($x['vertrag'])) && Patientenhinweise::pruefen($p) === [], 'Bundesregeln laufen'); check(array_keys(Ziffernsuche::alleListen()) === ['chroniker'], 'Listen ohne HZV');
check((new Zuschlaege('2027-1'))->grund() !== '' && str_contains((new Zuschlaege('2027-1'))->grund(), 'Hessen'), 'ein Satz statt Zuschlägen'); check(Kennzahlen::reihe('2026-4')['2026-4']['w']['hzv'] === 350 * 1_000_000_000, 'HZV-Umsatz als Summe: ' . json_encode(Kennzahlen::reihe('2026-4')['2026-4']['w']));
check(Regelwerk::vergleich('honorar')['bund'] === true && Kennzahlen::fachgruppe()['name'] === 'Hausärzte bundesweit, 3/2024', 'Vergleich bundesweit');
praxis('HE', 'Hessen', ''); check(Patienten::paket('2027-1') === null && (new Gruppen())->gruppe('ebm', '', '03230') === 'sonstige', 'andere Fachrichtung: nichts springt ein');
bestand("$dir/by", __DIR__ . '/beispiel/pakete'); praxis(); Einst::vertraegeSetzen([]); check(Einst::vertraege() === [] && Einst::vertraegeGewaehlt() && !Regelwerk::mitHzv(), 'alle abgewählt ist auch eine Wahl');
echo "Auswertung, Regelpakete: ok\n";
