<?php
declare(strict_types=1);
// Seite „DMP“ und die Liste der Datenstelle zusammen: Zeilen, Gruppen, Zahlen, von selbst einladen. Alles erfunden.
require __DIR__ . '/hilfe.php'; require __DIR__ . '/beispiel-dmp.php'; require __DIR__ . '/beispiel-datenstelle.php';
use PraxisherzAuswertung\{DatenstelleStand, DmpDaten, DmpMerker, Einst, Patienten, Quartal};

[$k, $dir, $senden] = aw_dmp('2026-11-30'); aw_ds_verzeichnis("$dir/patienten"); aw_frisch(); $da = ['2026-08-04', '2026-09-10'];
$senden([aw_pat('81003', [aw_doku('khk', '2026-4', ['stand' => 'verschickt', 'quittung' => null]), aw_doku('khk', '2026-3'), aw_doku('dm2', '2026-4')], [], [], $da), aw_pat('81005', [aw_doku('khk', '2026-3'), aw_doku('dm2', '2026-3')], [], [], $da), aw_pat('81008', [aw_doku('khk', '2026-2')], [], [], $da), aw_pat('81011', [aw_doku('khk', '2026-4')], [], [], $da)], '2026-11-29');
check(DmpDaten::eine($k, Patienten::zurNummer($k, '81008'))['art'] === 'letzte', 'vorher rechnet Praxisherz selbst'); Einst::setzen('personen', ['EB' => ['login' => 'erika', 'name' => 'Dr. Erika Beispiel']]);
check(DatenstelleStand::einlesen($k, aw_datenstelle(), 'Erika')[0]['arzt'] === 'EB', 'Arzt'); aw_frisch(); $z = array_column(DmpDaten::alle($k)['zeilen'], null, 'nr'); $p = static fn(string $nr, string $q): array => array_column($z[$nr]['programme'], null, 'p')[$q];
check($z['81003']['gruppe'] === 'letzte' && $z['81003']['dringend'] && $z['81003']['versand']['art'] === 'verloren' && $p('81003', 'khk')['art'] === 'dran' && $p('81003', 'dm2')['art'] === 'letzte' && in_array('ab', $z['81003']['kacheln'], true), 'nicht angekommen: ' . json_encode([$z['81003']['gruppe'], $z['81003']['kacheln']]));
check($p('81005', 'khk')['art'] === 'doku' && $p('81005', 'dm2')['ds']['lage'] === 'nicht' && !$z['81005']['dringend'] && !DmpDaten::vonSelbst($z['81005']), 'eingegangen und nicht auf der Liste'); check($z['81008']['gruppe'] === 'ohne' && !$z['81008']['dringend'] && !DmpDaten::vonSelbst($z['81008']), 'laut T2med letzte Gelegenheit, nicht auf der Liste: nicht rot, nicht von selbst');
check($z['81004']['gruppe'] === 'ohne' && $z['81006']['gruppe'] === 'ohne' && DmpDaten::vonSelbst($z['81004']) && $z['81007']['programme'][0]['p'] === 'dm1', 'nur auf der Liste: steht trotzdem da'); check($p('81011', 'khk')['ds']['nachreichen']['gruende'] === ['3f'] && $p('81001', 'asthma')['ds']['nachreichen']['gruende'] === ['te'], 'nachreichen');
$n = DmpDaten::zaehlerTeile($k); check($n['letzte'] + $n['fehler'] >= 1 && is_file(Patienten::marke()), 'Zahlen: ' . json_encode($n) );
DmpMerker::aendern($k, '81004', static fn(array $d): array => ['raus' => ['osteo' => ['q' => '2026-3', 'wer' => 'Erika', 'zeit' => Quartal::jetzt()]]] + $d); aw_frisch(); $gruppe = static fn(): string => DmpDaten::eine($k, $z['81004']['kennung'])['gruppe']; check($gruppe() === 'raus', '„nicht mehr im Programm“, später als die Liste: gilt');
heute('2026-12-10'); DatenstelleStand::einlesen($k, aw_datenstelle(['tag' => '08.12.2026', 'bis' => '04.12.2026']), 'Erika'); aw_frisch(); check($gruppe() !== 'raus', 'eine neuere Liste erwartet ihn wieder');
Patienten::pflege($k); check(DatenstelleStand::da(), 'Pflege'); Patienten::loeschen(); check(is_file(Patienten::marke()), 'ohne Hinweise je Patient räumt die Pflege weiter auf');
echo "DMP und Datenstelle: ok\n";
