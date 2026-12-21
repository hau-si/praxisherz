<?php
declare(strict_types=1);
// Modul Dokumente: Postfächer (E-Mail, KIM) – Einstellungen, Abruf mit dem echten Abrufprogramm gegen einen nachgebauten POP3-Server,
// Merkliste, Löschen, Zertifikat bestätigen. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use PraxisherzDokumente\{Dokumente, Post, PostAnsicht, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "dokumente: Postfächer übersprungen (python3 fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-post-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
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

// ---- Einstellungen prüfen ---------------------------------------------------------------------------------------
$kim = ['art' => 'kim', 'name' => 'KIM', 'adresse' => 'Praxis.Beispiel@kv.dox.kim.telematik', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Platz1',
    'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => (string)$port, 'sicher' => 'ohne', 'an' => '1'];
check(str_contains(wirft(fn() => Post::speichern(['adresse' => 'praxis@example.org'] + $kim, $k), 'falsche KIM-Adresse'), 'kim.telematik'), 'KIM-Adresse muss auf .kim.telematik enden');
check(str_contains(wirft(fn() => Post::speichern(['mandant' => 'a#b'] + $kim, $k), 'Mandant mit #'), 'Mandant'), 'Aufrufkontext ohne „#“');
check(str_contains(wirft(fn() => Post::speichern(['fachdienst' => 'mail.kv.dox.kim.telematik'] + $kim, $k), 'Fachdienst ohne Port'), 'Port'), 'Mailserver des Anbieters braucht den Port');
check(str_contains(wirft(fn() => Post::speichern(['fachdienst' => '192.0.2.10:1995'] + $kim, $k), 'Clientmodul als Mailserver'), 'nicht die Adresse des Clientmoduls'), 'IP-Adresse beim Mailserver des Anbieters wird abgelehnt');
check(str_contains(wirft(fn() => Post::speichern(['fachdienst' => 'kim.example.org:995', 'host' => 'kim.example.org'] + $kim, $k), 'Mailserver = Clientmodul'), Post::KVDOX_POP3), 'Mailserver gleich Clientmodul wird abgelehnt, mit Beispiel');
$mailOhne = ['art' => 'email', 'host' => 'imap.example.org', 'port' => '993', 'sicher' => 'tls', 'protokoll' => 'imap', 'nutzer' => 'a@example.org', 'passwort' => ''];
check(str_contains(wirft(fn() => Post::speichern($mailOhne, $k), 'E-Mail ohne Passwort'), 'Passwort'), 'neues E-Mail-Postfach braucht ein Passwort');
$ohne = Post::speichern(['passwort' => ''] + $kim, $k);
check(Post::eins($ohne)['passwort'] === '' && str_contains(PostAnsicht::fold('neu-kim'), 'leer lassen'), 'KIM-Postfach ohne Passwort (bei kv.dox freiwillig)');
check(!str_contains(PostAnsicht::fold($ohne), 'name="ohne_passwort"'), 'ohne gespeichertes Passwort kein Haken zum Löschen');
Post::entfernen($ohne);
check(str_contains(wirft(fn() => Post::speichern(['port' => '70000'] + $kim, $k), 'Port'), 'Port'), 'Port wird geprüft');
check(str_contains(wirft(fn() => Post::speichern(['art' => 'email', 'host' => 'imap.example.org', 'port' => '993', 'sicher' => 'tls', 'protokoll' => 'ftp', 'nutzer' => 'a', 'passwort' => 'b'], $k), 'Protokoll'), 'Protokoll'), 'Protokoll wird geprüft');
check(Post::alle() === [] && !is_file(Post::marke()), 'abgelehnte Eingaben speichern nichts');

$id = Post::speichern($kim, $k);
$p = Post::eins($id);
check($p && $p['adresse'] === 'praxis.beispiel@kv.dox.kim.telematik' && $p['protokoll'] === 'pop3' && $p['erst'] === true && $p['loeschen'] === false, 'KIM-Postfach gespeichert (ohne Löschen, vorhandene Post nur merken)');
check(!str_contains(Speicher::wert('post'), 'geheim-nur-im-test') && str_starts_with($p['passwort'], 'v1:'), 'Passwort liegt nur verschlüsselt vor');
check(is_file(Post::marke()), 'Marke für den Dienst gesetzt');
check(Post::pruefen($id, $k) === 'Verbindung in Ordnung: 1 Nachricht im Postfach.', 'Verbindung prüfen meldet sich mit dem KIM-Benutzernamen an (Adresse#Mailserver#Mandant#Client#Arbeitsplatz)');
$seite = PostAnsicht::fold($id);
check(!str_contains($seite, 'geheim-nur-im-test') && !str_contains($seite, $p['passwort']) && str_contains($seite, 'placeholder="unverändert"'), 'Formular zeigt das Passwort nie');
check(str_contains($seite, 'name="ohne_passwort"'), 'Haken „Ohne Passwort abrufen“ bei gespeichertem Passwort');
check(str_contains($seite, 'Befunde nach der Übernahme im KIM-Postfach löschen') && Post::leer('kim')['loeschen'] === true && Post::leer('email')['loeschen'] === false && in_array('KIM-Mail', Post::BEFUND_DIENSTE, true), 'KIM: Befunde löschen ist für neue KIM-Postfächer vorgewählt');
check(str_contains($seite, 'value="Mandant1"') && str_contains($seite, 'post-speichern') && str_contains(PostAnsicht::fold(''), 'KIM hinzufügen'), 'Formular und Liste');

// ---- Erster Abruf merkt nur, was schon da ist ---------------------------------------------------------------------
check(Post::lauf($k) === [0, 0] && Post::eins($id)['erst'] === true, 'direkt nach dem Prüfen ist das Postfach noch nicht an der Reihe');
$stellen = static function () use ($id): void { $alle = Post::alle(); foreach ($alle as &$q) if ($q['id'] === $id) $q['stand']['zeit'] = time() - 3600; Speicher::setzen('post', json_encode($alle)); };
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
Post::speichern(['id' => $id, 'passwort' => '', 'loeschen' => '1'] + $kim, $k);
check(Post::eins($id)['erst'] === false && Post::eins($id)['loeschen'] === true, 'Ändern ohne Passwort behält es; gleiche Zugangsdaten beginnen nicht neu');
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

// ---- Fehler: Stand, Hinweis, kein Passwort in der Meldung ---------------------------------------------------------
Post::speichern(['id' => $id, 'passwort' => 'falsch', 'loeschen' => ''] + $kim, $k);
$m = wirft(fn() => Post::pruefen($id, $k), 'falsches Passwort');
check(str_contains($m, 'Anmeldung') && !str_contains($m, 'falsch'), 'Anmeldefehler ohne Passwort in der Meldung');
$stellen();
check(Post::lauf($k) === [0, 1] && Post::eins($id)['stand']['ok'] === false, 'Abruf meldet den Fehler');
check(Post::gestoert() === 0, 'kurzer Ausfall gibt noch keinen Hinweis');
$alle = Post::alle(); $alle[0]['stand']['seit'] = time() - 3600; Speicher::setzen('post', json_encode($alle));
check(Post::gestoert() === 1 && str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => true], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), 'Postfach wird nicht abgerufen'), 'Hinweis für Admins nach 30 Minuten');
check(!str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => false], 'anna', '/dokumente')), 'Postfach'), 'andere sehen den Hinweis nicht');
check(str_contains(PostAnsicht::fold(''), 'tag err'), 'Fehler steht in den Einstellungen');

// Anderer Server: Merkliste und gemerktes Zertifikat gelten nicht mehr.
$alle = Post::alle(); $alle[0]['abdruck'] = str_repeat('ab', 32); Speicher::setzen('post', json_encode($alle));
Post::speichern(['id' => $id, 'passwort' => '', 'host' => '127.0.0.2', 'sicher' => 'tls'] + $kim, $k);
check(Post::eins($id)['erst'] === true && Post::eins($id)['abdruck'] === '' && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM post_gesehen')->fetchColumn() === 0, 'neuer Server beginnt neu');
// Zertifikat: nur ein beim Prüfen gesehener Abdruck lässt sich bestätigen.
Post::speichern(['id' => $id, 'passwort' => '', 'host' => '127.0.0.2', 'sicher' => 'tls', 'vertrauen' => '1'] + $kim, $k);
check(Post::eins($id)['abdruck'] === '', 'ohne gesehenen Abdruck nichts zu bestätigen');
$alle = Post::alle(); $alle[0]['gesehen'] = str_repeat('cd', 32); Speicher::setzen('post', json_encode($alle));
check(str_contains(PostAnsicht::fold($id), 'CD:CD:CD') && str_contains(PostAnsicht::fold($id), 'name="vertrauen"'), 'Abdruck wird zum Vergleichen angezeigt');
Post::speichern(['id' => $id, 'passwort' => '', 'host' => '127.0.0.2', 'sicher' => 'tls', 'vertrauen' => '1'] + $kim, $k);
check(Post::eins($id)['abdruck'] === str_repeat('cd', 32) && Post::eins($id)['gesehen'] === '', 'bestätigter Abdruck gemerkt');

// Ohne Passwort abrufen: Haken löscht das gespeicherte Passwort.
Post::speichern(['id' => $id, 'passwort' => '', 'host' => '127.0.0.2', 'sicher' => 'tls', 'ohne_passwort' => '1'] + $kim, $k);
check(Post::eins($id)['passwort'] === '', 'Haken „Ohne Passwort abrufen“ löscht das Passwort');

// ---- E-Mail-Postfach, Grenzen, Entfernen --------------------------------------------------------------------------
$mail = ['art' => 'email', 'name' => '', 'protokoll' => 'imap', 'host' => 'imap.example.org', 'port' => '993', 'sicher' => 'tls', 'nutzer' => 'eingang@example.org', 'passwort' => 'x', 'ordner' => ''];
$id2 = Post::speichern($mail, $k);
check(Post::eins($id2)['name'] === 'E-Mail' && Post::eins($id2)['ordner'] === 'INBOX' && Post::eins($id2)['an'] === false, 'E-Mail-Postfach mit Vorgaben');
check(Post::eins(Post::speichern(['alles' => '1'] + $mail, $k))['erst'] === false, '„auch vorhandene Nachrichten“ überspringt das Merken');
Post::speichern($mail, $k); Post::speichern($mail, $k);
check(str_contains(wirft(fn() => Post::speichern($mail, $k), 'sechstes Postfach'), 'Höchstens'), 'höchstens fünf Postfächer');
check(!str_contains(PostAnsicht::fold(''), 'hinzufügen</a>'), 'bei fünf Postfächern kein Hinzufügen');
foreach (Post::alle() as $q) Post::entfernen($q['id']);
check(Post::alle() === [] && !is_file(Post::marke()), 'ohne Postfach keine Marke (Dienst ruht)');
check(count(Dokumente::liste('offen')) === 14, 'übernommene Dokumente bleiben');

echo "dokumente: Postfächer ok\n";
