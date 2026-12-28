<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-homepage, nie als root): install, update, remove, busy, health; dazu „zeiten“ (Dienst praxisherz-homepage-zeiten),
// „anfragen“ (Dienst praxisherz-homepage-anfragen, jede Minute; legt dabei auch die Google-Beiträge ab) und „termine“ (Dauerdienst, solange der Kalender Akuttermine online anbietet).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzHomepage\{Anfragen, Bewerbungen, Google, Homepage, Speicher, Termine, Zeiten};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        // Neue Fassung: einmal neu übertragen (Dienst „anfragen“, in der nächsten Minute), damit neue Felder nicht erst mit der nächsten Änderung ankommen.
        if ($haken === 'update') Speicher::setzen('praxis_web_neu', '1');
        echo "Homepage bereit.\n";
        exit(0);
    }
    if ($haken === 'zeiten') {
        // Dienst praxisherz-homepage-zeiten: Öffnungszeiten der Basis haben sich geändert → bei neuem Stand übertragen.
        Speicher::pdo();
        echo Zeiten::abgleich(hp_modul()) . "\n";
        Google::abgleich(hp_modul());
        Zeiten::melden(hp_modul());
        exit(0);
    }
    if ($haken === 'termine') {
        Speicher::pdo();
        Termine::dienst(hp_modul());
        exit(0);
    }
    if ($haken === 'anfragen') {
        // Dienst praxisherz-homepage-anfragen (jede Minute): Online-Anfragen bei WordPress abholen und an das Telefon geben. Nur Zahlen ins Protokoll.
        Speicher::pdo();
        Zeiten::melden(hp_modul());        // Stand der Schließungen für die Basis
        Termine::marke();                  // bietet der Kalender Akuttermine an? Dann läuft der Dienst „termine“
        // Beiträge im Google-Profil: neue Liste ablegen, wenn sich etwas geändert hat (auch durch den Tageswechsel).
        $g = Google::abgleich(hp_modul());
        if (str_ends_with($g, 'abgelegt') || str_contains($g, 'gescheitert')) echo 'Google-Beiträge: ' . $g . "\n";
        // Terminbuchung in den Praxisdaten der Basis geändert (Anfragen::praxisMerken) oder Modul aktualisiert: neu übertragen.
        if (Speicher::wert('praxis_web_neu') === '1') {
            Speicher::setzen('praxis_web_neu', '0');
            if (Homepage::eingerichtet()) echo 'Praxisdaten: ' . (Homepage::uebertragen(hp_modul())['ok'] ? 'übertragen' : 'Übertragung gescheitert') . "\n";
        }
        // Letzte Übertragung gescheitert (Homepage kurz nicht erreichbar): alle 15 Minuten erneut, sonst stünde ein Urlaub erst nach der nächsten Änderung dort.
        $l = Homepage::stand();
        if ($l && !$l['ok'] && Homepage::eingerichtet() && time() - (int)$l['zeit'] >= 900 && Homepage::uebertragen(hp_modul())['ok']) echo "Mitteilungen: nachgeholt\n";
        // Neue Fassung des WordPress-Plugins (kommt mit dem Modul) gleich einspielen, nicht erst bei der nächsten Änderung.
        $w = Homepage::pluginNachziehen(hp_modul());
        if ($w !== '') echo 'Plugin: ' . $w . "\n";
        // Stellen aus dem Modul Personal: bei Änderung neu übertragen; Bewerbungen abholen und an Personal geben.
        $st = Bewerbungen::abgleich(hp_modul());
        if ($st !== 'unverändert') echo 'Stellen: ' . $st . "\n";
        $b = Bewerbungen::abholen(hp_modul());
        if ($b['neu'] > 0 || $b['verworfen'] > 0 || !$b['ok']) echo ($b['ok'] ? 'Bewerbungen: ' . $b['neu'] . ' neu, ' . $b['verworfen'] . ' verworfen' : 'Bewerbungen: ' . $b['meldung']) . "\n";
        $s = Anfragen::abholen(hp_modul());
        if ($s['neu'] > 0 || $s['verworfen'] > 0 || !$s['ok']) echo ($s['ok'] ? 'Online-Anfragen: ' . $s['neu'] . ' neu, ' . $s['verworfen'] . ' verworfen' : 'Online-Anfragen: ' . $s['meldung']) . "\n";
        exit(0);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'curl', 'zip', 'mbstring', 'sodium'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM mitteilungen')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
