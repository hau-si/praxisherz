<?php
declare(strict_types=1);
// Modul Dokumente: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, mit open_basedir).
// Nur erfundene Daten.
require_once __DIR__ . '/hilfe.php';
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext'] as $p) if (!is_executable($p)) { echo "dokumente: Seiten übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server im Keller', 'art' => 'lokal', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bereit' => true],
    ['id' => '0b0b0b0b', 'name' => 'IONOS', 'art' => 'ionos', 'extern' => true, 'modell' => 'meta-llama/Llama-3.3-70B-Instruct', 'modell_ton' => '', 'bereit' => true]]]]));
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eingang']], ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => false, 'r' => ['vidieren']],
    ['l' => 'admin', 'n' => 'Praxis Admin', 'g' => ['Admins'], 'a' => true, 'r' => []]];
const NAMEN = ['anna' => 'Anna Muster', 'erika' => 'Dr. med. Erika Beispiel', 'admin' => 'Praxis Admin', 'gast' => 'Gast'];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $rechte = ['anna' => 'eingang', 'erika' => 'vidieren', 'admin' => '', 'gast' => ''][$wer];
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'KIENZLE_PFAD' => '/dokumente', 'KIENZLE_BENUTZER' => $wer,
        'KIENZLE_NAME' => rawurlencode(NAMEN[$wer]), 'KIENZLE_ROLLE' => $wer === 'admin' ? 'admin' : 'mitarbeiter', 'KIENZLE_RECHTE' => $rechte, 'KIENZLE_CSRF' => CSRF, 'HTTP_HOST' => 'praxisherz.example.org',
        'KIENZLE_PERSONEN' => rawurlencode(json_encode(PERSONEN)), 'KIENZLE_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    if ($roh !== null) $server['CONTENT_LENGTH'] = (string)strlen($roh);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', true) . ';'
        . ' $GLOBALS["dk_test_modul"] = new KienzleModul("dokumente", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['KIENZLE_DATEN' => "$dir/daten", 'KIENZLE_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $aus = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check(!preg_match('/(Warning|Notice|Deprecated|Fatal|Uncaught)/', $err), "PHP-Meldung bei $uri: $err");
    return $aus;
}
function code(string $aus): int { return preg_match('/#CODE=(\d+)/', $aus, $m) ? (int)$m[1] : 0; }
function ort(string $aus): string { return preg_match('/#ORT=(.*)$/', $aus, $m) ? $m[1] : ''; }
function aktion(string $dir, string $wer, array $felder): string { return aufruf($dir, '/dokumente/aktion', $wer, $felder + ['csrf' => CSRF, 'zurueck' => '/dokumente/']); }
/** Aufbereitung wie der Dienst (eigener Prozess, ohne Webserver). */
function dienst(string $dir, string $haken): void {
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/lib/haken.php', $haken], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        ['KIENZLE_DATEN' => "$dir/daten", 'KIENZLE_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', 'PATH' => '/usr/bin:/bin']);
    fclose($pipes[0]); stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    check(proc_close($p) === 0, "Haken $haken: $err");
}

// --- Leerer Posteingang, Rechte ---
$s = aufruf($dir, '/dokumente/', 'anna');
check(code($s) === 200 && str_contains($s, 'Der Posteingang ist leer.') && str_contains($s, 'data-dk-hochladen') && !str_contains($s, 'Einstellungen</a>') && !str_contains($s, 'Zu vidieren'), 'leerer Posteingang der Anmeldung');
check(!preg_match('/style="|onclick=|<style/i', $s) && !str_contains($s, 'Kienzle'), 'keine Inline-Stile, kein alter Name');
check(code(aufruf($dir, '/dokumente/', 'gast')) === 403, 'ohne Recht kein Zugang');
check(code(aufruf($dir, '/dokumente/einstellungen', 'anna')) === 403 && code(aufruf($dir, '/dokumente/vidieren', 'anna')) === 403, 'Einstellungen nur Admin, Vidieren nur mit Recht');
check(ort(aufruf($dir, '/dokumente/', 'erika')) === '/dokumente/vidieren', 'wer nur vidiert, landet dort');
check(code(aufruf($dir, '/dokumente/gibtesnicht', 'anna')) === 404, 'unbekannte Seite');
$s = aufruf($dir, '/dokumente/hinweise', 'anna');
check(json_decode(strstr($s, "\n#CODE", true), true) === ['hinweise' => []], 'keine Hinweise');

// --- Hochladen (roh), Aufbereitung durch den Dienst ---
$klinik = dk_text_pdf([DK_BRIEF_KLINIK, ['Seite 2 des Entlassbriefs mit Laborwerten und weiterem Text.']]);
$kopf = ['HTTP_X_KIENZLE_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => rawurlencode('Entlassbrief Klinik.pdf')];
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, ['HTTP_X_KIENZLE_CSRF' => 'falsch'], $klinik)) === 403, 'Hochladen ohne gültige Marke');
check(code(aufruf($dir, '/dokumente/hochladen', 'erika', null, $kopf, $klinik)) === 403, 'Hochladen nur für die Anmeldung');
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], $klinik)) === 403, 'Hochladen von fremder Seite');
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, 'kein PDF')) === 422, 'Hochladen: kein PDF');
$s = aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, $klinik);
check(code($s) === 200 && str_contains($s, '"ok":true'), 'hochgeladen: ' . $s);
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, $klinik)) === 409, 'dieselbe Datei nicht doppelt');
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'Wird aufbereitet') && str_contains($s, 'Neu eingegangen'), 'neues Dokument wird aufbereitet');
dienst($dir, 'verarbeiten');
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, '/dokumente/seite/1/1.png') && str_contains($s, '/dokumente/seite/1/2.png') && str_contains($s, '2 Seiten') && str_contains($s, 'Ohne Patient') && str_contains($s, 'Hochgeladen von Entlassbrief Klinik.pdf'), 'Dokument mit Seitenbildern');
check(!str_contains($s, 'In die T2med-Akte legen') && !str_contains($s, 'neu lesen'), 'ohne T2med und KI keine Knöpfe dafür');
$s = aufruf($dir, '/dokumente/seite/1/1.png', 'anna');
check(code($s) === 200 && str_starts_with($s, "\x89PNG"), 'Seitenbild');
check(code(aufruf($dir, '/dokumente/seite/1/9.png', 'anna')) === 404 && code(aufruf($dir, '/dokumente/seite/7/1.png', 'anna')) === 404, 'fremde Seite');
$s = aufruf($dir, '/dokumente/datei/1', 'anna');
check(code($s) === 200 && str_starts_with($s, '%PDF-'), 'Herunterladen');

// --- Aktionen: nur mit Marke und Recht ---
check(str_contains(ort(aufruf($dir, '/dokumente/aktion', 'anna', ['aktion' => 'erledigen', 'id' => '1', 'csrf' => 'falsch'])), 'fehler='), 'Aktion ohne gültige Marke');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'erledigen', 'id' => '1'])), 'fehler='), 'Ärztin ohne Recht „eingang“ erledigt nicht');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'vidieren', 'id' => '1'])), 'fehler='), 'Anmeldung vidiert nicht');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'ki', 'anbieter' => 'a1b2c3d4'])), 'fehler='), 'Einstellungen nur Admin');
check(ort(aufruf($dir, '/dokumente/aktion', 'anna', ['aktion' => 'erledigen', 'id' => '99', 'csrf' => CSRF, 'zurueck' => 'https://example.org/'])) !== '' && !str_contains(ort(aufruf($dir, '/dokumente/aktion', 'anna', ['aktion' => 'x', 'csrf' => CSRF, 'zurueck' => 'https://example.org/'])), 'example.org'), 'Rücksprung nur ins Modul');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'angaben', 'id' => '1', 'art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'datum' => '08.12.2026', 'zusammenfassung' => 'Neu: Kolonkarzinom.', 'dringend' => '1', 'dringend_grund' => 'Neue Krebsdiagnose'])), 'ok=gespeichert'), 'Angaben speichern');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711'])), 'ok=gespeichert'), 'Patient speichern');
$fehler = ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'M', 'geburtsdatum' => 'gestern']));
$s = aufruf($dir, $fehler, 'anna');
check(str_contains($s, 'role="alert"') && str_contains($s, 'TT.MM.JJJJ'), 'Fehlermeldung wird angezeigt');
check(!str_contains(aufruf($dir, '/dokumente/?fehler=Boese&s=' . str_repeat('a', 32), 'anna'), 'Boese'), 'fremde Meldung wird nicht angezeigt');
$s = aufruf($dir, '/dokumente/?id=1&ok=gespeichert', 'anna');
check(str_contains($s, 'Krankenhausbrief Klinikum Beispielstadt 08.12.2026') && str_contains($s, "Mustermann, Max") && str_contains($s, "class=\"dk-dringend\"") && str_contains($s, 'Neue Krebsdiagnose') && str_contains($s, 'data-dk-akte="4711"')
    && str_contains($s, "Gespeichert.") && str_contains($s, "patient-karte") && str_contains($s, "data-dringend=\"1\""), 'Angaben, Patient und Dringend in der Ansicht');
$s = aufruf($dir, '/dokumente/hinweise', 'anna');
$h = json_decode(strstr($s, "\n#CODE", true), true)['hinweise'];
check(count($h) === 1 && $h[0]['zahl'] === 1 && $h[0]['stufe'] === 'err' && !str_contains(json_encode($h), 'Muster'), 'Hinweis ohne Namen');
// Seiten drehen, entfernen
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'drehen', 'id' => '1', 'seite' => '2', 'grad' => '90'])), 'ok=gedreht'), 'drehen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'drehen', 'id' => '1', 'seite' => '2', 'grad' => '45'])), 'fehler='), 'krumme Drehung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'seite-loeschen', 'id' => '1', 'seite' => '2'])), 'ok=seite-weg'), 'Seite entfernen');
check(str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), '1 Seite ·'), 'eine Seite bleibt');

// --- Vidieren: Dringendes steht von selbst bei der Ärztin; Vorlage, Vermerk, zurück an die Anmeldung ---
$s = aufruf($dir, '/dokumente/vidieren', 'erika');
check(code($s) === 200 && str_contains($s, 'Mustermann, Max') && str_contains($s, 'name="aktion" value="vidieren"') && !str_contains($s, 'value="erledigen"') && !str_contains($s, 'data-dk-hochladen'), 'Ärztin sieht das dringende Dokument, ohne Knöpfe der Anmeldung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => '1', 'arzt' => 'erika', 'frage' => 'Termin vorziehen?'])), 'ok=vorgelegt'), 'vorlegen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => '1', 'arzt' => 'anna'])), 'fehler='), 'vorlegen nur an Ärzte');
$s = aufruf($dir, '/dokumente/?bereich=arzt', 'anna');
check(str_contains($s, 'Liegt bei Dr. med. Erika Beispiel') && str_contains($s, 'Termin vorziehen?') && str_contains($s, 'value="zurueckholen"') && !str_contains($s, 'value="erledigen"'), 'Anmeldung sieht die Vorlage');
$s = aufruf($dir, '/dokumente/vidieren', 'erika');
check(str_contains($s, 'Termin vorziehen?') && str_contains($s, '<span class="zaehler">1</span>'), 'Vorlage bei der Ärztin mit Zähler');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => '1', 'notiz' => 'Bitte Termin diese Woche'])), 'ok=vidiert'), 'vidieren');
check(str_contains(aufruf($dir, '/dokumente/vidieren', 'erika'), 'Nichts zu vidieren.'), 'danach ist nichts mehr zu vidieren');
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'Bitte Termin diese Woche') && str_contains($s, 'Gesehen von Dr. med. Erika Beispiel') && str_contains($s, 'value="erledigen"'), 'Vermerk bei der Anmeldung');

// --- Aufgaben ---
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'aufgabe', 'id' => '1', 'text' => 'Patient anrufen, Termin vereinbaren', 'fuer' => '', 'faellig' => '2026-01-01'])), 'ok=aufgabe'), 'Aufgabe anlegen');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'aufgabe', 'id' => '1', 'text' => 'x'])), 'fehler='), 'Aufgaben legt die Anmeldung an');
$s = aufruf($dir, '/dokumente/aufgaben', 'erika');
check(str_contains($s, 'Patient anrufen, Termin vereinbaren') && str_contains($s, 'überfällig') && !str_contains($s, 'value="aufgabe-loeschen"'), 'Aufgabenliste der Ärztin');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'aufgabe-erledigt', 'id' => '1', 'aufgabe' => '1', 'erledigt' => '1', 'zurueck' => '/dokumente/aufgaben'])), '/dokumente/aufgaben?ok=aufgabe-ok'), 'abhaken darf jede Person');
check(str_contains(aufruf($dir, '/dokumente/aufgaben', 'anna'), 'Keine offenen Aufgaben'), 'Aufgabe erledigt');

// --- Erledigen, Papierkorb, Suche ---
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'erledigen', 'id' => '1'])), 'ok=erledigt'), 'erledigen');
check(str_contains(aufruf($dir, '/dokumente/?bereich=erledigt', 'anna'), 'value="oeffnen"'), 'Erledigtes lässt sich wieder öffnen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'loeschen', 'id' => '1'])), 'fehler='), 'endgültig löschen nur aus dem Papierkorb');
aktion($dir, 'anna', ['aktion' => 'papierkorb', 'id' => '1']);
$s = aufruf($dir, '/dokumente/?bereich=papierkorb', 'anna');
check(str_contains($s, 'value="wiederherstellen"') && str_contains($s, 'Endgültig löschen') && !str_contains($s, 'value="drehen"'), 'Papierkorb');
aktion($dir, 'anna', ['aktion' => 'wiederherstellen', 'id' => '1']);
check(str_contains(aufruf($dir, '/dokumente/?bereich=erledigt&q=kolonkarzinom', 'anna'), 'Mustermann, Max') && str_contains(aufruf($dir, '/dokumente/?bereich=erledigt&q=gibtesnicht', 'anna'), 'Nichts gefunden.'), 'Suche im Text');

// --- Einstellungen (Admin): Bereiche, KI nur mit Bestätigung, T2med ---
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(code($s) === 200 && str_contains($s, 'data-einst') && str_contains($s, 'id="ki"') && str_contains($s, 'id="t2med"') && str_contains($s, 'Scaneingang') && str_contains($s, 'Schweigepflicht'), 'Einstellungen');
check(str_contains($s, 'KI-Server im Keller') && str_contains($s, '/verwaltung/verbindungen?v=ki') && !str_contains($s, 'name="schluessel"') && !str_contains($s, 'name="url"'), 'Anbieter der Basis zur Wahl, keine Zugangsdaten im Modul');
$o = ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => '0b0b0b0b']));
check(str_contains($o, 'fehler=') && str_contains(aufruf($dir, $o, 'admin'), 'zustimmen'), 'externer Dienst nur mit Zustimmung');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => 'a1b2c3d4', 'modell' => 'qwen2.5:14b'])), 'einstellungen?ok=gespeichert#ki'), 'eigener KI-Server gewählt');
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(is_file("$dir/daten/ki.an") && str_contains($s, 'value="a1b2c3d4" checked') && str_contains($s, 'value="qwen2.5:14b"'), 'KI an, Marke gesetzt');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 't2med', 't2med' => '1', 'eintrag' => '1', 'kuerzel' => 'n'])), 'ok=gespeichert') && str_contains(ort(aktion($dir, 'admin', ['aktion' => 't2med', 'kuerzel' => 'zu lang!!'])), 'fehler='), 'T2med-Einstellungen');
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'nicht angemeldet') && str_contains($s, 'Anmeldung ohne Aufruf aus der Akte'), 'T2med an, aber nicht angemeldet: Hinweis');
aktion($dir, 'anna', ['aktion' => 'oeffnen', 'id' => '1']);
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'In die T2med-Akte legen') && str_contains($s, 'disabled') && str_contains($s, 'neu lesen lassen') && str_contains($s, 'nicht bei T2med angemeldet'), 'Knöpfe für T2med und KI erscheinen, Ablage gesperrt');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'ablegen', 'id' => '1', 'eintrag' => '1'])), 'fehler='), 'Ablage ohne Anmeldung bei T2med scheitert mit Meldung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'neu-lesen', 'id' => '1'])), 'ok=neu-lesen') && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Die KI liest das Dokument gerade'), 'neu lesen lassen');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ablauf', 'aufbewahren' => 'viele'])), 'fehler=') && str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ablauf', 'aufbewahren' => '90', 'dringend_arzt' => '1'])), 'ok=gespeichert'), 'Aufbewahrung');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'aufbereitung', 'ocr' => '1'])), 'ok=gespeichert') && str_contains(ort(aktion($dir, 'admin', ['aktion' => 'eingaenge'])), 'ok=gespeichert'), 'Aufbereitung und Eingänge');
$s = aufruf($dir, '/dokumente/stand', 'anna');
check(preg_match('/^\{"stand":"1-\d+"\}/', $s) === 1, 'Stand: ' . $s);
// Haken des Moduls
foreach (['health', 'busy', 'update'] as $h) dienst($dir, $h);
$u = json_decode((string)shell_exec('KIENZLE_DATEN=' . escapeshellarg("$dir/daten") . ' KIENZLE_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php') . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true);
check(is_array($u['items'] ?? null) && count($u['items']) >= 3, 'Einrichtungs-Überblick');
echo "dokumente: Seiten ok\n";
