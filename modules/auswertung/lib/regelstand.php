<?php
declare(strict_types=1);
/**
 * Werkzeug für die Pflege der Abrechnungsregeln (README.md, „Regelstand pflegen“). Nur auf der Kommandozeile, ändert nichts.
 *   php lib/regelstand.php                      alle Dateien prüfen, sagen, bis wann sie geprüft sind
 *   php lib/regelstand.php <alt.json> <neu.json>   was sich zwischen zwei Ständen geändert hat
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Quartal, Regelstand};

if (PHP_SAPI !== 'cli') exit(1);
if ($argc === 3) {
    $flach = static function (mixed $x, string $wo = '') use (&$flach): array {
        if (!is_array($x)) return [$wo => json_encode($x, JSON_UNESCAPED_UNICODE)];
        $aus = [];
        foreach ($x as $k => $w) $aus += $flach($w, $wo . '/' . (is_array($w) ? ($w['id'] ?? $w['nr'] ?? $k) : $k));
        return $aus;
    };
    [$a, $b] = array_map(static function (string $f) use ($flach): array { $d = json_decode((string)@file_get_contents($f), true); if (!is_array($d)) { fwrite(STDERR, "Nicht lesbar: $f\n"); exit(1); } return $flach($d); }, [$argv[1], $argv[2]]);
    foreach ($a + $b as $k => $_) if (($a[$k] ?? null) !== ($b[$k] ?? null)) echo $k, ': ', $a[$k] ?? 'fehlt', ' → ', $b[$k] ?? 'fehlt', "\n";
    exit(0);
}
$alle = Regelstand::alle($fehler);
foreach ($alle as $n => $d) echo $n, ': in Ordnung, gilt ab ', Quartal::name($d['von']), ', geprüft bis ', Quartal::name($d['geprueft_bis']), ' (am ', Quartal::tag($d['geprueft_am']), ")\n";
foreach ($fehler as $n => $m) echo $n, ': ', implode(' ', $m), "\n";
$bis = [];
foreach ($alle as $d) $bis[$d['teil'] . $d['land'] . $d['fach']] = max($bis[$d['teil'] . $d['land'] . $d['fach']] ?? '', $d['geprueft_bis']);
if ($bis && min($bis) < Quartal::laufend()) { echo 'Für das ', Quartal::name(Quartal::laufend()), " fehlt ein geprüfter Stand.\n"; exit(1); }
exit($fehler ? 1 : 0);
