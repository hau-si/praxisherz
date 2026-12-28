<?php
declare(strict_types=1);
// Recall: Auswahl „Einladen oder anrufen“ aus der Auswertung (Ziel „beide“), Anlass „DMP-Kontrolle“ beim ersten Benutzen, Rückmeldung nur mit Zahlen. Nur erfundene Daten.
require __DIR__ . '/lib.php';

use Praxisherz\Core\{Recall, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env(); $dir = tmpdir(); foreach (['patienten', 'aus', 'meld', 'sono', 'dok', 'ausw'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw";
$pat = static fn(string $nr, string $vor, string $mail = '', string $tel = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => $mail, 'tel' => [$tel]], 'patient', 'Test');
$rid = ['1' => $pat('1', 'Eva', 'eva@example.org'), '2' => $pat('2', 'Ben', '', '0170 2222222'), '3' => $pat('3', 'Udo', '', '030 1234567'), '4' => $pat('4', 'Ina', 'ina@example.org'), '5' => $pat('5', 'Kai', 'kai@example.org'), '6' => $pat('6', 'Tom', 'tom@example.org')];
foreach (['1' => 'ja', '2' => 'ja', '3' => 'ja', '5' => 'nein', '6' => 'ja'] as $n => $s) Verzeichnis::einwilligungSetzen($rid[$n], $s, 'muendlich', 'Test', null, 'erinnerung');
(new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET gestorben = '2026-10-01' WHERE nummer = '6'");
$r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
$pdo = new PDO("sqlite:$dir/recall.sqlite"); $lesen = static fn(string $o): array => json_decode((string)file_get_contents("$dir/$o/erinnerung-anlaesse.json"), true)['anlaesse'];
$dmp = static function () use (&$r): array { return array_values(array_filter($r->anlaesse(), static fn(array $a): bool => $a['quelle'] === 'dmp')); };

// Der Anlass steht zur Auswahl, angelegt wird er erst beim ersten Benutzen
$r->anlaesseMelden(); $l = $lesen('ausw'); check(end($l) === ['id' => -1, 'name' => 'DMP-Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal', 'fuer' => 'dmp'] && $dmp() === [] && !str_contains((string)file_get_contents("$dir/dok/erinnerung-anlaesse.json"), 'dmp') && !in_array(-1, array_column($lesen('dok'), 'id'), true), 'nur für die Auswertung');
$n = 0; $pdo->exec("INSERT INTO anlaesse (name, symbol, art, vorlauf, text, quelle) VALUES ('dmp-kontrolle', 'glocke', 'eintrag', 0, 'Diabetes-Kontrolle', '')"); $nicht = [];      // von Hand angelegt: wird übernommen, der Text nach außen nicht
$auswahl = static function (string $ziel, array $nummern, int $anlass = -1) use ($dir, &$r, &$n, &$nicht): array {
    $id = sprintf('%016x', ++$n); file_put_contents("$dir/ausw/recall-auswahl-$id.json", json_encode(['format' => 1, 'kennung' => $id, 'ziel' => $ziel, 'anlass' => $anlass, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => $nummern])); $r->auswahlMeldungen();
    check(glob("$dir/ausw/recall-auswahl-*") === [], 'Datei gelesen'); $e = json_decode((string)file_get_contents("$dir/ausw/recall-ergebnis.json"), true); check($e['format'] === 1 && $e['ergebnisse'][0]['kennung'] === $id && $e['ergebnisse'][0]['ziel'] === $ziel, 'Rückmeldung'); $nicht = $e['ergebnisse'][0]['nicht']; return $e['ergebnisse'][0]['zahlen'];
};

// Aufteilen: Ja und E-Mail oder Handy → vorgemerkt; Festnetz oder kein Ja → anrufen; Nein, verstorben, unbekannt → gar nicht
$z = $auswahl('beide', ['1', '2', '3', '4', '5', '6', '99']); check($z === ['neu' => 4, 'anruf' => 2, 'nein' => 1, 'weg' => 1, 'fehlen' => 1] && (static function (array $x): array { sort($x); return $x; })($nicht) === [4, 5, 6], 'Zahlen: ' . json_encode([$z, $nicht]));
check(count($dmp()) === 1 && $dmp()[0]['name'] === 'dmp-kontrolle' && $dmp()[0]['text'] === 'Kontrolltermin' && (int)$dmp()[0]['vorlauf'] === 0, 'Anlass angelegt, nach außen „Kontrolltermin“'); $id = (int)$dmp()[0]['id'];
$namen = static fn(string $s): array => (static function (array $x): array { sort($x); return $x; })(array_column($r->liste($id, $s), 'vorname')); check($namen('faellig') === ['Ben', 'Eva'] && $namen('anrufen') === ['Ina', 'Udo'], 'Listen: ' . json_encode([$namen('faellig'), $namen('anrufen')]));
check($r->wartend() === 0 && glob("$dir/aus/*") === [], 'nichts verschickt'); $r->schicken($id, 'Carla'); check($r->wartend() === 2, 'nur die mit Ja');
check($auswahl('beide', ['1', '3']) === ['schon' => 2] && $nicht === [], 'nichts doppelt'); $r->anlaesseMelden(); $l = array_column($lesen('ausw'), null, 'id'); check($l[$id]['fuer'] === 'dmp' && !isset($l[-1]) && count($dmp()) === 1, 'danach mit seiner Nummer');
$auswahl('recall', ['4'], -1); check(count($dmp()) === 1, 'alte Kennung legt keinen zweiten an');
$roh = (string)file_get_contents("$dir/ausw/recall-ergebnis.json"); check(preg_match('/Eva|Beispiel|Carla|nummer|dmp/i', $roh) === 0 && (fileperms("$dir/ausw/recall-ergebnis.json") & 0777) === 0644, 'nur Zahlen');
// „Kontrolltermin“ (0) wird jetzt ebenfalls angelegt statt verworfen; Unbekanntes bleibt weg
check($auswahl('recall', ['1'], 0) === ['neu' => 1] && in_array('brief', array_column($r->anlaesse(), 'quelle'), true), 'Kontrolltermin'); $vor = count($r->auswahlStand());
file_put_contents("$dir/ausw/recall-auswahl-ffffffffffffffff.json", json_encode(['format' => 1, 'kennung' => 'ffffffffffffffff', 'ziel' => 'beide', 'anlass' => -2, 'wer' => 'x', 'zeit' => time(), 'nummern' => ['1']])); check($r->auswahlMeldungen() === 0 && count($r->auswahlStand()) === $vor, 'unbekannter Anlass');
$h = (string)(new ReflectionMethod(Praxisherz\Core\RecallSeite::class, 'auswahl'))->invoke(new Praxisherz\Core\RecallSeite($r, 'x')); check(str_contains($h, '2 dmp-kontrolle im Recall, 2 zum Anrufen'), 'Seite nennt beide Zahlen: ' . strip_tags($h));
// Üblicher Fall: Es gibt ihn noch nicht, dann entsteht er
mkdir("$dir/neu"); $r = new Recall($env->db, new Zeiten($env->db), "$dir/neu", ['name' => 'P', 'telefon' => '', 'signatur' => 'S']); check($dmp() === [] && $auswahl('beide', ['1', '3']) === ['neu' => 2, 'anruf' => 1] && [$dmp()[0]['name'], $dmp()[0]['text']] === ['DMP-Kontrolle', 'Kontrolltermin'], 'neu angelegt');
// Reihenfolge: nach der Zeit im Inhalt, nicht nach dem zufälligen Namen; in derselben Sekunde „weg“ zuletzt
mkdir("$dir/folge"); $r = new Recall($env->db, new Zeiten($env->db), "$dir/folge", ['name' => 'P', 'telefon' => '', 'signatur' => 'S']); $jetzt = time();
$lege = static function (string $id, string $ziel, int $zeit, array $nummern = ['1']) use ($dir): void { $id = str_pad($id, 16, '0', STR_PAD_LEFT); file_put_contents("$dir/ausw/recall-auswahl-$id.json", json_encode(['format' => 1, 'kennung' => $id, 'ziel' => $ziel, 'anlass' => -1, 'wer' => 'Carla', 'zeit' => $zeit, 'nummern' => $nummern])); };
$offen = static function () use ($dir): int { return (int)(new PDO("sqlite:$dir/folge/recall.sqlite"))->query("SELECT COUNT(*) FROM posten WHERE stand IN ('offen', 'warte')")->fetchColumn(); };
$lege('f', 'beide', $jetzt); $lege('1', 'weg', $jetzt); check($r->auswahlMeldungen($jetzt) === 1 && $offen() === 0, 'gleich zurückgenommen: bleibt weg');
$lege('f', 'beide', $jetzt - 9); $lege('2', 'weg', $jetzt - 8); $lege('1', 'beide', $jetzt - 7); check($r->auswahlMeldungen($jetzt) === 2 && $offen() === 1, 'danach wieder eingeladen: steht da');
$lege('1', 'weg', $jetzt); $r->auswahlMeldungen($jetzt); check($offen() === 0, 'leer');
// Mehr als 50 auf einmal: Ungültiges ist gleich weg, die ältesten kommen zuerst, der Rest beim nächsten Mal
for ($i = 1; $i <= 52; $i++) $lege(dechex(4096 - $i), $i === 52 ? 'weg' : 'beide', $jetzt - 100 + $i, [$i === 51 || $i === 52 ? '2' : '1']);
for ($i = 1; $i <= 60; $i++) file_put_contents(sprintf("$dir/ausw/recall-auswahl-%016x.json", $i), 'x');
$r->auswahlMeldungen($jetzt); $rest = array_map(static fn(string $f): int => json_decode((string)file_get_contents($f), true)['zeit'] - $jetzt + 100, glob("$dir/ausw/recall-auswahl-*") ?: []); sort($rest); check($rest === [51, 52] && $offen() === 1, 'die ältesten 50: ' . json_encode($rest));
$r->auswahlMeldungen($jetzt); check(glob("$dir/ausw/recall-auswahl-*") === [] && $offen() === 1, 'der Rest danach, in der richtigen Reihenfolge');
echo "recall_beide ok\n";
