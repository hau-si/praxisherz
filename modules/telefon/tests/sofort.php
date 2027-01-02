<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: fertige Antworten mit einem Klick (Rezept fertig, Karte fehlt, Termin mitteilen), „Rückgängig“ zu Erledigt und Papierkorb, „Nicht erreicht“ mit
// Uhrzeit, wer gerade dran ist, Rückfragen mit Folge, „Ich rufe selbst an“, Störung des Telefons und die Live-Abfrage der Liste. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Gerade, Rueckfragen, Sofort, Stoerung, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-sof-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten', 'patienten', 'tasks', 'dokumente', 'personal'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks"; Rueckfragen::$austausch = "$dir/personal"; Vorgaenge::$austauschDokumente = "$dir/dokumente";
$woche = array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], ['08:00-12:00', '15:00-18:00']) + ['sa' => [], 'so' => []];
$paket = ['format' => 1, 'woche' => ['sprech' => $woche], 'ereignisse' => [['id' => 'x', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-01-11', 'bis' => '2027-01-15', 'stunden' => []]]];
$verbindung = static function (bool $sms = true, bool $mail = true) use ($dir, $paket): void {
    file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => $sms, 'mail' => $mail], 'zeiten' => $paket]));
};
$verbindung();
$liste = [['l' => 'anna', 'n' => 'Anna Beispiel', 'r' => ['vorgaenge', 'waehlen']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']],
    ['l' => 'dra', 'n' => 'Dr. Erika Beispiel', 'r' => ['ruecksprache', 'vorgaenge']], ['l' => 'drb', 'n' => 'Dr. Tom Muster', 'r' => ['ruecksprache']]];
$als = static fn(string $login): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_NAME' => rawurlencode(array_column($liste, 'n', 'l')[$login]), 'PRAXISHERZ_ROLLE' => 'benutzer',
    'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($liste)), 'PRAXISHERZ_PRAXIS' => rawurlencode('Praxis Beispiel')], "$dir/verbindungen", "$dir/schluessel");
[$anna, $carla, $dra, $drb] = array_map($als, ['anna', 'carla', 'dra', 'drb']);
$personen = $anna->personen();
Wiedervorlage::$heute = '2027-01-05'; Wiedervorlage::$uhr = '09:30';      // Dienstag
zentral("$dir/patienten", static function (string $v): void {
    $v::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.02.1950', 'handy' => '0170 1234567', 'nummer' => '4711'], 'patient', 'anna');
    $v::speichern(0, ['nachname' => 'Probe', 'vorname' => 'Petra', 'geburt' => '03.04.1960', 'handy' => '0171 7654321', 'nummer' => '4712'], 'patient', 'anna');
    $v::einwilligungSetzen($v::speichern(0, ['nachname' => 'Nein', 'vorname' => 'Nora', 'geburt' => '05.06.1970', 'handy' => '0172 1112223', 'nummer' => '4713'], 'patient', 'anna'), 'nein', 'hand', 'Anna', null, 'sms');
});
Vorgaenge::schluesselSicherstellen($anna);
$max = ['name' => 'Max Mustermann', 'geburtsdatum' => '01.02.1950', 'telefon' => '0170 1234567'];
$in = static fn(string $id, string $bereich): bool => in_array($id, array_column(Vorgaenge::liste($anna, $bereich), 'id'), true);
$neu = static fn(array $in): string => Vorgaenge::anlegen($anna, $in + $max);
$eins = static fn(string $id): array => Vorgaenge::eins($anna, $id);
$job = static fn(string $j): ?array => is_file("$dir/nachrichten/$j.json") ? json_decode((string)file_get_contents("$dir/nachrichten/$j.json"), true) : null;
$html = static function (PraxisherzModul $k, string $id, array $mehr = []) use ($eins): string {
    $v = Vorgaenge::eins($k, $id); $b = $k->nachrichtenBereit();
    return Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, $mehr + ['csrf' => 'tok', 'ich' => $k->benutzer(), 'waehlen' => true, 'aerzte' => [['login' => 'dra', 'name' => 'Dr. Erika Beispiel'], ['login' => 'drb', 'name' => 'Dr. Tom Muster']],
        'fertig' => Sofort::angebote($k, $v), 'sms' => ['bereit' => $b['sms'], 'mail_bereit' => $b['mail'], 'praxis' => 'Praxis Beispiel', 'praxis_daten' => $k->praxis(), 'stand' => []]], null, null);
};

// ---- 1. Rezept fertig mit einem Klick ----
$a = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg']);
$x = Sofort::angebote($anna, $eins($a));
check($x['sofort'] !== null && $x['sofort']['titel'] === 'SMS: Rezept ist fertig' && $x['sofort']['an'] === '+491701234567' && str_contains($x['sofort']['text'], 'Rezept'), 'sicher zugeordnet, gültige Handynummer: ein Klick: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
$h = $html($anna, $a);
check(str_contains($h, 'value="vorgang-sofort"') && str_contains($h, htmlspecialchars($x['sofort']['text'], ENT_QUOTES)) && substr_count($h, 'value="' . $x['sofort']['marke'] . '"') === 1, 'Text vor dem Klick lesbar, Marke im Formular');
wirft(fn() => Sofort::senden($anna, $a, str_repeat('0', 32), 17), 'fremde Marke', 'nichts verschickt');
check(glob("$dir/nachrichten/*.json") === [] && Vorgaenge::ort($a) === 'offen', 'nichts hinausgegangen');
$r = Sofort::senden($anna, $a, $x['sofort']['marke'], 17);
check(Vorgaenge::ort($a) === 'erledigt' && $job($r['job'])['text'] === $x['sofort']['text'] && isset($job($r['job'])['ab']), 'verschickt (wartet noch) und erledigt');
wirft(fn() => Sofort::senden($carla, $a, $x['sofort']['marke'], 17), 'zweiter PC oder Doppelklick', 'schon erledigt');
check(count(glob("$dir/nachrichten/*.json")) === 1, 'eine einzige Nachricht');
$z = Vorgaenge::zuruecknehmen($anna, $a, $r['job']);
check($z['geoeffnet'] && Vorgaenge::ort($a) === 'offen' && $job($r['job']) === null && Sofort::angebote($anna, $eins($a))['sofort'] !== null, 'Rückgängig: Nachricht UND Erledigung zurück, der Knopf ist wieder da');
// Die Marke gilt nur für genau den gezeigten Text und den gezeigten Verlauf
$marke = Sofort::angebote($anna, $eins($a))['sofort']['marke'];
$job1 = Vorgaenge::smsSenden($carla, $a, '+491701234567', 'Schon beantwortet.', 0);
check(Sofort::angebote($anna, $eins($a))['sofort'] === null, 'schon eine Nachricht hinaus: kein Klickversand mehr');
wirft(fn() => Sofort::senden($anna, $a, $marke, 17), 'inzwischen hat Carla geschrieben', 'nichts verschickt');
// Wann es den Ein-Klick-Knopf nicht gibt: nein zu SMS, Patient nicht sicher, Festnetz, SMS aus, Termin
$n = $neu(['art' => 'rezept', 'text' => 'x', 'name' => 'Nora Nein', 'geburtsdatum' => '05.06.1970', 'telefon' => '0172 1112223']);
$xn = Sofort::angebote($anna, $eins($n));
check($xn['nein'] && $xn['sofort'] === null && $xn['karte'] === '' && str_contains($html($anna, $n), 'tf-sms-nein'), 'nein zu SMS: kein Versand mit einem Klick, das steht da');
foreach ([['name' => 'Max Anders', 'geburtsdatum' => '', 'telefon' => '0175 9998887'], ['telefon' => '030 1234567'], ['art' => 'termin', 'text' => 'Termin bitte']] as $i => $f) check(Sofort::angebote($anna, $eins($neu($f + ['art' => 'rezept', 'text' => 'x'])))['sofort'] === null, "kein Klickversand, Fall $i");
$verbindung(false); [$ohne] = [$als('anna')];
check(Sofort::angebote($ohne, $eins($a))['sofort'] === null && Sofort::angebote($ohne, $eins($a))['weg'] === '', 'SMS nicht eingerichtet');
$verbindung();

// ---- Karte fehlt: Bitte hinaus, 7 Tage unter „Später“ ----
$b = $neu(['art' => 'rezept', 'text' => 'Metformin']);
$r = Sofort::karte($anna, $b, 17);
$st = $eins($b)['stand'];
check(str_contains($r['text'], 'Versichertenkarte') && $st['wv']['tag'] === '2027-01-12' && $st['wv']['grund'] === 'karte' && $in($b, 'spaeter') && !$in($b, 'neu') && str_contains(Ansicht::start([$eins($b)], 'spaeter', ['spaeter' => 1], null, ['csrf' => 't', 'ich' => 'anna'], null, null), 'wartet auf Karte'), 'wartet auf Karte, sieben Tage: ' . json_encode($st['wv']));
wirft(fn() => Sofort::karte($carla, $b, 17), 'zweiter Klick', 'schon hinausgegangen');
Wiedervorlage::$heute = '2027-01-12';
check(Wiedervorlage::faellig($eins($b)['stand']) && !$in($b, 'spaeter'), 'nach sieben Tagen von selbst wieder oben');
Wiedervorlage::$heute = '2027-01-05';
Vorgaenge::zuruecknehmen($anna, $b, $r['job']);
check($eins($b)['stand']['wv'] === null && $job($r['job']) === null, 'Rückgängig: Nachricht und Wiedervorlage zurück');

// ---- Termin mitteilen: Tag und Uhrzeit, nie der Grund, Warnung ohne Sprechzeit ----
$c = $neu(['art' => 'termin', 'text' => 'Wegen Rückenschmerzen']);
check(str_contains(Sofort::angebote($anna, $eins($c))['termin'], '[Tag und Uhrzeit]'), 'Text mit Platz für Tag und Uhrzeit');
foreach ([['', '10:00', 'den Tag'], ['2027-01-08', '', 'die Uhrzeit'], ['2027-01-04', '10:00', 'Vergangenheit'], ['2027-02-30', '10:00', 'den Tag'], ['2027-01-13', '10:00', 'nichts verschickt'], ['2027-01-09', '10:00', 'nichts verschickt'], ['2027-01-08', '13:00', 'nichts verschickt']] as [$tag, $uhr, $text]) wirft(fn() => Sofort::termin($anna, $c, $tag, $uhr, false, 17), "Termin $tag $uhr", $text);
$r = Sofort::termin($anna, $c, '2027-01-08', '10:30', false, 17);
check(str_contains($job($r['job'])['text'], 'Freitag, 8. Januar 2027, 10:30 Uhr') && !str_contains($job($r['job'])['text'], 'Rücken') && Vorgaenge::ort($c) === 'erledigt', 'Termin mitgeteilt und erledigt: ' . $r['text']);
Vorgaenge::zuruecknehmen($anna, $c, $r['job']);
check(Vorgaenge::ort($c) === 'offen', 'Rückgängig öffnet wieder');
$r = Sofort::termin($anna, $c, '2027-01-09', '10:30', true, 0);
check(Vorgaenge::ort($c) === 'erledigt' && str_contains($job($r['job'])['text'], 'Samstag, 9. Januar'), 'trotz Warnung, wenn es so gewollt ist');
// Dieselben Texte bei einem E-Mail-Anliegen per E-Mail
$mailId = '20270105_081500_mail-0123456789ab';
$mailV = ['id' => $mailId, 'ort' => 'offen', 'typ' => 'email', 'daten' => ['quelle' => 'email', 'email' => 'max@example.org', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'betreff' => 'Termin'], 'kommentare' => [], 'stand' => Vorgaenge::stand($mailId)];
check(Sofort::weg($mailV, null, ['bereit' => true, 'mail_bereit' => true]) === ['weg' => 'mail', 'an' => 'max@example.org', 'wem' => '', 'hinterlegt' => false, 'stimmt' => '', 'bisher' => ''] && Sofort::weg($mailV, null, ['bereit' => true]) === null, 'E-Mail-Anliegen: per E-Mail, nie per SMS');
check(str_contains(Sofort::text(Sofort::TERMIN, $mailV, $anna->praxis(), 'mail', null, ['termin' => 'Freitag']), 'Freitag') && Sofort::text(Sofort::NICHT, $mailV, $anna->praxis(), 'mail', null) === '', 'Termin auch per E-Mail; „Nicht erreicht“ nur als SMS');

// ---- 4 (Anliegen). Erledigt und Papierkorb zurücknehmen ----
$d = $neu(['art' => 'sonstiges', 'text' => 'Frage']);
Vorgaenge::uebernehmen($carla, $d);
$vorher = $eins($d)['stand'];
foreach (['erledigt', 'papierkorb'] as $art) {
    $ke = Vorgaenge::abschliessen($anna, $d, $art, 10);
    check($ke !== '' && Vorgaenge::ort($d) === $art, "$art mit Kennung");
    wirft(fn() => Vorgaenge::abschlussZurueck($carla, $d, $ke), 'nur die Person selbst', 'Zu spät');
    wirft(fn() => Vorgaenge::abschlussZurueck($anna, $d, 'falsch'), 'falsche Kennung', 'Zu spät');
    $z = Vorgaenge::abschlussZurueck($anna, $d, $ke);
    check(!$z['schon'] && Vorgaenge::ort($d) === 'offen' && $eins($d)['stand'] == ['abschluss' => $eins($d)['stand']['abschluss']] + $vorher && $eins($d)['stand']['erledigt'] === null && !str_contains(json_encode($eins($d)['kommentare'], JSON_UNESCAPED_UNICODE), $art === 'erledigt' ? 'hat das Anliegen erledigt' : 'Papierkorb gelegt'), "$art zurückgenommen: liegt wieder bei Carla");
    check(Vorgaenge::abschlussZurueck($anna, $d, $ke)['schon'] === true, 'zweiter Klick stört nicht');
}
check(Vorgaenge::abschliessen($anna, $d, 'erledigt', 0) === '' && Vorgaenge::ort($d) === 'erledigt', '„Rückgängig“ ausgeschaltet: sofort endgültig');

// ---- 9. Nicht erreicht: Uhrzeit, Zählung, Rückruf laut Anlage ----
$e = $neu(['art' => 'rueckruf', 'text' => 'Bitte um Rückruf']);
Vorgaenge::nichtErreicht($anna, $e, 'stunde', 10, $davor, $ke);
$st = $eins($e)['stand'];
check($st['wv']['tag'] === '2027-01-05' && $st['wv']['uhr'] === '10:30' && $st['versuch']['n'] === 1 && !Wiedervorlage::faellig($st), 'in einer Stunde: ' . json_encode($st['wv']));
Vorgaenge::nichtErreicht($anna, $e, 'stunde', 10, $davor, $ke2);
check($eins($e)['stand']['versuch']['n'] === 1 && $ke2 === $ke, 'Doppelklick zählt nicht doppelt');
Wiedervorlage::$uhr = '10:29'; check(!Wiedervorlage::faellig($eins($e)['stand']), 'eine Minute vorher noch nicht');
Wiedervorlage::$uhr = '10:30'; check(Wiedervorlage::faellig($eins($e)['stand']), 'zur Uhrzeit von selbst wieder oben');
$ruf = Gerade::anrufVormerken($anna, $e);
Vorgaenge::anrufBegonnen($anna, $e);
check(Gerade::anzeige('carla')[$e]['text'] === 'Anna ruft an' && !isset(Gerade::anzeige('anna')[$e]) && Gerade::ruftAn($e, 'anna'), '„Anna ruft an“ für die anderen');
check(str_contains(Ansicht::zeilen([$eins($e)], 'neu', '', ['gerade' => Gerade::anzeige('carla'), 'ich' => 'carla']), 'Anna ruft an'), 'in der Zeile der Liste');
file_put_contents("$dir/daten/anrufversuche/$ruf.stand.json", json_encode(['stand' => 'vergeblich', 'zeit' => time()]));
Gerade::abgleichen(); Gerade::abgleichen();
$st = $eins($e)['stand'];
check($st['versuch']['n'] === 2 && $st['versuch']['offen'] === true && Gerade::anzeige('carla') === [] && glob("$dir/daten/anrufversuche/*") === [], 'vergeblicher Anruf zählt genau einmal');
Vorgaenge::nichtErreicht($anna, $e, 'morgen', 10, $davor, $ke);
$st = $eins($e)['stand'];
check($st['versuch']['n'] === 2 && $st['wv']['tag'] === '2027-01-06' && $st['wv']['uhr'] === '', 'die Anlage hatte schon gezählt; morgen = nächster Praxistag');
check(str_contains(Ansicht::zeilen([$eins($e)], 'spaeter', '', ['ich' => 'carla']), 'nicht erreicht'), 'unter „Später“ mit Grund');
Wiedervorlage::$heute = '2027-01-06';
check(str_contains(Ansicht::zeilen([$eins($e)], 'neu', '', ['ich' => 'carla']), '2-mal versucht') && $in($e, 'neu'), 'am nächsten Tag wieder oben mit „2-mal versucht“');
Vorgaenge::dringend($e, true);
check(str_contains(Ansicht::zeilen([$eins($e)], 'neu', '', ['ich' => 'carla']), '2-mal versucht'), 'auch bei Dringendem');
Vorgaenge::dringend($e, false);
Wiedervorlage::$heute = '2027-01-05';
Vorgaenge::abschlussZurueck($anna, $e, $ke);
check($eins($e)['stand']['versuch']['offen'] === true && $eins($e)['stand']['wv']['uhr'] === '10:30', 'Rückgängig: wie vor dem Klick');
$r = Sofort::nichtErreicht($anna, $e, 17);
check(str_contains($job($r['job'])['text'], 'versucht') && $eins($e)['stand']['wv']['grund'] === 'nicht', 'SMS „versucht zu erreichen“ und Wiedervorlage');
Vorgaenge::zuruecknehmen($anna, $e, $r['job']);
check($eins($e)['stand']['wv']['uhr'] === '10:30', 'beides zurück');
// Anlage meldet nichts (Dienst steht): „ruft an“ verfällt von selbst und zählt nichts
$ruf = Gerade::anrufVormerken($anna, $e);
check(Gerade::anzeige('carla', time() + Gerade::RUFT_FRIST + 1) === [], 'ohne Meldung der Anlage nach drei Minuten weg');
Gerade::abgleichen(time() + Gerade::RUFT_FRIST + 1);
check($eins($e)['stand']['versuch']['n'] === 2, 'und zählt keinen Versuch');
// Wer es offen hat
Gerade::offen($anna, $e);
check(Gerade::anzeige('carla')[$e]['text'] === 'Anna hat es offen' && Gerade::anzeige('carla', time() + Gerade::OFFEN_FRIST + 1) === [], '„hat es offen“ verfällt schnell');
Gerade::offen($anna, $a);
check(!isset(Gerade::anzeige('carla')[$e]) && isset(Gerade::anzeige('carla')[$a]), 'je Person nur das zuletzt geöffnete');
Gerade::offen($anna, '');
check(!str_contains((string)file_get_contents("$dir/daten/gerade.json"), 'Mustermann'), 'keine Patientendaten in der Datei');

// ---- 3/6. Rückfragen: Antwort bestimmt den nächsten Knopf, „Ich rufe selbst an“ ----
$f = $neu(['art' => 'rezept', 'text' => 'Bisoprolol', 'name' => 'Petra Probe', 'geburtsdatum' => '03.04.1960', 'telefon' => '0171 7654321']);
$fragen = static function (string $antwort) use ($f, $anna, $dra, $personen, $eins): array {
    Vorgaenge::ruecksprache($anna, $f, 'dra', $personen, 'Darf ich verlängern?');
    check(Sofort::angebote($anna, $eins($f))['sofort'] === null, 'solange die Frage offen ist, geht nichts hinaus');
    Vorgaenge::zurueckschicken($dra, $f, $antwort);
    return Sofort::angebote($anna, $eins($f));
};
$ja = $fragen('Ja, bitte ausstellen');
check($ja['folge'] === 'ja' && $ja['sofort']['titel'] === 'SMS: Rezept ist fertig', 'Ja: Rezept ist fertig');
$nein = $fragen('Nein, erst Termin');
check($nein['folge'] === 'termin' && $nein['sofort']['titel'] === 'SMS: Bitte Termin vereinbaren' && str_contains($nein['sofort']['text'], 'Termin') && !str_contains($nein['sofort']['text'], 'liegt'), 'Nein, erst Termin: passende Nachricht, nie „ist fertig“: ' . json_encode($nein['sofort'], JSON_UNESCAPED_UNICODE));
wirft(fn() => Sofort::senden($anna, $f, $ja['sofort']['marke'], 17), 'alte Seite mit der früheren Antwort', 'nichts verschickt');
$frei = $fragen('Nur 50 Stück, dann bitte Labor');
check($frei['folge'] === 'frei' && $frei['sofort'] === null && !str_contains($html($anna, $f), 'value="vorgang-sofort"'), 'selbst geschriebene Antwort: nur das Textfeld');
check(preg_match('#<section [^>]*class="tf-weg tf-sms".*?<textarea[^>]*name="text"[^>]*></textarea>#s', $html($anna, $f)) === 1, 'und das ist leer');
Rueckfragen::zuletztMerken('anna', 'drb');
check(Rueckfragen::zuletzt('anna') === 'drb' && Rueckfragen::zuletzt('carla') === '', 'zuletzt gefragter Arzt je Person');
Rueckfragen::kurzSpeichern('', "Darf ich verlängern?\nGleiche Dosis?");
check(Rueckfragen::fragen() === ['Darf ich verlängern?', 'Gleiche Dosis?'], 'eigene häufige Fragen');
Vorgaenge::ruecksprache($anna, $f, 'dra', $personen, 'Befund erklären?');
wirft(fn() => Vorgaenge::selbstAnrufen($anna, $a), 'nur, was beim Arzt liegt', 'nicht beim Arzt');
Vorgaenge::selbstAnrufen($dra, $f);
$m = Vorgaenge::meine('dra');
check(Vorgaenge::selbst($eins($f)['stand']) > 0 && array_column(Vorgaenge::selbstListe($dra), 'id') === [$f] && Vorgaenge::selbstListe($drb) === [] && $m['rueckrufe'] === 1, 'meine Rückrufe: ' . json_encode($m));
check(str_contains($html($anna, $f), 'Dr. Beispiel ruft selbst an') || str_contains($html($anna, $f), 'Dr. Erika Beispiel ruft selbst an'), 'die Anmeldung sieht es am Anliegen');
$ord = "$dir/daten/kienzlefon/vorgaenge/$f.stand.json"; $s = json_decode((string)file_get_contents($ord), true);
$s['rs']['selbst'] = strtotime('2027-01-05 12:00'); file_put_contents($ord, json_encode($s));
Wiedervorlage::$heute = '2027-01-05'; check(Vorgaenge::meine('dra')['liegen'] === 0, 'am selben Tag kein Punkt');
Wiedervorlage::$heute = '2027-01-06'; check(Vorgaenge::meine('dra')['liegen'] === 1, 'am nächsten Praxistag ein Punkt');
$hin = array_column(Vorgaenge::hinweise('/telefon', 'dra', false, true, false), 'titel');
check((bool)array_filter($hin, fn($t) => str_contains($t, 'selbst')), 'Startseite der Ärztin: ' . json_encode($hin, JSON_UNESCAPED_UNICODE));
Wiedervorlage::$heute = '2027-01-05';
Vorgaenge::selbstAnrufen($dra, $f, false);
check(Vorgaenge::selbst($eins($f)['stand']) === 0 && $eins($f)['stand']['status'] === 'ruecksprache', 'doch nicht: die Frage liegt wieder offen da');

// ---- 2. Telefon ausgefallen ----
$cfg = ['leitungen' => [['id' => 'l1', 'name' => 'Praxis', 'anbieter' => 'sipgate'], ['id' => 'fax', 'name' => 'Fax', 'anbieter' => 'sipgate']], 'telefon' => ['leitung_ein' => 'l1', 'leitung_aus' => 'l1']];
$gut = ['laeuft' => true, 'leitungen' => ['l1' => 'Registered', 'fax' => 'Registered']]; $aus = ['laeuft' => false]; $ab = ['laeuft' => true, 'leitungen' => ['l1' => 'Rejected', 'fax' => 'Registered']];
$t = 1_800_000_000;
$zeigt = static fn(array $stand, int $jetzt, bool $admin = false): array => array_values(array_filter(Stoerung::hinweise($cfg, $stand, $admin, '/telefon', $jetzt), fn($x) => !str_starts_with($x['titel'], 'Umwandlung')));
check($zeigt($gut, $t) === [] && !is_file("$dir/daten/stoerung.json"), 'alles in Ordnung');
check($zeigt($aus, $t) === [] && $zeigt($aus, $t + 60) === [], 'Neustart: noch keine Meldung');
check($zeigt($gut, $t + 90) === [] && $zeigt($aus, $t + 100) === [] && $zeigt($aus, $t + 200) === [], 'kurz wieder da: die Dauer beginnt neu');
$x = $zeigt($aus, $t + 221);
check(count($x) === 1 && str_contains($x[0]['titel'], 'Telefon ausgefallen') && $x[0]['stufe'] === 'err' && str_starts_with($x[0]['text'], 'Bitte den Admin rufen.') && $x[0]['link'] === '/telefon/', 'nach zwei Minuten für alle: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
check($zeigt($aus, $t + 222, true)[0]['link'] === '/telefon/anlage', 'Admin mit direktem Weg');
check($zeigt($aus, $t + 5000) === [], 'Server war aus: die Dauer zählt neu');
$zeigt($gut, $t + 6000); $zeigt($ab, $t + 6001);
$x = $zeigt($ab, $t + 6130, true);
check(count($x) === 1 && str_contains($x[0]['titel'], 'Praxis') && str_contains($x[0]['link'], 'leitung=l1') && mb_strlen($x[0]['titel']) <= 80 && mb_strlen($x[0]['text']) <= 160, 'Leitung abgemeldet: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
check(Stoerung::hinweise(['leitungen' => []], $aus, true, '/telefon', $t + 9000) === [] && Stoerung::hinweise(['leitungen' => []], $aus, true, '/telefon', $t + 9200) === [], 'ohne Leitung nie');

// Auf Wunsch E-Mail oder SMS (Vorgabe aus)
mkdir("$dir/post");
mkdir("$dir/post-v");
$versand = static function (bool $mail) use ($dir): void { file_put_contents("$dir/post-v/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/post", 'sms' => true, 'mail' => $mail]])); };
$versand(true);
$melder = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'x'], "$dir/post-v", "$dir/post-v");
$raus = static function () use ($dir): array { $a = array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/post/*.json") ?: []); array_map('unlink', glob("$dir/post/*.json") ?: []); return $a; };
$di = (int)strtotime('2027-01-05 10:00:00');
$dauer = static function (array $stand, int $ab) use ($melder, $cfg): bool { Stoerung::pruefen($cfg, $stand, $ab); Stoerung::pruefen($cfg, $stand, $ab + 100); return Stoerung::melden($melder, $cfg, $stand, $ab + 130); };
check(!$dauer($aus, $di) && $raus() === [], 'ausgeschaltet geht nichts hinaus');
// Verschlüsselte Leitung hängt an der alten Verbindung: nach drei Minuten einmal nachhelfen, höchstens alle 30 Minuten; andere Leitungen kommen von selbst wieder
$nCfg = $cfg; $nCfg['leitungen'][0]['anbieter'] = '1und1-tls'; $nLauf = Anlage::$runner; $nRuf = 0; $n0 = $t + 400000;
Anlage::$runner = static function (string $a, ?array $e) use (&$nRuf): array { $nRuf += $a === 'leitung-verbinden' && $e === ['id' => 'l1', 'automatisch' => true] ? 1 : 100; return ['ok' => true, 'neustart' => true]; };
$hilft = static function (array $c, array $mehr, int $von) use ($ab): bool { for ($i = 0; $i <= 170; $i += 85) if (Stoerung::nachhelfen($c, $mehr + $ab, $von + $i)) throw new RuntimeException('zu früh'); return Stoerung::nachhelfen($c, $mehr + $ab, $von + 181); };
$still = ['gruende' => ['l1' => 'still']];
check(!$hilft($cfg, $still, $n0) && !$hilft($nCfg, ['gruende' => ['l1' => '403']], $n0 + 2000) && !$hilft($nCfg, $still + ['gespraeche' => 1], $n0 + 4000) && $nRuf === 0, 'ohne Verschlüsselung, abgelehnt oder im Gespräch: kein Neustart');
check($hilft($nCfg, $still, $n0 + 6000) && $nRuf === 1 && !$hilft($nCfg, $still, $n0 + 7000) && $nRuf === 1 && $hilft($nCfg, $still, $n0 + 9000) && $nRuf === 2, 'hängt: einmal, dann erst nach 30 Minuten wieder');
check(str_contains(Stoerung::hinweise($cfg, $still + $ab, true, '/telefon', $n0 + 9200)[0]['text'], 'Der Anbieter antwortet nicht.'), 'Startseite nennt den Grund');
Anlage::$runner = $nLauf; Stoerung::pruefen($cfg, $gut, $n0 + 9300);
try { Stoerung::einstellungSpeichern(['an' => '1']); check(false, 'ohne Ziel'); } catch (InvalidArgumentException) { check(true, 'ohne Ziel nicht einschaltbar'); }
try { Stoerung::einstellungSpeichern(['an' => '1', 'handy' => '030 1234567']); check(false, 'Festnetz'); } catch (InvalidArgumentException) { check(true, 'Festnetz abgelehnt'); }
Stoerung::einstellungSpeichern(['an' => '1', 'mail' => 'praxis@example.org', 'handy' => '0170 1234567', 'immer' => '0']);
$versand(false);
check($dauer($aus, $di + 1000), 'E-Mail klappt nicht, SMS schon'); $r = $raus();
check(count($r) === 1 && $r[0]['art'] === 'sms' && $r[0]['an'] === '+491701234567' && mb_strlen($r[0]['text']) <= 160, 'SMS in einem Teil: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
check(Stoerung::letzte($melder)['mail']['stand'] === 'fehler', 'gescheiterte E-Mail bleibt sichtbar');
$scheitert = static fn(bool $admin): array => array_values(array_filter(Stoerung::hinweise($cfg, ['laeuft' => true, 'leitungen' => ['l1' => 'Registered', 'fax' => 'Registered']], $admin, '/telefon', $di + 1140, $melder), static fn($x) => str_starts_with($x['titel'], 'Ausfall melden')));
check(count($scheitert(true)) === 1 && str_contains($scheitert(true)[0]['titel'], 'E-Mail geht') && $scheitert(false) === [], 'gescheiterte Nachricht: roter Punkt nur für den Admin');
$versand(true);
check(!Stoerung::melden($melder, $cfg, $aus, $di + 1200) && !$dauer($aus, $di + 5000), 'derselbe Ausfall nicht gleich noch einmal');
check($dauer($ab, $di + 6000) && count($r = $raus()) === 2 && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Leitung'), 'andere Störung: eigene Nachricht an beide');
$nurFax = ['laeuft' => true, 'leitungen' => ['l1' => 'Registered', 'fax' => 'Rejected']];
$lang = static function (array $stand) use ($cfg, $di): bool { static $n = 0; $ab = $di + 20000 + 1000 * $n++; Stoerung::pruefen($cfg, $stand, $ab); return !Stoerung::ausgefallen($cfg, $stand, $ab + 60) && Stoerung::ausgefallen($cfg, $stand, $ab + 130); };
check($lang($aus) && $lang($ab) && !$lang($nurFax), 'für Anrufer ausgefallen: Anlage oder Telefonleitung nach zwei Minuten, nie die Faxleitung allein');
check(!$dauer($nurFax, $di + 7000), 'nur die Fax-Leitung: kein Alarm');
check($dauer($aus, $di + 1000 + 4 * 3600) && count($raus()) === 2, 'nach vier Stunden noch einmal');
$sa = (int)strtotime('2027-01-09 03:00:00');
check(!$dauer($aus, $sa), 'Samstag nachts still');
Stoerung::einstellungSpeichern(['an' => '1', 'mail' => 'praxis@example.org', 'immer' => '1']);
check($dauer($aus, $sa + 1000) && count($raus()) === 1, 'mit „Immer“ auch dann');
Stoerung::einstellungSpeichern(['an' => '1', 'mail' => 'praxis@example.org', 'immer' => '0']);
check($dauer($aus, (int)strtotime('2027-01-11 07:10:00')) && count($raus()) === 1, 'Montag vor der Sprechzeit');
Stoerung::probe($melder); check(count($raus()) === 1, 'Probe');
file_put_contents("$dir/daten/stoerung-nachricht-mail.json", '{"fehler":"x","zeit":1}');
Stoerung::einstellungSpeichern(['mail' => 'praxis@example.org']);
check($scheitert(true) === [] && Stoerung::letzte($melder) === [], 'neu gespeichert: alter Fehler weg');
foreach (['stoerung.json', 'stoerung-melden.json', 'stoerung-gemeldet.json'] as $weg) @unlink("$dir/daten/$weg");
// Minutendienst als Ganzes: Der Ausfall wird gemerkt, auch wenn ein anderer Schritt nicht vorankommt
mkdir("$dir/dienst/anrufliste.enc/x", 0700, true); file_put_contents("$dir/dienst/anlage.json", json_encode($cfg));
$env = ['PRAXISHERZ_DATEN' => "$dir/dienst", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PRAXISHERZ_TELEFON_KALENDER' => "$dir/gibt-es-nicht", 'PRAXISHERZ_TELEFON_TASKS' => "$dir/tasks", 'PRAXISHERZ_AUSTAUSCH' => "$dir/dokumente", 'PATH' => (string)getenv('PATH')];
$p = proc_open([PHP_BINARY, dirname(__DIR__) . '/lib/haken.php', 'anrufliste'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $rohre, null, $env);
$raus2 = stream_get_contents($rohre[1]) . stream_get_contents($rohre[2]); proc_close($p);
check(isset(json_decode((string)@file_get_contents("$dir/dienst/stoerung.json"), true)['seit']['anlage']) && !str_contains($raus2, 'Fatal'), 'Minutendienst merkt den Ausfall: ' . $raus2);

// ---- Live-Abfrage der Liste über die Adresse ----
Wiedervorlage::$heute = null; Wiedervorlage::$uhr = null;
$web = static function (string $adresse, string $login = 'carla', string $rechte = 'vorgaenge', ?array $post = null, array $mehr = []) use ($dir, $liste): array {
    parse_str((string)parse_url($adresse, PHP_URL_QUERY), $get);
    $server = ['REQUEST_URI' => $adresse, 'REQUEST_METHOD' => 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_NAME' => rawurlencode(array_column($liste, 'n', 'l')[$login]), 'PRAXISHERZ_ROLLE' => 'benutzer',
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($liste))];
    if ($post !== null) $server = ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded'] + $server;
    $server = $mehr + $server;
    $code = '$_POST = ' . var_export($post ?? [], true) . '; ' . '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_TELEFON_PERSONAL' => "$dir/personal", 'PATH' => (string)getenv('PATH')]);
    fclose($pipes[0]);
    $o = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    clearstatcache();
    check($err === '', 'PHP-Meldung: ' . $err);
    [$text, $c] = explode("\n#CODE=", $o, 2);
    return [(int)$c, json_decode($text, true) ?? [], $text];
};
[$c, $d1] = $web('/telefon/vorgaenge/live?bereich=neu&id=' . $a . '&offen=1&marke=');
check($c === 200 && str_contains($d1['html'], 'vg-zeile') && is_int($d1['neu']) && $d1['anliegen']['ort'] === 'offen', 'Liste mit Stand: ' . json_encode(array_diff_key($d1, ['html' => 1]), JSON_UNESCAPED_UNICODE));
[, $d2] = $web('/telefon/vorgaenge/live?bereich=neu&offen=1&id=' . $a . '&marke=' . $d1['marke']);
check(!isset($d2['html']) && $d2['marke'] === $d1['marke'], 'unverändert: nur der Stand, keine Zeilen');
[, $d3] = $web('/telefon/vorgaenge/live?bereich=neu&id=&marke=' . $d1['marke'], 'anna');
check(str_contains($d3['html'] ?? '', 'Carla hat es offen'), 'Anna sieht, dass Carla es offen hat');
$web('/telefon/vorgaenge/live?bereich=neu&id=&marke=');      // Carlas zweiter Tab liegt im Hintergrund
check(str_contains($web('/telefon/vorgaenge/live?bereich=neu&id=&offen=0&marke=', 'anna')[1]['html'], 'Carla hat es offen'), 'ein Tab im Hintergrund löscht „hat es offen“ nicht');
$web('/telefon/vorgaenge/live?bereich=neu&id=&offen=0&marke=');
check(!str_contains($web('/telefon/vorgaenge/live?bereich=neu&id=&offen=0&marke=', 'anna')[1]['html'], 'hat es offen'), 'sichtbar ohne Anliegen: Eintrag weg');
Vorgaenge::abschliessen($anna, $a, 'erledigt', 0);
[, $d4] = $web('/telefon/vorgaenge/live?bereich=neu&id=' . $a . '&offen=1&marke=' . $d1['marke']);
check(!str_contains($d4['html'], $a) && $d4['anliegen']['ort'] === 'erledigt' && str_contains($d4['anliegen']['wer'], 'Anna'), 'Erledigtes verschwindet, am offenen Anliegen steht, wer es war');
check($web('/telefon/vorgaenge/live?bereich=neu', 'carla', 'sprachmenue')[0] === 403, 'nur mit Recht');
check(($d1['knopf'] ?? null) === $d1['zahlen']['neu'], 'Zahl am Knopf „Anliegen“ kommt mit');
[, $arzt] = $web('/telefon/vorgaenge/live?bereich=neu', 'carla', 'ruecksprache');
check(array_keys($arzt['zahlen'] ?? []) === ['ruecksprache'] && ($arzt['knopf'] ?? null) === $arzt['zahlen']['ruecksprache'], 'Ohne Recht auf Anliegen nur die eigenen Rückfragen: ' . json_encode($arzt['zahlen'] ?? null));
[$c, $w] = $web('/telefon/vorgaenge/sprechzeit?tag=' . Wiedervorlage::plus(date('Y-m-d'), (7 - (int)date('N')) ?: 7) . '&uhr=10:00');
check($c === 200 && $w['warnung'] !== '' && $w['geht'] === true && str_contains($w['text'], 'Sonntag'), 'Sonntag: Warnung, aber möglich: ' . json_encode($w, JSON_UNESCAPED_UNICODE));

// ---- Kaputtmachen: Doppelklick, neu geladene Seite, zweiter PC, fehlende Rechte, falsche Marke, Vertretung ----
$post = static fn(array $p, string $login = 'anna', string $rechte = 'vorgaenge,waehlen', string $adresse = '/telefon/?bereich=neu'): string => $web($adresse, $login, $rechte, $p + ['praxisherz-csrf' => str_repeat('a', 32)])[2];
$sagt = static fn(string $o): string => preg_match_all('#<(?:p|div) class="(?:error|notice)[^>]*>(.*?)</(?:p|div)>#s', $o, $m) ? trim(strip_tags(implode(' | ', $m[1]))) : '(keine Meldung)';
$zahlJobs = static fn(): int => count(glob("$dir/nachrichten/*.json") ?: []);
$g = $neu(['art' => 'sonstiges', 'text' => 'Frage']);
$o = $post(['aktion' => 'vorgang-erledigt', 'id' => $g]);
check(str_contains($o, 'Erledigt: Max Mustermann, Sonstiges.') && preg_match('/name="kennung" value="([0-9a-f]{16})"/', $o, $m1) === 1, 'Erledigt nennt das Anliegen, mit „Rückgängig“: ' . $sagt($o));
$o = $post(['aktion' => 'vorgang-erledigt', 'id' => $g]);
check(preg_match('/name="kennung" value="([0-9a-f]{16})"/', $o, $m2) === 1 && $m1[1] === $m2[1], 'Doppelklick auf „Erledigt“: „Rückgängig“ bleibt');
$o = $post(['aktion' => 'vorgang-abschluss-zurueck', 'id' => $g, 'kennung' => $m1[1]], 'carla');
check(str_contains($o, 'Zu spät') && Vorgaenge::ort($g) === 'erledigt', 'eine Kollegin nimmt nichts Fremdes zurück');
$post(['aktion' => 'vorgang-abschluss-zurueck', 'id' => $g, 'kennung' => $m1[1]]);
check(Vorgaenge::ort($g) === 'offen', 'zurückgenommen');
for ($i = 0; $i < 2; $i++) $o = $post(['aktion' => 'vorgang-loeschen', 'id' => $g], $i ? 'carla' : 'anna');
check(Vorgaenge::ort($g) === 'papierkorb', 'Papierkorb zweimal (zweiter PC, neu geladene Seite): nie endgültig gelöscht: ' . json_encode(Vorgaenge::ort($g)) . $sagt($o));
check(str_contains($html($anna, $g), 'name="endgueltig"'), 'im Papierkorb heißt der Knopf „Endgültig löschen“');
Vorgaenge::verschieben($g, 'offen');
// Anna erledigt, Carla öffnet wieder und erledigt selbst: Annas „Rückgängig“ gilt nicht mehr
$ke = Vorgaenge::abschliessen($anna, $g, 'erledigt', 10);
Vorgaenge::verschieben($g, 'offen'); Vorgaenge::erledigen($carla, $g);
$datei = "$dir/daten/kienzlefon/vorgaenge/erledigt/$g.stand.json"; $s = json_decode((string)file_get_contents($datei), true); $s['erledigt']['zeit'] += 2; file_put_contents($datei, json_encode($s));
wirft(fn() => Vorgaenge::abschlussZurueck($anna, $g, $ke), 'inzwischen von Carla erledigt', 'Zu spät');
Vorgaenge::verschieben($g, 'offen');
// CSRF und Rechte
$n0 = $zahlJobs(); $r1 = $neu(['art' => 'rezept', 'text' => 'Candesartan']);
$marke = Sofort::angebote($anna, $eins($r1))['sofort']['marke'];
$web('/telefon/?bereich=neu', 'anna', 'vorgaenge', ['aktion' => 'vorgang-sofort', 'id' => $r1, 'marke' => $marke, 'praxisherz-csrf' => 'falsch']);
foreach (['vorgang-sofort', 'vorgang-karte', 'vorgang-termin', 'vorgang-nicht', 'vorgang-selbst', 'vorgang-erledigt', 'vorgang-loeschen'] as $x) foreach (['ruecksprache', 'patienten'] as $recht) $post(['aktion' => $x, 'id' => $r1, 'marke' => $marke, 'was' => 'sms', 'an' => '1', 'tag' => '2099-01-01', 'uhr' => '10:00'], 'drb', $recht);
check($zahlJobs() === $n0 && Vorgaenge::ort($r1) === 'offen' && $eins($r1)['stand']['wv'] === null && $eins($r1)['stand']['status'] === 'neu', 'ohne Marke oder Recht geschieht nichts: ' . json_encode($eins($r1)['stand']));
// Verzögerung ausgeschaltet (0 Sekunden): Doppelklick schickt trotzdem nur einmal
Sofort::karte($anna, $r1, 0);
wirft(fn() => Sofort::karte($anna, $r1, 0), 'Karte zweimal ohne Verzögerung', 'schon hinausgegangen');
check($zahlJobs() === $n0 + 1 && Sofort::angebote($anna, $eins($r1))['karte'] === '', 'eine Bitte um die Karte, der Knopf ist so lange weg');
$r2 = $neu(['art' => 'rueckruf', 'text' => 'Bitte anrufen']);
Sofort::nichtErreicht($anna, $r2, 0);
wirft(fn() => Sofort::nichtErreicht($carla, $r2, 0), 'Nicht erreicht zweimal ohne Verzögerung', 'schon hinausgegangen');
check($zahlJobs() === $n0 + 2 && $eins($r2)['stand']['versuch']['n'] === 1, 'eine Nachricht, ein Versuch');
// Der Tag am Knopf ist der nächste Praxistag, nicht der nächste Werktag (Praxisurlaub 11. bis 15. Januar)
Wiedervorlage::$heute = '2027-01-08'; Wiedervorlage::$uhr = '10:00';
$GLOBALS['tf_test_modul'] = $anna;
$h = $html($anna, $r2);
check(str_contains($h, 'Mo, 18.01.') && !str_contains($h, 'Mo, 11.01.'), 'Knopf nennt den nächsten Praxistag: ' . (preg_match('/value="morgen">.*?<\/button>/s', $h, $m) ? $m[0] : '-'));
Wiedervorlage::$heute = null; Wiedervorlage::$uhr = null;
// Ärztin bzw. Arzt nur mit Recht „Rücksprache“: selbst anrufen, „In 1 Stunde noch mal“, wieder öffnen, erledigen
Vorgaenge::ruecksprache($anna, $f, 'drb', $personen, 'Befund erklären?');
$o = $post(['aktion' => 'vorgang-selbst', 'id' => $f, 'an' => '1'], 'drb', 'ruecksprache');
check(str_contains($o, 'Meine Rückrufe') && str_contains($o, 'Petra Probe'), 'steht oben unter „Meine Rückrufe“');
check(substr_count($o, 'data-tf-auf="tf-nicht"') === 1 && str_contains($o, 'value="stunde"') && !str_contains($o, 'value="sms"') && str_contains($o, 'href="tel:0'), 'am Handy: Nummer zum Antippen, „Nicht erreicht“ ohne SMS');
foreach (['ruecksprache,vorgaenge', 'ruecksprache,vorgaenge,waehlen', 'ruecksprache,waehlen'] as $recht) check(substr_count($web('/telefon/?bereich=ruecksprache&id=' . $f, 'drb', $recht)[2], 'data-tf-auf="tf-nicht"') === 1, "„Nicht erreicht“ genau einmal mit $recht");
$o = $post(['aktion' => 'vorgang-nicht', 'id' => $f, 'was' => 'stunde'], 'drb', 'ruecksprache');
check(($eins($f)['stand']['wv']['grund'] ?? '') === 'nicht', 'nicht erreicht, in einer Stunde');
$o = $web('/telefon/?bereich=ruecksprache&id=' . $f, 'drb', 'ruecksprache')[2];
check(!str_contains($o, 'liegt nicht mehr bei Ihnen') && str_contains($o, 'Sie rufen selbst an'), 'der zurückgestellte Rückruf lässt sich öffnen');
$o = $post(['aktion' => 'vorgang-erledigt', 'id' => $f], 'drb', 'ruecksprache', '/telefon/?bereich=ruecksprache&id=' . $f);
check(Vorgaenge::ort($f) === 'erledigt' && preg_match('/name="kennung" value="([0-9a-f]{16})"/', $o, $m) === 1, 'erledigt mit „Rückgängig“');
$post(['aktion' => 'vorgang-abschluss-zurueck', 'id' => $f, 'kennung' => $m[1]], 'drb', 'ruecksprache');
check(Vorgaenge::selbst($eins($f)['stand']) > 0, 'zurück bei „Meine Rückrufe“');
// Fehlt der Arzt heute, übernimmt die Vertretung den zugesagten Rückruf; ist er da, nimmt ihn ihm niemand weg
wirft(fn() => Vorgaenge::selbstAnrufen($dra, $f), 'Arzt ist da', 'jemand anders');
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'bis' => date('Y-m-d'), 'tage' => [date('Y-m-d') => ['drb']]]));
check(isset(Rueckfragen::abwesend()['drb']) && Vorgaenge::meine('dra')['vertreten'] === 1 && Vorgaenge::meine('dra')['rueckrufe'] === 0, 'die Vertretung sieht den offenen Rückruf: ' . json_encode(Vorgaenge::meine('dra')));
check(str_contains($html($dra, $f, ['abwesend' => Rueckfragen::abwesend(), 'ruecksprache' => true]), 'Ich übernehme den Rückruf'), 'Knopf zum Übernehmen');
Vorgaenge::selbstAnrufen($dra, $f);
check($eins($f)['stand']['rs']['an'] === 'dra' && array_column(Vorgaenge::selbstListe($dra), 'id') === [$f], 'steht jetzt bei der Vertretung');
Vorgaenge::selbstAnrufen($dra, $f, false);
check($eins($f)['stand']['rs']['an'] === 'drb', 'doch nicht: die Frage liegt wieder bei dem, den die Anmeldung gefragt hat');

// ---- Auskunftsperson ruft an: nie von selbst an ihre Nummer, und wo es von Hand geht, steht ihr Name daneben ----
zentral("$dir/patienten", static function (string $v): void {
    $max = (int)$v::nachPatientennummer('4711')['rid'];
    $v::auskunftSpeichern($max, 0, ['name' => 'Tanja Beispiel', 'art' => 'kind', 'telefon' => '0175 1112220', 'umfang' => 'alles'], 'Test');
    $v::auskunftWiderrufen($max, $v::auskunftSpeichern($max, 0, ['name' => 'Wilma Weg', 'art' => 'kind', 'telefon' => '0175 1112221'], 'Test'), 'Test');
    $v::auskunftSpeichern($max, 0, ['name' => 'Paula Beispiel', 'art' => 'ehe', 'telefon' => '0170 1234567'], 'Test');
});
$t = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg', 'telefon' => '0175 1112220']);
$x = Sofort::angebote($anna, $eins($t));
check($x['sofort'] === null && $x['karte'] !== '' && $x['termin'] !== '' && str_contains($x['wem'], 'Tanja Beispiel'), 'Tochter ruft an: kein Versand mit einem Klick: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
$h = $html($anna, $t);
check(!str_contains($h, 'vorgang-sofort') && substr_count($h, 'Die Nummer gehört Tanja Beispiel') === 4, 'an jeder Stelle mit dieser Nummer steht, wem sie gehört: ' . substr_count($h, 'Die Nummer gehört Tanja Beispiel'));
$zahl = static fn(): int => count(glob("$dir/nachrichten/*.json") ?: []);
$n0 = $zahl();
wirft(fn() => Sofort::karte($anna, $t, 0), 'stand der Hinweis nicht am Knopf, geht nichts hinaus', 'nichts verschickt');
check($zahl() === $n0 && $x['frage'] === '' && $x['fremd'] !== '' && str_contains($h, 'name="fremd" value="' . $x['fremd'] . '"') && !str_contains($h, 'Trotzdem dorthin senden?'), 'Tochter: Hinweis, keine Rückfrage');
Sofort::karte($anna, $t, 0, $x['fremd']);
check($zahl() === $n0 + 1, 'mit Hinweis geht die Bitte um die Karte hinaus');
$w = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg', 'telefon' => '0175 1112221']);
$x = Sofort::angebote($anna, $eins($w));
check($x['sofort'] === null && $x['karte'] === '' && $x['termin'] === '' && $x['nicht'] === '', 'widerrufen: gar keine fertige Nachricht dorthin');
check(!$x['hinterlegt'] && $x['stimmt'] === '' && $x['neutral'] === Sofort::neutralerText($anna) && $x['frage'] !== '', 'nur der neutrale Text, und der erst nach einer Rückfrage');
wirft(fn() => Sofort::karte($anna, $w, 0), 'auch nicht über einen alten Knopf', 'nichts verschickt');
wirft(fn() => Sofort::karte($anna, $w, 0, $x['fremd']), 'auch nicht mit gesehenem Hinweis', 'nicht hinterlegt');
$h = $html($anna, $w);
check(str_contains($h, 'einer früheren Auskunftsperson') && preg_match('/name="an" value=""/', $h) === 1, 'das Feld ist nicht mit ihrer Nummer vorbelegt');
$g = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg']);
check(($x = Sofort::angebote($anna, $eins($g)))['sofort'] !== null && $x['wem'] === '' && !str_contains($html($anna, $g), 'Die Nummer gehört'), 'eigene Nummer des Patienten (auch wenn die Ehefrau sie mitbenutzt): wie bisher');
check($x['sofort']['satz'] === 'Die Handynummer gehört auch Paula Beispiel.' && str_contains($html($anna, $g), 'Die Handynummer gehört auch Paula Beispiel.') && !str_contains($html($anna, $g), 'Trotzdem dorthin'), 'geteilte Nummer: ein Klick, aber der Hinweis steht da');
// Neu eingetragen, während die Seite offen war: Der alte Knopf schickt nichts
$n = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg', 'name' => 'Petra Probe', 'geburtsdatum' => '03.04.1960', 'telefon' => '0171 7654321']);
$alt = Sofort::angebote($anna, $eins($n))['sofort'];
check($alt !== null && $alt['satz'] === '' && !str_contains($html($anna, $n), 'tf-sms-nein') && !str_contains($html($anna, $n), 'name="fremd"'), 'ohne fremde Nummer ändert sich nichts');
zentral("$dir/patienten", static fn(string $v) => $v::auskunftSpeichern((int)$v::nachPatientennummer('4712')['rid'], 0, ['name' => 'Otto Probe', 'art' => 'ehe', 'telefon' => '0171 7654321'], 'Test'));
wirft(fn() => Sofort::senden($anna, $n, $alt['marke'], 0), 'Seite noch ohne Hinweis', 'nichts verschickt');
Sofort::senden($anna, $n, Sofort::angebote($anna, $eins($n))['sofort']['marke'], 0);
check(Vorgaenge::ort($n) === 'erledigt', 'mit Hinweis ein Klick');
$o = $neu(['art' => 'rezept', 'text' => 'x', 'name' => 'Unbekannt Verstanden', 'geburtsdatum' => '', 'telefon' => '0175 1112220']);
check(str_contains(Sofort::angebote($anna, $eins($o))['wem'], 'Tanja Beispiel'), 'auch ohne zugeordneten Patienten');
foreach ([$t, $w, $g, $o] as $id) Vorgaenge::verschieben($id, 'papierkorb');

// ---- Stationshandy des Heims: wie bei der Auskunftsperson, und nie als Handynummer des Bewohners ----
zentral("$dir/patienten", static function (string $v): void {
    $heim = $v::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => ''], 'fest', 'Test');
    $wb = $v::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => 'WB 1', 'telefon' => '0175 1112229', 'fax' => ''], 'Test');
    $v::heimSetzen((int)$v::nachPatientennummer('4711')['rid'], $heim, $wb, '12', 'Test');
});
$s = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg', 'telefon' => '0175 1112229']);
Vorgaenge::patientWaehlen($anna, $s, '4711');
$x = Sofort::angebote($anna, $eins($s));
check($x['sofort'] === null && $x['karte'] === '' && $x['neutral'] !== '' && $x['stimmt'] === '' && str_contains($x['wem'], 'SH Beispiel'), 'Heim ruft an: nur der neutrale Text: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
check(!str_contains($h = $html($anna, $s), 'vorgang-sofort') && str_contains($h, 'Die Nummer gehört SH Beispiel'), 'am Feld steht, wem die Nummer gehört');
check(substr_count($h, 'data-frage="Trotzdem dorthin senden?"') === 2 && substr_count($h, 'name="fremd" value="' . $x['fremd'] . '"') === 2, 'Heim: jeder Knopf fragt nach: ' . substr_count($h, 'data-frage="Trotzdem dorthin senden?"') . '/' . substr_count($h, 'name="fremd"'));
$n0 = $zahl();
wirft(fn() => Sofort::karte($anna, $s, 0), 'Heim: nie ohne Hinweis (Karte)', 'nichts verschickt');
wirft(fn() => Sofort::termin($anna, $s, '2027-01-08', '10:30', true, 0), 'Heim: nie ohne Hinweis (Termin)', 'nichts verschickt');
wirft(fn() => Sofort::nichtErreicht($anna, $s, 0), 'Heim: nie ohne Hinweis (nicht erreicht)', 'nichts verschickt');
wirft(fn() => Sofort::neutral($anna, $s, 0), 'Heim: auch der neutrale Text nie ohne Hinweis', 'nichts verschickt');
// Von Hand getippte Heimnummer am Anliegen: Der Server lehnt ab, danach steht der Hinweis da, der Text bleibt
$hz = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg']);
$hzPost = ['aktion' => 'vorgang-sms', 'id' => $hz, 'praxisherz-csrf' => str_repeat('a', 32), 'an' => '0175 1112229', 'text' => 'Bitte melden Sie sich.'];
$o = $web('/telefon/?bereich=neu&id=' . $hz, 'anna', 'vorgaenge', $hzPost)[2];
check($zahl() === $n0 && str_contains($o, 'Es wurde nichts verschickt') && str_contains($o, 'gehört SH Beispiel WB 1, nicht dem Patienten') && str_contains($o, '>Bitte melden Sie sich.</textarea>') && preg_match('/name="an" value="0175 1112229"[^>]*data-sms-frage="Trotzdem/', $o) === 1
    && preg_match('/data-handy="an" data-frage="Trotzdem dorthin senden\?"/', $o) === 1 && preg_match('/value="vorgang-sms">.*?name="fremd" value="([a-f0-9]{16})"/s', $o, $m) === 1, 'getippte Heimnummer');
$web('/telefon/?bereich=neu&id=' . $hz, 'anna', 'vorgaenge', $hzPost + ['fremd' => $m[1] ?? '', 'ungeprueft' => '1']);
check($zahl() === $n0 + 1, 'nach der Rückfrage geht sie hinaus');
Vorgaenge::verschieben($hz, 'papierkorb');
// E-Mail-Anliegen: Beim Patienten steht die Adresse des Heims. Der Absender ist vorgewählt, an die andere geht es nur mit Hinweis und Rückfrage.
zentral("$dir/patienten", static function (string $v): void {
    $r = (int)$v::festZurNummer('030 5550100', 'telefon')['rid'];
    $v::speichern($r, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => 'heim@example.org', 'kim' => '', 'anschrift' => ''], 'fest', 'Test');
});
$mailAn = static function (string $von, array $patient, string $wahl = '') use ($mailV): array {
    $v = ['daten' => ['email' => $von] + $mailV['daten']] + $mailV;
    $f = null;
    return [(new ReflectionMethod(Ansicht::class, 'mailAn'))->invokeArgs(null, [$v, $patient, Vorgaenge::mailEmpfaenger($v, $patient), $wahl, &$f]), $f];
};
$p = Sofort::patient($anna, $eins($s));
wirft(fn() => Sofort::hinweisPruefen($anna, $s, 'heim@example.org', ''), 'an die Heimadresse geht ohne Hinweis nichts', 'nichts verschickt');
[$o, $f] = $mailAn('max@example.org', ['email' => 'heim@example.org'] + $p);
check($f === '' && str_contains($o, 'heim@example.org: Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten.') && preg_match('/<option value="heim@example.org" data-sms-frage="Trotzdem/', $o) === 1 && str_contains($o, 'name="fremd"'), 'Antwort: Heimadresse in der Auswahl');
check($mailAn('max@example.org', ['email' => 'heim@example.org'] + $p, 'heim@example.org')[1] === 'Trotzdem dorthin senden?', 'gewählt: mit Rückfrage');
[$o, $f] = $mailAn('heim@example.org', $p);
check($f === '' && str_contains($o, 'gehört SH Beispiel') && !str_contains($o, 'data-sms-frage'), 'das Heim hat selbst geschrieben: Hinweis, keine Rückfrage');
check($mailAn('max@example.org', $p)[0] === '<div class="ph-aw-an tf-mail-an">an <strong>max@example.org</strong></div>', 'sonst wie bisher');
check(PraxisherzTelefon\Verzeichnis::mailFehlt(['daten' => ['email' => 'heim@example.org'] + $mailV['daten']] + $mailV, $p, true) === null
    && PraxisherzTelefon\Verzeichnis::mailFehlt(['daten' => ['email' => 'neu@example.org'] + $mailV['daten']] + $mailV, $p, true) === ['neu@example.org', ''], 'Heimadresse wird nicht zum Speichern beim Patienten angeboten');
$p = Sofort::patient($anna, $eins($s));
check($p !== null && !PraxisherzTelefon\Verzeichnis::handyUebernehmen($eins($s), $p) && PraxisherzTelefon\Verzeichnis::nummerFehlt($eins($s), $p) === '', 'die Nummer der Station wird nie beim Bewohner eingetragen');
Vorgaenge::verschieben($s, 'papierkorb');

// ---- Nummer nicht beim Patienten hinterlegt: für bekannte und unbekannte Personen dasselbe, mehr erst nach „Nummer stimmt“ ----
@mkdir("$dir/meldungen", 0770);
PraxisherzPatienten::$meldungen = "$dir/meldungen"; putenv("PRAXISHERZ_PATIENTEN_MELDUNGEN=$dir/meldungen");
$gemeldet = static fn(): array => array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/meldungen/*.json") ?: []);
zentral("$dir/patienten", static fn(string $v) => $v::speichern(0, ['nachname' => 'Ohne', 'vorname' => 'Olga', 'geburt' => '07.08.1955', 'nummer' => '4790'], 'patient', 'anna'));
$rx = ['art' => 'rezept', 'text' => 'Ramipril 5 mg'];
$fremder = $neu($rx + ['name' => 'Udo Unbekannt', 'geburtsdatum' => '09.09.1949', 'telefon' => '0160 1111111']);
$andere = $neu($rx + ['nummer' => '4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '01.02.1950', 'telefon' => '0160 1111111']);
$nora = $neu($rx + ['nummer' => '4713', 'name' => 'Nora Nein', 'geburtsdatum' => '05.06.1970', 'telefon' => '0160 1111111']);
$fertige = ['sofort' => null, 'karte' => '', 'termin' => '', 'nicht' => '', 'kurz' => ['boegen' => [], 'text' => '']];
foreach (['unbekannt' => $fremder, 'andere Nummer hinterlegt' => $andere, 'möchte keine SMS' => $nora] as $was => $a) {
    $x = Sofort::angebote($anna, $eins($a));
    check(array_intersect_key($x, $fertige) == $fertige && $x['neutral'] === Sofort::neutralerText($anna) && $x['weg'] === 'sms' && $x['stimmt'] === '', "$was: nur der neutrale Text: " . json_encode($x, JSON_UNESCAPED_UNICODE));
    wirft(fn() => Sofort::karte($anna, $a, 0), "$was: keine fertige Antwort", 'nicht hinterlegt');
    wirft(fn() => Sofort::termin($anna, $a, '2027-01-08', '10:30', false, 0), "$was: kein Termin", 'nicht hinterlegt');
    wirft(fn() => Sofort::freiPruefen($anna, $a, '+491601111111', 'Ihr Rezept ist fertig.', []), "$was: eigener Text nur nach der Rückfrage", 'nicht hinterlegt');
    Sofort::freiPruefen($anna, $a, '+491601111111', 'Ihr Rezept ist fertig.', ['ungeprueft' => '1']);
    Sofort::freiPruefen($anna, $a, '+491601111111', Sofort::neutralerText($anna), []);
    $h = $html($anna, $a);
    check(!str_contains($h, 'vorgang-sofort') && !str_contains($h, 'vorgang-kurz') && substr_count($h, 'data-sms-text=') === 1 && str_contains($h, 'data-frage="Nicht hinterlegt – senden?"') && str_contains($h, 'value="vorgang-neutral"'), "$was: Seite");
}
check(Sofort::angebote($anna, $eins($andere))['bisher'] === '+491701234567' && Sofort::angebote($anna, $eins($fremder))['bisher'] === '', 'das Team sieht, dass eine andere hinterlegt ist');
$texte = [];
foreach ([$fremder, $andere, $nora] as $a) { $r = Sofort::neutral($anna, $a, 0); $texte[] = $job($r['job'])['text'] . '|' . $job($r['job'])['an']; check(Vorgaenge::ort($a) === 'offen', 'das Anliegen bleibt offen'); }
check(count(array_unique($texte)) === 1 && !preg_match('/Muster|Udo|Nora|Rezept/', $texte[0]), 'bekannt oder nicht: genau dieselbe Nachricht: ' . json_encode($texte, JSON_UNESCAPED_UNICODE));
wirft(fn() => Sofort::neutral($anna, $fremder, 0), 'Doppelklick', 'schon hinausgegangen');
check($gemeldet() === [], 'nichts davon ändert das Verzeichnis');
// Andere Nummer als hinterlegt: am Patienten steht die bisherige, ersetzt wird nach Rückfrage
$h = $html($anna, $andere, ['patienten' => [], 'verzeichnis' => true, 'gewaehlt' => Vorgaenge::gewaehlt($anna, $eins($andere)), 'darf_waehlen_patient' => true]);
check(str_contains($h, 'Andere Nummer als hinterlegt:') && str_contains($h, '0160 1111111 statt 0170 1234567') && str_contains($h, 'unter der bisherigen Nummer nachfragen') && str_contains($h, 'name="bisher" value="+491701234567"') && str_contains($h, 'data-frage="Wirklich ersetzen?"'), 'Hinweis am Patienten');
// Noch keine Nummer hinterlegt: bestätigen und senden in einem Klick
$olga = $neu($rx + ['nummer' => '4790', 'name' => 'Olga Ohne', 'geburtsdatum' => '07.08.1955', 'telefon' => '0160 2222222']);
$x = Sofort::angebote($anna, $eins($olga));
check($x['sofort'] !== null && $x['stimmt'] !== '' && $x['karte'] !== '' && $x['neutral'] !== '', 'alles da, mit Bestätigung');
$h = $html($anna, $olga, ['zugeordnet' => Sofort::patient($anna, $eins($olga))]);
check(str_contains($h, 'Nummer stimmt – eintragen und senden') && str_contains($h, 'name="stimmt" value="' . $x['stimmt'] . '"') && str_contains($h, 'ist beim Patienten noch nicht hinterlegt'), 'Knopf sagt, was er tut');
wirft(fn() => Sofort::karte($anna, $olga, 0), 'ohne Bestätigung nichts', 'nicht hinterlegt');
wirft(fn() => Sofort::karte($anna, $olga, 0, '', str_repeat('0', 16)), 'mit falscher Marke nichts', 'nicht hinterlegt');
check($gemeldet() === [], 'bis dahin nichts eingetragen');
$r = Sofort::senden($anna, $olga, $x['sofort']['marke'], 0);
$g = $gemeldet();
check(count($g) === 1 && $g[0]['kontakt_bestaetigt'] === true && $g[0]['handy'] === '+491602222222' && $g[0]['patient']['nummer'] === '4790' && $g[0]['wer'] === 'Anna Beispiel' && Vorgaenge::ort($olga) === 'erledigt' && $job($r['job'])['an'] === '+491602222222', 'bestätigt, eingetragen, verschickt, erledigt: ' . json_encode($g, JSON_UNESCAPED_UNICODE));
$olga2 = $neu($rx + ['nummer' => '4790', 'name' => 'Olga Ohne', 'geburtsdatum' => '07.08.1955', 'telefon' => '0160 2222222']);
check(Sofort::angebote($anna, $eins($olga2))['hinterlegt'], 'gilt sofort, auch bevor die Basis es eingetragen hat');
// Selbst geschrieben mit „Nummer stimmt“; eine getippte andere Nummer wird dabei nie eingetragen
zentral("$dir/patienten", static fn(string $v) => $v::speichern(0, ['nachname' => 'Leer', 'vorname' => 'Lutz', 'geburt' => '08.09.1956', 'nummer' => '4791'], 'patient', 'anna'));
$lutz = $neu($rx + ['nummer' => '4791', 'name' => 'Lutz Leer', 'geburtsdatum' => '08.09.1956', 'telefon' => '0160 3333333']);
$st = Sofort::angebote($anna, $eins($lutz))['stimmt'];
Sofort::freiPruefen($anna, $lutz, '+491604444444', 'Hallo', ['stimmt' => $st, 'ungeprueft' => '1']); check(count($gemeldet()) === 1, 'andere Nummer getippt: nichts eingetragen');
Sofort::freiPruefen($anna, $lutz, '+491603333333', 'Hallo', ['stimmt' => $st, 'ungeprueft' => '1']); check(count($gemeldet()) === 2 && in_array('+491603333333', array_column($gemeldet(), 'handy'), true), 'eigene Nummer: eingetragen');
// E-Mail genauso: ohne hinterlegte Adresse keine Anrede aus dem Verzeichnis
$mv = static fn(string $von): array => ['daten' => ['email' => $von, 'vorname' => 'Max', 'nachname' => 'Mustermann', 'echt' => 'ja'] + $mailV['daten']] + $mailV;
$mp = PraxisherzTelefon\Verzeichnis::nachPatientennummer('4711');
$mt = static function (?array $p) use ($mv, $anna): string { $GLOBALS['tf_test_modul'] = $anna; return (new ReflectionMethod(Ansicht::class, 'mailTeil'))->invoke(null, $mv('neu@example.org'), 'neu', 'x', ['mail_bereit' => true, 'praxis_daten' => ['name' => 'Praxis Beispiel']], true, $p); };
$bekannt = $mt($mp);
check(str_contains($bekannt, 'name="stimmt"') && str_contains($bekannt, 'ist beim Patienten noch nicht hinterlegt'), 'E-Mail: Adresse lässt sich mit dem Senden bestätigen');
// Der Haken lässt sich herausnehmen (die Tochter ruft an); schreibt jemand mit anderem oder ohne Namen, wird nichts zum Eintragen angeboten
check(preg_match('/<input type="checkbox" name="stimmt" value="[a-f0-9]{16}" checked data-sms-stimmt="/', $bekannt) === 1 && str_contains($bekannt, 'Adresse stimmt, beim Patienten eintragen'), 'sichtbarer Haken statt verstecktem Feld');
foreach ([['vorname' => 'Tanja'], ['vorname' => '', 'nachname' => '']] as $x) check(Sofort::kontakt(['daten' => $x + $mv('neu@example.org')['daten']] + $mailV, $mp, 'neu@example.org') === ['hinterlegt' => false, 'stimmt' => '', 'bisher' => ''], 'anderer Absender: Adresse wird nicht nebenbei die des Patienten');
zentral("$dir/patienten", static fn(string $v) => $v::speichern((int)$mp['rid'], ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.02.1950', 'handy' => '0170 1234567', 'nummer' => '4711', 'geschlecht' => 'male', 'email' => 'max@example.org'], 'patient', 'anna'));
$mp = PraxisherzTelefon\Verzeichnis::nachPatientennummer('4711');
$gleich = static fn(string $h): string => preg_match('/<textarea[^>]*>(.*?)<\/textarea>/s', $h, $m) ? $m[1] : '?';
check(!str_contains($mt($mp), 'Herr Mustermann') && $gleich($mt($mp)) === $gleich($mt(null)) && substr_count($mt($mp), 'data-sms-text=') === 1, 'andere Adresse hinterlegt: dieselbe Vorlage wie bei Unbekannten: ' . $gleich($mt($mp)));
putenv('PRAXISHERZ_PATIENTEN_MELDUNGEN'); PraxisherzPatienten::$meldungen = null;

// Fertige Antworten und SMS-Feld urteilen gleich – auch ohne Recht „patienten“ und wenn nur Name und Handynummer passen (kein Geburtsdatum genannt)
zentral("$dir/patienten", static fn(string $v) => $v::speichern(0, ['nachname' => 'Handmann', 'vorname' => 'Hanna', 'geburt' => '08.09.1956', 'nummer' => '4795', 'handy' => '0160 5555555'], 'patient', 'anna'));
$hanna = $neu(['name' => 'Hanna Handmann', 'geburtsdatum' => '', 'telefon' => '0160 5555555'] + $rx);
foreach (['vorgaenge', 'vorgaenge,patienten'] as $r) {
    $o = $web('/telefon/?bereich=neu&id=' . $hanna, 'anna', $r)[2];
    check(str_contains($o, 'vorgang-sofort') && !str_contains($o, 'bei keinem zugeordneten Patienten hinterlegt') && !str_contains($o, 'data-sms-frage='), "hinterlegte Nummer gilt überall ($r)");
}
$fremdeNr = $neu(['name' => 'Hanna Handmann', 'geburtsdatum' => '', 'telefon' => '0160 6666666'] + $rx);
$o = $web('/telefon/?bereich=neu&id=' . $fremdeNr, 'anna', 'vorgaenge')[2];
check(!str_contains($o, 'vorgang-sofort') && str_contains($o, 'bei keinem zugeordneten Patienten hinterlegt'), 'Gegenprobe: andere Nummer');

// Keine Namen und Nummern in Adressen der Seite und in den Hinweisen für die Startseite
$o = $web('/telefon/?bereich=neu', 'anna', 'vorgaenge,waehlen')[2];
// Zufällige Kennungen (hex) können „0170“ enthalten: vorher herausnehmen; eine reine Ziffernfolge bleibt stehen
$ohne = (string)preg_replace('/(?<![0-9a-z])(?=[0-9]*[a-f])[0-9a-f]{12,}(?![0-9a-z])/', 'x', $o);
check(preg_match('/(href|action)="[^"]*(Mustermann|Probe|0170|1234567)/', $ohne) === 0, 'keine Patientendaten in Adressen');
$o = $web('/telefon/hinweise?team=1', 'dra', 'ruecksprache,vorgaenge')[2];
check(!preg_match('/Mustermann|Probe|1234567|7654321/', $o), 'keine Patientendaten auf der Startseite: ' . $o);

echo "sofort.php: alles in Ordnung\n";
