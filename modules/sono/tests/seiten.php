<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
// Modul Sono: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, open_basedir wie im Betrieb).
// Nur erfundene Daten; T2med wird nicht angefragt.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/sono-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/sono.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/sono.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => []]]));
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const ALLE = 'auftrag,befund,bausteine';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt

/** Ruft eine Seite auf; Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/sono', 'PRAXISHERZ_BENUTZER' => 'anna',
        'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'HTTP_HOST' => 'praxis.example.org',
        'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['id' => 'platz-1', 'name' => 'Sono-Zimmer', 'online' => true])),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; $_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' $GLOBALS["sono_test_modul"] = new PraxisherzModul("sono", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ($roh !== null ? ' $GLOBALS["sono_eingabe"] = stream_get_contents(STDIN);' : '')
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["sono_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ($GLOBALS['um'] ?? []) + ['PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PRAXISHERZ_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin']);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/sono.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function ort(string $o): string { return preg_match('/#ORT=(.*)$/', $o, $m) ? $m[1] : ''; }
function code(string $o): int { return preg_match('/#CODE=(\d+)/', $o, $m) ? (int)$m[1] : 0; }
function js(string $o): array { return json_decode((string)preg_replace('/\n#CODE=.*$/s', '', $o), true) ?? []; }
$post = static fn(array $d) => $d + ['praxisherz-csrf' => CSRF];
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];

// Zugang und leere Seite
check(code(aufruf($dir, '/sono/', '')) === 403, 'ohne Recht kein Zugang');
$o = aufruf($dir, '/sono/', ALLE);
check(code($o) === 200 && str_contains($o, 'Neue Untersuchung') && str_contains($o, 'id="so-plus"') && !str_contains($o, 'class="so-neu"') && str_contains($o, 'sono.js') && !str_contains($o, 'style="'), 'Startseite');
check(code(aufruf($dir, '/sono/einstellungen', ALLE)) === 403 && code(aufruf($dir, '/sono/einstellungen', ALLE, 'admin')) === 200, 'Einstellungen nur für Admins');
check(code(aufruf($dir, '/sono/bausteine', 'auftrag')) === 403 && code(aufruf($dir, '/sono/bausteine', ALLE)) === 200, 'Bausteine nur mit Recht');
check(code(aufruf($dir, '/sono/gibtsnicht', ALLE)) === 404, '404');
check(code(aufruf($dir, '/sono/assets/sono.css', ALLE)) === 200 && code(aufruf($dir, '/sono/assets/..%2Fx', ALLE)) === 404, 'Dateien');
check(js(aufruf($dir, '/sono/hinweise', ALLE)) === ['hinweise' => []], 'Hinweise leer');

// Gerät anlegen, Arbeitsplatz zuordnen
check(code(aufruf($dir, '/sono/einstellungen', ALLE, 'admin', ['aktion' => 'geraet', 'name' => 'X', 'ae' => 'HS40'])) === 403, 'ohne CSRF kein POST');
check(str_contains(aufruf($dir, '/sono/einstellungen', ALLE, 'admin'), '<a href="/sono/einstellungen?g=neu#geraete">Zuerst ein Gerät einrichten.</a>'), 'Messwerte ohne Gerät: Link');
check(str_contains(aufruf($dir, '/sono/', 'auftrag'), 'Noch kein Sonogerät eingerichtet. Bitte den Admin fragen.') && str_contains(aufruf($dir, '/sono/', ALLE, 'admin'), '(Einstellungen → Sonogerät)'), 'ohne Gerät: Weg für Admins, sonst Admin fragen');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'geraet', 'g' => '0', 'name' => 'Sono Zimmer 2', 'ae' => 'HS40', 'server_ae' => '']));
check(str_contains(ort($o), 'g=1'), 'Gerät gespeichert: ' . ort($o));
$o = aufruf($dir, '/sono/einstellungen?g=1', ALLE, 'admin');
check(preg_match('/<code>PH[A-Z2-9]{8}<\/code>/', $o) === 1 && str_contains($o, 'IP-Adresse fehlt') && str_contains($o, 'name="ip"') && str_contains($o, '11112') && str_contains($o, '11113') && str_contains($o, 'Samsung') && str_contains($o, 'Siemens'), 'Werte und Anleitungen am Gerät');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'platz', 'g' => '1']));
check(str_contains((string)db($dir)->query('SELECT plaetze FROM geraete')->fetchColumn(), 'platz-1'), 'Arbeitsplatz zugeordnet');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'geraet', 'g' => '0', 'name' => 'Zwei', 'ae' => 'HS40']));
check(str_contains(ort($o), 'fehler='), 'doppeltes Gerät wird gemeldet');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'bilder', 'clips' => 'beides', 'ablage_ordner' => 'Sono/Praxis']));
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'aufbewahrung', 'behalten_monate' => '99', 'warteliste_stunden' => '8']));
check(str_contains(ort($o), 'ok=') && str_ends_with(trim(ort($o)), '#aufbewahrung'), 'Aufbewahrung: zurück zum selben Teil: ' . ort($o));
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('behalten_monate', '24')");      // aus der Zeit vor den zentralen Löschfristen
$werte = static fn(): array => db($dir)->query('SELECT name, wert FROM einstellungen')->fetchAll(PDO::FETCH_KEY_PAIR);
$e = $werte();
check($e['behalten_monate'] === '24' && $e['warteliste_stunden'] === '8' && $e['clips'] === 'beides' && $e['ablage_ordner'] === 'Sono/Praxis', 'Aufbewahrung ändert nur ihre Felder');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'bilder', 'clips' => 'einzel']));
$e = $werte();
check($e['behalten_monate'] === '24' && $e['warteliste_stunden'] === '8' && $e['clips'] === 'einzel' && $e['ablage_ordner'] === 'Sono/Praxis', 'Bilder speichern setzt die Aufbewahrung nicht zurück');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'aufbewahrung', 'warteliste_stunden' => '8']));
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'bilder', 'clips' => 'beides']));
check($werte()['behalten_monate'] === '24', 'früherer Wert bleibt, das Modul ändert ihn nicht mehr');
check(code(aufruf($dir, '/sono/einstellungen', ALLE, 'mitarbeiter', $post(['aktion' => 'aufbewahrung', 'warteliste_stunden' => '1']))) === 403 && $werte()['warteliste_stunden'] === '8', 'Aufbewahrung nur für Admins');
// Einstellungen nach Thema: Reihenfolge und alle bisherigen Kennungen
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
$lage = array_map(static fn(string $id): int|false => strpos($o, ' id="' . $id . '"'), ['g-geraet', 'geraete', 'zustand', 'messwerte', 'g-bilder', 'bilder', 'uebernahme', 'pdf', 'tirads', 'akte', 'aufbewahrung']);
$sortiert = $lage; sort($sortiert);
check(!in_array(false, $lage, true) && $lage === $sortiert && substr_count($o, 'class="einst-thema"') === 2, 'Themen und Teile: ' . json_encode($lage));
check(str_contains($o, 'unter Einrichtung → Module → Sono auf „Mehr“') && !str_contains($o, 'unter Einrichtung → Dienste'), 'Weg zum Neustart');
check(str_contains($o, 'Ohne Netzwerkordner bleiben alle Bilder auf dem Server (Einstellungen → Bilder und Netzwerkordner)'), 'Aufbewahrung ohne Netzwerkordner');
check(str_contains($o, '<a href="/verwaltung/uebersichten">Einrichtung → Übersichten</a>') && !str_contains($o, 'behalten_monate'), 'Löschfristen nur in der Basis');
// Empfang aus: oben in der Spalte mit Folge und Weg, für alle
$o = aufruf($dir, '/sono/', 'auftrag');
check(str_contains($o, '<p class="error" role="alert">Der Empfang für die Sonogeräte läuft nicht, neue Bilder kommen nicht an (Einrichtung → Module → Sono).</p>') && strpos($o, 'neue Bilder kommen nicht an') < strpos($o, 'id="so-liste"'), 'Hinweis Empfang');
file_put_contents("$dir/daten/dienst.json", json_encode(['zeit' => time(), 'warteliste' => true, 'bilder' => true]));
$o = aufruf($dir, '/sono/', 'auftrag');
check(!str_contains($o, 'neue Bilder kommen nicht an') && str_contains($o, 'Empfang läuft'), 'Empfang läuft');
// Im Betrieb liegt der Stand im Arbeitsspeicher; es gilt der jüngere (der Dienst weicht auf den Datenordner aus, wenn das nicht geht)
mkdir("$dir/ram/daten", 0700, true);
$GLOBALS["um"] = ["PRAXISHERZ_FLUECHTIG" => "$dir/ram"];
check(str_contains(aufruf($dir, '/sono/', 'auftrag'), 'Empfang läuft'), 'Empfang: Stand im Datenordner gilt weiter');
rename("$dir/daten/dienst.json", "$dir/ram/daten/dienst.json");
check(str_contains(aufruf($dir, '/sono/', 'auftrag'), 'Empfang läuft'), 'Empfang: Stand im Arbeitsspeicher');
file_put_contents("$dir/daten/dienst.json", json_encode(['zeit' => time() - 30, 'warteliste' => false, 'bilder' => false]));
check(str_contains(aufruf($dir, '/sono/', 'auftrag'), 'Empfang läuft'), 'Empfang: der jüngere Stand gilt');
unset($GLOBALS["um"]);
unlink("$dir/daten/dienst.json");
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'akte', 'akte_kuerzel' => 'US', 'akte_umfang' => 'kurz']));
$e = db($dir)->query('SELECT name, wert FROM einstellungen')->fetchAll(PDO::FETCH_KEY_PAIR);
check($e['clips'] === 'beides' && $e['akte_kuerzel'] === 'US' && $e['akte_umfang'] === 'kurz' && $e['warteliste_stunden'] === '8', 'Einstellungen gespeichert');

// Untersuchung von Hand: MFA darf anlegen, aber nicht befunden
$platz = static fn(string $o): bool => preg_match('~</header>(?:<(?:p|div) class="(?:notice|error)"[^>]*>.*?</(?:p|div)>)?<div class="pk-platz">(.*?)</div><div[^>]* class="so-gitter~s', $o) === 1;      // Patientenkopf direkt unter dem Seitenkopf, vor Liste und Arbeitsfläche
$o = aufruf($dir, '/sono/?neu=1', 'auftrag');
check($platz($o) && $platz(aufruf($dir, '/sono/?liste=1', 'auftrag')) && !str_contains(aufruf($dir, '/sono/?liste=1', ''), 'pk-platz'), 'Patientenkopf ohne Patient über die ganze Breite');
check(str_contains($o, 'name="geburtsdatum"') && str_contains($o, 'name="geraet" value="1"'), 'einziges Gerät vorgewählt');
check(str_contains($o, '<label for="so-neu-nummer">') && str_contains($o, '<input id="so-neu-nummer" name="nummer"'), 'Patientennummer trägt ihre Beschriftung (nicht der Hilfeknopf)');
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Max Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'art' => 'abdomen', 'geraet' => '1']));
check(str_contains(ort($o), 'id=1'), 'angelegt: ' . ort($o));
$nach = aufruf($dir, ort($o), 'auftrag');
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Beispiel, Erika', 'geburtsdatum' => '02.03.1960', 'nummer' => '4790', 'pquelle' => 'telefonbuch', 'geschlecht' => 'female', 'art' => 'abdomen', 'geraet' => '1']));
$gid = (int)preg_replace('/^.*id=(\d+).*$/', '$1', ort($o));
check(db($dir)->query("SELECT geschlecht FROM studien WHERE id = $gid")->fetchColumn() === 'w' && db($dir)->query('SELECT geschlecht FROM studien WHERE id = 1')->fetchColumn() === '', 'Geschlecht aus dem Verzeichnis im Auftrag, sonst leer');
db($dir)->exec("DELETE FROM studien WHERE id = $gid");
check(str_contains($nach, '<div class="notice" role="status">Der Patient steht jetzt auf der Warteliste des Geräts.</div>') && !str_contains($nach, '<p class="notice" role="status">'), 'Meldung nach dem Anlegen bleibt oben (rückt nicht ins Patientenfeld)');
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Max Mustermann', 'geburtsdatum' => 'unsinn', 'art' => 'abdomen']));
check(str_contains(ort($o), 'fehler=') && str_contains(ort($o), 'neu=1'), 'falsches Datum zurück zum Formular');
$o = aufruf($dir, '/sono/?id=1', 'auftrag');
check($platz($o) && $platz($nach) && preg_match('~class="pk-info[^"]*"[^>]*>[^<]*Auftrag~', $o) === 0 && preg_match('~<p class="so-zurzeile">Abdomen[^<]* · Auftrag von [^<]+</p>~', $o) === 1
    && strpos($o, 'so-zurzeile') > strpos($o, 'class="so-mitte"'), 'Patientenkopf über die ganze Breite, Angaben zur Untersuchung über der Arbeitsfläche');
check(str_contains($o, 'Max Mustermann') && !str_contains($o, 'id="so-abschluss"'), 'MFA sieht die Untersuchung, schließt aber nicht ab');
$o = aufruf($dir, '/sono/?id=1', ALLE);
check(str_contains($o, 'id="so-befund"') && str_contains($o, 'id="so-abschluss"') && str_contains($o, 'Unauffälliger sonographischer Befund'), 'Befund mit Normalbefund');
check(preg_match('/value="normal groß"[^>]*checked/', $o) === 1 && preg_match('/value="Steatose I°"[^>]*checked/', $o) === 0, 'Normalbausteine vorgewählt');

// Befund speichern (JSON), Vorschau kommt vom Server
$normal = [];
check(code(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, [], '{}')) === 403, 'Befund ohne CSRF');
check(code(aufruf($dir, '/sono/befund', 'auftrag', 'mitarbeiter', null, $kopf, json_encode(['id' => 1, 'befund' => []]))) === 403, 'Befund ohne Recht');
$a = js(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => 1, 'normal' => true])));
check(($a['ok'] ?? false) === true && str_contains($a['vorschau'], 'Leber') && str_contains($a['beurteilung'], 'Unauffälliger'), 'Normalbefund gespeichert: ' . json_encode($a));
$organe = array_keys(json_decode((string)(new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel"))->entschluesseln((string)db($dir)->query('SELECT befund FROM studien WHERE id = 1')->fetchColumn(), 'befund'), true)['organe']);
$a = js(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => 1, 'befund' => ['organe' => [$organe[0] => ['c' => ['Steatose II°'], 't' => '<script>x</script>']], 'werte' => ['leber_mcl' => ['w' => '152']]]])));
check(str_contains($a['beurteilung'], 'Steatose II°') && str_contains($a['vorschau'], '152 mm') && !str_contains($a['vorschau'], '<script>') && str_contains($a['vorschau'], '&lt;script&gt;'), 'Auffälliges in Beurteilung und Vorschau, HTML entschärft');
check(code(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => 99, 'befund' => []]))) === 404, 'unbekannte Untersuchung');
// Diagnose am Baustein und Procedere: kommen vom Server zurück, stehen in Vorschau und Seite
check(str_contains($a['dx'], 'data-dx="K76.0"') && str_contains($a['dx'], 'Dauerdiagnose') && str_contains($a['vorschau'], 'Fettleber (K76.0 G, Dauerdiagnose)'), 'Diagnose zum Baustein: ' . $a['dx']);
$a = js(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => 1, 'befund' => ['organe' => [$organe[0] => ['c' => ['Steatose II°'], 't' => '']], 'werte' => ['leber_mcl' => ['w' => '152']], 'dx_aus' => ['K76.0'], 'procedere' => 'Kontrolle <b>in 6 Monaten']])));
check(!str_contains($a['dx'], 'checked') && !str_contains($a['vorschau'], 'K76.0') && str_contains($a['vorschau'], 'Procedere:') && !str_contains($a['vorschau'], '<b>in'), 'abgewählte Diagnose, Procedere entschärft: ' . $a['dx']);
$o = aufruf($dir, '/sono/?id=1', ALLE);
check(str_contains($o, 'id="so-dx"') && str_contains($o, 'id="so-procedere"') && str_contains($o, 'name="abstand" value="m3" class="vg-chip" aria-pressed="false">3 Monate<') && !str_contains($o, 'data-proc="Kontrolle') && str_contains($o, 'value="m6" class="vg-chip on"'), 'Befundseite mit Diagnosen, Procedere und Blasen für die Kontrolle (nicht zusätzlich als Vorschlag)');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'id="pdf"') && str_contains($o, 'Ergebnis zuerst') && str_contains($o, 'value="c" checked') && str_contains($o, '/verwaltung/praxis#logo') && str_contains($o, 'Noch kein Praxislogo'), 'Einstellung Befund-PDF');
check(str_contains($o, 'data-so-pdfbsp="/sono/beispiel/"') && str_contains($o, 'src="/sono/beispiel/c.pdf#') && str_contains($o, 'Beispiel: <span data-so-pdfbsp-name>Ergebnis zuerst</span>'), 'Beispiel-Befund unter der Auswahl');
$bsp = aufruf($dir, '/sono/beispiel/b.pdf', ALLE, 'admin');
check(code($bsp) === 200 && str_starts_with($bsp, '%PDF-') && code(aufruf($dir, '/sono/beispiel/b.pdf', ALLE)) === 403 && code(aufruf($dir, '/sono/beispiel/x.pdf', ALLE, 'admin')) !== 200, 'Beispiel-PDF nur für Admins, nur a/b/c');
$o = aufruf($dir, '/sono/?neu=1', ALLE);
check(str_contains($o, 'so-artchip') && substr_count($o, 'class="ico so-art"') >= 7, 'Symbol je Untersuchungsart');
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'holen', 'id' => '1']));
check(str_contains(urldecode(ort($o)), 'Es gibt nichts zu holen'), 'Bilder holen ohne ausgelagerte Bilder: ' . ort($o));
$o = aufruf($dir, '/sono/holen-stand?id=1', ALLE, 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], '');
check(json_decode(strstr($o, "\n#CODE", true), true) === ['offen' => 0, 'geholt' => 0, 'fehler' => ''] && code(aufruf($dir, '/sono/holen-stand?id=999', ALLE, 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], '')) === 404, 'Stand des Zurückholens: ' . $o);
check(code(aufruf($dir, '/sono/holen-stand?id=1', ALLE)) === 403, 'Stand des Zurückholens nur per POST mit Marke');
// Warten auf Bilder: nur die Zahl (gleich der Zahl, mit der die Seite gebaut wurde), nicht die ganze Seite
$zahl = (int)db($dir)->query('SELECT COUNT(*) FROM bilder WHERE studie = 1')->fetchColumn();
$o = aufruf($dir, '/sono/bilder-zahl?id=1', ALLE);
check(json_decode(strstr($o, "\n#CODE", true), true) === ['zahl' => $zahl] && code(aufruf($dir, '/sono/bilder-zahl?id=999', ALLE)) === 404, 'Zahl der Bilder: ' . $o);
check(str_contains(aufruf($dir, '/sono/?id=1', ALLE), 'data-so-zahl="' . $zahl . '" data-so-quelle="/sono/bilder-zahl?id=1"'), 'Seite ohne Zahl der Bilder');
check(!str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/sono.js'), 'fetch(location.href'), 'Warten auf Bilder holt die ganze Seite');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'pdf', 'pdf_layout' => 'a']));
check(str_contains(ort($o), '#pdf') && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'pdf_layout'")->fetchColumn() === 'a', 'Layout gespeichert');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'pdf', 'pdf_layout' => 'zzz']));
check(db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'pdf_layout'")->fetchColumn() === 'c', 'unbekanntes Layout = Vorgabe');
$o = aufruf($dir, '/sono/bausteine?art=abdomen', ALLE);
check(str_contains($o, 'name="procedere"') && str_contains($o, '| K80.20 | Cholezystolithiasis | dauer'), 'Bausteine-Seite zeigt Diagnose und Procedere-Vorschläge');
check(str_contains($o, 'data-so-bsed="abdomen"') && str_contains($o, 'data-so-gl') && substr_count($o, 'data-so-teil=') === 5 && substr_count($o, 'data-so-organ') >= 3 && !str_contains($o, ' style='), 'Bausteine-Seite: Gerüst für Gliederung und Tabelle');

// PDF und Abschluss ohne T2med
$o = aufruf($dir, '/sono/pdf/1', ALLE);
check(str_starts_with($o, '%PDF-1.'), 'PDF-Vorschau');
check(code(aufruf($dir, '/sono/pdf/1', 'bausteine')) === 403, 'PDF nicht ohne Recht');
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'senden', 'id' => '1', 'teile' => ['pdf', 'eintrag']]));
check(str_contains(ort($o), 'fehler=') && db($dir)->query('SELECT status FROM studien WHERE id = 1')->fetchColumn() === 'befund', 'Senden ohne T2med-Start wird erklärt');
check(str_contains(aufruf($dir, ort($o), ALLE), 'nicht aus T2med gestartet'), 'Meldung erscheint');
check(!str_contains(aufruf($dir, '/sono/?id=1&fehler=Gef%C3%A4lscht&s=0000', ALLE), 'Gefälscht'), 'fremde Meldung in der Adresse wird nicht gezeigt');
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'abschliessen', 'id' => '1']));
check(str_contains(ort($o), 'fehler='), 'MFA darf nicht abschließen');
aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'abschliessen', 'id' => '1']));
check(db($dir)->query('SELECT status FROM studien WHERE id = 1')->fetchColumn() === 'uebertragen' && is_file("$dir/daten/studien/1/befund.pdf"), 'abgeschlossen, PDF liegt bereit');
$o = aufruf($dir, '/sono/?bereich=fertig&id=1', ALLE);
check(str_contains($o, 'Abgeschlossen am') && str_contains($o, 'Steatose II°'), 'fertige Untersuchung');
aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'oeffnen', 'id' => '1']));

// Start aus T2med nur über den geprüften Starter
$o = aufruf($dir, '/starter/sono', '', 'mitarbeiter', null, ['PRAXISHERZ_OEFFENTLICH' => 'starter', 'PRAXISHERZ_STARTER_GEPRUEFT' => '0'], '{}');
check(code($o) >= 400, 'Starter ohne Prüfung abgelehnt');
$o = aufruf($dir, '/starter/sono', '', 'mitarbeiter', null, ['PRAXISHERZ_OEFFENTLICH' => 'starter', 'PRAXISHERZ_STARTER_GEPRUEFT' => '1'], json_encode(['context_id' => 'c1', 'oauth_token' => 't', 'fhir_base_url' => 'https://fremd.example.org']));
check(code($o) >= 400 && !str_contains($o, 'launch='), 'fremde FHIR-Adresse abgelehnt');
check(code(aufruf($dir, '/sono/start-einloesen', ALLE, 'mitarbeiter', $post(['code' => str_repeat('a', 64)]))) === 410, 'unbekannter Startcode');

// Aufrufe aus T2med: „Archiv“ und „Schnellstart“ (Startcode und Patient nachgestellt, T2med wird nicht angefragt)
$start = static function (string $ziel, string $kontext, string $nummer) use ($dir): string {
    $code = bin2hex(random_bytes(32));
    $pat = ['pid' => 'p-' . $nummer, 'nummer' => $nummer, 'name' => 'Erika Musterfrau', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1958-08-12', 'geschlecht' => 'w'];
    db($dir)->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute([$kontext, json_encode($pat), 'x', time() + 3600]);
    db($dir)->prepare('INSERT INTO starts (hash, kontext, bis, ziel) VALUES (?, ?, ?, ?)')->execute([hash('sha256', $code), $kontext, time() + 300, $ziel]);
    return $code;
};
$a = js(aufruf($dir, '/sono/start-einloesen', ALLE, 'mitarbeiter', $post(['code' => $start('archiv', 'ctx-a', '815')])));
check(str_contains($a['ziel'] ?? '', 'leer=1') && str_contains($a['ziel'], 'q=815'), 'Archiv ohne Untersuchung: ' . json_encode($a));
check(str_contains(aufruf($dir, $a['ziel'], ALLE), 'noch keine Untersuchung'), 'Hinweis im leeren Archiv');
$vorher = (int)db($dir)->query('SELECT COUNT(*) FROM studien')->fetchColumn();
$a = js(aufruf($dir, '/sono/start-einloesen', ALLE, 'mitarbeiter', $post(['code' => $start('neu:schilddruese', 'ctx-a', '815')])));
$neu = db($dir)->query('SELECT * FROM studien ORDER BY id DESC LIMIT 1')->fetch();
check((int)db($dir)->query('SELECT COUNT(*) FROM studien')->fetchColumn() === $vorher + 1 && $neu['art'] === 'schilddruese' && $neu['status'] === 'warteliste' && $neu['nummer'] === '815' && $neu['kontext'] === 'ctx-a'
    && $neu['quelle'] === 't2med' && str_ends_with($a['ziel'] ?? '', 'id=' . $neu['id']), 'Schnellstart legt mit einem Klick an: ' . json_encode($a));
$a = js(aufruf($dir, '/sono/start-einloesen', ALLE, 'mitarbeiter', $post(['code' => $start('neu:schilddruese', 'ctx-a', '815')])));
check((int)db($dir)->query('SELECT COUNT(*) FROM studien')->fetchColumn() === $vorher + 1 && str_ends_with($a['ziel'] ?? '', 'id=' . $neu['id']), 'zweiter Klick legt nichts doppelt an');
$a = js(aufruf($dir, '/sono/start-einloesen', ALLE, 'mitarbeiter', $post(['code' => $start('archiv', 'ctx-a', '815')])));
check(str_contains($a['ziel'] ?? '', 'id=' . $neu['id']) && str_contains($a['ziel'], 'bereich=alle'), 'Archiv zeigt die Untersuchung des Patienten: ' . json_encode($a));
$o = aufruf($dir, '/sono/?neu=1&kontext=ctx-a', ALLE);
check(preg_match('/id="so-archiv" href="[^"]*id=' . $neu['id'] . '[^"]*bereich=alle/', $o) === 1 && str_contains($o, 'Archiv des Patienten'), 'Neue Untersuchung mit Knopf „Archiv des Patienten“');
check(!str_contains(aufruf($dir, '/sono/?neu=1', ALLE), 'id="so-archiv"'), 'ohne Patient kein Archiv-Knopf');
$a = js(aufruf($dir, '/sono/start-einloesen', 'befund', 'mitarbeiter', $post(['code' => $start('neu:echo', 'ctx-b', '816')])));
check((int)db($dir)->query('SELECT COUNT(*) FROM studien')->fetchColumn() === $vorher + 1, 'Schnellstart ohne Recht „auftrag“ legt nichts an');
db($dir)->exec('DELETE FROM studien WHERE id = ' . (int)$neu['id']);
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'akte', 'akte_kuerzel' => 'SONO', 'akte_umfang' => 'voll', 'akte_bilder' => 'tiff', 'schnell_1' => 'venen', 'schnell_2' => 'unsinn']));
check(str_contains(ort($o), '#akte') && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'akte_bilder'")->fetchColumn() === 'tiff' && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'schnell_1'")->fetchColumn() === 'venen'
    && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'schnell_2'")->fetchColumn() === false, 'Bilder-Einstellung und Schnellstart gespeichert: ' . ort($o));
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'name="akte_bilder"') && str_contains($o, '<option value="tiff" selected>') && str_contains($o, '<option value="pdf">') && str_contains($o, 'name="schnell_3"') && !str_contains($o, 'style="'), 'Einstellungen zeigen Bilder-Auswahl und Schnellstart');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'akte', 'akte_kuerzel' => 'SONO', 'akte_umfang' => 'voll']));

// Bausteine der Praxis
$o = aufruf($dir, '/sono/bausteine', ALLE, 'mitarbeiter', $post(['aktion' => 'bausteine', 'art' => 'venen', 'titel' => 'Beinvenen', 'normal' => 'Kein Thrombosenachweis.', 'organ' => [['id' => '', 'name' => 'Rechts', 'text' => "+frei\n!Thrombose | I80.1 | Thrombose | akut | R"]]]));
check(str_contains(ort($o), 'ok='), 'Bausteine gespeichert: ' . ort($o));
check(str_contains(aufruf($dir, '/sono/bausteine?art=venen', ALLE), '!Thrombose | I80.1 | Thrombose | akut | R'), 'eigene Bausteine mit Seitenangabe sichtbar');
aufruf($dir, '/sono/bausteine', ALLE, 'mitarbeiter', $post(['aktion' => 'bausteine-zurueck', 'art' => 'venen']));
check((int)db($dir)->query('SELECT COUNT(*) FROM bausteine')->fetchColumn() === 0, 'zurückgesetzt');

// Geräteprofil: Export und Import (roh)
$o = aufruf($dir, '/sono/profil/1.json', ALLE, 'admin');
check(str_contains($o, 'praxisherz-sono-profil'), 'Profil-Export');
check(code(aufruf($dir, '/sono/profil/1.json', ALLE)) === 403, 'Profil nur für Admins');
$datei = json_encode(['format' => 'praxisherz-sono-profil', 'version' => 1, 'name' => 'Beispiel', 'zuordnung' => [['schema' => '99TEST', 'code' => 'L-1', 'bedeutung' => 'Liver', 'pfad' => '', 'ziel' => 'leber_mcl', 'faktor' => 10]]]);
$a = js(aufruf($dir, '/sono/profil/1', ALLE, 'admin', null, $kopf, $datei));
check(($a['ok'] ?? false) === true && str_contains((string)db($dir)->query('SELECT profil FROM geraete WHERE id = 1')->fetchColumn(), 'leber_mcl'), 'Profil eingelesen: ' . json_encode($a));
check(code(aufruf($dir, '/sono/profil/1', ALLE, 'admin', null, $kopf, 'Unsinn')) === 422, 'kaputtes Profil');

// Übernahme alter Bilderordner
$a = js(aufruf($dir, '/sono/import/vorschau', ALLE, 'admin', null, $kopf, json_encode(['ebene' => 1, 'dateien' => [['815_Mustermann/2024-03-05/a.jpg', 0], ['ohne/b.jpg', 0]]])));
check(($a['ordner'] ?? 0) === 1 && $a['ohne'] === 1 && $a['zeilen'][0]['nummer'] === '815', 'Vorschau der Übernahme: ' . json_encode($a));
$i = imagecreatetruecolor(64, 48); ob_start(); imagejpeg($i); $jpg = (string)ob_get_clean();
$a = js(aufruf($dir, '/sono/import', ALLE, 'admin', null, $kopf + ['HTTP_X_SONO_PFAD' => rawurlencode('815_Mustermann/2024-03-05/a.jpg'), 'HTTP_X_SONO_VON' => '0', 'HTTP_X_SONO_GESAMT' => (string)strlen($jpg), 'HTTP_X_SONO_ZEIT' => '0', 'HTTP_X_SONO_EBENE' => '1'], $jpg));
check(($a['stand'] ?? '') === 'bild', 'Bild übernommen: ' . json_encode($a));
check(code(aufruf($dir, '/sono/import', ALLE, 'mitarbeiter', null, $kopf + ['HTTP_X_SONO_PFAD' => 'x/a.jpg'], $jpg)) === 403, 'Übernahme nur für Admins');
$s = db($dir)->query("SELECT * FROM studien WHERE quelle = 'import'")->fetch();
// Patient 815 war vorher aus T2med geöffnet (Startcode oben): Name und Geburtsdatum kommen von dort, nicht aus dem Ordnernamen
check($s && $s['nummer'] === '815' && $s['name'] === 'Erika Musterfrau' && $s['geburtsdatum'] === '1958-08-12', 'übernommene Untersuchung: ' . json_encode($s));
$o = aufruf($dir, '/sono/?id=' . (int)$s['id'], ALLE);
check(str_contains($o, 'value="befund-uebernahme"'), 'Knopf „Befund anlegen“ an der Übernahme');
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'befund-uebernahme', 'id' => (string)$s['id'], 'art' => 'abdomen']));
$nb = db($dir)->query("SELECT * FROM studien WHERE quelle != 'import' AND nummer = '815' ORDER BY id DESC LIMIT 1")->fetch();
check($nb && $nb['status'] === 'befund' && $nb['art'] === 'abdomen' && $nb['kontext'] === 'ctx-a' && (int)db($dir)->query('SELECT COUNT(*) FROM bilder WHERE studie = ' . (int)$nb['id'])->fetchColumn() === 1,
    'neuer Befund zur Übernahme mit Kontext aus T2med: ' . json_encode($nb));
$bid = (int)db($dir)->query('SELECT id FROM bilder WHERE studie = ' . (int)$s['id'])->fetchColumn();
check(str_starts_with(aufruf($dir, "/sono/bild/$bid", 'auftrag'), "\xFF\xD8") && str_starts_with(aufruf($dir, "/sono/bild/$bid?g=k", 'auftrag'), "\xFF\xD8") && code(aufruf($dir, '/sono/bild/999', 'auftrag')) === 404, 'Bild und Vorschaubild');
$marken = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/daten", FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'jpg') $marken[] = '"' . dechex($f->getMTime()) . '-' . dechex($f->getSize()) . '"';
}
$treffer = array_filter($marken, static fn($m) => code(aufruf($dir, "/sono/bild/$bid", 'auftrag', 'mitarbeiter', null, ['HTTP_IF_NONE_MATCH' => $m])) === 304);
check($treffer && code(aufruf($dir, "/sono/bild/$bid", '', 'mitarbeiter', null, ['HTTP_IF_NONE_MATCH' => reset($treffer)])) === 403, 'Bild: unverändert nur nach Prüfung von Anmeldung und Recht');
$a = js(aufruf($dir, '/sono/bild-wahl', ALLE, 'mitarbeiter', null, $kopf, json_encode(['bild' => $bid, 'an' => true])));
check(isset($a['error']) || ($a['ok'] ?? false), 'Bildwahl antwortet');
$o = aufruf($dir, '/sono/?bereich=fertig&id=' . (int)$s['id'], ALLE);
check(str_contains($o, 'Übernommen') && str_contains($o, "/sono/bild/$bid"), 'übernommene Untersuchung ansehen');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'webkitdirectory') && str_contains($o, 'id="uebernahme"'), 'Bereich Übernahme');

// Löschen
aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'loeschen', 'id' => '1']));
check((int)db($dir)->query('SELECT COUNT(*) FROM studien WHERE id = 1')->fetchColumn() === 0, 'gelöscht');
// Arbeitsplatz ohne festes Gerät (z. B. Anmeldung): bei mehreren Geräten muss gewählt werden
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'geraet', 'g' => '0', 'name' => 'Sono Zimmer 3', 'ae' => 'ZWEITES', 'server_ae' => '']));
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'value="platz-wahl"') && str_contains($o, 'Arbeitsplätze ohne festes Gerät'), 'Einstellung wird angeboten');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'platz-wahl']));
check(str_contains(ort($o), '#geraete') && !str_contains(ort($o), 'fehler='), 'ohne Vorwahl gespeichert: ' . ort($o));
check(!str_contains((string)db($dir)->query('SELECT plaetze FROM geraete WHERE id = 1')->fetchColumn(), 'platz-1'), 'Zuordnung zum Gerät gelöst');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'value="platz-wahl-loesen"') && !str_contains($o, 'value="platz-wahl"'), 'Arbeitsplatz steht in der Liste');
$o = aufruf($dir, '/sono/?neu=1', 'auftrag');
check(str_contains($o, 'Bitte das Gerät wählen') && !str_contains($o, 'Alle Geräte') && preg_match('/name="geraet"[^>]*checked/', $o) === 0 && preg_match('/name="geraet"[^>]*required/', $o) === 1, 'kein Gerät vorgewählt, Wahl ist Pflicht');
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Max Mustermann', 'geburtsdatum' => '01.04.1970', 'art' => 'abdomen']));
check(str_contains(ort($o), 'fehler='), 'ohne Gerät wird nicht angelegt: ' . ort($o));
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Max Mustermann', 'geburtsdatum' => '01.04.1970', 'art' => 'abdomen', 'geraet' => '2']));
check(preg_match('/id=\d+/', ort($o)) === 1 && (int)db($dir)->query('SELECT geraet FROM studien ORDER BY id DESC LIMIT 1')->fetchColumn() === 2, 'mit gewähltem Gerät angelegt: ' . ort($o));
check(preg_match('/name="geraet"[^>]*checked/', aufruf($dir, '/sono/?neu=1', 'auftrag')) === 0, 'auch danach keine Vorwahl');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'platz-wahl-loesen', 'platz' => 'platz-1']));
check(preg_match('/name="geraet" value="2"[^>]*checked/', aufruf($dir, '/sono/?neu=1', 'auftrag')) === 1, 'ohne die Einstellung wieder das zuletzt gewählte Gerät');
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'geraet-loeschen', 'g' => '2']));
aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'geraet-loeschen', 'g' => '1']));
check((int)db($dir)->query('SELECT COUNT(*) FROM geraete')->fetchColumn() === 0, 'Gerät entfernt');
// Vorgänge: alle Untersuchungen, übernommene mit Marke; linke Liste nur die letzten 14 Tage, Enter-Suche über alle
$pdo = db($dir);
$alt = strtotime('2019-05-03 10:00');
$pdo->prepare("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, status, erstellt, bilder_zeit) VALUES ('PH99000001', '1.2.999.1', 'frei', 0, 'import', '000815', 'Hanna Probe', 'Hanna', 'Probe', '1961-02-03', 'uebertragen', ?, ?)")->execute([$alt, $alt]);
$pdo->prepare("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, status, erstellt, bilder_zeit) VALUES ('PH99000002', '1.2.999.2', 'carotis', 0, 'hand', '4711', 'Ösel Übermann', 'Ösel', 'Übermann', '1950-01-01', 'uebertragen', ?, ?)")->execute([time() - 3 * 86400, time() - 3 * 86400]);
$o = aufruf($dir, '/sono/?bereich=alle', ALLE);
check(str_contains($o, 'Übermann') && !str_contains($o, 'Hanna Probe') && str_contains($o, 'Letzte 14 Tage'), 'linke Liste nur 14 Tage');
check(!str_contains($o, 'Bilder da</span>') && str_contains($o, 'class="vg-ablage"'), 'Liste ohne Marke für den normalen Stand, „Letzte 14 Tage“ in der Ablage-Zeile');
$o = aufruf($dir, '/sono/?bereich=alle&q=815', ALLE);
check(str_contains($o, 'Hanna Probe') && str_contains($o, 'übernommen') && !str_contains($o, 'Übermann') && str_contains($o, 'Suche aufheben'), 'Suche links über alle Untersuchungen (Nummer ohne Nullen)');
check(str_contains(aufruf($dir, '/sono/?q=übermann', ALLE), 'Ösel Übermann'), 'Suche mit Umlaut, ohne Groß-/Kleinschreibung');
$o = aufruf($dir, '/sono/vorgaenge', ALLE);
check(str_contains($o, 'class="zeitwahl"') && str_contains($o, 'aria-current="true">Alle</a>') && !str_contains($o, '<select') && str_contains($o, '>Heute</a>') && str_contains($o, 'type="date" name="tag"') && str_contains($o, '<h2>Alle Untersuchungen</h2>') && str_contains($o, 'so-vg-tabelle') && str_contains($o, 'Hanna Probe') && str_contains($o, 'Übermann') && str_contains($o, '>Importiert<') && str_contains($o, '03.05.2019'), 'Vorgänge zeigen alle Untersuchungen');
$o = aufruf($dir, '/sono/vorgaenge?stand=import', ALLE);
check(str_contains($o, 'Hanna Probe') && !str_contains($o, 'Übermann'), 'Filter Importiert');
$o = aufruf($dir, '/sono/vorgaenge?zeit=jahr&tag=2019-07-01', ALLE);
check(str_contains($o, 'Hanna Probe') && !str_contains($o, 'Übermann') && str_contains($o, '1 Untersuchung'), 'Filter Jahr');
$o = aufruf($dir, '/sono/vorgaenge?q=03.02.1961&art=frei', ALLE);
check(str_contains($o, 'Hanna Probe') && !str_contains($o, 'Übermann'), 'Suche nach Geburtsdatum, Art übernommen');
check(str_contains(aufruf($dir, '/sono/vorgaenge?q=niemand', ALLE), 'Keine Untersuchung für diese Auswahl'), 'leere Suche');
check(code(aufruf($dir, '/sono/vorgaenge', 'bausteine')) === 403, 'Vorgänge nur mit Recht auf Untersuchungen');
// Wie in der Kasse: Pfeile, Datum, Heute, Blasen; der Suchtext steht in keiner Adresse
$o = aufruf($dir, '/sono/vorgaenge?zeit=monat&tag=2019-05-31&stand=import&q=Probe', ALLE);
check(str_contains($o, '<h2>Mai 2019</h2>') && str_contains($o, 'value="2019-05-31"') && str_contains($o, '/sono/vorgaenge?tag=2019-04-01&amp;zeit=monat&amp;stand=import"') && str_contains($o, '/sono/vorgaenge?tag=2019-06-01&amp;zeit=monat&amp;stand=import"'), 'Monat mit Pfeilen');
check(str_contains($o, 'class="vg-chip on" href="/sono/vorgaenge?stand=import') && str_contains($o, '>Erledigt</a>') && !str_contains($o, 'Fertig') && !preg_match('/href="[^"]*(?:q=|Probe)/', substr($o, (int)strpos($o, 'id="so-vg"'))), 'Filter als Blasen, Name nicht in Adressen');
check(str_contains(aufruf($dir, '/sono/vorgaenge?zeit=woche&tag=2026-01-01', ALLE), '<h2>Woche 01/2026 (29.12. – 04.01.2026)</h2>'), 'Woche beschriftet wie in der Kasse');
check(str_contains(aufruf($dir, '/sono/vorgaenge?zeit=tag&tag=2020-01-01&q=probe', ALLE), 'In allen Zeiträumen suchen'), 'nichts im Zeitraum: Weg zu allen');
$vg = static fn(array $e, array $kopf2 = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], string $rechte = ALLE) => aufruf($dir, '/sono/vorgaenge', $rechte, 'mitarbeiter', null, $kopf2, json_encode($e));
$j = js($vg(['q' => 'pro', 'zeit' => 'alle', 'art' => 'x', 'tag' => '2026-99-99', 'seite' => ['x']]));
check(array_keys($j) === ['oben', 'liste', 'wahl'] && str_contains($j['liste'], 'Hanna Probe') && !str_contains($j['liste'], 'Übermann') && !str_contains($j['oben'], 'pro"') && $j['wahl'] === ['zeit' => 'alle', 'tag' => date('Y-m-d'), 'stand' => 'alle', 'art' => ''], 'Suche beim Tippen: ' . json_encode($j['wahl'] ?? null));
check(code($vg(['q' => 'pro'], [])) === 403 && code($vg(['q' => 'pro'], $kopf, 'bausteine')) === 403, 'Suche nur mit Sitzung und Recht');
$o = aufruf($dir, '/sono/vorgaenge', ALLE, 'mitarbeiter', $post(['q' => 'Probe', 'stand' => 'import']));
check(code($o) === 200 && str_contains($o, 'Hanna Probe') && str_contains($o, 'value="Probe"') && str_contains($o, 'so-spalte') === false, 'Suche ohne Skript: ganze Seite');
$o = aufruf($dir, '/sono/?bereich=fertig', ALLE);
check(preg_match('~aria-current="page" title="[^"]*">Erledigt<span class="n">(\d+)</span>~', $o, $m) === 1 && (int)$m[1] === substr_count($o, 'class="vg-zeile ') && preg_match('~>Offen<span class="n">\d+</span>~', $o) === 1, 'Reiter „Erledigt“ mit Zahl der Liste: ' . json_encode($m ?? []));

// --- Befundseite nach Entwurf C, Herde und TIRADS-Rechner ---
$einst = static fn(array $d) => aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post($d + ['aktion' => 'tirads', 'g2' => '10', 'g3a' => '10', 'g3b' => '20', 'g4' => '15', 'g5' => '10', 'i2' => ['3', '5', 'J'], 'i3' => ['3', '5', 'J'], 'i4' => ['1', '1', 'J'], 'i5' => ['6', '12', 'M'], 'ifnp' => ['3', '5', 'J']]));
$tir = static fn(): array => json_decode((string)db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'tirads'")->fetchColumn(), true) ?? [];
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'id="tirads"') && str_contains($o, 'EU-TIRADS 2017') && str_contains($o, 'fachlich zu prüfen') && str_contains($o, 'fachlich geprüft'), 'Abschnitt TIRADS-Rechner');
check(code(aufruf($dir, '/sono/einstellungen', ALLE, 'mitarbeiter', $post(['aktion' => 'tirads', 'an' => '1', 'geprueft' => '1']))) === 403, 'Rechner nur für Admins');
check(str_contains(ort($einst(['an' => '1'])), 'fehler=') && empty($tir()['an']), 'nicht ohne „fachlich geprüft“');
check(str_contains($o, 'kein geprüftes') && str_contains($o, 'name="test"') && str_contains(ort($einst(['an' => '1', 'geprueft' => '1'])), 'fehler=') && empty($tir()['an']), 'nicht ohne Zustimmung zum Testbetrieb');
$einst(['an' => '1', 'geprueft' => '1', 'test' => '1']);
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(!str_contains($o, 'name="test"') && str_contains($o, 'Zugestimmt für die Praxis: Dr. med. Erika Beispiel'), 'Zustimmung nur einmal');
check($tir()['an'] === true && $tir()['frei']['wer'] === 'Dr. med. Erika Beispiel', 'eingeschaltet mit Name');
$einst(['an' => '1', 'geprueft' => '1', 'g4' => '12']);
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check($tir()['werte']['g4'] === 12 && str_contains($o, 'Werte der Praxis') && str_contains($o, 'Auf Vorgabe zurücksetzen'), 'eigene Werte');
$einst(['an' => '1', 'zuruecksetzen' => '1']);
check($tir()['werte']['g4'] === 15 && $tir()['an'] === false, 'zurückgesetzt, ohne neue Prüfung aus');
$einst(['an' => '1', 'geprueft' => '1']);

db($dir)->exec("INSERT INTO studien (uid, nr, name, vorname, nachname, geburtsdatum, geschlecht, nummer, art, geraet, status, quelle, erstellt, bilder_zeit) SELECT 'test.sd', 'T-1', 'Petra Platzhalter', 'Petra', 'Platzhalter', '1975-11-03', 'w', '2203', 'schilddruese', 0, 'bilder', 'hand', " . time() . ', ' . time());
$sd = (int)db($dir)->query("SELECT id FROM studien WHERE uid = 'test.sd'")->fetchColumn();
$felder = static function (string $html): array {   // Felder des Formulars wie im Browser (nur Angekreuztes)
    $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $x = new DOMXPath($d); $q = [];
    foreach ($x->query('//*[(ancestor::form[@id="so-befund"] and not(@form)) or @form="so-befund"][self::input or self::textarea or self::select]') as $e) {
        $n = $e->getAttribute('name'); if ($n === '' || in_array($e->getAttribute('type'), ['checkbox', 'radio'], true) && !$e->hasAttribute('checked')) continue;
        $q[] = urlencode($n) . '=' . urlencode($e->nodeName === 'textarea' ? $e->textContent : $e->getAttribute('value'));
    }
    parse_str(implode('&', $q), $aus);
    return $aus;
};
$seite = static fn(): string => aufruf($dir, '/sono/?id=' . $sd, ALLE);
$o = $seite();
check(!str_contains($o, 'style="') && str_contains($o, 'id="so-bar"') && str_contains($o, 'value="abschliessen-weiter"') && substr_count($o, 'aria-expanded="false"') >= 6 && str_contains($o, 'so-bilder keine'), 'Leiste oben, Übersicht je Organ zugeklappt, ohne Bilder kein Streifen');
check(preg_match('/id="so-procedere"[^>]*value=""/', $o) === 1, 'Procedere leer');
$f = $felder($o);
check(isset($f['c']['o1']) && $f['fuer_art'] === 'schilddruese' && !isset($f['h']), 'Formular vollständig: ' . json_encode(array_keys($f)));
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['neu' => 'o2:knoten'] + $f));
check(str_contains(ort($o), 'auf=o2') && !str_contains(ort($o), 'fehler='), 'Knoten ohne Skript: ' . ort($o));
check(str_contains(ort(aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['neu' => 'o2:knoten'] + $f))), 'fehler='), 'Befund nur mit Recht');
check(str_contains(ort(aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['fuer_art' => 'abdomen'] + $f))), 'fehler='), 'nicht in eine andere Untersuchungsart schreiben');
$f = $felder($seite());
check(isset($f['h']['h1']) && empty($f['h']['h1']['aufbau']) && $f['h']['h1']['a'] === '', 'Herd leer: ' . json_encode($f['h'] ?? null));
$f['h']['h1'] = ['a' => '18', 'b' => '12', 'c' => '14', 'aufbau' => 'solide', 'echo' => 'leicht', 'form' => 'oval', 'rand' => 'glatt', 'kalk' => 'nein'] + $f['h']['h1'];
$f['lkh']['h1'] = 'unauff';
$sende = static fn(array $f, array $mehr = [], string $recht = ALLE): string => aufruf($dir, '/sono/befund', $recht, 'mitarbeiter', null, $kopf, json_encode(['id' => $sd, 'form' => http_build_query($f)] + $mehr));
check(code($sende($f, [], 'auftrag')) === 403, 'JSON nur mit Recht');
$a = js($sende($f));
check(!empty($a['ok']) && str_contains($a['herde']['h1'], 'EU-TIRADS 4') && str_contains($a['herde']['h1'], 'über 15 mm') && $a['procedere'] === '' && !str_contains($a['beurteilung'], 'TIRADS') && str_contains($a['herde']['h1'], 'kein geprüftes Medizinprodukt') && preg_match('/value="(h1:[0-9a-f]{16})"/', $a['herde']['h1'], $m) === 1, 'Ergebniskasten, nichts übernommen');
$a = js($sende(['tirads' => $m[1]] + $f));
check($a['procedere'] === 'Überweisung zur Feinnadelpunktion' && str_contains($a['beurteilung'], 'EU-TIRADS 4') && $a['frage'] === '', 'mit einem Klick übernommen');
$f = $felder($seite());
$f['h']['h1']['kalk'] = 'ja';
$a = js($sende($f));
check($a['procedere'] === '' && str_contains($a['herde']['h1'], 'neu übernehmen') && $a['frage'] !== '' && $a['gesehen'] !== '', 'geändert, bitte neu übernehmen');
$f = $felder($seite());
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'abschliessen-weiter', 'gesehen' => ''] + $f));
check(str_contains(rawurldecode(ort($o)), 'bitte+ansehen') && str_contains(ort($o), 'id=' . $sd) && db($dir)->query('SELECT status FROM studien WHERE id = ' . $sd)->fetchColumn() === 'befund', 'ohne gezeigte Rückfrage nicht weiter: ' . ort($o));
// Maße: Zentimeter werden umgerechnet, nicht Lesbares bleibt sichtbar; eine Bestätigung ist keine Fehlermeldung
$f = $felder($seite());
$x = $f;
$x['h']['h1']['a'] = '1,9 cm';
$a = js($sende($x));
check($a['masse']['h[h1][a]'] === '19' && $a['stand'] !== $f['stand'], 'cm umgerechnet, neuer Stand');
$x['stand'] = $a['stand'];
$x['h']['h1']['b'] = '<18';
$a = js($sende($x));
check($a['masse']['h[h1][b]'] === '<18' && str_contains($a['frage'], 'nicht lesbar') && str_contains($seite(), 'value="&lt;18"'), 'nicht lesbares Maß');
// Zwei Fenster: der ältere Stand überschreibt nichts, auch nicht beim Abschicken
$o = $sende(['fenster' => 'aaaaaaaaaaaa', 'indikation' => 'alt'] + $f);
check(code($o) === 409 && str_contains(js($o)['error'], 'anderen Fenster'), 'älterer Stand abgelehnt');
foreach (['befund', 'senden-weiter', 'abschliessen-weiter'] as $akt) {
    $o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => $akt, 'gesehen' => $a['gesehen'], 'fenster' => 'aaaaaaaaaaaa', 'indikation' => 'alt'] + $f));
    check(str_contains(rawurldecode(ort($o)), 'anderen+Fenster') && !str_contains($seite(), 'value="alt"'), "älterer Stand bei „{$akt}“: " . ort($o));
}
$x = $felder($seite());
$x['h']['h1'] = ['a' => '18', 'b' => '12'] + $x['h']['h1'];
$a = js($sende($x));
check(!empty($a['ok']) && !str_contains($a['frage'], 'lesbar'), 'aktueller Stand gilt');
$f = $felder($seite());
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'abschliessen-weiter', 'gesehen' => ''] + $f));
$f = $felder($seite());
// Akte und nächste ohne T2med-Start: bleibt da
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'senden-weiter', 'gesehen' => $a['gesehen'], 'teile' => ['pdf', 'eintrag']] + $f));
check(str_contains(ort($o), 'fehler=') && str_contains(ort($o), 'id=' . $sd), 'bei Fehler bleibt man da');
$o = aufruf($dir, '/sono/bilder-stand?id=' . $sd, ALLE);
check(js($o)['zahl'] === 0 && code(aufruf($dir, '/sono/bilder-stand?id=' . $sd, 'auftrag')) === 403 && code(aufruf($dir, '/sono/bilder-stand?id=9999', ALLE)) === 404, 'Stand der Bilder');
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'abschliessen-weiter', 'gesehen' => $a['gesehen']] + $f));
check(!str_contains(ort($o), 'fehler=') && !str_contains(ort($o), 'id=' . $sd . '&') && db($dir)->query('SELECT status FROM studien WHERE id = ' . $sd)->fetchColumn() === 'uebertragen', 'abgeschlossen, weiter zur nächsten: ' . ort($o));
// Streifen bis 6 Bilder, ab 7 Spalte
$ab = (int)db($dir)->query("SELECT id FROM studien WHERE uid = 'test.sd'")->fetchColumn();
db($dir)->exec("UPDATE studien SET status = 'bilder', befund = '' WHERE id = $ab");
foreach ([6 => 'wenige', 7 => 'viele'] as $n => $klasse) {
    while ((int)db($dir)->query("SELECT COUNT(*) FROM bilder WHERE studie = $ab")->fetchColumn() < $n) db($dir)->exec("INSERT INTO bilder (studie, nr, art, datei, sop, zeit) SELECT $ab, COUNT(*) + 1, 'bild', '1.jpg', 't:' || COUNT(*), 1 FROM bilder WHERE studie = $ab");
    check(str_contains(aufruf($dir, '/sono/?id=' . $ab, ALLE), 'so-bilder ' . $klasse), "$n Bilder: $klasse");
}
// Kontrolle für den Recall: Zeile folgt dem Procedere, Abschluss meldet an die Basis, die Adresse verrät nichts
mkdir("$dir/spool");
$vorher = (string)file_get_contents("$dir/verbindungen/sono.json");
file_put_contents("$dir/verbindungen/sono.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/spool"]] + json_decode($vorher, true)));
$o = aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Rita Recall', 'geburtsdatum' => '02.03.1961', 'nummer' => '7300', 'art' => 'schilddruese', 'geraet' => '0']));
$rc = (int)db($dir)->query("SELECT MAX(id) FROM studien")->fetchColumn();
$o = aufruf($dir, '/sono/?id=' . $rc, ALLE);
check(str_contains($o, 'id="so-recall" data-stand="') && !str_contains($o, 'name="recall"'), 'Platz für die Zeile, ohne Kontrolle leer');
$f = $felder($o);
$a = js(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => $rc, 'form' => http_build_query(['procedere' => 'Kontrolle Sono Schilddrüse in 6 Monaten'] + $f)])));
check(str_contains((string)($a['recall'] ?? ''), 'Recall: Ultraschallkontrolle Schilddrüse') && str_contains($a['recall'], 'name="recall" value="1" checked') && preg_match('/^[0-9a-f]{12}$/D', $a['recall_stand']) === 1, 'Antwort mit Zeile: ' . json_encode($a));
// Blase angeklickt: Abstand getauscht, Termin mit, mit und ohne Skript
$klick = static function (string $w, array $neu = []) use ($dir, $rc, $felder, $kopf): array {
    $f = $neu + $felder(aufruf($dir, '/sono/?id=' . $rc, ALLE)); unset($f['abstand']);
    return js(aufruf($dir, '/sono/befund', ALLE, 'mitarbeiter', null, $kopf, json_encode(['id' => $rc, 'form' => http_build_query($f) . '&abstand=' . $w])));
};
$a = $klick('m12', ['procedere' => 'Kontrolle Sono Schilddrüse in 6 Monaten; Diät']);
check($a['procedere'] === 'Kontrolle Sono Schilddrüse in 12 Monaten; Diät' && str_contains($a['recall'], 'value="m12" class="vg-chip on" aria-pressed="true"') && str_contains($a['recall'], 'name="recall_auto" value="' . (new DateTime('today'))->modify('+1 year')->format('Y')), 'Abstand getauscht: ' . json_encode($a));
check($klick('keine')['procedere'] === 'Diät' && !str_contains(aufruf($dir, '/sono/?id=' . $rc, ALLE), 'value="keine"'), 'keine Kontrolle');
$f = $felder(aufruf($dir, '/sono/?id=' . $rc, ALLE)); unset($f['abstand']);
aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'befund', 'abstand' => 'm6'] + $f));
check(str_contains(aufruf($dir, '/sono/?id=' . $rc, ALLE), 'value="Diät; Kontrolle Sono Schilddrüse in 6 Monaten"'), 'ohne Skript');
$f = $felder(aufruf($dir, '/sono/?id=' . $rc, ALLE));
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'abschliessen', 'gesehen' => ''] + $f));
check(str_contains(urldecode(ort($o)), 'vorgemerkt') && !str_contains(urldecode(ort($o)), 'Schilddrüse') && count(glob("$dir/spool/recall-*.json")) === 1, 'Abschluss meldet: ' . ort($o));
check(str_contains(aufruf($dir, '/sono/?id=' . $rc, ALLE), 'Für den Recall vorgemerkt: Ultraschallkontrolle Schilddrüse'), 'steht an der Untersuchung');
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin');
check(str_contains($o, 'id="recall" data-symbol="glocke"') && str_contains($o, 'name="recall" value="1" checked') && code(aufruf($dir, '/sono/einstellungen', ALLE, 'mitarbeiter', $post(['aktion' => 'recall']))) === 403, 'Schalter: Vorgabe an, nur Admin');
$davor = db($dir)->query("SELECT name, wert FROM einstellungen WHERE name != 'recall' ORDER BY name")->fetchAll();
$o = aufruf($dir, '/sono/einstellungen', ALLE, 'admin', $post(['aktion' => 'recall']));
check(str_ends_with(ort($o), '#recall') && !str_contains(aufruf($dir, '/sono/einstellungen', ALLE, 'admin'), 'name="recall" value="1" checked') && db($dir)->query("SELECT name, wert FROM einstellungen WHERE name != 'recall' ORDER BY name")->fetchAll() === $davor, 'ausgeschaltet, sonst nichts geändert');
$o = aufruf($dir, '/sono/', ALLE, 'mitarbeiter', $post(['aktion' => 'loeschen', 'id' => (string)$rc]));
check(str_contains(urldecode(ort($o)), 'aus dem Recall') && (json_decode((string)file_get_contents(glob("$dir/spool/recall-*.json")[0]), true)['geloescht'] ?? false) === true, 'gelöscht: Kontrolle zurückgezogen');
file_put_contents("$dir/verbindungen/sono.json", $vorher);
// Von Hand mit neuer Patientennummer: gleich ans Verzeichnis gemeldet
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
mkdir("$dir/verz"); mkdir("$dir/meld");
Praxisherz\Core\Verzeichnis::$ordner = "$dir/verz";
$mitVerz = static function (array $um, callable $f) use ($dir): int { $GLOBALS['um'] = $um; $f(); $GLOBALS['um'] = []; return count(glob("$dir/meld/*.json") ?: []); };
Praxisherz\Core\Verzeichnis::speichern(0, ['nummer' => '4790', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburt' => '02.03.1960'], 'patient', 'Test');
check($mitVerz(['PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/verz", 'PRAXISHERZ_PATIENTEN_MELDUNGEN' => "$dir/meld"], fn() => aufruf($dir, '/sono/', 'auftrag', 'mitarbeiter', $post(['aktion' => 'anlegen', 'name' => 'Neuling, Nora', 'geburtsdatum' => '06.05.1982', 'nummer' => '7101', 'art' => 'abdomen', 'geraet' => '1']))) === 1, 'neuer Patient gemeldet');
echo "Sono: Seiten in Ordnung\n";
