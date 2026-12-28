<?php
declare(strict_types=1);
// Erfundene Bescheide im Aufbau der echten: Abrechnungsnachweis der HÄVG, Honorarzusammenstellung und Bewertung des Zuschlags 03060 der KV. Alle Zahlen, Namen und Nummern sind ausgedacht; die Summen gehen auf.

/** Einfaches PDF aus Textseiten in fester Schreibbreite, damit pdftotext die Spalten wiederfindet. @param list<string> $seiten */
function aw_textpdf(array $seiten): string {
    $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>']; $kinder = []; $n = 4;
    foreach ($seiten as $s) {
        $t = "BT /F1 6 Tf 9 TL 20 820 Td\n"; foreach (explode("\n", $s) as $z) $t .= '(' . addcslashes((string)mb_convert_encoding($z, 'Windows-1252', 'UTF-8'), '()\\') . ") Tj T*\n"; $t .= 'ET';
        $o[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 700 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . ($n + 1) . ' 0 R >>'; $o[$n + 1] = '<< /Length ' . strlen($t) . " >>\nstream\n$t\nendstream"; $kinder[] = "$n 0 R"; $n += 2;
    }
    $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kinder) . '] /Count ' . count($kinder) . ' >>'; ksort($o); $pdf = "%PDF-1.4\n"; $ab = [];
    foreach ($o as $i => $x) { $ab[$i] = strlen($pdf); $pdf .= "$i 0 obj\n$x\nendobj\n"; }
    $x = strlen($pdf); $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n"; foreach ($ab as $a) $pdf .= sprintf("%010d 00000 n \n", $a);
    return $pdf . "trailer\n<< /Size " . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
}
function aw_eu(int $cent): string { return number_format($cent / 100, 2, ',', '.'); }
/** Spalten: [Text, rechter Rand] … */
function aw_sp(string $links, array $rechts): string { $z = $links; foreach ($rechts as [$t, $ende]) $z .= str_repeat(' ', max(1, $ende - mb_strlen($z) - mb_strlen($t))) . $t; return $z; }

/** Namen, Nummern und Orte, die nie gespeichert oder gezeigt werden dürfen */
const AW_GEHEIM = ['Schneckenbühl', 'Liselotte', 'Quastenberg', 'Eberhardine', 'Hinterwaldner', 'Musterarzt', 'Phantasieweg', '99999', 'Beispielstadt', 'DE00999999', '0999991', '999999901', 'X999888777', '14.02.1951', '03.09.1962', '21.08.2026', 'X00PRIVAT0'];
const AW_LEISTUNG = [['P1a Strukturpauschale', 120, 120, 600], ['P2 Kontaktabhängige Grundpauschale', 90, 90, 4300], ['P3 Zuschlag für erhöhten Betreuungsaufwand', 40, 40, 3000], ['Besuch', 7, 6, 3000], ['Langzeit-EKG', 3, 3, 1500],
    ["Verbale Intervention bei psychosomat.\nKrankheitszuständen", 5, 5, 2000], ["Gesundheitsuntersuchung ohne\nHautkrebsscreening (GU35plus)", 6, 6, 3500, 'unten'], ['89138 Impfung, deren Bezeichnung noch in keinem Paket steht', 2, 2, 800]];
const AW_IMPFUNG = [['Influenza (Stand.-Impfung) - Personen über 60 Jahre', 10, 10, 1000]];

/** Obergrenze im Nachweis in Cent: ausgedacht; nur neben den echten Zusatzinhalten die aus dem Paket, damit beide zusammenpassen. */
function aw_obergrenze(): int {
    $d = defined('AW_ZUSATZ') && AW_ZUSATZ !== '' ? json_decode((string)file_get_contents(AW_ZUSATZ . '/hzv/BY/AOK_BY_HZV/hausarzt/2026-4.json'), true) : [];
    foreach ($d as $x) if (is_array($x) && isset($x['obergrenze']['bis'])) return (int)round($x['obergrenze']['bis'] * 100);
    return (int)round(($d['obergrenze']['bis'] ?? 77) * 100);
}

/**
 * @param array{vertrag?:string, buchung?:string, quartal?:string, datum?:string, leistung?:array, alt?:array, impfung?:array, kuerzung?:int, satz?:int, falsch?:int, zeile?:string, listen?:bool, merkmale?:list<string>, frueher?:array<string,int>, eingeschrieben?:int, verah?:int, forderung?:bool, ohne?:string, titel?:string, haevg?:string, lanr?:string, name?:string} $o
 * haevg, lanr, name: Kopf des Nachweises, '' = Nummer fehlt; alt: Zeilen des Quartals davor; falsch: um so viel Cent stimmt eine Zwischensumme nicht; zeile: zusätzliche Zeile der Detailübersicht im Wortlaut
 */
function aw_nachweis(array $o = []): string {
    $o += ['vertrag' => 'AOK Bayern', 'buchung' => 'AOK BY S15', 'quartal' => '2/2026', 'datum' => '14.09.2026', 'leistung' => AW_LEISTUNG, 'alt' => [], 'impfung' => AW_IMPFUNG, 'kuerzung' => 10000, 'satz' => 300, 'falsch' => 0, 'listen' => true, 'merkmale' => ['Hautkrebs-Screening', 'Psychosomatik'], 'frueher' => [], 'eingeschrieben' => 121, 'verah' => 1, 'forderung' => false, 'ohne' => '', 'titel' => '', 'haevg' => '0999991', 'lanr' => '999999901', 'name' => 'Balduin Musterarzt'];
    [$n, $j] = array_map('intval', explode('/', $o['quartal'])); $davor = $n === 1 ? '4/' . ($j - 1) : ($n - 1) . "/$j"; $summe = static fn(array $l): int => array_sum(array_map(static fn(array $x): int => $x[1] * $x[3], $l)); $L = $summe($o['leistung']) + $summe($o['alt']); $I = $summe($o['impfung']);
    $basis = $L + $I - $o['kuerzung'] - array_sum($o['frueher']); $vk = (int)round($basis * $o['satz'] / 10000); $abschlag = $o['forderung'] ? $L + $I : 100000; $rest = $basis - $vk - $abschlag; $gesamt = $L + $I + max(0, -$rest);
    $kopf = "HÄVG-ID:      0999991\nLANR:         999999901\nQUARTAL:      {$o['quartal']}\n\n"; $vers = "Hausarztzentrierte Versorgung {$o['vertrag']}\n(Schiedsspruch 2015)\n"; $fuss = "\n\nDokumentnummer: 1-X00PRIVAT0-15-2026          Seite 1 von 9"; $s = [];
    $b = static fn(string $t, int $c, bool $haben = false): string => aw_sp($t, [[aw_eu($c) . ' €', $haben ? 118 : 95]]) . "\n";
    $s[] = "ABRECHNUNGSNACHWEIS\n$vers   Herrn Dr. med.\n   Balduin Musterarzt\n   Phantasieweg 1\n   99999 Beispielstadt          HÄVG-ID: 0999991\n                      LANR: 999999901\n             VP-ID: X00PRIVAT0\n      Rechnungs- und Leistungsdatum: {$o['datum']}\n\nAbrechnungsnachweis für das Quartal {$o['quartal']}\n"
        . aw_sp('Buchungstext', [['Belastung', 93], ['Gutschrift', 116]]) . "\n\n" . $b("Vertragsleistung HZV {$o['buchung']}", $L, true) . ($I ? $b("Impfung HZV {$o['buchung']}", $I, true) : '') . "\n" . aw_sp('Verwaltungskosten', [[aw_eu($o['satz']) . ' % auf', 60], [aw_eu($basis) . ' €', 74], [aw_eu($vk) . ' €', 95]]) . "\n\n"
        . $b("1. Abschlag für Quartal {$o['quartal']}: Auszahlung im Mai 2026", $abschlag) . implode('', array_map(static fn(string $q, int $c): string => $b("Kürzung aufgrund vertraglicher Obergrenze Q$q", $c), array_keys($o['frueher']), $o['frueher'])) . ($o['kuerzung'] ? $b("Kürzung aufgrund vertraglicher Obergrenze Abrechnungsquartal Q{$o['quartal']}", $o['kuerzung']) : '')
        . "\n" . $b($rest < 0 ? 'Schlussforderung' : 'Schlusszahlung', abs($rest), $rest < 0) . aw_sp('Gesamtsumme', [[aw_eu($gesamt) . ' €', 95], [aw_eu($gesamt) . ' €', 118]]) . "\n\nDie Schlusszahlung in Höhe von " . aw_eu(abs($rest)) . " € wird/wurde auf folgendes Konto überwiesen:\nIBAN: DE00999999\nKontoinhaber: Balduin Musterarzt\n"
        . ($o['kuerzung'] ? "\nIm aktuellen Abrechnungsquartal wurde die Obergrenze für die durchschnittliche Vergütung je eingeschriebenen\nHZV-Versicherten von " . aw_eu(aw_obergrenze()) . " € überschritten.\n" : '') . $fuss;
    $s[] = "VERWALTUNGSKOSTENRECHNUNG\n$vers   Balduin Musterarzt\n" . aw_sp('Verwaltungskosten', [[aw_eu($o['satz']) . ' % auf', 60], [aw_eu($basis) . ' €', 74], [aw_eu($vk) . ' €', 95]]) . $fuss;
    $zeile = static function (array $x): string { $t = explode("\n", $x[0]); $w = [[(string)$x[1], 66], [(string)$x[2], 80], [aw_eu($x[3]) . ' €', 96], [aw_eu($x[1] * $x[3]) . ' €', 116]]; return isset($t[1]) ? (($x[4] ?? '') === 'unten' ? $t[0] . "\n" . aw_sp($t[1], $w) : aw_sp($t[0], $w) . "\n" . $t[1]) : aw_sp($t[0], $w); };
    $spalten = "                                                                Anzahl\nBezeichnung der Abrechnungsposition    Anzahl    Versicherte    Einzelbetrag   Gesamtbetrag\n";
    $s[] = $kopf . "DETAILÜBERSICHT\n$vers\nDetailübersicht Vertragsleistung\n{$spalten}Leistungsquartal {$o['quartal']}\n\n" . implode("\n", array_map($zeile, array_slice($o['leistung'], 0, 4))) . $fuss;      // Seitenwechsel mitten in der Liste
    $s[] = $kopf . "DETAILÜBERSICHT\n$vers\n{$o['titel']}" . implode("\n", array_map($zeile, array_slice($o['leistung'], 4))) . "\n" . (isset($o['zeile']) ? $o['zeile'] . "\n" : '') . aw_sp('Zwischensumme', [[aw_eu($summe($o['leistung']) + $o['falsch']) . ' €', 116]]) . "\n\n"
        . ($o['alt'] ? "Leistungsquartal $davor\n" . implode("\n", array_map($zeile, $o['alt'])) . "\n" . aw_sp('Zwischensumme', [[aw_eu($summe($o['alt'])) . ' €', 116]]) . "\n" : '') . aw_sp('Gesamtsumme', [[aw_eu($L) . ' €', 116]]) . "\n\n"
        . ($I ? "Detailübersicht Impfung\nLeistungsquartal {$o['quartal']}\n" . implode("\n", array_map($zeile, $o['impfung'])) . "\n" . aw_sp('Zwischensumme', [[aw_eu($I) . ' €', 116]]) . "\n" . aw_sp('Gesamtsumme', [[aw_eu($I) . ' €', 116]]) : '') . $fuss;
    $s[] = "ÜBERSICHT BEHANDLUNGSFÄLLE\n$vers\nQuartal     Eingeschriebene   Vertretung   Gesamt   Versicherte\n" . aw_sp($o['quartal'], [['88', 30], ['2', 45], ['90', 60], [(string)$o['eingeschrieben'], 80]]) . "\n" . aw_sp($davor, [['84', 30], ['0', 45], ['84', 60], ['117', 80]]) . $fuss;
    $s[] = "LEISTUNGSBEGRENZUNGEN\n{$vers}Leistungsquartal {$o['quartal']}\nAnzahl der VERAH-Stellen (in BSNR)                    {$o['verah']}" . $fuss;
    if ($o['listen']) {
        $p = static fn(int $nr, string $name, string $geb, string $was, ?int $c): string => aw_sp("$nr   $name", [[$geb, 40], ['X999888777', 54], ['21.08.2026', 67]]) . '   ' . aw_sp($was, $c === null ? [] : [[aw_eu($c) . ' €', 60]]) . "\n";
        $um = "      Um die Leistung 0003 Chroniker-Pauschale abrechnen zu können, muss min. 2 APKs o. 1 APK und 2\n      Besuche durch VERAH im Quartal vorliegen.\n"; $tag = "      Die Leistung ist maximal einmal pro Arzt / Versicherter / Tag abrechenbar\n";
        $s[] = $kopf . "Fehlerhafte Abrechnungspositionen\n$vers\nNr.   Versicherter   geboren   Nummer   Datum   Leistung   Betrag\n" . $p(1, 'Schneckenbühl, Liselotte', '14.02.1951', 'Zuschlag für erhöhten Betreuungsaufwand', 3000) . $um . $p(2, 'Quastenberg, Eberhardine', '03.09.1962', 'Persönlicher Arzt-Patienten-Kontakt', 0) . $tag . $p(3, 'Schneckenbühl, Liselotte', '14.02.1951', 'Persönlicher Arzt-Patienten-Kontakt', 0) . $tag . $fuss;
        $s[] = $kopf . "Fehlerhafte Abrechnungspositionen\n$vers\n" . $p(4, 'Hinterwaldner, Eberhardine', '03.09.1962', 'Eine Leistung für Hinterwaldner', 700) . "      Ein Grund, den niemand kennt, wegen Hinterwaldner.\n" . "Zurückgehaltene Abrechnungspositionen\n" . $p(1, 'Quastenberg, Liselotte', '14.02.1951', 'P1a Strukturpauschale', 600) . "      Rückhaltung: Die Leistung befindet sich in Prüfung beim HÄVG Rechenzentrum\n" . $fuss;
        $s[] = $kopf . "Korrigierte Abrechnungspositionen\n$vers\n" . $p(1, 'Hinterwaldner, Liselotte', '14.02.1951', 'Storno P1a Strukturpauschale', -600) . "      Rückbuchung: Es liegt keine gültige Versicherteneinschreibung mehr vor\n" . $fuss;
    }
    $s[] = "STAMMDATENBLATT\n$vers\nBalduin Musterarzt, Phantasieweg 1, 99999 Beispielstadt\nBankverbindung DE00999999" . $fuss; $i = 0;
    $s[] = "QUALITÄTSMERKMALDATENBLATT\n$vers\nNr.   Bezeichnung                                 gültig ab       bis\n" . implode("\n", array_map(static function (string $t) use (&$i): string { $i++; [$t, $von, $bis] = explode('|', $t . '|01.01.2020|offen'); return aw_sp("$i     $t", [[$von, 80], [$bis, 100]]); }, [...$o['merkmale'], 'Geriatrie', 'Akupunktur|----------|----------', 'Langzeit-EKG|01.01.2015|31.12.2020'])) . $fuss;
    $n = count($s); foreach ($s as $i => $x) $s[$i] = str_replace('Seite 1 von 9', 'Seite ' . ($i + 1) . ' von ' . $n, $x);
    if ($o['ohne'] !== '') $s = array_values(array_filter($s, static fn(string $x): bool => !str_contains($x, $o['ohne'])));      // eine Seite fehlt; die Zählung am Fuß bleibt
    return aw_textpdf(str_replace(['HÄVG-ID:      0999991', 'HÄVG-ID: 0999991', 'LANR:         999999901', 'LANR: 999999901', 'Balduin Musterarzt'], [$o['haevg'] === '' ? '' : 'HÄVG-ID:      ' . $o['haevg'], $o['haevg'] === '' ? '' : 'HÄVG-ID: ' . $o['haevg'], $o['lanr'] === '' ? '' : 'LANR:         ' . $o['lanr'], $o['lanr'] === '' ? '' : 'LANR: ' . $o['lanr'], $o['name']], $s));
}

/** @param array{gop?:list<array{0:string,1:string,2:int,3:int,4:int,5:int}>, sonst?:list<array{0:string,1:string,2:int,3:int,4:int,5:int}>, faelle?:list<int>, mit?:int, falsch?:int, datum?:string, bsnr?:string} $o bsnr '' = fehlt */
function aw_honorar(string $quartal = '2/2026', array $o = []): string {
    $o += ['gop' => [['03003', 'Versichertenpausch', 24, 400, 640000, 640000], ['03230', 'Gespräch Beispielstadt', 24, 120, 180000, 170000], ['01732', 'Gesundheitsunters', 73, 20, 80000, 80000]], 'sonst' => [['01100', 'Unvorherges Inanspr', 24, 2, 5000, 5000]], 'faelle' => [200, 300, 10], 'mit' => 500, 'falsch' => 0, 'datum' => '23.09.2026', 'bsnr' => '999999901'];
    $fuss = "\n\n20262 - 00 - Honorarzusammenstellung                                {$o['datum']} 20:31:33"; $kopf = "Honorarzusammenstellung\n\nDr. med. Balduin Musterarzt\nPhantasieweg 1\n99999 Beispielstadt           Betriebsstättennummer {$o['bsnr']}\n                                 Quartal    $quartal\n\n";
    $sum = static fn(array $l, int $i): int => array_sum(array_column($l, $i)); $g = $sum($o['gop'], 5); $x = $sum($o['sonst'], 5); [$a, $b, $c] = $o['faelle']; $e = intdiv($g, 3); $z = static fn(string $t, int $n, int $c): string => aw_sp($t, [[(string)number_format($n, 0, ',', '.'), 70], [aw_eu($c), 95]]) . "\n";
    $tab = static fn(array $l): string => implode("\n", array_map(static fn(array $r): string => aw_sp("$r[0]   $r[1]", [[(string)$r[2], 45], [(string)$r[3], 60], [aw_eu($r[4]), 80], [aw_eu($r[5]), 100]]), $l)) . "\n" . aw_sp('Gesamtsumme', [[aw_eu(array_sum(array_column($l, 4))), 80], [aw_eu(array_sum(array_column($l, 5))), 100]]);
    return aw_textpdf(["Honorarbescheid\nIrgendein anderes Blatt mit Musterarzt und Quartal 1/2020",
        $kopf . "Zusammenfassung                              Fälle        Honorar\n" . $z('Ersatzkassen', $a, $e) . $z('Regionalkassen', $b, $g - $e) . $z('Zwischenergebnis GKV', $a + $b, $g) . $z('Sonstige Kostenträger', $c, $x) . $z('Gesamtergebnis', $a + $b + $c, $g + $x + $o['falsch']) . "\n" . aw_sp('Fälle mit Honorar', [[(string)$o['mit'], 70]]) . "\n" . aw_sp('*Fallwert', [[aw_eu((int)round(($g + $x) / $o['mit'])), 95]]) . $fuss,
        $kopf . "Übersicht der Auszahlungsquoten\n" . aw_sp('Leistungsart', [['Zuordnung', 60], ['Hausärzte', 80], ['Fachärzte', 100]]) . "\n" . aw_sp('Hausarzt-MGV', [['24', 60], ['94,4444', 80], ['88,0000', 100]]) . "\n" . aw_sp('Einzelleistungsvergütung', [['73', 60], ['100,0000', 80], ['100,0000', 100]]) . "\n" . aw_sp('Pathologie', [['19', 60], ['90,1000', 100]]) . "\n" . aw_sp('Freie Leistungen', [['31', 60], ['100,0000', 80]]) . "\ninnerhalb MGV" . $fuss,
        $kopf . "GKV-Honorar je GOP\nGOP   Kurztext   Zuordnung   Häufigkeit   Gesamtbetrag   Honorar\n" . $tab($o['gop']) . $fuss, $kopf . "SKT-Honorar je GOP\n" . $tab($o['sonst']) . $fuss]);
}
function aw_bewertung(string $quartal = '2/2026', int $falsch = 0, string $bsnr = '999999901'): string {
    $z = static fn(string $t, string $w): string => aw_sp($t, [[$w, 120]]) . "\n";      // 500 Fälle × 48 Punkte = 24.000 abgerechnet; Höchstwert 23.800 − 100 × 34 = 20.400
    return aw_textpdf(["Bewertung des Zuschlags nach GOP 03060, 03060V,\n03061 und 03061V - GKV\n\nDr. med. Balduin Musterarzt\n99999 Beispielstadt\n                         Betriebsstättennummer $bsnr\n                    Quartal    $quartal\n\n1.          Grunddaten\n" . $z('1.1.1       GOP 03060 bzw. 03061', '490') . $z('1.1.2       GOP 03060V bzw. 03061V (bei ausschl. Videosprechstunde)', '10') . $z('1.2.1       GOP 03060', '48,0     Punkte') . "2.          Höchstwert der Praxis\n"
        . $z('2.1         Höchstwert nach EBM', '23.800,0     Punkte') . $z('2.2         Anzahl Selektivverträge - GOP 88192 / 88194', '100       Fälle') . $z('2.3         Höchstwert Praxis (2.1 - (2.2 x 34 Punkte))', number_format(20400 + $falsch, 1, ',', '.') . '     Punkte')
        . $z('3.1         Abgerechnete Gesamtpunktzahl (1.1 x 1.2)', '24.000,0     Punkte') . $z('3.2         Punktzahlüber-/ unterschreitung (3.1 - 2.3)', '3.600,0     Punkte') . $z('3.3         Quote vergütete Gebührenordnungspositionen ((2.3 / 3.1) x 100)', '85,00         %') . "\n20262 - 00 - Bewertung des Zuschlags nach GOP 03060, 03060V, 03061 und 03061V - GKV        23.09.2026 20:28:18"]);
}
