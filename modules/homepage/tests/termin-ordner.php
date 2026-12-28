<?php
declare(strict_types=1);
// Lässt sich auf dem Praxisserver nichts ablegen, sagt es der Dienst dem Kalender: Der Grund steht in ist.json, der letzte Stand bleibt. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzHomepage\Termine as Bote;

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$o = sys_get_temp_dir() . '/ph-termin-ordner-' . getmypid();
mkdir($o, 0770);
Bote::$austausch = $o;
$ablegen = (new ReflectionClass(Bote::class))->getMethod('ablegen');
$ablegen->invoke(null, 'eingang/' . str_repeat('a', 32) . '.json', ['format' => 1]);
check(is_file("$o/eingang/" . str_repeat('a', 32) . '.json') && (fileperms("$o/eingang") & 07000) === 0, 'Ordner für Buchungen fehlt oder trägt ein Sonderrecht');
file_put_contents("$o/ist.json", '{"zeit":1790000000,"ok":true,"meldung":"","folge":7}');
Bote::stoerung();
$ist = Bote::ist();
check($ist['ok'] === false && str_contains($ist['meldung'], 'Praxisserver') && $ist['zeit'] === 1790000000 && $ist['folge'] === 7, 'Grund steht nicht da');
unlink("$o/eingang/" . str_repeat('a', 32) . '.json'); rmdir("$o/eingang"); unlink("$o/ist.json"); rmdir($o);
echo "Homepage: Ordner für Buchungen und Meldung bei einer Störung in Ordnung.\n";
