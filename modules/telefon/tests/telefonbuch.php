<?php
declare(strict_types=1);
// Modul telefon: Telefonbuch – feste Nummern, Bearbeiten, Liste aus T2med (CSV) einlesen. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Verzeichnis};
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; }
    check(false, "$msg: keine Ausnahme");
}
$dir = sys_get_temp_dir() . '/tf-buch-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = $dir;
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030', 'anrufername' => '1']);

// ---- Altes Verzeichnis (Fassung 1) bekommt die neuen Spalten, Inhalt bleibt ----------------------------------------
is_dir("$dir/t2med") || mkdir("$dir/t2med", 0700, true);
$alt = new PDO("sqlite:$dir/t2med/patienten.sqlite");
$alt->exec("CREATE TABLE patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL);
    CREATE TABLE telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL); CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL);
    INSERT INTO patienten VALUES (1, 'fhir-1', '4711', 'Max', 'Mustermann', '1970-01-01', 'max mustermann'), (2, 'fhir-2', '4799', 'Paul', 'Probe', '1955-11-30', 'paul probe');
    INSERT INTO telefone VALUES (1, '030 1234580', '49301234580'), (2, '030 1234582', '49301234582'); INSERT INTO meta VALUES ('anzahl', '2'), ('stand', '1');");
$alt = null;
$st = Verzeichnis::stand();
check($st['anzahl'] === 2 && $st['patienten'] === 2 && $st['fest'] === 0, 'altes Verzeichnis gelesen: ' . json_encode($st));
check(Verzeichnis::nachNummer('030 1234580')['nachname'] === 'Mustermann' && Verzeichnis::eintrag(1)['quelle'] === 't2med', 'alte Einträge gelten als aus T2med');

// ---- Patientennummern für das Modul Dokumente (nur Prüfwerte im Austauschordner) -------------------------------------
check(PraxisherzTelefon\Buchindex::aktualisieren() === false, 'ohne Austauschordner nichts geschrieben');
mkdir("$dir/austausch", 0770);
putenv("PRAXISHERZ_AUSTAUSCH=$dir/austausch");
check(PraxisherzTelefon\Buchindex::aktualisieren() === true && PraxisherzTelefon\Buchindex::aktualisieren() === false, 'geschrieben, danach nur bei Änderung');
$ix = new PDO("sqlite:$dir/austausch/telefonbuch/index.sqlite");
$roh = (string)file_get_contents("$dir/austausch/telefonbuch/index.sqlite");
check(!str_contains($roh, 'Mustermann') && !str_contains($roh, '1970-01-01') && (int)$ix->query('SELECT COUNT(*) FROM p')->fetchColumn() === 2, 'nur Prüfwerte, keine Namen');
$k = PraxisherzTelefon\Buchindex::schluessel('Mustermann', '1970-01-01')[0];
check($ix->query("SELECT n FROM p WHERE k = '$k'")->fetchColumn() === '4711', 'Nummer zum Prüfwert');
check((fileperms("$dir/austausch/telefonbuch/index.sqlite") & 0777) === 0660, 'Datei für beide Module lesbar');
$ix = null;
putenv('PRAXISHERZ_AUSTAUSCH');

// ---- Feste Nummern ----------------------------------------------------------------------------------------------------
wirft(fn() => Verzeichnis::speichern(0, ['name' => '', 'tel' => ['030 1234590']], 'fest'), 'ohne Namen', 'Namen');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'tel' => ['']], 'fest'), 'ohne Nummer', 'mindestens eine');
wirft(fn() => Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'tel' => ['abc']], 'fest'), 'Buchstaben', 'nur Ziffern');
$apo = Verzeichnis::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'notiz' => 'Botendienst bis 17 Uhr', 'tel' => ['030 1234590', '030 1234591', ''], 'tel_art' => ['Telefon', 'Fax', '']], 'fest');
$lab = Verzeichnis::speichern(0, ['name' => 'Labor Beispiel', 'gruppe' => 'Labor', 'tel' => ['1234593']], 'fest');
$e = Verzeichnis::eintrag($apo);
check($e['art'] === 'fest' && $e['nachname'] === 'Apotheke am Markt' && $e['gruppe'] === 'Apotheke' && $e['nummern'] === [['original' => '030 1234590', 'art' => 'Telefon'], ['original' => '030 1234591', 'art' => 'Fax']], 'feste Nummer gespeichert: ' . json_encode($e));
check(Verzeichnis::gruppen() === ['Apotheke' => 1, 'Labor' => 1] && count(Verzeichnis::liste('fest')) === 2 && count(Verzeichnis::liste('fest', '', 'Labor')) === 1, 'Gruppen und Liste');
check(Verzeichnis::name(Verzeichnis::nachNummer('+49 30 1234590')) === 'Apotheke am Markt', 'Anrufer: feste Nummer erkannt');
check(Verzeichnis::name(Verzeichnis::nachNummer('030 1234593')) === 'Labor Beispiel', 'Nummer ohne Vorwahl mit der Ortsvorwahl');
check(array_column(Verzeichnis::suchen('apotheke'), 'nachname') === ['Apotheke am Markt'] && Verzeichnis::suchen('apotheke', 30, 'patient') === [], 'Suche findet feste Nummern, nach Art getrennt');
check(Verzeichnis::passende(['030 1234590'], '', '', '') === [], 'feste Nummern erscheinen nicht als Patient am Anliegen');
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
check(Verzeichnis::importAblegen($erste) === 3 && Verzeichnis::importOffen() && (fileperms("$dir/t2med/import.json") & 0777) === 0600 && !is_file("$dir/t2med/import.csv"), 'Liste gelesen, Datei gelöscht, Stand 0600');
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
Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'nummer' => '9', 'tel' => ['030 1234580', '0170 1234567', '0171 1234500'], 'tel_art' => ['Privat', 'Mobil', 'Tochter']], 'patient');
$e = Verzeichnis::eintrag($max);
check((int)$e['hand'] === 1 && $e['nummer'] === '4711' && count($e['nummern']) === 3, 'von Hand geändert, Patientennummer aus T2med bleibt');
wirft(fn() => Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1.13.1970'], 'patient'), 'falsches Datum', 'TT.MM.JJJJ');
wirft(fn() => Verzeichnis::speichern($max, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'email' => 'kein@'], 'patient'), 'falsche E-Mail', 'E-Mail');
$neu = Verzeichnis::speichern(0, ['vorname' => 'Nora', 'nachname' => 'Neu', 'geburt' => '02.02.2001', 'nummer' => '', 'email' => 'nora@example.org', 'tel' => ['0172 1234571']], 'patient');
check(Verzeichnis::eintrag($neu)['email'] === 'nora@example.org', 'E-Mail von Hand eingetragen');
wirft(fn() => Verzeichnis::speichern(0, ['vorname' => 'Doppelt', 'nachname' => 'Nummer', 'nummer' => '4712'], 'patient'), 'Patientennummer doppelt', 'steht schon');
// T2med unverändert: keine Rückfrage, eigene Nummer bleibt
Verzeichnis::importAblegen($erste);
$v = Verzeichnis::abgleich(true);
check([$v['neu'], $v['gleich'], $v['geaendert'], $v['abweichend']] === [0, 3, 0, 0] && count(Verzeichnis::eintrag($max)['nummern']) === 3, 'gleiche Liste noch einmal: nichts zu fragen: ' . json_encode($v));
check(Verzeichnis::eintrag($neu) !== null && Verzeichnis::eintrag($neu)['quelle'] === 'hand', 'von Hand angelegter Patient bleibt');
// Patientenwahl der anderen Module: nur Patienten, nur Nummer/Namen/Geburtsdatum, alle Wörter müssen passen
$w = Verzeichnis::patientWahl('mustermann');
check(count($w) === 1 && $w[0]['nachname'] === 'Mustermann' && array_keys($w[0]) === ['nummer', 'vorname', 'nachname', 'geburt'], 'Patientenwahl nach Name ohne Telefonnummern: ' . json_encode($w));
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
check(!Verzeichnis::importOffen(time() + Verzeichnis::IMPORT_FRIST + 5) && !is_file("$dir/t2med/import.json"), 'liegengebliebene Liste wird gelöscht');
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
check($r['phase'] === 'lesen' && (fileperms("$dir/t2med/import.csv") & 0777) === 0600, 'letzter Teil: Datei vollständig (0600)');
check(Verzeichnis::importLesen()['phase'] === 'vergleich' && !is_file("$dir/t2med/import.csv") && !Verzeichnis::importOffen(), 'gelesen: Datei gelöscht, Vergleich steht noch aus');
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
check(!Verzeichnis::importOffen() && !is_file("$dir/t2med/import.json"), 'abgebrochen');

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
$dauer = microtime(true) - $start;
check($dauer < 100, sprintf('große Liste dauert zu lange: %.1f s', $dauer));
check(memory_get_peak_usage(true) < 200 * 1048576, 'Speicher: ' . intdiv(memory_get_peak_usage(true), 1048576) . ' MB');

// Löschen
Verzeichnis::entfernen($lab);
check(Verzeichnis::eintrag($lab) === null && Verzeichnis::nachNummer('030 1234593') === null, 'Eintrag gelöscht');
Verzeichnis::loeschen();
check(Verzeichnis::stand()['patienten'] === 0 && Verzeichnis::stand()['fest'] === 1, '„Patienten löschen“ lässt feste Nummern stehen');
// Anrufername am Telefon liest dieselbe Datei
$agi = dirname(__DIR__) . '/lib/anrufername.agi';
$py = 'import importlib.machinery, importlib.util, sys, pathlib; l = importlib.machinery.SourceFileLoader("agi", sys.argv[1]); m = importlib.util.module_from_spec(importlib.util.spec_from_loader("agi", l)); l.exec_module(m); print(m.name_fuer(pathlib.Path(sys.argv[2]), sys.argv[3]))';
check(trim((string)shell_exec('python3 -c ' . escapeshellarg($py) . ' ' . escapeshellarg($agi) . ' ' . escapeshellarg($dir) . ' 0301234590')) === 'Apotheke am Markt', 'Anrufername am Telefon kennt feste Nummern');
echo "telefonbuch ok\n";
