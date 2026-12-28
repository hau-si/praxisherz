<?php
declare(strict_types=1);
// DMP: Zieltage rückwärts von der Frist, nur Praxistage, früh nur bei Asthma und COPD; wie viele jetzt eingeladen werden. Feiertage und Schließzeiten erfunden bzw. aus dem Paket „zeiten“.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, dmp-ziel');
require __DIR__ . '/beispiel-dmp.php';
use PraxisherzAuswertung\{DmpDaten, DmpZiel, Regelwerk};

praxis_da(); function praxis_da(): void { einrichten(); praxis(); }
$z = new DmpZiel(aw_zeiten()); $soll = [
    '2027-1' => ['2027-02-20', '2027-02-12', '2027-02-05', '2026-12-18', '2027-01-04', '2027-04-10'],
    '2027-2' => ['2027-05-20', '2027-05-12', '2027-05-05', '2027-03-18', '2027-04-01', '2027-07-10'],
    '2027-3' => ['2027-08-20', '2027-08-13', '2027-08-06', '2027-06-17', '2027-07-01', '2027-10-10']];
foreach ($soll as $q => $s) { $x = $z->tage($q, true); check([$x['frist'], $x['ziel'], $x['blut'], $x['ab'], $x['erster'], $x['eingang']] === $s && $x['frueh'], "$q: " . json_encode($x)); }
// Übrige: letzter Praxistag des Quartals minus Abstand
$x = $z->tage('2027-1', false); check($x['ziel'] === '2027-03-22' && $x['blut'] === '2027-03-15' && $x['frist'] === '' && !$x['frueh'] && $x['ende'] === '2027-03-31', 'übrige im 1. Quartal: ' . json_encode($x));
check((new DmpZiel(aw_zeiten(), 0))->tage('2027-1', true)['ziel'] === '2027-02-19' && (new DmpZiel(aw_zeiten(), 15))->tage('2027-1', true)['ziel'] === '2027-01-29', 'Abstand 0 und 15');
$ohne = new DmpZiel(null); check($ohne->praxistag('2027-01-01') && !$ohne->praxistag('2027-01-02') && $ohne->zwischen('2027-01-04', '2027-01-10') === 5, 'ohne Öffnungszeiten Montag bis Freitag');
// Praxisurlaub, Sonderöffnung, nur stundenweise zu
$u = new DmpZiel(aw_zeiten([['von' => '2027-02-08', 'bis' => '2027-02-19', 'art' => 'urlaub', 'stunden' => []], ['von' => '2027-02-13', 'bis' => '2027-02-13', 'art' => 'sonder'], ['von' => '2027-02-05', 'bis' => '2027-02-05', 'art' => 'sonstige', 'stunden' => ['10:00-12:00']]]));
check(!$u->praxistag('2027-02-10') && $u->praxistag('2027-02-13') && $u->praxistag('2027-02-05') && $u->tage('2027-1', true)['ziel'] === '2027-02-01', 'Urlaub und Sonderöffnung: ' . $u->tage('2027-1', true)['ziel']);
$nie = new DmpZiel(['woche' => ['sprech' => []]]); check($nie->tage('2027-1', true)['ziel'] !== '', 'ohne eine einzige Sprechzeit keine Endlosschleife');

// Mehrere Programme: der frühere Tag; nach dem frühen Tag gilt der normale
check($z->patient('2027-1', ['khk', 'asthma'], '2027-01-12')['ziel'] === '2027-02-12' && $z->patient('2027-1', ['khk', 'asthma'], '2027-01-12')['zuschlag'] === 'offen', 'ein Termin zum früheren Tag'); check($z->patient('2027-1', ['khk', 'dm2'], '2027-01-12') === $z->tage('2027-1', false) + ['zuschlag' => ''], 'KHK und Diabetes: nur die normale Frist, kein Zuschlag');
$x = $z->patient('2027-1', ['copd'], '2027-02-15'); check($x['ziel'] === '2027-02-19' && $x['zuschlag'] === 'offen', 'früher Zieltag vorbei: bis zur Frist zählt deren letzter Praxistag'); check($z->patient('2027-1', ['copd'], '2027-02-19')['zuschlag'] === 'offen', 'am letzten Praxistag noch zu schaffen'); $x = $z->patient('2027-1', ['copd'], '2027-02-21'); check($x['zuschlag'] === 'vorbei' && $x['ziel'] === '2027-03-22', 'nach der Frist der normale Tag');
foreach (['2026-4', '2027-1', '2027-2'] as $q) check(DmpZiel::frueh($q)[0] === ['asthma', 'copd'], 'früh nur Asthma und COPD');
praxis('HH', 'Hamburg'); check(DmpZiel::frueh('2027-1') === [[], ''] && $z->patient('2027-1', ['asthma'], '2027-01-12')['zuschlag'] === '' && $z->patient('2027-1', ['asthma'], '2027-01-12')['ziel'] === '2027-03-22', 'ohne frühe Frist im Paket kein Zuschlag'); praxis();

// Gruppe je Woche
check(DmpZiel::wochen('2027-01-12', '2027-02-12') === 5 && DmpZiel::wochen('2027-02-12', '2027-02-12') === 1 && DmpZiel::wochen('2027-03-01', '2027-02-12') === 1, 'Wochen');
check(DmpZiel::gruppe(['2027-02-12' => 38], '2027-01-12') === 8, '38 in fünf Wochen: 8 je Woche'); check(DmpZiel::gruppe(['2027-02-12' => 10, '2027-03-22' => 40], '2027-01-12') === 2 + 4 && DmpZiel::gruppe(['2027-03-22' => 400], '2027-01-12') === 20 && DmpZiel::gruppe([], '2027-01-12') === 0 && DmpZiel::gruppe(['2027-02-12' => 3], '2027-03-01') === 3, 'früh und normal je für sich, höchstens 20');
check(!$z->knapp('2027-1', '2027-03-16') && $z->knapp('2027-1', '2027-03-17'), 'weniger als zehn Praxistage übrig');

// Am Ende des Quartals: Dringende bleiben, die übrigen gehen ins nächste
[$k, , $senden] = aw_dmp('2027-03-18'); $senden([aw_pat('61204', [aw_doku('asthma', '2026-4')]), aw_pat('61377', [aw_doku('khk', '2026-3')])], '2027-03-17'); $r = DmpDaten::alle($k);
check($r['knapp'] && $r['gruppe'] === 0 && array_column($r['zeilen'], 'gruppe', 'nr') === ['61377' => 'letzte', '61204' => 'naechstes'] && aw_zeile($k, '61204')['naechstes']['q'] === '2027-2' && $r['kacheln']['ohne'] === 1, 'Ende des Quartals: ' . json_encode($r['kacheln']));
check(array_column(DmpDaten::einzuladen($r['zeilen'], '2027-2'), 'nr') === ['61204'], 'Einladungen für das nächste Quartal');
echo "dmp-ziel ok\n";
