<?php
declare(strict_types=1);
// Modul Fragebogen: Fragebögen, Einladungen und der ganze Weg über einen echten Briefkasten (php -S briefkasten/public/index.php) mit
// Verschlüsselung im Browser (briefkasten/public/formular.js unter Node). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Bewertung, BewertungAnsicht, Boegen, Einladungen, Mlkem, Muster, Pdf, Postfach, Pruefung, Rechnungsversand, Speicher, Start, Tablets};

$dir = sys_get_temp_dir() . '/fragebogen-test-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ausgang', 'bk/daten'] as $d) mkdir("$dir/$d", 0700, true);
$server = null;
register_shutdown_function(static function () use ($dir, &$server) { if (is_resource($server)) { proc_terminate($server); proc_close($server); } exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
Speicher::$data = "$dir/daten";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");

// ---- Fragebögen ---------------------------------------------------------------------------------------------------------
Boegen::musterAnlegen();
$alle = Boegen::alle();
check(count($alle) === 18 && count(Boegen::alle(true)) === 4, 'achtzehn Muster; CAT und alle Muster aus Dateien außer „Versand und Einwilligung“ ausgeschaltet');
$titel = array_column($alle, 'titel');
foreach (['Aufnahmebogen', 'Datenschutzerklärung', 'Gesundheitsuntersuchung', 'CAT-Test (COPD)', 'Aufnahmebogen (ausführlich)', 'Aufnahmebogen Privatpatienten', 'Rechnungsversand (Privatpatienten)', 'Reisemedizinische Beratung',
    'Kopfschmerz-Fragebogen', 'ACT – Asthmakontrolltest', 'DMP Asthma – Verlaufsbogen', 'DMP COPD – Verlaufsbogen', 'DMP KHK – Verlaufsbogen', 'DMP Diabetes mellitus Typ 2 – Verlaufsbogen', 'DMP Osteoporose – Verlaufsbogen', 'Aufnahmebogen Vertretung'] as $t) check(in_array($t, $titel, true), "Muster $t");
Boegen::loeschen($alle[0]['id']);
Boegen::musterAnlegen();
check(count(Boegen::alle()) === 17, 'gelöschte Muster kommen nicht wieder');
// Vorhandene Installation (Merkliste kennt nur die ersten beiden Dateien): neue Muster kommen einmal dazu, ausgeschaltet; Gelöschte und Vorhandene nicht wieder
$mvWeg = array_values(array_filter(Boegen::alle(), fn($b) => in_array($b['muster'], ['reise', 'kopfschmerz', 'dmpkhk'], true)));
foreach ($mvWeg as $b) Boegen::loeschen($b['id']);
Speicher::setzen('muster_dateien', json_encode(['aufnahmelang', 'privat', 'dmpkhk', 'act']));
Boegen::musterAnlegen();
$mvDa = array_column(Boegen::alle(), 'aktiv', 'muster');
check(count($mvWeg) === 3 && count(Boegen::alle()) === 16 && isset($mvDa['reise'], $mvDa['kopfschmerz']) && !isset($mvDa['dmpkhk']) && !isset($mvDa['act']) && !$mvDa['reise'] && json_decode(Speicher::wert('muster_dateien'), true) == array_merge(['aufnahmelang', 'privat', 'dmpkhk', 'act'], array_values(array_diff(Muster::DATEIEN, ['aufnahmelang', 'privat', 'dmpkhk', 'act']))),
    'neue Muster kommen in vorhandene Installationen, jede Kennung einmal');
Boegen::musterAnlegen();
check(count(Boegen::alle()) === 16, 'kein zweites Mal');
foreach (array_filter(Boegen::alle(), fn($b) => !in_array($b['muster'], ['aufnahme', 'datenschutz', 'checkup', 'cat', 'aufnahmelang', 'privat', 'einwilligung', ''], true)) as $b) Boegen::loeschen($b['id']);
// Muster aus Dateien: vollständig lesbar, mit englischer Fassung für jeden Baustein, Bedingungen und Unterschriften bleiben erhalten
check(array_keys(Muster::dateien()) === Muster::DATEIEN, 'alle Musterdateien lesbar');
foreach (Muster::dateien() as $schluessel => $m) {
    $p = Boegen::pruefen($m);
    check(array_column($p['bausteine'], 'id') === array_column($m['bausteine'], 'id') && (($m['aktiv'] ?? true) === false || $schluessel === 'einwilligung') && $p['kuerzel'] !== '' && mb_strlen($m['kurz']) <= 120 && mb_strlen($m['titel'] . ' (neues Muster)') <= 80, "Muster $schluessel: gültig, Kennungen bleiben, ausgeschaltet");
    if (!in_array($schluessel, ['aufnahmelang', 'privat', 'vertretung'], true)) continue;
    check(array_column($p['bausteine'], 'id') === array_column($m['bausteine'], 'id') && count($p['sprachen']['en']['bausteine']) === count($p['bausteine']), "Muster $schluessel: Kennungen und englische Fassung vollständig");
    check(($m['aktiv'] ?? true) === false && end($p['bausteine'])['typ'] === 'unterschrift', "Muster $schluessel: ausgeschaltet, endet mit Unterschrift");
}
$privat = Boegen::pruefen(Muster::dateien()['privat']);
$nachId = array_column($privat['bausteine'], null, 'id');
check(($nachId['pvssign']['wenn'] ?? null) === ['id' => 'pvs', 'wert' => 'ja'] && ($nachId['rechnungan']['wenn'] ?? null) === ['id' => 'versperson', 'wert' => 'nein'] && ($nachId['schw']['nur']['geschlecht'] ?? null) === ['w'], 'Privatbogen: Unterschrift nur bei Einwilligung, Rechnungsempfänger nur bei Bedarf, Schwangerschaft nur Frauen');
$aufnahme = array_values(array_filter(Boegen::alle(), fn($b) => $b['muster'] === 'aufnahme'))[0] ?? null;
if (!$aufnahme) { Speicher::setzen('muster', '0'); Boegen::musterAnlegen(); $aufnahme = array_values(array_filter(Boegen::alle(), fn($b) => $b['muster'] === 'aufnahme'))[0]; }
$cat = array_values(array_filter(Boegen::alle(), fn($b) => $b['muster'] === 'cat'))[0];
$catE = Boegen::ergebnisse($cat['daten'], array_combine(array_map(fn($i) => 'c' . $i, range(1, 8)), [3, 2, 2, 4, 2, 1, 2, 2]));
check(count($catE) === 1 && $catE[0]['wert'] == 18.0 && $catE[0]['stufe'] === 'mittlere Auswirkung' && $catE[0]['kurz'] === 'CAT', 'CAT: Rechenfeld 18 = mittlere Auswirkung');
check(!str_contains(json_encode($cat), 'huste'), 'CAT ohne geschützten Wortlaut');

foreach ([
    [['bausteine' => []], 'mindestens einen'],
    [['bausteine' => [['typ' => 'gibtsnicht', 'frage' => 'x']]], 'unbekannte Art'],
    [['bausteine' => [['typ' => 'text', 'frage' => '']]], 'Frage fehlt'],
    [['bausteine' => [['typ' => 'auswahl', 'frage' => 'x', 'optionen' => ['nur eine']]]], 'Antwortmöglichkeiten'],
    [['bausteine' => [['typ' => 'skala', 'frage' => 'x', 'min' => 0, 'max' => 20]]], 'Skala'],
    [['bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'x', 'wenn' => ['id' => 'b', 'wert' => 'ja']], ['id' => 'b', 'typ' => 'janein', 'frage' => 'y']]], 'frühere Frage'],
    [['bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'x'], ['id' => 'b', 'typ' => 'text', 'frage' => 'y', 'wenn' => ['id' => 'a', 'wert' => 'x']]]], 'Bedingungen gehen nur'],
] as [$d, $teil]) {
    try { Boegen::pruefen($d); check(false, "ungültiger Bogen angenommen ({$teil})"); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "Meldung „{$teil}“: " . $e->getMessage()); }
}
$probe = Boegen::pruefen(['bausteine' => [
    ['id' => 'j', 'typ' => 'janein', 'frage' => 'Allergie?', 'pflicht' => true],
    ['id' => 'w', 'typ' => 'text', 'frage' => 'Welche?', 'pflicht' => true, 'wenn' => ['id' => 'j', 'wert' => 'ja']],
    ['id' => 's', 'typ' => 'skala', 'frage' => 'Wie?', 'min' => 0, 'max' => 5],
    ['id' => 'a', 'typ' => 'auswahl', 'frage' => 'Rauchen', 'optionen' => [['text' => 'nein', 'punkte' => 0], ['text' => 'ja', 'punkte' => 3]]],
    ['id' => 'm', 'typ' => 'mehrfach', 'frage' => 'Was?', 'optionen' => ['A', 'B', 'C']],
    ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift'],
], 'wertung' => ['aktiv' => true, 'stufen' => [['ab' => 5, 'text' => 'hoch'], ['ab' => 0, 'text' => 'niedrig']]]]);
check($probe['wertung']['stufen'][0]['ab'] === 0, 'Stufen sortiert');
try { Boegen::antwortenPruefen($probe, ['j' => 'ja']); check(false, 'Pflicht-Folgefrage fehlt'); } catch (InvalidArgumentException) {}
$a = Boegen::antwortenPruefen($probe, ['j' => 'nein', 'w' => 'versteckt', 's' => 4, 'a' => 1, 'm' => [2, 0], 'x' => 'fremd']);
check(!isset($a['w']) && !isset($a['x']) && $a['m'] === [0, 2], 'versteckte und fremde Antworten verworfen, Mehrfach sortiert');
check(Boegen::punkte($probe, $a) === 7 && Boegen::stufe($probe, 7) === 'hoch' && Boegen::stufe($probe, 2) === 'niedrig', 'Punkte und Stufe');
foreach ([['s' => 9], ['a' => 5], ['m' => [1, 1]], ['j' => 'vielleicht'], ['u' => 'data:image/png;base64,' . base64_encode('kein png')]] as $falsch) {
    try { Boegen::antwortenPruefen($probe, $falsch + ['j' => 'nein']); check(false, 'ungültige Antwort angenommen: ' . json_encode($falsch)); } catch (InvalidArgumentException) {}
}
// „Sonstiges“ mit Textfeld: eigener Text als Antwort (Auswahl) bzw. am Ende der Liste (Mehrfachauswahl), nur wenn der Baustein es anbietet.
$sonst = Boegen::pruefen(['bausteine' => [
    ['id' => 'a', 'typ' => 'auswahl', 'frage' => 'Versicherung', 'sonstiges' => true, 'optionen' => [['text' => 'privat', 'punkte' => 0, 'kurz' => 'PKV'], ['text' => 'gesetzlich', 'punkte' => 2]]],
    ['id' => 'f', 'typ' => 'text', 'frage' => 'Tarif?', 'wenn' => ['id' => 'a', 'wert' => 0]],
    ['id' => 'm', 'typ' => 'mehrfach', 'frage' => 'Was?', 'sonstiges' => 1, 'optionen' => ['A', 'B', 'C']],
    ['id' => 'o', 'typ' => 'mehrfach', 'frage' => 'Ohne?', 'optionen' => ['A', 'B']],
], 'wertung' => ['aktiv' => true, 'stufen' => []]]);
check(($sonst['bausteine'][0]['sonstiges'] ?? null) === true && ($sonst['bausteine'][2]['sonstiges'] ?? null) === true && !isset($sonst['bausteine'][3]['sonstiges'])
    && Boegen::fuerBriefkasten($sonst)['bausteine'][0]['sonstiges'] === true, 'Haken „Sonstiges“ gespeichert und an den Briefkasten');
$as = Boegen::antwortenPruefen($sonst, ['a' => "  Beihilfe\nBund ", 'f' => '0', 'm' => ['Rheuma', 2, 0], 'o' => [1]]);
check($as['a'] === 'Beihilfe Bund' && !isset($as['f']) && $as['m'] === [0, 2, 'Rheuma'], 'eigener Text angenommen, Folgefrage zur Antwortnummer nicht sichtbar: ' . json_encode($as));
check(Boegen::antwortText($sonst['bausteine'][0], $as['a']) === 'Sonstiges: Beihilfe Bund' && Boegen::antwortText($sonst['bausteine'][2], $as['m']) === 'A, C, Sonstiges: Rheuma'
    && Boegen::antwortKurz($sonst['bausteine'][0], 0) === 'PKV' && Boegen::punkte($sonst, $as) === 0, 'Text, Akte und Punkte mit „Sonstiges“');
check(str_contains(Boegen::akteText($sonst, ['antworten' => $as], 'FB'), 'Versicherung: Sonstiges: Beihilfe Bund'), 'Akteneintrag mit eigenem Text');
foreach ([['a' => ''], ['a' => str_repeat('x', 301)], ['m' => ['x', 'y']], ['m' => [0, 0]], ['o' => ['eigener Text']], ['a' => ['x']]] as $falsch) {
    try { $r = Boegen::antwortenPruefen($sonst, $falsch); check($falsch === ['a' => ''] && !isset($r['a']), 'ungültiges „Sonstiges“ angenommen: ' . json_encode($falsch)); } catch (InvalidArgumentException) {}
}
$jsS = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]);'
    . 'process.stdout.write(JSON.stringify([f.antwortText(b.bausteine[0], "Beihilfe", b), f.antwortText(b.bausteine[2], [0, "Rheuma"], b), f.sichtbar(b.bausteine[1], {a: "0"}), f.sichtbar(b.bausteine[1], {a: 0}),'
    . 'f.pruefen(b.bausteine[0], "x".repeat(301)), f.pruefen(b.bausteine[2], [1, "kurz"])]));';
$oS = json_decode((string)shell_exec('node -e ' . escapeshellarg($jsS) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg(json_encode(Boegen::fuerBriefkasten($sonst)))), true);
check($oS === ['Sonstiges: Beihilfe', 'A, Sonstiges: Rheuma', false, true, 'Der Text ist zu lang.', ''], 'formular.js rechnet „Sonstiges“ wie der Server: ' . json_encode($oS));
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
check(isset(Boegen::antwortenPruefen($probe, ['j' => 'nein', 'u' => 'data:image/png;base64,' . base64_encode($png)])['u']), 'Unterschrift als PNG');
// Bildmaße der Unterschrift: aus dem Kopf gelesen und begrenzt, bevor irgendetwas das Bild entpackt.
// Erfundenes, gültiges PNG mit beliebigen Maßen (1 Bit Graustufen, alles weiß): wenige Kilobyte Datei, entpackt Breite × Höhe.
$pngBauen = static function (int $w, int $h): string {
    $stueck = static fn(string $art, string $daten): string => pack('N', strlen($daten)) . $art . $daten . pack('N', crc32($art . $daten));
    $zeile = "\x00" . str_repeat("\xFF", intdiv($w + 7, 8));
    return "\x89PNG\r\n\x1a\n" . $stueck('IHDR', pack('NNCCCCC', $w, $h, 1, 0, 0, 0, 0)) . $stueck('IDAT', gzcompress(str_repeat($zeile, $h), 9)) . $stueck('IEND', '');
};
$klein = $pngBauen(600, 200);
$riesig = $pngBauen(12000, 12000);
check(strlen($riesig) < Boegen::PNG_MAX_BYTES && Boegen::pngMasse($riesig) === [12000, 12000] && Boegen::pngMasse($klein) === [600, 200] && Boegen::pngMasse($png) === [1, 1], 'Bildmaße aus dem PNG-Kopf (riesiges Bild: ' . strlen($riesig) . ' Byte)');
check(Boegen::pngMasse('kein png') === null && Boegen::pngMasse(substr($klein, 0, 20)) === null && Boegen::pngMasse("\x89PNG\r\n\x1a\n" . str_repeat("\x00", 40)) === null, 'Kopf ohne IHDR oder abgeschnitten: keine Maße');
$alsAdresse = static fn(string $bin): string => 'data:image/png;base64,' . base64_encode($bin);
check(Boegen::png($alsAdresse($klein)) === $klein && Boegen::png($alsAdresse($pngBauen(Boegen::PNG_MAX_BREITE, Boegen::PNG_MAX_HOEHE))) !== null, 'übliche Unterschrift und Bild an der Grenze angenommen');
foreach (['12000 × 12000' => $riesig, 'zu breit' => $pngBauen(Boegen::PNG_MAX_BREITE + 1, 10), 'zu hoch' => $pngBauen(10, Boegen::PNG_MAX_HOEHE + 1), 'Breite 0' => substr_replace($klein, pack('N', 0), 16, 4),
    'Datei zu groß' => $klein . str_repeat("\x00", Boegen::PNG_MAX_BYTES)] as $was => $bild) {
    check(Boegen::png($alsAdresse($bild)) === null && !Boegen::pngZulaessig($bild), "Unterschrift abgelehnt: $was");
}
try { Boegen::antwortenPruefen($probe, ['j' => 'nein', 'u' => $alsAdresse($riesig)]); check(false, 'riesige Unterschrift angenommen'); } catch (InvalidArgumentException) {}
// Das PDF entpackt ein zu großes Bild nie (Speicher!), auch wenn es schon gespeichert ist: stattdessen steht ein Hinweis.
$speicherVorher = memory_get_peak_usage(true);
$pdfRiesig = new PraxisherzFragebogen\Pdf();
$pdfRiesig->bild($riesig, 200, 8);
$pdfRoh = $pdfRiesig->ausgeben('Probe');
check(str_starts_with($pdfRoh, '%PDF') && !str_contains($pdfRoh, '/Im0') && memory_get_peak_usage(true) - $speicherVorher < 32 * 1024 * 1024, 'zu großes Bild wird nicht dekodiert (Speicher: ' . (memory_get_peak_usage(true) - $speicherVorher) . ')');
$eProbe = ['titel' => 'Probe', 'name' => 'Max Mustermann', 'geburtsdatum' => '1980-02-03', 'ausgefuellt' => time(), 'bogen' => $probe, 'punkte' => null, 'geb_ok' => 1, 'von' => 'anna', 'erstellt' => time(), 'freigegeben_von' => ''];
$pdfText = static function (string $pdf): string { preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\) Tj/', $pdf, $m); return implode("\n", $m[1]); };
$pdfMit = PraxisherzFragebogen\Pdf::fragebogen($eProbe, ['antworten' => ['j' => 'nein', 'u' => $alsAdresse($riesig)]], 'Praxis');
$pdfGut = PraxisherzFragebogen\Pdf::fragebogen($eProbe, ['antworten' => ['j' => 'nein', 'u' => $alsAdresse($klein)]], 'Praxis');
check(str_contains($pdfText($pdfMit), 'Unterschrift nicht darstellbar') && !str_contains($pdfText($pdfMit), 'unterschrieben') && !str_contains($pdfMit, '/Im0'), 'PDF mit Hinweis statt riesigem Bild, nicht als unterschrieben ausgegeben');
check(!str_contains($pdfText($pdfGut), 'nicht darstellbar') && (!function_exists('imagecreatefromstring') || str_contains($pdfGut, '/Im0')), 'übliche Unterschrift steht als Bild im PDF');

// ---- Einstellungen und Hilfen ------------------------------------------------------------------------------------------------
check(Einladungen::einstellungen() === ['faktor' => 'geburtsdatum', 'link_tage' => 14, 'behalten_tage' => 30, 'abgelaufen_tage' => 30, 'automatisch' => true, 'pruefung_sperre' => false, 'kontakt_telefon' => 'frage', 'kontakt_email' => 'frage'], 'Vorgaben');
try { Einladungen::einstellungenSpeichern(['faktor' => 'sms', 'link_tage' => '0', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']); check(false, '0 Tage angenommen'); } catch (InvalidArgumentException) {}
check(Einladungen::handy('0170 1234567') === '+491701234567' && Einladungen::handy('0049 170/1234567') === '+491701234567' && Einladungen::handy('12') === '', 'Handynummer');

// ---- Briefkasten starten -------------------------------------------------------------------------------------------------
$geheim = bin2hex(random_bytes(32));
file_put_contents("$dir/bk/daten/config.php", '<?php return ' . var_export(['geheim' => $geheim, 'ticket' => bin2hex(random_bytes(32)), 'salz' => bin2hex(random_bytes(16))], true) . ';');
$port = 0;
for ($i = 0; $i < 20 && !$port; $i++) {
    $p = random_int(20000, 45000);
    $s = @stream_socket_server("tcp://127.0.0.1:$p");
    if ($s) { fclose($s); $port = $p; }
}
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $repo . '/briefkasten/public/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', "$dir/bk-server.log", 'w']], $rohr, $repo . '/briefkasten/public',
    ['BRIEFKASTEN_DATEN' => "$dir/bk/daten", 'BRIEFKASTEN_TEST' => '1', 'PATH' => '/usr/bin:/bin']);
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }
$url = "http://127.0.0.1:$port";

/** Anfrage an den Briefkasten wie der Browser; $zeit = vorgestellte Uhrzeit (nur im Testbetrieb). */
function bk(string $url, string $pfad, ?array $daten = null, ?int $zeit = null, array $kopf = []): array {
    $c = curl_init($url . $pfad);
    $h = array_merge(['Content-Type: application/json'], $zeit ? ['X-Test-Zeit: ' . $zeit] : [], $kopf);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h] + ($daten !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($daten)] : []));
    $roh = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    return [$code, json_decode($roh, true) ?? $roh];
}
/** Browser des Patienten: Rechenaufgabe lösen und Antworten mit formular.js verschlüsseln. */
function browser(string $repo, string $ticket, int $bits, array $daten, string $schluessel, string $id): array {
    $js = 'require(process.argv[1].replace("formular.js", "pq.js")); const f = require(process.argv[1]); (async () => { const zahl = await f.rechnen(process.argv[2], +process.argv[3]);'
        . ' const paket = await f.verschluesseln(JSON.parse(process.argv[4]), process.argv[5], process.argv[6]); const abdruck = await f.abdruck(process.argv[5]);'
        . ' process.stdout.write(JSON.stringify({zahl, paket, abdruck})); })().catch(e => { console.error(e); process.exit(1); });';
    $p = proc_open(['node', '-e', $js, $repo . '/briefkasten/public/formular.js', $ticket, (string)$bits, json_encode($daten), $schluessel, $id], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
    $out = (string)stream_get_contents($r[1]);
    $err = (string)stream_get_contents($r[2]);
    check(proc_close($p) === 0, 'node: ' . $err);
    return json_decode($out, true);
}

// ---- Einrichten ------------------------------------------------------------------------------------------------------------
try { Postfach::adressePruefen('http://fragebogen.example.org'); check(false, 'http erlaubt'); } catch (InvalidArgumentException) {}
check(Postfach::adressePruefen('fragebogen.example.org/') === 'https://fragebogen.example.org', 'Adresse vereinheitlicht');
Postfach::einrichten($k, $url, str_repeat('0', 64));
$s = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check(!$s['ok'] && str_contains($s['meldung'], 'Verbindungsschlüssel'), 'falscher Schlüssel abgelehnt: ' . $s['meldung']);
Postfach::einrichten($k, $url, $geheim);
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Abgleich ohne Inhalt');
check(Speicher::wert('bk_schluessel') !== '' && !str_contains(Speicher::wert('bk_schluessel'), $geheim), 'Verbindungsschlüssel nur verschlüsselt gespeichert');
// Datenschutz und Impressum der Praxis für die Fußzeile des Briefkastens
foreach (['http://praxis.example.org/ds', 'https://a@praxis.example.org/', 'https://praxis.example.org/"x'] as $falsch) {
    try { Postfach::rechtlichesSpeichern(['datenschutz' => $falsch]); check(false, 'ungültiger Link angenommen: ' . $falsch); } catch (InvalidArgumentException) {}
}
// Adressen aus Einrichtung → Praxisdaten → Internet; eigene gehen vor, gleiche werden nicht doppelt geführt
Postfach::praxisMerken(['datenschutz' => 'https://praxis.example.org/ds/', 'impressum' => 'https://praxis.example.org/imp/']);
check(Postfach::rechtliches() === ['datenschutz' => 'https://praxis.example.org/ds/', 'impressum' => 'https://praxis.example.org/imp/'] && Postfach::rechtlichesEigen() === ['datenschutz' => '', 'impressum' => ''], 'Adressen aus den Praxisdaten');
Postfach::rechtlichesSpeichern(['datenschutz' => 'https://praxis.example.org/ds/', 'impressum' => 'https://anders.example.org/']);
Postfach::praxisMerken(['datenschutz' => 'https://praxis.example.org/ds/', 'impressum' => 'https://praxis.example.org/imp/']);
check(Postfach::rechtlichesEigen() === ['datenschutz' => '', 'impressum' => 'https://anders.example.org/'] && Postfach::rechtliches()['impressum'] === 'https://anders.example.org/', 'nur die abweichende Adresse bleibt eigen');
Postfach::praxisMerken([]);
Postfach::rechtlichesSpeichern(['datenschutz' => 'praxis.example.org/datenschutz/', 'impressum' => 'https://praxis.example.org/impressum/']);
check(Postfach::rechtliches() === ['datenschutz' => 'https://praxis.example.org/datenschutz/', 'impressum' => 'https://praxis.example.org/impressum/'], 'Links gespeichert');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Abgleich mit Links');
$bkDb = new PDO('sqlite:' . "$dir/bk/daten/briefkasten.sqlite");
check($bkDb->query('SELECT datenschutz || " " || impressum FROM rechtliches')->fetchColumn() === 'https://praxis.example.org/datenschutz/ https://praxis.example.org/impressum/', 'Links im Briefkasten');
$kopfOk = ['content-security-policy' => "default-src 'none'; script-src 'self'; connect-src 'self'; form-action 'none'; base-uri 'none'"];
$seiteMit = static fn(string $zusatz) => Pruefung::seite(['kopf' => $kopfOk, 'text' => '<main></main><script src="/formular.js?v=1" defer></script>' . Pruefung::fuss(Postfach::rechtliches()) . $zusatz], '', 'f')['fehler'];
check($seiteMit('') === [] && $seiteMit('<a href="https://boese.example.org/">x</a>') !== [], 'Prüfung: nur die eingestellte Fußzeile darf Links haben');

// ---- Echtheitsprüfung des Briefkastens ----------------------------------------------------------------------------------------
check(Pruefung::stand() === null && Pruefung::faellig(), 'noch nie geprüft, also fällig');
$e = Pruefung::jetzt();
check($e['stufe'] === 'ok' && $e['version'] === trim((string)file_get_contents($repo . '/briefkasten/VERSION')), 'echter Briefkasten besteht die Prüfung: ' . $e['meldung']);
check(!Pruefung::faellig() && Pruefung::lauf() === null, 'nächste Prüfung erst nach einigen Minuten');
check((int)Speicher::wert('bk_pruefung_naechste') - time() >= Pruefung::ABSTAND_MIN - 2 && (int)Speicher::wert('bk_pruefung_naechste') - time() <= Pruefung::ABSTAND_MAX + 2, 'zufälliger Abstand');
check(Pruefung::lauf(time() + Pruefung::ABSTAND_MAX + 5) !== null, 'später wieder fällig');
check(!Pruefung::veraendert() && !array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => str_contains($h['titel'], 'verändert')), 'kein Alarm bei unverändertem Briefkasten');
$echt = static function (string $u) use ($url): array {
    $c = curl_init($u);
    $kopf = [];
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => static function ($ch, string $z) use (&$kopf): int { if (str_contains($z, ':')) { [$n, $w] = explode(':', $z, 2); $kopf[strtolower(trim($n))] = trim($w); } return strlen($z); }]);
    $t = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    return ['code' => $code, 'kopf' => $kopf, 'text' => $t];
};
$mit = static function (callable $aendern) use ($echt): \Closure {
    return static function (string $u) use ($echt, $aendern): ?array { return $aendern($u, $echt($u)); };
};
// Manipuliertes Skript: ein einziges zusätzliches Zeichen genügt.
Pruefung::$holer = $mit(fn($u, $a) => str_contains($u, '/formular.js') ? ['text' => $a['text'] . ' ']  + $a : $a);
$e = Pruefung::jetzt();
check($e['stufe'] === 'abweichung' && $e['abweichend'] === ['formular.js'], 'verändertes Skript erkannt: ' . json_encode($e));
check(Pruefung::veraendert(), 'Veränderung ist festgehalten');
$h = array_values(array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => str_contains($h['titel'], 'verändert')));
check(count($h) === 1 && $h[0]['stufe'] === 'err' && str_contains($h[0]['text'], 'formular.js') && !str_contains(json_encode($h), 'example'), 'rote Warnung für das Team');
check(count(Postfach::ueberblick()) === 2 && Postfach::ueberblick()[1]['state'] === 'error', 'Einrichtungs-Überblick zeigt die Veränderung');
// Sperre nur, wenn gewünscht
$bogenFuerSperre = $alle[1]['id'] ?? $alle[0]['id'];
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'pruefung_sperre' => '1']);
check(Einladungen::einstellungen()['pruefung_sperre'] === true, 'Sperre eingeschaltet');
try { Einladungen::anlegen($k, $bogenFuerSperre, ['pid' => 'p-1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01'], false, 'anna'); check(false, 'Einladung trotz Sperre'); }
catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'gesperrt'), 'Sperre meldet den Grund'); }
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
check(Einladungen::einstellungen()['pruefung_sperre'] === false, 'Sperre wieder aus (Vorgabe: nur warnen)');
// Weitere Veränderungen
$fall = [
    'Skript eingeschleust' => fn($u, $a) => str_contains($u, '/f/') ? ['text' => str_replace('</head>', '<script>alert(1)</script></head>', $a['text'])] + $a : $a,
    'fremdes Skript' => fn($u, $a) => str_contains($u, '/f/') ? ['text' => preg_replace('#<script src="[^"]*formular\.js[^"]*"#', '<script src="https://boese.example.org/x.js"', $a['text'])] + $a : $a,
    'zusätzliche Datei' => fn($u, $a) => str_ends_with($u, '/b') ? ['text' => str_replace('</head>', '<script src="/boese.js?v=1" defer></script></head>', $a['text'])] + $a : $a,
    'Ereignis-Attribut' => fn($u, $a) => str_contains($u, '/f/') ? ['text' => str_replace('<main ', '<main onclick="x()" ', $a['text'])] + $a : $a,
    'iframe' => fn($u, $a) => str_contains($u, '/f/') ? ['text' => str_replace('<main ', '<iframe src="https://boese.example.org"></iframe><main ', $a['text'])] + $a : $a,
    'schwache Sicherheitsregel' => fn($u, $a) => str_contains($u, '/f/') ? ['kopf' => ['content-security-policy' => "default-src 'none'; script-src 'self' 'unsafe-inline'; connect-src 'self'; form-action 'none'; base-uri 'none'"]] + $a : $a,
    'Sicherheitsregel fehlt' => fn($u, $a) => str_contains($u, '/f/') ? ['kopf' => []] + $a : $a,
    'verändertes Stilblatt' => fn($u, $a) => str_contains($u, '/tablet.css') ? ['text' => $a['text'] . "\n"] + $a : $a,
];
foreach ($fall as $name => $aendern) {
    Pruefung::$holer = $mit($aendern);
    $e = Pruefung::jetzt();
    check($e['stufe'] === 'abweichung', "Veränderung erkannt: $name → " . json_encode($e));
}
// Unbekannte Version: nicht vergleichbar, aber kein Alarm
Pruefung::$sollDatei = "$dir/leer.json";
file_put_contents("$dir/leer.json", '{}');
Pruefung::$holer = null;
$e = Pruefung::jetzt();
check($e['stufe'] === 'unbekannt' && !Pruefung::veraendert(), 'unbekannte Version: nur ein Hinweis in den Einstellungen');
Pruefung::$sollDatei = null;
// Nicht erreichbar
Pruefung::$holer = static fn(string $u): ?array => null;
$e = Pruefung::jetzt();
check($e['stufe'] === 'fehler' && !Pruefung::veraendert(), 'nicht erreichbar: kein Alarm wegen Veränderung');
Pruefung::$holer = static fn(string $u): array => ['code' => 404, 'kopf' => [], 'text' => ''];
check(Pruefung::jetzt()['stufe'] === 'fehler', 'Antwort 404: Prüfung nicht möglich');
Pruefung::$holer = null;
check(Pruefung::jetzt()['stufe'] === 'ok' && !Pruefung::veraendert(), 'wieder unverändert: Alarm endet');
check(in_array('Pruefung', array_map(fn($f) => basename($f, '.php'), glob($repo . '/modules/fragebogen/src/*.php')), true), 'Klasse liegt im Modul');

// ---- Einladung, Ausfüllen, Abholen ---------------------------------------------------------------------------------------------
$patient = ['pid' => 'p-4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '0170 1234567', 'email' => 'max@example.org'];
try { Einladungen::anlegen($k, $cat['id'], $patient, false, 'anna'); check(false, 'ausgeschalteter Bogen verschickt'); } catch (InvalidArgumentException) {}
try { Einladungen::anlegen($k, $aufnahme['id'], ['geburtsdatum' => ''] + $patient, false, 'anna'); check(false, 'ohne Geburtsdatum'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Geburtsdatum'), 'Meldung Geburtsdatum'); }
check(Einladungen::verfahren() === (Mlkem::verfuegbar() ? ['hybrid' => true, 'grund' => ''] : ['hybrid' => false, 'grund' => 'mlkem']), 'Verfahren hängt nur an ML-KEM');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'erster Abgleich');
$neu = Einladungen::anlegen($k, $aufnahme['id'], $patient, true, 'anna');
check($neu['code'] === '' && preg_match('/^[A-Za-z0-9_-]{22}$/D', $neu['id']) === 1, 'Einladung ohne SMS-Code (Einstellung „nur Geburtsdatum“)');
$e = Einladungen::eins($neu['id']);
check($e['status'] === 'neu' && $e['geheim'] !== '' && !str_contains($e['geheim'], 'PRIVATE'), 'geheimer Schlüssel nur verschlüsselt');
$bund = (string)base64_decode($e['schluessel'], true);
check(Mlkem::verfuegbar() ? (strlen($bund) === 1220 && str_starts_with($bund, 'PHQ1')) : strlen($bund) === 91, 'neue Einladung: Hybridschlüssel (X25519 + ML-KEM-768), sonst P-256');
[$ersatzOeff, $ersatzGeheim] = (static function () { Mlkem::$python = '/nonexistent/python3'; try { return Einladungen::schluesselPaar(); } finally { Mlkem::$python = null; } })();
check(strlen((string)base64_decode($ersatzOeff, true)) === 91 && str_contains($ersatzGeheim, 'PRIVATE'), 'ohne ML-KEM: Ersatzverfahren P-256');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'] && Einladungen::eins($neu['id'])['status'] === 'offen', 'hochgeladen');
$db = new PDO('sqlite:' . "$dir/bk/daten/briefkasten.sqlite");
$roh = (string)$db->query('SELECT inhalt || schluessel || sms FROM einladungen')->fetchColumn();
check($roh !== '' && !str_contains($roh, 'Mustermann') && !str_contains($roh, '1970') && !str_contains($roh, '01.04.') && str_contains($roh, 'Aufnahmebogen'), 'Briefkasten kennt keine Patientendaten');
$link = Einladungen::link($e);
check(str_starts_with($link, $url . '/f/' . $neu['id'] . '#') && !str_contains($link, 'Muster'), 'Link ohne Patientendaten');

[$code, $seite] = bk($url, '/f/' . $neu['id']);
check($code === 200 && is_string($seite) && str_contains($seite, 'formular.js') && !str_contains($seite, 'Aufnahmebogen'), 'Seite für den Patienten (Inhalt erst per Skript)');
[$code, $auf] = bk($url, '/f/' . $neu['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && $auf['titel'] === 'Aufnahmebogen' && $auf['praxis'] === 'Praxis Dr. med. Erika Beispiel' && count($auf['bogen']['bausteine']) === count(Boegen::fuerBriefkasten(Boegen::fuerPatient($aufnahme['daten'], '', Boegen::alter('1970-04-01', time())))['bausteine']), 'Fragebogen geöffnet');
$antworten = ['grund' => 'Kontrolle', 'med' => 'ja', 'medw' => 'Ramipril 5 mg', 'all' => 'nein', 'allw' => 'versteckt', 'erkr' => [0, 2], 'groesse' => '180', 'rauch' => 0];
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $neu['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => $antworten], $auf['schluessel'], $neu['id']);
check($b['abdruck'] === explode('#', $link)[1], 'Schlüsselabdruck im Browser gleich wie im Link');
check(($b['paket']['v'] ?? 0) === (Mlkem::verfuegbar() ? 2 : 1) && (!Mlkem::verfuegbar() || strlen((string)base64_decode($b['paket']['kem'], true)) === 1088), 'Browser verschlüsselt hybrid (Fassung 2)');
[$code, $j] = bk($url, '/f/' . $neu['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']]);
check($code === 400 && str_contains($j['fehler'], 'langsamer'), 'zu schnell abgeschickt');
[$code, $j] = bk($url, '/f/' . $neu['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => '1', 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 400, 'falsche Rechenaufgabe');
[$code, $j] = bk($url, '/f/' . $neu['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 200 && ($j['ok'] ?? false), 'abgeschickt: ' . json_encode($j));
[$code] = bk($url, '/f/' . $neu['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 25);
check($code === 410, 'nur einmal');
[$code, $j] = bk($url, '/f/' . $neu['id'] . '/oeffnen', ['code' => '']);
check($code === 410, 'ausgefüllter Link öffnet nicht mehr');
check(!str_contains((string)$db->query('SELECT paket FROM antworten')->fetchColumn(), 'Ramipril'), 'Briefkasten hat nur Geheimtext');

$s = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check($s['ok'] && $s['neu'] === 1, 'abgeholt: ' . json_encode($s));
$e = Einladungen::eins($neu['id']);
$inhalt = Einladungen::antworten($k, $e);
check($e['status'] === 'ausgefuellt' && (int)$e['geb_ok'] === 1 && $e['geheim'] === '' && $inhalt['antworten']['medw'] === 'Ramipril 5 mg' && !isset($inhalt['antworten']['allw']), 'entschlüsselt und geprüft');
check(!str_contains($e['antworten'], 'Ramipril'), 'Antworten verschlüsselt gespeichert');
check((int)$db->query('SELECT COUNT(*) FROM antworten')->fetchColumn() === 0 && (int)$db->query('SELECT COUNT(*) FROM einladungen')->fetchColumn() === 0, 'nach der Quittung im Briefkasten gelöscht');

// ---- Mehrere Fragebögen in einer Einladung (Sammelbogen): ein Link, nach dem Eingang je Bogen aufgeteilt -------------------------
$zweit = Boegen::speichern(0, 'Zweiter Testbogen', 'Erfundene Fragen', true, ['einleitung' => 'Noch ein paar Fragen.', 'kategorie' => 'Test', 'bausteine' => [
    ['id' => 'grund', 'typ' => 'text', 'frage' => 'Welcher andere Grund?'],
    ['id' => 'ja1', 'typ' => 'janein', 'frage' => 'Treiben Sie Sport?', 'pflicht' => true],
    ['id' => 'wie', 'typ' => 'text', 'frage' => 'Welchen Sport?', 'wenn' => ['id' => 'ja1', 'wert' => 'ja']]]], 'anna');
check(\PraxisherzFragebogen\Auswahl::kategorie(Boegen::eins($zweit)) === 'Test', 'Kategorie gespeichert');
try { Einladungen::anlegen($k, [], $patient, false, 'anna'); check(false, 'leere Auswahl angenommen'); } catch (InvalidArgumentException) {}
try { Einladungen::anlegen($k, array_fill(0, 7, $zweit), $patient, false, 'anna'); } catch (InvalidArgumentException) { check(false, 'doppelte Bögen zählen nur einmal'); }
$grp = Einladungen::anlegen($k, [$zweit, $aufnahme['id']], $patient, false, 'anna');
$e = Einladungen::eins($grp['id']);
$teile = json_decode($e['teile'], true);
check(count($teile) === 2 && $teile[0]['bogen_id'] === $zweit && $e['titel'] === 'Zweiter Testbogen · Aufnahmebogen', 'Sammelbogen mit zwei Teilen in der gewählten Reihenfolge');
$neuGrund = array_search('grund', $teile[1]['ids'], true);
check($neuGrund !== false && $neuGrund !== 'grund' && ($teile[0]['ids']['grund'] ?? '') === 'grund', 'doppelte Kennung im zweiten Teil umbenannt');
$ids = array_column($e['bogen']['bausteine'], 'id');
check(count($ids) === count(array_unique($ids)) && $e['bogen']['bausteine'][0]['typ'] === 'info' && $e['bogen']['bausteine'][0]['frage'] === 'Zweiter Testbogen', 'Kennungen eindeutig, vor jedem Teil sein Titel');
check(str_contains(Einladungen::welche($e), '„Zweiter Testbogen“ und „Aufnahmebogen“'), 'E-Mail nennt beide Bögen');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Sammelbogen hochgeladen');
[$code, $auf] = bk($url, '/f/' . $grp['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && $auf['titel'] === 'Zweiter Testbogen · Aufnahmebogen' && count($auf['bogen']['bausteine']) === count(Boegen::fuerBriefkasten($e['bogen'])['bausteine']), 'Briefkasten zeigt den Sammelbogen wie einen Bogen');
$ant = ['grund' => 'Beratung', 'ja1' => 'ja', 'wie' => 'Schwimmen', $neuGrund => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'rauch' => 0];
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $grp['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => $ant], $auf['schluessel'], $grp['id']);
[$code, $j] = bk($url, '/f/' . $grp['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 200, 'Sammelbogen abgeschickt: ' . json_encode($j));
$s = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check($s['ok'] && $s['neu'] === 1, 'Sammelbogen abgeholt: ' . json_encode($s));
$z = Speicher::pdo()->prepare('SELECT id FROM einladungen WHERE gruppe = ? ORDER BY rowid');
$z->execute([$grp['id']]);
$teilIds = $z->fetchAll(PDO::FETCH_COLUMN);
check(count($teilIds) === 2 && $teilIds[0] === $grp['id'], 'nach dem Eingang zwei ausgefüllte Bögen');
$t1 = Einladungen::eins($teilIds[0]);
$t2 = Einladungen::eins($teilIds[1]);
$i1 = Einladungen::antworten($k, $t1);
$i2 = Einladungen::antworten($k, $t2);
check($t1['status'] === 'ausgefuellt' && (int)$t1['bogen_id'] === $zweit && $t1['titel'] === 'Zweiter Testbogen' && $t1['teile'] === '' && $i1['antworten'] === ['grund' => 'Beratung', 'ja1' => 'ja', 'wie' => 'Schwimmen'], 'erster Teil mit seinen Antworten');
check($t2['status'] === 'ausgefuellt' && (int)$t2['bogen_id'] === $aufnahme['id'] && $t2['name'] === $t1['name'] && (int)$t2['geb_ok'] === 1 && ($i2['antworten']['grund'] ?? '') === 'Kontrolle'
    && !isset($i2['antworten']['ja1']) && $t2['geheim'] === '' && !str_contains($t2['antworten'], 'Kontrolle'), 'zweiter Teil mit ursprünglichen Kennungen, verschlüsselt');
check(str_contains(Pdf::fragebogen($t2, $i2, 'Praxis'), 'Aufnahmebogen'), 'PDF je Teil');
check(\PraxisherzFragebogen\Auswahl::zuletzt('anna')[0] === $zweit && \PraxisherzFragebogen\Auswahl::zuletzt('anna')[1] === (int)$aufnahme['id'], 'zuletzt geschickt nennt die Bögen der Gruppe');
// Alle in derselben Sekunde (auf langsamen Rechnern der Normalfall): die zuletzt angelegte Einladung bleibt vorn, die Teile beisammen.
\PraxisherzFragebogen\Speicher::pdo()->exec("UPDATE einladungen SET erstellt = 1700000000 WHERE erstellt_von = 'anna'");
check(array_slice(\PraxisherzFragebogen\Auswahl::zuletzt('anna'), 0, 2) === [$zweit, (int)$aufnahme['id']], 'zuletzt geschickt bei gleicher Sekunde');
foreach ($teilIds as $tid) Einladungen::loeschen($tid);

// Ersatzverfahren (P-256) weiter lesbar; ein Paket der falschen Fassung wird verworfen (kein Herabstufen).
Mlkem::$python = '/nonexistent/python3';
$alt = Einladungen::anlegen($k, $aufnahme['id'], $patient, true, 'anna');
Mlkem::$python = null;
check(strlen((string)base64_decode(Einladungen::eins($alt['id'])['schluessel'], true)) === 91, 'Einladung im Ersatzverfahren');
$hy = Einladungen::anlegen($k, $aufnahme['id'], $patient, true, 'anna');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'beide hochgeladen');
foreach ([[$alt['id'], $alt['id'], 1], [$hy['id'], $alt['id'], 0]] as [$ziel, $schl, $soll]) {
    [, $auf2] = bk($url, '/f/' . $ziel . '/oeffnen', ['code' => '']);
    $b2 = browser($repo, $auf2['ticket'], $auf2['bits'], ['v' => 1, 'id' => $ziel, 'geburtsdatum' => '1970-04-01', 'antworten' => $antworten], Einladungen::eins($schl)['schluessel'], $ziel);
    check(($b2['paket']['v'] ?? 0) === 1, 'Paket Fassung 1 bei P-256-Schlüssel');
    [$code] = bk($url, '/f/' . $ziel . '/senden', ['ticket' => $auf2['ticket'], 'zahl' => $b2['zahl'], 'webseite' => '', 'paket' => $b2['paket']], time() + 20);
    check($code === 200, 'abgeschickt');
    $s2 = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
    check($s2['neu'] === $soll && $s2['verworfen'] === 1 - $soll, ($soll ? 'Ersatzverfahren entschlüsselt' : 'Fassung 1 für Hybrid-Einladung verworfen') . ': ' . json_encode($s2));
}
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id IN (?, ?)')->execute([$alt['id'], $hy['id']]);   // spätere Zählungen bleiben gleich
$pdf = Pdf::fragebogen($e, $inhalt, 'Praxis Dr. med. Erika Beispiel');
check(str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, 'Ramipril 5 mg') && str_contains($pdf, 'Max Mustermann') && str_contains($pdf, '%%EOF'), 'PDF');
if (trim((string)shell_exec('command -v pdftotext'))) {
    file_put_contents("$dir/f.pdf", $pdf);
    $text = (string)shell_exec('pdftotext ' . escapeshellarg("$dir/f.pdf") . ' - 2>&1');
    check(str_contains($text, 'Weshalb kommen Sie zu uns?') && str_contains($text, 'Bluthochdruck, Herzerkrankung'), 'PDF lesbar (Umlaute): ' . substr($text, 0, 300));
}
check(Einladungen::hinweise('/fragebogen')[0]['zahl'] === 1 && !str_contains(json_encode(Einladungen::hinweise('/fragebogen')), 'Muster'), 'Hinweis ohne Namen');

// Falsches Geburtsdatum, verändertes Paket, Fangfeld
$z = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
$v = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
$f = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
foreach ([[$z['id'], '1971-01-01', false], [$v['id'], '1970-04-01', true]] as [$id, $geb, $kaputt]) {
    [, $auf] = bk($url, "/f/$id/oeffnen", ['code' => '']);
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $id, 'geburtsdatum' => $geb, 'antworten' => ['grund' => 'x', 'med' => 'nein', 'all' => 'nein']], $auf['schluessel'], $id);
    if ($kaputt) { $ct = base64_decode($b['paket']['ct']); $ct[3] = chr(ord($ct[3]) ^ 1); $b['paket']['ct'] = base64_encode($ct); }
    [$code] = bk($url, "/f/$id/senden", ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
    check($code === 200, 'abgeschickt');
}
[, $auf] = bk($url, '/f/' . $f['id'] . '/oeffnen', ['code' => '']);
[$code] = bk($url, '/f/' . $f['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => '0', 'webseite' => 'http://spam.example.org', 'paket' => []], time() + 20);
check($code === 200 && (int)$db->query('SELECT COUNT(*) FROM antworten WHERE id = ' . $db->quote($f['id']))->fetchColumn() === 0, 'Fangfeld: still verworfen');
$s = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check($s['neu'] === 1 && $s['verworfen'] === 1, 'ein falsches Paket verworfen: ' . json_encode($s));
check((int)Einladungen::eins($z['id'])['geb_ok'] === 0, 'falsches Geburtsdatum markiert');
Einladungen::freigeben($z['id'], 'Anna Muster');
check((int)Einladungen::eins($z['id'])['geb_ok'] === 1 && Einladungen::eins($z['id'])['freigegeben_von'] === 'Anna Muster', 'freigegeben');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
[$code] = bk($url, '/f/' . $v['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && Einladungen::eins($v['id'])['status'] === 'offen', 'nach verändertem Paket gilt der Link wieder');

// Rechtzeitig gesendet, aber erst nach dem Ablauf abgeholt (Praxisserver war aus): Die Antwort geht nicht verloren.
// Eine einzelne ungültige Eingabe in einem Freifeld verwirft nicht den ganzen Bogen, sondern steht als „bitte prüfen“ da.
$sp = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
[, $auf] = bk($url, '/f/' . $sp['id'] . '/oeffnen', ['code' => '']);
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $sp['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'groesse' => 'eins achtzig']], $auf['schluessel'], $sp['id']);
[$code] = bk($url, '/f/' . $sp['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 200, 'abgeschickt (vor dem Ablauf)');
Speicher::pdo()->prepare('UPDATE einladungen SET ablauf = ? WHERE id = ?')->execute([time() - 3600, $sp['id']]);
Einladungen::aufraeumen();
check(Einladungen::eins($sp['id'])['status'] === 'abgelaufen' && Einladungen::eins($sp['id'])['geheim'] !== '', 'abgelaufene Einladung behält ihren Schlüssel vorerst');
$s = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
$esp = Einladungen::eins($sp['id']);
$isp = Einladungen::antworten($k, $esp);
check($s['neu'] === 1 && $s['verworfen'] === 0 && $esp['status'] === 'ausgefuellt' && $esp['geheim'] === '', 'Antwort nach dem Ablauf abgeholt: ' . json_encode($s) . ' ' . $esp['status']);
check($isp['antworten']['grund'] === 'Kontrolle' && !isset($isp['antworten']['groesse']) && ($isp['unklar']['groesse'] ?? '') === 'eins achtzig', 'ungültige Einzelangabe: Rest übernommen, Eingabe zum Prüfen gemerkt: ' . json_encode($isp));
check(str_contains(Pdf::fragebogen($esp, $isp, 'Praxis'), 'bitte pr'), 'PDF nennt die nicht übernommene Eingabe');
check((int)$db->query('SELECT COUNT(*) FROM antworten WHERE id = ' . $db->quote($sp['id']))->fetchColumn() === 0, 'nach der Quittung im Briefkasten gelöscht');
// Streng bleibt die Prüfung ohne Merkliste und bei Auswahlfeldern (dort kann nur ein verändertes Paket falsch sein).
$merk = [];
try { Boegen::antwortenPruefen($aufnahme['daten'], ['grund' => 'x', 'med' => 'vielleicht', 'all' => 'nein'], $merk); check(false, 'ungültige Auswahl angenommen'); } catch (InvalidArgumentException) {}
try { Boegen::antwortenPruefen($aufnahme['daten'], ['grund' => 'x', 'med' => 'nein', 'all' => 'nein', 'groesse' => 'abc']); check(false, 'ohne Merkliste nicht streng'); } catch (InvalidArgumentException) {}

// Zurückziehen
Einladungen::zurueckziehen($f['id']);
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
[$code] = bk($url, '/f/' . $f['id'] . '/oeffnen', ['code' => '']);
check($code === 404 && (int)Einladungen::eins($f['id'])['weg_offen'] === 0, 'zurückgezogen');
try { Einladungen::zurueckziehen($f['id']); check(false, 'doppelt zurückgezogen'); } catch (InvalidArgumentException) {}

// ---- SMS-Code ---------------------------------------------------------------------------------------------------------------
Einladungen::einstellungenSpeichern(['faktor' => 'sms', 'link_tage' => '7', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
try { Einladungen::anlegen($k, $aufnahme['id'], ['telefon' => ''] + $patient, false, 'anna'); check(false, 'SMS-Code ohne Handy'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Handynummer'), 'Meldung Handynummer'); }
$c = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
check(preg_match('/^\d{6}$/D', $c['code']) === 1, 'SMS-Code bei Einstellung „sms“');
$e = Einladungen::eins($c['id']);
check(!str_contains($e['sms_hash'], $c['code']) && (int)$e['ablauf'] - (int)$e['erstellt'] === 7 * 86400, 'nur Prüfwert, Gültigkeit 7 Tage');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
$gesendet = Einladungen::verschicken($k, Einladungen::eins($c['id']), ['sms'], $c['code'], 'Praxis Dr. med. Erika Beispiel');
check($gesendet === ['SMS', 'SMS-Code'], 'Link und Code in zwei SMS');
$sms = array_map(fn($f) => json_decode(file_get_contents($f), true), glob("$dir/ausgang/*.json"));
check(count($sms) === 2 && $sms[0]['an'] === '+491701234567' && !str_contains(json_encode($sms), 'Mustermann') && !str_contains(json_encode($sms), '1970'), 'SMS ohne Namen und Geburtsdatum');
check(count(array_filter($sms, fn($m) => str_contains($m['text'], $c['code']) && !str_contains($m['text'], '/f/'))) === 1, 'Code nicht in der SMS mit dem Link');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => '']);
check($code === 403 && ($j['sms'] ?? false) && !isset($j['bogen']), 'ohne Code kein Fragebogen');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => $c['code'] === '000000' ? '111111' : '000000']);
check($code === 403 && str_contains($j['fehler'], 'Noch 4'), 'falscher Code');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => $c['code']]);
check($code === 200 && isset($j['bogen']), 'richtiger Code');
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);

// ---- „Rückgängig“ nach dem Verschicken ----------------------------------------------------------------------------------------
$liegt = static fn(): int => count(glob("$dir/ausgang/*.json"));
$da = $liegt();
$r1 = Einladungen::anlegen($k, $aufnahme['id'], ['email' => 'max@example.org'] + $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis');
Einladungen::verschicken($k, Einladungen::eins($r1['id']), ['email'], '123456', 'Praxis', 12, true);
$e = Einladungen::eins($r1['id']);
check($liegt() === $da + 2 && Einladungen::rueckRest($k, $e) === 5 && Einladungen::rueckRest($k, $e, time() + 20) === 0, 'E-Mail und SMS-Code warten');
check(Einladungen::zuruecknehmen($k, $r1['id']) === 'neu' && $liegt() === $da && Einladungen::eins($r1['id'])['status'] === 'zurueckgezogen' && Einladungen::nachrichtenStand($k, Einladungen::eins($r1['id'])) === [], 'nichts verschickt, Einladung weg');
$r2 = Einladungen::anlegen($k, $aufnahme['id'], ['email' => 'max@example.org'] + $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis');
Einladungen::verschicken($k, Einladungen::eins($r2['id']), ['sms'], '', 'Praxis');
check(Einladungen::rueckRest($k, Einladungen::eins($r2['id'])) === 0 && str_contains((string)(function () use ($k, $r2) { try { Einladungen::zuruecknehmen($k, $r2['id']); } catch (InvalidArgumentException $x) { return $x->getMessage(); } })(), 'Zu spät'), 'ohne Wartezeit kein Rückgängig');
Einladungen::verschicken($k, Einladungen::eins($r2['id']), ['email'], '', 'Praxis', 12);
check(Einladungen::zuruecknehmen($k, $r2['id']) === 'link' && Einladungen::eins($r2['id'])['status'] === 'offen' && Einladungen::eins($r2['id'])['wege'] === 'sms' && count(Einladungen::nachrichtenStand($k, Einladungen::eins($r2['id']))) === 1, 'erneutes Schicken zurückgenommen, Einladung bleibt');
Einladungen::verschicken($k, Einladungen::eins($r2['id']), ['email'], '', 'Praxis', 12);
$jobs = json_decode(Einladungen::eins($r2['id'])['nachrichten'], true); $datei = "$dir/ausgang/" . end($jobs)['job'] . '.json';
file_put_contents($datei, json_encode(['ab' => time() + 1] + json_decode(file_get_contents($datei), true)));
try { Einladungen::zuruecknehmen($k, $r2['id']); check(false, 'kurz vor dem Versand zurückgenommen'); } catch (InvalidArgumentException) { check(is_file($datei), 'zu spät: geht hinaus'); }
Einladungen::zurueckziehen($r2['id']); Einladungen::abgleichen($k, 'Praxis');

// ---- Unterschrift des Abgleichs -------------------------------------------------------------------------------------------
$t = time();
$koerper = json_encode(['zeit' => $t, 'neu' => [], 'weg' => [], 'quittung' => []]);
$sig = hash_hmac('sha256', $t . "\n" . $koerper, $geheim);
[$code] = bk($url, '/v1/abgleich', json_decode($koerper, true), null, ['X-Praxisherz-Zeit: ' . $t, 'X-Praxisherz-Signatur: ' . str_repeat('a', 64)]);
check($code === 403, 'falsche Unterschrift');
$c1 = curl_init("$url/v1/abgleich");
curl_setopt_array($c1, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_HTTPHEADER => ['X-Praxisherz-Zeit: ' . $t, 'X-Praxisherz-Signatur: ' . $sig]]);
curl_exec($c1);
check((int)curl_getinfo($c1, CURLINFO_RESPONSE_CODE) === 200, 'richtige Unterschrift');
curl_exec($c1);
check((int)curl_getinfo($c1, CURLINFO_RESPONSE_CODE) === 403, 'Wiederholung abgelehnt');
$alt = time() - 600;
$koerper = json_encode(['zeit' => $alt]);
[$code] = bk($url, '/v1/abgleich', ['zeit' => $alt], null, ['X-Praxisherz-Zeit: ' . $alt, 'X-Praxisherz-Signatur: ' . hash_hmac('sha256', $alt . "\n" . $koerper, $geheim)]);
check($code === 403, 'alte Uhrzeit abgelehnt');

// ---- Ablauf und Aufbewahrung --------------------------------------------------------------------------------------------------
Speicher::pdo()->prepare('UPDATE einladungen SET ablauf = ? WHERE id = ?')->execute([time() - 3600, $v['id']]);
Einladungen::aufraeumen();
check(Einladungen::eins($v['id'])['status'] === 'abgelaufen' && Einladungen::eins($v['id'])['geheim'] !== '', 'abgelaufen; Schlüssel bleibt für spät abgeholte Antworten');
Speicher::pdo()->prepare('UPDATE einladungen SET ablauf = ? WHERE id = ?')->execute([time() - 32 * 86400, $v['id']]);
Einladungen::aufraeumen();
check(Einladungen::eins($v['id'])['status'] === 'abgelaufen' && Einladungen::eins($v['id'])['geheim'] === '', 'einen Monat nach dem Ablauf: Schlüssel gelöscht');
Einladungen::abgelegt($neu['id'], 'Anna Muster', 'p-4711');
Speicher::pdo()->prepare('UPDATE einladungen SET abgelegt = ? WHERE id = ?')->execute([time() - 31 * 86400, $neu['id']]);
Speicher::pdo()->prepare('UPDATE einladungen SET geaendert = ? WHERE id = ?')->execute([time() - 31 * 86400, $v['id']]);
Einladungen::aufraeumen();
check(Einladungen::eins($neu['id']) === null && Einladungen::eins($v['id']) === null && Einladungen::eins($z['id']) !== null, 'nach den Fristen gelöscht, nicht Abgelegtes bleibt');
check(Einladungen::zaehler()['ausgefuellt'] === 2, 'Zähler (falsches Geburtsdatum freigegeben und spät abgeholt)');

// ---- Start aus T2med: Zuordnung -----------------------------------------------------------------------------------------------
check(Start::passt(['pid' => 'p-1', 'name' => 'A', 'geburtsdatum' => ''], ['pid' => 'p-1']) && !Start::passt(['pid' => 'p-1', 'name' => 'A', 'geburtsdatum' => ''], ['pid' => 'p-2']), 'Zuordnung über T2med-Kennung');
check(Start::passt(['pid' => '', 'name' => 'Max  Mustermann', 'geburtsdatum' => '1970-04-01'], ['pid' => 'x', 'name' => 'max mustermann', 'geburtsdatum' => '1970-04-01'])
    && !Start::passt(['pid' => '', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-02'], ['pid' => 'x', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']), 'Zuordnung über Name und Geburtsdatum');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k1', json_encode(['pid' => 'p-4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']), $k->verschluesseln('tok', 't2med'), time() + 100]);
Speicher::pdo()->prepare('INSERT INTO starts (hash, kontext, bis) VALUES (?, ?, ?)')->execute([hash('sha256', str_repeat('c', 64)), 'k1', time() + 100]);
check(Start::einloesen(str_repeat('c', 64))['name'] === 'Max Mustermann' && Start::einloesen(str_repeat('c', 64)) === null, 'Startcode einmal');
check(Start::token($k, 'k1') === 'tok' && Start::token($k, 'k2') === null, 'Token je Kontext');

// ---- Logik im Browser (formular.js) ----------------------------------------------------------------------------------------
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]); const o = [];'
    . 'o.push(f.folge(b, {}).map(x => x.id).join(","), f.folge(b, {j: "ja"}).map(x => x.id).join(","));'
    . 'o.push(f.pruefen(b.bausteine[0], undefined), f.pruefen({typ: "zahl", min: 1}, "0"), f.pruefen({typ: "zahl"}, "1,5"));'
    . 'o.push(JSON.stringify(f.auswahl(b, {j: "nein", w: "x", s: 3})), f.antwortText(b.bausteine[4], [0, 2]));'
    . 'process.stdout.write(JSON.stringify(o));';
$o = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg(json_encode($probe))), true);
check($o[0] === 'j,s,a,m,u' && $o[1] === 'j,w,s,a,m,u', 'Folgefrage nur bei passender Antwort');
// Bedingung nach freien Eingaben: „nicht leer“ bzw. „leer“ – Server und Browser rechnen gleich.
$frei = Boegen::pruefen(['bausteine' => [
    ['id' => 't', 'typ' => 'text', 'frage' => 'Hausarzt'],
    ['id' => 'v', 'typ' => 'text', 'frage' => 'Seit wann dort?', 'pflicht' => true, 'wenn' => ['id' => 't', 'op' => 'gefuellt', 'wert' => 'egal']],
    ['id' => 'l', 'typ' => 'janein', 'frage' => 'Sollen wir einen empfehlen?', 'wenn' => ['id' => 't', 'op' => 'leer']],
]]);
check($frei['bausteine'][1]['wenn'] === ['id' => 't', 'op' => 'gefuellt'] && $frei['bausteine'][2]['wenn'] === ['id' => 't', 'op' => 'leer'], 'Bedingung „nicht leer“/„leer“ gespeichert: ' . json_encode($frei['bausteine']));
try { Boegen::pruefen(['bausteine' => [['id' => 't', 'typ' => 'text', 'frage' => 'x'], ['id' => 'v', 'typ' => 'text', 'frage' => 'y', 'wenn' => ['id' => 't', 'op' => 'quatsch']]]]); check(false, 'unbekannte Bedingung angenommen'); } catch (InvalidArgumentException) {}
try { Boegen::antwortenPruefen($frei, ['t' => 'Dr. Beispiel']); check(false, 'Pflicht-Folgefrage nach ausgefülltem Text fehlt'); } catch (InvalidArgumentException) {}
check(array_keys(Boegen::antwortenPruefen($frei, ['t' => 'Dr. Beispiel', 'v' => '2020', 'l' => 'ja'])) === ['t', 'v'] && array_keys(Boegen::antwortenPruefen($frei, ['v' => '2020', 'l' => 'ja'])) === ['l'], 'Folgefragen nach „nicht leer“/„leer“ auf dem Server');
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]);'
    . 'process.stdout.write(JSON.stringify([{}, {t: ""}, {t: "  "}, {t: "Dr. Beispiel"}].map(a => f.folge(b, a).map(x => x.id).join(","))));';
$o2 = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg(json_encode($frei))), true);
check($o2 === ['t,l', 't,l', 't,l', 't,v'], 'Folgefragen nach „nicht leer“/„leer“ im Browser: ' . json_encode($o2));
check($o[2] !== '' && $o[3] !== '' && $o[4] === '', 'Prüfung im Browser');
check($o[5] === '{"j":"nein","s":3}' && $o[6] === 'A, C', 'nur sichtbare Antworten gehen mit');


// ---- Fragebogen 2: Patient, Rechenfelder, Akte, Sprachen, Übersetzung, Kontakt -------------------------------------------
$auf = $aufnahme['daten'];
$ids = static fn(array $b) => array_column($b['bausteine'], 'id');
check(in_array('schw', $ids(Boegen::fuerPatient($auf, 'w', 30)), true) && !in_array('schw', $ids(Boegen::fuerPatient($auf, 'm', 30)), true)
    && !in_array('schw', $ids(Boegen::fuerPatient($auf, 'w', 60)), true) && in_array('schw', $ids(Boegen::fuerPatient($auf, '', null)), true), 'Frage nur für Frauen von 12 bis 55');
check(Boegen::geschlecht('female') === 'w' && Boegen::geschlecht('unknown') === '' && Boegen::alter('1970-04-01', strtotime('2026-12-01')) === 56, 'Geschlecht und Alter');
$bk = Boegen::fuerBriefkasten(Boegen::fuerPatient($auf, 'm', 56));
$bkJson = json_encode($bk);
check(!in_array('bmi', $ids($bk), true) && !str_contains($bkJson, '"kurz"') && !str_contains($bkJson, '"nur"') && !str_contains($bkJson, 'alter_min'), 'Briefkasten ohne Rechenfelder, Akte-Angaben und Bedingungen');
$ant = Boegen::antwortenPruefen($auf, ['grund' => 'Kontrolle', 'med' => 'ja', 'medw' => 'Ramipril', 'all' => 'nein', 'groesse' => '180', 'gewicht' => '81', 'op' => 'nein', 'handy' => '0170 1234567', 'mail' => 'max@example.org']);
$er = Boegen::ergebnisse($auf, $ant);
check($er[0]['titel'] === 'BMI' && $er[0]['text'] === '25' && $er[0]['stufe'] === 'Übergewicht', 'BMI 25 = Übergewicht');
$akte = Boegen::akteText($auf, ['antworten' => $ant], 'Aufnahmebogen');
check(str_starts_with($akte, "Aufnahmebogen\nAnlass: Kontrolle\n") && str_contains($akte, "\nMedikation: Ramipril") && !str_contains($akte, '; ') && str_contains($akte, 'BMI: 25 (Übergewicht)')
    && !str_contains($akte, 'OPs') && !str_contains($akte, '0170') && !str_contains($akte, 'Weshalb'), 'Akteneintrag mit Kurztexten: ' . $akte);
// Eigener Eintragstyp in T2med: nur die festen Arten; das Kürzel kommt aus den Einstellungen, davor steht „Pat:“.
check(array_keys(Boegen::EINTRAEGE) === ['familie', 'sozial', 'alkohol'], 'Eintragstypen: nur die vom Nutzer genannten');
$et = Boegen::pruefen(['bausteine' => [['id' => 'fam', 'typ' => 'text', 'frage' => 'Krankheiten in der Familie?', 'eintrag' => 'familie'],
    ['id' => 'soz', 'typ' => 'text', 'frage' => 'Familienstand, Kinder?', 'kurz' => 'Familie', 'eintrag' => 'sozial'], ['id' => 'alk', 'typ' => 'text', 'frage' => 'Alkohol?', 'eintrag' => 'alkohol'],
    ['id' => 'so', 'typ' => 'text', 'frage' => 'Sonstiges?', 'kurz' => 'Sonstiges']]]);
check($et['bausteine'][0]['eintrag'] === 'familie' && !str_contains(json_encode(Boegen::fuerBriefkasten($et)), '"eintrag"'), 'Eintragstyp gespeichert, geht nicht an den Briefkasten');
try { Boegen::pruefen(['bausteine' => [['typ' => 'text', 'frage' => 'x', 'eintrag' => 'rauchen']]]); check(false, 'erfundener Eintragstyp angenommen'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'unbekannter Eintragstyp'), 'Meldung Eintragstyp'); }
$etInhalt = ['antworten' => ['fam' => 'Vater Herzinfarkt', 'soz' => 'ledig, 2 Kinder', 'alk' => '', 'so' => 'nichts']];
// Vorgabe: die Kürzel der Karteikartentypen von T2med (fa, soz, alc), solange die Praxis nichts gespeichert hat
check(Boegen::eintragKuerzel() === ['familie' => 'fa', 'sozial' => 'soz', 'alkohol' => 'alc'], 'Vorgabe der Kürzel wie in T2med');
check(Boegen::akteEintraegeTyp($et, $etInhalt) === [['kuerzel' => 'fa', 'text' => 'Pat: Vater Herzinfarkt'], ['kuerzel' => 'soz', 'text' => 'Pat: Familie: ledig, 2 Kinder']], 'eigene Einträge mit den Kürzeln der Vorgabe: ' . json_encode(Boegen::akteEintraegeTyp($et, $etInhalt), JSON_UNESCAPED_UNICODE));
Boegen::eintragKuerzelSpeichern([]);
check(Boegen::eintragKuerzel() === [] && Boegen::akteEintraegeTyp($et, $etInhalt) === [] && str_contains(Boegen::akteText($et, $etInhalt, 'Bogen'), 'Vater Herzinfarkt'), 'geleert gespeichert: ohne Kürzel bleibt alles im Eintrag des Fragebogens');
Boegen::eintragKuerzelSpeichern(['eintrag_familie' => 'FamA', 'eintrag_sozial' => 'SozA', 'eintrag_alkohol' => '']);
check(Boegen::eintragKuerzel() === ['familie' => 'FamA', 'sozial' => 'SozA'], 'Kürzel gespeichert');
check(Boegen::akteEintraegeTyp($et, $etInhalt) === [['kuerzel' => 'FamA', 'text' => 'Pat: Vater Herzinfarkt'], ['kuerzel' => 'SozA', 'text' => 'Pat: Familie: ledig, 2 Kinder']], 'eigene Einträge: ' . json_encode(Boegen::akteEintraegeTyp($et, $etInhalt), JSON_UNESCAPED_UNICODE));
$etText = Boegen::akteText($et, $etInhalt, 'Bogen');
check(!str_contains($etText, 'Herzinfarkt') && !str_contains($etText, 'ledig') && str_contains($etText, 'Sonstiges: nichts'), 'eigene Einträge nicht doppelt im Eintrag des Fragebogens');
try { Boegen::eintragKuerzelSpeichern(['eintrag_familie' => 'zu langes Kürzel!']); check(false, 'ungültiges Kürzel angenommen'); } catch (InvalidArgumentException $x) { }
Boegen::eintragKuerzelSpeichern([]);
foreach ([['handy' => '12'], ['mail' => 'keine-mail']] as $falsch) {
    try { Boegen::antwortenPruefen($auf, $falsch + ['grund' => 'x', 'med' => 'nein', 'all' => 'nein']); check(false, 'ungültiger Kontakt angenommen'); } catch (InvalidArgumentException) {}
}
try { Boegen::pruefen(['bausteine' => [['typ' => 'zahl', 'id' => 'a', 'frage' => 'x'], ['typ' => 'ergebnis', 'frage' => 'BMI', 'rechnung' => 'bmi', 'groesse' => 'a', 'gewicht' => 'b']]]); check(false, 'BMI ohne Gewicht'); } catch (InvalidArgumentException) {}
// Rauchen: Ja/Nein, Zigaretten je Tag, Jahre und das Rechenfeld Packungsjahre (Zigaretten ÷ 20 × Jahre)
$rauch = Boegen::pruefen(['titel' => 'Rauchen', 'bausteine' => [
    ['id' => 'rauch', 'typ' => 'janein', 'frage' => 'Rauchen Sie?', 'kurz' => 'Raucher'],
    ['id' => 'zig', 'typ' => 'zahl', 'frage' => 'Wie viele Zigaretten rauchen Sie pro Tag?', 'kurz' => 'Zigaretten/Tag', 'wenn' => ['id' => 'rauch', 'wert' => 'ja']],
    ['id' => 'jahre', 'typ' => 'zahl', 'frage' => 'Seit wie vielen Jahren rauchen Sie?', 'kurz' => 'Raucher seit', 'einheit' => 'Jahren', 'wenn' => ['id' => 'rauch', 'wert' => 'ja']],
    ['id' => 'py', 'typ' => 'ergebnis', 'frage' => 'Packungsjahre', 'rechnung' => 'packyears', 'zig' => 'zig', 'jahre' => 'jahre']]]);
$er = Boegen::ergebnisse($rauch, ['rauch' => 'ja', 'zig' => '30', 'jahre' => '15']);
check(count($er) === 1 && $er[0]['wert'] === 22.5 && $er[0]['text'] === '22,5', 'Packungsjahre 30 Zigaretten × 15 Jahre: ' . json_encode($er));
check(Boegen::ergebnisse($rauch, ['rauch' => 'ja', 'zig' => '20', 'jahre' => '10'])[0]['text'] === '10' && Boegen::ergebnisse($rauch, ['rauch' => 'nein']) === [] && Boegen::ergebnisse($rauch, ['rauch' => 'ja', 'zig' => '20']) === [], 'Packungsjahre nur mit beiden Angaben');
$akteR = Boegen::akteText($rauch, ['antworten' => ['rauch' => 'ja', 'zig' => '30', 'jahre' => '15']], 'Rauchen');
check(str_contains($akteR, "Raucher: Ja") && str_contains($akteR, "Zigaretten/Tag: 30") && str_contains($akteR, "Raucher seit: 15 Jahren") && str_contains($akteR, "Packungsjahre: 22,5"), 'Rauchen im Akteneintrag: ' . $akteR);
$akteN = Boegen::akteText($rauch, ['antworten' => ['rauch' => 'nein']], 'Rauchen');
check(str_contains($akteN, 'Raucher: Nein') && !str_contains($akteN, 'Packungsjahre') && !str_contains($akteN, 'nicht berechenbar'), 'Nichtraucher ohne Packungsjahre: ' . $akteN);
check(!in_array('py', array_column(Boegen::fuerBriefkasten($rauch)['bausteine'], 'id'), true), 'Rechenfeld geht nicht an den Briefkasten');
try { Boegen::pruefen(['titel' => 'x', 'bausteine' => [['typ' => 'zahl', 'id' => 'a', 'frage' => 'x'], ['typ' => 'ergebnis', 'frage' => 'py', 'rechnung' => 'packyears', 'zig' => 'a', 'jahre' => 'fehlt']]]); check(false, 'Packungsjahre ohne Jahre'); } catch (InvalidArgumentException) {}
// Art des Eintrags je Frage: eigener Freitext mit Überschrift, Anamnese oder Befund; gleiche Art und Überschrift = ein Eintrag
$eig = ['art' => 'freitext', 'titel' => 'Rauchen'];
$rauch2 = Boegen::pruefen(['titel' => 'Aufnahme', 'bausteine' => [
    ['id' => 'grund', 'typ' => 'text', 'frage' => 'Warum kommen Sie?', 'kurz' => 'Grund'],
    ['id' => 'rauch', 'typ' => 'janein', 'frage' => 'Rauchen Sie?', 'kurz' => 'Raucher', 'eintrag' => $eig],
    ['id' => 'zig', 'typ' => 'zahl', 'frage' => 'Zigaretten pro Tag?', 'kurz' => 'Zigaretten/Tag', 'wenn' => ['id' => 'rauch', 'wert' => 'ja'], 'eintrag' => $eig],
    ['id' => 'jahre', 'typ' => 'zahl', 'frage' => 'Seit wie vielen Jahren?', 'kurz' => 'Raucher seit', 'einheit' => 'Jahren', 'wenn' => ['id' => 'rauch', 'wert' => 'ja'], 'eintrag' => $eig],
    ['id' => 'py', 'typ' => 'ergebnis', 'frage' => 'Packungsjahre', 'rechnung' => 'packyears', 'zig' => 'zig', 'jahre' => 'jahre', 'eintrag' => $eig],
    ['id' => 'vor', 'typ' => 'textlang', 'frage' => 'Vorerkrankungen?', 'kurz' => 'Vorerkrankungen', 'eintrag' => ['art' => 'anamnese', 'titel' => 'Eigenangabe']],
    ['id' => 'info', 'typ' => 'info', 'frage' => 'Danke', 'text' => 'x', 'eintrag' => $eig]]]);
check(!isset($rauch2['bausteine'][6]['eintrag']) && $rauch2['bausteine'][1]['eintrag'] === $eig, 'Eintragsart gespeichert, nicht am Hinweistext');
$inh = ['antworten' => ['grund' => 'Husten', 'rauch' => 'ja', 'zig' => '20', 'jahre' => '10', 'vor' => 'Asthma']];
$haupt = Boegen::akteText($rauch2, $inh, 'Aufnahme');
$eigene = Boegen::akteEintraege($rauch2, $inh);
check($haupt === "Aufnahme\nGrund: Husten", 'gemeinsamer Eintrag ohne die Fragen mit eigenem Eintrag: ' . $haupt);
check($eigene === [['art' => 'freitext', 'titel' => 'Rauchen', 'text' => "Raucher: Ja\nZigaretten/Tag: 20\nRaucher seit: 10 Jahren\nPackungsjahre: 10"], ['art' => 'anamnese', 'titel' => 'Eigenangabe', 'text' => "Eigenangabe\nVorerkrankungen: Asthma"]], 'eigene Einträge: ' . json_encode($eigene, JSON_UNESCAPED_UNICODE));
check(Boegen::akteEintraege($rauch, ['antworten' => ['rauch' => 'ja']]) === [], 'ohne Feld „eintrag“ kein eigener Eintrag');
$bundle = \PraxisherzFragebogen\Fhir::eintragRessource('ctx-1', 'FB', $haupt, time(), $eigene);
$profile = array_map(fn($x) => basename($x['resource']['meta']['profile'][0]), $bundle['entry']);
check($profile === ['FhirApiObservationFreitext|1.0.0', 'FhirApiObservationFreitext|1.0.0', 'FhirApiObservationAnamnese|1.0.0'] && $bundle['entry'][1]['resource']['extension'][0]['valueString'] === 'Rauchen'
    && !isset($bundle['entry'][2]['resource']['extension']) && $bundle['type'] === 'transaction', 'Einträge in einer Transaktion mit passendem Profil: ' . json_encode($profile));
check(!str_contains(json_encode(Boegen::fuerBriefkasten($rauch2)), 'eintrag'), 'Eintragsart geht nicht an den Briefkasten');
foreach ([['art' => 'freitext', 'titel' => ''], ['art' => 'befund', 'titel' => '<b>']] as $falsch) {
    try { Boegen::pruefen(['titel' => 'x', 'bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'x', 'eintrag' => $falsch]]]); check(false, 'falsche Eintragsart angenommen'); } catch (InvalidArgumentException) {}
}
check(!isset(Boegen::pruefen(['titel' => 'x', 'bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'x', 'eintrag' => ['art' => 'unsinn', 'titel' => 'x']]]])['bausteine'][0]['eintrag']), 'unbekannte Eintragsart = gemeinsamer Eintrag');
// Größe und Gewicht für T2med (Vorbereitung): feste Bezeichnung und Einheit im Akteneintrag, Messwerte bereit für die spätere Übertragung
check(str_contains($akte, "\nKörpergröße: 180 cm\n") && str_contains($akte, "\nGewicht: 81 kg"), 'Größe und Gewicht einheitlich im Akteneintrag: ' . $akte);
check(Boegen::messwerte($auf, $ant) === ['groesse' => 180.0, 'gewicht' => 81.0], 'Messwerte aus dem Aufnahmebogen');
$frei = Boegen::pruefen(['bausteine' => [['typ' => 'zahl', 'id' => 'l', 'frage' => 'Länge in Metern', 't2med' => 'groesse'], ['typ' => 'zahl', 'id' => 'w', 'frage' => 'Gewicht']]]);
check(Boegen::messwerte($frei, ['l' => '1,82', 'w' => '70']) === ['groesse' => 182.0], 'Größe in Metern umgerechnet, ohne Markierung kein Gewicht');
try { Boegen::pruefen(['bausteine' => [['typ' => 'zahl', 'id' => 'a', 'frage' => 'x', 't2med' => 'puls']]]); check(false, 'unbekannte T2med-Bedeutung'); } catch (InvalidArgumentException) {}
check(!str_contains(json_encode(Boegen::fuerBriefkasten($auf)), 't2med'), 'Markierung geht nicht in den Briefkasten');
try { Boegen::pruefen(['bausteine' => [['typ' => 'text', 'frage' => 'x', 'nur' => ['alter_min' => 50, 'alter_max' => 20]]]]); check(false, 'Alter verdreht'); } catch (InvalidArgumentException) {}

// Sprachfassung mit (nachgestelltem) DeepL, von Hand verbessert; der Patient füllt auf Türkisch aus
$deepl = new class(['api_key' => 'x', 'url' => 'https://deepl.example.org/v2']) extends PraxisherzFragebogen\Deepl {
    public array $gesehen = [];
    protected function anfrage(string $koerper): array {
        parse_str(str_replace('&text=', '&text[]=', $koerper), $f);
        $this->gesehen = array_merge($this->gesehen, $f['text']);
        return ['status' => 200, 'body' => ['translations' => array_map(fn($t) => ['text' => 'TR:' . $t], $f['text'])]];
    }
};
Boegen::spracheUebersetzen($aufnahme['id'], 'tr', $deepl, 'anna');
$aufTr = Boegen::eins($aufnahme['id'])['daten'];
check(str_starts_with($aufTr['sprachen']['tr']['bausteine']['grund']['frage'], 'TR:Weshalb') && str_starts_with($aufTr['sprachen']['tr']['bausteine']['rauch']['optionen'][1], 'TR:Früher')
    && !in_array('BMI', $deepl->gesehen, true), 'DeepL: Fragen und Antworten übersetzt, Rechenfelder nicht');
Boegen::spracheSpeichern($aufnahme['id'], 'tr', ['grund' => ['frage' => 'Neden geldiniz?']] + $aufTr['sprachen']['tr']['bausteine'], 'Kayıt formu', 'Hoş geldiniz', 'anna');
$aufTr = Boegen::eins($aufnahme['id'])['daten'];
check($aufTr['sprachen']['tr']['bausteine']['grund']['frage'] === 'Neden geldiniz?' && $aufTr['sprachen']['tr']['titel'] === 'Kayıt formu', 'Sprachfassung von Hand verbessert');
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]); f.sprachSetzen("tr"); const x = b.bausteine.find(y => y.id === "grund");'
    . 'process.stdout.write(JSON.stringify([f.txt(b, x, "frage"), f.t("weiter"), f.antwortText(b.bausteine.find(y => y.id === "rauch"), 1, b), Object.keys(f.WOERTER).length]));';
$o = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg(json_encode(Boegen::fuerBriefkasten($aufTr)))), true);
check($o[0] === 'Neden geldiniz?' && $o[1] === 'İleri' && str_starts_with($o[2], 'TR:Früher') && $o[3] === 11, 'Patientenseite auf Türkisch: ' . json_encode($o));

$tr = Einladungen::anlegen($k, $aufnahme['id'], ['geschlecht' => 'male'] + $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
[, $auf2] = bk($url, '/f/' . $tr['id'] . '/oeffnen', ['code' => '']);
check(!in_array('schw', array_column($auf2['bogen']['bausteine'], 'id'), true) && isset($auf2['bogen']['sprachen']['tr']) && !str_contains(json_encode($auf2), 'male'), 'Briefkasten: ohne Frage für Frauen, mit Sprachfassung, ohne Geschlecht');
$b = browser($repo, $auf2['ticket'], $auf2['bits'], ['v' => 1, 'id' => $tr['id'], 'geburtsdatum' => '1970-04-01', 'sprache' => 'tr',
    'antworten' => ['grund' => 'Sırt ağrısı', 'med' => 'nein', 'all' => 'nein', 'handy' => '+49 171 9999999', 'mail' => 'max.neu@example.org']], $auf2['schluessel'], $tr['id']);
bk($url, '/f/' . $tr['id'] . '/senden', ['ticket' => $auf2['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
$e = Einladungen::eins($tr['id']);
$inh = Einladungen::antworten($k, $e);
check($e['status'] === 'ausgefuellt' && $e['geschlecht'] === 'm' && $inh['sprache'] === 'tr', 'Sprache gespeichert');
check(Einladungen::kontakt($e, $inh) === ['telefon' => '+49 171 9999999', 'email' => 'max.neu@example.org'], 'Kontakt aus den Antworten');
check(array_keys(Einladungen::freitexte($e, $inh)) === ['grund'], 'Freitexte');

// Lokale Übersetzung: nachgestellter LibreTranslate-Dienst (prüft den Schlüssel in der Kopfzeile)
file_put_contents("$dir/lt.php", '<?php if (($_SERVER["HTTP_X_PRAXISHERZ_SCHLUESSEL"] ?? "") !== "lt-schluessel-123") { http_response_code(403); echo "{\"error\":\"Schluessel\"}"; return; }'
    . ' $d = json_decode(file_get_contents("php://input"), true); file_put_contents(' . var_export("$dir/lt-anfrage.json", true) . ', json_encode($d));'
    . ' header("Content-Type: application/json"); echo json_encode(["translatedText" => array_map(fn($t) => "DE(" . $d["source"] . "): " . $t, $d["q"])]);');
$ltPort = $port + 1;
$lt = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ltPort", "$dir/lt.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $r2);
register_shutdown_function(static function () use (&$lt) { if (is_resource($lt)) { proc_terminate($lt); proc_close($lt); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $ltPort)) break; usleep(100000); }
try { Einladungen::uebersetzen($k, $e, new PraxisherzFragebogen\Lokal(['url' => "http://127.0.0.1:$ltPort", 'api_key' => 'falsch'])); check(false, 'falscher Schlüssel'); } catch (RuntimeException $x) { check(str_contains($x->getMessage(), 'HTTP 403'), 'Meldung 403'); }
check((new PraxisherzFragebogen\Lokal(['url' => 'http://192.0.2.1:5005']))->bereit() === false, 'nur 127.0.0.1');
check(Einladungen::uebersetzen($k, $e, new PraxisherzFragebogen\Lokal(['url' => "http://127.0.0.1:$ltPort", 'api_key' => 'lt-schluessel-123', 'sprachen' => ['de', 'en', 'tr']])) === 1, 'übersetzt');
$inh = Einladungen::antworten($k, Einladungen::eins($tr['id']));
check($inh['uebersetzt'] === ['grund' => 'DE(tr): Sırt ağrısı'] && json_decode(file_get_contents("$dir/lt-anfrage.json"), true)['target'] === 'de', 'Übersetzung gespeichert');
check(str_contains(Boegen::akteText(Einladungen::eins($tr['id'])['bogen'], $inh, 'Aufnahmebogen'), 'Anlass: Sırt ağrısı [Übersetzung: DE(tr): Sırt ağrısı]'), 'Übersetzung im Akteneintrag');
$pdf2 = Pdf::fragebogen(Einladungen::eins($tr['id']), $inh, 'Praxis');
$win = static fn(string $t) => (string)mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
check(str_contains($pdf2, $win('Ausgefüllt auf Türkisch')) && str_contains($pdf2, $win('Übersetzung \\(maschinell\\): DE\\(tr\\)')), 'PDF mit Sprache und Übersetzung');

// Stand der verschickten Nachrichten (der Basis-Dienst schreibt <auftrag>.ergebnis)
$m = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
Einladungen::verschicken($k, Einladungen::eins($m['id']), ['email'], '', 'Praxis');
$st = Einladungen::nachrichtenStand($k, Einladungen::eins($m['id']));
check(count($st) === 1 && $st[0]['art'] === 'E-Mail' && $st[0]['stand'] === 'wartet', 'E-Mail wartet');
$job = json_decode(Einladungen::eins($m['id'])['nachrichten'], true)[0]['job'];
unlink("$dir/ausgang/$job.json");
file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => 'fehler', 'meldung' => 'SMTP: Anmeldung abgelehnt', 'zeit' => time()]));
$st = Einladungen::nachrichtenStand($k, Einladungen::eins($m['id']));
check($st[0]['stand'] === 'fehler' && $st[0]['meldung'] === 'SMTP: Anmeldung abgelehnt', 'Fehler des Mailversands sichtbar');

// ---- QR-Bon für den Bondrucker (ESC/POS) ---------------------------------------------------------------------------------------
$bonE = Einladungen::eins($c['id']);
check($bonE !== null, 'Einladung für den Bon');
foreach ([58 => 384, 80 => 576] as $papier => $punkte) {
    $bon = \PraxisherzFragebogen\Bon::daten($bonE, 'Praxis Dr. med. Erika Beispiel', $papier);
    check(str_starts_with($bon, "\x1b\x40\x1b\x74\x13") && str_ends_with($bon, "\x1d\x56\x42\x00"), "Bon $papier mm: Anfang und Schnitt");
    check(str_contains($bon, "f\x81llen") && !str_contains($bon, 'ü'), "Bon $papier mm: Umlaute in Codepage 858");
    check(!str_contains($bon, $bonE['name']) && !str_contains($bon, $bonE['geburtsdatum']), "Bon $papier mm: keine Patientendaten");
    $pos = strpos($bon, "\x1d\x76\x30\x00");
    $b = unpack('vbreite/vhoehe', substr($bon, $pos + 4, 4));
    check($pos !== false && $b['breite'] * 8 <= $punkte && $b['hoehe'] > 100 && strlen($bon) > $pos + 8 + $b['breite'] * $b['hoehe'], "Bon $papier mm: QR-Rasterbild passt");
}
// Druckauftrag über die Basis (lp als Ersatz): Rohdaten an die zugeordnete Warteschlange
file_put_contents("$dir/drucker-status.json", json_encode(['warteschlangen' => [['name' => 'Bon1', 'description' => 'Bondrucker', 'state' => 'bereit']]]));
$lpAufrufe = [];
$kd = new PraxisherzModul('fragebogen', ['PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['bon' => 'Bon1', 'bonbreite' => 80]))], "$dir/verbindungen", "$dir/schluessel", "$dir/drucker-status.json",
    function (array $args, string $daten) use (&$lpAufrufe) { $lpAufrufe[] = [$args, $daten]; return ['code' => 0, 'output' => 'request id is Bon1-7 (1 file(s))']; });
check($kd->drucken($kd->druckerRollen()['bon'], \PraxisherzFragebogen\Bon::daten($bonE, '', $kd->bonBreite()), 'Fragebogen QR', ['raw']) === 'Bon1-7', 'Druckauftrag angenommen');
check(in_array('raw', $lpAufrufe[0][0], true) && in_array('Bon1', $lpAufrufe[0][0], true) && str_contains($lpAufrufe[0][1], "\x1d\x76\x30\x00"), 'roh an den Bondrucker');

// ---- Automatisch nach T2med (Wunsch des Nutzers): PDF + Akteneintrag, Kontaktdaten erst nach Entscheidung ----------------------
use PraxisherzFragebogen\Uebertragung;
$t2 = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $aufrufe = [];
    public bool $kaputt = false;
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {
        if ($this->kaputt) throw new RuntimeException('T2med antwortet nicht.');
        $this->aufrufe[] = ['pdf', $kontext, $token, str_starts_with($pdf, '%PDF')];
    }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { $this->aufrufe[] = ['eintrag', $kontext, $kuerzel, $text]; foreach ($weitere as $w) $this->aufrufe[] = ['eigen', $w['art'], $w['titel'], $w['text']]; }
    public array $ohneAkte = [];
    public array $ohneAkteVoll = [];
    public function kontextOhneAkte(array $zugang, array $patient): array {
        $this->ohneAkte[] = [$zugang['token'], $patient['pid'], $patient['geburtsdatum']];
        $this->ohneAkteVoll[] = $patient;
        $pid = $patient['pid'] !== '' ? $patient['pid'] : 'nr-' . ($patient['nummer'] ?? '');
        return ['kontext' => 'ga-' . $pid, 'patient' => ['id' => $pid, 'nummer' => '9', 'name' => 'Paula Ohneakte', 'vorname' => 'Paula', 'nachname' => 'Ohneakte',
            'geschlecht' => 'female', 'geburtsdatum' => $patient['geburtsdatum'], 'telefon' => '', 'email' => '', 'adresse' => '']];
    }
    public array $zusatz = [];
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = []): array { $this->zusatz = $zusatz; $this->aufrufe[] = ['kontakt', $patientId, $telefon, $email]; return ['telefon' => $telefon !== '', 'email' => $email !== '']; }
};
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1']);
$auto = static function (string $pid, string $name, string $handy) use ($k, $aufnahme): string {
    $neu = Einladungen::anlegen($k, $aufnahme['id'], ['pid' => $pid, 'name' => $name, 'geburtsdatum' => '1980-02-03', 'telefon' => '', 'email' => ''], false, 'anna');
    Speicher::pdo()->prepare("UPDATE einladungen SET status = 'ausgefuellt', geb_ok = 1, ausgefuellt = ?, antworten = ? WHERE id = ?")->execute([time(),
        $k->verschluesseln(json_encode(['antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'handy' => $handy], 'geburtsdatum' => '1980-02-03']), 'antworten'), $neu['id']]);
    return $neu['id'];
};
$a1 = $auto('p-901', 'Moritz Probe', '0171 9999999');
Uebertragung::automatisch($k, $t2, 'Praxis');      // ältere Bögen aus den Tests oben (mit gültigem Zugang) gehen dabei weg
$t2->aufrufe = [];
check(Einladungen::eins($a1)['status'] === 'ausgefuellt' && Uebertragung::automatisch($k, $t2, 'Praxis') === ['abgelegt' => 0, 'kontakt' => 0, 'fehler' => 0], 'ohne T2med-Zugang nichts');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k901', json_encode(['pid' => 'p-901', 'name' => 'Moritz Probe', 'geburtsdatum' => '1980-02-03',
    'telefon' => '+49 171 1111111', 'email' => '']), $k->verschluesseln('tok901', 't2med'), time() + 3600]);
$t2->kaputt = true;
check(Uebertragung::automatisch($k, $t2, 'Praxis')['fehler'] === 1 && Einladungen::eins($a1)['auto_fehler'] === 'T2med antwortet nicht.', 'Fehler gemerkt');
$t2->kaputt = false;
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 0, 'nach einem Fehler erst nach der Pause erneut');
Speicher::pdo()->prepare('UPDATE einladungen SET auto_versuch = 0 WHERE id = ?')->execute([$a1]);
check(Uebertragung::automatisch($k, $t2, 'Praxis') === ['abgelegt' => 1, 'kontakt' => 0, 'fehler' => 0], 'automatisch abgelegt');
$e1 = Einladungen::eins($a1);
check($e1['status'] === 'abgelegt' && $e1['abgelegt_von'] === 'automatisch' && $e1['auto_fehler'] === '' && $t2->aufrufe[0] === ['pdf', 'k901', 'tok901', true] && $t2->aufrufe[1][0] === 'eintrag', 'PDF und Akteneintrag');
$frage = Uebertragung::kontaktOffen($k, $e1);
check($frage['telefon'] === '0171 9999999' && $frage['t2_telefon'] === '+49 171 1111111' && $frage['wahl'] === '' && !str_contains($e1['kontakt_offen'], '9999999'), 'neue Telefonnummer zur Entscheidung (verschlüsselt)');
check(count(array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => $h['titel'] === 'Fragebogen: neue Kontaktdaten')) === 1, 'Hinweis für die Entscheidung');
check(Uebertragung::automatisch($k, $t2, 'Praxis') === ['abgelegt' => 0, 'kontakt' => 0, 'fehler' => 0] && count($t2->aufrufe) === 2, 'ohne Entscheidung nichts an T2med');
Uebertragung::waehlen($k, Einladungen::eins($a1), 'nein');
check(Uebertragung::automatisch($k, $t2, 'Praxis')['kontakt'] === 1 && $t2->aufrufe[2][0] === 'eintrag' && str_contains($t2->aufrufe[2][3], "Telefonnummer: 0171 9999999")
    && str_contains($t2->aufrufe[2][3], 'nicht in die Patientendaten übernommen') && Einladungen::eins($a1)['kontakt_offen'] === '', '„Nein“: nur Akteneintrag');
$a2 = $auto('p-902', 'Lena Test', '0172 2222222');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k902', json_encode(['pid' => 'p-902', 'name' => 'Lena Test', 'geburtsdatum' => '1980-02-03',
    'telefon' => '0172 2222222', 'email' => '']), $k->verschluesseln('tok902', 't2med'), time() + 3600]);
$vorher = count($t2->aufrufe);
Uebertragung::automatisch($k, $t2, 'Praxis');
check(Einladungen::eins($a2)['status'] === 'abgelegt' && Einladungen::eins($a2)['kontakt_offen'] === '' && count($t2->aufrufe) === $vorher + 2, 'gleiche Nummer (anders geschrieben): keine Frage');
$a3 = $auto('p-903', 'Ida Beispiel', '0173 3333333');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k903', json_encode(['pid' => 'p-903', 'name' => 'Ida Beispiel', 'geburtsdatum' => '1980-02-03',
    'telefon' => '', 'email' => '']), $k->verschluesseln('tok903', 't2med'), time() + 3600]);
Uebertragung::automatisch($k, $t2, 'Praxis');
Uebertragung::waehlen($k, Einladungen::eins($a3), 'ja');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-903', '0173 3333333', ''] && Einladungen::eins($a3)['kontakt_offen'] === '', '„Ja“: Telefonnummer in T2med ersetzt');
try { Uebertragung::waehlen($k, Einladungen::eins($a3), 'ja'); check(false, 'doppelte Entscheidung'); } catch (InvalidArgumentException) {}
// ohne geöffnete Akte (Device Flow der Basis): nur mit Zugang der Basis und T2med-ID; Geburtsdatum geht zur Prüfung mit
$a4 = $auto('p-904', 'Paula Ohneakte', '');
$ohneT2 = $auto('', 'Ohne Kennung', '');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(Einladungen::eins($a4)['status'] === 'ausgefuellt' && $t2->ohneAkte === [], 'ohne Zugang der Basis wartet der Bogen auf den Aufruf aus der Akte');
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(json_decode((string)file_get_contents("$dir/verbindungen/fragebogen.json"), true) + ['t2med_geraet' => ['datei' => "$dir/zugang/fragebogen.json", 'lanr' => '123456789']]));
@mkdir("$dir/zugang");
file_put_contents("$dir/zugang/fragebogen.json", json_encode(['token' => 'zugang-fb', 'bis' => time() + 600, 'base_url' => 'https://t2med.example.org/fhir']));
$vorher = count($t2->aufrufe);
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 1 && Einladungen::eins($a4)['status'] === 'abgelegt' && Einladungen::eins($ohneT2)['status'] === 'ausgefuellt', 'ohne Akte abgelegt, Bogen ohne T2med-ID wartet');
check($t2->ohneAkte === [['zugang-fb', 'p-904', '1980-02-03']] && $t2->aufrufe[$vorher] === ['pdf', 'ga-p-904', 'zugang-fb', true], 'Kontext über die T2med-ID, Token der Basis: ' . json_encode([$t2->ohneAkte, $t2->aufrufe[$vorher] ?? null]));
check(Start::token($k, 'ga-p-904') === null && (Start::patient('ga-p-904')['ohne_akte'] ?? false) === true, 'Kontext ohne Token gemerkt');
// Patient aus dem Telefonbuch (ohne T2med-ID, mit Patientennummer): Suche nach Nachname + Geburtsdatum, Nummer muss passen
try { Einladungen::anlegen($k, $aufnahme['id'], ['pid' => '', 'name' => 'Tom Falsch', 'geburtsdatum' => '1980-02-03', 'nummer' => '12a'], false, 'anna'); check(false, 'Patientennummer mit Buchstaben'); }
catch (InvalidArgumentException) {}
$tb = Einladungen::anlegen($k, $aufnahme['id'], ['pid' => '', 'name' => 'Tina Telefonbuch', 'geburtsdatum' => '1980-02-03', 'telefon' => '', 'email' => '', 'nummer' => '00777'], false, 'anna');
check(Einladungen::eins($tb['id'])['nummer'] === '777', 'Patientennummer ohne führende Nullen gespeichert');
Speicher::pdo()->prepare("UPDATE einladungen SET status = 'ausgefuellt', geb_ok = 1, ausgefuellt = ?, antworten = ? WHERE id = ?")->execute([time(),
    $k->verschluesseln(json_encode(['antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'handy' => ''], 'geburtsdatum' => '1980-02-03']), 'antworten'), $tb['id']]);
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 1 && Einladungen::eins($tb['id'])['status'] === 'abgelegt', 'Telefonbuch-Patient ohne Akte abgelegt');
$letzt = end($t2->ohneAkteVoll);
check($letzt['pid'] === '' && $letzt['nummer'] === '777' && $letzt['nachname'] === 'Telefonbuch' && $letzt['geburtsdatum'] === '1980-02-03', 'Suche mit Nummer, Nachname und Geburtsdatum');
check(Einladungen::eins($ohneT2)['status'] === 'ausgefuellt', 'Bogen ohne T2med-ID und ohne Nummer wartet weiter');
// Kette der Basis: Aufruf über FHIR abgelaufen, kein Device Flow, GDT an ⇒ PDF und Text per GDT nach der Nummer aus dem Aufruf
$gVorVerb = (string)file_get_contents("$dir/verbindungen/fragebogen.json");
@mkdir("$dir/gdt-erg", 0770);
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt-erg"]] + array_diff_key(json_decode($gVorVerb, true), ['t2med_geraet' => 1])));
$gBogen = static function (string $pid, string $nummer) use ($k, $aufnahme): string {
    $neu = Einladungen::anlegen($k, $aufnahme['id'], ['pid' => $pid, 'name' => 'Gerda Datei', 'geburtsdatum' => '1980-02-03', 'telefon' => '', 'email' => '', 'nummer' => $nummer], false, 'anna');
    Speicher::pdo()->prepare("UPDATE einladungen SET status = 'ausgefuellt', geb_ok = 1, ausgefuellt = ?, antworten = ? WHERE id = ?")->execute([time(),
        $k->verschluesseln(json_encode(['antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'handy' => '0171 5550000'], 'geburtsdatum' => '1980-02-03']), 'antworten'), $neu['id']]);
    return $neu['id'];
};
$pc = static fn(string $id): bool => Speicher::pdo()->prepare('UPDATE einladungen SET platz = ? WHERE id = ?')->execute([str_repeat('ab', 8), $id]);
$gKontext = static fn(string $kx, string $pid, string $tel): bool => Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute([$kx, json_encode(['pid' => $pid, 'nummer' => substr($pid, 2),
    'name' => 'Gerda Datei', 'geburtsdatum' => '1980-02-03', 'telefon' => $tel, 'email' => '', 'geschlecht' => '']), $k->verschluesseln("tok-$kx", 't2med'), time() + 3600]);
$gb = $gBogen('p-950', '0950');
check(Einladungen::eins($gb)['nummer'] === '950', 'Nummer aus dem Aufruf bleibt auch mit T2med-ID');
$vorher = count($t2->aufrufe);
check(Uebertragung::automatisch($k, $t2, 'Praxis') === ['abgelegt' => 0, 'kontakt' => 0, 'fehler' => 0] && Einladungen::eins($gb)['auto_fehler'] === '' && !glob("$dir/gdt-erg/gdt-*.json"), 'PC nicht bekannt: der Dienst lässt den Bogen liegen');
try { Uebertragung::ablegen($k, $t2, Einladungen::eins($gb), null, 'Praxis', 'anna'); check(false, 'ohne PC abgelegt'); }
catch (RuntimeException $x) { check(str_contains($x->getMessage(), 'Diesen PC erkennen') && Einladungen::eins($gb)['auto_fehler'] === '' && !glob("$dir/gdt-erg/gdt-*.json"), 'von Hand ohne erkannten PC: ' . $x->getMessage()); }
$pc($gb);
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 1 && count($t2->aufrufe) === $vorher, 'per GDT statt FHIR');
$ge = Einladungen::eins($gb);
$gj = json_decode((string)file_get_contents(glob("$dir/gdt-erg/gdt-*.json")[0] ?? '/dev/null'), true);
check($ge['status'] === 'abgelegt' && str_contains($ge['akte_weg'], 'per GDT, weil der Zugang aus T2med abgelaufen war') && ($gj['patient']['nummer'] ?? '') === '950' && $gj['patient']['vorname'] === 'Gerda' && $gj['pdf'] !== '' && $gj['text'] !== '', 'Anzeige und Datei: ' . $ge['akte_weg']);
check(($gj['platz'] ?? '') === str_repeat('ab', 8), 'an den PC, an dem der Bogen verschickt wurde');
$go = Uebertragung::kontaktOffen($k, $ge);
check(($go['telefon'] ?? '') === '0171 5550000' && ($go['unbekannt'] ?? false) === true, 'Kontaktdaten kann GDT nicht: noch nicht mit T2med verglichen');
// nächster FHIR-Zugang: gleiche Nummer ⇒ Frage verschwindet von selbst; andere Nummer ⇒ gewöhnliche Rückfrage
$gKontext('ctx-950', 'p-950', '+49 171 5550000');
check(Uebertragung::automatisch($k, $t2, 'Praxis')['kontakt'] === 1 && Einladungen::eins($gb)['kontakt_offen'] === '' && count($t2->aufrufe) === $vorher, 'verglichen: gleich, erledigt');
Speicher::pdo()->prepare('UPDATE einladungen SET kontakt_offen = ? WHERE id = ?')->execute([$ge['kontakt_offen'], $gb]);
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'ctx-950'");
$gKontext('ctx-950b', 'p-950', '0171 1');
Uebertragung::automatisch($k, $t2, 'Praxis');
$go = Uebertragung::kontaktOffen($k, Einladungen::eins($gb));
check($go['t2_telefon'] === '0171 1' && !isset($go['unbekannt']) && $go['wahl'] === '', 'verglichen: abweichend, Rückfrage mit dem Stand aus T2med');
// Ausgang ungeklärt: kein anderer Weg und keine Wiederholung von selbst
$gu = $gBogen('p-951', '951');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['ctx-951', json_encode(['pid' => 'p-951', 'nummer' => '951', 'name' => 'Gerda Datei', 'geburtsdatum' => '1980-02-03', 'telefon' => '', 'email' => '', 'geschlecht' => '']), $k->verschluesseln('tok-951', 't2med'), time() + 3600]);
$tu = new class([]) extends PraxisherzFragebogen\Fhir {
    public int $n = 0;
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->n++; throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG); }
};
$lauf = Uebertragung::automatisch($k, $tu, 'Praxis');
check($lauf['fehler'] === 1 && count(glob("$dir/gdt-erg/gdt-*.json")) === 1 && Einladungen::eins($gu)['status'] === 'ausgefuellt', 'ungeklärt: nicht per GDT weiter');
Uebertragung::automatisch($k, $tu, 'Praxis', time() + 86400);
check($tu->n === 1 && count(glob("$dir/gdt-erg/gdt-*.json")) === 1, 'ungeklärt: nicht von selbst wiederholt');
// Von Hand ungeklärt: dieselbe Sperre für den Dienst
Speicher::pdo()->exec("UPDATE einladungen SET unklar = 0, auto_fehler = '', auto_versuch = 0");
$hand = static fn($f) => Uebertragung::ablegen($k, $f, Einladungen::eins($gu), Uebertragung::kontextFuer(Einladungen::eins($gu)), 'Praxis', 'anna');
try { $hand($tu); check(false, 'abgelegt'); } catch (PraxisherzUnklar) {}
check($tu->n === 2 && (int)Einladungen::eins($gu)['unklar'] > 0 && str_contains(Einladungen::eins($gu)['auto_fehler'], 'in der Akte nachsehen'), 'von Hand ungeklärt: am Bogen gemerkt');
foreach ([time(), time() + 3000] as $x) check(Uebertragung::automatisch($k, $t2, 'Praxis', $x)['abgelegt'] === 0, 'Dienst fasst den Bogen nicht an');
check(count($t2->aufrufe) === $vorher && count(glob("$dir/gdt-erg/gdt-*.json")) === 1 && Einladungen::eins($gu)['status'] === 'ausgefuellt', 'kein zweites PDF');
// Nach dem Ablegen gleich der nächste: ohne Patienten aus T2med irgendeiner, sonst nur einer desselben Patienten
check(Einladungen::naechster(null) === (string)Einladungen::liste('ausgefuellt')[0]['id'] && Einladungen::naechster(['pid' => 'p-951', 'name' => 'Gerda Datei', 'geburtsdatum' => '1980-02-03']) === (string)$gu
    && Einladungen::naechster(['pid' => 'p-fremd', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']) === '', 'nächster ausgefüllter Bogen wechselt nie den Patienten aus T2med');
// danach von Hand abgelegt: Meldung und Sperre weg, die gewählte Übernahme der Telefonnummer läuft
$hand($t2);
$gx = Einladungen::eins($gu);
check($gx['status'] === 'abgelegt' && (int)$gx['unklar'] === 0 && $gx['auto_fehler'] === '' && (int)$gx['auto_versuch'] === 0, 'nach dem Ablegen aufgeräumt');
Uebertragung::waehlen($k, $gx, 'ja');
$tp = new class([]) extends PraxisherzFragebogen\Fhir {
    public int $n = 0;
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = []): array { $this->n++; throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG); }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { $this->n++; throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG); }
};
check(Uebertragung::automatisch($k, $tp, 'Praxis')['fehler'] === 1 && $tp->n === 1, 'Zeitablauf beim Ändern der Kontaktdaten');
check(Uebertragung::automatisch($k, $t2, 'Praxis', time() + Uebertragung::PAUSE + 1)['kontakt'] === 1 && end($t2->aufrufe)[0] === 'kontakt' && Einladungen::eins($gu)['auto_fehler'] === '', 'Ändern der Kontaktdaten wird nach der Pause wiederholt');
// „Nein“ schreibt einen Akteneintrag: ungeklärt ⇒ nicht von selbst wiederholen, sondern fragen
Speicher::pdo()->prepare('UPDATE einladungen SET kontakt_offen = ? WHERE id = ?')->execute([$ge['kontakt_offen'], $gu]);
Uebertragung::waehlen($k, Einladungen::eins($gu), 'nein');
Uebertragung::automatisch($k, $tp, 'Praxis');
$go = Uebertragung::kontaktOffen($k, Einladungen::eins($gu));
Uebertragung::automatisch($k, $tp, 'Praxis', time() + Uebertragung::PAUSE + 1);
check($tp->n === 2 && $go['wahl'] === '' && ($go['unklar'] ?? false) === true, 'Akteneintrag mit Kontaktdaten ungeklärt: nur einmal, Frage steht wieder da');
Uebertragung::kontaktErledigt($k, Einladungen::eins($gu));
check(Einladungen::eins($gu)['kontakt_offen'] === '', '„Steht schon in der Akte“');
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext IN ('ctx-951', 'ctx-950b')");
foreach ([$gb, $gu] as $x) Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$x]);
file_put_contents("$dir/verbindungen/fragebogen.json", $gVorVerb);
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1']);
unlink("$dir/zugang/fragebogen.json");
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$ohneT2]);
// Einstellung „Neue Kontaktdaten“: automatisch eintragen, ersetzen, zusätzlich, nur Akteneintrag
$basisE = ['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1'];
check(Einladungen::einstellungen()['kontakt_telefon'] === 'frage' && Einladungen::einstellungen()['kontakt_email'] === 'frage', 'Vorgabe: Rückfrage');
try { Einladungen::einstellungenSpeichern($basisE + ['kontakt_telefon' => 'irgendwas']); check(false, 'unbekannte Regel abgelehnt'); } catch (InvalidArgumentException) {}
$kt = static function (string $pid, string $name, string $handy, string $t2tel) use ($k, $auto): string {
    $id = $auto($pid, $name, $handy);
    Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k' . $pid, json_encode(['pid' => $pid, 'name' => $name, 'geburtsdatum' => '1980-02-03',
        'telefon' => $t2tel, 'email' => '']), $k->verschluesseln('tok', 't2med'), time() + 3600]);
    return $id;
};
Einladungen::einstellungenSpeichern($basisE + ['kontakt_telefon' => 'leer', 'kontakt_email' => 'frage']);
$r1 = $kt('p-911', 'Otto Muster', '0174 4444444', '');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-911', '0174 4444444', ''] && $t2->zusatz === [] && Einladungen::eins($r1)['kontakt_offen'] === '', '„wenn leer“: ohne Nummer in T2med von selbst eingetragen');
$r2 = $kt('p-912', 'Paula Muster', '0174 5555555', '0171 0000001');
$vorher = count($t2->aufrufe);
Uebertragung::automatisch($k, $t2, 'Praxis');
check(Uebertragung::kontaktOffen($k, Einladungen::eins($r2))['telefon'] === '0174 5555555' && !in_array('kontakt', array_column(array_slice($t2->aufrufe, $vorher), 0), true), '„wenn leer“: andere Nummer vorhanden → Rückfrage');
Uebertragung::waehlen($k, Einladungen::eins($r2), 'zusatz');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-912', '0174 5555555', ''] && $t2->zusatz === ['telefon', 'email'] && Einladungen::eins($r2)['kontakt_offen'] === '', 'Rückfrage „Zusätzlich eintragen“');
Einladungen::einstellungenSpeichern($basisE + ['kontakt_telefon' => 'ersetzen']);
$r3 = $kt('p-913', 'Quirin Muster', '0174 6666666', '0171 0000002');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-913', '0174 6666666', ''] && $t2->zusatz === [] && Einladungen::eins($r3)['kontakt_offen'] === '', '„immer ersetzen“');
Einladungen::einstellungenSpeichern($basisE + ['kontakt_telefon' => 'zusatz']);
$r4 = $kt('p-914', 'Rosa Muster', '0174 7777777', '0171 0000003');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-914', '0174 7777777', ''] && $t2->zusatz === ['telefon'] && Einladungen::eins($r4)['kontakt_offen'] === '', '„zusätzlich eintragen“');
Einladungen::einstellungenSpeichern($basisE + ['kontakt_telefon' => 'nie']);
$r5 = $kt('p-915', 'Sven Muster', '0174 8888888', '0171 0000004');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe)[0] === 'eintrag' && str_contains(end($t2->aufrufe)[3], 'Telefonnummer: 0174 8888888') && Einladungen::eins($r5)['kontakt_offen'] === '', '„nie“: nur Akteneintrag, keine Rückfrage');
Einladungen::einstellungenSpeichern($basisE);
// zusätzlich eintragen: die vorhandene Angabe bleibt, nichts doppelt
$tz = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $gesendet = [];
    public function __construct(array $v) { parent::__construct(['base_url' => 'https://t2med.example.org/fhir'] + $v); }
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $daten = null, array $kopf = [], string $pfad = ''): array {
        if ($methode === 'GET') return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => 'p-1', 'meta' => ['versionId' => '3'], 'telecom' => [['system' => 'phone', 'value' => '0171 0000009', 'use' => 'home']]]];
        $this->gesendet[] = $daten;
        return ['status' => 200, 'body' => $daten];
    }
};
check($tz->kontaktSchreiben('p-1', 'tok', '0174 1234567', 'max@example.org', ['telefon', 'email']) === ['telefon' => true, 'email' => true]
    && array_column($tz->gesendet[0]['telecom'], 'value') === ['0171 0000009', '0174 1234567', 'max@example.org'], 'zusätzlich: vorhandene Nummer bleibt, neue dahinter');
check($tz->kontaktSchreiben('p-1', 'tok', '0171 0000009', '', ['telefon']) === ['telefon' => false, 'email' => false] && count($tz->gesendet) === 1, 'zusätzlich: gleiche Nummer nicht doppelt');
$tz->kontaktSchreiben('p-1', 'tok', '0174 1234567', '');
check(array_column($tz->gesendet[1]['telecom'], 'value') === ['0174 1234567'], 'ersetzen: vorhandene Nummer überschrieben');
// Ein kaputter Bogen hält die anderen nicht auf: unerwarteter Fehler (kein gewöhnlicher T2med-Fehler) bei einem, der nächste wird abgelegt.
Uebertragung::automatisch($k, $t2, 'Praxis');
Speicher::pdo()->exec("UPDATE einladungen SET auto_fehler = '', auto_versuch = 0");
$kontextNeu = static function (string $kontext, string $pid, string $name) use ($k): void {
    Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute([$kontext, json_encode(['pid' => $pid, 'name' => $name, 'geburtsdatum' => '1980-02-03',
        'telefon' => '', 'email' => '']), $k->verschluesseln('tok-' . $kontext, 't2med'), time() + 3600]);
};
$kontextNeu('k931', 'p-931', 'Erika Beispiel'); $kontextNeu('k932', 'p-932', 'Max Mustermann');
$b1 = $auto('p-931', 'Erika Beispiel', ''); $b2 = $auto('p-932', 'Max Mustermann', '');
$t3 = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $abgelegt = [];
    public array $vermerk = [];
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {
        // Während des Versuchs steht der Vermerk „unterbrochen“ an genau diesem Bogen.
        $this->vermerk[$kontext] = Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE auto_fehler = " . Speicher::pdo()->quote(Uebertragung::UNTERBROCHEN) . " AND auto_versuch > 0")->fetchColumn();
        if ($kontext === 'k931') throw new TypeError('erfundener Programmfehler mit Inhalt, der nicht in die Meldung gehört');
        $this->abgelegt[] = $kontext;
    }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void {}
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = []): array { return ['telefon' => false, 'email' => false]; }
};
$lauf = Uebertragung::automatisch($k, $t3, 'Praxis');
check($lauf['fehler'] === 1 && $lauf['abgelegt'] === 1 && $t3->abgelegt === ['k932'] && Einladungen::eins($b2)['status'] === 'abgelegt', 'unerwarteter Fehler an einem Bogen: der nächste wird trotzdem abgelegt: ' . json_encode($lauf));
$f1 = Einladungen::eins($b1);
check($f1['status'] === 'ausgefuellt' && str_contains($f1['auto_fehler'], 'nicht automatisch ablegen (TypeError)') && !str_contains($f1['auto_fehler'], 'erfunden') && (int)$f1['auto_versuch'] > 0, 'Fehler am Bogen vermerkt, ohne Inhalt: ' . $f1['auto_fehler']);
check($t3->vermerk === ['k931' => 1, 'k932' => 1] && Einladungen::eins($b2)['auto_fehler'] === '' && (int)Einladungen::eins($b2)['auto_versuch'] === 0, 'Vermerk nur während des Versuchs, nach dem Ablegen gelöscht');
// Bricht der Lauf an einem Bogen ganz ab (z. B. Speicher erschöpft, nicht abfangbar), bleibt der Vermerk stehen: Der nächste Lauf
// überspringt diesen Bogen für die Pause und kommt zu den anderen.
$kontextNeu('k933', 'p-933', 'Moritz Probe');
$b3 = $auto('p-933', 'Moritz Probe', '');
Speicher::pdo()->prepare('UPDATE einladungen SET auto_fehler = ?, auto_versuch = ? WHERE id = ?')->execute([Uebertragung::UNTERBROCHEN, time(), $b1]);
$t3->abgelegt = [];
$lauf = Uebertragung::automatisch($k, $t3, 'Praxis');
check($lauf === ['abgelegt' => 1, 'kontakt' => 0, 'fehler' => 0] && $t3->abgelegt === ['k933'] && Einladungen::eins($b1)['auto_fehler'] === Uebertragung::UNTERBROCHEN, 'abgebrochener Bogen wird übersprungen, die anderen laufen');
$lauf = Uebertragung::automatisch($k, $t3, 'Praxis', time() + Uebertragung::PAUSE + 1);
check($lauf['fehler'] === 1 && str_contains(Einladungen::eins($b1)['auto_fehler'], 'TypeError'), 'nach der Pause neuer Versuch');
Einladungen::loeschen($b1);
Einladungen::einstellungenSpeichern(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
$a4 = $auto('p-901', 'Moritz Probe', '0171 9999999');
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 0 && Einladungen::eins($a4)['status'] === 'ausgefuellt', 'abgeschaltet: nicht automatisch');

// ---- Tablet in der Praxis: koppeln, Fragebogen schicken, Geburtsdatum am Tablet ----------------------------------------------
$knoten = static function (string $datei, string $js, array $args) use ($repo): mixed {
    $p = proc_open(array_merge(['node', '-e', 'const t = require(process.argv[1]); (async () => { ' . $js . ' })().then(o => process.stdout.write(JSON.stringify(o))).catch(e => { console.error(e); process.exit(1); });',
        $repo . '/briefkasten/public/' . $datei], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
    $out = (string)stream_get_contents($r[1]);
    $err = (string)stream_get_contents($r[2]);
    check(proc_close($p) === 0, 'node: ' . $err);
    return json_decode($out, true);
};
check(Tablets::initialen('Max Mustermann') === 'M. M.' && Tablets::initialen('Mustermann, Max') === 'M. M.' && Tablets::initialen('Dr. Erika von Beispiel') === 'E. B.' && Tablets::initialen('Cher') === 'C.', 'Initialen');
try { Tablets::anlegen($k, ''); check(false, 'Tablet ohne Namen'); } catch (InvalidArgumentException) {}
$tid = Tablets::anlegen($k, 'Wartezimmer');
$praxisName = 'Praxis Dr. med. Erika Beispiel';
Einladungen::abgleichen($k, $praxisName);
$koppel = Tablets::koppelLink($k, Tablets::eins($tid));
check(preg_match('#^' . preg_quote($url, '#') . '/t/' . $tid . '\#([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{22})$#', $koppel, $km) === 1, 'Koppel-Link mit Geheimnis und Abdruck der Bewertung hinter #');
check($km[2] === Einladungen::abdruck(Bewertung::schluessel($k)), 'Abdruck der Bewertung im Koppel-Link');
$zugang = $knoten('tablet.js', 'return await t.zugang(process.argv[2]);', [$km[1]]);
check(strlen($zugang) === 43 && hash('sha256', $zugang) === Tablets::fuerBriefkasten($k, $praxisName)[0]['pruef'], 'Zugang: Browser und Server leiten gleich ab');
[$code, $seite] = bk($url, '/t/' . $tid);
check($code === 200 && str_contains($seite, 'tablet.js') && !str_contains($seite, $km[1]), 'Tablet-Seite ohne Geheimnis');
[$code, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($code === 200 && $j['name'] === 'Wartezimmer' && $j['praxis'] === $praxisName && $j['bewertung'] === true && $j['auftrag'] === null, 'Tablet meldet sich: Ruhebild mit Bewertung');
[$code] = bk($url, '/t/' . $tid . '/abholen', ['token' => str_repeat('x', 43)]);
check($code === 403, 'falscher Zugang abgelehnt');
// Schlüssel der Bewertung gewechselt (z. B. Umstellung der Verschlüsselung): Das Tablet lernt den neuen Abdruck, ohne neu gekoppelt zu werden.
check(is_array($j['bw'] ?? null), 'Tablet bekommt den verschlüsselten Abdruck der Bewertung');
$bwAbdruck = $knoten('tablet.js', 'return [await t.bewertungLesen(process.argv[2], process.argv[3], JSON.parse(process.argv[4])), '
    . 'await t.bewertungLesen(process.argv[2], "' . str_repeat('Z', 22) . '", JSON.parse(process.argv[4])).catch(() => "fremd")];', [$km[1], $tid, json_encode($j['bw'])]);
check($bwAbdruck[0] === $km[2] && $bwAbdruck[1] === 'fremd', 'Tablet liest den Abdruck der Bewertung, ein anderes Tablet nicht');
check(!str_contains((string)file_get_contents("$dir/bk/daten/briefkasten.sqlite"), $km[2]), 'Briefkasten kennt den Abdruck nicht im Klartext');
$bwVor = Speicher::wert('bw_schluessel');
Speicher::setzen('bw_schluessel', base64_encode('PHQ1' . random_bytes(1216)));   // anderer (erfundener) Schlüssel → neuer Abdruck
try {
    $neuAbdruck = Einladungen::abdruck(Speicher::wert('bw_schluessel'));
    Einladungen::abgleichen($k, $praxisName);
    [, $j2] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
    $gelesen = $knoten('tablet.js', 'return await t.bewertungLesen(process.argv[2], process.argv[3], JSON.parse(process.argv[4]));', [$km[1], $tid, json_encode($j2['bw'])]);
    check($j2['bw'] !== $j['bw'] && $gelesen === $neuAbdruck && $neuAbdruck !== $km[2], 'neuer Schlüssel der Bewertung: Tablet liest den neuen Abdruck');
} finally {
    Speicher::setzen('bw_schluessel', $bwVor);
}
Einladungen::abgleichen($k, $praxisName);
[, $j3] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($j3['bw'] === $j['bw'], 'gleicher Abdruck = gleiches Paket (Briefkasten schreibt nichts neu)');
[$code] = bk($url, '/t/' . str_repeat('Z', 22) . '/abholen', ['token' => $zugang]);
check($code === 404, 'unbekanntes Tablet');
Einladungen::abgleichen($k, $praxisName);
check(Tablets::verbunden(Tablets::eins($tid)), 'Modul sieht: Tablet verbunden');

$te = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, $praxisName);
Tablets::schicken($k, $tid, Einladungen::eins($te['id']));
check(Einladungen::eins($te['id'])['tablet'] === $tid && str_contains(Einladungen::eins($te['id'])['wege'], 'tablet'), 'Einladung steht am Tablet');
Einladungen::abgleichen($k, $praxisName);
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM tablet_post')->fetchColumn() === 0 && Tablets::eins($tid)['auftrag'] === $te['id'], 'Auftrag im Briefkasten');
[$code, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($code === 200 && $j['auftrag']['einladung'] === $te['id'], 'Tablet bekommt den Auftrag');
$roh = (string)file_get_contents("$dir/bk/daten/briefkasten.sqlite") . json_encode($j);
check(!str_contains($roh, 'M. M.') && !str_contains($roh, 'Mustermann') && !str_contains($roh, '1970-04-01') && !str_contains($roh, $km[1]) && !str_contains($roh, $zugang), 'Briefkasten ohne Initialen, Geburtsdatum, Geheimnis und Zugang');
$a = $knoten('tablet.js', 'const a = await t.auftragLesen(process.argv[2], process.argv[3], process.argv[4], JSON.parse(process.argv[5]));'
    . ' return [a, await t.gebStimmt("1970-04-01", a), await t.gebStimmt("1970-04-02", a), t.datum("1", "4", "1970"), t.datum("31", "2", "1970"), t.datum("x", "4", "1970")];',
    [$km[1], $tid, $te['id'], json_encode($j['auftrag']['paket'])]);
check($a[0]['initialen'] === 'M. M.' && $a[0]['titel'] === 'Aufnahmebogen' && $a[0]['abdruck'] === Einladungen::abdruck(Einladungen::eins($te['id'])['schluessel']), 'Tablet liest Initialen, Titel und Schlüsselabdruck');
check($a[1] === true && $a[2] === false && $a[3] === '1970-04-01' && $a[4] === '' && $a[5] === '', 'Geburtsdatum am Tablet geprüft');
$fremd = $knoten('tablet.js', 'try { await t.auftragLesen(process.argv[2], process.argv[3], process.argv[4], JSON.parse(process.argv[5])); return true; } catch (e) { return false; }',
    [$km[1], str_repeat('Z', 22), $te['id'], json_encode($j['auftrag']['paket'])]);
check($fremd === false, 'ein Auftrag gilt nur für sein Tablet');
// Ausfüllen am Tablet: danach ist der Auftrag weg
[, $auf3] = bk($url, '/f/' . $te['id'] . '/oeffnen', ['code' => '']);
$b = browser($repo, $auf3['ticket'], $auf3['bits'], ['v' => 1, 'id' => $te['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein']], $auf3['schluessel'], $te['id']);
bk($url, '/f/' . $te['id'] . '/senden', ['ticket' => $auf3['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
[, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($j['auftrag'] === null, 'nach dem Absenden zeigt das Tablet wieder das Ruhebild');
Einladungen::abgleichen($k, $praxisName);
check(Einladungen::eins($te['id'])['status'] === 'ausgefuellt' && Einladungen::eins($te['id'])['tablet'] === '' && Tablets::eins($tid)['auftrag'] === '', 'ausgefüllt, Tablet frei');
// Zu oft falsches Geburtsdatum: Tablet gibt den Auftrag zurück; „Vom Tablet nehmen“; neu koppeln sperrt das alte Gerät
$te2 = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, $praxisName);
Tablets::schicken($k, $tid, Einladungen::eins($te2['id']));
Einladungen::abgleichen($k, $praxisName);
[, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang, 'fertig' => $te2['id']]);
check($j['auftrag'] === null, 'Tablet gibt den Auftrag zurück');
Einladungen::abgleichen($k, $praxisName);
check(Einladungen::eins($te2['id'])['tablet'] === '' && Einladungen::eins($te2['id'])['status'] === 'offen', 'Einladung bleibt offen, steht aber nicht mehr am Tablet');
Tablets::schicken($k, $tid, Einladungen::eins($te2['id']));
Einladungen::abgleichen($k, $praxisName);
Tablets::wegnehmen(Einladungen::eins($te2['id']));
Einladungen::abgleichen($k, $praxisName);
[, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($j['auftrag'] === null && Tablets::eins($tid)['auftrag'] === '', 'vom Tablet genommen');
Tablets::neuKoppeln($k, $tid);
Einladungen::abgleichen($k, $praxisName);
[$code] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($code === 403 && Tablets::koppelLink($k, Tablets::eins($tid)) !== $koppel, 'neu gekoppelt: altes Gerät ausgesperrt');
Einladungen::zurueckziehen($te2['id']);

// ---- Anonyme Bewertung: Fragen, Abgabe über den Briefkasten, Auswertung mit Verlauf -----------------------------------------
$bwE = Bewertung::einstellungen();
check($bwE['an'] && count($bwE['fragen']) === 5 && $bwE['fragen'][4]['typ'] === 'text', 'Vorgabe: vier Gesichter-Fragen und ein Textfeld');
$bwLink = Bewertung::link($k);
check(Bewertung::link($k, 'aushang') === $bwLink . '.a' && Bewertung::link($k, 'homepage') === $bwLink . '.h', 'Links mit Herkunft');
Bewertung::$austausch = "$dir/austausch-homepage";
check(Bewertung::melden($k) === false, 'ohne Austauschordner keine Meldung');
mkdir(Bewertung::$austausch, 0770, true);
check(Bewertung::melden($k) && json_decode((string)file_get_contents(Bewertung::$austausch . '/bewertung.json'), true) === ['format' => 1, 'an' => true, 'link' => $bwLink . '.h'], 'Link an die Homepage gemeldet');
check(preg_match('#^' . preg_quote($url, '#') . '/b\#[A-Za-z0-9_-]{22}$#', $bwLink) === 1, 'Link der Bewertung');
[$code, $seite] = bk($url, '/b');
check($code === 200 && str_contains($seite, 'bewertung.js') && str_contains($seite, 'formular.js'), 'Bewertungsseite');
$bewerten = static function (array $antworten, int $zeit, string $quelle = 'link', ?array $tablet = null) use ($url, $repo): array {
    [$code, $o] = bk($url, '/b/oeffnen', [], $zeit);
    check($code === 200, 'Bewertung öffnen');
    $b = browser($repo, $o['ticket'], $o['bits'], ['v' => 1, 'id' => Bewertung::KENNUNG, 'antworten' => $antworten, 'quelle' => $quelle], $o['schluessel'], Bewertung::KENNUNG);
    return [$o, $b, bk($url, '/b/senden', ['ticket' => $o['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']] + ($tablet ? ['tablet' => $tablet] : []), $zeit + 5)];
};
$jetzt = time();
[$o, $b, [$code, $j]] = $bewerten(['gesamt' => 4, 'warten' => 2, 'team' => 4, 'erklaert' => 3, 'text' => 'Sehr freundliches Team, nur die Wartezeit war lang.', 'fremd' => 4], $jetzt, 'homepage');
check($code === 200 && $j['ok'] === true && count($o['fragen']) === 5 && $o['praxis'] === $praxisName && $b['abdruck'] === substr($bwLink, -22), 'Bewertung abgegeben; Schlüssel passt zum Link');
[$code] = bk($url, '/b/senden', ['ticket' => $o['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], $jetzt + 1);
check($code === 400, 'zu schnell abgeschickt');
bk($url, '/b/senden', ['ticket' => $o['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], $jetzt + 9);
$bewerten(['gesamt' => 3, 'warten' => 3], $jetzt, 'tablet');
$bewerten(['gesamt' => 9, 'text' => '   '], $jetzt);                                    // nichts Gültiges: wird verworfen
check(!str_contains((string)file_get_contents("$dir/bk/daten/briefkasten.sqlite"), 'freundliches'), 'Briefkasten sieht den Text nicht');
$s = Einladungen::abgleichen($k, $praxisName);
check($s['ok'] && Bewertung::anzahl() === 2, 'zwei Bewertungen übernommen (doppelt gesendete nur einmal, leere verworfen): ' . Bewertung::anzahl());
Einladungen::abgleichen($k, $praxisName);
Einladungen::abgleichen($k, $praxisName);
check(Bewertung::anzahl() === 2 && Speicher::wert('bw_quittung') === '[]', 'kein zweites Mal gezählt, im Briefkasten gelöscht');

// Umstellung der Bewertung auf das Hybridverfahren: neuer Schlüssel; mit dem alten Schlüssel gesendete Bewertungen werden verworfen.
check(strlen((string)base64_decode(Bewertung::schluessel($k), true)) === (Mlkem::verfuegbar() ? 1220 : 91), 'frische Einrichtung: Bewertung hybrid');
if (Mlkem::verfuegbar()) {
    $bwMax = (int)Speicher::pdo()->query('SELECT MAX(id) FROM bewertungen')->fetchColumn();
    $bwSicher = [Speicher::wert('bw_schluessel'), Speicher::wert('bw_geheim')];
    Speicher::setzen('bw_schluessel', '');
    Mlkem::$python = '/nonexistent/python3';
    $alt = Bewertung::schluessel($k);
    check(strlen((string)base64_decode($alt, true)) === 91, 'ohne ML-KEM: Bewertung mit P-256');
    Einladungen::abgleichen($k, $praxisName);
    Mlkem::$python = null;
    [, $bAlt, [$code]] = $bewerten(['gesamt' => 4], $jetzt);
    check($code === 200 && $bAlt['paket']['v'] === 1, 'Bewertung mit dem alten Schlüssel abgegeben');
    $neu = Bewertung::schluessel($k);
    check(strlen((string)base64_decode($neu, true)) === 1220, 'umgestellt: Hybridschlüssel');
    check(!str_contains(BewertungAnsicht::seite($k, '', []), 'nachquantensicher'), 'kein Hinweis zum Neudrucken (noch nicht im Betrieb)');
    Einladungen::abgleichen($k, $praxisName);
    check(Bewertung::anzahl() === 2 && Speicher::wert('bw_quittung') === '[]', 'Bewertung mit dem alten Schlüssel verworfen und quittiert');
    [, $bNeu, [$code]] = $bewerten(['gesamt' => 3], $jetzt);
    check($code === 200 && $bNeu['paket']['v'] === 2, 'neue Bewertung hybrid verschlüsselt');
    Einladungen::abgleichen($k, $praxisName);
    check(Bewertung::anzahl() === 3, 'hybride Bewertung übernommen');
    Speicher::pdo()->prepare('DELETE FROM bewertungen WHERE id > ?')->execute([$bwMax]);    // spätere Zählungen bleiben gleich
}
$heute = date('Y-m-d', $jetzt);
$aw = Bewertung::auswertung($heute, $heute);
check($aw['anzahl'] === 2 && $aw['tablet'] === 1 && $aw['homepage'] === 1 && $aw['link'] === 0 && $aw['aushang'] === 0 && $aw['texte'] === 1 && $aw['werte'] === 6 && abs($aw['schnitt'] - 19 / 6) < 0.001, 'Auswertung: ' . json_encode($aw));
check($aw['fragen'][0]['id'] === 'gesamt' && $aw['fragen'][0]['n'] === 2 && $aw['fragen'][0]['schnitt'] === 3.5 && $aw['fragen'][1]['verteilung'] === [4 => 0, 3 => 1, 2 => 1, 1 => 0] && $aw['fragen'][2]['n'] === 1, 'je Frage mit Verteilung');
$kom = Bewertung::kommentare($k, null, null);
check(count($kom) === 1 && str_contains($kom[0]['texte']['text'], 'Wartezeit') && $kom[0]['wert'] === 4 && $kom[0]['monat'] === Bewertung::MONATE_LANG[(int)date('n', $jetzt)] . ' ' . date('Y', $jetzt), 'Freitext mit Monat, ohne Tag');
$zeile = Speicher::pdo()->query('SELECT * FROM bewertungen WHERE text <> \'\'')->fetch();
check(str_starts_with($zeile['text'], 'v1:') && !str_contains(json_encode($zeile), 'Wartezeit') && $zeile['tag'] === $heute, 'Freitext verschlüsselt gespeichert, nur der Tag');
// Verlauf und Vergleich mit dem Zeitraum davor (Zahlen direkt eingetragen)
$ein = Speicher::pdo()->prepare('INSERT INTO bewertungen (tag, quelle, werte) VALUES (?, ?, ?)');
foreach ([[-40, 2], [-45, 2], [-100, 1], [-200, 4]] as [$tage, $w]) $ein->execute([date('Y-m-d', $jetzt + $tage * 86400), 'link', json_encode(['gesamt' => $w])]);
[$von, $bis, $vv, $vb] = Bewertung::zeitraum('30', $jetzt);
check($bis === $heute && $von === date('Y-m-d', $jetzt - 29 * 86400) && $vb === date('Y-m-d', $jetzt - 30 * 86400) && $vv === date('Y-m-d', $jetzt - 59 * 86400), 'Zeitraum und Zeitraum davor');
check(Bewertung::auswertung($vv, $vb)['schnitt'] === 2.0 && Bewertung::auswertung($von, $bis)['anzahl'] === 2, 'Vergleich: davor 2,0 ' . json_encode([Bewertung::auswertung($vv, $vb), Bewertung::auswertung($von, $bis)['anzahl']]));
$v30 = Bewertung::verlauf('30', $jetzt);
check(count($v30) >= 5 && count($v30) <= 6 && end($v30)['n'] === 2 && $v30[0]['schnitt'] === null, 'Verlauf in Wochen, leere Wochen bleiben stehen');
$v365 = Bewertung::verlauf('365', $jetzt);
check(count($v365) === 12 || count($v365) === 13, 'Verlauf in Monaten: ' . count($v365));
check(array_sum(array_column($v365, 'n')) === 6 && array_sum(array_column(Bewertung::verlauf('alle', $jetzt), 'n')) === 6, 'alle Bewertungen im Verlauf');
// Zahlen für das QM (Patientenbefragung): nur Summen, keine Anmerkungen
Bewertung::$austauschQm = "$dir/austausch-qm";
check(Bewertung::meldenQm($jetzt) === false, 'ohne Austauschordner keine Zahlen ans QM');
mkdir(Bewertung::$austauschQm, 0770, true);
check(Bewertung::meldenQm($jetzt), 'Zahlen ans QM gemeldet');
$qmRoh = (string)file_get_contents(Bewertung::$austauschQm . '/befragung.json');
$qm = json_decode($qmRoh, true);
check($qm['format'] === 1 && $qm['an'] === true && $qm['stand'] === $heute && array_column($qm['fragen'], 'id') === ['gesamt', 'warten', 'team', 'erklaert'], 'QM: Kopf und Gesichter-Fragen (ohne Textfrage)');
check(array_map('strval', array_keys($qm['zeit'])) === ['30', '90', '365', 'alle'] && $qm['zeit']['alle']['anzahl'] === 6 && $qm['zeit']['30']['anzahl'] === 2 && $qm['zeit']['30']['vor'] == 2 && $qm['zeit']['alle']['vor'] === null, 'QM: Zeiträume mit Vergleich');
check(array_sum($qm['zeit']['alle']['fragen']['gesamt']['verteilung']) === $qm['zeit']['alle']['fragen']['gesamt']['n'] && array_sum($qm['zeit']['alle']['quellen']) === 6, 'QM: Verteilung und Herkunft');
check(count($qm['quartale']) >= 1 && count($qm['quartale']) <= Bewertung::QM_QUARTALE && end($qm['quartale'])['q'] === date('Y', $jetzt) . '-' . (intdiv((int)date('n', $jetzt) - 1, 3) + 1) && $qm['quartale'][0]['anzahl'] > 0
    && array_sum(array_column($qm['quartale'], 'anzahl')) === 6, 'QM: Quartale bis heute, führende leere entfallen');
check(!str_contains($qmRoh, 'Wartezeit war') && !str_contains($qmRoh, 'v1:'), 'QM: keine Anmerkungen in der Datei');
$zeitDatei = filemtime(Bewertung::$austauschQm . '/befragung.json');
check(Bewertung::meldenQm($jetzt) && filemtime(Bewertung::$austauschQm . '/befragung.json') === $zeitDatei && (fileperms(Bewertung::$austauschQm . '/befragung.json') & 0777) === 0660, 'QM: unverändert nicht neu geschrieben, Rechte 0660');
check(Bewertung::zahl(3.449) === '3,4' && Bewertung::prozent(4.0) === 100 && Bewertung::prozent(1.0) === 0 && Bewertung::prozent(null) === null, 'Zahlen');
// Fragen ändern: Text, Reihenfolge, neue Frage, entfernen; die Art bleibt
Bewertung::speichern(['an' => '1', 'einleitung' => 'Kurz gefragt', 'dank' => 'Danke!', 'neu_text' => 'Wie zufrieden waren Sie mit der Terminvergabe?', 'neu_typ' => 'gesichter',
    'f' => ['gesamt' => ['text' => 'Wie zufrieden sind Sie mit uns?', 'pos' => '2'], 'warten' => ['text' => 'Wartezeit?', 'pos' => '1'], 'team' => ['weg' => '1'], 'erklaert' => ['text' => 'Erklärt?', 'pos' => '3'], 'text' => ['text' => 'Noch etwas?', 'pos' => '9']]]);
$bwE = Bewertung::einstellungen();
check(array_column($bwE['fragen'], 'id')[0] === 'warten' && count($bwE['fragen']) === 5 && $bwE['fragen'][1]['text'] === 'Wie zufrieden sind Sie mit uns?' && str_starts_with($bwE['fragen'][4]['id'], 'f')
    && !in_array('team', array_column($bwE['fragen'], 'id'), true) && $bwE['dank'] === 'Danke!', 'Fragen geändert');
try { Bewertung::speichern(['f' => array_fill_keys(array_column($bwE['fragen'], 'id'), ['weg' => '1'])]); check(false, 'Bewertung ohne Fragen'); } catch (InvalidArgumentException) {}
Einladungen::abgleichen($k, $praxisName);
[, $o] = bk($url, '/b/oeffnen', []);
check($o['fragen'][0]['text'] === 'Wartezeit?' && $o['einleitung'] === 'Kurz gefragt' && count(Bewertung::auswertung(null, null)['fragen']) === 4, 'neue Fragen im Briefkasten; entfernte Frage nicht mehr in der Auswertung');
Bewertung::loeschen((int)$zeile['id']);
check(Bewertung::kommentare($k, null, null) === [], 'einzelne Bewertung entfernt');
$pdf = Pdf::aushang($praxisName, $bwLink, 'Kurz gefragt');
check(str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, 'Wie zufrieden sind Sie mit uns?') && substr_count($pdf, ' re') > 100 && str_contains($pdf, 'Kurz gefragt'), 'Aushang als PDF mit QR-Code');
Bewertung::speichern(['f' => [], 'einleitung' => '', 'dank' => '']);          // ausgeschaltet
check(Bewertung::fuerBriefkasten($k, $praxisName) === null, 'ausgeschaltet');
Einladungen::abgleichen($k, $praxisName);
[$code] = bk($url, '/b/oeffnen', []);
check($code === 404, 'Bewertung geschlossen');

// ---- Rechnungsversand: Wahl des Patienten geht als Voreinstellung an die Kasse ----
$rvBogen = Boegen::pruefen(['titel' => 'Versand', 'bausteine' => [
    ['id' => 'mail0', 'typ' => 'email', 'frage' => 'Ihre E-Mail-Adresse'],
    ['id' => 'tel0', 'typ' => 'telefon', 'frage' => 'Ihre Telefonnummer'],
    ['id' => 'rg', 'typ' => 'auswahl', 'frage' => 'Wie möchten Sie Ihre Rechnungen erhalten?', 'optionen' => ['Brief', 'Brief mit Kopie', 'E-Mail', 'Weiß nicht'], 'versand' => ['post', 'postdup', 'email', 'unsinn']],
    ['id' => 'rgmail', 'typ' => 'email', 'frage' => 'E-Mail-Adresse für Rechnungen', 'wenn' => ['id' => 'rg', 'wert' => 2]],
    ['id' => 'rghandy', 'typ' => 'telefon', 'frage' => 'Handynummer für das Passwort', 'wenn' => ['id' => 'rg', 'wert' => 2]],
    ['id' => 'ohne', 'typ' => 'auswahl', 'frage' => 'Ohne Bedeutung', 'optionen' => ['a', 'b'], 'versand' => ['', '']]]]);
$rvNach = array_column($rvBogen['bausteine'], null, 'id');
check($rvNach['rg']['versand'] === ['post', 'postdup', 'email', ''] && !isset($rvNach['ohne']['versand']), 'Bedeutung der Antworten für den Rechnungsversand geprüft');
check(!str_contains((string)json_encode(Boegen::fuerBriefkasten($rvBogen)), 'versand'), 'Bedeutung geht nicht an den Briefkasten');
$rvE = ['id' => 'AAAAAAAAAAAAAAAAAAAAAA', 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'email' => 'einladung@example.org', 'telefon' => '030 1234567', 'bogen' => $rvBogen];
check(Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 2, 'mail0' => 'allgemein@example.org', 'tel0' => '030 7654321', 'rgmail' => 'rechnung@example.org', 'rghandy' => '0170 1234567']])
    === ['weg' => 'mail', 'duplikat' => false, 'email' => 'rechnung@example.org', 'handy' => '0170 1234567'], 'E-Mail: Angaben der abhängigen Fragen gehen vor');
check(Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 2, 'mail0' => 'allgemein@example.org', 'tel0' => '0151 2345678']])
    === ['weg' => 'mail', 'duplikat' => false, 'email' => 'allgemein@example.org', 'handy' => '0151 2345678'], 'E-Mail: sonst die ersten Angaben des Bogens');
check(Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 2, 'tel0' => '030 7654321']])
    === ['weg' => 'mail', 'duplikat' => false, 'email' => 'einladung@example.org', 'handy' => ''], 'E-Mail: sonst die Adresse der Einladung; Festnetz ist keine Handynummer');
check(Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 1]])['duplikat'] === true && Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 0]])['weg'] === 'post'
    && Rechnungsversand::wahl($rvE, ['antworten' => ['rg' => 3]]) === null && Rechnungsversand::wahl($rvE, ['antworten' => []]) === null, 'Brief, Duplikat, Antwort ohne Bedeutung, nicht beantwortet');
Rechnungsversand::$austausch = "$dir/nicht-da";
check(Rechnungsversand::melden($rvE, ['antworten' => ['rg' => 0]]) === false, 'ohne Kasse nichts melden');
Rechnungsversand::$austausch = "$dir/fragebogen_kasse"; mkdir(Rechnungsversand::$austausch, 0770);
check(Rechnungsversand::melden($rvE, ['antworten' => ['rg' => 3]]) === false && Rechnungsversand::melden(['geburtsdatum' => ''] + $rvE, ['antworten' => ['rg' => 0]]) === false, 'ohne Wahl oder ohne Geburtsdatum nichts melden');
check(Rechnungsversand::melden($rvE, ['antworten' => ['rg' => 1]]) === true, 'Wahl an die Kasse gemeldet');
$rvDateien = glob("$dir/fragebogen_kasse/versand/*") ?: [];
$rvD = json_decode((string)file_get_contents($rvDateien[0] ?? ''), true);
check(count($rvDateien) === 1 && preg_match('/^[a-f0-9]{16}\.json$/D', basename($rvDateien[0])) === 1 && substr(sprintf('%o', fileperms($rvDateien[0])), -3) === '660'
    && array_diff_key($rvD, ['zeit' => 1]) === ['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'post', 'duplikat' => true, 'email' => 'einladung@example.org', 'handy' => ''], 'Datei für die Kasse: ' . json_encode($rvD));
check(str_contains(Rechnungsversand::text($rvE, ['antworten' => ['rg' => 1]]), 'Brief mit Duplikat') && Rechnungsversand::text($rvE, ['antworten' => []]) === '', 'Satz für die Ansicht');
$rvMuster = array_column(Boegen::pruefen(Muster::dateien()['privat'])['bausteine'], null, 'id');
check(($rvMuster['rgversand']['versand'] ?? null) === ['emailsms', 'emailgeb', 'post', 'postdup'] && ($rvMuster['rgversand']['vorwahl'] ?? null) === 0
    && ($rvMuster['rgversand']['kurz'] ?? '') === 'Rechnungsversand', 'Privatbogen fragt nach dem Rechnungsversand, E-Mail mit SMS vorbelegt');
$rvIds = array_keys($rvMuster);
check(array_search('pvssign', $rvIds, true) === array_search('pvs', $rvIds, true) + 1 && end($rvMuster)['typ'] === 'unterschrift' && end($rvMuster)['pflicht'] === true,
    'Privatbogen: Unterschrift zur Einwilligung direkt dahinter, die Unterschrift am Ende bestätigt alle Angaben');
// Rauchen mit Packungsjahren als eigener Eintrag, BMI, in beiden Mustern aus Dateien
foreach (array_intersect_key(Muster::dateien(), ['aufnahmelang' => 1, 'privat' => 1]) as $rvS => $rvM) {
    $rvB = Boegen::pruefen($rvM);
    $rvN = array_column($rvB['bausteine'], null, 'id');
    check(($rvN['py']['rechnung'] ?? '') === 'packyears' && $rvN['py']['zig'] === 'bi5f19rs' && $rvN['py']['jahre'] === 'rauchjahre' && $rvN['rauchjahre']['typ'] === 'zahl'
        && $rvN['rauchjahre']['wenn'] === ['id' => 'rauch', 'wert' => 2] && $rvN['exzig']['wenn'] === ['id' => 'rauch', 'wert' => 1] && ($rvN['bmi']['rechnung'] ?? '') === 'bmi'
        && $rvN['rauch']['eintrag'] === ['art' => 'freitext', 'titel' => 'nic'] && $rvN['berufstd']['wenn'] === ['id' => 'beruf', 'op' => 'gefuellt'], "Muster $rvS: Rauchen, Packungsjahre, BMI");
    $rvInhalt = ['antworten' => ['rauch' => 2, 'bi5f19rs' => 20, 'rauchjahre' => 30, 'groesse' => 180, 'gewicht' => 81]];
    $rvEin = Boegen::akteEintraege($rvB, $rvInhalt);
    $rvText = Boegen::akteText($rvB, $rvInhalt, "Bogen");
    check(count($rvEin) === 1 && $rvEin[0]['titel'] === 'nic' && str_contains($rvEin[0]['text'], 'Raucher: Ja') && str_contains($rvEin[0]['text'], 'Packungsjahre: 30')
        && !str_contains($rvEin[0]['text'], 'früher') && str_contains($rvText, 'BMI: 25') && str_contains($rvText, 'Normalgewicht') === false && !str_contains($rvText, 'Packungsjahre')
        && !str_contains($rvText, '::'), "Muster $rvS: Akteneintrag " . json_encode([$rvEin, $rvText], JSON_UNESCAPED_UNICODE));
}
// E-Mail mit gewähltem Passwortweg, vorbelegte Antwort
$pwBogen = Boegen::pruefen(['titel' => 'PW', 'bausteine' => [
    ['id' => 'rg', 'typ' => 'auswahl', 'frage' => 'Rechnung?', 'optionen' => ['Brief', 'Mail SMS', 'Mail Geburtsdatum'], 'versand' => ['post', 'emailsms', 'emailgeb'], 'vorwahl' => 1],
    ['id' => 'm1', 'typ' => 'email', 'frage' => 'Mail', 'wenn' => ['id' => 'rg', 'wert' => 1]], ['id' => 't1', 'typ' => 'telefon', 'frage' => 'Handy', 'wenn' => ['id' => 'rg', 'wert' => 1]],
    ['id' => 'm2', 'typ' => 'email', 'frage' => 'Mail', 'wenn' => ['id' => 'rg', 'wert' => 2]],
    ['id' => 'x', 'typ' => 'auswahl', 'frage' => 'X', 'optionen' => ['a', 'b'], 'vorwahl' => 7]]]);
$pwNach = array_column($pwBogen['bausteine'], null, 'id');
check($pwNach['rg']['vorwahl'] === 1 && !isset($pwNach['x']['vorwahl']), 'Vorbelegte Antwort geprüft');
$pwBk = array_column(Boegen::fuerBriefkasten($pwBogen)['bausteine'], null, 'id');
check(($pwBk['rg']['vorwahl'] ?? null) === 1 && !isset($pwBk['rg']['versand']), 'Vorbelegung geht an den Briefkasten, die Bedeutung nicht');
$pwE = ['id' => 'pw1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1980-04-12', 'email' => '', 'telefon' => '', 'bogen' => $pwBogen];
$pwW = Rechnungsversand::wahl($pwE, ['antworten' => ['rg' => 1, 'm1' => 'sms@example.org', 't1' => '0170 1234567', 'm2' => 'geb@example.org']]);
check($pwW === ['weg' => 'mail', 'duplikat' => false, 'email' => 'sms@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms'], 'E-Mail mit Passwort per SMS: ' . json_encode($pwW));
$pwW = Rechnungsversand::wahl($pwE, ['antworten' => ['rg' => 2, 'm1' => 'sms@example.org', 'm2' => 'geb@example.org']]);
check($pwW['passwort'] === 'birthdate' && $pwW['email'] === 'geb@example.org', 'E-Mail mit Geburtsdatum nimmt die Adresse der gewählten Antwort');
check(!isset(Rechnungsversand::wahl($pwE, ['antworten' => ['rg' => 0]])['passwort']), 'Brief ohne Passwortweg');
check(str_contains(Rechnungsversand::text($pwE, ['antworten' => ['rg' => 1, 'm1' => 'sms@example.org']]), 'Passwort per SMS (Handynummer fehlt)'), 'Text nennt den Passwortweg');
check(Rechnungsversand::melden($pwE, ['antworten' => ['rg' => 2, 'm2' => 'geb@example.org']]) === true, 'Wahl mit Passwortweg gemeldet');
$pwDatei = Rechnungsversand::$austausch . '/versand/' . substr(hash('sha256', 'pw1'), 0, 16) . '.json';
check((json_decode((string)file_get_contents($pwDatei), true)['passwort'] ?? '') === 'birthdate', 'Passwortweg steht in der Meldung an die Kasse');

// Symbole der Fragebögen: Muster bringen eines mit, jedes angebotene gibt es in der Basis
check(Boegen::aussehen(['muster' => 'dmposteo', 'daten' => []])['symbol'] === 'knochen' && Boegen::aussehen(['muster' => '', 'daten' => []])['symbol'] === 'dokument', 'Symbol der Muster');
require_once __DIR__ . '/../../../core/php/Symbole.php';
foreach (Boegen::SYMBOLE as $liste) foreach ($liste as $n) check(\Praxisherz\Core\Symbole::gibt($n), 'Symbol fehlt in der Basis: ' . $n);
foreach (Boegen::MUSTER_SYMBOL as $n) check(Boegen::symbolGueltig($n), 'Muster-Symbol nicht zur Wahl: ' . $n);


// ---- Anmeldung zur Lehrpraxis: freie Wochen aus Personal als Antwortmöglichkeiten, Anmeldung zurück ----
$lpDir = sys_get_temp_dir() . '/fb-lehr-' . bin2hex(random_bytes(4));
mkdir($lpDir, 0770, true);
\PraxisherzFragebogen\Lehranmeldung::$austausch = $lpDir;
\PraxisherzFragebogen\Lehranmeldung::$heute = '2027-02-10';
$lpMuster = json_decode(file_get_contents(dirname(__DIR__) . '/muster/lehrpraxis.json'), true)['daten'];
$lpBogen = Boegen::pruefen(['titel' => 'Anmeldung Lehrpraxis', 'kurz' => 'Test'] + $lpMuster);
$lpFrage = array_values(array_filter($lpBogen['bausteine'], fn($b) => $b['id'] === 'lpwochen'))[0];
check(($lpFrage['quelle'] ?? '') === 'lehrwochen' && \PraxisherzFragebogen\Lehranmeldung::hat($lpBogen) && !isset(array_values(array_filter(Boegen::fuerBriefkasten($lpBogen)['bausteine'], fn($b) => $b['id'] === 'lpwochen'))[0]['quelle']), 'Feld „quelle“ bleibt beim Prüfen und geht nicht an den Briefkasten');
$wirft = static function (callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; };
check($wirft(fn() => \PraxisherzFragebogen\Lehranmeldung::einsetzen($lpBogen), 'fehlen'), 'ohne gemeldete Wochen keine Einladung');
file_put_contents("$lpDir/freie-wochen.json", json_encode(['format' => 1, 'wochen' => ['2027-03-08', '2027-02-08', '2027-03-01', '2027-03-02', 'x', '2027-04-19']]));
check(\PraxisherzFragebogen\Lehranmeldung::wochen() === ['2027-03-01', '2027-03-08', '2027-04-19'], 'nur künftige Montage, sortiert');
$lpMit = \PraxisherzFragebogen\Lehranmeldung::einsetzen($lpBogen);
$lpOpt = array_values(array_filter($lpMit['bausteine'], fn($b) => $b['id'] === 'lpwochen'))[0]['optionen'];
check(count($lpOpt) === 3 && $lpOpt[0] === ['text' => '01.03.–05.03.2027 (KW 9)', 'punkte' => 0, 'woche' => '2027-03-01'] && \PraxisherzFragebogen\Lehranmeldung::einsetzen(['bausteine' => [['id' => 'a', 'typ' => 'text']]]) === ['bausteine' => [['id' => 'a', 'typ' => 'text']]], 'Wochen eingesetzt; andere Bögen unverändert');
$lpE = ['id' => 'lehr-einladung-1', 'name' => 'Lea Marie Probe', 'telefon' => '', 'email' => 'alt@example.org', 'bogen' => $lpMit];
$lpIn = ['antworten' => ['lpart' => 1, 'lpuni' => 'Universität Beispielstadt', 'lpsem' => '7', 'lptel' => '0151 00000003', 'lpmail' => 'lea@example.org', 'lpwochen' => [2, 0], 'lpnotiz' => 'Vorerfahrung im Rettungsdienst']];
$lpA = \PraxisherzFragebogen\Lehranmeldung::anmeldung($lpE, $lpIn);
check($lpA === ['name' => 'Lea Marie Probe', 'art' => 'famulatur', 'uni' => 'Universität Beispielstadt', 'semester' => '7', 'telefon' => '0151 00000003', 'email' => 'lea@example.org', 'notiz' => 'Vorerfahrung im Rettungsdienst', 'adresse' => '', 'wochen' => ['2027-03-01', '2027-04-19']]
    && \PraxisherzFragebogen\Lehranmeldung::anmeldung(['id' => 'x', 'name' => 'Max Mustermann', 'bogen' => ['bausteine' => [['id' => 'a', 'typ' => 'text']]]], ['antworten' => ['a' => 'b']]) === null, 'Anmeldung aus den Antworten: ' . json_encode($lpA, JSON_UNESCAPED_UNICODE));
check(\PraxisherzFragebogen\Lehranmeldung::melden($lpE, $lpIn) && count($lpDateien = glob("$lpDir/anmeldung/*.json")) === 1 && preg_match('#/[0-9a-f]{16}\.json$#', $lpDateien[0]) === 1
    && json_decode(file_get_contents($lpDateien[0]), true)['wochen'] === ['2027-03-01', '2027-04-19'] && (fileperms($lpDateien[0]) & 0777) === 0660, 'Anmeldung an Personal abgelegt');
unlink($lpDateien[0]);
check(in_array('lpname', array_column($lpMit['bausteine'], 'id'), true) && in_array('lpadr', array_column($lpMit['bausteine'], 'id'), true), 'Muster fragt Name und Anschrift');
// Ältere Fassung des Musters ohne Name und Anschrift: beides wird beim Schicken vorn ergänzt
$lpAlt = \PraxisherzFragebogen\Lehranmeldung::einsetzen(['bausteine' => array_values(array_filter($lpBogen['bausteine'], fn($b) => !in_array($b['id'], ['lpname', 'lpadr'], true)))]);
check(array_slice(array_column($lpAlt['bausteine'], 'id'), 0, 2) === ['lpname', 'lpadr'], 'ältere Fassung: Name und Anschrift ergänzt');
// Einladung nur mit E-Mail-Adresse: kein Name, kein Geburtsdatum, kein SMS-Code; der Briefkasten fragt nicht nach dem Geburtsdatum
$lpId = Boegen::speichern(0, 'Anmeldung Lehrpraxis', 'Test', true, $lpMuster, 'anna');
check($wirft(fn() => Einladungen::anlegen($k, $lpId, ['name' => '', 'geburtsdatum' => '', 'email' => ''], false, 'anna'), 'E-Mail-Adresse'), 'Lehrpraxis: ohne E-Mail-Adresse abgelehnt');
$lpNeu = Einladungen::anlegen($k, $lpId, ['pid' => 'p-1', 'name' => '', 'geburtsdatum' => '1990-01-01', 'email' => 'lea@example.org'], true, 'anna');
$lpEin = Einladungen::eins($lpNeu['id']);
check($lpNeu['code'] === '' && $lpEin['geburtsdatum'] === '' && $lpEin['pid'] === '' && $lpEin['name'] === 'lea@example.org' && $lpEin['email'] === 'lea@example.org', 'Lehrpraxis: nur die E-Mail-Adresse gespeichert');
$lpFb = (new ReflectionMethod(Einladungen::class, 'fuerBriefkasten'))->invoke(null, $lpEin, 'Praxis');
check(($lpFb['inhalt']['bogen']['ohne_geb'] ?? null) === true, 'Briefkasten bekommt „ohne Geburtsdatum“');
$normal = Einladungen::eins(Einladungen::anlegen($k, $zweit, $patient, false, 'anna')['id']);
check(!isset((new ReflectionMethod(Einladungen::class, 'fuerBriefkasten'))->invoke(null, $normal, 'Praxis')['inhalt']['bogen']['ohne_geb']), 'sonst fragt der Briefkasten weiter nach dem Geburtsdatum');
check($wirft(fn() => \PraxisherzFragebogen\Tablets::schicken($k, 'gibt-es-nicht', $lpEin), 'nicht ans Tablet'), 'Tablet ohne Geburtsdatum abgelehnt');
// Antwort ohne Geburtsdatum: gleich an Personal, mit Name und Anschrift aus dem Bogen
$lpAnt = ['lpname' => 'Lea Marie Probe', 'lpadr' => "Musterweg 1\n12345 Beispielstadt", 'lpart' => 0, 'lpuni' => 'Universität Beispielstadt', 'lptel' => '0151 00000003', 'lpmail' => 'lea@example.org', 'lpwochen' => [1]];
(new ReflectionMethod(Einladungen::class, 'uebernehmen'))->invoke(null, $k, $lpEin, ['id' => $lpEin['id'], 'antworten' => $lpAnt, 'geburtsdatum' => ''], time());
$lpDatei = glob("$lpDir/anmeldung/*.json");
$lpJ = $lpDatei ? json_decode(file_get_contents($lpDatei[0]), true) : [];
check(count($lpDatei) === 1 && $lpJ['name'] === 'Lea Marie Probe' && $lpJ['adresse'] === "Musterweg 1\n12345 Beispielstadt" && $lpJ['art'] === 'block' && $lpJ['wochen'] === ['2027-03-08'], 'Anmeldung ohne Geburtsdatum an Personal: ' . json_encode($lpJ, JSON_UNESCAPED_UNICODE));
check(Einladungen::eins($lpEin['id'])['name'] === 'Lea Marie Probe' && (int)Einladungen::eins($lpEin['id'])['geb_ok'] === -1, 'Name aus dem Bogen in der Liste');
exec('rm -r ' . escapeshellarg($lpDir));
\PraxisherzFragebogen\Lehranmeldung::$heute = null;

// ---- Verzeichnis der Basis: Wahl und Einwilligung melden, angeforderte Fragebögen zur Einwilligung schicken ----
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$Z = \PraxisherzFragebogen\Zentral::class;
$V = \Praxisherz\Core\Verzeichnis::class;
$ewId = $Z::bogenId();
$ewB = Boegen::eins($ewId);
check($ewId > 0 && $ewB['aktiv'] && $ewB['titel'] === 'Versand und Einwilligung' && $Z::istEinwilligung($ewB['daten']), 'Muster „Versand und Einwilligung“ eingeschaltet und gefunden');
check(!isset(array_values(array_filter(Boegen::fuerBriefkasten($ewB['daten'])['bausteine'], fn($b) => $b['id'] === 'einw'))[0]['einwilligung']), 'Bedeutung geht nicht an den Briefkasten');
foreach (['rgversand', 'privat'] as $mu) {
    $ids = array_column(json_decode((string)file_get_contents(dirname(__DIR__) . "/muster/$mu.json"), true)['daten']['bausteine'], 'id');
    check(in_array('dokversand', $ids, true) && in_array('einw', $ids, true) && array_search('einw', $ids, true) < array_search('unterschrift', $ids, true), "Muster $mu fragt Dokumente und Einwilligung vor der Unterschrift");
}
$ewE = ['id' => 'ew-einladung-1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'telefon' => '', 'email' => '', 'bogen' => $ewB['daten']];
$ewA = ['rgversand' => 0, 'dokversand' => 0, 'ewmail' => 'max@example.org', 'ewhandy' => '0170 1234567', 'einw' => 0, 'unterschrift' => 'data:image/png;base64,AAAA'];
check($Z::wahl($ewE, ['antworten' => $ewA]) === ['rechnung' => 'mail', 'passwort' => 'sms', 'dokumente' => 'mail', 'einwilligung' => 'ja', 'email' => 'max@example.org', 'handy' => '0170 1234567'],
    'Wahl aus dem Bogen: ' . json_encode($Z::wahl($ewE, ['antworten' => $ewA])));
check(!isset($Z::wahl($ewE, ['antworten' => ['unterschrift' => ''] + $ewA])['einwilligung']) && $Z::wahl($ewE, ['antworten' => ['einw' => 1] + $ewA])['einwilligung'] === 'nein', 'Ja nur mit Unterschrift');
check($Z::wahl($ewE, ['antworten' => ['ewmail' => 'x@example.org']]) === [], 'ohne Wahl nichts zu melden');
$ewDir = sys_get_temp_dir() . '/fb-zentral-' . bin2hex(random_bytes(4));
mkdir("$ewDir/spool", 0770, true);
$V::$ordner = "$ewDir/patienten"; $V::$meldungen = "$ewDir/spool"; $V::$nurLesen = false; $V::zuruecksetzen();
$ewRid = $V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'email' => 'max@example.org'], 'patient', 'Test');
$ewOhne = $V::speichern(0, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => ['0151 2345678']], 'patient', 'Test');
$V::anfordern($ewRid, 'Carla', time() - 60); $V::anfordern($ewOhne, 'Carla', time() - 60);
$V::zuruecksetzen();
\PraxisherzPatienten::$ordner = "$ewDir/patienten"; \PraxisherzPatienten::$meldungen = "$ewDir/spool";
// Vorbelegung beim Schicken: Handynummer und E-Mail aus dem Verzeichnis (Nummer, sonst Name + Geburtsdatum; Festnetz nie)
check($Z::kontakt('4711', '', '') === ['telefon' => '', 'email' => 'max@example.org'] && $Z::kontakt('004712', 'egal', '') === ['telefon' => '+491512345678', 'email' => ''], 'Kontakt über die Patientennummer');
check($Z::kontakt('', 'Erika Musterfrau', '1985-05-12')['telefon'] === '+491512345678' && $Z::kontakt('', 'Musterfrau Erika', '1985-05-12')['telefon'] === '+491512345678', 'Kontakt über Name und Geburtsdatum');
check($Z::kontakt('', 'Erika Musterfrau', '1985-05-13') === ['telefon' => '', 'email' => ''] && $Z::kontakt('9999', '', '') === ['telefon' => '', 'email' => ''] && $Z::kontakt("47'11", '', '') === ['telefon' => '', 'email' => ''], 'unbekannt oder ungültig: nichts');
$vorher = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
check($Z::auftraege($k, 'Praxis Dr. Beispiel') === 2 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn() === $vorher + 2, 'beide angeforderten Fragebögen angelegt und geschickt');
$ewNeu = Speicher::pdo()->query("SELECT * FROM einladungen ORDER BY erstellt DESC, rowid DESC LIMIT 2")->fetchAll();
$wege = array_column($ewNeu, 'wege', 'email');
check(($wege['max@example.org'] ?? '') === 'email' && in_array('sms', $wege, true), 'zuerst per E-Mail, ohne E-Mail-Adresse per SMS: ' . json_encode($wege));
$mails = array_filter(glob("$dir/ausgang/*/*.json") ?: glob("$dir/ausgang/*.json") ?: [], fn($f) => str_contains((string)file_get_contents($f), 'Einwilligung'));
check($mails && str_contains((string)file_get_contents(array_values($mails)[0]), 'nur mit Ihrer Einwilligung elektronisch'), 'Text: Dokumente nur nach Einwilligung elektronisch');
check($Z::auftraege($k, 'Praxis') === 0, 'jede Anforderung nur einmal, auch bevor die Basis zurückgemeldet hat');
$V::$nurLesen = false; $V::zuruecksetzen(); $V::$besitzerVon = fn() => 'fragebogen';
check(($V::meldungen(['fragebogen'])['ok'] ?? 0) === 2, 'Rückmeldungen übernommen');
$ewP = $V::eintrag($ewRid);
check((int)$ewP['anfrage'] === 0 && $ewP['einw'] === 'geschickt' && $ewP['einw_quelle'] === 'fragebogen', 'Anforderung erledigt, „Fragebogen geschickt“ vermerkt');
// Ausgefüllt mit Unterschrift: schriftliche Einwilligung, Wünsche und Kontakt im Verzeichnis
// Meldeordner nicht beschreibbar (Hintergrunddienst bis beta.77): die Meldung bleibt an der Einladung offen und wird im Abgleich nachgeholt
$ewId = 'EwNachholen0123456789A';
Speicher::pdo()->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, ablauf, erstellt, erstellt_von, geaendert, geschlecht, teile, nummer, geb_ok, ausgefuellt, antworten)
    VALUES (?, 0, 'Versand und Einwilligung', ?, '', 'Max Mustermann', '1970-04-01', '', '', '', '', '', 'ausgefuellt', ?, ?, 'test', ?, '', '', '4711', 1, ?, ?)")
    ->execute([$ewId, json_encode($ewB['daten']), time() + 86400, time(), time(), time(), $k->verschluesseln((string)json_encode(['antworten' => $ewA]), 'antworten')]);
\PraxisherzPatienten::$meldungen = "$ewDir/gibtsnicht";
check($Z::meldenMerken(Einladungen::eins($ewId), ['antworten' => $ewA]) === false && (int)Einladungen::eins($ewId)['zentral_offen'] === 1, 'gescheiterte Meldung gemerkt');
check($Z::nachholen($k) === 0 && (int)Einladungen::eins($ewId)['zentral_offen'] === 1, 'Ordner weiter nicht erreichbar: bleibt offen');
\PraxisherzPatienten::$meldungen = "$ewDir/spool";
check($Z::nachholen($k) === 1 && (int)Einladungen::eins($ewId)['zentral_offen'] === 0 && $Z::nachholen($k) === 0, 'nachgemeldet');
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$ewId]);
check($Z::melden($ewE, ['antworten' => $ewA]) === true, 'Wahl gemeldet');
$V::meldungen(['fragebogen']);
$ewP = $V::eintrag($ewRid);
check($V::ohneRueckfrage($ewP) && $ewP['rechnung'] === 'mail' && $ewP['dokumente'] === 'mail' && $ewP['passwort'] === 'sms' && $ewP['handy'] === '+491701234567', 'Einwilligung aus dem Fragebogen gilt ohne Rückfrage: ' . json_encode(array_intersect_key($ewP, array_flip(['einw', 'einw_quelle', 'rechnung', 'dokumente', 'passwort', 'handy']))));
// Ohne Adresse: Rückmeldung mit Grund
$V::speichern($ewOhne, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => [], 'handy' => ''], 'patient', 'Test');
$pdoZ = new PDO("sqlite:$ewDir/patienten/patienten.sqlite"); $pdoZ->exec("UPDATE patienten SET anfrage = 5 WHERE rid = $ewOhne"); $pdoZ = null;
$V::$nurLesen = true; $V::zuruecksetzen();
check($Z::auftraege($k, 'Praxis') === 0, 'ohne E-Mail und Handy nichts geschickt');
$V::$nurLesen = false; $V::zuruecksetzen(); $V::meldungen(['fragebogen']);
check($V::eintrag($ewOhne)['anfrage_stand'] === 'adresse' && (int)$V::eintrag($ewOhne)['anfrage'] === 0, 'Grund zurückgemeldet');
$V::$besitzerVon = null;
exec('rm -r ' . escapeshellarg($ewDir));

// ---- Vertretungsanfrage der Basis: Auftrag im Paket „zeiten“, Antwortseite ohne Geburtsdatum, Antwort als Datei an die Basis ----
$vtDir = "$dir/vt"; mkdir($vtDir);
\PraxisherzFragebogen\Vertretung::$ordner = $vtDir;
$vtK = 'a1b2c3d4e5f6a7b8';
$vtAuftrag = ['kennung' => $vtK, 'email' => 'praxis@example.org', 'praxis' => 'Hausarztpraxis Erika Muster', 'von' => 'Praxis Dr. med. Erika Beispiel',
    'betreff' => 'Vertretung gesucht: 23.12. – 03.01.', 'text' => "Liebe Kolleginnen und Kollegen,\n\nAntwort per E-Mail.", 'text_online' => "Liebe Kolleginnen und Kollegen,\n\nOnline: {{link}}",
    'urlaube' => [['id' => 'aaaaaaaaaaaaaaaa', 'titel' => 'Winterurlaub', 'zeitraum' => 'Mi 23.12.2026 – So 03.01.2027', 'notiz' => 'Labor bitte nur Notfälle', 'tage' => ['2026-12-23', '2026-12-24', '2026-12-28']],
        ['id' => 'bbbbbbbbbbbbbbbb', 'titel' => 'Fortbildung', 'zeitraum' => 'Mo 15.03.2027', 'notiz' => '', 'tage' => ['2027-03-15']]]];
check(\PraxisherzFragebogen\Vertretung::auftrag(['kennung' => 'x'] + $vtAuftrag) === null && \PraxisherzFragebogen\Vertretung::auftrag(['email' => 'kaputt'] + $vtAuftrag) === null, 'ungültige Aufträge verworfen');
$vtVerb = json_decode((string)file_get_contents("$dir/verbindungen/fragebogen.json"), true);
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode($vtVerb + ['zeiten' => ['format' => 1, 'anfragen' => [$vtAuftrag]]]));
$vtK2 = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
$vorher = count(glob("$dir/ausgang/*.json"));
check(Einladungen::abgleichen($vtK2, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Abgleich mit Vertretungsanfrage');
$vtStand = json_decode((string)file_get_contents("$vtDir/vertretung-$vtK.stand.json"), true);
check(($vtStand['ok'] ?? false) === true && $vtStand['online'] === true && substr(sprintf('%o', fileperms("$vtDir/vertretung-$vtK.stand.json")), -3) === '660', 'Stand an die Basis: ' . json_encode($vtStand));
$vtMails = array_values(array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json")), fn($m) => ($m['betreff'] ?? '') === 'Vertretung gesucht: 23.12. – 03.01.'));
check(count(glob("$dir/ausgang/*.json")) === $vorher + 1 && count($vtMails) === 1 && $vtMails[0]['an'] === ['praxis@example.org'] && str_contains($vtMails[0]['text'], $url . '/f/') && !str_contains($vtMails[0]['text'], '{{link}}'), 'Anschreiben mit Link verschickt');
check(Einladungen::abgleichen($vtK2, 'Praxis Dr. med. Erika Beispiel')['ok'] && count(glob("$dir/ausgang/*.json")) === $vorher + 1, 'jeder Auftrag nur einmal');
$vtE = Speicher::pdo()->query("SELECT * FROM einladungen WHERE vertretung <> ''")->fetch();
check($vtE && $vtE['status'] === 'offen' && $vtE['geburtsdatum'] === '' && !in_array($vtE['id'], array_column(array_merge(...array_map(fn($r) => Einladungen::liste($r), array_keys(Einladungen::REITER))), 'id'), true), 'Einladung im Briefkasten, nicht in den Listen');
[$code, $auf] = bk($url, '/f/' . $vtE['id'] . '/oeffnen', ['code' => '']);
$vtIds = array_column($auf['bogen']['bausteine'], 'id');
check($code === 200 && ($auf['bogen']['ohne_geb'] ?? false) === true && $vtIds === ['vtinfo', 'vu0', 'vt0', 'vu1', 'vt1', 'vnotiz', 'vname'], 'Antwortseite ohne Geburtsdatum: ' . json_encode($vtIds));
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $vtE['id'], 'geburtsdatum' => '', 'antworten' => ['vu0' => 1, 'vt0' => [0, 2], 'vu1' => 0, 'vnotiz' => 'Sprechstunde nur vormittags', 'vname' => 'Max Muster']],
    $auf['schluessel'], $vtE['id']);
[$code, $j] = bk($url, '/f/' . $vtE['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 200 && ($j['ok'] ?? false), 'Antwort abgeschickt');
check(Einladungen::abgleichen($vtK2, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Antwort abgeholt');
$vtA = json_decode((string)@file_get_contents("$vtDir/vertretung-$vtK.json"), true);
check(is_array($vtA) && $vtA['antworten'] === [['urlaub' => 'aaaaaaaaaaaaaaaa', 'stand' => 'teil', 'tage' => ['2026-12-23', '2026-12-28']], ['urlaub' => 'bbbbbbbbbbbbbbbb', 'stand' => 'ganz', 'tage' => []]]
    && $vtA['notiz'] === 'Sprechstunde nur vormittags' && $vtA['name'] === 'Max Muster' && Einladungen::eins($vtE['id'])['status'] === 'abgelegt', 'Antwort an die Basis: ' . json_encode($vtA, JSON_UNESCAPED_UNICODE));
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode($vtVerb));
\PraxisherzFragebogen\Vertretung::$ordner = null;

echo "Fragebogen: alle Tests bestanden\n";
