<?php
declare(strict_types=1);
// Ein Zettel mit allen Terminen ab morgen und der Code zum Ändern oder Absagen: wer darauf steht, was der Link kann, Nachfrage beim zweiten Druck, Knopf in der Tagesliste, Übersicht des
// Patienten und Terminliste auf A4. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aenderlink, Aktionen, Ansicht, Bon, Druck, Karte, Online, Speicher, TagAnsicht, Terminarten, Termine, Zeit};

$dir = einrichten();
foreach (['homepage', 'patienten', 'zettel'] as $o) mkdir("$dir/$o", 0770);
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Bon::$austausch = "$dir/zettel"; Bon::$warten = 3.0;
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567'], 'patient');
Verzeichnis::speichern(0, ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '1980-05-02'], 'patient');
// zwei mit gleichem Namen und Geburtsdatum: ohne Patientennummer nicht eindeutig
foreach (['4801', '4802'] as $n) Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => 'Anna', 'nachname' => 'Beispiel', 'geburt' => '1990-06-03'], 'patient');
Verzeichnis::zuruecksetzen();
const ERIKA = ['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1980-05-02'];
const ANNA = ['nummer' => '', 'vorname' => 'Anna', 'nachname' => 'Beispiel', 'geburtsdatum' => '1990-06-03'];
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Bon']]]));
$roh = [];
$mit = static fn(string $bon): PraxisherzModul => new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_RECHTE' => 'kalender', 'PRAXISHERZ_CSRF' => str_repeat('b', 64),
    'PRAXISHERZ_DRUCKER' => rawurlencode('{"bon":"' . $bon . '","bonbreite":58}'), 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Dr. Beispiel","contact":"Tel. 030 23125100"}')], "$dir/verb", "$dir/schluessel", "$dir/drucker.json",
    static function (array $cmd, string $daten = '') use (&$roh): array { $roh[] = $daten !== '' ? $daten : (is_file((string)end($cmd)) ? (string)file_get_contents((string)end($cmd)) : ''); return ['code' => 0, 'output' => 'request id is Bon-1 (1 file(s))']; });
$k = $mit('Bon'); $ohne = $mit('');
Terminarten::zeitenSpeichern($k, 'akut', array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
$L = Terminarten::speichern($k, '', ['name' => 'Laborgespräch', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $L, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
$vergeben = static fn(array $p, string $tag, string $uhr, string $art = 'akut'): int => Termine::vergeben($k, ['terminart' => $art, 'beginn' => uhr($tag, $uhr), 'patient' => $p, 'schon' => 1, 'einschieben' => 1], 'x')['id'];
/** Nimmt einen Auftrag wie das Modul Terminzettel und liefert ihn */
$nimmt = static function (callable $tun) use ($dir): array {
    $code = 'for ($i = 0; $i < 600; $i++) { if ($f = glob($argv[1] . "/*.json")) { $id = basename($f[0], ".json"); rename($f[0], $argv[1] . "/../auftrag"); file_put_contents($argv[1] . "/$id.ergebnis", "{\"stand\":\"gedruckt\"}"); exit; } usleep(5000); }';
    @unlink("$dir/auftrag"); $p = proc_open([PHP_BINARY, '-r', $code, '--', "$dir/zettel"], [], $r); $e = $tun(); proc_terminate($p); proc_close($p);
    return [$e, (array)json_decode((string)@file_get_contents("$dir/auftrag"), true)];
};

// ---- Welche Termine: ab morgen, frühester zuerst, nur dieser Patient ----
$heute = $vergeben(MAX, '2027-01-12', '10:30');
$c = $vergeben(MAX, '2027-02-11', '09:00', $L); $a = $vergeben(MAX, '2027-01-13', '08:30'); $b = $vergeben(MAX, '2027-01-28', '08:10');
$weg = $vergeben(MAX, '2027-01-29', '08:10'); Termine::absagen($k, $weg, 'x');
$e = $vergeben(ERIKA, '2027-01-14', '09:00');
check(array_column(Bon::kommende($k, PraxisherzKarte::patient(MAX)), 'id') === [$a, $b, $c], 'ab morgen, ohne heute, Abgesagtes und andere');
[[$gut, $m], $d] = $nimmt(fn() => Bon::alle($k, MAX, 'x'));
check($gut && array_column($d['termine'], 'tag') === ['2027-01-13', '2027-01-28', '2027-02-11'], "alle auf einem Zettel: $m");
check(!isset($d['link']), 'ohne Homepage kein Code');
foreach (['Mustermann', 'Max', 'Laborgespräch', '4711'] as $w) check(!str_contains(json_encode($d, JSON_UNESCAPED_UNICODE), $w), "$w geht nicht hinaus");
check(Bon::alle($k, MAX, 'x') === [false, Bon::SCHON] && !glob("$dir/zettel/*"), 'Doppelklick: kein zweiter Zettel');
check($nimmt(fn() => Bon::alle($k, MAX, 'x', true))[0][0], 'mit Bestätigung schon');
check(Bon::alle($k, ANNA, 'x')[1] === 'Nicht gedruckt: Der Patient ist nicht eindeutig.', 'zwei mit diesen Angaben: nie raten');
check(!Bon::alle($ohne, MAX, 'x', true)[0], 'ohne Bondrucker nicht');
$neu = $vergeben(MAX, '2027-02-18', '09:00');
check(!Bon::alleGedruckt($k, [$a, $b, $c, $neu]), 'neuer Termin dazu: der nächste Zettel fragt nicht'); Termine::absagen($k, $neu, 'x');
// fällt einer weg, ist es ein neuer Zettel: ohne Nachfrage
$bald = $vergeben(MAX, '2027-02-18', '09:00'); $nimmt(fn() => Bon::alle($k, MAX, 'x')); check(Bon::alleGedruckt($k, [$a, $b, $c, $bald]), 'gemerkt'); Termine::absagen($k, $bald, 'x');
[[$gut], $d] = $nimmt(fn() => Bon::alle($k, MAX, 'x')); check($gut && count($d['termine']) === 3 && Bon::alle($k, MAX, 'x')[1] === Bon::SCHON, 'nach der Absage gleich ein neuer, dann wieder Nachfrage');
// Druck misslingt: kein Vermerk, der nächste Klick fragt nicht
$vermerke = static fn(): int => Speicher::zahl("SELECT COUNT(*) FROM verlauf WHERE was LIKE 'Zettel%'"); $vorher = $vermerke();
$kaputt = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_DRUCKER' => rawurlencode('{"bon":"Bon","bonbreite":58}')], "$dir/verb", "$dir/schluessel", "$dir/drucker.json", static fn(): array => ['code' => 1, 'output' => 'lp: Fehler']);
Bon::$warten = 0.1; check(!Bon::alle($kaputt, MAX, 'x', true)[0] && !Bon::einer($kaputt, $e, 'x', false)[0] && $vermerke() === $vorher && !Bon::gedruckt($e), 'misslungen: nichts vermerkt'); Bon::$warten = 3.0;
[, $d] = $nimmt(fn() => Bon::alle($k, ERIKA, 'x')); check(count($d['termine']) === 1, 'auch bei nur einem Termin');

// ---- Tagesliste: Knopf sichtbar in der Zeile, eine Abfrage für den Tag ----
Ansicht::$r = ['kalender' => true, 'absagen_alle' => true, 'sperren' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$GLOBALS['kal_test_modul'] = $k;
$x = $vergeben(ERIKA, '2027-01-12', '10:40'); $nur = $vergeben(['nummer' => '4713', 'vorname' => 'Otto', 'nachname' => 'Beispiel', 'geburtsdatum' => '1950-01-01'], '2027-01-12', '10:50');
$anna = $vergeben(ANNA, '2027-01-12', '11:00'); $vergeben(ANNA, '2027-01-20', '09:00');
$tag = static fn(): array => Bon::amTag($k, '2027-01-12', Termine::amTag($k, '2027-01-12'));
check($tag() === [$heute => true, $x => true], 'Max und Erika haben mehr, Otto nicht, Anna ist nicht eindeutig: ' . json_encode($tag()));
check(Bon::amTag($ohne, '2027-01-12', Termine::amTag($k, '2027-01-12')) === [], 'ohne Bondrucker kein Knopf');
// Nummer nur am heutigen Termin: Knopf und Druck entscheiden gleich, auch bei zwei Gleichnamigen und nach einem Namenswechsel
$zwei = $vergeben(['nummer' => '4801'] + ANNA, '2027-01-12', '11:10'); $alt = $vergeben(['nummer' => '', 'nachname' => 'Musterfrau'] + ERIKA, '2027-01-12', '11:20');
check(!isset($tag()[$zwei]) && !Bon::alleZu($k, $zwei, 'x')[0], 'der spätere Termin gehört vielleicht der anderen Anna: kein Knopf');
$otto = $vergeben(['nummer' => '4712', 'vorname' => 'Erika', 'nachname' => 'Altname', 'geburtsdatum' => '1980-05-02'], '2027-01-15', '09:00'); Termine::absagen($k, $e, 'x');
check(isset($tag()[$alt], $tag()[$x]), 'früherer Nachname, dieselbe Patientennummer'); Termine::absagen($k, $otto, 'x'); $e = $vergeben(ERIKA, '2027-01-14', '09:20');
// selbst gebucht und noch niemandem sicher zugeordnet
$online = $vergeben(['nummer' => ''] + MAX, '2027-01-12', '11:30'); check(isset($tag()[$online]), 'vom Team vergeben: Name und Geburtsdatum genügen');
Speicher::tun("UPDATE termine SET quelle = 'homepage', sicher = 0 WHERE id = ?", [$online]);
if (Termine::eins($k, $online)['patient']['nummer'] === '') check(!isset($tag()[$online]) && Bon::alleZu($k, $online, 'x', true) === [false, 'Nicht gedruckt: Bitte ordnen Sie zuerst den Patienten zu.'], 'ungeprüft: kein Knopf, kein Druck');
else check(false, 'Termin ohne Patientennummer erwartet');
foreach ([$zwei, $alt, $online] as $i) Termine::absagen($k, $i, 'x');
$plan = implode(' ', array_column(Speicher::zeilen('EXPLAIN QUERY PLAN SELECT t.id FROM termine t JOIN personen a ON a.id = t.person JOIN personen b ON b.nummer_hash = a.nummer_hash JOIN termine z ON z.person = b.id WHERE t.tag = ?', ['2027-01-12']), 'detail'));
check(!str_contains($plan, 'SCAN'), "über Verzeichnisse der Datenbank: $plan");

// ---- Übersicht des Patienten: Knopf je Termin, Hauptknopf für alle ----
$u = Karte::uebersicht($k, '/kalender', PraxisherzKarte::patient(MAX));
$knopf = $u['merkmale'][0]['knoepfe'][0];
check($u['offen'][0]['knopf']['text'] === 'Termin Di 12.01., 10:30 Uhr drucken' && count(array_unique(array_column(array_column($u['offen'], 'knopf'), 'text'))) === 4, 'jeder Knopf nennt seinen Termin');
check($u['merkmale'][0]['titel'] === 'Termine' && $u['merkmale'][0]['text'] === '3 ab morgen, der nächste am Mi 13.01. um 08:30 Uhr' && $knopf === ['text' => 'Alle Termine drucken', 'symbol' => 'drucken', 'haupt' => true, 'aktion' => 'zettel-alle', 'kennung' => 'nochmal', 'frage' => 'Noch einmal drucken?'], json_encode($u['merkmale'], JSON_UNESCAPED_UNICODE));
check(count($u['offen']) === 4 && $u['offen'][0]['knopf']['aktion'] === 'zettel' && $u['offen'][0]['knopf']['kennung'] === (string)$heute && $u['offen'][0]['knopf']['frage'] === '', 'je Termin, auch heute: ' . json_encode($u['offen'][0]));
check(!isset($u['verlauf'][0]['knopf']), 'nicht an Vergangenem');
$tun = Karte::aktionen($k, 'Carla'); $p = PraxisherzKarte::patient(MAX);
[$m, $d] = $nimmt(fn() => $tun['zettel']($p, ['kennung' => (string)$b])); check(str_starts_with($m, 'Zettel wird') || $m === Bon::SCHON, $m);
check($tun['zettel']($p, ['kennung' => (string)$b]) === Bon::SCHON, 'zweiter Druck fragt erst nach');
[$m, $d] = $nimmt(fn() => $tun['zettel']($p, ['kennung' => $b . '-nochmal'])); check(array_column($d['termine'], 'tag') === ['2027-01-28'], 'genau dieser Termin');
foreach ([(string)$e, '0', 'x', $b . '-x', '', ['x']] as $falsch) scheitert(fn() => $tun['zettel']($p, ['kennung' => $falsch]), InvalidArgumentException::class, 'fremder oder kein Termin');
$o = Karte::uebersicht($ohne, '/kalender', $p);
check($o['merkmale'][0]['knoepfe'][0]['link'] === "/kalender/terminliste?id=$a" && $o['offen'][1]['knopf']['link'] === "/kalender/terminliste?id=$a&nur=1", 'ohne Bondrucker: Terminliste auf A4');

// ---- Terminliste auf A4 ----
$h = Druck::fuerPatient($k, $a, false);
check(substr_count($h, '<tr>') === 3 && str_contains($h, 'Mittwoch, 13. Januar') && !preg_match('/Mustermann|4711|Laborgespräch/', $h), 'alle Termine, ohne Name und Terminart');
check(substr_count(Druck::fuerPatient($k, $a, true), '<tr>') === 1 && str_contains(Druck::fuerPatient($k, $weg, true), 'Der Termin gilt nicht mehr.') && str_contains(Druck::fuerPatient($k, 0, false), 'Kein Termin zum Drucken'), 'nur dieser, abgesagt, unbekannt');

// ---- Der Code: nur wenn der Link gilt; ein Code für alle erst ab Plugin 0.26.0 ----
Online::schritt($k); bote(['plugin' => '0.25.0']); Online::schritt($k);
$holen = static fn(array $ids): ?array => Aenderlink::zettel($k, array_map(static fn(int $i): array => Termine::eins($k, $i), $ids));
$l = $holen([$a, $b, $c]);
check($l && $l['termine'] === 1 && preg_match('~^https://www\.example\.org/\?pt#[A-Za-z0-9_-]{26}$~D', $l['adresse']) === 1, 'älteres Plugin: nur der nächste: ' . json_encode($l));
check(Bon::beschriftung($l, 3)[0] === ($l['art'] === 'aendern' ? 'Nächsten Termin ändern oder absagen' : 'Nächsten Termin absagen'), 'eindeutig beschriftet');
bote(['plugin' => '0.26.0']); Online::schritt($k);
$l = $holen([$a, $b, $c]); $teile = explode('.', explode('#', $l['adresse'])[1]);
check($l['termine'] === 3 && count($teile) === 3 && $l['adresse'] === $holen([$a, $b, $c])['adresse'], 'ein Code für alle, jedes Mal derselbe');
foreach ([$a, $b, $c] as $i => $id) check(Termine::absageCode($k, Termine::eins($k, $id)['link']) === substr($teile[$i], 0, 22), 'derselbe Code wie in der SMS');
check(substr($teile[0], 22) === Aenderlink::zusatz(uhr('2027-01-13', '08:30'), (int)Terminarten::eine('akut')['nr']) || $teile[0][25] === 'A', 'mit Tag und Uhrzeit');
// derselbe Link wie in der SMS, auch wenn sich die Terminart nicht verschieben lässt oder die Praxis anruft: Die Seite braucht ihre Regeln (Rückfrage, Vorbereitung, „ab … Uhr“)
foreach ([[0, 0], [0, 1], [1, 0]] as [$vs, $anruf]) {
    Speicher::tun('UPDATE terminarten SET verschieben = ?, anruf = ? WHERE kennung = ?', [$vs, $anruf, $L]);
    check($holen([$c])['adresse'] === Aenderlink::adresse($k, Termine::eins($k, $c)) && $holen([$c])['adresse'][-1] !== 'A', "wie in der SMS ($vs, $anruf)");
}
Speicher::tun('UPDATE terminarten SET anruf = 0 WHERE kennung = ?', [$L]);
check(substr($holen([$e])['adresse'], -1) === 'A' && $holen([$e])['art'] === 'absagen', 'keine Antwort möglich: nur absagen');
check($holen([$heute])['termine'] === 1 && $holen([$weg]) === null && $holen([]) === null, 'nur vergebene in der Zukunft');
Speicher::setzen('verschieben', '0'); check($holen([$a, $b])['art'] === 'absagen' && Bon::beschriftung($holen([$a, $b]), 2) === ['Absagen', 'Ein Code für alle Termine.'], 'lässt sich nichts verschieben: nur „Absagen“');
Speicher::setzen('verschieben', '1'); Speicher::tun("UPDATE terminarten SET verschieben = 1, online = 1 WHERE kennung = 'akut'");
check($holen([$a, $c])['art'] === 'aendern', 'einer lässt sich verschieben');
$viele = [$a, $b, $c]; foreach (range(1, 9) as $i) $viele[] = $vergeben(MAX, date('Y-m-d', strtotime('2027-02-15 +' . $i . ' days +' . (in_array(date('N', strtotime('2027-02-15 +' . $i . ' days')), ['6', '7'], true) ? 7 : 0) . ' days')), '11:' . (10 + $i * 5 >= 60 ? '05' : 10 + $i * 5));
usort($viele, static fn(int $x, int $y): int => Termine::eins($k, $x)['beginn'] <=> Termine::eins($k, $y)['beginn']);
$l = $holen($viele); check($l['termine'] === Aenderlink::ALLE_MAX && strlen($l['adresse']) <= 331 && Bon::beschriftung($l, 12)[1] === 'Gilt für die nächsten 8 Termine.', 'höchstens acht, der Zettel sagt es');
[, $d] = $nimmt(fn() => Bon::alle($k, MAX, 'x')); check($d['link'] === $l && count($d['termine']) === 12, 'im Auftrag steht der Link');
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM verlauf')), $teile[0]), 'Code nie im Verlauf');
// schlichter Zettel: Code als Bild, mindestens vier Druckpunkte je Kästchen
$roh = []; Bon::$warten = 0.1; Bon::alle($k, MAX, 'x', true);
foreach ([58, 80] as $papier) {
    $x = Bon::datenMehrere(array_map(static fn(int $i): array => Termine::eins($k, $i), $viele), 'Praxis Dr. Beispiel', '', $papier, [], $l);
    check(preg_match('~\x1d\x76\x30\x00(..)(..)~s', $x, $m) === 1 && ($hoch = unpack('v', $m[2])[1]) % ($n = count(PraxisherzKalender\Qr::matrix($l['adresse'])) + 8) === 0 && $hoch / $n >= 4 && $hoch <= 384, "schlichter Zettel $papier mm: $hoch Punkte");
}
check(str_contains(Druck::fuerPatient($k, $a, false), 'aria-label="QR-Code"') && !str_contains(Druck::fuerPatient($k, $a, false), $teile[0]), 'A4: Code als Bild, nicht im Text');
PraxisherzKalender\Absagelink::setzen(false); check($holen([$a]) === null, 'Schalter aus: kein Code');
// drei PCs zugleich: ein Zettel
$neu = $vergeben(ERIKA, '2027-03-04', '09:00'); Bon::$warten = 0.3; $laeuft = [];
if (function_exists('pcntl_fork')) {
    foreach (range(1, 3) as $i) { if (($pid = pcntl_fork()) === 0) { Speicher::zuruecksetzen(); file_put_contents("$dir/zugleich-$i", Bon::alle($k, ERIKA, 'x')[1]); posix_kill(getmypid(), 9); } $laeuft[] = $pid; }
    foreach ($laeuft as $pid) pcntl_waitpid($pid, $st);
    Speicher::zuruecksetzen(); $m = array_map(file_get_contents(...), glob("$dir/zugleich-*")); check(count($m) === 3 && count(array_keys($m, Bon::SCHON, true)) === 2, 'einer druckt, zwei bekommen die Nachfrage: ' . implode(' | ', $m));
}
echo "Zettel mit allen Terminen, Code zum Ändern oder Absagen, Übersicht und A4: in Ordnung.\n";
