<?php
declare(strict_types=1);
// Erfundene Statistikdateien im Aufbau der T2med-Exporte (UTF-8 mit BOM, CRLF, „;“, Dezimalkomma). Zahlen, Kürzel, LANR und BSNR sind ausgedacht; Beträge sind keine echten Vergütungen.
// Aufruf auf der Kommandozeile schreibt tests/beispiele/*.csv neu.

/** Betrag je Eintrag in Milliardstel Euro × Anzahl, exakt als Text mit Komma */
function aw_geld(int $nano): string { $t = sprintf('%d,%09d', intdiv($nano, 1000000000), $nano % 1000000000); return rtrim(rtrim($t, '0'), ','); }

/** Wie oft jede Ziffer steht: [Ziffer/Vertrag…, Text, Anzahl heute, Anzahl vorher, Milliardstel je Eintrag] */
const AW_EBM = [
    ['03001', 'Versichertenpauschale bis 4. Lebensjahr', 21, 24, 10111111111], ['03002', 'Versichertenpauschale 5. bis 18. Lebensjahr', 96, 101, 10111111111], ['03003', 'Versichertenpauschale 19. bis 54. Lebensjahr', 402, 388, 10111111111],
    ['03004', 'Versichertenpauschale 55. bis 75. Lebensjahr', 421, 402, 10111111111], ['03005', 'Versichertenpauschale ab 76. Lebensjahr', 244, 236, 10111111111],
    ['03040', 'Vorhaltung der zur Erfüllung von Aufgaben der hausärztlichen Grundversorgung notwendigen Strukturen', 1184, 1151, 11222222222],
    ['03220', 'Zuschlag für die Behandlung und Betreuung eines Patienten mit mindestens einer lebensverändernden chronischen Erkrankung', 612, 634, 10333333333], ['03221', 'Zuschlag für die intensive Behandlung chronisch Kranker', 455, 471, 5123456789],
    ['03220H', 'Zuschlag chronische Erkrankung (Heim)', 14, 12, 10333333333], ['03230', 'Problemorientiertes ärztliches Gespräch, das aufgrund von Art und Schwere der Erkrankung erforderlich ist', 398, 512, 12307712345], ['03230V', 'Problemorientiertes ärztliches Gespräch (Video)', 9, 6, 12307712345],
    ['03321', 'Belastungs-Elektrokardiographie', 34, 31, 20123456789], ['03322', 'Aufzeichnung eines Langzeit-EKG', 42, 47, 5111111111], ['03324', 'Langzeit-Blutdruckmessung', 77, 71, 6222222222], ['03330', 'Spirographische Untersuchung', 0, 46, 6333333333],
    ['03360', 'Hausärztlich-geriatrisches Basisassessment', 62, 60, 11444444444], ['03362', 'Hausärztlich-geriatrischer Betreuungskomplex', 58, 59, 18555555555], ['01410', 'Besuch eines Kranken', 64, 59, 21666666666], ['01413', 'Besuch eines weiteren Kranken', 71, 66, 9777777777],
    ['01732', 'Gesundheitsuntersuchung bei Erwachsenen', 96, 71, 31888888888], ['01745', 'Früherkennungsuntersuchung auf Hautkrebs', 58, 55, 24999999999], ['01746', 'Zuschlag Hautkrebs-Früherkennung', 24, 0, 19123123123], ['01737', 'Ausgabe und Weiterleitung eines Stuhlprobenentnahmesystems', 33, 29, 5432109876],
    ['02300', 'Kleinchirurgischer Eingriff I und/oder primäre Wundversorgung', 27, 25, 6543210987], ['02310', 'Behandlung sekundär heilender Wunden', 19, 22, 21098765432], ['33012', 'Sonographische Untersuchung der Schilddrüse', 41, 43, 8123456789], ['33042', 'Sonographische Untersuchung des Abdomens', 118, 104, 13123456789],
    ['35100', 'Differentialdiagnostische Klärung psychosomatischer Krankheitszustände', 142, 139, 19191919191], ['35110', 'Verbale Intervention bei psychosomatischen Krankheitszuständen', 87, 121, 19191919191], ['30130', 'Hyposensibilisierungsbehandlung', 52, 49, 9898989898],
    ['89102A', 'Impfung, erste Dosis', 38, 33, 7575757575], ['89112', 'Grippeimpfung', 12, 9, 7575757575], ['32025', 'Glucose', 210, 204, 1010101010], ['32004', 'Kennnummer', 61, 12, 0], ['88192', 'Kennnummer', 330, 301, 0], ['99873T', 'Kennnummer', 17, 11, 0],
];
/** Was für „Dazu kommt voraussichtlich“ nötig ist: Fälle, Kennnummern und Leistungen ohne Betrag. Die 03040 fehlt dann, wie in echten Dateien. */
const AW_EBM_DAZU = [
    ['03100', 'Versorgungspauschale', 210, 200, 9111111111], ['03110', 'Versichertenpauschale im Folgequartal', 40, 38, 3111111111], ['88230', 'Kennnummer', 38, 36, 0], ['88220', 'Kennnummer', 24, 20, 0], ['88194', 'Kennnummer', 402, 398, 0], ['03062', 'Besuch durch die NäPa', 26, 22, 18111111111], ['03063', 'Mitbesuch durch die NäPa', 9, 8, 12111111111],
    ['88349B', 'COVID-19-Impfung', 44, 40, 0], ['99340', 'Kennnummer', 1, 1, 0], ['40220', 'Wegepauschale', 22, 20, 0], ['37100', 'Zuschlag Pflegeheim', 9, 9, 14111111111], ['01450', 'Zuschlag Videosprechstunde', 24, 20, 5111111111],
];
const AW_HZV = [
    ['AOK_BY_HZV_S15', '0000', 'Arzt-Patienten-Kontakt', 812, 790, 0], ['AOK_BY_HZV_S15', '0003', 'Zuschlag chronische Erkrankung', 231, 226, 15151515151], ['AOK_BY_HZV_S15', '1410', 'Besuch', 44, 41, 35353535353], ['AOK_BY_HZV_S15', '2310', 'Behandlung chronischer Wunden', 12, 14, 22222222222],
    ['AOK_BY_HZV_S15', '03360', 'Geriatrisches Basisassessment', 26, 44, 17171717171], ['AOK_BY_HZV_S15', '01732', 'Gesundheitsuntersuchung', 47, 45, 40404040404], ['AOK_BY_HZV_S15', '33042', 'Sonographie Abdomen', 51, 34, 21212121212], ['AOK_BY_HZV_S15', '35110', 'Verbale Intervention', 39, 37, 23232323232],
    ['BKK_BY_HZV', '0000', 'Arzt-Patienten-Kontakt', 266, 251, 0], ['BKK_BY_HZV', '0003', 'Chronikerzuschlag', 72, 70, 14141414141], ['BKK_BY_HZV', '03240', 'Geriatrisches Basisassessment', 11, 10, 17171717171], ['BKK_BY_HZV', '02310', 'Wundbehandlung', 9, 8, 22222222222],
    ['EK_BY_HZV_S12', '0000', 'Arzt-Patienten-Kontakt', 341, 330, 0], ['EK_BY_HZV_S12', '0003', 'Chronikerzuschlag', 98, 95, 14141414141], ['EK_BY_HZV_S12', '1417', 'Besuch durch VERAH', 21, 19, 20202020202], ['TK_HZV', '0000', 'Arzt-Patienten-Kontakt', 187, 183, 0], ['TK_HZV', '01410', 'Besuch', 11, 9, 35353535353],
    ['SI_IKK_HZV', '0000', 'Arzt-Patienten-Kontakt', 44, 39, 0], ['BKK_BAHN_HZV', '0000', 'Arzt-Patienten-Kontakt', 15, 16, 0],
];
const AW_GOAE = [
    ['1', 'Beratung, auch mittels Fernsprecher', 'GOÄ', '2,3', 133, 128, 10720000000], ['3', 'Eingehende, das gewöhnliche Maß übersteigende Beratung ', 'GOÄ', '2,3', 61, 58, 20110000000], ['5', 'Symptombezogene Untersuchung', 'GOÄ', '2,3', 84, 87, 10720000000], ['7', 'Vollständige körperliche Untersuchung', 'GOÄ', '2,3', 47, 44, 21450000000],
    ['7', 'Vollständige körperliche Untersuchung', 'GOÄ', '3,5', 3, 2, 32640000000], ['410', 'Ultraschalluntersuchung eines Organs', 'GOÄ', '2,3', 29, 27, 26810000000], ['420', 'Ultraschalluntersuchung von bis zu drei weiteren Organen', 'GOÄ', '2,3', 71, 66, 10720000000],
    ['1', 'Beratung, auch mittels Fernsprecher', 'KVB I-III', '1,9', 12, 13, 8860000000], ['7', 'Vollständige körperliche Untersuchung', 'POST - B', '2,2', 4, 4, 20520000000], ['5', 'Symptombezogene Untersuchung', 'STANDARDTARIF', '1,8', 3, 2, 8390000000],
    ['Amp VitC', 'Infusion Vitamin C', 'IGEL', '1', 26, 18, 25000000000], ['269a', 'Akupunktur', 'IGEL', '2,3', 14, 15, 46920000000], ['W1', 'Attest', 'IGEL', '1', 31, 29, 10000000000],
];

/** @param 'ebm'|'hzv'|'goae' $art; $vorher: die Zahlen des Vergleichsquartals; $faktor: alles in Prozent davon; $aerzte: Kürzel => Anteil in Prozent; $dazu: EBM mit AW_EBM_DAZU */
function aw_beispiel(string $art, bool $vorher = false, int $faktor = 100, array $aerzte = ['EB' => 61, 'MM' => 39], bool $dazu = false): string {
    $kopf = ['ebm' => 'Ziffer;Leistungstext;Anzahl;Wert;Summe;Wert (€);Summe (€)', 'hzv' => 'Vertrag;Ziffer;Leistungstext;Anzahl;Betrag;Summe', 'goae' => 'Ziffer;Leistungstext;Anzahl;Abr.-Art;Wert;Faktor;Summe;Cent/Punkt;Wert (€);Sachkosten (€);Summe (€)'][$art] . ($art === 'goae' ? '' : ';VersichertenStatusM;VersichertenStatusF;VersichertenStatusR');
    foreach (array_keys($aerzte) as $i => $a) $kopf .= ";Arztrolle: $a(99999990" . ($i + 1) . ')';
    $kopf .= ';Beh.-Ort: HP(999999900)' . ($art === 'goae' ? ';PAG: Beispielkasse' : '') . ';Benutzer: eb;Benutzer: cm;Benutzer: Gelöschter Benutzer';
    $z = [$kopf];
    foreach (['ebm' => $dazu ? [...array_filter(AW_EBM, static fn(array $x): bool => $x[0] !== '03040'), ...AW_EBM_DAZU] : AW_EBM, 'hzv' => AW_HZV, 'goae' => AW_GOAE][$art] as $p) {
        $nano = array_pop($p); $alt = array_pop($p); $neu = array_pop($p);
        $n = intdiv(($vorher ? $alt : $neu) * $faktor, 100);
        if ($n === 0) continue;
        $teile = []; $rest = $n; $letzter = array_key_last($aerzte);
        foreach ($aerzte as $a => $prozent) { $x = $a === $letzter ? $rest : intdiv($n * $prozent, 100); $teile[] = $x; $rest -= $x; }
        // Der Rückgang beim Gespräch (03230) liegt vor allem bei einer Person
        if (($p[0] ?? '') === '03230' && count($teile) === 2 && $faktor === 100) $teile = $vorher ? [263, 249] : [241, 157];
        $eb = intdiv($n * 2, 3);
        $z[] = implode(';', [...match ($art) {
            'ebm' => [$p[0], $p[1], $n, 100, $n * 100, aw_geld($nano), aw_geld($nano * $n), intdiv($n, 2), intdiv($n, 5), $n - intdiv($n, 2) - intdiv($n, 5)],
            'hzv' => [$p[0], $p[1], $p[2], $n, aw_geld($nano), aw_geld($nano * $n), intdiv($n, 2), intdiv($n, 5), $n - intdiv($n, 2) - intdiv($n, 5)],
            default => [$p[0], $p[1], $n, $p[2], 100, $p[3], $n * 100, '5,82873', aw_geld($nano), '0', aw_geld($nano * $n)],
        }, ...$teile, $n, ...($art === 'goae' ? [intdiv($n, 10)] : []), $eb, $n - $eb, 0]);
    }
    return "\xEF\xBB\xBF" . implode("\r\n", $z) . "\r\n";
}
if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) foreach (['ebm', 'hzv', 'goae'] as $a) file_put_contents(__DIR__ . "/beispiele/$a.csv", aw_beispiel($a));
