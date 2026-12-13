<?php
declare(strict_types=1);
// Modul personal: Stellen und Bewerbungen – Ausschreiben, Meldung an die Homepage, Übernahme von dort, Schritte mit E-Mail, Einstellen, Löschfrist. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Bewerbungen, Dokumente, Personal, Speicher};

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
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 22, 'Schema 22');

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
Bewerbungen::$jetzt += (Bewerbungen::LOESCHEN_TAGE + 1) * 86400;
check(Bewerbungen::aufraeumen() === 1 && Bewerbungen::bewerbung($b3) === null && Bewerbungen::bewerbung($b2) !== null, 'nach sechs Monaten gelöscht, laufende bleibt');

// Mailvorlagen ändern
$d = [];
foreach (Bewerbungen::MAILS as $art => [$be, $te]) { $d['betreff_' . $art] = $be; $d['text_' . $art] = $te; }
$d['text_absage'] = 'Leider nein, {vorname}.';
Bewerbungen::vorlagenSpeichern($d);
check(Bewerbungen::mail('absage', Bewerbungen::bewerbung($b2), '')[1] === 'Leider nein, Jonas.', 'eigene Vorlage');
$d['text_eingang'] = '';
check(fehler(fn() => Bewerbungen::vorlagenSpeichern($d), 'jeden Text'), 'leerer Text abgelehnt');

echo "Bewerbungen in Ordnung.\n";
