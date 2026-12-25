<?php
declare(strict_types=1);
// Vorschau „Patient wählt selbst“: nach init-kalender-erinnern.php aufrufen (VORSCHAU_DATEN = derselbe Ordner). „Blutabnahme“ ist nur mit Terminlink buchbar, ein Link ist unterwegs,
// einer wurde nicht benutzt, einer kam nicht an, einer ist gebucht. Nur erfundene Daten.
use PraxisherzKalender\{Frage, Online, OnlineArten, Speicher, T2medSperre, Terminlink, Termine, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
require_once __DIR__ . '/kalender-homepage.php';
PraxisherzPatienten::$ordner = "$ziel/patienten"; PraxisherzPatienten::$meldungen = "$ziel/meldungen";
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen(); Online::$austausch = "$ziel/austausch/homepage_kalender";
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
file_put_contents(Online::$austausch . '/ist.json', json_encode(['plugin' => '0.19.0'] + (array)json_decode((string)file_get_contents(Online::$austausch . '/ist.json'), true)));
Speicher::setzen('online_sammel', '0');
Online::schritt($k); kalender_homepage(); Online::schritt($k);
$art = (string)Speicher::zeile("SELECT kennung FROM terminarten WHERE name = 'Blutabnahme'")['kennung'];
OnlineArten::speichern($k, $art, ['online' => 'link', 'online_name' => '', 'vorlauf_tage' => '42', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'Carla Muster');
Frage::speichern($art, ['frage_an' => '1', 'frage' => 'Haben wir die Blutabnahme mit Ihnen vereinbart?', 'richtig' => 'ja', 'hinweis' => 'Bitte rufen Sie uns vorher an.']);
$jetzt = Zeit::jetzt();
$leute = [['4711', 'Max', 'Mustermann', '1970-04-01', '0151 23456789', 2], ['4791', 'Lena', 'Muster', '1991-03-06', '0151 23456785', 15], ['4793', 'Ina', 'Beispiel', '1988-11-30', '0151 23456787', 1], ['4790', 'Pia', 'Probe', '1980-05-02', '0151 23456784', 5]];
$ids = [];
foreach ($leute as [$nr, $vor, $nach, $geb, $handy, $tage]) {
    $ids[$nr] = Terminlink::anlegen($k, ['terminart' => $art, 'patient' => ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb], 'handy' => $handy, 'handy_von' => 'team', 'kennung' => bin2hex(random_bytes(16))], 'Carla Muster');
    Speicher::tun('UPDATE terminlinks SET zeit = ?, bis = ? WHERE id = ?', [$jetzt - $tage * 86400, Zeit::plus(Zeit::heute(), Terminlink::TAGE - $tage), $ids[$nr]]);
}
Speicher::tun("UPDATE terminlinks SET stand = 'offen', sms = 'gesendet', job = ? WHERE id = ?", [str_repeat('a1', 16), $ids['4711']]);      // verschickt: mit der Nummer des Auftrags, sonst gilt die SMS als offen
Speicher::tun("UPDATE terminlinks SET stand = 'abgelaufen', sms = 'gesendet' WHERE id = ?", [$ids['4791']]);
Speicher::tun("UPDATE terminlinks SET stand = 'fehler', meldung = 'Die SMS wurde abgelehnt.' WHERE id = ?", [$ids['4793']]);
$t = Speicher::zeile('SELECT id FROM termine WHERE terminart = ? ORDER BY beginn LIMIT 1', [$art]);
Speicher::tun("UPDATE terminlinks SET stand = 'gebucht', sms = 'gesendet', termin = ? WHERE id = ?", [$t['id'], $ids['4790']]);
Speicher::tun('DELETE FROM rueck');
Online::schritt($k); kalender_homepage(); Online::schritt($k);
