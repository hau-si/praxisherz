<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-auswertung, nie als root): install, update, remove, busy, health.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{DmpEinladung, Einst, Lieferstand, Listenzahlen, Pakete, Patienten, Speicher};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') { Speicher::pdo(); try { Lieferstand::melden(aw_modul()); Patienten::packen(aw_modul()); } catch (Throwable) { /* der Stand kommt mit dem nächsten Aufruf, das Paket mit dem nächsten Rechnen */ } echo "Auswertung bereit.\n"; exit(0); }
    if ($haken === 'pflege') {      // einmal am Tag, nur solange es Hinweise je Patient gibt
        date_default_timezone_set('Europe/Berlin');
        Einst::landAbgleichen(aw_modul()); $t = Patienten::pflege(aw_modul()); if ($t !== '') echo $t, "\n";
        if (($n = DmpEinladung::lauf(aw_modul())) > 0) echo "Zum Kontrolltermin eingeladen: $n\n";
        Listenzahlen::melden(aw_modul(), true);
        exit(0);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring'] as $ext) if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        if (!Pakete::faecher()) { echo "Pakete fehlen.\n"; exit(1); }
        // Nur das Mitgelieferte: Geladenes und Bestand zeigen ihre Fehler in den Einstellungen, eine Aktualisierung scheitert daran nicht
        Pakete::alle($fehler); $fehler = array_filter($fehler, static fn(string $n): bool => preg_match('/^(geladen|bestand): /', $n) !== 1, ARRAY_FILTER_USE_KEY);
        if ($fehler) { echo 'Regelpaket nicht lesbar: ' . implode(', ', array_keys($fehler)) . "\n"; exit(1); }
        Speicher::zahl('SELECT COUNT(*) FROM einlesungen');
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    if ($haken === 'pflege') { fwrite(STDERR, 'Pflege: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"); exit(1); }
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
