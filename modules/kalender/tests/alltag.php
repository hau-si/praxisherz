<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Alltag: einzelne Zeiten sperren, Luft lassen, Uhrzeit für die Freigabe und die Auskunft „warum nicht online?“. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Aktionen, Belegt, Frei, Oeffnung, Online, Pflege, Rueckgaengig, Speicher, Tagesplan, Tagessperre, Terminarten, Termine, Terminzeiten, Wunsch, Zeit, Zeitsperre};

$dir = einrichten();
$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
verbinden($dir, [], [], $texte);
Speicher::$data = "$dir/daten";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$jetzt = Zeit::$jetzt;
const DI = '2027-01-12';
function frei(string $tag = DI, string $art = 'akut'): array { return array_values(array_map(static fn(array $p): string => $p['uhr'], array_filter(Frei::tag($art, $tag, Oeffnung::paket($GLOBALS['k']))['plaetze'], static fn(array $p): bool => $p['frei']))); }
function grund(string $uhr, string $tag = DI): string { return array_column(Frei::tag('akut', $tag, Oeffnung::paket($GLOBALS['k']))['plaetze'], 'grund', 'uhr')[$uhr]; }
function neu(string $uhr, string $tag = DI, array $mehr = []): int { return Termine::vergeben($GLOBALS['k'], $mehr + ['terminart' => 'akut', 'tag' => $tag, 'uhr' => $uhr, 'patient' => ['nachname' => 'Beispiel' . $uhr]], 'Carla Muster')['id']; }
$sperren = static fn(string $von, string $bis, array $mehr = []): array => Zeitsperre::setzen($mehr + ['tag' => DI, 'von' => $von, 'bis' => $bis], 'Carla Muster');

// ==== 1. Zeit sperren =================================================================================================
$da = neu('10:20');
$weg = neu('10:30'); Termine::absagen($k, $weg, 'x');
foreach ([['von' => '10:40', 'bis' => '10:20'], ['von' => 'x', 'bis' => '10:20'], ['von' => '10:20', 'bis' => ''], ['von' => '8:00', 'bis' => '8:30'], ['von' => '10:00', 'bis' => '25:00'], ['tag' => '2027-01-11'], ['tag' => '2027-01-16'], ['tag' => '2029-01-16'], ['wie' => 'woche', 'bis_tag' => '2027-01-11'], ['wie' => 'woche', 'bis_tag' => 'bald']] as $falsch)
    scheitert(fn() => $sperren('10:20', '10:40', $falsch), InvalidArgumentException::class, 'geprüft: ' . json_encode($falsch));
check(Speicher::zahl('SELECT COUNT(*) FROM zeitsperren') === 0 && count(frei()) === 11, 'nichts halb gespeichert');
check(Zeitsperre::vorschau(['tag' => DI, 'von' => '10:20', 'bis' => '10:40']) === '1 Termin liegt darin und bleibt: 10:20.', 'vorher genannt: ' . Zeitsperre::vorschau(['tag' => DI, 'von' => '10:20', 'bis' => '10:40']));
$zeitenDatei = (string)file_get_contents("$dir/arbeitsplatz/terminzeiten.json") ?: json_encode(glob("$dir/arbeitsplatz/*"));
$s = $sperren('10:20', '10:40', ['grund' => " Team\nbesprechung "]);
check($s['neu'] && $sperren('10:20', '10:40', ['grund' => 'Pause']) === ['id' => $s['id'], 'neu' => false], 'zweimal geklickt: eine Sperre');
check(frei() === ['10:00', '10:05', '10:10', '10:15', '10:40', '10:45', '10:50', '10:55'], 'gesperrt: ' . implode(' ', frei()));
check(grund('10:25') === 'gesperrt: Team besprechung' && grund('10:20') === 'belegt' && Termine::eins($k, $da)['stand'] === 'gebucht', 'vergebener Termin bleibt, Grund steht da: ' . grund('10:25'));
check(frei('2027-01-19') === frei('2027-01-26') && count(frei('2027-01-19')) === 12, 'nur dieses Mal');
$plan = Tagesplan::tag($k, DI);
$z = array_values(array_filter($plan['zeilen'], static fn(array $z): bool => $z['typ'] === 'sperre'));
check(count($z) === 1 && $z[0]['uhr'] === '10:20' && $z[0]['spanne'] === '10:20–10:40' && $z[0]['grund'] === 'Team besprechung' && !array_filter($plan['zeilen'], static fn(array $z): bool => $z['typ'] === 'frei' && in_array($z['uhr'], ['10:25', '10:30', '10:35'], true)) && $plan['zahlen']['frei'] === 8, 'eine zusammengefasste Zeile');
check(array_column($plan['zeilen'], 'typ', 'uhr')['10:20'] === 'termin' && array_search($z[0], $plan['zeilen'], true) < array_search('termin', array_column($plan['zeilen'], 'typ'), true), 'die Sperre steht vor dem Termin darin');
// Nie vorgeschlagen: nächste Zeiten, Wunschzeit; bewusst einschieben geht mit der vorhandenen Rückfrage
Zeit::$jetzt = uhr(DI, '10:21');
check(array_column(Frei::naechste('akut', Oeffnung::paket($k), 2), 'uhr') === ['10:40', '10:45'], 'nächste freie Zeit hinter der Sperre');
$v = Frei::vorschlaege('akut', Oeffnung::paket($k)); $erste = Frei::naechste('akut', Oeffnung::paket($k), 1)[0];
check(count($v) === 3 && $v[0]['beginn'] === $erste['beginn'] && count(array_unique(array_column($v, 'tag'))) === 3, 'Verschieben: drei Tage: ' . json_encode(array_map(static fn(array $p): string => $p['tag'] . ' ' . $p['uhr'], $v)));
$n = Frei::vorschlaege('akut', Oeffnung::paket($k), '', 0, 0, $v[0]['beginn'], $v[2]);
check($n[0] === $v[2] && !in_array($v[0]['beginn'], array_column($n, 'beginn'), true) && count(array_unique(array_column($n, 'tag'))) === 3, 'gewählte Zeit steht vorn, die eigene fehlt');
foreach (['', 'vm', 'nm'] as $h) {
    // Gegenprobe mit allen freien Zeiten: nachmittags nur, wenn es das innerhalb von 14 Tagen gibt
    $alle = Frei::naechste('akut', Oeffnung::paket($k), 100000, '', $h); $da = [];
    foreach ($v = Frei::vorschlaege('akut', Oeffnung::paket($k), $h) as $p) { check(in_array($p['beginn'], array_column($alle, 'beginn'), true), 'ist frei'); $da[$p['uhr'] < '12:00' ? 'vm' : 'nm'] = true; }
    $bald = array_filter($alle, static fn(array $p): bool => $p['tag'] <= Zeit::plus($alle[0]['tag'], 14));
    if ($h === '' && array_filter($bald, static fn(array $p): bool => $p['uhr'] >= '12:00' && $p['tag'] > $alle[0]['tag'])) check(count($da) === 2, 'vor- und nachmittags gemischt');
    check(count($v) === min(3, count($alle)), "so viele wie möglich ($h)");
}
check(!str_contains(json_encode(Wunsch::suchen('akut', Oeffnung::paket($k), 'heute', '', [], 0)), '"10:25"'), 'Wunschzeit kennt die Sperre');
Zeit::$jetzt = $jetzt;
try { neu('10:25'); check(false, 'in der Sperre vergeben'); } catch (Belegt $e) { check($e->einschieben && !$e->mehr && str_contains($e->getMessage(), 'gesperrt: Team besprechung'), $e->getMessage()); }
scheitert(fn() => neu('10:25', DI, ['mehr' => 1]), Belegt::class, '„mehr“ hilft nicht über die Sperre');
$ein = neu('10:25', DI, ['einschieben' => 1]);
check(Termine::eins($k, $ein)['eingeschoben'] && !Termine::klaeren($k), 'bewusst eingeschoben, nichts zu klären');
Termine::absagen($k, $ein, 'x');
Termine::zurueckholen($k, $weg, 'x');
check(Termine::eins($k, $weg)['stand'] === 'gebucht', '„Rückgängig“ einer Absage geht auch in der Sperre');
check(((string)file_get_contents("$dir/arbeitsplatz/terminzeiten.json") ?: json_encode(glob("$dir/arbeitsplatz/*"))) === $zeitenDatei, 'Öffnungszeiten, Homepage und Telefonansage erfahren nichts');
// Rückgängig: über die Knöpfe
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$a = $tun(['aktion' => 'zeit-freigeben', 'id' => (string)$s['id'], 'von_tag' => DI]);
check($a === ['Zeit freigegeben.', '/?tag=' . DI] && count(frei()) === 10 && Rueckgaengig::offen($k, 'carla')['text'] === 'Di 12.01., 10:20–10:40 wieder frei.', 'freigegeben: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
scheitert(fn() => $tun(['aktion' => 'zeit-freigeben', 'id' => (string)$s['id']]), InvalidArgumentException::class, 'zweimal freigeben');
$a = $tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id'], 'zurueck' => DI]);
check(str_contains($a[0], 'wieder gesperrt') && count(frei()) === 8, 'Freigeben zurückgenommen');
scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => '99']), InvalidArgumentException::class, 'fremdes „Rückgängig“');
// Freigegeben, jemand anderes sperrt dieselbe Zeit neu: „Rückgängig“ macht daraus keine zweite Sperre
$tun(['aktion' => 'zeit-freigeben', 'id' => (string)$s['id'], 'von_tag' => DI]);
$s = $sperren('10:20', '10:40', ['grund' => 'Team besprechung']);
scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]), InvalidArgumentException::class, 'inzwischen neu gesperrt');
check($s['neu'] && Speicher::zahl('SELECT COUNT(*) FROM zeitsperren WHERE weg = 0') === 1 && $sperren('10:25', '10:35') === ['id' => $s['id'], 'neu' => false], 'eine Sperre, auch wenn jemand einen Teil davon noch einmal sperrt');
$a = $tun(['aktion' => 'zeit-sperren', 'tag' => DI, 'von' => '10:50', 'bis' => '11:00', 'seite' => 'woche']);
check($a === ['Zeit gesperrt.', '/woche?tag=' . DI] && grund('10:55') === 'gesperrt' && Rueckgaengig::offen($k, 'carla')['text'] === 'Di 12.01., 10:50–11:00 gesperrt.', 'ohne Grund: ' . json_encode($a));
$tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]);
check(grund('10:55') === '', 'Sperren zurückgenommen');
check($tun(['aktion' => 'zeit-sperren', 'tag' => DI, 'von' => '10:20', 'bis' => '10:40'])[0] === 'Diese Zeit ist schon gesperrt.' && Rueckgaengig::offen($k, 'carla') === null, 'nichts Neues: nichts zum Zurücknehmen');
foreach (['zeit-sperren', 'zeit-freigeben'] as $x) scheitert(fn() => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => 'einstellen']), ['aktion' => $x], 'x', 'x'), InvalidArgumentException::class, 'nur mit dem Recht „kalender“');

// ---- Jede Woche: bis zu einem Datum, einmal ausnehmen, ganz freigeben
Speicher::tun('DELETE FROM zeitsperren');
$do = neu('10:10', '2027-01-21');
$w = ['tag' => '2027-01-14', 'von' => '10:00', 'bis' => '10:15', 'wie' => 'woche', 'bis_tag' => '2027-02-04', 'grund' => 'Hausbesuch'];
check(Zeitsperre::vorschau($w) === '1 Termin liegt darin und bleibt: Do 21.01. 10:10.', 'auch spätere Wochen: ' . Zeitsperre::vorschau($w));
$s = Zeitsperre::setzen($w, 'Carla Muster')['id'];
$zahl = static fn(): array => array_map(static fn(string $t): int => count(frei($t)), ['2027-01-14', '2027-01-15', '2027-01-21', '2027-02-04', '2027-02-11']);
check($zahl() === [9, 12, 9, 9, 12], 'jede Woche bis zum 4. Februar: ' . json_encode($zahl()));
check(Zeitsperre::freigeben($s, '2027-01-21') === '2027-01-21' && $zahl() === [9, 12, 11, 9, 12], 'nur dieses Mal frei: ' . json_encode($zahl()));
scheitert(fn() => Zeitsperre::freigeben($s, '2027-01-21'), InvalidArgumentException::class, 'dort schon frei');
$l = Zeitsperre::kommende();
check(count($l) === 1 && $l[0]['aus'] === ['2027-01-21'] && Zeitsperre::wann($l[0]) === 'jeden Donnerstag ab 14.01. bis 04.02.2027', 'Liste: ' . Zeitsperre::wann($l[0]));
Zeitsperre::zurueck($s, false, '2027-01-21');
check($zahl() === [9, 12, 9, 9, 12], 'Ausnahme zurückgenommen');
Zeitsperre::freigeben($s);
check($zahl() === [12, 12, 11, 12, 12] && Zeitsperre::kommende() === [], 'ganz freigegeben');
// Sommerzeit: Die Uhrzeit gilt, nicht der Zeitpunkt
Zeitsperre::setzen(['tag' => '2027-03-23', 'von' => '10:00', 'bis' => '10:30', 'wie' => 'woche'], 'x');
check(frei('2027-03-23')[0] === '10:30' && frei('2027-03-30')[0] === '10:30', 'vor und nach der Zeitumstellung dieselbe Uhrzeit');
// Zwei Terminarten, zwei Sperren, die sich überschneiden; eine Zeit, die nur hineinreicht, ist auch gesperrt
$gross = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => 20]);
Terminarten::zeitenSpeichern($k, $gross, ['mi' => '9-10']);
$sperren('09:25', '09:30', ['tag' => '2027-01-13']); $sperren('09:25', '09:35', ['tag' => '2027-01-13', 'grund' => 'Pause']);
check(frei('2027-01-13', $gross) === ['09:00', '09:40'], 'auch die lange Terminart: ' . implode(' ', frei('2027-01-13', $gross)));
// Tag gesperrt oder geschlossen geht vor
Tagessperre::setzen('2027-01-13', true, 'x');
check(array_unique(array_column(Frei::tag($gross, '2027-01-13', Oeffnung::paket($k))['plaetze'], 'grund')) === [Tagessperre::GRUND], 'der ganze Tag geht vor');
Tagessperre::setzen('2027-01-13', false, 'x');
// Aufräumen
Zeit::$jetzt = uhr('2027-01-14', '03:00'); Pflege::loeschen();
check(array_column(Speicher::zeilen('SELECT ab FROM zeitsperren'), 'ab') === ['2027-03-23'] && Speicher::zahl('SELECT COUNT(*) FROM zeitsperren_aus') === 0, 'Pflege: nur, was noch kommt, bleibt');
Zeit::$jetzt = $jetzt;
Speicher::tun('DELETE FROM zeitsperren'); Terminarten::speichern($k, $gross, ['aktiv' => 0]);

// ==== 2. Luft lassen ==================================================================================================
$mi = '2027-01-26';                                                                                 // ein Dienstag ohne Termine
foreach (['2', '13', 'x', '-1'] as $falsch) scheitert(fn() => Terminarten::speichern($k, 'akut', ['luft' => $falsch]), InvalidArgumentException::class, "Luft $falsch");
check((int)Terminarten::eine('akut')['luft'] === 0 && count(frei($mi)) === 12, 'Vorgabe aus');
Terminarten::speichern($k, 'akut', ['luft' => '5']);
$luft = static fn(string $tag): array => array_values(array_map(static fn(array $p): string => $p['uhr'], array_filter(Frei::tag('akut', $tag, Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['luft'])));
check($luft($mi) === ['10:25', '10:55'] && count(frei($mi)) === 10 && Frei::luftZeiten(Terminarten::eine('akut'), 600, 660) === ['zahl' => 12, 'luft' => ['10:25', '10:55']], 'nach je fünf eine: ' . implode(' ', $luft($mi)));
for ($m = 600; $m < 625; $m += 5) neu(Zeit::uhr($m), $mi);
check($luft($mi) === ['10:25', '10:55'] && Frei::naechste('akut', Oeffnung::paket($k), 1, $mi)[0]['uhr'] === '10:30', 'liegt fest, egal was vergeben ist, und ist nie der Vorschlag');
try { neu('10:25', $mi); check(false, 'Luft ohne Rückfrage vergeben'); } catch (Belegt $e) { check($e->mehr && !$e->einschieben && $e->getMessage() === 'Diese Zeit soll als Luft frei bleiben.', $e->getMessage()); }
$t = Termine::eins($k, neu('10:25', $mi, ['mehr' => 1]));
check(!$t['eingeschoben'] && $t['trotz'] === '' && !Termine::klaeren($k), 'mit Rückfrage ein ganz gewöhnlicher Termin');
check($luft($mi) === ['10:25', '10:55'] && grund('10:25', $mi) === 'belegt', 'vergebene Luft wandert nicht weiter');
$p = Tagesplan::tag($k, $mi);
check($p['zahlen']['luft'] === 1 && $p['zahlen']['frei'] === 5 && array_values(array_filter($p['zeilen'], static fn(array $z): bool => $z['typ'] === 'frei' && $z['mehr']))[0]['luft'], 'Tagesplan nennt die Luft: ' . json_encode($p['zahlen']));
// Kürzerer Takt als Dauer: Was in die Luft hineinreicht, bleibt auch frei; zu kurzer Zeitraum: keine Luft
$x = ['dauer' => 20, 'takt' => 10, 'luft' => 3];
check(Frei::luftZeiten($x, 600, 720)['luft'] === ['10:50', '11:00', '11:10'], 'überlappende Zeiten: ' . implode(' ', Frei::luftZeiten($x, 600, 720)['luft']));
check(Frei::luftZeiten(['dauer' => 5, 'takt' => 5, 'luft' => 5], 600, 625)['luft'] === [] && Frei::luftZeiten(['dauer' => 20, 'takt' => 20, 'luft' => 12], 600, 660)['luft'] === [], 'zu kurz für Luft');
check(Frei::luftZeiten($x, 600, 670)['luft'] === [], 'eine Luft, die nicht mehr ganz hineinpasst, zählt nicht');
// Mit Höchstzahl zusammen: Dann fragt das Programm nach der Höchstzahl
Terminarten::zeitenSpeichern($k, 'akut', WOCHE, 6);
try { neu('10:55', $mi); check(false, 'über die Höchstzahl'); } catch (Belegt $e) { check($e->mehr && str_contains($e->getMessage(), 'Höchstzahl'), $e->getMessage()); }
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ==== 6. Freigabe zu einer festen Uhrzeit =============================================================================
$akut = static fn(string $wie, int $uhr): array => ['freigabe' => $wie, 'freigabe_uhr' => $uhr] + Terminarten::eine('akut');
check(Online::freigabe($akut('sofort', 1080), '2027-01-13') === 0, 'sofort');
check(Online::freigabe($akut('abend', 1080), '2027-01-18') === uhr('2027-01-17', '18:00'), 'Montag: Sonntagabend');
check(Online::freigabe($akut('tag', 420), '2027-01-18') === uhr('2027-01-18', '07:00'), 'am selben Tag');
check(date('c', Online::freigabe($akut('abend', 1080), '2027-03-28')) === date('c', strtotime('2027-03-27T17:00:00Z')) && Online::freigabe($akut('abend', 1080), '2027-03-29') === strtotime('2027-03-28T16:00:00Z'), 'Sommerzeit: 18 Uhr Ortszeit');
check(Online::freigabe($akut('tag', 150), '2027-03-28') === strtotime('2027-03-28T01:30:00Z') && Online::freigabe($akut('tag', 150), '2027-10-31') === strtotime('2027-10-31T02:30:00Z'), 'Uhrzeit, die es nicht oder zweimal gibt: eine Stunde später');

mkdir("$dir/homepage", 0770);
Online::$austausch = "$dir/homepage";
Speicher::tun("DELETE FROM zeitsperren");
$ein = ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'gesperrt' => '1', 'woerter' => '1'];
foreach ([['freigabe' => 'bald'], ['freigabe' => 'abend', 'freigabe_abend' => '25:00'], ['freigabe' => 'tag', 'freigabe_tag' => '']] as $falsch) scheitert(fn() => Online::speichern($k, 'akut', $falsch + $ein, 'x'), InvalidArgumentException::class, 'geprüft: ' . json_encode($falsch));
$paket = static fn(): array => Oeffnung::paket($GLOBALS['k']);
$warum = static fn(string $tag = DI): array => array_combine(array_map(Zeit::uhrVon(...), array_keys($w = Online::warum($GLOBALS['k'], [$tag], Oeffnung::paket($GLOBALS['k']))[$tag]['akut'] ?? [])), array_column($w, 'wort'));
check(Online::warum($k, [DI], $paket()) === [], 'ohne „Online buchen“ keine Auskunft');
Terminarten::speichern($k, 'akut', ['luft' => '0']);
Online::speichern($k, 'akut', $ein, 'Dr. Beispiel');
$a = Terminarten::eine('akut');
check([$a['freigabe'], (int)$a['freigabe_uhr']] === ['abend', 1080], 'Vorgabe: am Abend vorher ab 18 Uhr');
check($warum()['10:35'] === 'wartet auf Homepage' && $warum()['10:10'] === 'bleibt fürs Team', 'ohne Kontakt: ' . json_encode($warum(), JSON_UNESCAPED_UNICODE));
$takt = static function (string $tag, string $uhr) use ($k): void { Zeit::$jetzt = uhr($tag, $uhr); bote(); Online::schritt($k); bote(); Online::schritt($k); bote(); };
$takt(DI, '09:10');
check(angebot() !== [] && angebot('2027-01-13') === [], 'heute gleich online, morgen noch nicht: ' . implode(' ', angebot()));
check($warum('2027-01-13')['08:05'] === 'ab 18 Uhr online' && $warum('2027-01-13')['08:00'] === 'bleibt fürs Team' && $warum('2027-01-14')['10:05'] === 'noch nicht online', json_encode($warum('2027-01-13'), JSON_UNESCAPED_UNICODE));
$takt(DI, '17:59');
check(angebot('2027-01-13') === [], 'eine Minute vor sechs');
$takt(DI, '18:00');
check(angebot('2027-01-13') === ['08:05', '08:15', '08:25', '08:35', '08:45', '08:55'], 'um sechs: ' . implode(' ', angebot('2027-01-13')));
// Freitag nach der letzten Zeit: Montag kommt am Sonntagabend, nicht am Freitag
$takt('2027-01-15', '18:30');
check(angebot('2027-01-18') === [] && $warum('2027-01-18')['10:05'] === 'ab So 17.01. 18 Uhr online', 'Wochenende: ' . $warum('2027-01-18')['10:05']);
$takt('2027-01-17', '18:00');
check(count(angebot('2027-01-18')) === 6, 'Sonntag um sechs');
// Feiertag am Donnerstag: Der nächste Termintag ist Freitag, er kommt am Abend des Feiertags
verbinden($dir, [], [['datum' => '2027-01-21', 'name' => 'Erfundener Feiertag']], $texte);
$takt('2027-01-20', '18:10');
check(angebot('2027-01-22') === [], 'am Mittwoch noch nicht');
$takt('2027-01-21', '18:00');
check(count(angebot('2027-01-22')) === 6, 'am Abend des Feiertags');
verbinden($dir, [], [], $texte);
// Am selben Tag ab sieben; heute noch freie Zeiten bleiben online, wenn man tagsüber umstellt
Online::speichern($k, 'akut', ['freigabe' => 'tag', 'freigabe_abend' => '18:00', 'freigabe_tag' => '7:00'] + $ein, 'x');
$takt('2027-01-25', '06:50');
check(angebot('2027-01-25') === [] && $warum('2027-01-25')['10:05'] === 'ab 7 Uhr online', 'vor sieben: ' . $warum('2027-01-25')['10:05']);
$takt('2027-01-25', '07:00');
$davor = angebot('2027-01-25');
check(count($davor) === 6 && angebot('2027-01-26') === [], 'ab sieben');
Online::speichern($k, 'akut', ['freigabe' => 'abend', 'freigabe_abend' => '18:00'] + $ein, 'x');
check(angebot('2027-01-25') === $davor, 'umgestellt: heute bleibt');
Online::speichern($k, 'akut', ['freigabe' => 'sofort'] + $ein, 'x'); $takt('2027-01-25', '07:10');
check(count(angebot('2027-01-26')) > 0, 'sofort');
Online::speichern($k, 'akut', $ein, 'x');
check(Terminarten::eine('akut')['freigabe'] === 'sofort', 'fehlt das Feld, bleibt die Einstellung');
Online::speichern($k, 'akut', ['freigabe' => 'abend', 'freigabe_abend' => '18:00'] + $ein, 'x'); $takt('2027-01-25', '07:20');
check(angebot('2027-01-26') === [] && angebot('2027-01-25') === $davor, 'zurück auf „Abend vorher“: der nächste Tag kommt wieder herein');

// ==== Sperre und Luft mit „Online buchen“ =============================================================================
Online::speichern($k, 'akut', ['freigabe' => 'sofort'] + $ein, 'x');
Zeit::$jetzt = uhr('2027-02-02', '08:00');                                                          // ein Dienstag ohne Termine
$takt('2027-02-02', '08:00');
$di = '2027-02-02';
check(angebot($di) === ['10:05', '10:15', '10:25', '10:35', '10:45', '10:55'], 'Ausgang: ' . implode(' ', angebot($di)));
check(str_contains(Zeitsperre::vorschau(['tag' => $di, 'von' => '10:10', 'bis' => '10:30']), '2 Zeiten stehen gerade online und werden zurückgeholt.'), Zeitsperre::vorschau(['tag' => $di, 'von' => '10:10', 'bis' => '10:30']));
$s = Zeitsperre::setzen(['tag' => $di, 'von' => '10:10', 'bis' => '10:30', 'grund' => 'Geheimer Grund'], 'x')['id'];
Online::schritt($k);
check(angebot($di) === ['10:05', '10:35', '10:45', '10:55'], 'sofort aus dem Angebot');
$z = array_values(array_filter(Tagesplan::tag($k, $di)['zeilen'], static fn(array $z): bool => $z['typ'] === 'sperre'))[0];
check($z['draussen'] === ['10:15', '10:25'] && $z['draussen_bis'] === uhr($di, '08:15'), 'bis zur Bestätigung noch buchbar: ' . json_encode($z['draussen']) . Zeit::uhrVon($z['draussen_bis']));
// Gerade noch gebucht: Der Termin gilt und bleibt in der Sperre stehen
global $wp;
bucht('10:15', [], $di); Online::schritt($k);
check(count(Termine::amTag($k, $di)) === 1 && !Termine::eins($k, Termine::amTag($k, $di)[0]['id'])['eingeschoben'], 'gerade noch online gebucht');
bote(); Online::schritt($k);
$z = array_values(array_filter(Tagesplan::tag($k, $di)['zeilen'], static fn(array $z): bool => $z['typ'] === 'sperre'))[0];
check($z['draussen'] === [] && Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'wird_geholt'") === 0, 'Homepage hat bestätigt');
foreach (['08:10', '08:20'] as $u) $takt($di, $u);
check(array_intersect(angebot($di), ['10:15', '10:25']) === [] && Online::fruehere('akut', 0)['uhr'] === '10:05', 'nichts davon geht wieder hinaus');
check(!str_contains((string)file_get_contents(Online::$austausch . '/soll.json'), 'Geheimer') && !str_contains((string)file_get_contents(Online::$austausch . '/soll.json'), 'gesperrt'), 'der Grund verlässt den Praxisserver nicht');
Zeitsperre::freigeben($s); $takt($di, '08:30');
check(in_array('10:25', angebot($di), true), 'nach dem Freigeben wieder online');
// Luft: nie online, und der Anteil rechnet ohne sie
foreach ([33 => 3, 50 => 5, 67 => 6] as $anteil => $soll) check(Online::beispiel(['luft' => 5, 'homepage_anteil' => $anteil] + Terminarten::eine('akut'), $paket())['online'][$anteil] === $soll, "Anteil $anteil nach Abzug der Luft: " . json_encode(Online::beispiel(['luft' => 5] + Terminarten::eine('akut'), $paket())));
Terminarten::speichern($k, 'akut', ['luft' => '5']);
$takt('2027-02-09', '08:00');
check(angebot('2027-02-09') === ['10:05', '10:15', '10:30', '10:40', '10:50'] && $warum('2027-02-09')['10:25'] === 'Luft' && $warum('2027-02-09')['10:55'] === 'Luft', 'Luft geht nie online: ' . implode(' ', angebot('2027-02-09')));
// Eine Zeit wird Luft, während sie online steht: zurück zum Team, dort Luft
Terminarten::speichern($k, 'akut', ['luft' => '4']); Online::schritt($k); bote(); Online::schritt($k);
check($luft('2027-02-09') === ['10:20', '10:45'] && grund('10:20', '2027-02-09') === 'Luft', 'Luft verschoben');

// ==== 5. Warum nicht online? Vollständig und nie falsch ===============================================================
// Nach jeder Sammelrunde steht an keiner freien Zeit „gleich online“, und an jeder steht ein Grund; vor der Runde sagt „gleich online“ genau die Zeiten voraus, die danach draußen sind
mt_srand(7); $gesehen = [];
for ($runde = 0; $runde < 60; $runde++) {
    $tag = Zeit::plus('2027-03-01', mt_rand(0, 40)); $m = mt_rand(6 * 60, 11 * 60);
    $r = mt_rand(0, 5);
    if ($r === 0) Terminarten::speichern($k, 'akut', ['luft' => (string)(mt_rand(0, 1) * mt_rand(3, 12))]);
    if ($r === 1) Terminarten::zeitenSpeichern($k, 'akut', WOCHE, mt_rand(0, 1) ? null : mt_rand(3, 9));
    if ($r === 2) Online::speichern($k, 'akut', ['homepage_anteil' => (string)[33, 50, 67][mt_rand(0, 2)], 'vorlauf_tage' => (string)mt_rand(0, 3), 'freigabe' => ['sofort', 'abend', 'tag'][mt_rand(0, 2)], 'freigabe_abend' => '18:00', 'freigabe_tag' => '7:00'] + $ein, 'x');
    Zeit::$jetzt = uhr($tag, Zeit::uhr($m - $m % 10)); bote(); Online::schritt($k); bote(); Online::schritt($k); bote();
    $tage = array_map(static fn(int $i): string => Zeit::plus($tag, $i), range(0, 5));
    if ($r === 3) try { Zeitsperre::setzen(['tag' => $tag, 'von' => '8:10', 'bis' => '10:25'], 'x'); } catch (InvalidArgumentException) { }
    if ($r === 4) foreach (Online::draussen($tag) as $z) { Online::holen($k, 'akut', $z['beginn'], 'x'); bote(); Online::schritt($k); break; }
    foreach ($tage as $t) try { foreach (array_slice(frei($t), 0, mt_rand(0, 3)) as $u) neu($u, $t); } catch (Belegt) { }
    Online::schritt($k); bote(); Online::schritt($k); bote();
    $vorher = array_map(static fn(array $w): array => $w['akut'], Online::warum($k, $tage, $paket()));
    foreach ($tage as $t) foreach (Frei::tag('akut', $t, $paket())['plaetze'] as $p) if ($p['frei'] || $p['mehr']) check(isset($vorher[$t][$p['beginn']]) && $vorher[$t][$p['beginn']]['satz'] !== '', "Grund fehlt: $t {$p['uhr']}");
    foreach ($vorher as $w) foreach ($w as $x) $gesehen[$x['wort'] . '|' . $x['satz'][0]] = ($gesehen[$x['wort'] . '|' . $x['satz'][0]] ?? 0) + 1;
    $gleich = array_keys(array_filter(array_replace([], ...array_values($vorher)), static fn(array $w): bool => $w['wort'] === 'gleich online'));
    $alt = array_column(soll()['angebot'], 'beginn');
    Zeit::$jetzt += 600; bote();
    Online::schritt($k);
    $neu = array_diff(array_column(soll()['angebot'], 'beginn'), $alt);
    foreach ($neu as $b) check(in_array($b, $gleich, true) || str_contains($vorher[Zeit::tagVon($b)][$b]['wort'] ?? '', 'Uhr online'), "Runde $runde: ging hinaus, obwohl dort stand: " . Zeit::uhrVon($b) . ' ' . json_encode($vorher[Zeit::tagVon($b)][$b] ?? null, JSON_UNESCAPED_UNICODE));
    foreach (array_diff($gleich, $neu) as $b) check($b - 900 <= Zeit::jetzt(), "Runde $runde: angekündigt, ging aber nicht hinaus: " . Zeit::tagVon($b) . ' ' . Zeit::uhrVon($b));
    foreach (Online::warum($k, $tage, $paket()) as $t => $w) foreach ($w['akut'] as $b => $x) check($x['wort'] !== 'gleich online', "Runde $runde: nach der Runde noch „gleich online“ $t " . Zeit::uhrVon($b));
}
$worte = array_unique(array_map(static fn(string $w): string => explode('|', $w)[0], array_keys($gesehen)));
foreach (['gleich online', 'bleibt fürs Team', 'Luft', 'Höchstzahl erreicht', 'zu kurz vorher', 'noch nicht online', 'ab 18 Uhr online'] as $x) check(in_array($x, $worte, true), "kam vor: $x " . json_encode($gesehen, JSON_UNESCAPED_UNICODE));
// Angehalten und geholt
Online::anhalten($k, 'Carla Muster');
$w = array_column(Online::warum($k, [$tage[0], $tage[1], $tage[2]], $paket())[$tage[1]]['akut'] ?? Online::warum($k, $tage, $paket())[$tage[2]]['akut'] ?? [], 'wort');
check(!array_diff($w, ['angehalten', 'bleibt fürs Team', 'Luft', 'nicht bestätigt', 'zu kurz vorher', 'Höchstzahl erreicht']), 'angehalten: ' . json_encode($w, JSON_UNESCAPED_UNICODE));
// Neue, nicht bestätigte Terminzeit
Online::weiter($k, false);
Terminarten::speichern($k, 'akut', ['luft' => '0']); Terminarten::zeitenSpeichern($k, 'akut', ['di' => '10-12'] + WOCHE); Zeit::$jetzt = uhr('2027-05-04', '08:00'); bote(); Online::schritt($k);
check(($warum('2027-05-04')['11:55'] ?? '') === 'nicht bestätigt' && Online::warum($k, ['2027-05-04'], $paket())['2027-05-04']['akut'][uhr('2027-05-04', '11:55')]['ziel'] === '#online', 'neue Zeit erst nach dem Haken: ' . json_encode($warum('2027-05-04'), JSON_UNESCAPED_UNICODE));

check(Speicher::zeilen('PRAGMA foreign_key_check') === [] && Speicher::zahl("SELECT COUNT(*) FROM zellen z JOIN termine t ON t.id = z.termin WHERE t.stand IN ('abgesagt', 'verlegt')") === 0, 'Datenbank heil');
echo "Kalender: Zeit sperren, Luft, Freigabe und „Warum nicht online?“ in Ordnung.\n";
