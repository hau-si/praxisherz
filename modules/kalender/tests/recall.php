<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Termin aus dem Recall der Basis: persönlicher Link für ihre Nachricht (nie eine SMS von hier), Verweis auf der Seite „Termin vergeben“, Rückmeldung vergeben und abgesagt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Anliegen, Ansicht, Online, OnlineArten, Pflege, RecallTermin, Speicher, Terminarten, Terminlink, Termine, Terminzeiten, Warteliste, Zeit};

$dir = einrichten();
foreach (['homepage', 'meldungen', 'austausch', 'patienten'] as $o) mkdir("$dir/$o", 0770);
Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$dir/patienten";
Verzeichnis::speichern(0, ['nummer' => '4711', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1970', 'handy' => '0170 1234567'], 'patient', 'x');
Verzeichnis::speichern(0, ['nummer' => '12', 'nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburt' => '01.01.1980', 'email' => 'eva@example.org'], 'patient', 'x');
Verzeichnis::zuruecksetzen();
PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
verbinden($dir, [], [], ['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
$wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.19.0'];
$GLOBALS['kal_test_modul'] = $k = modul($dir);
Ansicht::$r = ['kalender' => true, 'absagen_alle' => true];
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
$vor = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $vor, ['mo' => '8-9', 'do' => '8-9']);
OnlineArten::speichern($k, $vor, ['online' => 'link', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
$schritt = static function (int $s = 0) use (&$k): void { Zeit::$jetzt += $s; Online::schritt($k); bote(); Online::schritt($k); };
$schritt(); $schritt(); $schritt();
$da = static function () use ($dir): array { $o = []; foreach (glob("$dir/arbeitsplatz/recall-*.json") ?: [] as $f) if (!str_contains($f, 'recall-link-')) { $o[] = (array)json_decode((string)file_get_contents($f), true); check(basename($f) === 'recall-' . end($o)['kennung'] . '.json', 'Dateiname'); unlink($f); } return $o; };
$bitte = static function (string $art, string $nummer = '12', string $geburt = '1980-01-01', string $kennung = '') use ($dir): string { $kennung = $kennung ?: bin2hex(random_bytes(16)); file_put_contents("$dir/arbeitsplatz/recall-link-$kennung.json", json_encode(['format' => 1, 'kennung' => $kennung, 'art' => $art, 'nummer' => $nummer, 'geburt' => $geburt, 'zeit' => Zeit::$jetzt])); return $kennung; };
$ohneSms = static fn() => check(glob("$dir/ausgang/*.json") === [], 'keine SMS von hier');
$tun = static function (array $in) use (&$k): array { $e = Aktionen::tun($k, $in, 'carla', 'Carla Muster'); RecallTermin::melden($k); return $e; };
const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];

// ---- Auskunft an die Basis: Welche Terminart hat einen Link? ----
$arten = array_column(Terminzeiten::daten($k)['arten'], 'link', 'kennung');
check($arten['akut'] === false && $arten[$vor] === true, 'link je Terminart: ' . json_encode($arten));

// ---- Link ----
$b = $bitte($vor);
$schritt();
$m = $da();
check(count($m) === 1 && $m[0]['was'] === 'link' && $m[0]['link'] === $b && preg_match('~^https://[^#]+/\?pb#([A-Za-z0-9_-]{22})$~D', $m[0]['adresse'], $x) === 1, 'Adresse erst nach der Bestätigung: ' . json_encode($m));
check(glob("$dir/arbeitsplatz/recall-link-*") === [] && Speicher::zeile('SELECT quelle, stand FROM terminlinks') === ['quelle' => 'recall', 'stand' => 'offen'], 'angelegt');
$schritt(1600); $schritt(3600); $ohneSms(); check($da() === [], 'nur einmal gemeldet');
check(Terminlink::vergeblich() === [], 'nie unter „Bitte klären“');
$bitte($vor, '12', '1980-01-01', $b); $schritt(); check(Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 1 && $da() === [], 'dieselbe Bitte zweimal');
$c = $bitte($vor); $schritt(); $m = $da(); check(count($m) === 1 && $m[0]['link'] === $c && str_ends_with($m[0]['adresse'], $x[1]) && Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 1, 'zweite Bitte: derselbe Link gilt weiter');
foreach (['falsches Geburtsdatum' => [$vor, '12', '1981-01-01'], 'unbekannt' => [$vor, '99', '1980-01-01'], 'ohne Link' => ['akut'], 'unbekannte Art' => ['gibtesnicht']] as $was => $p) {
    $b2 = $bitte(...$p); $schritt(); $m = $da();
    check(count($m) === 1 && $m[0]['link'] === $b2 && $m[0]['adresse'] === '', "$was: geht nicht: " . json_encode($m));
}
file_put_contents("$dir/arbeitsplatz/recall-link-" . str_repeat('a', 32) . '.json', 'x'); $schritt(); check($da() === [] && glob("$dir/arbeitsplatz/recall-link-*") === [], 'Unlesbares verworfen');
$bitte($vor); $schritt(1000); check($da() === [] && glob("$dir/arbeitsplatz/recall-link-*") === [], 'zu alte Bitte: Die Nachricht ist schon unterwegs, kein Link mehr');

// ---- Selbst gewählt, dann abgesagt ----
$z = array_values(array_filter(array_column(soll()['arten'], 'angebot')[0] ?? []))[0]; $n = bin2hex(random_bytes(16));
$wp['buchungen'][$n] = $z['platz']; eingang($n, $z['platz'], ['art' => 'buchung', 'buchung' => $n, 'platz' => $z['platz'], 'link' => $x[1], 'einwilligung' => true]); melden(); Online::schritt($k);
$m = $da();
check(count($m) === 2 && array_column($m, 'was') === ['termin', 'termin'] && array_unique(array_column($m, 'stand')) === ['vergeben'] && !array_diff([$b, $c], array_column($m, 'link')), 'gewählt: beide Erinnerungen erledigt: ' . json_encode($m));
check(!preg_match('/Eva|Beispiel|Vorsorge|1980/', (string)json_encode($m)), 'ohne Patient, Terminart und Uhrzeit');
$t = Speicher::zahl('SELECT termin FROM terminlinks WHERE id = 1');
$tun(['aktion' => 'absagen', 'id' => (string)$t]); $m = $da(); check(count($m) === 2 && array_unique(array_column($m, 'stand')) === ['abgesagt'], 'abgesagt');
$tun(['aktion' => 'zurueckholen', 'id' => (string)$t]); check(array_unique(array_column($da(), 'stand')) === ['vergeben'], 'zurückgeholt');
$e = Termine::verlegen($k, $t, ['terminart' => $vor, 'beginn' => (string)uhr('2027-01-21', '08:10'), 'einschieben' => '1', 'mehr' => '1'], 'Carla'); RecallTermin::melden($k); $m = $da(); check(count($m) === 2 && array_unique(array_column($m, 'stand')) === ['verlegt'] && array_unique(array_column($m, 'tag')) === ['2027-01-21'], 'verlegt: nur der neue Tag: ' . json_encode($m)); RecallTermin::melden($k); check($da() === [], 'einmal');
Termine::verlegenZurueck($k, $e['id'], 'Carla'); RecallTermin::melden($k); $m = $da(); check(count($m) === 2 && $m[0]['stand'] === 'verlegt' && $m[0]['tag'] !== '2027-01-21', 'Verlegen zurückgenommen');
$b3 = $bitte($vor); $schritt(); check($da()[0]['adresse'] === '', 'hat schon einen Termin dieser Art: kein Link');

// ---- Am Tresen: Verweis im Formular ----
$ein = ['aktion' => 'vergeben', 'terminart' => $vor, 'beginn' => (string)uhr('2027-01-18', '08:20'), 'patient' => MAX, 'handy' => '', 'anlass' => 'Geheimes', 'von_seite' => 'vergeben', 'einschieben' => '1'];
[$text] = $tun($ein + ['recall' => 'posten:17']); $m = $da();
check(str_contains($text, 'Die Erinnerung im Recall ist damit erledigt.') && count($m) === 1 && $m[0]['posten'] === 17 && $m[0]['nummer'] === '4711' && $m[0]['geburt'] === '1970-04-01' && $m[0]['stand'] === 'vergeben' && $m[0]['tag'] === '2027-01-18' && !str_contains((string)json_encode($m), 'Geheimes'), 'Tresen: ' . $text . json_encode($m));
$r = PraxisherzKalender\Rueckgaengig::offen($k, 'carla'); $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]); $m = $da(); check(count($m) === 1 && $m[0]['stand'] === 'abgesagt', '„Rückgängig“ gilt auch im Recall');
[$text] = $tun(['beginn' => (string)uhr('2027-01-18', '08:30'), 'recall' => 'sono:0123456789abcdef', 'recall_fuer' => 'sono-schilddruese'] + $ein); $m = $da();
check($m[0]['sono'] === '0123456789abcdef' && RecallTermin::artFuer('sono-schilddruese') === $vor && RecallTermin::artFuer('sono-herz') === '', 'aus Sono, Terminart gemerkt');
// Verlegt, bevor die Basis „vergeben“ gelesen hat: Es bleibt „vergeben“, mit dem neuen Tag
$tun(['beginn' => (string)uhr('2027-01-18', '08:50'), 'recall' => 'posten:18'] + $ein); $t = Speicher::zahl('SELECT MAX(id) FROM termine'); $e = Termine::verlegen($k, $t, ['terminart' => $vor, 'beginn' => (string)uhr('2027-01-21', '08:50'), 'einschieben' => '1', 'mehr' => '1'], 'Carla'); RecallTermin::melden($k);
$m = $da(); check(count($m) === 1 && $m[0]['stand'] === 'vergeben' && $m[0]['tag'] === '2027-01-21', 'noch nicht gelesen: ' . json_encode($m)); Termine::absagen($k, $e['id'], 'Carla'); RecallTermin::melden($k); check($da()[0]['stand'] === 'abgesagt', 'danach abgesagt');
[$text] = $tun(['beginn' => (string)uhr('2027-01-18', '08:40'), 'recall' => 'x:1', 'recall_fuer' => '../x', 'schon' => 1] + $ein); check($da() === [] && !str_contains($text, 'Recall'), 'fremder Verweis');
check(str_contains(Aktionen::zurueck(['aktion' => 'vergeben', 'von_seite' => 'vergeben', 'terminart' => $vor, 'recall' => 'posten:17', 'recall_fuer' => 'sono-herz'], new InvalidArgumentException('x')), '&recall=posten:17&fuer=sono-herz'), 'bleibt nach einem Fehler');

// ---- Über die Warteliste: Der Kalender weiß nicht, ob jemand im Recall steht, und meldet Terminart und Tag ----
$da(); Warteliste::einstellen('vorschlagen', '60'); $warten = static function (array $p, string $art) use (&$k, $vor): int { return Warteliste::vormerken($k, ['terminart' => $art, 'patient' => $p, 'handy' => $p['nummer'] === '4711' ? '0170 1234567' : '', 'warte_bis' => '28'], 'x')['id']; };
$w = $warten(MAX, $vor); check($da() === [], 'vormerken meldet nichts');
$t = Warteliste::anbieten($k, $w, uhr('2027-01-21', '08:30'), 'x'); RecallTermin::melden($k); check($da() === [], 'nur angeboten: nichts');
$tun(['aktion' => 'warte-ja', 'id' => (string)$w]); $tun(['aktion' => 'warte-ja', 'id' => (string)$w]); $m = $da();
check(count($m) === 1 && array_diff_key($m[0], ['kennung' => 1, 'zeit' => 1]) == ['format' => 1, 'was' => 'termin', 'stand' => 'vergeben', 'warteliste' => true, 'nummer' => '4711', 'geburt' => '1970-04-01', 'art' => $vor, 'tag' => '2027-01-21'] && !preg_match('/Max|08:30|0170/', (string)json_encode($m)), 'Zusage, einmal, ohne Name und Uhrzeit: ' . json_encode($m)); $kenn = $m[0]['kennung'];
check(array_slice(json_decode(Speicher::wert('recall'), true)['termine'], -1)[0]['ref'] === ['warteliste' => true], 'gemerkt ohne Patient');
$e = Termine::verlegen($k, $t, ['terminart' => $vor, 'beginn' => (string)uhr('2027-01-25', '08:10'), 'einschieben' => '1', 'mehr' => '1'], 'x'); RecallTermin::melden($k); $m = $da(); check(count($m) === 1 && $m[0]['kennung'] === $kenn && $m[0]['tag'] === '2027-01-25', 'verlegt: neuer Tag');
$tun(['aktion' => 'absagen', 'id' => (string)$e['id']]); $m = $da(); check(count($m) === 1 && $m[0]['kennung'] === $kenn && $m[0]['stand'] === 'abgesagt' && !isset($m[0]['nummer']), 'abgesagt');
$w = $warten(MAX, $vor); $t = Warteliste::anbieten($k, $w, uhr('2027-01-21', '08:40'), 'x'); $tun(['aktion' => 'warte-nein', 'id' => (string)$w]); check($da() === [], 'lehnt ab: nichts');
// Nicht erschienen zählt wie abgesagt, auch wenn es erst am nächsten Tag jemand vermerkt; berichtigt gilt er wieder
$w = $warten(MAX, $vor); $t = Warteliste::anbieten($k, $w, uhr('2027-01-21', '08:50'), 'x'); $tun(['aktion' => 'warte-ja', 'id' => (string)$w]); $da(); $jetzt = Zeit::$jetzt; Zeit::$jetzt = uhr('2027-01-22', '09:00'); RecallTermin::melden($k); check($da() === [], 'Tag danach: nichts Neues');
Termine::stand($k, $t, 'nicht_erschienen', 'x'); RecallTermin::melden($k); $m = $da(); check(count($m) === 1 && $m[0]['stand'] === 'abgesagt', 'nicht erschienen'); Termine::stand($k, $t, 'gebucht', 'x'); RecallTermin::melden($k); check($da()[0]['stand'] === 'vergeben', 'berichtigt'); Zeit::$jetzt = $jetzt;
// Ohne Handynummer ruft das Team an und vergibt den Termin selbst; hat es die Erinnerung gewählt, zählt nur diese
$warten(EVA, 'akut'); $ein2 = ['aktion' => 'vergeben', 'terminart' => 'akut', 'patient' => EVA, 'von_seite' => 'vergeben', 'einschieben' => '1', 'schon' => '1'];
[$text] = $tun(['beginn' => (string)uhr('2027-01-18', '10:20')] + $ein2); $m = $da(); check(str_contains($text, 'Von der Warteliste genommen.') && count($m) === 1 && $m[0]['warteliste'] && $m[0]['nummer'] === '12' && $m[0]['art'] === 'akut', 'am Telefon angenommen: ' . $text . json_encode($m));
$warten(EVA, 'akut'); $tun(['beginn' => (string)uhr('2027-01-18', '10:30'), 'recall' => 'posten:5'] + $ein2); $m = $da(); check(count($m) === 1 && $m[0]['posten'] === 5, 'Erinnerung gewählt: nur diese');
$tun(['beginn' => (string)uhr('2027-01-18', '10:40')] + $ein2); check($da() === [], 'stand nicht auf der Warteliste: nichts');
$ohne = ['nummer' => '', 'vorname' => 'Jonas', 'nachname' => 'Probe', 'geburtsdatum' => '1990-01-01']; $warten($ohne, 'akut'); $tun(['beginn' => (string)uhr('2027-01-18', '10:50'), 'patient' => $ohne] + $ein2); check($da() === [], 'ohne Patientennummer: nichts');

// ---- Aufräumen; ohne Ordner und ohne Offenes geschieht nichts ----
Zeit::$jetzt += 30 * 86400; Pflege::lauf($k); check($da() === [] && json_decode(Speicher::wert('recall'), true)['termine'] === [], 'vorbei: nichts mehr gemerkt');
$v = Speicher::zahl('PRAGMA data_version'); $w = Speicher::zahl('SELECT total_changes()'); RecallTermin::melden($k); check(Speicher::zahl('SELECT total_changes()') === $w, 'nichts Offenes: schreibt nicht');
echo "Kalender: Termin aus dem Recall in Ordnung.\n";
