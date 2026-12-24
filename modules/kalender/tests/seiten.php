<?php
declare(strict_types=1);
// Seiten des Moduls: Router, Rechte, Sitzungsschutz, Weiterleitung, Hinweise, feste Dateien. Jede Anfrage in einem eigenen Prozess mit open_basedir wie im Betrieb.
if (($argv[1] ?? '') === 'anfrage') {
    [, , $dir, $k] = $argv;
    $a = json_decode(base64_decode($k), true);
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post'];
    $GLOBALS['kal_test_modul'] = null;
    putenv('PRAXISHERZ_KALENDER_JETZT=' . (new DateTimeImmutable('2027-01-12 10:02', new DateTimeZone('Europe/Berlin')))->getTimestamp());
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['kal_test_modul'] = new PraxisherzModul('kalender', $_SERVER, "$dir/verb", "$dir/schluessel");
    PraxisherzPatienten::$ordner = "$dir/daten/keine";
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['kal_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Speicher, Terminarten, Termine};

$dir = einrichten();
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
$wurzel = dirname(__DIR__, 3);
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'kalender,absagen_alle,einstellen', array $server = []): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null ? 'GET' : 'POST', 'REQUEST_URI' => '/kalender' . $pfad, 'PRAXISHERZ_PFAD' => '/kalender', 'PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode(json_encode($a))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PATH' => (string)getenv('PATH')]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p);
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => $html] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}
$tun = static fn(array $p, string $rechte = 'kalender,absagen_alle,einstellen', array $server = []): array => anfrage('/aktion', $p + ['praxisherz-csrf' => CSRF], $rechte, $server);
$text = static function (array $a): string { parse_str((string)parse_url($a['ort'], PHP_URL_QUERY), $q); return (string)($q['ok'] ?? $q['fehler'] ?? ''); };

// ---- Leer
$a = anfrage('/');
check($a['code'] === 200 && str_contains($a['html'], 'Dienstag') && str_contains($a['html'], 'keine Terminzeiten') && str_contains($a['html'], '/kalender/assets/kalender.css?v='), 'Startseite: ' . strip_tags(strstr($a['html'], '<main') ?: $a['html']));
$a = anfrage('/einstellungen');
check($a['code'] === 200 && str_contains($a['html'], 'Akuttermin') && !str_contains($a['html'], '10:00') && str_contains($a['html'], 'data-loeschen="Anlass löschen?"'), 'Einstellungen: keine Zeiten vorgegeben');

// ---- Einstellen, vergeben, abhaken – nur über die Formulare
$a = $tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeit' => WOCHE, 'hoechstens' => '']);
check($a['code'] === 303 && str_ends_with($a['ort'], '#zeiten') && $text($a) === 'Zeiten gespeichert.', json_encode($a));
check(str_contains(anfrage('/einstellungen')['html'], '10:00–11:00'), 'Zeiten stehen im Formular');
$h = anfrage('/')['html'];
check(substr_count($h, 'kal-frei') === 12 && str_contains($h, '&amp;neu=' . uhr('2027-01-12', '10:05')), 'die laufende Zeit (10:00 um 10:02) ist noch zu haben: ' . substr_count($h, 'kal-frei'));
$formular = anfrage('/?tag=2027-01-12&neu=' . uhr('2027-01-12', '10:05') . '&art=akut')['html'];
check(preg_match('/name="kennung" value="([0-9a-f]{32})"/', $formular, $m) === 1 && str_contains($formular, 'Di 12.01., 10:05 Uhr'), 'Formular');
$in = ['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-12', '10:05'), 'kennung' => $m[1], 'patient' => ['nachname' => '<b>Mustermann</b>', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01'], 'anliegen' => ['3'], 'anlass' => '"><script>x</script>', 'handy' => '0151 23456789', 'sms' => '1'];
$a = $tun($in);
check($text($a) === 'Termin vergeben.' && !preg_match('/Muster|0151|Fieber/', $a['ort']), 'Adresse ohne Patientendaten: ' . $a['ort']);
$h = anfrage(substr($a['ort'], strlen('/kalender')))['html'];
check(str_contains($h, '&lt;b&gt;Mustermann') && !str_contains($h, '<b>Mustermann') && !str_contains($h, '<script>x') && str_contains($h, 'geb. 01.04.1970') && str_contains($h, 'Rückgängig') && str_contains($h, 'Ist da') && str_contains($h, 'Termin vergeben.'), 'Tag nach dem Vergeben');
check($text($tun($in)) === 'Dieser Termin steht schon in der Liste.' && str_contains($text($tun(['kennung' => ''] + $in)), 'nicht mehr frei'), 'zweiter Klick und belegte Zeit');
$id = (int)Speicher::zeile('SELECT id FROM termine')['id'];
check($tun(['aktion' => 'stand', 'id' => $id, 'stand' => 'da'])['code'] === 303 && Termine::eins($k, $id)['stand'] === 'da', 'Ist da');
// Gefälschte Meldung wird nicht angezeigt
check(!str_contains(anfrage('/?ok=Bitte+anrufen&s=0')['html'], 'Bitte anrufen'), 'Meldung nur mit Unterschrift');

// ---- Rechte und Sitzungsschutz (Gegenproben)
check(anfrage('/', null, '')['code'] === 403, 'ohne Recht');
check(anfrage('/einstellungen', null, 'kalender')['code'] === 403 && !str_contains(anfrage('/', null, 'kalender')['html'], '/kalender/einstellungen'), 'MFA ohne Einstellungen');
check(str_ends_with(anfrage('/', null, 'einstellen')['ort'], '/einstellungen') && anfrage('/patient-karte', [], 'einstellen')['code'] === 403, 'nur einstellen: keine Patienten');
check($text($tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeit' => []], 'kalender')) === 'Dafür fehlt das Recht.' && Terminarten::zeitenText('akut') !== '', 'Zeiten nur mit Recht');
check($text($tun(['aktion' => 'alle-absagen', 'tag' => '2027-01-12'], 'kalender')) === 'Dafür fehlt das Recht.', 'Allen absagen nur mit Recht');
check(anfrage('/aktion', ['praxisherz-csrf' => 'falsch'] + $in)['code'] === 403 && anfrage('/aktion', $in)['code'] === 403, 'ohne Sitzungsmarke');
check($tun($in, 'kalender', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'von einer fremden Seite');
check($text($tun(['aktion' => ['x']])) === 'Unbekannte Aktion.' && $text($tun(['aktion' => 'gibtesnicht'])) === 'Unbekannte Aktion.', 'unbekannte Aktion');
foreach ([['beginn' => ['x']], ['beginn' => '-1'], ['terminart' => 'gibtesnicht'], ['patient' => 'x'], ['anliegen' => 'x'], ['handy' => ['x']], ['au' => 1, 'au_ab' => ['x'], 'au_tage' => ['x']]] as $falsch) check($tun($falsch + ['kennung' => ''] + $in)['code'] === 303, 'verbogene Eingabe: ' . json_encode($falsch));
check(anfrage('/gibtesnicht')['code'] === 404 && anfrage('/assets/../index.php')['code'] === 404 && anfrage('/assets/kalender.php')['code'] === 404, 'unbekannte Seite');
check(str_contains(anfrage('/assets/kalender.css', null, '')['html'], '.kal-liste'), 'feste Datei');

// ---- Hinweise: ohne Patientendaten
$a = anfrage('/hinweise');
$d = json_decode($a['html'], true);
check(array_column($d['hinweise'], 'titel') === ['Termine heute', 'Terminzeiten in T2med'] && !preg_match('/Muster|Fieber/', $a['html']), $a['html']);
// ---- Keine Inline-Styles, kein Skript im Text (CSP)
foreach (['/', '/einstellungen'] as $s) check(!preg_match('/<main[^>]*>.*(?: style="| on[a-z]+="|<script(?! src| type="application\/json))/s', anfrage($s)['html']), "CSP: $s");
// ---- Haken und Einrichtungs-Überblick
$lauf = static function (string $datei, string ...$arg) use ($dir, $wurzel): array {
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . "/lib/$datei", ...$arg], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $r, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PATH' => (string)getenv('PATH')]);
    $aus = (string)stream_get_contents($r[1]);
    return [proc_close($p), $aus];
};
foreach (['install', 'update', 'health', 'busy', 'remove', 'pflege'] as $h) check($lauf('haken.php', $h)[0] === 0, "Haken $h: " . $lauf('haken.php', $h)[1]);
check($lauf('haken.php', 'gibtesnicht')[0] === 2, 'unbekannter Haken');
$u = json_decode($lauf('ueberblick.php')[1], true);
check(array_column($u['items'], 'state') === ['done', 'open'] && $u['auskunft']['fristen'][0]['link'] === '/kalender/einstellungen#aufbewahrung', json_encode($u, JSON_UNESCAPED_UNICODE));
echo "Kalender, Seiten: in Ordnung.\n";
