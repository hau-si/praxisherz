<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Arzt fällt aus“ unter Last: 130 Termine an drei Tagen, dazu Erinnerungen, Online-Buchungen, neu gewählte Zeiten, Anrufe von Patienten, zwei MFA an derselben Zeile, Rückgängig, früher zurück, länger weg,
// ein zweiter Ausfall, gescheiterte SMS und der Dienst, der mittendrin stirbt. Der nachgestellte Versand der Basis nimmt wie der echte höchstens 60 SMS je voller Stunde und wirft weg, was
// 30 Minuten liegt. Nach jeder Minute gilt: höchstens 50 SMS zu Absagen und Erinnerungen in 60 Minuten, nie zwei Absagen für denselben Termin, niemand ohne Nachricht und ohne Zeile,
// nie ein Termin, der wieder steht, obwohl die Absage hinausging. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 07:30 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aktionen, Ausfall, Besetzung, Erinnerung, Nachricht, Oeffnung, Online, Pflege, Ressourcen, Speicher, Telefonliste, Terminarten, Termine, Zeit};

const TEXTE = ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']];
if (($argv[1] ?? '') === 'kind') {                                                                    // der Dienst „Absagen“; mit Auslöser stirbt er an dieser Stelle
    [, , $dir, $jetzt, $ausloeser] = $argv;
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Zeit::$jetzt = (int)$jetzt;
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    $zahl = 0;
    Speicher::pdo()->sqliteCreateFunction('sterben', static function (int $nach) use (&$zahl): int { if (++$zahl > $nach) posix_kill(getmypid(), SIGKILL); return 1; });
    if ($ausloeser !== '') Speicher::pdo()->exec("CREATE TEMP TRIGGER ende $ausloeser; END");
    echo Absage::lauf($k);
    exit(0);
}
/** Dienst als eigener Prozess, wie auf dem Server. @return string was er verschickt hat, '' = gestorben */
$dienst = static function (string $ausloeser = ''): string {
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'kind', $GLOBALS['dir'], (string)Zeit::$jetzt, $ausloeser], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
    $o = stream_get_contents($r[1]); $f = stream_get_contents($r[2]); proc_close($p);
    check($f === '', "Dienst: $f");
    return (string)$o;
};
/** Tag mit zwei Ärzten; bei Dr. Beispiel stehen $n Termine an drei Tagen mit allem, was vorkommt, bei Dr. Muster einige, an die erinnert wird. @return PraxisherzModul */
$praxis = static function (int $n, int $andere): PraxisherzModul {
    global $dir, $wp, $versand, $ausArt, $basisStunde;
    $dir = einrichten();
    foreach (['patienten', 'meldungen', 'homepage', 'telefon', 'personal'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], ['texte' => TEXTE, 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Zeit::$jetzt = uhr('2027-01-05', '09:00');
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Besetzung::$ordner = "$dir/personal"; PraxisherzKalender\Anliegen::$austausch = "$dir/telefon";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []]; $versand = []; $basisStunde = [];
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    $ganz = array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12');
    Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'muster']);
    $m = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'muster'], ['beispiel', 'muster']);
    Terminarten::zeitenSpeichern($k, 'akut', $ganz);
    Ressourcen::bedarfSpeichern($k, 'akut', ['1', (string)$m], []);
    Speicher::tun("UPDATE terminarten SET dauer = 5, takt = 5 WHERE kennung = 'akut'");
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '67', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
    PraxisherzKalender\Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0', 'warn_text' => '']); Speicher::setzen('verschieben', '1');
    PraxisherzPatienten::verzeichnis(); Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Verzeichnis::speichern(0, ['name' => 'Pflegeheim Beispiel', 'telefon' => '0171 9000000'], 'fest');
    $sql = $termine = [];
    for ($i = 0; $i < $n + $andere; $i++) {
        $beiB = $i < $n; $sorte = $beiB ? $i % 10 : 0;
        // 0–4 SMS (hinterlegt), 5 SMS (vom Team eingetragen), 6 E-Mail mit Ja oder Nein, 7 Heim oder keine SMS, 8 Festnetz oder nichts, 9 selbst online gebucht; jeder zwölfte hat zwei Termine
        $p = $beiB && $i % 12 === 11 ? $i - 11 : $i;
        $sorte = $beiB ? $p % 10 : 0;
        $wer = ['nummer' => $sorte === 9 ? '' : (string)(1000 + $p), 'vorname' => 'Patient', 'nachname' => 'Muster' . chr(65 + intdiv($p, 26)) . chr(97 + $p % 26), 'geburtsdatum' => sprintf('19%02d-03-0%d', 30 + $p % 60, 1 + $p % 9)];
        $handy = '0171 ' . (5000000 + $p);
        if ($p === $i && $sorte !== 9) Verzeichnis::speichern(0, ['nummer' => $wer['nummer'], 'vorname' => $wer['vorname'], 'nachname' => $wer['nachname'], 'geburt' => $wer['geburtsdatum'], 'handy' => $sorte < 5 ? $handy : ($sorte === 7 ? ($p % 20 === 7 ? '0171 9000000' : $handy) : ''),
            'email' => $sorte === 6 ? "p$p@example.org" : '', 'tel' => $sorte === 8 && $p % 20 === 8 ? ['030 555' . (1000 + $p)] : []], 'patient');
        if ($sorte === 6) $sql[] = "UPDATE patienten SET einw = '" . ($p % 20 === 6 ? 'ja' : 'nein') . "' WHERE nummer = '{$wer['nummer']}'";
        if ($sorte === 7 && $p % 20 !== 7) $sql[] = "UPDATE patienten SET einw_sms = 'nein' WHERE nummer = '{$wer['nummer']}'";
        if (!$beiB) $sql[] = "UPDATE patienten SET einw_erinnerung = 'ja' WHERE nummer = '{$wer['nummer']}'";
        $tag = $beiB ? ['2027-01-12', '2027-01-13', '2027-01-14'][$i % 3] : '2027-01-13'; $lfd = $beiB ? intdiv($i, 3) : $i - $n;
        $termine[] = [$sorte, $p, ['terminart' => 'akut', 'beginn' => uhr($tag, sprintf('%02d:%02d', 8 + intdiv($lfd * 5, 60), $lfd * 5 % 60)), 'bei' => (string)($beiB ? 1 : $m), 'patient' => $wer, 'handy' => $sorte === 5 ? $handy : '', 'schon' => 1, 'einschieben' => 1]];
    }
    $v = new PDO("sqlite:$dir/patienten/patienten.sqlite"); foreach ($sql as $s) $v->exec($s); $v = null; Verzeichnis::$nurLesen = true; Verzeichnis::zuruecksetzen();
    foreach ($termine as [$sorte, $p, $in]) {
        $t = Termine::vergeben($k, $in, 'Carla')['id'];
        if ($sorte === 9) Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+49171' . (5000000 + $p), 'handy_von' => 'patient']), 'termin'), $t]);
    }
    Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '8', 'weg' => 'sms', 'arten' => ['akut']]);
    Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k);
    return $k;
};
/** Versand der Basis: eine Minute. $kaputt = Anteil in Prozent, den der Anbieter ablehnt */
$basis = static function (int $kaputt = 0): void {
    global $dir, $versand, $basisStunde;
    foreach (glob("$dir/ausgang/*.json") ?: [] as $f) {
        $a = json_decode((string)file_get_contents($f), true); $job = basename($f, '.json');
        $versand[$job] ??= ['art' => $a['art'], 'an' => is_array($a['an']) ? $a['an'][0] : $a['an'], 'text' => $a['text'], 'ab' => Zeit::$jetzt, 'hinaus' => 0, 'stand' => 'wartet'];
        $s = $a['art'] . intdiv(Zeit::$jetzt, 3600); $stand = '';
        if (($basisStunde[$s] ?? 0) >= ($a['art'] === 'sms' ? 60 : 120)) { if (Zeit::$jetzt - $versand[$job]['ab'] >= 1800) $stand = 'fehler'; }
        else { $basisStunde[$s] = ($basisStunde[$s] ?? 0) + 1; $stand = $kaputt && mt_rand(1, 100) <= $kaputt ? 'fehler' : 'gesendet'; }
        if ($stand === '') continue;
        $versand[$job]['stand'] = $stand === 'fehler' && Zeit::$jetzt - $versand[$job]['ab'] >= 1800 ? 'weggeworfen' : $stand; if ($stand === 'gesendet') $versand[$job]['hinaus'] = Zeit::$jetzt;
        file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => $stand, 'meldung' => $stand === 'fehler' ? 'Nicht angenommen.' : '']));
        unlink($f);
    }
};
/** Was nie passieren darf. $bewusst = Termine, die jemand am Telefon ausdrücklich behalten hat */
$pruefen = static function (string $wann, array $bewusst): void {
    global $versand;
    Speicher::zuruecksetzen();
    $j = Zeit::$jetzt;
    $sms = static fn(string $wo): int => Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE weg = 'sms' AND job <> '' AND stand <> 'zurueck' AND zeit > ? AND $wo", [$j - 3600]);
    $erinnert = Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE weg = 'sms' AND job <> '' AND stand <> 'zurueck' AND zeit > ?", [$j - 3600]);
    check(($n = $sms("takt = 'absage'") + $erinnert) <= 50, "$wann: $n SMS zu Absagen und Erinnerungen in 60 Minuten");
    check(($n = $sms('1') + $erinnert) <= 60, "$wann: $n SMS in 60 Minuten, mehr nimmt die Basis nicht");
    check(!in_array('weggeworfen', array_column($versand, 'stand'), true), "$wann: Die Basis hat eine Nachricht weggeworfen");
    // Eine zweite Absage gibt es nur, wenn der Termin dazwischen wieder stand
    $z = Speicher::zeilen("SELECT termin, COUNT(*) AS n FROM nachrichten WHERE takt = 'absage' AND weg = 'sms' AND job <> '' AND stand <> 'zurueck' GROUP BY termin HAVING n > 1 + (SELECT COUNT(*) FROM verlauf v WHERE v.termin = nachrichten.termin AND v.was = 'zurückgeholt')"); check($z === [], "$wann: zwei SMS für denselben Termin " . json_encode($z));
    $z = Speicher::zeilen("SELECT termin, COUNT(*) AS n FROM nachrichten WHERE takt = 'absage' AND stand = 'gesendet' GROUP BY termin HAVING n > 1 + (SELECT COUNT(*) FROM verlauf v WHERE v.termin = nachrichten.termin AND v.was = 'zurückgeholt')"); check($z === [], "$wann: zwei Nachrichten kamen an " . json_encode($z));
    $z = Speicher::zeilen("SELECT x.termin, x.neu, x.nachricht, n.stand FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN nachrichten n ON n.id = x.nachricht LEFT JOIN termine m ON m.id = x.neu
        WHERE x.behalten = 0 AND t.stand = 'abgesagt' AND x.zeile IS NULL AND COALESCE(n.stand, '') NOT IN ('wartet', 'gesendet')
        AND (m.id IS NULL OR m.stand = 'abgesagt' AND (SELECT was FROM verlauf WHERE termin = m.id ORDER BY id DESC LIMIT 1) = 'zurückgenommen')");
    check($z === [], "$wann: weder Nachricht noch Zeile noch neuer Termin " . json_encode($z));
    $z = array_diff(array_map('intval', array_column(Speicher::zeilen("SELECT DISTINCT n.termin FROM nachrichten n JOIN termine t ON t.id = n.termin WHERE n.takt = 'absage' AND n.job <> '' AND n.stand IN ('wartet', 'gesendet') AND t.stand IN ('vorgemerkt', 'gebucht')"), 'termin')), $bewusst);
    check($z === [], "$wann: Der Termin steht wieder, aber die Absage ging hinaus " . json_encode($z));
    $z = Speicher::zeilen("SELECT t.id FROM termine t WHERE t.stand = 'gebucht' AND t.id IN (SELECT termin FROM online_eingang) 
        AND (SELECT MIN(n.stand = 'zurueck') FROM nachrichten n WHERE n.termin = t.id AND n.art <> 'absage') = 1");
    check($z === [], "$wann: online gebucht, der Termin steht, aber die Bestätigung kommt nie " . json_encode($z));
    // Ohne Zutun des Teams steht niemand abgesagt da, der es nicht weiß und den niemand anruft
    $z = Speicher::zeilen("SELECT l.id FROM telefonliste l WHERE l.stand = 'offen' AND NOT EXISTS(SELECT 1 FROM ausfall_termine x WHERE x.zeile = l.id)"); check($z === [], "$wann: Zeile ohne Termin " . json_encode($z));
};
$tun = static function (array $in, string $login = 'carla') use (&$k): array { return Aktionen::tun($k, $in, $login, ucfirst($login) . ' Muster'); };
/** Ein Schritt, der auch abgelehnt werden darf (zu spät, belegt, jemand war schneller) @return bool ging es? */
$darf = static function (callable $f): bool { try { $f(); return true; } catch (InvalidArgumentException | PraxisherzKalender\Belegt) { return false; } };
$aus = static function (array $q, array $mehr = []) use (&$k, $tun): array {
    $v = Ausfall::vorschau($k, $q); $ids = array_column($v['termine'], 'id');
    if ($v['fehler'] !== '' || $v['schon'] || $v['wer'] === null) return [];
    $tun($mehr + ['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => (string)$v['wer'], 'laenger' => (string)$v['laenger'], 'sperren' => '1', 'weiter' => $v['weiter'], 'vertretung' => $v['vertretung'], 'gezeigt' => implode(',', $ids), 'ids' => array_map('strval', $ids)]);
    return $ids;
};
/** Alle Zeilen offen, so wie zwei MFA sie gerade sehen */
$offen = static fn(): array => Speicher::zeilen("SELECT id, fassung FROM telefonliste WHERE stand = 'offen' ORDER BY beginn, id");
$codes = static function () use (&$versand): array { $o = []; foreach ($versand as $v) if ($v['stand'] === 'gesendet' && str_contains($v['text'], 'entfällt') && preg_match('/\?pt#([A-Za-z0-9_-]{22})/', $v['text'], $m)) $o[] = $m[1]; return $o; };
/** Der Patient tippt auf den Link seiner Absage und wählt eine neue Zeit; danach steht sie in $wp nicht mehr */
$neueZeit = static function (string $code) use (&$wp): void {
    if (!$wp['angebot']) return;
    $z = $wp['angebot'][array_rand($wp['angebot'])]; $b = bin2hex(random_bytes(16)); unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $code, 'von' => 0]); melden(['plugin' => '0.18.0']);
};

// ==== Der große Morgen: 130 Termine, alle mit Nachricht in einem Zug; wer die SMS hat, wählt sofort neu; zwei MFA telefonieren =======================
mt_srand(1); $start = uhr('2027-01-12', '07:30');
$k = $praxis(130, 40);
Zeit::$jetzt = uhr('2027-01-12', '07:30');
$ids = $aus(['wann' => 'eigen', 'von_tag' => '2027-01-12', 'bis_tag' => '2027-01-14', 'wer' => '1']);
check(count($ids) === 130, 'alle 130 gezeigt: ' . count($ids));
$benutzt = []; $gestorben = 0; $minuten = getenv('AB') === false ? 300 : 0;                     // AB=<Zahl> LAEUFE=<Zahl>: nur die Zufallsläufe ab dieser Nummer
$stellen = ["BEFORE UPDATE OF job ON nachrichten WHEN NEW.job = 'abgelegt' BEGIN SELECT sterben(7)", "AFTER UPDATE OF job ON nachrichten WHEN NEW.job = 'abgelegt' BEGIN SELECT sterben(3)", "BEFORE UPDATE OF job ON nachrichten WHEN NEW.job NOT IN ('', 'abgelegt') BEGIN SELECT sterben(5)", 'BEFORE INSERT ON telefonliste BEGIN SELECT sterben(0)'];
for ($min = 1; $min <= $minuten; $min++) {
    Zeit::$jetzt = uhr('2027-01-12', '07:30') + $min * 60;
    // Der Dienst stirbt viermal an vier verschiedenen Stellen; in der Minute darauf läuft er wieder
    if ($stellen && $min >= 3 && is_file(Absage::marke())) { if ($dienst($stellen[0]) === '') { $gestorben++; array_shift($stellen); } }
    elseif (is_file(Absage::marke())) $dienst();
    if ($min % 5 === 0) Erinnerung::lauf($k);
    if ($min % 60 === 0) Pflege::lauf($k);
    foreach (array_diff($codes(), $benutzt) as $c) if (mt_rand(1, 3) === 1) { $benutzt[] = $c; $neueZeit($c); }
    if ($min % 7 === 0 && $wp['angebot']) { $z = $wp['angebot'][array_rand($wp['angebot'])]; bucht(Zeit::uhrVon($z['beginn']), ['nachname' => 'Neu' . $min, 'handy' => '+49172' . (1000000 + $min)], Zeit::tagVon($z['beginn'])); }
    Online::schritt($k); bote(['plugin' => '0.18.0']); $basis();
    // Zwei MFA nehmen dieselbe Zeile: eine gewinnt, die andere erfährt es
    if ($min % 3 === 0 && ($z = $offen()[0] ?? null)) {
        $a = Telefonliste::rufen((int)$z['id'], 'anna', 'Anna'); $b = Telefonliste::rufen((int)$z['id'], 'carla', 'Carla');
        check($a['gut'] && !$b['gut'] && str_starts_with($b['text'], 'Anna ruft gerade an'), 'nur eine ruft an: ' . json_encode([$a, $b]));
        $was = ['erreicht', 'nicht', 'neu', 'kommtnicht'][mt_rand(0, 3)];
        if ($was === 'neu') { $f = PraxisherzKalender\Frei::naechste('akut', Oeffnung::paket($k), 1)[0] ?? null; $was = $f ? 'neu:' . $f['beginn'] . ':0' : 'erreicht'; }
        check($darf(static fn() => $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$a['fassung'], 'was' => $was, 'kennung' => bin2hex(random_bytes(16)), 'notiz' => ''], 'anna')), "Anna: $was");
        if ($was !== 'nicht') check(!$darf(static fn() => $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)$z['fassung'], 'was' => 'erreicht'], 'carla')), 'Carla kommt zu spät');
    }
    $pruefen("Minute $min", []);
}
if ($minuten) {
check($gestorben === 4, "viermal gestorben: $gestorben");
check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'wartet' AND (takt = 'absage' OR ab < ?)", [Zeit::$jetzt - 300]) === 0, 'am Mittag wartet nur noch, wer eben erst gebucht hat');
check(count(array_filter($versand, static fn(array $v): bool => $v['stand'] === 'gesendet' && str_contains($v['text'], 'erinner'))) > 20, 'auch die Erinnerungen gingen hinaus');
check(count($benutzt) > 30, 'viele haben neu gewählt: ' . count($benutzt));
}

// ==== Alles durcheinander: je Lauf andere Schritte in zufälliger Reihenfolge, drei Personen, jede zehnte SMS scheitert =====================================
$zufall = static function (int $samen) use (&$k, $praxis, $aus, $tun, $darf, $offen, $codes, $neueZeit, $basis, $pruefen): void {
    global $versand, $wp;
    mt_srand($samen); $k = $praxis(30, 6); $m = (int)array_key_last(Ressourcen::personen());
    Zeit::$jetzt = uhr('2027-01-12', '07:30') + mt_rand(0, 90) * 60;
    $benutzt = []; $behalten = []; $spur = [];
    $eins = static fn(array $a): mixed => $a ? $a[array_rand($a)] : null;
    $leute = ['anna', 'carla', 'dora'];
    for ($i = 0; $i < 70; $i++) {
        Zeit::$jetzt += mt_rand(1, $i < 40 ? 2 : 9) * 60;
        $login = $eins($leute); $was = mt_rand(0, 15); $z = $eins($offen()); $ok = null;
        $laufend = Ausfall::laufende(); $a = $eins($laufend);
        $schritt = static fn(string $s): bool => $darf(static fn() => $tun(['aktion' => 'tl-schritt', 'id' => (string)$z['id'], 'fassung' => (string)($z['fassung'] - mt_rand(0, 5) % 5 % 2), 'was' => $s, 'kennung' => bin2hex(random_bytes(16)), 'notiz' => mt_rand(0, 1) ? 'Notiz' : ''], $login));
        $frei = static fn(): ?array => $eins(PraxisherzKalender\Frei::naechste('akut', Oeffnung::paket($k), 4));
        $wer = static fn(int $id): array => (array)Termine::eins($k, $id)['patient'];
        $weg = $eins(array_map('intval', array_column(Speicher::zeilen("SELECT t.id FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE x.behalten = 0 AND t.stand = 'abgesagt'"), 'id')));
        $was = $i === 0 ? 0 : $was;
        $name = match (true) {
            $was <= 1 => 'eintragen', $was === 2 => 'länger', $was === 3 => 'früher', $was === 4 => 'rückgängig', $was === 5 => 'auch', $was === 6 => 'dazu', $was <= 8 => 'liste', $was === 9 => 'kommt', $was === 10 => 'vergeben', $was === 11 => 'vergeben und zurück',
            $was === 12 => 'zurückholen', $was === 13 => 'patient sagt ab', $was === 14 => 'rueckleiste', default => 'nichts',
        };
        switch ($name) {
            case 'eintragen': $von = Zeit::plus('2027-01-12', mt_rand(0, 2)); $ok = $darf(static fn() => $aus(['wann' => 'eigen', 'von_tag' => $von, 'von_uhr' => $eins(['', '', '09:00']), 'bis_tag' => max($von, Zeit::plus('2027-01-12', mt_rand(0, 2))), 'bis_uhr' => $eins(['', '', '10:30']), 'wer' => (string)$eins([1, 1, $m, 0])], ['weiter' => $eins(['link', 'link', 'anruf', 'wir'])])); break;
            case 'länger': $ok = $a && $darf(static fn() => $aus(['laenger' => (string)$a['id'], 'wann' => $eins(['morgen', 'freitag'])])); break;
            case 'früher': $ok = $a && $darf(static fn() => $tun(['aktion' => 'ausfall-frueher', 'id' => (string)$a['id'], 'ab' => (string)($a['von'] + mt_rand(0, 6) * 1800), 'fragen' => $eins(['', '1'])])); break;
            case 'rückgängig': $ok = $a && $darf(static fn() => $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$a['id']])); break;
            case 'auch': $s = $eins(Ausfall::stehtNoch()); $ok = $s && $darf(static fn() => $tun(['aktion' => $eins(['ausfall-auch', 'ausfall-behalten']), 'id' => (string)$s['id']])); break;
            case 'dazu': $x = $weg ? Speicher::zeile('SELECT x.ausfall, t.person FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE t.id = ?', [$weg]) : null; $ok = $x && $darf(static fn() => $tun(['aktion' => 'tl-dazu', 'ausfall' => (string)$x['ausfall'], 'person' => (string)$x['person']], $login)); break;
            case 'liste': $f = $frei(); if ($z) $darf(static fn() => $tun(['aktion' => 'tl-rufen', 'id' => (string)$z['id']], $login)); $ok = $z && $schritt($eins(['erreicht', 'nicht', 'fertig', 'neu:' . ($f['beginn'] ?? 1) . ':0'])); break;
            case 'kommt': $t = $z ? array_column(Speicher::zeilen('SELECT termin FROM ausfall_termine WHERE zeile = ?', [$z['id']]), 'termin') : []; $ok = $z && $schritt('kommt'); if ($ok) array_push($behalten, ...$t); break;
            case 'vergeben': case 'vergeben und zurück':
                $f = $frei(); $ok = $weg && $f && $darf(static fn() => $tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)$f['beginn'], 'patient' => $wer($weg), 'schon' => '1'] + array_combine(array_keys($wer($weg)), array_values($wer($weg))), $login));
                if ($ok && $name !== 'vergeben') $ok = $darf(static fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)(PraxisherzKalender\Rueckgaengig::offen($k, $login)['id'] ?? 0)], $login)) ? true : 'nur vergeben'; break;
            case 'zurückholen': $ok = $weg && $darf(static fn() => $tun(['aktion' => 'zurueckholen', 'id' => (string)$weg])); if ($ok) $behalten[] = $weg; break;
            case 'patient sagt ab': $t = Speicher::zeile("SELECT id FROM termine WHERE stand = 'gebucht' ORDER BY RANDOM() LIMIT 1"); $ok = $t && $darf(static fn() => Termine::absagen($k, (int)$t['id'], 'Patient')); break;
            case 'rueckleiste': $r = PraxisherzKalender\Rueckgaengig::offen($k, $login); $ok = $r && $darf(static fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']], $login)); break;
        }
        foreach (array_diff($codes(), $benutzt) as $c) if (mt_rand(1, 4) === 1) { $benutzt[] = $c; $neueZeit($c); }
        if (is_file(Absage::marke())) Absage::lauf($k);
        if ($i % 5 === 0) Erinnerung::lauf($k);
        if ($i % 20 === 19) Pflege::lauf($k);
        Online::schritt($k); bote(['plugin' => '0.18.0']); $basis(10);
        Nachricht::abgleichen($k); Absage::abgleichen($k);
        $spur[] = Zeit::uhrVon(Zeit::jetzt()) . " $name" . ($ok ? '' : ' (nein)');
        $pruefen("Lauf $samen, Schritt $i: " . implode(', ', array_slice($spur, -14)), $behalten);
    }
    Zeit::$jetzt += 7200; Absage::lauf($k); $basis(); Zeit::$jetzt += 60; Absage::lauf($k);
    check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet'") === 0 && !is_file(Absage::marke()), "Lauf $samen: am Ende wartet keine Absage mehr");
    if (getenv('ZEIGEN')) echo $samen, ' ', implode(', ', $spur), "\n";
};
foreach (range(1, (int)(getenv('LAEUFE') ?: 4)) as $samen) $zufall((int)getenv('AB') + $samen);
echo "OK Arzt fällt aus unter Last\n";
