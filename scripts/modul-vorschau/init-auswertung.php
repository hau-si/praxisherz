<?php
// Auswertung: erfundene Statistiken über acht ganze Quartale und das laufende (Beispieldateien aus modules/auswertung/tests/beispiel.php). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once __DIR__ . '/regelpakete.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-patienten.php';
use PraxisherzAuswertung\{Empfang as AwEmpfang, Patienten as AwPatienten, Marken as AwMarken, CsvQuelle, Einlesen as AwEinlesen, Angaben as AwAngaben, Einst as AwEinst, Regelstand as AwRegelstand, Quartal as AwQuartal, Speicher as AwSpeicher};
foreach (['auswertung', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/verbindungen/auswertung.json")) file_put_contents("$ziel/verbindungen/auswertung.json", json_encode(['zeiten' => ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00', '15:00-18:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00', '14:00-17:30'], 'do' => ['08:00-12:00', '15:00-18:00'], 'fr' => ['08:00-13:00']]], 'feiertage' => ['land' => 'BY', 'land_name' => 'Bayern', 'tage' => [['datum' => '2027-01-06', 'name' => 'Heilige Drei Könige'], ['datum' => '2027-08-15', 'name' => 'Mariä Himmelfahrt']]]]], JSON_UNESCAPED_UNICODE));
AwSpeicher::$data = "$ziel/auswertung";
AwSpeicher::zuruecksetzen();
if (is_file("$ziel/auswertung/auswertung.db")) return;
AwSpeicher::pdo();
if (getenv('VORSCHAU_AUSWERTUNG_LEER') === '1') return;      // wie nach der Installation
AwEinst::fachSetzen('hausarzt'); AwEinst::setzen('land', ['id' => 'BY', 'name' => 'Bayern']);
AwEinst::personenSetzen(['EB' => 'Dr. Beispiel', 'MM' => 'Dr. Muster'], []);
$q0 = AwQuartal::abgeschlossen();
// Größe der erfundenen Praxis: etwa 70 % einer großen Hausarztpraxis, damit die Beträge auf den Bildern nicht übertrieben wirken
$mass = 70;
foreach ([[0, false, 100], [1, false, 96], [2, true, 103], [3, true, 98], [4, true, 100], [5, true, 97], [6, true, 95], [7, true, 92]] as [$n, $vorher, $faktor]) {
    $faktor = intdiv($faktor * $mass, 100);
    $dateien = [];
    foreach (['ebm', 'hzv', 'goae'] as $art) $dateien[] = ['id' => AwEinlesen::pruefen(new CsvQuelle(aw_beispiel($art, $vorher, $faktor, dazu: true)), 'anna')['id'], 'quartal' => AwQuartal::minus($q0, $n), 'ersetzen' => false];
    AwEinlesen::uebernehmen($dateien, 'anna', 'Anna Beispiel');
}
// Erfundene Angaben für „Dazu kommt voraussichtlich“; bewusst offen: Randzeiten und ein Teil der HZV-Zahlen
AwAngaben::speichern('kv', ['aerzte' => getenv('VORSCHAU_AUSWERTUNG_VIELE') === '1' ? '0,5' : '2', 'labor_bonus' => '100', 'ti_fehlt' => '0', 'einwilligung' => '1', 'videoabschlag' => '1']);
AwAngaben::speichern('hzv', ['verah_std' => '36', 'verband' => '1']);
// Qualifikationen je Arzt und für die Praxis
\PraxisherzAuswertung\Qualifikationen::speichern('', ['name' => 'Dr. Beispiel', 'mit_liste' => '1', 'q' => ['haut' => ['kv' => '1', 'hzv' => '1', 'ab' => '2019-04-01', 'v' => ['BKK_BY_HZV' => ['st' => 'nein']]], 'ultraschall' => ['kv' => '1', 'hzv' => '1', 'ab' => '2020-01-01'], 'psychosomatik' => ['kv' => '1', 'hzv' => '1', 'ab' => '2018-01-01', 'anders' => '1', 'hab' => '2021-07-01']]]);
\PraxisherzAuswertung\Qualifikationen::speichern('praxis', ['mit_liste' => '1', 'q' => ['naepa' => ['kv' => '1'], 'telemedizin' => ['hzv' => '1'], 'online_termine' => ['hzv' => '1', 'ab' => '2024-07-01']]]);
foreach ([$q0 => 1, AwQuartal::laufend() => 0] as $q => $alles) if (($r = AwRegelstand::hzv((string)$q)) !== null) AwAngaben::quartalSpeichern((string)$q, ['impf_hzv' => '20', 'e.AOK_BY_HZV' => '520', 'k.AOK_BY_HZV' => '398', 'e.BKK_BY_HZV' => '160', 'k1.BKK_BY_HZV' => '6', 'k2.BKK_BY_HZV' => '70', 'k3.BKK_BY_HZV' => '51', 'k.EK_BY_HZV' => '162'] + ($alles ? ['krit_vor' => '6', 'e.TK_HZV' => '110', 'k.TK_HZV' => '88'] : []), $r);
// Kennzahlen der Übersicht: erfundene Fälle und Patienten je Quartal, eine Marke „vorher und nachher“
foreach ([[7, 1010, 1290, 470], [6, 1030, 1310, 485], [5, 1020, 1330, 500], [4, 1050, 1345, 515], [3, 1035, 1360, 540], [2, 1040, 1380, 560], [1, 1030, 1390, 585], [0, 1045, 1410, 610]] as [$n, $faelle, $kasse, $hzv]) {
    [$faelle, $kasse, $hzv] = array_map(static fn(int $x): int => intdiv($x * $mass, 100), [$faelle, $kasse, $hzv]);
    $q = AwQuartal::minus($q0, $n); AwEinst::setzen("quartal:$q", ['faelle_kv' => $faelle, 'kassenpatienten' => $kasse, 'hzv_patienten' => $hzv, 'e.AOK_BY_HZV' => (int)($hzv * 0.8), 'e.BKK_BY_HZV' => (int)($hzv * 0.27)] + AwAngaben::quartal($q));
}
// Statistik der Prüfungsstelle: zwei erfundene Quartale, das neueste ganze Quartal fehlt wie im Alltag
if (getenv('VORSCHAU_AUSWERTUNG_OHNE_PRUEFSTELLE') !== '1' && is_executable('/usr/bin/pdftotext')) {
    require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-pruefstelle.php';
    foreach ([1, 5] as $n) { [$j, $x] = explode('-', AwQuartal::minus($q0, $n)); foreach ([aw_hw0021("$x/$j"), aw_hw0024("$x/$j")] as $pdf) \PraxisherzAuswertung\Pruefstatistik::speichern(\PraxisherzAuswertung\Pruefstatistik::pruefen($pdf), 'Anna Beispiel'); }
}
AwMarken::speichern('', AwQuartal::minus($q0, 2), 'Vorsorge durch MFA');
// Hinweise je Patient: erfundene Leute im Verzeichnis und eine Lieferung wie vom Agent. VORSCHAU_AUSWERTUNG_OHNE_PATIENTEN=1 = ausgeschaltet
if (getenv('VORSCHAU_AUSWERTUNG_OHNE_PATIENTEN') === '1') return;
aw_verzeichnis("$ziel/patienten"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ziel/patienten");
AwPatienten::zuruecksetzen();
if (!is_dir("$ziel/schluessel")) mkdir("$ziel/schluessel", 0755, true);
if (!is_file("$ziel/schluessel/auswertung.key")) file_put_contents("$ziel/schluessel/auswertung.key", bin2hex(random_bytes(32)));
$awk = new PraxisherzModul('auswertung', [], "$ziel/verbindungen", "$ziel/schluessel"); $awb = ['marke' => '', 'hinweise' => 'platz-t2med-vorschau'];
\PraxisherzAuswertung\Termine::speichern($awk, true, []);      // nächster Termin wird mitgelesen
$awa = AwEmpfang::antwort($awk, $awb['hinweise'], $awb, ['action' => 'bereit', 'kann' => ['termine', 'dmp2'], 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'marke' => '']);
$awtag = max(AwQuartal::beginn(AwQuartal::laufend()), date('Y-m-d', AwQuartal::jetzt() - 86400)); $awp = aw_patienten($awtag);
// VORSCHAU_AUSWERTUNG_VIELE=1: 240 weitere erfundene Leute über das ganze Quartal, damit Kalender, Altersübersicht und „Abrechnung prüfen“ etwas zeigen
if (getenv('VORSCHAU_AUSWERTUNG_VIELE') === '1') {
    require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-viele.php';
    $awp = [...$awp, ...aw_viele($awtag, "$ziel/patienten")];
}
// Seite „DMP“: erfundene Dokumentationen mit Stand, Diagnosen zum Ansprechen, Termine, Genehmigungen, Terminarten und Bögen. VORSCHAU_AUSWERTUNG_DMP=1: weitere erfundene Leute, damit jede Gruppe etwas zeigt, und eine erfundene Liste der Datenstelle in liste-datenstelle.pdf; mit VORSCHAU_AUSWERTUNG_LISTE=1 ist sie schon eingelesen
require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-dmp.php';
$awv = static fn(int $n): string => AwQuartal::minus(AwQuartal::laufend(), $n); $awin = static fn(int $n): string => date('Y-m-d', AwQuartal::jetzt() + $n * 86400);
$awd = ['61204' => [aw_doku('asthma', $awv(2), ['abstand' => 2, 'arzt' => 'EB'])], '61377' => [aw_doku('dm2', $awv(1), ['arzt' => 'EB']), aw_doku('khk', $awv(1), ['arzt' => 'EB']), aw_doku('khk', $awv(2), ['arzt' => 'EB'])], '61410' => [aw_doku('khk', $awv(1), ['arzt' => 'MM'])], '61815' => [aw_doku('dm2', $awv(2), ['arzt' => 'EB']), aw_doku('dm2', $awv(3), ['arzt' => 'EB'])],
    '61926' => [aw_doku('asthma', $awv(2), ['arzt' => 'MM'])], '61931' => [aw_doku('copd', $awv(1), ['arzt' => 'MM'])], '61688' => [aw_doku('dm2', $awv(1), ['stand' => 'fertig', 'quittung' => null, 'arzt' => 'EB'])]];
$awtermin = ['61377' => $awin(16), '61931' => $awin(2)];
if (getenv('VORSCHAU_AUSWERTUNG_DMP') === '1') {
    $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = "$ziel/patienten"; $v::$nurLesen = false; $v::zuruecksetzen(); $awn = 62000;
    $awneu = static function (string $vor, string $nach, string $geb, string $g, array $doku, array $dx = [], array $mehr = []) use (&$awp, &$awn, &$awd, $v, $awv): void {
        $nr = (string)($awn += 7); $v::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'nummer' => $nr, 'geschlecht' => $g], 'patient', 'Vorschau');
        $awp[] = aw_pat($nr, [], $dx ? array_fill_keys([$awv(1), $awv(2)], $dx) : [], [], [AwQuartal::beginn($awv(1)), AwQuartal::beginn($awv(2)), ...array_filter([$mehr['hier'] ?? ''])], array_diff_key($mehr, ['hier' => 1])); if ($doku) $awd[$nr] = $doku;
    };
    // Schon in diesem Quartal da gewesen: gleich dokumentieren. Eine Lieferung nennt höchstens zwei Dokumentationen je Programm
    $awhier = static fn(int $n): array => $awin(-1) < AwQuartal::beginn($awv(0)) ? [] : ['hier' => max($awin(-$n), AwQuartal::beginn($awv(0)))]; $awreihe = static fn(string $p, int ...$n): array => array_map(static fn(int $i): array => aw_doku($p, $awv($i), ['arzt' => 'EB'] + ($n[1] - $n[0] === 2 ? ['abstand' => 2] : [])), $n);
    $awneu('Sina', 'Schablone', '25.07.1962', 'female', $awreihe('asthma', 2, 4), [], $awhier(8)); $awneu('Uwe', 'Übung', '21.11.1944', 'male', [...$awreihe('khk', 1, 3), ...$awreihe('dm2', 1, 3)], [], $awhier(5)); $awneu('Tina', 'Testfall', '02.10.1959', 'female', $awreihe('copd', 2, 3), [], $awhier(3)); $awneu('Wilma', 'Wortlaut', '07.07.1955', 'female', $awreihe('dm2', 1, 2), [], ['naechster_termin' => $awin(9)]);
    foreach ([['Agnes', 'Baustein', '12.03.1950', 'female', 'khk', 1, 'EB'], ['Bruno', 'Dummy', '04.07.1946', 'male', 'dm2', 1, 'MM'], ['Clara', 'Einfach', '19.11.1958', 'female', 'asthma', 1, 'EB'], ['Dieter', 'Fiktiv', '23.01.1953', 'male', 'copd', 1, 'EB'], ['Emma', 'Gestern', '30.08.1949', 'female', 'dm2', 1, 'MM'], ['Franz', 'Halbmuster', '02.02.1960', 'male', 'khk', 1, 'MM'], ['Gerda', 'Irgendwer', '14.05.1944', 'female', 'dm2', 2, 'EB'], ['Heinz', 'Jedermann', '09.09.1955', 'male', 'khk', 1, 'EB']] as [$a, $b, $c, $g, $p, $n, $arzt]) $awneu($a, $b, $c, $g, [aw_doku($p, $awv($n), ['arzt' => $arzt])]);
    foreach ([['Inge', 'Kaumann', 'female', 'dm2'], ['Jakob', 'Lauter', 'male', 'khk']] as [$a, $b, $g, $p]) $awneu($a, $b, '17.06.1952', $g, [aw_doku($p, $awv(4), ['arzt' => 'EB'])]);
    $awneu('Karin', 'Mustermann', '21.10.1956', 'female', [aw_doku('asthma', $awv(1), ['stand' => 'verschickt', 'stand_tag' => $awin(-12), 'quittung' => null, 'fehler' => $awin(-12), 'arzt' => 'EB'])]);
    $awneu('Ludwig', 'Nirgends', '03.12.1948', 'male', [aw_doku('khk', $awv(1), ['stand' => 'verschickt', 'stand_tag' => $awin(-14), 'quittung' => null, 'arzt' => 'MM'])]);
    foreach ([['Maria', 'Ohnesorg', '11.04.1961', 'female', ['J45.0']], ['Norbert', 'Platzhirsch', '28.02.1957', 'male', ['E11.90']], ['Olga', 'Quasi', '06.06.1950', 'female', ['M81.00']], ['Peter', 'Rahmen', '25.09.1954', 'male', ['J44.8', 'J45.0']]] as [$a, $b, $c, $g, $dx]) $awneu($a, $b, $c, $g, [], $dx, $a === 'Olga' ? ['naechster_termin' => $awin(6)] : []);
    // Vier Programme, ein Termin, eine Blutabnahme
    $awneu('Vera', 'Vierling', '08.08.1952', 'female', array_map(static fn(string $p): array => aw_doku($p, $awv(1), ['arzt' => 'EB']), ['asthma', 'dm2', 'khk', 'osteo']), [], $awhier(6));
    $awneu('Rita', 'Skizze', '13.03.1951', 'female', [aw_doku('khk', $awv(0), ['tag' => $awin(-10), 'stand' => 'verschickt', 'stand_tag' => $awin(-9), 'quittung' => null, 'arzt' => 'EB']), aw_doku('khk', $awv(1), ['arzt' => 'EB'])]);
    $v::speichern(0, ['vorname' => 'Theo', 'nachname' => 'Tupfer', 'geburt' => '15.05.1947', 'nummer' => '62900', 'geschlecht' => 'male'], 'patient', 'Vorschau');      // steht nur auf der Liste
    $v::zuruecksetzen(); $v::$nurLesen = true;
}
// VORSCHAU_AUSWERTUNG_HZV=1: jemand, der bei einer anderen Praxis in der HZV ist und hier über die KV abgerechnet wurde
if (getenv('VORSCHAU_AUSWERTUNG_HZV') === '1') {
    $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = "$ziel/patienten"; $v::$nurLesen = false; $v::zuruecksetzen(); $v::speichern(0, ['vorname' => 'Volker', 'nachname' => 'Vertreten', 'geburt' => '09.04.1958', 'nummer' => '62801', 'geschlecht' => 'male'], 'patient', 'Vorschau'); $v::zuruecksetzen(); $v::$nurLesen = true;
    $awp[] = ['nr' => '62801', 'faelle' => [['q' => $awv(0), 'b' => 'ebm', 'v' => '', 'schein' => 'eigen', 'l' => [[$awtag, 1, ['03003', '03230'], 'persoenlich']], 'd' => [['J06.9', 'G']], 'gesichert' => true]], 'dauer' => [], 'letzte' => new stdClass(), 'hzv' => [['AOK_BY_HZV', 'vertretung', $awv(0)]]];
}
foreach ($awp as $i => $x) {
    if ($d = $awd[$x['nr']] ?? null) { $l = []; foreach ($d as $y) $l[$y['p']] = max($l[$y['p']] ?? '', $y['q']); $awp[$i]['dmp'] = array_map(static fn(string $p): array => [$p, $l[$p]], array_keys($l)); $awp[$i]['dmp2'] = $d; }
    if (isset($awtermin[$x['nr']])) $awp[$i]['naechster_termin'] = $awtermin[$x['nr']];
}
$awarzt = (string)array_key_first(\PraxisherzAuswertung\Qualifikationen::stand()['aerzte']);
\PraxisherzAuswertung\Einst::setzen('qualifikationen', (static function (array $s) use ($awarzt): array { foreach (\PraxisherzAuswertung\Qualifikationen::programme() as $p => $x) if (in_array($p, ['asthma', 'khk', 'dm2', 'osteo'], true)) $s['aerzte'][$awarzt]['q'][$x['id']]['kv'] = ['ab' => $p === 'osteo' ? '2023-10-01' : '2018-04-01', 'bis' => $p === 'osteo' ? date('Y-m-d', AwQuartal::jetzt() + 47 * 86400) : '']; return $s; })(\PraxisherzAuswertung\Qualifikationen::stand()));
foreach (['kal' => \PraxisherzAuswertung\Termine::$austausch, 'bogen' => \PraxisherzAuswertung\Bogenangaben::$austausch] as $n => $o) if (!is_dir("$ziel/auswertung-$n")) mkdir("$ziel/auswertung-$n", 0755);
file_put_contents("$ziel/auswertung-kal/schluessel.json", json_encode(['format' => 1, 'schluessel' => base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair()))]));
file_put_contents("$ziel/auswertung-kal/arten.json", json_encode(['format' => 1, 'arten' => [['kennung' => 'dmp', 'name' => 'DMP-Kontrolle'], ['kennung' => 'dmp-lufu', 'name' => 'DMP-Kontrolle mit Lungenfunktion'], ['kennung' => 'blut', 'name' => 'Blutabnahme'], ['kennung' => 'akut', 'name' => 'Akuttermin']]], JSON_UNESCAPED_UNICODE));
file_put_contents("$ziel/auswertung-kal/einladungen.json", json_encode(['format' => 1, 'einladungen' => ['61410' => ['bogen' => 'da', 'termin' => '', 'vor' => ''], '61377' => ['bogen' => '', 'termin' => $awin(16), 'vor' => 'fehlt'], '61931' => ['bogen' => '', 'termin' => $awin(2), 'vor' => 'ohne']]]));
file_put_contents("$ziel/auswertung-bogen/boegen.json", json_encode(['format' => 1, 'boegen' => array_map(static fn(int $i, string $t): array => ['id' => $i + 1, 'titel' => $t], [0, 1, 2, 3, 4], ['DMP Asthma', 'DMP COPD', 'DMP KHK', 'DMP Diabetes mellitus Typ 2', 'DMP Osteoporose'])], JSON_UNESCAPED_UNICODE));
if (!is_dir("$ziel/auswertung-ap")) mkdir("$ziel/auswertung-ap", 0755);
$awo = (array)json_decode((string)file_get_contents("$ziel/verbindungen/auswertung.json"), true); file_put_contents("$ziel/verbindungen/auswertung.json", json_encode($awo + ['arbeitsplatz' => ['ordner' => "$ziel/auswertung-ap"]], JSON_UNESCAPED_UNICODE));
file_put_contents("$ziel/auswertung-ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 0, 'name' => 'Kontrolltermin', 'vorlauf' => 2, 'wann' => 'einmal'], ['id' => -1, 'name' => 'DMP-Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal', 'fuer' => 'dmp']]], JSON_UNESCAPED_UNICODE));
$awt = aw_lieferung($awp, gmdate('Y-m-d\TH:i:s\Z', AwQuartal::jetzt() - 3600), 1, 'aaaaaaaaaaaaaaaa', ['termine' => true, 'terminarten' => [], 'dmp2' => AW_KANN], ['termine', 'dmp2'])[0];
if (!AwEmpfang::antwort($awk, $awb['hinweise'], $awb, ['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $awa['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen($awt, $awa, 1, 1)])['ok']) fwrite(STDERR, "Vorschau: Hinweise je Patient nicht angelegt.\n");
// Erfundene Liste der Datenstelle: erwartet, droht, eingegangen, nachzureichen, nicht angekommen und zwei zum Zuordnen
if (getenv('VORSCHAU_AUSWERTUNG_DMP') === '1') {
    require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-datenstelle.php';
    $awt2 = static fn(string $t): string => date('d.m.Y', strtotime($t)); $awk4 = static fn(int $n): string => $awv($n)[5] . '/' . substr($awv($n), 0, 4); $aw1 = $awt2(substr(AwQuartal::beginn($awv(1)), 0, 8) . '07'); $aw2 = $awt2(substr(AwQuartal::beginn($awv(2)), 0, 8) . '07');
    file_put_contents("$ziel/liste-datenstelle.pdf", aw_datenstelle(['tag' => $awt2($awin(-1)), 'bis' => $awt2($awin(-5)), 'quartal' => $awk4(0), 'je_seite' => 8, 'zeilen' => [
        'te' => [['Baustein,Agnes', '12.03.1950', 'ED KHK', $aw1, '']], 'ed' => [['Halbmuster,Franz', '02.02.1960', 'FD KHK', $aw1, '3g']],
        'erwartet' => [['Vierling,Vera', '08.08.1952', 'FD AB', $aw1, ''], ['Vierling,Vera', '08.08.1952', 'FD D2', $aw1, ''], ['Vierling,Vera', '08.08.1952', 'FD KHK', $aw1, ''], ['Vierling,Vera', '08.08.1952', 'FD OST', $aw1, ''], ['Dummy,Bruno', '04.07.1946', 'FD D2', $aw1, ''], ['Einfach,Clara', '19.11.1958', 'FD AB', $aw1, ''], ['Fiktiv,Dieter', '23.01.1953', 'FD CO', $aw1, ''], ['Irgendwer,Gerda', '14.05.1944', 'FD D2', $aw2, 'Ausschr. droht!'],
            ['Muster,Hanna', '14.02.1951', 'FD AB', $aw2, ''], ['Entwurf,Otto', '05.12.1939', 'FD D2', $aw2, 'Ausschr. droht!'], ['Skizze,Rita', '13.03.1951', 'FD KHK', $aw1, ''], ['Tupfer,Theo', '15.05.1947', 'FD OST', $aw1, ''], ['Quasi,Olga', '06.06.1951', 'FD OST', $aw2, 'Ausschr. droht!'], ['Unbekannt,Nora', '01.01.1950', 'FD KHK', $aw1, '']],
        'eingegangen' => [['Jedermann,Heinz', '09.09.1955', 'FD KHK', $awt2(max($awin(-8), AwQuartal::beginn($awv(0)))), $awk4(0)], ['Gestern,Emma', '30.08.1949', 'FD D2', $aw1, $awk4(1)]],
    ]]));
    file_put_contents("$ziel/liste-fremd.pdf", aw_datenstelle(['tag' => $awt2($awin(0)), 'bis' => $awt2($awin(-5)), 'quartal' => $awk4(0), 'bsnr' => '111222333', 'zeilen' => []]));
    if (getenv('VORSCHAU_AUSWERTUNG_LISTE') === '1') {
        $GLOBALS['aw_test_modul'] = $awk; AwPatienten::zuruecksetzen(); $awl = \PraxisherzAuswertung\DatenstelleStand::einlesen($awk, (string)file_get_contents("$ziel/liste-datenstelle.pdf"), 'Anna Beispiel'); if ($awl[0]['arzt'] === '') \PraxisherzAuswertung\DatenstelleStand::arztWaehlen($awk, $awl[0]['stelle'], 'EB');
    }
}
// Stand der Privatrechnungen (erfunden) für die Zeile GOÄ der Übersicht, je Quartal nur Summen
$awr = []; foreach (range(0, 3) as $i) $awr[AwQuartal::minus(AwQuartal::laufend(), $i)] = ['n' => 48, 'gestellt' => 512040, 'bezahlt_n' => 30 + 5 * $i, 'bezahlt' => 331020 + 50000 * $i, 'offen_n' => 18 - 5 * $i, 'offen' => 181020 - 50000 * $i, 'teilweise_n' => 1, 'storniert_n' => 2];
\PraxisherzAuswertung\Einst::setzen('rechnungen.stand', ['stand' => gmdate('Y-m-d\TH:i:s\Z', AwQuartal::jetzt() - 3600), 'zeit' => AwQuartal::jetzt(), 'ab' => AwQuartal::beginn(AwQuartal::minus(AwQuartal::laufend(), 3)), 'platz' => $awb['hinweise'], 'lauf' => '', 'je' => $awr]);
