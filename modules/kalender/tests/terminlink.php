<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Terminlink „Patient wählt selbst“: vom Klick bis zur Buchung, SMS genau einmal, Störungen und Abbrüche an jeder Stelle, zurückziehen, ablaufen, Grenzen, Anliegen im Telefon (kalenderlink-beispiel.json).
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Anliegen, Belegt, Klaeren, Nachricht, Oeffnung, Online, OnlineArten, OnlineEingang, Pflege, Rueckgaengig, Schon, Speicher, Terminarten, Terminlink, Termine, Zeit};

const EVA = ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-02'];
const NORA = ['nummer' => '4713', 'vorname' => 'Nora', 'nachname' => 'Nein', 'geburtsdatum' => '1970-06-05'];
const HANDY = '+4915123456789';
$jetzt = Zeit::$jetzt;
// Das Verzeichnis steht fest: Sobald das Modul es liest, ist es in diesem Prozess nur noch lesbar
$pat = einrichten(); mkdir("$pat/patienten", 0770); Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$pat/patienten";
Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1970', 'handy' => '0151 23456789', 'nummer' => '4711'], 'patient', 'x');
Verzeichnis::speichern(0, ['nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburt' => '02.05.1980', 'handy' => '0152 1112223', 'nummer' => '4712'], 'patient', 'x');
Verzeichnis::einwilligungSetzen(Verzeichnis::speichern(0, ['nachname' => 'Nein', 'vorname' => 'Nora', 'geburt' => '05.06.1970', 'handy' => '0152 1112224', 'nummer' => '4713'], 'patient', 'x'), 'nein', 'hand', 'x', null, 'sms');
Verzeichnis::speichern(0, ['nachname' => 'Neu', 'vorname' => 'Nils', 'geburt' => '05.06.1990', 'nummer' => '4720'], 'patient', 'x');
Verzeichnis::speichern(0, ['name' => 'Haus Beispiel', 'telefon' => '0171 5556667'], 'fest');
/** Frische Praxis: Blutabnahme nur mit Terminlink, Donnerstag und Montag 8–9 */
$praxis = static function (string $weg = 'link', bool $akut = true) use ($jetzt): PraxisherzModul {
    global $wp, $dir, $blut;
    $dir = einrichten();
    foreach (['homepage', 'meldungen', 'austausch', 'austausch/uebergabe'] as $o) mkdir("$dir/$o", 0770);
    PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch";
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
    Zeit::$jetzt = $jetzt; Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.19.0'];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    Online::speichern($k, 'akut', ['online' => $akut ? '1' : '', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
    $blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $blut, ['do' => '8-9', 'mo' => '8-9']);
    OnlineArten::speichern($k, $blut, ['online' => $weg, 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
    Online::schritt($k); bote(); Online::schritt($k); bote(); Online::schritt($k);
    return $k;
};
$formular = static fn(array $mehr = []): array => $mehr + ['terminart' => $GLOBALS['blut'], 'patient' => MAX, 'handy' => '0151 23456789', 'kennung' => bin2hex(random_bytes(16)), 'anlass' => 'Geheimes', 'ab_tage' => '0'];
$schicke = static fn(array $mehr = [], ?PraxisherzModul $wer = null): int => Terminlink::ausFormular($wer ?? $GLOBALS['k'], $formular($mehr), 'carla', 'Carla Muster');
$zeile = static fn(int $id): array => Terminlink::eins($id);
$sms = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
/** So und so viele Sekunden vergehen, die Homepage überträgt, der Kalender arbeitet */
$weiter = static function (int $s = 20, bool $homepage = true) use (&$k): void { Zeit::$jetzt += $s; if ($homepage) bote(); Online::schritt($k); };
/** Die Basis hat die SMS verschickt */
$raus = static function (string $stand = 'gesendet', string $meldung = '') use (&$k): void { foreach (glob($GLOBALS['dir'] . '/ausgang/*.json') ?: [] as $f) { unlink($f); file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => $meldung])); } Online::schritt($k); };
$code = static fn(int $id): string => Terminlink::code($GLOBALS['k'], (string)$zeile($id)['kennung']);
/** Der Patient tippt hinter dem Link eine Zeit an. */
$waehlt = static function (string $code, int $n = 0) use (&$k): string {
    global $wp;
    $s = soll(); $w = array_values(array_filter($s['links'], static fn(array $l): bool => $l['h'] === hash('sha256', hash('sha256', 'praxisherz-terminlink-v1|' . $code))))[0] ?? null;
    check($w !== null, 'der Link gilt auf der Homepage');
    $z = array_values(array_filter(array_column($s['arten'], 'angebot', 'nr')[$w['nr']], static fn(array $x): bool => $x['beginn'] >= $w['ab'] && isset($wp['angebot'][$x['platz']])))[$n];
    unset($wp['angebot'][$z['platz']]); $b = bin2hex(random_bytes(16)); $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'buchung', 'buchung' => $b, 'platz' => $z['platz'], 'link' => $code]); melden();
    return $b;
};
$reserviert = static fn(): int => Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'angeboten'", [$GLOBALS['blut']]);

// ---- Der gewöhnliche Weg ----
$k = $praxis();
check($reserviert() === 0 && !isset(soll()['arten']), 'ohne Link ist nichts reserviert');
$oeffentlich = json_encode(soll()['angebot']);
$id = $schicke();
$l = $zeile($id);
check($l['stand'] === 'wartet' && $l['quelle'] === 'team' && $l['bis'] === '2027-01-26' && $l['wer'] === 'Carla Muster' && $l['ab'] === '' && $sms() === [], 'angelegt, noch keine SMS: ' . json_encode(array_diff_key($l, ['daten' => 1])));
$c = $code($id);
check(preg_match('/^[A-Za-z0-9_-]{22}$/D', $c) === 1 && $l['code_hash'] === Terminlink::hash($c), 'Code aus der Kennung');
Speicher::pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
$alles = ''; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) $alles .= (string)file_get_contents((string)$f);
check(!str_contains($alles, $c) && !str_contains($alles, 'Geheimes'), 'der Code steht nirgends, der Anlass nur verschlüsselt');
Online::schritt($k);                                                                                    // sofort, nicht erst zur vollen zehnten Minute
check($reserviert() > 0, 'Zeiten sind reserviert');
$s = soll(); $nr = (int)Terminarten::eine($blut)['nr'];
// Dasselbe Format wie im Plugin (gemeinsame Datei)
$form = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/homepage/tests/terminart-beispiel.json'), true); $felder = static function (array $x): array { $f = array_keys($x); sort($f); return $f; };
check(Terminlink::hash($form['link']['code']) === $form['links'][0]['h'], 'Prüfwert des Links');
check($felder($s['links'][0]) === $felder($form['links'][0]) && $felder($s['arten'][0]) === $felder($form['arten'][1]) && $felder($s['arten'][0]['angebot'][0]) === $felder($form['arten'][1]['angebot'][0]), 'Felder: ' . json_encode([$s['links'][0], array_diff_key($s['arten'][0], ['angebot' => 1]), $s['arten'][0]['angebot'][0]]));
check(array_diff_key($s['arten'][0], ['nr' => 1, 'angebot' => 1]) === ['alle' => false, 'name' => '', 'anruf' => false, 'hinweis' => '', 'frage' => null], 'nur mit Terminlink: ohne Name, Hinweis und Frage');
check($s['links'] === [['h' => Terminlink::hash($c), 'nr' => $nr, 'ab' => uhr('2027-01-12', '00:00'), 'bis' => uhr('2027-01-27', '00:00')]], json_encode($s['links']));
check($s['arten'][0]['alle'] === false && $s['arten'][0]['name'] === '' && $s['arten'][0]['hinweis'] === '' && $s['arten'][0]['frage'] === null, 'öffentlich steht nichts davon');
check(json_encode($s['angebot']) === $oeffentlich, 'der Terminlink ändert das öffentliche Angebot nicht');
$jeHalbtag = array_count_values(array_map(static fn(string $z): string => substr($z, 0, 10), zeitenVon($nr)));
check(max($jeHalbtag) <= 2 && count($jeHalbtag) >= 6, 'höchstens zwei je halbem Tag: ' . json_encode($jeHalbtag));
Zeit::$jetzt += 30; Online::schritt($k);
check($zeile($id)['stand'] === 'wartet' && $sms() === [], 'die Homepage hat noch nichts bestätigt: keine SMS');
$weiter();
check($zeile($id)['stand'] === 'offen' && count($sms()) === 1, 'bestätigt: jetzt die SMS');
$text = $sms()[0]['text'];
check($sms()[0]['an'] === HANDY && $text === "Guten Tag, bitte wählen Sie bis zum 26. Januar Ihren Termin: https://www.example.org/?pb#$c Ihre Praxis Dr. Beispiel" && mb_strlen($text) <= 160, $text);
foreach (['Blut', 'Geheim', 'Mustermann', 'Max', '.,'] as $x) check(!str_contains($text, $x), "„{$x}“ steht nicht in der SMS");
$weiter(); $weiter(700); check(count($sms()) === 1, 'keine zweite SMS');
$raus(); check($zeile($id)['sms'] === 'gesendet', 'Stand der SMS');
$zeiten = zeitenVon($nr);
$b = $waehlt($c); Online::schritt($k);
$t = Termine::fuerPatient($k, MAX, true)[0];
check($t['terminart'] === $blut && Zeit::tagVon($t['beginn']) . ' ' . $t['uhr'] === $zeiten[0] && $t['quelle'] === 'homepage' && $t['patient']['nummer'] === '4711' && $t['anlass'] === 'Geheimes' && $t['handy'] === HANDY && !$t['beratung'] && $t['au'] === null, 'gebucht: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
check($zeile($id)['stand'] === 'gebucht' && (int)$zeile($id)['termin'] === $t['id'], 'Link verbraucht');
check(Klaeren::offen() === [] || !in_array($t['id'], array_column(Klaeren::offen(), 'termin'), true), 'nichts zu klären');
check(!isset(soll()['links']) || soll()['links'] === [], 'der Link fehlt auf der Homepage, sobald gebucht ist');
check(in_array($b, soll()['quittung'], true) && !in_array($b, soll()['frei'], true), 'quittiert'); $weiter();
check($reserviert() === 0 && !isset(soll()['arten']), 'die übrigen Zeiten gehören wieder dem Team');
Termine::absagen($k, $t['id'], 'x'); Online::schritt($k);
check($zeile($id)['stand'] === 'gebucht' && Terminlink::zahlUnterwegs() === 0, 'nach einer Absage lebt der Link nicht wieder auf');

// ---- Vom Link gebucht wird nie abgewiesen, auch wenn er inzwischen zurückgezogen ist; ein Code, den es nie gab, ist unlesbar ----
$k = $praxis(); $id = $schicke(); $weiter(); $weiter(); $raus();
$b = $waehlt($code($id)); Terminlink::zurueckziehen($k, $id, 'x'); Online::schritt($k);
check(count(Termine::fuerPatient($k, MAX, true)) === 1 && $zeile($id)['stand'] === 'gebucht', 'zurückgezogen, während er buchte: Es gilt die Buchung');
$k = $praxis(); $id = $schicke(); $weiter(); $weiter();
$platz = soll()['arten'][0]['angebot'][0]['platz']; $b = bin2hex(random_bytes(16)); $wp['buchungen'][$b] = $platz;
eingang($b, $platz, ['art' => 'buchung', 'buchung' => $b, 'platz' => $platz, 'link' => str_repeat('A', 22)] + PATIENT); melden(); Online::schritt($k);
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && array_column(Klaeren::offen(), 'grund') === ['unlesbar'] && $zeile($id)['stand'] === 'offen', 'unbekannter Code: „Bitte klären“, kein Termin');

// ---- Ein Code im Paket, der für diese Zeit nicht galt: Das Plugin sieht ihn nicht. Der Termin steht trotzdem da, das Team schaut nach, und am Link ändert sich nichts ----
$paket = static function (string $code, string $platz) use (&$k): int {
    global $wp;
    $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$platz]); $wp['buchungen'][$b] = $platz;
    eingang($b, $platz, ['art' => 'buchung', 'buchung' => $b, 'platz' => $platz, 'link' => $code]); melden(); Online::schritt($k);
    return Speicher::zahl('SELECT MAX(id) FROM termine');
};
$gruende = static fn(int $t): array => array_column(Speicher::zeilen('SELECT grund FROM klaeren WHERE termin = ? AND erledigt = 0 ORDER BY id', [$t]), 'grund');
$k = $praxis(); $id = $schicke(); $weiter(0); $weiter(); $raus();
$t = $paket($code($id), soll()['angebot'][0]['platz']);
check($gruende($t) === ['link'] && Termine::eins($k, $t)['terminart'] === 'akut' && $zeile($id)['stand'] === 'offen' && (int)$zeile($id)['termin'] === 0, 'Akutzeit mit einem Terminlink: ' . json_encode([$gruende($t), $zeile($id)['stand']]));
check(str_contains(Klaeren::GRUENDE['link'], 'Terminlink'), 'mit eigenem Satz');
$waehlt($code($id)); Online::schritt($k); $erster = (int)$zeile($id)['termin'];
check($zeile($id)['stand'] === 'gebucht' && $erster > 0 && $gruende($erster) === [], 'danach bucht der Link ganz gewöhnlich');
$zwei = $paket($code($id), soll()['angebot'][0]['platz']);
check($zwei !== $erster && (int)$zeile($id)['termin'] === $erster && in_array($gruende($zwei), [['doppelt'], ['link']], true), 'schon benutzt: Der Link bleibt beim ersten Termin');
$k = $praxis(); $id = $schicke(['ab_tage' => '14']); $schicke(['patient' => EVA, 'handy' => '0152 1112223']); $weiter(0); $weiter(); $raus();
$t = $paket($code($id), soll()['arten'][0]['angebot'][0]['platz']);
check($gruende($t) === ['link'] && Termine::eins($k, $t)['tag'] === '2027-01-14', 'vor „Frühestens“ gewählt: bitte nachfragen');
$k = $praxis('alle'); $id = $schicke(); $weiter(0); $weiter(); $raus(); Terminlink::zurueckziehen($k, $id, 'x'); $weiter(1700);
$z = Speicher::zeile("SELECT platz FROM online WHERE terminart = ? AND stand = 'angeboten' ORDER BY nr", [$blut])['platz']; $weiter(200);
$t = $paket($code($id), $z); check($gruende($t) === ['link'] && $zeile($id)['stand'] === 'zurueck', 'längst zurückgezogen: ' . json_encode($gruende($t)));

// ---- „Frühestens“ ----
$k = $praxis(); $id = $schicke(['ab_tage' => '14']); $weiter(0); $weiter();
check($zeile($id)['ab'] === '2027-01-26' && soll()['links'][0]['ab'] === uhr('2027-01-26', '00:00') && min(zeitenVon((int)Terminarten::eine($blut)['nr'])) >= '2027-01-26' && $zeile($id)['stand'] === 'offen', 'erst in zwei Wochen');
$zwei = $schicke(['patient' => EVA, 'handy' => '0152 1112223']); $weiter(0); $weiter();
$neu = Terminlink::nochmal($k, $id, 'carla', 'x'); check($zeile($neu)['ab'] === '2027-01-26' && $zeile($id)['stand'] === 'ersetzt', '„Noch einmal schicken“ behält „Frühestens“'); $weiter(0); $weiter();
check(min(zeitenVon((int)Terminarten::eine($blut)['nr'])) === '2027-01-14 08:00' && $zeile($zwei)['stand'] === 'offen' && count(array_filter(zeitenVon((int)Terminarten::eine($blut)['nr']), static fn(string $z): bool => $z >= '2027-01-26')) >= 3, 'jeder findet Zeiten ab seinem Tag');

// ---- Rückgängig: vor und nach dem Ablegen, und wenn die SMS hinaus ist ----
$k = $praxis(); $id = $schicke();
$r = Rueckgaengig::offen($k, 'carla');
check($r !== null && $r['rest'] === 10 && str_starts_with($r['text'], 'Terminlink wird gleich verschickt'), json_encode($r, JSON_UNESCAPED_UNICODE));
check(Rueckgaengig::ausfuehren($k, $r['id'], 'carla', 'Carla Muster') === 'Zurückgenommen. Es ging keine SMS hinaus.' && $zeile($id)['stand'] === 'zurueck', 'vor dem Ablegen');
for ($i = 0; $i < 4; $i++) $weiter();
check($sms() === [] && $reserviert() === 0, 'und es bleibt dabei');
$id = $schicke(); $weiter(0); $weiter(); check(count($sms()) === 1, 'abgelegt');
$d = glob("$dir/ausgang/*.json")[0]; unlink($d); file_put_contents(substr($d, 0, -5) . '.ergebnis', json_encode(['stand' => 'gesendet', 'meldung' => '']));
check(scheitert(static fn() => Terminlink::rueckgaengig($k, $id, 'x'), InvalidArgumentException::class, 'SMS ist hinaus') === 'Die SMS ist schon verschickt. Sie können den Link zurückziehen.' && $zeile($id)['stand'] === 'offen', 'nach dem Verschicken nicht mehr');
check(Terminlink::zurueckziehen($k, $id, 'Ben') === 'Terminlink zurückgezogen. Der Patient hat die SMS schon. Der Link darin gilt nicht mehr.' && Terminlink::zurueckziehen($k, $id, 'Ben') === 'Der Terminlink gilt nicht mehr.' && $zeile($id)['wer'] === 'Ben', 'zurückziehen geht immer');

// ---- Störungen: keine SMS auf eine leere Seite ----
$k = $praxis(); $id = $schicke(); Online::schritt($k);
for ($i = 0; $i < 11; $i++) $weiter(60, false);
check($zeile($id)['stand'] === 'fehler' && $zeile($id)['meldung'] === 'Die Homepage antwortet nicht. Es ging keine SMS hinaus.' && $sms() === [], 'zehn Minuten ohne Homepage: ' . json_encode($zeile($id)['meldung'], JSON_UNESCAPED_UNICODE));
$weiter(); $weiter(); check($sms() === [] && count(Terminlink::vergeblich()) === 1, 'auch danach nicht; das Team sieht es');
$k = $praxis(); Zeit::$jetzt += 700;
check(str_contains(scheitert(static fn() => $schicke(), InvalidArgumentException::class, 'keine Homepage'), 'Die Homepage antwortet gerade nicht. Es wurde nichts verschickt.') && Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 0, 'ohne Kontakt gar nicht erst');
$k = $praxis(); $id = $schicke(); Online::anhalten($k, 'x'); for ($i = 0; $i < 30; $i++) $weiter(60);
check($sms() === [] && $zeile($id)['stand'] === 'fehler', 'angehalten: keine SMS');
check(str_contains(scheitert(static fn() => $schicke(), InvalidArgumentException::class, 'angehalten'), 'angehalten'), 'und kein neuer Link');
$k = $praxis(); $id = $schicke(); $weiter(0); $weiter(); $raus('fehler', 'Nicht zustellbar');
check($zeile($id)['stand'] === 'fehler' && $zeile($id)['sms'] === 'fehler' && $zeile($id)['meldung'] === 'Nicht zustellbar', 'SMS gescheitert');
// Stromausfall zwischen Beanspruchen und Ablegen: Lieber keine SMS als zwei
$k = $praxis(); $id = $schicke(); $weiter(0); Speicher::tun("UPDATE terminlinks SET stand = 'offen', job = 'abgelegt', geaendert = ? WHERE id = ?", [Zeit::jetzt(), $id]);
for ($i = 0; $i < 12; $i++) $weiter(60);
check($sms() === [] && $zeile($id)['stand'] === 'fehler' && $zeile($id)['meldung'] === 'Nicht bekannt, ob die SMS verschickt wurde.', json_encode($zeile($id)['meldung'], JSON_UNESCAPED_UNICODE));

// ---- Abbruch an jeder Schreibstelle: höchstens eine SMS, am Ende genau ein Stand ----
ini_set('error_log', '/dev/null');                                                                       // die Meldungen gehören hier dazu
foreach (['UPDATE OF stand ON terminlinks', 'UPDATE OF job ON terminlinks', "UPDATE OF job ON terminlinks WHEN new.job <> 'abgelegt'", 'UPDATE OF folge ON terminlinks', 'UPDATE OF sms ON terminlinks', 'UPDATE OF gemeldet ON terminlinks', 'INSERT ON online', 'INSERT ON termine', 'UPDATE OF termin ON terminlinks', 'INSERT ON vorgaenge'] as $wo) {
    $k = $praxis(); $id = $schicke(); Speicher::tun("UPDATE terminlinks SET vorgang = 'v1', fuer = 'x' WHERE id = ?", [$id]);
    Speicher::pdo()->exec("CREATE TEMP TRIGGER ende AFTER $wo BEGIN SELECT RAISE(ABORT, 'Ende'); END");
    foreach ([0, 20, 20] as $s) try { $weiter($s); } catch (PDOException) { }
    Speicher::pdo()->exec('DROP TRIGGER ende');
    for ($i = 0; $i < 3; $i++) $weiter();
    $mal = count($sms()); $raus();
    if ($wo === "UPDATE OF job ON terminlinks WHEN new.job <> 'abgelegt'") { check($mal === 1, 'verschickt, aber nicht vermerkt'); for ($i = 0; $i < 12; $i++) $weiter(60); check($sms() === [] && $zeile($id)['stand'] === 'fehler' && $zeile($id)['meldung'] !== '', "$wo: keine zweite"); continue; }
    check($mal === 1 && $zeile($id)['stand'] === 'offen', "Abbruch $wo: $mal SMS, " . $zeile($id)['stand']);
    $b = $waehlt($code($id));
    Speicher::pdo()->exec("CREATE TEMP TRIGGER ende AFTER $wo BEGIN SELECT RAISE(ABORT, 'Ende'); END");
    for ($i = 0; $i < 2; $i++) try { $weiter(); } catch (PDOException) { }
    Speicher::pdo()->exec('DROP TRIGGER ende');
    for ($i = 0; $i < 3; $i++) $weiter();
    check(count(Termine::fuerPatient($k, MAX, true)) === 1 && $zeile($id)['stand'] === 'gebucht' && (int)$zeile($id)['termin'] > 0 && Anliegen::zumTermin((int)$zeile($id)['termin']) === 'v1' && is_file("$dir/austausch/links/v1.json") && str_contains((string)file_get_contents("$dir/austausch/links/v1.json"), 'gebucht'), "Buchung, Abbruch $wo");
}

// ---- Wer keinen Link bekommt ----
$k = $praxis();
$nein = static fn(array $mehr, string $wort): bool => str_contains($m = scheitert(static fn() => $schicke($mehr), InvalidArgumentException::class, $wort), $wort) || check(false, "$wort: $m");
$nein(['patient' => NORA, 'handy' => '0152 1112224'], 'möchte keine SMS');
$nein(['handy' => ''], 'Keine Handynummer');
$nein(['handy' => '030 1234567'], 'keine gültige Handynummer');
$nein(['handy' => '0171 5556667'], 'gehört jemand anderem');
$nein(['handy' => '0170 9998887'], 'steht eine andere Handynummer');
$nein(['terminart' => 'akut'], 'ausgeschaltet');
$nein(['terminart' => Terminarten::speichern($k, '', ['name' => 'Impfung', 'dauer' => 5])], 'ausgeschaltet');
check(Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 0 && Rueckgaengig::offen($k, 'carla') === null, 'nichts davon ist angelegt');
$id = $schicke(['patient' => ['nummer' => '4720', 'vorname' => 'Nils', 'nachname' => 'Neu', 'geburtsdatum' => '1990-06-05'], 'handy' => '0170 1231231', 'stimmt' => '+491701231231']);
check($zeile($id)['stand'] === 'wartet' && str_contains(implode('', array_map('file_get_contents', glob("$dir/meldungen/*.json") ?: [])), '+491701231231'), '„Nummer stimmt“ trägt sie beim Patienten ein');
// Zu wenige Zeiten: zwei sind keine Wahl
Terminarten::zeitenSpeichern($k, $blut, ['do' => '8-8:20']); OnlineArten::speichern($k, $blut, ['online' => 'link', 'vorlauf_tage' => '14', 'gesperrt' => '1'], 'x');
check(Terminlink::zuWenig(2) === 'In diesem Zeitraum sind nur 2 Zeiten frei. Bitte vergeben Sie den Termin selbst.' && Terminlink::zuWenig(1) === 'In diesem Zeitraum ist nur 1 Zeit frei. Bitte vergeben Sie den Termin selbst.' && Terminlink::zuWenig(0) === 'In diesem Zeitraum ist keine Zeit frei. Bitte vergeben Sie den Termin selbst.' && Terminlink::zuWenig(3) === '', 'Wortlaut');
$nein(['patient' => EVA, 'handy' => '0152 1112223', 'ab_tage' => '7'], 'In diesem Zeitraum sind nur 2 Zeiten frei.');

// ---- Zweimal derselbe Klick, ein zweiter Link, „Neuen Link schicken“ ----
$k = $praxis(); $f = $formular();
$id = Terminlink::ausFormular($k, $f, 'carla', 'x'); check(Terminlink::ausFormular($k, $f, 'carla', 'x') === $id && Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 1, 'doppelter Klick: ein Link');
check(scheitert(static fn() => $schicke(), Schon::class, 'schon unterwegs') === 'Ein Link ist schon unterwegs, gültig bis Di 26.01. Es wurde nichts verschickt.', 'höchstens einer je Patient und Terminart');
$neu = $schicke(['neu' => '1']);
check($zeile($id)['stand'] === 'ersetzt' && $zeile($neu)['stand'] === 'wartet', 'ersetzt'); $weiter(0); $weiter(); $weiter();
check(count($sms()) === 1 && array_column(soll()['links'], 'h') === [Terminlink::hash($code($neu))], 'nur der neue gilt und wird verschickt');

// ---- Das Team vergibt den Termin selbst: Der Link gilt nicht mehr ----
$t = Termine::vergeben($k, ['terminart' => $blut, 'beginn' => uhr('2027-01-14', '08:20'), 'patient' => MAX, 'handy' => '', 'kennung' => bin2hex(random_bytes(16))], 'Ben');
check($zeile($neu)['stand'] === 'erledigt', 'erledigt'); Online::schritt($k); check(($s = soll()) && !isset($s['links']), 'auf der Homepage ist er weg');
$k = $praxis(); $id = $schicke(); Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '10:20'), 'patient' => MAX, 'handy' => '', 'kennung' => bin2hex(random_bytes(16))], 'Ben');
check($zeile($id)['stand'] === 'wartet', 'ein Termin einer anderen Terminart ändert nichts');
$weiter(0); $weiter(); $raus(); $waehlt($code($id)); Online::schritt($k);
check($zeile($id)['stand'] === 'gebucht' && Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE grund = 'doppelt'") === 0, 'zwei Termine verschiedener Art sind nicht „doppelt“');

// ---- Abgelaufen: „Bitte klären“, „Noch einmal schicken“, „Termin vergeben“, „Erledigt“ ----
$k = $praxis(); $id = $schicke(); $weiter(0); $weiter(); $raus();
Zeit::$jetzt = uhr('2027-01-26', '23:50'); bote(); Online::schritt($k); check($zeile($id)['stand'] === 'offen' && soll()['links'] !== [], 'bis Mitternacht');
Zeit::$jetzt = uhr('2027-01-27', '00:01'); bote(); Online::schritt($k);
check($zeile($id)['stand'] === 'abgelaufen' && !isset(soll()['links']) && count(Terminlink::vergeblich()) === 1 && Terminlink::hinweise($k, '/kalender')[0]['text'] === '1 Terminlink nicht benutzt', 'abgelaufen');
check(!preg_match('/Muster|Max|Blut/', (string)json_encode(Terminlink::hinweise($k, '/kalender'))) && Terminlink::pruefwert() === '0.1', 'Hinweis ohne Patient');
Zeit::$jetzt = uhr('2027-01-27', '09:00'); bote(); Online::schritt($k);
$neu = Terminlink::nochmal($k, $id, 'carla', 'Carla Muster');
check($zeile($id)['stand'] === 'ersetzt' && $zeile($neu)['bis'] === '2027-02-10' && Terminlink::vergeblich() === [], 'noch einmal geschickt');
Terminlink::zurueckziehen($k, $neu, 'x');
Speicher::tun("UPDATE terminlinks SET stand = 'abgelaufen' WHERE id = ?", [$neu]);
$ziel = Terminlink::selbstVergeben($k, $neu, 'carla');
check(preg_match('#^/vergeben\?art=' . $blut . '&vorgang=[0-9a-f]{32}$#D', $ziel) === 1, 'in der Adresse nur Kennungen: ' . $ziel);
$v = Anliegen::gemerkt($k, substr($ziel, -32), 'carla'); check($v['patient']['nachname'] === 'Mustermann' && $v['handy'] === HANDY && Anliegen::gemerkt($k, substr($ziel, -32), 'ben') === null, 'alles ist ausgefüllt, nur für diese Person');
$e = Anliegen::ausFormular($k, ['vorgang' => substr($ziel, -32), 'terminart' => $blut, 'beginn' => uhr('2027-01-28', '08:10'), 'kennung' => bin2hex(random_bytes(16))], 'carla', 'Carla Muster');
check($e['neu'] && Speicher::zahl('SELECT COUNT(*) FROM vorgaenge') === 0 && $zeile($neu)['stand'] === 'erledigt', 'vergeben, ohne Anliegen');
Speicher::tun("UPDATE terminlinks SET stand = 'abgelaufen' WHERE id = ?", [$neu]); check(count(Terminlink::vergeblich()) === 1, 'wieder da'); Terminlink::wegraeumen($neu);
check(Terminlink::vergeblich() === [] && $zeile($neu)['stand'] === 'abgelaufen', '„Erledigt“ räumt nur die Zeile weg');

// ---- Aus einer Absage: keine eigene SMS, ein vorhandener Link gilt weiter ----
$k = $praxis();
$a = ['terminart' => $blut, 'patient' => MAX, 'handy' => HANDY, 'handy_von' => 'verzeichnis', 'quelle' => 'absage', 'ohne_sms' => true];
$id = Terminlink::anlegen($k, $a, 'x'); check(Terminlink::anlegen($k, $a, 'x') === $id, 'derselbe Link gilt weiter');
$weiter(0); for ($i = 0; $i < 4; $i++) $weiter();
check($zeile($id)['stand'] === 'offen' && $sms() === [], 'offen, aber keine eigene SMS');
check(Terminlink::anlegen($k, ['patient' => NORA, 'handy' => ''] + $a, 'x') > $id, 'auch wer keine SMS möchte, kann einen Link in seiner E-Mail bekommen');
Zeit::$jetzt = uhr('2027-01-27', '08:00'); bote(); Online::schritt($k);
check($zeile($id)['stand'] === 'abgelaufen' && Terminlink::vergeblich() === [] && Terminlink::hinweise($k, '/kalender') === [], 'nicht benutzt: Darum kümmert sich die Telefonliste');
check(Terminlink::platz($k, Terminarten::eine($blut)) === 1 && Terminlink::platz($k, Terminarten::eine($blut), '', 500) < 500, 'so viele freie Zeiten wie Links');

// ---- Grenzen: 100 vom Team, 300 zusammen ----
$k = $praxis();
$viele = static function (int $n, string $quelle) use (&$k): void {
    static $nummer = 100000;      // fortlaufend: Zufallsnummern trafen sich manchmal, je Patient und Terminart gibt es aber nur einen Link
    for ($i = 0; $i < $n; $i++) { $p = Termine::person($k, ['nummer' => (string)++$nummer, 'vorname' => 'V', 'nachname' => "N$i$quelle", 'geburtsdatum' => '1990-01-01']);
        Speicher::tun("INSERT INTO terminlinks(kennung, code_hash, terminart, person, daten, quelle, bis, stand, zeit, geaendert) VALUES(?, ?, ?, ?, '', ?, '2027-01-26', 'offen', ?, ?)", [bin2hex(random_bytes(16)), hash('sha256', random_bytes(8)), $GLOBALS['blut'], $p, $quelle, Zeit::jetzt(), Zeit::jetzt()]); }
};
Speicher::schreiben(static fn() => $viele(150, 'absage')); $id = $schicke(); Terminlink::zurueckziehen($k, $id, 'x');
Speicher::schreiben(static fn() => $viele(100, 'team'));
$nein([], 'Es sind schon 100 Terminlinks unterwegs.');
$id = Terminlink::anlegen($k, $a = ['terminart' => $blut] + $a, 'x'); Terminlink::zurueckziehen($k, $id, 'x');
Speicher::schreiben(static fn() => $viele(50, 'absage')); $weiter(0);
check(count(soll()['links']) === 300 && $reserviert() <= 60, '300 Links auf der Homepage, ' . $reserviert() . ' Zeiten');
check(str_contains(scheitert(static fn() => Terminlink::anlegen($k, $a, 'x'), InvalidArgumentException::class, '300'), '300 Terminlinks'), 'mehr nicht');

// ---- „Für alle“: Der Link wählt aus demselben Angebot, und daran ändert er nichts ----
$k = $praxis('alle'); $vorher = json_encode(soll()['arten']); $id = $schicke(); Online::schritt($k);
check(json_encode(soll()['arten']) === $vorher && count(soll()['links']) === 1, 'öffentlich ist alles gleich'); $weiter(); $weiter(); check($zeile($id)['stand'] === 'offen' && count($sms()) === 1, 'und die SMS geht hinaus');

// ---- Wortlaut: höchstens 160 Zeichen, auch bei langem Namen und langer Adresse ----
foreach (['Praxis Dr. Beispiel', 'Gemeinschaftspraxis Dr. med. Beispiel und Dr. med. Muster', 'X'] as $n) foreach (['https://www.example.org', 'https://a.example', 'https://www.gemeinschaftspraxis-beispielstadt-am-see.example.org'] as $adr) foreach (['2027-01-26', '2027-09-30'] as $bis) {
    verbinden($dir, [], [], ['texte' => ['praxis' => ['name' => $n]]]); Speicher::setzen('online_adresse', $adr); $m = modul($dir);
    $t = Terminlink::text($m, $bis, str_repeat('a', 22));
    check(mb_strlen($t) <= 160 && !str_contains($t, '.,') && preg_match('#\?pb\#a{22}($| )#', $t) === 1 && preg_match('/^(Guten Tag, bitte|Bitte) wählen Sie bis zum /', $t) === 1, mb_strlen($t) . ' ' . $t);
    check(Terminlink::zeichen($v = Terminlink::text($m, $bis)) === mb_strlen($t) && str_replace('…', str_repeat('a', 22), $v) === $t, 'Vorschau gleich lang: ' . $v);
}

// ---- Am Anliegen des Telefons ----
$muster = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/telefon/tests/kalenderlink-beispiel.json'), true);
$gleich = static function (array $soll, array $ist, string $wo) use (&$gleich): void {
    check(array_keys($soll) === array_keys($ist), "$wo: Felder " . json_encode(array_keys($ist)));
    foreach ($soll as $f => $w) if (is_array($w) && !array_is_list($w)) $gleich($w, $ist[$f], "$wo.$f"); else check(get_debug_type($w) === get_debug_type($ist[$f]), "$wo.$f: " . get_debug_type($ist[$f]));
};
$k = $praxis(); $gib = static function (array $mehr = []) use (&$dir): string {
    $code = bin2hex(random_bytes(16)); $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $d = $mehr + ['zeit' => time(), 'login' => 'carla', 'vorgang' => '20270112_085500_ab', 'kennung' => bin2hex(random_bytes(16)), 'fuer' => 'verschluesselt', 'patient' => MAX, 'handy' => HANDY, 'rueckruf' => '030 1234567', 'weg' => 'sms', 'stimmt' => false, 'anlass' => 'Geheimes', 'rezept' => false, 'au' => false];
    file_put_contents("$dir/austausch/uebergabe/" . Anliegen::name($code) . '.json', json_encode(['v' => 1, 'daten' => base64_encode($n . sodium_crypto_secretbox(json_encode($d), $n, Anliegen::schluessel($code)))]));
    return $code;
};
$datei = static fn(string $o = 'links', string $v = '20270112_085500_ab'): ?array => json_decode((string)@file_get_contents($GLOBALS['dir'] . "/austausch/$o/$v.json"), true);
$a = Anliegen::angebot($k, '/kalender', MAX)['link'];
$gleich($muster['angebot_link'], $a, 'angebot.link');
check($a['arten'] === [['art' => $nr, 'name' => 'Blutabnahme']] && $a['bis'] === '2027-01-26' && substr_count($a['sms'], '…') === 1 && $a['zeichen'] === mb_strlen($a['sms']) + 21, json_encode($a, JSON_UNESCAPED_UNICODE));
$kenn = bin2hex(random_bytes(16));
$r = Terminlink::ausAnliegen($k, ['aktion' => 'link', 'code' => $co = $gib(['kennung' => $kenn]), 'art' => $nr, 'stimmt' => false], 'carla', 'Carla Muster');
$gleich($muster['antwort_link'], $r, 'antwort_link'); check($r['stand'] === 'link' && $r['wann_bis'] === 'Di 26.01.' && $r['sms'] === 'wartet' && $r['rueck'] === 10, json_encode($r));
$gleich($muster['standdatei'], $d = $datei(), 'standdatei');
check($d['stand'] === 'wartet' && $d['wer'] === 'Carla Muster' && $d['fuer'] === 'verschluesselt' && !preg_match('/Muster[^"]|4711|Blut|Geheim/', (string)json_encode(['wer' => ''] + $d)) && (fileperms("$dir/austausch/links/20270112_085500_ab.json") & 0777) === 0660, 'Standdatei liegt vor der Antwort da, ohne Patient und Terminart');
check(Anliegen::stand($k, $kenn, 'carla', $co) === $r && Anliegen::stand($k, bin2hex(random_bytes(16)), 'carla') === ['stand' => 'unbekannt'], 'Nachfrage nach verlorener Antwort');
scheitert(static fn() => Terminlink::ausAnliegen($k, ['code' => $co, 'art' => $nr], 'carla', 'x'), InvalidArgumentException::class, 'derselbe Code zweimal');
check(str_contains(scheitert(static fn() => Terminlink::ausAnliegen($k, ['code' => $gib(['vorgang' => 'v2']), 'art' => $nr], 'carla', 'x'), Schon::class, 'schon unterwegs'), 'nichts verschickt'), 'auch von einem anderen Anliegen aus höchstens einer');
foreach ([['handy' => ''], ['handy' => '+491701112223'], ['patient' => NORA, 'handy' => '+491521112224', 'vorgang' => 'v3']] as $m) check(str_contains(scheitert(static fn() => Terminlink::ausAnliegen($k, ['code' => $gib($m), 'art' => $nr], 'carla', 'x'), InvalidArgumentException::class, json_encode($m)), 'nichts verschickt'), json_encode($m));
foreach ([99, 'x', null, 1] as $m) check(str_contains(scheitert(static fn() => Terminlink::ausAnliegen($k, ['code' => $gib(['patient' => EVA, 'handy' => '+491521112223', 'vorgang' => 'v4']), 'art' => $m], 'carla', 'x'), InvalidArgumentException::class, 'Terminart'), 'nichts verschickt'), 'Terminart ' . json_encode($m));
$f1 = $datei()['fassung']; $weiter(0); $weiter(); $raus();
check($datei()['stand'] === 'offen' && $datei()['sms'] === 'gesendet' && $datei()['fassung'] > $f1 && $datei()['wer'] === 'Carla Muster' && Anliegen::stand($k, $kenn, 'carla')['rueck'] === 0, json_encode($datei()));
unlink("$dir/austausch/links/20270112_085500_ab.json"); Anliegen::abgleichen($k); check($datei()['stand'] === 'offen', 'eine fehlende Datei kommt wieder');
$waehlt($code((int)Speicher::zahl('SELECT MAX(id) FROM terminlinks'))); Online::schritt($k);
check($datei()['stand'] === 'gebucht' && $datei('termine')['stand'] === 'gebucht' && $datei('termine')['wer'] === 'Patient' && $datei('termine')['fuer'] === 'verschluesselt', 'gebucht: ' . json_encode([$datei(), $datei('termine')]));
check(str_contains(scheitert(static fn() => Terminlink::ausAnliegen($k, ['code' => $gib(), 'art' => $nr], 'carla', 'x'), Schon::class, 'hat schon'), 'Patient hat für dieses Anliegen schon'), 'danach kein Link mehr');
scheitert(static fn() => Terminlink::anliegenZurueck($k, ['vorgang' => '20270112_085500_ab'], 'carla', 'x'), InvalidArgumentException::class, 'gebucht lässt sich nicht zurückziehen');
// Zurückziehen am Anliegen; zweimal dieselbe Antwort
$k = $praxis(); Terminlink::ausAnliegen($k, ['code' => $gib(), 'art' => $nr], 'carla', 'Carla Muster');
$r = Terminlink::anliegenZurueck($k, ['vorgang' => '20270112_085500_ab'], 'ben', 'Ben Beispiel');
$gleich($muster['antwort_zurueck'], $r, 'antwort_zurueck');
check($r === ['stand' => 'zurueck', 'sms' => 'wartet'] && Terminlink::anliegenZurueck($k, ['vorgang' => '20270112_085500_ab'], 'ben', 'x') === $r && $datei()['stand'] === 'zurueck' && $datei()['wer'] === 'Ben Beispiel', json_encode($datei()));
$f1 = $datei()['fassung']; Terminlink::ausAnliegen($k, ['code' => $gib(), 'art' => $nr], 'carla', 'Carla Muster'); check($datei()['stand'] === 'wartet' && $datei()['fassung'] > $f1, 'ein neuer Link zählt weiter');
// Das Team vergibt am Anliegen selbst, auch in einer anderen Terminart
$e = Anliegen::vergeben($k, ['code' => $gib(), 'art' => 'akut', 'beginn' => uhr('2027-01-12', '10:30')], 'carla', 'Carla Muster');
check($e['stand'] === 'gebucht' && $datei()['stand'] === 'erledigt', 'Termin vergeben: ' . json_encode($datei()));

// ---- Löschen: nach 45 Tagen, samt Standdatei; Personen bleiben solange ----
Zeit::$jetzt += 46 * 86400; Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 0 && $datei() === null, 'alte Links sind weg');
echo "Kalender: Terminlink „Patient wählt selbst“, SMS genau einmal, Störungen, Grenzen und Anliegen im Telefon in Ordnung.\n";
