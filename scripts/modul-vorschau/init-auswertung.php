<?php
// Auswertung: erfundene Statistiken über fünf ganze Quartale und das laufende (Beispieldateien aus modules/auswertung/tests/beispiel.php). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel.php';
use PraxisherzAuswertung\{CsvQuelle, Einlesen as AwEinlesen, Angaben as AwAngaben, Einst as AwEinst, Regelstand as AwRegelstand, Quartal as AwQuartal, Speicher as AwSpeicher};
foreach (['auswertung', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/verbindungen/auswertung.json")) file_put_contents("$ziel/verbindungen/auswertung.json", json_encode(['zeiten' => ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00', '15:00-18:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00', '14:00-17:30'], 'do' => ['08:00-12:00', '15:00-18:00'], 'fr' => ['08:00-13:00']]], 'feiertage' => ['tage' => [['datum' => '2027-01-06', 'name' => 'Heilige Drei Könige'], ['datum' => '2027-08-15', 'name' => 'Mariä Himmelfahrt']]]]], JSON_UNESCAPED_UNICODE));
AwSpeicher::$data = "$ziel/auswertung";
AwSpeicher::zuruecksetzen();
if (is_file("$ziel/auswertung/auswertung.db")) return;
AwSpeicher::pdo();
if (getenv('VORSCHAU_AUSWERTUNG_LEER') === '1') return;      // wie nach der Installation
AwEinst::paketeSetzen('hausarzt', 'BY');
AwEinst::personenSetzen(['EB' => 'Dr. Beispiel', 'MM' => 'Dr. Muster'], []);
$q0 = AwQuartal::abgeschlossen();
foreach ([[0, false, 100], [1, false, 96], [2, true, 103], [3, true, 98], [4, true, 100]] as [$n, $vorher, $faktor]) {
    $dateien = [];
    foreach (['ebm', 'hzv', 'goae'] as $art) $dateien[] = ['id' => AwEinlesen::pruefen(new CsvQuelle(aw_beispiel($art, $vorher, $faktor, dazu: true)), 'anna')['id'], 'quartal' => AwQuartal::minus($q0, $n), 'ersetzen' => false];
    AwEinlesen::uebernehmen($dateien, 'anna', 'Anna Beispiel');
}
// Erfundene Angaben für „Dazu kommt voraussichtlich“; bewusst offen: Randzeiten und ein Teil der HZV-Zahlen
AwAngaben::speichern('kv', ['aerzte' => '2', 'napa' => '1', 'labor_bonus' => '100', 'ti_fehlt' => '0', 'einwilligung' => '1', 'videoabschlag' => '1']);
AwAngaben::speichern('hzv', ['verah_std' => '36', 'telemedizin' => '1', 'psycho' => '1', 'tk_termine' => '1', 'verband' => '1']);
foreach ([$q0 => 1, AwQuartal::laufend() => 0] as $q => $alles) if (($r = AwRegelstand::fuer('hzv', 'BY', 'hausarzt', (string)$q)) !== null) AwAngaben::quartalSpeichern((string)$q, ['impf_hzv' => '20', 'e.AOK_BY_HZV' => '520', 'k.AOK_BY_HZV' => '398', 'e.BKK_BY_HZV' => '160', 'k1.BKK_BY_HZV' => '6', 'k2.BKK_BY_HZV' => '70', 'k3.BKK_BY_HZV' => '51', 'k.EK_BY_HZV' => '162'] + ($alles ? ['krit_vor' => '6', 'e.TK_HZV' => '110', 'k.TK_HZV' => '88'] : []), $r);
