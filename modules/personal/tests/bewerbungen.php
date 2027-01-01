<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Stellen und Bewerbungen – Ausschreiben, Meldung an die Homepage, Übernahme von dort, Schritte mit E-Mail, Einstellen, Löschfrist. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzPersonal\{Bewerbungen, Dokumente, Lehrpraxis, Personal, Speicher, Textvorlagen, Verdacht};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-bw-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
Bewerbungen::$austausch = "$dir/homepage_personal";
Bewerbungen::$jetzt = (int)strtotime('2027-03-01 10:00:00');
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$pdo = Speicher::pdo();
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 28, 'Schema 28');

// ---- Stellen ----
check(fehler(fn() => Bewerbungen::stelleSpeichern(0, ['titel' => 'MFA', 'art' => 'x', 'umfang' => 'voll', 'text' => 'a']), 'Art')
    && fehler(fn() => Bewerbungen::stelleSpeichern(0, ['titel' => 'MFA', 'art' => 'mfa', 'umfang' => 'voll']), 'Einleitung')
    && fehler(fn() => Bewerbungen::stelleSpeichern(0, ['titel' => 'MFA', 'art' => 'mfa', 'umfang' => 'voll', 'text' => 'a', 'bis' => '2027-02-01']), 'Vergangenheit'), 'Eingaben der Stelle geprüft');
$v = Bewerbungen::VORLAGEN['mfa'];
$s1 = Bewerbungen::stelleSpeichern(0, $v + ['stunden' => '20–38 Stunden', 'kontakt' => 'Dr. med. Erika Beispiel', 'online' => 1]);
$s2 = Bewerbungen::stelleSpeichern(0, Bewerbungen::VORLAGEN['reinigung']);
check(Bewerbungen::stelle($s1)['online'] === 1 && (int)Bewerbungen::stelle($s1)['online_seit'] === Bewerbungen::$jetzt && count(Bewerbungen::stellen()) === 2, 'zwei Stellen, eine online');
check(!is_file("$dir/homepage_personal/stellen.json"), 'ohne Homepage-Modul keine Meldung');
mkdir("$dir/homepage_personal/bewerbung", 0700, true);
Bewerbungen::stellenMelden();
$j = json_decode((string)file_get_contents("$dir/homepage_personal/stellen.json"), true);
check($j['format'] === 1 && count($j['stellen']) === 1 && $j['stellen'][0]['id'] === $s1 && $j['stellen'][0]['arbeitszeit'] === ['FULL_TIME', 'PART_TIME']
    && $j['stellen'][0]['seit'] === '2027-03-01' && count($j['stellen'][0]['aufgaben']) >= 3 && !str_starts_with($j['stellen'][0]['aufgaben'][0], '-'), 'stellen.json mit der Stelle online');
$text = Bewerbungen::textFuerBoersen(Bewerbungen::stelle($s1), 'Praxis Beispiel');
check(str_contains($text, "Ihre Aufgaben\n- ") && str_contains($text, 'Praxis Beispiel') && str_contains($text, 'Ansprechperson: Dr. med. Erika Beispiel'), 'Text für Stellenbörsen');
Bewerbungen::stelleArchiv($s1, true);
$j = json_decode((string)file_get_contents("$dir/homepage_personal/stellen.json"), true);
check($j['stellen'] === [] && Bewerbungen::stelle($s1)['online'] === 0 && count(Bewerbungen::stellen()) === 1, 'Archiv nimmt die Stelle von der Homepage');
Bewerbungen::stelleArchiv($s1, false);
Bewerbungen::stelleOnline($s1, true);
check(count(json_decode((string)file_get_contents("$dir/homepage_personal/stellen.json"), true)['stellen']) === 1, 'wieder online');

// ---- Bewerbung von Hand ----
check(fehler(fn() => Bewerbungen::anlegen(['vorname' => 'Lea', 'nachname' => 'Muster', 'email' => 'kaputt'], $erika), 'E-Mail'), 'E-Mail geprüft');
$b1 = Bewerbungen::anlegen(['stelle' => $s1, 'vorname' => 'Lea', 'nachname' => 'Muster', 'email' => 'lea@example.org', 'telefon' => '0151 00000001'], $erika, 'email');
check(Bewerbungen::neue() === 1 && Bewerbungen::bewerbung($b1)['stelle_titel'] === $v['titel'] && count(Bewerbungen::liste()) === 1, 'Bewerbung angelegt, als neu gezählt');
check(fehler(fn() => Bewerbungen::stelleLoeschen($s1), 'Archiv'), 'Stelle mit Bewerbungen nicht löschbar');
Bewerbungen::stelleLoeschen($s2);
check(Bewerbungen::stelle($s2) === null, 'leere Stelle gelöscht');

// Unterlagen
check(fehler(fn() => Bewerbungen::dateiSpeichern($b1, 'Lebenslauf.pdf', 'kein pdf'), 'Nur PDF'), 'nur PDF');
$d1 = Bewerbungen::dateiSpeichern($b1, 'Lebenslauf.pdf', "%PDF-1.4\n% Lebenslauf Lea Muster\n");
check(Bewerbungen::dateien($b1)[0]['titel'] === 'Lebenslauf' && is_file(Bewerbungen::datei($d1)['pfad']), 'Unterlage gespeichert');

// Schritte mit E-Mail
$post = [];
$senden = static function (string $an, string $betreff, string $text) use (&$post): void { $post[] = [$an, $betreff, $text]; };
check(fehler(fn() => Bewerbungen::schritt($b1, 'gespraech', ['mail' => 1, 'betreff' => 'x', 'text' => 'y'], $erika, null), 'nicht eingerichtet'), 'ohne Versand keine E-Mail');
[$betreff, $text] = Bewerbungen::mail('gespraech', Bewerbungen::bewerbung($b1), 'Praxis Beispiel');
check(str_contains($text, 'Lea Muster') && str_contains($text, '(Termin folgt)'), 'Vorlage mit Platzhaltern');
Bewerbungen::schritt($b1, 'gespraech', ['termin' => '2027-03-08T14:30', 'mail' => 1, 'betreff' => $betreff, 'text' => $text], $erika, $senden);
$b = Bewerbungen::bewerbung($b1);
check($b['stand'] === 'gespraech' && $b['termin'] === '2027-03-08T14:30' && Bewerbungen::neue() === 0, 'Gespräch eingetragen');
check(count($post) === 1 && $post[0][0] === 'lea@example.org' && str_contains($post[0][2], 'Mo 08.03.2027, 14:30 Uhr') && !str_contains($post[0][2], 'Termin folgt'), 'Termin in die E-Mail eingesetzt');
check(fehler(fn() => Bewerbungen::schritt($b1, 'probe', ['termin' => '2027-13-01T10:00'], $erika, null), 'Termin'), 'falscher Termin abgelehnt');
Bewerbungen::notiz($b1, 'Sehr freundlich, gute Erfahrung im Labor.', 4, $erika);
check(Bewerbungen::bewerbung($b1)['bewertung'] === 4, 'Bewertung gespeichert');

// Einstellen: Personalakte mit Name und Kontakt, Unterlagen wandern mit
$akte = Bewerbungen::einstellen($b1, '2027-04-01', $erika);
$m = Personal::mitarbeiter($akte);
check($m !== null && $m['vorname'] === 'Lea' && $m['email'] === 'lea@example.org' && $m['art'] === 'mfa' && $m['eintritt'] === '2027-04-01', 'Personalakte angelegt');
check(Bewerbungen::dateien($b1) === [] && count(Dokumente::liste($akte)) === 1 && Bewerbungen::bewerbung($b1)['stand'] === 'eingestellt' && count(Bewerbungen::liste(null, true)) === 1, 'Unterlagen in der Akte, Bewerbung abgeschlossen');
check(fehler(fn() => Bewerbungen::schritt($b1, 'absage', [], $erika, null), 'abgeschlossen'), 'abgeschlossen bleibt abgeschlossen');

// ---- Von der Homepage ----
$k = 'a1b2c3d4e5f60718';
file_put_contents("$dir/homepage_personal/bewerbung/$k-0.pdf", "%PDF-1.7\n% Zeugnis\n");
file_put_contents("$dir/homepage_personal/bewerbung/$k-1.pdf", "kein pdf");
file_put_contents("$dir/homepage_personal/bewerbung/$k.json", json_encode(['format' => 1, 'kennung' => $k, 'stelle' => $s1, 'vorname' => 'Jonas', 'nachname' => 'Beispiel',
    'email' => 'jonas@example.org', 'telefon' => '', 'nachricht' => "Ich bewerbe mich gern.\nViele Grüße", 'dateien' => [['name' => 'Zeugnis.pdf'], ['name' => 'Foto.pdf']]]));
file_put_contents("$dir/homepage_personal/bewerbung/ffffffffffffffff.json", '{"format":1,"kennung":"anders"}');
$post = [];
check(Bewerbungen::einsammeln($senden, 'Praxis Beispiel') === 1, 'eine Bewerbung übernommen');
check(glob("$dir/homepage_personal/bewerbung/*") === [], 'Austauschordner geleert (auch Unlesbares)');
$liste = Bewerbungen::liste();
$b2 = $liste[0]['id'];
$b = Bewerbungen::bewerbung($b2);
check($b['quelle'] === 'homepage' && $b['extern'] === $k && $b['bestaetigt'] === Bewerbungen::$jetzt && count(Bewerbungen::dateien($b2)) === 1, 'mit Zeugnis, ohne kaputte Datei');
check(count($post) === 1 && $post[0][0] === 'jonas@example.org' && str_contains($post[0][1], $v['titel']), 'Eingang automatisch bestätigt');
check(str_contains(implode("\n", array_column(Bewerbungen::verlaufListe($b2), 'text')), 'verworfen'), 'verworfene Datei im Verlauf');
// gleiche Kennung noch einmal: nicht doppelt
file_put_contents("$dir/homepage_personal/bewerbung/$k.json", json_encode(['format' => 1, 'kennung' => $k, 'vorname' => 'Jonas', 'nachname' => 'Beispiel']));
check(Bewerbungen::einsammeln($senden) === 0 && count(Bewerbungen::liste()) === 1, 'nicht doppelt');
// Automatische Bestätigung ausgeschaltet
Speicher::einstellen('bw_auto_eingang', '0');
$k2 = '0123456789abcdef';
file_put_contents("$dir/homepage_personal/bewerbung/$k2.json", json_encode(['format' => 1, 'kennung' => $k2, 'stelle' => 0, 'vorname' => 'Mia', 'nachname' => 'Muster', 'email' => 'mia@example.org']));
$post = [];
check(Bewerbungen::einsammeln($senden) === 1 && $post === [] && Bewerbungen::liste()[0]['stelle_titel'] === 'Initiativbewerbung', 'ohne automatische Bestätigung keine E-Mail; Initiativbewerbung');

// ---- Absage und Löschfrist ----
$b3 = Bewerbungen::liste()[0]['id'];
Bewerbungen::schritt($b3, 'absage', [], $erika, null);
check(Bewerbungen::bewerbung($b3)['stand'] === 'abgesagt' && Bewerbungen::aufraeumen() === 0, 'Absage, noch nicht gelöscht');
Bewerbungen::$jetzt += (183 + 1) * 86400;
check(Bewerbungen::aufraeumen() === 1 && Bewerbungen::bewerbung($b3) === null && Bewerbungen::bewerbung($b2) !== null, 'nach sechs Monaten gelöscht, laufende bleibt');

// Mailvorlagen ändern
Bewerbungen::mailSpeichern('absage', 'Ihre Bewerbung', 'Leider nein, {vorname}.');
check(Bewerbungen::mail('absage', Bewerbungen::bewerbung($b2), '')[1] === 'Leider nein, Jonas.' && Bewerbungen::vorlagen()['probe'] === Bewerbungen::MAILS['probe'], 'eigener Text, die anderen bleiben');
check(fehler(fn() => Bewerbungen::mailSpeichern('eingang', 'x', ''), 'Text'), 'leerer Text abgelehnt');

// ---- Verdacht ----
$bsp = json_decode((string)file_get_contents(__DIR__ . '/links.json'), true);
foreach ($bsp['links'] as $t) check(Verdacht::hatLink($t), "als Internetadresse erkannt: $t");
foreach ([' ', 'a', '-', '. ', 'a.', '1.'] as $fuell) check(Verdacht::hatLink(str_repeat($fuell, 4000 / strlen($fuell)) . ' example.org'), 'langer Text verdeckt keine Adresse: ' . $fuell);
foreach ($bsp['frei'] as $t) check(!Verdacht::hatLink($t), "keine Internetadresse: $t");
$hin = "$dir/homepage_personal";
$lege = static function (string $k, array $d, array $pdfs = []) use ($hin): void {
    foreach ($pdfs as $i => $p) file_put_contents("$hin/bewerbung/$k-$i.pdf", $p);
    file_put_contents("$hin/bewerbung/$k.json", json_encode(['format' => 1, 'kennung' => $k, 'dateien' => array_map(fn($i) => ['name' => "Datei $i.pdf"], array_keys($pdfs))] + $d));
};
Speicher::einstellen('bw_auto_eingang', '1');
$grund = ['stelle' => $s1, 'vorname' => 'Kim', 'nachname' => 'Muster', 'email' => 'kim@example.org'];
$lange = 'Seit fünf Jahren arbeite ich am Empfang einer Praxis und möchte mich verändern.';
$lege('1111111111111111', ['nachricht' => 'Bitte ansehen: www.example.org'] + $grund, ["%PDF-1.4\n% Anhang\n"]);
$lege('2222222222222222', ['nachricht' => 'Wir machen SEO für Praxen.'] + $grund);
$lege('3333333333333333', ['nachricht' => 'Здравствуйте, это сообщение на другом языке'] + $grund);
$lege('4444444444444444', ['nachricht' => $lange] + $grund);
$lege('5555555555555555', ['nachricht' => " $lange!", 'vorname' => 'Toni'] + $grund);
$lege('6666666666666666', ['nachricht' => 'Viele Grüße'] + $grund);
$lege('7777777777777777', ['nachricht' => 'Viele Grüße', 'vorname' => 'Noa', 'email' => 'noa@example.org'] + $grund);
$post = [];
$neuVorher = Bewerbungen::neue();
check(Bewerbungen::einsammeln($senden, 'Praxis Beispiel') === 3 && count($post) === 3 && Bewerbungen::neue() === $neuVorher + 3, 'drei echte bestätigt, Verdacht zählt nicht und bekommt keine E-Mail');
$beides = ['akte' => true, 'bewerbungen' => true];
$vl = array_column(Verdacht::liste($beides), null, 'kennung');
ksort($vl);
check(array_map(fn($v) => $v['gruende'], $vl) === ['1111111111111111' => ['link'], '2222222222222222' => ['werbung'], '3333333333333333' => ['schrift'], '5555555555555555' => ['doppelt']], 'Gründe: ' . json_encode(array_map(fn($v) => $v['gruende'], $vl)));
check(Verdacht::liste(['akte' => true, 'bewerbungen' => false]) === [], 'Verdacht zu Stellen nur mit dem Recht „bewerbungen“');
$lege('1111111111111111', $grund);
check(Bewerbungen::einsammeln($senden) === 0 && count(Verdacht::liste($beides)) === 4, 'gleiche Kennung nicht doppelt');
$post = [];
Verdacht::echt($vl['1111111111111111']['id'], $senden, 'Praxis Beispiel');
$echt = Bewerbungen::liste()[0];
check(count($post) === 1 && $echt['extern'] === '1111111111111111' && count(Bewerbungen::dateien($echt['id'])) === 1 && count(Verdacht::liste($beides)) === 3 && glob("$dir/daten/verdacht/*") === [], '„Ist echt“: übernommen mit PDF und Bestätigung');
Verdacht::loeschen($vl['2222222222222222']['id']);
$lege('8888888888888888', ['nachricht' => 'https://beispiel'] + $grund, ["%PDF-1.4\n% Anhang\n"]);
Bewerbungen::einsammeln($senden);
Bewerbungen::$jetzt += (30 - 1) * 86400;
Bewerbungen::aufraeumen();
check(count(Verdacht::liste($beides)) === 3, 'nach 29 Tagen noch da');
Bewerbungen::$jetzt += 2 * 86400;
Bewerbungen::aufraeumen();
check(Verdacht::liste($beides) === [] && glob("$dir/daten/verdacht/*") === [], 'nach 30 Tagen samt PDF gelöscht');

// ---- Verdacht: Namen, alle Textfelder, Dateinamen, übliche Sätze ----
$pr = static fn(array $d): array => Verdacht::gruende(Verdacht::felder($d + ['stelle' => $s1, 'vorname' => 'Ida', 'nachname' => 'Probe', 'email' => 'ida@example.org']));
check($pr(['vorname' => 'Casino Bonus 1000 Euro gratis', 'nachname' => 'jetzt anrufen']) === ['werbung', 'name'] && $pr(['uni' => 'Bitcoin Casino']) === ['werbung'], 'Werbung in Name und Universität');
check($pr(['vorname' => 'Kommen Sie alle heute noch schnell vorbei']) === ['name'] && $pr(['nachname' => 'Gratis!']) === ['name'] && $pr(['nachname' => 'Muster 0900 000000']) === ['name'], 'unmögliche Namen');
foreach ([['María del Carmen', "O’Beispiel-Muster"], ['Dr. med. Erika', 'von der Beispiel (geb. Muster)'], ['Нина', 'Пример'], ['Ngọc Ánh', 'Nguyễn']] as [$vn, $nn]) check($pr(['vorname' => $vn, 'nachname' => $nn]) === [], "üblicher Name: $vn $nn");
check($pr(['vorname' => 'Ji-woo', 'nachname' => 'Seo', 'nachricht' => "Ich freue mich auf Ihre Antwort.\nJi-woo Seo"]) === [] && $pr(['platz' => 'block', 'adresse' => 'Am Casino 3']) === [], 'Nachname Seo und Anschrift sind keine Werbung');
check($pr(['dateien' => [['name' => 'www.example.org Angebot']]]) === ['link'] && $pr(['dateien' => [['name' => 'Lebenslauf Ida Probe']]]) === [], 'Dateiname mit Internetadresse');
check($pr(['email' => 'ida@@example.org']) === [] && $pr(['email' => 'https://example.org']) === ['link'], 'Tippfehler in der E-Mail ist kein Verdacht');
$satz = 'Guten Tag, hiermit bewerbe ich mich auf Ihre Stelle. Viele Grüße';
$lege('a000000000000001', ['stelle' => $s1, 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'email' => 'lena@example.org', 'nachricht' => $satz]);
Bewerbungen::einsammeln();
check($pr(['nachricht' => $satz]) === [] && $pr(['nachricht' => $satz, 'email' => 'LENA@example.org']) === ['doppelt'] && $pr(['nachricht' => $satz, 'vorname' => 'lena', 'nachname' => 'Beispiel']) === ['doppelt'], 'üblicher Satz: nur bei derselben Person doppelt');
$lege('a000000000000002', ['stelle' => $s1, 'vorname' => 'Jonas', 'nachname' => 'Probe', 'email' => 'jonas.probe@example.org', 'nachricht' => $satz]);
$lege('a000000000000003', ['stelle' => $s1, 'vorname' => 'Uwe', 'nachname' => 'Tippfehler', 'email' => 'uwe@@example.org', 'nachricht' => str_repeat('Ich arbeite gern mit Menschen. ', 8)]);
check(Bewerbungen::einsammeln() === 2 && $pr(['nachricht' => $satz]) === ['doppelt'] && $pr(['nachricht' => str_repeat('Ich arbeite gern mit Menschen. ', 8)]) === ['doppelt'], 'ab dem dritten Mal in einer Woche und bei langem Text doppelt');
$uwe = array_values(array_filter(Bewerbungen::liste(), fn($b) => $b['vorname'] === 'Uwe'))[0];
check($uwe['email'] === '' && str_contains(implode("\n", array_column(Bewerbungen::verlaufListe($uwe['id']), 'text')), 'uwe@@example.org'), 'ungültige E-Mail-Adresse steht im Verlauf');
Bewerbungen::$jetzt += (Verdacht::GLEICH_TAGE + 1) * 86400;
check($pr(['nachricht' => $satz]) === [], 'nach einer Woche zählt der übliche Satz neu');

// ---- Gleichzeitige Abfragen übernehmen jede Bewerbung genau einmal ----
for ($i = 0; $i < 5; $i++) $lege("b00000000000000$i", ['stelle' => $s1, 'vorname' => 'Parallel', 'nachname' => chr(65 + $i) . 'muster', 'email' => "p$i@example.org"], ["%PDF-1.4\n% $i\n", "%PDF-1.4\n% b$i\n"]);
$code = 'require $argv[1] . "/src/bootstrap.php"; require $argv[4]; PraxisherzPersonal\\Speicher::$data = $argv[2]; PraxisherzPersonal\\Bewerbungen::$austausch = $argv[3]; while (microtime(true) < (float)$argv[5]);
    PraxisherzPersonal\\Bewerbungen::einsammeln(function ($an) { echo "$an\n"; }, "P");';
$laeufe = [];
for ($i = 0; $i < 4; $i++) { $laeufe[$i] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', $code, '--', dirname(__DIR__), Speicher::$data, $hin, dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', (string)(($los ??= microtime(true) + 0.7))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre[$i]); }
$mails = '';
foreach ($laeufe as $i => $l) { $mails .= stream_get_contents($rohre[$i][1]); $fehlerText = stream_get_contents($rohre[$i][2]); check(proc_close($l) === 0 && $fehlerText === '', "Lauf $i: $fehlerText"); }
check(array_count_values(explode("\n", trim($mails))) === array_fill_keys(explode("\n", trim($mails)), 1) && substr_count($mails, "\n") === 5
    && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM bewerbungen WHERE vorname = 'Parallel'")->fetchColumn() === 5, 'gleichzeitig: jede einmal, eine Bestätigung je Bewerbung: ' . $mails);
$doppelt = false;
try { Speicher::pdo()->exec("INSERT INTO bewerbungen (vorname, nachname, quelle, eingang, extern) VALUES ('x', 'y', 'homepage', 1, 'b000000000000000')"); } catch (PDOException) { $doppelt = true; }
check($doppelt, 'Kennung in der Datenbank eindeutig');

// ---- Lehrpraxis über die Homepage ----
Lehrpraxis::$heute = '2027-02-10';
Lehrpraxis::$austausch = "$dir/fragebogen_personal";
$hp = static fn(): array => json_decode((string)file_get_contents("$hin/stellen.json"), true)['lehre'];
Bewerbungen::stellenMelden();
check($hp() === ['plaetze' => [], 'wochen' => []], 'Lehrplätze anfangs aus');
Lehrpraxis::platzSpeichern('famulatur', ['text' => 'Kommen Sie zu uns.', 'knopf' => 'Jetzt melden']);
Lehrpraxis::platzAn('famulatur', true);
Lehrpraxis::platzAn('pj', true);
$l = $hp();
check($l['plaetze'][0] === ['art' => 'famulatur', 'titel' => 'Famulatur', 'text' => 'Kommen Sie zu uns.', 'knopf' => 'Jetzt melden', 'zeitraum' => 'wochen'] && $l['plaetze'][1]['zeitraum'] === 'text'
    && $l['wochen'][0] === '2027-02-15' && count($l['wochen']) <= 60, 'Lehrplätze mit freien Wochen: ' . json_encode($l));
$lena = ['platz' => 'famulatur', 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'email' => 'lena@example.org', 'telefon' => '0170 0000000', 'uni' => 'Universität Musterstadt', 'semester' => '7',
    'adresse' => "Beispielweg 1\n12345 Musterstadt", 'famulatur' => 2, 'ziele' => 'Ultraschall üben', 'nachricht' => 'Ich freue mich.', 'wochen' => ['2027-03-01', '2027-03-08', '2027-03-09', 'x']];
$lege('aaaaaaaaaaaaaaaa', $lena, ["%PDF-1.4\n% Lebenslauf\n", 'kein pdf']);
$post = [];
check(Bewerbungen::einsammeln($senden, 'Praxis Beispiel') === 1 && Lehrpraxis::anfragenJeArt() === ['famulatur' => 1], 'Lehrbewerbung als Anfrage');
$p = Lehrpraxis::person(Lehrpraxis::liste()[0]['id']);
check($p['famulatur'] === 2 && $p['ziele'] === 'Ultraschall üben' && $p['quelle'] === 'homepage' && $p['nachricht'] === 'Ich freue mich.' && str_contains($p['notiz'], 'Semester: 7') && str_contains($p['notiz'], 'kein lesbares PDF')
    && array_map(fn($z) => [$z['von'], $z['bis'], $z['status']], $p['zeiten']) === [['2027-03-01', '2027-03-12', 'anfrage']], 'Angaben und Zeitraum: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(count(Lehrpraxis::dokumente($p['id'])) === 1 && Lehrpraxis::dokumente($p['id'])[0]['kategorie'] === 'bewerbung' && $p['bestaetigt'] > 0 && $post[0][1] === 'Deine Bewerbung: Famulatur' && str_contains($post[0][2], 'Praxis Beispiel'), 'PDF und Eingangsbestätigung');
check(in_array('2027-03-01', $hp()['wochen'], true) && !str_contains((string)file_get_contents("$hin/stellen.json"), 'Lena'), 'unbestätigte Bewerbung nimmt keine Woche weg, kein Name');
// inzwischen vergebene Woche in die Notiz; ohne Zeitraum bleibt es trotzdem eine Anfrage
$lege('bbbbbbbbbbbbbbbb', ['platz' => 'pj', 'vorname' => 'Finn', 'nachname' => 'Muster', 'email' => 'finn@example.org', 'telefon' => 'keine', 'uni' => 'Universität Musterstadt', 'zeitraum' => 'Herbst 2027', 'famulatur' => 3]);
Lehrpraxis::zeitraumSpeichern($p['zeiten'][0]['id'], $p['id'], '2027-03-01', '2027-03-12', 'geplant');
Lehrpraxis::wochenMelden();
check(!in_array('2027-03-01', $hp()['wochen'], true), 'bestätigte Woche nicht mehr zur Wahl');
$lege('cccccccccccccccc', ['vorname' => 'Mia', 'wochen' => ['2027-03-08'], 'nachricht' => '', 'ziele' => ''] + $lena);
Speicher::einstellen('lehr_auto_eingang', '0');
$post = [];
check(Bewerbungen::einsammeln($senden) === 2 && $post === [] && Lehrpraxis::anfragen() === 2, 'Schalter aus: keine E-Mail; Bewerbungen ohne Zeitraum zählen');
$je = array_column(Lehrpraxis::liste(), null, 'vorname');
check($je['Finn']['famulatur'] === 0 && str_contains($je['Finn']['notiz'], 'Herbst 2027') && str_contains($je['Finn']['notiz'], 'Telefon laut Bewerbung: keine') && $je['Finn']['anfrage'] && str_contains($je['Mia']['notiz'], 'Schon belegt'), 'Wunsch, Telefon und belegte Woche in der Notiz');
Lehrpraxis::archivieren($je['Finn']['id'], true);
check(Lehrpraxis::anfragen() === 1, 'im Archiv keine Anfrage mehr');
$lege('dddddddddddddddd', ['ziele' => 'siehe example.com'] + $lena);
Bewerbungen::einsammeln($senden);
check(count(Verdacht::liste(['akte' => true, 'bewerbungen' => false])) === 1 && Verdacht::liste(['akte' => false, 'bewerbungen' => true]) === [], 'Verdacht der Lehrpraxis nur mit „akte“');
check(fehler(fn() => Lehrpraxis::personSpeichern(0, ['vorname' => 'A', 'nachname' => 'B', 'art' => 'famulatur', 'famulatur' => 9], $erika), 'wievielte')
    && fehler(fn() => Lehrpraxis::personSpeichern(0, ['vorname' => 'A', 'nachname' => 'B', 'art' => 'block', 'ziele' => str_repeat('a', 1001)], $erika), 'Ziele'), 'Famulatur und Ziele geprüft');

// Höchstzahl je Bewerbung, einzelne belegte Woche, ausgeschalteter Lehrplatz, zwei Wünsche für dieselbe Woche
$neueLehre = static function (string $k, array $d) use ($lege): array {
    $lege($k, $d + ['nachname' => 'Muster', 'uni' => 'Universität Musterstadt', 'telefon' => '0170 0000000', 'nachricht' => '']);
    Bewerbungen::einsammeln();
    return (array)Lehrpraxis::person((int)Speicher::pdo()->query("SELECT id FROM lehr_personen WHERE extern = '$k'")->fetchColumn());
};
$kurzZ = static fn(array $p): array => array_map(fn($z) => $z['von'] . '/' . $z['bis'], $p['zeiten']);
$vorher = $hp()['wochen'];
$gier = $neueLehre('c000000000000001', ['platz' => 'famulatur', 'vorname' => 'Gier', 'email' => 'gier@example.org', 'wochen' => array_slice($vorher, 0, 27)]);
check(array_sum(array_map(fn($z) => (int)round((strtotime($z['bis']) - strtotime($z['von'])) / 604800 + 0.4), $gier['zeiten'])) === 6 && str_contains($gier['notiz'], 'Weitere Wunschwochen:') && str_contains($gier['notiz'], 'und 9 weitere') && $hp()['wochen'] === $vorher, 'höchstens sechs Wochen, freie Wochen bleiben: ' . $gier['notiz'] . json_encode($kurzZ($gier)));
Lehrpraxis::sperreSpeichern('2027-10-11', '2027-10-15', 'Umbau');
$teils = $neueLehre('c000000000000002', ['platz' => 'famulatur', 'vorname' => 'Teils', 'email' => 'teils@example.org', 'wochen' => ['2027-09-20', '2027-10-11', '2027-10-18', '2027-10-25']]);
check($kurzZ($teils) === ['2027-09-20/2027-09-24', '2027-10-18/2027-10-29'] && str_contains($teils['notiz'], 'Wunsch 11.–15.10.2027 nicht eingetragen: Gesperrter Zeitraum'), 'nur die gesperrte Woche fehlt: ' . $teils['notiz']);
$aus = $neueLehre('c000000000000003', ['platz' => 'block', 'vorname' => 'Aus', 'email' => 'aus@example.org', 'wochen' => ['2027-11-08', '2027-11-15']]);
check($aus['zeiten'] === [] && str_contains($aus['notiz'], 'ausgeschaltet') && str_contains($aus['notiz'], 'Weitere Wunschwochen: 08.–12.11.2027, 15.–19.11.2027'), 'ausgeschalteter Lehrplatz: Wünsche nur in der Notiz: ' . $aus['notiz']);
$zwei = $neueLehre('c000000000000004', ['platz' => 'famulatur', 'vorname' => 'Zwei', 'email' => 'zwei@@example.org', 'wochen' => ['2027-10-18']]);
check(str_contains(implode(' ', Lehrpraxis::pruefen('2027-10-18', '2027-10-22', $zwei['zeiten'][0]['id'])['hinweise']), 'schon eine Anfrage') && $zwei['email'] === '' && str_contains($zwei['notiz'], 'E-Mail laut Bewerbung: zwei@@example.org'), 'gleiche Woche doppelt angefragt; Tippfehler in der E-Mail in der Notiz');

// PJ ohne Zeitraum: Zusage nennt die Lücke und schließt die Anfrage
$pj = $neueLehre('c000000000000005', ['platz' => 'pj', 'vorname' => 'Paul', 'email' => 'paul@example.org', 'zeitraum' => 'Sommer 2027']);
check(str_contains(Lehrpraxis::zusage($pj, 'P')['text'], Lehrpraxis::ZEITRAUM_FEHLT) && !str_contains(Lehrpraxis::ausfuellen(['betreff' => 'x', 'text' => '{zeitraum}'], $pj, 'P')['text'], 'Zeitraum'), 'fehlender Zeitraum in der Zusage sichtbar');
$offenVorher = Lehrpraxis::anfragen();
Lehrpraxis::zusageGemerkt($pj['id'], $erika);
check(Lehrpraxis::anfragen() === $offenVorher - 1, 'nach der Zusage keine offene Anfrage mehr');

// Löschfrist ohne Zusage: abgesagt nach sechs Monaten, nie bearbeitet später, zugesagt nie
$jetztAlt = Bewerbungen::$jetzt;
Bewerbungen::$jetzt = time();
foreach ($teils['zeiten'] as $z) Lehrpraxis::zeitraumSpeichern($z['id'], $teils['id'], $z['von'], $z['bis'], 'abgesagt');
$gibt = static fn(array $x): bool => Lehrpraxis::person($x['id']) !== null;
$pdfT = Lehrpraxis::dokumentSpeichern($teils['id'], 'bewerbung', 'Lebenslauf.pdf', "%PDF-1.4\n% nur Teils\n", $erika);
$pfadT = Lehrpraxis::dokument($pdfT)['pfad'];
Bewerbungen::$jetzt = time() + (183 - 1) * 86400;
Lehrpraxis::aufraeumen();
check($gibt($teils) && $gibt($aus), 'vor Ablauf der Frist noch da');
Bewerbungen::$jetzt += 2 * 86400;
Bewerbungen::aufraeumen();
check(!$gibt($teils) && !is_file($pfadT) && $gibt($aus) && $gibt($pj) && $gibt($p) && $gibt($gier), 'abgesagte Bewerbung samt PDF gelöscht, die anderen nicht');
Bewerbungen::$jetzt = (int)strtotime('2029-06-01');
Bewerbungen::aufraeumen();
check(!$gibt($aus) && !$gibt($gier) && $gibt($pj) && $gibt($p) && Lehrpraxis::person($je['Mia']['id']) === null, 'nie bearbeitete später gelöscht, zugesagte bleiben');
Bewerbungen::$jetzt = $jetztAlt;

// ---- Ärztliche Stellen: fertig in der Liste (aus), zusätzliche Angaben der Bewerbung ----
Bewerbungen::fertigeStellen();
$arzt = array_values(array_filter(Bewerbungen::stellen(), fn($s) => in_array($s['art'], ['wba', 'arzt'], true)));
check(count($arzt) === 2 && array_sum(array_column($arzt, 'online')) === 0 && !preg_match('/gehalt|teilhab|partner/i', implode(' ', Bewerbungen::VORLAGEN['arzt'])), 'Weiterbildung und Facharzt fertig, ausgeschaltet');
Bewerbungen::stelleLoeschen($arzt[1]['id']);
Bewerbungen::fertigeStellen();
check(count(array_filter(Bewerbungen::stellen(), fn($s) => in_array($s['art'], ['wba', 'arzt'], true))) === 1, 'gelöschte kommt nicht wieder');
Speicher::einstellen('stellen_fertig', '');
Bewerbungen::fertigeStellen();
check(count(array_filter(Bewerbungen::stellen(), fn($s) => $s['art'] === $arzt[0]['art'])) === 1, 'vorhandene Art nicht verdoppelt');
$lege('eeeeeeeeeeeeeeee', ['stelle' => $arzt[0]['id'], 'vorname' => 'Jana', 'nachname' => 'Beispiel', 'email' => 'jana@example.org', 'fach' => 'Allgemeinmedizin', 'monate' => 0, 'ab' => 'ab 01.10.2027', 'umfang' => 'teil', 'ziele' => 'Sonographie']);
$lege('ffffffffffffffff', ['stelle' => $arzt[0]['id'], 'vorname' => 'Jan', 'nachname' => 'Beispiel', 'email' => 'jan@example.org', 'fach' => 'www.example.org', 'monate' => 900, 'umfang' => 'x']);
check(Bewerbungen::einsammeln($senden) === 1 && count(Verdacht::liste(['akte' => false, 'bewerbungen' => true])) === 1, 'Internetadresse im Fachgebiet: Verdacht');
$jana = Bewerbungen::liste($arzt[0]['id'])[0];
check(Bewerbungen::angabenText($jana['angaben']) === ['Fachgebiet' => 'Allgemeinmedizin', 'Bisherige Weiterbildung' => '0 Monate', 'Ab wann' => 'ab 01.10.2027', 'Umfang' => 'Teilzeit', 'Persönliche Ziele' => 'Sonographie']
    && Bewerbungen::eintrittVorschlag($jana['angaben']) === '2027-10-01' && Bewerbungen::eintrittVorschlag(['ab' => 'sofort']) === '' && Bewerbungen::bewerbung($b1)['angaben'] === [], 'Angaben gespeichert: ' . json_encode($jana['angaben']));

// ---- Vorlagen ----
check(array_keys(Textvorlagen::mitgeliefert('lehre')) === ['block', 'famulatur', 'pj'] && isset(Textvorlagen::mitgeliefert('stelle')['wba']) && Textvorlagen::recht('lehre') === 'akte' && Textvorlagen::recht('mail:absage') === 'bewerbungen' && Textvorlagen::recht('mail:x') === '', 'mitgelieferte Vorlagen und Rechte');
Textvorlagen::behalten('lehre', 'Sommer', ['text' => 'alt', 'knopf' => 'Los', 'fremd' => 'x']);
Textvorlagen::behalten('lehre', 'Sommer', ['text' => 'neu', 'knopf' => 'Los']);
Textvorlagen::behalten('lehre', 'Winter', ['text' => 'kalt']);
$ev = Textvorlagen::eigene('lehre');
check(array_values(array_map(fn($v) => $v['name'] . '=' . $v['daten']['text'], $ev)) === ['Sommer=neu', 'Winter=kalt'] && !isset(reset($ev)['daten']['fremd']) && Textvorlagen::eigene('stelle') === [], 'eigene Vorlage behalten, gleicher Name ersetzt');
[$so, $wi] = array_keys($ev);
check(fehler(fn() => Textvorlagen::umbenennen($so, 'Winter'), 'gibt es schon') && fehler(fn() => Textvorlagen::behalten('lehre', '', []), 'Name'), 'Namen geprüft');
Textvorlagen::umbenennen($so, 'Frühling');
Textvorlagen::loeschen($wi);
check(array_column(Textvorlagen::eigene('lehre'), 'name') === ['Frühling'], 'umbenannt und gelöscht');

// ---- Kontaktdaten ändern ----
$kb = Bewerbungen::anlegen(['vorname' => 'Kim', 'nachname' => 'Beispiel', 'stelle' => '0'], $erika, 'post');
check(fehler(fn() => Bewerbungen::kontakt($kb, ['email' => 'keine-adresse'], $erika), 'E-Mail') && Bewerbungen::bewerbung($kb)['email'] === '', 'ungültige Adresse abgelehnt');
Bewerbungen::kontakt($kb, ['email' => 'kim@example.org', 'telefon' => '030 1234567'], $erika);
$kv = Bewerbungen::verlaufListe($kb);
check(Bewerbungen::bewerbung($kb)['email'] === 'kim@example.org' && str_contains(json_encode($kv, JSON_UNESCAPED_UNICODE), 'Kontaktdaten geändert') && !str_contains(json_encode($kv), 'kim@'), 'Kontaktdaten geändert, der Verlauf nennt keinen Inhalt');
$pdo->prepare("UPDATE bewerbungen SET stand = 'eingestellt' WHERE id = ?")->execute([$kb]);
check(fehler(fn() => Bewerbungen::kontakt($kb, ['email' => 'neu@example.org'], $erika), 'Personalakte'), 'nach dem Einstellen nur noch in der Personalakte');

echo "Bewerbungen in Ordnung.\n";
