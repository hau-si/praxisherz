<?php
declare(strict_types=1);
// Vorschau „Arzt fällt aus“ und Telefonliste: nach init.php aufrufen (VORSCHAU_DATEN = derselbe Ordner). Zweite Terminart „Blutabnahme“ am Vormittag; Patienten mit Handynummer, mit E-Mail
// und Zustimmung, nur mit Festnetz, ohne Nummer und ein Ehepaar mit derselben Nummer. VORSCHAU_KALENDER_AUSFALL=eingetragen: Der Ausfall steht schon in der Liste, ein Versuch ohne Erfolg. Nur erfundene Daten.
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ausfall, Oeffnung, Speicher, T2medSperre, Terminarten, Termine, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
if (!is_dir("$ziel/meldungen")) mkdir("$ziel/meldungen", 0755, true);
PraxisherzPatienten::$ordner = "$ziel/patienten"; PraxisherzPatienten::$meldungen = "$ziel/meldungen"; PraxisherzPatienten::verzeichnis();
Verzeichnis::$ordner = "$ziel/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$leute = [['4711', 'Max', 'Mustermann', '1970-04-01', '0151 23456789', '', []], ['4801', 'Eva', 'Beispiel', '1980-01-01', '', 'eva@example.org', []], ['4802', 'Otto', 'Muster', '1950-05-05', '', '', ['030 5550001']],
    ['4803', 'Ida', 'Muster', '1952-06-06', '', '', ['030 5550001', '030 5550002']], ['4804', 'Tom', 'Beispielmann', '1990-02-02', '', '', []], ['4805', 'Lena', 'Musterfrau', '1991-03-06', '0151 23456785', '', []]];
foreach ($leute as [$nr, $vor, $nach, $geb, $handy, $mail, $tel]) Verzeichnis::speichern((int)(Verzeichnis::nachPatientennummer($nr)['rid'] ?? 0), ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'handy' => $handy, 'email' => $mail, 'tel' => $tel], 'patient');
(new PDO("sqlite:$ziel/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'ja' WHERE nummer = '4801'"); Verzeichnis::zuruecksetzen();
$f = "$ziel/verbindungen/kalender.json"; $v = json_decode((string)file_get_contents($f), true);
$v['nachrichten']['mail'] = true; $v['texte']['praxis'] = ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100'];
$v['zeiten']['praxen'] = [['id' => 'aaaaaaaaaaaaaaaa', 'name' => 'Praxis Dr. Muster', 'strasse' => 'Beispielweg 1', 'ort' => '12345 Musterstadt', 'telefon' => '030 23125200'], ['id' => 'bbbbbbbbbbbbbbbb', 'name' => 'Praxis Dr. Probe', 'strasse' => 'Musterplatz 2', 'ort' => '12345 Musterstadt', 'telefon' => '030 23125300']];
file_put_contents($f, json_encode($v, JSON_UNESCAPED_UNICODE));
Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen();
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'dora', 'PRAXISHERZ_NAME' => 'Dora%20Muster', 'PRAXISHERZ_RECHTE' => 'kalender,absagen_alle'], "$ziel/verbindungen", "$ziel/schluessel");
$art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'farbe' => '4', 'symbol' => 'labor']);
Terminarten::zeitenSpeichern($k, $art, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
T2medSperre::bestaetigen('', 'Dora Muster');
$heute = Zeit::heute();
foreach ($leute as $i => [$nr, $vor, $nach, $geb]) Termine::vergeben($k, ['terminart' => $art, 'beginn' => (int)Zeit::punkt($heute, 660 + 10 * $i), 'patient' => ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb], 'handy' => $nr === '4711' ? '0151 23456789' : ''], 'Dora Muster');
if (getenv('VORSCHAU_KALENDER_AUSFALL') === 'eingetragen') {
    $a = Ausfall::vorschau($k, ['wann' => 'heute']); $ids = array_map('strval', array_column($a['termine'], 'id'));
    Aktionen::tun($k, ['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$a['von'], 'bis' => (string)$a['bis'], 'wer' => (string)$a['wer'], 'sperren' => '1', 'weiter' => $a['weiter'], 'gezeigt' => implode(',', $ids), 'ids' => $ids], 'dora', 'Dora Muster');
}
