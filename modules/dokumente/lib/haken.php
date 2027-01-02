<?php
declare(strict_types=1);
// Haken des Moduls dokumente (laufen als ph-dokumente, nie als root): install, update, remove, busy, health, verarbeiten, aufbereiten, ki, akte, post.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Akte, Anliegen, Besuchsdruck, Dokumente, Faxen, Foto, Ki, KimAustausch, Mailarchiv, Patientenpost, Post, Speicher, Verarbeitung, Wissen};

$haken = (string)($argv[1] ?? '');
try {
    if ($haken === 'install' || $haken === 'update') {
        Speicher::pdo();
        Speicher::ordner('dateien');
        Speicher::ordner('scan');
        Speicher::ordner('faxablage');
        Speicher::ordner('patientenablage');
        Speicher::ordner('ausgang');
        Speicher::ordner('besuchsdruck');
        Faxen::druckerDatei();
        Ki::markeSetzen();
        Post::uebergeben();             // einmalig: Zugänge der Postfächer an die Basis (sie verteilt gleich danach)
        echo "Dokumente bereit.\n";
        exit(0);
    }
    if ($haken === 'verarbeiten') {
        // Dienst praxisherz-dokumente-verarbeiten (jede Minute, ohne Netz). Nur Zahlen ins Protokoll, nie Namen oder Inhalte.
        // Hier nur schnelle Schritte: Die Texterkennung läuft im Dienst praxisherz-dokumente-aufbereiten, den die Marke startet.
        $neu = Verarbeitung::holen();
        Verarbeitung::resteEntfernen();
        $regel = Wissen::vorlegen() + Wissen::ablaufen();
        Verarbeitung::vorschauAufraeumen();
        \PraxisherzDokumente\Textbausteine::aufraeumen();
        $weg = Dokumente::aufraeumen() + Faxen::aufraeumen() + Foto::aufraeumen();
        $vergessen = Wissen::aufraeumen();
        if ($vergessen) echo "Gelernte Absender: $vergessen gelöscht.\n";
        // Fax-Ausgang: Ordner „Fax-Ausgang“ übernehmen, Faxdrucker mit „sofort“ senden, Berichte der Telefonanlage abholen.
        $faxNeu = Faxen::ordnerHolen();
        $faxLos = Faxen::sofortSenden();
        $faxFertig = Faxen::abgleichen();
        // E-Mail-Anliegen: Anhänge, die im Telefon „In den Posteingang“ bekamen, übernehmen; liegen gebliebene nach 30 Tagen löschen
        $ausAnliegen = Anliegen::uebernahmen();
        if ($ausAnliegen) echo "Aus E-Mail-Anliegen übernommen: $ausAnliegen.\n";
        Anliegen::aufraeumen();
        Verarbeitung::markeSetzen();        // erst jetzt: auch übernommene Anhänge werden gleich aufbereitet
        // Drucker „Hausbesuch“: Marke setzen, solange etwas wartet; nach 7 Tagen ohne Annahme durch die Basis löschen
        $liegen = Besuchsdruck::pflege(dk_modul());
        if ($liegen) echo "Ausdrucke für Hausbesuche: $liegen nach 7 Tagen gelöscht.\n";
        // E-Mail-Archiv: Stand aus dem Telefon (beantwortet, erledigt, gelöscht) übernehmen, alte Werbung in den Papierkorb
        $mailStand = Mailarchiv::telefonStand();
        $mailWeg = Mailarchiv::aufraeumen();
        if ($mailStand || $mailWeg) echo "E-Mail-Archiv: $mailStand aus dem Telefon, $mailWeg alte Werbung.\n";
        // Spamfilter: Entscheidungen aus dem Telefon lernen („Als Spam“, „Kein Spam“, beantwortet, erledigt)
        $gelernt = \PraxisherzDokumente\Spamfilter::rueckmeldungen();
        if ($gelernt) echo "Spamfilter: aus $gelernt Entscheidungen gelernt.\n";
        // Postfächer der Basis: neue aufnehmen, entfernte vergessen; setzt die Marke für den Abruf
        Post::abgleichen();
        \PraxisherzDokumente\Anliegen::wiederAnbieten();       // ganze Anliegen aus dem Telefon annehmen
        // KIM-Anliegen: dem Telefon sagen, ob Antworten und „An T2med geben“ gerade gehen; ohne Abruf werden Aufträge abgelehnt statt vergessen
        KimAustausch::anbieten();
        if (!is_file(Post::marke())) KimAustausch::ablehnen();
        KimAustausch::aufraeumen();
        // Per GDT Übergebenes: Rückmeldung vom PC übernehmen; nicht Angekommenes steht danach wieder offen
        [$da, $nicht] = \PraxisherzDokumente\Uebergabe::abgleichen(dk_modul());
        \PraxisherzDokumente\Uebergabe::aufraeumen(dk_modul());
        if ($da || $nicht) echo "GDT: $da am PC geschrieben" . ($nicht ? ", $nicht nicht angekommen und wieder offen" : '') . ".\n";
        Akte::markeSetzen();            // Antworten, die noch in die Akte gehören (Dienst akte)
        // Gemerkte Empfänger ans Verzeichnis der Praxis melden, bis sie dort stehen
        $buch = Faxen::buchMelden();
        if ($buch) echo "Fax-Empfänger: $buch an das Verzeichnis gemeldet.\n";
        // E-Mails an Patienten: nach verschickter E-Mail das Passwort per SMS
        $mailFertig = Patientenpost::abgleichen(dk_modul());
        // Befund mitgeteilt: Ergebnis der SMS und E-Mails holen; Gescheitertes öffnet das Dokument wieder
        \PraxisherzDokumente\Mitteilen::abgleichen(dk_modul());
        \PraxisherzDokumente\MailAntwort::abgleichen(dk_modul());
        \PraxisherzDokumente\Merkblatt::abgleichen(dk_modul());
        if ($mailFertig) echo "E-Mails an Patienten: $mailFertig fertig.\n";
        if (Verarbeitung::$neueFaxe > 0 && Faxen::mailAdressen()) Faxen::eingangMelden(dk_modul(), Verarbeitung::$neueFaxe);
        if ($regel) echo "Regeln: $regel Dokumente vorgelegt oder abgelaufen.\n";
        if ($neu || $weg) echo "Dokumente: $neu neu, $weg aufgeräumt.\n";
        if ($faxNeu || $faxLos || $faxFertig) echo "Fax: $faxNeu aus dem Ordner, $faxLos vom Drucker gesendet, $faxFertig fertig.\n";
        exit(0);
    }
    if ($haken === 'aufbereiten') {
        // Dienst praxisherz-dokumente-aufbereiten (über die Marke aufbereiten.an, ohne Netz, niedrige Priorität)
        $fertig = Verarbeitung::lauf();
        if ($fertig) echo "Dokumente: $fertig aufbereitet.\n";
        if (Verarbeitung::$besuchsdrucke) echo 'Ausdrucke für Hausbesuche: ' . Verarbeitung::$besuchsdrucke . " an die Basis gegeben.\n";
        exit(0);
    }
    if ($haken === 'ki') {
        // Dienst praxisherz-dokumente-ki (jede Minute, nur mit Marke ki.an).
        // Dokumente erfassen und neue E-Mails einordnen (Art, Tags, Dringlichkeit, Ordner). Solange etwas wartet und die KI da ist, eine knappe
        // Minute lang nachsehen, damit Ergebnisse gleich erscheinen; ist sie aus, bleibt alles in der Warteschlange der Basis.
        $k = dk_modul();
        $ende = time() + 50;
        $ok = $fehler = $mok = $mfehler = 0;
        while (true) {
            $a = Ki::lauf($k);
            $b = Mailarchiv::kiLauf($k);
            [$ok, $fehler, $mok, $mfehler] = [$ok + $a[0], $fehler + $a[1], $mok + $b[0], $mfehler + $b[1]];
            if ((!$a[2] && !$b[2]) || Ki::ruht($k) || time() >= $ende) break;
            sleep(4);
        }
        // Antwortvorschläge für Anfragen von Pflegeheim und Pflegedienst vorbereiten (nur Vorschläge, gesendet wird nie von selbst)
        Ki::antwortenVorbereiten($k);
        if ($mok || $mfehler) echo "KI: $mok E-Mails eingeordnet, $mfehler fehlgeschlagen.\n";
        if ($ok || $fehler) echo "KI: $ok erfasst, $fehler fehlgeschlagen.\n";
        exit(0);
    }
    if ($haken === 'akte') {
        // Dienst praxisherz-dokumente-akte (jede Minute, nur mit Marke akte.an): angekommene Antworten auf Faxe in die T2med-Akte schreiben. Nur Zahlen ins Protokoll.
        [$gut, $hand] = Akte::antwortenLauf(dk_modul());
        if ($gut || $hand) echo "Antworten in die Akte: $gut geschrieben" . ($hand ? ", $hand von Hand abzulegen" : '') . ".\n";
        exit(0);
    }
    if ($haken === 'post') {
        // Dienst praxisherz-dokumente-post (jede Minute, nur mit Marke post.an): E-Mail- und KIM-Postfächer abrufen. Nur Zahlen ins Protokoll.
        [$neu, $fehler] = Post::lauf(dk_modul());
        // eArztbriefe: Patient aus dem Brief gleich in T2med suchen (nach der Aufbereitung, die ohne Netz läuft).
        $brief = Akte::briefeZuordnen(dk_modul());
        if (Post::$geantwortet || Post::$gescheitert) echo 'Antworten per KIM: ' . Post::$geantwortet . ' gesendet, ' . Post::$gescheitert . " nicht ausgeführt.\n";
        if ($neu || $fehler) echo "Postfächer: $neu neue Dokumente" . ($fehler ? ", $fehler mit Fehler" : '') . ".\n";
        if ($brief) echo "Arztbriefe: $brief Patienten in T2med gefunden.\n";
        exit(0);
    }
    if ($haken === 'remove') {
        // Daten bleiben erhalten; der KIM-Filter ist ohne diese Datei aus (die Oberfläche schreibt sie aus der Einstellung neu)
        @unlink(Speicher::$data . '/kimfilter.json');
        exit(0);
    }
    if ($haken === 'busy') {
        // T2med holt oder sendet gerade über den KIM-Filter: Der Dienst hält dafür diese Sperre
        $f = @fopen(dk_modul()::fluechtig(Speicher::$data) . '/kimfilter.lock', 'r');
        if ($f && !flock($f, LOCK_EX | LOCK_NB)) exit(75);
    }
    if ($haken === 'busy') exit(is_file(Speicher::$data . '/.verarbeiten.lock') && !Verarbeitung::frei() ? 75 : 0);   // kein Update mitten in der Aufbereitung
    if ($haken === 'health') {
        // KIM-Filter: Programm und Bibliotheken müssen sich laden lassen, sonst bekäme T2med nach dem Update keine KIM-Nachrichten
        if (is_file(Speicher::$data . '/kimfilter.json')) {
            $p = @proc_open(['/usr/bin/python3', '-B', __DIR__ . '/kimfilter.py', '--pruefen'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
            if (is_resource($p)) foreach ($rohre as $r) stream_get_contents($r);
            if (!is_resource($p) || proc_close($p) !== 0 || !is_executable('/usr/bin/openssl')) { echo "Der KIM-Filter lässt sich nicht starten.\n"; exit(1); }
        }
        foreach (['pdo_sqlite', 'mbstring', 'gd', 'curl', 'sodium'] as $ext) {
            if (!extension_loaded($ext)) { echo "PHP-Erweiterung fehlt: $ext\n"; exit(1); }
        }
        foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext', '/usr/bin/tesseract'] as $prog) {
            if (!is_executable($prog)) { echo "Programm fehlt: $prog\n"; exit(1); }
        }
        // Für TIFF-Anhänge von KIM-Nachrichten (lib/umwandeln.py)
        if (Verarbeitung::programm(['/usr/bin/python3', '-I', '-B', '-c', 'import PIL.Image'])[0] !== 0) { echo "Paket fehlt: python3-pil\n"; exit(1); }
        Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn();
        exit(0);
    }
    echo "Unbekannter Haken.\n";
    exit(2);
} catch (Throwable $e) {
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}
