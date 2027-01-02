<?php
declare(strict_types=1);
// Modul Dokumente: KIM-Nachrichten, die nur aus Text bestehen, als Anliegen ins Telefon; Antworten per KIM aus dem Telefon und am Dokument; Anzeige des
// Nachrichtentextes. Echtes Abrufprogramm gegen ein nachgebautes Clientmodul, das Telefon spielt der Test. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Ansicht, Dokumente, Faxen, KimAnsicht, KimAustausch, Post, PostAnsicht, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $teil): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "Meldung „{$teil}“ statt: " . $e->getMessage()); return; } check(false, "kein Fehler: $teil"); }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '' || !is_executable('/usr/bin/qpdf')) { echo "dokumente: KIM-Text übersprungen (python3 oder qpdf fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-kimtext-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'tel', 'f'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/tel";
dk_verzeichnis("$dir/patienten", [['name' => 'Heim Beispiel', 'kim' => 'heim@anbieter.kim.telematik']]);
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
Post::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
Ansicht::$csrf = 'x';
Ansicht::$login = 'anna';
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'admin' => true, 'fax' => true];
$wer = ['login' => 'anna', 'name' => 'Anna Muster'];
$adresse = 'praxis.beispiel@anbieter.kim.telematik';
$server = proc_open([$python, '-B', __DIR__ . '/kimtext-server.py', "$adresse#mail.anbieter.kim.telematik:995#M1#C1#A1"], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr);
[$port, $smtp] = array_map('intval', explode(' ', trim((string)fgets($rohr[1]))) + [0, 0]);
check($port > 0 && $smtp > 0, 'Testserver läuft');
register_shutdown_function(static function () use ($dir, $server, $rohr) { @fclose($rohr[0]); @proc_terminate($server); exec('rm -r ' . escapeshellarg($dir)); });
$sagen = static function (string $befehl) use ($rohr): mixed { fwrite($rohr[0], $befehl . "\n"); return json_decode((string)fgets($rohr[1]), true); };
$fach = ['id' => '0a0b0c0d', 'art' => 'kim', 'adresse' => $adresse, 'fachdienst' => 'mail.anbieter.kim.telematik:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'A1', 'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => $port, 'sicher' => 'ohne'];
$einrichten = static function (bool $senden) use ($dir, $fach, $smtp): void { dk_postfaecher("$dir/verbindungen/dokumente.json", [$fach + ($senden ? ['smtp_port' => $smtp, 'smtp_fachdienst' => 'smtp.anbieter.kim.telematik:465'] : [])]); Post::abgleichen(); };
$einrichten(false);

$pdo = Speicher::pdo();
$holen = static function () use ($k): array { $a = json_decode(Speicher::wert('post'), true); foreach ($a as &$q) { $q['stand']['zeit'] = 1; $q['erst'] = false; } Speicher::setzen('post', (string)json_encode($a)); return Post::lauf($k); };
$mail = static function (string $uid, string $betreff, string $text, array $kopf = [], string $pdf = '') use ($dir, $sagen): void {
    $h = $kopf + ['From' => 'Station 3 <Heim@Anbieter.kim.telematik>', 'To' => 'praxis.beispiel@anbieter.kim.telematik', 'Subject' => mb_encode_mimeheader($betreff, 'UTF-8', 'B'), 'Date' => 'Fri, 11 Dec 2026 10:15:00 +0100', 'Message-ID' => "<$uid@x.example>",
        'References' => '<davor@x.example>', 'X-KIM-Dienstkennung' => 'KIM-Mail;Default;V1.0', 'X-KIM-DecryptionResult' => '00', 'X-KIM-IntegrityCheckResult' => '01', 'MIME-Version' => '1.0'];
    $koerper = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $roh = implode('', array_map(static fn($n, $w) => "$n: $w\r\n", array_keys($h), $h)) . ($pdf === '' ? $koerper : "Content-Type: multipart/mixed; boundary=\"g\"\r\n\r\n--g\r\n$koerper--g\r\nContent-Type: application/pdf; name=\"befund.pdf\"\r\nContent-Disposition: attachment; filename=\"befund.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($pdf)) . "--g--\r\n");
    file_put_contents("$dir/f/$uid.eml", $roh);
    $sagen("eml $uid $dir/f/$uid.eml");
};
$stand = static fn(string $uid): string => (string)$pdo->query("SELECT stand FROM post_gesehen WHERE kennung = '$uid'")->fetchColumn();

// ---- Ohne Telefon bleibt die Textnachricht wie bisher liegen ---------------------------------------------------------
$geheim = 'Bitte die Verordnung für Zimmer 4 prüfen.';
$mail('a1', 'Rückfrage', $geheim);
check($holen() === [0, 0] && $stand('a1') === 'leer' && $sagen('da') === ['a1'] && !is_dir("$dir/tel/anfragen"), 'ohne Telefon: bleibt im KIM-Postfach, für T2med sichtbar');
$form = PostAnsicht::fold('0a0b0c0d');
check(str_contains($form, 'name="kimtext" value="1" checked') && str_contains($form, 'nimmt noch keine an'), 'Schalter ab Werk an, mit Hinweis, solange das Telefon fehlt');
check(!is_file("$dir/tel/kim/dokumente.json"), 'nichts angeboten, solange das Telefon nicht bereit ist');

// ---- Mit Telefon ------------------------------------------------------------------------------------------------------------
$tel = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents("$dir/tel/telefon-schluessel.pem", openssl_pkey_get_details($tel)['key']);
$mail('a2', 'Rückfrage', $geheim);
check($holen() === [0, 0] && $stand('a2') === 'leer', 'älteres Telefon ohne kim/bereit: bleibt liegen');
mkdir("$dir/tel/kim", 0770);
touch("$dir/tel/kim/bereit");
check(!str_contains(PostAnsicht::fold('0a0b0c0d'), 'nimmt noch keine an'), 'Hinweis weg');
$mail('b1', 'Rückfrage Zimmer 4', $geheim);
$mail('b2', 'Abwesend', 'Ich bin nicht da.', ['Auto-Submitted' => 'auto-replied']);
check($holen() === [1, 0], 'eine Nachricht übernommen');
$da = glob("$dir/tel/anfragen/*.json.enc");
check(count($da) === 1 && preg_match('/^20261211_101500_kim-[0-9a-f]{12}$/', $kennung = basename($da[0], '.json.enc')) === 1, 'ein Anliegen: ' . json_encode($da));
$e = json_decode((string)file_get_contents($da[0]), true);
openssl_private_decrypt(base64_decode($e['ek']), $sk, $tel, OPENSSL_PKCS1_OAEP_PADDING);
$a = json_decode((string)openssl_decrypt(base64_decode($e['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($e['iv']), base64_decode($e['tag']), 'praxisherz-vorgang-v2'), true);
$p = $a['payload'];
check($a['typ'] === 'kim' && [$p['quelle'], $p['kim'], $p['absender'], $p['betreff'], $p['anliegen'], $p['kim_kennung'], $p['echt']] === ['kim', 'heim@anbieter.kim.telematik', 'Heim Beispiel', 'Rückfrage Zimmer 4', $geheim, $kennung, '']
    && !isset($p['email'], $p['spam'], $p['patient']), 'Inhalt des Anliegens: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
check((fileperms($da[0]) & 0777) === 0660 && !str_contains((string)file_get_contents($da[0]), 'Zimmer') && Dokumente::liste('alle') === [], 'verschlüsselt, Rechte 0660, kein Dokument');
check($sagen('da') === ['a1', 'a2', 'b2'] && $stand('b2') === 'leer', 'übernommen und gleich im Postfach gelöscht; die automatische Antwort bleibt liegen: ' . json_encode($sagen('da')));
// Bricht der Dienst nach der Übergabe ab, entsteht kein zweites Anliegen
$sagen("eml b1 $dir/f/b1.eml");
unlink($da[0]);
check($holen() === [1, 0] && glob("$dir/tel/anfragen/*.json.enc") === [] && $sagen('da') === ['a1', 'a2', 'b2'], 'zweiter Versuch: kein zweites Anliegen, dann im Postfach gelöscht: ' . json_encode($sagen('da')));
// Nicht beschreibbar: nichts merken, beim nächsten Abruf wieder
rename("$dir/tel/anfragen", "$dir/tel/anfragen-weg"); touch("$dir/tel/anfragen");
$mail('b3', 'Zweite Frage', 'Noch eine Frage.');
check($holen() === [0, 0] && $stand('b3') === '' && in_array('b3', $sagen('da'), true), 'Austausch gestört: Nachricht bleibt und gilt als neu');
unlink("$dir/tel/anfragen");
check($holen() === [1, 0] && count(glob("$dir/tel/anfragen/*.json.enc")) === 1 && !in_array('b3', $sagen('da'), true), 'danach übernommen');
// Das Telefon holt nichts mehr ab (angehalten, abgestürzt): nichts übergeben, im Postfach lassen, Hinweis; läuft es wieder, kommt sie nach
$alt = glob("$dir/tel/anfragen/*.json.enc")[0];
touch($alt, time() - 1000);
$mail('t1', 'Telefon steht', 'Kommt das an?');
$hinweis = static fn(): string => json_encode(Dokumente::hinweise(Ansicht::$r, 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE);
check($holen() === [0, 0] && $stand('t1') === 'telefon' && in_array('t1', $sagen('da'), true) && count(glob("$dir/tel/anfragen/*.json.enc")) === 1, 'Telefon holt nichts ab: Nachricht bleibt im KIM-Postfach');
check(str_contains($hinweis(), '1 KIM-Nachricht kommt nicht im Telefon an') && str_contains(PostAnsicht::fold('0a0b0c0d'), 'nimmt noch keine an'), 'Hinweis für Admins');
check($holen() === [0, 0] && $stand('t1') === 'telefon', 'solange es steht: nicht noch einmal geholt');
unlink($alt);
check($holen() === [1, 0] && !in_array('t1', $sagen('da'), true) && count(glob("$dir/tel/anfragen/*.json.enc")) === 1 && !str_contains($hinweis(), 'nicht im Telefon an'), 'Telefon läuft wieder: nachgeholt');
// Schalter aus
Post::umgangSpeichern('0a0b0c0d', ['loeschen' => '1']);
$mail('b4', 'Ohne Schalter', 'Text.');
check($holen() === [0, 0] && $stand('b4') === 'leer' && !str_contains(PostAnsicht::fold('0a0b0c0d'), 'name="kimtext" value="1" checked'), 'Schalter aus: bleibt liegen');
Post::umgangSpeichern('0a0b0c0d', ['loeschen' => '1', 'kimtext' => '1']);

// ---- Angebot an das Telefon ------------------------------------------------------------------------------------------------
KimAustausch::anbieten();
$angebot = json_decode((string)file_get_contents("$dir/tel/kim/dokumente.json"), true);
check($angebot['format'] === 1 && $angebot['senden'] === false && $angebot['t2med'] === false && strlen((string)base64_decode($angebot['pub'])) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 'Angebot: Senden noch nicht möglich');
check((fileperms("$dir/daten/kim-austausch.key") & 0777) === 0600, 'privater Schlüssel nur im Datenordner');
$einrichten(true);
touch("$dir/tel/kim/dokumente.json", 1000);
KimAustausch::anbieten();
check(json_decode((string)file_get_contents("$dir/tel/kim/dokumente.json"), true)['senden'] === true, 'Senden eingerichtet');
touch("$dir/tel/kim/dokumente.json", 1000); clearstatcache();
KimAustausch::anbieten(); clearstatcache();
check(filemtime("$dir/tel/kim/dokumente.json") === 1000, 'unverändert: nichts geschrieben');

// ---- Antwort aus dem Telefon ------------------------------------------------------------------------------------------------
mkdir("$dir/tel/kim/auftraege", 0770);
$auftrag = static function (string $nr, array $mehr = [], ?array $inhalt = null) use ($dir, $angebot, $kennung): string {
    $f = "$dir/tel/kim/auftraege/$nr.json";
    file_put_contents($f, (string)json_encode($mehr + ['format' => 1, 'art' => 'antwort', 'kennung' => $kennung, 'ab' => time() - 1, 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($inhalt ?? ['text' => "Ja, bitte.\nGrüße", 'wer' => 'Anna Muster']), base64_decode($angebot['pub'])))]));
    return $f;
};
$melden = static function (string $nr) use ($dir): array { $f = "$dir/tel/kim/stand/$nr.json"; $j = json_decode((string)@file_get_contents($f), true) ?: []; @unlink($f); return $j; };
$n = static fn(string $z): string => str_repeat($z, 32);
$f = $auftrag($n('1'), ['ab' => time() + 60]);
$holen();
check(is_file($f) && $sagen('gesendet')[0] === 0 && $melden($n('1')) === [], 'vor „ab“ bleibt der Auftrag liegen („Rückgängig“)');
unlink($f);
$f = $auftrag($n('1'));
$holen();
[$zahl, $an, $roh] = $sagen('gesendet');
check($zahl === 1 && str_contains($an, 'heim@anbieter.kim.telematik') && str_contains($roh, 'In-Reply-To: <b1@x.example>') && str_contains($roh, 'References: <davor@x.example> <b1@x.example>'), "gesendet an den Absender, im Verlauf: $an");
check(str_contains($roh, 'X-KIM-Dienstkennung: KIM-Mail;Default;V1.0') && str_contains($roh, 'Re: ') && str_contains(quoted_printable_decode($roh) . base64_decode((string)strstr($roh, "\r\n\r\n")), 'Ja, bitte.'), "Inhalt: $roh");
$m = $melden($n('1'));
check([$m['format'], $m['kennung'], $m['art'], $m['stand'], $m['grund']] === [1, $kennung, 'antwort', 'gesendet', ''] && !is_file($f) && !glob("$dir/tel/kim/auftraege/.*.json"), 'Stand gemeldet, Auftrag weg: ' . json_encode($m));
check((string)$pdo->query("SELECT text FROM kim_antworten WHERE auftrag = '" . $n('1') . "'")->fetchColumn() === '', 'Text nach dem Senden nicht aufgehoben');
$auftrag($n('1'));
$holen();
check($sagen('gesendet')[0] === 1, 'derselbe Auftrag zweimal: einmal gesendet');
// Ablehnung ohne Adresse und Servertext im Grund; ungeklärt nie von selbst noch einmal
$sagen('smtp empfaenger');
$auftrag($n('2')); $holen(); $m = $melden($n('2'));
check($m['stand'] === 'fehler' && str_contains($m['grund'], 'Empfänger wurde abgelehnt') && !str_contains($m['grund'], '@'), 'abgelehnt: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
$sagen('smtp abbruch');
$auftrag($n('3')); $holen(); $m = $melden($n('3'));
$sagen('smtp');
check($m['stand'] === 'ungeklaert' && str_contains($m['grund'], 'ungeklärt'), 'Verbindung nach dem Übertragen abgebrochen: ungeklärt');
$zahl = $sagen('gesendet')[0];
$holen();
check($sagen('gesendet')[0] === $zahl && $melden($n('3')) === [], 'nicht von selbst wiederholt');
// Unterbrochen mitten im Senden
$pdo->exec("INSERT INTO kim_antworten (auftrag, nachricht, anliegen, text, stand, ab, zeit) SELECT '" . $n('4') . "', id, anliegen, 'x', 'sendet', " . time() . ', ' . time() . " FROM kim_nachrichten WHERE anliegen = '$kennung'");
// Lange liegen geblieben (Server aus, Sicherung zurückgespielt)
$pdo->exec("INSERT INTO kim_antworten (auftrag, nachricht, anliegen, text, stand, ab, zeit) SELECT '" . $n('5') . "', id, anliegen, 'x', 'wartet', " . (time() - 7200) . ', ' . (time() - 7200) . " FROM kim_nachrichten WHERE anliegen = '$kennung'");
$auftrag($n('6'), ['ab' => time() - 90000]);
$auftrag($n('7'), ['kennung' => '20261211_101500_kim-000000000000']);
$auftrag($n('8'), ['box' => base64_encode('kein Umschlag')]);
$auftrag($n('9'), [], ['text' => '  ', 'wer' => 'Anna Muster']);
$auftrag($n('a'), ['art' => 't2med'], ['wer' => 'Anna Muster']);
file_put_contents("$dir/tel/kim/auftraege/" . $n('b') . '.json', 'kein JSON');
file_put_contents("$dir/tel/kim/auftraege/fremd.txt", 'x');
$holen();
foreach (['4' => ['ungeklaert', 'unterbrochen'], '5' => ['ungeklaert', 'länger als eine Stunde'], '6' => ['fehler', 'einen Tag'], '7' => ['fehler', 'nicht mehr bekannt'], '8' => ['fehler', 'nicht lesen'], '9' => ['fehler', 'keinen Text'], 'b' => ['fehler', 'nicht lesen']] as $z => [$s, $g]) {
    $m = $melden($n((string)$z));
    check(($m['stand'] ?? '') === $s && str_contains($m['grund'], $g), "Auftrag $z: " . json_encode($m, JSON_UNESCAPED_UNICODE));
}
check(($melden($n('a'))['stand'] ?? '') !== '' && $sagen('gesendet')[0] === $zahl, 'T2med-Auftrag beantwortet, nichts davon gesendet');
// Unzustellbar-Meldung findet die Antwort aus dem Telefon
$msgid = (string)$pdo->query("SELECT msgid FROM kim_antworten WHERE auftrag = '" . $n('1') . "'")->fetchColumn();
check(preg_match('/^<[0-9a-f]{32}@anbieter\.kim\.telematik>$/', $msgid) === 1 && in_array($msgid, PraxisherzDokumente\Kim::kennungen(), true), 'Message-ID gemerkt');
check(PraxisherzDokumente\Kim::unzustellbar(['kennung' => $msgid, 'an' => 'heim@anbieter.kim.telematik', 'code' => '5.1.1'], time()) === 1, 'Rückmeldung zugeordnet');
$holen();
$m = $melden($n('1'));
check($m['stand'] === 'zurueck' && $m['kennung'] === $kennung && $m['grund'] !== '' && !str_contains($m['grund'], '@'), 'Stand „zurueck“ für das Telefon: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
check(PraxisherzDokumente\Kim::unzustellbar(['kennung' => $msgid, 'an' => '', 'code' => '5.1.1'], time()) === 0, 'dieselbe Meldung noch einmal: nichts');
// Ohne eingeschaltetes Postfach lehnt der Dienst verarbeiten ab
$auftrag($n('c'));
KimAustausch::ablehnen();
check($melden($n('c'))['stand'] === 'fehler' && $sagen('gesendet')[0] === $zahl, 'Postfach aus: abgelehnt statt vergessen');

// ---- Mit Anhang: Text am Dokument, in der Suche, nach dem Teilen; Antwort am Dokument ----------------------------------------
$lang = implode("\n", array_fill(0, 30, 'Zeile mit Pflegebericht.'));
$mail('c1', 'Re: Befund', 'Bitte zeitnah ansehen, Stichwort Wunddoku.', [], dk_text_pdf([['Heim Beispiel', 'Bericht'], ['Seite zwei', 'Wunde']]));
$mail('c2', 'Lang', $lang, ['From' => 'unbekannt@anbieter.kim.telematik'], dk_text_pdf([['Anderer Bericht']]));
check($holen() === [2, 0], 'zwei Dokumente');
$nach = static fn(string $b): array => Dokumente::eins((int)$pdo->query("SELECT d.id FROM dokumente d JOIN kim_nachrichten n ON n.id = d.kim WHERE n.betreff = '$b' ORDER BY d.id LIMIT 1")->fetchColumn());
$d = $nach('Re: Befund');
$id = (int)$d['id'];
Dokumente::setzen($id, ['status' => 'offen', 'seiten' => 2]);
$text = static fn(array $d): string => KimAnsicht::text($d, (string)json_decode((string)$d['vorgabe'], true)['text']);
check(str_contains($text($d), 'dk-nachricht" open') && str_contains($text($d), 'Nachricht von Heim Beispiel') && str_contains($text($d), 'Wunddoku'), 'kurzer Text offen zu sehen: ' . $text($d));
check(!str_contains($text($nach('Lang')), ' open') && str_contains($text($nach('Lang')), 'Nachricht von Station') === false && str_contains($text($nach('Lang')), 'unbekannt@'), 'langer Text zugeklappt, Absender ohne Eintrag mit Adresse');
check(array_map('intval', array_column(Dokumente::liste('offen', 'Wunddoku'), 'id')) === [$id], 'Suche findet den Text der Nachricht');
$teil = Verarbeitung::teilen($id, 2, 'Anna Muster');
$t = Dokumente::eins(is_int($teil) ? $teil : (int)$pdo->query('SELECT MAX(id) FROM dokumente')->fetchColumn());
check((int)$t['id'] !== $id && (int)$t['kim'] === (int)$d['kim'] && str_contains($text($t), 'Wunddoku'), 'abgetrenntes Dokument behält Text und Antwortweg');

$d = Dokumente::eins($id);
$knopf = KimAnsicht::knopf($d, $k);
check(str_contains($knopf, 'Per KIM antworten') && str_contains($knopf, 'heim@anbieter.kim.telematik') && str_contains($knopf, 'value="kim-antwort"') && str_contains($knopf, 'data-nicht-merken') && !str_contains($knopf, 'style='), 'Knopf „Antworten“');
Ansicht::$r['fax'] = false;
check(KimAnsicht::knopf($d, $k) === '', 'nur mit dem Recht „fax“');
Ansicht::$r['fax'] = true;
$heim = 'heim@anbieter.kim.telematik';
$nr = KimAustausch::antworten($id, 'Wird erledigt.', $n('d'), $wer, 60, $heim, "Praxis Beispiel");
check($nr > 0 && KimAustausch::antworten($id, 'Wird erledigt.', $n('d'), $wer, 60, $heim, "Praxis Beispiel") === $nr && count(KimAustausch::liste($id)) === 1, 'Doppelklick: eine Antwort');
$holen();
check(KimAustausch::eine($nr)['stand'] === 'wartet' && KimAnsicht::knopf(Dokumente::eins($id), $k) === '' && str_contains(KimAnsicht::stand(Dokumente::eins($id)), 'wird gesendet'), 'wartet, solange „Rückgängig“ geht');
wirft(fn() => KimAustausch::zurueck($nr, ['login' => 'bernd', 'name' => 'Bernd']), 'lässt sich nicht rückgängig');
check(KimAustausch::zurueck($nr, $wer) === $id && KimAustausch::liste($id) === [], 'zurückgenommen');
$nr = KimAustausch::antworten($id, 'Wird erledigt.', $n('e'), $wer, 0, $heim, "Praxis Beispiel");
$holen();
[$neu, , $roh] = $sagen('gesendet');
check($neu === $zahl + 1 && str_contains($roh, 'Subject: Re: Befund') && str_contains($roh, 'Praxis Beispiel') && str_contains($roh, 'In-Reply-To: <c1@x.example>'), "gesendet, „Re:“ nicht doppelt: $roh");
wirft(fn() => KimAustausch::zurueck($nr, $wer), 'schon unterwegs');
check(str_contains(KimAnsicht::stand(Dokumente::eins($id)), 'Ihre Antwort per KIM') && str_contains(KimAnsicht::stand(Dokumente::eins($id)), 'Wird erledigt.') && !glob("$dir/tel/kim/stand/*.json"), 'am Dokument zu sehen, das Telefon erfährt davon nichts');
// Dieselbe PDF kommt von jemand anderem, während das Antwortfeld offen ist: nichts geht an eine Adresse, die niemand gesehen hat
$vor = Dokumente::eins($id);
$andere = KimAustausch::merken(['id' => '0a0b0c0d'], ['kennung' => 'zz', 'von' => 'andere@anbieter.kim.telematik', 'zeit' => 5, 'betreff' => 'Re: Befund']);
Dokumente::setzen($id, ['kim' => $andere]);
foreach ([1, 2] as $_) wirft(fn() => KimAustausch::antworten($id, 'Nur für das Heim.', $n('0'), $wer, 0, 'heim@anbieter.kim.telematik'), 'anderen Absender');
$holen();
$a = KimAustausch::liste($id)[0];
$html = KimAnsicht::stand(Dokumente::eins($id));
check($sagen('gesendet')[0] === $neu && $a['stand'] === 'fehler' && count(KimAustausch::liste($id)) === 2 && str_contains($html, 'Nur für das Heim.') && str_contains($html, 'geht an andere@anbieter.kim.telematik') && str_contains($html, 'Noch einmal senden'), 'nichts gesendet, Text bleibt, neuer Empfänger steht da');
$pdo->exec('DELETE FROM kim_antworten WHERE id = ' . (int)$a['id']);
Dokumente::setzen($id, ['kim' => $vor['kim']]);
// Kommt zurück, während das Dokument schon erledigt ist: wieder offen, mit Marke in der Liste
Dokumente::erledigen($id, 'Anna Muster');
check(PraxisherzDokumente\Kim::unzustellbar(['kennung' => KimAustausch::eine($nr)['msgid'], 'an' => '', 'code' => '5.1.1'], time()) === 1, 'Rückmeldung zur Antwort am Dokument');
$d = Dokumente::eins($id);
check($d['status'] !== 'erledigt' && str_contains(KimAnsicht::stand($d), 'nicht zugestellt') && (int)array_column(Dokumente::liste('offen'), 'kim_fehler', 'id')[$id] === 1, 'nicht zugestellt: Dokument wieder offen, Marke in der Liste');
KimAustausch::entscheiden($nr, $id, true, $wer);
KimAustausch::entscheiden($nr, $id, true, $wer);
$holen();
check($sagen('gesendet')[0] === $neu + 1 && KimAustausch::eine($nr)['stand'] === 'gesendet', 'noch einmal gesendet, auf Klick und einmal');
// Über die Seite: Formular, Weiterleitung mit „Rückgängig“, Rechte
$seite = static function (string $uri, string $rechte, ?array $post = null) use ($dir): string {
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $csrf = str_repeat('b', 64);
    $kopf = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte,
        'PRAXISHERZ_CSRF' => $csrf, 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => '%5B%5D', 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Beispiel"}')];
    $code = '$_SERVER = ' . var_export($kopf, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export(($post ?? []) + ['csrf' => $csrf], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); }); require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';'
        . ' $GLOBALS["dk_test_modul"] = new PraxisherzModul("dokumente", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . '); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null, ['PRAXISHERZ_DATEN' => "$dir/daten",
        'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/tel", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PATH' => '/usr/bin:/bin']);
    fclose($r[0]);
    $aus = (string)stream_get_contents($r[1]);
    $err = (string)stream_get_contents($r[2]);
    proc_close($p);
    check(!preg_match('/(Warning|Notice|Deprecated|Fatal|Uncaught)/', $err), "PHP-Meldung bei $uri: $err");
    return $aus;
};
$h = $seite("/dokumente/?id=$id", 'eingang,fax');
check(preg_match('/name="schluessel" value="([0-9a-f]{32})"/', $h, $m) === 1 && substr_count($h, 'value="kim-antwort"') === 1 && str_contains($h, 'name="an" value="heim@anbieter.kim.telematik"') && str_contains($h, 'dk-nachricht" open') && str_contains($h, 'Wird erledigt.'), 'Dokument: Text, frühere Antwort und Antwortfeld stehen auf der Seite');
check(!str_contains($seite("/dokumente/?id=$id", 'eingang'), 'value="kim-antwort"'), 'ohne das Recht „fax“ kein Antwortfeld');
$felder = ['aktion' => 'kim-antwort', 'id' => (string)$id, 'text' => 'Über die Seite.', 'schluessel' => $m[1], 'an' => $heim, 'zurueck' => "/dokumente/?id=$id"];
check(str_contains($seite('/dokumente/aktion', 'eingang', $felder), 'fehler=') && count(KimAustausch::liste($id)) === 1, 'ohne Recht wird nichts angenommen');
check(preg_match('/#ORT=(.*[?&]ka=(\d+).*)$/', $seite('/dokumente/aktion', 'eingang,fax', $felder), $m) === 1 && str_contains($m[1], 'ok=kim-antwort'), 'angenommen, zurück zum Dokument');
$seite('/dokumente/aktion', 'eingang,fax', $felder);
check(count(KimAustausch::liste($id)) === 2, 'neu geladen: keine zweite Antwort');
$nr = (int)$m[2];
if ($k->rueckWarten() > 0) check(str_contains($seite($m[1], 'eingang,fax'), 'value="kim-antwort-zurueck"'), '„Rückgängig“ steht oben');
check(str_contains($seite('/dokumente/aktion', 'eingang,fax', ['aktion' => 'kim-antwort-zurueck', 'id' => (string)$nr, 'zurueck' => "/dokumente/?id=$id"]), 'ok=kim-antwort-zurueck') && count(KimAustausch::liste($id)) === 1, '„Rückgängig“ über die Seite');
// Auf ein Fax per KIM: nur über die Faxnummer des Absenders im Verzeichnis; das Fax geht als PDF mit
dk_verzeichnis("$dir/patienten", [['name' => 'Urologie Beispiel', 'fax' => '030 5550188', 'kim' => 'uro@anbieter.kim.telematik'], ['name' => 'Ohne KIM', 'fax' => '030 5550189']]);
$faxDok = static function (string $nr, string $absender) use ($pdo): array {
    $x = Dokumente::anlegen('fax', dk_text_pdf([["Fax $nr $absender"]]), $nr);
    Dokumente::setzen($x, ['absender' => $absender, 'status' => 'offen']);
    return Dokumente::eins($x);
};
$f = $faxDok('0305550188', 'Ein anderer Name');
check(array_keys(KimAustausch::faxKim($f)) === ['uro@anbieter.kim.telematik'] && str_contains($h = KimAnsicht::knopf($f, $k), '>Per KIM antworten<') && str_contains($h, 'Urologie Beispiel') && str_contains($h, 'Das Fax geht als PDF mit'), 'Fax: Knopf mit dem Eintrag aus dem Verzeichnis');
check(KimAnsicht::knopf($faxDok('0305550189', 'Ohne KIM'), $k) === '' && KimAnsicht::knopf($faxDok('0305550177', 'Urologie Beispiel'), $k) === '', 'ohne KIM-Adresse und allein über den Namen: kein Knopf');
$uro = 'uro@anbieter.kim.telematik';
$davor = $sagen('gesendet')[0];
$nr = KimAustausch::antworten((int)$f['id'], 'Termin passt.', md5('fax7'), $wer, 0, $uro, 'Praxis Beispiel');
check(KimAustausch::antworten((int)$f['id'], 'Termin passt.', md5('fax7'), $wer, 0, $uro, 'Praxis Beispiel') === $nr, 'Fax: Doppelklick ist eine Antwort');
$holen();
[$jetzt, , $roh] = $sagen('gesendet');
check($jetzt === $davor + 1 && KimAustausch::eine($nr)['stand'] === 'gesendet' && str_contains($roh, 'Antwort auf Ihr Fax vom') && !str_contains($roh, 'Re: ') && str_contains($roh, 'Fax.pdf') && str_contains($roh, 'application/pdf') && !str_contains($roh, 'In-Reply-To'), 'Fax: gesendet, mit dem Fax als PDF: ' . substr($roh, 0, 900));
check(str_contains(KimAnsicht::stand(Dokumente::eins((int)$f['id'])), 'Termin passt.'), 'Fax: Antwort steht am Dokument');
$holen();
check($sagen('gesendet')[0] === $jetzt, 'nicht noch einmal');
wirft(fn() => KimAustausch::antworten((int)$f['id'], 'Nur für die Urologie.', md5('fax8'), $wer, 0, 'falsch@anbieter.kim.telematik'), 'andere KIM-Adresse');
$holen();
check($sagen('gesendet')[0] === $jetzt && str_contains(KimAnsicht::stand(Dokumente::eins((int)$f['id'])), 'Nur für die Urologie.'), 'andere Adresse: nichts gesendet, Text bleibt');
$nr = KimAustausch::antworten((int)$f['id'], 'Ohne Datei.', md5('fax9'), $wer, 0, $uro);
rename(Dokumente::pfad($f), Dokumente::pfad($f) . '.weg');
$holen();
check($sagen('gesendet')[0] === $jetzt && KimAustausch::eine($nr)['stand'] === 'fehler', 'Fax fehlt: Fehler statt stillem Versand ohne Anhang');
rename(Dokumente::pfad($f) . '.weg', Dokumente::pfad($f));
// Bereich ohne eigene KIM-Adresse: die der Einrichtung; zwei Einträge mit derselben Nummer: Auswahl
$weg = static fn(int $rid, int $bid, string $fax, string $kim): array => ['rid' => $rid, 'bid' => $rid * 10 + $bid, 'pos' => $bid, 'name' => "Haus $rid", 'bereich' => $bid ? "Bereich $bid" : '', 'fax' => $fax, 'kim' => $kim];
Faxen::$wege = static fn(): array => [$weg(1, 0, '', $uro), $weg(1, 2, '0305550188', ''), $weg(2, 0, '030999', 'fremd@anbieter.kim.telematik')];
check(KimAustausch::faxKim($f) === [$uro => ['kim' => $uro, 'name' => 'Haus 1']], 'Bereich: Adresse der Einrichtung');
Faxen::$wege = static fn(): array => [$weg(1, 0, '0305550188', $uro), $weg(2, 0, '0305550188', 'zwei@anbieter.kim.telematik')];
check(substr_count(KimAnsicht::knopf($f, $k), '<option ') === 2 && KimAustausch::antwortbar($f, 'zwei@anbieter.kim.telematik')['von'] === 'zwei@anbieter.kim.telematik', 'mehrere Adressen: wählen');
Faxen::$wege = null;
// Ohne Versand: Hinweis mit Weg
$einrichten(false);
check(str_contains(KimAnsicht::knopf(Dokumente::eins($id), $k), 'Einrichtung → Verbindungen → KIM') && !str_contains(KimAnsicht::knopf(Dokumente::eins($id), $k), '<textarea'), 'Senden nicht eingerichtet: Hinweis mit Weg');
wirft(fn() => KimAustausch::antworten($id, 'x', $n('f'), $wer, 0, $heim), 'nicht eingerichtet');
check(KimAnsicht::knopf($f, $k) === '', 'Fax: ohne eingerichteten Versand kein zusätzlicher Knopf');

// ---- Kein Klartext im Austausch, Aufräumen ------------------------------------------------------------------------------------
$alles = (string)shell_exec('grep -rlaE "Zimmer|Anna|Heim|telematik|Bitte" ' . escapeshellarg("$dir/tel") . ' --include="*" --exclude="*.pem"');
check(trim($alles) === '', "Klartext im Austauschordner: $alles");
KimAustausch::aufraeumen(time() + 40 * 86400);
check((int)$pdo->query('SELECT COUNT(*) FROM kim_antworten WHERE dokument IS NULL')->fetchColumn() === 0 && KimAustausch::zumAnliegen($kennung) !== null && count(KimAustausch::liste($id)) === 1, 'nach 40 Tagen: Aufträge weg, Antworten ans Anliegen noch möglich');
KimAustausch::aufraeumen(time() + (KimAustausch::BEZUG_TAGE + 1) * 86400);
check(KimAustausch::zumAnliegen($kennung) === null && KimAustausch::zumDokument(Dokumente::eins($id)) !== null, 'nach der Frist vergessen; hinter einem Dokument bleibt sie');
echo "dokumente: KIM-Text in Ordnung\n";
