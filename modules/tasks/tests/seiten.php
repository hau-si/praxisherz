<?php
declare(strict_types=1);
// Modul tasks: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tasks-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['abhaken']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['abhaken', 'geraete']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Ärzte'], 'a' => true, 'r' => []]];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = []): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null ? 'POST' : 'GET', 'KIENZLE_PFAD' => '/tasks', 'KIENZLE_BENUTZER' => $wer,
        'KIENZLE_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'KIENZLE_ROLLE' => $rolle,
        'KIENZLE_RECHTE' => $rechte, 'KIENZLE_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'kienzle.example.org', 'KIENZLE_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'KIENZLE_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))] + $kopf;
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["tk_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['KIENZLE_DATEN' => "$dir/daten", 'KIENZLE_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/tasks.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function hinweise(string $o): array { return json_decode(trim(explode("\n#CODE", $o)[0]), true)['hinweise'] ?? []; }
$post = static fn(array $d) => $d + ['kienzle-csrf' => str_repeat('b', 64)];

// Zugang und Knopfleiste
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '#CODE=200') && str_contains($o, '<aside class="side">') && str_contains($o, '<p class="eyebrow">Tasks</p><h1>Meine Aufgaben</h1>') && str_contains($o, 'Heute bin ich:'), 'Startseite im Rahmen');
check(str_contains($o, 'href="/tasks/" aria-current="page"><svg') && str_contains($o, 'href="/tasks/team"') && str_contains($o, 'href="/tasks/geraete"') && str_contains($o, 'href="/tasks/verlauf"')
    && !str_contains($o, 'href="/tasks/listen"'), 'Knopfleiste mit Symbolen, ohne „Listen“ für die MFA');
check(str_contains($o, 'Bitte oben den Arbeitsplatz für heute wählen'), 'Hinweis ohne Arbeitsplatz');
check(str_contains(aufruf($dir, '/tasks/', 'anna', ''), '#CODE=403'), 'ohne Recht kein Zugang');
check(str_contains(aufruf($dir, '/tasks/listen', 'anna', 'abhaken'), '#CODE=403'), '„Listen“ nur mit Recht');
check(str_contains(aufruf($dir, '/tasks/gibtsnicht', 'anna', 'abhaken'), '#CODE=404'), 'unbekannte Seite');
$o = aufruf($dir, '/tasks/listen', 'erika', '', 'admin');
check(str_contains($o, 'href="/tasks/listen" aria-current="page"') && str_contains($o, 'Neue Aufgabe') && str_contains($o, 'Wochenplan der Arbeitsplätze') && str_contains($o, 'name="plan[anna][1]"')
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
check(str_contains($o, 'Impfstoffbestand zählen') && !str_contains($o, 'Kühlschrank') && str_contains($o, 'Meine Funktionen:'), 'ohne Arbeitsplatz nur die Funktion');
check(str_contains(aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'platz', 'platz' => '2'])), '#ORT=/tasks/?ok=platz'), 'Arbeitsplatz gewählt');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, 'Kühlschrank-Temperatur') && !str_contains($o, 'Kasse zählen') && str_contains($o, 'Labor · täglich · morgens') && str_contains($o, 'href="/qm/dokument/7"') && str_contains($o, 'Wahl zurücknehmen')
    && str_contains($o, '0 von 2 Aufgaben'), 'Aufgaben des gewählten Arbeitsplatzes');
check(str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), 'laut Wochenplan') && str_contains(aufruf($dir, '/tasks/', 'ben', 'abhaken'), 'Kasse zählen'), 'Arbeitsplatz aus dem Wochenplan');
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken', 'mitarbeiter', $post(['aktion' => 'abhaken', 'aufgabe' => '1']));
check(str_contains($o, '#ORT=/tasks/#a1'), 'nach dem Abhaken zurück zur Zeile: ' . substr($o, -60));
$o = aufruf($dir, '/tasks/', 'anna', 'abhaken');
check(str_contains($o, '<li id="a1" class="fertig">') && str_contains($o, 'aria-pressed="true"') && str_contains($o, '>AM ' . date('H:')) && str_contains($o, '1 von 2 Aufgaben'), 'abgehakt mit Kürzel und Uhrzeit');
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
check(str_contains(aufruf($dir, '/tasks/geraete?geraet=1', 'ben', 'abhaken,geraete'), 'Wartung eintragen') && !str_contains(aufruf($dir, '/tasks/geraete?geraet=1', 'anna', 'abhaken'), 'Wartung eintragen'), 'Geräteseite');
$o = aufruf($dir, '/tasks/geraete?geraet=1', 'ben', 'abhaken,geraete', 'mitarbeiter', $post(['aktion' => 'wartung', 'id' => '1', 'datum' => date('Y-m-d'), 'notiz' => 'ohne Befund']));
check(str_contains($o, '#ORT=/tasks/geraete?geraet=1&ok=wartung') && db($dir)->query('SELECT naechste FROM geraete')->fetchColumn() === date('Y-m-d', strtotime('+12 months')), 'Wartung eingetragen');

// Verlauf und Hinweise für die Startseite der Basis
$o = aufruf($dir, '/tasks/verlauf', 'anna', 'abhaken');
check(str_contains($o, 'Kühlschrank-Temperatur') && str_contains($o, 'Anna Muster') && str_contains($o, 'ohne Befund') && str_contains($o, 'Sterilisator'), 'Verlauf');
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'anna', 'abhaken'));
check(count($h) === 1 && $h[0] === ['titel' => 'Meine Aufgaben', 'text' => 'Labor · 1 von 2 erledigt', 'marke' => '1 offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => '/tasks/'], 'Hinweise Anna: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
db($dir)->exec("UPDATE geraete SET naechste = '$alt'");
$h = hinweise(aufruf($dir, '/tasks/hinweise', 'ben', 'abhaken,geraete'));
check(count($h) === 2 && $h[1]['stufe'] === 'err' && $h[1]['zahl'] === 1 && $h[1]['link'] === '/tasks/geraete' && str_contains($h[1]['text'], '1 Gerät'), 'Hinweise Ben mit Gerät: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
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

// Versäumtes: Aufgaben, die es gestern schon gab und die niemand abgehakt hat
$gestern = strtotime('yesterday 12:00');
db($dir)->exec('UPDATE aufgaben SET erstellt = ' . ($gestern - 5 * 86400));
$o = aufruf($dir, '/tasks/verlauf?tage=7', 'anna', 'abhaken');
check(str_contains($o, '<section class="card" id="versaeumt"><h2>Nicht erledigt <span class="tag err">') && str_contains($o, '<td>' . date('d.m.Y', $gestern) . '</td><td>Kasse zählen</td><td>Empfang</td><td>täglich</td>')
    && !str_contains($o, 'Erledigt je Arbeitsplatz und Funktion'), 'Verlauf zeigt Versäumtes; die Quote nur der Praxisleitung');
$o = aufruf($dir, '/tasks/verlauf?tage=7', 'erika', '', 'admin');
check(str_contains($o, 'Erledigt je Arbeitsplatz und Funktion') && str_contains($o, '<td>Empfang</td><td>0 von ') && str_contains($o, '<span class="tag err">0 %</span>'), 'Quote je Arbeitsplatz für die Praxisleitung');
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

// Haken des Moduls
foreach (['install', 'health', 'update'] as $h) {
    exec('KIENZLE_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(dirname(__DIR__) . "/bin/$h") . ' 2>&1', $aus, $code);
    check($code === 0, "Haken $h: " . implode(' ', $aus));
}
exec('KIENZLE_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/setup-overview'), $u);
check(count(json_decode(implode('', $u), true)['items'] ?? []) === 3, 'Einrichtungs-Überblick als JSON');
echo "tasks seiten: in Ordnung\n";
