<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Mehrere Termine in einem Zug: Wiederholen, zweiter Termin danach, alles oder nichts, Absagen „ab hier“, Verlegen, „Rückgängig“, eine SMS und ein Zettel für alle. Es wird nichts verschickt und nichts gedruckt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Anliegen, Ansicht, Belegt, Bon, Klaeren, Mehrere, MehrereAnsicht, Nachricht, Oeffnung, Rueckgaengig, Speicher, TagAnsicht, Terminarten, Termine, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'austausch/uebergabe'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch";
// Mo 25.01. geschlossen, Mo 15.02. Feiertag, Mo 08.02. nur nachmittags zu
$ereignisse = [['art' => 'urlaub', 'titel' => 'Winterurlaub', 'von' => '2027-01-25', 'bis' => '2027-01-26'], ['art' => 'urlaub', 'titel' => 'Fortbildung', 'von' => '2027-02-08', 'bis' => '2027-02-08', 'stunden' => ['10:15-12:00']]];
$feiertage = [['datum' => '2027-02-15', 'name' => 'Erfundener Feiertag'], ['datum' => '2027-12-31', 'name' => 'Silvester'], ['datum' => '2028-01-01', 'name' => 'Neujahr']];
verbinden($dir, $ereignisse, $feiertage);
Speicher::$data = "$dir/daten";
$k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678'], 'patient');
Verzeichnis::zuruecksetzen();
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$auftraege = static fn(): array => array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
$leeren = static function () use ($dir): void { foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f); };
$zahl = static fn(string $stand = 'gebucht'): int => Speicher::zahl('SELECT COUNT(*) FROM termine WHERE stand = ?', [$stand]);
$kurz = static fn(array $zeilen): array => array_map(static fn(array $z): string => trim($z['wann'] . ' ' . $z['uhr'] . ' ' . $z['grund']), $zeilen);
$alles = static function (): void { foreach (['ausfall_termine', 'telefonliste', 'ausfaelle', 'klaeren', 'nachrichten', 'rueck', 'zellen', 'kontingent', 'termin_anliegen', 'verlauf', 'vorgaenge', 'erinnerungen', 'verbund_schritte'] as $t) Speicher::tun("DELETE FROM $t"); Speicher::tun('DELETE FROM termine'); Speicher::tun('DELETE FROM verbund'); };
$pia = ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburtsdatum' => '1960-04-03'];

Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Speicher::tun("UPDATE terminarten SET dauer = 10, takt = 10 WHERE kennung = 'akut'");
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => '', 'vorbereitung' => 'Bitte nüchtern kommen.']);
Terminarten::zeitenSpeichern($k, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));
$tel = Terminarten::speichern($k, '', ['name' => 'Besprechung', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '4', 'symbol' => 'telefon', 'hinweis' => '', 'anruf' => '1']);
Terminarten::zeitenSpeichern($k, $tel, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '11-12'));
$reihe = static fn(string $tag, string $uhr, array $in = []): array => Mehrere::vorschlag($k, $in + ['art' => 'akut', 'beginn' => (string)uhr($tag, $uhr), 'weg' => 'reihe', 'abstand' => '1', 'einheit' => 'wochen', 'anzahl' => '6']);

// ---- Wiederholen: gleiche Uhrzeit, sonst die nächstgelegene, sonst der nächste offene Tag; gezählt immer vom ersten Termin
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-02-01', '10:20'), 'patient' => $pia], 'Carla Muster');
$z = $reihe('2027-01-18', '10:20');
check($kurz($z) === ['Mo 18.01. 10:20', 'Mi 27.01. 08:50 Mo 25.01. ist geschlossen', 'Mo 01.02. 10:10 10:20 ist vergeben', 'Mo 08.02. 10:00 10:20 geht nicht (Fortbildung)', 'Di 16.02. 10:20 Mo 15.02. ist geschlossen', 'Mo 22.02. 10:20'], 'Reihe: ' . json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
check(array_column($z, 'fehlt') === array_fill(0, 6, false) && $zahl() === 1, 'der Vorschlag schreibt nichts');
check($kurz($reihe('2027-01-18', '10:20', ['abstand' => '2', 'anzahl' => '3'])) === ['Mo 18.01. 10:20', 'Mo 01.02. 10:10 10:20 ist vergeben', 'Di 16.02. 10:20 Mo 15.02. ist geschlossen'], 'alle zwei Wochen');
// Tage: Wochenende ausgelassen, nie zweimal am selben Tag, nie vor dem vorigen
$z = $reihe('2027-01-14', '10:00', ['einheit' => 'tage', 'anzahl' => '4']);
check($kurz($z) === ['Do 14.01. 10:00', 'Fr 15.01. 10:00', 'Mo 18.01. 10:00 am Sa 16.01. sind keine Termine', 'Di 19.01. 10:00 So 17.01. steht schon in der Liste'], json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
// Nichts frei in dieser Woche: Zeile ohne Zeit
verbinden($dir, [['art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-01-25', 'bis' => '2027-02-05']], $feiertage);
$z = $reihe('2027-01-18', '10:20', ['anzahl' => '4']);
check($kurz($z) === ['Mo 18.01. 10:20', 'Mo 25.01. nichts frei bis So 31.01.', 'Mo 08.02. 10:20 Mo 01.02. ist geschlossen' , 'Di 16.02. 10:20 Mo 15.02. ist geschlossen'] || $z[1]['fehlt'], json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
check($z[1]['fehlt'] && $z[1]['beginn'] === 0 && $z[2]['fehlt'] && !$z[3]['fehlt'], 'ohne Zeit');
verbinden($dir, $ereignisse, $feiertage);
// Sommerzeit: dieselbe Uhrzeit an der Wand; Jahreswechsel
check($kurz($reihe('2027-03-22', '10:20', ['anzahl' => '2'])) === ['Mo 22.03. 10:20', 'Mo 29.03. 10:20'] && uhr('2027-03-29', '10:20') - uhr('2027-03-22', '10:20') === 7 * 86400 - 3600, 'Sommerzeit am 28.03.2027');
check($kurz($reihe('2027-12-17', '10:20', ['anzahl' => '4'])) === ['Fr 17.12. 10:20', 'Fr 24.12. 10:20', 'Mo 03.01. 10:20 Fr 31.12. ist geschlossen', 'Fr 07.01. 10:20'], 'Jahreswechsel: ' . json_encode($kurz($reihe('2027-12-17', '10:20', ['anzahl' => '4'])), JSON_UNESCAPED_UNICODE));
// Grenzen
foreach ([[['anzahl' => '1'], '2 bis 20'], [['anzahl' => '21'], '2 bis 20'], [['abstand' => '0'], '1 bis 12'], [['abstand' => '13'], '1 bis 12'], [['einheit' => 'jahre'], 'Tage, Wochen oder Monate'], [['abstand' => '12', 'anzahl' => '6'], 'ein Jahr'], [['beginn' => (string)uhr('2027-02-01', '10:20')], 'freie Zeit'], [['beginn' => '0'], 'freie Zeit'], [['weg' => 'x'], 'Wiederholen'], [['art' => 'gibtesnicht'], 'Terminart']] as [$in, $soll])
    check(str_contains($m = scheitert(static fn() => $reihe('2027-01-18', '10:20', $in), InvalidArgumentException::class, $soll), $soll), "$soll: $m");
check(Mehrere::vorschlag($k, []) === [], 'leere Anfrage');

// Höchstzahl 3 am Tag: Die Zeilen der Reihe zählen mit
Terminarten::zeitenSpeichern($k, 'akut', ['mo' => '10-11']);
Speicher::tun("UPDATE terminarten SET max_woche = 1 WHERE kennung = 'akut'");
$z = $reihe('2027-01-18', '10:20', ['einheit' => 'tage', 'anzahl' => '3']);
check($z[1]['fehlt'] === false && $kurz($z)[1] === 'Mo 01.03. 10:20' || $z[1]['fehlt'], 'eine in der Woche: ' . json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
Speicher::tun("UPDATE terminarten SET max_woche = NULL, max_tag = 3 WHERE kennung = 'akut'");
$b = static fn(string $u): string => (string)uhr('2027-01-18', $u);
$z = Mehrere::vorschlag($k, ['art' => 'akut', 'weg' => 'liste', 'mehr' => [$b('10:00'), $b('10:10'), $b('10:20'), $b('10:30')], 'mehr_art' => array_fill(0, 4, 'akut')]);
check(array_column($z, 'fehlt') === [false, false, false, true], 'Höchstzahl 3 am Tag, die Zeilen zählen mit: ' . json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
Speicher::tun("UPDATE terminarten SET max_tag = NULL WHERE kennung = 'akut'");
// Höchstzahl im Zeitraum
Terminarten::zeitenSpeichern($k, 'akut', WOCHE, 2);
$z = Mehrere::vorschlag($k, ['art' => 'akut', 'weg' => 'liste', 'mehr' => [$b('10:00'), $b('10:10'), $b('10:20')], 'mehr_art' => array_fill(0, 3, 'akut')]);
check($kurz($z)[2] === 'Di 19.01. 10:20 am Mo 18.01. ist nichts frei', 'Höchstzahl im Zeitraum: ' . json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ---- „andere Zeit“: dieser Tag und drei davor und danach, nach dem ersten Termin, ohne die übrigen Zeilen
$liste = ['art' => 'akut', 'mehr' => [(string)uhr('2027-01-18', '10:20'), (string)uhr('2027-01-20', '08:00'), (string)uhr('2027-01-22', '10:20')], 'mehr_art' => array_fill(0, 3, 'akut')];
$t = Mehrere::vorschlag($k, ['weg' => 'um', 'zeile' => '1'] + $liste);
check(array_column($t, 'wann') === ['Mo 18.01.', 'Di 19.01.', 'Mi 20.01.', 'Do 21.01.', 'Fr 22.01.'], json_encode(array_column($t, 'wann')));
check(array_column($t[0]['zeiten'], 'uhr') === ['10:30', '10:40', '10:50'] && !in_array('08:00', array_column($t[2]['zeiten'], 'uhr'), true) && !in_array('10:20', array_column($t[4]['zeiten'], 'uhr'), true), 'nur freie Zeiten nach dem ersten Termin: ' . json_encode($t));
scheitert(static fn() => Mehrere::vorschlag($k, ['weg' => 'um', 'zeile' => '0'] + $liste), InvalidArgumentException::class, 'der erste steht oben');

// ---- Zweiter Termin danach: Einstellung und Vorschlag
$folge = static fn(array $in): array => $tun($in + ['aktion' => 'folge-speichern', 'art' => $blut, 'mehr' => 'zweiter', 'folge' => $tel, 'mindestens' => '3', 'einheit' => 'werktage']);
check(Mehrere::folge($blut) === null && MehrereAnsicht::zweiterWert((array)Terminarten::eine($blut)) === 'nein', 'Vorgabe: keiner');
check($folge([])[1] === '/einstellungen?art=' . $blut . '&mehr=zweiter#zweiter' && Mehrere::folge($blut) === ['folge' => $tel, 'name' => 'Besprechung', 'mindestens' => 3, 'einheit' => 'werktage'] && MehrereAnsicht::zweiterWert((array)Terminarten::eine($blut)) === 'Besprechung', 'gespeichert');
foreach ([['folge' => $blut], ['folge' => 'gibtesnicht'], ['mindestens' => '0'], ['mindestens' => '91'], ['einheit' => 'wochen'], ['art' => 'gibtesnicht']] as $in) scheitert(static fn() => $folge($in), InvalidArgumentException::class, 'Einstellung: ' . json_encode($in));
$folge(['mindestens' => '4', 'einheit' => 'tage']); check(Speicher::zahl('SELECT COUNT(*) FROM folgearten') === 1 && Mehrere::folge($blut)['einheit'] === 'tage', 'höchstens eine Folge je Terminart');
$folge(['folge' => '', 'mindestens' => '']); check(Mehrere::folge($blut) === null, 'wieder keiner');
$folge([]);
check(MehrereAnsicht::beispiel((array)Terminarten::eine($blut), ['folge' => $tel, 'mindestens' => '3', 'einheit' => 'werktage']) === '<p>Beispiel: Blutabnahme am Mo 18.01., Besprechung frühestens am <strong>Do 21.01.</strong></p>', MehrereAnsicht::beispiel((array)Terminarten::eine($blut), ['folge' => $tel, 'mindestens' => '3', 'einheit' => 'werktage']));
// Werktage = Tage, an denen die Praxis offen ist: Wochenende, Urlaub und Feiertag zählen nicht
$paket = Oeffnung::paket($k);
check(Mehrere::fruehestens($paket, '2027-01-22', 1, 'werktage') === '2027-01-27' && Mehrere::fruehestens($paket, '2027-01-22', 1, 'tage') === '2027-01-23' && Mehrere::fruehestens($paket, '2027-02-12', 2, 'werktage') === '2027-02-17', 'Werktage');
check(Mehrere::fruehestens([], '2027-01-22', 1, 'werktage') === '2027-01-25', 'ohne Öffnungszeiten Montag bis Freitag');
$danach = static fn(string $tag, string $uhr, array $in = []): array => Mehrere::vorschlag($k, $in + ['art' => $blut, 'beginn' => (string)uhr($tag, $uhr), 'weg' => 'folge', 'folge' => $tel, 'mindestens' => '3', 'einheit' => 'werktage']);
$z = $danach('2027-01-18', '09:00');
check($kurz($z) === ['Mo 18.01. 09:00', 'Do 21.01. 11:00'] && $z[1]['anruf'] && $z[1]['name'] === 'Besprechung' && !$z[0]['anruf'], json_encode($z, JSON_UNESCAPED_UNICODE));
check($kurz($danach('2027-01-20', '09:00'))[1] === 'Mi 27.01. 11:00', 'über den Urlaub hinweg: ' . $kurz($danach('2027-01-20', '09:00'))[1]);
Terminarten::zeitenSpeichern($k, $tel, []);
scheitert(static fn() => $danach('2027-01-18', '09:00'), InvalidArgumentException::class, 'ohne Terminzeiten');
Terminarten::zeitenSpeichern($k, $tel, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '11-12'));

// ---- Wortlaut: eine SMS, höchstens 160 Zeichen, auch am längsten Tag
$x = static fn(string $tag, string $uhr, bool $anruf = false): array => ['beginn' => uhr($tag, $uhr), 'anruf' => $anruf];
$a = $x('2027-09-12', '10:20'); $c = $x('2027-09-15', '09:00');
foreach ([[Mehrere::smsText($k, [$a, $c], false), 'Guten Tag, Ihre Termine sind am 12. September um 10:20 Uhr und am 15. September um 09:00 Uhr. Ihre Praxis Dr. Beispiel', 118],
    [Mehrere::smsText($k, [$a, $x('2027-09-15', '09:00', true)], true), 'Guten Tag, Ihr Termin ist am 12. September um 10:20 Uhr. Wir rufen Sie am 15. September ab 09:00 Uhr an. Ihre Praxis Dr. Beispiel', 129],
    [Mehrere::smsText($k, [$x('2027-09-12', '10:20', true), $c], true), 'Guten Tag, wir rufen Sie am 12. September ab 10:20 Uhr an. Ihr Termin ist am 15. September um 09:00 Uhr. Ihre Praxis Dr. Beispiel', 129],
    [Mehrere::smsText($k, [$x('2027-09-12', '10:20', true), $x('2027-09-15', '09:00', true)], false), 'Guten Tag, wir rufen Sie am 12. September ab 10:20 Uhr und am 15. September ab 09:00 Uhr an. Ihre Praxis Dr. Beispiel', 117],
    [Mehrere::smsText($k, array_fill(0, 6, $x('2027-01-18', '10:20')), false), 'Guten Tag, Ihre 6 Termine stehen fest. Der erste ist am Montag, 18. Januar um 10:20 Uhr. Ihre Praxis Dr. Beispiel', 0],
    [Mehrere::smsText($k, array_fill(0, 6, $x('2027-01-18', '10:20')), true), 'Guten Tag, Ihre 6 Termine stehen fest. Der erste ist am Montag, 18. Januar um 10:20 Uhr. Alle Termine stehen auf Ihrem Zettel. Ihre Praxis Dr. Beispiel', 0],
    [Mehrere::absageText($k, array_fill(0, 4, $x('2027-01-25', '10:20'))), 'Guten Tag, Ihre 4 Termine ab Montag, 25. Januar entfallen leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', 0],
    [Mehrere::absageText($k, [$a, $c]), 'Guten Tag, Ihre Termine am 12. September um 10:20 Uhr und am 15. September um 09:00 Uhr entfallen leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', 0]] as [$ist, $soll, $n]) check($ist === $soll && mb_strlen($ist) <= 160 && ($n === 0 || mb_strlen($ist) === $n), mb_strlen($ist) . ' ' . $ist);
check(mb_strlen(Mehrere::smsText($k, array_fill(0, 20, $x('2027-09-16', '10:20')), true)) <= 160, 'längster Tag, 20 Termine: ' . mb_strlen(Mehrere::smsText($k, array_fill(0, 20, $x('2027-09-16', '10:20')), true)));

// ---- Vergeben: alle in einem Schritt, eine SMS am ersten
$alles(); $leeren();
$z = $reihe('2027-01-18', '10:20', ['anzahl' => '4']);
$in = static fn(array $zeilen, array $mehr = []): array => $mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)$zeilen[0]['beginn'], 'patient' => MAX, 'handy' => '0171 2345678', 'sms' => '1', 'kennung' => bin2hex(random_bytes(16)), 'von_seite' => 'vergeben',
    'mehr' => array_map('strval', array_column($zeilen, 'beginn')), 'mehr_art' => array_column($zeilen, 'art'), 'mehr_weg' => 'reihe:wochen:1:4', 'anlass' => 'Verband', 'rezept' => '1', 'anliegen' => [], 'einschieben' => '1'];
$f = $in($z);
$e = $tun($f);
check(str_starts_with($e[0], 'Termine vergeben.') && $zahl() === 4 && str_starts_with($e[1], '/?tag=2027-01-18&id='), implode(' ', $e));
$ids = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM termine ORDER BY beginn'), 'id'));
$t = array_map(static fn(int $i): array => Termine::eins($k, $i), $ids);
check(array_column($t, 'verbund_nr') === [1, 2, 3, 4] && count(array_unique(array_column($t, 'verbund'))) === 1 && $t[0]['verbund'] > 0 && !array_filter(array_column($t, 'eingeschoben')), 'gehören zusammen, nie eingeschoben');
check(array_column($t, 'anlass') === array_fill(0, 4, 'Verband') && array_column($t, 'rezept') === [true, false, false, false], 'Anlass an allen, Rezept nur einmal');
check(Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 1 && count($auftraege()) === 1 && $auftraege()[0]['text'] === 'Guten Tag, Ihre 4 Termine stehen fest. Der erste ist am Montag, 18. Januar um 10:20 Uhr. Ihre Praxis Dr. Beispiel', json_encode($auftraege()));
check($t[0]['sms'] !== null && $t[1]['sms'] === null && Mehrere::smsTermin($t[1]) === ['tag' => '2027-01-18', 'stand' => 'wartet'] && Mehrere::smsTermin($t[0]) === null && $t[0]['link'] === '', 'die SMS hängt am ersten, ohne Link');
$h = TagAnsicht::seite($k, $t[1]['tag']);
check(str_contains($h, '2 von 4') && str_contains($h, 'in der SMS zu Mo 18.01.') && str_contains($h, 'Alle 4 Termine zeigen') && str_contains($h, 'ab hier alle 3') && str_contains($h, 'data-kal-abhier="Alle 3 absagen?"'), 'Tagesliste');
// Doppelklick: dieselben Termine
check($tun($f)[0] === 'Diese Termine stehen schon in der Liste.' && $zahl() === 4 && Speicher::zahl('SELECT COUNT(*) FROM verbund') === 1, 'Doppelklick');
// Mit „Zurück“ eine andere Liste zur selben Kennung: nichts
$y = $f; $y['mehr'][3] = (string)uhr('2027-03-01', '10:00');
check(str_contains(scheitert(static fn() => $tun($y), InvalidArgumentException::class, 'halb schon da'), 'Es wurde nichts vergeben') && $zahl() === 4, 'halb schon da');

// „Rückgängig“: alles oder nichts, mit der SMS
$r = Rueckgaengig::offen($k, 'carla');
check($r !== null && $r['text'] === 'Termine vergeben. Die SMS wird gleich verschickt.', json_encode($r, JSON_UNESCAPED_UNICODE));
check(str_starts_with($tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']])[0], 'Zurückgenommen. Die 4 Zeiten sind wieder frei.') && $zahl() === 0 && !$auftraege() && Speicher::zahl('SELECT COUNT(*) FROM zellen') === 0, 'zurückgenommen');
$tun($f = $in($z)); $r = Rueckgaengig::offen($k, 'carla');
$leeren();                                                                                             // die SMS ist schon hinaus
check(str_contains(scheitert(static fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]), InvalidArgumentException::class, 'zu spät'), 'schon verschickt') && $zahl() === 4, 'SMS schon hinaus: alles bleibt');

// Eine Zeit wurde inzwischen vergeben: nichts, und die Liste steht mit neuem Vorschlag wieder da
$alles(); $leeren();
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => $z[2]['beginn'], 'patient' => $pia], 'Carla Muster');
$f = $in($z);
try { $tun($f); check(false, 'hätte scheitern müssen'); }
catch (Belegt $b) {
    check($b->getMessage() === 'Mo 01.02., 10:20 ist gerade vergeben worden. Es wurde noch nichts eingetragen.', $b->getMessage());
    $wo = Aktionen::zurueck($f, $b);
    check(str_starts_with($wo, '/vergeben?art=akut&mehr=' . implode(',', array_column($z, 'beginn')) . '&mehr_art=akut,akut,akut,akut&mehr_weg=reihe:wochen:1:4&beginn=') && !str_contains($wo, 'trotz') && !preg_match('/Muster|4711|2345678/', $wo), $wo);
}
check($zahl() === 1 && Speicher::zahl('SELECT COUNT(*) FROM verbund') === 0 && !$auftraege(), 'nichts vergeben');
check($kurz(Mehrere::vorschlag($k, ['art' => 'akut', 'weg' => 'liste', 'mehr' => $f['mehr'], 'mehr_art' => $f['mehr_art']])) === ['Mo 18.01. 10:20', 'Mi 27.01. 08:50', 'Mo 01.02. 10:10 10:20 ist vergeben', 'Mo 08.02. 10:00'], 'neuer Vorschlag nur für diese Zeile');
// Eine Zeile ohne Zeit, keine Zeile, eine einzige
check(str_contains(scheitert(static fn() => $tun(['mehr' => ['0', (string)$z[0]['beginn']]] + $in($z)), InvalidArgumentException::class, 'ohne Zeit'), 'nichts vergeben'), 'ohne Zeit');
scheitert(static fn() => $tun(['mehr' => []] + $in($z)), InvalidArgumentException::class, 'leer');
scheitert(static fn() => $tun(['mehr' => array_fill(0, 21, '1')] + $in($z)), InvalidArgumentException::class, 'zu viele');
$e = $tun(['mehr' => [(string)$z[0]['beginn']], 'mehr_art' => ['akut']] + $in($z));
check(str_starts_with($e[0], 'Termin vergeben.') && Speicher::zahl('SELECT COUNT(*) FROM verbund') === 0, 'eine Zeile: ein gewöhnlicher Termin');

// ---- Absagen: nur dieser oder ab hier alle
$alles(); $leeren();
$tun($in($z)); $ids = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM termine ORDER BY beginn'), 'id')); $leeren();
Speicher::tun("UPDATE nachrichten SET stand = 'gesendet'");
$tun(['aktion' => 'absagen', 'id' => (string)$ids[0], 'ab_hier' => '0']);
check($zahl() === 3 && $zahl('abgesagt') === 1 && str_contains(TagAnsicht::seite($k, Termine::eins($k, $ids[1])['tag']), '1 von 3'), 'nur dieser');
$e = $tun(['aktion' => 'absagen', 'id' => (string)$ids[1], 'ab_hier' => '1', 'von' => 'praxis', 'fassung' => (string)Termine::eins($k, $ids[1])['fassung']]);
check(str_starts_with($e[0], 'Termine abgesagt. 3 Termine ab Mi 27.01. entfallen, eine SMS geht hinaus.') && $zahl() === 0, $e[0]);
check(count($auftraege()) === 1 && $auftraege()[0]['text'] === 'Guten Tag, Ihre 3 Termine ab Mittwoch, 27. Januar entfallen leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', json_encode($auftraege(), JSON_UNESCAPED_UNICODE));
$h = TagAnsicht::seite($k, Termine::eins($k, $ids[2])['tag'], $ids[2]);
check(str_contains($h, 'Absage in der SMS zu Mi 27.01.') && !str_contains($h, 'Absage ohne SMS'), 'die anderen nennen die SMS');
$r = Rueckgaengig::offen($k, 'carla');
check($r !== null && $r['text'] === 'Termine abgesagt.', json_encode($r, JSON_UNESCAPED_UNICODE));
check($tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']])[0] === '3 Termine wieder eingetragen.' && $zahl() === 3 && !$auftraege(), 'Absage zurückgenommen');
// Zu spät: alles bleibt abgesagt
$tun(['aktion' => 'absagen', 'id' => (string)$ids[1], 'ab_hier' => '1', 'von' => 'praxis']); $leeren(); $r = Rueckgaengig::offen($k, 'carla');
scheitert(static fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]), InvalidArgumentException::class, 'SMS schon hinaus');
check($zahl() === 0, 'kein Termin halb zurückgeholt');
// Sagt der Patient ab: nur bestätigen
$alles(); $leeren(); $tun($in($z)); $ids = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM termine ORDER BY beginn'), 'id')); $leeren(); Speicher::tun("UPDATE nachrichten SET stand = 'gesendet'");
$tun(['aktion' => 'absagen', 'id' => (string)$ids[1], 'ab_hier' => '1', 'von' => 'patient', 'sms' => '1']);
check(count($auftraege()) === 1 && $auftraege()[0]['text'] === 'Guten Tag, Ihre 3 Termine ab Mittwoch, 27. Januar sind abgesagt. Ihre Praxis Dr. Beispiel' && !Speicher::zahl('SELECT COUNT(*) FROM telefonliste'), json_encode($auftraege(), JSON_UNESCAPED_UNICODE));
// „ab hier“, obwohl es keine weiteren mehr gibt: gewöhnliche Absage; veraltete Anzeige: nichts
$alles(); $e = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => $z[0]['beginn'], 'patient' => MAX], 'Carla Muster');
check(str_starts_with($tun(['aktion' => 'absagen', 'id' => (string)$e['id'], 'ab_hier' => '1'])[0], 'Termin abgesagt.'), 'nur noch einer');
$alles(); $tun($in($z)); $ids = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM termine ORDER BY beginn'), 'id'));
scheitert(static fn() => $tun(['aktion' => 'absagen', 'id' => (string)$ids[1], 'ab_hier' => '1', 'fassung' => '99']), InvalidArgumentException::class, 'inzwischen geändert');
check($zahl() === 4, 'nichts abgesagt');

// ---- Zweiter Termin: Vergeben mit Telefontermin, Verlegen, Abstand, Klärfall
$alles(); $leeren();
$z = $danach('2027-01-18', '09:00');
$f = ['terminart' => $blut, 'mehr_weg' => "folge:$tel:werktage:3", 'anliegen' => []] + $in($z);
check(str_contains(scheitert(static fn() => $tun(['patient' => $pia, 'handy' => ''] + $f), InvalidArgumentException::class, 'Nummer fehlt'), 'Nummer eintragen') && $zahl() === 0, 'ohne Nummer für den Anruf: nichts');
$tun(['rueckruf' => '030 1234567'] + $f);
[$eins, $zwei] = array_map(static fn(array $x): array => Termine::eins($k, (int)$x['id']), Speicher::zeilen('SELECT id FROM termine ORDER BY beginn'));
check($zwei['rueckruf'] === '0301234567' && $eins['rueckruf'] === '' && $zwei['anruf'], 'Nummer nur am Telefontermin');
check($auftraege()[0]['text'] === 'Guten Tag, Ihr Termin ist am 18. Januar um 09:00 Uhr. Wir rufen Sie am 21. Januar ab 11:00 Uhr an. Ihre Praxis Dr. Beispiel', $auftraege()[0]['text']);
check((array)Speicher::zeile('SELECT nr, mindestens, einheit FROM verbund_schritte') === ['nr' => 2, 'mindestens' => 3, 'einheit' => 'werktage'] && Mehrere::hinweise($eins['id']) === [], 'Abstand gemerkt');
check(str_contains(TagAnsicht::seite($k, '2027-01-18'), 'Beide Termine zeigen') && str_contains(TagAnsicht::seite($k, '2027-01-18'), '>beide</label>'), 'zwei: „beide“');
$e = $tun(['aktion' => 'verlegen', 'id' => (string)$eins['id'], 'beginn' => (string)uhr('2027-01-19', '09:00')]);
check(str_contains($e[0], 'Bis „Besprechung“ sind es nur noch 2 Werktage (gewünscht 3).'), $e[0]);
$neu = (int)Speicher::zeile("SELECT id FROM termine WHERE stand = 'gebucht' ORDER BY beginn")['id'];
check(Termine::eins($k, $neu)['verbund'] === $zwei['verbund'] && Termine::eins($k, $eins['id'])['verbund'] === 0 && count(Mehrere::alle($zwei['verbund'])) === 2 && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'wartet'") === 1, 'zieht um; die gemeinsame SMS bleibt');
check(Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE grund = 'abstand'") === 0, 'beim Team kein Klärfall');
$r = Rueckgaengig::offen($k, 'carla'); $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]);
check(Termine::eins($k, $eins['id'])['verbund'] === $zwei['verbund'] && Termine::eins($k, $eins['id'])['stand'] === 'gebucht' && Mehrere::hinweise($eins['id']) === [], 'Verlegen zurückgenommen');
// Verschiebt der Patient selbst zu nah heran, steht es unter „Bitte klären“
$zeile = static fn(int $id): array => (array)Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
$am = Speicher::schreiben(static fn() => Termine::verschiebenPerLink($k, $zeile($eins['id']), null, uhr('2027-01-20', '09:00'), bin2hex(random_bytes(16))));
$faelle = array_values(array_filter(Klaeren::offen(), static fn(array $x): bool => $x['grund'] === 'abstand'));
check(count($faelle) === 1 && $faelle[0]['termin'] === $am && Klaeren::text($faelle[0]) === 'hat online eine andere Zeit gewählt. Bis „Besprechung“ ist es nur noch 1 Werktag (gewünscht 3).', json_encode($faelle, JSON_UNESCAPED_UNICODE));
check(preg_match('~hat online eine andere Zeit gewählt\. Bis „Besprechung“.*?/verlegen\?id=' . $am . '~s', TagAnsicht::seite($k, '2027-01-12')) === 1, 'mit dem Knopf „Verlegen“');
// Der andere Termin wird verlegt, der Abstand passt wieder: erledigt; zurückgenommen: wieder da
$tun(['aktion' => 'verlegen', 'id' => (string)$zwei['id'], 'beginn' => (string)uhr('2027-01-29', '11:00')]);
$offen = static fn(): int => count(array_filter(Klaeren::offen(), static fn(array $x): bool => $x['grund'] === 'abstand'));
check($offen() === 0, 'Abstand passt: erledigt');
$r = Rueckgaengig::offen($k, 'carla'); $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]);
check(Mehrere::hinweise($am) !== [] && $offen() === 1, 'zurückgenommen: steht wieder da');
// Davor statt danach
$t = Termine::verlegen($k, $zwei['id'], ['beginn' => uhr('2027-01-19', '11:00')], 'Carla Muster');
check($t['hinweise'] === ['„Besprechung“ liegt jetzt vor „Blutabnahme“.'], json_encode($t['hinweise'], JSON_UNESCAPED_UNICODE));

// Handynummer geändert: Die gemeinsame SMS an die alte wird angehalten
$alles(); $leeren(); $z = $reihe('2027-01-18', '10:20', ['anzahl' => '3']); $tun($in($z));
$id = Speicher::zahl('SELECT id FROM termine ORDER BY beginn LIMIT 1');
$tun(['aktion' => 'angaben', 'id' => (string)$id, 'handy' => '0151 00000001', 'anlass' => '']);
check(!$auftraege() && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'zurueck'") === 1, 'SMS an die alte Nummer angehalten');

// ---- Aus dem Telefon über „Andere Zeit“: Der Patient steht fest, das Anliegen hängt am ersten Termin
$gib = static function (string $vorgang) use ($dir, $k): string {
    $code = bin2hex(random_bytes(16)); $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $d = ['zeit' => time(), 'login' => 'carla', 'vorgang' => $vorgang, 'kennung' => bin2hex(random_bytes(16)), 'fuer' => 'verschluesselt', 'patient' => MAX, 'handy' => '+491712345678', 'weg' => 'sms', 'stimmt' => false, 'anlass' => 'Verband', 'rezept' => false, 'au' => false];
    file_put_contents("$dir/austausch/uebergabe/" . Anliegen::name($code) . '.json', json_encode(['v' => 1, 'daten' => base64_encode($n . sodium_crypto_secretbox((string)json_encode($d), $n, Anliegen::schluessel($code)))]));
    return Anliegen::merken($k, $code, 'carla');
};
$alles(); $leeren();
$f = $in($reihe('2027-01-18', '10:20', ['anzahl' => '3']), ['vorgang' => $gib('20270112_085500_ab'), 'patient' => []]);
$e = $tun($f);
$ids = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' ORDER BY beginn"), 'id'));
check(str_starts_with($e[0], 'Termine vergeben.') && count($ids) === 3 && array_map([Anliegen::class, 'zumTermin'], $ids) === ['20270112_085500_ab', '', ''] && Termine::eins($k, $ids[2])['name'] === 'Mustermann, Max', implode(' ', $e));
$stand = static fn(): string => Anliegen::abgleichen($k) < 0 ? "" : (string)(json_decode((string)@file_get_contents("$dir/austausch/termine/20270112_085500_ab.json"), true)['stand'] ?? '');
check($stand() === 'gebucht' && count($auftraege()) === 1, 'das Telefon erfährt vom ersten Termin');
$r = Rueckgaengig::offen($k, 'carla'); $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]);
check($stand() === 'zurueck' && $zahl() === 0 && !$auftraege(), 'zurückgenommen, auch im Telefon');
check(str_contains(scheitert(static fn() => $tun(['vorgang' => str_repeat('a', 32)] + $f), InvalidArgumentException::class, 'Angaben fehlen'), 'Angaben aus dem Telefon') && $zahl() === 0, 'ohne Angaben aus dem Telefon: nichts');

// ---- Abstand in Monaten: derselbe Tag, am Monatsende der letzte
$alles();
check(array_column($reihe('2027-01-18', '10:20', ['einheit' => 'monate', 'abstand' => '3', 'anzahl' => '4']), 'tag') === ['2027-01-18', '2027-04-19', '2027-07-19', '2027-10-18'], 'alle drei Monate: ' . json_encode(array_column($reihe('2027-01-18', '10:20', ['einheit' => 'monate', 'abstand' => '3', 'anzahl' => '4']), 'tag')));
check(array_column($reihe('2027-01-29', '10:20', ['einheit' => 'monate', 'abstand' => '1', 'anzahl' => '3']), 'tag') === ['2027-01-29', '2027-03-01', '2027-03-29'], 'Monatsende und Wochenende: ' . json_encode(array_column($reihe('2027-01-29', '10:20', ['einheit' => 'monate', 'anzahl' => '3']), 'tag')));
check(!$reihe('2027-01-18', '10:20', ['einheit' => 'monate', 'abstand' => '12', 'anzahl' => '2'])[1]['fehlt'] && Mehrere::weg('reihe:monate:3:4') !== '', 'in einem Jahr');
check(str_contains(scheitert(static fn() => $reihe('2027-01-18', '10:20', ['einheit' => 'monate', 'abstand' => '6', 'anzahl' => '4']), InvalidArgumentException::class, 'zu weit'), 'ein Jahr'), 'höchstens ein Jahr voraus');

// ---- Ganze Reihe verlegen: alle rücken gleich weit, der erste genau auf die gewählte Zeit, alle oder keiner
$wann = static fn(): array => array_map(static fn(array $z): string => Zeit::kurz((string)$z['tag']) . ' ' . Zeit::uhrVon((int)$z['beginn']), Speicher::zeilen("SELECT tag, beginn FROM termine WHERE stand = 'gebucht' AND verbund IS NOT NULL ORDER BY beginn"));
$vier = static function () use ($tun, $reihe, $blut): array {
    $z = $reihe('2027-02-23', '10:20', ['anzahl' => '4']);
    $tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 'handy' => '0171 2345678', 'mehr' => array_map('strval', array_column($z, 'beginn')), 'mehr_weg' => 'reihe:wochen:1:4', 'kennung' => bin2hex(random_bytes(16))]);
    return array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND verbund IS NOT NULL ORDER BY beginn"), 'id'));
};
$ids = $vier(); $vorher = $wann();
check($vorher === ['Di 23.02. 10:20', 'Di 02.03. 10:20', 'Di 09.03. 10:20', 'Di 16.03. 10:20'], json_encode($vorher));
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-03-18', '10:20'), 'patient' => $pia], 'Carla Muster');
$leeren();
$e = $tun(['aktion' => 'verlegen', 'id' => (string)$ids[1], 'beginn' => (string)uhr('2027-03-11', '10:20'), 'ab_hier' => '1', 'sms' => '1']);
check(str_starts_with($e[0], 'Termine verlegt. 3 Termine ab Do 11.03.') && str_contains($e[0], 'Do 18.03., 10:10 (10:20 ist vergeben)'), $e[0]);
check($wann() === ['Di 23.02. 10:20', 'Do 11.03. 10:20', 'Do 18.03. 10:10', 'Do 25.03. 10:20'] && $zahl('verlegt') === 3, 'ab hier alle um neun Tage: ' . json_encode($wann()));
check(count($auftraege()) === 1 && str_contains((string)json_encode($auftraege(), JSON_UNESCAPED_UNICODE), 'Ihre 3 Termine sind verlegt. Der erste ist jetzt am Donnerstag, 11. März um 10:20 Uhr.'), 'eine SMS für alle: ' . json_encode($auftraege(), JSON_UNESCAPED_UNICODE));
$r = Rueckgaengig::offen($k, 'carla');
check($r !== null && str_starts_with($r['text'], 'Termine verlegt'), 'Rückgängig steht da');
check(str_starts_with($tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']])[0], 'Zurückgenommen.') && $wann() === $vorher && $zahl('verlegt') === 0 && !$auftraege() && Speicher::zahl('SELECT COUNT(DISTINCT verbund) FROM termine WHERE verbund IS NOT NULL') === 1, 'zurück: ' . json_encode($wann()));
// Um genau eine Woche: jeder auf den Platz des nächsten; nach vorn ebenso
$tun(['aktion' => 'verlegen', 'id' => (string)$ids[0], 'beginn' => (string)uhr('2027-03-02', '10:20'), 'ab_hier' => '1']);
check($wann() === ['Di 02.03. 10:20', 'Di 09.03. 10:20', 'Di 16.03. 10:20', 'Di 23.03. 10:20'], 'eine Woche später: ' . json_encode($wann()));
$ids = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND verbund IS NOT NULL ORDER BY beginn"), 'id'));
check(substr_count(MehrereAnsicht::verlegen((array)Termine::eins($k, $ids[1])), 'ab hier alle 3') === 1 && MehrereAnsicht::verlegen((array)Termine::eins($k, $ids[3])) === '', 'Wahl auf der Seite „Verlegen“');
$tun(['aktion' => 'verlegen', 'id' => (string)$ids[0], 'beginn' => (string)uhr('2027-02-23', '10:20'), 'ab_hier' => '1']);
check($wann() === $vorher, 'eine Woche früher: ' . json_encode($wann()));
// Ist für einen nichts frei, bleibt alles
$ids = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND verbund IS NOT NULL ORDER BY beginn"), 'id'));
verbinden($dir, [['art' => 'urlaub', 'titel' => 'Osterurlaub', 'von' => '2027-03-17', 'bis' => '2027-04-02']], $feiertage);
check(str_contains(scheitert(static fn() => $tun(['aktion' => 'verlegen', 'id' => (string)$ids[0], 'beginn' => (string)uhr('2027-02-24', '08:30'), 'ab_hier' => '1']), InvalidArgumentException::class, 'nichts frei'), 'Es wurde nichts verlegt') && $wann() === $vorher, 'alle oder keiner');
verbinden($dir, $ereignisse, $feiertage);
$alles(); $leeren();

// ---- Zettel: einer für alle, ohne Name, Terminart und Anlass
$lesbar = static fn(string $d): string => (string)mb_convert_encoding((string)preg_replace('/\x1b[\x40\x74\x61\x45\x64].?|\x1d\x21.|\x1d\x56..|[\x00-\x09\x0b-\x1f]/s', '', $d), 'UTF-8', 'CP850');
$t = [['tag' => '2027-01-18', 'uhr' => '09:00', 'terminart' => $blut, 'anruf' => false], ['tag' => '2027-01-21', 'uhr' => '11:00', 'terminart' => $tel, 'anruf' => true]];
foreach ([58 => ["Mo 18.01.2027  09:00 Uhr\n", "Do 21.01.2027\nab 11:00 Uhr, wir rufen an\n"], 80 => ["Mo 18.01.2027  09:00 Uhr\n", "Do 21.01.2027  ab 11:00 Uhr, wir rufen an\n"]] as $breite => $soll) {
    $d = $lesbar(Bon::datenMehrere($t, 'Praxis Dr. Beispiel', '030 1234567', $breite, [$blut => 'Bitte nüchtern kommen.']));
    foreach (['Praxis Dr. Beispiel', 'Ihre Termine', 'Bitte beachten am Mo 18.01.:', 'Tel. 030 1234567', ...$soll] as $s) check(str_contains($d, $s), "$breite mm: $s in $d");
    check(!preg_match('/Blutabnahme|Besprechung|Mustermann/', $d) && max(array_map('mb_strlen', explode("\n", $d))) <= ($breite === 80 ? 48 : 32), "$breite mm: " . $d);
}
check(str_contains($lesbar(Bon::datenMehrere([$t[0], ['tag' => '2027-01-25'] + $t[0]], '', '', 58, [$blut => 'nüchtern'])), 'Bitte beachten: nüchtern'), 'dieselbe Terminart: ohne Tag');

// ---- „Termin davor“: Die gewählte Zeit ist der spätere Termin; Werktage im Abstand, die Mitte zuerst, nie vor heute oder dem Quartal
$alles(); $leeren(); verbinden($dir, $ereignisse, $feiertage);
$davor = static fn(string $tag, string $uhr, string $von = '5', string $bis = '9', array $in = []): array => Mehrere::vorschlag($k, $in + ['art' => $tel, 'beginn' => (string)uhr($tag, $uhr), 'weg' => 'davor', 'davor' => $blut, 'von' => $von, 'bis' => $bis]);
$z = $davor('2027-02-04', '11:00'); check($kurz($z) === ['Do 28.01. 08:00', 'Do 04.02. 11:00'] && array_column($z, 'art') === [$blut, $tel], 'davor: ' . json_encode($kurz($z), JSON_UNESCAPED_UNICODE));
check($kurz($davor('2027-01-29', '11:00', '3', '4')) === ['Fr 22.01. 08:00 7 Tage vorher, gewünscht 3 bis 4 Tage', 'Fr 29.01. 11:00'], 'dort geschlossen: 3 bis 14 Tage davor, mit Grund: ' . json_encode($kurz($davor('2027-01-29', '11:00', '3', '4')), JSON_UNESCAPED_UNICODE));
$z = $davor('2027-01-13', '11:00'); check($z[0]['fehlt'] === true && str_contains($z[0]['grund'], 'Bitte weglassen') && !$z[1]['fehlt'], 'nichts vor heute: ' . json_encode($z[0], JSON_UNESCAPED_UNICODE));
$z = $davor('2027-04-05', '11:00'); check($z[0]['tag'] === '2027-04-01' && str_starts_with($z[0]['grund'], 'nur 4 Tage vorher'), 'nicht im Quartal davor: ' . json_encode($z[0], JSON_UNESCAPED_UNICODE));
foreach ([['0', '9'], ['9', '5'], ['x', '9'], ['5', '91']] as [$a, $b]) { try { $davor('2027-02-04', '11:00', $a, $b); check(false, "$a-$b"); } catch (InvalidArgumentException) { } }
// „andere Zeit“ für den davor und noch einmal prüfen
$weg = "davor:$blut:5:9"; $liste = ['art' => $tel, 'mehr' => [(string)uhr('2027-01-28', '08:00'), (string)uhr('2027-02-04', '11:00')], 'mehr_art' => [$blut, $tel], 'mehr_tag' => ['', ''], 'mehr_weg' => $weg];
$u = Mehrere::vorschlag($k, $liste + ['weg' => 'um', 'zeile' => '0']); check(array_column($u, 'wann') === ['Mi 27.01.', 'Do 28.01.', 'Fr 29.01.'] && $u[1]['zeiten'][0]['uhr'] === '08:10', 'andere Zeiten: ' . json_encode(array_column($u, 'wann')));
check($kurz(Mehrere::vorschlag($k, ['mehr' => [(string)uhr('2027-02-02', '08:00'), $liste['mehr'][1]]] + $liste + ['weg' => 'liste']))[0] === 'Di 02.02. 08:00 nur 2 Tage vorher, gewünscht 5 bis 9 Tage', 'selbst gewählt: bleibt, mit Hinweis');
// Vergeben: alle oder keiner; Notiz und AU am späteren; eine SMS; Rückgängig nimmt beide zurück
[$text, $ziel] = $tun($liste + ['aktion' => 'vergeben', 'terminart' => $tel, 'beginn' => $liste['mehr'][1], 'patient' => MAX, 'handy' => '0171 2345678', 'rueckruf' => '0171 2345678', 'kennung' => bin2hex(random_bytes(16)), 'sms' => '1', 'von_seite' => 'vergeben']);
$t = Speicher::zeilen('SELECT id, terminart, tag, verbund, verbund_nr FROM termine ORDER BY beginn'); [$b, $a] = array_map('intval', array_column($t, 'id'));
check(array_column($t, 'terminart') === [$blut, $tel] && array_column($t, 'verbund_nr') === [1, 2] && str_contains($ziel, "id=$a") && count($auftraege()) === 1, 'beide vergeben, die Seite zeigt den späteren: ' . $text . $ziel);
check(Mehrere::davor($a)['id'] === $b && Mehrere::davor($b) === null && Mehrere::mitDavor($a) === [$b] && Mehrere::abHier($a) === [$b, $a] && Mehrere::hinweise($a) === [], 'gehören zusammen: ' . json_encode(Mehrere::abHier($a)));
$h = MehrereAnsicht::absagen((array)Termine::eins($k, $a)); check(str_contains($h, 'Damit entfällt auch: Blutabnahme am Do 28.01.') && preg_match('/value="1"[^>]*checked/', $h) === 1, 'vorgewählt: beide');
$h = MehrereAnsicht::absagen((array)Termine::eins($k, $b)); check(!str_contains($h, 'Damit entfällt') && preg_match('/value="0"[^>]*checked/', $h) === 1, 'an der Blutabnahme: nur diese');
// Beide verlegen: Der Abstand passt noch, dann bleibt die Blutabnahme; sonst sucht der Kalender eine passende Zeit
$verlegt = static function (int $id, string $tag, string $uhr) use ($tun, $k): array { $m = $tun(['aktion' => 'verlegen', 'id' => (string)$id, 'ab_hier' => '1', 'beginn' => (string)uhr($tag, $uhr), 'fassung' => (string)Termine::eins($k, $id)['fassung'], 'kennung' => bin2hex(random_bytes(16))]); $z = Speicher::zeilen("SELECT id, tag FROM termine WHERE stand = 'gebucht' ORDER BY beginn"); return [$m[0], array_column($z, 'tag'), (int)$z[1]['id']]; };
[$text, $tage, $a] = $verlegt($a, '2027-02-05', '11:00'); check($tage === ['2027-01-28', '2027-02-05'], 'bleibt: ' . json_encode([$text, $tage]));
[$text, $tage, $a] = $verlegt($a, '2027-02-18', '11:00'); check($tage === ['2027-02-11', '2027-02-18'] && Mehrere::hinweise($a) === [], 'zieht mit: ' . json_encode([$text, $tage]));
$tun(['aktion' => 'absagen', 'id' => (string)$a, 'ab_hier' => '1', 'fassung' => (string)Termine::eins($k, $a)['fassung']]); check($zahl() === 0, 'beide abgesagt');
// „weglassen“: Es bleibt ein gewöhnlicher Termin
check(Mehrere::weg($weg) === $weg && Mehrere::weg('davor:x:5') === '' && str_contains(Mehrere::adresse($liste), 'davor'), 'Form in der Adresse');

// ---- Lebenslauf: Mit dem letzten Termin verschwindet auch die Zugehörigkeit (Pflege), Kennzeichen „weg“ nur in fester Form
check(Mehrere::weg('reihe:wochen:1:6') !== '' && Mehrere::weg("folge:$tel:werktage:3") !== '' && Mehrere::weg('reihe:x:1:6') === '' && Mehrere::weg('<script>') === '' && Mehrere::weg(['x']) === '' && Mehrere::adresse(['mehr' => ['x', '<b>']]) === '', 'nur feste Formen in der Adresse');

echo "Kalender: Mehrere Termine in Ordnung.\n";
