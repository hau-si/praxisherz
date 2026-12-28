<?php
declare(strict_types=1);
// Speicherplatz aufräumen (Einrichtung → Server → Zustand) und ausführliches Protokoll (Einrichtung → Sicherheit → Diagnose): core/php/Wartung.php
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{View, Wartung};

function wartung_env(): array {
    $env = new Env();
    Wartung::$stand = $env->dir . '/wartung-stand.json';
    Wartung::$protokoll = $env->dir . '/protokoll-stand.json';
    Wartung::$unit = $env->dir . '/wartung.path';
    [$b] = admin_browser($env);
    return [$env, $b, $env->dir . '/anfragen/wartung.json'];
}

const ZUSTAND = '/verwaltung/server?bereich=zustand';
const DIAGNOSE = '/verwaltung/sicherheit?bereich=diagnose';

function test_aufraeumen(): void {
    [$env, $b, $datei] = wartung_env();
    $s = $b->get(ZUSTAND)->body;
    check(str_contains($s, 'id="platz"') && str_contains($s, 'Speicherplatz messen') && !str_contains($s, 'name="punkte[]"'), 'vor der ersten Messung nur „messen“');
    $b->post('/verwaltung/wartung', ['aktion' => 'ansehen']);
    check(!is_file($datei) && str_contains($b->get(ZUSTAND)->body, 'ist nicht eingerichtet'), 'ohne Dienst abgelehnt, mit Meldung');
    touch(Wartung::$unit);
    file_put_contents(Wartung::$stand, json_encode(['zeit' => time(), 'laeuft' => 0, 'trim' => false, 'punkte' => [['id' => 'versionen', 'zahl' => 2, 'bytes' => 450 * 1048576], ['id' => 'pakete', 'zahl' => 9, 'bytes' => 222 * 1048576],
        ['id' => 'geladen', 'zahl' => 1, 'bytes' => 1000], ['id' => 'fremd', 'zahl' => 1, 'bytes' => 1 << 30]], 'belegung' => [['teil' => 'daten:telefon', 'bytes' => 3 << 30], ['teil' => 'daten:<b>', 'bytes' => 1 << 30], ['teil' => 'programme', 'bytes' => 1 << 30]],
        'unbekannt' => [['pfad' => '/opt/altes', 'bytes' => 65 * 1048576]], 'letzte' => ['zeit' => time() - 60, 'bytes' => 2 << 30, 'punkte' => ['pakete'], 'fehler' => [['id' => 'pakete', 'meldung' => 'beschäftigt']], 'von_selbst' => true]]));
    $s = $b->get(ZUSTAND)->body;
    check(substr_count($s, 'name="punkte[]"') === 2 && str_contains($s, '450 MB') && str_contains($s, 'Kann weg (672 MB)') && str_contains($s, 'data-loeschen="Jetzt aufräumen?"'), 'Liste mit Haken, Summe und Rückfrage; Kleines und Unbekanntes fehlt');
    check(str_contains($s, '2,0 GB frei gemacht') && str_contains($s, 'von selbst') && str_contains($s, 'Paketdateien von Ubuntu: beschäftigt'), 'Ergebnis und Fehler des letzten Laufs');
    check(str_contains($s, 'Daten: Telefon') && str_contains($s, '/opt/altes') && str_contains($s, 'verkleinert die Datei der virtuellen Maschine nicht') && !str_contains($s, 'Daten: <b>'), 'Belegung, Unbekanntes nur genannt, Hinweis ohne TRIM, nichts ungefiltert');
    check(str_contains($s, 'etwa 30 Tage nach der ersten Messung') && !str_contains($s, 'Letzter Monat'), 'ohne Vergleich steht da, ab wann es ihn gibt');
    $stand = json_decode((string)file_get_contents(Wartung::$stand), true);
    foreach ([300 << 20, -(2 << 30), 1000] as $i => $z) $stand['belegung'][$i]['monat'] = $z;
    file_put_contents(Wartung::$stand, json_encode($stand));
    $s = $b->get(ZUSTAND)->body;
    check(str_contains($s, 'Letzter Monat') && str_contains($s, '>+300 MB<') && str_contains($s, '>−2,0 GB<') && str_contains($s, '>gleich<') && !str_contains($s, 'etwa 30 Tage nach'), 'Zuwachs je Teil im letzten Monat');
    check(!is_file($datei), 'Ansehen löscht nichts');
    $b->post('/verwaltung/wartung', ['aktion' => 'aufraeumen', 'punkte' => ['fremd', '../etc']]);
    check(!is_file($datei) && str_contains($b->get(ZUSTAND)->body, 'mindestens einen Punkt'), 'nur bekannte Punkte');
    $r = $b->post('/verwaltung/wartung', ['aktion' => 'aufraeumen', 'punkte' => ['pakete', 'versionen', '/etc']]);
    check($r->header('Location') === ZUSTAND . '#platz' && json_decode((string)file_get_contents($datei), true) === ['art' => 'aufraeumen', 'punkte' => ['versionen', 'pakete']], 'Auftrag nennt nur Punkte, nie Pfade');
    check(str_contains(implode("\n", $env->audit->recent(3)), 'aufgeraeumt versionen,pakete'), 'steht im Protokoll');
    $r = $b->get(ZUSTAND);
    check($r->header('Refresh') !== null && str_contains($r->body, 'Wird ausgeführt'), 'Seite lädt, solange es läuft');
    $b->post('/verwaltung/wartung', ['aktion' => 'ansehen']);
    check(str_contains($b->get(ZUSTAND)->body, 'läuft schon ein Auftrag'), 'kein zweiter Auftrag');
}

function test_ausfuehrliches_protokoll(): void {
    [$env, $b, $datei] = wartung_env();
    touch(Wartung::$unit);
    $s = $b->get(DIAGNOSE)->body;
    check(str_contains($s, 'id="ausfuehrlich"') && str_contains($s, 'Für 1 Stunde einschalten') && str_contains($s, 'Für 1 Tag einschalten') && !str_contains($s, 'id="ausfuehrlich-an"'), 'Vorgabe aus');
    $b->post('/verwaltung/wartung', ['aktion' => 'protokoll', 'dauer' => 'immer']);
    check(!is_file($datei), 'nie ohne Ende');
    $r = $b->post('/verwaltung/wartung', ['aktion' => 'protokoll', 'dauer' => '1h']);
    check(str_starts_with((string)$r->header('Location'), DIAGNOSE) && json_decode((string)file_get_contents($datei), true) === ['art' => 'protokoll', 'dauer' => '1h'], 'Auftrag');
    check(str_contains(implode("\n", $env->audit->recent(3)), 'protokoll-ausfuehrlich 1h'), 'wer es einschaltet, steht im Protokoll');
    unlink($datei);
    file_put_contents(Wartung::$protokoll, json_encode(['bis' => time() + 3600]));
    foreach (['/', DIAGNOSE, '/verwaltung/server'] as $p) check(str_contains($b->get($p)->body, 'id="ausfuehrlich-an"'), 'sichtbar, solange an: ' . $p);
    check(str_contains($b->get(DIAGNOSE)->body, 'Jetzt ausschalten'), 'Ausschalten');
    [$bert] = $env->user('bert');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(!str_contains($c->get('/')->body, 'id="ausfuehrlich-an"') && $c->post('/verwaltung/wartung', ['aktion' => 'protokoll', 'dauer' => '1d'])->status !== 303 && !is_file($datei), 'nur Admins');
    file_put_contents(Wartung::$protokoll, json_encode(['bis' => time() - 1]));
    check(!str_contains($b->get('/')->body, 'id="ausfuehrlich-an"'), 'abgelaufen heißt aus');
}

function test_suche_findet_es(): void {
    $s = (string)file_get_contents(dirname(__DIR__, 2) . '/core/php/View.php');
    foreach (['speicherplatz', 'vm wächst', 'journal', 'protokoll'] as $wort) check(str_contains($s, $wort), 'Suchwort „' . $wort . '“');
}

run_tests();
