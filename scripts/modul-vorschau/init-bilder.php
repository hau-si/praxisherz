<?php
// Nacharbeit für die Bildschirmfotos: Die Vorschau zeigt eine fertig eingerichtete Praxis (Drucker, Verbindungen, Homepage, Bondruck, Stimme der Telefonanlage), alles erfunden.
// Aufruf nach beiden init.php: php scripts/modul-vorschau/init-bilder.php <Ordner der Module> <Ordner der Kasse>  (scripts/bildschirmfotos.sh). Die Browser-Tests nutzen das nicht;
// Drucker und eigene Anmeldung der Personen ergänzt router.php mit VORSCHAU_BILDER=1.
$root = dirname(__DIR__, 2);
[, $module, $kasse] = $argv;
date_default_timezone_set('Europe/Berlin');
$_SERVER['PRAXISHERZ_BENUTZER'] = 'anna';
require $root . '/core/php/modul/Praxisherz.php';
$ergaenzen = static function (string $datei, array $neu): void {
    if (!is_dir(dirname($datei))) mkdir(dirname($datei), 0755, true);
    file_put_contents($datei, json_encode($neu + (json_decode((string)@file_get_contents($datei), true) ?: []), JSON_UNESCAPED_UNICODE));
};
foreach (['nachrichten', 'gdt'] as $o) if (!is_dir("$module/$o")) mkdir("$module/$o", 0755, true);
$nachrichten = ['ausgang' => "$module/nachrichten", 'sms' => true, 'mail' => true];
$gdt = ['weg' => 'gdt', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$module/gdt"];

file_put_contents("$module/drucker.json", json_encode(['warteschlangen' => array_map(static fn(string $n): array => ['name' => $n, 'description' => $n, 'state' => 'bereit'], ['Praxisdrucker', 'Bondrucker', 'Etiketten'])]));
$ergaenzen("$module/verbindungen/personal.json", ['nachrichten' => $nachrichten]);

// Dokumente: Ablage in T2med (GDT) freigeschaltet, Nachrichten eingerichtet, Postfächer an, kein falsches „doppelt“
$ergaenzen("$module/verbindungen/dokumente.json", ['nachrichten' => $nachrichten, 't2med_zugang' => $gdt]);
putenv("PRAXISHERZ_DATEN=$module/dokumente");
require_once $root . '/modules/dokumente/src/bootstrap.php';
require_once $root . '/modules/dokumente/tests/hilfe.php';
PraxisherzDokumente\Speicher::$data = "$module/dokumente";
PraxisherzDokumente\Speicher::pdo()->exec('UPDATE dokumente SET gleich = 0');
PraxisherzDokumente\Speicher::pdo()->exec("UPDATE dokumente SET p_nachname = 'Mustermann', p_vorname = 'Max', p_geb = '1970-04-01', p_nummer = '4711', p_stand = 'gefunden' WHERE betreff = 'Atemnot seit gestern'");
dk_postfaecher("$module/verbindungen/dokumente.json", [
    ['id' => '0a1b2c3d', 'art' => 'kim', 'host' => '192.0.2.10', 'port' => 995, 'adresse' => 'praxis.beispiel@example.org', 'fachdienst' => 'mail.example.org:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Anmeldung1'],
    ['id' => '4e5f6a7b', 'art' => 'email', 'name' => 'praxis@example.org', 'host' => 'imap.example.org', 'adresse' => 'praxis@example.org']]);
// … was seit gestern beim Arzt liegt, wurde auch gestern vorgelegt; der alte Brief ist nicht erst heute erledigt
$pdo = PraxisherzDokumente\Speicher::pdo();
$pdo->exec('UPDATE verlauf SET zeit = (SELECT arzt_zeit FROM dokumente d WHERE d.id = dokument) WHERE dokument IN (SELECT id FROM dokumente WHERE arzt_zeit > 0 AND arzt_zeit < ' . strtotime('today') . ')');
$pdo->exec('UPDATE dokumente SET erledigt = eingang + 7200, geaendert = eingang + 7200 WHERE erledigt > 0 AND eingang < ' . (time() - 7 * 86400));
// … beide Postfächer vor kurzem abgerufen
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', $_SERVER, "$module/verbindungen", "$module/schluessel");
foreach (PraxisherzDokumente\Post::alle() as $p) {
    $stand = ['zeit' => time() - 40, 'ok' => true, 'meldung' => '', 'gut' => time() - 40, 'seit' => 0, 'zuletzt' => time() - ($p['art'] === 'kim' ? 5400 : 1800), 'zahl' => 3];
    (new ReflectionMethod(PraxisherzDokumente\Post::class, 'ersetzen'))->invoke(null, ['stand' => $stand, 'erst' => false] + $p);
}

// Terminzettel: Bondrucker zugeordnet, Absage per E-Mail und Praxisurlaub an, ein Zettel ist schon gedruckt
require_once $root . '/modules/terminzettel/src/bootstrap.php';
PraxisherzTerminzettel\Seite::$data = "$module/terminzettel";
PraxisherzTerminzettel\Seite::speichern(['cancel_enabled' => true, 'cancel_to' => 'termine@example.org', 'cancel_size' => 'small', 'qr_size' => 'small', 'urlaub_enabled' => true, 'urlaub_tage' => '90']
    + PraxisherzTerminzettel\Seite::werte(['name' => 'Praxis Dr. Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Musterstadt']));
$uhr = date('d.m.Y') . ' 08:42:';
file_put_contents("$module/terminzettel/druckprotokoll.txt", "{$uhr}10 Auftrag erhalten: Terminliste, 41872 Bytes\n{$uhr}12 Bon an die Warteschlange „Bondrucker“ übergeben\n{$uhr}12 Zeiten: lesen 0,4 s · zeichnen 0,9 s · drucken 0,2 s\n");

// Homepage: verbunden, zuletzt vor ein paar Minuten übertragen (die Adresse gibt es nicht)
if (!is_file("$module/schluessel/homepage.key")) file_put_contents("$module/schluessel/homepage.key", bin2hex(random_bytes(32)));
putenv("PRAXISHERZ_DATEN=$module/homepage");
require_once $root . '/modules/homepage/src/bootstrap.php';
PraxisherzHomepage\Speicher::$data = "$module/homepage";
PraxisherzHomepage\Homepage::einrichten(new PraxisherzModul('homepage', $_SERVER, "$module/verbindungen", "$module/schluessel"), 'https://www.praxis-beispiel.example.org', bin2hex(random_bytes(32)));
PraxisherzHomepage\Speicher::setzen('stand', (string)json_encode(['zeit' => time() - 420, 'ok' => true, 'meldung' => '', 'anzahl' => 3]));
PraxisherzHomepage\Speicher::setzen('ausstehend', '');

// Telefon: Stimme eingerichtet, Aufnahme an, eigenes Telefon gewählt; Patienten der Beispiele stehen im Verzeichnis
foreach (['piper/venv/bin', 'whisper', 'kienzlefon/ansagen'] as $o) if (!is_dir("$module/telefon/$o")) mkdir("$module/telefon/$o", 0755, true);
file_put_contents("$module/telefon/piper/bereit.json", '{}');
file_put_contents("$module/telefon/whisper/ohne.json", json_encode(['seit' => time()]));
file_put_contents("$module/telefon/kienzlefon/ansagen/begruessung.g722", '');
file_put_contents("$module/telefon/plaetze.json", json_encode(['anna' => '201', 'carla' => '202']));
require_once $root . '/core/php/Verzeichnis.php';
$v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = "$module/patienten";
foreach ([['4714', 'Jonas', 'Beispiel', '14.02.1968', 'male', '0170 7654321', ''], ['815', 'Erika', 'Musterfrau', '12.08.1955', 'female', '0170 7654328', 'erika@example.org'], ['907', 'Paul', 'Probst', '19.09.1961', 'male', '0170 7654325', ''],
    ['812', 'Berta', 'Beispiel', '03.03.1938', 'female', '030 5550177', '']] as [$nr, $vor, $nach, $geb, $g, $tel, $mail]) {
    if ($v::nachPatientennummer($nr)) continue;
    $rid = $v::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'geschlecht' => $g, 'tel' => [$tel], 'tel_art' => [''], 'email' => $mail], 'patient', 'Anna Beispiel');
    $v::versicherungSetzen($rid, 'hzv', 'Anna Beispiel');
    if (str_starts_with($tel, '017')) $v::einwilligungSetzen($rid, 'ja', 'fragebogen', 'Fragebogen', null, 'sms');
}
$erika = $v::nachPatientennummer('4712');      // E-Mail-Anliegen eindeutig zuordnen
$v::speichern((int)$erika['rid'], ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'geschlecht' => 'female', 'tel' => ['030 1234590', '0170 1234567'], 'tel_art' => ['', ''], 'email' => 'erika.musterfrau@example.org'], 'patient', 'Anna Beispiel');
$erik = $v::nachPatientennummer('4713');       // „SMS: Rezept ist fertig“ am Rezept von der Homepage
if ($erik) $v::einwilligungSetzen((int)$erik['rid'], 'ja', 'fragebogen', 'Fragebogen', null, 'sms');

// Aufgaben: Notizen an der Pinnwand der Arbeitsplätze
putenv("PRAXISHERZ_DATEN=$module/tasks");
require_once $root . '/modules/tasks/src/bootstrap.php';
PraxisherzTasks\Speicher::$data = "$module/tasks";
if (PraxisherzTasks\Notizen::anzahl() === 0) {
    $platz = array_column(PraxisherzTasks\Aufgaben::plaetze(), 'id', 'name');
    foreach ([['Empfang', 'Herr Mustermann holt sein Rezept erst am Nachmittag ab.', 'carla', 'Carla Muster', 2], ['Labor', 'Neue Röhrchen liegen im Schrank links oben.', 'ben', 'Ben Beispiel', 20], ['Telefon', 'Labor Beispiel ruft wegen des Befunds zurück.', 'dana', 'Dana Beispiel', 1]] as [$wo, $text, $l, $n, $vor])
        if (isset($platz[$wo])) PraxisherzTasks\Notizen::anlegen((int)$platz[$wo], $text, ['login' => $l, 'name' => $n], time() - $vor * 3600);
}
// … ein Auftrag und eine Nachricht für Carla (Startseite der Basis)
$team = [['login' => 'anna', 'name' => 'Anna Beispiel'], ['login' => 'ben', 'name' => 'Ben Beispiel'], ['login' => 'carla', 'name' => 'Carla Muster']];
if ((int)PraxisherzTasks\Speicher::pdo()->query('SELECT COUNT(*) FROM auftraege')->fetchColumn() === 0) {
    PraxisherzTasks\Auftraege::anlegen(['text' => 'Toner für den Drucker am Empfang bestellen', 'an' => 'p:carla', 'bis' => date('Y-m-d')], $team[1], $team, time() - 5400);
    PraxisherzTasks\Auftraege::anlegen(['text' => 'Teambesprechung heute erst um 13 Uhr', 'an' => 'alle', 'bis' => ''], $team[0], $team, time() - 7200);
}
// … „Kasse zählen“ gehört heute zum Nachmittag und ist deshalb noch offen
PraxisherzTasks\Speicher::pdo()->prepare("DELETE FROM erledigt WHERE periode = ? AND aufgabe IN (SELECT id FROM aufgaben WHERE titel = 'Kasse zählen')")->execute([date('Y-m-d')]);

// QM: Die Beschwerde über den Montag ist auch vom Montag
putenv("PRAXISHERZ_DATEN=$module/qm");
require_once $root . '/modules/qm/src/bootstrap.php';
PraxisherzQm\Speicher::$data = "$module/qm";
PraxisherzQm\Speicher::pdo()->prepare('UPDATE fehlerbuch SET tag = ? WHERE id = 700002')->execute([date('Y-m-d', strtotime('monday this week'))]);

// Personal: kein Dienst an Feiertagen und Schließtagen, das Blockpraktikum liegt nicht im Praxisurlaub
putenv("PRAXISHERZ_DATEN=$module/personal");
require_once $root . '/modules/personal/src/bootstrap.php';
PraxisherzPersonal\Speicher::$data = "$module/personal";
$pdo = PraxisherzPersonal\Speicher::pdo();
$pdo->exec('DELETE FROM dienste WHERE datum IN (SELECT datum FROM praxistage)');
$pdo->prepare('UPDATE lehr_zeiten SET von = ?, bis = ? WHERE von = ?')->execute(array_map(static fn(string $t): string => date('Y-m-d', strtotime("monday this week 12:00 $t")), ['+3 weeks', '+3 weeks +4 days', '+2 weeks']));

// Fragebogen: ein Unterschriftenpad für den QR-Code (sonst meldet es der Pad-Dienst der Signatur)
$ergaenzen("$module/austausch/fragebogen_signatur/pads.json", ['zeit' => time(), 'pads' => ['Pad Anmeldung', 'Pad Sprechzimmer 1']]);

// Kasse: Netzwerkspeicher und SMS (Passwort der verschlüsselten Rechnung)
$ergaenzen("$kasse/verbindungen/kasse.json", ['ablage' => ['ziele' => [['id' => 'steuerbuero', 'name' => 'Praxis-NAS']]], 'nachrichten' => ['ausgang' => "$module/nachrichten", 'sms' => true, 'mail' => true]]);
echo "Vorschau für die Bilder ergänzt\n";
