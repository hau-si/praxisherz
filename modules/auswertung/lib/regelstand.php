<?php
declare(strict_types=1);
/**
 * Werkzeug für die Pflege der Regelpakete (docs/REGELPAKETE.md). Nur auf der Kommandozeile, ändert nichts.
 *   php lib/regelstand.php                      alle Pakete prüfen, sagen, bis wann sie geprüft sind
 *   php lib/regelstand.php <alt.json> <neu.json>   was sich zwischen zwei Ständen geändert hat
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Pakete, Quartal};

if (PHP_SAPI !== 'cli') exit(1);
if ($argc === 3) {
    $flach = static function (mixed $x, string $wo = '') use (&$flach): array {
        if (!is_array($x)) return [$wo => json_encode($x, JSON_UNESCAPED_UNICODE)];
        $aus = [];
        foreach ($x as $k => $w) $aus += $flach($w, $wo . '/' . (is_array($w) ? ($w['id'] ?? $w['kennung'] ?? $w['nr'] ?? $k) : $k));
        return $aus;
    };
    [$a, $b] = array_map(static function (string $f): array { $d = json_decode((string)@file_get_contents($f), true); if (!is_array($d)) { fwrite(STDERR, "Nicht lesbar: $f\n"); exit(1); } return $d; }, [$argv[1], $argv[2]]);
    if (($a['von'] ?? '') !== ($b['von'] ?? '')) $b += $a;      // Eine Datei für ein neues Quartal übernimmt, was sie nicht nennt
    [$a, $b] = [$flach($a), $flach($b)];
    foreach ($a + $b as $k => $_) if (($a[$k] ?? null) !== ($b[$k] ?? null)) echo $k, ': ', $a[$k] ?? 'fehlt', ' → ', $b[$k] ?? 'fehlt', "\n";
    exit(0);
}
$alle = Pakete::alle($fehler); $spaet = [];
foreach ($alle as $r => $l) {
    foreach ($l as $d) echo $r, '/', $d['von'], ': in Ordnung, Fassung ', $d['fassung'], ', geprüft bis ', Quartal::name($d['geprueft_bis']), ' (am ', Quartal::tag($d['geprueft_am']), ")\n";
    if (max(array_column($l, 'geprueft_bis')) < Quartal::laufend()) $spaet[] = $r;
}
foreach ($fehler as $n => $m) echo $n, ': ', implode(' ', $m), "\n";
if ($spaet) echo 'Für das ', Quartal::name(Quartal::laufend()), ' fehlt ein geprüfter Stand: ', implode(', ', $spaet), "\n";
exit($fehler || $spaet ? 1 : 0);
