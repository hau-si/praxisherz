<?php
declare(strict_types=1);
// Haken des Moduls telefon (laufen als ph-telefon, nie als root): install, update, remove, busy, health, ki, anrufliste.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\Anlage;

$haken = (string)($argv[1] ?? '');
date_default_timezone_set('Europe/Berlin');   // wie im Webdienst: Uhrzeiten, Praxistage und Kennungen gelten in der Zeit der Praxis
try {
    if ($haken === 'install' || $haken === 'update') {
        PraxisherzTelefon\Kim::anmelden();
        Anlage::python('status', null);   // prüft, dass python3 und der Generator laufen
        // Nach einem Update die Asterisk-Dateien aus den gespeicherten Einstellungen neu erzeugen (Vorlagen können sich ändern).
        if (Anlage::eingerichtet()) Anlage::anwenden(tf_modul());
        // Ansagen neu erzeugen (u. a. die des einfachen Ablaufs seit beta.76); läuft ein Auftrag, übernimmt das der tägliche Abgleich.
        if (Anlage::eingerichtet() && (Anlage::laden()['kienzlefon']['aktiv'] ?? false) && Anlage::ttsBereit()) {
            try { Anlage::auftrag('erzeugen'); } catch (InvalidArgumentException) {}
        }
        // Das Telefonbuch steht seit beta.128 in der Basis (Praxis → Patienten), die die Datei beim Update übernommen hat.
        if (PraxisherzTelefon\Verzeichnis::altesEntfernen()) echo "Altes Telefonbuch entfernt (steht jetzt unter Praxis → Patienten).\n";
        echo "Telefon bereit.\n";
        exit(0);
    }
    if ($haken === 'anwenden') {
        // Einstellungsdateien der Telefone und Asterisk-Dateien neu erzeugen (lib/ansagen-auftrag nach dem Laden einer Firmware über einen Link)
        if (Anlage::eingerichtet()) Anlage::anwenden(tf_modul());
        exit(0);
    }
    if ($haken === 'ki') {
        // Dienst praxisherz-telefon-ki (jede Minute): neue Anliegen automatisch an die KI. Nur Zahlen ins Protokoll, nie Inhalte.
        // Solange etwas wartet und die KI da ist, eine knappe Minute lang nachsehen; ist sie aus, bleibt alles in der Warteschlange der Basis.
        $ende = time() + 50;
        $ok = $fehler = 0;
        while (true) {
            $r = PraxisherzTelefon\Ki::automatisch(tf_modul());
            [$ok, $fehler] = [$ok + $r[0], $fehler + $r[1]];
            if (PraxisherzTelefon\Ki::$wartend === 0 || PraxisherzTelefon\Ki::ruht(tf_modul()) || time() >= $ende) break;
            sleep(4);
        }
        if ($ok || $fehler) echo "KI automatisch: $ok erledigt, $fehler fehlgeschlagen.\n";
        exit(0);
    }
    if ($haken === 'anrufliste') {
        // Dienst praxisherz-telefon-anrufliste (jede Minute): Anrufe übernehmen, Rückrufliste führen, Abgelaufenes löschen – auch wenn niemand eine Seite öffnet.
        // Jeder Schritt für sich: Scheitert einer, laufen die übrigen trotzdem. Der Ausfall steht vorn, damit ihn nichts aufhält.
        $k = tf_modul();
        $scheitert = false;
        foreach ([
            'Ausfall' => static fn() => PraxisherzTelefon\Stoerung::melden($k, Anlage::laden(), Anlage::status()),     // Beginn einer Störung merken; nach zwei Minuten auf Wunsch E-Mail oder SMS
            'Leitung' => static fn() => PraxisherzTelefon\Stoerung::nachhelfen(Anlage::laden(), Anlage::status()),     // hängende verschlüsselte Leitung neu verbinden
            'Anrufe' => static fn() => PraxisherzTelefon\Anrufer::lauf($k),
            'Rückrufe' => static fn() => PraxisherzTelefon\Gerade::abgleichen(),                 // beendete Rückrufe am Anliegen vermerken, auch wenn die Seite schon zu ist
            'Ansagen' => static fn() => PraxisherzTelefon\Ansagenstand::melden(PraxisherzTelefon\Wiedervorlage::paket($k), PraxisherzTelefon\Anrufe::basisOrdner()),     // zu Urlaub und Schließungen: Stand für die Basis
            'Telefonmenü' => static fn() => PraxisherzTelefon\Akut::melden($k, PraxisherzTelefon\Stoerung::ausgefallen(Anlage::laden(), Anlage::status())),     // Akuttermin: Zustand für den Kalender, fehlende Ansagen anstoßen
            'Anruf vor dem Termin' => static fn() => PraxisherzTelefon\Terminanruf::lauf(),       // Zustand für den Kalender, fehlende Ansagen, fälligen Anruf beginnen
            'Antworten per KIM' => static fn() => PraxisherzTelefon\Vorgaenge::kimVerschollen(),      // abgeholt, aber nie ein Stand gemeldet
            'Anhänge per KIM' => static fn() => PraxisherzTelefon\KimAnhang::aufraeumen(),           // PDFs, die niemand abgeschickt hat
            'Antworttexte' => static fn() => PraxisherzTelefon\Antworttexte::aufraeumen(),
            'Verlauf' => static fn() => PraxisherzTelefon\Kurzverlauf::lauf($k),       // kurzer Verlauf je Patient: vor dem Löschen festhalten, Abgelaufenes entfernen
        ] as $was => $schritt) try { $schritt(); } catch (Throwable $e) { $scheitert = true; echo $was . ': ' . $e->getMessage() . "\n"; }
        exit($scheitert ? 1 : 0);
    }
    if ($haken === 'remove') { PraxisherzTelefon\Kim::abmelden(); exit(0); }   // Einstellungen bleiben im Datenordner
    if ($haken === 'busy') {
        // Kein Update während eines Gesprächs oder eines Faxversands.
        $s = Anlage::status();
        exit(($s['gespraeche'] ?? 0) > 0 ? 75 : 0);
    }
    if ($haken === 'health') {
        if (!extension_loaded('mbstring') || !function_exists('sodium_crypto_secretbox')) { echo "PHP-Erweiterung fehlt.\n"; exit(1); }
        if (!is_executable('/usr/sbin/asterisk')) { echo "Asterisk fehlt (Paket asterisk).\n"; exit(1); }
        Anlage::python('status', null);
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
