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

echo "Kalender: Seiten zu Telefontermin und mehreren Terminen in Ordnung.\n";
