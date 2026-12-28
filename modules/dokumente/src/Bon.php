<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * QR-Bon eines Merkblatts für den Bondrucker der Praxis, direkt als ESC/POS: Praxis, Name des Merkblatts und der Link als QR-Code (Rasterbild, damit es nicht
 * davon abhängt, ob der Drucker selbst QR-Codes kann). Nie ein Name des Patienten.
 */
final class Bon {
    /** Druckbreite in Punkten je Papierbreite (203 dpi). */
    private const PUNKTE = [58 => 384, 80 => 576];

    public static function daten(string $titel, string $link, string $praxis, int $papier): string {
        $breite = self::PUNKTE[$papier] ?? 384;
        $zeichen = $papier === 80 ? 48 : 32;
        $o = "\x1b\x40\x1b\x74\x13\x1b\x61\x01";            // Initialisieren, Codepage 858, zentriert
        if ($praxis !== '') $o .= "\x1b\x45\x01" . self::text($praxis, $zeichen) . "\x1b\x45\x00\n";
        $o .= "\x1d\x21\x11" . self::text($titel, intdiv($zeichen, 2)) . "\x1d\x21\x00\n\n";
        $o .= self::text('Zum Lesen den Code mit der Kamera Ihres Handys scannen.', $zeichen) . "\n\n" . self::qr($link, $breite) . "\n";
        return $o . self::text((string)parse_url($link, PHP_URL_HOST), $zeichen) . "\n\x1b\x64\x04\x1d\x56\x42\x00";      // Vorschub, Schnitt
    }

    /** Text auf Zeilenbreite umbrechen und in die Codepage des Druckers wandeln; Steuerzeichen fallen weg. */
    private static function text(string $t, int $zeichen): string {
        $t = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t));
        return (string)mb_convert_encoding(wordwrap($t, max(8, $zeichen), "\n", true), 'CP850', 'UTF-8');
    }

    /** QR-Code als Rasterbild (GS v 0) mit Ruhezone; Modulgröße passend zur Breite. */
    private static function qr(string $text, int $breite): string {
        $m = Qr::matrix($text);
        $n = count($m);
        $groesse = max(3, min(8, intdiv(min($breite, 320), $n + 8)));
        $pixel = ($n + 8) * $groesse;
        $bytes = intdiv($pixel + 7, 8);
        $daten = '';
        for ($y = 0; $y < $pixel; $y++) {
            $zeile = array_fill(0, $bytes, 0);
            $reihe = $m[intdiv($y, $groesse) - 4] ?? [];
            for ($x = 0; $x < $pixel; $x++) if ($reihe[intdiv($x, $groesse) - 4] ?? false) $zeile[intdiv($x, 8)] |= 0x80 >> ($x % 8);
            $daten .= pack('C*', ...$zeile);
        }
        return "\x1d\x76\x30\x00" . pack('vv', $bytes, $pixel) . $daten;
    }
}
