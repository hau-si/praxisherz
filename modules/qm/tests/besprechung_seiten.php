<?php
declare(strict_types=1);
// Modul qm, Teambesprechung: Einstieg public/index.php je Route in einem eigenen PHP-Prozess mit open_basedir (Rechte, CSRF, Termine, gleichzeitiges Schreiben,
// Abschluss, Kenntnisnahme, Suche, Druck, Hinweise, Knopfleiste mit „Rückmeldungen“). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-besprechung-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'personal', 'austausch'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), "$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const NAMEN = ['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'];

function aufruf(string $dir, string $uri, string $wer, string $rechte, ?array $post = null, ?string $roh = null, array $kopf = [], string $rolle = 'mitarbeiter'): string {
    $personen = array_map(static fn(string $l): array => ['l' => $l, 'n' => NAMEN[$l], 'g' => ['MFA'], 'a' => $l === 'erika', 'r' => ['lesen']], array_keys(NAMEN));
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/qm', 'PRAXISHERZ_BENUTZER' => $wer, 'PRAXISHERZ_NAME' => rawurlencode(NAMEN[$wer]),
        'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($personen)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))] + $kopf;
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . (isset($GLOBALS["qm_ort"]) ? "\n#ORT=" . $GLOBALS["qm_ort"] : ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN' => "$dir/austausch", 'PRAXISHERZ_AUSTAUSCH_DOKUMENTE' => "$dir/austausch", 'PRAXISHERZ_QM_PERSONAL' => "$dir/personal", 'PRAXISHERZ_DATEN' => "$dir/daten",
        'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
/** Abgelehnt: 403 oder zurück mit dem Hinweis auf das fehlende Recht. */
function nein(string $o): bool { return str_contains($o, '#CODE=403') || str_contains(urldecode(ort($o)), 'fehlt Ihnen das Recht'); }
function ort(string $s): string { return preg_match('/#ORT=(.*)/', $s, $m) ? $m[1] : ''; }
$db = static fn(): PDO => new PDO("sqlite:$dir/daten/qm.db", null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$wert = static fn(string $sql): mixed => $db()->query($sql)->fetchColumn();
date_default_timezone_set('Europe/Berlin');
$heute = date('Y-m-d');
$leitung = 'lesen,vorlegen';
$seite = static fn(string $uri, string $wer = 'erika', string $rechte = 'lesen,vorlegen'): string => aufruf($dir, $uri, $wer, $rechte);
$tut = static fn(string $aktion, array $mehr = [], string $wer = 'erika', string $rechte = 'lesen,vorlegen'): string => aufruf($dir, '/qm/besprechung', $wer, $rechte, ['aktion' => $aktion, 'praxisherz-csrf' => $csrf] + $mehr);
$json = static function (array $d, string $wer = 'erika', string $rechte = 'lesen,vorlegen', ?string $marke = null) use ($dir, $csrf): array {
    $o = aufruf($dir, '/qm/besprechung/tun', $wer, $rechte, null, json_encode($d), ['HTTP_X_PRAXISHERZ_CSRF' => $marke ?? $csrf]);
    [$t, $rest] = explode("\n#CODE=", $o) + [1 => ''];
    return ['code' => (int)$rest] + (array)json_decode($t, true);
};

// ---- Zugang, Termin anlegen ---------------------------------------------------------------------------------------------------
check(str_contains($seite('/qm/besprechung', 'ben', ''), '#CODE=403') && nein($tut('bs-vorschlagen', ['text' => 'x'], 'ben', '')), 'ohne Recht im QM kein Zugang');
$o = $seite('/qm/besprechung', 'ben', 'lesen');
check(str_contains($o, '<h1>Teambesprechung</h1>') && str_contains($o, 'Thema vorschlagen') && !str_contains($o, 'neu=1') && !str_contains($o, 'style="'), 'leere Seite: vorschlagen ja, Termine nur mit Recht');
check(str_contains($seite('/qm/besprechung'), 'Ersten Termin anlegen') && str_contains($seite('/qm/besprechung?neu=1'), 'name="art"') && !str_contains($seite('/qm/besprechung?neu=1', 'ben', 'lesen,schreiben'), 'name="art"'), 'Formular nur mit „vorlegen“');
$termin = ['tag' => $heute, 'uhr' => '13:00', 'art' => 'woche', 'leitung' => 'anna', 'protokoll' => ''];
check(nein($tut('bs-termin', $termin, 'ben', 'lesen,schreiben')) && str_contains(aufruf($dir, '/qm/besprechung', 'erika', $leitung, ['aktion' => 'bs-termin'] + $termin), '#CODE=403'), 'Anlegen: Recht und CSRF geprüft');
$tut('bs-vorschlagen', ['text' => "Neue <b>Wartezone</b>\nFarbe <i>grün</i>?"], 'ben', 'lesen');
check((int)$wert('SELECT COUNT(*) FROM besprechungen') === 0 && $wert('SELECT name FROM besprechung_themen') === 'Ben Beispiel', 'nichts angelegt; Vorschlag wartet auf einen Termin');
check(str_contains(ort($tut('bs-termin', ['uhr' => 'x'] + $termin)), 'fehler='), 'Fehler wird gemeldet');
$tut('bs-termin', $termin);
$b = (int)$wert('SELECT MIN(id) FROM besprechungen');
$db()->exec("UPDATE besprechungen SET tag = '$heute', fest = 1 WHERE id = $b");   // am Feiertag soll der Test nicht rücken
$o = $seite('/qm/besprechung', 'ben', 'lesen');
check(str_contains($o, 'Teambesprechung heute') && str_contains($o, 'Neue &lt;b&gt;Wartezone&lt;/b&gt;') && str_contains($o, 'Farbe &lt;i&gt;grün&lt;/i&gt;?') && str_contains($o, 'vorgeschlagen von Ben Beispiel') && !str_contains($o, '<textarea data-bs-feld') && !str_contains($o, 'bs-abschliessen') && str_contains($o, 'data-bs-tun="weg"'), 'nur Lesen: keine Felder, eigener Vorschlag darf weg');
check(!str_contains($seite('/qm/besprechung', 'erika', 'lesen'), 'data-bs-tun="weg"'), 'fremder Vorschlag nicht');
$o = $seite('/qm/besprechung', 'anna', 'lesen');
check(str_contains($o, '<textarea data-bs-feld="ergebnis"') && str_contains($o, 'bs-abschliessen') && !str_contains($o, 'neu=1'), 'eingetragene Leitung führt diese Besprechung ohne weiteres Recht');
check(str_contains($seite('/qm/besprechung', 'ben', 'lesen,schreiben'), '<textarea data-bs-feld') && !str_contains($seite('/qm/besprechung', 'ben', 'lesen,schreiben'), 'bs-abschliessen'), 'wer schreiben darf, schreibt mit, schließt aber nicht ab');

$db()->exec("INSERT INTO fehlerbuch (id, art, bereich, tag, text, stand, team) VALUES (700001, 'fehler', 'labor', '$heute', 'Punkt aus dem Fehlerbuch', 'neu', 1)");
$o = $seite('/qm/besprechung');
check(str_contains($o, 'Punkt aus dem Fehlerbuch') && str_contains($o, '2 Themen</small>'), 'neuer Vorschlag zählt gleich mit');
$db()->exec('DELETE FROM fehlerbuch');
$seite('/qm/besprechung');

// ---- Speichern beim Tippen: Rechte, CSRF, Zusammenführen ------------------------------------------------------------------------
$t = (int)$wert('SELECT id FROM besprechung_themen');
$feld = ['b' => $b, 'art' => 'ergebnis', 'id' => $t, 'basis' => '', 'wert' => 'Grün'];
check($json($feld, 'ben', 'lesen')['code'] === 403 && $json($feld, 'ben', '')['code'] === 403 && $json($feld, 'erika', $leitung, 'falsch')['code'] === 403 && $wert('SELECT ergebnis FROM besprechung_themen') === '', 'Schreiben nur mit Recht und CSRF');
check($json($feld)['wert'] === 'Grün' && $json(['wert' => 'Blau'] + $feld, 'anna', 'lesen')['wert'] === "Grün\nBlau", 'zwei PCs gleichzeitig: beides bleibt');
$r = $json(['b' => $b, 'art' => 'aufgabe', 'id' => $t]);
$a = (int)($r['neu'] ?? 0);
check($a > 0 && str_contains($r['html'], 'data-aufgabe="' . $a . '"') && strlen($r['marke']) === 32, 'neue Aufgabe mit frischem Stand');
foreach ([['text', 'Farbe <i>bestellen</i>'], ['login', 'ben'], ['bis', $heute]] as [$f, $w]) check($json(['b' => $b, 'art' => $f, 'id' => $a, 'basis' => '', 'wert' => $w])['wert'] === $w, "Feld $f");
check($json(['b' => $b, 'art' => 'login', 'id' => $a, 'basis' => 'ben', 'wert' => 'fremd'])['code'] === 422 && $json(['b' => $b, 'art' => 'unsinn', 'id' => $a])['code'] >= 400 && $json(['b' => 999, 'art' => 'ergebnis', 'id' => $t])['code'] >= 400, 'Unsinn abgelehnt');
$tut('bs-termin', ['art' => 'einmal', 'tag' => date('Y-m-d', time() + 40 * 86400), 'leitung' => 'ben'] + $termin);
$fremd = (int)$wert('SELECT MAX(id) FROM besprechungen');
check($json(['b' => $fremd, 'art' => 'ergebnis', 'id' => $t, 'basis' => "Grün\nBlau", 'wert' => 'weg'], 'ben', 'lesen')['code'] >= 400 && $wert('SELECT ergebnis FROM besprechung_themen') === "Grün\nBlau", 'über die eigene Besprechung kommt niemand an eine andere');
$db()->exec("DELETE FROM besprechungen WHERE id = $fremd");
$stand = $seite("/qm/besprechung/stand?b=$b&vor=&marke=x");
$marke = json_decode(explode("\n#CODE", $stand)[0], true)['marke'] ?? '';
check(str_contains($seite("/qm/besprechung/stand?b=$b&vor=&marke=$marke"), '#CODE=204') && str_contains($seite("/qm/besprechung/stand?b=$b", 'ben', ''), '#CODE=403'), 'Abfrage: nur bei Änderung, nur mit Zugang');
$o = $seite("/qm/besprechung?b=$b&vorfuehren=1");
check(str_contains($o, 'bs-vor') && str_contains($o, 'data-bs-weiter') && !str_contains($o, 'class="start-tools'), 'Vorführen ohne Knopfleiste');
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => $heute, 'bis' => $heute, 'tage' => [$heute => ['ben']]]));
$o = $seite('/qm/besprechung');
$inhalt = strstr($o, '<main') ?: '';          // ohne Seitenleiste: Deren Suchwörter nennen „krank“ (Hilfe zum Kalender)
check(str_contains($inhalt, 'Ben Beispiel · abwesend') && !str_contains($inhalt, 'krank'), 'abwesend laut Personal, ohne Grund');
check(str_contains($seite("/qm/besprechung/druck?b=$b", 'ben', 'lesen'), 'Teambesprechung: Themen') && str_contains($seite("/qm/besprechung/druck?b=$b", 'ben', ''), '#CODE=403'), 'Themen zum Ausdrucken');

// ---- Abschluss, Rückgängig, Lesemappe ---------------------------------------------------------------------------------------------
check(nein($tut('bs-abschliessen', ['id' => $b], 'ben', 'lesen,schreiben')) && $wert("SELECT stand FROM besprechungen WHERE id = $b") === 'offen', 'Abschluss nur mit Recht');
$z = ort($tut('bs-abschliessen', ['id' => $b], 'anna', 'lesen'));
check(str_contains($z, "r=abschluss-$b") && str_contains($seite($z, 'anna', 'lesen'), 'data-bs-rueck="Abgeschlossen'), 'Abschluss mit Rückgängig: ' . $z);
check(str_contains(json_decode(explode("\n#CODE", $seite("/qm/besprechung/stand?b=$b&vor=&marke=$marke"))[0], true)['fertig'] ?? '', "b=$b"), 'andere PCs erfahren vom Abschluss');
check($json(['basis' => "Grün\nBlau"] + $feld)['code'] >= 400, 'Protokoll nicht mehr zu ändern');
$o = $seite("/qm/besprechung?b=$b", 'ben', 'lesen');
check(str_contains($o, 'Farbe &lt;i&gt;bestellen&lt;/i&gt;') && str_contains($o, 'Als gelesen bestätigen') && str_contains($o, '1 von 3 gelesen') && !str_contains($o, 'data-bs-feld') && !str_contains($o, 'bs-nachtrag'), 'Protokoll für alle; Nachtrag nur mit Schreibrecht');
check(str_contains($seite('/qm/', 'ben', 'lesen'), 'Protokoll der Teambesprechung vom ' . date('d.m.Y')) && preg_match('/Teambesprechung<span class="zaehler[^>]*>1</', $seite('/qm/', 'ben', 'lesen')) === 1, 'in der Lesemappe des Abwesenden, Zähler für die eigene Aufgabe');
$h = json_decode(explode("\n#CODE", $seite('/qm/hinweise', 'ben', 'lesen'))[0], true)['hinweise'];
check(array_slice(array_column($h, 'titel'), -2) === ['1 Aufgabe aus der Teambesprechung', '1 Protokoll der Teambesprechung zu lesen'], 'Hinweise auf der Startseite: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check(!str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), 'Wartezone'), 'Hinweise ohne Inhalt der Themen');
$tut('bs-gelesen', ['id' => $b], 'ben', 'lesen');
check(str_contains($seite("/qm/besprechung?b=$b", 'ben', 'lesen'), '2 von 3 gelesen') && !str_contains($seite('/qm/', 'ben', 'lesen'), 'Protokoll der Teambesprechung vom'), 'gelesen');
check(str_contains($seite("/qm/besprechung?b=$b", 'anna', 'lesen'), 'Wieder öffnen</button>') && !str_contains($seite("/qm/besprechung?b=$b", 'ben', 'lesen,schreiben'), 'bs-oeffnen'), 'zehn Minuten lang wieder zu öffnen, nur für die Leitung');
$tut('bs-oeffnen', ['id' => $b], 'ben', 'lesen,schreiben');
check($wert("SELECT stand FROM besprechungen WHERE id = $b") === 'abgeschlossen', 'Rückgängig nur für die Leitung');
$tut('bs-oeffnen', ['id' => $b], 'anna', 'lesen');
check($wert("SELECT stand FROM besprechungen WHERE id = $b") === 'offen', 'Rückgängig');
$tut('bs-abschliessen', ['id' => $b]);
check(nein($tut('bs-nachtrag', ['id' => $b, 'text' => 'x'], 'ben', 'lesen')), 'Nachtrag nur mit Schreibrecht');
$tut('bs-nachtrag', ['id' => $b, 'text' => 'Die Farbe heißt <u>Salbei</u>.']);
check(!str_contains($seite("/qm/besprechung?b=$b"), 'bs-oeffnen'), 'mit einem Nachtrag nicht mehr zu öffnen');
$o = $seite("/qm/besprechung/druck?b=$b", 'ben', 'lesen');
check(str_contains($o, 'Protokoll der Teambesprechung') && str_contains($o, 'Salbei&lt;/u&gt;') && str_contains($o, 'Nachtrag</b> <small class="muted">Dr. med. Erika Beispiel, ' . date('d.m.Y')) && !str_contains($o, 'style="'), 'Druck mit Nachtrag');

// ---- Aufgabe erledigen, Suche, frühere Adressen -------------------------------------------------------------------------------------
check(nein($tut('bs-erledigt', ['id' => $a], 'erika', 'lesen')), 'fremde Aufgabe nur mit Schreibrecht');
check(str_contains(ort($tut('bs-erledigt', ['id' => $a], 'ben', 'lesen')), "r=erledigt-$a") && $wert("SELECT erledigt_name FROM besprechung_aufgaben WHERE id = $a") === 'Ben Beispiel', 'eigene Aufgabe erledigt');
$tut('bs-offen', ['id' => $a], 'ben', 'lesen');
check((int)$wert("SELECT erledigt FROM besprechung_aufgaben WHERE id = $a") === 0, 'und wieder offen');
check(str_contains($seite('/qm/besprechung?protokolle=1&q=salbei', 'ben', 'lesen'), "besprechung?b=$b") && str_contains($seite('/qm/besprechung?protokolle=1&q=%3Cx%3E'), 'Kein Protokoll'), 'Suche auch in Nachträgen');
check(str_ends_with(ort($seite('/qm/neu?geruest=teambesprechung', 'erika', 'lesen,schreiben')), '/qm/besprechung') && !str_contains($seite('/qm/neu', 'erika', 'lesen,schreiben'), 'value="teambesprechung"'), 'Gerüst entfällt, alte Adresse führt zur Teambesprechung');
foreach (['?b[]=1', '?b=999', '?b=x', '?neu[]=1', '?r[]=x', '?r=abschluss-1;', '?serie=999', '?protokolle=1&q[]=x', "?b=$b&vorfuehren=1", "?b=$b&aendern=1"] as $u) check(str_contains($seite('/qm/besprechung' . $u), '#CODE=200'), "Seite hält stand: $u");

// ---- Knopfleiste: „Rückmeldungen“ = Patientenbefragung und Fehler und Beschwerden -------------------------------------------------------
$leiste = static function (string $o): array { preg_match('/<nav class="start-tools[^>]*>(.*?)<\/nav>/s', $o, $m); preg_match_all('/<a [^>]*href="([^"]*)"[^>]*>(?:<svg.*?<\/svg>)?([^<]*)/s', $m[1] ?? '', $n); return array_combine($n[2], $n[1]); };
check($leiste($seite('/qm/fehler', 'ben', 'lesen')) === ['Start' => '/qm/', 'Handbuch' => '/qm/handbuch', 'Teambesprechung' => '/qm/besprechung', 'Rückmeldungen' => '/qm/fehler', 'Kühlschrank' => '/qm/kuehlschrank'], 'ohne „befragung“: gleich das Fehlerbuch: ' . json_encode($leiste($seite('/qm/fehler', 'ben', 'lesen'))));
check(!str_contains($seite('/qm/fehler', 'ben', 'lesen'), 'unter-reiter') && str_contains($seite('/qm/befragung', 'ben', 'lesen'), '#CODE=403'), 'wer nur eines darf, sieht nur das');
$alles = 'lesen,befragung,kuehlschrank,fehlerbuch';
foreach (['/qm/befragung', '/qm/fehler'] as $u) {
    $o = $seite($u, 'erika', $alles);
    preg_match('/<nav class="unter-reiter[^>]*>(.*?)<\/nav>/s', $o, $m);
    check(count($leiste($o)) === 5 && str_contains($m[1] ?? '', 'Patientenbefragung') && str_contains($m[1], 'Fehler und Beschwerden') && substr_count($m[1], 'aria-current') === 1, "$u: zwei Reiter, fünf Knöpfe");
}
echo "qm besprechung seiten: alle Tests grün\n";
