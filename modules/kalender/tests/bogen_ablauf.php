<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Fragebogen, der von selbst mitgeht: nach Absage und neuer Zeit, Haken herausgenommen, derselbe Bogen nur einmal, Schalter aus, nachts, Absage während des Versands, anderer Patient.
// Das Modul Fragebogen ist nachgestellt, es wird nichts verschickt. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Angaben, AnlassAnsicht, Anliegen, Ansicht, Erstvorstellung, Menue, RegelnAktionen, Speicher, Terminarten, Terminbogen, Termine, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'bogen', 'bogen/antworten'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Terminbogen::$austausch = "$dir/bogen";
verbinden($dir, [], [], ['texte' => ['rueck' => 0, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten";
$pat = static function (array $p): void { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); Verzeichnis::speichern(0, $p, 'patient'); Verzeichnis::zuruecksetzen(); };
$pat(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678']);
$pat(['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-02-03', 'handy' => '0171 5550199']);
const EVA = ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-02-03'];
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$paar = sodium_crypto_box_keypair();
$liste = static fn(bool $an = true) => file_put_contents("$dir/bogen/kurzboegen.json", json_encode(['format' => 1, 'zeit' => time(), 'schluessel' => base64_encode(sodium_crypto_box_publickey($paar)), 'boegen' => $an ? [['id' => 8, 'titel' => 'Vor der Blutabnahme', 'symbol' => 'dokument', 'ab' => 0]] : [], 'kann' => ['neutral', 'aenderungen']]));
$holt = static function (string $ordner = 'auftraege') use ($dir, $paar): array { $o = []; foreach (glob("$dir/bogen/$ordner/*.json") ?: [] as $f) { $o[] = (array)json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)json_decode((string)file_get_contents($f), true)['box']), $paar), true); unlink($f); } return $o; };
$stand = static fn(int $id): string => strip_tags((string)AnlassAnsicht::boegen($k, (array)Termine::eins($k, $id)));
$letzter = static fn(): int => Speicher::zahl('SELECT MAX(id) FROM termine');
$antwort = static function (string $auftrag, int $id, array $d) use ($dir, $k): void {
    $pub = (string)base64_decode((string)file_get_contents("$dir/bogen/antwort-schluessel")); $kennung = (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
    file_put_contents("$dir/bogen/antworten/$auftrag-" . bin2hex(random_bytes(3)) . '.json.enc', base64_encode(sodium_crypto_box_seal((string)json_encode($d + ['format' => 1, 'auftrag' => $auftrag, 'anliegen' => $kennung, 'titel' => 'Vor der Blutabnahme', 'zeit' => time()]), $pub)));
    Terminbogen::einsammeln($k);
};
$leer = static function () use ($k, $holt): void { foreach (Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht'") as $z) Termine::absagen($k, (int)$z['id'], 'x'); Terminbogen::nachholen($k); $holt(); $holt('aenderungen'); foreach (['terminboegen', 'bogen_faellig'] as $t) Speicher::tun("DELETE FROM $t"); Speicher::tun("UPDATE termine SET bogen_wieder = ''"); };
$liste();
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]); Terminarten::zeitenSpeichern($k, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-9'));
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'bogen' => '8']); $tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '1']);
/** Wie das Formular: Der Haken ist vorgewählt */
$vergibt = static function (string $tag, string $uhr, array $mehr = [], array $weg = []) use ($tun, $blut, $letzter): array { $m = $tun(array_diff_key($mehr + ['aktion' => 'vergeben', 'terminart' => $blut, 'beginn' => (string)uhr($tag, $uhr), 'patient' => MAX, 'handy' => '0171 2345678', 'bogen_frage' => '1', 'bogen' => '1', 'bogen_vor' => '1', 'zweiter' => '1', 'schon' => '1'], array_flip($weg))); return [$letzter(), $m[0]]; };

// ---- Absage der Praxis, der Link ist zurückgezogen. Gilt der Termin wieder oder wählt der Patient neu, bekommt er einen neuen Fragebogen
[$id] = $vergibt('2027-01-21', '08:00'); $b = $holt(); check(count($b) === 1 && empty($b[0]['selbst']), 'verschickt');
Termine::absagen($k, $id, 'x'); Terminbogen::nachholen($k); check(count($holt('aenderungen')) === 1, 'Link zurückgezogen');
Termine::zurueckholen($k, $id, 'x'); check(!str_contains($stand($id), 'Fragebogen verschickt'), 'sagt nicht mehr „verschickt“: ' . $stand($id));
Terminbogen::nachholen($k); $c = $holt(); check(count($c) === 1 && $c[0]['auftrag'] !== $b[0]['auftrag'] && str_contains($stand($id), 'Fragebogen verschickt'), 'zurückgeholt: neuer Fragebogen ' . json_encode($c));
$antwort($b[0]['auftrag'], $id, ['stand' => 'zurueck']); Terminbogen::nachholen($k, true); check($holt() === [], 'die späte Bestätigung löst nichts aus');
Termine::absagen($k, $id, 'x'); Terminbogen::nachholen($k); $holt('aenderungen'); $antwort($c[0]['auftrag'], $id, ['stand' => 'zurueck']);
$alt = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]); $neu = Speicher::schreiben(static fn(): int => Termine::verschiebenPerLink($k, $alt, null, uhr('2027-02-02', '08:00'), bin2hex(random_bytes(16)), true));
Terminbogen::nachholen($k); check(count($holt()) === 1 && str_contains($stand($neu), 'Fragebogen verschickt'), 'neue Zeit per Link: neuer Fragebogen');
// Gleich wieder zurückgeholt, bevor die Absage übergeben ist: Der Link in der Hand des Patienten gilt weiter
Termine::absagen($k, $neu, 'x'); Termine::zurueckholen($k, $neu, 'x'); Terminbogen::nachholen($k); check($holt() === [] && $holt('aenderungen') === [] && str_contains($stand($neu), 'Fragebogen verschickt'), 'derselbe Link gilt weiter');
// War der Patient schneller als die Absage, gehen seine Antworten nicht verloren
$a = (string)Speicher::zeile("SELECT auftrag FROM terminboegen WHERE termin = ? AND stand = 'unterwegs'", [$neu])['auftrag'];
Termine::absagen($k, $neu, 'x'); Terminbogen::nachholen($k); $holt('aenderungen'); $antwort($a, $neu, ['stand' => 'da', 'zeilen' => [['frage' => 'Nüchtern?', 'text' => 'ja, seit gestern']]]);
check(str_contains($stand($neu), 'ja, seit gestern'), 'ausgefüllt vor der Absage: ' . $stand($neu));
Termine::zurueckholen($k, $neu, 'x'); Terminbogen::nachholen($k); check($holt() === [], 'dann braucht er keinen zweiten');
$leer();

// ---- Haken herausgenommen oder nie vorgesehen: bleibt nach Absage und Zurückholen dabei
[$id] = $vergibt('2027-01-20', '08:00', [], ['bogen']); check($holt() === [], 'ohne Haken');
Termine::absagen($k, $id, 'x'); Termine::zurueckholen($k, $id, 'x', false, false); Terminbogen::nachholen($k, true); check($holt() === [] && Terminbogen::offen($id) === '', 'der Haken bleibt draußen');
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '0']); [$id] = $vergibt('2027-01-25', '08:00', [], ['bogen', 'bogen_vor']); $tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '1']);
Termine::absagen($k, $id, 'x'); Termine::zurueckholen($k, $id, 'x', false, false); Terminbogen::nachholen($k, true); check($holt() === [], 'vor dem Einschalten vergeben');
$leer();

// ---- Derselbe Fragebogen in 30 Tagen nur einmal, auch beim Vergeben im Team; danach kommt er nicht überraschend
check(str_contains(AnlassAnsicht::haken($k, Terminarten::eine($blut), 0), 'name="bogen_vor"'), 'das Formular sagt, dass der Haken schon stand');
[$eins] = $vergibt('2027-01-20', '08:00'); check(count($holt()) === 1, 'erster');
[$id, $m] = $vergibt('2027-03-10', '08:00'); check($holt() === [] && str_contains($m, 'ging in den letzten 30 Tagen schon hinaus') && str_contains($stand($id), 'schon hinaus'), "zweiter Termin: $m");
foreach (['terminboegen' => 'zeit'] as $t => $f) Speicher::tun("UPDATE $t SET $f = $f - 31 * 86400"); Terminbogen::nachholen($k, true); check($holt() === [], 'auch nach 31 Tagen nicht von selbst');
Speicher::tun('UPDATE bogen_faellig SET zeit = zeit - 31 * 86400'); Terminbogen::nachholen($k, true); check($holt() === [] && Terminbogen::offen($id) === '', 'und wartet nicht ewig');
$tun(['aktion' => 'bogen-schicken', 'id' => (string)$id]); check(count($holt()) === 1, 'auf Klick geht er immer');
$leer();
// Wer den Haken selbst setzt, will ihn schicken
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '0']); check(!str_contains(AnlassAnsicht::haken($k, Terminarten::eine($blut), 0), 'bogen_vor'), 'nicht vorgewählt');
$vergibt('2027-01-20', '08:00', [], ['bogen_vor']); $vergibt('2027-01-21', '08:00', [], ['bogen_vor']); check(count($holt()) === 2, 'selbst gesetzter Haken'); $tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '1']); $leer();
// Wird der Termin mit dem ersten Bogen abgesagt, bekommt der andere Termin seinen eigenen
[$eins] = $vergibt('2027-01-20', '08:00'); [$id] = $vergibt('2027-02-10', '08:00'); check(count($holt()) === 1, 'einer für beide');
Termine::absagen($k, $eins, 'x'); Terminbogen::nachholen($k); $holt('aenderungen'); Terminbogen::nachholen($k, true); check(count($holt()) === 1 && str_contains($stand($id), 'Fragebogen verschickt'), 'der verbliebene Termin');
$leer();

// ---- „Geht von selbst mit“ ausgeschaltet: Was noch wartet, geht nicht mehr hinaus. Nachts holt die Pflege nichts nach
$liste(false); [$id] = $vergibt('2027-01-20', '08:00', [], ['bogen_frage', 'bogen', 'bogen_vor']); Terminbogen::nachholen($k); check(Terminbogen::offen($id) !== '', 'wartet');
$liste(); Zeit::$jetzt = uhr('2027-01-12', '23:00'); Terminbogen::nachholen($k, true); check($holt() === [], 'nicht um 23 Uhr');
Zeit::$jetzt = uhr('2027-01-13', '07:59'); Terminbogen::nachholen($k, true); check($holt() === [], 'nicht vor 8 Uhr');
Zeit::$jetzt = uhr('2027-01-12', '09:00'); $tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '0']); Terminbogen::nachholen($k, true); check($holt() === [] && Terminbogen::offen($id) === '', 'ausgeschaltet: geht nicht mehr hinaus');
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '1']); $leer();

// ---- Absage genau während des Versands: Der Auftrag liest hier den Schlüssel, da sagt jemand ab
if (function_exists('pcntl_fork') && function_exists('posix_mkfifo')) {
    [$id] = $vergibt('2027-01-26', '08:00', [], ['bogen_frage', 'bogen', 'bogen_vor']); $holt(); Speicher::tun('DELETE FROM terminboegen'); Speicher::tun("INSERT OR REPLACE INTO bogen_faellig(termin, quelle, zeit) VALUES(?, 'team', 0)", [$id]);
    $pub = file_get_contents("$dir/bogen/antwort-schluessel"); unlink("$dir/bogen/antwort-schluessel"); posix_mkfifo("$dir/bogen/antwort-schluessel", 0660);
    $pid = pcntl_fork();
    if ($pid === 0) { usleep(400000); $db = new PDO('sqlite:' . glob("$dir/daten/*.db")[0]); $db->exec("UPDATE termine SET stand = 'abgesagt' WHERE id = $id; DELETE FROM bogen_faellig WHERE termin = $id"); file_put_contents("$dir/bogen/antwort-schluessel", $pub); posix_kill(posix_getpid(), 9); }
    Terminbogen::nachholen($k); pcntl_waitpid($pid, $x); unlink("$dir/bogen/antwort-schluessel"); file_put_contents("$dir/bogen/antwort-schluessel", $pub);
    check($holt() === [] && !Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ?', [$id]), 'abgesagt während des Versands: nichts geht hinaus');
    $leer();
}

// ---- „Rückgängig“ nach „Fragebogen schicken“: geht nur, solange der Auftrag da liegt; zu spät bleibt der Link gültig
[$id] = $vergibt('2027-01-29', '08:00'); check(str_starts_with(RegelnAktionen::rueckgaengig($k, 'bogen-schicken', (string)$id, 'x'), 'Zurückgenommen') && $holt() === [], 'zurückgenommen');
$tun(['aktion' => 'bogen-schicken', 'id' => (string)$id]); $holt(); scheitert(static fn() => RegelnAktionen::rueckgaengig($k, 'bogen-schicken', (string)$id, 'x'), InvalidArgumentException::class, 'zu spät');
Terminbogen::nachholen($k); check($holt('aenderungen') === [] && str_contains($stand($id), 'Fragebogen verschickt'), 'der Link gilt weiter'); $leer();

// ---- Berichtigte Zuordnung: Die Antworten des einen stehen nie beim anderen, der richtige bekommt seinen eigenen Bogen
$zu = static function (int $id, ?array $p) use ($k): void { Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, $p, 'Carla Muster')); Terminbogen::nachholen($k); };
[$id] = $vergibt('2027-01-27', '08:00'); $b = $holt(); $antwort($b[0]['auftrag'], $id, ['stand' => 'da', 'warn' => ['Epilepsie'], 'zeilen' => [['frage' => 'Vorerkrankungen', 'text' => 'Epilepsie']]]);
$zu($id, ['nachname' => 'Mustermann-Neu'] + MAX); check(str_contains($stand($id), 'Epilepsie') && $holt() === [] && array_column($holt('aenderungen'), 'art') === ['patient'], 'dieselbe Nummer: nichts geht verloren');
Speicher::tun("UPDATE termine SET daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+491715550199', 'handy_von' => 'patient']), 'termin'), $id]);
$zu($id, EVA); check(!str_contains($stand($id), 'Epilepsie'), 'Antworten von Max nicht bei Eva: ' . $stand($id));
$c = $holt(); check(count($c) === 1 && $c[0]['name'] === 'Eva Beispiel' && $c[0]['nummer'] === '4712' && !Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE warn = 1'), 'Eva bekommt ihren eigenen: ' . json_encode($c));
// Noch nicht ausgefüllt: Der Link gilt nicht mehr, und was noch kommt, steht nirgends. Auch „Zuordnung aufgehoben“ löst ihn
$zu($id, null); check(array_column($holt('aenderungen'), 'auftrag') === [$c[0]['auftrag']] && str_contains($stand($id), 'Wartet auf die Zuordnung') === (bool)Termine::eins($k, $id)['menue'], 'aufgehoben: ' . $stand($id));
$antwort($c[0]['auftrag'], $id, ['stand' => 'da', 'zeilen' => [['frage' => 'Vorerkrankungen', 'text' => 'Asthma']]]); $zu($id, MAX); check(!str_contains($stand($id), 'Asthma'), 'zu spät Ausgefülltes steht nicht bei jemand anderem: ' . $stand($id));
$leer();

// ---- Selbst gebucht: Das Modul Fragebogen erfährt es, der ausgefüllte Bogen wartet dort auf das Team
[$id] = $vergibt('2027-01-28', '08:00', [], ['bogen_frage', 'bogen', 'bogen_vor']); $holt(); Speicher::tun('DELETE FROM terminboegen'); Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+491712345678', 'handy_von' => 'verzeichnis']), 'termin'), $id]);
Terminbogen::schicken($k, $id, 0, 'x'); check(($holt()[0]['selbst'] ?? false) === true, 'selbst gebucht');
$leer();

// ---- Neuer Patient, nur durch einen Fragebogen im Verzeichnis: In T2med fehlt er noch
$erst = Erstvorstellung::anlegen($k)[0]; Terminarten::zeitenSpeichern($k, $erst, ['do' => '8-12']);
$nina = ['nummer' => '', 'vorname' => 'Nina', 'nachname' => 'Neumann', 'geburtsdatum' => '1988-03-05']; $id = (int)Termine::vergeben($k, ['terminart' => $erst, 'beginn' => uhr('2027-01-21', '09:00'), 'patient' => $nina, 'handy' => '0171 5550101'], 'x')['id'];
$pat(['nummer' => '', 'vorname' => 'Nina', 'nachname' => 'Neumann', 'geburt' => '1988-03-05']);
check(str_starts_with((string)Erstvorstellung::lage(Termine::eins($k, $id))['text'], 'Neuer Patient, bitte in T2med anlegen'), 'ohne Patientennummer weiter neu');

// ---- Ansagen einer weiteren Terminart entstehen nicht: nach einer Stunde rot, mit Weg zur Hilfe
Menue::speichern($k, ['telefon' => '1', 'gesperrt' => '1', 'telefon_tage' => '14', 'telefon_min' => '1440'], 'x', $blut); Menue::einrichten($k); $o = Menue::ordner();
file_put_contents("$o/bereit.json", json_encode(Menue::bereit($k))); file_put_contents("$o/telefon.json", '{"format":1,"stand":"ok","arten":[]}');
Speicher::setzen('menue_an', json_encode(['name' => 'x', 'zeit' => Zeit::jetzt() - 2 * 86400])); check([Menue::zustand($k)['art'], Menue::ansagenHaengen()] === ['gelb', false], 'erst gelb');
Speicher::setzen('menue_zustand', json_encode(['grund' => 'neu', 'seit' => Zeit::jetzt() - 3700])); $z = Menue::zustand($k);
check([$z['art'], $z['ziel']] === ['rot', 'ablauf'] && str_contains($z['text'], 'ließen sich nicht erzeugen'), 'nach einer Stunde rot: ' . json_encode($z, JSON_UNESCAPED_UNICODE));
echo "Kalender: Fragebogen nach Absage, neuer Zeit, anderem Patienten und nur einmal in Ordnung.\n";
