<?php
declare(strict_types=1);
// Recall, Einladung für ein Quartal (Auswahl aus der Auswertung): nach zwei Wochen noch einmal, „schon gefragt“ je Quartal, zurücknehmen, Link zum Fragebogen in E-Mail und SMS. Nur erfundene Daten.
require __DIR__ . '/lib.php';

use Praxisherz\Core\{Recall, RecallSeite, Terminzeiten, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env(); $dir = tmpdir(); foreach (['patienten', 'aus', 'meld', 'sono', 'dok', 'ausw', 'kal'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw"; Recall::$kalender = Terminzeiten::$ordner = "$dir/kal";
$pat = static function (string $nr, string $vor, string $mail = '', string $tel = ''): int { $r = Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => $mail, 'tel' => [$tel]], 'patient', 'Test'); Verzeichnis::einwilligungSetzen($r, 'ja', 'muendlich', 'Test', null, 'erinnerung'); return $r; };
$eva = $pat('1', 'Eva', 'eva@example.org'); $ben = $pat('2', 'Ben', '', '0170 2222222'); $ina = $pat('3', 'Ina', 'ina@example.org'); $udo = $pat('4', 'Udo', 'udo@example.org');
$r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
$pdo = new PDO("sqlite:$dir/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$eins = static fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
$n = 0;
$auswahl = static function (string $ziel, array $nummern, string $quartal, int $t, int $anlass = -1) use ($dir, $r, &$n): array {
    $id = sprintf('%016x', ++$n);
    file_put_contents("$dir/ausw/recall-auswahl-$id.json", json_encode(['format' => 1, 'kennung' => $id, 'ziel' => $ziel, 'anlass' => $anlass, 'wer' => 'Carla', 'zeit' => $t, 'nummern' => $nummern] + ($quartal !== '' ? ['quartal' => $quartal] : [])));
    $r->auswahlMeldungen($t);
    $e = json_decode((string)@file_get_contents("$dir/ausw/recall-ergebnis.json"), true)['ergebnisse'][0] ?? [];
    return ($e['kennung'] ?? '') === $id ? $e['zahlen'] : ['abgelehnt' => 1];
};
// Die Zeit läuft hier voraus, „fällig“ rechnet mit heute
$schicken = static function (int $anlass, string $wer, int $nur = 0) use ($pdo, $r): int { $pdo->exec("UPDATE posten SET faellig = '" . Zeiten::heute() . "' WHERE stand = 'offen'"); return $r->schicken($anlass, $wer, $nur); };
$werktag = static function (int $ab): int { $t = (int)strtotime(date('Y-m-d', $ab) . ' 09:00:00'); while ((int)date('N', $t) > 5) $t = (int)strtotime(date('Y-m-d', $t) . ' 09:00:00 +1 day'); return $t; };
// Die Dateien sind so alt wie die Uhr des Tests: Sonst gälten sie als „seit einem Tag nicht abgeholt“, wenn der nächste Werktag mehr als 24 Stunden entfernt ist
$lauf = static function (int $t) use ($r, $dir): array { foreach (glob("$dir/kal/*.json") ?: [] as $f) touch($f, $t); clearstatcache(); file_put_contents("$dir/meld/recall-briefkasten.json", json_encode(['format' => 1, 'url' => 'https://bogen.example.org', 'abbestellen' => true, 'zeit' => $t])); return $r->lauf($t); };
$jobs = static fn(): array => array_map(static fn($f) => ['datei' => $f] + (array)json_decode((string)file_get_contents($f), true), glob("$dir/aus/*.json") ?: []);
$raus = static function (int $t) use ($jobs, $lauf): void { foreach ($jobs() as $j) { unlink($j['datei']); file_put_contents(substr($j['datei'], 0, -5) . '.ergebnis', json_encode(['stand' => 'gesendet', 'meldung' => '', 'zeit' => $t])); } $lauf($t + 60); };
$anfrage = static fn(): array => array_map(static fn($f) => (array)json_decode((string)file_get_contents($f), true), glob("$dir/kal/recall-link-*.json") ?: []);
$m = 0; $sagt = static function (array $d, int $t) use ($dir, &$m): void { $k = sprintf('%016x', ++$m); file_put_contents("$dir/kal/recall-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'zeit' => $t] + $d)); };

// ---- Der Kalender wird auch ohne Terminart am Anlass gefragt; Terminlink und Fragebogen stehen in einer Nachricht --------------------
$t = $werktag(time() + 86400);
check($auswahl('recall', ['1', '2'], '2027-1', $t) === ['neu' => 2], 'zwei eingeladen');
$a = array_values(array_filter($r->anlaesse(), static fn(array $a): bool => $a['quelle'] === 'dmp'))[0]; $id = (int)$a['id'];
check((int)$a['nachfassen'] === 2 && $a['terminart'] === '', 'nach zwei Wochen noch einmal');
$schicken($id, 'Carla'); check($lauf($t)['uebergeben'] === 0 && count($anfrage()) === 2 && $anfrage()[0]['art'] === '' && !preg_match('/dmp|Beispiel|2027-1/i', (string)json_encode($anfrage())), 'Kalender gefragt, ohne Anlass, Quartal und Namen');
$k = array_column($anfrage(), 'kennung', 'nummer'); array_map('unlink', glob("$dir/kal/recall-link-*") ?: []);
$termin = 'https://praxis.example.org/?pb#ABCDEFGHIJKLMNOPQRSTUV'; $bogen = 'https://bogen.example.org/f/ABCDEFGHIJKLMNOPQRSTUV#ABCDEFGHIJKLMNOPQRSTUV';
$lang = 'https://online-termine.praxis-am-langen-weg.example.org/?pb#ABCDEFGHIJKLMNOPQRSTUV';
foreach ($k as $nr => $x) $sagt(['was' => 'link', 'link' => $x, 'adresse' => (string)$nr === '2' ? $lang : $termin, 'bogen' => $bogen], $t);
$lauf($t + 60); $lauf($t + 400); $j = array_column($jobs(), null, 'art'); check(count($j) === 2, 'beide hinaus: ' . count($j));
check(str_contains($j['mail']['text'], "Online buchen: $termin\nBitte vorher ausfüllen: $bogen\n") && !preg_match('/dmp/i', $j['mail']['text'] . $j['mail']['betreff']), 'E-Mail mit beiden Links');
check(str_contains($j['sms']['text'], $lang) && !str_contains($j['sms']['text'], '/f/') && !str_contains($j['sms']['text'], 'ausfüllen') && mb_strlen($j['sms']['text']) <= Recall::SMS_MAX, 'SMS zu lang: nur der Terminlink');
$mit = []; foreach (glob("$dir/kal/recall-bogen-*.json") as $f) { $d = (array)json_decode((string)file_get_contents($f), true); $mit[$d['kennung']] = $d['mit']; } check($mit === [$k['1'] => true, $k['2'] => false] || $mit === [$k['2'] => false, $k['1'] => true], 'Kalender erfährt, wo der Fragebogen dabei war');
$lauf($t + 460); check(count(glob("$dir/kal/recall-bogen-*.json")) === 2, 'die Meldung bleibt für den Kalender liegen'); array_map('unlink', glob("$dir/kal/recall-bogen-*"));
$raus($t + 500);

// ---- Zwei Wochen später noch einmal, danach „Bitte anrufen“ ---------------------------------------------------------------------------
check($lauf($t + 13 * 86400)['noch einmal fällig'] === 0, 'nach 13 Tagen noch nicht'); $t2 = $werktag($t + 15 * 86400);
check($lauf($t2)['noch einmal fällig'] === 2 && $r->zahlen(date('Y-m-d', $t2))[$id]['faellig'] === 2, 'nach zwei Wochen wieder fällig');
$schicken($id, 'Carla'); check($eins("SELECT COUNT(*) FROM posten WHERE bogen_url <> ''") === 0, 'der zweite fragt neu nach den Links');
$lauf($t2); foreach ($anfrage() as $x) $sagt(['was' => 'link', 'link' => $x['kennung'], 'adresse' => ''], $t2); array_map('unlink', glob("$dir/kal/recall-link-*") ?: []);
$lauf($t2 + 60); $lauf($t2 + 400); check(count($jobs()) === 2 && !preg_match('/ausfüllen|Online/', implode('', array_column($jobs(), 'text'))), 'ohne Links entfallen die Zeilen'); $raus($t2 + 500);
$t3 = $werktag($t2 + 15 * 86400); $lauf($t3); check($r->zahlen(date('Y-m-d', $t3))[$id]['anrufen'] === 2 && array_unique(array_column($r->liste($id, 'anrufen', 200, date('Y-m-d', $t3)), 'fehler')) === [Recall::OHNE_ANTWORT], 'zweimal ohne Antwort: Bitte anrufen');

// ---- „Schon gefragt“ gilt je Quartal --------------------------------------------------------------------------------------------------
check($auswahl('recall', ['3'], '2026-4', $t) === ['neu' => 1], 'im vierten Quartal eingeladen'); $schicken($id, 'Carla', (int)$eins("SELECT id FROM posten WHERE rid = $ina")); $lauf($t3 + 100); foreach ($anfrage() as $x) $sagt(['was' => 'link', 'link' => $x['kennung'], 'adresse' => ''], $t3); $lauf($t3 + 400); $raus($t3 + 500);
check($auswahl('recall', ['3'], '2026-4', $t3 + 600) === ['kuerzlich' => 1], 'dasselbe Quartal: schon gefragt');
check($auswahl('recall', ['3'], '2027-1', $t3 + 700) === ['neu' => 1], 'das nächste Quartal: neu, auch nach wenigen Tagen');
check($auswahl('recall', ['3'], '2027-1', $t3 + 800) === ['schon' => 1], 'steht schon da');
check($lauf($werktag($t3 + 16 * 86400))['noch einmal fällig'] === 0, 'die Einladung vom letzten Quartal fasst nicht mehr nach');
check($auswahl('recall', ['1'], '2027-1', $t3) === ['schon' => 1] && $auswahl('recall', ['1'], '2027-2', $t3) === ['neu' => 1] && (int)$eins("SELECT COUNT(*) FROM posten WHERE rid = $eva AND stand = 'offen'") === 1 && $eins("SELECT versuch || fehler FROM posten WHERE rid = $eva AND stand = 'offen'") === '0', '„Bitte anrufen“ aus dem alten Quartal beginnt neu');
check($auswahl('recall', ['4'], '', $t) === ['neu' => 1] && $eins("SELECT quartal FROM posten WHERE rid = $udo") === '', 'ohne Quartal wie bisher');
foreach (['2027-5', '27-1', '2027-1 '] as $q) check($auswahl('recall', ['4'], $q, $t) === ['abgelehnt' => 1], "ungültig: $q");
$r->vormerken($udo, 1, Zeiten::lang(Zeiten::heute()), 'x'); $pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = $t WHERE rid = $udo AND anlass = 1"); check($auswahl('recall', ['4'], '2027-1', $t, 1) === ['kuerzlich' => 1] && $auswahl('recall', ['4'], '2027-3', $t, 1) === ['kuerzlich' => 1], 'andere Anlässe: weiter 60 Tage');

// ---- Zurücknehmen: offen und wartend weg, Verschicktes bleibt ohne zweite Erinnerung -----------------------------------------------------
$pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*") ?: []); $t = $werktag($t3 + 30 * 86400);
$auswahl('recall', ['1', '2', '3', '4'], '2027-1', $t); $pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = $t, kennung = 'aaaaaaaaaaaaaaaaaaaaaa', nach = '" . date('Y-m-d', $t + 14 * 86400) . "' WHERE rid = $ina"); $schicken($id, 'Carla', (int)$eins("SELECT id FROM posten WHERE rid = $ben"));
check(($z = $auswahl('weg', ['1', '2', '3', '99'], '', $t)) === ['fehlen' => 1, 'zurueck' => 2, 'bleibt' => 1] && $eins('SELECT group_concat(rid || stand || nach) FROM posten') === "{$ina}gesendet,{$udo}offen", 'zurückgenommen: ' . json_encode($z));
$lauf($werktag($t + 20 * 86400)); check($eins("SELECT stand FROM posten WHERE rid = $ina") === 'gesendet', 'fasst nicht nach');
$h = (string)(new ReflectionMethod(RecallSeite::class, 'auswahl'))->invoke(new RecallSeite($r, 'x')); check(str_contains(strip_tags($h), '2 DMP-Kontrolle zurückgenommen') || $h === '', 'Seite nennt es');
// Gerade unterwegs: geht noch hinaus, danach ist Schluss; scheitert es, wartet nichts mehr
foreach (['gesendet' => ['gesendet', ''], 'fehler' => ['erledigt', '']] as $stand => [$soll]) {
    $pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*") ?: []); $t = $werktag($t + 86400); $auswahl('recall', ['1'], '2027-1', $t); $schicken($id, 'Carla'); $lauf($t); $sagt(['was' => 'link', 'link' => $anfrage()[0]['kennung'], 'adresse' => ''], $t); $lauf($t + 60);
    check($eins('SELECT stand FROM posten') === 'unterwegs' && $auswahl('weg', ['1'], '', $t + 70) === ['bleibt' => 1], 'unterwegs bleibt');
    foreach ($jobs() as $j) { unlink($j['datei']); file_put_contents(substr($j['datei'], 0, -5) . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => 'x', 'zeit' => $t])); } $lauf($t + 120);
    check([$eins('SELECT stand FROM posten'), $eins('SELECT nach FROM posten')] === [$soll, ''], "danach $stand: " . $eins('SELECT stand FROM posten'));
}

// ---- Die Nachricht kommt nicht an: Der Kalender erfährt, dass der Patient auch den Fragebogen nicht hat ------------------------------------
$mitbogen = static function () use ($dir): array { $o = []; foreach (glob("$dir/kal/recall-bogen-*.json") ?: [] as $f) { $o[] = json_decode((string)file_get_contents($f), true)['mit']; unlink($f); } return $o; };
$hin = static function () use ($pdo, $dir, &$t, $werktag, $auswahl, $schicken, $id, $lauf, $sagt, $anfrage, $termin, $bogen): void { $pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*") ?: []); $t = $werktag($t + 86400); $auswahl('recall', ['1'], '2027-1', $t); $schicken($id, 'Carla'); $lauf($t); $sagt(['was' => 'link', 'link' => $anfrage()[0]['kennung'], 'adresse' => $termin, 'bogen' => $bogen], $t); array_map('unlink', glob("$dir/kal/recall-link-*") ?: []); $lauf($t + 60); };
$hin(); check($mitbogen() === [true], 'gleich gemeldet: Er kann sofort buchen');
foreach ($jobs() as $j) { unlink($j['datei']); file_put_contents(substr($j['datei'], 0, -5) . '.ergebnis', json_encode(['stand' => 'fehler', 'meldung' => 'Adresse gibt es nicht', 'zeit' => $t])); } $lauf($t + 120); check($mitbogen() === [false], 'nicht verschickt: ohne Fragebogen');
$hin(); $mitbogen(); $raus($t + 100); check($mitbogen() === [] && $eins('SELECT bogen_url FROM posten') === 'dabei', 'verschickt: bleibt dabei, der Link steht hier nicht mehr');
file_put_contents("$dir/dok/zustellfehler-" . $eins('SELECT marke FROM posten') . '.json', json_encode(['code' => '5.1.1', 'zeit' => $t])); $lauf($t + 3600); check($mitbogen() === [false] && $eins('SELECT stand FROM posten') === 'offen', 'zurückgekommen: ohne Fragebogen');
$pdo->exec('DELETE FROM unzustellbar');
$hin(); $mitbogen(); $j = $jobs()[0]['datei']; rename($j, substr($j, 0, -5) . '.zurueck'); touch(substr($j, 0, -5) . '.zurueck', $t); $lauf($t + 400); $m1 = $mitbogen(); $lauf($t + 800);
check(count($jobs()) === 1 && str_contains($jobs()[0]['text'], $bogen) && array_slice([...$m1, ...$mitbogen()], -1) === [true], 'zurückgeholt und noch einmal verschickt: wieder dabei');
array_map('unlink', glob("$dir/aus/*") ?: []);

// ---- Zurücknehmen nimmt nur, was aus der Auswertung kam, und nur dieses Quartal --------------------------------------------------------------
$pdo->exec('DELETE FROM posten'); $r->vormerken($udo, $id, Zeiten::lang(Zeiten::heute()), 'Carla'); $auswahl('recall', ['1'], '2027-2', $t);
check($auswahl('weg', ['4', '1'], '2027-1', $t) === ['hand' => 1] && (int)$eins('SELECT COUNT(*) FROM posten') === 2, 'von Hand und ein anderes Quartal bleiben');
$h = strip_tags((string)(new ReflectionMethod(RecallSeite::class, 'auswahl'))->invoke(new RecallSeite($r, 'x'))); check(str_contains($h, '1 von Hand eingetragen, bleibt') || $t > time() + 3 * 86400 && $h === '', "Seite nennt es: $h");
check($auswahl('weg', ['4', '1'], '2027-2', $t) === ['zurueck' => 1, 'hand' => 1] && $eins('SELECT group_concat(rid) FROM posten') === (string)$udo, 'das genannte Quartal');
$auswahl('recall', ['1'], '2027-2', $t); check($auswahl('weg', ['1'], '', $t) === ['zurueck' => 1], 'ohne Quartal: alle aus der Auswertung');

// ---- Text und Länge der SMS --------------------------------------------------------------------------------------------------------------
$e = $r->einstellungen(); $kurz = ['sms' => "{{praxis}}: Ihr Kontrolltermin.\nTermin: {{termin}}\nVorher ausfüllen: {{fragebogen}}\nAbmelden: {{abbestellen}}"] + $e; $ab = 'https://bogen.example.org/a/ABCDEFGHIJKLMNOPQRSTUV';
check($r->smsMitBogen($e) && !$r->smsMitBogen($e, 100) && $r->smsMitBogen($kurz) && !$r->smsMitBogen(['sms' => '{{abbestellen}}'] + $e), 'passt der Fragebogen hinein?');
$s = $r->sms($ab, ['termin' => $termin, 'fragebogen' => $bogen] + $kurz, []); check(str_contains($s, "Vorher ausfüllen: $bogen\n") && mb_strlen($s) <= 320, 'kurzer Text: beide Links');
check(!str_contains($r->sms($ab, ['termin' => $termin] + $kurz, []), 'ausfüllen') && $r->smsLaenge($e) === $r->smsLaenge(['fragebogen' => ''] + $e), 'ohne Fragebogen entfällt die Zeile');
$speichern = static function (array $neu) use ($r, $e): string { try { $r->einstellungenSpeichern(array_map('strval', $neu + $e)); return ''; } catch (InvalidArgumentException $x) { return $x->getMessage(); } };
check($speichern([]) === '' && str_contains($speichern(['sms' => '{{fragebogen}} {{abbestellen}}']), 'eigene Zeile') && str_contains($speichern(['mail' => "Termin {{termin}} und {{fragebogen}}\n{{abbestellen}}"]), '{{fragebogen}} in eine eigene Zeile'), 'eigene Zeile verlangt');
$dmp = [['atext' => 'Kontrolltermin', 'zusatz' => '']]; $beide = ['termin' => $termin, 'fragebogen' => $bogen]; $s = $r->sms($ab, $beide + $e, $dmp);
check(str_contains($s, "Es ist Zeit für Ihren Kontrolltermin.\nTermin wählen: $termin\nBitte vorher ausfüllen: $bogen\n") && str_contains($s, $ab) && mb_strlen($s) <= 320, "mitgelieferter Text mit Fragebogen: der kürzere: $s");
foreach (['eigener Text' => [['sms' => $e['sms'] . ' '] + $e, $dmp], 'noch ein Anlass' => [$e, [...$dmp, ['atext' => 'Impfung', 'zusatz' => '']]], 'ohne Terminlink' => [['termin' => ''] + $e, $dmp]] as $was => [$x, $p]) check(!str_contains($r->sms($ab, $x + $beide, $p), 'Es ist Zeit') && str_contains($r->sms($ab, $x + $beide, $p), 'Tel. '), $was);
check(str_contains((new RecallSeite($r, 'x'))->einstellungen(), 'geht dieser kürzere Text hinaus') && str_contains((new RecallSeite($r, 'x'))->einstellungen(['sms' => $e['sms'] . "\n" . str_repeat('x', 60)]), 'der Fragebogen folgt nach der Buchung'), 'Hinweis bei den Einstellungen');
// Datei der Fassung 6: Vorgabe zum Nachfassen, selbst Eingestelltes bleibt
$pdo->exec("ALTER TABLE posten DROP COLUMN bogen_url; ALTER TABLE posten DROP COLUMN quartal; ALTER TABLE posten DROP COLUMN auswahl; UPDATE anlaesse SET nachfassen = 0 WHERE quelle = 'dmp'; UPDATE anlaesse SET nachfassen = 9 WHERE id = 1; PRAGMA user_version = 6");
$r = new Recall($env->db, new Zeiten($env->db), $dir); check((int)$r->anlaesse()[$id]['nachfassen'] === 2 && (int)$r->anlaesse()[1]['nachfassen'] === 9, 'Fassung 6 umgestellt');
echo "recall_quartal ok\n";
