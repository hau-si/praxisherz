<?php
declare(strict_types=1);
// Hinweise je Patient: jede eingeschaltete Regel mit einem Fall, der anschlägt, und mindestens einem, der still bleibt; dazu Grenzfälle, der Abgleich mit den Besuchsregeln der Basis und die Geschwindigkeit.
// Alle Patienten sind erfunden. Geprüft wird das 4. Quartal 2026, heute ist der 20.12.2026, wenn nichts anderes dasteht.
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{Pakete, Patientenhinweise as H, Quartal, Patienten};

einrichten(); praxis(); $paket = Patienten::paket('2027-1');
check($paket !== null && H::pruefen($paket) === [], 'Paket gültig: ' . json_encode($paket === null ? 'fehlt' : H::pruefen($paket), JSON_UNESCAPED_UNICODE));
$regel = array_column($paket['regeln'], null, 'kennung');

// ---- Bausteine für erfundene Patienten
/** Fall: Tage als „Tag => Ziffern“ (eine Erfassung) oder „Tag#1 => Ziffern“ (weiterer Kontakt), „Tag#-1“ = ohne Uhrzeit; „@telefon“ in der Liste nennt die Kontaktart. */
$fall = static function (string $b, string $q, array $tage, string $v = '', array $d = [], array $mehr = []): array {
    $l = [];
    foreach ($tage as $t => $z) {
        [$t, $nr] = array_pad(explode('#', (string)$t), 2, '0'); $z = explode(' ', $z); $x = [$t, (int)$nr + 1, array_values(array_filter($z, static fn(string $s): bool => $s !== '' && $s[0] !== '@'))];
        foreach ($z as $s) if ($s !== '' && $s[0] === '@') $x[] = substr($s, 1);
        $l[] = $x;
    }
    return ['q' => $q, 'b' => $b, 'v' => $v, 'l' => $l, 'd' => $d] + $mehr + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
};
$ebm = static fn(array $tage, array $d = [], array $mehr = [], string $q = '2026-4'): array => $fall('ebm', $q, $tage, '', $d, $mehr);
$hzv = static fn(string $v, array $tage, array $d = [], array $mehr = [], string $q = '2026-4'): array => $fall('hzv', $q, $tage, $v, $d, $mehr);
$goae = static fn(array $tage): array => $fall('goae', '2026-4', $tage);
/** Kassenpatient, 60 Jahre, nicht eingeschrieben, alle Vorsorgen in den letzten Monaten */
$kv = static fn(array $faelle, array $mehr = []): array => $mehr + ['nr' => '1', 'faelle' => $faelle, 'hzv' => [], 'letzte' => ['01732' => ['2025-11'], '01745' => ['2025-11'], '01740' => ['2019-03'], '01737' => ['2025-11'], '01731' => ['2026-02'], '01734' => ['2022-05'], '01747' => ['2024-01'], '01748' => ['2024-01'], '89128A' => ['2026-05'], '89128B' => ['2026-05'], '89119' => ['2026-05']], 'geburt' => '1966-05-10', 'geschlecht' => 'w'];
$ein = static fn(string $v, array $faelle, array $mehr = []): array => $kv($faelle, $mehr + ['hzv' => [[$v, 'aktiv', '2024-1']]]);
$ohne = static function (array $p, string ...$z): array { foreach ($z as $x) unset($p['letzte'][$x]); return $p; };
const EINST = ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*'], 'qualifikationen' => ['haut', 'ultraschall', 'langzeit_ekg', 'psychosomatik'], 'gruppen' => ['dmp' => ['99100'], 'goae_blut' => ['3550'], 'goae_weg' => ['WEG']]];
$pruefe = static fn(array $p, array $einst = [], string $q = '2026-4', string $heute = '2026-12-20'): array => (new H($paket, $einst + EINST, $q, $heute))->fuer($p);
$da = static fn(string $k, array $p, array $einst = [], string $q = '2026-4', string $heute = '2026-12-20'): bool => in_array($k, array_column($pruefe($p, $einst, $q, $heute), 'kennung'), true);

// ---- je Regel: [schlägt an, bleibt still (einer oder mehrere), Einstellungen, Quartal, heute]
$o = '2026-10-05'; $n = '2026-11-10'; $z = '2026-12-01';
$aok = 'AOK_BY_HZV_S15'; $ek = 'EK_BY_HZV_S12'; $tk = 'TK_HZV'; $bkk = 'BKK_BY_HZV';
$vq = static fn(string $ziffern, string $q = '2026-3', string $b = 'ebm', string $v = '', array $d = []): array => $fall($b, $q, [Quartal::beginn($q) => $ziffern], $v, $d);
$G = [['I10.90', 'G']]; $J70 = ['geburt' => '1950-01-01']; $alt70 = static fn(array $f): array => $kv($f, $J70);
$impf = static fn(array $faelle, array $mehr = []): array => $mehr + ['letzte' => []] + $kv($faelle);
$fuenf = array_map(static fn(string $q): array => $vq('0001', $q, 'hzv', $aok), ['2025-4', '2026-1', '2026-2', '2026-3']);
$faelle = [
    'ebm-pauschale-fehlt' => [$kv([$ebm([$o => '03230 @persoenlich'])]), [$kv([$ebm([$o => '03000 03230 @persoenlich'])]), $kv([$ebm([$o => '03230'])]), $kv([$ebm([$o => '03230 @telefon'])]), $kv([$ebm([$o => '03230 @persoenlich']), $vq('03100')]), $kv([$ebm([$o => '03230 @persoenlich'], [], ['schein' => 'notfall'])])]],
    'hzv-grundpauschale-fehlt' => [$ein($aok, [$hzv($aok, [$o => '35100 @persoenlich'])]), [$ein($aok, [$hzv($aok, [$o => '0000 @persoenlich'])]), $ein($aok, [$hzv($aok, [$o => '1 @persoenlich'])]), $ein($aok, [$hzv($aok, [$o => '0001C @persoenlich'])]), $ein($aok, [$hzv($aok, [$o => '0004 @persoenlich'])]), $ein($aok, [$hzv($aok, [$o => '35100'])])]],
    'hzv-chroniker-fehlt' => [$ein($tk, [$hzv($tk, [$o => '0000']), $vq('0003', '2026-2', 'hzv', $tk)]), [$ein($tk, [$hzv($tk, [$o => '0000 3']), $vq('0003', '2026-2', 'hzv', $tk)]), $ein($tk, [$hzv($tk, [$o => '0000'])]), $ein($aok, [$hzv($aok, [$o => '0000']), $vq('0003', '2026-2', 'hzv', $aok)])]],
    'hzv-chroniker-aok' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110']), $vq('0003', '2026-3', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000', "$o#1" => '35110']), $vq('0003', '2026-3', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110 0003']), $vq('0003', '2026-3', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0001A', $n => '35110']), $vq('0003', '2026-3', 'hzv', $aok)])]],
    'ebm-chroniker-fehlt' => [$kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220'), $vq('03000 03220', '2026-2')]), [$kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220')]), $kv([$ebm([$o => '03000 03220 @persoenlich']), $vq('03000 03220'), $vq('03000 03220', '2026-2')]), $kv([$ebm([$o => '03000']), $vq('03000 03220'), $vq('03000 03220', '2026-2')]),
        $kv([$ebm([$o => '03000 @persoenlich']), $vq('03100'), $vq('03000 03220', '2026-2')])]],
    'ebm-chroniker-zwei' => [$kv([$ebm([$o => '03000 03220 @persoenlich', $n => '32025 @persoenlich']), $vq('03000'), $vq('03000', '2026-2')]), [$kv([$ebm([$o => '03000 03220 @persoenlich', $n => '32025 @persoenlich'])]), $kv([$ebm([$o => '03000 03220 @persoenlich'])]), $kv([$ebm([$o => '03000 03220 @persoenlich', $n => '03221 @persoenlich'])]), $kv([$ebm([$o => '03000 03220', $n => '03230'])])]],
    'hzv-nicht-da' => [$ein($aok, [$vq('0000', '2026-2', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '32025'])]), $ein($aok, [$goae([$o => '1'])]), $kv([$vq('03000')])]],
    'hzv-kandidat' => [$kv([$ebm([$o => '03000']), $vq('03000 03220'), $vq('03000', '2026-2')], ['kasse_hzv' => true]), [$kv([$ebm([$o => '03000']), $vq('03000 03220'), $vq('03000', '2026-2')]), $kv([$ebm([$o => '03000']), $vq('03000 03220'), $vq('03000', '2026-2')], ['kasse_hzv' => true, 'geburt' => '2010-01-01']), $kv([$ebm([$o => '03000']), $vq('03000 03220'), $vq('03000', '2026-2')], ['kasse_hzv' => true, 'hzv' => null])]],
    'ebm-chroniker-kontakte' => [$kv([$ebm([$o => '03000 03220']), $vq('03000')]), [$kv([$ebm([$o => '03000 03220']), $vq('03000'), $vq('32025', '2026-1')]), $kv([$ebm([$o => '03000 03220']), $vq('03100', '2026-2')])]],
    'ebm-chroniker-diagnose' => [$kv([$ebm([$o => '03220'], [['I10.90', 'V']])]), [$kv([$ebm([$o => '03220'], $G)]), $kv([$ebm([$o => '03220'])], ['dauer' => $G]), $kv([$ebm([$o => '03220'], [], ['gesichert' => true])])]],
    'ebm-gestrichen-2027' => [$kv([$ebm(['2027-01-04' => '03000 01647'], [], [], '2027-1')]), [$kv([$ebm(['2027-01-04' => '03000'], [], [], '2027-1'), $ebm([$z => '01647'])])], [], '2027-1', '2027-01-10'],
    'ebm-versorgung-kennzeichen' => [$kv([$ebm([$o => '03230']), $vq('03100')]), [$kv([$ebm([$o => '03230 88230']), $vq('03100')]), $kv([$ebm([$o => '03230 03110']), $vq('03100')]), $kv([$ebm([$o => '32025']), $vq('03100')]), $kv([$ebm([$o => '03230']), $vq('03100', '2026-2')])]],
    'ebm-versorgung-folge' => [$kv([$ebm([$o => '03000']), $vq('03100')]), [$kv([$ebm([$o => '03000']), $vq('03000')]), $kv([$ebm([$o => '03110 88230']), $vq('03100')])]],
    'ebm-versorgung-neben' => [$kv([$ebm([$o => '03100', $n => '03004'])]), [$kv([$ebm([$o => '03100'])]), $kv([$ebm([$o => '03100'], [], ['raus' => true]), $ebm([$n => '03000'])])]],
    'ebm-versorgung-diagnose' => [$kv([$ebm([$o => '03100'], [['J06.9', 'G']])]), [$kv([$ebm([$o => '03100'], $G)]), $kv([$ebm([$o => '03100'], [['E78.81', 'G']])])]],
    'ebm-gespraech-psycho' => [$kv([$ebm([$o => '03230 35110'])]), [$kv([$ebm([$o => '03230', "$o#1" => '35110'])]), $kv([$ebm([$o => '03230', $n => '35110'])])]],
    'ebm-psycho-doppelt' => [$kv([$ebm([$o => '35100 35110'])]), [$kv([$ebm([$o => '35100', $n => '35110'])])]],
    'ebm-psycho-dreimal' => [$kv([$ebm([$o => '35110 35110', "$o#1" => '35110 35110'])]), [$kv([$ebm([$o => '35110 35110 35110', $n => '35110'])])]],
    'qualifikation-fehlt' => [$kv([$ebm([$o => '03062'])]), [$kv([$ebm([$o => '33042'])])]],
    'ebm-gu-35' => [$ohne($kv([$ebm([$o => '03000'])]), '01732'), [$kv([$ebm([$o => '03000'])]), $ohne($kv([$ebm([$o => '32025'])]), '01732'), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1991-12-21']), '01732'), $ohne($kv([$ebm([$o => '03000']), $vq('01732', '2026-1', 'hzv', $aok)]), '01732')]],
    'ebm-gu-18' => [$ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1996-01-01']), '01732'), [$kv([$ebm([$o => '03000'])], ['geburt' => '1996-01-01']), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1991-12-20']), '01732')]],
    'ebm-gu-frueh' => [$kv([$ebm([$o => '01732'])]), [$kv([$ebm([$o => '01732'])], ['letzte' => ['01732' => ['2024-10', '2026-10']]]), $kv([$ebm([$o => '03000'])], ['letzte' => ['01732' => ['2025-11', '2024-12']]])]],
    'ebm-gu-haut' => [$kv([$ebm([$o => '01732', $n => '01745'])]), [$kv([$ebm([$o => '01732 01746'])])]],
    'ebm-haut' => [$ohne($kv([$ebm([$o => '03000'])]), '01745'), [$kv([$ebm([$o => '03000'])]), $kv([$ebm([$o => '03000 01746'])], ['letzte' => []])]],
    'ebm-hepatitis' => [$ohne($kv([$ebm([$o => '01732'])]), '01734'), [$kv([$ebm([$o => '01732'])]), $ohne($kv([$ebm([$o => '03000'])]), '01734'), $ohne($kv([$ebm([$o => '01732 01734'])]), '01734')]],
    'ebm-darm-beratung' => [$ohne($kv([$ebm([$o => '03000'])]), '01740'), [$kv([$ebm([$o => '03000'])]), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1977-01-01']), '01740')]],
    'ebm-darm-test' => [$ohne($kv([$ebm([$o => '03000'])]), '01737'), [$kv([$ebm([$o => '03000'])]), $kv([$ebm([$o => '03000'])], ['letzte' => ['01741' => ['2025-06']]])]],
    'ebm-mann-45' => [$ohne($kv([$ebm([$o => '03000'])], ['geschlecht' => 'male']), '01731'), [$ohne($kv([$ebm([$o => '03000'])]), '01731'), $ohne($kv([$ebm([$o => '03000'])], ['geschlecht' => '']), '01731'), $kv([$ebm([$o => '03000 01731'])], ['geschlecht' => 'm'])]],
    'ebm-aorta' => [$ohne($kv([$ebm([$o => '03000'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), '01747', '01748'), [$ohne($kv([$ebm([$o => '03000'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), '01747'), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1955-01-01']), '01747', '01748')]],
    'ebm-lunge' => [$kv([$ebm([$o => '03000'], [['F17.2', 'G']])]), [$kv([$ebm([$o => '03000'], [['F17.2', 'V']])]), $kv([$ebm([$o => '03000'], $G)]), $kv([$ebm([$o => '03000 01876'], [['F17.2', 'G']])]), $kv([$ebm([$o => '03000'], [['F17.2', 'G']])], ['geburt' => '1950-01-01'])]],
    'ebm-einmalig' => [$kv([$ebm([$o => '01740'])]), [$ohne($kv([$ebm([$o => '01740'])]), '01740'), $ohne($kv([$ebm([$o => '01747 01748'])]), '01747', '01748'), $kv([$ebm([$o => '03000'])], ['letzte' => ['01740' => ['2020-01', '2024-01']]]), $kv([$ebm([$o => '01740'], [], ['raus' => true]), $ebm([$n => '01740'])], ['letzte' => ['01740' => ['2026-11', '2026-10']]])]],
    'ebm-alter-aorta' => [$kv([$ebm([$o => '01747'])]), [$kv([$ebm([$o => '01747'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), $kv([$ebm([$o => '01747'])], ['geschlecht' => 'm', 'geburt' => null]), $kv([$ebm([$o => '01747'])], ['geschlecht' => 'other', 'geburt' => '1955-01-01'])]],
    'ebm-alter-vorsorge' => [$kv([$ebm([$o => '01745'])], ['geburt' => '1995-01-01']), [$kv([$ebm([$o => '01745'])]), $kv([$ebm([$o => '01745'])], ['geburt' => null])]],
    'ebm-geri-assessment' => [$alt70([$ebm([$o => '03000'], [['F01.1', 'G']])]), [$alt70([$ebm([$o => '03000'], $G)]), $alt70([$ebm([$o => '03000'], [['F01.1', 'V']])]), $alt70([$ebm([$o => '03000'], [['F01.1', 'G']]), $vq('03360', '2026-2')]), $kv([$ebm([$o => '03000'], [['R26.8', 'G']])]), $alt70([$ebm([$o => '03000 03371'], [['F01.1', 'G']])]), $alt70([$vq('03000', '2026-3', 'ebm', '', [['F01.1', 'G']])])]],
    'ebm-geri-jung' => [$kv([$ebm([$o => '03000'], [['G30.1', 'G']])]), [$kv([$ebm([$o => '03000'], [['R54', 'G']])]), $alt70([$ebm([$o => '03000'], [['G30.1', 'G']])]), $kv([$ebm([$o => '03360'], [['G30.1', 'G']])])]],
    'ebm-palliativ-fehlt' => [$kv([$ebm([$o => '03000 @persoenlich'], [['Z51.5', 'G']])]), [$kv([$ebm([$o => '03000 03371 @persoenlich'], [['Z51.5', 'G']])]), $kv([$ebm([$o => '03000 @persoenlich'], [['Z51.5', 'V']])]), $kv([$ebm([$o => '03000 @telefon'], [['Z51.5', 'G']])]), $kv([$ebm([$o => '03000 @persoenlich'], [['C78.0', 'G']])])]],
    'ebm-geri-betreuung' => [$kv([$ebm([$o => '03000 @persoenlich', $n => '03230 @persoenlich']), $vq('03360')]), [$kv([$ebm([$o => '03000 @persoenlich', $n => '03362 @persoenlich']), $vq('03360')]), $kv([$ebm([$o => '03000 @persoenlich', $n => '03230 @video']), $vq('03360')]), $kv([$ebm([$o => '03000 @persoenlich', $n => '03230 @persoenlich']), $vq('03360'), $vq('01630', '2026-1')])]],
    'ebm-geri-ohne-assessment' => [$kv([$ebm([$o => '03362'])]), [$kv([$ebm([$o => '03362', $n => '03360'])]), $kv([$ebm([$o => '03362']), $vq('30984', '2026-1')]), $kv([$ebm([$o => '03362']), $vq('03360', '2025-4')])]],
    'ebm-geri-alter' => [$kv([$ebm([$o => '03360'], $G)]), [$kv([$ebm([$o => '03360'], [['G30.1', 'G']])]), $kv([$ebm([$o => '03360'], $G)], ['geburt' => '1956-10-05'])]],
    'ebm-medikationsplan' => [$kv([$ebm([$o => '03220', $n => '01630'])]), [$kv([$ebm([$o => '03000', $n => '01630'])])]],
    'ebm-besuch-doppelt' => [$kv([$ebm([$o => '01410 01413'])]), [$kv([$ebm([$o => '01410', "$o#1" => '01411'])]), $kv([$ebm([$o => '01410 01410'])])]],
    'ebm-besuch-unzeit' => [$kv([$ebm([$o => '01411 01100'])]), [$kv([$ebm([$o => '01411', "$o#2" => '01100'])]), $kv([$ebm([$o => '01413 01102'])])]],
    'ebm-heim-kennzeichen' => [$kv([$ebm([$o => '03000'])], ['heim' => true]), [$kv([$ebm([$o => '03000 99600'])], ['heim' => true]), $kv([$ebm([$o => '03000'])], ['heim' => false]), $kv([$ebm([$o => '03000'])])]],
    'ebm-video-kennzeichen' => [$kv([$ebm([$o => '03000 01450 @video'])]), [$kv([$ebm([$o => '03000 01450 88220 @video'])]), $kv([$ebm([$o => '03000 01450 @video', $n => '03230 @persoenlich'])]), $kv([$ebm([$o => '03000 01450 @video', $n => '03230'])])]],
    'ebm-video-kennzeichen-weg' => [$kv([$ebm([$o => '88220 @video', $n => '03230 @persoenlich'])]), [$kv([$ebm([$o => '88220 @video'])])]],
    'ebm-nur-telefon' => [$kv([$ebm([$o => '03230 @telefon'])]), [$kv([$ebm([$o => '01435 @telefon'])]), $kv([$ebm([$o => '03230 @telefon', $n => '03230 @video'])]), $kv([$ebm([$o => '03230 @telefon', $n => '03230'])])], [], '2026-4', '2027-01-05'],
    'ebm-brief-neben' => [$kv([$ebm([$o => '03000', $n => '01601'])]), [$kv([$ebm([$o => '03230', $n => '01601'])])]],
    'ebm-pauschale-03030' => [$kv([$ebm([$o => '03030', $n => '03000'])]), [$kv([$ebm([$o => '03030'])])]],
    'ebm-ekg-auswertung' => [$kv([$ebm([$o => '03322'])]), [$kv([$ebm([$o => '03322', $n => '03241'])])]],
    'ebm-bauchschall-zahl' => [$kv([$ebm([$o => '33042', $n => '33042', $z => '33042'])]), [$kv([$ebm([$o => '33042', $n => '33042'])])]],
    'ebm-wunde-a' => [$kv([$ebm([$o => '02310', $n => '02300'])]), [$kv([$ebm([$o => '02310', $n => '02310'])])]],
    'ebm-wunde-kontakte' => [$kv([$ebm([$o => '02310 @persoenlich', $n => '03230 @persoenlich'])]), [$kv([$ebm([$o => '02310 @persoenlich', $n => '03230 @persoenlich', $z => '03230 @persoenlich'])]), $kv([$ebm([$o => '02310 @persoenlich', $n => '03230'])])], [], '2026-4', '2027-01-05'],
    'ebm-palliativ-neben' => [$kv([$ebm([$o => '03372 03230'])]), [$kv([$ebm([$o => '03372', $n => '03230'])]), $kv([$ebm([$o => '03371 03230'])])]],
    'ebm-palliativ-zuschlag' => [$kv([$ebm([$o => '03371 03220'])]), [$kv([$ebm([$o => '03371 03230'])]), $kv([$ebm([$o => '03371', $n => '03220'])])]],
    'dmp-frage' => [$kv([$ebm([$o => '03000'], [['E11.90', 'G']]), $vq('03000')]), [$kv([$ebm([$o => '03000 99100'], [['E11.90', 'G']]), $vq('03000')]), $kv([$ebm([$o => '03000'], [['E11.90', 'G']]), $vq('03000')], ['dmp' => [['dm2', '2026-2']]]), $kv([$ebm([$o => '03000'], [['E11.90', 'V']]), $vq('03000')])]],
    'chroniker-nicht-da' => [$kv([$vq('03000 03220')]), [$kv([$vq('03000 03220'), $ebm([$o => '32025'])]), $kv([$vq('03000')])]],
    'hzv-chroniker-diagnose' => [$ein($aok, [$hzv($aok, [$o => '0003'], $G), $vq('0000', '2026-3', 'hzv', $aok, [['I10.90', 'V']])]), [$ein($aok, [$hzv($aok, [$o => '0003']), $vq('0000', '2026-3', 'hzv', $aok, $G)]), $ein($tk, [$hzv($tk, [$o => '0003'])])]],
    'hzv-gu' => [$ohne($ein($tk, [$hzv($tk, [$o => '0000'])]), '01732'), [$ein($tk, [$hzv($tk, [$o => '0000'])]), $ein($tk, [$hzv($tk, [$o => '0000'])], ['letzte' => ['01732' => ['2025-01']]]), $ein($tk, [$hzv($tk, [$o => '0000'])], ['geburt' => '1991-01-01', 'letzte' => ['01732B' => ['2025-11']]])]],
    'hzv-gu-bkk' => [$ein($bkk, [$hzv($bkk, [$o => '0000'])]), [$ein($bkk, [$hzv($bkk, [$o => '0000 1732'])])]],
    'hzv-gu-zuschlag' => [$ein($aok, [$hzv($aok, [$o => '01732'])]), [$ein($aok, [$hzv($aok, [$o => '01732 01790'])]), $ein($aok, [$hzv($aok, [$o => '01732'])], ['geburt' => '1985-01-01'])]],
    'hzv-aok-vorsorge' => [$ein($aok, [$hzv($aok, [$o => '01732', $n => '1745'])]), [$ein($aok, [$hzv($aok, [$o => '01732 01746'])])]],
    'hzv-aok-stuhltest' => [$ein($aok, [$hzv($aok, [$o => '01737'])], ['letzte' => ['01732' => ['2026-02']]]), [$ein($aok, [$hzv($aok, [$o => '01737'])], ['letzte' => ['01732' => ['2025-11']]]), $ein($aok, [$hzv($aok, [$o => '0000'])], ['letzte' => ['01732' => ['2026-02'], '01737' => ['2026-03']]])]],
    'hzv-geri' => [$ein($aok, [$hzv($aok, [$o => '0000'], [['R29.6', 'G']])], $J70), [$ein($aok, [$hzv($aok, [$o => '0000'], $G)], $J70), $ein($aok, [$hzv($aok, [$o => '0000'], [['R29.6', 'G']]), $vq('3360', '2026-1', 'hzv', $aok)], $J70), $ein($aok, [$hzv($aok, [$o => '0000'], [['R29.6', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0001'], [['R29.6', 'G']])], $J70)]],
    'hzv-geri-jung' => [$ein($aok, [$hzv($aok, [$o => '0000'], [['I69.3', 'G']])]), [$ein($aok, [$hzv($aok, [$o => '0000'], [['R29.6', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000'], [['I69.3', 'G']])])]],
    'hzv-geri-komplex' => [$ein($ek, [$hzv($ek, [$o => '0000'])], $J70 + ['dauer' => [['N39.42', 'G']]]), [$ein($ek, [$hzv($ek, [$o => '0000 3362'])], $J70 + ['dauer' => [['N39.42', 'G']]]), $ein($ek, [$hzv($ek, [$o => '0000'])], $J70)]],
    'hzv-aok-palliativ-fehlt' => [$ein($aok, [$hzv($aok, [$o => '0000 0003', $n => '35110'], [['Z51.5', 'G'], ['C78.7', 'G']])]), [$ein($aok, [$hzv($aok, [$o => '0000 0003', $n => '35110'], [['C78.7', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0001C', $n => '35110'], [['Z51.5', 'G'], ['C78.7', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000 0003'], [['Z51.5', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000 0003', $n => '35110'], [['Z51.5', 'Z']])])]],
    'hzv-aok-palliativ-lang' => [$ein($aok, [$hzv($aok, [$o => '0001'], [['Z51.5', 'G']]), ...$fuenf]), [$ein($aok, [$hzv($aok, [$o => '0001'], [['Z51.5', 'G']]), ...array_slice($fuenf, 1)])]],
    'hzv-palliativ-fehlt' => [$ein($tk, [$hzv($tk, [$o => '0000'], [['Z51.5', 'G']])]), [$ein($tk, [$hzv($tk, [$o => '0000 1'], [['Z51.5', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000'])]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '0003'], [['Z51.5', 'G']])])]],
    'hzv-aok-palliativ-wieder' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['Z51.5', 'G']]), $vq('1B', '2026-3', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['Z51.5', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0001B', $n => '35110'], [['Z51.5', 'G']]), $vq('0001B', '2026-3', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000'], [['Z51.5', 'G']]), $vq('0001B', '2026-3', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['Z51.5', 'G']]), $vq('0001B', '2025-4', 'hzv', $aok)])]],
    'hzv-aok-palliativ-kontakt' => [$ein($aok, [$hzv($aok, [$o => '0000']), $vq('0001', '2026-1', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110']), $vq('0001', '2026-3', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000'])]), $ein($tk, [$hzv($tk, [$o => '0000']), $vq('0001', '2026-3', 'hzv', $tk)])]],
    'hzv-aok-palliativ-ohne-diagnose' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], $G), $vq('0001', '2026-3', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], $G), $vq('0001', '2026-3', 'hzv', $aok)], ['dauer' => [['Z51.5', 'G']]]), $ein($aok, [$hzv($aok, [$o => '0000'], $G), $vq('0001', '2026-3', 'hzv', $aok)])]],
    'hzv-aok-palliativ-moeglich' => [$ein($aok, [$hzv($aok, [$o => '0000'])], ['dauer' => [['F03', 'G']]]), [$ein($aok, [$hzv($aok, [$o => '0000'], [['F03', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000'])], ['dauer' => [['F03', 'V']]]), $ein($aok, [$hzv($aok, [$o => '0000'])], ['dauer' => [['F03', 'G'], ['Z51.5', 'V']]]), $ein($aok, [$hzv($aok, [$o => '0000']), $vq('0001', '2026-2', 'hzv', $aok)], ['dauer' => [['F03', 'G']]]),
        $ein($aok, [$hzv($aok, [$o => '0000'])], ['dauer' => [['F00.1', 'G']]]), $ein($aok, [], ['dauer' => [['F03', 'G']]]), $ein($tk, [$hzv($tk, [$o => '0000'])], ['dauer' => [['F03', 'G']]]), $kv([$ebm([$o => '03000'])], ['dauer' => [['F03', 'G']]])]],
    'hzv-palliativ-wieder' => [$ein($tk, [$hzv($tk, [$o => '0000'], $G), $vq('0001', '2026-3', 'hzv', $tk)]), [$ein($tk, [$hzv($tk, [$o => '0000'], [['Z51.5', 'G']]), $vq('0001', '2026-3', 'hzv', $tk)]), $ein($ek, [$hzv($ek, [$o => '0000'], $G), $vq('0001', '2026-3', 'hzv', $ek)])]],
    'ebm-palliativ-wieder' => [$kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 03371')]), [$kv([$ebm([$o => '03000 03371 @persoenlich']), $vq('03000 03371')]), $kv([$ebm([$o => '03000 @telefon']), $vq('03000 03371')]), $kv([$ebm([$o => '03000 @persoenlich'])])]],
    'hzv-palliativ-diagnose' => [$ein($bkk, [$hzv($bkk, [$o => '0001'], $G)]), [$ein($bkk, [$hzv($bkk, [$o => '0001'])], ['dauer' => [['Z51.5', 'G']]]), $ein($ek, [$hzv($ek, [$o => '0001'], $G)])]],
    'hzv-geri-betreuung' => [$ein($aok, [$hzv($aok, [$o => '0000 03360', $n => '35110'])]), [$ein($aok, [$hzv($aok, [$o => '0000 03360'])]), $ein($aok, [$hzv($aok, [$o => '0000 03360', $n => '3362'])])]],
    'hzv-diabetes-frueh' => [$ein($tk, [$hzv($tk, [$o => '0000'], [['E11.90', 'G']])]), [$ein($tk, [$hzv($tk, [$o => '0000 3001'], [['E11.90', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000 3003N'], [['E11.90', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000'], [['E11.90', 'G'], ['N18.3', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000'], [['E11.90', 'G']])])]],
    'hzv-weg' => [$ein($aok, [$hzv($aok, [$o => '01410'])]), [$ein($aok, [$hzv($aok, [$o => '01410', "$o#1" => '4401'])])]],
    'hzv-aok-psycho' => [$ein($aok, [$hzv($aok, [$o => '35100', "$o#1" => '35110'])]), [$ein($aok, [$hzv($aok, [$o => '35100', $n => '35110'])]), $ein($tk, [$hzv($tk, [$o => '35100 35110'])])]],
    'hzv-aok-psycho-dreimal' => [$ein($aok, [$hzv($aok, [$o => '35110 35110 35110 35110'])]), [$ein($aok, [$hzv($aok, [$o => '35110 35110 35110'])])]],
    'hzv-bkk-psycho' => [$ein($bkk, [$hzv($bkk, [$o => '35100'])]), [$ein($bkk, [$hzv($bkk, [$o => '0000']), $vq('35100', '2026-3', 'hzv', $bkk)])]],
    'hzv-aok-palliativ' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '0001'])]), [$ein($aok, [$hzv($aok, [$o => '0000 0003'])]), $ein($aok, [$hzv($aok, [$o => '0001B'])])]],
    'goae-blutabnahme' => [$kv([$goae([$o => '3550'])]), [$kv([$goae([$o => '3550', "$o#1" => '250'])]), $kv([$goae([$o => '1'])])]],
    'goae-ultraschall' => [$kv([$goae([$o => '410'])]), [$kv([$goae([$o => '410 420'])])]],
    'goae-beratung-3' => [$kv([$goae([$o => '3 250'])]), [$kv([$goae([$o => '3 7 A EIGENE-0 WEG'])]), $kv([$goae([$o => '3', "$o#1" => '250'])])]],
    'goae-untersuchung' => [$kv([$goae([$o => '5 7'])]), [$kv([$goae([$o => '5', $n => '7'])])]],
    'goae-checkup' => [$kv([$goae([$o => '29 1'])]), [$kv([$goae([$o => '29'])])]],
    'goae-besuch' => [$kv([$goae([$o => '50 5'])]), [$kv([$goae([$o => '50 7'])])]],
    'goae-weg' => [$kv([$goae([$o => '50'])]), [$kv([$goae([$o => '50 weg'])])]],
    'goae-lufu' => [$kv([$goae([$o => '605'])]), [$kv([$goae([$o => '605 605A'])])]],
    'goae-kind' => [$kv([$goae([$o => '6'])], ['geburt' => '2022-10-06']), [$kv([$goae([$o => '6'])], ['geburt' => '2022-10-05']), $kv([$goae([$o => '6 K1'])], ['geburt' => '2024-01-01']), $kv([$goae([$o => '6'])], ['geburt' => ''])]],
    // ---- Notfalldaten, ePA, Chroniker und Pauschalen
    'hzv-partner-kv' => [$ein($aok, [$ebm([$o => '03000 03220'])]), [$ein($aok, [$ebm([$o => '01745'])]), $kv([$ebm([$o => '03000'])])]],
    'ebm-epa-weitere' => [$kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 01648')]), [$kv([$ebm([$o => '03000 @persoenlich'])]), $kv([$ebm([$o => '03000 01647 @persoenlich']), $vq('01648')])]],
    'ebm-epa-doppelt' => [$kv([$ebm([$o => '01647', $n => '01648'])]), [$kv([$ebm([$o => '01647'])])]],
    'ebm-epa-erst-einmalig' => [$kv([$ebm([$o => '01648']), $vq('01648')]), [$kv([$ebm([$o => '01648'])]), $kv([$ebm([$o => '01647']), $vq('01648')])]],
    'ebm-epa-01431-neben' => [$kv([$ebm([$o => '01431', $n => '03000'])]), [$kv([$ebm([$o => '01431'])])]],
    'ebm-epa-01431-tag' => [$kv([$ebm([$o => '01431 01431'])]), [$kv([$ebm([$o => '01431', $n => '01431'])])]],
    'hzv-epa-bahn-weitere' => [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '0000']), $vq('1641', '2026-3', 'hzv', 'BKK_BAHN_HZV')]), [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '0000'])]), $ein($tk, [$hzv($tk, [$o => '0000']), $vq('1641', '2026-3', 'hzv', $tk)])]],
    'hzv-epa-bahn-einmalig' => [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '1640'])], ['letzte' => ['1640' => ['2026-10', '2025-02']]]), [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '1640'])], ['letzte' => ['1640' => ['2026-10']]])]],
    'hzv-epa-bahn-quartal' => [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '1641', $n => '1641'])]), [$ein('BKK_BAHN_HZV', [$hzv('BKK_BAHN_HZV', [$o => '1641'])])]],
    'ebm-nfd-doppelt' => [$kv([$ebm([$o => '01640', $n => '01643'])]), [$kv([$ebm([$o => '01640'])])]],
    'ebm-nfd-01640-jahr' => [$kv([$ebm([$o => '01640']), $vq('01640')]), [$kv([$ebm([$o => '01640']), $vq('01640', '2025-4')])]],
    'ebm-nfd-01643-jahr' => [$kv([$ebm([$o => '01643']), $vq('01643')]), [$kv([$ebm([$o => '01643']), $vq('01640')])]],
    'ebm-nfd-nach-loeschen' => [$kv([$ebm([$o => '01640']), $vq('01642')]), [$kv([$ebm([$o => '01640'])])]],
    'ebm-nfd-persoenlich' => [$kv([$ebm([$o => '01640 @telefon'])]), [$kv([$ebm([$o => '01640 @persoenlich'])]), $kv([$ebm([$o => '01640'])])]],
    'ebm-zuschlag-ohne-pauschale' => [$kv([$ebm([$o => '01640'])]), [$kv([$ebm([$o => '01640 03000'])]), $kv([$ebm([$o => '01640']), $vq('03100')]), $ein($aok, [$ebm([$o => '01640'])])]],
    'ebm-plan-jahr' => [$kv([$ebm([$o => '01630']), $vq('01630', '2026-1')]), [$kv([$ebm([$o => '01630']), $vq('01630', '2025-4')])]],
    'ebm-plan-geriatrie' => [$kv([$ebm([$o => '03362']), $vq('01630')]), [$kv([$ebm([$o => '03362'])])]],
    'ebm-chroniker-neu' => [$kv([$ebm([$o => '03000 @persoenlich'], [['E11.90', 'G']]), $vq('03000', '2026-3', 'ebm', '', [['E11.90', 'G']]), $vq('03000', '2026-2', 'ebm', '', [['E11.90', 'G']])]), [$kv([$ebm([$o => '03000 @persoenlich'], [['E11.90', 'G']]), $vq('03000', '2026-3', 'ebm', '', [['E11.90', 'G']])]), $kv([$ebm([$o => '03000 @persoenlich'], [['E11.90', 'G']]), $vq('03000 03220', '2026-3', 'ebm', '', [['E11.90', 'G']]), $vq('03000', '2026-2', 'ebm', '', [['E11.90', 'G']])])]],
    'ebm-chroniker-persoenlich' => [$kv([$ebm([$o => '03220 @telefon'])]), [$kv([$ebm([$o => '03220 @persoenlich'])]), $kv([$ebm([$o => '03220'])])]],
    'ebm-chroniker-zwei-fehlen' => [$kv([$ebm([$o => '03220 03221 @persoenlich'])]), [$kv([$ebm([$o => '03220 @persoenlich', $n => '03221 @persoenlich'])]), $kv([$ebm([$o => '03220 03221'])])], [], '2026-4', '2027-01-05'],
    'ebm-chroniker-ohne-erste' => [$kv([$ebm([$o => '03221'])]), [$kv([$ebm([$o => '03220', $n => '03221'])])]],
    'ebm-chroniker-neben' => [$kv([$ebm([$o => '03220', $n => '35150'])]), [$kv([$ebm([$o => '03220', $n => '35110'])])]],
    'ebm-chroniker-neben-kontakt' => [$kv([$ebm([$o => '03220 37800'])]), [$kv([$ebm([$o => '03220', $n => '37800'])])]],
    'hzv-chroniker-neu-aok' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '32025 35110'], [['E11.90', 'G']]), $vq('0000', '2026-3', 'hzv', $aok, [['E11.90', 'G']]), $vq('0000', '2026-2', 'hzv', $aok, [['E11.90', 'G']])]), [$ein($aok, [$hzv($aok, [$o => '0000'], [['E11.90', 'G']]), $vq('0000', '2026-3', 'hzv', $aok, [['E11.90', 'G']]), $vq('0000', '2026-2', 'hzv', $aok, [['E11.90', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['E11.90', 'G']])])]],
    'hzv-chroniker-neu' => [$ein($ek, [$hzv($ek, [$o => '0000'], [['J44.80', 'G']]), $vq('0000', '2026-3', 'hzv', $ek, [['J44.80', 'G']]), $vq('0000', '2026-2', 'hzv', $ek, [['J44.80', 'G']])]), [$ein($ek, [$hzv($ek, [$o => '0000 0003'], [['J44.80', 'G']]), $vq('0000', '2026-3', 'hzv', $ek, [['J44.80', 'G']]), $vq('0000', '2026-2', 'hzv', $ek, [['J44.80', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000'], [['J44.80', 'G']])])]],
    'hzv-chroniker-aok-kontakte' => [$ein($aok, [$hzv($aok, [$o => '0000 0003'])]), [$ein($aok, [$hzv($aok, [$o => '0000 0003', $n => '35110'])])], [], '2026-4', '2027-01-05'],
    'ebm-pauschale-doppelt' => [$kv([$ebm([$o => '03004', $n => '03004'])]), [$kv([$ebm([$o => '03004'])])]],
    'ebm-telefon-doppelt' => [$kv([$ebm([$o => '01435', $n => '01435'])]), [$kv([$ebm([$o => '01435'])]), $kv([$ebm([$o => '01435', $n => '01435'])], ['geburt' => '2020-01-01'])]],
    'ebm-telefon-neben-pauschale' => [$kv([$ebm([$o => '01435', $n => '03000'])]), [$kv([$ebm([$o => '01435'])])]],
    'ebm-telefon-01438' => [$kv([$ebm([$o => '01435', $n => '01438'])]), [$kv([$ebm([$o => '01438'])])]],
    'hzv-partner-vertretung' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '0004'])]), [$ein($aok, [$hzv($aok, [$o => '0000'])])]],
    'chroniker-kontakt-drei' => [$kv([$vq('03000 03220'), $vq('03000 03220', '2026-2')]), [$kv([$vq('03000 03220')]), $kv([$vq('03000 03220'), $vq('03000 03220', '2026-2'), $ebm([$o => '32025'])]), $kv([$vq('03100'), $vq('03000 03220', '2026-2')])]],
    'chroniker-kontakt-persoenlich' => [$kv([$ebm([$o => '01435 @telefon']), $vq('03000 03220'), $vq('03000 03220', '2026-2')]), [$kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220'), $vq('03000 03220', '2026-2')]), $kv([$ebm([$o => '01435 @telefon']), $vq('03000 03220')])]],
    'chroniker-kontakt-aok' => [$ein($aok, [$hzv($aok, [$o => '0000']), $vq('0003', '2026-3', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110']), $vq('0003', '2026-3', 'hzv', $aok)]), $ein($tk, [$hzv($tk, [$o => '0000']), $vq('0003', '2026-3', 'hzv', $tk)])]],
    // ---- Impfungen: Der Buchstabe ist die Dosis. Eine Serie beginnt nur mit einer Ziffer aus den Fällen
    'impf-zoster-zweite' => [$impf([$vq('89128A')]), [$impf([$vq('89128A'), $ebm([$o => '89128B'])]), $impf([$vq('89128B')]), $impf([$ebm([$z => '89128A'])]), $impf([$vq('89128A', '2026-1')], ['letzte' => ['89128A' => ['2026-06', '2026-01'], '89128B' => ['2026-06', '2026-01']]]), $impf([], ['letzte' => ['89128A' => ['2026-07'], '89128B' => ['2026-07']]])]],
    'impf-hpv-weiter' => [$impf([$vq('89110A', '2026-1')], ['geburt' => '2014-03-01']), [$impf([$vq('89110A', '2026-1'), $vq('89110B')], ['geburt' => '2014-03-01']), $impf([$vq('89110A', '2026-1')], ['geburt' => '2008-03-01']), $impf([$ebm([$o => '89110A'])], ['geburt' => '2014-03-01'])]],
    'impf-mmr-zweite' => [$impf([$vq('89301A', '2026-2')], ['geburt' => '2025-03-01']), [$impf([$vq('89301A', '2026-2'), $vq('89401B')], ['geburt' => '2025-03-01']), $impf([$vq('89301A')], ['geburt' => '2025-10-01']), $impf([$vq('89301A')], ['geburt' => ''])]],
    'impf-mit-60-zoster' => [$impf([$ebm([$o => '03000'])]), [$kv([$ebm([$o => '03000'])]), $impf([$ebm([$o => '32025'])]), $impf([$ebm([$o => '03000'])], ['geburt' => '1964-01-01']), $impf([$ebm([$o => '03000']), $vq('89129A', '2026-2', 'hzv', $aok)])]],
    'impf-mit-60-pneumo' => [$impf([$ebm([$o => '03000'])]), [$kv([$ebm([$o => '03000'])]), $impf([$ebm([$o => '03000 89120V'])])]],
    'impf-mit-75-rsv' => [$impf([$ebm([$o => '03000'])], ['geburt' => '1951-06-01']), [$impf([$ebm([$o => '03000'])], ['geburt' => '1950-06-01']), $impf([$ebm([$o => '03000'])], ['geburt' => '1951-06-01', 'letzte' => ['89137' => ['2024-09']]])]],
    'impf-hpv-17' => [$impf([$ebm([$o => '03000'])], ['geburt' => '2009-06-01']), [$impf([$ebm([$o => '03000'])], ['geburt' => '2009-06-01', 'letzte' => ['89110A' => ['2022-01']]]), $impf([$ebm([$o => '03000'])], ['geburt' => '2010-06-01'])]],
    'impf-zusatz-doppelt' => [$impf([$ebm([$o => '89128A']), $vq('89128a', '2026-2')]), [$impf([$ebm([$o => '89128B']), $vq('89128A', '2026-2')]), $impf([$ebm([$o => '89128A'])], ['letzte' => ['89128A' => ['2026-10', '2026-05'], '89128B' => ['2026-10', '2026-05']]])]],
    'impf-alter-standard' => [$impf([$ebm([$o => '89119'])], ['geburt' => '1970-01-01']), [$impf([$ebm([$o => '89119'])]), $impf([$ebm([$o => '89120'])], ['geburt' => '1970-01-01'])]],
    'impf-alter-standard-2' => [$impf([$ebm([$o => '89128A'])], ['geburt' => '1970-01-01']), [$impf([$ebm([$o => '89129A'])], ['geburt' => '1970-01-01']), $impf([$ebm([$o => '89111'])])]],
    'impf-alter-ueber' => [$impf([$ebm([$o => '89110A'])], ['geburt' => '2000-01-01']), [$impf([$ebm([$o => '89110A'])], ['geburt' => '2010-01-01']), $impf([$ebm([$o => '89110B'])], ['geburt' => '2000-01-01']), $impf([$ebm([$o => '89110A'])], ['geburt' => ''])]],
    'impf-rsv-doppelt' => [$impf([$ebm([$o => '89137']), $vq('89138', '2025-4')]), [$impf([$ebm([$o => '89137'])])]],
    'impf-grippe-doppelt' => [$impf([$ebm([$o => '89111', $n => '89112'])]), [$impf([$ebm([$o => '89111']), $vq('89111', '2026-1')]), $impf([$ebm([$o => '89111', $n => '89112'])], ['geburt' => '2020-01-01'])]],
    'impf-vierfach' => [$impf([$ebm([$o => '89400'])]), [$impf([$ebm([$o => '89400K'])], ['geburt' => '2015-01-01'])]],
    'impf-vierfach-vorschule' => [$impf([$ebm([$o => '89400K'])], ['geburt' => '2021-01-01']), [$impf([$ebm([$o => '89400K'])], ['geburt' => '2015-01-01'])]],
    'impf-covid-xfg' => [$impf([$ebm([$n => '88355R'])]), [$impf([$ebm([$n => '88349R'])]), $impf([$ebm([$n => '88355R'])], ['geburt' => '2020-01-01'])]],
    'impf-covid-kind-okt' => [$impf([$ebm(['2026-10-20' => '88355A'])], ['geburt' => '2020-01-01']), [$impf([$ebm(['2026-10-28' => '88355A'])], ['geburt' => '2020-01-01']), $impf([$ebm(['2026-10-20' => '88355A'])])]],
    'impf-bereitschaft' => [$impf([$ebm([$o => $paket['gruppen']['notfallpauschale'][0] . ' 89111'])]), [$impf([$ebm([$o => $paket['gruppen']['notfallpauschale'][0], $n => '89111'])])]],
    'impf-hzv-beruf' => [$ein($aok, [$hzv($aok, [$o => '89102V'])]), [$ein($aok, [$ebm([$o => '89102V'])]), $ein($aok, [$hzv($aok, [$o => '89102A'])])]],
    'impf-hzv-covid' => [$ein($aok, [$hzv($aok, [$o => '88349R'])]), [$ein($aok, [$ebm([$o => '88349R'])])]],
    'impf-hzv-ueber-kv' => [$ein($aok, [$ebm([$o => '89111'])]), [$ein($aok, [$hzv($aok, [$o => '89111'])]), $kv([$ebm([$o => '89111'])])]],
    'impf-rsv-beratung-weg' => [$impf([$ebm([$o => '01943'])]), [$impf([$ebm([$o => '01942'])])]],
];
$an = array_keys(array_filter($regel, static fn(array $r): bool => $r['an']));
check(array_diff($an, array_keys($faelle)) === [] && array_diff(array_keys($faelle), $an) === [], 'jede eingeschaltete Regel hat Fälle: ' . json_encode([array_values(array_diff($an, array_keys($faelle))), array_values(array_diff(array_keys($faelle), $an))]));
foreach ($faelle as $k => $f) {
    [$ja, $nein] = $f; $rest = array_slice($f, 2);
    check($da($k, $ja, ...$rest), "$k schlägt an; statt dessen: " . json_encode(array_column($pruefe($ja, ...$rest), 'kennung')) . ' Lage: ' . (new H($paket, EINST, $rest[1] ?? '2026-4', $rest[2] ?? '2026-12-20'))->lage()[$k]);
    foreach ($nein as $i => $p) check(!$da($k, $p, ...$rest), "$k bleibt still (Fall " . ($i + 1) . ')');
    // Ohne die Angaben, die eine Regel braucht, ist sie still – auch bei dem Fall, der sonst anschlägt
    foreach (array_diff($regel[$k]['braucht'] ?? [], ['weg']) as $b) {      // über welchen Weg eine Ziffer lief, steht an jedem Fall
        $p = $ja; $e = EINST;
        match ($b) { 'einschreibung' => $p = ['hzv' => null] + $p, 'heim' => $p = ['heim' => null] + $p, 'kasse' => $p = ['kasse_hzv' => null] + $p, 'diagnosen' => $e['icd'] = [], 'qualifikation' => $e['qualifikationen'] = [], 'dmp', 'goae_blut', 'goae_weg' => $e['gruppen'][$b] = [],
            'kontaktart' => array_walk($p['faelle'], static function (array &$x): void { foreach ($x['l'] as &$l) unset($l[3]); }) };
        check(!$da($k, $p, $e, ...array_slice($rest, 1)), "$k ohne $b: still");
    }
}

// ---- Texte: immer eine Frage, höchstens zwei kurze Sätze, keine Aufforderung, amtliche Quelle
foreach ($regel as $k => $r) {
    $teile = preg_split('/(?<=[.?!])\s+(?=[A-ZÄÖÜ0-9])/u', preg_replace('/(\bNr\.) |(\d\.) (?=Januar|Oktober|September|Geburtstag)/u', '$1$2', $r['frage']));
    check(str_contains($r['frage'], '?') && count($teile) <= 2 && mb_strlen($r['frage']) <= 150, "$k: Frage in höchstens zwei Sätzen");
    check(!preg_match('/\bbitte (eintragen|entfernen|ergänzen|abrechnen)|\b(du|dein|dich)\b|vergessen|optimier|mehr Geld|€/iu', $r['frage'] . ' ' . $r['warum']), "$k: keine Aufforderung");
    check(preg_match('/EBM|KVB|KBV|GOÄ|HZV|Anlagen? 3|Keine Abrechnungsregel/u', $r['quelle']) === 1, "$k: Quelle");
    check(!$r['an'] || $r['sicher'] === 'belegt', "$k: nur Belegtes ist eingeschaltet"); check(!$r['an'] || mb_strlen($r['frage']) <= 84, "$k: passt in eine Zeile");
    check(!array_intersect($r['um'] ?? [], $paket['nie']), "$k fragt nie nach dem, was die KVB selbst zusetzt");
}
check(count($regel) === 165 && count($an) === 147, 'Zahl der Regeln: ' . count($regel) . ', ' . count($an));

// ---- Paket: weit zurück liegende Ziffern, Diagnosen für die Vorgaben, Prüfung
$fehlt = array_filter(H::weitZurueck($paket), static fn(string $z): bool => !H::gedeckt($paket['letzte'], $z, 'ebm') || !H::gedeckt($paket['letzte'], $z, 'hzv'));
check($fehlt === [] && count($paket['letzte']) <= 40, 'was weiter zurück als fünf Quartale gebraucht wird, steht in „letzte“: ' . json_encode($fehlt));
$icd = H::diagnoseAnfaenge($paket);
check(in_array('F17', $icd, true) && in_array('E11', $icd, true) && !in_array('F10', $icd, true) && count($icd) <= 300, 'F17 bleibt erlaubt, der Rest der Suchtdiagnosen nicht');
$eng = ['icd' => $icd] + EINST;
check($da('dmp-frage', $faelle['dmp-frage'][0], $eng) && $da('ebm-lunge', $faelle['ebm-lunge'][0], $eng) && $da('ebm-geri-alter', $faelle['ebm-geri-alter'][0], $eng), 'die Vorgaben genügen den Regeln');
check(!$da('ebm-geri-alter', $faelle['ebm-geri-alter'][0], ['icd' => ['E11']]), 'nach dieser Diagnose wurde nicht gefragt: still');
$p = $kv([$ebm([$o => '03220'])]); $p2 = $p; $p2['faelle'][0]['gesichert'] = false;
check(!$da('ebm-chroniker-diagnose', $p, $eng) && $da('ebm-chroniker-diagnose', $p2, $eng), '„keine gesicherte Diagnose“ nur mit ausdrücklicher Angabe, wenn nicht alle Diagnosen mitkommen');
$k2 = $paket; $k2['regeln'][0]['wenn']['hat_nich'] = ['03000']; check(H::pruefen($k2) !== [], 'unbekannte Bedingung wird abgelehnt');
foreach ([['um', ['03040']], ['ab', '2026'], ['frage', ''], ['unter', ['gibt-es-nicht']], ['art', 'x']] as [$a, $b]) { $k2 = $paket; $k2['regeln'][0][$a] = $b; check(H::pruefen($k2) !== [], "$a falsch: beanstandet"); }

// ---- Grenzfälle
// Quartalswechsel: 31.12. und 1.1. gehören zu verschiedenen Quartalen
$p = $kv([$ebm(['2026-12-31' => '03000 03322']), $ebm(['2027-01-02' => '03241'], [], [], '2027-1')]);
check($da('ebm-ekg-auswertung', $p, [], '2026-4', '2027-01-03') && !$da('ebm-ekg-auswertung', $p, [], '2027-1', '2027-01-03'), 'Quartalswechsel');
$p = $kv([$ebm(['2027-01-02' => '03000'], [], [], '2027-1'), $ebm([$z => '03100'])]);
check($da('ebm-versorgung-folge', $p, [], '2027-1', '2027-01-10') && !$da('ebm-versorgung-neben', $p, [], '2027-1', '2027-01-10'), 'Vorquartal über den Jahreswechsel');
$p = $ohne($kv([$ebm(['2027-01-02' => '03000'], [], [], '2027-1')], ['geschlecht' => 'm']), '01731'); $p['letzte']['01731'] = ['2026-12'];
check($da('ebm-mann-45', $p, [], '2027-1', '2027-01-10') && !$da('ebm-mann-45', ['faelle' => [$ebm([$z => '03000'])]] + $p), 'neues Kalenderjahr');
// Alter am Stichtag: vollendet am Geburtstag, am 29. Februar Geborene am 1. März
foreach ([['1991-10-05', false], ['1991-10-06', true], ['1991-10-04', false]] as [$g, $soll]) check($da('ebm-alter-vorsorge', $kv([$ebm([$o => '01745'])], ['geburt' => $g])) === $soll, "35 Jahre am Tag der Leistung ($g)");
$p = $kv([$ebm(['2027-02-28' => '01745'], [], [], '2027-1')], ['geburt' => '1992-02-29']);
check($da('ebm-alter-vorsorge', $p, [], '2027-1', '2027-03-31'), '29. Februar: am 28. noch 34');
$p['faelle'][0]['l'][0][0] = '2027-03-01'; check(!$da('ebm-alter-vorsorge', $p, [], '2027-1', '2027-03-31'), '29. Februar: am 1. März 35');
$p = $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1991-12-31']), '01732');
check(!$da('ebm-gu-35', $p) && $da('ebm-gu-18', $p) && $da('ebm-gu-35', $p, [], '2026-4', '2026-12-31') && $da('ebm-gu-35', $p, [], '2026-4', '2027-02-01'), 'Alter heute, nach dem Quartal am letzten Tag des Quartals');
// HZV ohne führende Nullen, aber nur innerhalb der HZV
foreach (['0003', '3', '003'] as $x) check(!$da('hzv-chroniker-fehlt', $ein($tk, [$hzv($tk, [$o => "0000 $x"]), $vq('3', '2026-2', 'hzv', $tk)])) && $da('hzv-chroniker-fehlt', $ein($tk, [$hzv($tk, [$o => '0']), $vq($x, '2026-2', 'hzv', $tk)])), "HZV: $x = 0003");
check(!$da('ebm-besuch-doppelt', $kv([$ebm([$o => '1410 01413'])])), 'EBM: 1410 ist nicht 01410');
check($da('ebm-gespraech-psycho', $kv([$ebm([$o => '03230V 35110'])])) && !$da('ebm-chroniker-fehlt', $kv([$ebm([$o => '03000 03220H @persoenlich']), $vq('03000 03220'), $vq('03000 03220', '2026-2')])), 'EBM: Buchstabe am Ende (Video, Heim) zählt wie ohne');
// Zwei Kontakte am Tag: ein Tag, und Ausschlüsse nur innerhalb derselben Erfassung
$h = $pruefe($kv([$ebm([$o => '03230 35110', "$o#1" => '01410', $n => '35100 03230'])]))[0];
check($h['kennung'] === 'ebm-gespraech-psycho' && $h['daten'] === [[$o, '03230'], [$o, '35110'], [$n, '03230'], [$n, '35100']] && $h['ziffern'] === ['03230', '35110', '35100'], 'eine Regel an mehreren Tagen ist ein Hinweis mit allen Tagen: ' . json_encode($h));
// Ziffer entfällt ab 1/2027: vorher kein Hinweis
check(!$da('ebm-gestrichen-2027', $kv([$ebm([$z => '01647'])]), [], '2026-4', '2027-01-10') && $da('ebm-gestrichen-2027', $kv([$ebm(['2027-01-04' => '01431'], [], [], '2027-1')]), [], '2027-1', '2027-01-10'), 'entfallene Ziffer erst ab 1/2027');
// Nicht geprüfte Quartale: still statt geraten
$lage = (new H($paket, EINST, '2027-1', '2027-01-10'))->lage(); $spaeter = (new H($paket, EINST, '2027-2', '2027-04-10'))->lage();
check($lage['hzv-gu'] === '' && $spaeter['hzv-gu'] === 'für dieses Quartal noch nicht geprüft' && $lage['ebm-gu-35'] === '' && $lage['goae-lufu'] === '' && (new H($paket, EINST, '2026-3', '2026-09-30'))->lage()['ebm-gu-35'] === 'gilt in diesem Quartal nicht', 'Geltung je Quartal');
check(!in_array('', (new H($paket, EINST, '2027-2', '2027-04-10'))->lage(), true), 'nach dem letzten geprüften Quartal arbeitet keine Regel');
// Wie weit reichen die Zahlen?
$p = $ohne($kv([$ebm([$o => '03000'])]), '01732', '01740');
check(!$da('ebm-gu-35', $p, ['seit' => '2024-06']) && $da('ebm-gu-35', $p, ['seit' => '2023-12']) && !$da('ebm-darm-beratung', $p, ['seit' => '2023-01']) && !$da('ebm-gu-35', ['letzte' => null] + $p), '„seit drei Jahren“ nur, wenn die Zahlen so weit reichen');
check(!$da('ebm-chroniker-kontakte', $faelle['ebm-chroniker-kontakte'][0], ['ab_quartal' => '2026-2']) && !$da('ebm-geri-ohne-assessment', $kv([$ebm([$o => '03362'])]), ['ab_quartal' => null]), 'Vorquartale fehlen: still');
// KV und HZV nie gemischt; unbekannte Einschreibung mit HZV-Ziffer gilt als eingeschrieben
$p = $ein($aok, [$ebm([$o => '03230 35110 03322']), $hzv($aok, [$o => '0000'])]);
check(!array_filter(array_column($pruefe($p), 'kennung'), static fn(string $k): bool => str_starts_with($k, 'ebm-')), 'eingeschrieben: kein EBM-Hinweis');
$p['hzv'] = null; check($pruefe($p) === [], 'Einschreibung unbekannt, aber HZV-Ziffer: weder EBM noch HZV');
check($da('hzv-geri', $ein($aok, [$hzv($aok, [$o => '0000'])], ['geburt' => '1950-01-01', 'dauer' => [['R54', 'G']], 'hzv' => [[$aok, 'aktiv', '2026-4']]])) && !$da('hzv-geri', $ein($aok, [$hzv($aok, [$o => '0000'])], ['geburt' => '1950-01-01', 'dauer' => [['R54', 'G']], 'hzv' => [[$aok, 'aktiv', '2027-1']]])), 'Einschreibung gilt ab ihrem Quartal');
// Stand der Teilnahme: nur „aktiv“ trägt Fragen nach Ziffern; früher Bestätigte stehen nur unter „noch nicht da“, Vertretung ist keine eigene Einschreibung
$kommt = $hzv($tk, [$o => '0000 @persoenlich']); $vor = $vq('0000 0003', '2026-3', 'hzv', $tk); $mit = static fn(string $s, array $f): array => $kv($f, ['hzv' => [[$tk, $s, '2026-3']]]);
check($da('hzv-chroniker-fehlt', $mit('aktiv', [$kommt, $vor])) && !$da('hzv-chroniker-fehlt', $mit('bestaetigt', [$kommt, $vor])) && !$da('hzv-chroniker-fehlt', $mit('vertretung', [$kommt, $vor])), 'Fragen nach Ziffern nur bei sicherer Teilnahme');
$l = $pruefe($mit('bestaetigt', [$vq('0000', '2026-3', 'hzv', $tk)]));
check(array_column($l, 'kennung') === ['hzv-nicht-da'] && str_contains($l[0]['warum'], '3. Quartal 2026') && !$da('hzv-nicht-da', $mit('vertretung', [])), '„noch nicht da“ auch bei früher Bestätigten, mit dem Quartal');
foreach (['bestaetigt', 'vertretung'] as $s) check(!array_filter(array_column($pruefe($mit($s, [$ebm([$o => '03230 35110 03322'])])), 'kennung'), static fn(string $k): bool => str_starts_with($k, 'ebm-')), "$s: kein EBM-Hinweis");
// Uhrzeit unbekannt: „nicht nebeneinander“ bleibt still; ein Termin allein ist kein persönlicher Kontakt
check($da('ebm-gespraech-psycho', $kv([$ebm([$o => '03230 35110'])])) && !$da('ebm-gespraech-psycho', $kv([$ebm(["$o#-1" => '03230 35110'])])), 'ohne Uhrzeit kein Ausschluss im selben Kontakt');
check(!$da('ebm-pauschale-fehlt', $kv([$ebm([$o => '03230 @termin'])])) && $da('ebm-pauschale-fehlt', $kv([$ebm([$o => '03230 @persoenlich'])])), 'Termin ist nicht sicher persönlich');
// „statt“: nur was in diesem Quartal dasteht und nur bei den Verträgen, bei denen die Ziffer an dessen Stelle tritt
$statt = static fn(string $v, string $z, array $mehr = []): mixed => array_column($pruefe($ein($v, [$hzv($v, [$o => $z, $n => '35110'], [['Z51.5', 'G']]), ...$mehr])), 'statt', 'kennung');
check($statt($aok, '0000 0003', [$vq('0002', '2026-3', 'hzv', $aok)]) === ['hzv-aok-palliativ-fehlt' => ['0000', '0003']] && $statt($bkk, '0000') === ['hzv-palliativ-fehlt' => ['0000']] && $statt($tk, '0000 0003') === [], 'an wessen Stelle: ' . json_encode([$statt($aok, '0000 0003'), $statt($bkk, '0000'), $statt($tk, '0000 0003')]));
// Zusammenfassen und Reihenfolge
$l = array_column($pruefe($ein($aok, [$vq('0000 0003', '2026-3', 'hzv', $aok)])), 'kennung');
check(in_array('chroniker-nicht-da', $l, true) && !in_array('hzv-nicht-da', $l, true), 'zweimal „noch nicht da“ wird ein Hinweis');
$l = array_column($pruefe($kv([$ebm([$o => '03100 03000']), $vq('03100')])), 'kennung');
check(in_array('ebm-versorgung-folge', $l, true) && !in_array('ebm-versorgung-neben', $l, true), 'der weitere Ausschluss deckt den engeren ab');
$l = array_column($pruefe($ohne($kv([$ebm([$o => '03322 03230 35110'])]), '01732')), 'wichtigkeit'); $s = $l; sort($s);
check(count($l) >= 3 && $l === $s && $l[0] === 1, 'Wichtiges zuerst');
foreach ($pruefe($faelle['ebm-gu-35'][0]) as $h) check(array_keys($h) === ['kennung', 'art', 'bereich', 'wichtigkeit', 'frage', 'ziffern', 'daten', 'grund', 'warum', 'quelle'] && !str_contains(json_encode($h), '1966'), 'Felder des Hinweises, ohne Angaben zur Person');
check($pruefe($kv([$ebm([$o => '03322'])]), ['aus' => ['ebm-ekg-auswertung']]) === [] && $pruefe(['nr' => '1', 'faelle' => []]) === [] && array_column($pruefe($kv([$ebm([$o => '03322'])]), ['qualifikationen' => ['haut']]), 'kennung') === ['qualifikation-fehlt'], 'ausgeschaltet, leer, ohne Genehmigung');

// ---- Palliativ und Geriatrie: Es werden nur Ziffern genannt, zu denen eine gesicherte Diagnose dasteht, und der Grund steht dabei
$z51 = static fn(array $d): array => array_column($pruefe($ein($aok, [$hzv($aok, [$o => '0000 0003', $n => '35110'], [['Z51.5', 'G'], ...$d])])), null, 'kennung')['hzv-aok-palliativ-fehlt'];
check($z51([])['ziffern'] === ['0001'] && $z51([['C79.81', 'G'], ['J44.80', 'G'], ['R64', 'V']])['ziffern'] === ['0001', '0001B', '0001C'], '0001A bis 0001F nur zur gesicherten Grundkrankheit');
check($z51([['F00.1', 'G']])['ziffern'] === ['0001'] && $z51([['F00.1', 'G'], ['G30.1', 'G']])['ziffern'] === ['0001', '0001E'], '0001E nur mit beiden Diagnosen');
check($z51([['C78.7', 'G']])['grund'] === 'gesichert: Metastasen (C78.7), Palliativbehandlung (Z51.5)' && $z51([])['daten'] === [[$o, '0000'], [$o, '0003']], 'Grund und die Pauschalen, die jetzt dastehen: ' . json_encode($z51([['C78.7', 'G']])));
check($da('hzv-aok-palliativ-fehlt', $faelle['hzv-aok-palliativ-fehlt'][0], $eng) && $da('hzv-geri-jung', $faelle['hzv-geri-jung'][0], $eng) && $da('hzv-geri-komplex', $faelle['hzv-geri-komplex'][0], $eng), 'die Vorgaben genügen auch dafür');
check(array_column($pruefe($faelle['ebm-geri-assessment'][0]), 'grund', 'kennung')['ebm-geri-assessment'] === '76 Jahre, gesichert: Demenz (F01.1)', 'Alter und Diagnose in der Zeile');

// ---- Palliativ, weiterhin oder noch nicht: eine Frage je Patient, die zuletzt abgerechnete Ziffer, nie Z51.5 als Vorschlag
$pal = static fn(array $p): array => array_values(array_filter($pruefe($p), static fn(array $h): bool => str_contains($h['kennung'], 'palliativ')));
foreach (['wieder', 'kontakt', 'ohne-diagnose', 'moeglich'] as $x) check(array_column($pal($faelle["hzv-aok-palliativ-$x"][0]), 'kennung') === ["hzv-aok-palliativ-$x"], "eine Frage je Patient: $x"); check(array_column($pal($faelle['ebm-palliativ-wieder'][0]), 'kennung') === ['ebm-palliativ-wieder'], 'KV: eine Frage');
$h = $pal($faelle['hzv-aok-palliativ-wieder'][0])[0]; check($h['ziffern'] === ['0001B'] && str_starts_with($h['grund'], 'zuletzt 0001B im 3. Quartal 2026') && str_contains($h['warum'], 'Zur 0001B steht zurzeit keine passende Grundkrankheit'), 'dieselbe Ziffer wie zuletzt, und dass die Diagnose dazu fehlt: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$h = $pal($faelle['hzv-aok-palliativ-kontakt'][0])[0]; check($h['ziffern'] === ['0001'] && $h['grund'] === 'zuletzt 0001 im 1. Quartal 2026 · noch 1 Kontakt nötig', $h['grund']);
$h = $pal($faelle['hzv-aok-palliativ-moeglich'][0])[0]; check($h['ziffern'] === ['0001B'] && $h['grund'] === 'gesichert: Demenz (F03)' && str_contains($h['warum'], 'Das entscheidet nur der Arzt.'), 'Ziffer zur Grundkrankheit, Grund mit Code: ' . $h['grund']);

// ---- Abgleich mit den Besuchsregeln der Basis (core/ziffern): Was dort nicht zusammen geht, wird auch hier beanstandet, und umgekehrt
$basis = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/core/ziffern/2027-01-01.json'), true);
check(is_array($basis['regeln'] ?? null), 'Regeln der Basis gelesen');
$besuch = ['ebm' => ['01410', '01411', '01412', '01413', '01415', '01418'], 'goae' => ['50']]; $dort = [];
foreach ($basis['regeln'] as $r) foreach ((array)$r['system'] as $s) if (isset($besuch[$s])) foreach (['nicht', 'nicht_tag'] as $k) foreach ($r[$k] ?? [] as $x) {
    $paar = [$r['ziffer'], $x]; sort($paar, SORT_STRING);
    if (array_intersect($paar, $besuch[$s])) $dort[$s][implode('+', $paar)] = $paar;
}
// Bewusst nicht hier: Zonen werden nicht geliefert, 01416 (Begleitung) und 51 (nur nach 50 an einem anderen Patienten) sind keine Fälle für diese Liste, 03373/37306 stehen ohnehin nur beim Besuch
$ausnahmen = ['01413+Z1', '01413+Z2', '01413+Z3', '01413+99039', '01416+01418', '01418+03373', '50+51'];
$beanstandet = static fn(string $s, array $paar): bool => (bool)array_filter($pruefe($kv([$s === 'ebm' ? $ebm([$o => implode(' ', $paar)]) : $goae([$o => implode(' ', $paar)])])), static fn(array $h): bool => $h['wichtigkeit'] < 3 && !array_diff($paar, array_column($h['daten'], 1)));
$offen = [];
foreach ($dort as $s => $paare) foreach ($paare as $k => $paar) if (!in_array((string)$k, $ausnahmen, true) && !$beanstandet($s, $paar)) $offen[] = "$s $k";
check(count($dort['ebm']) >= 15 && $offen === [], 'Ausschlüsse der Basis, die hier fehlen: ' . json_encode($offen));
$nie = array_keys($basis['nie']);
// 01100 und 01101 neben dem Mitbesuch schließt die Basis über „nie“ aus; hier bleibt das still, weil der Beleg nur für die vollen Besuche vorliegt
foreach ([$besuch['ebm'], ['01100', '01101', '01102']] as $i => $zweite) foreach ($besuch['ebm'] as $a) foreach ($zweite as $b) {
    if ($a === $b) continue;
    $paar = [$a, $b]; sort($paar);
    $soll = isset($dort['ebm'][implode('+', $paar)]) || ($i === 1 && in_array($b, array_map('strval', $nie), true) && $a !== '01413');
    check($beanstandet('ebm', $paar) === $soll, "Besuch $a neben $b: hier und in der Basis gleich");
}

// ---- Geschwindigkeit: 10 000 Patienten mit fünf Quartalen
mt_srand(7); $viele = [];
for ($i = 0; $i < 10000; $i++) {
    $f = []; $hz = $i % 2 === 0;
    foreach (['2026-4', '2026-3', '2026-2', '2026-1', '2025-4'] as $q) {
        $t = []; $b = Quartal::beginn($q);
        for ($j = 0; $j < 4; $j++) $t[(new DateTimeImmutable($b))->modify('+' . mt_rand(0, 85) . ' days')->format('Y-m-d') . "#$j"] = $hz ? ['0000 0003', '35110', '32025 32004', '1410 4401'][mt_rand(0, 3)] : ['03000 03220', '03230 35110', '32025 32004 33042', '03322'][mt_rand(0, 3)];
        $f[] = $hz ? $hzv($aok, $t, [['I10.90', 'G'], ['E11.90', 'G']], [], $q) : $ebm($t, [['I10.90', 'G'], ['F17.2', 'G']], [], $q);
    }
    $viele[] = $hz ? $ein($aok, $f) : $kv($f);
}
$h = new H($paket, EINST, '2026-4', '2026-12-20'); $start = hrtime(true); $summe = 0;
foreach ($viele as $p) $summe += count($h->fuer($p));
$sek = (hrtime(true) - $start) / 1e9;
check($summe > 10000 && $sek < 15, "10 000 Patienten in $sek s");
// So, wie die Sicherung heute liefert: ohne Kontaktart, Heim, eigene Ziffern und Genehmigungen
$werk = array_filter((new H($paket, ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => $icd], '2026-4', '2026-12-20'))->lage(), static fn(string $g): bool => $g === '');
$still = array_filter(array_keys($werk), static fn(string $k): bool => (bool)array_intersect($regel[$k]['braucht'] ?? [], ['kontaktart', 'heim', 'dmp', 'kasse']));
check(count($werk) - count($still) === 122, 'arbeitende Regeln ohne Zusatzangaben: ' . (count($werk) - count($still)));
printf("Hinweise je Patient: in Ordnung (%d Regeln, 10 000 Patienten in %.1f s).\n", count($an), $sek);
