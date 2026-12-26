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
const EINST = ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*'], 'qualifikationen' => ['haut', 'ultraschall', 'aorta', 'langzeit_ekg', 'psychosomatik', 'palliativ', 'abi', 'spirometrie', 'geriatrie_hzv', 'heimvertrag', 'rufbereitschaft'], 'gruppen' => ['dmp' => ['99100'], 'goae_blut' => ['3550'], 'goae_weg' => ['WEG']]];
$pruefe = static fn(array $p, array $einst = [], string $q = '2026-4', string $heute = '2026-12-20'): array => (new H($paket, $einst + EINST, $q, $heute))->fuer($p);
$da = static fn(string $k, array $p, array $einst = [], string $q = '2026-4', string $heute = '2026-12-20'): bool => in_array($k, array_column($pruefe($p, $einst, $q, $heute), 'kennung'), true);

// ---- je Regel: [schlägt an, bleibt still (einer oder mehrere), Einstellungen, Quartal, heute]
$o = '2026-10-05'; $n = '2026-11-10'; $z = '2026-12-01';
$aok = 'AOK_BY_HZV_S15'; $ek = 'EK_BY_HZV_S12'; $tk = 'TK_HZV'; $bkk = 'BKK_BY_HZV';
$vq = static fn(string $ziffern, string $q = '2026-3', string $b = 'ebm', string $v = '', array $d = []): array => $fall($b, $q, [Quartal::beginn($q) => $ziffern], $v, $d);
$G = [['I10.90', 'G']]; $J70 = ['geburt' => '1950-01-01']; $alt70 = static fn(array $f): array => $kv($f, $J70);
$impf = static fn(array $faelle, array $mehr = []): array => $mehr + ['letzte' => []] + $kv($faelle);
$ikk = 'SI_IKK_HZV'; $D = [['E11.90', 'G']]; $jung = static fn(string $v, string $ziffern, string $geburt, array $letzte = []): array => $ein($v, [$hzv($v, [$o => $ziffern])], ['geburt' => $geburt, 'letzte' => $letzte]);
$mann = static fn(string $v, string $ziffern, string $geburt, array $letzte = []): array => ['geschlecht' => 'm'] + $jung($v, $ziffern, $geburt, $letzte);
$fuenf = array_map(static fn(string $q): array => $vq('0001', $q, 'hzv', $aok), ['2025-4', '2026-1', '2026-2', '2026-3']);
$neu = static fn(array $f, array $mehr = []): array => $mehr + ['letzte' => []] + $kv($f);      // erst seit Kurzem hier: auch keine frühere Vorsorge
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
    'ebm-chroniker-h-fehlt' => [$neu([$ebm([$o => '03000 03220']), $vq('03000')]), [$neu([$ebm([$o => '03000 03220H']), $vq('03000')]), $kv([$ebm([$o => '03000 03220']), $vq('03000')]), $neu([$ebm([$o => '03000 03220']), $vq('03000')], ['geburt' => '2026-03-01'])]],
    'ebm-chroniker-h-doppelt' => [$kv([$ebm([$o => '03000 03220', $n => '03220H'])]), [$kv([$ebm([$o => '03000 03220H', $n => '03221H'])]), $kv([$ebm([$o => '03000 03220']), $vq('03220H')])]],
    'ebm-chroniker-h-laenger' => [$kv([$ebm([$o => '03000 03220H']), $vq('03000'), $vq('03000', '2026-1')]), [$kv([$ebm([$o => '03000 03220H']), $vq('03000'), $vq('03000', '2026-2')]), $kv([$ebm([$o => '03000 03220H']), $vq('03000', '2026-1')])]],
    'ebm-chroniker-h-wenig' => [$kv([$ebm([$o => '03000 03220H']), $vq('03000', '2026-1')]), [$kv([$ebm([$o => '03000 03220H']), $vq('03000')]), $kv([$ebm([$o => '03000 03220H']), $vq('03000'), $vq('03000', '2026-1')])]],
    'ebm-chroniker-h-drei' => [$kv([$ebm([$o => '03000 03220H']), $vq('03000'), $vq('03000', '2026-2')]), [$kv([$ebm([$o => '03000 03220H']), $vq('03000')]), $kv([$ebm([$o => '03000 03220']), $vq('03000'), $vq('03000', '2026-2')])]],
    'ebm-chroniker-wechsel' => [$neu([$ebm([$o => '03000 @persoenlich'], $D)]), [$neu([$ebm([$o => '03000 03220H @persoenlich'], $D)]), $kv([$ebm([$o => '03000 @persoenlich'], $D)]), $neu([$ebm([$o => '03000 @persoenlich'])]), $neu([$ebm([$o => '03000 @telefon'], $D)]), $neu([$ebm([$o => '03000 @persoenlich'], $D), $vq('03000 03220H')])]],
    'ebm-chroniker-h-weiter' => [$neu([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220H')]), [$neu([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220')]), $neu([$ebm([$o => '03000 03220H @persoenlich']), $vq('03000 03220H')]), $kv([$ebm([$o => '03000 @persoenlich']), $vq('03000 03220H'), $vq('03000', '2026-2')])]],
    'ebm-chroniker-zwei-h' => [$kv([$ebm([$o => '03000 03220H @persoenlich', $n => '32025 @persoenlich'])]), [$kv([$ebm([$o => '03000 03220 @persoenlich', $n => '32025 @persoenlich'])]), $kv([$ebm([$o => '03000 03220H @persoenlich', $n => '03221H @persoenlich'])])]],
    'chroniker-kontakt-h' => [$kv([$vq('03000 03220H')]), [$kv([$vq('03000 03220')]), $kv([$vq('03000 03220H'), $ebm([$o => '32025'])]), $kv([$vq('03000 03220H'), $vq('03000', '2026-2'), $vq('03000', '2026-1')])]],
    'ebm-chroniker-diagnose' => [$kv([$ebm([$o => '03220'], [['I10.90', 'V']])]), [$kv([$ebm([$o => '03220'], $G)]), $kv([$ebm([$o => '03220'])], ['dauer' => $G]), $kv([$ebm([$o => '03220'], [], ['gesichert' => true])])]],
    'ebm-gestrichen-2027' => [$kv([$ebm(['2027-01-04' => '03000 01647'], [], [], '2027-1')]), [$kv([$ebm(['2027-01-04' => '03000'], [], [], '2027-1'), $ebm([$z => '01647'])])], [], '2027-1', '2027-01-10'],
    'ebm-versorgung-kennzeichen' => [$kv([$ebm([$o => '03230 @persoenlich']), $vq('03100')]), [$kv([$ebm([$o => '03230 88230 @persoenlich']), $vq('03100')]), $kv([$ebm([$o => '03230 03110 @persoenlich']), $vq('03100')]), $kv([$ebm([$o => '32025']), $vq('03100')]), $kv([$ebm([$o => '03230 @persoenlich']), $vq('03100', '2026-2')])]],
    'ebm-versorgung-folge' => [$kv([$ebm([$o => '03000']), $vq('03100')]), [$kv([$ebm([$o => '03000']), $vq('03000')]), $kv([$ebm([$o => '03110 88230']), $vq('03100')])]],
    'ebm-versorgung-neben' => [$kv([$ebm([$o => '03100', $n => '03004'])]), [$kv([$ebm([$o => '03100'])]), $kv([$ebm([$o => '03100'], [], ['raus' => true]), $ebm([$n => '03000'])])]],
    // 03100: ausführlich in versorgung.php
    'ebm-versorgung-pruefen' => [$kv([$ebm([$o => '03000 03220'], $G), $vq('03000 03220', '2026-3', 'ebm', '', $G), $vq('03000 03220', '2026-2', 'ebm', '', $G)]), [$kv([$ebm([$o => '03000 03220'], [...$G, ['E78.0', 'G']]), $vq('03000 03220', '2026-3', 'ebm', '', $G), $vq('03000 03220', '2026-2', 'ebm', '', $G)]), $kv([$ebm([$o => '03000'], $G), $vq('03000', '2026-3', 'ebm', '', $G), $vq('03000', '2026-2', 'ebm', '', $G)])]],
    'ebm-versorgung-wieder' => [$kv([$ebm([$o => '03000'], $G), $vq('03100', '2026-2', 'ebm', '', $G)]), [$kv([$ebm([$o => '03000'], $G), $vq('03100', '2026-3', 'ebm', '', $G)]), $kv([$ebm([$o => '03100'], $G), $vq('03100', '2026-2', 'ebm', '', $G)])]],
    'ebm-versorgung-kontakte' => [$kv([$ebm([$o => '03100'], $G), $vq('03000')]), [$kv([$ebm([$o => '03100'], $G), $vq('03000'), $vq('03000', '2026-2')]), $kv([$ebm([$o => '03100'], $G), $vq('03100', '2025-4')])]],
    'ebm-versorgung-jung' => [$kv([$ebm([$o => '03100'], $G)], ['geburt' => '2008-10-06']), [$kv([$ebm([$o => '03100'], $G)], ['geburt' => '2008-10-05'])]],
    'ebm-versorgung-alt' => [$kv([$ebm([$o => '03100'], $G)], ['geburt' => '1951-10-05']), [$kv([$ebm([$o => '03100'], $G)], ['geburt' => '1951-10-06'])]],
    'ebm-versorgung-weitere' => [$kv([$ebm([$o => '03100'], [...$G, ['E11.90', 'G']]), $vq('03000', '2026-2', 'ebm', '', [...$G, ['E11.90', 'G']])]), [$kv([$ebm([$o => '03100'], [...$G, ['J06.9', 'G']]), $vq('03000', '2026-2', 'ebm', '', [...$G, ['J06.9', 'G']])]), $kv([$ebm([$o => '03100'], [...$G, ['E11.90', 'G']]), $vq('03000', '2026-2', 'ebm', '', $G)])]],
    'ebm-versorgung-zuschlag' => [$kv([$ebm([$o => '03110']), $vq('03000')]), [$kv([$ebm([$o => '03110']), $vq('03100')])]],
    'ebm-versorgung-persoenlich' => [$kv([$ebm([$o => '03100 @telefon'], $G)]), [$kv([$ebm([$o => '03100 @video'], $G)]), $kv([$ebm([$o => '03100 @persoenlich'], $G)]), $kv([$ebm([$o => '03100'], $G)])]],
    'ebm-versorgung-kennzeichen-neben' => [$kv([$ebm([$o => '03110 88230']), $vq('03100')]), [$kv([$ebm([$o => '03110']), $vq('03100')]), $kv([$ebm([$o => '03230 88230']), $vq('03100')])]],
    'ebm-versorgung-diagnose' => [$kv([$ebm([$o => '03100'], [['J06.9', 'G']])]), [$kv([$ebm([$o => '03100'], $G)]), $kv([$ebm([$o => '03100'], [['E78.81', 'G']])])]],
    'ebm-gespraech-psycho' => [$kv([$ebm([$o => '03230 35110'])]), [$kv([$ebm([$o => '03230', "$o#1" => '35110'])]), $kv([$ebm([$o => '03230', $n => '35110'])])]],
    'ebm-psycho-doppelt' => [$kv([$ebm([$o => '35100 35110'])]), [$kv([$ebm([$o => '35100', $n => '35110'])])]],
    'ebm-psycho-dreimal' => [$kv([$ebm([$o => '35110 35110', "$o#1" => '35110 35110'])]), [$kv([$ebm([$o => '35110 35110 35110', $n => '35110'])])]],
    'qualifikation-fehlt' => [$kv([$ebm([$o => '03062'])]), [$kv([$ebm([$o => '33042'])])]],
    'ebm-gu-35' => [$ohne($kv([$ebm([$o => '03000'])]), '01732'), [$kv([$ebm([$o => '03000'])]), $ohne($kv([$ebm([$o => '32025'])]), '01732'), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1991-12-21']), '01732'), $ohne($kv([$ebm([$o => '03000']), $vq('01732', '2026-1', 'hzv', $aok)]), '01732')]],
    'ebm-gu-18' => [$ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1996-01-01']), '01732'), [$kv([$ebm([$o => '03000'])], ['geburt' => '1996-01-01']), $ohne($kv([$ebm([$o => '03000'])], ['geburt' => '1991-12-20']), '01732')]],
    'ebm-gu-frueh' => [$kv([$ebm([$o => '01732'])]), [$kv([$ebm([$o => '01732'])], ['letzte' => ['01732' => ['2023-12', '2026-10']]]), $kv([$ebm([$o => '03000'])], ['letzte' => ['01732' => ['2025-11', '2024-12']]])]],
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
// ---- Zusatzmodule der HZV
    'hzv-diabetes-frueh' => [$ein($tk, [$hzv($tk, [$o => '0000'], $D)]), [$ein($tk, [$hzv($tk, [$o => '0000 3001 3002 3004', $n => '2901'], $D)]), $ein($tk, [$hzv($tk, [$o => '0000'])]), $ein($tk, [$hzv($tk, [$o => '0000'], [['E11.90', 'V']])]), $ein($aok, [$hzv($aok, [$o => '0000'], $D)]), $ein($bkk, [$hzv($bkk, [$o => '0000 3001'], $D)]), $kv([$ebm([$o => '03000'], $D)]), $ein($tk, [$hzv($tk, [$o => '32025'], $D)])]],
    'hzv-frueh-nachsorge' => [$ein($tk, [$hzv($tk, [$o => '0000'], [['E11.40', 'G'], ['G63.2', 'G']]), $vq('0000 3002', '2026-3', 'hzv', $tk)]), [$ein($tk, [$hzv($tk, [$o => '0000'], [['G63.2', 'G']]), $vq('0000 3002', '2026-3', 'hzv', $tk)]), $ein($tk, [$hzv($tk, [$o => '0000'], [['E11.40', 'G'], ['G63.2', 'V']]), $vq('0000 3002', '2026-3', 'hzv', $tk)]),
        $ein($tk, [$hzv($tk, [$o => '0000'], [['E11.40', 'G'], ['G63.2', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000 3002N'], [['E11.40', 'G'], ['G63.2', 'G']]), $vq('0000 3002', '2026-3', 'hzv', $tk)]), $ein($tk, [$hzv($tk, [$o => '0000 3002'], [['E11.40', 'G'], ['G63.2', 'G']])]), $ein($bkk, [$hzv($bkk, [$o => '0000'], [['E11.40', 'G'], ['G63.2', 'G']]), $vq('0000 3002', '2026-3', 'hzv', $bkk)]),
        $ein($tk, [$hzv($tk, [$o => '0000'], [['E11.40', 'G'], ['G63.2', 'G']]), $vq('3002N', '2026-3', 'hzv', $tk), $vq('3002N', '2026-2', 'hzv', $tk), $vq('3002', '2026-1', 'hzv', $tk)])]],
    'hzv-entscheidungshilfe-nach' => [$ein($ek, [$hzv($ek, [$o => '0000'], [['F32.1', 'G']]), $vq('0000 3101', '2026-3', 'hzv', $ek, [['F32.1', 'G']]), $vq('0000', '2026-2', 'hzv', $ek)]), [$ein($ek, [$hzv($ek, [$o => '0000 3101N'], [['F32.1', 'G']]), $vq('0000 3101', '2026-3', 'hzv', $ek), $vq('0000', '2026-2', 'hzv', $ek)]), $ein($ek, [$hzv($ek, [$o => '0000'], [['F32.1', 'G']]), $vq('0000 3101', '2026-3', 'hzv', $ek), $vq('0000', '2026-2', 'hzv', $ek, [['F32.1', 'G']])]),
        $ein($ek, [$hzv($ek, [$o => '0000']), $vq('0000 3101', '2026-3', 'hzv', $ek), $vq('0000', '2026-2', 'hzv', $ek)]), $ein($ek, [$hzv($ek, [$o => '0000'], [['F32.1', 'G']]), $vq('0000 3101', '2026-3', 'hzv', $ek)]), $ein($tk, [$hzv($tk, [$o => '0000'], [['F32.1', 'G']]), $vq('0000 3101', '2026-3', 'hzv', $tk), $vq('0000', '2026-2', 'hzv', $tk)])]],
    'hzv-aok-haut' => [$jung($aok, '0000', '1998-03-01'), [$jung($aok, '0000 01745', '1998-03-01'), $jung($aok, '0000 01732', '1998-03-01'), $jung($aok, '0000', '2009-03-01'), $jung($tk, '0000', '1998-03-01'), $jung($aok, '0000', '1998-03-01', ['01745' => ['2025-01']]), $kv([$ebm([$o => '03000'])], ['geburt' => '1998-03-01', 'letzte' => []])]],
    'hzv-ek-haut' => [$jung($ek, '0000', '1980-03-01', ['01745' => ['2025-12']]), [$jung($ek, '0000', '1980-03-01', ['01745' => ['2026-01']]), $jung($ek, '0000 01745', '1980-03-01'), $jung($ek, '0000', '1995-03-01'), $jung($bkk, '0000', '1980-03-01')]],
    'hzv-aok-aorta' => [$mann($aok, '0000', '1962-10-05'), [$mann($aok, '0000', '1963-01-05'), $mann($aok, '0000 1791A', '1962-10-05'), $mann($aok, '0000', '1950-01-01', ['1791C' => ['2020-02']]), $mann($aok, '0000', '1950-01-01', ['01747' => ['2020-02']]), $mann($tk, '0000', '1950-01-01'), ['geschlecht' => 'w'] + $mann($aok, '0000', '1950-01-01')]],
    'ebm-aorta-ultraschall' => [$ohne($kv([$ebm([$o => '01747'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), '01747', '01748'), [$ohne($kv([$ebm([$o => '01747 01748'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), '01748'), $kv([$ebm([$o => '01747'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), $ohne($kv([$ebm([$o => '03000'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01']), '01747', '01748'), $kv([$ebm([$o => '01747'])], ['geschlecht' => 'm', 'geburt' => '1955-01-01', 'letzte' => ['1791C' => ['2021-05']]])]],
    'hzv-gu-zuschlag-doppelt' => [$jung($aok, '01732 1790', '1960-03-01', ['1790' => ['2026-10', '2025-11']]), [$jung($aok, '01732 1790', '1960-03-01', ['1790' => ['2026-10', '2024-11']]), $jung($aok, '01732', '1960-03-01', ['1790' => ['2025-11']])]],
    'hzv-haut' => [$jung($tk, '0000', '1980-03-01', ['01732' => ['2025-11'], '01745' => ['2024-12']]), [$jung($tk, '0000', '1980-03-01', ['01732' => ['2025-11'], '01746' => ['2025-11']]), $jung($tk, '0000 01732', '1980-03-01'), $jung($tk, '0000', '1980-03-01'), $jung($tk, '0000', '1995-03-01'), $jung($aok, '0000', '1980-03-01', ['01732' => ['2025-11']])]],
    'hzv-aorta' => [$mann($tk, '0000', '1950-01-01'), [$mann($tk, '0000', '1962-03-01'), $mann($tk, '0000 01747', '1950-01-01'), $mann($tk, '0000', '1950-01-01', ['1791A' => ['2024-02']]), $mann($aok, '0000', '1950-01-01'), ['geschlecht' => null] + $mann($tk, '0000', '1950-01-01')]],
    'hzv-aorta-ultraschall' => [$mann($tk, '0000 01747', '1950-01-01'), [$mann($tk, '0000 01747 01748', '1950-01-01'), $mann($tk, '0000', '1950-01-01'), $mann($tk, '0000 01747', '1950-01-01', ['1791B' => ['2022-02']])]],
    'hzv-aorta-kv' => [$mann($bkk, '0000', '1950-01-01'), [$mann($bkk, '0000', '1950-01-01', ['01748' => ['2020-02']]), $mann($bkk, '0000', '1950-01-01', ['1791A' => ['2024-02']]), $mann($tk, '0000', '1950-01-01'), $kv([$ebm([$o => '03000'])], ['geschlecht' => 'm', 'geburt' => '1950-01-01', 'letzte' => []]), ['geschlecht' => 'w'] + $mann($bkk, '0000', '1950-01-01')]],
    'hzv-aorta-kv-ultraschall' => [['faelle' => [$hzv($bkk, [$o => '0000']), $vq('01747')]] + $mann($bkk, '0000', '1950-01-01'), [$mann($bkk, '0000', '1950-01-01'), ['faelle' => [$hzv($bkk, [$o => '0000']), $vq('01747 01748')]] + $mann($bkk, '0000', '1950-01-01')]],
    'hzv-darm-beratung' => [$jung($bkk, '0000', '1970-03-01'), [$jung($bkk, '0000', '1980-03-01'), $jung($bkk, '0000 01740', '1970-03-01'), $jung($bkk, '0000', '1970-03-01', ['01740' => ['2020-05']]), $jung($aok, '0000', '1970-03-01'), $jung($ek, '0000', '1970-03-01')]],
    'hzv-darm-beratung-doppelt' => [$jung($bkk, '0000 01740', '1970-03-01', ['01740' => ['2026-10', '2021-05']]), [$jung($bkk, '0000 01740', '1970-03-01', ['01740' => ['2026-10']])]],
    'hzv-aok-aorta-ultraschall' => [$mann($aok, '0000 1791A', '1950-01-01'), [$mann($aok, '0000 1791A 1791B', '1950-01-01'), $mann($aok, '0000', '1950-01-01'), $mann($aok, '0000 1791A 33042', '1950-01-01'), $mann($aok, '0000 1791A', '1950-01-01', ['1791B' => ['2022-05']]), $mann($tk, '0000 1791A', '1950-01-01')]],
    'hzv-jugend' => [$jung($aok, '0000', '2019-10-05'), [$jung($aok, '0000 1725', '2019-10-05'), $jung($aok, '0000', '2021-01-01'), $jung($aok, '0000', '2015-01-01'), $jung($bkk, '0000', '2019-10-05'), $jung($tk, '0000', '2010-01-01'), $jung($bkk, '0000 1724', '2010-01-01')]],
    'hzv-onkologie' => [$ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $aok)]), [$ein($aok, [$hzv($aok, [$o => '0000'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0002', $n => '35110'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $aok, [['C18.7', 'G']])]),
        $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['D12.6', 'G']]), $vq('0000', '2025-4', 'hzv', $aok)]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110'], [['C18.7', 'G']])]), $ein($aok, [$hzv($aok, [$o => '0000', $n => '35110']), $vq('0000', '2025-4', 'hzv', $aok)], ['dauer' => [['C18.7', 'G']]]), $ein($tk, [$hzv($tk, [$o => '0000', $n => '35110'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $tk)])]],
    'hzv-rufbereitschaft' => [$ein($ek, [$hzv($ek, [$o => '0000 0001'], [['Z51.5', 'G']])]), [$ein($ek, [$hzv($ek, [$o => '0000 0001 3730B'], [['Z51.5', 'G']])]), $ein($ek, [$hzv($ek, [$o => '0000 0001'], [['Z51.5', 'V']])]), $ein($tk, [$hzv($tk, [$o => '0000 0001'], [['Z51.5', 'G']])]), $ein($ek, [$hzv($ek, [$o => '0000 0001'], [['Z51.5', 'G']]), $vq('3730', '2026-1', 'hzv', $ek)])]],
    'hzv-bkk-heim' => [$ein($bkk, [$hzv($bkk, [$o => '0000'])], ['heim' => true]), [$ein($bkk, [$hzv($bkk, [$o => '0000 0008K'])], ['heim' => true]), $ein($bkk, [$hzv($bkk, [$o => '0000'])], ['heim' => false]), $ein($tk, [$hzv($tk, [$o => '0000'])], ['heim' => true])]],
    'hzv-bkk-telemedizin' => [$ein($bkk, [$hzv($bkk, ['2027-01-05' => '0000 0060'], [], [], '2027-1'), $vq('0062 0063', '2026-4', 'hzv', $bkk)]), [$ein($bkk, [$hzv($bkk, ['2027-01-05' => '0000 0060 0061 0062 0063B'], [], [], '2027-1')]), $ein($bkk, [$hzv($bkk, ['2027-01-05' => '0000'], [], [], '2027-1')]), $ein($tk, [$hzv($tk, ['2027-01-05' => '0000 0060'], [], [], '2027-1')])], [], '2027-1', '2027-01-10'],
    'hzv-geri-modul' => [$ein($tk, [$hzv($tk, [$o => '0000 1417'], [['R26.8', 'G']]), $vq('03240', '2026-1', 'hzv', $tk)], $J70), [$ein($tk, [$hzv($tk, [$o => '0000 1417 3250'], [['R26.8', 'G']]), $vq('03240', '2026-1', 'hzv', $tk)], $J70), $ein($tk, [$hzv($tk, [$o => '0000'], [['R26.8', 'G']]), $vq('03240 1417', '2026-1', 'hzv', $tk)], $J70), $ein($tk, [$hzv($tk, [$o => '0000 1417'], [['R26.8', 'G']])], $J70),
        $ein($tk, [$hzv($tk, [$o => '0000 1417'], [['R26.8', 'G']]), $vq('03240', '2026-1', 'hzv', $tk)]), $ein($tk, [$hzv($tk, [$o => '0000 1417'], $G), $vq('03240', '2026-1', 'hzv', $tk)], $J70), $ein($aok, [$hzv($aok, [$o => '0000 1417'], [['R26.8', 'G']]), $vq('03240', '2026-1', 'hzv', $aok)], $J70)]],
    'hzv-ikk-copd' => [$ein($ikk, [$hzv($ikk, [$o => '0000'], [['F17.2', 'G']])]), [$ein($ikk, [$hzv($ikk, [$o => '0000 03330A'], [['F17.2', 'G']])]), $ein($ikk, [$hzv($ikk, [$o => '0000'], [['F17.2', 'G']]), $vq('03330A', '2026-1', 'hzv', $ikk)]), $ein($ikk, [$hzv($ikk, [$o => '0000'], [['F17.2', 'G'], ['J44.89', 'G']])]), $ein($ikk, [$hzv($ikk, [$o => '0000'])]), $ein($ikk, [$hzv($ikk, [$o => '0000'], [['J42', 'G']])], ['geburt' => '1991-12-31']), $ein($tk, [$hzv($tk, [$o => '0000'], [['F17.2', 'G']])])]],
    'hzv-ikk-copd-weiter' => [$ein($ikk, [$hzv($ikk, [$o => '0000'], [['J44.89', 'G']]), $vq('03330A', '2026-3', 'hzv', $ikk)]), [$ein($ikk, [$hzv($ikk, [$o => '0000 03330B'], [['J44.89', 'G']]), $vq('03330A', '2026-3', 'hzv', $ikk)]), $ein($ikk, [$hzv($ikk, [$o => '0000'], [['J44.89', 'V']]), $vq('03330A', '2026-3', 'hzv', $ikk)]), $ein($ikk, [$hzv($ikk, [$o => '0000'], [['J44.89', 'G']])]), $ein($tk, [$hzv($tk, [$o => '0000'], [['J44.89', 'G']]), $vq('03330A', '2026-3', 'hzv', $tk)])]],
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
    // ---- Ziffernkranz und Grenzen der Verträge
    'hzv-kranz-kv' => [$ein($aok, [$ebm([$o => '03000 03220'])]), [$ein($aok, [$ebm([$o => '01648'])]), $ein($aok, [$ebm([$o => '03040'])]), $ein($aok, [$ebm([$o => '88349R'])]), $ein($aok, [$ebm([$o => '03000'], [], ['schein' => 'notfall'])]), $ein($aok, [$hzv($aok, [$o => '89111'])]), $kv([$ebm([$o => '03000'])]), $ein($ek, [$ebm([$o => '32030'])]), $ein($aok, [$vq('03000')]),
        ['hzv' => [[$aok, 'bestaetigt', '2026-3']]] + $kv([$ebm([$o => '03000'])]), ['hzv' => [[$aok, 'aktiv', '2027-1']]] + $kv([$ebm([$o => '03000'])])]],
    'hzv-kranz-hzv' => [$ein($aok, [$hzv($aok, [$o => '89137'])]), [$ein($tk, [$hzv($tk, [$o => '89137'])]), $ein($aok, [$ebm([$o => '89137'])]), $ein($aok, [$hzv($aok, [$o => '0000 0003 0005D 1791C 01732 33042A 02311_L'])])]],
    'hzv-bkk-besuch' => [$ein($bkk, [$hzv($bkk, [$o => '1410'])]), [$ein($bkk, [$hzv($bkk, [$o => '1400'])]), $ein($tk, [$hzv($tk, [$o => '1410'])]), $ein($bkk, [$hzv($bkk, [$o => '0000']), $vq('1410', '2026-3', 'hzv', $bkk)])]],
    'hzv-bkk-neben' => [$ein($bkk, [$hzv($bkk, [$o => '1400 4401'])]), [$ein($bkk, [$hzv($bkk, [$o => '1400', $n => '4401'])]), $ein($tk, [$hzv($tk, [$o => '1400 4401'])])]],
    'hzv-grundpauschale-kontakt' => [$ein($tk, [$hzv($tk, [$o => '35100 @telefon'])]), [$ein($tk, [$hzv($tk, [$o => '0000 @telefon'])]), $ein($tk, [$hzv($tk, [$o => '0004'])]), $ein($aok, [$hzv($aok, [$o => '35100 @telefon'])]), $ein($tk, [$hzv($tk, [$o => '32025'])])]],
    'hzv-grenzen' => [$ein($aok, [$hzv($aok, [$o => '0004 0005'])]), [$ein($aok, [$hzv($aok, [$o => '0004', $n => '0005'])]), $ein($aok, [$hzv($aok, [$o => '1410 1410Z 4401'])]), $kv([$hzv($aok, [$o => '0004 0005']), $hzv($tk, [$n => '0000'])])]],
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

// ---- Zusatzmodule der HZV: ein Hinweis je Patient, der nennt, was noch offen ist; jede Untersuchung für sich
$frueh = static fn(string $v, string $ziffern, array $d, array $mehr = [], array $einst = [], array $dazu = []): ?array => array_column($pruefe($ein($v, [$hzv($v, [$o => trim('0000 ' . $ziffern)], $d), ...$dazu], $mehr), $einst), null, 'kennung')['hzv-diabetes-frueh'] ?? null;
$alt = ['geburt' => '1955-01-01'];
check(($h = $frueh($tk, '', $D, $alt))['ziffern'] === ['3001', '3002', '3003', '3004', '2901'] && $h['grund'] === '71 Jahre, gesichert: E11.90 · offen: Blase (3001), Nerven (3002), Gefäße (3003), Niere (3004), Leber (2901)', 'alles offen, ein Hinweis: ' . $h['grund']);
check($frueh($tk, '3001 3003', $D, $alt)['ziffern'] === ['3002', '3004', '2901'], 'eine erbrachte Untersuchung schaltet die anderen nicht ab');
foreach ([$ek => ['3001', '3002', '3003', '3004'], 'BKK_BAHN_HZV' => ['3001', '3002', '3003', '3004'], $bkk => ['3001', '3003'], $ikk => ['3001', '3002']] as $v => $soll) check($frueh($v, '', $D, $alt)['ziffern'] === $soll, "$v: nur die Untersuchungen dieses Vertrags");
check($frueh($tk, '', [['I10.90', 'G']], $alt)['ziffern'] === ['3003', '3004'] && $frueh($bkk, '', [['I10.90', 'G']], $alt)['ziffern'] === ['3003'] && $frueh($ikk, '', [['I10.90', 'G']], $alt) === null, 'Bluthochdruck allein: Gefäße und Niere');
foreach ([['1960-10-05', true], ['1960-10-06', true], ['1960-12-21', false]] as [$g, $soll]) check(in_array('3003', $frueh($tk, '', $D, ['geburt' => $g])['ziffern'], true) === $soll, "Gefäße erst über 65 ($g)");
foreach ([['E11.40', ['3001', '3002']], ['N31.1', ['3001']], ['G63.2', ['3002']], ['I70.21', ['3003']], ['N18.3', ['3004']], ['K77.8', ['2901']]] as [$c, $weg]) check(array_values(array_diff(['3001', '3002', '3003', '3004', '2901'], $frueh($tk, '', [...$D, [$c, 'G']], $alt)['ziffern'])) === $weg, "$c bekannt: diese Früherkennung nicht mehr");
check(!in_array('3002', $frueh($tk, '', $D, $alt, [], [$vq('3002', '2026-1', 'hzv', $tk)])['ziffern'], true) && in_array('3002', $frueh($tk, '', $D, $alt, [], [$vq('3002', '2025-4', 'hzv', $tk)])['ziffern'], true), 'einmal je Kalenderjahr');
$ohneJa = ['qualifikationen' => []]; check($frueh($tk, '', $D, $alt, $ohneJa)['ziffern'] === ['3001', '3002', '3004'] && $frueh($tk, '', $D, $alt, ['qualifikationen' => ['abi']])['ziffern'] === ['3001', '3002', '3003', '3004'], 'Gerät und Genehmigung: erst nach dem Ja der Praxis');
$nach = static fn(string $v, string $z, array $d, string $q = '2026-3'): ?array => array_column($pruefe($ein($v, [$hzv($v, [$o => '0000'], $d), $vq($z, $q, 'hzv', $v)])), 'ziffern', 'kennung')['hzv-frueh-nachsorge'] ?? null;
check($nach($tk, '3001 3002', [['E11.40', 'G'], ['N31.1', 'G'], ['G63.2', 'G']]) === ['3001N', '3002N'] && $nach($ek, '3003', [['E11.50', 'G'], ['I70.21', 'G']]) === ['3003N'] && $nach($ek, '3003', [['I10.90', 'G'], ['I70.21', 'G']]) === ['3003N'] && $nach($ek, '3003', [['E11.90', 'G'], ['I70.21', 'G']]) === null && $nach($bkk, '3003', [['I10.90', 'G'], ['I70.21', 'G']]) === ['3003N']
    && $nach('BKK_BAHN_HZV', '3004', [['I10.90', 'G'], ['N18.3', 'G']], '2025-4') === ['3004N'] && $nach($tk, '2901', [['E11.60', 'G'], ['K77.8', 'G']]) === ['2901N'] && $nach($ek, '2901', [['E11.60', 'G'], ['K77.8', 'G']]) === null, 'Nachsorge: nur zur Untersuchung mit gesichertem Befund, je Vertrag');
foreach ([['2019-10-05', '1725'], ['2018-12-20', '1726'], ['2010-01-01', '1724']] as [$g, $zi]) check(array_column($pruefe($jung($aok, '0000', $g)), 'ziffern', 'kennung')['hzv-jugend'] === [$zi], "Jugendvorsorge: $zi"); check($da('hzv-jugend', $jung($bkk, '0000', '2010-01-01')), 'BKK: J2');
$k = static fn(string $v): array => array_column($pruefe($ein($v, [$hzv($v, [$o => '0000', $n => '35110'], [['C18.7', 'G']]), $vq('0000', '2025-4', 'hzv', $v)])), null, 'kennung')['hzv-onkologie'];
check($k($aok)['statt'] === ['0000'] && !isset($k($ek)['statt']), 'Onkologie: bei der AOK an Stelle der 0000, bei den Ersatzkassen dazu');
// Bei eingeschriebenen AOK-Patienten zeigt sich die Regel der KV nicht, bei allen anderen nicht die der AOK
$l = array_column($pruefe($mann($aok, '0000', '1950-01-01')), 'kennung'); $l2 = array_column($pruefe($kv([$ebm([$o => '03000'])], ['geburt' => '1950-01-01', 'geschlecht' => 'm', 'letzte' => []])), 'kennung');
check(in_array('hzv-aok-aorta', $l, true) && !in_array('ebm-aorta', $l, true) && in_array('ebm-aorta', $l2, true) && !in_array('hzv-aok-aorta', $l2, true), 'Bauchschlagader: AOK oder KV, nie beide');
check($da('hzv-aok-haut', $jung($aok, '0000', '1991-03-01', ['01732' => ['2025-11']])) && $da('hzv-aok-haut', $jung($aok, '0000', '1970-03-01', ['01732' => ['2025-11']])), 'AOK: Hautkrebs-Screening ohne obere Altersgrenze');
// Krebs: neue Diagnose oder neue Metastasen; ein früherer Verdacht zählt nicht als bekannt, „Zustand nach“ schon
$onko = static fn(string $v, array $jetzt, array $frueher): ?array => array_column($pruefe($ein($v, [$hzv($v, [$o => '0000', $n => '35110'], $jetzt), $vq('0000', '2025-4', 'hzv', $v, $frueher)])), null, 'kennung')['hzv-onkologie'] ?? null;
foreach ([$aok, $ek] as $v) {
    check(($h = $onko($v, [['C18.7', 'G'], ['C78.7', 'G']], [['C18.7', 'G']])) !== null && $h['ziffern'] === ['0002'] && str_contains($h['grund'], 'Metastasen'), "$v: Metastasen neu dazu: " . ($h['grund'] ?? 'still'));
    check($onko($v, [['C18.7', 'G'], ['C78.7', 'G']], [['C18.7', 'G'], ['C78.7', 'G']]) === null && $onko($v, [['C18.7', 'G'], ['C78.7', 'V']], [['C18.7', 'G']]) === null, "$v: Metastasen schon bekannt oder nur Verdacht");
    check($onko($v, [['C18.7', 'G']], [['C18.7', 'V']]) !== null && $onko($v, [['C18.7', 'G']], [['C18.7', 'Z']]) === null, "$v: Verdacht davor zählt nicht als bekannt");
}
// Ersatzkassen: 0001 und 0002 kommen zu 0000 und 0003 dazu; bei der AOK stehen sie an deren Stelle
foreach ([[$ek, '0001', true], [$ek, '0002', true], [$tk, '0001', true], ['BKK_BAHN_HZV', '0001', true], [$aok, '0001', false], [$aok, '0002', false]] as [$v, $z1, $soll]) check(($da('hzv-grundpauschale-fehlt', $x = $ein($v, [$hzv($v, [$o => "$z1 @persoenlich"])])) || $da('hzv-grundpauschale-kontakt', $x)) === $soll, "$v: 0000 neben $z1");
foreach (['0001', '0002'] as $z1) check($da('hzv-chroniker-fehlt', $ein($ek, [$hzv($ek, [$o => "0000 $z1"]), $vq('0000 0003', '2026-3', 'hzv', $ek)])), "Ersatzkassen: 0003 neben $z1");
// Früherkennung: Wo der Vertrag nur die gesicherte Folgekrankheit ausschließt, stört ein Verdacht nicht
foreach ([$tk, $ek, 'BKK_BAHN_HZV'] as $v) check(in_array('3002', $frueh($v, '', [...$D, ['G63.2', 'V']], $alt)['ziffern'], true) && !in_array('3002', $frueh($v, '', [...$D, ['G63.2', 'G']], $alt)['ziffern'], true), "$v: Verdacht auf Folgekrankheit");
foreach (['H81.1', 'F45.41'] as $c) check($da('hzv-geri-modul', $ein($tk, [$hzv($tk, [$o => '0000 1417'], [[$c, 'G']]), $vq('03240', '2026-1', 'hzv', $tk)], $J70)), "Geriatrie-Modul: $c");
// Wichtiges steht vor der Früherkennung, die das ganze Jahr Zeit hat
$l = array_column($pruefe($ein($ek, [$hzv($ek, [$o => '35100 @persoenlich', $n => '35110'], [...$D, ['C18.7', 'G']]), $vq('0000 0003', '2025-4', 'hzv', $ek)], $alt + ['letzte' => []])), 'kennung');
check(array_search('hzv-onkologie', $l, true) < array_search('hzv-diabetes-frueh', $l, true) && array_search('hzv-grundpauschale-fehlt', $l, true) < array_search('hzv-onkologie', $l, true) && in_array('hzv-diabetes-frueh', $l, true), 'Reihenfolge: ' . implode(' ', $l));
$k2 = $paket; $i = array_search('hzv-chroniker-aok', array_column($k2['regeln'], 'kennung'), true);
foreach ([['nach', ['gibt_es_nicht']], ['nach', ['hzv-chroniker-aok']], ['wichtigkeit', 5]] as [$a, $b]) { $k3 = $k2; $k3['regeln'][$i][$a] = $b; check(H::pruefen($k3) !== [], "falsches $a: beanstandet"); }
// Module, nach denen erst nach dem Ja gefragt wird: Ein Kreuz dort sagt nichts über die Genehmigungen
foreach (['hzv-bkk-heim' => 'heimvertrag', 'hzv-geri-modul' => 'geriatrie_hzv', 'hzv-ikk-copd' => 'spirometrie', 'hzv-rufbereitschaft' => 'rufbereitschaft'] as $r => $ja) check(!$da($r, $faelle[$r][0], ['qualifikationen' => []]) && !$da($r, $faelle[$r][0], ['qualifikationen' => ['haut']]) && $da($r, $faelle[$r][0], ['qualifikationen' => [$ja]]), "$r erst nach dem Ja");
check(!$da('qualifikation-fehlt', $kv([$ebm([$o => '03322'])]), ['qualifikationen' => ['spirometrie']]) && $da('ebm-haut', $kv([$ebm([$o => '03000'])], ['letzte' => []]), ['qualifikationen' => ['spirometrie']]) && !$da('hzv-ek-haut', $faelle['hzv-ek-haut'][0], ['qualifikationen' => ['spirometrie']]), 'Modul angekreuzt, Genehmigungen noch offen');
$k2 = $paket; $i = array_search('hzv-diabetes-frueh', array_column($k2['regeln'], 'kennung'), true);
foreach ([['name', ''], ['ziffern', []], ['ziffern', ['9999']], ['wenn', ['hat' => ['3001']]], ['wenn', ['diagnose' => 'gibt_es_nicht', 'diagnose_sicherheit' => 'G']], ['wenn', ['diagnose' => 'dmp']], ['wenn', ['diagnose' => 'diabetes', 'diagnose_sicherheit' => 'G', 'diagnose_neu' => 4]], ['wenn', ['diagnose' => 'diabetes', 'diagnose_sicherheit' => 'G', 'diagnose_nicht_sicherheit' => 'G']], ['nur_mit', 'gibt_es_nicht'], ['unsinn', 1]] as [$a, $b]) { $k3 = $k2; $k3['regeln'][$i]['teile'][0][$a] = $b; check(H::pruefen($k3) !== [], "Teil mit falschem $a: beanstandet"); }

// ---- Ziffernkranz: ein Hinweis je Patient, der Grund sagt, wohin jede Ziffer gehört
$eins = static fn(string $k, array $p): array => array_values(array_filter($pruefe($p), static fn(array $h): bool => $h['kennung'] === $k)); $grund = static fn(string $k, array $p): string => $eins($k, $p)[0]['grund'] ?? '';
$x = $eins('hzv-kranz-kv', $ein($aok, [$ebm([$o => '03000 01435 01411H 89111', $n => '01740'])]));
check(count($x) === 1 && count($x[0]['ziffern']) === 5, 'Kranz: ein Hinweis mit allen Ziffern ' . json_encode($x[0]['ziffern'] ?? []));
check(str_contains($x[0]['grund'], 'in der Pauschale: 03000') || str_contains($x[0]['grund'], 'in der Pauschale: 01435'), 'Kranz: Pauschale genannt: ' . $x[0]['grund']);
check(str_contains($x[0]['grund'], '01411H (dort 1410') && preg_match('/89111(?! \(dort)/', $x[0]['grund']) === 1, 'Kranz: HZV-Ziffer nur, wenn sie anders heißt: ' . $x[0]['grund']);
check(!array_filter($pruefe($ein($aok, [$ebm([$o => '89111 03000'])])), static fn(array $h): bool => $h['kennung'] !== 'hzv-kranz-kv' && array_intersect(['89111', '03000'], $h['ziffern'])), 'Kranz: nichts doppelt gemeldet');
check($da('hzv-kranz-kv', $ein('EK_BY_HZV_S12', [$ebm([$o => '89116A'])])) && !$da('hzv-kranz-kv', $ein('BKK_BAHN_HZV', [$ebm([$o => '89116A 89140'])])), 'Kranz: nur, was im Quartal gilt');
foreach (['89137' => [$aok, $ek, $bkk, 'SI_IKK_HZV', 'BKK_BAHN_HZV'], '89140' => ['BKK_BAHN_HZV']] as $zi => $l) foreach ($l as $v) check($da('hzv-kranz-hzv', $ein($v, [$hzv($v, [$o => (string)$zi])])), "$zi in der HZV-Abrechnung bei $v");
// Impfungen: genau die 88er und 89er des Kranzes, die im ganzen Quartal gelten und unstrittig sind
foreach (Pakete::vertraege('BY', 'hausarzt') as $v => $_) {
    $d = Pakete::zum(Pakete::alle()["hzv/BY/$v/hausarzt"], '2026-4'); $k = Pakete::kranz('BY', (string)$v, '2026-4'); if ($k === null) continue;      // Bosch BKK und SVLFG: Ziffernkranz noch nicht als Daten
    $soll = array_map('strval', array_keys(array_filter($k['ziffern'], static fn(array $x, int|string $z): bool => preg_match('/^8[89]/', (string)$z) === 1 && !isset($x['unklar']), ARRAY_FILTER_USE_BOTH))); sort($soll); $ist = $d['gruppen']['impf_hzv']; sort($ist);
    check($soll === $ist && count($ist) > 80, "$v: Impfungen wie im Kranz"); check(!array_intersect($paket['gruppen']["$v.kranz"], $paket['nie']) && !array_intersect($k['kv'], array_map('strval', array_keys($k['ziffern']))), "$v: Kranz ohne Zugesetztes, KV-Liste ohne Kranzziffern");
}
foreach (['impf-hzv-beruf', 'impf-hzv-covid', 'hzv-kranz-kv'] as $k) check($regel[$k]['bis'] === '', "$k endet nicht mit dem Quartal");
// ---- Grenzen: jede verletzte steht im Grund, Ausnahmen dahinter
$g = static fn(string $v, array $tage): string => $grund('hzv-grenzen', $ein($v, [$hzv($v, $tage)])); $ikk = 'SI_IKK_HZV'; $bahn = 'BKK_BAHN_HZV';
foreach ([[$aok, [$o => '0004 0005'], '0004, 0005, 0005D nicht zusammen am Tag'], [$aok, [$o => '4401'], '4401, 4402 oder 4403 nur zusammen mit 1410 am Tag'], [$aok, [$o => '1413 1413'], '1413 höchstens 1-mal am Tag'], [$aok, [$o => '1410 4401 4402'], '4401, 4402, 4403 nicht zusammen'], [$aok, [$o => '2310 02311_L'], '2310 nicht neben'],
    [$tk, [$o => '0004', $n => '0004'], '0004 höchstens 1-mal im Quartal'], [$tk, [$o => '1416 1417'], '1416, 1417 nicht zusammen am Tag'], [$bkk, [$o => '0001', $n => '0000'], '0001 nicht neben 0000 oder 0003 im Quartal'], [$bkk, [$o => '33060 2000'], '33060 oder 33061 nicht neben 2000'], [$bahn, [$o => '02300 02301'], 'außer bei D22 oder T01'], [$ikk, [$o => '01100 0005'], '01100 oder 01101 nicht neben 0005'], [$ek, [$o => '1413 1410'], '1413 nicht neben 0004 oder 1410']] as [$v, $tage, $satz]) check(str_contains($g($v, $tage), $satz), "$v " . json_encode($tage) . ': ' . $g($v, $tage));
foreach ([[$aok, [$o => '0004', $n => '0004']], [$aok, [$o => '33042', $n => '33042', $z => '33042']], [$tk, [$o => '0000 0001']], [$ek, [$o => '0004', $n => '0004']], [$tk, [$o => '1416', $n => '1417']], [$aok, [$o => '2310', $n => '2301']], [$bkk, [$o => '2000', $n => '33060']]] as [$v, $tage]) check($g($v, $tage) === '', "$v erlaubt " . json_encode($tage) . ': ' . $g($v, $tage));
check(str_contains($grund('hzv-grenzen', $ein($tk, [$hzv($tk, [$o => '3101']), $vq('3101', '2026-1', 'hzv', $tk), $vq('3101', '2026-2', 'hzv', $tk)])), 'im Kalenderjahr') && $grund('hzv-grenzen', $ein($tk, [$hzv($tk, [$o => '3101']), $vq('3101', '2025-4', 'hzv', $tk), $vq('3101', '2026-2', 'hzv', $tk)])) === '', 'Grenze im Kalenderjahr');
check($da('hzv-grenzen', $kv([$hzv($tk, [$o => '0004 0005'])])), 'Grenzen gelten auch bei Vertretung ohne eigene Einschreibung');
// Neben 1400 fragt nur eine der beiden Regeln; an einem anderen Tag die andere
check(!$da('hzv-bkk-besuch', $ein($bkk, [$hzv($bkk, [$o => '1400 4401'])])) && $da('hzv-bkk-besuch', $ein($bkk, [$hzv($bkk, [$o => '1400', $n => '4401'])])), 'BKK: Wegegeld neben 1400');
// Vertragswechsel im Jahr: Grenzen am Tag und im Quartal arbeiten weiter, Höchstzahlen im Jahr nicht
check($da('hzv-grenzen', $ein($tk, [$hzv($tk, [$o => '0004 0005']), $vq('0000', '2026-1', 'hzv', $aok)])) && !$da('hzv-grenzen', $ein($tk, [$hzv($tk, [$o => '3101']), $vq('3101', '2026-1', 'hzv', $tk), $vq('3101', '2026-2', 'hzv', $aok)])), 'Grenzen nach einem Vertragswechsel');
// 01731 einmal im Kalenderjahr: nur, was an diesem Vertrag steht; „letzte“ nennt keinen Vertrag
foreach ([$aok, $ek, $bkk, $tk, $bahn] as $v) check(str_contains($grund('hzv-grenzen', $ein($v, [$hzv($v, [$o => '01731']), $vq('01731', '2026-1', 'hzv', $v)])), '01731 höchstens 1-mal im Kalenderjahr') && !$da('hzv-grenzen', $ein($v, [$hzv($v, [$o => '01731'])], ['letzte' => ['01731' => ['2026-02', '2026-10']]])) && !$da('hzv-grenzen', $ein($v, [$hzv($v, [$o => '01731']), $vq('01731', '2026-1')])), "$v: 01731 im Kalenderjahr");
check($g($tk, [$o => '01731 0005']) === '' && str_contains($g($ek, [$o => '01731 0005']), '01731 nicht neben 0004 oder 0005') && str_contains($g($ek, [$o => '01101 0005']), 'grundsätzlich') && str_contains($g($bkk, [$o => '01100 0005']), 'grundsätzlich') && str_contains($g($ikk, [$o => '01100 01101']), '01100, 01101 nicht zusammen'), '01731 und Unzeit neben Zielauftrag je Vertrag');
// Vertretung neben der Grundpauschale: eine Frage, nicht zwei; steht mehr da, bleiben beide
check($da('hzv-partner-vertretung', $ein($aok, [$hzv($aok, [$o => '0000 0004 0005'])])) && !$da('hzv-grenzen', $ein($aok, [$hzv($aok, [$o => '0000 0004 0005'])])) && $da('hzv-grenzen', $ein($aok, [$hzv($aok, [$o => '0000 0004 0005 1413 1413'])])), 'Grenzen schweigen neben derselben Frage');
// Wohin: HZV-Ziffern ohne Wiederholung, Widersprüche der Quellen nennen beide Plätze
foreach ([[$tk, '01732', 'über die HZV: 01732 oder 01732B'], [$ek, '01411H', '01411H (dort 1410 mit 1410Z)'], [$bahn, '01641', 'die Quellen nennen Verschiedenes: 01641 (1641 oder 1640)'], [$ikk, '03062', '03062 (Pauschale oder 1417)'], [$bahn, '03220', 'in der Pauschale: 03220']] as [$v, $zi, $satz]) check(str_contains($x = $grund('hzv-kranz-kv', $ein($v, [$ebm([$o => $zi])])), $satz), "$v $zi: $x");
check(!$da('hzv-kranz-kv', $kv([$ebm([$o => '03000'])], ['hzv' => [[$aok, 'aktiv', '2024-1'], [$tk, 'aktiv', '2026-4']]])), 'Kranz: zwei aktive Verträge, keine Frage');
foreach (['89116A', '89116B', '89116Z'] as $zi) check($da('hzv-kranz-hzv', $ein($bahn, [$hzv($bahn, [$o => $zi])])), "BAHN-BKK: $zi läuft über die KV");
check(str_contains($eins('hzv-kranz-kv', $ein($ikk, [$ebm([$o => '89111'])]))[0]['warum'], 'brauchen aber einen Eintrag') && !str_contains($eins('hzv-kranz-kv', $ein($aok, [$ebm([$o => '89111'])]))[0]['warum'], 'Eintrag'), 'IKK: Impfungen brauchen trotzdem einen Eintrag');
foreach (['hzv-kranz-kv', 'hzv-kranz-hzv', 'hzv-grenzen', 'hzv-bkk-besuch', 'hzv-bkk-neben'] as $k) check(isset($regel[$k]['kurz']), "$k: eigener Satz für das Fenster am PC");
// ---- Neben 0001 und 0002 dort fragen, wo beides nebeneinander erlaubt ist; Kontakte richtig zählen
check($da('hzv-grundpauschale-kontakt', $ein($tk, [$hzv($tk, [$o => '0001'])])) && !$da('hzv-grundpauschale-kontakt', $ein($bkk, [$hzv($bkk, [$o => '0001'])])) && $da('hzv-grundpauschale-fehlt', $ein($ek, [$hzv($ek, [$o => '0002 35100 @persoenlich'])])) && !$da('hzv-grundpauschale-fehlt', $ein($aok, [$hzv($aok, [$o => '0002 35100 @persoenlich'])])), 'Grundpauschale neben 0001 und 0002 je Vertrag');
check(!$da('hzv-nicht-da', $ein($ikk, [$hzv($ikk, [$o => '3250'])])) && !$da('hzv-chroniker-fehlt', $ein($ikk, [$hzv($ikk, [$o => '32025']), $vq('0003', '2026-3', 'hzv', $ikk)])) && $da('hzv-chroniker-fehlt', $ein($ikk, [$hzv($ikk, [$o => '03240']), $vq('0003', '2026-3', 'hzv', $ikk)])), 'IKK: 3250 und 03240 sind Kontakte, Labor nicht');

// ---- Texte: immer eine Frage, höchstens zwei kurze Sätze, keine Aufforderung, amtliche Quelle
foreach ($regel as $k => $r) {
    $teile = preg_split('/(?<=[.?!])\s+(?=[A-ZÄÖÜ0-9])/u', preg_replace('/(\bNr\.) |(\d\.) (?=Januar|Oktober|September|Geburtstag)/u', '$1$2', $r['frage']));
    check(str_contains($r['frage'], '?') && count($teile) <= 2 && mb_strlen($r['frage']) <= 150, "$k: Frage in höchstens zwei Sätzen");
    check(!preg_match('/\bbitte (eintragen|entfernen|ergänzen|abrechnen)|\b(du|dein|dich)\b|vergessen|optimier|mehr Geld|€/iu', $r['frage'] . ' ' . $r['warum']), "$k: keine Aufforderung");
    check(preg_match('/EBM|KVB|KBV|GOÄ|HZV|Anlagen? 3|Keine Abrechnungsregel/u', $r['quelle']) === 1, "$k: Quelle");
    check(!$r['an'] || $r['sicher'] === 'belegt', "$k: nur Belegtes ist eingeschaltet"); check(!$r['an'] || mb_strlen($r['frage']) <= 84, "$k: passt in eine Zeile");
    check(!array_intersect($r['um'] ?? [], $paket['nie']), "$k fragt nie nach dem, was die KVB selbst zusetzt");
}
check(count($regel) === 207 && count($an) === 192, 'Zahl der Regeln: ' . count($regel) . ', ' . count($an));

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
check(count($werk) - count($still) === 150, 'arbeitende Regeln ohne Zusatzangaben: ' . (count($werk) - count($still)));
printf("Hinweise je Patient: in Ordnung (%d Regeln, 10 000 Patienten in %.1f s).\n", count($an), $sek);
