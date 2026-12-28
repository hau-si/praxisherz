<?php
declare(strict_types=1);
// Terminzettel aus dem Kalender: Max Mustermann (erfunden, Nr. 4711) hat heute und an den nächsten Tagen Termine, dazu ein zugeordneter Bondrucker und der Austauschordner zum Modul
// Terminzettel (<Daten>/zettel; antworten muss der Aufrufer). Aufruf nach init.php mit denselben Umgebungsvariablen: php scripts/modul-vorschau/init-kalender-zettel.php (genutzt von tests/browser/test_zettel.py)
$root = dirname(__DIR__, 2);
$ziel = (string)getenv('VORSCHAU_DATEN');
date_default_timezone_set('Europe/Berlin');
require_once $root . '/core/php/modul/Praxisherz.php';
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ziel/patienten");
require_once $root . '/modules/kalender/src/bootstrap.php';
use PraxisherzKalender\{Online, Speicher, Terminarten, Termine, Zeit};
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen(); Online::$austausch = "$ziel/austausch/homepage_kalender";
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
$labor = Terminarten::speichern($k, '', ['name' => 'Laborgespräch', 'dauer' => '10']);
Terminarten::zeitenSpeichern($k, $labor, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
foreach ([[0, '11:20'], [2, '10:20'], [16, '08:10'], [30, '09:40']] as [$plus, $uhr]) {
    $tag = Zeit::plus(Zeit::heute(), $plus);
    Termine::vergeben($k, ['terminart' => $labor, 'beginn' => Zeit::punkt($tag, (int)substr($uhr, 0, 2) * 60 + (int)substr($uhr, 3)), 'patient' => $max, 'schon' => 1, 'einschieben' => 1], 'Carla Muster');
}
if (!is_dir("$ziel/zettel")) mkdir("$ziel/zettel", 0770);
if (!is_file("$ziel/drucker.json")) file_put_contents("$ziel/drucker.json", json_encode(['warteschlangen' => [['name' => 'Bondrucker']]]));
