<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-kalender, nie als root): install, update, remove, busy, health; pflege = stündlicher Dienst, online = Dauerdienst, solange Termine online buchbar sind,
// warteliste = alle fünf Minuten, solange jemand ein Angebot hat oder von selbst eines bekommen soll, erinnern = alle fünf Minuten, solange die Terminerinnerung an ist, anrufe = alle fünf Minuten, solange dafür auch angerufen wird, und gleich beim Probeanruf, absagen = jede Minute, solange Absagen auf den Versand warten, menue = Dauerdienst, solange am Telefon Akuttermine buchbar sind.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKalender\{Absage, Erinnerung, Erinnerungsanruf, ErinnerungsanrufDienst, Menue, Online, Pflege, Speicher, Terminzeiten, Warteliste};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        Terminzeiten::schreiben(kal_modul());
        Online::anstossen(kal_modul());
        Menue::anstossen(kal_modul());
        Erinnerung::markeSetzen();
        Erinnerungsanruf::markeSetzen();
        Warteliste::markeSetzen();
        echo "Kalender bereit.\n";
        exit(0);
    }
    if ($haken === 'online') {
        Online::dienst(kal_modul());
        exit(0);
    }
    if ($haken === 'menue') {
        Menue::dienst(kal_modul());
        exit(0);
    }
    if ($haken === 'erinnern') {
        $n = Erinnerung::lauf(kal_modul());
        if ($n) echo "$n Erinnerungen verschickt.\n";
        exit(0);
    }
    if ($haken === 'anrufe') {
        ErinnerungsanrufDienst::lauf(kal_modul());
        exit(0);
    }
    if ($haken === 'absagen') {
        $n = Absage::lauf(kal_modul());
        if ($n) echo "$n Absagen verschickt.\n";
        exit(0);
    }
    if ($haken === 'warteliste') {
        $n = Warteliste::lauf(kal_modul());
        if ($n) echo "$n Zeiten angeboten.\n";
        exit(0);
    }
    if ($haken === 'pflege') {
        $n = Pflege::lauf(kal_modul());
        if ($n) echo "$n vergangene Termine gelöscht.\n";
        exit(0);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring', 'sodium'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::zahl('SELECT COUNT(*) FROM terminarten');
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
