<?php
declare(strict_types=1);
// Forum über den echten Eingang (Startdatei in einem nachgebauten httpdocs, eingebauter PHP-Server), mit nachgebauten freigeschalteten Praxen und E-Mails in einer Datei.
//   php lizenzserver/tests/forum.php
namespace Praxisherz\Forum;

require __DIR__ . '/forum-hilfe.php';

// ---- Text und Patientendaten
$ja = ['Max Mustermann, geb. 03.04.1951', 'Mustermann, Max 3.4.51 kommt', 'geboren am 1.2.1960', 'Ruf an: 030 / 1234567', '0171-2345678', '+49 171 2345678', 'Vers. A123456789', 'Pat.-Nr. 4711', 'Patientennummer: 12345', 'Frau Beispiel wartet', 'Herrn Dr. Muster', 'erika@praxis.example.de',
    'Max Mustermann 1950-02-01', 'MUSTERMANN, Max 01.02.1950', 'Mustermann 01.02.1950', 'geb. am 1. Februar 1950', 'Vers. a123456789', 'Fr Mustermann ruft an', '+43 660 1234567', 'Tel. 030 1234567', 'Tel 030 1234567, 030 7654321', 'Patient 4711'];
$nein = ['Update 0.22.0-beta.432 seit 28.12.2026', 'Server 192.0.2.10 Port 8443', 'um 08:42 und 09:15', 'von 05/2026 bis 06/2026', 'am 2026-12-28 um 10:00', 'GOÄ 410 und 420', 'EBM 33042 33043 01747', 'name@example.org', 'Der Patient wird nicht aufgerufen', 'Fehler 0x80070032', 'Preis 0,50 200 300', 'Drucker seit ' . date('d.m.Y', time() - 86400 * 20) . ' Bon Drucker kaputt',
    'Abrechnung mit 03000 03040 03230 im Quartal', 'EBM 33042 33043', 'PZN 01234567 fehlt im Vorrat', 'Wir haben für Patienten 2026 viel vor', 'Do Fr Sa geschlossen', 'Fr Nachmittag', 'GOÄ Stand 01.01.2020', 'Neue Fassung 01.01.2020'];
foreach ($ja as $t) pruefe(Text::funde($t) !== [], 'Rückfrage bei: ' . $t);
foreach ($nein as $t) pruefe(Text::funde($t) === [], 'keine Rückfrage bei: ' . $t . ' (' . implode(', ', Text::funde($t)) . ')');
$h = Text::html("Hallo <script>x</script>\nzwei https://example.org/a_(b)?x=1&y=2).\n- a\n- javascript:alert(1)\n\n3. drei \"q\"\nhttps://bank.example.org@boese.example.org/ data:text/html,x");
pruefe(!str_contains($h, '<script') && substr_count($h, '<a ') === 1 && str_contains($h, '<a href="https://example.org/a_(b)?x=1&amp;y=2" target="_blank" rel="nofollow noopener noreferrer ugc">https://example.org/a_(b)?x=1&amp;y=2</a>).'), 'nur schlichter Text und geprüfte Links');
pruefe(str_contains($h, '<ul><li>a</li><li>javascript:alert(1)</li></ul>') && str_contains($h, '<ol start="3"><li>drei &quot;q&quot;</li></ol>'), 'Listen');
pruefe(Text::sauber("a\u{202E}b\u{200B}c\x07\r\nd\n\n\n\ne") === "abc\nd\n\ne" && Text::norm("Größe ÄÖ é u\u{308}") === 'groesse aeoe e ue' && Text::sauber("Ru\u{308}ckruf") === 'Rückruf', 'säubern und vereinfachen');

$w = new Webspace();
$d = $w->d;
$b = new Browser($w);

// ---- Ohne Anmeldung: immer dieselbe Seite
$leitung = $w->anmelden('leitung@probe.example.org', 'Carla Beispiel');
pruefe($leitung->hat('Hier gibt es noch kein Thema', 'Unsere Praxis', 'Bitte keine Patientendaten schreiben'), 'erste Anmeldung über die Adresse der Freischaltung');
$leitung->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Bondrucker druckt doppelt', 'text' => 'Geheimwort Zitronenfalter', 'folgen' => '1']);
$t1 = $d->zahl('SELECT MAX(id) FROM themen');
pruefe($t1 > 0 && $leitung->hat('Bondrucker druckt doppelt', 'Geheimwort Zitronenfalter', 'Gesendet.', 'Praxis Probe'), 'Thema anlegen');
$ohne = static fn(string $html): string => (string)preg_replace(['/value="[0-9a-f]{32}"/', '/action="[^"]*"/', '/href="[^"]*"/'], '', $html);
$b->holen('');
$muster = $ohne($b->html);
pruefe($b->code === 200 && $b->draussen(), 'Anmeldeseite');
foreach (["?t=$t1", '?t=99999', '?t=' . $t1 . '&p=1', '?b=hilfe', '?q=Zitronenfalter', '?s=neu', '?s=beitrag&id=1', '?s=melden&id=1', '?s=konto', '?s=team', '?s=regeln', '?s=meldungen', '?s=code', '?s=waehlen', '?s=feed', '?m=gesendetx', '?t[]=1&s[]=x&q[]=y', '?q=%FF%FE'] as $a) {
    $b->holen($a);
    pruefe($b->code === 200 && $ohne($b->html) === $muster, 'ohne Anmeldung gleich: ' . $a);
}
pruefe(!str_contains($b->kopf . $muster, 'Bondrucker') && !str_contains($muster, 'Praxis Probe'), 'kein Inhalt ohne Anmeldung');
foreach (["Content-Security-Policy: default-src 'none'", 'X-Robots-Tag: noindex', 'Cache-Control: no-store', 'Referrer-Policy: no-referrer', 'X-Frame-Options: DENY', 'Cross-Origin-Opener-Policy: same-origin'] as $k) pruefe(str_contains($b->kopf, $k), 'Kopfzeile ' . $k);
pruefe(!preg_match('/ style=|<style|onclick=|<script>/', $leitung->html), 'nichts inline');
foreach (['datenschutz' => 'Datenschutzhinweis', 'kontakt' => 'Kontakt und Meldungen'] as $s => $x) { $b->holen('?s=' . $s); pruefe($b->hat($x, 'Impressum') && !$b->hat('id="liste"'), 'offene Seite ' . $s); }
$b->holen('?d=forum.css&v=1');
pruefe($b->code === 200 && str_contains($b->kopf, 'text/css') && str_contains($b->kopf, 'immutable'), 'Stildatei');
$b->holen('?d=../src/Daten.php');
pruefe($b->draussen(), 'keine anderen Dateien');
$c = curl_init($w->adresse() . '/');
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_PROXY => '']);
curl_exec($c);
pruefe(curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 405, 'andere Methoden');
foreach (['empty', 'iframe', 'script'] as $z) { $leitung->holen("?t=$t1", null, ['Sec-Fetch-Dest: ' . $z]); pruefe($leitung->code === 403 && $leitung->html === '', 'Laden im Hintergrund abgelehnt: ' . $z); }
$leitung->holen("?t=$t1", null, ['Sec-Fetch-Dest: document']);
pruefe($leitung->code === 200 && $leitung->hat('Zitronenfalter'), 'normales Öffnen geht');

// WordPress daneben bleibt, wie es ist
pruefe(@file_get_contents('http://127.0.0.1:' . $w->port . '/', false, stream_context_create(['http' => ['proxy' => '']])) === 'WordPress' && str_contains((string)file_get_contents($w->ordner . '/httpdocs/.htaccess'), 'BEGIN WordPress'), 'WordPress unberührt');
pruefe(array_values(array_diff((array)scandir($w->ordner . '/httpdocs/forum'), ['.', '..'])) === ['.htaccess', 'index.php'], 'im Internet-Ordner nur zwei Dateien');

// ---- Anmelden: keine Auskunft über Adressen
$gleich = [];
foreach (['leitung@probe.example.org', 'niemand@example.org'] as $a) {
    $x = new Browser($w);
    $x->senden('', ['aktion' => 'code', 'email' => $a]);
    $gleich[] = [$x->code, str_replace($a, 'ADRESSE', $ohne($x->html))];
}
$post = $w->post();
pruefe($gleich[0] === $gleich[1] && str_contains($gleich[0][1], 'Hat die Adresse'), 'bekannte und unbekannte Adresse: gleiche Antwort');
pruefe(count($post) === 1 && $post[0]['an'] === 'leitung@probe.example.org' && preg_match('/^(\d{4}) (\d{4})$/m', $post[0]['text'], $m) === 1, 'Code nur an die bekannte Adresse');
$code = $m[1] . $m[2];
$roh = $w->roh();
pruefe(!str_contains($roh, $code) && !str_contains($roh, 'niemand@example.org'), 'Code und unbekannte Adresse stehen nirgends lesbar');
$x = new Browser($w);
$x->senden('', ['aktion' => 'code', 'email' => 'niemand@example.org']);
$x->senden('?s=code', ['aktion' => 'anmelden', 'code' => $code]);
pruefe($x->hat('Der Code stimmt nicht oder ist abgelaufen'), 'Code gilt nur im Browser, der ihn angefordert hat');
$w->post();
$x = new Browser($w);
$x->senden('', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']);
preg_match('/^(\d{4}) (\d{4})$/m', $w->post()[0]['text'], $m);
for ($i = 0; $i < 5; $i++) { $x->senden('?s=code', ['aktion' => 'anmelden', 'code' => str_pad((string)(((int)($m[1] . $m[2]) + 1 + $i) % 100000000), 8, '0', STR_PAD_LEFT)]); pruefe($x->hat('Der Code stimmt nicht') && $x->code === 422, 'falscher Code'); }
$x->senden('?s=code', ['aktion' => 'anmelden', 'code' => $m[1] . $m[2]]);
pruefe($x->hat('Der Code stimmt nicht'), 'nach fünf Versuchen gilt auch der richtige nicht mehr');
$x->senden('?s=anmelden', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']);
preg_match('/^(\d{4}) (\d{4})$/m', $w->post()[0]['text'], $m);
$d->tun('UPDATE anmeldungen SET bis=?', time() - 1);
$x->senden('?s=code', ['aktion' => 'anmelden', 'code' => $m[1] . $m[2]]);
pruefe($x->hat('Der Code stimmt nicht') && $x->hat('<h2>Anmelden</h2>'), 'abgelaufener Code');
$x->senden('', ['aktion' => 'code', 'email' => 'kaputt']);
pruefe($x->hat('gültige E-Mail-Adresse'), 'ungültige Adresse');
for ($i = 0; $i < 6; $i++) { $x->senden('?s=anmelden', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']); pruefe($x->hat('Hat die Adresse'), 'Grenze je Adresse bleibt unsichtbar'); }
pruefe(count($w->post()) <= 4, 'höchstens fünf Codes je Stunde');
$d->tun('DELETE FROM bremse');
for ($i = 0; $i < 21; $i++) $x->senden('?s=anmelden', ['aktion' => 'code', 'email' => "x$i@example.org"]);
pruefe($x->hat('zu viele Codes'), 'Grenze je Anschluss');
pruefe($d->alle('SELECT wer FROM bremse WHERE length(wer)<>64') === [], 'Bremse kennt nur Prüfwerte');
$d->tun('DELETE FROM bremse');

// ---- Bestätigen
$paul = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($paul->hat('Willkommen', 'name="regeln" value="1" required>', 'name="datenschutz" value="1" required>') && !$paul->hat('checked') && !$paul->hat('Zitronenfalter'), 'Haken nicht vorbelegt, noch kein Inhalt');
$paul->holen("?t=$t1");
pruefe($paul->hat('Willkommen') && !$paul->hat('Bondrucker'), 'ohne Bestätigung kein Thema');
$paul->senden('', ['aktion' => 'bestaetigen', 'name' => 'Paul Vorlage', 'regeln' => '1']);
pruefe($paul->hat('Bitte beide Punkte bestätigen'), 'beide Haken nötig');
$paul->senden('', ['aktion' => 'bestaetigen', 'name' => 'Der Herausgeber', 'regeln' => '1', 'datenschutz' => '1']);
pruefe($paul->hat('Dieser Name ist vergeben'), 'niemand nennt sich Herausgeber');
$paul->senden("?t=$t1", ['aktion' => 'bestaetigen', 'name' => 'Paul Vorlage', 'regeln' => '1', 'datenschutz' => '1']);
pruefe($paul->hat('Zitronenfalter') && !$paul->hat('Unsere Praxis</a></nav><x'), 'danach gleich zum Thema');
(new Texte($d))->neuBestaetigen();
$paul->holen('');
pruefe($paul->hat('Die Regeln haben sich geändert'), 'neue Fassung fragt erneut');
$paul->senden('', ['aktion' => 'bestaetigen', 'name' => 'Paul Vorlage', 'regeln' => '1', 'datenschutz' => '1']);
$leitung->senden('', ['aktion' => 'bestaetigen', 'name' => 'Carla Beispiel', 'regeln' => '1', 'datenschutz' => '1']);

// ---- Mitarbeitende
$leitung->senden('?s=team', ['aktion' => 'einladen', 'email' => 'MFA@probe.example.org ']);
$post = $w->post();
pruefe($leitung->hat('Die Einladung ist unterwegs', 'mfa@probe.example.org') && count($post) === 1 && $post[0]['an'] === 'mfa@probe.example.org' && !str_contains($post[0]['text'], 'Zitronenfalter') && !preg_match('/\d{4} \d{4}/', $post[0]['text']), 'einladen, ohne Geheimnis in der E-Mail');
$mfa = $w->anmelden('mfa@probe.example.org', 'Mia Probe');
pruefe($mfa->hat('Mein Konto') && !$mfa->hat('Unsere Praxis'), 'Mitarbeiterin ohne Leitung');
$mfa->senden('', ['aktion' => 'einladen', 'email' => 'x@probe.example.org']);
pruefe($mfa->code === 403 && $mfa->hat('kein Recht'), 'nur die Leitung lädt ein');
$pid = $d->zahl("SELECT id FROM konten WHERE name='Paul Vorlage'");
$mid = $d->zahl("SELECT id FROM konten WHERE name='Mia Probe'");
$lid = $d->zahl("SELECT id FROM konten WHERE name='Carla Beispiel'");
$leitung->senden('?s=team', ['aktion' => 'entfernen', 'id' => $pid]);
pruefe($leitung->code === 403 && $d->zahl("SELECT COUNT(*) FROM konten WHERE id=? AND stand='aktiv'", $pid) === 1, 'fremde Praxis: nicht entfernen');

// ---- Rückfrage bei möglichen Patientendaten
$vor = $d->zahl('SELECT COUNT(*) FROM beitraege');
$text = 'Bei Max Mustermann, geb. 03.04.1951, kommt der Zettel doppelt.';
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => $text]);
pruefe($paul->code === 422 && $paul->hat('Stehen hier Patientendaten?', 'einem Geburtsdatum', 'findet nicht alles', Text::h($text)) && $d->zahl('SELECT COUNT(*) FROM beitraege') === $vor, 'Rückfrage, Text bleibt im Feld, nichts gespeichert');
pruefe(!str_contains($w->roh(), 'Mustermann'), 'auch nicht in der Datei');
preg_match('/name="geprueft" value="([0-9a-f]{32})"/', $paul->html, $m);
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => $text . ' Tel. 0171 2345678', 'geprueft' => $m[1]]);
pruefe($paul->hat('Stehen hier Patientendaten?', 'einer Telefonnummer'), 'geänderter Text wird neu geprüft');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Frau Beispiel aus unserer Praxis weiß es.']);
preg_match('/name="geprueft" value="([0-9a-f]{32})"/', $paul->html, $m);
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Frau Beispiel aus unserer Praxis weiß es.', 'geprueft' => $m[1]]);
pruefe($paul->hat('Gesendet.') && $d->zahl('SELECT COUNT(*) FROM beitraege') === $vor + 1, 'bestätigt gesendet');
$a1 = $d->zahl('SELECT MAX(id) FROM beitraege');

// ---- E-Mail bei neuen Antworten
$post = $w->post();
pruefe(count($post) === 1 && $post[0]['an'] === 'leitung@probe.example.org' && !preg_match('/Bondrucker|Zitronen|Paul|Vorlage|Frau/', $post[0]['betreff'] . $post[0]['text']) && str_contains($post[0]['text'], "?t=$t1"), 'E-Mail ohne Titel, Text und Namen');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Noch ein Hinweis dazu.']);
pruefe($w->post() === [], 'bis zum Lesen nur eine E-Mail');
$leitung->holen('');
pruefe($leitung->hat('Ungelesen: ', 'class="neu"'), 'ungelesen');
$leitung->holen("?t=$t1");
pruefe($leitung->hat('<span>Neu</span>') && !$leitung->hat('class="neu"'), 'gelesen nach dem Öffnen');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Und noch einer.']);
$post = $w->post();
pruefe(count($post) === 1 && preg_match('/\?(s=ab&k=\S+)/', $post[0]['text'], $m) === 1, 'nach dem Lesen wieder');
$b->holen('?' . $m[1]);
pruefe($b->hat('keine E-Mails mehr') && $d->zahl('SELECT COUNT(*) FROM folgen WHERE thema=? AND konto=?', $t1, $lid) === 1, 'Öffnen allein bestellt nicht ab');
$k = substr($m[1], 7);
$b->senden('?' . $m[1], ['aktion' => 'ab', 'k' => preg_replace('/^\d+/', (string)$pid, $k)]);
pruefe($b->hat('Dieser Link gilt nicht'), 'fremde Prüfsumme');
$b->senden('?' . $m[1], ['aktion' => 'ab', 'k' => $k]);
pruefe($b->hat('Abbestellt') && $d->zahl('SELECT COUNT(*) FROM folgen WHERE thema=? AND konto=?', $t1, $lid) === 0, 'abbestellt ohne Anmeldung');
$leitung->senden("?t=$t1", ['aktion' => 'folgen', 'id' => $t1, 'an' => '1']);
file_put_contents($w->ordner . '/post.txt.fehler', '');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Versand klappt gerade nicht.']);
pruefe($d->zahl("SELECT versuche FROM post WHERE art='antwort'") === 1 && !str_contains((string)file_get_contents($w->ordner . '/log.txt'), 'probe.example.org'), 'gescheitert: bleibt liegen, Adresse nicht im Protokoll');
unlink($w->ordner . '/post.txt.fehler');
$d->tun('UPDATE post SET frei=0');
$paul->holen('');
pruefe(count($w->post()) === 1 && $d->zahl('SELECT COUNT(*) FROM post') === 0, 'neuer Versuch');

// ---- Themen: Lösung, ändern, löschen, Doppelklick
$paul->senden("?t=$t1", ['aktion' => 'loesung', 'id' => $a1]);
pruefe($paul->code === 403, 'Lösung nur im eigenen Thema');
$leitung->holen("?t=$t1");
pruefe($leitung->hat('Das war die Lösung', 'offen</span>'), 'offen');
$leitung->senden("?t=$t1", ['aktion' => 'loesung', 'id' => $a1]);
pruefe($leitung->hat('Lösung</span>', 'gelöst</span>'), 'Lösung markiert');
$n = $d->zahl('SELECT COUNT(*) FROM beitraege');
for ($i = 0; $i < 2; $i++) $mfa->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Danke, das passt.']);
pruefe($d->zahl('SELECT COUNT(*) FROM beitraege') === $n + 1, 'Doppelklick schreibt einmal');
$m1 = $d->zahl('SELECT MAX(id) FROM beitraege');
$mfa->senden("?s=beitrag&id=$a1", ['aktion' => 'aendern', 'id' => $a1, 'text' => 'fremd', 'stand' => 0]);
pruefe($mfa->code === 403 && $d->eins('SELECT text FROM beitraege WHERE id=?', $a1)['text'] !== 'fremd', 'fremder Beitrag');
$mfa->senden("?s=beitrag&id=$m1", ['aktion' => 'aendern', 'id' => $m1, 'text' => 'Danke, das passt genau.', 'stand' => 0]);
pruefe($mfa->hat('passt genau', 'geändert'), 'eigenen Beitrag ändern');
$mfa->senden("?s=beitrag&id=$m1", ['aktion' => 'aendern', 'id' => $m1, 'text' => 'Zweiter Tab', 'stand' => 0]);
pruefe($mfa->hat('inzwischen an anderer Stelle geändert', 'Zweiter Tab') && $d->eins('SELECT text FROM beitraege WHERE id=?', $m1)['text'] === 'Danke, das passt genau.', 'zwei Fenster zugleich: nichts überschrieben, Eingabe bleibt');
$paul->senden("?s=beitrag&id=$a1", ['aktion' => 'loeschen', 'id' => $a1]);
$paul->holen("?t=$t1");
pruefe($paul->hat('Gelöscht.') && !$paul->hat('weiß es') && !$paul->hat('gelöst</span>') && $d->eins('SELECT text FROM beitraege WHERE id=?', $a1)['text'] === '', 'mittendrin gelöscht: leere Zeile, keine Lösung mehr');
pruefe(!str_contains($w->roh(), 'weiß es.'), 'Text ist wirklich weg');
$mfa->senden("?s=beitrag&id=$m1", ['aktion' => 'loeschen', 'id' => $m1]);
pruefe($d->eins('SELECT 1 FROM beitraege WHERE id=?', $m1) === null, 'letzter Beitrag verschwindet ganz');
$mfa->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'fehler', 'titel' => 'Versehen, bitte löschen', 'text' => 'nichts']);
$tx = $d->zahl('SELECT MAX(id) FROM themen');
$mfa->senden('?s=beitrag&id=' . $d->zahl('SELECT MAX(id) FROM beitraege'), ['aktion' => 'loeschen', 'id' => $d->zahl('SELECT MAX(id) FROM beitraege')]);
pruefe($d->eins('SELECT 1 FROM themen WHERE id=?', $tx) === null, 'Thema ohne Antworten ist ganz weg');
$mfa->holen("?t=$tx");
pruefe($mfa->code === 404 && $mfa->hat('gibt es nicht mehr'), 'Thema weg');

// ---- Neuigkeiten, Wünsche, Suche, passende Themen
$mfa->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'neuigkeiten', 'titel' => 'Ich als Praxis', 'text' => 'geht nicht']);
pruefe($mfa->code === 403 && $mfa->hat('schreibt nur der Herausgeber'), 'Neuigkeiten nur vom Herausgeber');
$mfa->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'wuensche', 'titel' => 'Kalender: Farbe je Terminart 100%', 'text' => 'Grün für Vorsorge wäre schön_er.']);
$t2 = $d->zahl('SELECT MAX(id) FROM themen');
foreach ([$mfa, $leitung, $paul] as $x) $x->senden("?t=$t2", ['aktion' => 'stimme', 'id' => $t2, 'an' => '1']);
pruefe($paul->hat('3 Stimmen') && $d->zahl('SELECT COUNT(*) FROM stimmen') === 3, 'Stimme je Person');
$leitung->senden("?t=$t2", ['aktion' => 'stimme', 'id' => $t2, 'an' => '0']);
pruefe($leitung->hat('2 Stimmen') && !$leitung->hat('✓ Brauchen wir auch'), 'Stimme zurück, die der anderen bleibt');
$p = (int)$d->eins('SELECT praxis FROM stimmen WHERE thema=? AND konto>0 ORDER BY rowid LIMIT 1', $t2)['praxis'];
$d->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (?,?,0),(?,?,0)', $t2, $p, $t2, $p);       // zwei ehemalige Mitglieder derselben Praxis
$leitung->holen("?t=$t2");
pruefe($leitung->hat('Ihre Praxis hat schon 3 Stimmen') && !$leitung->hat('Brauchen wir auch'), 'höchstens 3 je Praxis: kein Knopf');
$leitung->senden("?t=$t2", ['aktion' => 'stimme', 'id' => $t2, 'an' => '1']);
pruefe($leitung->code === 409 && $d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=? AND praxis=?', $t2, $p) === 3, 'höchstens 3 je Praxis');
$d->tun('DELETE FROM stimmen WHERE thema=? AND konto=0', $t2);

// ---- Einsprung aus Praxisherz: einmal mit Code verknüpfen, danach direkt
$pl = (int)$d->eins("SELECT praxis FROM konten WHERE email='leitung@probe.example.org'")['praxis'];
$nutzer = bin2hex(random_bytes(32));
$einsprung = static function (int $praxis, string $nutzer) use ($d): string { $m = bin2hex(random_bytes(32)); Zugang::einsprungAnlegen($d, $praxis, hash('sha256', $m), $nutzer); return $m; };
$verknuepfen = static function (int $praxis, string $nutzer) use ($w, $einsprung): Browser {
    $b = new Browser($w);
    $b->senden('', ['aktion' => 'einsprung', 'marke' => $einsprung($praxis, $nutzer)]);
    $b->senden('?s=anmelden', ['aktion' => 'code', 'email' => 'vertippt@example.org']);
    $b->senden('?s=code', ['aktion' => 'zurueck']);
    pruefe($b->hat('Sie kommen aus Praxisherz'), 'Einsprung: andere Adresse, die Herkunft bleibt');
    $b->senden('?s=anmelden', ['aktion' => 'code', 'email' => 'leitung@probe.example.org']);
    $post = array_values(array_filter($w->post(), static fn(array $m): bool => str_ends_with($m['betreff'], 'Ihr Code')));
    preg_match('/^(\d{4}) (\d{4})$/m', end($post)['text'] ?? '', $c);
    $b->senden('?s=code', ['aktion' => 'anmelden', 'verknuepfen' => '1', 'code' => ($c[1] ?? '') . ' ' . ($c[2] ?? '')]);
    return $b;
};
$x = new Browser($w);
$m1 = $einsprung($pl, $nutzer);
$x->senden('', ['aktion' => 'einsprung', 'marke' => $m1]);
pruefe($x->hat('Sie kommen aus Praxisherz', 'dieses eine Mal') && !$x->hat('Unsere Praxis'), 'Einsprung: beim ersten Mal mit Code anmelden');
(new Browser($w))->senden('', ['aktion' => 'einsprung', 'marke' => $m1]);
$y = new Browser($w);
$y->senden('', ['aktion' => 'einsprung', 'marke' => $m1]);
pruefe($y->hat('Dieser Weg ist abgelaufen'), 'Einsprung: Marke gilt nur einmal');
$y->senden('', ['aktion' => 'eintritt', 'marke' => $m1]);
pruefe($y->hat('abgelaufen') && !$y->hat('Unsere Praxis'), 'Einsprung: nicht als Herausgeber');
$x->senden('?s=anmelden', ['aktion' => 'code', 'email' => 'leitung@probe.example.org']);
$post = array_values(array_filter($w->post(), static fn(array $m): bool => str_ends_with($m['betreff'], 'Ihr Code')));
preg_match('/^(\d{4}) (\d{4})$/m', end($post)['text'] ?? '', $c);
$x->holen('?s=code');
pruefe($x->hat('name="verknuepfen" value="1"') && !$x->hat('name="verknuepfen" value="1" checked'), 'Einsprung: eigener Haken, nie vorbelegt');
$x->senden('?s=code', ['aktion' => 'anmelden', 'code' => ($c[1] ?? '') . ' ' . ($c[2] ?? '')]);
pruefe($x->hat('Unsere Praxis') && !$x->hat('Sie kommen aus Praxisherz') && $d->zahl("SELECT COUNT(*) FROM konten WHERE nutzer<>''") === 0, 'Einsprung: ohne Haken nicht verknüpft');
$d->tun('DELETE FROM bremse');
$x = $verknuepfen($pl, $nutzer);
pruefe($x->hat('Unsere Praxis') && $d->zahl("SELECT COUNT(*) FROM konten WHERE nutzer<>''") === 1, 'Einsprung: mit Code und Haken verknüpft');
$x->holen('?s=konto');
pruefe($x->hat('Verknüpfung aufheben'), 'Einsprung: Verknüpfung steht im Konto');
$x->senden('?s=konto', ['aktion' => 'loesen']);
pruefe($x->hat('Aufgehoben.') && !$x->hat('Verknüpfung aufheben') && $d->zahl("SELECT COUNT(*) FROM konten WHERE nutzer<>''") === 0, 'Einsprung: aufgehoben');
$x = $verknuepfen($pl, $nutzer);
$sitzungen = $d->alle('SELECT * FROM sitzungen');
$x->senden('?s=konto', ['aktion' => 'ueberall-abmelden']);
pruefe($d->zahl("SELECT COUNT(*) FROM konten WHERE nutzer<>''") === 0, 'Einsprung: überall abmelden hebt die Verknüpfung auf');
foreach ($sitzungen as $z) $d->tun('INSERT OR IGNORE INTO sitzungen (id, konto, bleibt, erstellt, zuletzt, bindung) VALUES (?,?,?,?,?,?)', $z['id'], $z['konto'], $z['bleibt'], $z['erstellt'], $z['zuletzt'], $z['bindung']);      // die Browser weiter oben werden noch gebraucht
$x = $verknuepfen($pl, $nutzer);
$x->senden('', ['aktion' => 'einsprung', 'marke' => $einsprung($pl, bin2hex(random_bytes(32)))]);
pruefe($x->hat('Sie kommen aus Praxisherz') && !$x->hat('Unsere Praxis'), 'Einsprung: ein anderer Benutzer landet nicht im offenen Konto');
$y = new Browser($w);
$y->senden('', ['aktion' => 'einsprung', 'marke' => $einsprung($pl, $nutzer)]);
pruefe($y->hat('Unsere Praxis', 'Bondrucker druckt doppelt') && !$y->hat('Sie kommen aus Praxisherz'), 'Einsprung: danach direkt angemeldet');
$z = new Browser($w);
$z->senden('', ['aktion' => 'einsprung', 'marke' => $einsprung($pl, bin2hex(random_bytes(32)))]);
pruefe($z->hat('Sie kommen aus Praxisherz') && !$z->hat('Unsere Praxis'), 'Einsprung: anderer Benutzer in Praxisherz braucht eigenen Code');
$pp = (int)$d->eins("SELECT praxis FROM konten WHERE email='paul@vorlage.example.org'")['praxis'];
$z->senden('', ['aktion' => 'einsprung', 'marke' => $einsprung($pp, $nutzer)]);
pruefe($z->hat('Sie kommen aus Praxisherz') && !$z->hat('Unsere Praxis'), 'Einsprung: Verknüpfung gilt nur in ihrer Praxis');
$z2 = new Browser($w);
$m3 = $einsprung($pl, $nutzer);
$d->tun('UPDATE eintritte SET bis=? WHERE praxis>0', time() - 1);
$z2->senden('', ['aktion' => 'einsprung', 'marke' => $m3]);
pruefe($z2->hat('abgelaufen'), 'Einsprung: nach 60 Sekunden abgelaufen');

foreach (['gruen vorsorge' => true, 'GRÜN' => true, '100%' => true, '%' => true, '10_%' => true, '"grün", vorsorge?' => true, 'zehn_%' => false, 'schön_er' => true, 'gruen drucker' => false] as $q => $da) { $paul->holen('?q=' . rawurlencode((string)$q)); pruefe($paul->hat('Farbe je Terminart') === $da, 'Suche: ' . $q); }
$paul->holen('?b=wuensche');
pruefe($paul->hat('Farbe je Terminart') && !$paul->hat('Bondrucker'), 'Bereich');
$paul->holen('?f=offen');
pruefe($paul->hat('Bondrucker') && !$paul->hat('Terminart'), 'Filter offen');
$mfa->holen('?f=eigene');
pruefe($mfa->hat('Terminart') && !$mfa->hat('Bondrucker'), 'Filter meine');
$paul->senden('', ['aktion' => 'aehnlich', 'titel' => 'Drucker druckt Bondrucker zweimal']);
$j = json_decode($paul->html, true);
pruefe(is_array($j) && ($j[0]['titel'] ?? '') === 'Bondrucker druckt doppelt' && count($j) === 1, 'passende Themen');
$b->holen('');
$b->holen('', ['aktion' => 'aehnlich', 'titel' => 'Bondrucker', 'csrf' => $b->marke()]);
pruefe($b->code === 403 && $b->html === '[]', 'passende Themen nur mit Anmeldung');
$paul->senden('?s=neu', ['aktion' => 'thema', 'suchen' => '1', 'titel' => 'Bondrucker druckt', 'text' => 'mein Text']);
pruefe($paul->hat('Gibt es das schon?', 'Bondrucker druckt doppelt</a>', 'mein Text'), 'ohne Skript: Knopf zeigt Treffer, Eingabe bleibt');

// ---- Rechte: jede Aktion ohne Marke, ohne Anmeldung, als Mitglied
$verboten = ['einladen' => 1, 'nochmal' => 1, 'entfernen' => 1, 'behalten' => 1, 'mod-loeschen' => 1, 'mod-thema' => 1, 'mod-sperren' => 1, 'mod-meldung' => 1];
$stand = static fn(): string => md5(json_encode([$d->alle('SELECT * FROM themen'), $d->alle('SELECT * FROM beitraege'), $d->alle('SELECT id,name,stand,email FROM konten'), $d->alle('SELECT * FROM folgen')]));
$vorher = $stand();
foreach (Eingang::AKTIONEN as $a => $recht) {
    $alles = ['aktion' => $a, 'id' => $t1, 'text' => 'x x', 'titel' => 'Titel Titel', 'bereich' => 'hilfe', 'grund' => 'sonst', 'was' => 'zu', 'an' => '1', 'email' => 'neu@example.org', 'name' => 'Name', 'regeln' => '1', 'datenschutz' => '1', 'beitraege' => 'entfernen', 'marke' => str_repeat('0', 64)];
    $x = new Browser($w);
    $x->holen('');
    $x->holen('', $alles);
    pruefe(in_array($x->code, [403, 422], true) && !$x->hat('Bondrucker'), "$a ohne Marke");
    if (!in_array($recht, ['offen', 'marke'], true)) { $x->holen('', $alles + ['csrf' => $x->marke()]); pruefe($x->code === 403 && !$x->hat('Bondrucker'), "$a ohne Anmeldung"); }
    $mfa->holen('?s=konto');
    $marke = $mfa->marke();
    $paul->holen('?s=konto');
    pruefe($marke !== '' && $paul->marke() !== '' && $marke !== $paul->marke(), 'eigene Marke je Sitzung');
    $mfa->holen('', $alles + ['csrf' => $paul->marke()]);
    pruefe(in_array($mfa->code, [403, 422], true), "$a mit fremder Marke");
    if (isset($verboten[$a])) { $mfa->holen('', $alles + ['csrf' => $marke]); pruefe($mfa->code === 403 && $mfa->hat('kein Recht'), "$a als Mitglied"); }
    pruefe(in_array($recht, ['offen', 'marke', 'sitzung', 'mitglied', 'leitung', 'herausgeber'], true) && (isset($verboten[$a]) === in_array($recht, ['leitung', 'herausgeber'], true)), "$a steht in der Rechte-Tafel");
}
pruefe($stand() === $vorher, 'nichts davon hat etwas geändert');
$d->tun('DELETE FROM bremse');

// ---- Melden und Moderation
$w->post();
$leitung->senden("?s=melden&id=" . $d->zahl('SELECT MIN(id) FROM beitraege WHERE thema=?', $t2), ['aktion' => 'melden', 'id' => $d->zahl('SELECT MIN(id) FROM beitraege WHERE thema=?', $t2), 'grund' => 'ton', 'text' => 'Bitte ansehen.']);
$post = $w->post();
pruefe($leitung->hat('Ihre Meldung ist beim Herausgeber') && count($post) === 1 && $post[0]['an'] === '' && !str_contains($post[0]['text'], 'ansehen.'), 'Meldung an den Herausgeber, ohne Inhalt');
$hg = new Browser($w);
$hg->holen('', ['aktion' => 'eintritt', 'marke' => Zugang::eintrittAnlegen($d)]);
pruefe($hg->code === 422 && $hg->hat('Dieser Weg ist abgelaufen') && $hg->draussen(), 'ohne zweiten Faktor kein Eintritt');
$w->config(['totp' => 'ABCDEFGHABCDEFGH'] + $w->config());
$marke = Zugang::eintrittAnlegen($d);
$hg->holen('', ['aktion' => 'eintritt', 'marke' => $marke]);
pruefe($hg->hat('Meldungen <span class="zahl">1</span>'), 'Eintritt als Herausgeber');
$x = new Browser($w);
$x->holen('', ['aktion' => 'eintritt', 'marke' => $marke]);
pruefe($x->draussen(), 'Marke gilt einmal');
$marke = Zugang::eintrittAnlegen($d);
$d->tun('UPDATE eintritte SET bis=?', time() - 1);
$x->holen('', ['aktion' => 'eintritt', 'marke' => $marke]);
pruefe($x->draussen(), 'Marke gilt 60 Sekunden');
$hg->holen('?s=meldungen');
pruefe($hg->hat('Ton oder Beleidigung', 'Bitte ansehen.', 'Farbe je Terminart'), 'Meldung ansehen');
$hg->senden('?s=meldungen', ['aktion' => 'mod-meldung', 'id' => 1, 'ergebnis' => 'Der Beitrag ist in Ordnung.']);
$post = $w->post();
pruefe($hg->hat('Keine offenen Meldungen') && count($post) === 1 && $post[0]['an'] === 'leitung@probe.example.org' && str_contains($post[0]['text'], 'in Ordnung'), 'Meldung erledigt, Antwort per E-Mail');
$hg->senden("?t=$t2", ['aktion' => 'mod-thema', 'id' => $t2, 'was' => 'zu']);
$mfa->senden("?t=$t2", ['aktion' => 'antwort', 'id' => $t2, 'text' => 'Noch etwas dazu']);
pruefe($mfa->hat('Dieses Thema ist geschlossen'), 'geschlossen');
$hg->senden("?t=$t2", ['aktion' => 'mod-thema', 'id' => $t2, 'was' => 'zu']);
$hg->senden("?t=$t2", ['aktion' => 'mod-thema', 'id' => $t2, 'was' => 'oben']);
$hg->senden("?t=$t2", ['aktion' => 'mod-thema', 'id' => $t2, 'was' => 'bereich', 'bereich' => 'hilfe']);
$paul->holen('');
pruefe($paul->hat('angeheftet') && $d->eins('SELECT bereich FROM themen WHERE id=?', $t2)['bereich'] === 'hilfe', 'angeheftet und verschoben');
$hg->senden("?t=$t2", ['aktion' => 'mod-thema', 'id' => $t2, 'was' => 'bereich', 'bereich' => 'gibtsnicht']);
pruefe($hg->code === 422, 'unbekannter Bereich');
$b1 = $d->zahl('SELECT MIN(id) FROM beitraege WHERE thema=?', $t2);
$hg->senden("?t=$t2", ['aktion' => 'mod-loeschen', 'id' => $b1, 'grund' => '']);
pruefe($hg->hat('Bitte einen Grund angeben'), 'Grund ist Pflicht');
$w->post();
$hg->senden("?t=$t2", ['aktion' => 'mod-loeschen', 'id' => $b1, 'grund' => 'Doppelt vorhanden']);
$post = $w->post();
$paul->holen("?t=$t2");
pruefe($paul->hat('Vom Herausgeber entfernt: Doppelt vorhanden', 'Entferntes Thema') && !$paul->hat('Vorsorge') && str_contains($d->eins('SELECT aufgehoben FROM moderation WHERE beitrag=?', $b1)['aufgehoben'], 'Vorsorge'), 'entfernt mit Vermerk, Text für 30 Tage aufgehoben');
pruefe(count($post) === 1 && $post[0]['an'] === 'mfa@probe.example.org' && str_contains($post[0]['text'], 'Doppelt vorhanden') && !str_contains($post[0]['text'], 'Vorsorge'), 'Verfasserin bekommt den Grund');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Quittenbaum steht im Garten.']);
$b2 = $d->zahl('SELECT MAX(id) FROM beitraege');
$hg->senden("?t=$t1", ['aktion' => 'mod-loeschen', 'id' => $b2, 'patient' => '1']);
pruefe(!str_contains($w->roh(), 'Quittenbaum'), 'Patientendaten sofort und überall weg');
$hg->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'neuigkeiten', 'titel' => 'Neue Fassung ist da', 'text' => 'Bitte lesen.']);
$t3 = $d->zahl('SELECT MAX(id) FROM themen');
$paul->senden("?t=$t3", ['aktion' => 'antwort', 'id' => $t3, 'text' => 'Danke dafür']);
pruefe($paul->code === 403 && $paul->hat('Neuigkeiten schreibt nur der Herausgeber'), 'in Neuigkeiten antwortet nur der Herausgeber');
$w->post();
$paul->senden('?s=konto', ['aktion' => 'news', 'an' => '1']);
$hg->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'neuigkeiten', 'titel' => 'Noch eine Neuigkeit', 'text' => 'Bitte lesen.']);
$post = $w->post();
pruefe(count($post) === 1 && $post[0]['an'] === 'paul@vorlage.example.org' && $post[0]['betreff'] === 'Praxisherz Forum: Neuigkeit' && !str_contains($post[0]['text'], 'Noch eine'), 'Neuigkeit nur an wer es will');
$hg->senden("?t=$t1", ['aktion' => 'mod-sperren', 'id' => $pid, 'grund' => 'Werbung trotz Hinweis']);
$post = $w->post();
$paul->holen('');
pruefe($paul->draussen() && count($post) === 1 && str_contains($post[0]['text'], 'Werbung trotz Hinweis'), 'gesperrt: sofort draußen, Grund per E-Mail');
$paul2 = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($paul2->hat('Ihr Zugang ist gesperrt', 'Werbung trotz Hinweis') && !$paul2->hat('id="liste"'), 'Hinweis erst nach richtigem Code');
$leitung->senden('?s=team', ['aktion' => 'einladen', 'email' => 'paul@vorlage.example.org']);
pruefe($leitung->hat('Die Einladung ist unterwegs') && !$leitung->hat('gesperrt') && $w->post() === [], 'Einladung einer gesperrten Person: Die Praxis erfährt nichts, es geht nichts heraus');
$paul2 = $w->anmelden('paul@vorlage.example.org', '', false);
$paul2->senden('?s=waehlen', ['aktion' => 'waehlen', 'praxis' => '1']);
pruefe($paul2->hat('Ihr Zugang ist gesperrt') && !$paul2->hat('id="liste"') && $d->eins('SELECT stand FROM konten WHERE praxis=1 AND email=?', 'paul@vorlage.example.org')['stand'] === 'eingeladen', 'Sperre lässt sich nicht über eine andere Praxis umgehen');
$d->tun("DELETE FROM konten WHERE praxis=1 AND email='paul@vorlage.example.org'");
(new Konten($d))->entsperren($pid);
$w->config(['passwort_hash' => 'anders'] + $w->config());
$hg->holen('');
pruefe($hg->draussen(), 'neues Passwort der Verwaltung beendet den Eintritt');
$hg->holen('', ['aktion' => 'eintritt', 'marke' => Zugang::eintrittAnlegen($d)]);
pruefe($hg->hat('Meldungen'), 'neu eingetreten');
$d->tun("UPDATE sitzungen SET zuletzt=? WHERE bindung<>''", time() - 1801);
$hg->holen('');
pruefe($hg->draussen(), 'Herausgeber: 30 Minuten ohne Benutzung');

// ---- Freischaltung endet
$zwei = [['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'leitung@probe.example.org', 'seit' => 1]];
$paul = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($paul->hat('id="liste"'), 'wieder drin');
$paul->senden("?t=$t1", ['aktion' => 'antwort', 'id' => $t1, 'text' => 'Letzter Gruß vor dem Ende.']);
$w->praxen($zwei);
$paul->holen("?t=$t1");
pruefe($paul->draussen() && $d->zahl('SELECT COUNT(*) FROM sitzungen WHERE konto=?', $pid) === 0, 'Freischaltung endet: beim nächsten Klick draußen');
$w->post();
$x = new Browser($w);
$x->senden('', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']);
pruefe($x->hat('Hat die Adresse') && $w->post() === [], 'kein Code mehr, gleiche Antwort');
$leitung->holen("?t=$t1");
pruefe($leitung->hat('Letzter Gruß', 'Praxis Vorlage', 'Paul Vorlage'), 'Beiträge bleiben');
$jetzt = new class($zwei) implements Praxen {
    public function __construct(public array $p) {}
    public function aktive(): array { return $this->p; }
    public function aktiv(int $nr): ?array { foreach ($this->p as $x) if ($x['nr'] === $nr) return $x; return null; }
};
$d->aufraeumen($jetzt, true);
pruefe($d->zahl('SELECT weg_seit FROM praxen WHERE nr=2') > 0 && $d->zahl('SELECT weg_seit FROM praxen WHERE nr=1') === 0, 'Ende gemerkt');
unlink($w->ordner . '/praxen.json');
$leitung->holen('');
pruefe($leitung->code === 503 && $leitung->hat('gerade nicht erreichbar') && !$leitung->hat('Bondrucker') && $d->zahl('SELECT weg_seit FROM praxen WHERE nr=1') === 0, 'Freischaltungen nicht lesbar: zu, aber niemand verliert den Zugang');
$w->praxen($zwei);
$leitung->holen('');
pruefe($leitung->hat('id="liste"'), 'danach geht es weiter');

// Neue Nummer derselben Praxis: zuordnen
$d->tun("INSERT INTO praxen (nr, name) VALUES (7, 'Praxis Vorlage neu')");
$neu = (new Konten($d))->anlegen(7, 'paul@vorlage.example.org', 'aktiv');
$d->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (999,2,0),(999,2,0),(999,7,0),(999,7,0)');
(new Konten($d))->zuordnen(2, 7);
pruefe($d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=? AND konto=? AND praxis=7', $t2, $neu) === 1 && $d->zahl('SELECT COUNT(*) FROM stimmen WHERE praxis=2') === 0, 'Stimme geht mit zur neuen Nummer');
pruefe($d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=999 AND praxis=7') === 3, 'zusammengelegt höchstens 3 Stimmen je Thema');
$d->tun('DELETE FROM stimmen WHERE thema=999');
pruefe($d->eins('SELECT 1 FROM konten WHERE id=?', $pid) === null && $d->zahl('SELECT COUNT(*) FROM beitraege WHERE konto=?', $neu) > 0 && $d->eins('SELECT 1 FROM praxen WHERE nr=2') === null, 'frühere Praxis zugeordnet');
$d->tun('UPDATE praxen SET weg_seit=? WHERE nr=7', time() - 181 * 86400);
$d->tun('UPDATE moderation SET zeit=?', time() - 31 * 86400);
$d->aufraeumen($jetzt, true);
$leitung->holen("?t=$t1");
pruefe($d->eins('SELECT stand, name, email FROM konten WHERE id=?', $neu) === ['stand' => 'weg', 'name' => '', 'email' => 'weg:' . $neu] && $leitung->hat('ehemaliges Mitglied', 'Letzter Gruß') && !$leitung->hat('Praxis Vorlage'), 'nach 180 Tagen: Konto gelöscht, Beitrag ohne Namen und Praxis');
pruefe($d->zahl("SELECT COUNT(*) FROM moderation WHERE aufgehoben<>''") === 0, 'aufgehobene Texte nach 30 Tagen weg');

// ---- Geänderte Leitung, mehrere Praxen, Grenze
$drei = [['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'mfa@probe.example.org', 'seit' => 1], ['nr' => 3, 'praxis' => 'Praxis Zweigstelle', 'email' => 'mfa@probe.example.org', 'seit' => 1]];
$w->praxen($drei);
$mfa->holen('');
$leitung->holen('');
pruefe($mfa->hat('Unsere Praxis') && !$leitung->hat('Unsere Praxis') && $leitung->hat('id="liste"'), 'neue Adresse in der Freischaltung: Leitung geht mit');
$x = $w->anmelden('mfa@probe.example.org', '', false);
pruefe($x->hat('Welche Praxis?', 'Praxis Zweigstelle', 'Praxis Probe'), 'eine Adresse, zwei Praxen: Auswahl nach dem Code');
$x->senden('?s=waehlen', ['aktion' => 'waehlen', 'praxis' => '99']);
pruefe($x->code === 422 && !$x->hat('id="liste"'), 'fremde Praxis nicht wählbar');
$x->senden('?s=waehlen', ['aktion' => 'waehlen', 'praxis' => '3']);
pruefe($x->hat('Willkommen', 'Praxis Zweigstelle'), 'Praxis gewählt');
$d->tun('DELETE FROM bremse');
for ($i = $d->zahl("SELECT COUNT(*) FROM konten WHERE praxis=1 AND stand<>'weg'"); $i < 20; $i++) (new Konten($d))->anlegen(1, "p$i@probe.example.org", 'eingeladen');
$mfa->senden('?s=team', ['aktion' => 'einladen', 'email' => 'zuviel@probe.example.org']);
pruefe($mfa->hat('höchstens 20 Personen'), 'Grenze je Praxis');
$mfa->senden('?s=team', ['aktion' => 'entfernen', 'id' => $lid]);
$leitung->holen('');
pruefe($leitung->draussen() && $d->eins('SELECT stand FROM konten WHERE id=?', $lid)['stand'] === 'weg', 'entfernt: Zugang endet sofort');

// ---- Angemeldet bleiben, Sitzung, eigene Daten, Konto löschen
$d->tun('UPDATE sitzungen SET zuletzt=? WHERE konto=?', time() - Zugang::RUHE - 1, $mid);
$mfa->holen('');
pruefe($mfa->draussen(), '12 Stunden ohne Benutzung: abgemeldet');
$w->praxen([$drei[0]]);
$x = new Browser($w);
$x->senden('', ['aktion' => 'code', 'email' => 'mfa@probe.example.org']);
pruefe(!$x->hat('checked'), '„angemeldet bleiben“ nicht vorbelegt');
preg_match('/^(\d{4}) (\d{4})$/m', implode("\n", array_column($w->post(), 'text')), $m);
$x->senden('?s=code', ['aktion' => 'anmelden', 'code' => $m[1] . $m[2], 'bleibt' => '1']);
pruefe(preg_match('/Set-Cookie: phforum=[0-9a-f]{64}; expires=[^\n]*path=\/forum; HttpOnly; SameSite=Lax/i', $x->kopf) === 1, 'Cookie nur für /forum');
$d->tun('UPDATE sitzungen SET zuletzt=? WHERE konto=?', time() - Zugang::RUHE - 1, $mid);
$x->holen('');
pruefe($x->hat('id="liste"'), 'angemeldet geblieben');
$d->tun('UPDATE sitzungen SET erstellt=? WHERE konto=?', time() - Zugang::BLEIBT - 1, $mid);
$x->holen('');
pruefe($x->draussen(), 'nach 90 Tagen neu anmelden');
$mfa = $w->anmelden('mfa@probe.example.org', '', false);
$mfa->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'vorlagen', 'titel' => 'Bogen für die Reiseberatung', 'text' => 'Kirschkern im Text']);
$t4 = $d->zahl('SELECT MAX(id) FROM themen');
$mfa->senden('?s=konto', ['aktion' => 'daten']);
$j = json_decode($mfa->html, true);
pruefe(($j['konto']['email'] ?? '') === 'mfa@probe.example.org' && str_contains(json_encode($j, JSON_UNESCAPED_UNICODE), 'Kirschkern') && !str_contains($mfa->html, 'Carla') && str_contains($mfa->kopf, 'attachment'), 'eigene Daten herunterladen');
$mfa->senden('?s=konto', ['aktion' => 'konto-weg']);
pruefe($mfa->hat('Bitte wählen, was mit Ihren Beiträgen'), 'Wahl ist nötig');
$mfa->senden('?s=konto', ['aktion' => 'konto-weg', 'beitraege' => 'entfernen']);
pruefe($mfa->draussen() && $mfa->hat('Ihr Konto ist gelöscht') && $d->eins('SELECT 1 FROM themen WHERE id=?', $t4) === null && $d->zahl("SELECT COUNT(*) FROM beitraege WHERE konto=? AND text<>''", $mid) === 0, 'Konto und Texte gelöscht');
$roh = $w->roh();
pruefe(!str_contains($roh, 'Kirschkern') && !str_contains($roh, 'Mia Probe'), 'auch in der Datei');

// ---- Ausgeschaltet, eigene Adresse ohne Unterordner, geplante Aufgabe
$c = $w->config();
$c['forum']['an'] = false;
$w->config($c);
$mfa->holen('');
pruefe($mfa->code === 503 && $mfa->hat('gerade geschlossen'), 'ausgeschaltet');
$ohneOrdner = new Webspace('');
$x = $ohneOrdner->anmelden('paul@vorlage.example.org', 'Paul Vorlage', false);
pruefe(str_contains($x->kopf, 'path=/;') && $x->hat('Willkommen', 'action="/"'), 'ohne Unterordner');
$ohneOrdner->d->tun("INSERT INTO anmeldungen (vorgang, mail, code, bis) VALUES ('alt','','',1)");
$ohneOrdner->d->wertSetzen('aufgeraeumt', 0);
exec('LIZENZSERVER_TEST=1 LIZENZSERVER_DATEN=' . escapeshellarg($ohneOrdner->ordner . '/daten') . ' FORUM_PRAXEN=' . escapeshellarg($ohneOrdner->ordner . '/praxen.json') . ' ' . PHP_BINARY . ' ' . escapeshellarg(dirname(__DIR__) . '/forum/start.php') . ' 2>&1', $aus, $rc);
pruefe($rc === 0 && $aus === [] && $ohneOrdner->d->eins("SELECT 1 FROM anmeldungen WHERE vorgang='alt'") === null, 'geplante Aufgabe räumt auf');
pruefe((fileperms($w->ordner . '/daten/forum.sqlite') & 0777) === 0600, 'Datei nur für den eigenen Benutzer');

// Mit den echten Freischaltungen des Lizenzservers, sobald es sie gibt (FORUM_FREI = anderer Ordner src)
$frei = (getenv('FORUM_FREI') ?: dirname(__DIR__) . '/src') . '/Freischaltungen.php';
if (is_file($frei)) {
    require_once $frei;
    $datei = $w->ordner . '/frei.sqlite';
    $f = new \Praxisherz\Lizenzserver\Freischaltungen($datei, 'salz');
    $pdo = new \PDO('sqlite:' . $datei);
    $zeile = $pdo->prepare("INSERT INTO freischaltungen (zugang, server, stand, praxis, anschrift, name, aufgabe, email, erklaerung, angefragt, geaendert, seit, bestaetigt, frist_ab) VALUES (?,'s',?,?,'x','x','x','a@example.org',1,1,1,1,?,?)");
    foreach ([['a', 'aktiv', 'Aktiv', time(), 0], ['b', 'aktiv', 'Ruht', time() - 1200 * 86400, time() - 100 * 86400], ['c', 'offen', 'Offen', 0, 0]] as $z) $zeile->execute($z);
    $p = new PraxenFreischaltung($f);
    pruefe(array_column($p->aktive(), 'praxis') === ['Aktiv'] && $p->aktiv(1)['email'] === 'a@example.org' && $p->aktiv(2) === null && $p->aktiv(3) === null && $p->aktiv(99) === null, 'echte Freischaltungen: nur aktive, ruhende nicht');
    $f->abstandSetzen(0);
    pruefe(array_column($p->aktive(), 'praxis') === ['Aktiv', 'Ruht'] && $p->aktiv(2) !== null, 'Bestätigung „nie“: auch das Forum lässt sie wieder hinein');
}

// Erwartet sind nur der gescheiterte Versand und die absichtlich fehlende Liste der Praxen
$log = array_filter(file($w->ordner . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [], static fn(string $z): bool => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Forum/', $z) === 1 && !preg_match('/E-Mail \(antwort\)|RuntimeException in forum-praxen/', $z));
pruefe($log === [], 'keine PHP-Meldungen: ' . implode("\n", array_slice($log, 0, 8)));
schluss('Forum');
