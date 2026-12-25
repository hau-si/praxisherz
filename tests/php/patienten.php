<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Praxis → Verzeichnis: zentrales Verzeichnis der Basis (Telefonbuch, Kontakt, Wünsche, Einwilligung), Liste aus T2med (CSV), Meldungen der Module,
// Seite mit Recht „core:patienten“ (MFA). Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Groups, Verzeichnis};

function wirft(callable $f, string $msg, string $teil): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; }
    check(false, "$msg: keine Ausnahme");
}
$dir = tmpdir();
Verzeichnis::$ordner = $dir . '/patienten';
Verzeichnis::$meldungen = $dir . '/spool';
mkdir(Verzeichnis::$meldungen, 0770);
$dir = Verzeichnis::$ordner;
check(Verzeichnis::stand()['anzahl'] === 0 && Verzeichnis::patientWahl('mustermann') === [], 'ohne Datei: leer, kein Fehler');
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
check(Verzeichnis::einstellungen()['ortsvorwahl'] === '030' && (fileperms(Verzeichnis::datei()) & 0777) === 0640 && (fileperms($dir) & 0777) === 0750, 'Datei 0640, Ordner 0750');
wirft(fn() => Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '30']), 'Vorwahl ohne 0', 'Ortsvorwahl');

// ---- Datei des früheren Telefonbuchs (Fassung 1/2 aus dem Modul Telefon) bekommt die neuen Spalten, Inhalt bleibt ----------------
unlink(Verzeichnis::datei());
Verzeichnis::zuruecksetzen();
$alt = new PDO('sqlite:' . Verzeichnis::datei());
$alt->exec("PRAGMA journal_mode=WAL; CREATE TABLE patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL);
    CREATE TABLE telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL); CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL);
    INSERT INTO patienten VALUES (1, 'fhir-1', '4711', 'Max', 'Mustermann', '1970-01-01', 'max mustermann'), (2, 'fhir-2', '4799', 'Paul', 'Probe', '1955-11-30', 'paul probe');
    INSERT INTO telefone VALUES (1, '030 1234580', '49301234580'), (2, '030 1234582', '49301234582'); INSERT INTO meta VALUES ('anzahl', '2'), ('stand', '1'), ('ortsvorwahl', '030');");
$alt = null;
$st = Verzeichnis::stand();
check($st['anzahl'] === 2 && $st['patienten'] === 2 && $st['fest'] === 0, 'altes Verzeichnis gelesen: ' . json_encode($st));
check(Verzeichnis::nachNummer('030 1234580')['nachname'] === 'Mustermann' && Verzeichnis::eintrag(1)['quelle'] === 't2med' && Verzeichnis::eintrag(1)['einw'] === '', 'alte Einträge gelten als aus T2med, neue Spalten leer');
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
check(strtolower((string)(new PDO('sqlite:' . Verzeichnis::datei()))->query('PRAGMA journal_mode')->fetchColumn()) === 'delete', 'kein WAL (Module öffnen die Datei nur lesend)');

// ---- Feste Nummern ----------------------------------------------------------------------------------------------------
wirft(fn() => Verzeichnis::speichern(0, ['name' => '', 'tel' => ['030 1234590']], 'fest'), 'ohne Namen', 'Namen');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'tel' => ['']], 'fest'), 'ohne Nummer', 'mindestens eine');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'tel' => ['abc']], 'fest'), 'Buchstaben', 'nur Ziffern');
$apo = Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'notiz' => 'Botendienst bis 17 Uhr', 'tel' => ['030 1234590', '030 1234591', ''], 'tel_art' => ['Telefon', 'Fax', '']], 'fest');
$lab = Verzeichnis::speichern(0, ['name' => 'Labor Beispiel', 'gruppe' => 'Labor', 'tel' => ['1234593']], 'fest');
$e = Verzeichnis::eintrag($apo);
check($e['art'] === 'fest' && $e['nachname'] === 'Apotheke am Markt' && $e['gruppe'] === 'Apotheke' && $e['nummern'] === [['original' => '030 1234590', 'art' => ''], ['original' => '030 1234591', 'art' => 'Fax']]
    && $e['wege']['telefon'] === '030 1234590' && $e['wege']['fax'] === '030 1234591' && $e['bereiche'] === [], 'feste Nummer gespeichert: ' . json_encode($e));
check(Verzeichnis::gruppen() === ['Apotheke' => 1, 'Labor' => 1] && count(Verzeichnis::liste('fest')) === 2 && count(Verzeichnis::liste('fest', '', 'Labor')) === 1, 'Gruppen und Liste');
check(Verzeichnis::name(Verzeichnis::nachNummer('+49 30 1234590')) === 'Apotheke am Markt', 'Anrufer: feste Nummer erkannt');
check(Verzeichnis::name(Verzeichnis::nachNummer('030 1234593')) === 'Labor Beispiel', 'Nummer ohne Vorwahl mit der Ortsvorwahl');
check(array_column(Verzeichnis::suchen('mar apo'), 'nachname') === ['Apotheke am Markt'], 'Namensteile in beliebiger Reihenfolge');
check(array_column(Verzeichnis::suchen('apotheke'), 'nachname') === ['Apotheke am Markt'] && Verzeichnis::suchen('apotheke', 30, 'patient') === [], 'Suche findet feste Nummern, nach Art getrennt');
Verzeichnis::speichern($apo, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'tel' => ['030 1234590']], 'fest');
check(count(Verzeichnis::eintrag($apo)['nummern']) === 1 && Verzeichnis::nachNummer('030 1234591') === null, 'feste Nummer geändert');
wirft(fn() => Verzeichnis::speichern($apo, ['nachname' => 'X'], 'patient'), 'Art passt nicht', 'gibt es nicht');

// ---- CSV aus T2med ----------------------------------------------------------------------------------------------------
$kopf = 'Patientennummer;Anrede;Titel;Namensvorsatz;Namenszusatz;Vorname;Nachname;Geburtsdatum;Geburtsort;Geschlecht;Verstorben;Sterbedatum;"E-Mail";"Telefon (Privat)";"Telefon (Mobil)";"Telefon (Arbeit)";"Telefon (Sonstiges)";Hausarzt';
$zeile = fn(string $nr, string $vor, string $nach, string $geb, string $privat = '', string $mobil = '', string $arbeit = '', string $tot = '', string $vorsatz = '', string $mail = 'test@example.org') =>
    "$nr;;;$vorsatz;;$vor;\"$nach\";\"$geb\";;;;$tot;\"$mail\";\"$privat\";\"$mobil\";\"$arbeit\";;";
$csv = fn(array $z) => "\xEF\xBB\xBF" . $kopf . "\n" . implode("\n", $z) . "\n";
wirft(fn() => Verzeichnis::csvLesen("Name;Telefon\nA;1\n"), 'fremde Datei', 'Patientennummer');
wirft(fn() => Verzeichnis::csvLesen("PK\x03\x04xx"), 'Excel-Datei', 'CSV');
wirft(fn() => Verzeichnis::csvLesen("Patientennummer;Vorname;Nachname\n1;A;B\n"), 'ohne Telefonspalten', 'Telefonnummern');
$l = Verzeichnis::csvLesen($csv([$zeile('4711', 'Max', 'Mustermann', '01.01.1970', '030 1234580', '0170 1234567'), $zeile('4712', 'Erika', 'Musterfrau; geb. "Beispiel"', '03.09.1978', '', '2345678901'),
    $zeile('4713', 'Tom', 'Tot', '01.01.1930', '030 1', '', '', '01.02.2026'), $zeile('', 'Ohne', 'Nummer', ''), $zeile('4714', 'Anna', 'Berg', '21.01.1990', '', '', '', '', 'von')]));
check(array_keys($l['zeilen']) === [4711, 4712, 4714] && $l['verstorben'] === 1 && $l['ohne_nummer'] === 1, 'CSV gelesen: ' . json_encode(array_keys($l['zeilen'])));
check($l['zeilen'][4711]['geburt'] === '1970-01-01' && $l['zeilen'][4711]['nummern'] === [['original' => '030 1234580', 'art' => 'Privat'], ['original' => '0170 1234567', 'art' => 'Mobil']], 'Felder und Nummern mit Art');
check($l['zeilen'][4712]['nachname'] === 'Musterfrau; geb. "Beispiel"' || str_contains($l['zeilen'][4712]['nachname'], 'Musterfrau'), 'Anführungszeichen');
check($l['zeilen'][4712]['nummern'][0]['original'] === '2345678901', 'Nummer bleibt, wie sie in T2med steht (keine 0 ergänzt)');
check($l['zeilen'][4714]['nachname'] === 'von Berg', 'Namensvorsatz');
check($l['zeilen'][4711]['email'] === 'test@example.org', 'E-Mail-Adresse gelesen');
$l2 = Verzeichnis::csvLesen($csv([$zeile('4715', 'Ida', 'Ohne', '01.01.1980', '030 1234589', '', '', '', '', 'keine-adresse'), $zeile('4716', 'Ben', 'Gross', '01.01.1981', '030 1234588', '', '', '', '', 'Ben.Gross@Example.org')]));
check($l2['zeilen'][4715]['email'] === '' && $l2['zeilen'][4716]['email'] === 'ben.gross@example.org', 'ungültige E-Mail fällt weg, gültige klein geschrieben');
$l3 = Verzeichnis::csvLesen("Patientennummer;Vorname;Nachname;E-Mail-Adresse;Telefon (Privat)\n4717;Lea;Probe;lea@example.org;030 1234587\n");
check($l3['zeilen'][4717]['email'] === 'lea@example.org', 'Spalte „E-Mail-Adresse“');
$win = mb_convert_encoding($kopf . "\n" . $zeile('4720', 'Jürgen', 'Groß', '02.02.1960', '030 1234599') . "\n", 'Windows-1252', 'UTF-8');
check(Verzeichnis::csvLesen($win)['zeilen'][4720]['vorname'] === 'Jürgen', 'Windows-Zeichensatz (aus Excel gespeichert)');

// ---- Erstes Einlesen: alte Einträge werden abgeglichen, neue ergänzt, fehlende bleiben --------------------------------
wirft(fn() => Verzeichnis::abgleich(), 'ohne Datei', 'keine Liste');
$erste = $csv([$zeile('4711', 'Max', 'Mustermann', '01.01.1970', '030 1234580', '0170 1234567'), $zeile('4712', 'Erika', 'Musterfrau', '03.09.1978', '', '2345678901'), $zeile('4714', 'Anna', 'Berg', '21.01.1990')]);
check(Verzeichnis::importAblegen($erste) === 3 && Verzeichnis::importOffen() && (fileperms("$dir/import.json") & 0777) === 0600 && !is_file("$dir/import.csv"), 'Liste gelesen, Datei gelöscht, Stand 0600');
$v = Verzeichnis::abgleich();
check([$v['neu'], $v['gleich'], $v['geaendert'], $v['abweichend'], $v['fehlen'], $v['ohne_telefon'], $v['unklar']] === [2, 0, 1, 0, 1, 1, 1], 'Vorschau: ' . json_encode($v));
check($v['fehlende'][0]['nachname'] === 'Probe' && Verzeichnis::stand()['patienten'] === 2, 'Vorschau ändert nichts');
$v = Verzeichnis::abgleich(true);
check(Verzeichnis::stand()['patienten'] === 4 && Verzeichnis::stand()['fest'] === 2 && !Verzeichnis::importOffen() && Verzeichnis::stand()['zeit'] > 1, 'eingelesen, feste Nummern unberührt, Datei gelöscht');
check(Verzeichnis::nachNummer('0170 1234567')['nummer'] === '4711' && Verzeichnis::eintrag(1)['id'] === 'fhir-1', 'bestehender Eintrag ergänzt, nicht doppelt');
check(Verzeichnis::nachNummer('030 1234582')['nachname'] === 'Probe', 'fehlender Patient bleibt');
check(Verzeichnis::suchen('berg')[0]['email'] === 'test@example.org' && Verzeichnis::eintrag((int)Verzeichnis::nachNummer('0170 1234567')['rid'])['email'] === 'test@example.org', 'E-Mail-Adresse im Telefonbuch gespeichert');

// ---- Von Hand ändern, erneut einlesen ---------------------------------------------------------------------------------
$max = (int)Verzeichnis::nachNummer('0170 1234567')['rid'];
Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'tel' => ['030 1234580', '0170 1234567', '0171 1234500'], 'tel_art' => ['Privat', 'Mobil', 'Tochter']], 'patient');
$e = Verzeichnis::eintrag($max);
check((int)$e['hand'] === 1 && $e['nummer'] === '4711' && count($e['nummern']) === 3, 'von Hand geändert, Patientennummer aus T2med bleibt');
wirft(fn() => Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1.13.1970'], 'patient'), 'falsches Datum', 'TT.MM.JJJJ');
wirft(fn() => Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'email' => 'kein@'], 'patient'), 'falsche E-Mail', 'E-Mail');
$neu = Verzeichnis::speichern(0, ['vorname' => 'Nora', 'nachname' => 'Neu', 'geburt' => '02.02.2001', 'nummer' => '', 'email' => 'nora@example.org', 'tel' => ['0172 1234571']], 'patient');
check(Verzeichnis::eintrag($neu)['email'] === 'nora@example.org', 'E-Mail von Hand eingetragen');
check(array_column(Verzeichnis::nachEmail(' Nora@Example.org '), 'nachname') === ['Neu'] && Verzeichnis::nachEmail('niemand@example.org') === [] && Verzeichnis::nachEmail('kein@') === [], 'Patient über die E-Mail-Adresse gefunden (für E-Mail-Anliegen)');
wirft(fn() => Verzeichnis::speichern(0, ['vorname' => 'Doppelt', 'nachname' => 'Nummer', 'nummer' => '4712'], 'patient'), 'Patientennummer doppelt', 'gibt es schon');
// T2med unverändert: keine Rückfrage, eigene Nummer bleibt
Verzeichnis::importAblegen($erste);
$v = Verzeichnis::abgleich(true);
check([$v['neu'], $v['gleich'], $v['geaendert'], $v['abweichend']] === [0, 3, 0, 0] && count(Verzeichnis::eintrag($max)['nummern']) === 3, 'gleiche Liste noch einmal: nichts zu fragen: ' . json_encode($v));
check(Verzeichnis::eintrag($neu) !== null && Verzeichnis::eintrag($neu)['quelle'] === 'hand', 'von Hand angelegter Patient bleibt');
// Patientenwahl der anderen Module: nur Patienten, nur Nummer/Namen/Geburtsdatum, alle Wörter müssen passen
$w = Verzeichnis::patientWahl('mustermann');
check(count($w) === 1 && $w[0]['nachname'] === 'Mustermann' && array_keys($w[0]) === ['rid', 'nummer', 'vorname', 'nachname', 'geburt', 'geschlecht'], 'Patientenwahl nach Name ohne Telefonnummern: ' . json_encode($w));
$w = Verzeichnis::patientWahl('Neu 02.02.2001');
check(count($w) === 1 && $w[0]['vorname'] === 'Nora' && $w[0]['geburt'] === '2001-02-02', 'Patientenwahl nach Name und Geburtsdatum');
check(Verzeichnis::patientWahl('Neu 03.02.2001') === [] && Verzeichnis::patientWahl('Apotheke') === [] && Verzeichnis::patientWahl('x') === [], 'Patientenwahl: falsches Datum, feste Nummern und zu kurze Wörter finden nichts');
$nr = (string)Verzeichnis::eintrag($max)['nummer'];
check($nr !== '' && count(Verzeichnis::patientWahl($nr)) === 1 && count(Verzeichnis::patientWahl('0' . $nr)) === 1, 'Patientenwahl nach Patientennummer, auch mit führender Null');
$np = Verzeichnis::nachPatientennummer('00' . $nr);
check($np !== null && $np['nachname'] === 'Mustermann' && count($np['telefone']) === 3 && Verzeichnis::nachPatientennummer('99999') === null && Verzeichnis::nachPatientennummer('1a') === null,
    'SMS-Seite: Patient mit Telefonnummern nach Patientennummer');
// T2med ändert denselben Patienten: abweichend
$zweite = $csv([$zeile('4711', 'Max', 'Mustermann', '01.01.1970', '030 1234580', '0170 1234570'), $zeile('4712', 'Erika', 'Musterfrau-Beispiel', '03.09.1978', '', '2345678901'), $zeile('4714', 'Anna', 'Berg', '21.01.1990')]);
Verzeichnis::importAblegen($zweite);
$v = Verzeichnis::abgleich();
check([$v['geaendert'], $v['abweichend'], $v['gleich']] === [1, 1, 1] && $v['beispiele'][0]['hier']['telefone'][2] === '0171 1234500' && $v['beispiele'][0]['t2med']['telefone'][1] === '0170 1234570', 'abweichend erkannt: ' . json_encode($v));
wirft(fn() => Verzeichnis::abgleich(true, 'irgendwas'), 'unbekannte Wahl', 'Bitte wählen');
// verwerfen: eigene Fassung bleibt, T2med-Änderung der anderen kommt trotzdem; danach keine erneute Rückfrage
Verzeichnis::abgleich(true, 'hand');
check(array_column(Verzeichnis::eintrag($max)['nummern'], 'original') === ['030 1234580', '0170 1234567', '0171 1234500'] && Verzeichnis::nachNummer('2345678901') === null, 'verwerfen: eigene Nummern bleiben');
check(Verzeichnis::suchen('musterfrau-beispiel')[0]['nummer'] === '4712', 'nicht von Hand geänderte Einträge folgen T2med');
Verzeichnis::importAblegen($zweite);
check(Verzeichnis::abgleich()['abweichend'] === 0, 'dieselbe Fassung aus T2med wird nicht noch einmal gefragt');
// zusammenführen
$dritte = $csv([$zeile('4711', 'Maximilian', 'Mustermann', '01.01.1970', '030 1234580', '0170 1234571'), $zeile('4712', 'Erika', 'Musterfrau-Beispiel', '03.09.1978', '', '2345678901')]);
Verzeichnis::importAblegen($dritte);
$v = Verzeichnis::abgleich(true, 'beide');
$e = Verzeichnis::eintrag($max);
check($e['vorname'] === 'Maximilian' && array_column($e['nummern'], 'original') === ['030 1234580', '0170 1234571', '0170 1234567', '0171 1234500'] && (int)$e['hand'] === 1 && $e['email'] === 'test@example.org', 'zusammenführen: Name und E-Mail aus T2med, Nummern beider Seiten: ' . json_encode($e));
check($v['fehlen'] === 2 && Verzeichnis::suchen('berg') !== [], 'fehlende bleiben ohne Haken');
// übernehmen + Fehlende entfernen
$vierte = $csv([$zeile('4711', 'Max', 'Mustermann', '01.01.1970', '030 1234580'), $zeile('4712', 'Erika', 'Musterfrau-Beispiel', '03.09.1978', '', '2345678901')]);
Verzeichnis::importAblegen($vierte);
$v = Verzeichnis::abgleich(true, 't2med', true);
$e = Verzeichnis::eintrag($max);
check($v['abweichend'] === 1 && array_column($e['nummern'], 'original') === ['030 1234580'] && (int)$e['hand'] === 0, 'übernehmen: T2med gilt');
check(Verzeichnis::suchen('berg') === [] && Verzeichnis::suchen('probe') === [] && Verzeichnis::eintrag($neu) !== null && Verzeichnis::stand()['fest'] === 2, 'Fehlende entfernt; Handeinträge und feste Nummern bleiben');
// Frist
Verzeichnis::importAblegen($vierte);
check(!Verzeichnis::importOffen(time() + Verzeichnis::IMPORT_FRIST + 5) && !is_file("$dir/import.json"), 'liegengebliebene Liste wird gelöscht');
// ---- Hochladen in Teilen ----------------------------------------------------------------------------------------------
wirft(fn() => Verzeichnis::importTeil('', 0, 0), 'leere Datei', 'leer');
wirft(fn() => Verzeichnis::importTeil('x', 0, Verzeichnis::IMPORT_MAX + 1), 'zu groß', 'zu groß');
wirft(fn() => Verzeichnis::importTeil("PK\x03\x04xx", 0, 6), 'Excel-Datei wird beim ersten Teil erkannt', 'CSV');
wirft(fn() => Verzeichnis::importTeil("Name;Telefon\nA;1\n", 0, 500), 'fremde Datei wird beim ersten Teil erkannt', 'Patientennummer');
wirft(fn() => Verzeichnis::importLesen(), 'Lesen ohne Liste', 'keine Liste');
$halb = intdiv(strlen($vierte), 2);
$r = Verzeichnis::importTeil(substr($vierte, 0, $halb), 0, strlen($vierte));
check($r === ['phase' => 'hochladen', 'da' => $halb] && !Verzeichnis::importOffen(), 'erster Teil angenommen, noch nichts zu entscheiden');
wirft(fn() => Verzeichnis::importLesen(), 'Lesen vor dem letzten Teil', 'keine Liste');
wirft(fn() => Verzeichnis::importTeil(substr($vierte, $halb), $halb + 1, strlen($vierte)), 'Teil an falscher Stelle', 'durcheinander');
$r = Verzeichnis::importTeil(substr($vierte, $halb), $halb, strlen($vierte));
check($r['phase'] === 'lesen' && (fileperms("$dir/import.csv") & 0777) === 0600, 'letzter Teil: Datei vollständig (0600)');
check(Verzeichnis::importLesen()['phase'] === 'vergleich' && !is_file("$dir/import.csv") && !Verzeichnis::importOffen(), 'gelesen: Datei gelöscht, Vergleich steht noch aus');
check(Verzeichnis::importLesen()['phase'] === 'bereit' && Verzeichnis::importOffen() && Verzeichnis::abgleich()['zeilen'] === 2, 'Vergleich gerechnet');
// Der vorgerechnete Vergleich gilt nur, bis sich am Telefonbuch etwas ändert.
check(Verzeichnis::abgleich()['abweichend'] === 0, 'Vergleich: nichts abweichend');
Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'tel' => ['030 1234580', '0171 1234500']], 'patient');
Verzeichnis::importAbbrechen();
$fuenfte = $csv([$zeile('4711', 'Max', 'Mustermann', '01.01.1970', '030 1234581')]);
Verzeichnis::importAblegen($fuenfte);
check(Verzeichnis::abgleich()['abweichend'] === 1, 'abweichend');
Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'email' => 'test@example.org', 'tel' => ['030 1234581']], 'patient');
check(Verzeichnis::abgleich()['abweichend'] === 0 && Verzeichnis::abgleich()['gleich'] === 1, 'nach einer Änderung von Hand wird neu verglichen');
Verzeichnis::importAbbrechen();
check(!Verzeichnis::importOffen() && !is_file("$dir/import.json"), 'abgebrochen');

// ---- Große Liste: 80 000 erfundene Patienten im Spaltenformat der T2med-Patientensuche --------------------------------
$gross = static function (int $n, int $geaendert = 0): string {
    $vor = ['Max', 'Erika', 'Jürgen', 'Anna', 'Paul', 'Carla', 'Björn', 'Zoë'];
    $nach = ['Mustermann', 'Musterfrau', 'Beispiel', 'Probe', 'Groß', 'Müller-Beispiel', 'Test'];
    $o = "\xEF\xBB\xBF" . 'Patientennummer;Anrede;Titel;Namensvorsatz;Namenszusatz;Vorname;Nachname;Geburtsdatum;Geburtsort;Geschlecht;Staatsangehörigkeit;Geburtsname;Verstorben;Sterbedatum;Straße;Hausnummer;Zusatz;PLZ;Ort;Ländercode;Hinweis;'
        . 'Postfach;Postfach-PLZ;Postfach-Ort;Postfach-Ländercode;"E-Mail";"Bevorzugter Benachrichtigungsweg";"Benachrichtigung erlaubt";"Telefon (Privat)";"Telefon (Mobil)";"Telefon (Arbeit)";"Telefon (Sonstiges)";Hausarzt;Chroniker' . "\r\n";
    for ($i = 1; $i <= $n; $i++) {
        $o .= sprintf("%d;Herr;;%s;;%s;\"%s\";\"%02d.%02d.%04d\";\"Musterstadt\";M;D;;%s;;\"Beispielweg\";\"%d\";;\"12345\";\"Musterstadt\";D;\"Hinweis; mit \"\"Zeichen\"\" und\nZeilenumbruch\";;;;;\"patient%d@example.org\";;Ja;\"%s\";\"%s\";;;\"Dr. med. Erika Beispiel\";Nein\r\n",
            $i, $i % 50 === 0 ? 'von' : '', $vor[$i % 8], $nach[$i % 7], $i % 28 + 1, $i % 12 + 1, 1930 + $i % 90, $i % 400 === 0 ? 'Ja' : 'Nein', $i % 200, $i,
            $i % 3 === 0 ? sprintf('030 %07d', 1000000 + $i) : '', $i % 7 === 0 ? '' : sprintf('0170 %07d', $i + ($i <= $geaendert ? 5000000 : 0)));
    }
    return $o;
};
$hoch = static function (string $bytes): array {
    $schritte = 0;
    for ($von = 0, $g = strlen($bytes); $von < $g; $von += Verzeichnis::TEIL_MAX) Verzeichnis::importTeil(substr($bytes, $von, Verzeichnis::TEIL_MAX), $von, $g);
    do { $r = Verzeichnis::importLesen(0.3); $schritte++; check($schritte < 2000, 'Lesen kommt nicht voran'); } while ($r['phase'] !== 'bereit');
    return $r + ['schritte' => $schritte];
};
Verzeichnis::loeschen();
$liste = $gross(80000);
check(strlen($liste) > 8_000_000, 'Liste größer als eine einzelne Anfrage an ein Modul (8 MB)');
$start = microtime(true);
$r = $hoch($liste);
unset($liste);
check($r['patienten'] === 79800 && $r['schritte'] >= 3, 'große Liste in mehreren Schritten gelesen: ' . json_encode($r));
$v = Verzeichnis::abgleich();
check([$v['zeilen'], $v['neu'], $v['gleich'], $v['verstorben'], $v['fehlen']] === [79800, 79800, 0, 200, 0], 'große Liste: Vorschau ' . json_encode(array_diff_key($v, ['beispiele' => 1, 'fehlende' => 1])));
Verzeichnis::abgleich(true);
check(Verzeichnis::stand()['patienten'] === 79800 && Verzeichnis::stand()['fest'] === 2, 'große Liste eingelesen, feste Nummern bleiben');
check(Verzeichnis::nachNummer('0170 0000010')['nummer'] === '10' && Verzeichnis::nachNummer('030 1079998')['nummer'] === '79998' && Verzeichnis::eintrag((int)Verzeichnis::nachNummer('0170 0000050')['rid'])['nachname'] === 'von Musterfrau', 'Anrufer aus der großen Liste');
// Zweite Fassung: 3000 Patienten mit neuer Mobilnummer, die letzten 500 fehlen.
$r = $hoch($gross(79500, 3000));
$v = Verzeichnis::abgleich(true, 't2med', true);
check($v['neu'] === 0 && $v['geaendert'] === 2566 && $v['gleich'] === 79500 - 198 - 2566 && $v['fehlen'] === 498, 'große Liste erneut: ' . json_encode(array_diff_key($v, ['beispiele' => 1, 'fehlende' => 1])));
check(Verzeichnis::stand()['patienten'] === 79302 && Verzeichnis::nachNummer('0170 5000010')['nummer'] === '10' && Verzeichnis::nachNummer('0170 0000010') === null && Verzeichnis::nachNummer('0170 0079999') === null, 'Änderungen übernommen, Fehlende entfernt');
// Bestand ohne Geschlecht (vor Fassung 9 eingelesen): dieselbe große Liste ergänzt es bei allen, ohne dass sich sonst etwas ändert
(new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET geschlecht = ''"); Verzeichnis::zuruecksetzen();
$r = $hoch($gross(79500, 3000));
$g0 = microtime(true);
$v = Verzeichnis::abgleich(true);
$ohne = (int)(new PDO('sqlite:' . Verzeichnis::datei()))->query("SELECT COUNT(*) FROM patienten WHERE art = 'patient' AND geschlecht <> 'male'")->fetchColumn();
check($v['gleich'] === 79302 && $v['geaendert'] === 0 && $v['abweichend'] === 0 && $v['mit_geschlecht'] === 79302 && $ohne === 0, 'große Liste: Geschlecht bei allen still ergänzt: ' . json_encode([$ohne, array_diff_key($v, ['beispiele' => 1, 'fehlende' => 1])]));
check(microtime(true) - $g0 < 15, sprintf('Ergänzen dauert zu lange: %.1f s', microtime(true) - $g0));
$dauer = microtime(true) - $start;
check($dauer < 100, sprintf('große Liste dauert zu lange: %.1f s', $dauer));
check(memory_get_peak_usage(true) < 200 * 1048576, 'Speicher: ' . intdiv(memory_get_peak_usage(true), 1048576) . ' MB');

// Löschen
Verzeichnis::entfernen($lab);
check(Verzeichnis::eintrag($lab) === null && Verzeichnis::nachNummer('030 1234593') === null, 'Eintrag gelöscht');
Verzeichnis::loeschen();
check(Verzeichnis::stand()['patienten'] === 0 && Verzeichnis::stand()['fest'] === 1, '„Patienten löschen“ lässt feste Nummern stehen');

// ---- Kontakt, Wünsche, Patientennummer aus T2med -----------------------------------------------------------------------------
$t2 = Verzeichnis::speichern(0, ['vorname' => 'Lena', 'nachname' => 'Beispiel', 'geburt' => '04.05.1966', 'nummer' => '5001', 'tel' => ['030 1234570']], 'patient', 'Carla');
Verzeichnis::importAblegen($csv([$zeile('5001', 'Lena', 'Beispiel', '04.05.1966', '030 1234570', '0170 7654321')]));
Verzeichnis::abgleich(true, 't2med');
$e = Verzeichnis::eintrag($t2);
check($e['quelle'] === 't2med' && Verzeichnis::handyVon($e) === '+491707654321', 'Handy aus den Telefonnummern erkannt: ' . Verzeichnis::handyVon($e));
wirft(fn() => Verzeichnis::speichern($t2, ['vorname' => 'Lena', 'nachname' => 'Beispiel', 'nummer' => '5002'], 'patient'), 'Nummer aus T2med ohne Bestätigung', 'Warnung bestätigen');
wirft(fn() => Verzeichnis::speichern($t2, ['vorname' => 'Lena', 'nachname' => 'Beispiel', 'handy' => '030 1234570'], 'patient'), 'Festnetz als Handy', 'keine Handynummer');
wirft(fn() => Verzeichnis::speichern($t2, ['vorname' => 'Lena', 'nachname' => 'Beispiel', 'rechnung' => 'fax'], 'patient'), 'unbekannter Wunsch', 'Ungültig');
Verzeichnis::speichern($t2, ['vorname' => 'Lena', 'nachname' => 'Beispiel', 'geburt' => '04.05.1966', 'nummer' => '5002', 'nummer_aendern' => '1', 'handy' => '0170 7654321', 'rechnung' => 'mail', 'dokumente' => 'mail', 'passwort' => 'sms',
    'tel' => ['030 1234570']], 'patient', 'Carla');
$e = Verzeichnis::eintrag($t2);
check($e['nummer'] === '5002' && $e['handy'] === '+491707654321' && $e['rechnung'] === 'mail' && $e['dokumente'] === 'mail' && $e['passwort'] === 'sms', 'Nummer nach Bestätigung, Handy, Wünsche: ' . json_encode($e));
check(Verzeichnis::herkunft($e)['handy'][0] === 'hand' && Verzeichnis::herkunft($e)['wunsch'][0] === 'hand', 'Herkunft von Hand');
$vl = Verzeichnis::verlauf($t2);
check(count($vl) >= 1 && $vl[0]['wer'] === 'Carla' && str_contains($vl[0]['text'], 'Patientennummer') && !str_contains(json_encode($vl), '7654321') && !str_contains(json_encode($vl), '5002'), 'Verlauf ohne Werte: ' . json_encode($vl));
check(count(Verzeichnis::liste('patient', '', '', 200, 'wunsch')) === 1 && Verzeichnis::zahlen()['wunsch'] === 1, 'Filter E-Mail-Wunsch');

// ---- Einwilligung -------------------------------------------------------------------------------------------------------------
check(!Verzeichnis::ohneRueckfrage($e), 'ohne Einwilligung nur mit Rückfrage');
Verzeichnis::einwilligungSetzen($t2, 'ja', 'muendlich', 'Carla');
$e = Verzeichnis::eintrag($t2);
check($e['einw'] === 'ja' && $e['einw_quelle'] === 'muendlich' && $e['einw_wer'] === 'Carla' && !Verzeichnis::ohneRueckfrage($e), 'mündlich: vermerkt, aber weiter mit Rückfrage');
wirft(fn() => Verzeichnis::einwilligungSetzen($t2, 'vielleicht', 'hand', 'Carla'), 'falscher Stand', 'Ungültig');

// ---- Meldungen der Module (Besitzer der Datei = Modul) --------------------------------------------------------------------------
$m = fn(array $x) => ['format' => 1, 'patient' => ['nummer' => '', 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'geburtsdatum' => '1966-05-04']] + $x;
check(Verzeichnis::melden($m(['einwilligung' => 'geschickt']), 'fragebogen') === 'gleich' && Verzeichnis::eintrag($t2)['einw_quelle'] === 'muendlich', '„geschickt“ lässt eine mündliche Zustimmung stehen');
// weitere Telefonnummer (z. B. Rückrufnummer aus einem Anliegen): kommt dazu, nie doppelt, Unsinn bleibt ohne Wirkung
check(Verzeichnis::melden($m(['telefon' => '030 7654321', 'wer' => 'Carla']), 'telefon') === 'ok' && in_array($t2, array_column(Verzeichnis::alleNachNummer('0307654321'), 'rid')), 'Meldung mit Telefonnummer: beim Patienten gespeichert');
check(Verzeichnis::melden($m(['telefon' => '+49 30 7654321']), 'telefon') === 'gleich' && Verzeichnis::melden($m(['telefon' => 'abc']), 'telefon') === 'gleich', 'gleiche Nummer nicht doppelt, ungültige ohne Wirkung');
check(Verzeichnis::melden($m(['einwilligung' => 'ja', 'email' => 'Lena.Beispiel@Example.org', 'rechnung' => 'postdup', 'wer' => 'Patient']), 'fragebogen') === 'ok', 'Einwilligung aus dem Fragebogen');
$e = Verzeichnis::eintrag($t2);
check(Verzeichnis::ohneRueckfrage($e) && $e['email'] === 'lena.beispiel@example.org' && $e['rechnung'] === 'postdup' && Verzeichnis::herkunft($e)['email'][0] === 'fragebogen', 'schriftlich: ohne Rückfrage, E-Mail und Wunsch übernommen: ' . json_encode($e));
check(Verzeichnis::melden($m(['einwilligung' => 'geschickt']), 'fragebogen') === 'gleich' && Verzeichnis::eintrag($t2)['einw'] === 'ja', '„geschickt“ überschreibt keine Einwilligung');
check(Verzeichnis::melden($m(['einwilligung' => 'ja', 'einw_quelle' => 'muendlich']), 'dokumente') === 'gleich' && Verzeichnis::eintrag($t2)['einw_quelle'] === 'fragebogen', 'mündlich überschreibt keine schriftliche');
check(Verzeichnis::melden($m(['einwilligung' => 'ja']), 'kasse') === 'gleich' && Verzeichnis::eintrag($t2)['einw_quelle'] === 'fragebogen', 'andere Module setzen keine schriftliche Einwilligung');
check(Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '005002'], 'handy' => '0171 1112223'], 'kasse') === 'ok' && Verzeichnis::eintrag($t2)['handy'] === '+491711112223', 'nach Patientennummer mit Nullen');
check(Verzeichnis::melden(['format' => 1, 'patient' => ['vorname' => 'Dr. Lena', 'nachname' => 'Beispiel', 'geburtsdatum' => '04.05.1966'], 'dokumente' => 'nein'], 'signatur') === 'ok'
    && Verzeichnis::eintrag($t2)['dokumente'] === 'nein', 'nach Name mit Titel und Geburtsdatum');
check(Verzeichnis::melden(['format' => 1, 'patient' => ['vorname' => 'Ole', 'nachname' => 'Neumann', 'geburtsdatum' => '1999-09-09'], 'email' => 'ole@example.org'], 'kasse') === 'unbekannt', 'unbekannt ohne anlegen');
check(Verzeichnis::melden(['format' => 1, 'patient' => ['vorname' => 'Ole', 'nachname' => 'Neumann', 'geburtsdatum' => '1999-09-09'], 'email' => 'ole@example.org', 'anlegen' => true], 'kasse') === 'neu'
    && Verzeichnis::suchen('neumann')[0]['email'] === 'ole@example.org', 'mit anlegen: neuer Patient');
check(Verzeichnis::melden(['format' => 2], 'kasse') === 'format' && Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '12a']], 'kasse') === 'nummer', 'falsches Format');
// über den Ordner
Verzeichnis::$besitzerVon = fn(string $d) => str_starts_with(basename($d), 'k-') ? 'kasse' : 'fremd';
file_put_contents(Verzeichnis::$meldungen . '/k-1.json', json_encode(['format' => 1, 'patient' => ['nummer' => '5002'], 'passwort' => 'geb']));
file_put_contents(Verzeichnis::$meldungen . '/x-1.json', json_encode(['format' => 1, 'patient' => ['nummer' => '5002'], 'passwort' => 'sms']));
file_put_contents(Verzeichnis::$meldungen . '/k-2.json', 'kein json');
$erg = Verzeichnis::meldungen(['kasse']);
check($erg === ['ok' => 1, 'fremd' => 1, 'format' => 1] || ($erg['ok'] ?? 0) === 1 && ($erg['fremd'] ?? 0) === 1 && ($erg['format'] ?? 0) === 1, 'Meldungen: ' . json_encode($erg));
check(Verzeichnis::eintrag($t2)['passwort'] === 'geb' && glob(Verzeichnis::$meldungen . '/*') === [], 'nur erlaubte Module, alle Dateien gelöscht');
Verzeichnis::$besitzerVon = null;
Verzeichnis::entfernen($t2);
check(Verzeichnis::verlauf($t2) === [], 'Verlauf mit dem Eintrag gelöscht');

// ---- Seite Praxis → Verzeichnis mit Recht „core:patienten“ (MFA) ---------------------------------------------------------------
$env = new Env();
check(in_array('core:patienten', (new Groups($env->db, $env->modules))->get('MFA')['rechte'], true), 'MFA ohne Recht Patienten');
[$cid] = $env->user('carla');
$env->users->setRoles($cid, ['MFA']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$b->get('/konto');
$p = $b->get('/verwaltung/patienten');
check($p->status === 200 && str_contains($p->body, 'href="/verwaltung/patienten"') && str_contains($p->body, 'data-verzeichnis="1"') && str_contains($p->body, 'Liste einlesen'), 'MFA: Seite ' . $p->status);
$r = $b->post('/verwaltung/patienten', ['aktion' => 'speichern', 'art' => 'patient', 'rid' => '0', 'vorname' => 'Mia', 'nachname' => 'Muster', 'geburt' => '01.02.2003', 'nummer' => '6001',
    'email' => 'mia@example.org', 'rechnung' => 'mail', 'tel' => ['0170 2223334'], 'tel_art' => ['Mobil']]);
check($r->status === 303 && preg_match('/id=(\d+)/', (string)$r->header('Location'), $x) === 1, 'Patient anlegen: ' . $r->status . ' ' . substr($r->body, 0, 300));
$mia = (int)$x[1];
$p = $b->follow();
check(str_contains($p->body, 'Muster, Mia</strong>') && str_contains($p->body, 'id="einwilligungen"') && str_contains($p->body, 'Allem mündlich zugestimmt') && str_contains($p->body, 'E-Mail gewählt, Unterschrift fehlt') && substr_count($p->body, 'id="einwilligungen"') === 1 && str_contains($p->body, 'Gespeichert.'), 'Patient angezeigt');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'einwilligung', 'rid' => (string)$mia, 'stand' => 'ja', 'quelle' => 'muendlich']);
check($r->status === 303 && Verzeichnis::eintrag($mia)['einw_wer'] === 'Carla' && str_contains($b->follow()->body, 'Bis zur Unterschrift fragt Praxisherz vor jedem Versand nach.'), 'mündlich vermerkt mit Namen');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'speichern', 'art' => 'patient', 'rid' => (string)$mia, 'vorname' => 'Mia', 'nachname' => 'Muster', 'geburt' => '31.02.2003']);
check($r->status === 422 && str_contains($r->body, 'TT.MM.JJJJ') && str_contains($r->body, 'Muster, Mia</strong>'), 'Fehler bleibt auf der Seite: ' . $r->status);
$j = json_decode($b->get('/patienten/wahl?q=muster')->body, true);
check($j['ok'] === true && $j['verzeichnis'] === true && $j['treffer'][0]['nummer'] === '6001' && !str_contains(json_encode($j), '2223334'), 'Patientenwahl der Module ohne Telefonnummern: ' . json_encode($j));
// Suche links in der Leiste: POST mit eigenem Kopf, Name und Geburtsdatum, höchstens sechs, nie Nummern; ohne Recht oder von fremden Seiten nichts
$suche = static fn(Browser $wer, string $q, array $kopf = ['x-praxisherz-suche' => '1']): array => (static fn($r): array => [$r->status, (array)json_decode($r->body, true), $r->body])(
    $wer->defaultWeb()->handle(new Praxisherz\Core\Request('POST', '/patienten/suche', [], [], [Praxisherz\Core\Auth::COOKIE => $wer->cookie], $kopf + ['host' => $wer->host, 'origin' => 'https://' . $wer->host], '192.0.2.10', (string)json_encode(['q' => $q]))));
[$st, $j, $roh] = $suche($b, 'muster mia');
check($st === 200 && ($j['treffer'] ?? null) === [['id' => $mia, 'name' => 'Muster, Mia', 'geburt' => '2003-02-01']], 'Suche in der Leiste: ' . $roh);
check(!str_contains($roh, '6001') && !str_contains($roh, '2223334') && ($suche($b, 'mu')[1]['treffer'] ?? null) === [], 'ohne Nummern, erst ab drei Zeichen');
check($suche($b, 'muster', [])[0] === 403 && $suche($b, 'muster', ['x-praxisherz-suche' => '1', 'sec-fetch-site' => 'cross-site'])[0] === 403, 'nur von eigenen Seiten');
check(str_contains($b->get('/konto')->body, '"patienten":true'), 'Leiste weiß, dass sie Patienten suchen darf');
// Liste einlesen über die Seite (roh in Teilen, CSRF im Kopf)
$liste = $csv([$zeile('6001', 'Mia', 'Muster', '01.02.2003', '', '0170 2223334'), $zeile('6002', 'Tom', 'Muster', '05.06.2007', '030 1234555')]);
$t = $b->req('POST', '/verwaltung/patienten/einlesen?von=0&gesamt=' . strlen($liste), [], ['x-praxisherz-csrf' => $b->csrf, 'content-type' => 'application/octet-stream']);
check($t->status === 422, 'ohne Körper abgelehnt: ' . $t->status);
check(($b->req('POST', '/verwaltung/patienten/einlesen?von=0&gesamt=5', [], ['content-type' => 'application/octet-stream']))->status === 403, 'ohne CSRF abgelehnt');
Verzeichnis::importAbbrechen();
Verzeichnis::importTeil($liste, 0, strlen($liste));
$l = json_decode($b->req('POST', '/verwaltung/patienten/einlesen/lesen', [], ['x-praxisherz-csrf' => $b->csrf])->body, true);
check($l['ok'] === true && $l['phase'] === 'vergleich', 'lesen: ' . json_encode($l));
$b->req('POST', '/verwaltung/patienten/einlesen/lesen', [], ['x-praxisherz-csrf' => $b->csrf]);
$p = $b->get('/verwaltung/patienten?ansicht=pruefen');
check(str_contains($p->body, 'Noch ist nichts geändert') && str_contains($p->body, 'value="import-anwenden"'), 'Vorschau');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'import-anwenden', 'wahl' => 't2med']);
check($r->status === 303 && Verzeichnis::eintrag($mia)['quelle'] === 't2med' && Verzeichnis::suchen('tom')[0]['nummer'] === '6002', 'eingelesen über die Seite');
$p = $b->get('/verwaltung/patienten?id=' . $mia);
check(str_contains($p->body, 'data-ph-oeffnet="') && str_contains($p->body, '6001'), 'geöffneter Patient wird im Tab gewählt');
// Übersicht des Patienten: Karte, drei Spalten, nur die Kennung in der Adresse; die Liste führt dorthin, „Bearbeiten“ zu den Stammdaten
check(str_contains($p->body, 'href="/verwaltung/patienten?id=' . $mia . '&amp;ansicht=uebersicht"'), 'Liste führt zur Übersicht');
$u = $b->get('/verwaltung/patienten?id=' . $mia . '&ansicht=uebersicht');
check($u->status === 200 && str_contains($u->body, 'data-ph-uebersicht="' . $mia . '"') && str_contains($u->body, 'Noch offen') && str_contains($u->body, 'Notiz oder Aufgabe') && str_contains($u->body, 'Zuletzt') && str_contains($u->body, 'href="/verwaltung/patienten?id=' . $mia . '"')
    && str_contains($u->body, 'data-pk-ohne="offen notiz uebersicht liste"') && !str_contains($u->body, 'class="vz-zeile') && !str_contains($u->body, 'data-unsicher'), 'Übersicht: ' . $u->status);
check(!preg_match('#(?:href|action)="[^"]*(?:Mia|Muster|6001|2003)#', $u->body), 'keine Patientendaten in Adressen');
check($b->get('/verwaltung/patienten?id=99999999&ansicht=uebersicht')->status === 404, 'unbekannter Eintrag');
$fest = Verzeichnis::speichern(0, ['name' => 'Labor Beispiel', 'telefon' => '030 5550199'], 'fest', 'Test');
check($b->get('/verwaltung/patienten?id=' . $fest . '&ansicht=uebersicht')->status === 404, 'Übersicht nur für Patienten');
Verzeichnis::entfernen($fest);
// Notizzettel über POST /patienten/karte (Aufrufer „core“, Eintrag über seine Kennung)
$marke = Praxisherz\Core\Web::moduleCsrf($b->csrf, 'core');
$karte = static function (Browser $wer, array $j, string $marke, string $modul = 'core'): array { $r = $wer->defaultWeb()->handle(new Praxisherz\Core\Request('POST', '/patienten/karte', [], [], [Praxisherz\Core\Auth::COOKIE => $wer->cookie], ['host' => $wer->host, 'origin' => 'https://' . $wer->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $wer->ip, (string)json_encode(['modul' => $modul, 'csrf' => $marke] + $j))); return [$r->status, json_decode($r->body, true)]; };
$sendung = str_repeat('ab', 16);
[$st, $j] = $karte($b, ['rid' => $mia, 'aktion' => 'notiz', 'text' => "Hört schlecht,\nbitte laut sprechen", 'sendung' => $sendung], $marke);
check($st === 200 && $j['verzeichnis']['notizen'][0]['text'] === 'Hört schlecht, bitte laut sprechen' && $j['rueckgaengig']['aktion'] === 'notiz-weg', 'Notiz gespeichert: ' . $st . json_encode($j, JSON_UNESCAPED_UNICODE));
[$st, $j] = $karte($b, ['rid' => $mia, 'aktion' => 'notiz', 'text' => 'Hört schlecht, bitte laut sprechen', 'sendung' => $sendung], $marke);
check($st === 200 && count(Verzeichnis::notizen($mia)) === 1, 'Doppelklick legt nichts doppelt an');
check($karte($b, ['rid' => $mia, 'aktion' => 'notiz', 'text' => '  '], $marke)[0] === 422 && $karte($b, ['rid' => $mia, 'aktion' => 'notiz', 'text' => str_repeat('x', 201)], $marke)[0] === 422, 'leer oder zu lang');
check($karte($b, ['rid' => $mia], str_repeat('0', 64))[0] === 403, 'falsche Marke');
[$st, $j] = $karte($b, ['patient' => ['nummer' => '6001', 'vorname' => 'Mia', 'nachname' => 'Muster', 'geburtsdatum' => '2003-02-01']], $marke);
check($st === 200 && count($j['verzeichnis']['notizen']) === 1 && $j['verzeichnis']['uebersicht'] === '/verwaltung/patienten?id=' . $mia . '&ansicht=uebersicht', 'Karte der Module: Notiz und Weg zur Übersicht');
check(!str_contains(implode(' ', array_column(Verzeichnis::verlauf($mia), 'text')), 'Hört'), 'Verlauf ohne Inhalt');
[$st, $j] = $karte($b, ['rid' => $mia, 'aktion' => 'notiz-weg', 'kennung' => (string)Verzeichnis::notizen($mia)[0]['nid']], $marke);
check($st === 200 && $j['verzeichnis']['notizen'] === [] && Verzeichnis::notizen($mia) === [], 'Notiz entfernt');
// Offene Seite eines gelöschten Patienten: Seine Kennung wird nie wieder vergeben, und die Seite nennt ihren Patienten – nichts landet bei jemand anderem
$alt = Verzeichnis::speichern(0, ['nummer' => '6097', 'vorname' => 'Max', 'nachname' => 'Beispiel', 'geburt' => '01.01.1980'], 'patient', 'Test');
$wer = ['nummer' => '6097', 'vorname' => 'Max', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
check($karte($b, ['rid' => $alt, 'patient' => $wer, 'aktion' => 'notiz', 'text' => 'x'], $marke)[0] === 200, 'Kennung und Patient passen');
Verzeichnis::entfernen($alt);
$anders = Verzeichnis::speichern(0, ['nummer' => '6098', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburt' => '02.02.1950'], 'patient', 'Test');
check($anders > $alt, "Kennung nie wieder vergeben: $anders nach $alt");
foreach ([$alt, $anders] as $nr) foreach (['notiz', 'widerrufen', 'muendlich', 'privat', 'anfordern'] as $schritt) {
    [$st, $j] = $karte($b, ['rid' => $nr, 'patient' => $wer, 'aktion' => $schritt, 'text' => 'Hört schlecht'], $marke);
    check($st === 422 && str_contains($j['error'], 'neu laden'), "fremder Eintrag: $schritt " . json_encode($j));
}
check($karte($b, ['rid' => $anders, 'patient' => $wer], $marke)[1]['verzeichnis'] === null && Verzeichnis::notizen($anders) === [] && Verzeichnis::eintrag($anders)['einw'] === '' && Verzeichnis::eintrag($anders)['versicherung'] === '', 'nichts bei der anderen Person');
Verzeichnis::entfernen($anders);
$weg = Verzeichnis::speichern(0, ['nummer' => '6099', 'vorname' => 'Kai', 'nachname' => 'Muster', 'geburt' => '01.01.1980'], 'patient', 'Test');
Verzeichnis::notizSpeichern($weg, 'Klingel defekt', 'Carla'); Verzeichnis::entfernen($weg);
check((int)(new PDO('sqlite:' . Verzeichnis::datei()))->query('SELECT count(*) FROM notizen WHERE rid = ' . $weg)->fetchColumn() === 0, 'Notizzettel verschwinden mit dem Patienten');
$plan = static fn(string $sql): string => implode(' ', array_column((new PDO('sqlite:' . Verzeichnis::datei()))->query('EXPLAIN QUERY PLAN ' . $sql)->fetchAll(PDO::FETCH_ASSOC), 'detail'));
check(str_contains($plan("SELECT 1 FROM patienten WHERE ltrim(nummer, '0')='6001'"), 'patienten_nr0') && str_contains($plan("SELECT 1 FROM patienten WHERE email='a@example.org'"), 'patienten_email'), 'Suche nach Nummer oder E-Mail ohne Index');
check(str_contains($p->body, 'data-vz-nr') && str_contains($p->body, 'name="nummer_aendern"'), 'Nummer aus T2med nur nach Warnung');
check($b->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen'])->status === 403 && Verzeichnis::stand()['patienten'] > 0, 'alle löschen nur Admin');
// ohne Recht
[$did] = $env->user('dora');
$env->users->setRoles($did, ['MFA']);
$env->users->setBasisRechte($did, []);
$d = new Browser($env);
$d->post('/anmelden', ['login' => 'dora', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$d->get('/konto');
check($suche($d, 'muster')[0] === 403 && str_contains($d->get('/konto')->body, '"patienten":false'), 'ohne Recht keine Patienten in der Leiste');
check($d->get('/verwaltung/patienten')->status === 403 && $d->get('/patienten/wahl?q=muster')->status === 403 && !str_contains($d->get('/konto')->body, 'data-verzeichnis'), 'ohne Recht kein Zugriff');
check($d->get('/verwaltung/patienten?id=' . $mia . '&ansicht=uebersicht')->status === 403 && $karte($d, ['rid' => $mia], Praxisherz\Core\Web::moduleCsrf($d->csrf, 'core'))[0] === 403, 'ohne Recht keine Übersicht');

// ---- Modulhilfe PraxisherzPatienten: nur lesen, Änderungen als Meldung ---------------------------------------------------------
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
$ord = Verzeichnis::$ordner;
PraxisherzPatienten::$ordner = $ord;
PraxisherzPatienten::$meldungen = Verzeichnis::$meldungen;
@mkdir(Verzeichnis::$meldungen, 0770, true);
check(PraxisherzPatienten::verzeichnis() === Verzeichnis::class && Verzeichnis::$nurLesen, 'Modul liest nur');
$tom = PraxisherzPatienten::finden('', 'Tom', 'Muster', '2007-06-05');
check($tom !== null && $tom['nummer'] === '6002' && PraxisherzPatienten::finden('6001')['vorname'] === 'Mia', 'Modul findet nach Name/Geburtsdatum und Nummer');
try { Verzeichnis::speichern((int)$tom['rid'], ['nachname' => 'X'], 'patient'); check(false, 'Modul schreibt'); } catch (LogicException) {}
check(PraxisherzPatienten::melden(['patient' => ['nummer' => '6002'], 'handy' => '0170 9998887', 'wer' => 'Carla']) && count(glob(Verzeichnis::$meldungen . '/*.json')) === 1, 'Meldung abgelegt');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::$besitzerVon = fn() => 'kasse';
check(Verzeichnis::meldungen(['kasse']) === ['ok' => 1] && Verzeichnis::eintrag((int)$tom['rid'])['handy'] === '+491709998887', 'Basis übernimmt die Meldung des Moduls');
check(str_contains(Verzeichnis::verlauf((int)$tom['rid'])[0]['wer'], 'Carla (kasse)'), 'Verlauf nennt Person und Modul');
// Fragebogen zur Einwilligung anfordern (Seite oder Modul), das Modul Fragebogen meldet zurück
$tomRid = (int)$tom['rid'];
Verzeichnis::anfordern($tomRid, 'Carla', 1_800_000_000);
check((int)Verzeichnis::eintrag($tomRid)['anfrage'] === 1_800_000_000 && array_column(Verzeichnis::anfragen(), 'rid') === [$tomRid], 'angefordert und in der Liste für den Fragebogen');
// „Rückgängig“: neue Anforderungen sieht das Modul erst nach der Wartezeit; bis dahin nimmt die Basis sie zurück, danach nie mehr
$t0 = 1_700_000_000;
Verzeichnis::anfordern($tomRid, 'Carla', $t0);
check(Verzeichnis::anfragen(20, $t0 + 16) === [] && count(Verzeichnis::anfragen(20, $t0 + 17)) === 1, 'erst nach der Wartezeit sichtbar');
check(Verzeichnis::anfrageRest(Verzeichnis::eintrag($tomRid), $t0 + 2) === 8 && Verzeichnis::anfrageRest(Verzeichnis::eintrag($tomRid), $t0 + 11) === 0, 'Knopf nur kurz');
check(!Verzeichnis::anfordernZurueck($tomRid, 'Carla', $t0 + 15) && (int)Verzeichnis::eintrag($tomRid)['anfrage'] === $t0, 'zu spät: bleibt angefordert');
check(Verzeichnis::anfordernZurueck($tomRid, 'Carla', $t0 + 14) && (int)Verzeichnis::eintrag($tomRid)['anfrage'] === 0 && in_array('Fragebogen zur Einwilligung zurückgenommen, nicht verschickt', array_column(Verzeichnis::verlauf($tomRid), 'text'), true), 'zurückgenommen');
check(!Verzeichnis::anfordernZurueck($tomRid, 'Carla', $t0 + 14), 'nur einmal');
// Dauer zentral einstellbar (Praxis → Texte und Signatur), 0 = aus
Verzeichnis::rueckMerken(30); Verzeichnis::anfordern($tomRid, 'Carla', $t0);
check(Verzeichnis::anfragen(20, $t0 + 36) === [] && count(Verzeichnis::anfragen(20, $t0 + 37)) === 1 && Verzeichnis::anfrageRest(Verzeichnis::eintrag($tomRid), $t0) === 30, '30 Sekunden');
Verzeichnis::rueckMerken(0);
check(count(Verzeichnis::anfragen(20, $t0)) === 1 && Verzeichnis::anfrageRest(Verzeichnis::eintrag($tomRid), $t0) === 0 && !Verzeichnis::anfordernZurueck($tomRid, 'Carla', $t0), 'aus: sofort');
Verzeichnis::rueckMerken(5);
Verzeichnis::$besitzerVon = fn() => 'dokumente';
Verzeichnis::anfordern($tomRid, 'Carla');
file_put_contents(Verzeichnis::$meldungen . '/a-0.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'anfordern' => false, 'wer' => 'Anna']));
Verzeichnis::meldungen(['dokumente']);
check((int)Verzeichnis::eintrag($tomRid)['anfrage'] === 0, 'Rückgängig aus einem Modul');
Verzeichnis::anfordern($tomRid, 'Carla', 1_800_000_000);
Verzeichnis::$besitzerVon = fn() => 'kasse';
file_put_contents(Verzeichnis::$meldungen . '/a-1.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'anfrage' => 'erledigt']));
Verzeichnis::meldungen(['kasse', 'fragebogen']);
check((int)Verzeichnis::eintrag($tomRid)['anfrage'] > 0, 'nur der Fragebogen meldet die Anforderung als erledigt');
Verzeichnis::$besitzerVon = fn() => 'fragebogen';
file_put_contents(Verzeichnis::$meldungen . '/a-2.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'anfrage' => 'fehler', 'anfrage_grund' => 'adresse']));
Verzeichnis::meldungen(['kasse', 'fragebogen']);
$tomE = Verzeichnis::eintrag($tomRid);
check((int)$tomE['anfrage'] === 0 && $tomE['anfrage_stand'] === 'adresse' && Verzeichnis::anfragen() === [], 'Fehler mit Grund zurückgemeldet');
Verzeichnis::$besitzerVon = fn() => 'dokumente';
file_put_contents(Verzeichnis::$meldungen . '/a-3.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'anfordern' => true, 'wer' => 'Anna']));
Verzeichnis::meldungen(['dokumente', 'fragebogen']);
check((int)Verzeichnis::eintrag($tomRid)['anfrage'] > 0 && Verzeichnis::eintrag($tomRid)['anfrage_stand'] === '', 'Modul fordert mit einem Klick an');
Verzeichnis::$besitzerVon = fn() => 'fragebogen';
file_put_contents(Verzeichnis::$meldungen . '/a-4.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'einwilligung' => 'geschickt', 'anfrage' => 'erledigt']));
file_put_contents(Verzeichnis::$meldungen . '/a-5.json', json_encode(['format' => 1, 'patient' => ['nummer' => '6002'], 'einwilligung' => 'ja']));
Verzeichnis::meldungen(['fragebogen']);
$tomE = Verzeichnis::eintrag($tomRid);
check((int)$tomE['anfrage'] === 0 && Verzeichnis::ohneRueckfrage($tomE), 'geschickt und ausgefüllt: schriftliche Einwilligung');
try { Verzeichnis::anfordern($tomRid, 'Carla'); check(false, 'nach schriftlicher Einwilligung angefordert'); } catch (InvalidArgumentException) {}
Verzeichnis::$besitzerVon = null;
$seite = new Praxisherz\Core\PatientenSeite('x', false, true);
$mia = Verzeichnis::nachPatientennummer('6001');
check(str_contains((new ReflectionMethod($seite, 'wuensche'))->invoke($seite, $mia), 'value="anfordern"') === ((string)$mia['email'] !== '' || Verzeichnis::handyVon($mia) !== ''), 'Knopf nur mit Adresse');
PraxisherzPatienten::$ordner = $dir . '/fehlt';
check(PraxisherzPatienten::verzeichnis() === null && PraxisherzPatienten::finden('6002') === null, 'ohne Verzeichnis: null');
// ---- Regeln, Löschen mit Bestätigung, erneutes Einlesen (am Ende: löscht alle Patienten) ----
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
check($b->post('/verwaltung/patienten', ['aktion' => 'regeln', 'abweichend' => 't2med', 'fehlende' => 'behalten', 'kontakt' => 'eigen'])->status === 403, 'Regeln nur Admin');
check(str_contains($b->get('/verwaltung/patienten?ansicht=einstellungen')->body, '<summary>So geht es</summary>') && !str_contains($b->get('/verwaltung/patienten?ansicht=einstellungen')->body, 'value="regeln"'), 'Regeln für MFA nur zu lesen');
[$ab] = admin_browser($env, 'adele');
Verzeichnis::importAblegen($csv([$zeile('6001', 'Mia', 'Muster', '01.02.2003', '', '0170 2223334')]));
Verzeichnis::abgleich(true, 't2med');
$s = $ab->get('/verwaltung/patienten?ansicht=einstellungen')->body;
check(str_contains($s, 'value="regeln"') && str_contains($s, 'name="kontakt" value="eigen" checked') && str_contains($s, 'name="bestaetigung"'), 'Einstellungen für Admins: Regeln und Löschen mit Bestätigung');
$r = $ab->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen']);
check($r->status === 422 && str_contains($r->body, 'eintippen') && Verzeichnis::stand()['patienten'] > 0, 'ohne eingetippten Text nichts gelöscht: ' . $r->status);
check($ab->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen', 'bestaetigung' => 'alle patienten löschen'])->status === 422 && Verzeichnis::stand()['patienten'] > 0, 'nur der genaue Text');
check($ab->post('/verwaltung/patienten', ['aktion' => 'regeln', 'abweichend' => 'hand', 'fehlende' => 'entfernen', 'kontakt' => 'eigen'])->status === 303 && Verzeichnis::regeln()['abweichend'] === 'hand', 'Regeln gespeichert');
Verzeichnis::importAblegen($csv([$zeile('6009', 'Udo', 'Anders', '01.02.1990', '', '0170 2223339')]));
$s = $ab->get('/verwaltung/patienten?ansicht=pruefen')->body;
check(str_contains($s, 'name="fehlende" value="1" checked') && str_contains($s, 'Spalte „E-Mail“'), 'Vorschau mit Vorauswahl nach den Regeln und E-Mail-Spalte');
Verzeichnis::importAbbrechen();
check($ab->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen', 'bestaetigung' => ' Alle Patienten löschen '])->status === 303 && Verzeichnis::stand()['patienten'] === 0, 'mit eingetipptem Text gelöscht');
Verzeichnis::regelnSpeichern(['abweichend' => 'fragen', 'fehlende' => 'behalten', 'kontakt' => 'eigen']);

// ---- Erneutes Einlesen: E-Mail-Spalte und Regel für eingetragene Adressen ----
check(Verzeichnis::emailAus('Max <Max@Example.org>') === 'max@example.org' && Verzeichnis::emailAus('mailto:a@example.org; b@example.org') === 'a@example.org' && Verzeichnis::emailAus('keine') === '', 'E-Mail aus der Zelle');
$l4 = Verzeichnis::csvLesen("Patientennummer;Vorname;Nachname;Mailadresse (privat);Telefon (Privat)\n4718;Ida;Probe;ida@example.org;030 1234588\n");
check($l4['zeilen'][4718]['email'] === 'ida@example.org', 'Spalte „Mailadresse (privat)“');
// Kopf der Liste aus T2med, wie ihn der Nutzer am 17.12.2026 gezeigt hat (Tabulatoren); Zeile erfunden
$k6 = "Patientennummer\tAnrede\tTitel\tNamensvorsatz\tNamenszusatz\tVorname\tNachname\tGeburtsdatum\tGeburtsort\tGeschlecht\tStaatsangehörigkeit\tGeburtsname\tVerstorben\tSterbedatum\tStraße\tHausnummer\tZusatz\tPLZ\tOrt\tLändercode\tHinweis\tPostfach\tPostfach-PLZ\tPostfach-Ort\tPostfach-Ländercode\tE-Mail\tBevorzugter Benachrichtigungsweg\tBenachrichtigung erlaubt\tTelefon (Privat)\tTelefon (Mobil)\tTelefon (Arbeit)\tTelefon (Sonstiges)\tHausarzt\tChroniker";
$l6 = Verzeichnis::csvLesen("$k6\n4719\tFrau\t\t\t\tErika\tMusterfrau\t12.05.1985\t\tweiblich\tdeutsch\t\tNein\t\tMusterweg\t1\t\t12345\tMusterstadt\tD\t\t\t\t\t\terika@example.org\tE-Mail\tJa\t030 1234567\t0170 1234567\t\t\t\tNein\n");
check($l6['zeilen'][4719]['email'] === 'erika@example.org' && count($l6['zeilen'][4719]['nummern']) === 2 && Verzeichnis::emailSpalten(str_getcsv($k6, "\t", '"', '')) === ['E-Mail'], 'Kopf aus T2med: E-Mail und Telefon gelesen, nur die Spalte „E-Mail“');
wirft(fn() => Verzeichnis::regelnSpeichern(['abweichend' => 'x']), 'falsche Regel', 'Regel');
$k5 = 'Patientennummer;Vorname;Nachname;Geburtsdatum;E-Mail;Telefon (Privat)';
$ein = function (string $mail) use ($k5): array { Verzeichnis::importAblegen("$k5\n7001;Ina;Regel;01.01.1980;$mail;030 1234599\n"); return Verzeichnis::abgleich(); };
$v = $ein('alt@example.org');
check($v['mit_email'] === 1 && $v['email_spalten'] === ['E-Mail'] && $v['neu'] === 1, 'Vorschau zählt Adressen: ' . json_encode($v));
Verzeichnis::abgleich(true, 't2med');
Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '7001'], 'email' => 'neu@example.org'], 'fragebogen');
$ina = fn() => Verzeichnis::nachPatientennummer('7001');
check($ina()['email'] === 'neu@example.org', 'Adresse aus dem Fragebogen');
$ein(''); Verzeichnis::abgleich(true, 't2med');
check($ina()['email'] === 'neu@example.org', 'leere Adresse in T2med löscht die eingetragene nicht');
$v = $ein('t2@example.org');
check($v['kontakt_bleibt'] === 1 && $v['abweichend'] === 0, 'andere Adresse in T2med: bleibt nach Regel „eigen“, kein Konflikt: ' . json_encode($v));
Verzeichnis::abgleich(true, 't2med');
check($ina()['email'] === 'neu@example.org', 'Regel „eigen“');
Verzeichnis::regelnSpeichern(['abweichend' => 'fragen', 'fehlende' => 'behalten', 'kontakt' => 't2med']);
$ein('t2b@example.org'); Verzeichnis::abgleich(true, 't2med');
check($ina()['email'] === 't2b@example.org' && !isset(Verzeichnis::herkunft($ina())['email']), 'Regel „T2med“: Adresse aus T2med, Herkunft zurückgesetzt');
Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Telefon (Privat)\n7001;Ina;Regel;030 1234599\n");
$v = Verzeichnis::abgleich();
check($v['email_spalten'] === [] && str_contains((new Praxisherz\Core\PatientenSeite('x', true))->pruefen($v), 'keine Spalte mit E-Mail-Adressen'), 'Hinweis, wenn die Spalte fehlt');
Verzeichnis::importAbbrechen();
Verzeichnis::regelnSpeichern(['abweichend' => 'fragen', 'fehlende' => 'behalten', 'kontakt' => 'eigen']);
// Datenbank 8: Gruppen und Einzelrechte, die das Telefonbuch im Telefon durchsuchen durften, bekommen „core:patienten“ (einmal).
$env = new Env();
$env->db->store(Groups::KEY, json_encode(['MFA' => ['admin' => [], 'rechte' => ['telefon:patienten', 'kasse:kassieren']], 'Empfang' => ['admin' => [], 'rechte' => ['core:zeiten']]]));
[$u] = $env->user('ute');
$env->db->query("INSERT INTO user_overrides(user_id,perm,allow) VALUES(?, 'telefon:telefonbuch', 1)", [$u]);
$env->db->query('PRAGMA user_version=7');
$env->db->migrate();
$g = json_decode((string)$env->db->setting(Groups::KEY), true);
check(in_array('core:patienten', $g['MFA']['rechte'], true) && !in_array('core:patienten', $g['Empfang']['rechte'], true), 'Gruppe mit Telefonbuch-Recht bekommt Patienten: ' . json_encode($g));
check((int)($env->db->one("SELECT allow FROM user_overrides WHERE user_id=? AND perm='core:patienten'", [$u])['allow'] ?? 0) === 1, 'Einzelrecht übernommen');
check((int)$env->db->query('PRAGMA user_version')->fetchColumn() === Praxisherz\Core\Database::VERSION, 'Version 8');

// ---- Feste Einträge mit Kurzname, Symbol, Bereichen, Fax, E-Mail und KIM (Wünsche des Nutzers 19.12.2026, Entwurf C) --------------------
$aph = Verzeichnis::speichern(0, ['name' => 'Altenpflegeheim Kirchberg', 'kurz' => 'APH Kirchberg', 'gruppe' => 'Pflegeheim', 'symbol' => 'pflegeheim',
    'telefon' => '030 5550100', 'fax' => '030 5550199', 'email_fest' => 'Info@Heim.example.org', 'kim' => ''], 'fest', 'Anna');
$e = Verzeichnis::eintrag($aph);
check($e['kurz'] === 'APH Kirchberg' && $e['symbol'] === 'pflegeheim' && $e['wege']['telefon'] === '030 5550100' && $e['wege']['fax'] === '030 5550199' && $e['wege']['email'] === 'info@heim.example.org'
    && $e['nummern'] === [['original' => '030 5550100', 'art' => ''], ['original' => '030 5550199', 'art' => 'Fax']], 'fester Eintrag mit Wegen: ' . json_encode($e));
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Ohne alles', 'telefon' => '', 'fax' => ''], 'fest'), 'ohne Weg', 'mindestens eine');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Gleich', 'telefon' => '030 77', 'fax' => '03077'], 'fest'), 'Telefon gleich Fax', 'gleich');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'KIM falsch', 'telefon' => '030 778', 'kim' => 'keine adresse'], 'fest'), 'KIM ungültig', 'KIM-Adresse');
check(Verzeichnis::symbol('1') === '1' && Verzeichnis::symbol('EG') === 'EG' && Verzeichnis::symbol('sanitaetshaus') === 'sanitaetshaus' && Verzeichnis::symbol('<x>') === '', 'Symbole und Stockwerk-Zeichen');
wirft(fn() => Verzeichnis::bereichSpeichern($aph, 0, ['name' => '', 'telefon' => '030 5550111']), 'Bereich ohne Namen', 'Namen für den Bereich');
$wb = Verzeichnis::bereichSpeichern($aph, 0, ['name' => 'Wohnbereich Zwiesel', 'kurz' => 'WB Zwiesel', 'symbol' => 'EG', 'telefon' => '030 5550111', 'fax' => '030 5550119',
    'kim' => 'wb-zwiesel@heim.kim.example.org', 'notiz' => 'Pflegedienstleitung bis 15 Uhr'], 'Anna');
$wb2 = Verzeichnis::bereichSpeichern($aph, 0, ['name' => 'Wohnbereich Arber', 'symbol' => '1', 'telefon' => '030 5550121'], 'Anna');
$e = Verzeichnis::eintrag($aph);
check(count($e['bereiche']) === 2 && $e['bereiche'][0]['kurz'] === 'WB Zwiesel' && $e['bereiche'][0]['symbol'] === 'EG' && $e['bereiche'][1]['symbol'] === '1' && count($e['nummern']) === 5, 'Bereiche angelegt: ' . json_encode($e['bereiche']));
check((int)(Verzeichnis::nachNummer('030 5550111')['rid'] ?? 0) === $aph && (int)(Verzeichnis::nachNummer('0305550119')['rid'] ?? 0) === $aph, 'Nummern der Bereiche im Suchregister (Anrufername)');
$w = Verzeichnis::festZurNummer('+49 30 5550119');
check($w !== null && (int)$w['bid'] === $wb && $w['benennung'] === 'APH Kirchberg WB Zwiesel' && $w['telefon'] === '030 5550111' && $w['kim'] === 'wb-zwiesel@heim.kim.example.org' && $w['bereich_symbol'] === 'EG', 'Weg zur Faxnummer eines Bereichs: ' . json_encode($w));
check(Verzeichnis::festZurNummer('030 5550199')['benennung'] === 'APH Kirchberg' && Verzeichnis::festZurNummer('030 5550121', 'telefon')['benennung'] === 'APH Kirchberg Wohnbereich Arber'
    && Verzeichnis::festZurNummer('030 0000000') === null, 'Benennung: Kurzname der Einrichtung, dahinter Kurzname oder Name des Bereichs');
check(count(Verzeichnis::festWege('kirchberg')) === 3 && count(Verzeichnis::festWege('zwiesel')) === 1 && count(Verzeichnis::festWege('5550121')) === 1 && Verzeichnis::festWege('gibtsnicht') === [], 'Wege suchen');
// Ändern der Einrichtung lässt die Bereiche stehen; die alte Form (tel[]) auch
Verzeichnis::speichern($aph, ['name' => 'Altenpflegeheim Kirchberg', 'kurz' => 'APH Kirchberg', 'gruppe' => 'Pflegeheim', 'symbol' => 'pflegeheim', 'telefon' => '030 5550101', 'fax' => '030 5550199', 'email_fest' => '', 'kim' => ''], 'fest', 'Anna');
$e = Verzeichnis::eintrag($aph);
check(count($e['bereiche']) === 2 && $e['wege']['telefon'] === '030 5550101' && $e['wege']['email'] === '' && Verzeichnis::nachNummer('030 5550100') === null, 'Einrichtung geändert, Bereiche bleiben');
Verzeichnis::bereichSpeichern($aph, $wb2, ['name' => 'Wohnbereich Arber', 'kurz' => 'WB Arber', 'symbol' => '1', 'telefon' => '030 5550122']);
check(Verzeichnis::festZurNummer('030 5550122', 'telefon')['benennung'] === 'APH Kirchberg WB Arber' && Verzeichnis::nachNummer('030 5550121') === null, 'Bereich geändert');
wirft(fn() => Verzeichnis::bereichSpeichern($aph, 99999, ['name' => 'x', 'telefon' => '030 1']), 'fremder Bereich', 'nicht mehr');
Verzeichnis::bereichLoeschen($aph, $wb2, 'Anna');
check(count(Verzeichnis::eintrag($aph)['bereiche']) === 1 && Verzeichnis::nachNummer('030 5550122') === null, 'Bereich gelöscht');
// Übernahme aus einem Modul (Umzug des Fax-Telefonbuchs): nur Neues, fehlende Telefonnummer wird ergänzt
check(Verzeichnis::melden(['format' => 1, 'fest' => ['name' => 'Praxis Dr. Muster', 'symbol' => 'arztpraxis', 'fax' => '030 1112223', 'notiz' => 'Hausarzt']], 'dokumente') === 'neu', 'fester Eintrag aus dem Modul angelegt');
check(Verzeichnis::melden(['format' => 1, 'fest' => ['name' => 'Praxis Dr. Muster', 'fax' => '030 1112223']], 'dokumente') === 'gleich', 'gleiche Faxnummer nicht doppelt');
check(Verzeichnis::melden(['format' => 1, 'fest' => ['name' => 'Praxis Dr. Muster', 'fax' => '030 1112223', 'telefon' => '030 1112220']], 'dokumente') === 'ok' && Verzeichnis::festZurNummer('030 1112223')['telefon'] === '030 1112220'
    && Verzeichnis::festZurNummer('030 1112223')['symbol'] === 'arztpraxis', 'Telefonnummer ergänzt');
// Absender mit einem Klick aus Dokumente (E-Mail- und KIM-Adresse): nie doppelt, nie überschreibend, nie ein Patient
$fm = fn(array $f): string => Verzeichnis::melden(['format' => 1, 'fest' => $f], 'dokumente');
check($fm(['name' => 'Klinikum Beispielstadt', 'kurz' => 'KH Beispiel', 'email' => 'Befund@Klinikum.example.org']) === 'neu' && $fm(['name' => 'Anders geschrieben', 'email' => 'befund@klinikum.example.org']) === 'gleich', 'E-Mail-Adresse nur einmal');
check($fm(['name' => 'klinikum beispielstadt', 'kim' => 'klinikum@example.org']) === 'ok', 'gleicher Name: fehlende KIM-Adresse ergänzt');
$kh = array_values(array_filter(Verzeichnis::festWege('Klinikum Beispielstadt'), fn($w) => $w['kim'] === 'klinikum@example.org'));
check(count($kh) === 1 && $kh[0]['email'] === 'befund@klinikum.example.org' && $kh[0]['kurz'] === 'KH Beispiel', 'im selben Eintrag, Kurzname bleibt');
check($fm(['name' => 'Klinikum Beispielstadt', 'kim' => 'andere@example.org']) === 'neu' && count(Verzeichnis::festWege('Klinikum Beispielstadt')) === 2, 'andere Adresse: vorhandene wird nie überschrieben');
$patient = Verzeichnis::speichern(0, ['nachname' => 'Adressprobe', 'vorname' => 'Eva', 'geburt' => '01.02.1950', 'email' => 'eva.adressprobe@example.org', 'tel' => ['030 5556667'], 'tel_art' => ['Privat']], 'patient', 'anna');
check($fm(['name' => 'Eva Adressprobe', 'email' => 'Eva.Adressprobe@example.org']) === 'patient' && $fm(['name' => 'Eva Adressprobe', 'fax' => '030 5556667']) === 'patient' && Verzeichnis::festWege('Adressprobe') === [], 'Adresse oder Nummer eines Patienten wird nie zur Einrichtung');
Verzeichnis::entfernen($patient);
check(Verzeichnis::melden(['format' => 1, 'fest' => ['name' => '', 'fax' => '030 1']], 'dokumente') === 'format' && Verzeichnis::melden(['format' => 1, 'fest' => ['name' => 'Nur Name']], 'dokumente') === 'format', 'unvollständige Meldung');
// Vorhandene feste Einträge einer älteren Datei (Fassung 5): Nummern werden Wege, „Fax“ in der Art wird die Faxnummer
$apo = Verzeichnis::speichern(0, ['name' => 'Apotheke Alt', 'telefon' => '030 1234590'], 'fest');
$db5 = new PDO('sqlite:' . Verzeichnis::datei());
$db5->exec("DELETE FROM bereiche WHERE rid = $apo; DELETE FROM telefone WHERE rid = $apo; INSERT INTO telefone (rid, original, schluessel, art) VALUES ($apo, '030 1234590', '49301234590', ''), ($apo, '030 1234591', '49301234591', 'Fax'), ($apo, '030 1234595', '49301234595', 'Botendienst'); PRAGMA user_version = 5;");
$db5 = null;
Verzeichnis::zuruecksetzen();
$e = Verzeichnis::eintrag($apo);
check($e['wege']['telefon'] === '030 1234590' && $e['wege']['fax'] === '030 1234591' && count($e['bereiche']) === 1 && $e['bereiche'][0]['name'] === 'Botendienst' && $e['bereiche'][0]['telefon'] === '030 1234595', 'ältere Datei: Nummern werden Wege: ' . json_encode($e));
// Seite: Liste mit eingerückten Bereichen, Eintrag mit „+“, Bereich mit Stockwerk-Zeichen, Aktionen
$s = $b->get('/verwaltung/patienten?art=fest&id=' . $aph)->body;
check(str_contains($s, 'vz-zeile vz-bereich') && str_contains($s, 'Wohnbereich Zwiesel') && str_contains($s, 'name="kurz"') && str_contains($s, 'value="APH Kirchberg"') && str_contains($s, 'name="email_fest"') && str_contains($s, 'name="kim"')
    && str_contains($s, 'bneu=1') && str_contains($s, 'value="pflegeheim" checked') && str_contains($s, 'value="physiotherapie"') && !str_contains($s, 'value="EG"'), 'Seite fester Eintrag');
$s = $b->get('/verwaltung/patienten?art=fest&id=' . $aph . '&b=' . $wb)->body;
check(str_contains($s, 'value="bereich-speichern"') && str_contains($s, 'value="WB Zwiesel"') && str_contains($s, 'value="EG" checked') && str_contains($s, 'gehört zu: Altenpflegeheim Kirchberg') && str_contains($s, 'data-loeschen="Bereich löschen?"')
    && str_contains($s, '<span class="vz-ziffer"'), 'Seite Bereich');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'bereich-speichern', 'art' => 'fest', 'rid' => (string)$aph, 'bid' => '0', 'name' => 'Verwaltung', 'kurz' => 'Verw.', 'symbol' => '2', 'telefon' => '030 5550130', 'fax' => '', 'email' => 'verwaltung@heim.example.org', 'kim' => '', 'notiz' => '']);
check($r->status === 303 && str_contains((string)$r->header('Location'), 'art=fest&id=' . $aph . '&b=') && count(Verzeichnis::eintrag($aph)['bereiche']) === 2, 'Bereich über die Seite angelegt');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'bereich-speichern', 'art' => 'fest', 'rid' => (string)$aph, 'bid' => '0', 'name' => '', 'telefon' => '030 5550140']);
check($r->status === 422 && str_contains($r->body, 'Namen für den Bereich') && str_contains($r->body, 'Neuer Bereich'), 'Fehler beim Bereich bleibt im Formular');
$s = $b->get('/verwaltung/patienten?art=fest&neu=1&name=Praxis+Neu&fax=030+4445556')->body;
check(str_contains($s, 'value="Praxis Neu"') && str_contains($s, 'value="030 4445556"'), 'neuer Eintrag aus einem Fax vorbelegt');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'bereich-loeschen', 'art' => 'fest', 'rid' => (string)$aph, 'bid' => (string)$wb]);
check($r->status === 303 && count(Verzeichnis::eintrag($aph)['bereiche']) === 1, 'Bereich über die Seite gelöscht');
Verzeichnis::entfernen($aph);
check(Verzeichnis::festWege('kirchberg') === [], 'Eintrag samt Bereichen entfernt');
// ---- Fassung 7: drei Einwilligungen, „Daten prüfen“, Privat --------------------------------------------------------------------
$pa = Verzeichnis::speichern(0, ['nummer' => '7101', 'vorname' => 'Ole', 'nachname' => 'Beispiel', 'geburt' => '03.03.1975', 'email' => 'ole@example.org'], 'patient', 'Test');
Verzeichnis::einwilligungSetzen($pa, 'ja', 'fragebogen', 'Fragebogen');
// Datei der Fassung 6 (ohne die neuen Spalten): Lesen allein sieht kein Verzeichnis, die Basis stellt um und behält alles
$neu = ['einw_sms', 'einw_erinnerung', 'geprueft', 'versicherung'];
$alt = new PDO('sqlite:' . Verzeichnis::datei());
foreach (['einw_sms', 'einw_erinnerung'] as $sp) foreach (['', '_quelle', '_zeit', '_wer'] as $x) $alt->exec("ALTER TABLE patienten DROP COLUMN $sp$x");
foreach (['geprueft', 'geprueft_quelle', 'versicherung'] as $sp) $alt->exec("ALTER TABLE patienten DROP COLUMN $sp");
$alt->exec('PRAGMA user_version = 6'); $alt = null;
Verzeichnis::zuruecksetzen(); Verzeichnis::$nurLesen = true;
check(Verzeichnis::finden('7101', '', '', '') === null, 'Module: ältere Datei gilt als kein Verzeichnis');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$e = Verzeichnis::eintrag($pa);
check($e['einw'] === 'ja' && $e['einw_quelle'] === 'fragebogen' && $e['einw_sms'] === '' && (int)$e['geprueft'] === 0 && $e['versicherung'] === '' && (int)(new PDO('sqlite:' . Verzeichnis::datei()))->query('PRAGMA user_version')->fetchColumn() === Verzeichnis::FASSUNG, 'Fassung 6 umgestellt, Einwilligung bleibt');
$ole = static fn(array $m, string $modul = 'fragebogen'): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '7101', 'vorname' => 'Ole', 'nachname' => 'Beispiel', 'geburtsdatum' => '1975-03-03']] + $m, $modul);
$ew = static fn(): array => Verzeichnis::einwilligungen(Verzeichnis::eintrag($pa));
check($ew()['email']['schriftlich'] && $ew()['sms'] === ['stand' => '', 'quelle' => '', 'zeit' => 0, 'wer' => '', 'schriftlich' => false], 'einwilligungen()');
check($ole(['einwilligung_sms' => 'ja'], 'telefon') === 'gleich' && $ole(['einwilligung_sms' => 'geschickt']) === 'gleich' && $ew()['sms']['stand'] === '', 'andere Module nie schriftlich; „geschickt“ gibt es nur für E-Mail');
check($ole(['einwilligung_sms' => 'ja', 'einw_quelle' => 'muendlich', 'wer' => 'Carla'], 'telefon') === 'ok' && $ew()['sms']['wer'] === 'Carla' && !$ew()['sms']['schriftlich'], 'mündlich');
check($ole(['einwilligung_sms' => 'ja', 'einwilligung_erinnerung' => 'nein', 'geprueft' => true], 'signatur') === 'ok' && $ew()['sms']['schriftlich'] && $ew()['erinnerung']['stand'] === 'nein' && $ew()['email']['schriftlich'], 'schriftlich ersetzt mündlich, „nein“ gilt');
check(Verzeichnis::eintrag($pa)['geprueft_quelle'] === 'signatur' && !Verzeichnis::pruefungFaellig(Verzeichnis::eintrag($pa)), 'geprüft');
check($ole(['einwilligung_sms' => 'ja', 'einw_quelle' => 'muendlich'], 'telefon') === 'gleich' && $ew()['sms']['quelle'] === 'signatur', 'mündlich ersetzt nie eine schriftliche');
check($ole(['geprueft' => true], 'telefon') === 'gleich' && $ole(['geprueft' => true]) === 'ok' && Verzeichnis::eintrag($pa)['geprueft_quelle'] === 'fragebogen', '„geprüft“ nur aus Fragebogen und Signatur, auch ohne sonstige Änderung');
check($ole(['einwilligung_sms' => 'nein'], 'telefon') === 'ok' && $ew()['sms']['stand'] === 'nein', '„nein“ gilt aus jedem Modul');
// Verspätete Antwort (Feld „zeit“ = wann der Patient geantwortet hat): Ein älteres „Ja“ hebt den Widerruf von eben nicht auf, ein späteres schon; „nein“ gilt immer
$p0 = (int)Verzeichnis::eintrag($pa)['geprueft'];
$ole(['einwilligung_sms' => 'ja', 'geprueft' => true, 'zeit' => time() - 3600], 'signatur');
check($ew()['sms']['stand'] === 'nein' && (int)Verzeichnis::eintrag($pa)['geprueft'] === $p0, 'älteres „Ja“ überschreibt den Widerruf nicht, „geprüft“ geht nie zurück: ' . json_encode($ew()['sms']));
check(str_contains(implode(' | ', array_column(Verzeichnis::verlauf($pa), 'text')), 'nicht übernommen, danach geändert'), 'und der Verlauf sagt es');
(new PDO('sqlite:' . Verzeichnis::datei()))->exec('UPDATE patienten SET einw_sms_zeit = einw_sms_zeit - 7200, herkunft = \'{}\' WHERE rid = ' . (int)$pa); Verzeichnis::zuruecksetzen();
check($ole(['einwilligung_sms' => 'ja', 'zeit' => time() - 3600], 'signatur') === 'ok' && $ew()['sms']['schriftlich'] && abs($ew()['sms']['zeit'] - time() + 3600) < 5, 'Widerruf war davor: „Ja“ gilt, mit der Zeit der Antwort');
// Nur bestätigt (Fragebogen): macht aus „mündlich“ „schriftlich“, hebt aber nie ein „Nein“ oder eine Rücknahme auf, egal wie spät die Antwort war
Verzeichnis::einwilligungSetzen($pa, '', 'hand', 'Carla', null, 'sms');
Verzeichnis::einwilligungSetzen($pa, 'ja', 'muendlich', 'Carla', null, 'sms');
check($ole(['einwilligung_sms' => 'ja', 'bestaetigt' => ['einwilligung_sms'], 'zeit' => time() + 5], 'fragebogen') === 'ok' && $ew()['sms']['schriftlich'], 'bestätigt: schriftlich');
$ole(['einwilligung_sms' => 'nein', 'zeit' => time() - 60], 'fragebogen');
check($ole(['einwilligung_sms' => 'ja', 'bestaetigt' => ['einwilligung_sms'], 'zeit' => time() + 5], 'fragebogen') === 'gleich' && $ew()['sms']['stand'] === 'nein', 'bestätigt: „Nein“ bleibt');
check($ole(['einwilligung_sms' => 'ja', 'bestaetigt' => ['einwilligung'], 'zeit' => time() + 5], 'fragebogen') === 'ok' && $ew()['sms']['stand'] === 'ja', 'bewusst beantwortet gilt');
check(Verzeichnis::bereit(), 'Verzeichnis lesbar');
$ole(['einwilligung_sms' => 'nein', 'zeit' => time() + 86400], 'telefon');
check($ew()['sms']['stand'] === 'nein' && $ew()['sms']['zeit'] <= time(), '„nein“ gilt, nie mit einer Zeit in der Zukunft');
$texte = implode(' | ', array_column(Verzeichnis::verlauf($pa), 'text'));
check(str_contains($texte, 'Nachrichten per SMS') && str_contains($texte, 'Erinnerungen abgelehnt') && str_contains($texte, 'Daten geprüft') && !str_contains($texte, 'example.org'), 'Verlauf: ' . $texte);
// Intervall frei bis 5 Jahre
check(Verzeichnis::pruefMonate() === 12, 'Vorgabe 12 Monate');
$e = Verzeichnis::eintrag($pa); $t = (int)$e['geprueft'];
check(!Verzeichnis::pruefungFaellig($e, strtotime('+11 months', $t)) && Verzeichnis::pruefungFaellig($e, strtotime('+13 months', $t)) && Verzeichnis::pruefungFaellig(['geprueft' => 0]), 'fällig nach einem Jahr oder nie geprüft');
Verzeichnis::pruefungSpeichern('5', 'jahre'); check(Verzeichnis::pruefMonate() === 60, '5 Jahre');
Verzeichnis::pruefungSpeichern('7', 'monate'); check(Verzeichnis::pruefMonate() === 7, '7 Monate');
foreach ([['61', 'monate'], ['6', 'jahre'], ['x', 'monate'], ['-1', 'jahre'], ['1', 'tage']] as [$z, $eh]) { $ging = true; try { Verzeichnis::pruefungSpeichern($z, $eh); } catch (InvalidArgumentException) { $ging = false; } check(!$ging, "abgelehnt: $z $eh"); }
Verzeichnis::pruefungSpeichern('', 'nie'); check(Verzeichnis::pruefMonate() === 0 && !Verzeichnis::pruefungFaellig(['geprueft' => 0]), 'nie');
// Privat: nur ausdrücklich, bleibt beim Speichern und beim erneuten Einlesen, Filter
check($ole(['versicherung' => 'privat']) === 'ok' && $ole(['versicherung' => 'privat']) === 'gleich' && $ole(['versicherung' => 'quatsch']) === 'gleich' && Verzeichnis::eintrag($pa)['versicherung'] === 'privat', 'privat gemeldet');
check($ole(['versicherung' => 'gesetzlich']) === 'gleich' && Verzeichnis::eintrag($pa)['versicherung'] === 'privat', '„gesetzlich“ aus einem Bogen nimmt „Privat“ nie weg');
Verzeichnis::speichern($pa, ['nummer' => '7101', 'vorname' => 'Ole', 'nachname' => 'Beispiel', 'geburt' => '03.03.1975', 'email' => 'ole@example.org'], 'patient', 'Test');
Verzeichnis::importAblegen($csv([$zeile('7101', 'Ole', 'Beispiel', '03.03.1975', '', '0170 9998887')]));
Verzeichnis::abgleich(true, 't2med');
check(str_contains((string)json_encode(Verzeichnis::eintrag($pa)), '9998887') && $ew()['email']['schriftlich'] && (int)Verzeichnis::eintrag($pa)['geprueft'] === $t, 'erneutes Einlesen: Nummer neu, Einwilligungen und Prüfung bleiben');
check(Verzeichnis::eintrag($pa)['versicherung'] === 'privat' && array_column(Verzeichnis::liste('patient', '', '', 50, 'privat'), 'rid') === [$pa] && Verzeichnis::zahlen()['privat'] === 1, 'Filter „Privat“');
$s = $b->get('/verwaltung/patienten?id=' . $pa)->body;
check(str_contains($s, 'data-pk-ohne="offen notiz uebersicht einwilligung anrufen sms auskunft"') && str_contains($s, 'name="einw_sms"') && str_contains($s, 'name="einw_erinnerung"') && !str_contains($s, 'pk-privat') && str_contains($s, 'Daten geprüft') && str_contains($s, 'filter=privat'), 'Seite des Patienten');
Verzeichnis::versicherungSetzen($pa, '', 'Test');
check($ole(['versicherung' => 'gesetzlich']) === 'ok' && Verzeichnis::eintrag($pa)['versicherung'] === 'gesetzlich' && $ole(['versicherung' => 'privat']) === 'ok' && Verzeichnis::eintrag($pa)['versicherung'] === 'privat', 'leer → gesetzlich → privat');
// Als Einstellung im Formular des Patienten (Wunsch des Nutzers 22.12.2026)
$vsForm = ['aktion' => 'speichern', 'art' => 'patient', 'rid' => (string)$pa, 'nummer' => '7101', 'vorname' => 'Ole', 'nachname' => 'Beispiel', 'geburt' => '03.03.1975', 'email' => 'ole@example.org'];
$vsAn = static fn(string $html): string => preg_match('/name="versicherung" value="([a-z]*)"[^>]*checked/', $html, $m) === 1 ? $m[1] : '?';
check($vsAn($b->get('/verwaltung/patienten?id=' . $pa)->body) === 'privat', 'Formular zeigt die Versicherung');
$b->post('/verwaltung/patienten', $vsForm + ['versicherung' => 'gesetzlich']);
$s = $b->get('/verwaltung/patienten?id=' . $pa)->body;
check(Verzeichnis::eintrag($pa)['versicherung'] === 'gesetzlich' && $vsAn($s) === 'gesetzlich' && Verzeichnis::herkunft(Verzeichnis::eintrag($pa))['versicherung'][0] === 'hand', 'von Hand auf „Gesetzlich“');
$b->post('/verwaltung/patienten', $vsForm + ['versicherung' => 'quatsch']);
check(Verzeichnis::eintrag($pa)['versicherung'] === 'gesetzlich', 'Unbekanntes ändert nichts');
$b->post('/verwaltung/patienten', $vsForm + ['versicherung' => '']);
check(Verzeichnis::eintrag($pa)['versicherung'] === '' && $ole(['versicherung' => 'privat']) === 'ok' && Verzeichnis::eintrag($pa)['versicherung'] === 'privat', '„Nicht festgelegt“: die Antwort des Patienten füllt es');
// Liste der Privatpatienten: setzt nur die Marke, nach Vorschau; die Patientennummer genügt, ein anderes Geburtsdatum wird ausgelassen
$pl = [];
foreach (['7301' => ['Ada', 'gesetzlich'], '7302' => ['Bea', ''], '7303' => ['Cem', 'privat'], '7304' => ['Dan', '']] as $nr => [$vor, $vs])
    $pl[$nr] = Verzeichnis::speichern(0, ['nummer' => (string)$nr, 'vorname' => $vor, 'nachname' => 'Listenprobe', 'geburt' => '01.01.1970', 'email' => strtolower($vor) . '@example.org', 'versicherung' => $vs], 'patient', 'Test');
$vorPl = array_map(static fn($r) => Verzeichnis::eintrag($r), $pl);
$privatListe = "Patientennummer;Vorname;Nachname;Geburtsdatum\n7301;Ada;Listenprobe;01.01.1970\n7302;Anders;Geschrieben;\n7303;Cem;Listenprobe;01.01.1970\n7304;Dan;Listenprobe;02.02.1980\n7999;Neu;Unbekannt;01.01.1990\n";
$ging = true; try { Verzeichnis::importAblegen($privatListe); } catch (InvalidArgumentException) { $ging = false; } check(!$ging, 'als ganze Patientenliste abgelehnt (Telefonspalten fehlen)');
$t = $b->req('POST', '/verwaltung/patienten/privat?von=0&gesamt=5', [], ['x-praxisherz-csrf' => $b->csrf, 'content-type' => 'application/octet-stream']);
check($t->status === 422 && $b->req('POST', '/verwaltung/patienten/privat?von=0&gesamt=5', [], [])->status === 403, 'eigene Route, nur mit CSRF');
check(Verzeichnis::importAblegen($privatListe, 'privat') === 5 && (Verzeichnis::importArt() === 'privat'), 'gelesen');
$ging = true; try { Verzeichnis::abgleich(true); } catch (InvalidArgumentException) { $ging = false; } check(!$ging && Verzeichnis::importOffen(), 'nie als ganze Patientenliste anwendbar');
$p = Verzeichnis::versListe();
check([$p['zeilen'], $p['neu'], $p['geaendert'], $p['schon'], $p['andere'], $p['fehlen'], $p['privat']] === [5, 1, ['gesetzlich' => 1], 1, 1, 1, 0] && $p['sonst'] >= 1 && $p['liste']['andere'][0]['nummer'] === '7304' && $p['liste']['fehlen'][0]['nummer'] === '7999', 'Vorschau: ' . json_encode($p));
$s = $b->get('/verwaltung/patienten?ansicht=pruefen')->body;
check(str_contains($s, 'Noch ist nichts geändert') && str_contains($s, '2 Patienten als „Privat“ markieren') && !str_contains($s, 'value="import-anwenden"') && Verzeichnis::eintrag($pl['7301'])['versicherung'] === 'gesetzlich', 'Seite zeigt die Vorschau');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'versliste-anwenden']);
check($r->status === 303 && str_contains($b->follow()->body, '2 Patienten sind jetzt als „Privat“ markiert.') && !Verzeichnis::importOffen(), 'angewendet');
check(array_map(static fn($r) => Verzeichnis::eintrag($r)['versicherung'], $pl) === ['7301' => 'privat', '7302' => 'privat', '7303' => 'privat', '7304' => ''] && Verzeichnis::nachPatientennummer('7999') === null, 'nur passende markiert, niemand angelegt');
$n = Verzeichnis::eintrag($pl['7302']);
check([$n['vorname'], $n['nachname'], $n['email'], $n['quelle'], $n['t2stand']] === [$vorPl['7302']['vorname'], 'Listenprobe', 'bea@example.org', $vorPl['7302']['quelle'], $vorPl['7302']['t2stand']] && Verzeichnis::herkunft($n)['versicherung'][0] === 't2med'
    && str_contains(Verzeichnis::verlauf($pl['7302'])[0]['text'], 'Liste der Privatpatienten'), 'sonst nichts geändert, mit Verlauf');
check($b->post('/verwaltung/patienten', ['aktion' => 'versliste-anwenden'])->status === 422, 'zweites Mal: keine Liste');
Verzeichnis::importAblegen("Patientennummer\n7304\n", 'privat');
check(Verzeichnis::versListe(true, 'Test')['neu'] === 1 && Verzeichnis::eintrag($pl['7304'])['versicherung'] === 'privat', 'die Patientennummer allein genügt');
// Dasselbe für HZV (Wunsch des Nutzers 23.12.2026): „Gesetzlich“ wird HZV, „Privat“ bleibt und wird gemeldet
Verzeichnis::versicherungSetzen($pl['7301'], 'gesetzlich', 'Test'); Verzeichnis::versicherungSetzen($pl['7302'], '', 'Test');
check($b->req('POST', '/verwaltung/patienten/hzv?von=0&gesamt=5', [], ['x-praxisherz-csrf' => $b->csrf, 'content-type' => 'application/octet-stream'])->status === 422, 'Route für HZV');
Verzeichnis::importAblegen("Patientennummer;Geburtsdatum\n7301;01.01.1970\n7302;\n7303;01.01.1970\n7998;\n", 'hzv');
$s = $b->get('/verwaltung/patienten?ansicht=pruefen')->body;
check(str_contains($s, 'HZV-Patienten markieren') && str_contains($s, '2 Patienten als „HZV“ markieren') && str_contains($s, 'hier „Privat“'), 'Vorschau HZV');
$b->post('/verwaltung/patienten', ['aktion' => 'versliste-anwenden']);
check(str_contains($b->follow()->body, '2 Patienten sind jetzt als „HZV“ markiert.') && array_map(static fn($r) => Verzeichnis::eintrag($r)['versicherung'], $pl) === ['7301' => 'hzv', '7302' => 'hzv', '7303' => 'privat', '7304' => 'privat'],
    'HZV gesetzt, Privat bleibt');
check(Verzeichnis::zahlen()['hzv'] === 2 && str_contains(Verzeichnis::verlauf($pl['7301'])[0]['text'], 'Liste der HZV-Patienten') && !Verzeichnis::abrechnungGefragt(Verzeichnis::eintrag($pl['7301'])), 'Filter HZV, Verlauf, keine PVS-Frage');
foreach ($pl as $r) Verzeichnis::entfernen($r, 'Test');
check(substr_count($b->get('/verwaltung/patienten?ansicht=einlesen')->body, 'data-vz-ablage') === 3, 'drei Flächen zum Hochladen');
$vsNeu = Verzeichnis::speichern(0, ['nummer' => '7199', 'vorname' => 'Nele', 'nachname' => 'Neuprobe', 'geburt' => '04.04.1980', 'versicherung' => 'privat'], 'patient', 'Test');
check(Verzeichnis::eintrag($vsNeu)['versicherung'] === 'privat', 'schon beim Anlegen'); Verzeichnis::entfernen($vsNeu, 'Test');
Verzeichnis::versicherungSetzen($pa, '', 'Test');
$b->post('/verwaltung/patienten', ['aktion' => 'einwilligung', 'rid' => (string)$pa, 'fuer' => 'erinnerung', 'stand' => 'ja', 'quelle' => 'muendlich']);
// Karte „Wünsche und Einwilligungen“: gespeichert wird nur, was auf der Seite geändert wurde; E-Mail neu gewählt = mündliche Zustimmung
$wk = Verzeichnis::speichern(0, ['nummer' => '7401', 'vorname' => 'Kim', 'nachname' => 'Kartenprobe', 'geburt' => '01.01.1970', 'email' => 'kim@example.org', 'tel' => ['0170 5550199']], 'patient', 'Test');
$wf = ['aktion' => 'speichern', 'art' => 'patient', 'rid' => (string)$wk, 'nummer' => '7401', 'vorname' => 'Kim', 'nachname' => 'Kartenprobe', 'geburt' => '01.01.1970', 'email' => 'kim@example.org', 'tel' => ['0170 5550199'],
    'vorher_rechnung' => '', 'vorher_dokumente' => '', 'vorher_passwort' => '', 'rechnung' => '', 'dokumente' => '', 'passwort' => '', 'vorher_einw_sms' => '', 'vorher_einw_erinnerung' => '', 'einw_sms' => '', 'einw_erinnerung' => ''];
$we = static fn(): array => Verzeichnis::einwilligungen(Verzeichnis::eintrag($wk));
Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '7401'], 'einwilligung_sms' => 'nein', 'rechnung' => 'postdup'], 'fragebogen');
$b->post('/verwaltung/patienten', $wf);
check($we()['sms']['stand'] === 'nein' && Verzeichnis::eintrag($wk)['rechnung'] === 'postdup' && $we()['email']['stand'] === '', 'die Antwort von eben bleibt, unverändert Gespeichertes setzt nichts');
$b->post('/verwaltung/patienten', ['dokumente' => 'mail', 'passwort' => 'geb', 'einw_erinnerung' => 'ja'] + $wf);
check([Verzeichnis::eintrag($wk)['dokumente'], Verzeichnis::eintrag($wk)['passwort'], $we()['email']['stand'], $we()['email']['quelle'], $we()['erinnerung']['stand'], $we()['erinnerung']['wer']] === ['mail', 'geb', 'ja', 'muendlich', 'ja', 'Carla']
    && !Verzeichnis::ohneRueckfrage(Verzeichnis::eintrag($wk)), 'Dokumente per E-Mail = mündlich erlaubt: ' . json_encode($we()));
$b->post('/verwaltung/patienten', ['alles' => '1'] + $wf);
check($we()['sms']['stand'] === 'nein' && str_contains($b->get('/verwaltung/patienten?id=' . $wk)->body, 'Hier ist nichts mehr offen') === false, 'mündlich hebt kein Nein auf');
Verzeichnis::entfernen($wk, 'Test');
check($ew()['erinnerung']['stand'] === 'ja' && $ew()['email']['schriftlich'], 'Erinnerung von Hand, E-Mail unberührt');
check($b->post('/verwaltung/patienten', ['aktion' => 'einwilligung', 'rid' => (string)$pa, 'fuer' => 'einw', 'stand' => 'ja', 'quelle' => 'muendlich'])->status === 422, 'unbekannte Art');
check($b->post('/verwaltung/patienten', ['aktion' => 'geprueft', 'rid' => (string)$pa])->status === 303 && Verzeichnis::eintrag($pa)['geprueft_quelle'] === 'hand', 'von Hand geprüft');
check($b->post('/verwaltung/patienten', ['aktion' => 'pruefung', 'zahl' => '2', 'einheit' => 'jahre'])->status === 303 && Verzeichnis::pruefMonate() === 24
    && preg_match('/name="zahl"[^>]*value="2"/', $b->get('/verwaltung/patienten?ansicht=einstellungen')->body) === 1, 'Intervall über die Seite');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'pruefung', 'zahl' => '9', 'einheit' => 'jahre']);
check($r->status === 422 && str_contains($r->body, 'id="pruefung"') && Verzeichnis::pruefMonate() === 24, 'zu lang: Fehler auf der Seite der Einstellungen');

// ---- Fassung 9: Geschlecht -----------------------------------------------------------------------------------------------------------
foreach (['m' => 'male', 'M' => 'male', 'Männlich' => 'male', 'MÄNNLICH' => 'male', 'Mann' => 'male', 'male' => 'male', 'w' => 'female', 'f' => 'female', ' weiblich ' => 'female', 'Frau' => 'female', 'Female' => 'female', 'W.' => 'female',
    'd' => 'other', 'Divers' => 'other', 'x' => 'other', 'unbestimmt' => 'other', 'unbekannt' => '', '' => '', '?' => '', 'Herr' => '', '1' => '', 'Mai' => ''] as $roh => $soll)
    check(Verzeichnis::geschlecht((string)$roh) === $soll, "Geschlecht „{$roh}“: " . Verzeichnis::geschlecht((string)$roh));
check($l6['zeilen'][4719]['geschlecht'] === 'female', 'Spalte „Geschlecht“ der Liste aus T2med');
$gl = static function (array $z, bool $spalte = true): array {
    Verzeichnis::importAblegen('Patientennummer;Anrede;Vorname;Nachname;Geburtsdatum;' . ($spalte ? 'Geschlecht;' : '') . "Telefon (Privat)\n" . implode("\n", $z) . "\n");
    return Verzeichnis::abgleich();
};
$ges = static fn(string $nr): string => (string)Verzeichnis::nachPatientennummer($nr)['geschlecht'];
// Liste ohne die Spalte: geht wie bisher, nichts aus Anrede oder Vornamen geraten
$v = $gl(['8101;Frau;Pia;Probe;01.01.1990;030 1234501', '8102;Herr;Udo;Probe;02.02.1980;030 1234502', '8103;;Kim;Probe;03.03.1970;030 1234503'], false);
check($v['geschlecht_spalte'] === false && $v['mit_geschlecht'] === 0 && $v['neu'] === 3, 'ohne Spalte: ' . json_encode($v));
Verzeichnis::abgleich(true);
check([$ges('8101'), $ges('8102'), $ges('8103')] === ['', '', ''], 'nie geraten');
// Datei der Fassung 8: Lesen allein sieht kein Verzeichnis, die Basis stellt um und behält alles
$alt = new PDO('sqlite:' . Verzeichnis::datei());
$alt->exec('ALTER TABLE patienten DROP COLUMN geschlecht; ALTER TABLE imp DROP COLUMN geschlecht; PRAGMA user_version = 8'); $alt = null;
$vorher = Verzeichnis::stand()['patienten'];
Verzeichnis::zuruecksetzen(); Verzeichnis::$nurLesen = true;
check(Verzeichnis::finden('8101', '', '', '') === null, 'Module: Datei der Fassung 8 gilt bis zur Umstellung als kein Verzeichnis');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
check($ges('8101') === '' && Verzeichnis::stand()['patienten'] === $vorher && (int)(new PDO('sqlite:' . Verzeichnis::datei()))->query('PRAGMA user_version')->fetchColumn() === Verzeichnis::FASSUNG, 'Fassung 8 umgestellt, alles bleibt');
// Nur das Geschlecht fehlt: nie ein Konflikt, auch nicht bei von Hand Geänderten und von Hand Angelegten
$udo = (int)Verzeichnis::nachPatientennummer('8102')['rid'];
Verzeichnis::speichern($udo, ['nummer' => '8102', 'vorname' => 'Udo', 'nachname' => 'Probe', 'geburt' => '02.02.1980', 'tel' => ['030 1234502', '0170 5550199']], 'patient', 'Test');
$eva = Verzeichnis::speichern(0, ['nummer' => '8104', 'vorname' => 'Eva', 'nachname' => 'Hand', 'geburt' => '04.04.1964', 'tel' => ['030 1234504']], 'patient', 'Test');
$drei = ['8101;Frau;Pia;Probe;01.01.1990;W;030 1234501', '8102;Herr;Udo;Probe;02.02.1980;männlich;030 1234502', '8103;;Kim;Probe;03.03.1970;unbekannt;030 1234503', '8104;Frau;Eva;Hand;04.04.1964;weiblich;030 1234504'];
$v = $gl($drei);
check($v['geschlecht_spalte'] && $v['mit_geschlecht'] === 3 && [$v['neu'], $v['gleich'], $v['geaendert'], $v['abweichend']] === [0, 4, 0, 0], 'nur das Geschlecht ist neu: nichts zu fragen: ' . json_encode($v));
$s = $ab->get('/verwaltung/patienten?ansicht=pruefen')->body;
check(str_contains($s, '>3</span></td><td>mit Geschlecht</td>') && !str_contains($s, 'keine Spalte „Geschlecht“'), 'Vorschau nennt die Zahl');
Verzeichnis::abgleich(true, 't2med');
check([$ges('8101'), $ges('8102'), $ges('8103'), $ges('8104')] === ['female', 'male', '', 'female'] && (int)Verzeichnis::eintrag($udo)['hand'] === 1 && count(Verzeichnis::eintrag($udo)['nummern']) === 2, 'still ergänzt, eigene Änderungen bleiben');
check(!isset(Verzeichnis::herkunft(Verzeichnis::eintrag($eva))['geschlecht']) && !str_contains((string)json_encode(Verzeichnis::verlauf($udo), JSON_UNESCAPED_UNICODE), 'Geschlecht'), 'kein Vermerk beim Einlesen');
// Leeres in T2med löscht nichts; ein anderer Wert aus T2med gilt, von Hand gewähltes bleibt
$v = $gl(['8101;;Pia;Probe;01.01.1990;;030 1234501', '8102;;Udo;Probe;02.02.1980;d;030 1234502']);
check($v['abweichend'] === 0 && $v['mit_geschlecht'] === 1, 'leer');
Verzeichnis::abgleich(true, 't2med');
check($ges('8101') === 'female' && $ges('8102') === 'other', 'leeres löscht nie, T2med ändert sein eigenes');
$felder = ['nummer' => '8102', 'vorname' => 'Udo', 'nachname' => 'Probe', 'geburt' => '02.02.1980', 'tel' => ['030 1234502']];
Verzeichnis::speichern($udo, $felder + ['geschlecht' => 'male'], 'patient', 'Test');
check(Verzeichnis::herkunft(Verzeichnis::eintrag($udo))['geschlecht'][0] === 'hand' && str_contains(Verzeichnis::verlauf($udo)[0]['text'], 'Geschlecht') && !str_contains(json_encode(Verzeichnis::verlauf($udo)), 'male'), 'von Hand: Herkunft und Verlauf ohne Wert');
Verzeichnis::speichern($udo, $felder, 'patient', 'Test');
check($ges('8102') === 'male', 'Formular ohne das Feld ändert nichts');
foreach (['t2med', 'beide', 'hand'] as $wahl) { Verzeichnis::speichern($udo, $felder, 'patient', 'Test'); $v = $gl(['8102;;Udo;Probe-' . $wahl . ';02.02.1980;w;030 1234502']); check($v['abweichend'] === 1 && !str_contains((string)json_encode($v['beispiele']), 'female'), 'Konflikt nur wegen des Namens'); Verzeichnis::abgleich(true, $wahl); check($ges('8102') === 'male', "von Hand gewählt bleibt ($wahl)"); }
Verzeichnis::speichern($udo, $felder + ['geschlecht' => ''], 'patient', 'Test');
$gl(['8102;;Udo;Probe;02.02.1980;w;030 1234502']); Verzeichnis::abgleich(true, 't2med');
check($ges('8102') === 'female', 'zurück auf „Unbekannt“: T2med darf wieder füllen');
wirft(fn() => Verzeichnis::speichern($udo, $felder + ['geschlecht' => 'x'], 'patient'), 'fremder Wert', 'Ungültige Auswahl');
// Nummer hier an jemand anderen vergeben und die eigene Fassung behalten: dessen Geschlecht kommt nicht mit
$anders = Verzeichnis::speichern(0, ['nummer' => '8105', 'vorname' => 'Ada', 'nachname' => 'Anders', 'geburt' => '05.05.1955'], 'patient', 'Test');
$gl(['8105;;Bert;Fremd;06.06.1966;m;030 1234505']); Verzeichnis::abgleich(true, 'hand');
check($ges('8105') === '', 'andere Person hinter der Nummer');
// … und mit „T2med übernehmen“ gilt das von Hand gewählte der früheren Person nicht weiter, auch wenn T2med keins kennt
$ada = ['nummer' => '8105', 'vorname' => 'Ada', 'nachname' => 'Anders', 'geburt' => '05.05.1955', 'geschlecht' => 'female'];
foreach ([["m", "t2med", "male", "15"], ["", "beide", "", "25"]] as [$g, $wahl, $soll, $tel]) {
    Verzeichnis::speichern($anders, $ada, 'patient', 'Test');
    $gl(["8105;;Bert;Fremd;06.06.1966;$g;030 12345$tel"]); Verzeichnis::abgleich(true, $wahl);
    check($ges('8105') === $soll && Verzeichnis::nachPatientennummer('8105')['nachname'] === 'Fremd' && !isset(Verzeichnis::herkunft(Verzeichnis::nachPatientennummer('8105'))['geschlecht']), "andere Person übernommen ($wahl): " . $ges('8105'));
    $anders = (int)Verzeichnis::nachPatientennummer('8105')['rid'];
}
// Dieselbe Person mit hier berichtigtem Geburtsdatum: wird ergänzt; von Hand gewähltes bleibt auch, wenn T2med das Geburtsdatum ändert
$gl(['8106;;Ina;Datum;02.02.1980;;030 1234506']); Verzeichnis::abgleich(true, 't2med');
$ina = (int)Verzeichnis::nachPatientennummer('8106')['rid'];
$inaF = ['nummer' => '8106', 'vorname' => 'Ina', 'nachname' => 'Datum', 'geburt' => '02.02.1981', 'tel' => ['030 1234506']];
Verzeichnis::speichern($ina, $inaF, 'patient', 'Test');
$gl(['8106;;Ina;Datum;02.02.1980;w;030 1234506']); Verzeichnis::abgleich(true, 'hand');
check($ges('8106') === 'female' && Verzeichnis::eintrag($ina)['geburt'] === '1981-02-02', 'Geburtsdatum hier berichtigt: trotzdem ergänzt');
Verzeichnis::speichern($ina, ['geschlecht' => 'other'] + $inaF, 'patient', 'Test');
$gl(['8106;;Ina;Datum;03.02.1980;w;030 1234506']); Verzeichnis::abgleich(true, 't2med');
check($ges('8106') === 'other' && Verzeichnis::eintrag($ina)['geburt'] === '1980-02-03', 'gleicher Name, neues Geburtsdatum: von Hand gewähltes bleibt');
// Zwei Prozesse stellen eine Datei der Fassung 8 gleichzeitig um: Der zweite wartet und findet sie fertig vor (früher „duplicate column name“)
$gleich = sys_get_temp_dir() . '/ph-gleich-' . bin2hex(random_bytes(4)); mkdir($gleich, 0700);
Verzeichnis::zuruecksetzen(); copy(Verzeichnis::datei(), "$gleich/patienten.sqlite");
$alt = new PDO("sqlite:$gleich/patienten.sqlite");
$alt->exec('ALTER TABLE patienten DROP COLUMN geschlecht; ALTER TABLE imp DROP COLUMN geschlecht; PRAGMA user_version = 8');
$alt->exec('BEGIN IMMEDIATE');
$code = 'require $argv[1]; Praxisherz\\Core\\Verzeichnis::$ordner = $argv[2]; echo Praxisherz\\Core\\Verzeichnis::finden("8106", "", "", "")["vorname"];';
$p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', $code, '--', dirname(__DIR__, 2) . '/core/php/bootstrap.php', $gleich], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
usleep(1500000);
check(proc_get_status($p)['running'], 'der zweite wartet');
$alt->exec("ALTER TABLE patienten ADD COLUMN geschlecht TEXT NOT NULL DEFAULT ''; ALTER TABLE imp ADD COLUMN geschlecht TEXT NOT NULL DEFAULT ''; PRAGMA user_version = 9");
$alt->exec('COMMIT'); $alt = null;
$aus = stream_get_contents($rohre[1]) . stream_get_contents($rohre[2]); proc_close($p);
check($aus === 'Ina', 'gleichzeitig umgestellt: ' . $aus);
array_map('unlink', glob("$gleich/*") ?: []); rmdir($gleich);
// Meldungen: nur beim Anlegen mit den Angaben aus T2med
$gm = static fn(string $nr, array $mehr, string $g = 'female'): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => $nr, 'vorname' => 'Tea', 'nachname' => 'Meldung' . $nr, 'geburtsdatum' => '1991-01-01', 'geschlecht' => $g]] + $mehr, 'telefon');
check($gm('8201', ['anlegen' => true, 'nur_nummer' => true]) === 'neu' && $ges('8201') === 'female', 'Aufruf aus T2med legt mit Geschlecht an');
check($gm('8201', ['anlegen' => true, 'nur_nummer' => true], 'male') === 'gleich' && $ges('8201') === 'female' && $gm('8202', ['anlegen' => true]) === 'neu' && $ges('8202') === '', 'sonst meldet kein Modul das Geschlecht');
// Weitergabe
$wahlG = json_decode($b->get('/patienten/wahl?q=8201')->body, true)['treffer'][0];
check($wahlG === ['rid' => (int)Verzeichnis::nachPatientennummer('8201')['rid'], 'nummer' => '8201', 'vorname' => 'Tea', 'nachname' => 'Meldung8201', 'geburt' => '1991-01-01', 'geschlecht' => 'female'], 'Suche der Module: ' . json_encode($wahlG));
$tea = (int)Verzeichnis::nachPatientennummer('8201')['rid'];
$s = $b->get('/verwaltung/patienten?id=' . $tea)->body;
check(preg_match('/name="geschlecht" value="female" checked/', $s) === 1 && str_contains($s, 'weiblich') && str_contains($s, '&quot;geschlecht&quot;:&quot;female&quot;'), 'Seite: gezeigt und wählbar');
$r = $b->post('/verwaltung/patienten', ['aktion' => 'speichern', 'art' => 'patient', 'rid' => (string)$tea, 'nummer' => '8201', 'vorname' => 'Tea', 'nachname' => 'Meldung8201', 'geburt' => '01.01.1991', 'geschlecht' => 'other']);
check($r->status === 303 && $ges('8201') === 'other', 'über die Seite geändert');
check(str_contains($ab->get('/verwaltung/patienten?ansicht=einlesen')->body, 'Geburtsdatum, Geschlecht, „E-Mail“'), 'Text zum Einlesen nennt es');
$gl(['8101;;Pia;Probe;01.01.1990;030 1234501'], false);
check(str_contains($ab->get('/verwaltung/patienten?ansicht=pruefen')->body, 'keine Spalte „Geschlecht“'), 'Vorschau: Spalte fehlt');
Verzeichnis::importAbbrechen();

// ---- Fassung 9: Abrechnung über PVS (nur Privat, nie mündlich) ------------------------------------------------------------------------------
$pv = Verzeichnis::speichern(0, ['nummer' => '9101', 'vorname' => 'Uwe', 'nachname' => 'Beispiel', 'geburt' => '04.04.1964'], 'patient', 'Test');
$uwe = static fn(array $m, string $modul = 'fragebogen'): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '9101', 'vorname' => 'Uwe', 'nachname' => 'Beispiel', 'geburtsdatum' => '1964-04-04']] + $m, $modul);
$pe = static fn(): array => Verzeichnis::einwilligungen(Verzeichnis::eintrag($pv))['abrechnung'];
$seite = static fn(): string => $b->get('/verwaltung/patienten?id=' . $pv)->body;
check(!str_contains($seite(), 'Abrechnung über PVS') && !Verzeichnis::abrechnungGefragt(Verzeichnis::eintrag($pv)), 'nicht privat: kein Thema');
Verzeichnis::versicherungSetzen($pv, 'privat', 'Test');
$s = $seite();
check(str_contains($s, 'Abrechnung über PVS') && str_contains($s, 'Liegt unterschrieben vor') && str_contains($s, 'data-frage="Unterschrift liegt vor?"'), 'privat: Zeile mit Papier statt mündlich');
$setzen = static fn(string $stand, string $quelle = 'hand') => $b->post('/verwaltung/patienten', ['aktion' => 'einwilligung', 'rid' => (string)$pv, 'fuer' => 'abrechnung', 'stand' => $stand, 'quelle' => $quelle]);
check($setzen('ja', 'muendlich')->status === 422 && $pe()['stand'] === '', 'mündlich abgelehnt');
check($setzen('ja')->status === 303 && $pe()['stand'] === 'ja' && $pe()['quelle'] === 'hand' && str_contains($seite(), 'Liegt unterschrieben vor, seit'), 'Papier: ' . json_encode($pe()));
check($setzen('nein')->status === 303 && $pe()['stand'] === 'nein' && $setzen('')->status === 303 && $pe()['stand'] === '', 'abgelehnt, zurückgesetzt');
check($uwe(['einwilligung_abrechnung' => 'ja'], 'telefon') === 'gleich' && $uwe(['einwilligung_abrechnung' => 'ja', 'einw_quelle' => 'muendlich'], 'kasse') === 'gleich' && $pe()['stand'] === '', 'andere Module melden nie „ja“');
check($uwe(['einwilligung_abrechnung' => 'ja'], 'signatur') === 'ok' && $pe()['schriftlich'], 'vom Pad: schriftlich');
check($uwe(['einwilligung_abrechnung' => 'nein', 'zeit' => time() - 3600]) === 'gleich' && $pe()['stand'] === 'ja', 'ältere Antwort geht nie über einen neueren Stand');
Verzeichnis::versicherungSetzen($pv, 'gesetzlich', 'Test');
check($pe()['schriftlich'] && !str_contains($seite(), 'name="fuer" value="abrechnung"') && !str_contains($seite(), 'Liegt unterschrieben vor'), 'nicht mehr privat: Stand bleibt, wird nicht gezeigt');

// ---- Neue Patientennummer von Hand oder per GDT: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026) -----------------------------------------
$nn = static fn(string $nr, string $nach, bool $hand, string $geb = '1977-07-07', array $mehr = []): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => $nr, 'vorname' => 'Neo', 'nachname' => $nach, 'geburtsdatum' => $geb],
    'anlegen' => true, 'nur_nummer' => true, 'nur_neu' => true, 'hand' => $hand, 'wer' => 'Carla'] + $mehr, 'sono');
$vn = static fn(string $nr): ?array => Verzeichnis::nachPatientennummer($nr);
check($nn('9301', 'Gdt', false, mehr: ['email' => 'neo@example.org', 'handy' => '0171 5550100']) === 'neu' && $vn('9301')['email'] === 'neo@example.org' && $vn('9301')['handy'] === '+491715550100', 'GDT: angelegt mit Kontakt');
check($nn('9301', 'Gdt', false, mehr: ['email' => 'anders@example.org']) === 'gleich' && $vn('9301')['email'] === 'neo@example.org', 'schon da: nichts geändert');
check($nn('9301', 'Gdt', true, '1977-07-08') === 'nummer' && $nn('9302', 'Gdt', true) === 'andere' && $vn('9302') === null, 'von Hand vertippt: nichts angelegt');
check($nn('9302', 'Gdt', false) === 'neu' && $vn('9302')['rid'] !== $vn('9301')['rid'], 'GDT mit anderer Nummer: eigener Mensch');
$ohne = Verzeichnis::speichern(0, ['vorname' => 'Neo', 'nachname' => 'Ohne', 'geburt' => '07.07.1977'], 'patient', 'Test');
check($nn('9303', 'Ohne', false) === 'ohne-nummer' && $vn('9303') === null, 'GDT ordnet nie von selbst zu');
check($nn('9303', 'Ohne', true) === 'ergaenzt' && (int)$vn('9303')['rid'] === $ohne && str_contains((string)json_encode(Verzeichnis::verlauf($ohne), JSON_UNESCAPED_UNICODE), 'Patientennummer ergänzt'), 'von Hand: Nummer ergänzt');
// GDT-Auftrag zu einem vorhandenen Patienten: Telefon und E-Mail nur in leere Felder
$gdtM = static fn(array $mehr): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '991001', 'vorname' => 'Greta', 'nachname' => 'Ergänzt', 'geburtsdatum' => '1966-06-06'], 'anlegen' => true, 'nur_nummer' => true, 'nur_neu' => true, 'ergaenzen' => true] + $mehr, 'sono');
$gr = Verzeichnis::speichern(0, ['nummer' => '991001', 'vorname' => 'Greta', 'nachname' => 'Ergänzt', 'geburt' => '06.06.1966'], 'patient', 'Test');
check($gdtM(['email' => 'greta@example.org', 'handy' => '0171 5550111', 'telefon' => '030 5550112', 'rechnung' => 'mail']) === 'ok', 'ergänzt');
$ge = Verzeichnis::nachPatientennummer('991001');
check($ge['email'] === 'greta@example.org' && Verzeichnis::handy($ge['handy']) === Verzeichnis::handy('0171 5550111') && $ge['telefone'] === ['030 5550112'] && $ge['rechnung'] === '', 'leere Felder gefüllt, sonst nichts: ' . json_encode($ge));
check($gdtM(['email' => 'anders@example.org', 'handy' => '0171 5550999', 'telefon' => '030 5550999']) === 'gleich' && Verzeichnis::nachPatientennummer('991001')['email'] === 'greta@example.org', 'Vorhandenes bleibt');
Verzeichnis::speichern((int)$ge['rid'], ['nummer' => '991001', 'vorname' => 'Greta', 'nachname' => 'Ergänzt', 'geburt' => '06.06.1966', 'email' => '', 'handy' => '0171 5550111', 'tel' => ['030 5550112']], 'patient', 'Test');
check($gdtM(['email' => 'greta@example.org']) === 'gleich' && Verzeichnis::nachPatientennummer('991001')['email'] === '', 'von Hand geleert bleibt leer');
check(Verzeichnis::melden(['format' => 1, 'patient' => ['vorname' => 'Neo', 'nachname' => 'Leer', 'geburtsdatum' => '1977-07-07'], 'anlegen' => true, 'nur_nummer' => true, 'nur_neu' => true], 'sono') === 'nummer', 'ohne Nummer nie');
// ---- Knopf „Geri-Assessment“ in der Übersicht: nur mit Modul Fragebogen und dem Recht auf die Scores -----------------------------
$env = new Env();
$manifest = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules')), true);
$env->modules = Praxisherz\Core\Modules::fromArray(array_values(array_filter($manifest['modules'], static fn(array $m): bool => $m['module']['id'] === 'fragebogen')));
$env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
$env->auth = new Praxisherz\Core\Auth($env->db, $env->users, $env->audit, '192.0.2.10');
[$gid] = $env->user('gerda');
$env->users->setRoles($gid, ['MFA']);
Verzeichnis::$nurLesen = false;
$otto = Verzeichnis::speichern(0, ['vorname' => 'Otto', 'nachname' => 'Beispiel', 'geburt' => '03.03.1938', 'nummer' => '6100'], 'patient', 'Test');
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'gerda', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$geri = static fn(): string => $b->get('/verwaltung/patienten?id=' . $otto . '&ansicht=uebersicht')->body;
$env->db->query("INSERT INTO user_overrides (user_id, perm, allow) VALUES (?, 'fragebogen:scores', 0)", [$gid]);
$ohne = $geri();
check(str_contains($ohne, 'data-ph-uebersicht') && !str_contains($ohne, 'Geri-Assessment'), 'ohne Recht auf die Scores kein Knopf');
$env->db->query("DELETE FROM user_overrides WHERE user_id = ? AND perm = 'fragebogen:scores'", [$gid]);   // die MFA hat das Recht aus der Vorlage
check(str_contains($geri(), 'href="/fragebogen/scores?geri=1"') && str_contains($geri(), 'data-ph-oeffnet='), 'MFA ohne Einzeländerung: ein Klick ins Geri-Assessment, der Patient steht im Tab');

echo "patienten ok\n";
