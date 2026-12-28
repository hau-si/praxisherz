<?php
declare(strict_types=1);
// Erfundene Ausdrucke für die Vorschau der Hausbesuche (HB_DRUCKE=1): gezeichnete Seiten in Umschlägen, wie sie das Modul Dokumente hinlegt. Kein echtes Formular als Vorlage.
use Praxisherz\Core\{Bereiche, Besuchsdruck};

return static function (Besuchsdruck $d): array {
    $ordner = Bereiche::ordner('dokumente');
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    $d->schluesselHinlegen();
    $offen = base64_decode(json_decode((string)file_get_contents("$ordner/besuchsdruck-schluessel.json"), true)['schluessel']);
    $schrift = current(glob('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf') ?: ['']);
    $fett = current(glob('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf') ?: [$schrift]);
    /** Eine Seite A4 mit 150 dpi, auf Wunsch im Querformat: Überschrift, Kopfzeilen, Tabelle mit Spaltenbreiten. */
    $seite = static function (string $titel, array $kopf, array $breiten, array $zeilen, string $fuss, bool $quer = false) use ($schrift, $fett): string {
        $i = $quer ? imagecreatetruecolor(1754, 1240) : imagecreatetruecolor(1240, 1754); imagefill($i, 0, 0, 0xffffff);
        $schreiben = static function (int $x, int $y, int $g, string $t, bool $f = false) use ($i, $schrift, $fett): void {
            if ($schrift !== '') imagettftext($i, $g, 0, $x, $y, 0x222222, $f ? $fett : $schrift, $t); else imagestring($i, 5, $x, $y - 14, $t, 0x222222);
        };
        $schreiben(80, 130, 30, $titel, true);
        foreach ($kopf as $n => $t) $schreiben(80, 190 + $n * 36, 17, $t, $n === 0);
        $y = 220 + count($kopf) * 36; $rechts = 80 + array_sum($breiten);
        foreach ($zeilen as $n => $z) {
            if ($n === 0) imagefilledrectangle($i, 80, $y, $rechts, $y + 50, 0xe8e8e8);
            $x = 80;
            foreach ($z as $s => $t) { imagerectangle($i, $x, $y, $x + $breiten[$s], $y + 50, 0x888888); $schreiben($x + 12, $y + 33, 15, $t, $n === 0); $x += $breiten[$s]; }
            $y += 50;
        }
        $schreiben(80, $quer ? 1180 : 1680, 14, $fuss);
        ob_start(); imagepng($i); return (string)ob_get_clean();
    };
    $nr = 0;
    $leg = static function (array $texte, array $bilder, int $gedruckt) use ($ordner, $offen, $d, &$nr): string {
        $k = md5('Ausdruck ' . ++$nr);
        file_put_contents("$ordner/besuchsdruck-$k.box", sodium_crypto_box_seal((string)json_encode(['format' => 1, 'kennung' => $k, 'gedruckt' => $gedruckt, 'seiten' => count($texte), 'ganz' => true, 'fehler' => '', 'texte' => $texte, 'bilder' => array_map('base64_encode', $bilder)]), $offen));
        $d->einsammeln();
        return $k;
    };
    $spalten = [330, 130, 90, 90, 90, 90, 260];
    $mittel = [['Wirkstoff', 'Stärke', 'früh', 'mitt.', 'ab.', 'nachts', 'Hinweis'], ['Beispiolol', '47,5 mg', '1', '0', '0', '0', 'zum Frühstück'], ['Musterpril', '5 mg', '1', '0', '1', '0', ''], ['Probostatin', '20 mg', '0', '0', '1', '0', 'abends'],
        ['Testamid', '10 mg', '1', '0', '0', '0', 'morgens'], ['Exempelin', '500 mg', '1', '0', '1', '0', 'zu den Mahlzeiten']];
    $plan = static function (string $wer, string $geb, int $zeit, int $von = 1, bool $quer = false) use ($seite, $spalten, $mittel): array {
        $texte = $bilder = [];
        for ($n = 1; $n <= $von; $n++) {
            $kopf = ["für: $wer      geb. am: $geb", 'Praxis Dr. Beispiel, Praxisweg 2, 12345 Musterstadt', 'ausgedruckt am: ' . date('d.m.Y', $zeit)];
            $texte[] = "Medikationsplan\n" . implode("\n", $kopf) . "\nSeite $n von $von";
            $bilder[] = $seite('Medikationsplan', $kopf, $quer ? [...array_slice($spalten, 0, 6), 774] : $spalten, $n === 1 ? $mittel : [$mittel[0], ['Bedarfsol', '500 mg', '', '', '', '', 'bei Schmerzen'], ['Mustertropfen', '20 Tr.', '', '', '', '1', 'bei Bedarf']], "Seite $n von $von · erfundenes Beispiel", $quer);
        }
        return [$texte, $bilder, $zeit];
    };
    $impf = static function (string $wer, string $geb, int $zeit) use ($seite): array {
        $kopf = ["$wer      geb. $geb", 'Praxis Dr. Beispiel', 'Stand: ' . date('d.m.Y', $zeit)];
        return [["Impfübersicht\n" . implode("\n", $kopf) . "\nSeite 1 von 1"], [$seite('Impfübersicht', $kopf, [240, 420, 420], [['Datum', 'Impfung', 'Impfstoff'], ['14.10.2025', 'Grippe', 'Beispielvac'], ['02.05.2024', 'Tetanus, Diphtherie', 'Mustervac'], ['11.03.2023', 'Pneumokokken', 'Probevac 20']], 'Seite 1 von 1 · erfundenes Beispiel')], $zeit];
    };
    $T = 86400; $jetzt = time();
    return [
        'plan' => $leg(...$plan('Erika Musterfrau', '12.08.1935', $jetzt - 2 * 3600, 2)),
        'impfung' => $leg(...$impf('Erika Musterfrau', '12.08.1935', $jetzt - 118 * $T)),
        'max' => $leg(...$plan('Max Mustermann', '01.04.1940', $jetzt - 26 * $T, 1, true)),          // Querformat wie der bundeseinheitliche Medikationsplan
        'offen' => $leg(...$plan('Erna Beispielfrau', '12.08.1935', $jetzt - 3600)),
        'offen2' => $leg(["Laborwerte\nohne Kopf"], [$seite('Laborwerte', ['(ohne Namen gedruckt)'], [420, 300], [['Wert', 'Ergebnis'], ['Beispielwert', '5,4']], 'erfundenes Beispiel')], $jetzt - 9 * $T),
    ];
};
