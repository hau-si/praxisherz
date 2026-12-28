<?php
declare(strict_types=1);
// DMP: 4000 Patienten, davon 900 im Programm und über 500 Kandidaten. Rechnen der Seite, ein Klick, ein Merkmal; Ziel 300 ms, geprüft wird mit Luft für ausgelastete Rechner. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, dmp-tempo');
require __DIR__ . '/beispiel-dmp.php';
use PraxisherzAuswertung\{Dmp, DmpDaten, DmpMerker, Merken, Patienten, Qualifikationen, Quartal};

[$k, $dir, $senden] = aw_dmp('2027-01-12'); $pdo = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $ein = $pdo->prepare("INSERT INTO patienten(id, suchname, nummer, vorname, nachname, geburt, geschlecht, art) VALUES(?, 'x', ?, ?, ?, ?, ?, 'patient')"); $pdo->beginTransaction(); $leute = [];
$prog = ['asthma', 'copd', 'khk', 'dm2', 'osteo']; $icd = ['J45.0', 'J44.80', 'I25.10', 'E11.90', 'M81.90'];
for ($i = 0; $i < 4000; $i++) {
    $nr = (string)(700000 + $i); $ein->execute(['t' . $nr, $nr, 'Vorname' . $i, 'Beispiel' . $i, sprintf('19%02d-%02d-15', 30 + $i % 40, 1 + $i % 12), $i % 2 ? 'female' : 'male']); $da = ['2026-05-05', '2026-08-04', '2026-11-1' . $i % 9]; $p = $i % 5;
    $leute[] = $i < 900 ? aw_pat($nr, [aw_doku($prog[$p], ['2027-1', '2026-4', '2026-3', '2026-2'][$i % 4], $i % 4 ? [] : ['stand' => 'verschickt', 'quittung' => null]), aw_doku($prog[$p], '2026-1')], [], [$icd[$p]], $da) : aw_pat($nr, [], $i < 1500 ? ['2026-2' => [$icd[$p]], '2026-3' => [$icd[$p]], '2026-4' => [$icd[$p]]] : ['2026-4' => ['I10.90']], [], $da);
}
$pdo->commit(); $pdo = $ein = null; aw_genehmigt_alle($k); $senden($leute, '2027-01-11');
function aw_genehmigt_alle(PraxisherzModul $k): void { $a = Qualifikationen::speichern('', ['name' => 'Dr. Erika Beispiel']); Qualifikationen::speichern($a, ['name' => 'Dr. Erika Beispiel', 'mit_liste' => '1', 'q' => array_fill_keys(['dmp_lunge', 'dmp_khk', 'dmp_dm2', 'dmp_osteo'], ['kv' => '1'])]); }
$messen = static function (callable $f, int $n = 5): float { $z = []; for ($i = 0; $i < $n; $i++) { aw_frisch(); $t = hrtime(true); $f(); $z[] = (hrtime(true) - $t) / 1e6; } sort($z); return $z[intdiv($n, 2)]; };
$messen(static fn() => DmpDaten::alle($k), 1); $r = DmpDaten::alle($k); check(count($r['zeilen']) === 900 && $r['kacheln']['kandidaten'] >= 500, 'Zahl: ' . count($r['zeilen']) . ', ' . $r['kacheln']['kandidaten']);
$kennung = (string)Patienten::zurNummer($k, '700001'); $ms = ['Seite' => $messen(static fn() => DmpDaten::alle($k)), 'Klick' => $messen(static function () use ($k, $kennung): void { static $n = 0; Dmp::vermerken($k, $kennung, $n++ % 2 ? 'ja' : 'nein', '*', 'Carla'); }), 'Merkmal' => $messen(static fn() => Dmp::merkmal($k, '700001')), 'Zähler' => $messen(static fn() => DmpDaten::zaehler($k)), 'Zahlen' => $messen(static fn() => DmpDaten::zahlen($k))];
foreach ($ms as $was => $x) check($x < ($was === 'Merkmal' ? 250 : 900), "$was zu langsam: " . round($x) . ' ms');
aw_frisch(); $mit = json_encode([DmpDaten::alle($k), DmpDaten::zahlen($k)]); aw_frisch(); Merken::$aus = true; check(json_encode([DmpDaten::alle($k), DmpDaten::zahlen($k)]) === $mit, 'mit und ohne Zwischenspeicher gleich'); Merken::$aus = false;
echo 'dmp-tempo ok (' . implode(', ', array_map(static fn(string $w, float $x): string => $w . ' ' . round($x) . ' ms', array_keys($ms), $ms)) . ")\n";
