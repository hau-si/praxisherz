<?php
// Kalender: erfundene Terminzeiten und Termine für heute und die nächsten Tage. Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
use PraxisherzKalender\{Frei, Oeffnung, Speicher as KalenderSpeicher, Terminarten, Termine, Zeit as KalenderZeit};
foreach (['kalender', 'kalender-ausgang', 'kalender-platz', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/schluessel/kalender.key")) file_put_contents("$ziel/schluessel/kalender.key", bin2hex(random_bytes(32)));
$sprech = ['mo' => ['08:00-12:00', '15:00-18:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00', '15:00-18:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []];
if (!is_file("$ziel/verbindungen/kalender.json")) file_put_contents("$ziel/verbindungen/kalender.json", json_encode(['zeiten' => ['format' => 1, 'woche' => ['sprech' => $sprech], 'ereignisse' => [], 'feiertage' => ['tage' => []]],
    'nachrichten' => ['ausgang' => "$ziel/kalender-ausgang", 'sms' => true, 'mail' => false], 'arbeitsplatz' => ['ordner' => "$ziel/kalender-platz"], 'texte' => ['rueck' => 10]], JSON_UNESCAPED_UNICODE));
KalenderSpeicher::$data = "$ziel/kalender";
KalenderSpeicher::zuruecksetzen();
if (is_file("$ziel/kalender/kalender.db")) return;
$kk = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
Terminarten::zeitenSpeichern($kk, 'akut', ['mo' => '10-11', 'di' => '10-11', 'mi' => '8-9', 'do' => '10-11', 'fr' => '10-11']);
Terminarten::t2medErledigt();
$leute = [['Mustermann', 'Max', '1970-04-01', [1, 3]], ['Musterfrau', 'Erika', '1964-08-12', [4]], ['Beispiel', 'Ina', '1988-11-30', [2]], ['Muster', 'Tom', '1951-02-17', [6]], ['Beispiel', 'Jonas', '1999-07-05', [5]]];
foreach (Frei::naechste('akut', Oeffnung::paket($kk), 14) as $i => $p) {
    if ($i % 3 === 2) continue;                                            // dazwischen bleibt etwas frei
    [$nach, $vor, $geb, $anlass] = $leute[$i % 5];
    Termine::vergeben($kk, ['terminart' => 'akut', 'beginn' => $p['beginn'], 'patient' => ['nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => $geb], 'anliegen' => $anlass, 'beratung' => 1, 'rezept' => $i % 2, 'handy' => $i % 2 ? '0151 2345678' . ($i % 10) : ''], 'Carla Muster');
}
unset($kk);
