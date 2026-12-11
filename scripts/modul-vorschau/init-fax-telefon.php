<?php
// Erfundene Beispieldaten für die Vorschau von Fax und Telefon (aus scripts/modul-vorschau/init.php, $ziel und $root sind gesetzt).
// Nur Platzhalter: Nummern aus dem Bereich 030 123…, Namen „Mustermann“/„Beispiel“, Leitung *.example.invalid, keine echten Anbieterdaten.

// Ein Brief als Bild (GD) → PDF über Fax::alsPdf, damit Vorschau und Seitenzahl echte Seiten haben.
function vorschau_brief(string $kopf, array $zeilen): string {
    $im = imagecreatetruecolor(1240, 1754);
    $weiss = imagecolorallocate($im, 255, 255, 255); $schwarz = imagecolorallocate($im, 30, 30, 30); $grau = imagecolorallocate($im, 120, 120, 120);
    imagefill($im, 0, 0, $weiss);
    // GD-Schriften sind klein: Text in eigenes Bild schreiben und vergrößert einsetzen.
    $text = static function (string $t, int $x, int $y, int $faktor, int $farbe) use ($im): void {
        $w = imagefontwidth(5) * strlen($t); $h = imagefontheight(5);
        if ($w < 1) return;
        $klein = imagecreatetruecolor($w, $h); imagefill($klein, 0, 0, imagecolorallocate($klein, 255, 255, 255));
        $rgb = imagecolorsforindex($im, $farbe);
        imagestring($klein, 5, 0, 0, $t, imagecolorallocate($klein, $rgb['red'], $rgb['green'], $rgb['blue']));
        imagecopyresampled($im, $klein, $x, $y, 0, 0, $w * $faktor, $h * $faktor, $w, $h);
    };
    $text($kopf, 110, 130, 4, $schwarz);
    imageline($im, 110, 230, 1130, 230, $grau);
    foreach ($zeilen as $i => $z) $text($z, 110, 290 + $i * 70, 3, $i === 0 ? $schwarz : $grau);
    ob_start(); imagepng($im); $png = (string)ob_get_clean();
    return KienzleFax\Fax::alsPdf($png, 'brief.png');
}

// ---- Fax ------------------------------------------------------------------------------------------------------
putenv("KIENZLE_DATEN=$ziel/fax");
putenv("KIENZLE_AUSTAUSCH=$ziel/austausch");
require $root . '/modules/fax/src/bootstrap.php';
use KienzleFax\Fax;
Fax::$data = "$ziel/fax"; Fax::$austausch = "$ziel/austausch";
if (!Fax::kontakte() && function_exists('imagecreatetruecolor')) {
    file_put_contents("$ziel/fax/einstellungen.json", json_encode(['drucker' => [['name' => 'vFax1'], ['name' => 'vFaxLabor', 'bezeichnung' => 'Labor', 'nummer' => '030 1234570']]]));
    Fax::kontaktSpeichern(0, 'Labor Beispiel', '030 1234570', 'Probenversand', true);
    Fax::kontaktSpeichern(0, 'Klinik Musterstadt, Aufnahme', '030 1234571', '', true);
    Fax::kontaktSpeichern(0, 'Apotheke am Markt', '030 1234572', '', false);
    Fax::kontaktSpeichern(0, 'Dr. med. Max Beispiel (Kardiologie)', '030 1234573', 'Befunde', false);
    Fax::kontaktSpeichern(0, 'Pflegedienst Muster', '030 1234574', '', false);
    file_put_contents("$ziel/fax/zuletzt.json", json_encode([['name' => 'Klinik Musterstadt, Aufnahme', 'nummer' => '0301234571'], ['name' => 'Apotheke am Markt', 'nummer' => '0301234572']], JSON_UNESCAPED_UNICODE));
    $t = time();
    Fax::druckAblegen('vFax1', vorschau_brief('Ueberweisung', ['Patient: Max Mustermann, geb. 01.04.1970', 'An: Kardiologie', 'Fragestellung: Belastungs-EKG', 'Dr. med. Erika Beispiel']), 'Überweisung Max Mustermann', $t - 300);
    Fax::druckAblegen('vFax1', vorschau_brief('Medikationsplan', ['Patientin: Erika Musterfrau', 'Ibuprofen 400 mg  1-0-1', 'Pantoprazol 20 mg  1-0-0']), 'Medikationsplan Erika Musterfrau', $t - 1800);
    Fax::druckAblegen('vFaxLabor', vorschau_brief('Laborauftrag', ['Patient: Max Mustermann', 'Kleines Blutbild, CRP', 'Abholung bis 16 Uhr']), 'Laborauftrag', $t - 5400);
    // Empfangene Faxe (Name: Zeit_Kennung_Absendernummer)
    $ein = Fax::ordner('eingang');
    foreach ([[$t - 900, '0301234570', 'Laborbefund', ['Befund: Max Mustermann', 'Kleines Blutbild unauffaellig', 'CRP < 5 mg/l']],
        [$t - 7200, '0301234571', 'Entlassbrief', ['Entlassbrief: Erika Musterfrau', 'Aufenthalt vom 20. bis 25.11.2026', 'Weiterbehandlung durch Hausarztpraxis']],
        [$t - 86400 - 3000, '0301234572', 'Rueckfrage', ['Rueckfrage zur Verordnung', 'Bitte Dosierung bestaetigen', 'Apotheke am Markt']]] as $i => [$zeit, $nr, $kopf, $zeilen]) {
        $name = date('Ymd-His', $zeit) . '_rx' . $i . '_' . $nr;
        file_put_contents("$ein/$name.pdf", vorschau_brief($kopf, $zeilen));
        file_put_contents("$ein/$name.json", json_encode(['absender' => $nr, 'empfangen' => date('c', $zeit), 'seiten' => 1, 'status' => 'SUCCESS']));
        file_put_contents("$ein/$name.txt", implode("\n", [$kopf, ...$zeilen]));
    }
    file_put_contents("$ziel/fax/gelesen.json", json_encode([date('Ymd-His', $t - 86400 - 3000) . '_rx2_0301234572' => $t]));
    // Sendeprotokoll (Format des Fax-Workers)
    $prot = Fax::ordner('protokoll');
    foreach ([[$t - 3600, 'Labor Beispiel', '0301234570', 'Laborauftrag.pdf', 2], [$t - 2 * 3600, 'Klinik Musterstadt, Aufnahme', '0301234571', 'Ueberweisung.pdf', 1]] as $i => [$zeit, $n, $nr, $datei, $s]) {
        file_put_contents("$prot/" . date('Ymd-His', $zeit) . "_JOB-$i.json", json_encode(['job_id' => 'JOB-' . date('Ymd-His', $zeit) . '-abc00' . $i, 'finalized_at' => date('c', $zeit),
            'recipient' => ['name' => $n, 'number' => $nr], 'source' => ['filename_original' => $datei], 'result' => ['pages' => $s, 'reason' => ''], 'attempt' => ['current' => 1]], JSON_UNESCAPED_UNICODE));
    }
}

// ---- Telefon ----------------------------------------------------------------------------------------------------
if (!is_file("$ziel/schluessel/telefon.key")) file_put_contents("$ziel/schluessel/telefon.key", bin2hex(random_bytes(32)));
putenv("KIENZLE_DATEN=$ziel/telefon");
putenv('KIENZLE_ASTERISK=/bin/false');
putenv('KIENZLE_PROGRAMM=' . $root . '/modules/telefon');
require $root . '/modules/telefon/src/bootstrap.php';
use KienzleTelefon\{Anlage, Vorgaenge};
Anlage::$data = "$ziel/telefon";
$tk = new KienzleModul('telefon', ['KIENZLE_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
if (!is_file("$ziel/telefon/anlage.json")) {
    $cfg = Anlage::laden();
    $cfg = Anlage::leitungSpeichern($cfg, ['anbieter' => '1und1', 'name' => 'Hauptnummer', 'benutzer' => '491234560', 'passwort' => 'Platzhalter-Passwort'], $tk);
    $cfg = Anlage::netzSpeichern($cfg, ['lokal' => '192.0.2.0/24']);
    $cfg = Anlage::nebenstellenAnlegen($cfg, 4, $tk);
    foreach (['201' => 'Empfang', '202' => 'Empfang 2', '203' => 'Sprechzimmer 1', '204' => 'Labor'] as $nr => $n) $cfg = Anlage::nebenstelleSpeichern($cfg, ['nummer' => $nr, 'name' => $n, 'warteschlange' => $nr <= '202' ? '1' : '']);
    // Sprachmenü und Rufgruppen an, damit Sprachablauf und Rufgruppen etwas zeigen (anlage.py erzeugt kienzlefon.toml und die Richtlinie).
    $lid = (string)($cfg['leitungen'][0]['id'] ?? '');
    $cfg = Anlage::zweckeSpeichern($cfg, ['tel_leitung_ein' => $lid, 'tel_nummer_ein' => '491234560', 'tel_leitung_aus' => $lid, 'tel_kennung_aus' => '491234560', 'tel_aus_zaehlt' => '1',
        'fax_leitung' => $lid, 'fax_nummer' => '491234569', 'fax_kennung' => '491234569', 'fax_name' => 'Praxis Dr. Beispiel']);
    $cfg['kienzlefon'] = ['aktiv' => true, 'rufgruppen' => true] + $cfg['kienzlefon'];
    // Erfundene Tastenbelegung für das Bild „Tasten und Kurzwahlen“
    $cfg = Anlage::tastenSpeichern($cfg, ['art' => ['blf', 'blf', 'blf', 'warteschlange', 'ruhe', 'holen', 'parken', 'kurzwahl'],
        'ziel' => ['201', '203', '204', '', '', '', '701', '0301234500'], 'name' => ['Empfang', 'Sprechzimmer 1', 'Labor', '', '', '', '', 'Labor Beispiel']]);
    try { Anlage::speichern($cfg, $tk); } catch (Throwable $e) {
        // Ohne Asterisk scheitert nur das Anwenden; die Einstellungen sind dann trotzdem gespeichert.
        fwrite(STDERR, 'Telefonanlage nicht angewendet: ' . $e->getMessage() . "\n");
        if (!is_file("$ziel/telefon/anlage.json")) file_put_contents("$ziel/telefon/anlage.json", json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    // Sprachablauf: erfundene Öffnungs- und Telefonzeiten (auf dem Server kommen sie aus Praxis → Öffnungszeiten).
    try {
        $sm = Anlage::sprachmenueLesen();
        if ($sm['bereit'] ?? false) {
            $tage = array_keys($sm['zeiten']['oeffnungszeiten']['tage']);
            $zeit = fn(array $w) => array_combine($tage, array_map(fn($i) => $w[$i] ?? '', array_keys($tage)));
            Anlage::sprachmenueSchreiben(['stand' => $sm['stand'], 'zeit' => [
                'oeffnungszeiten' => $zeit(['08:00-12:00, 14:00-18:00', '08:00-12:00, 14:00-18:00', '08:00-12:00', '08:00-12:00, 14:00-19:00', '08:00-13:00']),
                'telefonzeiten' => $zeit(['08:00-11:30, 14:00-17:00', '08:00-11:30, 14:00-17:00', '08:00-11:30', '08:00-11:30, 14:00-18:00', '08:00-12:00'])]], $tk);
        }
    } catch (Throwable $e) { fwrite(STDERR, 'Zeiten des Sprachmenüs nicht gesetzt: ' . $e->getMessage() . "\n"); }
    // Rufgruppen: von der Anlage „bestätigte“ Teilnahme (erfunden; sonst schreibt sie der Steuerungsdienst).
    if (is_file("$ziel/telefon/kienzlefon/kienzlefon.toml")) {
        @mkdir("$ziel/telefon/kienzlefon/control", 0700, true);
        file_put_contents("$ziel/telefon/kienzlefon/control/members-confirmed.json", json_encode(['revision' => 'vorschau-1', 'members' => ['normal' => ['201', '202'], 'specialist' => ['203', '299']]]));
    } else fwrite(STDERR, "Sprachmenü nicht angelegt (kienzlefon.toml fehlt): Sprachablauf und Rufgruppen bleiben leer.\n");
    // Aufgesprochene Anliegen: verschlüsselt wie vom Whisper-Worker (kienzlefon.crypto), erfundene Anrufer.
    Vorgaenge::schluesselSicherstellen($tk);
    $heute = date('Ymd');
    // Anliegen 1 wie aus dem einfachen Ablauf: Name als eine Aufnahme, dazu Geburtsdatum und Anliegen (Töne erfunden, keine Stimme).
    $v = [['sonstiges', '0301234580', ['vorname' => '', 'nachname' => 'Max Mustermann', 'geburtsdatum' => '1. April 1970',
        'anliegen' => 'Ich bräuchte bitte wieder mein Ramipril, die 5 Milligramm, die große Packung mit 100 Stück. Ich hole es dann bei Ihnen ab.',
        '_audio' => [['feld' => 'nachname', 'datei' => 'name.wav'], ['feld' => 'geburtsdatum', 'datei' => 'geburtsdatum.wav'], ['feld' => 'anliegen', 'datei' => 'anliegen.wav']]], '081200'],
        ['termin', '01701234567', ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '12. Mai 1985', 'grund' => 'Kontrolle Blutdruck, gern vormittags'], '084500'],
        ['ueb_req', '0301234581', ['vorname' => 'Tom', 'nachname' => 'Beispiel', 'geburtsdatum' => '3. März 1962', 'fachrichtung' => 'Orthopädie', 'grund' => 'Knieschmerzen rechts'], '091400'],
        ['rueckruf_details', '01511234567', ['vorname' => 'Anja', 'nachname' => 'Muster', 'grund' => 'Frage zum Laborbefund'], '093000']];
    $py = 'import sys, json; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
        . ' from kienzlefon.crypto import TelepraxisEncryptor;'
        . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
        . ' [e.write_payload(p, p["_kienzlefon"]["vorgang_id"]) for p in json.loads(sys.argv[4])]';
    $nutz = [];
    foreach ($v as $i => [$typ, $tel, $daten, $uhr]) {
        $id = $heute . '_' . $uhr . '_00000' . ($i + 1);
        $audio = $daten['_audio'] ?? [];
        unset($daten['_audio']);
        $nutz[] = ['typ' => $typ, 'id' => $tel, 'telefon' => $tel] + $daten + ['_kienzlefon' => ['vorgang_id' => $id, 'erstellt_am' => date('Y-m-d\T', time()) . substr($uhr, 0, 2) . ':' . substr($uhr, 2, 2) . ':00+01:00']
            + ($audio ? ['audio' => $audio, 'ivr_kategorie' => 'rezept_ueberweisung'] : [])];
        foreach ($audio as $j => $a) {
            // Erfundener Ton mit wechselnder Lautstärke (Sinus), damit die Kurve etwas zeigt
            @mkdir("$ziel/telefon/kienzlefon/spool/ready/$id/audio", 0700, true);
            $proben = '';
            $sek = [3, 2, 11][$j] ?? 3;
            for ($t = 0; $t < 8000 * $sek; $t++) $proben .= pack('s', (int)(sin($t / 4) * 9000 * abs(sin($t / 2600 + $j)) * (($t % 16000) < 12000 ? 1 : 0.1)));
            file_put_contents("$ziel/telefon/kienzlefon/spool/ready/$id/audio/" . $a['datei'], 'RIFF' . pack('V', 36 + strlen($proben)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', strlen($proben)) . $proben);
        }
    }
    exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, $root . '/modules/telefon/kienzlefon', "$ziel/telefon/kienzlefon/telepraxis-public.pem",
        "$ziel/telefon/kienzlefon/vorgaenge", json_encode($nutz, JSON_UNESCAPED_UNICODE)])) . ' 2>&1', $aus, $rc);
    if ($rc !== 0) fwrite(STDERR, "Vorgänge nicht angelegt: " . implode("\n", $aus) . "\n");
    else {
        Vorgaenge::uebernehmen($tk, $heute . '_091400_000003');
        Vorgaenge::dringend($heute . '_084500_000002', true);
        Vorgaenge::kommentieren($tk, $heute . '_081200_000001', 'Rezept: Ramipril 5 mg, 100 Stück (N3). Abholung in der Praxis, nicht dringend.', 'ki', 'KI');
        Vorgaenge::kommentieren($tk, $heute . '_084500_000002', 'Termin zur Blutdruckkontrolle gewünscht, möglichst vormittags. Klingt dringend (Kopfschmerzen seit gestern).', 'ki', 'KI');
    }
    // Telefonverzeichnis (erfunden, Aufbau wie Verzeichnis::schritt): Max über Nummer und Name, Erika mit gemeinsamer Festnetznummer.
    @mkdir("$ziel/telefon/t2med", 0700, true);
    $vz = new PDO('sqlite:' . "$ziel/telefon/t2med/patienten.sqlite");
    $vz->exec('CREATE TABLE IF NOT EXISTS patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL); CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL);');
    \KienzleTelefon\Verzeichnis::einfuegen($vz, [
        ['id' => 'v1', 'nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'telefone' => ['030 1234580']],
        ['id' => 'v2', 'nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '1985-05-12', 'telefone' => ['0170 1234567', '030 1234590']],
        ['id' => 'v3', 'nummer' => '4713', 'vorname' => 'Erik', 'nachname' => 'Musterfrau', 'geburt' => '1983-09-30', 'telefone' => ['030 1234590']]], '030');
    $vz->exec("INSERT OR REPLACE INTO meta VALUES ('anzahl', '3'), ('stand', '" . time() . "')");
    $vz = null;
    // Feste Nummern des Telefonbuchs (erfunden)
    foreach ([['Apotheke am Markt', 'Apotheke', 'Botendienst bis 17 Uhr', ['030 1234591', '030 1234592'], ['', 'Fax']], ['Adler-Apotheke', 'Apotheke', '', ['030 1234593'], ['']],
        ['Labor Beispiel', 'Labor', 'Befundauskunft', ['030 1234594'], ['']], ['Pflegedienst Sonnenschein', 'Pflege', '', ['030 1234595'], ['']],
        ['Dr. med. Erika Beispiel', 'Kollegen', 'Kardiologie', ['030 1234596'], ['']]] as [$name, $gruppe, $notiz, $tel, $arten]) {
        \KienzleTelefon\Verzeichnis::speichern(0, ['name' => $name, 'gruppe' => $gruppe, 'notiz' => $notiz, 'tel' => $tel, 'tel_art' => $arten], 'fest');
    }
    \KienzleTelefon\Verzeichnis::zuruecksetzen();
    // Anrufstatistik (gleiches Schema wie lib/telefon-ereignisse): zufällige, aber feste Anrufe der letzten 30 Tage
    if (!is_dir("$ziel/telefon/statistik")) mkdir("$ziel/telefon/statistik", 0700, true);
    $db = new PDO('sqlite:' . "$ziel/telefon/statistik/statistik.sqlite");
    $db->exec('CREATE TABLE anrufe (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, stunde INTEGER NOT NULL, wochentag INTEGER NOT NULL);
        CREATE TABLE routen (id TEXT NOT NULL, route TEXT NOT NULL, PRIMARY KEY (id, route));
        CREATE TABLE warten (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, ergebnis TEXT NOT NULL, sekunden INTEGER NOT NULL);');
    mt_srand(7);
    $routen = ['prescription' => 30, 'appointment' => 25, 'queue' => 20, 'referral' => 10, 'callback' => 8, 'opening_hours' => 7];
    $db->beginTransaction();
    for ($tag = 29; $tag >= 0; $tag--) {
        $basis = strtotime('today 00:00') - $tag * 86400;
        $wt = (int)date('N', $basis);
        if ($wt > 5) continue;
        $n = [1 => 70, 2 => 55, 3 => 40, 4 => 55, 5 => 45][$wt] + mt_rand(-10, 10);
        if ($tag === 0) $n = intdiv($n, 2);
        for ($i = 0; $i < $n; $i++) {
            $stunde = [8, 8, 8, 9, 9, 9, 10, 10, 11, 11, 12, 14, 15, 16, 17][mt_rand(0, 14)];
            $zeit = $basis + $stunde * 3600 + mt_rand(0, 3599);
            $id = "a$tag-$i";
            $db->prepare('INSERT INTO anrufe VALUES (?, ?, ?, ?, ?)')->execute([$id, $zeit, date('Y-m-d', $zeit), $stunde, $wt]);
            $r = mt_rand(1, 100); $summe = 0;
            foreach ($routen as $route => $anteil) { $summe += $anteil; if ($r <= $summe) break; }
            $db->prepare('INSERT INTO routen VALUES (?, ?)')->execute([$id, $route]);
            if ($route === 'queue') $db->prepare('INSERT INTO warten VALUES (?, ?, ?, ?, ?)')->execute([$id, $zeit, date('Y-m-d', $zeit), mt_rand(1, 10) > 1 ? 'angenommen' : 'aufgelegt', mt_rand(8, 140)]);
        }
    }
    $db->commit();
}
