<?php
declare(strict_types=1);
// Vorschau „Automatischer Anruf vor dem Termin“: nach init-kalender-erinnern.php aufrufen (VORSCHAU_DATEN = derselbe Ordner). Patienten ohne Handy und E-Mail in allen Ständen: noch nicht gefragt,
// zugestimmt, bestätigt, anderer Termin, nicht erreicht. Das Telefon ist nachgestellt (telefon.json). Nur erfundene Daten.
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Anliegen, Erinnerungsanruf, ErinnerungsanrufDienst, Speicher, Terminarten, Termine, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
PraxisherzPatienten::$ordner = "$ziel/patienten"; PraxisherzPatienten::$meldungen = "$ziel/meldungen"; PraxisherzPatienten::verzeichnis();
Verzeichnis::$ordner = "$ziel/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$leute = ['4801' => ['Udo', 'Festnetz'], '4802' => ['Ida', 'Beispielfrau'], '4803' => ['Karl', 'Muster'], '4804' => ['Rosa', 'Probe'], '4805' => ['Emil', 'Beispiel']];
foreach ($leute as $nr => [$vor, $nach]) Verzeichnis::speichern(0, ['nummer' => (string)$nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '1940-05-0' . ($nr % 10), 'tel' => ['030 2312520' . ($nr % 10)], 'tel_art' => ['Privat']], 'patient');
(new PDO("sqlite:$ziel/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw_erinnerung = 'ja' WHERE nummer BETWEEN '4801' AND '4805'");
Verzeichnis::zuruecksetzen();
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen(); Anliegen::$austausch = "$ziel/austausch/kalender_telefon";
if (!is_dir(Anliegen::$austausch)) mkdir(Anliegen::$austausch, 0755, true);
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
$echt = Zeit::jetzt();
$art = array_values(array_filter(Terminarten::liste(), static fn(array $a): bool => $a['name'] === 'Blutabnahme'))[0]['kennung'];
Erinnerungsanruf::speichern($k, ['an' => '1', 'von' => '9', 'bis' => '17', 'versuche' => '2', 'je_tag' => '20']);
file_put_contents(ErinnerungsanrufDienst::ordner('telefon.json'), json_encode(['format' => 1, 'stand' => 'ok', 'bereit' => '', 'fehlt' => [], 'telefone' => [['nummer' => '201', 'name' => 'Empfang'], ['nummer' => '202', 'name' => 'Labor']]]));
$tag = Zeit::plus(Zeit::heute(), 1);
Zeit::$jetzt = $echt - 5 * 86400;
$ids = [];
foreach (array_keys($leute) as $i => $nr) $ids[$nr] = Termine::vergeben($k, ['terminart' => $art, 'beginn' => (int)Zeit::punkt($tag, 540 + 10 * $i), 'patient' => ['nummer' => (string)$nr, 'vorname' => $leute[$nr][0], 'nachname' => $leute[$nr][1], 'geburtsdatum' => '1940-05-0' . ($nr % 10)], 'handy' => '', 'schon' => 1], 'Carla Muster')['id'];
Zeit::$jetzt = $echt - 900;
foreach (['4802' => '', '4803' => 'bestaetigt', '4804' => 'verlegen', '4805' => 'nicht_da'] as $nr => $aus) {
    Erinnerungsanruf::merken($k, Termine::eins($k, $ids[$nr])['patient'], true, 'Carla Muster');
    if ($aus === '') continue;
    Speicher::tun("INSERT INTO anrufe(termin, ruf, stand, gehoert, zeit) VALUES(?, ?, 'laeuft', 1, ?)", [$ids[$nr], bin2hex(random_bytes(16)), Zeit::jetzt()]);
    Erinnerungsanruf::beenden((array)Speicher::zeile('SELECT * FROM anrufe ORDER BY id DESC LIMIT 1'), $aus);
}
Zeit::$jetzt = null;
