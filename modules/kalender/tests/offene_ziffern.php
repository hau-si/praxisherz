<?php
declare(strict_types=1);
// „Ist da“ meldet den Patienten für das Fenster „Offene Ziffern“: nur wenn die Basis es für diesen PC sagt, nur bei „ist da“, nie mit Namen. Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{OffeneZiffern, Speicher, Terminarten, Termine, Zeit};

$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir); $o = "$dir/arbeitsplatz"; is_dir($o) || mkdir($o, 0700);
$v = json_decode((string)file_get_contents("$dir/verb/kalender.json"), true) ?: []; file_put_contents("$dir/verb/kalender.json", json_encode(['arbeitsplatz' => ['ordner' => $o]] + $v));
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$neu = static fn(string $u, string $nr): int => (int)Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => $u, 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Karl', 'geburtsdatum' => '1948-06-03', 'nummer' => $nr]], 'x')['id'];
$kopf = static fn(mixed $an, string $pc = 'aaaaaaaaaaaaaaaa'): array => ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => $pc, 'name' => 'EMPFANG', 'offene_ziffern' => $an]))];
$da = static fn(): array => glob("$o/offen-*.json") ?: [];
$id = $neu('10:00', '61377'); check(!OffeneZiffern::melden($k, $id, $kopf(true)) && $da() === [], 'noch nicht da');
Termine::stand($k, $id, 'da', 'x');
foreach ([[], $kopf(false), $kopf(1), $kopf(true, '../x')] as $i => $s) check(!OffeneZiffern::melden($k, $id, $s) && $da() === [], "nicht eingeschaltet $i");
check(OffeneZiffern::melden($k, $id, $kopf(true)) && count($da()) === 1 && glob("$o/.offen*") === [], 'gemeldet');
$j = json_decode((string)file_get_contents($da()[0]), true);
check(array_diff_key($j, ['zeit' => 1]) === ['format' => 1, 'art' => 'offen', 'platz' => 'aaaaaaaaaaaaaaaa', 'nummer' => '61377'] && abs($j['zeit'] - time()) < 5 && preg_match('#/offen-[0-9a-f]{16}\.json$#', $da()[0]) === 1, 'nur PC, Nummer und Zeit');
unlink($da()[0]); $ohne = $neu('10:30', ''); Termine::stand($k, $ohne, 'da', 'x'); check(!OffeneZiffern::melden($k, $ohne, $kopf(true)) && !OffeneZiffern::melden($k, 9999, $kopf(true)) && $da() === [], 'ohne Patientennummer nichts');
echo "offene_ziffern.php: alles in Ordnung\n";
