<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Absage der Praxis bei Terminarten „nur mit Terminlink“: In der Nachricht steht der Terminlink, aber nur bestätigt und nur bei genug freien Zeiten; eine Absage scheitert nie am Link.
// Vom Absagen über SMS und E-Mail bis zur neuen Buchung, zurückgenommen an jeder Stelle. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aktionen, Anliegen, Ansicht, Ausfall, AusfallAnsicht, Nachricht, Online, OnlineArten, Rueckgaengig, Speicher, Telefonliste, Terminarten, Terminlink, Termine, Zeit};

const EVA = ['nummer' => '12', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01'];
const OTTO = ['nummer' => '13', 'vorname' => 'Otto', 'nachname' => 'Muster', 'geburtsdatum' => '1950-05-05'];
$start = Zeit::$jetzt;
Ansicht::$r = ['kalender' => true, 'absagen_alle' => true];
// Das Verzeichnis steht fest: Sobald das Modul es liest, ist es in diesem Prozess nur noch lesbar
$pat = einrichten(); mkdir("$pat/patienten", 0770); Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$pat/patienten";
Verzeichnis::speichern(0, ['nummer' => '4711', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1970', 'handy' => '0170 1234567'], 'patient', 'x');
Verzeichnis::speichern(0, ['nummer' => '12', 'nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburt' => '01.01.1980', 'email' => 'eva@example.org'], 'patient', 'x');
Verzeichnis::speichern(0, ['nummer' => '13', 'nachname' => 'Muster', 'vorname' => 'Otto', 'geburt' => '05.05.1950', 'tel' => ['030 5550001']], 'patient', 'x');
Verzeichnis::speichern(0, ['nummer' => '14', 'nachname' => 'Muster', 'vorname' => 'Mia', 'geburt' => '06.06.1960', 'handy' => '0170 1234568', 'email' => 'mia@example.org'], 'patient', 'x');
(new PDO("sqlite:$pat/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'ja' WHERE vorname IN ('Eva', 'Mia')"); Verzeichnis::zuruecksetzen();
const MIA = ['nummer' => '14', 'vorname' => 'Mia', 'nachname' => 'Muster', 'geburtsdatum' => '1960-06-06'];

/** Frische Praxis: Blutabnahme Montag und Donnerstag 8 bis 9, online nur mit Terminlink */
$praxis = static function (string $weg = 'link') use ($start): PraxisherzModul {
    global $wp, $dir, $blut;
    $dir = einrichten();
    foreach (['homepage', 'meldungen', 'austausch'] as $o) mkdir("$dir/$o", 0770);
    PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch";
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
    Zeit::$jetzt = $start; Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.19.0'];
    $GLOBALS['kal_test_modul'] = $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
    $blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $blut, ['mo' => '8-9', 'do' => '8-9']);
    OnlineArten::speichern($k, $blut, ['online' => $weg, 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
    Speicher::setzen('verschieben', '1');
    Online::schritt($k); bote(); Online::schritt($k); bote(); Online::schritt($k);
    return $k;
};
$tun = static function (array $in) use (&$k): array { return Aktionen::tun($k, $in, 'carla', 'Carla Muster'); };
$neu = static function (string $uhr, array $patient = MAX, array $mehr = [], string $tag = '2027-01-14') use (&$k): int { return Termine::vergeben($k, $mehr + ['terminart' => $GLOBALS['blut'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'anlass' => 'Geheimes', 'schon' => 1], 'Carla')['id']; };
/** Nur die nächsten zwei Wochen; die geänderten Zeiten sind in T2med gesperrt */
$zweiWochen = static function () use (&$k): void { OnlineArten::speichern($k, $GLOBALS['blut'], ['online' => 'link', 'vorlauf_tage' => '14', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x'); };
/** Fremde Patienten, die das Verzeichnis nicht kennt; ihre Nummer hat das Team eingetragen */
$viele = static fn(int $i): array => ['nummer' => '', 'vorname' => 'Probe' . $i, 'nachname' => 'Muster', 'geburtsdatum' => '1960-01-01'];
$ausgang = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
$ergebnis = static function (bool $ok, string $weg = 'sms') use (&$k): void { foreach (Speicher::zeilen("SELECT job FROM nachrichten WHERE stand = 'wartet' AND job NOT IN ('', 'abgelegt') AND weg = ?", [$weg]) as $n) { @unlink($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.json'); file_put_contents($GLOBALS['dir'] . '/ausgang/' . $n['job'] . '.ergebnis', json_encode($ok ? ['stand' => 'gesendet', 'meldung' => ''] : ['stand' => 'fehler', 'meldung' => 'Nicht angenommen.'])); } };
/** Die Praxis fällt am Donnerstag aus, wie über die Seite. @return int Nummer des Ausfalls */
$aus = static function (array $q = ['wann' => 'tag', 'von' => '2027-01-14'], array $mehr = []) use (&$k, $tun): int {
    $v = Ausfall::vorschau($k, $q); check($v['fehler'] === '' && $v['wer'] !== null, 'Vorschau: ' . $v['fehler']); $ids = implode(',', array_column($v['termine'], 'id'));
    $tun($mehr + ['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => (string)$v['wer'], 'laenger' => '0', 'sperren' => '1', 'weiter' => 'link', 'gezeigt' => $ids, 'ids' => explode(',', $ids)]);
    return (int)Speicher::zeile('SELECT MAX(id) AS m FROM ausfaelle')['m'];
};
/** So viele Sekunden vergehen; die Homepage überträgt (oder schweigt), Online-Dienst und Absage-Dienst arbeiten */
$weiter = static function (int $s, bool $homepage = true) use (&$k): int { Zeit::$jetzt += $s; if ($homepage) bote(); Online::schritt($k); return Absage::lauf($k); };
$links = static fn(): array => array_column(Speicher::zeilen('SELECT stand FROM terminlinks ORDER BY id'), 'stand');
$grund = static fn(int $t): string => (string)(Speicher::zeile('SELECT l.grund FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ?', [$t])['grund'] ?? '');
/** Der Patient tippt hinter dem Link aus der Nachricht eine Zeit an. */
$waehlt = static function (string $code) use (&$k): int {
    global $wp;
    $s = soll(); $w = array_values(array_filter($s['links'], static fn(array $l): bool => $l['h'] === Terminlink::hash($code)))[0] ?? null; check($w !== null, 'der Link gilt auf der Homepage');
    $z = array_values(array_filter(array_column($s['arten'], 'angebot', 'nr')[$w['nr']], static fn(array $x): bool => $x['beginn'] >= $w['ab'] && isset($wp['angebot'][$x['platz']])))[0];
    unset($wp['angebot'][$z['platz']]); $b = bin2hex(random_bytes(16)); $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'buchung', 'buchung' => $b, 'platz' => $z['platz'], 'link' => $code]); melden(); Online::schritt($k);
    return (int)Speicher::zeile('SELECT id FROM termine WHERE kennung = ?', [$b])['id'];
};
$niemandVergessen = static function (string $was): void { check(Speicher::zahl("SELECT COUNT(*) FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN nachrichten n ON n.id = x.nachricht WHERE x.behalten = 0 AND x.neu IS NULL AND t.stand = 'abgesagt' AND x.zeile IS NULL AND COALESCE(n.stand, '') NOT IN ('wartet', 'gesendet')") === 0, "$was: jemand hat weder Nachricht noch Zeile"); };

// ==== Der gewöhnliche Weg: Absage, SMS mit Terminlink, neue Zeit ==========================================================================
$k = $praxis(); $a = $neu('08:00'); $e = $neu('08:10', EVA); $o = $neu('08:20', OTTO); Speicher::schreiben(static fn() => Anliegen::verbinden('v1', $a, ''));
$v = Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14']);
check(array_column($v['termine'], 'link') === [true, true, false] && $v['knapp'] === 0, 'Vorschau: ' . json_encode(array_column($v['termine'], 'link')));
$h = AusfallAnsicht::formular($k, ['wann' => 'tag', 'von' => '2027-01-14']);
check(str_contains($h, 'https://www.example.org/?pb#…') && !str_contains($h, 'nicht genug Zeiten frei'), 'die Vorschau zeigt den Terminlink');
$aus(); check($links() === ['wartet', 'wartet'] && $ausgang() === [] && $grund($o) === 'keine Handynummer', 'zwei Links, Otto wird angerufen: ' . json_encode($links()));
check(array_column(Speicher::zeilen('SELECT quelle FROM terminlinks'), 'quelle') === ['absage', 'absage'], 'Quelle');
check($weiter(20) === 0 && $weiter(20) === 0 && $links() === ['offen', 'offen'] && $ausgang() === [], 'bestätigt, aber drei Minuten lang geht nichts hinaus, auch keine eigene SMS zum Link');
check($weiter(150) === 2, 'dann beide Nachrichten'); $s = $ausgang(); $sms = array_values(array_filter($s, static fn(array $x): bool => $x['art'] === 'sms')); $mail = array_values(array_filter($s, static fn(array $x): bool => $x['art'] === 'mail'));
check(count($sms) === 1 && preg_match('~entfällt leider\. Neue Zeit wählen: https://www\.example\.org/\?pb#([A-Za-z0-9_-]{22}) Ihre Praxis Dr\. Beispiel$~u', $sms[0]['text'], $m) === 1 && mb_strlen($sms[0]['text']) <= 160, json_encode($sms, JSON_UNESCAPED_UNICODE));
check(count($mail) === 1 && preg_match('~Der Link gilt bis zum 26\. Januar:\nhttps://www\.example\.org/\?pb#[A-Za-z0-9_-]{22}\n~u', $mail[0]['text'] . "\n") === 1, json_encode($mail, JSON_UNESCAPED_UNICODE));
check(!str_contains(json_encode($s), 'Geheimes') && !str_contains(json_encode($s), 'Blutabnahme') && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM nachrichten')) . json_encode(Speicher::zeilen('SELECT * FROM terminlinks')), $m[1]), 'nie Anlass oder Terminart; der Code steht nirgends');
$ergebnis(true); $ergebnis(true, 'mail'); check($weiter(20) === 0 && $weiter(3600) === 0 && $ausgang() === [], 'genau einmal');
$n = $waehlt($m[1]); $t = (array)Termine::eins($k, $n);
check($t['terminart'] === $blut && $t['patient']['nummer'] === '4711' && $t['anlass'] === 'Geheimes' && $t['handy'] === '+491701234567' && $links() === ['gebucht', 'offen'], json_encode([$t['terminart'], $t['handy'], $links()]));
check((int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$a])['neu'] === $n && Anliegen::zumTermin($n) === 'v1' && Telefonliste::bereiche()['ohne'] === 2, 'abgehakt, das Anliegen im Telefon zieht mit');
$niemandVergessen('gewöhnlicher Weg');
// Otto wird angerufen; Eva ruft selbst an und bekommt am Telefon einen Termin: Ihr Link ist erledigt
$neu('08:50', EVA, [], '2027-01-18'); check($links() === ['gebucht', 'erledigt'], 'Link erledigt');
check(Terminlink::vergeblich() === [], 'nie unter „Bitte klären“');

// ==== Die Homepage schweigt: ohne Link, pünktlich, und der Link gilt nicht mehr =============================================================
$k = $praxis(); $a = $neu('08:00'); $aus(); check($weiter(181, false) === 1 && str_ends_with($ausgang()[0]['text'], 'entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel') && $links() === ['zurueck'], json_encode([$ausgang(), $links()], JSON_UNESCAPED_UNICODE));
$weiter(20); check(($s = soll()['links'] ?? []) === [], 'auch auf der Homepage nicht: ' . json_encode($s)); $niemandVergessen('Homepage schweigt');

// ==== Zurückgenommen: vor dem Versand, mit „Früher zurück“, nach dem Versand ===================================================================
$k = $praxis(); $a = $neu('08:00'); $id = $aus(); $weiter(20); $weiter(20); $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]); check($links() === ['zurueck'] && Termine::eins($k, $a)['stand'] === 'gebucht', 'Rückgängig: ' . json_encode($links()));
check($weiter(300) === 0 && $ausgang() === [], 'nichts geht hinaus');
$k = $praxis(); $a = $neu('08:00'); $id = $aus(); $weiter(20); $weiter(20); Ausfall::frueher($k, $id, uhr('2027-01-14', '07:00'), false, 'x'); check($links() === ['zurueck'] && Termine::eins($k, $a)['stand'] === 'gebucht', 'früher zurück');
$k = $praxis(); $a = $neu('08:00'); $aus(); $weiter(20); $weiter(20); $weiter(150); $ergebnis(true); $weiter(20); check($links() === ['offen'], 'verschickt'); Termine::zurueckholen($k, $a, 'x'); check($links() === ['zurueck'], 'zurückgeholt: sonst hätte er bald zwei Termine');
// Abgehakt, bevor die Nachricht hinausging
$k = $praxis(); $a = $neu('08:00'); $id = $aus(); $weiter(20); $weiter(20); $z = Telefonliste::dazu($id, (int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$a])['person']); Telefonliste::abhaken($k, $z, (int)Speicher::zeile('SELECT fassung FROM telefonliste WHERE id = ?', [$z])['fassung'], 'erreicht', null, 'carla', 'Carla Muster');
check($links() === ['zurueck'] && $weiter(200) === 0 && $ausgang() === [], 'schon angerufen: weder Nachricht noch Link');

// ==== Zu wenig Zeiten: Die frühesten Termine bekommen den Link, die Vorschau sagt es ===========================================================
$k = $praxis(); Terminarten::zeitenSpeichern($k, $blut, ['mo' => '', 'do' => '8-10']); $zweiWochen();      // danach nur noch der 21. mit Zeiten
$t = []; for ($i = 0; $i < 10; $i++) $t[] = $neu(sprintf('%02d:%d0', 8 + intdiv($i, 6), $i % 6), $viele($i), ['handy' => '0171 555000' . $i]);
for ($i = 0; $i < 6; $i++) $neu('08:' . $i . '0', $viele(20 + $i), [], '2027-01-21');                  // die Hälfte davon ist schon vergeben
$frei = Terminlink::frei($k, (array)Terminarten::eine($blut), '2027-01-15'); $v = Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14']); $mit = array_values(array_filter($v['termine'], static fn(array $x): bool => $x['link']));
check($frei >= 3 && $frei < 10 && count($mit) === $frei && $v['knapp'] === 10 - $frei && array_column($mit, 'id') === array_slice($t, 0, $frei), "frei $frei, Links " . count($mit) . ', knapp ' . $v['knapp']);
$h = AusfallAnsicht::formular($k, ['wann' => 'tag', 'von' => '2027-01-14']); check(str_contains($h, $frei . ' Patienten bekommen den Link, ' . (10 - $frei) . ' lesen „Bitte rufen Sie uns an.“ Für mehr sind gerade nicht genug Zeiten frei.'), 'die Vorschau sagt es');
$aus(); check(count($links()) === $frei, 'genau so viele Links'); $weiter(20); $weiter(20); $weiter(150); $s = array_column($ausgang(), 'text');
check(count($s) === 10 && count(array_filter($s, static fn(string $x): bool => str_contains($x, '?pb#'))) === $frei && count(array_filter($s, static fn(string $x): bool => str_contains($x, 'Bitte rufen Sie uns an.'))) === 10 - $frei, 'alle zehn wissen Bescheid');
$k = $praxis(); Terminarten::zeitenSpeichern($k, $blut, ['mo' => '', 'do' => '8-8:20']); $zweiWochen(); $a = $neu('08:00'); $v = Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14']); check(!$v['termine'][0]['link'] && $v['knapp'] === 1, 'zwei Zeiten sind keine Wahl');
check(str_contains(AusfallAnsicht::formular($k, ['wann' => 'tag', 'von' => '2027-01-14']), 'Für den Link sind gerade nicht genug Zeiten frei. Alle lesen „Bitte rufen Sie uns an.“'), 'auch das steht da'); $aus(); check($links() === [], 'kein Link');

// ==== Ein Link je Patient: Der schon verschickte gilt weiter und wird nie mit zurückgezogen =====================================================
$k = $praxis(); $a = $neu('08:00'); $l = Terminlink::anlegen($k, ['terminart' => $blut, 'patient' => MAX, 'handy' => '0170 1234567', 'handy_von' => 'team', 'vonSelbst' => true], 'Carla'); $weiter(20); $weiter(20); $weiter(20);
check(count($ausgang()) === 1 && $links() === ['offen'], 'Link des Teams ist hinaus'); $code = Terminlink::code($k, (string)Terminlink::eins($l)['kennung']); array_map('unlink', glob("$dir/ausgang/*.json") ?: []);
$id = $aus(); check($links() === ['offen'], 'kein zweiter'); $tun(['aktion' => 'ausfall-rueck', 'id' => (string)$id]); check($links() === ['offen'], 'Rückgängig lässt ihn stehen');
$aus(); $weiter(181); check(count($ausgang()) === 1 && str_contains($ausgang()[0]['text'], '?pb#' . $code), 'derselbe Link: ' . json_encode($ausgang(), JSON_UNESCAPED_UNICODE));
// Zwei Termine an einem Tag: eine Nachricht, ohne Link
$k = $praxis(); $neu('08:00'); $neu('08:30'); $v = Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14']); check(array_column($v['termine'], 'link') === [false, false] && $v['knapp'] === 0, 'zwei Termine'); $aus(); check($links() === [], 'kein Link');

// ==== SMS scheitert: E-Mail mit demselben Link; scheitert auch die, Telefonliste ohne Link ========================================================
$k = $praxis(); $a = $neu('08:00', MIA); $aus(); $weiter(20); $weiter(20); $weiter(150); preg_match('/#([A-Za-z0-9_-]{22})/', $ausgang()[0]['text'], $m); $ergebnis(false); $weiter(20);
check(count($s = $ausgang()) === 1 && $s[0]['art'] === 'mail' && str_contains($s[0]['text'], '?pb#' . $m[1]) && $links() === ['offen'], json_encode($s, JSON_UNESCAPED_UNICODE));
$ergebnis(false, 'mail'); $weiter(20); check($grund($a) === 'E-Mail ging nicht hinaus' && $links() === ['zurueck'], $grund($a) . json_encode($links())); $niemandVergessen('beides gescheitert');

// ==== Wer die Nummer nur selbst eingetippt hat, bekommt nie einen persönlichen Link; andere Texte auch nicht ========================================
$k = $praxis(); $a = $neu('08:00', $viele(1), ['handy' => '0171 5550001']); Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln(json_encode(['handy' => '+491715550001', 'handy_von' => 'patient']), 'termin'), $a]);
check(!Ausfall::vorschau($k, ['wann' => 'tag', 'von' => '2027-01-14'])['termine'][0]['link'], 'selbst eingetippt'); $aus(); $weiter(20); $weiter(20); $weiter(150); check($links() === [] && str_contains($ausgang()[0]['text'], 'Bitte rufen Sie uns an.'), 'ohne Link');
$k = $praxis(); $neu('08:00'); $aus(mehr: ['weiter' => 'anruf']); check($links() === [], '„Bitte anrufen“ gewählt');
// Für alle online: der eigene Link des Termins, kein Terminlink
$k = $praxis('alle'); $neu('08:00'); $aus(); $weiter(20); $weiter(20); $weiter(150); check($links() === [] && str_contains($ausgang()[0]['text'], '/?pt#'), json_encode($ausgang(), JSON_UNESCAPED_UNICODE));

// ==== Einzeln abgesagt ============================================================================================================================
$k = $praxis(); $a = $neu('08:00', MAX, ['handy' => '0170 1234567']); [$text] = $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => 'praxis']); check($text === 'Termin abgesagt.' && $links() === ['wartet'] && $ausgang() === [], $text . json_encode($links()));
$weiter(20); $weiter(20); check($ausgang() === [] && $weiter(150) === 1 && str_contains($ausgang()[0]['text'], 'Neue Zeit wählen: https://www.example.org/?pb#') && !Ausfall::still($a), 'Absage mit Terminlink');
$k = $praxis(); $a = $neu('08:00'); $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => 'praxis']); $tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]); check($links() === ['zurueck'] && $weiter(200) === 0 && $ausgang() === [] && Termine::eins($k, $a)['stand'] === 'gebucht', 'Rückgängig');
$k = $praxis(); $a = $neu('08:00', MAX, ['handy' => '0170 1234567']); $tun(['aktion' => 'absagen', 'id' => (string)$a, 'von' => 'patient', 'sms' => '1']); check($links() === [] && str_ends_with($ausgang()[0]['text'], 'ist abgesagt. Ihre Praxis Dr. Beispiel'), 'sagt der Patient ab, bekommt er keinen');
check(Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Verweise');

echo "Kalender: Terminlink in der Absage in Ordnung.\n";
