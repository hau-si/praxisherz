<?php
declare(strict_types=1);
// Richtigstellungsmitteilung der KV: Lesen, Datenschutz, Zuordnung im Verzeichnis, Aufgaben „Nachmelden und prüfen“. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-richtigstellung.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Ansicht, Bescheid, BescheidAnsicht, BescheidWerte, Einlesen, Einst, Empfang, Hinweise, Nachmelden, NachmeldenAnsicht, Pakete, Patienten, PatientenAnsicht, Personen, Pruefstatistik, Quartal, Regelwerk, Speicher, Zahl};

$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); heute('2026-10-05'); praxis();
$k = $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer");
$text = static fn(string $pdf): string => Pruefstatistik::text($pdf, 400, ''); $lies = static fn(array $o = []): array => Bescheid::lesen($text(aw_richtigstellung($o)))[0];
$namen = []; foreach (AW_RICHTIG_LEUTE as [$v, $n, $g]) array_push($namen, ...explode(' ', $v), ...[$n, implode('.', array_reverse(explode('-', $g))), $g]); $geheim = [...AW_GEHEIM, ...array_unique($namen), 'Uebelhoer', 'Hohenlinden', 'Schachtelhalm', '73101', '73999'];
$frei = static function (string $t, string $wo, array $ausser = []) use ($geheim): void { foreach (array_diff($geheim, $ausser) as $w) check(!str_contains($t, (string)$w), "$wo: $w"); };

// ---- Lesen
$x = $lies(); $d = $x['daten']; $r = array_column($d['regeln'], null, 'k');
check($x['art'] === 'richtig' && $x['quartal'] === '2026-2' && $x['datum'] === '2026-08-19' && $d['fehler'] === [] && $d['gesamt'] === 76505, 'Kopf und Gesamtsumme: ' . json_encode($d['fehler']));
check(array_column($d['regeln'], 'art', 'k') === ['ZF90001' => 'dazu', 'HO90001' => 'weg', 'ER90001' => 'ersetzt', 'HO90002' => 'weg'] && array_column($d['regeln'], 'n') === [412, 2, 1, 7], 'Art und Zahl der Patienten');
check($r['HO90002']['s'] === -14645 && $r['HO90002']['gop'] === ['-03003' => [3, -4500], '-03004' => [2, -4400], '-03230' => [2, -3600]] + ['-35110' => [1, -2100], '-86901' => [1, -45]] && $r['HO90002']['hzv'] && !$r['HO90001']['hzv'], 'Regel über den Seitenumbruch');
check(str_ends_with($r['ER90001']['t'], '(ab 01.01.2022). Jeder weitere Ansatz wird ersetzt.') && str_starts_with($r['HO90002']['t'], 'Die Gebührenordnungspositionen / der Abrechnungsfall wird gestrichen') && str_ends_with($r['HO90002']['t'], 'abgerechnet werden dürfen.'), 'Regeltext über mehrere Zeilen, auch mit Datum und Ziffer am Zeilenanfang');
check($d['gestrichen'] === ['' => 1, 'BKK Musterwerk' => 1] && $d['faelle'] === ['eingereicht' => 1012, 'geklammert' => 7, 'abgezogen' => -9, 'abgerechnet' => 1003], 'ganz gestrichene Fälle und Fallzahlen, Unbekanntes verworfen');
$frei(json_encode($d, JSON_UNESCAPED_UNICODE), 'Daten der Mitteilung');
check(array_unique(array_column($x['leute'], 'art')) === [0 => 'chroniker', 1 => 'hzv'] && count($x['leute']) === 11 && $x['leute'][4]['n'] === 'Hohenlinden-Schachtelhalm, Wolfhard' && array_column($x['leute'], 'seite') === [1, 1, 2, 2, 2, 2, 2, 2, 2, 2, 2], 'umgebrochener Name, Seite im PDF');
foreach (['HO90001:1', 'HO90002:0', 'HO90002:4', 'HO90002:7'] as $u) check($lies(['umbruch' => $u])['daten'] === $d, "Seitenumbruch bei $u ändert nichts");
check($lies(['falsch' => 100])['daten']['fehler'] === ['mitteilung'], 'Gesamtsumme passt nicht');
$t = $text(aw_richtigstellung()); $zeile = static fn(string $alt, string $neu): array => Bescheid::lesen((string)preg_replace($alt, $neu, $t, 1))[0];
check(in_array('regelsumme', $zeile('/-43,00/', '-42,00')['daten']['fehler'], true), 'Summe einer Regel passt nicht');
check($zeile('/-43,00/', '-43,01')['daten']['fehler'] === [] && in_array('regelsumme', $zeile('/-43,00/', '-43,02')['daten']['fehler'], true), 'ein Cent aus der Rundung ist kein Fehler, zwei schon');
$y = $zeile('/73101(\s+Müßiggang, Hedwig\s+)08\.03\.1941(\s+)-03230/u', 'XX$1????$2-03230'); check(in_array('richtigzeile', $y['daten']['fehler'], true) && $y['daten']['regeln'][3]['gop'] === $d['regeln'][3]['gop'] && in_array('', array_column($y['leute'], 'n'), true), 'unlesbarer Patient: Ziffer zählt, Hinweis'); $frei(json_encode($y['daten'], JSON_UNESCAPED_UNICODE), 'unlesbare Zeile');
// Ein Name, der in den Regeltext geraten ist, wird nie gespeichert
$y = $lies(['regeln' => [['HO90003', 'Schneckenbühl, Liselotte 14.02.1951 gestrichen.', [['73101', 'Schneckenbühl, Liselotte', '14.02.1951', '-01732(1x)', -4300]]]], 'alle' => [], 'umbruch' => '']); check($y['daten']['regeln'][0]['t'] === '', 'Regeltext mit Patient'); $frei(json_encode($y['daten'], JSON_UNESCAPED_UNICODE), 'Regeltext');
// Mehrere Ziffern in einer Zeile: Anzahl ja, Betrag je Ziffer nicht geraten
$y = $lies(['regeln' => [['HO90004', 'Der Abrechnungsfall ' . AW_RICHTIG_HZV, [['73101', 'Kesselflick, Traudl', '30.05.1957', '-03003(1x) -03230(2x)', -5000]]]], 'alle' => [], 'umbruch' => '']); check($y['daten']['regeln'][0]['gop'] === ['-03003' => [1, null], '-03230' => [2, null]] && $y['leute'][0]['betrag'] === -5000 && $y['daten']['fehler'] === [], 'zwei Ziffern, ein Betrag');
// Chronikerpauschale: nur getauscht oder nur der Zuschlag 03222 ist kein Fall
$chr = static fn(array $z): array => array_column($lies(['regeln' => [['HO90005', 'Erfundene Regel.', array_map(static fn(string $g): array => ['73101', 'Kesselflick, Traudl', '30.05.1957', $g, -100], $z)]], 'alle' => [], 'umbruch' => ''])['leute'], 'art');
check($chr(['-03220(1x)']) === ['chroniker'] && $chr(['-03221H(1x)', '-03222(1x)']) === ['chroniker'], 'Chronikerpauschale an der Ziffer erkannt'); check($chr(['-03222(1x)']) === [] && $chr(['-03221(1x)', '+03220(1x)']) === [], '03222 allein und Tausch zählen nicht');
scheitert(static fn() => Bescheid::lesen("Richtigstellungsmitteilung\nQuartal 2/2026\nnichts"), 'leer');

// ---- Zuordnen
$z = static fn(string $n, string $d, bool $voll = false): ?string => Personen::zuordnen([['n' => $n, 'd' => $d, 'voll' => $voll]])[0];
check(!Personen::da() && $z('Kesselflick, Traudl', '1957-05-30') === null, 'ohne Verzeichnis niemand');
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_richtig_verzeichnis("$dir/patienten");
foreach (['Kesselflick, Traudl' => ['1957-05-30', '71006'], 'KESSELFLICK, TRAUDL' => ['1957-05-30', '71006'], 'Kesselflick, Dr. Traudl' => ['1957-05-30', '71006'], 'Uebelhoer, Korbinian' => ['1950-07-19', '71002'], 'Übelhör, Korbinian' => ['1950-07-19', '71002'], 'Drahtbürst, Jürgen' => ['1949-09-14', '71007'],
    'Hohenlinden-Schachtelhalm, Wolfhard' => ['1938-01-27', '71005'], 'Hohenlinden, Wolfhard' => ['1938-01-27', '71005'], 'von Hohenlinden Schachtelhalm, Wolfh' => ['1938-01-27', null], 'Zwirnstein, Anna Lena' => ['1962-11-02', '71004'],
    'Zwirnstein, Anna' => ['1962-11-02', null], 'Zwirnstein, Anna Sofie' => ['1962-11-02', null], 'Lampenfuß, Gisela' => ['1966-12-24', null], 'Kesselflick, Traudl ' => ['1957-05-31', null], 'Kesselflick, Tra' => ['1957-05-30', null], 'Kesselflick' => ['1957-05-30', null], 'Kessel, Traudl' => ['1957-05-30', null], ', ' => ['1957-05-30', null]] as $n => [$g, $soll])
    check($z($n, $g) === $soll, "Zuordnung $n: " . json_encode($z($n, $g)));
check($z('von Hohenlinden Schachtelhalm, Wolfh', '1938-01-27', true) === '71005' && $z('Kesselflick, Tra', '1957-05-30', true) === null, 'abgeschnitten nur bei voller Spalte und langem Namen');
// Zwei verschiedene Namen, ein Patient: Nur der genau gleiche gilt. Ohne ihn keiner.
$zwei = static fn(string ...$n): array => Personen::zuordnen(array_map(static fn(string $x): array => ['n' => $x, 'd' => '1941-03-08'], $n));
check($zwei('Müßiggang, Hedwig', 'Müßiggang, Hedwig Maria', 'Müßiggang, Hedwig') === ['71001', null, '71001'] && $zwei('Müßiggang, Hedwig Maria', 'Müßiggang, Hedwig Berta') === [null, null] && $zwei('Müßiggang, Hedwig Maria') === ['71001'], 'zwei Namen, eine Nummer');
$vor = md5_file("$dir/patienten/patienten.sqlite");

// ---- Speichern und Aufgaben
$wer = 'Dr. Erika Beispiel'; $ein = static fn(array $o = []): array => Bescheid::uebernehmen($text(aw_richtigstellung($o)), $wer)[0]; $e = $ein();
check($e['stand'] === 'neu' && $e['stimmt'] && $e['zuordnung'] === ['da' => true, 'n' => 6, 'nicht' => 4, 'seiten' => [2]], 'übernommen: ' . json_encode($e)); $s = BescheidAnsicht::ergebnis($e); check(str_contains($s['text'], '6 Aufgaben') && str_contains($s['text'], '4 Patienten sind nicht eindeutig') && str_contains($s['text'], 'Seite 2'), 'Meldung: ' . $s['text']); $frei(implode(' ', array_map('strval', $s)), 'Meldung');
$l = static function () use ($k): array { Nachmelden::zuruecksetzen(); return array_combine(array_map(static fn(array $a): string => $a['art'] . $a['nr'], $m = Nachmelden::liste($k)), $m); }; $a = $l();
$schluessel = array_keys($a); sort($schluessel); check($schluessel === ['chroniker71006', 'hzv71001', 'hzv71002', 'hzv71004', 'hzv71005', 'hzv71007'], 'Aufgaben: ' . implode(' ', $schluessel));
check($a['hzv71001']['gop'] === ['03003' => [1, 1500], '03230' => [2, 3600]] && $a['hzv71001']['betrag'] === 5100 && $a['hzv71001']['regeln'] === ['HO90002'] && !$a['hzv71001']['ganz'] && $a['hzv71007']['ganz'] && $a['hzv71007']['kasse'] === 'BKK Musterwerk' && $a['chroniker71006']['gop'] === ['03220A' => [1, 1650]], 'je Patient eine Aufgabe');

Speicher::pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)'); $roh = ''; foreach (glob("$dir/daten/*") as $f) if (is_file($f)) $roh .= file_get_contents($f); $frei($roh, 'Datenbank'); foreach (array_keys(AW_RICHTIG_LEUTE) as $n) check(!str_contains($roh, (string)$n), "Patientennummer im Klartext: $n");
check(md5_file("$dir/patienten/patienten.sqlite") === $vor && glob("$dir/patienten/*-wal") === [] && !preg_grep('/pdf|txt/', scandir("$dir/daten")), 'Verzeichnis nur gelesen, kein PDF geblieben');

// ---- Noch einmal hochladen, erledigen, neuere und ältere Mitteilung
$setze = static function (string $n, string $stand, string $grund = '') use ($l, $wer): void { $x = $l()[$n]; Nachmelden::setzen($x['quartal'], $x['kennung'], $x['art'], $stand, $grund, $wer, $x['quelle']); };
check(Nachmelden::offen() === 6, 'sechs offen'); $setze('hzv71001', 'erledigt'); $setze('hzv71002', 'unnoetig', 'lohnt'); check(Nachmelden::offen() === 4 && $l()['hzv71001']['wer'] === $wer && $l()['hzv71002']['grund'] === 'lohnt', 'erledigt und nicht nötig');
scheitert(static fn() => $setze('hzv71001', 'erledigt'), 'zweimal'); scheitert(static fn() => $setze('hzv71004', 'unnoetig', 'quatsch'), 'Grund nur aus der Liste'); scheitert(static fn() => $setze('chroniker71006', 'unnoetig', 'lohnt'), 'Grund der anderen Art'); scheitert(static fn() => $setze('hzv71004', 'erledigt', 'lohnt'), 'erledigt ohne Grund');
$e = $ein(); check($e['stand'] === 'da' && Nachmelden::offen() === 4 && count($l()) === 6 && $l()['hzv71001']['stand'] === 'erledigt', 'dieselbe noch einmal: nichts doppelt'); $setze('hzv71002', 'offen'); check(Nachmelden::offen() === 5 && $l()['hzv71002']['grund'] === '', 'wieder offen');
$regeln = aw_rregeln(); $neu = $regeln; unset($neu[1][2][1], $neu[3][2][4], $neu[3][2][5]); $neu[3][2] = array_values($neu[3][2]); $e = $ein(['regeln' => $neu, 'datum' => '18.11.2026']);
check($e['stand'] === 'ersetzt' && !isset($l()['chroniker71006'], $l()['hzv71004']) && $l()['hzv71001']['stand'] === 'erledigt' && count(Bescheid::zum('2026-2')) === 1, 'neuere ersetzt, Erledigtes bleibt, Weggefallenes ist weg'); check($ein()['stand'] === 'aelter' && !isset($l()['hzv71004']), 'ältere ändert nichts');
$neu[3][2][] = ['73101', 'Müßiggang, Hedwig', '08.03.1941', '-35110(1x)', -2100]; $ein(['regeln' => $neu, 'datum' => '20.11.2026']); check($l()['hzv71001']['stand'] === 'offen' && $l()['hzv71001']['grund'] === 'mehr' && isset($l()['hzv71001']['gop']['35110']), 'neue Ziffer bei Erledigtem: wieder offen');
$setze('hzv71001', 'erledigt'); $ein(['regeln' => $neu, 'datum' => '21.11.2026', 'alle' => []]); check(!isset($l()['hzv71007']) && $l()['hzv71001']['stand'] === 'erledigt', 'ohne ganze Fälle');
check(Bescheid::entfernen('2026-2', 'richtig', '') && array_keys($l()) === ['hzv71001'], 'Mitteilung gelöscht: Offenes weg, Erledigtes bleibt'); $e = $ein(); check($e['stand'] === 'neu' && $l()['hzv71001']['stand'] === 'erledigt' && Nachmelden::offen() === 5, 'wieder eingelesen');
// Ohne Verzeichnis: Regeln ja, Aufgaben nein, vorhandene bleiben
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer"); $e = $ein(); check($e['zuordnung']['da'] === false && count($l()) === 6 && str_contains(NachmeldenAnsicht::nichtGefunden($e['zuordnung']), 'kein Patientenverzeichnis'), 'ohne Verzeichnis'); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); $ein();

// ---- Nichts geht still verloren
$alles = json_encode($l()); rename("$dir/patienten/patienten.sqlite", "$dir/weg.sqlite"); file_put_contents("$dir/patienten/patienten.sqlite", 'keine Datenbank'); $e = $ein(); $s = BescheidAnsicht::ergebnis($e); check(json_encode($l()) === $alles && isset($e['zuordnung']['fehler']) && $s['stufe'] === 'warn' && str_contains($s['text'], 'ließ sich nicht lesen') && !str_contains($s['text'], 'nicht eindeutig'), 'Verzeichnis nicht lesbar: ' . $s['text']);
unlink("$dir/patienten/patienten.sqlite"); aw_richtig_verzeichnis("$dir/patienten", ['71005', '71007']); $e = $ein(); check($e['stand'] === 'da' && $e['zuordnung']['n'] === 4 && json_encode($l()) === $alles, 'dieselbe Mitteilung nimmt nie etwas weg');
check($ein(['datum' => '20.08.2026', 'falsch' => 100])['stand'] === 'ersetzt' && isset($l()['hzv71005'], $l()['hzv71007']), 'neuere Mitteilung, Patient nicht mehr im Verzeichnis: Aufgabe bleibt'); unlink("$dir/patienten/patienten.sqlite"); rename("$dir/weg.sqlite", "$dir/patienten/patienten.sqlite");
$andere = [['HO90002', 'Der Abrechnungsfall ' . AW_RICHTIG_HZV, [['73101', 'Kesselflick, Traudl', '30.05.1957', '-03003(1x)', -1500]]]]; $e = $ein(['datum' => '20.08.2026', 'regeln' => $andere, 'alle' => [], 'umbruch' => '', 'bsnr' => '']); $s = BescheidAnsicht::ergebnis($e); check($e['stand'] === 'anderer' && !isset($e['zuordnung']) && json_encode($l()) === $alles && $s['nicht'] && str_contains($s['text'], 'Betriebsstätte'), 'zweite Mitteilung vom selben Tag ohne Betriebsstätte ersetzt nicht still: ' . json_encode($e));
// Mehr von derselben Ziffer: wieder offen
$mehr = aw_rregeln(); foreach ($mehr[3][2] as &$m) if ($m[1] === 'Müßiggang, Hedwig' && $m[3] === '-03230(2x)') $m[3] = '-03230(4x)'; unset($m); check($l()['hzv71001']['stand'] === 'erledigt', 'vorher erledigt'); $ein(['datum' => '21.08.2026', 'regeln' => $mehr]); check($l()['hzv71001']['stand'] === 'offen' && $l()['hzv71001']['grund'] === 'mehr', 'größere Anzahl'); $setze('hzv71001', 'erledigt'); $ein(['datum' => '22.08.2026']); check($l()['hzv71001']['stand'] === 'erledigt', 'weniger öffnet nicht');
// Ein anderes Quartal im Text einer Regel ist nicht das der Mitteilung; Umsetzung und Ersetzung sind Tausch
$y = $lies(['regeln' => [['ER90009', 'Umsetzung der im Quartal 1/2026 gemeldeten Leistung.', null, -10], ['ER90010', "Ersetzung durch die Ziffer.\nGilt nicht im\nQuartal    4/2025", null, -10]], 'alle' => [], 'umbruch' => '']); check($y['quartal'] === '2026-2' && array_column($y['daten']['regeln'], 'art') === ['ersetzt', 'ersetzt'], 'Quartal und Art: ' . json_encode($y['daten']['regeln'], 256));
// Ganz gestrichener Fall, der sich nicht lesen lässt: zählt und wird gesagt
$y = Bescheid::lesen((string)preg_replace('/(Drahtbürst, Jürgen\s+)14\.09\.1949/u', '$1 14.O9.1949', $t, 1))[0]; check(array_sum($y['daten']['gestrichen']) === 2 && in_array('richtigzeile', $y['daten']['fehler'], true) && in_array('', array_column($y['leute'], 'n'), true), 'ganzer Fall ohne lesbares Datum');

// ---- Seiten
Ansicht::$r = ['ansehen' => true, 'einlesen' => true, 'patienten' => true, 'betraege' => true, 'aerzte' => true, 'admin' => false]; Ansicht::$csrf = $k->csrf(); Zahl::$geld = true;
$seite = static fn(array $in = []): string => glatt(NachmeldenAnsicht::nachmelden($k, $in)); $id = static fn(string $n): string => ($x = $l()[$n])['quartal'] . '.' . $x['kennung'];
$h = $seite(); check(str_contains($h, 'Offen<span class="n">5</span>') && str_contains($h, 'Erledigt<span class="n">1</span>') && str_contains($h, 'Nachmelden<span class="n">5</span>'), 'Zähler');
$reihe = array_map(static fn(string $n): int => (int)strpos($h, $n), ['Drahtbürst', 'Zwirnstein', 'von Hohenlinden', 'Kesselflick', 'Kleine Beträge', 'Übelhör']); $sortiert = $reihe; sort($sortiert); check($reihe === $sortiert && min($reihe) > 0, 'ganzer Fall zuerst, dann der Betrag, Kleines unten: ' . json_encode($reihe));
check(str_contains($h, 'ganzer Fall gestrichen') && str_contains($h, 'BKK Musterwerk') && str_contains($h, 'nennt die Mitteilung bei einem ganzen Fall nicht') && str_contains($h, 'Frist bitte im Vertrag nachsehen') && str_contains($h, '4 Patienten sind nicht eindeutig im Verzeichnis zu finden. Bitte im PDF ansehen: Seite 2.'), 'ganzer Fall, ohne Angaben aus T2med');
check(preg_match_all('/href="([^"]*)"/', $h, $m) > 5 && !preg_match('/Draht|7100|1949/u', implode(' ', $m[1])), 'Adressen ohne Namen und Nummern');
$c = $seite(['p' => $id('chroniker71006')]); check(str_contains($c, 'Chronikerpauschale im 2. Quartal 2026 gestrichen. Bitte prüfen: Dauerdiagnose, Kontakte in den Vorquartalen, chronisch krank eingetragen?') && str_contains($c, '1 × 03220A') && str_contains($c, '16,50 €') && !str_contains($c, 'So geht es'), 'Chroniker'); check(preg_match('/\b[A-Z]\d\d\.\d/', strip_tags($c)) === 0, 'nie eine Diagnose');
Zahl::$geld = false; check(!str_contains($seite(['p' => $id('chroniker71006')]), '€'), 'ohne Beträge'); Zahl::$geld = true;

// Mit der Lieferung aus T2med: Vertrag, Ziffernkranz, Frist, vorhandener HZV-Fall
$fall = static fn(string $b, string $z, string $v = ''): array => ['q' => '2026-2', 'b' => $b, 'v' => $v, 'l' => [['2026-05-04', 1, explode(' ', $z), 'persoenlich']], 'd' => [], 'gesichert' => false] + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
$leute = [['nr' => '71001', 'faelle' => [$fall('ebm', '03003 03230'), $fall('hzv', '0000', 'AOK_BY_HZV')], 'hzv' => [['AOK_BY_HZV', 'aktiv', '2025-1']]], ['nr' => '71002', 'faelle' => [$fall('ebm', '86901')], 'hzv' => []], ['nr' => '71005', 'faelle' => [$fall('ebm', '35110')], 'hzv' => [['BKK_BY_HZV', 'aktiv', '2026-1']]], ['nr' => '71006', 'faelle' => [$fall('ebm', '03003')], 'hzv' => []], ['nr' => '71007', 'faelle' => [$fall('ebm', '03004 01732')], 'hzv' => [['TK_HZV', 'aktiv', '2026-3']]]];
$leute = array_map(static fn(array $x): array => $x + ['dauer' => [], 'letzte' => new stdClass()], $leute); $basis = ['marke' => '', 'hinweise' => '0123456789abcdef', 'hinweise_marke' => ''];
$schicke = static function (string $s, array $leute, string $stand) use ($k, $basis): void { $a = Empfang::antwort($k, '0123456789abcdef', $basis, ['lieferung' => 'hinweise', 'action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat($s, 64), 'stand' => $stand, 'marke' => '']); check(Empfang::antwort($k, '0123456789abcdef', $basis, ['lieferung' => 'hinweise', 'action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, $stand)[0], $a, 1, 1)]) === ['ok' => true, 'fertig' => true], 'Lieferung'); };
$schicke('a', $leute, '2026-10-04T20:00:00Z'); Ansicht::$patienten = true; Nachmelden::setzen('2026-2', $l()['hzv71001']['kennung'], 'hzv', 'offen', '', $wer, $l()['hzv71001']['quelle']);
$h = $seite(['p' => $id('hzv71001')]); check(str_contains($h, 'HZV-Vertrag laut T2med: <strong>AOK Bayern') && str_contains($h, 'Vermutlich ist nichts zu tun.</strong> In T2med gibt es einen HZV-Fall, und 03003, 03230 sind dort mit den Pauschalen abgegolten') && !str_contains($h, 'So geht es') && str_contains($h, 'in der Pauschale: 03003') && str_contains($h, 'Stand 4. Quartal 2026; für das 2. Quartal 2026 liegt kein Ziffernkranz vor'), 'AOK: ' . strip_tags($h));
check(str_contains($h, '2 × 03230') && str_contains($h, 'Zusammen 51,00 €'), 'Ziffern'); check(str_contains($h = $seite(['p' => $id('hzv71005')]), '5 Quartale nach dem Leistungsquartal, also spätestens mit der HZV-Abrechnung für das 3. Quartal 2027') && str_contains($h, 'HZV-Fall für das 2. Quartal 2026 anlegen'), 'Schritte und Frist');
$leute[2]['faelle'][1] = $fall('hzv', '0000', 'AOK_BY_HZV'); $schicke('d', $leute, '2026-10-05T03:00:00Z'); check(str_contains($h = $seite(['p' => $id('hzv71005')]), 'einen HZV-Fall, darin noch nicht zu sehen: 35110.</strong>') && !str_contains($h, 'haken Sie') && !str_contains($h, ' anlegen') && str_contains($h, 'So geht es'), 'HZV-Fall da, Ziffer fehlt noch: kein Abhaken nahelegen');
check(str_contains($seite(['p' => $id('hzv71002')]), 'In T2med steht keine HZV-Teilnahme') && str_contains($h = $seite(['p' => $id('hzv71007')]), 'beginnt die HZV-Teilnahme erst im 3. Quartal 2026 (') && str_contains($h, 'über die KV: <strong>01732, 03004</strong>'), 'nicht oder erst später eingeschrieben; ganzer Fall mit den Ziffern aus T2med');
foreach (['AOK_BY_HZV' => '2027-1', 'TK_HZV' => '2027-2', 'BKK_BAHN_HZV' => '2027-2', 'EK_BY_HZV' => '2027-3'] as $v => $bis) check(Nachmelden::frist($v, '2026-2')['bis'] === $bis && !Nachmelden::frist($v, '2026-2')['vorbei'], "Frist $v"); check(Nachmelden::frist('AOK_BY_HZV', '2025-3')['vorbei'] && Nachmelden::frist('', '2026-2') === null, 'vorbei oder unbekannt');
$leute[0]['faelle'][1] = $fall('hzv', '0000 03230', 'AOK_BY_HZV'); $schicke('b', $leute, '2026-10-05T04:00:00Z'); check(str_contains($seite(['p' => $id('hzv71001')]), 'In der HZV jetzt vorhanden: 03230.</strong> Mit den Pauschalen abgegolten: 03003. Stimmt das, haken Sie die Aufgabe bitte ab.') && $l()['hzv71001']['stand'] === 'offen', 'jetzt in der HZV, aber nicht von selbst erledigt');
$v = static fn(array $x): array => Nachmelden::vertrag($x, '2026-2'); check($v(['hzv' => [['AOK_BY_HZV', 'bestaetigt', '2026-1']]]) === ['AOK_BY_HZV', 'vermutlich', ''] && $v(['hzv' => [['TK_HZV', 'aktiv', '2026-3']], 'faelle' => [$fall('hzv', '0000', 'BKK_BY_HZV')]]) === ['BKK_BY_HZV', 'fall', ''] && $v(['faelle' => []]) === ['', '', ''] && $v(['hzv' => []])[1] === 'nein' && $v(['hzv' => [['TK_HZV', 'vertretung', '2026-2']]])[1] === 'vertretung' && Nachmelden::vertrag(null, '2026-2') === ['', '', ''], 'Vertrag des Patienten');
$leute[0]['faelle'][1] = $fall('hzv', '0000', 'AOK_BY_HZV'); $leute[1]['hzv'] = [['AOK_BY_HZV', 'bestaetigt', '2026-1']]; $schicke('c', $leute, '2026-10-05T05:00:00Z'); check(str_contains($h = $seite(['p' => $id('hzv71002')]), 'HZV-Vertrag vermutlich: <strong>AOK Bayern') && !str_contains($h, 'keine HZV-Teilnahme'), 'zuletzt bestätigt');
check(Nachmelden::inHzv(['faelle' => [$fall('hzv', '0000')]], '2026-2', 'AOK_BY_HZV', ['03003']) === ['da' => [], 'pauschal' => ['03003'], 'offen' => []], 'alles in der Pauschale');

// In der Patientenansicht und an der Patientenkarte
$n = (string)Patienten::zurNummer($k, '71006'); $h = glatt(PatientenAnsicht::seite($k, ['p' => $n])); check(str_contains($h, 'Chronikerpauschale im 2. Quartal 2026 gestrichen. Bitte prüfen: Dauerdiagnose') && str_contains($h, 'value="nachmelden-fertig"') && str_contains($h, 'name="von" value="patient"') && !str_contains($h, 'Zu diesem Patienten ist nichts offen'), 'Hinweis beim Patienten'); check(PatientenAnsicht::fragen($k, $n) >= 1 && str_contains(NachmeldenAnsicht::ziel($k, ['von' => 'patient', 'p' => $n, 'q' => '2026-4', 'b' => 'quartal']), '/patienten?q=2026-4&b=quartal&p=' . $n), 'Zahl und Weg zurück');
$in = ['b' => 'offen', 'p' => $id('hzv71007')]; $f = NachmeldenAnsicht::folgender($k, $in); $setze('hzv71007', 'erledigt'); check($f !== '' && str_contains(NachmeldenAnsicht::ziel($k, $in, $f), rawurlencode($f)), 'nach dem Erledigen der nächste');

// Hinweis an die Basis: nur die Zahl
$b = array_values(array_filter(Hinweise::liste(Ansicht::$r, '/auswertung', $basis + ['an' => false]), static fn(array $x): bool => $x['titel'] === 'Nachmelden und prüfen')); check(count($b) === 1 && $b[0]['zahl'] === Nachmelden::offen() && str_ends_with($b[0]['link'], '/patienten/nachmelden'), 'Hinweis'); $frei(json_encode($b, JSON_UNESCAPED_UNICODE), 'Hinweis');
check(!array_filter(Hinweise::liste(['patienten' => false] + Ansicht::$r, '/auswertung', $basis + ['an' => false]), static fn(array $x): bool => $x['titel'] === 'Nachmelden und prüfen'), 'ohne Recht kein Hinweis');

// Karte unter „Bescheide“
$h = glatt(BescheidAnsicht::seite(['q' => '2026-2'])); $frei($h, 'Seite Bescheide'); check(str_contains($h, 'KV: Richtigstellungsmitteilung') && str_contains($h, '+765,05 €') && strpos($h, 'HO90002') < strpos($h, 'HO90001') && strpos($h, 'HO90001') < strpos($h, 'ER90001') && strpos($h, 'ER90001') < strpos($h, 'ZF90001') && str_contains($h, '1 × BKK Musterwerk, ') === false && str_contains($h, '1 × andere Kasse, 1 × BKK Musterwerk') && str_contains($h, 'Eingereichte Behandlungsscheine'), 'Karte'); check(BescheidWerte::vorschlaege() === [] && BescheidAnsicht::hinweis('2026-2') === '', 'keine Werte zum Übernehmen');

// ---- Paket, Aufbewahrung, alte Datenbank
$p = Regelwerk::bescheid()['richtig']; check(isset($p['nachreichen']['quartale']['AOK_BY_HZV']) && !array_diff(array_keys($p['nachreichen']['quartale']), array_map('basename', glob(dirname(__DIR__) . '/pakete/hzv/BY/*'))), 'Fristen nur für bekannte Verträge');
Einst::setzen('aufheben', 3); Speicher::tun("UPDATE nachmelden SET quartal = '2021-1' WHERE art = 'chroniker'"); Einlesen::aufraeumen(); check(Speicher::zahl("SELECT COUNT(*) FROM nachmelden WHERE quartal = '2021-1'") === 0 && Speicher::zahl('SELECT COUNT(*) FROM nachmelden') === 5, 'Aufbewahrung');
Speicher::pdo()->exec('DROP TABLE nachmelden; DROP TABLE bescheide; PRAGMA user_version=5'); Speicher::zuruecksetzen(); Nachmelden::zuruecksetzen(); check($ein()['stand'] === 'neu' && Nachmelden::offen() === 6, 'Datenbank der Fassung 5');
echo "Richtigstellung: ok\n";
