<?php
declare(strict_types=1);
// Druckformat des Bondruckers ohne Drucker: ReceiptPrinter::escpos wird zurückgelesen und Punkt für Punkt mit dem Bild
// verglichen; ReceiptPdf::raster muss proportional auf die Druckbreite bringen. Es wird nichts gesendet.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{ReceiptPdf, ReceiptPrinter};

/** PNG-Bytes eines GD-Bildes. */
function alsPng(\GdImage $bild): string {
    ob_start();
    imagepng($bild);
    return (string)ob_get_clean();
}

/**
 * Liest die ESC/POS-Daten zurück: Initialisierung, Grafikstreifen (GS ( L, Funktion 112) je mit Druckbefehl (Funktion 50),
 * dann der Abschluss. Liefert [Breite, Zeilen als Bytefolgen, Anzahl Streifen, Abschluss].
 */
function zuruecklesen(string $daten): array {
    pruefe(str_starts_with($daten, "\x1b\x40"), 'ESC @ (Initialisieren) fehlt am Anfang');
    $pos = 2; $breite = null; $zeilen = []; $streifen = 0;
    while (substr($daten, $pos, 3) === "\x1d\x28\x4c" && substr($daten, $pos + 5, 2) === "\x30\x70") {
        $laenge = unpack('v', substr($daten, $pos + 3, 2))[1];
        $block = substr($daten, $pos + 5, $laenge);
        pruefe(strlen($block) === $laenge, 'Grafikblock kürzer als angegeben');
        pruefe(substr($block, 2, 4) === "\x30\x01\x01\x31", 'Tonwert, Skalierung oder Farbe des Grafikblocks falsch');
        ['b' => $b, 'h' => $h] = unpack('vb/vh', substr($block, 6, 4));
        $breite ??= $b;
        pruefe($b === $breite, 'Breite wechselt zwischen den Streifen');
        pruefe($h >= 1 && $h <= 128, 'Streifen höher als 128 Punkte: ' . $h);
        $proZeile = intdiv($b + 7, 8);
        pruefe(strlen($block) - 10 === $proZeile * $h, 'Länge der Rasterdaten passt nicht zu Breite und Höhe');
        foreach (str_split(substr($block, 10), $proZeile) as $zeile) $zeilen[] = $zeile;
        $pos += 5 + $laenge;
        pruefe(substr($daten, $pos, 7) === "\x1d\x28\x4c\x02\x00\x30\x32", 'Druckbefehl nach dem Streifen fehlt');
        $pos += 7;
        $streifen++;
    }
    return [$breite, $zeilen, $streifen, substr($daten, $pos)];
}

/** Erwartete Bits: schwarz (und dunkelgrau) = 1, weiß und hellgrau = 0, je Zeile links beginnend mit dem höchsten Bit. */
function sollZeilen(\GdImage $bild, array $schwarz): array {
    $b = imagesx($bild); $proZeile = intdiv($b + 7, 8); $soll = [];
    for ($y = 0; $y < imagesy($bild); $y++) $soll[$y] = str_repeat("\0", $proZeile);
    foreach ($schwarz as [$x, $y]) $soll[$y][intdiv($x, 8)] = chr(ord($soll[$y][intdiv($x, 8)]) | (0x80 >> ($x % 8)));
    return $soll;
}

// 300 × 290 Punkte: Breite kein Vielfaches von 8 (vier Füllbits je Zeile), Höhe = zwei volle Streifen und ein Rest von 34.
$bild = imagecreatetruecolor(300, 290);
imagefill($bild, 0, 0, 0xffffff);
$schwarz = [[0, 0], [299, 289], [7, 128], [8, 128], [150, 127], [151, 255], [42, 256]];
foreach ($schwarz as [$x, $y]) imagesetpixel($bild, $x, $y, 0x000000);
imagesetpixel($bild, 100, 100, 0x3c3c3c);   // dunkelgrau → druckt
$schwarz[] = [100, 100];
imagesetpixel($bild, 101, 100, 0xe6e6e6);   // hellgrau → bleibt weiß
$png = alsPng($bild);

[$breite, $zeilen, $streifen, $ende] = zuruecklesen(ReceiptPrinter::escpos($png, true));
pruefe($breite === 300 && count($zeilen) === 290 && $streifen === 3, "Bild abgeschnitten oder falsch aufgeteilt ($breite × " . count($zeilen) . ", $streifen Streifen)");
$soll = sollZeilen($bild, $schwarz);
foreach ($soll as $y => $zeile) pruefe($zeilen[$y] === $zeile, "Punkte der Zeile $y falsch (Reihenfolge, Grauschwelle oder Füllbits)");
pruefe($ende === "\x1d\x56\x42\x00", 'Mit Schnitt: genau ein Teilschnitt am Ende erwartet');
[, $ohne, , $endeOhne] = zuruecklesen(ReceiptPrinter::escpos($png, false));
pruefe($ohne === $zeilen && $endeOhne === "\x1b\x64\x03", 'Ohne Schnitt: drei Zeilen Vorschub statt Schnitt erwartet');

// Ein einziger Streifen bei niedrigem Bild; Breite genau 8 Punkte ohne Füllbits.
$klein = imagecreatetruecolor(8, 5);
imagefill($klein, 0, 0, 0xffffff);
imagesetpixel($klein, 7, 4, 0x000000);
[$b2, $z2, $s2] = zuruecklesen(ReceiptPrinter::escpos(alsPng($klein), true));
pruefe($b2 === 8 && $s2 === 1 && $z2 === ["\0", "\0", "\0", "\0", "\x01"], 'Kleines Bild falsch umgesetzt');

// Unbrauchbare Bilder lehnt der Druck ab, statt Unsinn zu drucken.
abgelehnt(fn() => ReceiptPrinter::escpos('%PDF-1.4 kein Bild', true), 'Nicht-PNG angenommen');
abgelehnt(fn() => ReceiptPrinter::escpos(alsPng(imagecreatetruecolor(600, 10)), true), 'Breiter als 576 Punkte angenommen');

// Raster: 1000 × 250 auf 400 Punkte Druckbreite → 400 × 100; Breiten außerhalb 128–576 werden abgelehnt.
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="250"><rect width="1000" height="250" fill="white"/>'
    . '<text x="30" y="120" font-size="60">BEISPIELBELEG 23,40 EUR</text></svg>';
$groesse = getimagesizefromstring(ReceiptPdf::raster($svg, 400));
pruefe($groesse[0] === 400 && $groesse[1] === 100, 'Raster nicht proportional: ' . $groesse[0] . ' × ' . $groesse[1]);
abgelehnt(fn() => ReceiptPdf::raster($svg, 100), 'Druckbreite unter 128 Punkten angenommen');

echo "OK: ESC/POS zurückgelesen (Streifen, Punkte, Grauschwelle, Füllbits, Schnitt oder Vorschub), Ablehnung unbrauchbarer Bilder, proportionales Raster; kein Druckversand.\n";
