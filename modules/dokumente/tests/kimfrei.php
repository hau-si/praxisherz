<?php
declare(strict_types=1);
// Modul Dokumente: „An T2med geben“ – Übernommenes bleibt mit KIM-Filter drei Tage im KIM-Postfach und lässt sich so lange freigeben; Rückgängig, Abholung,
// Ausschalten ohne Doppelempfang. Mit dem echten Abrufprogramm gegen den nachgebauten POP3-Server, der Dienst selbst: test_kimfilter.py. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Auskunft, Dokumente, Faxen, KimFilter, Messdaten, Post, PostAnsicht, Praxistage, Rueck, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $teil, string $msg): void { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $teil), $msg . ': ' . $e->getMessage()); return; } check(false, $msg); }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "dokumente: An T2med geben übersprungen (python3 fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-kimfrei-' . bin2hex(random_bytes(4));
foreach (['dokumente', 'schluessel', 'verbindungen', 'run/dokumente'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/dokumente";
Faxen::$austausch = "$dir/fax";
Messdaten::$austausch = "$dir/qm";
putenv("PRAXISHERZ_FLUECHTIG=$dir/run");
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => date('Y-m-d', time() - 50 * 86400), 'bis' => date('Y-m-d', time() + 50 * 86400), 'tage' => []]];     // jeden Tag offen
$k = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
Post::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
Post::$warten = 0;
$pdfs = [];
foreach (['a', 'b', 'c'] as $x) file_put_contents($pdfs[$x] = "$dir/$x.pdf", dk_text_pdf([['Praxis Beispiel', "Befund $x"]]));
const NUTZER = 'praxis@beispiel.kim.example#mail.example.org:995#M1#C1#P1';
$server = proc_open([$python, '-B', __DIR__ . '/post-server.py', $pdfs['a'], NUTZER, $pdfs['a']], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr);
$port = (int)trim((string)fgets($rohr[1]));
check($port > 0, 'Testserver läuft');
register_shutdown_function(static function () use ($dir, $server, $rohr) { @fclose($rohr[0]); @proc_terminate($server); exec('rm -r ' . escapeshellarg($dir)); });
$sagen = static function (string $befehl) use ($rohr): array { fwrite($rohr[0], $befehl . "\n"); return explode(' ', trim((string)fgets($rohr[1]))); };
$da = static fn(string $uid): bool => in_array($uid, $sagen('zahl'), true);
$id = '0a0b0c0d';
$kim = ['id' => $id, 'art' => 'kim', 'adresse' => 'praxis@beispiel.kim.example', 'fachdienst' => 'mail.example.org:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'P1', 'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => $port, 'sicher' => 'ohne', 'smtp_port' => 465, 'smtp_fachdienst' => 'smtp.example.org:465'];
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
$basis = static function (array $mehr = []) use ($dir, $kim): void { dk_postfaecher("$dir/verbindungen/dokumente.json", [$mehr + $kim]); Post::abgleichen(); };
$basis();
$pdo = Speicher::pdo();
$lauf = static function () use ($k, $id): void { $alle = json_decode(Speicher::wert('post'), true); foreach ($alle as &$q) if ($q['id'] === $id && $q['stand']) $q['stand']['zeit'] = time() - 3600; Speicher::setzen('post', json_encode($alle)); Post::lauf($k); };
$stufe = static fn(string $modus, bool $an = true) => KimFilter::speichern(($an ? ['an' => '1'] : []) + ['marke' => KimFilter::marke(), 'modus' => $modus, 'quellen' => '192.0.2.20']);
$t2da = static function (int $vor = 0) use ($dir, $id): void { file_put_contents("$dir/run/dokumente/kimfilter.json", json_encode(['zuletzt' => [$id => ['zeit' => time() - $vor, 'gut' => time() - $vor, 'ok' => true]]])); };
$nie = static function () use ($dir): void { @unlink("$dir/run/dokumente/kimfilter.json"); Speicher::setzen('kimfilter_zuletzt', '{}'); };
/** Arztbrief mit diesen PDFs ins Postfach, abrufen, fertig aufbereitet; liefert die Dokumente. */
$brief = static function (string $uid, array $dateien) use ($sagen, $dir, $pdfs, $lauf, $pdo, $id): array {
    $m = "From: arzt@example.org\r\nTo: praxis@beispiel.kim.example\r\nSubject: Befund\r\nX-KIM-Dienstkennung: Arztbrief;VHitG-Versand;V1.2\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"grenze\"\r\n\r\n--grenze\r\nContent-Type: text/plain\r\n\r\nGuten Tag\r\n";
    foreach ($dateien as $i => $x) $m .= "--grenze\r\nContent-Type: application/pdf; name=\"$uid-$i.pdf\"\r\nContent-Disposition: attachment; filename=\"$uid-$i.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode(file_get_contents($pdfs[$x]) . (strlen($x) ? '%' . $uid : ''))) . "\r\n";
    file_put_contents("$dir/$uid.eml", $m . "--grenze--\r\n");
    $sagen("eml $uid $dir/$uid.eml");
    $lauf();
    $pdo->exec("UPDATE dokumente SET status = 'offen' WHERE status IN ('neu', 'lesen')");
    return array_map('intval', array_column(KimFilter::dokumente($id, $uid), 'id'));
};
$status = static fn(array $ids): string => implode(',', array_map(static fn(int $i): string => Dokumente::eins($i)['status'], $ids));
$alt = static fn(string $uid, int $tage) => $pdo->prepare('UPDATE post_gesehen SET zeit = ? WHERE kennung = ?')->execute([time() - $tage * 86400 - 60, $uid]);
$verlauf = static fn(int $dok): string => implode('|', array_column(Dokumente::verlauf($dok), 'text'));
/** T2med holt eine Nachricht und löscht sie (ohne den Filter dazwischen). */
$t2holt = static function (string $uid) use ($port): void {
    $s = fsockopen('127.0.0.1', $port); stream_set_timeout($s, 5); fgets($s);
    $f = static function (string $z) use ($s): string { fwrite($s, "$z\r\n"); return (string)fgets($s); };
    $f('USER ' . NUTZER); $f('PASS geheim-nur-im-test'); $f('UIDL');
    $nr = 0;
    while (!in_array($z = trim((string)fgets($s)), ['.', ''], true)) if (explode(' ', $z)[1] === $uid) $nr = (int)$z;
    check($nr > 0 && str_starts_with($f("DELE $nr"), '+OK') && str_starts_with($f('QUIT'), '+OK'), "T2med holt $uid");
};
$lauf();                                                    // erster Abruf merkt nur

// ---- Löschen: sofort, mit Filter und T2med erst nach drei Tagen ----------------------------------------------------------
$brief('s1', ['a']);
check(!$da('s1') && $pdo->query('SELECT COUNT(*) FROM kim_dokumente')->fetchColumn() == 0, 'ohne Filter: gleich gelöscht');
$stufe('durchreichen'); $t2da();
$brief('s2', ['a']);
check(!$da('s2'), 'nur durchreichen: gleich gelöscht, T2med sieht ja alles');
$stufe('briefe'); $nie();
$brief('s3', ['a']);
check(!$da('s3') && !KimFilter::behaelt($id), 'T2med war noch nie am Filter: gleich gelöscht, sonst holte es sie am Filter vorbei');
$t2da(30 * 3600);
$brief('s4', ['a']);
check(!$da('s4'), 'T2med kommt nicht mehr: gleich gelöscht');
$t2da();
$d1 = $brief('k1', ['a', 'b']);
check(count($d1) === 2 && $da('k1') && KimFilter::rest() === 1, 'mit Filter bleibt sie liegen, beide Dokumente kennen die Nachricht');
$lauf();
check($da('k1') && count(KimFilter::dokumente($id, 'k1')) === 2 && $pdo->query("SELECT COUNT(*) FROM dokumente WHERE quelle = 'kim'")->fetchColumn() == 6, 'der nächste Abruf lässt sie liegen und übernimmt sie nicht noch einmal');
$alt('k1', 2); $lauf();
check($da('k1'), 'nach zwei Tagen noch da');
$alt('k1', 3); $lauf();
check(!$da('k1') && KimFilter::dokumente($id, 'k1') === [] && KimFilter::rest() === 0 && !str_contains($verlauf($d1[0]), 'abgeholt'), 'nach drei Tagen wirklich gelöscht, kein Merker übrig, kein falscher Vermerk');
check(KimFilter::amDokument(Dokumente::eins($d1[0])) === null, 'gelöscht: kein Knopf');
wirft(static fn() => Post::umgangSpeichern($id, []), 'Nur durchreichen', 'Löschen bleibt an');

// ---- Freigeben, Doppelklick, Rückgängig ---------------------------------------------------------------------------------
$d2 = $brief('k2', ['a', 'b', 'c']);
Dokumente::setzen($d2[2], ['dok_ok' => 1, 'abgelegt' => time(), 'status' => 'erledigt']);
check(KimFilter::amDokument(Dokumente::eins($d2[0])) === ['postfach' => $id, 'kennung' => 'k2', 'lage' => 'geht'], 'freigebbar');
check(KimFilter::freigeben($id, 'k2', 'Anna Muster') === 'frei' && $status($d2) === 'papierkorb,papierkorb,erledigt', 'ganze Nachricht: Offenes in den Papierkorb, Abgelegtes bleibt: ' . $status($d2));
check(str_contains($verlauf($d2[0]), 'beim nächsten Abruf') && str_contains($verlauf($d2[2]), 'An T2med gegeben') && !str_contains($verlauf($d2[0]), 'angekommen'), 'Verlauf an allen');
check(KimFilter::freigeben($id, 'k2', 'Bernd Beispiel') === 'frei' && substr_count($verlauf($d2[0]), 'An T2med gegeben') === 1 && $pdo->query("SELECT COUNT(*) FROM kim_frei WHERE kennung = 'k2'")->fetchColumn() == 1, 'zweiter Klick und zweiter PC tun nichts');
$alt('k2', 9); $lauf();
check($da('k2') && $status($d2) === 'papierkorb,papierkorb,erledigt', 'Freigegebenes löscht Praxisherz nie und übernimmt es nicht wieder');
check(KimFilter::zurueck($id, 'k2', 'Anna Muster') === 'zurueck' && $status($d2) === 'offen,offen,erledigt' && KimFilter::amDokument(Dokumente::eins($d2[0]))['lage'] === 'geht', 'zurückgenommen');
check(KimFilter::zurueck($id, 'k2', 'Anna Muster') === 'zurueck', 'zweimal zurück schadet nicht');
// T2med hat den Inhalt schon: nicht mehr zurück
KimFilter::freigeben($id, 'k2', 'Anna Muster');
$pdo->exec("UPDATE kim_frei SET geholt = 1 WHERE kennung = 'k2'");
check(KimFilter::zurueck($id, 'k2', 'Anna Muster') === 'abgeholt' && KimFilter::freigeben($id, 'k2', 'Anna Muster') === 'abgeholt' && $status($d2) === 'papierkorb,papierkorb,erledigt', 'abgeholt: bleibt, wie es ist');
$t2holt('k2'); $lauf();
check(str_contains($verlauf($d2[0]), 'vermutlich von T2med abgeholt') && $pdo->query("SELECT COUNT(*) FROM kim_frei WHERE kennung = 'k2'")->fetchColumn() == 0 && KimFilter::zurueck($id, 'k2', 'Anna Muster') === 'weg', 'Abholung erkannt und vermerkt');
check(KimFilter::freigeben($id, 'gibt-es-nicht', 'Anna Muster') === 'weg', 'unbekannt oder schon gelöscht');

// ---- Ein Anhang ist endgültig gelöscht: Dann behält T2med die Nachricht --------------------------------------------------------
$dx = $brief('kx', ['a', 'b']);
$vorher = Rueck::stand($dx);
KimFilter::freigeben($id, 'kx', 'Anna Muster');
$rx = Rueck::merken('t2med', $vorher, ['login' => 'anna', 'name' => 'Anna Muster'], '/dokumente/', kim: [$id, 'kx']);
Dokumente::loeschen($dx[0]);
wirft(static fn() => KimFilter::zurueck($id, 'kx', 'Anna Muster'), 'endgültig gelöscht', 'nicht zurücknehmen');
wirft(static fn() => Rueck::zurueck($rx, ['login' => 'anna', 'name' => 'Anna Muster']), 'endgültig gelöscht', '„Rückgängig“ ebenso');
check($status([$dx[1]]) === 'papierkorb' && $pdo->query("SELECT COUNT(*) FROM kim_frei WHERE kennung = 'kx'")->fetchColumn() == 1, 'Freigabe bleibt bestehen');
$t2holt('kx'); $lauf();

// ---- Während T2med oder der Abruf am Postfach ist ---------------------------------------------------------------------------
$d3 = $brief('k3', ['a']);
$sperre = fopen(Post::sperrdatei('praxis@beispiel.kim.example'), 'c'); flock($sperre, LOCK_EX);
wirft(static fn() => KimFilter::freigeben($id, 'k3', 'Anna Muster'), 'gerade belegt', 'laufende Sitzung: nichts geschieht');
check($status($d3) === 'offen', 'Dokument unverändert');
flock($sperre, LOCK_UN);
$vorher = Rueck::stand($d3);
KimFilter::freigeben($id, 'k3', 'Anna Muster');
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$rg = Rueck::merken('t2med', $vorher, $anna, '/dokumente/', kim: [$id, 'k3']);
flock($sperre, LOCK_EX);
wirft(static fn() => KimFilter::zurueck($id, 'k3', 'Anna Muster'), 'gerade belegt', 'T2med liest gerade: nicht zurücknehmen');
wirft(static fn() => Rueck::zurueck($rg, $anna), 'gerade belegt', '„Rückgängig“ ebenso');
fclose($sperre);
$pdo->exec("UPDATE kim_frei SET geholt = 1 WHERE kennung = 'k3'");
wirft(static fn() => Rueck::zurueck($rg, $anna), 'schon abgeholt', '„Rückgängig“ nach der Abholung');
check($status($d3) === 'papierkorb', 'dann bleibt auch das Dokument');
$pdo->exec("UPDATE kim_frei SET geholt = 0 WHERE kennung = 'k3'");
check(Rueck::zurueck($rg, $anna)['n'] === 1 && $status($d3) === 'offen' && $pdo->query("SELECT COUNT(*) FROM kim_frei WHERE kennung = 'k3'")->fetchColumn() == 0, '„Rückgängig“ nimmt Freigabe und Papierkorb zurück');
$pdo->exec("UPDATE dokumente SET status = 'neu' WHERE id = {$d3[0]}");
wirft(static fn() => KimFilter::freigeben($id, 'k3', 'Anna Muster'), 'aufbereitet', 'wird noch aufbereitet');
check($pdo->query('SELECT COUNT(*) FROM kim_frei')->fetchColumn() == 0, 'nichts freigegeben');
$pdo->exec("UPDATE dokumente SET status = 'offen' WHERE id = {$d3[0]}");

// ---- Wie im Browser: Knopf, Rückgängig, „Doch nicht an T2med“ --------------------------------------------------------------------
const MARKE = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
$aufruf = static function (string $uri, string $rechte, ?array $felder = null) use ($dir): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $felder !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster',
        'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => MARKE, 'HTTP_HOST' => 'praxisherz.example.org'];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $wurzel = dirname(__DIR__, 3);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export(($felder ?? []) + ['csrf' => MARKE], true) . '; register_shutdown_function(function () { echo "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); });'
        . "require '$wurzel/core/php/modul/Praxisherz.php'; \$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', \$_SERVER, '$dir/verbindungen', '$dir/schluessel'); require '$wurzel/modules/dokumente/public/index.php';";
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/dokumente", 'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/fax", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/ohne", 'PRAXISHERZ_FLUECHTIG' => "$dir/run", 'PATH' => '/usr/bin:/bin']);
    fclose($r[0]); $aus = (string)stream_get_contents($r[1]); $err = (string)stream_get_contents($r[2]); proc_close($p);
    check(!preg_match('/(Warning|Notice|Deprecated|Fatal|Uncaught)/', $err), "PHP-Meldung bei $uri: $err");
    return $aus;
};
$klick = static fn(string $aktion, int $dok, string $rechte = 'eingang'): string => $aufruf('/dokumente/aktion', $rechte, ['aktion' => $aktion, 'id' => (string)$dok, 'zurueck' => "/dokumente/?id=$dok"]);
$knopf = static fn(int $dok): string => preg_match('#<form(?:(?!</form>).)*value="an-t2med">(?:(?!</form>).)*</form>#s', $aufruf("/dokumente/?id=$dok", 'eingang'), $m) ? $m[0] : '';
$x = $d3[0];
$seite = $aufruf("/dokumente/?id=$x", 'eingang');
check(substr_count($seite, 'an T2med geben …') === 1 && !str_contains($seite, 'An T2med geben') && strpos($seite, 'value="an-t2med"') > strpos($seite, 'dk-akt rechts dk-mehr')
    && preg_match('#value="an-t2med">(?:(?!</form>).)*</form></li></ul></div></details>#s', $seite) === 1, 'nur als letzte Zeile in „Mehr“, sonst nirgends');
check(str_contains($knopf($x), 'Ausnahme: an T2med geben …</button>') && str_contains($knopf($x), 'name="csrf"') && str_contains($knopf($x), 'data-frage="Nur nötig, wenn die Nachricht für T2med bestimmt war') && !str_contains($knopf($x), 'Achtung'), 'Zeile mit Rückfrage');
Dokumente::setzen($x, ['abgelegt' => time()]);
check(str_contains($knopf($x), 'steht schon in der T2med-Akte und käme dort doppelt an'), 'schon abgelegt: die Rückfrage sagt es');
Dokumente::setzen($x, ['abgelegt' => 0]);
$klick('an-t2med', $x, 'fax');
check($status($d3) === 'offen', 'ohne Recht am Posteingang nichts');
$aus = $klick('an-t2med', $x);
check($status($d3) === 'papierkorb' && preg_match('/#ORT=(\S*[?&]rg=(\d+))/', $aus, $m) === 1, 'ein Klick: ' . substr($aus, -200));
$s = $aufruf($m[1], 'eingang');
check(str_contains($s, 'An T2med gegeben: ') && str_contains($s, 'T2med holt die Nachricht beim nächsten Abruf.') && str_contains($s, 'value="rueck"'), 'Satz mit „Rückgängig“');
check(str_contains($klick('an-t2med', $x), 'ok=t2med-frei'), 'zweiter Klick: nur die Meldung');
$s = $aufruf("/dokumente/?bereich=papierkorb&id=$x", 'eingang');
check(str_contains($s, 'Doch nicht an T2med</button>') && str_contains($s, 'value="an-t2med-zurueck"') && $knopf($x) === '', 'im Papierkorb: Stand und Weg zurück');
check(str_contains($klick('an-t2med-zurueck', $x), 'ok=t2med-zurueck') && $status($d3) === 'offen' && $knopf($x) !== '', 'zurückgeholt');
$klick('an-t2med', $x);
$pdo->exec("UPDATE kim_frei SET geholt = 1 WHERE kennung = 'k3'");
$s = $aufruf("/dokumente/?bereich=papierkorb&id=$x", 'eingang');
check(str_contains($s, 'T2med hat die Nachricht abgeholt.') && !str_contains($s, 'Doch nicht an T2med'), 'abgeholt: kein Weg zurück');
check(str_contains(urldecode($klick('an-t2med-zurueck', $x)), 'schon abgeholt'), 'alter Knopf am zweiten PC: Grund statt stillem Nichts');
$t2holt('k3'); $lauf();

// ---- Ausschalten und Zurückstufen: erst löschen, dann darf T2med wieder alles sehen -----------------------------------------------------
$datei = "$dir/dokumente/kimfilter.json";
$auftrag = static fn(): ?array => is_file($datei) ? json_decode((string)file_get_contents($datei), true) : null;
$d4 = $brief('k4', ['a']);
$d5 = $brief('k5', ['b']);
KimFilter::freigeben($id, 'k5', 'Anna Muster');
$stufe('durchreichen');
check(KimFilter::raeumt() && $auftrag()['modus'] === 'durchreichen' && $auftrag()['konten'][0]['rest'] === true, 'zurückgestuft: Dienst verbirgt Übernommenes weiter');
check($knopf($d4[0]) === '' && !str_contains($aufruf("/dokumente/?id={$d4[0]}", 'eingang'), 'an T2med geben'), 'Filter hält nichts mehr zurück: keine Zeile, kein Wort dazu');
wirft(static fn() => KimFilter::freigeben($id, 'k4', 'Anna Muster'), 'hält gerade nichts zurück', 'auch nicht über das Telefon');
wirft(static fn() => KimFilter::zurueck($id, 'k5', 'Anna Muster'), 'nicht mehr zurücknehmen', 'T2med kann sie am Filter vorbei geholt haben');
wirft(static fn() => Post::umgangSpeichern($id, []), 'löscht gerade noch', '„Löschen“ bleibt an, bis alles weg ist');
check(str_contains(PostAnsicht::filter(), 'Eine Nachricht, die Praxisherz übernommen hat, liegt noch im KIM-Postfach'), 'Hinweis in den Einstellungen');
$lauf(); Post::abgleichen();
check(!$da('k4') && $da('k5') && !KimFilter::raeumt() && !isset($auftrag()['konten'][0]['rest']) && !str_contains(PostAnsicht::filter(), 'löscht noch'), 'nächster Abruf: Übernommenes weg, Freigegebenes liegt für T2med');
$t2holt('k5'); $lauf();
$stufe('alles');
$brief('k6', ['a']);
$stufe('alles', false);
check(!KimFilter::an() && KimFilter::raeumt() && $auftrag()['modus'] === 'durchreichen', 'ausgeschaltet: Dienst läuft, bis nichts Übernommenes mehr da ist');
$stufe('alles');
check(!KimFilter::raeumt() && $auftrag()['modus'] === 'alles' && $da('k6'), 'gleich wieder eingeschaltet: bleibt liegen');
$stufe('alles', false);
$lauf(); Post::abgleichen();
check(!$da('k6') && !KimFilter::raeumt() && $auftrag() === null, 'gelöscht, dann hört der Dienst auf');

// ---- Zugang ändern, Postfach ausschalten --------------------------------------------------------------------------------------------------
$stufe('briefe');
$d7 = $brief('k7', ['a']);
$basis(['port' => $port, 'host' => 'localhost']);
$lauf(); $lauf();
$n = (int)$pdo->query("SELECT COUNT(*) FROM dokumente WHERE quelle = 'kim'")->fetchColumn();
check($da('k7') && KimFilter::amDokument(Dokumente::eins($d7[0]))['lage'] === 'geht' && $auftrag()['konten'][0]['host'] === 'localhost', 'neue Adresse des Clientmoduls: bleibt verborgen und freigebbar');
$basis(['an' => false]);
check($auftrag()['konten'][0]['modus'] === 'durchreichen' && $auftrag()['konten'][0]['rest'] === true && KimFilter::amDokument(Dokumente::eins($d7[0])) === null, 'Postfach aus: T2med bekommt alles außer dem Übernommenen');
$basis();
$lauf();
check((int)$pdo->query("SELECT COUNT(*) FROM dokumente WHERE quelle = 'kim'")->fetchColumn() === $n && $da('k7'), 'wieder an: nichts doppelt');

// ---- Alte Sicherung zurückgespielt: T2med war „zuletzt“ vor Tagen da --------------------------------------------------------------------------
@unlink("$dir/run/dokumente/kimfilter.json");
Speicher::setzen('kimfilter_zuletzt', (string)json_encode([$id => time() - 10 * 86400]));
$lauf();
check(!$da('k7') && (int)$pdo->query("SELECT COUNT(*) FROM dokumente WHERE quelle = 'kim'")->fetchColumn() === $n, 'Übernommenes gleich gelöscht, damit T2med es nicht am Filter vorbei bekommt');

// ---- Postfach entfernt ------------------------------------------------------------------------------------------------------------------------
$t2da(); $brief('k8', ['a']);
file_put_contents("$dir/verbindungen/dokumente.json", '{}'); dk_postfaecher("$dir/verbindungen/dokumente.json", []); Post::abgleichen();
check($pdo->query('SELECT COUNT(*) FROM kim_dokumente')->fetchColumn() == 0 && $auftrag() === null, 'Merker weg');
check(str_contains((string)json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE), '"nach":"3 Tagen"') && str_contains((string)file_get_contents(dirname(__DIR__) . '/src/PostAnsicht.php'), 'KimFilter::BEHALTEN'), 'Auskunft nennt die Frist aus derselben Konstante');
echo "dokumente: An T2med geben ok\n";
