<?php
// Patientenkarte in der Vorschau: ein erfundener Patient (Max Mustermann, 01.04.1970, Nr. 4711) mit Offenem in jedem Modul.
// Aufruf nach beiden init.php: php scripts/modul-vorschau/init-karte.php <Ordner der Module> <Ordner der Kasse>  (genutzt von tests/browser/test_patientenkarte.py)
$root = dirname(__DIR__, 2);
[, $module, $kasse] = $argv;
$db = new PDO("sqlite:$kasse/payments.sqlite");
$db->exec("UPDATE invoice_inbox SET patient_birthdate='1970-04-01' WHERE patient_name='Mustermann, Max'");
$db->exec("UPDATE invoice_inbox SET patient_name='Mustermann, Max', patient_birthdate='1970-04-01' WHERE patient_name='Musterfrau, Erika'");
spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
$v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = "$module/patienten";
$e = $v::nachPatientennummer('4711');
$v::speichern((int)$e['rid'], ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['030 1234580', '0151 23456789'], 'tel_art' => ['Privat', ''], 'handy' => '0151 23456789', 'email' => 'max@example.org', 'rechnung' => 'mail'], 'patient', 'Anna Beispiel');
$v::einwilligungSetzen((int)$e['rid'], 'ja', 'fragebogen', 'Fragebogen');
putenv("PRAXISHERZ_DATEN=$module/signatur"); putenv("PRAXISHERZ_SUITE_HILFE=$root/core/php/modul/Praxisherz.php");
require $root . '/modules/signatur/src/bootstrap.php';
PraxisherzSignatur\Speicher::$data = "$module/signatur";
$vor = null; foreach (PraxisherzSignatur\Seite::vorlagen(true) as $x) if ($x['art'] === 'datenschutz' && (int)$x['ablauf']) $vor = $x;
$pad = PraxisherzSignatur\Seite::pads(true)[1]['id'];
$id = PraxisherzSignatur\Seite::vorgangAnlegen(['vorlage_id' => $vor['id'], 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'pad_id' => $pad], 'anna', ['name' => 'Praxis Dr. Beispiel']);
$z = PraxisherzSignatur\Seite::vorgang($id); $z['unterschrieben'] = time() - 86400 * 20; PraxisherzSignatur\Seite::einwilligungMerken($z);
PraxisherzSignatur\Seite::pdo()->exec("UPDATE vorgaenge SET status='uebertragen' WHERE id=$id");
foreach (PraxisherzSignatur\Seite::vorlagen(true) as $x) if ($x['art'] === 'aufklaerung') { PraxisherzSignatur\Seite::vorgangAnlegen(['vorlage_id' => $x['id'], 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'pad_id' => $pad], 'anna', ['name' => 'Praxis Dr. Beispiel']); break; }
