<?php
declare(strict_types=1);
// Modul telefon: Telefonbuch = Patientenverzeichnis der Basis (seit beta.128). Das Telefon liest nur; Anrufername am Telefon aus derselben
// Datei; die frühere eigene Datei verschwindet erst, wenn die Basis sie übernommen hat. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Verzeichnis};
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tf-buch-' . bin2hex(random_bytes(4));
mkdir("$dir/daten/t2med", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/patienten";

// Frühere eigene Datei (wie bis beta.127)
$alt = new PDO("sqlite:$dir/daten/t2med/patienten.sqlite");
$alt->exec("CREATE TABLE patienten (rid INTEGER PRIMARY KEY, nummer TEXT, vorname TEXT, nachname TEXT); CREATE TABLE telefone (rid INTEGER, original TEXT, schluessel TEXT);
    INSERT INTO patienten VALUES (1, '4711', 'Max', 'Mustermann'), (2, '4712', 'Maria', 'Mustermann');");
$alt = null;
touch("$dir/daten/t2med/import.json");
check(!Verzeichnis::altesEntfernen() && is_file("$dir/daten/t2med/patienten.sqlite"), 'ohne Verzeichnis der Basis bleibt die alte Datei');
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'nummer' => '4711', 'tel' => ['030 1234567']], 'patient'));
check(!Verzeichnis::altesEntfernen() && is_file("$dir/daten/t2med/patienten.sqlite"), 'weniger Einträge in der Basis: alte Datei bleibt');

// Die Basis pflegt (Ortsvorwahl, feste Nummern), das Telefon findet
zentral("$dir/patienten", static function ($z) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $z::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'telefon' => '1234590'], 'fest');
});
check(Verzeichnis::altesEntfernen() && !is_file("$dir/daten/t2med/patienten.sqlite") && !is_file("$dir/daten/t2med/import.json"), 'alte Datei entfernt, sobald die Basis alles hat');
check(!Verzeichnis::altesEntfernen(), 'nur einmal');
check(Verzeichnis::name(Verzeichnis::nachNummer('+49 30 1234590')) === 'Apotheke am Markt' && Verzeichnis::nachNummer('030 1234567')['vorname'] === 'Max', 'Nummern mit der Ortsvorwahl der Basis');
check(Verzeichnis::passende(['030 1234590'], '', '', '') === [], 'feste Nummern erscheinen nicht als Patient am Anliegen');
check(array_column(Verzeichnis::suchen('apotheke'), 'nachname') === ['Apotheke am Markt'] && Verzeichnis::suchen('apotheke', 30, 'patient') === [], 'Suche nach Art getrennt');

// Anrufername am Telefon (lib/anrufername.agi) liest dieselbe Datei der Basis
Verzeichnis::einstellungenSpeichern(['anrufername' => '1', 'anrufakte' => '1']);
$py = 'import importlib.machinery, importlib.util, sys, pathlib; l = importlib.machinery.SourceFileLoader("agi", sys.argv[1]); m = importlib.util.module_from_spec(importlib.util.spec_from_loader("agi", l)); l.exec_module(m); print(m.name_fuer(pathlib.Path(sys.argv[2]), sys.argv[3]))';
$agi = static fn(string $nr): string => trim((string)shell_exec('PRAXISHERZ_PATIENTEN_ORDNER=' . escapeshellarg("$dir/patienten") . ' python3 -c ' . escapeshellarg($py) . ' '
    . escapeshellarg(dirname(__DIR__) . '/lib/anrufername.agi') . ' ' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg($nr)));
check($agi('0301234590') === 'Apotheke am Markt' && $agi('1234567') === 'Mustermann, Max' && $agi('0309999999') === 'None', 'Anrufername aus dem Verzeichnis der Basis (auch ohne Vorwahl)');
Verzeichnis::einstellungenSpeichern(['anrufername' => '', 'anrufakte' => '1']);
check($agi('0301234590') === 'None', 'Anrufername ausgeschaltet');
// Handynummer aus einem Anliegen: von selbst nur ins leere Handyfeld, wenn dieselbe Nummer schon seine Telefonnummer ist; sonst nie, erst nach einem Klick
$hDir = "$dir/handy"; mkdir("$hDir/spool", 0770, true);
$hRid = zentral("$hDir/patienten", fn($v) => $v::speichern(0, ['nummer' => '4811', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985'], 'patient', 'Test'));
PraxisherzPatienten::$meldungen = "$hDir/spool";
$hV = ['id' => '20261219_084500_000001', 'daten' => ['telefon' => '0170 1234567', 'id' => '+4930123456']];
$hP = ['nummer' => '4811', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '1985-05-12'];
check(Verzeichnis::handyUebernehmen($hV, null) === false && Verzeichnis::handyUebernehmen(['daten' => ['telefon' => '030 1234567']] + $hV, $hP) === false && !glob("$hDir/spool/*.json"), 'ohne Patienten oder mit Festnetznummer nichts gemeldet');
check(Verzeichnis::handyUebernehmen($hV, $hP) === false && !glob("$hDir/spool/*.json") && !Verzeichnis::seine($hP, '0170 1234567') && Verzeichnis::bisher($hP, '0170 1234567') === '', 'nur Name und Geburtsdatum passen: nichts von selbst');
zentral("$hDir/patienten", fn($v) => $v::speichern($hRid, ['nummer' => '4811', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => ['0170 1234567']], 'patient', 'Test'));
check(Verzeichnis::handyUebernehmen($hV, $hP) === true && count($hM = glob("$hDir/spool/*.json") ?: []) === 1, 'neue Handynummer gemeldet');
$hJ = json_decode((string)file_get_contents($hM[0]), true);
check(($hJ['handy'] ?? '') === '+491701234567' && ($hJ['patient']['nummer'] ?? '') === '4811' && !isset($hJ['anlegen']) && !isset($hJ['email']), 'Meldung: nur die Handynummer zum bekannten Patienten');
check(Verzeichnis::handyUebernehmen($hV, $hP) === false && count(glob("$hDir/spool/*.json") ?: []) === 1 && !str_contains((string)file_get_contents("$dir/daten/kontakt-gemeldet.json"), '1701234567'), 'je Anliegen nur einmal, Merkliste ohne Nummer');
zentral("$hDir/patienten", fn($v) => $v::speichern($hRid, ['nummer' => '4811', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'handy' => '0170 1234567'], 'patient', 'Test'));
check(Verzeichnis::handyUebernehmen(['id' => '20261219_090000_000002'] + $hV, $hP) === false, 'gleiche Nummer im Verzeichnis: nichts zu melden');
// Rückrufnummer beim Patienten speichern (Wunsch des Nutzers 20.12.2026): nur anbieten, wenn sie dort noch nicht steht
$nV = ['id' => '20261220_081500_000003', 'daten' => ['telefon' => '030 7654321', 'id' => '+4930123456']];
check(Verzeichnis::nummerFehlt($nV, null) === '' && Verzeichnis::nummerFehlt($nV, ['nummer' => '']) === '' && Verzeichnis::nummerFehlt(['daten' => ['telefon' => 'unbekannt', 'id' => 'unbekannt']] + $nV, $hP) === '', 'ohne Patient oder ohne Nummer kein Angebot');
check(Verzeichnis::nummerFehlt($nV, $hP) === '030 7654321' && Verzeichnis::nummerFehlt(['daten' => ['telefon' => '0170 1234567']] + $nV, $hP) === '', 'Angebot nur für eine Nummer, die beim Patienten fehlt (Handy steht schon dort)');
$vorher = glob("$hDir/spool/*.json") ?: [];
check(Verzeichnis::nummerMelden($nV, $hP, 'Carla Muster') === true && count($nM = array_values(array_diff(glob("$hDir/spool/*.json") ?: [], $vorher))) === 1, 'Nummer gemeldet');
$nJ = json_decode((string)file_get_contents($nM[0]), true);
check(($nJ['telefon'] ?? '') === '030 7654321' && !isset($nJ['handy']) && ($nJ['wer'] ?? '') === 'Carla Muster' && ($nJ['patient']['nummer'] ?? '') === '4811', 'Meldung: Telefonnummer zum Patienten, kein Handy bei Festnetz');
check(Verzeichnis::nummerFehlt($nV, $hP) === '' && Verzeichnis::nummerMelden($nV, $hP, 'Carla Muster') === false && !str_contains((string)file_get_contents("$dir/daten/kontakt-gemeldet.json"), '7654321'), 'nach der Meldung kein Angebot mehr, Merkliste ohne Nummer');
zentral("$hDir/patienten", fn($v) => $v::melden(['format' => 1, 'telefon' => '030 7654321'] + $nJ, 'telefon'));
// Andere Handynummer als hinterlegt: nie von selbst; ersetzt nur, wer die bisherige gesehen hat; danach gilt sie sofort
$aV = ['id' => '20261220_091500_000005', 'daten' => ['telefon' => '0171 9999999']];
$anzahl = count(glob("$hDir/spool/*.json") ?: []);
check(Verzeichnis::handyUebernehmen($aV, $hP) === false && Verzeichnis::nummerFehlt($aV, $hP) === '0171 9999999' && Verzeichnis::bisher($hP, '0171 9999999') === '+491701234567' && count(glob("$hDir/spool/*.json") ?: []) === $anzahl, 'andere Nummer: nur ein Angebot');
$fehler = ''; try { Verzeichnis::nummerMelden($aV, $hP, 'Carla Muster'); } catch (InvalidArgumentException $e) { $fehler = $e->getMessage(); }
check(str_contains($fehler, 'andere Handynummer') && count(glob("$hDir/spool/*.json") ?: []) === $anzahl, 'ohne die bisherige gesehen zu haben: nichts');
$vorher = glob("$hDir/spool/*.json") ?: [];
check(Verzeichnis::nummerMelden($aV, $hP, 'Carla Muster', '+491701234567') && Verzeichnis::seine($hP, '0171 9999999') && Verzeichnis::nummerFehlt($aV, $hP) === '', 'ersetzt, gilt gleich');
$aJ = json_decode((string)file_get_contents(array_values(array_diff(glob("$hDir/spool/*.json") ?: [], $vorher))[0]), true);
check($aJ['kontakt_bestaetigt'] === true && $aJ['handy'] === '+491719999999' && zentral("$hDir/patienten", fn($v) => $v::melden($aJ, 'telefon')) === 'ok' && zentral("$hDir/patienten", fn($v) => $v::eintrag($hRid)['handy']) === '+491719999999', 'die Basis ersetzt nach der Bestätigung');
check(Verzeichnis::nummerFehlt(['id' => '20261220_090000_000004'] + $nV, $hP) === '', 'Nummer steht beim Patienten: kein Angebot bei einem neuen Anliegen');
echo "telefonbuch.php: alles in Ordnung\n";
