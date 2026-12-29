<?php
declare(strict_types=1);
// FHIR in der Basis abgewählt oder gesperrt: Die gespeicherten Einstellungen bleiben gültig, die Kasse fällt nicht in den Testmodus.
require __DIR__ . '/../src/bootstrap.php';
if (!class_exists('PraxisherzModul')) require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';

use PraxisherzKasse\Config;
use PraxisherzKasse\Suite;

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

$dir = sys_get_temp_dir() . '/kasse-ohne-fhir-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
file_put_contents("$dir/grundwerte.json", json_encode(['encryption_key' => str_repeat('b', 64), 'invoice_key' => str_repeat('c', 64)]));
/** Ist die Kasse mit diesem Stand der Basis „live“ zulässig? '' = ja, sonst der Grund. */
$live = function (array $verb) use ($dir): string {
    file_put_contents("$dir/kasse.json", json_encode($verb));
    Suite::use(new PraxisherzModul('kasse', [], $dir), $dir);
    $v = Suite::baseConfig()->values;
    $v['fhir']['mode'] = 'live';
    $v['sumup'] = ['mode' => 'live', 'api_key' => 'erfunden', 'affiliate_key' => 'erfunden', 'app_id' => 'erfunden', 'merchant_code' => 'erfunden', 'reader_id' => 'erfunden'] + $v['sumup'];
    try { new Config($v); return ''; } catch (RuntimeException $e) { return $e->getMessage(); }
};
try {
    $aus = ['weg' => 'fhir', 'gdt' => false, 'aufruf' => false, 'ohne' => false];
    check(($g = $live(['t2med_zugang' => $aus])) === '', 'gesperrt oder abgewählt, auch ohne GDT: gültig: ' . $g);
    check($live(['t2med_zugang' => ['weg' => 'gdt', 'gdt' => true] + $aus]) === '', 'GDT an, Ordner fehlt: gültig');
    check(str_contains($live(['t2med_zugang' => ['aufruf' => true] + $aus]), 'Basisadresse'), 'FHIR an, Adresse fehlt: weiter ein Fehler');
    check(str_contains($live([]), 'Basisadresse'), 'Zugang unbekannt: weiter ein Fehler');
    check($live(['t2med_zugang' => ['aufruf' => true] + $aus, 't2med' => ['base_url' => 'https://t2med.example.org/fhir']]) === '', 'FHIR an mit Adresse: gültig');
} finally {
    Suite::use(null);
    exec('rm -rf ' . escapeshellarg($dir));
}
echo "Kasse ohne FHIR in Ordnung.\n";
