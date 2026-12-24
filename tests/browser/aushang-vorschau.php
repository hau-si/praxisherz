<?php
declare(strict_types=1);
// Praxis → Öffnungszeiten: Eintrag und Seite „Aushang“ mit eingestelltem Drucker als HTML-Dateien (für test_aushang.py): <Ordner>/eintrag.html, eintrag-gedruckt.html,
// seite.html, seite-gedruckt.html. Nur erfundene Daten, gedruckt wird mit einem Ersatz für lp.
require dirname(__DIR__) . '/php/lib.php';
require dirname(__DIR__) . '/php/browser.php';

use Praxisherz\Core\{Aushang, Printers, Zeiten};

$ziel = $argv[1] ?? '';
if (!is_dir($ziel)) { fwrite(STDERR, "Aufruf: php aushang-vorschau.php <Ordner>\n"); exit(2); }
$env = new Env();
Printers::$state = $env->dir . '/drucker';
mkdir(Printers::$state);
file_put_contents(Printers::$state . '/status.json', json_encode(['warteschlangen' => [['name' => 'Empfang', 'address' => 'ipp://192.0.2.40/ipp/print', 'state' => 'idle']]]));
[$b] = admin_browser($env);
$b->web = fn() => $b->defaultWeb(printers: new Printers($env->db));
$z = new Zeiten($env->db);
$z->wocheSpeichern(array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '08:00-12:00'), []);
$id = $z->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Sommerurlaub', 'von' => Zeiten::plus(Zeiten::heute(), 60), 'bis' => Zeiten::plus(Zeiten::heute(), 70)]);
$a = new Aushang($env->db, $z);
$a->speichern(['vorlage' => Aushang::VORGABE, 'tage' => '3', 'anzahl' => '3', 'drucker' => 'Empfang'], ['Empfang']);
$ablegen = static function (string $anhang) use ($b, $ziel, $id): void {
    foreach (['eintrag' => '?e=' . $id, 'seite' => '?ansicht=aushang'] as $name => $q) file_put_contents("$ziel/$name$anhang.html", $b->get('/verwaltung/zeiten' . $q)->body);
};
$ablegen('');
Aushang::$lp = $env->dir . '/lp';
file_put_contents(Aushang::$lp, "#!/bin/sh\ncat > /dev/null\n");
chmod(Aushang::$lp, 0755);
$a->drucken($z->ereignis($id), ['name' => 'Praxis Beispiel']);
$ablegen('-gedruckt');
