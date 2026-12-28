<?php
declare(strict_types=1);
// Terminerinnerung: Vorgabe aus, Einwilligung, Wege, Zeitpunkt und Umstellung der Uhr, Nachholen, kurzfristig, nie doppelt, Störung, Menge, Wortlaut und Länge, Anzeige am Termin,
// mündliche Zustimmung, Zahlen in den Einstellungen, Vorbereitung. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absagelink, Aenderlink, Aktionen, Ansicht, Bon, Erinnerung, ErinnerungAnsicht, Angaben, Hinweise, Nachricht, Online, Pflege, Speicher, Terminarten, Termine, Verschieben, Zeit};

const TEXTE = ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']];
$jetzt = Zeit::$jetzt;
$ausgang = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
$leeren = static function (): void { array_map('unlink', glob($GLOBALS['dir'] . '/ausgang/*') ?: []); };
$auf = static function (string $tag, string $uhr): void { Zeit::$jetzt = uhr($tag, $uhr); };
$db = static function (string $sql): void { (new PDO('sqlite:' . $GLOBALS['dir'] . '/patienten/patienten.sqlite'))->exec($sql); Verzeichnis::zuruecksetzen(); };
/** Frische Praxis; Eva und Max stehen im Verzeichnis */
$praxis = static function (array $mehr = [], array $texte = []) use ($jetzt): PraxisherzModul {
    global $dir, $wp;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], $mehr + ['texte' => $texte + TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = $jetzt;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567', 'email' => 'max@example.org'], 'patient');
    Verzeichnis::speichern(0, ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01', 'handy' => '0171 7654321'], 'patient');
    ErinnerungAnsicht::$modul = $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $GLOBALS['B'] = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
    Terminarten::zeitenSpeichern($k, $GLOBALS['B'], ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
    return $k;
};
$tun = static function (array $in) use (&$k): array { return Aktionen::tun($k, $in, 'carla', 'Carla Muster'); };
const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
$neu = static function (string $tag, string $uhr, array $patient = MAX, array $mehr = []) use (&$k): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'schon' => 1], 'Carla')['id']; };
$an = static function (array $mehr = []) use ($tun): array { return $tun($mehr + ['aktion' => 'erinnerung-speichern', 'an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => [$GLOBALS['B']]]); };
$lage = static function (int $id) use (&$k): array { return Erinnerung::lage($k, (array)Termine::eins($k, $id)); };
$zeile = static function (int $id) use (&$k): string { return strip_tags(ErinnerungAnsicht::zeile((array)Termine::eins($k, $id))); };
$ja = "UPDATE patienten SET einw_erinnerung = 'ja'";

// ---- Vorgabe aus: nichts geht hinaus, nichts steht am Termin ----
$k = $praxis(); $db($ja);
$t = $neu('2027-01-15', '08:00');
$auf('2027-01-14', '10:00');
check(!Erinnerung::an() && Erinnerung::lauf($k) === 0 && $ausgang() === [] && $lage($t)['art'] === '' && !is_file(Erinnerung::marke()) && Erinnerung::pruefwert() === '', 'Vorgabe: aus');
Zeit::$jetzt = $jetzt;

// ---- Einschalten ----
foreach ([['tage' => '3'], ['weg' => 'brief'], ['uhr' => '7'], ['uhr' => '19'], ['uhr' => 'x'], ['arten' => []], ['arten' => ['gibtsnicht']]] as $falsch) scheitert(fn() => $an($falsch), InvalidArgumentException::class, json_encode($falsch));
check($an() === ['Die Erinnerung ist an. Sie gilt auch für Termine, die schon vergeben sind.', '/einstellungen#erinnerung'] && $an()[0] === 'Gespeichert.' && is_file(Erinnerung::marke()), 'eingeschaltet, Marke für den Dienst');
check(ErinnerungAnsicht::wert() === 'An, 1 Tag vorher ab 10 Uhr' && Terminarten::eine('akut')['erinnerung'] === '[]' && Terminarten::eine($GLOBALS['B'])['erinnerung'] === '[1]', 'nur die angehakte Terminart');
scheitert(fn() => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']), ['aktion' => 'erinnerung-speichern'], 'ben', 'Ben'), InvalidArgumentException::class, 'nur mit dem Recht „einstellen“');
check($zeile($t) === 'wird am Do 14.01. ab 10 Uhr erinnert', $zeile($t));

// ---- Zeitpunkt, Nachtruhe, einmal, Wortlaut; am Termin steht es danach ----
$auf('2027-01-14', '09:55'); check(Erinnerung::lauf($k) === 0, 'vor der Uhrzeit nichts');
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 1 && Erinnerung::lauf($k) === 0, 'genau einmal');
$s = $ausgang();
check(count($s) === 1 && $s[0]['an'] === '+491701234567' && $s[0]['text'] === 'Guten Tag, wir erinnern an Ihren Termin am Freitag, 15. Januar um 08:00 Uhr. Ihre Praxis Dr. Beispiel', json_encode($s, JSON_UNESCAPED_UNICODE));
check($zeile($t) === 'heute erinnert', $zeile($t));
$auf('2027-01-15', '07:30'); check($zeile($t) === 'am Do 14.01. erinnert', 'auch am Tag selbst: ' . $zeile($t));
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM erinnerungen')), '1701234567'), 'keine Nummer in der Tabelle');

// ---- Einwilligung, Wege, unsichere Nummern ----
$fall = static function (string $was, callable $vorher, string $soll, array $mehr = [], array $einst = []) use (&$k, $praxis, $db, $neu, $an, $auf, $ausgang, $zeile, $ja): array {
    $k = $praxis(); $db($ja); $an($einst);
    $vorher($db);
    $t = $neu('2027-01-15', '08:00', MAX, $mehr);
    $z = $zeile($t);
    $auf('2027-01-14', '10:00');
    $n = Erinnerung::lauf($k); $s = $ausgang();
    if ($soll === 'sms' || $soll === 'mail') { check($n === 1 && ($s[0]['art'] ?? '') === $soll && $z === 'wird am Do 14.01. ab 10 Uhr erinnert', "$was: " . json_encode([$z, $s], JSON_UNESCAPED_UNICODE)); return $s[0]; }
    check($n === 0 && $s === [] && $z === ($soll === '' ? '' : "keine Erinnerung: $soll"), "$was: " . json_encode([$z, $s], JSON_UNESCAPED_UNICODE));
    check(Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0, "$was: nichts beansprucht");
    return [];
};
$nichts = static function (): void {};
$fall('hinterlegte Nummer', $nichts, 'sms');
$fall('Nummer am Termin ist die hinterlegte', $nichts, 'sms', ['handy' => '0170 1234567']);
$fall('noch nichts vermerkt', static fn($db) => $db("UPDATE patienten SET einw_erinnerung = ''"), 'noch nicht zugestimmt');
$fall('möchte keine', static fn($db) => $db("UPDATE patienten SET einw_erinnerung = 'nein'"), 'möchte keine');
$m = $fall('keine SMS, aber E-Mail', static fn($db) => $db("UPDATE patienten SET einw_sms = 'nein'"), 'mail');
check($m['an'] === ['max@example.org'] && $m['betreff'] === 'Ihr Termin in unserer Praxis' && str_starts_with($m['text'], "Guten Tag,\n\nwir erinnern an Ihren Termin am Freitag, 15. Januar um 08:00 Uhr.\n\nHaben Sie Fragen? Rufen Sie uns an: 030 23125100\n\n") && !str_contains($m['text'], 'Blutabnahme'), json_encode($m, JSON_UNESCAPED_UNICODE));
$fall('keine SMS, keine E-Mail', static fn($db) => $db("UPDATE patienten SET einw_sms = 'nein', email = ''"), 'möchte keine SMS');
$fall('kein Weg hinterlegt', static function ($db) { $db("UPDATE patienten SET handy = '', email = ''"); $db('DELETE FROM telefone'); }, 'keine hinterlegte Handynummer oder E-Mail');
$fall('E-Mail zuerst', $nichts, 'mail', [], ['weg' => 'mail']);
$fall('E-Mail abgelehnt', static fn($db) => $db("UPDATE patienten SET einw = 'nein'"), 'sms', [], ['weg' => 'mail']);
$fall('andere Nummer am Termin', static fn($db) => $db("UPDATE patienten SET email = ''"), 'am Termin steht eine andere Handynummer', ['handy' => '0172 9998887']);
$fall('Verzeichnis fehlt', static function () { PraxisherzPatienten::$ordner = '/nirgends'; }, '');
// Nummer steht auch bei einem Heim
$k = $praxis(); $db($ja . ", email = ''"); Verzeichnis::speichern(0, ['name' => 'Pflegeheim Beispiel', 'telefon' => '0170 1234567'], 'fest'); $an();
$t = $neu('2027-01-15', '08:00', MAX, ['handy' => '0170 1234567']);
check($zeile($t) === 'keine Erinnerung: Nummer gehört auch jemand anderem', $zeile($t));

// ---- Kurzfristig, verlegt, nachholen, zu spät, abgesagt ----
$k = $praxis(); $db($ja); $an();
check($zeile($neu('2027-01-13', '09:00')) === 'keine Erinnerung: Termin war kurzfristig', 'morgen: kurzfristig');
$t = $neu('2027-01-15', '09:00', EVA);
$auf('2027-01-14', '09:30');
$n = Termine::verlegen($k, $t, ['tag' => '2027-01-15', 'uhr' => '10:00', 'schon' => 1], 'x')['id'];
check($zeile($n) === 'keine Erinnerung: Termin war kurzfristig' && $lage($t)['art'] === '', 'verlegt: Die Bestätigung war gerade erst da');
Termine::verlegenZurueck($k, $n, 'x');
$auf('2027-01-14', '10:05'); check(Erinnerung::lauf($k) === 1, 'zurückgenommen: Der alte Termin wird wieder erinnert');
$t = $neu('2027-01-19', '11:00', MAX);
$auf('2027-01-18', '20:05'); check(Erinnerung::lauf($k) === 0 && $lage($t)['art'] === 'geplant', 'Server war aus; nach 20 Uhr ruht der Versand');
$auf('2027-01-19', '07:59'); check(Erinnerung::lauf($k) === 0, 'vor 8 Uhr auch');
$auf('2027-01-19', '08:00'); check(Erinnerung::lauf($k) === 1, 'nachgeholt bis drei Stunden vor dem Termin');
$t = $neu('2027-01-22', '08:30', MAX);
$auf('2027-01-22', '08:00'); check(Erinnerung::lauf($k) === 0 && $lage($t)['grund'] === 'war dafür zu spät' && $zeile($t) === '', 'zu spät; heute bleibt die Liste ruhig');
$t = $neu('2027-01-26', '08:30', MAX); Termine::absagen($k, $t, 'x');
$auf('2027-01-25', '10:00'); check(Erinnerung::lauf($k) === 0, 'abgesagt: nichts');
$k = $praxis(); $db($ja); $an(); $t = $neu('2027-01-15', '08:00');
$tun(['aktion' => 'erinnerung-speichern', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => [$GLOBALS['B']]]);
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 0 && !is_file(Erinnerung::marke()) && $zeile($t) === '', 'ausgeschaltet: sofort Schluss');

// ---- Eine Woche und einen Tag vorher; Umstellung der Uhr ----
$k = $praxis(); $db($ja); $an(['tage' => '7', 'uhr' => '9']);
$t = $neu('2027-01-29', '08:00');
$auf('2027-01-22', '09:00'); check(Erinnerung::lauf($k) === 1 && $zeile($t) === 'wird am Do 28.01. ab 9 Uhr erinnert', $zeile($t));
$auf('2027-01-28', '09:00'); check(Erinnerung::lauf($k) === 1 && count($ausgang()) === 2, 'zwei Stufen, zwei Erinnerungen');
check(array_column(Speicher::zeilen('SELECT stufe FROM erinnerungen ORDER BY id'), 'stufe') == [7, 1], 'Stufen');
$t = $neu('2027-03-29', '09:00', EVA);                                                          // am 28.03. wird die Uhr vorgestellt
$auf('2027-03-22', '08:55'); check(Erinnerung::lauf($k) === 0, 'Sommerzeit: noch nicht'); $auf('2027-03-22', '09:00'); check(Erinnerung::lauf($k) === 1, 'eine Woche vorher, Ortszeit');
$auf('2027-03-28', '08:59'); check(Erinnerung::lauf($k) === 0, 'noch nicht'); $auf('2027-03-28', '09:00'); check(Erinnerung::lauf($k) === 1, 'am Tag der Umstellung um 9 Uhr Ortszeit');

// ---- Menge, Störung, Abbruch: frühester zuerst, höchstens zwei je Lauf, nie zweimal ----
$k = $praxis(); $db($ja); $an();
foreach (['09:00', '08:30', '08:00', '08:10'] as $u) $neu('2027-01-15', $u, $u < '08:20' ? MAX : EVA);
$auf('2027-01-14', '10:00');
check(Erinnerung::lauf($k) === 2 && array_column(Speicher::zeilen('SELECT t.beginn FROM erinnerungen e JOIN termine t ON t.id = e.termin ORDER BY e.id'), 'beginn') == [uhr('2027-01-15', '08:00'), uhr('2027-01-15', '08:10')], 'die beiden frühesten');
foreach (glob("$dir/ausgang/*.json") as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => 'fehler', 'meldung' => 'Monatsgrenze erreicht.'])); unlink($f); }
$auf('2027-01-14', '10:05'); check(Erinnerung::lauf($k) === 0, 'gestört: Pause');
$t = (int)Speicher::zeile('SELECT termin FROM erinnerungen ORDER BY id LIMIT 1')['termin'];
check($zeile($t) === 'Erinnerung nicht verschickt' && str_contains(ErinnerungAnsicht::zeile((array)Termine::eins($k, $t)), 'title="Monatsgrenze erreicht."'), 'rot am Termin');
$h = Hinweise::liste($k, ['kalender' => true], '/kalender');
$h = array_values(array_filter($h, static fn(array $x): bool => $x['titel'] === 'Erinnerungen nicht verschickt'));
check(count($h) === 1 && $h[0]['text'] === '2 Termine, zuerst Fr 15.01.' && $h[0]['stufe'] === 'warn' && $h[0]['link'] === '/kalender/?tag=2027-01-15' && !str_contains(json_encode($h), 'Mustermann'), json_encode($h, JSON_UNESCAPED_UNICODE));
$auf('2027-01-14', '11:05'); check(Erinnerung::lauf($k) === 1 && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 3, 'nach einer Stunde eine als Probe');
foreach (glob("$dir/ausgang/*.json") as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', '{"stand":"gesendet","meldung":""}'); unlink($f); }
$auf('2027-01-14', '11:10'); check(Erinnerung::lauf($k) === 1 && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 4, 'es geht wieder: Der Rest folgt, Gescheitertes nie von selbst');
Termine::angabenAendern($k, $t, ['anliegen' => [], 'handy' => '0170 1234567'], 'x'); Nachricht::senden($k, $t, 'neu', 'x');
check($lage($t)['art'] === '' && str_starts_with(array_values(array_filter(Hinweise::liste($k, ['kalender' => true], ''), static fn(array $x): bool => $x['titel'] === 'Erinnerungen nicht verschickt'))[0]['text'], '1 Termin am '), 'das Team hat selbst eine SMS geschickt: erledigt');
// Beansprucht und abgestürzt: bleibt „nicht verschickt“
$k = $praxis(); $db($ja); $an(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00');
Speicher::tun("INSERT INTO erinnerungen(termin, stufe, weg, stand, zeit) VALUES(?, 1, 'sms', 'wartet', ?)", [$t, Zeit::jetzt()]);
check(Erinnerung::lauf($k) === 0, 'schon beansprucht'); $auf('2027-01-14', '10:20'); check(Erinnerung::lauf($k) === 0 && $lage($t)['art'] === 'fehler' && $ausgang() === [], 'Abbruch dazwischen: keine zweite');

// ---- Online gebucht und niemand hat geprüft, wer das ist: nur, wenn er beim Buchen „Ja“ gesagt hat; an seine Nummer, ohne Name und Terminart ----
$k = $praxis(); $db($ja); $an(['arten' => ['akut', $GLOBALS['B']]]);
$t = $neu('2027-01-15', '10:00', MAX, ['terminart' => 'akut']);
Speicher::tun("UPDATE termine SET quelle = 'homepage', sicher = 0, daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+491701234567', 'handy_von' => 'patient']), 'termin'), $t]);
check($lage($t)['grund'] === 'hat beim Buchen nicht zugestimmt', json_encode($lage($t), JSON_UNESCAPED_UNICODE));
$sagt = static function (?string $ja) use ($k, $t): void { Speicher::tun("UPDATE termine SET daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+491701112223', 'handy_von' => 'patient'] + ($ja === null ? [] : ['erinnern' => $ja])), 'termin'), $t]); };
$sagt('nein'); check($lage($t)['grund'] === 'möchte keine', 'nein gilt');
$sagt('ja'); $w = Erinnerung::wohin($k, (array)Termine::eins($k, $t) + ['sicher' => 0]); check($lage($t)['art'] === 'geplant' && $w['weg'] === 'sms' && $w['an'] === '+491701112223', json_encode($w));
verbinden($dir, [], [], ['texte' => ['nennen' => ['name', 'termin']] + TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
$x = Erinnerung::text(modul($dir), (array)Termine::eins($k, $t)); check(str_contains($x, 'am Freitag, 15. Januar') && !str_contains($x, 'Muster') && !str_contains($x, '('), 'neutral an eine nicht hinterlegte Nummer: ' . $x);
check(Erinnerung::fuerHomepage((array)Terminarten::eine('akut')) === ['erinnern' => 1] && Erinnerung::fuerHomepage(['erinnerung' => '[]']) === [], 'das Formular fragt nur, wenn erinnert wird');
[, $d] = Angaben::online(['erinnern' => true], 'akut', '2027-01-15'); [, $d2] = Angaben::online(['erinnern' => 'ja'], 'akut', '2027-01-15'); check($d['erinnern'] === 'ja' && !isset($d2['erinnern']), 'nur ja oder nein');
$sagt(null);
Speicher::tun('UPDATE termine SET sicher = 1 WHERE id = ?', [$t]); check($lage($t)['art'] === 'geplant', 'sicher: ja');

// ---- Mündliche Zustimmung: am Termin und beim Vergeben ----
$k = $praxis(); $an(); $t = $neu('2027-01-15', '08:00');
$menue = ErinnerungAnsicht::menue((array)Termine::eins($k, $t)); ErinnerungAnsicht::zeile((array)Termine::eins($k, $t));
check(str_contains($menue, 'Hat Erinnerungen zugestimmt') && str_contains($menue, 'Dürfen wir Sie per SMS oder E-Mail an Termine erinnern?'), $menue);
check($tun(['aktion' => 'erinnerung-ja', 'id' => $t, 'von_tag' => '2027-01-15']) === ['Zustimmung zu Erinnerungen eingetragen.', '/?tag=2027-01-15&id=' . $t], 'ein Klick');
check($zeile($t) === 'Erinnerung: zugestimmt, wird eingetragen' && !str_contains(ErinnerungAnsicht::menue((array)Termine::eins($k, $t)), 'zugestimmt'), 'bis die Basis es übernimmt: ' . $zeile($t));
$auf('2027-01-14', '10:00'); check(Erinnerung::lauf($k) === 0, 'die Meldung allein genügt nie für den Versand'); Zeit::$jetzt = $jetzt;
$m = json_decode((string)file_get_contents(glob("$dir/meldungen/*.json")[0]), true);
check($m['einwilligung_erinnerung'] === 'ja' && $m['einw_quelle'] === 'muendlich' && $m['wer'] === 'Carla Muster' && $m['patient']['nummer'] === '4711', json_encode($m));
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); Verzeichnis::melden($m, 'kalender'); array_map('unlink', glob("$dir/meldungen/*")); Verzeichnis::zuruecksetzen();
ErinnerungAnsicht::zeile((array)Termine::eins($k, $t));
check($zeile($t) === 'wird am Do 14.01. ab 10 Uhr erinnert', 'die Basis hat es übernommen: ' . $zeile($t));
check(Erinnerung::patient($k, MAX) === 'ja' && Erinnerung::patient($k, EVA) === 'frage' && Erinnerung::patient($k, ['nachname' => 'Unbekannt']) === '', 'beim Vergeben');
$db("UPDATE patienten SET einw_erinnerung = 'nein' WHERE nummer = '12'");
check(Erinnerung::patient($k, EVA) === 'nein' && str_contains(Erinnerung::zustimmen($k, EVA, 'x'), 'möchte keine') && glob("$dir/meldungen/*") === [], 'ein „möchte keine“ überschreibt der Klick nie');
$db("UPDATE patienten SET einw_erinnerung = '' WHERE nummer = '12'");
Terminarten::speichern($k, $GLOBALS['B'], ['vorbereitung' => 'Bitte nüchtern kommen']);
[$m] = $tun(['aktion' => 'vergeben', 'terminart' => $GLOBALS['B'], 'tag' => '2027-01-20', 'uhr' => '08:00', 'patient' => EVA, 'erinnern_ja' => '1']);
check($m === 'Termin vergeben. Zustimmung zu Erinnerungen eingetragen. Bitte sagen: Bitte nüchtern kommen.' && count(glob("$dir/meldungen/*.json")) === 1, $m);

// ---- Vorbereitung: beim Team und auf dem Zettel, nie in einer Nachricht ----
$t = (array)Termine::eins($k, $t);
check(str_contains(ErinnerungAnsicht::sagen((array)Terminarten::eine($GLOBALS['B'])), 'Bitte sagen: <strong>Bitte nüchtern kommen</strong>') && str_contains(ErinnerungAnsicht::menue($t), 'Bitte nüchtern kommen'), 'beim Vergeben und im Menü');
foreach (['neu', 'verlegt', 'absage'] as $art) check(!str_contains(Nachricht::text($k, $t, $art, true), 'nüchtern'), "nie in der SMS: $art");
foreach (['sms', 'mail'] as $weg) check(!str_contains(Erinnerung::text($k, $t, $weg), 'nüchtern'), "nie in der Erinnerung: $weg");
check(str_contains((string)mb_convert_encoding(Bon::daten($t, 'Praxis Dr. Beispiel', '030 23125100', 80, 'Bitte nüchtern kommen.'), 'UTF-8', 'CP850'), 'Bitte beachten: Bitte nüchtern kommen.') && !str_contains(Bon::daten($t, 'Praxis Dr. Beispiel', '', 80), 'beachten'), 'eigene Zeile auf dem Zettel');

// ---- Wortlaut mit Link: höchstens 160 Zeichen, am ganzen Jahr gleich, kein Satzzeichen hinter dem Link ----
$k = $praxis();
Online::schritt($k); bote(['plugin' => '0.19.0']); Online::schritt($k);
check(Absagelink::gilt($k), Absagelink::fehlt($k));
$t = ['tag' => '2027-01-15', 'uhr' => '08:00', 'terminart' => $GLOBALS['B'], 'art_name' => 'Blutabnahme', 'patient' => MAX];
$text = Erinnerung::text($k, $t);
check(preg_match('~^Ihr Termin ist am Freitag, 15\. Januar um 08:00 Uhr\. Absagen: https://www\.example\.org/\?pt#…{26} Ihre Praxis Dr\. Beispiel$~u', $text) === 1 || preg_match('~^Wir erinnern an Ihren Termin am Freitag, 15\. Januar um 08:00 Uhr\. Absagen: https://www\.example\.org/\?pt#…{26} Ihre Praxis Dr\. Beispiel$~u', $text) === 1, $text);
foreach ([[], ['nennen' => ['name', 'termin']]] as $mehr) foreach (['https://www.example.org', 'https://a.example', 'https://www.praxis-mit-langem-namen.example.org'] as $adresse) foreach ([0, 1] as $darf) {
    Speicher::setzen('online_adresse', $adresse);
    Speicher::tun("UPDATE terminarten SET online = CAST(? AS INTEGER), verschieben = CAST(? AS INTEGER) WHERE name = 'Blutabnahme'", [$darf, $darf]);
    verbinden($dir, [], [], ['texte' => $mehr + TEXTE]); $k2 = modul($dir);
    $formen = [];
    for ($monat = 1; $monat <= 12; $monat++) foreach (['8:05', '10:30'] as $uhr) {
        $tag = sprintf('2027-%02d-%02d', $monat, 2 * $monat);
        Zeit::$jetzt = uhr($tag, '08:00') - 86400;
        $s = Erinnerung::text($k2, ['tag' => $tag, 'uhr' => $uhr] + $t, 'sms', Aenderlink::platz($t));
        check(mb_strlen($s) <= 160 && !preg_match('~\?pt#\S*[.,;:]~u', $s) && !str_contains($s, '.,') && str_contains($s, Zeit::satz($tag, $uhr)), mb_strlen($s) . " $s");
        check($darf || !str_contains($s, 'Ändern'), "Ändern nur, wo es geht: $s");
        $formen[str_replace(Zeit::satz($tag, $uhr), '#', $s)] = 1;
    }
    check(count($formen) === 1, json_encode(array_keys($formen), JSON_UNESCAPED_UNICODE));
}
Zeit::$jetzt = $jetzt;
Speicher::setzen('online_adresse', 'https://a.example'); Speicher::tun('UPDATE terminarten SET online = 1, verschieben = 1');
verbinden($dir, [], [], ['texte' => ['praxis' => ['name' => 'Praxis Muster']] + TEXTE]);
check(str_contains($s = Erinnerung::text(modul($dir), $t), 'erinnern an Ihren Termin') && str_contains($s, 'Ändern oder absagen: https://a.example/?pt#'), 'kurze Adresse: ' . $s);
verbinden($dir, [], [], ['texte' => ['nennen' => ['name', 'termin']] + TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]); $k = modul($dir);
$s = Erinnerung::text($k, $t, 'mail');
check(str_contains($s, 'Mustermann') && str_contains($s, '(Blutabnahme)') && str_contains($s, 'Ändern oder absagen: '), 'E-Mail mit Name und Terminart, wenn erlaubt: ' . $s);
// Vorschau = verschickter Text, der Link gilt
Speicher::setzen('online_adresse', 'https://www.example.org'); $db($ja); $an(); $leeren();
$id = $neu('2027-01-15', '08:00', EVA); $auf('2027-01-14', '10:00'); bote(['plugin' => '0.19.0', 'zeit' => Zeit::jetzt()]); $wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.19.0']);
check(Erinnerung::lauf($k) === 1, 'verschickt'); $s = array_values(array_filter($ausgang(), static fn(array $x): bool => $x['art'] === 'sms'))[0]['text'];
check(preg_match('~\?pt#([A-Za-z0-9_-]{22})[A-Za-z0-9_-]{4} ~', $s, $m) === 1 && preg_replace('~#[A-Za-z0-9_-]{26}~', '#' . str_repeat('…', 26), $s) === Erinnerung::text($k, (array)Termine::eins($k, $id)), 'Vorschau = verschickt: ' . $s);
sagtAb($m[1]); Online::schritt($k); check(Termine::eins($k, $id)['stand'] === 'abgesagt', 'der Link in der Erinnerung gilt');
Zeit::$jetzt = $jetzt;

// ---- Zahlen in den Einstellungen; ohne Verbindung gesperrt; Löschen mit dem Termin ----
$k = $praxis(); $an(); $db("UPDATE patienten SET einw_erinnerung = 'ja' WHERE nummer = '4711'");
$neu('2027-01-15', '08:00'); $neu('2027-01-15', '08:10', EVA); $neu('2027-01-13', '08:00'); $neu('2027-01-25', '08:00');
$db("UPDATE patienten SET einw_erinnerung = 'ja', email = '', handy = '' WHERE nummer = '12'"); $db("DELETE FROM telefone WHERE rid = (SELECT rid FROM patienten WHERE nummer = '12')");
check(Erinnerung::zahlen($k)[$GLOBALS['B']]['1'] === ['ja' => 1, 'einw' => 0, 'ohne' => 1, 'zeit' => 1], json_encode(Erinnerung::zahlen($k)));
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = str_repeat('b', 64);
$h = ErinnerungAnsicht::fold($k);
check(str_contains($h, 'In den nächsten 7 Tagen 3 Termine: 1 Patient wird erinnert, 2 nicht (1 ohne hinterlegte Handynummer oder E-Mail, 1 zu kurzfristig).') && !str_contains($h, 'Beispiel, Eva') && str_contains($h, 'Akuttermin <small class="muted">meist zu kurzfristig</small>'), strip_tags($h));
verbinden($dir, [], [], ['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => false, 'mail' => false]]); $aus = modul($dir);
check(Erinnerung::lauf($aus) === 0 && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0, 'Verbindung fehlt: nichts beansprucht');
$k = $praxis(['nachrichten' => ['ausgang' => '', 'sms' => false, 'mail' => false]]);
check(str_contains(ErinnerungAnsicht::fold($k), 'Bitte zuerst SMS oder E-Mail einrichten') && str_contains(ErinnerungAnsicht::fold($k), ' disabled>'), 'gesperrt mit Grund');
scheitert(fn() => $an(), InvalidArgumentException::class, 'ohne Verbindung nicht einzuschalten');
$k = $praxis(); $db($ja); $an(); $neu('2027-01-15', '08:00'); $auf('2027-01-14', '10:00'); Erinnerung::lauf($k); $auf('2027-02-20', '10:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, 'gelöscht mit dem Termin');

// ---- Daten aus einer Sicherung: Was schon hinaus sein kann, wartet; nach der Bestätigung wird nichts nachgeholt ----
$k = $praxis(); $db($ja); $an(['tage' => '7']); $t = $neu('2027-01-20', '08:00'); $auf('2027-01-10', '08:00'); $t = $neu('2027-01-20', '08:10', EVA); $auf('2027-01-13', '09:00');
$wartet = static fn(int $id): array => (array)Speicher::zeile('SELECT stand, meldung FROM nachrichten WHERE termin = ? ORDER BY id DESC LIMIT 1', [$id]);
Nachricht::vormerken($t, 'neu', 'Telefon'); $halt = PraxisherzKalender\Sicherungshalt::datei(); file_put_contents($halt, Zeit::jetzt() . "\n");
$auf('2027-01-13', '10:05'); $leeren(); $spaeter = $neu('2027-01-20', '08:20'); Nachricht::vormerken($spaeter, 'neu', 'Telefon');
check(PraxisherzKalender\Sicherungshalt::was() === ['Terminerinnerungen', 'wartende Bestätigungen und Absagen'] && str_contains(Ansicht::sicherungshalt($k, '/'), 'Terminerinnerungen und wartende Bestätigungen und Absagen angehalten.'), json_encode(PraxisherzKalender\Sicherungshalt::was()));
check(Erinnerung::lauf($k) === 0 && $ausgang() === [] && $lage($t)['am'] === uhr('2027-01-19', '10:00'), 'angehalten: keine Erinnerung; die nächste Stufe bleibt geplant');
$auf('2027-01-13', '10:10'); Nachricht::online($k);
check(count($ausgang()) === 1 && $wartet($t)['stand'] === 'wartet' && Speicher::zeile('SELECT job FROM nachrichten WHERE termin = ?', [$spaeter])['job'] !== '', 'die Bestätigung aus der Sicherung wartet, eine neue geht hinaus');
$admin = modul($dir, ['PRAXISHERZ_ROLLE' => 'admin']); Aktionen::tun($admin, ['aktion' => 'sicherung-geprueft'], 'anna', 'Anna'); $leeren();
check(!is_file($halt) && $wartet($t) === ['stand' => 'fehler', 'meldung' => PraxisherzKalender\Absage::UNKLAR] && Nachricht::gescheitert() === [$t], 'geprüft: das Team sieht, was ungeklärt ist');
$auf('2027-01-13', '10:20'); Nachricht::online($k); check(Erinnerung::lauf($k) === 0 && $ausgang() === [], 'nichts nachgeholt');
$auf('2027-01-19', '10:00'); check(Erinnerung::lauf($k) > 0, 'die nächste Stufe kommt wieder');
$k = $praxis(); $db($ja); $an(); $t = $neu('2027-01-15', '08:00'); $auf('2027-01-14', '11:00'); touch(PraxisherzKalender\Sicherungshalt::datei());
check($lage($t)['grund'] === Erinnerung::SICHERUNG && PraxisherzKalender\Sicherungshalt::bis() === PHP_INT_MAX, 'am Termin steht, warum');
Zeit::$jetzt = $jetzt;
echo "Terminerinnerung, Zustimmung, Vorbereitung: ok\n";
