<?php
declare(strict_types=1);
// Seite „DMP“, was ein Klick in der Zeile bewirkt: „Erledigt“ gilt nur für das, was offen war, zwei Klicks zugleich, Abstand neben Datenstelle und T2med, Reihenfolge, Meldungen, Merkmal. Alles erfunden.
require __DIR__ . '/hilfe.php'; require __DIR__ . '/beispiel-dmp.php'; require __DIR__ . '/beispiel-datenstelle.php';
use PraxisherzAuswertung\{Ansicht, DatenstelleRechnen, DatenstelleStand, Dmp, DmpAnsicht, DmpDaten, DmpMerker, DmpZiel, Patienten};
if (($argv[1] ?? '') === 'klick') {      // zweiter Prozess: derselbe Datenordner, ein Klick
    \PraxisherzAuswertung\Speicher::$data = $argv[2] . '/daten'; heute('2027-01-12'); $k = $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => 'dmp'], $argv[2] . '/verb', $argv[2] . '/schluessel');
    DmpAnsicht::vermerk($k, $argv[3], ['tun' => 'fertig:' . $argv[4]], 'Carla'); exit(0);
}

// ---- Rechnung: Die Datenstelle erwartet schon nach einem Quartal wieder eine: Dann endet die Einschreibung auch danach
$r = ['q' => '2027-2', 'heute' => '2027-04-12', 'stand' => '2027-04-11', 'kann' => AW_KANN, 'quittungen' => true, 'wartet' => 5, 'ziel' => new DmpZiel(aw_zeiten())];
$e = ['eingangBis' => '2027-01-05', 'eingegangen' => [], 'erwartet' => '2027-1', 'letzte' => '2026-10-07', 'droht' => false, 'stand' => '2027-01-08', 'quartal' => '2027-1', 'gruende' => [], 'fehltTag' => '', 'nachgereicht' => null];
$ds = static fn(?int $laut, int $hand): string => DatenstelleRechnen::programm('khk', [aw_doku('khk', '2026-4', ['abstand' => $laut])], '2026-4', $hand, $e, null, $r)['art'];
check($ds(null, 2) === 'letzte' && $ds(null, 0) === 'letzte' && $ds(1, 2) === 'letzte', 'von Hand jedes 2., T2med sagt nichts, Datenstelle erwartet jedes: ' . $ds(null, 2));

[$k, $dir, $senden] = aw_dmp('2027-01-12'); file_put_contents("$dir/ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => -1, 'name' => 'DMP-Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal', 'fuer' => 'dmp']]]));
$hier = ['2026-11-10', '2027-01-07']; $d = static fn(string $p, int $a = 1, string $q = '2026-4'): array => aw_doku($p, $q, ['abstand' => $a]);
$leute = ['Ahorn' => aw_pat('96001', [$d('khk'), $d('dm2', 2)], [], [], $hier), 'Buche' => aw_pat('96002', [$d('khk')], [], [], $hier), 'Cedro' => aw_pat('96003', [$d('khk'), $d('dm2')], [], [], $hier), 'Dorn' => aw_pat('96004', [$d('khk', 1, '2026-3'), $d('dm2')], [], [], $hier), 'Erle' => aw_pat('96005', [$d('khk')], [], [], $hier)];
$v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = "$dir/patienten"; $v::$nurLesen = false; $v::zuruecksetzen(); foreach ($leute as $n => $x) $v::speichern(0, ['vorname' => 'Test', 'nachname' => $n, 'geburt' => '02.04.1950', 'nummer' => $x['nr']], 'patient', 'Test'); $v::zuruecksetzen(); $v::$nurLesen = true;
$senden(array_values($leute), '2027-01-11'); aw_frisch(); Ansicht::$r = ['admin' => false, 'patienten' => false, 'dmp' => true, 'ansehen' => false, 'einlesen' => false]; Ansicht::$csrf = 'x';
$z = static function (string $n) use ($k, $leute): array { aw_frisch(); return aw_zeile($k, $leute[$n]['nr']); };
$klick = static function (string $n, string $was, string $p = '') use ($k, $z): array { $e = DmpAnsicht::vermerk($k, $z($n)['kennung'], ['tun' => $was . ':' . ($p === '' ? '' : DmpAnsicht::platz($p))], 'Carla'); aw_frisch(); return $e; };
$zeile = static function (string $n) use ($k, $z): string { $x = $z($n)['kennung']; aw_frisch(); foreach (explode('<div class="dm-r"', DmpAnsicht::seite($k, [])) as $t) if (str_starts_with($t, ' data-dm-p="' . $x . '"')) return (string)preg_replace('~<h3.*~s', '', $t); return ''; };
$reihe = static function () use ($k): array { aw_frisch(); preg_match_all('/<strong>([^<]*), Test</', DmpAnsicht::seite($k, []), $m); return $m[1]; };

// ---- „Erledigt“ für alle gilt für das, was beim Klick offen war
$klick('Ahorn', 'fertig'); check($z('Ahorn')['gruppe'] === 'fertig' && $zeile('Ahorn') === '', 'erledigt'); $klick('Ahorn', 'eins', 'dm2'); $x = $z('Ahorn'); check($x['gruppe'] === 'ohne' && $x['fertig'] === null && DmpDaten::zumTermin($x, '2027-1') === ['dm2'], 'ein Programm wird danach dran: steht wieder in der Liste'); $klick('Ahorn', 'wieder'); $klick('Ahorn', 'zwei', 'dm2');
// ---- Zwei Klicks im selben Augenblick
$kennung = $z('Cedro')['kennung'];
for ($i = 0; $i < 6; $i++) {
    $l = []; foreach (['khk', 'dm2'] as $p) { $l[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'klick', $dir, $kennung, (string)DmpAnsicht::platz($p)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre), $rohre]; }
    $aus = ''; foreach ($l as [$pr, $ro]) { $aus .= stream_get_contents($ro[1]) . stream_get_contents($ro[2]); check(proc_close($pr) === 0, "zweiter Prozess: $aus"); }
    $x = $z('Cedro'); check(count(array_filter($x['programme'], static fn(array $p): bool => $p['erledigt'] !== null)) === 2 && $x['gruppe'] === 'fertig', "zwei Klicks zugleich, Durchgang $i: beide gelten"); $klick('Cedro', 'wieder');
}
// ---- Reihenfolge: Ein einzelnes Programm erledigt, der Patient bleibt an seiner Stelle
$vor = $reihe(); check($vor[0] === 'Dorn', 'letzte Gelegenheit oben: ' . implode(',', $vor)); $klick('Dorn', 'fertig', 'khk'); check($reihe() === $vor, 'bleibt an seiner Stelle: ' . implode(',', $reihe())); $klick('Dorn', 'wieder');
// ---- Unbekanntes Programm: nichts geschieht
foreach (['fertig:99', 'wieder:77', 'zwei:99', 'fertig:3x'] as $t) scheitert(static fn() => DmpAnsicht::vermerk($k, $z('Cedro')['kennung'], ['tun' => $t], 'Carla'), "$t"); check($z('Cedro')['gruppe'] === 'ohne' && !isset(DmpMerker::alle($k)['96003']), 'nichts vermerkt');
// ---- Meldungen: Name nur in der Seite, nie in der Adresse
$a = $klick('Cedro', 'fertig', 'khk'); $b = $klick('Buche', 'fertig'); check($a[0] === 'Dieses eine Programm ist für dieses Quartal erledigt.' && $b[0] === 'Für dieses Quartal erledigt.', "Meldungen: $a[0] | $b[0]"); foreach ([$a, $b] as $x) check(!preg_match('/Cedro|Buche|khk|KHK|9600\d/', $x[0] . $x[1]), 'nichts Persönliches in der Adresse');
check((DmpAnsicht::rueckgaengig($k, $a[1])[2] ?? '') === '<strong>Cedro, Test:</strong> ', 'Name vor der Meldung');
// ---- Merkmal am Patienten
$m = json_encode(Dmp::merkmal($k, '96002'), JSON_UNESCAPED_UNICODE); check(str_contains($m, 'für dieses Quartal erledigt'), "Merkmal: $m"); $klick('Buche', 'wieder'); $klick('Cedro', 'wieder'); check(!str_contains((string)json_encode(Dmp::merkmal($k, '96002'), JSON_UNESCAPED_UNICODE), 'erledigt'), 'Merkmal wieder offen');
// ---- Steht die Wahl inzwischen auch in T2med, gilt nur noch T2med
$klick('Erle', 'zwei', 'khk'); $neu = $leute; $neu['Erle'] = aw_pat('96005', [$d('khk', 2)], [], [], $hier); $senden(array_values($neu), '2027-01-11'); aw_frisch(); Patienten::pflege($k); aw_frisch(); check(!isset(DmpMerker::alle($k)['96005']) && $z('Erle')['gruppe'] === 'gut', 'T2med nachgezogen: Wahl weg'); $senden(array_values($leute), '2027-01-11'); check($z('Erle')['gruppe'] === 'ohne', 'T2med wieder jedes Quartal: gilt');
$klick('Erle', 'zwei', 'khk'); Patienten::pflege($k); aw_frisch(); check(DmpMerker::alle($k)['96005']['zwei'] === ['khk'], 'weicht sie ab, bleibt sie'); $klick('Erle', 'eins', 'khk');
// ---- War da, aber die Blutabnahme zum Termin fehlt: anrufen und ankreuzen geht
check(!str_contains($zeile('Buche'), 'name="p[]"'), 'ohne Termin: nichts anzukreuzen'); file_put_contents("$dir/kal/einladungen.json", json_encode(['format' => 1, 'einladungen' => ['96002' => ['bogen' => '', 'termin' => '2027-02-02', 'vor' => 'fehlt']]])); $x = $zeile('Buche'); check(str_contains($x, 'Blutabnahme fehlt</small>') && str_contains($x, 'value="anruf"') && str_contains($x, 'name="p[]"') && $z('Buche')['abschnitt'] === 'da', 'Blutabnahme fehlt');
// ---- Nummer und Arzt nur beim Zeigen und im Druck
check(preg_match('~class="dm-n kurz"[^>]*title="[^"]*96002~', $x) === 1 && str_contains($x, '<small class="dm-nr">') && str_contains($x, 'dm-f leer"') && !str_contains($x, '>?<'), 'Nummer als Hinweis, unbekanntes Quartal leer');

// ---- Zwei Dokumentationen mit verschiedenem Abstand: Der Klick rechnet wie die Anzeige; „i“ mit der Liste der Datenstelle; Marke je Patient nur einmal
[$k, $dir, $senden] = aw_dmp('2026-11-30'); aw_ds_verzeichnis("$dir/patienten"); $da = ['2026-08-04', '2026-10-12'];
$l = [aw_pat('81003', [aw_doku('khk', '2026-3'), aw_doku('dm2', '2026-3', ['abstand' => 2])], [], [], $da), aw_pat('81004', [aw_doku('osteo', '2026-4', ['abstand' => 2, 'stand' => 'verschickt', 'quittung' => null, 'tag' => '2026-10-07', 'stand_tag' => '2026-10-07']), aw_doku('osteo', '2026-3', ['abstand' => 1])], [], [], $da)]; $senden($l, '2026-11-29'); DatenstelleStand::einlesen($k, aw_datenstelle(), 'Carla', false);
$x = (static function () use ($k): array { aw_frisch(); return aw_zeile($k, '81004'); })(); $laut = $x['programme'][0]['laut']; foreach ([1 => 'eins', 2 => 'zwei'] as $n => $was) { DmpAnsicht::vermerk($k, $x['kennung'], ['tun' => $was . ':' . DmpAnsicht::platz('osteo')], 'Carla'); aw_frisch(); $y = aw_zeile($k, '81004')['programme'][0]; check($y['abstand'] === $n && $y['hand'] === ($n !== $laut) && isset(DmpMerker::alle($k)['81004']) === ($n !== $laut), "$was: Klick wie Anzeige (T2med $laut)"); }
aw_frisch(); $h = html_entity_decode(strip_tags(DmpAnsicht::seite($k, ['s' => 'alle']))); check(preg_match('/Laut Datenstelle \(Liste vom \d\d\.\d\d\.\d{4}\): zuletzt \d\. Quartal \d{4}/u', $h) === 1, '„i“ nennt die Liste und die letzte Dokumentation');
echo "dmp-klick ok\n";
