<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Auskunftspersonen am Patienten (Praxis → Verzeichnis, „Wer darf Auskunft bekommen?“): Umstellung auf Fassung 12, Eintragen, Widerruf, unterschriebenes PDF,
// Auftrag ans Pad und Rückweg, Anrufernummern, Einlesen und Löschen, Seite, Patientenkarte, Rechte, CSRF. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auskunft, Auth, Modules, Request, Response, Users, Verzeichnis, Web};

function wirft(callable $f, string $msg, string $teil): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; }
    check(false, "$msg: keine Ausnahme");
}
$env = new Env();
$mods = $env->modules->all();
$m = $mods['kasse']; $m['module']['id'] = 'signatur'; $m['module']['name'] = 'Signatur'; $m['web']['path'] = '/signatur';
$m['rights'] = [['id' => 'vorgaenge', 'label' => 'Vorgänge'], ['id' => 'vorlagen', 'label' => 'Vorlagen']]; $m['starters'] = [['aktion' => 'signatur', 'label' => 'Signatur']];
$m['connections'] = [['id' => 'patienten', 'purpose' => 'Test']];
$mods['signatur'] = $m;
$env->modules = Modules::fromArray(array_values($mods));
$env->users = new Users($env->db, $env->secrets, $env->modules);
mkdir(Verzeichnis::$meldungen, 0700, true);
Auskunft::$ordner = $env->dir . '/platz-signatur';
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$heute = date('Y-m-d'); $de = static fn(int $tage): string => date('d.m.Y', strtotime("$tage days"));
$maxF = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'tel' => ['030 1234567']];
$max = Verzeichnis::speichern(0, $maxF, 'patient', 'Test');
$eva = Verzeichnis::speichern(0, ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '02.02.1950', 'tel' => ['0170 7654321']], 'patient', 'Test');
$ordner = Verzeichnis::auskunftOrdner();
$pdfs = static fn(): array => array_values(array_filter(scandir($ordner) ?: [], static fn(string $f): bool => str_ends_with($f, '.pdf')));
$pdf = static function (string $text = 'Auskunft') use ($env): string { $f = $env->dir . '/probe-' . bin2hex(random_bytes(4)) . '.pdf'; file_put_contents($f, "%PDF-1.4\n% $text\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"); return $f; };

// ---- Datei der Fassung 10: neue Tabelle, alles andere bleibt; der Auslöser nimmt die neuen Zeilen mit ----
Verzeichnis::notizSpeichern($max, 'hört schlecht', 'Anna');
$alt = new PDO('sqlite:' . Verzeichnis::datei());
$alt->exec('DROP TRIGGER patient_weg'); $alt->exec('DROP TABLE auskunft');
$alt->exec('CREATE TRIGGER patient_weg AFTER DELETE ON patienten BEGIN DELETE FROM notizen WHERE rid = OLD.rid; DELETE FROM verlauf WHERE rid = OLD.rid; END');
$alt->exec('PRAGMA user_version = 10'); $alt = null;
Verzeichnis::zuruecksetzen(); Verzeichnis::$nurLesen = true;
check(!Verzeichnis::bereit() && Verzeichnis::auskunftVon($max) === [] && Verzeichnis::auskunftZurNummer('0170 1112223') === [], 'Module lesen eine ältere Datei nicht');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
check(Verzeichnis::eintrag($max)['telefone'] === ['030 1234567'] && count(Verzeichnis::notizen($max)) === 1 && Verzeichnis::auskunftVon($max) === [], 'umgestellt');

// ---- Eintragen ----
$anna = ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '0170 1112223', 'umfang' => 'alles', 'notiz' => 'abends', 'ab' => '', 'bis' => ''];
$s = str_repeat('a', 32);
$a1 = Verzeichnis::auskunftSpeichern($max, 0, $anna + ['sendung' => $s], 'Carla');
check(Verzeichnis::auskunftSpeichern($max, 0, $anna + ['sendung' => $s], 'Carla') === $a1 && count(Verzeichnis::auskunftVon($max)) === 1, 'Doppelklick: eine Person');
$a = Verzeichnis::auskunftVon($max)[0];
check($a['wer'] === 'Ehefrau' && $a['stand'] === 'gilt' && $a['ab'] === $heute && $a['nachweis'] === '' && !$a['passt'] && $a['schluessel'] === '491701112223', 'Eintrag: ' . json_encode($a));
foreach ([[['name' => ' '], 'Namen'], [['art' => ''], 'Verhältnis'], [['art' => 'chef'], 'Verhältnis'], [['art' => 'andere', 'art_text' => ''], 'Andere'], [['umfang' => 'x'], 'Auswahl'], [['telefon' => 'abc'], 'Telefonnummer'],
    [['bis' => '32.01.2027'], 'TT.MM.JJJJ'], [['ab' => $de(5), 'bis' => $de(2)], 'liegt vor']] as [$anders, $teil]) wirft(static fn() => Verzeichnis::auskunftSpeichern($max, 0, $anders + $anna, 'Carla'), 'abgelehnt', $teil);
wirft(static fn() => Verzeichnis::auskunftSpeichern(9999, 0, $anna, 'Carla'), 'Patient fehlt', 'gibt es im Verzeichnis nicht mehr');
wirft(static fn() => Verzeichnis::auskunftSpeichern($eva, $a1, $anna, 'Carla'), 'Person eines anderen Patienten', 'gibt es nicht mehr');
$tom = Verzeichnis::auskunftSpeichern($max, 0, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '030 7778889', 'umfang' => 'termine', 'bis' => $de(30)], 'Carla');
$alt = Verzeichnis::auskunftSpeichern($max, 0, ['name' => 'Pflege Beispiel', 'art' => 'pflegedienst', 'telefon' => '030 5550001', 'ab' => $de(-90), 'bis' => $de(-1)], 'Carla');
$bald = Verzeichnis::auskunftSpeichern($max, 0, ['name' => 'Bea Bald', 'art' => 'betreuer', 'telefon' => '030 5550002', 'ab' => $de(3)], 'Carla');
check(array_column(Verzeichnis::auskunftVon($max), 'stand', 'name') === ['Anna Beispiel' => 'gilt', 'Tom Muster' => 'gilt', 'Bea Bald' => 'kuenftig', 'Pflege Beispiel' => 'abgelaufen'], 'gültige zuerst');
$v = implode(' | ', array_column(Verzeichnis::verlauf($max), 'text'));
check(str_contains($v, 'Auskunftsperson eingetragen') && !preg_match('/Anna|Tom|Beispiel|0170|Ehefrau|abends/', $v), 'Verlauf ohne Inhalte: ' . $v);

// ---- Anrufernummern: nur gültige, nie als Nummer des Patienten, mehrere Patienten bleiben mehrere ----
check(Verzeichnis::alleNachNummer('0170 1112223') === [] && Verzeichnis::nachNummer('+49 170 1112223') === null && Verzeichnis::suchen('0170 1112223') === [], 'die Nummer gehört nicht dem Patienten');
$z = Verzeichnis::auskunftZurNummer('+49 170 1112223');
check(count($z) === 1 && $z[0]['name'] === 'Anna Beispiel' && $z[0]['wer'] === 'Ehefrau' && $z[0]['rid'] === $max && $z[0]['patient']['nachname'] === 'Mustermann', 'ruft an für: ' . json_encode($z));
check(Verzeichnis::auskunftZurNummer('030 5550001') === [] && Verzeichnis::auskunftZurNummer('030 5550002') === [] && Verzeichnis::auskunftZurNummer('030 1234567') === [], 'abgelaufen, künftig, eigene Nummer: nichts');
Verzeichnis::auskunftSpeichern($eva, 0, ['name' => 'Anna Beispiel', 'art' => 'andere', 'art_text' => 'Schwester', 'telefon' => '0170-1112223'], 'Carla');
check(array_column(array_column(Verzeichnis::auskunftZurNummer('01701112223'), 'patient'), 'nachname') === ['Beispiel', 'Mustermann'], 'eine Person für zwei Patienten');
$zwei = Verzeichnis::auskunftSpeichern($eva, 0, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '0170 1112223', 'umfang' => 'termine'], 'Carla');
$z = Verzeichnis::auskunftZurNummer('0170 1112223');
check(count($z) === 2 && $z[0]['name'] === 'Anna Beispiel oder Tom Muster' && $z[0]['wer'] === '' && $z[0]['umfang'] === 'termine' && $z[1]['name'] === 'Anna Beispiel', 'zwei Personen eines Patienten mit derselben Nummer: beide genannt, engster Umfang');
Verzeichnis::auskunftLoeschen($eva, $zwei, 'Carla');
check(Verzeichnis::auskunftNummer($max, '0170 1112223') && Verzeichnis::auskunftNummer($max, '030 5550001') && !Verzeichnis::auskunftNummer($max, '030 1234567'), 'auch frühere Personen zählen');
$ich = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1940-04-01'];
check(Verzeichnis::melden(['format' => 1, 'patient' => $ich, 'handy' => '0170 1112223', 'telefon' => '030 7778889', 'wer' => 'Carla', 'kontakt_bestaetigt' => true], 'telefon') === 'gleich'
    && Verzeichnis::eintrag($max)['handy'] === '' && Verzeichnis::eintrag($max)['telefone'] === ['030 1234567'], 'Telefon trägt sie nie beim Patienten ein');
check(Verzeichnis::melden(['format' => 1, 'patient' => $ich, 'handy' => '0170 9998887'], 'telefon') === 'ungeprueft' && Verzeichnis::eintrag($max)['handy'] === '', 'neue Handynummer: nur mit Bestätigung');
check(Verzeichnis::melden(['format' => 1, 'patient' => $ich, 'handy' => '0170 9998887', 'kontakt_bestaetigt' => true], 'telefon') === 'ok', 'andere Nummern weiter');
// Das Stationshandy eines Heims und seine E-Mail-Adresse sind nie die des Patienten, auch wenn sie bei ihm eingetragen sind
$heimE = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => '', 'anschrift' => ''], 'fest', 'Anna');
Verzeichnis::bereichSpeichern($heimE, 0, ['name' => 'Wohnbereich 1', 'kurz' => 'WB 1', 'telefon' => '0171 4445556', 'fax' => ''], 'Anna');
check(Verzeichnis::melden(['format' => 1, 'patient' => $ich, 'handy' => '0171 4445556', 'telefon' => '0171 4445556', 'wer' => 'Carla', 'kontakt_bestaetigt' => true], 'telefon') === 'gleich', 'Anruf vom Stationshandy ändert nichts am Patienten');
$ichE = Verzeichnis::nachPatientennummer($ich['nummer']);
$fk = Verzeichnis::fremderKontakt($ichE, '+491714445556');
check($fk['fest'] && str_contains($fk['wem'], 'SH Beispiel') && Verzeichnis::fremderKontakt($ichE, 'Station@example.org')['fest'] && Verzeichnis::fremderKontakt($ichE, '0170 1112223') !== null && !Verzeichnis::fremderKontakt($ichE, '0170 1112223')['fest']
    && Verzeichnis::fremderKontakt($ichE, '0170 9998887') === null && Verzeichnis::fremderKontakt($ichE, 'ich@example.org') === null, 'wem ein Kontakt gehört: ' . json_encode($fk));
check($fk['satz'] === 'Die Handynummer gehört SH Beispiel WB 1, nicht dem Patienten.' && Verzeichnis::fremderKontakt([], 'station@example.org')['satz'] === 'Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten.'
    && Verzeichnis::fremderKontakt($ichE, '0170 1112223')['satz'] === 'Die Handynummer gehört auch Anna Beispiel.' && !Verzeichnis::fremderKontakt($ichE, '0170 1112223')['widerrufen'] && Verzeichnis::fremderKontakt([], '0170 1112223') === null, 'Satz für die Seite');
// Beim Patienten eingetragen: von selbst nie dorthin; Kasse und Dokumente machen das Ziel einer Nachricht nie zur Angabe des Patienten
foreach (['kasse', 'dokumente'] as $modul) check(Verzeichnis::melden(['format' => 1, 'patient' => $ich, 'handy' => '0171 4445556', 'email' => 'station@example.org'], $modul) === 'gleich', "$modul trägt das Heim nicht ein");
check(Verzeichnis::fremdeKontakte($ichE) === [] && Verzeichnis::eigenerKontakt($ichE) === ['email' => '', 'handy' => '+491709998887'], 'nur eigene Angaben: nichts zu zeigen');
// Familiennummer ohne Eintrag als Auskunftsperson und ein Heim ohne Handynummer: nichts zu fragen
$fam = Verzeichnis::speichern(0, ['nummer' => '4998', 'vorname' => 'Fritz', 'nachname' => 'Familie', 'geburt' => '01.01.2015', 'handy' => $ichE['handy']], 'patient', 'Test');
$nurFest = Verzeichnis::speichern(0, ['name' => 'Heim nur Festnetz', 'telefon' => '030 5559900', 'fax' => '', 'email_fest' => '', 'kim' => ''], 'fest', 'Test');
$famE = Verzeichnis::eintrag($fam);
check($famE['handy'] !== '' && Verzeichnis::fremderKontakt($famE, $famE['handy']) === null && Verzeichnis::fremdeKontakte($famE) === [] && Verzeichnis::eigenerKontakt($famE)['handy'] === $famE['handy']
    && Verzeichnis::fremderKontakt(Verzeichnis::eintrag($max), $famE['handy']) === null && Verzeichnis::fremderKontakt($famE, '') === null, 'gemeinsame Familiennummer blockiert nichts');
Verzeichnis::entfernen($fam); Verzeichnis::entfernen($nurFest);
$ohneHeim = Verzeichnis::eintrag($max);
Verzeichnis::speichern($max, ['handy' => '0171 4445556', 'email' => 'station@example.org', 'tel' => ['030 1234567', '0171 / 4445556', '0170 1112223', '0170 9998887'], 'tel_art' => ['Privat']] + $maxF, 'patient', 'Test');
$ichH = Verzeichnis::eintrag($max);
check(array_column(Verzeichnis::fremdeKontakte($ichH), 'fest', 'wert') === ['station@example.org' => true, '+491714445556' => true, '0170 1112223' => false], 'Hinweise: ' . json_encode(array_column(Verzeichnis::fremdeKontakte($ichH), 'wert')));
check(Verzeichnis::eigenerKontakt($ichH) === ['email' => '', 'handy' => '+491701112223'], 'die geteilte Nummer darf');
Verzeichnis::auskunftWiderrufen($max, $a1, 'Carla', '');
check(Verzeichnis::fremderKontakt($ichH, '0170 1112223')['widerrufen'] && !str_contains(Verzeichnis::fremderKontakt($ichH, '0170 1112223')['satz'], 'Anna') && Verzeichnis::eigenerKontakt($ichH)['handy'] === '+491709998887', 'widerrufen: die nächste eigene');
Verzeichnis::auskunftWiderrufen($max, $a1, 'Carla', '', true);
Verzeichnis::speichern($max, ['handy' => '0171 4445556', 'email' => 'station@example.org', 'tel' => ['030 1234567']] + $maxF, 'patient', 'Test');
wirft(static fn() => Verzeichnis::anfordern($max, 'Carla'), 'Fragebogen nur an den Patienten', 'gehört SH Beispiel');
wirft(static fn() => Verzeichnis::fremdenKontaktEntfernen($max, '030 1234567', 'Carla'), 'eigene Nummer bleibt', 'steht nicht mehr');
Verzeichnis::speichern($max, ['handy' => '0171 4445556', 'email' => 'station@example.org', 'tel' => ['030 1234567', '01714445556'], 'tel_art' => ['Privat', 'Station']] + $maxF, 'patient', 'Test');
Verzeichnis::fremdenKontaktEntfernen($max, '+491714445556', 'Carla');
$da = Verzeichnis::eintrag($max);
check([$da['handy'], $da['telefone'], $da['nummern'][0]['art'], $da['email']] === ['', ['030 1234567'], 'Privat', 'station@example.org'], 'Handyfeld und Telefonliste, sonst nichts');
Verzeichnis::fremdenKontaktEntfernen($max, 'station@example.org', 'Carla');
$v = Verzeichnis::verlauf($max);
check(Verzeichnis::eintrag($max)['email'] === '' && Verzeichnis::fremdeKontakte(Verzeichnis::eintrag($max)) === [] && in_array('Fremde E-Mail-Adresse entfernt', array_column($v, 'text'), true) && !str_contains(json_encode($v), 'station@'), 'Verlauf ohne Adresse');
Verzeichnis::speichern($max, ['handy' => $ohneHeim['handy'], 'tel' => $ohneHeim['telefone']] + $maxF, 'patient', 'Test');
Verzeichnis::entfernen($heimE);
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '040']);
Verzeichnis::auskunftSpeichern($max, $tom, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '7778889', 'umfang' => 'termine', 'bis' => $de(30)], 'Carla');
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
check(count(Verzeichnis::auskunftZurNummer('030 7778889')) === 1 && Verzeichnis::auskunftZurNummer('040 7778889') === [], 'Ortsvorwahl geändert: Schlüssel neu gerechnet');

// ---- Unterschriebenes PDF ----
Verzeichnis::auskunftPdf($max, $a1, $pdf(), 'Carla');
$a = Verzeichnis::auskunftVon($max)[0];
$datei = (string)Verzeichnis::auskunftDatei($max, $a1);
check($a['nachweis'] === 'pdf' && $a['passt'] && (fileperms($datei) & 0777) === 0600 && (fileperms($ordner) & 0777) === 0700 && preg_match('#/auskunft/[0-9a-f]{32}\.pdf$#', $datei) === 1, 'abgelegt, 0600 im Ordner des Verzeichnisses');
check(Verzeichnis::auskunftDatei($eva, $a1) === null, 'nur beim richtigen Patienten');
Verzeichnis::auskunftPdf($max, $a1, $pdf('neu'), 'Carla');
check(count($pdfs()) === 1 && str_contains((string)file_get_contents((string)Verzeichnis::auskunftDatei($max, $a1)), 'neu'), 'ersetzt, das alte ist weg');
file_put_contents($env->dir . '/falsch.pdf', '<html>%PDF-</html>' . str_repeat(' ', 100)); file_put_contents($env->dir . '/halb.pdf', "%PDF-1.4\n" . str_repeat('x', 5000));
symlink($pdf(), $env->dir . '/verweis.pdf');
foreach (['falsch.pdf', 'halb.pdf', 'verweis.pdf', 'fehlt.pdf'] as $f) wirft(static fn() => Verzeichnis::auskunftPdf($max, $a1, $env->dir . '/' . $f, 'Carla'), $f, 'kein lesbares PDF');
check(count($pdfs()) === 1, 'Abgelehntes hinterlässt nichts');
Verzeichnis::auskunftSpeichern($max, $a1, ['telefon' => '0170 1112224'] + $anna, 'Carla');
check(Verzeichnis::auskunftVon($max)[0]['passt'], 'andere Telefonnummer: Unterschrift gilt weiter');
Verzeichnis::auskunftSpeichern($max, $a1, ['umfang' => 'termine'] + $anna, 'Carla');
check(!Verzeichnis::auskunftVon($max)[0]['passt'] && Verzeichnis::auskunftVon($max)[0]['nachweis'] === 'pdf', 'anderer Umfang: danach geändert');
Verzeichnis::auskunftSpeichern($max, $a1, $anna, 'Carla');

// ---- Widerruf: keine Auskunft, bleibt nachvollziehbar, Pad-Auftrag gilt nicht mehr ----
wirft(static fn() => Verzeichnis::auskunftWiderrufen($max, $a1, 'Carla', $de(2)), 'Widerruf in der Zukunft', 'gilt sofort');
Verzeichnis::auskunftAuftrag($max, $a1, 'aaaabbbbccccdddd', 'Carla');
Verzeichnis::auskunftWiderrufen($max, $a1, 'Carla', $de(-1));
$a = array_column(Verzeichnis::auskunftVon($max), null, 'aid')[$a1];
check($a['stand'] === 'widerrufen' && $a['auftrag'] === '' && count(Verzeichnis::auskunftZurNummer('0170 1112223')) === 1 && array_key_last(Verzeichnis::auskunftVon($max)) === 3 && Verzeichnis::auskunftVon($max)[3]['aid'] === $a1, 'widerrufen: nur noch für Eva, in der Liste zuletzt');
check(Verzeichnis::auskunftDatei($max, $a1) !== null, 'die alte Unterschrift bleibt einsehbar');
wirft(static fn() => Verzeichnis::auskunftAuftrag($max, $a1, 'aaaabbbbccccdddd', 'Carla'), 'nach dem Widerruf ans Pad', 'gilt nicht mehr');
Verzeichnis::auskunftWiderrufen($max, $a1, 'Carla', '', true);
check(array_column(Verzeichnis::auskunftVon($max), null, 'aid')[$a1]['stand'] === 'gilt', 'Versehen zurückgenommen');

// ---- Pad: Auftrag für die Signatur, Rückweg nur mit gültiger Kennung und nur von der Signatur ----
check(!Auskunft::padDa(), 'ohne Signatur kein Angebot');
wirft(static fn() => Auskunft::padAuftrag($max, $a1, 'Carla'), 'ohne Pad', 'kein Unterschriftenpad');
mkdir(Auskunft::$ordner);
file_put_contents(Auskunft::$ordner . '/pruefgeraete.json', json_encode(['format' => 1, 'geraete' => [['id' => 'pad:1', 'name' => 'Pad']]]));
check(!Auskunft::padDa(), 'ältere Signatur: kein Angebot');
file_put_contents(Auskunft::$ordner . '/pruefgeraete.json', json_encode(['format' => 1, 'geraete' => [], 'auskunft' => true]));
check(!Auskunft::padDa(), 'kein Pad eingerichtet: kein Angebot');
file_put_contents(Auskunft::$ordner . '/pruefgeraete.json', json_encode(['format' => 1, 'geraete' => [['id' => 'pad:1', 'name' => 'Pad']], 'auskunft' => true]));
$k = Auskunft::padAuftrag($max, $tom, 'Carla');
$d = json_decode((string)file_get_contents(Auskunft::$ordner . "/auskunft-$k.json"), true);
check($d['kennung'] === $k && $d['patient'] === $ich && $d['person']['name'] === 'Tom Muster' && $d['person']['verhaeltnis'] === 'Kind' && $d['person']['umfang'] === 'termine', 'Auftrag: ' . json_encode($d));
check(array_column(Verzeichnis::auskunftVon($max), 'wartet', 'aid')[$tom], 'wartet auf die Unterschrift');
$meldung = static function (string $kennung, string $inhalt = '', string $modul = 'signatur') use ($pdf): array {
    $n = Verzeichnis::$meldungen . '/' . bin2hex(random_bytes(6));
    if ($inhalt !== 'ohne') $inhalt === '' ? copy($pdf('Pad'), "$n.pdf") : file_put_contents("$n.pdf", $inhalt);
    file_put_contents("$n.json", json_encode(['format' => 1, 'auskunft' => ['kennung' => $kennung]]));
    Verzeichnis::$besitzerVon = static fn(): string => $modul;
    return Verzeichnis::meldungen(['signatur', 'telefon']);
};
check($meldung($k, '', 'telefon') === ['fremd' => 1] && $meldung('0123456789abcdef') === ['unbekannt' => 1] && $meldung('../../etc') === ['format' => 1] && $meldung($k, 'ohne') === ['fremd' => 1] && $meldung($k, 'kein PDF, nur Text in der Datei') === ['fehler' => 1], 'nichts Fremdes, nichts Falsches');
check(array_column(Verzeichnis::auskunftVon($max), 'nachweis', 'aid')[$tom] === '' && (glob(Verzeichnis::$meldungen . '/*') ?: []) === [], 'Meldungen und PDFs weggeräumt');
check($meldung($k) === ['ok' => 1], 'unterschrieben');
$t = array_column(Verzeichnis::auskunftVon($max), null, 'aid')[$tom];
check($t['nachweis'] === 'pad' && $t['passt'] && !$t['wartet'] && str_contains(implode('|', array_column(Verzeichnis::verlauf($max), 'text')), 'am Pad unterschrieben'), 'Nachweis vom Pad');
check($meldung($k) === ['unbekannt' => 1], 'jeder Auftrag nur einmal');
$k2 = Auskunft::padAuftrag($max, $tom, 'Carla');
Verzeichnis::auskunftSpeichern($max, $tom, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '030 7778889', 'umfang' => 'alles', 'bis' => $de(30)], 'Carla');
check($meldung($k2) === ['ok' => 1] && !array_column(Verzeichnis::auskunftVon($max), 'passt', 'aid')[$tom], 'während der Unterschrift geändert: gilt nur für das, was am Pad stand');
$n = Verzeichnis::$meldungen . '/liegen'; copy($pdf(), "$n.pdf"); touch("$n.pdf", time() - 7200); Verzeichnis::meldungen([]);
check(!is_file("$n.pdf"), 'PDF ohne Meldung verschwindet');
file_put_contents("$ordner/alt.teil", '%PDF-'); touch("$ordner/alt.teil", time() - 7200); file_put_contents("$ordner/neu.teil", '%PDF-'); Verzeichnis::meldungen([]);
check(!is_file("$ordner/alt.teil") && is_file("$ordner/neu.teil"), 'abgebrochenes Hochladen verschwindet, ein laufendes bleibt'); unlink("$ordner/neu.teil");

// ---- Grenze, Löschen, Aufräumen ----
for ($i = 0; $i < 6; $i++) Verzeichnis::auskunftSpeichern($max, 0, ['name' => "Person $i", 'art' => 'kind'], 'Carla');
wirft(static fn() => Verzeichnis::auskunftSpeichern($max, 0, ['name' => 'Zu viel', 'art' => 'kind'], 'Carla'), 'Grenze', 'Höchstens 10');
foreach (Verzeichnis::auskunftVon($max) as $x) if (str_starts_with($x['name'], 'Person ')) Verzeichnis::auskunftLoeschen($max, $x['aid'], 'Carla');
check(count($pdfs()) === 2, 'zwei PDFs');
Verzeichnis::auskunftPdfLoeschen($max, $tom, 'Carla');
check(count($pdfs()) === 1 && Verzeichnis::auskunftDatei($max, $tom) === null && count(Verzeichnis::auskunftVon($max)) === 4, 'nur das PDF gelöscht');

// ---- Einlesen aus T2med: bleibt; andere Person hinter der Nummer, entfernte und gelöschte Patienten: alles samt PDF weg ----
$liste = static function (string $zeilen, bool $fehlende = false): void { Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n$zeilen\n"); Verzeichnis::abgleich(true, 't2med', $fehlende); };
$liste("4711;Max;Mustermann-Neu;01.04.1940;030 1234568\n4712;Eva;Beispiel;02.02.1950;0170 7654321");
check(count(Verzeichnis::auskunftVon($max)) === 4 && count($pdfs()) === 1 && count(Verzeichnis::auskunftZurNummer('0170 1112223')) === 2, 'Einlesen lässt alles stehen');
$liste("4711;Ganz;Anders;09.09.1999;030 1234569\n4712;Eva;Beispiel;02.02.1950;0170 7654321");
check(Verzeichnis::auskunftVon($max) === [] && $pdfs() === [] && count(Verzeichnis::auskunftVon($eva)) === 1, 'andere Person hinter der Nummer: alles weg');
$ae = Verzeichnis::auskunftVon($eva)[0]['aid'];
Verzeichnis::auskunftPdf($eva, $ae, $pdf(), 'Carla');
$liste('4711;Ganz;Anders;09.09.1999;030 1234569', true);
check(Verzeichnis::eintrag($eva) === null && $pdfs() === [] && Verzeichnis::auskunftZurNummer('0170 1112223') === [], 'beim Einlesen entfernt: auch das PDF');
$max = Verzeichnis::speichern(0, ['nummer' => '4720'] + $maxF, 'patient', 'Test');
check(Verzeichnis::auskunftVon($max) === [], 'neuer Patient erbt nichts');
foreach (['entfernen' => static fn() => Verzeichnis::entfernen($max), 'loeschen' => static fn() => Verzeichnis::loeschen()] as $wie => $weg) {
    if ($wie === 'loeschen') $max = Verzeichnis::speichern(0, ['nummer' => '4721'] + $maxF, 'patient', 'Test');
    Verzeichnis::auskunftPdf($max, Verzeichnis::auskunftSpeichern($max, 0, $anna, 'Carla'), $pdf(), 'Carla');
    check(count($pdfs()) === 1, 'PDF da'); $weg();
    check($pdfs() === [] && Verzeichnis::auskunftVon($max) === [], "$wie: PDF weg");
}

// ---- Seite: eine Zeile ohne Eintrag, Ablauf im Browser, Rechte, CSRF, Pfade ----
$max = Verzeichnis::speichern(0, $maxF, 'patient', 'Test');
[$b] = admin_browser($env);
[$bert] = $env->user('bert');
$p = '/verwaltung/patienten';
$h = $b->get("$p?id=$max")->body;
check(str_contains($h, 'class="card vz-apleer" id="auskunft"') && str_contains($h, '<span>Auskunftsperson</span></summary>') && !str_contains($h, 'Wer darf Auskunft bekommen?') && !str_contains($b->get("$p?neu=1")->body, 'id="auskunft"'), 'ohne Eintrag nur eine Zeile');
$form = ['aktion' => 'auskunft-speichern', 'rid' => (string)$max, 'aid' => '0'];
$r = $b->post($p, $form + ['name' => 'Anna <b>', 'art' => '', 'telefon' => '0170 1112223', 'notiz' => 'abends']);
check($r->status === 422 && str_contains($r->body, 'Bitte das Verhältnis') && str_contains($r->body, 'value="Anna &lt;b&gt;"') && str_contains($r->body, '<details class="vz-apneu" open>') && str_contains($r->body, 'value="abends"') && !str_contains($r->body, 'Anna <b>'), 'Fehler: Eingaben stehen noch da, vom Server');
$r = $b->post($p, $form + $anna);
$a1 = Verzeichnis::auskunftVon($max)[0]['aid'];
check($r->status === 303 && (string)$r->header('Location') === "$p?id=$max&a=$a1#auskunft", 'gespeichert, nichts über die Person in der Adresse: ' . $r->header('Location'));
$h = $b->get("$p?id=$max&a=$a1")->body;
check(str_contains($h, 'Wer darf Auskunft bekommen?') && str_contains($h, '<strong>Anna Beispiel</strong> Ehefrau') && str_contains($h, 'Nicht unterschrieben') && str_contains($h, 'data-ap-hochladen="' . $a1 . '"') && str_contains($h, 'Am Pad unterschreiben lassen')
    && !preg_match('/style="|onclick=/', $h) && preg_match_all('/<form[^>]*>(?:(?!<\/form>).)*name="aktion" value="auskunft-/s', $h, $mm) > 0 && array_filter($mm[0], static fn(string $f): bool => !str_contains($f, 'data-nicht-merken')) === [], 'Person mit beiden Wegen; der Browser merkt sich keine Eingaben');
$roh = "%PDF-1.4\n" . str_repeat('A', 600000) . "\n%%EOF\n";
$teil = static fn(Browser $b, int $von, string $d, array $mehr = [], int $rid = 0): Response => $b->post($p . '/auskunft', $mehr + ['rid' => (string)($rid ?: $max), 'aid' => (string)$a1, 'von' => (string)$von, 'gesamt' => (string)strlen($roh), 'daten' => strtr(base64_encode($d), '+/', '-_')]);
check($teil($b, 0, '<html>' . str_repeat('x', 100))->status === 422 && $teil($b, 100, 'x')->status === 422 && $teil($b, 0, substr($roh, 0, 100), ['gesamt' => (string)(11 * 1024 * 1024)])->status === 422
    && $teil($b, 0, substr($roh, 0, 100), ['daten' => '***'])->status === 422 && $teil($b, 0, substr($roh, 0, 100), ['aid' => '../1'])->status === 422, 'falsche Teile abgelehnt');
check(json_decode($teil($b, 0, substr($roh, 0, Auskunft::TEIL))->body, true) === ['ok' => true, 'fertig' => false] && json_decode($teil($b, Auskunft::TEIL, substr($roh, Auskunft::TEIL))->body, true) === ['ok' => true, 'fertig' => true], 'in Teilen hochgeladen');
check((glob("$ordner/*.teil") ?: []) === [] && file_get_contents((string)Verzeichnis::auskunftDatei($max, $a1)) === $roh, 'vollständig, keine Reste');
$r = $b->get("$p/auskunft?id=$max&a=$a1");
check($r->status === 200 && $r->body === $roh && (string)$r->header('Content-Type') === 'application/pdf' && (string)$r->header('Cache-Control') === 'no-store' && !str_contains((string)$r->header('Content-Disposition'), 'Anna'), 'ansehen');
check($b->get("$p/auskunft?id=$max&a=999")->status === 404 && $b->get("$p/auskunft?id=../../x&a=$a1")->status === 404, 'nichts anderes');
$bb = new Browser($env); $bb->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']); $bb->get('/konto');
check($bb->get("$p/auskunft?id=$max&a=$a1")->status === 403 && $bb->post($p, $form + $anna)->status === 403 && $teil($bb, 0, $roh)->status === 403, 'ohne Recht auf das Verzeichnis nichts');
$csrf = $b->csrf; $b->csrf = 'falsch';
check($b->post($p, ['aktion' => 'auskunft-loeschen', 'rid' => (string)$max, 'aid' => (string)$a1])->status === 403 && $teil($b, 0, $roh)->status === 403 && count(Verzeichnis::auskunftVon($max)) === 1, 'falsche CSRF-Marke');
$b->csrf = $csrf;
$env->users->setBasisRechte($bert, ['patienten']);
check($bb->get("$p?id=$max&a=$a1")->status === 200 && !str_contains($bb->get("$p?id=$max&a=$a1")->body, 'Am Pad unterschreiben lassen') && $bb->post($p, ['aktion' => 'auskunft-pad', 'rid' => (string)$max, 'aid' => (string)$a1])->status === 422, 'ohne Recht in der Signatur kein Weg ans Pad');
$r = $b->post($p, ['aktion' => 'auskunft-pad', 'rid' => (string)$max, 'aid' => (string)$a1]);
check($r->status === 303 && preg_match('#^/signatur/\?auskunft=([0-9a-f]{16})$#D', (string)$r->header('Location'), $mm) === 1 && is_file(Auskunft::$ordner . '/auskunft-' . $mm[1] . '.json'), 'ans Pad: ' . $r->header('Location'));
check(str_contains($b->get("$p?id=$max&a=$a1")->body, 'auf die Unterschrift am Pad'), 'wartet');

// ---- Nummer eines Heims beim Patienten: Hinweis mit „Entfernen“, nichts von selbst ----
$hz = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Anna');
$fremdMax = Verzeichnis::speichern(0, ['nummer' => '4999', 'vorname' => 'Rita', 'nachname' => 'Heim', 'geburt' => '01.01.1935', 'handy' => '0171 4445556'], 'patient', 'Test');
$h = $b->get("$p?id=$fremdMax")->body;
check(str_contains($h, 'id="fremd"') && str_contains($h, 'Die Handynummer gehört SH Beispiel, nicht dem Patienten.') && str_contains($h, 'value="fremd-entfernen"') && str_contains($h, 'data-loeschen="Beim Patienten entfernen?"')
    && !str_contains($h, 'Fragebogen schicken') && !str_contains($b->get("$p?id=$max")->body, 'fremd-entfernen'), 'Hinweis nur, wo etwas fremd ist');
$r = $b->post($p, ['aktion' => 'fremd-entfernen', 'rid' => (string)$fremdMax, 'wert' => '+491714445556']);
check($r->status === 303 && (string)$r->header('Location') === "$p?id=$fremdMax" && Verzeichnis::eintrag($fremdMax)['handy'] === '' && Verzeichnis::eintrag($hz)['wege']['telefon'] === '0171 4445556' && !str_contains($b->get("$p?id=$fremdMax")->body, 'fremd-entfernen'), 'mit einem Klick entfernt, das Heim behält sie');
Verzeichnis::entfernen($fremdMax); Verzeichnis::entfernen($hz);

// ---- Patientenkarte ----
$frage = static fn(Browser $b, array $j = []): array => json_decode($b->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip,
    json_encode($j + ['modul' => 'core', 'csrf' => Web::moduleCsrf($b->csrf, 'core'), 'patient' => $ich])))->body, true);
Verzeichnis::auskunftSpeichern($max, 0, ['name' => 'Tom Muster', 'art' => 'kind', 'umfang' => 'termine'], 'Carla');
$b->post($p, ['aktion' => 'auskunft-widerrufen', 'rid' => (string)$max, 'aid' => (string)$a1, 'tag' => date('d.m.Y')]);
$z = $frage($b)['verzeichnis']['auskunft'];
check($z[0] === ['name' => 'Tom Muster', 'wer' => 'Kind', 'stand' => 'gilt', 'hinweis' => 'nur Termine und Rezepte', 'telefon' => '', 'unterschrieben' => false] && $z[1]['stand'] === 'widerrufen' && $z[1]['hinweis'] === 'widerrufen am ' . date('d.m.Y'), 'Zeile der Karte: ' . json_encode($z));
$env->users->setBasisRechte($bert, []);
check(($frage($bb)['verzeichnis'] ?? null) === null, 'ohne Recht nichts in der Karte');
$h = $b->get("$p?id=$max")->body;
check(str_contains($h, 'Keine Auskunft, widerrufen am ' . date('d.m.Y')) && str_contains($h, 'Widerruf zurücknehmen') && substr_count($h, 'data-ap-hochladen') === 2, 'widerrufen steht in der Liste');
$b->post($p, ['aktion' => 'auskunft-zurueck', 'rid' => (string)$max, 'aid' => (string)$a1]);
$b->post($p, ['aktion' => 'auskunft-pdf-loeschen', 'rid' => (string)$max, 'aid' => (string)$a1]);
check(Verzeichnis::auskunftVon($max)[0]['nachweis'] === '' && Verzeichnis::auskunftVon($max)[0]['stand'] === 'gilt', 'zurückgenommen, PDF gelöscht');
$b->post($p, ['aktion' => 'auskunft-loeschen', 'rid' => (string)$max, 'aid' => (string)$a1]);
check(count(Verzeichnis::auskunftVon($max)) === 1 && $pdfs() === [], 'gelöscht');

// ---- nichts im Protokoll ----
$log = '';
foreach (glob($env->dir . '/*.log') ?: [] as $f) $log .= file_get_contents($f);
check(!preg_match('/Anna|Tom Muster|0170|Ehefrau/', $log), 'Protokoll ohne Namen und Nummern');
echo "Auskunftspersonen in Ordnung.\n";
