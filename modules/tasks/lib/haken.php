<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-tasks, nie als root): install, update, remove, busy, health.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTasks\Speicher;

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        // Abhak-Einträge und Tageswahlen nach drei Jahren entfernen (Datensparsamkeit; Wartungen im Gerätebuch bleiben).
        Speicher::pdo()->prepare('DELETE FROM erledigt WHERE zeit < ?')->execute([time() - 3 * 366 * 86400]);
        Speicher::pdo()->prepare('DELETE FROM wahl WHERE datum < ?')->execute([date('Y-m-d', time() - 400 * 86400)]);
        echo "Aufgaben bereit.\n";
        exit(0);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM aufgaben')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
