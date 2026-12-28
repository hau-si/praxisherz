<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Sono: Herde (Maße, Volumen, Wachstum, Vorbefund), EU-TIRADS-Rechner mit allen Zweigen und Grenzwerten, „Übernehmen“ und dessen Verfall,
// Vorgehen nie vorbelegt. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Ansicht, Bausteine, Herde, Pdf, Speicher, Studien, Tirads};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
$dir = sys_get_temp_dir() . '/sono-tirads-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/sono.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/sono.json", '{}');
Speicher::$data = "$dir/daten";
$k = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel'], "$dir/verbindungen", "$dir/schluessel");
$wer = 'Dr. med. Erika Beispiel';
$leer = Herde::neu([], 'o2', 'knoten');

// --- Maße, Volumen, Wachstum ---
check(Herde::mass('7.5') === '7,5' && Herde::mass(' 18 mm') === '18' && Herde::mass('0') === '' && Herde::mass('-3') === '' && Herde::mass('abc') === '' && Herde::mass(['x']) === '', 'Maße lesen');
$h = ['a' => '20', 'b' => '10', 'c' => '10'] + $leer;
check(abs(Herde::volumen($h) - 1.04) < 1e-9 && Herde::ml(1.04) === '1,0 ml' && Herde::volumen(['c' => ''] + $h) === null, 'Volumen a×b×c×0,52 in ml');
$w = static fn(array $neu, array $alt): ?array => Herde::wachstum(['a' => (string)$neu[0], 'b' => (string)$neu[1], 'c' => (string)$neu[2], 'vor' => ['a' => (string)$alt[0], 'b' => (string)$alt[1], 'c' => (string)$alt[2]]] + $leer);
check($w([12, 12, 10], [10, 10, 10])['relevant'] === true, 'zwei Durchmesser um genau 20 % und 2 mm');
check($w([12, 11, 10], [10, 10, 10])['relevant'] === false, 'nur ein Durchmesser');
check($w(['11,9', '11,9', 10], [10, 10, 10])['relevant'] === false, 'zwei Durchmesser knapp unter der Grenze (Volumen +42 %)');
check($w([6, 6, 5], [5, 5, 5])['relevant'] === false, '20 %, aber nur 1 mm');
check($w([15, 10, 10], [10, 10, 10])['relevant'] === false && $w(['15,1', 10, 10], [10, 10, 10])['relevant'] === true, 'Volumen genau 50 % nicht, darüber ja');
check($w([10, 18, 12], [18, 12, 10])['relevant'] === false && str_contains($w([10, 18, 12], [18, 12, 10])['text'], '±0 %'), 'andere Reihenfolge der Maße ist kein Wachstum');
check(str_contains($w([9, 9, 9], [10, 10, 10])['text'], '–27 %') && Herde::wachstum($h) === null, 'kleiner geworden bzw. kein Vergleich');
$u = static fn($a, $b, $c, array $m = []): string => Herde::ungewoehnlich('schilddruese', $m + ['a' => (string)$a, 'b' => (string)$b, 'c' => (string)$c] + $leer);
check($u(18, 12, 14) === '' && str_contains($u(180, 12, 14), 'ungewöhnlich groß') && str_contains($u('1,8', '1,2', '1,4'), 'Zentimeter') && str_contains($u(40, 4, 10), 'passen schlecht'), 'ungewöhnliche Maße');
check($u(180, 12, 14, ['best' => '180|12|14']) === '' && $u(181, 12, 14, ['best' => '180|12|14']) !== '', 'Bestätigung gilt nur für genau diese Maße');

// --- Rechner: alle Zweige ---
$r = static fn(string $aufbau, string $echo = '', string $form = '', string $rand = '', string $kalk = '', string $art = 'knoten'): array => Tirads::rechnen(['aufbau' => $aufbau, 'echo' => $echo, 'form' => $form, 'rand' => $rand, 'kalk' => $kalk, 'art' => $art] + $leer);
check($r('zyste')['stufe'] === 2 && $r('schwamm')['stufe'] === 2 && $r('schwamm', 'gleich', 'oval', 'glatt', 'nein')['stufe'] === 2, 'reine Zyste, schwammartig = 2');
foreach ([['kalk', 'ja', 'Mikrokalk'], ['form', 'nicht', 'nicht oval'], ['rand', 'unregelm', 'unregelmäßiger Rand']] as [$feld, $wert, $wort]) {
    foreach (['zyste', 'schwamm'] as $auf) { $x = Tirads::rechnen([$feld => $wert, 'aufbau' => $auf] + $leer); check($x['stufe'] === 0 && str_contains($x['widerspruch'], $wort), "$auf mit $wort: Hinweis statt Ergebnis"); }
}
check($r('zyste', 'gleich')['widerspruch'] !== '' && $r('schwamm', 'stark')['widerspruch'] !== '' && $r('solide', 'gleich', 'oval', 'glatt', 'nein', 'zyste')['widerspruch'] !== '', 'weitere Widersprüche');
foreach (['solide', 'gemischt'] as $auf) foreach (['reich' => 3, 'gleich' => 3, 'leicht' => 4] as $echo => $st) {
    check($r($auf, $echo, 'oval', 'glatt', 'nein')['stufe'] === $st, "$auf, $echo = $st");
    check($r($auf, $echo, 'nicht', 'glatt', 'nein')['stufe'] === 5 && $r($auf, $echo, 'oval', 'unregelm', 'nein')['stufe'] === 5 && $r($auf, $echo, 'oval', 'glatt', 'ja')['stufe'] === 5, "$auf, $echo mit einem Hochrisikomerkmal = 5");
}
check($r('solide', 'stark', 'oval', 'glatt', 'nein')['stufe'] === 5 && $r('solide', 'stark', 'oval', 'glatt', 'nein')['gruende'] === ['stark echoarm und solide'], 'stark echoarm und solide = 5');
check($r('gemischt', 'stark', 'oval', 'glatt', 'nein')['stufe'] === 0 && $r('gemischt', 'stark', 'oval', 'glatt', 'nein')['widerspruch'] !== '' && $r('gemischt', 'stark', 'nicht', 'glatt', 'nein')['stufe'] === 5, 'stark echoarm, nicht solide: keine geratene Stufe');
check($r('')['fehlt'] === ['Aufbau', 'Echogenität', 'Form', 'Rand', 'Mikrokalk'] && $r('', 'stark', 'nicht', 'unregelm', 'ja')['fehlt'] === ['Aufbau'], 'ohne Aufbau kein Ergebnis');
foreach ([['', 'oval', 'glatt', 'nein', 'Echogenität'], ['stark', '', 'glatt', 'nein', 'Form'], ['stark', 'nicht', '', 'nein', 'Rand'], ['stark', 'nicht', 'unregelm', '', 'Mikrokalk']] as [$e, $f, $ra, $ka, $was]) {
    $x = $r('solide', $e, $f, $ra, $ka);
    check($x['stufe'] === 0 && $x['fehlt'] === [$was], "$was fehlt: kein Ergebnis");
}

// --- Vorschlag: alle Größengrenzen ---
$vo = static fn(int $st, float $mm, bool $lk = false, bool $wa = false, bool $gut = false): string => Tirads::vorschlag($st, $mm, $lk, $wa, $gut, Tirads::VORGABE)['text'];
$keine = 'Keine Kontrolle des Schilddrüsenknotens nötig'; $fnp = 'Überweisung zur Feinnadelpunktion'; $j35 = 'Kontrolle Sono Schilddrüse in 3–5 Jahren'; $j1 = 'Kontrolle Sono Schilddrüse in 1 Jahr'; $m612 = 'Kontrolle Sono Schilddrüse in 6–12 Monaten, Überweisung zur Feinnadelpunktion anbieten';
foreach ([[2, 10, $keine], [2, 10.1, $j35], [2, 60, $j35], [3, 9.9, $keine], [3, 10, $j35], [3, 20, $j35], [3, 20.1, $fnp], [4, 5, $j1], [4, 15, $j1], [4, 15.1, $fnp], [5, 4, $m612], [5, 10, $m612], [5, 10.1, $fnp]] as [$st, $mm, $soll])
    check($vo($st, $mm) === $soll, "Stufe $st, $mm mm: " . $vo($st, $mm));
foreach ([2, 3, 4, 5] as $st) check(str_contains($vo($st, 5, true), 'Halslymphknoten') && str_starts_with($vo($st, 5, true, true, true), 'Überweisung') && str_contains($vo($st, 5, false, true), 'Wachstum'), "Stufe $st: Lymphknoten und Wachstum gehen vor");
check($vo(3, 30, false, false, true) === $j35 && $vo(4, 30, false, false, true) === $j35 && $vo(5, 5, false, false, true) === 'Überweisung zur erneuten Feinnadelpunktion' && $vo(2, 5, false, false, true) === $keine, 'frühere gutartige Punktion');

// --- Einstellungen ---
check(!Tirads::an() && Tirads::einstellung()['werte'] === Tirads::VORGABE, 'Vorgabe aus');
wirft(static fn() => Tirads::speichern(true, null, false, $wer), 'Einschalten ohne „fachlich geprüft“');
wirft(static fn() => Tirads::speichern(true, null, true, $wer), 'Einschalten ohne Zustimmung zum Testbetrieb');
Speicher::setzen('tirads', json_encode(['an' => true, 'werte' => Tirads::VORGABE, 'frei' => ['wer' => $wer, 'zeit' => 1]]));
check(!Tirads::an(), 'früher eingeschaltet, aber ohne Zustimmung: aus');
Tirads::speichern(true, null, true, $wer, 1780000000, true);
check(Tirads::einstellung()['test'] === ['wer' => $wer, 'zeit' => 1780000000], 'Zustimmung mit Name und Tag');
Tirads::speichern(false, null, false, 'Andere Person');
Tirads::speichern(true, null, true, $wer, 1780000000);
check(Tirads::an() && Tirads::einstellung()['test']['wer'] === $wer, 'Zustimmung bleibt, einmal genügt');
check(Tirads::an() && Tirads::einstellung()['frei'] === ['wer' => $wer, 'zeit' => 1780000000] && !Tirads::einstellung()['eigen'], 'eingeschaltet, Name und Tag gemerkt');
wirft(static fn() => Tirads::speichern(true, ['g4' => '12'] + Tirads::VORGABE, false, $wer), 'andere Werte ohne „fachlich geprüft“');
foreach ([['g4' => '0'], ['g4' => '1,5'], ['g4' => 'x'], ['g3a' => '30'], ['i4' => ['5', '3', 'J']], ['i4' => ['1', '1', 'T']], ['i4' => 'x']] as $falsch) wirft(static fn() => Tirads::wertePruefen($falsch + Tirads::VORGABE), 'unmöglicher Wert ' . json_encode($falsch));
Speicher::setzen('tirads', json_encode(['an' => true, 'werte' => ['g4' => 'kaputt'] + Tirads::VORGABE, 'frei' => ['wer' => $wer, 'zeit' => 1], 'test' => ['wer' => $wer, 'zeit' => 1]]));
check(!Tirads::an(), 'beschädigte Werte: lieber nicht rechnen');
Tirads::speichern(true, null, true, $wer);

// --- Untersuchung: Vorbefund, Übernehmen, Verfall ---
$pat = ['name' => 'Petra Platzhalter', 'geburtsdatum' => '1975-11-03', 'nummer' => '2203', 'geschlecht' => 'w'];
$t0 = strtotime('2026-07-05 10:00');
$frueher = Studien::anlegen($pat, 'schilddruese', 0, 'hand', 'anna', '', $t0);
$v = Bausteine::vorlage('schilddruese');
$laden = static fn(int $id): array => Studien::befund($k, Studien::eins($id));
$speichern = static function (int $id, callable $f, array $tun = []) use ($k, $laden, $wer): array { $b = $laden($id); return Studien::befundSpeichern($k, $id, $f($b), $wer, null, $tun); };
$so = static fn(array $b): array => $b;
$masse = static fn(string $a, string $b, string $c): callable => static function (array $x) use ($a, $b, $c): array { $x['herde'][0] = ['a' => $a, 'b' => $b, 'c' => $c] + $x['herde'][0]; return $x; };
$merk = static fn(array $m, string $lk = 'unauff'): callable => static function (array $x) use ($m, $lk): array { $x['herde'][0] = $m + $x['herde'][0]; $x['lk'] = $lk; return $x; };
$b = $speichern($frueher, $so, ['neu' => 'o2:knoten']);
check(count($b['herde']) === 1 && $b['herde'][0]['id'] === 'h1' && !in_array('kein Knoten', $b['organe']['o2']['c'], true) && in_array('kein Knoten', $b['organe']['o1']['c'], true), 'Knoten angelegt, „kein Knoten“ nur dort abgewählt');
$b = $speichern($frueher, $masse('16', '11', '13'));
$ruhig = ['aufbau' => 'solide', 'echo' => 'leicht', 'form' => 'oval', 'rand' => 'glatt', 'kalk' => 'nein'];
$b = $speichern($frueher, $merk($ruhig));
$b = $speichern($frueher, static fn($x) => ['beurteilung' => 'Knoten links, damals von Hand beurteilt.', 'hand' => true, 'procedere' => 'Kontrolle in 6 Monaten'] + $x);
Speicher::pdo()->exec("UPDATE studien SET status = 'uebertragen', uebertragen = erstellt WHERE id = $frueher");

$heute = Studien::anlegen($pat, 'schilddruese', 0, 'hand', 'anna');
$b = $laden($heute);
check($b['vor']['id'] === $frueher && $b['herde'][0]['vor']['a'] === '16' && $b['herde'][0]['a'] === '' && $b['herde'][0]['aufbau'] === '' && $b['lk'] === '', 'Vorbefund: Herd verknüpft, Maße und Merkmale leer');
check($b['procedere'] === '' && !$b['hand'] && !str_contains($b['beurteilung'], 'damals von Hand'), 'Procedere und eigene Beurteilung nicht aus dem Vorbefund');
check(str_contains(json_encode(Bausteine::text('schilddruese', $b)['zeilen'], JSON_UNESCAPED_UNICODE), 'heute nicht gemessen; zuletzt 05.07.2026: 16 × 11 × 13 mm (1,2 ml)'), 'Befundtext mit „zuletzt“: ' . json_encode(Bausteine::text('schilddruese', $b)['zeilen'], JSON_UNESCAPED_UNICODE));
$b = $speichern($heute, $so, ['vor_proc' => true]);
check($b['procedere'] === 'Kontrolle in 6 Monaten', 'Procedere von zuletzt mit einem Klick');
$b = $speichern($heute, static fn($x) => ['procedere' => ''] + $x, ['vor_beu' => true]);
check($b['hand'] && str_contains($b['beurteilung'], 'damals von Hand'), 'Beurteilung von zuletzt mit einem Klick');
$b = $speichern($heute, static fn($x) => ['hand' => false] + $x);

$b = $speichern($heute, $masse('18', '12', '14'));
$e = Tirads::ergebnis($b['herde'][0], $b['lk']);
check($e['stufe'] === 0 && $e['vorschlag'] === null && in_array('Lymphknoten', $e['fehlt'], true) && in_array('Aufbau', $e['fehlt'], true), 'es fehlen Angaben');
$b = $speichern($heute, $merk($ruhig));
$e = Tirads::ergebnis($b['herde'][0], $b['lk']);
check($e['stufe'] === 4 && $e['vorschlag']['text'] === $fnp && $b['procedere'] === '' && Tirads::stufe($b['herde'][0]) === 0 && !str_contains(json_encode(Bausteine::text('schilddruese', $b)), 'TIRADS'), 'errechnet, aber nirgends eingetragen');
check(Tirads::ergebnis($b['herde'][0], 'unauff', true)['vorschlag'] === null, 'Widerspruch mit dem Abschnitt Halslymphknoten');
$b = $speichern($heute, $so, ['tirads' => 'h1:0123456789abcdef']);
check($b['herde'][0]['tirads'] === null && Studien::$hinweis !== '' && $b['procedere'] === '', 'Übernehmen gilt nur für das gezeigte Ergebnis');
$uebernehmen = static function (int $id) use ($laden, $speichern, $so): array { $b = $laden($id); return $speichern($id, $so, ['tirads' => 'h1:' . Tirads::ergebnis($b['herde'][0], $b['lk'])['kennung']]); };
$b = $uebernehmen($heute);
$t = $b['herde'][0]['tirads'];
check($b['procedere'] === $fnp && Tirads::stufe($b['herde'][0]) === 4 && str_contains($b['beurteilung'], 'EU-TIRADS 4') && !str_contains($b['beurteilung'], 'Überweisung'), 'übernommen: Procedere gesetzt, Beurteilung ohne Empfehlung');
check($t['wer'] === $wer && $t['errechnet'] === 4 && $t['stufe'] === 4 && $t['fassung'] === Tirads::FASSUNG && $t['quelle'] === Tirads::QUELLE && $t['eingaben']['a'] === '18' && $t['eingaben']['lk'] === 'unauff' && $t['werte'] === Tirads::VORGABE, 'Eingaben, Stufe, Fassung und wer gespeichert');
$roh = (string)Speicher::pdo()->query("SELECT befund FROM studien WHERE id = $heute")->fetchColumn();
check(!str_contains($roh, 'tirads') && !str_contains($roh, 'echoarm'), 'verschlüsselt gespeichert');
$txt = Bausteine::text('schilddruese', $b);
check(str_contains(json_encode($txt['zeilen'], JSON_UNESCAPED_UNICODE), '18 × 12 × 14 mm (1,6 ml), solide, leicht echoarm, oval, glatt begrenzt, kein Mikrokalk, EU-TIRADS 4; zuletzt 05.07.2026') && str_contains(Bausteine::akte('schilddruese', $b, 'voll', '22.12.2026'), 'EU-TIRADS 4'), 'steht in Befund und Akte');
check(array_column(Bausteine::diagnosen('schilddruese', $b), 'icd') === ['E04.1'], 'Diagnose E04.1 einmal');
check(str_starts_with(Pdf::befund(Studien::eins($heute), $txt, [], ['praxis' => 'Praxis Dr. Beispiel', 'zeilen' => []], ''), '%PDF-1.'), 'PDF mit Herd');
check(Studien::frage(Studien::eins($heute), $b) === '', 'keine Rückfrage');

// Aus dem Browser geschmuggelte Übernahme zählt nicht
$b2 = $speichern($heute, static function ($x) { $x['herde'][0]['tirads'] = ['gueltig' => true, 'stufe' => 2, 'text' => 'x', 'rang' => 9]; $x['herde'][0]['hand_von'] = ['wer' => 'x', 'zeit' => 1]; return $x; });
check(Tirads::stufe($b2['herde'][0]) === 4 && $b2['herde'][0]['tirads']['wer'] === $wer, 'Übernahme kommt nur vom Server');

// Änderung ohne andere Stufe: bleibt; mit anderer: verfällt und kommt nicht von selbst zurück
$b = $speichern($heute, $masse('19', '12', '14'));
check(Tirads::stufe($b['herde'][0]) === 4 && $b['procedere'] === $fnp, 'gleiches Ergebnis: Übernahme bleibt');
$b = $speichern($heute, static fn($x) => ['procedere' => $fnp . '; TSH in 6 Wochen'] + $x);
$b = $speichern($heute, $merk(['kalk' => 'ja']));
check(Tirads::stufe($b['herde'][0]) === 0 && $b['procedere'] === 'TSH in 6 Wochen' && !str_contains($b['beurteilung'], 'TIRADS') && str_contains(Studien::frage(Studien::eins($heute), $b), 'nicht neu übernommen'), 'verfallen: nur eigenes Procedere bleibt, Rückfrage: ' . $b['procedere']);
$b = $speichern($heute, $merk(['kalk' => 'nein']));
check(Tirads::stufe($b['herde'][0]) === 0 && $b['procedere'] === 'TSH in 6 Wochen', 'zurückgestellt: trotzdem neu übernehmen');
$b = $uebernehmen($heute);
check($b['procedere'] === 'TSH in 6 Wochen; ' . $fnp && Studien::frage(Studien::eins($heute), $b) === '', 'neu übernommen neben dem eigenen Procedere');
$b = $speichern($heute, $masse('180', '12', '14'));
check(Tirads::stufe($b['herde'][0]) === 0 && $b['procedere'] === 'TSH in 6 Wochen' && str_contains(Studien::frage(Studien::eins($heute), $b), 'ungewöhnlich groß'), '180 statt 18 mm: Rückfrage, kein Ergebnis');
$b = $speichern($heute, $so, ['best' => 'h1']);
check(Tirads::ergebnis($b['herde'][0], $b['lk'])['vorschlag'] !== null && str_contains(Tirads::ergebnis($b['herde'][0], $b['lk'])['vorschlag']['text'], 'Wachstum'), 'bestätigt: rechnet wieder');
$b = $speichern($heute, $masse('18', '12', '14'));
$uebernehmen($heute);
Tirads::speichern(true, ['g4' => '30'] + Tirads::VORGABE, true, $wer);
$b = $laden($heute);
check(Tirads::stufe($b['herde'][0]) === 0 && $b['procedere'] === 'TSH in 6 Wochen' && Tirads::einstellung()['eigen'], 'andere Grenzwerte: Übernahme verfällt schon beim Ansehen');
check($uebernehmen($heute)['herde'][0]['tirads']['quelle'] === 'Werte der Praxis', 'Quelle „Werte der Praxis“');
Tirads::speichern(true, null, true, $wer);

// Von Hand gewählte Stufe
$b = $speichern($heute, $merk(['hand' => '3']));
check(Tirads::stufe($b['herde'][0]) === 3 && $b['herde'][0]['hand_von']['wer'] === $wer && Tirads::ergebnis($b['herde'][0], $b['lk'])['errechnet'] === 4 && str_contains($b['beurteilung'], 'EU-TIRADS 3'), 'Stufe von Hand, Errechnetes bleibt nachvollziehbar');
$b = $speichern($heute, $merk(['kalk' => 'ja', 'hand' => '3']));
check(Tirads::stufe($b['herde'][0]) === 3, 'von Hand Gewähltes bleibt');
Tirads::speichern(false, null, false, $wer);
$b = $laden($heute);
check(Tirads::stufe($b['herde'][0]) === 3 && !Tirads::an() && Herde::wachstum($b['herde'][0]) !== null, 'Rechner aus: Handstufe, Maße und Wachstum gehen weiter');
Tirads::speichern(true, null, true, $wer);

// Mehrere Knoten: der dringlichste Vorschlag gilt
$b = $speichern($heute, static function ($x) use ($ruhig) { $x['herde'][0] = ['kalk' => 'nein', 'hand' => '', 'a' => '17', 'b' => '11', 'c' => '13'] + $x['herde'][0]; $x['procedere'] = ''; return $x; }, ['neu' => 'o1:knoten']);
check($b['herde'][1]['id'] === 'h2' && $b['herde'][1]['aufbau'] === '' && $b['herde'][1]['vor'] === null, 'zweiter Knoten leer');
$b = $speichern($heute, static function ($x) use ($ruhig) { $x['herde'][1] = ['a' => '12', 'b' => '9', 'c' => '10', 'echo' => 'gleich'] + $ruhig + $x['herde'][1]; return $x; });
$k2 = Tirads::ergebnis($b['herde'][1], $b['lk'])['kennung'];
$b = $speichern($heute, $so, ['tirads' => 'h2:' . $k2]);
check($b['procedere'] === $j35, 'erster Vorschlag: ' . $b['procedere']);
$b = $uebernehmen($heute);
check($b['procedere'] === $fnp, 'dringlichster Vorschlag ersetzt: ' . $b['procedere']);
$b = $speichern($heute, $so, ['weg' => 'h1']);
check($b['procedere'] === $j35 && count($b['herde']) === 1, 'Knoten entfernt: der andere Vorschlag gilt');

// Alles normal: Herde weg, eigener Text bleibt
$b = $speichern($heute, static fn($x) => ['beurteilung' => 'Mein Text', 'hand' => true, 'procedere' => 'TSH'] + $x, ['normal' => true]);
check($b['herde'] === [] && $b['beurteilung'] === 'Mein Text' && $b['procedere'] === 'TSH' && Studien::$hinweis === '' && Studien::$info !== '', 'Alles normal überschreibt keinen eigenen Text');

// Art wechseln und zurück
Studien::artSetzen($heute, 'abdomen');
$speichern($heute, static function ($x) { $x['organe']['o1']['t'] = 'Leber notiert'; return $x; });
Studien::artSetzen($heute, 'schilddruese');
check($laden($heute)['beurteilung'] === 'Mein Text', 'nach dem Zurückwechseln steht der Befund wieder da');

// Alter Befund ohne Herde bleibt lesbar und unverändert
$alt = Studien::anlegen(['name' => 'Jonas Probe', 'geburtsdatum' => '1991-09-03', 'nummer' => '77'], 'schilddruese', 0, 'hand', 'anna');
$blob = ['art' => 'schilddruese', 'organe' => ['o1' => ['c' => ['Knoten echoarm'], 't' => '']], 'werte' => [], 'beurteilung' => 'Alter Text', 'hand' => true, 'procedere' => 'Kontrolle Sono Schilddrüse in 6 Monaten', 'dx_aus' => []];
Speicher::pdo()->prepare("UPDATE studien SET status = 'befund', befund = ? WHERE id = ?")->execute([$k->verschluesseln(json_encode($blob), 'befund'), $alt]);
$b = $laden($alt);
check($b['herde'] === [] && $b['beurteilung'] === 'Alter Text' && $b['procedere'] === 'Kontrolle Sono Schilddrüse in 6 Monaten' && $b['schall'] === '' && array_column(Bausteine::diagnosen('schilddruese', $b), 'icd') === ['E04.1'], 'alter Befund unverändert');

// Formularfelder: ein Weg mit und ohne Skript
$f = ['c' => ['o1' => ['vergrößert']], 't' => ['o1' => 'x'], 'w' => ['sd_vol' => '20', 'sd_re_vol' => '8'], 'wg' => ['sd_vol' => '20', 'sd_re_vol' => '9'], 'beurteilung' => "A\r\nB", 'beu_auto' => "A\nB", 'dx_da' => ['E04.1', 'E04.0'], 'dx' => ['E04.0'], 'lk' => '', 'lkh' => ['h1' => '', 'h2' => 'auff'], 'h' => ['h1' => ['organ' => 'o1', 'art' => 'knoten', 'a' => '5']]];
$x = Bausteine::ausFormular($f, $v);
check(!$x['hand'] && $x['dx_aus'] === ['E04.1'] && $x['lk'] === 'auff' && $x['werte']['sd_vol']['g'] === true && $x['werte']['sd_re_vol']['g'] === false && $x['herde'][0]['id'] === 'h1', 'Formular gelesen');
check(Bausteine::ausFormular(['beurteilung' => 'C'] + $f, $v)['hand'] && !Bausteine::ausFormular(['beurteilung' => 'C', 'beu_neu' => '1'] + $f, $v)['hand'], 'eigener Text und „Wieder vorschlagen lassen“');
check(Bausteine::pruefen('schilddruese', $x)['organe'][Bausteine::lymphOrgan($v)['id']]['c'] === [], 'auffällige Lymphknoten: Normalbaustein fällt weg');
check(Bausteine::ausFormular(['c' => 'x', 'h' => 'y', 'w' => [['z']], 'beurteilung' => ['q']], $v)['herde'] === [], 'unsinnige Felder');

// Vorgehen nie vorbelegt: jede Art beginnt mit leerem Procedere und ohne Empfehlung im Text
foreach (Bausteine::ARTEN as $art => $name) {
    $id = Studien::anlegen(['name' => 'Lena Leer', 'geburtsdatum' => '1980-01-0' . (1 + strlen($art) % 9), 'nummer' => ''], $art, 0, 'hand', 'anna');
    $b = $laden($id);
    check($b['procedere'] === '' && !preg_match('/Überweisung|Punktion|Kontrolle/u', $b['beurteilung']), "$art: kein Vorgehen vorbelegt");
}

// Nächste offene Untersuchung: überspringt Aufträge ohne Bilder
$a = Studien::anlegen(['name' => 'Erste Probe', 'geburtsdatum' => '1981-01-01', 'nummer' => '901'], 'echo', 0, 'hand', 'anna');
Speicher::pdo()->exec("UPDATE studien SET status = 'warteliste' WHERE id <> $heute AND id <> $alt AND status <> 'uebertragen'");
check(Studien::naechste($heute) === $alt && Studien::naechste($alt) === $heute, 'nächste offene Untersuchung');
Speicher::pdo()->exec("UPDATE studien SET status = 'warteliste' WHERE id = $alt");
check(Studien::naechste($heute) === 0, 'keine weitere');
// --- Prüfung nach dem Bau: Fälle, in denen Falsches unbemerkt in die Akte gegangen wäre ---
// Maße: Komma ohne Nachkommastelle, Zentimeter, nicht lesbar
check(Herde::mass('18,') === '18' && Herde::mass('1,8 cm') === '18' && Herde::mass('1.25cm') === '12,5' && Herde::mass('0,35 cm') === '3,5' && Herde::mass('2 cm') === '20' && Herde::mass('<18') === '' && Herde::mass('18x12x14') === '' && Herde::mass('1.800') === '', 'Schreibweisen der Maße');
check(str_contains($u('3,5', '2,1', '2,4'), 'Zentimeter') && str_contains($u(3, 2, 2), 'Zentimeter') && $u(12, 9, 10) === '' && $u('7,5', 6, 8) !== '' && $u(8, 6, 7) === '', 'große Knoten in Zentimetern');
check($u('3,5', '2,1', '2,4', ['best' => '3,5|2,1|2,4']) === '' && $u('4,5', 4, 4, ['vor' => ['a' => '4', 'b' => '4', 'c' => '4']]) === '' && Herde::ungewoehnlich('abdomen', ['art' => 'polyp', 'a' => '4', 'b' => '3', 'c' => '3'] + $leer) === '', 'bestätigt, wie zuletzt oder Polyp: keine Rückfrage');
$x = Tirads::ergebnis(['a' => '3,5', 'b' => '2,1', 'c' => '2,4', 'echo' => 'gleich'] + $ruhig + $leer, 'unauff');
check($x['vorschlag'] === null, 'kein „keine Kontrolle nötig“ bei Zentimetern');
// Namen der Abschnitte
foreach (['Schilddrüsenlappen links', 'Schilddrüse links', 'Linker Lappen', 'Isthmus'] as $n) check(Herde::schilddruese('schilddruese', $leer, $n) && Herde::arten('schilddruese', $n) === ['knoten', 'zyste'], "Merkmale an „{$n}“");
check(!Herde::schilddruese('schilddruese', $leer, 'Nebenschilddrüsen') && Herde::arten('schilddruese', 'Nebenschilddrüsen') === ['raumforderung', 'zyste'] && Herde::arten('abdomen', 'Linker Leberlappen')[1] === 'haemangiom' && Herde::lagen('Schilddrüsenlappen links') === ['oben', 'Mitte', 'unten'] && Herde::lagen('Isthmus') === [], 'Nebenschilddrüse, Leberlappen, Lagen');
// Bausteine neben vermessenen Herden
$hl = ['organ' => 'o2', 'echo' => 'leicht'] + $leer;
check(Herde::ohneDoppelte(['Knoten echoarm', 'Knoten echoreich', 'Mikrokalk'], [$hl]) === ['Knoten echoreich', 'Mikrokalk'], 'der zweite, echoreiche Knoten bleibt stehen');
check(Herde::ohneDoppelte(['Knoten echoarm'], [['echo' => ''] + $hl]) === ['Knoten echoarm'] && Herde::ohneDoppelte(['Knoten echoarm', 'Knoten echoreich'], [$hl, ['id' => 'h2', 'echo' => 'reich'] + $hl]) === [], 'ohne Echogenität bleibt der Baustein; zwei Knoten, zwei Bausteine');
check(Herde::ohneDoppelte(['Zyste', 'multiple Zysten'], [['art' => 'zyste'] + $leer]) === ['multiple Zysten'], 'Zyste einmal');

$neuer = static function (string $tag, string $nr) use ($k): int { return Studien::anlegen(['name' => 'Probe ' . $nr, 'geburtsdatum' => '1970-02-02', 'nummer' => $nr], 'schilddruese', 0, 'hand', 'anna', '', strtotime($tag . ' 10:00')); };
$fertig = static fn(int $id) => Speicher::pdo()->exec("UPDATE studien SET status = 'uebertragen', uebertragen = erstellt WHERE id = $id");
$setz = static fn(string $id, array $m): callable => static function (array $x) use ($id, $m): array { foreach ($x['herde'] as &$h) if ($h['id'] === $id) $h = $m + $h; return $x; };
$frage = static fn(int $id): string => Studien::frage(Studien::eins($id), Studien::befund($k, Studien::eins($id)));

// Ergänzte Beurteilung: der Vorschlagsteil geht mit, der eigene Zusatz bleibt
$q = $neuer('2026-12-01', '3101');
$speichern($q, $so, ['neu' => 'o2:knoten']);
$speichern($q, $setz('h1', ['a' => '12', 'b' => '9', 'c' => '10', 'echo' => 'gleich'] + $ruhig));
$speichern($q, static fn($x) => ['lk' => 'unauff'] + $x);
$b = $uebernehmen($q);
$alterVorschlag = $b['beurteilung'];
check(str_contains($alterVorschlag, '12 × 9 × 10 mm, EU-TIRADS 3'), 'Vorschlag mit Stufe 3');
$b = $speichern($q, static fn($x) => ['beurteilung' => $alterVorschlag . ' Klinisch euthyreot.', 'hand' => true, 'beu_teil' => $alterVorschlag] + $x);
$b = $speichern($q, $setz('h1', ['a' => '14', 'kalk' => 'ja']));
$b = $uebernehmen($q);
check($b['hand'] && str_contains($b['beurteilung'], '14 × 9 × 10 mm, EU-TIRADS 5') && !str_contains($b['beurteilung'], 'EU-TIRADS 3') && !str_contains($b['beurteilung'], '12 ×') && str_ends_with($b['beurteilung'], ' Klinisch euthyreot.') && $frage($q) === '', 'Vorschlagsteil nachgeführt, Zusatz bleibt: ' . $b['beurteilung']);
// Im Vorschlag selbst geändert: nichts überschreiben, aber nachfragen
$eigen = 'Bekannter Knoten 12 x 9 x 10 mm links (TIRADS 3), klinisch euthyreot.';
$b = $speichern($q, static fn($x) => ['beurteilung' => $eigen, 'hand' => true] + $x);
check($b['beurteilung'] === $eigen && str_contains($frage($q), '12 x 9 x 10 mm') && str_contains($frage($q), 'EU-TIRADS 3'), 'eigener Text bleibt, alte Angaben werden nachgefragt: ' . $frage($q));
foreach (['Knoten 14 × 9 × 10 mm, EU-TIRADS 5, zuletzt 12 × 9 × 10 mm, EU-TIRADS 3.', 'Knoten 14 × 10 mm.', 'Linker Lappen 50 × 20 × 18 mm, sonst wie zuvor.', 'Alles unverändert.'] as $gut)
    check((static function () use ($speichern, $q, $gut, $frage) { $speichern($q, static fn($x) => ['beurteilung' => $gut, 'hand' => true] + $x); return $frage($q); })() === '', "keine Rückfrage bei „{$gut}“");
$speichern($q, static fn($x) => ['beurteilung' => $eigen, 'hand' => true] + $x);
$speichern($q, $so, ['weg' => 'h1']);
check(str_contains($frage($q), 'EU-TIRADS 3'), 'Herd entfernt, Beurteilung nennt ihn noch');

// Nicht lesbares Maß: bleibt sichtbar und wird nachgefragt
$b = $speichern($q, $so, ['neu' => 'o2:knoten']);
$id = $b['herde'][0]['id'];
$b = $speichern($q, $setz($id, ['a' => '<18', 'b' => '12', 'c' => '1,4 cm']));
check($b['herde'][0]['a'] === '' && $b['herde'][0]['roh'] === ['a' => '<18'] && $b['herde'][0]['c'] === '14' && Herde::feld($laden($q)['herde'][0], 'a') === '<18' && str_contains($frage($q), 'nicht lesbar: „<18“'), 'nicht lesbares Maß');
$b = $speichern($q, $setz($id, ['a' => '18']));
check($b['herde'][0]['roh'] === [] && !str_contains($frage($q), 'lesbar'), 'berichtigt');

// Baustein „Mikrokalk“ gegen „kein Mikrokalk“ am Knoten; Lymphknoten auch bei Handstufe
$b = $speichern($q, static fn($x) => ['lk' => 'unauff'] + $setz($id, ['b' => '12', 'c' => '14'] + $ruhig)($x));
check(Tirads::imBefund($v, $b, $b['herde'][0])['errechnet'] === 4, 'ohne Widerspruch Stufe 4');
$b['organe']['o2']['c'][] = 'Mikrokalk';
$x = Tirads::imBefund($v, $b, $b['herde'][0]);
check($x['errechnet'] === 0 && $x['vorschlag'] === null && str_contains($x['widerspruch'], 'Mikrokalk'), 'Mikrokalk widerspricht: Hinweis statt Stufe');
$b['herde'][] = ['id' => 'h9', 'kalk' => 'ja'] + $b['herde'][0];
check(Tirads::imBefund($v, $b, $b['herde'][0])['errechnet'] === 4, 'Mikrokalk gehört zum anderen Knoten');
$b['organe'][Bausteine::lymphOrgan($v)['id']]['c'] = ['vergrößert rechts'];
$x = ['hand' => '3', 'hand_von' => ['wer' => $wer, 'zeit' => 1]] + $b['herde'][0];
$html = Ansicht::herdErgebnis(['art' => 'schilddruese'], $v, $b, $x);
check(str_contains($html, 'Halslymphknoten') && !str_contains($html, 'fehlt noch'), 'Handstufe: Widerspruch genannt, keine leere Aufzählung');

// Procedere: von Hand eingetragener gleicher Text bleibt beim Verfall stehen
$b = $speichern($q, static fn($x) => ['procedere' => $fnp, 'hand' => false] + $x);
$b = $speichern($q, $so, ['tirads' => $id . ':' . Tirads::imBefund($v, $b, $b['herde'][0])['kennung']]);
check($b['procedere'] === $fnp && $b['proc_eigen'] === $fnp, 'gleicher Text schon von Hand da');
$b = $speichern($q, $setz($id, ['echo' => 'gleich']));
check($b['procedere'] === $fnp && str_contains($frage($q), 'frühere Vorschlag'), 'von Hand Eingetragenes bleibt und wird nachgefragt');
$b = $speichern($q, $so, ['tirads' => $id . ':' . Tirads::imBefund($v, $b, $b['herde'][0])['kennung']]);
check($b['procedere'] === $fnp . '; ' . $j35 && $frage($q) !== '', 'neuer Vorschlag kommt dazu, der eigene Text bleibt: ' . $b['procedere']);
// Übernommener Vorschlag aus dem Procedere gelöscht: am Kasten sichtbar, ein Klick holt ihn zurück
$b = $speichern($q, static fn($x) => ['procedere' => 'TSH'] + $x);
$html = Ansicht::herdErgebnis(['art' => 'schilddruese'], $v, $b, $b['herde'][0]);
check(str_contains($html, 'steht nicht mehr im Procedere') && preg_match('/value="(h\d+:[0-9a-f]{16})">Wieder eintragen/', $html, $m) === 1 && $speichern($q, $so, ['tirads' => $m[1]])['procedere'] === 'TSH; ' . $j35, 'Vorschlag wieder eintragen');
// Blase „Kontrolle in“ und Vorschlag: der spätere Klick gilt, nie zwei Kontrollen nebeneinander
$b = $speichern($q, $so, ['abstand' => 'm3']);
check($b['procedere'] === 'TSH; Kontrolle Sono Schilddrüse in 3 Monaten', 'Abstand des Vorschlags getauscht: ' . $b['procedere']);
$html = Ansicht::herdErgebnis(['art' => 'schilddruese'], $v, $b, $b['herde'][0]);
check(preg_match('/value="(h\d+:[0-9a-f]{16})">Wieder eintragen/', $html, $m) === 1 && $speichern($q, $so, ['tirads' => $m[1]])['procedere'] === 'TSH; ' . $j35, 'Vorschlag tritt an die Stelle der angeklickten Kontrolle');
check($speichern($q, $so, ['abstand' => 'keine'])['procedere'] === 'TSH', 'keine Kontrolle');
// Verfallen und von Hand gewählt: keine Rückfrage mehr, auch nicht bei ausgeschaltetem Rechner
$speichern($q, static fn($x) => ['procedere' => ''] + $setz($id, ['hand' => '4', 'echo' => 'reich'])($x));
Tirads::speichern(false, null, false, $wer);
check($frage($q) === '' && Tirads::stufe($laden($q)['herde'][0]) === 4, 'Handstufe beantwortet die Rückfrage: ' . $frage($q));
// Rechner aus: gesetzte Angaben bleiben sichtbar und gehen nicht verloren
$b = $speichern($q, $setz($id, ['fnp' => 'gutartig']));
$html = Ansicht::organFeld(Studien::eins($q), $v, $v['organe'][1], $b);
check(str_contains($html, 'früher gutartig') && str_contains($html, 'lkh['), 'Lymphknoten und Punktion auch ohne Rechner änderbar');
$ohneFeld = static function (array $x): array { unset($x['herde'][0]['fnp']); return $x; };
check($speichern($q, $ohneFeld)['herde'][0]['fnp'] === 'gutartig', 'Feld nicht auf der Seite: Punktion bleibt');
check($speichern($q, static function ($x) use ($ohneFeld) { $x = $ohneFeld($x); $x['herde'][0]['fnp_da'] = '1'; return $x; })['herde'][0]['fnp'] === '', 'abgewählt: Punktion weg');
Tirads::speichern(true, null, true, $wer);

// „Befund übernehmen“ aus einer älteren als der letzten Voruntersuchung
$u1 = $neuer('2026-01-28', '3102'); $speichern($u1, $so, ['neu' => 'o2:knoten']); $speichern($u1, $setz('h1', ['a' => '12', 'b' => '9', 'c' => '10'])); $fertig($u1);
$u2 = $neuer('2026-05-28', '3102'); $speichern($u2, $so, ['weg' => 'h1']); $fertig($u2);
$u4 = $neuer('2026-06-01', '3102');
check($laden($u4)['herde'] === [], 'letzte Untersuchung ohne Herd');
$b = Studien::uebernehmen($k, $u4, $u1, $wer);
check(count($b['herde']) === 1 && $b['herde'][0]['vor']['a'] === '12' && date('Y-m-d', $b['herde'][0]['vor']['zeit']) === '2026-01-28', 'Maße der gewählten Untersuchung');
$b = $speichern($u4, $masse('13', '9', '10'));
check($b['herde'][0]['vor']['a'] === '12', 'Vergleich bleibt beim nächsten Speichern');
check(str_contains(Ansicht::organFeld(Studien::eins($u4), $v, $v['organe'][1], $b, Studien::vorbefund($k, Studien::eins($u4))), 'name="h[h1][vor]" value="h1"'), 'Verknüpfung steht im Formular');
Speicher::pdo()->exec("DELETE FROM studien WHERE id = $u4");
$u3 = $neuer('2026-09-01', '3102'); $b = $speichern($u3, $so, ['neu' => 'o1:knoten']);
check($b['herde'][0]['id'] === 'h2', 'Kennung wird nie neu vergeben');
$speichern($u3, $setz('h2', ['a' => '30', 'b' => '20', 'c' => '20'])); $fertig($u3);
$u5 = $neuer('2026-12-02', '3102');
$b = Studien::uebernehmen($k, $u5, $u1, $wer);
$je = array_column($b['herde'], null, 'organ');
check(count($b['herde']) === 2 && $je['o1']['vor']['a'] === '30' && $je['o2']['vor']['a'] === '12' && !in_array('kein Knoten', $b['organe']['o1']['c'], true) && !in_array('kein Knoten', $b['organe']['o2']['c'], true), 'beide Knoten mit ihrem eigenen Vergleich, kein „kein Knoten“ daneben');
// auch bei gleicher Kennung an verschiedenen Abschnitten (und nachdem der heutige Herd entfernt wurde)
$x = json_decode($k->entschluesseln(Studien::eins($u3)['befund'], 'befund'), true); $x['herde'][0]['id'] = 'h1';
Speicher::pdo()->prepare('UPDATE studien SET befund = ? WHERE id = ?')->execute([$k->verschluesseln(json_encode($x), 'befund'), $u3]);
foreach ([false, true] as $entfernt) {
    Speicher::pdo()->exec("UPDATE studien SET befund = '' WHERE id = $u5");
    if ($entfernt) $speichern($u5, $so, ['weg' => 'h1']);
    $b = Studien::uebernehmen($k, $u5, $u1, $wer);
    $je = array_column($b['herde'], null, 'organ');
    check(($je['o2']['vor']['a'] ?? '') === '12' && ($entfernt ? !isset($je['o1']) : $je['o1']['vor']['a'] === '30') && ($laden($u5)['herde'][count($b['herde']) - 1]['vor']['a'] === '12'), 'gleiche Kennung an anderem Abschnitt, entfernt=' . json_encode($entfernt));
}

// Abschnitt umbenannt: Herd, Merkmale und Übernahme bleiben
$b = $speichern($u5, static function ($x) use ($ruhig) { foreach ($x['herde'] as &$h) if ($h['organ'] === 'o2') $h = ['a' => '12', 'b' => '9', 'c' => '10'] + $ruhig + $h; $x['lk'] = 'unauff'; return $x; });
$i = array_search('o2', array_column($b['herde'], 'organ'), true);
$b = $speichern($u5, $so, ['tirads' => $b['herde'][$i]['id'] . ':' . Tirads::imBefund($v, $b, $b['herde'][$i])['kennung']]);
check(Tirads::stufe($b['herde'][$i]) === 4, 'übernommen vor dem Umbenennen');
$um = ['titel' => $v['titel'], 'normal' => $v['normal'], 'werte' => $v['werte'], 'organ' => array_map(static fn($o) => ['id' => $o['id'], 'name' => $o['id'] === 'o2' ? 'Links' : $o['name'], 'text' => Bausteine::alsText($o)], $v['organe'])];
Bausteine::speichern('schilddruese', $um, $wer);
$b = $laden($u5);
check($b['herde'][$i]['aufbau'] === 'solide' && Tirads::stufe($b['herde'][$i]) === 4, 'umbenannt: Ansehen');
$b = $speichern($u5, $setz($b['herde'][$i]['id'], ['a' => '11']));
check($b['herde'][$i]['a'] === '11' && $b['herde'][$i]['echo'] === 'leicht' && Tirads::stufe($b['herde'][$i]) === 4, 'umbenannt: Speichern');
$fertig($u5);
$u6 = $neuer('2026-12-20', '3102');
$b = $speichern($u6, $so);
check(count($b['herde']) >= 1 && in_array('o2', array_column($b['herde'], 'organ'), true), 'umbenannt: auch aus dem Vorbefund');
Bausteine::zuruecksetzen('schilddruese');

// Zwei Fenster
$s = Studien::eins($u6);
$st = Studien::standKennung($s);
check(Studien::standPasst($k, $s, []) && Studien::standPasst($k, $s, ['stand' => $st]) && !Studien::standPasst($k, $s, ['stand' => 'leer', 'fenster' => 'aaaaaaaaaaaa']), 'Stand des Formulars');
$speichern($u6, $so, ['fenster' => 'aaaaaaaaaaaa']);
$s = Studien::eins($u6);
check(!Studien::standPasst($k, $s, ['stand' => $st, 'fenster' => 'bbbbbbbbbbbb']) && Studien::standPasst($k, $s, ['stand' => $st, 'fenster' => 'aaaaaaaaaaaa']), 'eigenes Speichern zählt nicht als anderes Fenster');

// PDF und GDT kennen nur Windows-1252: im Befundtext darf kein Zeichen verloren gehen
$x = ['a' => '9', 'b' => '9', 'c' => '9', 'vor' => ['id' => 'h1', 'zeit' => 1780000000, 'stufe' => 5, 'a' => '10', 'b' => '10', 'c' => '10']] + $ruhig + $leer;
foreach ([$x, ['a' => '10', 'b' => '10', 'c' => '10'] + $x, ['a' => '20', 'b' => '20', 'c' => '20'] + $x] as $h) { $satz = Herde::text($h, [$h]) . Herde::kurz($h, [$h]); check(iconv('Windows-1252', 'UTF-8', (string)iconv('UTF-8', 'Windows-1252', $satz)) === $satz && str_contains($satz, 'Volumen '), 'Befundtext in Windows-1252: ' . $satz); }
echo "Sono: Herde und TIRADS in Ordnung\n";
