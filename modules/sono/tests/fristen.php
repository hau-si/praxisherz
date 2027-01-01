<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Löschfristen von Sono in der Übersicht der Basis: Texte wie bisher, früherer Modulwert, Anzahl und Platz. Gelöscht wird in lib/sonodienst.py (tests/test_dienst.py, test_loeschfristen). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
use PraxisherzSono\{Auskunft, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/sono-fristen-' . bin2hex(random_bytes(4)); mkdir("$dir/studien/1", 0700, true); mkdir("$dir/fehler");
Speicher::$data = $dir;
register_shutdown_function(static function () use ($dir): void { exec('rm -rf ' . escapeshellarg($dir)); });
$pdo = Speicher::pdo(); $tag = 86400; $jetzt = time();
$nach = static fn(): array => array_column(Auskunft::sammeln()['fristen'], 'nach');
fristen_attrappe();
check($nach() === ['', '7 Tagen', '30 Tagen', '30 Tagen', '1 Tag', ''] && array_filter(array_column(Auskunft::sammeln()['fristen'], 'zahlen')) === [], 'ab Werk: ' . json_encode($nach()));
foreach (['12' => '12 Monaten', '1' => '1 Monat', '0' => '', 'x' => '', '999' => '240 Monaten'] as $w => $soll) { Speicher::setzen('behalten_monate', (string)$w); check($nach()[0] === $soll, "früherer Wert $w: " . $nach()[0]); }
Speicher::setzen('behalten_monate', '12'); fristen_attrappe(['sono.bilder' => 24, 'sono.geholt' => 0]); check(array_slice($nach(), 0, 2) === ['24 Monaten', ''], 'Basis geht vor');

fristen_attrappe(); Speicher::setzen('behalten_monate', '0');
$pdo->exec("INSERT INTO studien (nr, uid, art, geraet, quelle, name, erstellt) VALUES ('PH1', 'u1', 'echo', 0, 't2med', 'Max Mustermann', " . ($jetzt - 100 * $tag) . ')');
foreach ([['001.jpg', '', 'bild', 2, '{}', 0, 0, 1000], ['002.jpg', '002.mp4', 'clip', 2, '{}', 0, 0, 1000], ['003.jpg', '', 'bild', 2, '{}', 0, $jetzt - 2 * $tag, 500], ['004.jpg', '', 'bild', 2, '{}', 5, 0, 0], ['005.jpg', '', 'bild', 0, '', 0, 0, 700], ['006.jpg', '', 'bild', 1, '{}', 0, 0, 700]] as $i => [$datei, $film, $art, $abgelegt, $nas, $aus, $geholt, $n]) {
    $pdo->prepare('INSERT INTO bilder (studie, nr, art, datei, film, zeit, abgelegt, nas, ausgelagert, geholt) VALUES (1, ?, ?, ?, ?, 1, ?, ?, ?, ?)')->execute([$i + 1, $art, $datei, $film, $abgelegt, $nas, $aus, $geholt]);
    if ($n) file_put_contents("$dir/studien/1/" . ($film ?: $datei), str_repeat('x', $n));
}
file_put_contents("$dir/fehler/1_x.dcm", str_repeat('x', 300)); touch("$dir/fehler/1_x.dcm", $jetzt - 9 * $tag);
putenv('PRAXISHERZ_ZAHLEN=1'); $z = array_column(array_slice(Auskunft::sammeln()['fristen'], 0, 3), 'zahlen', 'kennung'); putenv('PRAXISHERZ_ZAHLEN');
check([$z['sono.bilder']['anzahl'], $z['sono.bilder']['bytes'], $z['sono.geholt']['anzahl'], $z['sono.geholt']['bytes'], $z['sono.fehler']['anzahl'], $z['sono.fehler']['bytes']] === [2, 2000, 1, 500, 1, 300], json_encode($z));
echo "Sono: Löschfristen in Ordnung.\n";
