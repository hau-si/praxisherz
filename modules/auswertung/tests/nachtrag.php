<?php
declare(strict_types=1);
// Lieferungen schreiben nur Pakete, deren Inhalt anders ist, kleine Änderungen als Nachtrag (Patienten::einpacken). Danach muss alles so dastehen, als wäre von vorn gerechnet: nach jeder Lieferung, Einstellung, Abbruch, neuem Tag und Quartal, und wer dabei liest, sieht ganz alt oder ganz neu. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, nachtrag');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-erfahrung.php';
require __DIR__ . '/beispiel-gross.php';
use PraxisherzAuswertung\{Bogenangaben, HinweisEmpfang, Merken, Patienten, Quartal, RegelEinst, Sicherung, Termine, Unterschied, ZifferAus};

$vorbereiten = static function (string $dir): PraxisherzModul { putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); putenv("PRAXISHERZ_FLUECHTIG=$dir/fluechtig"); Bogenangaben::$austausch = "$dir/bogen"; Termine::$austausch = "$dir/kalender"; return $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); };
$liefern = static function (PraxisherzModul $k, array $leute, string $marke): int {
    $q = Quartal::laufend(); $kopf = ['stand' => gmdate('Y-m-d\TH:i:s\Z', Quartal::jetzt() - 3600), 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'vorgaben' => Sicherung::pruefwert(HinweisEmpfang::vorgaben(['termine'])), 'ab' => Quartal::minus($q, 4), 'seit' => '2016-01', 'termine' => true];
    return Patienten::uebernehmen($k, $kopf, count($leute), $leute, ['platz' => 'platz-t2med-vorschau', 'lauf' => str_repeat('a', 32), 'kennung' => 'gross', 'marke' => $marke], true);
};
/** Was die Seiten lesen; jeder Teil für sich, weil eine Lieferung dazwischenkommen darf */
$ansehen = static function (PraxisherzModul $k): array {
    $q = Quartal::laufend(); $aus = []; $sicher = static fn(mixed $x): string => md5((string)json_encode($x, JSON_THROW_ON_ERROR));
    foreach (['treffer' => static fn() => Patienten::treffer($k, $q), 'jeder' => static fn() => iterator_to_array(Patienten::jeder($k)), 'termine' => static function () use ($k): array { $t = Patienten::termine($k); ksort($t, SORT_STRING); return $t; }, 'dmp' => static fn() => Patienten::dmp($k)] as $n => $f) { Patienten::zuruecksetzen(); $aus[$n] = $sicher($f()); }
    return $aus;
};
if (isset($argv[4])) heute($argv[4]);      // ein anderer Prozess, am selben Tag
if (($argv[1] ?? '') === 'lesen') { PraxisherzAuswertung\Speicher::$data = "$argv[2]/daten"; $k = $vorbereiten($argv[2]); $bis = microtime(true) + (float)$argv[3]; $l = []; while (microtime(true) < $bis) foreach ($ansehen($k) as $n => $x) $l[$n][$x] = true; echo json_encode(array_map(array_keys(...), $l)); exit; }
if (($argv[1] ?? '') === 'liefern') { PraxisherzAuswertung\Speicher::$data = "$argv[2]/daten"; $k = $vorbereiten($argv[2]); $liefern($k, json_decode((string)file_get_contents("$argv[2]/leute.json"), true), $argv[3]); exit; }

// ---- Der Unterschied: aus alt und Nachtrag kommt immer genau das Neue heraus, auch die Reihenfolge und nach dem Weg über JSON
mt_srand(5); $wert = static function (int $tief) use (&$wert): mixed { $a = mt_rand(0, $tief > 2 ? 4 : 9); if ($a < 5) return [null, true, mt_rand(-9, 9), mt_rand(0, 9) / 4 + 0.1, 'x' . mt_rand(0, 9)][$a]; $l = []; for ($i = mt_rand(0, 6); $i > 0; $i--) if ($a < 7) $l[] = $wert($tief + 1); else $l[['a', 'b', '7', '007', 'zz', '12345678901234567890', '3'][mt_rand(0, 6)]] = $wert($tief + 1); return $l; };
$anders = static function (mixed $x) use (&$anders, $wert): mixed { if (!is_array($x) || !$x || mt_rand(0, 9) === 0) return $wert(1); $n = array_rand($x); match (mt_rand(0, 4)) { 0 => $x[$n] = $wert(1), 1 => $x['neu'] = 1, 2 => $x = array_diff_key($x, [$n => 1]), 3 => ksort($x, SORT_STRING), default => $x[$n] = $anders($x[$n]) }; return $x; };
$json = static fn(mixed $x): mixed => json_decode((string)json_encode($x), true); $klein = 0; for ($i = 0; $i < 30000; $i++) { $a = $json($wert(0)); $b = $a; for ($j = mt_rand(0, 3); $j > 0; $j--) $b = $anders($b); $b = $json($b); $d = Unterschied::finden($a, $b); $klein += $d[0]; check(json_encode(Unterschied::anwenden($a, $json($d))) === json_encode($b), 'Unterschied: ' . json_encode([$a, $b, $d])); } check($klein > 5000, 'meist nur ein Teil');

heute('2026-11-16'); $dir = einrichten(); foreach (['patienten', 'bogen', 'kalender', 'fluechtig', 'ap'] as $o) mkdir("$dir/$o", 0700); file_put_contents("$dir/schluessel/auswertung.key", str_repeat('5b', 32));
file_put_contents("$dir/verb/auswertung.json", (string)json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"], 'zeiten' => ['feiertage' => ['land' => 'BY', 'land_name' => 'Bayern', 'tage' => []]]])); $k = $vorbereiten($dir);
// Fester Schlüssel: Davon hängt ab, welcher Patient in welchem Paket liegt. So läuft der Test jedes Mal gleich
$r = new ReflectionClass(Patienten::class); $r->getMethod('pdo')->invoke(null, true); $r->getMethod('setzen')->invoke(null, 'schluessel', $k->verschluesseln(base64_encode(hash('sha256', 'Beispiel', true)), $r->getConstant('ZWECK')));
$leute = array_map(static fn(array $p): array => json_decode((string)json_encode($p), true), iterator_to_array(aw_gross_patienten(aw_gross($k, $dir, 700, 2, 20)))); $db = "$dir/daten/patient/patient.db"; $drin = static fn(): PDO => new PDO("sqlite:$db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$liste = static fn(string $wie = '%'): array => $drin()->query("SELECT name, hex(inhalt) FROM paket WHERE name LIKE '$wie' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR); $waechter = static fn(): array => $drin()->query("SELECT name, sql FROM sqlite_master WHERE type = 'trigger' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR); $wachen = $waechter(); check(count($wachen) === 4, 'vier Auslöser');
$alles = static function () use ($ansehen, $drin, $k): array { $d = $drin(); $s = $d->query("SELECT name, wert FROM stand WHERE name IN ('tage', 'alter', 'gefunden', 'vorhalte', 'quartale') ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR); $s['vorhalte'] = (array)json_decode($s['vorhalte'], true); foreach ($s['vorhalte'] as &$x) ksort($x); unset($x); return [$ansehen($k), $s, $d->query('SELECT kennung, tpruef FROM patient ORDER BY kennung')->fetchAll(PDO::FETCH_KEY_PAIR)]; };
/** Wie ganz ohne Pakete gerechnet und gelesen? Danach liegt wieder da, was da war */
$wieNeu = static function (string $was) use ($alles, $db, $drin, $k, $waechter, $wachen): array {
    check($waechter() === $wachen, "$was: die Auslöser sind wieder da"); $ist = $alles(); Patienten::zuruecksetzen(); copy($db, "$db.weg"); $drin()->exec('DELETE FROM paket'); check($alles() === $ist, "$was: die Zeilen sagen dasselbe"); Merken::$aus = true; Patienten::rechnen($k); $neu = $alles(); Merken::$aus = false; Patienten::zuruecksetzen(); rename("$db.weg", $db); check($neu === $ist, "$was: wie von vorn gerechnet"); return $ist;
};
$aendern = static function (array $l, int ...$wer): array { foreach ($wer as $i) if ($l[$i]['faelle']) $l[$i]['faelle'][0]['l'][] = ['2026-11-13', 1, ['03230', '3511' . mt_rand(0, 9)], 'persoenlich']; else $l[$i]['faelle'][] = ['q' => '2026-4', 'b' => 'ebm', 'v' => '', 'l' => [['2026-11-13', 1, ['03003', '03040'], 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen']; return $l; };
$zufall = static fn(int $n): array => array_map(intval(...), (array)array_rand($leute, $n));

// ---- Tag für Tag: Nachträge entstehen, wachsen und gehen wieder im Paket auf; dazwischen Einstellungen wie im Alltag
check($liefern($k, $leute, 'anfang') === 0, 'dieselben Patienten'); $vor = $wieNeu('Anfang'); $da = $liste(); $tag = new DateTimeImmutable('2026-11-16'); $nachtrag = $wieder = $gleich = 0; $regel = (string)array_values(array_filter(Patienten::treffer($k, '2026-4'), static fn(array $x): bool => $x['offen'] !== []))[0]['offen'][0]['kennung'];
$zf = null; foreach (Patienten::treffer($k, '2026-4') as $x) foreach ($x['offen'] as $h) $zf ??= isset($h['platz']) && $h['kennung'] !== $regel && count($h['ziffern']) === 1 ? [...$h['platz'], $h['ziffern'][0]] : null; check($zf !== null, 'eine Ziffer zum Ausschalten');
for ($n = 1; $n <= 16; $n++) {
    if ($n % 4) $tag = $tag->modify('+1 day'); heute($tag->format('Y-m-d')); $leute = $aendern($leute, ...$zufall(match ($n) { 9 => 1, 12 => 500, default => 24 })); Patienten::zuruecksetzen(); check($liefern($k, $leute, "tag$n") > 0, 'etwas ist anders');
    $x = $liste(); foreach ($x as $name => $w) if (!str_ends_with($name, '+') && $name !== 'lauf') { if (isset($x["$name+"])) $nachtrag++; if (isset($da["$name+"]) && !isset($x["$name+"])) $wieder++; if (($da[$name] ?? '') === $w) $gleich++; } $da = $x; $ist = $wieNeu("Lieferung $n"); check($ist !== $vor, "Lieferung $n: es steht etwas anderes da"); $vor = $ist;
    if ($n % 3 === 0) { RegelEinst::schalten($regel, $n % 2 === 0); Patienten::rechnen($k); $wieNeu("Regel nach Lieferung $n"); } if ($n % 5 === 0) { ZifferAus::schalten([$zf], $n % 2 === 0, 'Erika'); Patienten::rechnen($k); $x = $wieNeu("Ziffer nach Lieferung $n"); check($x !== $ist || $n % 2 === 0, 'die Ziffer ändert etwas'); }
    if ($n === 7) { $w = $drin()->query("SELECT kennung FROM patient LIMIT 1")->fetchColumn(); Bogenangaben::eintragen($k, (string)Patienten::eins($k, (string)$w)['nr'], ['haut' => '10/2026'], 'Erika'); Patienten::aufholen($k); $wieNeu('Laut Patient'); }
    $da = $liste();
}
check($nachtrag > 60 && $wieder > 0 && $gleich > 60, "Nachträge $nachtrag, wieder ein Paket $wieder, unverändert $gleich"); heute($tag->modify('+1 day')->format('Y-m-d')); $da = $liste('alle:%'); Patienten::rechnen($k); check($liste('alle:%') === $da, 'neuer Tag ohne Lieferung: die Angaben bleiben liegen'); $wieNeu('neuer Tag'); $da = $liste(); $liefern($k, $leute, 'noch einmal'); $x = $liste(); check(array_diff_key($x, ['lauf' => 1]) === array_diff_key($da, ['lauf' => 1]), 'nichts geändert: nichts geschrieben');

// ---- Jemand kommt dazu, jemand fehlt: Von ihm bleibt auch in alten Paketen nichts stehen
$neuer = ['nr' => '299999'] + $leute[3]; $l = [...$leute, $neuer]; $liefern($k, $l, 'dazu'); $wieNeu('einer dazu'); $n = (string)Patienten::zurNummer($k, '299999'); check($n !== '' && count(array_filter(array_keys($liste()), static fn(string $x): bool => str_ends_with($x, '+'))) > 0, 'als Nachtrag'); $lauf = new ReflectionMethod(Patienten::class, 'auf'); $s = (new ReflectionMethod(Patienten::class, 'schluessel'))->invoke(null, $k);
$drinSteht = static function (string $was) use ($drin, $lauf, $s): array { $aus = []; $p = $drin()->query('SELECT name, pruef, inhalt FROM paket ORDER BY name')->fetchAll(PDO::FETCH_ASSOC); $je = array_column($p, 'pruef', 'name'); foreach ($p as $z) { $b = rtrim($z['name'], '+'); if (str_contains((string)json_encode($lauf->invoke(null, $z['inhalt'], $s, "paket:$z[name]" . ($b === $z['name'] ? '' : $je[$b]))), $was)) $aus[] = $z['name']; } return $aus; };
check(count($drinSteht($n)) >= 3, 'steht in mehreren Paketen'); $liefern($k, $aendern($l, 5, 6), 'noch da'); $liefern($k, $leute, 'fehlt'); $wieNeu('einer weniger'); check($drinSteht($n) === [] && $drinSteht('299999') === [], 'nirgends mehr: ' . implode(' ', $drinSteht($n)));

// Termine ausgeschaltet, wenn gerade niemand einen hat: Unter einem Nachtrag steht noch ein früherer, auch der geht weg
$ohne = array_map(static fn(array $p): array => array_diff_key($p, ['naechster_termin' => 1]), $leute); $liefern($k, [0 => ['naechster_termin' => '2027-08-09'] + $ohne[0]] + $ohne, 'ein Termin'); $drin()->exec('DELETE FROM paket'); Patienten::rechnen($k); $liefern($k, $ohne, 'kein Termin'); check($drinSteht('2027-08-09') !== [], 'unter dem Nachtrag'); Patienten::ohneTermine($k); check($drinSteht('2027-08-09') === [], 'nach dem Ausschalten nirgends mehr'); Patienten::rechnen($k); $wieNeu('ohne Termine'); $liefern($k, $leute, 'wieder mit');

// ---- Neues Quartal
heute('2027-01-04'); $liefern($k, $aendern($leute, 8, 9, 10), 'quartal'); check(count(Patienten::quartale()) === 2, 'zwei Quartale'); $wieNeu('neues Quartal'); heute('2027-01-25'); $liefern($k, $leute, 'quartal2'); check(!isset($liste()['fragen:2026-4']), 'das alte Quartal ist weg'); $wieNeu('nur noch ein Quartal');

// ---- Beschädigt, vertauscht oder allein: heilt mit der nächsten Lieferung und beim Rechnen, nie eine falsche Zahl
$tag = new DateTimeImmutable('2027-01-25'); $kaputt = "x'00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff'";
foreach (['Nachtrag kaputt' => ["UPDATE paket SET inhalt = $kaputt WHERE name LIKE 'alle:%+'", true], 'Paket kaputt' => ["UPDATE paket SET inhalt = $kaputt WHERE name = 'alle:0001'", false], 'Paket fehlt, Nachtrag nicht' => ["DELETE FROM paket WHERE name LIKE 'alle:%' AND name NOT LIKE '%+'", false], 'Nachtrag eines anderen Stands' => ["UPDATE paket SET pruef = 'x' WHERE name LIKE '%:%' AND name NOT LIKE '%+'", false]] as $was => [$sql, $gleiche]) foreach (['lieferung', 'rechnen'] as $wie) {
    $leute = $aendern($leute, ...$zufall(12)); $liefern($k, $leute, 'davor'); check(count($liste('alle:%+')) > 0 && count($liste('stamm:%+')) + count($liste('regel:%+')) > 0, "$was: Nachträge da"); $drin()->exec($sql); $tag = $tag->modify('+1 day'); heute($tag->format('Y-m-d')); Patienten::zuruecksetzen(); if ($wie === 'rechnen') Patienten::rechnen($k); else $liefern($k, $gleiche ? $leute : $leute = $aendern($leute, ...$zufall(12)), 'danach');
    if ($wie === 'lieferung' && $gleiche) Patienten::rechnen($k); $wieNeu("$was, $wie");
}

// Allein übrig gebliebener Nachtrag, dessen Prüfwert schon stimmt: Das Paket kommt trotzdem wieder
$l = $aendern($leute, ...$zufall(12)); $liefern($k, $l, 'x'); $liefern($k, $leute, 'y'); $liefern($k, $l, 'x2'); $da = $drin()->query("SELECT name, pruef FROM paket WHERE name LIKE 'alle:%+'")->fetchAll(PDO::FETCH_KEY_PAIR); check($da !== [], 'Nachtrag da'); $drin()->exec("DELETE FROM paket WHERE name LIKE 'alle:%' AND name NOT LIKE '%+'; UPDATE stand SET wert = json_set(wert, '$.zeit', 1) WHERE name = 'lieferung'"); $liefern($k, $l2 = $aendern($l, 1), 'z'); check(count($liste('alle:%')) === 4, 'nur ganze Pakete: ' . implode(' ', array_keys($liste('alle:%')))); $wieNeu('allein übrig'); $liefern($k, $leute, 'wieder');

// ---- Mitten in der Lieferung: Fehler, harter Abbruch, andere lesen
$vor = $wieNeu('davor'); $da = $liste(); $d = (new ReflectionMethod(Patienten::class, 'pdo'))->invoke(null); $d->exec("CREATE TEMP TRIGGER halt BEFORE INSERT ON main.paket WHEN NEW.name = 'lauf' BEGIN SELECT RAISE(FAIL, 'voll'); END"); scheitert(static fn() => $liefern($k, $aendern($leute, ...$zufall(24)), 'scheitert'), 'Platte voll', PDOException::class); unset($d); Patienten::zuruecksetzen(); check($liste() === $da && $wieNeu('abgebrochen') === $vor, 'alles wie vorher'); $liefern($k, $aendern($leute, 1), 'danach'); $wieNeu('danach geht es');
$los = static function (string ...$a) use ($dir): array { $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', __FILE__, $a[0], $dir, $a[1], Quartal::heute()], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r); return [$p, $r]; }; $aus = static function (array $x): string { $a = stream_get_contents($x[1][1]); $f = stream_get_contents($x[1][2]); proc_close($x[0]); check($f === '', "anderer Prozess: $f"); return $a; };
$liefern($k, $leute, 'gleich'); foreach (range(1, 14) as $i) {
    $alt = $alles(); $leute2 = $aendern($leute, ...$zufall(24)); file_put_contents("$dir/leute.json", (string)json_encode($leute2)); Patienten::zuruecksetzen(); $p = $los('liefern', "hart$i"); usleep(60000 + 22000 * $i); $x = proc_get_status($p[0]); if ($x['running']) posix_kill($x['pid'], SIGKILL); stream_get_contents($p[1][1]); proc_close($p[0]); $ist = $wieNeu("hart beendet $i"); $fertig ??= []; $fertig[] = $ist === $alt ? 'alt' : 'neu'; if ($ist !== $alt) $leute = $leute2;
}
$halb = array_count_values($fertig); check(($halb['alt'] ?? 0) > 2, 'mittendrin beendet: ' . json_encode($halb));
foreach ([1, 2] as $i) { $liefern($k, $leute, "vor$i"); $a = $ansehen($k); $leute = $aendern($leute, ...$zufall(40)); file_put_contents("$dir/leute.json", (string)json_encode($leute)); Patienten::zuruecksetzen(); $leser = [$los('lesen', '1.6'), $los('lesen', '1.6')]; usleep(300000); $aus($los('liefern', "neben$i")); $b = $ansehen($k); check($a['jeder'] !== $b['jeder'] && $a['treffer'] !== $b['treffer'], 'es ändert sich etwas'); foreach ($leser as $x) foreach (json_decode($aus($x), true) as $was => $l) check(array_diff($l, [$a[$was], $b[$was]]) === [], "$was, während geliefert wird: ganz alt oder ganz neu"); $wieNeu("nebenbei gelesen $i"); }
echo "Auswertung, Nachtrag: ok (16 Lieferungen, $nachtrag Nachträge, " . json_encode($halb) . " nach hartem Abbruch)\n";
