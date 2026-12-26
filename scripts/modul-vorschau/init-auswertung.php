<?php
// Auswertung: erfundene Statistiken über acht ganze Quartale und das laufende (Beispieldateien aus modules/auswertung/tests/beispiel.php). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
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
foreach ([[0, false, 100], [1, false, 96], [2, true, 103], [3, true, 98], [4, true, 100], [5, true, 97], [6, true, 95], [7, true, 92]] as [$n, $vorher, $faktor]) {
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
$awa = AwEmpfang::antwort($awk, $awb['hinweise'], $awb, ['action' => 'bereit', 'kann' => ['termine'], 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'marke' => '']);
$awtag = max(AwQuartal::beginn(AwQuartal::laufend()), date('Y-m-d', AwQuartal::jetzt() - 86400)); $awp = aw_patienten($awtag);
// VORSCHAU_AUSWERTUNG_VIELE=1: 240 weitere erfundene Leute über das ganze Quartal, damit Kalender, Altersübersicht und „Abrechnung prüfen“ etwas zeigen
if (getenv('VORSCHAU_AUSWERTUNG_VIELE') === '1') {
    require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-viele.php';
    $awp = [...$awp, ...aw_viele($awtag, "$ziel/patienten")];
}
// „DMP ohne Termin“: weitere erfundene Dokumentationen, Termine aus der Sicherung und die Anlässe, wie die Basis sie hinlegt
$awv = static fn(int $n): string => AwQuartal::minus(AwQuartal::laufend(), $n);
foreach ($awp as $i => $x) if ($d = ['61204' => [['asthma', $awv(1)]], '61377' => [['dm2', $awv(1)], ['khk', $awv(2)]], '61410' => [['khk', $awv(1)]], '61815' => [['dm2', $awv(3)]], '61931' => [['copd', $awv(1)]]][$x['nr']] ?? null) $awp[$i]['dmp'] = $d;
foreach ($awp as $i => $x) if ($x['nr'] === '61931') $awp[$i]['naechster_termin'] = date('Y-m-d', strtotime(AwQuartal::ende(AwQuartal::laufend())) + 10 * 86400);
if (!is_dir("$ziel/auswertung-ap")) mkdir("$ziel/auswertung-ap", 0755);
$awo = (array)json_decode((string)file_get_contents("$ziel/verbindungen/auswertung.json"), true); file_put_contents("$ziel/verbindungen/auswertung.json", json_encode($awo + ['arbeitsplatz' => ['ordner' => "$ziel/auswertung-ap"]], JSON_UNESCAPED_UNICODE));
file_put_contents("$ziel/auswertung-ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 0, 'name' => 'Kontrolltermin', 'vorlauf' => 2, 'wann' => 'einmal'], ['id' => -1, 'name' => 'DMP-Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal', 'fuer' => 'dmp']]], JSON_UNESCAPED_UNICODE));
$awt = aw_lieferung($awp, gmdate('Y-m-d\TH:i:s\Z', AwQuartal::jetzt() - 3600), 1, 'aaaaaaaaaaaaaaaa', ['termine' => true, 'terminarten' => []], ['termine'])[0];
if (!AwEmpfang::antwort($awk, $awb['hinweise'], $awb, ['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $awa['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen($awt, $awa, 1, 1)])['ok']) fwrite(STDERR, "Vorschau: Hinweise je Patient nicht angelegt.\n");
// Stand der Privatrechnungen (erfunden) für die Zeile GOÄ der Übersicht, je Quartal nur Summen
$awr = []; foreach (range(0, 3) as $i) $awr[AwQuartal::minus(AwQuartal::laufend(), $i)] = ['n' => 48, 'gestellt' => 512040, 'bezahlt_n' => 30 + 5 * $i, 'bezahlt' => 331020 + 50000 * $i, 'offen_n' => 18 - 5 * $i, 'offen' => 181020 - 50000 * $i, 'teilweise_n' => 1, 'storniert_n' => 2];
\PraxisherzAuswertung\Einst::setzen('rechnungen.stand', ['stand' => gmdate('Y-m-d\TH:i:s\Z', AwQuartal::jetzt() - 3600), 'zeit' => AwQuartal::jetzt(), 'ab' => AwQuartal::beginn(AwQuartal::minus(AwQuartal::laufend(), 3)), 'platz' => $awb['hinweise'], 'lauf' => '', 'je' => $awr]);
