<?php
declare(strict_types=1);
// Wie oft eine Vorsorgeuntersuchung zusteht: einmal im Regelpaket, daraus Regeln und Recall. „Für alle eingeschriebenen vormerken“, Übergabe mit Abstand. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Abstand, Auslassen, Empfang, Pakete, Patienten, Patientenhinweise, Regelwerk, Termine, Uebergabe, VorsorgeListe, Ziffernsuche};

const PLATZ = '0123456789abcdef'; const AOK = 'AOK_BY_HZV'; const EK = 'EK_BY_HZV'; const BKK = 'BKK_BY_HZV';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); mkdir("$dir/ap"); mkdir("$dir/kal"); Termine::$austausch = "$dir/kal";
file_put_contents("$dir/verb/auswertung.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"]]));
$modul = static fn(array $basis = ['recall']): PraxisherzModul => new PraxisherzModul('auswertung', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => 'patienten', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $basis]))], "$dir/verb", "$dir/schluessel");
$k = $modul(); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); praxis(); heute('2026-12-20'); aw_verzeichnis("$dir/patienten");
$wirft = static function (callable $f, string $t): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $t), $e->getMessage()); return; } check(false, "ohne Fehler: $t"); };

// ---- Pakete: jeder Abstand mit Quelle, keine Regel daneben
$paket = Patienten::paket('2026-4'); $a = $paket['abstaende']; $je = static fn(array $l): array => array_map(static fn(array $x): string => Abstand::ZEITRAUM[$x['zeitraum']] . ' ab ' . $x['alter_ab'], $l);
check($je($a['kv']) === ['gu' => '3j ab 35', 'gu_18' => 'einmal ab 18', 'haut' => '2j ab 35'], 'KV: ' . json_encode($je($a['kv'])));
$soll = [AOK => ['gu' => '2j ab 35', 'haut' => '2j ab 18'], EK => ['gu' => '2j ab 35', 'haut' => '1j ab 35'], 'TK_HZV' => ['gu' => '2j ab 35', 'haut' => '2j ab 35'], 'BKK_BAHN_HZV' => ['gu' => '2j ab 35', 'haut' => '2j ab 35'], 'SI_IKK_HZV' => ['gu' => '2j ab 35'], BKK => ['gu' => '1j ab 35', 'haut' => '2j ab 35']];
$ist = array_map($je, $a['hzv']); ksort($soll); ksort($ist); check($ist === $soll, 'je Vertrag: ' . json_encode($ist));
check(!preg_match('/abstand:/', (string)json_encode($paket['regeln'])) && Patientenhinweise::pruefen($paket) === [], 'in den Regeln eingesetzt');
$roh = Pakete::alle($f); $lkk = $roh['hzv/BY/LKK_BY_HZV/hausarzt'] ?? $roh['hzv/BY/LKK_BY_HZV'] ?? null; check($lkk !== null && $je($lkk['2026-4']['abstaende'] ?? end($lkk)['abstaende']) === ['gu' => '1j ab 35', 'haut' => '1j ab 35'], 'SVLFG: jedes Jahr (Vertrag nicht vorgewählt)'); foreach ($roh as $r => $l) foreach ($l as $d) foreach ([...$d['regeln'] ?? [], ...$d['neu'] ?? []] as $x) if (array_intersect((array)($x['wenn']['hat_nicht'] ?? []), ['@checkup', '01745', '01746']) && ($x['wenn']['zeitraum'] ?? '') !== 'quartal') check(str_starts_with($x['wenn']['zeitraum'], 'abstand:'), "$r {$x['kennung']}: Abstand steht doppelt");
$regel = static fn(string $n): array => array_column($paket['regeln'], null, 'kennung')[$n]['wenn'];
check([$regel('ebm-gu-35')['zeitraum'], $regel('ebm-gu-35')['alter_ab'], $regel('ebm-gu-18')['alter_bis'], $regel('ebm-gu-frueh')['zeitraum'], $regel('ebm-gu-frueh')['alter_ab']] === ['3kalenderjahre', 35, 34, '3kalenderjahre', 38], 'KV rechnet in Kalenderjahren');
// Fehler im Paket fallen auf
$bund = end($roh['bund/hausarzt']); foreach ($roh['bund/hausarzt'] as $d) if (isset($d['abstaende'])) $bund = $d; $meldet = static function (callable $tun) use ($bund): string { $d = $bund; $tun($d); $x = []; Regelwerk::hinweise($d, null, [], $x); return implode(' ', $x); };
check($meldet(static fn(&$d) => null) === '', 'unverändert ohne Fehler');
foreach ([['quelle', 'gibtsnicht'], ['stelle', ''], ['zeitraum', '5jahre'], ['fuer', 'zahn'], ['alter_ab', '35'], ['ziffern', []], ['extra', 1]] as [$n, $w]) check(str_contains($meldet(static function (&$d) use ($n, $w) { $d['abstaende']['gu'][$n] = $w; }), 'gu ist unvollständig'), "Prüfung: $n");
check(str_contains($meldet(static function (&$d) { unset($d['abstaende']['haut']); }), 'abstand:haut'), 'Verweis ins Leere');

// ---- Je Patient: Vertrag, KV, Alter, letzte Untersuchung
$p = static fn(?array $hzv, array $letzte = [], array $faelle = []): array => ['nr' => '1', 'faelle' => $faelle, 'letzte' => $letzte] + ($hzv === null ? [] : ['hzv' => $hzv]); $fuer = static fn(array $x, int $alter, string $w = 'gu'): ?array => Abstand::fuer($paket, $x, $w, $alter);
$l = ['01732' => ['2025-09', '2023-01']];
check($fuer($p([[AOK, 'aktiv', '2024-1']], $l), 60) === ['2j', '2025-09', 'hzv'] && $fuer($p([[BKK, 'aktiv', '2024-1']], $l), 60) === ['1j', '2025-09', 'hzv'] && $fuer($p([], $l), 60) === ['3j', '2025-09', 'kv'] && $fuer($p([], []), 25) === ['einmal', '', 'kv'], 'Abstand nach Einschreibung und Alter');
check($fuer($p([[AOK, 'bestaetigt', '2026-3']], $l), 60)[2] === 'hzv' && $fuer($p([[AOK . '_S15', 'aktiv', '2024-1']], $l), 60)[0] === '2j', 'zuletzt bestätigt, Vertrag mit Fassung');
check($fuer($p([[AOK, 'vertretung', '2026-3']], $l), 60) === null && $fuer($p(null, $l), 60) === null && $fuer($p([[AOK, 'aktiv', '2024-1']], $l), 30) === null && $fuer($p([['BKK_BOSCH_BY_HZV', 'aktiv', '2024-1']], $l), 60) === null && $fuer($p([], $l), 12) === null, 'nicht bekannt, zu jung oder nicht geregelt: keiner');
check($fuer($p([[AOK, 'aktiv', '2024-1']]), 20, 'haut') === ['2j', '', 'hzv'] && $fuer($p([[EK, 'aktiv', '2024-1']]), 40, 'haut')[0] === '1j' && $fuer($p([['TK_HZV', 'aktiv', '2024-1']]), 40, 'haut')[0] === '2j' && $fuer($p([['SI_IKK_HZV', 'aktiv', '2024-1']]), 40, 'haut') === null && $fuer($p([]), 40, 'haut')[0] === '2j', 'Hautkrebs-Screening ebenso');
$fall = static fn(string $b, string $tag, string $z): array => ['q' => substr($tag, 0, 4) . '-4', 'b' => $b, 'v' => $b === 'hzv' ? AOK : '', 'l' => [[$tag, 1, [$z]]]];
check($fuer($p([], $l, [$fall('hzv', '2026-10-06', '1732')]), 60)[1] === '2026-10-06' && $fuer($p([], $l, [$fall('ebm', '2026-11-03', '01732')]), 60)[1] === '2026-11-03' && $fuer($p([], $l, [$fall('goae', '2026-11-03', '01732')]), 60)[1] === '2025-09', 'auch aus der anderen Versorgung, nie aus GOÄ');
foreach ([['1j', '2026-01-01'], ['2j', '2027-01-01'], ['3j', '2028-01-01']] as [$x, $soll]) check(Abstand::naechste($x, '2025-09-14', '2026-12-20') === $soll, "$x"); check(Abstand::naechste('2j', '', '2026-12-20') === '2026-12-20' && Abstand::naechste('einmal', '2020-01', '2026-12-20') === '', 'ohne letzte jetzt, einmal nie wieder');

// ---- Alle Eingeschriebenen
$agent = static fn(array $in): array => Empfang::antwort($k, PLATZ, ['marke' => '', 'hinweise' => PLATZ, 'rechnungen' => ''], $in); $s = 'a';
$senden = static function (array $leute, array $kopf = []) use ($agent, &$s): void { $b = $agent(['action' => 'bereit', 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat($s++, 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => '']);
    $a = $agent(['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $b['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, '2026-12-19T20:00:00Z', 1, 'aaaaaaaaaaaaaaaa', $kopf)[0], $b, 1, 1)]); check($a['ok'], json_encode($a)); Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Patienten::zuruecksetzen(); };
$leute = aw_patienten('2026-12-18'); $wo = array_flip(array_column($leute, 'nr')); $leute[$wo['61522']]['letzte'] = ['01732' => ['2024-03']]; $leute[$wo['61815']]['letzte'] = ['01732' => ['2026-04']]; $leute[$wo['61931']]['hzv'] = [[BKK, 'aktiv', '2025-1']]; $leute[$wo['61931']]['letzte'] = ['01732' => ['2024-11']];
$leute[$wo['61377']]['faelle'][] = ['q' => '2026-1', 'b' => 'hzv', 'v' => AOK, 'l' => [['2026-02-03', 1, ['0000'], 'persoenlich']], 'd' => [], 'gesichert' => false]; $senden($leute);
$d = Abstand::eingeschriebene($k, 'gu'); check(array_column($d['liste'], 'naechste', 'nr') === ['61931' => '2025-01-01', '61522' => '2026-01-01', '61815' => '2028-01-01'] && array_map(strval(...), array_keys($d['ausgetreten'])) === ['61377'] && $d['ausgetreten']['61377'][0] === '3j' && $d['weg'] === 0, 'wer am längsten wartet zuerst: ' . json_encode($d));
check(isset(Ziffernsuche::alleListen()['vorsorge']), 'eigene Liste');
$seite = static fn(): string => VorsorgeListe::zeigen($k, '2026-4', []); $h = $seite();
check(str_contains($h, '3 eingeschriebene Patienten, davon 2 jetzt fällig') && str_contains($h, 'alle 2 Jahre') && str_contains($h, 'jedes Jahr') && str_contains($h, '01.01.2028') && str_contains($h, '04/2026') && !str_contains($h, 'vormerken-alle'), 'ohne Recall kein Knopf');
$anlaesse = static fn(array $l) => file_put_contents("$dir/ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => $l]));
$anlaesse([['id' => 7, 'name' => 'Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal']]); check(str_contains($seite(), 'fehlt im Recall der Anlass') && Uebergabe::anlassFuer($k) === [], 'Anlass fehlt'); $wirft(static fn() => Uebergabe::alle($k, 'gu', 'Carla'), 'fehlt der Anlass');
$anlaesse([['id' => 7, 'name' => 'Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal'], ['id' => 2, 'name' => 'Check-up', 'vorlauf' => 0, 'wann' => 'alle 3 Jahre', 'fuer' => 'gu', 'auto' => false]]);
$h = $seite(); check(str_contains($h, 'Nächste Gesundheitsuntersuchung für alle eingeschriebenen Patienten vormerken') && str_contains($h, 'data-frage="3 Patienten vormerken?"') && str_contains($h, 'Vormerken verschickt nichts.') && !str_contains(VorsorgeListe::zeigen($modul([]), '2026-4', []), 'vormerken-alle'), 'Knopf mit Zahl und Rückfrage, nur mit dem Recht');
check(str_contains(VorsorgeListe::zeigen($k, '2026-4', ['g' => 'haut']), 'Hautkrebs-Screening“'), 'Hautkrebs-Screening: Anlass dort anlegen');
$dateien = static function () use ($dir): array { $aus = []; foreach (glob("$dir/ap/recall-auswahl-*.json") as $f) { $aus[] = json_decode($t = (string)file_get_contents($f), true); check(!preg_match('/_HZV|AOK|BKK|0173|Muster|Testmann/', $t), 'nie Vertrag, Ziffer oder Name'); unlink($f); } return $aus; };
$offen = static fn(): int => PraxisherzAuswertung\Listenzahlen::daten($k)['zahlen']['vorsorge']; check($offen() === 2 && !str_contains($seite(), 'noch nicht vorgemerkt'), 'für die Zuständigen: beide Fälligen');
$t = Uebergabe::alle($k, 'gu', 'Carla'); [$x] = $dateien(); check($offen() === 0 && str_contains($seite(), '2 jetzt fällig, alle schon vorgemerkt oder mit Termin.'), 'in den Recall gegeben: nicht mehr offen, sie stehen jetzt dort'); check(str_contains($t, '3 Patienten gehen in den Recall') && $x['anlass'] === 2 && $x['ziel'] === 'recall' && $x['nur'] === ['61377'] && $x['nummern'] === ['61931', '61522', '61815', '61377'] && $x['abstand'][61931] === ['1j', '2024-11', 'hzv'] && $x['abstand'][61522] === ['2j', '2024-03', 'hzv'] && $x['abstand'][61377][2] === 'kv', $t . json_encode($x));
$wirft(static fn() => Uebergabe::alle($modul([]), 'gu', 'x'), 'Recht');
// Einzeln angehakt: mit Abstand nur bei diesem Anlass und nur in den Recall
$n = Patienten::zurNummer($k, '61522'); Patienten::vergessen($n, 'l-vor-1'); check($offen() === 1 && str_contains($seite(), 'davon 1 noch nicht vorgemerkt'), 'einer offen'); Uebergabe::schicken($k, [$n], 'recall', 2, 'Carla'); check($offen() === 0, 'einzeln übergeben ebenso'); Uebergabe::schicken($k, [$n], 'recall', 7, 'Carla'); Uebergabe::schicken($k, [$n], 'anruf', 2, 'Carla'); $l = $dateien();
check(count($l) === 3 && array_column(array_map(static fn(array $x): array => [$x['ziel'] . $x['anlass'], $x['abstand'] ?? null], $l), 1, 0) == ['recall2' => ['61522' => ['2j', '2024-03', 'hzv']], 'recall7' => null, 'anruf2' => null], json_encode($l));
// Reichen die Zahlen nicht weit genug zurück, heißt „keine bekannt“ nicht „fällig“ – wie bei der Regel hzv-gu
$l = $leute; foreach (['61522', '61815'] as $x) $l[$wo[$x]]['letzte'] = new stdClass; $senden($l); $d = Abstand::eingeschriebene($k, 'gu'); check(array_column($d['liste'], 'naechste', 'nr') === ['61931' => '2025-01-01', '61522' => '2026-12-20', '61815' => '2026-12-20'] && $d['unklar'] === 0, 'weit genug zurück: wirklich keine, also jetzt: ' . json_encode($d));
check($offen() === 2, 'andere letzte Untersuchung als beim Vormerken: zählt wieder: ' . $offen()); $senden($l, ['seit' => '2026-06']); $d = Abstand::eingeschriebene($k, 'gu'); $h = $seite(); check(array_column($d['liste'], 'nr') === ['61931'] && $d['unklar'] === 2 && str_contains($h, '2 weitere fehlen hier') && str_contains($h, 'data-frage="Einen Patienten vormerken?"'), 'erst seit Juni: nicht als fällig vorgemerkt: ' . json_encode($d));
check(!str_contains((string)json_encode(Patienten::treffer($k, '2026-4')), '"hzv-gu"'), 'die Regel schweigt ebenso'); $senden($l, ['seit' => '2025-01']); check(Abstand::eingeschriebene($k, 'gu')['unklar'] === 0, 'zwei Kalenderjahre genügen'); $senden($leute);
// Nicht mehr bei der Praxis, verstorben
(new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET weg = 'pin' WHERE nummer = '61522'"); (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET gestorben = '2026-12-01' WHERE nummer = '61931'"); Auslassen::zuruecksetzen(); Patienten::zuruecksetzen();
$d = Abstand::eingeschriebene($k, 'gu'); check(array_column($d['liste'], 'nr') === ['61815'] && $d['weg'] === 1 && str_contains($seite(), '1 nicht mehr bei Ihnen'), 'ausgelassen, Verstorbene ohne Zahl');
(new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET weg = 'pin' WHERE nummer = '61377'"); Auslassen::zuruecksetzen(); Patienten::zuruecksetzen(); check(Abstand::eingeschriebene($k, 'gu')['ausgetreten'] === [], 'auch ausgetreten und nicht mehr da: geht nicht an die Basis');
require_once dirname(__DIR__, 3) . '/core/php/RecallAblauf.php'; require_once dirname(__DIR__, 3) . '/core/php/Recall.php'; check(preg_match(Praxisherz\Core\Recall::ABSTAND, '2j') === 1 && array_keys(Praxisherz\Core\Recall::FUER) === Abstand::FUER && array_column(Praxisherz\Core\Recall::FUER, 'name') === array_values(VorsorgeListe::NAMEN), 'Basis und Modul meinen dasselbe');
echo "abstand ok\n";
