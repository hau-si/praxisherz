<?php
declare(strict_types=1);
// Recall: eigener Abstand je Patient in Kalenderjahren (Modul Auswertung oder von Hand), Umstellung auf Fassung 6. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Recall, Verzeichnis, Zeiten};
use PraxisherzAuswertung\Abstand;

date_default_timezone_set('Europe/Berlin');
$env = new Env(); $dir = tmpdir();
foreach (['patienten', 'aus', 'meld', 'sono', 'dok', 'kal', 'alt'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw"; Recall::$kalender = "$dir/kal";
$rid = []; foreach (['1' => 'Eva', '2' => 'Ben', '3' => 'Udo', '4' => 'Ina', '5' => 'Kai'] as $nr => $vor) {
    $rid[$vor] = Verzeichnis::speichern(0, ['nummer' => (string)$nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => strtolower($vor) . '@example.org', 'tel' => ['']], 'patient', 'Test');
    Verzeichnis::einwilligungSetzen($rid[$vor], 'ja', 'muendlich', 'Test', null, 'erinnerung');
}
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$j = (int)date('Y'); $heute = Zeiten::heute(); $jan = static fn(int $n): string => ($j + $n) . '-01-01';

// ---- Kalenderjahre: Es zählt nur das Jahr der letzten Untersuchung
foreach ([['1j', '2026-01-01'], ['2j', '2027-01-01'], ['3j', '2028-01-01'], ['24m', '2027-09-14'], ['einmal', ''], ['0j', ''], ['x', '']] as [$a, $soll]) check(Recall::naechster($a, '2025-09-14') === $soll, "$a nach 09/2025");
check(Recall::naechster('2j', '2025-01-02') === '2027-01-01' && Recall::naechster('2j', '2025-12-31') === '2027-01-01' && Recall::naechster('2j', '2025-09') === '2027-01-01' && Recall::naechster('2j', '') === '', 'Anfang und Ende des Jahres gleich');
check(array_map(static fn($a) => Recall::abstandText(...$a), [['1j', 'hzv'], ['2j', 'hzv'], ['3j', 'kv'], ['24m', ''], ['18m'], ['einmal'], ['']]) === ['jedes Jahr (HZV)', 'alle 2 Jahre (HZV)', 'alle 3 Jahre', 'alle 2 Jahre', 'alle 18 Monate', 'einmal', ''], 'Worte');
// Das Modul rechnet und schreibt gleich
require dirname(__DIR__, 2) . '/modules/auswertung/src/Abstand.php';
check(Abstand::FUER === array_keys(Recall::FUER), 'gleiche Untersuchungen');
foreach (Abstand::ZEITRAUM as $a) { check(preg_match(Recall::ABSTAND, $a) === 1 && Abstand::text($a) === Recall::abstandText($a), "$a gleich benannt"); foreach (['2025-09-14', '2024-02-29', '2025-08-31', '2023-12'] as $l) check(Abstand::naechste($a, $l, 'heute') === Recall::naechster($a, $l), "$a nach $l"); }

$r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
$pdo = new PDO("sqlite:$dir/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$gu = $r->anlaesse()[2]; $von = static fn(string $wer): array => $pdo->query("SELECT * FROM posten WHERE rid = {$rid[$wer]} AND stand <> 'erledigt' ORDER BY id DESC")->fetchAll()[0] ?? [];
check($gu['art'] === 'jahre' && (int)$gu['abstand'] === 3 && $gu['fuer'] === 'gu' && Recall::rhythmus($gu) === 'alle 3 Jahre' && count($r->anlaesse()) === 5, 'mitgeliefert: jedes dritte Kalenderjahr');
check($r->anlassVorschlaege() === [], 'ohne Auswertung kein Vorschlag');

// ---- Abhaken: ohne eigenen Abstand gilt der Anlass, sonst der eigene
$r->vormerken($rid['Eva'], 2, Zeiten::lang($heute), 'Carla'); $r->schritt((int)$von('Eva')['id'], 'erledigt', 'Carla');
check($von('Eva')['faellig'] === $jan(3) && $von('Eva')['letzte'] === $heute && $von('Eva')['abstand'] === '', 'nach dem Abhaken: 1. Januar in drei Jahren');
$x = $von('Eva'); check(str_contains($r->schritt((int)$x['id'], 'spaeter', 'Carla', Zeiten::lang($x['faellig']), '2j'), Zeiten::lang($jan(2))) && $von('Eva')['faellig'] === $jan(2) && $von('Eva')['abstand_von'] === 'hand', 'von Hand: alle 2 Jahre, das Datum folgt');
$r->schritt((int)$x['id'], 'erledigt', 'Carla'); check($von('Eva')['faellig'] === $jan(2) && $von('Eva')['abstand'] === '2j', 'gilt auch beim nächsten Mal');
check($r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', Zeiten::lang($jan(2)), '') !== '' && $von('Eva')['faellig'] === $jan(3) && $von('Eva')['abstand_von'] === 'hand', 'wieder wie der Anlass, auch das ist von Hand gewählt');
$r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', '01.05.' . ($j + 1), '1j'); check($von('Eva')['faellig'] === ($j + 1) . '-05-01' && $von('Eva')['abstand'] === '1j', 'ein eigenes Datum geht vor');
$wirft(fn() => $r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', '01.05.' . ($j + 1), '7m'), 'Auswahl');
$r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', '01.05.' . ($j + 1), 'einmal'); $id = (int)$von('Eva')['id']; check($r->schritt($id, 'erledigt', 'Carla') === 'Erledigt.' && $von('Eva') === [], 'einmal: kein nächster Termin');
check(str_starts_with($r->schritt($id, 'offen', 'Carla'), 'Zurückgenommen') && $von('Eva')['stand'] === 'offen', 'zurücknehmen');

// ---- Aus dem Modul Auswertung
mkdir("$dir/ausw"); $pdo->exec('DELETE FROM posten'); $n = 0;
$r->anlaesseMelden(); $m = array_column(json_decode((string)file_get_contents("$dir/ausw/erinnerung-anlaesse.json"), true)['anlaesse'], null, 'id'); check($m[2]['fuer'] === 'gu' && $m[2]['auto'] === false && !isset($m[1]['fuer']), 'das Modul erfährt, welcher Anlass gemeint ist');
$auswahl = static function (array $abstand, array $mehr = []) use ($dir, $r, &$n): array {
    $k = sprintf('%016x', ++$n); file_put_contents("$dir/ausw/recall-auswahl-$k.json", json_encode($mehr + ['format' => 1, 'kennung' => $k, 'ziel' => 'recall', 'anlass' => 2, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => array_map('strval', array_keys($abstand)), 'abstand' => (object)$abstand]));
    $vor = count($r->auswahlStand()); $alt = $r->auswahlStand()[0] ?? null; $r->auswahlMeldungen(); $neu = $r->auswahlStand()[0] ?? null; return $vor === count($r->auswahlStand()) && $neu === $alt ? [] : $neu['zahlen'];
};
$letztes = ($j - 1) . '-09-14';
check($auswahl(['1' => ['2j', $letztes, 'hzv'], '2' => ['1j', $letztes, 'hzv'], '3' => ['3j', ($j - 1) . '-03', 'kv'], '4' => ['2j', '', 'hzv']]) === ['neu' => 4], 'vier vorgemerkt');
check([$von('Eva')['faellig'], $von('Ben')['faellig'], $von('Udo')['faellig'], $von('Ina')['faellig']] === [$jan(1), $jan(0), $jan(2), $heute], 'je Patient der eigene Termin, ohne letzte heute');
check($r->zahlen()[2]['faellig'] === 2 && $r->zahlen()[2]['spaeter'] === 2 && $r->wartend() === 0 && glob("$dir/aus/*") === [], 'vormerken verschickt nichts');
check(!str_contains((string)json_encode($pdo->query('SELECT * FROM posten')->fetchAll()), '_HZV'), 'kein Vertrag in der Basis');
// in die HZV (früher dran), heraus (später dran); schon Fälliges bleibt, gilt aber fürs nächste Mal
check($auswahl(['3' => ['1j', $letztes, 'hzv'], '1' => ['3j', $letztes, 'kv'], '2' => ['3j', $letztes, 'kv']]) === ['schon' => 3, 'angepasst' => 3], 'Abstände angepasst');
check([$von('Udo')['faellig'], $von('Eva')['faellig'], $von('Ben')['faellig'], $von('Ben')['abstand']] === [$jan(0), $jan(2), $jan(0), '3j'], 'nur Späteres verschoben');
check($auswahl(['1' => ['3j', $letztes, 'kv']]) === ['schon' => 1], 'nichts zu ändern');
$r->schritt((int)$von('Ben')['id'], 'erledigt', 'Carla'); check($von('Ben')['faellig'] === $jan(3) && $von('Ben')['abstand_von'] === 'kv', 'nach dem Abhaken gilt der neue');
check($auswahl(['2' => ['2j', $letztes, 'hzv']]) === ['schon' => 1, 'angepasst' => 1] && $von('Ben')['faellig'] === $jan(2) && $von('Ben')['letzte'] === $heute, 'das Abhaken ist neuer als die letzte Sicherung');
// Termin vergeben, von Hand verschoben, von Hand gewählt: bleibt
$pdo->exec("UPDATE posten SET termin_tag = '" . $jan(1) . "' WHERE rid = {$rid['Ben']}"); $auswahl(['2' => ['1j', $letztes, 'hzv']]); check($von('Ben')['faellig'] === $jan(2) && $von('Ben')['abstand'] === '1j', 'mit Termin nicht verschoben');
$r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', '01.05.' . ($j + 2)); $auswahl(['1' => ['1j', $letztes, 'hzv']]); check($von('Eva')['faellig'] === ($j + 2) . '-05-01', 'von Hand gesetztes Datum bleibt');
$r->schritt((int)$von('Eva')['id'], 'spaeter', 'Carla', '01.05.' . ($j + 2), '3j'); check($auswahl(['1' => ['2j', $letztes, 'hzv']]) === ['schon' => 1] && $von('Eva')['abstand'] === '3j', 'von Hand gewählter Abstand bleibt');
// Nicht mehr eingeschrieben: nur anpassen, nie neu
check($auswahl(['5' => ['3j', $letztes, 'kv']], ['nur' => ['5']]) === [] && $von('Kai') === [], 'nicht neu vorgemerkt'); $auswahl(['5' => ['1j', ($j) . '-01', 'hzv']]); check($von('Kai')['faellig'] === $jan(1), 'erst später dran');
check($auswahl(['5' => ['3j', ($j) . '-01', 'kv']], ['nur' => ['5']]) === ['angepasst' => 1] && $von('Kai')['faellig'] === $jan(3), 'heraus aus der HZV');
// Vor Kurzem erinnert und inzwischen untersucht: die nächste darf vorgemerkt werden; sonst nicht
$pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = " . (time() - 86400) . " WHERE rid = {$rid['Kai']}"); check($auswahl(['5' => ['1j', $letztes, 'hzv']]) === ['kuerzlich' => 1] && $auswahl(['5' => ['1j', "$j-01", 'hzv']]) === ['neu' => 1], 'kürzlich');
foreach ([['5' => ['2j', '9999-01', 'hzv']], ['5' => ['2j', 'gestern', 'hzv']], ['5' => ['zwei', '', 'hzv']], ['5' => ['2j', '', 'AOK']], ['5' => ['2j', '']], ['5' => [['2j'], '', 'hzv']]] as $falsch) check($auswahl($falsch) === [], 'Ungültiges verworfen: ' . json_encode($falsch));
check($auswahl(['5' => ['2j', '', 'hzv']], ['nummern' => ['4']]) === [] && $auswahl([], ['nummern' => array_map('strval', range(1, 5001))]) === [], 'Abstand ohne Nummer, zu viele');
$pdo->exec('DELETE FROM posten'); $auswahl(['5' => ['2j', $letztes, 'hzv']], ['ziel' => 'anruf']); check($von('Kai')['faellig'] === $heute && $von('Kai')['abstand'] === '', 'Anrufliste: wie bisher jetzt');

// ---- Von Hand gesetztes Datum, „wie der Anlass“, einmal, nachgetragen
$pdo->exec('DELETE FROM posten'); $zahl = static fn(string $wer, string $stand = 'offen'): int => (int)$pdo->query("SELECT COUNT(*) FROM posten WHERE rid = {$rid[$wer]} AND stand = '$stand'")->fetchColumn(); $eid = static fn(string $wer, string $stand = 'offen'): int => (int)$pdo->query("SELECT id FROM posten WHERE rid = {$rid[$wer]} AND stand = '$stand' ORDER BY id DESC")->fetchColumn();
$r->vormerken($rid['Eva'], 2, '01.06.' . ($j + 1), 'Carla'); $auswahl(['1' => ['2j', $letztes, 'hzv']]); check($von('Eva')['faellig'] === ($j + 1) . '-06-01' && $von('Eva')['abstand'] === '2j', 'ohne eigenen Abstand vorgemerkt: Datum von Hand bleibt, der Abstand gilt danach');
$r->vormerken($rid['Ben'], 2, Zeiten::lang($heute), 'Carla'); $r->schritt($eid('Ben'), 'erledigt', 'Carla'); $auswahl(['2' => ['2j', $letztes, 'hzv']]); check($von('Ben')['faellig'] === $jan(2), 'berechnetes Datum folgt');
$r->schritt($eid('Ben'), 'spaeter', 'Carla', Zeiten::lang($jan(2)), ''); check($auswahl(['2' => ['1j', $letztes, 'hzv']]) === ['schon' => 1] && $von('Ben')['faellig'] === $jan(3) && $von('Ben')['abstand'] === '', '„wie der Anlass“ von Hand gewählt bleibt');
check($auswahl(['4' => ['einmal', ($j - 3) . '-05', 'kv']]) === ['verbraucht' => 1] && $von('Ina') === [] && $auswahl(['4' => ['einmal', '', 'kv']]) === ['neu' => 1], 'einmal und schon untersucht: nicht mehr');
foreach ([['1j', "$j-01-07", ($j - 1) . '-12-15', '', $jan(0), 'im Dezember untersucht, im Januar abgehakt'], ['1j', "$j-01-07", ($j - 1) . '-12', '', $jan(0), 'nur der Monat bekannt'], ['1j', "$j-01-07", ($j - 1) . '-05-02', '', $jan(1), 'lange davor: das Abhaken zählt'], ['1j', "$j-01-07", ($j - 1) . '-11-20', ($j - 1) . '-11-20', $jan(1), 'war beim Vormerken schon bekannt']] as [$a, $ab, $l, $kannte, $soll, $was]) foreach ([true, false] as $folge) {
    $pdo->exec("DELETE FROM posten WHERE rid = {$rid['Kai']}"); $t = (int)strtotime("$ab 10:00:00"); $pdo->exec("INSERT INTO posten (rid, anlass, faellig, stand, erledigt, erstellt, letzte, untersucht) VALUES ({$rid['Kai']}, 2, '$ab', 'erledigt', $t, 1, '$kannte', '$ab')");
    if ($folge) $pdo->exec("INSERT INTO posten (rid, anlass, faellig, erstellt, abstand, abstand_von, letzte) VALUES ({$rid['Kai']}, 2, '" . $jan(1) . "', $t, '1j', 'hzv', '$ab')");
    $auswahl(['5' => [$a, $l, 'hzv']]); check($von('Kai')['faellig'] === $soll, $was . ($folge ? ', schon vorgemerkt' : '') . ': ' . $von('Kai')['faellig']); $auswahl(['5' => [$a, $l, 'hzv']]); check($von('Kai')['faellig'] === $soll, "$was: bleibt so");
}

// ---- Termin im Kalender: Sein Tag zählt, nicht der Tag, an dem er vergeben wird
$pdo->exec('DELETE FROM posten'); $pdo->exec("UPDATE anlaesse SET terminart = 'gu' WHERE id = 2"); $melden = static function (string $w, array $d) use ($r): void { (new ReflectionMethod($r, $w))->invoke($r, $d, time()); }; $um = static fn(int $jahre, string $mt): string => ($j + $jahre) . '-' . $mt;
$auswahl(['2' => ['1j', $letztes, 'hzv']]); $w = ['kennung' => '0123456789abcdef', 'art' => 'gu', 'nummer' => '2', 'geburt' => '1970-02-01', 'stand' => 'vergeben']; $melden('wartelisteMeldung', $w + ['tag' => $um(1, '01-14')]);
check($zahl('Ben', 'erledigt') === 1 && $von('Ben')['faellig'] === $jan(2) && $von('Ben')['letzte'] === $um(1, '01-14') && !in_array('Ben', array_column($r->liste(2, 'faellig', 200, $jan(1)), 'vorname'), true), 'Warteliste, Termin im Januar: am 1. Januar nicht wieder fällig');
$auswahl(['2' => ['2j', $heute, 'hzv']]); check($von('Ben')['faellig'] === $jan(3), 'der Termin ist neuer als die letzte Leistung'); $melden('wartelisteMeldung', $w + ['tag' => $heute]); check($von('Ben')['faellig'] === $jan(2), 'vorverlegt ins alte Jahr');
$melden('wartelisteMeldung', ['kennung' => $w['kennung'], 'stand' => 'abgesagt']); check($zahl('Ben') === 1 && $zahl('Ben', 'erledigt') === 0 && $von('Ben')['faellig'] === $jan(0) && $von('Ben')['abstand'] === '2j', 'abgesagt: wieder fällig, mit dem angepassten Abstand');
$r->vormerken($rid['Udo'], 2, Zeiten::lang($heute), 'Carla'); $id = $eid('Udo'); $d = ['posten' => $id, 'nummer' => '3', 'geburt' => '1970-02-01']; $melden('terminMeldung', $d + ['stand' => 'vergeben', 'tag' => $um(1, '01-20')]); check($von('Udo')['faellig'] === $jan(4), 'am Tresen vergeben: ebenso');
$auswahl(['3' => ['2j', $um(-2, '09-14'), 'hzv']]); check($von('Udo')['faellig'] === $jan(3), 'angepasst'); $melden('terminMeldung', $d + ['stand' => 'verlegt', 'tag' => $heute]); check($von('Udo')['faellig'] === $jan(2) && $von('Udo')['letzte'] === $heute, 'verlegt');
$melden('terminMeldung', $d + ['stand' => 'abgesagt', 'tag' => $heute]); check($zahl('Udo') === 1 && $eid('Udo') === $id && $von('Udo')['faellig'] === $heute && $von('Udo')['abstand'] === '2j', 'nach dem Anpassen abgesagt: Die Erinnerung kommt zurück');
$melden('terminMeldung', $d + ['stand' => 'verlegt', 'tag' => $um(1, '03-01')]); check($zahl('Udo') === 1 && $eid('Udo') === $id, 'verlegt hakt nie ab'); $melden('terminMeldung', $d + ['stand' => 'vergeben', 'tag' => 'x']); check($von('Udo')['faellig'] === $jan(2), 'ohne Tag: heute');
$r->schritt($eid('Udo'), 'spaeter', 'Carla', '01.05.' . ($j + 2)); $melden('terminMeldung', $d + ['stand' => 'verlegt', 'tag' => $um(1, '03-01')]); $melden('terminMeldung', $d + ['stand' => 'abgesagt']); check($von('Udo')['faellig'] === $um(2, '05-01') && $zahl('Udo', 'erledigt') === 1, 'von Hand verschoben: bleibt'); $pdo->exec("UPDATE anlaesse SET terminart = '' WHERE id = 2");

// ---- Gleicher 1. Januar: Wer am längsten wartet, steht vorn und geht zuerst hinaus
$pdo->exec('DELETE FROM posten'); $auswahl(['1' => ['1j', ($j - 1) . '-11-02', 'hzv'], '2' => ['1j', ($j - 1) . '-02-03', 'hzv'], '3' => ['2j', ($j - 2) . '-05', 'hzv'], '4' => ['1j', ($j - 1) . '-06-30', 'hzv']]);
check(array_column($r->liste(2, 'faellig'), 'vorname') === ['Udo', 'Ben', 'Ina', 'Eva'], 'Reihenfolge der Liste'); $r->schicken(2, 'Carla'); check(array_column($r->liste(2, 'warte'), 'vorname') === ['Udo', 'Ben', 'Ina', 'Eva'], 'Reihenfolge der Warteliste');
$t = (int)strtotime('2026-12-22 10:00:00'); file_put_contents("$dir/meld/recall-briefkasten.json", json_encode(['format' => 1, 'url' => 'https://bogen.example.org', 'abbestellen' => true, 'zeit' => $t]));
check($r->lauf($t)['uebergeben'] === 1 && ($z = $pdo->query("SELECT rid FROM posten WHERE stand = 'unterwegs'")->fetchAll(PDO::FETCH_COLUMN)) == [$rid['Udo']], 'die Grenze des Versands bremst, der Älteste zuerst');
check(!preg_match('/HZV|Jahre|zuletzt/', implode('', array_map('file_get_contents', glob("$dir/aus/*.json")))), 'nichts davon in der Nachricht');

// ---- Anlässe: Hautkrebs-Screening als Vorschlag, eigener Abstand der Praxis bleibt
check($r->anlassVorschlaege() === ['haut' => 'Hautkrebs-Screening'], 'nur vorgeschlagen, nicht angelegt'); $h = $r->anlassAnlegen('haut'); check($r->anlaesse()[$h]['fuer'] === 'haut' && Recall::rhythmus($r->anlaesse()[$h]) === 'alle 2 Jahre' && (int)$r->anlaesse()[$h]['auto'] === 0 && $r->anlassVorschlaege() === [] && $r->zahlen()[$h]['spaeter'] === 0, 'angelegt'); $wirft(fn() => $r->anlassAnlegen('haut'), 'schon');
$k = $r->anlassSpeichern(0, ['name' => 'Kontrolle', 'art' => 'jahre', 'jahre' => '2']); check($r->anlaesse()[$k]['fuer'] === '' && Recall::termin($r->anlaesse()[$k], '2026-12-31', true) === '2028-01-01' && Recall::termin($r->anlaesse()[$k], '2026-12-31') === '2026-12-31', 'eigener Anlass in Kalenderjahren');
$wirft(fn() => $r->anlassSpeichern(0, ['name' => 'X', 'art' => 'jahre', 'jahre' => '0']), 'Kalenderjahre'); $wirft(fn() => $r->anlassSpeichern(0, ['name' => 'X', 'art' => 'jahre', 'jahre' => '1', 'fuer' => 'zahn']), 'Auswahl');

// ---- Umstellung einer Datei der Fassung 5
$alt = static function (string $name, int $abstand, array $posten) use ($dir, $env): array {
    $o = "$dir/alt/" . bin2hex(random_bytes(3)); mkdir($o); copy("$dir/recall.sqlite", "$o/recall.sqlite"); $p = new PDO("sqlite:$o/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $p->exec('DELETE FROM posten'); foreach (['abstand', 'abstand_von', 'letzte', 'untersucht'] as $s) $p->exec("ALTER TABLE posten DROP COLUMN $s"); $p->exec("DELETE FROM anlaesse WHERE id > 5; ALTER TABLE anlaesse DROP COLUMN fuer; UPDATE anlaesse SET name = '$name', art = 'abstand', abstand = $abstand WHERE id = 2; PRAGMA user_version = 5");
    foreach ($posten as $x) $p->exec("INSERT INTO posten (rid, anlass, faellig, stand, erledigt, erstellt) VALUES ($x[0], 2, '$x[1]', '$x[2]', $x[3], $x[4])");
    unset($p); $r = new Recall($env->db, new Zeiten($env->db), $o); return [$r->anlaesse()[2], array_column((new PDO("sqlite:$o/recall.sqlite"))->query("SELECT rid, faellig, letzte FROM posten WHERE stand = 'offen'")->fetchAll(PDO::FETCH_ASSOC), null, 'rid')];
};
$t1 = (int)strtotime(($j - 1) . '-06-15 11:00:00'); $neu = ($j + 2) . '-06-15';
$daten = [[$rid['Eva'], ($j - 1) . '-06-01', 'erledigt', $t1, 1], [$rid['Eva'], $neu, 'offen', 0, $t1], [$rid['Ben'], ($j + 1) . '-04-01', 'offen', 0, 5], [$rid['Udo'], ($j - 1) . '-06-01', 'erledigt', $t1, 1], [$rid['Udo'], ($j + 1) . '-02-02', 'offen', 0, $t1]];
[$a, $p] = $alt('Gesundheitsuntersuchung', 36, $daten); check([$a['art'], (int)$a['abstand'], $a['fuer']] === ['jahre', 3, 'gu'], 'aus 36 Monaten wird jedes dritte Kalenderjahr');
check([$p[$rid['Eva']]['faellig'], $p[$rid['Eva']]['letzte'], $p[$rid['Ben']]['faellig'], $p[$rid['Udo']]['faellig']] === [$jan(2), ($j - 1) . '-06-15', ($j + 1) . '-04-01', ($j + 1) . '-02-02'], 'berechnete Termine auf den 1. Januar, von Hand gesetzte bleiben: ' . json_encode($p));
[$a, $p] = $alt('Gesundheitsuntersuchung', 24, $daten); check([$a['art'], (int)$a['abstand'], $a['fuer']] === ['abstand', 24, 'gu'] && $p[$rid['Eva']]['faellig'] === $neu, 'selbst geänderter Abstand bleibt');
[$a] = $alt('Check-up', 36, []); check($a['art'] === 'jahre' && $a['fuer'] === 'gu', 'umbenannt'); [$a] = $alt('Zahnkontrolle', 36, []); check($a['art'] === 'abstand' && $a['fuer'] === '', 'etwas anderes daraus gemacht');

// ---- Seite
$manifest = json_decode((string)shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules')), true)['modules']; $ohne = $env->modules;
$env->modules = Praxisherz\Core\Modules::fromArray(array_values(array_filter($manifest, static fn(array $m): bool => $m['module']['id'] === 'auswertung'))); $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
[$b] = admin_browser($env); $sr = new Recall($env->db, new Zeiten($env->db), $env->config->dataDir);
$sr->vormerken($rid['Eva'], 2, Zeiten::lang($heute), 'Carla'); $k = sprintf('%016x', 999); file_put_contents("$dir/ausw/recall-auswahl-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'ziel' => 'recall', 'anlass' => 2, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => ['1', '2'], 'abstand' => ['1' => ['1j', $letztes, 'hzv'], '2' => ['2j', $letztes, 'hzv']]]));
$sr->auswahlMeldungen(); $sr->schritt((int)$sr->liste(2, 'spaeter')[0]['id'], 'spaeter', 'Carla', Zeiten::lang($jan(1))); $k = sprintf('%016x', 1000);
file_put_contents("$dir/ausw/recall-auswahl-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'ziel' => 'recall', 'anlass' => 2, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => ['2'], 'abstand' => ['2' => ['1j', "$j-01-05", 'hzv']]])); $sr->auswahlMeldungen();
$h = $b->get('/verwaltung/recall')->body; check(str_contains($h, '1 Abstand angepasst'), 'Rückmeldung: ' . substr((string)strstr($h, 'id="auswahl"'), 0, 900));
$h = $b->get('/verwaltung/recall?anlass=2&gruppe=spaeter')->body; check(str_contains($h, 'jedes Jahr (HZV)') && str_contains($h, "zuletzt 01/$j") && str_contains($h, 'fällig ab 01.01.' . ($j + 1)) && str_contains($h, 'liefert das Modul Auswertung') && str_contains($h, '<select name="abstand">') && str_contains($h, 'Datum und Abstand'), 'Liste');
$x = $sr->liste(2, 'spaeter')[0]; check($b->post('/verwaltung/recall', ['aktion' => 'schritt', 'was' => 'spaeter', 'id' => (string)$x['id'], 'anlass' => '2', 'gruppe' => 'spaeter', 'datum' => Zeiten::lang($x['faellig']), 'abstand' => '3j'])->status === 303 && $sr->liste(2, 'spaeter')[0]['faellig'] === $jan(3), 'von Hand umgestellt');
check(str_contains(json_encode($sr->fuerPatient($rid['Ben'])), '01.01.' . ($j + 3)) && $sr->fuerPatient($rid['Ben'])[0]['termin']['ab'] === $jan(3), 'Patientenkarte und Kalender: richtiges Datum');
check(str_contains($b->get('/verwaltung/recall?ansicht=einstellungen')->body, 'Hautkrebs-Screening anlegen') && $b->post('/verwaltung/recall', ['aktion' => 'anlass-vorschlag', 'fuer' => 'haut'])->status === 303 && !str_contains($b->get('/verwaltung/recall?ansicht=einstellungen')->body, 'Hautkrebs-Screening anlegen'), 'Vorschlag mit einem Klick');
$h = $b->get('/verwaltung/recall?bearbeiten=2')->body; check(str_contains($h, 'name="jahre"') && str_contains($h, 'value="3"') && str_contains($h, '<option value="gu" selected>'), 'Felder am Anlass');
$env->modules = $ohne; $env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $ohne); $h = $b->get('/verwaltung/recall?anlass=2&gruppe=spaeter')->body; check(str_contains($h, 'unter „Datum und Abstand“') && !str_contains($h, 'Modul Auswertung') && !str_contains($b->get('/verwaltung/recall?ansicht=einstellungen')->body, 'anlegen</button>'), 'ohne das Modul: von Hand, auch wenn sein Ordner noch da ist'); check(!str_contains($h = $b->get('/verwaltung/recall?bearbeiten=2')->body, 'name="fuer"') && $b->post('/verwaltung/recall', ['aktion' => 'anlass', 'id' => '2', 'name' => 'Gesundheitsuntersuchung', 'art' => 'jahre', 'jahre' => '3', 'symbol' => 'checkliste'])->status === 303 && $sr->anlaesse()[2]['fuer'] === 'gu', 'Feld fehlt, Zuordnung bleibt');
echo "recall_abstand ok\n";
