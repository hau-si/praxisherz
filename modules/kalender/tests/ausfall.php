<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// „Arzt fällt aus“: Zeitraum, Wege, Wortlaut, Sperre, Versand in Takt und Menge, Rückgängig, früher zurück, länger weg, dazugekommene Termine, Absturz, Löschfristen.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aenderlink, Aktionen, Anliegen, Ausfall, Belegt, Besetzung, Erinnerung, Frei, Hinweise, Kontakt, Nachricht, Oeffnung, Online, OnlineAngebot, Pflege, Ressourcen, Speicher, Tagesplan, Tagessperre, Telefonliste, Terminarten, Termine, Verzug, Zeit};

const PRAXEN = [['id' => 'aaaaaaaaaaaaaaaa', 'name' => 'Praxis Dr. Muster', 'strasse' => 'Beispielweg 1', 'ort' => '12345 Musterstadt', 'telefon' => '030 23125200']];
const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
const OTTO = ['nummer' => '13', 'vorname' => 'Otto', 'nachname' => 'Muster', 'geburtsdatum' => '1950-05-05'];
const FRIDA = ['nummer' => '', 'vorname' => 'Frida', 'nachname' => 'Muster', 'geburtsdatum' => '1990-02-02'];
$start = Zeit::$jetzt;
$ausgang = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
$leeren = static function (): void { array_map('unlink', glob($GLOBALS['dir'] . '/ausgang/*') ?: []); };
$auf = static function (string $tag, string $uhr): void { Zeit::$jetzt = uhr($tag, $uhr); };
$db = static function (string $sql): void { (new PDO('sqlite:' . $GLOBALS['dir'] . '/patienten/patienten.sqlite'))->exec($sql); Verzeichnis::zuruecksetzen(); };
/** Frische Praxis: Max hat eine Handynummer, Eva eine E-Mail-Adresse mit Zustimmung, Otto nur Festnetz */
$praxis = static function (array $mehr = [], array $zeiten = []) use ($start): PraxisherzModul {
    global $dir, $wp, $B;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage', 'telefon', 'personal'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], $mehr + ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    $v = json_decode((string)file_get_contents("$dir/verb/kalender.json"), true);
    $v['zeiten'] = $zeiten + ['praxen' => PRAXEN] + $v['zeiten'];
    file_put_contents("$dir/verb/kalender.json", json_encode($v));
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = $start;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/telefon"; Besetzung::$ordner = "$dir/personal";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    foreach ([['4711', 'Max', 'Mustermann', '1970-04-01', '0170 1234567', ''], ['12', 'Eva', 'Beispiel', '1980-01-01', '', 'eva@example.org'], ['13', 'Otto', 'Muster', '1950-05-05', '', '']] as [$n, $vn, $nn, $g, $h, $m]) Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $vn, 'nachname' => $nn, 'geburt' => $g, 'handy' => $h, 'email' => $m, 'tel' => $n === '13' ? ['030 5550001'] : []], 'patient');
    (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'ja' WHERE vorname = 'Eva'"); Verzeichnis::zuruecksetzen();
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
    Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
    return $k;
};
$tun = static function (array $in, string $login = 'carla') use (&$k): array { return Aktionen::tun($k, $in, $login, ucfirst($login) . ' Muster'); };
$neu = static function (string $tag, string $uhr, array $patient = MAX, array $mehr = []) use (&$k): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'schon' => 1], 'Carla')['id']; };
$stand = static fn(int $id): string => (string)Speicher::zeile('SELECT stand FROM termine WHERE id = ?', [$id])['stand'];
/** Eintragen wie über die Seite: genau das, was die Vorschau zeigt. @return array{0:int, 1:string, 2:string} Nummer, Meldung, Ziel */
$aus = static function (array $q = ['wann' => 'heute'], array $mehr = [], array $ohne = []) use (&$k, $tun): array {
    $v = Ausfall::vorschau($k, $q);
    check($v['fehler'] === '' && $v['wer'] !== null, 'Vorschau: ' . $v['fehler']);
    $ids = array_column($v['termine'], 'id');
    $r = $tun($mehr + ['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => (string)$v['wer'], 'laenger' => (string)$v['laenger'], 'sperren' => '1', 'weiter' => $v['weiter'], 'vertretung' => $v['vertretung'], 'gezeigt' => implode(',', $ids), 'ids' => array_map('strval', array_diff($ids, $ohne))]);
    return [(int)Speicher::zeile('SELECT MAX(id) AS m FROM ausfaelle')['m'], ...$r];
};
$grund = static fn(int $t): string => (string)(Speicher::zeile('SELECT l.grund FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ?', [$t])['grund'] ?? '');
$ergebnis = static function (bool $ok) use ($ausgang): void { foreach (Speicher::zeilen("SELECT job FROM nachrichten WHERE stand = 'wartet' AND job NOT IN ('', 'abgelegt')") as $n) { @unlink($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.json'); file_put_contents($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.ergebnis', json_encode($ok ? ['stand' => 'gesendet', 'meldung' => ''] : ['stand' => 'fehler', 'meldung' => 'Nicht angenommen.'])); } };
/** Kein Patient ohne Nachricht und ohne Zeile */
$niemandVergessen = static function (string $was): void { check(Speicher::zahl("SELECT COUNT(*) FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN nachrichten n ON n.id = x.nachricht WHERE x.behalten = 0 AND x.neu IS NULL AND t.stand = 'abgesagt' AND x.zeile IS NULL AND COALESCE(n.stand, '') NOT IN ('wartet', 'gesendet')") === 0, "$was: jemand hat weder Nachricht noch Zeile"); };

// ==== Zeitraum: jede Blase an jedem Tag ===================================================================================
$k = $praxis();
$raum = static function (string $tag, string $uhr, array $q) use (&$k, $auf): string { $auf($tag, $uhr); $z = Ausfall::zeitraum($k, $q); return $z['fehler'] !== '' ? $z['fehler'] : date('d.m. H:i', $z['von']) . ' bis ' . date('d.m. H:i', $z['bis']); };
foreach ([['2027-01-11', '07:20', ['wann' => 'heute'], '11.01. 07:20 bis 12.01. 00:00'], ['2027-01-11', '07:20', ['wann' => 'morgen'], '12.01. 00:00 bis 13.01. 00:00'], ['2027-01-11', '07:20', ['wann' => 'freitag'], '11.01. 07:20 bis 16.01. 00:00'],
    ['2027-01-15', '12:30', ['wann' => 'morgen'], '18.01. 00:00 bis 19.01. 00:00'], ['2027-01-17', '10:00', ['wann' => 'freitag'], '17.01. 10:00 bis 23.01. 00:00'], ['2027-01-11', '07:20', ['von' => '2027-01-14'], '14.01. 00:00 bis 15.01. 00:00'], ['2027-01-11', '07:20', [], '11.01. 07:20 bis 12.01. 00:00'],
    ['2027-01-11', '07:20', ['wann' => 'eigen', 'von_tag' => '2027-01-11', 'von_uhr' => '6:00', 'bis_tag' => '2027-01-13', 'bis_uhr' => '12.30'], '11.01. 07:20 bis 13.01. 12:30'], ['2027-01-11', '07:20', ['wann' => 'eigen', 'von_tag' => '2027-01-12', 'bis_tag' => '2027-01-12'], '12.01. 00:00 bis 13.01. 00:00'],
    ['2027-01-11', '07:20', ['wann' => 'eigen'], 'Bitte Anfang und Ende angeben.'], ['2027-01-11', '07:20', ['wann' => 'eigen', 'von_tag' => '2027-01-12', 'von_uhr' => '25', 'bis_tag' => '2027-01-12'], 'Uhrzeit bitte wie 10:20 eintragen.'], ['2027-01-11', '07:20', ['wann' => 'eigen', 'von_tag' => '2027-01-14', 'bis_tag' => '2027-01-13'], 'Das Ende muss nach dem Anfang liegen.'],
    ['2027-01-11', '07:20', ['wann' => 'eigen', 'von_tag' => '2027-01-11', 'bis_tag' => '2027-06-11'], 'Höchstens 60 Tage. Bitte in zwei Schritten eintragen.'], ['2027-03-27', '08:00', ['wann' => 'eigen', 'von_tag' => '2027-03-28', 'bis_tag' => '2027-03-28'], '28.03. 00:00 bis 29.03. 00:00'],
    ['2026-12-31', '23:58', ['wann' => 'heute'], '31.12. 23:58 bis 01.01. 00:00'], ['2026-12-31', '23:58', ['wann' => 'morgen'], '01.01. 00:00 bis 02.01. 00:00']] as [$tag, $uhr, $q, $soll]) check($raum($tag, $uhr, $q) === $soll, "$tag $uhr " . json_encode($q) . ': ' . $raum($tag, $uhr, $q));
$auf('2027-01-15', '09:00'); check(Ausfall::freitag() === '', 'am Freitag keine Blase „Bis Freitag“'); $auf('2027-01-16', '09:00'); check(Ausfall::freitag() === '2027-01-22', 'am Wochenende der kommende');

// ==== Wer ist betroffen, wer bekommt was =====================================================================================
$k = $praxis();
$m = $neu('2027-01-12', '10:00'); $e = $neu('2027-01-12', '10:10', EVA); $o = $neu('2027-01-12', '10:20', OTTO); $f = $neu('2027-01-12', '10:30', FRIDA, ['handy' => '0171 5550002']); $morgen = $neu('2027-01-13', '08:00', OTTO); $frueh = $neu('2027-01-12', '09:10', FRIDA);
$auf('2027-01-12', '09:15');                                                                          // Frida müsste schon dran sein
$v = Ausfall::vorschau($k, ['wann' => 'heute']);
check(array_column($v['termine'], 'id') === [$m, $e, $o, $f] && $v['da'] === 1 && $v['wer'] === 0 && $v['wahl'] === [], 'begonnene Termine und andere Tage bleiben: ' . json_encode(array_column($v['termine'], 'id')));
check(array_map(static fn(array $t): string => $t['weg']['weg'] . $t['weg']['grund'], $v['termine']) === ['sms', 'mail', 'listekeine Handynummer', 'sms'], json_encode(array_column($v['termine'], 'weg'), JSON_UNESCAPED_UNICODE));
[$id, $meldung, $ziel] = $aus();
check($meldung === '' && $ziel === '/telefonliste' && array_map($stand, [$m, $e, $o, $f, $morgen, $frueh]) === ['abgesagt', 'abgesagt', 'abgesagt', 'abgesagt', 'gebucht', 'gebucht'], "$meldung $ziel");
check($grund($o) === 'keine Handynummer' && $grund($m) === '' && $grund($e) === '' && $ausgang() === [] && is_file(Absage::marke()) && Absage::wartet(), 'Otto steht auf der Liste, noch ging nichts hinaus');
check(array_filter(Frei::tag('akut', '2027-01-12', Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']) === [] && Frei::tag('akut', '2027-01-12', Oeffnung::paket($k))['plaetze'][0]['grund'] !== '' && Frei::naechste('akut', Oeffnung::paket($k), 1)[0]['tag'] === '2027-01-13', 'die Zeit ist gesperrt');
check(!Tagessperre::gilt('2027-01-12') && Ausfall::satz(Ausfall::laufende()[0]) === 'Ganze Praxis: heute keine Termine mehr.', Ausfall::satz(Ausfall::laufende()[0]));
$h = Hinweise::liste($k, ['kalender' => true, 'einstellen' => false, 'absagen_alle' => true], '/kalender');
$h = array_values(array_filter($h, static fn(array $x): bool => $x['titel'] === 'Bitte anrufen'));
check(count($h) === 1 && $h[0]['zahl'] === 1 && $h[0]['stufe'] === 'err' && $h[0]['text'] === 'Ein Patient weiß noch nichts von seiner Absage.', json_encode($h, JSON_UNESCAPED_UNICODE));

// ---- Drei Minuten später: genau einmal, frühester zuerst, Wortlaut ohne Grund ----
$auf('2027-01-12', '09:17'); check(Absage::lauf($k) === 0 && $ausgang() === [], 'vor Ablauf der drei Minuten nichts');
$auf('2027-01-12', '09:18'); check(Absage::lauf($k) === 3 && Absage::lauf($k) === 0, 'dann genau einmal');
$s = $ausgang(); usort($s, static fn(array $a, array $b): int => $a['text'] <=> $b['text']);
$sms = array_values(array_filter($s, static fn(array $x): bool => $x['art'] === 'sms')); $mail = array_values(array_filter($s, static fn(array $x): bool => $x['art'] === 'mail'));
check(count($sms) === 2 && $sms[0]['text'] === 'Guten Tag, Ihr Termin am Dienstag, 12. Januar um 10:00 Uhr entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', json_encode($sms, JSON_UNESCAPED_UNICODE));
check(count($mail) === 1 && $mail[0]['betreff'] === 'Ihr Termin am 12. Januar entfällt' && str_contains($mail[0]['text'], "Ihr Termin am Dienstag, 12. Januar um 10:10 Uhr entfällt leider.\n\nBitte rufen Sie uns für einen neuen Termin an: 030 23125100"), json_encode($mail, JSON_UNESCAPED_UNICODE));
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM nachrichten')), '1701234567') && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM ausfaelle')), 'Muster,'), 'keine Nummer in der Datenbank');
$ergebnis(true); Absage::lauf($k);
check($grund($m) === '' && $grund($e) === '' && !is_file(Absage::marke()) && !Absage::wartet(), 'alles hinaus: niemand sonst auf der Liste, der Dienst schläft');
$niemandVergessen('Regelfall');

// ==== Daten aus einer Sicherung: Absagen, die dort noch warteten, gehen nicht noch einmal hinaus =================================
$k = $praxis(); $leeren(); $m = $neu('2027-01-12', '10:00'); $aus(); $auf('2027-01-12', '09:10'); file_put_contents(PraxisherzKalender\Sicherungshalt::datei(), Zeit::jetzt() + 600); $auf('2027-01-12', '09:30');
check(Absage::lauf($k) === 0 && $ausgang() === [] && Absage::wartet() && PraxisherzKalender\Sicherungshalt::was() === ['wartende Bestätigungen und Absagen'], 'angehalten');
PraxisherzKalender\Sicherungshalt::bestaetigen(modul($dir, ['PRAXISHERZ_ROLLE' => 'admin']));
check(Absage::lauf($k) === 0 && $ausgang() === [] && $grund($m) === 'Nicht sicher, ob die SMS ankam' && !is_file(Absage::marke()), 'geprüft: steht in der Telefonliste: ' . $grund($m));

// ==== Doppelklick, geändert, Haken weg, Überschneidung ========================================================================
$k = $praxis();
$a = $neu('2027-01-12', '10:00'); $b = $neu('2027-01-12', '10:10', EVA); $c = $neu('2027-01-12', '10:20', OTTO);
$v = Ausfall::vorschau($k, []);
$in = ['aktion' => 'ausfall-eintragen', 'marke' => str_repeat('a', 32), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => '0', 'sperren' => '1', 'weiter' => 'anruf', 'gezeigt' => "$a,$b,$c", 'ids' => ["$a", "$c"]];
$spaet = $neu('2027-01-12', '10:30', FRIDA); Termine::absagen($k, $c, 'Ben');
check($tun($in)[0] === '1 Termin blieb, wie er ist: Er hat schon begonnen oder wurde gerade geändert.' && $stand($a) === 'abgesagt' && $stand($b) === 'gebucht' && $stand($spaet) === 'gebucht', 'nur Gezeigtes und Angehaktes');
check($tun($in)[0] === '' && Speicher::zahl('SELECT COUNT(*) FROM ausfaelle') === 1 && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage'") === 1, 'der zweite Klick bewirkt nichts');
check(array_column(Ausfall::stehtNoch(), 'id') === [$spaet] && in_array($b, Ausfall::geklaert(), true), 'dazugekommen steht da, Behaltenes nicht');
check(!in_array($b, array_column(Termine::klaeren($k), 'id'), true), '„Behalten“ steht nicht unter „Termine klären“');
$text = scheitert(fn() => $tun(['marke' => str_repeat('b', 32)] + $in), InvalidArgumentException::class, 'überschneidet sich');
check($text === 'Ganze Praxis: heute keine Termine mehr. Das ist schon eingetragen.' && Ausfall::vorschau($k, [])['schon']['id'] === 1, $text);
scheitert(fn() => $tun(['marke' => 'x'] + $in), InvalidArgumentException::class, 'Marke'); scheitert(fn() => $tun(['weiter' => 'krank'] + $in), InvalidArgumentException::class, 'Auswahl'); scheitert(fn() => $tun(['weiter' => 'vertretung', 'vertretung' => 'x', 'marke' => str_repeat('c', 32)] + $in), InvalidArgumentException::class, 'Vertretung');
$tun(['aktion' => 'ausfall-auch', 'id' => (string)$spaet]); check($stand($spaet) === 'abgesagt' && $grund($spaet) === 'keine Handynummer' && Ausfall::stehtNoch() === [], 'auch absagen');
$x = $neu('2027-01-12', '10:40', EVA, ['einschieben' => 1]); check(array_column(Ausfall::stehtNoch(), 'id') === [$x], 'bewusst eingeschoben: steht zur Wahl'); $tun(['aktion' => 'ausfall-behalten', 'id' => (string)$x]); check(Ausfall::stehtNoch() === [] && $stand($x) === 'gebucht', 'behalten');

// ==== Ohne Recht ==============================================================================================================
$ohne = modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']);
foreach (['ausfall-eintragen', 'ausfall-rueck', 'ausfall-frueher', 'ausfall-auch'] as $aktion) scheitert(fn() => Aktionen::tun($ohne, ['aktion' => $aktion], 'ben', 'Ben'), InvalidArgumentException::class, "$aktion braucht das Recht");
check(Aktionen::recht('tl-schritt') === 'kalender' && Aktionen::recht('alle-absagen') === '', 'Telefonliste mit dem Recht „kalender“; „Allen absagen“ gibt es nicht mehr');

// ==== Rückgängig ==============================================================================================================
$k = $praxis();
$a = $neu('2027-01-12', '10:00'); $b = $neu('2027-01-12', '10:10', EVA); $c = $neu('2027-01-12', '10:20', OTTO); $d = $neu('2027-01-13', '10:20', OTTO);
[$id] = $aus(['wann' => 'freitag']);
$r = Ausfall::rueck(); check($r && $r['id'] === $id && $r['rest'] === 180 && $r['zahl'] === 4 && $r['wartet'] === 2, json_encode($r));
check(Speicher::zahl('SELECT COUNT(*) FROM telefonliste') === 1, 'zwei Termine eines Patienten: eine Zeile');
$auf('2027-01-12', '09:02');
[$text] = $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]);
check($text === '4 Termine stehen wieder. Es ging keine Nachricht hinaus.' && array_map($stand, [$a, $b, $c, $d]) === array_fill(0, 4, 'gebucht') && Ausfall::rueck() === null && Ausfall::laufende() === [] && Telefonliste::zahlen()['alle'] === 0, $text);
$auf('2027-01-12', '09:30'); check(Absage::lauf($k) === 0 && $ausgang() === [] && Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine') === 0, 'nie Termin wieder da und Absage hinaus');
check(Frei::naechste($B, Oeffnung::paket($k), 1)[0]['tag'] === '2027-01-12', 'die Zeit ist wieder frei');
// Wer angerufen wurde oder einen neuen Termin hat, bleibt abgesagt
[$id] = $aus(['wann' => 'heute']);
$z = (int)Speicher::zeile('SELECT id FROM telefonliste')['id']; Telefonliste::abhaken($k, $z, 1, 'erreicht', '', 'carla', 'Carla');
$n = $neu('2027-01-14', '08:00', EVA);
[$text] = $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]);
check($text === 'Der Termin steht wieder. Es ging keine Nachricht hinaus. 1 Patient hat schon einen neuen Termin. 1 Termin bleibt abgesagt: Der Patient weiß es schon, oder die Zeit ist vergeben.' && array_map($stand, [$a, $b, $c, $n]) === ['gebucht', 'abgesagt', 'abgesagt', 'gebucht'], $text);
// Zu spät
$auf('2027-01-12', '09:31'); $x = $neu('2027-01-12', '11:00'); [$id] = $aus(); $auf('2027-01-12', '09:35'); check(Ausfall::rueck() === null, 'nach drei Minuten kein Knopf mehr'); Absage::lauf($k);
check(scheitert(fn() => $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]), InvalidArgumentException::class, 'zu spät') === 'Die Nachrichten gehen schon hinaus. Bitte „Früher zurück“ nehmen.' && $stand($x) === 'abgesagt', 'schon unterwegs');

// ==== Früher zurück, länger weg ================================================================================================
$k = $praxis();
Tagessperre::setzen('2027-01-14', true, 'x');
$a = $neu('2027-01-12', '10:00'); $b = $neu('2027-01-13', '08:00'); $c = $neu('2027-01-13', '08:10', EVA); $d = $neu('2027-01-13', '08:20', OTTO);
[$id] = $aus(['wann' => 'freitag']); $auf('2027-01-12', '09:03'); Absage::lauf($k); $ergebnis(true); Absage::lauf($k);
$l = Ausfall::abWann($id, uhr('2027-01-13', '00:00')); check($l === ['still' => [$d], 'weiss' => [$b, $c], 'neu' => []], json_encode($l));
$x = $neu('2027-01-18', '08:00', EVA); check(Ausfall::abWann($id, uhr('2027-01-13', '00:00'))['neu'] === [$c], 'Eva hat schon einen neuen');
scheitert(fn() => $tun(['aktion' => 'ausfall-frueher', 'id' => (string)$id, 'ab' => (string)uhr('2027-01-17', '08:00')]), InvalidArgumentException::class, 'nicht früher');
[$text] = $tun(['aktion' => 'ausfall-frueher', 'id' => (string)$id, 'ab' => (string)uhr('2027-01-13', '00:00'), 'fragen' => '1']);
check($text === 'Ab Mi 13.01. sind wieder Termine möglich. 1 Termin steht wieder, der Patient wusste noch nichts. Bitte 1 Patienten anrufen und fragen.' && array_map($stand, [$a, $b, $c, $d]) === ['abgesagt', 'abgesagt', 'abgesagt', 'gebucht'], $text);
check($grund($b) === 'Könnte wieder stattfinden' && Frei::naechste($B, Oeffnung::paket($k), 1)[0]['tag'] === '2027-01-13' && Tagessperre::gilt('2027-01-14'), 'offen ab Mittwoch, die Sperre von Hand bleibt');
// Länger weg: dieselbe Zeile, niemand bekommt etwas doppelt, „Rückgängig“ nimmt nur die Verlängerung
$leeren(); $y = $neu('2027-01-13', '09:00', FRIDA);
$v = Ausfall::vorschau($k, ['laenger' => (string)$id]); check($v['wann'] === 'morgen' && $v['von'] === uhr('2027-01-13', '00:00') && $v['bis'] === uhr('2027-01-14', '00:00') && array_column($v['termine'], 'id') === [$d, $y], json_encode([$v['wann'], array_column($v['termine'], 'id')]));
[$gleich] = $aus(['laenger' => (string)$id]); check($gleich === $id && $stand($d) === 'abgesagt' && Speicher::zahl('SELECT COUNT(*) FROM ausfaelle WHERE bis > von') === 1, 'derselbe Ausfall');
check($tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id])[0] === '2 Termine stehen wieder. Es ging keine Nachricht hinaus.' && Ausfall::laufende()[0]['bis'] === uhr('2027-01-13', '00:00'), 'nur die Verlängerung');
scheitert(fn() => Ausfall::vorschau($k, ['laenger' => '99']), InvalidArgumentException::class, 'unbekannter Ausfall');

// ==== Wege, wenn etwas scheitert ================================================================================================
$k = $praxis(); $db("UPDATE patienten SET email = 'max@example.org', einw = 'ja' WHERE vorname = 'Max'");
$a = $neu('2027-01-12', '11:00'); $b = $neu('2027-01-12', '11:10', FRIDA, ['handy' => '0171 5550002']);
$aus(); $auf('2027-01-12', '09:03'); Absage::lauf($k); $ergebnis(false); $auf('2027-01-12', '09:04'); Absage::lauf($k);
check($grund($b) === 'SMS ging nicht hinaus' && $grund($a) === '' && ($ausgang()[0]['art'] ?? '') === 'mail' && $ausgang()[0]['an'] === ['max@example.org'], 'SMS gescheitert: Max bekommt eine E-Mail, Frida steht auf der Liste');
$ergebnis(false); $auf('2027-01-12', '09:05'); Absage::lauf($k); check($grund($a) === 'E-Mail ging nicht hinaus' && $ausgang() === [], 'auch die gescheitert: Liste'); $niemandVergessen('gescheitert');
check(Nachricht::gescheitert() === [], 'steht nicht zusätzlich unter „SMS nicht verschickt“');
// 60 Minuten vor dem Termin noch nicht bestätigt: Liste; dann doch hinaus: wieder weg
$k = $praxis(); $a = $neu('2027-01-12', '10:00'); $auf('2027-01-12', '09:10'); $aus(); $auf('2027-01-12', '09:14'); Absage::lauf($k); check($grund($a) === '', 'noch keine fünf Minuten');
$auf('2027-01-12', '09:15'); Absage::lauf($k); check($grund($a) === 'SMS ist noch nicht hinaus', $grund($a)); $ergebnis(true); Absage::lauf($k); check($grund($a) === '' && Telefonliste::zahlen()['alle'] === 0, 'doch hinaus: Zeile weg');
// Hat inzwischen jemand angerufen, bleibt die Zeile und sagt, wie es jetzt steht
foreach ([[true, 'SMS ist inzwischen hinaus'], [false, 'SMS ging nicht hinaus']] as [$ok, $text]) {
    $k = $praxis(); $a = $neu('2027-01-12', '10:00'); $auf('2027-01-12', '09:10'); $aus(); $auf('2027-01-12', '09:15'); Absage::lauf($k); $z = Speicher::zeile('SELECT id, fassung FROM telefonliste');
    $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$z['fassung'], 'was' => 'nicht', 'notiz' => '']); $ergebnis($ok); Absage::lauf($k); check($grund($a) === $text && Telefonliste::zahlen()['offen'] === 1, $grund($a));
}
// Unklar nach einem Absturz zwischen Beanspruchen und Ablegen: nie eine zweite Nachricht
$k = $praxis(); $db("UPDATE patienten SET email = 'max@example.org', einw = 'ja' WHERE vorname = 'Max'"); $a = $neu('2027-01-12', '11:00'); $aus();
Speicher::tun("UPDATE nachrichten SET job = 'abgelegt', zeit = ?", [uhr('2027-01-12', '09:03')]); $auf('2027-01-12', '09:12'); Absage::lauf($k); check($grund($a) === '', 'noch nicht unklar');
$auf('2027-01-12', '09:14'); Absage::lauf($k); check($grund($a) === 'Nicht sicher, ob die SMS ankam' && $ausgang() === [], $grund($a));
// Server zwei Stunden aus: Begonnenes bekommt nichts mehr, steht aber auf der Liste
$k = $praxis(); $a = $neu('2027-01-12', '10:00'); $b = $neu('2027-01-12', '11:50', FRIDA, ['handy' => '0171 5550002']); $aus(); $auf('2027-01-12', '11:05'); check(Absage::lauf($k) === 1 && $grund($a) !== '' && str_contains($ausgang()[0]['text'], '11:50'), 'nach dem Ausfall des Servers'); $niemandVergessen('Server aus');
// Marke fehlt: Die stündliche Pflege setzt sie nach
unlink(Absage::marke()); $c = $neu('2027-01-14', '08:00'); $aus(['wann' => 'tag', 'von' => '2027-01-14']); @unlink(Absage::marke()); Pflege::lauf($k); check(is_file(Absage::marke()), 'Marke nachgesetzt');

// ==== Selbst online gebucht: für alle dasselbe ==================================================================================
$k = $praxis(); $db("UPDATE patienten SET einw_sms = 'nein' WHERE vorname = 'Max'");
foreach ([MAX, EVA, FRIDA] as $i => $p) { $t = $neu('2027-01-12', '10:' . $i . '0', $p); Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln(json_encode(['handy' => '+4917155500' . (10 + $i), 'handy_von' => 'patient']), 'termin'), $t]); $w[] = Absage::weg($k, (array)Termine::eins($k, $t)); }
check(array_column($w, 'weg') === ['sms', 'sms', 'sms'] && array_column($w, 'an') === ['+491715550010', '+491715550011', '+491715550012'], 'bekannt, mit E-Mail, unbekannt, „keine SMS“: gleicher Weg');
$aus(); $auf('2027-01-12', '09:03'); check(Absage::lauf($k) === 3, 'im selben Augenblick'); $s = $ausgang(); check(count(array_unique(array_map(static fn(array $x): string => preg_replace('/10:\d\d/', '', $x['text']), $s))) === 1, json_encode($s, JSON_UNESCAPED_UNICODE));

// ==== Mehrere Termine eines Patienten, Vertretung, „Wir rufen an“, keine SMS eingerichtet ==========================================
$k = $praxis(); $a = $neu('2027-01-12', '10:00'); $b = $neu('2027-01-13', '08:00'); $aus(['wann' => 'freitag']); $auf('2027-01-12', '09:03'); Absage::lauf($k); $s = $ausgang();
check(count($s) === 1 && $s[0]['text'] === 'Ihre Termine am 12. Januar um 10:00 Uhr und am 13. Januar um 08:00 Uhr entfallen leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel' || $s[0]['text'] === 'Guten Tag, Ihre Termine am 12. Januar um 10:00 Uhr und am 13. Januar um 08:00 Uhr entfallen leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', json_encode($s, JSON_UNESCAPED_UNICODE));
$k = $praxis(); Speicher::tun("UPDATE terminarten SET dringend = 1 WHERE kennung = 'akut'"); $a = $neu('2027-01-12', '10:00', MAX, ['terminart' => 'akut']); $b = $neu('2027-01-12', '08:50', FRIDA, ['handy' => '0171 5550002', 'einschieben' => 1]); $c = $neu('2027-01-12', '11:00', FRIDA, ['handy' => '0171 5550002']);
$aus([], ['weiter' => 'vertretung', 'vertretung' => PRAXEN[0]['id']]); $auf('2027-01-12', '09:03'); Absage::lauf($k); $s = array_column($ausgang(), 'text'); sort($s);
check($s === ['Guten Tag, Ihr Termin am Dienstag, 12. Januar um 11:00 Uhr entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', 'Ihr Termin am 12. Januar um 10:00 Uhr entfällt leider. In dringenden Fällen hilft die Praxis Dr. Muster, Tel. 030 23125200. Ihre Praxis Dr. Beispiel'], json_encode($s, JSON_UNESCAPED_UNICODE));
$k = $praxis(); $a = $neu('2027-01-12', '10:00'); $aus([], ['weiter' => 'wir']); check($grund($a) === 'Wir rufen an', 'zusätzlich auf der Liste'); $auf('2027-01-12', '09:03'); Absage::lauf($k); check(str_contains($ausgang()[0]['text'], 'entfällt leider. Wir rufen Sie an. Ihre Praxis'), $ausgang()[0]['text']); $ergebnis(true); Absage::lauf($k); check($grund($a) === 'Wir rufen an', 'bleibt dort');
$k = $praxis(['nachrichten' => ['ausgang' => $dir, 'sms' => false, 'mail' => false]]); $a = $neu('2027-01-12', '10:00'); $v = Ausfall::vorschau($k, []); check($v['termine'][0]['weg'] === ['weg' => 'liste', 'an' => '', 'grund' => 'SMS ist nicht eingerichtet'], 'ohne SMS und E-Mail'); $aus(); check($grund($a) === 'SMS ist nicht eingerichtet' && !is_file(Absage::marke()), 'alle auf der Liste');
$k = $praxis([], ['ereignisse' => [['art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-01-14', 'bis' => '2027-01-15', 'stunden' => [], 'vertretung' => [['von' => '2027-01-14', 'bis' => '2027-01-15', 'praxen' => [PRAXEN[0]['id']]]]]]]); check(Absage::vertretungAm(Oeffnung::paket($k), '2027-01-14') === PRAXEN[0]['id'] && Absage::vertretungAm(Oeffnung::paket($k), '2027-01-13') === '', 'Vertretung aus der Schließung');

// ==== Link zu neuen Zeiten =======================================================================================================
$k = $praxis(); Speicher::tun("UPDATE terminarten SET online = 1, verschieben = 1 WHERE kennung = 'akut'"); Speicher::setzen('verschieben', '1'); Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k);
$a = $neu('2027-01-12', '10:00', MAX, ['terminart' => 'akut']); $b = $neu('2027-01-12', '11:00', FRIDA, ['handy' => '0171 5550002']);
$v = Ausfall::vorschau($k, []); check(array_column($v['termine'], 'link') === [true, false], 'nur Terminarten mit Zeiten auf der Homepage: ' . json_encode(array_column($v['termine'], 'link')));
$aus(); $auf('2027-01-12', '09:03'); bote(['plugin' => '0.18.0']); Absage::lauf($k); $s = array_column($ausgang(), 'text'); sort($s);
check(preg_match('~^(Guten Tag, )?Ihr Termin am (Dienstag, )?12\. Januar um 10:00 Uhr entfällt leider\. Neue Zeit wählen: https://www\.example\.org/\?pt#[A-Za-z0-9_-]{27} Ihre Praxis Dr\. Beispiel$~u', implode('|', array_filter($s, static fn(string $x): bool => str_contains($x, '10:00')))) === 1 && str_contains(implode('|', $s), '11:00 Uhr entfällt leider. Bitte rufen Sie uns an.'), json_encode($s, JSON_UNESCAPED_UNICODE));
preg_match('/#([A-Za-z0-9_-]{22})/', implode('|', $s), $m); check((Termine::zumLink($m[1])['id'] ?? 0) === $a, 'der Link führt zum abgesagten Termin');
$n = $neu('2027-01-14', '10:00', MAX, ['terminart' => 'akut']); check(Termine::zumLink($m[1]) === null, 'vergibt das Team einen neuen, endet der Link');
Speicher::tun("UPDATE terminarten SET online = 1, online_weg = 'link' WHERE kennung = ?", [$B]); check(!Absage::mitLink($k, (array)Termine::eins($k, $b)), '„nur mit Terminlink“: der eigene Link des Termins führt dort zu nichts');

// ==== Online: Die Zeiten sind weg, der erste Tag danach geht gleich hinaus =========================================================
$k = $praxis(); Speicher::tun("UPDATE terminarten SET online = 1, vorlauf_tage = 0, freigabe = 'tag' WHERE kennung = 'akut'"); Online::schritt($k); bote(); Online::schritt($k);
$tage = static fn(): array => OnlineAngebot::tage((array)Terminarten::eine('akut'), Oeffnung::paket($k));
check($tage() === ['2027-01-12', '2027-01-13'] && !Ausfall::freigegeben('2027-01-13'), json_encode($tage()));
$neu('2027-01-12', '10:00', MAX, ['terminart' => 'akut']); $v = Ausfall::vorschau($k, ['wann' => 'freitag']); $aus(['wann' => 'freitag']);
check($tage() === ['2027-01-12', '2027-01-18'] && Ausfall::freigegeben('2027-01-18') && !Ausfall::freigegeben('2027-01-19'), 'der nächste Termintag liegt nach dem Ausfall: ' . json_encode($tage()));
Online::schritt($k); $soll = json_decode((string)file_get_contents("$dir/homepage/soll.json"), true); check(!str_contains(json_encode($soll), (string)uhr('2027-01-13', '08:00')), 'in soll.json steht keine Zeit des Ausfalls');
check($v['online'] === '' || $v['online'] === '2027-01-18', 'Vorschau nennt den Tag: ' . $v['online']);

// ==== Eine von zwei Personen ======================================================================================================
$k = $praxis(); Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'muster']); $M = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'muster'], ['beispiel', 'muster']);
Ressourcen::bedarfSpeichern($k, $B, ['1', (string)$M], []);
$a = $neu('2027-01-12', '10:00', MAX, ['bei' => '1']); $b = $neu('2027-01-12', '10:00', FRIDA, ['bei' => (string)$M, 'handy' => '0171 5550002']);
$v = Ausfall::vorschau($k, []); check($v['wer'] === null && $v['wahl'] === [1 => 'Dr. Beispiel', $M => 'Dr. Muster'] && $v['termine'] === [], 'erst wählen, wer');
file_put_contents("$dir/personal/besetzung.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2027-04-14', 'mindest' => false, 'knapp' => [], 'weg' => ['muster' => ['2027-01-12' => 'ganz']]]));
$v = Ausfall::vorschau($k, []); check($v['wer'] === $M && $v['laut'] === $M && array_column($v['termine'], 'id') === [$b], 'laut Personal vorgewählt: ' . json_encode($v['wer'])); unlink("$dir/personal/besetzung.json");
$aus(['wer' => (string)$M]); check($stand($a) === 'gebucht' && $stand($b) === 'abgesagt' && Ausfall::trifft(uhr('2027-01-12', '10:00'), uhr('2027-01-12', '10:10')) === [$M] && Ausfall::da(uhr('2027-01-12', '10:00'), uhr('2027-01-12', '10:10'), [1, $M]) === [1], 'nur Dr. Muster');
check(Ausfall::satz(Ausfall::laufende()[0]) === 'Dr. Muster ist heute nicht mehr da.' && Frei::tag($B, '2027-01-12', Oeffnung::paket($k))['plaetze'] !== [], 'bei Dr. Beispiel geht es weiter');
$aus(['wer' => '0']); check(count(Ausfall::laufende()) === 2 && $stand($a) === 'abgesagt', 'eine Person und die ganze Praxis zugleich');

// ==== Menge: nie mehr als 50 SMS in 60 Minuten, Erinnerungen warten =================================================================
$k = $praxis(); Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-18', 'di' => '8-18', 'mi' => '8-18', 'do' => '8-18', 'fr' => '8-18']); Speicher::tun('UPDATE terminarten SET dauer = 5, takt = 5 WHERE kennung = ?', [$B]);
$viele = []; for ($i = 0; $i < 110; $i++) $viele[] = $neu('2027-01-13', sprintf('%02d:%02d', 8 + intdiv($i * 5, 60), $i * 5 % 60), ['nummer' => (string)(9000 + $i), 'vorname' => 'P' . $i, 'nachname' => 'Muster', 'geburtsdatum' => '1960-01-01'], ['handy' => '0171 ' . (6000000 + $i), 'einschieben' => 1]);
$aus(['wann' => 'morgen']); $je = [];
for ($min = 3; $min < 200; $min += 1) { Zeit::$jetzt = $start + $min * 60; if ($n = Absage::lauf($k)) $je[$min] = $n; }
check(array_sum($je) === 110, 'alle hinaus: ' . json_encode($je)); foreach ($je as $m => $_) check(array_sum(array_filter($je, static fn(int $x): bool => $x > $m - 60 && $x <= $m, ARRAY_FILTER_USE_KEY)) <= 50, "höchstens 50 in 60 Minuten vor Minute $m: " . json_encode($je));
check(preg_match('/um 08:00 Uhr/', (string)($ausgang()[0]['text'] ?? '')) !== false && Speicher::zahl("SELECT COUNT(DISTINCT termin) FROM nachrichten WHERE takt = 'absage'") === 110, 'jeder genau eine');

// ==== Wortlaut: jede Länge, jeder Tag, nie über 160 Zeichen ==========================================================================
const VERBOTEN = '/krank|erkrankt|ausfall|notfall/i';
foreach (['Praxis Dr. Beispiel', 'Gemeinschaftspraxis Dr. Beispiel-Musterfrau, Dr. Mustermann und Dr. Muster', 'Hausärztliches Versorgungszentrum am Beispielplatz „Süd“ – Dres. Mustermann & Kollegen', ''] as $name) {
    $k = $praxis(['texte' => ['rueck' => 10, 'praxis' => ['name' => $name, 'telefon' => '030 23125100']]]); Speicher::setzen('online_adresse', 'https://www.praxis-dr-beispiel-musterstadt.example.org');
    foreach (['2027-01-12', '2027-09-02', '2027-09-30', '2027-12-29'] as $tag) foreach (['link', 'anruf', 'vertretung', 'wir'] as $weiter) foreach ([1, 2, 3] as $n) foreach ([false, true] as $anruf) foreach (['', str_repeat('A', 27)] as $code) {
        $t = ['tag' => $tag, 'uhr' => '10:20', 'anruf' => $anruf, 'terminart' => $B, 'art_name' => 'Blutabnahme', 'hinweis' => 'Bitte nüchtern.', 'patient' => MAX, 'beginn' => uhr($tag, '10:20')];
        $s = Absage::text($k, array_fill(0, $n, $t), $weiter, $weiter === 'link' ? $code : '', ['name' => 'Praxis Dr. Mustermann-Beispielhausen', 'anschrift' => 'Beispielweg 1', 'telefon' => '030 23125200']);
        check(mb_strlen($s) <= 160 && !str_contains($s, '.,') && !preg_match('/[–—„“”…]/u', $s) && !preg_match(VERBOTEN, $s) && !str_contains($s, 'Mustermann,') && !preg_match('~https://\S+[.,]( |$)~', $s) && preg_match('/^(Guten Tag, )?(Ihr|Unser)/u', $s) === 1 && !str_contains($s, 'Blutabnahme'), "$name $tag $weiter $n: " . mb_strlen($s) . " $s");
        $x = Absage::mail($k, array_fill(0, $n, $t), $weiter, $weiter === 'link' ? $code : '', ['name' => 'Praxis Dr. Muster', 'anschrift' => '', 'telefon' => '030 1']);
        check(!preg_match(VERBOTEN, $x['betreff'] . $x['text']) && !str_contains($x['text'], 'Blutabnahme') && !str_contains($x['text'], '.,') && str_starts_with($x['text'], "Guten Tag,\n\n"), json_encode($x, JSON_UNESCAPED_UNICODE));
    }
}

// ==== Neuer Termin vergeben und gleich zurückgenommen: Der Patient bleibt nicht ohne Nachricht ==========================================
$k = $praxis(); $a = $neu('2027-01-12', '11:00'); $b = $neu('2027-01-12', '11:10', OTTO); $aus();
$nehmen = static fn(array $p, string $uhr): array => $tun(['aktion' => 'vergeben', 'terminart' => $B, 'beginn' => (string)uhr('2027-01-13', $uhr), 'patient' => $p, 'schon' => '1']);
$zurueck = static fn(): array => $tun(['aktion' => 'rueckgaengig', 'id' => (string)PraxisherzKalender\Rueckgaengig::offen($k, 'carla')['id']]);
$nehmen(MAX, '08:00'); check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'zurueck'") === 1, 'mit neuem Termin braucht er die Absage nicht mehr');
$zurueck(); check(Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE neu IS NOT NULL') === 0, 'der neue zählt nicht mehr'); $auf('2027-01-12', '09:03');
check(Absage::lauf($k) === 1 && $ausgang()[0]['an'] === '+491701234567' && str_contains($ausgang()[0]['text'], '11:00 Uhr entfällt'), 'die Absage geht doch hinaus');
$nehmen(OTTO, '08:10'); check(Telefonliste::zahlen()['offen'] === 0, 'Otto hat einen'); $zurueck(); check(Telefonliste::zahlen()['offen'] === 1 && $grund($b) === 'keine Handynummer', 'Otto steht wieder in der Liste');
// Ging sie schon hinaus, kommt sie kein zweites Mal
$ergebnis(true); Absage::lauf($k); $nehmen(MAX, '08:20'); $zurueck(); $auf('2027-01-12', '09:20'); check(Absage::lauf($k) === 0 && $grund($a) === '' && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage'") === 1, 'nie zwei');
// Der neue Termin wird verlegt, das Verlegen zurückgenommen: Er bleibt der neue
$nehmen(MAX, '08:30'); $n = (int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$a])['neu'];
$tun(['aktion' => 'verlegen', 'id' => (string)$n, 'beginn' => (string)uhr('2027-01-13', '09:00')]); $v = (int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$a])['neu']; check($v !== $n && Termine::eins($k, $v)['uhr'] === '09:00', 'verlegt');
$zurueck(); check((int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$a])['neu'] === $n && $stand($n) === 'gebucht', 'Verlegen zurückgenommen'); $niemandVergessen('zurückgenommen');

// ==== Eben online gebucht, dann fällt der Arzt aus, dann doch nicht: Die Bestätigung kommt noch ===========================================
$k = $praxis(); $a = $neu('2027-01-12', '10:00'); Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln(json_encode(['handy' => '+491715550010', 'handy_von' => 'patient']), 'termin'), $a]);
Nachricht::vormerken($a, 'neu'); [$id] = $aus(); check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'online' AND stand = 'zurueck'") === 1, 'angehalten');
$auf('2027-01-12', '09:01'); $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]); $auf('2027-01-12', '09:05'); Absage::lauf($k); Nachricht::online($k); $s = $ausgang();
check(count($s) === 1 && $s[0]['an'] === '+491715550010' && str_contains($s[0]['text'], '10:00 Uhr') && !str_contains($s[0]['text'], 'entfällt'), json_encode($s, JSON_UNESCAPED_UNICODE)); Nachricht::online($k); check(count($ausgang()) === 1, 'genau eine');

// ==== Viele wählen nach der Absage online neu: Auch ihre Bestätigungen achten auf die Höchstzahl der Basis ================================
$k = $praxis(); Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-18', 'di' => '8-18', 'mi' => '8-18', 'do' => '8-18', 'fr' => '8-18']);
for ($i = 0; $i < 70; $i++) { $t = $neu('2027-01-14', sprintf('%02d:%d0', 8 + intdiv($i, 6) % 10, $i % 6), ['nummer' => '', 'vorname' => 'P' . $i, 'nachname' => 'Muster', 'geburtsdatum' => '1960-01-01'], ['handy' => '0171 ' . (6000000 + $i), 'einschieben' => 1]); Nachricht::vormerken($t, 'neu'); }
$h = $neu('2027-01-12', '10:00', MAX); Nachricht::vormerken($h, 'neu');
$auf('2027-01-12', '09:10'); for ($i = 0; $i < 4; $i++) Nachricht::online($k); $s = $ausgang();
check(count($s) === 55 && count(array_filter($s, static fn(array $x): bool => str_contains($x['text'], '12. Januar'))) === 1, 'höchstens 55 in 60 Minuten, zuerst, wer heute kommt: ' . count($s));
$ergebnis(true); Nachricht::abgleichen($k); $auf('2027-01-12', '10:09'); Nachricht::online($k); check($ausgang() === [] && Nachricht::gescheitert() === [], 'die anderen warten'); $auf('2027-01-12', '10:11'); Nachricht::online($k); check(count($ausgang()) === 16, 'und gehen danach hinaus: ' . count($ausgang()));
// Absagen für spätere Tage lassen ihnen Platz
$k = $praxis(); Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-18', 'di' => '8-18', 'mi' => '8-18', 'do' => '8-18', 'fr' => '8-18']);
for ($i = 0; $i < 60; $i++) $neu('2027-01-14', sprintf('%02d:%d0', 8 + intdiv($i, 6), $i % 6), ['nummer' => '', 'vorname' => 'P' . $i, 'nachname' => 'Muster', 'geburtsdatum' => '1960-01-01'], ['handy' => '0171 ' . (6000000 + $i)]);
$aus(['wann' => 'tag', 'von' => '2027-01-14']); $auf('2027-01-12', '09:03'); check(Absage::lauf($k) === 40, 'noch zwei Tage Zeit: 40 in der ersten Stunde'); $ergebnis(true); $auf('2027-01-12', '10:04'); check(Absage::lauf($k) === 20, 'der Rest danach');

// ==== Einzelne Absage: Wer sagt ab? =====================================================================================================
$k = $praxis(); $a = $neu('2027-01-14', '08:00', OTTO); $b = $neu('2027-01-14', '08:10', OTTO); Speicher::schreiben(static fn() => Anliegen::verbinden('v1', $a, ''));
[$text] = $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => 'praxis']); check($text === 'Termin abgesagt. Bitte anrufen: keine Handynummer. Der Patient steht in der Telefonliste.' && Ausfall::still($a) && $grund($a) === 'keine Handynummer' && Ausfall::laufende() === [] && Ausfall::trifft(uhr('2027-01-14', '08:00'), uhr('2027-01-14', '08:10')) === [], $text);
[$text] = $tun(['aktion' => 'absagen', 'id' => (string)$b, 'von' => 'praxis']); check(str_contains($text, 'Telefonliste') && Telefonliste::zahlen()['offen'] === 2, 'auch ohne Anliegen im Telefon');
Termine::zurueckholen($k, $a, 'x'); check(!Ausfall::still($a) && Telefonliste::zahlen()['offen'] === 1, 'zurückgeholt');
$r = PraxisherzKalender\Rueckgaengig::offen($k, 'carla'); check($r['text'] === 'Termin abgesagt.', json_encode($r)); $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]); check($stand($b) === 'gebucht' && Telefonliste::zahlen()['offen'] === 0, 'Rückgängig nimmt auch die Zeile zurück');
// Ging eine SMS hinaus, ist nichts zu klären („abgesagt von …“ im Telefon); erst wenn sie scheitert, steht der Patient in der Liste
$c = $neu('2027-01-14', '08:20', MAX, ['handy' => '0170 1234567']); Speicher::schreiben(static fn() => Anliegen::verbinden('v2', $c, ''));
[$text] = $tun(['aktion' => 'absagen', 'id' => (string)$c, 'von' => 'praxis']); check($text === 'Termin abgesagt.' && !Ausfall::still($c) && Telefonliste::zahlen()['offen'] === 0 && count($ausgang()) === 1 && str_ends_with($ausgang()[0]['text'], 'entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel') && is_file(Absage::marke()), 'mit SMS: ' . $text);
$ergebnis(false); Absage::lauf($k); check(Ausfall::still($c) && Telefonliste::zahlen()['offen'] === 1 && $grund($c) === 'SMS ging nicht hinaus', 'SMS gescheitert: jetzt in der Liste');
// Ohne Nummer am Termin zählt die hinterlegte, dann die E-Mail; „Rückgängig“ hält beides an
$leeren(); $m = $neu('2027-01-14', '09:00', MAX); $e = $neu('2027-01-14', '09:10', EVA);
[$text] = $tun(['aktion' => 'absagen', 'id' => (string)$m, 'von' => 'praxis']); check($text === 'Termin abgesagt.' && Absage::wartet() && $ausgang() === [], $text); $auf('2027-01-12', '09:01'); check(Absage::lauf($k) === 1 && $ausgang()[0]['an'] === '+491701234567', 'hinterlegte Nummer');
$leeren(); [$text] = $tun(['aktion' => 'absagen', 'id' => (string)$e, 'von' => 'praxis']); check($text === 'Termin abgesagt. Der Patient bekommt eine E-Mail.' && PraxisherzKalender\Rueckgaengig::offen($k, 'carla')['text'] === 'Termin abgesagt. Die E-Mail wird gleich verschickt.', $text . json_encode(PraxisherzKalender\Rueckgaengig::offen($k, 'carla'), JSON_UNESCAPED_UNICODE));
$tun(['aktion' => 'rueckgaengig', 'id' => (string)PraxisherzKalender\Rueckgaengig::offen($k, 'carla')['id']]); $auf('2027-01-12', '09:05'); check(Absage::lauf($k) === 0 && $ausgang() === [] && $stand($e) === 'gebucht', 'E-Mail zurückgenommen');
$tun(['aktion' => 'absagen', 'id' => (string)$e, 'von' => 'praxis']); $auf('2027-01-12', '09:06'); check(Absage::lauf($k) === 1 && $ausgang()[0]['an'] === ['eva@example.org'] && Telefonliste::zahlen()['offen'] === 0, 'E-Mail; Max hat inzwischen einen neuen Termin, seine Zeile ist erledigt');
// Das Team wählt den Weg selbst; geht er nicht, steht der Patient in der Liste
foreach (['anruf' => 'Sie rufen selbst an', 'mail' => 'keine geprüfte E-Mail-Adresse', 'sms' => ''] as $weg => $warum) {
    $leeren(); $x = $neu('2027-01-14', '09:20', MAX, ['handy' => '0170 1234567']); [$text] = $tun(['aktion' => 'absagen', 'id' => (string)$x, 'von' => 'praxis', 'weg' => $weg]);
    check($warum === '' ? $text === 'Termin abgesagt.' && count($ausgang()) === 1 : $grund($x) === $warum && $ausgang() === [] && str_contains($text, 'Bitte anrufen: ' . $warum), $weg . ': ' . $text);
    $tun(['aktion' => 'rueckgaengig', 'id' => (string)PraxisherzKalender\Rueckgaengig::offen($k, 'carla')['id']]); Speicher::tun("UPDATE termine SET stand = 'verlegt' WHERE id = ?", [$x]); Speicher::tun('DELETE FROM zellen WHERE termin = ?', [$x]);
}
// Sagt der Patient ab: nie in die Telefonliste, nie eine Bitte um eine neue Zeit, auch nicht über den Link in einer früheren SMS
$ergebnis(true); Absage::lauf($k); $leeren(); $d = $neu('2027-01-14', '08:30', OTTO); Speicher::schreiben(static fn() => Anliegen::verbinden('v3', $d, ''));
foreach ([['selbst' => '1'], ['von' => 'patient'], []] as $mehr) { [$text] = $tun(['aktion' => 'absagen', 'id' => (string)$d] + $mehr); check($text === 'Termin abgesagt.' && !Ausfall::still($d) && Telefonliste::zahlen()['offen'] === 0 && $ausgang() === [] && Termine::aufWunsch($d), 'selbst abgesagt: ' . $text); Termine::zurueckholen($k, $d, 'x'); check(!Termine::aufWunsch($d) || $stand($d) === 'gebucht', 'zurückgeholt'); }
$f = $neu('2027-01-14', '08:40', MAX, ['handy' => '0170 1234567']); [$text] = $tun(['aktion' => 'absagen', 'id' => (string)$f, 'von' => 'patient', 'sms' => '1']);
check(count($ausgang()) === 1 && $ausgang()[0]['text'] === 'Guten Tag, Ihr Termin am Donnerstag, 14. Januar um 08:40 Uhr ist abgesagt. Ihre Praxis Dr. Beispiel', json_encode($ausgang(), JSON_UNESCAPED_UNICODE));
$ergebnis(false); Nachricht::abgleichen($k); Absage::lauf($k); check(Telefonliste::zahlen()['offen'] === 0, 'auch gescheitert: niemand ruft an');
Anliegen::abgleichen($k); $s = json_decode((string)file_get_contents("$dir/telefon/termine/v1.json"), true); check($s['stand'] === 'gebucht', 'Stand für das Telefon'); $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => 'patient']); Anliegen::abgleichen($k); $s = json_decode((string)file_get_contents("$dir/telefon/termine/v1.json"), true); check($s['stand'] === 'abgesagt' && $s['wer'] === 'Carla Muster' && !isset($s['still']), 'im Telefon „abgesagt von Carla Muster“: ' . json_encode($s));
$k = $praxis(); Speicher::tun("UPDATE terminarten SET online = 1, verschieben = 1 WHERE kennung = 'akut'"); Speicher::setzen('verschieben', '1'); Speicher::setzen('absagelink', '1'); Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k);
foreach (['patient', 'praxis'] as $von) {
    $leeren(); $a = $neu('2027-01-12', $von === 'patient' ? '10:00' : '10:10', MAX, ['terminart' => 'akut', 'handy' => '0170 1234567']); Speicher::schreiben(static fn() => Termine::linkGeben($k, $a)); $c = Termine::absageCode($k, (string)Termine::eins($k, $a)['link']);
    $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => $von, 'sms' => '1']); $s = $ausgang()[0]['text'];
    check($von === 'patient' ? Termine::zumLink($c) === null && !str_contains($s, 'http') && !str_contains($s, 'Neue Zeit') : (int)(Termine::zumLink($c)['id'] ?? 0) === $a && str_contains($s, 'Neue Zeit wählen: https://www.example.org/?pt#' . $c), "$von: $s");
}

// ==== „Wir liegen zurück“ endet, Löschfristen ==========================================================================================
$k = $praxis(); Verzug::einschalten(true); Verzug::setzen($k, 30, 'x'); $a = $neu('2027-01-12', '10:00', OTTO); $b = $neu('2027-01-12', '10:10'); [$id] = $aus(); check(Verzug::heute() === null, 'Verzug zu Ende');
$auf('2027-01-12', '09:03'); Absage::lauf($k); $ergebnis(true); Absage::lauf($k); $n = $neu('2027-01-13', '08:00');
Speicher::setzen('aufbewahren', '1');
$auf('2027-01-20', '03:00'); Pflege::lauf($k); check($stand($a) === 'abgesagt' && Telefonliste::zahlen()['offen'] === 1, 'offene Zeile hält ihren Termin, auch wenn der neue zuerst geht');
$auf('2027-02-20', '03:00'); Pflege::lauf($k);
foreach (['termine', 'telefonliste', 'ausfall_termine', 'ausfaelle', 'nachrichten', 'personen'] as $tabelle) check(Speicher::zahl("SELECT COUNT(*) FROM $tabelle") === 0, "$tabelle ist nach der Frist leer: " . json_encode(Speicher::zeilen("SELECT * FROM $tabelle LIMIT 2")));
check(Speicher::zahl("SELECT COUNT(*) FROM einstellungen WHERE name LIKE 'ausfall_rueck.%'") === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'nichts bleibt übrig');

echo "ok ausfall\n";
