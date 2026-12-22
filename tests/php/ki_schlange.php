<?php
declare(strict_types=1);
// KI-Warteschlange der Modulhilfe (core_api 16) und ihre Anzeige unter Einrichtung → Verbindungen → KI. Nur erfundene Daten, kein KI-Dienst.
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 2) . '/core/php/Symbole.php';
require dirname(__DIR__, 2) . '/core/php/View.php';
require dirname(__DIR__, 2) . '/core/php/KiSeite.php';

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function meldung(callable $f): string { try { $f(); } catch (Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); } return ''; }

$t = sys_get_temp_dir() . '/ph-kis-' . bin2hex(random_bytes(4));
mkdir("$t/aus", 0700, true);
register_shutdown_function(static function () use ($t): void { exec('rm -r ' . escapeshellarg($t)); });
file_put_contents("$t/zeit.json", json_encode(['ki' => ['ausgang' => "$t/aus", 'anbieter' => [
    ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'modell_ton' => 'w', 'bereit' => true],
    ['id' => '0b0b0b0b', 'name' => 'IONOS', 'art' => 'ionos', 'extern' => true, 'modell' => 'm', 'modell_ton' => '', 'bereit' => false]]]]));
$neu = static fn(): PraxisherzModul => new PraxisherzModul('zeit', [], $t, $t);
$k = $neu();
$liegt = static fn(string $endung = 'json'): array => array_map('basename', glob("$t/aus/*.$endung") ?: []);
$text = static fn(string $s): array => ['art' => 'text', 'anbieter' => 'a1b2c3d4', 'anweisung' => 'Fassen Sie zusammen.', 'text' => $s];

// Ablegen, nichts doppelt, Name ohne Inhalt
check($k->kiSchlange('dok', '7', $text('Brief Ramipril')) === null && $k->kiSchlange('dok', '7', $text('Brief Ramipril')) === null, 'wartet');
check(count($liegt()) === 1 && preg_match('/^w-[a-f0-9]{40}\.json$/D', $liegt()[0]) === 1, 'ein Auftrag, Name wie ihn der Dienst erwartet');
check($k->kiSchlangeWartet('dok', '7') && !$k->kiSchlangeWartet('dok', '8') && !$k->kiSchlangeWartet('mail', '7'), 'Wartet je Bereich und Vorgang');
// Geänderte Eingabe: neuer Auftrag statt des alten
$alt = $liegt()[0];
check($k->kiSchlange('dok', '7', $text('Brief Metformin')) === null && count($liegt()) === 1 && $liegt()[0] !== $alt, 'geänderte Eingabe ersetzt');
// Fertig: bleibt liegen, bis das Modul gespeichert hat
$name = substr($liegt()[0], 0, -5);
unlink("$t/aus/$name.json");
file_put_contents("$t/aus/$name.ergebnis", json_encode(['stand' => 'fertig', 'text' => 'Kurz.']));
check($k->kiSchlange('dok', '7', $text('Brief Metformin')) === 'Kurz.' && $k->kiSchlange('dok', '7', $text('Brief Metformin')) === 'Kurz.', 'Ergebnis übersteht einen Abbruch vor dem Speichern');
check(!$k->kiSchlangeWartet('dok', '7'), 'fertig = wartet nicht mehr');
$k->kiSchlangeWeg('dok', '7');
check($liegt('*') === [], 'abgeholt');
// Fehler: genau einmal gemeldet, danach neuer Versuch
$k->kiSchlange('dok', '7', $text('x'));
$name = substr($liegt()[0], 0, -5);
unlink("$t/aus/$name.json");
file_put_contents("$t/aus/$name.ergebnis", json_encode(['stand' => 'fehler', 'meldung' => 'Modell fehlt.']));
check(meldung(fn() => $k->kiSchlange('dok', '7', $text('x'))) === 'RuntimeException: Modell fehlt.' && $k->kiSchlange('dok', '7', $text('x')) === null, 'Fehler, dann neu');
// Teile, Knopf vor den übrigen, Aufnahme
file_put_contents("$t/a.wav", 'RIFF erfunden');
$ton = ['art' => 'ton', 'anbieter' => 'a1b2c3d4', 'datei' => "$t/a.wav"];
$k->kiSchlange('tf', 'x', $ton, 'a.wav');
$k->kiSchlange('tf', 'x', ['datei' => "$t/a.wav"] + $ton, 'b.wav', true);
check(count($liegt()) === 3 && count($liegt('ton')) === 2 && count($liegt('vor')) === 1, 'je Teil ein Auftrag');
check(!isset(json_decode((string)file_get_contents("$t/aus/" . substr($liegt('ton')[0], 0, -4) . '.json'), true)['datei']), 'kein Pfad im Auftrag');
// Aufräumen: nur, was noch gebraucht wird; andere Bereiche bleiben
$k->kiSchlangeNur('tf', ['y']);
check(count($liegt()) === 1 && $liegt('ton') === [] && $liegt('vor') === [], 'Gelöschte Vorgänge ziehen ihre Aufträge zurück');
$k->kiSchlangeNur('dok', ['7']);
check(count($liegt()) === 1, 'Gebrauchtes bleibt');
$k->kiSchlangeNur('dok', []);
check($liegt('*') === [], 'KI ausgeschaltet: alles weg');
// Eingaben und Anbieter
check(str_starts_with(meldung(fn() => $k->kiSchlange('dok', '1', $text(''))), 'InvalidArgument') && str_contains(meldung(fn() => $k->kiSchlange('dok', '1', ['anbieter' => 'ffffffff'] + $text('x'))), 'nicht mehr eingerichtet')
    && str_contains(meldung(fn() => $k->kiSchlange('dok', '1', ['anbieter' => '0b0b0b0b'] + $text('x'))), 'Datenschutz') && $liegt('*') === [], 'Prüfungen');
// Voll: nichts ablegen, sondern später nachreichen
for ($i = 0; $i < PraxisherzModul::KI_SCHLANGE_MAX; $i++) touch(sprintf('%s/aus/w-%040x.json', $t, $i));
check($k->kiSchlange('dok', '1', $text('x')) === null && count($liegt()) === PraxisherzModul::KI_SCHLANGE_MAX && !$k->kiSchlangeWartet('dok', '1'), 'Schlange begrenzt');
array_map('unlink', glob("$t/aus/*.json"));

// Knopf im Browser: steht fest, dass die KI nicht da ist, sofort weiter
$stand = static fn(string $grund, int $ab = 0, int $vor = 0) => file_put_contents("$t/aus/schlange.stand", json_encode(['zeit' => time() - $vor, 'anbieter' => ['a1b2c3d4' => ['grund' => $grund, 'ab' => $ab]]]));
$stand('aus');
$k = $neu();
$start = microtime(true);
check($k->kiSchlangeWarten('dok', '1', $text('x'), '', 20) === null && microtime(true) - $start < 2 && count($liegt()) === 1 && count($liegt('vor')) === 1, 'Rechner aus: nicht warten, Auftrag bleibt');
check($k->kiRuht('a1b2c3d4') && $k->kiFolgt('a1b2c3d4') === 'KI folgt, sobald der KI-Rechner an ist.', 'Vermerk „aus“');
$stand('schlaeft', time() + 5 * 86400);
check(preg_match('/^KI folgt, sobald der KI-Rechner an ist \(\d\d\.\d\d\. ab \d\d:\d\d Uhr\)\.$/', $neu()->kiFolgt('a1b2c3d4')) === 1, 'Vermerk mit Zeit');
$stand('beschaeftigt');
check(!$neu()->kiRuht('a1b2c3d4') && $neu()->kiFolgt('a1b2c3d4') === 'KI folgt, sobald sie frei ist.', 'Vermerk „beschäftigt“');
$stand('aus', 0, 700);
check(!$neu()->kiRuht('a1b2c3d4'), 'alter Stand zählt nicht');
$start = microtime(true);
check($neu()->kiSchlangeWarten('dok', '1', $text('x'), '', 1) === null && microtime(true) - $start >= 0.9, 'sonst bis zur Frist warten');

// Seite der Basis: Zahl, Grund, wann es weitergeht – nie Inhalte
$html = Praxisherz\Core\KiSeite::abschnitt(['anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'url' => 'http://192.0.2.20/v1', 'modell' => 'm']]], [], [], ['zeit' => 'Zeit'], [],
    fn(string $a, array $x = []) => '', fn(array $a, string $b) => '', ['a1b2c3d4' => ['n' => 3, 'seit' => time() - 7200, 'grund' => 'aus', 'ab' => 0]]);
check(str_contains($html, '3 Aufträge warten') && str_contains($html, 'Der KI-Rechner ist aus oder nicht erreichbar.') && str_contains($html, 'Sie laufen von selbst weiter, sobald er an ist.'), 'Anzeige der Basis');
$x = Praxisherz\Core\KiSeite::schlangeText(['n' => 1, 'seit' => 0, 'grund' => 'schlaeft', 'ab' => 1798869600], false);
check(str_contains($x, '1 Auftrag wartet') && preg_match('/Er läuft von selbst weiter, sobald er an ist, planmäßig am \d\d\.\d\d\. um \d\d:\d\d Uhr\./', $x) === 1, "Einzahl und Zeit: $x");
echo "KI-Warteschlange: in Ordnung\n";
