<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * QR-Bon für den Bondrucker der Praxis (Einrichtung → Drucker → Bondrucker), direkt als ESC/POS ohne Druckdialog.
 * Text in Codepage 858 (Umlaute, €), der QR-Code als Rasterbild (GS v 0) aus dem eigenen QR-Erzeuger – damit hängt der
 * Druck nicht davon ab, ob der Drucker selbst QR-Codes kann. Keine Patientendaten auf dem Bon, nur Praxis, Titel und Link.
 */
final class Bon {
    /** Druckbreite in Punkten je Papierbreite (203 dpi). */
    private const PUNKTE = [58 => 384, 80 => 576];

    public static function daten(\PraxisherzModul $k, array $e, string $praxis, int $papier): string {
        $breite = self::PUNKTE[$papier] ?? 384;
        $zeichen = $papier === 80 ? 48 : 32;
        $link = Einladungen::link($k, $e);
        $o = "\x1b\x40" . "\x1b\x74\x13";                     // Initialisieren, Codepage 858
        $o .= "\x1b\x61\x01";                                  // zentriert
        $o .= "\x1b\x45\x01" . self::text($praxis !== '' ? $praxis : 'Ihre Praxis', $zeichen) . "\x1b\x45\x00\n";
        $o .= "\x1d\x21\x11" . self::text((string)$e['titel'], intdiv($zeichen, 2)) . "\x1d\x21\x00\n\n";
        $o .= self::text('Bitte füllen Sie diesen Fragebogen vor Ihrem Termin aus. Einfach den Code mit der Handykamera scannen.', $zeichen) . "\n\n";
        $o .= self::qr($link, $breite) . "\n";
        $o .= self::text((string)parse_url($link, PHP_URL_HOST), $zeichen) . "\n";
        $o .= self::text('gültig bis ' . date('d.m.Y', (int)$e['ablauf']), $zeichen) . "\n\n";
        $o .= "\x1b\x61\x00" . self::text('Zur Sicherheit werden Sie nach Ihrem Geburtsdatum gefragt. Ihre Angaben werden auf Ihrem Gerät verschlüsselt; nur die Praxis kann sie lesen.', $zeichen) . "\n";
        return $o . "\x1b\x64\x04" . "\x1d\x56\x42\x00";      // Vorschub, Schnitt
    }

    /** Text auf Zeilenbreite umbrechen und nach CP858 wandeln; Steuerzeichen fallen weg. */
    private static function text(string $t, int $zeichen): string {
        $t = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t));
        // wordwrap zählt Bytes: Umlaute machen Zeilen höchstens etwas kürzer, nie länger.
        $roh = wordwrap($t, max(8, $zeichen), "\n", true);
        return (string)mb_convert_encoding($roh, 'CP850', 'UTF-8');
    }

    /** QR-Code als Rasterbild (GS v 0), zentriert durch die Ausrichtung; Modulgröße passend zur Breite, mit Ruhezone. */
    private static function qr(string $text, int $breite): string {
        $m = Qr::matrix($text);
        $n = count($m);
        $groesse = max(3, min(8, intdiv(min($breite, 320), $n + 8)));
        $pixel = ($n + 8) * $groesse;
        $bytes = intdiv($pixel + 7, 8);
        $daten = '';
        for ($y = 0; $y < $pixel; $y++) {
            $my = intdiv($y, $groesse) - 4;
            $zeile = array_fill(0, $bytes, 0);
            for ($x = 0; $x < $pixel; $x++) {
                $mx = intdiv($x, $groesse) - 4;
                if ($my >= 0 && $my < $n && $mx >= 0 && $mx < $n && $m[$my][$mx]) $zeile[intdiv($x, 8)] |= 0x80 >> ($x % 8);
            }
            $daten .= pack('C*', ...$zeile);
        }
        return "\x1d\x76\x30\x00" . pack('vv', $bytes, $pixel) . $daten;
    }
}
