<?php
declare(strict_types=1);
// Modul Dokumente: alle Anhänge einer KIM-Nachricht übernehmen – lesbar machen (Word, OpenDocument, RTF, TIFF, Arztbrief als XML …), Originale als Beilagen,
// gemeinsame Kennung, Virenprüfung, Löschen. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Ansicht, Auskunft, Beilagen, Dokumente, Faxen, Post, Speicher, Verarbeitung, Virenscan};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '' || !is_executable('/usr/bin/qpdf') || !is_executable('/usr/bin/pdftotext')) { echo "dokumente: Anhänge übersprungen (python3, qpdf oder pdftotext fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-anhaenge-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'f'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/austausch-telefon";
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
Post::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
Beilagen::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/umwandeln.py'];
Ansicht::$csrf = 'x';
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'admin' => true, 'fax' => false];
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });

// ---- Umwandeln ------------------------------------------------------------------------------------------------------
$zip = static function (array $dateien) use ($dir): string {
    $f = "$dir/f/z.zip"; @unlink($f);
    $z = new ZipArchive();
    $z->open($f, ZipArchive::CREATE);
    foreach ($dateien as $n => $i) $z->addFromString($n, $i);
    $z->close();
    return (string)file_get_contents($f);
};
/** [art, Text der PDF, Seiten] */
$um = static function (string $inhalt, string $name, string $typ = '') use ($dir): array {
    file_put_contents("$dir/f/a.bin", $inhalt);
    [$pdf, $art] = Beilagen::umwandeln("$dir/f/a.bin", $name, $typ);
    file_put_contents("$dir/f/e.pdf", $pdf);
    check(!is_file("$dir/f/a.bin.pdf") && file_get_contents("$dir/f/a.bin") === $inhalt, "$name: nichts bleibt liegen, das Original ist unverändert");
    return [$art, (string)preg_replace('/\s+/u', ' ', Verarbeitung::text("$dir/f/e.pdf")), Verarbeitung::seitenZahl("$dir/f/e.pdf")];
};
$w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"';
$abs = static fn(string $t): string => "<w:p><w:r><w:t>$t</w:t></w:r></w:p>";
$docx = $zip(['word/document.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><w:document $w><w:body>" . $abs('Befund für Max Mustermann: Kalium ≥ 4,1, Größe 1 ½') . '<w:tbl><w:tr><w:tc>' . $abs('Natrium') . '</w:tc><w:tc><w:tbl><w:tr><w:tc>'
    . $abs('innen') . '</w:tc></w:tr></w:tbl></w:tc></w:tr></w:tbl><w:p><w:del><w:r><w:delText>gestrichen</w:delText></w:r></w:del><mc:AlternateContent><mc:Choice><w:r><w:t>Textfeld</w:t></w:r></mc:Choice><mc:Fallback><w:r><w:t>Textfeld</w:t></w:r></mc:Fallback></mc:AlternateContent></w:p></w:body></w:document>',
    'word/header1.xml' => "<w:hdr $w>" . $abs('Klinikum Beispielstadt') . '</w:hdr>', 'word/media/bild1.png' => 'x']);
[$art, $t] = $um($docx, 'Befund.docx');
check($art === 'text' && str_contains($t, 'Vereinfachte Darstellung von „Befund.docx“. Maßgeblich ist das Original. Bilder oder eingebettete Objekte fehlen hier.'), "Word: Hinweis oben: $t");
check(str_contains($t, 'Klinikum Beispielstadt') && str_contains($t, 'Kalium >= 4,1, Größe 1 ½') && str_contains($t, 'Natrium | innen') && substr_count($t, 'innen') === 1 && substr_count($t, 'Textfeld') === 1 && !str_contains($t, 'gestrichen'), "Word: Kopfzeile, Text, Tabelle, nichts doppelt, Gelöschtes fehlt: $t");
$o = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"';
[$art, $t] = $um($zip(['mimetype' => 'application/vnd.oasis.opendocument.text', 'content.xml' => "<office:document-content $o><office:body><office:text><text:h>Bericht</text:h><text:p>Blutdruck <text:span>130/80</text:span> mmHg</text:p>"
    . '<table:table><table:table-row><table:table-cell><text:p>CRP</text:p></table:table-cell><table:table-cell><text:p>3</text:p></table:table-cell></table:table-row></table:table></office:text></office:body></office:document-content>']), 'b.odt');
check($art === 'text' && str_contains($t, 'Bericht Blutdruck 130/80 mmHg CRP | 3') && !str_contains($t, 'Bilder'), "OpenDocument: $t");
[$art, $t] = $um("{\\rtf1\\ansi\\ansicpg1252{\\fonttbl{\\f0 Arial;}}{\\*\\generator x;}Gr\\'fc\\'dfe \\u8805 ?5\\par Zweite \\{Zeile\\}{\\pict 89504e}\\par}", 'b.rtf');
check($art === 'text' && str_contains($t, 'Grüße >=5 Zweite {Zeile}') && !str_contains($t, 'Arial') && !str_contains($t, '8950') && str_contains($t, 'Bilder'), "RTF: $t");
[$art, $t] = $um("{\\rtf1 Brief im alten Namen\\par}", 'brief.doc');
check($art === 'text' && str_contains($t, 'Brief im alten Namen'), '.doc, das in Wahrheit RTF ist, wird gelesen');
[$art, $t] = $um('<html><head><title>x</title><script>alert(1)</script></head><body><h1>Labor</h1><table><tr><td>TSH</td><td>1,2</td></tr></table><img src="http://192.0.2.1/x.png"></body></html>', 'labor.html', 'text/html');
check($art === 'text' && str_contains($t, 'Labor TSH | 1,2') && !str_contains($t, 'alert') && str_contains($t, 'Bilder'), "HTML: $t");
[$art, $t] = $um("Wert;Einheit\r\n" . mb_convert_encoding("5,1;µmol für Łukasz", 'UTF-8') . "\r\n日", 'werte.csv', 'text/csv');
check($art === 'text' && str_contains($t, 'Wert;Einheit 5,1;µmol für Lukasz') && str_contains($t, 'Einzelne Zeichen sind hier nur als „?“ dargestellt'), "CSV: $t");
// Textfeld lesen, Gelöschtes weglassen, Durchgestrichenes und Verborgenes kennzeichnen: nie wie eine gültige Verordnung zeigen
[$art, $t] = $um("{\\rtf1\\ansi Anfang\\par{\\shp{\\*\\shpinst\\shpleft0{\\sp{\\sn x}{\\sv 7}}{\\shptxt Marcumar absetzen\\par}}{\\shprslt{\\do Marcumar absetzen}}}{\\deleted Geloeschtes} {\\strike ASS }{\\strike 100}{\\strike0  bleibt} {\\v versteckt} Ende\\par}", 'feld.rtf');
check(substr_count($t, 'Marcumar absetzen') === 1 && !str_contains($t, 'Geloeschtes') && str_contains($t, '[gestrichen: ASS 100] bleibt') && str_contains($t, '[verborgen: versteckt] Ende') && !str_contains($t, 'sv 7'), "RTF: Textfeld, Gelöschtes, Gestrichenes: $t");
$lauf = static fn(string $t, string $rpr): string => "<w:r><w:rPr>$rpr</w:rPr><w:t xml:space=\"preserve\">$t</w:t></w:r>";
[$art, $t] = $um($zip(['word/document.xml' => "<w:document $w><w:body><w:p>" . $lauf('Marcumar ', '<w:strike/>') . $lauf('1-0-0', '<w:strike w:val="true"/>') . $lauf(' ASS 100', '<w:strike w:val="0"/>') . '</w:p></w:body></w:document>']), 's.docx');
check(str_contains($t, '[gestrichen: Marcumar 1-0-0] ASS 100'), "Word, durchgestrichen: $t");
$os = 'xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"';
[$art, $t] = $um($zip(['mimetype' => 'application/vnd.oasis.opendocument.text', 'content.xml' => "<office:document-content $o $os><office:automatic-styles><style:style style:name=\"T1\"><style:text-properties style:text-line-through-style=\"solid\"/></style:style></office:automatic-styles>"
    . '<office:body><office:text><text:p>Jetzt <text:span text:style-name="T1">Marcumar</text:span> ASS</text:p></office:text></office:body></office:document-content>']), 's.odt');
check(str_contains($t, 'Jetzt [gestrichen: Marcumar] ASS'), "OpenDocument, durchgestrichen: $t");
[$art, $t] = $um('<html><head><title>x</title><body><p><s>Marcumar</s> ASS [1]</p></body></html>', 's.html');
check(str_contains($t, '[gestrichen: Marcumar] ASS [1]'), "HTML, durchgestrichen und ohne </head>: $t");
// Viele leere Zellen: früher endlose Rechenzeit, dann nur ein Deckblatt
$t0 = microtime(true);
[$art, $t] = $um($zip(['word/document.xml' => "<w:document $w><w:body><w:tbl><w:tr><w:tc>" . $abs('Mo') . '</w:tc>' . str_repeat('<w:tc>' . $abs('') . '</w:tc>', 40) . '<w:tc>' . $abs('x') . '</w:tc></w:tr></w:tbl></w:body></w:document>']), 'plan.docx');
check($art === 'text' && preg_match("/Mo [| ]{60,}x/", $t) === 1 && $um('Mo' . str_repeat(' | ', 40) . "\nDi", 'plan.csv')[0] === 'text' && microtime(true) - $t0 < 5, "40 leere Zellen: $art $t");
[$art, $t] = $um('BMI 31, Gewicht 92 kg', 'bmi.txt');
check($art === 'text' && str_contains($t, 'BMI 31, Gewicht 92 kg'), 'Text, der mit „BM“ beginnt, ist kein Bild');
$cda = static fn(string $koerper, string $vorn = ''): string => '<?xml version="1.0" encoding="UTF-8"?>' . $vorn . '<ClinicalDocument xmlns="urn:hl7-org:v3"><title>Arztbrief Kardiologie</title><effectiveTime value="20261210"/><recordTarget><patientRole><patient><name><given>Max</given><family>Mustermann</family></name><birthTime value="19500201"/></patient></patientRole></recordTarget>'
    . '<author><assignedAuthor><representedOrganization><name>Praxis Beispiel</name></representedOrganization></assignedAuthor></author><component>' . $koerper . '</component></ClinicalDocument>';
$abschnitt = '<structuredBody><component><section><title>Diagnosen</title><text><paragraph>Herzinsuffizienz</paragraph><list><item>NYHA II</item></list></text></section></component></structuredBody>';
[$art, $t] = $um($cda($abschnitt), 'brief.xml', 'application/xml');
check($art === 'text' && str_contains($t, 'Patient: Max Mustermann') && str_contains($t, 'Geburtsdatum: 01.02.1950') && str_contains($t, 'DIAGNOSEN Herzinsuffizienz') && str_contains($t, '- NYHA II') && str_contains($t, 'Absender: Praxis Beispiel'), "Arztbrief als XML: $t");
$pdfA = dk_text_pdf([['Entlassbrief', 'Patient: Max Mustermann, geb. 01.02.1950']]);
check($um($cda('<nonXMLBody><text mediaType="application/pdf" representation="B64">' . base64_encode($pdfA) . '</text></nonXMLBody>'), 'brief.xml')[0] === 'bild' && file_get_contents("$dir/f/e.pdf") === $pdfA, 'PDF im Arztbrief (XML) wird herausgeholt');
check($um("\r\n" . $pdfA, 'x.dat')[0] === 'pdf' && file_get_contents("$dir/f/e.pdf") === $pdfA, 'PDF nach einer Leerzeile');

// Nicht lesbar oder böse: Deckblatt, nie ein Fehler, nie fremde Inhalte
file_put_contents("$dir/f/geheim.txt", 'GEHEIMWERT');
$xxe = '<!DOCTYPE x [<!ENTITY a SYSTEM "file://' . $dir . '/f/geheim.txt">]>';
$z = $zip(['a.pdf' => $pdfA]);
foreach (['zip' => [$z, 'befunde.zip'], 'kaputt' => ["PK\x03\x04xx", 'kaputt.docx'], 'xxe' => [$cda(str_replace('Herz', '&a;', $abschnitt), $xxe), 'xxe.xml'], 'xxe16' => [mb_convert_encoding(str_replace('UTF-8', 'UTF-16', "\u{FEFF}" . $cda(str_replace('Herz', '&a;', $abschnitt), $xxe)), 'UTF-16LE', 'UTF-8'), 'xxe.xml'],
    'xxeword' => [$zip(['word/document.xml' => $xxe . "<w:document $w><w:body>" . $abs('&a;') . '</w:body></w:document>']), 'xxe.docx'], 'bombe' => [$zip(['word/document.xml' => "<w:document $w>" . str_repeat(' ', 30_000_000) . '</w:document>']), 'bombe.docx'],
    'tief' => [$zip(['word/document.xml' => "<w:document $w>" . str_repeat('<w:p>', 50000) . str_repeat('</w:p>', 50000) . '</w:document>']), 'tief.docx'], 'tiff' => ["II*\0" . str_repeat('y', 50), 'scan.tif'], 'doc' => ["\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" . str_repeat("\0", 600), 'alt.doc'],
    'jpg' => ["\xff\xd8\xff" . str_repeat('x', 500), 'bild.jpg'], 'leer' => ['   ', 'leer.txt'], 'exe' => ['MZ' . str_repeat("\0", 99), 'programm.exe']] as $was => [$inhalt, $name]) {
    [$art, $t, $n] = $um($inhalt, $name);
    check($art === 'deckblatt' && $n === 1 && str_contains($t, "Anhang: $name") && str_contains($t, 'lässt sich hier nicht anzeigen. Original herunterladen.') && !str_contains($t, 'GEHEIM'), "$was: Deckblatt, $art: $t");
}
check(str_contains($t, 'können Schadsoftware enthalten'), 'Programm: Warnung auf dem Deckblatt');
// Hängt das Programm oder ist die Zeit der Nachricht aufgebraucht: Deckblatt
$echt = Beilagen::$programm;
file_put_contents("$dir/f/a.bin", 'Text'); $t0 = microtime(true);
Beilagen::$programm = ['/bin/sh', '-c', 'exec sleep 20'];
check(Beilagen::umwandeln("$dir/f/a.bin", 'a.txt', '', 1)[1] === 'deckblatt' && microtime(true) - $t0 < 5 && Beilagen::umwandeln("$dir/f/a.bin", 'a.txt', '', 0)[1] === 'deckblatt', 'Zeitgrenze');
Beilagen::$programm = $echt;
[$art, $t, $n] = $um(str_repeat("Zeile\n", 5000), 'lang.txt');
check($art === 'text' && $n <= 30 && str_contains($t, 'Der Text ist hier gekürzt.') && str_contains($t, 'Hier gekürzt. Alles Weitere steht im Original.'), "langer Text: gekürzt und so genannt, $n Seiten");

// TIFF mit zwei Seiten, Faxauflösung 204 × 98 (ohne Bibliothek von Hand gebaut)
$tif = static function (): string {
    $b = 1728; $h = 1078; $zeile = intdiv($b, 8);
    $roh = "II*\0" . pack('V', 8);
    for ($i = 0; $i < 2; $i++) {
        $ort = strlen($roh); $ab = $ort + 2 + 11 * 12 + 4; $bild = str_repeat(str_repeat($i ? "\xF0" : "\xFF", $zeile), $h);
        $e = [[256, 4, 1, $b], [257, 4, 1, $h], [258, 3, 1, 1], [259, 3, 1, 1], [262, 3, 1, 1], [273, 4, 1, $ab + 16], [278, 4, 1, $h], [279, 4, 1, strlen($bild)], [282, 5, 1, $ab], [283, 5, 1, $ab + 8], [296, 3, 1, 2]];
        $roh .= pack('v', count($e));
        foreach ($e as [$tag, $typ, $n, $wert]) $roh .= pack('vvVV', $tag, $typ, $n, $wert);
        $roh .= pack('V', $i ? 0 : $ab + 16 + strlen($bild)) . pack('VVVV', 204, 1, 98, 1) . $bild;
    }
    return $roh;
};
exec(escapeshellarg($python) . ' -I -c "import PIL.Image" 2>/dev/null', $x, $ohnePil);
if ($ohnePil === 0) {
    [$art, , $n] = $um($tif(), 'scan.tif');
    check($art === 'bild' && $n === 2 && abs(Verarbeitung::seitenGroesse("$dir/f/e.pdf", 1)[0] - 610) <= 1 && abs(Verarbeitung::seitenGroesse("$dir/f/e.pdf", 1)[1] - 792) <= 1, "TIFF: beide Seiten, Größe aus der Auflösung ($art, $n)");
} else echo "dokumente: TIFF übersprungen (python3-pil fehlt)\n";

// ---- Abruf einer KIM-Nachricht mit vielen Anhängen ------------------------------------------------------------------------
file_put_contents("$dir/brief.pdf", $pdfA);
$nutzer = 'praxis.beispiel@kv.dox.kim.telematik#mail.kv.dox.kim.telematik:995#Mandant1#Praxisherz#Platz1';
$server = proc_open([$python, '-B', __DIR__ . '/post-server.py', "$dir/brief.pdf", $nutzer, "$dir/brief.pdf"], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr);
$port = (int)trim((string)fgets($rohr[1]));
check($port > 0, 'Testserver läuft');
register_shutdown_function(static function () use ($server, $rohr) { @fclose($rohr[0]); @proc_terminate($server); });
$sagen = static function (string $b) use ($rohr): array { fwrite($rohr[0], $b . "\n"); return explode(' ', trim((string)fgets($rohr[1]))); };
$eml = static function (string $uid, array $anhaenge, string $dienst = 'Arztbrief;VHitG-Versand;V1.2') use ($dir, $sagen): void {
    $m = "From: erika.beispiel@example.org\r\nSubject: Befunde $uid\r\nDate: Fri, 11 Dec 2026 10:15:00 +0100\r\nX-KIM-Dienstkennung: $dienst\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=grenze\r\n\r\n--grenze\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nAnbei die Befunde.\r\n";
    foreach ($anhaenge as [$name, $inhalt, $typ]) $m .= "--grenze\r\nContent-Type: $typ\r\nContent-Disposition: attachment; filename=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($inhalt));
    file_put_contents("$dir/f/$uid.eml", $m . "--grenze--\r\n");
    $sagen("eml $uid $dir/f/$uid.eml");
};
$id = '0a0b0c0d';
$postfach = ['id' => $id, 'art' => 'kim', 'adresse' => 'praxis.beispiel@kv.dox.kim.telematik', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Platz1',
    'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => $port, 'sicher' => 'ohne', 'alles' => true];
dk_postfaecher("$dir/verbindungen/dokumente.json", [$postfach]);
$holen = static function () use ($k): array {
    $alle = json_decode(Speicher::wert('post', '[]'), true) ?: [];
    foreach ($alle as &$q) if (!empty($q['stand'])) $q['stand']['zeit'] = time() - 3600;
    unset($q);
    if ($alle) Speicher::setzen('post', (string)json_encode($alle));
    return Post::lauf($k);
};
$merk = static fn(string $uid): string => (string)Speicher::pdo()->query("SELECT stand FROM post_gesehen WHERE kennung = '$uid'")->fetchColumn();
$von = static function (string $uid): array {
    $s = Speicher::pdo()->query("SELECT DISTINCT d.* FROM dokumente d JOIN verlauf v ON v.dokument = d.id WHERE v.text LIKE 'Betreff der Nachricht: „Befunde {$uid}“%' ORDER BY d.id");
    return $s->fetchAll();
};
$namen = static fn(array $d): array => array_column(Beilagen::liste((int)$d['id']), 'art', 'name');
$sagen('eml alt1 /dev/null');
$eml('m1', [['brief.pdf', $pdfA, 'application/pdf'], ['brief.xml', $cda($abschnitt), 'application/xml'], ['brief.pdf.p7s', "0\x82sig", 'application/pkcs7-signature'], ['Labor Max Mustermann.docx', $docx, 'application/octet-stream'],
    ['noch einmal.docx', $docx, 'application/octet-stream'], ['werte.zip', $z, 'application/zip']]);
Post::abgleichen();
[$neu, $fehler] = $holen();
$d = $von('m1');
check([$neu, $fehler] === [3, 0] && count($d) === 3, 'PDF, Word und ZIP je ein Dokument, die doppelte Datei nur einmal: ' . json_encode([$neu, $fehler, count($d)]));
check(preg_match('/^[0-9a-f]{16}$/D', $d[0]['nachricht']) === 1 && count(array_unique(array_column($d, 'nachricht'))) === 1, 'gemeinsame Kennung');
check($namen($d[0]) === ['brief.xml' => 'beiwerk', 'brief.pdf.p7s' => 'beiwerk'] && $namen($d[1]) === ['Labor Max Mustermann.docx' => 'original'] && $namen($d[2]) === ['werte.zip' => 'original'], 'Beiwerk am ersten Dokument, Originale an ihrem');
check(file_get_contents(Beilagen::pfad(Beilagen::liste((int)$d[1]['id'])[0])) === $docx && (fileperms(Beilagen::pfad(Beilagen::liste((int)$d[1]['id'])[0])) & 0777) === 0600, 'Original unverändert, nur für das Modul lesbar');
check(!in_array('m1', $sagen('zahl'), true) && $merk('m1') === '', 'vollständig übernommen und im Postfach gelöscht, auch mit XML, Signatur und Word');
check(json_decode($d[2]['vorgabe'], true)['patient']['nachname'] === 'Mustermann' && json_decode($d[2]['vorgabe'], true)['text'] === 'Anbei die Befunde.', 'Angaben des Arztbriefs und Text der Nachricht an jedem Dokument');

// Gleicher Name und gleiche Größe, anderer Inhalt: kein „doppelt“
$z2 = $z; $z2[strlen($z2) - 30] = 'Q';
$eml('m2', [['werte.zip', $z2, 'application/zip']]);
check($holen() === [1, 0] && $von('m2')[0]['nachricht'] === '' && !in_array('m2', $sagen('zahl'), true), 'andere Datei gleichen Namens: eigenes Dokument, einzeln ohne Kennung');
// Dasselbe noch einmal: kein zweites Dokument, keine zweite Beilage; ein neues Dokument gehört nicht zur alten Nachricht
$eml('m3', [['Labor Max Mustermann.docx', $docx, 'application/octet-stream'], ['neu.txt', 'Neuer Befund', 'text/plain']]);
check($holen() === [1, 0] && count(Beilagen::liste((int)$d[1]['id'])) === 1 && $von('m3')[0]['nachricht'] === '' && Dokumente::eins((int)$d[1]['id'])['nachricht'] === $d[0]['nachricht'], 'noch einmal eingegangen: Gruppen vermischen sich nicht');

// Abbruch nach dem ersten Dokument: Der zweite Versuch ergänzt, was fehlt, mit derselben Kennung
$eml('m4', [['eins.txt', 'Erster Befund', 'text/plain'], ['zwei.txt', 'Zweiter Befund', 'text/plain']]);
Speicher::pdo()->exec("CREATE TRIGGER bruch BEFORE INSERT ON beilagen WHEN NEW.name = 'zwei.txt' BEGIN SELECT RAISE(ABORT, 'Test'); END");
$vorher = count(glob("$dir/daten/beilagen/*"));
$holen();
check($merk('m4') === 'versuch' && in_array('m4', $sagen('zahl'), true) && count(glob("$dir/daten/beilagen/*")) === $vorher + 1, 'Fehler beim Ablegen: gemerkt, nichts gelöscht, keine verwaiste Datei');
Speicher::pdo()->exec('DROP TRIGGER bruch');
$holen();
$m4 = $von('m4');
check(count($m4) === 2 && $m4[0]['nachricht'] !== '' && $m4[0]['nachricht'] === $m4[1]['nachricht'] && $namen($m4[1]) === ['zwei.txt' => 'original'] && !in_array('m4', $sagen('zahl'), true), 'zweiter Versuch: beide da, gemeinsame Kennung, Nachricht gelöscht');

// Virus in einem Anhang: nur dieser fehlt, eigener Stand, die Nachricht bleibt
file_put_contents("$dir/pruefer.sh", "#!/bin/sh\ngrep -q SCHADCODE \"\$1\" && exit 1\nexit 0\n");
Virenscan::$programm = ['/bin/sh', "$dir/pruefer.sh"];
$eml('m5', [['gut.txt', 'Guter Befund', 'text/plain'], ['rechnung.docm', 'SCHADCODE', 'application/octet-stream']]);
check($holen() === [1, 0] && $merk('m5') === 'virus' && in_array('m5', $sagen('zahl'), true), 'Virus: eigener Stand, Nachricht bleibt: ' . $merk('m5'));
check(str_contains(implode('|', array_column(Dokumente::verlauf((int)$von('m5')[0]['id']), 'text')), 'enthielt Schadsoftware') && Post::unvollstaendig() === [$id => 1] && Post::ansehenText(Post::ansehen()[$id]) === ['1 Nachricht mit Schadsoftware im Anhang'], 'steht am Dokument und im Hinweis');
$eml('m6', [['brief2.pdf', $pdfA . '%2', 'application/pdf'], ['brief2.p7s', 'SCHADCODE', 'application/pkcs7-signature']]);
check($holen() === [1, 0] && $merk('m6') === 'virus' && Beilagen::liste((int)$von('m6')[0]['id']) === [], 'auch Beiwerk wird geprüft');
foreach (glob("$dir/daten/{dateien,beilagen}/*", GLOB_BRACE) as $f) check(!str_contains((string)file_get_contents($f), 'SCHADCODE'), 'Befallenes liegt nirgends');
Virenscan::$programm = null;

// ---- Anzeige und Herunterladen ---------------------------------------------------------------------------------------------
$html = Beilagen::ansicht(Dokumente::eins((int)$d[1]['id']));
$b = Beilagen::liste((int)$d[1]['id'])[0];
check(str_contains($html, 'href="/dokumente/original/' . $b['id'] . '"') && str_contains($html, 'Labor Max Mustermann.docx') && !str_contains($html, 'Schadsoftware') && !str_contains($html, 'style='), "Liste der Originale: $html");
check(str_contains(Beilagen::ansicht(Dokumente::eins((int)$d[2]['id'])), 'mit Vorsicht öffnen') && str_contains(Beilagen::ansicht($d[0]), '2 Originale') && Beilagen::ansicht(['id' => 999]) === '', 'ZIP mit Warnung, mehrere, keine');
check(Beilagen::ladename($b) === 'Original-' . $b['id'] . '.docx', 'kein Name des Patienten im Dateinamen');
$rufen = static function (string $adresse, string $rechte, string $methode = 'GET') use ($dir): array {
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', 'register_shutdown_function(function () { fwrite(STDERR, (string)http_response_code()); }); require $argv[1];', dirname(__DIR__) . '/public/index.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla', 'PRAXISHERZ_ROLLE' => 'user', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_PFAD' => '/dokumente',
            'REQUEST_URI' => '/dokumente' . $adresse, 'REQUEST_METHOD' => $methode, 'PATH' => (string)getenv('PATH')]);
    $aus = [(string)stream_get_contents($r[1]), (string)stream_get_contents($r[2])];
    proc_close($p);
    return $aus;
};
check($rufen('/original/' . $b['id'], 'eingang')[0] === $docx, 'Herunterladen liefert das Original');
check(!str_contains($rufen('/original/' . $b['id'], 'fax')[0], 'PK') && $rufen('/original/' . $b['id'], 'eingang', 'POST')[0] === '' && $rufen('/original/9999', 'eingang')[0] === 'Datei nicht gefunden.', 'ohne Recht, mit POST oder unbekannter Nummer nichts');
$quelle = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
$block = substr($quelle, (int)strpos($quelle, "'#^/original/"), 1100);
check(str_contains($block, 'application/octet-stream') && str_contains($block, 'attachment; filename') && str_contains($quelle, 'X-Content-Type-Options: nosniff'), 'nur als Anhang, nosniff');

// ---- Anhängen, Platzbedarf, Löschen --------------------------------------------------------------------------------------------
$pfad = Beilagen::pfad($b);
foreach ([$d[0], $d[1]] as $x) Dokumente::setzen((int)$x['id'], ['status' => 'offen', 'seiten' => 1]);
Verarbeitung::anhaengen((int)$d[0]['id'], (int)$d[1]['id'], 'Anna Muster');
check(isset($namen($d[0])['Labor Max Mustermann.docx']), 'angehängt: Das Original kommt mit');
check(array_sum(array_column(iterator_to_array(Dokumente::posten('papierkorb')), 1)) > strlen($docx) + 1000, 'Platzbedarf zählt die Originale mit');
Dokumente::loeschen((int)$d[1]['id']);
check(!is_file($pfad) && Beilagen::eine((int)$b['id']) === null && is_file(Beilagen::pfad(Beilagen::liste((int)$d[0]['id'])[0])), 'endgültig gelöscht: Original weg, die Kopie am anderen Dokument bleibt');
$b3 = Beilagen::liste((int)$d[2]['id'])[0];
Speicher::pdo()->prepare("UPDATE dokumente SET status = 'papierkorb', geaendert = ? WHERE id = ?")->execute([time() - 400 * 86400, $d[2]['id']]);
touch("$dir/daten/beilagen/" . str_repeat('ab', 12) . '.bin', time() - 90000);
file_put_contents("$dir/daten/beilagen/" . str_repeat('cd', 12) . '.bin', 'gerade im Entstehen');
check(Dokumente::aufraeumen() === 1 && !is_file(Beilagen::pfad($b3)) && !is_file("$dir/daten/beilagen/" . str_repeat('ab', 12) . '.bin') && is_file("$dir/daten/beilagen/" . str_repeat('cd', 12) . '.bin'), 'Aufräumen: Originale gehen mit, Verwaistes nach einem Tag');
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM beilagen WHERE dokument NOT IN (SELECT id FROM dokumente)')->fetchColumn() === 0, 'keine Einträge ohne Dokument');
foreach (Speicher::pdo()->query('SELECT * FROM beilagen')->fetchAll() as $x) check(is_file(Beilagen::pfad($x)), 'alle übrigen Originale sind da');
check(str_contains(json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE), 'Originale der KIM-Anhänge'), 'Auskunft nennt die Originale');

// ---- Mehrere PDFs in einer gewöhnlichen E-Mail: gemeinsame Kennung, Word wie bisher nicht ---------------------------------------------
dk_postfaecher("$dir/verbindungen/dokumente.json", [['id' => '11112222', 'art' => 'email', 'adresse' => $nutzer, 'host' => '127.0.0.1', 'port' => $port, 'protokoll' => 'pop3', 'sicher' => 'ohne', 'passwort' => 'geheim-nur-im-test']]);
Post::abgleichen();
$holen();
$eml('e1', [['a.pdf', dk_text_pdf([['Seite A']]), 'application/pdf'], ['b.pdf', dk_text_pdf([['Seite B']]), 'application/pdf'], ['c.docx', $docx, 'application/octet-stream']]);
check($holen() === [2, 0], 'E-Mail: zwei Dokumente');
$e = $von('e1');
check($e[0]['nachricht'] !== '' && $e[0]['nachricht'] === $e[1]['nachricht'] && Beilagen::liste((int)$e[0]['id']) === [] && $merk('e1') === 'gesehen', 'E-Mail: gemeinsame Kennung, Word bleibt im Postfach');
echo "dokumente: Anhänge ok\n";
