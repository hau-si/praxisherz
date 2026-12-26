<?php
declare(strict_types=1);
// Recall, was von selbst weitergeht: Tagesliste mit Bedenkzeit, zweite Erinnerung, „Bitte anrufen“, zurückgekommene E-Mails, Terminlink und vergebener Termin, Vorschläge nach Alter. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Recall, Terminzeiten, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = tmpdir();
foreach (['patienten', 'aus', 'meld', 'sono', 'dok', 'kal'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$kalender = Terminzeiten::$ordner = "$dir/kal";
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$pat = static fn(string $nr, string $vor, string $geb, string $mail = '', string $tel = '', string $g = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => $geb, 'email' => $mail, 'tel' => [$tel], 'geschlecht' => $g], 'patient', 'Test');
$eva = $pat('1', 'Eva', '01.02.1970', 'eva@example.org', '0170 1111111', 'female');
$ben = $pat('2', 'Ben', '01.02.1950', '', '0170 2222222', 'male');
$ina = $pat('3', 'Ina', '01.02.1951', 'ina@example.org', '', 'female');
$leo = $pat('4', 'Leo', '01.02.2005', 'leo@example.org', '', 'male');
$tom = $pat('5', 'Tom', '01.02.1952', 'tom@example.org', '', 'male');
foreach ([$eva, $ben, $leo] as $x) Verzeichnis::einwilligungSetzen($x, 'ja', 'muendlich', 'Test', null, 'erinnerung');
Verzeichnis::einwilligungSetzen($tom, 'nein', 'muendlich', 'Test', null, 'erinnerung');
$datei = $env->config->dataDir;
$r = new Recall($env->db, new Zeiten($env->db), $datei, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
$pdo = new PDO("sqlite:$datei/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$eins = static fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
// Die nächsten Praxistage (Montag bis Freitag), 8 Uhr
$werktag = static function (int $ab): int { $t = (int)strtotime(date('Y-m-d', $ab) . ' 08:00:00'); while ((int)date('N', $t) > 5) $t = (int)strtotime(date('Y-m-d', $t) . ' 08:00:00 +1 day'); return $t; };
$bk = static fn(int $zeit) => file_put_contents("$dir/meld/recall-briefkasten.json", json_encode(['format' => 1, 'url' => 'https://bogen.example.org', 'abbestellen' => true, 'zeit' => $zeit]));
$lauf = static function (int $t) use ($r, $bk): array { $bk($t); return $r->lauf($t); };
$jobs = static fn(): array => array_map(static fn($f) => ['datei' => $f] + (array)json_decode((string)file_get_contents($f), true), glob("$dir/aus/*.json") ?: []);
$raus = static function (int $t, string $stand = 'gesendet') use ($jobs): void { foreach ($jobs() as $j) { unlink($j['datei']); file_put_contents(substr($j['datei'], 0, -5) . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => '', 'zeit' => $t])); } };
$heute = Zeiten::lang(Zeiten::heute());
$t = $werktag(time() + 86400);

// ---- Ab Werk geht nichts von selbst ----------------------------------------------------------------------------------------
foreach ($r->anlaesse() as $a) check((int)$a['auto'] === 0 && (int)$a['nachfassen'] === 4, 'Vorgabe: aus, nachfassen nach 4 Wochen');
foreach ([$eva, $ben, $ina, $tom] as $x) $r->vormerken($x, 1, $heute, 'Carla');
check(($o = $lauf($t))['auf der Tagesliste'] === 0 && $r->wartend() === 0 && !$jobs(), 'ohne Schalter verschickt niemand etwas: ' . json_encode($o));
$a1 = $r->anlaesse()[1];
$r->anlassSpeichern(1, ['auto_da' => '1', 'auto' => '1'] + $a1); check((int)$r->anlaesse()[1]['auto'] === 0, 'einschalten kann nur ein Admin');
$r->anlassSpeichern(1, ['auto_da' => '1', 'auto' => '1'] + $a1, true); check((int)$r->anlaesse()[1]['auto'] === 1, 'eingeschaltet');
$r->anlassSpeichern(1, array_diff_key($r->anlaesse()[1], ['auto' => 1])); check((int)$r->anlaesse()[1]['auto'] === 1, 'Speichern ohne den Haken lässt ihn stehen');

// ---- Tagesliste: Bedenkzeit, abwählen, anhalten ----------------------------------------------------------------------------
check($lauf($t - 3600)['auf der Tagesliste'] === 0, 'nicht vor der eingestellten Uhrzeit');
$sa = $t; while ((int)date('N', $sa) !== 6) $sa += 86400; check($lauf($sa)['auf der Tagesliste'] === 0, 'nicht am Wochenende');
check($lauf($t)['auf der Tagesliste'] === 2 && !$jobs() && count($r->heuteVonSelbst($t)) === 2, 'morgens nur die Liste: Eva und Ben, ohne die ohne Ja');
check($lauf($t + 7200)['auf der Tagesliste'] === 0 && !$jobs(), 'nach zwei Stunden noch nichts');
check($r->fertig($t) >= $t + 3 * 3600, 'fertig frühestens nach der Bedenkzeit');
$r->schritt((int)$eins("SELECT id FROM posten WHERE rid = $ben"), 'zurueck', 'Carla');
check($lauf($t + 3 * 3600)['uebergeben'] === 1 && array_column($jobs(), 'art') === ['mail'], 'nach drei Stunden: nur Eva');
$raus($t + 3 * 3600); $lauf($t + 3 * 3600 + 60);
$t2 = $werktag($t + 86400); check($lauf($t2)['auf der Tagesliste'] === 0 && $r->zahlen()[1]['faellig'] === 1, 'abgewählt: Ben kommt nicht wieder von selbst');
check($r->schicken(1, 'Carla') === 1, 'mit einem Klick schon'); $r->allesZurueck(); $pdo->exec("UPDATE posten SET hand = 0 WHERE rid = $ben");
$t3 = $werktag($t2 + 86400); check($lauf($t3)['auf der Tagesliste'] === 1 && $r->heuteNicht($t3) === 1 && $lauf($t3 + 4 * 3600)['uebergeben'] === 0, '„Heute nicht“');
$t4 = $werktag($t3 + 86400); $r->anhalten(true); check($lauf($t4)['auf der Tagesliste'] === 0, 'angehalten: keine Liste'); $r->anhalten(false);
check($lauf($t4 + 60)['auf der Tagesliste'] === 1, 'am selben Tag wieder da');
Verzeichnis::einwilligungSetzen($ben, 'nein', 'muendlich', 'Test', null, 'erinnerung');
check($lauf($t4 + 4 * 3600)['uebergeben'] === 0 && !$jobs() && $r->wartend() === 0, 'Ablehnung in der Bedenkzeit zählt');
Verzeichnis::einwilligungSetzen($ben, 'ja', 'muendlich', 'Test', null, 'erinnerung');

// ---- Zweite Erinnerung, dann anrufen ---------------------------------------------------------------------------------------
$pdo->exec("DELETE FROM posten WHERE rid <> $eva"); $r->anlassSpeichern(1, ['auto_da' => '1', 'auto' => ''] + $r->anlaesse()[1], true);
$n1 = (string)$eins('SELECT kennung FROM posten'); $w = $werktag(strtotime((string)$eins('SELECT nach FROM posten') . ' 08:00:00'));
check($lauf($w - 7 * 86400)['noch einmal fällig'] === 0, 'vorher nicht');
check($lauf($w)['noch einmal fällig'] === 1 && $r->zahlen()[1]['faellig'] === 1 && $r->wartend() === 0, 'nach vier Wochen noch einmal fällig, aber nicht von selbst verschickt');
$r->schicken(1, 'Carla'); check($lauf($w + 60)['uebergeben'] === 1, 'zweite Nachricht'); $raus($w); $lauf($w + 120);
check((int)$eins('SELECT versuch FROM posten') === 2 && $eins('SELECT kennung FROM fruehere') === $n1, 'der erste Abmeldelink bleibt bekannt');
$w2 = $werktag($w + 29 * 86400); $lauf($w2);
check($r->zahlen()[1]['anrufen'] === 1 && $r->liste(1, 'anrufen')[0]['fehler'] === Recall::OHNE_ANTWORT, 'danach „Bitte anrufen“, keine dritte');
$r->schritt((int)$eins('SELECT id FROM posten'), 'angerufen', 'Carla'); check($lauf($w2 + 60 * 86400)['noch einmal fällig'] === 0, 'angerufen: Ruhe');
file_put_contents("$dir/meld/recall-abbestellt-$n1.json", json_encode(['format' => 1, 'kennung' => $n1, 'stand' => 'weg', 'zeit' => 1])); $lauf($w2 + 60);
check(Verzeichnis::eintrag($eva)['einw_erinnerung'] === 'nein', 'abmelden mit dem Link der ersten Nachricht'); Verzeichnis::einwilligungSetzen($eva, 'ja', 'muendlich', 'Test', null, 'erinnerung');
// Inzwischen neu vorgemerkt: Die alte Erinnerung meldet sich nicht mehr
$pdo->exec("UPDATE posten SET stand = 'gesendet', weg = 'mail', nach = '2027-01-01', versuch = 1"); $r->vormerken($eva, 1, $heute, 'Carla');
$lauf($w2 + 120); check($eins('SELECT group_concat(stand) FROM (SELECT stand FROM posten ORDER BY id)') === 'gesendet,offen', 'neuer Eintrag geht vor');

// Dritte nie von selbst; Termin vergeben und abgesagt: steht wieder dort, wo es vorher stand
$pdo->exec("DELETE FROM posten"); $r->vormerken($eva, 1, $heute, 'Carla'); $r->anlassSpeichern(1, ['auto_da' => '1', 'auto' => '1'] + $r->anlaesse()[1], true);
foreach ([[2, '', 0, 'faellig'], [2, Recall::OHNE_ANTWORT, 0, 'anrufen'], [1, '', 1, 'faellig']] as [$v, $f, $soll, $grp]) {
    $pdo->prepare("UPDATE posten SET stand = 'offen', gesendet = 1, versuch = ?, fehler = ?, nach = ''")->execute([$v, $f]); $id = (int)$eins('SELECT MIN(id) FROM posten'); $w2 = $werktag($w2 + 86400);
    $r->schritt($id, 'erledigt', 'Kalender'); $r->schritt($id, 'offen', 'Kalender'); check($r->zahlen()[1][$grp] === 1, "Absage: wieder unter $grp");
    check($lauf($w2)['auf der Tagesliste'] === $soll, "von selbst nach $v Nachrichten: $soll"); $r->heuteNicht($w2);
}
// Älterer Eintrag wieder offen, ein jüngerer wartet auf die zweite Erinnerung: Der Dienst bleibt nicht daran hängen
$pdo->exec("INSERT INTO posten (rid, anlass, faellig, erstellt, stand, gesendet, nach, versuch) SELECT rid, anlass, faellig, 1, 'gesendet', 1, '2027-01-01', 1 FROM posten"); $lauf($w2 + 60);
check($eins('SELECT group_concat(stand || nach) FROM (SELECT stand, nach FROM posten ORDER BY id)') === 'offen,gesendet', 'nur ein offener Eintrag je Anlass');
// Bedenkzeit über das Ende der Versandzeit hinaus: Die Liste nennt den nächsten Praxistag
$w2 = $werktag($w2 + 86400); $r->schritt((int)$eins('SELECT MIN(id) FROM posten'), 'nochmal', 'Carla'); $lauf($w2 + 10 * 3600); $x = $r->heuteVonSelbst($w2 + 10 * 3600);
check(count($x) === 1 && (int)$x[0]['frei'] === $werktag($w2 + 86400), 'nächster Praxistag, 8 Uhr: ' . date('d.m. H:i', (int)($x[0]['frei'] ?? 0)));
$r->heuteNicht($w2); $r->anlassSpeichern(1, ['auto_da' => '1', 'auto' => ''] + $r->anlaesse()[1], true);

// ---- E-Mail kam zurück: der Adresse nicht mehr trauen, SMS vorschlagen ------------------------------------------------------
$pdo->exec('DELETE FROM posten'); $r->vormerken($eva, 1, $heute, 'Carla'); $r->schicken(1, 'Carla'); $s = $werktag($w2 + 70 * 86400); $lauf($s);
$j = $jobs()[0]; check(preg_match('/^[0-9a-f]{16}$/D', (string)($j['marke'] ?? '')) === 1 && !str_contains((string)json_encode($j['marke']), substr((string)$eins('SELECT kennung FROM posten'), 0, 8)), 'Marke an der E-Mail'); $raus($s);
file_put_contents("$dir/dok/zustellfehler-{$j['marke']}.json", json_encode(['format' => 1, 'marke' => $j['marke'], 'zeit' => $s])); file_put_contents("$dir/dok/zustellfehler-" . str_repeat('a', 16) . '.json', '{}');
check($lauf($s + 60)['unzustellbar'] === 1 && glob("$dir/dok/zustellfehler-*") === [], 'zugeordnet, fremde Marke gelöscht');
$x = $r->liste(1, 'anrufen')[0]; check($x['fehler'] === Recall::MAIL_ZURUECK && $x['weg_sonst'] === 'sms' && (int)$x['versuch'] === 0, 'Bitte anrufen oder SMS: ' . json_encode($x['weg_sonst']));
[$b] = admin_browser($env);
$p = $b->get('/verwaltung/recall?anlass=1&gruppe=anrufen')->body; check(str_contains($p, 'Stattdessen SMS schicken') && !str_contains($p, 'Nicht verschickt: Die E-Mail'), 'Knopf für die SMS');
check($b->post('/verwaltung/recall', ['aktion' => 'schritt', 'id' => (string)$x['id'], 'was' => 'sms', 'anlass' => '1', 'gruppe' => 'anrufen'])->status === 303 && $r->wartend() === 1, 'ein Klick: in der Warteliste');
$lauf($s + 600); check(array_column($jobs(), 'art') === ['sms'], 'als SMS'); $raus($s); $lauf($s + 660);
$r->vormerken($eva, 2, $heute, 'Carla'); check($r->liste(2, 'faellig')[0]['lage'] === 'sms', 'auch die nächste Erinnerung geht nicht an die alte Adresse');
Verzeichnis::speichern($eva, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => 'eva.neu@example.org', 'tel' => ['0170 1111111'], 'geschlecht' => 'female'], 'patient', 'Test');
check($r->liste(2, 'faellig')[0]['lage'] === 'mail', 'neue Adresse: wieder E-Mail');

// ---- Terminlink vom Kalender, vergebener Termin -----------------------------------------------------------------------------
$pdo->exec('DELETE FROM posten');
$arten = static fn(bool $link) => file_put_contents("$dir/kal/terminzeiten.json", json_encode(['format' => 1, 'arten' => [['kennung' => 'vorsorge', 'name' => 'Vorsorge', 'dauer' => 30, 'symbol' => 'kalender', 'farbe' => 3, 'tage' => new stdClass(), 'link' => $link]]]));
$arten(true); $r->anlassSpeichern(2, ['terminart' => 'vorsorge'] + $r->anlaesse()[2]);
$r->vormerken($eva, 2, $heute, 'Carla'); $r->schicken(2, 'Carla'); $s = $werktag($s + 86400);
$link = static fn(): array => array_map(static fn($f) => (array)json_decode((string)file_get_contents($f), true), glob("$dir/kal/recall-link-*.json") ?: []);
check($lauf($s)['uebergeben'] === 0 && count($link()) === 1, 'erst den Link anfordern'); $l = $link()[0];
check(array_keys($l) === ['format', 'kennung', 'art', 'nummer', 'geburt', 'zeit'] && $l['art'] === 'vorsorge' && !preg_match('/Eva|Gesundheit/', (string)json_encode($l)), 'ohne Name und Anlass: ' . json_encode($l));
$n = 0; $sagt = static function (array $d) use ($dir, &$n, &$s): void { $k = sprintf('%016x', ++$n); file_put_contents("$dir/kal/recall-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'zeit' => $s] + $d)); };
$lauf($s + 60); check(!$jobs(), 'wartet kurz');
$sagt(['was' => 'link', 'link' => $l['kennung'], 'adresse' => 'https://praxis.example.org/?pb#ABCDEFGHIJKLMNOPQRSTUV']); $lauf($s + 120);
check(str_contains($jobs()[0]['text'], "Online buchen: https://praxis.example.org/?pb#ABCDEFGHIJKLMNOPQRSTUV\n"), 'eigener Link in der Nachricht'); $raus($s); $lauf($s + 180);
$sagt(['was' => 'termin', 'link' => $l['kennung'], 'stand' => 'vergeben']); check($lauf($s + 240)['mit Termin erledigt'] === 1 && $eins('SELECT stand FROM posten ORDER BY id LIMIT 1') === 'erledigt' && (int)$eins('SELECT COUNT(*) FROM posten') === 2, 'Termin gewählt: erledigt, nächste in drei Jahren');
$sagt(['was' => 'termin', 'link' => $l['kennung'], 'stand' => 'abgesagt']); $lauf($s + 300); check($eins('SELECT group_concat(stand) FROM posten') === 'gesendet', 'abgesagt: wieder wie vorher');
// Antwortet der Kalender nicht oder geht es nicht, geht die Nachricht ohne eigenen Link hinaus
foreach (['stumm', 'nein', 'ohne'] as $was) {
    $pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*")); $arten($was !== 'ohne'); $r->vormerken($eva, 2, $heute, 'Carla'); $r->schicken(2, 'Carla'); $s = $werktag($s + 86400); $erst = $lauf($s)['uebergeben'];
    if ($was === 'nein') { $sagt(['was' => 'link', 'link' => $link()[0]['kennung'], 'stand' => 'nein']); $lauf($s + 60); } elseif ($was === 'stumm') $lauf($s + 1000);
    check($erst === ($was === 'ohne' ? 1 : 0) && count($jobs()) === 1 && !str_contains($jobs()[0]['text'], 'Online buchen'), "$was: ohne Link"); $raus($s); $lauf($s + 1060);
}
// Lange Warteliste: Links nur für die Nächsten; wählt jemand noch über den Link der ersten Nachricht, zählt es
$pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*")); $arten(true); $viele = [];
for ($i = 0; $i < 8; $i++) { $viele[] = $x = $pat((string)(100 + $i), "Vor$i", '01.02.1960', "v$i@example.org"); Verzeichnis::einwilligungSetzen($x, 'ja', 'muendlich', 'Test', null, 'erinnerung'); $r->vormerken($x, 2, $heute, 'Carla'); }
$r->schicken(2, 'Carla'); $s = $werktag($s + 86400); $lauf($s); $lauf($s + 60); $lauf($s + 120); $k1 = (string)$eins("SELECT MIN(termin_k) FROM posten WHERE termin_k <> ''"); check((int)$eins("SELECT COUNT(*) FROM posten WHERE termin_k <> ''") === 5, 'fünf im Voraus, nicht alle');
 $pdo->exec("UPDATE posten SET stand = 'offen' WHERE termin_k <> '$k1'"); $pdo->exec("UPDATE posten SET stand = 'offen', gesendet = 1, versuch = 1 WHERE termin_k = '$k1'");
$r->schicken(2, 'Carla'); $sagt(['was' => 'termin', 'link' => $k1, 'stand' => 'vergeben']); $lauf($s + 180); check($eins("SELECT stand FROM posten WHERE termin_k = '$k1'") === 'erledigt', 'Link der ersten Nachricht gilt weiter');
$pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*")); $r->vormerken($eva, 2, $heute, 'Carla'); $pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = 1"); $s += 1000; foreach ($viele as $x) Verzeichnis::entfernen($x, 'Test');
// Am Tresen vergeben: über die Nummer der Erinnerung, Patient muss passen
$pid = (int)$eins('SELECT id FROM posten'); $sagt(['was' => 'termin', 'posten' => $pid, 'nummer' => '2', 'geburt' => '1950-02-01', 'stand' => 'vergeben']); $lauf($s + 1200); check($eins('SELECT stand FROM posten') === 'gesendet', 'fremder Patient: nichts');
$sagt(['was' => 'termin', 'posten' => $pid, 'nummer' => '1', 'geburt' => '1970-02-01', 'stand' => 'vergeben']); $lauf($s + 1260); check($eins("SELECT stand || wer FROM posten WHERE id = $pid") === 'erledigtKalender', 'vergeben: erledigt');
// Aus Sono: Der Termin kann vor dem Abschluss der Untersuchung da sein
$pdo->exec('DELETE FROM posten'); $s = time(); $sagt(['was' => 'termin', 'sono' => 'abcdefabcdefabcd', 'nummer' => '1', 'geburt' => '1970-02-01', 'stand' => 'vergeben']); $lauf($s); check(count(glob("$dir/kal/recall-*.json")) === 1, 'wartet auf die Kontrolle');
file_put_contents("$dir/sono/recall-abcdefabcdefabcd.json", json_encode(['format' => 1, 'kennung' => 'abcdefabcdefabcd', 'nummer' => '1', 'geburt' => '1970-02-01', 'art' => 'abdomen', 'untersucht' => Zeiten::heute(), 'termin' => Zeiten::plus(Zeiten::heute(), 90), 'zeit' => $s]));
$lauf($s + 60); check($eins('SELECT stand || wer FROM posten') === 'erledigtKalender' && glob("$dir/kal/recall-*.json") === [], 'Kontrolle da und erledigt');
symlink('/etc/passwd', "$dir/kal/recall-00000000000000ff.json"); file_put_contents("$dir/kal/recall-00000000000000fe.json", 'x'); $lauf($s + 120); check(glob("$dir/kal/recall-*.json") === [] && is_file('/etc/passwd'), 'Ungültiges verworfen');

// ---- Vorschläge nach Alter und Geschlecht -----------------------------------------------------------------------------------
$pdo->exec('DELETE FROM posten'); $an = $r->anlaesse(); $namen = static fn(int $a): array => array_column($r->vorschlagListe($r->anlaesse()[$a]), 'vorname');
check([(int)$an[4]['ab_alter'], $an[4]['geschlecht'], (int)$an[2]['ab_alter'], (int)$an[1]['ab_alter'], (int)$an[5]['ab_alter']] === [65, 'male', 35, 0, 0], 'Vorgaben: nur Vorsorge, nie Impfungen');
check($namen(4) === ['Ben'] && $namen(2) === ['Ben', 'Eva', 'Ina'] && $r->vorschlagZahl($an[2]) === 3, 'ohne Abgelehnte und Jüngere, zuerst mit Ja: ' . json_encode([$namen(4), $namen(2)]));
check($r->passtZu($ben) === [2, 4] && $r->passtZu($leo) === [] && (int)$eins('SELECT COUNT(*) FROM posten') === 0, 'am Patienten, nichts von selbst vorgemerkt');
$wirft(fn() => $r->vorschlagVormerken(4, [], $heute, 'x'), 'anhaken');
$p = $b->get('/verwaltung/recall'); check(str_contains($p->body, 'Aortenscreening: 1') && str_contains($p->body, 'Vorschläge nach Alter'), 'Karte auf der Startseite');
$p = $b->get('/verwaltung/recall?vorschlag=4'); check($p->status === 200 && str_contains($p->body, 'Beispiel, Ben') && !str_contains($p->body, ' checked'), 'niemand ist vorgewählt');
check($b->post('/verwaltung/recall', ['aktion' => 'vorschlag', 'anlass' => '4', 'faellig' => $heute, 'rids' => [(string)$ben]])->status === 303 && $namen(4) === [] && (int)$eins('SELECT COUNT(*) FROM posten') === 1, 'angehakt und vorgemerkt');
$pdo->exec("UPDATE posten SET stand = 'erledigt'"); check($r->vorschlagVormerken(4, [$ben, $ben, $leo], $heute, 'x') === 0 && (int)$eins('SELECT COUNT(*) FROM posten') === 1, 'zweimal gedrückt oder zu jung: nichts doppelt');
check($b->post('/verwaltung/recall', ['aktion' => 'vorschlag-weg', 'anlass' => '2', 'rids' => [(string)$ina]])->status === 303 && $namen(2) === ['Ben', 'Eva'], 'nicht mehr vorschlagen');
check($b->post('/verwaltung/recall', ['aktion' => 'vorschlag', 'anlass' => '2', 'faellig' => 'x', 'rids' => [(string)$eva]])->status === 422, 'falsches Datum');

// ---- Seite ------------------------------------------------------------------------------------------------------------------
$p = $b->get('/verwaltung/recall?neu=1&rid=' . $ben)->body;
check(preg_match_all('/data-rc-datum="\d\d\.\d\d\.\d{4}"/', $p) === 5 && str_contains($p, 'data-rc-nimm="2"') && !str_contains($p, 'data-rc-nimm="4"'), 'Abstände zum Antippen, passende Anlässe');
$p = $b->get('/verwaltung/recall?bearbeiten=2')->body; check(str_contains($p, 'Von selbst verschicken') && str_contains($p, '<option value="vorsorge" selected>') && str_contains($p, 'name="nachfassen"'), 'Felder am Anlass');
check($b->post('/verwaltung/recall', ['aktion' => 'anlass', 'id' => '2', 'name' => 'Gesundheitsuntersuchung', 'art' => 'abstand', 'abstand' => '36', 'symbol' => 'checkliste', 'auto_da' => '1', 'auto' => '1', 'nachfassen' => '6', 'ab_alter' => '35', 'geschlecht' => '', 'terminart' => 'vorsorge'])->status === 303
    && array_intersect_key($r->anlaesse()[2], ['auto' => 1, 'nachfassen' => 1, 'terminart' => 1]) == ['auto' => 1, 'nachfassen' => 6, 'terminart' => 'vorsorge'], 'gespeichert');
$env->db->store('recall.tagesliste', ''); $pdo->exec('DELETE FROM posten'); $r->vormerken($eva, 2, $heute, 'Carla'); $r->schicken(2, 'Von selbst', 0, time() + 3600);
$p = $b->get('/verwaltung/recall')->body; check(str_contains($p, '1 Erinnerung geht ab ') && str_contains($p, 'Heute nicht') && str_contains($p, 'title="Nicht schicken"'), 'Tagesliste oben auf der Seite');
$p = $b->post('/verwaltung/recall', ['aktion' => 'anlass', 'id' => '2', 'name' => '', 'art' => 'abstand', 'abstand' => '36', 'auto_da' => '1'])->body; check(str_contains($p, 'name="auto"') && !preg_match('/name="auto"[^>]* checked/', $p), 'weggenommener Haken bleibt nach einem Fehler weg');
check($b->post('/verwaltung/recall', ['aktion' => 'heute-nicht'])->status === 303 && $r->wartend() === 0, 'heute nicht');

// ---- Verstorben oder „nicht mehr bei uns“: nichts mehr, was die Praxis von sich aus anbietet -------------------------------------
$weg = static fn(int $rid, string $feld, string $wert) => (new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET $feld = '$wert' WHERE rid = $rid");
$pdo->exec('DELETE FROM posten'); $pdo->exec('DELETE FROM vorschlag_weg'); $arten(true); array_map('unlink', glob("$dir/kal/recall-*"));
foreach ([['weg', 'pin'], ['weg', 'hand'], ['gestorben', '2026-01-02']] as [$feld, $wert]) {
    $vorher = $r->passtZu($ben); $weg($ben, $feld, $wert);
    check($vorher === [2, 4] && $r->passtZu($ben) === [] && $namen(4) === [] && !in_array('Ben', $namen(2), true) && $r->vorschlagVormerken(4, [$ben], $heute, 'x') === 0, "$feld $wert: kein Vorschlag, auch nicht aus einer alten Seite");
    $weg($ben, $feld, '');
}
$r->anlassSpeichern(2, ['auto_da' => '1', 'auto' => '1'] + $r->anlaesse()[2], true); $env->db->store('recall.tagesliste', '');
$r->vormerken($eva, 2, $heute, 'Carla'); $r->vormerken($ben, 2, $heute, 'Carla'); $weg($eva, 'weg', 'pin'); $s = $werktag($w2 + 400 * 86400);
check($lauf($s)['auf der Tagesliste'] === 1 && array_column($r->heuteVonSelbst($s), 'vorname') === ['Ben'], 'steht nicht auf der Tagesliste');
$weg($ben, 'weg', 'hand'); check($lauf($s + 4 * 3600)['uebergeben'] === 0 && !$jobs() && $r->wartend() === 0 && $link() === [], 'in der Bedenkzeit gekennzeichnet: keine Nachricht, kein Terminlink');
$weg($eva, 'weg', ''); $weg($ben, 'weg', ''); check($r->zahlen()[2]['faellig'] === 2, 'Kennzeichen weg: wieder fällig');

// ---- Kontrolldatum geändert, obwohl schon ein Termin vergeben ist: nichts Zweites, nach einer Absage mit dem neuen Datum wieder offen ---------
$pdo->exec('DELETE FROM posten'); array_map('unlink', glob("$dir/kal/recall-*")); array_map('unlink', glob("$dir/sono/*")); $s = time();
$sono = static function (string $termin, string $art = 'abdomen') use ($dir, &$s): void { file_put_contents("$dir/sono/recall-abcdefabcdefabce.json", json_encode(['format' => 1, 'kennung' => 'abcdefabcdefabce', 'nummer' => '1', 'geburt' => '1970-02-01', 'art' => $art, 'untersucht' => Zeiten::heute(), 'termin' => $termin, 'zeit' => $s])); };
$stehen = static fn(): array => $pdo->query("SELECT zusatz || ' ' || stand || ' ' || faellig || ' ' || wer FROM posten ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$am = static fn(int $n): string => Zeiten::plus(Zeiten::heute(), $n);
$meint = static function (string $stand) use ($sagt): void { $sagt(['was' => 'termin', 'sono' => 'abcdefabcdefabce', 'nummer' => '1', 'geburt' => '1970-02-01', 'stand' => $stand]); };
$sono($am(90)); $meint('vergeben'); $lauf($s); check($stehen() === ["abdomen erledigt {$am(90)} Kalender"], 'Termin vergeben: ' . json_encode($stehen()));
$sono($am(120)); $lauf($s + 60); $sono($am(120)); $lauf($s + 120); check($stehen() === ["abdomen erledigt {$am(120)} Kalender"], 'anderes Datum: keine zweite Erinnerung: ' . json_encode($stehen()));
$sono($am(120), 'schilddruese'); $lauf($s + 180); check($stehen() === ["schilddruese erledigt {$am(120)} Kalender"], 'Organ berichtigt: ebenso');
$meint('abgesagt'); $lauf($s + 240); check($stehen() === ["schilddruese offen {$am(120)} Kalender"], 'abgesagt: offen mit dem neuen Datum: ' . json_encode($stehen()));
$meint('vergeben'); $lauf($s + 300); $pdo->exec("UPDATE posten SET faellig = '{$am(-3)}'"); $sono($am(200), 'schilddruese'); $lauf($s + 360);
check($stehen() === ["schilddruese erledigt {$am(-3)} Kalender", "schilddruese offen {$am(200)} Sono"], 'altes Datum schon vorbei: eine neue Kontrolle: ' . json_encode($stehen()));

// ---- Termin über die Warteliste des Kalenders: nur die passende Erinnerung wird abgehakt ------------------------------------------
$leer = static function () use ($pdo, $dir): void { $pdo->exec('DELETE FROM posten'); foreach (['kal', 'sono'] as $o) array_map('unlink', glob("$dir/$o/recall-*")); array_map('unlink', glob("$dir/aus/*")); };
$arten(false); $s = $werktag($s + 86400); $tag = Zeiten::plus(Zeiten::heute(), 5); $r->anhalten(false);
$r->anlassSpeichern(2, ['auto_da' => '1', 'auto' => '', 'terminart' => 'vorsorge'] + $r->anlaesse()[2], true);
$warte = static function (string $k, string $stand, string $art = 'vorsorge', string $nr = '1', string $geb = '1970-02-01', string $am = '') use ($dir, &$s, $tag): void {
    file_put_contents("$dir/kal/recall-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'zeit' => $s, 'was' => 'termin', 'stand' => $stand, 'warteliste' => true] + ($stand === 'vergeben' ? ['nummer' => $nr, 'geburt' => $geb, 'art' => $art, 'tag' => $am ?: $tag] : []))); };
$da = static fn(): array => $pdo->query('SELECT anlass, stand, wer, termin_tag, termin_ab FROM posten ORDER BY id')->fetchAll(PDO::FETCH_NUM);
$ka = str_repeat('a', 16); $kb = str_repeat('b', 16);
// Mehrere Anlässe: Check-up (2) hat die Terminart, Aortenscreening (4) eine andere, Grippe (1) keine
$leer(); $r->anlassSpeichern(4, ['terminart' => 'andere'] + $r->anlaesse()[4]); foreach ([2, 4, 1] as $a) $r->vormerken($eva, $a, $heute, 'Carla'); $r->vormerken($ben, 2, $heute, 'Carla');
$r->schicken(2, 'Carla'); check($r->wartend() === 2, 'Nachrichten vorbereitet');
$warte($ka, 'vergeben'); $o = $lauf($s); $x = $da();
check($o['mit Termin erledigt'] === 1 && $x[0] === [2, 'erledigt', 'Kalender', $tag, 1] && $x[1] === [4, 'offen', 'Carla', '', 0] && $x[2] === [1, 'offen', 'Carla', $tag, 0], 'nur der passende, ohne Zuordnung nur ein Hinweis: ' . json_encode($x));
check($x[3][0] === 2 && in_array($x[3][1], ['warte', 'unterwegs'], true) && !array_filter($jobs(), static fn($j) => $j['art'] === 'mail'), 'ein anderer Patient bleibt, an Eva geht nichts: ' . json_encode($x[3]));
$p = $b->get('/verwaltung/recall?gruppe=erledigt')->body; check(str_contains($p, 'von selbst abgehakt, weil er über die Warteliste einen Termin am ' . Zeiten::lang($tag) . ' hat') && str_contains($p, 'title="Rückgängig: doch nicht erledigt"'), 'Liste nennt den Grund');
$p = $b->get('/verwaltung/recall?anlass=1&gruppe=faellig')->body; check(str_contains($p, 'Hat Termin am ' . Zeiten::lang($tag)) && str_contains($p, '>Abhaken</button>'), 'Hinweis mit einem Klick');
check(!str_contains($b->get('/verwaltung/recall?anlass=4&gruppe=faellig')->body, 'Hat Termin'), 'andere Terminart: kein Hinweis');
// Verlegt: Tag nachgeführt; Abhaken von Hand; abgesagt: beide wieder offen, die nächste Fälligkeit fällt weg
$neu = Zeiten::plus($tag, 3); $warte($ka, 'vergeben', am: $neu); $lauf($s + 60); check($da()[0][3] === $neu && $da()[2][3] === $neu, 'verlegt: neuer Tag');
$grippe = (string)$eins('SELECT id FROM posten WHERE anlass = 1'); check($b->post('/verwaltung/recall', ['aktion' => 'schritt', 'id' => $grippe, 'was' => 'termin', 'gruppe' => 'faellig'])->status === 303 && $eins("SELECT stand || termin_ab FROM posten WHERE id = $grippe") === 'erledigt1', 'mit einem Klick abgehakt');
check((int)$eins("SELECT COUNT(*) FROM posten WHERE rid = $eva") === 5, 'nächste Fälligkeiten angelegt');
$warte($ka, 'abgesagt'); $lauf($s + 120); $x = $pdo->query("SELECT anlass, stand, termin_m, termin_tag FROM posten WHERE rid = $eva ORDER BY id")->fetchAll(PDO::FETCH_NUM);
check($x === [[2, 'offen', '', ''], [4, 'offen', '', ''], [1, 'offen', '', '']], 'abgesagt oder nicht erschienen: wieder offen: ' . json_encode($x));
// Rückgängig in der Liste gilt, auch wenn der Termin danach noch verlegt wird
$warte($ka, 'vergeben'); $lauf($s + 180); $id = (string)$eins("SELECT id FROM posten WHERE anlass = 2 AND rid = $eva AND stand = 'erledigt'");
check($b->post('/verwaltung/recall', ['aktion' => 'schritt', 'id' => $id, 'was' => 'offen', 'gruppe' => 'erledigt'])->status === 303, 'Rückgängig'); $warte($ka, 'vergeben', am: $neu); $lauf($s + 240);
check($eins("SELECT stand || termin_tag FROM posten WHERE id = $id") === 'offen' . $neu, 'zurückgenommen bleibt offen, mit Hinweis');
// „Schon erledigt“ hat mit dem Termin nichts zu tun: Eine Absage holt es nicht zurück
$r->schritt((int)$id, 'erledigt', 'Carla'); $warte($ka, 'abgesagt'); $lauf($s + 300); check($eins("SELECT stand FROM posten WHERE id = $id") === 'erledigt', 'von Hand erledigt bleibt erledigt');
// Verlegt auf eine andere Terminart: passt nicht mehr
$leer(); $r->vormerken($eva, 2, $heute, 'Carla'); $warte($ka, 'vergeben'); $lauf($s); check($da()[0][1] === 'erledigt', 'passt'); $warte($ka, 'vergeben', 'sonst'); $lauf($s + 60); check(count($da()) === 1 && $da()[0][1] === 'offen' && $da()[0][3] === '', 'andere Terminart: wieder offen: ' . json_encode($da()));
// Nichts passt: falsches Geburtsdatum, Angehöriger mit derselben Handynummer, unbekannte Nummer, erst in Jahren fällig
$tochter = $pat('77', 'Mia', '01.02.2001', '', '0170 1111111'); Verzeichnis::zuruecksetzen();
foreach ([['vorsorge', '1', '1971-02-01'], ['vorsorge', '77', '2001-02-01'], ['vorsorge', '99', '1970-02-01'], ['sonst', '1', '1970-02-01'], ['../x', '1', '1970-02-01']] as $i => $m) { $warte($kb, 'vergeben', ...$m); $lauf($s + 120 + $i); check($da()[0][1] === 'offen' && $da()[0][3] === '' && !is_file("$dir/kal/recall-$kb.json"), "nichts abgehakt: " . json_encode($m)); }
$pdo->exec("UPDATE posten SET faellig = '" . Zeiten::plus($tag, 40) . "'"); $warte($kb, 'vergeben'); $lauf($s + 180); check($da()[0][1] === 'offen' && $da()[0][3] === '', 'erst später fällig: bleibt');
$pdo->exec("UPDATE posten SET faellig = '" . Zeiten::plus($tag, 20) . "'"); $warte($kb, 'vergeben'); $lauf($s + 240); check($da()[0][1] === 'erledigt', 'bald nach dem Termin fällig: gemeint');
// Zwei Anlässe mit derselben Terminart: nicht raten
$leer(); $r->anlassSpeichern(4, ['terminart' => 'vorsorge'] + $r->anlaesse()[4]); foreach ([2, 4] as $a) $r->vormerken($eva, $a, $heute, 'Carla'); $warte($ka, 'vergeben'); $lauf($s);
check(array_column($da(), 1) === ['offen', 'offen'] && array_column($da(), 3) === [$tag, $tag], 'zwei passende: nur Hinweise'); $r->anlassSpeichern(4, ['terminart' => ''] + $r->anlaesse()[4]);
// Schon erinnert: erledigt, nach der Absage wieder „geschickt“
$leer(); $r->vormerken($eva, 2, $heute, 'Carla'); $pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = $s, versuch = 1"); $warte($ka, 'vergeben'); $lauf($s); check($da()[0][1] === 'erledigt', 'nach der Nachricht'); $warte($ka, 'abgesagt'); $lauf($s + 60); check($da()[0][1] === 'gesendet', 'wieder wie vorher');
// Nachricht liegt schon im Ausgang: zurückgeholt, der andere Anlass geht danach allein hinaus
$leer(); $r->anlassSpeichern(2, ['text' => 'Vorsorge'] + $r->anlaesse()[2]); $r->anlassSpeichern(1, ['text' => 'Impfung'] + $r->anlaesse()[1]); foreach ([2, 1] as $a) { $r->vormerken($eva, $a, $heute, 'Carla'); $r->schicken($a, 'Carla'); }
$s = $werktag($s + 86400); check($lauf($s)['uebergeben'] === 1 && str_contains($jobs()[0]['text'], 'Vorsorge, Impfung'), 'eine Nachricht im Ausgang');
$warte($ka, 'vergeben'); $lauf($s + 60); check(!$jobs() && count(glob("$dir/aus/*.zurueck")) === 1 && is_file("$dir/kal/recall-$ka.json"), 'zurückgeholt, wartet'); $lauf($s + 200); check(!$jobs(), 'noch nicht');
$lauf($s + 400); $x = $da(); check($x[0][1] === 'erledigt' && $x[1][1] === 'unterwegs' && count($jobs()) === 1 && str_contains($jobs()[0]['text'], 'Impfung') && !str_contains($jobs()[0]['text'], 'Vorsorge') && glob("$dir/aus/*.zurueck") === [], 'nur noch der andere Anlass: ' . json_encode($x));
// Ging sie in demselben Augenblick doch hinaus: geschickt und erledigt, nichts doppelt
$leer(); $r->vormerken($eva, 2, $heute, 'Carla'); $r->schicken(2, 'Carla'); $s = $werktag($s + 86400); $lauf($s); $warte($ka, 'vergeben'); $lauf($s + 60); $f = glob("$dir/aus/*.zurueck")[0]; file_put_contents(substr($f, 0, -8) . '.ergebnis', json_encode(['stand' => 'gesendet', 'zeit' => $s + 60]));
$lauf($s + 120); $lauf($s + 180); check($da()[0][1] === 'erledigt' && (int)$eins('SELECT gesendet FROM posten LIMIT 1') === $s + 60 && !$jobs() && glob("$dir/aus/*") === [], 'doch verschickt: ' . json_encode($da()));
// Er hat schon einen Termin zur Erinnerung und nimmt über die Warteliste einen früheren an: Den späteren abzusagen öffnet nichts, erst wenn beide weg sind
$zu = static function (string $k, string $stand) use ($dir, &$s): void { file_put_contents("$dir/kal/recall-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'zeit' => $s, 'was' => 'termin', 'stand' => $stand, 'link' => str_repeat('9', 32)])); };
$offen = static fn(): string => (string)$eins('SELECT stand FROM posten ORDER BY id LIMIT 1');
$beide = static function () use ($leer, $r, $eva, $heute, $pdo): void { $leer(); $r->vormerken($eva, 2, $heute, 'Carla'); $pdo->exec("UPDATE posten SET termin_k = '" . str_repeat('9', 32) . "'"); };
$beide(); $zu($kb, 'vergeben'); $lauf($s); $warte($ka, 'vergeben'); $lauf($s + 60); $zu($kb, 'abgesagt'); $lauf($s + 120); check($offen() === 'erledigt', 'früherer Termin über die Warteliste gilt noch');
$warte($ka, 'abgesagt'); $lauf($s + 180); check($offen() === 'offen' && $da()[0][3] === '', 'beide abgesagt: wieder offen');
$beide(); $zu($kb, 'vergeben'); $lauf($s); $warte($ka, 'vergeben'); $lauf($s + 60); $warte($ka, 'abgesagt'); $lauf($s + 120); check($offen() === 'erledigt', 'nur der frühere abgesagt: der andere gilt noch'); $zu($kb, 'abgesagt'); $lauf($s + 180); check($offen() === 'offen', 'danach der andere: wieder offen');
$beide(); $warte($ka, 'vergeben'); $lauf($s); $zu($kb, 'vergeben'); $lauf($s + 60); $warte($ka, 'abgesagt'); $lauf($s + 120); check($offen() === 'erledigt', 'andersherum'); $zu($kb, 'abgesagt'); $lauf($s + 180); check($offen() === 'offen', 'andersherum, beide weg');
foreach ([[$ka, $kb], [$kb, $ka]] as [$w1, $l1]) { $beide(); $warte($w1, 'vergeben'); $zu($l1, 'vergeben'); $lauf($s); check($offen() === 'erledigt', 'ein Termin, zweimal gemeldet'); $warte($w1, 'abgesagt'); $zu($l1, 'abgesagt'); $lauf($s + 60); check($offen() === 'offen', 'und zweimal abgesagt'); }
$beide(); $warte($ka, 'vergeben'); $lauf($s); $warte($kb, 'vergeben', am: $neu); $lauf($s + 60); $warte($ka, 'abgesagt'); $lauf($s + 120); check($offen() === 'erledigt' && $da()[0][3] === $neu, 'zweimal über die Warteliste: der letzte zählt'); $warte($kb, 'abgesagt'); $lauf($s + 180); check($offen() === 'offen', 'auch der weg');
// Ohne Recall liest niemand die Meldungen: nach einem Tag weg
$leer(); $warte($ka, 'vergeben'); Recall::reste(time()); check(is_file("$dir/kal/recall-$ka.json"), 'frisch bleibt'); Recall::reste(time() + 90000); check(glob("$dir/kal/recall-*") === [], 'aufgeräumt');
check(!str_contains((string)json_encode($pdo->query('SELECT sql FROM sqlite_master')->fetchAll()), 'patienten (') && !str_contains((string)file_get_contents(Verzeichnis::datei()), 'Vorsorge'), 'Anlass nie im Verzeichnis');
$s = time();

// ---- Daten aus einer Sicherung: nichts geht von selbst hinaus, bis ein Admin bestätigt --------------------------------------------
$pdo->exec('DELETE FROM posten'); $r->anhalten(false); $marke = "$datei/wiederhergestellt";
$r->vormerken($eva, 1, $heute, 'Carla'); $r->schicken(1, 'Carla'); file_put_contents($marke, "1\n"); $s = $werktag($s + 500 * 86400);
check($lauf($s)['uebergeben'] === 0 && !$jobs() && $r->wartend() === 1 && str_contains($r->hindernis($s), 'Sicherung'), 'steht: ' . $r->hindernis($s));
$r2 = new Recall($env->db, new Zeiten($env->db), $datei); $r2->anlassSpeichern(2, ['auto' => '1'] + $r2->anlaesse()[2], true); $r2->vormerken($ben, 2, $heute, 'Carla');
check($lauf($s + 60)['auf der Tagesliste'] === 0, 'auch keine Tagesliste');
check(str_contains($h = $b->get('/')->body, 'id="recall-halt"') && str_contains($h, 'Geprüft, weiter verschicken') && str_contains($b->get('/verwaltung/recall')->body, 'Geprüft, weiter verschicken'), 'Startseite und Recall sagen es');
check(str_contains(\Praxisherz\Core\RecallSeite::startHinweis($r, false, 'x'), 'Das bestätigt ein Admin.') && !str_contains(\Praxisherz\Core\RecallSeite::startHinweis($r, false, 'x'), '<form'), 'ohne Admin kein Knopf');
check($b->post('/verwaltung/recall', ['aktion' => 'weiter'])->status === 303 && !is_file($marke) && $r->angehalten() === '' && !str_contains($b->get('/')->body, 'recall-halt'), 'bestätigt');
check($lauf($s + 120)['uebergeben'] === 1, 'läuft wieder');
echo "recall_ablauf ok\n";
