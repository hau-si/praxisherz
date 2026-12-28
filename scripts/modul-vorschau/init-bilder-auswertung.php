<?php
declare(strict_types=1);
// Auswertung für die Bildschirmfotos (scripts/bildschirmfotos.sh, nach init.php): Zahlen je Quartal in allen acht Quartalen, damit der Verlauf keine Sprünge aus fehlenden
// Angaben zeigt, und eingelesene Bescheide für zwei Quartale. Alles erfunden. Aufruf: php scripts/modul-vorschau/init-bilder-auswertung.php <Ordner der Module>
$root = dirname(__DIR__, 2);
$module = $argv[1];
date_default_timezone_set('Europe/Berlin');
require_once $root . '/core/php/modul/Praxisherz.php';
require_once __DIR__ . '/regelpakete.php';
require_once $root . '/modules/auswertung/src/bootstrap.php';
require_once $root . '/modules/auswertung/tests/beispiel-bescheide.php';
use PraxisherzAuswertung\{Angaben, Bescheid, Quartal, Regelstand, Regelwerk, Speicher};
Speicher::$data = "$module/auswertung";
$q0 = Quartal::abgeschlossen();
foreach (range(7, 0) as $n) {
    $q = Quartal::minus($q0, $n);
    if (($r = Regelstand::hzv($q)) === null) continue;
    $je = ['impf_hzv' => 20, 'krit_vor' => 6, 'e.AOK_BY_HZV' => 520, 'k.AOK_BY_HZV' => 398, 'e.BKK_BY_HZV' => 160, 'k1.BKK_BY_HZV' => 6, 'k2.BKK_BY_HZV' => 70, 'k3.BKK_BY_HZV' => 51, 'k.EK_BY_HZV' => 162, 'e.TK_HZV' => 110, 'k.TK_HZV' => 88];
    $alt = array_filter(Angaben::quartal($q), 'is_int');       // Kennzahlen aus init-auswertung.php bleiben
    Angaben::quartalSpeichern($q, array_map(static fn(int $z): string => (string)max(1, (int)round($z * 0.7 * (1 - 0.02 * $n))), $je) + array_map('strval', $alt), $r);
}
// Bescheide für die zwei Quartale vor dem neuesten, in der Größe der erfundenen Praxis: Nachweise der HZV und Honorarzusammenstellung der KV
$GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$module/verbindungen", "$module/schluessel");
$mal = static fn(array $l, array $felder, int $prozent): array => array_map(static function (array $z) use ($felder, $prozent): array { foreach ($felder as $i) $z[$i] = max(1, intdiv($z[$i] * $prozent, 100)); return $z; }, $l);
// Nur, was die Regelpakete kennen; bei den Bildern sind es die erfundenen (regelpakete.php)
$kennt = array_intersect(['AOK_BY_HZV', 'TK_HZV', 'BKK_BY_HZV'], array_keys(Regelwerk::nachweise())); $kv = Regelwerk::bescheid() !== null;
foreach ([1 => ['23.09.2026', 100], 2 => ['24.06.2026', 96]] as $n => [$datum, $faktor]) {
    [$j, $x] = explode('-', Quartal::minus($q0, $n));
    foreach (array_intersect_key(['AOK_BY_HZV' => ['AOK Bayern', 'AOK BY S15', 433, 510], 'TK_HZV' => ['TK', 'TK', 96, 108], 'BKK_BY_HZV' => ['BKK Bayern', 'BKK BY', 138, 157]], array_flip($kennt)) as [$vertrag, $buchung, $prozent, $leute])
        Bescheid::einlesen(aw_nachweis(['vertrag' => $vertrag, 'buchung' => $buchung, 'quartal' => "$x/$j", 'datum' => $datum, 'eingeschrieben' => $leute, 'leistung' => $mal(AW_LEISTUNG, [1, 2], intdiv($prozent * $faktor, 100)), 'listen' => false]), 'Anna Beispiel');
    if ($kv) Bescheid::einlesen(aw_honorar("$x/$j", ['datum' => $datum, 'faelle' => [430, 590, 10], 'mit' => 1010] + ['gop' => [['03003', 'Versichertenpausch', 24, 830, 1328000, 1328000], ['03230', 'Gespräch', 24, 246, 369000, 350500], ['01732', 'Gesundheitsunters', 73, 92, 293400, 293400]]]), 'Anna Beispiel');
}
echo "Auswertung für die Bilder ergänzt\n";
