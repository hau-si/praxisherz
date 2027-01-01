<?php
declare(strict_types=1);
// Modul personal: Löschfristen der Lehrpraxis (zehn Jahre, je Jahr 366 Tage, nach dem Praktikum, ohne Zusage sechs Monate bzw. ein Jahr). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzPersonal\{Auskunft, Bewerbungen, Lehrpraxis, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/personal-frist-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
ini_set('error_log', "$dir/protokoll");
Speicher::$data = "$dir/daten";
Lehrpraxis::$austausch = "$dir/fragebogen_personal";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$pdo = Speicher::pdo();
$nr = 0;
/** Person direkt anlegen; $zeiten = [[von, bis, status] …], $felder = Spalten */
$neu = static function (string $quelle, array $zeiten, array $felder = []) use ($pdo, $erika, &$nr): int {
    $id = Lehrpraxis::personSpeichern(0, ['vorname' => 'Mia', 'nachname' => 'Beispiel' . ++$nr, 'art' => 'block'], $erika);
    foreach ($felder + ['quelle' => $quelle, 'zeit' => strtotime('2027-01-10 10:00')] as $f => $w) $pdo->prepare("UPDATE lehr_personen SET $f = ? WHERE id = ?")->execute([$w, $id]);
    foreach ($zeiten as $z) $pdo->prepare('INSERT INTO lehr_zeiten (person, von, bis, status) VALUES (?, ?, ?, ?)')->execute([$id, ...$z]);
    return $id;
};
$um = static function (string $wann): int { Bewerbungen::$jetzt = (int)strtotime($wann); return Lehrpraxis::aufraeumen(); };
$da = static fn(int $id): bool => Lehrpraxis::person($id) !== null;
$am = static function (int $id): ?string { $z = Lehrpraxis::loeschZeit(Lehrpraxis::person($id)); return $z === null ? null : date('Y-m-d', $z); };
$text = static fn(int $id): string => Lehrpraxis::loeschStand(Lehrpraxis::person($id))['text'];
$leeren = static function () use ($pdo): void { foreach (['personen', 'zeiten', 'dokumente'] as $t) $pdo->exec("DELETE FROM lehr_$t"); };
Bewerbungen::$jetzt = (int)strtotime('2027-06-01');

// ---- Zehn Jahre nach dem Ende, jede Herkunft; nie vor dem Tag nach dem Jahrestag ----
$nach10 = static fn(string $ende): string => date('Y-m-d', (int)strtotime("$ende 00:00 +1 day") + 3660 * 86400);
foreach (['homepage', 'fragebogen', ''] as $quelle) foreach (['geplant', 'geleistet'] as $status) {
    $id = $neu($quelle, [['2027-03-01', '2027-03-05', $status]]);
    check($am($id) === '2037-03-13' && str_contains($text($id), 'mit allen Dokumenten am 13.03.2037') && str_contains($text($id), '10 Jahre nach dem Ende'), "„{$quelle}“ $status: " . $text($id));
    check($um('2037-03-04 12:00') === 0 && $um('2037-03-12 23:59:59') === 0 && $da($id), "„{$quelle}“ $status: am Jahrestag noch da");
    check($um('2037-03-13 06:30') === 1 && !$da($id) && (int)$pdo->query('SELECT COUNT(*) FROM lehr_zeiten')->fetchColumn() === 0, "„{$quelle}“ $status: am Tag danach gelöscht");
    Bewerbungen::$jetzt = (int)strtotime('2027-06-01');
}
// Schaltjahr
foreach (['2028-02-29' => '2038-03-01', '2028-02-28' => '2038-03-01', '2026-02-28' => '2036-02-29', '2026-12-31' => '2037-01-01'] as $ende => $soll) check($am($neu('', [[$ende, $ende, 'geleistet']])) === $nach10($ende) && $nach10($ende) >= $soll, "Ende $ende: gelöscht am $soll");
$leeren();

// ---- Mehrere Zeiträume, laufende und künftige ----
$zwei = $neu('', [['2027-05-17', '2027-05-21', 'geleistet'], ['2027-03-01', '2027-03-05', 'geleistet'], ['2030-01-07', '2030-01-11', 'abgesagt']]);
check($am($zwei) === $nach10('2027-05-21'), 'das späteste Ende zählt, Abgesagtes nicht');
$laeuft = $neu('', [['2027-03-01', '2027-03-05', 'geleistet'], ['2037-05-18', '2037-05-29', 'geplant']]);
$kommt = $neu('homepage', [['2027-03-01', '2027-03-05', 'geleistet'], ['2037-09-07', '2037-09-11', 'anfrage']]);
check($um($nach10('2027-05-21') . ' 06:30') === 1 && !$da($zwei) && $da($laeuft) && $da($kommt), 'laufender und angefragter künftiger Zeitraum verhindern das Löschen');
check($am($laeuft) === $nach10('2037-05-29') && $am($kommt) === '2038-03-13', 'danach neue Frist: ' . $am($kommt));
$leeren();
Bewerbungen::$jetzt = (int)strtotime('2027-06-01');

// ---- Rechnung hält alles bis zehn Jahre nach dem Hochladen ----
$pdf = static fn(string $t): string => "%PDF-1.4\n% $t\n%%EOF";
$r = $neu('homepage', [['2027-03-01', '2027-03-05', 'geleistet']]);
$ohne = $neu('homepage', [['2027-03-01', '2027-03-05', 'geleistet']]);
$pfade = [];
foreach (['2027-04-01' => 'rechnung', '2028-02-29' => 'rechnung', '2029-01-01' => 'bewertung'] as $tag => $kat) {
    $d = Lehrpraxis::dokumentSpeichern($r, $kat, "Bogen $tag", $pdf($tag), $erika);
    $pfade[] = Lehrpraxis::dokument($d)['pfad'];
    $pdo->prepare('UPDATE lehr_dokumente SET zeit = ? WHERE id = ?')->execute([strtotime("$tag 14:00"), $d]);
}
check($am($r) === $nach10('2028-02-29') && str_contains($text($r), '10 Jahre nach der letzten Rechnung'), 'jüngste Rechnung zählt, andere Dokumente nicht: ' . $text($r));
check($um('2038-03-06 23:00') === 1 && $da($r) && !$da($ohne) && is_file($pfade[0]), 'mit späterer Rechnung noch da');
check($um($nach10('2028-02-29') . ' 06:30') === 1 && !$da($r) && !array_filter($pfade, 'is_file') && (int)$pdo->query('SELECT COUNT(*) FROM lehr_dokumente')->fetchColumn() === 0, 'mit allen Dokumenten gelöscht');
Bewerbungen::$jetzt = (int)strtotime('2027-06-01');
$ab = $neu('homepage', [['2027-03-01', '2027-03-05', 'abgesagt']], ['geschlossen' => strtotime('2027-02-01')]);
$d = Lehrpraxis::dokumentSpeichern($ab, 'rechnung', 'Rechnung', $pdf('ab'), $erika);
$pdo->exec('UPDATE lehr_dokumente SET zeit = ' . strtotime('2027-02-15') . " WHERE id = $d");
check($am($ab) === $nach10('2027-02-15'), 'Rechnung geht auch der Frist nach einer Absage vor');
$pdo->exec("UPDATE lehr_dokumente SET zeit = 0 WHERE id = $d");
check($am($ab) === null && str_contains($text($ab), 'Rechnung'), 'Rechnung ohne Datum: nicht löschen');
$leeren();

// ---- Geteilte Datei; ein Fehler hält die anderen nicht auf und nennt keinen Namen ----
$a = $neu('', [['2027-03-01', '2027-03-05', 'geleistet']]);
$b = $neu('', [['2028-03-06', '2028-03-10', 'geleistet']]);
$pfad = Lehrpraxis::dokument(Lehrpraxis::dokumentSpeichern($a, 'bewertung', 'Bogen', $pdf('gemeinsam'), $erika))['pfad'];
$db = Lehrpraxis::dokumentSpeichern($b, 'bewertung', 'Bogen', $pdf('gemeinsam'), $erika);
check($um('2037-03-13 06:30') === 1 && !$da($a) && is_file($pfad) && Lehrpraxis::dokument($db) !== null, 'geteilte Datei bleibt für die andere Person');
$c = $neu('', [['2028-03-06', '2028-03-10', 'geleistet']]);
$pdo->exec("CREATE TRIGGER stoerung BEFORE DELETE ON lehr_personen WHEN OLD.id = $b BEGIN SELECT RAISE(ABORT, 'Mia Beispiel'); END");
check($um('2038-03-19 06:30') === 1 && $da($b) && !$da($c) && is_file($pfad) && count(Lehrpraxis::zeiten($b)) === 1 && Lehrpraxis::dokument($db) !== null, 'gestörte Person bleibt ganz, die nächste wird gelöscht');
$log = (string)file_get_contents("$dir/protokoll");
check(str_contains($log, 'Löschfrist Lehrpraxis: PDOException') && !str_contains($log, 'Beispiel'), 'Protokoll nur mit der Art des Fehlers: ' . $log);
$pdo->exec('DROP TRIGGER stoerung');
check(str_contains($text($b), 'Löschfrist ist abgelaufen'), 'abgelaufene Frist nennt kein vergangenes Datum');
check(unlink($pfad) && mkdir($pfad) && $um('2038-03-20 06:30') === 1 && is_dir($pfad), 'fehlende Datei hält das Löschen nicht auf');
rmdir($pfad);
$leeren();
Bewerbungen::$jetzt = (int)strtotime('2027-06-01');

// ---- Kaputte oder leere Datumswerte: nie löschen ----
$kaputt = [];
foreach ([['', ''], ['2027-03-01', ''], ['2027-03-01', '2027-02-30'], ['0027-03-01', '0027-03-05'], ['2027-03-05', '2027-03-01'], ['x', '2027-03-05'], ['2027-03-01', '2027-03-05 '], ['0000-00-00', '0000-00-00']] as [$von, $bis])
    foreach (['geleistet', 'anfrage'] as $s) $kaputt[] = $neu('homepage', [[$von, $bis, $s], ['2027-01-04', '2027-01-08', $s]]);
$kaputt[] = $neu('homepage', [['2027-03-01', '2027-03-05', 'seltsam']]);
$kaputt[] = $neu('fragebogen', [['', '', 'abgesagt']]);
$kaputt[] = $neu('homepage', [], ['zeit' => 0, 'offen' => 1]);
foreach ($kaputt as $i => $id) check($am($id) === null && str_starts_with($text($id), 'Wird nicht von selbst gelöscht: '), "kaputt $i: " . $text($id));
check($um('2090-01-01') === 0 && !array_filter($kaputt, static fn($id) => !$da($id)), 'nichts davon gelöscht');
$leeren();
Bewerbungen::$jetzt = (int)strtotime('2027-06-01');

// ---- Ohne Zusage: Homepage und Fragebogen gleich, auch Anmeldungen von vor dem Feld „quelle“ ----
$alt = ['login' => 'fragebogen', 'name' => 'Anmeldung über den Fragebogen'];
foreach ([['homepage', ['offen' => 1]], ['fragebogen', ['offen' => 1]], ['', $alt]] as [$quelle, $f]) {
    $was = $quelle . ($f['login'] ?? '');
    $wunsch = $neu($quelle, [['2027-09-06', '2027-09-10', 'anfrage']], $f);
    $nichts = $neu($quelle, [], $f);
    $weg = $neu($quelle, [['2027-09-06', '2027-09-10', 'abgesagt']], ['geschlossen' => strtotime('2027-02-01 09:00')] + $f);
    $archiv = $neu($quelle, [], ['geschlossen' => strtotime('2027-02-01 09:00'), 'archiv' => 1, 'offen' => 0] + $f);
    check([$am($wunsch), $am($nichts), $am($weg), $am($archiv)] === ['2028-03-11', '2028-01-10', '2027-08-03', '2027-08-03'], "$was: Wunsch, ohne Zeitraum, Absage, Archiv: " . json_encode([$am($wunsch), $am($nichts), $am($weg), $am($archiv)]));
    check(str_contains($text($weg), 'nach der Absage') && str_contains($text($wunsch), 'ohne Zusage'), "$was: Satz");
    // Zusage, danach abgesagt: wie eine Absage
    $doch = $neu($quelle, [['2027-09-06', '2027-09-10', 'geplant']], ['zusage' => strtotime('2027-01-20')] + $f);
    check($am($doch) === $nach10('2027-09-10'), "$was: zugesagt");
    $z = Lehrpraxis::zeiten($doch)[0];
    Lehrpraxis::zeitraumSpeichern($z['id'], $doch, $z['von'], $z['bis'], 'abgesagt');
    check($am($doch) === '2027-11-30' && str_contains($text($doch), 'nach der Absage'), "$was: Zusage mit später abgesagtem Zeitraum: " . $text($doch));
    // zugesagt, der Zeitraum blieb Anfrage; zugesagt ganz ohne Zeitraum
    check($am($neu($quelle, [['2027-03-01', '2027-03-05', 'anfrage']], ['zusage' => strtotime('2027-01-20'), 'offen' => 0] + $f)) === $nach10('2027-03-05'), "$was: zugesagte Anfrage zehn Jahre");
    $luecke = $neu($quelle, [], ['zusage' => strtotime('2027-01-20'), 'offen' => 0] + $f);
    check($am($luecke) === null && str_contains($text($luecke), 'fehlt der Zeitraum'), "$was: Zusage ohne Zeitraum bleibt, mit Hinweis");
    // Absage von früher ohne vermerkten Tag: der abgesagte Zeitraum zählt
    check($am($neu($quelle, [['2027-09-06', '2027-09-10', 'abgesagt']], $f)) === '2028-03-11', "$was: Absage ohne Datum");
    // Zeitraum gelöscht (z. B. zum Neueintragen): nicht sofort fällig
    $um('2027-06-01');
    $leer = $neu($quelle, [['2027-09-06', '2027-09-10', 'geplant']], ['zeit' => strtotime('2026-01-10')] + $f);
    Lehrpraxis::zeitraumLoeschen(Lehrpraxis::zeiten($leer)[0]['id']);
    check($am($leer) === '2027-11-30' && $um('2027-06-02') === 0, "$was: gelöschter Zeitraum");
    Bewerbungen::$jetzt = (int)strtotime('2027-06-01');
    $leeren();
}

// ---- Von Hand ohne geplanten oder geleisteten Zeitraum: unangetastet ----
$hand = [$neu('', []), $neu('', [['2027-03-01', '2027-03-05', 'abgesagt']], ['geschlossen' => strtotime('2027-02-01')]), $neu('', [['2027-03-01', '2027-03-05', 'anfrage']]), $neu('', [], ['login' => 'fragebogen'])];
check($um('2090-01-01') === 0 && !array_filter($hand, static fn($id) => !$da($id) || $am($id) !== null), 'von Hand: bleibt');
$leeren();

// ---- Vertipptes Jahr: nicht eintragbar, sonst wäre die Person beim nächsten Aufräumen weg ----
Lehrpraxis::$heute = '2027-06-01';
$tipp = $neu('', []);
$geht = static function (string $von, string $bis) use ($tipp): string { try { Lehrpraxis::zeitraumSpeichern(0, $tipp, $von, $bis); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
check(str_contains($geht('2017-03-01', '2017-03-05'), 'Jahr prüfen') && str_contains($geht('2017-05-29', '2017-05-31'), 'Jahr prüfen'), 'mehr als zehn Jahre zurück: abgelehnt');
check($um('2027-06-01 12:00') === 0 && $da($tipp) && $geht('2017-05-29', '2017-06-01') === '' && $um('2027-06-01 12:00') === 0 && $da($tipp), 'am Jahrestag noch eintragbar und nicht gelöscht');
// Einzelnes Dokument löschen: geteilte Datei bleibt für die andere Person
$t1 = Lehrpraxis::dokumentSpeichern($tipp, 'bewertung', 'Bogen', $pdf('zwei'), $erika);
$t2 = Lehrpraxis::dokumentSpeichern($neu('', []), 'bewertung', 'Bogen', $pdf('zwei'), $erika);
$pfad = Lehrpraxis::dokument($t1)['pfad'];
Lehrpraxis::dokumentLoeschen($t1);
check(is_file($pfad), 'einzeln gelöscht: Datei bleibt, solange sie gebraucht wird');
Lehrpraxis::dokumentLoeschen($t2);
check(!is_file($pfad), 'danach ist die Datei weg');
$leeren();

// ---- Echte Anmeldung aus dem Fragebogen; tägliches Aufräumen; Übersicht der Fristen ----
Lehrpraxis::$heute = '2027-06-01';
Bewerbungen::$jetzt = time();
mkdir(Lehrpraxis::$austausch . '/anmeldung', 0770, true);
file_put_contents(Lehrpraxis::$austausch . '/anmeldung/' . str_repeat('a', 16) . '.json', json_encode(['format' => 1, 'name' => 'Lea Probe', 'art' => 'famulatur', 'wochen' => ['2027-10-04']]));
check(Lehrpraxis::anmeldungenUebernehmen() === 1, 'Anmeldung übernommen');
$lea = (int)$pdo->query('SELECT id FROM lehr_personen')->fetchColumn();
check(Lehrpraxis::herkunft(Lehrpraxis::person($lea)) === 'fragebogen' && $am($lea) === '2028-04-08', 'Fragebogen: sechs Monate nach dem Wunsch: ' . $am($lea));
Bewerbungen::$jetzt = (int)strtotime('2028-04-09');
Bewerbungen::aufraeumen();
check(!$da($lea), 'über das gemeinsame Aufräumen gelöscht');
$aus = json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE);
check(str_contains($aus, 'nach einer Zusage, mit allen Dokumenten","nach":"10 Jahren') && str_contains($aus, 'ohne Zusage","nach":"6 Monaten'), 'Fristen in der Übersicht');

echo "personal: Löschfristen der Lehrpraxis in Ordnung\n";
