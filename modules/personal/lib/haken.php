<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-personal, nie als root): install, update, remove, busy, health; dazu „erinnern“ (Timer, einmal am Tag).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Fristen, Speicher};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        \PraxisherzPersonal\Qualifikationen::melden();
        echo "Personal bereit.\n";
        exit(0);
    }
    if ($haken === 'remove') { \PraxisherzPersonal\Besetzungsplan::entfernen(); \PraxisherzPersonal\Qualifikationen::entfernen(); \PraxisherzPersonal\Ausgestempelt::entfernen(); exit(0); } // Daten bleiben erhalten
    if ($haken === 'busy') exit(0);
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'mbstring', 'sodium'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn();
        exit(0);
    }
    if ($haken === 'erinnern') {
        // Neue Fristen per E-Mail an die Praxisleitung (über den Nachrichten-Ausgang der Basis). Ohne Adressen oder ohne E-Mail der Basis bleibt
        // alles ungemeldet liegen und geht raus, sobald beides eingerichtet ist.
        // Zuerst die Löschfrist der Arbeitszeiten (Einstellungen → Aufbewahrung); ohne eingetragene Frist geschieht nichts.
        try { \PraxisherzPersonal\Abschluss::aufraeumen(); } catch (\Throwable $e) { error_log('personal: Aufbewahrung: ' . get_class($e)); }
        // Verbandbuch: nach fünf Jahren löschen (fest). Nichts davon ins Protokoll, auch nicht die Zahl.
        try { \PraxisherzPersonal\Verbandbuch::aufraeumen(); } catch (\Throwable $e) { error_log('personal: Aufbewahrung Verbandbuch: ' . get_class($e)); }
        // Weitere Anträge: ein Jahr nach der Entscheidung (fest).
        try { \PraxisherzPersonal\Antraege::aufraeumen(); } catch (\Throwable $e) { error_log('personal: Aufbewahrung Anträge: ' . get_class($e)); }
        // Lehrpraxis: zehn Jahre nach dem Praktikum, ohne Zusage früher (fest); auch hier keine Zahl und kein Name.
        try { \PraxisherzPersonal\Lehrpraxis::aufraeumen(); } catch (\Throwable $e) { error_log('personal: Aufbewahrung Lehrpraxis: ' . get_class($e)); }
        // Prüfwerte der Zeiterfassung ins Systemprotokoll (nur Zahl der Zeilen und Prüfwert, nie Namen oder Zeiten): Dort kann das Modul nichts ändern.
        try {
            foreach (\PraxisherzPersonal\Kette::stand() as $t => $s) echo 'personal: ' . $t . ' ' . ($s['ok'] ? $s['zahl'] . ' Zeilen, Prüfwert ' . ($s['kopf'] !== '' ? $s['kopf'] : '-') : 'KETTE VERÄNDERT ab Zeile ' . $s['fehler']) . "\n";
        } catch (\Throwable $e) { error_log('personal: Kette: ' . get_class($e)); }
        try { \PraxisherzPersonal\Lehrpraxis::anmeldungenUebernehmen(); \PraxisherzPersonal\Lehrpraxis::wochenMelden(); \PraxisherzPersonal\Unterschrift::einsammeln(); } catch (\Throwable $e) { error_log('personal: Lehrpraxis: ' . get_class($e)); }
        // Stellen an die Homepage, neue Bewerbungen von dort (mit Eingangsbestätigung per E-Mail, wenn eingeschaltet), alte Absagen löschen.
        try {
            $km = pe_modul();
            $sendenB = $km->nachrichtenBereit()['mail'] ? static fn(string $an, string $betreff, string $text) => $km->mailSenden([$an], $betreff, $text) : null;
            \PraxisherzPersonal\Bewerbungen::aufraeumen();
            \PraxisherzPersonal\Bewerbungen::stellenMelden();
            \PraxisherzPersonal\Bewerbungen::einsammeln($sendenB, (string)($km->praxis()['name'] ?: Speicher::einstellung('praxis_name', '')));
        } catch (\Throwable $e) { error_log('personal: Bewerbungen: ' . get_class($e)); }
        \PraxisherzPersonal\Einspringen::abgleichen(pe_modul());
        \PraxisherzPersonal\Urlaub::abwesendMelden();   // Vertretung im Modul Dokumente, Telefon, QM und Besetzung im Modul Kalender: Zeitraum rückt jeden Tag weiter
        \PraxisherzPersonal\Qualifikationen::melden();   // wer gestern ausgeschieden ist, zählt nicht mehr
        $an = Fristen::mailAdressen();
        if (!$an) exit(0);
        $k = pe_modul();
        $merken = static fn(string $job, string $fehler = '') => method_exists($k, 'nachrichtMerken') ? $k->nachrichtMerken(Speicher::$data . '/erinnerung-letzte.json', $job, $fehler) : null;
        if (!$k->nachrichtenBereit()['mail']) { $merken('', 'E-Mail ist in der Basis nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).'); exit(0); }
        $p = Speicher::pdo();
        $p->beginTransaction();   // scheitert das Ablegen, bleiben die Fristen ungemeldet
        $mail = Fristen::mail((string)($k->verbindung('nachrichten')['praxis'] ?? ''));
        if (!$mail) { $p->rollBack(); exit(0); }
        try {
            $merken($k->mailSenden($an, $mail['betreff'], $mail['text']));
            $p->commit();
        } catch (Throwable $e) {
            $p->rollBack();
            $merken('', $e->getMessage());
            echo "Erinnerung nicht verschickt.\n";
            exit(1);
        }
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
