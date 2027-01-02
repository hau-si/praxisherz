<?php
declare(strict_types=1);
// Standardweg beim Antworten (Praxis → Verzeichnis, Fassung 17): speichern, umstellen, wem gehört eine Nummer oder Adresse (antwortKontakt), welcher Weg ist vorgewählt. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\Verzeichnis;

$env = new Env();
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$form = ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199', 'email_fest' => 'heim@example.org', 'kim' => 'heim@beispiel.kim.telematik'];
$heim = Verzeichnis::speichern(0, $form + ['antwortweg' => 'fax'], 'fest', 'Anna');
$haupt = (int)Verzeichnis::eintrag($heim)['wege']['bid'];
$wb1 = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'telefon' => '030 5550120', 'fax' => '030 5550129'], 'Anna');
$wb2 = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 2', 'telefon' => '030 5550130', 'fax' => '030 5550129', 'kim' => 'wb2@beispiel.kim.telematik'], 'Anna');
$maxF = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'handy' => '0170 1234567'];
$max = Verzeichnis::speichern(0, $maxF + ['antwortweg' => 'sms'], 'patient', 'Anna');

// ---- Speichern ----
check(Verzeichnis::eintrag($heim)['antwortweg'] === 'fax' && Verzeichnis::eintrag($max)['antwortweg'] === 'sms', 'gespeichert');
foreach ([[$max, $maxF, 'patient', 'kim'], [$heim, $form, 'fest', 'sms']] as [$rid, $f, $art, $falsch]) {
    try { Verzeichnis::speichern($rid, $f + ['antwortweg' => $falsch], $art, 'Anna'); check(false, "$falsch bei $art angenommen"); } catch (InvalidArgumentException $e) { check($e->getMessage() === 'Ungültige Auswahl.', $e->getMessage()); }
}
Verzeichnis::speichern($heim, $form, 'fest', 'Anna'); Verzeichnis::speichern($max, $maxF, 'patient', 'Anna');
check(Verzeichnis::eintrag($heim)['antwortweg'] === 'fax' && Verzeichnis::eintrag($max)['antwortweg'] === 'sms', 'Aufrufe ohne das Feld lassen den Weg stehen');
// Formular von vorhin: Was dort nicht geändert wurde, überschreibt nichts Neueres
Verzeichnis::speichern($heim, $form + ['antwortweg' => 'kim'], 'fest', 'Anna');
Verzeichnis::speichern($heim, $form + ['antwortweg' => 'fax', 'vorher_antwortweg' => 'fax'], 'fest', 'Anna');
check(Verzeichnis::eintrag($heim)['antwortweg'] === 'kim', 'älteres Formular ohne Änderung');
Verzeichnis::speichern($max, $maxF + ['antwortweg' => '', 'vorher_antwortweg' => 'sms'], 'patient', 'Anna');
check(Verzeichnis::eintrag($max)['antwortweg'] === '' && str_contains(Verzeichnis::verlauf($max)[0]['text'], 'Weg für Antworten geändert'), 'zurück auf Automatisch, mit Verlauf: ' . json_encode(Verzeichnis::verlauf($max)[0]));
Verzeichnis::speichern($max, $maxF + ['antwortweg' => 'mail'], 'patient', 'Anna');

// ---- Der Weg geht beim Einlesen der Liste aus T2med nicht verloren ----
$liste = "Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n4711;Max;Mustermann;01.04.1940;030 1234599\n";
Verzeichnis::importAblegen($liste); Verzeichnis::importLesen(5);
$erg = Verzeichnis::abgleich(true, 't2med', false, 'Anna');
check($erg['zeilen'] === 1 && Verzeichnis::eintrag($max)['antwortweg'] === 'mail' && in_array('030 1234599', Verzeichnis::eintrag($max)['telefone'], true), 'nach dem Einlesen: ' . json_encode([$erg['zeilen'], Verzeichnis::eintrag($max)['antwortweg'], Verzeichnis::eintrag($max)['telefone']]));

// ---- Datei der Fassung 16: Spalte kommt dazu, alles andere bleibt ----
$alt = new PDO('sqlite:' . Verzeichnis::datei());
$alt->exec('ALTER TABLE patienten DROP COLUMN antwortweg'); $alt->exec('PRAGMA user_version = 16'); $alt = null;
Verzeichnis::zuruecksetzen(); Verzeichnis::$nurLesen = true;
check(!Verzeichnis::bereit(), 'Module lesen eine ältere Datei nicht');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
check(Verzeichnis::eintrag($heim)['antwortweg'] === '' && Verzeichnis::eintrag($heim)['wege']['kim'] === 'heim@beispiel.kim.telematik' && Verzeichnis::bereit(), 'umgestellt, Automatisch');
Verzeichnis::speichern($heim, $form + ['antwortweg' => 'fax'], 'fest', 'Anna');

// ---- Voreinstellung der Praxis für Patienten ----
check(Verzeichnis::antwortVorgabe() === '', 'ab Werk automatisch');
try { Verzeichnis::antwortVorgabeSpeichern('kim'); check(false, 'KIM für Patienten angenommen'); } catch (InvalidArgumentException) {}
Verzeichnis::antwortVorgabeSpeichern('sms');
check(Verzeichnis::antwortVorgabe() === 'sms' && Verzeichnis::eintrag($max)['antwortweg'] === '', 'Voreinstellung ändert nichts am Patienten');

// ---- Arztpraxis mit Fachrichtung und mehreren Ärzten ----
$pf = ['name' => 'Praxis am Markt', 'symbol' => 'arztpraxis', 'telefon' => '030 8880100', 'fach' => 'Kardiologie', 'aerzte' => "Dr. Erika Beispiel, Kardiologie\r\n\r\n Dr. Jörg Müster \nDr. Jörg Müster"];
$px = Verzeichnis::speichern(0, $pf, 'fest', 'Anna');
check(Verzeichnis::eintrag($px)['aerzte'] === "Dr. Erika Beispiel, Kardiologie\nDr. Jörg Müster" && Verzeichnis::eintrag($px)['fach'] === 'Kardiologie', 'Ärzte je Zeile, ohne Doppelte: ' . json_encode(Verzeichnis::eintrag($px)['aerzte']));
foreach (['Müster', 'erika beispiel', 'Kardiologie', 'Arztpraxis', 'Markt Joerg'] as $q) check(array_column(Verzeichnis::suchen($q, 9, 'fest'), 'rid') == [$px], "Suche „{$q}“");
foreach (['müster', 'kardio markt', 'arztpraxis'] as $q) check(array_column(Verzeichnis::festWege($q), 'rid') == [$px], "Empfängersuche „{$q}“");
check(array_column(Verzeichnis::suchen('Altenpflegeheim', 9, 'fest'), 'rid') == [$heim], 'Suche nach der Art, auch nach dem Umstellen');
Verzeichnis::speichern($px, ['name' => 'Praxis am Markt', 'telefon' => '030 8880100'], 'fest', 'Modul');
Verzeichnis::speichern($px, ['fach' => 'Alt', 'vorher_fach' => 'Alt', 'aerzte' => "A\r\nB", 'vorher_aerzte' => "A\r\nB"] + $pf, 'fest', 'Anna');
check(Verzeichnis::eintrag($px)['fach'] === 'Kardiologie' && str_contains(Verzeichnis::eintrag($px)['aerzte'], 'Müster'), 'ohne die Felder und aus einem älteren Formular bleibt alles stehen');
foreach ([implode("\n", array_map(static fn(int $i): string => "Dr. $i", range(1, 31))), str_repeat('x', 121)] as $x) try { Verzeichnis::speichern($px, ['aerzte' => $x] + $pf, 'fest', 'Anna'); check(false, 'zu viel angenommen'); } catch (InvalidArgumentException) {}
check(Verzeichnis::kimSymbol(['art' => 'einrichtung', 'fach' => 'Kardiologie', 'beruf' => 'Arztpraxis']) === 'arztpraxis' && Verzeichnis::kimSymbol(['art' => 'einrichtung', 'fach' => 'Innere Medizin', 'beruf' => 'Krankenhaus']) === 'krankenhaus', 'Art aus dem KIM-Verzeichnis');

// ---- Wem gehört die Nummer oder Adresse? ----
$k = Verzeichnis::antwortKontakt('030 5550120');
check($k === ['rid' => $heim, 'bid' => $wb1, 'name' => 'Seniorenheim Beispiel · Wohnbereich 1', 'antwortweg' => 'fax', 'telefon' => '030 5550120', 'fax' => '030 5550129', 'email' => 'heim@example.org', 'kim' => 'heim@beispiel.kim.telematik'],
    'Bereich mit eigenen Nummern, E-Mail und KIM von der Einrichtung: ' . json_encode($k));
check(Verzeichnis::antwortKontakt('5550130')['kim'] === 'wb2@beispiel.kim.telematik', 'ohne Vorwahl gewählt: Ortsvorwahl; eigene KIM-Adresse geht vor');
check(Verzeichnis::antwortKontakt('+49 30 5550199')['bid'] === $haupt && Verzeichnis::antwortKontakt('HEIM@example.org')['bid'] === $haupt, 'Faxnummer und E-Mail der Einrichtung');
check(Verzeichnis::antwortKontakt('WB2@beispiel.kim.telematik')['bid'] === $wb2 && Verzeichnis::antwortKontakt('heim@beispiel.kim.telematik')['bid'] === $haupt, 'KIM-Adresse, Groß- und Kleinschreibung egal');
check(($g = Verzeichnis::antwortKontakt('030 5550129')) && $g['bid'] === $haupt && $g['name'] === 'Seniorenheim Beispiel' && $g['fax'] === '030 5550199', 'zwei Bereiche teilen sich die Nummer: die Einrichtung');
$nurB = Verzeichnis::speichern(0, ['name' => 'Haus am See', 'telefon' => '030 7770100'], 'fest', 'Anna');
foreach (['Station 1' => '030 7770110', 'Station 2' => '030 7770120'] as $n => $tel) Verzeichnis::bereichSpeichern($nurB, 0, ['name' => $n, 'telefon' => $tel, 'fax' => '030 7770199'], 'Anna');
$pdo = new PDO('sqlite:' . Verzeichnis::datei()); $pdo->exec("UPDATE bereiche SET telefon = '' WHERE rid = $nurB AND pos = 0"); $pdo = null;
check(($g = Verzeichnis::antwortKontakt('030 7770199')) && $g['name'] === 'Haus am See' && $g['bid'] === 0 && $g['telefon'] === '' && $g['fax'] === '030 7770199', 'Einrichtung ohne eigene Wege: nur das Gemeinsame, kein geratener Bereich: ' . json_encode($g));
$zwei = Verzeichnis::speichern(0, ['name' => 'Pflegedienst Muster', 'telefon' => '030 5550100'], 'fest', 'Anna');
check(Verzeichnis::antwortKontakt('030 5550100') === null, 'Nummer zweier Einrichtungen: niemand rät');
foreach (['', '   ', '0170 1234567', 'niemand@example.org', 'kein Kontakt', '@'] as $x) check(Verzeichnis::antwortKontakt($x) === null, "unbekannt: „{$x}“");

// ---- Modulhilfe ----
putenv('PRAXISHERZ_PATIENTEN_ORDNER=' . Verzeichnis::$ordner);
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
check(\PraxisherzPatienten::antwortWeg(['kim', 'fax', 'telefon'], 'fax') === 'fax' && \PraxisherzPatienten::antwortWeg(['kim', 'fax'], '') === 'kim'
    && \PraxisherzPatienten::antwortWeg(['fax'], 'kim') === 'fax' && \PraxisherzPatienten::antwortWeg([], 'kim') === '', 'vorgewählt: Wunsch, wenn er geht, sonst die Wahl des Moduls');
check(\PraxisherzPatienten::antwortVorgabe() === 'sms', 'Modulhilfe kennt die Voreinstellung');
check((\PraxisherzPatienten::antwortKontakt('030 5550120')['bid'] ?? 0) === $wb1 && \PraxisherzPatienten::antwortKontakt(' ') === null, 'Modulhilfe findet den Kontakt');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();

// ---- Seite ----
[$cid] = $env->user('carla');
$env->users->setRoles($cid, ['MFA']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$p = $b->get("/verwaltung/patienten?art=fest&id=$heim")->body;
check(substr_count($p, 'name="antwortweg"') === 5 && str_contains($p, 'name="antwortweg" value="fax" checked') && str_contains($p, 'name="vorher_antwortweg" value="fax"') && str_contains($p, 'data-weg-felder="'), 'fester Eintrag: alle Wege, gewählter markiert');
$p = $b->get("/verwaltung/patienten?id=$max")->body;
check(substr_count($p, 'name="antwortweg"') === 4 && !str_contains($p, 'name="antwortweg" value="kim"') && preg_match('/name="antwortweg" value="sms" form="vz-haupt"/', $p) === 1, 'Patient: ohne KIM und Fax, im Formular der Stammdaten');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'speichern', 'art' => 'fest', 'rid' => (string)$heim] + $form + ['antwortweg' => 'telefon', 'vorher_antwortweg' => 'fax']);
check($r->status === 303 && Verzeichnis::eintrag($heim)['antwortweg'] === 'telefon', 'über die Seite gespeichert');
echo "antwortweg ok\n";
