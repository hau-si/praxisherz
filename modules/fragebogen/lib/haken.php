<?php
declare(strict_types=1);
// Haken des Moduls (laufen als ph-fragebogen, nie als root): install, update, remove, busy, health; dazu „abgleich“ (Dienst praxisherz-fragebogen-abgleich, jede Minute).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Einladungen, Speicher};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        Boegen::musterAnlegen();
        // Datenschutz-Unterschriften schon ausgefüllter Bögen merken, bevor abgelaufene gelöscht werden
        try { PraxisherzFragebogen\Datenschutz::nachtragen(fb_modul(), 100000); PraxisherzFragebogen\Datenschutz::abgleichen(); } catch (Throwable) { /* der Abgleich holt es nach */ }
        try { PraxisherzFragebogen\Abrechnung::bereitstellen(); } catch (Throwable) { /* ebenso */ }
        Einladungen::aufraeumen();
        echo "Fragebogen bereit.\n";
        exit(0);
    }
    if ($haken === 'abgleich') {
        // Nur Zahlen ins Protokoll, nie Namen oder Inhalte.
        Speicher::pdo();
        // Abgleich und Ablage sind getrennte Schritte: Scheitert der Abgleich unerwartet, läuft die Ablage trotzdem (und umgekehrt beim nächsten Lauf).
        $abgleichFehler = null;
        // Angeforderte Fragebögen „Versand und Einwilligung“ (Praxis → Verzeichnis, Dokumente) vor dem Abgleich anlegen und verschicken.
        try {
            $n = PraxisherzFragebogen\Zentral::auftraege(fb_modul(), Speicher::wert('praxis'));
            if ($n > 0) echo 'Einwilligung: ' . $n . " Fragebögen geschickt\n";
        } catch (Throwable $x) { echo 'Einwilligung: Fehler ' . get_class($x) . "\n"; }
        // Kurzfragebögen, die das Modul Telefon am Anliegen angefordert hat: gehen mit demselben Abgleich in den Briefkasten.
        try {
            PraxisherzFragebogen\Kurzbogen::bereitstellen(fb_modul());
            $n = PraxisherzFragebogen\Kurzbogen::auftraege(fb_modul(), Speicher::wert('praxis'));
            $n += PraxisherzFragebogen\Kurzbogen::fuerKalender(static function (): int {
                PraxisherzFragebogen\Kurzbogen::bereitstellen(fb_modul());
                $n = PraxisherzFragebogen\Kurzbogen::auftraege(fb_modul(), Speicher::wert('praxis'));
                PraxisherzFragebogen\Kurzbogen::aenderungen(fb_modul());      // Termin abgesagt oder Patient zugeordnet
                return $n;
            });
            if ($n > 0) echo 'Kurzfragebögen: ' . $n . " geschickt\n";
        } catch (Throwable $x) { echo 'Kurzfragebögen: Fehler ' . get_class($x) . "\n"; }
        PraxisherzFragebogen\Kurzbogen::auswertungMelden();      // Auswahl der Bögen auf der DMP-Seite
        try {
            $s = Einladungen::abgleichen(fb_modul(), Speicher::wert('praxis'));
            if ($s['neu'] > 0 || $s['verworfen'] > 0 || !$s['ok']) echo ($s['ok'] ? 'Fragebögen: ' . $s['neu'] . ' neu, ' . $s['verworfen'] . ' verworfen' : 'Briefkasten: ' . $s['meldung']) . "\n";
        } catch (Throwable $x) {
            $abgleichFehler = $x;
            echo 'Abgleich: Fehler ' . get_class($x) . "\n";
            // Auch das soll das Team sehen: Sonst stünde der letzte gute Stand da, und Antworten blieben still liegen.
            try { PraxisherzFragebogen\Postfach::festhalten(false, 'Der Abgleich ist unerwartet abgebrochen. Bitte Praxisherz aktualisieren und, wenn es bleibt, die Diagnose schicken.'); } catch (Throwable) { /* Datenbank selbst gestört */ }
        }
        try {
            // Liegengebliebene Meldungen an das Verzeichnis (Einwilligung, Versandwunsch) nachholen.
            $nach = PraxisherzFragebogen\Zentral::nachholen(fb_modul());
            if ($nach > 0) echo 'Verzeichnis: ' . $nach . " nachgemeldet\n";
            PraxisherzFragebogen\Vorsorge::nachholen(fb_modul());      // neue Patienten: inzwischen mit Nummer?
            // „Daten prüfen“: Tablets für die Auswahl je PC, Liegengebliebenes nachholen.
            PraxisherzFragebogen\Daten::geraeteMelden(fb_modul());
            $nach = PraxisherzFragebogen\Daten::nachholen(fb_modul(), fb_fhir());
            if ($nach > 0) echo 'Daten prüfen: ' . $nach . " nach T2med\n";
        } catch (Throwable $x) {
            $abgleichFehler ??= $x;
            echo 'Nacharbeit: Fehler ' . get_class($x) . "\n";
        }
        try {
            PraxisherzFragebogen\Kurzbogen::melden(fb_modul());
            PraxisherzFragebogen\Kurzbogen::fuerKalender(static fn(): int => PraxisherzFragebogen\Kurzbogen::melden(fb_modul()));
        } catch (Throwable $x) { echo 'Kurzfragebögen: Fehler ' . get_class($x) . "\n"; }
        // Echtheitsprüfung des Briefkastens (zufällig alle 20–90 Minuten); Fehler dürfen den Abgleich nie stören.
        try { PraxisherzFragebogen\Pruefung::lauf(); } catch (Throwable) { echo "Briefkastenprüfung: Fehler\n"; }
        // Automatisch nach T2med (nur mit gültigem Zugang aus einem Start in T2med); nur Zahlen ins Protokoll.
        $u = PraxisherzFragebogen\Uebertragung::automatisch(fb_modul(), fb_fhir(), Speicher::wert('praxis'));
        if ($u['abgelegt'] + $u['kontakt'] + $u['fehler'] > 0) echo 'T2med: ' . $u['abgelegt'] . ' abgelegt, ' . $u['kontakt'] . ' Kontaktdaten, ' . $u['fehler'] . ' Fehler' . "\n";
        // Hochgeladene Dokumente holen und zu PDF machen; zuletzt, denn das kann dauern. Der Abgleich bestätigt sie dem Briefkasten beim nächsten Lauf.
        try {
            ini_set('memory_limit', '512M');      // ein Foto mit 50 Millionen Bildpunkten braucht allein 200 MB
            $a = PraxisherzFragebogen\Anlagen::abholen(fb_modul());
            if ($a['neu'] + $a['fehlt'] > 0 || $a['hinweis'] !== '') echo 'Dokumente: ' . $a['neu'] . ' geholt, ' . $a['fehlt'] . ' nicht übernommen, ' . $a['offen'] . ' warten' . ($a['hinweis'] !== '' ? ' (' . $a['hinweis'] . ')' : '') . "\n";
        } catch (Throwable $x) { echo 'Dokumente: Fehler ' . get_class($x) . "\n"; }
        exit($abgleichFehler === null ? 0 : 1);
    }
    if ($haken === 'remove' || $haken === 'busy') exit(0); // Daten bleiben erhalten
    if ($haken === 'health') {
        foreach (['pdo_sqlite', 'curl', 'mbstring', 'openssl', 'sodium', 'gd'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . get_class($e) . "\n";
    exit(1);
}
