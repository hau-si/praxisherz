<?php
declare(strict_types=1);
// DMP: Wen man ansprechen könnte. Nur gesicherte Diagnosen, nur Programme, die ein Arzt macht, nie zwei, die sich ausschließen. Alles erfunden. Heute ist Dienstag, 12.01.2027.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, dmp-kandidaten');
require __DIR__ . '/beispiel-dmp.php';
use PraxisherzAuswertung\{Angaben, Dmp, DmpDaten, DmpKandidaten, Patienten, Qualifikationen, Regelwerk};

[$k, $dir, $senden] = aw_dmp('2027-01-12'); $da = ['2026-05-05', '2026-08-04', '2026-11-10'];
$dx = static fn(string $c): array => ['2026-2' => [$c], '2026-3' => [$c], '2026-4' => [$c]];
// Teilnahme je Arzt
$t = static fn(string $p): string => Qualifikationen::programme()[$p]['stand'] ?? 'fehlt'; check($t('asthma') === 'offen' && $t('herz') === 'fehlt' && count(Qualifikationen::programme()) === 7, 'noch nichts eingetragen: offen');
check(!isset(Angaben::dauerhaft()['programme']), 'Praxisangabe noch offen'); $arzt = Qualifikationen::speichern('', ['name' => 'Dr. Erika Beispiel']);
$setzen = static function (array $q) use ($arzt): void { Qualifikationen::speichern($arzt, ['name' => 'Dr. Erika Beispiel', 'mit_liste' => '1', 'q' => array_map(static fn(array $x): array => ['kv' => '1'] + $x, $q)]); aw_frisch(); };
$setzen(['dmp_lunge' => ['bis' => '2027-02-28'], 'dmp_khk' => [], 'dmp_dm2' => ['ab' => '2026-01-01'], 'dmp_osteo' => []]); $x = Qualifikationen::programme();
check($t('asthma') === 'ja' && $t('copd') === 'ja' && $t('dm2') === 'ja' && !$x['asthma']['kinder'] && $x['asthma']['ende'] === '2027-02-28' && $x['khk']['aerzte'] === ['Dr. Erika Beispiel'], 'eingetragen'); check(Angaben::dauerhaft()['programme'] === true, 'die Praxis nimmt teil');
check(array_column(Qualifikationen::programmeEnden(), 'name') === ['DMP Asthma und COPD'], 'endet in 60 Tagen'); Qualifikationen::fertig(true); check($t('brust') === 'nein' && $t('dm1') === 'nein', 'Liste vollständig: nicht eingetragen heißt nein');

$leute = [
    aw_pat('61204', [], $dx('J45.0'), [], $da),                                          // Asthma, 75 Jahre
    aw_pat('61377', [], $dx('E11.90'), ['I25.10'], $da),                                 // Diabetes 2 und KHK (Dauerdiagnose)
    aw_pat('61410', [], ['2026-4' => ['J44.80'], '2026-3' => ['J44.80', 'J45.0'], '2026-2' => ['J45.0']], [], $da),    // beides
    aw_pat('61522', [], ['2026-4' => ['J45.0 V'], '2026-3' => ['J45.0 V'], '2026-2' => ['I25.10']], [], $da),           // nur Verdacht; KHK nur in einem Quartal
    aw_pat('61688', [], [], ['M81.90'], $da),                                            // Mann, 57: für Osteoporose zu jung
    aw_pat('61926', [aw_doku('khk', '2026-4')], $dx('E11.90'), ['M82.00', 'I25.10'], $da),    // in KHK, dazu Diabetes 2; Frau, 64, M82
    aw_pat('61703', [aw_doku('dm2', '2026-2')], $dx('E11.90'), ['E10.90'], ['2026-05-05', '2026-12-30'], ['naechster_termin' => '2027-01-20']),   // wohl beendet
    aw_pat('61815', [aw_doku('khk', '2025-3')], [], ['I25.10', 'C50.9'], $da),           // früher; Brustkrebs macht hier niemand
    aw_pat('61931', [], ['2026-4' => ['E11.90']], ['E11.90'], ['2026-11-10']),           // nur ein Kontakt
];
$senden($leute, '2027-01-11'); $r = DmpDaten::alle($k); $je = []; foreach ($r['kandidaten'] as $x) $je[$x['nr']] = $x['gruppe'] . ':' . implode('+', array_map(static fn(array $f): string => implode('/', $f['p']), $x['fragen'])); ksort($je);
check($je === [61204 => 'neu:asthma', 61377 => 'neu:dm2+khk', 61410 => 'neu:asthma/copd', 61703 => 'wieder:dm2', 61815 => 'frueher:khk', 61926 => 'neu:dm2+osteo'], 'Kandidaten: ' . json_encode($je));
$x = aw_kandidat($k, '61204'); check($x['fragen'][0]['text'] === 'Eine Diagnose passt zum DMP Asthma. Teilnahme besprechen?' && str_contains($x['fragen'][0]['pruefen'][0], 'Lungenfunktion') && $x['versteckt'] === '', 'Wortlaut'); $x = aw_kandidat($k, '61410'); check($x['fragen'][0]['text'] === 'Asthma oder COPD?' && $x['fragen'][0]['dazu'] === 'Beides zugleich geht nicht.' && count($x['fragen'][0]['pruefen']) === 2, 'eine Zeile für beide');
check(preg_match('/geeignet|berechtigt/i', json_encode($r['kandidaten'], JSON_UNESCAPED_UNICODE) . DmpKandidaten::DAZU) === 0, 'nie „geeignet“'); check($r['kandidaten'][0]['nr'] === '61703' && $r['kandidaten'][0]['bald'], 'mit Termin in 14 Tagen oben');
check($r['genehmigung']['offen'] === [] && $r['genehmigung']['nein'] === [] && count($r['genehmigung']['endet']) === 1, 'Hinweise zur Genehmigung');
// Alter, Geschlecht, Kontakte einzeln
$programme = Regelwerk::dmpProgramme('2027-1'); check(($programme['osteo']['maenner_ab'] ?? 0) === 60 && $programme['osteo']['frauen_ab'] === 50 && !isset($programme['herz']), 'das Land geht vor den Bund');
$p = static fn(string $g, ?string $geb, string $dx, array $kinder = []): array => DmpKandidaten::passend(['nr' => '1', 'dx' => [$dx => ['q' => [], 'd' => true]], 'k' => ['2026-4' => 2], 'kasse' => '2026-4', 'tag' => '', 'termin' => ''], ['geburt' => (string)$geb, 'geschlecht' => $g, 'heim' => false, 'tot' => false], $programme, '2027-1', $kinder);
check($p('male', '1967-01-12', 'osteo') === ['osteo'] && $p('male', '1967-01-13', 'osteo') === [] && $p('female', '1977-01-12', 'osteo') === ['osteo'] && $p('', '1950-01-01', 'osteo') === [] && $p('', '1950-01-01', 'khk') === ['khk'] && $p('male', '', 'khk') === [], 'Osteoporose: Männer ab 60, Frauen ab 50; ohne Alter niemand, ohne Geschlecht nur, wo es keine Grenze danach gibt');
check($p('male', '2015-01-01', 'asthma') === [] && $p('male', '2015-01-01', 'asthma', ['asthma' => 1]) === ['asthma'] && $p('male', '2026-06-01', 'asthma', ['asthma' => 1]) === [] && $p('male', '2015-01-01', 'copd', ['copd' => 1]) === [], 'Kinder nur mit dem Zusatz und nur Asthma');
$setzen(['dmp_lunge' => ['kinder' => '1']]); check(Qualifikationen::programme()['asthma']['kinder'] && $t('khk') === 'nein', 'auch Kinder'); check(isset($je[61377]) && aw_kandidat($k, '61377') === null && aw_kandidat($k, '61204') !== null, 'ohne Genehmigung keine Kandidaten');
check(DmpDaten::alle($k)['genehmigung']['nein'] === ['DMP Diabetes Typ 2', 'DMP KHK'] || DmpDaten::alle($k)['genehmigung']['nein'] === ['DMP KHK', 'DMP Diabetes Typ 2'], 'dokumentiert, aber kein Arzt eingetragen: ' . json_encode(DmpDaten::alle($k)['genehmigung'])); check(aw_zeile($k, '61926') !== null, 'wer im Programm ist, bleibt sichtbar');

// Früher COPD, jetzt passt auch Asthma: eine Frage. Und ohne eingetragene Genehmigung auch keine Frage nach „wieder“ und „früher“
$l = $leute; $l[8] = aw_pat('61931', [aw_doku('copd', '2025-3')], $dx('J45.0'), [], $da); $senden($l, '2027-01-11'); $x = aw_kandidat($k, '61931'); check($x !== null && $x['gruppe'] === 'frueher' && count($x['fragen']) === 1 && $x['fragen'][0]['p'] === ['asthma', 'copd'] && $x['fragen'][0]['text'] === 'Asthma oder COPD?' && $x['fragen'][0]['dazu'] === 'War früher im Programm. Beides zugleich geht nicht.', 'eine Frage: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
check(aw_kandidat($k, '61703') === null && aw_kandidat($k, '61815') === null, 'kein Arzt eingetragen: weder wieder noch früher'); $senden($leute, '2027-01-11');

// Nur Privatfälle: nie
$setzen(['dmp_lunge' => [], 'dmp_khk' => [], 'dmp_dm2' => [], 'dmp_osteo' => []]); $privat = aw_pat('61931', [], $dx('E11.90'), ['E11.90'], $da); foreach ($privat['faelle'] as &$f) { $f['b'] = 'goae'; unset($f['schein']); } unset($f); $senden([...array_slice($leute, 0, 8), $privat], '2027-01-11'); check(aw_kandidat($k, '61931') === null, 'nur privat');
// Verstorben und nicht mehr bei uns
$pdo = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $pdo->exec("UPDATE patienten SET gestorben = '2026-10-01' WHERE nummer = '61204'"); $pdo->exec("UPDATE patienten SET weg = 'hand' WHERE nummer = '61377'"); aw_frisch(); check(aw_kandidat($k, '61204') === null && aw_kandidat($k, '61377')['versteckt'] === 'weg', 'verstorben nie, nicht mehr bei uns nur mit Filter'); $pdo->exec("UPDATE patienten SET gestorben = '', weg = ''"); aw_frisch();

// Dieselbe Funktion für die Frage „Teilnahme besprochen?“ unter „Patienten“
$frage = static fn(string $nr): bool => in_array(Dmp::FRAGE, array_column(Patienten::treffer($k, '2027-1')[(string)Patienten::zurNummer($k, $nr)]['offen'] ?? [], 'kennung'), true); $hier = $leute; foreach ([0, 1, 3] as $i) $hier[$i]['faelle'][] = ['q' => '2027-1', 'b' => 'ebm', 'v' => '', 'schein' => 'eigen', 'l' => [['2027-01-07', 1, ['03003'], 'persoenlich']], 'd' => [[$i === 1 ? 'E11.90' : ($i === 0 ? 'J45.0' : 'I25.10'), 'G']], 'gesichert' => true];
$senden($hier, '2027-01-11'); check($frage('61204') && $frage('61377'), 'Frage bei Kandidaten'); check(aw_kandidat($k, '61522')['fragen'][0]['p'] === ['khk'] && $frage('61522'), 'jetzt zwei Quartale KHK'); Dmp::vermerken($k, (string)Patienten::zurNummer($k, '61204'), 'nein', '*', 'Carla'); check(!$frage('61204') && $frage('61377'), 'will kein DMP: keine Frage mehr'); $setzen(['dmp_dm2' => []]); check(!$frage('61522') && $frage('61377'), 'macht hier niemand');
check(Dmp::merkmal($k, '61377')['fenster'] === 'DMP möglich? Bitte besprechen.' && Dmp::merkmal($k, '61377')['karte'] === '' && Dmp::merkmal($k, '61377')['art'] === 'kandidat' && str_starts_with(Dmp::merkmal($k, '61204')['text'], 'Möchte kein DMP (12.01.2027)'), 'Merkmal');
// Ein anderes Land ohne eigene Genehmigungen: Programme aus dem Bund, aber niemand macht sie nachweislich
praxis('HH', 'Hamburg'); aw_frisch(); check(Qualifikationen::programme() === [] && isset(Regelwerk::dmpProgramme('2027-1')['asthma']) && DmpKandidaten::liste($k, []) === [], 'ohne Genehmigungen im Paket keine Kandidaten');
echo "dmp-kandidaten ok\n";
