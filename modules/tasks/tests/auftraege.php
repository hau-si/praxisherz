<?php
declare(strict_types=1);
// Modul tasks: Aufträge und Nachrichten im Team (Auftraege.php). Nur erfundene Personen.
$dir = sys_get_temp_dir() . '/tasks-auftraege-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
putenv('PRAXISHERZ_DATEN=' . $dir);
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
date_default_timezone_set('Europe/Berlin');
use PraxisherzTasks\{Auftraege, Praxistage, Speicher};
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function scheitert(callable $f, string $teil, string $msg): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; } check(false, $msg . ' (kein Fehler)'); }

$heute = date('Y-m-d');
$tag = static fn(int $n): string => date('Y-m-d', (int)strtotime($heute . ' ' . sprintf('%+d days', $n)));
$um = static fn(int $n): int => (int)strtotime($tag($n) . ' 12:00');
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];
$carla = ['login' => 'carla', 'name' => 'Carla Probe'];
$alle = [$anna, $ben, $carla];
$ohneBen = [$anna, $ben + ['fehlt' => true], $carla];
$ids = static fn(string $login, array $personen, ?string $am = null): array => array_column(Auftraege::fuer($login, $personen, $am), 'id');

// Eingaben
scheitert(fn() => Auftraege::anlegen(['text' => '', 'an' => 'alle'], $anna, $alle), 'fehlt', 'leerer Text');
scheitert(fn() => Auftraege::anlegen(['text' => 'Toner bestellen'], $anna, $alle), 'für wen', 'ohne Ziel');
scheitert(fn() => Auftraege::anlegen(['text' => 'Toner bestellen', 'an' => 'p:fremd'], $anna, $alle), 'nicht mehr', 'unbekannte Person');
scheitert(fn() => Auftraege::anlegen(['text' => 'Toner bestellen', 'an' => 'team', 'bis' => $tag(-1)], $anna, $alle), 'Vergangenheit', 'Datum vorbei');
scheitert(fn() => Auftraege::anlegen(['text' => 'Toner bestellen', 'an' => 'team', 'bis' => '2026-02-31'], $anna, $alle), 'gültiges Datum', 'kein Datum');
scheitert(fn() => Auftraege::anlegen(['text' => str_repeat('x', 201), 'an' => 'team'], $anna, $alle), 'zu lang', 'zu lang');
scheitert(fn() => Auftraege::anlegen(['text' => 'Hallo', 'an' => 'alle'], $anna, [$anna]), 'niemand Zugang', 'niemand sonst da');

// Auftrag an eine Person: nur sie sieht ihn; fehlt sie, die anderen
$toner = Auftraege::anlegen(['text' => 'Toner bestellen', 'an' => 'p:ben', 'bis' => $heute], $anna, $alle);
check($ids('ben', $alle) === [$toner] && $ids('carla', $alle) === [] && $ids('anna', $alle) === [], 'Auftrag nur bei Ben');
$b = Auftraege::fuer('ben', $alle)[0];
check($b['stufe'] === 'warn' && $b['klein'] === 'bis heute · von Anna Muster', 'Zeile bei Ben: ' . $b['klein']);
check(Auftraege::fuer('ben', $alle, $tag(1))[0]['stufe'] === 'err', 'am nächsten Tag überfällig');
scheitert(fn() => Auftraege::erledigen($toner, $carla, $alle), 'für Ben Beispiel', 'Carla darf Bens Auftrag nicht abhaken');
check($ids('carla', $ohneBen) === [$toner] && $ids('anna', $ohneBen) === [$toner], 'Ben fehlt: Der Auftrag erscheint bei den anderen');
check(str_contains(Auftraege::fuer('carla', $ohneBen)[0]['klein'], 'für Ben Beispiel (fehlt heute)'), 'mit seinem Namen');
check($ids('carla', [$anna, $carla]) === [$toner] && str_contains(Auftraege::fuer('carla', [$anna, $carla])[0]['klein'], 'kein Zugang mehr'), 'Konto weg: ebenso');
check(str_contains(Auftraege::von('anna', $ohneBen)[0]['klein'], 'für Ben Beispiel (fehlt heute)') && Auftraege::von('anna', $alle)[0]['offen'], 'Anna sieht den Stand');
check(Auftraege::erledigen($toner, $carla, $ohneBen) === 'Auftrag erledigt.' && $ids('ben', $alle) === [], 'Carla springt ein');
scheitert(fn() => Auftraege::erledigen($toner, $ben, $alle), 'Schon erledigt von Carla Probe', 'nur einmal');
check(str_contains(Auftraege::von('anna', $alle)[0]['klein'], 'erledigt von Carla Probe, heute') && !Auftraege::von('anna', $alle)[0]['offen'], 'Anna sieht, wer es war');
// Rückgängig nur das eigene und nur kurz
scheitert(fn() => Auftraege::zurueck($toner, $ben, 30), 'nicht mehr', 'fremdes Abhaken');
scheitert(fn() => Auftraege::zurueck($toner, $carla, 30, time() + 40), 'nicht mehr', 'zu spät');
Auftraege::zurueck($toner, $carla, 30);
check($ids('ben', $alle) === [$toner], 'wieder offen bei Ben');
Auftraege::erledigen($toner, $anna, $alle);
check(Auftraege::von('anna', $alle)[0]['klein'] === 'für Ben Beispiel · erledigt von Ihnen, heute ' . date('H:i', (int)Auftraege::eins($toner)['erledigt']), 'Absenderin darf selbst abhaken');

// Später fällig: bei der Person leise, bei den anderen erst, wenn es drängt
$spaet = Auftraege::anlegen(['text' => 'Impfkühlschrank abtauen', 'an' => 'p:ben', 'bis' => $tag(10)], $anna, $alle);
check(Auftraege::fuer('ben', $alle)[0]['stufe'] === '' && $ids('carla', $ohneBen) === [] && $ids('carla', $ohneBen, $tag(9)) === [$spaet], 'spätere Frist');
Auftraege::loeschen($spaet, $anna);

// Egal wer: alle außer der Absenderin, die Erste hakt für alle ab
$team = Auftraege::anlegen(['text' => 'Wartezimmer lüften', 'an' => 'team'], $anna, $alle);
check($ids('ben', $alle) === [$team] && $ids('carla', $alle) === [$team] && $ids('anna', $alle) === [], 'bei allen anderen');
Auftraege::erledigen($team, $ben, $alle);
check($ids('carla', $alle) === [], 'einmal erledigt, bei allen weg');

// Nachricht an alle: jede Person bestätigt selbst
$nachricht = Auftraege::anlegen(['text' => 'Teamsitzung am Mittwoch um 13 Uhr', 'an' => 'alle'], $anna, $alle);
check($ids('ben', $alle) === [$nachricht] && $ids('carla', $alle) === [$nachricht] && $ids('anna', $alle) === [], 'Nachricht bei allen anderen');
check(str_contains(Auftraege::von('anna', $ohneBen)[0]['klein'], 'noch nicht gelesen von: Ben Beispiel (fehlt heute), Carla Probe'), 'wer noch nicht gelesen hat');
check(Auftraege::erledigen($nachricht, $carla, $alle) === 'Als gelesen vermerkt.' && $ids('carla', $alle) === [] && $ids('ben', $alle) === [$nachricht], 'Gelesen gilt nur für die eigene Person');
check(str_ends_with(Auftraege::von('anna', $alle)[0]['klein'], 'noch nicht gelesen von: Ben Beispiel'), 'nur noch Ben');
check($ids('dora', array_merge($alle, [['login' => 'dora', 'name' => 'Dora Neu']])) === [], 'ein später angelegtes Konto bekommt alte Nachrichten nicht');
Auftraege::erledigen($nachricht, $ben, $alle);
check(str_ends_with(Auftraege::von('anna', $alle)[0]['klein'], 'von allen gelesen') && (int)Auftraege::eins($nachricht)['erledigt'] > 0, 'alle gelesen');
Auftraege::zurueck($nachricht, $ben, 30);
check($ids('ben', $alle) === [$nachricht] && (int)Auftraege::eins($nachricht)['erledigt'] === 0, 'Gelesen zurückgenommen');

// Für mich selbst, zurückziehen, Grenze, Aufräumen
$selbst = Auftraege::anlegen(['text' => 'Dienstkleidung mitnehmen', 'an' => 'p:anna'], $anna, $alle);
check($ids('anna', $alle) === [$selbst] && !in_array($selbst, array_column(Auftraege::von('anna', $alle), 'id'), true), 'für mich selbst: nur einmal in der Liste');
scheitert(fn() => Auftraege::loeschen($selbst, $ben), 'nur Anna Muster', 'fremdes Zurückziehen');
Auftraege::loeschen($nachricht, $anna);
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM auftrag_leser')->fetchColumn() === 0, 'Empfänger mit gelöscht');
for ($i = 0; $i < Auftraege::MAX_OFFEN - 1; $i++) Auftraege::anlegen(['text' => "Nr. $i", 'an' => 'team'], $anna, $alle);
scheitert(fn() => Auftraege::anlegen(['text' => 'zu viel', 'an' => 'team'], $anna, $alle), 'schon 30', 'Grenze je Person');
Auftraege::anlegen(['text' => 'später', 'an' => 'team'], $ben, $alle, $um(31));
check(Auftraege::eins($toner) === null, 'Erledigtes nach 30 Tagen gelöscht');

// Schließtage: Frist rückt auf den nächsten Praxistag; „morgen“ ist der nächste Praxistag
Praxistage::abgleich(['format' => 1, 'zu' => ['von' => $tag(-3), 'bis' => $tag(60), 'tage' => [$tag(1), $tag(2)]]], $heute);
check(Auftraege::morgen() === $tag(3) && array_keys(Auftraege::fristen()) === ['', $heute, $tag(3)], 'morgen zu: nächster Praxistag');
Speicher::pdo()->exec('DELETE FROM auftraege');
Auftraege::anlegen(['text' => 'Post holen', 'an' => 'p:ben', 'bis' => $tag(1)], $anna, $alle);
check(Auftraege::fuer('ben', $alle, $tag(3))[0]['stufe'] === 'warn' && Auftraege::fuer('ben', $alle, $tag(4))[0]['stufe'] === 'err', 'über Schließtage nicht überfällig');
$m = Auftraege::melden($carla, $ohneBen, '/tasks', str_repeat('b', 64), 10);
check($m['ziel'] === '/tasks/auftrag' && strlen($m['marke']) === 64 && count($m['fuer']) === 1 && in_array('mich selbst', array_column($m['personen'], 'name'), true) && in_array('Ben Beispiel (fehlt heute)', array_column($m['personen'], 'name'), true), 'Feld für die Startseite');
echo "tasks: Aufträge und Nachrichten in Ordnung\n";
