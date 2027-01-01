<?php
declare(strict_types=1);
// Dateien im Forum: Vorlagen anhängen, herunterladen, Rückfrage zu Patientendaten, Bilder und PDF nur nach Einschalten, Löschen, Auskunft, Bestand der ersten Fassung.
//   php lizenzserver/tests/forum-dateien.php
namespace Praxisherz\Forum;

require __DIR__ . '/forum-hilfe.php';

$w = new Webspace();
$d = $w->d;
$carla = $w->anmelden('leitung@probe.example.org', 'Carla Probe');
$paul = $w->anmelden('paul@vorlage.example.org', 'Paul Vorlage');
$bogen = static fn(string $text): string => (string)json_encode(['format' => 'praxisherz-fragebogen', 'version' => 1, 'titel' => 'Reiseberatung', 'daten' => ['fragen' => [['text' => $text]]]], JSON_UNESCAPED_UNICODE);
$thema = static function (array $dateien, array $mehr = []) use ($carla): void {
    $carla->holen('?s=neu');
    $m = $carla->marke();
    $carla->dateien = $dateien;
    $carla->holen('?s=neu', $mehr + ['csrf' => $m, 'aktion' => 'thema', 'bereich' => 'vorlagen', 'titel' => 'Bogen zum Tauschen', 'text' => 'Gern übernehmen.']);
};
$zahl = static fn(): int => $d->zahl('SELECT COUNT(*) FROM dateien');

// ---- Vorlage anhängen und herunterladen
$carla->holen('?s=neu');
pruefe($carla->hat('type="file"', 'enctype="multipart/form-data"', 'accept=".json"') && !$carla->hat('name="ungesehen"'), 'ab Werk nur Vorlagen');
$roh = $bogen('Wohin reisen Sie? Telefon, z. B. 0160123456789');
$thema([['../Reise <Bogen>' . "\u{202e}" . '.JSON', "\xEF\xBB\xBF" . $roh]]);
pruefe($carla->hat('Fragebogen, 1 KB</small>', 'class="dateien"') && $zahl() === 1, 'angehängt, Beispielnummer der mitgelieferten Bögen stört nicht');
$x = $d->eins('SELECT * FROM dateien');
$t = $d->zahl('SELECT MAX(id) FROM themen');
pruefe(preg_match('/^Reise[ -]+Bogen-?\.json$/', $x['name']) === 1, 'Name ohne Pfad und Sonderzeichen: ' . $x['name']);
pruefe($x['inhalt'] === $roh && $x['art'] === 'json', 'Inhalt unverändert, ohne BOM');
$paul->holen('');
pruefe($paul->hat('mit Datei'), 'in der Liste zu sehen');
$paul->holen('?datei=' . $x['id']);
pruefe($paul->html === $roh && str_contains($paul->kopf, 'Content-Type: application/json') && str_contains($paul->kopf, 'Content-Disposition: attachment; filename="Reise') && stripos($paul->kopf, 'nosniff') !== false
    && stripos($paul->kopf, 'no-store') !== false && substr_count(strtolower($paul->kopf), 'content-security-policy:') === 1 && str_contains($paul->kopf, 'sandbox'), 'Herunterladen: nur als Datei, nicht zwischengespeichert');
$fremd = new Browser($w);
$fremd->holen('?datei=' . $x['id']);
pruefe($fremd->draussen() && !$fremd->hat('Wohin reisen'), 'ohne Anmeldung nichts');
$paul->holen('?datei=999');
pruefe($paul->code === 404 && $paul->hat('gibt es nicht mehr'), 'fehlende Datei');
$thema([['Reise <Bogen>.JSON', "\xEF\xBB\xBF" . $roh]]);
pruefe($zahl() === 1 && $d->zahl('SELECT COUNT(*) FROM themen') === 1, 'doppelt gesendet zählt einmal');

// ---- Rückfrage: Datei bleibt dran, bestätigt gilt genau diese Datei
$antwort = static function (array $felder, array $dateien = []) use ($paul, $t): void {
    $paul->holen("?t=$t");
    $m = $paul->marke();
    $paul->dateien = $dateien;
    $paul->holen("?t=$t", $felder + ['csrf' => $m, 'aktion' => 'antwort', 'id' => (string)$t, 'text' => 'Hier meine Fassung.']);
};
$heikel = $bogen('Max Mustermann, geb. 03.04.1951');
$antwort([], [['Fassung.json', $heikel]]);
pruefe($paul->hat('Stehen hier Patientendaten?', '„Fassung.json“ sieht nach', 'name="mitinhalt[0]"', '„Fassung.json“ mitsenden') && $zahl() === 1, 'Rückfrage zur Datei, nichts gespeichert');
pruefe(!str_contains($w->roh(), 'Mustermann'), 'auch nicht in der Datenbank');
preg_match('/name="geprueft" value="([0-9a-f]{32})"/', $paul->html, $m);
$mit = ['mitname' => ['Fassung.json'], 'mitinhalt' => [base64_encode($heikel)], 'mitan' => ['1'], 'geprueft' => $m[1] ?? ''];
$antwort(['mitinhalt' => [base64_encode($bogen('Eva Beispiel, geb. 04.05.1962'))]] + $mit);
pruefe($paul->hat('Stehen hier Patientendaten?') && $zahl() === 1, 'andere Datei: Bestätigung gilt nicht');
$antwort($mit);
pruefe($zahl() === 2 && !$paul->hat('Stehen hier Patientendaten?'), 'bestätigt: gesendet');
$antwort(['text' => 'Ohne Datei', 'mitan' => []] + $mit);
pruefe($zahl() === 2, 'abgewählt geht nicht mit');
$lang = $bogen(str_repeat('Wort ', 60000) . 'Frau Erika Mustermann, geb. 03.04.1951');
pruefe(Dateien::funde(Dateien::pruefen([['name' => 'lang.json', 'inhalt' => $lang]], 'vorlagen')) !== [], 'auch in einem sehr langen Text gefunden');
pruefe(Dateien::funde([['name' => 'Befund_Müller_03.04.1951.pdf', 'texte' => []]]) !== [], 'auch im Dateinamen');

foreach (['{"geburtsdatum":"03.04.1951"}', '{"name":"Max Mustermann","geburtsdatum":"1951-04-03"}', '{"patient":{"Nachname":"Mustermann","Vorname":"Max"}}'] as $j)
    pruefe(Dateien::funde(Dateien::pruefen([['name' => 'x.json', 'inhalt' => $j]], 'vorlagen')) !== [], 'Angaben in Feldern: ' . $j);
$falsch = [];
foreach (array_merge(glob(dirname(__DIR__, 2) . '/modules/*/muster/*.json'), glob(dirname(__DIR__, 2) . '/modules/*/vorlagen/*.json')) as $f)
    if (Dateien::funde(Dateien::pruefen([['name' => 'v.json', 'inhalt' => (string)file_get_contents($f)]], 'vorlagen'))) $falsch[] = basename($f);
pruefe($falsch === [], 'mitgelieferte Vorlagen ohne Rückfrage: ' . implode(', ', $falsch));

// Vier Dateien: Meldung, nichts fällt still weg; drei angehakte von vier kommen alle an
$vier = ['mitname' => ['a.json', 'b.json', 'c.json', 'd.json'], 'mitinhalt' => array_map(base64_encode(...), ['[1]', '[2]', '[3]', '[4]'])];
$antwort($vier + ['text' => 'Vier', 'mitan' => ['1', '1', '1', '1']]);
pruefe($paul->hat('Höchstens 3 Dateien', 'Dateien noch einmal aus') && $zahl() === 2, 'vier angehakt');
$antwort($vier + ['text' => 'Drei von vier', 'mitan' => [1 => '1', 2 => '1', 3 => '1']]);
pruefe($zahl() === 5, 'drei von vier: ' . $zahl());
$d->tun("DELETE FROM dateien WHERE name IN ('b.json','c.json','d.json')");
$gross = '["' . str_repeat('x', 2_000_100) . '"]';
$antwort(['text' => 'Zwei zu große'], [['g1.json', $gross], ['g2.json', $gross]]);
pruefe($paul->hat('„g1.json“ ist zu groß', '„g2.json“ ist zu groß'), 'jede zu große Datei genannt');
$thema([['g1.json', $gross]], ['suchen' => '1']);
pruefe($carla->hat('„g1.json“ ist zu groß'), 'Meldung auch beim Suchen passender Themen');
// Dieselbe Antwort erst ohne, dann doppelt geklickt mit Datei
$vor = $d->zahl('SELECT COUNT(*) FROM beitraege');
$antwort(['text' => 'Hier der Bogen']);
foreach ([1, 2] as $_) $antwort(['text' => 'Hier der Bogen'], [['doppelt.json', '[9]']]);
pruefe($d->zahl('SELECT COUNT(*) FROM beitraege') === $vor + 2, 'Doppelklick mit Datei zählt einmal');
$d->tun("DELETE FROM dateien WHERE name='doppelt.json'");

// ---- Was nicht geht
foreach ([['x.json', '{kaputt', 'keine gültige JSON'], ['x.json', '[]', 'keine gültige JSON'], ['x.html', '<b>', 'geht nicht'], ['bild.png', 'x', 'geht nicht'], ['ohne', '{}', 'geht nicht'], ['groß.json', '["' . str_repeat('x', 2_000_100) . '"]', 'zu groß']] as [$n, $inhalt, $satz]) {
    $thema([[$n, $inhalt]], ['titel' => 'Abgelehnt ' . $n]);
    pruefe($carla->hat($satz, 'value="Abgelehnt ' . $n . '"') && $zahl() === 2, "abgelehnt, Text bleibt: $n");
}
$thema([['a.json', '[1]'], ['b.json', '[2]'], ['c.json', '[3]'], ['d.json', '[4]']]);
pruefe($carla->hat('Höchstens 3 Dateien') && $zahl() === 2, 'höchstens drei');

// ---- Bilder und PDF erst nach dem Einschalten, mit eigener Bestätigung
$stelle = static function (string $x) use ($w): void { $c = $w->config(); $c['forum']['dateien'] = $x; $w->config($c); };
$stelle('alle');
$bild = imagecreatetruecolor(40, 30);
ob_start();
imagejpeg($bild);
$jpg = (string)ob_get_clean();
$jpg = substr($jpg, 0, 2) . "\xFF\xFE" . pack('n', 2 + 14) . 'AUFNAHMEORT-XY' . substr($jpg, 2);
$thema([['Foto.jpeg', $jpg]], ['titel' => 'Bild ohne Haken']);
pruefe($carla->hat('setzen Sie den Haken', 'name="mitinhalt[0]"') && $zahl() === 2, 'Bild nur mit Bestätigung');
$thema([['Foto.jpeg', $jpg], ['Anleitung.pdf', "%PDF-1.4\n%%EOF\n"]], ['titel' => 'Bild mit Haken', 'ungesehen' => '1']);
$f = $d->eins("SELECT * FROM dateien WHERE art='jpg'");
pruefe($zahl() === 4 && $f['name'] === 'Foto.jpg' && !str_contains($f['inhalt'], 'AUFNAHMEORT') && getimagesizefromstring($f['inhalt'])[0] === 40, 'Bild neu gezeichnet, ohne Angaben zur Aufnahme');
$paul->holen('?datei=' . $f['id']);
pruefe(str_contains($paul->kopf, 'Content-Type: image/jpeg') && str_contains($paul->kopf, 'Content-Disposition: inline'), 'Bild öffnet sich');
$paul->holen('?datei=' . $d->eins("SELECT id FROM dateien WHERE art='pdf'")['id']);
pruefe(str_contains($paul->kopf, 'Content-Disposition: attachment'), 'PDF nur als Datei');
$thema([['falsch.png', $jpg]], ['titel' => 'Falsche Endung', 'ungesehen' => '1']);
pruefe($carla->hat('kein gültiges Bild'), 'Endung und Inhalt müssen passen');
// Handyfoto: Lage bleibt, alles andere fällt weg
$quer = "\xFF\xD8\xFF\xE1\x00\x22Exif\0\0II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0" . substr($jpg, 2);
$neu = Dateien::pruefen([['name' => 'hoch.jpg', 'inhalt' => $quer]], 'alle')[0]['inhalt'];
$h = fopen('php://memory', 'w+b');
fwrite($h, $neu);
rewind($h);
pruefe((@exif_read_data($h)['Orientation'] ?? 0) === 6 && !str_contains($neu, 'AUFNAHMEORT') && imagecreatefromstring($neu) !== false, 'Ausrichtung bleibt');
$stelle('aus');
$carla->holen('?s=neu');
pruefe(!$carla->hat('type="file"'), 'ausgeschaltet: kein Feld');
$thema([['x.json', '[1]']], ['titel' => 'Trotzdem']);
pruefe($carla->hat('sind im Forum ausgeschaltet') && $zahl() === 4, 'ausgeschaltet: auch nicht am Feld vorbei');
$stelle('vorlagen');

// ---- Ändern: Datei weg, andere dazu; fremde nie
$b = $d->eins('SELECT * FROM beitraege WHERE thema=? ORDER BY id', $t);
$fremde = $d->zahl('SELECT id FROM dateien WHERE beitrag<>? LIMIT 1', $b['id']);
$carla->holen('?s=beitrag&id=' . $b['id']);
pruefe($carla->hat('name="weg[]" value="' . $x['id'] . '"'), 'Datei beim Ändern abwählbar');
preg_match('/name="stand" value="(\d+)"/', $carla->html, $m);
$marke = $carla->marke();
$carla->dateien = [['Neu.json', $bogen('Neue Fassung')]];
$carla->holen('?s=beitrag&id=' . $b['id'], ['csrf' => $marke, 'aktion' => 'aendern', 'id' => $b['id'], 'stand' => $m[1] ?? '0', 'titel' => 'Bogen zum Tauschen', 'text' => 'Neue Fassung.', 'weg' => [(string)$x['id'], (string)$fremde]]);
pruefe(array_column((new Dateien($d))->zu([(int)$b['id']])[(int)$b['id']] ?? [], 'name') === ['Neu.json'] && $d->eins('SELECT 1 FROM dateien WHERE id=?', $fremde) !== null, 'ersetzt; fremde Datei bleibt');

// ---- Auskunft, Export, Löschen
$carla->senden('?s=konto', ['aktion' => 'daten']);
$j = json_decode($carla->html, true);
pruefe(in_array('Neu.json', array_column($j['dateien'] ?? [], 'name'), true) && !in_array('Fassung.json', array_column($j['dateien'], 'name'), true) && str_contains((string)base64_decode(array_column($j['dateien'], 'inhalt_base64', 'name')['Neu.json'] ?? ''), 'Neue Fassung'), 'Auskunft mit eigenen Dateien');
$e = $d->export();
pruefe(str_contains($e, 'Neu.json') && !str_contains($e, base64_encode('Neue Fassung')) && json_decode($e) !== null, 'Export nennt Dateien');
$pb = $d->eins("SELECT b.id FROM beitraege b JOIN dateien d ON d.beitrag=b.id WHERE d.name='Fassung.json'")['id'];
$paul->holen("?t=$t");
$paul->holen("?t=$t", ['csrf' => $paul->marke(), 'aktion' => 'loeschen', 'id' => (string)$pb]);
pruefe($d->eins("SELECT 1 FROM dateien WHERE name='Fassung.json'") === null && !str_contains($w->roh(), 'Mustermann'), 'mit dem Beitrag gelöscht, auch in der Datenbank');
$carla->senden('?s=konto', ['aktion' => 'konto-weg', 'beitraege' => 'entfernen']);
pruefe($zahl() === 0, 'Konto mit Texten weg: Dateien auch');

// ---- Grenzen: insgesamt und je Tag
$paul->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Zum Zählen', 'text' => 'x']);
$pb = $d->zahl('SELECT MAX(id) FROM beitraege');
$wer = $d->eins('SELECT * FROM konten WHERE id=(SELECT konto FROM beitraege WHERE id=?)', $pb);
$voll = '';
$d->tun('DELETE FROM bremse');
for ($i = 0; $i < 25 && $voll === ''; $i++) {
    try { $d->schreibend(static function () use ($d, $wer, $pb, $i): void { $d->tun('DELETE FROM dateien'); (new Dateien($d))->anhaengen($wer, $pb, Dateien::pruefen([['name' => 'a.json', 'inhalt' => "[$i]"]], 'vorlagen')); }); } catch (\RuntimeException $f) { $voll = $f->getMessage(); }
}
pruefe($i === 21 && str_contains($voll, 'Heute'), 'höchstens 20 Dateien je Tag: ' . $i);
$d->tun('DELETE FROM bremse');
$d->tun('UPDATE dateien SET groesse=?', Dateien::GESAMT);
$d->dateiAnlegen(1, 'voll.json', 'json', '', 'x', 'x');
$d->tun('UPDATE dateien SET groesse=?', Dateien::GESAMT);
try { $d->schreibend(static fn() => (new Dateien($d))->anhaengen($wer, $d->zahl('SELECT MAX(id) FROM beitraege') + 1, Dateien::pruefen([['name' => 'a.json', 'inhalt' => '[7]']], 'vorlagen'))); $voll = ''; } catch (\RuntimeException $f) { $voll = $f->getMessage(); }
pruefe(str_contains($voll, 'Platz'), 'Platz ist begrenzt');

// ---- Zu groß für den Webspace: Meldung statt leerer Seite
$paul->dateien = [['riesig.json', str_repeat('x', 9_000_000)]];
$paul->holen('?s=neu', ['aktion' => 'thema']);
pruefe($paul->code === 413 && $paul->hat('Die Dateien waren zu groß'), 'größer als das Formular: ' . $paul->code);

// ---- Datei der ersten Fassung bekommt die Tabelle dazu, Beiträge bleiben
$alt = $w->ordner . '/alt.sqlite';
$a = new Daten($alt, str_repeat('s', 32));
$a->tun("INSERT INTO beitraege (thema, konto, text, such, zeit) VALUES (1,1,'Bestand','bestand',1)");
$a->tun('DROP TABLE dateien');
$a->tun('PRAGMA user_version=1');
unset($a);
$a = new Daten($alt, str_repeat('s', 32));
pruefe($a->zahl('PRAGMA user_version') === 4 && $a->zahl('SELECT COUNT(*) FROM dateien') === 0 && $a->eins('SELECT text FROM beitraege')['text'] === 'Bestand', 'Bestand übernommen');

// ---- Fassung 2 mit einer Stimme je Praxis: Stimmen bleiben, gelten danach je Person
$a->tun('DROP TABLE stimmen');
$a->tun('CREATE TABLE stimmen (thema INTEGER NOT NULL, praxis INTEGER NOT NULL, konto INTEGER NOT NULL, PRIMARY KEY (thema, praxis))');
$a->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (1,1,5),(1,2,0),(2,1,5)');
$a->tun('PRAGMA user_version=2');
unset($a);
$a = new Daten($alt, str_repeat('s', 32));
$a->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (1,1,6),(1,2,0)');
$doppelt = false;
try { $a->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (1,1,5)'); } catch (\PDOException) { $doppelt = true; }
pruefe($a->zahl('PRAGMA user_version') === 4 && $a->zahl('SELECT COUNT(*) FROM stimmen') === 5 && $doppelt, 'Stimmen übernommen, je Person');

// Sicherung: beim Ausgeben liegt keine Kopie mehr im Ordner
$d->sicherung(static function ($h) use ($w): void { pruefe(glob($w->ordner . '/daten/forum-sicherung-*') === [] && fread($h, 15) === 'SQLite format 3', 'Sicherung ohne Rest'); });

$log = array_filter(file($w->ordner . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [], static fn(string $z): bool => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Forum/', $z) === 1 && !str_contains($z, 'POST Content-Length'));
pruefe($log === [], 'keine PHP-Meldungen: ' . implode("\n", array_slice($log, 0, 8)));
schluss('Forum: Dateien');
