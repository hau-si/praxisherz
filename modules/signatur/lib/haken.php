<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-signatur, nie als root): install, update, remove, busy, health.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSignatur\Speicher;

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        try { \PraxisherzSignatur\Daten::melden(sg_modul()); } catch (Throwable) { /* die Seite meldet die Pads beim nächsten Öffnen */ }
        try { \PraxisherzSignatur\Datenschutz::abgleichen(); } catch (Throwable) { /* die Patientenkarte holt es nach */ }
        echo "Signatur bereit.\n";
        exit(0);
    }
    if ($haken === 'datenschutz') {
        // Gültigkeit und Widerrufe mit dem Fragebogen abgleichen; vom Pad-Dienst angestoßen, damit es nicht am Öffnen einer Patientenkarte hängt.
        \PraxisherzSignatur\Datenschutz::abgleichen();
        exit(0);
    }
    if ($haken === 'ablage') {
        // Unterschriebene PDFs in T2med ablegen (direkt oder über die Kasse); vom Pad-Dienst angestoßen.
        $a = (string)getenv('PRAXISHERZ_AUSTAUSCH');
        if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $a) && !str_contains($a, '..')) \PraxisherzSignatur\Ablage::$austausch = $a;
        try { foreach (\PraxisherzSignatur\Druck::lauf(sg_modul()) as $zeile) echo $zeile, "\n"; } catch (Throwable $e) { echo "Druck: Fehler.\n"; }
        foreach (\PraxisherzSignatur\Ablage::lauf(static fn() => sg_fhir(), null, null, sg_modul()) as $zeile) echo $zeile, "\n";
        exit(0);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben; offene Vorgänge liegen in der Datenbank
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM vorlagen')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
