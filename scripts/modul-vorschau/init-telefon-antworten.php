<?php
declare(strict_types=1);
// „Antworten“ am Anliegen in der Vorschau: Das Modul Dokumente kann KIM mit PDF, ein Pflegedienst mit KIM-Adresse, eine Praxis ohne, ein Unbekannter und eine Patientin
// haben angerufen. Alles erfunden. Aufruf nach init.php: php scripts/modul-vorschau/init-telefon-antworten.php  (genutzt von tests/browser/test_telefon_antworten.py)
// Gibt die Kennungen der Anliegen und den Schlüssel des nachgestellten Moduls Dokumente als JSON aus.
$root = dirname(__DIR__, 2);
$ziel = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
date_default_timezone_set('Europe/Berlin');
foreach (['PRAXISHERZ_DATEN' => "$ziel/telefon", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => $root . '/modules/telefon', 'PRAXISHERZ_SUITE_HILFE' => $root . '/core/php/modul/Praxisherz.php',
    'PRAXISHERZ_AUSTAUSCH' => "$ziel/austausch/dokumente_telefon"] as $n => $w) putenv("$n=$w");
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/core/php/Verzeichnis.php';
require $root . '/modules/telefon/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Vorgaenge};
Anlage::$data = "$ziel/telefon";
$vz = Praxisherz\Core\Verzeichnis::class;
$vz::$ordner = "$ziel/patienten";
$vz::$nurLesen = false;
$vz::zuruecksetzen();
$kim = ['name' => 'Pflegedienst Sonnenschein', 'gruppe' => 'Pflege', 'telefon' => '030 1234595', 'kim' => 'pflegedienst@beispiel.kim.telematik'];
foreach ($vz::festWege('', 1000) as $w) if ($w['name'] === $kim['name']) $vz::speichern((int)$w['rid'], $kim, 'fest', 'Vorschau');
$e = $vz::nachPatientennummer('4712');
$vz::speichern((int)$e['rid'], ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => ['0170 1234567', '030 1234590'], 'handy' => '0170 1234567', 'email' => 'erika.musterfrau@example.org'], 'patient', 'Vorschau');
$vz::zuruecksetzen();
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ziel/patienten");
$paar = sodium_crypto_box_keypair();
foreach (['', '/kim', '/kim/auftraege', '/kim/anhaenge'] as $o) if (!is_dir("$ziel/austausch/dokumente_telefon$o")) mkdir("$ziel/austausch/dokumente_telefon$o", 0770, true);
file_put_contents("$ziel/austausch/dokumente_telefon/kim/dokumente.json", json_encode(['format' => 1, 'pub' => base64_encode(sodium_crypto_box_publickey($paar)), 'senden' => true, 't2med' => false, 'neu' => true, 'anhaenge' => 3, 'anhang_max' => 2 * 1024 * 1024]));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel'], "$ziel/verbindungen", "$ziel/schluessel");
$aus = ['paar' => base64_encode($paar)];
foreach (['heim' => ['030 1234595', 'Frau Sonnenschein', 'Bitte den aktuellen Medikamentenplan für eine Bewohnerin schicken.'], 'praxis' => ['030 1234596', 'Praxis Beispiel', 'Bittet um den letzten Laborbericht.'],
    'fremd' => ['030 5557799', 'Frau Unbekannt', 'Sanitätshaus fragt nach einer Verordnung.'], 'patient' => ['0170 1234567', '', 'Möchte wissen, ob sie nüchtern kommen muss.']] as $wer => [$tel, $name, $text]) {
    $aus[$wer] = Vorgaenge::anlegen($k, ['art' => 'rueckruf', 'text' => $text, 'telefon' => $tel, 'name' => $name] + ($wer === 'patient' ? ['nummer' => '4712'] : []));
}
echo json_encode($aus), "\n";
