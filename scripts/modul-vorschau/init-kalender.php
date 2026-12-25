<?php
// Kalender: erfundene Terminzeiten und Termine für heute und die nächsten Tage. Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/kalender/src/bootstrap.php';
use PraxisherzKalender\{Abgeben, Anruf, Besetzung, Frei, Mehrere, Nachricht, Oeffnung, Online, Ressourcen, Speicher as KalenderSpeicher, T2medSperre, Terminarten, Termine, Zeit as KalenderZeit, Zeitplaene, Zeitsperre};
foreach (['kalender', 'kalender-ausgang', 'kalender-platz', 'verbindungen', 'austausch/kalender_telefon'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/schluessel/kalender.key")) file_put_contents("$ziel/schluessel/kalender.key", bin2hex(random_bytes(32)));
$sprech = ['mo' => ['08:00-12:00', '15:00-18:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00', '15:00-18:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []];
// VORSCHAU_KALENDER_ZEITEN=1: Praxisurlaub in vier Wochen, danach andere Zeiten, ein Tag mit zusätzlichen Zeiten, eine zweite Terminart und morgen unterbesetzt
// VORSCHAU_KALENDER_PERSONEN=1: dazu zwei Ärzte und eine MFA, Blutabnahme zugleich mit dem Akuttermin, Impfungen geben freie Zeiten ab; Dr. Muster fehlt übermorgen (laut Personal)
$personen = getenv('VORSCHAU_KALENDER_PERSONEN') === '1';
$andere = $personen || getenv('VORSCHAU_KALENDER_ZEITEN') === '1';
$montag = KalenderZeit::plus(KalenderZeit::montag(KalenderZeit::heute()), 28);
if (!is_file("$ziel/verbindungen/kalender.json")) file_put_contents("$ziel/verbindungen/kalender.json", json_encode(['zeiten' => ['format' => 1, 'woche' => ['sprech' => $sprech], 'ereignisse' => $andere ? [['id' => 'urlaub', 'art' => 'urlaub', 'von' => $montag, 'bis' => KalenderZeit::plus($montag, 11), 'titel' => 'Praxisurlaub']] : [], 'feiertage' => ['tage' => []]],
    'nachrichten' => ['ausgang' => "$ziel/kalender-ausgang", 'sms' => true, 'mail' => false], 'arbeitsplatz' => ['ordner' => "$ziel/kalender-platz"], 'texte' => ['rueck' => 10]], JSON_UNESCAPED_UNICODE));
KalenderSpeicher::$data = "$ziel/kalender";
KalenderSpeicher::zuruecksetzen();
if (is_file("$ziel/kalender/kalender.db")) return;
$kk = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
Terminarten::zeitenSpeichern($kk, 'akut', ['mo' => '10-11', 'di' => '10-11', 'mi' => '8-9', 'do' => '10-11', 'fr' => '10-11']);
T2medSperre::bestaetigen();
$leute = [['Beispielmann', 'Udo', '1958-03-09', [6], []], ['Beispiel', 'Ina', '1988-11-30', [2], []], ['Musterfrau', 'Sabine', '1979-07-17', [4], ['rezept' => 1]], ['Beispielfrau', 'Gerda', '1948-02-09', [], ['anlass' => 'Schwindel seit gestern', 'beratung' => 1]],
    ['Mustermann', 'Max', '1970-04-01', [1, 3], ['au' => 1, 'au_vor' => '0', 'au_tage' => '3', 'rezept' => 1]], ['Beispiel', 'Heinz', '1951-08-14', [], ['notiz' => 'Kommt mit Rollstuhl']], ['Muster', 'Lena', '2019-03-06', [5], ['beratung' => 1]]];
// Heute und der nächste Termintag: morgens vergeben (auch Zeiten, die jetzt schon vorbei sind), danach „fertig“ und „ist da“ passend zur Uhrzeit. Dazwischen bleibt etwas frei.
$wirklich = KalenderZeit::jetzt();
$heute = KalenderZeit::heute();
KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 0);
$paket = Oeffnung::paket($kk);
$plan = getenv('VORSCHAU_KALENDER_ONLINE') === '1' ? [0 => 0, 1 => 2, 4 => 4] : [0 => 0, 1 => 1, 3 => 2, 4 => 3, 5 => 4, 7 => 5, 9 => 6];
$tage = 0;
for ($tag = $heute; $tage < 3; $tag = KalenderZeit::plus($tag, 1)) {
    $plaetze = Frei::tag('akut', $tag, $paket)['plaetze'];
    if (!$plaetze) continue;
    foreach ($plan as $platz => $wer) {
        if ($tage && ($platz + $tage) % 3 === 0) continue;
        [$nach, $vor, $geb, $anlass, $mehr] = $leute[($wer + 2 * $tage) % 7];
        Termine::vergeben($kk, $mehr + ['terminart' => 'akut', 'beginn' => $plaetze[$platz]['beginn'], 'patient' => ['nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => $geb], 'anliegen' => $anlass, 'handy' => $platz % 2 ? '0151 2345678' . $platz : ''], 'Carla Muster');
    }
    $tage++;
}
foreach (Termine::amTag($kk, $heute) as $t) foreach ([['da', $t['beginn'] - 360], ['fertig', $t['beginn'] + 360]] as [$stand, $wann]) if ($wann < $wirklich && $t['beginn'] < $wirklich + 300) {
    KalenderZeit::$jetzt = $wann;
    Termine::stand($kk, $t['id'], $stand, 'Carla Muster');
}
// VORSCHAU_KALENDER_ONLINE=1: Online-Buchung eingeschaltet, zwei Buchungen von der Homepage (Patienten stehen nicht im Verzeichnis: zu klären)
if (getenv('VORSCHAU_KALENDER_ONLINE') === '1') {
    require_once __DIR__ . '/kalender-homepage.php';
    if (!is_dir("$ziel/austausch/homepage_kalender")) mkdir("$ziel/austausch/homepage_kalender", 0755, true);
    Online::$austausch = "$ziel/austausch/homepage_kalender";
    KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 450);
    Online::speichern($kk, 'akut', ['online' => '1', 'vorlauf_tage' => '1', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'gesperrt' => '1', 'woerter' => '1', 'freigabe' => 'sofort'], 'Dr. med. Erika Beispiel');
    kalender_homepage(); Online::schritt($kk);
    $tage = array_values(array_unique(array_map(static fn(array $a): string => KalenderZeit::tagVon($a['beginn']), json_decode((string)file_get_contents(Online::$austausch . '/soll.json'), true)['angebot'] ?? [])));
    if ($tage) kalender_homepage([[$tage[0], 0, ['nachname' => 'Neumann', 'vorname' => 'Mia', 'geburtsdatum' => '2019-05-06', 'handy' => '+4915123456780', 'fuer' => 'kind', 'anlaesse' => [3], 'text' => 'Fieber seit gestern Abend', 'beratung' => true]],
        [end($tage), 1, ['nachname' => 'Beispielfrau', 'vorname' => 'Ute', 'geburtsdatum' => '1966-09-12', 'handy' => '+4915123456781', 'anlaesse' => [1], 'text' => 'Husten']]]);
    Online::schritt($kk); kalender_homepage(); Online::schritt($kk); kalender_homepage(); Online::schritt($kk);
}
// VORSCHAU_KALENDER_ALLTAG=1: Luft, gesperrte Zeiten, die Freigabe am Abend vorher und Termine von heute, zu denen schon eine SMS ging (für „Wir liegen zurück“)
if (getenv('VORSCHAU_KALENDER_ALLTAG') === '1') {
    KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 455);
    Terminarten::speichern($kk, 'akut', ['luft' => '5']);
    foreach (Termine::amTag($kk, $heute) as $t) if ($t['handy'] !== '' && $t['quelle'] !== 'homepage') try { Nachricht::senden($kk, $t['id'], 'neu', 'Carla Muster'); } catch (InvalidArgumentException) { /* schon da oder vorbei */ }
    foreach (glob("$ziel/kalender-ausgang/*.json") ?: [] as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => 'gesendet'])); unlink($f); }
    Nachricht::abgleichen($kk);
    if (getenv('VORSCHAU_KALENDER_ONLINE') === '1') Online::speichern($kk, 'akut', ['online' => '1', 'vorlauf_tage' => '1', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'gesperrt' => '1', 'woerter' => '1', 'freigabe' => 'abend', 'freigabe_abend' => '18:00'], 'Dr. med. Erika Beispiel');
    foreach ([[1, '08:30', '08:50', 'woche', 'Teambesprechung'], [2, '10:40', '11:00', 'einmal', 'Hausbesuch'], [8, '08:00', '08:20', 'einmal', 'Fortbildung']] as [$plus, $von, $bis, $wie, $grund])
        try { Zeitsperre::setzen(['tag' => KalenderZeit::plus($heute, $plus), 'von' => $von, 'bis' => $bis, 'wie' => $wie, 'grund' => $grund], 'Carla Muster'); } catch (InvalidArgumentException) { /* an diesem Tag gibt es keine Terminzeiten */ }
    if (getenv('VORSCHAU_KALENDER_ONLINE') === '1') { Online::schritt($kk); kalender_homepage(); Online::schritt($kk); kalender_homepage(); Online::schritt($kk);
        // Ein Termin des Teams, den der Patient über den Link in seiner SMS abgesagt hat
        $frei = array_values(array_filter(Frei::tag('akut', KalenderZeit::plus($heute, 1), Oeffnung::paket($kk))['plaetze'] ?? [], static fn(array $p): bool => $p['frei']));
        if ($frei) {
            $t = Termine::vergeben($kk, ['terminart' => 'akut', 'beginn' => end($frei)['beginn'], 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Paul', 'geburtsdatum' => '1983-02-05'], 'anliegen' => [1], 'handy' => '0151 23456782'], 'Carla Muster')['id'];
            Nachricht::senden($kk, $t, 'neu', 'Carla Muster');
            foreach (glob("$ziel/kalender-ausgang/*.json") ?: [] as $f) if (preg_match('/\?pt#([A-Za-z0-9_-]{22})/', (string)(json_decode((string)file_get_contents($f), true)['text'] ?? ''), $x)) kalender_homepage([], $x[1]);
            Online::schritt($kk); kalender_homepage(); Online::schritt($kk);
        }
    }
}
if ($andere) {
    KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 455);
    $p = Oeffnung::paket($kk);
    Zeitplaene::speichern($kk, 'akut', 'nach_urlaub', ['wochen' => 1, 'zeit' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-11')], 'Carla Muster');
    Zeitplaene::speichern($kk, 'akut', 'tag', ['ab' => KalenderZeit::plus(KalenderZeit::montag($heute), 9), 'zeiten' => '8-9, 11-12'], 'Carla Muster');
    $check = Terminarten::speichern($kk, '', ['name' => 'Check-up', 'dauer' => '25', 'puffer_nach' => '5', 'farbe' => '7', 'symbol' => 'puls']);
    Terminarten::zeitenSpeichern($kk, $check, ['fr' => '8-12']);
    Besetzung::speichern('akut', 50); Besetzung::speichern($check, 0);
    if ($personen) {
        Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'anna'], ['anna']);
        $muster = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'drmuster'], ['drmuster']);
        $mfa = Ressourcen::speichern(0, ['name' => 'MFA', 'art' => 'person', 'spuren' => '2']);
        $schall = Ressourcen::speichern(0, ['name' => 'Ultraschall', 'art' => 'geraet', 'spuren' => '1']);
        $blut = Terminarten::speichern($kk, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'farbe' => '4', 'symbol' => 'labor']);
        Terminarten::zeitenSpeichern($kk, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));
        $impfung = Terminarten::speichern($kk, '', ['name' => 'Impfung', 'dauer' => '10', 'farbe' => '9', 'symbol' => 'spritze']);
        Terminarten::zeitenSpeichern($kk, $impfung, ['do' => '15-17']);
        Ressourcen::bedarfSpeichern($kk, 'akut', [1, $muster], []);
        Ressourcen::bedarfSpeichern($kk, $blut, [$mfa], []);
        Ressourcen::bedarfSpeichern($kk, $check, [1, $muster], [$schall]);
        Ressourcen::bedarfSpeichern($kk, $impfung, [$muster], []);
        Abgeben::speichern($impfung, ['reserve_tage' => '3', 'an' => ['akut']]);
        $frei = static fn(string $art, int $n): int => array_values(array_filter(Frei::tag($art, $heute, $p)['plaetze'], static fn(array $x): bool => $x['frei']))[$n]['beginn'] ?? 0;
        foreach ([['akut', 1, $muster, 'Beispiel', 'Karl', '1962-10-05'], [$blut, 0, 0, 'Musterfrau', 'Rosa', '1949-04-21'], [$blut, 0, 0, 'Beispiel', 'Otto', '1955-12-12']] as [$art, $n, $bei, $nach, $vor, $geb])
            if ($wann = $frei($art, $n)) Termine::vergeben($kk, ['terminart' => $art, 'beginn' => $wann, 'bei' => $bei, 'patient' => ['nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => $geb]], 'Carla Muster');
        if (!is_dir("$ziel/austausch/kalender_personal")) mkdir("$ziel/austausch/kalender_personal", 0755, true);
        file_put_contents("$ziel/austausch/kalender_personal/besetzung.json", json_encode(['format' => 1, 'von' => $heute, 'bis' => KalenderZeit::plus($heute, 92), 'mindest' => true, 'knapp' => [], 'weg' => ['drmuster' => [KalenderZeit::plus($heute, 2) => 'ganz']]]));
    }
    T2medSperre::bestaetigen('', 'Carla Muster');
}
// VORSCHAU_KALENDER_BUCHUNG=1: Blutabnahme mit zweitem Termin „Laborbesprechung“ am Telefon, heute drei Anrufe (einer schon versucht) und eine Reihe von vier Blutabnahmen
if (getenv('VORSCHAU_KALENDER_BUCHUNG') === '1') {
    KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 455);
    $blut = Terminarten::speichern($kk, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'farbe' => '4', 'symbol' => 'labor', 'vorbereitung' => 'Bitte nüchtern kommen.']);
    Terminarten::zeitenSpeichern($kk, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));
    $labor = Terminarten::speichern($kk, '', ['name' => 'Laborbesprechung', 'dauer' => '10', 'farbe' => '9', 'symbol' => 'telefon', 'anruf' => '1']);
    Terminarten::zeitenSpeichern($kk, $labor, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '9:30-10, 11:30-12:30'));
    Mehrere::folgeSpeichern($blut, ['folge' => $labor, 'mindestens' => '3', 'einheit' => 'werktage']);
    $ids = [];
    foreach ([[570, 'Beispiel', 'Karl', '1962-10-05', '030 1234567'], [580, 'Musterfrau', 'Rosa', '1949-04-21', '030 7654321'], [590, 'Beispiel', 'Otto', '1955-12-12', '0151 23456783']] as [$m, $nach, $vor, $geb, $nr])
        try { $ids[] = Termine::vergeben($kk, ['terminart' => $labor, 'beginn' => KalenderZeit::punkt($heute, $m), 'patient' => ['nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => $geb], 'rueckruf' => $nr, 'anlass' => 'Blutwerte'], 'Carla Muster')['id']; }
        catch (\RuntimeException | InvalidArgumentException) { /* am Wochenende gibt es keine Terminzeiten */ }
    $erste = Frei::naechste($blut, Oeffnung::paket($kk), 1)[0]['beginn'] ?? 0;
    if ($erste) {
        $z = Mehrere::vorschlag($kk, ['art' => $blut, 'beginn' => (string)$erste, 'weg' => 'reihe', 'einheit' => 'wochen', 'abstand' => '1', 'anzahl' => '4']);
        Mehrere::vergeben($kk, ['terminart' => $blut, 'mehr' => array_map('strval', array_filter(array_column($z, 'beginn'))), 'mehr_art' => array_fill(0, 4, $blut), 'mehr_weg' => 'reihe:wochen:1:4', 'patient' => ['nachname' => 'Probe', 'vorname' => 'Pia', 'geburtsdatum' => '1960-04-03'], 'handy' => '0151 23456784', 'sms' => '1', 'anlass' => 'Kontrolle'], 'niemand', 'Carla Muster');
    }
    if ($ids) { KalenderZeit::$jetzt = (int)KalenderZeit::punkt($heute, 572); Anruf::nichtErreicht($kk, $ids[0], null, 'Carla Muster'); }
    T2medSperre::bestaetigen('', 'Carla Muster');
}
KalenderZeit::$jetzt = null;
unset($kk);
