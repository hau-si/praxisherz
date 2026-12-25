<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Arzt fällt aus“ mit allen Buchungswegen zugleich: 130 Termine aus Akuttermin, Blutabnahme „nur mit Terminlink“, Telefontermin und Reihen, während Erinnerungen und Terminlinks des Teams
// hinausgehen und online gebucht wird. Gezählt wird am nachgestellten Versand, nicht in der Datenbank. Danach die Einzelfälle: Reihe mit ausgefallenem Teil, Telefontermin beim ausgefallenen
// Arzt, Terminlink ohne verbleibende Zeiten, Rückgängig an jeder Stelle. Nur erfundene Daten; heute = Dienstag, 12.01.2027.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aktionen, Anliegen, Ausfall, Besetzung, Erinnerung, Frei, Mehrere, Nachricht, Oeffnung, Online, OnlineArten, Pflege, Ressourcen, Rueckgaengig, Speicher, Terminarten, Terminlink, Termine, Verschieben, Zeit};

// Das Verzeichnis steht fest: Sobald das Modul es liest, ist es in diesem Prozess nur noch lesbar. Patient i: 0–5 SMS, 6 E-Mail, 7 keine SMS, 8 nur Festnetz, 9 SMS
$pat = einrichten(); mkdir("$pat/patienten", 0770); Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$pat/patienten";
$patient = static fn(int $i): array => ['nummer' => (string)(1000 + $i), 'vorname' => 'Patient', 'nachname' => 'Muster' . chr(65 + intdiv($i, 26)) . chr(97 + $i % 26), 'geburtsdatum' => sprintf('19%02d-03-0%d', 30 + $i % 60, 1 + $i % 9)];
$sql = [];
for ($i = 0; $i < 230; $i++) {
    $p = $patient($i); $s = $i % 10;
    Verzeichnis::speichern(0, ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburt' => $p['geburtsdatum'], 'handy' => $s === 6 || $s === 8 ? '' : '0171 ' . (5000000 + $i), 'email' => $s === 6 ? "p$i@example.org" : '', 'tel' => $s === 8 ? ['030 555' . (1000 + $i)] : []], 'patient', 'x');
    $sql[] = $s === 6 ? "UPDATE patienten SET einw = 'ja' WHERE nummer = '{$p['nummer']}'" : ($s === 7 ? "UPDATE patienten SET einw_sms = 'nein' WHERE nummer = '{$p['nummer']}'" : "UPDATE patienten SET einw_erinnerung = 'ja' WHERE nummer = '{$p['nummer']}'");
}
$v = new PDO("sqlite:$pat/patienten/patienten.sqlite"); $v->beginTransaction(); foreach ($sql as $s) $v->exec($s); $v->commit(); $v = null; Verzeichnis::zuruecksetzen();

/** Frische Praxis am 05.01.2027: Dr. Beispiel (1) und Dr. Muster ($m), Akuttermin und Besprechung am Telefon für alle, Blutabnahme nur mit Terminlink */
$praxis = static function (array $ereignisse = []): PraxisherzModul {
    global $wp, $dir, $m, $blut, $ruf, $versand, $basisStunde;
    $dir = einrichten();
    foreach (['homepage', 'meldungen', 'austausch', 'personal'] as $o) mkdir("$dir/$o", 0770);
    PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Besetzung::$ordner = "$dir/personal";
    verbinden($dir, $ereignisse, [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    Zeit::$jetzt = uhr('2027-01-05', '09:00'); Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.19.0']; $versand = $basisStunde = [];
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    $tage = ['mo', 'di', 'mi', 'do', 'fr'];
    Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'muster']);
    $m = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'muster'], ['beispiel', 'muster']);
    Terminarten::zeitenSpeichern($k, 'akut', array_fill_keys($tage, '8-11')); Ressourcen::bedarfSpeichern($k, 'akut', ['1', (string)$m], []);
    Speicher::tun("UPDATE terminarten SET dauer = 5, takt = 5 WHERE kennung = 'akut'");
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '67', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
    $blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $blut, array_fill_keys($tage, '11-12')); Ressourcen::bedarfSpeichern($k, $blut, ['1', (string)$m], []);
    OnlineArten::speichern($k, $blut, ['online' => 'link', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
    $ruf = Terminarten::speichern($k, '', ['name' => 'Besprechung', 'dauer' => '10', 'anruf' => '1']); Terminarten::zeitenSpeichern($k, $ruf, array_fill_keys($tage, '11-12')); Ressourcen::bedarfSpeichern($k, $ruf, ['1'], []);
    OnlineArten::speichern($k, $ruf, ['online' => 'alle', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
    Speicher::setzen('verschieben', '1');
    Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '8', 'weg' => 'sms', 'arten' => ['akut', $blut, $ruf]]);
    for ($i = 0; $i < 3; $i++) { Online::schritt($k); bote(); }
    return $k;
};
$tun = static function (array $in) use (&$k): array { return Aktionen::tun($k, $in, 'carla', 'Carla Muster'); };
$neu = static function (string $art, string $tag, string $uhr, int $i, int $bei = 1) use (&$k, $patient): int { return Termine::vergeben($k, ['terminart' => $art, 'beginn' => uhr($tag, $uhr), 'bei' => (string)$bei, 'patient' => $patient($i), 'handy' => '', 'rueckruf' => $art === $GLOBALS['ruf'] ? '030 555' . (1000 + $i) : '', 'anlass' => 'Geheimes', 'schon' => 1, 'einschieben' => 1], 'Carla')['id']; };
/** Diese Termine gehören zusammen, wie nach „Wiederholen“ @param list<int> $ids */
$reihe = static function (array $ids): void { Speicher::tun("INSERT INTO verbund(wer, art) VALUES('Carla', 'reihe')"); $v = (int)Speicher::pdo()->lastInsertId(); foreach ($ids as $i => $id) Speicher::tun('UPDATE termine SET verbund = ?, verbund_nr = ? WHERE id = ?', [$v, $i + 1, $id]); };
/** Ausfall wie über die Seite, alle gezeigten Termine angekreuzt. @return int Nummer */
$aus = static function (array $q, array $mehr = []) use (&$k, $tun): int {
    $v = Ausfall::vorschau($k, $q); if ($v['fehler'] !== '' || $v['wer'] === null || $v['schon']) throw new InvalidArgumentException('Vorschau: ' . $v['fehler']); $ids = array_map('strval', array_column($v['termine'], 'id'));
    $tun($mehr + ['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => (string)$v['wer'], 'laenger' => (string)$v['laenger'], 'sperren' => '1', 'weiter' => 'link', 'gezeigt' => implode(',', $ids), 'ids' => $ids]);
    return (int)Speicher::zeile('SELECT MAX(id) AS m FROM ausfaelle')['m'];
};
/** Versand der Basis, eine Minute: höchstens 60 SMS je voller Stunde, was 30 Minuten liegt, wird weggeworfen */
$basis = static function () use (&$k): void {
    global $dir, $versand, $basisStunde;
    foreach (glob("$dir/ausgang/*.json") ?: [] as $f) {
        $a = json_decode((string)file_get_contents($f), true); $job = basename($f, '.json'); $sms = $a['art'] === 'sms';
        if (!isset($versand[$job])) {
            $versand[$job] = ['art' => $a['art'], 'an' => is_array($a['an']) ? $a['an'][0] : $a['an'], 'text' => $a['text'], 'ab' => Zeit::$jetzt, 'stand' => 'wartet', 'was' => preg_match('/entf(ä|a)ll/u', $a['text']) ? 'absage' : (str_contains($a['text'], 'erinner') || str_contains($a['text'], 'Erinner') ? 'erinnerung' : 'sonst')];
            // Der Terminlink führt nie auf eine Seite ohne Zeiten
            if (preg_match('/\?pb#([A-Za-z0-9_-]{22})/', $a['text'], $x)) { $l = Terminlink::zumCode($x[1]); check($l !== null && $l['stand'] === 'offen' && Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'angeboten' AND tag >= ? AND bis > CAST(? AS INTEGER)", [$l['terminart'], $l['ab'], Zeit::$jetzt]) > 0, 'Terminlink ohne eine einzige Zeit verschickt: ' . $a['text']); }
        }
        $h = $a['art'] . intdiv(Zeit::$jetzt, 3600);
        if (($basisStunde[$h] ?? 0) >= ($sms ? 60 : 120)) { check(Zeit::$jetzt - $versand[$job]['ab'] < 1800, 'Die Basis wirft eine Nachricht weg'); continue; }
        $basisStunde[$h] = ($basisStunde[$h] ?? 0) + 1; $versand[$job]['stand'] = 'gesendet';
        file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => 'gesendet', 'meldung' => ''])); unlink($f);
    }
};
$niemandVergessen = static function (string $was): void {
    $z = Speicher::zeilen("SELECT x.termin FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN nachrichten n ON n.id = x.nachricht WHERE x.behalten = 0 AND x.neu IS NULL AND t.stand = 'abgesagt' AND x.zeile IS NULL AND COALESCE(n.stand, '') NOT IN ('wartet', 'gesendet')");
    check($z === [], "$was: weder Nachricht noch Zeile " . json_encode($z));
};
/** Was nach jeder Minute gelten muss */
$pruefen = static function (string $wann) use ($niemandVergessen): void {
    global $versand;
    $letzte = array_filter($versand, static fn(array $v): bool => $v['art'] === 'sms' && $v['ab'] > Zeit::$jetzt - 3600);
    check(count($letzte) <= 60, "$wann: " . count($letzte) . ' SMS in 60 Minuten');
    check(($n = count(array_filter($letzte, static fn(array $v): bool => $v['was'] !== 'sonst'))) <= 50, "$wann: $n Absagen und Erinnerungen in 60 Minuten");
    $je = array_count_values(array_column(array_filter($versand, static fn(array $v): bool => $v['was'] === 'absage'), 'an'));
    check(!$je || max($je) === 1, "$wann: zwei Absagen an einen Patienten " . json_encode(array_filter($je, static fn(int $n): bool => $n > 1)));
    $niemandVergessen($wann);
    $z = Speicher::zeilen("SELECT t.id FROM termine t JOIN zellen z ON z.termin = t.id WHERE t.stand = 'abgesagt'"); check($z === [], "$wann: Ein abgesagter Termin belegt noch Zeit");
};
/** Der Patient wählt hinter seinem Terminlink die früheste ($letzte = die späteste) Zeit, die noch dort steht. @return int Nummer des Termins, 0 = der Link gilt dort nicht mehr oder nichts ist frei */
$waehlt = static function (string $code, bool $letzte = false) use (&$k): int {
    global $wp;
    $s = soll(); $w = array_values(array_filter($s['links'] ?? [], static fn(array $l): bool => $l['h'] === Terminlink::hash($code)))[0] ?? null; if (!$w) return 0;
    $z = array_values(array_filter(array_column($s['arten'], 'angebot', 'nr')[$w['nr']] ?? [], static fn(array $x): bool => $x['beginn'] >= $w['ab'] && isset($wp['angebot'][$x['platz']]))); $z = $z[$letzte ? count($z) - 1 : 0] ?? null; if (!$z) return 0;
    unset($wp['angebot'][$z['platz']]); $b = bin2hex(random_bytes(16)); $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'buchung', 'buchung' => $b, 'platz' => $z['platz'], 'link' => $code]); melden(); Online::schritt($k);
    return (int)(Speicher::zeile('SELECT id FROM termine WHERE kennung = ?', [$b])['id'] ?? 0);
};
/** So viele Sekunden vergehen; Homepage, Online-Dienst, Absage-Dienst und Versand arbeiten */
$weiter = static function (int $s) use (&$k, $basis): int { Zeit::$jetzt += $s; bote(); Online::schritt($k); $n = Absage::lauf($k); $basis(); return $n; };

if (!in_array(getenv('NUR'), ['einzeln', 'zufall'], true)) {
// ==== 130 Absagen, dazu alles andere ==========================================================================================================
$log = tempnam(sys_get_temp_dir(), 'kal'); ini_set('error_log', $log); register_shutdown_function(static fn(): bool => @unlink($log));
mt_srand((int)(getenv('SAMEN') ?: 7)); $k = $praxis(); $uhrzeit = static fn(int $min): string => sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
$tage = ['2027-01-12', '2027-01-13', '2027-01-14']; $p = 0;
for ($i = 0; $i < 72; $i++) $neu('akut', $tage[$i % 3], $uhrzeit(480 + intdiv($i, 3) * 5), $p++);                         // 72 Akuttermine
for ($i = 0; $i < 28; $i++) $neu($blut, $tage[$i % 3], $uhrzeit(660 + intdiv($i, 3) % 6 * 10), $p++);                     // 28 Blutabnahmen
for ($i = 0; $i < 12; $i++) $neu($ruf, $tage[$i % 3], $uhrzeit(660 + intdiv($i, 3) * 10), $p++);                         // 12 Telefontermine
for ($i = 0; $i < 9; $i++, $p++) $reihe([$neu('akut', $tage[0], $uhrzeit(600 + $i * 5), $p), $neu('akut', $tage[2], $uhrzeit(600 + $i * 5), $p), $neu('akut', '2027-01-21', $uhrzeit(600 + $i * 5), $p)]);      // 9 Reihen, je zwei Teile fallen aus
$verschont = array_map(static fn(int $i): int => $neu('akut', $tage[1], $uhrzeit(480 + $i * 5), $p + $i, $m), range(0, 29)); $p += 30;
Zeit::$jetzt = uhr('2027-01-12', '07:20'); for ($i = 0; $i < 3; $i++) { Zeit::$jetzt += 60; Online::schritt($k); bote(); }
$team = []; for ($i = 0; $i < 20; $i++, $p++) if ($p % 10 < 6) $team[] = Terminlink::anlegen($k, ['terminart' => $blut, 'patient' => $patient($p), 'handy' => '0171 ' . (5000000 + $p), 'handy_von' => 'verzeichnis', 'quelle' => 'team'], 'Carla');
check(count($team) === 12, 'zwölf Terminlinks des Teams warten: ' . count($team));
Zeit::$jetzt = uhr('2027-01-12', '07:30'); $ausfall = $aus(['wann' => 'eigen', 'von_tag' => '2027-01-12', 'bis_tag' => '2027-01-14', 'wer' => '1']);
check(($n = Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine')) === 130, "130 Absagen: $n");
check(Speicher::zahl("SELECT COUNT(*) FROM terminlinks WHERE quelle = 'absage'") > 10, 'auch Terminlinks in den Absagen');
$benutzt = []; $gewaehlt = 0;
for ($min = 1; $min <= 240; $min++) {
    Zeit::$jetzt = uhr('2027-01-12', '07:30') + $min * 60;
    if ($min % 5 === 0) Erinnerung::lauf($k);
    if ($min % 60 === 0) Pflege::lauf($k);
    if (is_file(Absage::marke())) Absage::lauf($k);
    foreach ($versand as $job => $x) if ($x['stand'] === 'gesendet' && !isset($benutzt[$job]) && mt_rand(1, 3) === 1) {
        $benutzt[$job] = 1;
        if (preg_match('/\?pb#([A-Za-z0-9_-]{22})/', $x['text'], $c)) $gewaehlt += $waehlt($c[1]) > 0 ? 1 : 0;
        elseif ($x['was'] === 'absage' && preg_match('/\?pt#([A-Za-z0-9_-]{22})/', $x['text'], $c) && $wp['angebot']) {
            $z = array_values(array_filter(soll()['angebot'], static fn(array $a): bool => isset($wp['angebot'][$a['platz']])))[0] ?? null; if (!$z) continue;
            $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $c[1], 'von' => 0]); melden();
        }
    }
    if ($min % 6 === 0 && ($a = soll()['angebot'])) { $z = $a[array_rand($a)]; if (isset($wp['angebot'][$z['platz']])) { $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['buchung' => $b, 'platz' => $z['platz'], 'nachname' => 'Neu' . chr(97 + $min % 26), 'handy' => '+49172' . (1000000 + $min)] + PATIENT); melden(); } }
    Online::schritt($k); bote(); $basis(); $pruefen("Minute $min");
}
check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet'") === 0, 'mittags wartet keine Absage mehr');
for (; $min <= 480; $min += 5) { Zeit::$jetzt = uhr('2027-01-12', '07:30') + $min * 60; Erinnerung::lauf($k); Online::schritt($k); bote(); $basis(); $pruefen("Minute $min"); }      // am Nachmittag holen die Erinnerungen auf
check(($n = count(array_filter($versand, static fn(array $v): bool => $v['was'] === 'erinnerung'))) === 21, "alle Erinnerungen für morgen gingen hinaus: $n");
check(Speicher::zahl("SELECT COUNT(*) FROM terminlinks WHERE quelle = 'team' AND sms = 'gesendet'") === 12, 'und die zwölf Terminlinks des Teams');
if (!getenv('SAMEN')) check($gewaehlt > 5, "über den Terminlink neu gewählt: $gewaehlt");
check(Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Verweise');
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = '2027-01-21' AND stand = 'gebucht' AND verbund > 0") === 9, 'der dritte Teil der Reihen steht noch');
// Datenschutz: Was offen liegt oder mitgeschrieben wird, sagt nichts über Patienten: soll.json, Protokoll, Adressen in Nachrichten, Datenbank
$offenes = ['soll.json' => (string)file_get_contents("$dir/homepage/soll.json"), 'Protokoll' => (string)file_get_contents($log), 'Marken' => implode(' ', scandir("$dir/daten")) . implode(' ', scandir("$dir/homepage")), 'Einstellungen' => (string)json_encode(Speicher::zeilen('SELECT name, wert FROM einstellungen'), JSON_UNESCAPED_UNICODE),
    'Datenbank' => (string)json_encode(array_map(static fn(string $t): array => Speicher::zeilen("SELECT * FROM $t"), ['ausfaelle', 'ausfall_termine', 'telefonliste', 'nachrichten', 'terminlinks', 'termine', 'klaeren', 'online', 'online_eingang', 'verlauf', 'erinnerungen']), JSON_UNESCAPED_UNICODE)];
$codes = []; foreach ($versand as $x) { if (preg_match('/\?p[bt]#([A-Za-z0-9_-]{22})/', $x['text'], $c)) $codes[] = $c[1]; check(!preg_match('/Muster[A-Z]|\bNeu[a-z]\b(?! Zeit)|Geheimes|Blutabnahme|Besprechung/', $x['text']), 'Nachricht: ' . $x['text']); check(!preg_match('~https?://(?!www\.example\.org/\?p[bt]#[A-Za-z0-9_-]{22,27}(\s|$))~', $x['text']), 'Adresse: ' . $x['text']); }
check(count($codes) > 80, 'Codes: ' . count($codes));
foreach ($offenes as $wo => $text) foreach ([...$codes, 'MusterA', 'MusterB', 'MusterE', 'Geheimes', 'Husten seit', '5000001', '171500', '1721000', '"1970-04-01"', '555100'] as $x) check(!str_contains($text, $x), "$wo enthält $x");
check($offenes['Protokoll'] === '' && !str_contains($offenes['soll.json'], 'Blutabnahme'), 'nichts im Protokoll, die Terminart „nur mit Terminlink“ steht nicht öffentlich: ' . mb_substr($offenes['Protokoll'], 0, 200));
foreach ($verschont as $id) check(Termine::eins($k, $id)['stand'] === 'gebucht', 'Dr. Muster ist da');
if (getenv('SAMEN')) exit(0);
}

$sms = static function (): array { global $versand; return array_values(array_map(static fn(array $v): string => $v['text'], array_filter($versand, static fn(array $v): bool => $v['art'] === 'sms'))); };
$grund = static fn(int $t): string => (string)(Speicher::zeile('SELECT l.grund FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ?', [$t])['grund'] ?? '');
$links = static fn(): array => array_column(Speicher::zeilen('SELECT stand FROM terminlinks ORDER BY id'), 'stand');

if (getenv('NUR') !== 'zufall') {
// ==== Eine Reihe, ein Teil fällt aus: Die anderen Termine bleiben, der Patient wählt für den einen neu ============================================
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$r = [$neu('akut', '2027-01-14', '10:00', 1), $neu('akut', '2027-01-21', '10:00', 1), $neu('akut', '2027-01-28', '10:00', 1)]; $reihe($r);
$id = $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(181);
check(count($sms()) === 1 && preg_match('~^Ihr Termin am (?:Donnerstag, )?14\. Januar um 10:00 Uhr entfällt leider\. Neue Zeit wählen: https://www\.example\.org/\?pt#([A-Za-z0-9_-]{22})[A-Za-z0-9_-]{4}n ~u', preg_replace('/^Guten Tag, /', '', $sms()[0]), $c) === 1, json_encode($sms(), JSON_UNESCAPED_UNICODE));
check(array_column(Mehrere::alle((int)Termine::eins($k, $r[1])['verbund']), 'id') === [$r[1], $r[2]], 'die anderen beiden stehen');
$z = soll()['angebot'][0]; $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $c[1], 'von' => 0]); melden(); $weiter(20);
$n = (int)(Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$r[0]])['neu'] ?? 0);
check($n > 0 && Termine::eins($k, $n)['stand'] === 'gebucht' && Termine::eins($k, $n)['patient'] === Termine::eins($k, $r[1])['patient'], 'neuer Termin für den ausgefallenen Teil');
check(Termine::eins($k, $r[1])['stand'] === 'gebucht' && Termine::eins($k, $r[2])['stand'] === 'gebucht', 'an den anderen ändert sich nichts');
check(array_column(Mehrere::alle((int)Termine::eins($k, $r[1])['verbund']), 'id') === [$n, $r[1], $r[2]], 'er gehört wieder dazu');
check(Speicher::zeilen('SELECT grund FROM klaeren') === [], 'die übrigen der Reihe sind kein „hat schon einen Termin“: ' . json_encode(Speicher::zeilen('SELECT grund, termin FROM klaeren')));
$niemandVergessen('Reihe');
// Bekam er nach der Absage am Telefon schon einen anderen, sieht das Team nach
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$a = $neu('akut', '2027-01-14', '10:00', 1); $neu($ruf, '2027-01-19', '11:00', 1); $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(181); preg_match('~/\?pt#([A-Za-z0-9_-]{22})~', $sms()[0], $c);
$waehltNeu = static function (string $code) use (&$k, $weiter): void { global $wp; $z = soll()['angebot'][0]; $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $code, 'von' => 0]); melden(); $weiter(20); };
$neu($ruf, '2027-01-20', '11:00', 1); $waehltNeu($c[1]); check(array_column(Speicher::zeilen('SELECT grund FROM klaeren'), 'grund') === ['doppelt'], 'nach der Absage vergeben: „hat schon einen Termin“');

// ==== Zweiter Termin danach: Der erste („nur mit Terminlink“) fällt aus, der Patient wählt neu – oder das Team vergibt am Telefon =====================
$folge = static function (int $i) use (&$k, $neu, $reihe): array {
    global $blut, $ruf;
    $r = [$neu($blut, '2027-01-14', '11:00', $i), $neu($ruf, '2027-01-19', '11:00', $i)]; $reihe($r); $v = Termine::eins($k, $r[0])['verbund'];
    Speicher::tun("UPDATE verbund SET art = 'folge' WHERE id = ?", [$v]); Speicher::tun("INSERT INTO verbund_schritte(verbund, nr, mindestens, einheit) VALUES(?, 2, 3, 'werktage')", [$v]);
    return $r;
};
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$r = $folge(1); check(Mehrere::hinweise($r[1]) === [], 'drei Werktage Abstand'); $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '0']); for ($i = 0; $i < 10; $i++) $weiter(20);
check(count($sms()) === 1 && preg_match('~/\?pb#([A-Za-z0-9_-]{22}) ~', $sms()[0], $c) === 1, 'Terminlink in der Absage: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$n = $waehlt($c[1], true); check($n > 0 && array_column(Mehrere::alle((int)Termine::eins($k, $r[1])['verbund']), 'id') === [$r[1], $n], 'er nimmt den Platz des ausgefallenen ein');
check(array_column(Speicher::zeilen('SELECT grund FROM klaeren'), 'grund') === (Mehrere::hinweise($n) ? ['abstand'] : []) && Mehrere::hinweise($n) !== [], 'der Abstand passt nicht mehr, das Team sieht es: ' . json_encode([Termine::eins($k, $n)['tag'], Speicher::zeilen('SELECT grund FROM klaeren')]));
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$r = $folge(8); $v = Termine::eins($k, $r[0])['verbund']; $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $z = (array)Speicher::zeile("SELECT id, fassung FROM telefonliste WHERE stand = 'offen'");
$tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$z['fassung'], 'was' => 'neu:' . uhr('2027-01-15', '11:00') . ':0', 'kennung' => bin2hex(random_bytes(16)), 'notiz' => '']);
$n = (int)Speicher::zeile('SELECT neu FROM ausfall_termine')['neu']; check($n > 0 && array_column(Mehrere::alle($v), 'id') === [$n, $r[1]] && count(Mehrere::hinweise($n)) === 1, 'am Telefon vergeben: gehört wieder dazu');
$tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]);
check(Termine::eins($k, $r[0])['verbund'] === $v && Termine::eins($k, $n)['verbund'] === 0 && array_column(Mehrere::alle($v), 'id') === [$r[1]], 'zurückgenommen: der Platz gehört wieder dem ausgefallenen');
$z = (array)Speicher::zeile("SELECT id, fassung FROM telefonliste WHERE stand = 'offen'"); check($z !== [], 'und die Zeile steht wieder da');

// ==== Ein Patient, zwei Termine, die Nummer steht nur am zweiten: eine Nachricht für beide, nicht SMS und E-Mail ==========================================
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
foreach ([6, 8] as $i) { $x[$i] = $neu('akut', '2027-01-14', '09:00', $i); Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '09:30'), 'bei' => '1', 'patient' => $patient($i), 'handy' => '0172 77' . (10000 + $i), 'schon' => 1, 'einschieben' => 1], 'Carla'); }
$v = Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); check(array_unique(array_column(array_column($v['termine'], 'weg'), 'weg')) === ['sms'], 'die Vorschau sagt es auch so: ' . json_encode(array_column($v['termine'], 'weg')));
$aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(181);
check(count($versand) === 2 && count($sms()) === 2 && str_contains($sms()[0], '09:00 Uhr und am 14. Januar um 09:30 Uhr entfallen leider.') && Speicher::zahl('SELECT COUNT(*) FROM telefonliste') === 0, json_encode([$sms(), count($versand)], JSON_UNESCAPED_UNICODE)); $niemandVergessen('eine Nachricht');

// ==== Telefontermin beim ausgefallenen Arzt ===================================================================================================
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$a = $neu($ruf, '2027-01-14', '11:00', 1); $o = $neu($ruf, '2027-01-14', '11:10', 8);                                              // Nr. 8 hat nur Festnetz
$nr = (int)Terminarten::eine($ruf)['nr']; $amTag = static fn(string $tag): array => array_values(array_filter(zeitenVon($nr), static fn(string $x): bool => str_starts_with($x, $tag)));
check($amTag('2027-01-14') !== [], 'vorher stehen dort Telefontermine: ' . json_encode(zeitenVon($nr)));
$id = $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(181);
check(count($sms()) === 1 && str_contains($sms()[0], 'nser Anruf am 14. Januar ab 11:00 Uhr entfällt leider. Neue Zeit wählen: https://www.example.org/?pt#') && $grund($o) === 'keine Handynummer', json_encode([$sms(), $grund($o)], JSON_UNESCAPED_UNICODE));
check($amTag('2027-01-14') === [] && $amTag('2027-01-15') !== [], 'an dem Tag ruft niemand an, am nächsten schon: ' . json_encode(zeitenVon($nr)));
check(array_filter(Frei::tag($ruf, '2027-01-14', Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']) === [], 'auch das Team vergibt dort keinen Telefontermin');
check(array_filter(Frei::tag('akut', '2027-01-14', Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']) !== [], 'der Akuttermin läuft bei Dr. Muster weiter');
$niemandVergessen('Telefontermin');

// ==== Terminlink, dessen freie Zeiten alle ausfallen ==============================================================================================
$teamLink = static function (int $i) use (&$k, $patient): int { return Terminlink::anlegen($k, ['terminart' => $GLOBALS['blut'], 'patient' => $patient($i), 'handy' => '0171 ' . (5000000 + $i), 'handy_von' => 'verzeichnis', 'quelle' => 'team'], 'Carla'); };
$alles = ['wann' => 'eigen', 'von_tag' => '2027-01-12', 'bis_tag' => '2027-02-12', 'wer' => '0'];
// a) Der Link des Teams ist bestätigt, die SMS wartet noch: Sie geht nicht hinaus, und das Team erfährt es
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$l = $teamLink(1); Online::schritt($k); bote(); Zeit::$jetzt += 5; Online::schritt($k); check($links() === ['offen'] && $sms() === [], 'bestätigt, noch nicht verschickt: ' . json_encode($links()));
$aus($alles); for ($i = 0; $i < 60; $i++) $weiter(60);
check($sms() === [] && $links() === ['fehler'] && count(Terminlink::vergeblich()) === 1 && str_contains(Terminlink::vergeblich()[0]['meldung'], 'keine passende Zeit frei. Es ging keine SMS hinaus.'), json_encode([$sms(), $links(), array_column(Terminlink::vergeblich(), 'meldung')], JSON_UNESCAPED_UNICODE));
// b) Die Absage mit Terminlink wartet ihre drei Minuten, da fällt alles aus: Sie geht pünktlich hinaus, aber ohne Link
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$a = $neu($blut, '2027-01-14', '11:00', 1); $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(20); $weiter(20); check($links() === ['offen'], 'bestätigt: ' . json_encode($links()));
$aus($alles); $weiter(20); $weiter(150);
check(count($sms()) === 1 && str_contains($sms()[0], 'entfällt leider. Bitte rufen Sie uns an.') && $links() === ['zurueck'], json_encode([$sms(), $links()], JSON_UNESCAPED_UNICODE)); $niemandVergessen('alles fällt aus');
// c) Der Link ist schon hinaus: Er gilt weiter. Dort steht keine Zeit, und sobald wieder welche da sind, kann der Patient wählen
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$teamLink(1); for ($i = 0; $i < 4; $i++) $weiter(20); check(count($sms()) === 1 && preg_match('/\?pb#([A-Za-z0-9_-]{22})/', $sms()[0], $c) === 1, 'der Link ist hinaus: ' . json_encode($sms()));
$id = $aus($alles); $weiter(20); $weiter(20); check($links() === ['offen'] && $waehlt($c[1]) === 0 && zeitenVon((int)Terminarten::eine($blut)['nr']) === [], 'nichts zu wählen');
$tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]); for ($i = 0; $i < 11; $i++) $weiter(60); check($waehlt($c[1]) > 0 && $links() === ['gebucht'], 'danach geht der Link wieder: ' . json_encode($links()));

// d) Die Praxis sagt ab, und noch bevor die SMS mit dem neuen Terminlink hinausgeht, wählt der Patient über den Link seiner Bestätigung neu: Dann gilt auch der Terminlink nicht mehr
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
$teamLink(1); for ($i = 0; $i < 4; $i++) $weiter(20); preg_match('/\\?pb#([A-Za-z0-9_-]{22})/', $sms()[0], $c); $t = $waehlt($c[1]); for ($i = 0; $i < 8; $i++) $weiter(30);
check($t > 0 && preg_match('/\\?pt#([A-Za-z0-9_-]{22})/', $sms()[1] ?? '', $c) === 1, 'Bestätigung mit Link: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$tun(['aktion' => 'absagen', 'id' => (string)$t, 'von' => 'praxis']); $weiter(20); $weiter(20); check($links() === ['gebucht', 'offen'], json_encode($links()));
$z = array_values(array_filter($wp['angebot'], static fn(array $a): bool => (Speicher::zeile('SELECT terminart FROM online WHERE platz = ?', [$a['platz']])['terminart'] ?? '') === $blut))[0];
$b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $c[1], 'von' => 0]); melden(); for ($i = 0; $i < 12; $i++) $weiter(30);
check($links() === ['gebucht', 'erledigt'] && count($sms()) === 3 && str_contains($sms()[2], 'Ihr Termin ist am'), json_encode([$links(), $sms()], JSON_UNESCAPED_UNICODE)); $niemandVergessen('schneller als die SMS');

// ==== Alles zusammen an: Telefontermin „für alle“ mit Höchstzahl, Luft, Unterbesetzung, Zeiten nach dem Urlaub, Erinnerung, Verschieben – und dann fällt der Arzt aus ================
$k = $praxis([['id' => 'u1', 'art' => 'urlaub', 'von' => '2027-01-18', 'bis' => '2027-01-22', 'titel' => 'Praxisurlaub']]); $paket = Oeffnung::paket($k); $nr = (int)Terminarten::eine($ruf)['nr'];
Terminarten::zeitenSpeichern($k, $ruf, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '10-12')); Speicher::tun('UPDATE terminarten SET luft = 4, max_tag = 6 WHERE kennung = ?', [$ruf]); Besetzung::speichern($ruf, '50');
PraxisherzKalender\Zeitplaene::speichern($k, $ruf, 'nach_urlaub', ['wochen' => 1, 'zeit' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '9-12')], 'Carla');
$o = PraxisherzKalender\T2medSperre::offen($paket); PraxisherzKalender\T2medSperre::bestaetigenPosten(array_map(static fn(array $p): string => $p['kennung'] . ':' . $p['pruef'], $o), 'Dr. Beispiel', $paket);
Verschieben::regeln($ruf, ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '60', 'warn' => '0', 'warn_text' => '']); Besetzung::setzen('2027-01-15', 'knapp', 'Carla');
Zeit::$jetzt = uhr('2027-01-11', '07:30'); $runden = static function (int $n) use (&$k, $basis): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); Absage::lauf($k); Erinnerung::lauf($k); $basis(); } bote(); }; $runden(4);
$regeln = static function (string $wann) use (&$k, $nr, $paket): array {
    global $ruf; $o = [];
    foreach (zeitenVon($nr) as $x) $o[substr($x, 0, 10)][] = substr($x, 11);
    foreach ($o as $tag => $uhren) {
        $frei = array_column(Frei::tag($ruf, $tag, $paket)['plaetze'], null, 'uhr'); $vergeben = Speicher::zahl("SELECT COUNT(*) FROM termine WHERE terminart = ? AND tag = ? AND stand = 'gebucht'", [$ruf, $tag]);
        check(count($uhren) + $vergeben <= 6, "$wann, $tag: mehr als sechs"); check($tag < '2027-01-18' || $tag > '2027-01-22', "$wann, $tag: im Urlaub"); check(count($uhren) === count(array_unique($uhren)), "$wann, $tag: zweimal dieselbe Zeit");
        foreach ($uhren as $u) check(isset($frei[$u]) && !$frei[$u]['luft'] && !$frei[$u]['knapp'] && !$frei[$u]['sperre'], "$wann, $tag $u: " . json_encode($frei[$u] ?? null));
    }
    return $o;
};
$o = $regeln('am Anfang'); check(count($o['2027-01-14'] ?? []) > 0 && count($o['2027-01-15'] ?? []) > 0 && min($o['2027-01-25'] ?? ['99']) < '10:00', 'auch der knappe Tag und die Woche nach dem Urlaub mit ihren Zeiten: ' . json_encode($o));
$b = bucht($o['2027-01-14'][0], ['vorname' => 'Patient', 'nachname' => 'MusterAb', 'geburtsdatum' => '1931-03-02', 'handy' => '+491715000001', 'anlaesse' => [], 'au' => null, 'beratung' => false, 'text' => ''], '2027-01-14'); $runden(2);
$t = (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin']; check(Termine::eins($k, $t)['anruf'] && count($sms()) === 1 && str_contains($sms()[0], ' ab ') && str_contains($sms()[0], 'Ändern oder absagen: '), 'Bestätigung: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$regeln('nach der Buchung'); preg_match('/\?pt#([A-Za-z0-9_-]{22})/', $sms()[0], $c);
$z = array_values(array_filter(array_column(soll()['arten'], 'angebot', 'nr')[$nr], static fn(array $a): bool => $a['beginn'] === uhr('2027-01-15', $o['2027-01-15'][0])))[0]; $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz'];
eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $c[1], 'von' => uhr('2027-01-14', $o['2027-01-14'][0])]); melden(); $runden(4);
$t = (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin']; check(Termine::eins($k, $t)['tag'] === '2027-01-15' && Termine::eins($k, $t)['stand'] === 'gebucht' && count($sms()) === 2, 'selbst verschoben auf den knappen Tag'); $regeln('nach dem Verschieben');
Zeit::$jetzt = uhr('2027-01-14', '08:00'); $runden(2); check(count($sms()) === 3 && str_starts_with($sms()[2], 'Wir rufen Sie am Freitag, 15. Januar ab '), 'Erinnerung: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$aus(['wann' => 'tag', 'von' => '2027-01-15', 'wer' => '1']); $runden(2); $o = $regeln('nach dem Ausfall');
check(!isset($o['2027-01-15']) && count($sms()) === 4 && preg_match('~nser Anruf am 15\. Januar ab .* entfällt leider\. Neue Zeit wählen: https://www\.example\.org/\?pt#[A-Za-z0-9_-]{22,26}n ~u', $sms()[3]) === 1, json_encode([$o, $sms()], JSON_UNESCAPED_UNICODE)); $niemandVergessen('alles zusammen');

// ==== Rückgängig an jeder Stelle: danach steht alles wie vorher ======================================================================================
$bild = static fn(): array => ['termine' => Speicher::zeilen('SELECT id, stand, beginn, verbund, verbund_nr FROM termine ORDER BY id'), 'zellen' => Speicher::zeilen("SELECT ressource, spur, zelle, termin FROM zellen WHERE termin IS NOT NULL ORDER BY ressource, spur, zelle"),
    'links' => Speicher::zahl("SELECT COUNT(*) FROM terminlinks WHERE stand IN ('wartet', 'offen')"), 'liste' => Speicher::zahl("SELECT COUNT(*) FROM telefonliste WHERE stand = 'offen'"), 'wartet' => Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet'"), 'ausfall' => count(Ausfall::laufende())];
$anders = static function (array $a, array $b): array { $o = []; foreach ($a as $x => $w) if ($w !== $b[$x]) $o[$x] = is_array($w) ? [array_udiff($w, $b[$x], static fn($p, $q): int => json_encode($p) <=> json_encode($q)), array_udiff($b[$x], $w, static fn($p, $q): int => json_encode($p) <=> json_encode($q))] : [$w, $b[$x]]; return $o; };
/** Alles wie vorher; ein Termin, der auf einer online angebotenen Zeit eingeschoben war, darf seine Kästchen inzwischen ganz haben */
$gleich = static fn(array $a, array $b): bool => array_diff_key($a, ['zellen' => 1]) === array_diff_key($b, ['zellen' => 1]) && ($anders($a, $b)['zellen'][1] ?? []) === [] && array_diff(array_column($anders($a, $b)['zellen'][0] ?? [], 'termin'), array_column($a['termine'], 'id')) === [];
foreach ([0, 40, 175] as $nach) foreach (['ausfall-rueck', 'frueher', 'laenger'] as $wie) {
    $k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote();
    $r = [$neu('akut', '2027-01-14', '10:00', 1), $neu('akut', '2027-01-21', '10:00', 1)]; $reihe($r);
    $neu($blut, '2027-01-14', '11:00', 2); $neu($ruf, '2027-01-14', '11:10', 3); $neu('akut', '2027-01-14', '10:10', 8); $neu('akut', '2027-01-14', '10:15', 6); $neu($blut, '2027-01-15', '11:00', 4);
    $vorher = $bild(); $id = $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'abgesagt'") === 5, 'fünf Termine fallen aus');
    if ($wie === 'laenger') { $mitte = $bild(); $aus(['laenger' => (string)$id, 'wann' => 'eigen', 'von_tag' => '2027-01-14', 'bis_tag' => '2027-01-15']); check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'abgesagt'") === 6, 'einer mehr'); }
    for ($s = 0; $s < $nach; $s += 20) $weiter(min(20, $nach - $s)); check($sms() === [], 'noch ist nichts hinaus');
    if ($wie === 'frueher') $tun(['aktion' => 'ausfall-frueher', 'id' => (string)$id, 'ab' => (string)uhr('2027-01-14', '00:00'), 'fragen' => '']); else $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]);
    if ($wie === 'laenger') { $j = $bild(); check($j['termine'] === $mitte['termine'] && $j['ausfall'] === 1 && $j['wartet'] === $mitte['wartet'] && $j['liste'] === $mitte['liste'], "nach $nach Sekunden: nur die Verlängerung ist weg " . json_encode($anders($j, $mitte))); $niemandVergessen('Verlängerung zurück'); continue; }
    check($gleich($j = $bild(), $vorher), "$wie nach $nach Sekunden: alles wie vorher " . json_encode($anders($j, $vorher)));
    for ($i = 0; $i < 12; $i++) $weiter(60); check($sms() === [] && $gleich($bild(), $vorher), "$wie nach $nach Sekunden: Es geht nie etwas hinaus");
}
// Danach ist es zu spät: Eine Nachricht ist unterwegs, das Team erfährt es, und niemand steht zweimal da
$k = $praxis(); Zeit::$jetzt = uhr('2027-01-12', '07:30'); bote(); Online::schritt($k); bote(); $neu('akut', '2027-01-14', '10:00', 1); $id = $aus(['wann' => 'tag', 'von' => '2027-01-14', 'wer' => '1']); $weiter(181);
check(str_contains(scheitert(fn() => $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]), InvalidArgumentException::class, 'zu spät'), 'Früher zurück'), 'sagt, was noch geht'); $niemandVergessen('zu spät');
check(Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Verweise');
}

// ==== Alles durcheinander, je Lauf in zufälliger Reihenfolge; mehr mit LAEUFE=<Zahl> AB=<Zahl> =====================================================
$stimmt = static function (string $wann, array $holte) use ($niemandVergessen): void {
    global $versand;
    $niemandVergessen($wann);
    check(Speicher::zeilen("SELECT t.id FROM termine t JOIN zellen z ON z.termin = t.id WHERE t.stand = 'abgesagt'") === [], "$wann: Ein abgesagter Termin belegt noch Zeit");
    $z = Speicher::zeilen("SELECT verbund, verbund_nr FROM termine WHERE verbund IS NOT NULL AND stand IN ('gebucht', 'vorgemerkt') GROUP BY verbund, verbund_nr HAVING COUNT(*) > 1"); check($z === [], "$wann: zwei Termine auf demselben Platz einer Reihe " . json_encode($z));
    $z = Speicher::zeilen("SELECT neu FROM ausfall_termine WHERE neu IS NOT NULL GROUP BY neu HAVING COUNT(*) > 1"); check($z === [], "$wann: ein neuer Termin für zwei ausgefallene " . json_encode($z));
    $z = Speicher::zeilen("SELECT n.termin FROM nachrichten n WHERE n.takt = 'absage' AND n.job <> '' AND n.stand IN ('wartet', 'gesendet') GROUP BY n.termin HAVING COUNT(*) > 1 + (SELECT COUNT(*) FROM verlauf v WHERE v.termin = n.termin AND v.was = 'zurückgeholt')"); check($z === [], "$wann: zwei Absagen für einen Termin " . json_encode($z));
    $z = array_diff(array_map('intval', array_column(Speicher::zeilen("SELECT DISTINCT n.termin FROM nachrichten n JOIN termine t ON t.id = n.termin WHERE n.takt = 'absage' AND n.job <> '' AND n.stand IN ('wartet', 'gesendet') AND t.stand IN ('vorgemerkt', 'gebucht')"), 'termin')), $holte); check($z === [], "$wann: Der Termin steht wieder, aber die Absage ging hinaus " . json_encode($z));
    $z = Speicher::zeilen("SELECT l.id FROM terminlinks l WHERE l.quelle = 'absage' AND l.stand IN ('wartet', 'offen') AND NOT EXISTS(SELECT 1 FROM nachrichten n WHERE n.link = l.id AND n.stand IN ('wartet', 'gesendet', 'fehler'))"); check($z === [], "$wann: Der Link einer Absage, die niemand bekommt, gilt noch " . json_encode($z));
    $z = Speicher::zeilen("SELECT l.id FROM telefonliste l WHERE l.stand = 'offen' AND NOT EXISTS(SELECT 1 FROM ausfall_termine x WHERE x.zeile = l.id)"); check($z === [], "$wann: Zeile ohne Termin " . json_encode($z));
    $n = count(array_filter($versand, static fn(array $v): bool => $v['art'] === 'sms' && $v['ab'] > Zeit::$jetzt - 3600)); check($n <= 60, "$wann: $n SMS in 60 Minuten");
};
$durcheinander = static function (int $samen) use (&$k, $praxis, $patient, $neu, $reihe, $aus, $tun, $basis, $waehlt, $stimmt): void {
    global $m, $blut, $ruf, $wp, $versand;
    mt_srand($samen); $k = $praxis(); $tag = static fn(int $i): string => Zeit::plus('2027-01-12', $i);
    for ($i = 0; $i < 24; $i++) { $art = [$blut, 'akut', $ruf, 'akut'][$i % 4]; $um = ($art === 'akut' ? 480 : 660) + intdiv($i, 4) * 10; $t = [$neu($art, $tag($i % 3), sprintf('%02d:%02d', intdiv($um, 60), $um % 60), $i, $art === $ruf || $i % 2 ? 1 : $m)];
        if ($i % 6 < 2) { $t[] = $neu($art, $tag($i % 3 + 7), sprintf('%02d:%02d', intdiv($um, 60), $um % 60), $i); $t[] = $neu($i % 12 < 6 ? $art : $ruf, $tag($i % 3 + 14), sprintf('11:%02d', $i % 6 * 10), $i); $reihe($t); } }
    Zeit::$jetzt = uhr('2027-01-12', '07:30'); for ($i = 0; $i < 3; $i++) { Zeit::$jetzt += 30; Online::schritt($k); bote(); }
    $eins = static fn(array $a): mixed => $a ? $a[array_rand($a)] : null; $spur = $holte = $benutzt = [];
    $darf = static function (callable $f): bool { try { $f(); return true; } catch (InvalidArgumentException | PraxisherzKalender\Belegt) { return false; } };
    for ($i = 0; $i < 60; $i++) {
        Zeit::$jetzt += mt_rand(1, 12) * 20; $was = $i === 0 ? 0 : mt_rand(0, 17); $a = $eins(Ausfall::laufende()); $z = $eins(Speicher::zeilen("SELECT id, fassung FROM telefonliste WHERE stand = 'offen'"));
        $t = (int)($eins(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND beginn > " . Zeit::$jetzt))['id'] ?? 0); $weg = (int)($eins(Speicher::zeilen("SELECT t.id FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE x.behalten = 0 AND t.stand = 'abgesagt' AND t.beginn > " . Zeit::$jetzt))['id'] ?? 0);
        $code = $eins(array_diff_key(array_filter($versand, static fn(array $v): bool => $v['stand'] === 'gesendet' && str_contains($v['text'], '/?p')), $benutzt)); $c = []; if ($code) preg_match('/\?p([bt])#([A-Za-z0-9_-]{22})/', $code['text'], $c);
        $frei = static function (int $t) use (&$k, $eins): int { return (int)($eins(Frei::naechste((string)Termine::eins($k, $t)['terminart'], Oeffnung::paket($k), 6))['beginn'] ?? 1); };
        [$name, $f] = match (true) {
            $was <= 1 => ['fällt aus', static fn() => $aus(['wann' => 'eigen', 'von_tag' => $tag(mt_rand(0, 2)), 'bis_tag' => $tag(mt_rand(2, 8)), 'wer' => (string)$eins([1, 1, $m, 0])], ['weiter' => $eins(['link', 'link', 'link', 'anruf', 'wir'])])],
            $was === 2 => ['früher', static fn() => $a ? $tun(['aktion' => 'ausfall-frueher', 'id' => (string)$a['id'], 'ab' => (string)($a['von'] + mt_rand(0, 3) * 86400), 'fragen' => $eins(['', '1'])]) : null],
            $was === 3 => ['Rückgängig', static fn() => $a ? $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$a['id']]) : null],
            $was === 4 => ['am Telefon vergeben', static fn() => $z ? $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$z['fassung'], 'was' => 'neu:' . $frei((int)Speicher::zeile('SELECT termin FROM ausfall_termine WHERE zeile = ?', [$z['id']])['termin']) . ':0', 'kennung' => bin2hex(random_bytes(16)), 'notiz' => '']) : null],
            $was === 5 => ['Zeile ' . ($x = $eins(['erreicht', 'nicht', 'kommt', 'fertig'])), static function () use ($z, $x, $tun, &$holte): void { if (!$z) return; $ids = array_column(Speicher::zeilen('SELECT termin FROM ausfall_termine WHERE zeile = ?', [$z['id']]), 'termin'); $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$z['fassung'], 'was' => $x, 'notiz' => '']); if ($x === 'kommt') array_push($holte, ...$ids); }],
            $was === 6 => ['zurückholen', static function () use ($weg, $tun, &$holte): void { if ($weg) { $tun(['aktion' => 'zurueckholen', 'id' => (string)$weg]); $holte[] = $weg; } }],
            $was === 7 => ['Praxis sagt ab', static fn() => $t ? $tun(['aktion' => 'absagen', 'id' => (string)$t, 'von' => 'praxis', 'ab_hier' => $eins(['', '1'])]) : null],
            $was === 8 => ['Patient sagt ab', static fn() => $t ? $tun(['aktion' => 'absagen', 'id' => (string)$t, 'von' => 'patient', 'ab_hier' => $eins(['', '1']), 'sms' => '1']) : null],
            $was === 9 => ['verlegen', static fn() => $t ? $tun(['aktion' => 'verlegen', 'id' => (string)$t, 'beginn' => (string)$frei($t)]) : null],
            $was === 10 => ['Team-Link', static fn() => Terminlink::anlegen($k, ['terminart' => $blut, 'patient' => $patient($x = $eins([0, 1, 2, 3, 4, 5, 10, 11, 12, 13, 14])), 'handy' => '0171 ' . (5000000 + $x), 'handy_von' => 'verzeichnis', 'quelle' => 'team', 'neu' => $eins([true, false])], 'Carla')],
            $was === 11 => ['neu vergeben', static fn() => $weg ? $tun(['aktion' => 'vergeben', 'terminart' => Termine::eins($k, $weg)['terminart'], 'beginn' => (string)$frei($weg), 'patient' => Termine::eins($k, $weg)['patient'], 'rueckruf' => '030 5550000', 'schon' => '1'] + Termine::eins($k, $weg)['patient']) : null],
            $was === 12 => ['Rückgängig-Leiste', static fn() => ($r = Rueckgaengig::offen($k, 'carla')) ? $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']]) : null],
            $was === 13 => ['doch anrufen', static fn() => $weg && ($x = Speicher::zeile('SELECT x.ausfall, t.person FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE t.id = ?', [$weg])) ? $tun(['aktion' => 'tl-dazu', 'ausfall' => (string)$x['ausfall'], 'person' => (string)$x['person']]) : null],
            $was === 14 => ['auch', static fn() => ($s = $eins(Ausfall::stehtNoch())) ? $tun(['aktion' => $eins(['ausfall-auch', 'ausfall-behalten']), 'id' => (string)$s['id']]) : null],
            default => ['Patient wählt', static function () use ($c, $code, $waehlt, &$benutzt, &$k, $eins): void {
                global $wp, $versand; if (!$c) return; $benutzt[array_search($code, $versand, true)] = 1;
                if ($c[1] === 'b') { $waehlt($c[2], (bool)mt_rand(0, 1)); return; }
                $t = Speicher::zeile('SELECT terminart, beginn FROM termine WHERE link_hash = ?', [hash('sha256', $c[2])]); if (mt_rand(0, 4) === 0) { sagtAb($c[2]); return; }
                $z = $t ? $eins(array_filter($wp['angebot'], static fn(array $a): bool => (Speicher::zeile('SELECT terminart FROM online WHERE platz = ?', [$a['platz']])['terminart'] ?? '') === $t['terminart'])) : null; if (!$z) return;
                $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz']; eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $c[2], 'von' => (int)$t['beginn']]); melden();
            }],
        };
        $ok = $darf($f); $spur[] = Zeit::uhrVon(Zeit::$jetzt) . " $name" . ($ok ? '' : ' (nein)');
        if (mt_rand(0, 3)) Online::schritt($k); if (mt_rand(0, 3)) bote(); Online::schritt($k); if (is_file(Absage::marke())) Absage::lauf($k); if ($i % 6 === 0) Erinnerung::lauf($k); if ($i % 25 === 24) Pflege::lauf($k); $basis(); Nachricht::abgleichen($k); Absage::abgleichen($k);
        $stimmt("Lauf $samen, Schritt $i: " . implode(', ', array_slice($spur, -12)), $holte);
    }
    Zeit::$jetzt += 4000; bote(); Online::schritt($k); Absage::lauf($k); $basis(); Zeit::$jetzt += 60; Absage::lauf($k); $stimmt("Lauf $samen, am Ende: " . implode(', ', $spur), $holte);
    check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet'") === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], "Lauf $samen: am Ende wartet keine Absage mehr");
};
foreach (range(1, (int)(getenv('LAEUFE') ?: 2)) as $samen) $durcheinander((int)getenv('AB') + $samen);
echo "OK Ausfall mit allen Buchungswegen\n";
