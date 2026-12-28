<?php
declare(strict_types=1);
// Automatischer Anruf vor dem Termin: Vorgabe aus, nur mit eigener Zustimmung und nur ohne SMS und E-Mail, Tag und Uhrzeit, Zahl der Versuche und Anrufe, nie zweimal, Fragen und Antworten des
// Telefons (versiegelt), Geburtsdatum vor allem anderen, Folgen der Tasten, „Bitte klären“, Probeanruf, Anzeige, Löschen. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require __DIR__ . '/menue_hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Anliegen, EinstAnsicht, Erinnerung, ErinnerungAnsicht, Erinnerungsanruf, ErinnerungsanrufAnsicht, ErinnerungsanrufDienst, Hinweise, Klaeren, Menue, Online, Pflege, Sicherungshalt, Speicher, TagAnsicht, Terminarten, Termine, Zeit};

const TEXTE = ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']];
const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
$jetzt = Zeit::$jetzt;
$auf = static function (string $tag, string $uhr): void { Zeit::$jetzt = uhr($tag, $uhr); };
$db = static function (string $sql): void { (new PDO('sqlite:' . $GLOBALS['dir'] . '/patienten/patienten.sqlite'))->exec($sql); Verzeichnis::zuruecksetzen(); };
$tun = static function (array $in, string $rechte = '') use (&$k): array { return Aktionen::tun($rechte === '' ? $k : modul($GLOBALS['dir'], ['PRAXISHERZ_RECHTE' => $rechte]), $in, 'carla', 'Carla Muster'); };
$neu = static function (string $tag, string $uhr, array $patient = MAX, array $mehr = []) use (&$k): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'schon' => 1], 'Carla')['id']; };
$erinnern = static fn(): array => $tun(['aktion' => 'erinnerung-speichern', 'an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => [$GLOBALS['B']]]);
$an = static fn(array $mehr = []): array => $tun($mehr + ['aktion' => 'anrufe-speichern', 'an' => '1', 'von' => '10', 'bis' => '17', 'versuche' => '2', 'je_tag' => '20']);
$zeile = static function (int $id) use (&$k): string { return strip_tags(ErinnerungAnsicht::zeile((array)Termine::eins($k, $id))); };
$ansagen = static function (string $stand = 'ok', array $fehlt = []): void { file_put_contents(ErinnerungsanrufDienst::ordner('telefon.json'), json_encode(['format' => 1, 'stand' => $stand, 'bereit' => hash('sha256', (string)@file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json'))), 'fehlt' => $fehlt, 'telefone' => [['nummer' => '201', 'name' => 'Empfang'], ['nummer' => '0301234', 'name' => 'zu lang']]])); };
/** Frische Praxis: Max hat nur ein Festnetz, Eva ein Handy; beide haben Erinnerungen zugestimmt */
$praxis = static function (bool $alles = true) use ($jetzt, $db, $erinnern, $an, $ansagen, &$k): void {
    global $dir, $wp;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage', 'austausch'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], ['texte' => TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = $jetzt; Anliegen::$austausch = "$dir/austausch";
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'tel' => ['030 23125200'], 'tel_art' => ['Privat']], 'patient');
    Verzeichnis::speichern(0, ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01', 'handy' => '0171 7654321'], 'patient');
    $db("UPDATE patienten SET einw_erinnerung = 'ja'");
    ErinnerungAnsicht::$modul = $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $GLOBALS['B'] = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
    Terminarten::zeitenSpeichern($k, $GLOBALS['B'], ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
    if (!$alles) return;
    $erinnern(); $an(); $ansagen();
    Erinnerungsanruf::merken($k, MAX, true, 'Carla Muster');
};
/** Frage des Telefons, eine Runde, entschlüsselte Antwort */
$frage = static function (string $art, string $ruf, array $mehr = []) use (&$k): ?array {
    $name = bin2hex(random_bytes(16)); $schluessel = random_bytes(32);
    file_put_contents(ErinnerungsanrufDienst::ordner("auftraege/$name.json"), versiegeln('ansage', $name, $mehr + ['format' => 1, 'art' => $art, 'ruf' => $ruf, 'zeit' => time(), 'k' => Menue::b64($schluessel)], ErinnerungsanrufDienst::ordner('schluessel.json')));
    ErinnerungsanrufDienst::runde($k);
    check(!is_file(ErinnerungsanrufDienst::ordner("auftraege/$name.json")), 'die Frage ist weg');
    $roh = (string)@file_get_contents($f = ErinnerungsanrufDienst::ordner("antworten/$name.json"));
    if ($roh === '') return null;
    unlink($f);
    foreach (['23125200', 'Mustermann', 'ansage"', 'stand"'] as $x) check(!str_contains($roh, $x), 'offen in der Antwort: ' . $x);
    $a = json_decode($roh, true);
    $klar = sodium_crypto_aead_chacha20poly1305_ietf_decrypt((string)base64_decode(strtr($a['ct'], '-_', '+/')), "praxisherz-menue-v1|antwort|$name", (string)base64_decode(strtr($a['nonce'], '-_', '+/')), $schluessel);
    return array_diff_key((array)json_decode((string)$klar, true), ['format' => 1]);
};
/** Den nächsten Anruf beginnen; '' = keiner */
$ruf = static function (array $fehlt = []) use (&$k): string { return Erinnerungsanruf::naechster($k, $fehlt)['ruf'] ?? ''; };
/** Ein Anruf bis zu dieser Taste (0 = nichts gewählt) */
$anruf = static function (int $wahl, string $geburt = '01041970') use ($frage, $ruf): array {
    $r = $ruf(); check($r !== '', 'ein Anruf ist fällig');
    check(($frage('wen', $r)['nummer'] ?? '') === '03023125200', 'Nummer');
    $g = $frage('geburt', $r, ['geburt' => $geburt]);
    $a = $wahl ? $frage('wahl', $r, ['wahl' => $wahl]) : null;
    $frage('ende', $r, ['ausgang' => 'still']);
    return [$g, $a, $r];
};

// ---- Vorgabe aus; einschalten nur mit Telefon und Terminerinnerung ----
$praxis(false); $db("UPDATE patienten SET einw_erinnerung = 'ja'");
check(!Erinnerungsanruf::eingeschaltet() && !Erinnerungsanruf::an() && Erinnerungsanruf::pruefwert() === '' && !is_dir(ErinnerungsanrufDienst::ordner()) && !is_file(Erinnerungsanruf::marke()), 'Vorgabe: aus');
check(scheitert($an, InvalidArgumentException::class, 'ohne Erinnerung') === 'Bitte zuerst die Terminerinnerung einschalten.', 'erst die Erinnerung');
check(str_contains($e = EinstAnsicht::seite($k, 'akut'), 'Automatischer Anruf') && str_contains($e, 'Bitte zuerst oben einschalten'), 'Einstellungen ohne Erinnerung');
$erinnern();
Anliegen::$austausch = "$dir/nirgends"; check(str_contains(scheitert($an, InvalidArgumentException::class, 'ohne Telefon'), 'Modul Telefon'), 'ohne Telefon'); Anliegen::$austausch = "$dir/austausch";
foreach ([['von' => '7'], ['bis' => '20'], ['von' => '12', 'bis' => '12'], ['versuche' => '4'], ['versuche' => '0'], ['je_tag' => '101'], ['je_tag' => 'x']] as $falsch) scheitert(fn() => $an($falsch), InvalidArgumentException::class, json_encode($falsch));
scheitert(fn() => $tun(['aktion' => 'anrufe-speichern'], 'kalender'), InvalidArgumentException::class, 'nur mit dem Recht „einstellen“');
scheitert(fn() => $tun(['aktion' => 'anrufe-probe', 'nummer' => '201'], 'kalender'), InvalidArgumentException::class, 'Probe nur mit dem Recht „einstellen“');
Pflege::lauf($k); check(json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), true) === ['format' => 1, 'an' => false, 'ansagen' => [], 'arten' => []] && !is_file(Erinnerungsanruf::marke()), 'mit der Erinnerung nur „aus“, damit das Telefon seine Geräte nennt');
check(str_starts_with($an()[0], 'Eingeschaltet.') && $an()[0] === 'Gespeichert.' && is_file(Erinnerungsanruf::marke()), 'eingeschaltet, Marke für den Dienst');
check(ErinnerungsanrufDienst::zustand()['art'] === 'gelb', 'das Telefon weiß es noch nicht'); $ansagen('stimme'); check(ErinnerungsanrufDienst::zustand()['art'] === 'rot', 'keine Stimme'); $ansagen(); check(ErinnerungsanrufDienst::zustand()['text'] === 'Läuft.', 'läuft');
check(ErinnerungsanrufDienst::telefone() === [['nummer' => '201', 'name' => 'Empfang']], 'nur eigene Telefone');

// ---- Zustimmung: eine eigene, am Termin und beim Vergeben ----
$t = $neu('2027-01-15', '08:00');                                                                     // Freitag, angerufen wird am Donnerstag
check(Erinnerung::lage($k, (array)Termine::eins($k, $t))['grund'] === Erinnerung::OHNE && str_contains($zeile($t), 'Darf automatisch angerufen werden?'), 'erst fragen: ' . $zeile($t));
check(str_contains(ErinnerungAnsicht::menue((array)Termine::eins($k, $t)), 'Darf automatisch angerufen werden') && Erinnerungsanruf::patient($k, MAX) === 'frage' && ErinnerungAnsicht::auskunft($k, MAX, $GLOBALS['B'], 0)['anruf'] === 'frage', 'Knopf und Haken');
$auf('2027-01-14', '10:00'); check($ruf() === '', 'ohne Zustimmung kein Anruf'); Zeit::$jetzt = $jetzt;
check($tun(['aktion' => 'anrufe-ja', 'id' => $t, 'ja' => 1, 'von_tag' => '2027-01-15'], 'kalender')[1] === '/?tag=2027-01-15&id=' . $t && Erinnerungsanruf::zugestimmt($k, MAX) === true && Erinnerungsanruf::patient($k, MAX) === 'ja', 'zugestimmt');
check($zeile($t) === 'wird am Do 14.01. ab 10 Uhr angerufen' && str_contains(ErinnerungAnsicht::menue((array)Termine::eins($k, $t)), 'Keine automatischen Anrufe mehr'), $zeile($t));
check(!str_contains((string)json_encode(Speicher::zeilen('SELECT * FROM anruf_ja')), '4711'), 'keine Patientennummer in der Tabelle');
$tun(['aktion' => 'anrufe-ja', 'id' => $t, 'ja' => 0]); check($zeile($t) === 'möchte keine automatischen Anrufe' && Erinnerungsanruf::patient($k, MAX) === '', 'abbestellt'); $tun(['aktion' => 'anrufe-ja', 'id' => $t, 'ja' => 1]);
$z = Aktionen::danach('nachVergeben', $k, ['anrufen_ja' => '1'], $neu('2027-01-20', '08:00', EVA), 'Carla Muster');
check(str_contains($z, 'automatisch angerufen') && Erinnerungsanruf::zugestimmt($k, EVA) === true, 'Haken beim Vergeben: ' . $z);
check(Erinnerungsanruf::patient($k, EVA) === '', 'Eva bekommt eine SMS, sie wird nie angerufen');
$b = json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), true);
check($b['an'] === true && $b['arten'] === [] && !str_contains((string)json_encode($b), 'Muster'), 'bereit.json: ohne Terminart und Namen');
ErinnerungsanrufDienst::bereitstellen($k); $b = json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), true);
check($b['ansagen'] === ['3-0480', 'morgen-0480', 'morgen-0630'] || $b['ansagen'] === ['morgen-0480', 'morgen-0630'], 'Ansagen: ' . json_encode($b['ansagen']));

// ---- Tag und Stunde ----
$praxis(); $t = $neu('2027-01-15', '08:00');
foreach ([['2027-01-13', '11:00'], ['2027-01-14', '09:59'], ['2027-01-14', '17:00'], ['2027-01-15', '07:00']] as [$d, $u]) { $auf($d, $u); check($ruf() === '', "kein Anruf am $d um $u"); }
$auf('2027-01-14', '10:00'); touch($halt = Sicherungshalt::datei());
check($ruf() === '' && Sicherungshalt::was()[0] === 'Automatische Anrufe' && ErinnerungsanrufDienst::zustand()['art'] === 'rot' && str_contains(Hinweise::liste($k, ['kalender' => true], '/kalender')[0]['titel'], 'angehalten'), 'Daten aus einer Sicherung: kein Anruf von selbst');
check(str_contains(Ansicht::sicherungshalt($k, '/'), 'Das bestätigt ein Admin.'), 'ohne Admin kein Knopf');
$admin = modul($GLOBALS['dir'], ['PRAXISHERZ_ROLLE' => 'admin']); check(str_contains(Ansicht::sicherungshalt($admin, '/'), 'Geprüft, weiter') && Aktionen::tun($admin, ['aktion' => 'sicherung-geprueft'], 'anna', 'Anna')[1] === '/' && !is_file($halt) && Sicherungshalt::was() === [], 'Admin bestätigt');
check($ruf(['morgen-0480']) === '' && $ruf(['morgen-0630']) !== '', 'erst, wenn die Ansage da ist');
check($ruf() === $ruf() && Speicher::zahl('SELECT COUNT(*) FROM anrufe') === 1, 'immer nur einer');
// Montagstermin: angerufen wird am Freitag; Feiertag und Urlaub davor: am letzten offenen Tag; zu lange zu: gar nicht
$paket = static fn(array $e): array => ['format' => 1, 'woche' => ['sprech' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], ['08:00-12:00'])], 'ereignisse' => $e, 'feiertage' => ['tage' => []]];
check(Erinnerungsanruf::ruftag($paket([]), '2027-01-18') === '2027-01-15' && Erinnerungsanruf::ansage(uhr('2027-01-18', '08:00'), '2027-01-15') === '1-0480' && Erinnerungsanruf::ansage(uhr('2027-01-15', '08:00'), '2027-01-14') === 'morgen-0480', 'Montag: am Freitag, „am Montag“');
$zu = static fn(string $von, string $bis): array => [['art' => 'urlaub', 'von' => $von, 'bis' => $bis, 'titel' => 'Urlaub']];
check(Erinnerungsanruf::ruftag($paket($zu('2027-01-15', '2027-01-15')), '2027-01-18') === '2027-01-14' && Erinnerungsanruf::ruftag($paket($zu('2027-01-11', '2027-01-17')), '2027-01-18') === '', 'Urlaub: ' . Erinnerungsanruf::ruftag($paket($zu('2027-01-15', '2027-01-15')), '2027-01-18'));
// Eben erst vergeben: kein Anruf
$praxis(); $t = $neu('2027-01-13', '08:00'); $auf('2027-01-12', '10:30'); check($ruf() === '' && $zeile($t) === 'keine Erinnerung: ' . Erinnerung::KURZFRISTIG, 'zu kurzfristig: ' . $zeile($t));

// ---- Wer nie angerufen wird ----
foreach (['möchte keine Erinnerungen' => "UPDATE patienten SET einw_erinnerung = 'nein'", 'hat ein Handy' => "UPDATE patienten SET handy = '+491701234567'", 'ohne Geburtsdatum' => "UPDATE patienten SET geburt = '' WHERE nummer = '4711'",
    'ohne Nummer' => 'DELETE FROM telefone'] as $was => $sql) { $praxis(); $db($sql); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '11:00'); check($ruf() === '' && !str_contains($zeile($t), 'angerufen'), "$was: " . $zeile($t)); }
$praxis(); Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'telefon' => '030 23125200'], 'fest'); Verzeichnis::zuruecksetzen(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '11:00');
check($ruf() === '', 'Nummer eines Heims: nie');

// ---- Fragen und Antworten: nichts ohne Geburtsdatum, 1 = bestätigt ----
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00');
$r = $ruf();
check($frage('geburt', $r, ['geburt' => '01041970']) === ['stand' => 'weg'], 'erst „wen“');
check($frage('wen', $r, ['zeit' => time() - 60]) === ['stand' => 'weg'] && $frage('wen', str_repeat('0', 32)) === ['stand' => 'weg'], 'zu spät oder unbekannt');
check($frage('wen', $r) === ['stand' => 'anrufen', 'nummer' => '03023125200', 'intern' => false] && $frage('wen', $r) === ['stand' => 'weg'], 'Nummer genau einmal');
check($zeile($t) === 'wird gerade angerufen', $zeile($t));
check($frage('wahl', $r, ['wahl' => 3]) === ['stand' => 'weg'] && Termine::eins($k, $t)['stand'] !== 'abgesagt', 'ohne Geburtsdatum keine Wahl');
check($frage('geburt', $r, ['geburt' => '02041970']) === ['stand' => 'falsch'], 'falsches Geburtsdatum');
check($frage('geburt', $r, ['geburt' => '01041970']) === ['stand' => 'ok', 'ansage' => 'morgen-0480', 'art' => ''], 'Tag und Uhrzeit, ohne Terminart');
check($frage('wahl', $r, ['wahl' => 5]) === ['stand' => 'weg'] && $frage('wahl', $r, ['wahl' => 1]) === ['stand' => 'ok'] && $frage('wahl', $r, ['wahl' => 3]) === ['stand' => 'weg'], 'eine Wahl, danach keine');
$frage('ende', $r, ['ausgang' => 'still']);
check($zeile($t) === 'hat am Telefon bestätigt' && $ruf() === '' && Klaeren::offen() === [], 'bestätigt, kein zweiter Anruf: ' . $zeile($t));
$auf('2027-01-14', '16:00'); check($ruf() === '', 'auch später nicht');
check(!str_contains($s = (string)json_encode(Speicher::zeilen('SELECT * FROM anrufe')), '23125200') && !str_contains($s, '0480') && in_array(Erinnerungsanruf::FERTIG['bestaetigt'], array_column(Speicher::zeilen('SELECT was FROM verlauf WHERE termin = ?', [$t]), 'was'), true), 'Protokoll ohne Inhalt');
// Terminart nur, wenn die Praxis sie nennen darf
$praxis(); verbinden($dir, [], [], ['texte' => TEXTE + ['nennen' => ['termin']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]); ErinnerungAnsicht::$modul = $k = modul($dir);
if ($k->darfNennen('termin')) { $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); ErinnerungsanrufDienst::bereitstellen($k); check($anruf(0)[0]['art'] === $GLOBALS['B'] && str_contains((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), 'Blutabnahme'), 'mit Terminart'); }
else check(false, 'nennen: Format der Basis geändert');

// ---- 2 = anderer Termin, 3 = absagen, 9 = keine Anrufe mehr, nichts gewählt ----
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $anruf(2);
check(array_column(Klaeren::offen(), 'grund') === ['anruf_verlegen'] && $zeile($t) === 'möchte einen anderen Termin', $zeile($t));
Speicher::$data = "$dir/daten"; $h = TagAnsicht::seite($k, '2027-01-14');
check(str_contains($h, 'möchte einen anderen Termin') && str_contains($h, '03023125200') && !str_contains($h, 'Von der Homepage.') && str_contains($h, '/verlegen?id=' . $t), 'Bitte klären mit Nummer und „Verlegen“');
check(in_array('Nach dem automatischen Anruf klären', array_column(Hinweise::liste($k, ['kalender' => true], '/kalender'), 'titel'), true), 'Hinweis auf der Startseite');
Termine::verlegen($k, $t, ['tag' => '2027-01-19', 'uhr' => '08:00'], 'Carla')['id']; check(Klaeren::offen() === [], 'nach dem Verlegen erledigt');
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); check($anruf(3)[1] === ['stand' => 'ok'] && Termine::eins($k, $t)['stand'] === 'abgesagt' && Termine::aufWunsch($t) && $ruf() === '', 'abgesagt, die Zeit ist frei');
$praxis(); $t = $neu('2027-01-15', '08:00'); $t2 = $neu('2027-01-15', '09:00'); $auf('2027-01-14', '10:00'); $anruf(3); $auf('2027-01-14', '14:00'); check($ruf() === '', 'wegen des zweiten Termins klingelt es an diesem Tag nicht noch einmal');
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $anruf(9); check(Erinnerungsanruf::zugestimmt($k, MAX) === false && Termine::eins($k, $t)['stand'] !== 'abgesagt' && $zeile($t) === 'angerufen, möchte keine Anrufe mehr', $zeile($t));
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $anruf(0); check(array_column(Klaeren::offen(), 'grund') === ['anruf_offen'] && $ruf() === '', 'gehört, nichts gewählt');

// ---- Niemand da: zweiter Versuch mit Abstand, danach das Team ----
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00');
$r = $ruf(); $frage('wen', $r); $frage('ende', $r, ['ausgang' => 'nicht_da']);
check($ruf() === '' && Erinnerungsanruf::nachsehen($k) === 0 && str_contains($zeile($t), 'nicht erreicht, wird noch einmal angerufen'), $zeile($t));
$auf('2027-01-14', '13:00'); check($ruf() === '', 'Abstand'); $auf('2027-01-14', '13:31'); $r = $ruf(); check($r !== '', 'zweiter Versuch');
$frage('wen', $r); foreach (['falsch', 'falsch', 'schluss', 'schluss'] as $soll) check($frage('geburt', $r, ['geburt' => '09091999'])['stand'] === $soll, "Geburtsdatum: $soll");
$frage('ende', $r, ['ausgang' => 'falsch']);
$auf('2027-01-14', '16:59'); check($ruf() === '' && Erinnerungsanruf::nachsehen($k) === 1 && Erinnerungsanruf::nachsehen($k) === 0 && array_column(Klaeren::offen(), 'grund') === ['anruf_nicht'] && $zeile($t) === '2-mal angerufen, Geburtsdatum passte nicht', $zeile($t));
// Leitung belegt: zählt nicht, kurze Pause
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00');
$r = $ruf(); $frage('wen', $r); $frage('ende', $r, ['ausgang' => 'belegt']); $auf('2027-01-14', '10:05'); check($ruf() === '', 'Pause'); $auf('2027-01-14', '10:11'); check($ruf() !== '', 'belegt zählt nicht als Versuch');
$auf('2027-01-14', '10:15'); check(Speicher::zeile('SELECT ausgang FROM anrufe ORDER BY id DESC')['ausgang'] === '' && $ruf() === '' && Speicher::zeile('SELECT ausgang FROM anrufe ORDER BY id DESC')['ausgang'] === 'belegt', 'nie abgeholt');
// Danach sind zuerst die anderen dran: Eine Nummer, die nie zu wählen ist, hält nicht alle auf
$praxis(); Verzeichnis::speichern(0, ['nummer' => '13', 'vorname' => 'Rosa', 'nachname' => 'Probe', 'geburt' => '1950-02-02', 'tel' => ['030 23125201'], 'tel_art' => ['Privat']], 'patient'); $db("UPDATE patienten SET einw_erinnerung = 'ja'");
$rosa = ['nummer' => '13', 'vorname' => 'Rosa', 'nachname' => 'Probe', 'geburtsdatum' => '1950-02-02']; Erinnerungsanruf::merken($k, $rosa, true, 'Carla Muster');
$t = $neu('2027-01-15', '08:00'); $t2 = $neu('2027-01-15', '09:00', $rosa); $wen = [];
foreach (['10:00', '10:11', '10:22'] as $um) { $auf('2027-01-14', $um); $r = $ruf(); $wen[] = Speicher::zahl('SELECT termin FROM anrufe WHERE ruf = ?', [$r]); $frage('wen', $r); $frage('ende', $r, ['ausgang' => 'belegt']); }
check($wen === [$t, $t2, $t], 'der Reihe nach: ' . json_encode($wen));
// Neustart mitten im Gespräch: zählt
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $r = $ruf(); $frage('wen', $r); $auf('2027-01-14', '10:20'); check($ruf() === '' && str_contains($zeile($t), 'Anruf ging nicht'), $zeile($t));
// Telefon den ganzen Tag gestört: am Abend erfährt es das Team
$praxis(); $t = $neu('2027-01-15', '08:00'); $ansagen('stimme'); $auf('2027-01-14', '12:00'); ErinnerungsanrufDienst::lauf($k, 0); check(Speicher::zahl('SELECT COUNT(*) FROM anrufe') === 0 && Klaeren::offen() === [], 'noch Zeit');
$auf('2027-01-14', '17:01'); ErinnerungsanrufDienst::lauf($k, 0); check(array_column(Klaeren::offen(), 'grund') === ['anruf_aus'], 'am Abend: selbst erinnern');

// ---- Kurz vor dem Wählen noch einmal geprüft: abgesagt, Zustimmung zurück, ausgeschaltet ----
foreach (['abgesagt' => fn(int $t) => Termine::absagen($k, $t, 'Carla'), 'Zustimmung zurück' => fn(int $t) => Erinnerungsanruf::merken($k, MAX, false, 'Carla'), 'ausgeschaltet' => fn(int $t) => $tun(['aktion' => 'anrufe-speichern', 'von' => '10', 'bis' => '17', 'versuche' => '2', 'je_tag' => '20'])] as $was => $tu) {
    $praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $r = $ruf(); $tu($t);
    check($frage('wen', $r) === ['stand' => 'weg'] && Speicher::zeile('SELECT ausgang FROM anrufe')['ausgang'] === 'weg' && $ruf() === '', "$was: kein Anruf");
}
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $r = $ruf(); $frage('wen', $r); Termine::absagen($k, $t, 'Carla'); check($frage('geburt', $r, ['geburt' => '01041970']) === ['stand' => 'weg'], 'während des Anrufs abgesagt: keine Ansage mehr');
// Höchstzahl am Tag
$praxis(); $db("UPDATE patienten SET handy = '' WHERE nummer = '12'"); $db("INSERT INTO telefone SELECT * FROM telefone WHERE 0"); $an(['je_tag' => '1']); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $anruf(1);
Speicher::tun('UPDATE anrufe SET termin = ?', [$t]); $auf('2027-01-14', '15:00'); Speicher::tun("UPDATE anrufe SET ausgang = 'nicht_da'"); check($ruf() === '', 'Höchstzahl am Tag erreicht');

// ---- Probeanruf ----
$praxis(false); $db("UPDATE patienten SET einw_erinnerung = 'ja'"); $erinnern(); $ansagen('ansagen', ['morgen-0630']);
scheitert(fn() => $tun(['aktion' => 'anrufe-probe', 'nummer' => '03023125200']), InvalidArgumentException::class, 'nur eigene Telefone');
check(str_contains($tun(['aktion' => 'anrufe-probe', 'nummer' => '201'])[0], 'sobald die Ansagen fertig sind') && is_file(Erinnerungsanruf::marke('jetzt')) && is_file(Erinnerungsanruf::marke()) && !Erinnerungsanruf::an(), 'Probe auch, solange die Anrufe aus sind');
check(json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), true) === ['format' => 1, 'an' => true, 'ansagen' => ['morgen-0630'], 'arten' => []], 'nur die Uhrzeit der Probe');
$ansagen(); file_put_contents(ErinnerungsanrufDienst::ordner('bereit.json'), ' ', FILE_APPEND); ErinnerungsanrufDienst::bereitstellen($k); $d = (string)file_get_contents($f = ErinnerungsanrufDienst::ordner('telefon.json'));
file_put_contents($f, str_replace('"bereit":"', '"bereit":"0', $d)); ErinnerungsanrufDienst::lauf($k, 0); check(Speicher::zahl('SELECT COUNT(*) FROM anrufe') === 0, 'das Telefon kennt die Uhrzeiten noch nicht: noch kein Anruf');
file_put_contents($f, $d); ErinnerungsanrufDienst::lauf($k, 0);
$d = json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('ruf.json')), true);
check(array_keys($d) === ['format', 'ruf', 'bis'] && !is_file(Erinnerungsanruf::marke('jetzt')), 'angestoßen; offen steht nur, dass ein Anruf fällig ist');
check($frage('wen', $d['ruf']) === ['stand' => 'anrufen', 'nummer' => '201', 'intern' => true] && $frage('geburt', $d['ruf'], ['geburt' => Erinnerungsanruf::PROBE['geburt']]) === ['stand' => 'ok', 'ansage' => 'morgen-0630', 'art' => ''] && $frage('wahl', $d['ruf'], ['wahl' => 3]) === ['stand' => 'ok'], 'Probe mit erfundenem Termin');
check(Erinnerungsanruf::probe() === '' && Erinnerungsanruf::letzteProbe()['ausgang'] === 'abgesagt' && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'abgesagt'") === 0 && str_contains(ErinnerungsanrufAnsicht::fold($k), 'Letzte Probe heute 09:00 Uhr: Termin abgesagt.'), 'Ergebnis der Probe');
ErinnerungsanrufDienst::lauf($k, 0); check(!is_file(Erinnerungsanruf::marke()) && json_decode((string)file_get_contents(ErinnerungsanrufDienst::ordner('bereit.json')), true)['an'] === false, 'danach wieder aus');

// ---- Löschen, Fremdes im Ordner ----
$praxis(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); $anruf(1);
file_put_contents(ErinnerungsanrufDienst::ordner('auftraege/' . str_repeat('a', 32) . '.json'), '{"format":1}'); symlink("$dir/daten/kalender.sqlite", ErinnerungsanrufDienst::ordner('auftraege/' . str_repeat('b', 32) . '.json')); ErinnerungsanrufDienst::runde($k);
check(glob(ErinnerungsanrufDienst::ordner('auftraege/*')) === [] && glob(ErinnerungsanrufDienst::ordner('antworten/*')) === [], 'Unlesbares ist weg, ohne Antwort');
$auf('2027-02-10', '10:00'); Pflege::lauf($k); check(Speicher::zahl('SELECT COUNT(*) FROM anrufe') === 0 && Erinnerungsanruf::zugestimmt($k, MAX) === true, 'mit dem Termin gelöscht, die Zustimmung bleibt');
$auf('2030-02-10', '10:00'); check(Erinnerungsanruf::zugestimmt($k, MAX) === null, 'nach drei Jahren wieder fragen'); Pflege::lauf($k); check(Speicher::zahl('SELECT COUNT(*) FROM anruf_ja') === 0, 'und gelöscht');
echo "Kalender: automatischer Anruf vor dem Termin in Ordnung.\n";
