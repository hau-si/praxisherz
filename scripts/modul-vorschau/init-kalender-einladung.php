<?php
declare(strict_types=1);
// Vorschau „Termin davor“: nach init.php mit VORSCHAU_KALENDER_BUCHUNG=1 aufrufen (VORSCHAU_DATEN = derselbe Ordner). Eine erfundene Patientin ist zur „Kontrolle“ eingeladen, davor Blutabnahme.
// Ausgabe: Adresse von „Termin vergeben“ mit ihr. Nur erfundene Daten.
use PraxisherzKalender\{Einladung, NaechsteTermine, Speicher, Terminarten, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen(); NaechsteTermine::$austausch = "$ziel/austausch/auswertung_kalender";
if (!is_dir(NaechsteTermine::$austausch)) mkdir(NaechsteTermine::$austausch, 0755, true);
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
$kontrolle = (string)(Speicher::zeile("SELECT kennung FROM terminarten WHERE name = 'Kontrolle'")['kennung'] ?? '') ?: Terminarten::speichern($k, '', ['name' => 'Kontrolle', 'dauer' => '15', 'farbe' => '6']);
Terminarten::zeitenSpeichern($k, $kontrolle, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '11-12'));
$blut = (string)Speicher::zeile("SELECT kennung FROM terminarten WHERE name = 'Blutabnahme'")['kennung'];
$p = ['nummer' => '4720', 'vorname' => 'Nora', 'nachname' => 'Neumann', 'geburtsdatum' => '1961-03-02'];
Einladung::schluessel($k);
$pub = (string)base64_decode((string)json_decode((string)file_get_contents(NaechsteTermine::$austausch . '/schluessel.json'), true)['schluessel']);
$box = ['nummer' => $p['nummer'], 'geburt' => $p['geburtsdatum'], 'art' => $kontrolle, 'boegen' => [], 'vor' => ['art' => $blut, 'von' => 5, 'bis' => 9], 'von' => Zeit::heute(), 'bis' => Zeit::plus(Zeit::heute(), 60), 'zeit' => Zeit::jetzt()];
file_put_contents(NaechsteTermine::$austausch . '/einladung-' . bin2hex(random_bytes(16)) . '.json', json_encode(['format' => 1, 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($box), $pub))]));
Einladung::einsammeln($k);
$mit = Einladung::merken($k, $p, 'anna');
$tag = Zeit::plus(Zeit::montag(Zeit::heute()), 23);                         // Mittwoch in drei Wochen
echo "/vergeben?art=$kontrolle&beginn=" . Zeit::punkt($tag, 660) . "&vorgang=$mit";
