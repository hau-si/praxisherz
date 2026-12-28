<?php
declare(strict_types=1);
// Forum: Angriffe von derselben Adresse, Aussperren, Sperren, Einladungen, Namen, Grenzen, verlorene Texte, Suche und Blättern bei vielen Themen, Fristen, Störungen.
//   php lizenzserver/tests/forum-schutz.php
namespace Praxisherz\Forum;

require __DIR__ . '/forum-hilfe.php';
require __DIR__ . '/forum-praxen.php';

$w = new Webspace('/forum', ['totp' => 'ABCDEFGHABCDEFGH']);
$d = $w->d;
$konten = new Konten($d);
$code = static function () use ($w): string { $m = []; preg_match('/^(\d{4}) (\d{4})$/m', implode("\n", array_column($w->post(), 'text')), $m); return ($m[1] ?? '') . ($m[2] ?? ''); };
$carla = $w->anmelden('leitung@probe.example.org', 'Carla Beispiel');
$paul = $w->anmelden('paul@vorlage.example.org', 'Paul Vorlage');
$cid = $d->zahl("SELECT id FROM konten WHERE name='Carla Beispiel'");
$pid = $d->zahl("SELECT id FROM konten WHERE name='Paul Vorlage'");
$carla->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Fax kommt nicht an', 'text' => 'Zitronenfalter am Empfang']);
$t = $d->zahl('SELECT MAX(id) FROM themen');

// ---- Fremdes Skript auf derselben Adresse
foreach (["?t=$t", '?s=team', '?s=konto', ''] as $seite) foreach (['empty', 'document'] as $ziel) {
    $carla->holen($seite, ['aktion' => 'aehnlich', 'csrf' => 'x', 'titel' => 'Fax'], ['Sec-Fetch-Dest: ' . $ziel]);
    pruefe($carla->code === 403 && $carla->html === '[]' && str_contains($carla->kopf, 'application/json'), "aehnlich mit falscher Marke verrät nichts: $seite $ziel");
}
$carla->holen("?t=$t", ['aktion' => 'antwort', 'csrf' => 'x', 'text' => 'x'], ['Sec-Fetch-Dest: empty']);
pruefe($carla->code === 403 && $carla->html === '', 'andere Aktionen im Hintergrund: gar keine Antwort');

// ---- Aussperren durch Fremde
$d->tun('DELETE FROM bremse');
$w->post();
$fremd = [];
for ($i = 0; $i < 7; $i++) { $fremd[$i] = new Browser($w); $fremd[$i]->senden('', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']); pruefe($fremd[$i]->hat('Hat die Adresse'), 'immer dieselbe Seite'); }
pruefe(count($w->post()) === 6, 'höchstens sechs Codes je Stunde an eine Adresse');
$paul->senden('?s=konto', ['aktion' => 'abmelden']);
$paul->senden('', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']);
$c = $code();
pruefe($c !== '', 'ein bekanntes Gerät bekommt trotzdem einen Code');
$paul->senden('?s=code', ['aktion' => 'anmelden', 'code' => $c]);
pruefe($paul->hat('id="liste"'), 'und kommt hinein');
$carla->senden('?s=konto', ['aktion' => 'abmelden']);
$carla->senden('', ['aktion' => 'code', 'email' => 'paul@vorlage.example.org']);
pruefe($w->post() === [], 'der Merker eines anderen Geräts hilft bei fremden Adressen nicht');
// Nicht verschickt: Auch der richtige Code gilt nicht. Der Zufallswert steht in keiner Form fest, die ein Code trifft
$d->tun('DELETE FROM bremse');
$x = new Browser($w);
$x->senden('', ['aktion' => 'code', 'email' => 'niemand@example.org']);
$zeile = $d->eins('SELECT * FROM anmeldungen ORDER BY rowid DESC LIMIT 1');
pruefe(strlen($zeile['code']) === 64, 'ohne Versand ein Zufallswert');
$b = new Boten($d, null, 'https://forum.example.org');
$praxen = new PraxenNachbau($w->ordner . '/praxen.json');
$z = new Zugang($d, $praxen, '/forum', '192.0.2.1', '', false);
$_COOKIE[Zugang::VOR] = str_repeat('ab', 32);
for ($i = 0; $i < 6; $i++) $d->versuch('code:paul@vorlage.example.org', 6, 3600);
$danach = $z->anfordern('paul@vorlage.example.org', $b);
$vor = $d->eins('SELECT code FROM anmeldungen WHERE vorgang=?', $d->pruefwert('vorgang', $_COOKIE[Zugang::VOR]))['code'];
$danach();
pruefe($d->eins('SELECT code FROM anmeldungen WHERE vorgang=?', $d->pruefwert('vorgang', $_COOKIE[Zugang::VOR]))['code'] === $vor && $d->zahl('SELECT COUNT(*) FROM post') === 0, 'Grenze erreicht: kein gültiger Code, keine E-Mail');
$d->tun('DELETE FROM bremse');
$z->anfordern('paul@vorlage.example.org', $b)();
pruefe($d->eins('SELECT code FROM anmeldungen WHERE vorgang=?', $d->pruefwert('vorgang', $_COOKIE[Zugang::VOR]))['code'] !== $vor && $d->zahl('SELECT COUNT(*) FROM post') === 1, 'sonst wird der Code mit der E-Mail gültig');
$d->tun('DELETE FROM post');
// Erfundene Adressen füllen die gemeinsame Grenze nicht
for ($i = 0; $i < 3; $i++) $z->anfordern("erfunden$i@example.org", $b)();
pruefe($d->eins('SELECT 1 FROM bremse WHERE wer=?', $d->pruefwert('bremse', 'code:alle')) !== null && $d->zahl('SELECT COUNT(*) FROM bremse WHERE wer=?', $d->pruefwert('bremse', 'code:alle')) === 1, 'gemeinsame Grenze zählt nur Verschicktes');
$d->tun('DELETE FROM bremse');
$carla = $w->anmelden('leitung@probe.example.org', '', false);

// ---- Sperre gilt der Person, auch bei neuer Freischaltung
$konten->sperren($pid, 'Werbung', $b);
$praxis = [['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'leitung@probe.example.org', 'seit' => 1], ['nr' => 2, 'praxis' => 'Praxis Vorlage', 'email' => 'paul@vorlage.example.org', 'seit' => 1]];
$w->praxen([$praxis[0], ['nr' => 7, 'praxis' => 'Praxis Neustart', 'email' => 'paul@vorlage.example.org', 'seit' => 1]]);
$x = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($x->hat('Ihr Zugang ist gesperrt', 'Werbung') && $d->eins('SELECT stand FROM konten WHERE praxis=7')['stand'] === 'gesperrt', 'neue Freischaltung umgeht die Sperre nicht');
pruefe(!str_contains((string)json_encode($d->alle('SELECT wer FROM sperren')), 'paul'), 'Sperre nur als Prüfwert');
$konten->entfernen($pid, false);
$konten->entfernen($d->zahl('SELECT id FROM konten WHERE praxis=7'), false);
$d->fristen(true);
pruefe($konten->gesperrt('paul@vorlage.example.org') === 'Werbung', 'Sperre bleibt nach dem Löschen des Kontos');
$d->tun('UPDATE sperren SET zeit=?', time() - 731 * 86400);
$d->fristen(true);
pruefe($konten->gesperrt('paul@vorlage.example.org') === null, 'nach zwei Jahren ist auch der Prüfwert weg');
$w->praxen($praxis);
$d->tun('DELETE FROM bremse');
$d->tun('DELETE FROM post');
$paul = $w->anmelden('paul@vorlage.example.org', 'Paul Vorlage');
$pid = $d->zahl("SELECT id FROM konten WHERE name='Paul Vorlage'");

// ---- Entfernen: Nachricht mit Kennung, keine Praxis mehr am gelöschten Konto
$carla->senden('?s=team', ['aktion' => 'einladen', 'email' => 'mia@probe.example.org']);
pruefe(str_contains($w->post()[0]['text'] ?? '', 'die Praxis „Praxis Probe“ hat Sie'), 'Einladung nennt die Praxis');
$mia = $w->anmelden('mia@probe.example.org', 'Mia Probe');
$mia->senden("?t=$t", ['aktion' => 'antwort', 'id' => $t, 'text' => 'Kirschkern von mir']);
$mid = $d->zahl("SELECT id FROM konten WHERE name='Mia Probe'");
$w->post();
$carla->senden('?s=team', ['aktion' => 'entfernen', 'id' => $mid]);
$post = $w->post();
pruefe(count($post) === 1 && $post[0]['an'] === 'mia@probe.example.org' && str_contains($post[0]['text'], $konten->kennung($mid)) && !str_contains($post[0]['text'], 'Kirschkern'), 'entfernte Person erfährt es und bekommt eine Kennung');
pruefe($d->eins('SELECT praxis, name FROM konten WHERE id=?', $mid) === ['praxis' => 0, 'name' => ''], 'am gelöschten Konto steht keine Praxis mehr');
pruefe($konten->zurKennung($konten->kennung($mid)) === $mid && str_contains($konten->daten($mid), 'Kirschkern'), 'Kennung führt zu den Beiträgen');

// ---- Einladung noch einmal schicken, fremde Einladung ablehnen
$carla->senden('?s=team', ['aktion' => 'einladen', 'email' => 'paul@vorlage.example.org']);
$eid = $d->zahl("SELECT id FROM konten WHERE stand='eingeladen'");
$w->post();
$paul->senden('?s=konto', ['aktion' => 'nochmal', 'id' => $eid]);
pruefe($w->post() === [], 'fremde Praxis schickt nichts noch einmal');
$carla->holen('?s=team');
pruefe($carla->hat('Einladung noch einmal schicken'), 'Knopf');
$carla->senden('?s=team', ['aktion' => 'nochmal', 'id' => $eid]);
$post = $w->post();
pruefe(count($post) === 1 && $post[0]['betreff'] === 'Praxisherz Forum: Einladung Ihrer Praxis', 'noch einmal geschickt');
$x = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($x->hat('Welche Praxis?', 'Einladung</span>', 'Ablehnen') && strpos($x->html, 'Praxis Vorlage') < strpos($x->html, 'Praxis Probe'), 'eigene Praxis zuerst, Einladung kenntlich');
$x->senden('?s=waehlen', ['aktion' => 'ablehnen', 'praxis' => '2']);
pruefe($x->code === 422 && $d->zahl('SELECT COUNT(*) FROM konten WHERE id=?', $pid) === 1, 'eigene Praxis lässt sich nicht ablehnen');
$x->senden('?s=waehlen', ['aktion' => 'ablehnen', 'praxis' => '1']);
pruefe($x->hat('Die Einladung ist abgelehnt', 'Praxis Vorlage') && !$x->hat('Praxis Probe') && $d->eins('SELECT 1 FROM konten WHERE id=?', $eid) === null, 'abgelehnt');
$x->senden('?s=waehlen', ['aktion' => 'waehlen', 'praxis' => '2']);
pruefe($x->hat('id="liste"'), 'dann in die eigene');
$x = new Browser($w);
$x->senden('?s=waehlen', ['aktion' => 'ablehnen', 'praxis' => '1']);
pruefe($x->code === 422, 'ablehnen nur nach richtigem Code');

// ---- Anzeigenamen
foreach (['Рraxisherz', 'Praxis herz', 'P.raxisherz', 'Praxısherz', 'Ｐｒａｘｉｓｈｅｒｚ', 'Heraus-geber', 'Herausgeb3r', 'Moderation', 'Admin', 'Forum Support', 'Ehemaliges Mitglied', 'a@b'] as $n) {
    $e = '';
    try { $konten->name($pid, $n); } catch (\Praxisherz\Lizenzserver\Fehler $f) { $e = $f->getMessage(); }
    pruefe($e !== '', 'Name abgelehnt: ' . $n);
}
foreach (['Dr. Anna-Lena Müller', 'José Núñez', 'Łukasz O’Neil', 'Carla D. Minsky', 'Empfang 2'] as $n) { $konten->name($pid, $n); pruefe($konten->eins($pid)['name'] === $n, 'Name erlaubt: ' . $n); }
$konten->name($pid, 'Carla Beispiel');       // andere Praxis: erlaubt, der Praxisname steht daneben
$konten->name($konten->anlegen(1, 'zwei@probe.example.org', 'aktiv'), 'Zweite Person');
try { $konten->name($cid, 'zweite person'); pruefe(false, 'gleicher Name in derselben Praxis'); } catch (\Praxisherz\Lizenzserver\Fehler) {}
$konten->name($pid, 'Paul Vorlage');

// ---- Bisherige Leitung
$w->praxen([['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'neu@probe.example.org', 'seit' => 1], $praxis[1]]);
$neu = $w->anmelden('neu@probe.example.org', 'Nele Neu');
$neu->holen('?s=team');
pruefe($neu->hat('Bisherige Leitung hat noch Zugang', 'Carla Beispiel'), 'neue Leitung wird gefragt');
$neu->senden('?s=team', ['aktion' => 'behalten', 'id' => $cid]);
pruefe(!$neu->hat('Bisherige Leitung') && $neu->hat('Carla Beispiel'), 'behalten: fragt nicht wieder');
$w->praxen($praxis);

// ---- Grenzen je Praxis, auch nach neuem Konto
$d->tun('DELETE FROM bremse');
for ($i = 0; $i < 30; $i++) $d->versuch('thema:p2', 30, 86400);
$paul->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Noch ein Thema', 'text' => 'Mein langer Text']);
pruefe($paul->hat('keine weiteren Themen möglich', 'Mein langer Text</textarea>'), 'Themen je Praxis begrenzt, Text bleibt');
for ($i = 0; $i < 120; $i++) $d->versuch('aehnlich:' . $pid, 120, 60);
$paul->senden('?s=neu', ['aktion' => 'thema', 'suchen' => '1', 'titel' => 'Fax', 'text' => 'behalten']);
pruefe($paul->hat('Bitte einen Moment warten', 'behalten</textarea>'), 'Suche ohne Skript hat dieselbe Bremse');
$d->tun('DELETE FROM bremse');

// ---- Geschriebenes geht nicht verloren
$rettung = static fn(Browser $x): bool => $x->hat('Ihr Text (noch nicht gesendet), bitte kopieren', 'MEINTEXT &lt;b&gt;');
$felder = ['aktion' => 'antwort', 'id' => $t, 'text' => 'MEINTEXT <b>'];
$paul->holen("?t=$t");
$marke = $paul->marke();
$d->tun('UPDATE themen SET zu=1 WHERE id=?', $t);
$paul->holen("?t=$t", ['csrf' => $marke] + $felder);
pruefe($rettung($paul) && $paul->hat('Dieses Thema ist geschlossen'), 'Thema inzwischen geschlossen');
$paul->holen("?t=99999", ['csrf' => $marke, 'id' => 99999] + $felder);
pruefe($rettung($paul) && $paul->code === 404, 'Thema inzwischen gelöscht');
$d->tun('UPDATE themen SET zu=0 WHERE id=?', $t);
(new Texte($d))->neuBestaetigen();
$paul->holen("?t=$t", ['csrf' => $marke] + $felder);
pruefe($rettung($paul) && $paul->hat('Die Regeln haben sich geändert', 'Bitte bestätigen Sie zuerst die Regeln'), 'neue Regeln zu bestätigen');
$paul->holen("?t=$t", ['csrf' => $marke] + $felder, ['Sec-Fetch-Site: cross-site']);
pruefe(!$paul->hat('MEINTEXT'), 'Text einer fremden Seite wird nicht gezeigt');
$d->tun('UPDATE konten SET regeln=?', (new Texte($d))->fassung());
$paul->holen("?t=$t", ['csrf' => 'x'] + $felder);
pruefe($paul->hat('MEINTEXT &lt;b&gt;</textarea>') && !$paul->hat('bitte kopieren'), 'steht der Text im Feld, kommt kein zweiter Kasten');
$d->tun('DELETE FROM sitzungen WHERE konto=?', $pid);
$paul->holen("?t=$t", ['csrf' => $marke] + $felder);
pruefe($rettung($paul) && $paul->hat('Ihre Anmeldung ist abgelaufen', '<h2>Anmelden</h2>') && !$paul->hat('noch einmal absenden'), 'Sitzung zu Ende');
pruefe(!str_contains($w->roh(), 'MEINTEXT'), 'davon ist nichts gespeichert');
$paul = $w->anmelden('paul@vorlage.example.org', '', false);

// ---- Rückfrage: Hinweis oben, Sprung zum Feld
$paul->senden("?t=$t", ['aktion' => 'antwort', 'id' => $t, 'text' => 'Frau Müller, geb. 03.04.1961, ruft an']);
pruefe($paul->hat('Noch nicht gesendet. <a href="#pruefen">', 'id="pruefen"', '#antwort" id="antwort"'), 'Rückfrage steht auch oben, mit Sprung');

// ---- Inzwischen geantwortet
$carla->holen("?t=$t");
$paul->holen("?t=$t");
$carla->senden("?t=$t", ['aktion' => 'antwort', 'id' => $t, 'text' => 'Carla war schneller']);
$cb = $d->zahl('SELECT MAX(id) FROM beitraege');
$paul->holen('?s=konto');
$paul->holen("?t=$t", ['csrf' => $paul->marke(), 'aktion' => 'antwort', 'id' => $t, 'text' => 'Paul antwortet auch'], [], false);
pruefe(str_contains($paul->kopf, 'm=inzwischen#b' . $cb), 'Sprung zur fremden Antwort');
$paul->holen("?t=$t&m=inzwischen");
pruefe($paul->hat('neue Antworten, die Sie noch nicht gesehen haben', '<span>Neu</span>', 'Zum ersten neuen Beitrag'), 'Strich „Neu“ vor der fremden Antwort');
$paul->holen("?t=$t");
pruefe(!$paul->hat('<span>Neu</span>') && !$paul->hat('Zum ersten neuen'), 'danach gelesen');
$carla->holen("?t=$t");
$hg = new Browser($w);
$hg->holen('', ['aktion' => 'eintritt', 'marke' => Zugang::eintrittAnlegen($d)]);
$hg->senden("?t=$t", ['aktion' => 'antwort', 'id' => $t, 'text' => 'Vom Herausgeber']);
pruefe($hg->hat('<b>Praxisherz</b> <span class="tag gruen">Herausgeber</span>'), 'Herausgeber mit eigener Marke');

// ---- Passende Themen und Suche
$themen = new Themen($d);
$ich = $konten->eins($pid) + ['praxisname' => '', 'leitung' => true];
$tit = static fn(string $x): array => array_column($themen->aehnlich($x), 'titel');
$neuesThema = static function (string $titel, string $text, string $bereich = 'hilfe') use ($d, $pid): int {
    $d->tun('INSERT INTO themen (bereich, titel, such, konto, zeit, letzte_zeit) VALUES (?,?,?,?,?,?)', $bereich, $titel, Text::norm($titel), $pid, time(), time());
    $id = $d->neu();
    $d->tun('INSERT INTO beitraege (thema, konto, text, such, zeit) VALUES (?,?,?,?,?)', $id, $pid, $text, Text::norm($text), time());
    $d->tun('UPDATE themen SET letzter=? WHERE id=?', $d->neu(), $id);
    return $id;
};
$neuesThema('SMS an Patienten senden', 'Wie geht das?');
$neuesThema('Etikettendrucker: Rand zu breit', 'x');
$neuesThema("Ru\u{308}ckruf einrichten", 'x');
$alt = $neuesThema('Kartenleser am Empfang wird nicht erkannt', 'Seit gestern.');
$d->tun('UPDATE themen SET letzte_zeit=1000 WHERE id=?', $alt);
$d->schreibend(function () use ($neuesThema): void { for ($i = 0; $i < 230; $i++) $neuesThema("Thema Nummer $i", 'Steht am Empfang'); });
pruefe($tit('Fax geht nicht') === ['Fax kommt nicht an'] && $tit('SMS geht nicht raus') === ['SMS an Patienten senden'] && $tit('Faxe') === [], 'kurze Wörter: ganzes Wort');
pruefe(($tit('Kartenleser wird am Empfang nicht erkannt')[0] ?? '') === 'Kartenleser am Empfang wird nicht erkannt', 'bei vielen Themen gewinnt das passende alte');
pruefe($tit('der die das und') === [] && $tit('%*?[') === [], 'Füllwörter und Sonderzeichen');
foreach (['Etikettendrucker, Rand' => 'Etikettendrucker', 'Fax?' => 'Fax kommt', '"Fax kommt"' => 'Fax kommt', 'Rückruf' => 'einrichten', "Ru\u{308}ckruf" => 'einrichten', 'rueckruf' => 'einrichten'] as $q => $da) pruefe(str_contains($themen->liste($ich, '', '', $q, 1)[0][0]['titel'] ?? '', $da), 'Suche: ' . $q);

// ---- Blättern, Filter in der Suche, gelöschte Frage
$paul->holen('?seite=3');
preg_match_all('/href="([^"]*)"[^>]*><span class="was">/', $paul->html, $m);
$ziel = html_entity_decode($m[1][4] ?? '');
pruefe(str_contains($ziel, 'seite=3') && $paul->hat('← vorige', 'nächste →') && !$paul->hat('ältere'), 'Seite der Liste reist mit');
$paul->holen(substr($ziel, strlen('/forum/')));
pruefe(substr_count($paul->html, 'aria-current="page"') === 1 && preg_match('/class="zurueck"><a href="[^"]*seite=3"/', $paul->html) === 1, 'geöffnetes Thema bleibt links markiert, Rückweg auf dieselbe Seite');
pruefe(preg_match('/chips" aria-label="Bereiche">.*?<\/nav>/s', $paul->html, $m) === 1 && !str_contains($m[0], 'seite='), 'anderer Bereich beginnt vorn');
$paul->holen('?f=eigene&b=hilfe');
pruefe($paul->hat('name="f" value="eigene"', 'name="b" value="hilfe"'), 'Suche behält Bereich und Filter');
$frage = $neuesThema('Frage, die verschwindet', 'Bitte helfen');
$d->tun("INSERT INTO beitraege (thema, konto, text, such, zeit) VALUES (?,?,'Antwort','antwort',?)", $frage, $cid, time());
$d->tun('UPDATE themen SET letzter=? WHERE id=?', $d->neu(), $frage);
$themen->leeren($d->zahl('SELECT MIN(id) FROM beitraege WHERE thema=?', $frage), 'selbst');
$paul->holen("?t=$frage&f=offen");
pruefe($paul->hat('<h2>Gelöschtes Thema </h2>') && !str_contains(explode('id="gespraech"', $paul->html)[0], 'Gelöschtes Thema'), 'gelöschte Frage ist nicht mehr offen');
$antwort = $d->zahl('SELECT MAX(id) FROM beitraege WHERE thema=?', $t);
$d->tun('UPDATE themen SET loesung=? WHERE id=?', $antwort, $t);
$paul->holen("?t=$t");
pruefe($paul->hat('Zur Lösung</a>', '#b' . $antwort . '">Zur Lösung'), 'Weg zur Lösung');

// ---- Fristen ohne Betrieb, unlesbare Einstellungen
$c = $w->config();
$c['forum']['an'] = false;
$w->config($c);
$alt3 = static function () use ($d): void { $d->tun('DELETE FROM bremse'); $d->tun('INSERT INTO bremse (wer, zeit) VALUES (?,?)', str_repeat('b', 64), time() - 3 * 86400); $d->wertSetzen('aufgeraeumt', 0); };
$alt3();
$paul->holen('');
pruefe($paul->code === 503 && $d->zahl('SELECT COUNT(*) FROM bremse') === 0, 'ausgeschaltet: Fristen laufen beim Aufruf');
$alt3();
$dienst = 'LIZENZSERVER_TEST=1 LIZENZSERVER_DATEN=' . escapeshellarg($w->ordner . '/daten') . ' FORUM_PRAXEN=' . escapeshellarg($w->ordner . '/praxen.json') . ' FORUM_POST=' . escapeshellarg($w->ordner . '/post.txt') . ' ' . PHP_BINARY . ' ' . escapeshellarg(dirname(__DIR__) . '/forum/start.php') . ' 2>&1';
$w->post();
$b->legen('gesperrt', $pid, ['grund' => 'x']);
exec($dienst, $aus, $rc);
pruefe($rc === 0 && $aus === [] && $d->zahl('SELECT COUNT(*) FROM bremse') === 0 && $w->post() === [], 'geplante Aufgabe bei ausgeschaltetem Forum: Fristen ja, E-Mails nein');
$alt3();
rename($w->ordner . '/praxen.json', $w->ordner . '/x.json');
$gescheitert = false;
try { $d->aufraeumen($praxen, true); } catch (\RuntimeException) { $gescheitert = true; }
pruefe($gescheitert && $d->zahl('SELECT COUNT(*) FROM bremse') === 0 && $d->zahl('SELECT COUNT(*) FROM praxen WHERE weg_seit>0 AND nr=1') === 0, 'Freischaltungen nicht lesbar: Zeitfristen laufen, niemand verliert den Zugang');
file_put_contents($w->ordner . '/daten/config.php', "<?php\nreturn ['salz' => 'GEHEIMWERT' oops];\n");
$paul->holen('');
pruefe($paul->code === 503 && $paul->hat('gerade nicht erreichbar') && !$paul->hat('GEHEIMWERT') && !$paul->hat('config.php') && !$paul->hat($w->ordner), 'Tippfehler in config.php zeigt nichts');
pruefe(str_contains((string)file_get_contents($w->ordner . '/log.txt'), 'Forum (Start): ParseError in config.php') && !str_contains((string)file_get_contents($w->ordner . '/log.txt'), 'GEHEIMWERT'), 'im Protokoll nur Datei und Zeile');

$log = array_filter(file($w->ordner . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [], static fn(string $z): bool => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Forum/', $z) === 1 && !str_contains($z, 'ParseError'));
pruefe($log === [], 'keine PHP-Meldungen: ' . implode("\n", array_slice($log, 0, 8)));
schluss('Forum: Schutz');
