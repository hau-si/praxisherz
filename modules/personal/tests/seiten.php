<?php
declare(strict_types=1);
// Modul personal: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, mit open_basedir). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/personal-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => true, 'r' => []]];
const ALLE = 'eigenes,akte,gehalt,gespraeche,fortbildungen';

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'KIENZLE_PFAD' => '/personal', 'KIENZLE_BENUTZER' => $wer,
        'KIENZLE_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'KIENZLE_ROLLE' => $rolle,
        'KIENZLE_RECHTE' => $rechte, 'KIENZLE_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'kienzle.example.org', 'KIENZLE_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'KIENZLE_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    if ($roh !== null) $server['CONTENT_LENGTH'] = (string)strlen($roh);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', true) . ';'
        . ' $GLOBALS["pe_test_modul"] = new KienzleModul("personal", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["pe_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['KIENZLE_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/personal.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function hinweise(string $o): array { return json_decode(trim(explode("\n#CODE", $o)[0]), true)['hinweise'] ?? []; }
function ort(string $o): string { return preg_match('/#ORT=(\S*)/', $o, $m) ? $m[1] : ''; }
$post = static fn(array $d) => $d + ['kienzle-csrf' => str_repeat('b', 64)];
$tag = static fn(string $wann) => date('Y-m-d', strtotime($wann));

// Zugang und Knopfleiste
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, '<aside class="side">') && str_contains($o, '<p class="eyebrow">Personal</p><h1>Mein Bereich</h1>'), 'Startseite im Rahmen: ' . substr($o, 0, 300));
check(str_contains($o, 'href="/personal/" aria-current="page"><svg') && !str_contains($o, 'href="/personal/team"') && !str_contains($o, 'href="/personal/einstellungen"'), 'Knopfleiste der MFA nur mit „Start“');
check(str_contains($o, 'noch keine Personalakte verknüpft'), 'Hinweis ohne verknüpfte Akte');
check(str_contains(aufruf($dir, '/personal/', 'anna', ''), '#CODE=403'), 'ohne Recht kein Zugang');
check(str_contains(aufruf($dir, '/personal/team', 'anna', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, '/personal/einstellungen', 'anna', 'eigenes'), '#CODE=403'), 'Team und Einstellungen nur mit Recht');
check(str_contains(aufruf($dir, '/personal/gibtsnicht', 'anna', 'eigenes'), '#CODE=404'), 'unbekannte Seite');
$o = aufruf($dir, '/personal/team', 'erika', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, 'href="/personal/team" aria-current="page"') && str_contains($o, 'href="/personal/einstellungen"') && str_contains($o, 'Neue Akte anlegen') && str_contains($o, 'vg-spalte'), 'Team für die Praxisleitung');
check(!str_contains($o, ' style="'), 'keine Inline-Stile (CSP)');

// CSRF und fremde Seite
$neu = ['aktion' => 'ma-speichern', 'id' => '0', 'vorname' => 'Anna', 'nachname' => 'Muster <b>', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01'];
check(str_contains(aufruf($dir, '/personal/team', 'erika', '', 'admin', $neu), '#CODE=403'), 'POST ohne CSRF');
check(str_contains(aufruf($dir, '/personal/team', 'erika', '', 'admin', $post($neu), ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'POST von fremder Seite');
check((int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 0, 'nichts angelegt');

// Akte anlegen: Rechte auch bei direktem POST
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post($neu));
check(str_contains($o, '#CODE=303') && str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 0, 'Akte anlegen ohne Recht abgelehnt');
$o = aufruf($dir, '/personal/team', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post($neu));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 0, 'Akte anlegen nur mit dem Recht „akte“');
$o = aufruf($dir, '/personal/team?neu=1', 'erika', '', 'admin');
check(str_contains($o, 'name="vorname"') && str_contains($o, '<option value="anna"') && str_contains($o, 'name="berufsjahre_ab"'), 'Formular „Neue Akte“ mit den Konten der Basis');
$o = aufruf($dir, '/personal/team', 'erika', '', 'admin', $post($neu));
check(ort($o) === '/personal/team?id=1&reiter=vertrag&ok=akte-neu', 'Akte angelegt, weiter zum Vertrag: ' . ort($o));
$o = aufruf($dir, ort($o), 'erika', '', 'admin');
check(str_contains($o, 'Akte angelegt.') && str_contains($o, 'Muster &lt;b&gt;') && !str_contains($o, 'Muster <b>') && str_contains($o, 'data-pe-modus') && str_contains($o, 'Noch kein gültiger Vertragsstand'), 'Reiter Vertrag ohne Stand, HTML maskiert');
$o = aufruf($dir, '/personal/team', 'erika', '', 'admin', $post(['aktion' => 'ma-speichern', 'id' => '0', 'vorname' => '', 'nachname' => 'Ohne']));
check(str_contains(aufruf($dir, ort($o), 'erika', '', 'admin'), 'role="alert">Vorname fehlt.'), 'Fehlermeldung nach dem Speichern');
check(!str_contains(aufruf($dir, '/personal/team?fehler=Boese&s=' . str_repeat('0', 32), 'erika', '', 'admin'), 'Boese'), 'Fehlertext ohne Unterschrift wird nicht gezeigt');
aufruf($dir, '/personal/team', 'erika', '', 'admin', $post(['aktion' => 'ma-speichern', 'id' => '0', 'vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'azubi', 'login' => 'ben', 'eintritt' => $tag('-4 months'), 'probezeit_bis' => $tag('+10 days')]));

// Vertrag und Gehalt
$vertrag = ['aktion' => 'vertrag-speichern', 'ma' => '1', 'id' => '0', 'ab' => '2024-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '3', 'sonder' => 'tarif'];
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'ben', 'eigenes,akte', 'mitarbeiter', $post($vertrag));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM vertraege')->fetchColumn() === 0, 'Vertrag nur mit dem Recht „gehalt“');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin', $post($vertrag));
check(ort($o) === '/personal/team?id=1&reiter=vertrag&ok=vertrag', 'Vertragsstand gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin');
check(str_contains($o, 'TG III') && str_contains($o, 'pe-stufen') && str_contains($o, 'Stundenlohn') && str_contains($o, 'ohne Urlaub') && str_contains($o, 'Sonderzahlung') && str_contains($o, '€'), 'Gehalt, Stufen, Rechner und Sonderzahlung');
check(str_contains($o, 'mit dem Tarifvertrag') || str_contains($o, 'Tarifvertrag'), 'Hinweis auf den Tarifvertrag');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin', $post(['stunden' => '99'] + $vertrag + ['x' => 1]));
check(str_contains(ort($o), 'fehler=') && str_contains(aufruf($dir, ort($o), 'erika', '', 'admin'), 'role="alert"'), 'ungültiger Vertragsstand mit Meldung');
// Ohne das Recht „gehalt“: kein Reiter, kein Betrag, auch nicht in den Fristen
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'ben', 'eigenes,akte');
check(str_contains($o, '#CODE=200') && !str_contains($o, 'Vertrag und Gehalt') && !str_contains($o, 'TG III') && !str_contains($o, '€') && str_contains($o, 'name="vorname"'), 'ohne Recht „gehalt“ kein Gehalt (Stammdaten statt Vertrag)');
check(str_contains(aufruf($dir, '/personal/team?ansicht=gehalt', 'ben', 'eigenes,akte'), '#CODE=403') || !str_contains(aufruf($dir, '/personal/team?ansicht=gehalt', 'ben', 'eigenes,akte'), '€'), '„Gehalt und Kosten“ nur mit Recht');
$o = aufruf($dir, '/personal/team?ansicht=gehalt', 'erika', '', 'admin');
check(str_contains($o, 'Gehalt und Kosten') && str_contains($o, 'Anna Muster') && str_contains($o, 'Vollzeit') && str_contains($o, '€'), 'Übersicht Gehalt und Kosten');

// Mein Bereich: eigener Vertrag, aber keine fremden Daten und keine Gesprächsinhalte
aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'erika', '', 'admin', $post(['aktion' => 'gespraech-speichern', 'ma' => '1', 'id' => '0', 'datum' => $tag('-2 months'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel',
    'inhalt' => 'Streng vertraulicher Gesprächsinhalt', 'ziele' => 'Ziel Hygienebeauftragte', 'naechstes' => $tag('+20 days')]));
check(!str_contains((string)file_get_contents("$dir/daten/personal.db"), 'Streng vertraulicher'), 'Gespräch verschlüsselt gespeichert');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'erika', '', 'admin');
check(str_contains($o, 'Streng vertraulicher Gesprächsinhalt') && str_contains($o, 'Ziel Hygienebeauftragte'), 'Gespräch für die Praxisleitung lesbar');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'ben', 'eigenes,akte,fortbildungen');
check(!str_contains($o, 'Streng vertraulicher') && !str_contains($o, 'Ziel Hygienebeauftragte'), 'Gespräche nur mit dem Recht „gespraeche“');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'Mein Vertrag') && str_contains($o, '30 Std. / Woche') && str_contains($o, '24 Urlaubstage') && !str_contains($o, 'Streng vertraulicher') && !str_contains($o, 'Ben Beispiel'), 'Mein Bereich: eigener Vertrag, nichts Fremdes');
check(str_contains($o, 'Mitarbeitergespräch'), 'Mein Bereich: Termin des nächsten Gesprächs');
check(str_contains(aufruf($dir, '/personal/team?id=1', 'anna', 'eigenes'), '#CODE=403'), 'die eigene Akte ist für die MFA nicht über „Team“ erreichbar');

// Fortbildungen
$arten = db($dir)->query('SELECT id, name, monate FROM arten')->fetchAll();
$naepa = (int)array_values(array_filter($arten, fn($a) => str_contains($a['name'], 'NäPA')))[0]['id'];
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-eintragen', 'ma' => '1', 'art' => (string)$naepa, 'datum' => $tag('-37 months'), 'stunden' => '16']));
check(ort($o) === '/personal/team?id=1&reiter=fortbildungen&ok=nachweis', 'Fortbildung eingetragen (Recht „fortbildungen“ genügt): ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'NäPA') && str_contains($o, 'tag err') && !str_contains($o, 'name="vorname"'), 'Auffrischung überfällig; ohne „akte“ keine Stammdaten');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'NäPA'), 'Mein Bereich zeigt die eigene Fortbildung');

// Fristen
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'frist-neu', 'ma' => '2', 'titel' => 'Berufsschulzeugnis vorlegen', 'datum' => $tag('+5 days')]));
$o = aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin');
check(str_contains($o, 'Berufsschulzeugnis vorlegen') && str_contains($o, 'Ende der Probezeit') && str_contains($o, 'Als erledigt abhaken') && str_contains($o, 'NäPA') && str_contains($o, 'class="zaehler"'), 'Fristenliste mit Zähler');
$o = aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin', $post(['aktion' => 'frist-erledigt', 'id' => '1']));
check(str_contains(ort($o), 'ok=frist-weg') && !str_contains(aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin'), 'Berufsschulzeugnis vorlegen'), 'Frist abgehakt');

// Hinweise für die Startseite der Basis
$h = hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'));
check(count($h) === 1 && $h[0]['stufe'] === 'err' && $h[0]['zahl'] >= 2 && $h[0]['link'] === '/personal/team?ansicht=fristen' && str_contains($h[0]['titel'], 'überfällig'), 'Hinweis der Leitung: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(count($h) === 1 && $h[0]['link'] === '/personal/' && !str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), '€'), 'Hinweis für die MFA: nur Eigenes');
check(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes')) === [] || count(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes'))) <= 1, 'Hinweise für Ben');
check(str_contains(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', $post([])), '#CODE=405'), 'Hinweise nur per GET');

// Dokumente: roh hochladen, öffnen, löschen
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$kopf = ['HTTP_X_KIENZLE_CSRF' => str_repeat('b', 64), 'HTTP_X_PERSONAL_DATEI' => rawurlencode('Arbeitsvertrag Müller.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'vertrag'];
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, ['HTTP_X_KIENZLE_CSRF' => 'falsch'] + $kopf, $pdf), '#CODE=403'), 'Hochladen ohne CSRF');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'ben', 'eigenes,gehalt,fortbildungen', 'mitarbeiter', null, $kopf, $pdf), '#CODE=403'), 'Hochladen nur mit dem Recht „akte“');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, $kopf, '<html>kein PDF</html>'), '#CODE=422'), 'nur PDF');
$o = aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, $kopf, $pdf);
check(str_contains($o, '{"ok":true}') && str_contains($o, '#CODE=200'), 'PDF abgelegt: ' . $o);
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin');
check(str_contains($o, 'Arbeitsvertrag Müller') && str_contains($o, 'href="/personal/dokument/1"') && str_contains($o, 'data-hochladen="/personal/hochladen?ma=1"') && str_contains($o, 'data-loeschen="Dokument löschen?"'), 'Reiter Dokumente');
check(str_starts_with(aufruf($dir, '/personal/dokument/1', 'erika', '', 'admin'), '%PDF-1.4'), 'Dokument öffnen');
check(str_contains(aufruf($dir, '/personal/dokument/1', 'ben', 'eigenes,gehalt,gespraeche,fortbildungen'), '#CODE=403') && str_contains(aufruf($dir, '/personal/dokument/1', 'anna', 'eigenes'), '#CODE=403'), 'Dokument nur mit dem Recht „akte“');
check(str_contains(aufruf($dir, '/personal/dokument/99', 'erika', '', 'admin'), '#CODE=404'), 'unbekanntes Dokument');
$o = aufruf($dir, '/personal/team?id=1&reiter=verlauf', 'erika', '', 'admin');
check(str_contains($o, 'geöffnet') && str_contains($o, 'Akte angelegt') && !str_contains($o, 'Streng vertraulicher'), 'Verlauf nennt Zugriffe, keine Inhalte');
aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-loeschen', 'id' => '1']));
check(glob("$dir/daten/dokumente/*.pdf") === [], 'Dokument samt Datei gelöscht');

// Einstellungen
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'data-einst') && str_contains($o, 'id="tarif"') && str_contains($o, 'id="rechner"') && str_contains($o, 'id="arten"') && str_contains($o, 'id="erinnerungen"') && str_contains($o, '2.939,59') && !str_contains($o, ' style="'), 'Einstellungen mit Tarif, Rechner, Arten, Erinnerungen');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'id="arten"') && !str_contains($o, 'id="tarif"') && !str_contains($o, '2.939,59') && !str_contains($o, 'id="erinnerungen"'), 'Einstellungen nach Recht');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'rechner-speichern', 'feiertage' => '12', 'ag_prozent' => '20', 'ag_minijob' => '30']));
check(str_contains(ort($o), 'fehler='), 'Rechner nur mit dem Recht „gehalt“');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'erinnerung-speichern', 'mail_an' => 'leitung@example.org', 'vorschau_tage' => '90', 'mail_tage' => '30', 'gespraech_monate' => '12', 'geburtstage' => '1']));
check(ort($o) === '/personal/einstellungen?ok=erinnerung#erinnerungen' && str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'leitung@example.org'), 'Erinnerungen gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'art-speichern', 'id' => '0', 'name' => 'Impfassistenz', 'bereich' => 'fortbildung', 'monate' => '24']));
check(str_contains(ort($o), 'ok=art') && str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'Impfassistenz'), 'eigene Fortbildungsart');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'art-loeschen', 'id' => (string)$naepa]));
check(str_contains(ort($o), 'ok=art-aus'), 'Art mit Einträgen wird nur ausgeschaltet');

// Erinnerung per E-Mail (Haken „erinnern“): Auftrag im Ausgang der Basis, ohne Gehalt
mkdir("$dir/ausgang", 0700);
file_put_contents("$dir/verbindungen/personal.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => false, 'mail' => true, 'praxis' => 'Praxis Dr. med. Erika Beispiel']]));
$haken = static function () use ($dir): array {
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', true) . '; $GLOBALS["pe_test_modul"] = new KienzleModul("personal", [], ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' $argv = ["haken.php", "erinnern"]; require ' . var_export(dirname(__DIR__) . '/lib/haken.php', true) . ';';
    exec('KIENZLE_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' -d open_basedir=' . escapeshellarg(BASEDIR) . ' -r ' . escapeshellarg($code) . ' 2>&1', $aus, $rc);
    return [$rc, implode("\n", $aus)];
};
[$rc, $aus] = $haken();
$auftraege = glob("$dir/ausgang/*.json") ?: [];
check($rc === 0 && count($auftraege) === 1, 'Erinnerung abgelegt: ' . $aus);
$a = json_decode((string)file_get_contents($auftraege[0]), true);
$text = json_encode($a, JSON_UNESCAPED_UNICODE);
check(str_contains($text, 'leitung@example.org') && str_contains($text, 'Ende der Probezeit') && str_contains($text, 'Ben Beispiel') && !str_contains($text, '€') && !str_contains($text, 'Streng vertraulicher'), 'E-Mail nennt Fristen, kein Gehalt, keinen Gesprächsinhalt');
[$rc] = $haken();
check($rc === 0 && count(glob("$dir/ausgang/*.json") ?: []) === 1, 'zweiter Lauf meldet nichts doppelt');

// Akte löschen: nur mit Haken
$o = aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'ma-loeschen', 'id' => '2']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 2, 'Löschen ohne Haken abgelehnt');
$o = aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'ma-loeschen', 'id' => '2', 'sicher' => '1']));
check(ort($o) === '/personal/team?ok=akte-weg' && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 1, 'Akte gelöscht');

// Haken und Überblick
$env = 'KIENZLE_DATEN=' . escapeshellarg("$dir/daten") . ' KIENZLE_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php');
exec("$env " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . ' health 2>&1', $aus, $rc);
check($rc === 0, 'Haken health: ' . implode(' ', $aus));
$ueber = json_decode((string)shell_exec("$env " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true)['items'] ?? [];
check(count($ueber) === 4 && $ueber[0]['title'] === 'Benötigte Hardware' && count(array_filter($ueber, fn($p) => empty($p['optional']))) === 0, 'Überblick: nur freiwillige Punkte');
echo "personal: Seiten in Ordnung\n";
