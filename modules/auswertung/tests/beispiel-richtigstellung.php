<?php
declare(strict_types=1);
// Erfundene Richtigstellungsmitteilung im Aufbau der echten. Alle Personen, Zahlen und Kennungen bis auf die fünf Ziffern der Regelart sind ausgedacht; die Summen gehen auf.
require_once __DIR__ . '/beispiel-bescheide.php';

/** Personen der Mitteilung: Nummer → [Vorname, Nachname, Geburtsdatum]; was davon im Verzeichnis steht, bestimmt der Test */
const AW_RICHTIG_LEUTE = [
    '71001' => ['Hedwig', 'Müßiggang', '1941-03-08'], '71002' => ['Korbinian', 'Übelhör', '1950-07-19'], '71003' => ['Anna Maria', 'Zwirnstein', '1962-11-02'], '71004' => ['Anna Lena', 'Zwirnstein', '1962-11-02'],
    '71005' => ['Wolfhard', 'von Hohenlinden-Schachtelhalm', '1938-01-27'], '71006' => ['Traudl', 'Kesselflick', '1957-05-30'], '71007' => ['Jürgen Paul', 'Drahtbürst', '1949-09-14'], '71008' => ['Gisela', 'Lampenfuß', '1966-12-24'], '71009' => ['Gisela', 'Lampenfuß', '1966-12-24'],
];
const AW_RICHTIG_HZV = "wird gestrichen, weil nach den der KVB\nvorliegenden Daten der Patient in der HZV eingeschrieben ist. Die Partner der Selektivverträge haben\nGebührenordnungspositionen definiert, die bei einem im Hausarztvertrag eingeschriebenen Patienten nicht über die\nKVB abgerechnet werden dürfen.";

/** Zeile einer Regel; steht im Namen ein Umbruch, kommt der Rest in die nächste Zeile */
function aw_rzeile(string $kasse, string $name, string $geb, string $gop, int $cent): string {
    [$n, $rest] = explode("\n", $name . "\n"); $z = str_pad("   $kasse", 24) . $n; $z .= str_repeat(' ', max(1, 62 - mb_strlen($z))) . $geb; $z .= str_repeat(' ', max(1, 88 - mb_strlen($z))) . $gop;
    return aw_sp($z, [[aw_eu($cent) . ' €', 138]]) . "\n" . ($rest !== '' ? str_repeat(' ', 24) . $rest . "\n" : '');
}
function aw_rsumme(int $cent, string $was = 'Summe:'): string { return aw_sp(str_repeat(' ', 100) . $was, [[aw_eu($cent) . ' €', 138]]) . "\n"; }
/**
 * @param array{quartal?:string, datum?:string, regeln?:list<array{0:string, 1:string, 2:?list<array>, 3?:int}>, alle?:list<array>, falsch?:int, umbruch?:string, bsnr?:string} $o
 * regeln: Kennung, Text, Zeilen [Kasse, Name, Geburtsdatum, Ziffern, Cent], Summe ohne Zeilen; umbruch: vor dieser Zeile einer Regel („Kennung:Nr“) beginnt eine neue Seite
 */
function aw_richtigstellung(array $o = []): string {
    $o += ['bsnr' => '999999901', 'quartal' => '2/2026', 'datum' => '19.08.2026', 'falsch' => 0, 'umbruch' => 'HO90002:1', 'regeln' => aw_rregeln(), 'alle' => [['73999', 'BKK Musterwerk', 'Drahtbürst, Jürgen', '14.09.1949', ''], ['73998', 'Schneckenbühl', 'Quastenberg, Eberhardine', '03.09.1962', '']]];
    [$n, $j] = explode('/', $o['quartal']); $seiten = ['']; $nr = 0; $gesamt = 0;
    $kopf = static fn(): string => 'Richtigstellungsmitteilung' . str_repeat(' ', 48) . "Betriebsstättennummer {$o['bsnr']}\n" . str_repeat(' ', 90) . "Quartal    {$o['quartal']}\n" . str_repeat(' ', 80) . "Datum des Honorarbescheides\n" . str_repeat(' ', 91) . "Seite   1 von 9\n\n\n";
    $tab = "  Kasse                 Patientenname                         Geb.Datum             Zugefügte (+) und              Korrekturbetrag\n" . str_repeat(' ', 84) . "berichtigte (-) GOP\n\n"; $fuss = "$j$n - 00 - Richtigstellungsmitteilung" . str_repeat(' ', 70) . "{$o['datum']} 17:24:39\n";
    $seiten[0] = "Richtigstellungsmitteilung\n\n\nPraxis" . str_repeat(' ', 74) . "Betriebsstättennummer {$o['bsnr']}\nDr. med. Balduin Musterarzt" . str_repeat(' ', 60) . "Quartal    {$o['quartal']}\nPhantasieweg 1\n99999 Beispielstadt\n\nIhre o.g. Abrechnung wurde geprüft und wie folgt sachlich-rechnerisch berichtigt.\n\n$tab";
    foreach ($o['regeln'] as $r) {
        $seiten[$nr] .= "{$r[0]}: {$r[1]}\n\n"; $summe = $r[3] ?? 0;
        foreach ($r[2] ?? [] as $i => $z) { if ($o['umbruch'] === "{$r[0]}:$i") { $seiten[$nr] .= $fuss; $seiten[++$nr] = $kopf() . $tab; } $seiten[$nr] .= aw_rzeile(...$z); $summe += $z[4]; }
        $seiten[$nr] .= aw_rsumme($summe) . "\n"; $gesamt += $summe;
    }
    $seiten[$nr] .= aw_rsumme($gesamt + $o['falsch'], 'Gesamtsumme:');
    if ($o['alle']) {
        $seiten[$nr] .= "\nIn den folgenden Fällen wurden alle Leistungen gestrichen.\n\n   SUG Kasse KT-UG            Kassenbezeichnung          Patientenname                       Geb.Datum       VQ\n\n";
        foreach ($o['alle'] as [$k, $b, $name, $geb, $vq]) $seiten[$nr] .= str_pad("  00          $k", 30) . $b . str_repeat(' ', max(2, 27 - mb_strlen($b))) . $name . str_repeat(' ', max(1, 36 - mb_strlen($name))) . $geb . ($vq === '' ? '' : "      $vq") . "\n";
    }
    $seiten[$nr] .= "\n\nDieser Nachweis ist Bestandteil des Honorarbescheides. Es gilt die dort aufgeführte Rechtsmittelbelehrung.\n\n$fuss";
    $f = static fn(string $z, string $t): string => aw_sp('', [[$z, 24]]) . "          $t\n";
    $seiten[] = $kopf() . "999999901\n\nFALLZAHL GESAMTABRECHNUNG\n\n           Anzahl          Bezeichnung\n\n" . $f('1.012', 'Eingereichte Behandlungsscheine') . $f('7', 'Geklammerte Behandlungsscheine') . $f('-9', 'Abgezogene Behandlungsscheine') . $f('3', 'Schneckenbühl, Liselotte') . "\n" . $f('1.003', 'Anzahl der abgerechneten Behandlungsfälle') . "\n\n$fuss";
    return aw_textpdf($seiten);
}
/** @return list<array{0:string, 1:string, 2:?list<array>, 3?:int}> */
function aw_rregeln(): array {
    return [
        ['ZF90001', "Zu jeder abgerechneten und anerkannten GOP 03040 wurde der Zuschlag 03060 einmal zugesetzt. Die\nZusetzung erfolgte bei 412 Patienten.", null, 98000],
        ['HO90001', 'Die Leistungen sind jeweils nur einmal im Behandlungsfall abrechnungsfähig.', [['73101', 'Schneckenbühl, Liselotte', '14.02.1951', '-01732(1x)', -4300], ['73101', 'Kesselflick, Traudl', '30.05.1957', '-03220A(1x)', -1650]]],
        ['ER90001', "Die Leistung wird nur einmal je Patient vergütet (ab\n01.01.2022). Jeder weitere Ansatz wird ersetzt.", [['73101', 'Schneckenbühl, Liselotte', '14.02.1951', '-01648(1x)', -1100], ['73101', 'Schneckenbühl, Liselotte', '14.02.1951', '+01647(1x)', 200]]],
        ['HO90002', 'Die Gebührenordnungspositionen        / der Abrechnungsfall ' . AW_RICHTIG_HZV, [
            ['73101', 'Müßiggang, Hedwig', '08.03.1941', '-03003(1x)', -1500], ['73101', 'Müßiggang, Hedwig', '08.03.1941', '-03230(2x)', -3600], ['73101', 'Uebelhoer, Korbinian', '19.07.1950', '-86901(1x)', -45],
            ['73999', "Hohenlinden-\nSchachtelhalm, Wolfhard", '27.01.1938', '-35110(1x)', -2100], ['73999', 'Zwirnstein, Anna', '02.11.1962', '-03004(1x)', -2200], ['73999', 'Zwirnstein, Anna Lena', '02.11.1962', '-03004(1x)', -2200], ['73101', 'Lampenfuß, Gisela', '24.12.1966', '-03003(1x)', -1500], ['73101', 'Hinterwaldner, Eberhardine', '03.09.1962', '-03003(1x)', -1500]]],
    ];
}
/** Diese Leute ins Verzeichnis des Tests; $ohne: Nummern, die fehlen @param list<string> $ohne */
function aw_richtig_verzeichnis(string $ordner, array $ohne = []): void {
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    PraxisherzPatienten::$ordner = $ordner; PraxisherzPatienten::verzeichnis(); $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = $ordner; $v::$nurLesen = false; $v::zuruecksetzen();
    foreach (AW_RICHTIG_LEUTE as $nr => [$vor, $nach, $geb]) if (!in_array((string)$nr, $ohne, true) && $v::nachPatientennummer((string)$nr) === null) $v::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => implode('.', array_reverse(explode('-', $geb))), 'nummer' => (string)$nr], 'patient', 'Test');
    $v::zuruecksetzen(); $v::$nurLesen = true; PraxisherzPatienten::$ordner = null;
}
