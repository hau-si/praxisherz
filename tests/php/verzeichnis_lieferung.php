<?php
declare(strict_types=1);
// Lieferung „verzeichnis“ des Agents: Format, Beispiel, was nicht hineindarf, Teile. Alles erfunden.
require __DIR__ . '/lib.php';
use Praxisherz\Core\VerzeichnisLieferung;

function beispiel(): string { return (string)file_get_contents(__DIR__ . '/t2med-verzeichnis.json'); }
function nein(callable $fn, string $was): string { try { $fn(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } throw new RuntimeException("angenommen: $was"); }

function test_beispiel(): void {
    $d = VerzeichnisLieferung::lesen(beispiel()); $a = VerzeichnisLieferung::zusammen([$d])['patienten'];
    check($d['zuordnung'] === substr(hash_file('sha256', dirname(__DIR__, 2) . '/core/client/starter/testdaten/zuordnung-demo.json'), 0, 16), 'Prüfwert der Zuordnung');
    check($a['1002']['hzv'][0]['stand'] === 'bestaetigt' && $a['1005']['hzv'][0]['stand'] === 'nicht' && !isset($a['1008']['hzv']) && $a['1001']['hzv'] === [], 'Stand der Teilnahme');
    check($a['1004']['pflegegrad'] === 3 && !isset($a['1001']['pflegegrad']) && !str_contains(beispiel(), 'Geheim'), 'nur Eingetragenes, keine Bemerkungen');
}
function test_abgelehnt(): void {
    $faelle = [
        'Zone' => fn(array &$x) => $x['patienten'][0]['zone'] = 0, 'Kilometer' => fn(array &$x) => $x['patienten'][0]['km'] = 0, 'Bemerkung zur Nummer' => fn(array &$x) => $x['patienten'][0]['telefon'][0]['notiz'] = 'Beispiel',
        'Diagnose' => fn(array &$x) => $x['patienten'][0]['diagnosen'] = ['I10.90'], 'Text als Telefonnummer' => fn(array &$x) => $x['patienten'][0]['telefon'][0]['nummer'] = 'Beispiel anrufen',
        'Steuerzeichen im Namen' => fn(array &$x) => $x['patienten'][0]['nachname'] = "Bei\tspiel", 'Leerzeichen am Rand' => fn(array &$x) => $x['patienten'][0]['nachname'] = 'Beispiel ', 'Zeilenende' => fn(array &$x) => $x['patienten'][0]['nachname'] = "Beispiel\n",
        'leere Liste statt fehlend' => fn(array &$x) => $x['patienten'][1]['telefon'] = [], 'Pflegegrad 0' => fn(array &$x) => $x['patienten'][0]['pflegegrad'] = 0, 'nicht chronisch' => fn(array &$x) => $x['patienten'][0]['chronisch'] = false,
        'Nummer 0' => fn(array &$x) => $x['patienten'][0]['nr'] = '0', 'Patient doppelt' => fn(array &$x) => $x['patienten'][1]['nr'] = '1001', 'Tag gibt es nicht' => fn(array &$x) => $x['patienten'][0]['geburt'] = '1980-02-31',
        'geboren nach dem Stand' => fn(array &$x) => $x['patienten'][0]['geburt'] = '2027-01-01', 'gestorben vor der Geburt' => fn(array &$x) => $x['patienten'][0]['gestorben'] = '1979-01-01',
        'beantragt' => fn(array &$x) => $x['patienten'][1]['hzv'][0]['stand'] = 'beantragt', 'aktiv in einem früheren Quartal' => fn(array &$x) => $x['patienten'][1]['hzv'][0]['stand'] = 'aktiv', 'Vertrag mit Fassung' => fn(array &$x) => $x['patienten'][1]['hzv'][0]['v'] = 'AOK_XX_HZV_S15',
        'Vertrag doppelt' => fn(array &$x) => $x['patienten'][1]['hzv'][] = $x['patienten'][1]['hzv'][0], 'andere Art' => fn(array &$x) => $x['art'] = 'praxisherz-auswertung-summen', 'Teil über der Zahl der Teile' => fn(array &$x) => $x['nr'] = 2,
    ];
    foreach ($faelle as $was => $tun) {
        $x = json_decode(beispiel(), true); $tun($x); $m = nein(fn() => VerzeichnisLieferung::lesen((string)json_encode($x)), $was);
        check(!preg_match('/beispiel|spiel|100\d|19\d\d|2027/iu', $m), "$was: Meldung verrät nichts: $m");
    }
    foreach (['', '[]', '{', 'null'] as $t) nein(fn() => VerzeichnisLieferung::lesen($t), 'kein Verzeichnis');
}
function test_teile(): void {
    $d = VerzeichnisLieferung::lesen(beispiel()); $a = ['von' => 2] + $d; $a['patienten'] = array_slice($d['patienten'], 0, 5); $b = ['nr' => 2] + $a; $b['patienten'] = array_slice($d['patienten'], 5);
    check(VerzeichnisLieferung::zusammen([$b, $a]) === VerzeichnisLieferung::zusammen([$d]), 'zwei Teile');
    foreach ([[], [$a], [$a, $a], [$a, ['zuordnung' => str_repeat('0', 16)] + $b], [$a, ['patienten' => $a['patienten']] + $b]] as $i => $t) nein(fn() => VerzeichnisLieferung::zusammen($t), "Teile $i");
}
function test_pruefer_gleich_wie_im_modul(): void {
    $ohne = static fn(string $f): string => (string)preg_replace(['~/\*\*.*?\*/~s', '/^namespace .*$/m'], '', (string)file_get_contents(dirname(__DIR__, 2) . $f), 1);
    check(str_replace('namespace Praxisherz\Core;', 'namespace PraxisherzAuswertung;', (string)file_get_contents(dirname(__DIR__, 2) . '/core/php/Huelle.php')) === (string)file_get_contents(dirname(__DIR__, 2) . '/modules/auswertung/src/Huelle.php'), 'Huelle.php in Basis und Auswertung gleich');
    check($ohne('/core/php/Schema.php') === $ohne('/modules/auswertung/src/Schema.php'), 'Schema.php in Basis und Auswertung gleich');
}
run_tests();
