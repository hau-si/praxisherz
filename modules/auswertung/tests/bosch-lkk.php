<?php
declare(strict_types=1);
// Bosch BKK und SVLFG (LKK) in Bayern: Beträge je Fassung, tolerante Zuordnung ohne belegte Kennung, und nichts Zusätzliches für Praxen ohne diese Verträge. Alles erfunden und von Hand nachgerechnet.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, Einlesen, Einst, Gruppen, Kennzahlen, Pakete, Patientenhinweise, Preisliste, Regelstand, Regelwerk, Rechnung, Sicherung, Speicher, Zahl, Zuschlaege};

einrichten(); praxis(); heute('2027-02-10'); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung';
const E = Zahl::EURO; const BOSCH = 'BKK_BOSCH_BY_HZV'; const LKK = 'LKK_BY_HZV'; const SECHS = ['AOK_BY_HZV', 'BKK_BAHN_HZV', 'BKK_BY_HZV', 'EK_BY_HZV', 'SI_IKK_HZV', 'TK_HZV'];
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'betraege', 'aerzte', 'admin'], true);
/** @param list<array{0:string,1:string,2:int,3?:float,4?:int}> $zeilen Vertrag, Ziffer, Anzahl, Betrag laut T2med, ohne Betrag */
function speichern(string $q, array $zeilen): void {
    Speicher::tun("UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = 'hzv'", [$q]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,'hzv',?,'2027-02-09',1,'x',?,?,?,'',1,'sicherung',?,'',0)", [$q, time(), $p = bin2hex(random_bytes(8)), count($zeilen), (int)round(array_sum(array_column($zeilen, 3)) * E), $p]);
    $id = (int)Speicher::pdo()->lastInsertId();
    foreach ($zeilen as $z) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',?,?,0,?)", [$id, $z[0], $z[1], $z[2], (int)round(($z[3] ?? 0) * E), $z[4] ?? 0]);
}
$sortiert = static function (array $l): array { sort($l); return $l; };

// ---- Ohne diese Verträge bleibt alles, wie es war
speichern('2026-4', [['AOK_BY_HZV_S15', '0000', 10], ['BKK_BY_HZV', '0000', 5]]);
check($sortiert(Einst::vertraege()) === SECHS, 'ohne Wahl gelten die sechs belegten: ' . json_encode(Einst::vertraege()));
$g = new Gruppen(); $alles = json_encode([$g->gruppen, $g->belege(), Regelwerk::regeln('2027-1'), Regelwerk::hzv('2027-1'), Regelwerk::hzv('2026-4'), Angaben::felder(Angaben::vertraege()), Angaben::jeQuartal(Angaben::vertraege(), Regelstand::hzv('2027-1'))], JSON_UNESCAPED_UNICODE);
check(!preg_match('/Bosch|SVLFG|LKK/', (string)$alles), 'nichts von Bosch BKK und SVLFG in Regeln, Fragen, Gruppen, „Das rechnet Praxisherz nicht“');
check(array_keys(Angaben::fragen(Angaben::vertraege())) === array_keys(Angaben::fragen(['AOK_BY_HZV', 'BKK_BY_HZV'])) && !isset(Angaben::fragen(Angaben::vertraege())['lkk_zuschlag']), 'keine zusätzliche Frage');
Einst::vertraegeSetzen(['AOK_BY_HZV']); check(Einst::vertraege() === ['AOK_BY_HZV'], 'die Wahl geht vor'); Einst::setzen('vertraege', []);

// ---- Zuordnung: am Namen, nie geraten
foreach ([BOSCH => BOSCH, 'BKK_BOSCH_BY_HZV_S3' => BOSCH, 'BOSCH_BKK_BY' => BOSCH, 'BKKBOSCH_HZV' => BOSCH, 'HZV_BOSCH_BKK_S12' => BOSCH, 'LKK_BY_HZV_S7' => LKK, 'SVLFG_HZV' => LKK, 'SVLFG_LKK_BY_HZV' => LKK,
    'NEU_HZV' => 'NEU_HZV', 'BKK_BY_HZV_S15' => 'BKK_BY_HZV', 'BKK_BAHN_HZV' => 'BKK_BAHN_HZV', 'BKK_BOSCH_BW_HZV' => 'BKK_BOSCH_BW_HZV', 'LKK_HE_HZV_S2' => 'LKK_HE_HZV', 'BOSCH_LKK_HZV' => 'BOSCH_LKK_HZV', 'BOSCHBW_HZV' => 'BOSCHBW_HZV', 'BOSCH_BWB_HZV' => 'BOSCH_BWB_HZV', 'BOSCH_BKK_BADENW' => 'BOSCH_BKK_BADENW', 'LKK_NRW_HZV' => 'LKK_NRW_HZV', 'LKK_NOST_HZV' => 'LKK_NOST_HZV',
    'LKK_HZV_NO' => 'LKK_HZV_NO', 'LKKRP_HZV' => 'LKKRP_HZV', 'BLKK_X' => 'BLKK_X', 'TK_HZV_BOSCH' => 'TK_HZV_BOSCH', 'LKK_BAYERN_HZV' => LKK, '' => ''] as $ist => $soll) check(Gruppen::stamm((string)$ist) === $soll, "$ist wird zu " . Gruppen::stamm((string)$ist));
check(Gruppen::ohneFassung('BOSCH_BKK_BY_S3') === 'BOSCH_BKK_BY', 'die Prüfung der Lieferung kennt nur die Fassung');
Einst::setzen('land', ['id' => 'HE', 'name' => 'Hessen']); check(Gruppen::stamm('BOSCH_HZV') === 'BOSCH_HZV', 'anderes Land: bleibt, wie es heißt'); praxis();

// ---- Kommt der Vertrag vor, gelten seine Regeln, auch unter anderem Namen
speichern('2027-1', [['BOSCH_BKK_BY_S3', '0000', 60], ['BOSCH_BKK_BY_S3', '35100', 4, 0, 4], ['BOSCH_BKK_BY_S3', '1450', 2, 0, 2], ['BOSCH_BKK_BY_S3', '89111', 7, 0, 7], ['BOSCH_BKK_BY_S3', '01410', 3, 90, 0], ['SVLFG_HZV', '0000', 30], ['SVLFG_HZV', '0003', 5, 135], ['SVLFG_HZV', '01732', 2, 0, 2]]);
check($sortiert(Einst::vertraege()) === $sortiert([...SECHS, BOSCH, LKK]) && Angaben::vertraege() !== [] && in_array(LKK, Angaben::vertraege(), true) && (new Gruppen())->vertrag('BOSCH_BKK_BY_S3') === 'Bosch BKK', 'beide erkannt');
$p = []; foreach (Preisliste::zeilen(Einlesen::aktiv('2027-1', 'hzv')) as $z) $p[Gruppen::stamm($z['vertrag']) . ' ' . $z['ziffer']] = [$z['art'], round($z['summe'] / E, 2), $z['offen']];
check($p[BOSCH . ' 35100'] === ['ergaenzt', 100.0, 0] && $p[BOSCH . ' 1450'] === ['ergaenzt', 22.0, 0] && $p[BOSCH . ' 89111'] === ['enthalten', 0.0, 0] && $p[BOSCH . ' 01410'] === ['anders', 0.0, 0] && $p[LKK . ' 01732'] === ['ergaenzt', 96.0, 0] && $p[LKK . ' 0003'] === ['', 135.0, 0], 'Preise 2027: ' . json_encode($p));

// ---- Beträge je Fassung
$preis = static function (string $v, string $z, string $q): mixed { foreach (Pakete::reihe('hzv', 'hausarzt', 'BY', $v)[count(Pakete::reihe('hzv', 'hausarzt', 'BY', $v)) - 1]['preise'][$z] as $x) if ($x['ab'] <= $q && $q <= $x['bis']) return $x['betrag'] ?? 'enthalten'; return null; };
check([$preis(BOSCH, '1450', '2024-4'), $preis(BOSCH, '1450', '2026-4'), $preis(BOSCH, '1450', '2027-1'), $preis(BOSCH, '35110', '2025-3'), $preis(BOSCH, '89114', '2026-2'), $preis(BOSCH, '89114', '2026-4'), $preis(BOSCH, '0001Z', '2027-1')] == [10, 10, 11, 25, 'enthalten', null, 75], 'Bosch BKK je Fassung');
check([$preis(LKK, '1419', '2026-4'), $preis(LKK, '1413', '2025-1'), $preis(LKK, '01731', '2027-1'), $preis(LKK, '0008', '2026-3'), $preis(LKK, '35100', '2026-4')] == [72, 12, 17, 25, 'enthalten'], 'SVLFG je Fassung');
$x = static fn(string $v, string $z, string $q): array => array_values(array_filter(Pakete::reihe('hzv', 'hausarzt', 'BY', $v)[0]['preise'][$z] ?? [], static fn(array $x): bool => $x['ab'] <= $q && $q <= $x['bis']))[0] ?? [];
check($x(LKK, '01716', '2025-1')['stelle'] === 'S. 12' && $x(LKK, '4403', '2025-1')['stelle'] === 'S. 16', 'Stellen der Anlage von 2024');
check([$preis(LKK, '1490', '2025-1'), $preis(LKK, '1490', '2026-2'), $preis(LKK, '1490', '2026-3')] == [20, 20, null], '1490 steht nur bis zum 2. Quartal 2026 mit Betrag im Vertrag');
check([$x(LKK, '03330', '2025-3'), $x(LKK, '03330', '2026-1')['quelle'], $x(LKK, '35100', '2026-3')['quelle'], $x(LKK, '02301', '2026-3')['stelle'], $x(LKK, '02301', '2026-4')['stelle']] === [[], 'kranz_2510', 'kranz_2607', 'S. 1', 'S. 2'], 'Enthaltenes je Fassung des Ziffernkranzes');
foreach (['01102', '01707', '01721', '02310', '02311', '02312', '03322', '03324', '03330', '03362'] as $z) check($preis(BOSCH, $z, '2024-4') === 'enthalten' && $preis(BOSCH, $z, '2027-1') === 'enthalten', "Bosch BKK: $z ist in der Pauschale");
foreach (['01731', '01732', '01734', '01745', '01746'] as $z) check(str_contains($x(BOSCH, $z, '2026-4')['enthalten'] ?? '', 'Z1'), "Bosch BKK: $z mit Hinweis auf den Zuschlag");
$lkk = Pakete::reihe('hzv', 'hausarzt', 'BY', LKK)[0]; $bo = Pakete::reihe('hzv', 'hausarzt', 'BY', BOSCH)[0];
check(!str_contains((string)json_encode($lkk['nicht'], JSON_UNESCAPED_UNICODE), 'Grenzwert') && str_contains((string)json_encode(Pakete::reihe('hzv', 'hausarzt', 'BY', BOSCH)[1]['nicht'], JSON_UNESCAPED_UNICODE), 'Infobrief'), 'nur Grenzen, die im Vertrag stehen; der Widerspruch zum Kontakt ist genannt');
foreach (['89112Z', '89113K', '89115S', '89117A', '89123', '89127C', '89200A', '89203B', '89400E'] as $z) check(in_array($z, $lkk['gruppen']['impf_hzv'], true) && in_array($z, $bo['gruppen']['impf_hzv'], true) && in_array($z, $lkk['gruppen']['impf_wie_kv'], true), "Impfung $z gehört dazu");
foreach (['89114', '89116R', '89120R'] as $z) check(in_array($z, $lkk['gruppen']['impf_wie_kv'], true) && !in_array($z, $lkk['gruppen']['impf_hzv'], true) && !in_array($z, $bo['gruppen']['impf_hzv'], true), "Impfung $z nur für frühere Quartale");
$posten = static fn(string $q, string $v): array => array_column(Regelwerk::hzv($q)['vertraege'][$v]['posten'], null, 'id');
check($posten('2024-4', BOSCH)['p2']['betrag'] == 40 && $posten('2026-4', BOSCH)['p2']['betrag'] == 40 && $posten('2027-1', BOSCH)['p2']['betrag'] == 44 && !isset($posten('2026-4', BOSCH)['pcm']) && $posten('2027-1', BOSCH)['pcm']['betrag'] == ['36' => 3.5, '28' => 2.6875, '19' => 1.75], 'P2 und PCM der Bosch BKK');
check($posten('2025-1', LKK)['p2']['betrag'] == ['Mitglieder' => 40, 'Altenteiler' => 75] && Regelwerk::hzv('2025-1')['vertraege'][LKK]['stand'] === '01.01.2024' && Regelwerk::hzv('2025-4')['vertraege'][LKK]['stand'] === '01.07.2025' && Regelwerk::hzv('2026-4')['vertraege'][BOSCH]['stand'] === '01.07.2025' && Regelwerk::hzv('2027-1')['vertraege'][BOSCH]['stand'] === '01.01.2027', 'Stand von damals');
check(Regelwerk::grenze('2027-1')['vertrag'] === 'AOK_BY_HZV', 'die Grenze für Gespräche bleibt die der AOK');

// ---- Rechnung von Hand: 50 Patienten der Bosch BKK, 80 eingeschrieben, 20 Chroniker; SVLFG 10 Mitglieder, 15 Altenteiler, 40 eingeschrieben
$rechne = static function (array $a, string $q = '2027-1'): array {
    $hz = array_map(static fn(array $z): array => ['vertrag' => $z['vertrag'], 'ziffer' => $z['ziffer'], 'anzahl' => (int)$z['anzahl'], 'summe' => (int)$z['summe'], 'offen' => (int)$z['offen']] + $z, Speicher::zeilen("SELECT z.* FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.quartal = '2027-1'"));
    return Rechnung::rechnen(['quartal' => $q, 'kv' => null, 'hzv' => Regelwerk::hzv($q), 'ebm' => [], 'ebm_vor' => null, 'hzv_zeilen' => $hz, 'a' => $a, 'eigene' => []])['hzv']['vertraege'];
};
$a = ['verah_std' => '36', 'pcm_std' => '19', 'lkk_zuschlag' => 4.2, 'e.' . BOSCH => 80, 'k.' . BOSCH => 50, 'vor.' . BOSCH => 6, 'imp.' . BOSCH => 9, 'e.' . LKK => 40, 'k1.' . LKK => 10, 'k2.' . LKK => 15, 'pal.' . LKK => 2];
$e = $rechne($a); $b = static fn(array $x): array => array_map(static fn(int $n): float => round($n / E, 2), array_column($x['posten'], 'betrag', 'id'));
check($b($e[BOSCH]) == ['pcm' => 140, 'p2' => 2200, 'vorsorge' => 24, 'impfung' => 36] && array_column($e[BOSCH]['fehlt'], 'feld') === ['c.' . BOSCH], 'Bosch BKK; die Zahl der Chroniker wird erfragt, nicht als 0 gerechnet: ' . json_encode([$b($e[BOSCH]), $e[BOSCH]['fehlt']]));
check($b($rechne(['c.' . BOSCH => 20] + $a)[BOSCH])['verah'] == 100 && $b($rechne($a, '2026-4')[BOSCH])['p2'] == 2000, 'VERAH-Zuschlag; vor 2027 mit 40 €');
check($b($e[LKK]) == ['p1' => 240, 'zuschlag' => 168, 'p2' => 1525, 'verah' => 25, 'palliativ' => 40], 'SVLFG: ' . json_encode($b($e[LKK])));
// Die 0003 gibt es nur für Mitglieder: 10 sind da, 14 stehen in der Angabe
$f = $rechne(['c.' . LKK => 14] + $a)[LKK]; check($b($f)['verah'] == 50 && str_contains(implode(' ', $f['hinweise']), 'Es stehen mehr Chronikerpauschalen (14) da als Patienten mit Kontakt, Mitglieder (10). Gerechnet ist mit 10.'), 'Chroniker höchstens so viele wie Mitglieder: ' . json_encode([$b($f), $f['hinweise']], JSON_UNESCAPED_UNICODE));
// Steht die 1490 mit Betrag da, zählen die Palliativbesuche nicht noch einmal
$f = Rechnung::rechnen(['quartal' => '2026-2', 'kv' => null, 'hzv' => Regelwerk::hzv('2026-2'), 'ebm' => [], 'ebm_vor' => null, 'hzv_zeilen' => [['vertrag' => LKK, 'ziffer' => '1490', 'anzahl' => 2, 'summe' => 40 * E, 'offen' => 0]], 'a' => $a, 'eigene' => []])['hzv']['vertraege'][LKK]; check(!isset($b($f)['palliativ']), '1490 nicht doppelt');
check($e[LKK]['posten'][2]['sicher'] === 'naeherung' && str_contains(Angaben::jeQuartal([LKK], Regelstand::hzv('2027-1'))[LKK]['k1.' . LKK][2], 'ohne Patienten mit 0001 oder 0002') && !str_contains(Angaben::jeQuartal([BOSCH], Regelstand::hzv('2027-1'))[BOSCH]['k.' . BOSCH][2], '0002'), 'Hilfe zur Grundpauschale der SVLFG');
$f = $rechne([])[LKK]; check(isset($f['fragen']['lkk_zuschlag']), 'SVLFG ohne Antwort: Frage'); check(isset(Angaben::fragen([LKK])['lkk_zuschlag']) && !isset(Angaben::fragen([BOSCH])['lkk_zuschlag']) && !isset(Angaben::fragen([LKK])['pcm_std']), 'jeder Vertrag fragt nur seines');
$h = json_encode(Angaben::jeQuartal([BOSCH, LKK], Regelstand::hzv('2027-1')), JSON_UNESCAPED_UNICODE); check(!str_contains((string)$h, 'Anzahl der  aus') && str_contains((string)$h, 'Patienten mit Kontakt, Altenteiler'), 'Felder je Quartal');

// ---- Zahlen aus der Sicherung landen beim erkannten Vertrag
Speicher::tun('INSERT INTO sicherung(quartal, daten) VALUES(?, ?)', ['2027-1', json_encode(['hzv' => [['v' => 'BOSCH_BKK_BY', 'aktiv' => 81]], 'gruppen' => [['id' => 'kontakt', 'v' => 'BOSCH_BKK_BY', 'patienten' => 51], ['id' => 'grund', 'v' => 'BOSCH_BKK_BY', 'patienten' => 51]]])]);
$x = Sicherung::angaben('2027-1'); check(($x['e.' . BOSCH] ?? 0) === 81 && ($x['k.' . BOSCH] ?? 0) === 51, 'Sicherung: ' . json_encode($x));

// ---- Anteil der Chroniker: Die Bosch BKK liefert ihre Pauschale nicht als Zahl und bleibt oben wie unten draußen
$zeile = static fn(string $v, string $z, int $n): array => ['vertrag' => $v, 'ziffer' => $z, 'anzahl' => $n, 'summe' => 0, 'punkte' => 0]; $ohne = [$zeile('AOK_BY_HZV_S15', '0000', 100), $zeile('AOK_BY_HZV_S15', '0003', 40)]; $mit = [...$ohne, $zeile('BOSCH_BKK_BY', '0000', 60)];
$anteil = static fn(array $z, array $gruppen, array $hand): ?float => ($w = Kennzahlen::rechnen('2027-1', [], ['hzv' => $z], $gruppen ? ['gruppen' => $gruppen] : [], $hand, [], true)['w']['chronik_hzv']) === null ? null : round((float)$w, 2);
$g = [['id' => 'kontakt', 'v' => 'AOK_BY_HZV_S15', 'patienten' => 100], ['id' => 'chronisch_hzv', 'v' => 'AOK_BY_HZV_S15', 'patienten' => 40], ['id' => 'kontakt', 'v' => 'BOSCH_BKK_BY', 'patienten' => 50]];
check($anteil($mit, $g, []) === 40.0, 'Sicherung: 40 von 100, nicht von 150: ' . json_encode($anteil($mit, $g, [])));
check($anteil($ohne, [], ['hzv_patienten' => 100]) === 40.0 && $anteil($mit, [], ['hzv_patienten' => 150, 'k.' . BOSCH => 50]) === 40.0 && $anteil($mit, [], ['hzv_patienten' => 150]) === null, 'Dateien: ohne Zahl der Bosch-Patienten kein Anteil');
check($anteil([$zeile('BOSCH_BKK_BY', '0000', 60)], [], ['hzv_patienten' => 60, 'k.' . BOSCH => 50]) === null, 'nur Bosch BKK: kein Anteil, nicht 0');

// ---- Hinweise je Patient: keine Kennung mit zweierlei Inhalt, jede neue Regel schlägt an und schweigt
$fehler = []; $q = '2026-4'; $hz = []; foreach (Einst::vertraege() as $v) $hz[$v] = ['kranz' => Pakete::kranz('BY', (string)$v, $q)] + Pakete::zum(Pakete::reihe('hzv', 'hausarzt', 'BY', $v), $q);
$paket = Regelwerk::hinweise(Pakete::zum(Pakete::reihe('bund', 'hausarzt'), $q), Pakete::zum(Pakete::reihe('kv', 'hausarzt', 'BY'), $q), $hz, $fehler); check($fehler === [] && Patientenhinweise::pruefen($paket) === [] && count($hz) === 8, 'alle acht Verträge zusammen: ' . json_encode([$fehler, Patientenhinweise::pruefen($paket), count($hz)], JSON_UNESCAPED_UNICODE));
$alle = static function (string $v, array $tage, array $vor = [], array $diagnosen = []) use ($paket): array {
    $fall = static fn(string $q, array $t): array => ['q' => $q, 'b' => 'hzv', 'v' => $v, 'l' => array_map(static fn(string $d, string $z): array => [$d, 1, explode(' ', $z)], array_keys($t), $t), 'd' => $diagnosen];
    $p = ['nr' => '1', 'faelle' => [...($tage ? [$fall('2026-4', $tage)] : []), ...($vor ? [$fall('2026-3', $vor)] : [])], 'hzv' => [[$v, 'aktiv', '2024-1']], 'letzte' => ['01745' => ['2025-11'], '01731' => ['2026-02']], 'geburt' => '1956-05-10', 'geschlecht' => 'm'];
    return array_column((new Patientenhinweise($paket, ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*'], 'qualifikationen' => [], 'gruppen' => ['dmp' => [], 'goae_blut' => [], 'goae_weg' => []]], '2026-4', '2026-12-20'))->fuer($p), null, 'kennung');
};
$da = static fn(string $k, string $v, array $tage, array $vor = [], array $diagnosen = []): bool => isset($alle($v, $tage, $vor, $diagnosen)[$k]);
$t = '2026-10-05'; $u = '2026-11-10'; $w = '2026-08-04'; $r = 'BOSCH_BKK_BY_S3'; $l = 'SVLFG_HZV_S2'; $z515 = [['Z51.5', 'G']];
check($da('hzv-bosch-psycho', $r, [$t => '0000 35100 35110']) && !$da('hzv-bosch-psycho', $r, [$t => '0000 35100', $u => '35110']) && !$da('hzv-bosch-psycho', 'BKK_BY_HZV', [$t => '0000 35100 35110']), 'Psychosomatik am selben Tag');
check($da('hzv-bosch-psycho-dreimal', $r, [$t => '0000 35110 35110 35110 35110']) && !$da('hzv-bosch-psycho-dreimal', $r, [$t => '0000 35110 35110 35110']), 'öfter als dreimal');
check($da('hzv-weg', $l, [$t => '0000 1410']) && !$da('hzv-weg', $l, [$t => '0000 1410 4402']) && !$da('hzv-weg', $r, [$t => '0000 01410']), 'Wegegeld nur bei der SVLFG');
check($da('hzv-lkk-weg-dringend', $l, [$t => '0000 1419']) && !$da('hzv-lkk-weg-dringend', $l, [$t => '0000 1419 4401']) && !$da('hzv-lkk-weg-dringend', $l, [$t => '0000 1419', $u => '1410']) && !$da('hzv-weg', $l, [$t => '0000 1419']), 'Wegegeld auch zum dringenden Besuch, aber nur eine Frage');
// Die Palliativpauschale steht statt 0000 und 0003: Die Frage nach der 0003 wartet, bis die andere erledigt ist
$x = $alle($l, [$t => '0000'], [$w => '0000 0003'], $z515); check(isset($x['hzv-palliativ-fehlt'], $x['hzv-chroniker-fehlt']) && $x['hzv-chroniker-fehlt']['neben'] === ['hzv-palliativ-fehlt'] && !isset($x['hzv-palliativ-fehlt']['neben']), 'Chroniker neben palliativ: ' . json_encode(array_map(static fn(array $y): array => $y['neben'] ?? [], $x)));
check(!isset($alle($l, [$t => '0000'], [$w => '0000 0003'])['hzv-chroniker-fehlt']['neben']), 'ohne die andere Frage steht sie für sich');
check($da('hzv-lkk-stuhltest', $l, [$t => '0000 01732', $u => '01737']) && !$da('hzv-lkk-stuhltest', $l, [$t => '0000 01732']), 'Stuhltest');
check($da('hzv-lkk-gerinnung-fehlt', $l, [$t => '0000'], [$w => '0000 0007']) && !$da('hzv-lkk-gerinnung-fehlt', $l, [$t => '0000 0007'], [$w => '0000 0007']) && !$da('hzv-lkk-gerinnung-fehlt', $l, [$t => '0000'], [$w => '0000']), 'Gerinnung nur, wenn sie schon einmal dastand');
check($da('hzv-chroniker-fehlt', $l, [$t => '0000'], [$w => '0000 0003']) && !$da('hzv-chroniker-fehlt', $l, [$t => '0000 0006'], [$w => '0000 0003']) && !$da('hzv-chroniker-fehlt', $r, [$t => '0000'], [$w => '0000 0003']), 'Chroniker');
check($da('hzv-gu-bkk', $l, [$t => '0000']) && !$da('hzv-gu-bkk', $l, [$t => '0000 01732']) && !$da('hzv-gu', $r, [$t => '0000']) && !$da('hzv-gu-bkk', $r, [$t => '0000']), 'Bosch BKK: GU ohne Zahl ist nicht zu sehen, also keine Frage danach');
foreach (['hzv-chroniker-neu', 'hzv-partner-vertretung'] as $k) check(!in_array(BOSCH, array_column($paket['regeln'], null, 'kennung')[$k]['vertrag'], true), "$k fragt nicht nach Kürzeln, die nie ankommen");
check(str_contains((string)json_encode(Regelwerk::fuerVertrag(array_column($paket['regeln'], null, 'kennung')['hzv-palliativ-diagnose'], BOSCH)), BOSCH . '.hzv_palliativ'), 'eigene Palliativziffer');
foreach ([BOSCH, LKK] as $v) foreach (Pakete::reihe('hzv', 'hausarzt', 'BY', $v)[0]['regeln'] as $x) check(str_contains($x['frage'], '?') && mb_strlen($x['frage']) <= 84 && !preg_match('/vergessen|bitte (eintragen|abrechnen)/i', $x['frage'] . $x['warum']) && $x['sicher'] === 'belegt', "$v, {$x['kennung']}: eine Frage in einer Zeile");

// ---- Falsche „zuordnung“ wird abgelehnt
$d = json_decode((string)file_get_contents(Pakete::$ordner . '/hzv/BY/' . LKK . '/hausarzt/2026-4.json'), true); $ort = 'hzv/BY/' . LKK . '/hausarzt/2026-4';
check(Pakete::kopf($d, $ort) === [], 'gültig'); foreach ([[], ['lkk'], ['LK'], 'LKK', ['LKK', 1]] as $x) check(Pakete::kopf(['zuordnung' => $x] + $d, $ort) !== [], 'zuordnung falsch: ' . json_encode($x));
echo "Auswertung, Bosch BKK und SVLFG: ok\n";
