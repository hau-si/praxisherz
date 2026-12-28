<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Kleiner PDF-Schreiber für den Monatsnachweis (wie core/php/Pdf.php der Basis, die Module nicht laden): A4, Standardschriften Helvetica und Helvetica-Bold (WinAnsi, deckt
 * Umlaute, €, „“, – und • ab), Text, Linien, Flächen und Rahmen. Keine fremden Bibliotheken, keine eingebetteten Schriften.
 * Koordinaten in Punkt, Ursprung unten links (wie in PDF).
 */
final class Pdf {
    public const BREITE = 595.28;
    public const HOEHE = 841.89;
    /** Breiten (1/1000 em) der WinAnsi-Zeichen 32–255 (wie modules/signatur/lib/padpdf.py). */
    private const W = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 761,
        556, 278, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 278, 611, 278, 278, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 278, 500,
        667, 278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834,
        611, 667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667,
        611, 556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556,
        500];
    private const WB = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 761,
        556, 278, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 278, 611, 278, 278, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 278, 500,
        667, 278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834,
        611, 722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667,
        611, 556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278, 611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611,
        556];

    /** @var list<string> Inhalt je Seite */
    private array $seiten = [];
    private string $jetzt = '';

    public function __construct() { $this->neueSeite(); }

    public function neueSeite(): void {
        if ($this->jetzt !== '' || $this->seiten) $this->seiten[] = $this->jetzt;
        $this->jetzt = '';
    }

    public function seitenzahl(): int { return count($this->seiten) + 1; }

    /** Text in WinAnsi (Windows-1252); Unbekanntes wird zu „?“, Steuerzeichen fallen weg. */
    public static function kodieren(string $s): string {
        $s = (string)preg_replace('/[\x00-\x1f\x7f]/u', '', str_replace(["\u{00A0}", '−'], [' ', '-'], $s));
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $out === false ? (string)preg_replace('/[^\x20-\x7e]/', '?', $s) : $out;
    }

    public static function breite(string $s, float $groesse, bool $fett = false): float {
        $tab = $fett ? self::WB : self::W;
        $summe = 0;
        foreach (str_split(self::kodieren($s)) as $c) { $b = ord($c); if ($b >= 32) $summe += $tab[$b - 32]; }
        return $summe * $groesse / 1000;
    }

    /**
     * Zeilenumbruch für Teile mit wechselnder Schrift: $teile = [[Text, fett], …]. Liefert Zeilen als Listen solcher Teile.
     * @param list<array{0:string,1:bool}> $teile @return list<list<array{0:string,1:bool}>>
     */
    public static function umbrechen(array $teile, float $groesse, float $max): array {
        $woerter = [];
        foreach ($teile as [$text, $fett]) {
            foreach (preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $w) $woerter[] = [$w, $fett];
        }
        $zeilen = [];
        $zeile = [];
        $b = 0.0;
        foreach ($woerter as [$w, $fett]) {
            $leer = trim($w) === '';
            $wb = self::breite($leer ? ' ' : $w, $groesse, $fett);
            if ($leer) { if ($zeile) { $zeile[] = [' ', $fett]; $b += $wb; } continue; }
            if ($zeile && $b + $wb > $max) {
                while ($zeile && trim(end($zeile)[0]) === '') array_pop($zeile);
                $zeilen[] = $zeile;
                $zeile = [];
                $b = 0.0;
            }
            $zeile[] = [$w, $fett];
            $b += $wb;
        }
        while ($zeile && trim(end($zeile)[0]) === '') array_pop($zeile);
        if ($zeile) $zeilen[] = $zeile;
        return $zeilen;
    }

    private static function zahl(float $f): string { return rtrim(rtrim(sprintf('%.2F', $f), '0'), '.') ?: '0'; }

    private static function farbe(array $f, bool $flaeche): string { return implode(' ', array_map(fn($x) => self::zahl((float)$x), $f)) . ($flaeche ? ' rg ' : ' RG '); }

    /** Teile einer Zeile ab x nebeneinander setzen. @param list<array{0:string,1:bool}> $teile */
    public function zeile(float $x, float $y, array $teile, float $groesse, array $farbe = [0.11, 0.17, 0.18]): void {
        foreach ($teile as [$text, $fett]) {
            $roh = self::kodieren($text);
            $this->jetzt .= 'BT ' . self::farbe($farbe, true) . '/' . ($fett ? 'F2' : 'F1') . ' ' . self::zahl($groesse) . ' Tf ' . self::zahl($x) . ' ' . self::zahl($y)
                . ' Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $roh) . ") Tj ET\n";
            $x += self::breite($text, $groesse, $fett);
        }
    }

    public function text(float $x, float $y, string $s, float $groesse, bool $fett = false, array $farbe = [0.11, 0.17, 0.18]): void {
        $this->zeile($x, $y, [[$s, $fett]], $groesse, $farbe);
    }

    public function linie(float $x1, float $y1, float $x2, float $y2, float $dicke, array $farbe): void {
        $this->jetzt .= self::farbe($farbe, false) . self::zahl($dicke) . ' w ' . self::zahl($x1) . ' ' . self::zahl($y1) . ' m ' . self::zahl($x2) . ' ' . self::zahl($y2) . " l S\n";
    }

    /** Rechteck mit Fläche und/oder Rand (null = ohne). */
    public function rechteck(float $x, float $y, float $b, float $h, ?array $flaeche, ?array $rand = null, float $dicke = 1.0): void {
        $r = self::zahl($x) . ' ' . self::zahl($y) . ' ' . self::zahl($b) . ' ' . self::zahl($h) . ' re ';
        if ($flaeche !== null) $this->jetzt .= self::farbe($flaeche, true) . $r . "f\n";
        if ($rand !== null) $this->jetzt .= self::farbe($rand, false) . self::zahl($dicke) . ' w ' . $r . "S\n";
    }

    /** Fertiges PDF (Titel im Dokument ohne Patientendaten). */
    public function ausgabe(string $titel): string {
        $seiten = [...$this->seiten, $this->jetzt];
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $obj[5] = '<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::kodieren($titel)) . ') /Producer (Praxisherz) >>';
        $kinder = [];
        $n = 6;
        foreach ($seiten as $inhalt) {
            $obj[$n] = '<< /Length ' . strlen($inhalt) . " >>\nstream\n" . $inhalt . "\nendstream";
            $obj[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::zahl(self::BREITE) . ' ' . self::zahl(self::HOEHE) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $n . ' 0 R >>';
            $kinder[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kinder) . '] /Count ' . count($kinder) . ' >>';
        ksort($obj);
        $out = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $stellen = [];
        foreach ($obj as $i => $o) { $stellen[$i] = strlen($out); $out .= $i . " 0 obj\n" . $o . "\nendobj\n"; }
        $xref = strlen($out);
        $out .= 'xref' . "\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($stellen as $s) $out .= sprintf("%010d 00000 n \n", $s);
        return $out . 'trailer' . "\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
