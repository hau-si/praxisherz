<?php
declare(strict_types=1);
// Andere Zeiten: Quartal und Praxisurlaub, Rangfolge, Tage, „ab einem Datum“, vergebene Termine, Pausen, Unterbesetzung, „In T2med gesperrt“ je Eintreten. Ohne Homepage (dazu online.php).
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr. Praxisurlaub Mo 08. bis Fr 19.02.2027.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Belegt, Besetzung, Frei, Kalendertage, Oeffnung, Pflege, Speicher, T2medSperre, Tagesplan, Terminarten, Termine, Zeit, Zeitplaene, Zeitplan, Zeitsperre};

$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir);
$urlaub = static fn(string $von, string $bis, string $id = 'u1', array $mehr = []): array => $mehr + ['id' => $id, 'art' => 'urlaub', 'von' => $von, 'bis' => $bis, 'titel' => 'Praxisurlaub'];
/** Paket der Basis neu schreiben; danach gilt es für alles Weitere. */
$basis = static function (array $ereignisse = [], array $feiertage = []) use ($dir, &$k): array { verbinden($dir, $ereignisse, $feiertage); $k = modul($dir); return Oeffnung::paket($k); };
$um = static function (string $tag, string $uhr = '09:00'): void { Zeit::$jetzt = uhr($tag, $uhr); };
$s = static fn(?array $x): string => $x ? substr($x['von'], 5) . '..' . substr($x['bis'], 5) : '-';
$woche = static fn(string $zeiten): array => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], $zeiten);
$gilt = static fn(string $tag, string $art = 'akut'): string => Zeitplan::fuer($art, $tag, Oeffnung::paket($k))['regel'];
$zeiten = static fn(string $tag, string $art = 'akut'): string => Zeit::zeitraeumeText(array_map(static fn(array $f): array => [$f['von'], $f['bis']], Zeitplan::fenster($art, $tag, Oeffnung::paket($k))));
$frei = static fn(string $tag, string $art = 'akut'): array => array_column(array_filter(Frei::tag($art, $tag, Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr');
$neu = static fn(string $tag, string $uhr, array $mehr = []): int => Termine::vergeben($k, $mehr + ['terminart' => 'akut', 'tag' => $tag, 'uhr' => $uhr, 'patient' => ['nummer' => '4711'] + MAX], 'Carla')['id'];

// ==== 1. Quartal: volle Wochen ab Montag, angebrochene Tage davor und danach gehören dazu =================================
foreach (['2027-01-01' => ['01-01..01-10', '01-01..01-17', '03-22..03-31', '03-15..03-31'],                 // beginnt am Freitag, endet am Mittwoch
    '2027-04-01' => ['04-01..04-11', '04-01..04-18', '06-21..06-30', '06-14..06-30'], '2027-07-01' => ['07-01..07-11', '07-01..07-18', '09-20..09-30', '09-13..09-30'],
    '2027-10-01' => ['10-01..10-10', '10-01..10-17', '12-20..12-31', '12-13..12-31'], '2028-01-01' => ['01-01..01-09', '01-01..01-16', '03-20..03-31', '03-13..03-31'],            // Samstag
    '2028-04-01' => ['04-01..04-09', '04-01..04-16', '06-19..06-30', '06-12..06-30'], '2028-10-01' => ['10-01..10-08', '10-01..10-15', '12-25..12-31', '12-18..12-31']] as $erster => $soll) {          // Sonntag
    $letzter = Zeit::plus(sprintf('%04d-%02d-01', (int)substr($erster, 0, 4) + intdiv((int)substr($erster, 5, 2) + 2, 12), ((int)substr($erster, 5, 2) + 2) % 12 + 1), -1);
    $ist = [$s(Kalendertage::am('quartal_anfang', $erster, 1, [])), $s(Kalendertage::am('quartal_anfang', $erster, 2, [])), $s(Kalendertage::am('quartal_ende', $letzter, 1, [])), $s(Kalendertage::am('quartal_ende', $letzter, 2, []))];
    check($ist === $soll, "Quartal ab $erster: " . implode(' ', $ist));
    for ($x = 1; $x <= 4; $x++) for ($t = $erster; $t <= $letzter; $t = Zeit::plus($t, 1)) check(!(Kalendertage::am('quartal_anfang', $t, $x, []) && Kalendertage::am('quartal_ende', $t, $x, [])), "$x Wochen: Anfang und Ende überschneiden sich am $t");
}

// ==== 2. Praxisurlaub =====================================================================================================
$paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);
check($s(Kalendertage::naechstes('vor_urlaub', 1, $paket)) === '01-30..02-05' && $s(Kalendertage::naechstes('nach_urlaub', 1, $paket)) === '02-22..02-28' && $s(Kalendertage::naechstes('nach_urlaub', 2, $paket)) === '02-22..03-07', 'eine Woche vor und nach dem Urlaub');
check(!Kalendertage::am('vor_urlaub', '2027-01-29', 1, $paket) && Kalendertage::am('vor_urlaub', '2027-01-30', 1, $paket) && Kalendertage::am('nach_urlaub', '2027-02-28', 1, $paket) && !Kalendertage::am('nach_urlaub', '2027-03-01', 1, $paket) && !Kalendertage::am('nach_urlaub', '2027-02-19', 1, $paket), 'Grenzen auf den Tag');
check(Zeitplaene::naechstes('nach_urlaub', 1, $paket) === 'Nächstes Mal: Mo 22. bis Fr 26. Februar.' && Zeitplaene::naechstes('vor_urlaub', 1, $paket) === 'Nächstes Mal: Mo 1. bis Fr 5. Februar.' && Zeitplaene::naechstes('quartal_ende', 1, $paket) === 'Nächstes Mal: Mo 22. bis Mi 31. März.', 'Satz „Nächstes Mal“: ' . Zeitplaene::naechstes('vor_urlaub', 1, $paket));
check(Zeitplaene::naechstes('nach_urlaub', 1, $basis()) === 'Zurzeit ist kein Praxisurlaub eingetragen. Es gilt ab dem nächsten.' && Kalendertage::urlaube([]) === [], 'kein Urlaub eingetragen, keine Verbindung');
check(Kalendertage::urlaube($basis([$urlaub('2027-05-07', '2027-05-10')])) === [] && Kalendertage::urlaube($basis([$urlaub('2027-05-03', '2027-05-14', 'u1', ['stunden' => ['10:00-12:00']]), ['art' => 'fortbildung'] + $urlaub('2027-06-07', '2027-06-18')])) === [], 'Brückentag, halbe Tage und Fortbildung lösen nichts aus');
// Zwei Urlaube Stoß an Stoß: danach zählt nur der zweite, davor nur der erste
$paket = $basis([$urlaub('2027-02-08', '2027-02-12'), $urlaub('2027-02-15', '2027-02-19', 'u2')]);
check(array_map($s, Kalendertage::alle('nach_urlaub', 1, $paket, '2027-12-31')) === ['02-22..02-28'] && array_map($s, Kalendertage::alle('vor_urlaub', 1, $paket, '2027-12-31')) === ['01-30..02-05'], 'zwei Urlaube hintereinander');
// Feiertag direkt danach: Die Woche beginnt mit dem ersten Praxistag
check($s(Kalendertage::naechstes('nach_urlaub', 1, $basis([$urlaub('2027-02-08', '2027-02-19')], [['datum' => '2027-02-22', 'name' => 'Feiertag']]))) === '02-23..03-01', 'erster Praxistag nach dem Urlaub');
// Vorbei und aus dem Paket verschwunden: „Nach dem Urlaub“ gilt trotzdem. Gelöscht oder verschoben, bevor er endet: weg
Kalendertage::merken($basis([$urlaub('2027-02-08', '2027-02-19')]));
Kalendertage::merken($basis([$urlaub('2027-02-01', '2027-02-12')]));
check($s(Kalendertage::naechstes('nach_urlaub', 1, Oeffnung::paket($k))) === '02-15..02-21' && Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube') === 1, 'verschobener Urlaub');
Kalendertage::merken($basis([$urlaub('2027-02-08', '2027-02-19')]));
Kalendertage::merken([]);
check(Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube') === 1, 'Verbindung weg: Gemerktes bleibt');
$um('2027-02-20'); Kalendertage::merken($basis());
check(Kalendertage::am('nach_urlaub', '2027-02-24', 1, $paket = $basis()) !== null && !Kalendertage::am('nach_urlaub', '2027-03-01', 1, $paket), 'beendeter Urlaub steht nicht mehr im Paket, die Woche danach gibt es trotzdem');
$um('2027-02-24', '18:00'); Kalendertage::merken($paket);
check($s(Kalendertage::am('nach_urlaub', '2027-02-24', 1, $paket)) === '02-22..02-28', 'auch mitten in der Woche danach');
$um('2027-06-05'); Kalendertage::merken($paket);
check(Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube') === 0, 'nach 100 Tagen vergessen');
// Nach dem Urlaub noch zwei Tage geschlossen: Am ersten Praxistag stehen auch sie nicht mehr im Paket. Die Woche danach beginnt trotzdem erst jetzt, und bestätigt bleibt bestätigt
$um('2027-05-20'); $lang = [$urlaub('2027-05-31', '2027-06-04'), ['art' => 'fortbildung'] + $urlaub('2027-06-07', '2027-06-08', 'f1')];
check($s(Kalendertage::naechstes('nach_urlaub', 1, $basis($lang))) === '06-09..06-15', 'geplant');
foreach (['2027-06-04', '2027-06-06', '2027-06-08', '2027-06-09', '2027-06-10'] as $t) { $um($t); Kalendertage::merken($paket = $basis(array_values(array_filter($lang, static fn(array $e): bool => $e['bis'] >= $t)))); check($s(Kalendertage::naechstes('nach_urlaub', 1, $paket)) === '06-09..06-15', "am $t: " . $s(Kalendertage::naechstes('nach_urlaub', 1, $paket))); }
Speicher::tun('DELETE FROM praxisurlaube');
$um('2027-01-12');
Kalendertage::merken($basis([$urlaub('2027-02-08', '2027-02-19')])); Kalendertage::merken($basis());
check(Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube') === 0, 'gelöscht, bevor er beginnt');
$paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);
check(Kalendertage::praxistageVorher('2027-01-21', 3, $paket) === '2027-01-18' && Kalendertage::praxistageVorher('2027-02-22', 1, $paket) === '2027-02-05', 'Praxistage zählen ohne Wochenende und Urlaub');

// ==== 3. Zeilen anlegen: Es gilt immer die oberste passende ===============================================================
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(count(Zeitplan::zeilen('akut', $paket)) === 1 && Zeitplan::zeilen('akut', $paket)[0]['name'] === 'Jede Woche' && Zeitplan::zahl(Terminarten::eine('akut'), Terminarten::zeiten('akut')) === 60, 'eine Zeile, 60 Zeiten in der Woche');
$p = Zeitplaene::probe('akut', 'nach_urlaub', ['zahl' => '1', 'zeit' => $woche('8-11')], $paket);
check($p['satz'] === ['Das sind ', '180 Termine in der Woche statt 60', '.'] && $p['naechstes'] === 'Nächstes Mal: Mo 22. bis Fr 26. Februar.' && $p['zeilen'] === [] && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === 1, 'die Vorschau rechnet und schreibt nichts: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$nach = Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => '1', 'zeit' => $woche('8-11')], 'Carla Beispiel');
check(Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => '2', 'zeit' => $woche('8-11')], 'Carla Beispiel') === $nach && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === 2, 'zweimal angelegt ist eine Zeile');
Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => '1', 'zeit' => $woche('8-11')], 'Carla Beispiel', $nach);
check([$gilt('2027-02-05'), $gilt('2027-02-22'), $gilt('2027-02-26'), $gilt('2027-03-01')] === ['normal', 'nach_urlaub', 'nach_urlaub', 'normal'] && $zeiten('2027-02-22') === '08:00–11:00' && $zeiten('2027-03-01') === '10:00–11:00' && count($frei('2027-02-22')) === 36, 'Woche nach dem Urlaub');
check($frei('2027-02-10') === [] && Frei::naechste('akut', $paket, 1, '2027-02-06')[0]['tag'] === '2027-02-22' && Frei::naechste('akut', $paket, 1, '2027-02-06')[0]['uhr'] === '08:00', 'im Urlaub nichts, danach ab 8 Uhr');
$ende = Zeitplaene::speichern($k, 'akut', 'quartal_ende', ['zahl' => 1, 'zeit' => []], 'x');
check($zeiten('2027-03-23') === '' && $gilt('2027-03-23') === 'quartal_ende' && $frei('2027-03-23') === [] && !Zeitplan::hatZeiten('gibtesnicht') && $zeiten('2027-03-18') === '10:00–11:00', 'alle Tage leer heißt: keine Termine, nicht „wie immer“');
$anfang = Zeitplaene::speichern($k, 'akut', 'quartal_anfang', ['zahl' => 2, 'zeit' => $woche('9-10')], 'x');
// Urlaub bis in den Januar: erst „nach dem Urlaub“, dann der Rest des Quartalsanfangs
$um('2026-12-01'); $jw = $basis([$urlaub('2026-12-21', '2027-01-06')]);
check([$gilt('2027-01-07'), $gilt('2027-01-13'), $gilt('2027-01-14'), $gilt('2027-01-17'), $gilt('2027-01-18')] === ['nach_urlaub', 'nach_urlaub', 'quartal_anfang', 'quartal_anfang', 'normal'], 'Rangfolge im Januar');
$um('2027-01-12'); $paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);
$vor = Zeitplaene::speichern($k, 'akut', 'vor_urlaub', ['zahl' => 1, 'zeit' => $woche('8-10')], 'x');
$tag = Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => '2027-02-23', 'zeiten' => '9-9:30'], 'Carla Beispiel');
check($gilt('2027-02-23') === 'tag' && $zeiten('2027-02-23') === '09:00–09:30' && $gilt('2027-02-24') === 'nach_urlaub', 'ein einzelner Tag geht allem vor');
$l = Zeitplan::zeilen('akut', $paket);
check(array_column($l, 'name') === ['Di 23. Februar', 'Nach dem Praxisurlaub', 'Vor dem Praxisurlaub', 'Am Quartalsanfang', 'Am Quartalsende', 'Sonst jede Woche'] && array_column(array_filter($l, static fn(array $z): bool => $z['gilt']), 'regel') === ['quartal_anfang'], 'Liste in der Rangfolge, genau eine gilt heute: ' . json_encode(array_column($l, 'name'), JSON_UNESCAPED_UNICODE));
foreach ([$ende, $anfang, $vor, $tag] as $id) Zeitplaene::loeschen($k, $id);
scheitert(fn() => Zeitplaene::loeschen($k, $tag), InvalidArgumentException::class, 'zweimal gelöscht');
check(scheitert(fn() => Zeitplaene::loeschen($k, Zeitplan::normal('akut', Zeit::heute())), InvalidArgumentException::class, '„Jede Woche“ löschen') !== '' && $zeiten('2027-01-13') === '08:00–09:00' && Speicher::zeilen('PRAGMA foreign_key_check') === [] && !Speicher::zahl('SELECT COUNT(*) FROM fenster WHERE plan NOT IN (SELECT id FROM zeitplaene)'), 'gelöscht samt Zeiträumen');

// Falsche Angaben: eine Meldung in ganzen Worten, es bleibt alles, wie es war
$paket = $basis([$urlaub('2027-02-08', '2027-02-19')], [['datum' => '2027-01-15', 'name' => 'Feiertag']]);
$vorher = Speicher::zeilen('SELECT * FROM zeitplaene ORDER BY id');
foreach ([['tag', ['ab' => '2027-01-15', 'zeiten' => '8-9'], 'An diesem Tag ist die Praxis geschlossen (Feiertag). Am Feiertag geht nur Einschieben.'], ['tag', ['ab' => '2027-02-10', 'zeiten' => '8-9'], 'An diesem Tag ist die Praxis geschlossen (Praxisurlaub). Bitte zuerst unter Praxis → Öffnungszeiten öffnen.'],
    ['tag', ['ab' => '2027-01-11', 'zeiten' => '8-9'], 'Dieser Tag ist schon vorbei.'], ['tag', ['ab' => '2028-02-01', 'zeiten' => '8-9'], 'Andere Zeiten gehen höchstens ein Jahr voraus.'], ['tag', ['zeiten' => '8-9'], 'Bitte den Tag angeben.'],
    ['normal', ['ab' => '2027-01-12', 'zeit' => WOCHE], 'Bitte ein Datum ab morgen wählen. Was heute schon gelten soll, ändern Sie bei „Jede Woche“.'], ['normal', ['ab' => '', 'zeit' => WOCHE], 'Bitte das Datum angeben.'],
    ['nach_urlaub', ['zahl' => '5', 'zeit' => WOCHE], 'Bitte 1 bis 4 Wochen wählen.'], ['nach_urlaub', ['zahl' => '1', 'zeit' => ['mi' => '8-8:03']], null], ['immer', [], 'Bitte wählen, wann die anderen Zeiten gelten.']] as [$regel, $in, $soll]) {
    $m = scheitert(fn() => Zeitplaene::speichern($k, 'akut', $regel, $in, 'x'), InvalidArgumentException::class, $regel . json_encode($in));
    check(($soll === null || $m === $soll) && Zeitplaene::probe('akut', $regel, $in, $paket)['fehler'] === $m, "$regel: $m");
}
check(scheitert(fn() => Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => '1', 'zeit' => ['mi' => '8-abends']], 'x'), InvalidArgumentException::class, 'Unsinn') !== '' && Speicher::zeilen('SELECT * FROM zeitplaene ORDER BY id') === $vorher, 'nichts geändert');
scheitert(fn() => Zeitplaene::speichern($k, 'gibtesnicht', 'tag', ['ab' => '2027-01-13', 'zeiten' => ''], 'x'), InvalidArgumentException::class, 'Terminart');

// ==== 4. Andere Zeiten an einem Tag =======================================================================================
$p = Zeitplaene::probe('akut', 'tag', ['ab' => '2027-01-13', 'zeiten' => '8-9, 16-17'], $paket);
check($p['satz'] === ['Das sind ', '24 Termine an diesem Tag statt 12', '.'] && $p['zeilen'] === ['16:00–17:00 liegt außerhalb der Sprechzeiten. Das ist erlaubt.'], 'Satz am Tag: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(Zeitplaene::probe('akut', 'tag', ['ab' => '2027-01-13', 'zeiten' => ''], $paket)['satz'] === ['Leer: An diesem Tag gibt es ', 'keine Akuttermine', '.'], 'leerer Tag');
check(Zeitplaene::tagSetzen($k, '2027-01-13', ['akut' => '8-9'], 'x') === 0 && $gilt('2027-01-13') === 'normal', 'wie sonst: keine Ausnahme');
check(Zeitplaene::tagSetzen($k, '2027-01-13', ['akut' => '8-9, 16-17'], 'Carla Beispiel') === 1 && count($frei('2027-01-13')) === 24 && $zeiten('2027-01-20') === '08:00–09:00', 'nur dieser eine Tag');
check(Zeitplaene::tagSetzen($k, '2027-01-13', ['akut' => '08:00-09:00'], 'x') === 1 && $gilt('2027-01-13') === 'normal', 'wieder von Hand wie sonst: Die Ausnahme ist weg');
Zeitplaene::tagSetzen($k, '2027-01-13', ['akut' => '16-17'], 'Carla Beispiel');
$p = Tagesplan::tag($k, '2027-01-13');
check($p['zeiten'] === ['akut' => '16:00–17:00'] && $p['plaene']['akut']['text'] === 'Andere Zeiten' && $p['bleibt']['akut'] === 100 && Zeitplaene::tagWieImmer($k, '2027-01-13') === 1 && $zeiten('2027-01-13') === '08:00–09:00', '„Wieder wie immer“');
// Umstellung auf Sommerzeit am Sonntag, 28.03.2027: Die Uhrzeiten bleiben richtig
Zeitplaene::tagSetzen($k, '2027-03-28', ['akut' => '1-4'], 'x');
check($frei('2027-03-28')[0] === '01:00' && !in_array('02:30', $frei('2027-03-28'), true) && in_array('03:55', $frei('2027-03-28'), true) && count($frei('2027-03-28')) === 23, 'Tag der Zeitumstellung');
Zeitplaene::tagWieImmer($k, '2027-03-28');
for ($i = 0, $t = '2027-03-01'; $i < 60; $i++, $t = Zeit::plus($t, 1)) Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => $t, 'zeiten' => '7-8'], 'x');
check(str_contains(scheitert(fn() => Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => $t, 'zeiten' => '7-8'], 'x'), InvalidArgumentException::class, '61 Tage'), 'Höchstens 60'), 'höchstens 60 Tage');
Speicher::tun("DELETE FROM fenster_arten WHERE fenster IN (SELECT id FROM fenster WHERE plan IN (SELECT id FROM zeitplaene WHERE regel = 'tag'))"); Speicher::tun("DELETE FROM fenster WHERE plan IN (SELECT id FROM zeitplaene WHERE regel = 'tag')"); Speicher::tun("DELETE FROM zeitplaene WHERE regel = 'tag'");

// ==== 5. Ab einem Datum ===================================================================================================
T2medSperre::bestaetigen('', 'Carla', $paket);
$ab = Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => '2027-02-01', 'zeit' => $woche('10-12')], 'x');
check($zeiten('2027-01-29') === '10:00–11:00' && $zeiten('2027-02-01') === '10:00–12:00' && $zeiten('2027-01-27') === '08:00–09:00' && $zeiten('2027-02-03') === '10:00–12:00' && $gilt('2027-02-22') === 'nach_urlaub', 'zum Stichtag, die Urlaubswoche gilt weiter');
check(array_column(Zeitplan::zeilen('akut', $paket), 'name') === ['Nach dem Praxisurlaub', 'Ab 1. Februar jede Woche', 'Sonst jede Woche'] && Terminarten::zeitenText('akut') === 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', 'heute noch die alten Zeiten');
$o = array_values(array_filter(T2medSperre::offen($paket), static fn(array $x): bool => str_starts_with($x['wann'], 'ab')));
check(count($o) === 1 && $o[0]['satz'] === 'Akuttermin, ab 1. Februar: Mo Di Mi Do Fr 10:00–12:00' && T2medSperre::gilt('akut', '2027-02-01', 600, 660, $paket) && !T2medSperre::gilt('akut', '2027-02-01', 660, 720, $paket) && !T2medSperre::gilt('akut', '2027-02-03', 600, 660, $paket), 'die Bestätigung der bisherigen Woche gilt weiter, gefragt wird nach dem Neuen: ' . json_encode($o, JSON_UNESCAPED_UNICODE));
Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => '2027-03-01', 'zeit' => WOCHE], 'x'); $april = Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => '2027-04-01', 'zeit' => WOCHE], 'x');
check(str_contains(scheitert(fn() => Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => '2027-05-01', 'zeit' => WOCHE], 'x'), InvalidArgumentException::class, 'vierter Stand'), 'Höchstens 3'), 'höchstens drei');
check(scheitert(fn() => Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => '2027-03-01', 'zeit' => WOCHE], 'x', $april), InvalidArgumentException::class, 'Datum doppelt') === 'Für dieses Datum gibt es schon eine Zeile.', 'zwei Zeilen auf ein Datum');
// Am Stichtag wird daraus „Jede Woche“; der alte Stand geht erst nach der Löschfrist, damit die Listen von früher stimmen
$um('2027-02-01');
check(Zeitplan::zeilen('akut', $paket)[3]['name'] === 'Sonst jede Woche' && Terminarten::zeitenText('akut') === 'Mo Di Mi Do Fr 10:00–12:00', 'ab dem Stichtag');
Terminarten::zeitenSpeichern($k, 'akut', $woche('9-12')); Zeitplaene::aufraeumen($k);
check($zeiten('2027-02-02') === '09:00–12:00' && $zeiten('2027-01-29') === '10:00–11:00' && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'normal'") === 4, '„Jede Woche“ ändern trifft den geltenden Stand');
$um('2027-02-20'); Zeitplaene::aufraeumen($k);
check(Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'normal'") === 3 && $zeiten('2027-03-02') === '10:00–11:00', 'abgelöster Stand nach der Löschfrist weg');
$um('2027-03-05'); $spaet = $neu('2027-03-09', '10:30');
check((Zeitplaene::probe('akut', 'normal', ['zeit' => $woche('14-15')], $paket)['zeilen'][0] ?? '') === '1 vergebener Termin liegt dann außerhalb und bleibt: Di 09.03., 10:30.', 'auch wenn der geltende und der abgelöste Stand beide ein Datum haben');
Termine::absagen($k, $spaet, 'x');
$um('2027-01-12');
foreach (Speicher::zeilen("SELECT id FROM zeitplaene WHERE regel = 'normal' AND ab > '2027-01-12'") as $z) Zeitplaene::loeschen($k, (int)$z['id']);
Speicher::tun("INSERT OR IGNORE INTO zeitplaene(terminart, regel) VALUES('akut', 'normal')");
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ==== 6. Vergebene Termine bleiben; „Termine klären“ nur, wenn es wirklich nicht passt ====================================
$paket = $basis();
$a = $neu('2027-01-13', '08:00'); $b = $neu('2027-01-13', '08:05'); $c = $neu('2027-02-24', '08:30');
check(Zeitplaene::probe('akut', 'tag', ['ab' => '2027-01-13', 'zeiten' => '16-17'], $paket)['zeilen'][0] === '2 vergebene Termine liegen dann außerhalb und bleiben: Mi 13.01., 08:00 und 08:05.', 'vorher gesagt: ' . json_encode(Zeitplaene::probe('akut', 'tag', ['ab' => '2027-01-13', 'zeiten' => '16-17'], $paket)['zeilen'], JSON_UNESCAPED_UNICODE));
check(Zeitplaene::probe('akut', 'normal', ['zeit' => ['mi' => '8:30-9'] + WOCHE], $paket)['zeilen'][0] === '2 vergebene Termine liegen dann außerhalb und bleiben: Mi 13.01., 08:00 und 08:05.', 'auch bei „Jede Woche“, nur für Tage, an denen sie gilt');
Zeitplaene::tagSetzen($k, '2027-01-13', ['akut' => '16-17'], 'x');
check(array_column(Termine::klaeren($k), 'id') === [$a, $b] && Termine::eins($k, $a)['stand'] === 'gebucht', 'geänderter Tag: beide stehen unter „Termine klären“');
// Der Urlaub kommt später in den Kalender: Mi 24.02. gälte dann 9–11, der Termin um 8:30 liegt aber in der gewöhnlichen Woche
Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => 1, 'zeit' => $woche('9-11')], 'x');
$paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);
check($zeiten('2027-02-24') === '09:00–11:00' && array_column(Termine::klaeren($k), 'id') === [$a, $b], 'spät eingetragener Urlaub meldet nichts');
Termine::absagen($k, $c, 'x');
check(Termine::zurueckholen($k, $c, 'x', true) === null && Termine::eins($k, $c)['stand'] === 'gebucht', 'Zurückholen in der Urlaubswoche');
$d = $neu('2027-02-24', '09:30');
check(Termine::eins($k, $d)['stand'] === 'gebucht' && Speicher::zahl('SELECT fenster FROM kontingent WHERE termin = ?', [$d]) >= 0 && Termine::eins($k, Termine::verlegen($k, $d, ['tag' => '2027-02-25', 'uhr' => '10:55'], 'x')['id'])['tag'] === '2027-02-25', 'Verlegen in der Urlaubswoche');
scheitert(fn() => $neu('2027-02-25', '08:00'), Belegt::class, 'außerhalb der geltenden Zeiten');
Zeitplaene::tagWieImmer($k, '2027-01-13');
check(Termine::klaeren($k) === [], '„Wieder wie immer“ räumt auch das weg');
// Zeit sperren geht nur, wo es Zeiten gibt: in der Urlaubswoche auch die zusätzlichen
$z = Zeitsperre::setzen(['tag' => '2027-02-22', 'von' => '09:00', 'bis' => '09:30'], 'x', $paket);
check($z['neu'] && $frei('2027-02-22')[0] === '09:30', 'zusätzliche Zeit gesperrt');
Zeitsperre::freigeben($z['id']);
scheitert(fn() => Zeitsperre::setzen(['tag' => '2027-03-01', 'von' => '09:00', 'bis' => '09:30'], 'x', $paket), InvalidArgumentException::class, 'dort gibt es keine Zeiten');

// ==== 7. In T2med gesperrt: je Eintreten, was die gewöhnliche Woche deckt, gilt gleich =====================================
Speicher::tun('DELETE FROM t2med_gesperrt'); T2medSperre::bestaetigen('akut', 'Carla', $paket);
check(T2medSperre::offen($paket) === [], '27 Tage vorher noch nichts zu tun: ' . T2medSperre::hinweis($paket));
$um('2027-02-01');
$o = T2medSperre::offen($paket);
check(count($o) === 1 && $o[0]['satz'] === 'Akuttermin nach dem Praxisurlaub, Mo 22. bis Fr 26. Februar, 09:00–11:00' && T2medSperre::hinweis($paket) === 'Bitte in T2med sperren: Akuttermin nach dem Praxisurlaub, Mo 22. bis Fr 26. Februar, 09:00–11:00.', '21 Tage vorher: ' . T2medSperre::hinweis($paket));
check(T2medSperre::gilt('akut', '2027-02-22', 600, 605, $paket) && !T2medSperre::gilt('akut', '2027-02-22', 540, 545, $paket) && !T2medSperre::gilt('akut', '2027-02-24', 600, 605, $paket), 'Mo 10 Uhr ist jede Woche gesperrt, 9 Uhr noch nicht');
T2medSperre::bestaetigenPosten([$o[0]['kennung'] . ':' . $o[0]['pruef']], 'Carla', $paket);
check(T2medSperre::offen($paket) === [] && T2medSperre::gilt('akut', '2027-02-24', 540, 545, $paket) && !T2medSperre::gilt('akut', '2027-03-03', 540, 545, $paket), 'bestätigt für dieses Mal');
$paket = $basis([$urlaub('2027-02-08', '2027-02-12')]);
check(count(T2medSperre::offen($paket)) === 1 && !T2medSperre::gilt('akut', '2027-02-15', 540, 545, $paket), 'der verschobene Urlaub ist ein neues Mal');
$um('2027-01-12'); $paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);
foreach (Speicher::zeilen("SELECT id FROM zeitplaene WHERE regel <> 'normal'") as $z) Zeitplaene::loeschen($k, (int)$z['id']);
Zeitplaene::tagSetzen($k, '2027-03-31', ['akut' => '8-9, 16-17'], 'x');
check(array_column(T2medSperre::offen($paket), 'satz') === ['Akuttermin, Mi 31. März, 16:00–17:00'], 'einzelner Tag sofort und nur, was fehlt: ' . T2medSperre::hinweis($paket));
Zeitplaene::tagWieImmer($k, '2027-03-31');
check(T2medSperre::offen($paket) === [] && Speicher::zahl('SELECT COUNT(*) FROM t2med_gesperrt WHERE plan NOT IN (SELECT id FROM zeitplaene)') === 0, 'mit der Zeile fällt die Bestätigung weg');
// Zwei Urlaube nah beieinander, „nach dem Urlaub“ drei Wochen lang: Jeder Tag gehört zu genau einem Mal, und nach dem Klick ist nichts mehr offen
$bestaetigt = static function () use (&$paket): array { $o = T2medSperre::offen($paket); T2medSperre::bestaetigenPosten(array_map(static fn(array $p): string => $p['kennung'] . ':' . $p['pruef'], $o), 'Carla', $paket); return array_column($o, 'wann'); };
$zwei = Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['zahl' => 3, 'zeit' => $woche('8-9, 10-11')], 'x');
$paket = $basis([$urlaub('2027-01-18', '2027-01-22'), $urlaub('2027-02-01', '2027-02-05', 'u2')]);
check(($o = $bestaetigt()) === ['Mo 25. bis Fr 29. Januar'] && T2medSperre::offen($paket) === [], 'nur die Tage bis zum nächsten Urlaub: ' . json_encode($o));
$um('2027-01-20'); check(($o = $bestaetigt()) === ['Mo 8. bis Fr 26. Februar'] && T2medSperre::offen($paket) === [] && T2medSperre::gilt('akut', '2027-02-08', 480, 485, $paket), 'der zweite Urlaub: ' . json_encode($o) . T2medSperre::hinweis($paket));
// Gezeigt war nur 8–9 Uhr; 10–11 Uhr ist nur gesperrt, solange die gewöhnliche Woche es ist
Terminarten::zeitenSpeichern($k, 'akut', $woche('14-15'));
check(count(T2medSperre::offen($paket)) === 3, 'die geänderte Woche und, was sie nicht mehr deckt, stehen gleich zusammen da: ' . T2medSperre::hinweis($paket)); T2medSperre::bestaetigen('akut', 'Carla', []);
check(!T2medSperre::gilt('akut', '2027-02-08', 600, 605, $paket) && T2medSperre::gilt('akut', '2027-02-08', 480, 485, $paket) && str_contains(T2medSperre::hinweis($paket), 'Fr 26. Februar: Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00.'), 'was die neue Woche nicht mehr deckt, wird gefragt: ' . T2medSperre::hinweis($paket));
$bestaetigt(); check(T2medSperre::offen($paket) === [] && T2medSperre::gilt('akut', '2027-02-08', 480, 485, $paket) && T2medSperre::gilt('akut', '2027-02-08', 600, 605, $paket), 'beides bestätigt');
Zeitplaene::loeschen($k, $zwei); Terminarten::zeitenSpeichern($k, 'akut', WOCHE); T2medSperre::bestaetigen('akut', 'Carla', []);
$um('2027-01-12'); $paket = $basis([$urlaub('2027-02-08', '2027-02-19')]);

// ==== 8. Pausen: Der Takt folgt von selbst ================================================================================
$ch = Terminarten::speichern($k, '', ['name' => 'Check-up', 'dauer' => '25']);
Terminarten::zeitenSpeichern($k, $ch, ['fr' => '8-12']);
Terminarten::speichern($k, $ch, ['puffer_nach' => '5']);
check((int)Terminarten::eine($ch)['takt'] === 30 && Frei::schritt(Terminarten::eine($ch)) === 30 && $frei('2027-01-15', $ch) === ['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], 'Dauer und Zeit danach: alle 30 Minuten');
Terminarten::speichern($k, $ch, ['puffer_vor' => '5']); check((int)Terminarten::eine($ch)['takt'] === 35, 'Zeit davor zählt mit');
Terminarten::speichern($k, $ch, ['takt' => '60']); Terminarten::speichern($k, $ch, ['dauer' => '20']); check((int)Terminarten::eine($ch)['takt'] === 60, 'eigener Takt bleibt');
Terminarten::speichern($k, $ch, ['takt' => '', 'puffer_vor' => '0', 'dauer' => '25']); check((int)Terminarten::eine($ch)['takt'] === 30, 'leer: wieder von selbst');
foreach (['puffer_vor' => '65', 'puffer_nach' => '3', 'takt' => '4'] as $f => $w) scheitert(fn() => Terminarten::speichern($k, $ch, [$f => $w]), InvalidArgumentException::class, "$f $w");
// Zeit davor darf vor dem Zeitraum liegen, die Kästchen stoßen nie aneinander
Terminarten::speichern($k, $ch, ['puffer_vor' => '10', 'puffer_nach' => '0']);
check($frei('2027-01-15', $ch)[0] === '08:00' && count($frei('2027-01-15', $ch)) === 7, 'erster Termin um 8, Vorbereitung ab 7:50');
Terminarten::speichern($k, $ch, ['puffer_vor' => '0', 'puffer_nach' => '5']);
Zeitplaene::speichern($k, $ch, 'quartal_anfang', ['zahl' => 2, 'zeit' => []], 'x');
check($frei('2027-01-15', $ch) === [] && $frei('2027-01-15') !== [] && Zeitplaene::probe($ch, 'nach_urlaub', ['zahl' => 1, 'zeit' => []], $paket)['satz'] === ['Alle Tage leer: Nach dem Praxisurlaub gibt es ', 'keine Termine „Check-up“', '.'], 'am Quartalsanfang keine Check-ups, Akut läuft weiter');
check(array_column(Frei::naechste($ch, $paket, 1), 'tag') === ['2027-01-22'], 'der nächste freie Check-up überspringt die Wochen');

// ==== 9. Unterbesetzt: ein Abzug, von Hand am Tag =========================================================================
check(!Besetzung::wirkt(), 'Vorgabe: alle Zeiten bleiben');
Besetzung::setzen('2027-01-14', 'knapp', 'Carla Beispiel');
check(count($frei('2027-01-14')) === 12, 'ohne Einstellung ändert sich nichts');
Besetzung::speichern('akut', '50');
check(Besetzung::wirkt() && $frei('2027-01-14') === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'] && count($frei('2027-01-21')) === 12, 'jede zweite Zeit, nur an diesem Tag');
try { $neu('2027-01-14', '10:05'); check(false, 'unterbesetzt ohne Rückfrage'); } catch (Belegt $e) { check($e->mehr && !$e->einschieben && $e->getMessage() === 'Wir sind an diesem Tag unterbesetzt. Diese Zeit bleibt sonst frei.', $e->getMessage()); }
$e = $neu('2027-01-14', '10:05', ['mehr' => 1]);
check(!Termine::eins($k, $e)['eingeschoben'] && Termine::klaeren($k) === [] && $frei('2027-01-14') === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'], 'mit Rückfrage ein gewöhnlicher Termin; nichts springt');
Besetzung::speichern('akut', '0');
check($frei('2027-01-14') === [] && Frei::naechste('akut', $paket, 1, '2027-01-14')[0]['tag'] === '2027-01-15' && Termine::eins($k, $e)['stand'] === 'gebucht', 'keine: Vergebenes bleibt, gesucht wird ab dem nächsten Tag');
$l = Tagesplan::gebuendelt(Tagesplan::tag($k, '2027-01-14')['zeilen']);
check(array_map(static fn(array $z): array => [$z['typ'], $z['uhr'], $z['zahl'] ?? 1], $l) === [['frei', '10:00', 1], ['termin', '10:05', 1], ['frei', '10:10', 10]], 'aufeinanderfolgende Zeiten sind eine Zeile');
// Zeiten, die jemand für genau diesen Tag eingetragen hat, gelten ohne Abzug
Zeitplaene::tagSetzen($k, '2027-01-14', ['akut' => '10-10:30'], 'x');
check(count($frei('2027-01-14')) === 5, 'von Hand gewinnt');
Zeitplaene::tagWieImmer($k, '2027-01-14');
Besetzung::setzen('2027-01-14', '', 'x');
check(count($frei('2027-01-14')) === 11 && Besetzung::knapp('2027-01-14')['quelle'] === '', 'aufgehoben');
foreach ([['2027-01-14', 'viel'], ['2027-01-11', 'knapp']] as [$t, $wie]) scheitert(fn() => Besetzung::setzen($t, $wie, 'x'), InvalidArgumentException::class, "$t $wie");
foreach (['30', 'x', null, []] as $w) scheitert(fn() => Besetzung::speichern('akut', $w), InvalidArgumentException::class, 'Anteil');
// Mit Luft: Zuerst fragt das Programm nach dem fehlenden Team
Besetzung::speichern('akut', '50'); Besetzung::setzen('2027-01-21', 'knapp', 'x'); Terminarten::speichern($k, 'akut', ['luft' => '5']);
check($frei('2027-01-21') === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'] && Speicher::zahl("SELECT COUNT(*) FROM tage WHERE wer <> '' AND wer IS NOT NULL") === 0, 'Luft auf den ungeraden Zeiten, die Tagessperre bleibt unberührt: ' . implode(' ', $frei('2027-01-21')));

// ==== 10. Pflege ==========================================================================================================
Zeitplaene::tagSetzen($k, '2027-01-14', ['akut' => '8-9'], 'x');
$um('2027-01-25'); Pflege::lauf($k); check(Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'tag'") === 1, 'vergangener Tag bleibt bis zur Löschfrist');
$um('2027-02-15'); Pflege::lauf($k); check(Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'tag'") === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'danach weg');
echo "Kalender: andere Zeiten, Rangfolge, Urlaub und Quartal, Pausen, unterbesetzt und „In T2med gesperrt“ in Ordnung.\n";
