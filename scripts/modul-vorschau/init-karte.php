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
$v::speichern((int)$e['rid'], ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'geschlecht' => 'male', 'tel' => ['030 1234580', '0151 23456789'], 'tel_art' => ['Privat', ''], 'handy' => '0151 23456789', 'email' => 'max@example.org', 'rechnung' => 'mail'], 'patient', 'Anna Beispiel');
$v::einwilligungSetzen((int)$e['rid'], 'ja', 'fragebogen', 'Fragebogen');
$v::notizSpeichern((int)$e['rid'], 'Hört schlecht, bitte laut sprechen.', 'Anna Beispiel', '', strtotime('-40 days'));
putenv("PRAXISHERZ_DATEN=$module/signatur"); putenv("PRAXISHERZ_SUITE_HILFE=$root/core/php/modul/Praxisherz.php");
require $root . '/modules/signatur/src/bootstrap.php';
PraxisherzSignatur\Speicher::$data = "$module/signatur";
$vor = null; foreach (PraxisherzSignatur\Seite::vorlagen(true) as $x) if ($x['art'] === 'datenschutz' && (int)$x['ablauf']) $vor = $x;
$pad = PraxisherzSignatur\Seite::pads(true)[1]['id'];
$id = PraxisherzSignatur\Seite::vorgangAnlegen(['vorlage_id' => $vor['id'], 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'pad_id' => $pad], 'anna', ['name' => 'Praxis Dr. Beispiel']);
$z = PraxisherzSignatur\Seite::vorgang($id); $z['unterschrieben'] = time() - 86400 * 20; PraxisherzSignatur\Seite::einwilligungMerken($z);
PraxisherzSignatur\Seite::pdo()->exec("UPDATE vorgaenge SET status='uebertragen' WHERE id=$id");
foreach (PraxisherzSignatur\Seite::vorlagen(true) as $x) if ($x['art'] === 'aufklaerung') { PraxisherzSignatur\Seite::vorgangAnlegen(['vorlage_id' => $x['id'], 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'pad_id' => $pad], 'anna', ['name' => 'Praxis Dr. Beispiel']); break; }
// Übersicht des Patienten: erledigte Anliegen und Anrufe im kurzen Verlauf, Arbeitsplätze für Aufgaben
require $root . '/modules/telefon/src/bootstrap.php';
PraxisherzTelefon\Anlage::$data = "$module/telefon";
$tf = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla Muster', 'PRAXISHERZ_CSRF' => 'x'], "$module/verbindungen", "$module/schluessel");
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$module/patienten");
$wer = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
foreach ([[3, ['art' => 'anruf', 'stand' => 'angenommen', 'wer' => 'Empfang']], [9, ['art' => 'anliegen', 'titel' => 'Überweisung', 'wer' => 'Carla Muster']], [9, ['art' => 'sms']], [16, ['art' => 'anruf', 'stand' => 'aufgelegt', 'wer' => '']],
    [24, ['art' => 'anliegen', 'titel' => 'Rezept', 'wer' => 'Anna Beispiel']], [31, ['art' => 'anruf', 'stand' => 'angenommen', 'wer' => 'Labor']], [45, ['art' => 'anliegen', 'titel' => 'Termin', 'wer' => 'Carla Muster']],
    [60, ['art' => 'anliegen', 'titel' => 'Rezept', 'wer' => 'Anna Beispiel']], [71, ['art' => 'anruf', 'stand' => 'angenommen', 'wer' => 'Empfang']], [90, ['art' => 'anliegen', 'titel' => 'Rückruf', 'wer' => 'Anna Beispiel']]] as $i => [$tage, $d])
    PraxisherzTelefon\Kurzverlauf::merken($tf, 'v:vorschau' . $i, $wer, time() - $tage * 86400 - $i * 600, $d);
// Verlauf in den übrigen Modulen: Untersuchung, Arztbrief in der Akte, E-Mail an den Patienten, Fragebogen, Zahlungen
$rein = static function (PDO $p, string $tabelle, array $f): void { $p->prepare("INSERT INTO $tabelle (" . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f)); };
$tag = static fn(int $n): int => strtotime("-$n days 10:20");
require_once $root . '/modules/sono/src/bootstrap.php';
PraxisherzSono\Speicher::$data = "$module/sono"; PraxisherzSono\Speicher::zuruecksetzen();
$id = PraxisherzSono\Studien::anlegen($wer + ['name' => 'Max Mustermann', 'pid' => 'p-4711', 'geschlecht' => 'm'], 'schilddruese', 0, 't2med', 'Carla Muster', '', $tag(7));
PraxisherzSono\Speicher::pdo()->prepare("UPDATE studien SET status = 'uebertragen', kontext = 'vorschau', befund_von = 'Dr. med. Erika Beispiel', uebertragen = ? WHERE id = ?")->execute([$tag(7), $id]);
require_once $root . '/modules/dokumente/src/bootstrap.php';
PraxisherzDokumente\Speicher::$data = "$module/dokumente"; PraxisherzDokumente\Speicher::zuruecksetzen();
$dk = PraxisherzDokumente\Speicher::pdo();
$vorlage = (string)$dk->query("SELECT datei FROM dokumente WHERE p_nummer = '4711' LIMIT 1")->fetchColumn();
$rein($dk, 'dokumente', ['quelle' => 'fax', 'eingang' => $tag(11), 'datei' => $vorlage, 'status' => 'erledigt', 'art' => 'facharzt', 'kurz' => 'Kardiologie', 'p_vorname' => 'Max', 'p_nachname' => 'Mustermann', 'p_geb' => '1970-04-01', 'p_nummer' => '4711', 'p_stand' => 'gefunden',
    'vidiert_von' => 'berta', 'vidiert_name' => 'Dr. med. Berta Beispiel', 'vidiert_zeit' => $tag(9), 'abgelegt' => $tag(9), 'erledigt' => $tag(9), 'erledigt_von' => 'Carla Muster']);
$rein($dk, 'faxe', ['status' => 'gesendet', 'quelle' => 'hochladen', 'titel' => 'Beispiel', 'datei' => 'vorschau.pdf', 'erstellt' => $tag(12), 'fertig' => $tag(12), 'von' => 'Carla Muster', 'weg' => 'mail', 'patient' => json_encode($wer + ['quelle' => 'telefonbuch'], JSON_UNESCAPED_UNICODE)]);
if (!is_dir("$module/austausch/fragebogen_signatur")) mkdir("$module/austausch/fragebogen_signatur", 0700, true);      // Datenschutz-Unterschrift: Gültigkeit und Widerruf
PraxisherzSignatur\Datenschutz::$austausch = "$module/austausch/fragebogen_signatur"; PraxisherzSignatur\Datenschutz::melden();      // sonst der Pad-Dienst
$fb = new PDO('sqlite:' . (glob("$module/fragebogen/*.db") ?: glob("$module/fragebogen/*.sqlite"))[0], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rein($fb, 'einladungen', ['id' => str_repeat('V', 22), 'bogen_id' => 1, 'titel' => 'Aufnahmebogen', 'bogen' => '{}', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'schluessel' => 'x', 'geheim' => 'x', 'status' => 'abgelegt', 'wege' => 'sms', 'ablauf' => $tag(5),
    'erstellt' => $tag(20), 'ausgefuellt' => $tag(19), 'abgelegt' => $tag(18), 'abgelegt_von' => 'Carla Muster', 'geaendert' => $tag(18), 'geb_ok' => 1]);
foreach ([[14, 8420, 'card', 'successful', 'RE-V1', null], [120, 3500, 'cash', 'successful', null, null], [200, 5210, 'card', 'successful', 'RE-V2', $tag(199)]] as $i => [$n, $cent, $art, $st, $re, $storno]) {
    $rein($db, 'visits', ['id' => $b = bin2hex(random_bytes(16)), 'context_id' => "verlauf-$i", 'patient_id' => 'p-4711', 'patient_name' => 'Max Mustermann', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '4711', 'oauth_cipher' => 'x', 'created_at' => $tag($n), 'expires_at' => $tag($n)]);
    $rein($db, 'payments', ['id' => bin2hex(random_bytes(16)), 'visit_id' => $b, 'request_id' => "verlauf-$i", 'request_hash' => 'x', 'reference' => "verlauf-$i", 'reader_id' => "vorschau-$i", 'amount_cents' => $cent, 'services_json' => '[]', 'payment_status' => $st, 'created_at' => $tag($n), 'paid_at' => $tag($n), 't2med_invoice' => $re, 'payment_method' => $art, 'storno_at' => $storno]);
}
