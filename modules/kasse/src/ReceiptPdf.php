<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Bereitet den Originalbeleg von SumUp (SVG oder PNG) mit rsvg-convert auf:
 * als PDF für Ablage und E-Mail oder als PNG in Druckbreite für den Bondrucker.
 */
final class ReceiptPdf {
    private const PNG_KOPF = "\x89PNG\r\n\x1a\n";
    private const PROGRAMME = ['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert', '/opt/homebrew/bin/rsvg-convert'];

    public static function convert(string $source): string {
        return self::umwandeln($source, '%PDF-', ['--format=pdf']);
    }

    public static function raster(string $source, int $width): string {
        if ($width > 576 || $width < 128) throw new Problem('Diese Druckbreite wird nicht unterstützt.');
        $optionen = ['--format=png', '--width=' . $width, '--keep-aspect-ratio', '--background-color=white'];
        return self::umwandeln($source, self::PNG_KOPF, $optionen);
    }

    private static function umwandeln(string $beleg, string $erwartet, array $optionen): string {
        if (strlen($beleg) > 2097152) throw new Problem('Der Beleg von SumUp überschreitet die erlaubte Größe.', 502);
        if (str_starts_with($beleg, self::PNG_KOPF)) $beleg = self::pngAlsSvg($beleg);
        if (preg_match('/<svg\b/i', $beleg) !== 1) {
            throw new Problem('Von SumUp kam kein Beleg, der sich als SVG oder PNG lesen lässt.', 502);
        }
        $programm = self::programm();
        // Das SVG kommt über stdin, also ohne Basisadresse: Verweise auf Dateien
        // oder fremde Adressen kann rsvg-convert so nicht nachladen.
        $ergebnis = Command::run(array_merge([$programm], $optionen), $beleg);
        if ($ergebnis['code'] !== 0 || strncmp($ergebnis['output'], $erwartet, strlen($erwartet)) !== 0) {
            throw new Problem('Der Originalbeleg von SumUp ließ sich nicht umwandeln.', 502);
        }
        return $ergebnis['output'];
    }

    /** Ein PNG-Beleg wird als Bild in ein SVG gesetzt, damit derselbe Weg gilt. */
    private static function pngAlsSvg(string $png): string {
        $mass = @getimagesizefromstring($png);
        [$breite, $hoehe] = $mass ? [(int)$mass[0], (int)$mass[1]] : [0, 0];
        if ($breite < 1 || $hoehe < 1 || $breite > 8000 || $hoehe > 20000) {
            throw new Problem('Der Beleg von SumUp hat unbrauchbare Maße.', 502);
        }
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%d" height="%d">'
            . '<image width="100%%" height="100%%" xlink:href="data:image/png;base64,%s"/></svg>',
            $breite, $hoehe, base64_encode($png)
        );
    }

    private static function programm(): string {
        foreach (self::PROGRAMME as $pfad) {
            if (is_executable($pfad)) return $pfad;
        }
        throw new Problem('rsvg-convert für die Belegumwandlung fehlt. Bitte das Modul unter Einrichtung → Module neu installieren (Paket librsvg2-bin).', 503);
    }
}
