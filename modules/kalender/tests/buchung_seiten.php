<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Seiten zu Telefontermin und mehreren Terminen: Einstellungen, „Termin vergeben“, Tagesliste, Rechte, Adressen ohne Patient und Nummer. Nur erfundene Daten; dort ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Speicher, Terminarten, Termine};

verbinden($dir);
foreach (['patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0770);
Speicher::$data = "$dir/daten";
$k = modul($dir);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678'], 'patient');
Verzeichnis::speichern(0, ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburt' => '1960-04-03', 'tel' => ['030 9876543']], 'patient');
const PIA = ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburtsdatum' => '1960-04-03'];
const TELEFON = ['apps' => ['/telefon/' => 'Telefon'], 'ids' => ['/telefon/' => 'telefon']];
$inhalt = static fn(string $html): string => substr($html, (int)strpos($html, '<main'));
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$tel = Terminarten::speichern($k, '', ['name' => 'Laborbesprechung', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => '']);
Terminarten::zeitenSpeichern($k, $tel, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '10-12'));

// ==== Telefontermin ====
// Einstellungen: Haken in „Name, Dauer und Hinweise“, der graue Wert sagt es
$h = $inhalt(anfrage('/einstellungen?art=' . $tel . '&mehr=name')['html']);
check(str_contains($h, 'Die Praxis ruft den Patienten an') && !str_contains($h, 'Praxis ruft an</span>') && str_contains($h, 'So lautet die SMS (90 Zeichen):'), "Haken mit Wortlaut: " . (preg_match("~kal-anrufwahl.{0,900}~s", $h, $m) ? $m[0] : substr($h, 0, 900)));
$felder = ['aktion' => 'art-speichern', 'art' => $tel, 'mehr' => 'name', 'name' => 'Laborbesprechung', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => '', 'anruf' => '1'];
check($tun($felder, 'kalender')['code'] === 303 && str_contains($text($tun($felder, 'kalender')), 'Recht'), 'nur mit dem Recht für Einstellungen');
$a = $tun($felder);
check(str_contains($a['ort'], '&mehr=name') && str_ends_with($a['ort'], '#name') && str_contains(anfrage('/einstellungen?art=' . $tel)['html'], '<span class="muted">10 Minuten, Praxis ruft an</span>'), $a['ort']);

// „Termin vergeben“: Pflichtfeld nur hier; die Zeiten und die Vorschau sagen „ab“
$h = $inhalt(anfrage('/vergeben?art=' . $tel)['html']);
check(str_contains($h, 'Nummer für den Anruf') && strpos($h, 'name="rueckruf"') < strpos($h, 'name="handy"') && str_contains($h, 'data-satz="Dienstag, 12. Januar ab 10:00 Uhr"') && str_contains($h, 'wir rufen Sie am <span data-kal-satzzeit>…</span> an.') && str_contains($h, 'Praxis ruft an'), 'Formular');
check(!str_contains(anfrage('/vergeben?art=akut')['html'], 'rueckruf'), 'nur beim Telefontermin');
$frage = static fn(array $p, string $art): array => (array)json_decode(anfrage('/patient', ['praxisherz-csrf' => CSRF, 'patient' => $p, 'handy' => '', 'art' => $art])['html'], true);
check($frage(PIA, $tel)['rueckruf'] === '030 9876543' || preg_replace('/\D/', '', $frage(PIA, $tel)['rueckruf']) === '0309876543', 'Vorschlag aus dem Verzeichnis: ' . json_encode($frage(PIA, $tel)['rueckruf'] ?? null));
check(!array_key_exists('rueckruf', $frage(PIA, 'akut')), 'sonst nicht mitgeschickt');
check(str_contains((string)json_decode(anfrage('/wunsch?art=' . $tel . '&text=')['html'] ?: '[]', true)['tage'][0]['zeiten'][0]['satz'] ?? '', ' ab '), 'Wunschzeit');
$in = ['aktion' => 'vergeben', 'terminart' => $tel, 'beginn' => (string)uhr('2027-01-12', '10:00'), 'patient' => MAX, 'handy' => '0171 2345678', 'von_seite' => 'vergeben'];
$a = $tun($in + ['rueckruf' => '']);
check($text($a) === 'Bitte die Nummer eintragen, unter der wir anrufen.' && str_contains($a['ort'], '/kalender/vergeben?art=' . $tel) && !preg_match('/Muster|2345678|4711/', $a['ort']), $a['ort']);
$a = $tun($in + ['rueckruf' => '030 1234567']);
check(str_starts_with($text($a), 'Termin vergeben.') && !preg_match('/1234567|2345678|Muster/', $a['ort']), $a['ort']);
$id = Speicher::zahl('SELECT MAX(id) FROM termine');
$menue = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(TELEFON))];
$h = $inhalt(anfrage('/', null, 'kalender', $menue)['html']);
check(preg_match('~class="primary small mit-icon" data-kal-anrufen="0301234567"~', $h) === 1 && str_contains($h, 'Zuerst fragen, wer am Apparat ist.') && !preg_match('~(href|action|title)="[^"]*1234567~', $h), 'Anrufen mit dem Modul Telefon');
$h = $inhalt(anfrage('/')['html']);
check(!str_contains($h, 'data-kal-anrufen') && str_contains($h, '<strong class="kal-nr kal-rufnr" data-kal-p>0301234567</strong>'), 'ohne das Modul Telefon die Nummer als Text');
$fassung = Termine::eins($k, $id)['fassung'];
$a = $tun(['aktion' => 'nicht-erreicht', 'id' => $id, 'fassung' => $fassung, 'von_tag' => '2027-01-12'], 'kalender');
check($a['code'] === 303 && str_contains($a['ort'], 'id=' . $id) && str_contains(anfrage('/')['html'], '1 × nicht erreicht, zuletzt 10:02'), 'Nicht erreicht');
check(str_contains($text($tun(['aktion' => 'nicht-erreicht', 'id' => $id], 'einstellen')), 'Recht'), 'nur mit dem Recht für den Kalender');
$h = $inhalt(anfrage('/angaben?id=' . $id)['html']);
check(str_contains($h, 'name="rueckruf"') && str_contains($h, 'value="0301234567"'), 'Angaben ändern');
check(str_contains(anfrage('/')['html'], '/kalender/assets/buchung.js?v=') && anfrage('/assets/buchung.css')['code'] === 200, 'eigene Dateien');

// ==== Mehrere Termine und zweiter Termin danach ====
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '4', 'symbol' => 'labor', 'hinweis' => '']);
Terminarten::zeitenSpeichern($k, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));
// Einstellung: rechts „nein“, Satz mit Beispiel, live beim Tippen
$h = $inhalt(anfrage('/einstellungen?art=' . $blut . '&mehr=zweiter')['html']);
check(preg_match('~<summary[^>]*>.*?Zweiter Termin danach.*?<span class="muted">nein</span>~s', $h) === 1 && str_contains($h, '<option value="' . $tel . '">Laborbesprechung</option>') && preg_match('~<select name="folge".*?</select>~s', $h, $m) === 1 && !str_contains($m[0], $blut), 'Einstellung, nie auf sich selbst');
$folge = ['aktion' => 'folge-speichern', 'art' => $blut, 'mehr' => 'zweiter', 'folge' => $tel, 'mindestens' => '3', 'einheit' => 'werktage'];
check(str_contains($text($tun($folge, 'kalender')), 'Recht'), 'nur mit dem Recht für Einstellungen');
$probe = anfrage('/zeiten-probe', $folge, 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]);
check($probe['code'] === 200 && str_contains((string)json_encode(json_decode($probe['html'], true), JSON_UNESCAPED_UNICODE), 'Laborbesprechung frühestens am <strong>Do 21.01.'), 'Beispiel beim Tippen: ' . $probe['html']);
$a = $tun($folge);
check(str_ends_with($a['ort'], '#zweiter') && preg_match('~Zweiter Termin danach.*?<span class="muted">Laborbesprechung</span>~s', anfrage('/einstellungen?art=' . $blut)['html']) === 1, $a['ort']);
check(str_contains($text($tun(['folge' => $blut] + $folge)), 'Terminart'), 'auf sich selbst');
// „Termin vergeben“: der übliche Weg offen, alles andere zugeklappt; die Suchfelder gehören zu keinem Formular
$h = $inhalt(anfrage('/vergeben?art=' . $blut)['html']);
check(str_contains($h, 'Danach: <strong>Laborbesprechung</strong>, frühestens 3 Werktage später') && str_contains($h, 'data-fest="folge:' . $tel . ':werktage:3"') && preg_match('~<details class="kal-andere kal-mehrere"[^>]*open~', $h) === 0 && !str_contains($h, 'data-da='), 'Weg offen');
check(preg_match_all('~<(input|select)[^>]*data-kal-(reihe|folge)="[^>]*~', $h, $m) === 6 && !array_filter($m[0], static fn(string $x): bool => !str_contains($x, 'form=""') || str_contains($x, ' name=')), 'die Felder suchen nur: ' . json_encode($m[0]));
$h = $inhalt(anfrage('/vergeben?art=akut')['html']);
check(!str_contains($h, 'class="kal-danach"') && str_contains($h, 'Mehrere Termine') && str_contains($h, 'Zweiter Termin danach'), 'ohne Einstellung nur zugeklappt');
// Vorschläge: nur mit Marke und Recht, schreiben nichts, ohne Patient
$koerper = ['art' => $blut, 'beginn' => (string)uhr('2027-01-18', '09:00'), 'weg' => 'reihe', 'einheit' => 'wochen', 'abstand' => '1', 'anzahl' => '4'];
$suche = static fn(array $p, string $rechte = 'kalender'): array => anfrage('/mehrere', $p, $rechte, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]);
$vor = Speicher::zahl('SELECT COUNT(*) FROM termine');
$d = json_decode($suche($koerper)['html'], true);
check(count($d['zeilen']) === 4 && $d['zeilen'][0]['wann'] === 'Mo 18.01.' && $d['sms']['ohne'] === 'Guten Tag, Ihre 4 Termine stehen fest. Der erste ist am Montag, 18. Januar um 09:00 Uhr. Ihre Praxis Dr. Beispiel' && str_contains($d['sms']['mit'], 'Zettel') && Speicher::zahl('SELECT COUNT(*) FROM termine') === $vor, json_encode($d, JSON_UNESCAPED_UNICODE));
check(isset(json_decode($suche(['anzahl' => '99'] + $koerper)['html'], true)['error']), 'Fehler als Satz');
check($suche($koerper, 'einstellen')['code'] === 403, 'ohne das Recht für den Kalender');
check(anfrage('/mehrere', $koerper)['code'] === 403, 'ohne Marke');
// Vergeben, Anzeige, Menü, Absagen
$ein = ['aktion' => 'vergeben', 'terminart' => $blut, 'beginn' => $koerper['beginn'], 'patient' => MAX, 'handy' => '0171 2345678', 'von_seite' => 'vergeben', 'mehr' => array_map('strval', array_column($d['zeilen'], 'beginn')), 'mehr_art' => array_fill(0, 4, $blut), 'mehr_weg' => 'reihe:wochen:1:4'];
$a = $tun(['mehr' => [$koerper['beginn'], '0'], 'kennung' => bin2hex(random_bytes(16))] + $ein);
check(str_contains($text($a), 'nichts vergeben') && !preg_match('/Muster|2345678|4711/', $a['ort']), $a['ort']);
$a = $tun($ein + ['kennung' => bin2hex(random_bytes(16))], 'kalender');
check(str_starts_with($text($a), 'Termine vergeben.') && str_contains($a['ort'], 'tag=2027-01-18') && Speicher::zahl('SELECT COUNT(*) FROM termine') === $vor + 4, $text($a));
$h = $inhalt(anfrage('/?tag=2027-01-18')['html']);
check(str_contains($h, '1 von 4') && str_contains($h, 'Alle 4 Termine zeigen') && preg_match('~name="ab_hier" value="0" checked~', $h) === 1 && str_contains($h, 'ab hier alle 4'), 'Tagesliste');
$id = Speicher::zahl('SELECT id FROM termine WHERE verbund_nr = 3 ORDER BY id DESC LIMIT 1');
check(str_contains($text($tun(['aktion' => 'absagen', 'id' => $id, 'ab_hier' => '1'], 'einstellen')), 'Recht'), 'nur mit dem Recht für den Kalender');
check(str_starts_with($text($tun(['aktion' => 'absagen', 'id' => $id, 'ab_hier' => '1'], 'kalender')), 'Termine abgesagt.') && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE verbund > 0 AND stand = 'gebucht'") === 2, 'ab hier');
// Nach einem Fehler steht die Liste in der Adresse, nur mit festen Formen
$h = anfrage('/vergeben?art=' . $blut . '&mehr=1,2&mehr_art=' . $blut . ',' . $blut . '&mehr_weg=reihe:wochen:1:2')['html'];
check(str_contains($h, 'data-da="1,2"') && str_contains($h, 'data-da-weg="reihe:wochen:1:2"') && !str_contains(anfrage('/vergeben?art=' . $blut . '&mehr=1,%22x&mehr_art=a')['html'], 'data-da='), 'Liste nach einem Fehler');

echo "Kalender: Seiten zu Telefontermin und mehreren Terminen in Ordnung.\n";
