<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Urlaub (Antrag, Genehmigung, Urlaubskonto mit Übertrag und Verfall, Feiertage aus der Basis), Abwesenheiten und Stundenkonto. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Ansicht, Konto, Personal, Speicher, Urlaub, UrlaubAnsicht, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-urlaub-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$annaWer = ['login' => 'anna', 'name' => 'Anna Muster'];
$jetzt = static function (string $wann): void { Zeiten::$jetzt = (int)strtotime($wann); };
$jetzt('2027-02-01 09:00');   // Montag

check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === 27, 'Schema 27');
$a = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01'], ['anna', 'ben'], $erika);
$b = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'geburt' => '1995-01-01', 'eintritt' => '2027-04-15', 'berufsjahre_ab' => '2018-01-01'], ['anna', 'ben'], $erika);
Personal::vertragSpeichern($a, 0, ['ab' => '2020-03-01', 'stunden' => '30', 'tage' => '5', 'wt' => ['1', '2', '4', '5'], 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
Personal::vertragSpeichern($b, 0, ['ab' => '2027-04-15', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
$anna = Personal::mitarbeiter($a, '2027-02-01');
$ben = Personal::mitarbeiter($b, '2027-02-01');
$v = Personal::vertrag($a, '2027-02-01');
check($v['wochentage'] === '1,2,4,5' && (int)$v['tage'] === 4 && Urlaub::wochentage($v) === [1, 2, 4, 5], 'Arbeitstage als Wochentage, Zahl richtet sich danach');
check(Urlaub::wochentage(['wochentage' => '', 'tage' => 3]) === [1, 2, 3] && Urlaub::wochentage(['wochentage' => '9,x', 'tage' => 6]) === [1, 2, 3, 4, 5, 6], 'ohne Auswahl die ersten Tage ab Montag');

// Feiertage und Schließtage aus dem Paket der Basis; vergangene bleiben
Urlaub::abgleich(['format' => 1, 'ereignisse' => [
    ['id' => 'f1', 'art' => 'feiertag', 'titel' => 'Karfreitag', 'von' => '2027-03-26', 'bis' => '2027-03-26'],
    ['id' => 'z1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-08-02', 'bis' => '2027-08-06', 'stunden' => []],
    ['id' => 'z2', 'art' => 'urlaub', 'titel' => 'Nachmittag zu', 'von' => '2027-05-03', 'bis' => '2027-05-03', 'stunden' => ['14:00–18:00']],
    ['id' => 's1', 'art' => 'sonder', 'titel' => 'Samstag offen', 'von' => '2027-05-08', 'bis' => '2027-05-08'],
    ['id' => 'x', 'art' => 'feiertag', 'von' => 'kaputt', 'bis' => '2027-01-01'], 'unsinn']]);
$pt = Urlaub::praxistage();
check($pt['feiertag'] === ['2027-03-26' => 'Karfreitag'] && array_keys($pt['zu']) === ['2027-08-02', '2027-08-03', '2027-08-04', '2027-08-05', '2027-08-06'], 'Feiertag und ganztägige Schließung übernommen, stundenweise und Sonderöffnung nicht');
$jetzt('2027-03-29 09:00');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [['id' => 'f2', 'art' => 'feiertag', 'titel' => 'Tag der Arbeit', 'von' => '2027-05-01', 'bis' => '2027-05-01']]]);
$pt = Urlaub::praxistage();
check(isset($pt['feiertag']['2027-03-26']) && isset($pt['feiertag']['2027-05-01']) && $pt['zu'] === [], 'vergangener Feiertag bleibt, künftige werden ersetzt');
Urlaub::abgleich(null);
Urlaub::abgleich(['format' => 2, 'ereignisse' => []]);
check(count(Urlaub::praxistage()['feiertag']) === 2, 'kein oder fremdes Paket ändert nichts');
// Wir vertreten andere Praxen: Tage mit Namen, gehen mit dem nächsten Paket wieder weg; zählen nicht als Schließung
Urlaub::abgleich(['format' => 1, 'ereignisse' => [], 'vertreten' => [['von' => '2027-04-05', 'bis' => '2027-04-06', 'praxis' => 'Praxis Dr. med. Max Beispiel'],
    ['von' => '2027-04-06', 'bis' => '2027-04-06', 'praxis' => 'Praxis am Markt'], ['von' => 'kaputt', 'bis' => '2027-04-07']]]);
$pt = Urlaub::praxistage();
check($pt['vertreten'] === ['2027-04-05' => 'Praxis Dr. med. Max Beispiel', '2027-04-06' => 'Praxis Dr. med. Max Beispiel, Praxis am Markt'] && $pt['zu'] === [] && Urlaub::soll($anna, '2027-04-05') === 450, 'Wir vertreten übernommen');
// Sonderöffnung und stundenweise Schließung: nur für die Anzeige im Dienstplan, Urlaubstage und Stundenkonto rechnen wie bisher
$sollVor = Urlaub::soll($anna, '2027-05-03');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [
    ['id' => 'z2', 'art' => 'fortbildung', 'titel' => 'Nachmittag zu', 'von' => '2027-05-03', 'bis' => '2027-05-03', 'stunden' => ['14:00-17:30']],
    ['id' => 's1', 'art' => 'sonder', 'titel' => 'Samstag offen', 'von' => '2027-05-08', 'bis' => '2027-05-08', 'zeiten' => ['09:00-12:00', '13:00-15:30'], 'stunden' => []],
    ['id' => 'f3', 'art' => 'feiertag', 'titel' => 'Tag X', 'von' => '2027-05-13', 'bis' => '2027-05-14'],
    ['id' => 's2', 'art' => 'sonder', 'titel' => 'offen', 'von' => '2027-05-13', 'bis' => '2027-05-13', 'zeiten' => 'kaputt'],
    ['id' => 'z3', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-05-20', 'bis' => '2027-05-20', 'stunden' => []]]]);
$pt = Urlaub::praxistage();
check($pt['teil'] === ['2027-05-03' => '14–17:30'] && $pt['sonder']['2027-05-08'] === '9–12, 13–15:30' && array_keys($pt['zu']) === ['2027-05-20'], 'übernommen: ' . json_encode($pt, JSON_UNESCAPED_UNICODE));
$bes = PraxisherzPersonal\Dienst::besonders(...);
check($bes('2027-05-03') === ['teil', 'Praxis zu 14–17:30 Uhr'] && $bes('2027-05-08') === ['sonder', 'Sonderöffnung 9–12, 13–15:30 Uhr'] && $bes('2027-05-20') === ['zu', 'Praxis geschlossen'] && $bes('2027-05-04') === ['', ''], 'Texte im Dienstplan');
check($bes('2027-05-13') === ['sonder', 'Sonderöffnung'] && PraxisherzPersonal\Dienst::geschlossen('2027-05-13') === '' && $bes('2027-05-14') === ['zu', 'Tag X'], 'Sonderöffnung am Feiertag: offen');
check(Urlaub::soll($anna, '2027-05-03') === $sollVor && Urlaub::tage($anna, '2027-05-03', '2027-05-07') === 5.0 - (float)(5 - count(array_filter(range(3, 7), fn($i) => Urlaub::arbeitstag($anna, "2027-05-0$i")))), 'Urlaub und Soll unverändert');
Urlaub::abgleich(['format' => 1, 'ereignisse' => []]);
check(Urlaub::praxistage()['vertreten'] === [], 'Vertretung entfernt');
$jetzt('2027-02-01 09:00');

// Soll und Arbeitstage: Anna arbeitet Mo, Di, Do, Fr je 7,5 Std.
check(Urlaub::soll($anna, '2027-03-22') === 450 && Urlaub::soll($anna, '2027-03-24') === 0 && Urlaub::soll($anna, '2027-03-26') === 0 && Urlaub::soll($anna, '2027-03-27') === 0, 'Soll: Arbeitstag, freier Mittwoch, Feiertag, Samstag');
check(Urlaub::soll($ben, '2027-04-14') === 0 && Urlaub::soll($ben, '2027-04-15') === 480, 'kein Soll vor dem Eintritt');
check(Urlaub::tage($anna, '2027-03-22', '2027-03-28') === 3.0 && Urlaub::tage($anna, '2027-03-22', '2027-03-22', 'vm') === 0.5 && Urlaub::tage($anna, '2027-03-24', '2027-03-24') === 0.0, 'Urlaubstage zählen nur Arbeitstage ohne Feiertag');
check(Urlaub::spanne('2027-07-05', '2027-07-16') === '05.–16.07.2027' && Urlaub::spanne('2027-11-02', '2027-11-02') === '02.11.2027' && Urlaub::spanne('2027-12-27', '2028-01-03') === '27.12.2027–03.01.2028'
    && Urlaub::spanne('2027-06-28', '2027-07-02') === '28.06.–02.07.2027', 'Zeitraum als Text');

// Anspruch: volle Monate, Bruchteile ab einem halben Tag aufgerundet
check(Urlaub::anspruch($anna, 2027) === 24.0 && Urlaub::anspruch($ben, 2027) === 20.0 && Urlaub::anspruch($ben, 2026) === 0.0, 'Anspruch: ganzes Jahr, Eintritt im April (8 volle Monate), vor dem Eintritt');
Personal::vertragSpeichern($a, 0, ['ab' => '2027-07-01', 'stunden' => '20', 'tage' => '3', 'wt' => ['1', '2', '4'], 'urlaub' => '15', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
Urlaub::vergessen();
check(Urlaub::anspruch($anna, 2027) === 20.0, 'Vertragswechsel im Jahr: 19,5 Tage werden nach dem Gesetz zu 20');
Speicher::einstellen('urlaub_rundung', 'keine');   // die folgenden Fälle rechnen mit 19,5 Tagen weiter
Urlaub::vergessen();
check(Urlaub::anspruch($anna, 2027) === 19.5 && Urlaub::soll($anna, '2027-07-02') === 0 && Urlaub::soll($anna, '2027-07-01') === 400, 'Vertragswechsel im Jahr: anteilig, neue Arbeitstage ab dem Stichtag');

// Antrag: Prüfungen
check(Urlaub::startjahr() === 2027, 'Urlaubskonten ab dem laufenden Jahr (Beginn bis Ende März)');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'krank', 'von' => '2027-02-08'], $annaWer, false), 'Praxisleitung'), 'krank trägt nur die Praxisleitung ein');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-01-11'], $annaWer, false), 'Vergangene'), 'nichts Vergangenes beantragen');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-12', 'bis' => '2027-02-08'], $annaWer, false), 'vor dem ersten'), 'Ende vor Beginn');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-10'], $annaWer, false), 'kein Arbeitstag'), 'Urlaub nur an Arbeitstagen');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-02-12', 'halb' => 'vm'], $annaWer, false), 'halber Tag'), 'halber Tag nur einzeln');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'x', 'von' => '2027-02-08'], $annaWer, false), 'Art'), 'unbekannte Art');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-04-30'], $annaWer, false), 'reichen'), 'mehr Tage als frei');
$id1 = Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-02-12', 'notiz' => 'Skifahren'], $annaWer, false);
check(Urlaub::eintrag($id1)['status'] === 'beantragt' && count(Urlaub::offene()) === 1, 'Antrag wartet');
check(fehler(fn() => Urlaub::beantragen($anna, ['art' => 'fortbildung', 'von' => '2027-02-12'], $annaWer, false), 'schon etwas eingetragen'), 'keine Überschneidung');
$k = Urlaub::konto($anna, 2027);
check($k['anspruch'] === 19.5 && $k['beantragt'] === 4.0 && $k['frei'] === 15.5 && $k['genommen'] === 0.0 && $k['uebertrag'] === 0.0, 'Konto: Beantragtes ist abgezogen');
check(fehler(fn() => Urlaub::zurueckziehen($id1, $b, ['login' => 'ben', 'name' => 'Ben Beispiel']), 'eigenen'), 'fremden Antrag nicht zurückziehen');
check(Urlaub::ungesehen($a) === [], 'noch nichts entschieden');
Urlaub::entscheiden($id1, true, 'Gute Erholung', $erika);
check(Urlaub::eintrag($id1)['status'] === 'genehmigt' && Urlaub::offene() === [] && fehler(fn() => Urlaub::entscheiden($id1, false, '', $erika), 'schon entschieden'), 'genehmigt, nur einmal');
check(count(Urlaub::ungesehen($a)) === 1 && count(Urlaub::ungesehen($a, true)) === 1 && Urlaub::ungesehen($a) === [], 'Entscheidung einmal als Hinweis');
check(fehler(fn() => Urlaub::zurueckziehen($id1, $a, $annaWer), 'offenen'), 'Genehmigtes nicht selbst zurückziehen');
$id2 = Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-03-01', 'halb' => 'nm'], $annaWer, false);
Urlaub::zurueckziehen($id2, $a, $annaWer);
check(Urlaub::eintrag($id2)['status'] === 'zurueck' && Urlaub::konto($anna, 2027)['beantragt'] === 0.0, 'zurückgezogen zählt nicht');
$id3 = Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-03-04'], $annaWer, false);
Urlaub::entscheiden($id3, false, 'Da ist Quartalsende', $erika);
check(Urlaub::eintrag($id3)['status'] === 'abgelehnt' && Urlaub::konto($anna, 2027)['frei'] === 15.5 && Urlaub::belegung('2027-03-01', '2027-03-31') === [], 'abgelehnt belegt nichts');

// Praxisleitung trägt ein: sofort genehmigt, krank ohne Grund und ohne Verlauf
$kr = Urlaub::beantragen($anna, ['art' => 'krank', 'von' => '2027-01-18', 'bis' => '2027-01-19', 'notiz' => 'Grippe'], $erika, true);
check(Urlaub::eintrag($kr)['status'] === 'genehmigt' && Urlaub::eintrag($kr)['notiz'] === '', 'krank: sofort gültig, Grund wird nicht gespeichert');
check(!str_contains(json_encode(Personal::verlauf($a), JSON_UNESCAPED_UNICODE), 'Krank'), 'krank steht nicht im Verlauf der Akte');
check(str_contains(json_encode(Personal::verlauf($a), JSON_UNESCAPED_UNICODE), 'Urlaub 08.–12.02.2027 genehmigt'), 'Urlaub steht im Verlauf');
$bel = Urlaub::belegung('2027-02-01', '2027-02-28');
check(array_keys($bel[$a]) === ['2027-02-08', '2027-02-09', '2027-02-10', '2027-02-11', '2027-02-12'], 'Belegung je Tag');
$team = [$anna, $ben];
check(Urlaub::besetzung($team, '2027-02-08', $bel) === ['da' => 0, 'soll' => 1, 'weg' => [$a], 'je' => []] && Urlaub::besetzung($team, '2027-02-15', $bel)['da'] === 1, 'Besetzung zählt nur, wer an dem Tag arbeitet');

// Heute nach dem Urlaub: genommen statt geplant
$jetzt('2027-02-10 09:00');
$k = Urlaub::konto($anna, 2027);
check($k['genommen'] === 2.0 && $k['geplant'] === 2.0 && $k['frei'] === 15.5, 'genommen bis heute, Rest geplant');

// Übertrag: fest eingetragen, Verfall am 31.03.
Urlaub::jahrSpeichern($a, 2027, ['uebertrag' => '6', 'zusatz' => '1,5', 'notiz' => 'Sonderurlaub Umzug'], $erika);
$k = Urlaub::konto($anna, 2027);
check($k['uebertrag'] === 6.0 && $k['uebertrag_fest'] && $k['zusatz'] === 1.5 && $k['verfaellt'] === 2.0 && $k['verfallen'] === 0.0 && $k['frei'] === 23.0 && $k['verfall'] === '2027-03-31', 'Rest aus dem Vorjahr: 4 genommen, 2 drohen zu verfallen');
$jetzt('2027-04-01 09:00');
$k = Urlaub::konto($anna, 2027);
check($k['verfallen'] === 0.0 && $k['bleibt'] === 2.0 && !$k['hinweis'] && $k['verfaellt'] === 0.0 && $k['frei'] === 23.0, 'ohne bestätigten Hinweis verfällt der Rest nicht: ' . json_encode($k));
Speicher::einstellen('urlaub_verfall_hinweis', '0');
check(Urlaub::konto($anna, 2027)['verfallen'] === 2.0, 'Einstellung aus: verfällt in jedem Fall');
Speicher::einstellen('urlaub_verfall_hinweis', '1');
Speicher::pdo()->prepare('INSERT INTO urlaub_kenntnis (mitarbeiter, jahr, tage, verfall, text, art, zeit, login, name) VALUES (?, 2027, 2, ?, ?, ?, ?, ?, ?)')->execute([$a, '2027-03-31', 'Hinweis', 'selbst', strtotime('2027-03-01 08:00'), 'anna', 'Anna Muster']);
$k = Urlaub::konto($anna, 2027);
check($k['verfallen'] === 2.0 && $k['bleibt'] === 0.0 && $k['hinweis'] && $k['verfaellt'] === 0.0 && $k['frei'] === 21.0 && $k['gesamt'] === 25.0, 'mit bestätigtem Hinweis nach dem Stichtag verfallen');
Speicher::einstellen('urlaub_verfall', '');
check(Urlaub::konto($anna, 2027)['frei'] === 23.0 && Urlaub::verfall(2027) === '', 'ohne Verfall bleibt der Rest');
Speicher::einstellen('urlaub_verfall', '03-31');
// Automatischer Übertrag ins Folgejahr
$k28 = Urlaub::konto($anna, 2028);
check($k28['uebertrag'] === 21.0 && !$k28['uebertrag_fest'] && $k28['anspruch'] === 15.0, 'Rest geht automatisch ins nächste Jahr');
check(Urlaub::konto($ben, 2027)['uebertrag'] === 0.0 && Urlaub::konto($ben, 2028)['uebertrag'] === 20.0, 'kein Übertrag ins Eintrittsjahr');
Urlaub::jahrSpeichern($a, 2028, ['uebertrag' => '', 'zusatz' => '-1'], $erika);
check(Urlaub::konto($anna, 2028)['uebertrag'] === 21.0 && Urlaub::konto($anna, 2028)['zusatz'] === -1.0, 'leerer Übertrag bleibt automatisch, Abzug möglich');
check(fehler(fn() => Urlaub::jahrSpeichern($a, 2028, ['uebertrag' => 'viel'], $erika), 'Rest') && fehler(fn() => Urlaub::jahrSpeichern(999, 2028, [], $erika), 'Akte'), 'Übertrag geprüft');
Urlaub::jahrSpeichern($a, 2028, ['uebertrag' => '−3', 'zusatz' => '-1'], $erika);
$kk = Urlaub::konto($anna, 2028);
check($kk['uebertrag'] === -3.0 && $kk['gesamt'] === 15.0 - 3.0 - 1.0 && $kk['verfaellt'] === 0.0, 'Minus aus dem Vorjahr von Hand: ' . json_encode($kk));
Urlaub::jahrSpeichern($a, 2028, ['uebertrag' => '', 'zusatz' => '-1'], $erika);
// Urlaub über den Jahreswechsel zählt je Jahr
$jw = Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-12-27', 'bis' => '2028-01-04'], $erika, true);
check(Urlaub::konto($anna, 2027)['geplant'] === 3.0 && Urlaub::konto($anna, 2028)['geplant'] === 2.0, 'Jahreswechsel: Tage je Jahr');
Urlaub::loeschen($jw, $erika);
check(Urlaub::eintrag($jw) === null && fehler(fn() => Urlaub::loeschen($jw, $erika), 'nicht mehr'), 'gestrichen');

// Einstellungen
Urlaub::einstellungenSpeichern(['urlaub_verfall' => '30.6.', 'urlaub_mail' => '1']);
$wahl = [Urlaub::einstellung('urlaub_mail'), Urlaub::einstellung('urlaub_verfall_hinweis'), Urlaub::einstellung('urlaub_rundung')];
Urlaub::mindestSpeichern(['urlaub_mindest' => '3']);
Konto::abSpeichern(['konto_ab' => '2027-03-01']);
check([Urlaub::einstellung('urlaub_mail'), Urlaub::einstellung('urlaub_verfall_hinweis'), Urlaub::einstellung('urlaub_rundung')] === $wahl, 'Mindestbesetzung und Stundenkonto ändern nur sich selbst');
check(Urlaub::einstellung('urlaub_verfall') === '06-30' && Urlaub::einstellung('urlaub_mindest') === '3' && Konto::ab() === '2027-03-01', 'Einstellungen gespeichert');
check(fehler(fn() => Urlaub::einstellungenSpeichern(['urlaub_verfall' => '31.02.']), 'Tag und Monat') && fehler(fn() => Urlaub::einstellungenSpeichern(['urlaub_verfall' => 'März']), 'Tag und Monat'), 'Verfallstag geprüft');
Urlaub::einstellungenSpeichern(['urlaub_verfall' => '', 'urlaub_mindest' => '9', 'konto_ab' => '']);
check(Urlaub::einstellung('urlaub_mindest') === '3' && Konto::ab() === '2027-03-01', 'Urlaub speichern lässt Mindestbesetzung und Stundenkonto stehen');
check(fehler(fn() => Konto::abSpeichern([]), 'leer lassen') && Konto::ab() === '2027-03-01', 'Stundenkonto: ohne Feld bleibt der Tag');
Urlaub::mindestSpeichern(['urlaub_mindest' => '0']);
check(Urlaub::einstellung('urlaub_verfall') === '' && Urlaub::einstellung('urlaub_mail') === '0', 'leer = verfällt nie, E-Mail aus');

// ---- Stundenkonto ----------------------------------------------------------------------------------------------------------
check(Konto::minuten('12:30') === 750 && Konto::minuten('-3,5') === -210 && Konto::minuten('−8') === -480 && Konto::minuten('+0:45') === 45 && Konto::text(135) === '+2:15' && Konto::text(0) === '0:00', 'Stunden lesen und zeigen');
check(fehler(fn() => Konto::minuten('viel'), '12:30') && fehler(fn() => Konto::minuten('0'), 'Stunden') && fehler(fn() => Konto::minuten(['1']), '12:30'), 'Stunden geprüft');
check(Konto::an() && Konto::fuer($anna), 'Stundenkonto läuft');
// März 2027 für Anna (Mo, Di, Do, Fr je 7:30): Arbeitstage ab 01.03. bis gestern (31.03.) = 18, davon Karfreitag (26.) frei → 17 Tage Soll
$stempel = static function (int $ma, string $tag, string $von, string $bis) use ($erika): void {
    Zeiten::nachtragen($ma, ['tag' => $tag, 'kommt' => $von, 'geht' => $bis, 'grund' => 'Test'], $erika, true);
};
$stempel($a, '2027-03-01', '08:00', '16:00');   // 8:00 anwesend, 30 Min. Pflichtpause → 7:30
$stempel($a, '2027-03-02', '08:00', '17:00');   // 9:00 − 0:30 → 8:30
Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-03-04', 'bis' => '2027-03-05'], $erika, true);           // 2 Tage: kein Soll
Urlaub::beantragen($anna, ['art' => 'krank', 'von' => '2027-03-08', 'bis' => '2027-03-09'], $erika, true);            // 2 Tage: kein Soll
check(Urlaub::krankTage($anna, '2027-03-01', '2027-03-31') === 2.0 && Urlaub::krankTage($anna, '2027-03-09', '2027-03-31') === 1.0 && Urlaub::krankTage($anna, '2027-04-01', '2027-04-30') === 0.0, 'Krankheitstage im Zeitraum gezählt');
Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-03-11', 'halb' => 'nm'], $erika, true);                  // halbes Soll
Urlaub::beantragen($anna, ['art' => 'ausgleich', 'von' => '2027-03-12'], $erika, true);                               // Soll bleibt
$offen = Urlaub::beantragen($anna, ['art' => 'urlaub', 'von' => '2027-03-15'], $annaWer, true);
Speicher::pdo()->exec("UPDATE abwesenheiten SET status = 'beantragt' WHERE id = $offen");                             // nur Beantragtes: Soll bleibt
$m = Konto::monat($anna, '2027-03');
// 17 Solltage − 2 Urlaub − 2 krank = 13 volle (5850) − halber Tag (225) = 5625; Ist 7:30 + 8:30 = 960
check($m['soll'] === 5625 && $m['ist'] === 960 && $m['saldo'] === -4665 && $m['tage'] === 17, 'Monat: Soll ohne Feiertag, Urlaub und krank, halber Tag halb, Ausgleich und Beantragtes zählen: ' . json_encode($m));
check(Konto::monat($anna, '2027-02')['soll'] === 0 && Konto::monat($anna, '2027-04')['soll'] === 0, 'vor dem Stichtag und heute noch nichts');
Konto::buchen($a, ['datum' => '2027-03-01', 'stunden' => '80', 'grund' => 'Startwert'], $erika);
Konto::buchen($a, ['datum' => '2027-03-31', 'stunden' => '-2:15', 'grund' => 'Auszahlung'], $erika);
check(fehler(fn() => Konto::buchen($a, ['stunden' => '5', 'grund' => ''], $erika), 'Grund') && fehler(fn() => Konto::buchen(999, ['stunden' => '5', 'grund' => 'x'], $erika), 'Akte'), 'Buchung braucht Grund und Akte');
$v = Konto::verlauf($anna);
check(count($v['monate']) === 2 && $v['monate'][0]['buchungen'] === 4665 && $v['monate'][0]['stand'] === 0 && $v['stand'] === 0 && Konto::stand($anna) === 0, 'Verlauf: Buchungen im Monat, laufender Stand: ' . json_encode($v['monate']));
$bid = (int)$v['buchungen'][0]['id'];
check(Konto::buchungLoeschen($bid, $erika) === $a && Konto::stand($anna) === 135, 'Buchung gelöscht');
$jetzt('2027-04-06 09:00');
$stempel($a, '2027-04-01', '08:00', '18:00');   // Do: 10:00 − 0:45 = 9:15, Soll 7:30
$stempel($a, '2027-04-03', '09:00', '11:00');   // Sa: 2:00 ohne Soll
check(Konto::monat($anna, '2027-04')['saldo'] === 555 + 120 - 3 * 450 && Konto::stand($anna) === 135 - 675, 'April: Samstag zählt voll, drei Solltage (Do, Fr, Mo), zwei davon ohne Stempel als Minus');
// Wer nicht an der Zeiterfassung teilnimmt, hat kein Konto; ohne Stichtag gibt es keins
Zeiten::teilnahme($b, false, $erika);
check(!Konto::fuer(Personal::mitarbeiter($b)), 'ohne Zeiterfassung kein Stundenkonto');
Speicher::einstellen('konto_ab', '');
check(!Konto::an() && Konto::verlauf($anna)['monate'] === [] && Konto::monat($anna, '2027-03')['soll'] === 0, 'ohne Stichtag kein Stundenkonto');

// Teilzeit: Urlaub der 5-Tage-Woche wird umgerechnet, Zusatzurlaub ab Alter und bei Schwerbehinderung
Speicher::einstellen('urlaub_rundung', 'auf');
$stand = static fn(array $mehr): array => $mehr + ['ab' => '2020-01-01', 'stunden' => '24', 'tage' => '3', 'wt' => ['1', '2', '4'], 'urlaub' => '29', 'modus' => 'frei', 'gehalt' => '2000', 'sonder' => 'keine'];
$c = Personal::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Probe', 'art' => 'mfa', 'geburt' => '1990-06-01', 'eintritt' => '2020-01-01'], [], $erika);
$cv = Personal::vertragSpeichern($c, 0, $stand(['urlaub_voll' => '1']), $erika);
$carla = Personal::mitarbeiter($c);
Urlaub::vergessen();
$zt = static fn(array $j): string => implode(' | ', array_map(fn($z) => $z['t'] . ' = ' . $z['w'], $j['zeilen']));
$j = Urlaub::jahresurlaub($carla, Urlaub::stand($c, '2027-06-30'), 2027);
check($j['tage'] === 17.4 && $j['voll'] && $j['alter'] === 0 && str_contains($zt($j), 'Bei 3 Arbeitstagen je Woche: 29 × 3 ÷ 5 = 17,4') && Urlaub::anspruch($carla, 2027) === 17.4, '29 Tage bei 3 Arbeitstagen: 17,4 – Bruchteil unter einem halben Tag bleibt: ' . json_encode($j));
Speicher::einstellen('urlaub_rundung', 'kauf');
check(Urlaub::anspruch($carla, 2027) === 17.0, 'mit „darunter abrunden“ 17 Tage');
Speicher::einstellen('urlaub_rundung', 'auf');
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_voll' => '1', 'urlaub' => '28', 'wt' => ['1', '2', '3', '4'], 'tage' => '4']), $erika);
Urlaub::vergessen();
check(Urlaub::anspruch($carla, 2027) === 22.4, '28 Tage bei 4 Arbeitstagen: 22,4');
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_voll' => '1', 'urlaub' => '26']), $erika);
Urlaub::vergessen();
check(Urlaub::anspruch($carla, 2027) === 16.0, '26 Tage bei 3 Arbeitstagen: 15,6 wird 16');
Personal::vertragSpeichern($c, $cv, $stand([]), $erika);
Urlaub::vergessen();
check(Urlaub::anspruch($carla, 2027) === 29.0 && Urlaub::jahresurlaub($carla, Urlaub::stand($c, '2027-06-30'), 2027)['zeilen'][1]['t'] === 'Jahresurlaub', 'ohne „umrechnen“ zählen die Tage wie eingetragen (bisherige Stände)');
// Alter: ab dem Kalenderjahr des 55. Geburtstags 2 Tage mehr (vor dem Umrechnen)
$d = Personal::speichern(0, ['vorname' => 'Dora', 'nachname' => 'Probe', 'art' => 'mfa', 'geburt' => '1972-11-30', 'eintritt' => '2020-01-01'], [], $erika);
$dv = Personal::vertragSpeichern($d, 0, $stand(['urlaub_voll' => '1']), $erika);
$dora = Personal::mitarbeiter($d);
Urlaub::vergessen();
check(Urlaub::anspruch($dora, 2026) === 17.4 && Urlaub::anspruch($dora, 2027) === 19.0, 'ab dem Jahr des 55. Geburtstags: (29 + 2) × 3 ÷ 5 = 18,6 wird 19');
check(str_contains($zt(Urlaub::jahresurlaub($dora, Urlaub::stand($d, '2027-06-30'), 2027)), 'Zuschlag wegen Alter (ab 55 Jahren) = + 2 | Zusammen bei 5 Arbeitstagen je Woche = 31 | Bei 3 Arbeitstagen je Woche: 31 × 3 ÷ 5 = 18,6 | Gerundet = 19'), 'Rechenweg nennt den Zusatzurlaub');
Speicher::einstellen('urlaub_alter_tage', '0');
check(Urlaub::anspruch($dora, 2027) === 17.4, 'Zusatztage 0 = kein Zusatzurlaub nach Alter');
Urlaub::einstellungenSpeichern(['urlaub_verfall' => '31.03.', 'urlaub_rundung' => 'auf', 'urlaub_alter' => '50', 'urlaub_alter_tage' => '1']);
check(Urlaub::anspruch($dora, 2026) === 18.0 && fehler(fn() => Urlaub::einstellungenSpeichern(['urlaub_rundung' => 'x']), 'Bruchteile'), 'Alter und Tage sind einstellbar: (29 + 1) × 3 ÷ 5 = 18');
Speicher::einstellen('urlaub_alter', '55');
Speicher::einstellen('urlaub_alter_tage', '2');
// Schwerbehinderung: 5 Tage der 5-Tage-Woche, umgerechnet auf die Arbeitstage – auch bei Ständen ohne „umrechnen“
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_voll' => '1', 'urlaub_sb' => '5']), $erika);
Urlaub::vergessen();
$j = Urlaub::jahresurlaub($carla, Urlaub::stand($c, '2027-06-30'), 2027);
check($j['sb'] === 3.0 && $j['tage'] === 20.4 && str_contains($zt($j), 'Zuschlag wegen Behinderung: 5 × 3 ÷ 5 = + 3 | Jahresurlaub = 20,4 | davon gesetzlicher Mindesturlaub (4 Wochen × 3 Arbeitstage, dazu der Zuschlag wegen Behinderung) = 15 | davon vertraglicher Zusatzurlaub = 5,4') && $j['gesetzlich'] === 15.0 && $j['vertraglich'] === 5.4, 'Schwerbehinderung bei 3 Arbeitstagen: 3 Tage dazu: ' . json_encode($j));
Personal::vertragSpeichern($c, $cv, $stand(['urlaub' => '17', 'urlaub_sb' => '5', 'wt' => ['1', '2', '3', '4'], 'tage' => '4']), $erika);
Urlaub::vergessen();
check(Urlaub::anspruch($carla, 2027) === 21.0 && fehler(fn() => Personal::vertragSpeichern($c, $cv, $stand(['urlaub_sb' => '11']), $erika), 'Behinderung'), 'ohne „umrechnen“: 17 Tage und 4 Tage Zusatzurlaub; höchstens 10');
// Zuschläge einzeln: fester Zuschlag wegen Alter (gilt auch ohne Geburtsdatum-Automatik), weitere Urlaubstage mit Bezeichnung
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_voll' => '1', 'urlaub_alter' => '2', 'urlaub_extra' => '1', 'urlaub_extra_text' => 'Betriebszugehörigkeit', 'urlaub_sb' => '5']), $erika);
Urlaub::vergessen();
$j = Urlaub::jahresurlaub($carla, Urlaub::stand($c, '2027-06-30'), 2027);
check($j['alter'] === 2 && $j['extra'] === 1 && $j['tage'] === 22.2 && $j['gesetzlich'] === 15.0 && $j['vertraglich'] === 7.2
    && str_contains($zt($j), 'Standardurlaub = 29 | Zuschlag wegen Alter = + 2 | Betriebszugehörigkeit = + 1 | Zusammen bei 5 Arbeitstagen je Woche = 32 | Bei 3 Arbeitstagen je Woche: 32 × 3 ÷ 5 = 19,2 | Zuschlag'), 'Zuschläge einzeln: (29 + 2 + 1) × 3 ÷ 5 = 19,2 und 3 Tage wegen Behinderung: ' . $zt($j));
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_alter' => '0', 'urlaub_voll' => '1']), $erika);
Urlaub::vergessen();
check((int)Urlaub::stand($c, '2027-06-30')['urlaub_alter'] === 0 && (int)Urlaub::stand($d, '2027-06-30')['urlaub_alter'] === -1 && Urlaub::anspruch($dora, 2027) === 19.0, 'Zuschlag wegen Alter: 0 = keiner, leer = automatisch wie bisher');
check(fehler(fn() => Personal::vertragSpeichern($c, $cv, $stand(['urlaub_alter' => '11']), $erika), 'Alter') && fehler(fn() => Personal::vertragSpeichern($c, $cv, $stand(['urlaub_extra' => '31']), $erika), 'Weitere'), 'Zuschläge mit Obergrenze');
// Unter dem gesetzlichen Mindesturlaub gilt der gesetzliche (4 Wochen)
Personal::vertragSpeichern($c, $cv, $stand(['urlaub' => '10']), $erika);
Urlaub::vergessen();
$j = Urlaub::jahresurlaub($carla, Urlaub::stand($c, '2027-06-30'), 2027);
check($j['tage'] === 12.0 && $j['vertraglich'] === 0.0 && str_contains($zt($j), 'es gilt der gesetzliche = 12'), 'weniger als 4 Wochen eingetragen: gesetzlicher Mindesturlaub');
// Eintritt und Austritt im Jahr: Zwölftel je vollem Monat ab dem Eintrittstag, mindestens der gesetzliche Anspruch
$fall = static function (string $ein, string $aus, array $mehr = [], string $geburt = '1990-06-01') use ($erika): array {
    $id = Personal::speichern(0, ['vorname' => 'Fine', 'nachname' => 'Probe', 'art' => 'mfa', 'geburt' => $geburt, 'eintritt' => $ein, 'austritt' => $aus], [], $erika);
    Personal::vertragSpeichern($id, 0, $mehr + ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'urlaub_voll' => '1', 'modus' => 'frei', 'gehalt' => '2000', 'sonder' => 'keine'], $erika);
    Urlaub::vergessen();
    $i = Urlaub::anspruchInfo(Personal::mitarbeiter($id), 2027);
    Personal::loeschen($id);
    return $i;
};
$i = $fall('2027-04-01', '');
check($i['tage'] === 23.0 && $i['monate'] === 9 && $i['gesetzlich'] === 20.0 && $i['vertraglich'] === 3.0 && str_contains($zt($i), 'Eintritt 01.04.2027: 9 volle Monate – 30 × 9 ÷ 12 = 22,5 | Gesetzlicher Mindesturlaub ungekürzt (Wartezeit von 6 Monaten erfüllt) = 20 | Gerundet = 23 | Anspruch 2027 = 23'), 'Eintritt 01.04.: 9 Zwölftel = 22,5, gerundet 23: ' . $zt($i));
$i = $fall('2027-07-01', '');
check($i['tage'] === 15.0 && $i['gesetzlich'] === 10.0 && str_contains($zt($i), 'Gesetzlicher Mindesturlaub anteilig = 10'), 'Eintritt 01.07.: Wartezeit endet erst mit dem Jahr – 6 Zwölftel');
$i = $fall('2027-08-16', '');
check($i['tage'] === 10.0 && $i['monate'] === 4, 'Eintritt 16.08.: vier volle Monate ab dem Eintrittstag (bis 15.12.)');
$i = $fall('2020-01-01', '2027-03-31');
check($i['tage'] === 8.0 && $i['gesetzlich'] === 5.0 && $i['monate'] === 3, 'Austritt 31.03.: 3 Zwölftel = 7,5, gerundet 8');
$i = $fall('2020-01-01', '2027-06-30');
check($i['tage'] === 15.0 && $i['gesetzlich'] === 10.0, 'Austritt 30.06.: noch erste Jahreshälfte, alles anteilig');
$i = $fall('2020-01-01', '2027-07-31', ['urlaub' => '24']);
check($i['tage'] === 20.0 && $i['gesetzlich'] === 20.0 && $i['vertraglich'] === 0.0 && str_contains($zt($i), '24 × 7 ÷ 12 = 14 | Gesetzlicher Mindesturlaub ungekürzt (Wartezeit von 6 Monaten erfüllt, Austritt nach dem 30.06.) = 20'), 'Austritt 31.07. bei 24 Tagen: Zwölftel wären 14, gesetzlich stehen 20 zu: ' . $zt($i));
$i = $fall('2020-01-01', '2027-07-31');
check($i['tage'] === 20.0 && $i['vertraglich'] === 0.0, 'Austritt 31.07. bei 30 Tagen: 17,5 vertraglich gerechnet, gesetzlich 20');
$i = $fall('2020-01-01', '2027-10-31');
check($i['tage'] === 25.0 && $i['gesetzlich'] === 20.0 && $i['vertraglich'] === 5.0, 'Austritt 31.10.: 10 Zwölftel = 25, davon 20 gesetzlich und 5 vertraglich');
$i = $fall('2027-02-01', '2027-05-31');
check($i['tage'] === 10.0 && $i['gesetzlich'] === 7.0, 'Eintritt und Austritt vor erfüllter Wartezeit: 4 Zwölftel (gesetzlich 6,67 wird 7)');
$i = $fall('2020-01-01', '');
check($i['tage'] === 30.0 && $i['ganz'] && $i['zeilen'] === [] && $i['gesetzlich'] === 20.0 && $i['vertraglich'] === 10.0, 'ganzes Jahr: keine Zeilen zu Eintritt oder Austritt');
// Jugendliche: Mindesturlaub nach dem Alter zu Beginn des Kalenderjahrs (30, 27, 25 Werktage), umgerechnet auf die Arbeitstage
$jung = ['id' => 0, 'geburt' => '2011-03-10'];
check(Urlaub::mindestWerktage($jung, 2027) === 30 && Urlaub::mindestWerktage($jung, 2028) === 27 && Urlaub::mindestWerktage($jung, 2029) === 25 && Urlaub::mindestWerktage($jung, 2030) === 24
    && Urlaub::mindestWerktage(['geburt' => '2011-01-01'], 2027) === 27 && Urlaub::mindestWerktage(['geburt' => ''], 2027) === 24, 'Werktage nach dem Alter am 1. Januar');
$i = $fall('2020-01-01', '', ['urlaub' => '22'], '2011-03-10');
check($i['tage'] === 25.0 && $i['gesetzlich'] === 25.0, 'unter 16 Jahren bei 5 Arbeitstagen: 30 Werktage = 25 Arbeitstage, auch wenn weniger eingetragen ist');
$i = $fall('2020-01-01', '', ['tage' => '3', 'wt' => ['1', '2', '4'], 'stunden' => '24'], '2010-03-10');
check($i['tage'] === 18.0 && $i['gesetzlich'] === 14.0, 'unter 17 Jahren bei 3 Arbeitstagen: 27 × 3 ÷ 6 = 13,5 wird 14 gesetzlich; vertraglich 30 × 3 ÷ 5 = 18');
// Sonderurlaub: eigene Art, kostet keine Urlaubstage, senkt das Soll
Personal::vertragSpeichern($c, $cv, $stand(['urlaub_voll' => '1']), $erika);
Urlaub::vergessen();
$vorher = Urlaub::konto($carla, 2028)['frei'];
$sid = Urlaub::beantragen($carla, ['art' => 'sonder', 'von' => '2028-05-08', 'bis' => '2028-05-09', 'notiz' => 'Umzug'], ['login' => 'carla', 'name' => 'Carla Probe'], false);
check(Urlaub::eintrag($sid)['status'] === 'beantragt' && Urlaub::konto($carla, 2028)['frei'] === $vorher && Urlaub::konto($carla, 2028)['beantragt'] === 0.0, 'Sonderurlaub beantragen kostet keinen Urlaubstag');
check(fehler(fn() => Urlaub::beantragen($carla, ['art' => 'sonder', 'von' => '2028-05-15', 'halb' => 'vm'], $erika, true), 'halber Tag'), 'Sonderurlaub nur ganztags');
Urlaub::loeschen($sid, $erika);
Personal::loeschen($c);
Personal::loeschen($d);

// Praxisurlaub aus den Öffnungszeiten: bei allen als Urlaub, bei Teilzeit nur an den Arbeitstagen
$jetzt('2029-06-01 09:00');
$e = Personal::speichern(0, ['vorname' => 'Emil', 'nachname' => 'Erfunden', 'art' => 'mfa', 'login' => '', 'geburt' => '1991-02-03', 'eintritt' => '2028-01-01', 'berufsjahre_ab' => '2015-01-01'], [], $erika);
$f = Personal::speichern(0, ['vorname' => 'Frieda', 'nachname' => 'Fantasie', 'art' => 'mfa', 'login' => '', 'geburt' => '1992-03-04', 'eintritt' => '2028-01-01', 'berufsjahre_ab' => '2015-01-01'], [], $erika);
$g = Personal::speichern(0, ['vorname' => 'Gustav', 'nachname' => 'Gedacht', 'art' => 'mfa', 'login' => '', 'geburt' => '1993-04-05', 'eintritt' => '2029-07-10', 'berufsjahre_ab' => '2015-01-01'], [], $erika);
Personal::vertragSpeichern($e, 0, ['ab' => '2028-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
Personal::vertragSpeichern($f, 0, ['ab' => '2028-01-01', 'stunden' => '16', 'tage' => '2', 'wt' => ['1', '3'], 'urlaub' => '12', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
Personal::vertragSpeichern($g, 0, ['ab' => '2029-07-10', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
Urlaub::vergessen();
$emil = Personal::mitarbeiter($e, '2029-06-01'); $frieda = Personal::mitarbeiter($f, '2029-06-01');
Urlaub::beantragen($emil, ['art' => 'fortbildung', 'von' => '2029-07-04', 'bis' => '2029-07-05'], $erika, true);
$pu = static fn(int $ma, string $status = 'genehmigt'): array => array_map(fn($z) => $z['von'] . '..' . $z['bis'],
    Speicher::pdo()->query("SELECT von, bis FROM abwesenheiten WHERE mitarbeiter = $ma AND praxis != '' AND status = '$status' ORDER BY von")->fetchAll());
$zu = static fn(string $bis, array $mehr = []): array => ['format' => 1, 'ereignisse' => [$mehr + ['id' => 'aaaaaaaaaaaaaaaa', 'art' => 'urlaub', 'titel' => 'Sommerurlaub', 'von' => '2029-07-02', 'bis' => $bis, 'stunden' => [], 'personal' => true]]];
Urlaub::abgleich($zu('2029-07-13', ['personal' => false]));
Urlaub::abgleich($zu('2029-07-13', ['stunden' => ['14:00-18:00']]));
Urlaub::abgleich($zu('2029-07-13', ['art' => 'fortbildung']));
Urlaub::abgleich($zu('2029-07-13', ['id' => 'kaputt']));
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM abwesenheiten WHERE praxis != ''")->fetchColumn() === 0, 'ohne Haken, stundenweise, andere Art oder fremde Kennung: kein Praxisurlaub');
Urlaub::abgleich($zu('2029-07-13'));
Urlaub::vergessen();
check($pu($e) === ['2029-07-02..2029-07-03', '2029-07-06..2029-07-13'], 'Vollzeit: Praxisurlaub um die Fortbildung herum: ' . json_encode($pu($e)));
check($pu($f) === ['2029-07-02..2029-07-11'] && Urlaub::tage($frieda, '2029-07-02', '2029-07-11') === 4.0, 'Teilzeit Mo und Mi: vom ersten bis zum letzten Arbeitstag, 4 Urlaubstage: ' . json_encode($pu($f)));
check($pu($g) === ['2029-07-10..2029-07-13'], 'Eintritt mitten im Praxisurlaub: erst ab dem Eintritt');
$zeile = Speicher::pdo()->query("SELECT * FROM abwesenheiten WHERE mitarbeiter = $f AND praxis != ''")->fetch();
check($zeile['art'] === 'urlaub' && $zeile['notiz'] === 'Praxisurlaub: Sommerurlaub' && (int)$zeile['gesehen'] === 0 && count(Urlaub::ungesehen($f)) === 1, 'als genehmigter Urlaub mit Hinweis für die Person');
check(Urlaub::konto($frieda, 2029)['geplant'] === 4.0, 'Praxisurlaub zählt im Urlaubskonto');
$ids = Speicher::pdo()->query("SELECT group_concat(id) FROM abwesenheiten WHERE praxis != ''")->fetchColumn();
Urlaub::abgleich($zu('2029-07-13'));
check($ids === Speicher::pdo()->query("SELECT group_concat(id) FROM abwesenheiten WHERE praxis != ''")->fetchColumn(), 'gleicher Stand: nichts neu angelegt');
// Bei einer Person gestrichen: kommt nicht wieder
Urlaub::loeschen((int)$zeile['id'], $erika);
Urlaub::abgleich($zu('2029-07-13'));
check($pu($f) === [] && $pu($f, 'zurueck') === ['2029-07-02..2029-07-11'] && Urlaub::liste($f, '2029-07-01', '2029-07-31') === [], 'gestrichener Praxisurlaub bleibt gestrichen');
// Zeitraum in den Öffnungszeiten gekürzt, dann läuft er, dann gelöscht
Urlaub::abgleich($zu('2029-07-06'));
check($pu($e) === ['2029-07-02..2029-07-03', '2029-07-06..2029-07-06'] && $pu($g) === [], 'gekürzt: Einträge ziehen nach: ' . json_encode($pu($e)));
$jetzt('2029-07-03 09:00');
Urlaub::abgleich(['format' => 1, 'ereignisse' => []]);
check($pu($e) === ['2029-07-02..2029-07-02'] && $pu($f, 'zurueck') === ['2029-07-02..2029-07-11'], 'Schließung gelöscht: heute und später weg, Vergangenes bleibt: ' . json_encode($pu($e)));
$jetzt('2029-06-01 09:00');
Urlaub::abgleich($zu('2029-07-13', ['id' => 'bbbbbbbbbbbbbbbb']));
Urlaub::abgleich(['format' => 1, 'ereignisse' => []]);
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM abwesenheiten WHERE praxis != '' AND von >= '2029-06-01'")->fetchColumn() === 0, 'künftiger Praxisurlaub verschwindet mit der Schließung ganz');
Personal::loeschen($e); Personal::loeschen($f); Personal::loeschen($g);
$jetzt('2027-02-01 09:00');

// Vollständige Feiertagsliste der Basis: auch vergangene Feiertage und Feiertage in einem Praxisurlaub kosten keinen Urlaubstag
$anna = Personal::mitarbeiter($a, '2027-02-01');
$schliessung = ['id' => 'cccccccccccccccc', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-12-20', 'bis' => '2027-12-31', 'stunden' => [], 'personal' => false];
Urlaub::abgleich(['format' => 1, 'ereignisse' => [$schliessung]]);
$vorher = [Urlaub::tage($anna, '2027-12-27', '2027-12-27'), Urlaub::tage($anna, '2027-01-25', '2027-01-29')];
$ganz = Urlaub::tage($anna, '2027-12-20', '2027-12-31');
check($vorher === [1.0, 4.0] && !Urlaub::feiertag('2027-12-27'), 'ohne Feiertagsliste: Tag in der Schließung zählt als Urlaubstag: ' . json_encode($vorher));
$liste = ['von' => '2026-01-01', 'bis' => '2029-12-31', 'tage' => [['datum' => '2027-01-28', 'name' => 'Erfundener Feiertag im Januar'], ['datum' => '2027-12-27', 'name' => 'Erfundener Feiertag'],
    ['datum' => '2031-01-01', 'name' => 'außerhalb'], ['datum' => 'kaputt'], 'unsinn']];
Urlaub::abgleich(['format' => 1, 'ereignisse' => [$schliessung], 'feiertage' => $liste]);
check(Urlaub::feiertag('2027-12-27') && isset(Urlaub::praxistage()['zu']['2027-12-27']) && Urlaub::tage($anna, '2027-12-27', '2027-12-27') === 0.0 && Urlaub::tage($anna, '2027-12-20', '2027-12-31') === $ganz - 1,
    'Feiertag im Praxisurlaub kostet keinen Urlaubstag: ' . Urlaub::tage($anna, '2027-12-20', '2027-12-31'));
check(Urlaub::feiertag('2027-01-28') && Urlaub::tage($anna, '2027-01-25', '2027-01-29') === 3.0 && !Urlaub::feiertag('2031-01-01'), 'vergangener Feiertag wird nachgetragen, Tage außerhalb des Zeitraums nicht');
check(!Urlaub::feiertag('2027-03-26') && !Urlaub::feiertag('2027-05-01'), 'die Liste der Basis ersetzt frühere Feiertage im Zeitraum');
// 2027-01-28 ist ein Donnerstag, 2027-12-27 ein Montag; 2030 liegt außerhalb der Liste
check(Urlaub::feiertageImJahr(2027) === ['2027-01-28' => 'Erfundener Feiertag im Januar', '2027-12-27' => 'Erfundener Feiertag'] && Urlaub::feiertageWerktags(2027) === 2
    && Urlaub::feiertageImJahr(2028) === [] && Urlaub::feiertageImJahr(2030) === null && Urlaub::feiertageWerktags(2025) === null, 'Feiertage je Jahr für Rechner und Anzeige');
$rv = Urlaub::stand((int)$anna['id'], '2027-02-01');
check($rv !== null && \PraxisherzPersonal\Tarif::rechner($anna, $rv, '2027-02-01')['feiertage'] === 2 && \PraxisherzPersonal\Tarif::rechner($anna, $rv, '2030-02-01')['feiertage'] === (int)\PraxisherzPersonal\Tarif::einstellung("feiertage"),
    'Gehaltsrechner nimmt die Feiertage aus den Öffnungszeiten, sonst die eingestellte Zahl');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [['id' => 'f9', 'art' => 'feiertag', 'titel' => 'nur als Eintrag', 'von' => '2027-06-10', 'bis' => '2027-06-10']], 'feiertage' => $liste]);
check(!Urlaub::feiertag('2027-06-10') && Urlaub::feiertag('2027-12-27') && Urlaub::praxistage()['zu'] === [], 'mit Liste zählen Feiertage nur aus der Liste; Schließung entfällt, Feiertage bleiben');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [], 'feiertage' => ['von' => '2026-01-01', 'bis' => '2029-12-31', 'tage' => []]]);
check(Urlaub::praxistage()['feiertag'] === [], 'Feiertag in der Basis abgewählt: zählt wieder als Arbeitstag');
Urlaub::abgleich(['format' => 1, 'ereignisse' => [], 'feiertage' => 'kaputt']);

// Heiligabend und Silvester: halber, ganzer oder kein Urlaubstag (2037: beide an einem Donnerstag)
check(Urlaub::einstellung('urlaub_2412') === 'halb' && Urlaub::anteil('2037-12-24') === 0.5 && Urlaub::anteil('2037-12-31') === 0.5 && Urlaub::anteil('2037-12-23') === 1.0, 'Vorgabe: halber Tag');
$voll = Urlaub::soll($anna, '2037-12-17');
$stand = json_encode([Urlaub::tage($anna, '2037-12-17', '2037-12-17'), Urlaub::tage($anna, '2037-12-24', '2037-12-24'), Urlaub::tage($anna, '2037-12-24', '2037-12-24', 'vm'), Urlaub::soll($anna, '2037-12-24'), $voll]);
check($voll > 0 && $stand === json_encode([1.0, 0.5, 0.5, (int)round($voll / 2), $voll]), 'halber Urlaubstag und halbes Soll: ' . $stand);
Konto::abSpeichern(['konto_ab' => '']);
$es = ['urlaub_verfall' => '31.03.'];
Urlaub::einstellungenSpeichern($es + ['urlaub_2412' => 'frei', 'urlaub_3112' => 'ganz']);
check(Urlaub::tage($anna, '2037-12-24', '2037-12-24') === 0.0 && Urlaub::soll($anna, '2037-12-24') === 0 && Urlaub::tage($anna, '2037-12-31', '2037-12-31') === 1.0 && Urlaub::tage($anna, '2037-12-31', '2037-12-31', 'nm') === 0.5
    && Urlaub::soll($anna, '2037-12-31') === $voll, 'frei: kein Urlaubstag; ganz: wie jeder Arbeitstag');
check(fehler(fn() => Urlaub::einstellungenSpeichern($es + ['urlaub_2412' => 'viertel']), 'Heiligabend'), 'unbekannte Wahl abgelehnt');
Urlaub::einstellungenSpeichern($es + ['urlaub_2412' => 'halb', 'urlaub_3112' => 'halb']);

// Hinweis „Resturlaub verfällt“ mit Bestätigung in der Akte
$jetzt('2027-02-01 09:00');
Urlaub::vergessen();
$c = Personal::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'carla', 'eintritt' => '2025-01-01', 'berufsjahre_ab' => '2018-01-01'], ['anna', 'ben', 'carla'], $erika);
Personal::vertragSpeichern($c, 0, ['ab' => '2025-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
$carla = Personal::mitarbeiter($c, '2027-02-01');
$werC = ['login' => 'carla', 'name' => 'Carla Muster'];
Urlaub::jahrSpeichern($c, 2027, ['uebertrag' => '0', 'zusatz' => '', 'notiz' => ''], $erika);
check(Urlaub::resthinweis($carla) === null && fehler(fn() => Urlaub::kenntnisBestaetigen($carla, $werC), 'keinen offenen Hinweis'), 'ohne Resturlaub kein Hinweis');
Urlaub::jahrSpeichern($c, 2027, ['uebertrag' => '5', 'zusatz' => '', 'notiz' => ''], $erika);
$h = Urlaub::resthinweis($carla);
check($h && $h['tage'] === 5.0 && $h['verfall'] === '2027-03-31' && $h['aus'] === 2026 && str_contains($h['text'], '5 Tage Urlaub aus 2026') && str_contains($h['text'], '31.03.2027'), 'Hinweis bei Resturlaub: ' . json_encode($h));
Urlaub::beantragen($carla, ['art' => 'urlaub', 'von' => '2027-03-01', 'bis' => '2027-03-02'], $werC, false);
check(Urlaub::resthinweis($carla)['tage'] === 3.0 && count(Urlaub::kenntnisOffen([$carla, $anna])) >= 1, 'beantragter Urlaub bis zum Verfallstag zählt schon');
$jetzt('2027-04-01 09:00');
check(Urlaub::resthinweis($carla) === null, 'nach dem Verfallstag kein Hinweis mehr');
$jetzt('2027-02-01 09:00');
Urlaub::kenntnisBestaetigen($carla, $werC);
$kn = Urlaub::kenntnisse($c);
check(Urlaub::resthinweis($carla) === null && count($kn) === 1 && (float)$kn[0]['tage'] === 3.0 && $kn[0]['art'] === 'selbst' && $kn[0]['login'] === 'carla' && str_contains($kn[0]['text'], '3 Tage') && (int)$kn[0]['jahr'] === 2027, 'Bestätigung dauerhaft gespeichert');
check(str_contains(Personal::verlauf($c)[0]['text'], 'Resturlaub aus 2026') && str_contains(Personal::verlauf($c)[0]['text'], 'erhalten und bestätigt'), 'Bestätigung steht im Verlauf der Akte');
check(fehler(fn() => Urlaub::kenntnisBestaetigen($carla, $werC), 'keinen offenen Hinweis'), 'je Jahr nur einmal');
Speicher::pdo()->exec('DELETE FROM urlaub_kenntnis');
Urlaub::kenntnisBestaetigen($carla, $erika, true);
check(Urlaub::kenntnisse($c)[0]['art'] === 'leitung' && str_contains(Personal::verlauf($c)[0]['text'], 'von der Praxisleitung vermerkt'), 'Übergabe von der Praxisleitung vermerkt');
Personal::loeschen($c);
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM urlaub_kenntnis')->fetchColumn() === 0, 'mit der Akte gelöscht');

// Resturlaub, der verfällt, ist nur für Tage bis zum Verfallstag buchbar (Anspruch 30, Rest 5, Verfall 31.03.)
$jetzt('2028-01-10 09:00');
Urlaub::einstellungenSpeichern(['urlaub_verfall' => '31.03.']);
Urlaub::vergessen();
$werM = ['login' => 'max', 'name' => 'Max Mustermann'];
$mx = Personal::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'art' => 'mfa', 'login' => 'max', 'geburt' => '1992-04-04', 'eintritt' => '2021-01-01', 'berufsjahre_ab' => '2016-01-01'], ['anna', 'ben', 'max'], $erika);
Personal::vertragSpeichern($mx, 0, ['ab' => '2021-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
$max = Personal::mitarbeiter($mx, '2028-01-10');
Urlaub::jahrSpeichern($mx, 2028, ['uebertrag' => '5', 'zusatz' => '', 'notiz' => ''], $erika);
$k = Urlaub::konto($max, 2028);
check($k['anspruch'] === 30.0 && $k['frei'] === 35.0 && $k['verfaellt'] === 5.0, 'Ausgangslage: 30 Tage und 5 Tage Rest, die verfallen: ' . json_encode($k));
$sommer = ['art' => 'urlaub', 'von' => '2028-07-03', 'bis' => '2028-08-11'];
check(Urlaub::tage($max, '2028-07-03', '2028-08-11') === 30.0 && Urlaub::tage($max, '2028-07-03', '2028-08-14') === 31.0, 'Sommer: 30 bzw. 31 Arbeitstage');
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-07-03', 'bis' => '2028-08-14'], $werM, false), 'verfällt am 31.03.2028'), 'Rest aus dem Vorjahr nicht für Tage nach dem Verfallstag');
for ($ende = '2028-04-03'; Urlaub::tage($max, '2028-04-01', $ende) < 31.0; $ende = Zeiten::plus($ende, 1));   // 2 Tage vor und 31 nach dem Verfallstag: 33 von 35, aber danach sind nur 30 frei
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-03-30', 'bis' => $ende], $werM, false), 'Für Tage nach dem 31.03.2028 werden 31 Tage gebraucht, frei sind dann 30 Tage'), 'Antrag über den Verfallstag hinweg: zu viele Tage danach');
for ($ende = '2028-04-03'; Urlaub::tage($max, '2028-04-01', $ende) < 30.0; $ende = Zeiten::plus($ende, 1));
$ueber = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-03-27', 'bis' => $ende], $werM, false);   // 5 davor, 30 danach
check(Urlaub::konto($max, 2028)['frei'] === 0.0, 'Antrag über den Verfallstag hinweg: 5 Tage davor und 30 danach gehen');
Urlaub::zurueckziehen($ueber, $mx, $werM);
check(Urlaub::konto($max, 2028)['beantragt'] === 0.0 && !Speicher::pdo()->inTransaction(), 'abgelehnter Antrag: nichts eingetragen, keine offene Transaktion');
$u1 = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-03-06', 'bis' => '2028-03-10'], $werM, false);   // 5 Tage vor dem Verfall: der Rest
$u2 = Urlaub::beantragen($max, $sommer, $werM, false);                                                              // 30 Tage danach: der Anspruch
$k = Urlaub::konto($max, 2028);
check($k['frei'] === 0.0 && $k['verfaellt'] === 0.0 && $k['beantragt'] === 35.0, 'Rest vor dem Verfallstag, Anspruch danach: geht auf');
$jetzt('2028-04-03 09:00');
check(Urlaub::konto($max, 2028)['frei'] === 0.0, 'nach dem Verfallstag steht das Konto nicht im Minus');
$jetzt('2028-01-10 09:00');
Urlaub::zurueckziehen($u1, $mx, $werM);
Urlaub::zurueckziehen($u2, $mx, $werM);
// Der Sommer zuerst: dann bleibt der Rest nur für Tage bis zum Verfallstag
$u2 = Urlaub::beantragen($max, $sommer, $werM, false);
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-09-04', 'bis' => '2028-09-05'], $werM, false), 'lässt sich nur bis dahin nehmen'), 'nach dem Sommer bleibt für später nur der Rest bis zum Verfallstag');
$u1 = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-03-27', 'bis' => '2028-03-31'], $werM, false);
check(Urlaub::konto($max, 2028)['frei'] === 0.0, 'bis zum Verfallstag sind die Resttage buchbar');
Speicher::einstellen('urlaub_verfall', '');
Urlaub::zurueckziehen($u1, $mx, $werM);
check(Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-09-04', 'bis' => '2028-09-08'], $werM, false) > 0, 'ohne Verfallstag gilt die Grenze nicht');
Speicher::einstellen('urlaub_verfall', '03-31');

// Gleicher Antrag zweimal (Doppelklick): der zweite wird abgelehnt, es gibt nur einen Eintrag
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-09-04', 'bis' => '2028-09-08'], $werM, false), 'schon etwas eingetragen')
    && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM abwesenheiten WHERE mitarbeiter = $mx AND von = '2028-09-04'")->fetchColumn() === 1, 'gleicher Antrag nicht doppelt');
// Während ein Antrag geprüft und eingetragen wird, kann keine zweite Verbindung schreiben (so sieht die zweite Anfrage den ersten Eintrag)
$zweite = new PDO('sqlite:' . "$dir/daten/personal.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$zweite->exec('PRAGMA busy_timeout=50');
$gesperrt = null;
Speicher::pdo()->sqliteCreateFunction('test_zweite', static function () use ($zweite, &$gesperrt): int {
    try { $zweite->exec("UPDATE einstellungen SET wert = wert WHERE name = 'gibt-es-nicht'"); $gesperrt = false; } catch (PDOException) { $gesperrt = true; }
    return 0;
});
Speicher::pdo()->exec('CREATE TEMP TRIGGER test_sperre BEFORE INSERT ON main.abwesenheiten BEGIN SELECT test_zweite(); END');
$fo = Urlaub::beantragen($max, ['art' => 'fortbildung', 'von' => '2028-10-02'], $werM, false);
Speicher::pdo()->exec('DROP TRIGGER test_sperre');
check($gesperrt === true, 'Antrag: Prüfung und Eintrag unter Schreibsperre');
unset($zweite);
$e1 = Urlaub::entscheiden($fo, true, '', $erika);
check(fehler(fn() => Urlaub::entscheiden($fo, false, '', $erika), 'schon entschieden') && Urlaub::eintrag($fo)['status'] === 'genehmigt', 'Antrag nur einmal entscheidbar');

// Krank im genehmigten Urlaub: Krankheit liegt über dem Urlaub, die Tage sind nicht verbraucht
Speicher::pdo()->prepare('DELETE FROM abwesenheiten WHERE mitarbeiter = ?')->execute([$mx]);
$ur = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-05-08', 'bis' => '2028-05-12'], $erika, true);
$vorher = Urlaub::konto($max, 2028);
check($vorher['geplant'] === 5.0 && $vorher['frei'] === 30.0, 'Urlaub eingetragen: 5 Tage geplant');
$verlaufVorher = count(Personal::verlauf($mx));
$kr2 = Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-05-10', 'bis' => '2028-05-11', 'notiz' => 'Magen-Darm'], $erika, true);
$k = Urlaub::konto($max, 2028);
check(Urlaub::eintrag($kr2)['status'] === 'genehmigt' && Urlaub::eintrag($kr2)['notiz'] === '' && Urlaub::eintrag($ur)['von'] === '2028-05-08' && Urlaub::eintrag($ur)['bis'] === '2028-05-12', 'krank im Urlaub eintragbar, ohne Grund; der Urlaub bleibt stehen');
check($k['geplant'] === 3.0 && $k['frei'] === 32.0 && Urlaub::tageVon($max, Urlaub::eintrag($ur)) === 3.0 && Urlaub::krankTage($max, '2028-05-01', '2028-05-31') === 2.0, 'Krankheitstage kosten keinen Urlaub: ' . json_encode($k));
check(count(Personal::verlauf($mx)) === $verlaufVorher && !str_contains(json_encode(Personal::verlauf($mx), JSON_UNESCAPED_UNICODE), 'rank'), 'krank im Urlaub steht nicht im Verlauf');
$bel = Urlaub::belegung('2028-05-08', '2028-05-12')[$mx];
check($bel['2028-05-09']['art'] === 'urlaub' && $bel['2028-05-10']['art'] === 'krank' && $bel['2028-05-10']['unter']['art'] === 'urlaub' && $bel['2028-05-12']['art'] === 'urlaub', 'Plan: an den Krankheitstagen gilt krank');
Ansicht::$r['urlaub'] = false;
check(UrlaubAnsicht::sicht($bel['2028-05-10'], false)[1] === 'Urlaub' && UrlaubAnsicht::sicht($bel['2028-05-10'], true)[1] === 'Krank', 'andere sehen weiter nur den Urlaub, die Person selbst sieht krank');
Ansicht::$r['urlaub'] = true;
check(UrlaubAnsicht::sicht($bel['2028-05-10'], false)[1] === 'Krank', 'die Praxisleitung sieht krank');
Ansicht::$r['urlaub'] = false;
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-05-11', 'bis' => '2028-05-12'], $erika, true), 'schon etwas eingetragen: Krank'), 'krank nicht doppelt');
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-05-10'], $erika, true), 'schon etwas eingetragen'), 'Urlaub nicht über krank oder Urlaub');
$fb = Urlaub::beantragen($max, ['art' => 'fortbildung', 'von' => '2028-06-05'], $erika, true);
$krf = Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-06-05'], $erika, true);
$belf = Urlaub::belegung('2028-06-05', '2028-06-05')[$mx]['2028-06-05'];
check($belf['art'] === 'krank' && $belf['unter']['art'] === 'fortbildung' && UrlaubAnsicht::sicht($belf, false)[1] === 'abwesend' && Urlaub::eintrag($fb)['status'] === 'genehmigt', 'krank liegt auch über Fortbildung; andere sehen weiter nur „abwesend“');
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-06-05'], $erika, true), 'schon etwas eingetragen'), 'krank über krank geht nicht');
Urlaub::loeschen($krf, $erika);
// Krank während eines Freizeitausgleichs und krank an einem Tag mit Arbeit (Stundenkonto)
Speicher::einstellen('konto_ab', '2028-01-01');
Speicher::pdo()->prepare("UPDATE mitarbeiter SET zeit = 1 WHERE id = ?")->execute([$mx]);
$max = Personal::mitarbeiter($mx, '2028-01-10');
$jetzt('2028-07-31 09:00');
$sollTag = Urlaub::soll($max, '2028-07-03');
$leer = Konto::monat($max, '2028-07');
$fz = Urlaub::beantragen($max, ['art' => 'ausgleich', 'von' => '2028-07-03'], $erika, true);
check(Konto::monat($max, '2028-07')['soll'] === $leer['soll'], 'Freizeitausgleich lässt das Soll stehen');
$krz = Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-07-03', 'bis' => '2028-07-04'], $erika, true);
check($sollTag > 0 && Konto::monat($max, '2028-07')['soll'] === $leer['soll'] - $sollTag, 'krank über Freizeitausgleich: der Ausgleich bleibt verbraucht, nur der zweite Tag senkt das Soll: ' . json_encode([Konto::monat($max, '2028-07'), $leer, $sollTag]));
Zeiten::nachtragen($mx, ['tag' => '2028-07-04', 'kommt' => '08:00', 'geht' => '11:00', 'grund' => 'Test'], $erika, true);
$mk = Konto::monat($max, '2028-07');
check($mk['ist'] === 180 && $mk['saldo'] === $leer['saldo'] + $sollTag, 'krank am teils gearbeiteten Tag: keine Plusstunden: ' . json_encode($mk));
Speicher::pdo()->exec("DELETE FROM zeiten WHERE tag = '2028-07-04'");
Zeiten::nachtragen($mx, ['tag' => '2028-07-04', 'kommt' => '07:00', 'geht' => '18:00', 'grund' => 'Test'], $erika, true);
$mk = Konto::monat($max, '2028-07');
check($mk['saldo'] === $leer['saldo'] + $sollTag + ($mk['ist'] - $sollTag) && $mk['ist'] > $sollTag, 'mehr als das Soll gearbeitet: nur das darüber ist Plus: ' . json_encode($mk));
Speicher::pdo()->exec("DELETE FROM zeiten WHERE tag = '2028-07-04'");
Urlaub::loeschen($krz, $erika);
Urlaub::loeschen($fz, $erika);
$jetzt('2028-01-10 09:00');
Speicher::einstellen('konto_ab', '');
// Genehmigen prüft die Urlaubstage noch einmal; ein Minus geht ins nächste Jahr
$kx = Urlaub::konto($max, 2028);
$frei28 = $kx['frei'];
$ux = $kx['uebertrag_fest'] ? (string)$kx['uebertrag'] : '';
$g1 = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-09-04', 'bis' => '2028-09-08'], ['login' => 'max', 'name' => 'Max Mustermann'], false);
check(Urlaub::fehlt($max, Urlaub::eintrag($g1)) === 0.0, 'Urlaubstage reichen');
Urlaub::jahrSpeichern($mx, 2028, ['uebertrag' => $ux, 'zusatz' => (string)($kx['zusatz'] - ($frei28 - 2))], $erika);   // Konto nach dem Antrag gekürzt: nur noch 2 Tage für 5
check(Urlaub::fehlt($max, Urlaub::eintrag($g1)) === 3.0, 'nach der Kürzung fehlen 3 Tage: ' . json_encode([$frei28, Urlaub::konto($max, 2028)]));
Urlaub::entscheiden($g1, true, '', $erika);
check(str_contains(Personal::verlauf($mx)[0]['text'], 'um 3 Tage überzogen') && Urlaub::konto($max, 2028)['frei'] === -3.0, 'Genehmigen bleibt möglich, steht im Verlauf: ' . json_encode([Personal::verlauf($mx)[0], Urlaub::konto($max, 2028)['frei']], JSON_UNESCAPED_UNICODE));
$k29 = Urlaub::konto($max, 2029);
check($k29['uebertrag'] === -3.0 && $k29['gesamt'] === $k29['anspruch'] - 3.0 && $k29['verfaellt'] === 0.0 && $k29['verfallen'] === 0.0, 'überzogener Urlaub geht als Minus ins nächste Jahr: ' . json_encode($k29));
Urlaub::loeschen($g1, $erika);
Urlaub::jahrSpeichern($mx, 2028, ['uebertrag' => $ux, 'zusatz' => (string)$kx['zusatz']], $erika);
$halb = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-06-12', 'halb' => 'vm'], $erika, true);
Urlaub::beantragen($max, ['art' => 'krank', 'von' => '2028-06-12'], $erika, true);
check(Urlaub::tageVon($max, Urlaub::eintrag($halb)) === 0.0 && Urlaub::konto($max, 2028)['geplant'] === 3.0, 'krank am halben Urlaubstag: kein halber Tag verbraucht');
Urlaub::loeschen($kr2, $erika);
check(Urlaub::konto($max, 2028)['geplant'] === 5.0, 'Krankheit gestrichen: der Urlaub zählt wieder ganz');
// Urlaubssperre: kein Antrag in dieser Zeit, die Praxisleitung trägt weiter ein; „nur für eine Art“ gilt nur für diese
check(fehler(fn() => Urlaub::sperreSpeichern(['von' => '2028-10-09', 'bis' => '2028-10-02'], $erika), 'vor dem ersten') && fehler(fn() => Urlaub::sperreSpeichern(['von' => '2020-01-01', 'bis' => '2020-01-05'], $erika), 'Vergangenheit'), 'Urlaubssperre geprüft');
$s1 = Urlaub::sperreSpeichern(['von' => '2028-10-02', 'bis' => '2028-10-06', 'grund' => 'Quartalsbeginn', 'fuer' => ''], $erika);
$ich = ['login' => 'max', 'name' => 'Max Mustermann'];
check(fehler(fn() => Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-09-29', 'bis' => '2028-10-02'], $ich, false), 'Urlaubssperre (Quartalsbeginn)') && fehler(fn() => Urlaub::beantragen($max, ['art' => 'ausgleich', 'von' => '2028-10-04'], $ich, false), 'Urlaubssperre'), 'in der Urlaubssperre kein Antrag');
check(Urlaub::sperreFuer($max, '2028-10-07', '2028-10-08') === null && isset(Urlaub::sperrtage($max, '2028-10-01', '2028-10-31')['2028-10-06']) && count(Urlaub::sperrtage($max, '2028-10-01', '2028-10-31')) === 5, 'Sperrtage');
$s2 = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-10-02', 'bis' => '2028-10-03'], $erika, true);
check(Urlaub::eintrag($s2)['status'] === 'genehmigt', 'die Praxisleitung trägt in der Urlaubssperre ein');
Urlaub::loeschen($s2, $erika);
Urlaub::sperreLoeschen($s1);
$s1 = Urlaub::sperreSpeichern(['von' => '2028-10-02', 'bis' => '2028-10-06', 'fuer' => $max['art'] === 'azubi' ? 'mfa' : 'azubi'], $erika);
$s2 = Urlaub::beantragen($max, ['art' => 'urlaub', 'von' => '2028-10-02', 'bis' => '2028-10-03'], $ich, false);
check(Urlaub::eintrag($s2)['status'] === 'beantragt', 'Urlaubssperre nur für eine andere Art gilt hier nicht');
// Mindestbesetzung: Tage, an denen ohne die Person zu wenige da wären
Speicher::einstellen('urlaub_mindest', '0');
check(Urlaub::unterbesetzt($max, '2028-10-02', '2028-10-03') === [], 'ohne Mindestbesetzung keine Prüfung');
Speicher::einstellen('urlaub_mindest', '50');
$ub = Urlaub::unterbesetzt($max, '2028-10-02', '2028-10-03');
check(count($ub) === 2 && $ub[0]['tag'] === '2028-10-02' && Urlaub::tageKurz(array_column($ub, 'tag')) === '02.10., 03.10.' && Urlaub::tageKurz(['2028-10-02', '2028-10-04', '2028-10-05'], 2) === '02.10., 04.10. und 1 weitere', 'Mindestbesetzung unterschritten: ' . json_encode($ub));
Speicher::einstellen('urlaub_mindest', '0');
// Mindestbesetzung je Berufsgruppe
check(Urlaub::mindest() === [], 'keine Mindestbesetzung eingestellt');
$andere = $max['art'] === 'azubi' ? 'mfa' : 'azubi';
Speicher::einstellen('urlaub_mindest_' . $andere, '50');
check(Urlaub::unterbesetzt($max, '2028-10-02', '2028-10-03') === [], 'Mindestbesetzung einer anderen Berufsgruppe betrifft die Person nicht');
Speicher::einstellen('urlaub_mindest_' . $andere, '0');
Speicher::einstellen('urlaub_mindest_' . $max['art'], '50');
$ub = Urlaub::unterbesetzt($max, '2028-10-02', '2028-10-03');
check(count($ub) === 2 && count($ub[0]['knapp']) === 1 && $ub[0]['knapp'][0]['art'] === $max['art'] && $ub[0]['knapp'][0]['mind'] === 50, 'Mindestbesetzung der eigenen Berufsgruppe unterschritten: ' . json_encode($ub));
check(Urlaub::mindest() === [$max['art'] => 50] && Urlaub::mindestText() === Personal::ARTEN[$max['art']] . ' 50', 'eingestellte Zahlen: ' . Urlaub::mindestText());
Speicher::einstellen('urlaub_mindest_' . $max['art'], '0');
$bs = ['da' => 4, 'soll' => 5, 'weg' => [9], 'je' => ['mfa' => 2, 'arzt' => 2]];
check(Urlaub::knapp($bs, ['' => 4, 'mfa' => 2, 'arzt' => 1]) === [], 'Besetzung reicht genau');
$kn = Urlaub::knapp($bs, ['' => 4, 'mfa' => 2, 'arzt' => 1, 'azubi' => 1]);
check($kn === [['art' => 'azubi', 'da' => 0, 'mind' => 1]] && Urlaub::knappText($kn) === 'Auszubildende/r 0 von 1', 'Gruppe ohne Anwesende ist unterschritten');
$kn = Urlaub::knapp($bs, ['' => 4, 'mfa' => 2, 'arzt' => 3], ['id' => 3, 'art' => 'mfa']);
check(Urlaub::knappText($kn) === 'insgesamt 3 von 4, MFA 1 von 2', 'ohne die Person: insgesamt und eigene Gruppe, nicht die Ärzte: ' . Urlaub::knappText($kn));
check(Urlaub::knapp($bs, ['' => 4, 'mfa' => 2], ['id' => 9, 'art' => 'mfa']) === [], 'wer schon abwesend zählt, wird nicht doppelt abgezogen');
Urlaub::mindestSpeichern(['urlaub_mindest' => '0', 'urlaub_mindest_mfa' => '2']);
check(Urlaub::mindest() === ['mfa' => 2], 'Mindestbesetzung je Gruppe gespeichert');
Urlaub::mindestSpeichern(['urlaub_mindest' => '0']);
check(Urlaub::mindest() === ['mfa' => 2], 'fehlt das Feld, bleibt die Zahl der Gruppe');
try { Urlaub::mindestSpeichern(['urlaub_mindest' => '1', 'urlaub_mindest_mfa' => '-1']); check(false, 'negative Mindestbesetzung abgelehnt'); } catch (InvalidArgumentException) { check(true, 'negative Mindestbesetzung abgelehnt'); }
check(Urlaub::mindest() === ['mfa' => 2], 'abgelehnt heißt: nichts geändert');
Speicher::einstellen('urlaub_mindest_mfa', '0');
Urlaub::loeschen($s2, $erika);
Urlaub::sperreLoeschen($s1);
Personal::loeschen($mx);

// Abwesenheiten für die Vertretung beim Vidieren (Modul Dokumente): nur Anmeldenamen je Tag, nie die Art
$vorher = Zeiten::$jetzt;
$jetzt('2031-06-02 09:00');   // Montag
Urlaub::$austauschDokumente = "$dir/dokumente_personal";
$c = Personal::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Beispiel', 'art' => 'arzt', 'login' => 'carla', 'geburt' => '1980-01-01', 'eintritt' => '2020-01-01'], ['anna', 'ben', 'carla'], $erika);
Personal::vertragSpeichern($c, 0, ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '5000', 'sonder' => 'keine'], $erika);
$carla = Personal::mitarbeiter($c, '2031-06-02');
$u1 = Urlaub::beantragen($carla, ['art' => 'urlaub', 'von' => '2031-06-03', 'bis' => '2031-06-05'], $erika, true);
check(!is_file("$dir/dokumente_personal/abwesend.json"), 'ohne Austauschordner (Modul Dokumente fehlt) wird nichts geschrieben');
mkdir("$dir/dokumente_personal");
Urlaub::$austauschTelefon = "$dir/personal_telefon";
mkdir("$dir/personal_telefon");
Urlaub::$austauschQm = "$dir/personal_qm";
mkdir("$dir/personal_qm");
$u0 = Urlaub::beantragen($carla, ['art' => 'krank', 'von' => '2031-05-15', 'bis' => '2031-05-20'], $erika, true);
$u2 = Urlaub::beantragen($carla, ['art' => 'krank', 'von' => '2031-06-02', 'bis' => '2031-06-02'], $erika, true);
$u3 = Urlaub::beantragen($carla, ['art' => 'urlaub', 'von' => '2031-06-10', 'bis' => '2031-06-10', 'halb' => 'vm'], $erika, true);
$u4 = Urlaub::beantragen($carla, ['art' => 'urlaub', 'von' => '2031-06-16', 'bis' => '2031-06-16'], ['login' => 'carla', 'name' => 'Carla Beispiel'], false);
$roh = (string)file_get_contents("$dir/dokumente_personal/abwesend.json");
$m = json_decode($roh, true);
check($m['format'] === 1 && $m['von'] === '2031-06-02' && $m['bis'] === '2031-06-23' && $m['tage'] === ['2031-06-02' => ['carla'], '2031-06-03' => ['carla'], '2031-06-04' => ['carla'], '2031-06-05' => ['carla']],
    'ganze genehmigte Tage gemeldet; halber Tag und offener Antrag nicht: ' . $roh);
check(!str_contains($roh, 'krank') && !str_contains($roh, 'urlaub') && !str_contains($roh, 'Beispiel') && (fileperms("$dir/dokumente_personal/abwesend.json") & 0777) === 0660, 'weder Art noch Name in der Datei, lesbar für das andere Modul');
Urlaub::entscheiden($u4, true, '', $erika);
check(json_decode((string)file_get_contents("$dir/dokumente_personal/abwesend.json"), true)['tage']['2031-06-16'] === ['carla'], 'nach der Genehmigung gemeldet');
check(file_get_contents("$dir/personal_telefon/abwesend.json") === file_get_contents("$dir/dokumente_personal/abwesend.json") && (fileperms("$dir/personal_telefon/abwesend.json") & 0777) === 0660, 'dieselbe Meldung für das Modul Telefon');
$rohQ = (string)file_get_contents("$dir/personal_qm/abwesend.json");
$q = json_decode($rohQ, true);
check($q['von'] === '2031-05-19' && $q['bis'] === '2031-06-23' && array_slice(array_keys($q['tage']), 0, 3) === ['2031-05-19', '2031-05-20', '2031-06-02'] && $q['tage']['2031-05-20'] === ['carla'], 'QM: auch die zwei Wochen davor: ' . $rohQ);
check(!str_contains($rohQ, 'krank') && !str_contains($rohQ, 'urlaub') && !str_contains($rohQ, 'Beispiel') && (fileperms("$dir/personal_qm/abwesend.json") & 0777) === 0660, 'QM: weder Art noch Name');
Urlaub::loeschen($u0, $erika);
// Ebene „Team“ für den Praxiskalender der Basis: Name und Zeitraum, Urlaub oder „abwesend“, nie „krank“
PraxisherzPersonal\Kalender::$ordner = "$dir/kalender";
PraxisherzPersonal\Kalender::melden();
check(!is_file("$dir/kalender/kalender.json"), 'ohne Ordner der Basis wird kein Kalender geschrieben');
mkdir("$dir/kalender");
PraxisherzPersonal\Kalender::melden();
$rohK = (string)file_get_contents("$dir/kalender/kalender.json");
$kal = json_decode($rohK, true);
$carlaK = array_values(array_map(fn($t) => [$t['art'], $t['halb'], $t['von'], $t['bis']], array_filter($kal['team'], fn($t) => $t['login'] === 'carla')));
check($kal['format'] === 1 && $carlaK === [['abwesend', '', '2031-06-02', '2031-06-02'], ['urlaub', '', '2031-06-03', '2031-06-05'], ['urlaub', 'vm', '2031-06-10', '2031-06-10'], ['urlaub', '', '2031-06-16', '2031-06-16']],
    'Kalender: Zeiträume je Person: ' . json_encode($carlaK));
check(!str_contains($rohK, 'krank') && str_contains($rohK, 'Carla') && (fileperms("$dir/kalender/kalender.json") & 0777) === 0660 && $kal['lehr'] === [] && in_array(['name' => 'Carla Beispiel', 'login' => 'carla'], $kal['personen'], true), 'Kalender ohne „krank“, mit Namen und Personenliste, lesbar für die Basis: ' . json_encode($kal['personen']));
// Offene Anträge stehen getrennt unter „offen“ (sofort nach dem Beantragen und Zurückziehen), Tage unter der Mindestbesetzung unter „knapp“
$kalender = static fn(): array => json_decode((string)file_get_contents("$dir/kalender/kalender.json"), true);
$uo = Urlaub::beantragen($carla, ['art' => 'urlaub', 'von' => '2031-06-24', 'bis' => '2031-06-25'], ['login' => 'carla', 'name' => 'Carla Beispiel'], false);
check(array_map(fn($t) => [$t['login'], $t['art'], $t['von'], $t['bis']], $kalender()['offen']) === [['carla', 'urlaub', '2031-06-24', '2031-06-25']]
    && !in_array('2031-06-24', array_column($kalender()['team'], 'von'), true), 'Kalender: offener Antrag nur unter „offen“');
Urlaub::zurueckziehen($uo, (int)$carla['id'], ['login' => 'carla', 'name' => 'Carla Beispiel']);
check($kalender()['offen'] === [] && $kalender()['knapp'] === [], 'zurückgezogen ist nichts mehr offen; ohne Mindestbesetzung kein knapper Tag');
Speicher::einstellen('urlaub_mindest', '50'); Urlaub::vergessen(); PraxisherzPersonal\Kalender::melden();
check(in_array('2031-06-16', array_column($kalender()['knapp'], 'tag'), true) && !in_array('2031-06-17', array_column($kalender()['knapp'], 'tag'), true)
    && preg_match('/^insgesamt \d+ von 50$/D', $kalender()['knapp'][0]['text']) === 1, 'knapp nur an Tagen, an denen jemand fehlt: ' . json_encode($kalender()['knapp']));
Speicher::einstellen('urlaub_mindest', '0'); Urlaub::vergessen(); PraxisherzPersonal\Kalender::melden();
$uk = Urlaub::beantragen($carla, ['art' => 'krank', 'von' => '2031-06-04', 'bis' => '2031-06-04'], $erika, true);
$kal = json_decode((string)file_get_contents("$dir/kalender/kalender.json"), true);
check(in_array(['urlaub', '2031-06-03', '2031-06-05'], array_map(fn($t) => [$t['art'], $t['von'], $t['bis']], $kal['team']), true), 'krank im Urlaub bleibt im Kalender Urlaub');
Urlaub::loeschen($uk, $erika);
Urlaub::loeschen($u1, $erika);
check(!isset(json_decode((string)file_get_contents("$dir/dokumente_personal/abwesend.json"), true)['tage']['2031-06-04']), 'gestrichener Urlaub ist nicht mehr gemeldet');
foreach ([$u2, $u3, $u4] as $u) Urlaub::loeschen($u, $erika);
check(json_decode((string)file_get_contents("$dir/dokumente_personal/abwesend.json"), true)['tage'] === [], 'niemand abwesend');
Personal::loeschen($c);
Urlaub::$austauschDokumente = "$dir/gibt-es-nicht";
unlink("$dir/personal_telefon/abwesend.json");
Urlaub::abwesendMelden();
check(is_file("$dir/personal_telefon/abwesend.json"), 'Telefon bekommt die Meldung auch ohne das Modul Dokumente');
Urlaub::$austauschTelefon = Urlaub::$austauschQm = "$dir/gibt-es-nicht";
Zeiten::$jetzt = $vorher;
Urlaub::vergessen();

// Geschwindigkeit: Zahl der Abfragen wächst nicht mit den Tagen; das Merken innerhalb eines Aufrufs zeigt nie einen alten Stand
final class Zaehlend extends PDOStatement {
    public static int $n = 0;
    protected function __construct() {}
    public function execute(?array $params = null): bool { self::$n++; return parent::execute($params); }
}
Speicher::pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Zaehlend::class]);
$abfragen = static function (callable $f): int { Zaehlend::$n = 0; $f(); return Zaehlend::$n; };
$jetzt('2027-04-20 09:00');
$kurz = $abfragen(fn() => Konto::verlauf($anna));
$summe = array_map(fn($z) => Konto::monat($anna, $z), ['2027-03', '2027-04']);
$jetzt('2027-12-20 09:00');
$lang = $abfragen(fn() => Konto::verlauf($anna));
check($lang <= $kurz + 30, "Stundenkonto über zehn statt zwei Monate: $lang statt $kurz Abfragen");
$jetzt('2027-04-20 09:00');
foreach (Konto::verlauf($anna)['monate'] as $i => $x) check(array_diff_key($x, ['buchungen' => 1, 'stand' => 1]) === $summe[$i], "Monat $i im Verlauf gleich wie einzeln gerechnet");
$n1 = $abfragen(fn() => Zeiten::tage($anna, '2027-03-01', '2027-03-07'));
$n2 = $abfragen(fn() => Zeiten::tage($anna, '2027-03-01', '2027-03-31'));
check($n2 <= $n1 + 2, "Arbeitszeiten: Woche $n1, Monat $n2 Abfragen");
$mindest = Urlaub::einstellung('urlaub_mindest');
Speicher::einstellen('urlaub_mindest', '4');
check(Urlaub::einstellung('urlaub_mindest') === '4', 'geänderte Einstellung gilt sofort');
Speicher::einstellen('urlaub_mindest', $mindest);
check($abfragen(function (): void { for ($i = 0; $i < 50; $i++) Urlaub::einstellung('urlaub_mindest'); }) <= 1, 'Einstellung je Aufruf einmal gelesen');

// Akte löschen nimmt alles mit
Personal::loeschen($a);
check((int)Speicher::pdo()->query('SELECT (SELECT COUNT(*) FROM abwesenheiten) + (SELECT COUNT(*) FROM urlaub_jahr) + (SELECT COUNT(*) FROM konto_buchungen)')->fetchColumn() === 0, 'mit der Akte gelöscht');
echo "personal: Urlaub und Stundenkonto in Ordnung\n";
