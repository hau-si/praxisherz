<?php
declare(strict_types=1);
// Jahr, Umschalter und was Tag, Woche und Jahr mit anzeigen: Praktikanten, Abwesende, weniger Personal, Praxisvertretungen. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Aktionen, Ansicht, Besetzung, EinstAnsicht, JahrAnsicht, Mitanzeige, Oeffnung, Speicher, TagAnsicht, Terminarten, WocheAnsicht, Zeit};

$dir = einrichten();
$verb = static function (array $vertreten) use ($dir): void {
    verbinden($dir, [['art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-08-09', 'bis' => '2027-08-27', 'stunden' => []]], [['datum' => '2027-01-13', 'name' => 'Probefeiertag'], ['datum' => '2027-11-01', 'name' => 'Allerheiligen']]);
    $d = json_decode((string)file_get_contents("$dir/verb/kalender.json"), true); $d['zeiten']['vertreten'] = $vertreten; file_put_contents("$dir/verb/kalender.json", json_encode($d));
};
$verb([['von' => '2027-01-14', 'bis' => '2027-02-02', 'praxis' => 'Praxis <Nord>'], ['von' => 'x', 'bis' => '2027-01-20', 'praxis' => 'Unlesbar'], 'quatsch', ['von' => '2027-01-14', 'bis' => '2027-01-15', 'praxis' => ['x']]]);
Speicher::$data = "$dir/daten"; $k = modul($dir); $paket = Oeffnung::paket($k);
Ansicht::$r = ['kalender' => true, 'absagen_alle' => true, 'sperren' => true, 'einstellen' => true]; Ansicht::$csrf = 'c';
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Besetzung::$ordner = "$dir/kalender_personal"; mkdir(Besetzung::$ordner); $datei = Besetzung::$ordner . '/plan.json';
$plan = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/personal/tests/plan-beispiel.json'), true);
$plan['stand'] = '2027-01-11';
$melden = static function (array $mehr) use ($datei, $plan): void { file_put_contents($datei, json_encode($mehr + $plan)); };
$texte = static fn(string $tag, string $wo = 'tag', mixed ...$x): array => array_column(Mitanzeige::marken($paket, $tag, $wo, ...$x), 'text');

// ---- Ohne Modul Personal ----
check(Mitanzeige::lesen() === null && $texte('2027-01-14') === ['Wir vertreten Praxis <Nord>'] && $texte('2027-01-12') === [], 'ohne Meldung nur die Praxisvertretung; Unlesbares wird übergangen');
check(str_contains(EinstAnsicht::seite($k, ''), 'Von dort liegt zurzeit nichts vor.'), 'die Einstellungen sagen, woher es käme');

// ---- Beispieldatei des Moduls Personal: beide Module meinen dasselbe Format ----
$melden([]);
$d = Mitanzeige::lesen();
check($d !== null && count($d['team']) === count($plan['team']) && count($d['lehr']) === count($plan['lehr']) && array_keys($d['knapp']) === $plan['knapp'] && $d['team'] && $d['lehr'] && $d['knapp'], 'jede Angabe des Beispiels ist lesbar');

// ---- Prüfen: Falsches fällt einzeln weg ----
$melden(['team' => [['name' => 'Carla M.', 'halb' => '', 'von' => '2027-01-14', 'bis' => '2027-01-20', 'grund' => 'krank'], ['name' => 'Tom B.', 'halb' => 'nm', 'von' => '2027-01-14', 'bis' => '2027-01-14'], ['name' => '', 'von' => '2027-01-14', 'bis' => '2027-01-14'],
    ['name' => 'X', 'von' => '2027-02-30', 'bis' => '2027-03-01'], ['name' => 'Y', 'von' => '2027-01-20', 'bis' => '2027-01-14'], 7], 'lehr' => [['name' => 'Paul R.', 'art' => 'PJ', 'von' => '2027-01-14', 'bis' => '2027-01-14'], ['name' => 'Ohne Art', 'von' => '2027-01-15', 'bis' => '2027-01-15']], 'knapp' => ['2027-01-11', '2027-01-14', '2027-10-05', 'x', 3]]);
check($texte('2027-01-14') === ['weniger Personal', 'Carla M. abwesend', 'Tom B. nachmittags abwesend', 'PJ: Paul R.', 'Wir vertreten Praxis <Nord>'], json_encode($texte('2027-01-14'), JSON_UNESCAPED_UNICODE));
check($texte('2027-01-15') === ['Carla M. abwesend', 'Praktikum: Ohne Art', 'Wir vertreten Praxis <Nord>'], 'ohne Art');
check($texte('2027-01-14', 'tag', true) === ['Wir vertreten Praxis <Nord>'] && !in_array('weniger Personal', $texte('2027-01-14', 'tag', false, true), true), 'Praxis zu: nur die Vertretung; „unterbesetzt“ steht schon da: nicht doppelt');
check(array_keys(Mitanzeige::knappe('2027-01-01', '2027-12-31', 'jahr')) === ['2027-01-14', '2027-10-05'], 'weniger Personal nur ab heute, auch über die 92 Tage von besetzung.json hinaus');
Besetzung::setzen('2027-01-14', 'normal', 'Carla'); Besetzung::setzen('2027-01-19', 'knapp', 'Carla');
check(array_keys(Mitanzeige::knappe('2027-01-01', '2027-12-31', 'jahr')) === ['2027-10-05', '2027-01-19'], 'von Hand geht vor');
Besetzung::setzen('2027-01-14', '', 'Carla'); Besetzung::setzen('2027-01-19', '', 'Carla');
foreach (['kein json', '{"format":2}', json_encode(['stand' => '2027-01-01'] + $plan), json_encode(['stand' => 'x'] + $plan), json_encode(['von' => '2027-01-01', 'bis' => '2026-01-01'] + $plan), str_repeat(' ', (1 << 20) + 1)] as $x) { file_put_contents($datei, $x); check(Mitanzeige::lesen() === null, 'gilt nicht: ' . substr($x, 0, 30)); }

// ---- Tag, Woche, Jahr ----
$melden(['stand' => '2027-01-12', 'team' => [['name' => 'Carla <M>', 'halb' => '', 'von' => '2027-01-13', 'bis' => '2027-02-03']], 'lehr' => [['name' => 'Paul R.', 'art' => 'PJ', 'von' => '2027-03-01', 'bis' => '2027-03-31']], 'knapp' => ['2027-01-14']]);
$t = TagAnsicht::seite($k, '2027-01-14', 0, 0, '', '');
check(str_contains($t, '<ul class="kal-marken" aria-label="An diesem Tag"><li class="knapp"><i class="m-knapp"></i>weniger Personal</li><li><i class="m-team"></i>Carla &lt;M&gt; abwesend</li><li><i class="m-vertreten"></i>Wir vertreten Praxis &lt;Nord&gt;</li></ul>'), 'Marken am Tag, maskiert');
check(!str_contains(TagAnsicht::seite($k, '2027-01-12', 0, 0, '', ''), 'kal-marken') && !str_contains(TagAnsicht::seite($k, '2027-01-13', 0, 0, '', ''), 'kal-marken'), 'nichts anzuzeigen und Feiertag: keine leere Zeile');
$w = WocheAnsicht::seite($k, '2027-01-12');
check(substr_count($w, 'kal-marken') === 2 && substr_count($w, 'weniger Personal') === 1, 'Woche: Donnerstag und Freitag');
$j = JahrAnsicht::seite($k, null);
check(substr_count($j, 'class="kal-jm"') === 12 && preg_match_all('~href="[^"]*/\?tag=2027-\d\d-\d\d"~', $j) === 365 && !str_contains($j, 'style='), 'zwölf Monate, 365 Tage, kein style');
check(str_contains($j, '<span class="m-team a13 l19">Carla &lt;M&gt;</span>') && str_contains($j, '<span class="m-team a1 l3">Carla &lt;M&gt;</span>') && str_contains($j, '<span class="m-lehr a1 l31">PJ: Paul R.</span>') && str_contains($j, '<span class="m-vertreten a14 l18">'), 'Balken je Monat, über den Monatswechsel geteilt');
check(str_contains($j, 'title="Do 14.01. weniger Personal, Carla &lt;M&gt; abwesend, Wir vertreten Praxis &lt;Nord&gt;"') && str_contains($j, 'title="Mi 13.01. Feiertag: Probefeiertag, Carla &lt;M&gt; abwesend"') && str_contains($j, 'class="we zu"') && str_contains($j, 'Praxis zu: Praxisurlaub'), 'jeder Tag sagt in Worten, was ist');
check(str_contains($j, 'class="heute"') && str_contains($j, 'class="vorbei"') && str_contains($j, 'title="Jahr danach"') && !str_contains($j, 'title="Jahr davor"') && str_contains($j, 'Vergangene Schließungen'), 'laufendes Jahr');
$n = JahrAnsicht::seite($k, '2028-05-01');
check(preg_match_all('~/\?tag=2028-\d\d-\d\d"~', $n) === 366 && str_contains($n, 'title="Jahr davor"') && !str_contains($n, 'title="Jahr danach"'), 'nächstes Jahr, Schaltjahr');
check([JahrAnsicht::jahr('2020-01-01'), JahrAnsicht::jahr('2040-01-01'), JahrAnsicht::jahr(null)] === [2027, 2028, 2027], 'nur laufendes und nächstes Jahr');
$jetzt = Zeit::$jetzt; Zeit::$jetzt = (int)Zeit::punkt('2027-12-05', 540); check(JahrAnsicht::jahr(null) === 2028 && JahrAnsicht::jahr('2027-12-05') === 2027, 'im Dezember zuerst das nächste Jahr'); Zeit::$jetzt = $jetzt;

// ---- Umschalter ----
$kopf = Ansicht::kopfzeile('/jahr');
check(preg_match('~<p class="zeitwahl" role="group" aria-label="Zeitraum"><a href="[^"]*/">Tag</a><a href="[^"]*/woche">Woche</a><a href="[^"]*/jahr" aria-current="page">Jahr</a></p>~', $kopf) === 1 && str_contains($kopf, '<h1>Jahr</h1>'), 'Umschalter im Kopf');
Ansicht::$tag = '2027-03-04'; $kopf = Ansicht::kopfzeile('/woche'); Ansicht::$tag = '';
check(str_contains($kopf, '/?tag=2027-03-04">Tag') && str_contains($kopf, '/jahr?tag=2027-03-04">Jahr') && str_contains($kopf, '/woche" aria-current'), 'der gewählte Tag bleibt');
Ansicht::$r['kalender'] = false; check(!str_contains(Ansicht::kopfzeile('/einstellungen'), 'zeitwahl'), 'ohne Recht kein Umschalter'); Ansicht::$r['kalender'] = true;

// ---- Einstellungen: zwölf Schalter, jeder wirkt nur in seiner Ansicht ----
$e = EinstAnsicht::seite($k, '');
check(preg_match_all('/value="anzeige-(lehr|team|knapp|vertreten)-(tag|woche|jahr)"/', $e) === 12 && str_contains($e, 'aria-label="Praktikanten, Woche ausschalten"'), 'zwölf Schalter');
check(Aktionen::tun($k, ['aktion' => 'schalter', 'was' => 'anzeige-team-tag', 'an' => '0'], 'carla', 'Carla') === ['Ausgeschaltet.', '/einstellungen#anzeige'], 'Schalter');
check($texte('2027-01-15') === ['Wir vertreten Praxis <Nord>'] && count($texte('2027-01-15', 'woche')) === 2 && str_contains(JahrAnsicht::seite($k, null), 'm-team'), 'nur am Tag aus');
foreach (array_keys(Mitanzeige::ARTEN) as $a) Mitanzeige::setzen("anzeige-$a-jahr", false);
$j = JahrAnsicht::seite($k, null); check(preg_match('/m-(team|lehr|knapp|vertreten)/', $j) === 0 && str_contains($j, 'Feiertag'), 'alles aus: auch nicht in der Legende');
foreach (['anzeige-team', 'anzeige-x-tag', 'anzeige-team-monat', 'anzeige-team-tag-x'] as $x) scheitert(fn() => Mitanzeige::setzen($x, true), InvalidArgumentException::class, $x);
echo "kalender: Jahr und was mit angezeigt wird in Ordnung\n";
