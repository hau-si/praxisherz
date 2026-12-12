<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-sono, nie als root): install, update, remove, busy, health; dazu „ablage“ (vom Dienst praxisherz-sono-dicom angestoßen).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Speicher, Studien, Uebertragung};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        foreach (['warteliste', 'eingang', 'studien', 'import'] as $o) if (!is_dir(Speicher::$data . '/' . $o)) mkdir(Speicher::$data . '/' . $o, 0700, true);
        echo "Sono bereit.\n";
        exit(0);
    }
    if ($haken === 'ablage') {
        // Nur Zahlen ins Protokoll, nie Namen.
        $n = Uebertragung::ablage(sono_modul());
        if ($n > 0) echo "Netzwerkordner: $n Dateien übergeben.\n";
        Studien::aufraeumen();
        exit(0);
    }
    if ($haken === 'remove') exit(0); // Daten bleiben erhalten
    if ($haken === 'busy') {
        // Während Bilder ankommen oder gewandelt werden, kein Update
        $wartend = count(glob(Speicher::$data . '/eingang/*') ?: []);
        if ($wartend > 0) { echo "Es kommen gerade Bilder vom Sonogerät an.\n"; exit(1); }
        exit(0);
    }
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'curl', 'mbstring', 'openssl', 'sodium', 'gd'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        foreach (['/usr/bin/wlmscpfs', '/usr/bin/storescp', '/usr/bin/ffmpeg'] as $p) if (!is_file($p)) { echo "Programm fehlt: $p\n"; exit(1); }
        Speicher::pdo()->query('SELECT COUNT(*) FROM studien')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . get_class($e) . "\n";
    exit(1);
}
