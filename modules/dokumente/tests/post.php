<?php
declare(strict_types=1);
// Modul Dokumente: Postfächer (E-Mail, KIM) – Einstellungen, Abruf mit dem echten Abrufprogramm gegen einen nachgebauten POP3-Server,
// Merkliste, Löschen, Zertifikat bestätigen. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use PraxisherzDokumente\{Dokumente, Faxen, Messdaten, Post, PostAnsicht, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "dokumente: Postfächer übersprungen (python3 fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-post-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/austausch-telefon";
Messdaten::$austausch = "$dir/austausch-qm";   // fehlt zuerst: ohne das Modul QM bleibt alles wie gewohnt
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
Post::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
PraxisherzDokumente\Ansicht::$csrf = 'x';

// ---- Nachgebauter Server ----------------------------------------------------------------------------------------
file_put_contents("$dir/brief.pdf", dk_text_pdf([['Klinikum Beispielstadt', 'Entlassbrief', 'Patient: Max Mustermann, geb. 01.02.1950']]));
// Ein „Foto“ (Rauschen, damit es größer als ein Logo ist).
$bild = imagecreatetruecolor(500, 500);
mt_srand(7);
for ($y = 0; $y < 500; $y += 2) for ($x = 0; $x < 500; $x += 2) imagefilledrectangle($bild, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xffffff));
imagejpeg($bild, "$dir/foto.jpg", 92);
check(filesize("$dir/foto.jpg") > 40000, 'Testbild groß genug');
$kimNutzer = 'praxis.beispiel@kv.dox.kim.telematik#mail.kv.dox.kim.telematik:995#Mandant1#Praxisherz#Platz1';
$server = proc_open([$python, '-B', __DIR__ . '/post-server.py', "$dir/brief.pdf", $kimNutzer, "$dir/foto.jpg"], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr);
$port = (int)trim((string)fgets($rohr[1]));
check($port > 0, 'Testserver läuft');
register_shutdown_function(static function () use ($dir, $server, $rohr) { @fclose($rohr[0]); @proc_terminate($server); exec('rm -r ' . escapeshellarg($dir)); });
$sagen = static function (string $befehl) use ($rohr): array { fwrite($rohr[0], $befehl . "\n"); return explode(' ', trim((string)fgets($rohr[1]))); };

// ---- Zugang aus der Basis, Umgang aus dem Modul -------------------------------------------------------------------
// Die Eingaben (KIM-Adresse, Mailserver, Zertifikat …) prüft die Basis: tests/core/test_postfach.py.
$verb = "$dir/verbindungen/dokumente.json";
$id = '0a0b0c0d';
$kim = ['id' => $id, 'art' => 'kim', 'adresse' => 'praxis.beispiel@kv.dox.kim.telematik', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Platz1',
    'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => $port, 'sicher' => 'ohne'];
check(Post::alle() === [] && str_contains(PostAnsicht::fold(''), 'Noch kein Postfach eingerichtet') && str_contains(PostAnsicht::fold(''), 'href="/verwaltung/verbindungen?v=kim&amp;a=neu#kim-neu"')
    && str_contains(PostAnsicht::fold(''), 'href="/verwaltung/verbindungen?v=mail&amp;a=neu#mail-neu"'), 'ohne Postfach: Links genau zum Hinzufügen in der Basis');
dk_postfaecher($verb, [$kim]);
Post::abgleichen();
$p = Post::eins($id);
check($p && $p['erst'] === true && $p['loeschen'] === true && Post::leer('email')['loeschen'] === false && in_array('KIM-Mail', Post::BEFUND_DIENSTE, true), 'neues KIM-Postfach: Befunde löschen vorgewählt, vorhandene Post nur merken');
check(!preg_match('/geheim-nur-im-test|127\.0\.0\.1|passwort/', Speicher::wert('post')), 'im Modul liegt kein Zugang: ' . Speicher::wert('post'));
check(is_file(Post::marke()), 'Marke für den Dienst gesetzt');
Post::umgangSpeichern($id, []);
check(Post::eins($id)['loeschen'] === false && str_contains(wirft(fn() => Post::umgangSpeichern('ffffffff', []), 'fremdes Postfach'), 'gibt es nicht mehr'), 'Umgang gespeichert');
$seite = PostAnsicht::fold($id);
check(!str_contains($seite, 'geheim-nur-im-test') && !str_contains($seite, 'type="password"') && str_contains($seite, 'post-speichern') && str_contains($seite, 'Befunde nach der Übernahme im KIM-Postfach löschen')
    && str_contains($seite, 'href="/verwaltung/verbindungen?v=kim&amp;a=' . $id . '#kim-' . $id . '"'), 'Formular ohne Zugang, mit Link genau zum KIM-Konto');

// ---- Erster Abruf merkt nur, was schon da ist ---------------------------------------------------------------------
$stellen = static function () use ($id): void { $alle = json_decode(Speicher::wert('post'), true); foreach ($alle as &$q) if ($q['id'] === $id) $q['stand']['zeit'] = time() - 3600; Speicher::setzen('post', json_encode($alle)); };
$stellen();
[$neu, $fehler] = Post::lauf($k);
check([$neu, $fehler] === [0, 0] && Post::eins($id)['erst'] === false, 'erster Abruf übernimmt nichts');
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM post_gesehen WHERE stand = 'alt'")->fetchColumn() === 1, 'vorhandene Nachricht gemerkt');
check(Post::lauf($k) === [0, 0], 'gleich danach ist das Postfach noch nicht wieder an der Reihe');

// ---- Neue Post -----------------------------------------------------------------------------------------------------
$sagen('neu');
$stellen();
[$neu, $fehler] = Post::lauf($k);
check([$neu, $fehler] === [2, 0], 'zwei Dokumente aus einer Nachricht (PDF und Bild), eAU und Nachricht ohne Anhang nicht: ' . json_encode([$neu, $fehler]));
$liste = Dokumente::liste('offen');
check(count($liste) === 2 && $liste[0]['quelle'] === 'kim' && $liste[0]['herkunft'] === 'erika.beispiel@example.org', 'Dokumente im Posteingang mit Quelle KIM und Absender');
$verlauf = implode(' | ', array_column(Dokumente::verlauf((int)$liste[0]['id']), 'text')) . implode(' | ', array_column(Dokumente::verlauf((int)$liste[1]['id']), 'text'));
check(str_contains($verlauf, 'Betreff der Nachricht: „Entlassbrief Max Mustermann“') && str_contains($verlauf, 'Anhang „brief.pdf“'), 'Betreff und Name des Anhangs stehen im Verlauf');
$stand = Speicher::pdo()->query("SELECT kennung, stand FROM post_gesehen ORDER BY kennung")->fetchAll(PDO::FETCH_KEY_PAIR);
check($stand === ['alt1' => 'alt', 'n1' => 'ok', 'n2' => 'leer', 'n3' => 'dienst', 'n4' => 'warten'], 'Merkliste: ' . json_encode($stand));
check($sagen('zahl') === ['alt1', 'n1', 'n2', 'n3', 'n4'], 'auf dem Server wurde nichts gelöscht');
check(glob("$dir/daten/arbeit/post-*") === [], 'Arbeitsordner aufgeräumt');
$stellen();
check(Post::lauf($k) === [0, 0] && count(Dokumente::liste('offen')) === 2, 'nichts kommt doppelt');

// Nicht entschlüsselte KIM-Nachricht: später noch einmal versuchen.
$sagen('entschluesselt');
$stellen();
check(Post::lauf($k) === [0, 0], 'vor Ablauf der Wartezeit kein neuer Versuch');
Speicher::pdo()->exec("UPDATE post_gesehen SET zeit = zeit - 3600 WHERE stand = 'warten'");
$stellen();
check(Post::lauf($k) === [1, 0] && count(Dokumente::liste('offen')) === 3, 'nach der Wartezeit wird die jetzt lesbare Nachricht übernommen');
$v = json_decode((string)Speicher::pdo()->query("SELECT vorgabe FROM dokumente WHERE vorgabe != '' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
check(is_array($v) && $v['absender'] === 'Neurologische Praxis Beispielstadt' && $v['datum'] === '2026-12-10' && $v['patient'] === ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1950-02-01'], 'eArztbrief: Angaben aus der beiliegenden Datei gemerkt: ' . json_encode($v));

// ---- Zu viele Anhänge: übernommen, was geht, Nachricht nie löschen, Hinweis --------------------------------------------
$sagen('viele');
$stellen();
check(Post::lauf($k) === [10, 0] && count(Dokumente::liste('offen')) === 13, 'die ersten zehn Anhänge sind übernommen');
check((string)Speicher::pdo()->query("SELECT stand FROM post_gesehen WHERE kennung = 'n5'")->fetchColumn() === 'teil' && Post::unvollstaendig() === [$id => 1], 'Nachricht als „teilweise übernommen“ gemerkt');
check(str_contains(PostAnsicht::fold(''), '1 Nachricht nicht vollständig übernommen') && str_contains(PostAnsicht::fold(''), 'post-teil'), 'Einstellungen zeigen es mit „Erledigt“');
check(str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => true], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), 'nicht vollständig übernommen'), 'Hinweis für Admins');
check(!str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => false], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), 'nicht vollständig'), 'andere sehen ihn nicht');

// ---- Löschen nur mit Haken, nur Übernommenes ----------------------------------------------------------------------
Post::umgangSpeichern($id, ['loeschen' => '1']);
Post::abgleichen();
check(Post::eins($id)['erst'] === false && Post::eins($id)['loeschen'] === true, 'gleicher Zugang beginnt nicht neu');
$stellen();
check(Post::lauf($k) === [0, 0], 'Abruf mit Löschen');
check($sagen('zahl') === ['alt1', 'n2', 'n3', 'n5'], 'gelöscht sind nur die vollständig übernommenen Nachrichten: ' . implode(' ', $sagen('zahl')));
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM post_gesehen')->fetchColumn() === 4, 'Merker gelöschter Nachrichten sind weg');
// Neue Nachricht wird gleich beim selben Abruf gelöscht, nicht erst beim nächsten (sonst holte T2med sie dazwischen ab)
$sagen('brief2');
$stellen();
check(Post::lauf($k) === [1, 0] && !in_array('n6', $sagen('zahl'), true), 'neue Nachricht beim selben Abruf übernommen und gelöscht: ' . implode(' ', $sagen('zahl')));
Post::unvollstaendigErledigt($id);
$stellen();
check(Post::unvollstaendig() === [] && Post::lauf($k) === [0, 0] && in_array('n5', $sagen('zahl'), true) && count(Dokumente::liste('offen')) === 14, '„Erledigt“ nimmt den Hinweis weg, gelöscht wird die Nachricht trotzdem nie, nichts kommt doppelt');

// ---- Virenprüfung gelingt nicht: Die Nachricht wartet im Postfach, nach einer halben Stunde kommt sie gekennzeichnet an ----------------
file_put_contents("$dir/pruefer.sh", "#!/bin/sh\nexit \$(cat '$dir/pruefer.code')\n");
file_put_contents("$dir/pruefer.code", '2');
PraxisherzDokumente\Virenscan::$programm = ['/bin/sh', "$dir/pruefer.sh"];
$sagen('brief3');
$stellen();
check(Post::lauf($k) === [0, 0] && in_array('n7', $sagen('zahl'), true) && count(Dokumente::liste('offen')) === 14, 'Prüfung gelingt nicht: nichts angenommen, nichts gelöscht');
check(PraxisherzDokumente\Virenscan::gestoertSeit() > 0 && str_contains(PostAnsicht::fold(''), 'antwortet nicht'), 'der Ausfall steht in den Einstellungen');
$vh = static fn(): string => (string)json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => true], 'anna', '/dokumente'));
check(!str_contains($vh(), 'Virenschutz'), 'kurzer Ausfall gibt noch keinen Hinweis');
$vj = json_decode(file_get_contents("$dir/daten/viren.json"), true);
$vj['seit'] -= 1900; foreach ($vj['wartet'] as &$z) $z -= 1900; unset($z);
file_put_contents("$dir/daten/viren.json", json_encode($vj));
check(str_contains($vh(), 'Virenschutz antwortet nicht'), 'Hinweis für Admins');
$stellen();
$vl = Post::lauf($k);
check($vl === [1, 0], 'nach der Wartezeit bleibt keine Post liegen: ' . json_encode($vl) );
$vd = Dokumente::liste('offen');
check(str_contains(implode('|', array_merge(...array_map(static fn($d) => array_column(Dokumente::verlauf((int)$d['id']), 'text'), $vd))), 'Nicht auf Viren geprüft'), 'im Verlauf steht, dass nicht geprüft wurde');
file_put_contents("$dir/pruefer.code", '0');
check(PraxisherzDokumente\Virenscan::annehmen("$dir/brief.pdf") === 'sauber', 'Prüfung gelingt wieder');
check(PraxisherzDokumente\Virenscan::gestoertSeit() === 0 && !str_contains($vh(), 'Virenschutz'), 'gelingt die Prüfung wieder, ist der Hinweis weg');
PraxisherzDokumente\Virenscan::$programm = null;

// ---- Fehler: Stand, Hinweis, kein Passwort in der Meldung ---------------------------------------------------------
dk_postfaecher($verb, [['passwort' => 'falsch'] + $kim]);
Post::umgangSpeichern($id, []);
$stellen();
check(Post::lauf($k) === [0, 1] && Post::eins($id)['stand']['ok'] === false && Post::eins($id)['erst'] === false, 'Abruf meldet den Fehler; ein neues Passwort beginnt nicht neu');
$m = Post::eins($id)['stand']['meldung'];
check(str_contains($m, 'Anmeldung') && !str_contains($m, 'falsch'), 'Anmeldefehler ohne Passwort in der Meldung');
check(Post::gestoert() === 0, 'kurzer Ausfall gibt noch keinen Hinweis');
$alle = json_decode(Speicher::wert('post'), true); $alle[0]['stand']['seit'] = time() - 3600; Speicher::setzen('post', json_encode($alle));
check(Post::gestoert() === 1 && str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => true], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), 'Postfach wird nicht abgerufen'), 'Hinweis für Admins nach 30 Minuten');
check(!str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => false], 'anna', '/dokumente')), 'Postfach'), 'andere sehen den Hinweis nicht');
check(str_contains(PostAnsicht::fold(''), 'tag err'), 'Fehler steht in den Einstellungen');

// Nichts verteilt (Basis schreibt gerade): alles bleibt, wie es ist
file_put_contents($verb, '{}');
Post::abgleichen();
check(str_contains(Speicher::wert('post'), $id) && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM post_gesehen')->fetchColumn() > 0, 'ohne Verteilung wird nichts vergessen');
// Anderer Server: Merkliste gilt nicht mehr
dk_postfaecher($verb, [['host' => '127.0.0.2', 'sicher' => 'tls'] + $kim]);
Post::abgleichen();
check(Post::eins($id)['erst'] === true && Post::eins($id)['stand'] === [] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM post_gesehen')->fetchColumn() === 0, 'neuer Server beginnt neu');

// ---- E-Mail-Postfach, Entfernen ------------------------------------------------------------------------------------
$mail = ['id' => '11112222', 'art' => 'email', 'adresse' => 'eingang@example.org', 'host' => 'imap.example.org', 'passwort' => 'x', 'an' => false];
dk_postfaecher($verb, [$mail, ['id' => '33334444', 'alles' => true] + $mail]);
Post::abgleichen();
check(Post::eins($id) === null && !str_contains(Speicher::wert('post'), $id), 'in der Basis entfernt: hier vergessen');
check(Post::eins('11112222')['erst'] === true && Post::eins('33334444')['erst'] === false && !is_file(Post::marke()), '„auch vorhandene Nachrichten“ überspringt das Merken; ausgeschaltet keine Marke');
dk_postfaecher($verb, []);
Post::abgleichen();
check(Post::alle() === [] && Speicher::wert('post') === '[]' && count(Dokumente::liste('offen')) === 15, 'übernommene Dokumente bleiben');

// ---- Messgeräte der Kühlschränke: CSV und PDF eingetragener Absender gehen an QM -------------------------------------
$mess = ['id' => '55556666', 'art' => 'email', 'adresse' => $kimNutzer, 'host' => '127.0.0.1', 'port' => $port, 'protokoll' => 'pop3', 'sicher' => 'ohne', 'passwort' => 'geheim-nur-im-test'];
$vorher = count(Dokumente::liste('offen'));
dk_postfaecher($verb, [$mess]);
Post::abgleichen();
$messStellen = static function (): void { $alle = json_decode(Speicher::wert('post'), true); foreach ($alle as &$q) $q['stand']['zeit'] = time() - 3600; Speicher::setzen('post', json_encode($alle)); };
check(Post::lauf($k) === [0, 0] && !is_dir(Messdaten::$austausch), 'erster Abruf merkt nur; ohne das Modul QM wird nichts angelegt');
mkdir(Messdaten::$austausch, 0700);
$liste = static fn(array $a, int $zeit): int|false => file_put_contents(Messdaten::$austausch . '/absender.json', json_encode(['format' => 1, 'zeit' => $zeit, 'absender' => $a]));
$liste(['bericht@example.org'], time() - Messdaten::GILT - 10);
check(Messdaten::absender() === [], 'eine sehr alte Liste gilt nicht mehr (Modul entfernt)');
$liste(['Bericht@Example.org', 'kein absender', 7], time() - 20 * 86400);
check(Messdaten::absender() === ['bericht@example.org'], 'Praxisferien schaden nicht; Ungültiges fällt weg');
$sagen('messdaten');
$messStellen();
$r = Post::lauf($k);
check($r === [1, 0], 'nur der fremde PDF-Anhang wird ein Dokument: ' . json_encode([$r, Post::eins('55556666')['stand'], Speicher::pdo()->query('SELECT kennung, stand FROM post_gesehen')->fetchAll(PDO::FETCH_KEY_PAIR)]));
$offen = Dokumente::liste('offen');
check(count($offen) === $vorher + 1 && !in_array('bericht@example.org', array_column($offen, 'herkunft'), true), 'aus den Messdaten wird kein Dokument');
$j = glob(Messdaten::$austausch . '/mail-*.json');
check(count($j) === 1 && preg_match('#/mail-[0-9]{8}_[0-9]{6}-[0-9a-f]{12}\.json$#D', $j[0]) === 1 && (fileperms($j[0]) & 0777) === 0660, 'eine Übergabe, für die Gruppe lesbar');
$d = json_decode((string)file_get_contents($j[0]), true);
check($d['format'] === 1 && $d['von'] === 'bericht@example.org' && $d['betreff'] === 'Export' && $d['bestaetigt'] === 'ja' && $d['zu_gross'] === [] && $d['andere'] === []
    && array_column($d['dateien'], 'name') === ['werte.csv', 'monat.pdf'] && array_column($d['dateien'], 'art') === ['csv', 'pdf'], 'Beschreibung: ' . json_encode($d));
foreach ($d['dateien'] as $x) check((fileperms(Messdaten::$austausch . '/' . $x['datei']) & 0777) === 0660, 'Anhang für die Gruppe lesbar');
check(str_contains((string)file_get_contents(Messdaten::$austausch . '/' . $d['dateien'][0]['datei']), '11.12.2026 10:10;5,2'), 'CSV unverändert');
$gemerkt = Speicher::pdo()->query("SELECT kennung, stand FROM post_gesehen WHERE kennung LIKE 'w%' ORDER BY kennung")->fetchAll(PDO::FETCH_KEY_PAIR);
check($gemerkt === ['w1' => 'ok', 'w2' => 'ok', 'w3' => 'leer'], 'Merkliste: ' . json_encode($gemerkt));
$s = json_decode((string)file_get_contents(Messdaten::$austausch . '/stand.json'), true);
check($s['format'] === 1 && $s['postfach'] === true && $s['zeit'] >= time() - 30, 'QM erfährt, dass abgerufen wird');
check(str_contains(PostAnsicht::fold(''), 'CSV und PDF von bericht@example.org gehen an QM'), 'steht in den Einstellungen');
$messStellen();
check(Post::lauf($k) === [0, 0] && count(glob(Messdaten::$austausch . '/mail-*.json')) === 1, 'nichts kommt doppelt');
// QM nimmt nichts an (Ordner voll): Nachricht bleibt ungemerkt im Postfach und kommt wieder
$fuell = [];
for ($i = 0; $i < Messdaten::WARTEN_MAX; $i++) { $fuell[] = $f = Messdaten::$austausch . '/mail-20261201_000000-' . sprintf('%012x', $i) . '.json'; touch($f); }
Speicher::pdo()->exec("DELETE FROM post_gesehen WHERE kennung = 'w1'");
$messStellen();
Post::lauf($k);
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM post_gesehen WHERE kennung = 'w1'")->fetchColumn() === 0 && count(Dokumente::liste('offen')) === $vorher + 1, 'nicht gemerkt, solange QM nichts abholt');
array_map('unlink', $fuell);
$messStellen();
Post::lauf($k);
check((string)Speicher::pdo()->query("SELECT stand FROM post_gesehen WHERE kennung = 'w1'")->fetchColumn() === 'ok' && count(glob(Messdaten::$austausch . '/mail-*.json')) === 2, 'danach kommt sie an');
// Dasselbe Postfach zugleich für Anliegen: Messdaten gehen nur an QM, alles andere (auch eine Warnung des Geräts ohne Datei) nur ans Telefon
if (!is_dir(Faxen::$austausch)) mkdir(Faxen::$austausch, 0700, true);
file_put_contents(Faxen::$austausch . '/telefon-schluessel.pem', openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]))['key']);
Post::umgangSpeichern('55556666', ['anliegen' => '1']);
Speicher::pdo()->exec("DELETE FROM post_gesehen WHERE kennung IN ('w1', 'w2', 'w3')");
$offenVor = count(Dokumente::liste('offen'));
$messStellen();
Post::lauf($k);
check(count(glob(Messdaten::$austausch . '/mail-*.json')) === 3 && count(glob(Faxen::$austausch . '/anfragen/*.json.enc') ?: []) === 2 && count(Dokumente::liste('offen')) === $offenVor, 'Messdaten an QM, die beiden anderen als Anliegen, nichts im Posteingang: '
    . json_encode([count(glob(Messdaten::$austausch . '/mail-*.json')), array_map('basename', glob(Faxen::$austausch . '/anfragen/*') ?: []), count(Dokumente::liste('offen')) - $offenVor]));
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM post_gesehen WHERE kennung IN ('w1', 'w2', 'w3')")->fetchColumn() === 3, 'jede Nachricht genau einmal gemerkt');
dk_postfaecher($verb, []);
Post::abgleichen();
check(json_decode((string)file_get_contents(Messdaten::$austausch . '/stand.json'), true)['postfach'] === false, 'ohne Postfach sagt es das auch');
Messdaten::$austausch = "$dir/gibt-es-nicht";

// ---- Einmaliger Umzug der Zugänge in die Basis (21.12.2026) --------------------------------------------------------
$alt = ['id' => 'aaaa1111', 'art' => 'email', 'name' => 'Praxis', 'an' => true, 'protokoll' => 'imap', 'host' => 'imap.example.org', 'port' => 993, 'sicher' => 'tls', 'abdruck' => '', 'gesehen' => '', 'nutzer' => 'praxis@example.org',
    'passwort' => $k->verschluesseln('geheim-nur-im-test', 'post'), 'ordner' => 'INBOX', 'loeschen' => false, 'erst' => false, 'stand' => ['zeit' => 5, 'ok' => true], 'anliegen' => true, 'spam_abruf' => true];
$altKim = ['id' => 'bbbb2222', 'nutzer' => '', 'loeschen' => true] + $kim + ['protokoll' => 'pop3', 'ordner' => 'INBOX', 'name' => 'KIM', 'an' => true, 'abdruck' => '', 'erst' => false, 'stand' => []];
$altKim['passwort'] = '';
file_put_contents($verb, '{}');
Speicher::setzen('post', json_encode([$alt, $altKim]));
Speicher::pdo()->exec("INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES ('aaaa1111', '77.1', 'ok', 1, 5), ('bbbb2222', 'n1', 'ok', 1, 5)");
check(Post::uebergeben() === 2 && Post::uebergeben() === 0, 'einmal übergeben');
$datei = "$dir/daten/post-uebergabe.json";
$u = json_decode((string)file_get_contents($datei), true)['postfaecher'];
check((fileperms($datei) & 0777) === 0600 && $u[0]['passwort'] === 'geheim-nur-im-test' && $u[0]['id'] === 'aaaa1111' && $u[1]['fachdienst'] === $kim['fachdienst'] && !isset($u[0]['stand']), 'Übergabe an die Basis nur für den Besitzer lesbar');
check(!preg_match('/imap\.example|v1:/', Speicher::wert('post')) && str_contains(Speicher::wert('post'), '"anliegen":true'), 'Zugang hier gelöscht, Umgang bleibt');
dk_postfaecher($verb, []);
Post::abgleichen();
check(str_contains(Speicher::wert('post'), 'aaaa1111'), 'vor der Übernahme durch die Basis wird nichts vergessen');
unlink($datei);
dk_postfaecher($verb, [['id' => 'aaaa1111', 'art' => 'email', 'adresse' => 'praxis@example.org', 'host' => 'imap.example.org', 'passwort' => 'geheim-nur-im-test'], ['id' => 'bbbb2222'] + $kim]);
Post::abgleichen();
$p = Post::eins('aaaa1111');
check($p['erst'] === false && $p['anliegen'] && $p['spam_abruf'] && $p['stand']['zeit'] === 5 && Post::eins('bbbb2222')['erst'] === false && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM post_gesehen')->fetchColumn() === 2,
    'nach dem Umzug läuft alles ohne Neubeginn weiter');
// Passwort aus einem fremden Schlüssel: nicht still leer übergeben
Speicher::setzen('post', json_encode([['id' => 'cccc3333', 'passwort' => 'v1:kaputt'] + $altKim, $altKim]));
check(Post::uebergeben() === 2, 'zweite Übergabe');
$u = json_decode((string)file_get_contents($datei), true)['postfaecher'];
check($u[0]['passwort'] === '' && ($u[0]['passwort_unlesbar'] ?? false) === true && !isset($u[1]['passwort_unlesbar']), 'unlesbares Passwort ist gekennzeichnet');

echo "dokumente: Postfächer ok\n";
