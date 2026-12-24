<?php
// Erfundene Beispieldaten für die Vorschau des Moduls Telefon (das Fax steht in init-dokumente.php) (aus scripts/modul-vorschau/init.php, $ziel und $root sind gesetzt).
// Nur Platzhalter: Nummern aus dem Bereich 030 123…, Namen „Mustermann“/„Beispiel“, Leitung *.example.invalid, keine echten Anbieterdaten.

// ---- Telefon ----------------------------------------------------------------------------------------------------
if (!is_file("$ziel/schluessel/telefon.key")) file_put_contents("$ziel/schluessel/telefon.key", bin2hex(random_bytes(32)));
putenv("PRAXISHERZ_DATEN=$ziel/telefon");
putenv('PRAXISHERZ_ASTERISK=/bin/false');
putenv('PRAXISHERZ_PROGRAMM=' . $root . '/modules/telefon');
require $root . '/modules/telefon/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Vorgaenge};
Anlage::$data = "$ziel/telefon";
// Nachrichten-Ausgang nachgestellt: damit zeigt das Anliegen die SMS-Karte (verschickt wird in der Vorschau nichts)
if (!is_dir("$ziel/verbindungen")) mkdir("$ziel/verbindungen", 0755, true);
if (!is_dir("$ziel/telefon-ausgang")) mkdir("$ziel/telefon-ausgang", 0755, true);
if (!is_file("$ziel/verbindungen/telefon.json")) file_put_contents("$ziel/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$ziel/telefon-ausgang", 'sms' => true, 'mail' => true]]));
$tk = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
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
        // … und der Stand des Steuerungsdienstes dazu, sonst meldet die Seite „Steuerung startet …“
        $py = "import sys; sys.path.insert(0, sys.argv[1]); import anlage; c = anlage._steuerung()[0]\nfrom kienzlefon.telephony_control import Journal\nfrom kienzlefon.telephony_policy import policy_for\n"
            . "s = {'process': 'vorschau', 'epoch': 'vorschau', 'revision': 1, 'policy': policy_for(c).export(), 'members': {'normal': ['201', '202'], 'specialist': ['299']}}\n"
            . "j = Journal(anlage.CONTROL_DIR); j.store(s); j.publish_members(s)";
        shell_exec('PRAXISHERZ_DATEN=' . escapeshellarg("$ziel/telefon") . ' python3 -B -c ' . escapeshellarg($py) . ' ' . escapeshellarg($root . '/modules/telefon/lib'));
    } else fwrite(STDERR, "Sprachmenü nicht angelegt (kienzlefon.toml fehlt): Sprachablauf und Rufgruppen bleiben leer.\n");
    // Aufgesprochene Anliegen: verschlüsselt wie vom Whisper-Worker (kienzlefon.crypto), erfundene Anrufer.
    Vorgaenge::schluesselSicherstellen($tk);
    $heute = date('Ymd');
    // Anliegen 1 wie aus dem einfachen Ablauf: Name als eine Aufnahme, dazu Geburtsdatum und Anliegen (Töne erfunden, keine Stimme).
    $v = [['sonstiges', '0301234580', ['vorname' => '', 'nachname' => 'Max Mustermann', 'geburtsdatum' => '1. April 1970',
        'anliegen' => 'Ich bräuchte bitte wieder mein Ramipril, die 5 Milligramm, die große Packung mit 100 Stück. Ich hole es dann bei Ihnen ab.',
        '_audio' => [['feld' => 'nachname', 'datei' => 'name.wav'], ['feld' => 'geburtsdatum', 'datei' => 'geburtsdatum.wav'], ['feld' => 'anliegen', 'datei' => 'anliegen.wav']]], '081200'],
        ['termin', '01701234567', ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '12. Mai 1985', 'grund' => 'Ich habe seit gestern Schwindel und das Blutdruckgerät zeigt 180 an. Bitte rufen Sie mich zurück, ich hätte gern heute noch einen Termin, am besten vormittags.',
            '_audio' => [['feld' => 'grund', 'datei' => 'anliegen.wav']]], '084500'],
        ['ueb_req', '0301234581', ['vorname' => 'Tom', 'nachname' => 'Beispiel', 'geburtsdatum' => '3. März 1962', 'fachrichtung' => 'Orthopädie', 'grund' => 'Knieschmerzen rechts'], '091400'],
        ['rueckruf_details', '01511234567', ['vorname' => 'Anja', 'nachname' => 'Muster', 'grund' => 'Frage zum Laborbefund'], '093000'],
        // Online-Anfrage über die Homepage mit zwei Anliegen (Aufbau wie Anfragen::pruefen im Modul Homepage; gleiche Angaben wie im Bild homepage-anfrage)
        ['mehrere_anliegen', '0170 7654321', ['quelle' => 'homepage', 'vorname' => 'Jonas', 'nachname' => 'Beispiel', 'geburtsdatum' => '14.02.1968', 'anliegen_liste' => [
            ['typ' => 'rezeptbestellung', 'medikamente' => "Ramipril – 5 mg N3\nAtorvastatin – 20 mg N3", 'abgabe' => 'E-Rezept auf die Versichertenkarte'],
            ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie', 'grund' => 'Belastungs-EKG', 'abgabe' => 'In der Praxis abholen']]], '101500', 'web-0a1b2c3d'],
        // Reines Rezept von der Homepage: fertige Angaben, keine KI
        ['rezeptbestellung', '0170 7654322', ['quelle' => 'homepage', 'vorname' => 'Erik', 'nachname' => 'Musterfrau', 'geburtsdatum' => '30.09.1983', 'medikamente' => "Ramipril – 5 mg N3\nMetformin – 1000 mg N3",
            'abgabe' => 'E-Rezept auf die Versichertenkarte'], '103000', 'web-0a1b2c3e'],
        // Frage an den Arzt
        ['rueckruf_details', '0301234597', ['vorname' => 'Petra', 'nachname' => 'Beispiel', 'grund' => 'Verträgt die neuen Blutdrucktabletten nicht, ihr ist schwindelig. Soll sie sie weiter nehmen?'], '103500'],
        // E-Mail einer Patientin als Anliegen (Aufbau wie Anliegen::uebergeben im Modul Dokumente; alles erfunden)
        ['email', '', ['quelle' => 'email', 'email' => 'erika.musterfrau@example.org', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'betreff' => 'Befund vom Augenarzt und Frage zum Termin',
            'anliegen' => "Guten Tag,\n\nim Anhang schicke ich Ihnen den Befund vom Augenarzt. Können Sie mir bitte sagen, ob ich zum nächsten Termin nüchtern kommen muss?\n\nVielen Dank und freundliche Grüße\nErika Musterfrau",
            'anhaenge' => [['nr' => 1, 'name' => 'Befund-Augenarzt.pdf', 'groesse' => 184320, 'seiten' => 2]], 'gesperrt' => [], 'echt' => 'ja', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []],
            'mail_kennung' => $heute . '_104000_mail-0a1b2c3d4e5f'], '104000', 'mail-0a1b2c3d4e5f'],
        // Terminwunsch: am Anliegen stehen die nächsten freien Zeiten aus dem Kalender (init-kalender.php)
        ['termin', '01707654322', ['vorname' => 'Erik', 'nachname' => 'Musterfrau', 'geburtsdatum' => '30. September 1983', 'grund' => 'Mein Rücken tut seit zwei Tagen weh. Ich hätte gern einen Termin und brauche wohl eine Krankschreibung.'], '110000']];
    $py = 'import sys, json; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
        . ' from kienzlefon.crypto import TelepraxisEncryptor;'
        . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
        . ' [e.write_payload(p, p["_kienzlefon"]["vorgang_id"]) for p in json.loads(sys.argv[4])]';
    $nutz = [];
    foreach ($v as $i => $zeile) {
        [$typ, $tel, $daten, $uhr] = $zeile;
        $id = $heute . '_' . $uhr . '_' . ($zeile[4] ?? '00000' . ($i + 1));
        $audio = $daten['_audio'] ?? [];
        unset($daten['_audio']);
        $nutz[] = ['typ' => $typ] + ($tel !== '' ? ['telefon' => $tel] : []) + (in_array($daten['quelle'] ?? '', ['homepage', 'email'], true) ? [] : ['id' => $tel]) + $daten + ['_kienzlefon' => ['vorgang_id' => $id, 'erstellt_am' => date('Y-m-d\T', time()) . substr($uhr, 0, 2) . ':' . substr($uhr, 2, 2) . ':00+01:00']
            + ($audio ? ['audio' => $audio, 'ivr_kategorie' => $typ === 'termin' ? 'termin' : 'rezept_ueberweisung'] : [])];
        foreach ($audio as $j => $a) {
            // Erfundener Ton mit wechselnder Lautstärke (Sinus), damit die Kurve etwas zeigt
            @mkdir("$ziel/telefon/kienzlefon/spool/ready/$id/audio", 0700, true);
            $proben = '';
            $sek = ['name.wav' => 3, 'geburtsdatum.wav' => 2, 'anliegen.wav' => 24][$a['datei']] ?? 3;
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
        Vorgaenge::kommentieren($tk, $heute . '_084500_000002', 'Schwindel seit gestern, Blutdruck 180. Möchte heute vormittags einen Termin und zurückgerufen werden.', 'ki', 'KI');
        Vorgaenge::kommentieren($tk, $heute . '_084500_000002', 'Dringend: Blutdruck 180, Schwindel seit gestern', 'kidring', 'KI');
        // Bearbeitung durch das Team: Carla fehlt heute (Abwesenheitsliste unten), Dr. Muster auch
        $tc = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
        Vorgaenge::uebernehmen($tc, $heute . '_093000_000004');
        Vorgaenge::kommentieren($tc, $heute . '_093000_000004', 'Um 9:45 nicht erreicht, probiere es mittags noch einmal.');
        Vorgaenge::kommentieren($tc, $heute . '_084500_000002', 'Mit Frau Dr. Beispiel gesprochen: heute noch einschieben.');
        Vorgaenge::ruecksprache($tc, $heute . '_103500_000007', 'drbeispiel', [['login' => 'drbeispiel', 'name' => 'Dr. med. Erika Beispiel', 'rechte' => ['ruecksprache']]], 'Tabletten absetzen oder erst Termin?');
        if (!is_dir("$ziel/austausch/personal_telefon")) mkdir("$ziel/austausch/personal_telefon", 0755, true);
        file_put_contents("$ziel/austausch/personal_telefon/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d', time() + 30 * 86400), 'tage' => [date('Y-m-d') => ['carla', 'drmuster']]]));
    }
    // Telefonbuch = Patientenverzeichnis der Basis (erfunden): Max über Nummer und Name, Erika und Erik mit gemeinsamer Festnetznummer, feste Nummern.
    require_once $root . '/core/php/Verzeichnis.php';
    $vz = Praxisherz\Core\Verzeichnis::class;
    $vz::$ordner = "$ziel/patienten";
    $vz::$nurLesen = false;
    $vz::zuruecksetzen();
    if ($vz::stand()['anzahl'] === 0) {
        $vz::einstellungenSpeichern(['ortsvorwahl' => '030']);
        foreach ([['4711', 'Max', 'Mustermann', '01.04.1970', ['030 1234580']], ['4712', 'Erika', 'Musterfrau', '12.05.1985', ['0170 1234567', '030 1234590']],
            ['4713', 'Erik', 'Musterfrau', '30.09.1983', ['030 1234590', '0170 7654322']]] as [$nr, $vor, $nach, $geb, $tel]) {
            $vz::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'tel' => $tel], 'patient', 'Vorschau');
        }
        foreach ([['Apotheke am Markt', 'Apotheke', 'Botendienst bis 17 Uhr', ['030 1234591', '030 1234592'], ['', 'Fax']], ['Adler-Apotheke', 'Apotheke', '', ['030 1234593'], ['']],
            ['Labor Beispiel', 'Labor', 'Befundauskunft', ['030 1234594'], ['']], ['Pflegedienst Sonnenschein', 'Pflege', '', ['030 1234595'], ['']],
            ['Dr. med. Erika Beispiel', 'Kollegen', 'Kardiologie', ['030 1234596'], ['']]] as [$name, $gruppe, $notiz, $tel, $arten]) {
            $vz::speichern(0, ['name' => $name, 'gruppe' => $gruppe, 'notiz' => $notiz, 'tel' => $tel, 'tel_art' => $arten], 'fest', 'Vorschau');
        }
    }
    $vz::zuruecksetzen();
    putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ziel/patienten");
    // Letzte Anrufer und „Hat aufgelegt“ (wie von lib/telefon-ereignisse, erfunden): Uhrzeiten von heute, frühmorgens die von gestern
    if (!is_file("$ziel/telefon/anrufliste.enc")) {
        if (!is_dir("$ziel/telefon/anrufliste")) mkdir("$ziel/telefon/anrufliste", 0700, true);
        $zoneVorher = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $tag = date('Y-m-d', date('Hi') >= '1042' ? time() : time() - 86400);
        foreach ([['angenommen', '0170 1234567', '10:36', 95, '201'], ['aufgelegt', '030 1234580', '10:32', 40, ''], ['angenommen', '030 1234594', '10:26', 60, '202'], ['aufgelegt', '030 5557788', '10:20', 35, ''],
            ['aufgelegt', '030 1234580', '10:05', 52, ''], ['aufgelegt', '030 1234590', '09:58', 48, ''], ['besetzt', '030 1234595', '09:50', 1, ''], ['aufgelegt', '', '09:44', 20, ''],
            ['aufgelegt', '030 1234580', '09:31', 31, ''], ['aufgelegt', '030 9990011', '09:12', 3, ''], ['angenommen', '0170 7654322', '08:55', 120, '201']] as [$art, $nr, $uhr, $dauer, $telefon]) {
            $id = bin2hex(random_bytes(8));
            $z = (int)strtotime("$tag $uhr");
            $key = random_bytes(32); $iv = random_bytes(12);
            $ct = openssl_encrypt((string)json_encode(['format' => 1, 'id' => $id, 'art' => $art, 'zeit' => $z, 'ende' => $z + $dauer, 'nummer' => str_replace(' ', '', $nr), 'telefon' => $telefon]), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $siegel, 'praxisherz-vorgang-v2');
            openssl_public_encrypt($key, $ek, (string)file_get_contents("$ziel/telefon/kienzlefon/telepraxis-public.pem"), OPENSSL_PKCS1_OAEP_PADDING);
            file_put_contents("$ziel/telefon/anrufliste/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM'] + array_map('base64_encode', ['ek' => $ek, 'iv' => $iv, 'ct' => $ct, 'tag' => $siegel])));
        }
        PraxisherzTelefon\Anrufer::lauf($tk);
        date_default_timezone_set($zoneVorher);
    }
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
