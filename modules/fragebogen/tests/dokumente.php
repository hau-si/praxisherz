<?php
declare(strict_types=1);
// Dokumente, die Patienten mit dem Fragebogen hochladen: der ganze Weg über einen echten Briefkasten (php -S) mit der Verschlüsselung des Browsers (formular.js unter Node),
// dazu Umwandeln in PDF, Prüfen, Ablegen und Löschen. T2med ist nachgestellt. Nur erfundene Bilder und Namen.
date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
foreach (['node', 'qpdf', 'gs', 'pdftotext'] as $p) if (trim((string)shell_exec('command -v ' . $p)) === '') { echo "Dokumente zu Fragebögen: übersprungen, $p fehlt\n"; exit(0); }
$repo = dirname(__DIR__, 3);
require_once $repo . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Anlagen, Ansicht, Boegen, Dokumentbau, Einladungen, Fachbaustein, FesteLinks, Fhir, Postfach, Scores, Speicher, Virenscan};

$dir = sys_get_temp_dir() . '/fb-dok-test-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb', 'bk'] as $d) mkdir("$dir/$d", 0700, true);
$server = null;
register_shutdown_function(static function () use ($dir, &$server): void { if (is_resource($server)) { proc_terminate($server); proc_close($server); } exec('rm -r ' . escapeshellarg($dir)); });
Virenscan::$anschluss = '';      // ohne Virenschutz, auch wenn auf diesem Rechner einer läuft
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = '';
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verb/fragebogen.json", '{}');
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verb", "$dir/schl");
$wirft = static function (callable $f, string $text, string $was): void { try { $f(); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), $text), $was . ': ' . $x->getMessage()); return; } check(false, $was . ': kein Fehler'); };

// ---- Vorlage ---------------------------------------------------------------------------------------------------------------------
$roh = ['titel' => 'Reise', 'bausteine' => [['id' => 'ziel', 'typ' => 'text', 'frage' => 'Wohin?'], ['id' => 'unt', 'typ' => 'dokumente', 'frage' => 'Unterlagen', 'namen' => [' Impfpass ', 'Entlassungsbericht', '', 'impfpass']]],
    'sprachen' => ['en' => ['bausteine' => ['unt' => ['frage' => 'Documents', 'optionen' => ['Vaccination card', 'Discharge letter']]]]]];
$p = Boegen::pruefen($roh);
$unt = $p['bausteine'][1];
check($unt['namen'] === ['Impfpass', 'Entlassungsbericht'] && $unt['pflicht'] === false && $p['sprachen']['en']['bausteine']['unt']['optionen'] === ['Vaccination card', 'Discharge letter'], 'Namen bereinigt, Übersetzung dabei: ' . json_encode($p));
foreach ([[], ['', ' '], range(1, 9)] as $falsch) $wirft(static fn() => Boegen::pruefen(['bausteine' => [['namen' => array_map('strval', $falsch)] + $roh['bausteine'][1]]]), 'welche Dokumente', 'Namen nötig');
$wirft(static fn() => Boegen::pruefen(['bausteine' => [$roh['bausteine'][1], ['id' => 'x', 'typ' => 'text', 'frage' => 'X?', 'wenn' => ['id' => 'unt', 'op' => 'gefuellt']]]]), 'Bedingungen gehen nur', 'keine Folgefragen');
$bk = Boegen::fuerBriefkasten($p)['bausteine'][1];
check($bk['namen'] === ['Impfpass', 'Entlassungsbericht'] && !isset($bk['kurz']), 'der Patient bekommt die Namen');
$reise = Boegen::speichern(0, 'Reisemedizin Beispiel', '', true, $roh, 'anna');
Boegen::speichern($reise, 'Reisemedizin Beispiel', '', true, ['bausteine' => [$roh['bausteine'][0], ['namen' => ['Medikamentenplan', 'Impfpass']] + $roh['bausteine'][1]], 'sprachen' => Boegen::eins($reise)['daten']['sprachen']], 'anna');
check(Boegen::eins($reise)['daten']['sprachen']['en']['bausteine']['unt']['optionen'] === ['', 'Vaccination card'], 'Übersetzung wandert mit dem Namen, nie mit der Stelle');
Boegen::speichern($reise, 'Reisemedizin Beispiel', '', true, $roh, 'anna');

// ---- Antwort: jede Gestalt ist möglich, der Bogen geht nie verloren ---------------------------------------------------------------------
$schluessel = base64_encode(random_bytes(32));
$seite = static fn(string $art = 'jpg', int $g = 1000, array $mehr = []): array => $mehr + ['d' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'a' => $art, 'g' => $g, 't' => Anlagen::teile($g), 'r' => 0];
$gut = ['k' => $schluessel, 'dok' => [['n' => 0, 'seiten' => [$seite(), $seite('heic', 900000, ['r' => 3])]], ['n' => -1, 'seiten' => [$seite('pdf', 2000000)]]]];
$a = Anlagen::antwort($unt, $gut);
check(count($a['dok']) === 2 && !isset($a['unlesbar']) && $a['dok'][0]['seiten'][1]['r'] === 3 && Anlagen::text($unt, $a) === 'Impfpass (2 Seiten), Anderes Dokument (PDF)', 'gültig: ' . json_encode($a));
$doppelt = $seite();
foreach (['kein Schlüssel' => ['k' => 'x'] + $gut, 'keine Seiten' => ['dok' => [['n' => 0, 'seiten' => []]]] + $gut, 'Text' => ['dok' => ['x']] + $gut, 'PDF mit Foto' => ['dok' => [['n' => 0, 'seiten' => [$seite('pdf'), $seite()]]]] + $gut,
    'zu groß' => ['dok' => [['n' => 0, 'seiten' => [$seite('pdf', Anlagen::DATEI_MAX + 1)]]]] + $gut, 'falsche Teile' => ['dok' => [['n' => 0, 'seiten' => [$seite('jpg', 1000, ['t' => 5])]]]] + $gut, 'Kennung' => ['dok' => [['n' => 0, 'seiten' => [$seite('jpg', 9, ['d' => '../../etc'])]]]] + $gut,
    'zweimal dieselbe' => ['dok' => [['n' => 0, 'seiten' => [$doppelt, $doppelt]]]] + $gut, 'andere Art' => ['dok' => [['n' => 0, 'seiten' => [$seite('exe')]]]] + $gut, '21 Seiten' => ['dok' => [['n' => 0, 'seiten' => array_map(static fn() => $seite(), range(1, 21))]]] + $gut] as $was => $w) {
    $u = [];
    $x = Boegen::antwortenPruefen(['bausteine' => [['pflicht' => true] + $unt]], ['unt' => $w], $u);
    check(empty($x['unt']['dok']) && $x['unt']['unlesbar'] >= 1 && $u === [], "$was: als unlesbar gezählt, der Bogen bleibt: " . json_encode($x));
}
check(Anlagen::antwort($unt, ['dok' => 'x']) === [] && count(Anlagen::antwort($unt, ['k' => $schluessel, 'dok' => array_map(static fn() => ['n' => 99, 'seiten' => [$seite()]], range(1, 12))])['dok']) === Anlagen::DOK, 'höchstens zehn Dokumente, unbekannter Name = anderes Dokument');
$wirft(static fn() => Boegen::antwortenPruefen(['bausteine' => [['pflicht' => true] + $unt]], []), 'Pflichtfrage', 'Pflicht fehlt');

// ---- Grenzen in Browser, Briefkasten und Modul gleich --------------------------------------------------------------------------------------
require_once $repo . '/briefkasten/src/Briefkasten.php';
$B = new ReflectionClass('Praxisherz\\Briefkasten\\Briefkasten');
$js = json_decode((string)shell_exec('node -e ' . escapeshellarg('const f = require(process.argv[1]); process.stdout.write(JSON.stringify([f.DOK, [1, 65536, 65537, 786432, 786433, 3000000].map(f.dokTeile)]))') . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js')), true);
check([$js[0]['dok'], $js[0]['seiten'], $js[0]['dateien'], $js[0]['mb'] * 1048576, $js[0]['teil'], $js[0]['stufe']] === [Anlagen::DOK, Anlagen::SEITEN, Anlagen::DATEIEN, Anlagen::DATEI_MAX, Anlagen::TEIL, Anlagen::STUFE]
    && $js[1] === array_map(Anlagen::teile(...), [1, 65536, 65537, 786432, 786433, 3000000]), 'Grenzen gleich: ' . json_encode($js));
check($B->getConstant('DATEI_TEIL') === Anlagen::TEIL + 28 && $B->getConstant('DATEI_TEILE') >= Anlagen::teile(Anlagen::DATEI_MAX) && $B->getConstant('DATEIEN_JE') >= Anlagen::DATEIEN && $B->getConstant('DATEIEN_BYTES') > $js[0]['gesamt'] * 1048576, 'Briefkasten nimmt, was der Browser schickt');

// ---- Umwandeln ---------------------------------------------------------------------------------------------------------------------------
$foto = static function (int $b, int $h, string $text = 'A', bool $rauschen = false): string {
    $i = imagecreatetruecolor($b, $h);
    imagefill($i, 0, 0, 0xffffff);
    imagefilledrectangle($i, 0, 0, intdiv($b, 2), intdiv($h, 4), 0xff0000);      // oben links rot: So ist die Drehung zu sehen
    if ($rauschen) { mt_srand(7); for ($n = 0; $n < 60000; $n++) imagefilledrectangle($i, $x = mt_rand(0, $b), $y = mt_rand(0, $h), $x + 9, $y + 9, mt_rand(0, 0xffffff)); }
    imagestring($i, 5, 20, $h - 40, $text, 0);
    ob_start(); imagejpeg($i, null, 90);
    return (string)ob_get_clean();
};
$rot = static function (string $jpg, float $x, float $y): bool { $i = imagecreatefromstring($jpg); $f = imagecolorsforindex($i, imagecolorat($i, (int)(imagesx($i) * $x), (int)(imagesy($i) * $y))); return $f['red'] > 180 && $f['green'] < 90; };
$f = Dokumentbau::foto($foto(3000, 4000), 'jpg', 0, 9000000);
check([$f['b'], $f['h']] === [1800, 2400] && $rot($f['jpg'], 0.2, 0.1) && !$rot($f['jpg'], 0.8, 0.1), 'verkleinert auf 2400 Punkte: ' . $f['b'] . 'x' . $f['h']);
foreach ([1 => [0.9, 0.2], 2 => [0.8, 0.9], 3 => [0.1, 0.8]] as $r => [$x, $y]) { $f = Dokumentbau::foto($foto(900, 1200), 'jpg', $r, 9000000); check($rot($f['jpg'], $x, $y) && [$f['b'], $f['h']] === ($r === 2 ? [900, 1200] : [1200, 900]), "$r Vierteldrehungen im Uhrzeigersinn"); }
$schwer = $foto(2400, 2400, 'X', true);
check(strlen(Dokumentbau::foto($schwer, 'jpg', 0, 400000)['jpg']) < strlen(Dokumentbau::foto($schwer, 'jpg', 0, 9000000)['jpg']) / 1.5, 'viele Seiten: stärker verkleinert');
foreach (['', 'kein Bild', "\xFF\xD8\xFF" . str_repeat('x', 500), substr($foto(600, 800), 0, 300)] as $n => $kaputt) check(($x = Dokumentbau::foto($kaputt, 'jpg', 0, 9000000)) === null || $n === 3, "kaputtes Foto $n");
$pngRoh = (static function (): string { ob_start(); imagepng(imagecreatetruecolor(50, 50)); return (string)ob_get_clean(); })();
check(Dokumentbau::foto($pngRoh, 'jpg', 0, 9000000) === null, 'nur, was die Seite wirklich schickt (JPEG)');
// HEIC vom iPhone, wenn die Programme da sind (auf dem Server immer, module.toml)
if (trim((string)shell_exec('command -v heif-enc')) !== '' && Dokumentbau::fehlt('heic') === '') {
    file_put_contents("$dir/h.jpg", $foto(900, 1200));
    exec('heif-enc -q 80 -o ' . escapeshellarg("$dir/h.heic") . ' ' . escapeshellarg("$dir/h.jpg") . ' 2>&1', $aus, $c);
    $f = $c === 0 ? Dokumentbau::foto((string)file_get_contents("$dir/h.heic"), 'heic', 1, 9000000) : null;
    check($c !== 0 || ($f !== null && [$f['b'], $f['h']] === [1200, 900] && $rot($f['jpg'], 0.9, 0.2)), 'HEIC umgewandelt und gedreht: ' . json_encode($f === null ? $aus : [$f['b'], $f['h']]));
    check(Dokumentbau::foto("\0\0\0\x18ftypheic" . str_repeat('x', 300), 'heic', 0, 9000000) === null, 'kaputtes HEIC');
    if ($c === 0) echo "HEIC geprüft\n";
}
/** Seitenmaße und Prüfung mit qpdf */
$sieht = static function (string $pdf) use ($dir): array { file_put_contents("$dir/x.pdf", $pdf); exec('qpdf --check ' . escapeshellarg("$dir/x.pdf") . ' 2>&1', $aus, $c); exec('pdfinfo -l 99 ' . escapeshellarg("$dir/x.pdf") . ' 2>/dev/null', $info);
    preg_match_all('/size:\s+([\d.]+) x ([\d.]+)/', implode("\n", $info), $m); return ['gut' => $c === 0, 'seiten' => array_map(static fn($b, $h) => $b > $h ? 'quer' : 'hoch', $m[1], $m[2]), 'text' => (string)shell_exec('pdftotext ' . escapeshellarg("$dir/x.pdf") . ' -')]; };
$drei = [$foto(900, 1200), $foto(1600, 900), 'kaputt'];
$r = Dokumentbau::fotos([['a' => 'jpg', 'r' => 0], ['a' => 'jpg', 'r' => 0], ['a' => 'jpg', 'r' => 0]], static fn(int $i): string => $drei[$i]);
$s = $sieht($r['pdf']);
check($s['gut'] && $s['seiten'] === ['hoch', 'quer', 'hoch'] && $r['unlesbar'] === 1 && str_contains($s['text'], 'Seite 3: Dieses Foto ließ sich nicht lesen.'), 'mehrseitige PDF, Querformat je Seite, Lücke ist zu sehen: ' . json_encode($s));
check(Dokumentbau::fotos([['a' => 'jpg', 'r' => 0]], static fn(): string => 'x') === null, 'nichts lesbar');
$viele = Dokumentbau::fotos(array_fill(0, 20, ['a' => 'jpg', 'r' => 0]), static fn(): string => $schwer);
check(strlen($viele['pdf']) <= Dokumentbau::PDF_MAX && count($sieht($viele['pdf'])['seiten']) === 20, '20 schwere Seiten passen in T2med: ' . strlen($viele['pdf']));

// PDF: immer neu geschrieben, nur die Seiten bleiben; was sonst darin steckte, wird genannt
$pdf = Dokumentbau::pdf([Dokumentbau::foto($foto(600, 800), 'jpg', 0, 900000), null]);
$x = Dokumentbau::pruefen($pdf);
check(is_array($x) && $x['pdf'] !== $pdf && $x['seiten'] === 2 && !$x['auffaellig'] && $sieht($x['pdf'])['gut'] && $sieht($x['pdf'])['seiten'] === ['hoch', 'hoch'] && str_contains($sieht($x['pdf'])['text'], 'Seite 2'), 'auch eine unauffällige PDF wird neu geschrieben: ' . json_encode(is_array($x) ? $x['auffaellig'] : $x));
check(Dokumentbau::pruefen($pdf)['pdf'] === $x['pdf'], 'gleiche Datei, gleiches Ergebnis');
$link = str_replace('/Type /Page /Parent', '/Type /Page /Annots [<< /Type /Annot /Subtype /Link /Rect [0 0 90 90] /A << /S /URI /URI (https://example.org/falle) >> >>] /Parent', $pdf);
$x = Dokumentbau::pruefen($link);
check(is_array($x) && !str_contains($x['pdf'], 'example.org') && !str_contains($x['pdf'], '/Annot'), 'Links fallen weg');
// Beim Neuschreiben zu groß geworden: kleinere Bilder statt einer verlorenen PDF
$rausch = imagecreatetruecolor(2600, 2600); mt_srand(3);
for ($i = 0; $i < 2600; $i++) for ($j = 0; $j < 2600; $j++) imagesetpixel($rausch, $i, $j, mt_rand(0, 0xffffff));
ob_start(); imagejpeg($rausch, null, 98); $rausch = (string)ob_get_clean();
$x = Dokumentbau::pruefen(Dokumentbau::pdf(array_fill(0, 2, ['jpg' => $rausch, 'b' => 2600, 'h' => 2600])));
check(strlen($rausch) * 2 > Dokumentbau::PDF_MAX && is_array($x) && strlen($x['pdf']) <= Dokumentbau::PDF_MAX && $x['seiten'] === 2, 'zu große PDF verkleinert: ' . strlen($rausch) . ' ' . json_encode(is_array($x) ? strlen($x['pdf']) : $x));
$boese = str_replace('/Type /Catalog', '/Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert\(1\)) >>', $pdf);
$x = Dokumentbau::pruefen($boese);
check(is_array($x) && $x['auffaellig'] && $x['seiten'] === 2 && !str_contains($x['pdf'], 'JavaScript') && $sieht($x['pdf'])['gut'] && str_contains($sieht($x['pdf'])['text'], 'Seite 2'), 'Skript fällt weg, die Seiten bleiben: ' . json_encode(is_array($x) ? [$x['auffaellig'], $x['seiten']] : $x));
file_put_contents("$dir/p.pdf", $pdf);
exec('qpdf --encrypt geheim geheim 256 -- ' . escapeshellarg("$dir/p.pdf") . ' ' . escapeshellarg("$dir/zu.pdf"));
copy("$dir/p.pdf", "$dir/anhang.pdf");      // mit der Endung .pdf: Andere Dateien darf qpdf unter AppArmor nicht öffnen
exec('qpdf --add-attachment ' . escapeshellarg("$dir/anhang.pdf") . ' -- ' . escapeshellarg("$dir/p.pdf") . ' ' . escapeshellarg("$dir/mit.pdf"));
check(Dokumentbau::pruefen((string)file_get_contents("$dir/zu.pdf")) === 'kennwort' && Dokumentbau::pruefen('%PDF-1.4 Unsinn') === 'unlesbar' && Dokumentbau::pruefen('') === 'unlesbar', 'Kennwort und Unsinn erkannt');
$x = Dokumentbau::pruefen((string)file_get_contents("$dir/mit.pdf"));
check(is_array($x) && $x['auffaellig'] && !str_contains($x['pdf'], 'EmbeddedFile'), 'eingebettete Datei fällt weg');
check(glob(sys_get_temp_dir() . '/fb-dok-????????????????') === [], 'keine Zwischendateien übrig');

// ---- Virenprüfung: nachgestellter Prüfdienst (Protokoll von ClamAV), findet „SCHADPROBE“ --------------------------------------------------------------
file_put_contents("$dir/clamd.php", <<<'CLAMD'
<?php
[, $ort, $art] = $argv;
$s = stream_socket_server('unix://' . $ort);
echo "bereit\n";
while ($c = @stream_socket_accept($s, 300)) {
    $lies = static function (int $n) use ($c): string { $o = ''; while (strlen($o) < $n && !feof($c)) $o .= fread($c, $n - strlen($o)); return $o; };
    $gut = $lies(10) === "zINSTREAM\0";
    $roh = '';
    while (($n = unpack('N', str_pad($lies(4), 4, "\0"))[1]) > 0) $roh .= $lies($n);
    file_put_contents($ort . '.log', strlen($roh) . ' ' . md5($roh) . "\n", FILE_APPEND);
    if ($art !== 'stumm') fwrite($c, !$gut ? "UNKNOWN COMMAND\0" : ($art === 'fehler' ? "stream: Datenbank fehlt. ERROR\0" : (str_contains($roh, 'SCHADPROBE') ? "stream: Probe.Test FOUND\0" : "stream: OK\0")));
    fclose($c);
}
CLAMD);
$clamd = null;
$pruefdienst = static function (string $art) use ($dir, &$clamd): void {
    if (is_resource($clamd)) { proc_terminate($clamd); proc_close($clamd); $clamd = null; }
    @unlink("$dir/clamd.ctl"); @unlink("$dir/clamd.ctl.log");
    Virenscan::$haengt = false;
    Virenscan::$anschluss = $art === 'ohne' ? '' : "$dir/clamd.ctl";
    if ($art === 'ohne' || $art === 'aus') return;
    $clamd = proc_open([PHP_BINARY, "$dir/clamd.php", "$dir/clamd.ctl", $art], [1 => ['pipe', 'w']], $r);
    check(fgets($r[1]) === "bereit\n", 'Prüfdienst startet');
};
register_shutdown_function(static function () use (&$clamd): void { if (is_resource($clamd)) { proc_terminate($clamd); proc_close($clamd); } });
$pruefe = static fn(string ...$roh): string => Virenscan::pruefen(array_map(static fn(string $x): Closure => static fn(): string => $x, $roh));
$pruefdienst('ohne'); check($pruefe('a') === '', 'kein Virenschutz eingerichtet');
$pruefdienst('aus'); check($pruefe('a') === 'fehler', 'Anschluss fehlt');
$pruefdienst('fehler'); check($pruefe('a') === 'fehler', 'der Dienst meldet einen Fehler');
$pruefdienst('stumm'); check($pruefe('a') === 'fehler', 'keine Antwort ist nie „sauber“');
$pruefdienst('gut');
$gross = random_bytes(3000001);
check($pruefe('a', $gross, '') === 'sauber' && file("$dir/clamd.ctl.log")[1] === '3000001 ' . md5($gross) . "\n", 'die ganze Datei kommt an');
check($pruefe('a', $gross . 'SCHADPROBE', 'b') === 'virus', 'eine von drei Dateien');
Virenscan::$haengt = true; check($pruefe('a') === 'fehler', 'hing die Prüfung schon, wartet der Rest'); $pruefdienst('ohne');

// ---- Der ganze Weg ---------------------------------------------------------------------------------------------------------------------------
$geheim = bin2hex(random_bytes(32));
file_put_contents("$dir/bk/config.php", '<?php return ' . var_export(['geheim' => $geheim, 'ticket' => bin2hex(random_bytes(32)), 'salz' => bin2hex(random_bytes(16))], true) . ';');
for ($v = 0; $v < 10 && !$server; $v++) {
    $s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
    $server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", $repo . '/briefkasten/public/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', "$dir/log", 'w']], $rohre, $repo . '/briefkasten/public',
        ['BRIEFKASTEN_DATEN' => "$dir/bk", 'BRIEFKASTEN_TEST' => '1', 'PATH' => '/usr/bin:/bin']);
    for ($i = 0; $i < 100 && !str_contains((string)@file_get_contents("$dir/log"), 'started'); $i++) { if (!proc_get_status($server)['running']) { proc_close($server); $server = null; break; } usleep(50000); }
}
check(is_resource($server), 'Briefkasten startet');
$url = "http://127.0.0.1:$port";
Postfach::einrichten($k, $url, $geheim);
check(Einladungen::abgleichen($k, 'Praxis Beispiel')['ok'], 'verbunden');
$bkDateien = static fn(): array => array_values(array_filter(glob("$dir/bk/*-dateien/*") ?: [], 'is_file'));
/** Patient: öffnet den Link, lädt die Dateien hoch und schickt ab, alles mit formular.js. $dok: [[Name, [[Datei, Art, Drehung], …]], …] */
$patient = static function (string $id, string $frage, array $dok, array $mehr = [], bool $senden = true) use ($dir, $repo, $url, $k): string {
    foreach ($dok as $i => $d) foreach ($d[1] as $j => $x) { file_put_contents("$dir/up-$i-$j", $x[0]); $dok[$i][1][$j][0] = "$dir/up-$i-$j"; }
    $e = Einladungen::eins($id);
    $js = <<<'JS'
    const pq = require(process.argv[1].replace('formular.js', 'pq.js')), f = require(process.argv[1]), fs = require('fs'), a = JSON.parse(process.argv[2]);
    (async () => {
      const post = async (p, d, k) => { const r = await fetch(a.url + '/f/' + a.id + p, {method: 'POST', headers: {'Content-Type': 'application/json', ...k}, body: JSON.stringify(d)}); return [r.status, await r.json()]; };
      const [, auf] = await post('/oeffnen', {code: ''});
      const kopf = await f.umschlagKopf(auf.paket, a.anhang, a.id), bogen = await f.umschlagOeffnen(auf.paket, a.anhang, a.id, await f.gebSchluessel(a.anhang, a.id, a.geb, kopf.runden));
      const k = f.b64(crypto.getRandomValues(new Uint8Array(32))), kennung = () => f.b64(crypto.getRandomValues(new Uint8Array(16))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
      const w = {k, dok: a.dok.map(d => ({n: d[0], seiten: d[1].map(s => ({d: kennung(), a: s[1], blob: new Blob([fs.readFileSync(s[0])]), r: s[2] || 0, da: 0}))}))};
      const prozent = [];
      await f.dokHochladen([w], a.url + '/f/' + a.id, a.id, auf.ticket, p => prozent.push(p));
      const antwort = {k, dok: w.dok.map(d => ({n: d.n, seiten: d.seiten.map(s => ({d: s.d, a: s.a, g: s.blob.size, t: f.dokTeile(s.blob.size), r: s.r}))}))};
      const zahl = await f.rechnen(auf.ticket, auf.bits), paket = await f.verschluesseln({v: 1, id: a.id, geburtsdatum: a.geb, antworten: {...a.mehr, ...(w.dok.length ? {[a.frage]: antwort} : {})}}, bogen.schluessel, a.id);
      const r = a.senden ? await post('/senden', {ticket: auf.ticket, zahl, webseite: '', paket}, {'X-Test-Zeit': String(a.jetzt + 20)}) : [0, {}];
      process.stdout.write(JSON.stringify([r[0], prozent[prozent.length - 1] ?? 100]));
    })().catch(e => { console.error(e); process.exit(1); });
JS;
    return trim((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' '
        . escapeshellarg((string)json_encode(['url' => $url, 'id' => $id, 'anhang' => Einladungen::anhang($k, $e), 'geb' => $e['geburtsdatum'], 'frage' => $frage, 'dok' => $dok, 'mehr' => (object)$mehr, 'senden' => $senden, 'jetzt' => time()])) . ' 2>&1'));
};
$max = ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'pid' => 'p-4711', 'nummer' => '4711'];
$lade = static function (int|array $b) use ($k, $max): string { $id = Einladungen::anlegen($k, $b, $max, false, 'anna')['id']; check(Einladungen::abgleichen($k, 'Praxis Beispiel')['ok'], 'hinaus: ' . json_encode(Postfach::stand())); return $id; };
$liste = static fn(string $id): array => Anlagen::liste($k, $id);

// Mit dem Umweg, dass der Briefkasten zu alt ist: Die Einladung wartet
Speicher::setzen('bk_version', '0.1.2-beta.1');
$wirft(static fn() => Einladungen::anlegen($k, $reise, $max, false, 'anna'), '0.1.2-beta.2', 'älterer Briefkasten');
Einladungen::abgleichen($k, 'Praxis Beispiel');

$id = $lade($reise);
$aus = $patient($id, 'unt', [[0, [[$foto(1200, 1600, 'eins'), 'jpg', 1], [$foto(1600, 1200, 'zwei'), 'jpg']]], [1, [[$pdf . str_repeat(' ', 900000), 'pdf']]], [-1, [[$boese, 'pdf']]]], ['ziel' => 'Kenia']);
check($aus === '[200,100]' && count($bkDateien()) === 5, 'hochgeladen und abgeschickt (die zweite PDF in zwei Teilen): ' . $aus . ' ' . count($bkDateien()));
$dort = implode('', array_map('file_get_contents', [...$bkDateien(), ...glob("$dir/bk/*.sqlite*")]));
check(!str_contains($dort, '%PDF') && !str_contains($dort, "\xFF\xD8\xFF\xE0\x00\x10JFIF") && !str_contains($dort, 'Impfpass') && !str_contains($dort, 'Kenia'), 'auf dem Webspace nur Geheimtext, auch keine Bezeichnung');
foreach ($bkDateien() as $x) check((filesize($x) - 28) % 65536 === 0, 'Größen nur in festen Stufen');
$s = Einladungen::abgleichen($k, 'Praxis Beispiel');
check($s['neu'] === 1 && array_column($liste($id), 'stand') === ['wartet', 'wartet', 'wartet'] && array_column($liste($id), 'name') === ['Impfpass', 'Entlassungsbericht', 'Anderes Dokument'], 'Bogen da, Dokumente warten');
$e = Einladungen::eins($id); $inhalt = Einladungen::antworten($k, $e);
check(!str_contains(json_encode($inhalt), '"k"') && Fachbaustein::text($e['bogen']['bausteine'][1], $inhalt['antworten']['unt']) === 'Impfpass (2 Seiten), Entlassungsbericht (PDF), Anderes Dokument (PDF)', 'im Bogen nur Bezeichnung und Umfang, kein Schlüssel: ' . json_encode($inhalt));
check(str_contains(Boegen::akteText($e['bogen'], $inhalt + ['tag' => '2027-01-02'], 'Reise'), 'Dokumente vom Patienten: Impfpass (2 Seiten)'), 'steht im Akteneintrag');
check(Anlagen::quittung() === [] && count($bkDateien()) === 5, 'der Briefkasten behält sie, bis sie hier sind');
Ansicht::$r = ['lesen' => true, 'einladen' => true, 'loeschen' => true] + Ansicht::$r;
$seiteVon = static fn(string $id, string $reiter = 'ausgefuellt'): string => (new ReflectionMethod(Ansicht::class, 'detail'))->invoke(null, $k, Einladungen::eins($id), $reiter);
check(substr_count($seiteVon($id), 'wird geholt') === 3 && !str_contains($seiteVon($id), '/anlage/'), 'Seite: wird geholt');

// Abbruch mittendrin: Was schon da ist, kommt nicht noch einmal
$n = 0;
$r = Anlagen::abholen($k, 60, static function (string $e, string $d, int $t) use ($k, &$n): array { return ++$n > 2 ? ['nicht erreichbar', ''] : Postfach::datei($k, $e, $d, $t); });
check($r['neu'] === 1 && $r['hinweis'] === 'nicht erreichbar' && $r['offen'] === 2, 'nicht erreichbar: der Rest wartet: ' . json_encode($r));
$n = 0;
$r = Anlagen::abholen($k, 60, static function (string $e, string $d, int $t) use ($k, &$n): array { $n++; return Postfach::datei($k, $e, $d, $t); });
check($r === ['neu' => 2, 'fehlt' => 0, 'offen' => 0, 'hinweis' => ''] && $n === 3, 'nachgeholt: ' . json_encode([$r, $n]));
[$pass, $bericht, $drittes] = $liste($id);
$s = $sieht(Anlagen::pdf($k, $pass));
check($s['gut'] && $s['seiten'] === ['quer', 'quer'] && (int)$pass['seiten'] === 2, 'zwei Fotos, eine PDF, das erste gedreht');
$s = $sieht(Anlagen::pdf($k, $bericht));
check($s['gut'] && $s['seiten'] === ['hoch', 'hoch'] && (int)$bericht['seiten'] === 2 && $bericht['grund'] === '' && $bericht['groesse'] < 900000, 'die PDF neu geschrieben, ohne Hinweis');
check(array_column($liste($id), 'viren') === ['', '', ''] && str_contains($seiteVon($id), 'kein Virenschutz eingerichtet'), 'ohne Virenschutz steht es da');
check($drittes['grund'] === 'neu' && !str_contains(Anlagen::pdf($k, $drittes), 'JavaScript') && str_contains($seiteVon($id), 'nur ihre Seiten übernommen'), 'auffällige PDF neu geschrieben und so benannt');
$platte = implode('', array_map('file_get_contents', glob("$dir/daten/{anlagen/*,fragebogen.db*}", GLOB_BRACE)));
check(!str_contains($platte, '%PDF') && !str_contains($platte, 'Entlassungsbericht (PDF)') && glob("$dir/daten/anlagen/*.teil") === [], 'auf dem Praxisserver nur verschlüsselt, Teile aufgeräumt');
Einladungen::abgleichen($k, 'Praxis Beispiel');
check($bkDateien() === [] && Anlagen::quittung() === [], 'danach ist der Webspace leer');

// ---- Prüfen und ablegen --------------------------------------------------------------------------------------------------------------------------
$t2 = new class([]) extends Fhir {
    public array $da = [];
    public ?Throwable $fehler = null;
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->da[] = $titel; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { }
    public function anlageAblegen(string $kontext, string $token, string $pdf, string $name, int $zeit): void { if ($this->fehler) { $f = $this->fehler; $this->fehler = null; throw $f; } $this->da[] = [$name, strlen($pdf)]; }
};
$wirft(static function () use ($k, $t2, $pass): void { try { Anlagen::ablegen($k, $t2, $pass['id'], null, 'Carla Muster'); } catch (RuntimeException $x) { throw new InvalidArgumentException($x->getMessage()); } }, 'in T2med öffnen', 'ohne geöffnete Akte');
check(\PraxisherzFragebogen\Uebertragung::automatisch($k, $t2, 'Praxis Beispiel')['abgelegt'] === 0 && $t2->da === [], 'nichts ohne Zugang');
$kontext = static fn(string $id, string $name, string $geb) => Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
    ->execute([$id, json_encode(['pid' => $id, 'nummer' => '', 'name' => $name, 'geburtsdatum' => $geb, 'telefon' => '', 'email' => '']), $k->verschluesseln('tok', 't2med'), time() + 3600]);
$kontext('p-9', 'Nina Neumann', '1988-03-05');
$wirft(static fn() => Anlagen::ablegen($k, $t2, $pass['id'], \PraxisherzFragebogen\Start::patient('p-9'), 'Carla Muster'), 'passt nicht', 'anderer Patient offen');
$kontext('p-4711', 'Max Mustermann', '1970-04-01');
$wirft(static fn() => Anlagen::umbenennen($k, $pass['id'], ' '), 'Bezeichnung', 'leerer Name');
Anlagen::umbenennen($k, $pass['id'], 'Impfpass  2019');
check(Anlagen::ablegen($k, $t2, $pass['id'], null, 'Carla Muster') === '' && $t2->da[0][0] === 'Impfpass 2019', 'abgelegt unter der neuen Bezeichnung: ' . json_encode($t2->da));
$wirft(static fn() => Anlagen::ablegen($k, $t2, $pass['id'], null, 'Carla Muster'), 'schon abgelegt', 'nie doppelt');
$x = Fhir::anlageRessource('k1', $pdf, 'Impfpass', 1800000000);
check($x['description'] === 'Impfpass (vom Patienten hochgeladen)' && $x['content'][0]['attachment']['title'] === 'Impfpass.pdf' && base64_decode($x['content'][0]['attachment']['data']) === $pdf, 'eigenes Dokument in der Akte');
// Ausgang ungeklärt: nie von selbst noch einmal
$t2->fehler = new PraxisherzUnklar('keine Antwort');
try { Anlagen::ablegen($k, $t2, $bericht['id'], null, 'Carla Muster'); check(false, 'ungeklärt'); } catch (RuntimeException) { /* so soll es sein */ }
$b = Anlagen::eins($k, $bericht['id']);
check($b['stand'] === 'neu' && Anlagen::marke($b)->unklar() === ['Dokument'] && str_contains($seiteVon($id), PraxisherzMarke::FRAGE), 'Frage steht da');
$wirft(static fn() => Anlagen::ablegen($k, $t2, $bericht['id'], null, 'Carla Muster'), 'nachsehen', 'erst nachsehen');
$wirft(static fn() => Anlagen::nachgesehen($k, $bericht['id'], true, 'falsch', 'Carla Muster'), 'geändert', 'nur der gezeigte Stand');
Anlagen::nachgesehen($k, $bericht['id'], false, Anlagen::marke($b)->kennung(), 'Carla Muster');
Anlagen::ablegen($k, $t2, $bericht['id'], null, 'Carla Muster');
check(count($t2->da) === 2 && Anlagen::eins($k, $bericht['id'])['wer'] === 'Carla Muster', 'nach „Nein“ einmal geschrieben');
check(array_keys(Anlagen::offenJe()) === [$id] && !array_filter(Einladungen::hinweise('/fragebogen'), static fn($h) => str_contains($h['titel'], 'Dokument')), 'am ausgefüllten Bogen kein eigener Hinweis');
\PraxisherzFragebogen\Uebertragung::automatisch($k, $t2, 'Praxis Beispiel');
check(Einladungen::eins($id)['status'] === 'abgelegt' && Anlagen::eins($k, $drittes['id'])['stand'] === 'neu', 'der Bogen geht von selbst, ein Dokument nie');
$h = array_values(array_filter(Einladungen::hinweise('/fragebogen'), static fn($h) => str_contains($h['titel'], 'Dokument')));
check(count($h) === 1 && $h[0]['zahl'] === 1 && str_contains($h[0]['link'], $id) && !preg_match('/Max|Anderes/', json_encode($h)), 'Hinweis ohne Namen: ' . json_encode($h));
check(substr_count($seiteVon($id, 'abgelegt'), 'class="primary') === 1, 'ein grüner Hauptknopf');
Speicher::pdo()->prepare('UPDATE einladungen SET abgelegt = ? WHERE id = ?')->execute([time() - 400 * 86400, $id]);
Einladungen::aufraeumen();
check(Einladungen::eins($id) !== null, 'nicht gelöscht, solange ein Dokument ungeprüft ist');
Anlagen::verwerfen($k, $drittes['id'], 'Carla Muster');
check(Anlagen::pdf($k, Anlagen::eins($k, $drittes['id'])) === null && !is_file("$dir/daten/anlagen/" . $drittes['id'] . '.pdf.enc') && str_contains($seiteVon($id, 'abgelegt'), 'verworfen'), 'verworfen: Datei weg, Vermerk bleibt');
Einladungen::aufraeumen();
check(Einladungen::eins($id) === null && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM anlagen')->fetchColumn() === 0 && glob("$dir/daten/anlagen/*.enc") === [], 'mit dem Bogen verschwinden seine Dokumente');

// ---- Sammelbogen, gelöschter Bogen, freiwillig leer, nie abgeschickt ---------------------------------------------------------------------------------
$neu = Boegen::speichern(0, 'Neue Patienten Beispiel', '', true, ['bausteine' => [['id' => 'unt', 'typ' => 'dokumente', 'frage' => 'Vorbefunde', 'namen' => ['Befund'], 'pflicht' => true]]], 'anna');
$id = $lade([$reise, $neu]);
$frage = array_values(array_filter(Einladungen::eins($id)['bogen']['bausteine'], static fn($b) => $b['typ'] === 'dokumente'));
check(count($frage) === 2 && $patient($id, $frage[1]['id'], [[0, [[$pdf, 'pdf']]]]) === '[200,100]', 'zwei Bögen, ein Link');
Einladungen::abgleichen($k, 'Praxis Beispiel');
$teile = Einladungen::gruppe($id);
check(count($teile) === 2 && $liste($teile[0]['id']) === [] && array_column($liste($teile[1]['id']), 'name') === ['Befund'], 'das Dokument hängt am richtigen Bogen');
// Bogen vor dem Abholen gelöscht: nichts mehr holen, im Briefkasten löschen
Einladungen::loeschen($teile[1]['id']);
check(Anlagen::wartend() === 0 && Anlagen::quittung() === [$id] && count($bkDateien()) === 1, 'gelöscht');
Einladungen::abgleichen($k, 'Praxis Beispiel');
check($bkDateien() === [] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM anlagen')->fetchColumn() === 0, 'auch auf dem Webspace');

$id = $lade($reise);
check($patient($id, 'unt', [], ['ziel' => 'Peru']) === '[200,100]' && Einladungen::abgleichen($k, 'Praxis Beispiel')['neu'] === 1 && $liste($id) === [] && !str_contains($seiteVon($id), 'id="dokumente"'), 'freiwillig und leer');
$id = $lade($reise);
check($patient($id, 'unt', [[0, [[$pdf, 'pdf']]]], [], false) === '[0,100]' && count($bkDateien()) === 1, 'hochgeladen, nie abgeschickt');
check(Postfach::datei($k, $id, str_repeat('A', 22), 0)[0] === 'fehlt', 'Unbekanntes gibt es nicht');
Einladungen::zurueckziehen($id);
Einladungen::abgleichen($k, 'Praxis Beispiel');
check($bkDateien() === [], 'zurückgezogen: auch die Dateien sind weg');

// Inzwischen im Briefkasten verschwunden oder verändert: sagt die Seite; bleibt stehen, bis es jemand gelesen hat
$id = $lade($neu);
$patient($id, 'unt', [[0, [[$pdf, 'pdf']]], [0, [[$foto(300, 400), 'jpg']]]]);
Einladungen::abgleichen($k, 'Praxis Beispiel');
$r = Anlagen::abholen($k, 60, static function (string $e, string $d, int $t): array { static $nr = 0; return $nr++ === 0 ? ['fehlt', ''] : ['', str_repeat('x', 65564)]; });
check($r['fehlt'] === 2 && array_column($liste($id), 'grund') === ['fehlt', 'unlesbar'], 'fehlt und verändert: ' . json_encode([$r, array_column($liste($id), 'grund')]));
check(str_contains($seiteVon($id), 'zum Termin mitzubringen') && str_contains($seiteVon($id), 'Erledigt'), 'die Praxis erfährt es');
// Virenprüfung auf dem ganzen Weg: sauber, befallen, gestört und nach der Wartezeit gekennzeichnet
$id = $lade($reise);
$patient($id, 'unt', [[0, [[$foto(300, 400), 'jpg'], [$foto(300, 400, 'B') . 'SCHADPROBE', 'jpg']]], [1, [[$pdf, 'pdf']]]]);
Einladungen::abgleichen($k, 'Praxis Beispiel');
$pruefdienst('aus');
$r = Anlagen::abholen($k);
check($r === ['neu' => 0, 'fehlt' => 0, 'offen' => 2, 'hinweis' => 'Virenschutz antwortet nicht'] && str_starts_with($liste($id)[0]['viren'], 'seit:') && substr_count($seiteVon($id), 'Virenschutz des Servers antwortet gerade nicht') === 2 && !str_contains($seiteVon($id), '/anlage/'), 'gestört: beide warten: ' . json_encode($r));
$seit = $liste($id)[0]['viren'];
Anlagen::abholen($k);
check($liste($id)[0]['viren'] === $seit && (int)$liste($id)[0]['versuche'] === 0, 'die Wartezeit läuft weiter, kein Fehlversuch');
Speicher::pdo()->prepare('UPDATE anlagen SET viren = ? WHERE id = ?')->execute(['seit:' . (time() - Virenscan::WARTEN), $liste($id)[1]['id']]);
check(Anlagen::abholen($k)['neu'] === 1 && array_column($liste($id), 'stand') === ['wartet', 'neu'] && $liste($id)[1]['viren'] === 'ungeprueft' && substr_count($seiteVon($id), '>nicht auf Viren geprüft<') === 1, 'nach der Wartezeit mit Kennzeichen');
$pruefdienst('gut');
$r = Anlagen::abholen($k);
check($r['fehlt'] === 1 && $r['hinweis'] === '' && $liste($id)[0]['grund'] === 'virus' && Anlagen::pdf($k, $liste($id)[0]) === null && str_contains($seiteVon($id), 'Virus gefunden') && glob("$dir/daten/anlagen/" . $liste($id)[0]['id'] . '*') === [], 'befallen: nichts übernommen, alles gelöscht: ' . json_encode($r));
$id = $lade($neu);
$patient($id, 'unt', [[0, [[$pdf, 'pdf']]]]);
Einladungen::abgleichen($k, 'Praxis Beispiel');
check(Anlagen::abholen($k)['neu'] === 1 && $liste($id)[0]['viren'] === 'sauber' && str_contains($seiteVon($id), 'auf Viren geprüft') && !str_contains($seiteVon($id), 'nicht auf Viren') && !str_contains($seiteVon($id), 'kein Virenschutz'), 'sauber');
$pruefdienst('ohne');
// Trennen: erst, wenn nichts mehr dort liegt
$id = $lade($neu);
$patient($id, 'unt', [[0, [[$pdf, 'pdf']]]]);
$wirft(static fn() => Einladungen::trennen($k, 'Praxis Beispiel'), 'Dokument', 'trennen wartet');
check(Anlagen::abholen($k)['neu'] === 1 && Einladungen::trennen($k, 'Praxis Beispiel') && $bkDateien() === [], 'danach getrennt');

// ---- Fester Link: ohne diese Frage ---------------------------------------------------------------------------------------------------------------------
$x = (new ReflectionMethod(FesteLinks::class, 'bogen'))->invoke(null, Boegen::eins($reise));
check(array_column($x['bogen']['bausteine'], 'id') === ['ziel'], 'fester Link ohne Hochladen');
echo "Dokumente zu Fragebögen ok\n";
