<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Weitere Terminarten auf der Homepage und die Frage vor der Buchung: Einstellung, soll.json, Grenzen, reihum, „nur mit Terminlink“, altes Plugin, Verschieben, Buchung, Rechenzeit.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Absagelink, Aenderlink, Frage, Frei, Klaeren, Oeffnung, Online, OnlineAngebot, OnlineArten, OnlineSoll, Speicher, T2medSperre, Terminarten, Termine, Verschieben, Woerter, Zeit, Zeitsperre};

const AKUT = ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '67', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];
const ALLE = ['online' => 'alle', 'vorlauf_tage' => '14', 'vorlauf_min' => '1440', 'homepage_anteil' => '67', 'gesperrt' => '1'];
$jetzt = Zeit::$jetzt;
$frisch = static function (bool $akut = true) use ($jetzt, &$dir): PraxisherzModul {
    global $wp;
    $dir = einrichten(); mkdir("$dir/homepage", 0770); verbinden($dir);
    Zeit::$jetzt = $jetzt; Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.19.0'];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    if ($akut) Online::speichern($k, 'akut', AKUT, 'Dr. Beispiel'); else Speicher::setzen('woerter_haken', (string)json_encode(['name' => 'Dr. Beispiel', 'zeit' => $jetzt]));
    return $k;
};
$art = static function (string $name, array $zeiten, array $mehr = [], int $dauer = 10) use (&$k): string { $a = Terminarten::speichern($k, '', ['name' => $name, 'dauer' => $dauer] + $mehr); Terminarten::zeitenSpeichern($k, $a, $zeiten); return $a; };
$runde = static function (int $n = 2) use (&$k): void { Online::schritt($k); for ($i = 0; $i < $n; $i++) { bote(); Online::schritt($k); } bote(); };
$nr = static fn(string $a): int => (int)Terminarten::eine($a)['nr'];
$pruef = static fn(): string => md5((string)json_encode(array_diff_key(soll(), array_flip(['folge', 'stand', 'gilt_bis', 'zeit']))));

// ---- Aus: Es bleibt alles, wie es ist ----
$k = $frisch(); $runde();
check(angebot() !== [] && !isset(soll()['arten']) && !isset(soll()['links']) && !isset(soll()['texte']['frage']), 'ohne weitere Terminart keine neuen Felder');
$ohne = array_keys(soll());
$blut = $art('Blutabnahme', ['do' => '8-9', 'mo' => '8-9'], ['hinweis' => 'Bitte nüchtern kommen.']);
$runde();
check(array_keys(soll()) === $ohne, 'eine Terminart, die nicht online ist, sieht niemand: ' . implode(',', array_keys(soll())));

// ---- Einschalten ----
foreach ([['online' => 'x'], [], ['online' => ['alle']]] as $in) scheitert(static fn() => OnlineArten::speichern($k, $blut, $in, 'x'), InvalidArgumentException::class, 'ohne Wahl');
check(str_contains(scheitert(static fn() => OnlineArten::speichern($k, $blut, ['gesperrt' => ''] + ALLE, 'x'), InvalidArgumentException::class, 'Haken'), 'in T2med gesperrt'), 'ohne den Haken geht es nicht an');
check(OnlineArten::weg(Terminarten::eine($blut)) === 'aus', 'und nichts ist gespeichert');
foreach ([['vorlauf_tage' => '15'], ['vorlauf_min' => '15'], ['homepage_anteil' => '34'], ['online_name' => str_repeat('x', 41)], ['vorlauf_tage' => 'a'], ['vorlauf_tage' => ['14']]] as $in) scheitert(static fn() => OnlineArten::speichern($k, $blut, $in + ALLE, 'x'), InvalidArgumentException::class, json_encode($in));
scheitert(static fn() => OnlineArten::speichern($k, 'akut', ALLE, 'x'), InvalidArgumentException::class, 'der Akuttermin bleibt bei „Online buchen“');
$haken = Speicher::wert('woerter_haken'); Speicher::setzen('woerter_haken', '');
check(str_contains(scheitert(static fn() => OnlineArten::speichern($k, $blut, ALLE, 'x'), InvalidArgumentException::class, 'Wörter'), 'ärztlich geprüft'), 'für alle nur mit geprüften Wörtern');
Speicher::setzen('woerter_haken', $haken);
check(OnlineArten::speichern($k, $blut, ['online_name' => "  Blut \n abnehmen "] + ALLE, 'Dr. Beispiel') === 'Blutabnahme ist jetzt online buchbar. Die ersten Zeiten stehen in etwa einer Minute auf der Homepage.', 'an');
$runde();
$a = soll()['arten'];
check(count($a) === 1 && array_keys($a[0]) === ['nr', 'alle', 'name', 'anruf', 'hinweis', 'frage', 'angebot'] && $a[0]['nr'] === $nr($blut) && $a[0]['alle'] === true && $a[0]['name'] === 'Blut abnehmen' && $a[0]['anruf'] === false && $a[0]['hinweis'] === 'Bitte nüchtern kommen.' && $a[0]['frage'] === null, json_encode($a[0], JSON_UNESCAPED_UNICODE));
check(soll()['links'] === [] && soll()['format'] === 1 && soll()['zeigen'] === true && soll()['buchen'] === true, 'Links leer, Format 1');
check(str_starts_with(zeitenVon($nr($blut))[0], '2027-01-14 08:') && end($GLOBALS['wp']['angebot'])['beginn'] <= uhr('2027-01-27', '00:00') && array_keys($a[0]['angebot'][0]) === ['platz', 'beginn', 'ende', 'bis', 'zellen'], json_encode(zeitenVon($nr($blut))));
check($a[0]['angebot'][0]['bis'] === $a[0]['angebot'][0]['beginn'] - 86400, 'buchbar bis zum Tag davor');
check(!array_intersect(array_column(soll()['angebot'], 'platz'), array_column($a[0]['angebot'], 'platz')) && !array_filter(soll()['angebot'], static fn(array $z): bool => $z['ende'] - $z['beginn'] !== 300), 'unter angebot stehen nur Akuttermine');
foreach (['Dr. Beispiel', 'Blutabnahme', $blut] as $x) check(!str_contains((string)json_encode(soll(), JSON_UNESCAPED_UNICODE), $x), "„{$x}“ steht nicht in soll.json");
// Was fehlt, bleibt; der gleiche Name wie innen wird nicht doppelt gespeichert
check(OnlineArten::speichern($k, $blut, ['online' => 'alle', 'online_name' => 'Blutabnahme'], 'x') === 'Gespeichert.' && Terminarten::eine($blut)['online_name'] === '' && (int)Terminarten::eine($blut)['vorlauf_tage'] === 14, 'nur Mitgegebenes ändert sich');
// Neue Terminzeiten erst nach dem Haken
Terminarten::zeitenSpeichern($k, $blut, ['do' => '8-9', 'mo' => '8-9', 'fr' => '8-9']); Speicher::setzen('online_sammel', '0'); $runde();
check(array_filter(zeitenVon($nr($blut)), static fn(string $z): bool => str_starts_with($z, '2027-01-15')) === [], 'Freitag ist noch nicht bestätigt');
check(Online::warum($k, ['2027-01-15'])['2027-01-15'][$blut][uhr('2027-01-15', '08:00')]['wort'] !== '' && in_array('nicht bestätigt', array_column(Online::warum($k, ['2027-01-15'])['2027-01-15'][$blut], 'wort'), true), 'das Team sieht, warum');
OnlineArten::speichern($k, $blut, ALLE, 'Dr. Beispiel'); $runde();
check(array_filter(zeitenVon($nr($blut)), static fn(string $z): bool => str_starts_with($z, '2027-01-15')) !== [], 'nach dem Haken geht Freitag hinaus');

// ---- Nur der Akuttermin aus: Die Kachel „akut krank“ verschwindet, die andere Terminart bleibt ----
Online::speichern($k, 'akut', ['online' => ''] + AKUT, 'x'); $runde();
check(soll()['zeigen'] === false && soll()['buchen'] === true && soll()['angebot'] === [] && zeitenVon($nr($blut)) !== [], 'ohne Akuttermin');
Online::anhalten($k, 'x'); Online::schritt($k);
check(soll()['buchen'] === false && soll()['arten'][0]['angebot'] === [], '„Anhalten“ gilt für alle Terminarten');
Online::weiter($k, false); Online::speichern($k, 'akut', AKUT, 'x'); $runde();

// ---- Buchung einer weiteren Terminart ----
$uhr = substr(zeitenVon($nr($blut))[0], 11);
$b = bucht($uhr, ['anlaesse' => [], 'au' => null, 'beratung' => false, 'text' => ''], '2027-01-14'); Online::schritt($k);
$t = Termine::fuerPatient($k, MAX, true)[0];
check($t['terminart'] === $blut && $t['uhr'] === $uhr && $t['dauer'] === 10 && $t['quelle'] === 'homepage' && in_array($t['stand'], ['gebucht', 'vorgemerkt'], true), json_encode([$t['terminart'], $t['uhr'], $t['stand']]));
check(!in_array('2027-01-14 ' . $uhr, zeitenVon($nr($blut)), true), 'die Zeit ist weg: ' . $uhr . ' ' . json_encode([soll()['frei'], $b, zeitenVon($nr($blut))]));

// ---- Verschieben: nur „für alle“, und nur Zeiten derselben Terminart ----
Verschieben::regeln($blut, ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '1440', 'warn' => '0', 'warn_text' => '']); $runde();
check(soll()['texte']['regeln'][(string)$nr($blut)]['v'] === true, 'für alle: verschieben geht');
OnlineArten::speichern($k, $blut, ['online' => 'link'], 'x'); $runde();
check((soll()['texte']['regeln'][(string)$nr($blut)]['v'] ?? false) === false && !Verschieben::buchbar(Terminarten::eine($blut)), 'nur mit Terminlink: nicht');

// ---- Nur mit Terminlink: ohne Link steht nichts davon auf der Homepage, und nichts ist reserviert ----
check(!isset(soll()['arten']) && Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'angeboten'", [$blut]) === 0, 'öffentlich steht davon nichts');
check(Online::warum($k, ['2027-01-18'])['2027-01-18'][$blut][uhr('2027-01-18', '08:00')]['wort'] === 'nur mit Terminlink', 'das Team sieht „nur mit Terminlink“');
OnlineArten::speichern($k, $blut, ['online' => 'aus'], 'x');
check(!isset(Online::warum($k, ['2027-01-18'])['2027-01-18'][$blut]), 'aus: gar keine Auskunft');

// ---- Altes Plugin: nichts davon geht hinaus, auch keine Reservierung ----
$k = $frisch(); $blut = $art('Blutabnahme', ['do' => '8-9']);
bote(['plugin' => '0.18.0']); Online::schritt($k);
check(OnlineArten::speichern($k, $blut, ALLE, 'x') === 'Gespeichert. Das Plugin auf der Homepage wird aktualisiert. Danach geht es von selbst los.', 'der Hinweis steht da');
Frage::speichern('akut', ['frage_an' => '1', 'frage' => 'Waren Sie schon einmal bei uns in der Praxis?', 'richtig' => 'ja', 'hinweis' => '']);
for ($i = 0; $i < 3; $i++) { bote(['plugin' => '0.18.0']); Online::schritt($k); }
check(!isset(soll()['arten']) && !isset(soll()['texte']['frage']) && angebot() !== [] && Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ?", [$blut]) === 0, 'altes Plugin: soll.json wie heute');
$runde();
check(zeitenVon($nr($blut)) !== [] && soll()['texte']['frage']['richtig'] === 'ja', 'nach der Aktualisierung geht es von selbst los');

// ---- Zwei Terminarten auf einer Person verdrängen sich nicht ----
$k = $frisch(false);
$x = $art('Vorsorge', ['do' => '8-12', 'mo' => '8-12'], [], 20); $y = $art('Beratung', ['do' => '8-12', 'mo' => '8-12'], [], 20);
foreach ([$x, $y] as $a) OnlineArten::speichern($k, $a, ['homepage_anteil' => '50'] + ALLE, 'x');
$runde();
$beide = [count(zeitenVon($nr($x))), count(zeitenVon($nr($y)))];
check(min($beide) >= 5, 'beide haben Zeiten: ' . json_encode($beide));
$b = array_merge(...array_column(soll()['arten'], 'angebot')); $zellen = array_merge(...array_column($b, 'zellen'));
check(count($zellen) === count(array_unique($zellen)), 'keine Zeit steht doppelt da');
check(soll()['zeigen'] === false && soll()['angebot'] === [], 'der Akuttermin muss dafür nicht an sein');

// ---- Grenze: höchstens 240 für alle, nahe Tage zuerst; die 200 des Akuttermins bleiben unberührt ----
$k = $frisch();
$viel = $art('Impfung', array_fill_keys(['mo', 'di', 'do', 'fr'], '7-9'), [], 5);
OnlineArten::speichern($k, $viel, ['vorlauf_tage' => '28'] + ALLE, 'x'); $runde();
$z = zeitenVon($nr($viel)); $tage = array_values(array_unique(array_map(static fn(string $t): string => substr($t, 0, 10), $z)));
check(count($z) === OnlineArten::HOECHSTENS && count(array_filter($z, static fn(string $t): bool => str_starts_with($t, '2027-01-14'))) === 16, count($z) . ' Zeiten, nahe Tage zuerst');
check(count(angebot()) === count(array_filter(Frei::tag('akut', '2027-01-12', Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['online'])), 'der Akuttermin hat seine eigenen');
$spaet = Zeit::plus((string)end($tage), 1); while (!in_array(Zeit::wochentag($spaet), [1, 2, 4, 5], true)) $spaet = Zeit::plus($spaet, 1);
check(in_array('Auf der Homepage stehen schon 240 Zeiten. Diese kommt dazu, sobald dort Platz ist.', array_column(Online::warum($k, [$spaet])[$spaet][$viel], 'satz'), true), 'und das Team sieht, warum');
// Zu groß für die Homepage: Die spätesten weiteren Zeiten bleiben weg, der Akuttermin nie
$kurz = new ReflectionMethod(OnlineArten::class, 'kuerzen');
$riesig = static fn(int $ab, int $n): array => array_map(static fn(int $i): array => ['beginn' => $ab + $i * 600, 'zellen' => array_fill(0, 200, '1.0.5999996')], range(0, $n - 1));
$e = $kurz->invoke(null, [['nr' => 2, 'angebot' => $riesig(1000000, 100)], ['nr' => 3, 'angebot' => $riesig(1000300, 100)]]);
check(strlen((string)json_encode($e)) <= OnlineArten::GROESSE + 200 && count($e[0]['angebot']) > 20 && abs(count($e[0]['angebot']) - count($e[1]['angebot'])) <= 1 && array_is_list($e[1]['angebot']), count($e[0]['angebot']) . '/' . count($e[1]['angebot']));
check($kurz->invoke(null, soll()['arten']) === soll()['arten'], 'sonst bleibt alles');
check(strlen((string)file_get_contents(Online::$austausch . '/soll.json')) < 262144, 'soll.json bleibt klein genug');

// ---- Der Satz „46 Zeiten frei: 23 gehen online“ ----
$k = $frisch(); $blut = $art('Blutabnahme', ['do' => '8-9', 'mo' => '8-9']);
$zahl = OnlineArten::zahlen(Terminarten::eine($blut), Oeffnung::paket($k), 14, 1440);
check($zahl['frei'] === 24 && $zahl['online'] === [33 => 8, 50 => 12, 67 => 16], json_encode($zahl));
OnlineArten::speichern($k, $blut, ['homepage_anteil' => '50'] + ALLE, 'x'); $runde();
check(count(zeitenVon($nr($blut))) === 12, 'und so viele gehen hinaus: ' . count(zeitenVon($nr($blut))));
check(OnlineArten::zahlen(Terminarten::eine($blut), Oeffnung::paket($k), 14, 1440) === $zahl, 'die Zahl bleibt gleich, wenn sie draußen sind');

// ---- Frage vor der Buchung ----
foreach ([[['frage' => ''], 'eintragen'], [['richtig' => 'x'], 'wählen'], [['frage' => str_repeat('a', 121)], '120'], [['hinweis' => str_repeat('a', 161)], '160'], [['frage' => 'Haben Sie Brustschmerzen?'], 'nicht nach Beschwerden'], [['frage' => 'Haben Sie Atemnot oder Husten?'], 'nicht nach Beschwerden']] as [$in, $wort])
    check(str_contains(scheitert(static fn() => Frage::speichern($blut, $in + ['frage_an' => '1', 'frage' => 'Alles gut?', 'richtig' => 'ja', 'hinweis' => '']), InvalidArgumentException::class, json_encode($in, JSON_UNESCAPED_UNICODE)), $wort), $wort);
foreach (Frage::VORSCHLAEGE as [$f, $r, $h]) check(Frage::speichern($blut, ['frage_an' => '1', 'frage' => $f, 'richtig' => $r, 'hinweis' => $h]) === 'Frage gespeichert.' && Frage::fuerHomepage(Terminarten::eine($blut)) === ['text' => $f, 'richtig' => $r, 'hinweis' => $h], $f);
Frage::speichern($blut, ['frage_an' => '1', 'frage' => 'Haben wir das <b> vereinbart', 'richtig' => 'nein', 'hinweis' => '']); $runde();
check(array_column(soll()['arten'], 'frage')[0] === ['text' => 'Haben wir das b vereinbart?', 'richtig' => 'nein', 'hinweis' => Frage::HINWEIS] && !isset(soll()['texte']['frage']), json_encode(soll()['arten'][0]['frage'], JSON_UNESCAPED_UNICODE));
check(Frage::speichern($blut, []) === 'Gespeichert. Vor der Buchung wird nichts gefragt.' && Frage::fuerHomepage(Terminarten::eine($blut)) === [], 'aus');

// ---- Der Dienst rechnet ohne Änderung nur die nächsten zwei Wochen nach; spätere Zeiten bleiben dabei stehen ----
$k = $frisch(); $blut = $art('Blutabnahme', ['do' => '8-9']);
OnlineArten::speichern($k, $blut, ['vorlauf_tage' => '42'] + ALLE, 'x'); $runde();
$vorher = zeitenVon($nr($blut)); Online::schritt($k, false);
check(zeitenVon($nr($blut)) === $vorher && str_starts_with((string)end($vorher), '2027-02-18'), 'späte Zeiten bleiben: ' . end($vorher));
Zeitsperre::setzen(['tag' => '2027-02-18', 'von' => '8:00', 'bis' => '9:00'], 'x'); Online::schritt($k);
check(!array_filter(zeitenVon($nr($blut)), static fn(string $z): bool => str_starts_with($z, '2027-02-18')), 'nach einer Änderung gilt sie auch dort');

// ---- Rechenzeit: fünf Terminarten, drei Monate ----
$k = $frisch();
for ($i = 0; $i < 5; $i++) { $a = $art("Art $i", array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'), [], 15); OnlineArten::speichern($k, $a, ['vorlauf_tage' => '90', 'homepage_anteil' => '50'] + ALLE, 'x'); }
$runde(1);
$messen = static function (bool $ganz) use (&$k): float {
    $best = INF;
    for ($i = 0; $i < 3 && $best > 300; $i++) { if ($ganz) Zeit::$jetzt += 600; bote(); $t = hrtime(true); Online::schritt($k, $ganz); $best = min($best, (hrtime(true) - $t) / 1e6); }
    return $best;
};
$ms = $messen(true); $ms2 = $messen(false);
check($ms < 1000 && $ms2 < 500, sprintf('fünf Terminarten, drei Monate: %.0f ms, ohne Änderung %.0f ms', $ms, $ms2));
printf("Kalender: weitere Terminarten online und Frage vor der Buchung in Ordnung (%.0f ms, ohne Änderung %.0f ms).\n", $ms, $ms2);
