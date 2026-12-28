<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Eine E-Mail als schlichte PDF (A4, Helvetica): Kopfzeilen fett, darunter der Text. Eigener kleiner PDF-Schreiber, damit die Nachricht wie
 * jedes andere Dokument angezeigt, vorgelegt und in die Akte gelegt werden kann. Zeichen außerhalb von Windows-1252 werden umschrieben.
 */
final class Mailpdf {
    private const ZEICHEN = 92;      // Zeichen je Zeile (Helvetica 10 pt auf 495 pt Breite, vorsichtig gerechnet)
    private const ZEILEN = 56;       // Zeilen je Seite
    public const SEITEN_MAX = 30;

    private static function cp(string $t): string {
        $c = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $t);
        return is_string($c) ? $c : (string)preg_replace('/[^\x20-\x7e]/', '?', $t);
    }

    private static function zeile(string $cp): string { return '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $cp) . ') Tj'; }

    /** @param array<string,string> $kopf Beschriftung => Wert */
    public static function bauen(array $kopf, string $text): string {
        $zeilen = [];   // [fett, Text in CP1252]
        foreach ($kopf as $name => $wert) {
            if (trim($wert) === '') continue;
            foreach (explode("\n", wordwrap(self::cp($name . ': ' . preg_replace('/\s+/u', ' ', $wert)), self::ZEICHEN, "\n", true)) as $z) $zeilen[] = [true, $z];
        }
        $zeilen[] = [false, ''];
        foreach (explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text)) as $absatz) {
            foreach (explode("\n", wordwrap(self::cp(rtrim($absatz)), self::ZEICHEN, "\n", true)) as $z) $zeilen[] = [false, $z];
        }
        $seiten = array_slice(array_chunk($zeilen, self::ZEILEN), 0, self::SEITEN_MAX);
        $obj = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        foreach ($seiten as $s) {
            $inhalt = "BT\n50 790 Td\n13 TL\n";
            $fett = null;
            foreach ($s as [$f, $z]) {
                if ($f !== $fett) { $inhalt .= ($f ? '/F2' : '/F1') . " 10 Tf\n"; $fett = $f; }
                $inhalt .= ($z !== '' ? self::zeile($z) . ' ' : '') . "T*\n";
            }
            $inhalt .= 'ET';
            $n = count($obj) + 1;
            $obj[$n] = '<< /Length ' . strlen($inhalt) . " >>\nstream\n" . $inhalt . "\nendstream";
            $obj[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $n . ' 0 R >>';
            $kids[] = ($n + 1) . ' 0 R';
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $orte = [];
        foreach ($obj as $nr => $o) { $orte[$nr] = strlen($pdf); $pdf .= "$nr 0 obj\n$o\nendobj\n"; }
        $x = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($orte as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
        return $pdf . 'trailer' . "\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
    }
}
