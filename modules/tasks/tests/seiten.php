<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul tasks: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tasks-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), "$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['abhaken']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['abhaken', 'geraete']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => true, 'r' => []]];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/tasks', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))]
        + ($rolle === 'admin' ? ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/tasks/' => 'Aufgaben'], 'ids' => ['/tasks/' => 'tasks'], 'admin' => true, 'login' => $wer]))] : []);
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["tk_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin', 'PRAXISHERZ_TASKS_WURZEL' => "$dir/austausch", 'PRAXISHERZ_TASKS_HAUSBESUCHE' => "$dir/austausch/hausbesuche.json", 'PRAXISHERZ_TASKS_VERBINDUNGEN' => "$dir/verbindungen"];
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/tasks.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function hinweise(string $o): array { return json_decode(trim(explode("\n#CODE", $o)[0]), true)['hinweise'] ?? []; }
$post = static fn(array $d) => $d + ['praxisherz-csrf' => str_repeat('b', 64)];

// Zugang und Knopfleiste
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '#CODE=200') && str_contains($o, '<aside class="side">') && str_contains($o, '<p class="eyebrow">Aufgaben</p><h1>Meine Aufgaben</h1>') && str_contains($o, 'Heute bin ich:'), 'Startseite im Rahmen');
check(str_contains($o, 'href="/tasks/" aria-current="page"><svg') && str_contains($o, 'href="/tasks/team"') && str_contains($o, 'href="/tasks/bestellung"') && str_contains($o, 'Material')
    && !str_contains($o, 'href="/tasks/listen"') && substr_count(explode('</header>', $o)[0], 'class="button ') <= 5, 'Knopfleiste mit höchstens fünf Knöpfen, ohne „Einstellungen“ für die MFA');
$g = aufruf($dir, '/tasks/geraete', 'anna', 'abhaken');
check(str_contains($g, '<nav class="unter-reiter" aria-label="Material">') && str_contains($g, 'href="/tasks/geraete" aria-current="page"') && str_contains($g, 'href="/tasks/vorrat"'), 'Gerätebuch als Reiter unter „Material“');
check(str_contains(aufruf($dir, '/tasks/verlauf', 'anna', 'abhaken'), 'href="/tasks/verlauf" aria-current="page"'), 'Verlauf als Reiter unter „Team“');
check(str_contains($o, 'Bitte oben den Arbeitsplatz für heute wählen'), 'Hinweis ohne Arbeitsplatz');
check(str_contains(aufruf($dir, '/tasks/', 'anna', ''), '#CODE=403'), 'ohne Recht kein Zugang');
check(str_contains(aufruf($dir, '/tasks/listen', 'anna', 'abhaken'), '#CODE=403'), '„Listen“ nur mit Recht');
check(str_contains(aufruf($dir, '/tasks/gibtsnicht', 'anna', 'abhaken'), '#CODE=404'), 'unbekannte Seite');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'href="/tasks/listen" aria-current="page"') && str_contains($o, 'Neue Aufgabe') && str_contains($o, '<h2>Wochenplan') && str_contains($o, 'name="plan[anna][1][0]"')
    && str_contains($o, '<option value="MFA"') && str_contains($o, 'Impfmanagement'), 'Seite Listen');
check(!str_contains($o, ' style="'), 'keine Inline-Stile (CSP)');
check(str_contains($o, 'class="ib rot" type="submit" title="Arbeitsplatz „Empfang“ löschen"') && str_contains($o, 'data-loeschen="Arbeitsplatz löschen?"') && !str_contains($o, 'data-frage'), 'Löschen als runder Knopf mit Rückfrage an der Stelle');

// CSRF und fremde Seite
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', ['aktion' => 'platz-speichern', 'id' => '0', 'name' => 'X']), '#CODE=403'), 'POST ohne CSRF');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'platz-speichern', 'id' => '0', 'name' => 'X']), ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'POST von fremder Seite');
check((int)db($dir)->query('SELECT COUNT(*) FROM plaetze')->fetchColumn() === 4, 'nichts angelegt');

// Listen pflegen: Rechte auch bei direktem POST
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'X', 'ziel' => 'alle', 'intervall' => 'woche']));
check(str_contains($o, '#CODE=303') && str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM aufgaben')->fetchColumn() === 0, 'Aufgabe anlegen ohne Recht abgelehnt');
$tage = ['1', '2', '3', '4', '5', '6', '7'];
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Kühlschrank-Temperatur <ablesen>', 'hinweis' => 'morgens', 'ziel' => 'platz:2', 'intervall' => 'tag', 'wochentage' => $tage, 'qm_dok' => '7']));
check(str_contains($o, '#ORT=/tasks/listen?ok=aufgabe'), 'Aufgabe angelegt: ' . substr($o, -80));
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Kasse zählen', 'ziel' => 'platz:1', 'intervall' => 'tag', 'wochentage' => $tage]));
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Impfstoffbestand zählen', 'ziel' => 'funktion:1', 'intervall' => 'woche']));
$o = aufruf($dir, '/tasks/aufgabe', 'erika', '', 'admin');
check(str_contains($o, 'name="f_monat_quartal"') && str_contains($o, 'Anleitung aus dem QM (freiwillig)<input type="text" name="qm_dok" value=""') && str_contains($o, 'Link aus dem QM hier einfügen') && str_contains($o, 'data-nur="monat quartal halbjahr jahr"') && str_contains($o, 'name="vorlauf"'), 'Formular: Fälligkeit im Zeitraum und Vorlauf');
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Hygieneplan prüfen', 'ziel' => 'alle', 'intervall' => 'quartal', 'f_monat_quartal' => '2', 'f_tag' => '15', 'vorlauf' => '7']));
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin'), 'fällig 15. im 2. Monat des Quartals, sichtbar 1 Woche vorher'), 'Fälligkeit in der Liste');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => '', 'ziel' => 'alle', 'intervall' => 'woche']));
check(preg_match('/#ORT=(\S+)/', $o, $m) === 1 && str_contains(aufruf($dir, $m[1], 'erika', '', 'admin'), 'role="alert">Titel fehlt.'), 'Fehlermeldung nach dem Speichern');
check(!str_contains(aufruf($dir, '/tasks/listen?fehler=Boese&s=' . str_repeat('0', 32), 'erika', '', 'admin'), 'Boese'), 'Fehlertext ohne Unterschrift wird nicht gezeigt');
$o = aufruf($dir, '/tasks/listen?ok=aufgabe', 'erika', '', 'admin');
check(str_contains($o, 'Aufgabe gespeichert.') && str_contains($o, 'Kühlschrank-Temperatur &lt;ablesen&gt;') && !str_contains($o, '<ablesen>') && str_contains($o, '<h3>Labor <small'), 'Liste der Aufgaben, HTML maskiert');
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'funktion-speichern', 'id' => '1', 'name' => 'Impfmanagement', 'gruppe' => '', 'personen' => ['anna', 'fremd']]));
check(db($dir)->query('SELECT login FROM funktion_personen')->fetchAll(PDO::FETCH_COLUMN) === ['anna'], 'Funktion: nur Personen mit Zugang');
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'plan-speichern', 'plan' => ['ben' => array_fill_keys(range(1, 7), '1')]]));
check((int)db($dir)->query('SELECT COUNT(*) FROM plan WHERE login = \'ben\' AND platz = 1')->fetchColumn() === 7, 'Wochenplan gespeichert');

// Arbeitsplatz wählen und abhaken
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, 'Impfstoffbestand zählen') && !str_contains($o, 'Kühlschrank') && str_contains($o, 'Zuständig für:'), 'ohne Arbeitsplatz nur die Funktion');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'platz', 'platz' => '2'])), '#ORT=/tasks/?ok=platz'), 'Arbeitsplatz gewählt');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, 'Kühlschrank-Temperatur') && !str_contains($o, 'Kasse zählen') && str_contains($o, 'Labor · täglich · morgens') && str_contains($o, 'href="/qm/dokument/7"') && str_contains($o, 'Wahl zurücknehmen')
    && str_contains($o, '0 von 2 Pflichtaufgaben'), 'Aufgaben des gewählten Arbeitsplatzes');
// Aus anderen Modulen (nur Zahlen mit Link): Telefon, Dokumente und QM legen fuer-aufgaben.json ab, Aufgaben legt plaetze.json hin
foreach (['tasks_telefon', 'dokumente_tasks', 'doku_tasks', 'qm_tasks'] as $ax) mkdir("$dir/austausch/$ax", 0770, true);
$heute = date('Y-m-d');
$morgen = date('Y-m-d', time() + 86400);
file_put_contents("$dir/austausch/tasks_telefon/fuer-aufgaben.json", json_encode(['format' => 1, 'eintraege' => [['ab' => $heute, 'fuer' => 'p:2', 'art' => 'wiedervorlage', 'n' => 2],
    ['ab' => '2026-01-01', 'fuer' => 'p:2', 'art' => 'wiedervorlage', 'n' => 1], ['ab' => $morgen, 'fuer' => 'p:2', 'art' => 'wiedervorlage', 'n' => 5],
    ['ab' => $heute, 'fuer' => 'p:1', 'art' => 'wiedervorlage', 'n' => 4], ['ab' => $heute, 'fuer' => 'u:ben', 'art' => 'wiedervorlage', 'n' => 4]]]));
file_put_contents("$dir/austausch/dokumente_tasks/fuer-aufgaben.json", json_encode(['format' => 1, 'eintraege' => [['ab' => $heute, 'fuer' => 'u:anna', 'art' => 'aufgabe', 'n' => 1],
    ['ab' => $heute, 'fuer' => '', 'art' => 'aufgabe', 'n' => 2], ['ab' => $heute, 'fuer' => '', 'art' => '<script>', 'n' => 9], ['ab' => $heute, 'fuer' => '', 'art' => 'aufgabe', 'n' => '7']]]));
file_put_contents("$dir/austausch/qm_tasks/fuer-aufgaben.json", '{kaputt');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
preg_match('#<section class="card tk-andere">(.*?)</section>#s', $o, $am);
$andere = strip_tags(str_replace('</li>', "\n", $am[1] ?? ''));
check(str_contains($andere, 'Aus anderen Modulen') && str_contains($andere, 'Telefon3 Wiedervorlagenfür Labor') && str_contains($andere, 'Dokumente1 Aufgabefür Sie')
    && str_contains($andere, 'Dokumente2 Aufgabenfür alle') && !str_contains($andere, '4') && !str_contains($andere, 'QM') && !str_contains($o, '<script>')
    && str_contains($am[1] ?? '', 'href="/telefon/"') && str_contains($am[1] ?? '', 'href="/dokumente/aufgaben"'), 'Aus anderen Modulen: ' . $andere);
file_put_contents("$dir/austausch/doku_tasks/fuer-aufgaben.json", json_encode(['format' => 1, 'eintraege' => [['ab' => $heute, 'fuer' => '', 'art' => 'aufgabe', 'n' => 3]]]));
check(preg_match('#href="/doku/aufgaben"><strong>Doku</strong><span>3 Aufgaben#', aufruf($dir, '/tasks/', 'anna', 'abhaken')) === 1, 'Aufgaben aus dem Sprechzimmer');
file_put_contents("$dir/austausch/qm_tasks/fuer-aufgaben.json", json_encode(['format' => 1, 'eintraege' => [['ab' => $heute, 'fuer' => 'u:anna', 'art' => 'aufgabe', 'n' => 2], ['ab' => $heute, 'fuer' => 'u:anna', 'art' => 'lesen', 'n' => 1]]]));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(preg_match('#href="/qm/besprechung\#aufgaben"><strong>QM</strong><span>2 Aufgaben#', $o) === 1 && preg_match('#href="/qm/"><strong>QM</strong><span>1 Dokument zu lesen#', $o) === 1, 'Aufgaben aus der Teambesprechung führen dorthin');
file_put_contents("$dir/austausch/qm_tasks/fuer-aufgaben.json", '{kaputt');
// Aufgaben nach Hausbesuchen: eine Zahl aus der Basis, nur mit dem Recht darauf
file_put_contents("$dir/austausch/hausbesuche.json", json_encode(['format' => 1, 'danach' => 2]));
$menue = static fn(array $basis): array => ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $basis]))];
check(preg_match('#href="/verwaltung/hausbesuche\#danach"><strong>Hausbesuche</strong><span>2 Aufgaben#', aufruf($dir, '/tasks/', 'anna', 'abhaken', kopf: $menue(['hausbesuche']))) === 1
    && !str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', kopf: $menue(['zeiten'])), 'hausbesuche#danach'), 'Aufgaben nach Hausbesuchen');
$pl = json_decode((string)file_get_contents("$dir/austausch/tasks_telefon/plaetze.json"), true);
check(($pl['format'] ?? 0) === 1 && in_array('Labor', array_column($pl['plaetze'], 'name'), true) && is_file("$dir/austausch/qm_tasks/plaetze.json"), 'Arbeitsplätze an die Module');
check(str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), 'laut Wochenplan') && str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), 'Kasse zählen'), 'Arbeitsplatz aus dem Wochenplan');
// Bereich je PC (Einstellungen → Arbeitsplätze): zuordnen am PC selbst, gilt vor dem Wochenplan
$pcKopf = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['id' => str_repeat('c', 16), 'name' => 'PC-Labor', 'online' => true]))];
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'Bereich je PC') && str_contains($o, 'Diesen PC erkennen') && str_contains($o, 'href="praxisherz://?weiter=%2Ftasks%2Flisten%23pc-bereich"'), 'ohne erkannten PC: Knopf „Diesen PC erkennen“');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', null, $pcKopf);
check(str_contains($o, 'Dieser PC (<strong>PC-Labor</strong>) gehört zu') && str_contains($o, 'name="platz" aria-label="Bereich dieses PCs"'), 'Auswahl am erkannten PC');
check(str_contains(aufruf($dir, '/tasks/listen', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'pc-bereich', 'platz' => '2']), $pcKopf), '#CODE=403'), 'Zuordnen nur mit Recht „Listen“');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'pc-bereich', 'platz' => '2']), $pcKopf), '#ORT=/tasks/listen?ok=pc-bereich#arbeitsplaetze'), 'PC zugeordnet');
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', null, $pcKopf);
check(str_contains($o, 'laut PC „PC-Labor“') && str_contains($o, 'Kühlschrank-Temperatur') && !str_contains($o, 'Kasse zählen'), 'Bereich des PCs vor dem Wochenplan');
check(str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), 'laut Wochenplan'), 'an einem anderen Browser wieder der Wochenplan');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'PC-Labor → Labor') && str_contains($o, 'Zuordnung entfernen?'), 'Liste der zugeordneten PCs');
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'pc-bereich-weg', 'pc' => str_repeat('c', 16)]));
check((int)db($dir)->query('SELECT COUNT(*) FROM pc_bereich')->fetchColumn() === 0, 'Zuordnung entfernt');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => '1']));
check(str_contains($o, '#ORT=/tasks/#a1'), 'nach dem Abhaken zurück zur Zeile: ' . substr($o, -60));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '<li id="a1" class="fertig">') && str_contains($o, 'aria-pressed="true"') && str_contains($o, '>AM ' . date('H:')) && str_contains($o, '1 von 2 Pflichtaufgaben'), 'abgehakt mit Kürzel und Uhrzeit');
$o = aufruf($dir, '/tasks/team', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'zurueck', 'aufgabe' => '1']));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM erledigt')->fetchColumn() === 1, 'fremder Haken bleibt');

// Team-Tafel
$o = aufruf($dir, '/tasks/team', 'ben', 'abhaken');
check(str_contains($o, 'data-neuladen="60"') && str_contains($o, '<span>Labor</span><span class="tag ok">1/1</span>') && str_contains($o, 'Anna Muster') && str_contains($o, '<span>Empfang</span><span class="tag warn">0/1</span>')
    && str_contains($o, '<span>Impfmanagement</span>') && str_contains($o, 'heute niemand eingetragen'), 'Team-Tafel');

// Gerätebuch
$o = aufruf($dir, '/tasks/geraete', 'anna', 'abhaken');
check(str_contains($o, 'Noch keine Geräte eingetragen.') && !str_contains($o, 'Gerät hinzufügen'), 'Gerätebuch lesen ohne Pflege');
check(str_contains(aufruf($dir, '/tasks/geraete', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'geraet-speichern', 'id' => '0', 'name' => 'X'])), 'fehler='), 'Gerät anlegen ohne Recht abgelehnt');
$alt = date('Y-m-d', time() - 16 * 86400);
$o = aufruf($dir, '/tasks/geraete', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'geraet-speichern', 'id' => '0', 'name' => 'Sterilisator „Steri 1“', 'standort' => 'Eingriffsraum', 'seriennr' => '4711-0001',
    'monate' => '12', 'naechste' => $alt, 'firma' => 'Medizintechnik Beispiel GmbH', 'kontakt' => 'Herr Muster', 'telefon' => '030 555 0101', 'email' => 'service@example.org']));
check(str_contains($o, '#ORT=/tasks/geraete?ok=geraet'), 'Gerät angelegt: ' . substr($o, -80));
$o = aufruf($dir, '/tasks/geraete', 'ben', 'abhaken,geraete');
check(str_contains($o, 'Sterilisator „Steri 1“') && str_contains($o, '<span class="tag err">überfällig seit 16 Tagen</span>') && str_contains($o, 'jährlich') && str_contains($o, 'href="mailto:service@example.org"')
    && str_contains($o, 'Herr Muster · 030 555 0101') && str_contains($o, '<span class="zaehler">1</span>'), 'Gerät in der Liste, Zähler am Knopf');
check(str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken,geraete'), 'Geräte: Wartung fällig') && !str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), 'Geräte: Wartung fällig'), 'fällige Geräte auf der Startseite nur mit Recht');
// Geräteakte (Entwurf A): Reiter; lesen dürfen alle, ändern nur mit Recht
$akte = aufruf($dir, '/tasks/geraete?geraet=1', 'ben', 'abhaken,geraete');
check(str_contains($akte, '<nav class="tk-aktereiter"') && str_contains($akte, 'reiter=stamm" class="on" aria-current="page">Stammdaten') && str_contains($akte, 'href="/tasks/geraete/etikett/1"') && str_contains($akte, 'name="seriennr" value="4711-0001"'), 'Geräteakte: Stammdaten mit Reitern und Etikett-Knopf');
check(str_contains(aufruf($dir, '/tasks/geraete?geraet=1&reiter=wartungen', 'ben', 'abhaken,geraete'), 'Wartung eintragen') && !str_contains(aufruf($dir, '/tasks/geraete?geraet=1&reiter=wartungen', 'anna', 'abhaken'), 'Wartung eintragen'), 'Geräteseite');
$lesen = aufruf($dir, '/tasks/geraete?geraet=1', 'anna', 'abhaken');
check(str_contains($lesen, 'reiter=dokumente" class="on"') && !str_contains($lesen, 'data-hochladen') && !str_contains($lesen, 'geraet-loeschen') && str_contains(aufruf($dir, '/tasks/geraete?geraet=1&reiter=stamm', 'anna', 'abhaken'), '<th>Seriennummer</th><td>4711-0001</td>'), 'ohne Recht: Akte nur lesen');
$pdf = "%PDF-1.4\n% erfundenes Beispiel\n";
$csrf = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_TASKS_DATEI' => rawurlencode('Prüfprotokoll <2026>.pdf'), 'CONTENT_LENGTH' => (string)strlen($pdf)];
check(str_contains(aufruf($dir, '/tasks/geraete/hochladen?geraet=1', 'anna', 'abhaken', 'mitarbeiter', null, $csrf, $pdf), '#CODE=403') && str_contains(aufruf($dir, '/tasks/geraete/hochladen?geraet=1', 'ben', 'abhaken,geraete', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'] + $csrf, $pdf), '#CODE=403')
    && str_contains(aufruf($dir, '/tasks/geraete/hochladen?geraet=1', 'ben', 'abhaken,geraete', 'mitarbeiter', null, $csrf, 'kein PDF'), 'Nur PDF-Dateien') && (int)db($dir)->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === 0, 'Hochladen: Recht, Sitzungsmarke und PDF-Prüfung');
$o = aufruf($dir, '/tasks/geraete/hochladen?geraet=1', 'ben', 'abhaken,geraete', 'mitarbeiter', null, $csrf, $pdf);
check(str_contains($o, '{"ok":true}') && db($dir)->query('SELECT titel FROM dokumente')->fetchColumn() === 'Prüfprotokoll <2026>', 'PDF roh hochgeladen: ' . substr($o, 0, 120));
$dok = aufruf($dir, '/tasks/geraete?geraet=1&reiter=dokumente&ok=dok', 'ben', 'abhaken,geraete');
check(str_contains($dok, 'Dokument gespeichert.') && str_contains($dok, 'Prüfprotokoll &lt;2026&gt;') && str_contains($dok, 'href="/tasks/geraete/dokument/1"') && str_contains($dok, 'data-hochladen="/tasks/geraete/hochladen?geraet=1"') && str_contains($dok, 'Dokumente <span class="n">1</span>'), 'Reiter Dokumente');
check(str_starts_with(aufruf($dir, '/tasks/geraete/dokument/1', 'anna', 'abhaken'), $pdf) && str_contains(aufruf($dir, '/tasks/geraete/dokument/7', 'anna', 'abhaken'), '#CODE=404'), 'Dokument öffnen dürfen alle mit Zugang; unbekanntes gibt 404');
$et = aufruf($dir, '/tasks/geraete/etikett/1', 'anna', 'abhaken');
check(str_contains($et, '<div class="tk-etikett"><svg') && str_contains($et, 'Sterilisator „Steri 1“') && str_contains($et, 'SN 4711-0001') && str_contains($et, 'Praxis Dr. med. Erika Beispiel') && !str_contains($et, 'praxisherz-csrf'), 'Etikett mit QR-Code');
check(str_contains(aufruf($dir, '/tasks/geraete/etikett/1', 'anna', 'abhaken', 'mitarbeiter', null, ['HTTP_HOST' => 'böse"host']), '#CODE=400'), 'Etikett nur mit gültigem Servernamen');
check(str_contains(aufruf($dir, '/tasks/geraete', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'dokument-loeschen', 'id' => '1'])), 'fehler=') && str_contains(aufruf($dir, '/tasks/geraete', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'dokument-loeschen', 'id' => '1'])), 'reiter=dokumente&ok=dok-weg')
    && (int)db($dir)->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === 0, 'Dokument löschen nur mit Recht');

// Pinnwand im Team (Entwurf C)
$o = aufruf($dir, '/tasks/team', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'notiz-neu', 'platz' => '1', 'text' => 'Toner <fast> leer']));
check(str_contains($o, 'ok=pin'), 'Notiz angepinnt: ' . substr($o, -80));
$t = aufruf($dir, '/tasks/team', 'ben', 'abhaken,geraete');
check(str_contains($t, 'id="pinnwand">Pinnwand <span class="tag warn">1</span>') && str_contains($t, '<div class="tk-pin"><p>Toner &lt;fast&gt; leer</p><small>Anna Muster · heute') && str_contains($t, 'value="notiz-erledigt"') && str_contains($t, 'Keine Patientennamen'), 'Pinnwand zeigt die Notiz mit Abhak-Knopf');
aufruf($dir, '/tasks/', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'platz', 'platz' => '1']));
check(str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken,geraete'), 'Notizen an meinem Arbeitsplatz') && !str_contains(aufruf($dir, '/tasks/', 'erika', '', 'admin'), 'Notizen an meinem Arbeitsplatz'), 'Notizen des eigenen Arbeitsplatzes auf „Meine Aufgaben“');
$nid = (int)db($dir)->query('SELECT id FROM notizen')->fetchColumn();
check(str_contains(aufruf($dir, '/tasks/team', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'notiz-erledigt', 'id' => (string)$nid])), 'ok=pin-weg') && !str_contains(aufruf($dir, '/tasks/team', 'anna', 'abhaken'), 'class="tk-pin"'), 'Notiz abgehakt');
db($dir)->exec("DELETE FROM wahl WHERE login = 'ben'");
$o = aufruf($dir, '/tasks/geraete?geraet=1', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'wartung', 'id' => '1', 'datum' => date('Y-m-d'), 'notiz' => 'ohne Befund']));
check(str_contains($o, '#ORT=/tasks/geraete?geraet=1&reiter=wartungen&ok=wartung') && db($dir)->query('SELECT naechste FROM geraete')->fetchColumn() === date('Y-m-d', strtotime('+12 months')), 'Wartung eingetragen');

// Verlauf und Hinweise für die Startseite der Basis
$o = aufruf($dir, '/tasks/verlauf', 'anna', 'abhaken');
check(str_contains($o, 'Kühlschrank-Temperatur') && str_contains($o, 'Anna Muster') && str_contains($o, 'ohne Befund') && str_contains($o, 'Sterilisator'), 'Verlauf');
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken'));
check(count($h) === 2 && $h[0] === ['titel' => '1 Aufgabe zu erledigen', 'text' => 'Labor · 1 von 2 erledigt', 'marke' => '1 offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => '/tasks/']
    && $h[1] === ['titel' => 'Ablauf „Grippeimpfstoff bestellen“', 'text' => 'Schritt 1 von 6: Impfdosen ab 60 Jahren in diesem Jahr', 'marke' => 'fällig', 'stufe' => 'warn', 'zahl' => 1, 'link' => '/tasks/ablaeufe'], 'Hinweise Anna (mit mitgeliefertem Ablauf, Funktion Impfmanagement): ' . json_encode($h, JSON_UNESCAPED_UNICODE));
db($dir)->exec("UPDATE geraete SET naechste = '$alt'");
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken,geraete'));
check(count($h) === 2 && $h[1]['stufe'] === 'err' && $h[1]['zahl'] === 1 && $h[1]['link'] === '/tasks/geraete' && $h[1]['titel'] === 'Wartung bei 1 Gerät überfällig', 'Hinweise Ben mit Gerät: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin'));
check($h[0]['titel'] === 'Arbeitsplatz für heute wählen', 'Hinweis ohne Arbeitsplatz');
check(str_contains(aufruf($dir, '/tasks/hinweise', 'anna', ''), '#CODE=403') && str_contains(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken', 'mitarbeiter', $post([])), '#CODE=405'), 'Hinweise nur mit Zugang und nur lesend');

// „Team heute“ für die Startseite der Basis: nur auf Nachfrage und nur für die Praxisleitung
$voll = static fn(string $o): array => json_decode(trim(explode("\n#CODE", $o)[0]), true) ?? [];
check(!array_key_exists('team', $voll(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin'))), 'ohne ?team=1 keine Kacheln');
check(!array_key_exists('team', $voll(aufruf($dir, '/tasks/hinweise?team=1', 'anna', 'abhaken'))), 'Kacheln nicht für die MFA');
$team = $voll(aufruf($dir, '/tasks/hinweise?team=1', 'erika', '', 'admin'))['team'] ?? null;
check(is_array($team) && array_column($team, 'titel') === ['Besetzung', 'Aufgaben heute', 'Geräte'], 'drei Kacheln: ' . json_encode($team, JSON_UNESCAPED_UNICODE));
$bes = $team[0];
check($bes['wert'] === '2 von 4 Plätzen' && $bes['stufe'] === 'ok' && $bes['zeilen'][0] === ['titel' => 'Empfang', 'text' => 'Ben Beispiel', 'marke' => 'besetzt', 'stufe' => 'ok']
    && $bes['zeilen'][2]['marke'] === 'unbesetzt' && $bes['zeilen'][2]['stufe'] === '', 'Besetzung; unbesetzt ohne Aufgaben ist nicht rot: ' . json_encode($bes, JSON_UNESCAPED_UNICODE));
$auf = $team[1];
$labor = array_values(array_filter($auf['zeilen'], fn($z) => $z['titel'] === 'Labor'))[0] ?? [];
check($auf['wert'] === '1 von 3' && $auf['stufe'] === 'warn' && $auf['link'] === '/tasks/team' && $labor === ['titel' => 'Labor', 'text' => 'Anna Muster', 'marke' => '1 von 1', 'stufe' => 'ok', 'anteil' => [1, 1]]
    && str_contains($auf['text'], 'hängt: 0 von 1'), 'Aufgaben je Arbeitsplatz und Funktion mit Anteil: ' . json_encode($auf, JSON_UNESCAPED_UNICODE));
check($team[2]['wert'] === '1 überfällig' && $team[2]['stufe'] === 'err' && $team[2]['zeilen'][0]['titel'] === 'Sterilisator „Steri 1“', 'Geräte-Kachel: ' . json_encode($team[2], JSON_UNESCAPED_UNICODE));

// Einmalige Aufgabe über das Formular
$o = aufruf($dir, '/tasks/aufgabe', 'erika', '', 'admin');
check(str_contains($o, '<option value="einmal">einmalig</option>') && str_contains($o, '<label data-nur="einmal">Fällig am<input type="date" name="faellig"'), 'Formular bietet „einmalig“ mit Fälligkeit');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Toner bestellen', 'ziel' => 'alle', 'intervall' => 'einmal', 'faellig' => date('Y-m-d')]));
$eid = (int)db($dir)->query("SELECT id FROM aufgaben WHERE titel = 'Toner bestellen'")->fetchColumn();
check(str_contains($o, 'ok=aufgabe') && $eid > 0 && str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin'), 'einmalig<br><small>fällig am ' . date('d.m.Y') . '</small>'), 'einmalige Aufgabe gespeichert und in den Listen');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), 'Toner bestellen</strong><small>Alle · einmalig'), 'einmalige Aufgabe unter „Heute“');
db($dir)->exec("UPDATE aufgaben SET start = '" . date('Y-m-d', time() - 3 * 86400) . "', erstellt = " . (time() - 5 * 86400) . " WHERE id = $eid");
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, 'war fällig am ' . date('d.m.Y', time() - 3 * 86400)) && str_contains($o, '>überfällig</span>'), 'überfällige einmalige Aufgabe gekennzeichnet');
aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => (string)$eid]));
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin'), 'erledigt am ' . date('d.m.Y') . ', verschwindet nach 7 Tagen'), 'erledigte einmalige Aufgabe in den Listen gekennzeichnet');
db($dir)->exec("DELETE FROM erledigt WHERE aufgabe = $eid; UPDATE aufgaben SET aktiv = 0 WHERE id = $eid");

// Mustervorlagen und Druckansicht
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, '<div data-einst><section class="card" id="aufgaben" data-symbol="checkliste">') && str_contains($o, '<div id="muster"><details class="fold tk-innen">') && str_contains($o, '<input type="hidden" name="vorlage" value="notfall">') && str_contains($o, 'href="/tasks/druck" target="_blank"'), 'Listen: Mustervorlagen und Druck-Knopf');
$n0 = (int)db($dir)->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1')->fetchColumn();
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'muster', 'vorlage' => 'notfall', 'ziel' => 'alle'])), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1')->fetchColumn() === $n0, 'Muster ohne Recht abgelehnt');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'muster', 'vorlage' => 'notfall', 'ziel' => 'platz:2']));
check(str_contains($o, '#ORT=/tasks/listen?ok=muster') && (int)db($dir)->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1')->fetchColumn() === $n0 + 4, 'Muster übernommen');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'muster', 'vorlage' => 'notfall', 'ziel' => 'platz:2'])), 'ok=muster-da'), 'Muster zweimal: nichts doppelt');
$o = aufruf($dir, '/tasks/druck', 'anna', 'abhaken');
check(str_contains($o, '<body class="tk-druck">') && str_contains($o, '<h1>Labor</h1>') && str_contains($o, 'Kühlschrank-Temperatur &lt;ablesen&gt;') && str_contains($o, '<th class="tag">Mo</th>') && str_contains($o, 'Defibrillator: Statusanzeige prüfen')
    && str_contains($o, '<td class="iv">wöchentlich</td>') && !str_contains($o, 'praxisherz-csrf') && !str_contains($o, 'class="side'), 'Druckansicht ohne Rahmen, je Ort eine Liste');
check(str_contains(aufruf($dir, '/tasks/druck', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken'])), 'Nur GET.'), 'Druckansicht nur lesend');
db($dir)->exec("UPDATE aufgaben SET aktiv = 0 WHERE titel IN ('Defibrillator: Statusanzeige prüfen', 'Notfallkoffer: Vollständigkeit und Verfallsdaten', 'Sauerstoffflasche: Füllstand prüfen', 'Notfallübung im Team')");

// Messwert und Notiz beim Abhaken (Entwurf B)
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Kühlschrank Impfstoffe', 'ziel' => 'platz:2', 'intervall' => 'tag', 'wochentage' => $tage,
    'mess' => '1', 'einheit' => '°C', 'soll_min' => '2', 'soll_max' => '8,0']));
$mid = (int)db($dir)->query("SELECT id FROM aufgaben WHERE titel = 'Kühlschrank Impfstoffe'")->fetchColumn();
check(str_contains($o, 'ok=aufgabe') && $mid > 0 && db($dir)->query("SELECT mess || '|' || einheit || '|' || soll_min || '|' || soll_max FROM aufgaben WHERE id = $mid")->fetchColumn() === '1|°C|2.0|8.0', 'Messwert-Aufgabe gespeichert');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'X', 'ziel' => 'alle', 'intervall' => 'woche', 'mess' => '1', 'soll_min' => '9', 'soll_max' => '2'])), 'fehler='), 'Sollbereich geprüft');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '<a class="tk-box" href="/tasks/?offen=' . $mid . '#a' . $mid . '" data-panel="p' . $mid . '" role="button" aria-expanded="false" title="Messwert eintragen"') && str_contains($o, 'Soll 2 bis 8 °C')
    && str_contains($o, '<div class="tk-panel" id="p' . $mid . '" hidden>') && str_contains($o, 'name="wert" inputmode="decimal"') && str_contains($o, '<span class="tk-einheit">°C</span>'), 'Messwert-Zeile mit zugeklapptem Feld');
check(str_contains(aufruf($dir, '/tasks/?offen=' . $mid, 'anna', 'abhaken'), '<div class="tk-panel" id="p' . $mid . '">'), 'ohne Skript: Feld über ?offen aufgeklappt');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => (string)$mid]));
check(str_contains($o, '#ORT=/tasks/?offen=' . $mid . '&fehler=') && (int)db($dir)->query("SELECT COUNT(*) FROM erledigt WHERE aufgabe = $mid")->fetchColumn() === 0, 'ohne Messwert kein Haken: ' . substr($o, -120));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => (string)$mid, 'wert' => '9,2', 'notiz' => '']));
check(str_contains($o, '#ORT=/tasks/?offen=' . $mid . '&wert=9%2C2&fehler=') && preg_match('/#ORT=(\S+)/', $o, $m) === 1, 'Abweichung ohne Notiz abgelehnt, Wert bleibt: ' . substr($o, -160));
$o = aufruf($dir, $m[1], 'anna', 'abhaken');
check(str_contains($o, 'außerhalb des Sollbereichs (2 bis 8 °C)') && str_contains($o, 'name="wert" inputmode="decimal" autocomplete="off" required maxlength="12" value="9,2"'), 'Fehlermeldung und Wert wieder im Feld');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => (string)$mid, 'wert' => '9,2', 'notiz' => 'Tür stand offen, Techniker <angerufen>']));
check(str_contains($o, '#ORT=/tasks/?ok=abweichung#a' . $mid), 'Abweichung mit Notiz eingetragen (ohne E-Mail-Verbindung): ' . substr($o, -80));
$o = aufruf($dir, '/tasks/?ok=abweichung', 'anna', 'abhaken');
check(str_contains($o, '<span class="tk-wert rot">9,2 °C</span><span class="tag err">außerhalb</span>') && str_contains($o, '„Tür stand offen, Techniker &lt;angerufen&gt;“') && str_contains($o, 'die Praxisleitung sieht das im Überblick')
    && str_contains($o, 'title="Notiz ändern"'), 'abgehakte Messwert-Zeile mit Wert, Marke und Notiz');
check(!str_contains(aufruf($dir, '/tasks/team', 'ben', 'abhaken'), 'aria-label="Notiz ändern: Kühlschrank Impfstoffe"'), 'fremde Notiz nicht änderbar');
check(str_contains(aufruf($dir, '/tasks/team', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'notiz', 'aufgabe' => (string)$mid, 'notiz' => 'x'])), 'fehler='), 'fremde Notiz auch per POST nicht');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'notiz', 'aufgabe' => (string)$mid, 'notiz' => ''])), 'fehler='), 'Notiz bei Abweichung bleibt Pflicht');
// einfache Aufgabe: mit Notiz abhaken, Notiz ändern
aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'zurueck', 'aufgabe' => '1']));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => '1', 'notiz' => 'Thermometer getauscht']));
check(str_contains($o, '#ORT=/tasks/#a1') && db($dir)->query('SELECT notiz FROM erledigt WHERE aufgabe = 1')->fetchColumn() === 'Thermometer getauscht', 'einfache Aufgabe mit Notiz abgehakt');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'notiz', 'aufgabe' => '1', 'notiz' => 'Thermometer neu'])), 'ok=notiz')
    && db($dir)->query('SELECT notiz FROM erledigt WHERE aufgabe = 1')->fetchColumn() === 'Thermometer neu', 'Notiz geändert');
// Verlauf, Überblick und „Team heute“ zeigen die Abweichung
$o = aufruf($dir, '/tasks/verlauf', 'anna', 'abhaken');
check(str_contains($o, '<section class="card" id="messwerte"><h2>Messwerte</h2>') && str_contains($o, '<span class="tk-mw rot"') && str_contains($o, '<th>Wert</th><th>Notiz</th>') && str_contains($o, 'Thermometer neu'), 'Verlauf mit Messwerten und Notizen');
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin'));
$rot = array_values(array_filter($h, fn($x) => $x['marke'] === 'außerhalb'));
check(count($rot) === 1 && $rot[0]['stufe'] === 'err' && $rot[0]['zahl'] === 1 && $rot[0]['text'] === 'Kühlschrank Impfstoffe: 9,2 °C' && $rot[0]['link'] === '/tasks/verlauf?tage=7#messwerte', 'Hinweis für die Praxisleitung: ' . json_encode($rot, JSON_UNESCAPED_UNICODE));
check(!array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken')), fn($x) => $x['marke'] === 'außerhalb'), 'Abweichung nicht im Überblick der MFA');
// Benachrichtigung
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'Bei abweichendem Messwert E-Mail an') && str_contains($o, 'E-Mail ist in der Basis für dieses Modul noch nicht eingerichtet'), 'Listen: Benachrichtigung mit Hinweis auf fehlende E-Mail');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'meldung-speichern', 'adressen' => 'keine adresse'])), 'fehler='), 'ungültige Adresse abgelehnt');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'meldung-speichern', 'adressen' => 'leitung@example.org; praxis@example.org'])), 'ok=meldung#benachrichtigung')
    && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'abweichung_mail'")->fetchColumn() === 'leitung@example.org,praxis@example.org', 'Adressen gespeichert');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'meldung-speichern', 'adressen' => 'x@example.org'])), 'fehler='), 'Benachrichtigung nur mit „listen“');
// Ging die E-Mail nicht raus (hier: E-Mail in der Basis nicht eingerichtet), sieht die Praxisleitung das unter Listen und rot im Überblick
db($dir)->exec("DELETE FROM erledigt WHERE aufgabe = $mid");
aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => (string)$mid, 'wert' => '9,5', 'notiz' => 'Tür offen']));
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin'), '<p class="error">Letzte E-Mail (') && str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin'), 'nicht verschickt: E-Mail ist in der Basis nicht eingerichtet'), 'Listen: letzte E-Mail nicht verschickt');
$rot = array_values(array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin')), fn($x) => $x['titel'] === 'E-Mail bei Abweichung nicht verschickt'));
check(count($rot) === 1 && $rot[0]['stufe'] === 'err' && $rot[0]['link'] === '/tasks/listen#benachrichtigung', 'roter Hinweis für die Praxisleitung');
check(!array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken')), fn($x) => str_starts_with($x['titel'], 'E-Mail bei')), 'nicht für die MFA');
// Reihenfolge der Daten für die folgenden Prüfungen wiederherstellen: Aufgabe 1 ohne Notiz, Messwert-Aufgabe entfernt
db($dir)->exec("UPDATE erledigt SET notiz = '' WHERE aufgabe = 1");
db($dir)->exec("DELETE FROM erledigt WHERE aufgabe = $mid");
db($dir)->exec("UPDATE aufgaben SET aktiv = 0 WHERE id = $mid");

// „Team heute“ für die Startseite der Basis: nur auf Nachfrage und nur für die Praxisleitung
// (weiter unten)

// Versäumtes: Aufgaben, die es gestern schon gab und die niemand abgehakt hat
$gestern = strtotime('yesterday 12:00');
db($dir)->exec('UPDATE aufgaben SET erstellt = ' . ($gestern - 5 * 86400));
$o = aufruf($dir, '/tasks/verlauf?tage=7', 'anna', 'abhaken');
check(str_contains($o, '<section class="card" id="versaeumt"><h2>Nicht erledigt <span class="tag err">') && str_contains($o, '<td>' . date('d.m.Y', $gestern) . '</td><td>Kasse zählen</td><td>Empfang</td><td>täglich</td>')
    && !str_contains($o, 'Erledigt je Arbeitsplatz und Zuständigkeit'), 'Verlauf zeigt Versäumtes; die Quote nur der Praxisleitung');
$o = aufruf($dir, '/tasks/verlauf?tage=7', 'erika', '', 'admin');
check(str_contains($o, 'Erledigt je Arbeitsplatz und Zuständigkeit') && str_contains($o, '<td>Empfang</td><td>0 von ') && str_contains($o, '<span class="tag err">0 %</span>'), 'Quote je Arbeitsplatz für die Praxisleitung');
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin'));
$offenGestern = array_values(array_filter($h, fn($x) => $x['marke'] === 'nicht erledigt'));
check(count($offenGestern) === 1 && $offenGestern[0]['zahl'] === 0 && str_starts_with($offenGestern[0]['link'], '/tasks/verlauf') && str_contains($offenGestern[0]['titel'], 'Gestern blieben 2 Aufgaben offen'),
    'Praxisleitung erfährt, was gestern offen blieb: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check(!array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken')), fn($x) => $x['marke'] === 'nicht erledigt'), 'dieser Hinweis nicht für die MFA');

// Löschen
aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-loeschen', 'id' => '1']));
check(!str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), '<li id="a1"') && str_contains(aufruf($dir, '/tasks/verlauf', 'anna', 'abhaken'), '<span class="tag">gelöscht</span>'), 'gelöschte Aufgabe bleibt im Verlauf');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'platz-loeschen', 'id' => '1']));
check(str_contains($o, 'fehler=') && str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'platz-loeschen', 'id' => '2'])), 'ok=platz-weg'), 'Arbeitsplatz nur ohne Aufgaben löschbar');
aufruf($dir, '/tasks/geraete', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'geraet-loeschen', 'id' => '1']));
check(str_contains(aufruf($dir, '/tasks/geraete', 'ben', 'abhaken,geraete'), 'Noch keine Geräte eingetragen.'), 'Gerät gelöscht');

// Bestellung: Melden für alle, Pflege und Bestellen nur mit Recht „bestellen“
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken');
check(str_contains($o, '#CODE=200') && str_contains($o, 'href="/tasks/bestellung" aria-current="page"') && str_contains($o, 'Noch keine Artikel angelegt.') && !str_contains($o, 'Artikel und Lieferanten'), 'Bestellung für die MFA ohne Pflege');
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'lieferant-speichern', 'id' => '0', 'name' => 'X']));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM lieferanten')->fetchColumn() === 0, 'Lieferant anlegen ohne Recht abgelehnt');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'lieferant-speichern', 'id' => '0', 'name' => 'Medizinbedarf <Beispiel>', 'kundennr' => '12345', 'email' => 'bestellung@example.org']));
check(str_contains($o, '#ORT=/tasks/bestellung?ansicht=artikel&ok=lieferant#lieferanten'), 'Lieferant angelegt: ' . substr($o, -100));
aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '0', 'name' => 'Handschuhe Nitril M', 'lieferant' => '1', 'artnr' => '4711', 'einheit' => 'Karton', 'mehrzahl' => 'Kartons', 'mengen' => '2']));
aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '0', 'name' => 'Tupfer steril', 'lieferant' => '1', 'einheit' => 'Packung', 'mehrzahl' => 'Packungen', 'mengen' => '5']));
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen');
check(str_contains($o, 'Medizinbedarf &lt;Beispiel&gt;') && !str_contains($o, '<Beispiel>') && str_contains($o, 'Handschuhe Nitril M') && str_contains($o, '/tasks/bestellung/etiketten?lieferant=1&amp;format=rolle') && !str_contains($o, ' style="'), 'Artikelseite, maskiert, Etikett-Knöpfe, keine Inline-Stile');
// Die Formulare der Artikel liegen als Vorlage im zugeklappten Bereich (bei vielen Artikeln sonst Sekunden Rechenzeit im Browser); der Artikel aus ?a= steht offen da
check(substr_count($o, '<template data-tk-inhalt>') === 2, 'Formulare erst beim Aufklappen');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel&a=2', 'ben', 'abhaken,bestellen');
check(substr_count($o, '<template data-tk-inhalt>') === 1, 'gewählter Artikel ohne Umweg');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '2', 'name' => 'Tupfer steril', 'lieferant' => '1', 'einheit' => 'Packung', 'mehrzahl' => 'Packungen', 'mengen' => '5']));
check(str_contains($o, '#ORT=/tasks/bestellung?ansicht=artikel&') && str_contains($o, 'a=2') && str_ends_with(trim($o), '#artikel-2'), 'nach dem Speichern wieder beim Artikel: ' . substr($o, -100));
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel&a=2', 'ben', 'abhaken,bestellen');
check(preg_match('/id="artikel-2" data-suche="tupfer steril[^"]*" open>/', $o) === 1 && !str_contains($o, 'data-alist-suche'), 'Artikel aufgeklappt; Suche erst bei vielen Artikeln');
check(str_contains(aufruf($dir, '/tasks/bestellung?artikel=2', 'ben', 'abhaken,bestellen'), 'ansicht=artikel&amp;a=2#artikel-2">Artikel ändern</a>') && !str_contains(aufruf($dir, '/tasks/bestellung?artikel=2', 'anna', 'abhaken'), 'Artikel ändern'), '„Artikel ändern“ auf der Seite des Artikels nur mit Recht');
for ($i = 0; $i < 6; $i++) db($dir)->exec("INSERT INTO artikel (name, lieferant) VALUES ('Suchprobe $i', 1)");
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen');
check(str_contains($o, 'data-alist-suche') && substr_count($o, 'data-alist-gruppe') === 1, 'Artikelliste mit Suchfeld');
db($dir)->exec("DELETE FROM artikel WHERE name LIKE 'Suchprobe%'");
$o = aufruf($dir, '/tasks/bestellung?suche=hand', 'anna', 'abhaken');
check(str_contains($o, 'data-suche="handschuhe nitril m 4711 medizinbedarf &lt;beispiel&gt;"') && !str_contains($o, 'Tupfer steril') && str_contains($o, 'data-artikel-suche'), 'Kacheln mit Suche (auch ohne Skript)');
// Melden über die Kachel, doppeltes Melden führt auf die Seite des Artikels
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'melden', 'artikel' => '1', 'art' => 'melden']));
check(str_contains($o, '#ORT=/tasks/bestellung?ok=gemeldet#k1') && (int)db($dir)->query('SELECT menge FROM bestellungen')->fetchColumn() === 2, 'Kachel meldet Standardmenge');
// Lieferant ohne E-Mail-Adresse: Weg zum Formular, nur für Bestellende
db($dir)->exec("UPDATE lieferanten SET email = '' WHERE id = 1");
$o = aufruf($dir, '/tasks/bestellung?ansicht=liste', 'ben', 'abhaken,bestellen');
check(str_contains($o, 'ansicht=artikel&amp;l=1#lieferant-1">E-Mail-Adresse eintragen</a>') && !str_contains(aufruf($dir, '/tasks/bestellung?ansicht=liste', 'anna', 'abhaken'), 'E-Mail-Adresse eintragen'), 'fehlende Adresse: direkt eintragen');
check(str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel&l=1', 'ben', 'abhaken,bestellen'), 'id="lieferant-1" open>'), 'Lieferant aufgeklappt');
check(str_ends_with(trim(aufruf($dir, '/tasks/bestellung?ansicht=artikel&l=1', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'lieferant-speichern', 'id' => '1', 'name' => 'Medizinbedarf <Beispiel>', 'kundennr' => '12345', 'email' => 'bestellung@example.org']))), '&l=1&ok=lieferant#lieferant-1'), 'nach dem Speichern wieder beim Lieferanten');
$o = aufruf($dir, '/tasks/bestellung', 'erika', 'abhaken', 'mitarbeiter', $post(['aktion' => 'melden', 'artikel' => '1', 'art' => 'melden']));
check(preg_match('/#ORT=(\S+)/', $o, $m) === 1 && str_starts_with($m[1], '/tasks/bestellung?artikel=1&fehler=') && (int)db($dir)->query('SELECT menge FROM bestellungen')->fetchColumn() === 2, 'doppelt melden abgelehnt');
$o = aufruf($dir, $m[1], 'erika', 'abhaken');
check(str_contains($o, 'role="alert">„Handschuhe Nitril M“ steht schon auf der Bestellliste') && str_contains($o, 'Steht auf der Bestellliste: 2 Kartons') && str_contains($o, 'gemeldet von Anna Muster') && str_contains($o, 'Mehr bestellen'), 'Seite des Artikels (QR-Ziel) zeigt den Stand');
check(!str_contains(aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken'), 'title="2 Kartons melden"') , 'gemeldete Kachel meldet nicht noch einmal');
// Bestellliste, Druck, Etiketten
$o = aufruf($dir, '/tasks/bestellung?ansicht=liste', 'anna', 'abhaken');
check(str_contains($o, 'Handschuhe Nitril M') && !str_contains($o, 'Als bestellt abhaken') && str_contains($o, 'Bestellen und abhaken darf'), 'Bestellliste ohne Recht nur lesend');
$o = aufruf($dir, '/tasks/bestellung?ansicht=liste', 'ben', 'abhaken,bestellen');
check(str_contains($o, 'Kundennr. 12345') && str_contains($o, 'href="/tasks/bestellung/druck?lieferant=1"') && str_contains($o, 'data-kopieren="text1"') && str_contains($o, 'href="mailto:bestellung@example.org?subject=Bestellung') && str_contains($o, 'Als bestellt abhaken'), 'Bestellliste mit Drucken, Kopieren, E-Mail');
check(str_contains(aufruf($dir, '/tasks/bestellung/druck?lieferant=1', 'anna', 'abhaken'), '#CODE=403'), 'Druck nur für Bestellende');
$o = aufruf($dir, '/tasks/bestellung/druck?lieferant=1', 'ben', 'abhaken,bestellen');
check(str_contains($o, '<h1>Bestellung bei Medizinbedarf &lt;Beispiel&gt;</h1>') && str_contains($o, '<td class="menge">2 Kartons</td><td>Handschuhe Nitril M</td><td class="nr">4711</td>') && str_contains($o, 'Praxis Dr. med. Erika Beispiel'), 'Druckseite');
$o = aufruf($dir, '/tasks/bestellung/etiketten?format=rolle', 'ben', 'abhaken,bestellen');
check(substr_count($o, 'class="tk-etikett"') === 2 && str_contains($o, '/tasks/etikett.css?g=50x25') && str_contains($o, 'Scannen = 2 Kartons bestellen') && str_contains($o, '<svg'), 'Etiketten für den Etikettendrucker (Browser)');
$o = aufruf($dir, '/tasks/bestellung/etiketten?format=gross', 'ben', 'abhaken,bestellen');
check(substr_count($o, 'class="tk-etikett"') === 2 && str_contains($o, 'body class="tk-druck tk-etikettseite gross"') && str_contains($o, '/assets/etikett-gross.css') && str_contains($o, '105 × 48 mm'), 'Etiketten mit großer Schrift (A4-Bogen 105 × 48 mm)');
check(str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen'), 'format=gross') , 'Knopf „Große Schrift“');
// Etikettendrucker der Basis: Größe aus Einrichtung → Drucker, Direktdruck als Knopf
$drucker = ['HTTP_X_UNUSED' => '', 'PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['bon' => '', 'buero' => '', 'etikett' => 'Etiketten', 'etikettformat' => ['groesse' => '50x25', 'dpi' => 203]]))];
$css = aufruf($dir, '/tasks/etikett.css', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker);
check(str_contains($css, '@page { size: 50mm 25mm; margin: 0; }'), 'CSS in der eingestellten Größe');
$o = aufruf($dir, '/tasks/bestellung/etiketten?format=rolle', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker);
check(str_contains($o, 'etikett.css?g=50x25') && str_contains($o, '50 × 25 mm'), 'Browserdruck nennt die Größe');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker);
check(str_contains($o, 'name="aktion" value="etiketten-drucken"') && str_contains($o, 'Direkt auf dem Etikettendrucker (50 × 25 mm)'), 'Knopf für den Direktdruck');
$zweiter = ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['etikett' => 'Etikett-2', 'etikettformat' => ['groesse' => '38x25', 'dpi' => 203], 'mehrere' => ['etikett'], 'alle' => ['etikett' => 'Etiketten']]))];
check(str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $zweiter), 'Direkt auf dem Etikettendrucker „Etikett-2“ (38 × 25 mm)'), 'mehrere Etikettendrucker: Name und Größe dieses PCs');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'etiketten-drucken', 'artikel' => '2']), $drucker);
check(str_contains(urldecode($o), 'Drucker „Etiketten“ ist in Praxisherz nicht eingerichtet'), 'Direktdruck: klare Meldung, wenn die Warteschlange fehlt');
check(!str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen'), 'etiketten-drucken'), 'ohne Etikettendrucker kein Direktdruck');
// Anlegen und Etikett drucken, „2×“ wird je Person gemerkt
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker);
check(str_contains($o, 'Anlegen und Etikett drucken') && str_contains($o, 'Artikel anlegen') && !str_contains($o, 'Neuer Artikel') && str_contains($o, '<input type="checkbox" name="doppelt" value="1"> Etikett 2× drucken'), 'Neuer Artikel: Knopf „Anlegen und Etikett drucken“ und Häkchen 2×');
check(!str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen'), 'Anlegen und Etikett drucken'), 'ohne Etikettendrucker nur „Artikel anlegen“');
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '0', 'name' => 'Spatel Holz', 'lieferant' => '1', 'mengen' => '1', 'drucken' => '1', 'doppelt' => '1']), $drucker);
check(str_contains(urldecode($o), 'Artikel angelegt, das Etikett wurde aber nicht gedruckt') && (int)db($dir)->query("SELECT COUNT(*) FROM artikel WHERE name = 'Spatel Holz' AND aktiv = 1")->fetchColumn() === 1, 'Anlegen und drucken: Artikel bleibt, Druckfehler wird gemeldet');
check(str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker), 'name="doppelt" value="1" checked> Etikett 2×')
    && !str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'carla', 'abhaken,bestellen', 'mitarbeiter', null, $drucker), 'name="doppelt" value="1" checked'), 'Wahl 2× je Person gemerkt');
aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '0', 'name' => 'Spatel Kunststoff', 'lieferant' => '1', 'mengen' => '1']), $drucker);
check(!str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, $drucker), 'name="doppelt" value="1" checked'), 'Haken weg wird ebenfalls gemerkt');
db($dir)->exec("DELETE FROM artikel WHERE name LIKE 'Spatel%'");
check(str_contains(aufruf($dir, '/tasks/bestellung/etiketten?artikel=2', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, ['HTTP_HOST' => 'böse"host']), '#CODE=400'), 'fremder Servername nicht im QR-Code');
check(substr_count(aufruf($dir, '/tasks/bestellung/etiketten?artikel=2', 'ben', 'abhaken,bestellen'), 'class="tk-etikett"') === 1, 'ein einzelnes Etikett');
$h = array_values(array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken,bestellen')), fn($x) => $x['titel'] === '1 Artikel zu bestellen'));
check(count($h) === 1 && $h[0]['zahl'] === 1 && !array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken')), fn($x) => str_contains($x['titel'], 'zu bestellen')), 'Hinweis nur für Bestellende');
$o = aufruf($dir, '/tasks/bestellung?ansicht=liste', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'bestellt', 'lieferant' => '1']));
check(str_contains($o, 'ok=bestellt') && str_contains(aufruf($dir, '/tasks/bestellung?ansicht=bestellt', 'ben', 'abhaken,bestellen'), 'Wieder auf die Bestellliste'), 'als bestellt abgehakt');
$o = aufruf($dir, '/tasks/bestellung?artikel=1', 'anna', 'abhaken');
check(str_contains($o, 'vermutlich noch unterwegs') && str_contains($o, 'name="trotzdem" value="1"') && str_contains($o, 'Trotzdem melden: 2 Kartons'), 'kürzlich bestellt: Rückfrage auf der Artikelseite');

// Gruppen und SSB der Bestellartikel
$o = aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen');
check(str_contains($o, 'id="gruppen"') && str_contains($o, 'value="Medizinbedarf"') && str_contains($o, '<select name="gruppe" data-suchwahl>') && str_contains($o, 'name="ssb" value="1"'), 'Gruppen-Karte und Felder am Artikel');
check(str_contains(aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'gruppe-speichern', 'id' => '0', 'name' => 'Labor'])), 'fehler='), 'Gruppen nur für Bestellende');
check(!str_contains(aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken'), 'data-kgruppe'), 'ohne zugeordnete Gruppe keine Untergruppen');
aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'abhaken,bestellen', 'mitarbeiter', $post(['aktion' => 'artikel-speichern', 'id' => '2', 'name' => 'Tupfer steril', 'lieferant' => '1', 'gruppe' => '2', 'ssb' => '1', 'einheit' => 'Packung', 'mengen' => '5']));
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken');
check(str_contains($o, 'data-kgruppe><h3>Medizinbedarf <small class="muted">1</small></h3>') && str_contains($o, '<h3>Ohne Gruppe') && str_contains($o, 'class="tk-eigen tk-ssb"') && str_contains($o, 'href="/tasks/bestellung?gruppe=2">Medizinbedarf</a>')
    && str_contains($o, 'href="/tasks/bestellung?ssb=1">SSB</a>') && str_contains($o, 'tupfer steril  medizinbedarf &lt;beispiel&gt; medizinbedarf ssb sprechstundenbedarf'), 'Kacheln nach Gruppen mit SSB');
$o = aufruf($dir, '/tasks/bestellung?gruppe=2', 'anna', 'abhaken');
check(str_contains($o, 'Tupfer steril') && !str_contains($o, 'Handschuhe Nitril M') && str_contains($o, 'name="gruppe" value="2"'), 'Filter nach Gruppe');
check(!str_contains(aufruf($dir, '/tasks/bestellung?ssb=1', 'anna', 'abhaken'), 'Handschuhe Nitril M'), 'Filter SSB');

// Vorrat: lesen und nachbestellen alle, pflegen nur mit Recht „vorrat“
$o = aufruf($dir, '/tasks/vorrat', 'anna', 'abhaken');
check(str_contains($o, '#CODE=200') && str_contains($o, 'href="/tasks/vorrat" aria-current="page"><svg') && str_contains($o, '>Notfallkoffer</a>') && str_contains($o, '>Medikamentenvorrat</a>') && str_contains($o, 'Hier ist noch nichts eingetragen.')
    && !str_contains($o, 'Einstellungen</a>') && !str_contains($o, 'vorrat-speichern'), 'Vorrat ohne Recht: nur lesen');
check(str_contains(aufruf($dir, '/tasks/vorrat', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'X'])), 'fehler='), 'Anlegen nur mit Recht');
check(!str_contains(aufruf($dir, '/tasks/vorrat?ansicht=einstellungen', 'anna', 'abhaken'), 'vorrat-einstellungen'), 'Einstellungen nur mit Recht');
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat');
check(str_contains($o, 'Aus der Bestellung übernehmen') && str_contains($o, 'Tupfer steril') && str_contains($o, 'Medizinbedarf &lt;Beispiel&gt; · noch nicht hier') && str_contains($o, 'Einstellungen</a>'), 'Wahl für den ersten Artikel');
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1&ba=0', 'ben', 'vorrat');
check(str_contains($o, 'Artikel ohne Bestellartikel') && str_contains($o, 'name="ablauf"') && str_contains($o, 'Tupfer steril (Medizinbedarf &lt;Beispiel&gt;)</option>'), 'Formular ohne Bestellartikel');
$bald = date('Y-m-d', strtotime('+20 days'));
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'Tupfer <steril>', 'fach' => 'Fach Zugang', 'art' => 'medizinprodukt', 'ssb' => '1', 'menge' => '2 Packungen', 'ablauf' => $bald, 'artikel' => '2']));
check(str_contains($o, '#ORT=/tasks/vorrat?ort=1&ok=vorrat#v1'), 'Artikel angelegt: ' . substr($o, -100));
aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'Adrenalin 1 mg/ml', 'art' => 'medikament', 'ablauf' => date('Y-m-d', strtotime('-3 days'))]));
aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'Guedel-Tubus', 'ablauf' => '']));
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'Falsch', 'ablauf' => 'morgen']));
check(preg_match('/#ORT=(\S+)/', $o, $m) === 1 && str_starts_with($m[1], '/tasks/vorrat?ort=1&neu=1&fehler='), 'falsches Datum: zurück ins Formular');
$o = aufruf($dir, '/tasks/vorrat', 'anna', 'abhaken');
check(str_contains($o, 'Tupfer &lt;steril&gt;') && !str_contains($o, '<steril>') && str_contains($o, '<div class="tk-vk rot"><strong>1</strong>') && str_contains($o, '<div class="tk-vk gelb"><strong>1</strong>') && str_contains($o, 'kein Ablauf')
    && substr_count($o, 'value="vorrat-nachbestellen"') === 2 && str_contains($o, '>abgelaufen</span>') && str_contains($o, 'in 20 Tagen') && str_contains($o, 'Notfallkoffer <span class="n">2</span>') && !str_contains($o, 'ersetzt=1'), 'Liste mit Zustand: ' . strlen($o));
check(strpos($o, 'Adrenalin 1 mg/ml') < strpos($o, 'Tupfer &lt;steril&gt;') && strpos($o, 'Tupfer &lt;steril&gt;') < strpos($o, 'Guedel-Tubus'), 'nach Ablaufdatum sortiert');
check(str_contains($o, 'Vorrat<span class="zaehler">2</span>'), 'Zähler in der Knopfleiste');
// Aufgabe auf „Meine Aufgaben“ und Hinweis im Überblick (nur mit Recht)
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken,vorrat');
check(str_contains($o, 'Vorrat: nachbestellen') && str_contains($o, 'abgelaufen am ') && substr_count($o, 'value="vorrat-nachbestellen"') === 2, 'Aufgabe „Nachbestellen“ auf der Startseite');
check(!str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), 'Vorrat: nachbestellen'), 'ohne Recht keine Aufgabe');
$h = array_values(array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken,vorrat')), fn($x) => $x['titel'] === '1 Artikel im Vorrat abgelaufen'));
check(count($h) === 1 && $h[0]['stufe'] === 'err' && $h[0]['zahl'] === 2 && $h[0]['link'] === '/tasks/vorrat' && str_contains($h[0]['text'], '1 weiterer läuft bald ab'), 'Hinweis Vorrat: ' . json_encode($h));
check(!array_filter(hinweise(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken')), fn($x) => str_contains($x['titel'], 'Vorrat')), 'Hinweis nur mit Recht');
// Nachbestellen darf jede: der verknüpfte Artikel kommt auf die Bestellliste
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'vorrat-nachbestellen', 'id' => '1']));
check(str_contains($o, 'ok=vorrat-liste') && (int)db($dir)->query('SELECT menge FROM bestellungen WHERE artikel = 2 AND bestellt = 0')->fetchColumn() === 5, 'Nachbestellen setzt auf die Bestellliste: ' . substr($o, -80));
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'vorrat-nachbestellen', 'id' => '2'])), 'ok=vorrat-gemerkt'), 'ohne Bestellartikel gemerkt');
$o = aufruf($dir, '/tasks/vorrat', 'ben', 'vorrat');
check(str_contains($o, 'auf der Bestellliste') && str_contains($o, 'nachbestellt am ' . date('d.m.')) && !str_contains($o, 'value="vorrat-nachbestellen"') && str_contains($o, 'class="ib" href="/tasks/vorrat?ort=1&amp;ersetzt=1#formular"')
    && str_contains($o, 'value="vorrat-zurueck"'), 'Stand nach dem Nachbestellen');
// Lange Auswahlfelder: Suche nach Namensschnipseln (tasks.js); die Auswahl des Bestellartikels trägt denselben Suchtext wie die Kacheln
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1&ba=0', 'ben', 'vorrat');
check(str_contains($o, '<select name="artikel" data-suchwahl data-artikel-wahl>') && preg_match('/<option value="2" data-suche="[^"]+" data-name="Tupfer steril" data-ssb="1"/', $o) === 1 && preg_match('/<option value="2" data-suche="[^"]+"/', $o) === 1 && str_contains($o, '<select name="ort" required data-suchwahl>'), 'Vorrat: Auswahlfelder mit Suche');
// Scannen im Vorrat: Feld nur mit Recht; unbekannte Packung → „Artikel hinzufügen“ mit Ablauf, Charge und Kennung; unlesbar → Meldung
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat');
check(str_contains($o, 'name="scan"') && str_contains($o, 'data-scanfeld="senden"') && !str_contains(aufruf($dir, '/tasks/vorrat?ort=1', 'anna', 'abhaken'), 'name="scan"'), 'Scanfeld nur mit Recht');
$code = '010415001234562321SN1␝10AB12C␝17270131';
$o = aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode($code), 'ben', 'vorrat');
check(str_contains($o, 'Gescannt: PZN 01234562 · Ablauf 31.01.2027 · Charge AB12C') && str_contains($o, 'name="code" value="pzn:01234562"') && str_contains($o, 'name="ablauf" value="2027-01-31"')
    && str_contains($o, 'name="charge" value="AB12C"') && str_contains($o, 'Diese Packung ist neu') && str_contains($o, 'name="gescannt" value="1"'), 'Scan: neue Packung vorbelegt');
check(!str_contains(aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode($code), 'anna', 'abhaken'), 'Gescannt'), 'Scan ohne Recht wirkungslos');
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode('010415001234562417270131'), 'ben', 'vorrat'), 'Der Code war nicht lesbar'), 'Scan: unlesbar gemeldet');
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ort' => '1', 'name' => 'Amiodaron 150 mg', 'menge' => '3 Ampullen', 'code' => 'pzn:01234562', 'ablauf' => '2027-01-31', 'charge' => 'AB12C', 'gescannt' => '1']));
check(str_contains($o, 'gescannt=1') && str_contains($o, 'ok=vorrat'), 'nach dem Speichern zurück zum Scanfeld: ' . substr($o, -90));
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1&gescannt=1', 'ben', 'vorrat'), 'data-scanfeld="senden" autofocus'), 'Scanfeld ist bereit für die nächste Packung');
// Dieselbe Packung noch einmal: Hinweis; eine neue Packung desselben Artikels: „Ersetzt“ mit neuem Ablaufdatum, Name und Menge gemerkt
$o = aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode($code), 'ben', 'vorrat');
check(str_contains($o, 'Ersetzt: Amiodaron 150 mg') && str_contains($o, 'ist schon eingetragen') && str_contains($o, 'Als weiteren Artikel hinzufügen'), 'Scan: dieselbe Packung erkannt');
$neuer = '010415001234562321SN2␝10CD34␝17280630';
$o = aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode($neuer), 'ben', 'vorrat');
check(str_contains($o, 'Ersetzt: Amiodaron 150 mg') && str_contains($o, 'value="vorrat-ersetzt"') && str_contains($o, 'name="ablauf" value="2028-06-30"') && str_contains($o, 'name="charge" value="CD34"')
    && str_contains($o, 'kennt Praxisherz schon'), 'Scan: Ersetzt vorbelegt');
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1&scan=' . rawurlencode($neuer), 'ben', 'vorrat');
check(str_contains($o, 'value="vorrat-speichern"') && str_contains($o, 'name="name" value="Amiodaron 150 mg"') && str_contains($o, 'name="menge" value="3 Ampullen"') && !str_contains($o, 'Diese Packung ist neu'), 'Scan: weitere Packung mit Gemerktem');
// „Artikel hinzufügen“ (Entwurf C): Bestellartikel als Kacheln, gewählt per Klick oder QR-Etikett; kurzes Formular mit „Packung scannen“
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1', 'ben', 'vorrat');
check(str_contains($o, 'Aus der Bestellung übernehmen') && str_contains($o, 'href="/tasks/vorrat?ort=1&amp;neu=1&amp;ba=2#formular"') && str_contains($o, 'hier: 1×') && str_contains($o, 'noch nicht hier')
    && str_contains($o, 'data-vneu-suche') && str_contains($o, 'ba=0#formular') && !str_contains($o, 'data-scan-lesen'), 'Artikel hinzufügen: Kacheln der Bestellartikel');
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1&ba=2', 'ben', 'vorrat');
check(str_contains($o, 'class="tk-kachel gew"') && str_contains($o, 'data-scan-lesen="/tasks/vorrat/lesen" data-artikel="2" autofocus') && str_contains($o, 'name="artikel" value="2"')
    && str_contains($o, 'name="name" value="Tupfer steril"') && preg_match('/name="ssb" value="1" checked/', $o) === 1 && str_contains($o, 'In den Lagerort „Notfallkoffer“'), 'Artikel hinzufügen: Formular zum Bestellartikel');
$o = aufruf($dir, '/tasks/vorrat?ort=1&neu=1&scan=' . rawurlencode('https://praxis.example.org/tasks/bestellung?artikel=2'), 'ben', 'vorrat');
check(str_contains($o, 'data-artikel="2"') && !str_contains($o, 'role="alert"'), 'QR-Etikett im Vorrat wählt den Bestellartikel');
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1&scan=' . rawurlencode('https://praxis.example.org/tasks/bestellung?artikel=999'), 'ben', 'vorrat'), 'gibt es nicht mehr'), 'Etikett eines gelöschten Artikels');
// Packung lesen (JSON, schreibt nichts): Ablauf und Charge; Etikett abgelehnt; nur mit Recht und Sitzungsmarke
$lesen = static fn(array $d, string $rechte = 'vorrat', array $kopf = []) => json_decode(explode("\n#CODE", aufruf($dir, '/tasks/vorrat/lesen', 'ben', $rechte, 'mitarbeiter', null, $kopf + ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($d)))[0], true);
$j = $lesen(['code' => $neuer, 'artikel' => 2]);
check(($j['ok'] ?? false) === true && $j['ablauf'] === '2028-06-30' && $j['charge'] === 'CD34' && $j['schluessel'] === 'pzn:01234562' && str_contains($j['text'], 'Ablauf 30.06.2028') && $j['anderer'] === '', 'Packung lesen: ' . json_encode($j));
check(($lesen(['code' => 'https://praxis.example.org/tasks/bestellung?artikel=2'])['ok'] ?? true) === false && ($lesen(['code' => '0104150012345624'])['ok'] ?? true) === false, 'Packung lesen: Etikett und Unlesbares abgelehnt');
check(isset($lesen(['code' => $neuer], 'abhaken')['error']) && isset($lesen(['code' => $neuer], 'vorrat', ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch'])['error']), 'Packung lesen nur mit Recht und Sitzungsmarke');
// Speichern ohne Skript: Ablauf und Charge aus dem Code, zurück zur Wahl; der Bestellartikel bekommt den Packungscode
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ba' => '2', 'artikel' => '2', 'ort' => '1', 'name' => 'Tupfer steril', 'code' => $neuer, 'ablauf' => '', 'menge' => '1 Packung']));
check(str_contains($o, '#ORT=/tasks/vorrat?ort=1&neu=1&ok=vorrat'), 'aus der Kachelwahl zurück zur Wahl: ' . substr($o, -80));
$zeile = db($dir)->query('SELECT ablauf, charge, artikel, code FROM vorrat WHERE aktiv = 1 ORDER BY id DESC LIMIT 1')->fetch();
check($zeile === ['ablauf' => '2028-06-30', 'charge' => 'CD34', 'artikel' => 2, 'code' => 'pzn:01234562'] && db($dir)->query('SELECT code FROM artikel WHERE id = 2')->fetchColumn() === 'pzn:01234562', 'gespeichert mit Code: ' . json_encode($zeile));
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-speichern', 'id' => '0', 'ba' => '2', 'artikel' => '2', 'ort' => '1', 'name' => '', 'code' => ''])), 'neu=1&ba=2&fehler='), 'Fehler: zurück zum Formular des Artikels');
db($dir)->exec('UPDATE artikel SET code = \'\' WHERE id = 2');
db($dir)->exec('UPDATE vorrat SET aktiv = 0 WHERE code = \'pzn:01234562\'');
// Scannen bei „Leer melden“: eigenes Etikett oder Strichcode der Packung setzt die Standardmenge auf die Bestellliste
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken');
check(str_contains($o, 'value="scan-melden"') && str_contains($o, 'data-scan-code') && str_contains($o, 'data-artikel-suche data-scanfeld'), 'Leer melden: Scan-Formular');
$sdb = db($dir);
$sdb->exec('INSERT INTO artikel (name, lieferant, mengen) VALUES (\'Scanartikel Tupfer\', (SELECT id FROM lieferanten WHERE aktiv = 1 ORDER BY id LIMIT 1), \'2\')');
$aid = (int)$sdb->lastInsertId();
unset($sdb);
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'scan-melden', 'code' => 'https://praxis.example.org/tasks/bestellung?artikel=' . $aid]));
check(str_contains($o, 'gescannt=' . $aid) && (int)db($dir)->query('SELECT COUNT(*) FROM bestellungen WHERE bestellt = 0 AND artikel = ' . $aid)->fetchColumn() === 1, 'Etikett gescannt: auf der Bestellliste: ' . substr($o, -90));
$o = aufruf($dir, '/tasks/bestellung?gescannt=' . $aid, 'anna', 'abhaken');
check(str_contains($o, 'Gescannt: „') && str_contains($o, 'auf der Bestellliste.</p>') && str_contains($o, 'autofocus'), 'Rückmeldung nach dem Scannen');
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'scan-melden', 'code' => 'https://praxis.example.org/tasks/bestellung?artikel=' . $aid]));
check(str_contains($o, 'bestellung?artikel=' . $aid) && str_contains($o, 'fehler='), 'zweimal gescannt: Seite des Artikels statt doppelt');
// Warteliste per Skript: JSON an /bestellung/scan, zweiter Scan fragt, „Ja“ legt nach; nur mit Sitzungsmarke
check(str_contains(aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken'), 'data-scan-warte="/tasks/bestellung/scan"'), 'Leer melden: Warteliste vorhanden');
$scan = static fn(array $d, array $kopf = []) => aufruf($dir, '/tasks/bestellung/scan', 'anna', 'abhaken', 'mitarbeiter', null, $kopf + ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($d));
check(str_contains($scan(['code' => 'x'], ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch']), '#CODE=403') && str_contains(aufruf($dir, '/tasks/bestellung/scan', 'anna', 'abhaken'), '#CODE=405'), 'Warteliste: nur POST mit Sitzungsmarke');
$j = json_decode(explode("\n#CODE", $scan(['code' => 'https://praxis.example.org/tasks/bestellung?artikel=' . $aid]))[0], true);
check(($j['stand'] ?? '') === 'doppelt' && ($j['frage'] ?? '') === 'Mehr bestellen?', 'Warteliste: schon auf der Liste → Frage: ' . json_encode($j));
$j = json_decode(explode("\n#CODE", $scan(['artikel' => $aid, 'ja' => true]))[0], true);
check(($j['stand'] ?? '') === 'gemeldet' && (int)db($dir)->query('SELECT menge FROM bestellungen WHERE bestellt = 0 AND artikel = ' . $aid)->fetchColumn() === 4, 'Warteliste: „Ja“ = Standardmenge dazu: ' . json_encode($j));
// Unbekannter Strichcode: ohne Recht an die Person, die bestellt; mit Recht den Artikel wählen, Code merken und melden
$j = json_decode(explode("\n#CODE", $scan(['code' => '-09876544']))[0], true);
check($j['stand'] === 'unbekannt' && $j['waehlen'] === false && str_contains($j['text'], 'Bitte die Person fragen, die bestellt.'), 'Warteliste: unbekannter Code ohne Recht: ' . json_encode($j));
check(str_contains($scan(['code' => '-09876544', 'artikel' => $aid, 'merken' => true]), '#CODE=403') && !str_contains(aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken'), 'data-scan-artikel'), 'Code merken nur mit Recht');
check(str_contains(aufruf($dir, '/tasks/bestellung', 'ben', 'abhaken,bestellen'), '<template data-scan-artikel><select'), 'Auswahl der Artikel für unbekannte Codes');
$scanB = static fn(array $d): array => json_decode(explode("\n#CODE", aufruf($dir, '/tasks/bestellung/scan', 'ben', 'abhaken,bestellen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($d)))[0], true);
$j = $scanB(['code' => '-09876544']);
check($j['stand'] === 'unbekannt' && $j['waehlen'] === true, 'mit Recht: Artikel wählen');
$codeVon = static fn(int $id): string => (string)db($dir)->query('SELECT code FROM artikel WHERE id = ' . $id)->fetchColumn();
$alterCode = $codeVon($aid);
db($dir)->exec("UPDATE artikel SET code = 'gtin:04099999000018' WHERE id = $aid");
$j = $scanB(['code' => '-09876544', 'artikel' => $aid, 'merken' => true]);
check($j['stand'] === 'unbekannt' && $j['waehlen'] === true && str_contains($j['text'], 'schon ein anderer Strichcode') && $codeVon($aid) === 'gtin:04099999000018', 'hinterlegter Code wird nicht ersetzt');
db($dir)->exec("UPDATE artikel SET code = '' WHERE id = $aid");
$j = $scanB(['code' => '-09876544', 'artikel' => $aid, 'merken' => true]);
check($j['stand'] === 'doppelt' && $codeVon($aid) !== '', 'Code gemerkt und danach wie jeder Scan gemeldet: ' . json_encode($j));
check(($scanB(['code' => '-09876544'])['stand'] ?? '') === 'doppelt', 'der nächste Scan kennt den Artikel');
check(($scanB(['code' => '-09876544', 'artikel' => $aid, 'merken' => true])['stand'] ?? '') === 'doppelt', 'zweiter Scan desselben Codes, inzwischen gemerkt: Frage statt Fehler');
db($dir)->exec("UPDATE artikel SET code = '$alterCode' WHERE id = $aid");
check(($scanB(['code' => ''])['stand'] ?? '') === 'fehler', 'nicht lesbar bleibt ein Fehler');
$o = aufruf($dir, '/tasks/bestellung', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'scan-melden', 'code' => '-09876544']));
check(str_contains($o, 'gescannt=0') && str_contains(urldecode($o), 'keinen Bestellartikel'), 'unbekannter Code gemeldet');
db($dir)->exec('UPDATE artikel SET code = \'gtin:04012345000016\' WHERE id = ' . $aid);
$o = aufruf($dir, '/tasks/bestellung?suche=4012345000016', 'anna', 'abhaken');
check(str_contains($o, 'Scanartikel Tupfer') && !str_contains($o, 'data-artikel-suche'), 'ohne Skript: Code in der Suche zeigt die Karte des Artikels');
check(str_contains(aufruf($dir, '/tasks/bestellung?suche=tupfer', 'anna', 'abhaken'), 'data-artikel-suche'), 'gewöhnliche Suche bleibt Suche');
check(str_contains(aufruf($dir, '/tasks/bestellung?ansicht=artikel', 'ben', 'bestellen'), 'name="code" value="gtin:04012345000016"'), 'Strichcode-Feld am Artikel');
db($dir)->exec('DELETE FROM bestellungen WHERE artikel = ' . $aid);
db($dir)->exec('UPDATE artikel SET aktiv = 0 WHERE id = ' . $aid);
// Ersetzt: neues Ablaufdatum
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1&ersetzt=2', 'ben', 'vorrat'), 'Ersetzt: Adrenalin 1 mg/ml'), 'Formular „Ersetzt“');
check(str_contains(aufruf($dir, '/tasks/vorrat?ort=1', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'vorrat-ersetzt', 'id' => '2', 'ablauf' => '2029-01-31'])), 'fehler='), 'Ersetzt nur mit Recht');
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-ersetzt', 'id' => '2', 'ablauf' => '2029-01-31', 'menge' => '5 Ampullen', 'charge' => 'C1']));
check(str_contains($o, '#ORT=/tasks/vorrat?ort=1&ok=vorrat-ersetzt#v2') && db($dir)->query('SELECT ablauf FROM vorrat WHERE id = 2')->fetchColumn() === '2029-01-31', 'Ersetzt gespeichert');
// Prüfliste, Einstellungen, Lagerorte
$o = aufruf($dir, '/tasks/vorrat/druck?ort=1', 'anna', 'abhaken');
check(str_contains($o, '<h1>Prüfliste Notfallkoffer</h1>') && str_contains($o, 'Tupfer &lt;steril&gt; <small>(SSB)</small>') && str_contains($o, 'Charge C1') && !str_contains($o, '<aside'), 'Prüfliste zum Drucken');
$o = aufruf($dir, '/tasks/vorrat?ansicht=einstellungen', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-einstellungen', 'vorlauf' => '3', 'auto' => '1']));
check(str_contains($o, 'ok=vorrat-einst') && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'vorrat_vorlauf'")->fetchColumn() === '3', 'Einstellungen gespeichert');
$o = aufruf($dir, '/tasks/vorrat?ansicht=einstellungen', 'ben', 'vorrat');
check(str_contains($o, 'name="vorlauf" value="3"') && str_contains($o, 'name="auto" value="1" checked') && str_contains($o, 'value="Medikamentenvorrat"') && str_contains($o, 'Lagerort löschen?'), 'Einstellungen und Lagerorte');
aufruf($dir, '/tasks/vorrat?ansicht=einstellungen', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'ort-speichern', 'id' => '0', 'name' => 'Kühlschrank']));
check(str_contains(aufruf($dir, '/tasks/vorrat', 'anna', 'abhaken'), '>Kühlschrank</a>'), 'neuer Lagerort als Reiter');
$o = aufruf($dir, '/tasks/vorrat?ort=1', 'ben', 'vorrat', 'mitarbeiter', $post(['aktion' => 'vorrat-loeschen', 'id' => '3']));
check(str_contains($o, 'ok=vorrat-weg') && (int)db($dir)->query('SELECT aktiv FROM vorrat WHERE id = 3')->fetchColumn() === 0, 'Artikel gelöscht');

// Abläufe: mitgelieferter Grippe-Ablauf (Funktion Impfmanagement = Anna), Assistent, Editor, Rechte
$k = date('Y') . '-12-01' <= date('Y-m-d') ? date('Y') . '-12-01' : ((int)date('Y') - 1) . '-12-01';
$o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken');
check(str_contains($o, 'href="/tasks/ablaeufe" aria-current="page"') && str_contains($o, 'Grippeimpfstoff bestellen') && str_contains($o, 'Schritt 1 von 6') && !str_contains($o, 'Alle Abläufe') && !str_contains($o, ' style="'), 'Übersicht der Abläufe für die MFA');
$o = aufruf($dir, '/tasks/ablaeufe?ablauf=1&lauf=' . $k, 'anna', 'abhaken');
check(str_contains($o, 'Schritt 1 von 6 · Zahl') && str_contains($o, 'name="aktion" value="ablauf-schritt"') && str_contains($o, 'Übernehmen und weiter') && str_contains($o, 'class="aktuell gew"'), 'Assistent am ersten Schritt');
check(!str_contains(aufruf($dir, '/tasks/ablaeufe?ablauf=1', 'ben', 'abhaken,geraete'), 'Schritt 1 von 6 ·'), 'nicht Zuständige sehen den Assistenten nicht');
$o = aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '1', 'lauf' => $k, 'schritt' => '1', 'wert' => '5']));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM ablauf_werte')->fetchColumn() === 0, 'nicht Zuständige können nichts erledigen');
$o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '1', 'lauf' => $k, 'schritt' => '1', 'wert' => 'viel']));
check(str_contains($o, '#ORT=/tasks/ablaeufe?ablauf=1&lauf=' . $k . '&schritt=1&fehler='), 'falsche Zahl: zurück zum Schritt mit Meldung');
$o = aufruf($dir, '/tasks/ablaeufe?ablauf=1&lauf=' . $k . '&schritt=2', 'anna', 'abhaken');
check(str_contains($o, 'Schritt 2 von 6 · Zahl') && str_contains($o, 'Sie können ihn schon jetzt eintragen.') && str_contains($o, 'name="aktion" value="ablauf-schritt"'), 'späteren Schritt schon vorher eintragen');
$o = aufruf($dir, '/tasks/ablaeufe?ablauf=1&lauf=' . $k . '&schritt=3', 'anna', 'abhaken');
check(str_contains($o, 'Für die Rechnung fehlen noch Zahlen'), 'Rechnung vorgezogen ohne ihre Zahlen');
foreach ([['1', '190'], ['2', '93']] as [$sid, $wert]) {
    $o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '1', 'lauf' => $k, 'schritt' => $sid, 'wert' => $wert]));
    check(str_contains($o, '#ORT=/tasks/ablaeufe?ablauf=1&lauf=' . $k . '&schritt=' . ($sid + 1) . '&ok=ab-erledigt'), "Schritt $sid erledigt, weiter zum nächsten");
}
$o = aufruf($dir, '/tasks/ablaeufe?ablauf=1&lauf=' . $k, 'anna', 'abhaken');
check(str_contains($o, 'Schritt 3 von 6 · Rechnung') && str_contains($o, '<span>+10 %</span>') && str_contains($o, '210 Dosen') && str_contains($o, '190 + 10 % = 209 → auf volle 10 aufgerundet: 210') && str_contains($o, 'name="eigen[1]"'), 'Rechnung mit Vorschlägen');
$o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '1', 'lauf' => $k, 'schritt' => '3', 'wahl' => '2']));
check(str_contains($o, 'ok=ab-erledigt') && db($dir)->query('SELECT wert FROM ablauf_werte WHERE schritt = 3')->fetchColumn() == 320, 'Bestellmenge gespeichert (210 + 110)');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), 'id="ablaeufe"'), 'Abläufe auf „Meine Aufgaben“');
// Zurücknehmen: nur der letzte, eigener Schritt
check(str_contains(aufruf($dir, '/tasks/ablaeufe?ablauf=1&lauf=' . $k . '&schritt=3', 'anna', 'abhaken'), 'Schritt zurücknehmen'), 'Zurücknehmen angeboten');
$o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-zurueck', 'ablauf' => '1', 'lauf' => $k, 'schritt' => '3']));
check(str_contains($o, 'ok=ab-zurueck') && (int)db($dir)->query('SELECT COUNT(*) FROM ablauf_werte WHERE schritt = 3')->fetchColumn() === 0, 'Schritt zurückgenommen');
// Pflege nur mit Recht „listen“
$o = aufruf($dir, '/tasks/ablaeufe', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-loeschen', 'id' => '1']));
check(str_contains($o, 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM ablaeufe')->fetchColumn() === 5, 'Löschen ohne Recht abgelehnt');
check(!str_contains(aufruf($dir, '/tasks/ablaeufe?bearbeiten=1', 'anna', 'abhaken'), 'Schritt bearbeiten'), 'Editor ohne Recht nicht');
$o = aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin');
check(str_contains($o, 'Alle Abläufe') && str_contains($o, 'Neuer Ablauf') && str_contains($o, 'role="switch" aria-checked="true"') && str_contains($o, 'data-loeschen="Ablauf mit allen Durchgängen löschen?"') && str_contains($o, 'Mitgelieferte Abläufe'), 'Übersicht für die Praxisleitung');
$o = aufruf($dir, '/tasks/ablaeufe?bearbeiten=1&schritt=3', 'erika', '', 'admin');
check(str_contains($o, 'Schritt bearbeiten') && str_contains($o, 'name="quellen[]" value="1" checked') && str_contains($o, 'value="0; +5 %; +10 %"') && str_contains($o, 'title="Nach oben: Bestellmenge') && !str_contains($o, ' style="'), 'Editor: Schritt mit Rechnung');
$o = aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin', $post(['aktion' => 'ablauf-speichern', 'id' => '0', 'titel' => 'Hygieneschulung', 'ziel' => 'alle', 'intervall' => 'jahr', 'start' => date('Y-m-d')]));
check(str_contains($o, '#ORT=/tasks/ablaeufe?bearbeiten=6&schritt=neu&ok=ab-gespeichert'), 'neuer Ablauf, weiter zum ersten Schritt');
check(str_contains(aufruf($dir, '/tasks/ablaeufe?ablauf=6', 'erika', '', 'admin'), 'bearbeiten=6&amp;schritt=neu">Ersten Schritt anlegen</a>') && str_contains(aufruf($dir, '/tasks/ablaeufe?ablauf=6', 'anna', 'abhaken'), 'noch keine Schritte. Bitte die Praxisleitung fragen.'), 'Ablauf ohne Schritte: ersten anlegen');
$o = aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin', $post(['aktion' => 'ablauf-schritt-speichern', 'ablauf' => '6', 'id' => '0', 'titel' => 'Termin festlegen', 'art' => 'haken', 'faellig_art' => 'sofort']));
check(str_contains($o, 'bearbeiten=6&schritt=54&ok=ab-schritt'), 'Schritt angelegt');
$o = aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin', $post(['aktion' => 'ablauf-aktiv', 'id' => '6', 'an' => '0']));
check(str_contains($o, 'ok=ab-aus') && (int)db($dir)->query('SELECT aktiv FROM ablaeufe WHERE id = 6')->fetchColumn() === 0, 'ausgeschaltet');
check(str_contains(aufruf($dir, '/tasks/ablaeufe?ablauf=6', 'erika', '', 'admin'), '>Einschalten</button>') && str_contains(aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin', $post(['aktion' => 'ablauf-aktiv', 'id' => '6', 'an' => '1', 'von' => 'ablauf'])), '#ORT=/tasks/ablaeufe?ablauf=6&ok=ab-an'), 'am Ablauf wieder einschalten und dort bleiben');
$o = aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin', $post(['aktion' => 'ablauf-loeschen', 'id' => '6']));
check(str_contains($o, 'ok=ab-weg') && (int)db($dir)->query('SELECT COUNT(*) FROM ablaeufe')->fetchColumn() === 5, 'gelöscht');

// Ablauf „bei Bedarf“ mit Patientennummer (EU-Abkommen): starten, abhaken, verwerfen; Nummer nie in Adresse, Hinweisen oder Meldung
$nr = '88214711';
$hinweise = fn() => aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken,geraete');
$vorher = $hinweise();
$o = aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken,geraete');
check(str_contains($o, 'EU-Abkommen (EHIC)') && str_contains($o, 'Neu starten') && str_contains($o, 'name="nummer"') && !str_contains($o, 'Grippeimpfstoff'), '„Neu starten“ ohne offenen Durchgang');
$start = fn(string $n, string $wer = 'ben') => aufruf($dir, '/tasks/ablaeufe', $wer, 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-starten', 'ablauf' => '2', 'nummer' => $n]));
$laeufe = fn(): int => (int)db($dir)->query('SELECT COUNT(*) FROM ablauf_laeufe WHERE ablauf = 2')->fetchColumn();
$o = $start('');
check(str_contains($o, '#ORT=/tasks/ablaeufe?ablauf=2&fehler=') && $laeufe() === 0, 'Patientennummer ist Pflicht');
$o = $start('Max Mustermann');
check(str_contains($o, 'fehler=') && !str_contains($o, 'Mustermann') && $laeufe() === 0, 'kein Name');
$o = $start($nr);
$ek = date('Y-m-d') . '-001';
check(str_contains($o, "#ORT=/tasks/ablaeufe?ablauf=2&lauf=$ek&ok=ab-gestartet") && !str_contains($o, $nr), 'gestartet, Nummer nicht in der Adresse');
$o = $start($nr, 'anna');
check(str_contains($o, 'fehler=') && !str_contains($o, $nr) && $laeufe() === 1, 'je Patient nur ein offener Durchgang');
$o = $start('88214712');
check(str_contains($o, date('Y-m-d') . '-002') && $laeufe() === 2, 'zweiter Durchgang am selben Tag');
$o = aufruf($dir, "/tasks/ablaeufe?ablauf=2&lauf=$ek", 'anna', 'abhaken');
check(str_contains($o, "Patientennr. $nr") && !str_contains($o, '88214712') && str_contains($o, 'Schritt 1 von 9') && str_contains($o, 'Bitte keine Namen eintragen.') && str_contains($o, 'Durchgang verwerfen') && !str_contains($o, 'Letzter Durchgang') && !str_contains($o, ' style="'), 'Assistent mit Nummer');
foreach (['/tasks/', '/tasks/ablaeufe', '/tasks/ablaeufe?ablauf=2'] as $seite) {
    $o = aufruf($dir, $seite, 'ben', 'abhaken,geraete');
    check(str_contains($o, "Patientennr. $nr") && str_contains($o, 'Patientennr. 88214712') && !preg_match('/(href|action|title|aria-label)="[^"]*8821471/', $o), "Nummer in der Liste, nie in einer Adresse: $seite");
}
$h = $hinweise();
check(!str_contains($h, '8821471') && count(hinweise($h)) === count(hinweise($vorher)) + 1 && str_contains($h, '2 Abläufe fällig'), 'Hinweise ohne Nummer');
$o = aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '2', 'lauf' => $ek, 'schritt' => '7', 'text' => 'geprüft']));
check(str_contains($o, "lauf=$ek&schritt=8&ok=ab-erledigt"), 'Schritt abgehakt');
foreach (['2026-1-1', '2026-12-23-1', $ek . 'x', date('Y-m-d'), date('Y-m-d') . '-777', $nr] as $falsch) {
    $o = aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '2', 'lauf' => $falsch, 'schritt' => '7']));
    check(str_contains($o, 'fehler=') && $laeufe() === 2, "falscher Schlüssel „{$falsch}“ abgelehnt");
    $o = aufruf($dir, '/tasks/ablaeufe?ablauf=2&lauf=' . $falsch, 'ben', 'abhaken');
    check(!str_contains($o, 'Schritt 1 von 9 ·') && str_contains($o, 'Offene Durchgänge'), "falscher Schlüssel „{$falsch}“ öffnet keinen anderen Patienten");
}
// Nur Zuständige: auf die Funktion Impfmanagement (Anna) umgestellt, darf Ben weder starten noch verwerfen noch ansehen
db($dir)->exec("UPDATE ablaeufe SET art = 'funktion', ziel = (SELECT ziel FROM ablaeufe WHERE id = 1) WHERE id = 2");
check(str_contains($start('88214713'), 'fehler=') && $laeufe() === 2, 'Starten nur für Zuständige');
$weg = fn(string $wer, string $k) => aufruf($dir, '/tasks/ablaeufe', $wer, 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-verwerfen', 'ablauf' => '2', 'lauf' => $k]));
check(str_contains($weg('ben', $ek), 'fehler=') && $laeufe() === 2, 'Verwerfen nur für Zuständige');
check(!str_contains(aufruf($dir, "/tasks/ablaeufe?ablauf=2&lauf=$ek", 'ben', 'abhaken'), $nr) && !str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), $nr), 'andere sehen die Nummer nicht');
check(str_contains($weg('anna', $ek), '#ORT=/tasks/ablaeufe?ok=ab-verworfen') && $laeufe() === 1 && (int)db($dir)->query('SELECT COUNT(*) FROM ablauf_werte WHERE schritt = 7')->fetchColumn() === 0, 'verworfen');
// Abgeschlossenes verschwindet nach der Frist schon durch die Abfrage der Startseite
db($dir)->exec('UPDATE ablauf_laeufe SET fertig = ' . (time() - 31 * 86400) . ' WHERE ablauf = 2');
$hinweise();
check($laeufe() === 0, 'nach der Frist gelöscht');
$o = aufruf($dir, '/tasks/ablaeufe?bearbeiten=2', 'erika', '', 'admin');
check(str_contains($o, '<option value="bedarf" selected>bei Bedarf') && str_contains($o, 'name="mit_nummer" value="1" checked') && str_contains($o, 'name="loesch_tage"') && str_contains($o, 'data-nur="bedarf"'), 'Editor: bei Bedarf, Nummer, Frist');

// Pflegeheim und Hausbesuch ohne Arzt: alle Abläufe mit denselben Regeln für die Patientennummer
$pnr = '77310815';
$vorher = $hinweise();
$pstart = fn(int $a, string $n) => aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-starten', 'ablauf' => (string)$a, 'nummer' => $n]));
$plaeufe = fn(int $a): int => (int)db($dir)->query("SELECT COUNT(*) FROM ablauf_laeufe WHERE ablauf = $a")->fetchColumn();
$pweg = fn(int $a, string $k) => aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-verwerfen', 'ablauf' => (string)$a, 'lauf' => $k]));
foreach ([3 => ['Pflegeheim: Erstkontakt im Quartal', 15, 'Versicherung und Kooperationsvertrag klären', 'Geriatrisches Basisassessment 03360'],
    4 => ['Pflegeheim: Verlauf im selben Quartal', 13, 'Besuch des Arztes eintragen: 01410, 01413 oder 01415', 'Geriatrischer Betreuungskomplex 03362'],
    5 => ['Hausbesuch durch NäPa, VERAH oder MFA', 10, 'Anordnung des Arztes prüfen', 'EBM, NäPa: 03062, weiterer Patient 03063']] as $a => [$titel, $n, $erster, $spaeter]) {
    $o = $pstart($a, 'Erika Musterfrau');
    check(str_contains($o, 'fehler=') && !str_contains($o, 'Musterfrau') && $plaeufe($a) === 0, "$titel: kein Name");
    $o = $pstart($a, $pnr);
    check(str_contains($o, "#ORT=/tasks/ablaeufe?ablauf=$a&lauf=$ek&ok=ab-gestartet") && !str_contains($o, $pnr) && $plaeufe($a) === 1, "$titel gestartet, Nummer nicht in der Adresse");
    $o = $pstart($a, $pnr);
    check(str_contains($o, 'fehler=') && !str_contains($o, $pnr) && $plaeufe($a) === 1, "$titel: je Patient nur ein offener Durchgang");
    $o = aufruf($dir, "/tasks/ablaeufe?ablauf=$a&lauf=$ek", 'ben', 'abhaken');
    check(str_contains($o, "Patientennr. $pnr") && str_contains($o, "Schritt 1 von $n") && str_contains($o, $erster) && str_contains($o, $spaeter) && !preg_match('/(href|action|title|aria-label)="[^"]*' . $pnr . '/', $o),
        "$titel: Assistent, Nummer nie in einer Adresse");
    $h = $hinweise();
    check(!str_contains($h, $pnr) && count(hinweise($h)) === count(hinweise($vorher)) + 1 && str_contains($h, $titel), "$titel: Hinweise ohne Nummer");
    $o = $pweg($a, $ek);
    check(str_contains($o, 'ok=ab-verworfen') && !str_contains($o, $pnr) && $plaeufe($a) === 0, "$titel: verworfen");
}
// Verlauf: nach dem Abschluss am selben Tag für denselben Patienten neu starten; ein offener Erstkontakt stört nicht
check(str_contains($pstart(3, $pnr), 'ok=ab-gestartet') && str_contains($pstart(4, $pnr), "ablauf=4&lauf=" . date('Y-m-d') . '-002&ok=ab-gestartet'), 'beide Abläufe nebeneinander offen');
foreach (db($dir)->query('SELECT id FROM ablauf_schritte WHERE ablauf = 4 ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN) as $sid)
    aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '4', 'lauf' => date('Y-m-d') . '-002', 'schritt' => (string)$sid]));
check((int)db($dir)->query('SELECT COUNT(*) FROM ablauf_laeufe WHERE ablauf = 4 AND fertig > 0')->fetchColumn() === 1, 'Verlauf abgeschlossen');
$o = $pstart(4, $pnr);
check(str_contains($o, 'lauf=' . date('Y-m-d') . '-003&ok=ab-gestartet') && !str_contains($o, $pnr) && $plaeufe(4) === 2, 'Verlauf beim nächsten Besuch neu gestartet');
// Besuch ohne Arzt: ebenso je Besuch von vorn, auch neben einem offenen Verlauf
check(str_contains($pstart(5, $pnr), 'ablauf=5&lauf=' . date('Y-m-d') . '-002&ok=ab-gestartet'), 'Hausbesuch ohne Arzt neben dem Verlauf offen');
foreach (db($dir)->query('SELECT id FROM ablauf_schritte WHERE ablauf = 5 ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN) as $sid)
    aufruf($dir, '/tasks/ablaeufe', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'ablauf-schritt', 'ablauf' => '5', 'lauf' => date('Y-m-d') . '-002', 'schritt' => (string)$sid]));
check((int)db($dir)->query('SELECT COUNT(*) FROM ablauf_laeufe WHERE ablauf = 5 AND fertig > 0')->fetchColumn() === 1 && str_contains($pstart(5, $pnr), '-003&ok=ab-gestartet') && $plaeufe(5) === 2, 'Hausbesuch ohne Arzt abgeschlossen und beim nächsten Besuch neu gestartet');
db($dir)->exec('DELETE FROM ablauf_laeufe WHERE ablauf IN (3, 4, 5)');

// Haken des Moduls
foreach (['install', 'health', 'update'] as $h) {
    exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(dirname(__DIR__) . "/bin/$h") . ' 2>&1', $aus, $code);
    check($code === 0, "Haken $h: " . implode(' ', $aus));
}
// Zeitfenster, Wochenraster, „Neue Aufgabe“ (Entwurf B, 16.12.2026)
$o = aufruf($dir, '/tasks/', 'erika', '', 'admin');
check(str_contains($o, 'class="ib haupt tk-neu" href="/tasks/aufgabe"') && !str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken'), 'tk-neu'), '„Neue Aufgabe“ im Seitenkopf nur mit Recht „listen“');
check(str_contains(aufruf($dir, '/tasks/raster', 'anna', 'abhaken'), '#CODE=403') && str_contains(aufruf($dir, '/tasks/aufgabe', 'anna', 'abhaken'), '#CODE=403'), 'Wochenraster und Aufgabenformular nur mit Recht');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'id="zeitfenster"') && str_contains($o, 'Vormittag 07:30–12:30 und Nachmittag 14:00–18:00 anlegen') && str_contains($o, 'href="/tasks/raster"'), 'Listen: Zeitfenster und Verweis aufs Wochenraster');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'fenster-vorschlag'])), 'ok=fenster-vorschlag'), 'Vorschlag übernommen');
[$vm, $nm] = array_map('intval', db($dir)->query('SELECT id FROM zeitfenster ORDER BY von')->fetchAll(PDO::FETCH_COLUMN));
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'fenster-speichern', 'id' => (string)$nm, 'name' => 'Nachmittag', 'von' => '14:00', 'bis' => '18:00', 'tage' => ['1', '2', '4', '5']])), 'ok=fenster'), 'Zeitfenster geändert');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'fenster-speichern', 'id' => '0', 'name' => 'Mittag', 'von' => '12:00', 'bis' => '15:00', 'tage' => ['1']])), 'fehler='), 'Überschneidung abgelehnt');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'name="plan[anna][1][' . $nm . ']"') && !str_contains($o, 'name="plan[anna][3][' . $nm . ']"'), 'Wochenplan je Zeitfenster (Mittwoch ohne Nachmittag)');
// Raster des Empfangs (Arbeitsplatz 1)
$o = aufruf($dir, '/tasks/raster?platz=1', 'erika', '', 'admin');
check(str_contains($o, 'data-raster="/tasks/raster/speichern" data-platz="1"') && str_contains($o, 'data-zelle="frei"') && str_contains($o, 'data-zelle="1:' . $vm . '"') && str_contains($o, 'kein Nachmittag')
    && str_contains($o, 'href="/tasks/aufgabe?platz=1&amp;tag=2&amp;fenster=' . $nm . '"') && str_contains($o, 'name="aktion" value="raster-kopieren"') && !str_contains($o, ' style="'), 'Wochenraster: Zellen, Zelle „+“, Übernehmen');
check(str_contains($o, 'href="/tasks/raster" aria-current="page"') || str_contains($o, 'href="/tasks/raster"'), 'Reiter Wochenraster');
// Aufgabe aus einer Zelle anlegen: landet dort, zurück ins Raster
$o = aufruf($dir, '/tasks/aufgabe?platz=1&tag=2&fenster=' . $nm, 'erika', '', 'admin');
check(str_contains($o, 'value="platz:1" selected') && str_contains($o, 'name="einteilen" value="2:' . $nm . '"') && str_contains($o, 'Für Empfang, Di, Nachmittag'), 'Formular aus der Zelle vorbelegt');
$o = aufruf($dir, '/tasks/aufgabe?platz=1&tag=2&fenster=' . $nm, 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Prospekte auffüllen', 'ziel' => 'platz:1', 'intervall' => 'tag', 'wochentage' => ['2'], 'pflicht' => '0', 'einteilen' => '2:' . $nm, 'zurueck' => '/tasks/raster?platz=1']));
$pid = (int)db($dir)->query("SELECT id FROM aufgaben WHERE titel = 'Prospekte auffüllen'")->fetchColumn();
check(str_contains($o, '#ORT=/tasks/raster?platz=1&ok=aufgabe') && db($dir)->query("SELECT wochentag, fenster FROM einteilung WHERE aufgabe = $pid")->fetchAll() === [['wochentag' => 2, 'fenster' => $nm]]
    && (int)db($dir)->query("SELECT pflicht FROM aufgaben WHERE id = $pid")->fetchColumn() === 0, 'Aufgabe angelegt, eingeteilt, optional');
check(str_contains(aufruf($dir, '/tasks/aufgabe', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'X', 'ziel' => 'alle', 'intervall' => 'tag', 'zurueck' => 'https://example.org/'])), '#ORT=/tasks/aufgabe?fehler='), 'Fehler zurück aufs Formular');
check(str_contains(aufruf($dir, '/tasks/aufgabe', 'erika', '', 'admin', $post(['aktion' => 'aufgabe-speichern', 'id' => '0', 'titel' => 'Y', 'ziel' => 'alle', 'intervall' => 'woche', 'zurueck' => 'https://example.org/'])), '#ORT=/tasks/listen?ok=aufgabe'), 'fremdes Rücksprungziel wird nicht benutzt');
// Ziehen im Browser: ganzes Raster als JSON
$raster = static fn(array $d, array $kopf = []) => aufruf($dir, '/tasks/raster/speichern', 'erika', '', 'admin', null, $kopf + ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], json_encode($d));
$kasse = (int)db($dir)->query("SELECT id FROM aufgaben WHERE titel = 'Kasse zählen'")->fetchColumn();
check(str_contains($raster(['platz' => 1, 'zeilen' => []], ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch']), '#CODE=403') && str_contains(aufruf($dir, '/tasks/raster/speichern', 'anna', 'abhaken', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)], '{}'), '#CODE=403'), 'Raster speichern nur mit Recht und Sitzungsmarke');
$o = $raster(['platz' => 1, 'zeilen' => [[$kasse, 1, $nm], [$pid, 1, $nm], [$kasse, 3, $vm]]]);
check(str_contains($o, '{"ok":true}') && (int)db($dir)->query("SELECT pos FROM einteilung WHERE aufgabe = $pid AND wochentag = 1")->fetchColumn() === 2 && db($dir)->query("SELECT wochentage FROM aufgaben WHERE id = $kasse")->fetchColumn() === '13', 'Raster gespeichert');
check(str_contains($raster(['platz' => 1, 'zeilen' => [[$kasse, 3, $nm]]]), '#CODE=400'), 'Zeitfenster am falschen Tag abgelehnt');
// Pflicht umschalten und Tag übernehmen
check(str_contains(aufruf($dir, '/tasks/raster?platz=1', 'erika', '', 'admin', $post(['aktion' => 'pflicht', 'id' => (string)$pid])), 'ok=pflicht') && (int)db($dir)->query("SELECT pflicht FROM aufgaben WHERE id = $pid")->fetchColumn() === 1, 'Pflicht umgeschaltet');
check(str_contains(aufruf($dir, '/tasks/raster?platz=1', 'erika', '', 'admin', $post(['aktion' => 'raster-kopieren', 'platz' => '1', 'von' => '1', 'fenster' => '-1', 'nach' => ['2', '3']])), 'ok=raster-kopiert-teils')
    && (int)db($dir)->query("SELECT COUNT(*) FROM einteilung WHERE aufgabe = $kasse")->fetchColumn() === 2, 'Montag auf Dienstag und Mittwoch übernommen (Mittwoch ohne Nachmittag)');
// Meine Aufgaben mit Zeitfenstern: Wahl je Zeitfenster
$o = aufruf($dir, "/tasks/", "anna", "abhaken", "mitarbeiter", $post(["aktion" => "platz", "platz" => "1", "fenster" => (string)$vm])); check(str_contains($o, "ok=platz"), "Arbeitsplatz für ein Zeitfenster gewählt: " . substr($o, -300));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '#CODE=200') && (!db($dir)->query('SELECT 1 FROM zeitfenster WHERE tage LIKE \'%' . date('N') . '%\'')->fetchColumn() || str_contains($o, 'class="tk-fensterwahl"')), 'Startseite mit Wahl je Zeitfenster');
exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/setup-overview'), $u);
check(count(json_decode(implode('', $u), true)['items'] ?? []) === 3, 'Einrichtungs-Überblick als JSON');
// Bereiche aus der Basis (Einrichtung → Arbeitsplätze, Wunsch des Nutzers 21.12.2026): Liste übernehmen, eigene Pflege entfällt, PC schlägt vor
$ids = array_column(db($dir)->query('SELECT id, name FROM plaetze WHERE aktiv = 1 ORDER BY pos, id')->fetchAll(), 'id', 'name');
$liste = array_map(fn($n) => ['id' => (int)$ids[$n], 'name' => $n, 'farbe' => 0], array_keys($ids));
$basisKopf = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['id' => str_repeat('c', 16), 'name' => 'PC-Telefon', 'online' => true, 'bereich' => (int)$ids['Telefon'],
    'bereiche' => $liste, 'bereiche_uebernommen' => true]))];
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', null, $basisKopf);
check(str_contains($o, 'href="/hilfe/arbeitsplatz?ansicht=bereiche"') && !str_contains($o, 'Neuer Arbeitsplatz, z. B.') && !str_contains($o, 'id="pc-bereich"') && !str_contains($o, 'value="pc-bereich"'), 'Einstellungen: Arbeitsplätze nur noch als Verweis auf die Basis');
// Thema „Wer macht was“: drei Teile mit ihren bisherigen Kennungen, danach Zeitfenster und Benachrichtigung; nach dem Speichern wieder beim Teil
check(preg_match('~<div data-einst><section class="card" id="aufgaben".*</section><section class="einst-thema" id="g-wer" data-titel="Wer macht was" data-symbol="team"><details class="fold" id="arbeitsplaetze".*<details class="fold" id="funktionen".*<details class="fold" id="wochenplan".*</details></section><details class="fold" id="zeitfenster".*<details class="fold" id="benachrichtigung"~s', $o) === 1, 'Einstellungen nach Themen');
check(str_contains(aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'plan-speichern', 'plan' => []])), '#ORT=/tasks/listen?ok=plan#wochenplan'), 'Wochenplan: nach dem Speichern wieder dort');
$leerKopf = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['bereiche' => [], 'bereiche_uebernommen' => true]))];
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin', $post(['aktion' => 'platz-speichern', 'id' => '0', 'name' => 'Neu']), $basisKopf);
check(str_contains(urldecode($o), 'Einrichtung → Arbeitsplätze') && (int)db($dir)->query("SELECT COUNT(*) FROM plaetze WHERE name = 'Neu'")->fetchColumn() === 0, 'eigenes Anlegen abgelehnt: ' . substr($o, -200));
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', null, $basisKopf);
check(str_contains($o, 'class="tk-vorschlag"') && str_contains($o, 'Heute Telefon') && !str_contains($o, 'laut PC'), 'PC schlägt den Bereich vor, bestimmt ihn aber nicht');
aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'platz', 'platz' => (string)$ids['Telefon']]), $basisKopf);
check(!str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', null, $basisKopf), 'class="tk-vorschlag"'), 'nach dem Klick kein Vorschlag mehr');
$weniger = array_values(array_filter($liste, fn($b) => $b['name'] !== 'Telefon'));
$kopf2 = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['bereiche' => $weniger, 'bereiche_uebernommen' => true]))];
aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', null, $kopf2);
check((int)db($dir)->query('SELECT aktiv FROM plaetze WHERE id = ' . (int)$ids['Telefon'])->fetchColumn() === 0, 'in der Basis gelöschter Bereich ist hier nicht mehr aktiv');
$aktive = array_column(db($dir)->query('SELECT id FROM plaetze WHERE aktiv = 1')->fetchAll(), 'id');
db($dir)->exec('UPDATE plaetze SET aktiv = 0');
foreach (['/tasks/', '/tasks/team', '/tasks/raster', '/tasks/listen'] as $s) {
    check(str_contains(aufruf($dir, $s, 'erika', '', 'admin', null, $leerKopf), 'href="/hilfe/arbeitsplatz?ansicht=bereiche">Arbeitsplätze anlegen</a>'), "$s ohne Arbeitsplätze: anlegen");
}
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', null, $leerKopf), 'Bitte den Admin fragen.'), 'ohne Recht: den Admin fragen');
if ($aktive) db($dir)->exec('UPDATE plaetze SET aktiv = 1 WHERE id IN (' . implode(',', array_map('intval', $aktive)) . ')');

// Morgenübersicht: Aufgaben einer Person, die heute fehlt, melden und für heute übernehmen
$pdo = db($dir);
$pdo->exec("INSERT INTO funktionen (name) VALUES ('Sterilisation')");
$fid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO funktion_personen (funktion, login) VALUES (?, ?)')->execute([$fid, 'anna']);
$pdo->prepare("INSERT INTO aufgaben (titel, art, ziel, intervall, wochentage, erstellt) VALUES ('Charge freigeben', 'funktion', ?, 'tag', '1234567', ?)")->execute([$fid, time()]);
$aid = (int)$pdo->lastInsertId();
$kopf3 = static fn(bool $weg): array => ['PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(array_map(fn($p) => $p['l'] === 'anna' && $weg ? $p + ['x' => true] : $p, PERSONEN)))];
$frage = static fn(string $wer, bool $weg): array => $voll(aufruf($dir, '/tasks/hinweise', $wer, 'abhaken', 'mitarbeiter', null, $kopf3($weg)));
check(!isset($frage('ben', false)['uebernehmen']), 'niemand fehlt: nichts zu übernehmen');
$u = $frage('ben', true)['uebernehmen'] ?? [];
check(count($u) === 1 && $u[0]['login'] === 'anna' && $u[0]['zahl'] >= 1 && $u[0]['link'] === '/tasks/#uebernehmen-anna' && !str_contains(json_encode($u), 'Charge'), 'offene Aufgaben von Anna nur als Zahl: ' . json_encode($u, JSON_UNESCAPED_UNICODE));
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', null, $kopf3(true));
check(str_contains($o, 'id="uebernehmen-anna"') && str_contains($o, 'Anna Muster fehlt heute') && str_contains($o, 'Charge freigeben'), 'Karte zum Übernehmen');
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'uebernehmen', 'aufgaben' => [(string)$aid, '99999']]), $kopf3(true));
check(str_contains($o, 'ok=uebernommen') && $pdo->query('SELECT login FROM uebernahme')->fetchAll(PDO::FETCH_COLUMN) === ['ben'], 'nur wirklich Offenes übernommen');
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', null, $kopf3(true));
check(str_contains($o, 'Charge freigeben') && !str_contains(explode('</form>', explode('id="uebernehmen-anna"', $o)[1] ?? '')[0], 'Charge freigeben'), 'steht jetzt bei den eigenen Aufgaben');
$o = aufruf($dir, '/tasks/', 'ben', 'abhaken', 'mitarbeiter', $post(['aktion' => 'uebernehmen', 'aufgaben' => [(string)$aid]]), $kopf3(true));
check(str_contains($o, 'ok=uebernommen-nichts'), 'zweimal geht nicht');
// Fehlt danach auch Ben, geht die übernommene Aufgabe an Carla weiter; je abwesender Person ein eigenes Sprungziel
$pdo->exec("INSERT INTO funktionen (name) VALUES ('Kaffeemaschine')");      // eigene Aufgabe von Ben an jedem Wochentag
$fid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO funktion_personen (funktion, login) VALUES (?, ?)')->execute([$fid, 'ben']);
$pdo->prepare("INSERT INTO aufgaben (titel, art, ziel, intervall, wochentage, erstellt) VALUES ('Entkalken', 'funktion', ?, 'tag', '1234567', ?)")->execute([$fid, time()]);
$beide = ['PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(array_map(fn($p) => in_array($p['l'], ['anna', 'ben'], true) ? $p + ['x' => true] : $p, PERSONEN)))];
$u = $voll(aufruf($dir, '/tasks/hinweise', 'carla', 'abhaken', 'mitarbeiter', null, $beide))['uebernehmen'] ?? [];
check(in_array('/tasks/#uebernehmen-ben', array_column($u, 'link'), true) && count(array_unique(array_column($u, 'link'))) === count($u), 'eigener Link je Person: ' . json_encode($u));
$o = aufruf($dir, '/tasks/', 'carla', 'abhaken', 'mitarbeiter', $post(['aktion' => 'uebernehmen', 'aufgaben' => [(string)$aid]]), $beide);
check(str_contains($o, 'ok=uebernommen') && !str_contains($o, 'uebernommen-nichts') && $pdo->query('SELECT login FROM uebernahme WHERE aufgabe = ' . $aid)->fetchAll(PDO::FETCH_COLUMN) === ['carla'], 'erneut übernommen');
// Fristen der Übersicht = Fristen des täglichen Aufräumens
$php = static function (string $datei, string $arg = '') use ($dir): string {
    putenv("PRAXISHERZ_DATEN=$dir/daten"); putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
    return (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(dirname(__DIR__) . '/lib/' . $datei) . ' ' . $arg);
};
$a = array_column(json_decode($php('ueberblick.php'), true)['auskunft']['fristen'] ?? [], 'nach', 'was');
check(str_starts_with($a['Abgehakte Aufgaben und Messwerte'], '3 Jahren') && str_starts_with($a['Arbeitsplatzwahl je Tag'], '400 Tagen') && $a['Gerätebuch mit Wartungen und Dokumenten'] === '', 'Löschfristen: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
$pdo->prepare("INSERT INTO erledigt (aufgabe, periode, login, name, kuerzel, zeit) VALUES (?, ?, ?, ?, '', ?), (?, ?, ?, ?, '', ?)")->execute([$aid, 'alt', 'ben', 'Ben', time() - 1099 * 86400, $aid, 'neu', 'ben', 'Ben', time() - 1097 * 86400]);
$pdo->prepare('INSERT INTO wahl (login, datum, platz) VALUES (?, ?, 1), (?, ?, 1)')->execute(['ben', date('Y-m-d', time() - 402 * 86400), 'ben', date('Y-m-d', time() - 398 * 86400)]);
check(is_file("$dir/daten/aufgeraeumt") && str_contains($php('haken.php', 'update'), 'bereit'), 'Haken update');
$alt = static fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM erledigt WHERE periode = 'alt'")->fetchColumn();
aufruf($dir, '/tasks/hinweise', 'carla', 'abhaken');
check($alt() === 1, 'ein Update löscht nichts, und aufgeräumt wird nur einmal am Tag');
touch("$dir/daten/aufgeraeumt", time() - 86400);
aufruf($dir, '/tasks/hinweise', 'carla', 'abhaken');
check($pdo->query("SELECT periode FROM erledigt WHERE periode IN ('alt', 'neu')")->fetchAll(PDO::FETCH_COLUMN) === ['neu'] && (int)$pdo->query("SELECT COUNT(*) FROM wahl WHERE datum < '" . date('Y-m-d', time() - 300 * 86400) . "'")->fetchColumn() === 1, 'die tägliche Abfrage löscht nach genau diesen Fristen');

// ---- Praxis zu: keine Aufgaben, kein Hinweis, keine Zahl (Wunsch des Nutzers 23.12.2026) ----
$zahl = fn(string $o): int => array_sum(array_column(hinweise($o), 'zahl'));
$vorher = $zahl(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin'));
check($vorher > 0, 'an einem Praxistag gibt es Hinweise');
$heute = date('Y-m-d');
$wann = fn(int $n): string => date('Y-m-d', (int)strtotime("$heute 12:00 $n days"));
$zu = function (?array $tage) use ($dir, $wann): void {
    if (!is_dir("$dir/verbindungen")) mkdir("$dir/verbindungen");
    file_put_contents("$dir/verbindungen/tasks.json", json_encode(['zeiten' => ['format' => 1, 'zu' => $tage === null ? null : ['von' => $wann(-370), 'bis' => $wann(400), 'tage' => $tage]]]));
};
db($dir)->prepare("INSERT INTO ablaeufe (titel, art, intervall, start, erstellt) VALUES ('Jahresputz', 'alle', 'jahr', ?, 0)")->execute([$heute]);
db($dir)->exec("INSERT INTO ablauf_schritte (ablauf, titel, art) SELECT MAX(id), 'Termin festlegen', 'haken' FROM ablaeufe");
$zeile = fn(): string => explode('</li>', explode('Jahresputz', explode('Meine Abläufe', aufruf($dir, '/tasks/ablaeufe', 'erika', '', 'admin'))[1] ?? '')[1] ?? '')[0];
check(str_contains($zeile(), '>fällig<'), 'an einem Praxistag ist der Ablauf fällig: ' . $zeile());
$zu([$heute, $wann(1)]);
$o = aufruf($dir, '/tasks/', 'erika', '', 'admin');
check(str_contains($o, '<h2>Heute ist die Praxis zu</h2>') && str_contains($o, 'Weiter geht es am ') && str_contains($o, date('d.m.', (int)strtotime($wann(2)))) && !str_contains($o, 'value="abhaken"') && !str_contains($o, 'Heute bin ich'), 'Mein Tag: kurzer Satz statt Aufgaben');
check(!str_contains(explode('</header>', $o)[0], 'class="zaehler"'), 'keine Zahl in der Knopfleiste');
check(hinweise(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin')) === [], 'kein Hinweis, keine Zahl am Menü');
$t = json_decode(trim(explode("\n#CODE", aufruf($dir, '/tasks/hinweise?team=1', 'erika', '', 'admin'))[0]), true);
check(($t['team'] ?? null) === [] && !isset($t['uebernehmen']), '„Team heute“ ohne Aufgaben');
$o = aufruf($dir, '/tasks/team', 'erika', '', 'admin');
check(str_contains($o, 'Heute ist die Praxis zu') && str_contains($o, 'id="pinnwand"') && !str_contains($o, 'value="abhaken"'), 'Team-Tafel: nur die Pinnwand');
check(str_contains($zeile(), '>Praxis zu<') && !str_contains($zeile(), 'fällig'), 'Abläufe: an einem Schließtag nichts fällig: ' . $zeile());
$n = 1;
while (date('N', (int)strtotime($wann($n))) > 5) $n++;      // der nächste Wochentag von Montag bis Freitag: Samstag und Sonntag zeigt das Raster nicht
$zu(array_map(fn(int $w): string => $wann(7 * $w + $n), range(0, 9)));
$o = aufruf($dir, '/tasks/raster?platz=1', 'erika', '', 'admin');
check(substr_count($o, '>Praxis zu</small>') === 1, 'Wochenraster: Wochentag ohne Sprechzeit steht im Kopf');
check(str_contains(aufruf($dir, '/tasks/aufgabe', 'erika', '', 'admin'), 'nur bei einer Sonderöffnung.</small>'), 'ebenso im Formular der Aufgabe');
db($dir)->exec("DELETE FROM ablauf_schritte WHERE titel = 'Termin festlegen'");
db($dir)->exec("DELETE FROM ablaeufe WHERE titel = 'Jahresputz'");
$zu(null);
check($zahl(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin')) === $vorher && !str_contains(aufruf($dir, '/tasks/', 'erika', '', 'admin'), 'Praxis zu'), 'ohne eingetragene Sprechzeiten wie bisher');
unlink("$dir/verbindungen/tasks.json");
check($zahl(aufruf($dir, '/tasks/hinweise', 'erika', '', 'admin')) === $vorher, 'ohne Paket der Basis wie bisher');
// Aufträge und Nachrichten im Team: schreiben im Modul und direkt von der Startseite der Basis (JSON mit eigener Marke)
$auftraege = static fn(string $o): array => json_decode(trim(explode("\n#CODE", $o)[0]), true)['auftraege'] ?? [];
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, 'Aufträge und Nachrichten') && str_contains($o, '<option value="p:ben">Ben Beispiel</option>') && str_contains($o, 'Bitte keine Patientennamen'), 'Karte mit Eingabe für jede Person mit Zugang');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'auftrag-neu', 'text' => 'Toner <bestellen>', 'an' => 'p:ben', 'bis' => date('Y-m-d')]));
check(str_contains($o, '#ORT=/tasks/?ok=auftrag#auftraege'), 'Auftrag im Modul angelegt');
$h = aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken');
$a = $auftraege($h);
check(count($a['fuer'] ?? []) === 1 && $a['fuer'][0]['text'] === 'Toner <bestellen>' && $a['fuer'][0]['klein'] === 'bis heute · von Anna Muster' && $a['ziel'] === '/tasks/auftrag', 'Feld für die Startseite');
$s = array_values(array_filter(hinweise($h), fn($x) => !empty($x['auftraege'])));
check(count($s) === 1 && $s[0]['zahl'] === 1 && $s[0]['stufe'] === 'warn' && !str_contains(json_encode($s), 'Toner'), 'Sammelhinweis ohne Wortlaut für den Zähler');
$senden = static fn(string $wer, array $d, string $marke) => aufruf($dir, '/tasks/auftrag', $wer, 'abhaken', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_AUFTRAG' => $marke], json_encode($d));
check(str_contains($senden('ben', ['art' => 'erledigt', 'id' => $a['fuer'][0]['id']], str_repeat('0', 64)), '#CODE=403'), 'ohne gültige Marke nichts');
check(str_contains(aufruf($dir, '/tasks/auftrag', 'ben', 'abhaken'), '#CODE=405') && str_contains(aufruf($dir, '/tasks/auftrag', 'ben', '', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_AUFTRAG' => $a['marke']], '{}'), '#CODE=403'), 'nur POST, nur mit Recht');
$o = $senden('ben', ['art' => 'erledigt', 'id' => $a['fuer'][0]['id']], $a['marke']);
check(str_contains($o, '#CODE=200') && $auftraege($o)['fuer'] === [] && str_contains($o, 'Auftrag erledigt.'), 'abgehakt: ' . $o);
$von = $auftraege(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken'))['von'];
check(count($von) === 1 && !$von[0]['offen'] && str_contains($von[0]['klein'], 'erledigt von Ben Beispiel'), 'Anna sieht es');
check(count($auftraege($senden('ben', ['art' => 'zurueck', 'id' => $a['fuer'][0]['id']], $a['marke']))['fuer']) === 1, 'Rückgängig von der Startseite');
$o = $senden('ben', ['art' => 'neu', 'text' => 'Teamsitzung um 13 Uhr', 'an' => 'alle', 'bis' => ''], $a['marke']);
check(str_contains($o, 'Nachricht verschickt.') && str_contains($auftraege($o)['von'][0]['klein'], 'noch nicht gelesen von: Anna Muster, Dr. med. Erika Beispiel'), 'Nachricht an alle: ' . $o);
check(str_contains($senden('ben', ['art' => 'neu', 'text' => '', 'an' => 'alle'], $a['marke']), '#CODE=422') && str_contains($senden('ben', ['art' => 'neu', 'text' => 'x'], $a['marke']), 'Bitte wählen, für wen'), 'Fehler im Klartext');
$id = $auftraege(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken'))['fuer'][0]['id'];
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'auftrag-erledigt', 'id' => (string)$id]));
check(str_contains($o, "#ORT=/tasks/?fertig=$id&ok=auftrag-erledigt#auftraege"), 'Gelesen im Modul: ' . $o);
$o = aufruf($dir, "/tasks/?fertig=$id&ok=auftrag-erledigt", 'anna', 'abhaken');
check(str_contains($o, 'class="rueck"') && str_contains($o, 'Als gelesen vermerkt.') && str_contains($o, 'value="auftrag-zurueck"'), 'mit „Rückgängig“');
aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'auftrag-zurueck', 'id' => (string)$id]));
check(count($auftraege(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken'))['fuer']) === 1, 'wieder offen');
check(str_contains(urldecode(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'auftrag-weg', 'id' => (string)$id]))), 'Zurückziehen kann nur'), 'fremdes nicht zurückziehen');
$zu([date('Y-m-d')]);
$o = aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken');
check(hinweise($o) === [] && $auftraege($o)['fuer'] === [], 'Praxis zu: keine Aufträge');
$zu(null);
echo "tasks seiten: in Ordnung\n";
