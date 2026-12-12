<?php
declare(strict_types=1);
// Haken des Moduls dokumente (laufen als ph-dokumente, nie als root): install, update, remove, busy, health, verarbeiten, ki, post.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Dokumente, Faxen, Ki, Post, Speicher, Verarbeitung};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        Speicher::ordner('dateien');
        Speicher::ordner('scan');
        Speicher::ordner('faxablage');
        Speicher::ordner('ausgang');
        Faxen::druckerDatei();
        $buch = Faxen::buchUebernehmen();
        if ($buch > 0) echo "Telefonbuch: $buch Einträge aus dem früheren Modul Fax übernommen.\n";
        Ki::markeSetzen();
        Post::markeSetzen();
        echo "Dokumente bereit.\n";
        exit(0);
    }
    if ($haken === 'verarbeiten') {
        // Dienst praxisherz-dokumente-verarbeiten (jede Minute, ohne Netz). Nur Zahlen ins Protokoll, nie Namen oder Inhalte.
        $neu = Verarbeitung::holen();
        $fertig = Verarbeitung::lauf();
        $weg = Dokumente::aufraeumen() + Faxen::aufraeumen();
        // Fax-Ausgang: Ordner „Fax-Ausgang“ übernehmen, Faxdrucker mit „sofort“ senden, Berichte der Telefonanlage abholen.
        Faxen::buchUebernehmen();
        $faxNeu = Faxen::ordnerHolen();
        $faxLos = Faxen::sofortSenden();
        $faxFertig = Faxen::abgleichen();
        if (Verarbeitung::$neueFaxe > 0 && Faxen::mailAdressen()) Faxen::eingangMelden(dk_modul(), Verarbeitung::$neueFaxe);
        if ($neu || $fertig || $weg) echo "Dokumente: $neu neu, $fertig aufbereitet, $weg aufgeräumt.\n";
        if ($faxNeu || $faxLos || $faxFertig) echo "Fax: $faxNeu aus dem Ordner, $faxLos vom Drucker gesendet, $faxFertig fertig.\n";
        exit(0);
    }
    if ($haken === 'ki') {
        // Dienst praxisherz-dokumente-ki (jede Minute, nur mit Marke ki.an).
        [$ok, $fehler, $wartet] = Ki::lauf(dk_modul());
        if ($ok || $fehler) echo "KI: $ok erfasst, $fehler fehlgeschlagen" . ($wartet ? ', KI beschäftigt' : '') . ".\n";
        exit(0);
    }
    if ($haken === 'post') {
        // Dienst praxisherz-dokumente-post (jede Minute, nur mit Marke post.an): E-Mail- und KIM-Postfächer abrufen. Nur Zahlen ins Protokoll.
        [$neu, $fehler] = Post::lauf(dk_modul());
        if ($neu || $fehler) echo "Postfächer: $neu neue Dokumente" . ($fehler ? ", $fehler mit Fehler" : '') . ".\n";
        exit(0);
    }
    if ($haken === 'remove') exit(0);   // Daten bleiben erhalten
    if ($haken === 'busy') exit(is_file(Speicher::$data . '/.verarbeiten.lock') && !Verarbeitung::frei() ? 75 : 0);   // kein Update mitten in der Aufbereitung
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring', 'gd', 'curl', 'sodium'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext', '/usr/bin/tesseract'] as $prog) {
            if (!is_executable($prog)) { echo "Programm fehlt: $prog\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
