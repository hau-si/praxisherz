<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Strichverlauf der Unterschrift (Stiftdaten.php): Schalter, Prüfung, Verschlüsselung mit dem Schlüssel vom Schlüsselblatt, PDF. Nur erfundene Daten.
$repo = dirname(__DIR__, 3);
require $repo . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Boegen, Pdf, Sammelbogen, Speicher, Stiftdaten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-stift-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir; Stiftdaten::$datei = "$dir/stiftdaten.json";
register_shutdown_function(static function () use ($dir): void { array_map('unlink', glob("$dir/*") ?: []); @rmdir($dir); });

$bogen = Boegen::pruefen(['einleitung' => '', 'bausteine' => [['id' => 'text', 'typ' => 'info', 'frage' => 'Vereinbarung', 'text' => 'Erfundener Wortlaut.'], ['id' => 'ja', 'typ' => 'janein', 'frage' => 'Einverstanden?'],
    ['id' => 'sign', 'typ' => 'unterschrift', 'frage' => 'Unterschrift'], ['id' => 'zwei', 'typ' => 'unterschrift', 'frage' => 'Zweite Unterschrift']]]);
$bild = imagecreatetruecolor(200, 60); imagefilledrectangle($bild, 0, 0, 199, 59, 0xffffff); imageline($bild, 10, 40, 180, 20, 0); ob_start(); imagepng($bild); $png = 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
$ant = ['ja' => 'ja', 'sign' => $png, 'zwei' => $png];
$v = ['art' => 'pen', 'breite' => 340, 'hoehe' => 200, 'gekuerzt' => false, 'striche' => [[[0, 100, 200, 300], [12, 150, 210, 450]], [[80, -5, 220, 0]]]];

// Ab Werk an; ohne Datensicherung wird nichts aufgezeichnet, abgeschaltet auch mit ihr nicht
check(Stiftdaten::fuerBogen($bogen) === [] && Stiftdaten::pruefen($bogen, $ant, ['sign' => $v]) === [], 'ohne Datensicherung nichts');
check(Stiftdaten::gewuenscht() && !Stiftdaten::an() && Stiftdaten::fuerBogen($bogen) === [], 'ohne Datensicherung aus');
$schluessel = json_decode((string)shell_exec('cd ' . escapeshellarg("$repo/core/lib") . ' && python3 -B -c ' . escapeshellarg('import json; from praxisherz import stiftschluessel as s; print(json.dumps([s.fuer_modul("erfunden-Passwort-1"), s.geheim("erfunden-Passwort-1").hex()]))')), true);
file_put_contents(Stiftdaten::$datei, json_encode($schluessel[0]));
check(Stiftdaten::an() && Stiftdaten::fuerBogen($bogen) === ['stift' => true], 'ab Werk an');
Speicher::setzen('stift_im_pdf', '');
check(!Stiftdaten::an() && Stiftdaten::fuerBogen($bogen) === [] && Stiftdaten::pruefen($bogen, $ant, ['sign' => $v]) === [], 'abgeschaltet bleibt aus');
Speicher::setzen('stift_im_pdf', '1');
check(Stiftdaten::fuerBogen($bogen) === ['stift' => true] && Stiftdaten::fuerBogen(['bausteine' => [['id' => 'a', 'typ' => 'text']]]) === [], 'an, nur mit Unterschrift');

// Prüfung: Unpassendes fehlt einzeln
$gut = Stiftdaten::pruefen($bogen, $ant, ['sign' => $v + ['mehr' => 'x'], 'zwei' => $v, 'ja' => $v, 'fremd' => $v]);
check($gut === ['sign' => $v, 'zwei' => $v], 'geprüft: ' . json_encode($gut));
check(Stiftdaten::pruefen($bogen, ['ja' => 'ja'], ['sign' => $v]) === [], 'nur zu einer Unterschrift');
foreach (['kein Feld' => 'x', 'Art' => ['art' => 'x'] + $v, 'Breite' => ['breite' => '340'] + $v, 'leer' => ['striche' => []] + $v, 'leerer Strich' => ['striche' => [[]]] + $v, 'Text im Punkt' => ['striche' => [[[0, 'x', 1]]]] + $v,
    'zu kurz' => ['striche' => [[[0, 1]]]] + $v, 'null' => ['striche' => [[[0, 1, 1, null]]]] + $v, 'Druck' => ['striche' => [[[0, 1, 1, 2000]]]] + $v, 'Zahl mit Komma' => ['striche' => [[[0, 1.5, 1]]]] + $v,
    'zu viele' => ['striche' => [array_fill(0, Stiftdaten::PUNKTE_MAX + 1, [0, 1, 1])]] + $v] as $was => $x) check(Stiftdaten::pruefen($bogen, $ant, ['sign' => $x, 'zwei' => $v]) === ['zwei' => $v], "$was: nur dieser fehlt");

// Versiegeln: nichts Lesbares bleibt übrig, mit dem Schlüssel vom Blatt geht es auf (Python wie im Modul Signatur)
$inhalt = ['antworten' => $ant, 'stift' => $gut];
$zu = Stiftdaten::versiegeln($inhalt, $bogen, 'Vereinbarung', 'Erika Beispiel', '1970-04-01', 1790000000);
check(!isset($zu['stift']) && !str_contains(json_encode($zu), 'striche') && array_keys($zu['nachweis']['summen']) === ['sign', 'zwei'] && str_starts_with($zu['nachweis']['roh'], '{"format":"' . Stiftdaten::FORMAT . '"'), 'verschlüsselt');
$auf = static function (string $roh) use ($schluessel): ?array {
    $py = 'import sys,json,base64 as b
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.kdf.hkdf import HKDF
d=json.load(sys.stdin); f=d["format"].encode(); e,p=b.b64decode(d["einmal"]),b.b64decode(d["empfaenger"])
g=ec.derive_private_key(int(sys.argv[1],16),ec.SECP256R1()).exchange(ec.ECDH(),ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(),e))
k=HKDF(algorithm=hashes.SHA256(),length=32,salt=None,info=f+e+p).derive(g)
sys.stdout.buffer.write(AESGCM(k).decrypt(b.b64decode(d["nonce"]),b.b64decode(d["daten"]),f))';
    $p = proc_open(['python3', '-B', '-c', $py, $schluessel[1]], [['pipe', 'r'], ['pipe', 'w']], $r);
    fwrite($r[0], $roh); fclose($r[0]); $o = stream_get_contents($r[1]); proc_close($p);
    return json_decode((string)$o, true);
};
$d = $auf($zu['nachweis']['roh']);
check($d['patient'] === 'Erika Beispiel' && $d['geburtsdatum'] === '01.04.1970' && $d['zeit'] === 1790000000 && str_contains($d['text'], 'Erfundener Wortlaut.') && str_contains($d['text'], "Einverstanden?\nJa") && !str_contains($d['text'], 'base64'), 'Inhalt: ' . json_encode($d));
$roh = base64_decode($d['unterschriften'][0]['sdb']);
check(count($d['unterschriften']) === 2 && $d['unterschriften'][0]['art'] === 'strichverlauf' && hash('sha256', $roh) === $d['unterschriften'][0]['sha256'] && json_decode($roh, true) === $v, 'Verlauf unverändert');

// PDF: Anhang ungepackt, Zeile unter jeder Unterschrift, gültiger Aufbau; ohne Verlauf wie bisher
$e = ['titel' => 'Vereinbarung', 'name' => 'Erika Beispiel', 'geburtsdatum' => '1970-04-01', 'ausgefuellt' => 1790000000, 'geb_ok' => 1, 'freigegeben_von' => '', 'bogen' => $bogen, 'punkte' => null, 'fest' => ''];
$pdf = Pdf::fragebogen($e, $zu, 'Praxis Dr. Beispiel');
check(str_contains($pdf, $zu['nachweis']['roh']) && substr_count($pdf, 'Strichverlauf: ') === 2 && substr_count($pdf, '/EmbeddedFiles') === 1, 'PDF mit Anhang');
if (trim((string)shell_exec('command -v qpdf')) !== '') {
    file_put_contents("$dir/a.pdf", $pdf);
    exec('qpdf --check ' . escapeshellarg("$dir/a.pdf") . ' 2>&1', $aus, $code);
    check($code === 0 && str_contains((string)shell_exec('qpdf --list-attachments ' . escapeshellarg("$dir/a.pdf")), Stiftdaten::NAME), 'qpdf: ' . implode(' ', $aus));
}
$ohne = Pdf::fragebogen($e, ['antworten' => $ant], 'Praxis Dr. Beispiel');
check(!str_contains($ohne, 'Strichverlauf') && !str_contains($ohne, 'EmbeddedFile'), 'PDF ohne Verlauf wie bisher');

// Sammelbogen: jeder Teil bekommt nur seinen Verlauf
$teile = Sammelbogen::aufteilen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $bogen, 'ids' => ['a_sign' => 'sign']], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $bogen, 'ids' => ['b_ja' => 'ja']]],
    ['antworten' => ['a_sign' => $png, 'b_ja' => 'ja'], 'stift' => ['a_sign' => $v], 'sprache' => 'de']);
check($teile[0]['inhalt']['stift'] === ['sign' => $v] && !isset($teile[1]['inhalt']['stift']), 'Sammelbogen');

// Inzwischen kein Schlüssel mehr: Der Verlauf entfällt, die Unterschrift bleibt
unlink(Stiftdaten::$datei);
ini_set('error_log', '/dev/null');
check(Stiftdaten::versiegeln($inhalt, $bogen, 'T', 'N', '', 1) === ['antworten' => $ant], 'nie lesbar gespeichert');

// Browser: gleiche Grenze, kein Hinweis am Feld, zu Großes ohne Verlauf; das Werkzeug zum Öffnen ist in beiden Modulen dasselbe
$js = (string)file_get_contents("$repo/briefkasten/public/formular.js");
check(str_contains($js, 'STIFT_MAX = ' . Stiftdaten::PUNKTE_MAX . ','), 'Punkte gleich');
check(file_get_contents("$repo/modules/signatur/public/assets/stiftdaten.js") === file_get_contents(dirname(__DIR__) . '/public/assets/stiftdaten.js'), 'stiftdaten.js in Signatur und Fragebogen gleich');
if (trim((string)shell_exec('command -v node')) !== '') {
    // Wie daten.js: Unterschrift steht in „daten“; nach dem Drehen (halb so groß) bleibt der zweite Strich im Maßstab des ersten
    $gedreht = 'const flaeche = (w, h) => ({getBoundingClientRect: () => ({left: 10, top: 20, width: w, height: h})}); const ev = (t, x, y) => ({timeStamp: t, clientX: x, clientY: y, pointerType: "pen", pressure: .5});'
        . 'let g1 = f.stiftPunkt(null, flaeche(800, 100), ev(100, 410, 70), true); g1 = f.stiftPunkt(g1, flaeche(400, 60), ev(150.4, 210, 45), true, .5); const da = {}, leer = {};'
        . 'f.stiftDazu(da, {unterschrift: g1}, {unterschrift: "x"}); f.stiftDazu(leer, {unterschrift: g1}, {unterschrift: ""}); const gedreht = [da.stift.unterschrift, leer];';
    $p = 'require(process.argv[1] + "/pq.js"); const f = require(process.argv[1] + "/formular.js"); const v = {art: "touch", breite: 1, hoehe: 1, gekuerzt: false, striche: [[[0, 1, 1]]], ab: 5, n: 1};'
        . 'const a = {antworten: {s: "x"}}; f.stiftDazu(a, {s: v, weg: v}); const g = {antworten: {s: "x".repeat(290000)}}; f.stiftDazu(g, {s: v}); const l = {antworten: {}}; f.stiftDazu(l, {});' . $gedreht
        . 'console.log(JSON.stringify([a.stift, "stift" in g, "stift" in l, Object.values(f.WOERTER).every((w) => !w.stift_hinweis), gedreht]));';
    $o = json_decode((string)shell_exec('node -e ' . escapeshellarg($p) . ' ' . escapeshellarg("$repo/briefkasten/public")), true);
    check($o === [['s' => ['art' => 'touch', 'breite' => 1, 'hoehe' => 1, 'gekuerzt' => false, 'striche' => [[[0, 1, 1]]]]], false, false, true,
        [['art' => 'pen', 'breite' => 800, 'hoehe' => 120, 'gekuerzt' => false, 'striche' => [[[0, 4000, 500, 500]], [[50, 4000, 500, 500]]]], []]], 'Browser: ' . json_encode($o));
}
echo "Strichverlauf: in Ordnung\n";
