<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-doku, nie als root): install, update, remove, busy, health; dazu „ki“ und „pflege“ aus den Diensten.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDoku\{Akte, AufgabenModul, Aufnahmen, Ki, Sitzungen, Speicher};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        Ki::markeSetzen();
        echo "Doku bereit.\n";
        exit(0);
    }
    if ($haken === 'ki') {
        // Dienst praxisherz-doku-ki (jede Minute, nur mit Marke ki.an): eine knappe Minute lang nachsehen, damit Texte gleich erscheinen
        $k = doku_modul();
        $ende = time() + 50;
        while (Ki::lauf($k) && time() < $ende) sleep(3);
        exit(0);
    }
    if ($haken === 'pflege') {
        $k = doku_modul();
        Aufnahmen::altesWeg(time());
        Akte::quittungen($k);
        $n = Sitzungen::aufraeumen($k);
        AufgabenModul::melden();          // falls das Modul Aufgaben erst später dazukam
        if ($n) echo "Nach Ablauf der Frist gelöscht: $n Gespräche.\n";
        exit(0);
    }
    if ($haken === 'remove') exit(0); // Daten bleiben erhalten
    if ($haken === 'busy') {
        if (Aufnahmen::beschaeftigt()) { echo "Es wird gerade ein Gespräch aufgenommen oder in Text umgewandelt.\n"; exit(1); }
        exit(0);
    }
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'curl', 'mbstring', 'openssl', 'sodium'] as $ext) if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        Speicher::pdo()->query('SELECT COUNT(*) FROM sitzungen')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . get_class($e) . "\n";
    exit(1);
}
