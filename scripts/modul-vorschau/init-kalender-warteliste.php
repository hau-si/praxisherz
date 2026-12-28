<?php
declare(strict_types=1);
// Kalender für das Bild der Warteliste und tests/browser/test_kalender_warteliste.py: vierzehn erfundene Patienten warten seit wenigen Tagen bis zu sieben Monaten, die meisten auf eine Erstvorstellung.
// Aufruf nach init.php mit VORSCHAU_DATEN=<Ordner> (scripts/bildschirmfotos-seiten.py)
$root = dirname(__DIR__, 2);
$ziel = (string)getenv('VORSCHAU_DATEN');
require_once $root . '/core/php/modul/Praxisherz.php';
require_once $root . '/modules/kalender/src/bootstrap.php';
use PraxisherzKalender\{Speicher, Terminarten, Warteliste, Zeit};
Speicher::$data = $ziel . '/kalender';
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], $ziel . '/verbindungen', $ziel . '/schluessel');
Terminarten::zeitenSpeichern($k, 'akut', array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '10-11'));
$art = [];
foreach (['Erstvorstellung' => ['30', 'person', '3', ['mo' => '8-9', 'di' => '15-16', 'do' => '9-10']], 'Gesundheitsuntersuchung' => ['20', 'herz', '7', ['mi' => '9-10']], 'Blutabnahme' => ['5', 'labor', '12', []]] as $name => [$dauer, $symbol, $farbe, $zeiten]) {
    $art[$name] = Speicher::zeile('SELECT kennung FROM terminarten WHERE name = ?', [$name])['kennung'] ?? Terminarten::speichern($k, '', ['name' => $name, 'dauer' => $dauer, 'symbol' => $symbol, 'farbe' => $farbe, 'aktiv' => '1']);
    Terminarten::zeitenSpeichern($k, $art[$name], $zeiten);
}
Speicher::tun('UPDATE terminarten SET neu = 1 WHERE kennung = ?', [$art['Erstvorstellung']]);
Warteliste::einstellen('vorschlagen', '60');
$jetzt = Zeit::jetzt();
foreach ([['Nora', 'Beispiel', '1980-05-04', 133, '0171 2345679', [], 'vm', '0', 'Erstvorstellung', ''], ['Paul', 'Probe', '1958-11-20', 100, '', [], '', '183', 'Erstvorstellung', 'Bitte auf dem Festnetz anrufen'],
    ['Lena', 'Musterfrau', '1991-03-06', 64, '0151 23456785', ['2', '4'], 'nm', '0', 'Erstvorstellung', ''], ['Ute', 'Muster', '1975-02-01', 4, '0171 2345680', [], '', '28', 'Gesundheitsuntersuchung', ''],
    ['Udo', 'Neumann', '1949-08-12', 214, '0171 2345681', [], '', '0', 'Erstvorstellung', ''], ['Eva', 'Beispielmann', '1988-07-15', 50, '0171 2345682', ['5'], '', '92', 'Erstvorstellung', ''],
    ['Kim', 'Musterberg', '1995-09-30', 43, '0171 2345683', [], '', '365', 'Erstvorstellung', ''], ['Tom', 'Probst', '1963-01-19', 36, '0171 2345684', ['1'], '', '56', 'Erstvorstellung', ''],
    ['Rosa', 'Testmann', '1970-10-10', 29, '0171 2345685', [], 'vm', '0', 'Erstvorstellung', ''], ['Jan', 'Exempel', '1984-12-24', 22, '0171 2345686', [], '', '0', 'Erstvorstellung', ''],
    ['Ina', 'Vorlage', '1967-06-06', 15, '0171 2345687', [], '', '28', 'Gesundheitsuntersuchung', ''], ['Ben', 'Muster', '1956-04-18', 9, '0171 2345688', ['3'], 'vm', '56', 'Gesundheitsuntersuchung', ''],
    ['Mia', 'Beispiel', '2001-02-28', 2, '0171 2345689', [], '', '28', 'Blutabnahme', ''], ['Ole', 'Probe', '1999-11-11', 1, '0171 2345690', [], '', '28', 'Blutabnahme', '']] as [$v, $n, $geb, $seit, $handy, $tage, $h, $bis, $was, $x]) {
    Zeit::$jetzt = $jetzt - $seit * 86400;
    Warteliste::vormerken($k, ['terminart' => $art[$was], 'patient' => ['vorname' => $v, 'nachname' => $n, 'geburtsdatum' => $geb], 'handy' => $handy, 'warte_tage' => $tage, 'warte_haelfte' => $h, 'warte_bis' => $bis, 'warte_notiz' => $x], 'Carla Muster');
}
