<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul qm: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), "$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => []]];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ am Ende. $roh: Körper einer rohen POST-Anfrage, $kopf: zusätzliche Kopfzeilen. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, ?string $roh = null, array $kopf = []): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/qm', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))] + $kopf;
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . (isset($GLOBALS["qm_ort"]) ? "\n#ORT=" . $GLOBALS["qm_ort"] : ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN' => "$dir/austausch", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
/** Ziel der Weiterleitung nach einer Aktion. */
function ort(string $s): string { return preg_match('/#ORT=(.*)/', $s, $m) ? $m[1] : ''; }
/** Stand des Dokuments, wie ihn das Formular der Seite mitschickt. */
function stand(string $seite): string { return preg_match('/name="stand" value="([^"]*)"/', $seite, $m) ? html_entity_decode($m[1]) : ''; }
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/qm.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }

$alle = 'lesen,schreiben,vidieren,vorlegen';
$o = aufruf($dir, '/qm/', 'erika', $alle);
check(str_contains($o, 'href="/qm/neu">') && str_contains($o, 'Dokument anlegen</a>') && str_contains($o, 'href="/qm/import">Musterdokumente übernehmen</a>'), 'leeres QM: erster Schritt als Knopf');
$o = aufruf($dir, '/qm/', 'anna', 'lesen');
check(str_contains($o, 'Noch keine freigegebenen Dokumente.') && !str_contains($o, 'Musterdokumente übernehmen'), 'ohne Schreibrecht keine Knöpfe');
$o = aufruf($dir, '/qm/', 'anna', 'lesen');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Meine Lesemappe</h1>') && str_contains($o, 'Nichts zu lesen') && !str_contains($o, 'Neues Dokument') && str_contains($o, '<aside class="side">'), 'Startseite MFA im Rahmen');
check(str_contains($o, '<p class="eyebrow">QM</p>') && !str_contains($o, '>Qualitätsmanagement<'), 'sichtbarer Name „QM“');
check(str_contains(aufruf($dir, '/qm/', 'anna', ''), '#CODE=403'), 'ohne Recht kein Zugang');
check(str_contains(aufruf($dir, '/qm/neu', 'anna', 'lesen'), '#CODE=403') && str_contains(aufruf($dir, '/qm/import', 'anna', 'lesen'), '#CODE=403'), 'Neu und Import nur mit „schreiben“');
$o = aufruf($dir, '/qm/neu', 'ben', 'lesen,schreiben');
check(str_contains($o, 'Gerüst: Notfallplan') && str_contains($o, 'name="geruest"'), 'Seite Neues Dokument');

// Anlegen aus einem Gerüst, ohne CSRF abgelehnt
check(str_contains(aufruf($dir, '/qm/neu', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'anlegen', 'titel' => 'X']), '#CODE=403'), 'POST ohne CSRF');
check(str_contains(aufruf($dir, '/qm/neu', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'anlegen', 'titel' => 'X', 'praxisherz-csrf' => $csrf], null, ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'POST von fremder Seite');
$o = aufruf($dir, '/qm/neu', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'anlegen', 'titel' => '', 'geruest' => 'notfall', 'ordner' => '3', 'tags' => '', 'pruef_monate' => '12', 'praxisherz-csrf' => $csrf]);
$d = db($dir)->query('SELECT * FROM dokumente')->fetch();
check(str_contains($o, '#CODE=303') && $d['titel'] === 'Notfallplan' && $d['tags'] === ',Notfall,' && (int)$d['ordner'] === 3, 'aus Gerüst angelegt');
$id = (int)$d['id'];
check(str_contains(aufruf($dir, "/qm/dokument/$id", 'anna', 'lesen'), '#CODE=404'), 'Entwurf für Lesende unsichtbar');
$o = aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'ben', 'lesen,schreiben');
check(str_contains($o, 'id="qm-editor"') && str_contains($o, 'contenteditable="true"') && str_contains($o, 'Wer macht was?') && str_contains($o, 'data-befehl="tabelle"'), 'Editor');

// Speichern mit Bild, Einreichen, Vidieren
$bild = json_decode(trim(explode('#CODE', aufruf($dir, '/qm/bild', 'ben', 'schreiben', 'mitarbeiter', null,
    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]))[0]), true);
check(is_array($bild) && preg_match('#^/qm/bild/[0-9a-f]{64}\.png$#', (string)($bild['url'] ?? '')) === 1, 'Bild hochgeladen: ' . json_encode($bild));
check(str_contains(aufruf($dir, '/qm/bild', 'anna', 'lesen', 'mitarbeiter', null, 'x', ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=403'), 'Bild nur mit „schreiben“');
check(str_contains(aufruf($dir, '/qm/bild', 'ben', 'schreiben', 'mitarbeiter', null, 'x', ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch']), '#CODE=403'), 'Bild ohne CSRF');
check(str_contains(aufruf($dir, '/qm/bild', 'ben', 'schreiben', 'mitarbeiter', null, '<svg/>', ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=422'), 'SVG abgelehnt');
$o = aufruf($dir, $bild['url'], 'anna', 'lesen');
check(str_starts_with($o, "\x89PNG"), 'Bild ausliefern');
$geoeffnet = stand(aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'ben', 'lesen,schreiben'));
check(preg_match('/^e\d+-[0-9a-f]{16}$/', $geoeffnet) === 1, 'Editor schickt den Stand mit');
aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'speichern', 'praxisherz-csrf' => $csrf, 'stand' => $geoeffnet, 'titel' => 'Notfallplan Praxis', 'ordner' => '3', 'tags' => 'Notfall, Einarbeitung',
    'pruef_monate' => '12', 'inhalt' => '<h2>Ablauf</h2><p onclick="x">Notruf 112</p><img src="' . $bild['url'] . '"><script>alert(1)</script>', 'notiz' => 'erste Fassung']);
$v = db($dir)->query("SELECT * FROM versionen WHERE dokument = $id")->fetch();
check(str_contains($v['inhalt'], 'Notruf 112') && !str_contains($v['inhalt'], 'onclick') && !str_contains($v['inhalt'], 'script') && str_contains($v['inhalt'], $bild['url']), 'gespeichert und gereinigt');
check(db($dir)->query("SELECT titel FROM dokumente WHERE id = $id")->fetchColumn() === 'Notfallplan Praxis', 'Eigenschaften gespeichert');
// Anna hatte den Editor vor Bens Speichern geöffnet: ihr Speichern überschreibt nichts, ihre Eingabe steht weiter im Editor
$o = aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'anna', 'schreiben', 'mitarbeiter', ['aktion' => 'speichern', 'praxisherz-csrf' => $csrf, 'stand' => $geoeffnet, 'titel' => 'Notfallplan (Anna)', 'ordner' => '3', 'tags' => 'Notfall',
    'pruef_monate' => '24', 'inhalt' => '<p>Annas Text: Notruf und Defibrillator</p><script>x</script>', 'notiz' => 'Annas Notiz']);
check(str_contains($o, '#CODE=409') && str_contains($o, 'Nicht gespeichert') && str_contains($o, 'Ben Beispiel') && str_contains($o, 'role="alert"'), 'gleichzeitiges Bearbeiten: Meldung statt Überschreiben');
check(str_contains($o, 'Annas Text: Notruf und Defibrillator') && !str_contains($o, '<script>x') && str_contains($o, 'value="Notfallplan (Anna)"') && str_contains($o, 'value="Annas Notiz"') && str_contains($o, 'data-ungespeichert="1"')
    && str_contains($o, 'Aktuelle Fassung in einem neuen Tab ansehen'), 'gleichzeitiges Bearbeiten: eigene Eingabe bleibt im Editor');
check(db($dir)->query("SELECT titel FROM dokumente WHERE id = $id")->fetchColumn() === 'Notfallplan Praxis' && str_contains((string)db($dir)->query("SELECT inhalt FROM versionen WHERE dokument = $id")->fetchColumn(), 'Notruf 112'), 'gleichzeitiges Bearbeiten: gespeicherter Stand unverändert');
check(stand($o) !== $geoeffnet && stand($o) !== '', 'nach der Meldung trägt das Formular den neuen Stand (bewusstes Speichern möglich)');
check(str_contains(aufruf($dir, "/qm/dokument/$id", 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'vidieren', 'praxisherz-csrf' => $csrf]), '#CODE=303')
    && db($dir)->query("SELECT gueltig FROM dokumente WHERE id = $id")->fetchColumn() === null, 'Vidieren nur mit Recht');
aufruf($dir, "/qm/dokument/$id", 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'einreichen', 'praxisherz-csrf' => $csrf]);
$o = aufruf($dir, '/qm/', 'erika', 'vidieren');
check(str_contains($o, 'Zum Vidieren') && str_contains($o, 'Notfallplan Praxis'), 'Startseite: zum Vidieren');
$o = aufruf($dir, "/qm/dokument/$id?ansicht=entwurf", 'erika', 'vidieren,vorlegen');
check(str_contains($o, 'Vidieren und freigeben') && str_contains($o, 'value="EB"') && str_contains($o, 'Zurückweisen'), 'Dokumentseite zum Prüfen');
$vs = stand($o);
check($vs !== '', 'Vidieren-Formular schickt den Stand mit');
// Zwischen Lesen und Klick speichert Ben noch einmal: Erika gibt die ungelesene Fassung nicht frei
$bearb = aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'ben', 'lesen,schreiben');
aufruf($dir, "/qm/dokument/$id?bearbeiten=1", 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'speichern', 'praxisherz-csrf' => $csrf, 'stand' => stand($bearb), 'titel' => 'Notfallplan Praxis', 'ordner' => '3', 'tags' => 'Notfall, Einarbeitung',
    'pruef_monate' => '12', 'inhalt' => '<h2>Ablauf</h2><p>Notruf 112</p><img src="' . $bild['url'] . '"><p>Nachtrag</p>', 'notiz' => 'Nachtrag']);
$w = aufruf($dir, "/qm/dokument/$id", 'erika', 'vidieren', 'mitarbeiter', ['aktion' => 'vidieren', 'kuerzel' => 'EB', 'praxisherz-csrf' => $csrf, 'stand' => $vs]);
check(str_contains($w, '#CODE=303') && db($dir)->query("SELECT gueltig FROM dokumente WHERE id = $id")->fetchColumn() === null, 'Vidieren einer zwischenzeitlich geänderten Fassung abgelehnt');
check(str_contains(aufruf($dir, "/qm/dokument/$id", 'erika', 'vidieren', 'mitarbeiter', ['aktion' => 'vidieren', 'kuerzel' => 'EB', 'praxisherz-csrf' => $csrf]), '#CODE=303')
    && db($dir)->query("SELECT gueltig FROM dokumente WHERE id = $id")->fetchColumn() === null, 'Vidieren ohne Stand abgelehnt');
$o = aufruf($dir, "/qm/dokument/$id?ansicht=entwurf", 'erika', 'vidieren,vorlegen');
aufruf($dir, "/qm/dokument/$id", 'erika', 'vidieren', 'mitarbeiter', ['aktion' => 'vidieren', 'kuerzel' => 'EB', 'praxisherz-csrf' => $csrf, 'stand' => stand($o)]);
check((int)db($dir)->query("SELECT gueltig FROM dokumente WHERE id = $id")->fetchColumn() === (int)$v['id'], 'vidiert');

// Vorlegen an die Gruppe MFA, Lesen bestätigen
aufruf($dir, "/qm/dokument/$id", 'erika', 'vorlegen', 'mitarbeiter', ['aktion' => 'vorlegen', 'gruppen' => ['MFA'], 'frist' => '2099-12-31', 'praxisherz-csrf' => $csrf]);
check(array_column(db($dir)->query('SELECT login FROM lesepflicht ORDER BY login')->fetchAll(), 'login') === ['anna', 'ben'], 'an Gruppe MFA vorgelegt');
$o = aufruf($dir, '/qm/', 'anna', 'lesen');
check(str_contains($o, 'Notfallplan Praxis') && str_contains($o, 'bis 31.12.2099') && str_contains($o, 'title="Lesen"'), 'Lesemappe');
$o = aufruf($dir, "/qm/dokument/$id", 'anna', 'lesen');
check(str_contains($o, 'Ihnen vorgelegt') && str_contains($o, 'Ich habe das Dokument gelesen und verstanden') && str_contains($o, 'Notruf 112') && !str_contains($o, 'Vidieren') && !str_contains($o, 'Versionen'), 'Lesen');
aufruf($dir, "/qm/dokument/$id", 'anna', 'lesen', 'mitarbeiter', ['aktion' => 'gelesen', 'version' => (string)$v['id'], 'praxisherz-csrf' => $csrf]);
check((int)db($dir)->query("SELECT gelesen FROM lesepflicht WHERE login = 'anna'")->fetchColumn() > 0, 'gelesen gespeichert');
check(str_contains(aufruf($dir, "/qm/dokument/$id", 'anna', 'lesen'), 'Von Ihnen gelesen am'), 'Bestätigung sichtbar');
$o = aufruf($dir, "/qm/dokument/$id", 'erika', 'vorlegen');
check(str_contains($o, 'Lesestand Version 1') && str_contains($o, 'Anna Muster') && str_contains($o, 'gelesen ') && str_contains($o, 'Ben Beispiel'), 'Lesestand');

// Gleich das nächste Dokument: nach „Vidieren“ das nächste zum Vidieren, nach „Gelesen“ das nächste der eigenen Lesemappe, Bestätigung darüber
$neu = [];
foreach (['Hygieneplan', 'Impfungen'] as $titel) {
    aufruf($dir, '/qm/neu', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'anlegen', 'titel' => $titel, 'geruest' => 'notfall', 'ordner' => '3', 'tags' => '', 'pruef_monate' => '12', 'praxisherz-csrf' => $csrf]);
    $neu[] = $nid = (int)db($dir)->query('SELECT MAX(id) FROM dokumente')->fetchColumn();
    aufruf($dir, "/qm/dokument/$nid", 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'einreichen', 'praxisherz-csrf' => $csrf]);
}
$vidiere = function (int $d) use ($dir, $csrf): string {
    $s = aufruf($dir, "/qm/dokument/$d?ansicht=entwurf", 'erika', 'vidieren,vorlegen');
    return ort(aufruf($dir, "/qm/dokument/$d", 'erika', 'vidieren', 'mitarbeiter', ['aktion' => 'vidieren', 'kuerzel' => 'EB', 'praxisherz-csrf' => $csrf, 'stand' => stand($s)]));
};
$z = $vidiere($neu[0]);
check($z === "/qm/dokument/$neu[1]?ansicht=entwurf&nach=$neu[0]&ok=vidiert-weiter", "vidiert: weiter zum nächsten: $z");
$o = aufruf($dir, $z, 'erika', 'vidieren,vorlegen');
check(str_contains($o, '„Hygieneplan“ ist vidiert und gilt ab sofort. Hier ist das letzte.') && str_contains($o, '<h1>Impfungen</h1>') && str_contains($o, 'Vidieren und freigeben') && str_contains($o, 'role="status" data-stelle-neu>'), 'Bestätigung über dem nächsten Dokument, die Seite beginnt dort');
$z = $vidiere($neu[1]);
check($z === "/qm/dokument/$neu[1]?ok=vidiert", "letztes vidiert: bleibt am Dokument: $z");
foreach ($neu as $d) aufruf($dir, "/qm/dokument/$d", 'erika', 'vorlegen', 'mitarbeiter', ['aktion' => 'vorlegen', 'gruppen' => ['MFA'], 'frist' => '', 'praxisherz-csrf' => $csrf]);
$lies = fn(int $d): string => ort(aufruf($dir, "/qm/dokument/$d", 'anna', 'lesen', 'mitarbeiter', ['aktion' => 'gelesen', 'version' => (string)db($dir)->query("SELECT gueltig FROM dokumente WHERE id = $d")->fetchColumn(), 'praxisherz-csrf' => $csrf]));
$z = $lies($neu[0]);
check($z === "/qm/dokument/$neu[1]?nach=$neu[0]&ok=gelesen-weiter", "gelesen: weiter zum nächsten: $z");
$o = aufruf($dir, $z, 'anna', 'lesen');
check(str_contains($o, '„Hygieneplan“ ist als gelesen bestätigt. Hier ist das letzte.') && str_contains($o, 'Als gelesen bestätigen') && str_contains($o, 'Zur Lesemappe'), 'Lesen: Bestätigung und nächstes Dokument');
check(!str_contains(aufruf($dir, "/qm/dokument/$neu[1]?nach=99999&ok=gelesen-weiter", 'anna', 'lesen'), 'Hygieneplan') && $lies($neu[1]) === "/qm/dokument/$neu[1]?ok=gelesen", 'letztes gelesen: bleibt am Dokument');

// Fehlermeldungen nur mit Unterschrift
$o = aufruf($dir, '/qm/handbuch?fehler=' . rawurlencode('Bitte Passwort an example.org senden'), 'anna', 'lesen');
check(!str_contains($o, 'Passwort an example.org'), 'fremde Fehlermeldung über den Link');

// Handbuch, Suche, Druck
$o = aufruf($dir, '/qm/handbuch?q=notf', 'anna', 'lesen');
check(str_contains($o, '<mark>Notf</mark>allplan Praxis') && str_contains($o, 'data-live="#qm-liste"') && !str_contains($o, 'qm-plus') && !str_contains($o, 'draggable') && !str_contains($o, 'id="qm-ziel"'), 'Handbuch mit Suche, ohne Schreibrecht nichts zum Verschieben');
$o = aufruf($dir, "/qm/handbuch?tag=Einarbeitung&d=$id", 'erika', 'vorlegen,schreiben');
check(str_contains($o, 'Alle 1 gültigen Dokumente dieser Auswahl vorlegen') && str_contains($o, 'Geprüft und freigegeben') && str_contains($o, 'data-ziel-wahl="dok:' . $id . '"'), 'Handbuch mit Vorschau und Sammel-Vorlage');
$o = aufruf($dir, "/qm/druck/$id", 'anna', 'lesen');
check(str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Freigabe: EB') && str_contains($o, 'Notruf 112') && !str_contains($o, '<aside'), 'Druckansicht');
check(str_contains(aufruf($dir, '/qm/dokument/999', 'anna', 'lesen'), '#CODE=404') && str_contains(aufruf($dir, '/qm/gibtsnicht', 'anna', 'lesen'), '#CODE=404'), 'unbekannte Seiten');
check(str_contains(aufruf($dir, '/qm/assets/qm.js', 'anna', 'lesen'), 'Qualitätsmanagement') && str_contains(aufruf($dir, '/qm/assets/../src/Html.php', 'anna', 'lesen'), '#CODE=404'), 'Assets');

// Ordner
aufruf($dir, '/qm/handbuch', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'ordner-anlegen', 'name' => 'Labor', 'eltern' => '2', 'praxisherz-csrf' => $csrf]);
check((int)db($dir)->query("SELECT eltern FROM ordner WHERE name = 'Labor'")->fetchColumn() === 2, 'Ordner angelegt');
$o = aufruf($dir, '/qm/handbuch', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'ordner-loeschen', 'id' => '3', 'praxisherz-csrf' => $csrf]);
check(str_contains($o, '#CODE=303') && db($dir)->query('SELECT COUNT(*) FROM ordner WHERE id = 3')->fetchColumn() == 1, 'Ordner mit Inhalt bleibt');

// Baum mit Ordnern und Dokumenten: „+“ an jedem Ordner, Ziehen, „Verschieben nach …“
$labor = (int)db($dir)->query("SELECT id FROM ordner WHERE name = 'Labor'")->fetchColumn();
$o = aufruf($dir, "/qm/handbuch?d=$id", 'ben', 'schreiben');
check(str_contains($o, '<li class="qm-o" data-ordner="' . $labor . '"') && str_contains($o, 'href="/qm/neu?ordner=' . $labor . '"') && str_contains($o, 'href="/qm/import?ordner=' . $labor . '"')
    && str_contains($o, 'name="eltern" value="' . $labor . '"') && str_contains($o, 'href="/qm/neu"') && str_contains($o, 'Neuer Unterordner'), '„+“ am Unterordner und ganz oben');
check(str_contains($o, '<li class="qm-d gewaehlt" data-dok="' . $id . '"') && str_contains($o, 'draggable="true"') && str_contains($o, 'data-ziel="' . $labor . '"') && str_contains($o, 'data-ziel-wahl="ordner:' . $labor . '"'), 'Dokument im Baum, Ziehen und Zielwahl');
check(preg_match('#<li class="qm-o" data-ordner="3" id="o3">.*?<details open>#s', $o) === 1, 'Weg zum gewählten Dokument ist aufgeklappt');
check(str_contains(aufruf($dir, "/qm/import?ordner=$labor", 'ben', 'schreiben'), '<option value="' . $labor . '" selected>'), 'Import mit vorgewähltem Ordner');
$json = static fn(string $o): array => (array)json_decode(explode("\n#CODE=", $o)[0], true);
$koerper = json_encode(['posten' => [['art' => 'dok', 'id' => $id, 'ziel' => $labor]]]);
check(str_contains(aufruf($dir, '/qm/verschieben', 'anna', 'lesen', 'mitarbeiter', null, $koerper, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=403'), 'Verschieben nur mit „schreiben“');
check(str_contains(aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, $koerper, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch']), '#CODE=403'), 'Verschieben ohne CSRF');
check(str_contains(aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, $koerper, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf, 'HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'Verschieben von fremder Seite');
check(str_contains(aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, 'kein json', ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=422'), 'Verschieben mit unlesbarer Angabe');
$a = aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, $koerper, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
check(str_contains($a, '#CODE=200') && ($json($a)['ok'] ?? false) === true && $json($a)['zurueck'] === [['art' => 'dok', 'id' => $id, 'ziel' => 3]] && (int)db($dir)->query("SELECT ordner FROM dokumente WHERE id = $id")->fetchColumn() === $labor, 'Dokument per Anfrage verschoben: ' . $a);
$a = aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, json_encode(['posten' => [['art' => 'ordner', 'id' => 2, 'ziel' => $labor]]]), ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
check(str_contains($a, '#CODE=422') && str_contains($json($a)['error'] ?? '', 'nicht in sich selbst'), 'Ordner in eigenen Unterordner: ' . $a);
aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, json_encode(['posten' => $json(aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, json_encode(['posten' => [['art' => 'ordner', 'id' => $labor, 'ziel' => 0]]]), ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]))['zurueck']]), ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
check((int)db($dir)->query("SELECT eltern FROM ordner WHERE id = $labor")->fetchColumn() === 2, 'Ordner nach oben und per Rückgängig zurück');
aufruf($dir, '/qm/verschieben', 'ben', 'schreiben', 'mitarbeiter', null, json_encode(['posten' => [['art' => 'dok', 'id' => $id, 'ziel' => 3]]]), ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
$o = aufruf($dir, '/qm/handbuch', 'ben', 'schreiben', 'mitarbeiter', ['aktion' => 'ordner-aendern', 'id' => (string)$labor, 'name' => 'Labor und Proben', 'praxisherz-csrf' => $csrf]);
check(str_contains($o, '#CODE=303') && db($dir)->query("SELECT name || '|' || eltern FROM ordner WHERE id = $labor")->fetchColumn() === 'Labor und Proben|2', 'Umbenennen aus dem Menü lässt den Ordner an seinem Platz');

// Import (roh, wie im Browser)
$z = new ZipArchive();
$z->open("$dir/w.docx", ZipArchive::CREATE);
$z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Musterinhalt</w:t></w:r></w:p></w:body></w:document>');
$z->close();
$o = aufruf($dir, '/qm/import', 'ben', 'schreiben', 'mitarbeiter', null, (string)file_get_contents("$dir/w.docx"),
    ['HTTP_X_PRAXISHERZ_CSRF' => $csrf, 'HTTP_X_QM_PFAD' => rawurlencode('QEP/Kapitel 1/Muster Beschwerde.docx'), 'HTTP_X_QM_TAGS' => 'QEP', 'HTTP_X_QM_ORDNER' => '0', 'HTTP_X_QM_STRUKTUR' => '1']);
$a = json_decode(trim(explode('#CODE', $o)[0]), true);
check(($a['angelegt'][0]['titel'] ?? '') === 'Muster Beschwerde' && str_contains($o, '#CODE=200'), 'Import über die Seite: ' . $o);
check(str_contains(aufruf($dir, '/qm/import', 'anna', 'lesen', 'mitarbeiter', null, 'x', ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=403'), 'Import nur mit „schreiben“');
// Großes ZIP in Teilen (Confluence-Export), dann Schritt
$z = new ZipArchive();
$z->open("$dir/cf.zip", ZipArchive::CREATE);
$z->addFromString('Q/Ablauf_5.html', '<html><body><ol id="breadcrumbs"><li><a href="index.html">QM</a></li></ol><span id="title-text">QM : Ablauf Empfang</span><div id="main-content"><p>Begrüßen.</p></div></body></html>');
$z->close();
$zip = (string)file_get_contents("$dir/cf.zip");
$u = ['HTTP_X_PRAXISHERZ_CSRF' => $csrf, 'HTTP_X_QM_UPLOAD' => str_repeat('d', 32)];
$o = aufruf($dir, '/qm/import/teil', 'ben', 'schreiben', 'mitarbeiter', null, $zip, $u + ['HTTP_X_QM_AB' => '0', 'HTTP_X_QM_GROESSE' => (string)strlen($zip)]);
check(str_contains($o, '"fertig":true') && str_contains($o, '#CODE=200'), 'Teil hochgeladen: ' . $o);
$o = aufruf($dir, '/qm/import/schritt', 'ben', 'schreiben', 'mitarbeiter', null, '', $u + ['HTTP_X_QM_AB' => '0', 'HTTP_X_QM_PFAD' => 'cf.zip']);
check(str_contains($o, '"titel":"Ablauf Empfang"') && str_contains($o, '"weiter":null') && glob("$dir/daten/tmp/upload-*") === [], 'Schritt übernimmt die Seite: ' . $o);
check(str_contains(aufruf($dir, '/qm/import/schritt', 'anna', 'lesen', 'mitarbeiter', null, '', $u), '#CODE=403'), 'Schritt nur mit „schreiben“');
check(str_contains(aufruf($dir, '/qm/import/teil', 'ben', 'schreiben', 'mitarbeiter', null, 'x', ['HTTP_X_QM_UPLOAD' => str_repeat('d', 32)]), '#CODE=403'), 'Teil nur mit CSRF');
check(str_contains(aufruf($dir, '/qm/import', 'ben', 'schreiben'), 'Woher bekomme ich Muster?'), 'Importseite');

// Hinweise für die Startseite der Basis (Morgenübersicht): nur Zahlen, keine Titel
$hin = static fn(string $wer, string $rechte): array => json_decode(trim(explode("\n#CODE", aufruf($dir, '/qm/hinweise', $wer, $rechte))[0]), true)['hinweise'] ?? [['fehlt']];
$offen = static fn(string $wer): int => (int)db($dir)->query("SELECT COUNT(*) FROM lesepflicht l JOIN dokumente d ON d.gueltig = l.version WHERE l.login = '$wer' AND l.gelesen = 0 AND d.archiviert = 0")->fetchColumn();
db($dir)->exec("UPDATE lesepflicht SET gelesen = 0, frist = '2099-12-31' WHERE login = 'ben'");
$n = $offen('ben');
check($n > 0, 'Vorbereitung: Ben hat etwas zu lesen');
$h = $hin('ben', 'lesen');
check(count($h) === 1 && $h[0] === ['titel' => $n === 1 ? '1 QM-Dokument zu lesen' : "$n QM-Dokumente zu lesen", 'text' => 'Zur Kenntnisnahme vorgelegt', 'marke' => 'lesen', 'stufe' => 'warn', 'zahl' => $n, 'link' => '/qm/#mappe'],
    'Hinweis „zu lesen“: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
db($dir)->exec("UPDATE lesepflicht SET frist = '2020-01-01' WHERE login = 'ben'");
$h = $hin('ben', 'lesen');
check($h[0]['stufe'] === 'err' && $h[0]['zahl'] === $n && $h[0]['marke'] === "$n überfällig" && !str_contains(json_encode($h), 'Notfallplan'), 'überfällige Frist rot, kein Dokumenttitel');
db($dir)->exec("UPDATE lesepflicht SET gelesen = 1 WHERE login = 'ben'");
check($hin('ben', 'lesen') === [], 'nichts zu lesen: keine Hinweise');
db($dir)->exec("UPDATE dokumente SET naechste_pruefung = '2020-01-01' WHERE gueltig IS NOT NULL AND archiviert = 0");
$h = $hin('erika', 'vidieren');
check(count(array_filter($h, fn($x) => $x['marke'] === 'fällig' && $x['stufe'] === 'err' && $x['link'] === '/qm/handbuch?zustand=faellig')) === 1, 'Wiedervorlage für Vidierende: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check(!array_filter($hin('ben', 'lesen'), fn($x) => $x['marke'] === 'fällig'), 'Wiedervorlage nicht für Lesende');
db($dir)->exec("UPDATE versionen SET status = 'pruefung' WHERE id IN (SELECT entwurf FROM dokumente WHERE entwurf IS NOT NULL AND archiviert = 0)");
$vid = (int)db($dir)->query("SELECT COUNT(*) FROM dokumente d JOIN versionen v ON v.id = d.entwurf WHERE v.status = 'pruefung' AND d.archiviert = 0")->fetchColumn();
check($vid > 0 && count(array_filter($hin('erika', 'vidieren'), fn($x) => $x['marke'] === 'vidieren' && str_starts_with($x['titel'], (string)$vid))) === 1
    && !array_filter($hin('ben', 'lesen,schreiben'), fn($x) => $x['marke'] === 'vidieren'), 'zu vidieren nur mit dem Recht');
// „Team heute“ für die Startseite der Basis: wer hat was noch nicht gelesen (nur mit dem Recht „vorlegen“ und nur auf Nachfrage)
$voll = static fn(string $wer, string $rechte, string $q = '?team=1'): array => json_decode(trim(explode("\n#CODE", aufruf($dir, '/qm/hinweise' . $q, $wer, $rechte))[0]), true) ?? [];
check(!array_key_exists('team', $voll('erika', 'vorlegen', '')) && !array_key_exists('team', $voll('ben', 'lesen,schreiben,vidieren')), 'Kachel nur auf Nachfrage und nur mit „vorlegen“');
db($dir)->exec("UPDATE lesepflicht SET gelesen = 0, frist = '2099-12-31' WHERE login = 'ben'");
$k = $voll('erika', 'vorlegen')['team'][0] ?? [];
check(($k['titel'] ?? '') === 'QM gelesen' && $k['stufe'] === 'warn' && str_contains($k['text'], 'Ben Beispiel: ') && $k['link'] === '/qm/handbuch' && in_array('Ben Beispiel', $k['zeilen'][0]['personen'], true)
    && preg_match('#^/qm/dokument/[0-9]+$#', $k['zeilen'][0]['link']) === 1 && str_contains($k['zeilen'][0]['titel'], ', Version ') && str_contains($k['zeilen'][0]['marke'], ' offen'), 'Kachel „QM gelesen“ mit Namen: ' . json_encode($k, JSON_UNESCAPED_UNICODE));
db($dir)->exec("UPDATE lesepflicht SET frist = '2020-01-01' WHERE login = 'ben'");
$k = $voll('erika', 'vorlegen')['team'][0];
check($k['stufe'] === 'err' && $k['zeilen'][0]['marke'] === 'überfällig', 'überfällige Frist rot');
db($dir)->exec("UPDATE lesepflicht SET gelesen = 1");
$k = $voll('erika', 'vorlegen')['team'][0];
check($k['wert'] === 'alles gelesen' && $k['stufe'] === 'ok' && $k['zeilen'] === [], 'alles gelesen');

check(str_contains(aufruf($dir, '/qm/hinweise', 'anna', ''), '#CODE=403') && str_contains(aufruf($dir, '/qm/hinweise', 'anna', 'lesen', 'mitarbeiter', ['x' => '1']), '#CODE=405'), 'Hinweise nur mit Zugang und nur lesend');

// ---- Patientenbefragung: Zahlen aus dem Fragebogen (Austauschordner), Ziele, Maßnahmen, Nachweis ----------------------------
check(str_contains(aufruf($dir, '/qm/befragung', 'anna', 'lesen'), '#CODE=403') && str_contains(aufruf($dir, '/qm/befragung/druck', 'anna', 'lesen,schreiben,vidieren,vorlegen'), '#CODE=403'), 'Patientenbefragung nur mit Recht');
check(!str_contains(aufruf($dir, '/qm/', 'anna', 'lesen'), '/qm/befragung') && str_contains(aufruf($dir, '/qm/', 'erika', 'lesen,befragung'), 'href="/qm/befragung"'), 'Knopf nur mit Recht');
$o = aufruf($dir, '/qm/befragung', 'erika', 'befragung');
$menue = static fn(bool $admin, bool $fb): array => ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/qm/' => 'QM'] + ($fb ? ['/fragebogen/' => 'Fragebogen'] : []), 'ids' => ['/qm/' => 'qm'] + ($fb ? ['/fragebogen/' => 'fragebogen'] : []), 'admin' => $admin]))];
$leer = static fn(bool $admin, bool $fb): string => aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', null, null, $menue($admin, $fb));
check(str_contains($leer(true, true), 'href="/fragebogen/bewertung?ansicht=fragen">Bewertung einschalten</a>') && str_contains($leer(true, true), 'href="/fragebogen/einstellungen#briefkasten">Briefkasten einrichten</a>'), 'Befragung leer: beide Voraussetzungen als Knopf');
check(str_contains($leer(false, true), 'Bewertung einschalten') && !str_contains($leer(false, true), 'Briefkasten einrichten</a>'), 'Briefkasten nur für Admins');
check(str_contains($leer(true, false), 'href="/verwaltung/module#m-fragebogen"') && !str_contains($leer(true, false), 'href="/fragebogen/') && str_contains($leer(false, false), 'Bitte den Admin fragen.'), 'ohne Modul Fragebogen: Modul installieren');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Noch keine Zahlen') && str_contains($o, 'Maßnahme hinzufügen') && str_contains($o, 'aria-current="page"'), 'ohne Fragebogen: Erklärung, Maßnahmen trotzdem');
mkdir("$dir/austausch", 0770, true);
$fr = static fn(int $n, ?float $s): array => ['n' => $n, 'schnitt' => $s, 'verteilung' => [$n, 0, 0, 0]];
$zt = static fn(int $n, array $fragen, ?float $vor = null): array => ['anzahl' => $n, 'schnitt' => 3.1, 'vor' => $vor, 'texte' => 2, 'quellen' => ['tablet' => $n, 'aushang' => 0, 'homepage' => 0, 'link' => 0], 'fragen' => $fragen];
$daten = ['format' => 1, 'an' => true, 'stand' => '2026-12-03', 'fragen' => [['id' => 'gesamt', 'text' => 'Wie zufrieden sind Sie <b>insgesamt</b>?'], ['id' => 'warten', 'text' => 'Wie zufrieden waren Sie mit der Wartezeit?'],
        ['id' => 'team', 'text' => 'Wie freundlich war das Team?'], ['id' => 'BÖSE', 'text' => 'x'], ['id' => 'ohne']],
    'zeit' => ['30' => $zt(3, ['gesamt' => $fr(3, 3.7), 'warten' => $fr(3, 2.0), 'team' => $fr(3, 3.9)]), '90' => $zt(40, ['gesamt' => $fr(40, 3.6), 'warten' => $fr(40, 2.6), 'team' => $fr(38, 3.4)], 3.3),
        '365' => $zt(90, ['gesamt' => $fr(90, 3.5), 'warten' => $fr(90, 2.8), 'team' => $fr(88, 3.6)]), 'alle' => $zt(120, ['gesamt' => $fr(120, 3.5), 'warten' => $fr(120, 2.9), 'team' => $fr(118, 3.6)])],
    'quartale' => [['q' => '2026-3', 'anzahl' => 50, 'schnitt' => 3.2, 'fragen' => ['gesamt' => $fr(50, 3.4), 'warten' => $fr(50, 3.1), 'team' => $fr(50, 3.6)]],
        ['q' => '2026-4', 'anzahl' => 40, 'schnitt' => 3.1, 'fragen' => ['gesamt' => $fr(40, 3.6), 'warten' => $fr(40, 2.6), 'team' => $fr(2, 1.0)]], ['q' => 'kaputt', 'anzahl' => 9]]];
file_put_contents("$dir/austausch/befragung.json", json_encode($daten));
$o2 = aufruf($dir, '/qm/befragung', 'erika', 'befragung');
check(substr_count($o2, '<main') === 1 && str_contains($o2, 'class="zeitwahl"') && str_contains($o2, 'aria-current="true"'), 'Patientenbefragung: nur ein main, Zeitraum als gemeinsames Bauteil');
$o = aufruf($dir, '/qm/befragung', 'erika', 'befragung');
check(str_contains($o, '<b>40</b> Antworten') && str_contains($o, 'Zeitraum davor 3,3') && str_contains($o, 'Sie &lt;b&gt;insgesamt&lt;/b&gt;?') && !str_contains($o, 'BÖSE') && str_contains($o, 'kein Ziel')
    && str_contains($o, 'Q3 2026') && str_contains($o, 'Q4 2026') && !str_contains($o, 'kaputt') && str_contains($o, '2 Anmerkungen') && !str_contains($o, ' style="') && !str_contains($o, 'unter Ziel'), '90 Tage ohne Ziele: Zahlen, Quartale, Text maskiert');
$bp = static fn(array $p): array => $p + ['praxisherz-csrf' => str_repeat('b', 64)];
check(str_contains(aufruf($dir, '/qm/befragung', 'anna', 'lesen,schreiben', 'mitarbeiter', $bp(['aktion' => 'ziele', 'ziel' => ['warten' => '3,0']])), '#CODE=403'), 'Ziele nur mit Recht');
check(str_contains(aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', ['aktion' => 'ziele', 'ziel' => ['warten' => '3,0']]), '#CODE=403'), 'Ziele nicht ohne CSRF');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'ziele', 'ziel' => ['warten' => '5']]));
check((int)db($dir)->query('SELECT COUNT(*) FROM befragung_ziele')->fetchColumn() === 0, 'Ziel über 4 abgelehnt');
check(str_contains(aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'ziele', 'zeit' => '365', 'ziel' => ['gesamt' => '3.5', 'warten' => '3,0', 'team' => '3,5', 'x y' => '2']])), '#CODE=303'), 'Ziele gespeichert');
check(db($dir)->query('SELECT frage, zehntel FROM befragung_ziele ORDER BY frage')->fetchAll(PDO::FETCH_KEY_PAIR) == ['gesamt' => 35, 'team' => 35, 'warten' => 30], 'Ziele in Zehnteln, Komma und Punkt');
$o = aufruf($dir, '/qm/befragung', 'erika', 'befragung');
check(str_contains($o, 'Ziel erreicht') && str_contains($o, 'knapp darunter') && str_contains($o, 'unter Ziel') && str_contains($o, 'class="wert unter"') && str_contains($o, 'class="ziel"') && str_contains($o, 'value="3,0"')
    && str_contains($o, 'qm-bf-unter') && substr_count($o, 'class="zahl qm-bf-') === 5, 'Ampel: erreicht, knapp, unter; Quartal mit 2 Antworten ohne Farbe');
$o = aufruf($dir, '/qm/befragung?zeit=30', 'erika', 'befragung');
check(str_contains($o, 'zu wenige Antworten') && !str_contains($o, '>unter Ziel<') && str_contains($o, '<b>3</b> Antworten'), '30 Tage: unter fünf Antworten keine Ampel');
$h = $hin('erika', 'befragung');
check(count($h) === 1 && $h[0]['titel'] === '1 Frage unter dem Ziel' && $h[0]['link'] === '/qm/befragung?zeit=90' && $h[0]['stufe'] === 'warn', 'Hinweis: Frage unter dem Ziel');
check(array_filter($hin('anna', 'lesen'), fn($x) => str_contains(json_encode($x), 'Ziel')) === [], 'Hinweis nur mit Recht');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'ziele', 'ziel' => ['warten' => '']]));
check($hin('erika', 'befragung') === [] && (int)db($dir)->query('SELECT COUNT(*) FROM befragung_ziele')->fetchColumn() === 2, 'leeres Feld löscht das Ziel');
// Maßnahmen
$o = aufruf($dir, '/qm/befragung?neu=1', 'erika', 'befragung');
check(str_contains($o, 'Neue Maßnahme') && str_contains($o, '<option value="Anna Muster">') && str_contains($o, '<option value="warten">'), 'Formular mit Personen und Fragen');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme', 'titel' => '', 'beschlossen' => '2026-11-02']));
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme', 'titel' => 'X', 'beschlossen' => '2026-11-02', 'pruefung' => '2026-10-01']));
check((int)db($dir)->query('SELECT COUNT(*) FROM massnahmen')->fetchColumn() === 0, 'Maßnahme ohne Titel oder mit Prüfung vor Beschluss abgelehnt');
$o = aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme', 'zeit' => '365', 'titel' => 'Terminvergabe <i>entzerren</i>', 'frage' => 'warten', 'beschlossen' => '2026-11-02', 'zustaendig' => 'Anna Muster', 'pruefung' => '2026-11-30']));
check(str_contains($o, '#CODE=303'), 'Maßnahme angelegt');
$mid = (int)db($dir)->query('SELECT id FROM massnahmen')->fetchColumn();
$o = aufruf($dir, '/qm/befragung', 'erika', 'befragung');
check(str_contains($o, 'Terminvergabe &lt;i&gt;entzerren&lt;/i&gt;') && str_contains($o, 'beschlossen 02.11.2026') && str_contains($o, 'zuständig: Anna Muster') && str_contains($o, 'Prüfung fällig')
    && str_contains($o, 'Zur Frage: Wie zufrieden waren Sie mit der Wartezeit?') && str_contains($o, 'data-loeschen="Maßnahme löschen?"'), 'Maßnahme in der Liste, Prüfung fällig');
$h = $hin('erika', 'befragung');
check(count($h) === 1 && $h[0]['titel'] === '1 Maßnahme zu prüfen' && $h[0]['link'] === '/qm/befragung#massnahmen', 'Hinweis: Maßnahme prüfen');
check(str_contains(aufruf($dir, "/qm/befragung?m=$mid", 'erika', 'befragung'), 'Maßnahme bearbeiten'), 'Bearbeiten-Formular');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme', 'id' => (string)$mid, 'titel' => 'Terminvergabe entzerren', 'frage' => 'warten', 'beschlossen' => '2026-11-02', 'zustaendig' => 'Anna Muster',
    'pruefung' => '2026-11-30', 'status' => 'erledigt', 'ergebnis' => 'Wartezeit im Dezember besser']));
$m = db($dir)->query('SELECT * FROM massnahmen')->fetch();
check($m['status'] === 'erledigt' && $m['erledigt_am'] === date('Y-m-d') && $m['ergebnis'] === 'Wartezeit im Dezember besser' && $m['von'] === 'Dr. med. Erika Beispiel' && $hin('erika', 'befragung') === [], 'erledigt mit Ergebnis, Hinweis weg');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme-status', 'id' => (string)$mid, 'erledigt' => '0']));
check(db($dir)->query('SELECT status FROM massnahmen')->fetchColumn() === 'offen', 'wieder geöffnet');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme-status', 'id' => (string)$mid, 'erledigt' => '1']));
// Nachweis
$o = aufruf($dir, '/qm/befragung/druck?zeit=365', 'erika', 'befragung');
check(str_contains($o, 'Patientenbefragung – Nachweis') && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'letzte 12 Monate') && str_contains($o, 'Antworten: 90') && str_contains($o, 'Herkunft der Antworten: Tablet 90')
    && str_contains($o, 'Terminvergabe entzerren') && str_contains($o, 'Wartezeit im Dezember besser') && str_contains($o, 'Stand 03.12.2026') && !str_contains($o, '<aside') && !str_contains($o, ' style="'), 'Nachweis zum Drucken');
check(str_contains(aufruf($dir, '/qm/befragung', 'anna', 'lesen,schreiben', 'mitarbeiter', $bp(['aktion' => 'massnahme-loeschen', 'id' => (string)$mid])), '#CODE=403') && (int)db($dir)->query('SELECT COUNT(*) FROM massnahmen')->fetchColumn() === 1, 'Löschen nur mit Recht');
aufruf($dir, '/qm/befragung', 'erika', 'befragung', 'mitarbeiter', $bp(['aktion' => 'massnahme-loeschen', 'id' => (string)$mid]));
check((int)db($dir)->query('SELECT COUNT(*) FROM massnahmen')->fetchColumn() === 0, 'Maßnahme gelöscht');
file_put_contents("$dir/austausch/befragung.json", '{"format":2}');
check(str_contains(aufruf($dir, '/qm/befragung', 'erika', 'befragung'), 'Noch keine Zahlen'), 'unbekanntes Format wird nicht gelesen');

echo "qm seiten: alle Tests grün\n";
