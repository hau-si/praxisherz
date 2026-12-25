<?php
declare(strict_types=1);
// Aufbau des Moduls: gemeinsame Stellen, an denen mehrere Teile hängen. Bestätigung „In T2med gesperrt“ (T2medSperre), Aktionen und Rechte, Textlänge, Adresse des Links,
// E-Mail-Adresse des Patienten, feste Nummer je Terminart, wann ein Termin vereinbart wurde. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aenderlink, Aktionen, Ansicht, Kontakt, Nachricht, Pflege, Rueckgaengig, Speicher, T2medSperre, Terminarten, Termine, Zeit};

$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir);
$quellen = [];
foreach (glob(dirname(__DIR__) . '/src/*.php') as $f) $quellen[basename($f, '.php')] = (string)file_get_contents($f);

// ---- In T2med gesperrt ----
check(T2medSperre::offen() === [] && T2medSperre::hinweis() === '' && T2medSperre::bestaetigt('akut') === null && !T2medSperre::gilt('akut', '2027-01-12', 600, 605), 'noch keine Zeiten: nichts offen, nichts bestätigt');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(T2medSperre::offen() === [['art' => 'akut', 'name' => 'Akuttermin', 'zeiten' => 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', 'wann' => '', 'was' => 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', 'satz' => 'Akuttermin, Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', 'kennung' => T2medSperre::offen()[0]['kennung'], 'pruef' => T2medSperre::offen()[0]['pruef']]]
    && T2medSperre::hinweis() === 'Bitte in T2med sperren: Akuttermin, Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00.', json_encode(T2medSperre::offen(), JSON_UNESCAPED_UNICODE));
T2medSperre::bestaetigen('akut', 'Carla');
check(T2medSperre::hinweis() === '' && T2medSperre::bestaetigt('akut') === ['name' => 'Carla', 'zeit' => Zeit::jetzt()] && T2medSperre::unbestaetigt('akut') === '', 'der Haken erledigt auch den Hinweis, wenn nur diese Terminart Zeiten hat');
check(T2medSperre::gilt('akut', '2027-01-12', 600, 605) && T2medSperre::gilt('akut', '2027-01-13', 535, 540) && !T2medSperre::gilt('akut', '2027-01-13', 535, 545) && !T2medSperre::gilt('akut', '2027-01-16', 600, 605), 'gilt je Wochentag und nur ganz innerhalb');
$b = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
Terminarten::zeitenSpeichern($k, $b, ['di' => '8-9']);
T2medSperre::bestaetigen('akut', 'Carla');
check(array_column(T2medSperre::offen(), 'art') === [$b] && T2medSperre::gilt('akut', '2027-01-12', 600, 605) && !T2medSperre::gilt($b, '2027-01-12', 480, 490), 'zwei Terminarten mit Zeiten: Der Haken der einen erledigt den Hinweis der anderen nicht');
// Der Knopf bestätigt genau, was dastand: Hat sich inzwischen etwas geändert, geschieht nichts
$posten = array_map(static fn(array $p): string => $p['kennung'] . ':' . $p['pruef'], T2medSperre::offen());
Terminarten::zeitenSpeichern($k, $b, ['di' => '8-9:30']);
check(scheitert(fn() => T2medSperre::bestaetigenPosten($posten, 'Carla', []), InvalidArgumentException::class, 'geändert') === 'Die Zeiten haben sich geändert, bitte noch einmal ansehen.' && scheitert(fn() => T2medSperre::bestaetigenPosten([], 'Carla', []), InvalidArgumentException::class, 'leer') !== '' && count(T2medSperre::offen()) === 1, 'alter Stand bestätigt nichts');
Aktionen::tun($k, ['aktion' => 't2med-gesperrt', 'posten' => array_map(static fn(array $p): string => $p['kennung'] . ':' . $p['pruef'], T2medSperre::offen())], 'carla', 'Carla');
check(T2medSperre::offen() === [] && T2medSperre::gilt($b, '2027-01-12', 480, 570) && T2medSperre::bestaetigt($b)['name'] === 'Carla', 'Knopf „In T2med gesperrt“');
Terminarten::zeitenSpeichern($k, $b, []); Terminarten::zeitenSpeichern($k, 'akut', []);
check(T2medSperre::hinweis() === '', 'alle Zeiten weg: nichts zu tun, eine zu lange Sperre in T2med schadet nicht');
foreach ($quellen as $name => $text) check($name === 'UmstellungZeiten' ? preg_match('/online_haken|t2med_sperren/', $text) === 1 : !preg_match($name === 'T2medSperre' ? '/online_haken|t2med_sperren/' : '/online_haken|t2med_sperren|t2med_gesperrt/', $text), "$name liest die Bestätigungen selbst statt über T2medSperre");

// ---- Aktionen: jede an einer Stelle, jede mit einem Recht aus module.toml, jeder Knopf mit einer bekannten Aktion ----
preg_match_all('/^id = "([a-z_]+)"/m', substr($toml = (string)file_get_contents(dirname(__DIR__) . '/module.toml'), (int)strpos($toml, '[[rights]]')), $x);
$rechte = array_intersect($x[1], ['kalender', 'absagen_alle', 'sperren', 'einstellen']);
check(count($rechte) === 4, 'Rechte des Moduls: ' . implode(', ', $x[1]));
$alle = array_merge(array_keys(Aktionen::RECHTE), ...array_map(static fn(string $c): array => array_keys($c::RECHTE), Aktionen::EIGENE));
check($alle === array_unique($alle), 'Aktion doppelt: ' . implode(', ', array_diff_key($alle, array_unique($alle))));
foreach ($alle as $a) check(in_array(Aktionen::recht($a), $rechte, true), "Aktion $a ohne gültiges Recht");
foreach (Aktionen::EIGENE as $c) check(array_diff_key($c::RUECK, $c::RECHTE) === [] && !preg_grep('/\.$/', $c::RUECK), "$c: „Rückgängig“ nur zu eigenen Aktionen, Text ohne Punkt");
// Der Router steht außerhalb des Namensraums: Jede Klasse, die er nennt, muss oben eingebunden sein
$router = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
preg_match('/^use PraxisherzKalender\\\\\{(.*)\};$/m', $router, $x); $da = array_map('trim', explode(',', $x[1] ?? ''));
foreach (array_keys($quellen) as $name) if (preg_match('/(?<![\\w\\\\])' . $name . '::/', $router)) check(in_array($name, $da, true), "index.php: $name nicht eingebunden");
foreach ($quellen as $name => $text) {
    preg_match_all("/(?:self|Ansicht)::form\('([a-z0-9-]+)'|name=\"aktion\" value=\"([a-z0-9-]+)\"/", $text, $x);
    foreach (array_filter([...$x[1], ...$x[2]]) as $a) check(in_array($a, $alle, true), "$name: Knopf mit unbekannter Aktion $a");
}
scheitert(fn() => Aktionen::tun($k, ['aktion' => 'gibt-es-nicht'], 'carla', 'Carla'), InvalidArgumentException::class, 'unbekannte Aktion');
check(array_unique(Rueckgaengig::texte()) === Rueckgaengig::texte(), '„Rückgängig“ mit zwei gleichen Texten');
// Eigene Stile und Skripte nur, wenn die Datei da ist; Skripte vor kalender.js, damit sie dessen Ereignisse hören
$kopf = Ansicht::kopf();
foreach (['erinnerung', 'zeiten', 'buchung', 'ausfall'] as $t) foreach (['css', 'js'] as $e) check(str_contains($kopf, "$t.$e") === is_file(dirname(__DIR__) . "/public/assets/$t.$e") && (!str_contains($kopf, "$t.js") || strpos($kopf, "$t.js") < strpos($kopf, 'kalender.js')), "$t.$e");

// ---- Texte: „um“ und „ab“, erste Fassung, die in eine SMS passt; Adressen bleiben, wie sie sind ----
check(Zeit::satz('2027-01-14', '10:05') === 'Donnerstag, 14. Januar um 10:05 Uhr' && Zeit::satz('2027-01-14', '10:05', true) === 'Donnerstag, 14. Januar ab 10:05 Uhr', 'Zeit::satz');
[$lang, $genau, $kurz] = [str_repeat('a', 161), str_repeat('b', 160), 'kurz'];
check(Nachricht::kuerzen([$lang, $genau, $kurz]) === $genau && Nachricht::kuerzen([$kurz, $genau]) === $kurz && Nachricht::kuerzen([$lang]) === $lang, 'die erste, die passt; sonst die letzte');
foreach (['Montag, 4. Mai um 11:00 Uhr', 'Donnerstag, 24. September um 10:00 Uhr'] as $wann) check(Nachricht::kuerzen([str_repeat('c', 123) . $wann, str_repeat('d', 122) . $wann], $wann) === str_repeat('d', 122) . $wann, 'an jedem Tag dieselbe Fassung');
check(Nachricht::kuerzen([['„Praxis“ – ', 'https://www.example.org/–', ' …']]) === '"Praxis" - https://www.example.org/– ...', 'Zeichen ersetzt, nie im Link');
check(Nachricht::gruss($k) === 'Ihre Praxis Dr. Beispiel', 'Unterschrift');

// ---- Adresse des Links in der SMS: nur hier gebaut ----
check(Aenderlink::mitCode('AbC') === '' && Aenderlink::adresse($k, ['link' => '']) === '', 'ohne Adresse der Homepage kein Link');
Speicher::setzen('online_adresse', 'https://www.example.org');
check(Aenderlink::mitCode('AbC') === 'https://www.example.org/?pt#AbC' && Aenderlink::mitCode('') === '' && Aenderlink::adresse($k, ['link' => '']) === '' && preg_match('~^https://www\.example\.org/\?pt#[A-Za-z0-9_-]{22}$~D', Aenderlink::adresse($k, ['link' => str_repeat('0a', 16)])) === 1, 'Adresse');
foreach ($quellen as $name => $text) check($name === 'Aenderlink' || !preg_match("~'/?\?pt~", $text), "$name baut die Adresse des Links selbst");

// ---- E-Mail an den Patienten: nur hinterlegt und seine eigene; abgelehnt = nie, Zustimmung nur, wenn verlangt ----
check(Kontakt::mail(['patient' => MAX]) === ['mail' => '', 'grund' => 'Keine E-Mail-Adresse im Verzeichnis.'], 'kein Verzeichnis');
mkdir("$dir/patienten", 0770); mkdir("$dir/meldungen", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
Verzeichnis::$ordner = "$dir/patienten";
$schreiben = static function (string $was, mixed ...$a): mixed { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); try { return Verzeichnis::$was(...$a); } finally { Verzeichnis::zuruecksetzen(); } };      // Module lesen nur
$rid = $schreiben('speichern', 0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01'], 'patient', 'x');
$mail = static function (bool $nurJa = false): array { return Kontakt::mail(['patient' => MAX], $nurJa); };
check($mail()['grund'] === 'Keine E-Mail-Adresse im Verzeichnis.', 'keine Adresse');
$schreiben('speichern', $rid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'email' => 'max@example.org'], 'patient', 'x');
check($mail() === ['mail' => 'max@example.org', 'grund' => ''] && $mail(true) === ['mail' => '', 'grund' => 'Hat E-Mails noch nicht zugestimmt.'], 'nicht gefragt: nur, wo keine Zustimmung nötig ist: ' . json_encode($mail(true), JSON_UNESCAPED_UNICODE));
$schreiben('einwilligungSetzen', $rid, 'ja', 'hand', 'x', null, 'email'); check($mail(true)['mail'] === 'max@example.org', 'zugestimmt');
$schreiben('einwilligungSetzen', $rid, 'nein', 'hand', 'x', null, 'email'); check($mail() === ['mail' => '', 'grund' => 'Möchte keine E-Mails.'] && $mail(true)['mail'] === '', 'abgelehnt: nie');
$schreiben('einwilligungSetzen', $rid, 'ja', 'hand', 'x', null, 'email');
$schreiben('speichern', 0, ['name' => 'Heim Beispiel', 'email_fest' => 'max@example.org', 'telefon' => '030 23125100'], 'fest', 'x');
check($mail()['mail'] === '' && $mail()['grund'] === 'Die E-Mail-Adresse gehört nicht nur dem Patienten.', 'Adresse eines Heims: nie, ' . json_encode($mail(), JSON_UNESCAPED_UNICODE));

// ---- Feste Nummer je Terminart: nie zweimal, 62 und 63 ausgelassen („-“ und „_“ am Ende des Links) ----
$nr = static fn(string $kennung): int => (int)Terminarten::eine($kennung)['nr'];
check($nr('akut') === 1 && $nr($b) === 2, 'der Reihe nach');
$c = Terminarten::speichern($k, '', ['name' => 'Impfung', 'dauer' => '5']); Terminarten::speichern($k, $c, ['name' => 'Impfungen']);
check($nr($c) === 3, 'Ändern behält die Nummer');
Speicher::tun('DELETE FROM bedarf WHERE terminart = ?', [$c]); Speicher::tun('DELETE FROM zeitplaene WHERE terminart = ?', [$c]); Speicher::tun('DELETE FROM terminarten WHERE kennung = ?', [$c]);
check($nr(Terminarten::speichern($k, '', ['name' => 'Impfung', 'dauer' => '5'])) === 4, 'die Nummer einer gelöschten Terminart kommt nicht wieder');
Speicher::setzen('terminart_nr', '60');
check([$nr(Terminarten::speichern($k, '', ['name' => 'A', 'dauer' => '5'])), $nr(Terminarten::speichern($k, '', ['name' => 'B', 'dauer' => '5'])), $nr(Terminarten::speichern($k, '', ['name' => 'C', 'dauer' => '5']))] === [61, 64, 65], '62 und 63 ausgelassen, danach geht es weiter');

// ---- vereinbart: beim Vergeben, Verlegen und Zurückholen neu; „Rückgängig“ stellt den alten Zeitpunkt wieder her ----
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$jetzt = Zeit::jetzt();
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla');
$wann = static fn(int $id): int => Speicher::zahl('SELECT vereinbart FROM termine WHERE id = ?', [$id]) - $jetzt;
$letzter = static fn(): int => Speicher::zahl('SELECT MAX(id) FROM termine');
$rueck = static function () use ($k, $tun): void { $tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]); };
$merken = static fn(int $id): int => Speicher::tun("INSERT INTO erinnerungen(termin, stufe, weg, stand, zeit) VALUES(?, 1, 'sms', 'gesendet', ?)", [$id, Zeit::jetzt()]);
$tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => '10:00', 'patient' => MAX]); $eins = $letzter();
check($wann($eins) === 0, 'vergeben'); $merken($eins);
Zeit::$jetzt = $jetzt + 100; $tun(['aktion' => 'verlegen', 'id' => (string)$eins, 'tag' => '2027-01-14', 'uhr' => '10:10']); $zwei = $letzter();
check($zwei !== $eins && $wann($zwei) === 100, 'verlegt'); $merken($zwei);
$rueck();
check(Termine::eins($k, $eins)['stand'] === 'gebucht' && $wann($eins) === 0 && Speicher::zeilen('SELECT termin FROM erinnerungen') === [['termin' => $eins]] && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Verlegen zurückgenommen, auch mit verschickter Erinnerung');
$tun(['aktion' => 'absagen', 'id' => (string)$eins]); $rueck();
check(Termine::eins($k, $eins)['stand'] === 'gebucht' && $wann($eins) === 0, 'Absage zurückgenommen: Er war nie abgesagt');
$tun(['aktion' => 'absagen', 'id' => (string)$eins]); Zeit::$jetzt = $jetzt + 300; $tun(['aktion' => 'zurueckholen', 'id' => (string)$eins]);
check(Termine::eins($k, $eins)['stand'] === 'gebucht' && $wann($eins) === 300, 'zurückgeholt: neu vereinbart');
Zeit::$jetzt = uhr('2027-02-20', '09:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0, 'nach der Löschfrist sind auch die Erinnerungen weg');

echo "Kalender: Aufbau und gemeinsame Stellen in Ordnung.\n";
