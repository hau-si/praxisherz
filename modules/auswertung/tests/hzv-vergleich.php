<?php
declare(strict_types=1);
// Vergleich KV und HZV bei Patienten ohne HZV, gerechnet mit dem kleinen erfundenen Satz (beispiel/pakete). Läuft immer, auch ohne PRAXISHERZ_ZUSATZ. Alle Ziffern 95…, Verträge und Beträge sind erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Ansicht, Einst, HzvAnsicht, HzvVergleich, Merken, Pakete, Quartal, Regelwerk, Speicher, Zahl};

$dir = einrichten(); putenv('PRAXISHERZ_REGELPAKETE_BESTAND'); Pakete::$bestand = __DIR__ . '/beispiel/pakete'; $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung'; heute('2026-12-10'); praxis(); Merken::verwerfen();
/** Statistik eines Quartals: Ziffer → [Anzahl, Euro je Stück; 0 = ohne Betrag] */
$statistik = static function (string $q, array $l): void {
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,'ebm',?,?,1,'x',?,?,0,'',1,'sicherung',?,'',0)", [$q, tag('2026-12-09'), '2026-12-09', $p = bin2hex(random_bytes(8)), count($l), $p]);
    $id = (int)Speicher::pdo()->lastInsertId(); foreach ($l as $z => [$n, $euro]) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,'',?,'','',?,?,0,?)", [$id, (string)$z, $n, $n * $euro * Zahl::EURO, $euro === 0 ? $n : 0]); Merken::verwerfen();
};
$statistik('2026-3', ['03003' => [10, 12], '03220' => [10, 9], '95001' => [10, 4], '95002' => [10, 6], '95098' => [10, 2], '95097' => [1, 0]]);
$fall = static fn(string $q, string $z, array $dazu = []): array => $dazu + ['q' => $q, 'b' => 'ebm', 'v' => '', 'l' => [[Quartal::beginn($q), 1, explode(' ', $z), 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen'];
$pat = static fn(array $f, array $dazu = []): array => $dazu + ['nr' => '61703', 'faelle' => $f, 'dauer' => [], 'letzte' => new stdClass(), 'hzv' => []];
$e = static fn(int $n): int => $n * Zahl::EURO; $h = HzvVergleich::zu(); check($h->da(), 'zwei Verträge mit Ziffernkranz'); $ok = [$fall('2026-3', '03003')];

// ---- Für wen es einen Vergleich gibt
foreach (['' => $pat($ok), 'eingeschrieben' => $pat($ok, ['hzv' => [['AOK_BY_HZV', 'aktiv', '2026-1']]]), 'woanders' => $pat($ok, ['hzv' => [['AOK_BY_HZV', 'vertretung', '2026-3']]]), 'kasse' => $pat($ok, ['kasse_hzv' => false]), 'kv' => $pat([$fall('2026-3', '1', ['b' => 'goae'])])] as $soll => $p) check($h->grund($p) === $soll, "Grund „{$soll}“: " . $h->grund($p));
check($h->grund($pat($ok, ['kasse_hzv' => true])) === '' && $h->grund($pat($ok, ['hzv' => [['AOK_BY_HZV', 'vertretung', '2026-1']]])) === '', 'Kasse mit Vertrag; Vertretung ist lange her');
check($h->grund($pat([$fall('2026-3', '03003', ['schein' => 'ueberweisung'])])) === 'kv', 'nur auf Überweisung hier: käme auch aus der HZV über die KV');

// ---- Zwei Quartale, von Hand nachgerechnet. KV: 2 × 12 + 9 + 2 × 4 + 6 + 2 = 49
$p = $pat([$fall('2026-2', '03003 95001'), $fall('2026-3', '03003 03220 95001 95002 95098')]); $x = $h->fuer($p, 70); $a = $x['vertraege']['AOK_BY_HZV']; $t = $x['vertraege']['TK_HZV'];
check($x['quartale'] === ['2026-2', '2026-3'] && !$x['laufend'] && $x['kontakte'] === 2 && $x['chroniker'] === 1, 'gezählt ab dem ersten Quartal mit einem Fall: ' . json_encode([$x['quartale'], $x['kontakte'], $x['chroniker']]));
check($x['kv'] === $e(49) && $x['leistungen'] === $e(49) && $x['je_fall'] === 0 && $x['ohne'] === [] && $h->zuschlaegeAus() === '', 'KV: ' . Zahl::euro($x['kv']) . ', für die Zuschläge ist kein Quartal geprüft');
// AOK: 2 Pauschalen 22 + Chroniker 11 + ein Gespräch 7; 95001 in der Pauschale. Was der Kranz nicht kennt (03003, 03220, 95098), läuft über die KV weiter: 24 + 9 + 2
check($a['drin'] === ['95001'] && $a['bleibt'] === $e(35) && $a['offen'] === [] && $a['summe'] === $e(44 + 11 + 7 + 35) && $a['mehr'] === $e(97 - 49), 'AOK: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
// TK: 2 Pauschalen 33 + 2 Beratungen 5 (95001); 95002 kennt ihr Kranz nicht, also bleiben 41 bei der KV. Die 0003 kostet dort je Kontakt 3
check($t['drin'] === [] && $t['bleibt'] === $e(41) && $t['summe'] === $e(66 + 10 + 3 + 41), 'TK, dieselben Ziffern, andere Bedeutung: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
check(array_sum(array_column($a['posten'], 'betrag')) + $a['bleibt'] === $a['summe'] && HzvVergleich::spanne($x) === [$e(48), $e(71)], 'Posten ergeben die Summe, Spanne vom kleinsten zum größten Unterschied: ' . json_encode(HzvVergleich::spanne($x)));

// ---- Quartale: höchstens vier ganze; das laufende nur, wenn es noch keins gab
$x = $h->fuer($pat(array_map(static fn(int $n): array => $fall(Quartal::minus('2026-4', $n), '03003'), range(0, 4))), 70); check($x['quartale'] === ['2025-4', '2026-1', '2026-2', '2026-3'] && $x['kv'] === $e(48), 'laufendes zählt nicht mit');
$x = $h->fuer($pat([$fall('2026-4', '03003')]), 70); check($x['quartale'] === ['2026-4'] && $x['laufend'], 'neu hier: das laufende Quartal');
$x = $h->fuer($pat([$fall('2026-1', '03003'), $fall('2026-3', '03003')]), 70); check(count($x['quartale']) === 3 && $x['kontakte'] === 2, 'Quartal ohne Kontakt dazwischen: keine Pauschale');
$x = $h->fuer($pat([$fall('2026-3', '03003'), $fall('2026-3', '95001', ['schein' => 'vertretung'])]), 70); check($x['kv'] === $e(12), 'Schein einer Vertretung bleibt außen vor');

// ---- Eine Lücke ist nie 0 €
$x = $h->fuer($pat([$fall('2026-3', '03003 95097')]), 70); check($x['ohne'] === ['95097'] && $x['kv'] === $e(12), 'Ziffer der KV ohne Betrag wird genannt');
$o = $dir . '/luecke'; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/beispiel/pakete', FilesystemIterator::SKIP_DOTS)) as $f) { $z = $o . substr($f->getPathname(), strlen(__DIR__ . '/beispiel/pakete')); if (!is_dir(dirname($z))) mkdir(dirname($z), 0700, true); copy($f->getPathname(), $z); }
$aendern = static function (string $ort, callable $tun) use ($o): void { $f = "$o/$ort.json"; $d = json_decode((string)file_get_contents($f), true); $tun($d); file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE)); };
$aendern('kranz/BY/AOK_BY_HZV/2026-4', static function (array &$d): void { $d['ziffern']['95098'] = [['art' => 'einzel', 'hzv' => '9012', 'seite' => 1]]; }); $aendern('hzv/BY/AOK_BY_HZV/hausarzt/2026-4', static function (array &$d): void { $d['ziffern']['9012'] = ['name' => 'Ohne Betrag']; }); unlink("$o/kranz/BY/TK_HZV/2026-4.json"); $aendern('hzv/BY/TK_HZV/hausarzt/2026-4', static function (array &$d): void { unset($d['braucht']['kranz/BY/TK_HZV']); });
Pakete::$bestand = $o; Merken::verwerfen(); $l = HzvVergleich::zu(); $x = $l->fuer($pat([$fall('2026-3', '03003 95098')]), 70)['vertraege']; check(array_keys($x) === ['AOK_BY_HZV'] && $x['AOK_BY_HZV']['offen'] === ['HZV 9012'] && $x['AOK_BY_HZV']['summe'] === $e(22 + 12), 'ohne Betrag: genannt, nicht gezählt; ohne Ziffernkranz kein Vergleich: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
Pakete::$bestand = ''; Merken::verwerfen(); check(!HzvVergleich::zu()->da() && HzvVergleich::zu()->grund($pat($ok)) === 'vertrag', 'ohne Pakete kein Vergleich'); Pakete::$bestand = __DIR__ . '/beispiel/pakete'; Merken::verwerfen();

// ---- Karte: nur mit dem Recht „Beträge“, nur wo es einen Vergleich gibt, ohne Aufforderung
$recht = static function (bool $b): void { Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'dmp', 'aerzte', 'admin'], true) + ['betraege' => $b]; Zahl::$geld = $b; }; $recht(true); check(Regelwerk::mitHzv(), 'Verträge da');
$k = glatt(HzvAnsicht::karte($p, 70)); foreach (['id="hzv-vergleich"', 'In zwei Quartalen', 'AOK Bayern (Beispiel)', 'Techniker Krankenkasse (Beispiel)', '49,00 €', '+48 € bis +71 €', 'Läuft weiter über die KV', 'Mit Pauschalen und Zuschlägen bezahlt: 95001', 'freiwillig', 'Ob seine Kasse einen Vertrag mit Ihnen hat, ist nicht bekannt', 'KV-Seite ist deshalb zu niedrig'] as $s) check(str_contains($k, $s), "Karte: „{$s}“ fehlt in " . strip_tags($k));
check(preg_match('/vergessen|entgangen|verschenkt|einschreiben!|style=/i', $k) === 0 && !str_contains($k, '61703'), 'nur Zahlen, keine Aufforderung, keine Nummer');
check(!str_contains(HzvAnsicht::karte(['kasse_hzv' => true] + $p, 70), 'nicht bekannt'), 'Kasse mit Vertrag: kein Vorbehalt'); check(HzvAnsicht::karte($pat($ok, ['kasse_hzv' => false]), 70) === '' && HzvAnsicht::karte($pat($ok, ['hzv' => [['TK_HZV', 'aktiv', '2026-1']]]), 70) === '', 'sonst keine Karte');
$recht(false); check(HzvAnsicht::karte($p, 70) === '' && HzvAnsicht::liste(new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"), [], true) === null, 'ohne Recht auf Beträge nichts'); $recht(true); Zahl::$geld = false; check(HzvAnsicht::karte($p, 70) === '', 'Beträge ausgeblendet');
// ---- Zuschläge der KV je Fall: aus dem neuesten ganzen, geprüften Quartal der eigenen Praxis
heute('2027-02-10'); Zahl::$geld = true; $statistik('2026-4', ['03003' => [10, 12], '01410' => [2, 20], '03360' => [2, 15], '33012' => [2, 10]]); $h = HzvVergleich::zu(); $x = $h->fuer($pat([$fall('2026-4', '03003')]), 70);
check($h->zuschlaegeAus() === '2026-4' && $x['je_fall'] > 0 && $x['kv'] === $e(12) + $x['je_fall'] && str_contains(glatt(HzvAnsicht::karte($pat([$fall('2026-4', '03003')]), 70)), 'Zuschläge je Fall'), 'je Fall: ' . Zahl::euro($x['je_fall']));
echo "hzv-vergleich ok\n";
