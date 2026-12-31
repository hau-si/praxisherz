<?php
declare(strict_types=1);
// Akuttermine online, Seite des Kalenders: Angebot, Holen, Buchungen und Absagen aus dem Austauschordner, SMS im gemeinsamen Takt, Anhalten, Umstellung der Datenbank,
// Abbruch nach jedem Schritt und die Prüfregel „nach außen immer gleich“. Das Modul Homepage ist hier nachgestellt; den ganzen Weg prüft modules/homepage/tests/termin.php.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Absagelink, Belegt, Frei, Klaeren, Kontakt, Nachricht, Oeffnung, Online, Speicher, T2medSperre, Tagessperre, Terminarten, Termine, Woerter, Zeit};

$dir = einrichten();
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$paket = Oeffnung::paket($k);

// ---- Kästchen ohne Termin (an die Homepage gegeben) gelten als belegt ----
Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art) VALUES(1, 0, ?, 'homepage')", [intdiv(uhr('2027-01-12', '10:05'), 300)]);
$p = array_column(Frei::tag('akut', '2027-01-12', $paket)['plaetze'], null, 'uhr');
check(!$p['10:05']['frei'] && $p['10:00']['frei'] && $p['10:10']['frei'], 'online angebotene Zeit ist fürs Team nicht frei');
scheitert(fn() => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '10:05'), 'patient' => MAX], 'x'), Belegt::class, 'nie doppelt vergeben');
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, 'nichts vergeben');
Speicher::tun('DELETE FROM zellen');

// ---- Nachgestelltes Modul Homepage mit Plugin: nimmt soll.json an, meldet ist.json, legt versiegelte Eingänge ab ----
mkdir("$dir/homepage", 0770);
Online::$austausch = "$dir/homepage";
$texte = static fn(array $mehr = []): array => ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']] + $mehr];
verbinden($dir, [], [], $texte());
/** Freie Zeiten des Teams. */
function team(string $tag = '2027-01-12', string $art = 'akut'): array { return array_values(array_map(static fn(array $p): string => $p['uhr'], array_filter(Frei::tag($art, $tag, Oeffnung::paket($GLOBALS['k']))['plaetze'], static fn(array $p): bool => $p['frei']))); }
function ausgang(): array { return array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []); }
function leeren(): void { array_map('unlink', glob($GLOBALS['dir'] . '/ausgang/*') ?: []); }
function gruende(): array { $g = array_column(Klaeren::offen(), 'grund'); sort($g); return $g; }
/** Nie zwei Termine und nie eine angebotene Zeit auf demselben Kästchen; jede angebotene Zeit hat genau ihre Kästchen. */
function stimmig(string $wo): void {
    foreach (Speicher::zeilen("SELECT * FROM online WHERE stand IN ('angeboten', 'wird_geholt')") as $z) foreach (json_decode($z['zellen'], true) as [$r, $s, $n]) {
        $da = Speicher::zeile('SELECT art, termin FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ?', [$r, $s, $n]);
        check($da && $da['termin'] === null && $da['art'] === 'homepage', "$wo: angebotene Zeit hat ihr Kästchen");
    }
    foreach (soll()['angebot'] ?? [] as $a) check(Speicher::zahl("SELECT COUNT(*) FROM online WHERE platz = ? AND stand IN ('angeboten', 'wird_geholt', 'gebucht', 'gesperrt')", [$a['platz']]) === 1, "$wo: nichts steht draußen, was hier nicht belegt ist");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE eingeschoben = 0 AND stand IN ('gebucht', 'vorgemerkt') AND id NOT IN (SELECT termin FROM zellen WHERE termin IS NOT NULL)") === 0, "$wo: jeder Termin hat Kästchen");
}
$jetzt = Zeit::$jetzt;

// ---- Einschalten: nur mit SMS, Zeiten und beiden Haken; Name und Zeit stehen dabei ----
Absagelink::setzen(false);
check(!is_file("$dir/homepage/soll.json") && Online::schritt($k) === 0 && !is_file(Online::marke()), 'alles aus: kein Angebot, kein Dienst');
Absagelink::setzen(true);
$ein = ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];
scheitert(fn() => Online::speichern($k, 'akut', ['gesperrt' => ''] + $ein, 'Dr. Beispiel'), InvalidArgumentException::class, 'ohne „in T2med gesperrt“');
scheitert(fn() => Online::speichern($k, 'akut', ['woerter' => ''] + $ein, 'Dr. Beispiel'), InvalidArgumentException::class, 'ohne geprüfte Wörter');
check(!Online::arten() && !T2medSperre::bestaetigt('akut') && !Online::woerterHaken(), 'nichts halb gespeichert');
foreach ([['vorlauf_tage' => '15'], ['vorlauf_min' => '4'], ['homepage_anteil' => '40'], ['vorlauf_tage' => 'x']] as $falsch) scheitert(fn() => Online::speichern($k, 'akut', $falsch + $ein, 'x'), InvalidArgumentException::class, 'geprüft: ' . key($falsch));
verbinden($dir, [], [], ['nachrichten' => ['sms' => false]] + $texte());
check(str_contains(scheitert(fn() => Online::speichern(modul($dir), 'akut', $ein, 'x'), InvalidArgumentException::class, 'ohne SMS'), 'SMS'), 'Grund: SMS');
verbinden($dir, [], [], $texte());
check(str_contains(Online::speichern($k, 'akut', $ein, 'Dr. Beispiel'), 'eingeschaltet'), 'eingeschaltet');
Terminarten::speichern($k, 'akut', ['aktiv' => 0]);
check(str_contains(Online::geht($k, 'akut'), 'ausgeschaltet') && str_contains(scheitert(fn() => Online::speichern($k, 'akut', $ein, 'x'), InvalidArgumentException::class, 'Terminart aus'), 'ausgeschaltet'), 'ausgeschaltete Terminart: nicht so tun, als stünden gleich Zeiten auf der Homepage');
Terminarten::speichern($k, 'akut', ['aktiv' => 1]);
Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
check(T2medSperre::bestaetigt('akut')['name'] === 'Dr. Beispiel' && Online::woerterHaken()['zeit'] === $jetzt && is_file(Online::marke()), 'Haken mit Name und Zeit, Dienst startet');
// Erst Kontakt, dann Kästchen: Solange die Homepage nicht antwortet, bleibt alles beim Team
check(soll()['angebot'] === [] && soll()['buchen'] === true && count(team()) === 12, 'ohne Kontakt keine Zeit vergeben');
check(Online::zustand($k)['art'] === 'wartet', 'Zustand: wartet');
bote(['plugin' => '0.15.0', 'ok' => false]);
Online::schritt($k);
check(soll()['angebot'] === [] && str_contains(Online::zustand($k)['text'], 'aktualisiert'), 'altes Plugin: noch nichts belegt');
bote(['tabellen' => false]);
Online::schritt($k);
check(soll()['angebot'] === [] && Online::zustand($k)['art'] === 'rot', 'Webspace ohne Tabellen: kein Angebot');
bote();
Online::schritt($k);
check(angebot() === ['10:05', '10:15', '10:25', '10:35', '10:45', '10:55'] && team() === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'], 'jede zweite Zeit online, die erste beim Team: ' . implode(' ', angebot()));
check(angebot('2027-01-13') === ['08:05', '08:15', '08:25', '08:35', '08:45', '08:55'] && angebot('2027-01-14') === [], 'heute und der nächste Termintag');
$a = soll()['angebot'][0];
check($a['ende'] - $a['beginn'] === 300 && $a['bis'] === $a['beginn'] - 900 && preg_match('/^[0-9]{10}\.[0-9]+$/D', $a['platz']) && count($a['zellen']) === 1, 'Aufbau einer Zeit');
stimmig('Angebot');
bote();
check(Online::zustand($k) === ['art' => 'an', 'text' => 'Online buchbar. Letzter Kontakt zur Homepage 09:00.'], 'Zustand: ' . Online::zustand($k)['text']);
$s = soll();
check($s['texte']['telefon'] === '030 23125100' && in_array('atemnot', $s['texte']['notfall'], true) && $s['texte']['krise'] && $s['texte']['anlaesse'][0]['woerter'], 'Texte und Wörter');
check(!str_contains(json_encode($s, JSON_UNESCAPED_UNICODE), 'Beispiel'), 'keine Namen im Angebot');
// Folge steigt nur bei Änderungen, das Lebenszeichen auch sonst
$folge = $s['folge'];
Zeit::$jetzt += 50;
Online::schritt($k);
check(soll()['folge'] === $folge && soll()['zeit'] === Zeit::$jetzt, 'Lebenszeichen ohne neue Fassung');
Zeit::$jetzt = $jetzt;

// ---- Team vergibt daneben; online Angebotenes nie ohne Holen ----
scheitert(fn() => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '10:05'), 'patient' => MAX], 'x'), Belegt::class, 'online angeboten: nicht vergeben');
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '10:00'), 'patient' => ['nachname' => 'Musterfrau']], 'x');
Online::schritt($k);
check(soll()['folge'] === $folge, 'was das Team vergibt, ändert nichts auf der Homepage');

// ---- Buchung → Termin, SMS im Takt mit Absagelink ----
$b = bucht('10:25');
check(Online::schritt($k) === 1 && !glob("$dir/homepage/eingang/*.json"), 'übernommen, Datei weg');
$t = Termine::eins($k, (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin']);
check($t['uhr'] === '10:25' && $t['quelle'] === 'homepage' && $t['patient']['nachname'] === 'Mustermann' && $t['handy'] === '+491701234567' && $t['anlass'] === 'Husten seit gestern' && $t['au'] !== null && count($t['anliegen']) === 2 && !$t['eingeschoben'], 'Termin vollständig');
check(!in_array('10:25', angebot(), true) && !in_array('10:25', team(), true) && in_array($b, soll()['quittung'], true) && soll()['frei'] === [], 'Zeit weg, quittiert');
check(gruende() === [] && $t['handy_von'] === 'patient', 'ohne Verzeichnis keine Frage, Nummer gilt als getippt');
stimmig('Buchung');
check(ausgang() === [], 'SMS nicht sofort');
$n = Speicher::zeile('SELECT * FROM nachrichten WHERE termin = ?', [$t['id']]);
check((int)$n['ab'] >= $jetzt + 120 && (int)$n['ab'] <= $jetzt + 180, 'nächster Takt plus höchstens eine Minute');
Zeit::$jetzt = (int)$n['ab'] - 1; Online::schritt($k);
check(ausgang() === [], 'eine Sekunde vorher noch nicht');
Zeit::$jetzt++; Online::schritt($k); Online::schritt($k);
$sms = ausgang();
check(count($sms) === 1 && preg_match('~^Guten Tag, Ihr Termin ist am Dienstag, 12\. Januar um 10:25 Uhr\. Absagen: https://www\.example\.org/\?pt#([A-Za-z0-9_-]{22}) Ihre Praxis Dr\. Beispiel$~D', $sms[0]['text'], $m) === 1, 'SMS: ' . json_encode($sms, JSON_UNESCAPED_UNICODE));
$code = $m[1];
check(!str_contains((string)file_get_contents("$dir/daten/kalender.db"), $code), 'der Code steht nirgends');
leeren();
// Eine SMS, auch am längsten Tag. Ob der Gruß entfällt, hängt nur an Praxisname und Adresse: jeden Tag derselbe Wortlaut, für bekannt und unbekannt, ohne Punkt am Link
$adresse = Speicher::wert('online_adresse');
foreach ([['Praxis Dr. med. B. Beispiel', 'https://www.praxis-beispielort.de', ''], ['Praxis Dr. Beispiel', 'https://www.example.org', 'Guten Tag, ']] as [$name, $url, $gruss]) {
    verbinden($dir, [], [], ['texte' => ['praxis' => ['name' => $name, 'telefon' => ''], 'nennen' => []]]);
    Speicher::setzen('online_adresse', $url);
    $lang = 0;
    foreach (['2027-09-23' => 'Donnerstag, 23. September', '2027-01-18' => 'Montag, 18. Januar', '2027-05-04' => 'Dienstag, 4. Mai'] as $tag => $wort) foreach (['+491701234567', '+491709999999'] as $nr) {
        $text = Nachricht::onlineText(modul($dir), ['tag' => $tag, 'uhr' => '10:25', 'handy' => $nr] + Termine::eins($k, $t['id']), 'neu');
        check($text === "{$gruss}Ihr Termin ist am $wort um 10:25 Uhr. Absagen: $url/?pt#$code Ihre $name", 'Wortlaut: ' . $text);
        $lang = max($lang, mb_strlen($text));
        $text = Nachricht::onlineText(modul($dir), ['tag' => $tag, 'uhr' => '10:25', 'handy' => $nr] + Termine::eins($k, $t['id']), 'absage');
        check($text === "Guten Tag, Ihr Termin am $wort um 10:25 Uhr ist abgesagt. Ihre $name", 'Absage: ' . $text);
    }
    check($lang > 145 && $lang <= 160, "$name: $lang Zeichen am längsten Tag");
}
check(mb_strlen('Praxis Dr. med. B. Beispiel') === 27 && strlen('https://www.praxis-beispielort.de') === 33, 'Längen wie verlangt');
Speicher::setzen('online_adresse', 'https://www.example.org/' . str_repeat('a', 170));
check(Nachricht::onlineText(modul($dir), Termine::eins($k, $t['id']), 'neu') === 'Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:25 Uhr. Ihre Praxis Dr. Beispiel', 'überlange Adresse: lieber ohne Link als gar nicht');
Speicher::setzen('online_adresse', $adresse);
// Nur Zeichen des SMS-Alphabets: Schon ein langer Strich im Praxisnamen machte daraus drei SMS zu je 67 Zeichen
$gsm = static fn(string $t): bool => preg_match('/^[\nA-Za-z0-9ÄÖÜäöüßàèéìòùåÅæÆøØñÑÇ§¡¿£$¥@Δ_ΦΓΛΩΠΨΣΘΞ !"#¤%&\'()*+,\-.\/:;<=>?]*$/u', $t) === 1;
$eins = Termine::eins($k, $t['id']);
foreach (['Praxis Dr. Beispiel', "Hausärzte\u{a0}„Am Markt“ – Dr. O’Beispiel"] as $name) {
    verbinden($dir, [], [], ['texte' => ['praxis' => ['name' => $name, 'telefon' => ''], 'nennen' => ['name', 'termin']]]);
    $m = modul($dir);
    $alle = [];
    for ($monat = 1; $monat <= 12; $monat++) foreach (['neu', 'absage'] as $art) $alle[] = Nachricht::onlineText($m, ['tag' => sprintf('2027-%02d-%02d', $monat, 10 + $monat)] + $eins, $art);
    foreach (['neu', 'verlegt', 'absage'] as $art) foreach ([true, false] as $eigen) $alle[] = Nachricht::text($m, ['art_name' => 'Akut – sofort', 'hinweis' => 'Bitte „nüchtern“ … ja'] + $eins, $art, $eigen);
    foreach ($alle as $x) check($gsm(str_replace(Absagelink::PLATZ, str_repeat('x', 22), $x)) && str_contains($x, $name === 'Praxis Dr. Beispiel' ? 'Ihre Praxis Dr. Beispiel' : 'Hausärzte "Am Markt" - Dr. O\'Beispiel'), 'Zeichen einer SMS: ' . $x);
}
check($gsm(Nachricht::text(modul($dir), ['patient' => ['geschlecht' => 'm']] + $eins, 'neu', true, '', '')), 'mit Name');
verbinden($dir, [], [], $texte());

// Dieselbe Buchung noch einmal (Quittung verloren): nichts doppelt
eingang($b, $t ? Speicher::zeile('SELECT platz FROM online_eingang WHERE buchung = ?', [$b])['platz'] : '', ['buchung' => $b] + PATIENT);
Online::schritt($k);
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE quelle = 'homepage'") === 1 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 1, 'kein zweiter Termin, keine zweite SMS');

// ---- Absage über den Link: genau einmal, falscher Code bewirkt nichts ----
bote();
sagtAb(str_repeat('A', 22)); sagtAb('../../x'); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'gebucht', 'falscher Code: nichts geschieht');
sagtAb($code); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'abgesagt' && in_array($b, soll()['frei'], true) && in_array('10:25', team(), true), 'abgesagt, Zeit frei');
sagtAb($code); Online::schritt($k);
Zeit::$jetzt += 200; Online::schritt($k);
check(count($sms = ausgang()) === 1 && $sms[0]['text'] === 'Guten Tag, Ihr Termin am Dienstag, 12. Januar um 10:25 Uhr ist abgesagt. Ihre Praxis Dr. Beispiel', 'eine Bestätigung der Absage');
leeren();
bote();
// Wieder online geht sie erst zur vollen zehnten Minute, gesammelt
Online::schritt($k);
check(!in_array('10:25', angebot(), true), 'nicht sofort wieder da');
Zeit::$jetzt = uhr('2027-01-12', '09:10'); bote(); Online::schritt($k);
check(in_array('10:25', angebot(), true) && !in_array('10:25', team(), true), 'zur zehnten Minute wieder angeboten');
bote();

// ---- Holen durch das Team ----
$h = Online::holen($k, 'akut', uhr('2027-01-12', '10:35'), 'Carla Muster');
check($h['stand'] === 'wartet' && !in_array('10:35', angebot(), true) && !in_array('10:35', team(), true), 'aus dem Angebot, aber noch nicht beim Team');
Zeit::$jetzt += 7200 - 3600; Online::schritt($k);
check(Online::stand($k, 'akut', uhr('2027-01-12', '10:35'))['stand'] === 'wartet', 'ohne Antwort nie von selbst zurück');
Zeit::$jetzt -= 3600;
bote();
$h = Online::stand($k, 'akut', uhr('2027-01-12', '10:35'));
check($h['stand'] === 'geholt' && in_array('10:35', team(), true), 'bestätigt: gehört dem Team');
Zeit::$jetzt = uhr('2027-01-12', '09:20'); bote(); Online::schritt($k);
check(!in_array('10:35', angebot(), true), 'einmal Geholtes bleibt beim Team');
// Der Patient war schneller: gebucht, bevor das neue Angebot ankam
$b2 = bucht('10:45', ['nachname' => 'Musterfrau', 'vorname' => 'Lena', 'geburtsdatum' => '1988-02-03']);
rename("$dir/homepage/eingang/$b2.json", "$dir/$b2.json");       // Paket noch unterwegs
check(Online::holen($k, 'akut', uhr('2027-01-12', '10:45'), 'x')['stand'] === 'wartet', 'Holen begonnen');
bote();
check(Online::stand($k, 'akut', uhr('2027-01-12', '10:45'))['stand'] === 'wartet' && !in_array('10:45', team(), true), 'gebucht gemeldet: nicht freigegeben, obwohl das Paket fehlt');
rename("$dir/$b2.json", "$dir/homepage/eingang/$b2.json");
$h = Online::stand($k, 'akut', uhr('2027-01-12', '10:45'));
check($h['stand'] === 'gebucht' && $h['naechste']['uhr'] === '10:10', 'gerade online vergeben, nächste freie Zeit des Teams: ' . json_encode($h));
stimmig('Holen');

// ---- Anhalten und weiter ----
bote();
Online::anhalten($k, 'Carla Beispiel');
check(soll()['buchen'] === false && soll()['zeigen'] === true && soll()['angebot'] === [] && Online::halt()['name'] === 'Carla Beispiel', 'angehalten: nichts mehr angeboten');
check(str_contains(Online::zustand($k)['text'], 'angehalten seit 09:20 (Carla Beispiel)') && str_contains(Online::zustand($k)['text'], 'enden spätestens 09:35'), Online::zustand($k)['text']);
check(!in_array('10:05', team(), true), 'Zeiten bleiben gesperrt, bis die Homepage bestätigt');
bote(); Online::schritt($k);
check(in_array('10:05', team(), true) && !str_contains(Online::zustand($k)['text'], 'spätestens'), 'bestätigt: alles beim Team');
Online::weiter($k, false);
check(in_array('10:05', angebot(), true) && !Online::halt(), 'wieder an: gleich wieder angeboten');
bote();

// ---- Webspace zurückgesetzt: anhalten, bis jemand geprüft hat ----
bote(['zurueckgesetzt' => 1799740000123]);
Online::schritt($k);
check(Online::halt()['grund'] === 'zurueckgesetzt' && soll()['buchen'] === false, 'zurückgesetzt: angehalten');
scheitert(fn() => Online::weiter($k, false), InvalidArgumentException::class, 'nicht ohne Prüfung');
bote(['zurueckgesetzt' => 1799740000123]); Online::schritt($k);
check(!in_array('10:05', team(), true) && Online::stand($k, 'akut', uhr('2027-01-12', '10:05'))['stand'] === 'wartet', 'zurückgesetzt: Dort ging vielleicht eine Buchung verloren, das Team bekommt die Zeit nicht von selbst');
check(str_contains(Online::zustand($k)['text'], 'bleiben die online angebotenen Zeiten gesperrt'), 'und die Zeile sagt es');
Online::weiter($k, true);
bote(['zurueckgesetzt' => 1799740000123]);
Online::schritt($k);
check(!Online::halt(), 'derselbe Fall hält nicht noch einmal an');

// ---- Unlesbar, fehlend, Zeit weg, zu spät ----
Zeit::$jetzt += 1; bote();
$b3 = bucht('10:05');
eingang($b3, $wp['buchungen'][$b3], null);
Online::schritt($k);
check(gruende() === ['unlesbar'] && !in_array('10:05', team(), true) && !in_array('10:05', angebot(), true), 'unlesbar: Zeit gesperrt, zu klären');
Klaeren::freigeben($k, Klaeren::offen()[0]['id'], 'Carla Muster');
check(gruende() === [] && in_array('10:05', team(), true) && in_array($b3, soll()['frei'], true), '„Zeit freigeben“');
bote(); Online::schritt($k);
// Vertauschte Kennung: Was offen daneben steht, muss zum Inhalt passen
$b4 = bucht('10:15');
eingang($b4, $wp['buchungen'][$b4], ['buchung' => bin2hex(random_bytes(16)), 'platz' => $wp['buchungen'][$b4]] + PATIENT);
Online::schritt($k);
check(gruende() === ['unlesbar'], 'fremder Inhalt gilt als unlesbar');
Klaeren::freigeben($k, Klaeren::offen()[0]['id'], 'x');
bote(); Online::schritt($k);
// Dritte unlesbare nacheinander: anhalten
$b5 = bucht('10:55');
eingang($b5, $wp['buchungen'][$b5], null);
Online::schritt($k);
check(Online::halt()['grund'] === 'unlesbar', 'drei unlesbare: von selbst angehalten');
Klaeren::freigeben($k, Klaeren::offen()[0]['id'], 'x');
Online::weiter($k, true); bote(); Online::schritt($k); bote();
// Buchung steht im Plugin, der Termin fehlt hier (Sicherung zurückgespielt): nach zwei Minuten sperren und melden
$wp['buchungen'][$fremd = bin2hex(random_bytes(16))] = uhr('2027-01-12', '10:20') . '.9999';
melden(); Online::schritt($k);
check(gruende() === [], 'erst abwarten');
Zeit::$jetzt += 130; bote(); Online::schritt($k);
check(gruende() === ['fehlt'] && !in_array('10:20', team(), true) && !in_array($fremd, soll()['quittung'], true), 'fehlender Termin: gesperrt, nicht quittiert');
eingang($fremd, $wp['buchungen'][$fremd], ['buchung' => $fremd, 'platz' => $wp['buchungen'][$fremd], 'nachname' => 'Muster', 'vorname' => 'Eva'] + PATIENT);
Online::schritt($k);
check(gruende() === [] && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE beginn = ? AND stand = 'gebucht'", [uhr('2027-01-12', '10:20')]) === 1, 'kommt das Paket doch, wird es ein Termin');
// Zeit gehört der Homepage nicht mehr („Zeiten zurücknehmen“), dann kommt doch noch eine Buchung: eingeschoben, zu klären
$p = $wp['angebot'][array_key_last($wp['angebot'])];
$vorher = soll()['angebot'];
check(Online::zuruecknehmen($k, 'Dr. Beispiel') === count($vorher) && soll()['angebot'] === [], 'Zeiten zurückgenommen');
$b6 = bucht(Zeit::uhrVon($p['beginn']), ['nachname' => 'Spät', 'handy' => '+491601112233'], Zeit::tagVon($p['beginn']));
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => $p['beginn'], 'patient' => ['nachname' => 'Schneller']], 'x');
Online::schritt($k);
check(gruende() === ['platz'] && Speicher::zahl('SELECT eingeschoben FROM termine WHERE id = (SELECT termin FROM online_eingang WHERE buchung = ?)', [$b6]) === 1, 'eingeschoben und zu klären, nie still verloren');
Klaeren::erledigt(Klaeren::offen()[0]['id'], 'Eva Muster');
check(gruende() === [] && Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE wer = 'Eva Muster' AND erledigt > 0") === 1, 'erledigt mit Name und Zeit');
Online::weiter($k, false); bote(); Online::schritt($k); bote();

// ---- Tagessperre, Schließung, geänderte Zeiten, Höchstzahl, Anteile ----
Tagessperre::setzen('2027-01-13', true, 'x');
Online::schritt($k);
check(angebot('2027-01-13') === [] , 'gesperrter Tag: nichts online');
Tagessperre::setzen('2027-01-13', false, 'x');
bote(); Online::schritt($k);
Terminarten::zeitenSpeichern($k, 'akut', ['mi' => '8-9:30'] + WOCHE);
Zeit::$jetzt = uhr('2027-01-12', '09:31'); bote(); Online::schritt($k);
check(max(angebot('2027-01-13')) === '08:45' && T2medSperre::unbestaetigt('akut') === 'Mi 08:00–09:30', 'neue Zeiten erst nach dem Haken: ' . T2medSperre::unbestaetigt('akut') . ' ' . implode(' ', angebot('2027-01-13')));
Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
check(max(angebot('2027-01-13')) === '09:25' && T2medSperre::unbestaetigt('akut') === '', 'bestätigt: gleich dabei');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE, 6);
bote(); Online::schritt($k); bote(); Online::schritt($k); Online::weiter($k, false); bote(); Online::schritt($k);
check(count(angebot('2027-01-13')) <= 3, 'höchstens der Anteil der Höchstzahl: ' . count(angebot('2027-01-13')));
for ($i = 0; $i < 2; $i++) Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', "08:{$i}0"), 'patient' => ['nachname' => "Muster$i"]], 'x');
scheitert(fn() => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:30'), 'patient' => ['nachname' => 'Zuviel']], 'x'), Belegt::class, 'online Angebotenes zählt zur Höchstzahl');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
stimmig('Höchstzahl');
foreach ([33 => 4, 50 => 6, 67 => 8] as $anteil => $zahl) check(Online::beispiel(['homepage_anteil' => $anteil] + Terminarten::eine('akut'), $paket)['online'][$anteil] === $zahl, "Anteil $anteil: $zahl von 12");

// ---- Kontakt weg: gelb, rot; nichts Neues hinaus ----
bote(); Online::schritt($k); bote();
Zeit::$jetzt += 200; Online::schritt($k);
check(Online::zustand($k)['art'] === 'gelb', 'gelb nach drei Minuten'); check(str_contains(Online::zustand($k)['text'], 'Praxisherz fragt die Homepage seit'), 'war der letzte Lauf gut, steht der eigene Dienst: ' . Online::zustand($k)['text']);
Zeit::$jetzt += 800; Online::schritt($k);
check(Online::zustand($k)['art'] === 'rot' && str_contains(Online::zustand($k)['text'], 'nichts mehr buchbar'), 'rot nach 15 Minuten');

// ---- Uhr des Servers ging zeitweise 90 Tage vor: Danach läuft es ohne Zutun weiter ----
$jetzt = Zeit::$jetzt; $vor = $jetzt + 90 * 86400;
Speicher::setzen('online_folge', (string)($vor * 1000)); Speicher::setzen('online_sammel', (string)intdiv($vor, 600));
$wp['folge'] = $jetzt * 1000 - 5;                                                             // die Fassungen aus der Zukunft nahm das Plugin nie an
$wp['zeit'] = $vor; melden();
check(Online::zustand($k)['art'] === 'wartet', 'Kontakt aus der Zukunft gilt nicht als frisch: ' . Online::zustand($k)['text']);
$wp['zeit'] = $jetzt; melden();
Speicher::tun("UPDATE online SET stand = 'wird_geholt', bleibt = 1, folge = ? WHERE nr = (SELECT MIN(nr) FROM online WHERE stand = 'angeboten')", [$vor * 1000]);
$holt = Speicher::zeile("SELECT nr FROM online WHERE stand = 'wird_geholt'");
check($holt !== null, 'eine Zeit wird gerade geholt');
Online::schritt($k);
check(soll()['folge'] < ($jetzt + 86400) * 1000 && soll()['folge'] > $wp['folge'], 'neue Fassung liegt nicht mehr in der Zukunft, aber über der letzten dort');
bote(); Online::schritt($k);
check(Speicher::zeile('SELECT stand FROM online WHERE nr = ?', [$holt['nr']])['stand'] === 'geholt', 'Geholtes wird bestätigt');
check((int)Speicher::wert('online_sammel') === intdiv($jetzt, 600), 'auch der Zehn-Minuten-Takt läuft weiter');

// ---- Früh gebucht und abgesagt: Die Freigabe gilt, solange das Plugin die Zeit belegt hält; späte Wiederholungen werden wieder quittiert ----
$b = bin2hex(random_bytes(16)); $p = uhr('2027-01-22', '10:25') . '.77777';
Speicher::tun("INSERT INTO online_eingang(buchung, art, platz, ergebnis, zeit, frei) VALUES(?, 'buchung', ?, 'termin', ?, 1)", [$b, $p, $jetzt - 10 * 86400]);
Zeit::$jetzt += 1; Online::schritt($k);
check(in_array($b, soll()['frei'], true) && !in_array($b, soll()['quittung'], true), 'nach zehn Tagen noch freigegeben');
$zahl = Speicher::zahl('SELECT COUNT(*) FROM termine');
eingang($b, $p, ['buchung' => $b, 'platz' => $p] + PATIENT); Online::schritt($k);
check(in_array($b, soll()['quittung'], true) && Speicher::zahl('SELECT COUNT(*) FROM termine') === $zahl, 'Paket nach zehn Tagen noch einmal: kein zweiter Termin, wieder quittiert');

// ---- Viele Namen mit derselben Handynummer: Nur das Team erfährt es ----
Online::weiter($k, false); bote(); Online::schritt($k); bote();
Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE quelle = 'homepage'");
foreach (Klaeren::offen() as $z) Klaeren::erledigt($z['id'], 'x');
$bild = [];
foreach (array_slice(angebot('2027-01-13'), 0, 3) as $i => $uhr) {
    bucht($uhr, ['nachname' => 'Muster' . chr(97 + $i), 'handy' => '+491609998877'], '2027-01-13');
    Online::schritt($k);
    $bild[] = gruende();
}
check($bild === [[], [], ['viele']], 'der dritte Name mit derselben Nummer steht unter „Bitte klären“: ' . json_encode($bild));
// Eine Nummer, die bei keinem Patienten steht, bekommt am Tag nur wenige Bestätigungen; der Termin gilt trotzdem
$nr4 = bucht(angebot('2027-01-13')[0], ['nachname' => 'Vierte', 'handy' => '+491609998877'], '2027-01-13');
Online::schritt($k);
$t4 = (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$nr4])['termin'];
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE id = ? AND stand = 'gebucht'", [$t4]) === 1 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten WHERE termin = ?', [$t4]) === 0 && in_array('oft', gruende(), true), 'vierte am selben Tag: Termin ja, SMS nein, das Team sieht es');
for ($n = 0; $n < 9 && !$wp['angebot']; $n++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); bote(); }
$z1 = reset($wp['angebot']);
$nr5 = bucht(Zeit::uhrVon($z1['beginn']), ['nachname' => 'Andere', 'handy' => '+491609998866'], Zeit::tagVon($z1['beginn']));
Online::schritt($k);
check(Speicher::zahl('SELECT COUNT(*) FROM nachrichten WHERE termin = (SELECT termin FROM online_eingang WHERE buchung = ?)', [$nr5]) === 1, 'andere Nummer: wie immer');

// ---- Datenbank der veröffentlichten Fassung 4: online eingeschaltet, eine Buchung verlegt und wieder verlegt, eine SMS wartet
const RUECKBAU = 'DROP TABLE akte; DROP TABLE laborwuensche; ALTER TABLE terminarten DROP COLUMN labor; DROP TABLE klaeren_lassen; DROP INDEX ressourcen_bereich; ALTER TABLE ressourcen DROP COLUMN bereich; ALTER TABLE nachrichten DROP COLUMN klaerung;
    DROP TABLE einladungen; ALTER TABLE verbund DROP COLUMN haupt; DROP TABLE bogen_faellig; ALTER TABLE termine DROP COLUMN bogen_wieder; ALTER TABLE terminarten DROP COLUMN neu; ALTER TABLE terminarten DROP COLUMN bogen_titel; ALTER TABLE terminarten DROP COLUMN bogen_auto; ALTER TABLE terminarten DROP COLUMN besuch; ALTER TABLE terminarten DROP COLUMN zweit_ab; ALTER TABLE terminarten DROP COLUMN zweit_wen;
    ALTER TABLE terminarten DROP COLUMN telefon_name; ALTER TABLE terminarten DROP COLUMN telefon_tage; ALTER TABLE terminarten DROP COLUMN telefon_min; DROP TABLE wochen; DROP TABLE anrufe; DROP TABLE anruf_ja; DROP TABLE terminboegen; ALTER TABLE anliegen DROP COLUMN bogen_titel; ALTER TABLE termine DROP COLUMN angemeldet; ALTER TABLE warteliste DROP COLUMN zeit; ALTER TABLE warteliste DROP COLUMN wer; ALTER TABLE warteliste DROP COLUMN abgelehnt; ALTER TABLE warteliste DROP COLUMN beendet;
    DROP TABLE menue; DROP TABLE menue_auftraege; ALTER TABLE termine DROP COLUMN menue; DROP TABLE ausfall_termine; DROP TABLE telefonliste; DROP TABLE ausfaelle; DROP INDEX termine_verbund; DROP TABLE terminlinks; ALTER TABLE terminarten DROP COLUMN anruf; ALTER TABLE terminarten DROP COLUMN online_weg; ALTER TABLE terminarten DROP COLUMN online_name; ALTER TABLE terminarten DROP COLUMN frage; ALTER TABLE terminarten DROP COLUMN frage_richtig; ALTER TABLE terminarten DROP COLUMN frage_hinweis;
    ALTER TABLE termine DROP COLUMN versuche; ALTER TABLE termine DROP COLUMN versuch_zeit; ALTER TABLE verbund DROP COLUMN art; ALTER TABLE verbund DROP COLUMN sms; ALTER TABLE verbund DROP COLUMN absage; ALTER TABLE rueck DROP COLUMN link; ALTER TABLE nachrichten DROP COLUMN weg; ALTER TABLE nachrichten DROP COLUMN takt; ALTER TABLE nachrichten DROP COLUMN link;
    DROP INDEX fenster_plan; DROP TABLE reserve_fuer; DROP TABLE t2med_gesperrt; DROP TABLE praxisurlaube; ALTER TABLE fenster DROP COLUMN plan; DROP TABLE zeitplaene;
    ALTER TABLE terminarten DROP COLUMN max_tag; ALTER TABLE terminarten DROP COLUMN max_woche; ALTER TABLE terminarten DROP COLUMN reserve_tage; ALTER TABLE termine DROP COLUMN reserve; ALTER TABLE tage DROP COLUMN besetzung_wer; ALTER TABLE zeitsperren DROP COLUMN ressource;
    DROP TABLE erinnerungen; DROP INDEX terminarten_nr; ALTER TABLE termine DROP COLUMN vereinbart; ALTER TABLE terminarten DROP COLUMN nr; ALTER TABLE terminarten DROP COLUMN verschieben; ALTER TABLE terminarten DROP COLUMN vorbereitung_link;
    DROP TABLE zeitsperren_aus; DROP TABLE zeitsperren; DROP TABLE verzug_info; ALTER TABLE rueck DROP COLUMN sperre; ALTER TABLE terminarten DROP COLUMN luft; ALTER TABLE terminarten DROP COLUMN freigabe; ALTER TABLE terminarten DROP COLUMN freigabe_uhr;
    ALTER TABLE tage DROP COLUMN verzug; ALTER TABLE tage DROP COLUMN verzug_seit; ALTER TABLE tage DROP COLUMN verzug_wer; ALTER TABLE termine DROP COLUMN link_kennung; PRAGMA user_version = 4';
$t = Speicher::zeile("SELECT id FROM termine WHERE link_hash IS NOT NULL AND stand = 'gebucht' ORDER BY id DESC LIMIT 1")['id'];
foreach (['10:00', '10:10'] as $uhr) $t = Termine::verlegen($k, (int)$t, ['tag' => '2027-01-21', 'uhr' => $uhr], 'x')['id'];
$kette = Speicher::zeilen('SELECT id, link_hash, link_kennung FROM termine ORDER BY id');
check($kette && (int)end($kette)['id'] === $t && hash('sha256', Termine::absageCode($k, (string)end($kette)['link_kennung'])) === end($kette)['link_hash'], 'die Link-Kennung zieht beim Verlegen mit');
check(!Speicher::zahl("SELECT COUNT(*) FROM termine WHERE (link_hash IS NULL) <> (link_kennung = '')"), 'Kennung und Prüfwert immer zusammen');
$sms = Speicher::zeilen('SELECT * FROM nachrichten ORDER BY id');
check(array_filter(array_column($sms, 'nummer')) !== [] && !preg_grep('/^(\+49.*|0\d+)$/', array_column($sms, 'nummer')), 'je SMS nur ein Prüfwert der Nummer');
$sms = array_map(static fn(array $n): array => ['nummer' => ''] + $n, $sms);                          // die vorige Fassung kannte ihn noch nicht
foreach ([1, 0] as $online) {
    Speicher::pdo()->exec("UPDATE terminarten SET online = $online; " . RUECKBAU);
    Speicher::zuruecksetzen();
    $a = Terminarten::eine('akut');
    check(Speicher::zahl('PRAGMA user_version') === Speicher::VERSION && [$a['freigabe'], (int)$a['freigabe_uhr'], (int)$a['luft']] === [$online ? 'sofort' : 'abend', 1080, 0], 'wer schon online bucht, behält „sofort“, sonst am Abend vorher: ' . json_encode($a));
    check(Speicher::zeilen('SELECT id, link_hash, link_kennung FROM termine ORDER BY id') === $kette && $sms && Speicher::zeilen('SELECT * FROM nachrichten ORDER BY id') == $sms && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Links und SMS wie vorher');
}

// ---- Datenbank der veröffentlichten Fassungen 1 bis 3 mit Terminen, wartender SMS, eigenem Hinweissatz und eigener Terminart ----
foreach ([[1, 'Nur Akutabklärung, keine anderen Anliegen.', 'Nur für akute Beschwerden, keine anderen Anliegen.'], [2, 'Nur Akutabklärung, keine anderen Anliegen.', 'Nur für akute Beschwerden, keine anderen Anliegen.'],
    [2, 'Bitte mit Maske.', 'Bitte mit Maske.'], [2, '', ''], [3, 'Nur Akutabklärung, keine anderen Anliegen.', 'Nur Akutabklärung, keine anderen Anliegen.'], [3, 'Bitte mit Maske.', 'Bitte mit Maske.']] as [$von, $satz, $soll]) {
    $dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; Speicher::zuruecksetzen(); $k = modul($dir); Zeit::$jetzt = $jetzt;
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $u = Terminarten::speichern($k, '', ['name' => 'Ultraschall', 'dauer' => 20, 'hinweis' => 'Bitte pünktlich.', 'pos' => 0]);
    Terminarten::zeitenSpeichern($k, $u, ['di' => '8-9']);
    Terminarten::speichern($k, 'akut', ['name' => 'Sofort', 'pos' => 5, 'hinweis' => $satz]);
    $a = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:00'), 'patient' => MAX, 'handy' => '0170 1234567'], 'x')['id'];
    $b = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:10'), 'patient' => ['nachname' => 'Beispiel'], 'handy' => '0170 1234568'], 'x')['id'];
    Termine::absagen($k, $b, 'x');
    Termine::vergeben($k, ['terminart' => $u, 'beginn' => uhr('2027-01-19', '08:20'), 'patient' => MAX], 'x');
    Nachricht::senden($k, $a, 'neu', 'x', '', false, false, Kontakt::sms(Termine::eins($k, $a))['marke'] ?? '');
    $bild = static fn(): array => [Speicher::zeilen('SELECT id, terminart, tag, beginn, ende, stand, person, daten FROM termine ORDER BY id'), Speicher::zeilen('SELECT * FROM zellen'), Speicher::zeilen('SELECT id, termin, art, fassung, job, stand FROM nachrichten'), Speicher::zeilen('SELECT kennung, name, dauer, pos, aktiv FROM terminarten ORDER BY kennung')];
    $vorher = $bild();
    $db = Speicher::pdo();
    $db->exec(RUECKBAU);
    $db->exec('DELETE FROM anliegen_woerter; DROP TABLE online; DROP TABLE online_eingang; DROP TABLE klaeren; DROP INDEX termine_link; ALTER TABLE nachrichten DROP COLUMN ab; UPDATE terminarten SET vorlauf_tage = 14; DELETE FROM einstellungen WHERE name = \'online_art\'');
    if ($von < 2) $db->exec('DROP TABLE vorgaenge; DROP TABLE uebergaben');
    $db->exec("PRAGMA user_version = $von");
    $db = null; Speicher::zuruecksetzen();
    check($bild() === $vorher && Speicher::zahl('PRAGMA user_version') === Speicher::VERSION && Speicher::zeilen('PRAGMA foreign_key_check') === [], "Fassung $von: Termine, Kästchen und SMS unverändert");
    $z = array_column(Speicher::zeilen('SELECT kennung, hinweis, vorlauf_tage, online FROM terminarten'), null, 'kennung');
    check($z['akut']['hinweis'] === $soll && (int)$z['akut']['vorlauf_tage'] === 0 && $z[$u]['hinweis'] === 'Bitte pünktlich.' && (int)$z[$u]['vorlauf_tage'] === 14 && Online::art() === 'akut' && !Online::arten(), "Fassung $von: Hinweissatz „{$satz}“, online weiter aus");
    Online::schritt($k); Nachricht::online($k); Nachricht::abgleichen($k);
    check(count(glob("$dir/ausgang/*.json")) === 1 && Speicher::zeile('SELECT stand, ab FROM nachrichten') === ['stand' => 'wartet', 'ab' => 0], "Fassung $von: wartende SMS geht genau einmal hinaus");
    check(Speicher::zahl('SELECT COUNT(*) FROM anliegen_woerter') > 40, "Fassung $von: Schlagwörter ergänzt");
}
echo "Online: ok\n";
