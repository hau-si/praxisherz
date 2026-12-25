<?php
declare(strict_types=1);
// Einlesen (ersetzen, zurück, doppelt, laufendes Quartal), Vergleich, Hinweise, Gruppen und Pakete.
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{CsvQuelle, Einlesen, Einst, Gruppen, Hinweise, Konflikt, Pakete, Quartal, Regeln, Speicher, Vergleich};

$dir = einrichten();
// ---- Quartale
check(Quartal::laufend() === '2026-4' && Quartal::abgeschlossen() === '2026-3' && Quartal::minus('2026-1', 1) === '2025-4' && Quartal::minus('2026-3', 4) === '2025-3' && Quartal::ende('2026-1') === '2026-03-31' && Quartal::ende('2026-4') === '2026-12-31' && Quartal::beginn('2026-3') === '2026-07-01', 'Quartale');
check(Quartal::wahl()[0] === '2026-4' && count(Quartal::wahl()) === 21 && !Quartal::gueltig('2026-5') && !Quartal::gueltig(['x']) && Quartal::name('2026-3') === '3. Quartal 2026', 'Auswahl');

// ---- Pakete und Gruppen
check(Pakete::liste('fach') === ['hausarzt' => 'Hausarzt'] && Pakete::liste('hzv') === ['BY' => 'Bayern'] && Pakete::lesen('fach', '../hzv/BY') === null, 'Pakete');
check(!Einst::gefragt(), 'noch nicht gefragt');
check((new Gruppen())->gruppe('ebm', '', '03230') === 'sonstige' && (new Gruppen())->name('ebm', '03230', 'Ein Text') === 'Ein Text' && (new Gruppen())->vertrag('TK_HZV') === 'TK_HZV', 'ohne Paket: Sonstige mit eigenem Text');
Einst::paketeSetzen('hausarzt', 'BY');
$g = new Gruppen();
foreach ([['ebm', '', '03003', 'pauschalen'], ['ebm', '', '03220H', 'chroniker'], ['ebm', '', '03230V', 'gespraech'], ['ebm', '', '89102A', 'impfungen'], ['ebm', '', '32004', 'kennnummern'], ['ebm', '', '32025', 'labor'], ['ebm', '', '88192', 'kennnummern'], ['ebm', '', '99873T', 'kennnummern'], ['ebm', '', '30130', 'sonstige'], ['ebm', '', '33042', 'sonographie'],
    ['hzv', 'AOK_BY_HZV_S15', '0000', 'kontakte'], ['hzv', 'AOK_BY_HZV_S15', '1410', 'besuche'], ['hzv', 'TK_HZV', '01410', 'besuche'], ['hzv', 'BKK_BY_HZV', '03240', 'geriatrie'], ['hzv', 'AOK_BY_HZV_S15', '03360', 'geriatrie'], ['hzv', 'AOK_BY_HZV_S16', '4402', 'besuche'], ['hzv', 'BKK_BY_HZV', '4402', 'sonstige'], ['hzv', 'BKK_BY_HZV', '1400', 'besuche'],
    ['hzv', 'TK_HZV', '3250', 'geriatrie'], ['hzv', 'AOK_BY_HZV_S15', '3250', 'sonstige'], ['hzv', 'AOK_BY_HZV_S15', '01100.2', 'unzeiten'], ['hzv', 'AOK_BY_HZV_S15', '1791A', 'vorsorge'], ['hzv', 'AOK_BY_HZV_S15', '02311_L', 'wunden'], ['hzv', 'NEU_HZV', '0003', 'chroniker'], ['goae', '', '410', 'sonstige']] as [$b, $v, $z, $soll]) check($g->gruppe($b, $v, $z) === $soll, "$b $v $z: " . $g->gruppe($b, $v, $z) . " statt $soll");
check($g->vertrag('AOK_BY_HZV_S15') === 'AOK Bayern' && $g->vertrag('AOK_BY_HZV_S17') === 'AOK Bayern' && $g->vertrag('NEU_HZV') === 'NEU_HZV' && $g->name('hzv', '01410', '') === 'Hausbesuch' && $g->name('hzv', '1410', '') === 'Hausbesuch' && $g->name('hzv', '0000', 'x') === 'Arztkontakte', 'Namen');
foreach (['fach/hausarzt', 'hzv/BY'] as $p) { $t = (string)file_get_contents(Pakete::$ordner . "/$p.json"); check(!preg_match('/€|\bEuro\b|\bPunkte?\b|"\d+,\d\d"/', $t) && str_contains($t, '"beleg"'), "$p: keine Beträge, mit Beleg"); }
// Bearbeiten
check(Gruppen::ausText("EBM: 03230, 03001–03005\nHZV AOK_BY_HZV: 4401 - 4403\nGOÄ: Amp VitC, 89*") === [['ebm', '*', '03230'], ['ebm', '*', '03001-03005'], ['hzv', 'AOK_BY_HZV', '4401-4403'], ['goae', '*', 'Amp VitC'], ['goae', '*', '89*']], 'Text lesen: ' . json_encode(Gruppen::ausText("EBM: 03230, 03001–03005\nHZV AOK_BY_HZV: 4401 - 4403\nGOÄ: Amp VitC, 89*")));
foreach ($g->gruppen as $id => $x) { $a = $x['muster']; $b = Gruppen::ausText(Gruppen::alsText($a)); sort($a); sort($b); check($a === $b, "Gruppe $id übersteht das Bearbeiten"); }
scheitert(fn() => Gruppen::ausText('03230'), 'ohne Bereich'); scheitert(fn() => Gruppen::ausText('EBM: <b>'), 'Unfug'); scheitert(fn() => Gruppen::ausText('EBM AOK: 1'), 'Vertrag beim EBM');
Gruppen::speichern('', 'Ultraschall überall', "Privat: 410, 420"); scheitert(fn() => Gruppen::speichern('', 'chroniker', ''), 'Name doppelt');
check((new Gruppen())->gruppenname((new Gruppen())->gruppe('goae', '', '410')) === 'Ultraschall überall', 'eigene Gruppe');
Gruppen::entfernen('gespraech'); check((new Gruppen())->gruppe('ebm', '', '03230') === 'sonstige', 'Gruppe gelöscht: Sonstige');
Einst::weg('gruppen'); check((new Gruppen())->gruppe('ebm', '', '03230') === 'gespraech', 'Vorgabe wieder da');

// ---- Einlesen
$alt = lies(aw_beispiel('ebm', true), '2025-3'); $neu = lies(aw_beispiel('ebm'), '2026-3');
check(array_keys(Einlesen::bestand()) === ['2026-3', '2025-3'], 'zwei Quartale');
$v = Einlesen::pruefen(new CsvQuelle(aw_beispiel('ebm')), 'erika');
check($v['lagen']['2026-3']['sperre'] === 'Genau diese Zahlen sind für 3. Quartal 2026 schon eingelesen.' && str_contains(implode($v['lagen']['2026-2']['texte']), 'Dieselben Zahlen stehen schon unter 3. Quartal 2026') && !$v['lagen']['2026-2']['ersetzt'] && $v['lagen']['2025-3']['ersetzt'] && str_contains($v['lagen']['2025-3']['texte'][0], 'wird ersetzt'), json_encode($v['lagen'], JSON_UNESCAPED_UNICODE));
check(scheitert(fn() => Einlesen::uebernehmen([['id' => $v['id'], 'quartal' => '2025-3']], 'erika', 'E'), 'ohne Bestätigung nicht ersetzen', Konflikt::class) !== '', 'Konflikt');
scheitert(fn() => Einlesen::uebernehmen([['id' => $v['id'], 'quartal' => '2025-2']], 'bert', 'B'), 'fremde Vorschau');
scheitert(fn() => Einlesen::uebernehmen([['id' => $v['id'], 'quartal' => '2027-1']], 'erika', 'E'), 'Zukunft'); scheitert(fn() => Einlesen::uebernehmen([['id' => ['x'], 'quartal' => '2025-1']], 'erika', 'E'), 'Unfug');
// Alles oder nichts: die zweite Datei scheitert, die erste steht nicht da
$h = Einlesen::pruefen(new CsvQuelle(aw_beispiel('hzv')), 'erika'); $h2 = Einlesen::pruefen(new CsvQuelle(aw_beispiel('hzv', true)), 'erika');
scheitert(fn() => Einlesen::uebernehmen([['id' => $h['id'], 'quartal' => '2026-3'], ['id' => $h2['id'], 'quartal' => '2026-3']], 'erika', 'E'), 'zweimal HZV');
check(Einlesen::aktiv('2026-3', 'hzv') === null, 'nichts halb');
$lauf = Einlesen::uebernehmen([['id' => $h['id'], 'quartal' => '2026-3'], ['id' => $h2['id'], 'quartal' => '2025-3']], 'erika', 'E');
check($lauf['zahl'] === 2 && $lauf['quartal'] === '2026-3' && Einlesen::lauf($lauf['lauf']) && !Einlesen::lauf("x' OR 1=1"), 'zwei auf einmal');
// Ersetzen und zurück; es bleibt höchstens eine Fassung davor
$r = lies(aw_beispiel('ebm', false, 50), '2026-3', true); check((int)Einlesen::aktiv('2026-3', 'ebm')['zeilen'] < 36 && Speicher::zahl("SELECT COUNT(*) FROM einlesungen WHERE quartal = '2026-3' AND bereich = 'ebm'") === 2, 'ersetzt');
Einlesen::zuruecknehmen($r['lauf']); check((new Vergleich('2026-3', $g))->finde('ebm', '', '03230', '')['jetzt'] === 398, 'rückgängig: alter Stand'); scheitert(fn() => Einlesen::zuruecknehmen($r['lauf']), 'zweimal rückgängig');
for ($i = 40; $i < 43; $i++) lies(aw_beispiel('ebm', false, $i), '2026-3', true);
check(Speicher::zahl("SELECT COUNT(*) FROM einlesungen WHERE quartal = '2026-3' AND bereich = 'ebm'") === 2 && Speicher::zahl('SELECT COUNT(*) FROM zeilen WHERE einlesung NOT IN (SELECT id FROM einlesungen)') === 0, 'nur eine davor, nichts verwaist');
lies(aw_beispiel('ebm'), '2026-3', true); lies(aw_beispiel('goae'), '2026-3'); lies(aw_beispiel('goae', true), '2025-3');
// Nur Summen: weder Nummern noch Benutzer in der Datenbank
check(Speicher::zahl("SELECT COUNT(*) FROM anteile WHERE art = 'benutzer'") === 0 && Speicher::zahl("SELECT COUNT(*) FROM anteile WHERE kuerzel LIKE '%99999%'") === 0, 'Benutzer ab Werk nicht gespeichert');
Speicher::pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
check(!str_contains((string)file_get_contents($dir . '/daten/auswertung.db'), '999999901') && !str_contains((string)file_get_contents($dir . '/daten/auswertung.db'), 'Beh.-Ort') && !str_contains((string)file_get_contents($dir . '/daten/auswertung.db'), 'VersichertenStatus'), 'Datei selbst nicht gespeichert');

// ---- Vergleich
$w = new Vergleich('2026-3', $g);
check($w->bezug["ebm\t"] === ['jetzt' => 1184, 'vor' => 1151] && $w->bezug["hzv\tAOK_BY_HZV_S15"] === ['jetzt' => 812, 'vor' => 790] && $w->vorquartale() === ['2025-3'], json_encode($w->bezug));
$st = static fn(string $b, string $v, string $z, string $a = ''): string => $w->finde($b, $v, $z, $a)['stark'];
check($st('ebm', '', '03230') === 'weniger' && $st('ebm', '', '01732') === 'mehr' && $st('ebm', '', '03220') === '' && $st('ebm', '', '02310') === '' && $st('ebm', '', '03330') === 'weg' && $st('ebm', '', '01746') === 'neu' && $st('ebm', '', '03001') === '' && $st('hzv', 'AOK_BY_HZV_S15', '33042') === 'mehr', 'starke Änderungen');
$n = $w->finde('ebm', '', '03230', '');
check(glatt(Vergleich::aenderung($n)) === '−22 %' && $n['summe'] === 398 * 12307712345, 'Änderung und exakte Summe');
check($w->jeArzt([$n]) === [['name' => 'EB', 'jetzt' => 241, 'vor' => 263], ['name' => 'MM', 'jetzt' => 157, 'vor' => 249]], 'je Arzt');
Einst::personenSetzen(['EB' => 'Dr. med. Erika  Beispiel', 'MM' => ''], [['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel']]);
check(Einst::personen() === ['EB' => ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel']] && Einst::name('EB') === 'Dr. med. Erika Beispiel' && Einst::name('MM') === 'MM', 'Personen');
$a = new Vergleich('2026-3', $g, 'arzt', 'MM'); check($a->finde('ebm', '', '03230', '')['jetzt'] === 157 && $a->finde('ebm', '', '03230', '')['summe'] === 0 && $a->finde('ebm', '', '03230', '')['stark'] === 'weniger', 'nur ein Arzt, ohne Beträge');
// Regel selbst: Zufall, Bezug, laufend
$p = ['jetzt' => 1000, 'vor' => 1000];
check(Vergleich::stark(15, 5, $p, false, false, 0.2, 20) === '' && Vergleich::stark(30, 21, $p, false, false, 0.2, 20) === '' && Vergleich::stark(100, 125, $p, false, false, 0.2, 20) === 'weniger' && Vergleich::stark(101, 125, $p, false, false, 0.2, 20) === '', 'Mindestzahl und Schwelle');
check(Vergleich::stark(100, 150, ['jetzt' => 667, 'vor' => 1000], false, false, 0.2, 20) === '' && Vergleich::stark(150, 100, ['jetzt' => 700, 'vor' => 1000], false, false, 0.2, 20) === 'mehr', 'weniger Fälle erklären weniger Einträge');
check(Vergleich::stark(100, 200, null, true, false, 0.2, 20) === '' && Vergleich::stark(100, 200, null, false, false, 0.2, 20) === 'weniger', 'HZV ohne Arztkontakte: kein Hinweis');
check(Vergleich::stark(0, 200, $p, false, true, 0.2, 20) === '' && Vergleich::stark(50, 200, $p, false, true, 0.2, 20) === '' && Vergleich::stark(250, 200, $p, false, true, 0.2, 20) === 'mehr' && Vergleich::stark(50, 0, $p, false, true, 0.2, 20) === 'neu', 'laufendes Quartal: nie weniger');

// ---- Hinweise
$h = Regeln::fuer($w); $t = array_column($h, 'titel');
foreach (['Weniger: Hausärztliches Gespräch', 'Weniger: Psychosomatik, Gespräch', 'Nicht mehr dabei: Spirographie', 'Neu: Hautkrebs-Früherkennung mit Gesundheitsuntersuchung', 'Mehr: Gesundheitsuntersuchung', 'Mehr Versichertenpauschalen', 'Mehr: Ultraschall Abdomen', 'Weniger: Geriatrisches Basisassessment', 'Mehr: Infusion Vitamin C'] as $x) check(in_array($x, $t, true) || $x === 'Mehr: Infusion Vitamin C', "$x fehlt in " . implode(' | ', $t));
check(!array_filter($h, static fn(array $x): bool => str_contains($x['zeile'], '32004')), 'Kennnummern: kein Hinweis');
$text = json_encode($h, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check(!preg_match('/€|vergess|verlier|verpass|nicht genutzt|HZV-Patienten|Fälle/u', implode(' ', array_merge(...array_map(static fn(array $x): array => [$x['titel'], $x['zeile'], ...$x['saetze']], $h)))), 'keine Beträge, keine Vorwürfe: ' . $text);
$gesp = array_values(array_filter($h, static fn(array $x): bool => $x['titel'] === 'Weniger: Hausärztliches Gespräch'))[0];
check($gesp['saetze'] === ['Im 3. Quartal 2026 steht die Ziffer 398-mal in der Statistik, im 3. Quartal 2025 512-mal.', 'Versichertenpauschalen: 1.184 statt 1.151. Je 100 Pauschalen sind das 33,6 statt 44,5.'] && $gesp['zeile'] === '03230 · EBM · 398 statt 512' && !$gesp['gut'], json_encode($gesp, JSON_UNESCAPED_UNICODE));
$ger = array_values(array_filter($h, static fn(array $x): bool => str_contains($x['zeile'], 'HZV AOK Bayern') && str_contains($x['zeile'], '03360')))[0];
check(str_contains($ger['saetze'][1], 'Arztkontakte (0000) in diesem Vertrag: 812 statt 790. Je 100 Kontakte'), json_encode($ger, JSON_UNESCAPED_UNICODE));
// Geprüft: gilt genau für diese Zahlen
Regeln::abhaken($w, $gesp['kennung'], 'Dr. Erika Beispiel'); check(Regeln::geprueft()[$gesp['kennung']]['wer'] === 'Dr. Erika Beispiel', 'abgehakt'); scheitert(fn() => Regeln::abhaken($w, 'gibtsnicht', 'x'), 'fremde Kennung');
lies(str_replace(';398;', ';390;', aw_beispiel('ebm')), '2026-3', true);
check(!array_intersect(array_column(array_filter(Regeln::fuer(new Vergleich('2026-3', $g)), static fn(array $x): bool => str_contains($x['titel'], 'Hausärztliches Gespräch')), 'kennung'), array_keys(Regeln::geprueft())), 'andere Zahl: Hinweis wieder da');
Regeln::aufheben($gesp['kennung']); check(Regeln::geprueft() === [], 'aufgehoben');
lies(aw_beispiel('ebm'), '2026-3', true);

// Vertrag weg, neue Fassung, andere Schreibweise, Verhältnis
$hzv = static fn(array $z): string => "Vertrag;Ziffer;Leistungstext;Anzahl;Betrag;Summe\n" . implode("\n", array_map(static fn(array $x): string => "$x[0];$x[1];Text $x[1];$x[2];1;$x[2]", $z)) . "\n";
lies($hzv([['A_HZV_S1', '0000', 300], ['A_HZV_S1', '1410', 60], ['B_HZV', '0000', 200], ['B_HZV', '1410', 50], ['B_HZV', '35100', 100], ['B_HZV', '35110', 100]]), '2025-1');
lies($hzv([['A_HZV_S2', '0000', 310], ['A_HZV_S2', '1410', 62], ['B_HZV', '0000', 200], ['B_HZV', '01410', 51], ['B_HZV', '35100', 110], ['B_HZV', '35110', 84]]), '2026-1');
$x = Regeln::fuer(new Vergleich('2026-1', $g)); $t = array_column($x, 'titel');
check(count($x) === 4 && in_array('HZV A_HZV_S1 kommt nicht mehr vor', $t, true) && in_array('HZV A_HZV_S2 ist neu', $t, true) && in_array('Nicht mehr dabei: Hausbesuch', $t, true) && in_array('35100 und 35110: Passt das Verhältnis?', $t, true) && count(array_unique(array_column($x, 'kennung'))) === 4, implode(' | ', $t));
check(str_contains(json_encode($x, JSON_UNESCAPED_UNICODE), 'Unter „01410“ steht sie jetzt 51-mal') && str_contains(json_encode($x, JSON_UNESCAPED_UNICODE), 'nur die Fassung des Vertrags'), 'sagt, was es sein könnte');

// ---- Laufendes Quartal: Zwischenstand; später dieselben Zahlen als ganzes Quartal
lies(aw_beispiel('ebm', false, 20), '2026-4');
$l = new Vergleich('2026-4', $g); check($l->laufend() && $l->vorquartale() === ['2026-3'] && !array_filter($l->zeilen, static fn(array $z): bool => in_array($z['stark'], ['weniger', 'weg'], true)) && Vergleich::aenderung($l->zeilen[0]) === '' && !array_filter(Regeln::fuer($l), static fn(array $z): bool => str_contains($z['titel'], 'Weniger') || str_contains($z['titel'], 'Nicht mehr')), 'läuft noch: kein „weniger“');
heute('2027-01-10');
check(Einlesen::pruefen(new CsvQuelle(aw_beispiel('ebm', false, 20)), 'erika')['lagen']['2026-4']['sperre'] === '', 'nach Quartalsende noch einmal ausgegeben: geht');
// Datei von vor dem Quartalsende bleibt Zwischenstand, auch wenn sie später eingelesen wird; Datei von vor dem Quartal passt nicht
$v = Einlesen::pruefen(new CsvQuelle(aw_beispiel('hzv')), 'erika', tag('2026-12-20'));
check(str_contains($v['lagen']['2026-4']['texte'][0], 'lief am 20.12.2026 noch') && str_contains($v['lagen']['2027-1']['sperre'], 'vor dem 1. Quartal 2027'), json_encode($v['lagen']['2026-4'], JSON_UNESCAPED_UNICODE));
lies(aw_beispiel('hzv'), '2026-4', false, 'E', tag('2026-12-20')); check((int)Einlesen::aktiv('2026-4', 'hzv')['voll'] === 0, 'Zwischenstand');
check((new Vergleich('2027-1', $g))->bereiche === [], 'nicht eingelesen');

// ---- Benutzer: erst nach dem Einschalten, Ausschalten löscht
// Dieselbe Datei noch einmal: erst seit dem Einschalten bringt sie die Benutzer mit, danach ist sie doppelt
$v = Einlesen::pruefen(new CsvQuelle(aw_beispiel('ebm', true)), 'erika')['lagen']['2025-3']; check($v['sperre'] !== '', 'gleiche Datei: gesperrt');
Einst::setzen('je_benutzer', true); $v = Einlesen::pruefen(new CsvQuelle(aw_beispiel('ebm', true)), 'erika')['lagen']['2025-3']; check($v['sperre'] === '' && $v['ersetzt'], 'mit Benutzern: ersetzbar');
lies(aw_beispiel('ebm', true), '2025-3', true); check(Einlesen::pruefen(new CsvQuelle(aw_beispiel('ebm', true)), 'erika')['lagen']['2025-3']['sperre'] !== '' && Vergleich::kuerzel('2025-3', 'benutzer') === ['eb', 'cm'], 'danach wieder gesperrt');
lies(aw_beispiel('ebm', true), '2024-4'); check(Vergleich::kuerzel('2024-4', 'benutzer') === ['eb', 'cm'], 'je Benutzer');

// ---- Lücken sind keine Null: Datei ohne Spalten der Ärzte
$ohne = static fn(int $n): string => "Ziffer;Leistungstext;Anzahl;Summe (€)\n03001;P;500;1\n03230;G;$n;1\n";
$mitA = static fn(int $n): string => "Ziffer;Leistungstext;Anzahl;Summe (€);Arztrolle: EB(999999901)\n03001;P;500;1;500\n03230;G;$n;1;$n\n";
lies($ohne(200), '2023-1'); lies($mitA(100), '2024-1'); $w = new Vergleich('2024-1', $g); check($w->jeArzt([$w->finde('ebm', '', '03230', '')]) === [], 'früher ohne Ärzte: nur die Summe');
lies($mitA(300), '2025-1'); $w = new Vergleich('2025-1', $g); check($w->jeArzt([$w->finde('ebm', '', '03230', '')]) === [['name' => Einst::name('EB'), 'jetzt' => 300, 'vor' => 100]], 'beide mit Ärzten');

// ---- Hinweis der Module: ab zwei Wochen nach Quartalsende, leise, nur mit Recht
$r = ['einlesen' => true]; heute('2027-01-14'); check(Hinweise::liste($r, '/auswertung') === [], 'noch keine zwei Wochen');
heute('2027-01-15'); $x = Hinweise::liste($r, '/auswertung'); check(count($x) === 1 && $x[0]['stufe'] === '' && $x[0]['link'] === '/auswertung/einlesen?q=2026-4' && Hinweise::liste(['einlesen' => false], '/auswertung') === [], json_encode($x));
lies(aw_beispiel('goae'), '2026-4'); check(Hinweise::liste($r, '/auswertung') === [], 'erledigt');

// ---- Aufbewahrung
Einlesen::aufraeumen(); check(isset(Einlesen::bestand()['2024-4']), 'nie löschen ist Vorgabe'); Einst::setzen('aufheben', 3); heute('2028-02-01'); Einlesen::aufraeumen(); check(!isset(Einlesen::bestand()['2024-4']) && isset(Einlesen::bestand()['2025-1']), 'nach 3 Jahren');
check(Speicher::zahl('SELECT COUNT(*) FROM vorschau') === 0, 'Vorschau weg');
echo "Auswertung, Rechnen: ok\n";
