<?php
declare(strict_types=1);
// Vorschau „Terminerinnerung, Verschieben, Zähler“: nach init.php mit VORSCHAU_KALENDER_ONLINE=1 aufrufen (VORSCHAU_DATEN = derselbe Ordner). Zweite Terminart „Blutabnahme“ mit
// Vorbereitung, Patienten mit und ohne Zustimmung, eine gescheiterte Erinnerung, gezählte Termine, ein Wunsch zu verschieben. Nur erfundene Daten.
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Erinnerung, Frei, Klaeren, Oeffnung, Online, Speicher, T2medSperre, Terminarten, Termine, Verschieben, Zaehler, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
if (!is_dir("$ziel/meldungen")) mkdir("$ziel/meldungen", 0755, true);
PraxisherzPatienten::$ordner = "$ziel/patienten"; PraxisherzPatienten::$meldungen = "$ziel/meldungen"; PraxisherzPatienten::verzeichnis();
Verzeichnis::$ordner = "$ziel/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$leute = ['4711' => ['Max', 'Mustermann', '1970-04-01', '0151 23456789', 'ja'], '4790' => ['Pia', 'Probe', '1980-05-02', '', 'ja'], '4791' => ['Lena', 'Muster', '1991-03-06', '0151 23456785', ''], '4792' => ['Udo', 'Beispielmann', '1958-03-09', '0151 23456786', 'nein'], '4793' => ['Ina', 'Beispiel', '1988-11-30', '0151 23456787', 'ja']];
foreach ($leute as $nr => [$vor, $nach, $geb, $handy]) Verzeichnis::speichern((int)(Verzeichnis::nachPatientennummer((string)$nr)['rid'] ?? 0), ['nummer' => (string)$nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'handy' => $handy], 'patient');
Verzeichnis::zuruecksetzen();
$db = new PDO("sqlite:$ziel/patienten/patienten.sqlite");
foreach ($leute as $nr => $l) $db->prepare('UPDATE patienten SET einw_erinnerung = ? WHERE nummer = ?')->execute([$l[4], (string)$nr]);
unset($db);
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen(); Online::$austausch = "$ziel/austausch/homepage_kalender";
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
$heute = Zeit::heute();
$echt = Zeit::jetzt();
$art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'farbe' => '3', 'symbol' => 'kalender', 'vorbereitung' => 'Bitte nüchtern kommen.']);
Terminarten::zeitenSpeichern($k, $art, ['mo' => '8-10', 'di' => '8-10', 'mi' => '9-10', 'do' => '8-10', 'fr' => '8-10']);
T2medSperre::bestaetigen();
Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0']);
Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => [$art]]);
Zaehler::einschalten(); Speicher::setzen('zaehler_seit', '2026-09-01');
Zeit::$jetzt = $echt - 3 * 86400;
$tag = Zeit::plus($heute, 2);
$ids = [];
foreach (array_keys($leute) as $i => $nr) [$vor, $nach, $geb] = $leute[$nr] and $ids[$nr] = Termine::vergeben($k, ['terminart' => $art, 'beginn' => (int)Zeit::punkt($tag, 480 + 10 * $i), 'patient' => ['nummer' => (string)$nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb], 'schon' => 1], 'Carla Muster')['id'];
foreach ([['2026-09-14', 'nicht_erschienen'], ['2026-11-02', 'nicht_erschienen'], ['2026-12-01', 'abgesagt_kurz']] as $i => [$am, $was])
    Speicher::tun('INSERT INTO zaehler(person, tag, was, terminart, termin_kennung) SELECT person, ?, ?, terminart, ? FROM termine WHERE id = ?', [$am, $was, str_repeat((string)$i, 32), $ids['4711']]);
Speicher::tun("INSERT INTO erinnerungen(termin, stufe, weg, stand, meldung, zeit) VALUES(?, 1, 'sms', 'fehler', 'Monatsgrenze für SMS erreicht.', ?)", [$ids['4793'], $echt - 3600]);
Klaeren::melden('verschieben_oft', $ids['4711'], (string)Zeit::punkt(Zeit::plus($tag, 1), 540));
Zeit::$jetzt = null;
// Das Plugin auf der Homepage ist aktuell
if (is_file(Online::$austausch . '/ist.json')) file_put_contents(Online::$austausch . '/ist.json', json_encode(['plugin' => '0.18.0', 'zeit' => $echt] + (array)json_decode((string)file_get_contents(Online::$austausch . '/ist.json'), true)));
Online::schritt($k);
