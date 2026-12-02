<?php
declare(strict_types=1);
// Modul personal: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, mit open_basedir). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
date_default_timezone_set('Europe/Berlin');   // wie das Modul, sonst stimmen Datumsvergleiche zwischen 0 und 1 Uhr nicht
$dir = sys_get_temp_dir() . '/personal-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['eigenes']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => true, 'r' => []]];
const ALLE = 'eigenes,akte,gehalt,gespraeche,fortbildungen,zeiten,terminal,urlaub';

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
    $env = ['KIENZLE_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin'] + (isset($GLOBALS['jetzt']) ? ['KIENZLE_PERSONAL_JETZT' => (string)$GLOBALS['jetzt']] : []);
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
check(str_contains($o, '#CODE=200') && str_contains($o, '<aside class="side">') && str_contains($o, '<p class="eyebrow">Personal</p><h1>Meine Zeit</h1>'), 'Startseite im Rahmen: ' . substr($o, 0, 300));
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
// Neues Gespräch: erst Vorlage wählen, dann Formular mit Leitfragen – nie das Formular „Neue Akte“
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'erika', '', 'admin');
check(str_contains($o, 'reiter=gespraeche&amp;vorlage=wahl') && !str_contains($o, 'reiter=gespraeche&amp;neu=1'), 'Knopf „Neues Gespräch“ führt zur Vorlagenwahl');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche&vorlage=wahl', 'erika', '', 'admin');
check(str_contains($o, 'Vorlage wählen') && str_contains($o, 'vorlage=probezeit') && str_contains($o, 'vorlage=kritik') && substr_count($o, 'class="pe-vorlage"') === 8, 'Vorlagenwahl zeigt alle Gesprächsarten');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche&vorlage=probezeit', 'erika', '', 'admin');
check(str_contains($o, 'Neues Gespräch: Probezeitgespräch') && str_contains($o, 'Stand der Einarbeitung') && str_contains($o, 'value="gespraech-speichern"') && str_contains($o, 'value="probezeit" selected'), 'Vorlage füllt Art und Leitfragen');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=gespraeche&vorlage=jahr', 'erika', '', 'admin'), 'name="naechstes" value="' . $tag('+12 months') . '"'), 'Jahresgespräch schlägt das nächste in zwölf Monaten vor');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche&neu=1', 'erika', '', 'admin');
check(!str_contains($o, 'value="ma-speichern"') || str_contains($o, 'name="id" value="1"'), 'neu=1 in einer Akte öffnet keine neue Akte');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=gespraeche&vorlage=gibtsnicht', 'erika', '', 'admin'), 'Vorlage wählen'), 'Unbekannte Vorlage zeigt die Auswahl');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=gespraeche&vorlage=jahr', 'ben', 'eigenes,akte,fortbildungen'), 'gespraech-speichern'), 'Vorlagen nur mit dem Recht „gespraeche“');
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

// ---- Zeiterfassung ----------------------------------------------------------------------------------------------------------
$zeit = static fn(string $wann): int => (new DateTime($wann, new DateTimeZone('Europe/Berlin')))->getTimestamp();
$GLOBALS['jetzt'] = $zeit('2026-12-01 07:58:20');
$json = static fn(string $o): array => (array)json_decode(trim(explode("\n#CODE", $o)[0]), true);
$marke = hash_hmac('sha256', 'praxisherz-personal-stempeln', str_repeat('b', 64));
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, '<h1>Meine Zeit</h1>') && str_contains($o, 'pe-uhr aus') && str_contains($o, 'nicht eingestempelt') && str_contains($o, 'name="art" value="kommt"') && !str_contains($o, 'value="geht"'), 'Stempeluhr: nur Kommen');
check(!str_contains($o, ' style="') && !str_contains($o, 'href="/personal/terminal"'), 'keine Inline-Stile, kein Terminal für die MFA');
// Hinweis-Antwort mit dem Stand für die Nachfrage der Basis
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(($h['stempel'] ?? null) === ['stand' => 'aus', 'seit' => '', 'fragen_an' => true, 'fragen_ab' => true, 'ziel' => '/personal/stempeln', 'marke' => $marke], 'Hinweise mit Stempelstand: ' . json_encode($h['stempel'] ?? null));
check(!isset($json(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'))['stempel']), 'ohne verknüpfte Akte kein Stempelstand');
// Stempeln aus der Nachfrage: nur mit der Marke, nur von dieser Seite, nur Kommen und Gehen
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes'), '#CODE=405'), 'Stempeln nur per POST');
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, [], '{"art":"kommt"}'), '#CODE=403'), 'Stempeln ohne Marke');
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => str_repeat('b', 64)], '{"art":"kommt"}'), '#CODE=403'), 'die CSRF-Marke allein reicht nicht');
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke, 'HTTP_SEC_FETCH_SITE' => 'cross-site'], '{"art":"kommt"}'), '#CODE=403'), 'Stempeln von fremder Seite');
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], '{"art":"pause"}'), '#CODE=422'), 'Nachfrage stempelt keine Pause');
check(str_contains(aufruf($dir, '/personal/stempeln', 'erika', '', 'admin', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], '{"art":"kommt"}'), '#CODE=422'), 'ohne Akte kein Stempeln');
check((int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 0, 'noch nichts gestempelt');
$a = $json(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], '{"art":"kommt"}'));
check($a === ['ok' => true, 'stand' => 'an', 'text' => 'Kommen um 07:58 Uhr gestempelt.'], 'Kommen aus der Nachfrage: ' . json_encode($a));
check(db($dir)->query('SELECT quelle, kommt FROM zeiten')->fetch() === ['quelle' => 'anmeldung', 'kommt' => $zeit('2026-12-01 07:58:00')], 'Quelle „Anmeldung“, volle Minute');
check(str_contains(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], '{"art":"kommt"}'), 'schon eingestempelt'), 'kein zweites Kommen');
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check($h['stempel']['stand'] === 'an' && $h['stempel']['seit'] === '07:58', 'Stand nach dem Kommen');
// Stempeluhr per Klick
$GLOBALS['jetzt'] = $zeit('2026-12-01 12:00:00');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'pe-uhr an') && str_contains($o, 'seit 07:58 Uhr') && str_contains($o, 'value="geht"') && str_contains($o, 'value="pause"') && str_contains($o, '4:02 Std.') && str_contains($o, 'von 30:00 Std.'), 'eingestempelt: Heute und Woche mit Soll');
check(str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', ['aktion' => 'stempeln', 'art' => 'pause']), '#CODE=403'), 'Stempeln ohne CSRF');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'stempeln', 'art' => 'pause']));
check(str_contains(ort($o), 'info=Pause') && str_contains(ort($o), '#uhr'), 'Pause gestempelt: ' . ort($o));
$o = aufruf($dir, ort($o), 'anna', 'eigenes');
check(str_contains($o, 'role="status">Pause ab 12:00 Uhr.') && str_contains($o, 'pe-uhr pause') && str_contains($o, 'Pause beenden'), 'Meldung und Stand „Pause“');
check(!str_contains(aufruf($dir, '/personal/?info=Boese&si=' . str_repeat('0', 32), 'anna', 'eigenes'), 'Boese'), 'Meldung ohne Unterschrift wird nicht gezeigt');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'stempeln', 'art' => 'kommt']));
check(str_contains(ort($o), 'fehler=') && str_contains(aufruf($dir, ort($o), 'anna', 'eigenes'), 'schon eingestempelt'), 'falsche Reihenfolge wird gemeldet');
$GLOBALS['jetzt'] = $zeit('2026-12-01 12:20:00');
aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'stempeln', 'art' => 'weiter']));
$GLOBALS['jetzt'] = $zeit('2026-12-01 17:45:00');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'Nach 10 Stunden ist Schluss') || str_contains($o, 'fehlt noch Pause'), 'Warnung bei langer Arbeitszeit oder fehlender Pause');
check(str_contains($o, 'Ihnen fehlt noch Pause') && str_contains($o, '45 Minuten (bisher 20)'), 'Pausenwarnung nennt die Minuten');
// Abmelden über die Nachfrage
$a = $json(aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], '{"art":"geht"}'));
check($a['ok'] === true && $a['stand'] === 'aus' && db($dir)->query('SELECT quelle_geht FROM zeiten')->fetchColumn() === 'abmeldung', 'Gehen aus der Nachfrage');
$GLOBALS['jetzt'] = $zeit('2026-12-02 09:00:00');
$o = aufruf($dir, '/personal/?monat=2026-12', 'anna', 'eigenes');
check(str_contains($o, '07:58 – 17:45') && str_contains($o, 'Pause ergänzt: 25 Min.') && str_contains($o, '<strong>9:02</strong>') && str_contains($o, 'über 8 Stunden') && str_contains($o, 'Summe Dezember 2026'), 'Monatsliste: Pflichtpause ergänzt und markiert');
check(str_contains($o, '?monat=2026-12&z=1') || str_contains($o, 'z=1&amp;monat=2026-12') || str_contains($o, 'z=1'), 'Stift zum Ändern');
// Korrektur: eigene mit Grund; fremde nur mit Recht
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes');
check(str_contains($o, 'id="zeit-form"') && str_contains($o, 'name="grund"') && str_contains($o, 'value="07:58"') && str_contains($o, 'value="12:00-12:20"') && !str_contains($o, 'name="pause_frei"') && str_contains($o, 'Nachfrage bei der Anmeldung'), 'Formular zum Ändern mit Urfassung');
$aendern = ['aktion' => 'zeit-aendern', 'id' => '1', 'ma' => '1', 'kommt' => '07:58', 'geht' => '17:45', 'pausen' => '12:00-12:45'];
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes', 'mitarbeiter', $post($aendern));
check(str_contains(ort($o), 'fehler=') && str_contains(ort($o), 'z=1') && str_contains(aufruf($dir, ort($o), 'anna', 'eigenes'), 'Grund angeben'), 'ohne Grund keine Korrektur');
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'ben', 'eigenes', 'mitarbeiter', $post($aendern + ['grund' => 'Test']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT geaendert FROM zeiten WHERE id = 1')->fetchColumn() === 0, 'fremden Eintrag ändern abgelehnt');
check(!str_contains(aufruf($dir, '/personal/?monat=2026-12&z=1', 'ben', 'eigenes'), 'id="zeit-form"'), 'fremdes Formular wird nicht gezeigt');
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes', 'mitarbeiter', $post($aendern + ['grund' => 'Pause <b>vergessen</b>', 'pause_frei' => '1']));
check(ort($o) === '/personal/?monat=2026-12&ok=zeit#zeiten', 'Korrektur gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/?monat=2026-12&ok=zeit', 'anna', 'eigenes');
check(str_contains($o, 'Zeit gespeichert.') && str_contains($o, '<strong>9:02</strong>') && !str_contains($o, 'Pause ergänzt') && str_contains($o, 'Änderungen in diesem Monat (1)') && str_contains($o, 'Pause &lt;b&gt;vergessen&lt;/b&gt;') && !str_contains($o, '<b>vergessen'), 'geändert, Protokoll sichtbar, HTML maskiert');
check((int)db($dir)->query('SELECT pause_frei FROM zeiten WHERE id = 1')->fetchColumn() === 0, '„nicht ergänzen“ nur mit dem Recht „zeiten“');
// Nachtragen und Streichen
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes');
check(str_contains($o, 'Arbeitszeit nachtragen') && str_contains($o, 'name="tag"'), 'Formular zum Nachtragen');
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '2', 'tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Test']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 1, 'Nachtrag für andere abgelehnt');
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Fortbildung außer Haus']));
check(str_contains(ort($o), 'ok=zeit-neu') && !str_contains(ort($o), 'nachtrag=') && str_contains(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes'), 'nachgetragen'), 'nachgetragen: ' . ort($o));
$o = aufruf($dir, '/personal/?monat=2026-11&z=2', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-loeschen', 'id' => '2', 'ma' => '1', 'grund' => 'falscher Tag']));
check(str_contains(ort($o), 'ok=zeit-weg') && (int)db($dir)->query('SELECT geloescht FROM zeiten WHERE id = 2')->fetchColumn() === 1, 'gestrichen');
check(str_contains(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes'), 'keine Arbeitszeit erfasst'), 'gestrichener Eintrag zählt nicht mehr');
// Praxisleitung: Übersicht, Reiter der Akte, „nicht ergänzen“, Chip
check(!str_contains(aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,akte'), 'Diese Woche'), 'Zeiten des Teams nur mit dem Recht „zeiten“');
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Diese Woche') && str_contains($o, 'Anna Muster') && str_contains($o, '9:02') && str_contains($o, 'zeiten.csv?monat=2026-12'), 'Übersicht der Zeiten');
check(!str_contains($o, 'Gehalt und Kosten') && !str_contains($o, '€'), 'mit „zeiten“ allein kein Gehalt');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12&z=1', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'name="pause_frei"') && str_contains($o, 'Chip für das Terminal') && str_contains($o, 'Nimmt an der Zeiterfassung teil') && !str_contains($o, 'Vertrag und Gehalt'), 'Reiter „Zeiten“ der Akte');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12&z=1', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-aendern', 'id' => '1', 'ma' => '1', 'kommt' => '07:58', 'geht' => '17:45', 'pausen' => '', 'grund' => 'Notfall', 'pause_frei' => '1']));
check(ort($o) === '/personal/team?id=1&reiter=zeiten&monat=2026-12&ok=zeit#zeiten' && str_contains(aufruf($dir, ort($o), 'ben', 'eigenes,zeiten'), 'ohne Pflichtpause'), 'Leitung: ohne Pflichtpause: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'anna', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '0004711']));
check(str_contains(ort($o), 'fehler=') && db($dir)->query('SELECT chip FROM mitarbeiter WHERE id = 1')->fetchColumn() === '', 'Chip zuordnen nur mit dem Recht „zeiten“');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '0004711']));
check(str_contains(ort($o), 'ok=zeit-akte') && strlen((string)db($dir)->query('SELECT chip FROM mitarbeiter WHERE id = 1')->fetchColumn()) === 64, 'Chip zugeordnet (nur Prüfwert)');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten'), '0004711'), 'die Chip-Nummer steht nirgends');
// Terminal
check(str_contains(aufruf($dir, '/personal/terminal', 'anna', 'eigenes'), '#CODE=403'), 'Terminal nur mit Recht');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal');
check(str_contains($o, '#CODE=200') && str_contains($o, 'data-pe-chip') && str_contains($o, 'Stempel-Terminal') && !str_contains($o, 'href="/personal/team"'), 'Terminalseite');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '9999999']));
check(str_contains(aufruf($dir, ort($o), 'ben', 'terminal'), 'Chip nicht erkannt.'), 'fremder Chip');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '0004711']));
check(str_contains(aufruf($dir, ort($o), 'ben', 'terminal'), 'Guten Tag, Anna. Kommen um 09:00 Uhr gestempelt.'), 'Chip stempelt Kommen: ' . ort($o));
check(str_contains(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '0004711']))), 'fehler='), 'Chip-Aktion ohne Terminal-Recht');
// Abmeldung vergessen: Hinweis für die Person und für die Leitung
$GLOBALS['jetzt'] = $zeit('2026-12-04 08:00:00');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'Am 02.12.2026 fehlt Ihre Abmeldung') && str_contains($o, 'Jetzt nachtragen') && str_contains($o, 'pe-uhr aus'), 'Abmeldung fehlt: Hinweis an der Stempeluhr');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check($h[0]['titel'] === 'Abmeldung fehlt' && $h[0]['stufe'] === 'err', 'Hinweis „Abmeldung fehlt“');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes,zeiten'));
check(count(array_filter($h, fn($x) => $x['titel'] === 'Bei 1 Person fehlt eine Abmeldung' && $x['link'] === '/personal/team?ansicht=zeiten')) === 1, 'Hinweis für die Leitung');
check(str_contains(aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten'), 'Abmeldung fehlt'), 'Übersicht zeigt die fehlende Abmeldung');
// Auswertung als Tabelle
$o = aufruf($dir, '/personal/zeiten.csv?monat=2026-12&ma=1', 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, '"Anna Muster <b>";"01.12.2026";"Di";"07:58";"17:45"') && str_contains($o, 'Abmeldung fehlt'), 'eigene Zeiten als CSV');
check(str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12', 'anna', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12&ma=2', 'anna', 'eigenes'), '#CODE=403'), 'fremde Zeiten nicht als CSV');
check(str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12', 'ben', 'eigenes,zeiten'), '"Summe Dezember 2026"'), 'alle Zeiten mit dem Recht „zeiten“');
// Einstellungen: Umkleidezeit, ausschalten
check(!str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte'), 'id="zeit"'), 'Einstellungen der Zeiterfassung nur mit Recht');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'id="zeit"') && str_contains($o, 'name="zeit_um_kommt"') && str_contains($o, 'Chip-Leser') && !str_contains($o, 'id="tarif"'), 'Einstellungen der Zeiterfassung');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_um_kommt' => '5', 'zeit_um_geht' => '5']));
check(str_contains(ort($o), 'fehler='), 'Einstellungen speichern nur mit Recht');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '5', 'zeit_um_geht' => '5']));
check(ort($o) === '/personal/einstellungen?ok=zeit-einst#zeit' && str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), '5 Min. beim Kommen, 5 Min. beim Gehen'), 'Umkleidezeit gespeichert und an der Stempeluhr genannt');
check($json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'))['stempel']['fragen_an'] === false, 'Nachfragen ausgeschaltet');
aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']));
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, '<h1>Mein Bereich</h1>') && !str_contains($o, 'pe-uhr') && !str_contains($o, 'Meine Zeiten'), 'ausgeschaltet: Startseite wie bisher');
check(!isset($json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'))['stempel']) && hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')) !== null, 'ausgeschaltet: kein Stempelstand');
aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_selbst' => '1', 'zeit_fragen_an' => '1', 'zeit_fragen_ab' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']));

// ---- Urlaub, Abwesenheiten und Stundenkonto (heute: Freitag, 04.12.2026; Anna arbeitet Mo–Do, 24 Urlaubstage) ----------------
file_put_contents("$dir/verbindungen/personal.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => false, 'mail' => true, 'praxis' => 'Praxis Dr. med. Erika Beispiel'],
    'zeiten' => ['format' => 1, 'ereignisse' => [['id' => 'f-1', 'art' => 'feiertag', 'titel' => 'Heilige Drei Könige', 'von' => '2027-01-06', 'bis' => '2027-01-06'],
        ['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-01-25', 'bis' => '2027-01-29', 'stunden' => []]]]]));
$o = aufruf($dir, '/personal/urlaub', 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Urlaub</h1>') && str_contains($o, 'href="/personal/urlaub" aria-current="page"') && str_contains($o, 'Team im Dezember 2026') && str_contains($o, 'Urlaub beantragen'), 'Urlaubsseite: ' . substr($o, 0, 200));
check(str_contains($o, 'Anspruch 2026') && str_contains($o, '<strong>24</strong>') && !str_contains($o, 'Offene Anträge') && !str_contains($o, 'ansicht=antraege') && !str_contains($o, 'ansicht=konto') && !str_contains($o, ' style="'), 'MFA: eigenes Konto, keine Leitungsteile, kein Stundenkonto ohne Stichtag');
check((int)db($dir)->query("SELECT COUNT(*) FROM praxistage WHERE art = 'zu'")->fetchColumn() === 5 && (int)db($dir)->query("SELECT COUNT(*) FROM praxistage WHERE art = 'feiertag'")->fetchColumn() === 1, 'Feiertage und Schließtage der Basis gemerkt');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'Team im Januar 2027') && str_contains($o, 'title="Heilige Drei Könige"') && str_contains($o, 'class="zu" title="Praxis geschlossen"'), 'Plan zeigt Feiertag und Schließung');
$o = aufruf($dir, '/personal/urlaub?neu=1', 'anna', 'eigenes');
check(str_contains($o, 'value="urlaub-antrag"') && str_contains($o, '<option value="fortbildung"') && !str_contains($o, '<option value="krank"') && !str_contains($o, 'name="ma"') && !str_contains($o, '<option value="ausgleich"'), 'Antragsformular der MFA');
// Antrag: 11.–14.01.2027 (Mo–Do = 4 Tage), E-Mail an die Praxisleitung
$vorher = count(glob("$dir/ausgang/*.json") ?: []);
$o = aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-antrag', 'art' => 'urlaub', 'von' => '2027-01-11', 'bis' => '2027-01-17', 'notiz' => 'Winterurlaub']));
check(ort($o) === '/personal/urlaub?ok=urlaub-antrag', 'Antrag gestellt: ' . ort($o));
$neu = array_values(array_diff(glob("$dir/ausgang/*.json") ?: [], $auftraege));
check(count(glob("$dir/ausgang/*.json") ?: []) === $vorher + 1, 'E-Mail an die Praxisleitung abgelegt');
$mail = json_decode((string)file_get_contents(end($neu)), true);
check(str_contains($mail['text'], 'Anna Muster') && str_contains($mail['text'], '11.–17.01.2027') && str_contains($mail['text'], '4 Tage') && !str_contains($mail['text'], 'Winterurlaub'), 'E-Mail ohne Notiz: ' . $mail['text']);
check(str_contains(ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-antrag', 'art' => 'krank', 'von' => '2027-02-01']))), 'fehler='), 'krank nicht selbst');
check(str_contains(ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-antrag', 'art' => 'urlaub', 'von' => '2027-01-12', 'ma' => '2']))), 'fehler='), 'MFA beantragt nur für sich (Überschneidung mit dem eigenen Antrag)');
check((int)db($dir)->query('SELECT COUNT(*) FROM abwesenheiten WHERE mitarbeiter = 2')->fetchColumn() === 0, 'nichts für andere eingetragen');
foreach (['urlaub-entscheiden' => ['id' => '1', 'ja' => '1'], 'urlaub-loeschen' => ['id' => '1'], 'urlaub-jahr' => ['ma' => '1', 'jahr' => '2027', 'uebertrag' => '9'], 'konto-buchen' => ['ma' => '1', 'stunden' => '50', 'grund' => 'x'], 'urlaub-einst' => ['urlaub_mindest' => '1']] as $akt => $d) {
    check(str_contains(ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => $akt] + $d))), 'fehler='), "$akt nur mit Recht");
}
check(db($dir)->query('SELECT status FROM abwesenheiten WHERE id = 1')->fetchColumn() === 'beantragt' && (int)db($dir)->query('SELECT COUNT(*) FROM urlaub_jahr')->fetchColumn() === 0, 'ohne Recht nichts geändert');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'class="a" title="Urlaub (beantragt)"') && str_contains($o, 'value="urlaub-zurueck"') && str_contains($o, '11.–17.01.2027') && str_contains($o, 'tag warn">beantragt'), 'eigener Antrag in Plan und Liste');
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=antraege', 'anna', 'eigenes'), 'Team im Dezember') && str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&ma=2', 'anna', 'eigenes'), 'Mein Jahr 2026'), 'Leitungsansichten und fremde Jahre nicht für die MFA');
// Praxisleitung: Zähler, Hinweis, Karte mit Besetzung, genehmigen
$o = aufruf($dir, '/personal/urlaub', 'erika', '', 'admin');
check(str_contains($o, 'Urlaub<span class="zaehler">1</span>') && str_contains($o, 'Offene Anträge') && str_contains($o, 'pe-antrag') && str_contains($o, 'sonst niemand weg') && str_contains($o, 'value="urlaub-entscheiden"') && !str_contains($o, 'Winterurlaub&'), 'Praxisleitung sieht den Antrag');
check(str_contains($o, '„Winterurlaub“'), 'Notiz am Antrag');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'));
check(count(array_filter($h, fn($x) => $x['titel'] === '1 Urlaubsantrag offen' && $x['link'] === '/personal/urlaub?ansicht=antraege')) === 1, 'Hinweis für die Praxisleitung');
$o = aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin', $post(['aktion' => 'urlaub-entscheiden', 'id' => '1', 'ja' => '1', 'antwort' => 'Gute Erholung']));
check(ort($o) === '/personal/urlaub?ansicht=antraege&ok=urlaub-ja' && db($dir)->query('SELECT status FROM abwesenheiten WHERE id = 1')->fetchColumn() === 'genehmigt', 'genehmigt');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(count(array_filter($h, fn($x) => $x['titel'] === 'Urlaub genehmigt' && $x['text'] === '11.–17.01.2027')) === 1, 'Hinweis für die Antragstellerin');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'Urlaub 11.–17.01.2027 wurde genehmigt von Dr. med. Erika Beispiel: Gute Erholung') && str_contains($o, 'class="u" title="Urlaub"') && !str_contains($o, 'value="urlaub-zurueck"'), 'Entscheidung einmal auf der Seite');
check(!str_contains(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes'), 'wurde genehmigt') && count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), fn($x) => $x['titel'] === 'Urlaub genehmigt')) === 0, 'danach nicht mehr');
// Praxisleitung trägt krank ein: andere sehen nur „abwesend“
$o = aufruf($dir, '/personal/urlaub?neu=1&ansicht=antraege', 'erika', '', 'admin');
check(str_contains($o, '<option value="krank"') && str_contains($o, 'name="ma"') && str_contains($o, 'Ben Beispiel'), 'Formular der Praxisleitung');
$o = aufruf($dir, '/personal/urlaub', 'erika', '', 'admin', $post(['aktion' => 'urlaub-antrag', 'ma' => '2', 'art' => 'krank', 'von' => '2027-01-04', 'bis' => '2027-01-05', 'notiz' => 'Diagnose geheim']));
check(ort($o) === '/personal/urlaub?ok=urlaub-ein' && db($dir)->query('SELECT status || notiz FROM abwesenheiten WHERE id = 2')->fetchColumn() === 'genehmigt', 'krank eingetragen, ohne Grund');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'class="x" title="abwesend"') && !str_contains($o, 'title="Krank"') && !str_contains($o, 'Diagnose'), 'andere sehen nur „abwesend“');
check(str_contains(aufruf($dir, '/personal/urlaub?monat=2027-01', 'erika', '', 'admin'), 'class="k" title="Krank"'), 'Praxisleitung sieht „krank“');
// Mein Jahr: freie Tage als Link, Einträge, Konto anpassen nur mit Recht
$o = aufruf($dir, '/personal/urlaub?ansicht=jahr&jahr=2027', 'anna', 'eigenes');
check(str_contains($o, 'Mein Jahr 2027') && substr_count($o, 'class="pe-monat"') === 12 && str_contains($o, 'von=2027-02-01') && !str_contains($o, 'von=2027-01-12') && !str_contains($o, 'von=2027-01-06') && !str_contains($o, 'von=2027-02-05')
    && !str_contains($o, 'urlaub-jahr') && str_contains($o, 'Anspruch 2027'), 'Mein Jahr');
$o = aufruf($dir, '/personal/urlaub?ansicht=jahr&ma=1&jahr=2027', 'erika', '', 'admin');
check(str_contains($o, 'Anna Muster &lt;b&gt; · 2027') && str_contains($o, 'value="urlaub-jahr"') && str_contains($o, 'value="urlaub-loeschen"'), 'Praxisleitung: Jahr einer Person mit Konto und Streichen');
$o = aufruf($dir, '/personal/urlaub?ansicht=jahr&ma=1&jahr=2027', 'erika', '', 'admin', $post(['aktion' => 'urlaub-jahr', 'ma' => '1', 'jahr' => '2027', 'uebertrag' => '3', 'zusatz' => '', 'notiz' => '']));
check(str_contains(ort($o), 'ok=urlaub-jahr') && str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&jahr=2027', 'anna', 'eigenes'), 'Rest aus 2026</small><strong>3</strong>'), 'Rest aus dem Vorjahr festgelegt');
$o = aufruf($dir, '/personal/urlaub?ansicht=team&jahr=2027', 'erika', '', 'admin');
check(str_contains($o, 'Urlaubskonten 2027') && str_contains($o, 'Anna Muster') && str_contains($o, '<strong>23</strong>') && !str_contains($o, 'Stundenkonto'), 'Übersicht: 24 + 3 − 4 = 23 frei, noch ohne Stundenkonto');
// Einstellungen und Stundenkonto
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'id="urlaub"') && str_contains($o, 'kommende Feiertage bekannt') && str_contains($o, 'name="konto_ab"'), 'Einstellungen für Urlaub');
check(!str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte'), 'id="urlaub"'), 'Einstellungen nur mit dem Recht');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-einst', 'urlaub_verfall' => '31.03.', 'urlaub_mindest' => '2', 'urlaub_mail' => '1', 'konto_ab' => '2026-12-01']));
check(ort($o) === '/personal/einstellungen?ok=urlaub-einst#urlaub', 'Einstellungen gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'erika', '', 'admin');
check(str_contains($o, 'class="knapp"') && str_contains($o, 'Mindestbesetzung'), 'Mindestbesetzung im Plan');
$o = aufruf($dir, '/personal/urlaub?ansicht=konto', 'anna', 'eigenes');
check(str_contains($o, 'Mein Stundenkonto') && str_contains($o, 'Dezember 2026') && str_contains($o, 'geführt seit 01.12.2026') && !str_contains($o, 'konto-buchen'), 'Stundenkonto der MFA: ' . substr(strip_tags($o), 0, 0));
$o = aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'erika', '', 'admin', $post(['aktion' => 'konto-buchen', 'ma' => '1', 'datum' => '2026-12-01', 'stunden' => '12:30', 'grund' => 'Startwert']));
check(str_contains(ort($o), 'ok=konto') && (int)db($dir)->query('SELECT minuten FROM konto_buchungen')->fetchColumn() === 750, 'Buchung der Praxisleitung');
$o = aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'erika', '', 'admin');
check(str_contains($o, 'Stundenkonto Anna Muster') && str_contains($o, 'Startwert') && str_contains($o, '+12:30') && str_contains($o, 'value="konto-buchung-loeschen"'), 'Konto einer Person für die Praxisleitung');
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=team', 'erika', '', 'admin'), 'Stundenkonto') && !str_contains(aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'ben', 'eigenes'), '+12:30'), 'Übersicht mit Stundenkonto; fremdes Konto nicht ohne Recht');
// Vertragsstand: Arbeitstage als Haken
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag&v=neu', 'erika', '', 'admin');
check(str_contains($o, 'name="wt[]" value="1" checked') && str_contains($o, 'name="wt[]" value="5">') && str_contains($o, '(Mo Di Mi Do)'), 'Arbeitstage im Vertragsstand');
// Streichen und zurückziehen
$o = aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-antrag', 'art' => 'urlaub', 'von' => '2027-03-01', 'halb' => 'vm']));
$aid = (int)db($dir)->query('SELECT MAX(id) FROM abwesenheiten')->fetchColumn();
check(str_contains(ort(aufruf($dir, '/personal/urlaub', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-zurueck', 'id' => (string)$aid]))), 'fehler='), 'fremden Antrag nicht zurückziehen');
check(ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-zurueck', 'id' => (string)$aid]))) === '/personal/urlaub?ok=urlaub-zurueck', 'eigenen Antrag zurückgezogen');
check(ort(aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin', $post(['aktion' => 'urlaub-loeschen', 'id' => '2']))) === '/personal/urlaub?ansicht=antraege&ok=urlaub-weg' && (int)db($dir)->query('SELECT COUNT(*) FROM abwesenheiten WHERE id = 2')->fetchColumn() === 0, 'gestrichen');
// Nur das Recht „urlaub“ (ohne Akte): Seite und Einstellungen ja, Team nein
$o = aufruf($dir, '/personal/urlaub', 'ben', 'urlaub');
check(str_contains($o, '#CODE=200') && str_contains($o, 'ansicht=antraege') && str_contains(aufruf($dir, '/personal/team', 'ben', 'urlaub'), '#CODE=403') && str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'urlaub'), 'id="urlaub"'), 'Recht „urlaub“ allein');
unset($GLOBALS['jetzt']);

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
