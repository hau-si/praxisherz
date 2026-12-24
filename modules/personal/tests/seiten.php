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
const ALLE = 'eigenes,akte,gehalt,gespraeche,fortbildungen,zeiten,terminal,urlaub,dienstplan';

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/personal', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    if ($roh !== null) $server['CONTENT_LENGTH'] = (string)strlen($roh);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';'
        . ' $GLOBALS["pe_test_modul"] = new PraxisherzModul("personal", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["pe_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_PERSONAL_AUSTAUSCH' => "$dir/austausch", 'PRAXISHERZ_PERSONAL_AUSTAUSCH_HOMEPAGE' => "$dir/homepage_personal", 'PATH' => '/usr/bin:/bin'] + (isset($GLOBALS['jetzt']) ? ['PRAXISHERZ_PERSONAL_JETZT' => (string)$GLOBALS['jetzt']] : []);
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
/** Weiterleitungsziel ohne die Kennung für „Rückgängig“ */
function ortR(string $o): string { return preg_replace('/&rueck=[0-9a-f]{16}(?=$|&|#)/', '', ort($o), 1, $n) . ($n === 1 ? '' : ' (ohne Rückgängig)'); }
function hinweise(string $o): array { return json_decode(trim(explode("\n#CODE", $o)[0]), true)['hinweise'] ?? []; }
function ort(string $o): string { return preg_match('/#ORT=(\S*)/', $o, $m) ? $m[1] : ''; }
$post = static fn(array $d) => $d + ['praxisherz-csrf' => str_repeat('b', 64)];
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
check(str_contains($o, '<strong>Ohne Gewähr.</strong> Der Rechner ist nur eine Hilfe'), 'Rechner ohne Hinweis „ohne Gewähr“');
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
$auf = (int)strpos($o, '<details class="how pe-mein-gehalt" id="mein-gehalt"><summary>Mein Gehalt anzeigen</summary>');
check($auf > 0 && (int)strpos($o, 'Monatsgehalt brutto') > $auf && substr_count($o, 'Monatsgehalt brutto') === 1, 'Mein Bereich: Gehalt nur eingeklappt');
check(str_contains($o, 'Mein Vertrag') && str_contains($o, '30 Std. / Woche') && str_contains($o, '24 Urlaubstage') && !str_contains($o, 'Streng vertraulicher') && !str_contains($o, 'Ben Beispiel'), 'Mein Bereich: eigener Vertrag, nichts Fremdes');
check(str_contains($o, 'Mitarbeitergespräch'), 'Mein Bereich: Termin des nächsten Gesprächs');
check(str_contains(aufruf($dir, '/personal/team?id=1', 'anna', 'eigenes'), '#CODE=403'), 'die eigene Akte ist für die MFA nicht über „Team“ erreichbar');

// Fortbildungen
$arten = db($dir)->query('SELECT id, name, monate FROM arten')->fetchAll();
$naepa = (int)array_values(array_filter($arten, fn($a) => str_contains($a['name'], 'NäPA')))[0]['id'];
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-eintragen', 'ma' => '1', 'art' => (string)$naepa, 'datum' => $tag('-37 months'), 'stunden' => '16']));
check(preg_match('#^/personal/team\?id=1&reiter=fortbildungen&neu=([0-9]+)&ok=nachweis\#neu$#', ort($o), $mm) === 1, 'Fortbildung eingetragen (Recht „fortbildungen“ genügt), danach PDF dazulegen: ' . ort($o));
$nwid = (int)$mm[1];
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'NäPA') && str_contains($o, 'tag err') && !str_contains($o, 'name="vorname"'), 'Auffrischung überfällig; ohne „akte“ keine Stammdaten');
check(str_contains($o, 'href="/personal/team?id=1&amp;reiter=fortbildungen&amp;art=' . $naepa . '#eintragen"') && str_contains($o, 'href="/personal/team?id=1&amp;reiter=fortbildungen&amp;neu=' . $nwid . '#neu"')
    && str_contains($o, 'id="eintragen"') && !str_contains($o, 'id="neu"'), 'Stand-Liste verweist auf „Eintragen“, Zeile auf „PDF dazulegen“');
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&art=' . $naepa, 'ben', 'eigenes,fortbildungen');
check(str_contains($o, '<option value="' . $naepa . '" selected>'), 'Art aus dem Link vorgewählt');
// PDF zum Eintrag: Recht „fortbildungen“ genügt, mehrere Dateien, erscheinen in der Zeile und unter Dokumente
$pdfNw = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$kopfNw = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_PERSONAL_DATEI' => rawurlencode('Zertifikat NäPA.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'zertifikat'];
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&neu=' . $nwid, 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'id="neu"') && str_contains($o, 'data-hochladen="/personal/hochladen?ma=1&amp;nachweis=' . $nwid . '"') && str_contains($o, 'data-kategorie="pe-kat-nw"') && str_contains($o, 'multiple'), 'Ablagefeld zum neuen Eintrag');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&nachweis=' . $nwid, 'ben', 'eigenes,fortbildungen', 'mitarbeiter', null, $kopfNw, $pdfNw), '{"ok":true}'), 'PDF zum Eintrag mit dem Recht „fortbildungen“');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&nachweis=' . $nwid, 'ben', 'eigenes,fortbildungen', 'mitarbeiter', null, ['HTTP_X_PERSONAL_DATEI' => rawurlencode('Rechnung Akademie.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'rechnung'] + $kopfNw, $pdfNw . ' '), '{"ok":true}'), 'zweites PDF (Rechnung)');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=2&nachweis=' . $nwid, 'ben', 'eigenes,fortbildungen', 'mitarbeiter', null, $kopfNw, $pdfNw), '#CODE=422'), 'Eintrag muss zur Akte gehören');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&nachweis=9999', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', null, $kopfNw, $pdfNw), '#CODE=422'), 'unbekannter Eintrag');
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&neu=' . $nwid, 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'Zertifikat NäPA') && str_contains($o, 'Rechnung Akademie') && str_contains($o, 'href="/personal/dokument/1"') && str_contains($o, 'href="/personal/dokument/2"'), 'beide PDFs am Eintrag');
check(str_starts_with(aufruf($dir, '/personal/dokument/1', 'ben', 'eigenes,fortbildungen'), '%PDF-1.4') && str_starts_with(aufruf($dir, '/personal/dokument/2', 'anna', 'eigenes'), '%PDF-1.4'), 'PDF am Eintrag öffnen: Recht „fortbildungen“ oder die Person selbst');
check(str_contains(aufruf($dir, '/personal/dokument/1', 'carla', 'eigenes'), '#CODE=403'), 'eine andere Person nicht');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin');
check(str_contains($o, 'Rechnungen und Belege') && str_contains($o, '>zu NäPA') && str_contains($o, 'reiter=fortbildungen&amp;neu=' . $nwid . '#neu'), 'Dokumente zeigen den Bezug zur Fortbildung');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'NäPA') && str_contains($o, 'href="/personal/dokument/1"') && !str_contains($o, 'PDF dazulegen'), 'Mein Bereich zeigt die eigene Fortbildung mit PDF, ohne Aktionen');
// Eintrag löschen: PDFs bleiben unter Dokumente, ohne Bezug
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-loeschen', 'id' => (string)$nwid]));
check(str_contains(ort($o), 'ok=nachweis-weg') && str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'Zertifikat NäPA') && str_contains(aufruf($dir, '/personal/dokument/1', 'erika', '', 'admin'), '%PDF')
    && str_contains(aufruf($dir, '/personal/dokument/1', 'ben', 'eigenes,fortbildungen'), '#CODE=403'), 'Eintrag gelöscht: PDFs bleiben, aber nur noch mit Recht „akte“');
// Dokument nachträglich einem Eintrag zuordnen (Auswahl im Bearbeiten-Formular)
aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-eintragen', 'ma' => '1', 'art' => (string)$naepa, 'datum' => $tag('-2 months'), 'stunden' => '8', 'kosten' => '99']));
$nwid2 = (int)db($dir)->query('SELECT MAX(id) FROM nachweise')->fetchColumn();
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente&dok=1', 'erika', '', 'admin');
check(str_contains($o, 'name="nachweis"') && str_contains($o, '<option value="' . $nwid2 . '">NäPA') && str_contains($o, '<option value="0" selected>'), 'Bearbeiten-Formular bietet die Einträge an');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-aendern', 'id' => '1', 'ma' => '1', 'titel' => 'Zertifikat NäPA', 'kategorie' => 'zertifikat', 'nachweis' => (string)$nwid2]));
check(str_contains(ort($o), 'ok=dok-geaendert') && str_contains(aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&neu=' . $nwid2, 'ben', 'eigenes,fortbildungen'), 'href="/personal/dokument/1"') && str_starts_with(aufruf($dir, '/personal/dokument/1', 'ben', 'eigenes,fortbildungen'), '%PDF'), 'zugeordnet: PDF hängt am Eintrag');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-aendern', 'id' => '1', 'ma' => '1', 'titel' => 'Zertifikat NäPA', 'kategorie' => 'zertifikat', 'nachweis' => '9999']))), 'fehler='), 'unbekannter Eintrag abgelehnt');
// Eintrag ändern über den Stift
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'href="/personal/team?id=1&amp;reiter=fortbildungen&amp;nw=' . $nwid2 . '#nw"') && str_contains($o, 'Fortbildungsstunden ' . date('Y') . ': <strong>'), 'Stift je Zeile; Fortbildungsstunden des Jahres ohne Soll');
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&nw=' . $nwid2, 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'id="nw"') && str_contains($o, 'value="nachweis-aendern"') && str_contains($o, 'value="99"') && str_contains($o, 'value="8"') && str_contains($o, '„NäPA (Nicht-ärztliche Praxisassistenz) vom ' . date('d.m.Y', strtotime('-2 months')) . '“ ändern'), 'Formular zum Ändern ist vorbelegt');
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-aendern', 'id' => (string)$nwid2, 'art' => (string)$naepa, 'datum' => $tag('-2 months'), 'stunden' => '12', 'kosten' => '150', 'anbieter' => 'Akademie Beispiel']));
check(str_contains(ort($o), 'ok=nachweis-geaendert') && (float)db($dir)->query("SELECT stunden FROM nachweise WHERE id = $nwid2")->fetchColumn() === 12.0 && (int)db($dir)->query("SELECT kosten_cent FROM nachweise WHERE id = $nwid2")->fetchColumn() === 15000, 'Eintrag geändert');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-aendern', 'id' => (string)$nwid2, 'art' => (string)$naepa, 'datum' => '']))), 'nw=' . $nwid2 . '&fehler='), 'Fehler führt zurück ins Formular');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'carla', 'eigenes', 'mitarbeiter', $post(['aktion' => 'nachweis-aendern', 'id' => (string)$nwid2, 'art' => (string)$naepa, 'datum' => $tag('-1 month')]))), '#CODE=403') || (float)db($dir)->query("SELECT stunden FROM nachweise WHERE id = $nwid2")->fetchColumn() === 12.0, 'Ändern nur mit Recht');
// Soll je Jahr: Einstellung, Anzeige Ist/Soll in Akte und Mein Bereich
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'fortbildung-soll', 'soll' => '20']));
check(str_contains(ort($o), 'ok=fortbildung-soll') && str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'name="soll" value="20"'), 'Soll gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'Fortbildungsstunden ' . date('Y') . ': <span class="tag warn">12 von 20 Std.</span>') && str_contains($o, 'noch 8 Std. bis zum Soll'), 'Ist von Soll in der Akte');
check(str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), '12 von 20 Std.'), 'Ist von Soll in Mein Bereich');
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'fortbildung-soll', 'soll' => '5']))), '#CODE=403') || str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'name="soll" value="20"'), 'Soll nur mit Recht');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'fortbildung-soll', 'soll' => '0']));
// Fortbildung aus dem Urlaubsplan ohne Eintrag: Zeile mit Link, der Datum und Stunden vorbelegt
$montag = $tag('last monday');   // ein Arbeitstag mit Soll laut Vertrag
db($dir)->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, notiz, login, name, zeit) VALUES (1, 'fortbildung', '" . $montag . "', '" . $montag . "', 'genehmigt', 'Notfallkurs', 'erika', 'Erika', 1)");
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'Aus dem Urlaubsplan') && str_contains($o, 'Fortbildung laut Urlaubsplan') && str_contains($o, 'Notfallkurs') && preg_match('#href="/personal/team\?id=1&amp;reiter=fortbildungen&amp;datum=' . $montag . '&amp;stunden=([0-9]+(?:%2C[0-9]+)?)&amp;notiz=Notfallkurs\#eintragen"#', $o, $mm) === 1 && (float)str_replace('%2C', '.', $mm[1]) > 0, 'Fortbildung aus dem Urlaubsplan ohne Eintrag: ' . ($mm[1] ?? '?'));
$mm[1] = rawurldecode($mm[1] ?? '0');
$o = aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&datum=' . $montag . '&stunden=' . $mm[1] . '&notiz=Notfallkurs', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, 'name="datum" value="' . $montag . '"') && str_contains($o, 'name="stunden" value="' . $mm[1] . '"') && str_contains($o, 'name="notiz" value="Notfallkurs"'), 'Formular vorbelegt');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=fortbildungen&datum=gestern&stunden=abc', 'ben', 'eigenes,fortbildungen'), 'name="datum" value="' . date('Y-m-d') . '"'), 'ungültige Vorgaben verworfen');
aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-eintragen', 'ma' => '1', 'art' => (string)$naepa, 'datum' => $montag, 'stunden' => $mm[1]]));
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen'), 'Aus dem Urlaubsplan'), 'nach dem Eintrag verschwindet die Zeile');
db($dir)->exec("DELETE FROM abwesenheiten WHERE notiz = 'Notfallkurs'");
db($dir)->exec("DELETE FROM sqlite_sequence WHERE name = 'abwesenheiten'");   // die Urlaubstests rechnen mit der Kennung 1
db($dir)->exec("DELETE FROM nachweise WHERE id > $nwid2");
// Fortbildungskosten unter Gehalt und Kosten
$o = aufruf($dir, '/personal/team?ansicht=gehalt', 'erika', '', 'admin');
check(str_contains($o, 'Fortbildung ' . date('Y') . '</th>') && str_contains($o, 'Fortbildungen ' . date('Y')) && str_contains($o, '150,00 €'), 'Fortbildungskosten je Person und Summe');
// Dokumente: Suchfeld ab vier Dokumenten, Bezug im Titel
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'data-pe-doksuche'), 'kein Suchfeld bei wenigen Dokumenten');
foreach (['Zeugnis A', 'Zeugnis B'] as $zt) aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, ['HTTP_X_PERSONAL_DATEI' => rawurlencode($zt . '.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'zeugnis'] + $kopfNw, $pdfNw . $zt);
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin');
check(str_contains($o, 'data-pe-doksuche') && str_contains($o, 'placeholder="Dokument suchen"') && str_contains($o, 'data-titel="zertifikat näpa näpa (nicht-ärztliche praxisassistenz)"') && str_contains($o, 'data-titel="zeugnis a"'), 'Suchfeld und Suchtext je Dokument');
foreach (db($dir)->query("SELECT id FROM dokumente WHERE titel LIKE 'Zeugnis %'")->fetchAll(PDO::FETCH_COLUMN) as $zid) aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-loeschen', 'id' => (string)$zid]));
db($dir)->exec("DELETE FROM nachweise WHERE id = $nwid2");
foreach ([1, 2] as $wegId) aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-loeschen', 'id' => (string)$wegId]));
db($dir)->exec("DELETE FROM sqlite_sequence WHERE name = 'dokumente'");   // die späteren Dokument-Tests rechnen mit der Kennung 1
aufruf($dir, '/personal/team?id=1&reiter=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-eintragen', 'ma' => '1', 'art' => (string)$naepa, 'datum' => $tag('-37 months'), 'stunden' => '16']));

// Fristen
// Beginn der Berufsjahre: Rechner aus der Stufe und Tabelle der Abschnitte im Reiter Stammdaten
$o = aufruf($dir, '/personal/team?id=2&reiter=stamm', 'erika', '', 'admin');
check(str_contains($o, 'id="berufsjahre"') && str_contains($o, 'Stufe 7 (25.–28. Berufsjahr)') && str_contains($o, 'name="seit"') && str_contains($o, 'value="elternzeit"') && str_contains($o, 'Noch keine Abschnitte'), 'Rechner für die Berufsjahre in den Stammdaten');
$bjVorher = (string)db($dir)->query('SELECT berufsjahre_ab FROM mitarbeiter WHERE id = 2')->fetchColumn();
$o = aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'bj-stufe', 'ma' => '2', 'stufe' => '6', 'seit' => '2026-06-01']));
check(str_contains(ort($o), 'bj=1') && str_contains(urldecode(ort($o)), '01.06.2002') && db($dir)->query('SELECT berufsjahre_ab FROM mitarbeiter WHERE id = 2')->fetchColumn() === '2002-06-01', 'Stufe 7 seit 01.06.2026 → 01.06.2002 übernommen: ' . ort($o));
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'abschnitt-neu', 'ma' => '2', 'art' => 'beruf', 'von' => '2019-02-01', 'bis' => '2021-01-31']));
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'abschnitt-neu', 'ma' => '2', 'art' => 'elternzeit', 'von' => '2021-02-01', 'bis' => '2022-01-31', 'notiz' => 'Kind <b>']));
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'abschnitt-neu', 'ma' => '2', 'art' => 'beruf', 'von' => '2022-02-01']));
$o = aufruf($dir, '/personal/team?id=2&reiter=stamm&bj=1', 'erika', '', 'admin');
check(str_contains($o, 'table class="pe-wg"') && str_contains($o, 'Kind &lt;b&gt;') && str_contains($o, 'läuft noch') && str_contains($o, 'Hälfte') && str_contains($o, 'In die Stammdaten übernehmen') && str_contains($o, 'data-loeschen'), 'Tabelle der Abschnitte mit Ergebnis');
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'bj-werdegang', 'ma' => '2']));
$bj = (string)db($dir)->query('SELECT berufsjahre_ab FROM mitarbeiter WHERE id = 2')->fetchColumn();
check($bj > '2019-07-25' && $bj < '2019-08-10', 'Abschnitte übernommen: ein Jahr Elternzeit verschiebt um ein halbes Jahr: ' . $bj);
check(str_contains(aufruf($dir, '/personal/team?id=2&reiter=stamm', 'erika', '', 'admin'), 'steht so in den Stammdaten'), 'übernommener Beginn ist gekennzeichnet');
$wid = (string)db($dir)->query("SELECT id FROM werdegang WHERE art = 'elternzeit'")->fetchColumn();
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'abschnitt-loeschen', 'id' => $wid]));
check((int)db($dir)->query('SELECT COUNT(*) FROM werdegang')->fetchColumn() === 2, 'Abschnitt gelöscht');
aufruf($dir, '/personal/team?id=2', 'carla', 'eigenes', 'mitarbeiter', $post(['aktion' => 'abschnitt-neu', 'ma' => '2', 'art' => 'beruf', 'von' => '2001-01-01']));
check((int)db($dir)->query('SELECT COUNT(*) FROM werdegang')->fetchColumn() === 2, 'ohne Recht „akte“ kein Abschnitt');
db($dir)->prepare('UPDATE mitarbeiter SET berufsjahre_ab = ? WHERE id = 2')->execute([$bjVorher]);
db($dir)->exec('DELETE FROM werdegang');
aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'frist-neu', 'ma' => '2', 'titel' => 'Berufsschulzeugnis vorlegen', 'datum' => $tag('+5 days')]));
$o = aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin');
check(str_contains($o, '<h1>Fristen</h1>') && !str_contains($o, '>offen</span>'), 'Überschrift = geöffnete Ansicht; „fehlt“ steht nur einmal in der Zeile');
$o2 = aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin');
check(str_contains($o2, '<h1>Anträge</h1>') && str_contains($o2, 'title="Abwesenheit eintragen"') && substr_count($o2, 'class="button primary mit-icon" type="submit"') <= 1, 'Anträge: Plus am Kopf der Liste, höchstens ein grünes „Genehmigen“');
$o2 = aufruf($dir, '/personal/team?ansicht=lehrpraxis', 'erika', '', 'admin');
check(str_contains($o2, '<h1>Lehrpraxis</h1>') && substr_count($o2, 'title="Person eintragen"') === 1, 'Lehrpraxis: Plus an „Anfragen und Personen“');
check(str_contains($o, 'Berufsschulzeugnis vorlegen') && str_contains($o, 'Ende der Probezeit') && str_contains($o, 'Als erledigt abhaken') && str_contains($o, 'NäPA') && str_contains($o, 'class="zaehler"'), 'Fristenliste mit Zähler');
check(str_contains($o, 'reiter=fortbildungen&amp;art=' . $naepa . '#eintragen" title="Eintragen"'), 'Fristenliste: offene Fortbildung verweist auf „Eintragen“');
check(str_contains($o, 'reiter=gespraeche&amp;vorlage=wahl" title="Gespräch eintragen"') && str_contains($o, 'reiter=stamm#stammdaten" title="Stammdaten ändern"'), 'Fristenliste: Gespräch und Probezeit mit direktem Sprung');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=vertrag&neu=1', 'erika', '', 'admin'), '<details class="fold" id="stand" open>') && !str_contains(aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin'), 'id="stand" open'), 'Neuer Vertragsstand über ?neu=1 aufgeklappt');
$o = aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin', $post(['aktion' => 'frist-erledigt', 'id' => '1']));
check(str_contains(ort($o), 'ok=frist-weg') && !str_contains(aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin'), 'Berufsschulzeugnis vorlegen'), 'Frist abgehakt');

// Hinweise für die Startseite der Basis
$h = hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'));
check(count($h) === 1 && $h[0]['stufe'] === 'err' && $h[0]['zahl'] >= 2 && $h[0]['link'] === '/personal/team?ansicht=fristen' && str_contains($h[0]['titel'], 'überfällig')
    && !preg_match('/Anna|Ben |Probezeit|Gespräch|vorlegen|Auffrischung/u', $h[0]['titel'] . $h[0]['text']), 'Hinweis der Leitung ohne Namen und Art der Frist: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(count($h) === 1 && $h[0]['link'] === '/personal/' && !str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), '€'), 'Hinweis für die MFA: nur Eigenes');
check(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes')) === [] || count(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes'))) <= 1, 'Hinweise für Ben');
check(str_contains(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', $post([])), '#CODE=405'), 'Hinweise nur per GET');

// Dokumente: roh hochladen, öffnen, löschen
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_PERSONAL_DATEI' => rawurlencode('Arbeitsvertrag Müller.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'vertrag'];
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'] + $kopf, $pdf), '#CODE=403'), 'Hochladen ohne CSRF');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'ben', 'eigenes,gehalt,fortbildungen', 'mitarbeiter', null, $kopf, $pdf), '#CODE=403'), 'Hochladen nur mit dem Recht „akte“');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, $kopf, '<html>kein PDF</html>'), '#CODE=422'), 'nur PDF');
$o = aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, $kopf, $pdf);
check(str_contains($o, '{"ok":true}') && str_contains($o, '#CODE=200'), 'PDF abgelegt: ' . $o);
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin');
check(str_contains($o, 'Arbeitsvertrag Müller') && str_contains($o, 'href="/personal/dokument/1"') && str_contains($o, 'data-hochladen="/personal/hochladen?ma=1"') && str_contains($o, 'data-loeschen="Dokument löschen?"'), 'Reiter Dokumente');
check(str_starts_with(aufruf($dir, '/personal/dokument/1', 'erika', '', 'admin'), '%PDF-1.4'), 'Dokument öffnen');
check(str_contains(aufruf($dir, '/personal/dokument/1', 'ben', 'eigenes,gehalt,gespraeche,fortbildungen'), '#CODE=403') && str_contains(aufruf($dir, '/personal/dokument/1', 'anna', 'eigenes'), '#CODE=403'), 'Dokument nur mit dem Recht „akte“');
check(str_contains(aufruf($dir, '/personal/dokument/99', 'erika', '', 'admin'), '#CODE=404'), 'unbekanntes Dokument');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'href="/personal/team?id=1&amp;reiter=dokumente&amp;dok=1#dok1"'), 'Stift zum Umbenennen');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente&dok=1', 'erika', '', 'admin');
check(str_contains($o, 'value="dokument-aendern"') && str_contains($o, 'name="titel" value="Arbeitsvertrag Müller"') && str_contains($o, '<option value="vertrag" selected>'), 'Formular Umbenennen');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'dokument-aendern', 'id' => '1', 'ma' => '1', 'titel' => 'X', 'kategorie' => 'sonst']));
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'Arbeitsvertrag Müller'), 'Umbenennen nur mit Recht „akte“');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-aendern', 'id' => '1', 'ma' => '1', 'titel' => 'Arbeitsvertrag mit Nachtrag', 'kategorie' => 'sonst']));
check(str_contains($o, 'ok=dok-geaendert'), 'Umbenannt: ' . substr($o, -100));
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente&ok=dok-geaendert', 'erika', '', 'admin');
check(str_contains($o, 'Dokument geändert.') && str_contains($o, 'Arbeitsvertrag mit Nachtrag') && str_contains($o, '<h3 class="pe-dok-kat">Sonstiges</h3>'), 'neuer Titel und neue Art');
$o = aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-aendern', 'id' => '1', 'ma' => '1', 'titel' => '', 'kategorie' => 'sonst']));
check(str_contains($o, 'dok=1') && str_contains($o, 'fehler='), 'leerer Titel: Fehler, Formular bleibt offen');
$o = aufruf($dir, '/personal/team?id=1&reiter=verlauf', 'erika', '', 'admin');
check(str_contains($o, 'geöffnet') && str_contains($o, 'Akte angelegt') && !str_contains($o, 'Streng vertraulicher'), 'Verlauf nennt Zugriffe, keine Inhalte');
aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-loeschen', 'id' => '1']));
check(glob("$dir/daten/dokumente/*.pdf") === [], 'Dokument samt Datei gelöscht');

// Einstellungen
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'data-einst') && str_contains($o, 'id="tarif"') && str_contains($o, 'id="rechner"') && str_contains($o, 'id="arten"') && str_contains($o, 'id="erinnerungen"') && str_contains($o, '2.939,59') && !str_contains($o, ' style="'), 'Einstellungen mit Tarif, Rechner, Arten, Erinnerungen');
// Schalter je Art von Fortbildung und Nachweis
check(str_contains($o, 'name="aktion" value="art-aktiv"') && str_contains($o, 'role="switch"'), 'Arten mit Schalter in der Liste');
$artId = (int)db($dir)->query("SELECT id FROM arten WHERE aktiv = 1 ORDER BY id LIMIT 1")->fetchColumn();
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'art-aktiv', 'id' => (string)$artId, 'an' => '0']));
check((int)db($dir)->query("SELECT aktiv FROM arten WHERE id = $artId")->fetchColumn() === 1, 'Schalten nur mit dem Recht „fortbildungen“');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'art-aktiv', 'id' => (string)$artId, 'an' => '0']));
check((int)db($dir)->query("SELECT aktiv FROM arten WHERE id = $artId")->fetchColumn() === 0, 'Art ausgeschaltet');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'art-aktiv', 'id' => (string)$artId, 'an' => '1']));
check((int)db($dir)->query("SELECT aktiv FROM arten WHERE id = $artId")->fetchColumn() === 1, 'Art wieder eingeschaltet');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
// Tabelle aus dem Tarifvertrag übernehmen (erfundene Beträge)
check(str_contains($o, 'Neue Tabelle aus dem Tarifvertrag übernehmen') && str_contains($o, 'name="bereich"') && str_contains($o, 'TV-Ärzte/VKA') && str_contains($o, 'name="bis"') && str_contains($o, 'noch keine Tabelle'), 'Import-Bereich mit „Für wen“ und „gültig bis“');
$aerzte = "I 5.000,00 5.200,00 5.400,00 5.600,00 5.800,00 6.000,00\nII 6.500,00 7.000,00 7.500,00 7.800,00 8.000,00 8.200,00\nIII 8.500,00 9.000,00 9.500,00\nIV 10.000,00 10.500,00";
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'tarif-import', 'bereich' => 'aerzte', 'ab' => '2026-01-01', 'bis' => '2027-12-31', 'text' => $aerzte]));
check(str_contains($o, 'fehler='), 'Import nur mit dem Recht „gehalt“');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'tarif-import', 'bereich' => 'aerzte', 'ab' => '2026-01-01', 'bis' => '2027-12-31', 'text' => 'ohne Zahlen']));
check(str_contains(ort($o), 'fehler='), 'Text ohne Beträge: Fehlermeldung');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'tarif-import', 'bereich' => 'aerzte', 'ab' => '2026-01-01', 'bis' => '2027-12-31', 'text' => $aerzte]));
check(ort($o) === '/personal/einstellungen?import=1&ok=tarif-import#tarif-import', 'Import führt zur Vorschau: ' . ort($o));
$o = aufruf($dir, '/personal/einstellungen?import=1', 'erika', '', 'admin');
check(str_contains($o, 'Vorschau: Ärztinnen und Ärzte (TV-Ärzte/VKA), gültig ab 01.01.2026 bis 31.12.2027') && str_contains($o, '10.500,00') && str_contains($o, 'value="tarif-import-ok"') && str_contains($o, 'value="tarif-import-weg"')
    && (int)db($dir)->query("SELECT COUNT(*) FROM tarife WHERE bereich = 'aerzte'")->fetchColumn() === 0 && !str_contains($o, ' style="'), 'Vorschau zeigt die Tabelle, gespeichert ist noch nichts');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'tarif-import-ok']));
check(ort($o) === '/personal/einstellungen?ok=tarif-import-ok#tarif' && db($dir)->query("SELECT bis FROM tarife WHERE bereich = 'aerzte'")->fetchColumn() === '2027-12-31', 'Tabelle übernommen: ' . ort($o));
$fa = (int)db($dir)->query("SELECT id FROM tarife WHERE bereich = 'aerzte'")->fetchColumn();
$o = aufruf($dir, '/personal/einstellungen?fassung=' . $fa, 'erika', '', 'admin');
check(str_contains($o, 'Fassung ab 01.01.2026 bis 31.12.2027') && str_contains($o, 'name="t[4][1]" value="10.500,00"') && !str_contains($o, 'name="t[4][2]"') && !str_contains($o, 'name="azubi[0]"') && str_contains($o, 'name="bereich" value="aerzte"')
    && str_contains($o, 'EG II') && !str_contains($o, 'noch keine Tabelle'), 'Ärzte-Fassung zum Ändern: eigene Stufen je Entgeltgruppe, keine Ausbildungsvergütung');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag&neu=1', 'erika', '', 'admin');
check(str_contains($o, 'name="tg"') && str_contains($o, 'value="mfa:3"') && str_contains($o, 'value="aerzte:4"') && !str_contains($o, 'value="aerzte:5"'), 'Vertragsformular: Tarif und Gruppe in einer Auswahl');
// Heiligabend/Silvester je Vertragsstand und Stand „ohne Gehalt“ (Gesellschafterin/Gesellschafter)
check(str_contains($o, 'name="h2412"') && str_contains($o, 'name="h3112"') && str_contains($o, '<option value="ohne"') && str_contains($o, 'data-pe-nur="ohne"') && str_contains($o, 'Vorgabe nach Tarif'), 'Vertragsformular: Heiligabend, Silvester und „ohne Gehalt“');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin', $post(['ab' => $tag('-1 day'), 'modus' => 'ohne', 'h2412' => 'frei', 'zulage' => '100'] + $vertrag));
$ohne = db($dir)->query("SELECT id, zulage_cent, h2412, h3112, stunden FROM vertraege WHERE modus = 'ohne'")->fetch();
check(str_contains(ort($o), 'ok=vertrag') && $ohne && (int)$ohne['zulage_cent'] === 0 && $ohne['h2412'] === 'frei' && $ohne['h3112'] === '' && (float)$ohne['stunden'] === 30.0, 'Stand ohne Gehalt gespeichert: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin');
check(str_contains($o, 'ohne Gehalt') && !str_contains($o, 'Stundenlohn (mit Urlaub)') && !str_contains($o, 'pe-stufen') && str_contains($o, '30 Std. / Woche') && str_contains($o, 'Heiligabend: ganzer Tag frei · Silvester: halber Tag (laut diesem Stand)'), 'Vertragsreiter ohne Gehalt: nur Arbeitszeit und Urlaub');
$o = aufruf($dir, '/personal/team?ansicht=gehalt', 'erika', '', 'admin');
check(str_contains($o, 'zählt in den Summen nicht mit') && str_contains($o, 'dazu 1 ohne Gehalt') && str_contains($o, '0 Personen'), 'Gehalt und Kosten: ohne Gehalt nicht in den Summen');
aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin', $post(['aktion' => 'vertrag-loeschen', 'id' => (string)$ohne['id']]));
check((int)db($dir)->query("SELECT COUNT(*) FROM vertraege WHERE modus = 'ohne'")->fetchColumn() === 0, 'Stand wieder gelöscht');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'tarif-loeschen', 'id' => (string)$fa]));
check((int)db($dir)->query("SELECT COUNT(*) FROM tarife WHERE bereich = 'aerzte'")->fetchColumn() === 0, 'Ärzte-Tabelle ohne Verträge wieder löschbar');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'tarif-import-weg']));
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
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; $GLOBALS["pe_test_modul"] = new PraxisherzModul("personal", [], ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' $argv = ["haken.php", "erinnern"]; require ' . var_export(dirname(__DIR__) . '/lib/haken.php', true) . ';';
    exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' -d open_basedir=' . escapeshellarg(BASEDIR) . ' -r ' . escapeshellarg($code) . ' 2>&1', $aus, $rc);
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
// (Vorgabe wäre „laufende Woche ohne Freigabe“; hier zuerst die strenge Regel „nie“)
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('zeit_frei', 'nie') ON CONFLICT(name) DO UPDATE SET wert = excluded.wert");
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes');
check(str_contains($o, 'id="zeit-form"') && str_contains($o, 'name="grund"') && str_contains($o, 'value="07:58"') && str_contains($o, 'value="12:00-12:20"') && !str_contains($o, 'name="pause_frei"') && str_contains($o, 'Nachfrage bei der Anmeldung'), 'Formular zum Ändern mit Urfassung');
$aendern = ['aktion' => 'zeit-aendern', 'id' => '1', 'ma' => '1', 'kommt' => '07:58', 'geht' => '17:45', 'pausen' => '12:00-12:45'];
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes', 'mitarbeiter', $post($aendern));
check(str_contains(ort($o), 'fehler=') && str_contains(ort($o), 'z=1') && str_contains(aufruf($dir, ort($o), 'anna', 'eigenes'), 'Grund angeben'), 'ohne Grund keine Korrektur');
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'ben', 'eigenes', 'mitarbeiter', $post($aendern + ['grund' => 'Test']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT geaendert FROM zeiten WHERE id = 1')->fetchColumn() === 0, 'fremden Eintrag ändern abgelehnt');
check(!str_contains(aufruf($dir, '/personal/?monat=2026-12&z=1', 'ben', 'eigenes'), 'id="zeit-form"'), 'fremdes Formular wird nicht gezeigt');
$o = aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes', 'mitarbeiter', $post($aendern + ['grund' => 'Pause <b>vergessen</b>', 'pause_frei' => '1']));
check(ort($o) === '/personal/?monat=2026-12&ok=zeit-antrag#zeiten' && (int)db($dir)->query('SELECT geaendert FROM zeiten WHERE id = 1')->fetchColumn() === 0, 'eigene Korrektur wird nur beantragt: ' . ort($o));
$o = aufruf($dir, '/personal/?monat=2026-12&ok=zeit-antrag', 'anna', 'eigenes');
check(str_contains($o, 'Korrektur beantragt.') && str_contains($o, 'wartet auf Freigabe') && str_contains($o, 'value="zeit-antrag-zurueck"') && !str_contains($o, 'value="zeit-antrag-entscheiden"') && str_contains($o, 'Pause &lt;b&gt;vergessen&lt;/b&gt;') && !str_contains($o, 'Änderungen in diesem Monat'), 'Antrag sichtbar, Zeit unverändert');
check(str_contains(ort(aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes', 'mitarbeiter', $post($aendern + ['grund' => 'noch einmal']))), 'fehler='), 'nur eine wartende Korrektur je Eintrag');
check(str_contains(aufruf($dir, '/personal/?monat=2026-12&z=1', 'anna', 'eigenes'), 'Korrektur beantragen'), 'Knopf heißt „Korrektur beantragen“');
// Freigabe: nur mit dem Recht „zeiten“, nie die eigene
$frei = ['aktion' => 'zeit-antrag-entscheiden', 'id' => '1', 'ja' => '1'];
check(str_contains(ort(aufruf($dir, '/personal/team', 'ben', 'eigenes,akte', 'mitarbeiter', $post($frei))), 'fehler=') && (int)db($dir)->query('SELECT geaendert FROM zeiten WHERE id = 1')->fetchColumn() === 0, 'Freigabe ohne Recht abgelehnt');
check(str_contains(ort(aufruf($dir, '/personal/team?ansicht=zeiten', 'anna', 'eigenes,zeiten', 'mitarbeiter', $post($frei))), 'fehler='), 'eigene Korrektur nicht selbst freigeben');
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'Korrekturen zur Freigabe') && str_contains($o, 'Anna Muster') && str_contains($o, 'value="zeit-antrag-entscheiden"') && str_contains($o, 'Pause &lt;b&gt;vergessen&lt;/b&gt;'), 'Freigabe-Karte der Leitung');
check(str_contains(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes,zeiten'), 'wartet auf Freigabe'), 'Hinweis für die Leitung');
check(ort(aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post($frei))) === '/personal/team?ansicht=zeiten&ok=zeit-antrag-ja', 'freigegeben');
$o = aufruf($dir, '/personal/?monat=2026-12', 'anna', 'eigenes');
check(!str_contains($o, 'wartet auf Freigabe') && str_contains($o, 'freigegeben von') && str_contains($o, '<strong>9:02</strong>') && !str_contains($o, 'Pause ergänzt') && str_contains($o, 'Änderungen in diesem Monat (1)') && str_contains($o, 'Pause &lt;b&gt;vergessen&lt;/b&gt;') && !str_contains($o, '<b>vergessen'), 'geändert, Protokoll sichtbar, HTML maskiert');
check((int)db($dir)->query('SELECT pause_frei FROM zeiten WHERE id = 1')->fetchColumn() === 0, '„nicht ergänzen“ nur mit dem Recht „zeiten“');
// Nachtragen und Streichen
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes');
check(str_contains($o, 'Arbeitszeit nachtragen') && str_contains($o, 'name="tag"'), 'Formular zum Nachtragen');
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '2', 'tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Test']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 1, 'Nachtrag für andere abgelehnt');
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Fortbildung außer Haus']));
check(str_contains(ort($o), 'ok=zeit-antrag') && !str_contains(ort($o), 'nachtrag=') && str_contains(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes'), 'bisher kein Eintrag') && (int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 1, 'Nachtrag beantragt: ' . ort($o));
// Regel „laufende Woche ohne Freigabe“ (heute Mittwoch, 02.12.2026): der Montag gilt sofort, die Vorwoche wird ein Antrag
$einst = ['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_fragen_an' => '1', 'zeit_fragen_ab' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0'];
check(str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'name="zeit_frei"'), 'Regel in den Einstellungen');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post($einst + ['zeit_frei' => 'woche']));
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-30', 'kommt' => '13:00', 'geht' => '14:00', 'grund' => 'Besprechung']));
check(str_contains(ort($o), 'ok=zeit-neu') && (int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 2, 'in der laufenden Woche ohne Antrag: ' . ort($o));
$o = aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-27', 'kommt' => '13:00', 'geht' => '14:00', 'grund' => 'Besprechung']));
check(str_contains(ort($o), 'ok=zeit-antrag') && (int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 2, 'Vorwoche nur mit Antrag');
db($dir)->exec('DELETE FROM zeit_antraege WHERE id = 3');
db($dir)->exec('DELETE FROM pausen WHERE zeit = 2'); db($dir)->exec('DELETE FROM zeiten WHERE id = 2'); db($dir)->exec('DELETE FROM zeit_aenderungen WHERE eintrag = 2');
db($dir)->exec("DELETE FROM sqlite_sequence WHERE name IN ('zeiten', 'zeit_antraege')");
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post($einst + ['zeit_frei' => 'nie']));
// ablehnen mit Bemerkung → Hinweis für die Person, bis sie es gesehen hat; dann neu stellen und freigeben
aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-entscheiden', 'id' => '2', 'ja' => '0', 'bemerkung' => 'Bitte Nachweis']));
check((int)db($dir)->query('SELECT COUNT(*) FROM zeiten')->fetchColumn() === 1 && str_contains(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'), 'Zeitkorrektur abgelehnt'), 'abgelehnt: nichts eingetragen, Hinweis');
check(str_contains(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes'), 'Bitte Nachweis') && !str_contains(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'), 'Zeitkorrektur abgelehnt'), 'Ablehnung mit Bemerkung gesehen');
aufruf($dir, '/personal/?nachtrag=1', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Fortbildung außer Haus']));
check(str_contains(ort(aufruf($dir, '/personal/?monat=2026-11', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-zurueck', 'id' => '3']))), 'fehler='), 'fremde Korrektur nicht zurückziehen');
aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-entscheiden', 'id' => '3', 'ja' => '1']));
check(str_contains(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes'), 'nachgetragen'), 'Nachtrag nach Freigabe eingetragen');
$o = aufruf($dir, '/personal/?monat=2026-11&z=2', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeit-loeschen', 'id' => '2', 'ma' => '1', 'grund' => 'falscher Tag']));
check(str_contains(ort($o), 'ok=zeit-antrag') && (int)db($dir)->query('SELECT geloescht FROM zeiten WHERE id = 2')->fetchColumn() === 0, 'Streichen beantragt');
aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-entscheiden', 'id' => '4', 'ja' => '1']));
check((int)db($dir)->query('SELECT geloescht FROM zeiten WHERE id = 2')->fetchColumn() === 1, 'gestrichen nach Freigabe');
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
// Eigene Zeit mit dem Recht „zeiten“: nur als Antrag an eine zweite Person (älterer Tag), nie sofort
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('zeit_zweite', '1') ON CONFLICT(name) DO UPDATE SET wert = '1'");   // die Formulare oben haben den Haken nicht mitgeschickt
$vorA = (int)db($dir)->query('SELECT COUNT(*) FROM zeit_antraege')->fetchColumn();
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-10&nachtrag=1', 'anna', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-10-13', 'kommt' => '08:00', 'geht' => '12:00', 'pausen' => '', 'grund' => 'vergessen']));
check(str_contains(ort($o), 'ok=zeit-antrag') && (int)db($dir)->query('SELECT COUNT(*) FROM zeit_antraege')->fetchColumn() === $vorA + 1 && (int)db($dir)->query("SELECT COUNT(*) FROM zeiten WHERE tag = '2026-10-13'")->fetchColumn() === 0,
    'eigene Zeit mit Recht „zeiten“ wird ein Antrag: ' . ort($o));
$aid = (int)db($dir)->query('SELECT MAX(id) FROM zeit_antraege')->fetchColumn();
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'anna', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-entscheiden', 'id' => (string)$aid, 'ja' => '1']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query("SELECT COUNT(*) FROM zeiten WHERE tag = '2026-10-13'")->fetchColumn() === 0, 'die eigene Korrektur gibt niemand selbst frei');
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-antrag-entscheiden', 'id' => (string)$aid, 'ja' => '1']));
check(str_contains(ort($o), 'ok=zeit-antrag-ja') && (int)db($dir)->query("SELECT COUNT(*) FROM zeiten WHERE tag = '2026-10-13' AND geloescht = 0")->fetchColumn() === 1, 'eine zweite Person gibt frei: ' . ort($o));
db($dir)->exec("DELETE FROM zeiten WHERE tag = '2026-10-13'");
db($dir)->exec("DELETE FROM zeit_antraege WHERE id = $aid");
check(str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten'), 'name="zeit_zweite"'), 'Einstellung „zweite Person“');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'anna', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '0004711']));
check(str_contains(ort($o), 'fehler=') && db($dir)->query('SELECT chip FROM mitarbeiter WHERE id = 1')->fetchColumn() === '', 'Chip zuordnen nur mit dem Recht „zeiten“');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '0004711']));
check(str_contains(ort($o), 'ok=zeit-akte') && strlen((string)db($dir)->query('SELECT chip FROM mitarbeiter WHERE id = 1')->fetchColumn()) === 64, 'Chip zugeordnet (nur Prüfwert)');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten'), '0004711'), 'die Chip-Nummer steht nirgends');
// Zeitmodelle (Entwurf C): anlegen, zuordnen, Rechenweg, Überstunden freigeben
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'id="zeitmodelle"') && str_contains($o, 'Neues Zeitmodell'), 'Einstellungen: Zeitmodelle');
aufruf($dir, '/personal/einstellungen', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'zeitmodell', 'id' => '0', 'name' => 'X', 'ab' => '07:00', 'bis' => '']));
check((int)db($dir)->query('SELECT COUNT(*) FROM zeitmodelle')->fetchColumn() === 0, 'Zeitmodell nur mit Recht');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeitmodell', 'id' => '0', 'name' => 'Bis fünf', 'ab' => '07:00', 'bis' => '17:00']));
check(str_contains(ort($o), 'ok=zeitmodell') && str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten'), 'ab 07:00 bis 17:00 Uhr'), 'Zeitmodell gespeichert');
$zm = (string)db($dir)->query('SELECT id FROM zeitmodelle')->fetchColumn();
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeitmodell', 'id' => '0', 'name' => 'Falsch', 'ab' => '18:00', 'bis' => '07:00']))), 'fehler='), 'falscher Rahmen abgelehnt');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '', 'zeitmodell' => $zm]));
check(str_contains(ort($o), 'ok=zeit-akte') && db($dir)->query('SELECT zeitmodell FROM mitarbeiter WHERE id = 1')->fetchColumn() == $zm, 'Zeitmodell zugeordnet');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'So wurde gerechnet') && str_contains($o, 'Nach Ende des Rahmens (bis 17:00 Uhr)') && str_contains($o, 'name="aktion" value="ueberstunden"') && str_contains($o, 'Zeitmodell <strong>Bis fünf</strong>'), 'Rechenweg mit Freigabeknopf');
check(str_contains(aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten'), 'id="ausserhalb"'), 'Karte „außerhalb des Rahmens“');
$tag = (string)db($dir)->query('SELECT tag FROM zeiten WHERE id = 1')->fetchColumn();
aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'ueberstunden', 'ma' => '1', 'tag' => $tag]));
check((int)db($dir)->query('SELECT COUNT(*) FROM zeit_freigaben')->fetchColumn() === 0, 'Freigabe nur mit Recht');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'ueberstunden', 'ma' => '1', 'tag' => $tag]));
check(str_contains(ort($o), 'ok=ueberstunden') && (int)db($dir)->query('SELECT minuten FROM zeit_freigaben WHERE mitarbeiter = 1')->fetchColumn() === 45, 'Überstunden freigegeben: ' . ort($o));
check(str_contains(aufruf($dir, '/personal/?monat=2026-12', 'anna', 'eigenes'), 'Als Überstunden freigegeben'), 'Mitarbeiterin sieht die Freigabe im Rechenweg');
aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-12', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'ueberstunden-weg', 'ma' => '1', 'tag' => $tag]));
check((int)db($dir)->query('SELECT COUNT(*) FROM zeit_freigaben')->fetchColumn() === 0, 'Freigabe zurückgenommen');
aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeitmodell-loeschen', 'id' => $zm]));
check((int)db($dir)->query('SELECT COUNT(*) FROM zeitmodelle')->fetchColumn() === 0 && (int)db($dir)->query('SELECT zeitmodell FROM mitarbeiter WHERE id = 1')->fetchColumn() === 0, 'Zeitmodell gelöscht');
// Terminal
check(str_contains(aufruf($dir, '/personal/terminal', 'anna', 'eigenes'), '#CODE=403'), 'Terminal nur mit Recht');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal');
check(str_contains($o, '#CODE=200') && str_contains($o, 'data-pe-chip') && str_contains($o, 'Stempel-Terminal') && !str_contains($o, 'href="/personal/team"'), 'Terminalseite');
// Mitarbeiterkarte am Terminal: Die Basis meldet die geprüfte Karte im Kopf; jedes Auflegen stempelt einmal
$kk = static fn(string $login, int $seit): array => ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'PRAXISHERZ_KARTE' => rawurlencode((string)json_encode(['login' => $login, 'seit' => $seit, 'platz' => 'platz-empfang']))];
$jk = static fn(string $o): array => (array)json_decode(substr($o, 0, (int)strpos($o, "\n#CODE=")), true);
check(str_contains(aufruf($dir, '/personal/terminal', 'ben', 'terminal'), 'data-pe-karte="/personal/terminal/karte"'), 'Terminal zeigt den Kartenweg');
check(str_contains(aufruf($dir, '/personal/terminal/karte', 'anna', 'eigenes', 'mitarbeiter', [], $kk('anna', 100)), '#CODE=403'), 'Karte stempeln nur mit Recht „terminal“');
check(str_contains(aufruf($dir, '/personal/terminal/karte', 'ben', 'terminal', 'mitarbeiter', [], ['PRAXISHERZ_KARTE' => $kk('anna', 100)['PRAXISHERZ_KARTE']]), '#CODE=403'), 'Karte stempeln nur mit Sitzungsmarke');
check($jk(aufruf($dir, '/personal/terminal/karte', 'ben', 'terminal', 'mitarbeiter', [], ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)])) === ['ok' => true, 'karte' => false], 'ohne Karte geschieht nichts');
$zk = static fn(): int => (int)db($dir)->query("SELECT COUNT(*) FROM zeiten WHERE quelle = 'karte' OR quelle_geht = 'karte'")->fetchColumn();
$vorher = $zk();
$d = $jk(aufruf($dir, '/personal/terminal/karte', 'ben', 'terminal', 'mitarbeiter', [], $kk('niemand', 100)));
check(($d['art'] ?? '') === 'fehler' && str_contains((string)($d['text'] ?? ''), 'keine Personalakte') && $zk() === $vorher, 'Karte ohne Personalakte: Meldung, nichts gestempelt');
check(($jk(aufruf($dir, '/personal/terminal/karte', 'ben', 'terminal', 'mitarbeiter', [], $kk('niemand', 100)))['neu'] ?? null) === false, 'dieselbe Auflage meldet nur einmal');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '9999999']));
check(str_contains(aufruf($dir, ort($o), 'ben', 'terminal'), 'Chip nicht erkannt.'), 'fremder Chip');
$o = aufruf($dir, '/personal/terminal', 'ben', 'terminal', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '0004711']));
check(str_contains(aufruf($dir, ort($o), 'ben', 'terminal'), 'Guten Tag, Anna. Kommen um 09:00 Uhr gestempelt.'), 'Chip stempelt Kommen: ' . ort($o));
check(str_contains(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'chip', 'chip' => '0004711']))), 'fehler='), 'Chip-Aktion ohne Terminal-Recht');
// Abmeldung vergessen: Hinweis für die Person und für die Leitung
$GLOBALS['jetzt'] = $zeit('2026-12-04 08:00:00');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(preg_match('~id="luecken".*?Mi 02\.12\. nicht ausgestempelt \(gekommen 09:00\)\..*?Zeit eintragen.*?name="grund"[^>]*value="Gehen vergessen"~s', $o) === 1 && !str_contains($o, ' stimmt</button>') && str_contains($o, 'pe-uhr aus'), 'Abmeldung fehlt: Karte ganz oben, ohne Dienstplan kein Vorschlag, Grund steht schon da');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check($h[0]['titel'] === 'Abmeldung fehlt' && $h[0]['stufe'] === 'err' && $h[0]['link'] === '/personal/#luecken' && str_contains($h[0]['text'], 'nicht ausgestempelt'), 'Hinweis „Abmeldung fehlt“ führt zur Karte: ' . $h[0]['link']);
// Mit Dienst in der veröffentlichten Woche: Vorschlag „17:00 stimmt“, ein Tipp in der Leiste der Basis trägt genau ihn ein (danach zurückgesetzt)
$pd = db($dir);
$lkAnna = (int)$pd->query("SELECT id FROM mitarbeiter WHERE login = 'anna'")->fetchColumn();
$lkVorher = $pd->query("SELECT * FROM zeiten WHERE mitarbeiter = $lkAnna AND tag = '2026-12-02' AND geht = 0")->fetch();
$pd->exec("INSERT INTO dienste (mitarbeiter, datum, von, bis, pause, platz, schicht, notiz, pausen, plaetze) VALUES ($lkAnna, '2026-12-02', 540, 1020, 0, 0, 0, '', '', '')");
$lkDid = (int)$pd->lastInsertId();
$lkOffenwoche = (int)$pd->query("SELECT COUNT(*) FROM dienst_wochen WHERE montag = '2026-11-30'")->fetchColumn() === 0;
if ($lkOffenwoche) $pd->exec("INSERT INTO dienst_wochen VALUES ('2026-11-30', 1, 'erika', 'Dr. med. Erika Beispiel')");
$lkL = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'))['stempel']['luecke'] ?? [];
check(($lkL['ja'] ?? '') === '17:00 stimmt' && str_contains($lkL['text'], 'Dienstende war 17:00.') && $lkL['link'] === '/personal/#luecken', 'Feld „luecke“ für die Basis: ' . json_encode($lkL));
$lkTipp = static fn(string $s): string => aufruf($dir, '/personal/stempeln', 'anna', 'eigenes', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_STEMPEL' => $marke], (string)json_encode(['art' => 'luecke', 'schluessel' => $s]));
check(str_contains($lkTipp($lkL['schluessel'] . 'x'), '#CODE=422'), 'nur genau der angezeigte Vorschlag');
$lkT = $lkTipp($lkL['schluessel']);
$lkAntrag = db($dir)->query("SELECT * FROM zeit_antraege WHERE mitarbeiter = $lkAnna AND status = 'offen' ORDER BY id DESC LIMIT 1")->fetch();
check(str_contains($lkT, 'Gehen 17:00 beantragt.') && (int)($lkAntrag['eintrag'] ?? 0) === (int)$lkVorher['id'], 'ein Tipp beantragt 17:00 (hier mit Freigabe): ' . $lkT);
check(!isset($json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'))['stempel']['luecke']) && str_contains($lkTipp($lkL['schluessel']), '#CODE=422'), 'danach keine Frage mehr, kein zweites Mal');
$pd->exec('DELETE FROM zeit_antraege WHERE id = ' . (int)$lkAntrag['id']);
$pd->exec("DELETE FROM dienste WHERE id = $lkDid; UPDATE sqlite_sequence SET seq = $lkDid - 1 WHERE name = 'dienste'");   // die Nummern der Dienste weiter unten stehen fest
if ($lkOffenwoche) $pd->exec("DELETE FROM dienst_wochen WHERE montag = '2026-11-30'");
unset($pd);
db($dir)->exec("UPDATE einstellungen SET wert = '0' WHERE name = 'zeit_selbst'");
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check($h[0]['link'] === '/personal/' && str_contains($h[0]['text'], 'Bitte der Praxisleitung Bescheid geben.'), 'ohne eigene Korrekturen: an die Praxisleitung');
db($dir)->exec("UPDATE einstellungen SET wert = '1' WHERE name = 'zeit_selbst'");
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten');
check(preg_match('~<a href="/personal/team\?id=1&amp;reiter=zeiten&amp;monat=2026-12&amp;z=\d+#zeit-form"[^>]*><span class="tag err">Abmeldung fehlt~', $o) === 1, 'Heute im Team: Marke öffnet den Eintrag');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes,zeiten'));
check(count(array_filter($h, fn($x) => $x['titel'] === 'Bei 1 Person fehlt eine Abmeldung' && preg_match('~^/personal/team\?id=1&reiter=zeiten&monat=2026-12&z=\d+#zeit-form$~D', $x['link']))) === 1, 'Hinweis für die Leitung öffnet den Eintrag');
$h = array_column(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes,zeiten')), 'titel');
check(in_array('Abmeldung fehlt', $h, true) && !in_array('Bei 1 Person fehlt eine Abmeldung', $h, true), 'Leitung mit eigener vergessener Abmeldung: nur eine Zeile: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check(str_contains(aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten'), 'Abmeldung fehlt'), 'Übersicht zeigt die fehlende Abmeldung');
// Auswertung als Tabelle
$o = aufruf($dir, '/personal/zeiten.csv?monat=2026-12&ma=1', 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, '"Anna Muster <b>";"01.12.2026";"Di";"07:58";"17:45"') && str_contains($o, 'Abmeldung fehlt'), 'eigene Zeiten als CSV');
check(str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12', 'anna', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12&ma=2', 'anna', 'eigenes'), '#CODE=403'), 'fremde Zeiten nicht als CSV');
check(str_contains(aufruf($dir, '/personal/zeiten.csv?monat=2026-12', 'ben', 'eigenes,zeiten'), '"Summe Dezember 2026"'), 'alle Zeiten mit dem Recht „zeiten“');
// Arbeitszeitnachweis, Tabelle fürs Lohnbüro, Monatsabschluss
$o = aufruf($dir, '/personal/nachweis?monat=2026-12', 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Arbeitszeitnachweis Dezember 2026') && str_contains($o, 'Anna Muster &lt;b&gt;') && !str_contains($o, 'Muster <b>') && str_contains($o, '/personal/assets/nachweis.css')
    && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Noch nicht abgeschlossen') && !str_contains($o, 'style="') && !str_contains($o, 'onclick'), 'eigener Arbeitszeitnachweis');
check(str_contains(aufruf($dir, '/personal/nachweis?monat=2026-12&ma=2', 'anna', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, '/personal/nachweis?monat=2026-12&ma=1', 'ben', 'eigenes,zeiten'), 'Arbeitszeitnachweis Dezember 2026')
    && str_contains(aufruf($dir, '/personal/nachweis?ma=999', 'ben', 'eigenes,zeiten'), '#CODE=404'), 'fremder Nachweis nur mit dem Recht „zeiten“');
check(str_contains(aufruf($dir, '/personal/assets/nachweis.js', 'anna', 'eigenes'), 'window.print') && str_contains(aufruf($dir, '/personal/assets/nachweis.css', 'anna', 'eigenes'), '.nw-tage'), 'Dateien des Nachweises');
check(str_contains(aufruf($dir, '/personal/lohn.csv?monat=2026-12', 'ben', 'eigenes,zeiten,akte'), '#CODE=403') && str_contains(aufruf($dir, '/personal/lohn.csv?monat=2026-12', 'erika', 'eigenes,gehalt'), '"Gearbeitet (Stunden)"'), 'Tabelle fürs Lohnbüro nur mit dem Recht für Gehälter');
$o = aufruf($dir, '/personal/team?ansicht=zeiten&monat=2026-11', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'id="monatsabschluss"') && str_contains($o, 'id="auffaellig"') && !str_contains($o, 'lohn.csv') && str_contains(aufruf($dir, '/personal/team?ansicht=zeiten&monat=2026-11', 'erika', 'eigenes,zeiten,gehalt'), 'lohn.csv?monat=2026-11'), 'Karten Monatsabschluss und Auffälligkeiten');
check(str_contains(ort(aufruf($dir, '/personal/?monat=2026-12', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'monat-bestaetigen', 'monat' => '2026-12']))), 'fehler='), 'laufender Monat lässt sich nicht bestätigen');
check(str_contains(ort(aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'monat-bestaetigen', 'monat' => '2026-11']))), 'ok=monat-bestaetigt') && (int)db($dir)->query("SELECT bestaetigt FROM zeit_monate WHERE mitarbeiter = 1 AND monat = '2026-11'")->fetchColumn() > 0, 'Monat bestätigt');
aufruf($dir, '/personal/?monat=2026-11', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'monat-abschliessen', 'ma' => '1', 'monat' => '2026-11']));
check((int)db($dir)->query("SELECT zu FROM zeit_monate WHERE mitarbeiter = 1 AND monat = '2026-11'")->fetchColumn() === 0, 'Abschließen nur mit Recht');
$o = aufruf($dir, '/personal/team?ansicht=zeiten&monat=2026-11', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'monat-abschliessen', 'ma' => '1', 'monat' => '2026-11']));
check(str_contains(ort($o), 'ok=monat-zu') && (int)db($dir)->query("SELECT zu FROM zeit_monate WHERE mitarbeiter = 1 AND monat = '2026-11'")->fetchColumn() > 0, 'Monat abgeschlossen: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-11', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'Änderungen sind gesperrt') && str_contains($o, 'value="monat-oeffnen"') && !str_contains($o, 'nachtrag=1'), 'abgeschlossener Monat in der Akte');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=zeiten&monat=2026-11', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-nachtragen', 'ma' => '1', 'tag' => '2026-11-12', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Probe']))), 'fehler='), 'Nachtrag im abgeschlossenen Monat abgelehnt');
aufruf($dir, '/personal/team?ansicht=zeiten&monat=2026-11', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'monat-oeffnen', 'ma' => '1', 'monat' => '2026-11']));
check((int)db($dir)->query("SELECT zu FROM zeit_monate WHERE mitarbeiter = 1 AND monat = '2026-11'")->fetchColumn() > 0, 'Öffnen nur mit Recht');
check(str_contains(ort(aufruf($dir, '/personal/team?ansicht=zeiten&monat=2026-11', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'monat-oeffnen', 'ma' => '1', 'monat' => '2026-11']))), 'ok=monat-offen'), 'Monat wieder geöffnet');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'ueberstunden-nicht', 'ma' => '1', 'tag' => '2026-12-01', 'grund' => '']))), 'fehler='), '„nicht werten“ nur mit Grund');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'name="zeit_pause_auto" value="1"') && str_contains($o, 'name="zeit_aufbewahren"') && str_contains($o, 'placeholder="nie"'), 'Einstellungen: Pausenregel und Löschfrist');
$pa = static fn(): array => db($dir)->query("SELECT name, wert FROM einstellungen WHERE name LIKE 'zeit_%' AND name <> 'zeit_aufbewahren' ORDER BY name")->fetchAll();
$vorher = $pa();
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'zeit-aufbewahren', 'zeit_aufbewahren' => '3']))), 'fehler='), 'Löschfrist nur mit Recht');
check(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-aufbewahren', 'zeit_aufbewahren' => '3']))) === '/personal/einstellungen?ok=art#aufbewahrung' && $pa() === $vorher, 'Löschfrist gespeichert, Zeiterfassung unverändert');
check(str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten'), 'name="zeit_aufbewahren" value="3"'), 'Löschfrist steht im Formular');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'name="schutz_von"') && str_contains($o, 'name="schutz_bis"'), 'Schutzzeit im Reiter Zeiten');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '', 'schutz_von' => '2027-03-01', 'schutz_bis' => '']));
check(str_contains(ort($o), 'ok=zeit-akte') && db($dir)->query('SELECT schutz_von FROM mitarbeiter WHERE id = 1')->fetchColumn() === '2027-03-01', 'Schutzzeit gespeichert');
aufruf($dir, '/personal/team?id=1&reiter=zeiten', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-akte', 'ma' => '1', 'zeit' => '1', 'chip' => '', 'schutz_von' => '', 'schutz_bis' => '']));
// Einstellungen: Umkleidezeit, ausschalten
check(!str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte'), 'id="zeit"'), 'Einstellungen der Zeiterfassung nur mit Recht');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten');
check(str_contains($o, 'id="zeit"') && str_contains($o, 'name="zeit_um_kommt"') && str_contains($o, 'Chip-Leser') && !str_contains($o, 'id="tarif"'), 'Einstellungen der Zeiterfassung');
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_um_kommt' => '5', 'zeit_um_geht' => '5']));
check(str_contains(ort($o), 'fehler='), 'Einstellungen speichern nur mit Recht');
db($dir)->exec("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('zeit_aufbewahren', '4')");
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,zeiten', 'mitarbeiter', $post(['aktion' => 'zeit-speichern', 'zeit_an' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '5', 'zeit_um_geht' => '5']));
check(ort($o) === '/personal/einstellungen?ok=zeit-einst#zeit' && str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), '5 Min. beim Kommen, 5 Min. beim Gehen'), 'Umkleidezeit gespeichert und an der Stempeluhr genannt');
check(db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'zeit_aufbewahren'")->fetchColumn() === '4', 'Zeiterfassung speichern lässt die Löschfrist stehen');
db($dir)->exec("UPDATE einstellungen SET wert = '0' WHERE name = 'zeit_aufbewahren'");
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
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Urlaubsplan</h1>') && str_contains($o, 'href="/personal/urlaub" aria-current="page"') && str_contains($o, 'Team: Dezember 2026') && str_contains($o, 'Urlaub oder FZA beantragen'), 'Urlaubsseite: ' . substr($o, 0, 200));
check(str_contains($o, 'Anspruch 2026') && str_contains($o, '<strong>24</strong>') && !str_contains($o, 'Offene Anträge') && !str_contains($o, 'ansicht=antraege') && !str_contains($o, 'ansicht=konto') && !str_contains($o, ' style="'), 'MFA: eigenes Konto, keine Leitungsteile, kein Stundenkonto ohne Stichtag');
check((int)db($dir)->query("SELECT COUNT(*) FROM praxistage WHERE art = 'zu'")->fetchColumn() === 5 && (int)db($dir)->query("SELECT COUNT(*) FROM praxistage WHERE art = 'feiertag'")->fetchColumn() === 1, 'Feiertage und Schließtage der Basis gemerkt');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'Team: Januar 2027') && str_contains($o, 'title="Heilige Drei Könige"') && str_contains($o, 'class="zu" title="Praxis geschlossen"'), 'Plan zeigt Feiertag und Schließung');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag&neu=1', 'erika', '', 'admin');
check(str_contains($o, 'name="urlaub_voll" value="1"') && str_contains($o, 'name="urlaub_sb"') && str_contains($o, 'bei weniger Arbeitstagen umrechnen'), 'Vertragsstand: Urlaub umrechnen und Zusatzurlaub bei Schwerbehinderung');
check(str_contains($o, 'name="urlaub_alter"') && str_contains($o, 'name="urlaub_extra"') && str_contains($o, 'name="urlaub_extra_text"') && str_contains($o, 'pe-zettel-kasten') && !str_contains($o, ' style="'), 'Vertragsstand: Zuschläge einzeln, Platz für den Rechenzettel');
$o = aufruf($dir, '/personal/team?id=1&reiter=vertrag', 'erika', '', 'admin');
check(str_contains($o, 'class="pe-zettel"') && str_contains($o, 'davon gesetzlicher Mindesturlaub') && str_contains($o, 'davon vertraglicher Zusatzurlaub') && str_contains($o, 'so wird gerechnet'), 'Vertrag: Rechenzettel mit gesetzlichem und vertraglichem Urlaub');
$o = aufruf($dir, '/personal/urlaub?neu=1', 'anna', 'eigenes');
check(str_contains($o, '<option value="sonder"') && str_contains($o, 'Sonderurlaub'), 'Antrag: Sonderurlaub wählbar');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'name="urlaub_rundung"') && str_contains($o, 'name="urlaub_alter" value="55"') && str_contains($o, 'name="urlaub_alter_tage" value="2"'), 'Einstellungen: Rundung und Zusatzurlaub ab Alter');
$o = aufruf($dir, '/personal/urlaub?neu=1', 'anna', 'eigenes');
check(str_contains($o, 'value="urlaub-antrag"') && str_contains($o, '<option value="fortbildung"') && !str_contains($o, '<option value="krank"') && !str_contains($o, 'name="ma"'), 'Antragsformular der MFA');
check(str_contains($o, '<option value="ausgleich">Freizeitausgleich (FZA)</option>') && str_contains($o, 'Urlaub oder Freizeitausgleich beantragen'), 'FZA lässt sich auch ohne Stundenkonto beantragen');
check(str_contains($o, 'data-pe-von') && str_contains($o, 'data-pe-bis') && preg_match('~<div class="pe-zr" data-pe-zeitraum data-heute="\d{4}-\d\d-\d\d" data-min="\d{4}-\d\d-\d\d" hidden><script type="application/json">\{"feiertag":~', $o) === 1, 'Antrag: Kalender für den Zeitraum (ohne Skript verborgen)');
$o = aufruf($dir, '/personal/urlaub?neu=1&von=2027-03-08&bis=2027-03-12', 'anna', 'eigenes');
check(str_contains($o, 'name="von" value="2027-03-08"') && str_contains($o, 'name="bis" value="2027-03-12"'), 'Antrag: erster und letzter Tag aus der Adresse');
$o = aufruf($dir, '/personal/urlaub?neu=1&von=2027-03-08', 'anna', 'eigenes');
check(str_contains($o, 'name="bis" value="2027-03-08"'), 'Antrag: letzter Tag ist mit dem ersten vorbelegt');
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
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=antraege', 'anna', 'eigenes'), 'Team: Dezember') && str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&ma=2', 'anna', 'eigenes'), 'Mein Jahr 2026'), 'Leitungsansichten und fremde Jahre nicht für die MFA');
// Praxisleitung: Zähler, Hinweis, Karte mit Besetzung, genehmigen
$o = aufruf($dir, '/personal/urlaub', 'erika', '', 'admin');
check(str_contains($o, 'Urlaub<span class="zaehler">1</span>') && str_contains($o, 'Offene Anträge') && str_contains($o, 'pe-antrag') && str_contains($o, 'sonst niemand weg') && str_contains($o, 'value="urlaub-entscheiden"') && !str_contains($o, 'Winterurlaub&'), 'Praxisleitung sieht den Antrag');
check(str_contains($o, '„Winterurlaub“'), 'Notiz am Antrag');
db($dir)->exec("INSERT OR REPLACE INTO einstellungen(name, wert) VALUES('urlaub_mindest', '50')");
$o2 = aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin');
check(preg_match('~Mindestbesetzung unterschritten</strong>[^<]*\d\d\.\d\d\. Genehmigen bleibt möglich\.~u', $o2) === 1 && !str_contains($o2, '.. Genehmigen'), 'Mindestbesetzung: ein Punkt nach dem letzten Tag');
db($dir)->exec("DELETE FROM einstellungen WHERE name = 'urlaub_mindest'");
// Anträge: der Antrag steht darunter im Monatsplan des Teams (sein Monat, seine Tage hervorgehoben) oder im Jahr der Person
$o = aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin');
$von = (string)db($dir)->query('SELECT von FROM abwesenheiten WHERE id = 1')->fetchColumn();
check(str_contains($o, 'pe-antrag gewaehlt') && str_contains($o, 'id="pe-ueb"') && str_contains($o, 'Passt das?') && str_contains($o, 'class="markzeile"') && preg_match('~<td class="a pe-dieser" title="Urlaub \(beantragt\) · dieser Antrag"~', $o) === 1
    && str_contains($o, 'ansicht=antraege&amp;a=1&amp;sicht=jahr#pe-ueb') && str_contains($o, 'ansicht=antraege&amp;a=1&amp;monat=') && str_contains($o, '<i class="pe-dieser"></i>dieser Antrag'), 'Anträge: Monatsplan mit hervorgehobenem Antrag (' . $von . ')');
check(str_contains($o, 'Team: ' . ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int)substr($von, 5, 2) - 1] . ' ' . substr($von, 0, 4)), 'Anträge: der Monat des Antrags ist gewählt');
$o = aufruf($dir, '/personal/urlaub?ansicht=antraege&a=1&sicht=jahr', 'erika', '', 'admin');
check(str_contains($o, 'class="pe-jahr"') && preg_match('~<span class="[a-z ]*pe-dieser[a-z ]*"~', $o) === 1 && str_contains($o, ' · ' . substr($von, 0, 4) . '</h2>') && str_contains($o, 'ansicht=antraege&amp;a=1&amp;sicht=jahr&amp;jahr=' . ((int)substr($von, 0, 4) + 1) . '#pe-ueb'), 'Anträge: Jahr der Person mit hervorgehobenen Tagen');
check(!str_contains(aufruf($dir, '/personal/urlaub?ansicht=antraege&a=1', 'anna', 'eigenes'), 'id="pe-ueb"') && !str_contains(aufruf($dir, '/personal/urlaub', 'erika', '', 'admin'), 'pe-dieser'), 'ohne Recht keine Übersicht; im Monatsplan ist nichts hervorgehoben');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'));
check(count(array_filter($h, fn($x) => $x['titel'] === '1 Urlaubsantrag offen' && $x['link'] === '/personal/urlaub?ansicht=antraege')) === 1, 'Hinweis für die Praxisleitung');
$o = aufruf($dir, '/personal/urlaub?ansicht=antraege', 'erika', '', 'admin', $post(['aktion' => 'urlaub-entscheiden', 'id' => '1', 'ja' => '1', 'antwort' => 'Gute Erholung']));
check(ort($o) === '/personal/urlaub?ansicht=antraege&ok=urlaub-ja' && db($dir)->query('SELECT status FROM abwesenheiten WHERE id = 1')->fetchColumn() === 'genehmigt', 'genehmigt');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(count(array_filter($h, fn($x) => $x['titel'] === 'Urlaub genehmigt' && $x['text'] === '11.–17.01.2027')) === 1, 'Hinweis für die Antragstellerin');
check(count(array_filter($h, fn($x) => $x['titel'] === 'Urlaub genehmigt' && $x['link'] === '/personal/urlaub?ansicht=jahr&a=1#pe-ueb')) === 1, 'Hinweis führt zum Urlaub im Jahr');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'anna', 'eigenes');
check(str_contains($o, 'Urlaub 11.–17.01.2027 wurde genehmigt von Dr. med. Erika Beispiel: Gute Erholung') && str_contains($o, 'class="u" title="Urlaub"') && !str_contains($o, 'value="urlaub-zurueck"'), 'Entscheidung einmal auf der Seite');
check(!str_contains(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes'), 'wurde genehmigt') && count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), fn($x) => $x['titel'] === 'Urlaub genehmigt')) === 0, 'danach nicht mehr');
$o = aufruf($dir, '/personal/urlaub?ansicht=jahr&a=1', 'anna', 'eigenes');
check(str_contains($o, 'id="pe-ueb"') && str_contains($o, 'Urlaub 11.–17.01.2027 <span class="tag ok">genehmigt</span>') && str_contains($o, 'Mein Jahr 2027') && preg_match('~<span class="[a-z ]*pe-dieser[a-z ]*"~', $o) === 1
    && str_contains($o, '<i class="pe-dieser"></i>dieser Eintrag') && str_contains($o, 'href="/personal/urlaub?monat=2027-01"') && str_contains($o, 'ansicht=jahr&amp;ma=1&amp;a=1#pe-ueb'), 'Mein Jahr mit hervorgehobenem Urlaub und Link zum Teamplan');
check(!str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&a=1', 'ben', 'eigenes'), 'pe-dieser'), 'fremder Eintrag wird nicht hervorgehoben');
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
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-einst', 'urlaub_verfall' => '31.03.', 'urlaub_mail' => '1']));
check(ort($o) === '/personal/einstellungen?ok=urlaub-einst#urlaub', 'Einstellungen gespeichert: ' . ort($o));
// Mindestbesetzung und Stundenkonto: eigene Formulare, je mit demselben Recht wie bisher; das eine ändert das andere nicht
$wert = static fn(string $k): string => (string)db($dir)->query('SELECT wert FROM einstellungen WHERE name = ' . db($dir)->quote($k))->fetchColumn();
foreach (['urlaub-mindest' => ['urlaub_mindest' => '7'], 'konto-ab' => ['konto_ab' => '2026-01-01']] as $a => $d) {
    check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte,zeiten,dienstplan', 'mitarbeiter', $post(['aktion' => $a] + $d))), 'fehler='), "$a nur mit dem Recht für Urlaub");
}
check(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,urlaub', 'mitarbeiter', $post(['aktion' => 'urlaub-mindest', 'urlaub_mindest' => '2']))) === '/personal/einstellungen?ok=art#mindestbesetzung', 'Mindestbesetzung gespeichert');
check(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,urlaub', 'mitarbeiter', $post(['aktion' => 'konto-ab', 'konto_ab' => '2026-12-01']))) === '/personal/einstellungen?ok=art#stundenkonto', 'Stichtag gespeichert');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-einst', 'urlaub_verfall' => '31.03.', 'urlaub_mail' => '1']));
check($wert('urlaub_mindest') === '2' && $wert('konto_ab') === '2026-12-01' && $wert('urlaub_mail') === '1', 'Urlaub speichern setzt Mindestbesetzung und Stundenkonto nicht zurück');
// Themen: ein Thema ohne sichtbaren Teil erscheint nicht, alle Teile behalten ihre Kennung
$themen = static function (string $o): array { preg_match_all('~<section class="einst-thema" id="g-([a-z]+)"|<(?:details class="fold[^"]*"|section class="card[^"]*") id="([a-z-]+)"~', $o, $m, PREG_SET_ORDER); return array_map(static fn($x) => ($x[1] ?? '') !== '' ? 'g-' . $x[1] : $x[2], $m); };
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(array_values(array_diff(['g-arbeitszeit', 'zeit', 'zeitmodelle', 'stundenkonto', 'g-urlaub', 'urlaub', 'urlaubssperren', 'g-dienstplan', 'dienstplan', 'dienst-luecken', 'mindestbesetzung', 'musterwochen', 'g-gehalt', 'rechner', 'tarif', 'arten', 'checklisten', 'erinnerungen', 'aufbewahrung'], $themen($o))) === [], 'alle Themen und Teile: ' . implode(' ', $themen($o)));
check(!str_contains($o, ' style="'), 'keine Inline-Stile');
$o = $themen(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,urlaub'));
check(in_array('stundenkonto', $o, true) && in_array('mindestbesetzung', $o, true) && in_array('urlaub', $o, true) && !array_intersect(['zeit', 'zeitmodelle', 'dienstplan', 'musterwochen', 'g-gehalt', 'arten', 'aufbewahrung'], $o), 'nur Urlaub: ' . implode(' ', $o));
$o = $themen(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,dienstplan'));
check(in_array('dienst-luecken', $o, true) && !array_intersect(['mindestbesetzung', 'g-arbeitszeit', 'g-urlaub', 'g-gehalt', 'stundenkonto'], $o), 'nur Dienstplan: ' . implode(' ', $o));
check(str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'name="urlaub_verfall_hinweis"'), 'Einstellung „verfällt nur mit Hinweis“');
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'erika', '', 'admin');
check(str_contains($o, 'class="knapp"') && str_contains($o, 'Mindestbesetzung'), 'Mindestbesetzung im Plan');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'name="urlaub_mindest_mfa"') && str_contains($o, 'name="urlaub_mindest_arzt"') && str_contains($o, 'Mindestbesetzung insgesamt'), 'Einstellungen: Mindestbesetzung je Berufsgruppe');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-mindest', 'urlaub_mindest' => '0', 'urlaub_mindest_mfa' => '40', 'urlaub_mindest_azubi' => '0', 'urlaub_mindest_arzt' => '0', 'urlaub_mindest_sonst' => '0']));
$o = aufruf($dir, '/personal/urlaub?monat=2027-01', 'erika', '', 'admin');
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin')) === '' && str_contains($o, 'class="knapp" title="Mindestbesetzung: MFA ') && str_contains($o, 'verlangt: MFA 40'), 'Plan: Mindestbesetzung der MFA unterschritten');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'urlaub-mindest', 'urlaub_mindest' => '2', 'urlaub_mindest_mfa' => '0', 'urlaub_mindest_azubi' => '0', 'urlaub_mindest_arzt' => '0', 'urlaub_mindest_sonst' => '0']));
$o = aufruf($dir, '/personal/urlaub?ansicht=konto', 'anna', 'eigenes');
check(str_contains($o, 'Mein Stundenkonto') && str_contains($o, 'Dezember 2026') && str_contains($o, 'geführt seit 01.12.2026') && !str_contains($o, 'konto-buchen'), 'Stundenkonto der MFA: ' . substr(strip_tags($o), 0, 0));
$o = aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'erika', '', 'admin', $post(['aktion' => 'konto-buchen', 'ma' => '1', 'datum' => '2026-12-01', 'stunden' => '12:30', 'grund' => 'Startwert']));
check(str_contains(ort($o), 'ok=konto') && (int)db($dir)->query('SELECT minuten FROM konto_buchungen')->fetchColumn() === 750, 'Buchung der Praxisleitung');
$o = aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'erika', '', 'admin');
check(str_contains($o, 'Stundenkonto Anna Muster') && str_contains($o, 'Startwert') && str_contains($o, '+12:30') && str_contains($o, 'value="konto-buchung-loeschen"'), 'Konto einer Person für die Praxisleitung');
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=team', 'erika', '', 'admin'), 'Stundenkonto') && !str_contains(aufruf($dir, '/personal/urlaub?ansicht=konto&ma=1', 'ben', 'eigenes'), '+12:30'), 'Übersicht mit Stundenkonto; fremdes Konto nicht ohne Recht');
// Urlaubssperre: anlegen nur mit Recht, sperrt den Antrag, die Praxisleitung trägt weiter ein
check(str_contains(ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'sperre-neu', 'von' => '2027-07-05', 'bis' => '2027-07-09']))), 'fehler='), 'Urlaubssperre nicht ohne Recht');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'sperre-neu', 'von' => '2027-07-05', 'bis' => '2027-07-09', 'grund' => 'Quartalsbeginn', 'fuer' => '']));
check(ort($o) === '/personal/einstellungen?ok=sperre-neu#urlaubssperren', 'Urlaubssperre eingetragen: ' . ort($o));
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'id="urlaubssperren"') && str_contains($o, 'Quartalsbeginn') && str_contains($o, 'value="sperre-loeschen"') && str_contains($o, 'data-loeschen'), 'Urlaubssperren in den Einstellungen');
$o = ort(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-antrag', 'art' => 'urlaub', 'von' => '2027-07-08', 'bis' => '2027-07-13'])));
check(str_contains($o, 'fehler=') && str_contains(urldecode($o), 'Urlaubssperre'), 'Antrag in der Urlaubssperre abgelehnt: ' . $o);
$o = aufruf($dir, '/personal/urlaub?neu=1', 'anna', 'eigenes');
check(str_contains($o, 'id="pe-sperren"') && str_contains($o, 'Quartalsbeginn') && str_contains($o, '"sperre":["2027-07-05"'), 'Antragsformular nennt die Urlaubssperre');
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&jahr=2027', 'anna', 'eigenes'), 'Urlaubssperre: Quartalsbeginn'), 'Urlaubssperre in „Mein Jahr“');
$sid = (int)db($dir)->query('SELECT MAX(id) FROM urlaubssperren')->fetchColumn();
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'sperre-loeschen', 'id' => (string)$sid]))) === '/personal/einstellungen?ok=sperre-weg#urlaubssperren' && (int)db($dir)->query('SELECT COUNT(*) FROM urlaubssperren')->fetchColumn() === 0, 'Urlaubssperre gelöscht');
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

// ---- Dienstplan (heute: Freitag, 04.12.2026; geplant wird die Woche ab 07.12.) ----------------------------------------------
$dp = '/personal/dienstplan?woche=2026-12-07';
$o = aufruf($dir, $dp, 'erika', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Dienstplan</h1>') && str_contains($o, 'Woche 50') && str_contains($o, 'tag warn">Entwurf') && str_contains($o, 'pe-dp-plus') && !str_contains($o, 'value="dienst-veroeffentlichen"') && str_contains($o, 'Diese Woche ist noch leer. Womit füllen?')
    && !str_contains($o, 'Nach Arbeitsplätzen'), 'Dienstplan als Entwurf, ohne Arbeitsplätze keine zweite Ansicht');
check(str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'noch keine angelegt'), 'Einstellungen: noch keine Arbeitsplätze aus Aufgaben');
mkdir("$dir/austausch", 0700);
file_put_contents("$dir/austausch/plaetze.json", json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Anmeldung'], ['id' => 5, 'name' => 'Labor <b>']]]));
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'schicht-speichern', 'id' => '0', 'name' => 'Früh', 'von' => '7:30', 'bis' => '13:00', 'pause' => '15']))) === '/personal/einstellungen?ok=schicht#dienstplan', 'Schicht angelegt');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'id="dienstplan"') && str_contains($o, 'Anmeldung, Labor &lt;b&gt;') && str_contains($o, 'value="Früh"') && !str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,akte'), 'id="dienstplan"'), 'Einstellungen des Dienstplans nur mit dem Recht');
check(str_contains($o, 'name="mitarbeiter"') && str_contains($o, 'Gilt für') && str_contains($o, '<option value="0" selected>alle</option>'), 'Schicht: Auswahl „Gilt für“');
check(!str_contains(aufruf($dir, $dp . '&ma=1&tag=2026-12-07', 'erika', '', 'admin'), '<optgroup'), 'ohne eigene Schichten keine Zwischenüberschriften in der Auswahl');
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'schicht-speichern', 'id' => '0', 'name' => 'Annas <b> Zeit', 'von' => '8', 'bis' => '12', 'mitarbeiter' => '1']))) === '/personal/einstellungen?ok=schicht#dienstplan', 'Schicht für eine Person angelegt');
$o = aufruf($dir, $dp . '&ma=1&tag=2026-12-07', 'erika', '', 'admin');
$p1 = strpos($o, '<optgroup label="Schichten von Anna Muster &lt;b&gt;"><option value="2" data-schicht="{&quot;von&quot;:&quot;8:00&quot;,&quot;bis&quot;:&quot;12:00&quot;,&quot;p1von&quot;:&quot;&quot;');
$p1b = strpos($o, 'Annas &lt;b&gt; Zeit (8:00–12:00)</option></optgroup>');
// Gehalt und Kosten: Filter nach Art, Spalte „mit Krankheit“
$gk = aufruf($dir, '/personal/team?ansicht=gehalt&art=azubi', 'erika', '', 'admin');
check(str_contains($gk, 'Gehalt und Kosten – Auszubildende/r') && str_contains($gk, 'mit Krankheit') && str_contains($gk, 'Ben Beispiel') && !str_contains($gk, 'reiter=vertrag"><strong>Anna Muster')
    && str_contains($gk2 = aufruf($dir, '/personal/team?ansicht=gehalt&art=unsinn', 'erika', '', 'admin'), 'reiter=vertrag"><strong>Anna Muster') && str_contains($gk2, 'Krankheitstage in den letzten 12 Monaten'), 'Gehalt und Kosten nach Art gefiltert');
// Einstellungen: Schichten nach „Für alle“ und Person geordnet, jede als Zeile zum Aufklappen; Wochenplan nach Gruppe filterbar
$e = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
$g1 = strpos($e, '<h4 class="pe-schicht-gruppe">Für alle');
$g2 = strpos($e, '<h4 class="pe-schicht-gruppe">Anna Muster &lt;b&gt;');
check($g1 !== false && $g2 !== false && $g1 < $g2 && str_contains($e, '<details class="pe-schicht"><summary><strong>Annas &lt;b&gt; Zeit</strong><span>8:00–12:00</span>') && str_contains($e, 'Neue Schicht anlegen'), 'Schichten in den Einstellungen geordnet');
$f = aufruf($dir, $dp . '&gruppe=azubi', 'erika', '', 'admin');
check(str_contains($f, 'class="vg-chip on" aria-current="true"') && str_contains($f, 'Ben Beispiel<small') && !str_contains($f, 'Anna Muster &lt;b&gt;<small') && !str_contains(aufruf($dir, $dp . '&gruppe=Unsinn', 'erika', '', 'admin'), 'gruppe=Unsinn'), 'Wochenplan: Filter nach MFA, Azubi, Arzt; unbekannter Wert verworfen');
$p2 = strpos($o, '<optgroup label="Für alle"><option value="1" data-schicht="{&quot;von&quot;:&quot;7:30&quot;');
// Die Auswahl trägt die Werte der Schicht mit (personal.js füllt damit Uhrzeit, Pausen und Arbeitsplätze in die Felder)
check(str_contains($o, 'data-pe-schicht') && str_contains((string)file_get_contents(__DIR__ . '/../public/assets/personal.js'), "select[data-pe-schicht]") && str_contains((string)file_get_contents(__DIR__ . '/../public/assets/personal.js'), "'p1von', 'p1bis'"), 'Schichtwahl füllt die Felder (Pausen eingeschlossen)');
check($p1 !== false && $p1b !== false && $p2 !== false && $p1 < $p2, 'Auswahl: zuerst die Schichten der Person, darunter die für alle');
$x = aufruf($dir, $dp . '&ma=2&tag=2026-12-07', 'erika', '', 'admin');
check(!str_contains($x, 'Annas') && !str_contains($x, '<optgroup') && str_contains($x, 'Früh (7:30–13:00'), 'andere Person sieht nur die Schichten für alle');
check(str_contains(urldecode(ort(aufruf($dir, $dp, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '2', 'id' => '0', 'datum' => '2026-12-07', 'schicht' => '2'])))), 'andere Person'), 'fremde Schicht abgelehnt');
check(str_contains($o, 'id="dp-tag"') && str_contains($o, 'Anna Muster') && str_contains($o, 'Früh (7:30–13:00, Pause 15 Min.)') && str_contains($o, 'name="p1von"') && str_contains($o, 'name="w1um"') && str_contains($o, 'name="w4platz"') && !str_contains($o, 'name="platz2"') && str_contains($o, 'Arbeitsplatz wechselt im Laufe des Dienstes') && str_contains($o, '<option value="5">Labor &lt;b&gt;</option>') && str_contains($o, 'Nach Arbeitsplätzen'), 'Karte zum Eintragen');
check(ortR(aufruf($dir, $dp, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '1', 'id' => '0', 'datum' => '2026-12-07', 'schicht' => '1', 'platz' => '3']))) === $dp . '&ok=dienst', 'Dienst eingetragen');
check(str_contains(ort(aufruf($dir, $dp, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '1', 'id' => '0', 'datum' => '2026-12-07', 'von' => '12', 'bis' => '14']))), 'fehler='), 'Überschneidung als Fehlermeldung');
check(str_contains(ort(aufruf($dir, $dp, 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'dienst-speichern', 'ma' => '1', 'id' => '0', 'datum' => '2026-12-08', 'von' => '8', 'bis' => '12']))), 'fehler=')
    && str_contains(ort(aufruf($dir, $dp, 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'dienst-veroeffentlichen', 'woche' => '2026-12-07']))), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM dienste')->fetchColumn() === 1, 'ohne Recht weder eintragen noch veröffentlichen');
$o = aufruf($dir, $dp, 'anna', 'eigenes');
check(str_contains($o, 'noch nicht veröffentlicht') && !str_contains($o, '7:30–13:00') && !str_contains($o, 'Entwurf'), 'Entwurf bleibt für das Team unsichtbar');
$o = aufruf($dir, $dp, 'erika', '', 'admin');
check(!str_contains($o, 'class="pe-bk') && !str_contains($o, 'Pause im Streifen') && str_contains($o, 'title="Dienst ändern: 7:30–13:00 · Pause 15 Min., Anmeldung"') && preg_match('#<a class="pe-dienst pe-d f1"[^>]*><b>Früh</b><span>Anmeldung</span></a>#', $o) === 1
    && str_contains($o, 'zeit=2026-12-07#dp-zeit') && !str_contains($o, 'style=') && str_contains($o, '5:15 / 30:00') && str_contains($o, '1 Lücke:') && str_contains($o, '>Mo Labor &lt;b&gt;</a>') && str_contains($o, 'value="dienst-vorlage-speichern"'), 'Dienst im Plan, Stunden gegen das Wochensoll, unbesetzter Platz');
check(ort(aufruf($dir, $dp, 'erika', '', 'admin', $post(['aktion' => 'dienst-veroeffentlichen', 'woche' => '2026-12-07']))) === $dp . '&ok=dienst-offen', 'veröffentlicht');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(count(array_filter($h, fn($x) => $x['titel'] === 'Neuer Dienstplan' && $x['link'] === '/personal/dienstplan?woche=2026-12-07')) === 1, 'Hinweis auf den neuen Plan');
$plan = json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true);
check($plan['tage'] === ['2026-12-07' => ['anna' => [[450, 780, 3]]]], 'Aufgaben bekommt den veröffentlichten Dienst');
$o = aufruf($dir, $dp, 'anna', 'eigenes');
check(str_contains($o, '<span class="pe-dienst pe-d f1" title="7:30–13:00 · Pause 15 Min., Anmeldung"><b>Früh</b><span>Anmeldung</span></span>') && !str_contains($o, 'Lücke') && !str_contains($o, 'data-dienst') && !str_contains($o, 'id="dp-tag"') && str_contains($o, 'Meine Dienste in dieser Woche') && str_contains($o, 'value="tausch-anbieten"') && !str_contains($o, 'pe-dp-plus') && !str_contains($o, 'dienst-veroeffentlichen'), 'eigene Dienste, Tausch anbieten, nichts zum Schreiben');
check(count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), fn($x) => $x['titel'] === 'Neuer Dienstplan')) === 0, 'angesehen: Hinweis weg');
// Tausch: Anna bietet an, Ben übernimmt, die Praxisleitung bestätigt
check(ort(aufruf($dir, $dp, 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'tausch-anbieten', 'dienst' => '1', 'notiz' => 'Termin <b>']))) === $dp . '&ok=tausch-an', 'zum Tausch angeboten');
// ---- Sonderöffnung und stundenweise Schließung im Dienstplan ----
$verbVor = (string)file_get_contents("$dir/verbindungen/personal.json");
file_put_contents("$dir/verbindungen/personal.json", json_encode(['zeiten' => ['format' => 1, 'ereignisse' => [
    ['id' => 's1', 'art' => 'sonder', 'titel' => 'Impfsamstag', 'von' => '2026-12-12', 'bis' => '2026-12-12', 'zeiten' => ['09:00-12:00'], 'stunden' => []],
    ['id' => 'z2', 'art' => 'fortbildung', 'titel' => 'Teamfortbildung', 'von' => '2026-12-09', 'bis' => '2026-12-09', 'stunden' => ['14:00-18:00']]]]]));
$vor = (int)db($dir)->query('SELECT COUNT(*) FROM dienste')->fetchColumn();
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-07&zeit=2026-12-09', 'erika', '', 'admin');
check(str_contains($o, '<span class="pe-dp-zu sonder">Sonderöffnung 9–12 Uhr</span>') && substr_count($o, '<span class="pe-dp-zu teil">Praxis zu 14–18 Uhr</span>') === 2 && str_contains($o, '12.12.'), 'Dienstplan zeigt Sonderöffnung (auch am Samstag) und geschlossene Stunden');
check((int)db($dir)->query('SELECT COUNT(*) FROM dienste')->fetchColumn() === $vor && !str_contains($o, 'Teamfortbildung'), 'Dienste bleiben, wie sie sind');
file_put_contents("$dir/verbindungen/personal.json", $verbVor);
$tt = '/personal/dienstplan?ansicht=tausch';
$o = aufruf($dir, $tt, 'ben', 'eigenes');
check(str_contains($o, 'Dienst von Anna Muster') && str_contains($o, '„Termin &lt;b&gt;“') && str_contains($o, 'value="tausch-uebernehmen"') && str_contains($o, 'Tausch <span class="zaehler leise" title="angeboten">1</span>') && str_contains($o, 'wartet, bis jemand übernimmt'), 'Angebot für Kollegen');
check(str_contains(aufruf($dir, $tt, 'anna', 'eigenes'), 'Angebot zurückziehen') && !str_contains(aufruf($dir, $tt, 'anna', 'eigenes'), 'tausch-uebernehmen'), 'eigenes Angebot: nur zurückziehen');
check(count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes')), fn($x) => $x['titel'] === '1 Dienst zum Tausch angeboten')) === 1, 'Hinweis für Kollegen');
check(ort(aufruf($dir, $tt, 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'tausch-uebernehmen', 'id' => '1']))) === $tt . '&ok=tausch-nimmt', 'übernommen');
check(str_contains(ort(aufruf($dir, $tt, 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'tausch-entscheiden', 'id' => '1', 'ja' => '1']))), 'fehler='), 'bestätigen nur mit Recht');
$o = aufruf($dir, $tt, 'erika', '', 'admin');
check(str_contains($o, 'übernimmt: Ben Beispiel') && str_contains($o, 'value="tausch-entscheiden"') && count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin')), fn($x) => $x['titel'] === '1 Tausch wartet auf Bestätigung')) === 1, 'Praxisleitung sieht den Tausch');
check(ort(aufruf($dir, $tt, 'erika', '', 'admin', $post(['aktion' => 'tausch-entscheiden', 'id' => '1', 'ja' => '1']))) === $tt . '&ok=tausch-ja' && (int)db($dir)->query('SELECT mitarbeiter FROM dienste WHERE id = 1')->fetchColumn() === 2, 'bestätigt: Dienst gehört Ben');
check(str_contains(aufruf($dir, $dp, 'anna', 'eigenes'), 'wurde bestätigt von Dr. med. Erika Beispiel') && !str_contains(aufruf($dir, $dp, 'anna', 'eigenes'), 'wurde bestätigt'), 'Entscheidung einmal gemeldet');
// Nach Arbeitsplätzen
$o = aufruf($dir, $dp . '&ansicht=plaetze', 'erika', '', 'admin');
check(str_contains($o, '<b>Ben Beispiel</b><span>Früh</span>') && str_contains($o, 'class="pe-dp-fehlt" href="/personal/dienstplan?ansicht=plaetze&amp;woche=2026-12-07&amp;luecke=p5-2026-12-07#dp-tag">fehlt</a>') && str_contains($o, 'Nicht eingeteilt') && str_contains($o, 'Anna Muster'), 'Ansicht nach Arbeitsplätzen');
// Musterwoche und Kopieren
check(ort(aufruf($dir, $dp, 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage-speichern', 'woche' => '2026-12-07', 'vorlage' => '0', 'name' => 'Unterbesetzt <b>']))) === $dp . '&ok=dienst-muster', 'Musterwoche gespeichert');
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin');
check(str_contains($o, '<option value="1">Unterbesetzt &lt;b&gt;</option>') && str_contains($o, 'Musterwoche anwenden') && str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'value="dienst-vorlage-loeschen"'), 'Musterwoche zur Auswahl und in den Einstellungen');
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage', 'woche' => '2026-12-14', 'vorlage' => '1']));
check(str_contains(urldecode(ort($o)), '1 Dienst übernommen') && (int)db($dir)->query("SELECT COUNT(*) FROM dienste WHERE datum = '2026-12-14' AND mitarbeiter = 2")->fetchColumn() === 1, 'Musterwoche angewendet');
check(str_contains(urldecode(ort(aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin', $post(['aktion' => 'dienst-kopieren', 'woche' => '2026-12-14'])))), 'Nichts übernommen'), 'Kopieren in belegte Tage trägt nichts ein');
// Muster über mehrere Wochen
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin');
check(!str_contains($o, 'name="start"') && str_contains($o, 'name="anzahl"') && str_contains($o, '<option value="1:1">ersetzen: Unterbesetzt &lt;b&gt;</option>') && str_contains($o, '<option value="1:2">Unterbesetzt &lt;b&gt; – als Woche 2 anhängen</option>'), 'Muster: Woche ersetzen oder anhängen');
check(ort(aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage-speichern', 'woche' => '2026-12-14', 'vorlage' => '1:2']))) === '/personal/dienstplan?woche=2026-12-14&ok=dienst-muster', 'zweite Woche angehängt');
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-21', 'erika', '', 'admin');
check(str_contains($o, 'Unterbesetzt &lt;b&gt; (2 Wochen, jetzt Woche 1)') && str_contains($o, 'name="start"') && str_contains($o, '<option value="2">mit Woche 2</option>')
    && str_contains(aufruf($dir, '/personal/dienstplan?woche=2026-12-14', 'erika', '', 'admin'), 'als Woche 3 anhängen'), 'Wechsel über zwei Wochen zur Auswahl');
$o = aufruf($dir, '/personal/dienstplan?woche=2026-12-21', 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage', 'woche' => '2026-12-21', 'vorlage' => '1', 'start' => '2', 'anzahl' => '2']));
check(str_contains(urldecode(ort($o)), 'übernommen') && db($dir)->query('SELECT beginn FROM dienst_vorlagen WHERE id = 1')->fetchColumn() === '2026-12-14', 'Muster für zwei Wochen angewendet, Lauf gemerkt');
check(str_contains(urldecode(ort(aufruf($dir, '/personal/dienstplan?woche=2026-12-21', 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage', 'woche' => '2026-12-21', 'vorlage' => '1', 'anzahl' => '99'])))), '1 bis 26'), 'zu viele Wochen abgelehnt');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'wiederholt sich nach 2 Wochen') && str_contains($o, 'value="dienst-vorlage-kuerzen"'), 'Einstellungen zeigen den Wechsel');
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'dienst-vorlage-kuerzen', 'id' => '1']))) === '/personal/einstellungen?ok=dienst-muster-kurz#musterwochen' && !str_contains(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin'), 'dienst-vorlage-kuerzen"'), 'letzte Woche entfernt');
db($dir)->exec("DELETE FROM dienste WHERE datum > '2026-12-20'");
// Krankmeldung nimmt den Dienst heraus
aufruf($dir, '/personal/urlaub', 'erika', '', 'admin', $post(['aktion' => 'urlaub-antrag', 'ma' => '2', 'art' => 'krank', 'von' => '2026-12-07', 'bis' => '2026-12-07']));
check((int)db($dir)->query("SELECT COUNT(*) FROM dienste WHERE datum = '2026-12-07'")->fetchColumn() === 0, 'Abwesenheit räumt den Dienst');
check(str_contains(aufruf($dir, $dp, 'ben', 'eigenes'), 'Dienstplan geändert') === false && count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes')), fn($x) => in_array($x['titel'], ['Neuer Dienstplan', 'Dienstplan geändert'], true))) === 0, 'Plan angesehen');
// Balken, Pause mit Uhrzeit, Arbeitsplatz je Block und Tagesansicht (05.12.2026)
$db = '/personal/dienstplan?woche=2027-10-11';
check(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'schicht-speichern', 'id' => '0', 'name' => 'Ganztags', 'von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => '3', 'w1um' => '13:00', 'w1platz' => '5']))) === '/personal/einstellungen?ok=schicht#dienstplan', 'Schicht mit Pause und Platzwechsel');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'value="Ganztags"') && str_contains($o, 'name="p1von" value="12:00"') && str_contains($o, '<option value="5" selected>Labor &lt;b&gt;</option>'), 'Schicht zeigt Pause und zweiten Arbeitsplatz');
$ganz = (string)db($dir)->query("SELECT id FROM schichten WHERE name = 'Ganztags'")->fetchColumn();
check(ortR(aufruf($dir, $db, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '1', 'id' => '0', 'datum' => '2027-10-11', 'schicht' => $ganz]))) === $db . '&ok=dienst', 'Dienst mit der Schicht');
check(ortR(aufruf($dir, $db, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '2', 'id' => '0', 'datum' => '2027-10-11', 'von' => '8', 'bis' => '12', 'platz' => '3']))) === $db . '&ok=dienst', 'zweiter Dienst am Tag');
check(str_contains(urldecode(ort(aufruf($dir, $db, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '2', 'id' => '0', 'datum' => '2027-10-12', 'von' => '8', 'bis' => '12', 'p1von' => '7', 'p1bis' => '9'])))), 'innerhalb des Dienstes'), 'Pause außerhalb als Fehlermeldung');
$o = aufruf($dir, $db, 'erika', '', 'admin');
check(str_contains($o, 'title="Dienst ändern: 7:30–16:30 · Pause 12:00–13:00, Anmeldung → Labor &lt;b&gt;"') && str_contains($o, '<b>Ganztags</b><span>Anmeldung → Labor &lt;b&gt;</span></a>') && str_contains($o, '<b class="z">8:00–12:00</b><span>') && str_contains($o, 'Wochentag antippen')
    && !str_contains($o, 'id="dp-zeit"') && !str_contains($o, 'luecke=') && str_contains($o, '>1 in der Woche ab 07.12.</a>') && !str_contains($o, 'style='), 'Karte nur mit Schicht und beiden Plätzen, genaue Zeiten im title; ohne feste Schicht mit Uhrzeit');
$o = aufruf($dir, $db . '&ma=1&tag=2027-10-11', 'erika', '', 'admin');
check(str_contains($o, 'name="p1von" value="12:00"') && str_contains($o, 'name="p1bis" value="13:00"') && str_contains($o, 'name="pause" value=""'), 'Karte zum Ändern zeigt die Pause mit Uhrzeit');
$o = aufruf($dir, $db . '&zeit=2027-10-11', 'erika', '', 'admin');
check(str_contains($o, 'id="dp-zeit"') && str_contains($o, '<svg class="pe-bk gross"') && str_contains($o, '<text x="5" y="50%">Pause</text>') && str_contains($o, 'class="pe-bk achse"') && str_contains($o, 'class="on" aria-current="true">Mo 11.10.')
    && str_contains($o, '<text class="nm" x="25%" y="50%">2</text>') && str_contains($o, '<text class="n1" x="45.83%" y="50%">0</text>') && str_contains($o, 'Nur eine Person oder niemand: 7:30–8:00, 12:00–13:00, 13:00–16:30') && str_contains($o, 'ma=1&amp;tag=2027-10-11#dp-tag') && !str_contains($o, 'style='), 'Tagesansicht mit Zeitleiste und Zahl der Anwesenden');
check(!str_contains(aufruf($dir, $db . '&zeit=2027-10-11', 'anna', 'eigenes'), 'id="dp-zeit"') && !str_contains(aufruf($dir, $db . '&zeit=2099-01-01', 'erika', '', 'admin'), 'id="dp-zeit"'), 'Tagesansicht nicht im Entwurf fürs Team, nicht für fremde Tage');
aufruf($dir, $db, 'erika', '', 'admin', $post(['aktion' => 'dienst-veroeffentlichen', 'woche' => '2027-10-11']));
$o = aufruf($dir, $db . '&zeit=2027-10-11', 'anna', 'eigenes');
check(str_contains($o, 'id="dp-zeit"') && !str_contains($o, '#dp-tag') && str_contains($o, 'Mo 11.10. · 7:30–16:30 · Pause 12:00–13:00</strong> Anmeldung → Labor &lt;b&gt;'), 'Team sieht die Tagesansicht ohne Bearbeiten; eigene Dienste mit Pause und Plätzen');
db($dir)->exec("INSERT INTO schichten (name, von, bis, pause) VALUES ('Nachmittag', 780, 990, 0)");
check(str_contains(aufruf($dir, '/personal/dienstplan?ansicht=plaetze&woche=2027-10-11', 'erika', '', 'admin'), '<b>Anna Muster &lt;b&gt;</b><span class="z">13:00–16:30</span>'), 'Nach Arbeitsplätzen: der Block steht bei seinem Platz, mit Uhrzeit statt des Namens einer zufällig gleich langen Schicht');
db($dir)->exec("DELETE FROM schichten WHERE name = 'Nachmittag'");
aufruf($dir, $db, 'erika', '', 'admin', $post(['aktion' => 'dienst-entwurf', 'woche' => '2027-10-11']));
db($dir)->exec("DELETE FROM dienste WHERE datum >= '2027-10-11' AND datum <= '2027-10-17'");

// Feste Stunden je Tag im Vertragsstand; Recht „dienstplan“ allein
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=vertrag&v=neu', 'erika', '', 'admin'), 'name="ts[1]"'), 'Stunden je Tag im Vertragsstand');
$o = aufruf($dir, $dp, 'ben', 'dienstplan');
check(str_contains($o, '#CODE=200') && str_contains($o, 'value="dienst-entwurf"') && str_contains(aufruf($dir, '/personal/team', 'ben', 'dienstplan'), '#CODE=403') && str_contains(aufruf($dir, '/personal/einstellungen', 'ben', 'dienstplan'), 'id="dienstplan"'), 'Recht „dienstplan“ allein');
check(ort(aufruf($dir, $dp, 'ben', 'dienstplan', 'mitarbeiter', $post(['aktion' => 'dienst-entwurf', 'woche' => '2026-12-07']))) === $dp . '&ok=dienst-entwurf' && json_decode((string)file_get_contents("$dir/austausch/dienstplan.json"), true)['tage'] === [], 'zurück in den Entwurf');
// Ruhezeit und Höchstarbeitszeit: Warnung im Plan, in der Tageskarte und Rückfrage vor dem Veröffentlichen
$dw = '/personal/dienstplan?woche=2026-12-21';
check(!str_contains(aufruf($dir, $dw, 'erika', '', 'admin'), 'Arbeitszeit prüfen'), 'ohne Dienste keine Warnung');
aufruf($dir, $dw, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '2', 'id' => '0', 'datum' => '2026-12-21', 'von' => '11', 'bis' => '22', 'pause' => '30']));
aufruf($dir, $dw, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '2', 'id' => '0', 'datum' => '2026-12-22', 'von' => '7', 'bis' => '12']));
$o = aufruf($dir, $dw, 'erika', '', 'admin');
check(str_contains($o, 'Arbeitszeit prüfen (2)') && str_contains($o, 'class="pe-dp-warn"') && str_contains($o, 'Ruhezeit 9:00') && str_contains($o, '10:30 Std. Arbeitszeit geplant (höchstens 10)') && str_contains($o, '2 Hinweise zu Ruhezeit oder Höchstarbeitszeit sind offen. Trotzdem veröffentlichen?'), 'Warnungen im Wochenplan');
$o = aufruf($dir, $dw . '&ma=2&tag=2026-12-22', 'erika', '', 'admin');
check(str_contains($o, '<p class="pe-dp-warn">Ruhezeit nach dem Dienst am Vortag nur 9:00 Std. (mindestens 11)</p>') && !str_contains($o, '<p class="pe-dp-warn">10:30'), 'Warnung in der Tageskarte nur für diesen Tag');
check(ort(aufruf($dir, $dw, 'erika', '', 'admin', $post(['aktion' => 'dienst-veroeffentlichen', 'woche' => '2026-12-21']))) === $dw . '&ok=dienst-offen', 'Veröffentlichen bleibt möglich');
check(!str_contains(aufruf($dir, $dw, 'anna', 'eigenes'), 'Arbeitszeit prüfen'), 'Warnungen nur für die Praxisleitung');
// Tausch: Anna übernimmt Bens späten Montag und hat am Dienstag früh Dienst → Warnung und Rückfrage beim Bestätigen, keine Sperre
aufruf($dir, $dw, 'erika', '', 'admin', $post(['aktion' => 'dienst-speichern', 'ma' => '1', 'id' => '0', 'datum' => '2026-12-22', 'von' => '6', 'bis' => '10']));
$spaet = (string)db($dir)->query("SELECT id FROM dienste WHERE mitarbeiter = 2 AND datum = '2026-12-21'")->fetchColumn();
check(ort(aufruf($dir, $dw, 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'tausch-anbieten', 'dienst' => $spaet]))) === $dw . '&ok=tausch-an', 'späten Dienst angeboten');
$tid = (string)db($dir)->query('SELECT MAX(id) FROM tausch')->fetchColumn();
check(str_contains(ort(aufruf($dir, $tt, 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'tausch-uebernehmen', 'id' => $tid]))), 'ok='), 'Anna übernimmt');
$o = aufruf($dir, $tt, 'erika', '', 'admin');
check(str_contains($o, '<p class="pe-dp-warn">Anna Muster &lt;b&gt;: Di 22.12. Ruhezeit nach dem Dienst am Vortag nur 8:00 Std. (mindestens 11)</p>') && str_contains($o, 'Ruhezeit oder Höchstarbeitszeit nicht ein. Trotzdem bestätigen?'), 'Warnung beim Bestätigen des Tauschs');
check(!str_contains(aufruf($dir, $tt, 'ben', 'eigenes'), 'pe-dp-warn'), 'Warnung zum Tausch nur für die Praxisleitung');
check(ort(aufruf($dir, $tt, 'erika', '', 'admin', $post(['aktion' => 'tausch-entscheiden', 'id' => $tid, 'ja' => '1']))) === $tt . '&ok=tausch-ja' && (string)db($dir)->query('SELECT mitarbeiter FROM dienste WHERE id = ' . (int)$spaet)->fetchColumn() === '1', 'Bestätigen bleibt möglich');
// ---- Tageskarte, Umlegen, Rückgängig, Ausfall mit Vorschlägen (Woche ab 18.01.2027) --------------------------------------------
db($dir)->exec("DELETE FROM dienste WHERE datum > '2026-12-20'");
$dx = '/personal/dienstplan?woche=2027-01-18';
$tue = static fn(array $f, string $wer = 'erika', string $rechte = '', string $rolle = 'admin', string $ziel = '/personal/dienstplan?woche=2027-01-18') => aufruf($dir, $ziel, $wer, $rechte, $rolle, $post($f));
$bild = static fn(): array => db($dir)->query("SELECT * FROM dienste WHERE datum >= '2027-01-18' ORDER BY id")->fetchAll();
check(ortR($tue(['aktion' => 'dienst-schicht', 'ma' => '1', 'id' => '0', 'datum' => '2027-01-18', 'schicht' => '1'])) === $dx . '&ok=dienst' && $bild()[0]['von'] == 450 && $bild()[0]['platz'] == 0, 'ein Klick auf die Schicht trägt ein');
$n1 = (string)$bild()[0]['id'];
check(ortR($tue(['aktion' => 'dienst-platz', 'id' => $n1, 'platz' => '3'])) === $dx . '&ok=dienst' && $bild()[0]['platz'] == 3, 'ein Klick auf den Arbeitsplatz');
check(str_contains(ort($tue(['aktion' => 'dienst-schicht', 'ma' => '1', 'id' => '0', 'datum' => '2027-01-19', 'schicht' => '1'], 'anna', 'eigenes', 'mitarbeiter')), 'fehler=') && str_contains(ort($tue(['aktion' => 'dienst-bewegen', 'id' => $n1, 'zma' => '1', 'ztag' => '2027-01-19'], 'anna', 'eigenes', 'mitarbeiter')), 'fehler=')
    && str_contains(ort($tue(['aktion' => 'dienst-platz', 'id' => $n1, 'platz' => '5'], 'anna', 'eigenes', 'mitarbeiter')), 'fehler=') && count($bild()) === 1 && $bild()[0]['platz'] == 3, 'ohne Recht keine der Schaltflächen');
$o = aufruf($dir, $dx . '&ma=1&tag=2027-01-18', 'erika', '', 'admin');
check(str_contains($o, 'aria-pressed="true"') && str_contains($o, '>Frei</button>') && str_contains($o, '<summary class="vg-chip">Krank</summary>') && str_contains($o, 'Andere Uhrzeit, Pause, Wechsel, Notiz') && str_contains($o, 'Verschieben oder tauschen') && str_contains($o, 'Zweiter Dienst an diesem Tag') && !str_contains($o, 'style='), 'Tageskarte');
check(strpos($o, '<h4>Arbeitsplatz</h4>') < strpos($o, '<h4>Abwesend</h4>') && strpos($o, '<h4>Abwesend</h4>') < strpos($o, 'Andere Uhrzeit, Pause, Wechsel, Notiz') && substr_count($o, '<h4>Abwesend</h4>') === 1, '„Abwesend“ gleich unter dem Arbeitsplatz');
$o = aufruf($dir, $dx . '&ma=1&tag=2027-01-18', 'ben', 'dienstplan');
check(str_contains($o, '>Frei</button>') && !str_contains($o, 'value="urlaub-antrag"') && str_contains($o, 'wer das Recht für den Urlaub hat'), 'ohne das Recht „urlaub“ keine Abwesenheit über den Dienstplan');
$tue(['aktion' => 'urlaub-antrag', 'ma' => '1', 'art' => 'krank', 'von' => '2027-01-18', 'bis' => '2027-01-18'], 'ben', 'dienstplan', 'mitarbeiter');
check((int)db($dir)->query("SELECT COUNT(*) FROM abwesenheiten WHERE mitarbeiter = 1 AND von = '2027-01-18'")->fetchColumn() === 0 && count($bild()) === 1, 'auch nicht am Formular vorbei');
db($dir)->exec("DELETE FROM abwesenheiten WHERE mitarbeiter = 2 AND von = '2027-01-18'");
// Umlegen: freies Feld sofort; „Rückgängig“ stellt genau den alten Stand her
$alt = $bild();
$o = $tue(['aktion' => 'dienst-bewegen', 'id' => $n1, 'zma' => '1', 'ztag' => '2027-01-19', 'weise' => '']);
check(preg_match('/&ma=1&tag=2027-01-19&ok=dienst&rueck=([0-9a-f]{16})$/', ort($o), $mm) === 1 && $bild()[0]['datum'] === '2027-01-19' && $bild()[0]['id'] == $n1, 'Dienst auf einen freien Tag gelegt');
$o = aufruf($dir, ort($o), 'erika', '', 'admin');
check(str_contains($o, 'data-dp-rueck') && str_contains($o, 'Verschoben: Anna Muster &lt;b&gt; Mo 18.01. → Di 19.01.') && str_contains($o, 'value="dienst-rueck"') && !str_contains(aufruf($dir, $dx . '&rueck=' . $mm[1], 'ben', 'dienstplan'), 'data-dp-rueck'), 'Meldung mit Rückgängig, nur für die Person selbst');
check(str_contains(ort($tue(['aktion' => 'dienst-rueck', 'rueck' => $mm[1]], 'ben', 'dienstplan', 'mitarbeiter')), 'fehler='), 'fremder Schritt nicht zurückzunehmen');
$tue(['aktion' => 'dienst-rueck', 'rueck' => $mm[1]]);
check($bild() == $alt, 'Rückgängig: genau der Stand davor');
// Belegt: fragt nach, tauscht erst nach der Antwort
$tue(['aktion' => 'dienst-schicht', 'ma' => '2', 'id' => '0', 'datum' => '2027-01-18', 'schicht' => '1']);
$alt = $bild();
$o = $tue(['aktion' => 'dienst-bewegen', 'id' => $n1, 'zma' => '2', 'ztag' => '2027-01-18', 'weise' => '']);
check(ort($o) === '/personal/dienstplan?woche=2027-01-18&zug=' . $n1 . '&zma=2&ztag=2027-01-18#dp-tag' && $bild() == $alt, 'belegtes Feld: noch nichts geschehen');
$o = aufruf($dir, substr(ort($o), 0, -7), 'erika', '', 'admin');
check(str_contains($o, 'Dort steht schon: 7:30–13:00') && str_contains($o, '>Tauschen</button>') && str_contains($o, 'Dazulegen geht nicht: die Zeiten überschneiden sich'), 'Karte zum Umlegen');
$tue(['aktion' => 'dienst-bewegen', 'id' => $n1, 'zma' => '2', 'ztag' => '2027-01-18', 'weise' => 'tauschen']);
check(array_column($bild(), 'mitarbeiter', 'id') == [$n1 => 2, $alt[1]['id'] => 1], 'getauscht');
// Ausfall über den Dienstplan: die Karte zeigt die freien Dienste, der Vorschlag teilt ein, nach dem Neuladen steht die Lücke noch da
$o = $tue(['aktion' => 'urlaub-antrag', 'ma' => '1', 'art' => 'krank', 'von' => '2027-01-18', 'bis' => '2027-01-19']);
check(preg_match('/^\/personal\/dienstplan\?woche=2027-01-18&ausfall=(\d+)&/', ort($o), $mm) === 1 && count($bild()) === 1, 'Krankmeldung führt zu den frei gewordenen Diensten: ' . ort($o));
$o = aufruf($dir, ort($o), 'erika', '', 'admin');
check(str_contains($o, 'pe-wegmeldung" role="status" data-dp-rueck'), 'Meldung nach der Krankmeldung als Leiste unten am Rand');
check(str_contains($o, 'Anna Muster &lt;b&gt; fehlt') && str_contains($o, 'bis Di 19.01.') && str_contains($o, 'Niemand ist frei.') && str_contains($o, 'andere Berufsgruppe: Auszubildende/r') && str_contains($o, 'value="urlaub-ruecknahme"') && str_contains($o, 'aria-label="Lücken"'), 'Karte zum Ausfall mit Rückgängig');
check(count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin')), fn($x) => str_contains($x['titel'], 'nach einem Ausfall offen'))) === 1 && count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), fn($x) => str_contains($x['titel'], 'Ausfall'))) === 0, 'Hinweis auf offene Dienste nur mit Recht');
check(preg_match('/ data-frage="[^"]*Lücken? (ist|sind) noch offen \([^"]*Mo [^"]*Trotzdem veröffentlichen\?"/', $o) === 1, 'vor dem Veröffentlichen: offene Lücken stehen in der Rückfrage');
$tue(['aktion' => 'dienst-veroeffentlichen', 'woche' => '2027-01-18']);
// Vertraulich: weder Kollegin noch Dienstplanerin ohne das Recht „urlaub“ erfährt „krank“ – nirgends im Quelltext
foreach ([['ben', 'eigenes', $dx], ['ben', 'dienstplan', $dx], ['ben', 'dienstplan', $dx . '&ausfall=' . $mm[1]], ['ben', 'dienstplan', $dx . '&ma=1&tag=2027-01-18'], ['ben', 'dienstplan', $dx . '&ansicht=plaetze'], ['ben', 'dienstplan', $dx . '&zeit=2027-01-18'], ['ben', 'dienstplan,eigenes', '/personal/hinweise']] as [$w, $re, $ziel]) {
    $o = aufruf($dir, $ziel, $w, $re);
    $o = (string)preg_replace('/<nav.*?<\/nav>|<aside class="side.*?<\/aside>/s', '', $o);
    check(str_contains($o, '#CODE=200') && !preg_match('/krank(?!enkasse)/i', str_replace('Krankheit, Fortbildung und Berufsschule', '', $o)), 'krank bleibt vertraulich: ' . $ziel . ' (' . $re . ')');
}
check(!str_contains((string)file_get_contents("$dir/austausch/dienstplan.json"), 'krank'), 'Austausch mit Aufgaben ohne Grund');
db($dir)->exec("DELETE FROM abwesenheiten WHERE von = '2027-01-18' AND art = 'krank'; DELETE FROM dienste WHERE datum > '2026-12-20'; DELETE FROM einstellungen WHERE name IN ('dienste_weg', 'dienst_rueck'); DELETE FROM dienst_wochen WHERE montag = '2027-01-18'; DELETE FROM dienst_neu");
// ---- Urlaubsplan: Woche | Monat | Jahr, krank rot; Hinweis auf verfallenden Resturlaub mit Bestätigung in der Akte ----------
$o = aufruf($dir, '/personal/urlaub?zeit=woche&woche=2027-01-06', 'erika', '', 'admin');
check(str_contains($o, 'Team: Woche vom 04.01.2027 bis 10.01.2027') && str_contains($o, 'pe-plan pe-plan-woche') && str_contains($o, 'zeit=woche&amp;woche=2027-01-11') && str_contains($o, 'zeit=woche&amp;woche=2026-12-28')
    && str_contains($o, '>Heilige Drei Könige</td>') && str_contains($o, 'class="on" aria-current="true"') && !str_contains($o, ' style="'), 'Urlaubsplan: Woche mit Text in den Feldern');
db($dir)->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, login, name, zeit) SELECT id, 'krank', '2027-03-02', '2027-03-03', 'genehmigt', 'erika', 'Dr. med. Erika Beispiel', 1 FROM mitarbeiter WHERE login = 'anna'");
$o = aufruf($dir, '/personal/urlaub?zeit=jahr&jahr=2027&tag=2027-03-02', 'erika', '', 'admin');
check(str_contains($o, 'Team: Jahr 2027') && str_contains($o, 'pe-jahr pe-teamjahr') && substr_count($o, 'class="pe-monat"') === 12 && str_contains($o, 'zeit=jahr&amp;jahr=2028') && !str_contains($o, 'pe-plan-jahr')
    && str_contains($o, 'title="Heilige Drei Könige"') && !str_contains($o, 'scope="row">anwesend') && !str_contains($o, ' style="'), 'Urlaubsplan: Jahr als Kalender');
check(str_contains($o, 'zeit=jahr&amp;jahr=2027&amp;tag=2027-03-02#pe-tagkarte') && str_contains($o, '<span class="pe-str"><i class="k"></i></span>') && str_contains($o, 'id="pe-tagkarte"') && str_contains($o, 'Di 02.03.2027')
    && str_contains($o, ': Krank') && str_contains($o, 'anwesend ') && str_contains($o, 'gewaehlt'), 'Jahr: Strich je abwesender Person, Tag zeigt wer fehlt');
$o = aufruf($dir, '/personal/urlaub?zeit=jahr&jahr=2027&tag=2027-03-02', 'ben', 'eigenes');
check(str_contains($o, '<span class="pe-str"><i class="x"></i></span>') && str_contains($o, ': abwesend') && !str_contains($o, ': Krank'), 'Jahr: ohne Recht nur „abwesend“');
db($dir)->exec("DELETE FROM abwesenheiten WHERE art = 'krank' AND von = '2027-03-02'");
check(str_contains(aufruf($dir, '/personal/urlaub?zeit=unsinn&woche=x&jahr=1', 'anna', 'eigenes'), 'Team: Dezember 2026'), 'Urlaubsplan: unbekannter Zeitraum = Monat');
check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/personal.css'), '.pe-plan .k, .pe-tage .k, .pe-legende i.k { background: #c0392b;'), 'krank ist rot');
$annaId = (int)db($dir)->query("SELECT id FROM mitarbeiter WHERE login = 'anna'")->fetchColumn();
db($dir)->exec("INSERT INTO urlaub_jahr (mitarbeiter, jahr, uebertrag) VALUES ($annaId, 2027, 4) ON CONFLICT (mitarbeiter, jahr) DO UPDATE SET uebertrag = 4");
db($dir)->exec("DELETE FROM abwesenheiten WHERE mitarbeiter = $annaId AND bis >= '2027-01-01'");
$GLOBALS['jetzt'] = $zeit('2027-02-01 09:00:00');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'id="resturlaub"') && str_contains($o, '4 Tage Urlaub aus 2026') && str_contains($o, '31.03.2027') && str_contains($o, 'value="urlaub-kenntnis"') && str_contains($o, 'Zur Kenntnis genommen'), 'Startseite: Hinweis auf Resturlaub: ' . substr(strip_tags($o), 0, 300));
check(str_contains(aufruf($dir, '/personal/urlaub', 'anna', 'eigenes'), 'id="resturlaub"') && !str_contains(aufruf($dir, '/personal/urlaub?neu=1', 'anna', 'eigenes'), 'id="resturlaub"'), 'Urlaubsseite: Hinweis, nicht über dem Antrag');
check(count(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), fn($h) => str_contains($h['titel'] . ($h['text'] ?? ''), 'Resturlaub'))) === 1, 'Hinweis in „Mein Überblick“');
$o = aufruf($dir, '/personal/urlaub?ansicht=team', 'erika', '', 'admin');
check(str_contains($o, 'id="rest-offen"') && str_contains($o, 'Übergeben') && str_contains($o, 'name="ma" value="' . $annaId . '"'), 'Praxisleitung: offene Hinweise');
check(str_contains(ort(aufruf($dir, '/personal/urlaub?ansicht=team', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-kenntnis', 'ma' => (string)$annaId]))), 'fehler=')
    && (int)db($dir)->query('SELECT COUNT(*) FROM urlaub_kenntnis')->fetchColumn() === 0, 'für andere bestätigen nur mit Recht');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-kenntnis']));
$z = db($dir)->query('SELECT * FROM urlaub_kenntnis')->fetchAll();
check(str_contains(ort($o), 'ok=urlaub-kenntnis') && count($z) === 1 && (int)$z[0]['mitarbeiter'] === $annaId && (int)$z[0]['jahr'] === 2027 && (float)$z[0]['tage'] === 4.0 && $z[0]['verfall'] === '2027-03-31'
    && $z[0]['art'] === 'selbst' && $z[0]['login'] === 'anna' && str_contains($z[0]['text'], 'verfällt ersatzlos'), 'Bestätigung mit Wortlaut gespeichert: ' . ort($o) . ' ' . json_encode($z));
check(!str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), 'id="resturlaub"') && !str_contains(aufruf($dir, '/personal/urlaub?ansicht=team', 'erika', '', 'admin'), 'id="rest-offen"'), 'danach kein Hinweis mehr');
check(str_contains(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'urlaub-kenntnis']))), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM urlaub_kenntnis')->fetchColumn() === 1, 'nicht doppelt');
$o = aufruf($dir, '/personal/team?id=' . $annaId . '&reiter=verlauf', 'erika', '', 'admin');
check(str_contains($o, 'Hinweise zum Verfall von Resturlaub') && str_contains($o, 'verfällt ersatzlos') && str_contains($o, 'am Bildschirm bestätigt von Anna Muster'), 'Akte: Bestätigung steht dauerhaft im Verlauf');
check(str_contains(aufruf($dir, '/personal/urlaub?ansicht=jahr&jahr=2027', 'anna', 'eigenes'), 'Hinweise zum Verfall von Resturlaub'), 'Mein Jahr zeigt die eigene Bestätigung');
unset($GLOBALS['jetzt']);

// Akte löschen: nur mit Haken
$o = aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'ma-loeschen', 'id' => '2']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 2, 'Löschen ohne Haken abgelehnt');
$o = aufruf($dir, '/personal/team?id=2', 'erika', '', 'admin', $post(['aktion' => 'ma-loeschen', 'id' => '2', 'sicher' => '1']));
check(ort($o) === '/personal/team?ok=akte-weg' && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 1, 'Akte gelöscht');

// Mitarbeiterkarte am eigenen PC: erste Anmeldung des Tages stempelt von selbst (wählbar), am Sichtschutz vorgemerkte Stempel, Pause endet mit der Karte
$GLOBALS['jetzt'] = $zeit('2027-03-10 08:00:00');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'name="zeit_karte_kommt" value="1">') && str_contains($o, 'name="zeit_karte_weiter" value="1"'), 'Einstellungen: einstempeln mit der Karte ist wählbar und in der Vorgabe aus');
$eigene = static fn(string $wann, array $wuensche = [], string $login = 'anna'): array => ['PRAXISHERZ_KARTE' => rawurlencode((string)json_encode(array_filter(
    ['login' => $login, 'seit' => (int)strtotime($wann), 'platz' => 'platz-empfang', 'wuensche' => $wuensche])))];
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', null, $eigene('2027-03-10 07:59:00')));
check(($h['stempel']['stand'] ?? '') === 'aus' && !isset($h['stempel']['meldung']), 'Vorgabe: Anmeldung mit Karte stempelt nicht');
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post($einst + ['zeit_karte_kommt' => '1', 'zeit_karte_weiter' => '1']));
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', null, $eigene('2027-03-10 07:58:00')));
check(($h['stempel']['stand'] ?? '') === 'an' && ($h['stempel']['meldung'] ?? '') === 'Kommen um 07:58 Uhr gestempelt. (Mitarbeiterkarte)', 'eingeschaltet: Arbeitsbeginn gestempelt, Basis bekommt die Meldung: ' . json_encode($h['stempel'] ?? null, JSON_UNESCAPED_UNICODE));
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', null, $eigene('2027-03-10 07:58:00')));
check(($h['stempel']['stand'] ?? '') === 'an' && !isset($h['stempel']['meldung']), 'nächste Anfrage: keine Meldung mehr');
// Pause am Sichtschutz vorgemerkt; die Liste kommt mit jeder Anfrage (auch einer anderen Person) und zählt nur einmal
$GLOBALS['jetzt'] = $zeit('2027-03-10 12:31:00');
$w = [['id' => str_repeat('1', 16), 'login' => 'anna', 'art' => 'pause', 'zeit' => (int)strtotime('2027-03-10 12:02:00')]];
aufruf($dir, '/personal/hinweise', 'erika', '', 'admin', null, ['PRAXISHERZ_KARTE' => rawurlencode((string)json_encode(['wuensche' => $w]))]);
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', null, $eigene('2027-03-10 07:58:00', $w)));
check(($h['stempel']['stand'] ?? '') === 'pause' && ($h['stempel']['seit'] ?? '') === '12:02', 'Pause vom Sichtschutz: ' . json_encode($h['stempel'] ?? null));
$h = $json(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes', 'mitarbeiter', null, $eigene('2027-03-10 12:30:00', $w)));
check(($h['stempel']['stand'] ?? '') === 'an' && ($h['stempel']['meldung'] ?? '') === 'Pause beendet um 12:30 Uhr. (Mitarbeiterkarte)', 'Karte wieder aufgelegt: Pause beendet');
$GLOBALS['jetzt'] = $zeit('2027-03-11 07:40:00');
$w[] = ['id' => str_repeat('2', 16), 'login' => 'anna', 'art' => 'geht', 'zeit' => (int)strtotime('2027-03-10 17:05:00')];
$o = aufruf($dir, '/personal/?monat=2027-03', 'anna', 'eigenes', 'mitarbeiter', null, ['PRAXISHERZ_KARTE' => rawurlencode((string)json_encode(['wuensche' => $w]))]);
$z = db($dir)->query("SELECT kommt, geht, quelle, quelle_geht FROM zeiten WHERE tag = '2027-03-10'")->fetchAll();
check(count($z) === 1 && date('H:i', (int)$z[0]['kommt']) === '07:58' && date('H:i', (int)$z[0]['geht']) === '17:05' && $z[0]['quelle'] === 'karte' && $z[0]['quelle_geht'] === 'karte'
    && (int)db($dir)->query('SELECT COUNT(*) FROM pausen p JOIN zeiten z ON z.id = p.zeit WHERE z.tag = \'2027-03-10\'')->fetchColumn() === 1, 'Ausstempeln vom Sichtschutz am nächsten Morgen mit der Uhrzeit des Klicks: ' . json_encode($z));
aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post($einst));
db($dir)->exec("DELETE FROM pausen WHERE zeit IN (SELECT id FROM zeiten WHERE tag >= '2027-03-10')");
db($dir)->exec("DELETE FROM zeiten WHERE tag >= '2027-03-10'");

// ---- Personal beta.47: Team → Fortbildungen (Übersicht, für mehrere eintragen), Melden mit Bestätigung, Protokolle, Fristen ändern, Checklisten, Zeugnis
unset($GLOBALS['jetzt']);
$tag = static fn(string $wann) => date('Y-m-d', strtotime($wann));
aufruf($dir, '/personal/team', 'erika', '', 'admin', $post(['aktion' => 'ma-speichern', 'id' => '0', 'vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'azubi', 'login' => 'ben', 'eintritt' => $tag('-4 months')]));
$bid = (int)db($dir)->query("SELECT id FROM mitarbeiter WHERE login = 'ben'")->fetchColumn();
check($bid > 0, 'Akte für Ben neu angelegt');
db($dir)->exec("DELETE FROM fristen WHERE gruppe <> ''");
$hyg = (int)db($dir)->query("SELECT id FROM arten WHERE name = 'Hygiene'")->fetchColumn();
$fbArt = (int)db($dir)->query("SELECT id FROM arten WHERE bereich = 'fortbildung' AND aktiv = 1 ORDER BY id LIMIT 1")->fetchColumn();
$fbName = (string)db($dir)->query("SELECT name FROM arten WHERE id = $fbArt")->fetchColumn();
check($hyg > 0 && $fbArt > 0, 'Arten für die Tests vorhanden');
check(!str_contains(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,akte'), 'class="pe-matrix"'), 'Team → Fortbildungen nur mit dem Recht');
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, '#CODE=200') && str_contains($o, 'class="pe-matrix"') && str_contains($o, 'Anna Muster') && str_contains($o, 'Hygiene') && str_contains($o, 'href="/personal/fortbildungen-druck"')
    && str_contains($o, 'id="alle"') && str_contains($o, 'name="ma[]"') && str_contains($o, 'data-pe-alle-wahl="faellig"') && str_contains($o, 'data-faellig="'), 'Übersicht mit Matrix, Druck und „Für mehrere eintragen“');
check(str_contains(ort(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-alle', 'art' => (string)$hyg, 'datum' => $tag('-3 days'), 'stunden' => '1']))), 'art=' . $hyg . '&fehler='), 'ohne Häkchen zurück zum Formular');
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'nachweis-alle', 'art' => (string)$hyg, 'datum' => $tag('-3 days'), 'stunden' => '1', 'ma' => ['1', (string)$bid, (string)$bid]]));
check(str_contains(ort($o), '/personal/team?ansicht=fortbildungen') && (int)db($dir)->query("SELECT COUNT(*) FROM nachweise WHERE art = $hyg AND datum = '" . $tag('-3 days') . "'")->fetchColumn() === 2, 'Unterweisung für zwei Personen eingetragen: ' . ort($o));
check(str_contains(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,fortbildungen'), 'tag ok'), 'Matrix zeigt den neuen Stand');
check(str_contains(ort(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'nachweis-alle', 'art' => (string)$hyg, 'datum' => $tag('-3 days'), 'ma' => ['1']]))), 'fehler='), 'Sammeleintrag nur mit dem Recht');
// Druckansichten
$o = aufruf($dir, '/personal/fortbildungen-druck', 'ben', 'eigenes,fortbildungen');
check(str_contains($o, '#CODE=200') && str_contains($o, 'nachweis.css') && str_contains($o, 'Anna Muster') && str_contains($o, 'Hygiene') && !str_contains($o, '<aside class="side">'), 'Übersicht zum Drucken ohne Rahmen');
check(str_contains(aufruf($dir, '/personal/fortbildungen-druck', 'ben', 'eigenes,akte'), '#CODE=403'), 'Druckübersicht nur mit dem Recht');
$o = aufruf($dir, '/personal/fortbildungen-nachweis?jahr=' . date('Y'), 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Anna Muster') && str_contains($o, 'Hygiene') && str_contains($o, 'Unterschrift'), 'eigener Fortbildungsnachweis');
check(str_contains(aufruf($dir, '/personal/fortbildungen-nachweis?ma=1', 'ben', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, '/personal/fortbildungen-nachweis?ma=1', 'ben', 'eigenes,fortbildungen'), 'Anna Muster'), 'fremder Nachweis nur mit dem Recht');
check(str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), 'href="/personal/fortbildungen-nachweis?ma=1&amp;jahr=' . date('Y') . '"'), 'Mein Bereich: Knopf „Nachweis drucken“');
// Fortbildung selbst melden, PDF dazu, Leitung bestätigt bzw. lehnt ab
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'id="melden"') && str_contains($o, 'name="aktion" value="nachweis-melden"'), 'Mein Bereich: Formular „Fortbildung melden“');
check(str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'nachweis-melden', 'art' => (string)$fbArt, 'datum' => $tag('+9 days'), 'stunden' => '8'])), 'fehler='), 'Meldung in der Zukunft abgelehnt');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'nachweis-melden', 'art' => (string)$fbArt, 'datum' => $tag('-5 days'), 'stunden' => '8', 'anbieter' => 'Akademie Beispielstadt']));
check(preg_match('#^/personal/\?meldung=([0-9]+)&ok=meldung\#melden$#', ort($o), $mm) === 1, 'Fortbildung gemeldet: ' . ort($o));
$mid = (int)$mm[1];
$o = aufruf($dir, '/personal/?meldung=' . $mid, 'anna', 'eigenes');
check(str_contains($o, 'id="meldung-pdf"') && str_contains($o, 'data-hochladen="/personal/hochladen?ma=1&amp;meldung=' . $mid . '"') && str_contains($o, 'wartet auf Bestätigung') && str_contains($o, 'Meldung zurückziehen'), 'Ablagefeld zur Meldung');
$kopfM = ['HTTP_X_PERSONAL_DATEI' => rawurlencode('Zertifikat Akademie.pdf')] + $kopfNw;
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&meldung=' . $mid, 'anna', 'eigenes', 'mitarbeiter', null, $kopfM, $pdfNw . 'M'), '{"ok":true}'), 'PDF zur eigenen Meldung');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&meldung=' . $mid, 'ben', 'eigenes', 'mitarbeiter', null, $kopfM, $pdfNw . 'M'), '#CODE=403'), 'fremde Meldung: kein PDF');
$mdok = (int)db($dir)->query("SELECT id FROM dokumente WHERE meldung = $mid")->fetchColumn();
check($mdok > 0 && str_contains(aufruf($dir, '/personal/dokument/' . $mdok, 'anna', 'eigenes'), '%PDF') && str_contains(aufruf($dir, '/personal/dokument/' . $mdok, 'ben', 'eigenes'), '#CODE=403'), 'PDF der Meldung sieht nur die Person selbst (und das Recht)');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'Zertifikat Akademie'), 'PDF einer offenen Meldung noch nicht unter Dokumente');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'erika', '', 'admin'));
check(count(array_filter($h, fn($x) => str_contains($x['titel'], 'gemeldete Fortbildung') && $x['link'] === '/personal/team?ansicht=fortbildungen')) === 1, 'Hinweis der Leitung: Meldung wartet');
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'erika', '', 'admin');
check(str_contains($o, 'id="meldung-' . $mid . '"') && str_contains($o, 'Anna Muster') && str_contains($o, 'Akademie Beispielstadt') && str_contains($o, 'name="ja" value="1"') && str_contains($o, 'href="/personal/dokument/' . $mdok . '"'), 'Meldung mit PDF in der Teamansicht');
check(str_contains(ort(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'ben', 'eigenes,akte', 'mitarbeiter', $post(['aktion' => 'meldung-entscheiden', 'id' => (string)$mid, 'ja' => '1']))), 'fehler='), 'Entscheiden nur mit dem Recht');
check(str_contains(aufruf($dir, '/personal/team?ansicht=fortbildungen', 'erika', '', 'admin', $post(['aktion' => 'meldung-entscheiden', 'id' => (string)$mid, 'ja' => '0', 'antwort' => ''])), 'fehler='), 'Ablehnen braucht eine Antwort');
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'erika', '', 'admin', $post(['aktion' => 'meldung-entscheiden', 'id' => (string)$mid, 'ja' => '1', 'kosten' => '250']));
check(str_contains(ort($o), 'ok=meldung-ja') && (int)db($dir)->query("SELECT COUNT(*) FROM nachweis_meldungen WHERE id = $mid")->fetchColumn() === 0
    && (int)db($dir)->query("SELECT COUNT(*) FROM nachweise WHERE mitarbeiter = 1 AND art = $fbArt AND datum = '" . $tag('-5 days') . "' AND kosten_cent = 25000")->fetchColumn() === 1
    && (int)db($dir)->query("SELECT nachweis FROM dokumente WHERE id = $mdok")->fetchColumn() > 0 && (int)db($dir)->query("SELECT meldung FROM dokumente WHERE id = $mdok")->fetchColumn() === 0, 'Bestätigt: Eintrag mit Kosten, PDF hängt am Eintrag');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin'), 'Zertifikat Akademie'), 'PDF jetzt unter Dokumente');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'nachweis-melden', 'art' => (string)$fbArt, 'datum' => $tag('-2 days'), 'stunden' => '2']));
$mid2 = (int)preg_replace('/\D/', '', explode('&', ort($o))[0]);
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'erika', '', 'admin', $post(['aktion' => 'meldung-entscheiden', 'id' => (string)$mid2, 'ja' => '0', 'antwort' => 'Bitte das Zertifikat nachreichen.']));
check(str_contains(ort($o), 'ok=meldung-nein') && db($dir)->query("SELECT status FROM nachweis_meldungen WHERE id = $mid2")->fetchColumn() === 'abgelehnt', 'abgelehnt');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'nicht bestätigt') && str_contains($o, 'Bitte das Zertifikat nachreichen.'), 'Person sieht die Antwort');
check(str_contains(aufruf($dir, '/personal/', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'meldung-zurueck', 'id' => (string)$mid2])), 'fehler=') || db($dir)->query("SELECT COUNT(*) FROM nachweis_meldungen WHERE id = $mid2")->fetchColumn() === '1', 'fremde Meldung nicht zurückziehbar');
check(str_contains(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'meldung-zurueck', 'id' => (string)$mid2]))), 'ok=meldung-zurueck') && (int)db($dir)->query("SELECT COUNT(*) FROM nachweis_meldungen WHERE id = $mid2")->fetchColumn() === 0, 'eigene Meldung zurückgezogen');
// Gesprächsprotokoll als PDF am Gespräch (nur Recht gespraeche)
aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'erika', '', 'admin', $post(['aktion' => 'gespraech-speichern', 'ma' => '1', 'id' => '0', 'datum' => $tag('-1 day'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => 'Ziele vereinbart.']));
$gid = (int)db($dir)->query('SELECT MAX(id) FROM gespraeche')->fetchColumn();
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche&pdf=' . $gid, 'erika', '', 'admin');
check(str_contains($o, 'id="pdf"') && str_contains($o, 'data-hochladen="/personal/hochladen?ma=1&amp;gespraech=' . $gid . '"') && str_contains($o, 'data-kategorie="pe-kat-gespraech"'), 'Ablagefeld zum Gespräch');
$kopfG = ['HTTP_X_PERSONAL_DATEI' => rawurlencode('Protokoll Jahresgespräch.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'gespraech'] + $kopfNw;
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&gespraech=' . $gid, 'ben', 'eigenes,akte,fortbildungen', 'mitarbeiter', null, $kopfG, $pdfNw . 'G'), '#CODE=403'), 'Protokoll nur mit dem Recht „gespraeche“');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1', 'erika', '', 'admin', null, $kopfG, $pdfNw . 'G'), '#CODE=422'), 'Kategorie „Gesprächsprotokolle“ nur zu einem Gespräch');
check(str_contains(aufruf($dir, '/personal/hochladen?ma=1&gespraech=' . $gid, 'erika', '', 'admin', null, $kopfG, $pdfNw . 'G'), '{"ok":true}'), 'Protokoll abgelegt');
$gdok = (int)db($dir)->query("SELECT id FROM dokumente WHERE gespraech = $gid")->fetchColumn();
check($gdok > 0 && str_contains(aufruf($dir, '/personal/dokument/' . $gdok, 'ben', 'eigenes,akte,fortbildungen'), '#CODE=403') && str_contains(aufruf($dir, '/personal/dokument/' . $gdok, 'erika', '', 'admin'), '%PDF'), 'Protokoll öffnen nur mit dem Recht „gespraeche“');
$o = aufruf($dir, '/personal/team?id=1&reiter=gespraeche', 'erika', '', 'admin');
check(str_contains($o, 'Protokoll Jahresgespräch') && str_contains($o, 'href="/personal/dokument/' . $gdok . '"'), 'Protokoll am Gespräch sichtbar');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'ben', 'eigenes,akte'), 'Protokoll Jahresgespräch'), 'Protokolle nicht in der Dokumentenliste der Akte');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=dokumente', 'erika', '', 'admin', $post(['aktion' => 'dokument-aendern', 'id' => (string)$gdok, 'titel' => 'Anders', 'kategorie' => 'sonst']))), 'fehler='), 'Protokoll nicht umbenennbar');
// Eigene Frist ändern
aufruf($dir, '/personal/team?id=1', 'erika', '', 'admin', $post(['aktion' => 'frist-neu', 'ma' => '1', 'titel' => 'Impfpass vorlegen', 'datum' => $tag('+20 days')]));
$fid = (int)db($dir)->query("SELECT id FROM fristen WHERE titel = 'Impfpass vorlegen'")->fetchColumn();
$o = aufruf($dir, '/personal/team?id=1&reiter=stamm&frist=' . $fid, 'erika', '', 'admin');
check(str_contains(aufruf($dir, '/personal/team?ansicht=fristen', 'erika', '', 'admin'), 'reiter=stamm&amp;frist=' . $fid . '#frist"') && str_contains($o, 'id="frist"') && str_contains($o, 'name="aktion" value="frist-aendern"') && str_contains($o, 'value="Impfpass vorlegen"'), 'Stift an der Frist, Formular zum Ändern');
$o = aufruf($dir, '/personal/team?id=1&reiter=stamm', 'erika', '', 'admin', $post(['aktion' => 'frist-aendern', 'id' => (string)$fid, 'ma' => '1', 'titel' => 'Impfpass und Masernschutz vorlegen', 'datum' => $tag('+40 days')]));
check(str_contains(ort($o), 'ok=frist-geaendert#fristen') && db($dir)->query("SELECT datum FROM fristen WHERE id = $fid")->fetchColumn() === $tag('+40 days'), 'Frist geändert');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=stamm', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'frist-aendern', 'id' => (string)$fid, 'ma' => '1', 'titel' => 'x', 'datum' => $tag('+1 day')]))), 'fehler='), 'Frist ändern nur mit „akte“');
// Checklisten: Einarbeitung anlegen, eigene Punkte abhaken, Einstellungen
$o = aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin');
check(str_contains($o, 'id="checklisten"') && str_contains($o, 'Einarbeitungsplan anlegen') && str_contains($o, 'name="liste" value="einarbeitung"') && !str_contains($o, 'Austritts-Checkliste anlegen'), 'Karte Checklisten ohne Austritt');
$o = aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin', $post(['aktion' => 'checkliste-anlegen', 'ma' => (string)$bid, 'liste' => 'einarbeitung']));
check(str_contains(ort($o), '#checklisten') && (int)db($dir)->query("SELECT COUNT(*) FROM fristen WHERE mitarbeiter = $bid AND gruppe = 'einarbeitung'")->fetchColumn() === 12, 'Einarbeitungsplan angelegt: ' . ort($o));
$o = aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin');
check(str_contains($o, 'id="checkliste-einarbeitung"') && str_contains($o, '0 von 12 erledigt') && str_contains($o, 'Fehlende Punkte nachtragen') && str_contains($o, 'Rundgang durch die Praxis'), 'Liste mit Stand in der Akte');
check(str_contains(aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin', $post(['aktion' => 'checkliste-anlegen', 'ma' => (string)$bid, 'liste' => 'austritt'])), 'fehler='), 'Austrittsliste ohne Austrittsdatum abgelehnt');
$selbst = (int)db($dir)->query("SELECT id FROM fristen WHERE mitarbeiter = $bid AND gruppe = 'einarbeitung' AND selbst = 1 ORDER BY datum LIMIT 1")->fetchColumn();
$leitung = (int)db($dir)->query("SELECT id FROM fristen WHERE mitarbeiter = $bid AND gruppe = 'einarbeitung' AND selbst = 0 ORDER BY datum LIMIT 1")->fetchColumn();
$o = aufruf($dir, '/personal/', 'ben', 'eigenes');
check(str_contains($o, 'id="einarbeitung"') && str_contains($o, '0 von 12 erledigt') && str_contains($o, 'name="id" value="' . $selbst . '"') && !str_contains($o, 'name="id" value="' . $leitung . '"'), 'Mein Bereich: Einarbeitung, nur eigene Punkte mit Knopf');
check(str_contains(ort(aufruf($dir, '/personal/', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'frist-erledigt', 'id' => (string)$leitung]))), 'fehler=') && (int)db($dir)->query("SELECT erledigt FROM fristen WHERE id = $leitung")->fetchColumn() === 0, 'Punkt der Leitung kann die Person nicht abhaken');
check(str_contains(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'frist-erledigt', 'id' => (string)$selbst]))), 'fehler=') && (int)db($dir)->query("SELECT erledigt FROM fristen WHERE id = $selbst")->fetchColumn() === 0, 'fremden Punkt kann niemand ohne Recht abhaken');
check(str_contains(ort(aufruf($dir, '/personal/', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'frist-erledigt', 'id' => (string)$selbst]))), 'ok=frist-weg') && (int)db($dir)->query("SELECT erledigt FROM fristen WHERE id = $selbst")->fetchColumn() > 0, 'eigenen Punkt abgehakt');
check(str_contains(aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin'), '1 von 12 erledigt'), 'Stand in der Akte');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'id="checklisten"') && str_contains($o, '12 + 8 Punkte') && str_contains($o, 'name="aktion" value="checkpunkt-speichern"'), 'Einstellungen: Checklisten');
$o = aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'checkpunkt-speichern', 'id' => '0', 'liste' => 'einarbeitung', 'titel' => 'Spind zugeteilt', 'tage' => '1', 'selbst' => '0']));
$pid = (int)db($dir)->query("SELECT id FROM checkpunkte WHERE titel = 'Spind zugeteilt'")->fetchColumn();
check(str_contains(ort($o), 'ok=checkpunkt#checklisten') && $pid > 0 && str_contains(aufruf($dir, '/personal/einstellungen?punkt=' . $pid, 'erika', '', 'admin'), 'value="Spind zugeteilt"'), 'Punkt angelegt und änderbar');
check(str_contains(ort(aufruf($dir, '/personal/team?id=' . $bid . '&reiter=stamm', 'erika', '', 'admin', $post(['aktion' => 'checkliste-anlegen', 'ma' => (string)$bid, 'liste' => 'einarbeitung']))), 'info=') && (int)db($dir)->query("SELECT COUNT(*) FROM fristen WHERE mitarbeiter = $bid AND gruppe = 'einarbeitung'")->fetchColumn() === 13, 'Nachtragen ergänzt nur den neuen Punkt');
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'erika', '', 'admin', $post(['aktion' => 'checkpunkt-loeschen', 'id' => (string)$pid]))), 'ok=checkpunkt-weg') && (int)db($dir)->query("SELECT COUNT(*) FROM checkpunkte WHERE id = $pid")->fetchColumn() === 0, 'Punkt gelöscht');
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', $post(['aktion' => 'checkpunkt-speichern', 'id' => '0', 'liste' => 'austritt', 'titel' => 'x', 'tage' => '0']))), 'fehler='), 'Punkte nur mit „akte“');
// Zeugnis: Reiter, Vorschau, speichern, drucken, löschen
check(str_contains(aufruf($dir, '/personal/zeugnis?ma=1', 'erika', '', 'admin'), '#CODE=404') && str_contains(aufruf($dir, '/personal/zeugnis?ma=1', 'ben', 'eigenes,fortbildungen'), '#CODE=403'), 'Zeugnis: ohne Entwurf 404, ohne Recht 403');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, 'name="aktion" value="zeugnis-speichern"') && str_contains($o, 'class="pe-stufen-wahl"') && str_contains($o, 'name="stufe_fachwissen" value="3"') && str_contains($o, 'data-pe-zeugnis-neu') && str_contains($o, 'data-pe-zeugnis-text')
    && str_contains($o, 'value="zwischen" selected') && !str_contains($o, 'Druckansicht'), 'Reiter Zeugnis mit Klickvorlagen, Vorgabe Zwischenzeugnis');
check(!str_contains(aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'ben', 'eigenes,fortbildungen'), 'zeugnis-speichern'), 'Reiter Zeugnis nur mit „akte“');
$zv = ['ma' => 1, 'art' => 'zwischen', 'anrede' => 'w', 'taetigkeit' => 'Medizinische Fachangestellte', 'von' => '2020-03-01', 'bis' => '', 'grund' => 'ohne', 'stufe_fachwissen' => '3', 'stufe_arbeitsweise' => '2', 'stufe_erfolg' => '3', 'stufe_verhalten' => '3', 'stufe_gesamt' => '2', 'fortbildungen' => '1', 'ort' => 'Beispielstadt', 'datum' => $tag('today'), 'unterschrift' => 'Dr. med. Erika Beispiel'];
$o = aufruf($dir, '/personal/zeugnis/vorschau', 'erika', '', 'admin', null, ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($zv));
$j = json_decode(trim(explode("\n#CODE", $o)[0]), true);
check(($j['ok'] ?? false) === true && str_contains($j['text'], 'Dieses Zwischenzeugnis') && str_contains($j['text'], 'Frau Anna Muster') && str_contains($j['text'], 'stets zu unserer vollen Zufriedenheit') && str_contains($j['text'], 'hervorragendes und umfassendes Fachwissen') && str_contains($j['text'], $fbName), 'Vorschau aus den Vorlagen mit Fortbildungen: ' . substr($o, 0, 300));
check(str_contains(aufruf($dir, '/personal/zeugnis/vorschau', 'ben', 'eigenes,fortbildungen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($zv)), '#CODE=403')
    && str_contains(aufruf($dir, '/personal/zeugnis/vorschau', 'erika', '', 'admin', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'], json_encode($zv)), '#CODE=403'), 'Vorschau nur mit Recht und CSRF');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin', $post(['aktion' => 'zeugnis-speichern'] + array_map('strval', $zv)));
check(str_contains(ort($o), 'reiter=zeugnis&ok=zeugnis') && (int)db($dir)->query('SELECT COUNT(*) FROM zeugnisse WHERE mitarbeiter = 1')->fetchColumn() === 1, 'Entwurf gespeichert: ' . ort($o));
check(str_contains(db($dir)->query('SELECT daten FROM zeugnisse WHERE mitarbeiter = 1')->fetchColumn(), 'Beispielstadt') === false, 'Entwurf liegt verschlüsselt');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin');
check(str_contains($o, 'href="/personal/zeugnis?ma=1"') && str_contains($o, 'name="stufe_arbeitsweise" value="2" checked') && str_contains($o, 'name="aktion" value="zeugnis-loeschen"'), 'Reiter zeigt den Entwurf mit Druckansicht und Löschen');
$o = aufruf($dir, '/personal/zeugnis?ma=1', 'erika', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, 'class="zg"') && str_contains($o, 'Zwischenzeugnis') && str_contains($o, 'Anna Muster') && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Beispielstadt') && !str_contains($o, ' style="'), 'Druckseite des Zeugnisses');
$o = aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin', $post(['aktion' => 'zeugnis-speichern', 'drucken' => '1'] + array_map('strval', ['text' => "Eigener Text.\n\n- Punkt eins\n- Punkt zwei"] + $zv)));
check(ort($o) === '/personal/zeugnis?ma=1', 'Speichern und drucken leitet zur Druckseite: ' . ort($o));
$o = aufruf($dir, '/personal/zeugnis?ma=1', 'erika', '', 'admin');
check(str_contains($o, 'Eigener Text.') && str_contains($o, '<li>Punkt eins</li>') && !str_contains($o, 'vollsten Zufriedenheit'), 'eigener Text geht vor den Vorlagen');
check(str_contains(aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin', $post(['aktion' => 'zeugnis-speichern', 'art' => 'unsinn'] + array_map('strval', $zv))), 'fehler='), 'ungültige Art abgelehnt');
check(str_contains(ort(aufruf($dir, '/personal/team?id=1&reiter=zeugnis', 'erika', '', 'admin', $post(['aktion' => 'zeugnis-loeschen', 'ma' => '1']))), 'ok=zeugnis-weg') && (int)db($dir)->query('SELECT COUNT(*) FROM zeugnisse')->fetchColumn() === 0, 'Entwurf gelöscht');
db($dir)->exec("DELETE FROM fristen WHERE gruppe <> ''");

// Haken und Überblick
$env = 'PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' PRAXISHERZ_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
exec("$env " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . ' health 2>&1', $aus, $rc);
check($rc === 0, 'Haken health: ' . implode(' ', $aus));
$ueber = json_decode((string)shell_exec("$env " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true)['items'] ?? [];
check(count($ueber) === 4 && $ueber[0]['title'] === 'Benötigte Hardware' && count(array_filter($ueber, fn($p) => empty($p['optional']))) === 0, 'Überblick: nur freiwillige Punkte');
// Protokoll der Zeiterfassung: Gesamtansicht, Stand der Kette, Exporte
$s = aufruf($dir, '/personal/team?ansicht=zeiten', 'ben', 'eigenes,zeiten');
check(str_contains($s, 'id="protokoll"') && str_contains($s, 'Rohbuchungen: unverändert') && str_contains($s, 'Änderungsprotokoll: unverändert') && str_contains($s, '/personal/zeiten-roh.csv?monat=') && str_contains($s, '/personal/zeiten-protokoll.csv?monat='), 'Karte „Protokoll“ unter Team → Zeiten');
$s = aufruf($dir, '/personal/zeiten-roh.csv?monat=2026-12', 'ben', 'eigenes,zeiten');
check(str_contains($s, '#CODE=200') && str_contains($s, '"Kommen"') && str_contains($s, '"Buchung";"Quelle"'), 'Rohbuchungen als Tabelle');
$s = aufruf($dir, '/personal/zeiten-protokoll.csv?monat=2026-12', 'ben', 'eigenes,zeiten');
check(str_contains($s, '#CODE=200') && str_contains($s, '"Geändert von"'), 'Protokoll als Tabelle');
check(!str_contains(aufruf($dir, '/personal/zeiten-roh.csv?monat=2026-12', 'anna', 'eigenes'), '#CODE=200') && str_contains(aufruf($dir, '/personal/zeiten-roh.csv?monat=2026-12&ma=1', 'anna', 'eigenes'), '#CODE=200'), 'Rohbuchungen: ohne Recht nur die eigenen');

// ---- Lehrpraxis (Team → Lehrpraxis): getrennt von den Akten, Kalender, Zeiträume, Zusage, Dokumente, Archiv ----
$lp = '/personal/team?ansicht=lehrpraxis';
$akten = (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn();
$o = aufruf($dir, $lp, 'ben', 'eigenes,akte');
check(str_contains($o, '#CODE=200') && str_contains($o, 'pe-lehrjahr') && str_contains($o, 'Noch niemand eingetragen') && str_contains($o, 'Höchstens 1 gleichzeitig') && str_contains($o, '>Lehrpraxis</a>'), 'Seite Lehrpraxis');
check(!str_contains(aufruf($dir, $lp, 'ben', 'eigenes,zeiten'), 'pe-lehrjahr') && !str_contains(aufruf($dir, '/personal/team', 'ben', 'eigenes,zeiten'), 'ansicht=lehrpraxis'), 'ohne Recht „akte“ keine Lehrpraxis');
$jahr = (int)date('Y') + 1;
$o = aufruf($dir, $lp, 'ben', 'eigenes,akte', 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64), 'aktion' => 'lehr-person', 'id' => '0', 'vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'block',
    'uni' => 'Universität Beispielstadt', 'telefon' => '0151 00000000', 'email' => 'mia@example.org', 'von' => "$jahr-06-07", 'bis' => "$jahr-06-11"]);
$lid = (int)db($dir)->query('SELECT id FROM lehr_personen')->fetchColumn();
check(str_contains(ort($o), 'ansicht=lehrpraxis') && str_contains(ort($o), 'p=' . $lid) && $lid > 0 && (int)db($dir)->query('SELECT COUNT(*) FROM lehr_zeiten')->fetchColumn() === 1
    && (int)db($dir)->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === $akten, 'Person mit Zeitraum eingetragen, keine Personalakte: ' . ort($o));
$post = static fn(array $f) => aufruf($dir, $lp, 'ben', 'eigenes,akte', 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64)] + $f);
check(str_contains(ort($post(['aktion' => 'lehr-zeit', 'p' => (string)$lid, 'von' => "$jahr-09-06", 'bis' => "$jahr-09-10"])), 'ok=lehr-zeit'), 'zweite Woche');
$post(['aktion' => 'lehr-person', 'id' => '0', 'vorname' => 'Jonas', 'nachname' => 'Muster', 'art' => 'famulatur']);
$jid = (int)db($dir)->query('SELECT MAX(id) FROM lehr_personen')->fetchColumn();
check(str_contains(urldecode(ort($post(['aktion' => 'lehr-zeit', 'p' => (string)$jid, 'von' => "$jahr-06-09", 'bis' => "$jahr-07-02"]))), 'Schon belegt'), 'höchstens einer gleichzeitig');
check(str_contains(ort($post(['aktion' => 'lehr-sperre', 'von' => "$jahr-08-02", 'bis' => "$jahr-08-13", 'grund' => 'Umbau'])), 'ok=lehr-sperre')
    && str_contains(urldecode(ort($post(['aktion' => 'lehr-zeit', 'p' => (string)$jid, 'von' => "$jahr-08-09", 'bis' => "$jahr-08-13"]))), 'Gesperrter Zeitraum'), 'Sperre wirkt');
check(str_contains(urldecode(ort(aufruf($dir, $lp, 'ben', 'eigenes,zeiten', 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64), 'aktion' => 'lehr-einst', 'lehr_max' => '3', 'lehr_voraus' => '6']))), 'fehlt Ihnen das Recht'), 'Aktionen nur mit Recht');
$o = aufruf($dir, $lp . '&ab=' . $jahr . '-01&p=' . $lid . '&zusage=' . $lid, 'ben', 'eigenes,akte');
check(str_contains($o, 'Mia Beispiel') && str_contains($o, 'class="lb"') && str_contains($o, '07.–11.06.' . $jahr) && str_contains($o, 'Guten Tag Mia Beispiel,') && str_contains($o, 'Zusage: Blockpraktikum in der Praxis Dr. med. Erika Beispiel')
    && str_contains($o, 'data-hochladen="/personal/hochladen?lehr=' . $lid . '"') && str_contains($o, 'class="ls"') && str_contains($o, 'Per E-Mail schicken'), 'Person mit Kalender, Zusage und Ablage');
check(str_contains(ort($post(['aktion' => 'lehr-zusage', 'id' => (string)$lid, 'vorlage' => '1', 'betreff' => 'Ihr {art}', 'text' => 'Hallo {vorname}, bis bald: {zeitraum}'])), 'ok=lehr-vorlage')
    && str_contains(aufruf($dir, $lp . '&zusage=' . $lid, 'ben', 'eigenes,akte'), 'Hallo Mia, bis bald:'), 'eigene Vorlage der Zusage');
$o = ort($post(['aktion' => 'lehr-zusage', 'id' => (string)$lid, 'betreff' => 'Zusage', 'text' => 'Guten Tag, wir sagen zu.']));
$verschickt = (int)db($dir)->query('SELECT zusage FROM lehr_personen WHERE id = ' . $lid)->fetchColumn() > 0;
check(str_contains($o, 'ok=lehr-zusage') ? $verschickt : (!$verschickt && str_contains(urldecode($o), 'nicht eingerichtet')), 'Zusage per E-Mail: verschickt und vermerkt, oder klar abgelehnt: ' . $o);
$kopfL = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_PERSONAL_DATEI' => rawurlencode('Bewertungsbogen.pdf'), 'HTTP_X_PERSONAL_KATEGORIE' => 'bewertung'];
$pdfL = "%PDF-1.4\nerfundener Bewertungsbogen\n%%EOF";
check(str_contains(aufruf($dir, '/personal/hochladen?lehr=' . $lid, 'ben', 'eigenes,akte', 'mitarbeiter', null, $kopfL, $pdfL), '{"ok":true}')
    && str_contains(aufruf($dir, '/personal/hochladen?lehr=' . $lid, 'ben', 'eigenes,zeiten', 'mitarbeiter', null, $kopfL, $pdfL), '#CODE=403'), 'Bewertungsbogen abgelegt, nur mit Recht');
$did = (int)db($dir)->query('SELECT id FROM lehr_dokumente')->fetchColumn();
check(str_contains(aufruf($dir, '/personal/lehr-dokument/' . $did, 'ben', 'eigenes,akte'), 'erfundener Bewertungsbogen') && str_contains(aufruf($dir, '/personal/lehr-dokument/' . $did, 'anna', 'eigenes'), '#CODE=403'), 'Dokument öffnen nur mit Recht');
check(str_contains(ort($post(['aktion' => 'lehr-archiv', 'id' => (string)$lid, 'an' => '1'])), 'ok=lehr-archiv'), 'ins Archiv');
$o = aufruf($dir, $lp . '&archiv=1&q=beispielstadt', 'ben', 'eigenes,akte');
check(str_contains($o, 'Geleisteter Zeitraum') && str_contains($o, 'Mia Beispiel') && str_contains($o, '0151 00000000') && str_contains($o, 'mia@example.org') && str_contains($o, 'Universität Beispielstadt') && !str_contains($o, 'Jonas'), 'Archiv mit Suche');
// nicht im Alltag: weder Team-Liste noch Urlaubsplan noch Dienstplan kennen die Praktikanten
foreach (['/personal/team', '/personal/urlaub', '/personal/dienstplan', '/personal/team?ansicht=zeiten'] as $seite) check(!str_contains(aufruf($dir, $seite, 'ben', 'eigenes,akte,zeiten,urlaub,dienstplan'), 'Mia Beispiel'), "$seite ohne Praktikanten");
// Praktikanten im Urlaubsplan: nur auf Wunsch und nur mit dem Recht „Akten pflegen“; zählen nicht zur Besetzung.
$up = '/personal/urlaub?zeit=woche&woche=' . $jahr . '-06-07';
$o = aufruf($dir, $up, 'ben', 'eigenes,akte,urlaub');
check(!str_contains($o, 'class="pe-prakt"') && str_contains($o, 'Praktikanten der Lehrpraxis zeigen'), 'Urlaubsplan: Praktikanten zuerst ausgeblendet');
$o = aufruf($dir, $up . '&prakt=1', 'ben', 'eigenes,akte,urlaub');
check(str_contains($o, 'class="pe-prakt"') && str_contains($o, 'Mia Beispiel') && str_contains($o, 'class="pr"') && str_contains($o, 'Praktikanten ausblenden'), 'Urlaubsplan: Praktikanten zugeschaltet');
check(!str_contains(aufruf($dir, $up . '&prakt=1', 'ben', 'eigenes,urlaub'), 'class="pe-prakt"'), 'Urlaubsplan: ohne Recht „akte“ keine Praktikanten');

check(str_contains(ort($post(['aktion' => 'lehr-person-loeschen', 'id' => (string)$lid])), 'ok=lehr-weg') && (int)db($dir)->query('SELECT COUNT(*) FROM lehr_dokumente')->fetchColumn() === 0, 'Person mit Dokumenten gelöscht');

// ---- Stellen und Bewerbungen (Recht „bewerbungen“) ----
$bw = '/personal/team?ansicht=bewerbungen';
check(str_contains(aufruf($dir, $bw, 'ben', 'eigenes,akte'), '#CODE=200') && !str_contains(aufruf($dir, $bw, 'ben', 'eigenes,akte'), 'Stelle ausschreiben')
    && !str_contains(aufruf($dir, '/personal/team', 'ben', 'eigenes,akte'), 'ansicht=bewerbungen'), 'ohne Recht keine Bewerbungen');
$o = aufruf($dir, '/personal/team', 'ben', 'eigenes,bewerbungen');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Stelle ausschreiben') && !str_contains($o, 'Neue Akte anlegen'), 'nur Recht „Bewerbungen“: gleich die Bewerbungen');
$bwPost = static fn(array $f) => aufruf($dir, $bw, 'ben', 'eigenes,bewerbungen', 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64)] + $f);
$hpS = '/personal/team?ansicht=homepage';
$o = aufruf($dir, $hpS . '&w=neu&vorlage=mfa', 'ben', 'eigenes,bewerbungen');
check(str_contains($o, 'Medizinische Fachangestellte (m/w/d)') && str_contains($o, 'name="aufgaben"'), 'Stelle aus Vorlage');
$o = $bwPost(['aktion' => 'stelle', 'id' => '0', 'titel' => 'Medizinische Fachangestellte (m/w/d)', 'art' => 'mfa', 'umfang' => 'teil', 'online' => '1', 'text' => 'Wir suchen Verstärkung.', 'aufgaben' => "Empfang\nLabor"]);
$sid = (int)db($dir)->query('SELECT MAX(id) FROM stellen')->fetchColumn();
check($sid > 0 && str_contains(ort($o), 'ansicht=homepage&w=s' . $sid) && str_contains(ort($o), 'info='), 'Stelle gespeichert: ' . ort($o));
$o = aufruf($dir, $hpS . '&w=s' . $sid, 'ben', 'eigenes,bewerbungen');
check(str_contains($o, 'data-pe-kopiertext') && str_contains($o, '- Empfang'), 'Text für Stellenbörsen zum Kopieren');
$o = $bwPost(['aktion' => 'bewerbung-neu', 'stelle' => (string)$sid, 'vorname' => 'Lina', 'nachname' => 'Beispiel', 'email' => 'lina@example.org', 'quelle' => 'post']);
$bid = (int)db($dir)->query('SELECT MAX(id) FROM bewerbungen')->fetchColumn();
check($bid > 0 && str_contains(ort($o), 'b=' . $bid), 'Bewerbung eingetragen');
$o = aufruf($dir, $bw, 'ben', 'eigenes,bewerbungen');
check(str_contains($o, 'Lina Beispiel') && str_contains($o, 'class="pe-fs"') && str_contains($o, 'Eingang bestätigen'), 'Übersicht mit Fortschritt');
check(str_contains(aufruf($dir, '/personal/team', 'ben', 'eigenes,bewerbungen'), '<span class="zaehler">1</span>'), 'Zähler am Reiter');
$o = aufruf($dir, $bw . '&b=' . $bid, 'ben', 'eigenes,bewerbungen');
check(str_contains($o, 'class="pe-schritte"') && str_contains($o, 'Nächster Schritt') && str_contains($o, 'data-hochladen="/personal/hochladen?bewerbung=' . $bid . '"'), 'Einzelansicht');
$o = aufruf($dir, '/personal/hochladen?bewerbung=' . $bid, 'ben', 'eigenes,bewerbungen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_PERSONAL_DATEI' => 'Lebenslauf.pdf',
    'CONTENT_TYPE' => 'application/octet-stream'], "%PDF-1.4\n% Lebenslauf\n");
$did = (int)db($dir)->query('SELECT MAX(id) FROM bewerbung_dateien')->fetchColumn();
check($did > 0 && str_contains(aufruf($dir, '/personal/bewerbung-dokument/' . $did, 'ben', 'eigenes,bewerbungen'), '%PDF-1.4') && str_contains(aufruf($dir, '/personal/bewerbung-dokument/' . $did, 'ben', 'eigenes,akte'), '#CODE=403'), 'Unterlage hochgeladen, nur mit Recht lesbar: ' . substr($o, 0, 200));
$o = $bwPost(['aktion' => 'bewerbung-schritt', 'id' => (string)$bid, 'ziel' => 'gespraech', 'termin' => $jahr . '-07-01T09:00']);
check(db($dir)->query("SELECT stand FROM bewerbungen WHERE id = $bid")->fetchColumn() === 'gespraech', 'Gespräch eingetragen');
// Kontaktdaten ändern: Stift am Kasten, Verweis unter dem ausgegrauten Haken, zurück zum gewählten Schritt; die Adresse der Seite bleibt ohne Inhalte
db($dir)->exec("UPDATE bewerbungen SET email = '' WHERE id = $bid");
$o = aufruf($dir, $bw . '&b=' . $bid . '&schritt=absage', 'ben', 'eigenes,bewerbungen');
check(str_contains($o, 'id="bw-kontakt"') && str_contains($o, 'schritt=absage&amp;kontakt=1#bw-kontakt">E-Mail-Adresse eintragen</a>'), 'ohne Adresse: direkt eintragen');
check(str_contains(aufruf($dir, $bw . '&b=' . $bid . '&schritt=absage&kontakt=1', 'ben', 'eigenes,bewerbungen'), 'value="bewerbung-kontakt"'), 'Formular für die Kontaktdaten');
check(str_contains(urldecode(ort($bwPost(['aktion' => 'bewerbung-kontakt', 'id' => (string)$bid, 'schritt' => 'absage', 'email' => 'falsch']))), 'gültige Adresse'), 'ungültige Adresse abgelehnt');
check(str_contains(ort($bwPost(['aktion' => 'bewerbung-kontakt', 'id' => (string)$bid, 'schritt' => 'absage', 'email' => 'falsch'])), '&b=' . $bid . '&schritt=absage&kontakt=1&'), 'nach dem Fehler dasselbe Formular beim gewählten Schritt');
$o = ort($bwPost(['aktion' => 'bewerbung-kontakt', 'id' => (string)$bid, 'schritt' => 'absage', 'email' => 'lina@example.org', 'telefon' => '']));
check(str_contains($o, '&schritt=absage') && str_ends_with($o, '#bw-schritt') && !str_contains($o, 'lina') && db($dir)->query("SELECT email FROM bewerbungen WHERE id = $bid")->fetchColumn() === 'lina@example.org', 'gespeichert, zurück zum Schritt: ' . $o);
check(str_contains(ort(aufruf($dir, $bw, 'ben', 'eigenes,akte', 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64), 'aktion' => 'bewerbung-kontakt', 'id' => (string)$bid, 'email' => 'x@example.org'])), 'fehler='), 'Kontaktdaten nur mit Recht');
$o = $bwPost(['aktion' => 'bewerbung-einstellen', 'id' => (string)$bid, 'eintritt' => $jahr . '-08-01']);
$akte = (int)db($dir)->query("SELECT akte FROM bewerbungen WHERE id = $bid")->fetchColumn();
check($akte > 0 && str_contains(ort($o), 'id=' . $akte) && (int)db($dir)->query("SELECT COUNT(*) FROM dokumente WHERE mitarbeiter = $akte")->fetchColumn() === 1, 'eingestellt: Akte mit Unterlage');
check(str_contains($bwPost(['aktion' => 'stelle-loeschen', 'id' => (string)$sid]), 'Archiv'), 'Stelle mit Bewerbung nicht löschbar');
check(str_contains(ort($bwPost(['aktion' => 'stelle-archiv', 'id' => (string)$sid, 'archiv' => '1'])), 'info=') && (int)db($dir)->query("SELECT archiv FROM stellen WHERE id = $sid")->fetchColumn() === 1, 'Stelle im Archiv');

// ---- Team → Homepage: Texte, E-Mails, Wochen, Vorlagen, Verdacht (Entwurf C) ----
mkdir("$dir/homepage_personal", 0770);
$hpPost = static fn(array $f, string $rechte = 'eigenes,akte', string $q = '&w=famulatur') => aufruf($dir, $hpS . $q, 'ben', $rechte, 'mitarbeiter', ['praxisherz-csrf' => str_repeat('b', 64)] + $f);
$stand = static fn(): array => json_decode((string)file_get_contents("$dir/homepage_personal/stellen.json"), true);
$o = aufruf($dir, $hpS, 'ben', 'eigenes,akte');
check(str_contains($o, 'Auf der Homepage') && str_contains($o, 'data-vs="text"') && str_contains($o, 'name="knopf"') && str_contains($o, '>Wochen</a>') && !str_contains($o, 'Stelle ausschreiben') && str_contains($o, '/homepage/einrichtung#texte-stellen'), 'mit „akte“ nur die Lehrplätze');
$o = aufruf($dir, $hpS . '&w=famulatur', 'ben', 'eigenes,bewerbungen');
check(!str_contains($o, 'Blockpraktikum') && str_contains($o, 'Stelle ausschreiben'), 'mit „bewerbungen“ nur die Stellen');
check(!str_contains(aufruf($dir, $hpS, 'ben', 'eigenes,zeiten'), 'pe-hpl'), 'ohne beide Rechte keine Seite');
check(str_contains(ort($hpPost(['aktion' => 'hp-platz-an', 'id' => 'famulatur', 'an' => '1'])), 'w=famulatur') && array_column($stand()['lehre']['plaetze'], 'art') === ['famulatur'] && $stand()['lehre']['wochen'] !== [], 'Schalter: Famulatur auf der Homepage');
check(str_contains(urldecode(ort($hpPost(['aktion' => 'hp-platz-an', 'id' => 'pj', 'an' => '1'], 'eigenes,bewerbungen'))), 'fehlt Ihnen das Recht'), 'Lehrplatz nur mit „akte“');
check(str_contains(urldecode(ort($hpPost(['aktion' => 'hp-platz', 'platz' => 'famulatur', 'text' => 'Noch nicht', 'knopf' => 'x', 'behalten' => '1', 'vorlage_name' => '']))), 'Name der Vorlage') && $stand()['lehre']['plaetze'][0]['text'] !== 'Noch nicht'
    && str_contains(urldecode(ort($hpPost(['aktion' => 'hp-mail', 'mail' => 'lehr_eingang', 'betreff' => 'Noch nicht', 'text' => 'x', 'behalten' => '1']))), 'Name der Vorlage') && db($dir)->query("SELECT COUNT(*) FROM einstellungen WHERE wert = 'Noch nicht'")->fetchColumn() == 0, 'ohne Namen der Vorlage wird nichts gespeichert');
$hpPost(['aktion' => 'hp-platz', 'platz' => 'famulatur', 'text' => 'Kommen Sie <b>zu uns</b>.', 'knopf' => 'Jetzt bewerben', 'vorlage_name' => 'Sommer']);
$o = aufruf($dir, $hpS . '&w=famulatur', 'ben', 'eigenes,akte');
check($stand()['lehre']['plaetze'][0]['knopf'] === 'Jetzt bewerben' && str_contains($o, 'Kommen Sie &lt;b&gt;zu uns&lt;/b&gt;.') && !str_contains($o, '<b>zu uns') && str_contains($o, '>Sommer</option>') && str_contains($o, 'nächste freie Woche ab'), 'Text, Vorschau und eigene Vorlage');
$vid = (int)db($dir)->query('SELECT id FROM textvorlagen')->fetchColumn();
check(str_contains(urldecode(ort($hpPost(['aktion' => 'hp-vorlage-weg', 'id' => (string)$vid], 'eigenes,bewerbungen'))), 'fehlt Ihnen das Recht'), 'fremde Vorlage nicht löschbar');
$hpPost(['aktion' => 'hp-vorlage-name', 'id' => (string)$vid, 'name' => 'Winter']);
check(db($dir)->query('SELECT name FROM textvorlagen')->fetchColumn() === 'Winter', 'Vorlage umbenannt');
$hpPost(['aktion' => 'hp-vorlage-weg', 'id' => (string)$vid]);
check((int)db($dir)->query('SELECT COUNT(*) FROM textvorlagen')->fetchColumn() === 0, 'Vorlage gelöscht');
$o = aufruf($dir, $hpS . '&w=famulatur&r=mails', 'ben', 'eigenes,akte');
check(str_contains($o, 'Ihre Bewerbung: Famulatur') && str_contains($o, 'name="auto" value="1" checked') && str_contains($o, '>Zusage</a>'), 'E-Mails des Lehrplatzes mit Vorschau');
$o = ort($hpPost(['aktion' => 'hp-mail', 'mail' => 'lehr_eingang', 'betreff' => 'Danke', 'text' => 'Hallo {vorname}.'], 'eigenes,akte', '&w=famulatur&r=mails'));
check(str_contains($o, 'r=mails') && str_contains(aufruf($dir, $hpS . '&w=famulatur&r=mails', 'ben', 'eigenes,akte'), 'Hallo Lena.') && !str_contains(aufruf($dir, $hpS . '&w=famulatur&r=mails', 'ben', 'eigenes,akte'), 'value="1" checked'), 'E-Mail und Schalter gespeichert');
check(str_contains(urldecode(ort($hpPost(['aktion' => 'hp-mail', 'mail' => 'absage', 'betreff' => 'x', 'text' => 'y']))), 'fehlt Ihnen das Recht') && str_contains(urldecode(ort($hpPost(['aktion' => 'hp-mail', 'mail' => 'quatsch', 'betreff' => 'x', 'text' => 'y']))), 'fehlt Ihnen das Recht'), 'E-Mails der Stellen nur mit „bewerbungen“');
$o = aufruf($dir, $hpS . '&w=famulatur&r=wochen', 'ben', 'eigenes,akte');
check(str_contains($o, 'class="pe-wochen"') && str_contains($o, 'name="lehr_max"') && str_contains($o, 'name="heim" value="famulatur"') && str_contains($o, 'Umbau'), 'Wochen mit Sperren und Höchstzahl');
$frueher = $stand()['lehre']['wochen'][0];
$o = ort($hpPost(['aktion' => 'lehr-sperre', 'heim' => 'famulatur', 'von' => $frueher, 'bis' => $frueher, 'grund' => 'Inventur']));
check(str_contains($o, 'ansicht=homepage') && str_contains($o, 'r=wochen') && str_contains(aufruf($dir, $hpS . '&w=famulatur&r=wochen', 'ben', 'eigenes,akte'), 'Inventur') && $stand()['lehre']['wochen'][0] !== $frueher, 'Sperre von hier, Homepage gleich aktuell: ' . $o);
// Bewerbungen von der Homepage: eine echte, zwei auffällige
@mkdir("$dir/homepage_personal/bewerbung", 0770);
foreach (['aaaaaaaaaaaaaaaa' => ['platz' => 'famulatur', 'vorname' => 'Lena', 'nachname' => 'Muster', 'email' => 'lena@example.org', 'uni' => 'Universität Musterstadt', 'famulatur' => 3, 'ziele' => 'Ultraschall <üben>', 'wochen' => [$stand()['lehre']['wochen'][20]]],
    'bbbbbbbbbbbbbbbb' => ['platz' => 'block', 'vorname' => 'Max', 'nachname' => 'Angebot', 'nachricht' => 'www.example.org'], 'cccccccccccccccc' => ['stelle' => 0, 'vorname' => 'Eva', 'nachname' => 'Reklame', 'nachricht' => 'Bitcoin für alle']] as $kn => $f)
    file_put_contents("$dir/homepage_personal/bewerbung/$kn.json", json_encode(['format' => 1, 'kennung' => $kn] + $f));
$o = aufruf($dir, $lp, 'ben', 'eigenes,akte');
check(str_contains($o, 'Lena Muster') && !str_contains($o, 'Max Angebot') && str_contains($o, '>Verdacht <span class="n">1</span>'), 'Lehrbewerbung übernommen, Verdacht getrennt');
$lena = (int)db($dir)->query("SELECT id FROM lehr_personen WHERE vorname = 'Lena'")->fetchColumn();
$o = aufruf($dir, $lp . '&p=' . $lena, 'ben', 'eigenes,akte');
check(str_contains($o, '3. Famulatur') && str_contains($o, 'Ultraschall &lt;üben&gt;') && str_contains($o, 'über die Homepage'), 'Karte zeigt Famulatur, Ziele und Herkunft');
$o = aufruf($dir, $lp . '&p=' . $lena . '&aendern=1', 'ben', 'eigenes,akte');
check(str_contains($o, '<option value="3" selected>3. Famulatur') && str_contains($o, 'name="ziele"'), 'beides änderbar');
$o = aufruf($dir, $hpS . '&w=verdacht', 'ben', 'eigenes,akte');
check(str_contains($o, 'Max Angebot') && str_contains($o, 'Internetadresse') && !str_contains($o, 'Eva Reklame') && str_contains($o, 'Ist echt') && str_contains($o, 'von selbst gelöscht'), 'Verdacht der Lehrpraxis');
$veva = (int)db($dir)->query("SELECT id FROM verdacht WHERE platz = ''")->fetchColumn();
$vmax = (int)db($dir)->query("SELECT id FROM verdacht WHERE platz = 'block'")->fetchColumn();
check(str_contains(urldecode(ort($hpPost(['aktion' => 'verdacht-weg', 'id' => (string)$veva], 'eigenes,akte', '&w=verdacht'))), 'fehlt Ihnen das Recht'), 'Verdacht zu Stellen braucht „bewerbungen“');
$hpPost(['aktion' => 'verdacht-weg', 'id' => (string)$veva], 'eigenes,bewerbungen', '&w=verdacht');
$hpPost(['aktion' => 'verdacht-echt', 'id' => (string)$vmax], 'eigenes,akte', '&w=verdacht');
check((int)db($dir)->query('SELECT COUNT(*) FROM verdacht')->fetchColumn() === 0 && (int)db($dir)->query("SELECT COUNT(*) FROM lehr_personen WHERE vorname = 'Max' AND offen = 1")->fetchColumn() === 1
    && (int)db($dir)->query("SELECT COUNT(*) FROM bewerbungen WHERE vorname = 'Eva'")->fetchColumn() === 0, 'gelöscht bzw. übernommen');

// Bewerbung ohne Zeitraum: Zusage geht erst mit Zeitraum hinaus; doppelt angefragte Woche ist an der Person zu sehen
$max = (int)db($dir)->query("SELECT id FROM lehr_personen WHERE vorname = 'Max' AND offen = 1")->fetchColumn();
db($dir)->exec("UPDATE lehr_personen SET email = 'max@example.org' WHERE id = $max");
$o = aufruf($dir, $lp . '&zusage=' . $max, 'ben', 'eigenes,akte');
check(str_contains($o, 'Es ist noch kein Zeitraum eingetragen') && str_contains($o, 'Wird ohne Zusage am'), 'Zusage ohne Zeitraum: Hinweis und Löschfrist');
$o = ort($hpPost(['aktion' => 'lehr-zusage', 'id' => (string)$max, 'betreff' => 'Zusage', 'text' => 'Ihr Zeitraum: (Zeitraum bitte eintragen)']));
check(str_contains(urldecode($o), 'zuerst den Zeitraum') && str_contains($o, 'zusage=' . $max) && (int)db($dir)->query('SELECT zusage FROM lehr_personen WHERE id = ' . $max)->fetchColumn() === 0, 'Zusage ohne Zeitraum nicht verschickt: ' . $o);
$z = db($dir)->query("SELECT von, bis FROM lehr_zeiten WHERE person = $lena")->fetch(PDO::FETCH_ASSOC);
db($dir)->exec("INSERT INTO lehr_zeiten (person, von, bis, status) VALUES ($max, '{$z['von']}', '{$z['bis']}', 'anfrage')");
check(str_contains(aufruf($dir, $lp . '&p=' . $lena, 'ben', 'eigenes,akte'), 'Für diese Zeit liegt schon eine Anfrage vor.'), 'doppelt angefragte Woche: Hinweis an der Person');

// ---- Wenn etwas fehlt: direkter Weg dorthin ----
$pdo = db($dir);
$wert = static fn(string $k): string => (string)db($dir)->query('SELECT wert FROM einstellungen WHERE name = ' . db($dir)->quote($k))->fetchColumn();
$o = aufruf($dir, $lp . '&zusage=' . $lena, 'ben', 'eigenes,akte');
$pdo->exec("UPDATE lehr_personen SET email = '' WHERE id = $lena");
$o = aufruf($dir, $lp . '&zusage=' . $lena, 'ben', 'eigenes,akte');
check(str_contains($o, 'aendern=1#lp-person">E-Mail-Adresse eintragen</a>'), 'Zusage ohne Adresse: direkt eintragen');
$o = aufruf($dir, '/personal/team?ansicht=fortbildungen', 'erika', '', 'admin');
check(preg_match('~<td><a href="/personal/team\\?id=\\d+&amp;reiter=fortbildungen&amp;art=\\d+#eintragen" title="[^"]+ für [^"]+ eintragen"><span class="tag (err|warn)">~', $o) === 1, 'Matrix: Marke öffnet „Eintragen“');
$vorher = $wert('zeit_an');
$pdo->exec("UPDATE einstellungen SET wert = '0' WHERE name = 'zeit_an'");
check(str_contains(aufruf($dir, '/personal/terminal', 'ben', 'terminal'), 'Bitte die Praxisleitung fragen.') && str_contains(aufruf($dir, '/personal/terminal', 'erika', '', 'admin'), 'href="/personal/einstellungen#zeit">Einschalten</a>'), 'Terminal bei ausgeschalteter Zeiterfassung');
$pdo->exec("UPDATE einstellungen SET wert = '$vorher' WHERE name = 'zeit_an'");
$pdo->exec('UPDATE mitarbeiter SET zeit = 0');
$o = aufruf($dir, '/personal/team?ansicht=zeiten', 'erika', '', 'admin');
check(str_contains($o, 'Noch niemand nimmt an der Zeiterfassung teil') && preg_match('~href="/personal/team\\?id=\\d+&amp;reiter=zeiten#teilnahme"~', $o) === 1, 'niemand nimmt teil: Personen als Link');
$pdo->exec('PRAGMA foreign_keys = OFF');
$pdo->exec('DELETE FROM mitarbeiter');
foreach (['/personal/team?ansicht=zeiten', '/personal/team?ansicht=gehalt', '/personal/team?ansicht=fortbildungen', '/personal/dienstplan', '/personal/urlaub', '/personal/urlaub?ansicht=team'] as $s) {
    $o = aufruf($dir, $s, 'erika', '', 'admin');
    check(str_contains($o, 'Noch keine Personalakten angelegt.') && str_contains($o, 'href="/personal/team?neu=1"'), "$s ohne Akten: erste Akte anlegen");
}
check(str_contains(aufruf($dir, '/personal/dienstplan', 'ben', 'eigenes,dienstplan'), 'Bitte die Praxisleitung fragen.'), 'ohne Akten und ohne Recht: an die Praxisleitung');

echo "personal: Seiten in Ordnung\n";
