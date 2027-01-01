<?php
declare(strict_types=1);
// Datenschutz-Unterschrift im Fragebogen (src/Datenschutz.php): welcher Baustein zählt, nur geprüfte Patienten, bleibt nach dem Löschen, Widerruf und Gültigkeit mit
// der Signatur (echte Klassen beider Module über einen Austauschordner), ohne Signatur, Sammelbogen und Entwurf. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
require_once dirname(__DIR__, 2) . '/signatur/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Datenschutz, Einladungen, Entwurf, FesteLinks, Pad, Sammelbogen, Scores, Speicher, Zentral};
use PraxisherzSignatur\{Datenschutz as SgDatenschutz, Karte as SgKarte, Seite, Speicher as SgSpeicher};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-ds-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; SgSpeicher::$data = "$dir/signatur"; Scores::$musterOrdner = '';
PraxisherzPatienten::$ordner = "$dir/keine";
Pad::$austausch = SgDatenschutz::$austausch = "$dir/austausch";          // gibt es noch nicht: Signatur nicht installiert
mkdir("$dir/schl", 0700); file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$recht = ['lesen' => true, 'einladen' => false];
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$tag = static fn(int $n): int => strtotime("-$n days 10:00");

// ---- Welcher Baustein zählt -------------------------------------------------------------------------------------------------------
$satz = 'Bitte bestätigen Sie Ihre Angaben und Ihr Einverständnis mit der Datenschutzerklärung mit Ihrer Unterschrift';
$bogen = static fn(string $frage, ?bool $ja = null): array => ['einleitung' => '', 'bausteine' => [['id' => 'grund', 'typ' => 'text', 'frage' => 'Grund'], ['id' => 'u', 'typ' => 'unterschrift', 'frage' => $frage] + ($ja === null ? [] : ['datenschutz' => $ja])]];
$zaehlt = static fn(array $b): bool => Boegen::zaehltDatenschutz(Boegen::pruefen($b)['bausteine'][1]);
check($zaehlt($bogen($satz)) && !$zaehlt($bogen('Ihre Unterschrift')) && $zaehlt($bogen('Ihre Unterschrift', true)) && !$zaehlt($bogen($satz, false)), 'Vorbelegung nach dem Wortlaut, Haken geht vor');
check(!isset(Boegen::pruefen($bogen($satz))['bausteine'][1]['datenschutz']), 'ohne Haken bleibt der Bogen unverändert');
check(!str_contains((string)json_encode(Boegen::fuerBriefkasten(Boegen::pruefen($bogen('Ihre Unterschrift', true)))), '"datenschutz"'), 'geht nicht an den Briefkasten');
check(!Boegen::zaehltDatenschutz(['typ' => 'janein', 'frage' => 'Datenschutz gelesen?', 'datenschutz' => true]), 'nur Unterschriften');
$muster = [];
foreach (Boegen::alle() as $b) foreach ($b['daten']['bausteine'] as $x) if (Boegen::zaehltDatenschutz($x)) $muster[] = $b['muster'];
sort($muster);
check($muster === ['datenschutz', 'vertretung'], 'Muster mit Datenschutz-Unterschrift: ' . implode(', ', $muster));
$id = Boegen::speichern(0, 'Probe', '', true, $bogen('Ihre Unterschrift', true), 'anna');
check($zaehlt(json_decode((string)json_encode(Boegen::eins($id)['daten']), true)), 'gespeichert und wieder gelesen (Export, Import)');

// ---- Ausgefüllte Bögen ------------------------------------------------------------------------------------------------------------
$neu = static function (string $kennung, array $f, array $antworten, ?array $b = null) use ($k, $bogen, $satz): array {
    $f += ['id' => str_pad($kennung, 22, 'x'), 'bogen_id' => 999, 'titel' => 'Aufnahmebogen', 'bogen' => json_encode(Boegen::pruefen($b ?? $bogen($satz))), 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'schluessel' => 'x', 'geheim' => '',
        'status' => 'ausgefuellt', 'ausgefuellt' => time(), 'ablauf' => time(), 'erstellt' => time(), 'geaendert' => time(), 'geb_ok' => 1, 'antworten' => $k->verschluesseln((string)json_encode(['antworten' => $antworten]), 'antworten')];
    Speicher::pdo()->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return Einladungen::eins($f['id']);
};
$karte = static fn(?array $wer = null, ?array $r = null): ?array => Datenschutz::karte($r ?? $recht, '/fragebogen', $wer ?? $p)['datenschutz'] ?? null;
$zahl = static fn(): int => (int)Speicher::pdo()->query('SELECT COUNT(*) FROM datenschutz')->fetchColumn();
$melden = static function (array $e) use ($k): void { Zentral::meldenMerken($e, Einladungen::antworten($k, $e)); };
check($karte() === null, 'ohne Unterschrift kein Feld');
// Was nicht zählt: Geburtsdatum falsch, ohne Unterschrift, kaputtes Bild, anderer Wortlaut, fester Link ohne Zuordnung
$falsch = $neu('falsch', ['geb_ok' => 0], ['u' => $png]);
$neu('leer', [], ['grund' => 'x']); $neu('kaputt', [], ['u' => 'data:image/png;base64,' . base64_encode('kein png')]);
$neu('anders', [], ['u' => $png], $bogen('Unterschrift zum Vertrag'));
$fest = $neu('fest', ['geb_ok' => -1, 'vertretung' => FesteLinks::MARKE, 'nummer' => '', 'ausgefuellt' => $tag(30), 'fest' => '{}'], ['u' => $png]);
Datenschutz::nachtragen($k);
check($zahl() === 0 && $karte() === null, 'nichts davon zählt');
// Fester Link: erst nach der Zuordnung
FesteLinks::zuordnen($k, $fest['id'], ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'], 'Anna');
$d = $karte();
check($zahl() === 1 && $d['stufe'] === 'ok' && $d['seit'] === date('d.m.Y', $tag(30)) && $d['quelle'] === 'aus dem Fragebogen' && $d['text'] === 'Unterschrieben' && $d['ansehen'] === '/fragebogen/pdf/' . $fest['id'] && $d['widerrufen'] && $d['zeit'] === $tag(30), 'zugeordnet: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
// Freigegeben: zählt ab jetzt, die neuere gilt
Einladungen::freigeben($falsch['id'], 'Anna');
$melden(Einladungen::eins($falsch['id'])); $melden(Einladungen::eins($falsch['id']));
check($zahl() === 2 && $karte()['seit'] === date('d.m.Y') && $karte()['ansehen'] === '/fragebogen/pdf/' . $falsch['id'], 'freigegeben, nur einmal gemerkt');
// Rechte und Zuordnung
check($karte(null, ['lesen' => false, 'einladen' => false]) === null && ($n = $karte(null, ['lesen' => false, 'einladen' => true]))['stufe'] === 'ok' && $n['ansehen'] === '' && !$n['widerrufen'], 'nur mit Recht; öffnen und widerrufen nur mit „lesen“');
foreach ([['nummer' => '4712'] + $p, ['nummer' => '', 'vorname' => 'Eva'] + $p, ['nummer' => '', 'geburtsdatum' => '1970-04-02'] + $p, ['nummer' => '98471', 'nur_nummer' => true] + $p] as $x) check($karte($x) === null, 'fremder Patient: ' . json_encode($x));
check($karte(['nummer' => ''] + $p)['stufe'] === 'ok', 'ohne Nummer über Name und Geburtsdatum');
$alles = (string)json_encode(Speicher::pdo()->query('SELECT * FROM datenschutz')->fetchAll());
check(!preg_match('/ustermann|"4711"|1970|Aufnahme|png/', $alles), 'gemerkt sind nur Prüfwerte und Zeiten');
// Bogen gelöscht (Aufbewahrungsfrist): der Stand bleibt
Speicher::pdo()->exec("UPDATE einladungen SET status = 'abgelegt', abgelegt = 1");
Einladungen::aufraeumen();
check(!Einladungen::eins($falsch['id']) && $karte()['stufe'] === 'ok' && $karte()['ansehen'] === '' && str_contains($karte()['text'], 'nicht mehr gespeichert'), 'bleibt nach dem Löschen: ' . json_encode($karte(), JSON_UNESCAPED_UNICODE));
// Widerruf im Fragebogen: gilt für alle davor, auch wenn ein älterer Bogen erst danach freigegeben wird; eine neue Unterschrift gilt wieder
try { Datenschutz::widerrufen(false, $p); check(false, 'Widerruf ohne Recht'); } catch (InvalidArgumentException) {}
check(str_contains(Datenschutz::widerrufen(true, $p), 'vermerkt') && $karte()['marke'] === 'Datenschutz widerrufen' && !$karte()['widerrufen'] && $karte()['ende'] >= time() - 5, 'widerrufen');
try { Datenschutz::widerrufen(true, $p); check(false, 'zweimal widerrufen'); } catch (InvalidArgumentException) {}
$melden($neu('frueher', ['ausgefuellt' => $tag(3)], ['u' => $png]));
check($karte()['marke'] === 'Datenschutz widerrufen', 'ältere Unterschrift hebt den Widerruf nicht auf');
$melden($neu('danach', ['ausgefuellt' => time() + 5], ['u' => $png]));
check($karte()['stufe'] === 'ok', 'neue Unterschrift gilt wieder');

// ---- Mit der Signatur ---------------------------------------------------------------------------------------------------------------
Speicher::pdo()->exec('DELETE FROM datenschutz');
mkdir("$dir/austausch", 0770);
Seite::einwilligungMonateSetzen(12);
$ds = null;
foreach (Seite::vorlagen(true) as $x) if ($x['art'] === 'datenschutz' && (int)$x['ablauf']) $ds = (int)$x['id'];
[$hn, $hp] = SgKarte::werte('4711', 'Max', 'Mustermann', '1970-04-01');
check([$hn, $hp] === Datenschutz::werte($p), 'gleiche Prüfwerte in beiden Modulen');
$sgNeu = static fn(int $nr, int $zeit, string $n = '', string $ps = '', string $s = 'x') => Seite::pdo()->prepare('INSERT INTO einwilligungen (vorgang_id, schluessel, vorlage_id, original, titel, unterschrieben, bis, nummer_hash, person_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$nr, $s, $ds, $ds, 'Datenschutz', $zeit, time() + 86400, $n, $ps]);
$sg = static fn(): array => SgKarte::mehr(true, '/signatur', $p)['datenschutz'];
$melden($neu('sg1', ['ausgefuellt' => $tag(40)], ['u' => $png]));
check($karte()['text'] === 'Gültig bis ' . date('d.m.Y', strtotime('+12 months', $tag(40))), 'Gültigkeit wie in der Signatur: ' . $karte()['text']);
$melden($neu('alt', ['ausgefuellt' => $tag(500), 'name' => 'Eva Beispiel', 'nummer' => '12', 'geburtsdatum' => '1960-02-02'], ['u' => $png]));
$eva = PraxisherzKarte::patient(['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1960-02-02']);
check($karte($eva)['marke'] === 'Datenschutz abgelaufen' && $karte($eva)['stufe'] === 'warn', 'abgelaufen');
// Widerruf in der Signatur nach der Unterschrift im Fragebogen (Eintrag dort ohne Prüfwerte, früherer Schlüssel)
$sgNeu(1, $tag(100), '', '', Seite::patientSchluessel('', 'Max Mustermann', '01.04.1970'));
check($sg()['stufe'] === 'ok' && $sg()['zeit'] === $tag(100), 'Signatur nennt die Zeit');
SgKarte::widerrufen(true, $p);
check($karte()['marke'] === 'Datenschutz widerrufen' && $karte($eva)['marke'] === 'Datenschutz abgelaufen', 'Widerruf der Signatur gilt im Fragebogen, nur für diesen Patienten');
$datei = (string)file_get_contents("$dir/austausch/datenschutz-signatur.json");
$wr = json_decode($datei, true)['widerrufe'] ?? [];
$nurPruefwerte = $wr !== [];
foreach ($wr as $w) {
    $felder = array_keys($w);
    sort($felder);
    $nurPruefwerte = $nurPruefwerte && $felder === ['nummer', 'person', 'zeit'] && is_int($w['zeit']) && preg_match('/^[0-9a-f]{64}$/D', $w['nummer']) && preg_match('/^[0-9a-f]{64}$/D', $w['person']);
}
check($nurPruefwerte && !str_contains($datei, 'ustermann') && (fileperms("$dir/austausch/datenschutz-signatur.json") & 0777) === 0660, 'Austausch nur mit Prüfwerten, 0660');
// Signatur entfernt: Widerruf und Gültigkeitsdauer bleiben bekannt
unlink("$dir/austausch/datenschutz-signatur.json");
check($karte()['marke'] === 'Datenschutz widerrufen' && $karte($eva)['marke'] === 'Datenschutz abgelaufen', 'bleibt ohne Signatur');
// Neue Unterschrift im Fragebogen, dort widerrufen: gilt auch in der Signatur, eine spätere dort nicht
Speicher::pdo()->exec('DELETE FROM datenschutz'); Seite::pdo()->exec('DELETE FROM einwilligungen'); unlink("$dir/austausch/datenschutz-fragebogen.json");
$sgNeu(2, $tag(20), $hn, $hp);
$melden($neu('sg2', ['ausgefuellt' => $tag(10)], ['u' => $png]));
check($sg()['stufe'] === 'ok' && $karte()['stufe'] === 'ok' && $karte()['zeit'] > $sg()['zeit'], 'beide gültig, der Fragebogen ist neuer');
Datenschutz::widerrufen(true, $p);
check($sg()['marke'] === 'Datenschutz widerrufen' && $sg()['ende'] > 0, 'Widerruf im Fragebogen gilt in der Signatur');
$sgNeu(3, time() + 5, $hn, $hp);
check($sg()['stufe'] === 'ok', 'spätere Unterschrift am Pad gilt');
file_put_contents("$dir/austausch/datenschutz-signatur.json", '{"format":1,"monate":"viel","widerrufe":[1,{"zeit":"x"},{"zeit":99,"nummer":[],"person":""},{"zeit":' . (time() + 99) . ',"nummer":"","person":""}]}');
check($karte()['marke'] === 'Datenschutz widerrufen', 'kaputte Datei stört nicht');

$leer = static function () use ($dir): void {
    Speicher::pdo()->exec('DELETE FROM datenschutz'); Seite::pdo()->exec('DELETE FROM einwilligungen'); Speicher::setzen('ds_monate', '');
    foreach (glob("$dir/austausch/*.json") as $f) unlink($f);
    clearstatcache();
};
// Signatur da, aber noch nichts gemeldet: weder Abgelaufenes noch dort schon Widerrufenes gilt als unterschrieben
$leer();
$sgNeu(20, $tag(20), $hn, $hp); Seite::pdo()->exec('UPDATE einwilligungen SET widerrufen = ' . time());
$melden($neu('ohne1', ['ausgefuellt' => $tag(3)], ['u' => $png]));
$melden($neu('ohne2', ['ausgefuellt' => $tag(900), 'name' => 'Eva Beispiel', 'nummer' => '12', 'geburtsdatum' => '1960-02-02'], ['u' => $png]));
foreach ([$p, $eva] as $x) check(($d = $karte($x))['marke'] === 'Datenschutz prüfen' && $d['stufe'] === 'warn' && !$d['widerrufen'] && str_contains($d['text'], 'noch nicht gemeldet'), 'Gültigkeit noch nicht bekannt: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
try { Datenschutz::widerrufen(true, $p); check(false, 'Widerruf ohne bekannten Stand'); } catch (InvalidArgumentException) {}
// Der Pad-Dienst meldet auch ohne geöffnete Karte (haken.php datenschutz)
exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/signatur") . ' PRAXISHERZ_SIGNATUR_AUSTAUSCH_FRAGEBOGEN=' . escapeshellarg("$dir/austausch") . ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(dirname(__DIR__, 2) . '/signatur/lib/haken.php') . ' datenschutz 2>&1', $aus, $code);
clearstatcache();
check($code === 0 && $karte()['marke'] === 'Datenschutz widerrufen' && $karte($eva)['marke'] === 'Datenschutz abgelaufen', "nach der Meldung der Signatur: $code " . implode(' ', $aus));
// Ohne Recht in der Signatur und mit ausgeschalteter Vorlage meldet auch die Karte
foreach ([[false, 1], [true, 0]] as [$darf, $aktiv]) {
    unlink("$dir/austausch/datenschutz-signatur.json");
    Seite::pdo()->exec("UPDATE vorlagen SET aktiv = $aktiv WHERE art = 'datenschutz'");
    check(SgKarte::mehr($darf, '/signatur', $p) === [] && is_file("$dir/austausch/datenschutz-signatur.json"), 'gemeldet vor dem Rückweg');
}
Seite::pdo()->exec("UPDATE vorlagen SET aktiv = 1 WHERE art = 'datenschutz'");
// Signatur längst entfernt (der Ordner bleibt stehen): gilt ohne Ablauf
$leer();
$melden($neu('entfernt', ['ausgefuellt' => $tag(3)], ['u' => $png]));
file_put_contents("$dir/austausch/pads.json", '{}'); touch("$dir/austausch/pads.json", time() - 86400); $karte(); touch("$dir/austausch", time() - 86400); clearstatcache();
check($karte()['text'] === 'Unterschrieben', 'Signatur entfernt');
// Widerruf im Fragebogen erreicht auch Einträge der Signatur ohne Prüfwerte (früherer Schlüssel)
$leer();
$sgNeu(21, $tag(20), '', '', Seite::patientSchluessel('', 'Max Mustermann', '01.04.1970'));
SgDatenschutz::melden();
$melden($neu('altschl', ['ausgefuellt' => $tag(10)], ['u' => $png]));
Datenschutz::widerrufen(true, $p);
check($sg()['marke'] === 'Datenschutz widerrufen', 'Widerruf im Fragebogen gilt für Einträge ohne Prüfwerte');

// ---- Von Hand gelöscht --------------------------------------------------------------------------------------------------------------------
$leer(); SgDatenschutz::melden();
$f = $neu('irrtum', ['geb_ok' => -1, 'vertretung' => FesteLinks::MARKE, 'nummer' => '', 'name' => 'Eva Beispiel', 'geburtsdatum' => '1960-02-02', 'fest' => '{}'], ['u' => $png]);
FesteLinks::zuordnen($k, $f['id'], ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'], 'Anna');
check($karte()['stufe'] === 'ok', 'falsch zugeordnet');
Einladungen::loeschen($f['id']);
check($karte() === null, 'gelöscht, bevor abgelegt: zählt nicht mehr');
$e = $neu('abgel', ['status' => 'abgelegt', 'abgelegt' => time()], ['u' => $png]); $melden($e); Einladungen::loeschen($e['id']);
check($karte()['stufe'] === 'ok' && $karte()['ansehen'] === '', 'abgelegt und dann gelöscht: bleibt');
$e = $neu('widerr', ['ausgefuellt' => $tag(2)], ['u' => $png]); $melden($e); Datenschutz::widerrufen(true, $p); Einladungen::loeschen($e['id']);
check($karte()['marke'] === 'Datenschutz widerrufen' && $zahl() === 2, 'ein Widerruf bleibt');

// ---- Mitgeliefertes Muster „Datenschutzerklärung“, Nachholen im Abgleich, Sammelbogen, Entwurf ------------------------------------------
$mid = (int)Speicher::pdo()->query("SELECT id FROM boegen WHERE muster = 'datenschutz'")->fetchColumn();
$musterbogen = $bogen('Ihre Unterschrift', true); $musterbogen['bausteine'][1]['id'] = 'unterschrift'; $musterbogen = Boegen::pruefen($musterbogen);
$neu('muster', ['bogen_id' => $mid, 'nummer' => '77', 'name' => 'Karl Schonda', 'geburtsdatum' => '1950-02-01', 'ausgefuellt' => $tag(4)], ['unterschrift' => $png], $musterbogen);
$neu('importiert', ['nummer' => '78', 'name' => 'Lea Beispiel', 'geburtsdatum' => '1990-05-05', 'ausgefuellt' => $tag(5), 'status' => 'abgelegt', 'abgelegt' => time()], ['u' => $png]);
// Offener Entwurf des Musters und ein verschickter Sammelbogen damit
$b = Boegen::eins($mid);
Entwurf::speichern(0, $mid, 0, (int)$b['version'], ['titel' => $b['titel'], 'kurz' => '', 'aktiv' => true, 'daten' => $musterbogen], 'anna');
$s = Sammelbogen::bauen([['bogen_id' => $mid, 'titel' => 'Datenschutz', 'bogen' => $musterbogen], ['bogen_id' => 999, 'titel' => 'Vertrag', 'bogen' => Boegen::pruefen($bogen('Ihre Unterschrift'))]]);
$sammel = $neu('sammel', ['bogen_id' => $mid, 'status' => 'offen', 'geb_ok' => -1, 'ausgefuellt' => 0, 'antworten' => '', 'nummer' => '79', 'name' => 'Ida Muster', 'geburtsdatum' => '1980-08-08', 'bogen' => json_encode($s['bogen']), 'teile' => json_encode($s['teile'])], []);
check(Datenschutz::nachtragen($k) > 0 && Datenschutz::nachtragen($k) === 0, 'einmal nachgetragen');
foreach ([['77', 'Karl', 'Schonda', '1950-02-01'], ['78', 'Lea', 'Beispiel', '1990-05-05']] as [$n, $v, $na, $g])
    check(($karte(PraxisherzKarte::patient(['nummer' => $n, 'vorname' => $v, 'nachname' => $na, 'geburtsdatum' => $g]))['stufe'] ?? '') === 'ok', "schon ausgefüllt: $v");
$sid = (string)array_search('unterschrift', $s['teile'][0]['ids'], true);
(new ReflectionMethod(Einladungen::class, 'uebernehmen'))->invoke(null, $k, Einladungen::eins($sammel['id']), ['id' => $sammel['id'], 'geburtsdatum' => '1980-08-08', 'antworten' => [$sid => $png]], time());
check(($karte(PraxisherzKarte::patient(['nummer' => '79', 'vorname' => 'Ida', 'nachname' => 'Muster', 'geburtsdatum' => '1980-08-08']))['stufe'] ?? '') === 'ok', 'Sammelbogen');
$en = Entwurf::zumBogen($mid);
// Veralteter Stand: Die eigene neuere Fassung heißt nicht „Anna hat … geändert“, eine fremde schon; überschrieben wird nie
foreach (['anna' => 'neuere Fassung von Ihnen', 'ben' => 'anna hat diesen Fragebogen inzwischen geändert'] as $werE => $satzE) foreach (['speichern', 'uebernehmen'] as $wieE) {
    $inE = ['titel' => 'Alter Stand', 'kurz' => '', 'aktiv' => true, 'daten' => $en['daten']];
    try { $wieE === 'speichern' ? Entwurf::speichern($en['id'], $mid, $en['stand'] - 1, 0, $inE, $werE) : Entwurf::uebernehmen($en['id'], $mid, $en['stand'] - 1, $inE, $werE); $gE = 'überschrieben'; }
    catch (InvalidArgumentException | RuntimeException $x) { $gE = $x->getMessage(); }
    check(str_contains($gE, $satzE) && Entwurf::eins($en['id'])['titel'] === $en['titel'], "$wieE als $werE: $gE");
}
Entwurf::uebernehmen($en['id'], $mid, $en['stand'], ['titel' => $en['titel'], 'kurz' => '', 'aktiv' => true, 'daten' => $en['daten']], 'anna');
check($zaehlt(Boegen::eins($mid)['daten']), 'auch nach dem Übernehmen des Entwurfs');
// Alte Stände verschwinden ein Jahr nach dem Ablauf
Datenschutz::aufraeumen(strtotime('+3 years'));
check($zahl() === 0, 'aufgeräumt');
echo "Datenschutz-Unterschrift im Fragebogen in Ordnung.\n";
