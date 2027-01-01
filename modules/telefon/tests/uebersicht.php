<?php
declare(strict_types=1);
// Modul telefon: Übersicht des Patienten (offene Anliegen, Zuletzt, Aufgabe mit Rückgängig, „Ruft gerade an“) und der kurze Verlauf, der bleibt. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTelefon\{Anlage, Anrufe, Anrufer, Auskunft, Karte, Kurzverlauf, PatientIndex, Uebersicht, Vorgaenge, Wiedervorlage};

date_default_timezone_set('Europe/Berlin');
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
/** Wie eine eigene Anfrage: ohne das im Aufruf Gemerkte. */
function daten(PraxisherzModul $k, array $p, ?int $jetzt = null): array { Uebersicht::neuLesen(); return Uebersicht::daten($k, $p, $jetzt); }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } check(false, $msg); }

$dir = sys_get_temp_dir() . '/tf-ueb-' . bin2hex(random_bytes(4));
foreach (['daten/anrufliste', 'schluessel', 'platz', 'tasks', 'patienten'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks";
Vorgaenge::$austauschHomepage = Vorgaenge::$austauschDokumente = "$dir/keine";
Anrufe::$basisOrdner = "$dir/platz";
file_put_contents("$dir/tasks/plaetze.json", json_encode(['plaetze' => [['id' => 3, 'name' => 'Empfang'], ['id' => 4, 'name' => 'Labor']]]));
$leute = [['l' => 'anna', 'n' => 'Anna', 'r' => ['vorgaenge']], ['l' => 'carla', 'n' => 'Carla', 'r' => ['vorgaenge']], ['l' => 'berta', 'n' => 'Dr. Berta Beispiel', 'r' => ['vorgaenge', 'ruecksprache']], ['l' => 'dora', 'n' => 'Dora', 'r' => []]];
$person = static fn(array $rechte = ['vorgaenge', 'anrufe', 'patienten'], string $wer = 'anna'): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $wer, 'PRAXISHERZ_NAME' => ucfirst($wer), 'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_RECHTE' => implode(',', $rechte),
    'PRAXISHERZ_PERSONEN' => rawurlencode((string)json_encode($leute))], "$dir/verbindungen", "$dir/schluessel");
$k = $GLOBALS['tf_test_modul'] = $person();
[$rid, $rid2, $rid3] = zentral("$dir/patienten", static function ($z) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    return [$z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'tel' => ['0170 1234567', '030 7654321']], 'patient'),
        $z::speichern(0, ['vorname' => 'Lena', 'nachname' => 'Muster', 'geburt' => '03.03.2015', 'nummer' => '4713', 'tel' => ['030 7654321']], 'patient'),
        $z::speichern(0, ['vorname' => 'Ina', 'nachname' => 'Ohnenummer', 'geburt' => '05.05.1955', 'nummer' => '', 'tel' => []], 'patient')];
});
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$lena = PraxisherzKarte::patient(['nummer' => '4713', 'vorname' => 'Lena', 'nachname' => 'Muster', 'geburtsdatum' => '2015-03-03']);
$ina = PraxisherzKarte::patient(['vorname' => 'Ina', 'nachname' => 'Ohnenummer', 'geburtsdatum' => '1955-05-05']);
check($p !== null && $lena !== null && $ina !== null, 'Patienten');
$heute = Wiedervorlage::$heute = '2026-12-22';                             // Dienstag
$woche = array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], ['08:00-12:00']) + ['sa' => [], 'so' => []];
Wiedervorlage::$paket = ['format' => 1, 'woche' => ['sprech' => $woche, 'telefon' => $woche], 'ereignisse' => []];
$neu = static fn(): string => bin2hex(random_bytes(16));

// ---- Auswahl für die Aufgabe
$d = daten($k, $p);
check($d['offen'] === [] && $d['verlauf'] === [] && $d['anruf'] === null, 'leer: ' . json_encode($d));
check(array_column($d['aufgabe']['ziele'], 'id') === ['u:anna', 'p:3', 'p:4', 'arzt:berta', 'u:carla'] && array_column($d['aufgabe']['tage'], 'text') === ['heute', 'morgen', 'Fr, 25.12.'], 'Auswahl: ' . json_encode($d['aufgabe']));
$ohne = daten($person([]), $p);
check($ohne === ['offen' => [], 'verlauf' => []], 'ohne Rechte nichts, auch kein Formular und kein Anruf');

// ---- Aufgabe anlegen: Anliegen mit Patient und Wiedervorlage; derselbe Klick legt nichts doppelt an
$s = $neu();
$a = Uebersicht::aufgabe($k, $p, ['text' => 'Rezept bereitlegen', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $s]);
check($a['meldung'] === 'Aufgabe für Empfang gespeichert (morgen).' && Uebersicht::aufgabe($k, $p, ['text' => 'Rezept bereitlegen', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $s])['meldung'] === $a['meldung'], 'Aufgabe: ' . json_encode($a));
$d = daten($k, $p);
check(count($d['offen']) === 1 && $d['offen'][0]['titel'] === 'Rezept bereitlegen' && $d['offen'][0]['stand'] === 'morgen' && str_ends_with($d['offen'][0]['text'], '· für Empfang') && str_starts_with($d['offen'][0]['link'], '/telefon/?id='), 'sofort unter „Noch offen“: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
check(!str_contains($d['offen'][0]['link'], '4711') && json_decode((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), true)['eintraege'] === [['ab' => '2026-12-23', 'fuer' => 'p:3', 'art' => 'wiedervorlage', 'n' => 1]], 'Modul Aufgaben zählt sie');
check(daten($k, $lena)['offen'] === [] && daten($person(['vorgaenge', 'anrufe', 'patienten'], 'carla'), $p)['offen'][0]['titel'] === 'Rezept bereitlegen', 'nur dieser Patient, für alle mit Recht');
check(count(Karte::zeilen($k, $p, '')) === 1 && Karte::zeilen($k, $lena, '') === [], 'Zeile in der Karte der Module');
foreach ([['text' => ''], ['fuer' => 'p:99'], ['fuer' => ''], ['fuer' => 'arzt:carla'], ['fuer' => 'u:niemand'], ['wann' => '2026-12-21'], ['wann' => '2028-01-01'], ['wann' => 'x'], ['sendung' => 'x']] as $falsch)
    wirft(static fn() => Uebersicht::aufgabe($k, $p, $falsch + ['text' => 'x', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $neu()]), 'abgelehnt: ' . json_encode($falsch));
try { Uebersicht::aufgabe($k, $p, ['text' => 'x', 'fuer' => 'p:3', 'wann' => '2026-12-21', 'sendung' => $neu()]); } catch (InvalidArgumentException $x) { check($x->getMessage() === 'Bitte heute oder einen späteren Tag wählen.', $x->getMessage()); }
wirft(static fn() => Uebersicht::aufgabe($person(['anrufe']), $p, ['text' => 'x', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $neu()]), 'ohne Recht');
check(count(Vorgaenge::dateien('offen')) === 1 && Vorgaenge::dateien('papierkorb') === [], 'Abgelehntes legt nichts an');
// Die Art wählt man mit einem Tipp: gleich richtig unter den Anliegen einsortiert
check(array_column($d['aufgabe']['arten'], 'id') === ['rezept', 'ueberweisung', 'rueckruf', 'termin', 'sonstiges'], 'Arten: ' . json_encode($d['aufgabe']['arten']));
wirft(static fn() => Uebersicht::aufgabe($k, $p, ['text' => 'x', 'art' => 'befund', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $neu()]), 'unbekannte Art');
$ar = Uebersicht::aufgabe($k, $lena, ['text' => 'Ramipril 5 mg', 'art' => 'rezept', 'fuer' => 'p:3', 'wann' => '2026-12-23', 'sendung' => $neu()]);
$az = daten($k, $lena)['offen'][0];
$av = Vorgaenge::eins($k, (string)preg_replace('/^.*id=/', '', $az['link']));
check($ar['meldung'] === 'Rezept für Empfang gespeichert (morgen).' && $az['titel'] === 'Ramipril 5 mg' && str_starts_with($az['text'], 'Rezept, ') && ($av['typ'] ?? '') === 'rezeptbestellung' && Uebersicht::titel($av) === 'Rezept', 'als Rezept einsortiert: ' . json_encode([$ar, $az, $av['typ'] ?? null]));
Uebersicht::aufgabeZurueck($k, ['kennung' => $ar['rueckgaengig']['kennung']]);
// Die Nummer des Patienten kommt aus dem Verzeichnis mit: nur dann stehen am Anliegen „Zurückrufen“ und die fertigen Nachrichten
$am = Uebersicht::aufgabe($k, $p, ['text' => 'Ramipril 5 mg', 'art' => 'rezept', 'fuer' => 'u:anna', 'wann' => $heute, 'sendung' => $neu()]);
$av = Vorgaenge::eins($k, $am['rueckgaengig']['kennung']);
$aw = PraxisherzTelefon\Sofort::vorschlag($av, Vorgaenge::gewaehlt($k, $av), ['bereit' => true, 'praxis_daten' => []]);
check(Vorgaenge::handynummer((string)$av['daten']['telefon']) === '+491701234567' && ($aw['titel'] ?? '') === 'SMS: Rezept ist fertig' && $aw['an'] === '+491701234567', 'mit einem Klick zu beantworten: ' . json_encode([$av['daten']['telefon'], $aw]));
Uebersicht::aufgabeZurueck($k, ['kennung' => $am['rueckgaengig']['kennung']]);
check(daten($k, $lena)['offen'] === [], 'auch zurückgenommen');

// heute, Arzt, Patient ohne Nummer
$h = Uebersicht::aufgabe($k, $p, ['text' => 'Zurückrufen', 'fuer' => 'u:anna', 'wann' => $heute, 'sendung' => $neu()]);
$z = Uebersicht::aufgabe($k, $p, ['text' => 'Dosis ändern?', 'fuer' => 'arzt:berta', 'wann' => '2026-12-25', 'sendung' => $neu()]);
$o = array_column(daten($k, $p)['offen'], null, 'titel');
check($h['meldung'] === 'Aufgabe für Sie gespeichert (heute).' && $o['Zurückrufen']['stand'] === 'bis heute' && $o['Zurückrufen']['stufe'] === 'warn' && $o['Dosis ändern?']['stand'] === 'beim Arzt' && str_ends_with($o['Dosis ändern?']['text'], 'bei Dr. Berta Beispiel'), 'heute und Arzt: ' . json_encode($o, JSON_UNESCAPED_UNICODE));
Uebersicht::aufgabe($k, $ina, ['text' => 'Nummer nachtragen', 'fuer' => 'u:carla', 'wann' => $heute, 'sendung' => $neu()]);
check(array_column(daten($k, $ina)['offen'], 'titel') === ['Nummer nachtragen'], 'Patient ohne Patientennummer');

// ---- Rückgängig: nur die eigene, noch unberührte
wirft(static fn() => Uebersicht::aufgabeZurueck($person(['vorgaenge'], 'carla'), ['kennung' => $h['rueckgaengig']['kennung']]), 'fremde Aufgabe');
check(Uebersicht::aufgabeZurueck($k, ['kennung' => $h['rueckgaengig']['kennung']]) === 'Zurückgenommen.' && Uebersicht::aufgabeZurueck($k, ['kennung' => $h['rueckgaengig']['kennung']]) === 'Zurückgenommen.' && !in_array('Zurückrufen', array_column(daten($k, $p)['offen'], 'titel'), true), 'zurückgenommen, auch beim Doppelklick');
$idArzt = $z['rueckgaengig']['kennung'];
Vorgaenge::kommentieren($person(['vorgaenge'], 'carla'), $idArzt, 'Ist schon besprochen.');
wirft(static fn() => Uebersicht::aufgabeZurueck($k, ['kennung' => $idArzt]), 'schon bearbeitet');

// ---- Erledigt: mit Link, solange es das Anliegen gibt; nach 5 Tagen gemerkt, nach dem Löschen nur noch die Kurzzeile
$idR = Vorgaenge::anlegen($k, ['art' => 'rezept', 'text' => 'Geheimer Text', 'telefon' => '0170 1234567', 'nummer' => '4711']);
Vorgaenge::erledigen($k, $idR);
$v = daten($k, $p)['verlauf'];
check(count($v) === 1 && $v[0]['titel'] === 'Rezept' && $v[0]['stand'] === 'erledigt' && $v[0]['text'] === 'von Anna' && $v[0]['link'] === '/telefon/?id=' . $idR && !str_contains(json_encode($v), 'Geheim'), 'erledigt: ' . json_encode($v));
$jetzt = time();
Kurzverlauf::lauf($k, $jetzt);
$zeilen = static fn(): int => is_file("$dir/daten/kurzverlauf.sqlite") ? (int)(new PDO("sqlite:$dir/daten/kurzverlauf.sqlite"))->query("SELECT count(*) FROM kurz WHERE patient <> ''")->fetchColumn() : 0;
check($zeilen() === 0, 'frisch Erledigtes noch nicht gemerkt');
Kurzverlauf::lauf($k, $jetzt + 5 * 86400 + 60);
Kurzverlauf::lauf($k, $jetzt + 5 * 86400 + 120);
check($zeilen() === 1 && count(daten($k, $p)['verlauf']) === 1, 'gemerkt, aber nicht doppelt gezeigt');
foreach (glob("$dir/daten/kienzlefon/vorgaenge/erledigt/$idR.*") as $f) unlink($f);
$v = daten($k, $p)['verlauf'];
check(count($v) === 1 && $v[0]['titel'] === 'Rezept' && $v[0]['text'] === 'von Anna' && $v[0]['link'] === '', 'nach dem Löschen: Kurzzeile ohne Link ' . json_encode($v));
foreach (glob("$dir/daten/kienzlefon/vorgaenge/*.*") as $f) touch($f, time() - 60);
check(count(PatientIndex::pflegen($k)) === 3, 'Index');
$roh = (string)file_get_contents("$dir/daten/kurzverlauf.sqlite") . (string)file_get_contents("$dir/daten/patient-index.json");
// Ziffern nur als ganze Zahl: in Prüfwerten und Zeitangaben kommen „4711“ und „1970“ zufällig vor
foreach (['4711', 'Mustermann', 'Rezept', 'Anna', 'Geheim', '1234567', '1970'] as $wort) check(!preg_match('/(?<![0-9A-Za-z+\/])' . $wort . '(?![0-9A-Za-z+\/=])/', $roh), "nichts im Klartext: $wort");
check(daten($person(['anrufe', 'patienten']), $p)['verlauf'] === [], 'Anliegen im Verlauf nur mit Recht');
// wieder geöffnet: die Zeile verschwindet
$idW = Vorgaenge::anlegen($k, ['art' => 'termin', 'text' => 'x', 'nummer' => '4711']);
Vorgaenge::erledigen($k, $idW); Kurzverlauf::lauf($k, $jetzt + 6 * 86400); check($zeilen() === 2, 'zweite Zeile');
Vorgaenge::verschieben($idW, 'offen'); Kurzverlauf::lauf($k, $jetzt + 6 * 86400); check($zeilen() === 1, 'wieder geöffnet');
Vorgaenge::verschieben($idW, 'papierkorb');

// ---- Zuordnung bleibt richtig: Verzeichnis kurz nicht lesbar, Wahl berichtigt, Patient gelöscht, Nummer neu vergeben
$titel = static fn(array $wer, string $feld = 'verlauf'): array => array_column(daten($k, $wer)[$feld], 'titel');
$alt = static function () use ($dir): void { foreach (glob("$dir/daten/kienzlefon/vorgaenge/{,erledigt/}*.*", GLOB_BRACE) as $f) touch($f, time() - 60); };
$weg = static function (string $id) use ($dir): void { foreach (glob("$dir/daten/kienzlefon/vorgaenge/erledigt/$id.*") as $f) unlink($f); };
$fassung = static function (int $n) use ($dir): void { (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("PRAGMA user_version = $n"); PraxisherzPatienten::verzeichnis(); Praxisherz\Core\Verzeichnis::zuruecksetzen(); };
$anlegen = static fn(string $nr, string $vor, string $nach, string $geb): int => zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'nummer' => $nr, 'tel' => []], 'patient'));
$loeschen = static fn(int $r) => zentral("$dir/patienten", static fn($z) => $z::entfernen($r));
$wer = static fn(string $nr): array => PraxisherzKarte::patient(['nummer' => $nr]);
$t5 = $jetzt + 5 * 86400 + 600;
$rTom = $anlegen('81', 'Tom', 'Doppel', '05.05.1955'); $anlegen('82', 'Tom', 'Doppel', '05.05.1955');
$idT = Vorgaenge::anlegen($k, ['art' => 'rezept', 'text' => 'x', 'name' => 'Doppel']); Vorgaenge::patientWaehlen($k, $idT, '81');
$idE = Vorgaenge::anlegen($k, ['art' => 'termin', 'text' => 'x', 'nummer' => '81']); Vorgaenge::erledigen($k, $idE);
$alt(); $n0 = $zeilen(); $fassung(7);
Kurzverlauf::lauf($k, $t5); check($zeilen() === $n0, 'Verzeichnis noch nicht umgestellt: nichts zugeordnet');
$fassung(Praxisherz\Core\Verzeichnis::FASSUNG);
check($titel($wer('81'), 'offen') === ['Rezept'] && count(Karte::zeilen($k, $wer('81'), '')) === 1, 'offenes Anliegen danach wieder da');
$loeschen($rTom); Kurzverlauf::lauf($k, $t5);
check($titel($wer('82'), 'offen') === [] && $titel($wer('82')) === [] && $zeilen() === $n0, 'gewählter Patient gelöscht: nie bei jemandem mit gleichem Namen und Geburtsdatum');
$rTom = $anlegen('81', 'Tom', 'Doppel', '05.05.1955'); Kurzverlauf::lauf($k, $t5 + 4000);
check($titel($wer('81'), 'offen') === ['Rezept'] && $zeilen() === $n0 + 1, 'wieder eingelesen: beides wieder da');
// Wahl nach dem fünften Tag berichtigt, samt SMS des Anliegens; danach aufgehoben
file_put_contents("$dir/daten/kienzlefon/vorgaenge/sms.json", json_encode([$idE => [['job' => 'job-e', 'zeit' => $jetzt]]]));
Vorgaenge::patientWaehlen($k, $idE, '4713'); $alt(); Kurzverlauf::lauf($k, $t5 + 4100);
$weg2 = static fn(string $nr): array => array_column(Kurzverlauf::liste($k, $wer($nr)), 'daten');
$arten = array_column($weg2("4713"), "art"); sort($arten);
check($weg2("81") === [] && $arten === ["anliegen", "sms"], 'berichtigt: ' . json_encode([$weg2('81'), $weg2('4713')]));
Vorgaenge::patientWaehlen($k, $idE, ''); $alt(); Kurzverlauf::lauf($k, $t5 + 4200);
check($weg2('81') === [] && $weg2('4713') === [], 'Wahl aufgehoben: auch die SMS-Zeile ist weg');
Vorgaenge::patientWaehlen($k, $idE, '81'); $alt(); Kurzverlauf::lauf($k, $t5 + 4300); check(count($weg2('81')) === 2, 'wieder gewählt');
// gelöscht: Die Pflege räumt auf, und der Dienst schreibt es in der nächsten Minute nicht neu
$loeschen($rTom); Kurzverlauf::pflege($k, $t5 + 4400); Kurzverlauf::lauf($k, $t5 + 4460); Kurzverlauf::lauf($k, $t5 + 90000);
check($zeilen() === $n0, 'gelöschter Patient kommt nicht wieder');
$weg($idE); Vorgaenge::verschieben($idT, 'papierkorb'); unlink("$dir/daten/kienzlefon/vorgaenge/sms.json");
// Nummer berichtigt und anders vergeben; eine Heirat ändert dagegen nichts
$rPia = $anlegen('91', 'Pia', 'Probe', '07.07.1977');
Kurzverlauf::merken($k, 's:pia', $wer('91'), time(), ['art' => 'sms']); check(count($weg2('91')) === 1, 'Zeile für Pia');
$aendern = static fn(array $e) => zentral("$dir/patienten", static fn($z) => $z::speichern($rPia, $e + ['vorname' => 'Pia', 'geburt' => '07.07.1977', 'nummer_aendern' => '1', 'tel' => []], 'patient'));
$aendern(['nachname' => 'Beispiel', 'nummer' => '91']); Kurzverlauf::pflege($k); check(count($weg2('91')) === 1, 'neuer Nachname: bleibt');
$aendern(['nachname' => 'Beispiel', 'nummer' => '95']); $rPaul = $anlegen('91', 'Paul', 'Neumann', '08.08.1988');
check($weg2('91') === [], 'neu vergebene Nummer erbt nichts');
Kurzverlauf::pflege($k); check($zeilen() === $n0, 'und die Pflege räumt es weg');
$loeschen($rPia); $loeschen($rPaul);

// ---- Anrufe: heute aus der Tagesliste, danach als Kurzzeile; nur Nummern, die genau einem Patienten gehören
$t = (int)strtotime('2026-12-22 09:00');
$pub = "$dir/daten/kienzlefon/telepraxis-public.pem";
$anruf = static function (string $art, string $nummer, int $zeit) use ($dir, $pub): void {
    $id = bin2hex(random_bytes(8)); $key = random_bytes(32); $iv = random_bytes(12);
    $ct = openssl_encrypt((string)json_encode(['format' => 1, 'id' => $id, 'art' => $art, 'zeit' => $zeit, 'ende' => $zeit + 40, 'nummer' => $nummer, 'telefon' => '21']), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    openssl_public_encrypt($key, $ek, (string)file_get_contents($pub), OPENSSL_PKCS1_OAEP_PADDING);
    file_put_contents("$dir/daten/anrufliste/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM'] + array_map('base64_encode', ['ek' => $ek, 'iv' => $iv, 'ct' => $ct, 'tag' => $tag])));
};
$anruf('angenommen', '01701234567', $t);
$anruf('angenommen', '0307654321', $t + 60);         // Familie: zwei Patienten
Anrufer::lauf($k, $t + 300);
$nurAnrufe = static fn(PraxisherzModul $m, array $wer): array => array_values(array_filter(daten($m, $wer, $t + 86400 * 2)['verlauf'], static fn($x) => $x['bereich'] === 'Anrufe'));
$x = $nurAnrufe($k, $p);
check(count($x) === 1 && $x[0]['stand'] === 'angenommen' && $x[0]['text'] === 'Telefon 21' && $x[0]['link'] === '/telefon/anrufe' && $nurAnrufe($k, $lena) === [], 'Anruf: ' . json_encode($x));
check($nurAnrufe($person(['vorgaenge']), $p) === [], 'Anrufe nur mit Recht');
Anrufer::lauf($k, (int)strtotime('2026-12-23 20:05'));
$x = $nurAnrufe($k, $p);
check(Anrufer::liste($k) === [] && count($x) === 1 && $x[0]['link'] === '' && !str_contains(json_encode($x), '1234567') && $nurAnrufe($k, $lena) === [], 'nach der Tagesliste: Kurzzeile ohne Nummer ' . json_encode($x));

// ---- „Ruft gerade an“
file_put_contents("$dir/daten/anlage.json", json_encode(['nebenstellen' => [['nummer' => '21', 'name' => 'Empfang']]]));

$pfad = (new ReflectionMethod(Anrufe::class, 'standDatei'))->invoke(null);
$stand = static function (array $s) use ($pfad, $k): void { file_put_contents($pfad, $k->verschluesseln((string)json_encode($s + ['laeuft' => true, 'telefone' => [], 'warteschlange' => []]), 'anrufe-stand')); };
$tel = static fn(string $art, string $nr): array => ['telefone' => [['nummer' => '21', 'name' => 'Empfang', 'art' => $art, 'partner' => $nr, 'dauer' => '']]];
$stand($tel('klingelt', '01701234567'));
check(Uebersicht::anruf($k, $p) === ['text' => 'Ruft gerade an', 'wo' => '0170 1234567 · Telefon Empfang'] && Uebersicht::anruf($k, $lena) === null && Uebersicht::anruf($person(['vorgaenge']), $p) === null, 'klingelt: ' . json_encode(Uebersicht::anruf($k, $p)));
$stand($tel('belegt', '+491701234567')); check(Uebersicht::anruf($k, $p)['text'] === 'Am Telefon', 'im Gespräch');
$stand($tel('klingelt', '0307654321')); check(Uebersicht::anruf($k, $p) === null, 'Nummer der Familie: nie raten');
$stand(['warteschlange' => [['schlange' => 'praxis', 'position' => 1, 'nummer' => '01701234567', 'wahl' => '01701234567', 'warten' => '0:10']]]); check(str_ends_with(Uebersicht::anruf($k, $p)['wo'], 'Warteschlange'), 'Warteschlange');

// ---- Aufbewahrung, gelöschter Patient, „aus“
check(Kurzverlauf::an() && Kurzverlauf::bisher() === null && in_array('12 Monaten', array_column(Auskunft::sammeln()['fristen'], 'nach'), true), 'Vorgabe 12 Monate, in der Auskunft');
Kurzverlauf::merken($k, 'v:alt', ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], (int)strtotime('-7 months'), ['art' => 'sms']);
Kurzverlauf::merken($k, 'v:lena', ['nummer' => '4713', 'vorname' => 'Lena', 'nachname' => 'Muster', 'geburtsdatum' => '2015-03-03'], time() - 100, ['art' => 'sms']);
$n = $zeilen();
fristen_attrappe(['telefon.kurzverlauf' => 6]); Kurzverlauf::pflege($k); check($zeilen() === $n - 1, 'kürzere Frist');
zentral("$dir/patienten", static fn($z) => $z::entfernen($rid2));
Kurzverlauf::pflege($k); check($zeilen() === $n - 2 && daten($k, $p)['verlauf'] !== [], 'gelöschter Patient: seine Zeilen sind weg, die anderen bleiben');
$ordner = PraxisherzPatienten::$ordner; PraxisherzPatienten::$ordner = "$dir/gibtesnicht"; Praxisherz\Core\Verzeichnis::zuruecksetzen(); Praxisherz\Core\Verzeichnis::$ordner = "$dir/gibtesnicht";
Kurzverlauf::pflege($k); check($zeilen() === $n - 2, 'Verzeichnis nicht lesbar: nichts gelöscht');
PraxisherzPatienten::$ordner = Praxisherz\Core\Verzeichnis::$ordner = $ordner; Praxisherz\Core\Verzeichnis::zuruecksetzen();
Kurzverlauf::schalten(false);
check(!is_file("$dir/daten/kurzverlauf.sqlite") && daten($k, $p)['verlauf'] === [], '„aus“ löscht alles');
Kurzverlauf::merken($k, 'v:x', ['nummer' => '4711'] + $p, time(), ['art' => 'sms']); check(!is_file("$dir/daten/kurzverlauf.sqlite"), 'aus: nichts wird gemerkt');
echo "uebersicht.php: alles in Ordnung\n";
