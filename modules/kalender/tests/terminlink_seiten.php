<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Seiten der weiteren Buchungswege: „Online buchen und absagen“, Frage vor der Buchung, „Patient wählt selbst“, „Bitte klären“, „Terminlinks“, Anliegen im Telefon über POST /kalender/anliegen.
// Nur erfundene Daten; auf den Seiten ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Anliegen, Nachricht, Online, OnlineArten, Speicher, Terminarten, Terminlink, Termine, Zeit};

foreach (['homepage', 'patienten', 'meldungen', 'austausch', 'austausch/uebergabe'] as $o) mkdir("$dir/$o", 0770);
Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch";
Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1970', 'handy' => '0151 23456789', 'nummer' => '4711'], 'patient', 'x');
Verzeichnis::speichern(0, ['nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburt' => '02.05.1980', 'handy' => '0152 1112223', 'nummer' => '4712'], 'patient', 'x');
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
Zeit::$jetzt = uhr('2027-01-12', '10:02'); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $wp['plugin'] = '0.19.0';
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'symbol' => 'labor']); Terminarten::zeitenSpeichern($k, $blut, ['do' => '8-9', 'mo' => '8-9']);
$einst = "/einstellungen?art=$blut&mehr=absagen"; $vergeben = "/vergeben?art=$blut";
$seite = static fn(string $p, string $r = 'kalender,absagen_alle,einstellen'): string => anfrage($p, null, $r)['html'];
$nurText = static fn(string $h): string => trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($h))));
$hat = static function (string $h, string ...$worte) use ($nurText): void { foreach ($worte as $w) check(str_contains($h, $w) || str_contains($nurText($h), $w), "„{$w}“ fehlt: " . (getenv("ZEIG") ? $nurText($h) : "")); };
$ohne = static function (string $h, string ...$worte): void { foreach ($worte as $w) check(!str_contains($h, $w), "„{$w}“ steht da"); };
$zeile = static fn(string $h): string => (string)strstr((string)strstr($h, 'id="absagen"'), '</details>', true);
$takt = static function () use (&$k): void { Speicher::zuruecksetzen(); for ($i = 0; $i < 2; $i++) { bote(); Online::schritt($k); } bote(); };

// ---- Ausgeschaltet: Es ist, als gäbe es das alles nicht ----
$h = $seite($vergeben); $hat($h, 'Link zum Selbstwählen: an dieser Terminart ausgeschaltet.', 'mehr=absagen#absagen'); $ohne($h, 'link-schicken', 'Patient wählt selbst');
$ohne($seite($vergeben, 'kalender'), 'mehr=absagen#absagen', 'Selbstwählen');                    // wer es nicht einschalten kann, liest davon nichts
$ohne($seite('/vergeben?art=akut'), 'Selbstwählen', 'Patient wählt selbst');
$ohne($seite('/'), 'Terminlink');
$hat($seite('/links'), 'In den letzten 30 Tagen wurde kein Terminlink verschickt.');
check(anfrage('/links', null, 'einstellen')['code'] !== 200 || !str_contains($seite('/links', 'einstellen'), 'Terminlink'), 'nur mit Recht');

// ---- Einstellung ----
$h = $seite($einst);
$hat($h, 'Aus', 'Nur mit Terminlink', 'Für alle auf der Homepage', 'Diese Termine vergeben nur Sie.', 'Auf der Homepage steht davon nichts. Nur wer von Ihnen einen Link bekommt, kann wählen.', 'Auf Ihrer Homepage steht dann neben „Ich bin akut krank“ die Kachel „Termin buchen“. Ihr bisheriger Link „Andere Termine“ bleibt.',
    'die nächsten 4 Wochen', 'am Tag davor', 'höchstens 2 je halbem Tag', 'In den nächsten 4 Wochen sind 48 Zeiten frei: 24 gehen online, 24 bleiben bei Ihnen.', 'Mo 08:00–09:00, Do 08:00–09:00', 'Notfall- und Krisenwörter');
$ohne($zeile($h), 'Vor der Buchung eine Frage stellen');
check(str_contains($h, 'id="absagen" open') && preg_match('#Online buchen und absagen</strong><span class="muted">aus</span>#', $h) === 1, 'grauer Wert „aus“, Zeile offen');
$f = ['aktion' => 'onlineart-speichern', 'art' => $blut, 'mehr' => 'absagen', 'online_name' => '', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50'];
$a = $tun(['online' => 'link'] + $f); check(str_contains($text($a), 'in T2med gesperrt') && str_ends_with($a['ort'], '#absagen') && str_contains($a['ort'], "art=$blut&mehr=absagen"), $a['ort']);
check(str_contains($text($tun(['online' => 'alle', 'gesperrt' => '1'] + $f)), 'ärztlich geprüft'), 'für alle nur mit geprüften Wörtern');
check($text($tun(['online' => 'link', 'gesperrt' => '1'] + $f, 'kalender')) === 'Dafür fehlt das Recht.', 'nur mit Recht');
$a = $tun(['online' => 'link', 'gesperrt' => '1'] + $f); check($text($a) === 'Blutabnahme ist jetzt mit Terminlink buchbar.', $text($a));
Speicher::zuruecksetzen(); $h = $seite($einst); $hat($h, 'Mit Terminlink wird nicht gefragt.', 'Wenn Patienten absagen oder verschieben'); check(str_contains($h, '<span class="muted">nur mit Terminlink</span>'), 'grauer Wert');
$hat($seite('/einstellungen'), 'Andere Terminarten online'); $ohne($seite('/einstellungen'), 'Andere Terminarten kommen später.');

// ---- Frage ----
$q = ['aktion' => 'frage-speichern', 'art' => $blut, 'mehr' => 'absagen', 'frage_an' => '1', 'frage' => 'Haben Sie Brustschmerzen?', 'richtig' => 'ja', 'hinweis' => ''];
check($text($tun($q)) === 'Bitte nicht nach Beschwerden fragen.', 'nie nach Beschwerden');
check($text($tun(['frage' => 'Haben wir die Blutabnahme mit Ihnen vereinbart?', 'hinweis' => 'Bitte rufen Sie uns vorher an.'] + $q)) === 'Frage gespeichert.', 'gespeichert');
$hat($seite($einst), 'Wer „Nein“ antippt, sieht: „Bitte rufen Sie uns vorher an.“ und kann diesen Termin nicht online buchen.', 'Nur Organisatorisches fragen, nie nach Beschwerden oder Krankheiten.');
$h = $seite('/einstellungen?mehr=frage'); $hat($h, 'Am besten keine Frage: Wer krank ist, soll schnell durchkommen.', 'Frage vor der Buchung'); check(str_contains($h, 'id="frage" open'), 'Zeile beim Akuttermin');
check(str_ends_with($tun(['art' => 'akut', 'frage' => 'Waren Sie schon einmal bei uns?'] + $q)['ort'], '#frage'), 'zurück zur Zeile'); $tun(['aktion' => 'frage-speichern', 'art' => 'akut']);

// ---- „Patient wählt selbst“ ----
$hat($seite($vergeben), '„Patient wählt selbst“ geht gerade nicht.');                                       // noch kein Kontakt zur Homepage
Speicher::zuruecksetzen(); Online::schritt($k); $takt();
$h = $seite($vergeben);
$hat($h, 'Patient wählt selbst', 'Guten Tag, bitte wählen Sie bis zum 26. Januar Ihren Termin: https://www.example.org/?pb#… Ihre Praxis Dr. Beispiel', 'Der Link gilt bis Di 26.01. und nur für einen Termin. Dafür sind gerade 48 Zeiten frei.', 'Eilt es, bitte selbst einen Termin vergeben oder anrufen.', 'in 2 Wochen');
check(substr_count($h, 'name="ab_tage"') === 1 && !str_contains($h, 'in 4 Wochen</option>') && preg_match('/value="link-schicken" formnovalidate/', $h) === 1, 'Frühestens: nur, was in den Zeitraum passt');
$p = ['aktion' => 'link-schicken', 'terminart' => $blut, 'von_seite' => 'vergeben', 'patient' => MAX, 'handy' => '0151 23456789', 'kennung' => bin2hex(random_bytes(16)), 'ab_tage' => '0'];
$pruef = static fn(array $wer): array => (array)json_decode(anfrage('/patient', ['praxisherz-csrf' => CSRF, 'patient' => $wer, 'art' => $blut, 'handy' => ''])['html'], true);
check($pruef(MAX)['link'] === '', 'noch keiner unterwegs');
$a = $tun(['handy' => ''] + $p); check(str_contains($text($a), 'Keine Handynummer') && str_ends_with($a['ort'], '#selbst') && str_contains($a['ort'], "/vergeben?art=$blut"), $a['ort']);
$a = $tun($p); check($text($a) === 'Terminlink wird gleich verschickt.' && str_starts_with($a['ort'], '/kalender/?'), $a['ort']);
$h = $seite((string)substr($a['ort'], 9)); $hat($h, 'Terminlink wird gleich verschickt', 'Rückgängig', '1 Terminlink unterwegs'); check(substr_count($h, 'Terminlink wird gleich verschickt') === 1, 'die Meldung steht einmal da');
check($pruef(MAX)['link'] === 'Di 26.01.' && $pruef(['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-02'])['link'] === '', 'schon unterwegs');
check(str_contains($text($tun(['kennung' => bin2hex(random_bytes(16))] + $p)), 'Ein Link ist schon unterwegs, gültig bis Di 26.01.'), 'nicht zweimal');
// Rückgängig auf der Seite
Speicher::zuruecksetzen(); $r = (int)Speicher::zahl("SELECT id FROM rueck WHERE login = 'carla'");
check($text($tun(['aktion' => 'zurueck', 'id' => $r])) === 'Zurückgenommen. Es ging keine SMS hinaus.' || str_contains($text($tun(['aktion' => 'rueckgaengig', 'id' => $r])), 'Zurückgenommen'), 'Rückgängig');
Speicher::zuruecksetzen(); check(Speicher::zahl("SELECT COUNT(*) FROM terminlinks WHERE stand = 'zurueck'") === 1, 'zurückgenommen');

// ---- Seite „Terminlinks“ und „Bitte klären“ ----
$tun(['kennung' => bin2hex(random_bytes(16))] + $p); Speicher::zuruecksetzen(); $id = Speicher::zahl('SELECT MAX(id) FROM terminlinks');
$h = $seite('/links'); $hat($h, 'Unterwegs', 'Mustermann, Max', 'Blutabnahme', 'geschickt am Di 12.01., 10:02 Uhr von Carla Muster', 'gilt bis Di 26.01.', 'Zurückziehen', 'Beendet', 'zurückgezogen');
check(str_contains($h, 'data-kal-p') && !str_contains($h, '+49151'), 'der Name lässt sich ausblenden, keine Nummer');
$a = $tun(['aktion' => 'link-zurueckziehen', 'id' => $id, 'seite' => 'links']); check(str_starts_with($text($a), 'Terminlink zurückgezogen.') && str_starts_with($a['ort'], '/kalender/links'), $a['ort']);
Speicher::zuruecksetzen(); Speicher::tun("UPDATE terminlinks SET stand = 'abgelaufen' WHERE id = ?", [$id]);
$h = $seite('/'); $hat($h, 'Bitte klären', 'Mustermann, Max', 'hat den Terminlink nicht benutzt (Blutabnahme, geschickt am Di 12.01. von Carla Muster).', 'Termin vergeben', 'Noch einmal schicken', 'Erledigt'); $ohne($h, 'Am Telefon nie bestätigen');
$hat(anfrage('/hinweise')['html'], '1 Terminlink nicht benutzt');
$a = $tun(['aktion' => 'link-termin', 'id' => $id]); check(preg_match('#^/kalender/vergeben\?art=' . $blut . '&vorgang=[0-9a-f]{32}$#D', $a['ort']) === 1, 'ohne Angaben in der Adresse: ' . $a['ort']);
$h = $seite(substr($a['ort'], 9)); $hat($h, 'Mustermann'); check(str_contains($h, 'data-fest='), 'Patient steht fest');
$a = $tun(['aktion' => 'link-nochmal', 'id' => $id]); check($text($a) === 'Terminlink wird gleich verschickt.', $text($a)); $ohne($seite('/'), 'nicht benutzt');
Speicher::zuruecksetzen(); $id = Speicher::zahl('SELECT MAX(id) FROM terminlinks'); Speicher::tun("UPDATE terminlinks SET stand = 'fehler', meldung = 'Die Homepage antwortet nicht. Es ging keine SMS hinaus.' WHERE id = ?", [$id]);
$hat($seite('/'), 'Der Terminlink für', 'kam nicht an (Blutabnahme, Di 12.01. von Carla Muster). Die Homepage antwortet nicht. Es ging keine SMS hinaus.');
$tun(['aktion' => 'link-erledigt', 'id' => $id]); $ohne($seite('/'), 'kam nicht an');

// ---- „Warum nicht online?“ an der freien Zeit ----
$h = $seite('/?tag=2027-01-14'); $hat($h, 'nur mit Terminlink', "art=$blut&amp;mehr=absagen#absagen");
$hat($seite('/woche?tag=2027-01-14'), 'Diese Zeit steht nicht auf der Homepage. Wählen kann sie nur, wer von Ihnen einen Terminlink bekommt.');

// ---- Anliegen im Telefon: die Wege über POST /kalender/anliegen ----
$h = anfrage('/anliegen', [], 'kalender'); check(str_contains($h['html'], 'Sitzung abgelaufen'), 'nur mit Marke');

// ---- Fremdes in den Feldern steht nie als HTML da ----
$tun(['frage' => 'Alles <b>gut</b>?', 'hinweis' => '"><script>x</script>'] + $q); $ohne($seite($einst), '<b>gut', '<script>x');
echo "Kalender: Seiten für weitere Terminarten online, Frage und Terminlink in Ordnung.\n";
