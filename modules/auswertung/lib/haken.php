<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-auswertung, nie als root): install, update, remove, busy, health.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Pakete, Regelstand, Speicher};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') { Speicher::pdo(); echo "Auswertung bereit.\n"; exit(0); }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring'] as $ext) if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        if (!Pakete::liste('fach')) { echo "Pakete fehlen.\n"; exit(1); }
        Regelstand::alle($fehler);
        if ($fehler) { echo 'Regelstand nicht lesbar: ' . implode(', ', array_keys($fehler)) . "\n"; exit(1); }
        Speicher::zahl('SELECT COUNT(*) FROM einlesungen');
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
