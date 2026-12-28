<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Einladung zum Kontrolltermin: versiegelte Übergabe aus dem Modul Auswertung, Terminlink bis zum letzten Tag mit Link zum Fragebogen, Umzug des Bogens an den Termin, Blutabnahme davor.
// Auswertung, Fragebogen, Homepage und Basis sind nachgestellt; es wird nichts verschickt. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Anliegen, Einladung, Mehrere, NaechsteTermine, Nachricht, Online, OnlineArten, Pflege, RecallTermin, Speicher, TagAnsicht, Terminarten, Terminbogen, Termine, VergebenAnsicht, Zeit};

$dir = einrichten();
foreach (['homepage', 'meldungen', 'austausch', 'patienten', 'bogen', 'bogen/auftraege', 'bogen/antworten', 'bogen/aenderungen', 'auswertung'] as $o) mkdir("$dir/$o", 0770);
Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$dir/patienten";
const PERSONEN = ['4711' => ['Max', 'Mustermann', '1970-04-01'], '4712' => ['Eva', 'Beispiel', '1980-01-01'], '4713' => ['Nora', 'Beispiel', '1960-02-03'], '4714' => ['Otto', 'Probe', '1955-05-05'], '4715' => ['Ida', 'Probe', '1950-06-06'], '4716' => ['Tom', 'Probe', '1951-07-07'],
    '4721' => ['Ada', 'Muster', '1951-01-01'], '4722' => ['Bea', 'Muster', '1952-01-01'], '4723' => ['Cem', 'Muster', '1953-01-01'], '4724' => ['Dora', 'Muster', '1954-01-01'], '4725' => ['Emil', 'Muster', '1955-01-01'], '4726' => ['Finn', 'Muster', '1956-01-01'],
    '4727' => ['Gina', 'Muster', '1957-01-01'], '4728' => ['Hugo', 'Muster', '1958-01-01'], '4729' => ['Inge', 'Muster', '1959-01-01'], '4730' => ['Jan', 'Muster', '1960-01-01'], '4731' => ['Kim', 'Muster', '1961-01-01'], '4732' => ['Lia', 'Muster', '1962-01-01'], '4733' => ['Mia', 'Muster', '1963-01-01']];
foreach (PERSONEN as $n => [$v, $z, $g]) Verzeichnis::speichern(0, ['nummer' => (string)$n, 'nachname' => $z, 'vorname' => $v, 'geburt' => $g, 'handy' => '0151 23456' . substr((string)$n, -3)], 'patient', 'x');
Verzeichnis::zuruecksetzen();
PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Terminbogen::$austausch = "$dir/bogen"; NaechsteTermine::$austausch = "$dir/auswertung";
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
$wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.23.0'];
$GLOBALS['kal_test_modul'] = $k = modul($dir);
Ansicht::$r = ['kalender' => true, 'einstellen' => true, 'absagen_alle' => true]; Ansicht::$csrf = 'x';
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
$kon = Terminarten::speichern($k, '', ['name' => 'Kontrolle', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $kon, ['mo' => '8-9', 'do' => '8-9']);
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '9-10'));
OnlineArten::speichern($k, $kon, ['online' => 'link', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
$paar = sodium_crypto_box_keypair();
file_put_contents("$dir/bogen/kurzboegen.json", json_encode(['format' => 1, 'zeit' => time(), 'schluessel' => base64_encode(sodium_crypto_box_publickey($paar)), 'link' => [8, 9, 11, 12, 13, 14], 'kann' => ['neutral', 'aenderungen'],
    'boegen' => [['id' => 8, 'titel' => 'Zuckerbogen', 'symbol' => 'dokument', 'ab' => 0], ['id' => 9, 'titel' => 'Herzbogen', 'symbol' => 'dokument', 'ab' => 0], ['id' => 7, 'titel' => 'Bogen der Art', 'symbol' => 'dokument', 'ab' => 0],
        ...array_map(static fn(int $i, string $t): array => ['id' => $i, 'titel' => $t, 'symbol' => 'dokument', 'ab' => 0], [11, 12, 13, 14], ['DMP KHK', 'DMP Diabetes mellitus Typ 2', 'DMP Asthma', 'DMP Osteoporose'])]]));
Aktionen::tun($k, ['aktion' => 'art-bogen', 'art' => $kon, 'bogen' => '7'], 'x', 'x'); Aktionen::tun($k, ['aktion' => 'art-bogen', 'art' => $kon, 'auto' => '1'], 'x', 'x');

$schritt = static function (int $s = 0) use (&$k): void { Zeit::$jetzt += $s; Online::schritt($k); bote(); Online::schritt($k); };
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$oeffnen = static fn(string $f): array => (array)json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)json_decode((string)file_get_contents($f), true)['box']), $GLOBALS['paar']), true);
$holt = static function (string $o = 'auftraege') use ($dir, $oeffnen): array { $a = []; foreach (glob("$dir/bogen/$o/*.json") ?: [] as $f) { $a[] = $oeffnen($f); unlink($f); } return $a; };
$antwort = static function (array $auftrag, array $d) use ($dir, $k): void {
    $pub = (string)base64_decode((string)file_get_contents("$dir/bogen/antwort-schluessel"));
    file_put_contents("$dir/bogen/antworten/{$auftrag['auftrag']}-" . bin2hex(random_bytes(3)) . '.json.enc', base64_encode(sodium_crypto_box_seal((string)json_encode($d + ['format' => 1, 'auftrag' => $auftrag['auftrag'], 'anliegen' => $auftrag['anliegen'], 'titel' => 'Fragebogen zu Ihrem Kontrolltermin', 'zeit' => time()]), $pub)));
    Terminbogen::einsammeln($k);
};
const BOGEN = 'https://fragen.example.org/f/abcdefghijklmnopqrstuv#ABCDEFGHIJKLMNOPQRSTUV';
/** Wie das Modul Auswertung */
$laedt = static function (string $nummer, array $mehr = [], ?string $schluessel = null) use ($dir, $kon, $blut): string {
    $pub = $schluessel ?? (string)base64_decode((string)json_decode((string)file_get_contents("$dir/auswertung/schluessel.json"), true)['schluessel']);
    $box = $mehr + ['nummer' => $nummer, 'geburt' => PERSONEN[$nummer][2], 'art' => $kon, 'boegen' => [8, 9], 'vor' => ['art' => $blut, 'von' => 5, 'bis' => 9], 'von' => '2027-01-14', 'bis' => '2027-02-04', 'zeit' => Zeit::jetzt()];
    file_put_contents($f = "$dir/auswertung/einladung-" . bin2hex(random_bytes(16)) . '.json', json_encode(['format' => 1, 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($box), $pub))]));
    return $f;
};
$bitte = static function (string $nummer) use ($dir): string { $n = bin2hex(random_bytes(16)); file_put_contents("$dir/arbeitsplatz/recall-link-$n.json", json_encode(['format' => 1, 'kennung' => $n, 'art' => '', 'nummer' => $nummer, 'geburt' => PERSONEN[$nummer][2], 'zeit' => Zeit::jetzt()])); return $n; };
$meldet = static function () use ($dir): array { $o = []; foreach (glob("$dir/arbeitsplatz/recall-*.json") ?: [] as $f) if (!str_contains($f, 'recall-link-') && !str_contains($f, 'recall-bogen-')) { $o[] = (array)json_decode((string)file_get_contents($f), true); unlink($f); } return $o; };
$drin = static function (string $kennung, bool $mit = true) use ($dir): void { file_put_contents("$dir/arbeitsplatz/recall-bogen-$kennung.json", json_encode(['format' => 1, 'kennung' => $kennung, 'mit' => $mit, 'zeit' => time()])); };
$stand = static function (string $nummer) use ($dir, $k): ?array { Einladung::melden($k); return json_decode((string)file_get_contents("$dir/auswertung/einladungen.json"), true)['einladungen'][$nummer] ?? null; };
$e = static fn(string $n): ?array => Einladung::fuer($k, $n, PERSONEN[$n][2]);
$patient = static fn(string $n): array => ['nummer' => $n, 'vorname' => PERSONEN[$n][0], 'nachname' => PERSONEN[$n][1], 'geburtsdatum' => PERSONEN[$n][2]];
$vergibt = static function (string $nummer, string $art, string $tag, string $uhr, array $mehr = []) use ($tun, $patient): array { $m = $tun($mehr + ['aktion' => 'vergeben', 'einschieben' => '1', 'terminart' => $art, 'beginn' => (string)uhr($tag, $uhr), 'patient' => $patient($nummer), 'handy' => '0151 23456' . substr($nummer, -3), 'kennung' => bin2hex(random_bytes(16))]); return [Speicher::zahl('SELECT MAX(id) FROM termine'), $m[0]]; };
$seite = static fn(string $tag): string => TagAnsicht::seite($k, $tag);
$dateien = static fn(): array => glob("$dir/auswertung/einladung-*") ?: [];
$schritt(); $schritt(); $schritt();

// ---- Übergabe: Schlüssel liegt bereit, Datei wird gelesen und gelöscht, Unbrauchbares auch ----
check(is_file("$dir/auswertung/schluessel.json"), 'öffentlicher Schlüssel für das Modul Auswertung');
$laedt('4711'); check(Einladung::einsammeln($k) === 1 && $dateien() === [], 'übernommen und gelöscht');
$z = (array)$e('4711'); check($z['art'] === $kon && $z['boegen'] === '[8,9]' && $z['vor_art'] === $blut && [$z['vor_von'], $z['vor_bis'], $z['von'], $z['bis']] === [5, 9, '2027-01-14', '2027-02-04'], 'Inhalt: ' . json_encode($z));
check(!str_contains((string)json_encode(Speicher::zeilen('SELECT * FROM einladungen')), '4711'), 'Nummer nur verschlüsselt');
$falsch = [fn() => $laedt('4712', [], sodium_crypto_box_publickey(sodium_crypto_box_keypair())), fn() => $laedt('4712', ['zeit' => Zeit::jetzt() - 8 * 86400]), fn() => $laedt('4712', ['zeit' => Zeit::jetzt() + 7200]), fn() => $laedt('4712', ['bis' => '2027-01-11', 'von' => '2027-01-01']), fn() => $laedt('4712', ['von' => '2027-03-01']),
    fn() => $laedt('4712', ['geburt' => '1980-02-30']), fn() => $laedt('4712', ['nummer' => '12x']), fn() => file_put_contents("$dir/auswertung/einladung-" . str_repeat('a', 32) . '.json', 'x'), fn() => file_put_contents("$dir/auswertung/einladung-" . str_repeat('b', 32) . '.json', str_repeat('x', 9000))];
foreach ($falsch as $i => $f) { $f(); check(Einladung::einsammeln($k) === 0 && $dateien() === [] && !$e('4712'), "unbrauchbar $i"); }
$laedt('4712', ['art' => 'gibtesnicht', 'boegen' => ['x', -1, 8, 8], 'vor' => ['art' => $blut, 'von' => 0, 'bis' => 3]]); Einladung::einsammeln($k); $z = (array)$e('4712');
check($z['art'] === '' && $z['boegen'] === '[8]' && $z['vor_art'] === '', 'unbekannte Terminart, Bogen und Abstand 0 fallen weg: ' . json_encode($z));
$laedt('4712', ['weg' => true]); Einladung::einsammeln($k); check(!$e('4712'), 'zurückgenommen, solange nichts hinausging');

// ---- Terminarten zur Auswahl in der Auswertung: genau die Kennungen, die pruefen() annimmt ----
$arten = static fn(): array => json_decode((string)file_get_contents("$dir/auswertung/arten.json"), true); $datei = "$dir/auswertung/arten.json";
check($arten() === ['format' => 1, 'arten' => [['kennung' => $kon, 'name' => 'Kontrolle', 'dauer' => 10], ['kennung' => $blut, 'name' => 'Blutabnahme', 'dauer' => 10]]] && (fileperms($datei) & 0777) === 0660, 'ohne den dringenden Akuttermin: ' . json_encode($arten()));
foreach (array_column($arten()['arten'], 'kennung') as $i => $a) { $o = [$blut, $kon][$i]; $laedt('4712', ['art' => $a, 'vor' => ['art' => $o, 'von' => 5, 'bis' => 9]]); Einladung::einsammeln($k); check([$e('4712')['art'], $e('4712')['vor_art']] === [$a, $o], "angenommen als art und vor.art: $a"); }
$laedt('4712', ['weg' => true]); Einladung::einsammeln($k); touch($datei, 1000); clearstatcache(); Einladung::schluessel($k); Einladung::melden($k); clearstatcache(); check(filemtime($datei) === 1000, 'unverändert: nicht neu geschrieben');
Speicher::tun('UPDATE terminarten SET neu = 1 WHERE kennung = ?', [$kon]); Einladung::melden($k); check(array_column($arten()['arten'], 'name') === ['Blutabnahme'], 'Termine für neue Patienten passen nicht'); Speicher::tun('UPDATE terminarten SET neu = 0 WHERE kennung = ?', [$kon]);
Terminarten::speichern($k, $blut, ['aktiv' => 0]); Terminarten::speichern($k, $kon, ['name' => 'DMP-Kontrolle']); Einladung::melden($k); check(array_column($arten()['arten'], 'name', 'kennung') === [$kon => 'DMP-Kontrolle'], 'umbenannt und ausgeschaltet');
Terminarten::speichern($k, $blut, ['aktiv' => 1]); Terminarten::speichern($k, $kon, ['name' => 'Kontrolle']); unlink($datei); Einladung::schluessel($k); check(count($arten()['arten']) === 2 && glob("$dir/auswertung/.*.neu") === [], 'fehlt sie, schreibt sie auch die Pflege');

// ---- Reihenfolge: Es zählt die Zeit im Inhalt, bei gleicher kommt „weg“ zuletzt; Name und Dateizeit zählen nicht ----
$name = static function (string $f, string $z) use ($dir): void { rename($f, $n = "$dir/auswertung/einladung-" . str_repeat($z, 32) . '.json'); touch($n, 1800000000 - ord($z)); };
$t = Zeit::jetzt(); $name($laedt('4712', ['zeit' => $t]), 'f'); $name($laedt('4712', ['weg' => true, 'zeit' => $t]), '0'); Einladung::einsammeln($k); check(!$e('4712') && $dateien() === [], 'in derselben Sekunde eingeladen und zurückgenommen');
$name($laedt('4712', ['zeit' => $t - 5]), 'f'); $name($laedt('4712', ['weg' => true, 'zeit' => $t - 3]), '0'); $name($laedt('4712', ['zeit' => $t - 1, 'boegen' => [9]]), '1'); Einladung::einsammeln($k); check($e('4712')['boegen'] === '[9]', 'danach wieder eingeladen: Das gilt');
$laedt('4712', ['weg' => true]); Einladung::einsammeln($k); check(!$e('4712'), 'aufgeräumt');

// ---- Terminlink und Bogen in einer Nachricht: neutral, gemeinsam gemeldet, nur bis zum letzten Tag ----
$r = $bitte('4711'); $schritt(); $a = $holt();
check(count($a) === 1 && $a[0]['nur_link'] === true && $a[0]['boegen'] === [8, 9] && $a[0]['titel'] === 'neutral' && $a[0]['gilt_bis'] === '2027-03-31' && $a[0]['telefon'] === '' && $a[0]['name'] === 'Max Mustermann', 'ein Auftrag mit beiden Bögen, ohne SMS: ' . json_encode($a));
check($meldet() === [], 'wartet auf den Bogen');
$antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400, 'einladung' => 'e1']); $schritt(); $m = $meldet();
check(count($m) === 1 && $m[0]['link'] === $r && $m[0]['bogen'] === BOGEN && str_starts_with($m[0]['adresse'], 'https://'), 'beide Links zusammen: ' . json_encode($m));
$l = soll()['links'][0]; check($l['ende'] === uhr('2027-02-05', '00:00') && $l['ab'] === uhr('2027-01-14', '00:00'), 'der Link kennt den ersten und den letzten Tag: ' . json_encode($l));
check($holt() === [] && glob("$dir/ausgang/*.json") === [], 'keine SMS von hier, kein zweiter Bogen');
check($stand('4711') === ['bogen' => '', 'termin' => '', 'vor' => ''], 'noch nicht verschickt: ' . json_encode($stand('4711')));
$drin($r); $schritt(); check($stand('4711') === ['bogen' => 'offen', 'termin' => '', 'vor' => ''], 'verschickt');
$laedt('4711', ['weg' => true]); Einladung::einsammeln($k); check((bool)$e('4711'), 'Verschicktes bleibt');

// ---- Der Patient bucht selbst: Der Bogen zieht um, der Bogen der Terminart geht nicht zusätzlich ----
$code = substr($m[0]['adresse'], strrpos($m[0]['adresse'], '#') + 1);
$plaetze = array_values(array_filter(array_column(soll()['arten'], 'angebot')[0] ?? [])); $n = bin2hex(random_bytes(16));
check($plaetze !== [] && max(array_column($plaetze, 'beginn')) < uhr('2027-02-05', '00:00'), 'nichts nach dem letzten Tag im Angebot');
$wp['buchungen'][$n] = $plaetze[0]['platz']; eingang($n, $plaetze[0]['platz'], ['art' => 'buchung', 'buchung' => $n, 'platz' => $plaetze[0]['platz'], 'link' => $code, 'einwilligung' => true]); melden(); $schritt(); $schritt(600);
$id = (int)Speicher::zeile("SELECT id FROM termine WHERE terminart = ? AND stand = 'gebucht'", [$kon])['id']; $am = Zeit::tagVon($plaetze[0]['beginn']);
check((int)$e('4711')['termin'] === $id && (int)$e('4711')['am'] === 1 && $holt() === [], 'umgezogen, kein zweiter Bogen');
check(array_column(Terminbogen::am($k, $id), 'stand') === ['unterwegs'] && $stand('4711') === ['bogen' => 'offen', 'termin' => $am, 'vor' => 'fehlt'], 'am Termin: ' . json_encode($stand('4711')));
$h = $seite($am); check(str_contains($h, 'Blutabnahme fehlt') && str_contains($h, 'Termin davor vergeben') && str_contains($h, 'Nicht nötig'), 'Zeile am Termin');
$antwort($a[0], ['stand' => 'da', 'zeilen' => [['frage' => 'Neues Medikament?', 'text' => 'nein']]]); check($stand('4711')['bogen'] === 'da' && str_contains($seite($am), 'Neues Medikament?'), 'ausgefüllt: steht am Termin');

// ---- Blutabnahme davor vergeben, in diesem kurzen Abstand mit einer früheren Zeit; beide gehören zusammen ----
[$text, $ziel] = $tun(['aktion' => 'davor-vergeben', 'id' => (string)$id]); check(str_starts_with($ziel, "/vergeben?art=$blut&") && str_contains($ziel, '&vorgang=') && !str_contains($ziel, '4711'), "Ziel ohne Patient: $ziel");
$tun(['aktion' => 'davor-ohne', 'id' => (string)$id]); check($stand('4711')['vor'] === 'ohne' && !str_contains($seite($am), 'Blutabnahme fehlt'), 'nicht nötig');

// ---- Bogen stand nicht in der Nachricht: Er geht nach der Buchung hinaus, und nur er ----
$laedt('4712'); $r = $bitte('4712'); $schritt(); $a = $holt(); $antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400, 'einladung' => 'e2']); $schritt(); $meldet(); $drin($r, false); $schritt();
[$id, $text] = $vergibt('4712', $kon, '2027-01-25', '08:00', ['bogen_frage' => '1', 'bogen' => '1', 'bogen_vor' => '1']);
check(str_contains($text, 'Es fehlt noch: Blutabnahme.'), "Meldung: $text");
$w = $holt('aenderungen'); $b = $holt(); check(count($w) === 1 && $w[0]['art'] === 'zurueck' && $w[0]['auftrag'] === $a[0]['auftrag'], 'der alte Link gilt nicht mehr: ' . json_encode($w));
check(count($b) === 1 && $b[0]['boegen'] === [8, 9] && $b[0]['titel'] === 'neutral' && $b[0]['bogen'] !== 7, 'genau ein Bogen, der der Einladung: ' . json_encode($b));
[$text, $ziel] = $tun(['aktion' => 'davor-vergeben', 'id' => (string)$id]); parse_str((string)parse_url($ziel, PHP_URL_QUERY), $q); $tag = Zeit::tagVon((int)$q['beginn']);
check(in_array($tag, ['2027-01-18', '2027-01-19', '2027-01-20'], true), "5 bis 9 Tage vorher: $tag");
[$vor] = $vergibt('4712', $blut, $tag, Zeit::uhrVon((int)$q['beginn'])); $d = Mehrere::davor($id);
check($d && $d['id'] === $vor && [$d['von'], $d['bis']] === [5, 9] && $stand('4712')['vor'] === $tag && Mehrere::mitDavor($id) === [$vor] && $holt() === [], 'gehören zusammen, kein Bogen zur Blutabnahme');
$h = $seite('2027-01-25'); check(str_contains($h, 'Damit entfällt auch: Blutabnahme am ' . Zeit::kurz($tag)) && str_contains($h, 'Beide absagen?'), 'Rückfrage nennt die Blutabnahme');
// Arzttermin verlegt: nie still
$t = Termine::eins($k, $id); [$text] = $tun(['aktion' => 'verlegen', 'einschieben' => '1', 'id' => (string)$id, 'beginn' => (string)uhr('2027-02-04', '08:00'), 'fassung' => (string)$t['fassung'], 'kennung' => bin2hex(random_bytes(16))]); $id = Speicher::zahl('SELECT MAX(id) FROM termine');
check(str_contains($text, 'gewünscht 5 bis 9') && (int)$e('4712')['termin'] === $id && str_contains($seite('2027-02-04'), 'Blutabnahme verlegen'), "verlegt: $text");
[, $ziel] = $tun(['aktion' => 'davor-verlegen', 'id' => (string)$id]); parse_str((string)parse_url($ziel, PHP_URL_QUERY), $q); $n = Zeit::abstand(Zeit::tagVon((int)$q['beginn']), '2027-02-04'); check((int)$q['id'] === $vor && $n >= 5 && $n <= 9, "Vorschlag zum Verlegen: $ziel");
// Beide absagen
[$text] = $tun(['aktion' => 'absagen', 'id' => (string)$id, 'ab_hier' => '1', 'fassung' => (string)Termine::eins($k, $id)['fassung']]); check(Termine::eins($k, $id)['stand'] === 'abgesagt' && Termine::eins($k, $vor)['stand'] === 'abgesagt', "beide abgesagt: $text");
check($stand('4712')['termin'] === '', 'die Auswertung sieht: kein Termin');

// ---- Blutabnahme abgesagt: Der Arzttermin bleibt ----
$laedt('4713', ['boegen' => []]); Einladung::einsammeln($k); [$id] = $vergibt('4713', $kon, '2027-01-28', '08:00'); [$vor] = $vergibt('4713', $blut, '2027-01-21', '09:00'); check(Mehrere::mitDavor($id) === [$vor], 'verbunden');
$tun(['aktion' => 'absagen', 'id' => (string)$vor, 'ab_hier' => '0']); check(Termine::eins($k, $id)['stand'] === 'gebucht' && str_contains($seite('2027-01-28'), 'Blutabnahme fehlt') && $stand('4713')['vor'] === 'fehlt', 'Blutabnahme fehlt wieder');
[$vor] = $vergibt('4713', $blut, '2027-01-20', '09:00'); check(Mehrere::mitDavor($id) === [$vor], 'die neue tritt an ihre Stelle');
Termine::linkGeben($k, $id); Speicher::schreiben(static fn() => Termine::absagenPerLink($k, Termine::absageCode($k, (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung']))); check(Termine::eins($k, $vor)['stand'] === 'abgesagt', 'sagt der Patient selbst ab, entfällt auch die Blutabnahme');
check(str_contains($x = Nachricht::abgesagt($k, (array)Termine::eins($k, $id), false), 'Auch der Termin am 20. Januar entfällt.') && !str_contains($x, 'Blut'), "die Bestätigung nennt beide Tage, nicht wofür: $x");

// ---- Ausgefüllt, aber kein Termin; dann doch ----
$laedt('4714', ['vor' => null]); $r = $bitte('4714'); $schritt(); $a = $holt(); $antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400]); $schritt(); $meldet(); $drin($r); $schritt();
check(Einladung::ohneTermin($k) === [], 'noch nichts'); $antwort($a[0], ['stand' => 'da', 'zeilen' => [['frage' => 'Beschwerden?', 'text' => 'keine']]]);
$h = $seite('2027-01-12'); check(count(Einladung::ohneTermin($k)) === 1 && str_contains($h, 'Fragebogen da, Termin fehlt') && str_contains($h, 'Probe, Otto') && $stand('4714')['bogen'] === 'da', 'unter „Bitte klären“');
$r = $bitte('4714'); $schritt(); $m = $meldet(); check($holt() === [] && !isset($m[0]['bogen']), 'ein ausgefüllter Bogen geht nicht noch einmal hinaus');
[, $ziel] = $tun(['aktion' => 'einladung-termin', 'kennung' => $e('4714')['kennung']]); check(str_starts_with($ziel, "/vergeben?art=$kon&wunsch=2027-01-14&vorgang="), "Termin vergeben: $ziel");
[$id] = $vergibt('4714', $kon, '2027-01-21', '08:00'); check(Einladung::ohneTermin($k) === [] && array_column(Terminbogen::am($k, $id), 'stand') === ['da'] && $holt() === [], 'der ausgefüllte Bogen hängt am Termin');
$tun(['aktion' => 'absagen', 'id' => (string)$id]); [$neu] = $vergibt('4714', $kon, '2027-01-28', '08:10'); check(array_column(Terminbogen::am($k, $neu), 'stand') === ['da'] && $holt() === [], 'nach Absage und neuem Termin gilt er weiter');

// ---- Rückgängig: Der Bogen hängt wieder am Link ----
$laedt('4715', ['vor' => null]); $r = $bitte('4715'); $schritt(); $a = $holt(); $antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400]); $schritt(); $meldet(); $drin($r); $schritt();
[$id] = $vergibt('4715', $kon, '2027-01-21', '08:10'); check((int)$e('4715')['am'] === 1, 'umgezogen');
Termine::absagen($k, $id, 'x', null, 'zurückgenommen'); $z = $e('4715'); check($z['termin'] === null && (int)$z['am'] === 0 && $z['stand'] === 'bereit' && Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE auftrag = ?', [$a[0]['auftrag']]) === 0 && $holt('aenderungen') === [], 'zurück am Link: ' . json_encode($z));

// ---- Kein Bogen in 8 Minuten: Der Terminlink geht allein hinaus ----
$laedt('4716', ['vor' => null]); $r = $bitte('4716'); $schritt(); $holt(); check($meldet() === [], 'wartet'); $schritt(500); $m = $meldet(); check(count($m) === 1 && $m[0]['adresse'] !== '' && !isset($m[0]['bogen']), 'allein: ' . json_encode($m));

// ---- „Termin vergeben“: Auskunft zum Patienten, ----
$x = VergebenAnsicht::auskunft($k, $patient('4716'), '', $kon)['einladung']; check($x['art'] === $kon && !isset($x['davor']) && str_contains($x['satz'], 'Eingeladen zu: Kontrolle'), 'Auskunft: ' . json_encode($x));
$laedt('4716'); $x = VergebenAnsicht::auskunft($k, $patient('4716'), '', $kon)['einladung']; check([$x['davor'], $x['name'], $x['spanne']] === [$blut, 'Blutabnahme', '5 bis 9 Tage vorher'], 'mit Blutabnahme');
check(!isset($stand('4716')['art']) && !str_contains((string)file_get_contents("$dir/auswertung/einladungen.json"), 'Kontrolle'), 'die Rückmeldung nennt keine Terminart');

// ---- Neuere Einladung ersetzt, Löschen ----
$laedt('4715', ['vor' => null, 'boegen' => [9]]); Einladung::einsammeln($k); check($holt('aenderungen') === [] && $e('4715')['stand'] === 'bereit' && $e('4715')['boegen'] === '[8,9]', 'andere Bögen: Den verschickten Link kann er weiter benutzen');
$laedt('4715', ['zeit' => Zeit::jetzt() - 1000, 'boegen' => [8], 'bis' => '2027-02-01']); Einladung::einsammeln($k); check($e('4715')['bis'] === '2027-02-04', 'eine ältere überholt nicht');

// ---- Von der Einladung bis zum verschickten Link in einem Zug ----
$hole = static function (string $n, bool $mit = true, array $mehr = []) use ($laedt, $bitte, $schritt, $holt, $antwort, $meldet, $drin): array {
    $laedt($n, $mehr); $r = $bitte($n); $schritt(); $a = $holt(); $antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400, 'einladung' => 'einladung' . $n]); $schritt(); $m = $meldet(); $drin($r, $mit); $schritt(); return [$a[0], $r, $m];
};
$mitbogen = ['bogen_frage' => '1', 'bogen' => '1', 'bogen_vor' => '1'];

// ---- Das Team vergibt nach dem gewünschten Zeitraum, im selben Quartal: gehört dazu, kein zweiter Bogen, kein „Termin fehlt“ ----
[$a] = $hole('4721'); [$id, $text] = $vergibt('4721', $kon, '2027-02-11', '08:10', $mitbogen);
check(str_contains($text, 'Der Termin liegt nach dem gewünschten Zeitraum (bis Do 04.02.). Es fehlt noch: Blutabnahme.') && $holt() === [] && $holt('aenderungen') === [], "Meldung: $text");
$antwort($a, ['stand' => 'da', 'zeilen' => [['frage' => 'Beschwerden?', 'text' => 'keine']]]);
check(array_column(Terminbogen::am($k, $id), 'stand') === ['da'] && $stand('4721') === ['bogen' => 'da', 'termin' => '2027-02-11', 'vor' => 'fehlt'] && Einladung::ohneTermin($k) === [], 'am Termin: ' . json_encode($stand('4721')));
// Im nächsten Quartal gehört er nicht dazu; trotzdem heißt es dann nicht „Termin fehlt“
[$a] = $hole('4722'); [$id, $text] = $vergibt('4722', $kon, '2027-04-01', '08:00'); check($e('4722')['termin'] === null && !str_contains($text, 'Zeitraum'), 'nächstes Quartal'); $holt();
$antwort($a, ['stand' => 'da', 'zeilen' => [['frage' => 'Beschwerden?', 'text' => 'keine']]]); check(Einladung::ohneTermin($k) === [] && !str_contains($seite('2027-01-12'), 'Termin fehlt'), 'es gibt einen');
$tun(['aktion' => 'absagen', 'id' => (string)$id]); check(count(Einladung::ohneTermin($k)) === 1, 'abgesagt: jetzt fehlt er');
// Der Termin stand schon, bevor die Einladung kam: Die Antworten gehören dorthin
[$id] = $vergibt('4723', $kon, '2027-01-25', '08:20'); $holt(); [$a] = $hole('4723'); $antwort($a, ['stand' => 'pruefen', 'zeilen' => []]);
check((int)$e('4723')['termin'] === $id && in_array('pruefen', array_column(Terminbogen::am($k, $id), 'stand'), true), 'Antworten am Termin, der schon stand');

// ---- Die Nachricht kam nicht an, die Praxis ruft an: Der Fragebogen geht nach der Buchung hinaus ----
[$a, $r] = $hole('4724'); $drin($r, false); $schritt(); check((int)$e('4724')['mit'] === 0 && $stand('4724')['bogen'] === '', 'nicht angekommen');
[$id] = $vergibt('4724', $kon, '2027-01-25', '08:30', $mitbogen); $b = $holt(); check(count($b) === 1 && $b[0]['boegen'] === [8, 9] && $b[0]['telefon'] !== '' && count($holt('aenderungen')) === 1, 'geht jetzt per SMS: ' . json_encode($b));
// Erst nach der Buchung zurückgekommen: ebenso; ausgefüllt bleibt ausgefüllt
[$a, $r] = $hole('4725'); [$id] = $vergibt('4725', $kon, '2027-01-25', '08:40', $mitbogen); check($holt() === [], 'er hat ihn ja'); $drin($r, false); $schritt(); $b = $holt();
check(count($b) === 1 && $b[0]['boegen'] === [8, 9] && array_column(Terminbogen::am($k, $id), 'stand') === ['unterwegs'] && $holt('aenderungen')[0]['auftrag'] === $a['auftrag'], 'nachträglich: ' . json_encode($b));
[$a, $r] = $hole('4726'); $antwort($a, ['stand' => 'da', 'zeilen' => []]); $drin($r, false); $schritt(); check($e('4726')['stand'] === 'da' && (int)$e('4726')['mit'] === 1, 'ausgefüllt bleibt');
$drin(str_repeat('f', 32), false); $schritt(); check((int)$e('4726')['mit'] === 1, 'fremde Kennung ändert nichts');

// ---- Neue Einladung im selben Quartal mit anderem letztem Tag: nichts geht verloren ----
$laedt('4726', ['bis' => '2027-02-08']); Einladung::einsammeln($k); check($e('4726')['bis'] === '2027-02-08' && $stand('4726')['bogen'] === 'da' && in_array($e('4726')['kennung'], array_column(Einladung::ohneTermin($k), 'kennung'), true), 'Ausgefülltes bleibt unter „Bitte klären“');
$vorher = $stand('4721'); $laedt('4721', ['bis' => '2027-02-08']); Einladung::einsammeln($k); check($stand('4721') === $vorher && str_contains($seite('2027-02-11'), 'Blutabnahme fehlt'), 'Termin und Blutabnahme bleiben');
[$a] = $hole('4727'); $laedt('4727', ['bis' => '2027-02-08']); Einladung::einsammeln($k); check($holt('aenderungen') === [] && $stand('4727')['bogen'] === 'offen', 'der verschickte Link gilt weiter');
// Für das nächste Quartal: Die alte bleibt daneben, ihr Termin auch; Ausgefülltes ohne Termin geht mit
$nq = ['von' => '2027-04-01', 'bis' => '2027-05-12'];
$laedt('4721', $nq); Einladung::einsammeln($k); $id = (int)Speicher::zeile("SELECT id FROM termine WHERE tag = '2027-02-11' AND stand = 'gebucht'")['id'];
check($e('4721')['quartal'] === '2027-04-01' && Einladung::boegen($id) === [8, 9] && str_contains($seite('2027-02-11'), 'Blutabnahme fehlt') && $stand('4721') === ['bogen' => '', 'termin' => '', 'vor' => ''], 'beide nebeneinander, gemeldet wird die neue: ' . json_encode($stand('4721')));
$laedt('4726', $nq); Einladung::einsammeln($k); check($stand('4726')['bogen'] === 'da' && count(array_filter(Einladung::ohneTermin($k), static fn(array $x): bool => $x['person'] === $e('4726')['person'])) === 1, 'Antworten gelten für die neue');
$r = $bitte('4726'); $schritt(); $meldet(); check($holt() === [], 'er muss nicht noch einmal ausfüllen');
[$id] = $vergibt('4726', $kon, '2027-04-05', '08:00'); check(array_column(Terminbogen::am($k, $id), 'stand') === ['da'] && $holt() === [], 'und hängen am Termin im neuen Quartal');
$laedt('4727', ['weg' => true]); Einladung::einsammeln($k); check((bool)$e('4727'), 'Verschicktes lässt sich nicht zurücknehmen'); $laedt('4727', $nq); Einladung::einsammeln($k); $laedt('4727', ['weg' => true]); Einladung::einsammeln($k); check($e('4727')['quartal'] === '2027-01-01', 'nur die noch nicht verschickte');

// ---- Blutabnahme vom Team, den Arzttermin bucht der Patient selbst: gehören zusammen ----
[, , $m] = $hole('4728'); [$vor] = $vergibt('4728', $blut, '2027-01-18', '09:10'); $code = substr($x = array_values(array_filter(array_column($m, 'adresse')))[0], strrpos($x, '#') + 1);
$p = array_values(array_filter(array_column(soll()['arten'], 'angebot')[0], static fn(array $x): bool => $x['beginn'] > uhr('2027-01-19', '00:00')))[0]; $n = bin2hex(random_bytes(16));
$wp['buchungen'][$n] = $p['platz']; eingang($n, $p['platz'], ['art' => 'buchung', 'buchung' => $n, 'platz' => $p['platz'], 'link' => $code, 'einwilligung' => true]); melden(); $schritt(); $id = (int)$e('4728')['termin'];
check($id && Mehrere::mitDavor($id) === [$vor] && str_contains($seite(Zeit::tagVon($p['beginn'])), 'Damit entfällt auch: Blutabnahme am Mo 18.01.'), 'verbunden nach der Online-Buchung');
Termine::linkGeben($k, $id); Speicher::schreiben(static fn() => Termine::absagenPerLink($k, Termine::absageCode($k, (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung']))); check(Termine::eins($k, $vor)['stand'] === 'abgesagt', 'sagt er ab, entfallen beide');

// ---- Ohne Terminart gehört nie von selbst ein Termin dazu ----
$laedt('4729', ['art' => 'gibtesnicht']); Einladung::einsammeln($k); $holt(); [$id] = $vergibt('4729', 'akut', '2027-01-18', '10:00'); check($e('4729')['termin'] === null && $holt() === [] && $stand('4729')['termin'] === '' && !str_contains($seite('2027-01-18'), 'Blutabnahme fehlt'), 'ein Akuttermin ist kein Kontrolltermin');

// ---- Am Termin steht ein anderer Patient: Die Einladung bleibt bei dem, der eingeladen war ----
[$a] = $hole('4730'); [$id] = $vergibt('4730', $kon, '2027-01-28', '08:20', ['handy' => '0151 23456731']); [$vor] = $vergibt('4730', $blut, '2027-01-20', '09:20'); check((int)$e('4730')['am'] === 1 && Mehrere::mitDavor($id) === [$vor], 'verbunden');
Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, $patient('4731'), 'x')); Terminbogen::nachholen($k); $b = $holt();
check($stand('4730') === ['bogen' => 'offen', 'termin' => '', 'vor' => ''] && $holt('aenderungen') === [] && Einladung::boegen($id) === [], 'der Link des Eingeladenen gilt weiter: ' . json_encode($stand('4730')));
check(count($b) === 1 && $b[0]['nummer'] === '4731' && $b[0]['bogen'] === 7 && !isset($b[0]['boegen']) && Mehrere::mitDavor($id) === [] && !str_contains($seite('2027-01-28'), 'Blutabnahme fehlt'), 'für den anderen der Bogen der Terminart, ohne fremde Blutabnahme: ' . json_encode($b));
$antwort($a, ['stand' => 'da', 'zeilen' => [['frage' => 'Beschwerden?', 'text' => 'Beispielantwort']]]); check($stand('4730')['bogen'] === 'da' && !str_contains($seite('2027-01-28'), 'Beispielantwort'), 'seine Antworten stehen nicht beim anderen');

// ---- Vier Programme, ein Termin: KHK, Diabetes, Asthma und Osteoporose mit einer Terminart samt Lungenfunktion und einer Blutabnahme ----
$lunge = Terminarten::speichern($k, '', ['name' => 'DMP-Kontrolle mit Lungenfunktion', 'dauer' => '20']); Terminarten::zeitenSpeichern($k, $lunge, ['mo' => '10-12', 'do' => '10-12']);
OnlineArten::speichern($k, $lunge, ['online' => 'link', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
Aktionen::tun($k, ['aktion' => 'art-bogen', 'art' => $lunge, 'bogen' => '7'], 'x', 'x'); Aktionen::tun($k, ['aktion' => 'art-bogen', 'art' => $lunge, 'auto' => '1'], 'x', 'x');      // der Bogen der Terminart darf nicht dazukommen
$schritt(); $schritt(); $meldet(); $holt(); $holt('aenderungen');
$sms = static fn(): int => count(array_filter(glob("$dir/ausgang/*.json") ?: [], static fn(string $f): bool => str_contains((string)file_get_contents($f), '456732'))); $links = Speicher::zahl('SELECT COUNT(*) FROM terminlinks');
$vier = ['art' => $lunge, 'boegen' => [11, 12, 13, 14], 'vor' => ['art' => $blut, 'von' => 5, 'bis' => 9]];
$laedt('4732', $vier); $laedt('4732', $vier); $r = $bitte('4732'); $schritt(); $a = $holt();      // zweimal geschickt: ein Doppelklick ändert nichts
check(Speicher::zahl('SELECT COUNT(*) FROM einladungen WHERE person = ?', [$e('4732')['person']]) === 1 && count($a) === 1 && $a[0]['boegen'] === [11, 12, 13, 14] && $a[0]['nur_link'] === true && $a[0]['titel'] === 'neutral', 'ein Auftrag für alle vier: ' . json_encode($a));
$antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400, 'einladung' => 'vier']); $schritt(); $m = $meldet(); $drin($r); $schritt();
check(count($m) === 1 && $m[0]['bogen'] === BOGEN && $m[0]['adresse'] !== '' && Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === $links + 1 && $sms() === 0 && $meldet() === [], 'ein Terminlink und ein Link zu den Fragen, zusammen gemeldet, keine SMS von hier: ' . json_encode($m));
// Er bucht selbst: ein Termin der einen Terminart, danach fehlt genau eine Blutabnahme
$code = substr($m[0]['adresse'], strrpos($m[0]['adresse'], '#') + 1); $nr = Speicher::zeile('SELECT nr FROM terminarten WHERE kennung = ?', [$lunge])['nr'];
$p = array_values(array_filter(array_merge(...array_column(soll()['arten'], 'angebot')), static fn(array $x): bool => $x['beginn'] > uhr('2027-01-21', '00:00') && (int)Speicher::zeile('SELECT COUNT(*) AS n FROM online WHERE beginn = CAST(? AS INTEGER) AND terminart = ?', [$x['beginn'], $lunge])['n'] > 0))[0]; $n = bin2hex(random_bytes(16));
$wp['buchungen'][$n] = $p['platz']; eingang($n, $p['platz'], ['art' => 'buchung', 'buchung' => $n, 'platz' => $p['platz'], 'link' => $code, 'einwilligung' => true]); melden(); $schritt(); $schritt(600);
$id = (int)$e('4732')['termin']; $am = Zeit::tagVon($p['beginn']); $person = (int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$id])['person'];
$termine = static fn(): array => array_column(Speicher::zeilen("SELECT terminart FROM termine WHERE person = CAST(? AS INTEGER) AND stand IN ('vorgemerkt', 'gebucht') ORDER BY tag", [$person]), 'terminart');
check($termine() === [$lunge] && $holt() === [] && $holt('aenderungen') === [] && Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ?', [$id]) === 1, 'ein Termin, die vier Bögen ziehen gemeinsam um, der Bogen der Terminart geht nicht zusätzlich');
check(substr_count($seite($am), 'Termin davor vergeben') === 1 && $stand('4732') === ['bogen' => 'offen', 'termin' => $am, 'vor' => 'fehlt'], 'einmal „Blutabnahme fehlt“: ' . json_encode($stand('4732')));
check($sms() === 1, 'eine SMS: die Bestätigung seiner Buchung');
$vor = Zeit::plus($am, -7); while (in_array((int)date('N', (int)strtotime($vor)), [6, 7], true)) $vor = Zeit::plus($vor, 1);
[$b, $text] = $vergibt('4732', $blut, $vor, '09:40', $mitbogen);
check($termine() === [$blut, $lunge] && Mehrere::mitDavor($id) === [$b] && $stand('4732')['vor'] === $vor && !str_contains($seite($am), 'Blutabnahme fehlt') && $holt() === [], "eine Blutabnahme, verbunden, ohne weiteren Bogen: $text");
check(VergebenAnsicht::auskunft($k, $patient('4732'), '', $lunge)['einladung'] === null || !isset(VergebenAnsicht::auskunft($k, $patient('4732'), '', $lunge)['einladung']['davor']), 'keine zweite Blutabnahme vorgeschlagen');
$antwort($a[0], ['stand' => 'da', 'zeilen' => [['frage' => 'Beschwerden?', 'text' => 'keine']]]); $schritt(); check($stand('4732')['bogen'] === 'da' && $holt() === [], 'ausgefüllt: einmal für alle'); check($sms() === 1, 'auch danach keine weitere von selbst');
// Vergibt das Team: ebenso ein Termin, eine Blutabnahme, kein weiterer Bogen
$laedt('4733', $vier); $r = $bitte('4733'); $schritt(); $a = $holt(); $antwort($a[0], ['stand' => 'bereit', 'link' => BOGEN, 'gilt' => time() + 20 * 86400, 'einladung' => 'vier2']); $schritt(); $meldet(); $drin($r); $schritt();
[$id] = $vergibt('4733', $lunge, '2027-01-28', '11:00', $mitbogen); [$b] = $vergibt('4733', $blut, '2027-01-21', '09:50', $mitbogen); $schritt();
check(Einladung::boegen($id) === [11, 12, 13, 14] && Mehrere::mitDavor($id) === [$b] && $holt() === [] && $holt('aenderungen') === [] && $stand('4733') === ['bogen' => 'offen', 'termin' => '2027-01-28', 'vor' => '2027-01-21'], 'vom Team vergeben: ' . json_encode($stand('4733')));

// ---- Scheitert das Übernehmen, bleibt die Datei liegen ----
$laedt('4731'); Speicher::pdo()->exec("CREATE TRIGGER stoer BEFORE INSERT ON einladungen BEGIN SELECT RAISE(ABORT, 'x'); END"); ini_set('error_log', '/dev/null'); check(Einladung::einsammeln($k) === 0 && count($dateien()) === 1, 'liegt noch da');
Speicher::pdo()->exec('DROP TRIGGER stoer'); check(Einladung::einsammeln($k) === 1 && $dateien() === [], 'beim nächsten Mal');

// ---- Löschen ----
Speicher::tun("UPDATE einladungen SET stand = '', am = 0 WHERE stand IN ('da', 'pruefen')");
Zeit::$jetzt = uhr('2027-02-09', '09:00'); $n = Speicher::zahl('SELECT COUNT(*) FROM einladungen'); Speicher::schreiben(static fn() => Einladung::loeschen()); check(Speicher::zahl('SELECT COUNT(*) FROM einladungen') === $n && $e('4727')['bis'] < Zeit::heute() && VergebenAnsicht::auskunft($k, $patient('4727'), '', $kon)['einladung']['art'] === $kon, 'nach dem gewünschten Zeitraum: noch da');
Zeit::$jetzt = uhr('2027-04-01', '09:00'); Speicher::schreiben(static fn() => Einladung::loeschen()); check(Speicher::zahl("SELECT COUNT(*) FROM einladungen WHERE quartal < '2027-04-01'") === 0 && (bool)$e('4726'), 'Quartal vorbei: gelöscht, die neue bleibt');
NaechsteTermine::$austausch = "$dir/gibtesnicht"; check(Einladung::einsammeln($k) === 0, 'ohne das Modul Auswertung geschieht nichts'); Einladung::melden($k);
echo "Kalender: Einladung zum Kontrolltermin mit Fragebogen und Blutabnahme in Ordnung.\n";
