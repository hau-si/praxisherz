<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, mit open_basedir).
// Nur erfundene Daten.
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext'] as $p) if (!is_executable($p)) { echo "dokumente: Seiten übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'austausch'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
@mkdir("$dir/nachrichten", 0700);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'mail' => true, 'sms' => true], 'ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server im Keller', 'art' => 'lokal', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bereit' => true],
    ['id' => '0b0b0b0b', 'name' => 'IONOS', 'art' => 'ionos', 'extern' => true, 'modell' => 'meta-llama/Llama-3.3-70B-Instruct', 'modell_ton' => '', 'bereit' => true]]]]));
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eingang', 'fax']], ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => false, 'r' => ['vidieren'], 'v' => 'admin'],
    ['l' => 'admin', 'n' => 'Praxis Admin', 'g' => ['Admins'], 'a' => true, 'r' => []]];
const NAMEN = ['anna' => 'Anna Muster', 'erika' => 'Dr. med. Erika Beispiel', 'admin' => 'Praxis Admin', 'gast' => 'Gast', 'fred' => 'Fred Faxe'];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $rechte = ['anna' => 'eingang,fax', 'erika' => 'vidieren', 'admin' => '', 'gast' => '', 'fred' => 'fax'][$wer];
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(NAMEN[$wer]), 'PRAXISHERZ_ROLLE' => $wer === 'admin' ? 'admin' : 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'HTTP_HOST' => 'praxisherz.example.org',
        'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)), 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    if ($roh !== null) $server['CONTENT_LENGTH'] = (string)strlen($roh);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';'
        . ' $GLOBALS["dk_test_modul"] = new PraxisherzModul("dokumente", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/austausch", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_DOKUMENTE_PERSONAL' => "$dir/personal", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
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
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', dirname(__DIR__) . '/lib/haken.php', $haken], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/austausch", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_DOKUMENTE_PERSONAL' => "$dir/personal", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PATH' => '/usr/bin:/bin']);
    fclose($pipes[0]); stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    check(proc_close($p) === 0, "Haken $haken: $err");
    // wie systemd: Die Marke startet den Dienst zum Aufbereiten (praxisherz-dokumente-aufbereiten.path), der sie zuerst entfernt.
    if ($haken === 'verarbeiten' && is_file("$dir/daten/aufbereiten.an")) { unlink("$dir/daten/aufbereiten.an"); dienst($dir, 'aufbereiten'); }
}

// --- Leerer Posteingang, Rechte ---
$s = aufruf($dir, '/dokumente/', 'anna');
check(code($s) === 200 && str_contains($s, 'Der Posteingang ist leer.') && str_contains($s, 'data-dk-hochladen') && !str_contains($s, 'Einstellungen</a>') && !str_contains($s, 'Zu vidieren'), 'leerer Posteingang der Anmeldung');
check(!preg_match('/style="|onclick=|<style/i', $s), 'keine Inline-Stile');
check(str_contains($s, 'data-dk-sort="neu"') && str_contains(aufruf($dir, '/dokumente/?sort=alt', 'anna'), 'data-dk-sort="alt"'), 'Sortierung umschalten: neueste/älteste zuerst');
// Listenspalte wie in allen Modulen: Kopf (Drehpfeil ganz rechts) → Reiter → „Ablage: …“ → Suche → Blasen → Hinweis → Liste
$stellen = fn(string $h, array $teile) => array_map(fn($t) => strpos($h, $t), $teile);
$folge = function (string $h, array $teile) use ($stellen): bool { $o = $stellen($h, $teile); $n = $o; sort($n); return !in_array(false, $o, true) && $o === $n; };
$nb = "\u{a0}";
check(str_contains($s, '<p class="vg-ablage">Ablage: <a href="/dokumente/?bereich=erledigt">Erledigt' . $nb . '<span class="n">0</span></a><span>·</span><a href="/dokumente/?bereich=papierkorb">Papierkorb' . $nb . '<span class="n">0</span></a></p>'), 'Ablage in der Schreibweise der Kasse');
check(str_contains(aufruf($dir, '/dokumente/?bereich=erledigt', 'anna'), '<a href="/dokumente/?bereich=erledigt" aria-current="page">Erledigt' . $nb), 'gewählte Ablage hinterlegt');
check($folge($s, ['<div class="vg-kopf"><h2>Dokumente</h2>', 'data-dk-sort', 'data-dk-aktualisieren', '<nav class="vg-reiter"', 'class="vg-ablage"', 'data-dk-q']), 'Reihenfolge der Listenspalte: ' . json_encode($stellen($s, ['vg-kopf', 'data-dk-aktualisieren', 'vg-reiter', 'vg-ablage', 'data-dk-q'])));
check(str_contains($s, '<a class="ib" href="/dokumente/" data-dk-aktualisieren title="Liste aktualisieren" aria-label="Liste aktualisieren">'), 'Aktualisieren ohne Auswahl: nur die Liste');
check(code(aufruf($dir, '/dokumente/', 'gast')) === 403, 'ohne Recht kein Zugang');
check(code(aufruf($dir, '/dokumente/einstellungen/kim-filter', 'anna')) === 403, 'Abschnitt des KIM-Filters nur für Admins');
check(code($s = aufruf($dir, '/dokumente/einstellungen/kim-filter', 'admin')) === 303 && str_contains($s, '#ORT=/verwaltung/verbindungen?v=kim#kim-filter'), 'KIM-Filter: die Adresse im Modul führt zur Basis');
check(code($s = aufruf($dir, '/dokumente/einstellungen/kim-filter', 'admin', null, ['HTTP_X_PRAXISHERZ_TEIL' => 'kim-filter'])) === 200 && str_contains($s, '<div data-teil="kim-filter">'), 'KIM-Filter: Abschnitt für die Basis');
check(code(aufruf($dir, '/dokumente/einstellungen/kim-filter.crt', 'anna')) === 403 && code(aufruf($dir, '/dokumente/einstellungen/kim-filter.crt', 'admin')) === 404, 'Zertifikat des KIM-Filters nur für Admins');
check(code(aufruf($dir, '/dokumente/einstellungen', 'anna')) === 403 && code(aufruf($dir, '/dokumente/vidieren', 'anna')) === 403, 'Einstellungen nur Admin, Vidieren nur mit Recht');
check(ort(aufruf($dir, '/dokumente/', 'erika')) === '/dokumente/vidieren', 'wer nur vidiert, landet dort');
check(code(aufruf($dir, '/dokumente/gibtesnicht', 'anna')) === 404, 'unbekannte Seite');
$s = aufruf($dir, '/dokumente/hinweise', 'anna');
check(json_decode(strstr($s, "\n#CODE", true), true) === ['hinweise' => []], 'keine Hinweise');

// --- Hochladen (roh), Aufbereitung durch den Dienst ---
$klinik = dk_text_pdf([DK_BRIEF_KLINIK, ['Seite 2 des Entlassbriefs mit Laborwerten und weiterem Text.']]);
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => rawurlencode('Entlassbrief Klinik.pdf')];
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'], $klinik)) === 403, 'Hochladen ohne gültige Marke');
check(code(aufruf($dir, '/dokumente/hochladen', 'erika', null, $kopf, $klinik)) === 403, 'Hochladen nur für die Anmeldung');
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], $klinik)) === 403, 'Hochladen von fremder Seite');
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, 'kein PDF')) === 422, 'Hochladen: kein PDF');
$s = aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, $klinik);
check(code($s) === 200 && str_contains($s, '"ok":true'), 'hochgeladen: ' . $s);
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopf, $klinik)) === 409, 'dieselbe Datei nicht doppelt');
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'Wird aufbereitet'), 'neues Dokument wird aufbereitet');
// Chips der Liste: Fax, Scan, KIM und E-Mail je einzeln (vorher zeigte „Scan“ auch KIM, E-Mail und Hochgeladenes)
check(!str_contains($s, 'data-dk-chips') && str_contains($s, 'data-quelle="upload"'), 'keine Filterblasen bei nur einem Dokument');
$js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/dokumente.js');
check(str_contains($js, "wahl.scan && q === 'scan'") && str_contains($js, "(wahl.kim && q === 'kim') || (wahl.email && q === 'email')"), 'Chip „Scan“ zeigt nur Gescanntes');
// Suche filtert beim Tippen im Browser (Patient, Absender, Titel); Enter sucht auf dem Server auch im Text
check(str_contains($s, 'data-dk-q=""') && preg_match('/class="vg-zeile dk-zeile[^"]*"[^>]* data-suche="[^"]*wird aufbereitet/u', $s) === 1 && str_contains($s, 'data-dk-enter hidden'), 'Suchfeld und Suchtext je Zeile');
check(str_contains($js, "suchfeld.addEventListener('input', filtern)") && str_contains($js, 'text.every('), 'Liste filtert beim Tippen');
dienst($dir, 'verarbeiten');
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, '/dokumente/seite/1/1.png') && str_contains($s, '/dokumente/seite/1/2.png') && str_contains($s, '2 Seiten') && str_contains($s, 'Ohne Patient') && str_contains($s, 'Eingegangen von Entlassbrief Klinik.pdf') && str_contains($s, 'class="dk-raster dk-mit"') && str_contains($s, 'class="dk-zurliste" href="/dokumente/"'), 'Dokument mit Seitenbildern');
check(!str_contains($s, 'dk-akte-form') && !str_contains($s, 'neu lesen'), 'ohne T2med und KI keine Knöpfe dafür');
$s = aufruf($dir, '/dokumente/seite/1/1.png', 'anna');
check(code($s) === 200 && str_starts_with($s, "\x89PNG"), 'Seitenbild');
$marke = '"' . substr(hash('sha256', (string)strstr($s, "\n#CODE=", true)), 0, 32) . '"';
check(code($s304 = aufruf($dir, '/dokumente/seite/1/1.png', 'anna', null, ['HTTP_IF_NONE_MATCH' => $marke])) === 304 && !str_contains($s304, 'PNG')
    && code(aufruf($dir, '/dokumente/seite/1/1.png', 'fred', null, ['HTTP_IF_NONE_MATCH' => $marke])) === 403, 'Seitenbild: unverändert nur nach Prüfung von Anmeldung und Recht');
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
check(str_contains($s, 'KH Klinikum Beispielstadt') && str_contains($s, 'name="kurz"') && str_contains($s, "Mustermann, Max") && str_contains($s, "class=\"dk-hin dk-dringend\"") && str_contains($s, 'Neue Krebsdiagnose') && str_contains($s, 'data-pk-nummer="4711"') && str_contains($s, 'Akte öffnen') && str_contains($s, 'title="Patient vom Dokument nehmen"')
    && str_contains($s, "Gespeichert.") && str_contains($s, "patient-karte") && str_contains($s, "data-dringend=\"1\""), 'Angaben, Patient und Dringend in der Ansicht');
$s = aufruf($dir, '/dokumente/hinweise', 'anna');
$h = json_decode(strstr($s, "\n#CODE", true), true)['hinweise'];
check(count($h) === 1 && $h[0]['zahl'] === 1 && $h[0]['stufe'] === 'err' && !str_contains(json_encode($h), 'Muster'), 'Hinweis ohne Namen');
// Seiten drehen, entfernen
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'drehen', 'id' => '1', 'seite' => '2', 'grad' => '90'])), 'ok=gedreht'), 'drehen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'drehen', 'id' => '1', 'seite' => '2', 'grad' => '45'])), 'fehler='), 'krumme Drehung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'seite-loeschen', 'id' => '1', 'seite' => '2'])), 'ok=seite-weg'), 'Seite entfernen');
check(str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), '· 1 Seite<'), 'eine Seite bleibt');

// --- Vidieren: Dringendes steht von selbst bei der Ärztin; Vorlage, Vermerk, zurück an die Anmeldung ---
$s = aufruf($dir, '/dokumente/vidieren', 'erika');
check(code($s) === 200 && str_contains($s, 'Mustermann, Max') && str_contains($s, 'name="aktion" value="vidieren"') && !str_contains($s, 'value="erledigen"') && !str_contains($s, 'data-dk-hochladen'), 'Ärztin sieht das dringende Dokument, ohne Knöpfe der Anmeldung');
// Lesen: Zusammenfassung als eigene Karte oben, Leiste des Lesemodus mit „Gesehen und weiter“ nur für die Ärztin; Angaben der Anmeldung eingeklappt
check(str_contains($s, 'data-dk-lesekopf') && str_contains($s, 'data-dk-gesehen') && str_contains($s, 'class="dk-zusk"') && str_contains($s, 'data-dk-lesen') && str_contains($s, 'Dokument 1 von 1')
    && str_contains($s, 'name="zurueck" value="/dokumente/vidieren"') && str_contains($s, 'data-dk-angaben') && !str_contains($s, 'name="aktion" value="angaben"'), 'Lesemodus der Ärztin');
check(preg_match_all('#<button class="button primary[^>]*>(?:(?!</button>).)*(?:Gesehen|Patient stimmt)</button>#s', $s) === 1 && substr_count($s, 'Gesehen</button>') === 2, 'ein grüner Knopf: „Gesehen“ oben, unter dem Brief noch einmal in Weiß');
check(str_contains($s, 'class="dk-gesehen"') && str_contains($s, 'name="knopf" value="termin" title="Gesehen, als Aufgabe an die Anmeldung"') && str_contains($s, 'Als PDF herunterladen') && !str_contains($s, 'value="aufgabe"') && !str_contains($s, 'data-dk-titel=') && !str_contains($s, 'data-dk-pkauf') && str_contains($s, 'class="pk-platz dk-pk"><section class="patient-karte'), 'Ärztin: Patient oben, Zeile „Gesehen“ mit Vermerken, keine Aktionen der Anmeldung');
$sa = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($sa, 'class="pk-platz dk-pk"><section class="patient-karte') && str_contains($sa, 'data-dk-pkauf') && str_contains($sa, 'data-dk-pkform') && strpos($sa, 'data-dk-aktionen') < strpos($sa, 'class="dk-seiten') && strpos($sa, 'data-dk-aktionen') > strpos($sa, 'dk-dokkopf')
    && substr_count($sa, '<details class="dk-akt') === 5 && str_contains($sa, 'Mitteilen geht, sobald') && str_contains($sa, 'data-dk-sendefeld') && preg_match('#dk-akt rechts"><summary class="dk-aktknopf" title="Aufgabe" aria-label="Aufgabe">.*?Aufgabe</span></summary>.*?dk-mehr"><summary class="dk-aktknopf">.*?Mehr</summary>.*Wieder vorlegen.*An den Patienten schicken.*Als PDF herunterladen.*In den Papierkorb#s', $sa) === 1 && !str_contains($sa, '<h3>Weiter</h3>') && !str_contains($sa, '<h3>Patient <span') && str_contains($sa, 'dk-unter dk-verlauf') && str_contains($sa, 'class="dk-foldinfo"'), 'Anmeldung: Patient oben, Aktionen über dem Seitenbild, rechts Ausklappzeilen');
// Der Patient ist der Kopf der Seite: gleich hinter dem Seitenkopf, vor Reitern und Liste, in jedem Modul an derselben Stelle
$folge = static fn(string $s): bool => ($a = strpos($s, '</header>')) !== false && ($b = strpos($s, 'class="pk-platz')) !== false && $a < $b && substr_count($s, 'class="pk-platz') === 1
    && $b < min(array_filter([strpos($s, 'class="unter-reiter"'), strpos($s, '<aside class="vg-spalte"'), strpos($s, 'class="dk-ordner"')], 'is_int') ?: [0]);
foreach (['/dokumente/?id=1', '/dokumente/?bereich=papierkorb', '/dokumente/emails', '/dokumente/ausgang'] as $u) check($folge(aufruf($dir, $u, 'anna')), "Kopf über der Liste: $u");
check($folge(aufruf($dir, '/dokumente/vidieren', 'erika')) && str_contains(aufruf($dir, '/dokumente/?bereich=papierkorb', 'anna'), 'Kein Dokument gewählt') && str_contains(aufruf($dir, '/dokumente/emails', 'anna'), 'Keine E-Mail gewählt'), 'ohne Dokument die leere Karte an derselben Stelle');
// Zusammenfassung direkt am Dokument ändern, Text der KI wiederherstellen; „Bearbeitung“ zeigt nur Menschen, das Neueste zuerst.
$zus = static fn(string $wer, array $j, string $marke = CSRF): string => aufruf($dir, '/dokumente/zusammenfassung', $wer, null, ['HTTP_X_PRAXISHERZ_CSRF' => $marke], (string)json_encode($j));
$antw = static fn(string $s): array => (array)json_decode(explode("\n#CODE", $s)[0], true);
$zdb = new PDO("sqlite:$dir/daten/dokumente.db");
$zdb->exec("UPDATE dokumente SET zusammenfassung = 'Text der KI.', ki_stand = 'ok' WHERE id = 1");
check(code($zus('anna', ['id' => 1, 'text' => 'x'], 'falsch')) === 403 && code($zus('erika', ['id' => 1, 'text' => 'x'])) === 403 && code($zus('anna', ['id' => 1])) === 422 && code($zus('anna', ['id' => 99, 'text' => 'x'])) === 422
    && code(aufruf($dir, '/dokumente/zusammenfassung', 'anna')) === 405, 'Zusammenfassung: Marke, Recht, Eingaben');
$z = $antw($zus('anna', ['id' => 1, 'text' => "  Neu: Kolonkarzinom.\nOP geplant. "]));
check($z['ok'] === true && $z['text'] === "Neu: Kolonkarzinom.\nOP geplant." && $z['ki'] === true && $z['marke'] === 'geändert von Anna Muster' && str_contains((string)$z['akte'], 'OP geplant.'), 'Zusammenfassung geändert, geht so in die Akte');
$zus('anna', ['id' => 1, 'text' => 'Noch einmal <b>anders</b>.']);
$sz = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($sz, 'Noch einmal &lt;b&gt;anders&lt;/b&gt;.') && str_contains($sz, 'geändert von Anna Muster') && !str_contains($sz, 'data-dk-zuski hidden') && !str_contains($sz, '<textarea name="zusammenfassung"')
    && substr_count(explode('class="dk-bearb"', $sz)[1], 'Zusammenfassung geändert') === 1, 'Änderung sichtbar, mehrmaliges Nachbessern steht einmal in der Bearbeitung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'angaben', 'id' => '1', 'art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'datum' => '08.12.2026', 'dringend' => '1', 'dringend_grund' => 'Neue Krebsdiagnose'])), 'ok=gespeichert')
    && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Noch einmal &lt;b&gt;'), 'Angaben speichern lässt die Zusammenfassung stehen');
$z = $antw($zus('anna', ['id' => 1, 'ki' => true]));
check($z['text'] === 'Text der KI.' && $z['ki'] === false && $z['marke'] === 'KI' && $antw($zus('anna', ['id' => 1, 'ki' => true]))['text'] === 'Text der KI.', 'Text der KI wiederhergestellt');
$sz = aufruf($dir, '/dokumente/?id=1', 'anna');
$bearb = explode('</ol></section>', explode('class="dk-bearb"', $sz)[1])[0];
check(str_starts_with(explode('<li>', $bearb)[1], '<p><strong>Anna Muster:</strong>') && !str_contains($bearb, 'eingegangen') && !str_contains($bearb, 'KI gelesen') && !str_contains($bearb, 'in T2med gesucht')
    && strpos($bearb, 'wieder der Text der KI') < strpos($bearb, 'Angaben geändert') && str_contains($sz, 'Technischer Verlauf') && str_contains(explode('Technischer Verlauf', $sz)[1], 'eingegangen'), 'Bearbeitung: nur Menschen, Neuestes zuerst; der Rest unter „Mehr“');
$zdb->exec("INSERT INTO dokumente (quelle, status, eingang, geaendert, datei, absender, betreff, art) VALUES ('scan', 'offen', 1, 1, '', 'Praxis Muster', 'Ohne Bearbeitung', 'sonstiges')");
$leerId = (int)$zdb->lastInsertId();
$zdb->exec("INSERT INTO verlauf (dokument, zeit, wer, text) VALUES ($leerId, 1, '', 'Scan eingegangen'), ($leerId, 2, 'KI', 'In den Ordner gelegt')");
check(!str_contains(aufruf($dir, '/dokumente/?id=' . $leerId, 'anna'), 'dk-bearb'), 'ohne Bearbeitung kein Abschnitt');
$zdb->exec("DELETE FROM verlauf WHERE dokument = $leerId");
$zdb->exec("DELETE FROM dokumente WHERE id = $leerId");
$zdb->exec("UPDATE sqlite_sequence SET seq = $leerId - 1 WHERE name = 'dokumente'");       // die nächsten Schritte zählen weiter wie zuvor
$zdb = null;
check(str_contains($sa, 'data-dk-psuche') && str_contains($sa, 'data-dk-psuche-feld value="Mustermann Max"') && str_contains($sa, 'data-dk-phandfelder') && str_contains($sa, 'name="quelle" value=""'), 'Patient: Suchfeld für das Telefonbuch, Felder von Hand dahinter');
check(preg_match('/name="datum" value="2026-12-08" type="date"/', $sa) === 1, 'Datum des Dokuments als Datumsfeld (Tasten h, g, m, + und −)');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'quelle' => 'telefonbuch'])), 'ok=')
    && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'pk-marke pk-akte neutral buch'), 'Patient aus dem Telefonbuch gewählt (blaue Karte, Akte öffnen)');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => '', 'vorname' => '', 'geburtsdatum' => '', 'nummer' => ''])), 'ok=')
    && !str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'data-pk-nummer="4711"'), 'Mülltonne: Patient vom Dokument genommen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'quelle' => 'telefonbuch'])), 'ok='), 'wieder gewählt');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '', 'quelle' => 'telefonbuch'])), 'ok=') && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Von Hand'), 'ohne Patientennummer gilt es als von Hand');
aktion($dir, 'anna', ['aktion' => 'patient', 'id' => '1', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711']);
$a = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($a, 'data-dk-lesekopf') && !str_contains($a, 'data-dk-gesehen') && str_contains($a, '<details class="dk-fold" data-dk-angaben>') && str_contains($a, 'data-dk-listeknopf') && str_contains($a, 'dk-weit'), 'Lesemodus der Anmeldung ohne „Gesehen“');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => '1', 'arzt' => 'erika', 'frage' => 'Termin vorziehen?'])), 'ok=vorgelegt'), 'vorlegen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => '1', 'arzt' => 'anna'])), 'fehler='), 'vorlegen nur an Ärzte');
$s = aufruf($dir, '/dokumente/?bereich=arzt', 'anna');
check(str_contains($s, 'Liegt bei Dr. med. Erika Beispiel') && str_contains($s, 'Termin vorziehen?') && str_contains($s, 'value="zurueckholen"') && !str_contains($s, 'value="erledigen"'), 'Anmeldung sieht die Vorlage');
$s = aufruf($dir, '/dokumente/vidieren', 'erika');
check(str_contains($s, 'Termin vorziehen?') && str_contains($s, '<span class="zaehler">1</span>'), 'Vorlage bei der Ärztin mit Zähler');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => '1', 'notiz' => 'Bitte Termin diese Woche'])), '/dokumente/vidieren?rg='), 'vidieren');
check(str_contains(aufruf($dir, '/dokumente/vidieren', 'erika'), 'Nichts zu vidieren.'), 'danach ist nichts mehr zu vidieren');
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'Bitte Termin diese Woche') && str_contains($s, 'Vidiert von Dr. med. Erika Beispiel') && str_contains($s, '<strong>Dr. med. Erika Beispiel:</strong> Vidiert') && str_contains($s, 'value="erledigen"'), 'Vermerk bei der Anmeldung');

// --- Aufgaben ---
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'aufgabe', 'id' => '1', 'text' => 'Patient anrufen, Termin vereinbaren', 'fuer' => '', 'faellig' => '2026-01-01'])), 'ok=aufgabe'), 'Aufgabe anlegen');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'aufgabe', 'id' => '1', 'text' => 'x'])), 'fehler='), 'Aufgaben legt die Anmeldung an');
$s = aufruf($dir, '/dokumente/aufgaben', 'erika');
check(str_contains($s, 'Patient anrufen, Termin vereinbaren') && str_contains($s, 'überfällig') && !str_contains($s, 'value="aufgabe-loeschen"'), 'Aufgabenliste der Ärztin');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'aufgabe-erledigt', 'id' => '1', 'aufgabe' => '1', 'erledigt' => '1', 'zurueck' => '/dokumente/aufgaben'])), '/dokumente/aufgaben?ok=aufgabe-ok'), 'abhaken darf jede Person');
check(str_contains(aufruf($dir, '/dokumente/aufgaben', 'anna'), 'Keine offenen Aufgaben'), 'Aufgabe erledigt');

// --- Erledigen, Papierkorb, Suche ---
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'erledigen', 'id' => '1'])), '/dokumente/?rg='), 'erledigen');
check(str_contains(aufruf($dir, '/dokumente/?bereich=erledigt', 'anna'), 'value="oeffnen"'), 'Erledigtes lässt sich wieder öffnen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'loeschen', 'id' => '1'])), 'fehler='), 'endgültig löschen nur aus dem Papierkorb');
aktion($dir, 'anna', ['aktion' => 'papierkorb', 'id' => '1']);
$s = aufruf($dir, '/dokumente/?bereich=papierkorb', 'anna');
check(str_contains($s, 'value="wiederherstellen"') && str_contains($s, 'Endgültig löschen') && !str_contains($s, 'value="drehen"'), 'Papierkorb');
aktion($dir, 'anna', ['aktion' => 'wiederherstellen', 'id' => '1']);
check(str_contains(aufruf($dir, '/dokumente/?bereich=erledigt&q=kolonkarzinom', 'anna'), 'Mustermann, Max') && str_contains(aufruf($dir, '/dokumente/?bereich=erledigt&q=gibtesnicht', 'anna'), 'Nichts gefunden.'), 'Suche im Text');

// --- Einstellungen (Admin): Bereiche, KI nur mit Bestätigung, T2med ---
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'class="dk-post-schutz"') && str_contains($s, 'Virenprüfung:') && str_contains($s, 'Spamfilter der E-Mail-Anliegen:') && str_contains($s, 'lernt noch'), 'Einstellungen zeigen den Stand von Virenprüfung und Spamfilter');
check(str_contains($s, 'id="benennung"') && str_contains($s, 'FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1') && str_contains($s, 'name="kz[pflegedienst]"') && str_contains($s, 'name="prompt"') && str_contains($s, 'pflegedienst'), 'Benennung und Anweisung in den Einstellungen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'benennung', 'an' => '1', 'muster' => '{betreff}'])), 'fehler='), 'Benennung nur Admin');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'benennung', 'an' => '1', 'muster' => '{kuerzel} {kurz}: {betreff}', 'kz' => ['facharzt' => 'FA', 'krankenhaus' => 'KH', 'pflegeheim' => 'APH', 'pflegedienst' => 'PD', 'werbung' => '', 'sonstiges' => ''], 'abk' => 'Beispielstadt = BSP'])), 'einstellungen?ok=gespeichert#benennung'), 'Benennung speichern');
check(str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'KH BSP: Pneumonie'), 'Beispiel mit Abkürzung');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'benennung', 'an' => '1', 'muster' => '{unsinn}'])), 'fehler='), 'falsches Muster abgelehnt');

// E-Mail und KIM: Zugänge kommen aus der Basis, hier nur Zustand und Umgang (nur Admin); Abruf selbst prüft tests/post.php.
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'id="post"') && str_contains($s, 'Noch kein Postfach eingerichtet') && str_contains($s, 'href="/verwaltung/verbindungen?v=mail&amp;a=neu#mail-neu"'), 'Bereich „E-Mail und KIM“ führt zur Basis');
dk_postfaecher("$dir/verbindungen/dokumente.json", [['id' => '0a0b0c0d', 'art' => 'email', 'name' => 'eFax', 'adresse' => 'efax@example.org', 'host' => 'imap.example.org', 'passwort' => 'geheim-nur-im-test', 'an' => false]]);
$s = aufruf($dir, '/dokumente/einstellungen?post=0a0b0c0d', 'admin');
check(str_contains($s, 'eFax') && str_contains($s, 'name="anliegen"') && str_contains($s, '?v=mail&amp;a=0a0b0c0d#adr-0a0b0c0d"') && !str_contains($s, 'geheim-nur-im-test') && !str_contains($s, 'imap.example.org" '), 'Postfach mit Umgang, ohne Passwort');
$umgang = ['aktion' => 'post-speichern', 'post' => '0a0b0c0d', 'wahl' => '0a0b0c0d', 'loeschen' => '1'];
check(str_contains(ort(aktion($dir, 'anna', $umgang)), 'fehler='), 'Umgang ändern nur Admin');
check(str_contains(ort(aktion($dir, 'admin', $umgang)), 'einstellungen?ok=post-ok#post') && str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'löscht Übernommenes'), 'Umgang gespeichert');
check(str_contains(ort(aktion($dir, 'admin', ['post' => 'ffffffff'] + $umgang)), 'fehler='), 'unbekanntes Postfach');
check(code($s) === 200 && str_contains($s, 'data-einst') && str_contains($s, 'id="ki"') && str_contains($s, 'id="t2med"') && str_contains($s, 'Scaneingang') && str_contains($s, 'href="/verwaltung/drucker#ablage"') && str_contains($s, 'Schweigepflicht'), 'Einstellungen');
check(str_contains($s, 'KI-Server im Keller') && str_contains($s, '/verwaltung/verbindungen?v=ki') && !str_contains($s, 'name="schluessel"') && !str_contains($s, 'name="url"'), 'Anbieter der Basis zur Wahl, keine Zugangsdaten im Modul');
$o = ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => '0b0b0b0b']));
check(str_contains($o, 'fehler=') && str_contains(aufruf($dir, $o, 'admin'), 'zustimmen'), 'externer Dienst nur mit Zustimmung');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => 'a1b2c3d4', 'modell' => 'qwen2.5:14b'])), 'einstellungen?ok=gespeichert#ki'), 'eigener KI-Server gewählt');
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(is_file("$dir/daten/ki.an") && str_contains($s, 'value="a1b2c3d4" checked') && str_contains($s, 'value="qwen2.5:14b"'), 'KI an, Marke gesetzt');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 't2med', 'eintrag' => '1', 'kuerzel' => 'n'])), 'ok=gespeichert') && str_contains(ort(aktion($dir, 'admin', ['aktion' => 't2med', 'kuerzel' => 'zu lang!!'])), 'fehler='), 'T2med-Einstellungen');
check(str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'noch nicht freigeschaltet') && !str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'In die Akte</button>'), 'ohne Zugang der Basis kein „In die Akte“');
aktion($dir, 'anna', ['aktion' => 'oeffnen', 'id' => '1']);
check(preg_match('/class="dk-grund leise".*noch nicht freigeschaltet\. <span class="ziel-fragen">Bitte den Admin fragen/', aufruf($dir, '/dokumente/?id=1', 'anna')) === 1, 'die Anmeldung liest, warum der Knopf fehlt und wen sie fragt');
$vbT = json_decode((string)file_get_contents("$dir/verbindungen/dokumente.json"), true);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($vbT + ['t2med_geraet' => ['datei' => "$dir/zugang/dokumente.json"]]));
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'nicht angemeldet') && str_contains($s, 'href="/verwaltung/t2med#t2med-geraet"') && str_contains($s, '/verwaltung/t2med?reiter=zugang#zugang-dokumente') && !str_contains($s, 'name="t2med"'), 'T2med freigegeben, aber nicht angemeldet: Hinweis mit Link, kein eigener Schalter');
aktion($dir, 'anna', ['aktion' => 'oeffnen', 'id' => '1']);
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'In die Akte</button>') && str_contains($s, 'mit-icon" disabled') && str_contains($s, 'Bitte den Admin fragen.') && str_contains($s, 'neu lesen lassen') && str_contains($s, 'nicht bei T2med angemeldet'), 'Knöpfe für T2med und KI erscheinen, Ablage gesperrt');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'ablegen', 'id' => '1', 'eintrag' => '1'])), 'fehler='), 'Ablage ohne Anmeldung bei T2med scheitert mit Meldung');
// Feld „In die Akte“ rechts: Text sichtbar, änderbar; Telefonat mit Notiz kommt dazu (Wunsch des Nutzers 21.12.2026)
check(str_contains($s, 'id="dk-akte-form"') && str_contains($s, 'name="akte_text"') && str_contains($s, 'form="dk-akte-form"'), 'Feld „In die Akte“ rechts, Knopf oben schickt es ab');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'ablegen', 'id' => '1', 'akte_text' => "Eigener Text\nZweite Zeile", 'nur' => 'speichern'])), 'ok=akte-text'), 'Text für die Akte gespeichert');
check(str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), "Eigener Text\nZweite Zeile") && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Vorschlag wiederherstellen'), 'geänderter Text steht im Feld');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'telefonat', 'id' => '1', 'an' => 'Praxis Beispiel'])), '#dk-telefonat'), 'Telefonat vermerkt');
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'id="dk-telefonat"') && str_contains($s, 'data-dk-notiz="Nicht erreicht"') && str_contains($s, 'name="notiz"'), 'Feld für die Notiz nach dem Anruf');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'telefonat-notiz', 'id' => '1', 'nr' => '0', 'notiz' => 'Nicht erreicht'])), 'ok=telefonat-notiz'), 'Notiz gespeichert');
check(preg_match('/Eigener Text\nZweite Zeile\nTelefonat [0-9.: ]+ mit Praxis Beispiel \(Anna[^)]*\): Nicht erreicht/', aufruf($dir, '/dokumente/?id=1', 'anna')) === 1, 'Notiz hängt am eigenen Text für die Akte');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'akte-vorschlag', 'id' => '1'])), 'ok=akte-text') && !str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Eigener Text'), 'Vorschlag wiederhergestellt');
check(str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), ': Nicht erreicht'), 'Vorschlag enthält das Telefonat');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'neu-lesen', 'id' => '1'])), 'ok=neu-lesen') && str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'Die KI liest das Dokument gerade'), 'neu lesen lassen');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ablauf', 'dringend_arzt' => '1', 'dringend_stunden' => '4'])), 'ok=gespeichert#ablauf'), 'Vidieren und Dringendes');
// Aufbewahrung: nur noch Anzeige; eingestellt wird in der Basis. Ein altes Formular speichert nichts mehr
$wert = static function (string $n) use ($dir): string { $s = (new PDO('sqlite:' . "$dir/daten/dokumente.db"))->prepare('SELECT wert FROM werte WHERE schluessel = ?'); $s->execute([$n]); return (string)$s->fetchColumn(); };
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'aufbewahrung', 'aufbewahren' => '90', 'fax_tage' => '45', 'werbung_tage' => '14'])), 'fehler=') && $wert('aufbewahren') === '', 'das frühere Formular gibt es nicht mehr');
$aufb = static fn(): string => preg_match('/id="aufbewahrung".*?<\/details>/s', aufruf($dir, '/dokumente/einstellungen', 'admin'), $m) ? $m[0] : '';
check(str_contains($s = $aufb(), 'Einrichtung → Übersichten') && str_contains($s, 'bestätigt hat: 14 Tage<') && str_contains($s, 'erledigten Dokumente: 30 Tage<') && str_contains($s, 'Faxe: 90 Tage<') && !str_contains($s, '<form'), 'Vorgaben werden genannt');
fristen_attrappe(['dokumente.faxe' => 0, 'dokumente.erledigt' => 60]);
check(str_contains($s = $aufb(), 'Faxe: unbegrenzt<') && str_contains($s, 'erledigten Dokumente: 60 Tage<'), 'Werte der Basis');
fristen_attrappe();
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'aufbereitung', 'ocr' => '1'])), 'ok=gespeichert'), 'Aufbereitung');
$s = aufruf($dir, '/dokumente/stand', 'anna');
check(preg_match('/^\{"stand":"1-\d+"\}/', $s) === 1, 'Stand: ' . $s);

// --- Fax-Ausgang ---
check(code(aufruf($dir, '/dokumente/ausgang', 'erika')) === 403 && code(aufruf($dir, '/dokumente/ausgang/stand', 'erika')) === 403, 'Ausgang nur mit dem Recht „fax“');
$s = aufruf($dir, '/dokumente/ausgang', 'anna');
check(str_contains($s, 'placeholder="Name oder Titel suchen"') && str_contains($s, '<h2>Ausgang</h2>') && str_contains($s, 'href="/dokumente/ausgang" data-dk-aktualisieren')
    && str_contains(aufruf($dir, '/dokumente/ausgang?bereich=buch', 'anna'), 'placeholder="Name oder Nummer suchen"'), 'Ausgang: Kopf mit Drehpfeil, Suche sagt, was sie findet');
check(code($s) === 200 && str_contains($s, 'Nichts zu senden.') && str_contains($s, 'data-dk-hochladen="/dokumente/ausgang/hochladen"') && str_contains($s, 'Verzeichnis') && str_contains($s, 'vFax'), 'leerer Ausgang');
check(str_contains($s, 'aria-current="page">') && preg_match('/style="|onclick=|<style/i', $s) === 0, 'Ausgang: Knopfleiste, keine Inline-Stile');
check(str_contains(aufruf($dir, '/dokumente/', 'anna'), 'href="/dokumente/ausgang"'), 'Knopf „Ausgang“ im Posteingang');
$kopfFax = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => rawurlencode('Befundanforderung.pdf')];
check(code(aufruf($dir, '/dokumente/ausgang/hochladen', 'erika', null, $kopfFax, $klinik)) === 403 && code(aufruf($dir, '/dokumente/ausgang/hochladen', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'], $klinik)) === 403, 'Fax hochladen: Recht und Marke');
check(code(aufruf($dir, '/dokumente/ausgang/hochladen', 'anna', null, $kopfFax, 'nichts')) === 422, 'Fax hochladen: kein PDF');
$s = aufruf($dir, '/dokumente/ausgang/hochladen', 'anna', null, $kopfFax, $klinik);
check(code($s) === 200 && str_contains($s, '"id":1'), 'Fax hochgeladen: ' . $s);
$s = aufruf($dir, '/dokumente/ausgang?id=1', 'anna');
check(str_contains($s, 'Befundanforderung') && str_contains($s, 'name="empf[0][name]"') && str_contains($s, 'name="empf[4][nummer]"') && str_contains($s, 'Fax senden') && str_contains($s, '/dokumente/ausgang/seite/1/2.png'), 'Entwurf mit Empfängerfeldern und Seitenbildern');
check(str_starts_with(aufruf($dir, '/dokumente/ausgang/seite/1/1.png?v=1', 'anna'), "\x89PNG") && code(aufruf($dir, '/dokumente/ausgang/seite/1/9.png', 'anna')) === 404 && code(aufruf($dir, '/dokumente/ausgang/seite/7/1.png', 'anna')) === 404, 'Seitenbild des Faxes');
check(str_starts_with(aufruf($dir, '/dokumente/ausgang/datei/1', 'anna'), '%PDF-') && code(aufruf($dir, '/dokumente/ausgang/bericht/1', 'anna')) === 404, 'Fax als PDF, noch kein Bericht');
// Verzeichnis: Einträge der Praxis mit Faxnummer, hier nur ansehen und als Favorit merken
check(str_contains(aufruf($dir, '/dokumente/ausgang?bereich=buch', 'anna'), 'Noch keine Einträge mit Faxnummer'), 'Verzeichnis: leer');
dk_verzeichnis("$dir/patienten", [['name' => 'Labor Beispiel', 'fax' => '030 9876543', 'symbol' => 'labor'], ['name' => 'Taxi Nur Telefon', 'telefon' => '030 1110000']]);
check(ort(aktion($dir, 'anna', ['aktion' => 'kontakt-favorit', 'nummer' => '030 9876543', 'an' => '1'])) !== '' && str_contains(ort(aktion($dir, 'erika', ['aktion' => 'kontakt-favorit', 'nummer' => '030 9876543', 'an' => '0'])), 'fehler='), 'Favorit nur mit dem Recht Fax');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'kontakt', 'name' => 'x', 'nummer' => '030 1234567'])), 'fehler='), 'eigene Einträge gibt es nicht mehr');
$s = aufruf($dir, '/dokumente/ausgang?bereich=buch', 'anna');
check(str_contains($s, 'Labor Beispiel') && str_contains($s, '0309876543') && str_contains($s, '<span class="dk-ksym" title="Labor">') && str_contains($s, 'Kein Favorit mehr') && str_contains($s, 'Im Verzeichnis ändern') && !str_contains($s, 'Taxi Nur Telefon'), 'Verzeichnis: nur Einträge mit Faxnummer');
// „Absender anrufen“ (Wunsch des Nutzers 19.12.2026): nie die Faxnummer wählen, nur eine im Telefonbuch hinterlegte Telefonnummer.
$mitTelefon = ['PRAXISHERZ_MENUE' => rawurlencode(json_encode(['apps' => ['/telefon/' => 'Telefon'], 'ids' => ['/telefon/' => 'telefon']]))];
$dbAnruf = new PDO('sqlite:' . "$dir/daten/dokumente.db");
$vorher = $dbAnruf->query('SELECT quelle, herkunft, absender FROM dokumente WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$dbAnruf->prepare("UPDATE dokumente SET quelle = 'fax', herkunft = ?, absender = ? WHERE id = 1")->execute(['+49301112223', 'Praxis Dr. Muster']);
$s = aufruf($dir, '/dokumente/?id=1', 'anna', null, $mitTelefon);
check(!str_contains($s, 'waehlen=') && str_contains($s, 'Telefonnummer des Absenders hinterlegen') && str_contains($s, '/verwaltung/patienten?art=fest&amp;neu=1&amp;name=Praxis+Dr.+Muster&amp;fax=0301112223'), 'Fax ohne Eintrag: Faxnummer wird gewählt oder der Weg ins Verzeichnis fehlt');
dk_verzeichnis("$dir/patienten", [['name' => 'Praxis Dr. Muster', 'fax' => '030 1112223']]);
$s = aufruf($dir, '/dokumente/?id=1', 'anna', null, $mitTelefon);
check(!str_contains($s, 'waehlen=') && preg_match('#<li><a href="/verwaltung/patienten\?art=fest&amp;id=\d+"#', $s) === 1, 'Fax mit Eintrag ohne Telefonnummer: kein Weg zum Eintrag');
dk_verzeichnis("$dir/patienten", [['name' => 'Praxis Dr. Muster', 'fax' => '030 1112223', 'telefon' => '030 1112220']]);
$s = aufruf($dir, '/dokumente/?id=1', 'anna', null, $mitTelefon);
check(str_contains($s, 'data-dk-anrufen="0301112220"') && !str_contains($s, 'data-dk-anrufen="+49301112223"') && str_contains($s, 'name="an" value="') && !str_contains($s, 'Telefonnummer des Absenders hinterlegen'), 'Absender anrufen wählt nicht die hinterlegte Telefonnummer');
check(!str_contains(aufruf($dir, '/dokumente/?id=1', 'anna'), 'data-dk-anrufen'), 'Absender anrufen ohne Modul Telefon');
$dbAnruf->prepare('UPDATE dokumente SET quelle = ?, herkunft = ?, absender = ? WHERE id = 1')->execute([$vorher['quelle'], $vorher['herkunft'], $vorher['absender']]);
$dbAnruf = null;
$s = aufruf($dir, '/dokumente/ausgang?id=1', 'anna');
check(str_contains($s, 'data-fx-wahl data-name="Labor Beispiel" data-nummer="0309876543"') && preg_match('/data-fx-wahl data-name="Labor Beispiel"[^>]*><span class="dk-ksym"/', $s) && str_contains($s, '<option value="Labor Beispiel"'), 'Favorit als Knopf mit Symbol, Telefonbuch als Vorschlag');
// Senden
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-senden', 'id' => '1', 'empf' => [['name' => 'Teuer', 'nummer' => '0900 123456']]])), 'fehler='), 'gesperrte Nummer');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'fax-senden', 'id' => '1', 'empf' => [['name' => 'Labor Beispiel', 'nummer' => '']]])), 'fehler='), 'Senden nur mit Recht');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-senden', 'id' => '1', 'empf' => [['name' => 'Labor Beispiel', 'nummer' => '']]])), 'ausgang?id=1&ok=fax-gesendet'), 'Fax gesendet');
$auftraege = glob("$dir/austausch/queue/JOB-*/job.json");
check(count($auftraege) === 1, 'ein Auftrag bei der Telefonanlage');
$s = aufruf($dir, '/dokumente/ausgang?id=1', 'anna');
check(str_contains($s, 'Wartet auf die Leitung') && str_contains($s, 'value="fax-abbrechen"') && !str_contains($s, 'name="empf[0][name]"'), 'unterwegs: Stand und Abbrechen');
// Der Fax-Dienst meldet einen gescheiterten Versuch und schließt dann mit einem Fehlerbericht ab.
$j = json_decode((string)file_get_contents($auftraege[0]), true);
$j['status'] = 'FAILED'; $j['result'] = ['reason' => 'BUSY', 'faxpages_sent' => 0];
$j['versuche'] = [['nr' => 1, 'zeit' => date('c'), 'grund' => 'BUSY', 'ecm' => 'yes', 'rate' => 9600, 'dialstatus' => 'BUSY']];
mkdir("$dir/austausch/sendefehler/berichte", 0770, true);
file_put_contents("$dir/austausch/sendefehler/berichte/fax-1__{$j['job_id']}__FAILED.pdf", $klinik);
file_put_contents("$dir/austausch/sendefehler/berichte/fax-1__{$j['job_id']}.json", json_encode($j));
unlink($auftraege[0]); unlink(dirname($auftraege[0]) . '/doc.pdf'); rmdir(dirname($auftraege[0]));
$s = aufruf($dir, '/dokumente/ausgang/stand', 'anna');
check(preg_match('/^\{"stand":"1-\d+"\}/', $s) === 1, 'Stand des Ausgangs: ' . $s);
$s = aufruf($dir, '/dokumente/ausgang?id=1', 'anna');
check(str_contains($s, 'Das Fax kam nicht an') && str_contains($s, 'Besetzt') && strpos($s, 'Erneut senden') < strpos($s, 'Technische Einzelheiten') && str_contains($s, 'dk-versuche') && str_contains($s, 'Fehlerbericht</a>') && str_contains($s, 'Erneut senden') && str_contains($s, 'Empfänger ändern'), 'Fehler mit Versuchen und Bericht');
check(str_starts_with(aufruf($dir, '/dokumente/ausgang/bericht/1', 'anna'), '%PDF-'), 'Bericht als PDF');
$h = json_decode((string)strstr(aufruf($dir, '/dokumente/hinweise', 'anna'), "\n#CODE", true), true)['hinweise'];
check(count(array_filter($h, fn($x) => $x['titel'] === '1 Fax nicht gesendet' && $x['link'] === '/dokumente/ausgang')) === 1, 'Hinweis „Fax nicht gesendet“');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-entwurf-zurueck', 'id' => '1'])), 'ok=fax-zurueck') && str_contains(aufruf($dir, '/dokumente/ausgang?id=1', 'anna'), 'value="Labor Beispiel"'), 'Empfänger ändern: wieder Entwurf, Empfänger vorbelegt');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-loeschen', 'id' => '1', 'zurueck' => '/dokumente/ausgang?id=1'])), '/dokumente/ausgang?ok=fax-weg') && !glob("$dir/daten/ausgang/*.pdf"), 'Entwurf gelöscht');
// Aus dem Posteingang faxen
$s = aufruf($dir, '/dokumente/?id=1', 'anna');
check(str_contains($s, 'In den Ausgang legen</button>'), 'Knopf „In den Ausgang legen“ am Dokument');
$o = ort(aktion($dir, 'anna', ['aktion' => 'fax-entwurf', 'id' => '1']));
check(str_contains($o, '/dokumente/ausgang?id=2&ok=fax-entwurf') && str_contains(aufruf($dir, $o, 'anna'), 'Aus dem Posteingang'), 'Dokument aus dem Posteingang als Fax-Entwurf');
// E-Mail an Patienten (Entwurf A): Umschalter, Patient, Senden
check(str_contains($s, 'An den Patienten schicken</button>') && str_contains($s, 'name="weg" value="mail"'), 'Knopf „An Patienten“ am Dokument');
$s = aufruf($dir, '/dokumente/ausgang?id=2', 'anna');
check(str_contains($s, 'class="dk-weg"') && str_contains($s, '<span class="dk-weg-an" aria-current="true">') && str_contains($s, 'Per E-Mail</button>') && !preg_match('/<button[^>]*disabled[^>]*>[^<]*<svg[^>]*>.*?Per Fax/s', $s)
    && str_contains($s, 'name="empf[0][name]"'), 'Umschalter über dem Fax-Formular, gewählter Weg markiert, nicht ausgegraut');
// Der sicher zugeordnete Patient des Dokuments steht schon am Fax-Entwurf; für die Schritte ohne Patient wieder leeren
(new PDO("sqlite:$dir/daten/dokumente.db"))->exec("UPDATE faxe SET patient = '', mail = '' WHERE id = 2");
check(str_contains(aufruf($dir, '/dokumente/ausgang?id=2', 'anna'), 'Freiwillig. Wohnt der Patient in einem Heim'), 'Fax ohne Patient: die Suche ist freiwillig');
check(str_ends_with(ort(aktion($dir, 'anna', ['aktion' => 'pp-weg', 'id' => '2', 'weg' => 'mail'])), '/dokumente/ausgang?id=2'), 'auf E-Mail umgeschaltet');
$s = aufruf($dir, '/dokumente/ausgang?id=2', 'anna');
check(str_contains($s, 'value="pp-patient"') && str_contains($s, 'data-dk-psuche') && str_contains($s, 'value="pp-senden"') && str_contains($s, 'name="passwort" value="sms" checked') && str_contains($s, 'name="form" value="zip" checked')
    && !str_contains($s, 'name="empf[0][name]"') && str_contains($s, 'Bitte oben zuerst den Patienten eintragen') && preg_match('/<div class="pk-platz dk-pk">.*?data-dk-psuche.*?Kein Patient.*?data-dk-pkform/s', $s) && !str_contains((string)strstr($s, '<main'), 'Kasse'), 'E-Mail-Formular ohne Patient, Patient oben in der Leiste');
check(preg_match('/style="|onclick=|<style/i', $s) === 0, 'E-Mail-Formular ohne Inline-Stile');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'pp-senden', 'id' => '2', 'dann' => 'einwilligung', 'email' => 'vorher@example.org'])), 'fehler='), 'Einwilligung ohne Patient: Fehler');
check(str_contains(aufruf($dir, '/dokumente/ausgang?id=2', 'anna'), 'value="vorher@example.org"'), 'eingetippte E-Mail bleibt stehen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'pp-patient', 'id' => '2', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '12345', 'quelle' => 'telefonbuch'])), 'ausgang?id=2'), 'Patient gewählt');
$s = aufruf($dir, '/dokumente/ausgang?id=2', 'anna');
check(str_contains($s, 'Max Mustermann') && str_contains($s, 'Anderer Patient'), 'Patientenkarte');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'pp-senden', 'id' => '2', 'email' => 'max@example.org'])), 'fehler='), 'Senden nur mit Recht');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'pp-senden', 'id' => '2', 'email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip'])), 'nicht+schriftlich'),
    'ohne schriftliche Einwilligung (kein Patientenverzeichnis) nur mit Haken „mündlich zugestimmt“');
$o = ort(aktion($dir, 'anna', ['aktion' => 'pp-senden', 'id' => '2', 'email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip', 'muendlich' => '1']));
check(str_contains($o, 'ok=pp-gesendet') && count(glob("$dir/nachrichten/*.json")) === 1 && count(glob("$dir/nachrichten/*.anhang")) === 1, 'E-Mail mit Anhang im Nachrichten-Ausgang: ' . $o);
// Rückgängig oben auf der nächsten Seite; danach wieder Entwurf
$s = aufruf($dir, $o, 'anna');
check(str_contains($s, 'data-rueck="') && str_contains($s, 'value="pp-senden-zurueck"') && !str_contains($s, 'Die E-Mail ist unterwegs'), 'Leiste „Rückgängig“ statt „unterwegs“');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'pp-senden-zurueck', 'id' => '2'])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'pp-senden-zurueck', 'id' => '2', 'csrf' => 'falsch'])), 'fehler=')
    && count(glob("$dir/nachrichten/*.json")) === 1, 'Zurücknehmen nur mit Recht und Marke');
$o = ort(aktion($dir, 'anna', ['aktion' => 'pp-senden-zurueck', 'id' => '2']));
$s = aufruf($dir, $o, 'anna');
check(str_contains($o, 'ok=pp-senden-zurueck') && glob("$dir/nachrichten/*") === [] && !str_contains($s, 'data-rueck') && str_contains($s, 'value="pp-senden"') && str_contains($s, 'value="max.mustermann@example.org"'), 'zurückgenommen: Entwurf mit denselben Angaben');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'pp-senden-zurueck', 'id' => '2'])), 'Zu+sp'), 'zweites Mal: zu spät');
aktion($dir, 'anna', ['aktion' => 'pp-senden', 'id' => '2', 'email' => 'max.mustermann@example.org', 'handy' => '0170 1234567', 'passwort' => 'sms', 'form' => 'zip', 'muendlich' => '1']);
$s = aufruf($dir, '/dokumente/ausgang?id=2', 'anna');
check(str_contains($s, 'E-Mail wird verschickt') && str_contains($s, 'max.mustermann@example.org') && str_contains($s, 'ZIP mit Passwort, Passwort per SMS'), 'unterwegs');
$s = aufruf($dir, '/dokumente/ausgang', 'anna');
check(str_contains($s, '<small>E-Mail · '), 'Weg „E-Mail“ in der grauen Zeile der Liste');
// Einstellungen
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'id="fax"') && str_contains($s, 'name="drucker[0][name]" value="vFax"') && str_contains($s, 'Telefonanlage verbunden') && str_contains($s, 'name="fax_ausland"'), 'Einstellungen: Fax');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'fax-einst', 'fax_ausland' => '1', 'fax_mail' => 'anmeldung@example.org'])), 'ok=gespeichert#fax') && str_ends_with(ort(aktion($dir, 'admin', ['aktion' => 'fax-einst', 'fax_mail' => 'x'])), '#fax') && $wert('fax_ausland') === '1', 'Fax-Einstellungen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-einst', 'fax_mail' => ''])), 'fehler='), 'Fax-Einstellungen nur Admin');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'fax-drucker', 'drucker' => [['name' => 'vFax'], ['name' => 'vFaxLabor', 'bezeichnung' => 'Labor', 'nummer' => '030 9876543', 'sofort' => '1']]])), 'ok=gespeichert#faxdrucker') && str_contains((string)file_get_contents("$dir/daten/drucker.json"), 'vFaxLabor'), 'Faxdrucker gespeichert');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'fax-drucker', 'drucker' => [['name' => 'Laserdrucker']]])), 'fehler='), 'Faxdrucker: Name geprüft');
// Ohne E-Mail und SMS: „per SMS“ ist gesperrt, der Grund steht mit Link da – für die Anmeldung „Bitte den Admin fragen.“
$vb = (string)file_get_contents("$dir/verbindungen/dokumente.json");
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['nachrichten' => ['mail' => false, 'sms' => false] + json_decode($vb, true)['nachrichten']] + json_decode($vb, true)));
aktion($dir, 'anna', ['aktion' => 'fax-entwurf', 'id' => '1', 'weg' => 'mail']);
$pe = (int)(new PDO('sqlite:' . "$dir/daten/dokumente.db"))->query("SELECT MAX(id) FROM faxe WHERE weg = 'mail' AND status = 'entwurf'")->fetchColumn();
check($pe > 0, 'Entwurf an den Patienten');
$menueA = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/dokumente/' => 'Dokumente'], 'ids' => ['/dokumente/' => 'dokumente'], 'admin' => true, 'login' => 'admin']))];
$s = aufruf($dir, "/dokumente/ausgang?id=$pe", 'admin', null, $menueA);
check(str_contains($s, 'value="sms" disabled') && str_contains($s, 'value="geb" checked') && str_contains($s, 'SMS ist noch nicht eingerichtet. <a class="ziel" href="/verwaltung/verbindungen?v=sms"') && str_contains($s, 'Es fehlt eine E-Mail-Adresse zum Senden. <a class="ziel" href="/verwaltung/verbindungen?v=mail"'), 'ohne SMS: Geburtsdatum vorgewählt, Links zum Einrichten');
$s = aufruf($dir, "/dokumente/ausgang?id=$pe", 'anna');
check(!str_contains($s, 'v=sms"') && !str_contains($s, '(nur Admin)') && str_contains($s, 'SMS ist noch nicht eingerichtet. <span class="ziel-fragen">Bitte den Admin fragen.</span>'), 'Anmeldung ohne toten Link');
file_put_contents("$dir/verbindungen/dokumente.json", $vb);
aktion($dir, 'anna', ['aktion' => 'fax-loeschen', 'id' => (string)$pe]);
// Einstellungen nach Thema: jedes Teil genau einmal, unter seinem Thema und in dieser Reihenfolge; die bisherigen Kennungen bleiben
$menueE = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/dokumente/' => 'Dokumente'], 'ids' => ['/dokumente/' => 'dokumente'], 'admin' => true, 'login' => 'admin']))];
$s = aufruf($dir, '/dokumente/einstellungen', 'admin', null, $menueE);
$themen = ['g-eingaenge' => ['eingaenge', 'post'], 'g-erkennen' => ['aufbereitung', 'ki', 'benennung'], 'g-regeln' => ['emails', 'mail-regeln', 'regeln', 'rechnungen'], 'g-arzt' => ['vidierknoepfe', 'ablauf', 'vertretung', 't2med'],
    'g-versand' => ['fax', 'faxdrucker', 'antworten', 'patientenpost']];
preg_match_all('/<(?:section class="einst-thema"|details class="fold") id="([a-z0-9-]+)"/', $s, $ids);
$soll = [];
foreach ($themen as $g => $teile) $soll = [...$soll, $g, ...$teile];
check($ids[1] === [...$soll, 'aufbewahrung', 'auswertung'], 'Themen und Teile: ' . implode(' ', $ids[1]));
preg_match_all('/class="einst-thema" id="[a-z-]+" data-titel="([^"]+)" data-symbol="([a-z-]+)"/', $s, $tm);
check($tm[1] === ['Eingänge', 'Erkennen und benennen', 'Sortieren und Regeln', 'Arzt und Akte', 'Fax und Versand'] && count(array_unique($tm[2])) === 5, 'Themen mit eigenem Symbol');
foreach (['sortieren', 'dringend_stunden', 'fax_ausland', 'fax_mail', 'auto', 'ziel', 'leer', 'muster', 'kuerzel', 'prompt', 'lernen'] as $feld)
    check(preg_match_all('/<form(?:(?!<\/form>).)*name="' . $feld . '"/s', $s) === 1, "Feld $feld steht genau einmal da");
check(substr_count($s, '<details') === substr_count($s, '</details>') && substr_count($s, '<section') === substr_count($s, '</section>') && substr_count($s, '<div') === substr_count($s, '</div>'), 'Einstellungen: alles geschlossen');
preg_match_all('/href="#([a-z-]+)"/', $s, $anker);
foreach (array_unique($anker[1]) as $x) check(str_contains($s, 'id="' . $x . '"'), "Anker #$x gibt es");
check(str_contains($s, 'href="/verwaltung/module#m-personal"') && str_contains($s, 'href="/verwaltung/verbindungen?v=ki"') && !preg_match('/style="|onclick=|<style/i', $s), 'Fehlt das Modul Personal, führt ein Link zur Installation');
// --- Regeln, Gelerntes, Auswertung, Filter, Teilen, Stapel ---
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'id="regeln"') && str_contains($s, 'Noch keine Regel.') && str_contains($s, 'id="auswertung"') && str_contains($s, 'name="dringend_stunden" value="4"') && str_contains($s, 'Aus Korrekturen lernen'), 'Einstellungen: Regeln, Auswertung, Stunden');
check(str_contains(aufruf($dir, '/dokumente/einstellungen?regel=neu', 'admin'), 'Neue Regel') && !preg_match('/style="|onclick=|<style/i', $s), 'Formular für eine neue Regel');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'regel-speichern', 'name' => 'X', 'wort' => 'newsletter', 'art' => 'werbung'])), 'fehler='), 'Regeln nur Admin');
$o = ort(aktion($dir, 'admin', ['aktion' => 'regel-speichern', 'wahl' => 'neu', 'name' => 'Ohne Bedingung', 'art' => 'werbung']));
check(str_contains($o, 'einstellungen?regel=neu') && str_contains($o, 'fehler=') && str_ends_with($o, '#regeln'), 'Fehler lässt das Formular offen: ' . $o);
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'regel-speichern', 'name' => 'Newsletter', 'wort' => 'newsletter', 'art' => 'werbung', 'papierkorb' => '3', 'arzt' => '*'])), 'ok=gespeichert#regeln'), 'Regel gespeichert');
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(preg_match('/name="regel" value="([0-9a-f]{8})"/', $s, $rm) === 1 && str_contains($s, 'Text enthält „newsletter“') && str_contains($s, 'nach 3 Tagen in den Papierkorb') && str_contains($s, 'allen Ärztinnen und Ärzten vorlegen'), 'Regel in der Liste');
check(str_contains(aufruf($dir, '/dokumente/einstellungen?regel=' . $rm[1], 'admin'), 'Regel ändern'), 'Regel bearbeiten');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'regel-loeschen', 'regel' => $rm[1]])), 'ok=regel-weg#regeln') && str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'Noch keine Regel.'), 'Regel gelöscht');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'lernen', 'vergessen' => '1'])), 'ok=gespeichert#regeln') && !str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'name="lernen" value="1" checked'), 'Lernen ausgeschaltet');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ablauf', 'dringend_stunden' => '99'])), 'fehler=') && $wert('dringend_arzt') === '1', 'Stunden geprüft, vorher nichts geändert');
$kopfS = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => rawurlencode('sammel.pdf')];
check(code(aufruf($dir, '/dokumente/hochladen', 'anna', null, $kopfS, dk_text_pdf([['Sammelscan erster Brief mit genug Text fuer die Erkennung.'], ['Sammelscan zweiter Brief mit ganz anderem Inhalt und genug Text.']]))) === 200, 'Sammelscan hochgeladen');
dienst($dir, 'verarbeiten');
$s = aufruf($dir, '/dokumente/?q=Sammelscan', 'anna');
check(preg_match('/data-id="(\d+)"/', $s, $sm) === 1 && str_contains($s, 'Treffer aus Offen, Beim Arzt und Erledigt') && str_contains($s, 'data-dk-filter') && str_contains($s, 'data-dk-mehrere') && str_contains($s, 'data-dk-stapel'), 'Suche über alle Bereiche, Filter, Mehrfachauswahl');
$sid = $sm[1];
$s = aufruf($dir, '/dokumente/?id=' . $sid, 'anna');
check(str_contains($s, 'name="aktion" value="teilen"') && str_contains($s, 'Ab Seite 2 abtrennen?'), 'Knopf zum Teilen ab Seite 2');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'teilen', 'id' => $sid, 'seite' => '2'])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'teilen', 'id' => $sid, 'seite' => '1'])), 'fehler='), 'Teilen: Recht und Seite geprüft');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'teilen', 'id' => $sid, 'seite' => '2'])), 'ok=geteilt'), 'geteilt');
dienst($dir, 'verarbeiten');
$s = aufruf($dir, '/dokumente/?id=' . $sid, 'anna');
check(str_contains($s, 'Anderes Dokument anhängen</summary>') && preg_match('/name="anderes" required><option value="">Bitte wählen<\/option>(?:<option value="\d+">[^<]*<\/option>)*<option value="(\d+)">[^<]*1 S\.\)/', $s, $am) === 1, 'Auswahl zum Anhängen');
check(str_contains(aufruf($dir, '/dokumente/?quelle=upload&tage=7', 'anna'), '<option value="upload" selected>'), 'Filter bleibt gewählt');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'stapel', 'was' => 'weg', 'ids' => [$sid]])), 'fehler=') && str_contains(ort(aktion($dir, 'erika', ['aktion' => 'stapel', 'was' => 'erledigen', 'ids' => [$sid]])), 'fehler='), 'Stapel: Aktion und Recht geprüft');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'stapel', 'was' => 'papierkorb', 'ids' => [$sid, 'x']])), '?rg=') && str_contains(aufruf($dir, '/dokumente/?bereich=papierkorb&id=' . $sid, 'anna'), 'Wiederherstellen'), 'Stapel in den Papierkorb');
// Wiedervorlage, Tagesübersicht, Vertretung, Fundstellen, frühere Dokumente
$brief = dk_text_pdf([['Kardiologische Praxis Dr. Muster', 'Beispielstadt, 05.12.2026', 'Befundbericht zur Wiedervorlage', 'Patientin: Musterfrau, Erika, geb. 12.08.1955', 'Echokardiographie mit normaler Funktion, Kontrolle in einem Jahr empfohlen.']]);
$w = json_decode(strstr(aufruf($dir, '/dokumente/hochladen', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => 'wieder.pdf'], $brief), "\n#CODE", true), true);
$wid = (int)($w['id'] ?? 0);
check($wid > 0, 'Dokument für die Wiedervorlage hochgeladen');
dienst($dir, 'verarbeiten');
$morgen = date('Y-m-d', time() + 86400);
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient', 'id' => $wid, 'nachname' => 'Musterfrau', 'vorname' => 'Erika', 'geburtsdatum' => '12.08.1955'])), 'ok='), 'Patient eingetragen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'angaben', 'id' => $wid, 'art' => 'labor', 'absender' => 'Kardiologische Praxis Dr. Muster', 'datum' => '05.12.2026'])), 'ok=gespeichert'), 'Art Laborbericht wählbar');
$s = aufruf($dir, '/dokumente/?id=' . $wid, 'anna');
check(str_contains($s, 'class="dk-stellen"') && str_contains($s, '<rect class="p"') && str_contains($s, '<rect class="d"') && str_contains($s, 'data-dk-stellen') && str_contains($s, 'name="wieder"') && str_contains($s, 'Laborbericht'), 'Fundstellen im Seitenbild, Formular Wiedervorlage');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'wiedervorlage', 'id' => $wid, 'wieder' => $morgen])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'wiedervorlage', 'id' => $wid, 'wieder' => date('Y-m-d')])), 'fehler='), 'Wiedervorlage: Recht und Datum geprüft');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'wiedervorlage', 'id' => $wid, 'wieder' => $morgen, 'wieder_notiz' => 'Befund nachfragen'])), 'ok=wiedervorlage'), 'auf Wiedervorlage gelegt');
$s = aufruf($dir, '/dokumente/?bereich=spaeter', 'anna');
check(str_contains($s, 'Später<span class="n">1</span>') && str_contains($s, 'Befund nachfragen') && str_contains($s, 'Wiedervorlage am ' . date('d.m.Y', time() + 86400)) && str_contains($s, 'Aufheben'), 'Reiter „Später“');
check(!str_contains(aufruf($dir, '/dokumente/', 'anna'), 'data-id="' . $wid . '"'), 'nicht mehr im Posteingang');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'wiedervorlage-weg', 'id' => $wid])), 'ok=wiedervorlage-weg') && str_contains(aufruf($dir, '/dokumente/', 'anna'), 'data-id="' . $wid . '"'), 'Wiedervorlage aufgehoben');
// zweites Dokument derselben Patientin: „Frühere Dokumente“
$brief2 = dk_text_pdf([['Kardiologische Praxis Dr. Muster', 'Beispielstadt, 11.12.2026', 'Zweiter Bericht', 'Patientin: Musterfrau, Erika, geb. 12.08.1955', 'Langzeit-EKG ohne Auffaelligkeiten, keine Aenderung der Medikation.']]);
$w2 = (int)(json_decode(strstr(aufruf($dir, '/dokumente/hochladen', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_X_DOKUMENTE_DATEI' => 'zwei.pdf'], $brief2), "\n#CODE", true), true)['id'] ?? 0);
dienst($dir, 'verarbeiten');
aktion($dir, 'anna', ['aktion' => 'patient', 'id' => $w2, 'nachname' => 'Musterfrau', 'vorname' => 'Erika', 'geburtsdatum' => '12.08.1955']);
$s = aufruf($dir, '/dokumente/?id=' . $w2, 'anna');
check(str_contains($s, 'Frühere Dokumente') && str_contains($s, 'id=' . $wid), 'frühere Dokumente der Patientin');
// Tagesübersicht für die Ärztin
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => $wid, 'arzt' => 'erika', 'frage' => 'Kontrolle vorziehen?'])), 'ok=vorgelegt') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => $w2, 'arzt' => ''])), 'ok=vorgelegt'), 'zwei Dokumente vorgelegt');
$s = aufruf($dir, '/dokumente/vidieren', 'erika');
check(str_contains($s, 'ansicht=uebersicht'), 'Knopf zur Übersicht');
$s = aufruf($dir, '/dokumente/vidieren?ansicht=uebersicht', 'erika');
check(code($s) === 200 && str_contains($s, 'Neu für Sie') && substr_count($s, 'class="dk-uezeile') === 2 && str_contains($s, 'Kontrolle vorziehen?') && str_contains($s, 'Musterfrau, Erika') && substr_count($s, 'name="weiter" value="1"') === 2, 'Tagesübersicht „Neu für Sie“');
check(code(aufruf($dir, '/dokumente/vidieren?ansicht=uebersicht', 'anna')) !== 200, 'Übersicht nur mit dem Recht „vidieren“');
$o = ort(aufruf($dir, '/dokumente/aktion', 'erika', ['aktion' => 'vidieren', 'id' => $wid, 'notiz' => '', 'weiter' => '1', 'csrf' => CSRF, 'zurueck' => '/dokumente/vidieren?ansicht=uebersicht']));
check(str_contains($o, '/dokumente/vidieren?ansicht=uebersicht') && str_contains($o, '&rg='), 'Gesehen führt zurück in die Übersicht: ' . $o);
$s = aufruf($dir, '/dokumente/vidieren?ansicht=uebersicht', 'erika');
check(substr_count($s, 'class="dk-uezeile') === 1, 'danach noch ein Dokument');
check(str_contains($s, 'name="knopf" value="anrufen"') && str_contains($s, 'data-dk-notizfeld'), 'Knöpfe der Praxis auch in der Übersicht');
aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => $w2]);
check(str_contains(aufruf($dir, '/dokumente/vidieren?ansicht=uebersicht', 'erika'), 'Nichts zu vidieren.'), 'Übersicht leer');
// Einstellungen: Vertretung, von selbst ablegen, nur KI im Praxisnetz
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 't2med', 'eintrag' => '1', 'auto_ablage' => '1', 'arzt_ablage' => '1', 'kuerzel' => 'n'])), 'ok=gespeichert'), 'von selbst ablegen eingeschaltet');
check(str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => '0b0b0b0b', 'nur_lokal' => '1', 'datenschutz' => '1'])), 'fehler=') && str_contains(ort(aktion($dir, 'admin', ['aktion' => 'ki', 'anbieter' => 'a1b2c3d4', 'nur_lokal' => '1'])), 'ok=gespeichert'), 'nur KI im Praxisnetz');
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'name="arzt_ablage" value="1" checked') && str_contains($s, 'name="auto_ablage" value="1" checked') && str_contains($s, 'name="nur_lokal" value="1" checked') && str_contains($s, 'id="vertretung"') && str_contains($s, 'Dr. med. Erika Beispiel wird vertreten von ') && !str_contains($s, 'name="v[') && str_contains($s, 'Es hat noch nichts gemeldet'), 'Einstellungen zeigen die neuen Schalter');
aktion($dir, 'admin', ['aktion' => 't2med', 'eintrag' => '1', 'kuerzel' => 'n']);
// Medikation nach Art und Aufgabe aus „Zu tun“
(new PDO('sqlite:' . "$dir/daten/dokumente.db"))->prepare("UPDATE dokumente SET status = 'offen', kern = ? WHERE id = ?")->execute([json_encode(['medikation' => [['art' => 'neu', 'text' => 'Pantoprazol 40 mg 1-0-0'], ['art' => 'abgesetzt', 'text' => 'Metamizol 500 mg']], 'zu_tun' => ['Blutbild in 4 Wochen kontrollieren']]), $w2]);
$s = aufruf($dir, '/dokumente/?id=' . $w2, 'anna');
check(str_contains($s, '<li class="neu"><span class="dk-medart">Neu</span>') && str_contains($s, '<li class="abgesetzt"><span class="dk-medart">Abgesetzt</span>') && str_contains($s, 'name="text" value="Blutbild in 4 Wochen kontrollieren"') && str_contains($s, 'Als Aufgabe anlegen'), 'Medikation nach Art, Knopf an „Zu tun“');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'aufgabe', 'id' => $w2, 'text' => 'Blutbild in 4 Wochen kontrollieren', 'fuer' => '', 'faellig' => ''])), 'ok=aufgabe'), 'Aufgabe aus „Zu tun“ angelegt');
$s = aufruf($dir, '/dokumente/?id=' . $w2, 'anna');
check(!str_contains($s, 'Als Aufgabe anlegen') && str_contains($s, 'Dazu gibt es schon eine Aufgabe.'), 'danach Marke statt Knopf');
// Dokument fotografieren
$bild = imagecreatetruecolor(600, 800);
imagefill($bild, 0, 0, 0xF4F4F4);
for ($y = 60; $y < 740; $y += 40) imagefilledrectangle($bild, 50, $y, 540, $y + 10, 0x202020);
ob_start(); imagepng($bild); $png = (string)ob_get_clean();
$fk = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$s = aufruf($dir, '/dokumente/foto', 'anna');
check(code($s) === 200 && str_contains($s, 'data-dk-foto') && str_contains($s, 'capture="environment"') && str_contains($s, 'Noch keine Seite aufgenommen.') && str_contains($s, 'data-dk-fotogrund>„Fertig“ und „Verwerfen“') && substr_count($s, 'aria-label="Seite fotografieren"') === 1 && substr_count($s, 'aria-label="Aus den Bildern wählen"') === 1 && str_contains(aufruf($dir, '/dokumente/', 'anna'), 'href="/dokumente/foto"'), 'Seite „Dokument fotografieren“');
check(code(aufruf($dir, '/dokumente/foto', 'erika')) !== 200 && code(aufruf($dir, '/dokumente/foto/seite', 'erika', null, $fk, $png)) === 403 && code(aufruf($dir, '/dokumente/foto/seite', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'], $png)) === 403, 'Fotografieren nur für die Anmeldung und mit Marke');
check(code(aufruf($dir, '/dokumente/foto/seite', 'anna', null, $fk, 'kein Bild')) === 422 && code(aufruf($dir, '/dokumente/foto/fertig', 'anna', null, $fk, '')) === 422, 'kein Foto bzw. noch keine Seite');
check(str_contains(aufruf($dir, '/dokumente/foto/seite', 'anna', null, $fk, $png), '"seiten":1') && str_contains(aufruf($dir, '/dokumente/foto/seite', 'anna', null, $fk, $png), '"seiten":2'), 'zwei Seiten aufgenommen');
check(str_contains(aufruf($dir, '/dokumente/foto', 'anna'), '2 Seiten liegen noch von vorhin bereit.'), 'Seiten bleiben beim Neuladen');
$s = aufruf($dir, '/dokumente/foto/fertig', 'anna', null, $fk, '');
$fid = (int)(json_decode(strstr($s, "\n#CODE", true), true)['id'] ?? 0);
check(code($s) === 200 && $fid > 0, 'Foto als Dokument angelegt: ' . $s);
dienst($dir, 'verarbeiten');
$s = aufruf($dir, '/dokumente/?id=' . $fid, 'anna');
check(str_contains($s, 'Foto') && str_contains($s, 'Fotografiert (2 Seiten)'), 'fotografiertes Dokument im Posteingang');
aufruf($dir, '/dokumente/foto/seite', 'anna', null, $fk, $png);
check(str_contains(aufruf($dir, '/dokumente/foto/weg', 'anna', null, $fk, ''), '"seiten":0') && str_contains(aufruf($dir, '/dokumente/foto', 'anna'), 'Noch keine Seite aufgenommen.'), 'Seiten verworfen');
// Fax-Entwurf mit Empfänger (Vertretungsanfrage aus der Basis: Nummer und Name im Kopf)
$s = aufruf($dir, '/dokumente/ausgang/hochladen', 'anna', null, $kopfFax + ['HTTP_X_DOKUMENTE_NUMMER' => rawurlencode('030 1234571'), 'HTTP_X_DOKUMENTE_NAME' => rawurlencode('Hausarztpraxis Erika Muster')], $klinik);
$vid = (int)(json_decode(strstr($s, "\n#CODE", true), true)['id'] ?? 0);
$s = aufruf($dir, '/dokumente/ausgang?id=' . $vid, 'anna');
check($vid > 0 && str_contains($s, 'value="Hausarztpraxis Erika Muster"') && str_contains($s, '0301234571'), 'Fax-Entwurf mit Empfänger aus dem Kopf');
// Haken des Moduls
// --- E-Mail-Archiv: Seite, Ordner, Ziehen und Ablegen, Rechte ---
$anlegen = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
    . ' echo PraxisherzDokumente\Mailarchiv::aufnehmen(["kennung" => "20261220_080500_mail-0a1b2c3d4e5f", "von" => "rechnung@labor.example.org", "name" => "Labor Beispiel GmbH", "betreff" => "Rechnung 2026-1187", "text" => "Anbei unsere Rechnung.", "an" => [], "anhaenge" => []], time());';
$mailId = (int)shell_exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' PRAXISHERZ_DOKUMENTE_TELEFON=' . escapeshellarg("$dir/austausch") . ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin -r ' . escapeshellarg($anlegen));
check($mailId > 0, 'E-Mail im Archiv angelegt');
$s = aufruf($dir, '/dokumente/emails', 'anna');
check(str_contains($s, 'data-dk-aktualisieren'), 'E-Mails: Drehpfeil im Kopf');
check(code($s) === 200 && str_contains($s, 'data-dk-ordner') && str_contains($s, 'Labor Beispiel GmbH') && str_contains($s, 'Rechnung 2026-1187') && str_contains($s, 'data-dk-mail="' . $mailId . '"')
    && str_contains($s, '>E-Mails<span class="zaehler') && str_contains($s, 'value="mail-verschieben"') && !preg_match('/style="|onclick=|<style/i', $s), 'Seite E-Mails');
check(code(aufruf($dir, '/dokumente/emails', 'erika')) === 403, 'E-Mails nur für die Anmeldung');
check(!str_contains(aufruf($dir, '/dokumente/', 'anna'), 'Rechnung 2026-1187'), 'E-Mail steht nicht im Posteingang');
check(code(aufruf($dir, '/dokumente/seite/' . $mailId . '/1.png', 'anna')) === 200, 'Seitenbild der E-Mail');
$s = aktion($dir, 'anna', ['aktion' => 'mail-ordner-neu', 'name' => 'Kollegen', 'eltern' => '0', 'zurueck' => '/dokumente/emails']);
check(preg_match('#^/dokumente/emails\?o=(\d+)&ok=mail-ordner$#', ort($s), $om) === 1, 'Ordner anlegen: ' . ort($s));
$kopfJson = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'CONTENT_TYPE' => 'application/json'];
$s = aufruf($dir, '/dokumente/emails/verschieben', 'anna', null, $kopfJson, (string)json_encode(['ids' => [$mailId], 'ziel' => $om[1]]));
check(code($s) === 200 && str_contains($s, '"ok":true') && str_contains($s, '"ordner":"Kollegen"') && preg_match('/"vorher":\{"' . $mailId . '":"\d+"\}/', $s), 'Ziehen und Ablegen mit Ort für Rückgängig: ' . substr($s, 0, 200));
check(code(aufruf($dir, '/dokumente/emails/verschieben', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'], '{}')) === 403 && code(aufruf($dir, '/dokumente/emails/verschieben', 'erika', null, $kopfJson, '{}')) === 403
    && code(aufruf($dir, '/dokumente/emails/verschieben', 'anna', null, $kopfJson, '{"ids":[1],"ziel":"../x"}')) === 422, 'Verschieben: Marke, Recht, Ziel geprüft');
$exp = static fn(array $kopf, string $wer = 'anna', ?array $ids = null): string => aufruf($dir, '/dokumente/emails/export', $wer, null, $kopf, (string)json_encode(['ids' => $ids ?? [$mailId]]));
check(code($exp(['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'])) === 403 && code($exp($kopfJson, 'erika')) === 403 && code($exp($kopfJson, 'anna', [])) === 422 && str_contains($exp($kopfJson), 'noch nicht gew'), 'Export mehrerer: Marke, Recht, Auswahl, Ziel geprüft');
$s = aufruf($dir, '/dokumente/emails?o=' . $om[1], 'anna');
check(preg_match('/data-dk-mailexport="[^"]+" disabled data-dk-fehlt title="Der Ordner für Rechnungen ist noch nicht gewählt/', $s) === 1, 'Knopf für alle markierten: ohne Ziel ausgegraut mit Grund');
check(is_file("$dir/austausch/zurueck/20261220_080500_mail-0a1b2c3d4e5f.json"), 'Telefon erfährt vom Einsortieren');
$s = aufruf($dir, '/dokumente/emails?o=' . $om[1], 'anna');
check(str_contains($s, 'Rechnung 2026-1187') && str_contains($s, 'value="mail-ordner-weg"') && str_contains($s, 'data-loeschen="Ordner löschen?"'), 'E-Mail im eigenen Ordner, Ordner änderbar');
$s = aktion($dir, 'anna', ['aktion' => 'mail-regel-neu', 'id' => (string)$mailId, 'zurueck' => '/dokumente/emails?o=' . $om[1] . '&id=' . $mailId]);
check(str_contains(ort($s), 'ok=mail-regel'), 'Regel aus der E-Mail: ' . ort($s));
check(str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'Absender enthält „rechnung@labor.example.org“'), 'Regel steht in den Einstellungen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'mail-regel', 'absender' => 'x@example.org', 'betreff' => '', 'ordner' => $om[1]])), 'Recht'), 'Regeln in den Einstellungen nur für Admins');
// Aktionen des Dokuments führen zurück zu den E-Mails
$s = aktion($dir, 'anna', ['aktion' => 'erledigen', 'id' => (string)$mailId, 'zurueck' => '/dokumente/emails?o=' . $om[1] . '&id=' . $mailId]);
check(preg_match('#^/dokumente/emails\?o=' . $om[1] . '&rg=[0-9]+$#D', ort($s)) === 1, 'Erledigen bleibt bei den E-Mails: ' . ort($s));
check(str_contains(aufruf($dir, '/dokumente/emails?o=erledigt', 'anna'), 'Rechnung 2026-1187'), 'unter „Erledigt“');
check(code(aufruf($dir, '/dokumente/emails/anhang/' . $mailId . '/1.pdf', 'anna')) === 404, 'kein Anhang = 404');
$s = aktion($dir, 'anna', ['aktion' => 'mail-einst', 'sortieren' => 'auto']);
check(str_contains(ort($s), 'Recht'), 'Einstellungen der E-Mails nur für Admins: ' . ort($s));
$s = aktion($dir, 'admin', ['aktion' => 'mail-einst', 'sortieren' => 'auto', 'zurueck' => '/dokumente/einstellungen']);
check(ort($s) === '/dokumente/einstellungen?ok=gespeichert#emails' && str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin'), 'id="emails"'), 'Einstellungen gespeichert: ' . ort($s));
// Liegt die E-Mail bei den Anliegen im Telefon, wird sie nur dort beantwortet; ohne Telefon bleibt die Antwort hier.
aktion($dir, 'anna', ['aktion' => 'mail-verschieben', 'id' => (string)$mailId, 'ziel' => $om[1]]);
$mdb = new PDO('sqlite:' . "$dir/daten/dokumente.db");
$mj = json_decode((string)$mdb->query("SELECT mail FROM dokumente WHERE id = $mailId")->fetchColumn(), true);
$mdb->prepare('UPDATE dokumente SET mail = ? WHERE id = ?')->execute([json_encode(['telefon' => 'offen'] + $mj), $mailId]);
$uri = '/dokumente/emails?o=' . $om[1] . '&id=' . $mailId;
$s = aufruf($dir, $uri, 'anna', null, $mitTelefon);
check(str_contains($s, 'href="/telefon/?id=20261220_080500_mail-0a1b2c3d4e5f"') && str_contains($s, 'Im Telefon beantworten</a>') && !str_contains($s, 'value="mail-antwort"') && str_contains($s, "bei\u{a0}den\u{a0}Anliegen"), 'im Telefon beantworten');
check(str_contains(ort(aufruf($dir, '/dokumente/aktion', 'anna', ['aktion' => 'mail-antwort', 'id' => (string)$mailId, 'text' => 'Guten Tag', 'csrf' => CSRF, 'zurueck' => '/dokumente/emails'], $mitTelefon)), 'Anliegen+im+Telefon'), 'Antwort von hier gesperrt');
// Zugang zum Telefon, aber nicht zu den Anliegen: Hinweis statt Link, Antwort weiter gesperrt
file_put_contents("$dir/austausch/anliegen-personen.json", json_encode(['personen' => ['erika']]));
$s = aufruf($dir, $uri, 'anna', null, $mitTelefon);
check(!str_contains($s, 'Im Telefon beantworten') && !str_contains($s, 'value="mail-antwort"') && str_contains($s, 'ist ein Anliegen im Telefon und wird dort beantwortet'), 'ohne Recht auf die Anliegen: Hinweis');
unlink("$dir/austausch/anliegen-personen.json");
check(str_contains($s, 'data-dk-mailwahl') && str_contains($s, 'data-dk-mailstapel hidden'), 'mehrere E-Mails wählen ohne Strg');
$s = aufruf($dir, $uri, 'anna');
check(str_contains($s, 'value="mail-antwort"') && !str_contains($s, 'Im Telefon beantworten') && str_contains($s, 'So kommt die E-Mail als PDF in die Akte') && !str_contains($s, 'data-dk-lesekopf') && str_contains($s, 'required><option value="">– Ordner wählen –'), 'ohne Telefon bleibt die Antwort hier, Seitenbild zugeklappt');
// Antwort zurücknehmen: Der Knopf steht oben, auch wenn die Liste schon weiter ist
$mz = '/dokumente/emails?o=' . $om[1];
$o = ort(aktion($dir, 'anna', ['aktion' => 'mail-antwort', 'id' => (string)$mailId, 'text' => 'Danke, wir überweisen.', 'erledigt' => '1', 'zurueck' => $mz . '&id=' . $mailId]));
check($o === $mz . '&rueck=' . $mailId . '&ok=mail-beantwortet', 'beantwortet: ' . $o);
$s = aufruf($dir, $o, 'anna');
check(str_contains($s, 'data-rueck="') && preg_match('/name="kennung" value="([0-9a-f-]+)"/', $s, $kn) === 1 && !str_contains($s, 'mail-beantwortet'), 'Leiste „Rückgängig“ bei den E-Mails');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'mail-antwort-zurueck', 'id' => (string)$mailId, 'kennung' => $kn[1]])), 'Recht') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'mail-antwort-zurueck', 'id' => (string)$mailId, 'kennung' => 'x'])), 'Zu+sp'), 'nur mit Recht und passender Kennung');
$o = ort(aktion($dir, 'anna', ['aktion' => 'mail-antwort-zurueck', 'id' => (string)$mailId, 'kennung' => $kn[1]]));
$s = aufruf($dir, $o, 'anna');
check(str_contains($o, $mz . '&id=' . $mailId . '&ok=mail-antwort-zurueck') && str_contains($s, 'Danke, wir überweisen.</textarea>') && !str_contains($s, 'data-rueck') && !str_contains($s, 'Antwort der Praxis</strong>'), 'zurückgenommen, Text steht wieder im Feld: ' . $o);
// Ausgeschaltet (0 Sekunden): wie früher, ohne Leiste
$vbR = (string)file_get_contents("$dir/verbindungen/dokumente.json");
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['texte' => ['rueck' => 0]] + json_decode($vbR, true)));
$o = ort(aktion($dir, 'anna', ['aktion' => 'mail-antwort', 'id' => (string)$mailId, 'text' => 'Danke.', 'zurueck' => $mz . '&id=' . $mailId]));
check($o === $mz . '&id=' . $mailId . '&ok=mail-beantwortet' && !str_contains(aufruf($dir, $o, 'anna'), 'data-rueck'), 'ausgeschaltet: kein Knopf: ' . $o);
file_put_contents("$dir/verbindungen/dokumente.json", $vbR);
// Titel am Dokument, Rechte an Seiten und PDFs, unlesbare Scans, Patient des Tabs
$tk = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$titel = fn(string $wer, array $d, array $kopf = []) => aufruf($dir, '/dokumente/titel', $wer, null, $kopf + $tk, (string)json_encode($d));
$s = $titel('anna', ['id' => $fid, 'titel' => 'Impfausweis <b>Kopie']);
check(code($s) === 200 && str_contains($s, 'Impfausweis <b>Kopie') && str_contains($s, '"stand"'), 'Titel gespeichert: ' . $s);
$s = aufruf($dir, '/dokumente/?id=' . $fid, 'anna');
check(str_contains($s, 'class="dk-titel" title="Titel ändern (anklicken)">Impfausweis &lt;b&gt;Kopie</button>') && str_contains($s, 'data-dk-zeilentitel>Impfausweis &lt;b&gt;Kopie<'), 'Titel groß am Dokument und in der Liste');
check(code($titel('erika', ['id' => $fid, 'titel' => 'x'])) === 403 && code($titel('anna', ['id' => $fid, 'titel' => 'x'], ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'])) === 403 && code($titel('anna', ['id' => 9999, 'titel' => 'x'])) === 422
    && code($titel('anna', ['id' => $mailId, 'titel' => 'x'])) === 422 && code($titel('anna', ['titel' => ['x']])) === 422 && code(aufruf($dir, '/dokumente/titel', 'anna')) === 405, 'Titel: Recht, Marke, Prüfung');
check(code(aufruf($dir, '/dokumente/seite/' . $fid . '/1.png', 'fred')) === 403 && code(aufruf($dir, '/dokumente/datei/' . $fid, 'fred')) === 403 && code(aufruf($dir, '/dokumente/ausgang', 'fred')) === 200
    && code(aufruf($dir, '/dokumente/datei/' . $fid, 'erika')) === 200, 'wer nur faxt, sieht keine Dokumente des Posteingangs');
check(str_contains(ort(aktion($dir, 'fred', ['aktion' => 'fax-entwurf', 'id' => (string)$fid])), 'fehler='), 'nur Faxrecht: kein Kopieren in den Ausgang');
@mkdir("$dir/daten/scan-fehler", 0700); file_put_contents("$dir/daten/scan-fehler/20261220-080000-kaputt.pdf", 'kein PDF');
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'id="scan-fehler"') && str_contains($s, '1 Scan nicht lesbar') && str_contains($s, 'kaputt.pdf</strong>') && str_contains($s, 'data-loeschen="Endgültig löschen?"'), 'Hinweis auf unlesbare Scans');
check(str_starts_with(aufruf($dir, '/dokumente/scan-fehler/20261220-080000-kaputt.pdf', 'anna'), 'kein PDF') && code(aufruf($dir, '/dokumente/scan-fehler/20261220-080000-kaputt.pdf', 'erika')) === 403 && code(aufruf($dir, '/dokumente/scan-fehler/..%2Fdokumente.db', 'anna')) === 404, 'unlesbare Datei herunterladen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'scan-fehler-weg', 'datei' => '20261220-080000-kaputt.pdf'])), 'ok=scan-weg') && !str_contains(aufruf($dir, '/dokumente/', 'anna'), 'id="scan-fehler"'), 'unlesbare Datei gelöscht');
aktion($dir, 'anna', ['aktion' => 'patient', 'id' => (string)$fid, 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'quelle' => 'telefonbuch']);
check(str_contains(aufruf($dir, '/dokumente/?id=' . $fid, 'anna'), 'data-dk-patient="{&quot;nachname&quot;:&quot;Mustermann') && !str_contains(aufruf($dir, '/dokumente/?id=' . $wid, 'anna'), 'data-dk-patient') && !str_contains(aufruf($dir, '/dokumente/', 'anna'), 'data-dk-patient'), 'Patient des Tabs nur beim geöffneten Dokument mit sicherem Patienten');
foreach (['verarbeiten'] as $h) dienst($dir, $h);
foreach (['health', 'busy', 'update'] as $h) dienst($dir, $h);
$u = json_decode((string)shell_exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' PRAXISHERZ_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php') . ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true);
check(is_array($u['items'] ?? null) && count($u['items']) >= 3, 'Einrichtungs-Überblick');
// --- Faxen direkt am Dokument (21.12.2026): Antworten, Senden, Textbausteine, Aufgaben beim Vidieren, Rückfrage beim Papierkorb ---
putenv("PRAXISHERZ_DATEN=$dir/daten");
$db = new PDO("sqlite:$dir/daten/dokumente.db");
$db->exec('PRAGMA busy_timeout = 5000');
$anlegen = static function (string $quelle, string $herkunft, string $merkmal, string $spalten = '') use ($dir, $db): int {
    @mkdir("$dir/daten/scan", 0700, true);
    file_put_contents("$dir/daten/scan/$merkmal.pdf", dk_text_pdf([['Seniorenheim Am Beispielpark', "Anfrage $merkmal", 'Bitte um Rückmeldung zur Medikation.']]));
    touch("$dir/daten/scan/$merkmal.pdf", time() - 60);
    dienst($dir, 'verarbeiten');
    $id = (int)$db->query('SELECT MAX(id) FROM dokumente')->fetchColumn();
    $db->exec("UPDATE dokumente SET quelle = '$quelle', herkunft = '$herkunft', status = 'offen', absender = 'Seniorenheim Am Beispielpark' $spalten WHERE id = $id");
    return $id;
};
$jsonAus = static fn(string $aus): array => (array)json_decode((string)strstr($aus, "\n#CODE", true), true);
$fx = $anlegen('fax', '0305550177', 'eins');
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, "href=\"/dokumente/?id=$fx&amp;antwort=1\"") && str_contains($s, 'value="dok-senden"') && preg_match('/name="schluessel" value="[0-9a-f]{32}"/', $s) === 1 && str_contains($s, '0305550177</b>'), 'Knöpfe „Antworten“ und „Senden“ mit dem Absender');
$s = aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna');
check(code($s) === 200 && str_contains($s, 'data-dk-af-form') && str_contains($s, 'Medikation wie bisher') && str_contains($s, 'Eigene Seite davor') && str_contains($s, 'Anna Muster') && !str_contains($s, 'data-dk-lesekopf') && !preg_match('/style="|onclick=|<style/i', $s), 'Antwortmodus ohne Inline-Stile');
preg_match('#<script type="application/json" id="dk-antwort-daten">(.*?)</script>#s', $s, $m);
$ad = json_decode($m[1] ?? '', true);
check(($ad['seiten']['1']['feld']['h'] ?? 0) > 0.3 && preg_match('/^[0-9a-f]{32}$/D', (string)$ad['schluessel']) === 1 && $ad['alt'] === null, 'Daten für das Textfeld');
check(!str_contains(aufruf($dir, "/dokumente/vidieren?id=$fx&antwort=1", 'erika'), 'data-dk-af-form'), 'ohne Recht „fax“ kein Antworten');
$kj = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$ein = ['id' => $fx, 'schluessel' => $ad['schluessel'], 'text' => 'Wir kommen am … zum Hausbesuch.', 'name' => 'Seniorenheim Am Beispielpark', 'nummer' => '030 5550177', 'akte' => '', 'erledigt' => true] + ['seite' => 1] + $ad['seiten']['1']['feld'];
$sende = static fn(array $e, string $wer = 'anna', array $k = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): string => aufruf($dir, '/dokumente/antwort/senden', $wer, null, $k, (string)json_encode($e));
check(code($sende($ein, 'anna', ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'])) === 403 && code($sende($ein, 'erika')) === 403 && code($sende($ein, 'fred')) === 403 && code(aufruf($dir, '/dokumente/antwort/senden', 'anna')) === 405, 'Antworten nur mit Marke und Recht');
$s = $sende($ein);
check(code($s) === 422 && str_contains((string)($jsonAus($s)['error'] ?? ''), '…'), 'Lücke: der Server lehnt ab');
$vorher = count(glob("$dir/austausch/queue/*") ?: []);
$ein['text'] = 'Grüße, bitte wie bisher.';
check($jsonAus($s = $sende($ein)) === ['ok' => true] && $jsonAus($sende($ein)) === ['ok' => true] && count(glob("$dir/austausch/queue/*") ?: []) === $vorher + 1, 'gesendet, der zweite Klick sendet nicht: ' . $s);
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, "Fax\u{a0}unterwegs") && str_contains($s, 'dk-faxweg') && str_contains($s, 'Danach wird das Dokument erledigt.') && !str_contains($s, 'data-dk-antworten'), 'Liste: „Fax unterwegs“');
$db->exec("UPDATE faxe SET status = 'fehler', grund = 'BUSY' WHERE dokument = $fx");
$db->exec("UPDATE dokumente SET fax_stand = 'fehler' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'Antwort nicht angekommen') && str_contains($s, 'besetzt') && str_contains($s, 'Fax nicht angekommen</span>') && str_contains($s, 'Antwort ändern') && str_contains(aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna'), 'Grüße, bitte wie bisher.'), 'gescheitert: rot, Text bleibt');
$fid = (int)$db->query("SELECT id FROM faxe WHERE dokument = $fx")->fetchColumn();
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'dok-fax-erneut', 'id' => '1', 'fax' => (string)$fid])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'dok-fax-weg', 'id' => (string)$fx, 'fax' => (string)$fid])), 'ok=dok-fax-weg'), 'nur Faxe dieses Dokuments; verwerfen');
check((string)$db->query("SELECT fax_stand FROM dokumente WHERE id = $fx")->fetchColumn() === '', 'verworfen: Marke weg');
// Dringend und noch nicht gesehen: Die Anmeldung bekommt „Danach erledigt“ nicht angeboten, der Grund steht da
$db->exec("UPDATE dokumente SET dringend = 1, zusammenfassung = 'Das Heim fragt nach der Medikation.' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna');
check(!str_contains($s, 'name="erledigt"') && str_contains($s, 'bleibt danach offen: es ist dringend und noch nicht ärztlich gesehen') && !str_contains($s, 'Zurückfaxen und erledigt') && str_contains($s, 'class="dk-af-zus">Das Heim fragt'), 'dringend: nicht nebenbei erledigt');
$db->exec("UPDATE dokumente SET dringend = 0 WHERE id = $fx");
// Angekommene Antwort, die noch in die Akte gehört: Kasten mit beiden Wegen, Löschen im Ausgang geht nicht
$db->exec("INSERT INTO faxe (status, datei, titel, erstellt, geaendert, quelle, name, nummer, fertig, dokument, antwort, akte, akte_stand, akte_fehler) VALUES ('gesendet', 'x.pdf', 'Antwort', 1, 1, 'dokument', 'Heim', '49305550177', 1, $fx, '{\"text\":\"Ja\"}', 'text', 'hand', 'Nicht erreichbar')");
$hf = (int)$db->query('SELECT MAX(id) FROM faxe')->fetchColumn();
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'Antwort in die Akte</button>') && str_contains($s, 'Nicht in die Akte</button>') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-loeschen', 'id' => (string)$hf])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'dok-fax-weg', 'id' => (string)$fx, 'fax' => (string)$hf])), 'fehler='), 'noch nicht in der Akte: nicht löschbar');
check(str_contains(aufruf($dir, "/dokumente/ausgang?bereich=gesendet&id=$hf", 'anna'), 'noch nicht in der Akte') && str_contains(ort(aktion($dir, 'fred', ['aktion' => 'antwort-ohne', 'id' => (string)$fx, 'fax' => (string)$hf])), 'fehler=')
    && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'antwort-ohne', 'id' => (string)$fx, 'fax' => (string)$hf])), 'ok=antwort-ohne') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'fax-loeschen', 'id' => (string)$hf])), 'ok=fax-weg'), 'von Hand entschieden, danach löschbar');
check(str_contains(aufruf($dir, "/dokumente/?id=$fx&ok=dok-gesendet", 'anna'), '<div class="notice" role="status">Das Fax ist unterwegs'), 'Meldung bleibt oben');
// Senden am Dokument
$sk = bin2hex(random_bytes(16));
$felder = ['aktion' => 'dok-senden', 'id' => (string)$fx, 'schluessel' => $sk, 'name' => 'Labor Beispiel', 'nummer' => '030 9876543'];
check(str_contains(ort(aktion($dir, 'erika', $felder)), 'fehler=') && str_contains(ort(aktion($dir, 'fred', $felder)), 'fehler=') && str_contains(ort(aktion($dir, 'anna', $felder)), 'ok=dok-gesendet') && str_contains(ort(aktion($dir, 'anna', $felder)), 'ok=dok-gesendet'), 'Senden am Dokument');
check((int)$db->query("SELECT COUNT(*) FROM faxe WHERE dokument = $fx")->fetchColumn() === 1, 'nur ein Fax');
$s = aufruf($dir, '/dokumente/kontakte', 'anna');
check(is_array($jsonAus($s)['kontakte'] ?? null) && code(aufruf($dir, '/dokumente/kontakte', 'erika')) === 403, 'Telefonbuch zum Faxen nur mit Recht');
// Textbausteine stehen in der Basis: hier nur der Weg dorthin, und nur mit Recht
$menue = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => [], 'basis' => ['texte']]))];
check(str_contains(aufruf($dir, '/dokumente/einstellungen', 'admin', null, $menue), 'href="/verwaltung/texte?weg=fax"') && str_contains(aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna', null, $menue), 'href="/verwaltung/texte?weg=fax"')
    && !str_contains(aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna'), '/verwaltung/texte'), 'Textbausteine: Weg nach Praxis → Texte und Signatur');
// Vidieren mit Aufgabe, Mehrere erledigen nennt, was liegen bleibt
$db->exec("INSERT OR REPLACE INTO werte (schluessel, wert) VALUES ('dringend_arzt', '1')");
$vk = $anlegen('scan', '', 'zwei', ", dringend = 1, kern = '{\"zu_tun\":[\"Labor kontrollieren\"]}'");
foreach (["/dokumente/vidieren?id=$vk", '/dokumente/vidieren?ansicht=uebersicht'] as $u) check(str_contains(aufruf($dir, $u, 'erika'), 'name="tun[]" value="0"'), "Aufgabe beim Vidieren: $u");
$s = aufruf($dir, "/dokumente/?id=$vk", 'admin');
check(!str_contains($s, 'id="dk-gesehen"') || preg_match('#dk-mehr">.*data-dk-erledigt#s', $s) === 1, 'wer vidiert: „Erledigt“ unter „Mehr“');
check(substr_count(aufruf($dir, "/dokumente/vidieren?id=$vk", 'erika'), 'name="tun[]"') === 3, 'oben, unter dem Brief und im Lesemodus');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => (string)$vk, 'notiz' => 'Patient anrufen', 'tun' => ['0'], 'vermerk_aufgabe' => '1'])), 'rg=') && (int)$db->query("SELECT COUNT(*) FROM aufgaben WHERE dokument = $vk")->fetchColumn() === 2, 'mit „vidieren“ allein lassen sich Aufgaben geben');
check(str_contains(aufruf($dir, "/dokumente/?id=$vk", 'anna'), 'data-frage="Aufgabe noch offen. Trotzdem?"'), '„Erledigt“ fragt nach');
$o = ort(aktion($dir, 'anna', ['aktion' => 'stapel', 'was' => 'erledigen', 'ids' => [(string)$vk]]));
check(str_contains($o, "uebrig=$vk") && !str_contains($o, 'rg=') && str_contains(aufruf($dir, $o, 'anna'), 'Nicht erledigt, weil noch eine Aufgabe offen ist'), 'Mehrere erledigen: offene Aufgabe wird genannt: ' . $o);
// Dringende, ungesehene E-Mail in den Papierkorb: Rückfrage
$ml = $anlegen('mail', '', 'drei', ', dringend = 1, vidiert_zeit = 0, mail_ordner = (SELECT id FROM mail_ordner ORDER BY id LIMIT 1)');
$weg = static fn(array $mehr = []): string => aufruf($dir, '/dokumente/emails/verschieben', 'anna', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], (string)json_encode(['ids' => [$ml], 'ziel' => 'papierkorb'] + $mehr));
check(code($s = $weg()) === 409 && str_contains((string)($jsonAus($s)['frage'] ?? ''), 'nicht ärztlich gesehen') && $db->query("SELECT status FROM dokumente WHERE id = $ml")->fetchColumn() === 'offen', 'dringende E-Mail: erst fragen');
check(code($weg(['trotzdem' => true])) === 200 && $db->query("SELECT status FROM dokumente WHERE id = $ml")->fetchColumn() === 'papierkorb', 'bestätigt: im Papierkorb');
// Unklare Ablage: eine Zeile in der Dokumentkarte, „Steht schon in der Akte“ ein Klick; ohne Recht am Posteingang nur der Hinweis
$uk = $anlegen('scan', '', 'vier', ", fehler = 'Ob es ankam, ist unklar.', akte_unklar = 'dok_ok|" . (time() - 5000) . "|1'");
$s = aufruf($dir, "/dokumente/?id=$uk", 'anna');
check(str_contains($s, 'class="dk-hin dk-unklar" role="alert"') && str_contains($s, 'Steht der Eintrag in T2med?') && str_contains($s, '>Nein, erneut schreiben<') && !str_contains($s, 'Steht schon in der Akte') && str_contains($s, 'Ob es ankam, ist unklar.') && str_contains($s, 'value="akte-steht"') && str_contains($s, 'data-frage="In T2med nachgesehen?"'), 'unklare Ablage');
check(substr_count($s, 'Ob es ankam, ist unklar.') === 1, 'Grund steht nur einmal');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'akte-steht', 'id' => (string)$uk])), 'ok=') && !str_contains(aufruf($dir, "/dokumente/?id=$uk", 'anna'), 'dk-unklar'), 'nachgesehen: Hinweis weg');
// „Kollegin fehlt“: Zeile in der Liste, übernehmen, rückgängig, Morgenübersicht
mkdir("$dir/personal", 0700);
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d'), 'tage' => [date('Y-m-d') => ['carla']]]));
$fk = $anlegen('scan', '', 'fuenf', ", status = 'arzt', arzt = 'carla', arzt_name = 'Dr. Carla Muster'");
$db->exec("INSERT INTO aufgaben (dokument, text, fuer, fuer_name, faellig, erstellt, von) VALUES ($fk, 'Nachfragen', 'carla', 'Dr. Carla Muster', '', 1, 'Anna Muster')");
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'id="uebernehmen-carla"') && str_contains($s, '<strong>Dr. Carla Muster</strong> fehlt heute: 1 Aufgabe') && str_contains($s, '1 Vorlage bei den anderen Ärzten') && str_contains($s, 'Ich übernehme'), 'Posteingang: Zeile der Fehlenden');
check(!preg_match('/krank|urlaub/i', strip_tags((string)strstr((string)strstr($s, 'id="uebernehmen-carla"'), '</div>', true))), 'nie mit Grund');
check(!str_contains($s, 'data-dk-chips') || strpos($s, 'data-dk-chips') < strpos($s, 'id="uebernehmen-carla"'), 'Filterblasen stehen vor der Zeile „… fehlt heute“');
preg_match('/class="vg-zeile[^>]*data-id="(\d+)"/', $s, $zm) || preg_match('/data-id="(\d+)"/', $s, $zm);
check(isset($zm[1]) && str_contains(aufruf($dir, '/dokumente/?id=' . $zm[1], 'anna'), 'href="/dokumente/?id=' . $zm[1] . '" data-dk-aktualisieren'), 'Aktualisieren behält das gewählte Dokument');
$au = aufruf($dir, '/dokumente/?auto=1&id=' . $zm[1], 'anna');
check(str_contains($au, 'href="/dokumente/" data-dk-aktualisieren') && str_contains($au, 'dk-nur') && !str_contains($au, 'data-dk-patient') && preg_match('/class="vg-zeile[^"]* aktiv" href="[^"]*id=' . $zm[1] . '"/', $au) === 1, 'Aktualisieren ohne Wahl: Dokument bleibt stehen, gilt aber nicht als geöffnet (Patient des Tabs bleibt)');
check(str_contains(aufruf($dir, '/dokumente/?auto=1&id=999999', 'anna'), 'aria-current="true"'), 'nicht mehr in der Liste: wieder das erste');
check(str_contains(aufruf($dir, '/dokumente/vidieren', 'erika'), 'fehlt heute: 1 Aufgabe und 1 Vorlage'), 'Ärztin ohne Posteingang: Zeile unter „Zu vidieren“');
$h = $jsonAus(aufruf($dir, '/dokumente/hinweise?team=1', 'anna'));
check(($h['uebernehmen'] ?? null) === [['login' => 'carla', 'text' => '1 Dokument-Aufgabe', 'zahl' => 1, 'link' => '/dokumente/#uebernehmen-carla']] && !isset($jsonAus(aufruf($dir, '/dokumente/hinweise', 'anna'))['uebernehmen'])
    && !isset($jsonAus(aufruf($dir, '/dokumente/hinweise?team=1', 'fred'))['uebernehmen']), 'Morgenübersicht: ' . json_encode($h['uebernehmen'] ?? null));
check(str_contains(ort(aktion($dir, 'fred', ['aktion' => 'uebernehmen', 'von' => 'carla'])), 'fehler='), 'wer nur faxt, übernimmt nichts');
check(ort(aktion($dir, 'anna', ['aktion' => 'uebernehmen', 'von' => 'carla'])) === '/dokumente/', 'übernommen');
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'Von <strong>Dr. Carla Muster</strong> übernommen: 1 Aufgabe') && preg_match('/value="uebernehmen-zurueck"><input type="hidden" name="id" value="(\d+)"/', $s, $um) === 1 && !str_contains($s, 'Ich übernehme'), 'Bestätigung mit Rückgängig');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'uebernehmen-zurueck', 'id' => $um[1] ?? '0'])), 'fehler=') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'uebernehmen-zurueck', 'id' => $um[1] ?? '0'])), 'ok=uebernahme-zurueck'), 'rückgängig nur für einen selbst');
check(str_contains(aufruf($dir, '/dokumente/', 'anna'), 'Ich übernehme'), 'danach wieder zu übernehmen');
aktion($dir, 'anna', ['aktion' => 'uebernehmen', 'von' => 'carla']);
$db->exec("UPDATE aufgaben SET erledigt = 1 WHERE text = 'Nachfragen'");
$um = $db->query('SELECT MAX(id) FROM uebernahmen')->fetchColumn();
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'uebernehmen-zurueck', 'id' => (string)$um]))), 'nichts mehr offen'), 'alles schon erledigt: kein „Rückgängig gemacht“');
// Patient passt nicht zum Text: große Knöpfe in der Karte; einmal bestätigt fragt nichts mehr, auch nicht beim Antworten
$db->exec("UPDATE dokumente SET text = 'Bericht über eine ganz andere Person ohne passende Angaben, lang genug zum Prüfen.', p_nachname = 'Mustermann', p_vorname = 'Max', p_geb = '1970-04-01', p_nummer = '4711', p_pid = 'gdt', p_stand = 'gefunden', p_bestaetigt = '', dok_ok = 0, abgelegt = 0, status = 'offen', quelle = 'fax' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(preg_match('/name="gesehen" value="([^"]+)"/', $s, $mg) === 1 && str_contains($s, 'class="pk-anhang dk-pruefen"') && str_contains($s, 'value="patient-stimmt"') && preg_match('/<button type="button" class="pk-knopf secondary"[^>]* data-dk-pkauf[^>]*>.*?Anderer Patient/s', $s) === 1
    && !str_contains($s, 'name="trotzdem"'), 'Karte mit „Patient stimmt“ und „Anderer Patient“');
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'patient-stimmt', 'id' => (string)$fx, 'gesehen' => 'x']))), 'inzwischen geändert'), 'veraltete Anzeige gilt nicht');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'patient-stimmt', 'id' => (string)$fx, 'gesehen' => html_entity_decode($mg[1])])), 'ok=patient-stimmt'), 'bestätigt');
foreach (["/dokumente/?id=$fx", "/dokumente/?id=$fx&antwort=1"] as $u) {
    $s = aufruf($dir, $u, 'anna');
    check(!str_contains($s, 'Bitte prüfen</strong>') && !str_contains($s, 'value="patient-stimmt"') && !str_contains($s, 'name="trotzdem"') && str_contains($s, 'aria-label="Anderer Patient"'), "nach der Bestätigung keine Frage mehr: $u");
}
// Kaum lesbarer Text: derselbe Hinweis mit demselben Knopf, ohne Bestätigung geht nichts in die Akte
$db->exec("UPDATE dokumente SET text = '', p_bestaetigt = '' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'Der Text war kaum lesbar. Bitte prüfen Sie, ob das Dokument zu diesem Patienten gehört.') && substr_count($s, 'value="patient-stimmt"') === 1 && !str_contains($s, 'name="trotzdem"'), 'kaum lesbar: Hinweis und ein Knopf');
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'ablegen', 'id' => (string)$fx]))), 'fehler=') && (int)$db->query("SELECT dok_ok FROM dokumente WHERE id = $fx")->fetchColumn() === 0, 'ohne Bestätigung nicht in die Akte');
aktion($dir, 'anna', ['aktion' => 'patient-stimmt', 'id' => (string)$fx, 'gesehen' => html_entity_decode($mg[1])]);
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(!str_contains($s, 'dk-pruefen') && !str_contains($s, 'value="patient-stimmt"'), 'danach nie wieder gefragt');
// Der Hinweis steht nur dort, wo noch etwas in die Akte gehen kann; die Warnung bei wirklich anderem Text bleibt
$db->exec("UPDATE dokumente SET p_bestaetigt = '', status = 'erledigt' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(!str_contains($s, 'dk-pruefen') && !str_contains($s, 'value="patient-stimmt"'), 'erledigt: keine Frage');
$db->exec("UPDATE dokumente SET status = 'offen' WHERE id = $fx");
$vbOhne = (string)file_get_contents("$dir/verbindungen/dokumente.json");
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(array_diff_key(json_decode($vbOhne, true), ['t2med_geraet' => 1, 't2med_zugang' => 1])));
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(!str_contains($s, 'dk-pruefen') && !str_contains($s, 'value="patient-stimmt"'), 'ohne Weg nach T2med: keine Frage');
$db->exec("UPDATE dokumente SET text = 'Bericht über eine ganz andere Person ohne passende Angaben, lang genug zum Prüfen.' WHERE id = $fx");
check(str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'weder der Nachname noch das Geburtsdatum'), 'unpassender Text: Warnung wie bisher');
file_put_contents("$dir/verbindungen/dokumente.json", $vbOhne);
// Patient von Hand gewählt: Der Hinweis steht an der Suche, die Wahl ist die eine Bestätigung (hier per GDT, ohne Suche in T2med)
mkdir("$dir/gdt-wahl", 0700);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['t2med_zugang' => ['gdt' => true, 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/gdt-wahl"]] + json_decode($vbOhne, true)));
$waehlen = ['aktion' => 'patient', 'id' => (string)$fx, 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'quelle' => 'telefonbuch'];
$leeren = static fn(string $text) => $db->prepare("UPDATE dokumente SET text = ?, p_nachname = '', p_vorname = '', p_geb = '', p_nummer = '', p_pid = '', p_stand = '', p_bestaetigt = '', kern = '' WHERE id = ?")->execute([$text, $fx]);
$leeren('');
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'Bitte vergleichen Sie Ihre Auswahl mit dem Dokument.') && str_contains($s, 'name="kaum" value="1"'), 'Hinweis schon an der Patientensuche');
check(str_contains(ort(aktion($dir, 'anna', $waehlen + ['kaum' => '1'])), 'ok=gefunden'), 'gewählt und gefunden');
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(!str_contains($s, 'dk-pruefen') && !str_contains($s, 'value="patient-stimmt"') && $db->query("SELECT p_bestaetigt FROM dokumente WHERE id = $fx")->fetchColumn() !== '', 'Wahl von Hand ist die eine Bestätigung');
$leeren('Bericht über eine ganz andere Person ohne passende Angaben, lang genug zum Prüfen.');
check(!str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'name="kaum"'), 'lesbarer Text: kein Hinweis an der Suche');
aktion($dir, 'anna', $waehlen + ['kaum' => '1']);
check(str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'value="patient-stimmt"'), 'lesbar, aber anderer Patient: Wahl allein genügt nicht');
// Kurze E-Mail: kein Kasten oben, erst „In die Akte“ fragt einmal
$db->exec("UPDATE dokumente SET text = 'Danke!', quelle = 'mail', p_bestaetigt = '' WHERE id = $fx");
$kurz = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(!str_contains($kurz, 'dk-pruefen') && !str_contains($kurz, 'value="patient-stimmt"') && str_contains($kurz, 'name="trotzdem" value="1" data-frage="E-Mail gehört zum Patienten?"'), 'kurze E-Mail: Rückfrage erst am Knopf');
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'ablegen', 'id' => (string)$fx]))), 'enthält kaum Text') && (int)$db->query("SELECT dok_ok FROM dokumente WHERE id = $fx")->fetchColumn() === 0, 'ohne Bestätigung lehnt der Server ab');
$db->exec("UPDATE dokumente SET text = '', quelle = 'fax' WHERE id = $fx");
file_put_contents("$dir/verbindungen/dokumente.json", $vbOhne);
$db->exec("UPDATE dokumente SET p_stand = 'mehrdeutig', p_pid = '', p_bestaetigt = '', p_treffer = '[{\"id\":\"p-1\",\"nummer\":\"4711\",\"nachname\":\"Mustermann\",\"vorname\":\"Max\",\"geburtsdatum\":\"1970-04-01\"}]' WHERE id = $fx");
check(preg_match('/Mehrere Treffer in T2med<\/h3><p class="dk-grund">.*?kaum lesbar/s', aufruf($dir, "/dokumente/?id=$fx", 'anna')) === 1, 'bei mehreren Treffern steht der Hinweis an der Auswahl (sie ist die Bestätigung)');
$db->exec("UPDATE dokumente SET p_stand = 'gefunden', p_pid = 'gdt', p_treffer = '' WHERE id = $fx");
// --- Per GDT: erst „erledigt“, wenn der PC die Datei geschrieben hat; sonst steht es mit Grund wieder oben ---
$vbAlt = (string)file_get_contents("$dir/verbindungen/dokumente.json");
mkdir("$dir/gdt", 0700);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(json_decode($vbAlt, true) + ['t2med_zugang' => ['gdt' => true, 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/gdt"]]));
$db->exec("UPDATE dokumente SET dok_ok = 0, eintrag_ok = 0, abgelegt = 0, akte_unklar = '', fehler = '', dringend = 0, vidiert_zeit = 0, status = 'offen' WHERE id = $fx");
$pcKopf = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => str_repeat('ab', 8), 'name' => 'Empfang', 'online' => true]))];
$legen = static fn(): string => ort(aufruf($dir, '/dokumente/aktion', 'anna', ['aktion' => 'ablegen', 'id' => (string)$fx, 'trotzdem' => '1', 'csrf' => CSRF, 'zurueck' => '/dokumente/'], $pcKopf));
$pc = static function (string $stand) use ($dir): void { foreach (glob("$dir/gdt/gdt-*.json") as $x) { unlink($x); file_put_contents("$dir/gdt/quittung-" . substr(basename($x), 4, 16) . '.json', json_encode(['format' => 1, 'stand' => $stand, 'text' => 'PDF nicht geschrieben', 'zeit' => time()])); } };
check(str_contains($o = $legen(), 'ok=unterwegs'), "geht an T2med: $o");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'data-dk-gruppe="gdt">Geht gerade an T2med') && str_contains($s, 'PC „Empfang“ geschrieben ist') && str_contains($s, 'data-dk-eilig') && str_contains($s, 'Geht an T2med</span>') && !str_contains($s, 'form="dk-akte-form"'), 'unterwegs: sichtbar, kein zweiter Knopf');
$vorher = json_decode((string)strtok(aufruf($dir, '/dokumente/stand', 'anna'), "\n"), true);
$pc('ok');
$j = json_decode((string)strtok(aufruf($dir, '/dokumente/stand', 'anna'), "\n"), true);
check(!isset($vorher['angekommen']) && $j['angekommen'] === $vorher['stand'] && $j['unterwegs'] === [] && $db->query("SELECT status FROM dokumente WHERE id = $fx")->fetchColumn() === 'erledigt', 'angekommen: erst jetzt erledigt, die Seite nimmt die Zeile still heraus');
$db->exec("UPDATE dokumente SET dok_ok = 0, eintrag_ok = 0, abgelegt = 0, status = 'offen' WHERE id = $fx");
$legen(); $pc('fehler');
check(!isset(json_decode((string)strtok(aufruf($dir, '/dokumente/stand', 'anna'), "\n"), true)['angekommen']), 'nicht angekommen: Seite lädt neu');
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'Nicht in T2med</span>') && str_contains($s, 'Das Dokument kam nicht in T2med an: Der PC „Empfang“ konnte') && str_contains($s, 'form="dk-akte-form"'), 'wieder offen mit Meldung und Knopf');
file_put_contents("$dir/verbindungen/dokumente.json", $vbAlt);
$db->exec("UPDATE dokumente SET fehler = '' WHERE id = $fx");
// --- Heim des Patienten: Faxnummer vorgewählt, nie von selbst gesendet; das Verzeichnis schreibt die Basis (hier nachgestellt) ---
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$vz = Praxisherz\Core\Verzeichnis::class;
if (!is_dir("$dir/patienten")) mkdir("$dir/patienten", 0700);
$basis = static function (callable $f) use ($vz, $dir): mixed { $vz::$ordner = "$dir/patienten"; $vz::$nurLesen = false; $vz::zuruecksetzen(); try { return $f($vz); } finally { $vz::zuruecksetzen(); } };
[$hA, $wb, $hB, $hC] = $basis(static function (string $v): array {
    $v::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $a = $v::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199'], 'fest');
    $wb = $v::bereichSpeichern($a, 0, ['name' => 'Wohnbereich 1', 'telefon' => '030 5550120', 'fax' => '030 5550129']);
    $b = $v::speichern(0, ['name' => 'Haus am See', 'symbol' => 'pflegeheim', 'fax' => '030 7770199'], 'fest');
    $c = $v::speichern(0, ['name' => 'Haus ohne Fax', 'symbol' => 'pflegeheim', 'telefon' => '030 8880100'], 'fest');
    foreach ([['9101', 'Rosa', 'Heimlich', $a, $wb], ['9102', 'Otto', 'Seemann', $b, 0], ['9103', 'Ida', 'Ohnefax', $c, 0], ['9104', 'Paul', 'Zuhause', 0, 0]] as [$nr, $vor, $nach, $h, $ber]) {
        $rid = $v::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '02.02.1935'], 'patient');
        if ($h) $v::heimSetzen($rid, $h, $ber, '214', 'Test');
    }
    return [$a, $wb, $b, $c];
});
$db = new PDO("sqlite:$dir/daten/dokumente.db", null, null, [PDO::ATTR_TIMEOUT => 5]);
$pat = static function (int $id, string $nr, string $vor, string $nach, string $stand = 'telefonbuch') use ($db): void {
    $db->prepare("UPDATE dokumente SET status = 'offen', quelle = 'scan', herkunft = '', text = '', kern = '', p_nummer = ?, p_vorname = ?, p_nachname = ?, p_geb = '1935-02-02', p_stand = ?, p_pid = '', p_bestaetigt = '' WHERE id = ?")->execute([$nr, $vor, $nach, $stand, $id]);
};
$anzahl = static fn(): int => (int)$db->query("SELECT COUNT(*) FROM faxe WHERE status != 'entwurf'")->fetchColumn();
$vorher = [$anzahl(), count(glob("$dir/austausch/queue/*") ?: [])];
$pat($fx, '9101', 'Rosa', 'Heimlich');
// Senden-Bereich am Dokument: kein Absender ⇒ Heim vorgewählt
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(str_contains($s, 'name="name" maxlength="80" autocomplete="off" value="Seniorenheim Beispiel · Wohnbereich 1"') && str_contains($s, 'value="0305550129"') && str_contains($s, 'data-dk-empf-heim="0305550129">(Heim des Patienten)')
    && preg_match('/value="dok-senden".*?name="fuer" value="([0-9a-f]{16})"/s', $s, $mg) === 1, 'Heim am Dokument vorgewählt');
// Absender des Faxes geht vor, das Heim steht als ein Klick daneben; Karte bietet das Heim des Absenders an
$db->exec("UPDATE dokumente SET quelle = 'fax', herkunft = '0307770199' WHERE id = $fx");
$s = aufruf($dir, "/dokumente/?id=$fx", 'anna');
check(preg_match('/value="dok-senden".*?name="nummer"[^>]*value="0307770199"/s', $s) === 1 && preg_match('/data-dk-empf-wahl data-name="Seniorenheim Beispiel · Wohnbereich 1" data-nr="0305550129">[^<]*\(Heim des Patienten\)/', $s) === 1, 'Absender bleibt vorgewählt, Heim daneben');
check(str_contains($s, 'data-pk-wohnt="{&quot;heim&quot;:' . $hB . ',&quot;bereich&quot;:0'), 'Karte: Heim des Absenders als Vorschlag');
$s = aufruf($dir, "/dokumente/?id=$fx&antwort=1", 'anna');
check(preg_match('/name="nummer"[^>]*value="0307770199"/', $s) === 1 && str_contains($s, '(Heim des Patienten)</button>'), 'Antwort geht weiter an den Absender');
// Patient nicht sicher, zu Hause, Heim ohne Faxnummer
$pat($fx, '9101', 'Rosa', 'Heimlich', 'mehrdeutig');
check(!str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'Heim des Patienten'), 'nicht sicher zugeordnet: keine Vorauswahl');
$pat($fx, '9101', 'Rosa', 'Andersname');
$db->exec("UPDATE dokumente SET p_geb = '1940-01-01' WHERE id = $fx");
check(!str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'Heim des Patienten'), 'Nummer gehört zu jemand anderem: keine Vorauswahl');
$pat($fx, '9104', 'Paul', 'Zuhause');
check(!str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'Heim des Patienten'), 'nicht im Heim');
$pat($fx, '9103', 'Ida', 'Ohnefax');
$darf = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => [], 'basis' => ['patienten']]))];
check(str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna', null, $darf), 'dort steht noch keine Faxnummer. <a class="ziel" href="/verwaltung/patienten?art=fest&amp;id=' . $hC . '">Faxnummer eintragen</a>')
    && !str_contains(aufruf($dir, "/dokumente/?id=$fx", 'anna'), 'Faxnummer eintragen</a>'), 'Heim ohne Faxnummer: Satz, Link nur mit Recht');
// Patient inzwischen geändert: das Fax ans alte Heim geht nicht hinaus
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'dok-senden', 'id' => (string)$fx, 'fuer' => $mg[1], 'name' => 'Seniorenheim Beispiel', 'nummer' => '030 5550129', 'schluessel' => str_repeat('a', 32)]))), 'inzwischen geändert'), 'dok-senden mit altem Patienten abgelehnt');
// Ausgang: Entwurf nimmt den Patienten mit, die Vorauswahl entsteht erst beim Anzeigen
$pat($fx, '9101', 'Rosa', 'Heimlich');
preg_match('/id=(\d+)&ok=fax-entwurf/', ort(aktion($dir, 'anna', ['aktion' => 'fax-entwurf', 'id' => (string)$fx])), $me);
$fe = (int)($me[1] ?? 0);
$zeile = static fn(): array => $db->query("SELECT name, nummer, weg, status, sofort, patient FROM faxe WHERE id = $fe")->fetch(PDO::FETCH_ASSOC);
$seite = static fn(): string => aufruf($dir, "/dokumente/ausgang?id=$fe", 'anna');
$s = $seite();
check($zeile()['nummer'] === '' && $zeile()['status'] === 'entwurf' && (int)$zeile()['sofort'] === 0 && str_contains($s, 'data-fx-empf data-fx-vor') && str_contains($s, 'value="Seniorenheim Beispiel · Wohnbereich 1"') && str_contains($s, 'value="0305550129"')
    && str_contains($s, 'Wohnbereich 1 (Heim des Patienten)</button>') && str_contains($s, 'Rosa Heimlich') && preg_match('/name="fuer" value="([0-9a-f]{16})"/', $s, $mf) === 1, 'Ausgang: vorgewählt, am Entwurf nichts gespeichert');
$waehle = static fn(string $nr, string $vor, string $nach, array $m = []): string => ort(aktion($dir, 'anna', $m + ['aktion' => 'pp-patient', 'id' => (string)$fe, 'nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => '02.02.1935', 'nummer' => $nr, 'quelle' => 'telefonbuch']));
$waehle('9102', 'Otto', 'Seemann');
$s = $seite();
check(str_contains($s, 'value="Haus am See"') && str_contains($s, 'value="0307770199"') && !str_contains($s, 'value="0305550129"'), 'anderer Patient, anderes Heim');
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'fax-senden', 'id' => (string)$fe, 'fuer' => $mf[1], 'empf' => [['name' => 'Seniorenheim Beispiel', 'nummer' => '030 5550129']]]))), 'inzwischen geändert'), 'Seite von vorhin sendet nicht mehr');
// Heim selbst geändert (Umzug, neue Faxnummer): auch dann noch einmal prüfen
preg_match('/name="fuer" value="([0-9a-f]{16})"/', $s, $mf);
$basis(static fn(string $v) => $v::speichern($hB, ['name' => 'Haus am See', 'symbol' => 'pflegeheim', 'fax' => '030 7770188'], 'fest'));
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'fax-senden', 'id' => (string)$fe, 'fuer' => $mf[1], 'empf' => [['name' => 'Haus am See', 'nummer' => '030 7770199']]]))), 'sein Heim wurde inzwischen geändert') && str_contains($seite(), 'value="0307770188"'), 'alte Faxnummer des Heims sendet nicht mehr');
$basis(static fn(string $v) => $v::speichern($hB, ['name' => 'Haus am See', 'symbol' => 'pflegeheim', 'fax' => '030 7770199'], 'fest'));
$waehle('9104', 'Paul', 'Zuhause');
check(!str_contains($seite(), 'data-fx-vor'), 'Patient ohne Heim: nichts vorgewählt');
$waehle('9101', 'Rosa', 'Heimlich', ['empf_name' => 'Labor Beispiel', 'empf_nummer' => '030 9876543']);
$s = $seite();
check($zeile()['nummer'] === '49309876543' && !str_contains($s, 'data-fx-vor') && preg_match('/data-fx-wahl data-name="Seniorenheim Beispiel · Wohnbereich 1"/', $s) === 1, 'von Hand gewählte Nummer bleibt, Heim ein Klick daneben');
$db->exec("UPDATE faxe SET name = 'Seniorenheim Beispiel', nummer = '49305550129' WHERE id = $fe");
$waehle('9102', 'Otto', 'Seemann');
check($zeile()['nummer'] === '' && str_contains($seite(), 'value="0307770199"'), 'gespeichertes Heim des vorigen Patienten geht nie mit');
check([$anzahl(), count(glob("$dir/austausch/queue/*") ?: [])] === $vorher, 'von selbst wird nie gesendet: ' . json_encode([$vorher, $anzahl()]));
// Versandwunsch und E-Mail bleiben unberührt
aktion($dir, 'anna', ['aktion' => 'pp-weg', 'id' => (string)$fe, 'weg' => 'mail']);
$s = $seite();
check($zeile()['weg'] === 'mail' && str_contains($s, 'value="pp-senden"') && !str_contains($s, 'Heim des Patienten') && str_contains($s, 'Otto Seemann'), 'E-Mail an den Patienten: kein Heim');

// ---- Absender und Verzeichnis der Praxis: Vorschläge beim Tippen, eine Zeile mit einem Knopf ----
$j = aufruf($dir, '/dokumente/absender', 'anna');
check(code($j) === 200 && str_contains($j, '{"name":"Praxis Dr. Muster","kurz":"Praxis Dr. Muster"}') && str_contains($j, 'Taxi Nur Telefon') && !str_contains($j, 'Seemann'), 'Vorschläge: alle Einrichtungen, nie Patienten: ' . substr($j, 0, 300));
check(code(aufruf($dir, '/dokumente/absender', 'erika')) === 403, 'Vorschläge nur mit dem Recht der Anmeldung');
$db = new PDO("sqlite:$dir/daten/dokumente.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$vor = $db->query("SELECT * FROM dokumente WHERE status IN ('offen', 'vidiert') AND mail_ordner = 0 ORDER BY id DESC LIMIT 1")->fetch();
$aid = (int)$vor['id'];
$setze = function (array $f) use ($db, $aid): void { $db->prepare('UPDATE dokumente SET ' . implode(', ', array_map(fn($x) => "$x = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $aid]); };
$setze(['quelle' => 'scan', 'herkunft' => '', 'absender' => 'Praxis Dr. Muster Neustadt', 'abs_ki' => 'Praxis Dr. Muster Neustadt', 'kurz' => '', 'text' => 'Befund', 'art' => 'facharzt', 'status' => 'offen']);
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
check(str_contains($s, 'Absender laut Verzeichnis: <strong>Praxis Dr. Muster</strong>') && str_contains($s, 'value="absender-nehmen"') && str_contains($s, 'data-dk-absender="/dokumente/absender"'), 'Vorschlag bei einem Scan');
check(str_contains(ort(aktion($dir, 'erika', ['aktion' => 'absender-nehmen', 'id' => (string)$aid, 'absender' => 'Praxis Dr. Muster'])), 'fehler='), 'nur mit dem Recht der Anmeldung');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'absender-nehmen', 'id' => (string)$aid, 'absender' => 'Praxis Dr. Muster'])), 'ok=absender') && !str_contains(aufruf($dir, "/dokumente/?id=$aid", 'anna'), 'laut Verzeichnis:'), 'übernommen');
$setze(['quelle' => 'kim', 'herkunft' => 'post@neuro.example.org', 'absender' => 'Neurologie am Markt', 'abs_ki' => '']);
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
check(str_contains($s, '<strong>Neurologie am Markt</strong> steht noch nicht im Verzeichnis.') && str_contains($s, 'value="absender-verzeichnis"'), 'unbekannte Einrichtung: ein Knopf');
check(str_contains($s, '>Als Kontakt anlegen</button>') && str_contains($s, 'data-kim-suche data-name="Neurologie am Markt"'), 'per KIM: als Kontakt anlegen oder im KIM-Verzeichnis nachsehen');
$setze(['art' => 'sonstiges']);
check(str_contains(aufruf($dir, "/dokumente/?id=$aid", 'anna'), '>Als Kontakt anlegen</button>'), 'per KIM schreibt nie ein Patient: auch bei „Sonstiges“');
$setze(['quelle' => 'email']);
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
check(!str_contains($s, 'steht noch nicht im Verzeichnis') && str_contains($s, 'Als Einrichtung ins Verzeichnis'), 'bei „Sonstiges“ nur unter „Angaben“');
// „An Arzt“: wer heute fehlt und wer vertritt, nie der Grund
if (!is_dir("$dir/personal")) mkdir("$dir/personal");
$heute = date('Y-m-d');
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => $heute, 'bis' => $heute, 'tage' => [$heute => ['erika']]]));
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
check(preg_match('#<option value="erika">Dr\. med\. Erika Beispiel – fehlt heute, Vertretung [^<]+</option>#', $s) === 1, '„An Arzt“ nennt die Vertretung');
unlink("$dir/personal/abwesend.json");
// Alles zusammen an einem Scan über einen Heimpatienten: Absender-Vorschlag, „Patient erinnern“ und das Fax ans Heim stören sich nicht
$vbA = (string)file_get_contents("$dir/verbindungen/dokumente.json");
if (!is_dir("$dir/recall")) mkdir("$dir/recall");
file_put_contents("$dir/recall/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 0, 'name' => 'Kontrolltermin', 'vorlauf' => 2, 'wann' => 'einmal']]]));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/recall"]] + json_decode($vbA, true)));
$pat($aid, '9101', 'Rosa', 'Heimlich');
$gelesen = 'Praxis Dr. Muster Neustadt, Kardiologie';
$setze(['absender' => $gelesen, 'abs_ki' => $gelesen, 'kurz' => '', 'art' => 'facharzt', 'datum' => $heute, 'text' => 'Rosa Heimlich, geb. 02.02.1935. Kontrolle in 6 Monaten empfohlen.', 'kern' => (string)json_encode(['zu_tun' => ['Kontrolle in 6 Monaten']])]);
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
$heimVor = '/value="dok-senden".*?name="nummer"[^>]*value="0305550129"/s';
check(str_contains($s, 'Absender laut Verzeichnis: <strong>Praxis Dr. Muster</strong>') && str_contains($s, 'Patient erinnern: 6 Monate') && preg_match($heimVor, $s) === 1, 'Vorschlag, Erinnerung und Heim zusammen');
check(preg_match_all('/<form\b/', $s) === substr_count($s, '</form>') && preg_match('/<form\b(?:(?!<\/form>).)*<form\b/s', $s) === 0, 'kein Formular im anderen');
check(preg_match('/name="punkt" value="Kontrolle in 6 Monaten"><input type="hidden" name="gesehen" value="([^"]+)"/', $s, $mg) === 1, 'Marke des Patienten');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'absender-nehmen', 'id' => (string)$aid, 'absender' => 'Praxis Dr. Muster'])), 'ok=absender'), 'Absender übernommen');
$er = ['aktion' => 'erinnern', 'id' => (string)$aid, 'anlass' => '0', 'termin' => date('Y-m-d', strtotime('+180 days')), 'punkt' => 'Kontrolle in 6 Monaten', 'gesehen' => html_entity_decode($mg[1])];
check(str_contains(ort(aktion($dir, 'anna', $er)), 'ok=erinnert') && count(glob("$dir/recall/recall-*.json") ?: []) === 1, 'die Seite von vorhin gilt weiter: Der Absender ist nicht der Patient');
$s = aufruf($dir, "/dokumente/?id=$aid", 'anna');
check(substr_count($s, 'Im Recall vorgemerkt') === 1 && !str_contains($s, 'laut Verzeichnis:') && preg_match($heimVor, $s) === 1, 'danach: vorgemerkt, kein Vorschlag mehr, bei einem Scan bleibt das Heim vorgewählt');
$setze(['status' => 'arzt', 'absender' => $gelesen]);
$s = aufruf($dir, "/dokumente/vidieren?id=$aid", 'erika');
check(str_contains($s, 'Im Recall vorgemerkt') && !str_contains($s, 'value="absender-nehmen"'), 'beim Arzt: Erinnerung ja, Absender nur an der Anmeldung');
file_put_contents("$dir/verbindungen/dokumente.json", $vbA);
$setze(array_intersect_key($vor, array_flip(['quelle', 'herkunft', 'absender', 'abs_ki', 'kurz', 'text', 'art', 'status'])));
// ---- „Rückgängig“, Knöpfe beim Vidieren, „Vom Arzt zurück“, „Von mir vergeben“ (24.12.2026) ----
$brief = static function (string $titel, string $nach, int $dringend = 0) use ($db): int {
    $db->prepare("INSERT INTO dokumente (quelle, datei, eingang, status, seiten, art, absender, betreff, p_vorname, p_nachname, p_geb, p_stand, dringend, ki_stand) VALUES ('scan', 'fehlt.pdf', ?, 'offen', 1, 'facharzt', 'Kardiologie Beispiel', ?, 'Rita', ?, '1950-05-05', 'hand', ?, 'ok')")->execute([time(), $titel, $nach, $dringend]);
    return (int)$db->lastInsertId();
};
$zeile = static fn(int $id): array => $db->query("SELECT status, vidiert_von, vidiert_notiz, vidiert_zeit, erledigt FROM dokumente WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$rg = static fn(string $ort): string => preg_match('/[?&]rg=(\d+)/', $ort, $m) ? $m[1] : '';
[$r1, $r2] = [$brief('Echo auffällig', 'Rückweg'), $brief('Kontrolle EKG', 'Rückruf')];
foreach ([$r1, $r2] as $x) aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => (string)$x, 'arzt' => 'erika', 'frage' => '']);
$s = aufruf($dir, "/dokumente/vidieren?id=$r1", 'erika');
preg_match('/<form[^>]*id="dk-gesehen">.*?<\/form>/s', $s, $mf);
check(preg_match_all('/<button(?! type="button")/', $mf[0]) === 5 && strpos($mf[0], 'Gesehen</button>') < strpos($mf[0], 'name="knopf"') && preg_match_all('/name="knopf" value="(\w+)" form="dk-gesehen"/', $s, $mk) === 4 && $mk[1] === ['termin', 'anrufen', 'plan', 'ablegen']
    && substr_count($s, 'form="dk-gesehen-lesen"') === 4 && strpos($s, 'class="dk-gesehen unten"') > strpos($s, 'class="dk-seite"'), 'vier Knöpfe: im Formular hinter „Gesehen“ (Enter), unter dem Brief und im Lesemodus; Nachrichten erst, wenn der Patient sicher ist');
check(preg_match('#aria-label="Gesehen und Aufgabe">.*?Termin vereinbaren.*?aria-label="Gesehen ohne Aufgabe">.*?Nur ablegen#s', $mf[0]) === 1 && !str_contains($mf[0], 'dk-mtknopf') && !str_contains($mf[0], 'vermerk_aufgabe'), 'Reihen nennen, was der Klick bewirkt');
$o = ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => (string)$r1, 'knopf' => 'anrufen', 'notiz' => 'bitte heute', 'weiter' => '1', 'zurueck' => "/dokumente/vidieren?id=$r2"]));
check(str_starts_with($o, "/dokumente/vidieren?id=$r2&rg=") && !preg_match('/R%C3%BCckweg|anrufen|Rita/', $o), 'ein Tipp: nächster Brief, in der Adresse nur Nummern: ' . $o);
$auf = $db->query("SELECT text, fuer, von_login FROM aufgaben WHERE dokument = $r1")->fetchAll(PDO::FETCH_NUM);
check($auf === [['Patient anrufen – bitte heute', '', 'erika']] && $zeile($r1)['status'] === 'vidiert', 'Aufgabe an die Anmeldung mit dem getippten Zusatz: ' . json_encode($auf));
$s = aufruf($dir, $o, 'erika');
check(str_contains($s, 'Gesehen: Rita Rückweg, ') && str_contains($s, 'Aufgabe an die Anmeldung „Patient anrufen – bitte heute“') && preg_match('/data-rueck="(9|10)"/', $s) === 1 && str_contains($s, 'Rückgängig</button>') && str_contains($s, 'Kontrolle EKG'), 'Satz mit „Rückgängig“ über dem nächsten Brief');
check(!str_contains(aufruf($dir, '/dokumente/?rg=' . $rg($o), 'anna'), 'data-dk-rueck') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'rueck', 'id' => $rg($o)])), 'fehler='), 'nur für die Person, die geklickt hat');
$s = aufruf($dir, '/dokumente/', 'anna');
check(str_contains($s, 'Vom Arzt zurück</h3>') && str_contains($s, 'Übrige Post</h3>') && preg_match('/data-id="' . $r1 . '".*?class="dk-auftrag">.*?<b>Dr. med. Erika Beispiel:<\/b> Patient anrufen – bitte heute<\/span>/s', $s) === 1, 'Anmeldung: „Vom Arzt zurück“ mit dem Auftrag in der Zeile');
$z = ort(aktion($dir, 'erika', ['aktion' => 'rueck', 'id' => $rg($o)]));
check($z === "/dokumente/vidieren?id=$r1&ok=rueck" && $zeile($r1) === ['status' => 'arzt', 'vidiert_von' => '', 'vidiert_notiz' => '', 'vidiert_zeit' => 0, 'erledigt' => 0] && (int)$db->query("SELECT COUNT(*) FROM aufgaben WHERE dokument = $r1")->fetchColumn() === 0, 'zurückgenommen: Gesehen und Aufgabe, wieder beim Brief: ' . $z);
check(str_contains(urldecode(ort(aktion($dir, 'erika', ['aktion' => 'rueck', 'id' => $rg($o)]))), 'schon rückgängig'), 'zweiter Klick nimmt nichts noch einmal zurück');
check(str_contains(urldecode(ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => (string)$r1, 'knopf' => 'gibtsnicht']))), 'Diesen Knopf gibt es nicht mehr') && $zeile($r1)['status'] === 'arzt', 'entfernter Knopf: nichts geschieht');
// Klappt es nicht (Sitzung abgelaufen, Vermerk zu lang), bleibt man an diesem Brief und landet nicht beim nächsten
$v1 = ['aktion' => 'vidieren', 'id' => (string)$r1, 'knopf' => 'anrufen', 'weiter' => '1', 'zurueck' => "/dokumente/vidieren?id=$r2"];
$o = ort(aufruf($dir, '/dokumente/aktion', 'erika', ['csrf' => 'falsch'] + $v1));
check(str_starts_with($o, "/dokumente/vidieren?id=$r1&fehler=Sitzung") && $zeile($r1)['status'] === 'arzt', 'abgelaufene Sitzung: ' . $o);
$o = ort(aktion($dir, 'erika', $v1 + ['notiz' => str_repeat('sehr lang ', 25)]));
check(str_starts_with($o, "/dokumente/vidieren?id=$r1&fehler=") && $zeile($r1)['status'] === 'arzt', 'Vermerk zu lang: ' . $o);
check(str_starts_with(ort(aktion($dir, 'erika', ['id' => (string)$r1, 'knopf' => 'weg', 'zurueck' => '/dokumente/vidieren?ansicht=uebersicht'] + $v1)), '/dokumente/vidieren?ansicht=uebersicht&fehler='), 'Übersicht: Fehler bleibt in der Übersicht');
// Doppelter Klick, auch auf zwei verschiedene Knöpfe: der erste gilt, kein Fehler, keine zweite Aufgabe
$o = ort(aktion($dir, 'erika', $v1));
check(ort(aktion($dir, 'erika', ['knopf' => 'termin'] + $v1)) === $o && $rg($o) !== '' && $db->query("SELECT text FROM aufgaben WHERE dokument = $r1")->fetchAll(PDO::FETCH_COLUMN) === ['Patient anrufen'], 'doppelter Klick: ' . $o);
aktion($dir, 'erika', ['aktion' => 'rueck', 'id' => $rg($o)]);
check($zeile($r1)['status'] === 'arzt' && $rg(ort(aktion($dir, 'erika', $v1))) > $rg($o), 'nach „Rückgängig“ zählt ein neuer Klick gleich wieder');
aktion($dir, 'erika', ['aktion' => 'rueck', 'id' => (string)$db->query('SELECT MAX(id) FROM rueck')->fetchColumn()]);
// Schon von jemand anderem gesehen: wer, steht dabei
aktion($dir, 'admin', ['aktion' => 'an-arzt', 'id' => (string)$r1, 'arzt' => '', 'frage' => '']);
aktion($dir, 'admin', $v1);
check(str_contains(urldecode(ort(aktion($dir, 'erika', $v1))), 'hat dieses Dokument schon gesehen'), 'zwei Ärzte: der zweite erfährt, wer es gesehen hat');
aktion($dir, 'admin', ['aktion' => 'rueck', 'id' => (string)$db->query('SELECT MAX(id) FROM rueck')->fetchColumn()]);
// Übersicht „Neu für Sie“: weiter beim nächsten, Rückgängig wieder beim selben
$ue = ['aktion' => 'vidieren', 'id' => (string)$r1, 'knopf' => 'ablegen', 'weiter' => '1', 'danach' => (string)$r2, 'zurueck' => '/dokumente/vidieren?ansicht=uebersicht'];
$o = ort(aktion($dir, 'erika', $ue));
check(preg_match('/^\/dokumente\/vidieren\?ansicht=uebersicht&rg=\d+#ue-' . $r2 . '$/D', $o) === 1 && str_contains(aufruf($dir, strtok($o, '#'), 'erika'), 'Vermerk „Nur ablegen“') && ort(aktion($dir, 'erika', ['aktion' => 'rueck', 'id' => $rg($o)])) === "/dokumente/vidieren?ansicht=uebersicht&ok=rueck#ue-$r1", 'Übersicht: ' . $o);
// Erledigt, Papierkorb, Mehrere erledigen
$o = ort(aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => (string)$r1, 'notiz' => 'Bitte EKG']));
$o = ort(aktion($dir, 'anna', ['aktion' => 'erledigen', 'id' => (string)$r1, 'zurueck' => "/dokumente/?id=$r1"]));
check(str_contains(aufruf($dir, $o, 'anna'), 'Erledigt: Rita Rückweg, ') && ort(aktion($dir, 'anna', ['aktion' => 'rueck', 'id' => $rg($o)])) === "/dokumente/?id=$r1&ok=rueck" && $zeile($r1)['status'] === 'vidiert' && $zeile($r1)['vidiert_notiz'] === 'Bitte EKG', 'Erledigt zurückgenommen: wieder „vom Arzt zurück“ mit Vermerk');
$db->exec("UPDATE dokumente SET dok_ok = 1 WHERE id = $r1");
$o = ort(aktion($dir, 'anna', ['aktion' => 'papierkorb', 'id' => (string)$r1]));
check(str_contains(aufruf($dir, $o, 'anna'), 'In den Papierkorb gelegt: Rita Rückweg') && str_contains(aufruf($dir, $o, 'anna'), 'In der T2med-Akte bleibt es.'), 'steht dabei, was in T2med bleibt');
aktion($dir, 'anna', ['aktion' => 'wiederherstellen', 'id' => (string)$r1]);
check(str_contains(urldecode(ort(aktion($dir, 'anna', ['aktion' => 'rueck', 'id' => $rg($o)]))), 'inzwischen weiter bearbeitet'), 'schon anders bearbeitet: bleibt, wie es ist');
[$r3, $r4] = [$brief('Werbung A', 'Stapel'), $brief('Werbung B', 'Stapel')];
$o = ort(aktion($dir, 'anna', ['aktion' => 'stapel', 'was' => 'erledigen', 'ids' => [(string)$r3, (string)$r4]]));
check(str_contains(aufruf($dir, $o, 'anna'), 'Erledigt: 2 Dokumente.') && str_contains(ort(aktion($dir, 'anna', ['aktion' => 'rueck', 'id' => $rg($o)])), 'ok=rueck') && $zeile($r3)['status'] === 'offen' && $zeile($r4)['status'] === 'offen', 'Mehrere erledigen: alle zurück');
// Praxis → Texte und Signatur: 0 Sekunden = kein Knopf, der Satz bleibt
$vbR = (string)file_get_contents("$dir/verbindungen/dokumente.json");
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['texte' => ['rueck' => 0] + (array)(json_decode($vbR, true)['texte'] ?? [])] + json_decode($vbR, true)));
$o = ort(aktion($dir, 'anna', ['aktion' => 'erledigen', 'id' => (string)$r3]));
$s = aufruf($dir, $o, 'anna');
check(str_contains($s, '<div class="notice" role="status">Erledigt: Rita Stapel') && !str_contains($s, 'data-rueck'), 'ausgeschaltet: nur der Satz');
file_put_contents("$dir/verbindungen/dokumente.json", $vbR);
// Von mir vergeben: auch für die Ärztin ohne Posteingang, offen aufgeklappt, mit Vermerken ohne Aufgabe
aktion($dir, 'erika', ['aktion' => 'vidieren', 'id' => (string)$r2, 'knopf' => 'termin']);
$s = aufruf($dir, '/dokumente/aufgaben', 'erika');
preg_match('/<section class="card dk-vergeben" id="vergeben">.*?<\/section>/s', $s, $mv);
check(str_contains($mv[0], 'Termin vereinbaren') && str_contains($mv[0], 'Rückruf, Rita · Anmeldung · seit ') && str_contains($mv[0], 'Bitte EKG') && str_contains($mv[0], 'href="/dokumente/vidieren?id=' . $r2 . '"') && !str_contains($mv[0], '<details'), 'Ärztin: was sie angeordnet hat');
$ta = (string)$db->query("SELECT id FROM aufgaben WHERE dokument = $r2")->fetchColumn();
aktion($dir, 'anna', ['aktion' => 'aufgabe-erledigt', 'aufgabe' => $ta, 'erledigt' => '1']);
$s = aufruf($dir, '/dokumente/aufgaben', 'erika');
check(preg_match('/Erledigt in den letzten 7 Tagen.*?Termin vereinbaren.*?erledigt von Anna Muster, heute/s', $s) === 1, 'Erledigtes mit Name und Zeit');
// Einstellungen: nur Admin; andere Teile bleiben, wie sie sind
$kn = ['aktion' => 'vidierknoepfe', 'kennung' => ['termin', '', ''], 'text' => ['Termin vereinbaren', 'Rezept erstellen', ''], 'art' => ['aufgabe', 'aufgabe', 'aufgabe'], 'frist' => ['2', '', ''], 'einheit' => ['wochen', 'tage', 'tage']];
$db->exec("INSERT INTO werte (schluessel, wert) VALUES ('dringend_stunden', '7') ON CONFLICT(schluessel) DO UPDATE SET wert = '7'");
check(str_contains(ort(aktion($dir, 'erika', $kn)), 'fehler=') && ort(aktion($dir, 'admin', $kn)) === '/dokumente/einstellungen?ok=knoepfe#vidierknoepfe' && $db->query("SELECT wert FROM werte WHERE schluessel = 'dringend_stunden'")->fetchColumn() === '7', 'Knöpfe speichern: nur Admin, ändert nur die Knöpfe');
aktion($dir, 'admin', ['aktion' => 'ablauf', 'dringend_arzt' => '1', 'dringend_stunden' => '4']);
$s = aufruf($dir, '/dokumente/einstellungen', 'admin');
check(str_contains($s, 'value="Rezept erstellen"') && str_contains($s, 'name="frist[]" inputmode="numeric" maxlength="2" value="2"') && !str_contains($s, 'value="Patient anrufen"'), '„Vidieren und Dringendes“ lässt die Knöpfe stehen');
aktion($dir, 'anna', ['aktion' => 'an-arzt', 'id' => (string)$r4, 'arzt' => 'erika', 'frage' => '']);
check(preg_match('/title="Gesehen, als Aufgabe an die Anmeldung, Frist 2 Wochen">.*?Termin vereinbaren <small>2 Wochen<\/small>/s', aufruf($dir, "/dokumente/vidieren?id=$r4", 'erika')) === 1, 'Frist steht am Knopf');
check(str_contains(urldecode(ort(aktion($dir, 'admin', ['text' => ['A', 'a', '']] + $kn))), 'steht zweimal da'), 'doppelter Text wird abgelehnt');
// --- Anfrage mit Frist, Befund mitteilen, Merkblätter: Rechte, CSRF und Wege ---
$fz = static fn(string $spalte, int $id): mixed => $db->query("SELECT $spalte FROM dokumente WHERE id = $id")->fetchColumn();
$morgen = date('Y-m-d', time() + 86400);
$db->exec("INSERT INTO dokumente (quelle, datei, eingang, status, seiten, art, absender, p_vorname, p_nachname, p_geb, p_nummer, p_stand) SELECT 'fax', datei, " . time() . ", 'offen', 1, 'sonstiges', 'Beispielkasse', 'Max', 'Mustermann', '1970-04-01', '4711', 'gefunden' FROM dokumente WHERE id = $r4");
$fr = (int)$db->lastInsertId();
check(str_contains(ort(aktion($dir, 'fred', ['aktion' => 'frist', 'id' => (string)$fr, 'tag' => $morgen, 'wochen' => ''])), 'fehler=') && $fz('frist', $fr) === '', 'nur Fax: keine Frist eintragen');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'frist', 'id' => (string)$fr, 'tag' => $morgen, 'wochen' => '', 'csrf' => 'falsch'])), 'fehler=') && $fz('frist', $fr) === '', 'ohne CSRF-Marke nichts');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'frist', 'id' => (string)$fr, 'tag' => $morgen, 'wochen' => ''])), 'ok=frist') && $fz('frist', $fr) === $morgen && $fz('art', $fr) === 'anfrage', 'Frist eintragen');
$s = aufruf($dir, '/dokumente/?bereich=frist', 'anna');
check(str_contains($s, '>Fristen') && str_contains($s, 'dk-frist') && str_contains($s, 'Frist ' . date('d.m.', time() + 86400)), 'Reiter „Fristen“ mit Marke');
check(str_contains(aufruf($dir, "/dokumente/?id=$fr", 'anna'), 'Anfrage beantwortet?'), '„Erledigt“ fragt bei laufender Frist nach');
$o = ort(aktion($dir, 'anna', ['aktion' => 'frist-beantwortet', 'id' => (string)$fr, 'erledigen' => '1']));
check(preg_match('/rg=\d+/', $o) === 1 && $fz('status', $fr) === 'erledigt' && (int)$fz('beantwortet', $fr) > 0, 'beantwortet und erledigt in einem Klick');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'mitteilen', 'id' => (string)$r4, 'text' => 'termin', 'art' => 'sms', 'gesehen' => 'x'])), 'fehler=') && (int)$db->query('SELECT COUNT(*) FROM mitteilungen')->fetchColumn() === 0, 'Anmeldung: nicht, solange der Brief beim Arzt liegt');
check(str_contains(ort(aktion($dir, 'fred', ['aktion' => 'mitteilen', 'id' => (string)$r4, 'text' => 'termin', 'art' => 'sms'])), 'fehler='), 'nur Fax: nicht mitteilen');
$pdf = dk_text_pdf([['Uebungen fuer den Ruecken']]);
$lade = static fn(string $wer, string $roh, string $csrf = CSRF, string $wo = ''): string => aufruf($dir, '/dokumente/merkblaetter/hochladen' . $wo, $wer, null, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf, 'HTTP_X_DOKUMENTE_DATEI' => rawurlencode('Rückenübungen.pdf')], $roh);
check(code($lade('erika', $pdf)) === 403 && code($lade('anna', $pdf, 'falsch')) === 403 && code($lade('anna', 'kein PDF')) === 422, 'Merkblatt hochladen: nur wer pflegt, mit CSRF, nur PDF');
check(code($lade('anna', $pdf)) === 200 && ($mb = (int)$db->query('SELECT id FROM merkblaetter')->fetchColumn()) > 0, 'Merkblatt hochgeladen');
check(str_contains(aufruf($dir, "/dokumente/merkblaetter/datei/$mb", 'fred'), '%PDF-') && code(aufruf($dir, "/dokumente/merkblaetter/datei/$mb", 'gast')) === 403 && code(aufruf($dir, '/dokumente/merkblaetter/datei/999', 'anna')) === 404, 'ansehen mit einem Recht in Dokumente');
$s = aufruf($dir, "/dokumente/merkblaetter?m=$mb", 'anna');
check(str_contains($s, 'Rückenübungen') && str_contains($s, 'data-loeschen="Merkblatt löschen?"') && str_contains($s, 'name="stichwoerter"') && str_contains($s, 'aria-label="Ausgang"'), 'Seite Merkblätter unter „Ausgang“');
$s = aufruf($dir, '/dokumente/merkblaetter', 'erika');
check(str_contains($s, 'Rückenübungen') && !str_contains($s, 'merkblatt-loeschen') && str_contains($s, 'Zu meinen Favoriten') && preg_match('#class="button primary mit-icon" href="/dokumente/merkblaetter"#', $s) === 1, 'Ärztin ohne Faxrecht: eigener Knopf im Kopf, nur ausgeben');
aktion($dir, 'erika', ['aktion' => 'merkblatt-loeschen', 'id' => (string)$mb]);
aktion($dir, 'erika', ['aktion' => 'merkblatt-speichern', 'id' => (string)$mb, 'name' => 'fremd']);
aktion($dir, 'erika', ['aktion' => 'merkblatt-stern', 'id' => (string)$mb, 'art' => '1']);
check($db->query('SELECT name FROM merkblaetter')->fetchColumn() === 'Rückenübungen' && $db->query('SELECT login FROM merkblatt_favoriten')->fetchColumn() === 'erika', 'ändern und löschen nur mit Recht, Favorit für alle');
check(str_contains(ort(aktion($dir, 'anna', ['aktion' => 'merkblatt-speichern', 'id' => (string)$mb, 'name' => 'Rücken', 'stichwoerter' => 'Kreuz', 'link' => 'http://example.org'])), 'fehler='), 'Link nur mit https');
check(str_contains($s, 'Dafür braucht das Merkblatt einen Link') && !str_contains($s, "merkblaetter/qr/$mb") && code(aufruf($dir, "/dokumente/merkblaetter/qr/$mb", 'erika')) === 404, 'ohne Link: QR-Code ausgegraut');
aktion($dir, 'anna', ['aktion' => 'merkblatt-speichern', 'id' => (string)$mb, 'name' => 'Rücken', 'stichwoerter' => 'Kreuz', 'link' => 'https://www.example.org/ruecken']);
check(str_contains(aufruf($dir, "/dokumente/merkblaetter?qr=$mb", 'erika'), "merkblaetter/qr/$mb") && str_contains(aufruf($dir, "/dokumente/merkblaetter/qr/$mb", 'fred'), '<svg xmlns=') && code(aufruf($dir, "/dokumente/merkblaetter/qr/$mb", 'gast')) === 403, 'QR-Code am Bildschirm');
aktion($dir, 'anna', ['aktion' => 'merkblatt-loeschen', 'id' => (string)$mb]);
check((int)$db->query('SELECT COUNT(*) FROM merkblaetter')->fetchColumn() === 0 && glob("$dir/daten/merkblaetter/*") === [], 'gelöscht samt Datei');
// ---- „Auf die Liste“ für den nächsten Kontakt: Vorschlag an der Karte, Marke aus der Datei der Basis, Knopf nur beim Vidieren ----
$verb = json_decode((string)file_get_contents("$dir/verbindungen/dokumente.json"), true);
$spool = (string)($verb['arbeitsplatz']['ordner'] ?? "$dir/arbeitsplatz"); @mkdir($spool, 0700);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['arbeitsplatz' => ['ordner' => $spool]] + $verb));
$db->exec("INSERT INTO dokumente (quelle, eingang, geaendert, status, datei, pruef, seiten, art, kurz, betreff, dringend, kern, p_nachname, p_vorname, p_geb, p_nummer, p_stand, arzt)
    SELECT 'scan', eingang, geaendert, 'arzt', datei, 'liste-test', 1, 'facharzt', 'Kardiologie', 'Echo', 1, '{\"zu_tun\":[\"Kalium kontrollieren\",\"EKG schreiben\"]}', 'Listner', 'Lisa', '1950-02-03', '4242', 'gefunden', 'erika' FROM dokumente WHERE id = $fr");
$li = (int)$db->lastInsertId();
$liste = static fn(string $s): array => preg_match('/data-pk-liste="([^"]*)"/', $s, $m) ? (array)json_decode(html_entity_decode($m[1], ENT_QUOTES), true) : [];
$offen = static fn(string $s): int => preg_match_all('/data-dk-aufliste="' . $li . '" title=/', $s);           // ohne hidden
$s = aufruf($dir, "/dokumente/vidieren?id=$li", 'erika');
check($liste($s) === ['text' => 'Kalium kontrollieren', 'woher' => 'Facharztbrief, Kardiologie', 'dringend' => true, 'aendern' => true, 'auswahl' => ['Kalium kontrollieren', 'EKG schreiben'], 'eigener' => true], 'Vorschlag an der Patientenkarte: ' . json_encode($liste($s)));
check(substr_count($s, 'data-dk-nk hidden') === 3 && $offen($s) === 0 && !str_contains($s, 'data-dk-listefremd'), 'beim Vidieren oben, im Lesemodus und unter dem Brief; noch keine Marke');
check(preg_match('#</div></div></div><div class="dk-nk" data-dk-nk hidden><span class="dk-klein">Beim nächsten Kontakt:</span>#', $s) === 1, 'eigene Zeile unter den Knöpfen');
file_put_contents("$spool/kontaktliste.json", json_encode(['format' => 1, 'vorgaenge' => [(string)$li => ['stand' => 'offen', 'marke' => '1.1', 'zeit' => time(), 'wer' => '']]]));
$s = aufruf($dir, "/dokumente/vidieren?id=$li", 'erika');
check($offen($s) === 3 && preg_match('/data-dk-listefremd hidden/', $s) === 1, 'Marke in Zeile, Kopf und Lesemodus: ' . $offen($s));
check(str_contains(aufruf($dir, '/dokumente/vidieren?ansicht=uebersicht', 'erika'), '<span class="tag opt">Auf der Liste</span>'), 'Marke in der Übersicht');
$s = aufruf($dir, "/dokumente/?id=$li&bereich=arzt", 'anna');
check($offen($s) === 3 && !str_contains($s, 'data-dk-nk ') && $liste($s) !== [] && !isset($liste($s)['eigener']), 'Anmeldung: Vorschlag an der Karte, kein zweiter Knopf');
$db->exec("UPDATE dokumente SET p_nachname = '', p_vorname = '', p_geb = '', p_nummer = '', p_stand = '' WHERE id = $li");
$s = aufruf($dir, "/dokumente/?id=$li&bereich=arzt", 'anna');
check(preg_match('/data-dk-listefremd>/', $s) === 1 && str_contains($s, 'Steht auf der Liste eines anderen Patienten'), 'Patient entfernt: Der Punkt beim früheren wird gemeldet');
check(str_contains(aufruf($dir, '/dokumente/?id=99999', 'anna'), 'Dieses Dokument gibt es nicht mehr.') && !str_contains(aufruf($dir, '/dokumente/', 'anna'), 'gibt es nicht mehr'), 'Link auf ein gelöschtes Dokument');
echo "dokumente: Seiten ok\n";
