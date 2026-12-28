<?php
declare(strict_types=1);
// Erfundene Liste der DMP-Datenstelle („Reminder“) im Aufbau der echten: Brief, Abschnitte über mehrere Seiten, Abkürzungen. Alle Personen, Nummern und Kassen sind ausgedacht, keine davon gibt es.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';

/** Text an festen Stellen, Helvetica 8 Punkt, A4 quer im Kleinen: je Seite Zeilen aus [x, Text] */
function aw_spaltenpdf(array $seiten): string {
    $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>']; $kinder = []; $n = 4;
    foreach ($seiten as $s) {
        $t = "BT /F1 8 Tf\n"; $y = 800; foreach ($s as $z) { foreach ($z as [$x, $w]) $t .= "1 0 0 1 $x $y Tm (" . addcslashes((string)mb_convert_encoding($w, 'Windows-1252', 'UTF-8'), '()\\') . ") Tj\n"; $y -= 11; } $t .= 'ET';
        $o[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . ($n + 1) . ' 0 R >>'; $o[$n + 1] = '<< /Length ' . strlen($t) . " >>\nstream\n$t\nendstream"; $kinder[] = "$n 0 R"; $n += 2;
    }
    $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kinder) . '] /Count ' . count($kinder) . ' >>'; ksort($o); $pdf = "%PDF-1.4\n"; $ab = [];
    foreach ($o as $i => $x) { $ab[$i] = strlen($pdf); $pdf .= "$i 0 obj\n$x\nendobj\n"; }
    $x = strlen($pdf); $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n"; foreach ($ab as $a) $pdf .= sprintf("%010d 00000 n \n", $a);
    return $pdf . "trailer\n<< /Size " . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
}

/** Verzeichnis des Tests: Nummer → [Vorname, Nachname, Geburtsdatum] */
const AW_DS_LEUTE = [
    '81001' => ['Hanna', 'Müster', '1951-02-14'], '81002' => ['Karl', 'Beispielmann', '1948-06-03'], '81003' => ['Otto', 'Skizzler', '1939-12-05'], '81004' => ['Dieter', 'Fiktiv', '1953-01-23'], '81005' => ['Uwe', 'Leerzeile', '1969-01-30'],
    '81006' => ['Wolfhard', 'von der Erfindung', '1944-04-04'], '81007' => ['Änne', 'Groß-Attrappe', '1960-10-10'], '81008' => ['Lena', 'Doppelt', '1970-07-07'], '81009' => ['Lena', 'Doppelt', '1970-07-07'], '81010' => ['Rosa', 'Vertippt', '1955-05-05'],
    '81011' => ['Jörg', 'Schablone', '1949-09-09'], '81012' => ['Ida', 'Blindtext', '1947-03-03'],
];
/** Zeilen der Vorgabe: [Name, Geburtsdatum, Typ, Tag, letzte Spalte, Kasse?, Kennzeichen?] je Abschnitt; anderes Kennzeichen = andere Versichertennummer trotz gleichen Namens */
function aw_ds_zeilen(): array {
    return [
        'te' => [['Müster,Hanna', '14.02.1951', 'ED AB', '02.11.2026', '', 'bkkx']],
        'ed' => [['Beispielmann,Karl', '03.06.1948', 'TE D2', '13.10.2026', 'ED fehlt'], ['Schablone,Jörg', '09.09.1949', 'FD KHK', '14.10.2026', '3f'], ['Blindtext,Ida', '03.03.1947', 'FD BK', '15.10.2026', '3g']],
        'erwartet' => [['Skizzler,Otto Emil', '05.12.1939', 'FD D2', '21.05.2026', 'Ausschr. droht!'], ['Skizzler,Otto Emil', '05.12.1939', 'FD KHK', '21.08.2026', ''], ['Fiktiv,Dieter', '23.01.1953', 'ED OST', '14.08.2026', ''], ['von der Erfindung,Dr. Wolfhard', '04.04.1944', 'FD CO', '01.07.2026', '', 'BKK Muster West'],
            ['Gross-Attrappe,Aenne', '10.10.1960', 'FD D1', '02.07.2026', ''], ['Doppelt,Lena', '07.07.1970', 'FD AB', '03.07.2026', ''], ['Vertippt,Rosa', '06.05.1955', 'FD OS', '06.07.2026', 'Ausschr. droht!'], ['Niemand,Nils', '01.01.1950', 'FD BK', '07.07.2026', '']],
        'eingegangen' => [['Leerzeile,Uwe', '30.01.1969', 'FD KHK', '13.10.2026', '4/2026'], ['Leerzeile,Uwe', '30.01.1969', 'FD D2', '29.09.2026', '3/2026'], ['Müster,Hanna', '14.02.1951', 'ED CO', '12.10.2026', '4/2026']],
    ];
}
/**
 * @param array{lanr?:string, bsnr?:string, arzt?:string, tag?:string, bis?:string, quartal?:string, zeilen?:array<string,list<array>>, falsch?:string, je_seite?:int, abk?:bool, hnr?:bool, titel?:array<string,string>, ohne_summe?:string, seiten?:bool} $o falsch: Abschnitt, dessen Summe nicht stimmt; je_seite: so viele Zeilen, dann neue Seite
 * @return list<list<list<array{0:int, 1:string}>>> Seiten
 */
function aw_ds_seiten(array $o = []): array {
    $o += ['lanr' => '123456789', 'bsnr' => '987654321', 'arzt' => 'Dr. med. Erika Beispiel', 'tag' => '24.11.2026', 'bis' => '17.11.2026', 'quartal' => '4/2026', 'zeilen' => aw_ds_zeilen(), 'falsch' => '', 'je_seite' => 3, 'abk' => true, 'hnr' => true, 'titel' => [], 'ohne_summe' => '', 'seiten' => true];
    [$n, $j] = explode('/', $o['quartal']); $m = [1 => ['01.01.', '31.03.'], ['01.04.', '30.06.'], ['01.07.', '30.09.'], ['01.10.', '31.12.']][(int)$n]; $x = [30, 80, 195, 245, 310, 385, 435, 490]; $t = static fn(string $w): array => [[30, $w]];
    $titel = $o['titel'] + ['te' => "Folgende Fälle konnten nicht in der Abrechnung berücksichtigt werden.\nBitte erstellen Sie eine Teilnahmeerklärung für (es wurden TE bis Posteingang {$o['bis']}\nberücksichtigt):", 'ed' => "Bitte erstellen Sie eine Erstdokumentation für:\n•   ED fehlt: Die dazugehörige Erstdokumentation fehlt.\n•   3f: Für die Folgedokumentation liegt eine ungültige Erstdokumentation vor.\n•   3g: Für die Folgedokumentation fehlt die dazu passende Erstdokumentation.",
        'erwartet' => "Erinnerung an erwartete Dokumentationen.\nBitte erstellen Sie für das Quartal {$o['quartal']} (Datum {$m[0]}-{$m[1]}$j) eine Folgedokumentation für:\nAusschr.droht!: Erinnerung an einen noch zu dokumentierenden Patienten, für den eine Ausschreibung durch\ndie Krankenkasse droht", 'eingegangen' => 'Übersicht der seit dem letzten Reminder eingegangenen Dokumentationen'];
    $kopf = [$t('Disease Management Programme (DMP)'), $t("{$o['arzt']} (LANR: {$o['lanr']})"), [[430, "Liste erstellt am {$o['tag']}"]]];
    $seiten = [[$t('Disease Management Programme (DMP)'), $t('Reminder (Quartalsende)'), $t("für die LANR {$o['lanr']} und BSNR {$o['bsnr']}"), $t('Sehr geehrte Damen und Herren,'), $t('Bitte erstellen Sie die fehlenden Dokumentationen möglichst bald.'), $t('DMP-Datenstelle Bayern')]]; $s = $kopf; $frei = $o['je_seite']; $lfd = 0; $wer = [];
    foreach ($o['zeilen'] as $ab => $l) {
        foreach (explode("\n", $titel[$ab]) as $z) $s[] = $t($z);
        $spalten = [[$x[1] + 60, 'Patient / Versicherter'], [$x[6], 'Dokumentation']]; $namen = array_map(static fn(int $i, string $w): array => [$x[$i], $w], range(0, 6), ['BSNR', 'Name, Vorname', 'Geb.datum', 'Versichertennr.', 'Kasse', 'Typ', 'Datum']); if ($ab !== 'te') $namen[] = [$x[7], $ab === 'eingegangen' ? 'Quartal' : 'Grund']; array_push($s, $spalten, $namen); $summe = [];
        foreach ($l as $z) {
            if ($frei === 0) { $seiten[] = $s; $s = [...$kopf, $spalten, $namen]; $frei = $o['je_seite']; }
            [$name, $geb, $typ, $tag, $dazu] = $z; $s[] = array_values(array_filter([[$x[0], $o['bsnr']], [$x[1], $name], [$x[2], $geb], [$x[3], chr(65 + ($wer[$z[6] ?? "$name|$geb"] ??= count($wer)) % 26) . '000000000'], [$x[4], $z[5] ?? 'AOK'], [$x[5], $typ], [$x[6], $tag], [$x[7], $dazu]], static fn(array $y): bool => $y[1] !== '')); $frei--; $lfd++;
            if ($o['hnr'] && $lfd % 4 === 0) $s[] = [[430, 'HNR: 1234567']]; $art = substr($typ, 0, 2); $summe[$art] = ($summe[$art] ?? 0) + 1;
        }
        ksort($summe); if ($o['falsch'] === $ab) $summe[array_key_first($summe)]++; if ($o['ohne_summe'] !== $ab) foreach ($summe as $art => $n) $s[] = $t("Anzahl $art: $n");
    }
    $seiten[] = $s;
    if ($o['abk']) $seiten[] = [...$kopf, $t('Abkürzungen'), $t('ED   Erstdokumentation'), $t('FD   Folgedokumentation (= Verlaufsdokumentation)'), $t('TE   Teilnahmeerklärung'), $t('AB   Asthma bronchiale'), $t('BK   Brustkrebs'), $t('CO   COPD'), $t('D1   Diabetes mellitus Typ 1'), $t('D2   Diabetes mellitus Typ 2'), $t('KHK   Koronare Herzkrankheit'), $t('OS   Osteoporose')];
    if ($o['seiten']) foreach ($seiten as $i => $s) if ($i > 0 || $o['seiten'] === 'alle') $seiten[$i][] = [[430, 'Seite ' . ($i + 1) . ' von ' . count($seiten)]];
    return $seiten;
}
function aw_datenstelle(array $o = []): string { return aw_spaltenpdf(aw_ds_seiten($o)); }

/** Diese Leute ins Verzeichnis des Tests; $ohne: Nummern, die fehlen @param list<string> $ohne */
function aw_ds_verzeichnis(string $ordner, array $ohne = []): void {
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    PraxisherzPatienten::$ordner = $ordner; PraxisherzPatienten::verzeichnis(); $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = $ordner; $v::$nurLesen = false; $v::zuruecksetzen();
    foreach (AW_DS_LEUTE as $nr => [$vor, $nach, $geb]) if (!in_array((string)$nr, $ohne, true) && $v::nachPatientennummer((string)$nr) === null) $v::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => implode('.', array_reverse(explode('-', $geb))), 'nummer' => (string)$nr], 'patient', 'Test');
    $v::zuruecksetzen(); $v::$nurLesen = true; PraxisherzPatienten::$ordner = null;
}
