<?php
// Auswertung: erfundene Statistiken über fünf ganze Quartale und das laufende (Beispieldateien aus modules/auswertung/tests/beispiel.php). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel.php';
use PraxisherzAuswertung\{CsvQuelle, Einlesen as AwEinlesen, Einst as AwEinst, Quartal as AwQuartal, Speicher as AwSpeicher};
foreach (['auswertung', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/verbindungen/auswertung.json")) file_put_contents("$ziel/verbindungen/auswertung.json", json_encode(['zeiten' => ['format' => 1, 'feiertage' => ['tage' => [['datum' => '2027-01-06', 'name' => 'Heilige Drei Könige'], ['datum' => '2027-08-15', 'name' => 'Mariä Himmelfahrt']]]]], JSON_UNESCAPED_UNICODE));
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
    foreach (['ebm', 'hzv', 'goae'] as $art) $dateien[] = ['id' => AwEinlesen::pruefen(new CsvQuelle(aw_beispiel($art, $vorher, $faktor)), 'anna')['id'], 'quartal' => AwQuartal::minus($q0, $n), 'ersetzen' => false];
    AwEinlesen::uebernehmen($dateien, 'anna', 'Anna Beispiel');
}
