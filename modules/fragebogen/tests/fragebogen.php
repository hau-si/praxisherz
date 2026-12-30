<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Fragebogen: Fragebögen, Einladungen und der ganze Weg über einen echten Briefkasten (php -S briefkasten/public/index.php) mit
// Verschlüsselung im Browser (briefkasten/public/formular.js unter Node). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
/**
 * Startet den Webdienst von PHP auf einem freien Port. Er gilt erst als gestartet, wenn er das selbst in sein Protokoll schreibt:
 * Eine Antwort am Port allein könnte von einem fremden Programm kommen. Ist der Port inzwischen belegt, folgt ein neuer Versuch.
 * @return array{0: resource, 1: int} Prozess und Port
 */
function webdienst(string $skript, string $log, ?string $ordner = null, ?array $umgebung = null): array {
    $port = 0;
    for ($versuch = 0; $versuch < 10; $versuch++) {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
        $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", $skript], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $log, 'w']], $rohr, $ordner, $umgebung);
        for ($i = 0; $i < 200 && proc_get_status($p)['running']; $i++) {
            if (str_contains((string)file_get_contents($log), "127.0.0.1:$port) started")) return [$p, $port];
            usleep(50000);
        }
        proc_terminate($p);
        proc_close($p);
    }
    check(false, "Webdienst startet nicht (zuletzt Port $port): " . trim((string)file_get_contents($log)));
}
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Gliederung, Bewertung, BewertungAnsicht, Boegen, Einladungen, Fachbaustein, Mappe, Mlkem, Muster, Pdf, Postfach, Pruefung, Rechnungsversand, Speicher, Start, Tablets, Wege, Zeichenbild, Zentral, Umschlag, FesteLinks};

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
check(count($alle) === 25 && count(Boegen::alle(true)) === 4, 'fünfundzwanzig Muster; CAT und alle Muster aus Dateien außer „Versand und Einwilligung“ ausgeschaltet');
$titel = array_column($alle, 'titel');
foreach (['Aufnahmebogen', 'Datenschutzerklärung', 'Gesundheitsuntersuchung', 'CAT-Test (COPD)', 'Aufnahmebogen (ausführlich)', 'Aufnahmebogen Privatpatienten', 'Rechnungsversand (Privatpatienten)', 'Reisemedizinische Beratung',
    'Kopfschmerz-Fragebogen', 'ACT – Asthmakontrolltest', 'DMP Asthma – Verlaufsbogen', 'DMP COPD – Verlaufsbogen', 'DMP KHK – Verlaufsbogen', 'DMP Diabetes mellitus Typ 2 – Verlaufsbogen', 'DMP Osteoporose – Verlaufsbogen', 'Aufnahmebogen Vertretung'] as $t) check(in_array($t, $titel, true), "Muster $t");
Boegen::loeschen($alle[0]['id']);
Boegen::musterAnlegen();
check(count(Boegen::alle()) === 24, 'gelöschte Muster kommen nicht wieder');
// Vorhandene Installation (Merkliste kennt nur die ersten beiden Dateien): neue Muster kommen einmal dazu, ausgeschaltet; Gelöschte und Vorhandene nicht wieder
$mvWeg = array_values(array_filter(Boegen::alle(), fn($b) => in_array($b['muster'], ['reise', 'kopfschmerz', 'dmpkhk'], true)));
foreach ($mvWeg as $b) Boegen::loeschen($b['id']);
Speicher::setzen('muster_dateien', json_encode(['aufnahmelang', 'privat', 'dmpkhk', 'act']));
Boegen::musterAnlegen();
$mvDa = array_column(Boegen::alle(), 'aktiv', 'muster');
check(count($mvWeg) === 3 && count(Boegen::alle()) === 23 && isset($mvDa['reise'], $mvDa['kopfschmerz']) && !isset($mvDa['dmpkhk']) && !isset($mvDa['act']) && !$mvDa['reise'] && json_decode(Speicher::wert('muster_dateien'), true) == array_merge(['aufnahmelang', 'privat', 'dmpkhk', 'act'], array_values(array_diff(Muster::DATEIEN, ['aufnahmelang', 'privat', 'dmpkhk', 'act']))),
    'neue Muster kommen in vorhandene Installationen, jede Kennung einmal');
Boegen::musterAnlegen();
check(count(Boegen::alle()) === 23, 'kein zweites Mal');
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
// Gliederung: jede Frage genau einmal, Abschnitte in jedem langen Muster, Einwilligungen erst nach der Gesundheit, Freitext erst am Ende
foreach (Gliederung::plaene() as $glK => $glPlan) {
    $glM = Boegen::pruefen(Muster::alle()[$glK])['bausteine']; $glAlt = array_column(Muster::roh()[$glK]['bausteine'], 'id'); $glNeu = array_column($glM, 'id');
    check(count($glAlt) === count($glNeu) && !array_diff($glAlt, $glNeu) && !array_diff($glAlt, array_merge(...array_values($glPlan))) && ($glM[0]['abschnitt'] ?? '') !== '' && count(array_column($glM, 'abschnitt')) >= 4, "Gliederung $glK: vollständig und in Abschnitten");
}
$glSicht = array_column(Boegen::fuerPatient(Boegen::pruefen(Muster::alle()['privat']), 'w', 30)['bausteine'], 'id');
check(array_slice($glSicht, -10) === ['baszr34t', 'b78s7d2c', 'rgversand', 'dokversand', 'einwinfo', 'einw', 'einwsms', 'einwerin', 'sonst', 'unterschrift'],
    'Privatbogen: Kontakt und Einwilligungen auf einer Seite, dann Freitext und Unterschrift: ' . implode(',', $glSicht));
// Abschnittsnamen beim Patienten: an jeder Frage, auch wenn die erste des Abschnitts wegfällt; übersetzt, zweimal angewandt gleich, nie bei nur einem Abschnitt
$abB = Boegen::pruefen(['bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'A?', 'abschnitt' => 'Anlass'], ['id' => 'b', 'typ' => 'text', 'frage' => 'B?', 'abschnitt' => 'Für Frauen', 'nur' => ['geschlecht' => ['w']]], ['id' => 'c', 'typ' => 'text', 'frage' => 'C?']],
    'sprachen' => ['en' => ['bausteine' => ['b' => ['frage' => 'B', 'abschnitt' => 'Women']]], 'tr' => ['bausteine' => ['c' => ['frage' => 'C']]]]]);
$abP = Boegen::fuerPatient($abB, 'm', 40);
$abK = Boegen::fuerBriefkasten($abP);
check(array_column($abK['bausteine'], 'ab', 'id') === ['a' => 'Anlass', 'c' => 'Für Frauen'] && !isset($abK['bausteine'][0]['abschnitt']) && $abK['sprachen']['en']['bausteine']['a']['ab'] === 'Reason for your visit' && $abK['sprachen']['en']['bausteine']['c']['ab'] === 'Women'
    && !isset($abK['sprachen']['tr']['bausteine']['c']['ab']) && Boegen::fuerPatient($abP, '', null) == $abP, 'Abschnittsnamen an jeder Frage: ' . json_encode($abK));
$abB['bausteine'][1]['abschnitt'] = 'Neuer Abschnitt';
check(array_column(Boegen::fuerPatient($abB, '', null)['bausteine'], 'ab') === [] && !isset(array_column(Boegen::pruefen($abP)['bausteine'], null, 'id')['a']['ab']), 'ein einziger oder unbenannter Abschnitt bleibt unsichtbar');
foreach (['aufnahmelang', 'privat', 'vertretung'] as $m) {
    $abP = Boegen::fuerPatient(Boegen::pruefen(Muster::alle()[$m]), 'w', 30);
    foreach (['en', 'uk'] as $code) check(!array_filter($abP['bausteine'], static fn(array $b): bool => ($abP['sprachen'][$code]['bausteine'][$b['id']]['ab'] ?? '') === ''), "Muster $m: Abschnitte auf $code");
}
// Abschnitte im Editor: Vorschlag nur bei passendem Muster, eigene Fragen bleiben, wo sie sind
$glRoh = Muster::roh()['privat'];
check(Gliederung::vorschlag($glRoh['bausteine'], '')[0] === ['grund', 'Anlass'] && Gliederung::vorschlag([['id' => 'grund', 'typ' => 'text']], '') === [], 'Vorschlag für den Editor nur bei passendem Muster');
$glQ = $glRoh['bausteine']; array_splice($glQ, 3, 0, [['id' => 'eigen', 'typ' => 'text', 'frage' => 'Haustiere?']]);   // hinter „strasse“
$glI = array_column((array)Gliederung::anwenden($glQ, 'privat'), 'id');
check($glI !== array_column($glQ, 'id') && array_search('eigen', $glI, true) === array_search('strasse', $glI, true) + 1, 'eigene Frage bleibt bei ihrer Nachbarin');
$glQ = $glRoh['bausteine']; $glQ[0]['wenn'] = ['id' => 'x1', 'op' => 'gefuellt']; array_unshift($glQ, ['id' => 'x1', 'typ' => 'text', 'frage' => 'Zuerst?']);
check(Gliederung::anwenden($glQ, 'privat')[0]['id'] === 'x1', 'eigene Frage am Anfang bleibt vorn');
$glQ = $glRoh['bausteine']; $glQ[array_search('grund', array_column($glQ, 'id'), true)] += ['wenn' => ['id' => 'rauch', 'wert' => 0]];
check(Gliederung::anwenden($glQ, 'privat') === null, 'nie eine Folgefrage vor ihrer Frage');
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

// ---- Fachbausteine: Rauchen, Größe und Gewicht --------------------------------------------------------------------------------
$fachRoh = ['bausteine' => [
    ['id' => 'r', 'typ' => 'rauchen', 'frage' => 'Rauchen Sie?', 'pflicht' => true, 'eintrag' => ['art' => 'freitext', 'titel' => 'nic']],
    ['id' => 'h', 'typ' => 'janein', 'frage' => 'Möchten Sie aufhören?', 'wenn' => ['id' => 'r', 'wert' => 'ja']],
    ['id' => 'k', 'typ' => 'koerper', 'frage' => 'Wie groß und wie schwer sind Sie?', 'ohne_stufe' => true],
], 'sprachen' => ['en' => ['titel' => 'Test', 'einleitung' => '', 'bausteine' => ['r' => ['frage' => 'Do you smoke?', 'optionen' => ['x']]]]]];
$fach = Boegen::pruefen($fachRoh);
check($fach['bausteine'][1]['wenn'] === ['id' => 'r', 'wert' => 'ja'] && !isset($fach['bausteine'][2]['ohne_stufe']) && $fach['sprachen']['en']['bausteine']['r'] === ['frage' => 'Do you smoke?'], 'Fachbausteine: Vorlage geprüft');
check(Boegen::pruefen($fach) === $fach, 'Export und Import ändern nichts');
foreach (['vielleicht', 2, ''] as $falsch) {
    try { Boegen::pruefen(['bausteine' => [$fachRoh['bausteine'][0], ['wenn' => ['id' => 'r', 'wert' => $falsch]] + $fachRoh['bausteine'][1]]]); check(false, 'Bedingung auf unbekannten Raucherstatus'); } catch (InvalidArgumentException) {}
}
try { Boegen::pruefen(['bausteine' => [['id' => 'k', 'typ' => 'koerper', 'frage' => 'x'], ['id' => 'j', 'typ' => 'janein', 'frage' => 'y', 'wenn' => ['id' => 'k', 'wert' => '1']]]]); check(false, 'Bedingung auf Größe und Gewicht'); } catch (InvalidArgumentException) {}
$fa = Boegen::antwortenPruefen($fach, ['r' => ['status' => 'ja', 'zig' => 20, 'jahre' => '15', 'seit' => 3, 'fremd' => 'x'], 'h' => 'ja', 'k' => ['groesse' => 178, 'gewicht' => '82,0']]);
check($fa === ['r' => ['status' => 'ja', 'zig' => 20, 'jahre' => 15], 'h' => 'ja', 'k' => ['groesse' => 178, 'gewicht' => 82]], 'Antworten vereinheitlicht: ' . json_encode($fa));
check(array_keys(Boegen::antwortenPruefen($fach, ['r' => ['status' => 'nie', 'zig' => 9], 'h' => 'ja'])) === ['r'], 'Folgefrage nur bei „ja“, Zahlen und Größe freiwillig');
$akteF = Boegen::akteEintraege($fach, ['antworten' => $fa]);
check($akteF === [['art' => 'freitext', 'titel' => 'nic', 'text' => 'Raucher: ja, 20 Zigaretten/Tag seit 15 Jahren, 15 Packungsjahre']]
    && str_contains(Boegen::akteText($fach, ['antworten' => $fa], 'T'), "\n178 cm, 82 kg, BMI 25,9 (Übergewicht)"), 'ein Eintrag für Rauchen, Größe und Gewicht im gemeinsamen: ' . json_encode($akteF, JSON_UNESCAPED_UNICODE));
$ft = static fn(int $i, array $w): string => Boegen::antwortText($fach['bausteine'][$i], $w);
check($ft(0, ['status' => 'frueher', 'zig' => 15, 'jahre' => 10, 'seit' => 8]) === 'früher, 15 Zigaretten/Tag 10 Jahre lang, 7,5 Packungsjahre, aufgehört vor 8 Jahren'
    && $ft(0, ['status' => 'frueher', 'zig' => 1, 'jahre' => 1, 'seit' => 0]) === 'früher, 1 Zigarette/Tag 1 Jahr lang, 0,1 Packungsjahre, aufgehört vor weniger als 1 Jahr'
    && $ft(0, ['status' => 'ja']) === 'ja' && $ft(0, ['status' => 'nie']) === 'nein, nie' && $ft(0, ['status' => 'ja', 'zig' => 5]) === 'ja, 5 Zigaretten/Tag', 'Rauchen als Text');
foreach ([[50, 'Untergewicht'], [70, ''], [90, 'Übergewicht'], [110, 'Adipositas']] as [$kg, $st]) check(str_ends_with($ft(2, ['groesse' => 180, 'gewicht' => $kg]), $st === '' ? '21,6' : '(' . $st . ')'), "BMI-Einstufung bei $kg kg");
check($ft(2, ['groesse' => 178]) === '178 cm' && Boegen::antwortText($fach['bausteine'][2], null) === '–', 'nur eine Angabe: kein BMI');
$kind = Boegen::fuerPatient($fach, 'w', 12);
check(Boegen::antwortText($kind['bausteine'][2], ['groesse' => 150, 'gewicht' => 60]) === '150 cm, 60 kg, BMI 26,7' && !isset(Boegen::fuerPatient($fach, 'w', 18)['bausteine'][2]['ohne_stufe'])
    && !str_contains(json_encode(Boegen::fuerBriefkasten($kind)), 'ohne_stufe') && !str_contains(json_encode(Boegen::fuerBriefkasten($fach)), 'nic'), 'unter 18 Jahren ohne Einstufung, der Briefkasten erfährt es nicht');
foreach ([['r' => 'ja'], ['r' => ['status' => 'x']], ['r' => ['zig' => 5]], ['r' => ['status' => 'ja', 'zig' => 201]], ['r' => ['status' => 'ja', 'zig' => -1]], ['r' => ['status' => 'ja', 'zig' => [1]]], ['r' => []],
    ['r' => ['status' => 'nie'], 'k' => ['groesse' => 49]], ['r' => ['status' => 'nie'], 'k' => ['gewicht' => 351]], ['r' => ['status' => 'nie'], 'k' => ['gewicht' => '82,55']], ['r' => ['status' => 'nie'], 'k' => 'groß']] as $falsch) {
    try { Boegen::antwortenPruefen($fach, $falsch); check(false, 'ungültige Angabe angenommen: ' . json_encode($falsch)); } catch (InvalidArgumentException) {}
}
$fu = [];
$fn = Boegen::antwortenPruefen($fach, ['r' => ['status' => 'nie'], 'k' => ['groesse' => 17, 'gewicht' => 82]], $fu);
check(!isset($fn['k']) && $fu === ['k' => '17 / 82'], 'Tippfehler: nicht übernommen, steht zum Prüfen da');
$fp = Boegen::pruefen(['bausteine' => [['id' => 'k', 'typ' => 'koerper', 'frage' => 'x', 'pflicht' => true]]]);
try { Boegen::antwortenPruefen($fp, ['k' => ['groesse' => 170]]); check(false, 'Pflicht: beide Angaben'); } catch (InvalidArgumentException) {}
check(Boegen::messwerte($fach, $fa) === ['groesse' => 178.0, 'gewicht' => 82.0] && Fachbaustein::angaben($fach, $fa) === ['raucher' => 1.0]
    && Fachbaustein::angaben($fach, ['r' => ['status' => 'frueher']]) === ['raucher' => 0.0] && Fachbaustein::angaben($fach, []) === [], 'Messwerte und Raucherstatus');
$fs = \PraxisherzFragebogen\Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $fach], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $kind]]);
$zweit = array_search('r', $fs['teile'][1]['ids'], true);
$fsA = Boegen::antwortenPruefen($fs['bogen'], ['r' => ['status' => 'nie'], $zweit => ['status' => 'ja', 'zig' => 10]]);
$fsT = \PraxisherzFragebogen\Sammelbogen::aufteilen($fs['teile'], ['antworten' => $fsA]);
check($zweit !== 'r' && $fsT[0]['inhalt']['antworten'] === ['r' => ['status' => 'nie']] && $fsT[1]['inhalt']['antworten'] === ['r' => ['status' => 'ja', 'zig' => 10]]
    && ($fsT[1]['bogen']['bausteine'][2]['ohne_stufe'] ?? false) === true, 'mehrere Bögen in einem Link');
$fPdf = Pdf::fragebogen(['bogen' => $fach, 'titel' => 'T', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'ausgefuellt' => time(), 'geb_ok' => 1, 'freigegeben_von' => '', 'punkte' => null], ['antworten' => $fa], 'Praxis');
check(str_contains($pdfText($fPdf), '15 Packungsjahre') && str_contains($pdfText($fPdf), 'BMI 25,9'), 'Angaben im PDF');
// Patientenseite: gleiche Bedingungen, Grenzen und Antworten; nichts Gerechnetes, feste Texte in allen Sprachen
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]); const [r, h, k] = b.bausteine; const o = {};'
    . 'o.folge = [{}, {r: {status: "ja"}}, {r: {status: "nie"}}].map(a => f.folge(b, a).map(x => x.id).join(","));'
    . 'o.fehler = [[r, undefined], [r, {status: "ja"}], [r, {status: "ja", zig: "201"}], [r, {status: "ja", zig: "viel"}], [r, {status: "nie", zig: "viel"}], [k, {}], [k, {groesse: "1,78"}], [k, {groesse: "17"}], [k, {gewicht: "82,5"}], [{...k, pflicht: true}, {groesse: "178"}]].map(x => f.pruefen(x[0], x[1]));'
    . 'o.senden = f.auswahl(b, {r: {status: "ja", zig: "20", jahre: "15", seit: "3"}, k: {groesse: "1,78", gewicht: "82,5"}});'
    . 'o.leer = f.auswahl(b, {r: {status: "nie"}, k: {}});'
    . 'o.text = [f.antwortText(r, {status: "ja", zig: "20", jahre: "15"}, b), f.antwortText(k, {groesse: "1,78", gewicht: "82.5"}, b)];'
    . 'o.grenzen = f.GRENZEN; const de = Object.keys(f.WOERTER.de).sort().join(); o.sprachen = Object.keys(f.WOERTER).filter(c => Object.keys(f.WOERTER[c]).sort().join() === de);'
    . 'f.sprachSetzen("fr"); o.fr = [f.txt(b, k, "frage"), f.antwortText(r, {status: "frueher", seit: "8"}, b)]; f.sprachSetzen("en"); o.en = f.txt(b, r, "frage");'
    . 'process.stdout.write(JSON.stringify(o));';
$knoten = static fn(string $js, string $datei, mixed $d): mixed => json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg($datei) . ' ' . escapeshellarg((string)json_encode($d))), true);
$fj = $knoten($js, $repo . '/briefkasten/public/formular.js', Boegen::fuerBriefkasten($fach));
check($fj['folge'] === ['r,k', 'r,h,k', 'r,k'] && array_map(static fn($x) => $x !== '', $fj['fehler']) === [true, false, true, true, false, false, false, true, false, true], 'Pflicht, Grenzen und Bedingung im Browser: ' . json_encode($fj, JSON_UNESCAPED_UNICODE));
check($fj['senden'] === ['r' => ['status' => 'ja', 'zig' => 20, 'jahre' => 15], 'k' => ['groesse' => 178, 'gewicht' => 82.5]] && $fj['leer'] === ['r' => ['status' => 'nie']]
    && Boegen::antwortenPruefen($fach, $fj['senden']) === $fj['senden'], 'was der Browser schickt, nimmt der Server an');
check($fj['text'] === ['Ja · Zigaretten pro Tag: 20 · Jahre geraucht: 15', '178 cm, 82,5 kg'] && $fj['grenzen'] === Fachbaustein::GRENZEN && count($fj['sprachen']) === 11, 'Übersicht ohne Packungsjahre und BMI, gleiche Grenzen, elf Sprachen');
check($fj['fr'] === ['Quels sont votre taille et votre poids ?', 'Autrefois · Années depuis l’arrêt: 8'] && $fj['en'] === 'Do you smoke?', 'feste Frage ohne Sprachfassung übersetzt');
// ---- Auf Bild zeichnen --------------------------------------------------------------------------------------------------------------
$png = static function (int $b, int $h, bool $jpeg = false): string {
    $i = imagecreatetruecolor($b, $h);
    imagefill($i, 0, 0, (int)imagecolorallocate($i, 200, 220, 210));
    imageline($i, 0, 0, $b, $h, (int)imagecolorallocate($i, 20, 20, 20));
    ob_start();
    $jpeg ? imagejpeg($i) : imagepng($i);
    return (string)ob_get_clean();
};
$wirft = static function (callable $f): string { try { $f(); return ''; } catch (InvalidArgumentException $x) { return $x->getMessage(); } };
$eigen = Zeichenbild::verkleinern($png(2400, 1600));
$gross = getimagesizefromstring((string)base64_decode(substr($eigen, 23)));
check(str_starts_with($eigen, 'data:image/jpeg;base64,') && $gross[0] === 900 && $gross[1] === 600 && strlen($eigen) <= Zeichenbild::BILD_MAX * 4 / 3 + 30, 'eigenes Bild verkleinert und als JPEG');
$mitExif = $png(400, 300, true);
$mitExif = substr($mitExif, 0, 2) . "\xFF\xE1" . pack('n', 2 + 24) . "Exif\0\0Musterort-Beispiel" . substr($mitExif, 2);
check(str_contains($mitExif, 'Musterort') && !str_contains((string)base64_decode(substr(Zeichenbild::verkleinern($mitExif), 23)), 'Musterort'), 'Zusatzangaben der Kamera fallen weg');
foreach (['', 'kein Bild', '<svg xmlns="http://www.w3.org/2000/svg"/>', substr($png(300, 300), 0, 60), $png(20, 20), $png(60, 400), str_repeat('x', Zeichenbild::HOCHLADEN_MAX + 1)] as $i => $x) check($wirft(static fn() => Zeichenbild::verkleinern($x)) !== '', "ungültiges Bild $i abgelehnt");
$zBogen = ['titel' => 'Zeichnen', 'bausteine' => [
    ['id' => 'z', 'typ' => 'zeichnung', 'frage' => 'Wo tut es weh?', 'kurz' => 'Schmerzbild', 'akte' => true, 'bild' => 'kopf', 'farben' => ['pochend', ' drückend ', '']],
    ['id' => 'mehr', 'typ' => 'text', 'frage' => 'Seit wann?', 'wenn' => ['id' => 'z', 'op' => 'gefuellt']],
    ['id' => 'e', 'typ' => 'zeichnung', 'frage' => 'Wo juckt es?', 'pflicht' => true, 'bild' => 'eigen', 'eigen' => $eigen]],
    'sprachen' => ['en' => ['titel' => 'Drawing', 'bausteine' => ['z' => ['frage' => 'Where does it hurt?', 'optionen' => ['throbbing', 'pressing']]]]]];
$z = Boegen::pruefen($zBogen);
check($z['bausteine'][0]['farben'] === ['pochend', 'drückend'] && $z['bausteine'][2]['eigen'] === $eigen && $z['sprachen']['en']['bausteine']['z']['optionen'] === ['throbbing', 'pressing']
    && Boegen::pruefen($z)['bausteine'] === $z['bausteine'], 'Baustein geprüft, Farben in der Sprachfassung');
foreach ([['bild' => 'mond'], ['farben' => ['a', 'b', 'c', 'd', 'e']], ['bild' => 'eigen'], ['bild' => 'eigen', 'eigen' => 'data:image/svg+xml;base64,AAAA'], ['bild' => 'eigen', 'eigen' => 'https://example.org/x.jpg'],
    ['bild' => 'eigen', 'eigen' => 'data:image/jpeg;base64,' . base64_encode('kein Bild')]] as $i => $x) {
    check($wirft(static fn() => Boegen::pruefen(['bausteine' => [$x + $zBogen['bausteine'][0]]] + $zBogen)) !== '', "ungültiger Baustein $i");
}
$eigenRoh = (string)base64_decode(substr($eigen, 23));
foreach ([800, intdiv(strlen($eigenRoh), 2), strlen($eigenRoh) - 2] as $n) check(str_contains($wirft(static fn() => Boegen::pruefen(['bausteine' => [['eigen' => 'data:image/jpeg;base64,' . base64_encode(substr($eigenRoh, 0, $n))] + $zBogen['bausteine'][2]]])), 'beschädigt'), "abgeschnittenes Bild ($n Bytes) abgelehnt");
// Farben ändern: die Übersetzung bleibt bei ihrer Bezeichnung, nie bei der Stelle
$fsRoh = ['bausteine' => [['farben' => ['pochend', 'drückend', 'stechend']] + $zBogen['bausteine'][0]], 'sprachen' => ['en' => ['bausteine' => ['z' => ['frage' => 'Where?', 'optionen' => ['throbbing', 'pressing', 'stabbing']]]]]];
$fsId = Boegen::speichern(0, 'Farben', '', true, $fsRoh, 'anna');
foreach ([[['', 'drückend', 'stechend'], ['pressing', 'stabbing']], [['stechend', 'brennend', 'drückend'], ['stabbing', '', 'pressing']], [['drückend', 'stechend', 'dumpf', 'pochend'], ['pressing', 'stabbing', '', 'throbbing']], [['neu'], null]] as [$neu, $soll]) {
    Boegen::speichern($fsId, 'Farben', '', true, $fsRoh, 'anna');
    Boegen::speichern($fsId, 'Farben', '', true, ['bausteine' => [['farben' => $neu] + $fsRoh['bausteine'][0]], 'sprachen' => Boegen::eins($fsId)['daten']['sprachen']], 'anna');
    $fsN = Boegen::eins($fsId)['daten']['sprachen']['en']['bausteine']['z'];
    check(($fsN['optionen'] ?? null) === $soll && $fsN['frage'] === 'Where?', 'Farben umgestellt: ' . json_encode([$neu, $fsN]));
}
Boegen::loeschen($fsId);
$voll = 'data:image/jpeg;base64,' . base64_encode((string)base64_decode(substr($eigen, 23)) . str_repeat("\0", 50000 - (int)(strlen($eigen) * 3 / 4)));
check(str_contains($wirft(static fn() => Boegen::speichern(0, 'Zu viel', '', true, ['bausteine' => array_map(static fn($i) => ['id' => "e$i", 'eigen' => $voll] + $zBogen['bausteine'][2], range(1, 3))], 'anna')), 'Zu viele eigene Bilder'), 'alle Bilder eines Bogens zusammen begrenzt');
$zBk = Boegen::fuerBriefkasten($z);
check(!isset($zBk['bausteine'][0]['bild'], $zBk['bausteine'][2]['eigen']) && $zBk['bausteine'][2]['vorlage']['bild'] === $eigen && $zBk['bausteine'][2]['vorlage']['h'] === 240 && count($zBk['bausteine'][0]['vorlage']['t']) >= 8, 'Vorlage geht mit dem Bogen, keine Angaben doppelt');
foreach (array_diff(array_keys(Zeichenbild::BILDER_NAMEN), ['eigen']) as $n) {
    $v = Zeichenbild::vorlage(['bild' => $n]);
    foreach (array_merge($v['f'], $v['l']) as $d) check(preg_match('/^(M[0-9. ]+([LC][0-9. ]+)*Z?)+$/', $d) === 1, "Vorlage $n: $d");
    check($v['t'] !== [] && array_diff(array_column($v['t'], 2), array_keys(Zeichenbild::WORTE)) === [], "Beschriftungen $n");
}
// Antwort: nur Zahlen in festen Grenzen
$zg = Zeichenbild::GRENZEN;
$zw = ['z' => ['striche' => [[0, 300, 150, 340, 180], [1, 700, 280]]], 'mehr' => 'gestern', 'e' => ['striche' => [[0, 1, 2, 3, 4]]]];
check(Boegen::antwortenPruefen($z, $zw) === $zw, 'Zeichnung angenommen');
check(!isset(Boegen::antwortenPruefen($z, ['z' => ['striche' => []], 'mehr' => 'x', 'e' => $zw['e']])['mehr']), 'leere Zeichnung zählt als nicht beantwortet, Bedingung greift');
$b0 = $z['bausteine'][0];
$zug = static fn(int $n): array => array_merge([0], array_fill(0, 2 * $n, 5));
foreach ([null, 'x', [], ['striche' => 'x'], ['striche' => ['a' => [0, 1, 1]]], ['striche' => [[0, 1]]], ['striche' => [[0, 1, 2, 3]]], ['striche' => [[2, 1, 1]]], ['striche' => [[-1, 1, 1]]], ['striche' => [[0, 1001, 1]]], ['striche' => [[0, -1, 1]]],
    ['striche' => [[0, 1.5, 1]]], ['striche' => [[0, '1', 1]]], ['striche' => [[0, [1], 1]]], ['striche' => [$zug($zg['punkte'] + 1)]], ['striche' => array_fill(0, $zg['striche'] + 1, [0, 1, 1])],
    ['striche' => array_fill(0, intdiv($zg['gesamt'], $zg['punkte']) + 1, $zug($zg['punkte']))]] as $i => $x) check(Zeichenbild::antwort($b0, $x) === null, "ungültige Zeichnung $i");
check(Zeichenbild::antwort($b0, ['striche' => array_fill(0, intdiv($zg['gesamt'], $zg['punkte']), $zug($zg['punkte']))]) !== null, 'volle Zeichnung passt');
check(str_contains(Boegen::akteText($z, ['antworten' => $zw], 'T'), 'Schmerzbild: siehe Dokument (pochend, drückend)') && !str_contains(Boegen::akteText($z, ['antworten' => $zw], 'T'), '300'), 'Akteneintrag ohne Zahlen');
// Mehrere Bögen in einem Link, Patientenseite, PDF
$zs = \PraxisherzFragebogen\Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $z], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $z]]);
$zNr = array_values(array_filter($zs['bogen']['bausteine'], static fn($b) => $b['typ'] === 'zeichnung'));
$zT = \PraxisherzFragebogen\Sammelbogen::aufteilen($zs['teile'], ['antworten' => ['z' => $zw['z'], $zNr[2]['id'] => $zw['z']]]);
check(count($zNr) === 4 && $zT[1]['inhalt']['antworten'] === ['z' => $zw['z']], 'Zeichnung in zwei Bögen eines Links');
$js = 'const f = require(process.argv[1]); const [r, h, k] = JSON.parse(process.argv[2]).bausteine; process.stdout.write(JSON.stringify([["1,78", "82,45"], ["178 cm", "82 kg"], ["1.785", "82,44 kg"], ["1,78 m", "82.5kg"], ["178", "82 lb"], ["5 kg", "82"]].map(x => { const w = {groesse: x[0], gewicht: x[1]};'
    . ' return f.pruefen(k, w) === "" ? f.auswahl({bausteine: [k]}, {k: w}).k : null; })));';
$ein = $knoten($js, $repo . '/briefkasten/public/formular.js', Boegen::fuerBriefkasten($fach));
check($ein == [['groesse' => 178, 'gewicht' => 82.5], ['groesse' => 178, 'gewicht' => 82], ['groesse' => 178.5, 'gewicht' => 82.4], ['groesse' => 178, 'gewicht' => 82.5], null, null], 'Nachkommastellen und Einheiten: ' . json_encode($ein));
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]); process.stdout.write(JSON.stringify([{}, {r: {status: "nie"}}, {r: {status: "ja"}, k: {groesse: "17"}}, {r: {status: "ja"}, h: "ja", k: {groesse: "170"}}].map(a => f.ersterFehler(b, a))));';
$offenF = $knoten($js, $repo . '/briefkasten/public/formular.js', Boegen::fuerBriefkasten($fach));
check(array_map(static fn($x) => $x['pos'] ?? null, $offenF) === [0, null, 2, null] && $offenF[0]['text'] === 'Bitte beantworten Sie diese Frage.', 'letzte Prüfung vor dem Absenden: ' . json_encode($offenF));
foreach (array_filter($ein) as $w) check(Boegen::antwortenPruefen($fach, ['r' => ['status' => 'nie'], 'k' => $w])['k'] == $w, 'gerundete Angaben nimmt der Server an');
$js = 'const f = require(process.argv[1]); const b = JSON.parse(process.argv[2]); const [z, m, e] = b.bausteine; const w = {striche: [[0, 300, 150], [1, 700, 280, 710, 290]]}; const o = {zeichnen: f.ZEICHNEN};'
    . 'o.folge = [{}, {z: {striche: []}}, {z: w}].map(a => f.folge(b, a).map(x => x.id).join(","));'
    . 'o.fehler = [[z, undefined], [e, undefined], [e, {striche: []}], [e, w]].map(x => f.pruefen(x[0], x[1]) !== "");'
    . 'o.senden = f.auswahl(b, {z: w, mehr: "x", e: {striche: [[0, 1, 1]]}}); o.text = f.antwortText(z, w, b); f.sprachSetzen("en"); o.en = f.antwortText(z, w, b); f.sprachSetzen("de");'
    . 'const lang = []; for (let i = 0; i < 4000; i++) lang.push([Math.round(500 + 480 * Math.cos(i / 5)), Math.round(500 + 480 * Math.sin(i / 7))]);'
    . 'const kurz = f.ausduennen(lang, 400); o.duenn = [kurz.length <= 400 && kurz.length > 250, kurz[0].join() === lang[0].join(), f.ausduennen([[7, 8]], 100).length];'
    . 'o.worte = Object.keys(f.WOERTER).every(c => { f.sprachSetzen(c); return ' . json_encode(array_keys(Zeichenbild::WORTE)) . '.every(k => f.t("f_z_" + k) && f.t("f_z_" + k) !== "f_z_" + k); }); f.sprachSetzen("de");'
    . 'o.de = ' . json_encode(array_keys(Zeichenbild::WORTE)) . '.map(k => f.t("f_z_" + k)); process.stdout.write(JSON.stringify(o));';
$zj = $knoten($js, $repo . '/briefkasten/public/formular.js', $zBk);
check($zj['zeichnen'] === ['farben' => Zeichenbild::FARBEN] + $zg && $zj['de'] === array_values(Zeichenbild::WORTE) && $zj['worte'], 'gleiche Farben, Grenzen und Beschriftungen: ' . json_encode($zj, JSON_UNESCAPED_UNICODE));
check($zj['folge'] === ['z,e', 'z,e', 'z,mehr,e'] && $zj['fehler'] === [false, true, true, false] && $zj['duenn'] === [true, true, 1], 'Bedingung, Pflicht und Ausdünnen im Browser: ' . json_encode([$zj['folge'], $zj['fehler'], $zj['duenn']]));
check(Boegen::antwortenPruefen($z, $zj['senden']) === $zj['senden'] && $zj['text'] === 'eingezeichnet: pochend, drückend' && $zj['en'] === 'drawn in: throbbing, pressing', 'was der Browser schickt, nimmt der Server an');
$zPdf = Pdf::fragebogen(['bogen' => $z, 'titel' => 'T', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'ausgefuellt' => time(), 'geb_ok' => 1, 'freigegeben_von' => '', 'punkte' => null], ['antworten' => $zw], 'Praxis');
check(str_contains($pdfText($zPdf), 'pochend') && str_contains($pdfText($zPdf), 'rechte Seite') && str_contains($zPdf, '/DCTDecode') && str_contains($zPdf, '/ExtGState'), 'Zeichnung im PDF');
// Frühere Zeichnungen: nur derselbe Patient und derselbe Bogen
Speicher::setzen('bk_version', '0.1.0-beta.18');
$zId = Boegen::speichern(0, 'Zeichnen', '', true, $z, 'anna');
$zNeu = static function (string $name, string $geb, string $pid, int $tage, int $ok = 1) use ($k, $zId, $zw): string {
    $e = Einladungen::anlegen($k, $zId, ['name' => $name, 'geburtsdatum' => $geb, 'pid' => $pid], false, 'anna');
    Speicher::pdo()->prepare("UPDATE einladungen SET status = 'ausgefuellt', ausgefuellt = ?, geb_ok = ?, antworten = ? WHERE id = ?")->execute([time() - $tage * 86400, $ok, $k->verschluesseln((string)json_encode(['antworten' => $zw, 'geburtsdatum' => $geb]), 'antworten'), $e['id']]);
    return $e['id'];
};
$zAlle = [$zNeu('Max Mustermann', '1970-04-01', '', 30), $zNeu('max  mustermann', '1970-04-01', 'zeichen-1', 20), $zNeu('Moritz Mustermann', '1970-04-01', '', 15), $zNeu('Max Mustermann', '1970-04-01', 'zeichen-2', 12),
    $zNeu('Max Mustermann', '1970-04-01', '', 10, 0), $zNeu('Max Mustermann', '1970-04-01', 'zeichen-1', 1)];
$zF = Zeichenbild::fruehere($k, Einladungen::eins($zAlle[5]), $b0);
check(array_map(static fn($f) => (int)round((time() - $f['zeit']) / 86400), $zF) === [20, 30], 'frühere Zeichnungen: ' . count($zF));
$zz = Zeichenbild::zeile($k, Einladungen::eins($zAlle[5]), $b0, $zw['z']);
check(substr_count($zz, '<details>') === 2 && substr_count($zz, 'class="fb-zbild"') === 3 && !str_contains($zz, 'style='), 'Ansicht mit früheren Zeichnungen');
Speicher::pdo()->prepare("UPDATE einladungen SET antworten = 'unlesbar' WHERE id = ?")->execute([$zAlle[1]]);
check(count(Zeichenbild::fruehere($k, Einladungen::eins($zAlle[5]), $b0)) === 1 && str_contains(Zeichenbild::zeile($k, Einladungen::eins($zAlle[5]), $b0, $zw['z']), 'fb-zbild'), 'ein nicht lesbarer früherer Bogen sperrt den neuen nicht');
foreach ($zAlle as $x) Einladungen::loeschen($x);
Boegen::loeschen($zId);
$km = array_column(Boegen::pruefen(Muster::dateien()['kopfschmerz'])['bausteine'], null, 'id');
check($km['zeichnen']['typ'] === 'zeichnung' && $km['zeichnen']['bild'] === 'kopf' && !$km['zeichnen']['pflicht'], 'Muster Kopfschmerz mit Schmerzbild');
// Einheiten: Einzahl bei 1, die Mehrzahl bleibt wie eingetragen („Raucher seit: 15 Jahren“)
foreach ([['1', 'Tage', '1 Tag'], ['2', 'Tage', '2 Tage'], ['1', 'Tagen', '1 Tag'], ['15', 'Jahren', '15 Jahren'], ['1', 'Stunden/Woche', '1 Stunde/Woche'], ['1', 'Punkte', '1 Punkt'], ['0', 'Punkte', '0 Punkte'], ['1,5', 'Punkte', '1,5 Punkte'], ['1', 'cm', '1 cm'], ['3', '', '3']] as [$z, $e, $soll]) {
    check(Boegen::mitEinheit($z, $e) === $soll, "$z $e: " . Boegen::mitEinheit($z, $e));
}
check(array_values(array_unique(array_filter(array_column($km, 'einheit'), static fn($e): bool => str_starts_with((string)$e, 'Tag')))) === ['Tage'], 'Muster Kopfschmerz: Einheit „Tage“');
Speicher::setzen('bk_version', '');
// Editor: frühere Gruppen erkennen und zusammenfassen
$alt = Boegen::pruefen(Muster::dateien()['kopfschmerz'] ?? []);
check(array_column($alt['bausteine'], null, 'id')['staerke']['min'] === 1, 'Kopfschmerz: Skala 1–10');
$js = 'const f = require(process.argv[1]); const l = JSON.parse(process.argv[2]); const vor = JSON.stringify(l); const e = f.zusammenfassen(l); if (JSON.stringify(l) !== vor) throw new Error("Liste geändert"); process.stdout.write(JSON.stringify(e));';
$fasse = static fn(array $l): ?array => $knoten($js, $repo . '/modules/fragebogen/public/assets/bausteine.js', $l);
$zahlF = static fn(string $id, string $frage, mixed $wert): array => ['id' => $id, 'typ' => 'zahl', 'frage' => $frage, 'wenn' => ['id' => 'rauch', 'wert' => $wert]];
$gruppe = [['id' => 'vor', 'typ' => 'text', 'frage' => 'Beruf'],
    ['id' => 'rauch', 'typ' => 'auswahl', 'frage' => 'Rauchen Sie?', 'pflicht' => true, 'kurz' => 'Raucher', 'eintrag' => ['art' => 'freitext', 'titel' => 'nic'], 'optionen' => [['text' => 'Nein, nie', 'punkte' => 0], ['text' => 'Früher', 'punkte' => 0], ['text' => 'Ja', 'punkte' => 0]]],
    $zahlF('zig', 'Wie viele Zigaretten rauchen Sie pro Tag?', 2), $zahlF('jahre', 'Seit wie vielen Jahren rauchen Sie?', 2), ['id' => 'py', 'typ' => 'ergebnis', 'frage' => 'Packungsjahre', 'rechnung' => 'packyears', 'zig' => 'zig', 'jahre' => 'jahre'],
    $zahlF('exzig', 'Wie viele Zigaretten pro Tag haben Sie geraucht?', 1), $zahlF('exjahre', 'Wie viele Jahre haben Sie geraucht?', 1), ['id' => 'pyex', 'typ' => 'ergebnis', 'frage' => 'Packungsjahre', 'rechnung' => 'packyears', 'zig' => 'exzig', 'jahre' => 'exjahre'],
    ['id' => 'stopp', 'typ' => 'janein', 'frage' => 'Möchten Sie aufhören?', 'wenn' => ['id' => 'rauch', 'wert' => 2]],
    ['id' => 'groesse', 'typ' => 'zahl', 'frage' => 'Wie groß sind Sie?', 'pflicht' => true], ['id' => 'gewicht', 'typ' => 'zahl', 'frage' => 'Wie viel wiegen Sie?'],
    ['id' => 'bmi', 'typ' => 'ergebnis', 'frage' => 'BMI', 'rechnung' => 'bmi', 'groesse' => 'groesse', 'gewicht' => 'gewicht']];
$z = $fasse($gruppe);
$zb = Boegen::pruefen(['bausteine' => $z['bausteine'] ?? []])['bausteine'];
check($z['was'] === ['Rauchen', 'Größe und Gewicht'] && array_column($zb, 'typ', 'id') === ['vor' => 'text', 'rauch' => 'rauchen', 'stopp' => 'janein', 'koerper' => 'koerper'] && $zb[2]['wenn'] === ['id' => 'rauch', 'wert' => 'ja']
    && $zb[1]['pflicht'] && $zb[1]['eintrag'] === ['art' => 'freitext', 'titel' => 'nic'] && !$zb[3]['pflicht'], 'zusammengefasst: ' . json_encode($z, JSON_UNESCAPED_UNICODE));
check($fasse($z['bausteine']) === null, 'danach nichts mehr zu tun');
check($fasse(array_merge(array_slice($gruppe, 0, 8), [['id' => 'x', 'typ' => 'text', 'frage' => 'x', 'wenn' => ['id' => 'zig', 'op' => 'gefuellt']]])) === null, 'eine andere Frage braucht die alte: kein Vorschlag');
// Nur eindeutig Zugehöriges verschwindet; was der Baustein nicht kennt, wird genannt oder verhindert das Angebot
$mitF = static fn(array ...$f): array => array_merge(array_slice($gruppe, 0, 8), $f);
$rest = static fn(?array $x): array => array_column($x['bausteine'] ?? [], 'id');
$fremd = $fasse($mitF($zahlF('ezig', 'Seit wie vielen Jahren benutzen Sie E-Zigaretten?', 2), $zahlF('rlunge', 'In welchem Jahr war Ihr letztes Lungenröntgen?', 2), $zahlF('eex', 'Vor wie vielen Jahren haben Sie mit E-Zigaretten aufgehört?', 1), $zahlF('auf', 'Vor wie vielen Jahren haben Sie aufgehört?', 1)));
check($rest($fremd) === ['vor', 'rauch', 'ezig', 'rlunge', 'eex'] && $fremd['bausteine'][2]['wenn'] === ['id' => 'rauch', 'wert' => 'ja'] && $fremd['bausteine'][4]['wenn']['wert'] === 'frueher', 'fremde Zahlfragen bleiben: ' . json_encode($fremd));
$aendern = static function (array $l, string $id, array $neu): array { foreach ($l as $i => $b) if ($b['id'] === $id) $l[$i] = $neu + $b; return $l; };
$nurK = array_slice($gruppe, 9);
foreach ([['py', ['stufen' => [['ab' => 10, 'text' => 'viel']]]], ['zig', ['eintrag' => ['art' => 'befund', 'titel' => 'Zig']]], ['zig', ['max' => 40]], ['jahre', ['akte' => false]]] as [$id, $neu]) {
    check($fasse($aendern($mitF(), $id, $neu)) === null, 'Rauchen: kein Angebot bei Verlust ' . json_encode($neu));
}
foreach ([['bmi', ['stufen' => [['ab' => 27, 'text' => 'Beratung anbieten']]]], ['gewicht', ['eintrag' => ['art' => 'befund', 'titel' => 'Gew']]], ['groesse', ['min' => 140]], ['gewicht', ['max' => 150]], ['groesse', ['akte' => false]]] as [$id, $neu]) {
    check($fasse($aendern($nurK, $id, $neu)) === null, 'Größe und Gewicht: kein Angebot bei Verlust ' . json_encode($neu));
}
$hf = $fasse($aendern($aendern($nurK, 'groesse', ['hilfe' => 'ohne Schuhe']), 'bmi', ['stufen' => [['ab' => 25, 'text' => 'Übergewicht']]]));
check($hf['bausteine'][0]['hilfe'] === 'Größe: ohne Schuhe' && count($hf['hinweise']) === 1 && str_contains($hf['hinweise'][0], 'Pflicht war nur die Größe'), 'Hinweistext übernommen, geänderte Pflicht genannt: ' . json_encode($hf, JSON_UNESCAPED_UNICODE));
check(count($fasse($aendern($mitF(), 'zig', ['pflicht' => true, 'hilfe' => 'ungefähr']))['hinweise']) === 2, 'Rauchen: entfallende Pflicht und Hinweise genannt');
// Wechsel der Art: Vorgaben der bisherigen Art bleiben nicht stehen, eigene Angaben schon
$js = 'const f = require(process.argv[1]); process.stdout.write(JSON.stringify(JSON.parse(process.argv[2]).map(([b, t]) => { f.vorgabenWeg(b, t); b.typ = t; return f.vorgeben(b); })));';
$raucher = ['id' => 'a', 'typ' => 'rauchen', 'frage' => 'Rauchen Sie?', 'kurz' => 'Raucher', 'eintrag' => ['art' => 'freitext', 'titel' => 'nic']];
$bildB = ['id' => 'a', 'typ' => 'zeichnung', 'frage' => 'Wo tut es weh?', 'kurz' => 'Schmerzbild', 'bild' => 'kopf', 'farben' => ['pochend', 'drückend', 'stechend']];
$wechsel = $knoten($js, $repo . '/modules/fragebogen/public/assets/bausteine.js', [[$raucher, 'koerper'], [$bildB, 'koerper'], [$raucher, 'janein'], [['kurz' => 'Tabak', 'frage' => 'Tabak?'] + $raucher, 'koerper'], [$raucher, 'rauchen']]);
check($wechsel[0] == ['id' => 'a', 'typ' => 'koerper', 'frage' => 'Wie groß und wie schwer sind Sie?'] && $wechsel[1] == $wechsel[0] && $wechsel[2] == ['id' => 'a', 'typ' => 'janein', 'frage' => 'Rauchen Sie?']
    && $wechsel[3] == ['id' => 'a', 'typ' => 'koerper', 'frage' => 'Tabak?', 'kurz' => 'Tabak'] && $wechsel[4] == $raucher, 'Wechsel der Art: ' . json_encode($wechsel, JSON_UNESCAPED_UNICODE));
$gel = $gruppe; $gel[1]['optionen'][] = ['text' => 'Ja, gelegentlich', 'punkte' => 0];
check(($fasse($gel)['was'] ?? null) === ['Größe und Gewicht'], 'Antwort ohne Entsprechung: Rauchen bleibt, wie es ist');
foreach (['aufnahmelang', 'privat'] as $m) if (in_array('packyears', array_column(Muster::dateien()[$m]['bausteine'], 'rechnung'), true)) check(Boegen::pruefen(['bausteine' => $fasse(Muster::dateien()[$m]['bausteine'])['bausteine'] ?? []]) !== [], "Muster $m lässt sich zusammenfassen");

// ---- Einstellungen und Hilfen ------------------------------------------------------------------------------------------------
$ohneWer = static fn(): array => array_diff_key(Einladungen::einstellungen(), ['kontakt_wer' => 1, 'kontakt_wann' => 1]);
check($ohneWer() === ['faktor' => 'geburtsdatum', 'link_tage' => 14, 'behalten_tage' => 30, 'abgelaufen_tage' => 30, 'ohne_tage' => 90, 'automatisch' => true, 'pruefung_sperre' => false, 'kontakt_telefon' => 'frage', 'kontakt_email' => 'frage'], 'Vorgaben');
/** Alle Teile der Einstellungen auf einmal; was fehlt, bekommt die Vorgabe (Häkchen: aus). */
$einst = static function (array $p): void {
    $p += ['faktor' => 'geburtsdatum', 'link_tage' => '14', 'kontakt_telefon' => 'frage', 'kontakt_email' => 'frage', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'ohne_tage' => '90'];
    foreach (['schutz', 'ablage', 'kontaktdaten', 'aufbewahrung'] as $teil) Einladungen::einstellungenSpeichern($teil, $p);
};
// Jeder Teil ändert nur seine eigenen Felder, auch die Häkchen der anderen bleiben
$einst(['faktor' => 'sms', 'link_tage' => '7', 'pruefung_sperre' => '1', 'automatisch' => '1', 'kontakt_telefon' => 'zusatz', 'kontakt_email' => 'nie', 'behalten_tage' => '40', 'abgelaufen_tage' => '50', 'ohne_tage' => '60']);
$eVoll = $ohneWer();
check($eVoll === ['faktor' => 'sms', 'link_tage' => 7, 'behalten_tage' => 40, 'abgelaufen_tage' => 50, 'ohne_tage' => 60, 'automatisch' => true, 'pruefung_sperre' => true, 'kontakt_telefon' => 'zusatz', 'kontakt_email' => 'nie'], 'alle Teile gespeichert');
foreach (['schutz' => [['faktor' => 'waehlen', 'link_tage' => '9'], ['faktor' => 'waehlen', 'link_tage' => 9, 'pruefung_sperre' => false]], 'ablage' => [[], ['automatisch' => false]],
    'kontaktdaten' => [['kontakt_telefon' => 'leer', 'kontakt_email' => 'frage', 'automatisch' => '', 'faktor' => 'geburtsdatum'], ['kontakt_telefon' => 'leer', 'kontakt_email' => 'frage']],
    'aufbewahrung' => [['behalten_tage' => '11', 'abgelaufen_tage' => '12', 'ohne_tage' => '13', 'link_tage' => '90'], ['behalten_tage' => 11, 'abgelaufen_tage' => 12, 'ohne_tage' => 13]]] as $teil => [$felder, $anders]) {
    Einladungen::einstellungenSpeichern($teil, $felder);
    check($ohneWer() == $anders + $eVoll, "Teil $teil ändert nur seine Felder");
    $einst(['faktor' => 'sms', 'link_tage' => '7', 'pruefung_sperre' => '1', 'automatisch' => '1', 'kontakt_telefon' => 'zusatz', 'kontakt_email' => 'nie', 'behalten_tage' => '40', 'abgelaufen_tage' => '50', 'ohne_tage' => '60']);
}
$einst(['automatisch' => '1']);
try { $einst(['faktor' => 'sms', 'link_tage' => '0', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']); check(false, '0 Tage angenommen'); } catch (InvalidArgumentException) {}
check(Einladungen::handy('0170 1234567') === '+491701234567' && Einladungen::handy('0049 170/1234567') === '+491701234567' && Einladungen::handy('12') === '', 'Handynummer');

// ---- Briefkasten starten -------------------------------------------------------------------------------------------------
$geheim = bin2hex(random_bytes(32));
file_put_contents("$dir/bk/daten/config.php", '<?php return ' . var_export(['geheim' => $geheim, 'ticket' => bin2hex(random_bytes(32)), 'salz' => bin2hex(random_bytes(16))], true) . ';');
$bkDatei = "$dir/bk/daten/briefkasten-" . substr(hash_hmac('sha256', 'datei', (require "$dir/bk/daten/config.php")['salz']), 0, 32) . '.sqlite';
[$server, $port] = webdienst($repo . '/briefkasten/public/index.php', "$dir/bk-server.log", $repo . '/briefkasten/public', ['BRIEFKASTEN_DATEN' => "$dir/bk/daten", 'BRIEFKASTEN_TEST' => '1', 'PATH' => '/usr/bin:/bin']);
$url = "http://127.0.0.1:$port";

/** Anfrage an den Briefkasten wie der Browser; $zeit = vorgestellte Uhrzeit (nur im Testbetrieb). */
function bk(string $url, string $pfad, ?array $daten = null, ?int $zeit = null, array $kopf = []): array {
    $c = curl_init($url . $pfad);
    $h = array_merge(['Content-Type: application/json'], $zeit ? ['X-Test-Zeit: ' . $zeit] : [], $kopf);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h] + ($daten !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($daten)] : []));
    $roh = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $j = json_decode($roh, true) ?? $roh;
    // Verschlüsselter Bogen: mit dem Schlüssel aus dem Link und dem Geburtsdatum öffnen wie formular.js
    if (is_array($j) && isset($j['paket']) && preg_match('#^/f/([A-Za-z0-9_-]{22})/oeffnen$#D', $pfad, $m)) {
        $offen = Umschlag::oeffnen($j['paket'], explode('#', Einladungen::link($GLOBALS['k'], Einladungen::eins($m[1])))[1], $m[1], Einladungen::eins($m[1])['geburtsdatum']);
        if ($j['bewertung'] !== true) unset($offen['bogen']['bewertung']);
        $j += $offen;
    }
    return [$code, $j];
}
/** Browser des Patienten: Rechenaufgabe lösen und Antworten mit formular.js verschlüsseln. */
function browser(string $repo, string $ticket, int $bits, array $daten, string $schluessel, string $id): array {
    $js = 'require(process.argv[1].replace("formular.js", "pq.js")); const f = require(process.argv[1]); (async () => { const zahl = await f.rechnen(process.argv[2], +process.argv[3]);'
        . ' const paket = await f.verschluesseln(JSON.parse(process.argv[4]), process.argv[5], process.argv[6], process.argv[6].startsWith("bewertung-") ? require(process.argv[1].replace("formular.js", "bewertung.js")).STUFEN : undefined); const abdruck = await f.abdruck(process.argv[5]);'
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
$bkDb = new PDO('sqlite:' . $bkDatei);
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
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'pruefung_sperre' => '1']);
check(Einladungen::einstellungen()['pruefung_sperre'] === true, 'Sperre eingeschaltet');
try { Einladungen::anlegen($k, $bogenFuerSperre, ['pid' => 'p-1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01'], false, 'anna'); check(false, 'Einladung trotz Sperre'); }
catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'gesperrt'), 'Sperre meldet den Grund'); }
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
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
// Der Alarm von eben bleibt, auch wenn die Dateien plötzlich nicht mehr vergleichbar oder nicht mehr abrufbar sind
$e = Pruefung::jetzt();
check($e['stufe'] === 'unbekannt' && Pruefung::veraendert() && Pruefung::hinweis()['stufe'] === 'err', 'unbekannte Version löscht keinen Alarm');
Pruefung::$holer = static fn(string $u): array => ['code' => 503, 'kopf' => [], 'text' => ''];
check(Pruefung::jetzt()['stufe'] === 'fehler' && Pruefung::veraendert(), 'Störung löscht keinen Alarm');
Pruefung::$holer = null;
Pruefung::$sollDatei = null;
check(Pruefung::jetzt()['stufe'] === 'ok' && !Pruefung::veraendert() && Pruefung::hinweis()['stufe'] === 'warn' && str_contains(Pruefung::hinweis()['titel'], 'war verändert') && count(Postfach::ueberblick()) === 1, 'wieder in Ordnung: gelber Hinweis bleibt');
Pruefung::bestaetigen();
check(Pruefung::alarm() === null && Pruefung::hinweis() === null, 'vom Admin bestätigt: Hinweis weg');
// Unbekannte Fassung ohne Alarm: erst gelb, nach einem Tag rot und mit Sperre; eine Störung dazwischen setzt die Frist nicht zurück
Pruefung::$sollDatei = "$dir/leer.json";
$t0 = time();
$e = Pruefung::jetzt($t0);
check($e['stufe'] === 'unbekannt' && !Pruefung::veraendert() && Pruefung::hinweis($t0 + 60)['stufe'] === 'warn' && !Pruefung::sperrt($t0 + 60), 'unbekannte Version: gelb');
Pruefung::$holer = static fn(string $u): ?array => null;
Pruefung::jetzt($t0 + 3600);
Pruefung::$holer = null;
Pruefung::jetzt($t0 + 7200);
check(Pruefung::hinweis($t0 + 86401)['stufe'] === 'err' && Pruefung::sperrt($t0 + 86401) && !Pruefung::veraendert(), 'nach einem Tag rot');
Pruefung::$sollDatei = null;
Pruefung::jetzt($t0 + 90000);
check(Pruefung::hinweis($t0 + 90000) === null && !Pruefung::sperrt($t0 + 90000), 'bekannte Version: alles gut');
Pruefung::$sollDatei = null;
// Nicht erreichbar
Pruefung::$holer = static fn(string $u): ?array => null;
$e = Pruefung::jetzt();
check($e['stufe'] === 'fehler' && !Pruefung::veraendert() && Pruefung::hinweis() === null, 'nicht erreichbar: kein Alarm wegen Veränderung');
check(Pruefung::hinweis(time() + Pruefung::FEHLER_FRIST + 5)['stufe'] === 'warn', 'klappt die Prüfung stundenlang nicht, meldet sie sich');
Pruefung::$holer = static fn(string $u): array => ['code' => 404, 'kopf' => [], 'text' => ''];
check(Pruefung::jetzt()['stufe'] === 'fehler', 'Antwort 404: Prüfung nicht möglich');
Pruefung::$holer = null;
check(Pruefung::jetzt()['stufe'] === 'ok' && !Pruefung::veraendert(), 'wieder unverändert: Alarm endet');
// Seiten Zeichen für Zeichen, dazu Kopfzeilen; Skript nicht abrufbar = Störung (5xx) oder Abweichung (404)
$genau = [
    'Weiterleitung per Kopfzeile' => fn($u, $a) => str_contains($u, '/f/') ? ['kopf' => $a['kopf'] + ['refresh' => '0; url=https://boese.example.org/']] + $a : $a,
    'zusätzlicher Text' => fn($u, $a) => str_contains($u, '/f/') ? ['text' => str_replace('<main ', '<p>Neue Bankverbindung</p><main ', $a['text'])] + $a : $a,
    'Link mit Zeilenumbruch' => fn($u, $a) => str_contains($u, '/t/') ? ['text' => str_replace('<main ', "<a\nhref='https://boese.example.org/'>x</a><main ", $a['text'])] + $a : $a,
    'gelockerte Regel' => fn($u, $a) => str_ends_with($u, '/b') ? ['kopf' => ['content-security-policy' => str_replace("frame-ancestors 'none'", 'frame-ancestors *', $a['kopf']['content-security-policy'])] + $a['kopf']] + $a : $a,
    'Regel nur für Skript-Elemente' => fn($u, $a) => str_contains($u, '/f/') ? ['kopf' => ['content-security-policy' => $a['kopf']['content-security-policy'] . '; script-src-elem *'] + $a['kopf']] + $a : $a,
    'Skript fehlt' => fn($u, $a) => str_contains($u, '/tablet.js') ? ['code' => 404] + $a : $a,
];
foreach ($genau as $name => $aendern) {
    Pruefung::$holer = $mit($aendern);
    check(Pruefung::jetzt()['stufe'] === 'abweichung', "Veränderung erkannt: $name");
}
Pruefung::$holer = $mit(fn($u, $a) => str_contains($u, '/tablet.js') ? ['code' => 503] + $a : (str_contains($u, '/bewertung.js') ? ['text' => 'x'] + $a : $a));
check(Pruefung::jetzt()['abweichend'] === ['bewertung.js'], 'Störung bei einer Datei verdeckt die andere nicht');
Pruefung::$holer = $mit(fn($u, $a) => str_contains($u, '/tablet.js') ? ['code' => 503] + $a : $a);
check(Pruefung::jetzt()['stufe'] === 'fehler', 'Skript gerade nicht abrufbar: Störung');
// Die Regel der früheren Fassungen gilt weiter; eine ältere Fassung als zuletzt fällt auf
Pruefung::$holer = $mit(fn($u, $a) => isset($a['kopf']['content-security-policy']) ? ['kopf' => ['content-security-policy' => Pruefung::REGELN[1]] + $a['kopf']] + $a : $a);
Pruefung::bestaetigen();
check(Pruefung::jetzt()['stufe'] === 'ok' && Pruefung::alarm() === null, 'Briefkasten bis beta.33 besteht die Prüfung');
Pruefung::$holer = null;
Speicher::setzen('bk_pruefung_fassung', '9.0.0');
check(str_contains(implode(' ', Pruefung::jetzt()['abweichend']), 'ältere Fassung'), 'zurückgestellte Fassung');
Pruefung::bestaetigen();
check(Pruefung::jetzt()['stufe'] === 'ok' && Pruefung::hinweis() === null, 'bestätigt: gilt ab jetzt');
// Geänderte Adressen der Fußzeile gelten erst nach dem Abgleich – bis dahin ist die alte richtig
$rAlt = Speicher::wert('bk_rechtliches');
Postfach::rechtlichesSpeichern(['datenschutz' => 'https://neu.example.org/', 'impressum' => '']);
check(Pruefung::jetzt()['stufe'] === 'ok', 'Fußzeile: noch die alte');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check(Pruefung::jetzt()['stufe'] === 'ok', 'Fußzeile: jetzt die neue');
Speicher::setzen('bk_rechtliches', $rAlt);
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
// Jede Datei mit Prüfsumme wird auch wirklich abgerufen, dazu die Abmeldeseite; liegt der Ordner darüber offen im Netz, steht es rot da
$geholt = [];
Pruefung::$holer = $mit(function ($u, $a) use (&$geholt) { $geholt[] = $u; return $a; });
Pruefung::jetzt();
foreach (array_keys(Pruefung::soll()[trim((string)file_get_contents($repo . '/briefkasten/VERSION'))]) as $n) check((bool)array_filter($geholt, fn($u) => str_contains($u, "/$n?v=")), "wird nicht geprüft: $n");
Pruefung::$holer = $mit(fn($u, $a) => str_contains($u, '/abmelden.js') ? ['text' => $a['text'] . ' '] + $a : $a);
check(Pruefung::jetzt()['abweichend'] === ['abmelden.js'], 'verändertes Skript der Abmeldeseite');
Pruefung::$holer = $mit(fn($u, $a) => str_ends_with($u, '/VERSION') ? ['code' => 200, 'text' => "0.1.0-beta.30\n"] + $a : $a);
$e = Pruefung::jetzt();
check($e['stufe'] === 'abweichung' && str_contains($e['meldung'], 'offen im Internet'), 'falscher Dokumentstamm: ' . $e['meldung']);
Pruefung::bestaetigen();
// Es werden wirklich offene Einladungen aufgerufen, wenn es welche gibt
Speicher::pdo()->exec("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, geaendert) VALUES ('" . str_repeat('E', 22) . "', 0, 'x', '{}', 'x', '1990-01-01', '', '', 'offen', 9999999999, 1, '', 1)");
$geholt = [];
Pruefung::$holer = $mit(function ($u, $a) use (&$geholt) { $geholt[] = $u; return $a; });
check(Pruefung::jetzt()['stufe'] === 'ok' && (bool)array_filter($geholt, fn($u) => str_ends_with($u, '/f/' . str_repeat('E', 22))), 'Prüfung mit einer echten Kennung');
Speicher::pdo()->exec("DELETE FROM einladungen WHERE id = '" . str_repeat('E', 22) . "'");
Pruefung::$holer = null;
Pruefung::jetzt();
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
$db = new PDO('sqlite:' . $bkDatei);
$roh = (string)$db->query('SELECT inhalt || schluessel || sms FROM einladungen')->fetchColumn();
check($roh !== '' && !str_contains($roh, 'Mustermann') && !str_contains($roh, '1970') && !str_contains($roh, '01.04.'), 'Briefkasten kennt keine Patientendaten');
$link = Einladungen::link($k, $e);
check(str_starts_with($link, $url . '/f/' . $neu['id'] . '#') && !str_contains($link, 'Muster'), 'Link ohne Patientendaten');
// Titel, Fragen und Schlüssel für die Antwort stehen auf dem Webspace nur im Paket; dessen Größe ist eine feste Stufe, der Schlüssel dazu steht nur im Link
$umZeile = $db->query('SELECT inhalt, schluessel FROM einladungen')->fetch(PDO::FETCH_ASSOC);
$umInhalt = json_decode($umZeile['inhalt'], true);
$umAnhang = explode('#', $link)[1];
check(array_keys($umInhalt) === ['praxis', 'paket'] && $umZeile['schluessel'] === '' && !preg_match('/Aufnahmebogen|Medikament|bausteine|frage/', $umZeile['inhalt']), 'Webspace: nur Praxisname und Geheimtext');
check(in_array(strlen((string)base64_decode($umInhalt['paket']['ct'], true)) - 16, Umschlag::STUFEN, true), 'Länge des Pakets ist eine feste Stufe');
check(preg_match('/^[A-Za-z0-9_-]{22}$/D', $umAnhang) === 1 && $umAnhang !== Einladungen::abdruck($e['schluessel']) && !str_contains((string)file_get_contents($bkDatei), $umAnhang) && !str_contains($e['anhang'], $umAnhang), 'Schlüssel nur im Link');
$umJs = static function (array $paket, string $anhang, string $id, string $geb = '1970-04-01') use ($repo): ?array {
    $js = 'const f = require(process.argv[1]), p = JSON.parse(process.argv[2]), a = process.argv[3], id = process.argv[4], geb = process.argv[5]; (async () => { const k = await f.umschlagKopf(p, a, id);'
        . ' return {kopf: k, ...await f.umschlagOeffnen(p, a, id, geb ? await f.gebSchluessel(a, id, geb, k.runden) : null)}; })().then(d => process.stdout.write(JSON.stringify(d)), () => process.stdout.write("null"));';
    return json_decode((string)shell_exec('node -e ' . implode(' ', array_map('escapeshellarg', [$js, $repo . '/briefkasten/public/formular.js', (string)json_encode($paket), $anhang, $id, $geb]))), true);
};
$umD = $umJs($umInhalt['paket'], $umAnhang, $neu['id']);
check($umD['titel'] === 'Aufnahmebogen' && $umD['schluessel'] === $e['schluessel'] && count($umD['bogen']['bausteine']) > 5 && !isset($umD['fuell']), 'Browser öffnet das Paket mit dem Schlüssel aus dem Link und dem Geburtsdatum');
$umKaputt = base64_decode($umInhalt['paket']['ct']);
$umKaputt[40] = chr(ord($umKaputt[40]) ^ 1);
check($umJs($umInhalt['paket'], Umschlag::neu(), $neu['id']) === null && $umJs($umInhalt['paket'], $umAnhang, str_repeat('Z', 22)) === null && $umJs(['ct' => base64_encode($umKaputt)] + $umInhalt['paket'], $umAnhang, $neu['id']) === null
    && $umJs(['v' => 1] + $umInhalt['paket'], $umAnhang, $neu['id']) === null, 'falscher Schlüssel, fremde Kennung, verändertes Paket: nichts wird angezeigt');
// Sperre mit dem Geburtsdatum: ohne oder mit falschem Datum geht nichts auf; am Webspace ist nicht zu sehen, ob und welches Datum nötig ist
check($umD['kopf'] === ['sprachen' => array_keys((array)($umD['bogen']['sprachen'] ?? [])), 'telefon' => '', 'runden' => Umschlag::RUNDEN], 'Kopf: Sprachen, Telefon, Runden');
check($umJs($umInhalt['paket'], $umAnhang, $neu['id'], '1970-01-04') === null && $umJs($umInhalt['paket'], $umAnhang, $neu['id'], '') === null, 'falsches oder fehlendes Geburtsdatum: der Bogen bleibt zu');
$umOhne = Umschlag::schliessen(['titel' => 'A', 'bogen' => [], 'schluessel' => 'x'], $umAnhang, $neu['id']);
$umMit = Umschlag::schliessen(['titel' => 'A', 'bogen' => ['sprachen' => ['en' => [], 'tr' => []]], 'schluessel' => 'x'], $umAnhang, $neu['id'], '1970-04-01', '01234 56789');
$umForm = static fn(array $p): array => [array_keys($p), $p['v'], array_keys($p['kopf']), strlen($p['kopf']['ct']), strlen($p['ct'])];
check($umForm($umOhne) === $umForm($umMit) && $umJs($umOhne, $umAnhang, $neu['id'], '')['titel'] === 'A' && $umJs($umOhne, $umAnhang, $neu['id'], '')['kopf']['runden'] === 0
    && Umschlag::kopf($umMit, $umAnhang, $neu['id'])['telefon'] === '01234 56789', 'mit und ohne Sperre sehen die Pakete gleich aus');
check((function () use ($umMit, $umAnhang, $neu): bool { try { Umschlag::oeffnen($umMit, $umAnhang, $neu['id'], '1970-04-02'); return false; } catch (InvalidArgumentException) { return Umschlag::oeffnen($umMit, $umAnhang, $neu['id'], '1970-04-01')['titel'] === 'A'; } })(), 'Server rechnet gleich');
check(strlen(Umschlag::schliessen(['titel' => 'A'], $umAnhang, $neu['id'])['ct']) === strlen(Umschlag::schliessen(['titel' => str_repeat('Ä', 4000)], $umAnhang, $neu['id'])['ct']), 'kurzer und langer Bogen gleich groß');

[$code, $seite] = bk($url, '/f/' . $neu['id']);
check($code === 200 && is_string($seite) && str_contains($seite, 'formular.js') && !str_contains($seite, 'Aufnahmebogen'), 'Seite für den Patienten (Inhalt erst per Skript)');
[$code, $auf] = bk($url, '/f/' . $neu['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && $auf['titel'] === 'Aufnahmebogen' && $auf['praxis'] === 'Praxis Dr. med. Erika Beispiel' && count($auf['bogen']['bausteine']) === count(Boegen::fuerBriefkasten(Boegen::fuerPatient($aufnahme['daten'], '', Boegen::alter('1970-04-01', time())))['bausteine']), 'Fragebogen geöffnet');
$antworten = ['grund' => 'Kontrolle', 'med' => 'ja', 'medw' => 'Ramipril 5 mg', 'all' => 'nein', 'allw' => 'versteckt', 'erkr' => [0, 2], 'groesse' => '180', 'rauch' => 0, 'einwsms' => 0, 'unterschrift' => $alsAdresse($klein)];
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $neu['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => $antworten], $auf['schluessel'], $neu['id']);
check($b['abdruck'] === Einladungen::abdruck($e['schluessel']), 'Schlüsselabdruck im Browser gleich wie auf dem Server');
$bKurz = browser($repo, $auf['ticket'], 1, ['v' => 1, 'id' => $neu['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => ['grund' => 'x']], $auf['schluessel'], $neu['id']);
check(strlen($bKurz['paket']['ct']) === strlen($b['paket']['ct']) && strlen((string)base64_decode($b['paket']['ct'])) === 16384 + 16, 'kurze und lange Antwort gleich groß');
$knotenF = static fn(string $js) => json_decode((string)shell_exec('node -e ' . escapeshellarg('const f = require(process.argv[1]); (async () => process.stdout.write(JSON.stringify(await (async () => {' . $js . '})())))();') . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js')), true);
$fuell = $knotenF('const l = x => f.auffuellen(x).length, a = {v: 1, t: "ä\"\n"}; return {kurz: l(a), lang: l({t: "x".repeat(20000)}), riesig: l({t: "x".repeat(400000)}), gleich: JSON.parse(new TextDecoder().decode(f.auffuellen(a))).t === a.t,'
    . ' fest: f.merkBis(1000, 1e9, true), sonst: f.merkBis(1000, 1e9, false), kurzEinl: f.merkBis(1000, 5000, false), falsch: (() => { const d = {}; return [1, 2, 3, 4, 5].map(() => f.merkFalsch(d)); })()};');
check($fuell['kurz'] === 16384 && $fuell['lang'] === 65536 && $fuell['riesig'] > 400000 && $fuell['gleich'], 'Antworten auf feste Stufen aufgefüllt: ' . json_encode($fuell));
check($fuell['fest'] === 1000 + 86400 && $fuell['sonst'] === 1000 + 14 * 86400 && $fuell['kurzEinl'] === 5000 && $fuell['falsch'] === [false, false, false, false, true], 'fester Link merkt einen Tag, nach fünf falschen Geburtsdaten ist Schluss');
check(array_keys(Einladungen::entschluesseln($bKurz['paket'], $k->entschluesseln($e['geheim'], 'einladung'), $neu['id'])) === ['v', 'id', 'geburtsdatum', 'antworten'], 'Praxisserver wirft die Füllung weg');
check(($b['paket']['v'] ?? 0) === (Mlkem::verfuegbar() ? 2 : 1) && (!Mlkem::verfuegbar() || strlen((string)base64_decode($b['paket']['kem'], true)) === 1088), 'Browser verschlüsselt hybrid (Fassung 2)');
[$code, $j] = bk($url, '/f/' . $neu['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], (int)$auf['ticket'] + 1);   // eine Sekunde nach dem Öffnen, auch auf einem langsamen Rechner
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

// ---- Geburtsdatum fehlt oder stimmt in der Praxis nicht --------------------------------------------------------------------------
$gbPraxis = 'Praxis Dr. med. Erika Beispiel';
$gbHolen = static function (string $id) use ($url, $k): array {      // Kopf und ob sich der Bogen mit einem Datum öffnet
    $p = json_decode((string)file_get_contents($url . '/f/' . $id . '/oeffnen', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => '{}']])), true)['paket'];
    $a = Einladungen::anhang($k, Einladungen::eins($id));
    return [Umschlag::kopf($p, $a, $id), static function (string $geb) use ($p, $a, $id): ?array { try { return Umschlag::oeffnen($p, $a, $id, $geb); } catch (InvalidArgumentException) { return null; } }];
};
$gbSenden = static function (string $id, string $geb) use ($url, $repo, $antworten): bool {
    $o = bk($url, '/f/' . $id . '/oeffnen', ['code' => ''])[1];
    $b = browser($repo, $o['ticket'], $o['bits'], ['v' => 1, 'id' => $id, 'geburtsdatum' => $geb, 'antworten' => $antworten], $o['schluessel'], $id);
    return bk($url, '/f/' . $id . '/senden', ['ticket' => $o['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20)[0] === 200;
};
$gbNein = static function (callable $f, string $was, string $text = ''): void { try { $f(); check(false, $was); } catch (InvalidArgumentException $x) { check($text === '' || str_contains($x->getMessage(), $text), $was . ': ' . $x->getMessage()); } };
Speicher::setzen('praxis_telefon', '01234 56789');
$gbNeu = Einladungen::anlegen($k, $aufnahme['id'], ['geburtsdatum' => '1970-04-10'] + $patient, false, 'anna')['id'];
Einladungen::abgleichen($k, $gbPraxis);
$gbLink = Einladungen::link($k, Einladungen::eins($gbNeu));
[$gbKopf, $gbAuf] = $gbHolen($gbNeu);
check($gbKopf['telefon'] === '01234 56789' && ($gbKopf['runden'] ?? 0) === Umschlag::RUNDEN && $gbAuf('1970-04-01') === null && $gbAuf('1970-04-10') !== null, 'falsches Datum in der Praxis: das richtige öffnet nicht');
foreach (['', '1970-02-31', '0070-04-01', date('Y-m-d', time() + 5 * 86400), '1970-04-10', '01.04.1970'] as $falsch) $gbNein(static fn() => Einladungen::gebAendern($gbNeu, $falsch, 'anna'), 'nicht angenommen „' . $falsch . '“');
Einladungen::gebAendern($gbNeu, '1970-04-01', 'anna');
$gbE = Einladungen::eins($gbNeu);
check($gbE['status'] === 'neu' && $gbE['geburtsdatum'] === '1970-04-01' && Einladungen::gebGeaendert($gbE)['von'] === 'anna' && Einladungen::link($k, $gbE) === $gbLink, 'geändert: derselbe Link, wer und wann ist vermerkt');
check(Einladungen::abgleichen($k, $gbPraxis)['ok'] && Einladungen::eins($gbNeu)['status'] === 'offen', 'neu hochgeladen');
[, $gbAuf] = $gbHolen($gbNeu);
check($gbAuf('1970-04-10') === null && $gbAuf('1970-04-01') !== null, 'danach öffnet nur noch das neue Datum');
// Datum geändert, während ein Abgleich (Dienst jede Minute) gerade die vorige Fassung überträgt: Das neue muss trotzdem noch hinaus
Einladungen::gebAendern($gbNeu, '1970-04-05', 'anna');
Speicher::pdo()->exec("CREATE TEMP TRIGGER gb AFTER UPDATE ON einstellungen WHEN NEW.name = 'quittung' BEGIN UPDATE einladungen SET geburtsdatum = '1970-04-01' WHERE id = '$gbNeu'; END");
Speicher::pdo()->exec("CREATE TEMP TRIGGER gb2 AFTER INSERT ON einstellungen WHEN NEW.name = 'quittung' BEGIN UPDATE einladungen SET geburtsdatum = '1970-04-01' WHERE id = '$gbNeu'; END");
Speicher::pdo()->exec("DELETE FROM einstellungen WHERE name = 'quittung'");      // sonst schriebe der Abgleich dieselbe Quittung nicht noch einmal
Einladungen::abgleichen($k, $gbPraxis);
Speicher::pdo()->exec('DROP TRIGGER gb; DROP TRIGGER gb2');
[, $gbAuf] = $gbHolen($gbNeu);
check(Einladungen::eins($gbNeu)['status'] === 'offen' && $gbAuf('1970-04-05') === null && $gbAuf('1970-04-01') !== null, 'Änderung während der Übertragung geht nicht verloren');
check($gbSenden($gbNeu, '1970-04-01'), 'abgeschickt');
check(!Einladungen::gebAenderbar(['ablauf' => time() - 5] + $gbE), 'abgelaufen: nicht mehr ändern');
// Die Antwort liegt schon dort, während hier noch einmal geändert wird: Sie darf nicht verloren gehen, das Team prüft dann das Datum
Einladungen::gebAendern($gbNeu, '1970-04-02', 'anna');
Einladungen::abgleichen($k, $gbPraxis);
$gbE = Einladungen::eins($gbNeu);
check($gbE['status'] === 'ausgefuellt' && (int)$gbE['geb_ok'] === 0 && !Einladungen::gebAenderbar($gbE), 'Antwort übernommen, Geburtsdatum prüfen');
$gbNein(static fn() => Einladungen::gebAendern($gbNeu, '1970-04-03', 'anna'), 'nach dem Ausfüllen nicht mehr', 'noch nicht ausgefüllt');
Einladungen::freigeben($gbNeu, 'anna', '1970-04-01');
check(Einladungen::eins($gbNeu)['geburtsdatum'] === '1970-04-02' && (int)Einladungen::eins($gbNeu)['geb_ok'] === 1, 'Freigabe: das Datum der Praxis bleibt, wenn sie eines hat');
// Ohne Geburtsdatum: nur auf ausdrücklichen Wunsch, ohne Sperre, und nie mit schon Bekanntem
$gbNein(static fn() => Einladungen::anlegen($k, $aufnahme['id'], ['geburtsdatum' => '1970-13-01', 'ohne_geb' => true] + $patient, false, 'anna'), 'ungültiges Datum bleibt ungültig');
$gbOhne = Einladungen::anlegen($k, $aufnahme['id'], ['geburtsdatum' => '', 'ohne_geb' => true] + $patient, false, 'anna')['id'];
Einladungen::abgleichen($k, $gbPraxis);
$gbE = Einladungen::eins($gbOhne);
[$gbKopf, $gbAuf] = $gbHolen($gbOhne);
check(!isset($gbKopf['runden']) && $gbAuf('') !== null && !isset($gbAuf('')['bogen']['ohne_geb']) && Einladungen::gebFehlte($gbE) && \PraxisherzFragebogen\FesteLinks::fremdesZiel($gbE), 'ohne Geburtsdatum: offen mit dem Link, gefragt wird es trotzdem');
check($gbSenden($gbOhne, '1970-04-01'), 'ohne Sperre abgeschickt');
Einladungen::abgleichen($k, $gbPraxis);
$gbE = Einladungen::eins($gbOhne);
check($gbE['status'] === 'ausgefuellt' && (int)$gbE['geb_ok'] === 0 && $gbE['geburtsdatum'] === '', 'ohne Geburtsdatum ausgefüllt: das Team prüft');
Einladungen::freigeben($gbOhne, 'anna', '1970-04-01');
check(Einladungen::eins($gbOhne)['geburtsdatum'] === '1970-04-01' && (int)Einladungen::eins($gbOhne)['geb_ok'] === 1, 'Freigabe übernimmt das angegebene Datum');
$gbOhne2 = Einladungen::anlegen($k, $aufnahme['id'], ['geburtsdatum' => '', 'ohne_geb' => true] + $patient, false, 'anna')['id'];
$gbNein(static fn() => \PraxisherzFragebogen\Tablets::schicken($k, str_repeat('t', 22), Einladungen::eins($gbOhne2)), 'ohne Geburtsdatum nicht ans Tablet', 'nachtragen');
Einladungen::gebAendern($gbOhne2, '1970-04-01', 'anna');
check(!Einladungen::gebFehlte(Einladungen::eins($gbOhne2)) && \PraxisherzFragebogen\FesteLinks::fremdesZiel(Einladungen::eins($gbOhne2)), 'nachgetragen: ab jetzt mit Sperre');
Einladungen::zurueckziehen($gbOhne2);
Einladungen::abgleichen($k, $gbPraxis);
foreach ([$gbNeu, $gbOhne, $gbOhne2] as $x) Einladungen::loeschen($x);
Einladungen::abgleichen($k, $gbPraxis);
Speicher::setzen('praxis_telefon', '');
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
check(Einladungen::welche($e) === 'die Fragebögen' && Einladungen::welche(['teile' => ''] + $e) === 'den Fragebogen', 'E-Mail nennt keinen Titel');
check(Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel')['ok'], 'Sammelbogen hochgeladen');
[$code, $auf] = bk($url, '/f/' . $grp['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && $auf['titel'] === 'Zweiter Testbogen · Aufnahmebogen' && count($auf['bogen']['bausteine']) === count(Boegen::fuerBriefkasten($e['bogen'])['bausteine']), 'Briefkasten zeigt den Sammelbogen wie einen Bogen');
$ant = ['grund' => 'Beratung', 'ja1' => 'ja', 'wie' => 'Schwimmen', $neuGrund => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'rauch' => 0, 'unterschrift' => $alsAdresse($klein)];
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
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $id, 'geburtsdatum' => $geb, 'antworten' => ['grund' => 'x', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein)]], $auf['schluessel'], $id);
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
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $sp['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein), 'groesse' => 'eins achtzig']], $auf['schluessel'], $sp['id']);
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
try { Boegen::antwortenPruefen($aufnahme['daten'], ['grund' => 'x', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein), 'groesse' => 'abc']); check(false, 'ohne Merkliste nicht streng'); } catch (InvalidArgumentException) {}

// Zurückziehen
Einladungen::zurueckziehen($f['id']);
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
[$code] = bk($url, '/f/' . $f['id'] . '/oeffnen', ['code' => '']);
check($code === 404 && (int)Einladungen::eins($f['id'])['weg_offen'] === 0, 'zurückgezogen');
try { Einladungen::zurueckziehen($f['id']); check(false, 'doppelt zurückgezogen'); } catch (InvalidArgumentException) {}

// ---- SMS-Code ---------------------------------------------------------------------------------------------------------------
$einst(['faktor' => 'sms', 'link_tage' => '7', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
try { Einladungen::anlegen($k, $aufnahme['id'], ['telefon' => ''] + $patient, false, 'anna'); check(false, 'SMS-Code ohne Handy'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Handynummer'), 'Meldung Handynummer'); }
$c = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
check(preg_match('/^\d{6}$/D', $c['code']) === 1, 'SMS-Code bei Einstellung „sms“');
$e = Einladungen::eins($c['id']);
check(!str_contains($e['sms_hash'], $c['code']) && (int)$e['ablauf'] - (int)$e['erstellt'] === 7 * 86400, 'nur Prüfwert, Gültigkeit 7 Tage');
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
$gesendet = Einladungen::verschicken($k, Einladungen::eins($c['id']), ['sms'], $c['code'], 'Praxis Dr. med. Erika Beispiel');
check($gesendet === ['SMS', 'SMS-Code'], 'Link und Code in zwei SMS');
$sms = array_map(fn($f) => json_decode(file_get_contents($f), true), glob("$dir/ausgang/*.json"));
$smsText = str_replace([Einladungen::link($k, Einladungen::eins($c['id'])), $c['code']], '', implode("\n", array_column($sms, 'text')));      // zufällige Teile (Link, Code) können „1970“ enthalten
check(count($sms) === 2 && $sms[0]['an'] === '+491701234567' && !str_contains($smsText, 'Mustermann') && !str_contains($smsText, '1970'), 'SMS ohne Namen und Geburtsdatum: ' . json_encode($sms));
check(count(array_filter($sms, fn($m) => str_contains($m['text'], $c['code']) && !str_contains($m['text'], '/f/'))) === 1, 'Code nicht in der SMS mit dem Link');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => '']);
check($code === 403 && ($j['sms'] ?? false) && !isset($j['bogen']), 'ohne Code kein Fragebogen');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => $c['code'] === '000000' ? '111111' : '000000']);
check($code === 403 && str_contains($j['fehler'], 'Noch 4'), 'falscher Code');
[$code, $j] = bk($url, '/f/' . $c['id'] . '/oeffnen', ['code' => $c['code']]);
check($code === 200 && isset($j['bogen']), 'richtiger Code');
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);

// ---- „Rückgängig“ nach dem Verschicken ----------------------------------------------------------------------------------------
$liegt = static fn(): int => count(glob("$dir/ausgang/*.json"));
$da = $liegt();
$r1 = Einladungen::anlegen($k, $aufnahme['id'], ['email' => 'max@example.org'] + $patient, false, 'anna');
Einladungen::abgleichen($k, 'Praxis');
Einladungen::verschicken($k, Einladungen::eins($r1['id']), ['email'], '123456', 'Praxis', 12, true);
$e = Einladungen::eins($r1['id']);
check($liegt() === $da + 2 && Einladungen::rueckRest($k, $e) === 10 && Einladungen::rueckRest($k, $e, time() + 20) === 0, 'E-Mail und SMS-Code warten');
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

// Zurückgezogene: nach 7 Tagen, aber erst, wenn der Briefkasten das Löschen bestätigt hat; Abgelaufene behalten ihre eigene Frist
$alt8 = [];
foreach (['weg' => ['zurueckgezogen', 0, 8], 'offen' => ['zurueckgezogen', 1, 40], 'frisch' => ['zurueckgezogen', 0, 6], 'abgelaufen' => ['abgelaufen', 0, 8]] as $n => [$st, $wo, $t]) {
    $alt8[$n] = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna')['id'];
    Speicher::pdo()->prepare('UPDATE einladungen SET status = ?, weg_offen = ?, geaendert = ?, ablauf = ? WHERE id = ?')->execute([$st, $wo, time() - $t * 86400, time() + 86400, $alt8[$n]]);
}
Einladungen::aufraeumen();
check(array_map(static fn($id) => Einladungen::eins($id) !== null, $alt8) === ['weg' => false, 'offen' => true, 'frisch' => true, 'abgelaufen' => true], 'zurückgezogene Einladungen');
$nach = array_column(PraxisherzFragebogen\Auskunft::sammeln()['fristen'], 'nach', 'was');
check($nach['Zurückgezogene Einladungen (sobald der Briefkasten sie gelöscht hat)'] === '7 Tagen' && $nach['Abgelaufene Einladungen'] === '30 Tagen', 'Übersicht der Löschfristen');
foreach ($alt8 as $id) Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$id]);

// ---- Start aus T2med: Zuordnung -----------------------------------------------------------------------------------------------
check(Start::passt(['pid' => 'p-1', 'name' => 'A', 'geburtsdatum' => ''], ['pid' => 'p-1']) && !Start::passt(['pid' => 'p-1', 'name' => 'A', 'geburtsdatum' => ''], ['pid' => 'p-2']), 'Zuordnung über T2med-Kennung');
check(Start::passt(['pid' => '', 'name' => 'Max  Mustermann', 'geburtsdatum' => '1970-04-01'], ['pid' => 'x', 'name' => 'max mustermann', 'geburtsdatum' => '1970-04-01'])
    && !Start::passt(['pid' => '', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-02'], ['pid' => 'x', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']), 'Zuordnung über Name und Geburtsdatum');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k1', json_encode(['pid' => 'p-4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']), $k->verschluesseln('tok', 't2med'), time() + 100]);
Speicher::pdo()->prepare('INSERT INTO starts (hash, kontext, bis) VALUES (?, ?, ?)')->execute([hash('sha256', str_repeat('c', 64)), 'k1', time() + 100]);
check(Start::einloesen(str_repeat('c', 64))['name'] === 'Max Mustermann' && Start::einloesen(str_repeat('c', 64)) === null, 'Startcode einmal');
check(Start::token($k, 'k1') === 'tok' && Start::token($k, 'k2') === null, 'Token je Kontext');

// ---- Kontakt und Einwilligungen auf einer Seite, E-Mail und Telefonnummer nur einmal (Wünsche des Nutzers 23.12.2026) ------------
$musterBogen = static fn(string $m): array => json_decode((string)file_get_contents($repo . '/modules/fragebogen/muster/' . $m . '.json'), true)['daten'];
foreach (['aufnahmelang' => ['einw', 'einwsms', 'einwerin'], 'privat' => ['rgversand', 'dokversand', 'einw', 'einwsms', 'einwerin']] as $m => $dabei) {
    $kb = Boegen::fuerPatient($musterBogen($m), 'w', 40);
    $auf = array_values(array_filter($kb['bausteine'], static fn(array $b): bool => isset($b['seite'])));
    $typen = array_count_values(array_column($kb['bausteine'], 'typ'));
    check(array_diff($dabei, array_column($auf, 'id')) === [] && array_slice(array_column($auf, 'typ'), 0, 2) === ['email', 'telefon'] && ($typen['email'] ?? 0) === 1, "$m: eine Kontaktseite, E-Mail zuerst und nur einmal: " . json_encode(array_column($auf, 'id')));
    check(PraxisherzFragebogen\Kontaktseite::ordnen($kb) === $kb, "$m: noch einmal ordnen ändert nichts");
}
$zweimal = ['titel' => 'Zweimal', 'bausteine' => [
    ['id' => 'weg', 'typ' => 'auswahl', 'frage' => 'Rechnung?', 'optionen' => ['E-Mail', 'Brief'], 'versand' => ['email', 'post']],
    ['id' => 'rgmail', 'typ' => 'email', 'frage' => 'E-Mail für die Rechnung', 'pflicht' => true, 'wenn' => ['id' => 'weg', 'wert' => 0]],
    ['id' => 'tel', 'typ' => 'telefon', 'frage' => 'Ihre Nummer'], ['id' => 'mail', 'typ' => 'email', 'frage' => 'Ihre E-Mail'], ['id' => 'mail2', 'typ' => 'email', 'frage' => 'E-Mail wiederholen', 'pflicht' => true],
    ['id' => 'grund', 'typ' => 'text', 'frage' => 'Warum?', 'wenn' => ['id' => 'mail2', 'op' => 'gefuellt']]]];
$z1 = array_column(PraxisherzFragebogen\Kontaktseite::ordnen($zweimal)['bausteine'], null, 'id');
check(!isset($z1['rgmail'], $z1['mail2']) && isset($z1['tel'], $z1['weg']) && $z1['mail']['pflicht'] === true && $z1['grund']['wenn']['id'] === 'mail', 'E-Mail nur einmal, Bedingung zeigt auf die gebliebene Frage: ' . json_encode(array_keys($z1)));
$kbA = ['titel' => 'A', 'bausteine' => [['id' => 'tel', 'typ' => 'telefon', 'frage' => 'Ihre Nummer'], ['id' => 'g', 'typ' => 'text', 'frage' => 'Grund']]];
$kbB = ['titel' => 'B', 'bausteine' => [['id' => 'nr', 'typ' => 'telefon', 'frage' => 'Telefon', 'pflicht' => true], ['id' => 'x', 'typ' => 'text', 'frage' => 'Noch etwas', 'wenn' => ['id' => 'nr', 'op' => 'gefuellt']]]];
$kbS = \PraxisherzFragebogen\Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $kbA], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $kbB]]);
$kbTel = array_values(array_filter($kbS['bogen']['bausteine'], static fn(array $b): bool => $b['typ'] === 'telefon'));
$kbT = \PraxisherzFragebogen\Sammelbogen::aufteilen($kbS['teile'], ['antworten' => [$kbTel[0]['id'] => '0170 1234567']]);
check(count($kbTel) === 1 && ($kbTel[0]['pflicht'] ?? false) === true && $kbT[0]['inhalt']['antworten'] === ['tel' => '0170 1234567'] && $kbT[1]['inhalt']['antworten'] === ['nr' => '0170 1234567'],
    'zwei Bögen in einem Link: Telefonnummer einmal gefragt, Antwort in beiden: ' . json_encode($kbT[1]['inhalt'] ?? null));
$notfall = ['titel' => 'Notfall', 'bausteine' => [['id' => 'tel', 'typ' => 'telefon', 'frage' => 'Ihre Telefonnummer'], ['id' => 'not', 'typ' => 'telefon', 'frage' => 'Telefonnummer der Person für den Notfall']]];
check(!Boegen::fremderKontakt($notfall['bausteine'][1]) || count(PraxisherzFragebogen\Kontaktseite::ordnen($notfall)['bausteine']) === 2, 'Notfallkontakt bleibt');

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
$ant = Boegen::antwortenPruefen($auf, ['grund' => 'Kontrolle', 'med' => 'ja', 'medw' => 'Ramipril', 'all' => 'nein', 'groesse' => '180', 'gewicht' => '81', 'op' => 'nein', 'handy' => '0170 1234567', 'mail' => 'max@example.org', 'unterschrift' => $alsAdresse($klein)]);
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
    try { Boegen::antwortenPruefen($auf, $falsch + ['grund' => 'x', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein)]); check(false, 'ungültiger Kontakt angenommen'); } catch (InvalidArgumentException) {}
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
    'antworten' => ['grund' => 'Sırt ağrısı', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein), 'handy' => '+49 171 9999999', 'mail' => 'max.neu@example.org']], $auf2['schluessel'], $tr['id']);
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
[$lt, $ltPort] = webdienst("$dir/lt.php", "$dir/lt-server.log");
register_shutdown_function(static function () use (&$lt) { if (is_resource($lt)) { proc_terminate($lt); proc_close($lt); } });
try { Einladungen::uebersetzen($k, $e, new PraxisherzFragebogen\Lokal(['url' => "http://127.0.0.1:$ltPort", 'api_key' => 'falsch'])); check(false, 'falscher Schlüssel'); } catch (RuntimeException $x) { check(str_contains($x->getMessage(), 'HTTP 403'), 'Meldung 403, erhalten: ' . $x->getMessage()); }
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
$mail = json_decode((string)file_get_contents("$dir/ausgang/" . json_decode(Einladungen::eins($m['id'])['nachrichten'], true)[0]['job'] . '.json'), true);
check(str_contains($mail['text'], 'bitte füllen Sie den Fragebogen aus:') && !preg_match('/Aufnahme|Termin/iu', $mail['betreff'] . str_replace($k->signatur(), '', $mail['text'])), 'E-Mail nennt weder den Namen des Bogens noch einen Termin: ' . $mail['text']);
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
    $bon = \PraxisherzFragebogen\Bon::daten($k, $bonE, 'Praxis Dr. med. Erika Beispiel', $papier);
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
check($kd->drucken($kd->druckerRollen()['bon'], \PraxisherzFragebogen\Bon::daten($k, $bonE, '', $kd->bonBreite()), 'Fragebogen QR', ['raw']) === 'Bon1-7', 'Druckauftrag angenommen');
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
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { $this->zusatz = $zusatz; $this->aufrufe[] = ['kontakt', $patientId, $telefon, $email]; return ['telefon' => $telefon !== '', 'email' => $email !== '']; }
};
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1']);
$auto = static function (string $pid, string $name, string $handy) use ($k, $aufnahme): string {
    $neu = Einladungen::anlegen($k, $aufnahme['id'], ['pid' => $pid, 'name' => $name, 'geburtsdatum' => '1980-02-03', 'telefon' => '', 'email' => ''], false, 'anna');
    Speicher::pdo()->prepare("UPDATE einladungen SET status = 'ausgefuellt', geb_ok = 1, ausgefuellt = ?, antworten = ? WHERE id = ?")->execute([time(),
        $k->verschluesseln(json_encode(['antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'handy' => $handy], 'geburtsdatum' => '1980-02-03']), 'antworten'), $neu['id']]);
    return $neu['id'];
};
// Pause des Dienstes nach einem Fehlschlag ist vorbei
$pauseVorbei = static function (string $id): void {
    $d = json_decode((string)Einladungen::eins($id)['marke'], true); $d['z'] = 0;
    Speicher::pdo()->prepare('UPDATE einladungen SET auto_versuch = 0, marke = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $id]);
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
$pauseVorbei($a1);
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
$gKontext('ctx-950b', 'p-950', '0171 1000000');
Uebertragung::automatisch($k, $t2, 'Praxis');
$go = Uebertragung::kontaktOffen($k, Einladungen::eins($gb));
check($go['t2_telefon'] === '0171 1000000' && !isset($go['unbekannt']) && $go['wahl'] === '', 'verglichen: abweichend, Rückfrage mit dem Stand aus T2med');
// Steht der Patient sicher im Verzeichnis, fragt auch nach der Ablage per GDT nur die Patientenkarte
$vz = \Praxisherz\Core\Verzeichnis::class; class_exists('PraxisherzPatienten') && class_exists($vz) || require_once $repo . '/core/php/Verzeichnis.php';
$patAlt = [\PraxisherzPatienten::$ordner, \PraxisherzPatienten::$meldungen]; mkdir("$dir/gvz/spool", 0770, true);
$gvz = static function (callable $f) use ($vz, $dir): mixed {
    $vz::$ordner = "$dir/gvz"; $vz::$meldungen = "$dir/gvz/spool"; $vz::$nurLesen = false; $vz::$besitzerVon = static fn() => 'fragebogen'; $vz::zuruecksetzen();
    try { return $f(); } finally { $vz::$nurLesen = true; $vz::$besitzerVon = null; $vz::zuruecksetzen(); \PraxisherzPatienten::$ordner = "$dir/gvz"; \PraxisherzPatienten::$meldungen = "$dir/gvz/spool"; }
};
$gRid = $gvz(static fn() => $vz::speichern(0, ['nummer' => '952', 'vorname' => 'Gerda', 'nachname' => 'Datei', 'geburt' => '03.02.1980', 'tel' => ['0171 5550001']], 'patient', 'Test'));
$gz = $gBogen('p-952', '952'); $pc($gz); $gAlt = glob("$dir/gdt-erg/gdt-*.json");
\PraxisherzFragebogen\Zentral::melden(Einladungen::eins($gz), Einladungen::antworten($k, Einladungen::eins($gz)));
$r = Uebertragung::ablegen($k, $t2, Einladungen::eins($gz), null, 'Praxis', 'anna', true, null, str_repeat('ab', 8));
$gvz(static fn() => $vz::meldungen(['fragebogen']));
$gOffen = $gvz(static fn() => array_column($vz::t2medOffen($vz::eintrag($gRid)), 'wert'));
check($r['weg'] === 'gdt' && Einladungen::eins($gz)['kontakt_offen'] === '' && $r['kontakt'] === false && in_array(Uebertragung::KARTE, $r['extra'], true) && $gOffen === ['+491715550000'], 'per GDT: Frage an der Patientenkarte: ' . json_encode([$r, $gOffen], JSON_UNESCAPED_UNICODE));
[\PraxisherzPatienten::$ordner, \PraxisherzPatienten::$meldungen] = $patAlt; $vz::zuruecksetzen();
array_map('unlink', array_diff(glob("$dir/gdt-erg/gdt-*.json"), $gAlt));
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$gz]);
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
Speicher::pdo()->exec("UPDATE einladungen SET unklar = 0, marke = '', auto_fehler = '', auto_versuch = 0 WHERE status = 'ausgefuellt'");
$hand = static fn($f) => Uebertragung::ablegen($k, $f, Einladungen::eins($gu), Uebertragung::kontextFuer(Einladungen::eins($gu)), 'Praxis', 'anna');
try { $hand($tu); check(false, 'abgelegt'); } catch (PraxisherzUnklar) {}
check($tu->n === 2 && (int)Einladungen::eins($gu)['unklar'] > 0 && str_contains(Einladungen::eins($gu)['auto_fehler'], 'in der Akte nachsehen'), 'von Hand ungeklärt: am Bogen gemerkt');
foreach ([time(), time() + 3000] as $x) check(Uebertragung::automatisch($k, $t2, 'Praxis', $x)['abgelegt'] === 0, 'Dienst fasst den Bogen nicht an');
check(count($t2->aufrufe) === $vorher && count(glob("$dir/gdt-erg/gdt-*.json")) === 1 && Einladungen::eins($gu)['status'] === 'ausgefuellt', 'kein zweites PDF');
// Nach dem Ablegen gleich der nächste: ohne Patienten aus T2med irgendeiner, sonst nur einer desselben Patienten
check(Einladungen::naechster(null) === (string)Einladungen::liste('ausgefuellt')[0]['id'] && Einladungen::naechster(['pid' => 'p-951', 'name' => 'Gerda Datei', 'geburtsdatum' => '1980-02-03']) === (string)$gu
    && Einladungen::naechster(['pid' => 'p-fremd', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']) === '', 'nächster ausgefüllter Bogen wechselt nie den Patienten aus T2med');
// Der Knopf schreibt nicht über die offene Frage hinweg; „Nein, erneut schreiben“ legt ab: Meldung und Sperre weg, die gewählte Übernahme der Telefonnummer läuft
try { $hand($t2); check(false, 'über die Frage hinweg geschrieben'); } catch (PraxisherzUnklar) {}
check(count($t2->aufrufe) === $vorher, 'nichts geschrieben, solange die Frage offen ist');
$gx = Einladungen::eins($gu);
try { Uebertragung::nachgesehen($k, $t2, $gu, false, 'veraltet', 'Praxis', 'anna'); check(false, 'Antwort zu einem anderen Stand'); } catch (InvalidArgumentException) {}
check(Uebertragung::nachgesehen($k, $t2, $gu, false, Uebertragung::marke($gx)->kennung(), 'Praxis', 'anna')['weg'] === 'fhir', '„Nein, erneut schreiben“');
$gx = Einladungen::eins($gu);
check($gx['status'] === 'abgelegt' && (int)$gx['unklar'] === 0 && $gx['auto_fehler'] === '' && (int)$gx['auto_versuch'] === 0, 'nach dem Ablegen aufgeräumt');
Uebertragung::waehlen($k, $gx, 'ja');
$tp = new class([]) extends PraxisherzFragebogen\Fhir {
    public int $n = 0;
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { $this->n++; throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG); }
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
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1']);
unlink("$dir/zugang/fragebogen.json");
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$ohneT2]);
// Einstellung „Neue Kontaktdaten“: automatisch eintragen, ersetzen, zusätzlich, nur Akteneintrag
$basisE = ['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30', 'automatisch' => '1'];
check(Einladungen::einstellungen()['kontakt_telefon'] === 'frage' && Einladungen::einstellungen()['kontakt_email'] === 'frage', 'Vorgabe: Rückfrage');
try { $einst($basisE + ['kontakt_telefon' => 'irgendwas']); check(false, 'unbekannte Regel abgelehnt'); } catch (InvalidArgumentException) {}
$kt = static function (string $pid, string $name, string $handy, string $t2tel) use ($k, $auto): string {
    $id = $auto($pid, $name, $handy);
    Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k' . $pid, json_encode(['pid' => $pid, 'name' => $name, 'geburtsdatum' => '1980-02-03',
        'telefon' => $t2tel, 'email' => '']), $k->verschluesseln('tok', 't2med'), time() + 3600]);
    return $id;
};
$einst($basisE + ['kontakt_telefon' => 'leer', 'kontakt_email' => 'frage']);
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
$einst($basisE + ['kontakt_telefon' => 'ersetzen']);
$r3 = $kt('p-913', 'Quirin Muster', '0174 6666666', '0171 0000002');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-913', '0174 6666666', ''] && $t2->zusatz === [] && Einladungen::eins($r3)['kontakt_offen'] === '', '„immer ersetzen“');
$einst($basisE + ['kontakt_telefon' => 'zusatz']);
$r4 = $kt('p-914', 'Rosa Muster', '0174 7777777', '0171 0000003');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe) === ['kontakt', 'p-914', '0174 7777777', ''] && $t2->zusatz === ['telefon'] && Einladungen::eins($r4)['kontakt_offen'] === '', '„zusätzlich eintragen“');
$einst($basisE + ['kontakt_telefon' => 'nie']);
$r5 = $kt('p-915', 'Sven Muster', '0174 8888888', '0171 0000004');
Uebertragung::automatisch($k, $t2, 'Praxis');
check(end($t2->aufrufe)[0] === 'eintrag' && str_contains(end($t2->aufrufe)[3], 'Telefonnummer: 0174 8888888') && Einladungen::eins($r5)['kontakt_offen'] === '', '„nie“: nur Akteneintrag, keine Rückfrage');
// Knopf „Nicht ändern“ und Dienst zugleich: Wer später schreiben will, sieht noch den alten Stand – und schreibt nicht
$einst($basisE);
$r6 = $kt('p-916', 'Tina Muster', '0174 9999991', '0171 0000004');
Uebertragung::automatisch($k, $t2, 'Praxis');
Uebertragung::waehlen($k, Einladungen::eins($r6), 'nein');
$alt6 = Einladungen::eins($r6); $t2->aufrufe = [];
$zahl6 = static fn(): int => count(array_filter($t2->aufrufe, static fn(array $a): bool => $a[0] === 'eintrag'));
Uebertragung::automatisch($k, $t2, 'Praxis');
try { Uebertragung::kontaktAusfuehren($k, $t2, $alt6, ['pid' => 'p-916', 'kontext' => 'x'], 'tok'); check(false, 'zweiter Schreiber muss aufgeben'); }
catch (RuntimeException $x) { check($x->getMessage() === PraxisherzMarke::LAEUFT && $zahl6() === 1 && Einladungen::eins($r6)['kontakt_offen'] === '', 'Kontaktdaten: ein Akteneintrag trotz zweier Läufe'); }
// „nur wenn leer“: Beim Aufruf stand nichts da, inzwischen schon – dann fragen statt ersetzen
$einst($basisE + ['kontakt_telefon' => 'leer']);
$tl = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $telecom = []; public int $put = 0;
    public function __construct(array $v) { parent::__construct(['base_url' => 'https://t2med.example.org/fhir', 'launch_urls' => []] + $v); }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {}
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void {}
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $daten = null, array $kopf = [], string $pfad = ''): array {
        if ($methode === 'PUT') { $this->put++; $this->telecom = $daten['telecom']; }
        return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => basename((string)parse_url($url, PHP_URL_PATH)), 'meta' => ['versionId' => '4'], 'telecom' => $this->telecom]];
    }
};
$tl->telecom = [['system' => 'phone', 'value' => '0171 0000007']];
$r7 = $kt('p-917', 'Udo Muster', '0174 9999992', '');
Uebertragung::automatisch($k, $tl, 'Praxis');
$d7 = Uebertragung::kontaktOffen($k, Einladungen::eins($r7));
check($tl->put === 0 && $d7['telefon'] === '0174 9999992' && $d7['t2_telefon'] === '0171 0000007', '„wenn leer“ gilt für den frischen Stand: ' . json_encode($d7));
$tl->telecom = [];
$r8 = $kt('p-918', 'Vera Muster', '0174 9999993', '');
Uebertragung::automatisch($k, $tl, 'Praxis');
check($tl->put === 1 && Einladungen::eins($r8)['kontakt_offen'] === '', '„wenn leer“: eingetragen');
Uebertragung::waehlen($k, Einladungen::eins($r7), 'nein'); Uebertragung::kontaktAusfuehren($k, $tl, Einladungen::eins($r7), ['pid' => 'p-917', 'kontext' => 'x'], 'tok');
$einst($basisE);
// zusätzlich eintragen: die vorhandene Angabe bleibt, nichts doppelt
$tz = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $gesendet = []; public ?array $da = null;
    public function __construct(array $v) { parent::__construct(['base_url' => 'https://t2med.example.org/fhir'] + $v); }
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $daten = null, array $kopf = [], string $pfad = ''): array {
        if ($methode === 'GET') return ['status' => 200, 'body' => $this->da ?? ['resourceType' => 'Patient', 'id' => 'p-1', 'meta' => ['versionId' => '3'], 'telecom' => [['system' => 'phone', 'value' => '0171 0000009', 'use' => 'home']]]];
        $this->gesendet[] = $this->da = $daten;
        return ['status' => 200, 'body' => $daten];
    }
};
check($tz->kontaktSchreiben('p-1', 'tok', '0174 1234567', 'max@example.org', ['telefon', 'email']) === ['telefon' => true, 'email' => true]
    && array_column($tz->gesendet[0]['telecom'], 'value') === ['0171 0000009', '0174 1234567', 'max@example.org'], 'zusätzlich: vorhandene Nummer bleibt, neue dahinter');
check($tz->kontaktSchreiben('p-1', 'tok', '0171 0000009', '', ['telefon']) === ['telefon' => false, 'email' => false] && count($tz->gesendet) === 1, 'zusätzlich: gleiche Nummer nicht doppelt');
$tz->da = null; $tz->kontaktSchreiben('p-1', 'tok', '0174 1234567', '');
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
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { return ['telefon' => false, 'email' => false]; }
};
$lauf = Uebertragung::automatisch($k, $t3, 'Praxis');
check($lauf['fehler'] === 1 && $lauf['abgelegt'] === 1 && $t3->abgelegt === ['k932'] && Einladungen::eins($b2)['status'] === 'abgelegt', 'unerwarteter Fehler an einem Bogen: der nächste wird trotzdem abgelegt: ' . json_encode($lauf));
$f1 = Einladungen::eins($b1);
check($f1['status'] === 'ausgefuellt' && (int)$f1['unklar'] > 0 && $f1['auto_fehler'] === PraxisherzMarke::HINWEIS && !str_contains($f1['auto_fehler'], 'erfunden') && (int)$f1['auto_versuch'] > 0, 'Fehler am Bogen vermerkt, ohne Inhalt: ' . $f1['auto_fehler']);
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
check($lauf['fehler'] === 0 && $t3->abgelegt === ['k933'], 'Abbruch mitten im Schreiben: kein neuer Versuch von selbst');
Einladungen::loeschen($b1);
$einst(['faktor' => 'geburtsdatum', 'link_tage' => '14', 'behalten_tage' => '30', 'abgelaufen_tage' => '30']);
$a4 = $auto('p-901', 'Moritz Probe', '0171 9999999');
check(Uebertragung::automatisch($k, $t2, 'Praxis')['abgelegt'] === 0 && Einladungen::eins($a4)['status'] === 'ausgefuellt', 'abgeschaltet: nicht automatisch');

Speicher::pdo()->exec('PRAGMA synchronous = OFF');      // viele kleine Läufe hintereinander
// ---- Abbruch an jeder Stelle: danach steht jeder Teil genau einmal in T2med, gefragt wird nur bei offenem Ausgang (Entscheidung 25.12.2026) ------------------
Speicher::pdo()->exec("DELETE FROM einladungen WHERE name IN ('Moritz Probe', 'Erika Beispiel', 'Max Mustermann')");
$ab = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $akte = []; public int $n = 0; public int $bei = 0; public mixed $wirft = null; public string $teil = '';
    private function tun(string $was): void {
        if ($this->wirft && $was === $this->teil) throw $this->wirft;
        if (++$this->n === $this->bei) throw new Error('Abbruch');
        $this->akte[] = $was;
        if (++$this->n === $this->bei) throw new Error('Abbruch');
    }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->tun('PDF'); }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { $this->tun(str_contains($text, 'Kontaktdaten laut') ? 'Kontakt' : 'Akteneintrag'); }
};
$abBogen = static function (string $n) use ($k, $auto): string {
    Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(["kab$n", json_encode(['pid' => "p-ab$n", 'name' => 'Rita Abbruch', 'geburtsdatum' => '1980-02-03', 'telefon' => '0171 0000005', 'email' => '']), $k->verschluesseln("tok$n", 't2med'), time() + 86400]);
    return $auto("p-ab$n", 'Rita Abbruch', '0174 9999999');
};
$einst($basisE + ['kontakt_telefon' => 'nie']);      // dritter Schreibvorgang: Kontaktdaten als Akteneintrag
$jz = time();
foreach (range(1, 6) as $bei) foreach (['Fehler', 'Dienst weg', 'von Hand'] as $art) {
    $x = $abBogen("$bei-" . substr($art, -1)); $ab->akte = []; $ab->n = 0; $ab->bei = $bei; $fragen = 0;
    try {
        if ($art === 'von Hand') Uebertragung::ablegen($k, $ab, Einladungen::eins($x), Uebertragung::kontextFuer(Einladungen::eins($x)), 'Praxis', 'anna');
        else Uebertragung::automatisch($k, $ab, 'Praxis', $jz);
    } catch (Throwable) {}
    if ($art === 'Dienst weg') {      // niemand konnte noch etwas vermerken: nur „wird geschrieben“ steht da
        $m = str_replace('"unklar"', '"laeuft"', Einladungen::eins($x)['marke']);
        Speicher::pdo()->prepare('UPDATE einladungen SET marke = ?, unklar = 0, auto_fehler = ?, auto_versuch = ? WHERE id = ?')->execute([$m, Uebertragung::UNTERBROCHEN, $jz, $x]);
        $da = count($ab->akte);
        Uebertragung::automatisch($k, $ab, 'Praxis', $jz + 60);
        check(count($ab->akte) === $da, "$art $bei: solange es noch laufen könnte, nichts");
    }
    for ($t = $jz + 700; $t < $jz + 6000; $t += 700) {
        Uebertragung::automatisch($k, $ab, 'Praxis', $t);
        $e = Einladungen::eins($x); $m = Uebertragung::marke($e);
        if ($offen = $m->unklar()) {
            check((int)$e['unklar'] > 0 && $e['auto_fehler'] !== '', "$art $bei: am Bogen vermerkt"); $fragen++;
            try { Uebertragung::nachgesehen($k, $ab, $x, in_array($offen[0], $ab->akte, true), $m->kennung(), 'Praxis', 'anna', $t); } catch (RuntimeException) {}
        }
        if (!empty(Uebertragung::kontaktOffen($k, $e)['unklar'])) {
            $fragen++;
            if (in_array('Kontakt', $ab->akte, true)) Uebertragung::kontaktErledigt($k, $e); else Uebertragung::waehlen($k, $e, 'nein');
        }
    }
    $e = Einladungen::eins($x);
    $da = $ab->akte; sort($da);
    check($da === ['Akteneintrag', 'Kontakt', 'PDF'] && $fragen === 1 && $e['status'] === 'abgelegt' && $e['kontakt_offen'] === '' && $e['auto_fehler'] === '', "$art, Abbruch $bei: " . json_encode([$ab->akte, $fragen, $e['status'], $e['auto_fehler'], $e['marke']]));
    Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$x]);
}
// Abbruch vor dem Schreiben (z. B. Speicher beim PDF): keine Frage, aber höchstens zehn Versuche
$ab->bei = 0; $ab->akte = [];
$x = $abBogen('v'); $zahl = 0;
for ($t = $jz; $t < $jz + 2 * 86400; $t += 600) {
    Speicher::pdo()->exec("UPDATE kontexte SET bis = " . ($t + 3600) . " WHERE kontext = 'kabv'");
    if (Uebertragung::marke(Einladungen::eins($x))->faellig($t)) { $zahl++; Uebertragung::marke(Einladungen::eins($x))->versuch($t); Speicher::pdo()->prepare('UPDATE einladungen SET auto_fehler = ?, auto_versuch = ? WHERE id = ?')->execute([Uebertragung::UNTERBROCHEN, $t, $x]); }
}
Uebertragung::automatisch($k, $ab, 'Praxis', $t);
check($zahl === PraxisherzMarke::VERSUCHE && $ab->akte === [] && Einladungen::eins($x)['auto_fehler'] === PraxisherzMarke::AUFGEHOERT, "Abbruch vor dem Schreiben: $zahl Versuche");
Uebertragung::ablegen($k, $ab, Einladungen::eins($x), Uebertragung::kontextFuer(Einladungen::eins($x), $t), 'Praxis', 'anna', true, $t);
check($ab->akte === ['PDF', 'Akteneintrag', 'Kontakt'] && Einladungen::eins($x)['auto_fehler'] === '', 'von Hand geht es weiter');
// Neuer Patient ohne Nummer: Beim Ablegen kennt T2med sie, ab jetzt steht sie am Bogen (Vorsorge::nummerSetzen)
$x = $abBogen('w'); $ab->akte = []; Speicher::pdo()->exec("UPDATE kontexte SET patient = json_set(patient, '$.nummer', '00961') WHERE kontext = 'kabw'"); check((string)Einladungen::eins($x)['nummer'] === '', 'noch ohne Nummer');
Uebertragung::ablegen($k, $ab, Einladungen::eins($x), Uebertragung::kontextFuer(Einladungen::eins($x)), 'Praxis', 'anna'); check(Einladungen::eins($x)['nummer'] === '961' && Einladungen::eins($x)['status'] === 'abgelegt', 'Nummer aus T2med gemerkt');
// Eintrag sicher abgelehnt: PDF nie doppelt, der Dienst holt nur den Eintrag nach – höchstens zehnmal
$x = $abBogen('r'); $ab->akte = []; $ab->teil = 'Akteneintrag'; $ab->wirft = new RuntimeException('Kürzel unbekannt', 422); $n = 0;
for ($t = $jz; $t < $jz + 2 * 86400; $t += 600) {
    Speicher::pdo()->exec("UPDATE kontexte SET bis = " . ($t + 3600) . " WHERE kontext = 'kabr'");
    $vor = Uebertragung::marke(Einladungen::eins($x))->faellig($t); Uebertragung::automatisch($k, $ab, 'Praxis', $t); $n += (int)$vor;
}
check($n === PraxisherzMarke::VERSUCHE && $ab->akte === ['PDF', 'Kontakt'] && str_contains(Einladungen::eins($x)['auto_fehler'], 'Kürzel unbekannt') && str_contains(Einladungen::eins($x)['auto_fehler'], 'aufgehört'), "abgelehnt: $n Versuche " . json_encode($ab->akte) . Einladungen::eins($x)['auto_fehler']);
$ab->wirft = null;
Uebertragung::ablegen($k, $ab, Einladungen::eins($x), Uebertragung::kontextFuer(Einladungen::eins($x), $t), 'Praxis', 'anna', true, $t);
check($ab->akte === ['PDF', 'Kontakt', 'Akteneintrag'] && Einladungen::eins($x)['auto_fehler'] === '', 'von Hand nur der fehlende Eintrag');
$einst($basisE);

// ---- Kontaktdaten ohne Versionsnummer oder mit geändertem Stand: immer Rückfrage „In T2med steht: … Ersetzen durch …?“ -----------------------------------------
$kv = new class([]) extends PraxisherzFragebogen\Fhir {
    public array $telecom = []; public string $version = ''; public array $wege = []; public int $put = 200; public mixed $zwischen = null; public bool $abbruch = false;
    public function __construct(array $v) { parent::__construct($v + ['base_url' => 'https://t2med.example.org/fhir', 'launch_urls' => []]); }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {}
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { $this->wege[] = 'Eintrag'; }
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $daten = null, array $kopf = [], string $pfad = ''): array {
        $this->wege[] = $methode;
        if ($methode === 'PUT') {
            if ($this->zwischen) { ($this->zwischen)(); $this->zwischen = null; }
            if ($this->put >= 400) return ['status' => $this->put, 'body' => null];
            $this->telecom = $daten['telecom'];
            if ($this->abbruch) { $this->abbruch = false; throw new Error('Abbruch'); }
            return ['status' => 200, 'body' => $daten];
        }
        return ['status' => 200, 'body' => ['resourceType' => 'Patient', 'id' => basename((string)parse_url($url, PHP_URL_PATH)), 'telecom' => $this->telecom] + ($this->version !== '' ? ['meta' => ['versionId' => $this->version]] : [])];
    }
    public function handy(): array { return array_column($this->telecom, 'value'); }
};
$handy = static fn(string $n): array => [['system' => 'phone', 'value' => $n, 'use' => 'mobile']];
$kvLos = static function (string $n) use ($k, $kv, $abBogen, $handy): string { $kv->wege = []; $kv->telecom = $handy('0171 0000005'); $x = $abBogen($n); Uebertragung::automatisch($k, $kv, 'Praxis'); return $x; };
$einst($basisE + ['kontakt_telefon' => 'ersetzen']);
$x = $kvLos('k1'); $d = Uebertragung::kontaktOffen($k, Einladungen::eins($x));
check($d['telefon'] === '0174 9999999' && $d['t2_telefon'] === '0171 0000005' && $d['wahl'] === '' && !in_array('PUT', $kv->wege, true) && $kv->handy() === ['0171 0000005'], 'ohne Versionsnummer schreibt auch „immer ersetzen“ nicht von selbst: ' . json_encode($d));
// Inzwischen anderer Stand in T2med: noch einmal fragen, dann ersetzen
$kv->telecom = $handy('0172 0000006');
try { Uebertragung::waehlen($k, Einladungen::eins($x), 'ja', 'veraltet'); check(false, 'Antwort zu einem anderen Stand'); } catch (InvalidArgumentException) {}
Uebertragung::waehlen($k, Einladungen::eins($x), 'ja', Uebertragung::kontaktKennung($d));
Uebertragung::automatisch($k, $kv, 'Praxis');
$d = Uebertragung::kontaktOffen($k, Einladungen::eins($x));
check($d['wahl'] === '' && !empty($d['geaendert']) && $d['t2_telefon'] === '0172 0000006' && !in_array('PUT', $kv->wege, true) && Einladungen::eins($x)['auto_fehler'] === '', 'anderer Stand als angezeigt: nicht geschrieben, frisch gefragt: ' . json_encode([$d, $kv->wege, Einladungen::eins($x)['auto_fehler']]));
Uebertragung::waehlen($k, Einladungen::eins($x), 'ja', Uebertragung::kontaktKennung($d)); $kv->wege = [];
Uebertragung::automatisch($k, $kv, 'Praxis');
check($kv->handy() === ['0174 9999999'] && $kv->wege === ['GET', 'PUT', 'GET'] && Einladungen::eins($x)['kontakt_offen'] === '', '„Ersetzen“: frisch gelesen, geschrieben, geprüft: ' . json_encode($kv->wege));
$x = $kvLos('k2'); Uebertragung::waehlen($k, Einladungen::eins($x), 'zusatz'); Uebertragung::automatisch($k, $kv, 'Praxis');
check($kv->handy() === ['0171 0000005', '0174 9999999'], '„Zusätzlich eintragen“');
$x = $kvLos('k3'); Uebertragung::waehlen($k, Einladungen::eins($x), 'nein'); Uebertragung::automatisch($k, $kv, 'Praxis');
check($kv->handy() === ['0171 0000005'] && end($kv->wege) === 'Eintrag', '„Nicht ändern“: Patientendaten bleiben, Angabe als Akteneintrag');
// Mit Versionsnummer schreibt die Regel; Konflikt (409, 412) ⇒ Rückfrage mit dem frischen Stand
$kv->version = '7';
$x = $kvLos('k4'); check($kv->handy() === ['0174 9999999'] && Einladungen::eins($x)['kontakt_offen'] === '', 'mit Versionsnummer: Regel gilt');
foreach ([409, 412] as $s) {
    $kv->put = $s; $kv->zwischen = static function () use ($kv, $handy): void { $kv->telecom = $handy('0173 0000007'); };
    $x = $kvLos("k$s"); $d = Uebertragung::kontaktOffen($k, Einladungen::eins($x));
    check($d['wahl'] === '' && $d['t2_telefon'] === '0173 0000007' && $kv->handy() === ['0173 0000007'], "HTTP $s: gefragt");
}
$kv->put = 200;
// Rückfrage in der Basis ausgeschaltet: ohne Versionsnummer schreiben, aber frisch gelesen und geprüft; „frage“ in der Regel gilt weiter
$aus = new (get_class($kv))(['kontakt_rueckfrage' => false]); $merk = $kv; $kv = $aus;
$kvAus = static function (string $n) use ($k, $aus, $abBogen, $handy): string { $aus->wege = []; $aus->telecom = $handy('0171 0000005'); $x = $abBogen($n); Uebertragung::automatisch($k, $aus, 'Praxis'); return $x; };
$x = $kvAus('k5'); check($aus->handy() === ['0174 9999999'] && $aus->wege === ['Eintrag', 'GET', 'PUT', 'GET'] && Einladungen::eins($x)['kontakt_offen'] === '', 'Rückfrage aus: ' . json_encode($aus->wege));
// Abbruch mitten im Ändern: der nächste Lauf liest frisch und schreibt nichts doppelt
$aus->abbruch = true; $x = $kvAus('k6');
check($aus->handy() === ['0174 9999999'] && Uebertragung::marke(Einladungen::eins($x))->fehlt() === ['Kontaktdaten'], 'Abbruch nach dem Ändern: ' . Einladungen::eins($x)['marke']);
$aus->wege = []; Uebertragung::automatisch($k, $aus, 'Praxis', time() + 700);
check(!in_array('PUT', $aus->wege, true) && Einladungen::eins($x)['kontakt_offen'] === '' && Uebertragung::marke(Einladungen::eins($x))->fehlt() === [], 'nachgeholt, nichts doppelt: ' . json_encode($aus->wege) . Einladungen::eins($x)['marke']);
$einst($basisE);
$x = $kvAus('k7'); check(!in_array('PUT', $aus->wege, true) && Uebertragung::kontaktOffen($k, Einladungen::eins($x))['wahl'] === '', 'Regel „frage“ bleibt auch mit ausgeschalteter Rückfrage');
// Ändern scheitert immer: nach zehn Versuchen entscheidet wieder das Praxisteam
$merk->version = '7'; $merk->put = 422; $merk->telecom = $handy('0171 0000005');
Uebertragung::waehlen($k, Einladungen::eins($x), 'ja'); $n = 0;
for ($t = $jz; $t < $jz + 2 * 86400; $t += 600) { Speicher::pdo()->exec("UPDATE kontexte SET bis = " . ($t + 3600) . " WHERE kontext = 'kabk7'"); $merk->wege = []; Uebertragung::automatisch($k, $merk, 'Praxis', $t); $n += (int)in_array('PUT', $merk->wege, true); }
check($n === PraxisherzMarke::VERSUCHE && Uebertragung::kontaktOffen($k, Einladungen::eins($x))['wahl'] === '' && Einladungen::eins($x)['auto_fehler'] === PraxisherzMarke::AUFGEHOERT, "Kontaktdaten: $n Versuche");
Speicher::pdo()->exec("DELETE FROM einladungen WHERE name = 'Rita Abbruch'"); Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext LIKE 'kab%'");
// Regeln für neue Kontaktdaten: Vorgabe „frage“, wer und wann wird vermerkt
check(Einladungen::einstellungen()['kontakt_telefon'] === 'frage' && Einladungen::einstellungen()['kontakt_email'] === 'frage', 'Vorgabe: Rückfrage');
Einladungen::einstellungenSpeichern('kontaktdaten', ['kontakt_telefon' => 'zusatz', 'kontakt_email' => 'frage'], 'Anna Admin');
check(Einladungen::einstellungen()['kontakt_wer'] === 'Anna Admin' && abs(Einladungen::einstellungen()['kontakt_wann'] - time()) < 5, 'Vermerk wer und wann');
Einladungen::einstellungenSpeichern('ablage', [], 'Berta Admin');
check(Einladungen::einstellungen()['kontakt_wer'] === 'Anna Admin' && Einladungen::einstellungen()['kontakt_telefon'] === 'zusatz', 'andere Einstellungen ändern den Vermerk nicht');
$einst($basisE);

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
check(preg_match('#^' . preg_quote($url, '#') . '/t/' . $tid . '\#e\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{22})$#', $koppel, $km) === 1, 'Koppel-Link mit Code und Abdruck der Bewertung hinter #');
/** Wie das Tablet: Code aus dem Link einlösen. @return array{0:string,1:string,2:string,3:int,4:array} eigenes Geheimnis, Abdruck der Bewertung, Zugang, Antwort */
$koppeln = static function (string $link, string $tid, string $eigen = '') use ($url, $knoten): array {
    check(preg_match('/#e\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{22})$/', $link, $m) === 1, 'Link mit einmaligem Code');
    $eigen = $eigen !== '' ? $eigen : rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    [$anfrage, $zugang] = $knoten('tablet.js', 'return [await t.kopplung(process.argv[2], process.argv[3], process.argv[4]), await t.zugang(process.argv[4])];', [$m[1], $tid, $eigen]);
    check(!str_contains((string)json_encode($anfrage), $eigen) && !str_contains((string)json_encode($anfrage), $m[1]) && !str_contains((string)json_encode($anfrage), $zugang), 'weder Code noch Geheimnis noch Zugang lesbar');
    [$code, $j] = bk($url, "/t/$tid/koppeln", $anfrage);
    return [$eigen, $m[2], $zugang, $code, $j];
};
// Der Code selbst öffnet nichts; solange niemand gekoppelt hat, geht auch kein Fragebogen dorthin
$codeZugang = $knoten('tablet.js', 'return await t.zugang(process.argv[2]);', [$km[1]]);
check(bk($url, "/t/$tid/abholen", ['token' => $codeZugang])[0] === 403 && Tablets::wartet(Tablets::eins($tid)), 'Koppel-Code allein holt keine Aufträge ab');
try { Tablets::schicken($k, $tid, ['id' => 'x', 'geburtsdatum' => '1970-04-01', 'status' => 'offen']); check(false, 'ungekoppelt'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'noch nicht gekoppelt'), $x->getMessage()); }
$g1 = $koppeln($koppel, $tid);
check($g1[3] === 200, 'gekoppelt: ' . json_encode($g1[4]));
$g2 = $koppeln($koppel, $tid);
check($g2[3] === 403 && str_contains($g2[4]['fehler'], 'schon benutzt') && str_contains($g2[4]['fehler'], 'Neuen Code zeigen'), 'zweites Gerät mit demselben Code: abgelehnt');
check(bk($url, "/t/$tid/abholen", ['token' => $g1[2]])[0] === 200 && bk($url, "/t/$tid/abholen", ['token' => $g2[2]])[0] === 403, 'nur das erste Gerät kommt hinein, sofort');
check($koppeln($koppel, $tid, $g1[0])[3] === 200, 'Antwort verloren: dieselbe Anfrage gelingt noch einmal');
// Der Abgleich übernimmt das Geheimnis; ging er verloren, liefert der Briefkasten es wieder
$altZeile = Tablets::eins($tid);
$dort = $bkDb->query("SELECT code, kopplung FROM tablets WHERE id = '$tid'")->fetch(PDO::FETCH_ASSOC);
Einladungen::abgleichen($k, $praxisName);
check((int)Tablets::eins($tid)['gekoppelt'] > 0 && !Tablets::wartet(Tablets::eins($tid)) && !Tablets::frueher(Tablets::eins($tid)) && Tablets::fuerBriefkasten($k, 'x')[0]['pruef'] === hash('sha256', $g1[2]), 'Praxis kennt das Geheimnis des Tablets');
Speicher::pdo()->prepare('UPDATE tablets SET geheim = ?, gekoppelt = 0, koppel_bis = ?, gesehen = 0 WHERE id = ?')->execute([$altZeile['geheim'], $altZeile['koppel_bis'], $tid]);
$bkDb->prepare('UPDATE tablets SET code = ?, kopplung = ? WHERE id = ?')->execute([$dort['code'], $dort['kopplung'], $tid]);
Einladungen::abgleichen($k, $praxisName);
check((int)Tablets::eins($tid)['gekoppelt'] > 0 && bk($url, "/t/$tid/abholen", ['token' => $g1[2]])[0] === 200, 'Antwort des Abgleichs verloren: beim nächsten Mal übernommen');
check($bkDb->query("SELECT code || kopplung FROM tablets WHERE id = '$tid'")->fetchColumn() === '' && $koppeln($koppel, $tid)[3] === 403 && $koppeln($koppel, $tid, $g1[0])[3] === 200, 'danach hebt der Briefkasten nichts davon auf; der Code bleibt verbraucht');
// Abgelaufen: ein neuer Code hilft
Tablets::neuKoppeln($k, $tid);
Speicher::pdo()->prepare('UPDATE tablets SET koppel_bis = ? WHERE id = ?')->execute([time() - 1, $tid]);
Einladungen::abgleichen($k, $praxisName);
$g3 = $koppeln(Tablets::koppelLink($k, Tablets::eins($tid)), $tid);
check($g3[3] === 403 && str_contains($g3[4]['fehler'], 'abgelaufen') && bk($url, "/t/$tid/abholen", ['token' => $g1[2]])[0] === 403, 'abgelaufener Code');
// Unlesbares Geheimnis (z. B. auf dem Webspace verändert): nie übernehmen, ein neuer Code hilft
Tablets::neuKoppeln($k, $tid);
Einladungen::abgleichen($k, $praxisName);
check($koppeln($koppel = Tablets::koppelLink($k, Tablets::eins($tid)), $tid)[3] === 200, 'gekoppelt');
$bkDb->prepare('UPDATE tablets SET kopplung = ? WHERE id = ?')->execute([json_encode(['iv' => base64_encode(random_bytes(12)), 'ct' => base64_encode(random_bytes(48))]), $tid]);
Einladungen::abgleichen($k, $praxisName);
check(Tablets::wartet(Tablets::eins($tid)) && (int)Tablets::eins($tid)['koppel_bis'] === 0, 'verändertes Geheimnis nicht übernommen');
// Neuer Briefkasten, aber dieses Tablet läuft schon mit einem Code früherer Art: geht unverändert weiter
$altCode = random_bytes(32);
$altZugang = Tablets::zugang($altCode);
Speicher::pdo()->prepare('UPDATE tablets SET geheim = ?, gekoppelt = 0, koppel_bis = 0, gesehen = ? WHERE id = ?')->execute([$k->verschluesseln($altCode, 'tablet'), time() - 60, $tid]);
Einladungen::abgleichen($k, $praxisName);
check(Tablets::frueher(Tablets::eins($tid)) && bk($url, "/t/$tid/abholen", ['token' => $altZugang])[0] === 200, 'Tablet mit früherem Code läuft weiter');
Einladungen::abgleichen($k, $praxisName);
check(bk($url, "/t/$tid/abholen", ['token' => $altZugang])[0] === 200 && Tablets::verbunden(Tablets::eins($tid)), 'auch nach weiteren Abgleichen');
// Älterer Briefkasten (meldet „koppeln“ nicht): Link und Zugang wie bisher
Speicher::setzen('bk_koppeln', '');
Tablets::neuKoppeln($k, $tid);
check(preg_match('/#([A-Za-z0-9_-]{43})\./', Tablets::koppelLink($k, Tablets::eins($tid))) === 1 && !isset(Tablets::fuerBriefkasten($k, 'x')[0]['koppeln']) && !Tablets::wartet(Tablets::eins($tid)), 'älterer Briefkasten: Code früherer Art');
Speicher::setzen('bk_koppeln', '1');
Einladungen::abgleichen($k, $praxisName);
$koppel = Tablets::koppelLink($k, Tablets::eins($tid));
[$km[1], $km[2], $zugang, $code] = $koppeln($koppel, $tid);
Einladungen::abgleichen($k, $praxisName);
check($code === 200 && (int)Tablets::eins($tid)['gekoppelt'] > 0, 'wieder gekoppelt');
check($km[2] === Einladungen::abdruck(Bewertung::schluessel($k)), 'Abdruck der Bewertung im Koppel-Link');
// Zwei Geräte nebeneinander mit demselben Koppel-Code: Praxisherz meldet es, nach dem neuen Koppeln ist es vorbei
check(!Tablets::mehrere(Tablets::eins($tid)), 'ein Gerät');
foreach ([str_repeat('g', 22), str_repeat('h', 22)] as $g) bk($url, "/t/$tid/abholen", ['token' => $zugang, 'geraet' => $g]);
$bkDb->exec('UPDATE tablet_geraete SET zuerst = zuerst - 600');
Einladungen::abgleichen($k, $praxisName);
$h = array_values(array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => str_contains($h['titel'], 'Wartezimmer')));
check(Tablets::mehrere(Tablets::eins($tid)) && count($h) === 1 && $h[0]['stufe'] === 'err', 'zwei Geräte gemeldet');
Tablets::neuKoppeln($k, $tid);
Einladungen::abgleichen($k, $praxisName);
check(!Tablets::mehrere(Tablets::eins($tid)) && bk($url, "/t/$tid/abholen", ['token' => $zugang])[0] === 403, 'neu gekoppelt: der alte Code gilt nicht mehr');
[$km[1], $km[2], $zugang] = $koppeln($koppel = Tablets::koppelLink($k, Tablets::eins($tid)), $tid);
Einladungen::abgleichen($k, $praxisName);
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
$bkDb = new PDO("sqlite:$bkDatei");
check(!str_contains((string)json_encode($bkDb->query('SELECT * FROM tablets')->fetchAll(PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR), $km[2]), 'der Abdruck für das Tablet liegt nur verschlüsselt im Briefkasten');
unset($bkDb);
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
$roh = (string)file_get_contents($bkDatei) . json_encode($j);
check(!str_contains($roh, 'M. M.') && !str_contains($roh, 'Mustermann') && !str_contains($roh, '1970-04-01') && !str_contains($roh, $km[1]) && !str_contains($roh, $zugang), 'Briefkasten ohne Initialen, Geburtsdatum, Geheimnis und Zugang');
$a = $knoten('tablet.js', 'const a = await t.auftragLesen(process.argv[2], process.argv[3], process.argv[4], JSON.parse(process.argv[5]));'
    . ' return [a, await t.gebStimmt("1970-04-01", a), await t.gebStimmt("1970-04-02", a), t.datum("1", "4", "1970"), t.datum("31", "2", "1970"), t.datum("x", "4", "1970")];',
    [$km[1], $tid, $te['id'], json_encode($j['auftrag']['paket'])]);
check($a[0]['initialen'] === 'M. M.' && !isset($a[0]['titel']) && !str_contains(json_encode($a[0]), 'Aufnahme') && $a[0]['abdruck'] === Einladungen::anhang($k, Einladungen::eins($te['id'])), 'Tablet liest Initialen und den Schlüssel des Bogens, aber keinen Titel');
check(strlen((string)base64_decode($j['auftrag']['paket']['ct'], true)) === 8192 + 16, 'Auftrag am Tablet hat eine feste Länge');
check($a[1] === true && $a[2] === false && $a[3] === '1970-04-01' && $a[4] === '' && $a[5] === '', 'Geburtsdatum am Tablet geprüft');
$fremd = $knoten('tablet.js', 'try { await t.auftragLesen(process.argv[2], process.argv[3], process.argv[4], JSON.parse(process.argv[5])); return true; } catch (e) { return false; }',
    [$km[1], str_repeat('Z', 22), $te['id'], json_encode($j['auftrag']['paket'])]);
check($fremd === false, 'ein Auftrag gilt nur für sein Tablet');
// Ausfüllen am Tablet: danach ist der Auftrag weg
[, $auf3] = bk($url, '/f/' . $te['id'] . '/oeffnen', ['code' => '']);
$b = browser($repo, $auf3['ticket'], $auf3['bits'], ['v' => 1, 'id' => $te['id'], 'geburtsdatum' => '1970-04-01', 'antworten' => ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein', 'unterschrift' => $alsAdresse($klein)]], $auf3['schluessel'], $te['id']);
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
// Am Ende jedes Bogens wird die Bewertung angeboten: gleicher Abdruck wie im Aushang, nie bei Vertretungspraxen, nur solange die Bewertung offen ist
$fbE = Einladungen::anlegen($k, (int)Boegen::alle(true)[0]['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, $praxisName);
[$code, $auf] = bk($url, '/f/' . $fbE['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && ($auf['bogen']['bewertung'] ?? '') === explode('#', $bwLink)[1], 'Bewertung am Ende des Bogens');
$fbR = new ReflectionMethod(Einladungen::class, 'fuerBriefkasten');
$fbZ = ['id' => 'x', 'ablauf' => 1, 'schluessel' => 's', 'anhang' => '', 'sms_hash' => '', 'titel' => 'T', 'geburtsdatum' => '1970-04-01', 'bogen' => ['bausteine' => []]];
check(isset($fbR->invoke(null, $k, $fbZ, 'P', 'abc')['inhalt']['bogen']['bewertung']) && !isset($fbR->invoke(null, $k, $fbZ + ['vertretung' => 'v1'], 'P', 'abc')['inhalt']['bogen']['bewertung'])
    && !isset($fbR->invoke(null, $k, $fbZ, 'P', '')['inhalt']['bogen']['bewertung']), 'kein Angebot an Vertretungspraxen und ohne Bewertung');
$fbAlt = Speicher::wert('bewertung');
Speicher::setzen('bewertung', (string)json_encode(['an' => false] + (array)json_decode($fbAlt, true)));
check(Bewertung::marke($k) === '', 'Bewertung aus: kein Angebot');
Einladungen::abgleichen($k, $praxisName);
[$code, $auf] = bk($url, '/f/' . $fbE['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && !isset($auf['bogen']['bewertung']), 'auch schon verschickte Bögen bieten eine geschlossene Bewertung nicht an');
Speicher::setzen('bewertung', $fbAlt);
Einladungen::zurueckziehen($fbE['id']);
Einladungen::abgleichen($k, $praxisName);
[$code, $seite] = bk($url, '/b');
check($code === 200 && str_contains($seite, 'bewertung.js') && str_contains($seite, 'formular.js'), 'Bewertungsseite');
$bewerten = static function (array $antworten, int $zeit, string $quelle = 'link', ?array $tablet = null) use ($url, $repo): array {
    [$code, $o] = bk($url, '/b/oeffnen', [], $zeit);
    check($code === 200, 'Bewertung öffnen');
    $b = browser($repo, $o['ticket'], $o['bits'], ['v' => 1, 'id' => Bewertung::KENNUNG, 'antworten' => $antworten, 'quelle' => $quelle], $o['schluessel'], Bewertung::KENNUNG);
    check(strlen((string)base64_decode($b['paket']['ct'], true)) === 4096 + 16, 'Bewertung hat immer dieselbe Länge');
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
check(!str_contains((string)file_get_contents($bkDatei), 'freundliches'), 'Briefkasten sieht den Text nicht');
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
// Der Briefkasten merkt sich nur den Tag, und zwar nach UTC: Kurz nach Mitternacht ist das noch der Tag davor.
$bwTag = gmdate('Y-m-d', $jetzt); $bwZeit = (int)strtotime($bwTag . ' 12:00');
$aw = Bewertung::auswertung($bwTag, $bwTag);
check($aw['anzahl'] === 2 && $aw['tablet'] === 1 && $aw['homepage'] === 1 && $aw['link'] === 0 && $aw['aushang'] === 0 && $aw['texte'] === 1 && $aw['werte'] === 6 && abs($aw['schnitt'] - 19 / 6) < 0.001, 'Auswertung: ' . json_encode($aw));
check($aw['fragen'][0]['id'] === 'gesamt' && $aw['fragen'][0]['n'] === 2 && $aw['fragen'][0]['schnitt'] === 3.5 && $aw['fragen'][1]['verteilung'] === [4 => 0, 3 => 1, 2 => 1, 1 => 0] && $aw['fragen'][2]['n'] === 1, 'je Frage mit Verteilung');
$kom = Bewertung::kommentare($k, null, null);
check(count($kom) === 1 && str_contains($kom[0]['texte']['text'], 'Wartezeit') && $kom[0]['wert'] === 4 && $kom[0]['monat'] === Bewertung::MONATE_LANG[(int)date('n', $bwZeit)] . ' ' . date('Y', $bwZeit), 'Freitext mit Monat, ohne Tag');
$zeile = Speicher::pdo()->query('SELECT * FROM bewertungen WHERE text <> \'\'')->fetch();
check(str_starts_with($zeile['text'], 'v1:') && !str_contains(json_encode($zeile), 'Wartezeit') && $zeile['tag'] === $bwTag, 'Freitext verschlüsselt gespeichert, nur der Tag');
// Verlauf und Vergleich mit dem Zeitraum davor (Zahlen direkt eingetragen)
$ein = Speicher::pdo()->prepare('INSERT INTO bewertungen (tag, quelle, werte) VALUES (?, ?, ?)');
foreach ([[-40, 2], [-45, 2], [-100, 1], [-200, 4]] as [$tage, $w]) $ein->execute([date('Y-m-d', $jetzt + $tage * 86400), 'link', json_encode(['gesamt' => $w])]);
[$von, $bis, $vv, $vb] = Bewertung::zeitraum('30', $jetzt);
check($bis === $heute && $von === date('Y-m-d', $jetzt - 29 * 86400) && $vb === date('Y-m-d', $jetzt - 30 * 86400) && $vv === date('Y-m-d', $jetzt - 59 * 86400), 'Zeitraum und Zeitraum davor');
check(Bewertung::auswertung($vv, $vb)['schnitt'] === 2.0 && Bewertung::auswertung($von, $bis)['anzahl'] === 2, 'Vergleich: davor 2,0 ' . json_encode([Bewertung::auswertung($vv, $vb), Bewertung::auswertung($von, $bis)['anzahl']]));
$v30 = Bewertung::verlauf('30', $jetzt);
check(count($v30) >= 5 && count($v30) <= 6 && array_sum(array_column(array_slice($v30, -2), 'n')) === 2 && $v30[0]['schnitt'] === null, 'Verlauf in Wochen, leere Wochen bleiben stehen');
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
// Falsche Typen in einer anonymen Bewertung halten weder den Abgleich noch die Antworten der Patienten auf
$giftE = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, $praxisName);
$frageId = (string)$o['fragen'][0]['id'];
$giftVor = Bewertung::anzahl();
$giftPaket = null;
foreach ([['quelle' => []], ['quelle' => ['a' => 1]], ['quelle' => 7], ['antworten' => 'x'], ['antworten' => [$frageId => [4]]], ['antworten' => [$frageId => ['a' => []]]], ['v' => [], 'id' => []], []] as $falsch) {
    [, $og] = bk($url, '/b/oeffnen', []);
    $bg = browser($repo, $og['ticket'], $og['bits'], $falsch + ['v' => 1, 'id' => Bewertung::KENNUNG, 'antworten' => [$frageId => 4], 'quelle' => 'link'], $og['schluessel'], Bewertung::KENNUNG);
    check(bk($url, '/b/senden', ['ticket' => $og['ticket'], 'zahl' => $bg['zahl'], 'webseite' => '', 'paket' => $bg['paket']], time() + 5)[0] === 200, 'angenommen (verschlüsselt, der Briefkasten sieht es nicht)');
    $giftPaket = $bg['paket'];
}
check(Einladungen::abgleichen($k, $praxisName)['ok'] && Einladungen::eins($giftE['id'])['status'] === 'offen', 'Abgleich läuft durch');
Einladungen::abgleichen($k, $praxisName);
$bkG = new PDO('sqlite:' . $bkDatei);
check((int)$bkG->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn() === 0 && Bewertung::anzahl() === $giftVor + 5, 'alles quittiert, nur Gültiges gezählt: ' . (Bewertung::anzahl() - $giftVor));
unset($bkG);
Einladungen::zurueckziehen($giftE['id']);
// Dasselbe Paket unter neuen Nummern zählt nicht noch einmal
$dop = Bewertung::uebernehmen($k, [['id' => 900001, 'paket' => $giftPaket, 'tag' => time()], ['id' => 900002, 'paket' => $giftPaket, 'tag' => time()]], []);
check($dop === ['quittung' => [900001, 900002], 'neu' => 0], 'doppeltes Paket: ' . json_encode($dop));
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
check($lpA === ['name' => 'Lea Marie Probe', 'art' => 'famulatur', 'uni' => 'Universität Beispielstadt', 'semester' => '7', 'telefon' => '0151 00000003', 'email' => 'lea@example.org', 'notiz' => 'Vorerfahrung im Rettungsdienst', 'adresse' => '', 'famulatur' => 0, 'ziele' => '', 'wochen' => ['2027-03-01', '2027-04-19']]
    && \PraxisherzFragebogen\Lehranmeldung::anmeldung(['id' => 'x', 'name' => 'Max Mustermann', 'bogen' => ['bausteine' => [['id' => 'a', 'typ' => 'text']]]], ['antworten' => ['a' => 'b']]) === null, 'Anmeldung aus den Antworten: ' . json_encode($lpA, JSON_UNESCAPED_UNICODE));
$lpZu = static fn(int $art, int $n): array => array_intersect_key(\PraxisherzFragebogen\Lehranmeldung::anmeldung($lpE, ['antworten' => ['lpart' => $art, 'lpfamu' => $n, 'lpziel' => "Ultraschall üben\nEKG"]]), ['famulatur' => 1, 'ziele' => 1]);
check($lpZu(1, 1) === ['famulatur' => 2, 'ziele' => "Ultraschall üben\nEKG"] && $lpZu(1, 4)['famulatur'] === 5 && $lpZu(1, 7)['famulatur'] === 0 && $lpZu(0, 1)['famulatur'] === 0, 'wievielte Famulatur und persönliche Ziele an Personal');
$lpFamu = array_values(array_filter($lpBogen['bausteine'], fn($b) => $b['id'] === 'lpfamu'))[0];
check(\PraxisherzFragebogen\Lehranmeldung::ARTEN[$lpFamu['wenn']['wert']] === 'famulatur' && $lpFamu['wenn']['id'] === 'lpart' && count($lpFamu['optionen']) === 5 && in_array('lpziel', array_column($lpBogen['bausteine'], 'id'), true), 'Frage nur bei Famulatur');
check(\PraxisherzFragebogen\Lehranmeldung::melden($lpE, $lpIn) && count($lpDateien = glob("$lpDir/anmeldung/*.json")) === 1 && preg_match('#/[0-9a-f]{16}\.json$#', $lpDateien[0]) === 1
    && json_decode(file_get_contents($lpDateien[0]), true)['wochen'] === ['2027-03-01', '2027-04-19'] && (fileperms($lpDateien[0]) & 0777) === 0660, 'Anmeldung an Personal abgelegt');
unlink($lpDateien[0]);
check(in_array('lpname', array_column($lpMit['bausteine'], 'id'), true) && in_array('lpadr', array_column($lpMit['bausteine'], 'id'), true), 'Muster fragt Name und Anschrift');
// Ältere Fassung des Musters ohne Name und Anschrift: beides wird beim Schicken vorn ergänzt
$lpAlt = \PraxisherzFragebogen\Lehranmeldung::einsetzen(['bausteine' => array_values(array_filter($lpBogen['bausteine'], fn($b) => !in_array($b['id'], ['lpname', 'lpadr'], true)))]);
check(array_slice(array_column($lpAlt['bausteine'], 'id'), 0, 2) === ['lpname', 'lpadr'], 'ältere Fassung: Name und Anschrift ergänzt');
$lpOhne = \PraxisherzFragebogen\Lehranmeldung::einsetzen(['bausteine' => array_values(array_filter($lpBogen['bausteine'], fn($b) => !in_array($b['id'], ['lpfamu', 'lpziel'], true)))] + $lpBogen);
check($lpOhne['bausteine'] == $lpMit['bausteine'], 'vorhandener Bogen: wievielte Famulatur und Ziele wie im Muster ergänzt');
// Einladung nur mit E-Mail-Adresse: kein Name, kein Geburtsdatum, kein SMS-Code; der Briefkasten fragt nicht nach dem Geburtsdatum
$lpId = Boegen::speichern(0, 'Anmeldung Lehrpraxis', 'Test', true, $lpMuster, 'anna');
check($wirft(fn() => Einladungen::anlegen($k, $lpId, ['name' => '', 'geburtsdatum' => '', 'email' => ''], false, 'anna'), 'E-Mail-Adresse'), 'Lehrpraxis: ohne E-Mail-Adresse abgelehnt');
$lpNeu = Einladungen::anlegen($k, $lpId, ['pid' => 'p-1', 'name' => '', 'geburtsdatum' => '1990-01-01', 'email' => 'lea@example.org'], true, 'anna');
$lpEin = Einladungen::eins($lpNeu['id']);
check($lpNeu['code'] === '' && $lpEin['geburtsdatum'] === '' && $lpEin['pid'] === '' && $lpEin['name'] === 'lea@example.org' && $lpEin['email'] === 'lea@example.org', 'Lehrpraxis: nur die E-Mail-Adresse gespeichert');
$fbOffen = static fn(array $e): array => Umschlag::oeffnen((new ReflectionMethod(Einladungen::class, 'fuerBriefkasten'))->invoke(null, $k, $e, 'Praxis')['inhalt']['paket'], Einladungen::anhang($k, $e), $e['id'], $e['geburtsdatum'])['bogen'];
$lpFb = $fbOffen($lpEin);
check(($lpFb['ohne_geb'] ?? null) === true, 'Briefkasten bekommt „ohne Geburtsdatum“');
check(!isset($lpFb['anrede']) && !isset($lpEin['bogen']['anrede']), 'Lehrpraxis siezt ohne die Einstellung weiter');
// Anrede „du“: bleibt beim Prüfen, geht an den Briefkasten und in E-Mail und SMS; andere Werte gelten als „Sie“
$duBogen = Boegen::pruefen($lpMuster + ['anrede' => 'du']);
check($duBogen['anrede'] === 'du' && Boegen::fuerBriefkasten($duBogen)['anrede'] === 'du' && !isset(Boegen::pruefen(['anrede' => 'ihr'] + $lpMuster)['anrede']), 'Anrede „du“ gespeichert und weitergegeben');
$duId = Boegen::speichern(0, 'Anmeldung zur Lehrpraxis', 'Test', true, $lpMuster + ['anrede' => 'du'], 'anna');
$duEin = Einladungen::eins(Einladungen::anlegen($k, $duId, ['name' => '', 'email' => 'lea@example.org', 'telefon' => '0151 00000003'], false, 'anna')['id']);
check($fbOffen($duEin)['anrede'] === 'du', 'Einladung duzt am Handy');
$anrede = static function (array $e) use ($k, $dir): string {
    array_map('unlink', glob("$dir/ausgang/*.json"));
    Einladungen::verschicken($k, $e, ['sms', 'email'], '', 'Praxis Dr. Beispiel');
    return implode("\n", array_map(static function ($f) { $j = json_decode((string)file_get_contents($f), true); return implode("\n", array_filter($j, 'is_string')); }, glob("$dir/ausgang/*.json")));
};
$sieForm = '/\b(Sie|Ihr|Ihre[mnrs]?|Ihnen)\b/u';
$duText = str_replace($k->signatur(), '', $anrede($duEin));      // die Signatur gehört der Praxis (Praxis → Texte und Signatur)
check(str_contains($duText, 'Bitte fülle den Fragebogen aus') && str_contains($duText, 'Deine Angaben werden') && !preg_match($sieForm, $duText), 'E-Mail und SMS in Du-Form: ' . $duText);
check(preg_match($sieForm, $anrede(['telefon' => '0151 00000003'] + $lpEin)) === 1, 'ohne die Einstellung siezen E-Mail und SMS weiter');
// Jedes feste Wort mit Anrede hat eine Du-Fassung, und die Seite benutzt sie nur auf Deutsch
$duJs = json_decode((string)shell_exec('node -e ' . escapeshellarg('const f = require(process.argv[1]), sie = /(^|[^A-Za-zÄÖÜäöüß])(Sie|Ihr|Ihre[mnrs]?|Ihnen)(?![a-zäöüß])/; f.anredeSetzen({anrede: "du"});'
    . 'const o = {fehlt: Object.keys(f.WOERTER.de).filter(k => sie.test(f.t(k))), fremd: Object.keys(f.DUWOERTER).filter(k => !(k in f.WOERTER.de)), du: f.t("pruefen")};'
    . 'f.sprachSetzen("en"); o.en = f.t("pruefen"); f.sprachSetzen("de"); f.anredeSetzen({}); o.sie = f.t("pruefen"); process.stdout.write(JSON.stringify(o));') . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js')), true);
check($duJs['fehlt'] === [] && $duJs['fremd'] === [] && $duJs['du'] === 'Bitte prüfe deine Angaben' && !str_contains($duJs['en'], 'deine') && $duJs['sie'] === 'Bitte prüfen Sie Ihre Angaben', 'Du-Fassung der festen Hinweise: ' . json_encode($duJs, JSON_UNESCAPED_UNICODE));
$normal = Einladungen::eins(Einladungen::anlegen($k, $zweit, $patient, false, 'anna')['id']);
check(!isset($fbOffen($normal)['ohne_geb']), 'sonst fragt der Briefkasten weiter nach dem Geburtsdatum');
check($wirft(fn() => \PraxisherzFragebogen\Tablets::schicken($k, 'gibt-es-nicht', $lpEin), 'nicht ans Tablet'), 'Tablet ohne Geburtsdatum abgelehnt');
// Antwort ohne Geburtsdatum: gleich an Personal, mit Name und Anschrift aus dem Bogen
$lpAnt = ['lpname' => 'Lea Marie Probe', 'lpadr' => "Musterweg 1\n12345 Beispielstadt", 'lpart' => 0, 'lpuni' => 'Universität Beispielstadt', 'lptel' => '0151 00000003', 'lpmail' => 'lea@example.org', 'lpwochen' => [1]];
(new ReflectionMethod(Einladungen::class, 'uebernehmen'))->invoke(null, $k, $lpEin, ['id' => $lpEin['id'], 'antworten' => $lpAnt, 'geburtsdatum' => ''], time());
$lpDatei = glob("$lpDir/anmeldung/*.json");
$lpJ = $lpDatei ? json_decode(file_get_contents($lpDatei[0]), true) : [];
check(count($lpDatei) === 1 && $lpJ['name'] === 'Lea Marie Probe' && $lpJ['adresse'] === "Musterweg 1\n12345 Beispielstadt" && $lpJ['art'] === 'block' && $lpJ['wochen'] === ['2027-03-08'], 'Anmeldung ohne Geburtsdatum an Personal: ' . json_encode($lpJ, JSON_UNESCAPED_UNICODE));
check(Einladungen::eins($lpEin['id'])['name'] === 'Lea Marie Probe' && (int)Einladungen::eins($lpEin['id'])['geb_ok'] === -1, 'Name aus dem Bogen in der Liste');
// Kopie hier: 30 Tage nach der Übergabe weg, aber nie, solange Personal sie nicht abgeholt hat oder fehlt; andere Bögen bleiben
$lpL = \PraxisherzFragebogen\Lehranmeldung::class;
$lpDa = static fn(): bool => Einladungen::eins($lpEin['id']) !== null;
$lpTage = static fn(int $t): int => time() + $t * 86400;
$lpZahl = static fn(): int => (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
check($lpL::aufraeumen($lpTage(40)) === 0 && $lpDa(), 'Anmeldung noch nicht abgeholt: Kopie bleibt');
unlink($lpDatei[0]);
check($lpL::aufraeumen($lpTage(29)) === 0 && $lpDa(), 'vor 30 Tagen bleibt die Kopie');
rename("$lpDir", "$lpDir-weg");
check($lpL::aufraeumen($lpTage(400)) === 0 && $lpDa(), 'ohne Modul Personal bleibt der Bogen');
rename("$lpDir-weg", "$lpDir");
$lpMerk = Speicher::wert('lehr_uebergeben');
Speicher::setzen('lehr_uebergeben', '');
check($lpL::aufraeumen($lpTage(364)) === 0 && $lpDa(), 'ohne vermerkte Übergabe erst nach einem Jahr');
Speicher::setzen('lehr_uebergeben', $lpMerk);
$lpVor = $lpZahl();
check($lpL::aufraeumen($lpTage(31)) === 1 && !$lpDa() && $lpZahl() === $lpVor - 1 && !str_contains(Speicher::wert('lehr_uebergeben'), $lpEin['id']), 'nach 30 Tagen gelöscht, sonst nichts');
exec('rm -r ' . escapeshellarg($lpDir));
\PraxisherzFragebogen\Lehranmeldung::$heute = null;

// ---- Verzeichnis der Basis: Wahl und Einwilligung melden, angeforderte Fragebögen zur Einwilligung schicken ----
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$Z = \PraxisherzFragebogen\Zentral::class;
$V = \Praxisherz\Core\Verzeichnis::class;
$ewId = $Z::bogenId();
$ewB = Boegen::eins($ewId);
check($ewId > 0 && $ewB['aktiv'] && $ewB['titel'] === 'Versand und Einwilligung' && $Z::istEinwilligung($ewB['daten']), 'Muster „Versand und Einwilligung“ eingeschaltet und gefunden');
// Muster aus- und ein eigener Bogen dieser Art eingeschaltet (z. B. importiert): der eigene wird genommen; ohne ihn bleibt es beim Muster
$ewKopie = Boegen::kopieren($ewId, 'Test');
Boegen::einschalten($ewId, false, 'Test');
check($Z::bogenId() === $ewId, 'eigener Bogen noch ausgeschaltet');
Boegen::einschalten($ewKopie, true, 'Test');
check($Z::bogenId() === $ewKopie, 'eigener eingeschalteter Bogen zur Einwilligung gefunden');
Boegen::einschalten($ewId, true, 'Test');
check($Z::bogenId() === $ewId, 'eingeschaltetes Muster geht vor');
Boegen::einschalten($ewKopie, false, 'Test');
check(!isset(array_values(array_filter(Boegen::fuerBriefkasten($ewB['daten'])['bausteine'], fn($b) => $b['id'] === 'einw'))[0]['einwilligung']), 'Bedeutung geht nicht an den Briefkasten');
foreach (['rgversand', 'privat'] as $mu) {
    $ids = array_column(json_decode((string)file_get_contents(dirname(__DIR__) . "/muster/$mu.json"), true)['daten']['bausteine'], 'id');
    check(in_array('dokversand', $ids, true) && in_array('einw', $ids, true) && array_search('einw', $ids, true) < array_search('unterschrift', $ids, true), "Muster $mu fragt Dokumente und Einwilligung vor der Unterschrift");
}
$ewE = ['id' => 'ew-einladung-1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'telefon' => '', 'email' => '', 'bogen' => $ewB['daten']];
$ewA = ['rgversand' => 0, 'dokversand' => 0, 'ewmail' => 'max@example.org', 'ewhandy' => '0170 1234567', 'einw' => 0, 'unterschrift' => 'data:image/png;base64,AAAA'];
check($Z::wahl($ewE, ['antworten' => $ewA]) === ['rechnung' => 'mail', 'passwort' => 'sms', 'dokumente' => 'mail', 'einwilligung' => 'ja', 'geprueft' => true, 'email' => 'max@example.org', 'handy' => '0170 1234567'],
    'Wahl aus dem Bogen: ' . json_encode($Z::wahl($ewE, ['antworten' => $ewA])));
check(!isset($Z::wahl($ewE, ['antworten' => ['unterschrift' => ''] + $ewA])['einwilligung']) && $Z::wahl($ewE, ['antworten' => ['einw' => 1] + $ewA])['einwilligung'] === 'nein', 'Ja nur mit Unterschrift');
check($Z::wahl($ewE, ['antworten' => ['ewmail' => 'x@example.org']]) === ['geprueft' => true, 'email' => 'x@example.org'], 'ohne Wahl nur Kontakt und „geprüft“');
// „Geprüft“ nur, wenn der Patient beide Fragen wirklich gesehen hat (Muster „Rechnungsversand“: Brief gewählt, E-Mail und Handy ausgeblendet)
$rvE = ['bogen' => Boegen::pruefen(Muster::alle()['rgversand'])] + $ewE;
check(!isset($Z::wahl($rvE, ['antworten' => ['rgversand' => 3]])['geprueft']), 'ausgeblendete Fragen zählen nicht: ' . json_encode($Z::wahl($rvE, ['antworten' => ['rgversand' => 3]])));
// SMS und Erinnerungen wie E-Mail: „Ja“ nur mit Unterschrift, „Nein“ immer; Aufnahmebögen melden Versicherung und „geprüft“, nie die Nummer des Notfallkontakts
foreach (['aufnahme' => 'gesetzlich', 'aufnahmelang' => 'gesetzlich', 'privat' => 'privat'] as $mu => $vers) {
    $m = Boegen::pruefen(Muster::alle()[$mu]);
    $n = array_column($m['bausteine'], null, 'id');
    check([$n['einw']['frage'], $n['einwsms']['frage'], $n['einwerin']['frage']] === array_values(\PraxisherzDaten::FRAGEN) && $n['einwsms']['einwilligung_sms'] === ['ja', 'nein'] && $n['einwerin']['einwilligung_erinnerung'] === ['ja', 'nein']
        && !isset($n['erinnerung']) && end($m['bausteine'])['typ'] === 'unterschrift' && $m['versicherung'] === $vers && !$Z::istEinwilligung($m), "Muster $mu: drei Fragen im Wortlaut der Basis vor der Unterschrift, für $vers");
    $fb = json_encode(Boegen::fuerBriefkasten($m));
    check(!str_contains($fb, 'einwilligung_') && !str_contains($fb, '"versicherung":'), "Muster $mu: Bedeutung und Versicherung gehen nicht an den Briefkasten");
}
$auE = ['bogen' => Boegen::pruefen(Muster::alle()['aufnahmelang'])] + $ewE;
$auA = ['baszr34t' => '030 123456', 'notfalltel' => '0171 1111111', 'einw' => 1, 'einwsms' => 0, 'einwerin' => 0];
check($Z::wahl($auE, ['antworten' => $auA]) === ['einwilligung' => 'nein', 'geprueft' => true, 'versicherung' => 'gesetzlich'], 'Notfallnummer und Festnetz nie als Handy, „Ja“ ohne Unterschrift nicht: ' . json_encode($Z::wahl($auE, ['antworten' => $auA])));
$au2 = $Z::wahl($auE, ['antworten' => ['baszr34t' => '0170 2222222', 'unterschrift' => 'x'] + $auA]);
check($au2['einwilligung_sms'] === 'ja' && $au2['einwilligung_erinnerung'] === 'ja' && $au2['einwilligung'] === 'nein' && $au2['handy'] === '0170 2222222', 'mit Unterschrift, eigene Nummer: ' . json_encode($au2));
check(Einladungen::kontakt($auE, ['antworten' => ['notfalltel' => '0171 1111111']])['telefon'] === '', 'Notfallnummer auch nicht nach T2med');
foreach ([['id' => 'x', 'frage' => 'Telefonnummer dieser Person'], ['id' => 'x', 'frage' => 'Telefon', 'kurz' => 'Betreuerin Tel'], ['id' => 'notfalltel', 'frage' => 'Telefon']] as $b) check(Boegen::fremderKontakt($b), 'andere Person: ' . json_encode($b, JSON_UNESCAPED_UNICODE));
check(!Boegen::fremderKontakt(['id' => 'tel', 'frage' => 'Ihre Handynummer', 'hilfe' => 'auch für den Notfall']), 'Hinweistext zählt nicht');
// Für wen: ausdrücklich „Alle“ geht vor dem Muster, ohne Angabe gilt das Muster; die Einladung trägt es mit
check(Boegen::versicherung(['muster' => 'privat', 'daten' => []]) === 'privat' && Boegen::versicherung(['muster' => 'privat', 'daten' => ['versicherung' => '']]) === '' && Boegen::versicherung(['muster' => '', 'daten' => []]) === null
    && Boegen::versicherung(['muster' => 'vertretung', 'daten' => []]) === null && !isset(Boegen::pruefen(['versicherung' => '-', 'bausteine' => [['typ' => 'text', 'frage' => 'x']]])['versicherung']), 'für wen der Bogen ist');
$alt = $aufnahme['daten']; unset($alt['versicherung']);
Speicher::pdo()->prepare('UPDATE boegen SET daten = ? WHERE id = ?')->execute([json_encode($alt), $aufnahme['id']]);
$vE = Einladungen::eins(Einladungen::anlegen($k, $aufnahme['id'], ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01'], false, 'anna')['id']);
check($vE['bogen']['versicherung'] === 'gesetzlich', 'älterer Aufnahmebogen ohne Angabe: Einladung trägt „gesetzlich“');
Einladungen::zurueckziehen($vE['id']);
$ewDir = sys_get_temp_dir() . '/fb-zentral-' . bin2hex(random_bytes(4));
mkdir("$ewDir/spool", 0770, true);
$V::$ordner = "$ewDir/patienten"; $V::$meldungen = "$ewDir/spool"; $V::$nurLesen = false; $V::zuruecksetzen();
$ewRid = $V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'email' => 'max@example.org', 'geschlecht' => 'male'], 'patient', 'Test');
$ewOhne = $V::speichern(0, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => ['0151 2345678'], 'geschlecht' => 'female'], 'patient', 'Test');
$V::anfordern($ewRid, 'Carla', time() - 60); $V::anfordern($ewOhne, 'Carla', time() - 60);
$V::zuruecksetzen();
\PraxisherzPatienten::$ordner = "$ewDir/patienten"; \PraxisherzPatienten::$meldungen = "$ewDir/spool";
// Vorbelegung beim Schicken: Handynummer und E-Mail aus dem Verzeichnis (Nummer, sonst Name + Geburtsdatum; Festnetz nie)
check($Z::kontakt('4711', '', '') === ['telefon' => '', 'email' => 'max@example.org', 'versicherung' => '', 'geschlecht' => 'm'] && $Z::kontakt('004712', 'egal', '') === ['telefon' => '+491512345678', 'email' => '', 'versicherung' => '', 'geschlecht' => ''], 'Kontakt über die Patientennummer');
check($Z::kontakt('', 'Erika Musterfrau', '1985-05-12')['telefon'] === '+491512345678' && $Z::kontakt('', 'Musterfrau Erika', '1985-05-12')['telefon'] === '+491512345678', 'Kontakt über Name und Geburtsdatum');
check($Z::kontakt('', 'Erika Musterfrau', '1985-05-13') === ['telefon' => '', 'email' => '', 'versicherung' => '', 'geschlecht' => ''] && $Z::kontakt('9999', '', '') === ['telefon' => '', 'email' => '', 'versicherung' => '', 'geschlecht' => ''] && $Z::kontakt("47'11", '', '') === ['telefon' => '', 'email' => '', 'versicherung' => '', 'geschlecht' => ''], 'unbekannt oder ungültig: nichts');
// Geschlecht: nur bei einem sicheren Treffer (Nummer und Geburtsdatum bzw. Name und Geburtsdatum)
check($Z::kontakt('4711', 'Max Mustermann', '1970-04-01')['geschlecht'] === 'm' && $Z::kontakt('', 'Musterfrau Erika', '1985-05-12')['geschlecht'] === 'w'
    && $Z::geschlecht('4711', 'Max Mustermann', '1971-04-01') === '' && $Z::geschlecht('', 'Eva Musterfrau', '1985-05-12') === '', 'Geschlecht aus dem Verzeichnis');
$vorher = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
check($Z::auftraege($k, 'Praxis Dr. Beispiel') === 2 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn() === $vorher + 2, 'beide angeforderten Fragebögen angelegt und geschickt');
$ewNeu = Speicher::pdo()->query("SELECT * FROM einladungen ORDER BY erstellt DESC, rowid DESC LIMIT 2")->fetchAll();
$wege = array_column($ewNeu, 'wege', 'email');
check(array_column($ewNeu, 'geschlecht', 'name') == ['Max Mustermann' => 'm', 'Erika Musterfrau' => 'w'], 'angeforderter Bogen kennt das Geschlecht');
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
Speicher::pdo()->exec('UPDATE einladungen SET zentral_offen = 0');      // Bögen der Tests oben (dort gab es keinen Meldeordner)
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
// ---- Schon Festgelegtes nur bestätigen (Bekannt): Stand aus dem Verzeichnis in der Einladung, Paket, Abgleich beim Abholen ----
$alsBekannt = static function (callable $f) use ($V, $ewDir): mixed {
    $V::$ordner = "$ewDir/patienten"; $V::$meldungen = "$ewDir/spool"; $V::$nurLesen = false; $V::$besitzerVon = static fn() => 'fragebogen'; $V::zuruecksetzen();
    try { return $f(); } finally { $V::$nurLesen = true; $V::$besitzerVon = null; $V::zuruecksetzen(); }
};
// herkunft leeren: sonst gilt der nachgestellte Stand als eben erst eingetragen, und in derselben Sekunde geht ein „Nein“ vor
$bkStand = static fn(array $w) => $alsBekannt(static function () use ($w, $ewDir) { $db = new PDO("sqlite:$ewDir/patienten/patienten.sqlite"); $db->prepare('UPDATE patienten SET ' . implode(' = ?, ', array_keys($w)) . " = ?, herkunft = '' WHERE nummer = '4711'")->execute(array_values($w)); });
$bkFelder = static function (string $id): array { $o = []; foreach (Einladungen::eins($id)['bogen']['bausteine'] as $b) if (isset($b['bekannt'])) $o[$b['id']] = [$b['bekannt'], $b['thema'] ?? '']; return $o; };
$bkMax = ['nummer' => '4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01'];
$bkAnlegen = static fn(array $wen = [], int|array|null $bogen = null) => Einladungen::anlegen($k, $bogen ?? $ewB['id'], $wen + $bkMax, false, 'anna')['id'];
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'einw_zeit' => time() - 86400, 'einw_sms' => 'ja', 'einw_sms_quelle' => 'hand', 'einw_erinnerung' => 'nein', 'einw_erinnerung_quelle' => 'hand', 'rechnung' => 'mail', 'passwort' => 'sms']);
$bkId = $bkAnlegen();
check($bkFelder($bkId) === ['rgversand' => [0, 'rechnung'], 'einw' => [0, 'email']], 'Einwilligung und Rechnungsweg als bekannt gekennzeichnet: ' . json_encode($bkFelder($bkId)));
$bkFb = Boegen::fuerBriefkasten(Einladungen::eins($bkId)['bogen']);
$bkRoh = (string)json_encode($bkFb, JSON_UNESCAPED_UNICODE);
check(str_contains($bkRoh, '"bekannt":0') && !str_contains($bkRoh, 'Mustermann') && !str_contains($bkRoh, 'max@') && !str_contains($bkRoh, '4711') && !str_contains($bkRoh, '1701234567') && !str_contains($bkRoh, 'muendlich') && !str_contains($bkRoh, '"versand"')
    && !str_contains($bkRoh, '"einwilligung"'), 'an den Briefkasten geht nur die Nummer der Antwort');
check(!isset(array_column(Boegen::pruefen(Einladungen::eins($bkId)['bogen'])['bausteine'], null, 'id')['einw']['bekannt']), 'eingelesene Bögen können keinen Stand mitbringen');
check($bkFelder($bkAnlegen(['nummer' => ''])) !== [] && $bkFelder($bkAnlegen(['nummer' => '', 'geburtsdatum' => '1970-04-02'])) === [] && $bkFelder($bkAnlegen(['geburtsdatum' => '1970-04-02'])) === [] && $bkFelder($bkAnlegen(['nummer' => '9999'])) === []
    && $bkFelder($bkAnlegen(['nummer' => '', 'name' => 'Moritz Mustermann'])) === [], 'nur ein sicherer Treffer');
$bkZwilling = $alsBekannt(static fn() => $V::speichern(0, ['nummer' => '4799', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970'], 'patient', 'Test'));
check($bkFelder($bkAnlegen(['nummer' => ''])) === [] && $bkFelder($bkAnlegen()) !== [], 'Namensvetter mit gleichem Geburtsdatum: nur über die Patientennummer');
$alsBekannt(static function () use ($ewDir) { (new PDO("sqlite:$ewDir/patienten/patienten.sqlite"))->exec("DELETE FROM patienten WHERE nummer = '4799'"); });
foreach ([['mail', 'geb', 1], ['mail', '', null], ['post', 'sms', 2], ['postdup', '', 3], ['', '', null]] as [$r, $pw, $soll]) {
    $bkStand(['rechnung' => $r, 'passwort' => $pw]);
    check(($bkFelder($bkAnlegen())['rgversand'][0] ?? null) === $soll, "Rechnungsweg $r/$pw: genau eine passende Antwort");
}
$bkStand(['rechnung' => 'mail', 'passwort' => 'sms', 'einw' => 'nein']);
check(!isset($bkFelder($bkAnlegen())['einw']), '„nein“ bleibt eine normale Frage');
$bkStand(['einw' => 'geschickt']);
check(!isset($bkFelder($bkAnlegen())['einw']), '„geschickt“ bleibt eine normale Frage');
$bkStand(['einw' => 'ja']);
$bkZwei = Boegen::speichern(0, 'Zwei gleiche Antworten', '', true, Boegen::pruefen(['bausteine' => [
    ['id' => 'v', 'typ' => 'auswahl', 'frage' => 'Rechnungen?', 'optionen' => [['text' => 'A'], ['text' => 'B']], 'versand' => ['emailsms', 'emailsms']],
    ['id' => 'e', 'typ' => 'auswahl', 'frage' => 'E-Mail und SMS?', 'optionen' => [['text' => 'Ja'], ['text' => 'Nein']], 'einwilligung' => ['ja', 'nein'], 'einwilligung_sms' => ['ja', 'nein']],
    ['id' => 'f', 'typ' => 'auswahl', 'frage' => 'E-Mail und Erinnerung?', 'optionen' => [['text' => 'Ja'], ['text' => 'Nein']], 'einwilligung' => ['ja', 'nein'], 'einwilligung_erinnerung' => ['ja', 'nein']]]]), 'Test');
check($bkFelder($bkAnlegen([], $bkZwei)) === ['e' => [0, 'email sms']], 'zwei passende Antworten oder nur eine von zwei Zustimmungen: normale Frage: ' . json_encode($bkFelder($bkAnlegen([], $bkZwei))));

/** Ausgefüllt über den echten Briefkasten; liefert Einladung und Inhalt. */
$bkHin = static function (string $id, array $antworten, ?array $nur, string $geb = '1970-04-01', ?callable $dazwischen = null) use ($k, $url, $repo): array {
    Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
    [, $auf] = bk($url, "/f/$id/oeffnen", ['code' => '']);
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $id, 'geburtsdatum' => $geb, 'sprache' => 'de', 'antworten' => $antworten] + ($nur === null ? [] : ['bestaetigt' => $nur]), $auf['schluessel'], $id);
    $sp = bk($url, "/f/$id/senden", ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 10);
    check($sp[0] === 200, 'gesendet: ' . json_encode($sp));
    if ($dazwischen) $dazwischen();
    Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
    $e = Einladungen::eins($id);
    return [$e, Einladungen::antworten($k, $e), $auf];
};
$bild = imagecreatetruecolor(40, 20); ob_start(); imagepng($bild); $bkPng = 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
$bkA = ['rgversand' => 0, 'dokversand' => 0, 'ewmail' => 'max@example.org', 'ewhandy' => '0170 1234567', 'einw' => 0, 'unterschrift' => $bkPng];
$bkAnsicht = static function (array $e, array $in): string { $m = new ReflectionMethod(\PraxisherzFragebogen\Ansicht::class, 'antworten'); return (string)$m->invoke(null, $e, $in); };
// Unverändert bestätigt und unterschrieben: aus der mündlichen Zustimmung wird eine schriftliche
[$e, $in, $auf] = $bkHin($bkAnlegen(), $bkA, ['rgversand', 'einw', 'dokversand', 'gibtsnicht']);
check(($auf['bogen']['bausteine'][array_search('einw', array_column($auf['bogen']['bausteine'], 'id'), true)]['bekannt'] ?? null) === 0, 'der Briefkasten reicht den Stand durch');
check(($in['bestaetigt'] ?? null) === ['rgversand', 'einw'] && !isset($in['ueberholt']), 'nur Fragen mit gezeigtem Stand gelten als bestätigt: ' . json_encode($in['bestaetigt'] ?? null));
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check($V::einwilligungen($V::eintrag($ewRid))['email']['schriftlich'] === true, 'bestätigt und unterschrieben: schriftlich');
check(str_contains($bkAnsicht($e, $in), 'Ja, ich willige ein (bestätigt)') && str_contains(Boegen::akteText($e['bogen'], $in, 'T'), '(bestätigt)'), 'Ansicht und Akte nennen die Bestätigung');
check(\PraxisherzFragebogen\Bekannt::hinweis($e, $in) === '', 'kein Hinweis ohne Abweichung');
$pdfText = static function (string $pdf) use ($dir): string { file_put_contents("$dir/bekannt.pdf", $pdf); return (string)shell_exec('pdftotext -layout ' . escapeshellarg("$dir/bekannt.pdf") . ' -'); };
if (trim((string)shell_exec('command -v pdftotext')) !== '') check(str_contains($pdfText(\PraxisherzFragebogen\Pdf::fragebogen($e, $in, 'Praxis')), 'Ja, ich willige ein (bestätigt)'), 'PDF nennt die Bestätigung');
// Zwischen Ausfüllen und Abholen widerrufen bzw. geändert: das Verzeichnis geht vor, sichtbar vermerkt
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
[$e, $in] = $bkHin($bkAnlegen(), $bkA, ['rgversand', 'einw'], '1970-04-01', fn() => $bkStand(['einw' => 'nein', 'einw_quelle' => 'hand', 'einw_zeit' => 1, 'rechnung' => 'post']));
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
$ewP = $V::eintrag($ewRid);
check($ewP['einw'] === 'nein' && $ewP['rechnung'] === 'post' && array_keys($in['ueberholt'] ?? []) === ['rgversand', 'einw'], 'Widerruf geht vor: ' . json_encode([$ewP['einw'], $ewP['rechnung'], $in['ueberholt'] ?? null], JSON_UNESCAPED_UNICODE));
check(str_contains(\PraxisherzFragebogen\Bekannt::hinweis($e, $in), 'abgelehnt') && str_contains($bkAnsicht($e, $in), 'nicht übernommen: im Verzeichnis steht inzwischen: Brief') && str_contains(Boegen::akteText($e['bogen'], $in, 'T'), 'nicht übernommen')
    && \PraxisherzFragebogen\Rechnungsversand::text($e, $in) === '', 'in Ansicht und Akte vermerkt, keine Wahl für die Kasse');
// Bewusst beantwortet (oder älterer Briefkasten ohne das Feld) gilt wie bisher
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
[$e, $in] = $bkHin($bkAnlegen(), $bkA, null, '1970-04-01', fn() => $bkStand(['einw' => 'nein', 'einw_quelle' => 'hand', 'einw_zeit' => 1, 'rechnung' => 'post']));
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check(!isset($in['bestaetigt']) && $V::eintrag($ewRid)['einw'] === 'ja' && $V::eintrag($ewRid)['rechnung'] === 'mail' && !str_contains($bkAnsicht($e, $in), 'bestätigt'), 'bewusst beantwortet gilt wie bisher');
[$e, $in] = $bkHin($bkAnlegen(), ['einw' => 1, 'rgversand' => 2] + $bkA, ['einw', 'rgversand']);
check(!isset($in['bestaetigt']) && $Z::wahl($e, $in)['einwilligung'] === 'nein', 'geänderte Antwort zählt nie als bloße Bestätigung');
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
// Falsches Geburtsdatum: erst die Freigabe meldet, dann mit dem Stand von diesem Tag
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
[$e, $in] = $bkHin($bkAnlegen(), $bkA, ['rgversand', 'einw'], '1970-04-02');
check((int)$e['geb_ok'] === 0 && !isset($in['ueberholt']), 'falsches Geburtsdatum: noch nichts gemeldet');
$bkStand(['einw' => 'nein']);
$in = \PraxisherzFragebogen\Bekannt::auffrischen($k, $e, $in);
check(isset($in['ueberholt']['einw']) && !isset($in['ueberholt']['rgversand']) && Einladungen::antworten($k, Einladungen::eins($e['id']))['ueberholt'] === $in['ueberholt'] && !isset($Z::wahl($e, $in)['einwilligung']), 'vor der Freigabe neu geprüft und gespeichert');
\PraxisherzPatienten::$ordner = "$ewDir/gibtsnicht";
$bkP = \PraxisherzFragebogen\Bekannt::pruefen($e, $in);
check(($bkP['ungeprueft'] ?? null) === ['rgversand', 'einw'] && !isset($bkP['ueberholt']) && !isset($Z::wahl($e, $bkP)['einwilligung']) && !str_contains(\PraxisherzFragebogen\Bekannt::hinweis($e, $bkP), 'gilt nicht mehr'), 'ohne Verzeichnis zählt eine bloße Bestätigung noch nicht');
\PraxisherzPatienten::$ordner = "$ewDir/patienten"; $V::zuruecksetzen();
// Verzeichnis beim Abholen nicht lesbar (fehlt bzw. nach einem Update noch nicht umgestellt): Bestätigung und Unterschrift werden nachgeholt
$bkVersion = static fn(int $n) => (new PDO("sqlite:$ewDir/patienten/patienten.sqlite"))->exec("PRAGMA user_version = $n");
$bkKasse = "$dir/bk-kasse"; $bkAltKasse = \PraxisherzFragebogen\Rechnungsversand::$austausch;
if (!is_dir($bkKasse)) mkdir($bkKasse);
\PraxisherzFragebogen\Rechnungsversand::$austausch = $bkKasse;
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
$bkId = $bkAnlegen();
[$e, $in] = $bkHin($bkId, $bkA, ['rgversand', 'einw'], '1970-04-01', function () use ($bkVersion, $V): void { $bkVersion($V::FASSUNG - 1); $V::zuruecksetzen(); });
check(($in['ungeprueft'] ?? null) === ['rgversand', 'einw'] && (int)Einladungen::eins($bkId)['zentral_offen'] === 1 && !glob("$ewDir/spool/*.json") && !glob("$bkKasse/versand/*.json") && str_contains($bkAnsicht($e, $in), 'noch nicht übernommen')
    && str_contains(\PraxisherzFragebogen\Bekannt::hinweis($e, $in), 'von selbst nachgeholt'), 'nicht lesbar: gemerkt statt verloren: ' . json_encode($in['ungeprueft'] ?? null));
check($Z::nachholen($k) === 0 && (int)Einladungen::eins($bkId)['zentral_offen'] === 1, 'bleibt gemerkt, solange es nicht geht');
$bkVersion($V::FASSUNG); $V::zuruecksetzen();
check($Z::nachholen($k) === 1 && (int)Einladungen::eins($bkId)['zentral_offen'] === 0 && count(glob("$bkKasse/versand/*.json") ?: []) === 1, 'nachgeholt, auch für die Kasse');
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
$in = Einladungen::antworten($k, Einladungen::eins($bkId));
check($V::einwilligungen($V::eintrag($ewRid))['email']['schriftlich'] && !isset($in['ungeprueft']) && !isset($in['ueberholt']), 'die Unterschrift macht die Zustimmung schriftlich');
\PraxisherzFragebogen\Rechnungsversand::$austausch = $bkAltKasse;
// Später widerrufen und noch einmal weitergegeben: keine Meldung, aber der Bogen behält den Nachweis von damals
$bkStand(['einw' => 'nein', 'rechnung' => 'post']);
$bkP = \PraxisherzFragebogen\Bekannt::auffrischen($k, $e, $in, true);
check(isset($bkP['ueberholt']['einw']) && !isset($Z::wahl($e, $bkP)['einwilligung']) && Einladungen::antworten($k, Einladungen::eins($bkId)) === $in, 'erneutes Melden ändert den Vermerk am Bogen nicht');
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
check(isset(\PraxisherzFragebogen\Bekannt::auffrischen($k, $e, $bkP, true)['ueberholt']['einw']), 'einmal Überholtes lebt nicht wieder auf');
// ---- Gespeichertes nur an einen beim Patienten hinterlegten Kontakt ----
$hiE = $V::eintrag($ewRid);
check($hiE['email'] === 'max@example.org' && $hiE['handy'] === '+491701234567', 'Ausgangslage: Handynummer und E-Mail stehen im Verzeichnis');
$hi = static fn(string $tel, string $mail = '', string $nr = '4711', array $eigene = []): ?bool => Zentral::hinterlegt($nr, 'Max Mustermann', '1970-04-01', $tel, $mail, $eigene);
check($hi('') === true && $hi('0170/123 45 67') === true && $hi('+49 170 1234567', 'MAX@example.org') === true, 'hinterlegt, gleich in welcher Schreibweise');
check($hi('0170 9999999') === false && $hi('0170 1234567', 'fremd@example.org') === false && $hi('0170 9999999', 'max@example.org') === false, 'eine nicht hinterlegte Angabe genügt');
check($hi('0170 9999999', '', '4711', ['telefon' => '01709999999']) === true && $hi('0170 9999999', '', '9999') === false && Zentral::hinterlegt('9999', 'Udo Unbekannt', '1970-04-01', '0170 9999999', '') === null, 'Kontakt aus T2med zählt; unbekannter Patient: nichts zu vergleichen');
$bkVersion($V::FASSUNG - 1); $V::zuruecksetzen();
check($hi('0170 1234567') === false, 'Verzeichnis gerade nicht lesbar: im Zweifel wie nicht hinterlegt');
$bkVersion($V::FASSUNG); $V::zuruecksetzen();
$bkStand(['versicherung' => 'privat']);
$hiVers = Boegen::speichern(0, 'Bogen mit Versicherung', '', true, Boegen::pruefen(['bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'Für alle'], ['id' => 'p', 'typ' => 'text', 'frage' => 'Nur privat', 'nur' => ['versicherung' => ['privat']]]]]), 'Test');
$hiWeg = static fn(string $v, bool $selbst = false): array => ['wege' => [$hiVers => ['versicherung' => $v, 'vertretung' => false, 'selbst' => $selbst]]];
$hiFremd = ['telefon' => '0170 9999999'];
foreach ([[$ewB['id'], []], [$hiVers, $hiWeg('')], [$hiVers, $hiWeg('privat')]] as [$hiB, $hiW]) {
    // Unbekannter mit denselben Angaben und ohne Wahl im Formular (sie stammte aus dem Verzeichnis)
    $hiUnbekannt = Einladungen::eins($bkAnlegen(['nummer' => '9999', 'name' => 'Udo Unbekannt', 'telefon' => '0170 9999999'] + ($hiB === $hiVers ? $hiWeg('') : []), $hiB))['bogen'];
    $hiGleich = Einladungen::eins($bkAnlegen($hiFremd + $hiW, $hiB));
    check($hiGleich['bogen'] === $hiUnbekannt && FesteLinks::fremdesZiel($hiGleich) && !FesteLinks::zeigtBekanntes($hiGleich), 'nicht hinterlegte Nummer: derselbe Bogen wie für Unbekannte');
    $hiEigen = Einladungen::eins($bkAnlegen(['telefon' => '0170 1234567'] + $hiW, $hiB));
    check($hiEigen['bogen'] !== $hiUnbekannt && FesteLinks::zeigtBekanntes($hiEigen) && !FesteLinks::ohneKontakt($hiEigen), 'hinterlegte Nummer: mit dem bekannten Stand');
}
check(Einladungen::eins($bkAnlegen($hiFremd + $hiWeg('privat', true), $hiVers))['bogen']['weg']['versicherung'] === 'privat', 'von Hand gewählte Versicherung gilt weiter');
// Schon angelegt und dann an eine andere Nummer: nicht mit bekanntem Stand
$hiId = $bkAnlegen();
Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
check($wirft(fn() => Einladungen::angabeNachtragen($hiId, 'sms', '0170 9999999'), 'neuen schicken') && Einladungen::eins($hiId)['telefon'] === '', 'Bogen mit bekanntem Stand geht nicht an eine fremde Nummer');
Einladungen::angabeNachtragen($hiId, 'sms', '0170 1234567');
check(Einladungen::eins($hiId)['telefon'] !== '' && !FesteLinks::ohneKontakt(Einladungen::eins($hiId)), 'an die hinterlegte schon');
// Ausgefüllt über eine nicht hinterlegte Nummer: neuer Kontakt und Einwilligung warten auf das Team
foreach (glob("$ewDir/spool/*.json") ?: [] as $x) unlink($x);
$bkStand(['einw' => '', 'einw_quelle' => '', 'rechnung' => '', 'passwort' => '']);
[$e, $in] = $bkHin($bkAnlegen($hiFremd), ['ewmail' => 'neu@example.org', 'ewhandy' => '0170 9999999'] + $bkA, []);
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
$hiP = $V::eintrag($ewRid);
check($hiP['email'] === 'max@example.org' && $hiP['handy'] === '+491701234567' && $hiP['einw'] === '' && $hiP['rechnung'] === '' && Einladungen::kontakt($e, $in) === ['telefon' => '', 'email' => ''], 'nichts davon ungeprüft übernommen: ' . json_encode([$hiP['email'], $hiP['einw'], $hiP['rechnung']]));
$hiAnsicht = static fn(array $e, array $in): string => (string)(new ReflectionMethod(\PraxisherzFragebogen\Ansicht::class, 'ohneKontakt'))->invoke(null, $k, $e, $in);
check(FesteLinks::zurueckgehalten($e, $in) && str_contains($hiAnsicht($e, $in), 'kontakt-bestaetigen') && str_contains($hiAnsicht($e, $in), 'nicht beim Patienten'), 'Ansicht nennt es und bietet die Bestätigung an');
FesteLinks::bestaetigen($k, $e['id'], 'anna');
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
$hiP = $V::eintrag($ewRid);
check($hiP['email'] === 'neu@example.org' && $hiP['einw'] === 'ja' && !$V::einwilligungen($hiP)['email']['schriftlich'], 'nach der Bestätigung übernommen, Einwilligung nicht als schriftlich: ' . json_encode([$hiP['email'], $hiP['einw'], $hiP['einw_quelle']]));
check($wirft(fn() => FesteLinks::bestaetigen($k, $e['id'], 'anna'), 'nichts (mehr)') && !str_contains($hiAnsicht(Einladungen::eins($e['id']), $in), 'kontakt-bestaetigen'), 'nur einmal');
$alsBekannt(static function () use ($V, $ewRid) { $V::speichern($ewRid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'email' => 'max@example.org', 'handy' => '0170 1234567', 'geschlecht' => 'male', 'versicherung' => ''], 'patient', 'Test'); });
// Erst nach dem Ablegen bestätigt: bis dahin in der Liste gekennzeichnet, danach mit T2med vergleichen (beim Ablegen ging der Kontakt nicht dorthin)
$hiEinst = Speicher::wert('einstellungen');
Speicher::setzen('einstellungen', (string)json_encode(['kontakt_email' => 'ersetzen'] + Einladungen::einstellungen()));
[$e] = $bkHin($bkAnlegen($hiFremd), ['ewmail' => 'spaeter@example.org', 'ewhandy' => '0170 1234567'] + $bkA, []);
Einladungen::abgelegt($e['id'], 'automatisch', '');
\PraxisherzFragebogen\Ansicht::$r = ['lesen' => true] + \PraxisherzFragebogen\Ansicht::$r;
$hiZeile = static fn(): string => preg_match('#<div class="vg-zeile[^>]*>(?:(?!<div class="vg-zeile).)*' . preg_quote($e['id'], '#') . '(?:(?!<div class="vg-zeile).)*#s', (string)(new ReflectionMethod(\PraxisherzFragebogen\Ansicht::class, 'spalte'))->invoke(null, $k, 'abgelegt', '', array_fill_keys(array_keys(Einladungen::REITER), 0)), $m) ? $m[0] : '';
check(str_contains($hiZeile(), 'Kontakt prüfen') && Einladungen::eins($e['id'])['kontakt_offen'] === '', 'abgelegt, aber noch zu klären: Marke in der Liste: ' . $hiZeile());
FesteLinks::bestaetigen($k, $e['id'], 'anna');
$hiOffen = Uebertragung::kontaktOffen($k, Einladungen::eins($e['id']));
check(($hiOffen['email'] ?? '') === 'spaeter@example.org' && ($hiOffen['unbekannt'] ?? false) === true, 'nach der Bestätigung wartet der Vergleich mit T2med: ' . json_encode($hiOffen));
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$e['id']]);
Speicher::setzen('einstellungen', $hiEinst);
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
$alsBekannt(static function () use ($V, $ewRid) { $V::speichern($ewRid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'email' => 'max@example.org', 'handy' => '0170 1234567', 'geschlecht' => 'male', 'versicherung' => ''], 'patient', 'Test'); });
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
// Zwei Bögen im selben Abgleich: In A bewusst „Nein“ und Brief, danach B nur bestätigt. Die Meldung aus A liegt noch im Ordner.
$bkZweiter = $bkAnlegen();
[$e] = $bkHin($bkAnlegen(), ['einw' => 1, 'rgversand' => 2] + $bkA, []);
check(count(glob("$ewDir/spool/*.json") ?: []) === 1 && $V::eintrag($ewRid)['einw'] === 'ja', 'Meldung aus A wartet');
check($bkFelder($bkAnlegen()) === ['rgversand' => [2, 'rechnung']], 'ein neuer Bogen kennt das wartende „Nein“ und den neuen Weg schon');
[$e, $in] = $bkHin($bkZweiter, $bkA, ['rgversand', 'einw']);
check(array_keys($in['ueberholt'] ?? []) === ['rgversand', 'einw'], 'die Bestätigung in B gilt nicht: ' . json_encode($in['ueberholt'] ?? null, JSON_UNESCAPED_UNICODE));
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check($V::eintrag($ewRid)['einw'] === 'nein' && $V::eintrag($ewRid)['rechnung'] === 'post', '„Nein“ und Brief bleiben');
// Auch wenn B die Meldung aus A nicht sehen konnte: Die Basis vergleicht beim Übernehmen, in jeder Reihenfolge
foreach ([['a', 'b'], ['b', 'a']] as $folge) {
    $bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'einw_zeit' => 1, 'rechnung' => 'mail', 'passwort' => 'sms']);
    $bkE = ['ausgefuellt' => time() - 60] + $e;
    check($Z::melden($bkE, ['antworten' => ['einw' => 1, 'rgversand' => 2] + $bkA]), 'A gemeldet');
    rename(glob("$ewDir/spool/*.json")[0], "$ewDir/spool/{$folge[0]}.json.x");
    check($Z::melden(['ausgefuellt' => time()] + $e, ['antworten' => $bkA, 'bestaetigt' => ['rgversand', 'einw']]), 'B gemeldet');
    $bkB = json_decode((string)file_get_contents(glob("$ewDir/spool/*.json")[0]), true);
    check($bkB['bestaetigt'] === ['einwilligung'] && !isset($bkB['rechnung']) && !isset($bkB['passwort']), 'nur Bestätigtes ist gekennzeichnet, Wünsche fehlen: ' . json_encode($bkB));
    rename(glob("$ewDir/spool/*.json")[0], "$ewDir/spool/{$folge[1]}.json");
    rename("$ewDir/spool/{$folge[0]}.json.x", "$ewDir/spool/{$folge[0]}.json");
    $alsBekannt(static fn() => $V::meldungen(['fragebogen']));
    check($V::eintrag($ewRid)['einw'] === 'nein' && $V::eintrag($ewRid)['rechnung'] === 'post', 'Reihenfolge ' . implode($folge) . ': das bewusste „Nein“ gilt');
}
// Eine Frage mit zwei Bedeutungen nur bestätigt, dieselbe Sache einzeln bewusst verneint
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'einw_sms' => 'ja', 'einw_sms_quelle' => 'hand']);
$bkDoppelt = Boegen::speichern(0, 'Doppelte Bedeutung', '', true, Boegen::pruefen(['bausteine' => [
    ['id' => 'c', 'typ' => 'auswahl', 'frage' => 'E-Mail und SMS?', 'optionen' => [['text' => 'Ja'], ['text' => 'Nein']], 'einwilligung' => ['ja', 'nein'], 'einwilligung_sms' => ['ja', 'nein']],
    ['id' => 'e', 'typ' => 'auswahl', 'frage' => 'E-Mail?', 'optionen' => [['text' => 'Ja'], ['text' => 'Nein']], 'einwilligung' => ['ja', 'nein']],
    ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift']]]), 'Test');
[$e, $in] = $bkHin($bkAnlegen([], $bkDoppelt), ['c' => 0, 'e' => 1, 'u' => $bkPng], ['c']);
check(array_keys($in['ueberholt'] ?? []) === ['c'] && str_contains($in['ueberholt']['c'], 'anders beantwortet') && $Z::wahl($e, $in)['einwilligung'] === 'nein' && !isset($Z::wahl($e, $in)['einwilligung_sms']), 'das bewusste „Nein“ geht vor');
unset($in['ueberholt']);
check($Z::wahl($e, $in)['einwilligung'] === 'nein', 'auch ohne Vergleich zählt Bewusstes zuerst');
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check($V::eintrag($ewRid)['einw'] === 'nein' && $V::eintrag($ewRid)['einw_sms'] === 'ja', 'im Verzeichnis: „Nein“, SMS unverändert');
Speicher::pdo()->prepare('DELETE FROM boegen WHERE id = ?')->execute([$bkDoppelt]);
// Aufnahmebogen ohne Fragen nach Handynummer und E-Mail (ältere oder eigene Fassung): trotzdem „Daten geprüft“ am Tag des Ausfüllens
$gpBogen = Boegen::speichern(0, 'Erstaufnahme (alt)', '', true, Boegen::pruefen(['bausteine' => [['id' => 'g', 'typ' => 'text', 'frage' => 'Weshalb kommen Sie?']]]), 'Test');
$bkStand(['geprueft' => 0, 'geprueft_quelle' => '']);
[$e, $in] = $bkHin($gpId = $bkAnlegen([], $gpBogen), ['g' => 'Husten'], null);
check($Z::wahl($e, $in) === ['geprueft' => true] && !isset($Z::wahl(['titel' => 'Rückenschmerz'] + $e, $in)['geprueft']), 'Aufnahmebogen gilt als geprüft, andere Bögen ohne Kontaktfragen nicht: ' . json_encode($Z::wahl($e, $in)));
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check((int)$V::eintrag($ewRid)['geprueft'] === (int)$e['ausgefuellt'] && $V::eintrag($ewRid)['geprueft_quelle'] === 'fragebogen', 'Datum steht im Verzeichnis');
Speicher::pdo()->prepare('DELETE FROM boegen WHERE id = ?')->execute([$gpBogen]);
// Sammelbogen: neue Kennungen, danach je Bogen wieder die eigenen
$bkStand(['einw' => 'ja', 'einw_quelle' => 'muendlich', 'rechnung' => 'mail', 'passwort' => 'sms']);
$bkId = $bkAnlegen([], [$bkZwei, $ewB['id']]);
$bkTeile = json_decode((string)Einladungen::eins($bkId)['teile'], true);
$bkSb = array_flip($bkTeile[1]['ids']);
[$e, $in] = $bkHin($bkId, [array_flip($bkTeile[0]['ids'])['e'] => 0] + array_combine(array_map(fn($x) => $bkSb[$x], array_keys($bkA)), $bkA), [$bkSb['einw'], array_flip($bkTeile[0]['ids'])['e']]);
$bk2 = Speicher::pdo()->prepare('SELECT id FROM einladungen WHERE gruppe = ? AND id <> ?'); $bk2->execute([$bkId, $bkId]);
$in2 = Einladungen::antworten($k, Einladungen::eins((string)$bk2->fetchColumn()));
$bk2->closeCursor();      // offene Abfrage hielte den alten Stand der Datenbank fest
check(($in['bestaetigt'] ?? null) === ['e'] && ($in2['bestaetigt'] ?? null) === ['einw'] && !isset($in2['ueberholt']), 'Sammelbogen teilt die Bestätigungen auf: ' . json_encode([$in['bestaetigt'] ?? null, $in2['bestaetigt'] ?? null]));
// Angeforderter Bogen: der Vermerk „geschickt“ nimmt eine mündliche Zustimmung nicht zurück
$alsBekannt(static function () use ($ewDir, $ewRid) { (new PDO("sqlite:$ewDir/patienten/patienten.sqlite"))->exec('UPDATE patienten SET anfrage = ' . (time() - 60) . " WHERE rid = $ewRid"); });
check($Z::auftraege($k, 'Praxis Dr. Beispiel', time() + 1) === 1, 'angeforderter Bogen verschickt');
$bkId = (string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE erstellt_von = 'Verzeichnis' ORDER BY rowid DESC LIMIT 1")->fetchColumn();
$alsBekannt(static fn() => $V::meldungen(['fragebogen']));
check(isset($bkFelder($bkId)['einw']) && $V::eintrag($ewRid)['einw'] === 'ja', 'angeforderter Bogen zeigt den Stand');
// Formular des Patienten: Zeile statt Frage, Folgefragen, Widerspruch im zweiten Bogen, alle Sprachen
$bkJs = json_decode((string)shell_exec('node -e ' . escapeshellarg(<<<'JS'
    const f = require(process.argv[1]), bg = JSON.parse(process.argv[2]);
    const b = Object.fromEntries(bg.bausteine.map(x => [x.id, x])), a = {rgversand: 0, einw: 0}, aus = {};
    aus.zeile = [f.alsZeile(bg, a, {}, b.einw), f.alsZeile(bg, a, {}, b.dokversand), f.alsZeile(bg, {}, {einw: true}, b.einw), f.alsZeile(bg, {einw: 1}, {einw: true}, b.einw)];
    aus.nur = [f.bestaetigte(bg, a, {}), f.bestaetigte(bg, a, {einw: true}), f.bestaetigte(bg, {rgversand: 0, einw: 1}, {})];
    const zwei = {bausteine: [b.einw, Object.assign({}, b.einw, {id: 'einw2'})]};
    aus.streit = [f.alsZeile(zwei, {einw: 1}, {einw: true}, zwei.bausteine[1]), f.alsZeile(zwei, {einw: 0}, {einw: true}, zwei.bausteine[1])];
    const c = Object.assign({}, b.einw, {id: 'c', thema: 'email sms'}), drei = {bausteine: [c, b.einw]};
    aus.streit.push(f.alsZeile(drei, {einw: 1}, {einw: true}, c));
    aus.worte = Object.keys(f.WOERTER).filter(c => ['titel', 'hinweis', 'aendern', 'bestaetigt', 'email', 'sms', 'erinnerung', 'rechnung'].every(w => f.WOERTER[c]['b_' + w]) && f.WOERTER[c].b_hinweis.includes('{w}')).length === Object.keys(f.SPRACHEN).length;
    process.stdout.write(JSON.stringify(aus));
JS) . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg((string)json_encode($bkFb))), true);
check($bkJs === ['zeile' => [true, false, false, true], 'nur' => [['rgversand', 'einw'], ['rgversand'], ['rgversand']], 'streit' => [false, true, false], 'worte' => true], 'formular.js: ' . json_encode($bkJs));
$bkStand(['einw_sms' => '', 'einw_erinnerung' => '']);
Speicher::pdo()->prepare('DELETE FROM boegen WHERE id = ?')->execute([$bkZwei]);
(new PDO("sqlite:$bkDatei"))->exec("DELETE FROM zaehler WHERE name LIKE 'ab:%'");      // Zugriffsbremse des Briefkastens: Platz für die folgenden Tests
$V::$nurLesen = false; $V::$besitzerVon = fn() => 'fragebogen'; $V::zuruecksetzen();
// Ohne Adresse: Rückmeldung mit Grund
$V::speichern($ewOhne, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => [], 'handy' => ''], 'patient', 'Test');
$pdoZ = new PDO("sqlite:$ewDir/patienten/patienten.sqlite"); $pdoZ->exec("UPDATE patienten SET anfrage = 5 WHERE rid = $ewOhne"); $pdoZ = null;
$V::$nurLesen = true; $V::zuruecksetzen();
check($Z::auftraege($k, 'Praxis') === 0, 'ohne E-Mail und Handy nichts geschickt');
$V::$nurLesen = false; $V::zuruecksetzen(); $V::meldungen(['fragebogen']);
check($V::eintrag($ewOhne)['anfrage_stand'] === 'adresse' && (int)$V::eintrag($ewOhne)['anfrage'] === 0, 'Grund zurückgemeldet');
// Nur Adresse und Nummer eines Heims: von selbst nie dorthin; hat der Patient daneben eine eigene Handynummer, geht es per SMS an sie
$V::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
$ewHeim = static function (array $tel) use ($V, $ewOhne, $ewDir): void {
    $V::$nurLesen = false; $V::zuruecksetzen();
    $V::speichern($ewOhne, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'tel' => $tel, 'handy' => '0171 4445556', 'email' => 'station@example.org'], 'patient', 'Test');
    (new PDO("sqlite:$ewDir/patienten/patienten.sqlite"))->exec('UPDATE patienten SET anfrage = ' . count($tel) . " + 6 WHERE rid = $ewOhne");
    $V::$nurLesen = true; $V::zuruecksetzen();
};
$ewHeim([]); $ewZahl = static fn(): int => (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn(); $ewVor = $ewZahl();
check($Z::auftraege($k, 'Praxis') === 0 && $ewZahl() === $ewVor, 'nichts ans Heim');
$V::$nurLesen = false; $V::zuruecksetzen(); $V::meldungen(['fragebogen']);
check($V::eintrag($ewOhne)['anfrage_stand'] === 'fremd', 'Grund steht am Patienten');
$ewHeim(['0170 7654321']);
check($Z::auftraege($k, 'Praxis') === 1 && Speicher::pdo()->query('SELECT telefon || email FROM einladungen ORDER BY rowid DESC LIMIT 1')->fetchColumn() === '+491707654321', 'an die eigene Nummer');
$V::$nurLesen = false; $V::zuruecksetzen(); $V::$besitzerVon = null;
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
// „Können Sie einspringen?“ des Moduls Personal: Auftrag → SMS mit Link → Antwort als Datei zurück
$esAlt = PraxisherzFragebogen\Lehranmeldung::$austausch;
PraxisherzFragebogen\Lehranmeldung::$austausch = $esDir = "$dir/es"; mkdir("$esDir/einspringen", 0700, true);
$esA = ['format' => 1, 'kennung' => 'c1c2c3c4c5c6c7c8', 'per' => 'sms', 'an' => '+491701234567', 'wann' => 'Mi 23.12., 8:00–12:00 Uhr, Empfang', 'praxis' => 'Praxis Beispiel', 'bis' => time() + 86400, 'betreff' => 'Können Sie einspringen?', 'text' => 'Praxis Beispiel: Bitte hier antworten: {{link}}'];
foreach (['kennung' => 'x', 'an' => '01234', 'bis' => time() - 5, 'text' => 'ohne Link', 'per' => 'fax'] as $f => $w) check(PraxisherzFragebogen\Einspringen::auftrag([$f => $w] + $esA) === null, "Einspringen: ungültig ($f)");
file_put_contents("$esDir/einspringen/{$esA['kennung']}.json", json_encode($esA));
file_put_contents("$esDir/einspringen/d1d2d3d4d5d6d7d8.json", json_encode(['kennung' => 'd1d2d3d4d5d6d7d8', 'bis' => time() - 5] + $esA));
$esVor = glob("$dir/ausgang/*.json");
check(Einladungen::abgleichen($vtK2, 'Praxis')['ok'] && Einladungen::abgleichen($vtK2, 'Praxis')['ok'], 'Abgleich mit Frage zum Einspringen');
$esNeu = array_values(array_diff(glob("$dir/ausgang/*.json"), $esVor));
$esSms = json_decode((string)file_get_contents($esNeu[0] ?? '/dev/null'), true);
check(count($esNeu) === 1 && $esSms['an'] === '+491701234567' && str_contains($esSms['text'], $url . '/f/') && !is_file("$esDir/einspringen/{$esA['kennung']}.json"), 'eine SMS mit Link');
$esBereit = json_decode((string)file_get_contents("$esDir/einspringen-bereit.json"), true);
check($esBereit['sms'] === true && time() - $esBereit['zeit'] < 60 && json_decode((string)file_get_contents("$esDir/einspringen-antwort/{$esA['kennung']}.stand.json"), true)['ok'] === true, 'bereit und verschickt gemeldet');
check(json_decode((string)file_get_contents("$esDir/einspringen-antwort/d1d2d3d4d5d6d7d8.stand.json"), true)['ok'] === false && (glob("$esDir/einspringen/*") ?: []) === [], 'ungültiger Auftrag wird gemeldet, nicht still verworfen');
$esE = Speicher::pdo()->query("SELECT * FROM einladungen WHERE vertretung LIKE '%einspringen%'")->fetch();
[$code, $auf] = bk($url, '/f/' . $esE['id'] . '/oeffnen', ['code' => '']);
check($code === 200 && ($auf['bogen']['ohne_geb'] ?? false) === true && count($auf['bogen']['bausteine']) === 1 && str_contains($auf['bogen']['bausteine'][0]['hilfe'], 'Mi 23.12.'), 'Antwortseite: eine Frage');
$b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $esE['id'], 'geburtsdatum' => '', 'antworten' => ['esja' => 0]], $auf['schluessel'], $esE['id']);
[$code] = bk($url, '/f/' . $esE['id'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
check($code === 200 && Einladungen::abgleichen($vtK2, 'Praxis')['ok'] && json_decode((string)file_get_contents("$esDir/einspringen-antwort/{$esA['kennung']}.antwort.json"), true)['ja'] === true, 'Antwort an Personal');
PraxisherzFragebogen\Lehranmeldung::$austausch = $esAlt;
// Recall der Basis: Stand des Briefkastens und Abbestellungen als Dateien, erst danach quittiert
$rcS = json_decode((string)file_get_contents("$vtDir/recall-briefkasten.json"), true);
check($rcS['url'] === $url && $rcS['abbestellen'] === true && time() - $rcS['zeit'] < 60 && substr(sprintf('%o', fileperms("$vtDir/recall-briefkasten.json")), -3) === '660', 'Stand an den Recall: ' . json_encode($rcS));
$rcK = str_repeat('R', 22);
check(bk($url, '/a/' . $rcK . '/weg', [])[0] === 200 && Einladungen::abgleichen($vtK2, 'Praxis')['ok'], 'abbestellt und abgeholt');
$rcF = "$vtDir/recall-abbestellt-$rcK.json";
check((json_decode((string)@file_get_contents($rcF), true)['stand'] ?? '') === 'weg', 'Abbestellung an die Basis');
unlink($rcF); Einladungen::abgleichen($vtK2, 'Praxis'); @unlink($rcF); Einladungen::abgleichen($vtK2, 'Praxis');
check(!is_file($rcF) && Speicher::wert('recall_quittung') === '[]', 'quittiert: kommt nicht wieder');
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode($vtVerb));
\PraxisherzFragebogen\Vertretung::$ordner = null;

// ---- „Daten prüfen“ am Tablet (Patientenkarte): Auftrag, Antwort über den echten Briefkasten, Meldung, Vergleich ----
$D = \PraxisherzFragebogen\Daten::class;
$dp = "$dir/dp"; mkdir("$dp/spool", 0770, true);
\PraxisherzPatienten::$meldungen = "$dp/spool";
$alsBasis = static function (callable $f) use ($V, $dp): mixed {
    $V::$ordner = "$dp/patienten"; $V::$meldungen = "$dp/spool"; $V::$nurLesen = false; $V::$besitzerVon = static fn() => 'fragebogen'; $V::zuruecksetzen();
    try { return $f(); } finally { $V::$nurLesen = true; $V::$besitzerVon = null; $V::zuruecksetzen(); \PraxisherzPatienten::$ordner = "$dp/patienten"; }
};
$eva = ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-06'];
$rid = $alsBasis(static function () use ($V) { $r = $V::speichern(0, ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '06.05.1980', 'tel' => ['0170 1234567'], 'email' => 'eva@example.org'], 'patient', 'Test'); $V::versicherungSetzen($r, 'privat', 'Test'); return $r; });
Tablets::neuKoppeln($k, $tid);
Einladungen::abgleichen($k, $praxisName);
check($D::stand($k, $eva, $praxisName)['ziele'][0]['hinweis'] === 'noch nicht gekoppelt', 'Patientenkarte nennt es');
[$km[1], $km[2], $zugang] = $koppeln(Tablets::koppelLink($k, Tablets::eins($tid)), $tid);
Einladungen::abgleichen($k, $praxisName);
bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
check($D::moeglich() && $D::stand($k, $eva, $praxisName) == ['ziele' => [['id' => "tablet:$tid", 'name' => 'Wartezimmer', 'bereit' => true]], 'laeuft' => null, 'vergleich' => null], 'Tablet als Gerät: ' . json_encode($D::stand($k, $eva, $praxisName)));
Speicher::setzen('bk_daten', '');
check($D::stand($k, $eva, $praxisName)['ziele'][0]['hinweis'] === 'Briefkasten aktualisieren' && $wirft(fn() => $D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName), 'neue Fassung'), 'älterer Briefkasten: nicht bereit');
Speicher::setzen('bk_daten', '1');
check($wirft(fn() => $D::starten($k, ['nummer' => '78'] + $eva, "tablet:$tid", 'anna', $praxisName), 'nicht eindeutig') && $wirft(fn() => $D::starten($k, $eva, 'tablet:' . str_repeat('Z', 22), 'anna', $praxisName), 'gibt es nicht mehr'), 'nur eindeutige Patienten, nur bekannte Tablets');
/** Auftrag am Tablet lesen (tablet.js, dann daten.js mit dem Geburtsdatum). */
$amTablet = static function (string $id) use ($url, $tid, $zugang, $knoten, $km): array {
    [, $j] = bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang]);
    check(($j['auftrag']['einladung'] ?? '') === $id, 'Tablet bekommt den Auftrag: ' . json_encode($j));
    $a = $knoten('tablet.js', 'return await t.auftragLesen(process.argv[2], process.argv[3], process.argv[4], JSON.parse(process.argv[5]));', [$km[1], $tid, $id, json_encode($j['auftrag']['paket'])]);
    $d = $knoten('daten.js', 'const a = [process.argv[2], process.argv[3], JSON.parse(process.argv[4])]; return [await t.lesen("1980-05-06", ...a), await t.lesen("1980-05-07", ...a).catch(() => "zu")];', [$tid, $id, json_encode($a['daten'])]);
    check($d[1] === 'zu' && $a['art'] === 'daten' && !str_contains(json_encode($a), 'eva@') && !str_contains(json_encode($a), 'Beispiel'), 'ohne Geburtsdatum bleibt am Tablet alles verschlossen');
    return $d[0];
};
$antwortSenden = static function (string $id, array $daten, string $geb = '1980-05-06', array $mehr = []) use ($url, $repo): void {
    [$code, $auf] = bk($url, '/f/' . $id . '/oeffnen', ['code' => '']);
    check($code === 200 && ($auf['bogen'] ?? null) === ['daten' => true], 'Briefkasten kennt nur „Daten prüfen“: ' . json_encode($auf));
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $id, 'geburtsdatum' => $geb, 'daten' => $daten] + $mehr, $auf['schluessel'], $id);
    [$code, $j] = bk($url, '/f/' . $id . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 3);
    check($code === 200 && ($j['ok'] ?? false), 'schon nach wenigen Sekunden angenommen: ' . json_encode($j));
};
// Strichverlauf: eingeschaltet trägt der Auftrag „stift“, der Verlauf kommt verschlüsselt in den Nachweis
$ecS = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['ec'];
$stiftAlt = PraxisherzFragebogen\Stiftdaten::$datei;
PraxisherzFragebogen\Stiftdaten::$datei = "$dp/stiftdaten.json";
file_put_contents("$dp/stiftdaten.json", json_encode(['schluessel' => base64_encode("\x04" . str_pad($ecS['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ecS['y'], 32, "\0", STR_PAD_LEFT)), 'kennung' => 'TEST-1']));
Speicher::setzen('stift_im_pdf', '1');
$stift = ['stift' => ['unterschrift' => ['art' => 'pen', 'breite' => 700, 'hoehe' => 100, 'gekuerzt' => false, 'striche' => [[[0, 10, 10, 500], [12, 40, 90, 700]]]], 'fremd' => 'x']];
check(str_contains($D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName), 'Wartezimmer'), 'Auftrag ans Tablet');
$st = $D::stand($k, $eva, $praxisName);
$did = $st['laeuft']['kennung'];
check($st['laeuft']['wo'] === 'Wartezimmer' && $D::stand($k, ['nummer' => '99', 'nachname' => 'Probe'] + $eva, $praxisName)['laeuft'] === null, 'läuft nur bei diesem Patienten');
check(!in_array($did, array_column(array_merge(...array_map(fn($r) => Einladungen::liste($r), array_keys(Einladungen::REITER))), 'id'), true), 'steht in keiner Liste');
$roh = (string)file_get_contents($bkDatei) . (string)@file_get_contents("$bkDatei-wal") . json_encode(Speicher::pdo()->query("SELECT daten FROM einladungen WHERE id = '$did'")->fetchColumn());
check(!str_contains($roh, 'eva@example.org') && !str_contains($roh, '0170 1234567') && !str_contains($roh, '+491701234567') && !str_contains($roh, 'Eva Beispiel') && !str_contains($roh, '1980-05-06'), 'weder Briefkasten noch Moduldatenbank mit Angaben im Klartext');
$blatt = $amTablet($did);
check($blatt['handy'] === '0170 1234567' && $blatt['email'] === 'eva@example.org' && $blatt['fragen'] === \PraxisherzDaten::FRAGEN && $blatt['rechnung']['wert'] === '' && ($blatt['versicherung'] ?? null) === null && $blatt['knopf'] === 'Fertig' && $blatt['unterschrift'] && ($blatt['stift'] ?? null) === true && $blatt['titel'] === \PraxisherzDaten::TITEL
    && !isset($blatt['patient']) && $blatt['texte']['rechnung_nein'] === \PraxisherzDaten::RECHNUNG_NEIN, 'Seite am Tablet: ' . json_encode($blatt, JSON_UNESCAPED_UNICODE));
$pr = $knoten('daten.js', 'const a = JSON.parse(process.argv[2]); const z = (o) => Object.assign({handy: "", email: "", fragen: {}, rechnung: "", unterschrift: ""}, o);'
    . ' return [t.pruefen(a, z({})), t.pruefen(a, z({handy: "030 123456"})).feld, t.pruefen(a, z({fragen: {sms: "ja"}})).feld, t.pruefen(a, z({fragen: {sms: "nein"}})), t.rechnungHinweis(a, z({rechnung: "mail", fragen: {email: "nein"}})), t.handy("0170 1234567")];', [json_encode($blatt)]);
check($pr === [null, 'handy', 'unterschrift', null, \PraxisherzDaten::RECHNUNG_NEIN, '+491701234567'], 'Prüfung am Tablet: ' . json_encode($pr, JSON_UNESCAPED_UNICODE));
$pv = $knoten('daten.js', 'const a = JSON.parse(process.argv[2]); const z = (o) => Object.assign({handy: "", email: "", fragen: {}, rechnung: "mail", abrechnung: "ja", versicherung: "", unterschrift: ""}, o);'
    . ' return ["", "gesetzlich", "privat"].map((v) => [(t.pruefen(a, z({versicherung: v})) || {}).feld || "", t.zugestimmt(a, z({versicherung: v}))]);',
    [json_encode(['email' => '', 'versicherung' => ['frage' => 'F', 'wahl' => \PraxisherzDaten::VERSICHERUNG], 'abrechnung' => ['name' => 'PVS']] + $blatt)]);
check($pv === [['', []], ['', []], ['rechnung', ['PVS']]], 'Rechnungsweg und Verrechnungsstelle zählen nur nach „Privat“: ' . json_encode($pv));
$antwortSenden($did, ['handy' => '0171 7654321', 'email' => '', 'fragen' => ['email' => 'ja', 'sms' => 'nein'], 'rechnung' => 'mail', 'unterschrift' => $alsAdresse($klein)], '1980-05-06', $stift);
Speicher::setzen('daten_abgleich', '0');
$st = $D::stand($k, $eva, $praxisName);
check($st['laeuft'] === null && $st['vergleich']['kennung'] === $did && $st['vergleich']['zeilen'] === [['was' => 'Handy', 'bisher' => '0170 1234567', 'neu' => '0171 7654321'], ['was' => 'Rechnungen', 'bisher' => '', 'neu' => 'Per E-Mail']], 'die Karte holt die Antwort selbst ab, Vergleich: ' . json_encode($st, JSON_UNESCAPED_UNICODE));
$alsBasis(fn() => $V::meldungen(['fragebogen']));
$ev = $alsBasis(fn() => $V::einwilligungen($V::eintrag($rid)) + ['e' => $V::eintrag($rid)]);
check($ev['email']['schriftlich'] && $ev['sms']['stand'] === 'nein' && $ev['erinnerung']['stand'] === '' && (int)$ev['e']['geprueft'] > time() - 60 && $ev['e']['handy'] !== '+491717654321' && $ev['e']['rechnung'] === '', 'Einwilligungen und „geprüft“ sofort, Geändertes noch nicht');
$nw = array_values(array_filter(Einladungen::liste('ausgefuellt'), fn($e) => $e['titel'] === 'Einwilligungen'))[0] ?? null;
check($nw !== null && str_contains(Boegen::akteText(Einladungen::eins($nw['id'])['bogen'], Einladungen::antworten($k, Einladungen::eins($nw['id'])), 'Einwilligungen'), 'Einwilligung E-Mail: Ja') && str_starts_with(Pdf::fragebogen(Einladungen::eins($nw['id']), Einladungen::antworten($k, Einladungen::eins($nw['id'])), $praxisName), '%PDF'), 'unterschriebener Nachweis für die Akte');
$nwI = Einladungen::antworten($k, Einladungen::eins($nw['id']));
check(!isset($nwI['stift']) && !str_contains(json_encode($nwI), 'striche') && array_keys($nwI['nachweis']['summen'] ?? []) === ['unterschrift'] && str_contains(Pdf::fragebogen(Einladungen::eins($nw['id']), $nwI, $praxisName), $nwI['nachweis']['roh']), 'Strichverlauf nur verschlüsselt, im PDF');
check($wirft(fn() => $D::uebernehmen($k, $t2, ['nummer' => '99', 'nachname' => 'Probe'] + $eva, $did, 'anna'), 'nichts mehr'), 'fremder Patient kann nichts übernehmen');
$einst($basisE + ['kontakt_telefon' => 'ersetzen']);      // von selbst eintragen: wartet auf den nächsten Zugang
check(str_contains($D::uebernehmen($k, $t2, $eva, $did, 'Anna Muster'), 'Übernommen.') && $D::stand($k, $eva, $praxisName)['vergleich'] === null, 'übernommen, Vergleich ist weg');
$alsBasis(fn() => $V::meldungen(['fragebogen']));
$ev = $alsBasis(fn() => $V::eintrag($rid));
check($ev['handy'] === '+491717654321' && $ev['rechnung'] === 'mail' && $ev['email'] === 'eva@example.org', 'Geändertes im Verzeichnis');
check($D::nachholen($k, $t2) === 0 && Einladungen::eins($did)['daten'] !== '', 'ohne Zugang zu T2med wartet die neue Nummer');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['kdp', json_encode(['pid' => 'p-77', 'nummer' => '77', 'name' => 'Eva Beispiel', 'geburtsdatum' => '1980-05-06',
    'telefon' => '0170 1234567', 'email' => 'eva@example.org', 'kontext' => 'kdp']), $k->verschluesseln('tok-dp', 't2med'), time() + 3600]);
$t2->aufrufe = [];
check($D::nachholen($k, $t2) === 1 && $t2->aufrufe === [['kontakt', 'p-77', '0171 7654321', '']], 'nach dem Aufruf aus T2med nur die Nummer eingetragen: ' . json_encode($t2->aufrufe));
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
check(Einladungen::eins($did) === null, 'nichts mehr gespeichert');
$alsBasis(fn() => $V::meldungen(['fragebogen']));
$karte = static fn(): array => $alsBasis(static fn() => array_map(static fn(array $z): array => [$z['feld'], $z['wert']], $V::t2medOffen($V::eintrag($rid))));
check($karte() === [['email', 'eva@example.org']], 'eingetragen: die Patientenkarte fragt nicht mehr nach der Nummer: ' . json_encode($karte()));
$einst($basisE);
// Zweiter Lauf: nur noch die offene Frage, verwerfen; dann „Alles stimmt“. Der Strichverlauf ist beim Auftrag aus: Ohne Hinweis am Tablet zählt auch ein mitgeschickter nicht
Speicher::setzen('stift_im_pdf', '');
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
$blatt = $amTablet($did);
check(array_keys($blatt['fragen']) === ['erinnerung'] && !isset($blatt['stift']), 'nur die offene Frage');
Speicher::setzen('stift_im_pdf', '1');
$antwortSenden($did, ['email' => 'neu@example.org', 'fragen' => ['erinnerung' => 'nein'], 'rechnung' => 'mail', 'unterschrift' => $alsAdresse($klein)], '1980-05-06', $stift);
Einladungen::abgleichen($k, $praxisName);
$ohneS = array_values(array_filter(Einladungen::liste('ausgefuellt'), fn($e) => $e['titel'] === 'Einwilligungen' && $e['id'] !== $nw['id']));
check(count($ohneS) === 1 && !array_intersect(['stift', 'nachweis'], array_keys(Einladungen::antworten($k, Einladungen::eins($ohneS[0]['id'])))), 'ohne Hinweis kein Verlauf');
Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$ohneS[0]['id']]);
Speicher::setzen('stift_im_pdf', ''); PraxisherzFragebogen\Stiftdaten::$datei = $stiftAlt;
check($D::stand($k, $eva, $praxisName)['vergleich']['zeilen'][0]['neu'] === 'neu@example.org' && str_contains($D::verwerfen($k, $eva, $did), 'Verworfen') && $D::stand($k, $eva, $praxisName)['vergleich'] === null && Einladungen::eins($did) === null, 'verworfen');
$alsBasis(fn() => $V::meldungen(['fragebogen']));
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
$blatt = $amTablet($did);
check($blatt['fragen'] === [] && $blatt['knopf'] === 'Alles stimmt' && !$blatt['unterschrift'] && $blatt['email'] === 'eva@example.org', 'alles beantwortet: „Alles stimmt“');
$vorher = count(Einladungen::liste('ausgefuellt'));
$antwortSenden($did, ['handy' => '', 'email' => '', 'fragen' => [], 'rechnung' => 'mail']);
Einladungen::abgleichen($k, $praxisName);
check(Einladungen::eins($did) === null && $D::stand($k, $eva, $praxisName)['vergleich'] === null && count(Einladungen::liste('ausgefuellt')) === $vorher && count(glob("$dp/spool/*.json")) === 1, '„Alles stimmt“: nur „geprüft“ gemeldet');
// Neue Kontaktdaten: gefragt wird an der gemeinsamen Patientenkarte (Merker der Basis), nicht noch einmal am Bogen
array_map('unlink', glob("$dp/spool/*.json"));
$neueNummer = static function (string $handy) use ($D, $k, $eva, $tid, $praxisName, $antwortSenden, $t2, $alsBasis, $V): array {
    $D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
    $id = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
    $antwortSenden($id, ['handy' => $handy, 'email' => '', 'fragen' => [], 'rechnung' => 'mail']);
    Einladungen::abgleichen($k, $praxisName);
    $t = $D::uebernehmen($k, $t2, $eva, $id, 'Anna Muster');
    $alsBasis(fn() => $V::meldungen(['fragebogen']));
    return [$id, $t];
};
[$did, $t] = $neueNummer('0171 1112223');
check(str_contains($t, 'steht an der Patientenkarte') && Einladungen::eins($did) === null && $karte() === [['handy', '+491711112223'], ['email', 'eva@example.org']], 'ohne Zugang fragt die Karte: ' . $t . json_encode($karte()));
$einst($basisE + ['kontakt_telefon' => 'ersetzen']);
[$did, $t] = $neueNummer('0171 1112224');
check(Einladungen::eins($did)['daten'] !== '', 'von selbst: wartet auf den Zugang');
$alsBasis(fn() => $V::t2medSetzen($rid, 'handy', $V::t2Kennung('handy', '+491711112224'), 'nein', 'Test'));
$t2->aufrufe = [];
check($D::nachholen($k, $t2) === 1 && $t2->aufrufe === [] && Einladungen::eins($did) === null, 'an der Karte „Nein“ gesagt: wird auch später nicht eingetragen');
// Mit Zugang, aber T2med nennt keine Versionsnummer: nicht von selbst schreiben, die Patientenkarte fragt. Ein immer scheiternder Versuch endet nach PraxisherzMarke::VERSUCHE
$kdp = static fn(int $bis) => Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['kdp', json_encode(['pid' => 'p-77', 'nummer' => '77', 'name' => 'Eva Beispiel', 'geburtsdatum' => $eva['geburtsdatum'],
    'telefon' => '0170 1234567', 'email' => 'eva@example.org', 'kontext' => 'kdp']), $k->verschluesseln('tok-dp', 't2med'), $bis]);
$tf = new class([]) extends PraxisherzFragebogen\Fhir {
    public int $n = 0; public bool $fragt = false;
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array {
        $this->n++;
        throw $this->fragt ? new PraxisherzKontaktFrage(['telefon' => ['alt' => '0170 1234567', 'neu' => $telefon]]) : new RuntimeException('T2med lehnt die Änderung ab.');
    }
};
[$did, $t] = $neueNummer('0171 1112225');
$kdp(time() + 9 * 86400);
foreach (range(1, 15) as $i) $D::nachholen($k, $tf, time() + $i * 1900);
check($tf->n === PraxisherzMarke::VERSUCHE && Einladungen::eins($did) === null, "höchstens zehn Versuche: {$tf->n}");
[$did, $t] = [null, null]; Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
[$did, $t] = $neueNummer('0171 1112226');
$kdp(time() + 3600); $tf->fragt = true; $tf->n = 0;
$D::nachholen($k, $tf); $D::nachholen($k, $tf);
$alsBasis(fn() => $V::meldungen(['fragebogen']));
check($tf->n === 1 && Einladungen::eins($did) === null && in_array(['handy', '+491711112226'], $karte(), true), 'Rückfrage geht an die Patientenkarte: ' . json_encode($karte()));
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
$alsBasis(fn() => $V::t2medSetzen($rid, 'handy', $V::t2Kennung('handy', '+491711112226'), 'nein', 'Test'));
// „nie“ = Akteneintrag: Während ihn der eine Lauf schreibt, schreibt kein zweiter; sicher abgelehnt wird er wiederholt, abgebrochen oder offen nicht
$tn = new class([]) extends PraxisherzFragebogen\Fhir {
    public int $n = 0; public ?Throwable $wirft = null; public ?Closure $dabei = null;
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void {
        $this->n++;
        if ($this->dabei) { $f = $this->dabei; $this->dabei = null; $f(); }
        if ($this->wirft) throw $this->wirft;
    }
};
$nieLauf = static function (string $handy) use ($einst, $basisE, $neueNummer, $kdp, $tn): string {
    $einst($basisE + ['kontakt_telefon' => 'ersetzen']);      // ohne Zugang wartet es
    [$id] = $neueNummer($handy);
    $einst($basisE + ['kontakt_telefon' => 'nie']);
    $kdp(time() + 86400); $tn->n = 0; $tn->wirft = null; $tn->dabei = null;
    return $id;
};
$did = $nieLauf('0171 1112231');
$tn->dabei = static function () use ($D, $k, $tn): void { $D::nachholen($k, $tn); };
$D::nachholen($k, $tn);
check($tn->n === 1 && Einladungen::eins($did) === null, "zwei Läufe zugleich: ein Eintrag ({$tn->n})");
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
$did = $nieLauf('0171 1112232');
$tn->wirft = new RuntimeException('abgelehnt', 422);
$D::nachholen($k, $tn); check($tn->n === 1 && Einladungen::eins($did) !== null, 'abgelehnt: bleibt gemerkt');
$tn->wirft = null; $D::nachholen($k, $tn); check($tn->n === 2 && Einladungen::eins($did) === null, 'und wird nachgeholt');
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
$did = $nieLauf('0171 1112233');
$tn->wirft = new Error('Abbruch');
try { $D::nachholen($k, $tn); } catch (Error) {}
$tn->wirft = null; $D::nachholen($k, $tn);
check($tn->n === 1 && Einladungen::eins($did) !== null, 'könnte noch laufen: nichts');
$D::nachholen($k, $tn, time() + PraxisherzMarke::FRIST + 5);
check($tn->n === 1 && Einladungen::eins($did) === null, 'abgebrochen: nie von selbst noch einmal');
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
$did = $nieLauf('0171 1112234');
$tn->wirft = new PraxisherzUnklar(PraxisherzUnklar::MELDUNG); $D::nachholen($k, $tn); $D::nachholen($k, $tn);
check($tn->n === 1 && Einladungen::eins($did) === null, 'Ausgang offen: einmal');
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'kdp'");
$alsBasis(fn() => $V::meldungen(['fragebogen']));
$einst($basisE);
$einst($basisE);
// Ausgefüllter Bogen eines Patienten, den das Verzeichnis sicher kennt
$ridO = $alsBasis(static fn() => $V::speichern(0, ['nummer' => '920', 'vorname' => 'Olga', 'nachname' => 'Muster', 'geburt' => '03.02.1980', 'tel' => ['0174 9200001']], 'patient', 'Test'));
$karteO = static fn(): array => $alsBasis(static fn() => array_map(static fn(array $z): array => [$z['feld'], $z['wert']], $V::t2medOffen($V::eintrag($ridO))));
$bogenO = static function (string $kontext, string $handy, array $t2med) use ($k, $auto, $t2, $alsBasis, $V): string {
    $id = $auto('p-920', 'Olga Muster', $handy);
    Zentral::melden(Einladungen::eins($id), Einladungen::antworten($k, Einladungen::eins($id)));
    Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute([$kontext, json_encode($t2med + ['pid' => 'p-920', 'nummer' => '920', 'name' => 'Olga Muster', 'geburtsdatum' => '1980-02-03',
        'telefon' => '', 'email' => '']), $k->verschluesseln('tok', 't2med'), time() + 3600]);
    $t2->aufrufe = [];
    Uebertragung::automatisch($k, $t2, 'Praxis');
    Speicher::pdo()->prepare('DELETE FROM kontexte WHERE kontext = ?')->execute([$kontext]);
    $alsBasis(fn() => $V::meldungen(['fragebogen']));
    return $id;
};
$geschrieben = static fn(): bool => in_array('kontakt', array_column($t2->aufrufe, 0), true);
$o1 = $bogenO('k920', '0174 9200002', ['telefon' => '030 123456', 'telefone' => ['030 123456', '0174 9200001']]);
check(Einladungen::eins($o1)['status'] === 'abgelegt' && !$geschrieben() && Einladungen::eins($o1)['kontakt_offen'] === '' && $karteO() === [['handy', '+491749200002']], 'neue Nummer: nur die Karte fragt: ' . json_encode($karteO()));
$o2 = $bogenO('k921', '0174 9200002', ['telefon' => '030 123456', 'telefone' => ['030 123456', '+49 174 9200002']]);
check(!$geschrieben() && Einladungen::eins($o2)['kontakt_offen'] === '' && $karteO() === [], 'steht in T2med an zweiter Stelle: Frage verschwindet von selbst: ' . json_encode($karteO()));
$einst($basisE + ['kontakt_telefon' => 'nie']);
$o3 = $bogenO('k922', '0174 9200003', ['telefon' => '030 123456']);
check(end($t2->aufrufe)[0] === 'eintrag' && $karteO() === [], '„nie“: nur Akteneintrag, auch die Karte fragt nicht: ' . json_encode($karteO()));
$einst($basisE);
$o4 = $bogenO('k923', '030 9876543', ['telefon' => '0174 9200003']);
check(!$geschrieben() && (Uebertragung::kontaktOffen($k, Einladungen::eins($o4))['telefon'] ?? '') === '030 9876543' && $karteO() === [], 'Festnetznummer: weiter Rückfrage am Bogen, nie an der Karte');
Speicher::pdo()->prepare("UPDATE einladungen SET kontakt_offen = '' WHERE id = ?")->execute([$o4]);
// Falsches Geburtsdatum in der Antwort, vom Tablet nehmen, belegtes Tablet, nicht erreichbarer Meldeordner
array_map('unlink', glob("$dp/spool/*.json"));
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
$antwortSenden($did, ['fragen' => []], '1980-05-07');
check(Einladungen::abgleichen($k, $praxisName)['verworfen'] === 1 && !glob("$dp/spool/*.json") && $D::stand($k, $eva, $praxisName)['laeuft'] === null, 'Antwort mit anderem Geburtsdatum zählt nicht');
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
check($D::abbrechen($k, $eva, $did, $praxisName) === 'Vom Tablet genommen.' && $D::stand($k, $eva, $praxisName)['laeuft'] === null && bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang])[1]['auftrag'] === null, 'vom Tablet genommen');
$te4 = Einladungen::anlegen($k, $aufnahme['id'], $patient, false, 'anna');
Einladungen::abgleichen($k, $praxisName);
Tablets::schicken($k, $tid, Einladungen::eins($te4['id']));
check($D::stand($k, $eva, $praxisName)['ziele'][0]['hinweis'] === 'dort steht noch ein Fragebogen' && $wirft(fn() => $D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName), 'noch ein Fragebogen'), 'ein Fragebogen am Tablet wird nicht verdrängt');
Tablets::wegnehmen(Einladungen::eins($te4['id']));
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $D::stand($k, $eva, $praxisName)['laeuft']['kennung'];
$antwortSenden($did, ['fragen' => []]);
\PraxisherzPatienten::$meldungen = "$dp/gibtsnicht";
Einladungen::abgleichen($k, $praxisName);
check(Einladungen::eins($did)['daten'] !== '', 'Meldung bleibt liegen');
\PraxisherzPatienten::$meldungen = "$dp/spool";
$D::nachholen($k, $t2);
check(count(glob("$dp/spool/*.json")) === 1 && Einladungen::eins($did) === null, 'und wird nachgeholt');
array_map('unlink', glob("$dp/spool/*.json"));
// Schon beantwortet, aber noch nicht abgeholt: Weder „Abbrechen“ noch ein neuer Start wirft die Antwort weg
$laeuft = static fn(array $p): ?string => $D::stand($k, $p, $praxisName)['laeuft']['kennung'] ?? null;
$spool = static function () use ($dp): array { $m = array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dp/spool/*.json")); array_map('unlink', glob("$dp/spool/*.json")); return $m; };
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $laeuft($eva);
$antwortSenden($did, ['fragen' => []]);
check(str_contains($D::abbrechen($k, $eva, $did, $praxisName), 'schon fertig'), 'Abbrechen kommt zu spät');
$m = $spool();
check(count($m) === 1 && $m[0]['geprueft'] === true && abs($m[0]['zeit'] - time()) < 60, 'Antwort zählt, mit ihrer Zeit: ' . json_encode($m));
$max = ['nummer' => '78', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$alsBasis(static fn() => $V::speichern(0, ['nummer' => '78', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => [], 'email' => ''], 'patient', 'Test'));
$D::starten($k, $eva, "tablet:$tid", 'anna', $praxisName);
$did = $laeuft($eva);
check($D::stand($k, $max, $praxisName)['ziele'][0] === ['id' => "tablet:$tid", 'name' => 'Wartezimmer', 'bereit' => true, 'hinweis' => 'dort prüft gerade jemand'], 'Hinweis ohne Namen');
check($wirft(fn() => $D::starten($k, $max, "tablet:$tid", 'anna', $praxisName), 'noch Eva Beispiel dran') && $laeuft($eva) === $did && $laeuft($max) === null, 'ein anderer Patient verdrängt niemanden');
$antwortSenden($did, ['fragen' => []]);
check(str_contains($D::starten($k, $max, "tablet:$tid", 'anna', $praxisName), 'Wartezimmer') && count($spool()) === 1 && $laeuft($max) !== null && $laeuft($eva) === null, 'ist er fertig, geht es weiter und seine Antwort zählt');
// Briefkasten nicht erreichbar: lieber noch nicht abbrechen als eine Antwort verlieren
$did = $laeuft($max); $adr = Speicher::wert('bk_url');
Speicher::setzen('bk_url', 'http://127.0.0.1:9');
check($wirft(fn() => $D::abbrechen($k, $max, $did, $praxisName), 'nicht erreichbar') && Einladungen::eins($did)['status'] === 'offen', 'Abbrechen wartet auf den Briefkasten');
check(in_array('/fragebogen/einstellungen#briefkasten', array_column(Einladungen::hinweise('/fragebogen'), 'link'), true), 'Hinweis führt zum Briefkasten');
check(str_contains($D::stand($k, $max, $praxisName)['laeuft']['wo'], 'nicht erreichbar'), 'die Karte sagt es: ' . json_encode($D::stand($k, $max, $praxisName)));
Speicher::setzen('bk_url', $adr);
Einladungen::abgleichen($k, $praxisName);
// Am Tablet ohne Antwort beendet (falsches Geburtsdatum zu oft): Die Karte nennt es, nur bei diesem Patienten
bk($url, '/t/' . $tid . '/abholen', ['token' => $zugang, 'fertig' => $did]);
Einladungen::abgleichen($k, $praxisName);
$st = $D::stand($k, $max, $praxisName);
check($st['laeuft'] === null && str_contains($st['ende']['text'] ?? '', 'nicht beantwortet') && !isset($D::stand($k, $eva, $praxisName)['ende']), 'ohne Antwort beendet: ' . json_encode($st));
$D::starten($k, $max, "tablet:$tid", 'anna', $praxisName);
$D::abbrechen($k, $max, $laeuft($max), $praxisName);
check(!isset($D::stand($k, $max, $praxisName)['ende']), 'am PC abgebrochen: kein Hinweis');
Speicher::pdo()->prepare("UPDATE einladungen SET geaendert = 5 WHERE vertretung = 'daten'")->execute(); Einladungen::aufraeumen();
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE vertretung = 'daten'")->fetchColumn() === 0, 'nicht Beantwortetes wird gelöscht');

// ---- Fachbausteine und die Fassung des Briefkastens ----------------------------------------------------------------------------
check(Postfach::fassung() === trim((string)file_get_contents($repo . '/briefkasten/VERSION')), 'Fassung aus dem Abgleich gemerkt');
$fbId = Boegen::speichern(0, 'Rauchen und Größe', '', true, $fach, 'anna');
$fbP = ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'pid' => 'fach-1'];
foreach (['0.1.0-beta.17', '0.1.0-beta.9', ''] as $alteF) {
    Speicher::setzen('bk_version', $alteF);
    try { Einladungen::anlegen($k, $fbId, $fbP, false, 'anna'); check(false, 'neuer Baustein an alten Briefkasten'); } catch (InvalidArgumentException $x) { check(str_starts_with($x->getMessage(), 'Bitte zuerst den Briefkasten aktualisieren'), $x->getMessage()); }
}
check(Fachbaustein::sperre($probe) === '', 'Bögen ohne neue Bausteine gehen weiter an jeden Briefkasten');
Speicher::setzen('bk_version', '0.1.0-beta.18');
$fe = Einladungen::anlegen($k, $fbId, $fbP, false, 'anna')['id'];
Speicher::setzen('bk_version', '0.1.0-beta.17');
$fHeld = array_filter([Einladungen::eins($fe)], static fn($e) => Fachbaustein::sperre($e['bogen']) !== '');
$fs = Einladungen::abgleichen($k, 'Praxis Dr. med. Erika Beispiel');
if (version_compare(trim((string)file_get_contents($repo . '/briefkasten/VERSION')), Fachbaustein::AB['rauchen'], '<')) {
    // Stand vor der neuen Fassung des Briefkastens: zurückgehalten statt halb verschickt
    check(!$fs['ok'] && str_contains($fs['meldung'], 'Briefkasten aktualisieren') && Einladungen::eins($fe)['status'] === 'neu', 'zurückgehalten: ' . $fs['meldung']);
    Einladungen::zurueckziehen($fe);
} else {
    check(count($fHeld) === 1 && $fs['ok'] && Einladungen::eins($fe)['status'] === 'offen', 'nach der Aktualisierung geht die zurückgehaltene Einladung von selbst hinaus');
    [$code, $auf] = bk($url, '/f/' . $fe . '/oeffnen', ['code' => '']);
    check($code === 200 && array_column($auf['bogen']['bausteine'], 'typ') === ['rauchen', 'janein', 'koerper'], 'Bogen im Briefkasten');
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $fe, 'geburtsdatum' => '1970-04-01', 'antworten' => $fj['senden']], $auf['schluessel'], $fe);
    [$code] = bk($url, '/f/' . $fe . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
    check($code === 200 && Einladungen::abgleichen($k, 'Praxis')['ok'] && Einladungen::antworten($k, Einladungen::eins($fe))['antworten'] === $fj['senden'], 'ausgefüllt zurück in der Praxis');
    $mp = ['pid' => 'fach-1'] + Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm']);
    Mappe::ausFragebogen($k, $mp);
    $ma = Mappe::angaben($k, $mp['schluessel']);
    check(array_map(static fn($n) => $ma[$n]['w'] ?? null, ['groesse', 'gewicht', 'raucher']) == [178, 82.5, 1], 'Scores bekommen Größe, Gewicht und Raucherstatus: ' . json_encode($ma));
    Einladungen::loeschen($fe);
}
Boegen::loeschen($fbId);

// ---- Wege: Versicherung, Vertretung, „Patient fragen“, Schutz „immer bei Privat“ (22.12.2026) ------------------------------------
$wj = static function (array $bogen, array $antworten) use ($repo): string {
    return (string)shell_exec('node -e ' . escapeshellarg('const f = require(process.argv[1]); process.stdout.write(f.folge(JSON.parse(process.argv[2]), JSON.parse(process.argv[3])).map(x => x.id).join(","));')
        . ' ' . escapeshellarg($repo . '/briefkasten/public/formular.js') . ' ' . escapeshellarg((string)json_encode($bogen)) . ' ' . escapeshellarg((string)json_encode((object)$antworten)));
};
$wRoh = ['titel' => 'Aufnahme', 'einleitung' => 'Allgemein', 'kuerzel' => 'FB', 'bausteine' => [
    ['id' => 'grund', 'typ' => 'text', 'frage' => 'Weshalb kommen Sie?', 'pflicht' => true, 'nur' => ['versicherung' => ['gesetzlich', 'privat'], 'vertretung' => '']],
    ['id' => 'ha', 'typ' => 'text', 'frage' => 'Ihre Hausarztpraxis?', 'nur' => ['vertretung' => 'nein']],
    ['id' => 'hav', 'typ' => 'text', 'frage' => 'Wo sind Sie sonst in Behandlung?', 'pflicht' => true, 'nur' => ['vertretung' => 'ja']],
    ['id' => 'strasse', 'typ' => 'text', 'frage' => 'Straße', 'pflicht' => true, 'nur' => ['versicherung' => ['privat']], 'immer_privat' => true],
    ['id' => 'selbst', 'typ' => 'janein', 'frage' => 'Rechnung an Sie selbst?', 'pflicht' => true, 'nur' => ['versicherung' => ['privat']], 'immer_privat' => true],
    ['id' => 'an', 'typ' => 'text', 'frage' => 'An wen sonst?', 'pflicht' => true, 'wenn' => ['id' => 'selbst', 'wert' => 'nein'], 'nur' => ['versicherung' => ['privat']], 'immer_privat' => true],
    ['id' => 'karte', 'typ' => 'janein', 'frage' => 'Gesundheitskarte dabei?', 'nur' => ['versicherung' => ['gesetzlich'], 'alter_min' => 18]],
], 'faelle' => ['privat' => ['einleitung' => 'Mit Rechnung'], 'vertretung' => ['titel' => 'Vertretungsbogen', 'einleitung' => 'Wir vertreten heute'], 'erfunden' => ['titel' => 'x'], 'gesetzlich' => ['titel' => '']],
    'sprachen' => ['en' => ['titel' => 'Form', 'einleitung' => 'General', 'bausteine' => ['grund' => ['frage' => 'Why?'], 'strasse' => ['frage' => 'Street']], 'faelle' => ['vertretung' => ['titel' => 'Locum form'], 'gesetzlich' => ['titel' => 'weg']]]]];
$w = Boegen::pruefen($wRoh);
check(Boegen::pruefen(json_decode((string)json_encode($w), true)) === $w, 'Wege: Export und Import ändern nichts');
check(!isset($w['bausteine'][0]['nur']) && $w['bausteine'][1]['nur'] === ['vertretung' => 'nein'] && $w['bausteine'][6]['nur'] === ['alter_min' => 18, 'versicherung' => ['gesetzlich']] && array_keys($w['faelle']) === ['privat', 'vertretung']
    && $w['sprachen']['en']['faelle'] === ['vertretung' => ['titel' => 'Locum form']], 'Wege: nur bekannte Angaben: ' . json_encode($w['faelle']));
$ids = static fn(array $b) => array_column($b["bausteine"], "id");
$fall = static fn(string $v, bool $x): array => Boegen::fuerPatient($w, '', 40, Wege::pruefen($w, ['versicherung' => $v, 'vertretung' => $x]));
foreach ([['gesetzlich', false, 'grund,ha,karte'], ['privat', false, 'grund,ha,strasse,selbst,an'], ['gesetzlich', true, 'grund,hav,karte'], ['privat', true, 'grund,hav,strasse,selbst,an'], ['fragen', true, 'versfrage,grund,hav,strasse,selbst,an,karte']] as [$v, $x, $soll]) {
    check(implode(',', $ids($fall($v, $x))) === $soll, "Fall $v/" . json_encode($x) . ': ' . implode(',', $ids($fall($v, $x))));
}
check(Boegen::fuerPatient($w, '', 40)['bausteine'] === $w['bausteine'], 'ohne Wahl bleibt der Bogen, wie er ist');
$pv = $fall('privat', true);
check($pv['titel'] === 'Vertretungsbogen' && $pv['einleitung'] === 'Wir vertreten heute' && $pv['sprachen']['en']['titel'] === 'Locum form' && $pv['sprachen']['en']['einleitung'] === 'General' && !isset($pv['faelle'], $pv['sprachen']['en']['faelle'])
    && $fall('privat', false)['einleitung'] === 'Mit Rechnung' && !isset($fall('gesetzlich', false)['titel']), 'Titel und Einleitung je Fall, auch übersetzt');
check(Wege::wahl($w) === ['versicherung' => true, 'vertretung' => true] && Wege::wahl(['versicherung' => 'privat'] + $w)['versicherung'] === false && Wege::wahl(Boegen::pruefen(['bausteine' => [['typ' => 'text', 'frage' => 'x']]])) === ['versicherung' => false, 'vertretung' => false]
    && Wege::zahlen($w) === ['gesetzlich|0' => 3, 'gesetzlich|1' => 3, 'privat|0' => 5, 'privat|1' => 5, 'fragen|0' => 7, 'fragen|1' => 7], 'was zu wählen ist, Zahl der Fragen: ' . json_encode(Wege::zahlen($w)));
// „Patient fragen“: Server und Browser rechnen gleich, auch nach „Zurück“ (Antworten auf ausgeblendete Fragen zählen nicht)
$fr = $fall('fragen', false);
$frBk = Boegen::fuerBriefkasten($fr);
check($fr['bausteine'][0]['typ'] === 'auswahl' && $fr['bausteine'][0]['pflicht'] && $fr['sprachen']['en']['bausteine']['versfrage']['optionen'] === ['Statutory (public) insurance', 'Private insurance or self-paying'], 'Frage nach der Versicherung, auch übersetzt');
foreach ([[[], 'versfrage,grund,ha'], [['versfrage' => 0], 'versfrage,grund,ha,karte'], [['versfrage' => 1], 'versfrage,grund,ha,strasse,selbst'], [['versfrage' => 1, 'selbst' => 'nein'], 'versfrage,grund,ha,strasse,selbst,an'], [['versfrage' => 0, 'selbst' => 'nein'], 'versfrage,grund,ha,karte']] as [$a, $soll]) {
    check($wj($frBk, $a) === $soll, 'Patient fragen im Browser ' . json_encode($a) . ': ' . $wj($frBk, $a));
}
check(!str_contains((string)json_encode($frBk), 'immer_privat') && !str_contains((string)json_encode($frBk), '"nur"') && !str_contains((string)json_encode($frBk), '"versfrage":true'), 'der Briefkasten erfährt nichts von der Einteilung');
check(array_keys(Boegen::antwortenPruefen($fr, ['versfrage' => 0, 'grund' => 'x', 'strasse' => 'Weg 1', 'selbst' => 'nein', 'an' => 'y'])) === ['versfrage', 'grund'], 'gesetzlich: Privat-Fragen weder Pflicht noch übernommen');
try { Boegen::antwortenPruefen($fr, ['versfrage' => 1, 'grund' => 'x']); check(false, 'Privat ohne Anschrift angenommen'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'Straße'), 'privat: Anschrift ist Pflicht'); }
check(Wege::versicherung($fr, ['versfrage' => 1]) === 'privat' && Wege::versicherung($fr, []) === '' && Wege::versicherung(['versicherung' => 'gesetzlich', 'bausteine' => []], []) === 'gesetzlich'
    && Zentral::wahl(['bogen' => $fr], ['antworten' => ['versfrage' => 0]])['versicherung'] === 'gesetzlich', 'Versicherung fürs Verzeichnis: Wahl oder Antwort');
// Schutz „immer bei Privat“: auch wenn nur die Frage davor fehlt
check(Wege::luecken($w) === [], 'geschützte Fragen vollständig');
$wl = $w; $wl['bausteine'][4]['nur']['vertretung'] = 'nein';
check(Wege::luecken($wl) === ['Rechnung an Sie selbst?', 'An wen sonst?'], 'Lücke in der Vertretung: ' . json_encode(Wege::luecken($wl), JSON_UNESCAPED_UNICODE));
// Sammelbogen: die Frage nach der Versicherung nur einmal, die Antwort gilt für beide Teile
$wsb = \PraxisherzFragebogen\Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $fr], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $fr]]);
check(count(array_filter($wsb['bogen']['bausteine'], static fn($b) => $b['versfrage'] ?? false)) === 1, 'Versicherung im Sammelbogen nur einmal gefragt');
$wsN = array_values(array_filter($wsb['bogen']['bausteine'], static fn($b) => $b['frage'] === 'An wen sonst?'));
$wsS = array_values(array_filter($wsb['bogen']['bausteine'], static fn($b) => $b['frage'] === 'Rechnung an Sie selbst?'));
check($wsN[1]['wenn']['id'] === $wsS[1]['id'] && $wsN[1]['und']['id'] === 'versfrage' && $wsS[1]['wenn']['id'] === 'versfrage', 'zweite Bedingung im Sammelbogen richtig zugeordnet');
$wsT = \PraxisherzFragebogen\Sammelbogen::aufteilen($wsb['teile'], ['antworten' => ['versfrage' => 1]]);
check($wsT[0]['inhalt']['antworten'] === ['versfrage' => 1] && $wsT[1]['inhalt']['antworten'] === ['versfrage' => 1], 'Antwort in beiden Teilen');
// Einladung: Wahl der Praxis, Titel je Fall, unbekannte Versicherung ⇒ der Bogen fragt
$wId = Boegen::speichern(0, 'Aufnahme alle Fälle', '', true, $w, 'anna');
$wAlt = Speicher::wert('bk_version');
Speicher::setzen('bk_version', '9.9.9');
$wP = ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01'];
$wE = Einladungen::eins(Einladungen::anlegen($k, $wId, $wP + ['wege' => [$wId => ['versicherung' => 'privat', 'vertretung' => true]]], false, 'anna')['id']);
check($wE['titel'] === 'Vertretungsbogen' && $wE['bogen']['versicherung'] === 'privat' && $wE['bogen']['weg'] === ['versicherung' => 'privat', 'vertretung' => true] && Wege::text($wE['bogen']['weg']) === 'Privat · Vertretung'
    && Zentral::wahl($wE, ['antworten' => []])['versicherung'] === 'privat', 'Einladung privat in der Vertretung');
$wF = Einladungen::eins(Einladungen::anlegen($k, $wId, $wP, false, 'anna')['id']);
check($wF['bogen']['bausteine'][0]['id'] === 'versfrage' && $wF['titel'] === 'Aufnahme alle Fälle' && $wF['bogen']['versicherung'] === '', 'unbekannt: der Bogen fragt den Patienten');
foreach ([$wE, $wF] as $x) Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$x['id']]);
Speicher::setzen('bk_version', '0.1.0-beta.17');
if (\PraxisherzFragebogen\Postfach::eingerichtet()) try { Einladungen::anlegen($k, $wId, $wP, false, 'anna'); check(false, 'zu alter Briefkasten'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), '0.1.0-beta.18'), 'zweite Bedingung braucht den neuen Briefkasten'); }
Speicher::setzen('bk_version', $wAlt);
Boegen::loeschen($wId);

// ---- Kurzfassung für den Arzt ------------------------------------------------------------------------------------------------------
$kz = Boegen::pruefen(['bausteine' => [
    ['id' => 'all', 'typ' => 'janein', 'frage' => 'Haben Sie Allergien?', 'kurz' => 'Allergien:', 'arzt' => 'allergie'],
    ['id' => 'allw', 'typ' => 'text', 'frage' => 'Welche?', 'kurz' => 'Allergien', 'wenn' => ['id' => 'all', 'wert' => 'ja'], 'arzt' => 'allergie'],
    ['id' => 'warn', 'typ' => 'mehrfach', 'frage' => 'Trifft etwas zu?', 'arzt' => 'warnzeichen', 'optionen' => [['text' => 'Plötzlicher, heftigster Kopfschmerz', 'arzt' => true], ['text' => ''], ['text' => 'Fieber', 'arzt' => true], ['text' => 'Nichts davon']]],
    ['id' => 'medw', 'typ' => 'textlang', 'frage' => 'Medikamente?', 'kurz' => 'Medis', 'arzt' => 'blutverduenner'],
    ['id' => 'schw', 'typ' => 'auswahl', 'frage' => 'Schwanger?', 'kurz' => 'Schwanger:', 'arzt' => 'hinweis', 'optionen' => [['text' => 'Nein'], ['text' => 'Ja', 'arzt' => true]]],
    ['id' => 'd1', 'typ' => 'janein', 'frage' => 'Traurig?', 'arzt' => 'zweifragen'], ['id' => 'd2', 'typ' => 'janein', 'frage' => 'Weniger Freude?', 'arzt' => 'zweifragen'],
    ['id' => 'imp', 'typ' => 'janein', 'frage' => 'Geimpft?', 'arzt' => 'hinweis', 'arzt_nein' => true],
    ['id' => 'z', 'typ' => 'zahl', 'frage' => 'Zahl', 'arzt' => 'hinweis'], ['id' => 'o', 'typ' => 'auswahl', 'frage' => 'ohne Wahl', 'arzt' => 'hinweis', 'optionen' => [['text' => 'a'], ['text' => 'b']]],
]]);
$kzT = static fn(array $a, array $mehr = []): string => \PraxisherzFragebogen\Kurzfassung::text($kz, ['antworten' => $a] + $mehr);
check(Boegen::pruefen($kz) === $kz && !isset($kz['bausteine'][8]['arzt'], $kz['bausteine'][9]['arzt']) && ($kz['bausteine'][2]['optionen'][1] ?? []) === ['text' => 'Fieber', 'punkte' => 0, 'arzt' => true], 'Hervorheben geprüft: ' . json_encode($kz['bausteine'][2]));
$voll = ['all' => 'ja', 'allw' => 'Penicillin, Nüsse', 'warn' => [0], 'medw' => "Ramipril 5 mg\nXarelto 20mg, ass100", 'schw' => 1, 'd1' => 'ja', 'd2' => 'ja', 'imp' => 'nein'];
check($kzT($voll) === "ALLERGIEN: PENICILLIN, NÜSSE\nWARNZEICHEN: PLÖTZLICHER, HEFTIGSTER KOPFSCHMERZ\nMögliche Blutverdünner (aus der Medikamentenangabe): Xarelto, ASS\nSchwanger: Ja\nGeimpft?: Nein\nZwei-Fragen-Test (Stimmung): beide Fragen mit Ja beantwortet", $kzT($voll));
$kzA = Boegen::akteText($kz, ['antworten' => $voll], 'Aufnahme');
check(str_starts_with($kzA, "ALLERGIEN: PENICILLIN, NÜSSE\nWARNZEICHEN: ") && str_contains($kzA, "\nAufnahme\n") && str_contains($kzA, 'Allergien: Penicillin, Nüsse') && !str_contains($kzA, 'ACHTUNG'), 'erste Zeilen im Akteneintrag, darunter alles im Wortlaut: ' . $kzA);
check($kzT(['all' => 'nein', 'warn' => [2], 'medw' => 'Ramipril, Assistent', 'schw' => 0, 'd1' => 'ja', 'd2' => 'nein', 'imp' => 'ja']) === '' && Boegen::akteText($kz, ['antworten' => ['all' => 'nein']], 'A') === "A\nAllergien:: Nein", 'nichts Auffälliges: keine Zeile, kein Befund');
check($kzT(['all' => 'ja']) === 'ALLERGIEN: JA, OHNE NÄHERE ANGABE' && $kzT(['all' => 'ja', 'allw' => 'Keine Allergien bekannt.']) === 'ALLERGIEN: JA, OHNE NÄHERE ANGABE'
    && $kzT(['all' => 'ja'], ['unklar' => ['allw' => 'Penicillin …']]) === 'ALLERGIEN: PENICILLIN … (BITTE PRÜFEN)' && $kzT(['all' => 'ja', 'allw' => 'Пеніцилін'], ['uebersetzt' => ['allw' => 'Penicillin']]) === 'ALLERGIEN: ПЕНІЦИЛІН [ÜBERSETZUNG: PENICILLIN]', 'Allergie ohne Angabe, unklar, übersetzt');
check(\PraxisherzFragebogen\Kurzfassung::blutverduenner('Eliquis5mg, Apixaban-ratiopharm, klasse, Assugrin') === ['Eliquis', 'Apixaban'], 'nur ganze Wörter: ' . json_encode(\PraxisherzFragebogen\Kurzfassung::blutverduenner('Eliquis5mg, Apixaban-ratiopharm, klasse, Assugrin')));
check(!str_contains((string)json_encode(Boegen::fuerBriefkasten($kz)), 'arzt'), 'der Briefkasten erfährt nichts vom Hervorheben');
// Eine hervorgehobene Folgefrage (Notfallset, Schweregrad) ersetzt die Zeile nur, wenn sie selbst die Allergie nennt
$kzF = Boegen::pruefen(['bausteine' => [['id' => 'all', 'typ' => 'janein', 'frage' => 'Haben Sie Allergien?', 'kurz' => 'Allergien', 'arzt' => 'allergie'],
    ['id' => 'allw', 'typ' => 'text', 'frage' => 'Welche?', 'arzt' => 'allergie', 'wenn' => ['id' => 'all', 'wert' => 'ja']],
    ['id' => 'set', 'typ' => 'janein', 'frage' => 'Notfallset?', 'arzt' => 'hinweis', 'wenn' => ['id' => 'all', 'wert' => 'ja']],
    ['id' => 'atem', 'typ' => 'janein', 'frage' => 'Atemnot dabei?', 'arzt' => 'warnzeichen', 'wenn' => ['id' => 'all', 'wert' => 'ja']]]]);
$kzTF = static fn(array $a): string => \PraxisherzFragebogen\Kurzfassung::text($kzF, ['antworten' => $a]);
check(str_contains($kzTF(['all' => 'ja', 'allw' => '', 'set' => 'ja', 'atem' => 'ja']), 'ALLERGIEN: JA') && str_contains($kzTF(['all' => 'ja', 'atem' => 'ja']), 'WARNZEICHEN: '), 'Allergie bleibt neben einer anderen hervorgehobenen Folgefrage: ' . $kzTF(['all' => 'ja', 'set' => 'ja', 'atem' => 'ja']));
check(substr_count($kzTF(['all' => 'ja', 'allw' => 'Penicillin', 'set' => 'ja']), 'ALLERGIEN') === 1 && str_contains($kzTF(['all' => 'ja', 'allw' => 'Penicillin', 'set' => 'ja']), 'ALLERGIEN: PENICILLIN'), 'mit Angabe keine zweite Zeile');
foreach (['Nein, danke', 'keine Angabe', 'Nicht bekannt', 'nichts bekannt', 'keine!', 'k. A.', '-', 'Nein, keine Allergien', 'No', 'yok', 'Ні'] as $x) check(\PraxisherzFragebogen\Kurzfassung::nichts($x), "verneint: $x");
foreach (['Allergien bekannt', 'Penicillin, sonst keine', 'keine Ahnung, irgendein Antibiotikum', 'Nüsse', 'Nickel', 'Pollen (nicht schlimm)', 'Novalgin'] as $x) check(!\PraxisherzFragebogen\Kurzfassung::nichts($x), "nicht verneint: $x");
// Sehr lange Angaben: Kurzfassung und Antworten passen in den Eintrag, Gekürztes ist gekennzeichnet
$kzL = Boegen::akteText($kz, ['antworten' => ['allw' => str_repeat('Gräser und Pollen, ', 150), 'schw' => 1] + $voll], 'Aufnahme');
check(mb_strlen($kzL) <= 4000 && str_contains($kzL, 'gekürzt') && str_contains($kzL, 'Schwanger') && str_contains($kzL, "\nAufnahme\n"), 'langer Eintrag nie still abgeschnitten: ' . mb_strlen($kzL));
// Schutz „immer bei Privat“: auch Alter, Geschlecht und eine ungeschützte Frage davor sind Lücken
$lueck = static fn(array $b): array => array_values(\PraxisherzFragebogen\Wege::luecken(Boegen::pruefen(['versicherung' => '', 'bausteine' => $b])));
$pv = ['id' => 'str', 'typ' => 'text', 'frage' => 'Straße', 'nur' => ['versicherung' => ['privat']], 'immer_privat' => true];
check($lueck([$pv]) === [] && $lueck([['nur' => ['versicherung' => ['privat'], 'alter_min' => 18]] + $pv]) !== [] && $lueck([['nur' => ['versicherung' => ['privat'], 'geschlecht' => ['w']]] + $pv]) !== []
    && $lueck([['id' => 'x', 'typ' => 'janein', 'frage' => 'Umgezogen?'], $pv + ['wenn' => ['id' => 'x', 'wert' => 'ja']]]) !== []
    && $lueck([['id' => 'x', 'typ' => 'janein', 'frage' => 'Andere Rechnungsanschrift?', 'immer_privat' => true, 'nur' => ['versicherung' => ['privat']]], $pv + ['wenn' => ['id' => 'x', 'wert' => 'ja']]]) === [], 'Lücken durch Alter, Geschlecht, Frage davor');
foreach (['aufnahme', 'aufnahmelang', 'privat', 'vertretung', 'reise'] as $mu) {
    $mb = array_column(Boegen::pruefen(Muster::alle()[$mu])['bausteine'], 'arzt', 'id');
    check(($mb['all'] ?? '') === 'allergie' && ($mb['allw'] ?? '') === 'allergie' && ($mb['schw'] ?? '') === 'hinweis' && ($mb['medw'] ?? '') === 'blutverduenner', "Muster $mu mit Vorbelegung für den Arzt");
}
check(\PraxisherzFragebogen\Kurzfassung::text(Boegen::pruefen(Muster::dateien()['kopfschmerz']), ['antworten' => ['warn' => [0, 7]]]) !== '' && \PraxisherzFragebogen\Kurzfassung::text(Boegen::pruefen(Muster::dateien()['kopfschmerz']), ['antworten' => ['warn' => [7]]]) === '', 'Warnzeichen im Kopfschmerzbogen');

// ---- Feste Links ohne Patientenbezug (/n/<name>): anlegen, ausfüllen, „Ohne Patient“, zuordnen ------------------------------------------
$F = \PraxisherzFragebogen\FesteLinks::class;
Postfach::einrichten($k, $url, $geheim);
check(Einladungen::abgleichen($k, $praxisName)['ok'] && $F::moeglich(), 'Briefkasten sagt, dass er feste Links kann');
$fb = Boegen::speichern(0, 'Reise & Impfung (Übersicht)', '', true, ['einleitung' => 'Hallo', 'bausteine' => [
    ['id' => 'grund', 'typ' => 'text', 'frage' => 'Wohin?', 'pflicht' => true],
    ['id' => 'schw', 'typ' => 'janein', 'frage' => 'Schwanger?', 'pflicht' => true, 'nur' => ['geschlecht' => ['w', 'd'], 'alter_min' => 12, 'alter_max' => 55]],
    ['id' => 'schww', 'typ' => 'text', 'frage' => 'Welche Woche?', 'wenn' => ['id' => 'schw', 'wert' => 'ja']],
    ['id' => 'tel', 'typ' => 'telefon', 'frage' => 'Handynummer']]], 'anna');
$F::schalten($k, $fb, true);
$l = $F::zumBogen($fb);
check($l['name'] === 'reise-impfung-uebersicht' && $F::name('Reise & Impfung (Übersicht)') === 'reise-impfung-uebersicht-2' && $F::name('Ж') === 'fragebogen' && !str_contains($l['geheim'], 'PRIVATE'), 'Name aus dem Titel, eindeutig; Schlüssel verschlüsselt');
check(Einladungen::abgleichen($k, $praxisName)['ok'], 'Link übertragen');
[$code, $auf] = bk($url, '/n/' . $l['name'] . '/oeffnen', []);
check($code === 200 && $auf['id'] === $l['id'] && $auf['titel'] === 'Reise & Impfung (Übersicht)' && $auf['praxis'] === $praxisName && $auf['bogen']['versicherung_fragen'] === true && $auf['bogen']['vorbelegen'] === ['handy' => 'tel']
    && ($auf['bogen']['bausteine'][1]['nur'] ?? null) == ['geschlecht' => ['w', 'd'], 'alter_min' => 12, 'alter_max' => 55], 'Bogen mit Alter und Geschlecht: ' . json_encode($auf));
$fSenden = static function (array $stamm, array $antworten) use ($repo, $url, $l): array {
    [, $auf] = bk($url, '/n/' . $l['name'] . '/oeffnen', []);
    $b = browser($repo, $auf['ticket'], $auf['bits'], ['v' => 1, 'id' => $l['id'], 'stand' => $auf['stand'], 'stamm' => $stamm, 'geburtsdatum' => $stamm['geburtsdatum'] ?? '', 'sprache' => 'de', 'antworten' => $antworten], $auf['schluessel'], $l['id']);
    check(str_ends_with(\PraxisherzFragebogen\FesteLinks::url($l), '/n/' . $l['name'] . '#' . $b['abdruck']), 'Abdruck im Link');
    return bk($url, '/n/' . $l['name'] . '/senden', ['ticket' => $auf['ticket'], 'zahl' => $b['zahl'], 'webseite' => '', 'paket' => $b['paket']], time() + 20);
};
$neuStamm = ['neu' => true, 'vorname' => 'Frieda', 'nachname' => 'Neuling', 'geburtsdatum' => '1990-05-04', 'geschlecht' => 'w', 'strasse' => 'Beispielweg 1', 'plz' => '12345', 'ort' => 'Musterstadt', 'handy' => '0170 7654321', 'email' => 'frieda@example.org', 'versicherung' => 'privat'];
check($fSenden($neuStamm, ['grund' => 'Peru', 'schw' => 'nein'])[0] === 200 && $fSenden(['neu' => false, 'vorname' => 'Karl', 'nachname' => 'Schonda', 'geburtsdatum' => '1950-01-02'], ['grund' => 'Rom'])[0] === 200
    && $fSenden(['neu' => false, 'vorname' => '', 'nachname' => 'Ohne', 'geburtsdatum' => '1950-01-02'], ['grund' => 'x'])[0] === 200, 'drei Bögen abgeschickt');
check(!str_contains((string)$db->query("SELECT group_concat(paket) FROM feste_antworten")->fetchColumn(), 'Neuling'), 'im Briefkasten nur Geheimtext');
$festPaket = $db->query('SELECT link, paket, zeit FROM feste_antworten ORDER BY nr LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$vorher = Einladungen::zaehler();
$kasseVorher = glob(\PraxisherzFragebogen\Rechnungsversand::$austausch . '/versand/*.json') ?: [];
$s = Einladungen::abgleichen($k, $praxisName);
check($s['ok'] && $s['neu'] === 2 && (int)$db->query('SELECT COUNT(*) FROM feste_antworten')->fetchColumn() === 0, 'zwei abgeholt, der ohne Vornamen verworfen, alles quittiert: ' . json_encode($s));
$z = Einladungen::zaehler();
check($z['ohne'] === 2 && $z['ausgefuellt'] === $vorher['ausgefuellt'] && count(Einladungen::liste('ohne')) === 2 && $F::liste()[0]['monat_zahl'] === 2, 'nur unter „Ohne Patient“ gezählt');
// Dasselbe Paket unter neuen Kennungen, fremde Stände, falsche Typen, voller Eingang
$festPaket['paket'] = json_decode($festPaket['paket'], true);
$kopien = array_map(static fn(int $i): array => ['kennung' => sprintf('%022d', $i)] + $festPaket, range(1, 5));
$fl = $F::uebernehmen($k, $kopien);
check($fl['neu'] === 0 && count($fl['quittung']) === 5 && Einladungen::zaehler()['ohne'] === 2, 'dasselbe Paket nur einmal: ' . json_encode($fl));
$fl = $F::uebernehmen($k, [['kennung' => sprintf('%022d', 6), 'link' => $l['id'], 'paket' => ['v' => 1, 'epk' => [], 'iv' => [], 'ct' => []]], ['kennung' => sprintf('%022d', 7), 'link' => []], 'x']);
check($fl['verworfen'] === 2 && count($fl['quittung']) === 2, 'falsche Typen werden verworfen, nicht aufgehoben');
$standVor = Speicher::wert('bk_feste_stand');
$F::standMerken([$l['id'] => 'kein Stand', str_repeat('x', 5000) => str_repeat('y', 5000)], []);
check(Speicher::wert('bk_feste_stand') === '{}', 'fremde Angaben zu festen Links werden nicht gespeichert');
Speicher::setzen('bk_feste_stand', $standVor);
Speicher::pdo()->exec("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 998) INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, geaendert, vertretung, wege) SELECT 'voll' || i, 0, 'x', '{}', 'x', '1990-01-01', '', '', 'ausgefuellt', 1, 1, '', 1, 'link', 'voll' FROM n");
$fl = $F::uebernehmen($k, $kopien);
check($fl['voll'] && $fl['quittung'] === [] && (bool)array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => str_contains($h['titel'], 'ist voll') && $h['stufe'] === 'err'), 'voll: bleibt im Briefkasten, roter Hinweis');
Speicher::pdo()->exec("DELETE FROM einladungen WHERE wege = 'voll'");
$nach = array_column(Einladungen::liste('ohne'), null, 'name');
$fe = Einladungen::eins($nach['Frieda Neuling']['id']);
$fi = Einladungen::antworten($k, $fe);
check((int)$fe['geb_ok'] === -1 && $fe['nummer'] === '' && $fi['stamm']['ort'] === 'Musterstadt' && $fi['antworten'] === ['grund' => 'Peru', 'schw' => 'nein'] && $fe['bogen']['versicherung'] === 'privat', 'Angaben und Antworten: ' . json_encode($fi));
check(!in_array('schw', array_column(Einladungen::eins($nach['Karl Schonda']['id'])['bogen']['bausteine'], 'id'), true), 'Fragen nach Alter und Geschlecht wie bei der Einladung');
check($F::fuerPatient(['name' => 'Neuling, Frieda', 'geburtsdatum' => '1990-05-05']) === [] && $F::fuerPatient(['name' => 'Frida Neuling', 'geburtsdatum' => '1990-05-04']) === [], 'Vorschlag nur bei Name UND Geburtsdatum');
$fp = ['nummer' => '4711', 'name' => 'Frieda Neuling', 'geburtsdatum' => '1990-05-04'];
check(count($F::fuerPatient($fp)) === 1, 'Vorschlag bei gleichem Namen und Geburtsdatum');
$F::ablehnen($fe['id'], ['nummer' => '4712'] + $fp);
check(count($F::fuerPatient($fp)) === 1 && $F::fuerPatient(['nummer' => '4712'] + $fp) === [], '„Nein“ gilt nur für diesen Patienten');
check((glob(\PraxisherzFragebogen\Rechnungsversand::$austausch . '/versand/*.json') ?: []) === $kasseVorher, 'vor dem Zuordnen geht nichts weiter');
$F::zuordnen($k, $fe['id'], $fp, 'Anna');
$fe = Einladungen::eins($fe['id']);
check($fe['vertretung'] === '' && (int)$fe['geb_ok'] === 1 && $fe['nummer'] === '4711' && $fe['freigegeben_von'] === '' && Einladungen::kontakt($fe, $fi) === ['telefon' => '0170 7654321', 'email' => 'frieda@example.org'] && Einladungen::zaehler()['ohne'] === 1, 'zugeordnet: ein gewöhnlicher Bogen');
try { $F::zuordnen($k, $fe['id'], $fp, 'Anna'); check(false, 'zweimal zugeordnet'); } catch (InvalidArgumentException) {}
$F::zuordnen($k, $nach['Karl Schonda']['id'], ['name' => 'Karl Schonda', 'geburtsdatum' => '1950-02-01', 'nummer' => '12'], 'Anna');
check(Einladungen::eins($nach['Karl Schonda']['id'])['freigegeben_von'] === 'Anna', 'anderes Geburtsdatum: vermerkt, wer zugeordnet hat');
// Ein vor der Änderung geöffneter Bogen kommt noch an; eine doppelte Lieferung zählt nicht
[, $alt] = bk($url, '/n/' . $l['name'] . '/oeffnen', []);
$fbD = Boegen::eins($fb);
Boegen::speichern($fb, $fbD['titel'], '', true, ['bausteine' => array_merge($fbD['daten']['bausteine'], [['id' => 'mehr', 'typ' => 'text', 'frage' => 'Mehr?']])] + $fbD['daten'], 'anna');
Einladungen::abgleichen($k, $praxisName);
[, $neuAuf] = bk($url, '/n/' . $l['name'] . '/oeffnen', []);
check($neuAuf['stand'] !== $alt['stand'] && count($neuAuf['bogen']['bausteine']) === 5, 'Änderung am Bogen gilt am Link');
$paketAlt = static fn(array $g): array => browser($repo, $alt['ticket'], $alt['bits'], ['v' => 1, 'id' => $l['id'], 'stand' => $alt['stand'], 'stamm' => $g, 'antworten' => ['grund' => 'Oslo', 'schw' => 'nein']], $alt['schluessel'], $l['id'])['paket'];
$liefer = ['kennung' => str_repeat('L', 22), 'link' => $l['id'], 'zeit' => time() - 91 * 86400, 'paket' => $paketAlt($neuStamm)];
check($F::uebernehmen($k, [$liefer])['neu'] === 1 && $F::uebernehmen($k, [$liefer]) === ['quittung' => [str_repeat('L', 22)], 'neu' => 0, 'verworfen' => 0, 'voll' => false] && $F::anzahl() === 1, 'alter Stand gilt, nie doppelt');
$einst(['ohne_tage' => '100']); Einladungen::aufraeumen(); check($F::anzahl() === 1, 'Frist 100 Tage');
$einst(['ohne_tage' => '90']); Einladungen::aufraeumen(); check($F::anzahl() === 0, 'ohne Zuordnung nach 90 Tagen gelöscht');
try { $einst(['ohne_tage' => '3']); check(false, 'Frist zu kurz'); } catch (InvalidArgumentException) {}
$F::schalten($k, $fb, false);
Einladungen::abgleichen($k, $praxisName);
check(bk($url, '/n/' . $l['name'] . '/oeffnen', [])[0] === 404, 'ausgeschaltet: Link zu');
$F::schalten($k, $fb, true);
check($F::zumBogen($fb)['name'] === $l['name'] && $F::zumBogen($fb)['schluessel'] === $l['schluessel'], 'wieder an: dieselbe Adresse');

// Fester Link gegen das Verzeichnis: Abweichende Adresse, Nummer und Einwilligungen nur nach Bestätigung und nie als „schriftlich“
$alsBasis(static function () use ($V) {
    $V::speichern(0, ['nummer' => '901', 'vorname' => 'Lea', 'nachname' => 'Muster', 'geburt' => '01.02.1980', 'tel' => ['0170 1111111'], 'email' => 'lea@example.org'], 'patient', 'Test');
    $V::speichern(0, ['nummer' => '902', 'vorname' => 'Tom', 'nachname' => 'Muster', 'geburt' => '01.02.1980', 'geschlecht' => 'male'], 'patient', 'Test');
});
$foRv = \PraxisherzFragebogen\Rechnungsversand::$austausch . '/versand/';
$foBau = static function (string $id, string $name, string $mail, string $handy) use ($k, $ewB, $ewA): array {
    Speicher::pdo()->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, geaendert, geb_ok, ausgefuellt, antworten, vertretung, fest)
        VALUES (?, 0, 'Versand', ?, ?, '1980-02-01', '', '', 'ausgefuellt', 0, ?, 'Fester Link', ?, -1, ?, ?, 'link', '{\"neu\":false}')")
        ->execute([$id, json_encode($ewB['daten']), $name, time(), time(), time(), $k->verschluesseln((string)json_encode(['antworten' => ['ewmail' => $mail, 'ewhandy' => $handy] + $ewA]), 'antworten')]);
    return Einladungen::eins($id);
};
$foMeld = static function () use ($dp): array { $o = []; foreach (glob("$dp/spool/*.json") ?: [] as $f) { $o = json_decode((string)file_get_contents($f), true); unlink($f); } return $o; };
$foMeld();
$foLea = ['nummer' => '901', 'name' => 'Lea Muster', 'geburtsdatum' => '1980-02-01'];
$foTom = ['nummer' => '902', 'name' => 'Tom Muster', 'geburtsdatum' => '1980-02-01'];
$foStand = static fn(array $e, array $p): array => array_column($F::kontaktVergleich($k, $e, $p), 'stand', 'feld');
$fo = $foBau(str_repeat('a', 22), 'Lea Muster', 'fremd@example.org', '0170/111 11 11');
check($foStand($fo, $foLea) === ['E-Mail' => 'anders', 'Handynummer' => 'gleich'] && $foStand($fo, $foTom) === ['E-Mail' => 'neu', 'Handynummer' => 'neu'] && $foStand($fo, ['nummer' => '', 'name' => 'Nie Da', 'geburtsdatum' => '1980-02-01']) === ['E-Mail' => '', 'Handynummer' => ''], 'Vergleich: ' . json_encode($foStand($fo, $foLea)));
check($F::zuordnen($k, $fo['id'], $foLea, 'Anna') === false && $F::ohneKontakt(Einladungen::eins($fo['id'])), 'abweichende E-Mail ohne Haken: nicht übernommen');
$foM = $foMeld();
check(!array_intersect(['email', 'handy', 'passwort', 'einwilligung', 'rechnung', 'geprueft'], array_keys($foM)) && ($foM['dokumente'] ?? '') !== 'mail' && !str_contains((string)json_encode($foM), 'fremd@'), 'nichts davon ans Verzeichnis: ' . json_encode($foM));
check(Einladungen::kontakt(Einladungen::eins($fo['id']), Einladungen::antworten($k, $fo)) === ['telefon' => '', 'email' => ''] && !is_file($foRv . substr(hash('sha256', $fo['id']), 0, 16) . '.json'), 'auch nicht nach T2med oder an die Kasse');
$fo = $foBau(str_repeat('b', 22), 'Lea Muster', 'fremd@example.org', '0170 1111111');
check($F::zuordnen($k, $fo['id'], $foLea, 'Anna', true) === true, 'mit Haken');
$foM = $foMeld();
check(($foM['kontakt_bestaetigt'] ?? false) === true, 'mit dem Patienten geklärt: im Verzeichnis bestätigt');
check($foM['email'] === 'fremd@example.org' && $foM['einwilligung'] === 'ja' && $foM['einw_quelle'] === 'muendlich' && !is_file($foRv . substr(hash('sha256', $fo['id']), 0, 16) . '.json'), 'bestätigt: Kontakt ja, Einwilligung nur mündlich: ' . json_encode($foM));
$alsBasis(static function () use ($V, $foM) {
    check($V::melden($foM, 'fragebogen') === 'ok', 'Basis nimmt die Meldung an');
    $e = $V::finden('901', '', '', '');
    check($e['email'] === 'fremd@example.org' && $e['einw'] === 'ja' && $e['einw_quelle'] === 'muendlich' && !$V::ohneRueckfrage($e), 'im Verzeichnis nicht schriftlich');
});
$fo = $foBau(str_repeat('c', 22), 'Tom Muster', 'tom@example.org', '0170 2222222');
check($F::zuordnen($k, $fo['id'], $foTom, 'Anna') === true && ($foM = $foMeld())['email'] === 'tom@example.org' && $foM['einw_quelle'] === 'muendlich', 'bekannter Patient ohne Adresse: übernommen, aber nicht schriftlich');
check(Einladungen::eins($fo['id'])['geschlecht'] === 'm', 'nach dem Zuordnen: Geschlecht aus dem Verzeichnis');
$fo = $foBau(str_repeat('d', 22), 'Lea Muster', 'FREMD@example.org', '+49 170 1111111');
check($F::zuordnen($k, $fo['id'], $foLea, 'Anna') === true && !isset(($foM = $foMeld())['einw_quelle']) && $foM['einwilligung'] === 'ja' && !isset($foM['kontakt_bestaetigt']), 'alles wie im Verzeichnis: wie eine Einladung');
Speicher::pdo()->exec("DELETE FROM einladungen WHERE titel = 'Versand' AND bogen_id = 0");

// Editor: fertige Gruppen sind gültige Fragen; Übersetzungen wandern mit ihrer Antwort
foreach (\PraxisherzFragebogen\Muster::gruppen() as $g) {
    // Rauchen, Größe und Gewicht: Den Wortlaut trägt der Editor ein (bausteine.js)
    $x = Boegen::pruefen(['bausteine' => array_map(static fn($b) => $b + ['frage' => 'Vorgabe'], $g['bausteine'])]);
    check(count($x['bausteine']) === count($g['bausteine']) && array_column($x['bausteine'], 'id') === array_column($g['bausteine'], 'id'), 'Gruppe „' . $g['name'] . '“ passt');
}
// Reine Funktionen des Editors (bausteine.js) unter Node
if (trim((string)shell_exec('command -v node')) !== '') {
    exec('node ' . escapeshellarg(__DIR__ . '/bausteine.test.js') . ' 2>&1', $aus, $code);
    check($code === 0, 'bausteine.js: ' . implode("\n", $aus));
}

// ---- Noch nicht aktualisierter Briefkasten (kennt keine Umschläge): alles läuft weiter wie früher, und es steht deutlich da ----
file_put_contents("$dir/alt.php", '<?php header("Content-Type: application/json"); $d = json_decode(file_get_contents("php://input"), true); $da = (array)json_decode((string)@file_get_contents("' . $dir . '/alt.json"), true);
foreach ($d["neu"] ?? [] as $n) { if (!is_array($n["inhalt"]["bogen"] ?? null) || !is_string($n["schluessel"] ?? null)) { http_response_code(400); exit("{\"fehler\":\"Fragebogen fehlt.\"}"); } $da[$n["id"]] = $n; }
file_put_contents("' . $dir . '/alt.json", json_encode($da)); echo json_encode(["ok" => true, "version" => "0.1.0-beta.29", "antworten" => [], "mehr" => false, "offen" => array_keys($da), "daten" => true, "feste" => []]);');
[$altServer, $altPort] = webdienst("$dir/alt.php", "$dir/alt-server.log", $dir, ['PATH' => '/usr/bin:/bin']);
Speicher::pdo()->exec('DELETE FROM einladungen');
$altDort = static fn(): array => (array)json_decode((string)@file_get_contents("$dir/alt.json"), true);
Postfach::einrichten($k, "http://127.0.0.1:$altPort", $geheim);
check(Speicher::wert('bk_umschlag') === '' && !Umschlag::zuAlt(), 'anderer Briefkasten: noch nicht bekannt, was er kann');
$altId = Einladungen::anlegen($k, (int)$aufnahme['id'], $patient, false, 'anna')['id'];
$s = Einladungen::abgleichen($k, $praxisName);
$altE = Einladungen::eins($altId);
check($s['ok'] && $altE['status'] === 'offen' && $altE['anhang'] === '' && is_array($altDort()[$altId]['inhalt']['bogen']) && Einladungen::link($k, $altE) === Postfach::adresse() . '/f/' . $altId . '#' . Einladungen::abdruck($altE['schluessel']), 'älterer Briefkasten: Einladung wie früher');
$altH = array_values(array_filter(Einladungen::hinweise('/fragebogen'), fn($h) => $h['titel'] === 'Fragebogen: Briefkasten aktualisieren'));
check(Umschlag::zuAlt() && count($altH) === 1 && str_contains(json_encode(Postfach::ueberblick(), JSON_UNESCAPED_UNICODE), 'Bitte zuerst den Briefkasten aktualisieren'), 'und das wird klar gemeldet');
// Konnte er es schon und liegt dort wieder eine ältere Fassung: Der Bogen geht nicht unverschlüsselt hinaus, sondern wartet; anderes geht weiter
Speicher::setzen('bk_umschlag', '1');
$altNeu = Einladungen::anlegen($k, (int)$aufnahme['id'], $patient, false, 'anna')['id'];
Einladungen::abgleichen($k, $praxisName);
$s = Einladungen::abgleichen($k, $praxisName);
check(!$s['ok'] && str_starts_with($s['meldung'], 'Bitte zuerst den Briefkasten aktualisieren') && Einladungen::eins($altNeu)['status'] === 'neu' && !isset($altDort()[$altNeu]) && Umschlag::soll(), 'zurückgehalten statt unverschlüsselt: ' . $s['meldung']);
proc_terminate($altServer);
proc_close($altServer);
// Aktualisiert: Die wartende geht verschlüsselt hinaus, die Einladung alter Art behält ihren Link und öffnet weiter
Postfach::einrichten($k, $url, $geheim);
Speicher::setzen('bk_umschlag', '0');
Speicher::pdo()->prepare("UPDATE einladungen SET status = 'neu' WHERE id = ?")->execute([$altId]);
check(Einladungen::abgleichen($k, $praxisName)['ok'] && Umschlag::kann() && Einladungen::eins($altNeu)['status'] === 'offen' && !Umschlag::zuAlt(), 'nach dem Aktualisieren von selbst hinaus');
[$code, $auf] = bk($url, "/f/$altNeu/oeffnen", ['code' => '']);
check($code === 200 && isset($auf['paket'], $auf['bogen']), 'verschlüsselt');
[$code, $auf] = bk($url, "/f/$altId/oeffnen", ['code' => '']);
check($code === 200 && !isset($auf['paket']) && Einladungen::abdruck($auf['schluessel']) === explode('#', Einladungen::link($k, Einladungen::eins($altId)))[1], 'schon verschickter Link alter Art gilt weiter');

// ---- Verbindung trennen: erst abholen, dann ist der Briefkasten leer; beim nächsten Verbinden gehen offene Einladungen wieder hinaus ----
Tablets::anlegen($k, 'Flur');
Einladungen::abgleichen($k, $praxisName);
$bkDb = new PDO("sqlite:$bkDatei");
$bkZahl = static fn(string $t): int => (int)$bkDb->query("SELECT COUNT(*) FROM $t")->fetchColumn();
check($bkZahl('einladungen') >= 2 && $bkZahl('tablets') >= 1, 'vorher liegt dort etwas');
check(Einladungen::trennen($k, $praxisName) && !Postfach::eingerichtet(), 'getrennt');
foreach (['einladungen', 'tablets', 'umfrage', 'feste', 'antworten', 'feste_antworten', 'bewertungen'] as $t) check($bkZahl($t) === 0, "dort liegt noch: $t");
check(Einladungen::eins($altNeu)['status'] === 'offen' && Einladungen::trennen($k, $praxisName), 'hier bleibt die Einladung stehen; ein zweites Mal geschieht nichts');
Postfach::einrichten($k, $url, $geheim);
Einladungen::abgleichen($k, $praxisName);
check(bk($url, "/f/$altNeu/oeffnen", ['code' => ''])[0] === 200, 'wieder verbunden: der Link gilt weiter');
Postfach::einrichten($k, 'http://127.0.0.1:9', $geheim);
check(!Einladungen::trennen($k, $praxisName) && !Postfach::eingerichtet(), 'nicht erreichbar: getrennt, aber gemeldet');

// ---- Antwort mit sehr vielen kleinen Teilen: vor dem Lesen abgelehnt; unerwarteter Abbruch des Abgleichs: rot statt still ----
file_put_contents("$dir/voll.php", '<?php header("Content-Type: application/json"); echo \'{"ok":true,"antworten":[\' . implode(",", array_fill(0, 1000000, "[[]]")) . "]}";');
[$voll, $vollPort] = webdienst("$dir/voll.php", "$dir/voll.log");
Postfach::einrichten($k, "http://127.0.0.1:$vollPort", $geheim);
memory_reset_peak_usage();
$vorPeak = memory_get_usage();
[$ok, , $meldung] = Postfach::abgleich($k, []);
check(!$ok && str_contains($meldung, 'zu groß') && memory_get_peak_usage() - $vorPeak < 40 * 1024 * 1024, 'abgelehnt, ohne viel Speicher: ' . $meldung);
proc_terminate($voll);
Postfach::festhalten(true, '');
$haken = proc_open([PHP_BINARY, $repo . '/modules/fragebogen/lib/haken.php', 'abgleich'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $hr, null, ['PRAXISHERZ_DATEN' => Speicher::$data, 'PATH' => '/usr/bin:/bin']);      // ohne Schlüssel und Verbindungen der Basis: bricht ab
$aus = (string)stream_get_contents($hr[1]);
$hStand = json_decode((string)(new PDO('sqlite:' . Speicher::$data . '/fragebogen.db'))->query("SELECT wert FROM einstellungen WHERE name = 'bk_stand'")->fetchColumn(), true);      // eigene Verbindung: sieht, was der andere Prozess schrieb
check(proc_close($haken) === 1 && str_contains($aus, 'Abgleich: Fehler') && ($hStand['ok'] ?? null) === false && str_contains($hStand['meldung'], 'unerwartet abgebrochen'), 'Abbruch steht im Stand: ' . $aus . json_encode($hStand));
check(str_contains((string)file_get_contents($repo . '/modules/fragebogen/systemd/praxisherz-fragebogen-abgleich.service'), "MemoryMax=640M\nExecStart=/usr/bin/php -d memory_limit=256M "), 'Dienst mit Speichergrenze');
Postfach::trennen();

// ---- Liste mit mehr als einer Seite ----
$pdoL = Speicher::pdo();
$pdoL->exec('DELETE FROM einladungen');
$in = $pdoL->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, vertretung, fest) VALUES (?, 0, 'Reise', '{}', ?, '1990-01-01', '', '', 'ausgefuellt', 1, 1, '', ?, '', -1, 1, ?, '{}')");
$pdoL->beginTransaction();
for ($i = 0; $i < Einladungen::SEITE + 5; $i++) $in->execute([sprintf('%022d', $i), "Muster $i", 1000 + $i, \PraxisherzFragebogen\FesteLinks::MARKE]);
$pdoL->commit();
$s2 = Einladungen::liste('ohne', Einladungen::SEITE);
check(count(Einladungen::liste('ohne')) === Einladungen::SEITE && count($s2) === 5 && $s2[4]['name'] === 'Muster 0', 'ältere stehen auf der zweiten Seite');

echo "Fragebogen: alle Tests bestanden\n";
