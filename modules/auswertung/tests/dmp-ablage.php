<?php
declare(strict_types=1);
// DMP-Vermerke: eine Zeile je Patient. Übernahme des früheren einen Eintrags (abgebrochen, wiederholt, gleichzeitig, unlesbar), Rückgängig darüber hinweg, ein Klick schreibt nur diese Zeile, die Kennung verrät keine Nummer. Alles erfunden.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/beispiel-dmp.php';
use PraxisherzAuswertung\{DmpMerker, Einst, Merken, Quartal, Speicher};

if (($argv[1] ?? '') === 'lesen') {      // ein anderer Prozess greift zum ersten Mal zu
    [, , $dir, $tun] = $argv; heute('2027-01-12'); Speicher::$data = "$dir/daten"; require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'; putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); $k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel");
    if ($tun === 'klick') DmpMerker::aendern($k, '990000', static fn(array $d): array => ['zwei' => ['khk']] + $d); $l = DmpMerker::alle($k); ksort($l); echo md5((string)json_encode(array_diff_key($l, ['990000' => 1]))); exit;
}
[$k, $dir] = aw_dmp('2027-01-12'); $jetzt = ['wer' => 'Carla', 'zeit' => Quartal::jetzt()]; $zahl = static fn(string $t = 'dmp_vermerk'): int => Speicher::zahl("SELECT COUNT(*) FROM $t"); $zeilen = static fn(): array => array_column(Speicher::zeilen('SELECT * FROM dmp_vermerk ORDER BY kennung'), 'inhalt', 'kennung');
/** Wie Update 506 es abgelegt hat */
$frueher = static function (array $l, array $vor = []) use ($k): void { Einst::setzen('dmp.merk', $k->verschluesseln((string)json_encode($l, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR), 'auswertung-dmp')); if ($vor) Einst::setzen('dmp.vorher', $k->verschluesseln((string)json_encode($vor, JSON_THROW_ON_ERROR), 'auswertung-dmp')); };
$alt = []; for ($i = 0; $i < 600; $i++) $alt[(string)(910000 + $i)] = ['geb' => '1950-01-01', 'da' => '2027-1', 'zwei' => $i % 3 ? [] : ['khk'], 'raus' => $i % 5 ? [] : ['asthma' => ['q' => '2026-4'] + $jetzt], 'nein' => ['*' => $jetzt + ['wieder' => '']]] + ($i % 7 ? [] : ['blut' => ['q' => '2027-1'] + $jetzt]);
$voll = static fn(array $x): array => $x + DmpMerker::LEER; $soll = array_map($voll, $alt); $ist = static function () use ($k): array { aw_frisch(); $l = DmpMerker::alle($k); ksort($l); return $l; };

// ---- Übernahme: abgebrochen (Platte voll, Fehler mittendrin) steht der alte Eintrag noch da und wird angezeigt; danach geht es von selbst
check(!DmpMerker::da() && $ist() === [], 'noch nichts da'); $id = str_repeat('ab', 8); $frueher($alt, [$id => ['nr' => '910003', 'alt' => null, 'neu' => $alt['910003'], 'zeit' => Quartal::jetzt() - 60], 'cd' => ['nr' => '910004', 'alt' => null, 'neu' => null, 'zeit' => Quartal::jetzt() - 9000]]); check(DmpMerker::da(), 'der alte Eintrag zählt');
Speicher::pdo()->exec("CREATE TRIGGER voll BEFORE INSERT ON dmp_vermerk WHEN (SELECT COUNT(*) FROM dmp_vermerk) >= 300 BEGIN SELECT RAISE(FAIL, 'Platte voll'); END");
foreach ([1, 2] as $_) check($ist() == $soll && $zahl() === 0 && is_string(Einst::lesen('dmp.merk')) && is_string(Einst::lesen('dmp.vorher')), 'abgebrochen: alles steht noch da, nichts halb'); scheitert(static fn() => DmpMerker::aendern($k, '910001', static fn(array $d): array => DmpMerker::LEER), 'ändern geht dann nicht', PDOException::class); check($ist() == $soll, 'und ändert nichts');
scheitert(static fn() => DmpMerker::pflege($k, []), 'die Pflege auch nicht', PDOException::class); check($zahl() === 0 && $ist() == $soll && is_string(Einst::lesen('dmp.merk')), 'und lässt die Übernahme nicht halb liegen');
Speicher::pdo()->exec('DROP TRIGGER voll'); check($ist() == $soll && $zahl() === 600 && $zahl('dmp_vorher') === 1 && Einst::lesen('dmp.merk') === null && Einst::lesen('dmp.vorher') === null, 'übernommen, der alte Eintrag ist weg'); $da = $zeilen(); check($ist() == $soll && $zeilen() === $da, 'nur einmal');
DmpMerker::zurueck($k, '910003', $id); $x = $soll; unset($x['910003']); check($ist() == $x, '„Rückgängig“ für einen Klick von vor dem Update'); scheitert(static fn() => DmpMerker::zurueck($k, '910004', 'cd'), 'älter als zwei Stunden');
// Kommt der alte Eintrag noch einmal (Datensicherung), gilt, was schon in einer Zeile steht
DmpMerker::aendern($k, '910001', static fn(array $d): array => ['zwei' => ['dm2']] + $d); $frueher($alt); $x = $ist(); check($x['910001']['zwei'] === ['dm2'] && isset($x['910003']) && count($x) === 600 && Einst::lesen('dmp.merk') === null, 'das Neuere gilt');

// ---- Mehrere zugleich, einige werden dabei hart beendet
for ($runde = 0; $runde < 4; $runde++) {
    Speicher::tun('DELETE FROM dmp_vermerk'); $frueher($alt); Speicher::zuruecksetzen(); $p = [];
    foreach (range(0, 7) as $i) $p[$i] = [proc_open([PHP_BINARY, '-d', 'display_errors=stderr', __FILE__, 'lesen', $dir, $i % 2 ? 'klick' : 'lesen'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r]; usleep(30000 + 25000 * $runde); foreach ([0, 1, 2] as $i) proc_terminate($p[$i][0], 9);
    $aus = []; foreach ($p as $i => [$z, $r]) { $a = stream_get_contents($r[1]); $f = stream_get_contents($r[2]); proc_close($z); if ($i > 2) $aus[] = $a . $f; } $x = $ist(); check(array_diff_key($x, ['990000' => 1]) == $soll && $x['990000']['zwei'] === ['khk'] && Einst::lesen('dmp.merk') === null, "Runde $runde: nichts verloren"); check(array_unique($aus) === [md5((string)json_encode(array_diff_key($x, ['990000' => 1])))], "Runde $runde: alle sehen dasselbe: " . implode(' ', array_unique($aus)));
}

// ---- Ein Klick schreibt nur diese Zeile; die Kennung ist ohne Schlüssel nicht nachzurechnen, vertauschte Zeilen gelten nicht
$da = $zeilen(); $id = DmpMerker::aendern($k, '910010', static fn(array $d): array => ['blut' => ['q' => '2027-1'] + $jetzt] + $d); $neu = $zeilen(); check(count(array_diff_assoc($neu, $da)) === 1 && count($neu) === count($da), 'nur eine Zeile neu'); DmpMerker::zurueck($k, '910010', $id); check($ist()['910010'] == $soll['910010'], 'zurück'); DmpMerker::aendern($k, '910010', static fn(array $d): array => $d); check(count(array_diff_assoc($zeilen(), $neu)) === 1, 'ohne Änderung bleibt die Zeile');
foreach ($zeilen() as $n => $w) check(preg_match('/^[0-9a-f]{32}$/D', (string)$n) === 1, 'Kennung ist nur ein Prüfwert'); $roh = (string)json_encode([Speicher::zeilen('SELECT * FROM dmp_vermerk'), Speicher::zeilen('SELECT * FROM dmp_vorher'), Speicher::zeilen('SELECT * FROM einstellungen')]); foreach (['910010', 'asthma', 'Carla'] as $w) check(!str_contains($roh, $w), "nicht im Klartext: $w"); foreach (['sha256', 'md5', 'sha1'] as $h) foreach (['', 'dmp:', 'nr:'] as $v) check(!str_contains($roh, substr(hash($h, $v . '910010'), 0, 32)), 'kein bloßer Prüfwert der Nummer');
[$a, $b] = array_slice(array_keys($zeilen()), 0, 2); $da = $zeilen(); Speicher::tun('UPDATE dmp_vermerk SET inhalt = ? WHERE kennung = ?', [$da[$a], $b]); check(count($ist()) === 600, 'eine Zeile am falschen Platz gilt nicht'); Speicher::tun('UPDATE dmp_vermerk SET inhalt = ? WHERE kennung = ?', [$da[$b], $b]); check(count($ist()) === 601, 'wieder da');
for ($i = 0; $i < 25; $i++) $id = DmpMerker::aendern($k, '910020', static fn(array $d): array => ['zwei' => [$i % 2 ? 'khk' : 'dm2']] + $d); check($zahl('dmp_vorher') === 20, 'die letzten zwanzig Klicks'); heute('2027-01-13'); DmpMerker::pflege($k, []); check($zahl('dmp_vorher') === 0, 'am nächsten Tag weg'); heute('2027-01-12');

// ---- Schlüssel des Moduls gerade nicht da oder ein anderer: nichts löschen beim Lesen und Pflegen
$da = $zeilen(); $f = "$dir/schluessel/auswertung.key"; rename($f, "$f.weg"); check($ist() === [], 'ohne Schlüssel wie nie gemerkt'); DmpMerker::pflege($k, []); scheitert(static fn() => DmpMerker::aendern($k, '910001', static fn(array $d): array => ['zwei' => ['khk']] + $d), 'ändern geht nicht', RuntimeException::class); rename("$f.weg", $f); check($zeilen() === $da && count($ist()) === 601, 'alles noch da');
$frueher($alt); rename($f, "$f.weg"); file_put_contents($f, bin2hex(random_bytes(32))); check($ist() === [] && is_string(Einst::lesen('dmp.merk')) && $zeilen() === $da, 'anderer Schlüssel: nichts davon lesbar, nichts gelöscht'); rename("$f.weg", $f); check(count($ist()) === 601, 'wieder lesbar');

// ---- Tempo mit 600 Vermerken
$z = []; foreach (range(1, 7) as $_) { aw_frisch(); $t = hrtime(true); DmpMerker::alle($k); DmpMerker::alle($k); $z[] = (hrtime(true) - $t) / 1e6; } sort($z); check($z[3] < 100, "alle lesen: {$z[3]} ms"); Merken::$aus = true; check($ist() == DmpMerker::alle($k), 'ohne Zwischenspeicher dasselbe'); Merken::$aus = false;
echo 'dmp-ablage ok (600 Vermerke lesen: ' . round($z[3], 1) . " ms)\n";
