<?php
// Bildschirmfotos der Stellenliste: Weihnachten ist die Praxis zu, diese Wochen sind für Praktika nicht frei.
// Aufruf vor tests/browser/stellen-homepage.php: php scripts/modul-vorschau/init-praxisurlaub.php <Datenordner des Moduls Personal>
require dirname(__DIR__, 2) . '/modules/personal/src/bootstrap.php';
PraxisherzPersonal\Speicher::$data = $argv[1];
$zu = PraxisherzPersonal\Speicher::pdo()->prepare("INSERT OR REPLACE INTO praxistage (datum, art, name) VALUES (?, 'zu', 'Praxisurlaub')");
for ($t = strtotime('monday next week 12:00'), $ende = strtotime(date('Y') . '-12-31 12:00') + 86400; $t <= $ende; $t += 86400) $zu->execute([date('Y-m-d', $t)]);
