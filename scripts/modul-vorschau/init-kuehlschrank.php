<?php
declare(strict_types=1);
// Vorschau-Daten des QM-Moduls: zwei Kühlschränke mit erfundenen Messwerten alle zehn Minuten über gut vier Monate, eine offene Abweichung und eine
// offene Lücke. Wird von init.php geladen ($ziel, $root und das QM-Modul sind da); eingelesen wird wie im Betrieb über CSV-Dateien.
use PraxisherzQm\{Kuehl, KuehlEingang};

$ksZone = date_default_timezone_get();
date_default_timezone_set('Europe/Berlin');   // wie im Betrieb
if (!is_dir("$ziel/austausch/dokumente_qm")) mkdir("$ziel/austausch/dokumente_qm", 0755, true);
KuehlEingang::$austausch = "$ziel/austausch/dokumente_qm";
if (!Kuehl::liste(true)) {
    $ksAnna = ['login' => 'anna', 'name' => 'Anna Beispiel'];
    $ksJetzt = time();
    $ksHeute = date('Y-m-d', $ksJetzt);
    $ksTag = static fn(int $vor): string => Kuehl::naechsterTag(date('Y-m-d'), -$vor);
    $impf = Kuehl::speichern(0, ['name' => 'Impfstoffkühlschrank', 'symbol' => 'spritze', 'min' => '2', 'max' => '8', 'absender' => 'bericht@example.org', 'kennung' => 'Fühler Impfstoffe']);
    $labor = Kuehl::speichern(0, ['name' => 'Laborkühlschrank', 'symbol' => 'labor', 'min' => '2', 'max' => '8', 'absender' => 'bericht@example.org', 'kennung' => 'Fühler Labor']);
    // Abweichungen: [vor x Tagen, Beginn, höchster Wert, Dauer in Schritten]; die erste bleibt unbeantwortet
    $ksWarm = [$impf => [[4, '12:50', 11.3, 2], [7, '08:10', 9.9, 2], [13, '11:30', 9.2, 1], [26, '07:50', 9.5, 2], [58, '15:20', 9.1, 1], [90, '12:10', 9.6, 2]], $labor => [[17, '09:40', 8.9, 1]]];
    $ksLuecke = [$impf => [[20, '18:00', 7]], $labor => [[2, '22:00', 9]]];
    $ksLesen = static function (int $k, int $vonVor, int $bis, string $name, string $fuehler, float $mitte, bool $mail) use ($ksWarm, $ksLuecke, $ksTag, $ksAnna): void {
        $sonder = [];
        foreach ($ksWarm[$k] as [$vor, $um, $hoch, $n]) for ($i = 0, $a = (int)strtotime($ksTag($vor) . ' ' . $um); $i < $n; $i++) $sonder[$a + $i * 600] = $i === $n - 1 ? $hoch : ($hoch + 8.2) / 2;
        $csv = "Bericht;$fuehler\nDatum;Uhrzeit;$fuehler °C;Raum °C\n";
        for ($z = Kuehl::tagBeginn($ksTag($vonVor)); $z <= $bis; $z += 600) {
            foreach ($ksLuecke[$k] as [$vor, $um, $std]) { $a = (int)strtotime($ksTag($vor) . ' ' . $um); if ($z >= $a && $z < $a + $std * 3600) continue 2; }
            $h = crc32($k . date('ymd', $z)) % 7 / 20;
            $w = $sonder[$z] ?? $mitte + 0.55 * sin($z / 900) + 0.35 * sin($z / 13750) + $h + crc32((string)$z) % 10 / 60;
            $csv .= date('d.m.Y;H:i', $z) . ';' . number_format($w, 1, ',', '') . ';' . number_format(21 + sin($z / 14000), 1, ',', '') . "\n";
        }
        $r = KuehlEingang::annehmen($csv, $name, ['weg' => $mail ? 'mail' : 'hochladen', 'von' => $mail ? 'bericht@example.org' : 'Anna Beispiel', 'wunsch' => $k]);
        if ($r['status'] === 'wartet') KuehlEingang::bestaetigen($r['id'], KuehlEingang::vorschau(KuehlEingang::datei($r['id']))['wahl'], $ksAnna);
    };
    $ksBis = min($ksJetzt - 600, (int)strtotime($ksHeute . ' 06:50')); $ksBis = $ksBis < Kuehl::tagBeginn($ksHeute) + 600 ? $ksJetzt - 600 : $ksBis;
    foreach ([[$impf, 'Fühler Impfstoffe', 5.1], [$labor, 'Fühler Labor', 4.8]] as [$k, $f, $m]) {
        $ksLesen($k, 124, Kuehl::tagBeginn($ksTag(30)) - 600, 'Export ' . $f . '.csv', $f, $m, false);
        $ksLesen($k, 30, $ksBis, 'Bericht ' . $f . '.csv', $f, $m, true);
    }
    foreach (Kuehl::offen() as $e) {
        if ($e['art'] !== 'luecke' && $e['beginn'] > $ksJetzt - 5 * 86400 || $e['art'] === 'luecke' && $e['kuehlschrank'] === $labor) continue;
        Kuehl::$jetzt = $e['bis'] + 5400;
        if ($e['art'] === 'luecke') Kuehl::antworten([$e['id']], ['Strom war ausgefallen'], 'Sicherung wieder eingeschaltet, Anzeige am Gerät 6,1 °C', ['login' => 'ben', 'name' => 'Ben Beispiel']);
        else Kuehl::antworten([$e['id']], ['Tür stand offen, wieder geschlossen'], $e['max'] > 950 ? 'Lieferung eingeräumt' : '', ['login' => 'carla', 'name' => 'Carla Muster']);
    }
    Kuehl::$jetzt = null;
    KuehlEingang::annehmen("%PDF-1.4\n% erfundener Bericht\n", date('Ymd', (int)strtotime('first day of last month')) . '_Bericht.pdf', ['weg' => 'mail', 'von' => 'bericht@example.org', 'betreff' => 'Fühler Impfstoffe']);
    file_put_contents("$ziel/austausch/dokumente_qm/stand.json", json_encode(['format' => 1, 'postfach' => true, 'zeit' => $ksJetzt - 300]));
}
date_default_timezone_set($ksZone);
