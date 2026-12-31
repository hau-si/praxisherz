<?php
declare(strict_types=1);
// Freischaltung: Anfrage, E-Mails (tests/smtp-nachbau.php), Verwaltung, Code, Abruf, Bestätigung, Fristen, Bremsen. Nur erfundene Angaben. Gemeinsames in hilfe.php.
//   php lizenzserver/tests/freischaltung.php
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/hilfe.php';
require_once __DIR__ . '/../forum/src/Daten.php';

$z1 = str_repeat('1a', 32); $s1 = str_repeat('a', 32);
$z2 = str_repeat('2b', 32); $s2 = str_repeat('b', 32);
$gut = ['praxis' => 'Praxis Dr. Beispiel', 'anschrift' => 'Musterweg 1, 12345 Musterstadt', 'name' => 'Dr. Erika Beispiel', 'aufgabe' => 'Praxisinhaberin', 'email' => 'praxis@example.org', 'internet' => 'example.org', 'gehoert' => true, 'melden' => true];
/** @return array{0:int,1:?array,2:string} Code, gelesene Antwort, Fehlertext */
$frei = static function (string $art, string $z, string $s, array $mehr = []) use ($db): array {
    $nonce = bin2hex(random_bytes(16));
    if ($art === 'anfrage') $mehr += ['kennung' => bin2hex(random_bytes(8))];
    [$code, $text] = anfrage('/v1/freischaltung', ['Content-Type: application/json', 'X-Praxisherz-Server: ' . $s, 'X-Praxisherz-Freischaltung: ' . $z], json_encode(['art' => $art, 'nonce' => $nonce] + $mehr));
    $a = (array)json_decode($text, true);
    $x = $code === 200 ? lesen($a) : null;
    if ($code === 200) pruefe($x !== null && $x['nonce'] === $nonce && $x['server'] === $s && $x['format'] === 'praxisherz-freischaltung-1' && $x['zweck'] === 'freischaltung' && abs(time() - $x['zeit']) < 5
        && array_keys($x) === ['format', 'zweck', 'server', 'nonce', 'zeit', 'stand', 'neu', 'angaben', 'neu_angaben', 'code_bis', 'faellig', 'frist_bis', 'darf'], "Antwort auf $art unterschrieben und ohne Angaben");
    return [$code, $x, (string)($a['fehler'] ?? '')];
};
$bremseLos = static fn() => $db->exec('DELETE FROM bremse');
$merkmal = static function (int $nr) use ($db): array { return ['id' => (string)$nr, 'merkmal' => Freischaltungen::merkmal($db->query('SELECT * FROM freischaltungen WHERE nr=' . $nr)->fetchAll()[0])]; };
$wert = static fn(string $was, int $nr): mixed => $db->query("SELECT $was FROM freischaltungen WHERE nr=$nr")->fetchAll(\PDO::FETCH_COLUMN)[0] ?? null;
$code = static fn(): string => preg_match('/\n([A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4})\r?\n/', end($GLOBALS['alle'])['text'] ?? '', $m) ? $m[1] : '';
$falsch = 'Der Code stimmt nicht oder gilt nicht mehr. Nach 5 falschen Versuchen brauchen Sie einen neuen Code.';
$datei = (string)file_get_contents($repo . '/core/client/starter/testdaten/zuordnung-demo.json');
(new Zuordnung($d . '/daten/lizenzen.sqlite', $geheim))->hochladen($datei, '');

// Form: nie 403 oder 404, daran erkennt die Basis einen älteren Lizenzserver
pruefe($frei('stand', $z1, $s1)[1]['stand'] === 'keine' && $frei('stand', $z1, $s1)[1]['darf'] === false, 'noch nichts angefragt');
pruefe($frei('stand', 'kurz', $s1)[0] === 400 && $frei('stand', $z1, 'kurz')[0] === 400 && $frei('anderes', $z1, $s1)[0] === 400 && anfrage('/v1/freischaltung')[0] === 400
    && $frei('anfrage', $z1, $s1, ['angaben' => $gut, 'kennung' => 'x'])[0] === 400 && $frei('anfrage', $z1, $s1, ['angaben' => $gut, 'x' => str_repeat('x', 9000)])[0] === 400, 'ungültige Form ist 400');
foreach (['praxis', 'anschrift', 'name', 'aufgabe', 'email'] as $f) pruefe($frei('anfrage', $z1, $s1, ['angaben' => [$f => ' '] + $gut])[0] === 422, "$f fehlt");
foreach (["\r\nBcc: x@example.org", "\u{202e}", "\u{200b}", "\0", "\u{2028}"] as $x) foreach (array_keys(Freischaltungen::FELDER) as $f)
    try { Freischaltungen::pruefen([$f => $gut[$f] . $x . 'a'] + $gut); pruefe(false, "Steuerzeichen in $f: " . json_encode($x)); } catch (Fehler $e) { pruefe($e->getCode() === 422 && !str_contains($e->getMessage(), 'Bcc'), 'Steuerzeichen abgelehnt'); }
foreach (Freischaltungen::FELDER as $f => [, $max]) try { Freischaltungen::pruefen([$f => str_repeat('a', $max + 1)] + $gut); pruefe(false, "$f zu lang"); } catch (Fehler) {}
foreach (['gehoert' => false, 'melden' => 'ja', 'email' => 'a@example.org, b@example.org', 'internet' => 'javascript:alert(1)', 'name' => ['x']] as $f => $w) try { Freischaltungen::pruefen([$f => $w] + $gut); pruefe(false, "$f falsch"); } catch (Fehler) {}
foreach (['praxis', 'anschrift', 'name', 'aufgabe'] as $f) foreach (['Muster. Anfrage ansehen: https://example.org/verwaltung', 'WWW.example.org'] as $w) try { Freischaltungen::pruefen([$f => $w] + $gut); pruefe(false, "Link in $f"); } catch (Fehler $e) { pruefe(str_contains($e->getMessage(), 'keine Internetadresse'), 'Link abgelehnt'); }
foreach (['http://nutzer@example.org', 'https://example.org/"onclick=', 'ftp://example.org', 'example'] as $w) try { Freischaltungen::pruefen(['internet' => $w] + $gut); pruefe(false, "Internetseite $w"); } catch (Fehler) {}
pruefe(Freischaltungen::pruefen(['internet' => ''] + $gut)['internet'] === '' && Freischaltungen::pruefen($gut)['internet'] === 'https://example.org' && Freischaltungen::pruefen(['praxis' => "Praxis\u{a0} Dr.  Öz "] + $gut)['praxis'] === 'Praxis Dr. Öz', 'gute Angaben');
pruefe((int)$db->query('SELECT COUNT(*) FROM freischaltungen')->fetchColumn() === 0, 'nichts davon gespeichert');

// Anfragen, solange E-Mails noch nicht eingerichtet sind: Die Anfrage bleibt, die Meldung kommt später
$bremseLos();
$boese = '<b>Praxis</b> & Co';
[$c, $x] = $frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => $boese] + $gut]);
pruefe($c === 200 && $x['stand'] === 'offen' && $x['darf'] === false && $x['neu'] === '' && post() === [], 'Anfrage angenommen');
pruefe(!in_array($z1, $db->query('SELECT * FROM freischaltungen')->fetchAll()[0], true), 'Zugangswert nur als Prüfwert gespeichert');

// Verwaltung: ohne Anmeldung nichts, dann E-Mail einrichten
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-ja'] + $merkmal(1)), 'Bitte anmelden') && !str_contains($seite, 'example.org') && $wert('stand', 1) === 'offen', 'ohne Anmeldung nichts');
aktion('/freischaltungen', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'Freischaltungen <span class="marke gelb">1 offen</span>') && str_contains($seite, '&lt;b&gt;Praxis&lt;/b&gt; &amp; Co') && !str_contains($seite, '<b>Praxis') && str_contains($seite, 'href="https://example.org" target="_blank" rel="noopener noreferrer"')
    && str_contains($seite, 'E-Mails sind noch nicht eingerichtet') && str_contains($seite, 'fehlt noch die Zwei-Faktor-Anmeldung'), 'Reiter zeigt die Anfrage maskiert');
pruefe(strpos($seite, 'value="frei-merken">Merken') < strpos($seite, 'value="frei-ja">Freischalten'), 'die Eingabetaste merkt nur');
pruefe(anfrage('/verwaltung/freischaltungen', [], ['aktion' => 'frei-loeschen', 'id' => '1', 'csrf' => str_repeat('0', 32)])[0] === 200 && $wert('stand', 1) === 'offen', 'ohne CSRF-Marke nichts');
$postfach = ['aktion' => 'post-speichern', 'passwort' => PASSWORT, 'herausgeber' => 'herausgeber@example.org', 'absender' => 'freischaltung@example.org', 'antwort' => 'frage@example.org', 'weg' => 'smtp', 'host' => 'smtp.example.org', 'port' => '465', 'nutzer' => 'freischaltung', 'postfach_passwort' => 'geheim-42'];
foreach (['passwort' => 'falsch', 'herausgeber' => "a@example.org\nBcc: b", 'host' => '127.0.0.1/x', 'port' => '25', 'postfach_passwort' => '', 'weg' => 'x'] as $f => $w) { aktion('/einstellungen', [$f => $w] + $postfach); pruefe(str_contains($seite, 'class="fehler"') && !isset((require $d . '/daten/config.php')['post']), "E-Mail-Einstellung $f"); }
$bremseLos();
aktion('/einstellungen', $postfach);
pruefe(str_contains($seite, 'Gespeichert.') && !str_contains($seite, 'geheim-42') && str_contains($seite, 'gespeichert, leer = unverändert'), 'E-Mail eingerichtet, Passwort nie angezeigt');
aktion('/einstellungen', ['postfach_passwort' => '', 'host' => 'anders.example.org'] + $postfach);
pruefe(str_contains($seite, 'Bitte auch das Passwort des Postfachs'), 'gespeichertes Passwort geht nie an einen anderen Server');
aktion('/einstellungen', ['postfach_passwort' => ''] + $postfach);
pruefe(str_contains($seite, 'Gespeichert.') && (require $d . '/daten/config.php')['post']['passwort'] === 'geheim-42', 'leeres Feld lässt das Passwort stehen');
aktion('/einstellungen', ['aktion' => 'post-test']);
pruefe(str_contains($seite, 'Die Test-E-Mail ist unterwegs') && count($alle = post()) === 1 && $alle[0]['an'] === ['RCPT TO:<herausgeber@example.org>'] && $alle[0]['von'] !== '' && !str_contains($alle[0]['kopf'], 'Reply-To'), 'Test-E-Mail');

// Der nächste Aufruf irgendeiner Praxis holt die Meldung nach, genau einmal
$frei('stand', $z2, $s2);
$frei('stand', $z2, $s2);
$alle = post(); $m = $alle[1] ?? ['text' => '', 'kopf' => '', 'an' => []];
pruefe(count($alle) === 2 && $m['an'] === ['RCPT TO:<herausgeber@example.org>'] && str_contains($m['kopf'], 'Subject: =?UTF-8?B?' . base64_encode('Praxisherz: neue Anfrage (Nr. 1)') . '?=') && str_contains($m['text'], "Praxis: $boese\r\n")
    && str_contains($m['text'], "https://lizenz.example.org/verwaltung/freischaltungen\r\n") && strpos($m['text'], '/verwaltung/freischaltungen') < strpos($m['text'], 'Praxis: ') && str_contains($m['text'], 'Der Link schaltet nichts frei.') && !str_contains($m['text'], 'praxis@example.org'), 'Meldung an den Herausgeber');

// Dieselbe Praxis fragt noch einmal an: überschrieben, keine zweite E-Mail, Haken weg, gleiche Antwort
aktion('/freischaltungen', ['aktion' => 'frei-merken', 'impressum' => '1', 'gesellschafter' => '1', 'notiz' => 'angerufen <i>'] + $merkmal(1));
pruefe(str_contains($seite, 'Gemerkt.') && str_contains($seite, 'name="impressum" value="1" checked') && str_contains($seite, 'angerufen &lt;i&gt;'), 'Haken und Notiz');
$altesMerkmal = $merkmal(1);
pruefe($frei('anfrage', $z1, $s1, ['angaben' => $gut])[1]['stand'] === 'offen' && count(post()) === 2 && (int)$db->query('SELECT COUNT(*) FROM freischaltungen')->fetchColumn() === 1 && $wert('impressum', 1) === 0 && $wert('notiz', 1) === 'angerufen <i>', 'doppelte Anfrage');
// Haken und Ablehnen gelten nur für Angaben, die gerade zu sehen waren; die Notiz bleibt
aktion('/freischaltungen', ['aktion' => 'frei-merken', 'impressum' => '1', 'gesellschafter' => '1', 'notiz' => 'neue Notiz'] + $altesMerkmal);
pruefe(str_contains($seite, 'Die Haken sind deshalb nicht gemerkt') && $wert('impressum', 1) === 0 && $wert('gesellschafter', 1) === 0 && $wert('notiz', 1) === 'neue Notiz', 'Haken nie auf ungesehene Angaben');
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-nein', 'grund' => 'x'] + $altesMerkmal), 'gerade geändert') && $wert('stand', 1) === 'offen' && count(post()) === 2, 'nur Gesehenes ablehnen');
// Eine andere Praxis mit derselben E-Mail bekommt dieselbe Antwort; nur der Herausgeber sieht es
[$c, $x] = $frei('anfrage', $z2, $s2, ['angaben' => $gut]);
pruefe($c === 200 && $x['stand'] === 'offen' && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Gleiche E-Mail oder gleicher Praxisname wie Nr. 1.') && count(post()) === 3, 'keine Auskunft über andere');

// Freischalten nur mit zweitem Faktor und nur, was gerade zu sehen war
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-ja'] + $merkmal(1)), 'nur mit eingeschalteter Zwei-Faktor-Anmeldung') && $wert('stand', 1) === 'offen', 'ohne zweiten Faktor nicht');
$totp = Totp::geheim();
(new Einrichtung($d . '/daten'))->setzen(require $d . '/daten/config.php', ['totp' => $totp]);
sleep(3);       // der Lizenzserver liest config.php aus dem Zwischenspeicher von PHP
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-ja'] + $altesMerkmal), 'gerade geändert') && $wert('stand', 1) === 'offen', 'geänderte Angaben erst ansehen');
touch($d . '/post.json.nein');
aktion('/freischaltungen', ['aktion' => 'frei-ja', 'notiz' => 'Notiz bleibt'] + $merkmal(1));
pruefe(str_contains($seite, 'Die E-Mail ging nicht heraus') && $wert('stand', 1) === 'offen' && $wert('code', 1) === '' && $wert('notiz', 1) === 'Notiz bleibt', 'E-Mail scheitert: bleibt offen');
unlink($d . '/post.json.nein');
aktion('/freischaltungen', ['aktion' => 'frei-ja', 'impressum' => '1'] + $merkmal(1));
$alle = post(); $c1 = $code();
pruefe(str_contains($seite, 'Freigeschaltet. Der Code ist unterwegs') && $c1 !== '' && !str_contains($seite, $c1) && end($alle)['an'] === ['RCPT TO:<praxis@example.org>'] && str_contains(end($alle)['kopf'], 'Reply-To: frage@example.org')
    && !str_contains(end($alle)['kopf'] . end($alle)['text'], 'herausgeber@') && str_contains(end($alle)['text'], date('d.m.Y', time() + 14 * 86400)) && str_contains($seite, 'Code noch nicht benutzt'), 'Code an die Praxis');
$x = $frei('stand', $z1, $s1)[1];
pruefe($x['stand'] === 'code' && $x['code_bis'] > time() + 13 * 86400 && !$x['darf'] && $frei('anfrage', $z1, $s1, ['angaben' => $gut])[0] === 409, 'Stand „code“, keine zweite Anfrage');
pruefe(holen('/v1/zuordnung', $s1, $z1) === [403, ['fehler' => 'Die Freischaltung ist nicht aktiv.']], 'vor dem Code keine Datei');

// Code: überall dieselbe Meldung
foreach (['falsch' => [$z1, $s1, 'AAAA-AAAA-AAAA'], 'fremder Zugang' => [$z2, $s2, $c1], 'fremder Server' => [$z1, $s2, $c1], 'kein Code' => [$z1, $s1, 'abc'], 'unbekannt' => [str_repeat('9', 64), $s1, $c1]] as $was => [$z, $s, $k]) pruefe($frei('code', $z, $s, ['code' => $k]) === [422, null, $falsch], "Code: $was");
pruefe($wert('versuche', 1) === 1 && $frei('stand', $z1, $s1)[1]['code_bis'] > time(), 'nur echte Versuche mit dem richtigen Zugang zählen');
for ($i = 0; $i < 4; $i++) $frei('code', $z1, $s1, ['code' => 'AAAAAAAAAAAA']);
pruefe($frei('code', $z1, $s1, ['code' => $c1]) === [422, null, $falsch] && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Code gesperrt') && $frei('stand', $z1, $s1)[1]['code_bis'] === 0, 'nach fünf falschen gilt auch der richtige nicht mehr');
pruefe($frei('code', $z1, $s1, ['code' => $c1])[0] === 429, 'Bremse je Anschluss für Codes');
$bremseLos();
aktion('/freischaltungen', ['aktion' => 'frei-code'] + $merkmal(1));
$alle = post(); $c2 = $code();
pruefe(str_contains($seite, 'Der alte gilt nicht mehr') && $c2 !== $c1 && $frei('code', $z1, $s1, ['code' => $c1])[0] === 422, 'neuer Code, alter ungültig');
$db->exec('UPDATE freischaltungen SET code_bis=' . (time() - 1) . ' WHERE nr=1');
pruefe($frei('code', $z1, $s1, ['code' => $c2]) === [422, null, $falsch] && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Code abgelaufen'), 'abgelaufen');
$db->exec('UPDATE freischaltungen SET code_bis=' . (time() + 99) . ' WHERE nr=1');
$x = $frei('code', $z1, $s1, ['code' => ' ' . strtolower(str_replace('-', ' – ', $c2))])[1];
pruefe($x['stand'] === 'aktiv' && $x['darf'] === true && $x['faellig'] > time() + 1094 * 86400 && $x['frist_bis'] === $x['faellig'] + 60 * 86400 && $x['code_bis'] === 0 && $wert('code', 1) === '', 'Code eingelöst, Schreibweise egal');
pruefe($frei('code', $z1, $s1, ['code' => $c2])[0] === 422 && $frei('stand', $z1, $s1)[1]['stand'] === 'aktiv', 'nur einmal');

$db->exec("DELETE FROM bremse");
// Dateien ohne Lizenz, alles andere bleibt zu
[$c, $a] = holen('/v1/zuordnung', $s1, $z1);
pruefe($c === 200 && base64_decode(lesen($a)['inhalt']) === $datei && lesen(holen('/v1/zuordnung/stand', $s1, $z1)[1])['nummer'] === 1, 'Zuordnung mit Freischaltung');
pruefe(holen('/v1/pruefen', $s1, $z1)[0] === 400, 'ohne Lizenz bleibt /v1/pruefen zu');

// Zugang::fuer als Tafel
$F = new Freischaltungen($d . '/daten/lizenzen.sqlite', $config['salz']);
$key = $lizenzen->ausstellen('Praxis Probe', 'voll', 0); $lid = (int)$lizenzen->liste()[0]['id'];
$wer = static fn(string $k, string $s, string $z): ?string => Zugang::fuer($F, $lizenzen, $k, $s, $z);
pruefe($wer('', $s1, '') === null && $wer('', $s1, $z1) === 'F1' && $wer('', $s2, $z1) === null && $wer('', $s2, $z2) === null && $wer($key, $s1, '') === 'L' . $lid && $wer($key, $s1, $z1) === 'F1' && $wer($key, $s2, '') === null, 'Zugang: keine, frei, Lizenz, beides');

// Einsprung ins Forum: nur aktive Freischaltung, nur mit eingeschaltetem Forum, hier liegt nur der Prüfwert der Marke
$mh = hash('sha256', 'marke-aus-praxisherz'); $nu = str_repeat('c', 64);
pruefe($frei('forum', $z1, $s1, ['marke' => 'zu-kurz', 'nutzer' => $nu])[0] === 400 && $frei('forum', $z1, $s1, ['marke' => $mh])[0] === 400, 'Einsprung: Marke und Nutzer geprüft');
pruefe($frei('forum', $z1, $s1, ['marke' => $mh, 'nutzer' => $nu]) === [409, null, 'Das Forum ist gerade geschlossen.'], 'Einsprung: Forum aus');
$vorher = require $d . '/daten/config.php';
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export(array_replace($vorher, ['forum' => ['an' => true, 'adresse' => 'https://praxisherz.example.org/forum']]), true) . ";\n");
sleep(3);      // der eingebaute Server hält config.php bis zu 2 Sekunden im opcache
pruefe($frei('forum', $z2, $s2, ['marke' => $mh, 'nutzer' => $nu]) === [409, null, 'Ihre Praxis ist nicht freigeschaltet.'] && $frei('forum', $z1, $s2, ['marke' => $mh, 'nutzer' => $nu])[0] === 409, 'Einsprung: nur mit aktiver Freischaltung dieses Servers');
[$c, $x] = $frei('forum', $z1, $s1, ['marke' => $mh, 'nutzer' => $nu]);
$fd = new \Praxisherz\Forum\Daten($d . '/daten/forum.sqlite', (string)$config['salz']);
pruefe($c === 200 && $x['darf'] && $fd->zahl('SELECT COUNT(*) FROM eintritte WHERE praxis=1 AND bis>?', time()) === 1 && !str_contains((string)json_encode($fd->alle('SELECT * FROM eintritte')), $mh) && !str_contains((string)json_encode($fd->alle('SELECT * FROM eintritte')), $nu), 'Einsprung: Marke für Freischaltung 1 angelegt, nur als Prüfwert');
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export($vorher, true) . ";\n");
sleep(3);
unset($fd);

$lizenzen->sperren($lid, true);
pruefe($wer($key, $s1, '') === null && $wer($key, $s1, $z1) === 'F1', 'Zugang: gesperrte Lizenz, Freischaltung zählt');
pruefe(holen('/v1/zuordnung', $s1, '', $key) === [403, ['fehler' => 'Lizenz nicht gültig (gesperrt).']], 'Meldung zur Lizenz wie bisher');
$lizenzen->sperren($lid, false);

// Bestätigung: Die Frist beginnt erst, wenn der Lizenzserver sie bemerkt; zwei Erinnerungen, jede einmal; dann ruht sie
$n = count(post());
$tag = 86400;
$db->exec('UPDATE freischaltungen SET bestaetigt=' . (time() - 1200 * $tag) . ' WHERE nr=1');
$x = $frei('stand', $z2, $s2)[1];
$frei('stand', $z2, $s2);
$alle = post(); $x = $frei('stand', $z1, $s1)[1];
pruefe(count($alle) === $n + 1 && str_contains(end($alle)['text'], 'alle 3 Jahre bitten wir Sie') && str_contains(end($alle)['text'], date('d.m.Y', time() + 60 * $tag)) && $x['darf'] && $x['faellig'] < time() && abs($x['frist_bis'] - time() - 60 * $tag) < 20, 'erste Erinnerung, Frist ab jetzt');
$db->exec('UPDATE freischaltungen SET frist_ab=' . (time() - 47 * $tag) . ' WHERE nr=1');
$frei('stand', $z1, $s1); $frei('stand', $z1, $s1);
pruefe(count(post()) === $n + 2 && $wert('erinnert', 1) === 2 && $wer('', $s1, $z1) === 'F1' && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Bestätigung fällig'), 'zweite Erinnerung');
$db->exec('UPDATE freischaltungen SET frist_ab=' . (time() - 61 * $tag) . ' WHERE nr=1');
$x = $frei('stand', $z1, $s1)[1];
pruefe($x['stand'] === 'aktiv' && !$x['darf'] && $wer('', $s1, $z1) === null && $wer($key, $s1, $z1) === 'L' . $lid && holen('/v1/zuordnung', $s1, $z1)[0] === 403 && str_contains(anfrage('/verwaltung/freischaltungen')[1], '>ruht<'), 'ruht: keine neuen Fassungen, Lizenz zählt weiter');
$x = $frei('bestaetigen', $z1, $s1)[1];
pruefe($x['darf'] && $x['faellig'] > time() + 1094 * $tag && $wer('', $s1, $z1) === 'F1' && $wert('erinnert', 1) === 0 && $frei('bestaetigen', $z2, $s2)[0] === 422, 'bestätigt mit einem Klick');

// Abstand der Bestätigungen: einstellbar, auch „nie“, gilt sofort für alle
$bremseLos();
$einst = static fn(string $j): string => aktion('/freischaltungen', ['aktion' => 'frei-abstand', 'abstand' => $j]);
pruefe(str_contains(anfrage('/verwaltung/freischaltungen')[1], '<option value="3" selected>alle 3 Jahre</option>'), 'Vorgabe drei Jahre');
foreach (['4', '-1', '', 'x'] as $j) pruefe(str_contains($einst($j), 'aus der Liste') && $F->abstand() === 3, "Abstand „{$j}“ abgelehnt");
$db->exec('UPDATE freischaltungen SET erinnert=2, bestaetigt=' . (time() - 1200 * $tag) . ', frist_ab=' . (time() - 61 * $tag) . ' WHERE nr=1');
pruefe($wer('', $s1, $z1) === null && $F->aktiv(1)['ruht'], 'ruht vor der Umstellung');
$n = count(post()); $einst('0');
$x = $frei('stand', $z1, $s1)[1];
pruefe(str_contains($seite, 'gelten unbegrenzt') && str_contains($seite, 'keine erneute Bestätigung nötig') && $x['darf'] && $x['faellig'] === Freischaltungen::NIE && $x['frist_bis'] === Freischaltungen::NIE && $wer('', $s1, $z1) === 'F1'
    && !$F->aktiv(1)['ruht'] && $wert('frist_ab', 1) === 0 && $wert('erinnert', 1) === 0 && count(post()) === $n, 'nie: ruhende sofort wieder frei, keine Erinnerung');
$einst('5');
pruefe($frei('stand', $z1, $s1)[1]['faellig'] === $wert('bestaetigt', 1) + 1825 * $tag && $wert('frist_ab', 1) === 0, 'fünf Jahre');
$einst('1');
$x = $frei('stand', $z1, $s1)[1]; $alle = post();
pruefe($x['darf'] && $x['faellig'] < time() && abs($x['frist_bis'] - time() - 60 * $tag) < 20 && $wer('', $s1, $z1) === 'F1' && str_contains(end($alle)['text'], 'einmal im Jahr bitten wir Sie'), 'kürzer: volle Frist ab jetzt, nie sofort gesperrt');
$einst('3'); $frei('bestaetigen', $z1, $s1);

// Neue Angaben einer aktiven Praxis: Der alte Zugang läuft weiter, die Nummer bleibt (Forum)
$bremseLos();
$x = $frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => 'Praxis Neu'] + $gut])[1];
$nr = (int)$db->query("SELECT nr FROM freischaltungen WHERE praxis='Praxis Neu'")->fetchColumn();
pruefe($x['stand'] === 'aktiv' && $x['neu'] === 'offen' && $x['darf'] && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'schon als Nr. 1 freigeschaltet'), 'Änderung neben aktiver Freischaltung');
$db->exec("UPDATE freischaltungen SET notiz='von früher' WHERE nr=1");
aktion('/freischaltungen', ['aktion' => 'frei-ja'] + $merkmal($nr));
$alle = post();
pruefe($frei('stand', $z1, $s1)[1]['neu'] === 'code' && $frei('code', $z1, $s1, ['code' => $code()])[1]['neu'] === '' && $wert('praxis', 1) === 'Praxis Neu' && $wert('stand', $nr) === null && $wert('notiz', 1) === 'von früher', 'neue Angaben übernommen');
pruefe($F->aktive() === [$F->aktiv(1)] && array_keys($F->aktiv(1)) === ['nr', 'praxis', 'email', 'seit', 'ruht'] && $F->aktiv(1)['ruht'] === false && $F->aktiv(2) === null, 'Lesestelle fürs Forum');

// Ablehnen: Begründung nur in der E-Mail
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-nein', 'grund' => ' '] + $merkmal(2)), 'kurze Begründung') && $wert('stand', 2) === 'offen', 'nur mit Begründung');
aktion('/freischaltungen', ['aktion' => 'frei-nein', 'grund' => "Bitte die Gesellschafter\nangeben."] + $merkmal(2));
$alle = post();
pruefe(str_contains(end($alle)['text'], 'Begründung: Bitte die Gesellschafter angeben.') && $frei('stand', $z2, $s2)[1]['stand'] === 'abgelehnt' && !str_contains((string)json_encode($db->query('SELECT * FROM freischaltungen')->fetchAll()), 'Gesellschafter angeben'), 'abgelehnt');
pruefe($frei('anfrage', $z2, $s2, ['angaben' => $gut])[1]['stand'] === 'offen', 'neu anfragen nach Ablehnung');

// Beenden wirkt sofort, auch wenn die E-Mail scheitert, und nimmt einen laufenden Code mit; eine Lizenz desselben Servers wird genannt
$frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => 'Praxis Noch Neuer'] + $gut]);
$nr = (int)$db->query("SELECT nr FROM freischaltungen WHERE praxis='Praxis Noch Neuer'")->fetchColumn();
aktion('/freischaltungen', ['aktion' => 'frei-ja'] + $merkmal($nr));
$alle = post(); $c3 = $code();
pruefe(str_contains($seite, 'Sperren Sie dann auch die Lizenz'), 'Hinweis auf die Lizenz');
touch($d . '/post.json.nein');
aktion('/freischaltungen', ['aktion' => 'frei-ende'] + $merkmal(1));
unlink($d . '/post.json.nein');
pruefe(str_contains($seite, 'Beendet. Die E-Mail an die Praxis ging aber nicht heraus') && $wer('', $s1, $z1) === null && $frei('stand', $z1, $s1)[1]['stand'] === 'beendet' && $frei('code', $z1, $s1, ['code' => $c3])[0] === 422, 'beendet');
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-ende'] + $merkmal(1)), 'läuft nicht mehr'), 'zweimal beenden');

// Löschen auf Wunsch: durch die Praxis und durch den Herausgeber
pruefe($frei('loeschen', $z1, $s1)[1]['stand'] === 'keine' && $wert('stand', 1) === null && $wert('stand', $nr) === null, 'von der Praxis gelöscht');
$nr = (int)$db->query("SELECT nr FROM freischaltungen WHERE stand='offen'")->fetchColumn();
$n = count(post());
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-loeschen'] + $merkmal($nr)), 'Angaben gelöscht') && $wert('stand', $nr) === null && count(post()) === $n, 'vom Herausgeber gelöscht, ohne E-Mail');

// Löschfristen
$setz = $db->prepare("INSERT INTO freischaltungen (zugang, server, stand, praxis, anschrift, name, aufgabe, email, erklaerung, angefragt, geaendert, code_bis, bestaetigt, gemeldet) VALUES (?,'',?,'P','A','N','F','p@example.org',1,0,?,?,?,1)");
$db->exec('DELETE FROM freischaltungen');
foreach ([['offen', 179, 0], ['offen', 181, 0], ['code', 400, 29], ['code', 400, 31], ['abgelehnt', 89, 0], ['abgelehnt', 91, 0], ['beendet', 89, 0], ['beendet', 91, 0], ['aktiv', 900, 0]] as $i => [$s, $g, $b]) $setz->execute([$i, $s, time() - $g * $tag, $b ? time() - $b * $tag : 0, time()]);
$bremseLos(); holen('/v1/pruefen', $s2);      // irgendeine Anfrage genügt, auch ohne Freischaltung
pruefe(array_map(intval(...), $db->query('SELECT zugang FROM freischaltungen ORDER BY nr')->fetchAll(\PDO::FETCH_COLUMN)) === [0, 2, 4, 6, 8], 'Löschfristen');

// Ruht eine Freischaltung ein Jahr, endet sie, samt laufendem Code; danach gilt die Löschfrist
$db->exec('DELETE FROM freischaltungen');
$setz->execute(['r1', 'aktiv', time(), 0, time() - 1200 * $tag]); $setz->execute(['r2', 'aktiv', time(), 0, time() - 1200 * $tag]); $setz->execute(['r2', 'code', time(), time() + $tag, 0]);
$db->exec("UPDATE freischaltungen SET frist_ab=" . (time() - 424 * $tag) . " WHERE zugang='r1'"); $db->exec("UPDATE freischaltungen SET frist_ab=" . (time() - 426 * $tag) . " WHERE zugang='r2' AND stand='aktiv'");
pruefe($F->aktive()[0]['ruht'] === true && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Sonst endet sie am ' . date('d.m.Y', time() + $tag)), 'ruht: Lesestelle und Verwaltung sagen es');
pruefe($db->query('SELECT stand FROM freischaltungen ORDER BY nr')->fetchAll(\PDO::FETCH_COLUMN) === ['aktiv', 'beendet', 'beendet'], 'nach einem Jahr beendet');

// Eine abgelehnte Adresse hält die anderen Erinnerungen nicht auf
$db->exec('DELETE FROM freischaltungen');
foreach ([1, 2, 3] as $i) { $setz->execute(["e$i", 'aktiv', time(), 0, time() - 1200 * $tag]); $db->exec("UPDATE freischaltungen SET email='e$i@example.org', frist_ab=" . (time() - (10 - $i) * $tag) . " WHERE zugang='e$i'"); }
$an = [];
$schick = static function (array $x) use (&$an): void { $an[] = $x['email']; if ($x['email'] === 'e1@example.org') throw new Fehler('abgelehnt'); };
for ($i = 0; $i < 6; $i++) try { $F->erinnern($schick); } catch (Fehler) {}
$e1 = (int)$db->query("SELECT nr FROM freischaltungen WHERE zugang='e1'")->fetchColumn();
pruefe($an === ['e1@example.org', 'e2@example.org', 'e3@example.org'] && $wert('erinnert', $e1) === 0 && str_contains(anfrage('/verwaltung/freischaltungen')[1], 'Die Erinnerung ging nicht heraus'), 'Erinnerungen: ' . implode(' ', $an));
$db->exec('UPDATE freischaltungen SET post_ab=1 WHERE nr=' . $e1);
$F->erinnern(static fn() => null);
pruefe($wert('erinnert', $e1) === 1 && $wert('post_ab', $e1) === 0, 'morgen noch einmal');

// Sackgassen: abgelaufener oder gesperrter Code, neue Angaben, Code kam nie an
$db->exec('DELETE FROM freischaltungen'); $bremseLos();
$k = static fn(int $i): string => sprintf('%016x', $i);
$lies = static fn(): array => array_intersect_key($frei('stand', $GLOBALS['z1'], $GLOBALS['s1'])[1], array_flip(['stand', 'neu', 'angaben', 'neu_angaben']));
$frei('anfrage', $z1, $s1, ['angaben' => $gut, 'kennung' => $k(1)]);
$nr = (int)$db->query('SELECT nr FROM freischaltungen')->fetchColumn();
$ja = static function (int $nr) use ($F): string { $c = ''; $F->codeSchicken($nr, Freischaltungen::merkmal($F->eine($nr)), static function (array $x, string $code) use (&$c): void { $c = $code; }); return $c; };
$ja($nr); $db->exec("UPDATE freischaltungen SET impressum=1, gemeldet=1, code_bis=" . (time() - 1) . " WHERE nr=$nr");
pruefe($frei('anfrage', $z1, $s1, ['angaben' => $gut, 'kennung' => $k(2)])[1]['stand'] === 'offen' && $wert('impressum', $nr) === 1 && $wert('code', $nr) === '' && $lies() === ['stand' => 'offen', 'neu' => '', 'angaben' => $k(2), 'neu_angaben' => ''], 'abgelaufen: neu anfragen geht, Nummer bleibt');
$c4 = $ja($nr); $db->exec("UPDATE freischaltungen SET versuche=5 WHERE nr=$nr");
pruefe($frei('anfrage', $z1, $s1, ['angaben' => $gut])[1]['stand'] === 'offen', 'gesperrt: neu anfragen geht');
$c4 = $ja($nr);
pruefe($frei('anfrage', $z1, $s1, ['angaben' => $gut])[0] === 409 && $wert('stand', $nr) === 'code', 'gültiger Code, gleiche Angaben: Code bleibt');
pruefe($frei('anfrage', $z1, $s1, ['angaben' => ['email' => 'richtig@example.org'] + $gut, 'kennung' => $k(3)])[1]['stand'] === 'offen' && $wert('impressum', $nr) === 0 && $frei('code', $z1, $s1, ['code' => $c4])[0] === 422, 'vertippte E-Mail berichtigt: alter Code gilt nicht mehr, neu prüfen');
$bremseLos(); $ja($nr); $db->exec("UPDATE freischaltungen SET geaendert=geaendert-90000 WHERE nr=$nr");
pruefe($frei('anfrage', $z1, $s1, ['angaben' => ['email' => 'richtig@example.org'] + $gut, 'kennung' => $k(4)])[1]['stand'] === 'offen', 'nach einem Tag auch mit gleichen Angaben');
$frei('code', $z1, $s1, ['code' => $ja($nr)]);
$frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => 'Praxis Muster'] + $gut, 'kennung' => $k(5)]);
pruefe($lies() === ['stand' => 'aktiv', 'neu' => 'offen', 'angaben' => $k(4), 'neu_angaben' => $k(5)], 'welche Angaben gelten: ' . json_encode($lies()));
$neu = (int)$db->query('SELECT MAX(nr) FROM freischaltungen')->fetchColumn();
$frei('code', $z1, $s1, ['code' => $ja($neu)]);
pruefe($lies() === ['stand' => 'aktiv', 'neu' => '', 'angaben' => $k(5), 'neu_angaben' => ''], 'neue Angaben gelten');

// Beendet nach einer abgelehnten Änderung: „beendet“, nicht „abgelehnt“; eine laufende Anfrage geht vor
$bremseLos();
$frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => 'Praxis Drei'] + $gut]);
$neu = (int)$db->query('SELECT MAX(nr) FROM freischaltungen')->fetchColumn();
$F->ablehnen($neu, Freischaltungen::merkmal($F->eine($neu)), static fn() => null);
$db->exec("UPDATE freischaltungen SET geaendert=geaendert-9 WHERE nr=$neu");
$F->beenden($nr);
pruefe($lies()['stand'] === 'beendet' && $frei('anfrage', $z1, $s1, ['angaben' => $gut])[1]['stand'] === 'offen', 'letzter Wechsel zählt');

// Aktive löschen nimmt den laufenden Code derselben Praxis mit
$db->exec('DELETE FROM freischaltungen'); $bremseLos();
$frei('anfrage', $z1, $s1, ['angaben' => $gut]); $nr = (int)$db->query('SELECT nr FROM freischaltungen')->fetchColumn(); $frei('code', $z1, $s1, ['code' => $ja($nr)]);
$frei('anfrage', $z1, $s1, ['angaben' => ['praxis' => 'Praxis Muster'] + $gut]); $c5 = $ja($nr + 1); $frei('anfrage', $z2, $s2, ['angaben' => $gut]);
pruefe($wer('', $s1, $z1) === 'F' . $nr, 'aktiv');
aktion('/freischaltungen', ['aktion' => 'frei-loeschen'] + $merkmal($nr));
pruefe($wer('', $s1, $z1) === null && $frei('code', $z1, $s1, ['code' => $c5])[0] === 422 && $wer('', $s1, $z1) === null && (int)$db->query('SELECT COUNT(*) FROM freischaltungen')->fetchColumn() === 1, 'gelöscht: kein Code öffnet wieder');

// Mehrere offene auf einmal löschen: nur offene, ohne E-Mail
$db->exec('DELETE FROM freischaltungen');
foreach (['offen', 'offen', 'offen', 'code'] as $i => $s) $setz->execute(["m$i", $s, time(), $s === 'code' ? time() + $tag : 0, 0]);
$ids = array_map(intval(...), $db->query('SELECT nr FROM freischaltungen ORDER BY nr')->fetchAll(\PDO::FETCH_COLUMN)); $n = count(post());
pruefe(str_contains(aktion('/freischaltungen', ['aktion' => 'frei-mehrere']), 'zuerst Anfragen ankreuzen') && str_contains($seite, 'Mehrere Anfragen löschen'), 'nichts angekreuzt');
aktion('/freischaltungen', ['aktion' => 'frei-mehrere', 'nr[0]' => (string)$ids[0], 'nr[1]' => (string)$ids[1], 'nr[2]' => (string)$ids[3], 'nr[3]' => 'x']);
pruefe(str_contains($seite, '2 Anfragen gelöscht') && array_map(intval(...), $db->query('SELECT nr FROM freischaltungen ORDER BY nr')->fetchAll(\PDO::FETCH_COLUMN)) === [$ids[2], $ids[3]] && count(post()) === $n, 'zwei auf einmal gelöscht');

// Bremsen
$bremseLos();
$db->exec('DELETE FROM freischaltungen');
$codes = [];
for ($i = 0; $i < 6; $i++) $codes[] = $frei('anfrage', str_repeat((string)$i, 64), $s1, ['angaben' => $gut])[0];
pruefe($codes === [200, 200, 200, 200, 200, 429], 'fünf Anfragen am Tag je Anschluss: ' . implode(' ', $codes));
$bremseLos();
for ($i = 0; $i < 60; $i++) $lizenzen->merken('fra');
pruefe($frei('anfrage', str_repeat('7', 64), $s1, ['angaben' => $gut])[0] === 429 && $frei('anfrage', str_repeat('1', 64), $s1, ['angaben' => $gut])[0] === 200, '60 am Tag insgesamt, eine offene darf man berichtigen');
pruefe(Lizenzen::netz('2001:db8:1:2::1', 6) === Lizenzen::netz('2001:db8:1:3::1', 6) && Lizenzen::netz('2001:db8:1::1', 6) !== Lizenzen::netz('2001:db8:2::1', 6) && Lizenzen::netz('192.0.2.7', 6) === '192.0.2.7', 'IPv6 je /48');
$bremseLos();
$weit = substr(hash('sha256', $config['salz'] . '127.0.0.1'), 0, 16);
for ($i = 0; $i < 10; $i++) $lizenzen->merken('frn:' . $weit);
$voll = (int)$db->query("SELECT COUNT(*) FROM bremse WHERE wer='fra'")->fetchColumn();
pruefe($frei('anfrage', str_repeat('8', 64), $s1, ['angaben' => $gut])[0] === 429 && (int)$db->query("SELECT COUNT(*) FROM bremse WHERE wer='fra'")->fetchColumn() === $voll, 'zehn am Tag je großem Netz, ohne die Gesamtgrenze zu verbrauchen');
$bremseLos();
for ($i = 0; $i < 60; $i++) $c = $frei('stand', $z2, $s2)[0];
pruefe($c === 200 && $frei('stand', $z2, $s2)[0] === 429, '60 je Stunde und Anschluss');

// mail() als zweiter Weg
$bremseLos();
aktion('/einstellungen', ['weg' => 'mail'] + $postfach);
aktion('/einstellungen', ['aktion' => 'post-test']);
$roh = (string)@file_get_contents($d . '/mail.txt');
pruefe(str_contains($roh, 'To: herausgeber@example.org') && str_contains($roh, 'From: Praxisherz <freischaltung@example.org>') && !isset((require $d . '/daten/config.php')['post']['passwort']), 'Versand über den Webspace');

// Protokoll ohne Codes, Adressen, Namen; auch das Fehlerprotokoll
$prot = (string)json_encode($db->query('SELECT text FROM protokoll')->fetchAll(), JSON_UNESCAPED_UNICODE) . (string)file_get_contents($d . '/fehler.log');
pruefe(str_contains($prot, 'Freischaltung Nr. 1: Code eingelöst, aktiv.') && str_contains($prot, 'Zuordnungsdatei Nr. 1 an Freischaltung 1 ausgeliefert.'), 'Protokoll nennt Nummern');
foreach (['example.org', 'Beispiel', 'Musterweg', $c1, $c2, $c3, str_replace('-', '', $c2), $z1, 'geheim-42', 'Gesellschafter'] as $w) pruefe(!str_contains($prot, $w), "Protokoll ohne „{$w}“");

ende('Freischaltung');
