<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Termine klären“: Kästen je Tag und Grund, Vorschläge mit allen Regeln, Verlegen einzeln und alle, Nachricht erst nach drei Minuten und nur einmal, Telefonliste „Neue Zeit sagen“, Absagen, „Patienten wählen selbst“,
// „So lassen“, Rückgängig, zwei Klicks und zwei Plätze zugleich. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
if (($argv[1] ?? '') === 'lauf') {
    require __DIR__ . '/hilfe.php';
    [, , $dir, $start, $marke, $wahl] = $argv;
    \PraxisherzKalender\Speicher::$data = "$dir/daten"; \PraxisherzKalender\Besetzung::$ordner = "$dir/personal"; \PraxisherzKalender\Online::$austausch = "$dir/homepage"; \PraxisherzKalender\Anliegen::$austausch = "$dir/telefon"; $k = modul($dir);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis(); \Praxisherz\Core\Verzeichnis::$ordner = "$dir/patienten";
    \PraxisherzKalender\Speicher::pdo();
    while (microtime(true) < (float)$start) usleep(100);
    $e = \PraxisherzKalender\Klaerung::verlegen($k, $marke, (array)json_decode($wahl, true), 'berta', 'Berta Muster');
    echo $e['gut'] . '.' . count($e['offen']);
    exit(0);
}
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aktionen, Anliegen, Ausfall, Besetzung, Hinweise, Klaerung, Kontakt, Nachricht, Oeffnung, Online, Pflege, Regeln, Ressourcen, Speicher, Telefonliste, Terminarten, Termine, Zeit};

const MI = '2027-01-13'; const DO14 = '2027-01-14';
const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
const UTE = ['nummer' => '13', 'vorname' => 'Ute', 'nachname' => 'Beispielfrau', 'geburtsdatum' => '1950-05-05'];
const LENA = ['nummer' => '14', 'vorname' => 'Lena', 'nachname' => 'Muster', 'geburtsdatum' => '1990-02-02'];
$start = Zeit::$jetzt;
$ausgang = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
$auf = static function (string $tag, string $uhr, int $s = 0): void { Zeit::$jetzt = uhr($tag, $uhr) + $s; };
$marke = static fn(): string => bin2hex(random_bytes(16));
$db = static function (string $sql): void { (new PDO('sqlite:' . $GLOBALS['dir'] . '/patienten/patienten.sqlite'))->exec($sql); Verzeichnis::zuruecksetzen(); };
/** Labor laut Dienstplan: Tag → Abschnitte, sonst immer 8–12 Uhr eine Person */
$labor = static function (array $tage = []): void {
    global $dir;
    $m = [[3 => [[480, 720, 1]]]]; $wochen = $je = [];
    for ($i = 0, $t = '2027-01-12'; $i < 120; $i++, $t = Zeit::plus($t, 1)) { $wochen[Zeit::montag($t)] = 'plan'; if (Zeit::wochentag($t) < 6) $je[$t] = 0; }
    foreach ($tage as $t => $z) { $m[] = $z ? [3 => $z] : new stdClass(); $je[$t] = count($m) - 1; }
    file_put_contents("$dir/personal/dienste.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2028-02-16', 'standard' => true, 'wochen' => $wochen, 'muster' => $m, 'tage' => $je]));
};
/** Frische Praxis: Max und Lena mit Handynummer, Eva mit E-Mail und Zustimmung, Ute nur Festnetz; Blutabnahme am Arbeitsplatz Labor */
$praxis = static function (array $ereignisse = []) use ($start, $labor): PraxisherzModul {
    global $dir, $wp, $B, $P;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage', 'telefon', 'personal'] as $o) mkdir("$dir/$o", 0770);
    $GLOBALS['mehr'] = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]];
    verbinden($dir, $ereignisse, [], $GLOBALS['mehr']);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = $start;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/telefon"; Besetzung::$ordner = "$dir/personal";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    foreach ([['4711', 'Max', 'Mustermann', '1970-04-01', '0170 1234567', ''], ['12', 'Eva', 'Beispiel', '1980-01-01', '', 'eva@example.org'], ['13', 'Ute', 'Beispielfrau', '1950-05-05', '', ''], ['14', 'Lena', 'Muster', '1990-02-02', '0170 7654321', '']] as [$n, $vn, $nn, $g, $h, $m])
        Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $vn, 'nachname' => $nn, 'geburt' => $g, 'handy' => $h, 'email' => $m, 'tel' => $n === '13' ? ['030 5550001'] : []], 'patient');
    (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'ja' WHERE vorname = 'Eva'"); Verzeichnis::zuruecksetzen();
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    $B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
    Terminarten::zeitenSpeichern($k, $B, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
    $P = Ressourcen::arbeitsplatz(3, 'Labor');
    Ressourcen::bedarfSpeichern($k, $B, [], [], false, $P);
    $labor();
    return $k;
};
$neu = static function (string $tag, string $uhr, array $patient = MAX, array $mehr = []) use (&$k): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'schon' => 1], 'Carla Muster')['id']; };
$t = static fn(int $id): array => (array)Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
$stand = static fn(int $id): string => (string)$t($id)['stand'];
$tun = static function (array $in) use (&$k): array { return Aktionen::tun($k, $in, 'carla', 'Carla Muster'); };
$v = static function (array $ids) use (&$k): array { return array_map(static fn(?array $x): string => $x ? Zeit::kurz($x['tag']) . ' ' . $x['uhr'] : '-', array_values(Klaerung::vorschlaege($k, $ids))); };
/** Wahl wie im Formular: die gezeigten Vorschläge */
$wahl = static function (array $ids) use (&$k, $t): array { $o = []; foreach (Klaerung::vorschlaege($k, $ids) as $id => $x) if ($x) $o[$id] = [(int)$t($id)['fassung'], $x['beginn'], $x['bei']]; return $o; };
$verlegen = static function (array $ids, string $m = '') use (&$k, $wahl, $marke): array { return Klaerung::verlegen($k, $m ?: $marke(), $wahl($ids), 'carla', 'Carla Muster'); };
$nach = static fn(int $alt): int => (int)(Speicher::zeile('SELECT id FROM termine WHERE ersetzt = ? ORDER BY id DESC', [$alt])['id'] ?? 0);

// ==== 1. Kasten und Vorschläge: Labor ab 10 Uhr nicht besetzt ==============================================================
$k = $praxis();
$ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE), $neu(MI, '10:40', EVA)]; $bleibt = $neu(MI, '09:00', ['nachname' => 'Probe', 'vorname' => 'Pia', 'geburtsdatum' => '1960-04-03', 'nummer' => '']);
check(Klaerung::kaesten($k) === [], 'solange alles passt, nichts zu klären');
$labor([MI => [[480, 600, 1]]]);
$z = Klaerung::kaesten($k);
check(count($z) === 1 && array_column($z[0]['zeilen'], 'id') === $ids && $z[0]['titel'] === 'Mittwoch 13. Januar: Labor ab 10 Uhr nicht besetzt' && $z[0]['satz'] === '4 Termine Blutabnahme passen nicht mehr zum Dienstplan. Sie gelten weiter, bis Sie entscheiden.' && $z[0]['lassen'] === 'So lassen, Labor ist doch besetzt', json_encode($z, JSON_UNESCAPED_UNICODE));
check(array_map($stand, $ids) === array_fill(0, 4, 'gebucht') && $ausgang() === [], 'von selbst wird nichts abgesagt oder verlegt');
foreach ([[[], 'Labor nicht besetzt'], [[[480, 600, 1], [660, 720, 1]], 'Labor von 10 bis 11 Uhr nicht besetzt'], [[[645, 720, 1]], 'Labor bis 10:45 Uhr nicht besetzt'], [[[480, 600, 1], [610, 620, 1]], 'Labor zeitweise nicht besetzt']] as [$zeiten, $titel]) {
    $labor([MI => $zeiten]); check(Klaerung::kaesten($k)[0]['titel'] === 'Mittwoch 13. Januar: ' . $titel, $titel . ': ' . Klaerung::kaesten($k)[0]['titel']);
}
$labor([MI => [[480, 600, 1]]]);
check($v($ids) === ['Mi 13.01. 09:20', 'Mi 13.01. 09:30', 'Mi 13.01. 09:40', 'Mi 13.01. 09:50'], 'derselbe Tag geht vor, jede Zeit nur einmal, die Reihenfolge bleibt: ' . json_encode($v($ids)));
Zeit::$jetzt = uhr('2027-01-12', '11:00');
check($v($ids) === ['Do 14.01. 10:00', 'Do 14.01. 10:10', 'Do 14.01. 10:20', 'Do 14.01. 10:40'], 'weniger als 24 Stunden vorher nicht mehr: ' . json_encode($v($ids)));
Zeit::$jetzt = $start; $labor([MI => []]);
foreach (['08:00', '08:10', '08:20', '10:00', '10:10', '10:20'] as $u) $neu(DO14, $u, ['nachname' => 'Probe', 'vorname' => 'P' . strtr($u, ':', 'x'), 'geburtsdatum' => '1960-04-03', 'nummer' => '']);
check($v($ids) === ['Do 14.01. 09:50', 'Do 14.01. 10:30', 'Do 14.01. 10:40', 'Do 14.01. 10:50'], 'Belegtes ausgelassen, möglichst dieselbe Uhrzeit: ' . json_encode($v($ids)));
check(array_map($stand, $ids) === array_fill(0, 4, 'gebucht'), 'Vorschläge schreiben nichts');

// ==== 2. Vorschläge halten alle Regeln =======================================================================================
$k = $praxis(); $a = $neu(MI, '10:00'); $b = $neu(MI, '10:10', LENA); $labor([MI => []]);
Speicher::tun('UPDATE terminarten SET max_tag = 1 WHERE kennung = ?', [$B]); check($v([$a, $b]) === ['Do 14.01. 10:00', 'Fr 15.01. 10:10'], 'Höchstzahl am Tag zählt auch die Vorschläge: ' . json_encode($v([$a, $b])));
Speicher::tun('UPDATE terminarten SET max_tag = NULL, max_woche = 2 WHERE kennung = ?', [$B]); check($v([$a, $b]) === ['Do 14.01. 10:00', 'Do 14.01. 10:10'], 'Höchstzahl je Woche: Der eigene Termin zählt nicht doppelt: ' . json_encode($v([$a, $b])));
$neu('2027-01-18', '08:00', UTE); $neu('2027-01-19', '08:00', UTE); $labor([MI => [], DO14 => [], '2027-01-15' => []]); check($v([$a, $b]) === ['Mo 25.01. 10:00', 'Mo 25.01. 10:10'], 'volle Woche ausgelassen: ' . json_encode($v([$a, $b])));
Speicher::tun('UPDATE terminarten SET max_woche = NULL WHERE kennung = ?', [$B]);
// Eingeladen für dieses Quartal: danach kein Vorschlag mehr
$k = $praxis(); $auf('2027-03-29', '09:00'); $a = $neu('2027-03-31', '10:00');
$dienst = static function (string $ab) use (&$dir): void { $m = [[3 => [[480, 720, 1]]]]; $w = $j = []; for ($i = 0, $x = '2027-03-29'; $i < 60; $i++, $x = Zeit::plus($x, 1)) { $w[Zeit::montag($x)] = 'plan'; if ($x >= $ab && Zeit::wochentag($x) < 6) $j[$x] = 0; } file_put_contents("$dir/personal/dienste.json", json_encode(['format' => 1, 'von' => '2027-03-29', 'bis' => '2028-02-16', 'standard' => true, 'wochen' => $w, 'muster' => $m, 'tage' => $j])); };
$dienst('2027-04-01'); check($v([$a]) === ['Do 01.04. 10:00'], 'ohne Einladung auch im nächsten Quartal: ' . json_encode($v([$a])));
Speicher::tun("INSERT INTO einladungen(kennung, person, quartal, daten, von, bis, termin, zeit) VALUES('k1', 'p', '2027-01-01', '', '2027-02-01', '2027-03-31', ?, 1)", [$a]); check($v([$a]) === ['-'], 'eingeladen für dieses Quartal: ' . json_encode($v([$a])));
// Regel je Patient: ein Termin im Quartal; im nächsten Quartal hat er schon einen
Speicher::tun('DELETE FROM einladungen'); Regeln::speichern($B, ['grenze' => ['unbekannt' => '1', 'gesetzlich' => '1', 'privat' => '1', 'hzv' => '1']]); $neu('2027-04-20', '08:00'); check($v([$a]) === ['-'], 'schon ein Termin im nächsten Quartal: ' . json_encode($v([$a])));
// Reihe: Der Abstand zum nächsten Termin bleibt
$k = $praxis(); $a = $neu(MI, '10:00'); $b = $neu(DO14, '10:00'); $x = $neu('2027-01-20', '10:00', LENA);
Speicher::tun("INSERT INTO verbund(id, wer, art) VALUES(1, 'x', 'reihe')"); foreach ([$a => 1, $b => 2] as $id => $nr) Speicher::tun('UPDATE termine SET verbund = 1, verbund_nr = ? WHERE id = ?', [$nr, $id]); Speicher::tun("INSERT INTO verbund_schritte(verbund, nr, mindestens, hoechstens, einheit) VALUES(1, 2, 1, 3, 'werktage')");
$labor([MI => [], DO14 => []]); check($v([$a]) === ['-'] && $v([$b]) === ['Fr 15.01. 10:00'], 'nie hinter den Termin, der danach kommt: ' . json_encode([$v([$a]), $v([$b])]));
$k = $praxis(); $a = $neu(MI, '10:00'); $labor([MI => []]);
$tag2 = []; for ($i = 0, $x = DO14; $i < 40; $i++, $x = Zeit::plus($x, 1)) $tag2[$x] = [];
$labor([MI => []] + $tag2); check($v([$a]) === ['-'], 'nichts frei in vier Wochen: kein Vorschlag');
$labor([MI => []]); verbinden($dir, [['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => DO14, 'bis' => '2027-01-17']], [], $mehr); $k = $GLOBALS['kal_test_modul'] = modul($dir);
check($v([$a]) === ['Mo 18.01. 10:00'], 'geschlossene Tage ausgelassen');
check($verlegen([$a])['gut'] === 1 && $t($nach($a))['tag'] === '2027-01-18', 'verlegt auf den Vorschlag');

// ==== 3. Alle verlegen: Nachricht erst nach drei Minuten, jede einmal; ohne Weg auf die Telefonliste ============================
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE), $neu(MI, '10:40', EVA)]; $labor([MI => []]);
$m = $marke(); $w = $wahl($ids); $r = $tun(['aktion' => 'klaerung-alle', 'marke' => $m, 'von_tag' => MI, 'zeilen' => array_map(static fn(array $x): string => implode('.', $x), $w)]);
check($r === ['', '/?tag=' . MI] && array_map($stand, $ids) === array_fill(0, 4, 'verlegt') && Klaerung::kaesten($k) === [], json_encode($r));
$n = array_map($nach, $ids); check(array_map(static fn(int $i): string => Zeit::kurz($t($i)['tag']) . ' ' . Zeit::uhrVon((int)$t($i)['beginn']), $n) === ['Do 14.01. 10:00', 'Do 14.01. 10:10', 'Do 14.01. 10:20', 'Do 14.01. 10:40'], 'neue Zeiten');
$o = Klaerung::offen(); check(count($o) === 1 && $o[0]['zahl'] === 4 && $o[0]['wartet'] === 3 && $o[0]['anrufen'] === 1 && $o[0]['rest'] === 180, json_encode($o));
$r = $tun(['aktion' => 'klaerung-alle', 'marke' => $m, 'von_tag' => MI, 'zeilen' => array_map(static fn(array $x): string => implode('.', $x), $w)]);
check($r[0] === '' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 8 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 3 && count(Klaerung::offen()) === 1, 'zweiter Klick: dieselbe Antwort, nichts doppelt: ' . $r[0]);
$auf('2027-01-12', '09:02', 59); Absage::lauf($k); Nachricht::online($k); check($ausgang() === [] && is_file("$dir/daten/absagen.an"), 'nach 2:59 noch nichts im Ausgang');
$auf('2027-01-12', '09:03'); Nachricht::online($k); check($ausgang() === [], 'der Takt der Homepage fasst sie nicht an');
Absage::lauf($k); $a = $ausgang(); usort($a, static fn(array $x, array $y): int => [$x['art'], $x['an']] <=> [$y['art'], $y['an']]);
check(array_column($a, 'an') === [['eva@example.org'], '+491701234567', '+491707654321'], json_encode(array_column($a, 'an')));
check(($a[0]['betreff'] ?? '') === 'Ihr Termin ist jetzt am 14. Januar' && str_starts_with($a[0]['text'], "Guten Tag,\n\nIhr Termin ist jetzt am Donnerstag, 14. Januar um 10:40 Uhr. Der bisherige Termin am 13. Januar entfällt.") && !str_contains($a[0]['text'], 'Blutabnahme') && !str_contains($a[0]['text'], 'Eva') && str_contains($a[0]['text'], '030 23125100'), (string)json_encode($a[0], JSON_UNESCAPED_UNICODE));
check(str_contains($a[1]['text'], 'Ihr Termin ist jetzt am Donnerstag, 14. Januar um 10:10 Uhr.') && !str_contains($a[1]['text'], 'Mustermann'), $a[1]['text']);
Absage::lauf($k); $auf('2027-01-12', '09:04'); Absage::lauf($k); check(count($ausgang()) === 3 && is_file("$dir/daten/absagen.an"), 'jede genau einmal; der Dienst wartet auf das Ergebnis');
$ergebnis = static function (string $stand) use (&$k): void { foreach (Speicher::zeilen("SELECT job FROM nachrichten WHERE stand = 'wartet' AND job NOT IN ('', 'abgelegt')") as $n) { @unlink($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.json'); file_put_contents($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => $stand === 'fehler' ? 'abgelehnt' : ''])); } };
$ergebnis('gesendet'); Absage::lauf($k); check(!is_file("$dir/daten/absagen.an") && Telefonliste::zahlen()['offen'] === 1, 'alles hinaus: Der Dienst schläft');

// ==== 4. Telefonliste „Neue Zeit sagen“ =======================================================================================
$z = Telefonliste::zeilen($k, 'anrufen'); check(count($z) === 1 && $z[0]['sagen'] && $z[0]['grund'] === 'keine Handynummer' && $z[0]['t']['id'] === $ids[2] && $z[0]['neue'][0]['id'] === $n[2], json_encode(array_column($z, 'grund')));
$h = Hinweise::liste($k, ['kalender' => true, 'einstellen' => false], '/kalender'); $x = array_values(array_filter($h, static fn(array $y): bool => $y['titel'] === 'Bitte anrufen'))[0]['text'] ?? '';
check($x === 'Ein Patient weiß noch nichts von seiner neuen Zeit.' && !preg_match('/Beispielfrau|Ute|Muster/', (string)json_encode($h, JSON_UNESCAPED_UNICODE)), $x);
foreach (['kommt', 'kommtnicht', 'neu:' . uhr('2027-01-18', '10:00') . ':0'] as $was) scheitert(static fn() => $tun(['aktion' => 'tl-schritt', 'id' => (string)$z[0]['id'], 'fassung' => (string)$z[0]['fassung'], 'was' => $was, 'kennung' => $marke()]), InvalidArgumentException::class, "$was gibt es hier nicht");
// Noch einmal verlegt: Die Zeile bleibt und nennt die neue Zeit
$r = $tun(['aktion' => 'klaerung-verlegen', 'von_seite' => 'verlegen', 'seite' => 'telefonliste', 'marke' => $marke(), 'id' => (string)$n[2], 'fassung' => (string)$t($n[2])['fassung'], 'beginn' => (string)uhr('2027-01-15', '08:00')]);
$z = Telefonliste::zeilen($k, 'anrufen'); check($r === ['', '/telefonliste'] && count($z) === 1 && $z[0]['neue'][0]['tag'] === '2027-01-15' && Telefonliste::zahlen()['alle'] === 1, 'eine Zeile, neue Zeit');
$n2 = $z[0]['neue'][0]['id']; Termine::absagen($k, $n2, 'x'); check(Telefonliste::zahlen()['offen'] === 0, 'abgesagt: nichts mehr zu sagen'); Termine::zurueckholen($k, $n2, 'x'); check(Telefonliste::zahlen()['offen'] === 1, 'zurückgeholt: doch wieder');
$z = Telefonliste::zeilen($k, 'anrufen'); $tun(['aktion' => 'tl-schritt', 'id' => (string)$z[0]['id'], 'fassung' => (string)$z[0]['fassung'], 'was' => 'erreicht']); check(Telefonliste::zahlen()['offen'] === 0 && $stand($n2) === 'gebucht', 'gesagt');

// ==== 5. Rückgängig: bis drei Minuten alles, danach nur, wer es noch nicht weiß =====================================================
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE)]; $labor([MI => []]); $verlegen($ids);
$auf('2027-01-12', '09:02', 59); $r = $tun(['aktion' => 'klaerung-zurueck', 'was' => 'klaerung', 'nr' => (string)Klaerung::offen()[0]['nr'], 'von_tag' => MI]);
check($r[0] === 'Zurückgenommen. Es ging keine Nachricht hinaus.' && array_map($stand, $ids) === array_fill(0, 3, 'gebucht') && Telefonliste::zahlen()['alle'] === 0 && Speicher::zahl('SELECT COUNT(*) FROM ausfaelle') === 0 && Klaerung::offen() === [] && count(Klaerung::kaesten($k)[0]['zeilen']) === 3, json_encode($r));
$auf('2027-01-12', '09:10'); Absage::lauf($k); check($ausgang() === [] && !is_file("$dir/daten/absagen.an"), 'und es geht auch später nichts hinaus');
$verlegen($ids); $nr = Klaerung::offen()[0]['nr']; $auf('2027-01-12', '09:13'); check(Klaerung::offen() === [], 'nach drei Minuten kein Knopf mehr');
Absage::lauf($k); $r = Klaerung::zurueck($k, $nr, 'x'); check($r === '1 von 3 zurückgenommen. 2 bleiben: Die Patienten wissen es schon.' && $stand($ids[2]) === 'gebucht' && $stand($ids[0]) === 'verlegt', $r);
// Zwei Schritte nebeneinander: Jeder lässt sich für sich zurücknehmen
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10')]; $labor([MI => []]); $verlegen([$ids[0]]); $verlegen([$ids[1]]);
$o = Klaerung::offen(); check(count($o) === 2 && $o[0]['nr'] > $o[1]['nr'], 'zwei Schritte'); Klaerung::zurueck($k, $o[1]['nr'], 'x'); check($stand($ids[0]) === 'gebucht' && $stand($ids[1]) === 'verlegt' && count(Klaerung::offen()) === 1, 'nur der erste');
// Alte Zeit inzwischen vergeben
$labor(); $neu(MI, '10:10', UTE); $r = Klaerung::zurueck($k, Klaerung::offen()[0]['nr'], 'x'); check($r === '0 von 1 zurückgenommen. 1 bleibt: Die alte Zeit ist vergeben, oder der Termin wurde geändert.' && $stand($nach($ids[1])) === 'gebucht', $r);
check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND stand = 'wartet'", [$nach($ids[1])]) === 1, 'dann bleibt auch seine Nachricht');

// ==== 6. Vorschlag inzwischen weg, Termin geändert, zwei Plätze zugleich ================================================================
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE)]; $labor([MI => []]); $w = $wahl($ids);
$neu(DO14, '10:10', EVA); Speicher::tun('UPDATE termine SET fassung = fassung + 1 WHERE id = ?', [$ids[2]]);
$r = $tun(['aktion' => 'klaerung-alle', 'marke' => $marke(), 'seite' => 'klaeren', 'zeilen' => array_map(static fn(array $x): string => implode('.', $x), $w)]);
check($r === ['1 Termin verlegt. Bei 1 ist die Zeit inzwischen vergeben, bitte den neuen Vorschlag ansehen. 1 wurde inzwischen geändert und nicht verlegt.', '/klaeren', true] && $stand($ids[1]) === 'gebucht' && $stand($ids[2]) === 'gebucht', $r[0]);
check($v([$ids[1]]) !== ['Do 14.01. 10:10'] && $v([$ids[1]]) !== ['-'], 'neuer Vorschlag'); $x = [$ids[1] => [$w[$ids[1]][0], uhr(DO14, '10:10'), 0]];
$fehler = static function (callable $f): string { try { $f(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return 'ohne Fehler'; };
$r = $fehler(static fn() => $tun(['aktion' => 'klaerung-verlegen', 'marke' => $marke(), 'zeilen' => array_map(static fn(array $x): string => implode('.', $x), $x)])); check(str_starts_with($r, 'Diese Zeit ist inzwischen vergeben. Es wurde nichts verlegt') && count(Klaerung::offen()) === 1, 'steht als Fehler da, nicht als Erfolg: ' . $r);
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE), $neu(MI, '10:40', EVA)]; $labor([MI => []]); $w = $wahl($ids); $los = microtime(true) + 1.5; $p = []; Speicher::zuruecksetzen();
foreach ([1, 2] as $_) $p[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'lauf', $dir, (string)$los, $marke(), (string)json_encode($w)], [1 => ['pipe', 'w']], $rohr[]);
$aus = array_map(static fn(array $r): string => (string)stream_get_contents($r[1]), $rohr); array_map('proc_close', $p); sort($aus);
check(array_sum(array_map('intval', $aus)) === 4 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 8 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 4 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 3 && Speicher::zahl('SELECT COUNT(*) FROM telefonliste') === 1, 'zwei Plätze zugleich: jeder Termin einmal: ' . implode(' ', $aus));

// ==== 7. Versand: Weg erst beim Versenden, Fehlschlag auf die Telefonliste, Halt nach einer Sicherung ===================================
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $b = $neu(MI, '10:10'); $labor([MI => []]); $verlegen([$a, $b]); $db("UPDATE patienten SET handy = '' WHERE vorname = 'Lena'");
$auf('2027-01-12', '09:03'); Absage::lauf($k); check(count($ausgang()) === 1 && Telefonliste::zahlen()['offen'] === 1 && Telefonliste::zeilen($k, 'anrufen')[0]['grund'] === 'keine Handynummer', 'inzwischen keine Nummer mehr: anrufen');
$ergebnis('fehler'); Absage::lauf($k); check(Telefonliste::zahlen()['offen'] === 2 && Nachricht::gescheitert() === [] && in_array('SMS ging nicht hinaus', array_column(Telefonliste::zeilen($k, 'anrufen'), 'grund'), true), 'gescheiterte SMS: anrufen, nicht zweimal gemeldet');
Absage::lauf($k); check(!is_file("$dir/daten/absagen.an") && Telefonliste::zahlen()['offen'] === 2, 'nur eine Zeile je Patient');
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $verlegen([$a]); Termine::absagen($k, $nach($a), 'x'); $auf('2027-01-12', '09:04'); Absage::lauf($k); check($ausgang() === [], 'inzwischen abgesagt: keine Nachricht mit der neuen Zeit');
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $verlegen([$a]); Speicher::tun("UPDATE nachrichten SET job = 'abgelegt' WHERE klaerung = 1"); $auf('2027-01-12', '09:12'); Absage::lauf($k);
check($ausgang() === [] && Telefonliste::zeilen($k, 'anrufen')[0]['grund'] === 'Nicht sicher, ob die SMS ankam', 'Absturz beim Ablegen: nie zweimal, sondern anrufen');

// ==== 8. Absagen und „Patienten wählen selbst“ ==========================================================================================
$k = $praxis(); $ids = [$neu(MI, '10:00', LENA), $neu(MI, '10:10'), $neu(MI, '10:20', UTE)]; $labor([MI => []]);
scheitert(static fn() => $tun(['aktion' => 'klaerung-absagen', 'marke' => $marke(), 'ids' => implode(',', $ids)]), InvalidArgumentException::class, 'einzeln heißt einer');
$m = $marke(); $r = $tun(['aktion' => 'klaerung-absagen', 'marke' => $m, 'ids' => (string)$ids[0], 'von_tag' => MI]); check($r === ['', '/?tag=' . MI] && $stand($ids[0]) === 'abgesagt' && $stand($ids[1]) === 'gebucht', 'einer abgesagt');
$x = Ausfall::ruecks(); check(count($x) === 1 && $x[0]['einzeln'] && $x[0]['zahl'] === 1 && $x[0]['wartet'] === 1 && Ausfall::laufende() === [] && Ausfall::trifft(uhr(MI, '08:00'), uhr(MI, '12:00')) === [], 'keine Zeit gesperrt, eigener Knopf');
$r = $tun(['aktion' => 'klaerung-zurueck', 'was' => 'ausfall', 'nr' => (string)$x[0]['id'], 'von_tag' => MI]); check($stand($ids[0]) === 'gebucht' && str_contains($r[0], 'Es ging keine Nachricht hinaus.'), $r[0]);
scheitert(static fn() => $tun(['aktion' => 'klaerung-waehlen', 'marke' => $marke(), 'ids' => implode(',', $ids)]), InvalidArgumentException::class, 'ohne Homepage kein Link'); check(array_map($stand, $ids) === array_fill(0, 3, 'gebucht'), 'und niemand abgesagt');
$tun(['aktion' => 'klaerung-alle-absagen', 'marke' => $marke(), 'ids' => implode(',', $ids)]); check(array_map($stand, $ids) === array_fill(0, 3, 'abgesagt') && Telefonliste::zahlen()['offen'] === 1 && Telefonliste::zahlen()['sagen'] === 0, 'alle abgesagt, eine anrufen');
$auf('2027-01-12', '09:03'); Absage::lauf($k); check(count($ausgang()) === 2 && str_contains($ausgang()[0]['text'], 'entfällt leider'), 'zwei Absagen hinaus');
scheitert(static fn() => $tun(['aktion' => 'ausfall-rueck', 'id' => '999']), InvalidArgumentException::class, 'unbekannter Schritt');
// Mit Homepage: Akuttermine an einer Person, wer keine Nachricht bekommt, bleibt stehen
$k = $praxis(); Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Speicher::tun("UPDATE terminarten SET online = 1, verschieben = 1 WHERE kennung = 'akut'"); Speicher::setzen('verschieben', '1'); Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k);
$ids = [$neu(MI, '08:20', LENA, ['terminart' => 'akut']), $neu(MI, '08:30', MAX, ['terminart' => 'akut']), $neu(MI, '08:40', UTE, ['terminart' => 'akut'])];
verbinden($dir, [['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => MI, 'bis' => MI]], [], $mehr); $k = $GLOBALS['kal_test_modul'] = modul($dir);
$z = Klaerung::kaesten($k); check($z[0]['titel'] === 'Mittwoch 13. Januar: geschlossen (Praxisurlaub)' && str_ends_with($z[0]['satz'], ' liegen in der Schließung. Sie gelten weiter, bis Sie entscheiden.') && $z[0]['lassen'] === 'So lassen', json_encode($z[0], JSON_UNESCAPED_UNICODE));
$r = $tun(['aktion' => 'klaerung-waehlen', 'marke' => $marke(), 'ids' => implode(',', $ids)]); check($r[0] === '2 Patienten bekommen einen Link. 1 bleibt hier: keine Handynummer.' && array_map($stand, $ids) === ['abgesagt', 'abgesagt', 'gebucht'], $r[0]);
$auf('2027-01-12', '09:03'); Absage::lauf($k); check(count($ausgang()) === 2 && !array_filter($ausgang(), static fn(array $x): bool => !str_contains($x['text'], 'https://www.example.org/?pt#')), 'beide mit Link');

// ==== 9. So lassen: je Termin, bis es schlimmer wird oder der Grund wegfällt ==============================================================
$k = $praxis(); Ressourcen::speichern($P, ['spuren' => '2']); $labor([MI => [[480, 720, 2]]]); $a = $neu(MI, '10:00', LENA); $b = $neu(MI, '10:00'); $labor([MI => [[480, 720, 1]]]);
$z = Klaerung::kaesten($k); check(count($z) === 1 && array_column($z[0]['zeilen'], 'id') === [$b] && $z[0]['titel'] === 'Mittwoch 13. Januar: Am Arbeitsplatz Labor sind zu wenige eingeteilt' && $z[0]['satz'] === '1 Termin Blutabnahme passt nicht mehr zum Dienstplan. Er gilt weiter, bis Sie entscheiden.' && $z[0]['lassen'] === 'So lassen', json_encode($z, JSON_UNESCAPED_UNICODE));
$lassen = static fn(string ...$z): array => $tun(['aktion' => 'klaerung-lassen', 'marke' => $marke(), 'von_tag' => MI, 'zeilen' => $z]);
check(str_contains($fehler(static fn() => $lassen("$b.platz.2")), 'geändert') && count(Klaerung::kaesten($k)) === 1, 'inzwischen anders: noch einmal fragen');
$s = Klaerung::stand(); check($lassen("$b.platz.1")[0] === '' && Klaerung::kaesten($k) === [] && Klaerung::stand() !== $s, 'bleibt, und andere PCs laden neu');
$labor([MI => []]); check(array_column(Klaerung::kaesten($k)[0]['zeilen'], 'id') === [$a, $b], 'jetzt ist niemand mehr da: wieder fragen');
$lassen("$a.platz.2", "$b.platz.2"); check(Klaerung::kaesten($k) === [], 'beide bleiben'); Pflege::lauf($k); check(Speicher::zahl('SELECT COUNT(*) FROM klaeren_lassen') === 2, 'gilt weiter, solange der Grund besteht');
$o = Klaerung::offen(); check($o[0]['was'] === 'lassen' && $o[0]['zahl'] === 2, json_encode($o)); check(Klaerung::zurueck($k, $o[0]['nr'], 'x') === 'Zurückgenommen.' && count(Klaerung::kaesten($k)[0]['zeilen']) === 2 && (int)Speicher::zeile('SELECT grad FROM klaeren_lassen WHERE termin = ?', [$b])['grad'] === 1, 'zurück auf den Stand davor');
$lassen("$a.platz.2", "$b.platz.2"); $labor(); Ressourcen::speichern($P, ['spuren' => '2']); $labor([MI => [[480, 720, 2]]]); Pflege::lauf($k); check(Speicher::zahl('SELECT COUNT(*) FROM klaeren_lassen') === 0, 'Grund weg: vergessen'); $labor([MI => []]); check(count(Klaerung::kaesten($k)[0]['zeilen']) === 2, 'kommt er wieder, wird neu gefragt');
$verlegen([$a]); $n1 = $nach($a); Klaerung::lassen($k, $marke(), [[$b, 'platz', 2]], 'carla', 'x'); check($verlegen([$b])['gut'] === 0 && Klaerung::kaesten($k) === [], 'was so bleiben soll, wird nicht verlegt');

// ==== 10. Person fehlt, Terminzeiten geändert; Rechte; nichts vom Patienten außerhalb der verschlüsselten Felder ==============================
$k = $praxis(); Terminarten::zeitenSpeichern($k, 'akut', WOCHE); $a = $neu(MI, '08:30', LENA, ['terminart' => 'akut']); $b = $neu(DO14, '10:00', MAX, ['terminart' => 'akut']);
Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'login' => 'beispiel', 'spuren' => '1'], ['beispiel']); $weg = static function (string $art) use (&$dir): void { file_put_contents("$dir/personal/besetzung.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2027-04-14', 'mindest' => false, 'knapp' => [], 'weg' => ['beispiel' => [MI => $art]]])); };
$weg('ganz'); $z = Klaerung::kaesten($k); check($z[0]['titel'] === 'Mittwoch 13. Januar: Dr. Beispiel nicht da' && $z[0]['lassen'] === 'So lassen, Dr. Beispiel ist doch da' && str_contains($z[0]['satz'], 'liegt in dieser Zeit'), json_encode($z, JSON_UNESCAPED_UNICODE));
check($v([$a]) === ['Do 14.01. 10:05'], 'zur nächsten freien Zeit an einem Tag, an dem sie da ist: ' . json_encode($v([$a])));
unlink("$dir/personal/besetzung.json"); Terminarten::zeitenSpeichern($k, 'akut', ['mi' => '10-11', 'do' => '8-9'] + WOCHE); $z = Klaerung::kaesten($k); check(count($z) === 2 && $z[0]['titel'] === 'Mittwoch 13. Januar: Terminzeiten geändert' && $z[1]['tag'] === DO14, 'je Tag ein Kasten');
$verlegen([$a, $b]); $roh = json_encode([Speicher::zeilen('SELECT * FROM einstellungen'), Speicher::zeilen('SELECT * FROM klaeren_lassen'), Speicher::zeilen('SELECT * FROM ausfaelle'), Speicher::zeilen('SELECT termin, meldung, wer FROM nachrichten')], JSON_UNESCAPED_UNICODE);
// Zufällige Kennungen und verschlüsselte Werte vorher herausnehmen: Darin kann „4711“ von selbst vorkommen.
$ohneZufall = static fn(string $t): string => (string)preg_replace(['~v1:[A-Za-z0-9+/\\\\]{40,}=*~', '/(?<![0-9a-f])[0-9a-f]{32}(?![0-9a-f])/'], '', $t); $klar = '/Mustermann|Lena|4711|0170|\+49170/';
check($ohneZufall('"v1:' . str_repeat('4711Lena\\/', 9) . '==" "' . str_repeat('4711', 8) . '"') === '"" ""' && preg_match($klar, $ohneZufall('{"nummer":"4711"} ' . str_repeat('a', 32))) === 1, 'nur Zufälliges fällt weg');
check(is_string($roh) && !preg_match($klar, $ohneZufall($roh)), 'kein Patient im Klartext');
$mfa = modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']); foreach (['klaerung-alle', 'klaerung-waehlen', 'klaerung-alle-absagen'] as $x) scheitert(static fn() => Aktionen::tun($mfa, ['aktion' => $x, 'marke' => $marke()], 'carla', 'x'), InvalidArgumentException::class, "$x nur mit „Arzt fällt aus“");
scheitert(static fn() => Aktionen::tun($mfa, ['aktion' => 'klaerung-verlegen', 'marke' => $marke(), 'zeilen' => [1 => '1.1.0', 2 => '1.1.0']], 'carla', 'x'), InvalidArgumentException::class, 'mehrere nicht über den Knopf für einen');
scheitert(static fn() => $tun(['aktion' => 'klaerung-verlegen', 'marke' => 'x', 'zeilen' => [1 => '1.1.0']]), InvalidArgumentException::class, 'ohne gültige Marke nicht');
$auf('2027-01-12', '10:05'); Pflege::lauf($k); check(Speicher::zahl("SELECT COUNT(*) FROM einstellungen WHERE name LIKE 'klaerung_rueck.%'") === 0, 'alte Schritte aufgeräumt');
// Die Pflege löscht auch, was am verlegten Termin in der Telefonliste hing
$k = $praxis(); $a = $neu(MI, '10:00', UTE); $labor([MI => []]); $verlegen([$a]); $z = Telefonliste::zeilen($k, 'anrufen')[0]; Telefonliste::abhaken($k, $z['id'], $z['fassung'], 'erreicht', null, 'carla', 'x'); $auf('2027-02-20', '09:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Speicher::zahl('SELECT COUNT(*) FROM telefonliste') === 0 && Speicher::zahl('SELECT COUNT(*) FROM ausfaelle') === 0 && Speicher::zahl('SELECT COUNT(*) FROM personen') === 0, 'nach der Frist alles weg');
// ==== 11. Mehrere Schritte nacheinander: Rückgängig nimmt nur den letzten zurück ==========================================================
/** „Andere Zeit“ für einen schon verlegten Termin @return int neuer Termin */
$andere = static function (int $id, string $tag, string $uhr) use ($t, $tun, $marke, $nach): int { $tun(['aktion' => 'klaerung-verlegen', 'von_seite' => 'verlegen', 'seite' => 'telefonliste', 'marke' => $marke(), 'id' => (string)$id, 'fassung' => (string)$t($id)['fassung'], 'beginn' => (string)uhr($tag, $uhr)]); return $nach($id); };
$zurueck = static function () use (&$k): string { return Klaerung::zurueck($k, Klaerung::offen()[0]['nr'], 'x'); };
$liste = static function () use (&$k): array { return array_map(static fn(array $z): array => [$z['stand'], $z['neue'][0]['tag'] ?? ''], Telefonliste::zeilen($k, 'alle')); };
// Ohne Weg zweimal verlegt: Die erste Zeile steht nach dem Zurücknehmen wieder mit der ersten neuen Zeit da
$k = $praxis(); $a = $neu(MI, '10:00', UTE); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $auf('2027-01-12', '09:30'); $andere($b, '2027-01-18', '08:00'); check($liste() === [['offen', '2027-01-18']], json_encode($liste()));
$auf('2027-01-12', '09:31'); check($zurueck() === 'Zurückgenommen.' && $stand($b) === 'gebucht' && $liste() === [['offen', DO14]], 'der Patient muss die erste neue Zeit weiter erfahren: ' . json_encode($liste()));
// Ruft gerade jemand an oder wurde die zweite Zeit schon gesagt, bleibt sie
$c = $andere($b, '2027-01-18', '08:00'); $z = Telefonliste::zeilen($k, 'alle')[0]; Telefonliste::rufen($z['id'], 'berta', 'Berta'); check(str_starts_with($zurueck(), '0 von 1') && $stand($c) === 'gebucht', 'jemand ruft gerade an');
$k = $praxis(); $a = $neu(MI, '10:00', UTE); $labor([MI => []]); $verlegen([$a]); $c = $andere($nach($a), '2027-01-18', '08:00'); $z = Telefonliste::zeilen($k, 'alle')[0]; Telefonliste::abhaken($k, $z['id'], $z['fassung'], 'erreicht', null, 'carla', 'Carla'); check(str_starts_with($zurueck(), '0 von 1') && $stand($c) === 'gebucht', 'die zweite Zeit ist schon gesagt');
// SMS gescheitert, dann „Andere Zeit“ mit neuer SMS, dann zurück: wieder anrufen
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $auf('2027-01-12', '09:03'); Absage::lauf($k); $ergebnis('fehler'); Absage::lauf($k); check($liste() === [['offen', DO14]], 'gescheitert: anrufen');
$andere($b, '2027-01-18', '08:00'); check(Telefonliste::zahlen()['offen'] === 0 && Klaerung::offen()[0]['wartet'] === 1, 'die neue SMS wartet'); $r = $zurueck(); check($r === 'Zurückgenommen. Es ging keine Nachricht hinaus.' && $stand($b) === 'gebucht' && $liste() === [['offen', DO14]], $r . json_encode($liste()));
// Schon angerufen, noch einmal verlegt, zurück: Der Anruf von damals zählt weiter und hält nichts auf
$k = $praxis(); $a = $neu(MI, '10:00', UTE); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $z = Telefonliste::zeilen($k, 'alle')[0]; Telefonliste::abhaken($k, $z['id'], $z['fassung'], 'erreicht', null, 'carla', 'Carla'); $labor([MI => [], DO14 => []]);
$verlegen([$b]); check(Telefonliste::zahlen()['offen'] === 1, 'noch einmal anrufen'); check($zurueck() === 'Zurückgenommen.' && $stand($b) === 'gebucht' && $liste() === [['erreicht', DO14]], 'zurück: ' . json_encode($liste()));
// „So lassen“ und „Behalten“ am neuen Termin halten das Zurücknehmen nicht auf
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $nr = Klaerung::offen()[0]['nr']; $labor([MI => [], DO14 => []]); check(Klaerung::lassen($k, $marke(), [[$b, 'platz', 2]], 'carla', 'x') === 1, 'so lassen');
Speicher::tun("INSERT INTO ausfaelle(marke, ressource, von, bis, sperrt, weiter, wer, zeit, geaendert) VALUES('m', 0, 1, 2, 0, 'wir', 'x', 1, 1)"); Speicher::tun('INSERT INTO ausfall_termine(termin, ausfall, behalten) VALUES(?, 1, 1)', [$b]);
check(Klaerung::zurueck($k, $nr, 'x') === 'Zurückgenommen. Es ging keine Nachricht hinaus.' && $stand($a) === 'gebucht' && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'mit „So lassen“ und „Behalten“');

// ==== 12. Es entfällt immer die Zeit, die der Patient kennt ===============================================================================
$worte = static fn(): string => implode(' | ', array_map(static fn(array $x): string => ($x['betreff'] ?? '') . ' ' . $x['text'], $ausgang()));
foreach ([['LENA', LENA], ['EVA', EVA]] as [$wer, $p]) {
    $k = $praxis(); $a = $neu(MI, '10:00', $p); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); check(Klaerung::bekannt($b) === $a, 'die neue Zeit kennt er noch nicht'); $labor([MI => [], DO14 => []]);
    $tun(['aktion' => 'klaerung-absagen', 'marke' => $marke(), 'ids' => (string)$b]); $auf('2027-01-12', '09:03'); Absage::lauf($k);
    check(count($ausgang()) === 1 && str_contains($worte(), '13. Januar') && !str_contains($worte(), '14. Januar'), "$wer, bevor die Nachricht hinausging: " . $worte());
    // Hat er die neue Zeit bekommen, entfällt die
    $k = $praxis(); $a = $neu(MI, '10:00', $p); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $auf('2027-01-12', '09:03'); Absage::lauf($k); $ergebnis('gesendet'); Absage::lauf($k); check(Klaerung::bekannt($b) === $b, 'jetzt kennt er sie');
    $labor([MI => [], DO14 => []]); $tun(['aktion' => 'klaerung-absagen', 'marke' => $marke(), 'ids' => (string)$b]); $auf('2027-01-12', '09:07'); Absage::lauf($k); check(str_contains($worte(), '14. Januar') && !str_contains($worte(), '13. Januar'), "$wer, danach: " . $worte());
}
// Auch beim gewöhnlichen Absagen durch die Praxis und in der Telefonliste
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $tun(['aktion' => 'absagen', 'id' => (string)$b, 'fassung' => (string)$t($b)['fassung'], 'von' => 'praxis']); $auf('2027-01-12', '09:05'); Absage::lauf($k); check(str_contains($worte(), '13. Januar') && !str_contains($worte(), '14. Januar'), 'Absagen am Termin: ' . $worte());
$k = $praxis(); $a = $neu(MI, '10:00', UTE); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $labor([MI => [], DO14 => []]); $tun(['aktion' => 'klaerung-absagen', 'marke' => $marke(), 'ids' => (string)$b]);
$z = Telefonliste::zeilen($k, 'anrufen'); check(count($z) === 1 && $z[0]['t']['id'] === $b && $z[0]['t']['bekannt'] === ['tag' => MI, 'uhr' => '10:00'], 'am Telefon: ' . json_encode(array_map(static fn(array $x): array => $x['t']['bekannt'], $z)));
// Zurückgenommen: Dann kennt er seinen Termin wieder; zweimal verlegt: Die E-Mail nennt den, den er kennt
$k = $praxis(); $a = $neu(MI, '10:00', EVA); $labor([MI => []]); $verlegen([$a]); $b = $nach($a); $c = $andere($b, '2027-01-18', '08:00'); check(Klaerung::bekannt($c) === $a, 'zweimal verlegt'); $auf('2027-01-12', '09:04'); Absage::lauf($k); check(str_contains($worte(), 'ist jetzt am Montag, 18. Januar um 08:00 Uhr. Der bisherige Termin am 13. Januar entfällt.'), $worte());
$k = $praxis(); $a = $neu(MI, '10:00', LENA); $x = Termine::verlegen($k, $a, ['beginn' => uhr(MI, '10:10')], 'x')['id']; $labor([MI => []]); $verlegen([$x]); $zurueck(); check(Klaerung::bekannt($x) === $x, 'mit dem Patienten verlegt, und die zweite Verlegung zurückgenommen');

// ==== 13. Vorschläge: nie zwei Termine eines Patienten zugleich, Reihenfolge bleibt ===========================================================
$k = $praxis(); Terminarten::zeitenSpeichern($k, 'akut', WOCHE); $a = $neu(MI, '10:00'); $neu(DO14, '10:00', MAX, ['terminart' => 'akut']); $b = $neu(MI, '10:10', LENA); $labor([MI => []]);
$x = array_values(Klaerung::vorschlaege($k, [$a])); $ende = $x[0]['beginn'] + 600; check($x[0]['beginn'] >= uhr(DO14, '10:05') || $ende <= uhr(DO14, '10:00'), 'zur selben Zeit hat er schon einen Termin: ' . json_encode($v([$a])));
Ressourcen::speichern($P, ['spuren' => '2']); $labor([MI => [[480, 720, 2]]]); $k = $GLOBALS['kal_test_modul']; $c = $neu(MI, '10:10'); $labor([MI => [], DO14 => [[480, 720, 2]]]); $x = array_values(Klaerung::vorschlaege($k, [$a, $c]));
check(abs($x[0]['beginn'] - $x[1]['beginn']) >= 600, 'zwei Termine desselben Patienten: nacheinander: ' . json_encode($v([$a, $c])));

// ==== 14. Bald: Für eine Nachricht ist es zu spät, der Patient erfährt es trotzdem ============================================================
$k = $praxis(); $auf('2027-01-12', '10:00'); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $b = $andere($a, '2027-01-12', '11:00'); check(Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0 && Telefonliste::zeilen($k, 'anrufen')[0]['grund'] === 'zu knapp für eine Nachricht', 'in einer Stunde: anrufen');
$zurueck(); $andere($a, '2027-01-12', '11:10'); check(Klaerung::offen()[0]['wartet'] === 1 && Telefonliste::zahlen()['offen'] === 0, 'in 70 Minuten: Nachricht');
$auf('2027-01-12', '11:11'); Absage::lauf($k); check($ausgang() === [] && $liste() === [['offen', '2027-01-12']] && Telefonliste::zeilen($k, 'anrufen')[0]['grund'] === 'zu knapp für eine Nachricht', 'Dienst stand still, der Termin hat begonnen: anrufen statt schweigen');
$k = $praxis(); $auf('2027-01-12', '09:00'); $a = $neu(MI, '10:00', LENA); $labor([MI => []]); $andere($a, '2027-01-12', '11:00'); for ($i = 0; $i < 60; $i++) Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, job) VALUES(?, 'neu', 1, 'gesendet', ?, 'j')", [$a, uhr('2027-01-12', '10:10')]);
$auf('2027-01-12', '09:59'); Speicher::tun("UPDATE nachrichten SET zeit = ? WHERE job = 'j'", [Zeit::$jetzt]); Absage::lauf($k); check($ausgang() === [] && Telefonliste::zahlen()['offen'] === 0, 'Stunde voll, noch Zeit: warten'); $auf('2027-01-12', '10:01'); Absage::lauf($k); check(Telefonliste::zahlen()['offen'] === 1, 'Stunde voll, bald ist der Termin: anrufen');
echo "Kalender: „Termine klären“ in Ordnung.\n";
