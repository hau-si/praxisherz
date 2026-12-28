<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Modul Dokumente, Drucker „Hausbesuch“: Druckauftrag → versiegelter Umschlag an die Basis. Nie eine Zeile in „dokumente“, nie die KI, nie der Name des Auftrags. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use PraxisherzDokumente\{Besuchsdruck, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext'] as $p) if (!is_executable($p)) { echo "dokumente: Besuchsdruck übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-hb-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'platz', 'ki'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/platz"]]));
$k = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', [], "$dir/verbindungen", "$dir/schluessel");
Speicher::$data = "$dir/daten";
$auftraege = 0;
PraxisherzModul::$kiNachbau = static function () use (&$auftraege) { $auftraege++; return null; };

$plan = ['Medikationsplan', 'für: Max Mustermann   geb. am: 12.05.1950', 'ausgedruckt am: 03.12.2026', 'Musterstatin 20 mg 0-0-1', 'Seite 1 von 1'];
$box = fn(): array => glob("$dir/platz/besuchsdruck-*.box") ?: [];
$wartet = fn(): int => count(glob("$dir/daten/besuchsdruck/*.pdf") ?: []);

// --- Drucken: über das Programm des Druckers, mit einem Auftragsnamen wie aus T2med ---
file_put_contents("$dir/auftrag.pdf", dk_text_pdf([$plan]));
$druck = static function (string $datei) use ($dir): array {
    $p = proc_open(['/usr/bin/php', dirname(__DIR__) . '/lib/druckauftrag.php', 'Hausbesuch', $datei], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'IPP_JOB_NAME' => 'Geheimname Mustermann', 'PATH' => '/usr/bin:/bin']);
    $t = stream_get_contents($r[1]) . stream_get_contents($r[2]);
    return [proc_close($p), $t];
};
[$code, $text] = $druck("$dir/auftrag.pdf");
check($code === 0 && trim($text) === 'INFO: Ausdruck angenommen.' && $wartet() === 1, "angenommen: $text");
check(is_file("$dir/daten/aufbereiten.an"), 'der Dienst zum Aufbereiten bekommt seine Marke');
$pdf = glob("$dir/daten/besuchsdruck/*.pdf")[0];
check((fileperms($pdf) & 0777) === 0600 && (fileperms(dirname($pdf)) & 0777) === 0700, 'nur für das Modul lesbar');
file_put_contents("$dir/auftrag.ps", "%!PS-Adobe-3.0\n/Helvetica findfont 14 scalefont setfont 60 760 moveto (Impfungen Max Mustermann geb. 12.05.1950) show showpage\n");
check($druck("$dir/auftrag.ps")[0] === 0 && $wartet() === 2, 'PostScript wird zu PDF');
file_put_contents("$dir/kaputt", 'kein Dokument');
check($druck("$dir/kaputt")[0] === 1 && $wartet() === 2, 'Unlesbares lehnt der Drucker ab, der PC meldet einen Druckfehler');
exec('grep -rl Geheimname ' . escapeshellarg("$dir/daten"), $treffer);
check(!$treffer, 'der Name des Auftrags steht nirgends');

// --- Ohne Schlüssel der Basis wartet alles, mit Hinweis ---
touch($pdf, $frueher = time() - 7200);
check(Besuchsdruck::lauf($k) === 0 && $wartet() === 2 && !$box(), 'ohne Schlüssel bleibt der Ausdruck liegen');
$h = Besuchsdruck::hinweise($k);
check(count($h) === 1 && str_contains($h[0]['titel'], '2 Ausdrucke') && !str_contains(json_encode($h), 'Mustermann'), 'Hinweis nur mit Zahl');
unlink("$dir/daten/aufbereiten.an"); Besuchsdruck::pflege($k);
check(!is_file("$dir/daten/aufbereiten.an"), 'ohne Schlüssel keine Marke');

// --- Übergeben: versiegelt, mit Text und Bild je Seite; danach ist die PDF weg ---
$paar = sodium_crypto_box_keypair();
file_put_contents("$dir/platz/besuchsdruck-schluessel.json", json_encode(['format' => 1, 'schluessel' => base64_encode(sodium_crypto_box_publickey($paar))]));
$auf = static function (string $f) use ($paar): array { $d = json_decode((string)sodium_crypto_box_seal_open((string)file_get_contents($f), $paar), true); unlink($f); return $d; };
Besuchsdruck::pflege($k);
check(is_file("$dir/daten/aufbereiten.an") && Besuchsdruck::hinweise($k) === [], 'mit Schlüssel: Marke, kein Hinweis');
Speicher::pdo();
check(Verarbeitung::lauf() === 0 && Verarbeitung::$besuchsdrucke === 2 && $wartet() === 0 && count($box()) === 2, 'der Dienst übergibt beide, die PDFs sind weg');
$roh = implode('', array_map('file_get_contents', $box()));
check(!str_contains($roh, 'Mustermann') && !str_contains($roh, 'format') && (fileperms($box()[0]) & 0777) === 0660, 'der Umschlag ist versiegelt und für die Basis lesbar');
$d = $auf("$dir/platz/besuchsdruck-" . basename($pdf, '.pdf') . '.box');
check($d['format'] === 1 && $d['kennung'] === basename($pdf, '.pdf') && $d['gedruckt'] === $frueher && $d['seiten'] === 1 && $d['ganz'] === true && $d['fehler'] === '', 'Kennung, Druckzeit, Seiten');
check(str_contains($d['texte'][0], 'Max Mustermann') && str_starts_with((string)base64_decode($d['bilder'][0]), "\x89PNG"), 'Text und Bild der Seite');
$m = getimagesizefromstring((string)base64_decode($d['bilder'][0])); check($m[0] > 1200 && $m[0] < 1300, 'gut lesbar: 150 dpi');
array_map('unlink', $box());
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === 0 && $auftraege === 0, 'nie im Posteingang, nie an die KI');
check((glob("$dir/daten/arbeit/*") ?: []) === [] && (glob("$dir/daten/besuchsdruck/*") ?: []) === [], 'keine Reste');

// --- Mehrere Seiten, zu viele Seiten ---
Besuchsdruck::annehmen(dk_text_pdf([$plan, ['Seite 2 von 2', 'noch ein paar Medikamente stehen hier']]));
Besuchsdruck::lauf($k); $d = $auf($box()[0]);
check($d['seiten'] === 2 && count($d['texte']) === 2 && count($d['bilder']) === 2 && str_contains($d['texte'][1], 'Seite 2 von 2') && !str_contains($d['texte'][1], 'Mustermann'), 'Text je Seite getrennt');
Besuchsdruck::annehmen(dk_text_pdf([$plan, [''], $plan]));
Besuchsdruck::annehmen(dk_text_pdf(array_fill(0, 11, $plan)));
$alle = []; Besuchsdruck::lauf($k); foreach ($box() as $f) { $x = $auf($f); $alle[$x['seiten']] = $x; }
check($alle[11]['fehler'] === 'zu_lang' && count($alle[11]['bilder']) === 1 && $alle[11]['texte'] === [] && $alle[11]['ganz'] === false, '11 Seiten: nur die erste zur Ansicht');
check(count($alle[3]['texte']) === 3 && count($alle[3]['bilder']) === 3, 'leere Seite in der Mitte verschiebt nichts');

// --- Kaputte PDF, dritter Anlauf ---
Besuchsdruck::annehmen("%PDF-1.4\nnichts");
Besuchsdruck::lauf($k); $d = $auf($box()[0]);
check($d['fehler'] === 'unlesbar' && $d['bilder'] === [] && $d['ganz'] === false, 'kaputte PDF kommt als „nicht lesbar“ an');
Besuchsdruck::annehmen(dk_text_pdf([$plan]));
file_put_contents(substr(glob("$dir/daten/besuchsdruck/*.pdf")[0], 0, -4) . '.versuch', '2');
Besuchsdruck::lauf($k); $d = $auf($box()[0]);
check($d['fehler'] === 'unlesbar' && $wartet() === 0 && (glob("$dir/daten/besuchsdruck/*") ?: []) === [], 'dritter Anlauf: nicht still verschwinden');

// --- Grenze und Frist ---
for ($i = 0; $i < Besuchsdruck::WARTEN_MAX; $i++) Besuchsdruck::annehmen(dk_text_pdf([$plan]));
check(str_contains(wirft(fn() => Besuchsdruck::annehmen(dk_text_pdf([$plan])), 'zu viele'), 'zu viele'), 'nicht mehr als 30 auf einmal');
foreach (glob("$dir/daten/besuchsdruck/*.pdf") as $i => $f) if ($i > 0) touch($f, time() - 8 * 86400);
check(Besuchsdruck::pflege($k) === 29 && $wartet() === 1, 'nach 7 Tagen gelöscht');
array_map('unlink', glob("$dir/daten/besuchsdruck/*"));

// --- Bild ohne Text (Texterkennung) ---
if (is_executable('/usr/bin/tesseract')) {
    Besuchsdruck::annehmen(Verarbeitung::alsPdf(dk_scan_png($dir, $plan)));
    touch(glob("$dir/daten/besuchsdruck/*.pdf")[0], $frueher);
    Besuchsdruck::lauf($k); $d = $auf($box()[0]);
    check($d['ganz'] === true && str_contains($d['texte'][0], 'Mustermann') && $d['gedruckt'] === $frueher, 'Bild: Text erkannt, Druckzeit unverändert');
}
echo "dokumente: Besuchsdruck OK\n";
