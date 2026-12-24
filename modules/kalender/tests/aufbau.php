<?php
declare(strict_types=1);
// Aufbau des Moduls: gemeinsame Stellen, an denen mehrere Teile hängen. Bestätigung „In T2med gesperrt“ (T2medSperre). Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Speicher, T2medSperre, Terminarten, Zeit};

$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir);
$quellen = [];
foreach (glob(dirname(__DIR__) . '/src/*.php') as $f) $quellen[basename($f, '.php')] = (string)file_get_contents($f);

// ---- In T2med gesperrt ----
check(T2medSperre::offen() === [] && T2medSperre::hinweis() === '' && T2medSperre::bestaetigt('akut') === null && !T2medSperre::gilt('akut', '2027-01-12', 600, 605), 'noch keine Zeiten: nichts offen, nichts bestätigt');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(T2medSperre::offen() === [['art' => 'akut', 'name' => 'Akuttermin', 'zeiten' => 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00']], json_encode(T2medSperre::offen(), JSON_UNESCAPED_UNICODE));
T2medSperre::bestaetigen('akut', 'Carla');
check(T2medSperre::hinweis() === '' && T2medSperre::bestaetigt('akut') === ['name' => 'Carla', 'zeit' => Zeit::jetzt()] && T2medSperre::unbestaetigt('akut') === '', 'der Haken erledigt auch den Hinweis, wenn nur diese Terminart Zeiten hat');
check(T2medSperre::gilt('akut', '2027-01-12', 600, 605) && T2medSperre::gilt('akut', '2027-01-13', 535, 540) && !T2medSperre::gilt('akut', '2027-01-13', 535, 545) && !T2medSperre::gilt('akut', '2027-01-16', 600, 605), 'gilt je Wochentag und nur ganz innerhalb');
$b = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
Terminarten::zeitenSpeichern($k, $b, ['di' => '8-9']);
T2medSperre::bestaetigen('akut', 'Carla');
check(count(T2medSperre::offen()) === 2 && !T2medSperre::gilt($b, '2027-01-12', 480, 490), 'zwei Terminarten mit Zeiten: Der Haken der einen erledigt den Hinweis nicht');
T2medSperre::bestaetigen();
check(T2medSperre::offen() === [], 'Knopf „Erledigt“');
Terminarten::zeitenSpeichern($k, $b, []); Terminarten::zeitenSpeichern($k, 'akut', []);
check(str_starts_with(T2medSperre::hinweis(), 'Es gibt keine Terminzeiten mehr.'), 'alle Zeiten weg: dort wieder freigeben');
foreach ($quellen as $name => $text) check($name === 'T2medSperre' || !preg_match('/online_haken|t2med_sperren/', $text), "$name liest die Bestätigungen selbst statt über T2medSperre");

echo "Kalender: Aufbau und gemeinsame Stellen in Ordnung.\n";
