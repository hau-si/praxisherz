<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Höchstzahl am Tag und in der Woche: zählen, Rückfrage fürs Team, 20 gleichzeitige Klicks, online nur der Anteil, spätestes Angebot zurück. Nur erfundene Daten; heute = Dienstag, 12.01.2027.
if (($argv[1] ?? '') === 'lauf') {
    require __DIR__ . '/hilfe.php';
    [, , $dir, $nr, $start] = $argv;
    \PraxisherzKalender\Speicher::$data = "$dir/daten"; $k = modul($dir); \PraxisherzKalender\Speicher::pdo();
    foreach (['Termine', 'Terminarten', 'Frei', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt', 'Obergrenze'] as $c) class_exists('PraxisherzKalender\\' . $c);
    while (microtime(true) < (float)$start) usleep(100);
    // Jeder nimmt eine andere Zeit: Die Kästchen allein hielten hier niemanden auf
    try { echo \PraxisherzKalender\Termine::vergeben($k, ['patient' => ['nachname' => "Beispiel$nr"], 'terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => \PraxisherzKalender\Zeit::uhr(600 + 5 * (int)$nr)], 'x')['id']; }
    catch (\PraxisherzKalender\Belegt $e) { if (!$e->mehr) echo 'falsch'; }
    exit(0);
}
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Absagelink, Belegt, Besetzung, Frei, Oeffnung, Obergrenze, Online, Speicher, Tagesplan, Terminarten, Termine, Zeit};

$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
verbinden($dir, [], [], $texte); $k = modul($dir); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal";
$paket = Oeffnung::paket($k);
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-11, 16-17:45'] + WOCHE);
$neu = static fn(string $tag, string $uhr, array $mehr = []): int => Termine::vergeben($k, $mehr + ['patient' => ['nachname' => 'Beispiel' . $uhr], 'terminart' => 'akut', 'tag' => $tag, 'uhr' => $uhr, 'schon' => 1], 'Carla')['id'];
$frei = static fn(string $t): int => count(array_filter(Frei::tag('akut', $t, $paket)['plaetze'], static fn(array $p): bool => $p['frei']));

// ==== 20 Prozesse gegen 3 am Tag ==========================================================================================
Obergrenze::speichern('akut', ['max_tag' => '3', 'max_woche' => '']);
Speicher::zuruecksetzen();
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-11:45'] + WOCHE); Speicher::zuruecksetzen();
$start = sprintf('%.3f', microtime(true) + 0.8); $p = [];
for ($i = 0; $i < 20; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, (string)$i, $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
$ids = [];
foreach ($p as [$h, $r]) { $aus = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '' && $aus !== 'falsch', "Prozess: $aus $f"); if ($aus !== '') $ids[] = (int)$aus; }
check(count($ids) === 3 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = '2027-01-14'") === 3, '20 zugleich: ' . count($ids) . ' statt 3');

// ==== Zählen ==============================================================================================================
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-11, 16-17'] + WOCHE);
$text = 'An diesem Tag sind schon 3 von 3 vergeben.';
$platz = static fn(string $t, string $u): array => array_values(array_filter(Frei::tag('akut', $t, $paket)['plaetze'], static fn(array $p): bool => $p['uhr'] === $u))[0];
check($frei('2027-01-14') === 0 && ($x = $platz('2027-01-14', '16:30'))['mehr'] && $x['grund'] === Frei::VOLL && Frei::mehrText($x) === $text, 'Vor- und Nachmittag zusammen');
try { $neu('2027-01-14', '16:30'); check(false, 'ohne Rückfrage'); } catch (Belegt $e) { check($e->mehr && !$e->einschieben && $e->getMessage() === $text, $e->getMessage()); }
$vierter = $neu('2027-01-14', '16:30', ['mehr' => 1]);
check(!Termine::eins($k, $vierter)['eingeschoben'] && Obergrenze::rest('akut', '2027-01-14') === ['tag' => -1, 'woche' => null, 'text' => 'An diesem Tag sind schon 4 von 3 vergeben.'], 'bewusst mehr');
// Verlegen: am selben Tag geht es auch bei Überzahl, an einen vollen Tag nicht
$vierter = Termine::verlegen($k, $vierter, ['tag' => '2027-01-14', 'uhr' => '16:35'], 'Carla')['id'];
check(Obergrenze::rest('akut', '2027-01-14', $vierter)['text'] === '' && Obergrenze::rest('akut', '2027-01-14')['tag'] === -1, 'im selben Tag');
$d = $neu('2027-01-15', '10:00');
try { Termine::verlegen($k, $d, ['tag' => '2027-01-14', 'uhr' => '16:45'], 'Carla'); check(false, 'an den vollen Tag'); } catch (Belegt $e) { check($e->mehr, 'Rückfrage beim Verlegen'); }
// Abgesagt zählt nicht, eingeschoben schon, eine andere Terminart nicht
Termine::absagen($k, $vierter, 'Carla'); Termine::absagen($k, $ids[0], 'Carla');
check($frei('2027-01-14') > 0 && Obergrenze::rest('akut', '2027-01-14')['tag'] === 1, 'abgesagt zählt nicht');
$neu('2027-01-14', '12:30', ['einschieben' => 1]);
check($frei('2027-01-14') === 0, 'eingeschoben zählt');
$andere = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]);
Terminarten::zeitenSpeichern($k, $andere, ['do' => '8-9']);
check(count(array_filter(Frei::tag($andere, '2027-01-14', $paket)['plaetze'], static fn(array $p): bool => $p['frei'])) === 6 && Obergrenze::rest($andere, '2027-01-14') === ['tag' => null, 'woche' => null, 'text' => ''], 'andere Terminart ohne Grenze');
Terminarten::speichern($k, $andere, ['aktiv' => 0]);
// Zurückholen und „Rückgängig“ fragen nicht nach der Grenze
Termine::zurueckholen($k, $ids[0], 'Carla'); check(Obergrenze::rest('akut', '2027-01-14')['tag'] === -1, 'zurückgeholt'); Termine::absagen($k, $ids[0], 'Carla');

// Woche: Montag bis Sonntag, über den Sonntag hinweg neu
Obergrenze::speichern('akut', ['max_tag' => '', 'max_woche' => '4']);
check(Obergrenze::rest('akut', '2027-01-11')['woche'] === 0 && Obergrenze::rest('akut', '2027-01-17')['text'] === 'In dieser Woche sind schon 4 von 4 vergeben.' && Obergrenze::rest('akut', '2027-01-18')['woche'] === 4 && $frei('2027-01-15') === 0 && $frei('2027-01-18') === 12, 'Woche');
check(Obergrenze::rest('akut', '2027-01-13', $d)['woche'] === 1, 'in derselben Woche verlegen');
Obergrenze::speichern('akut', ['max_tag' => '9', 'max_woche' => '4']);
check($platz('2027-01-15', '10:30')['voll'] === 'In dieser Woche sind schon 4 von 4 vergeben.', 'die Grenze, die erreicht ist');

foreach ([['max_tag' => '0'], ['max_tag' => '201'], ['max_woche' => '1000'], ['max_tag' => 'x'], ['max_tag' => '-1'], ['max_tag' => '3.5']] as $in) scheitert(fn() => Obergrenze::speichern('akut', $in), InvalidArgumentException::class, json_encode($in));
scheitert(fn() => Obergrenze::speichern('weg', []), InvalidArgumentException::class, 'unbekannte Terminart');
Obergrenze::speichern('akut', ['max_tag' => ' ']); check(Obergrenze::wert(Terminarten::eine('akut')) === 'ohne Grenze', 'leer = ohne Grenze');

// ==== Online ==============================================================================================================
mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Absagelink::setzen(true);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
$runden = static function (int $n = 3) use ($k): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); };
$aus = static fn(string $von, string $bis): array => array_map(static fn(array $z): string => $z['tag'] . ' ' . Zeit::uhrVon((int)$z['beginn']), Speicher::zeilen("SELECT tag, beginn FROM online WHERE stand = 'angeboten' AND tag BETWEEN ? AND ? ORDER BY beginn", [$von, $bis]));
Online::schritt($k); $runden();
check(count(angebot('2027-01-19')) === 6, 'ohne Grenze jede zweite');
Obergrenze::speichern('akut', ['max_tag' => '3']); Online::schritt($k); $runden(4);
check(angebot('2027-01-19') === ['10:05'] && $frei('2027-01-19') === 11, '3 am Tag, jede zweite: genau eine geht online, das Team sieht freie Zeiten: ' . implode(' ', angebot('2027-01-19')) . ' ' . $frei('2027-01-19'));
$w = Online::warum($k, ['2027-01-19'], $paket)['2027-01-19']['akut'];
check($w[uhr('2027-01-19', '10:15')]['satz'] === 'Von der Höchstzahl geht nur ein Teil online. Der ist schon draußen.', json_encode($w[uhr('2027-01-19', '10:15')], JSON_UNESCAPED_UNICODE));
// Online Angebotenes zählt: Nach zwei Terminen fragt der Kalender nach; vergibt das Team bewusst mehr, geht das Angebot zurück
$neu('2027-01-19', '10:00'); $neu('2027-01-19', '10:10');
check(Obergrenze::rest('akut', '2027-01-19')['text'] === '2 vergeben und 1 online angeboten, höchstens 3 am Tag.' && count(angebot('2027-01-19')) === 1, 'Text mit Angebot');
$neu('2027-01-19', '10:20', ['mehr' => 1]); Online::schritt($k); $runden(4);
check(angebot('2027-01-19') === [] && Obergrenze::rest('akut', '2027-01-19')['text'] === 'An diesem Tag sind schon 3 von 3 vergeben.', 'spätestes Angebot zurück');
$w = Online::warum($k, ['2027-01-19'], $paket)['2027-01-19']['akut'];
check($w[uhr('2027-01-19', '10:15')]['satz'] === 'An diesem Tag sind schon 3 von 3 vergeben. Mehr geht auch online nicht hinaus.', $w[uhr('2027-01-19', '10:15')]['satz']);
// Mehrere draußen, eine zu viel: Die späteste geht zurück
Obergrenze::speichern('akut', ['max_tag' => '6']); Online::schritt($k); $runden(4);
check(angebot('2027-01-21') === ['10:05', '10:15', '10:25'], 'die Hälfte von 6: ' . implode(' ', angebot('2027-01-21')));
foreach (['10:00', '10:10', '10:20'] as $u) $neu('2027-01-21', $u);
check(count(angebot('2027-01-21')) === 3, 'genau voll'); $neu('2027-01-21', '10:30', ['mehr' => 1]); Online::schritt($k); $runden(4);
check(angebot('2027-01-21') === ['10:05', '10:15'], 'nur die späteste: ' . implode(' ', angebot('2027-01-21')));
// Woche: 10 in der Woche, Hälfte online = 5, die frühesten bleiben; eine zu viel nimmt die späteste der Woche zurück, nicht je Tag eine
$woche = ['2027-01-25 10:05', '2027-01-25 10:15', '2027-01-25 10:25', '2027-01-26 10:05', '2027-01-26 10:15'];
Obergrenze::speichern('akut', ['max_woche' => '10']); Online::schritt($k); $runden(5);
check($aus('2027-01-25', '2027-01-31') === $woche, 'Woche: ' . implode(', ', $aus('2027-01-25', '2027-01-31')));
foreach (['10:00', '10:10', '10:20', '10:30', '10:40'] as $u) $neu('2027-01-25', $u);
$neu('2027-01-28', '10:00', ['mehr' => 1]); Online::schritt($k); $runden(5);
check($aus('2027-01-25', '2027-01-31') === array_slice($woche, 0, 4), 'nur die späteste der Woche: ' . implode(', ', $aus('2027-01-25', '2027-01-31')));
$w = Online::warum($k, ['2027-01-26'], $paket)['2027-01-26']['akut'];
check(str_contains($w[uhr('2027-01-26', '10:15')]['satz'], 'höchstens 10 in der Woche. Mehr geht auch online nicht hinaus.'), json_encode($w[uhr('2027-01-26', '10:15')], JSON_UNESCAPED_UNICODE));
check(!preg_match('/max|höchst|grenze/i', (string)json_encode(array_diff_key(soll(), ['texte' => 1]), JSON_UNESCAPED_UNICODE)), 'nach außen steht nie eine Grenze');
// Anteil einer kleinen Höchstzahl kann null sein: lieber keine als die letzte
Obergrenze::speichern('akut', ['max_tag' => '1']); Online::schritt($k); $runden(5);
check($aus('2027-01-13', '2027-01-26') === [], 'höchstens 1 am Tag: bleibt beim Team');

// ==== Seiten ==============================================================================================================
Zeit::$jetzt = uhr('2027-01-12', '10:02'); Obergrenze::speichern('akut', []);
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|button|a|label)\b[^>]*>/', ' ', substr($h, (int)strpos($h, '<main')))), ENT_QUOTES)));
$h = anfrage('/einstellungen?art=akut&mehr=hoechstzahl')['html'];
check(str_contains($klar($h), 'Höchstzahl ohne Grenze Höchstens am Tag Höchstens in der Woche Leer = ohne Grenze.') && preg_match('/<details class="kal-mehr" id="hoechstzahl" open>/', $h) === 1 && str_contains($h, 'name="max_tag"') && str_contains($h, 'name="max_woche"') && str_contains($h, 'value="art-hoechstzahl"'), $klar($h));
$a = $tun(['aktion' => 'art-hoechstzahl', 'art' => 'akut', 'mehr' => 'hoechstzahl', 'max_tag' => '3', 'max_woche' => '10']);
check(str_starts_with($a['ort'], '/kalender/einstellungen?art=akut&mehr=hoechstzahl') && str_ends_with($a['ort'], '#hoechstzahl'), $a['ort']);
$h = $klar(anfrage('/einstellungen?art=akut&mehr=hoechstzahl')['html']);
check(str_contains($h, 'Höchstzahl 3 am Tag, 10 in der Woche') && str_contains($h, '12 Zeiten am Montag, höchstens 3 werden vergeben. Davon geht höchstens 1 online. 60 Zeiten in der Woche, höchstens 10 werden vergeben. Davon gehen höchstens 5 online.'), $h);
$probe = static fn(array $in): string => trim(strip_tags(((array)json_decode(anfrage('/zeiten-probe', $in + ['aktion' => 'art-hoechstzahl', 'art' => 'akut'], 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF])['html'], true))['texte']['grenze'] ?? 'nichts'));
check($probe(['max_tag' => '40', 'max_woche' => '']) === 'Es passen nur 12 an einen Tag. Die Grenze wirkt so nicht.' && $probe(['max_tag' => '0']) === 'Höchstens am Tag: bitte 1 bis 200 oder leer lassen.' && $probe([]) === '' && str_ends_with($probe(['max_tag' => '1']), 'höchstens 1 wird vergeben. Davon geht keine online.'), 'Vorschau: ' . $probe(['max_tag' => '1']));
Speicher::tun('UPDATE terminarten SET online = 0');
check($probe(['max_tag' => '3']) === '12 Zeiten am Montag, höchstens 3 werden vergeben.Mehr geht nur mit Rückfrage.', $probe(['max_tag' => '3']));
check($tun(['aktion' => 'art-hoechstzahl', 'art' => 'akut', 'max_tag' => '5'], 'kalender')['ort'] !== '' && Terminarten::eine('akut')['max_tag'] == 3, 'nur mit dem Recht „einstellen“');
// Tagesliste: volle Zeiten als eine Zeile, Vergeben mit Rückfrage
$h = anfrage('/?tag=2027-01-19')['html'];
check(preg_match('/10:25 bis 11:00 Höchstzahl erreicht 7 Zeiten Trotzdem eintragen/', $klar($h)) === 1, $klar($h));
check(str_contains($klar(anfrage('/vergeben?art=akut&beginn=' . uhr('2027-01-19', '10:25'))['html']), 'An diesem Tag sind schon 3 von 3 vergeben. Trotzdem um 10:25 vergeben.'), 'Rückfrage');
check(Tagesplan::tag($k, '2027-01-19', $paket)['zahlen']['frei'] === 0, 'nichts mehr frei');
echo "Kalender: Höchstzahl am Tag und in der Woche in Ordnung.\n";
