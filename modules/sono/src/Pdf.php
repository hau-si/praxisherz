<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Kleiner PDF-Schreiber für den Sonographiebefund (A4, Helvetica mit WinAnsi, Bilder als JPEG).
 * Ohne Fremdbibliothek; Zeichen außerhalb von Windows-1252 werden zu „?“. Der Schreiber stammt aus dem Modul Fragebogen (eigener Code von Praxisherz).
 */
final class Pdf {
    private const BREIT = 595.0;
    private const HOCH = 842.0;
    private const RAND = 56.0;
    private const W = [' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191, '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333,
        '.' => 278, '/' => 278, ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584, '?' => 556, '@' => 1015, 'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611,
        'G' => 778, 'H' => 722, 'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722,
        'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611, '[' => 278, '\\' => 278, ']' => 278, '_' => 556, 'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278,
        'g' => 556, 'h' => 556, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556, 'p' => 556, 'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556,
        'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500, 'z' => 500, "\xC4" => 667, "\xD6" => 778, "\xDC" => 722, "\xDF" => 611, "\x84" => 333, "\x93" => 333, "\x96" => 556, "\xB7" => 278];

    private array $seiten = [];
    private string $inhalt = '';
    private float $y = 0;
    private array $bilder = [];
    private float $l = self::RAND;                       // linker und rechter Rand des Textes (Layout B schreibt neben der Bildspalte)
    private float $r = self::BREIT - self::RAND;
    public const LAYOUTS = ['a' => 'Klassisch', 'b' => 'Farbiger Kopf', 'c' => 'Ergebnis zuerst'];
    private const GRUEN = '0.114 0.42 0.341';
    private const GRAU = '0.3 0.36 0.35';

    private static function ansi(string $s): string {
        $s = (string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $s);
        $a = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return is_string($a) ? $a : (string)preg_replace('/[^\x20-\x7E\n]/', '?', $s);
    }

    private static function breite(string $ansi, float $gr, bool $fett): float {
        $w = 0;
        for ($i = 0, $n = strlen($ansi); $i < $n; $i++) {
            $c = $ansi[$i];
            $w += ctype_digit($c) ? 556 : (self::W[$c] ?? (self::W[strtolower($c)] ?? 556));
        }
        return $w * $gr / 1000 * ($fett ? 1.06 : 1.0);
    }

    /** @return list<string> Zeilen (Windows-1252) */
    private static function umbrechen(string $text, float $gr, bool $fett, float $max): array {
        $zeilen = [];
        foreach (explode("\n", self::ansi($text)) as $absatz) {
            $z = '';
            foreach (preg_split('/ +/', $absatz) ?: [] as $wort) {
                $versuch = $z === '' ? $wort : $z . ' ' . $wort;
                if (self::breite($versuch, $gr, $fett) <= $max) { $z = $versuch; continue; }
                if ($z !== '') $zeilen[] = $z;
                while (self::breite($wort, $gr, $fett) > $max && strlen($wort) > 1) {      // sehr lange Wörter hart trennen
                    $n = strlen($wort);
                    while ($n > 1 && self::breite(substr($wort, 0, $n), $gr, $fett) > $max) $n--;
                    $zeilen[] = substr($wort, 0, $n);
                    $wort = substr($wort, $n);
                }
                $z = $wort;
            }
            $zeilen[] = $z;
        }
        return $zeilen;
    }

    private static function esc(string $s): string { return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']); }

    private function neueSeite(): void {
        if ($this->inhalt !== '') $this->seiten[] = $this->inhalt;
        $this->inhalt = '';
        $this->y = self::HOCH - self::RAND;
        $this->l = self::RAND;
        $this->r = self::BREIT - self::RAND;
    }

    private function platz(float $hoehe): void { if ($this->y - $hoehe < self::RAND + 20) $this->neueSeite(); }

    /** $lage: l = links, m = mittig, r = rechtsbündig. */
    public function text(string $text, float $gr = 10.5, bool $fett = false, float $einzug = 0, string $farbe = '0 0 0', string $lage = 'l'): void {
        foreach (self::umbrechen($text, $gr, $fett, $this->r - $this->l - $einzug) as $z) {
            $this->platz($gr * 1.35);
            $this->y -= $gr * 1.35;
            $frei = $this->r - $this->l - $einzug - self::breite($z, $gr, $fett);
            $x = $this->l + $einzug + ($lage === 'r' ? $frei : ($lage === 'm' ? $frei / 2 : 0));
            $this->inhalt .= sprintf("BT /%s %.1F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $fett ? 'F2' : 'F1', $gr, $farbe, $x, $this->y, self::esc($z));
        }
    }

    /** Eine Zeile an fester Stelle (Kopf der Seite); $rechts = rechtsbündig an $x. */
    private function fest(string $text, float $x, float $y, float $gr, bool $fett, string $farbe, bool $rechts = false): void {
        $z = self::umbrechen($text, $gr, $fett, self::BREIT - 2 * self::RAND)[0] ?? '';
        $this->inhalt .= sprintf("BT /%s %.1F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $fett ? 'F2' : 'F1', $gr, $farbe, $rechts ? $x - self::breite($z, $gr, $fett) : $x, $y, self::esc($z));
    }

    private function bild(array $j, float $x, float $y, float $w, float $h): void {
        $n = count($this->bilder);
        $this->bilder[] = $j;
        $this->inhalt .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $w, $h, $x, $y, $n);
    }

    /** Größe eines Bildes, das in $bw × $bh passen soll. */
    private static function passend(array $j, float $bw, float $bh): array {
        $f = min($bw / $j['w'], $bh / $j['h']);
        return [$j['w'] * $f, $j['h'] * $f];
    }

    /**
     * Praxislogo (PNG oder JPEG) fürs PDF: mit GD auf die Hintergrundfarbe gelegt (durchsichtige Stellen) und als JPEG gespeichert.
     * Ohne GD nur JPEG, unverändert. Null, wenn nicht lesbar.
     */
    public static function logo(string $daten, array $rgb = [255, 255, 255]): ?array {
        $g = $daten !== '' ? @getimagesizefromstring($daten) : false;
        if (!$g || !in_array($g[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $g[0] < 1 || $g[1] < 1 || $g[0] > 6000 || $g[1] > 6000) return null;
        if (function_exists('imagecreatefromstring') && ($i = @imagecreatefromstring($daten)) !== false) {
            $f = min(1.0, 900 / max($g[0], $g[1]));
            $nw = max(1, (int)round($g[0] * $f));
            $nh = max(1, (int)round($g[1] * $f));
            $ziel = imagecreatetruecolor($nw, $nh);
            imagefill($ziel, 0, 0, (int)imagecolorallocate($ziel, $rgb[0], $rgb[1], $rgb[2]));
            imagecopyresampled($ziel, $i, 0, 0, 0, 0, $nw, $nh, $g[0], $g[1]);
            ob_start();
            imagejpeg($ziel, null, 90);
            return ['daten' => (string)ob_get_clean(), 'w' => $nw, 'h' => $nh, 'farbe' => '/DeviceRGB'];
        }
        if ($g[2] !== IMAGETYPE_JPEG) return null;
        $kanaele = (int)($g['channels'] ?? 3);
        return $kanaele === 1 || $kanaele === 3 ? ['daten' => $daten, 'w' => $g[0], 'h' => $g[1], 'farbe' => $kanaele === 1 ? '/DeviceGray' : '/DeviceRGB'] : null;
    }

    /** Kasten mit hellem Grund: [[Bezeichnung, Text], …] – das Ergebnis oben im Layout C. */
    public function kasten(array $paare, float $gr = 10.5): void {
        $innen = $this->r - $this->l - 24;
        $zeilen = [];
        foreach ($paare as [$name, $t]) {
            $zeilen[] = [$name, true];
            foreach (self::umbrechen($t, $gr, false, $innen) as $z) $zeilen[] = [$z, false];
            $zeilen[] = ['', false];
        }
        array_pop($zeilen);
        if (!$zeilen) return;
        $hoch = 20.0;
        foreach ($zeilen as [$z, $fett]) $hoch += $z === '' && !$fett ? 5 : ($fett ? 9 : $gr) * 1.4;
        $this->platz($hoch + 6);
        $oben = $this->y;
        $this->inhalt .= sprintf("0.93 0.96 0.95 rg 0.114 0.42 0.341 RG 0.8 w %.2F %.2F %.2F %.2F re B\n", $this->l, $oben - $hoch, $this->r - $this->l, $hoch);
        $y = $oben - 8;
        foreach ($zeilen as [$z, $fett]) {
            if ($z === '' && !$fett) { $y -= 5; continue; }
            $y -= ($fett ? 9 : $gr) * 1.4;
            $this->inhalt .= $fett
                ? sprintf("BT /F2 9 Tf %s rg %.2F %.2F Td (%s) Tj ET\n", self::GRUEN, $this->l + 12, $y, self::esc(self::ansi(mb_strtoupper($z))))
                : sprintf("BT /F1 %.1F Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $gr, $this->l + 12, $y, self::esc($z));
        }
        $this->y = $oben - $hoch - 6;
    }

    public function abstand(float $h): void { $this->y -= $h; }

    public function linie(): void {
        $this->platz(8);
        $this->y -= 6;
        $this->inhalt .= sprintf("0.8 0.85 0.84 RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", $this->l, $this->y, $this->r, $this->y);
        $this->y -= 4;
    }

    public function __construct() { $this->neueSeite(); }

    /** Zwei Texte nebeneinander (Bezeichnung links fett, Text rechts mit Umbruch). */
    public function paar(string $links, string $rechts, float $spalte = 130, float $gr = 10): void {
        $zeilen = self::umbrechen($rechts, $gr, false, $this->r - $this->l - $spalte);
        $kopf = self::umbrechen($links, $gr, true, $spalte - 8);
        $n = max(count($zeilen), count($kopf));
        for ($i = 0; $i < $n; $i++) {
            $this->platz($gr * 1.4);
            $this->y -= $gr * 1.4;
            if (isset($kopf[$i])) $this->inhalt .= sprintf("BT /F2 %.1F Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $gr, $this->l, $this->y, self::esc($kopf[$i]));
            if (isset($zeilen[$i])) $this->inhalt .= sprintf("BT /F1 %.1F Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $gr, $this->l + $spalte, $this->y, self::esc($zeilen[$i]));
        }
    }

    /** Messwerte in zwei Spalten: [[Bezeichnung, Wert mit Einheit], …]. */
    public function werte(array $werte, float $gr = 9.5, int $spalten = 2): void {
        $halb = ($this->r - $this->l) / $spalten;
        foreach (array_chunk($werte, $spalten) as $zeile) {
            $this->platz($gr * 1.45);
            $this->y -= $gr * 1.45;
            foreach ($zeile as $i => [$name, $wert]) {
                $x = $this->l + $i * $halb;
                $w = self::ansi($wert);
                $this->inhalt .= sprintf("BT /F1 %.1F Tf 0.3 0.36 0.35 rg %.2F %.2F Td (%s) Tj ET\n", $gr, $x, $this->y, self::esc(self::umbrechen($name, $gr, false, $halb - 80)[0] ?? ''));
                $this->inhalt .= sprintf("BT /F2 %.1F Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $gr, $x + $halb - ($spalten > 1 ? 14 : 0) - self::breite($w, $gr, true), $this->y, self::esc($w));
            }
        }
    }

    /** JPEG-Datei fürs PDF vorbereiten: mit GD auf höchstens $kante Pixel verkleinert, sonst unverändert. Null, wenn nicht lesbar. */
    public static function jpeg(string $pfad, int $kante = 1100): ?array {
        $roh = @file_get_contents($pfad);
        $g = $roh !== false ? @getimagesizefromstring($roh) : false;
        if (!$g || $g[2] !== IMAGETYPE_JPEG || $g[0] < 1 || $g[1] < 1) return null;
        if (function_exists('imagecreatefromstring') && ($i = @imagecreatefromstring($roh)) !== false) {
            $w = imagesx($i);
            $h = imagesy($i);
            $f = min(1.0, $kante / max($w, $h));
            $nw = max(1, (int)round($w * $f));
            $nh = max(1, (int)round($h * $f));
            $ziel = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($ziel, $i, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start();
            imagejpeg($ziel, null, 82);
            return ['daten' => (string)ob_get_clean(), 'w' => $nw, 'h' => $nh, 'farbe' => '/DeviceRGB'];
        }
        $kanaele = (int)($g['channels'] ?? 3);
        if ($kanaele !== 1 && $kanaele !== 3) return null;
        return ['daten' => $roh, 'w' => $g[0], 'h' => $g[1], 'farbe' => $kanaele === 1 ? '/DeviceGray' : '/DeviceRGB'];
    }

    /** Bilder im Raster (zwei je Zeile) mit Unterschrift „Bild n“. $bilder: [['pfad' => …, 'titel' => …]]. */
    public function raster(array $bilder, int $spalten = 2): void {
        $luecke = 12.0;
        $breite = (self::BREIT - 2 * self::RAND - ($spalten - 1) * $luecke) / $spalten;
        foreach (array_chunk($bilder, $spalten) as $zeile) {
            $fertig = [];
            $hoch = 0.0;
            foreach ($zeile as $b) {
                $j = self::jpeg((string)$b['pfad']);
                if ($j === null) continue;
                $h = min($breite * $j['h'] / $j['w'], $breite * 0.9);
                $fertig[] = [$j, $h, (string)$b['titel']];
                $hoch = max($hoch, $h);
            }
            if (!$fertig) continue;
            $this->platz($hoch + 22);
            $this->y -= $hoch + 4;
            foreach ($fertig as $i => [$j, $h, $titel]) {
                $w = $h * $j['w'] / $j['h'];
                $x = self::RAND + $i * ($breite + $luecke);
                $this->bild($j, $x, $this->y + ($hoch - $h), $w, $h);
                $this->inhalt .= sprintf("BT /F1 8 Tf 0.3 0.36 0.35 rg %.2F %.2F Td (%s) Tj ET\n", $x, $this->y - 10, self::esc(self::ansi($titel)));
            }
            $this->y -= 18;
        }
    }

    public const BILDER_MAX = 9 * 1024 * 1024;

    /**
     * Die gewählten Bilder als eigenes PDF: eine Seite je Bild, so groß wie die Seite erlaubt, darüber $titel und der Bildname.
     * Wird die Datei zu groß, werden die Bilder kleiner gerechnet. Null ohne lesbares Bild. $bilder: [['pfad' => …, 'titel' => …]].
     */
    public static function bilderSeiten(array $bilder, string $titel, string $fuss): ?string {
        $bilder = array_slice(array_values($bilder), 0, Tiff::MAX_SEITEN);
        foreach ([1600, 1100, 800, 560] as $kante) {
            $p = new self();
            $n = 0;
            foreach ($bilder as $b) {
                $j = self::jpeg((string)$b['pfad'], $kante);
                if ($j === null) continue;
                if ($n++ > 0) $p->neueSeite();
                $p->text(trim($titel . ' – ' . (string)$b['titel'], ' –'), 10.5, true);
                $p->y -= 8;
                $bw = self::BREIT - 2 * self::RAND;
                [$w, $h] = self::passend($j, $bw, $p->y - self::RAND - 24);
                $p->bild($j, self::RAND + ($bw - $w) / 2, $p->y - $h, $w, $h);
            }
            if ($n === 0) return null;
            $pdf = $p->ausgeben($fuss);
            if (strlen($pdf) <= self::BILDER_MAX) return $pdf;
        }
        throw new \RuntimeException('Die Bilder sind zusammen zu groß für eine Datei. Bitte weniger Bilder für das PDF auswählen.');
    }

    /** PDF als Text; $fuss steht unten auf jeder Seite (mit Seitenzahl). */
    public function ausgeben(string $fuss): string {
        $this->seiten[] = $this->inhalt;
        $this->inhalt = '';
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $nr = 5;
        $bildRef = [];
        foreach ($this->bilder as $i => $b) {
            $obj[$nr] = "<< /Type /XObject /Subtype /Image /Width {$b['w']} /Height {$b['h']} /ColorSpace {$b['farbe']} /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($b['daten']) . " >>\nstream\n" . $b['daten'] . "\nendstream";
            $bildRef[] = "/Im$i $nr 0 R";
            $nr++;
        }
        $kinder = [];
        $gesamt = count($this->seiten);
        foreach ($this->seiten as $i => $s) {
            $s .= sprintf("BT /F1 8 Tf 0.4 0.45 0.45 rg %.2F %.2F Td (%s) Tj ET\n", self::RAND, 30.0, self::esc(self::ansi($fuss . ' · Seite ' . ($i + 1) . ' von ' . $gesamt)));
            $obj[$nr] = '<< /Length ' . strlen($s) . " >>\nstream\n" . $s . "endstream";
            $obj[$nr + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $nr . ' 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >>'
                . ($bildRef ? ' /XObject << ' . implode(' ', $bildRef) . ' >>' : '') . ' >> >>';
            $kinder[] = ($nr + 1) . ' 0 R';
            $nr += 2;
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kinder) . '] /Count ' . count($kinder) . ' >>';
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $xref = [];
        foreach ($obj as $n => $o) { $xref[$n] = strlen($pdf); $pdf .= "$n 0 obj\n$o\nendobj\n"; }
        $start = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($xref as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
        return $pdf . 'trailer << /Size ' . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
    }

    /** Bilder untereinander in einer rechten Spalte (Layout B, nur erste Seite). Liefert die Zahl der gesetzten Bilder und das untere Ende. */
    private function spalte(array $bilder, float $breite): array {
        $x = self::BREIT - self::RAND - $breite;
        $y = $this->y - 4;
        $n = 0;
        foreach ($bilder as $b) {
            $j = self::jpeg((string)$b['pfad']);
            if ($j === null) { $n++; continue; }
            [$w, $h] = self::passend($j, $breite, $breite * 0.9);
            if ($y - $h - 16 < self::RAND + 24) break;
            $y -= $h;
            $this->bild($j, $x, $y, $w, $h);
            $this->inhalt .= sprintf("BT /F1 8 Tf %s rg %.2F %.2F Td (%s) Tj ET\n", self::GRAU, $x, $y - 10, self::esc(self::ansi((string)$b['titel'])));
            $y -= 20;
            $n++;
        }
        return [$n, $y];
    }

    /** Kopf der ersten Seite je Layout: Logo und Anschrift der Praxis. */
    private function briefkopf(string $layout, string $praxis, array $zeilen, string $logo): void {
        $zeilen = array_values(array_filter(array_map('strval', $zeilen), fn($z) => $z !== ''));
        if ($layout === 'b') {
            $hoch = 76.0;
            $this->inhalt .= sprintf("%s rg 0 %.2F %.2F %.2F re f\n", self::GRUEN, self::HOCH - $hoch, self::BREIT, $hoch);
            $j = self::logo($logo, [29, 107, 87]);
            if ($j !== null) {
                [$w, $h] = self::passend($j, 170, 46);
                $this->bild($j, self::RAND, self::HOCH - $hoch / 2 - $h / 2, $w, $h);
            }
            $y = self::HOCH - 32;
            if ($praxis !== '') $this->fest($praxis, $j !== null ? self::BREIT - self::RAND : self::RAND, $y, 13, true, '1 1 1', $j !== null);
            foreach (array_slice($zeilen, 0, 3) as $z) { $y -= 12; $this->fest($z, $j !== null ? self::BREIT - self::RAND : self::RAND, $y, 8.5, false, '0.87 0.94 0.92', $j !== null); }
            $this->y = self::HOCH - $hoch - 14;
            return;
        }
        $j = self::logo($logo);
        if ($layout === 'c') {
            if ($j !== null) {
                [$w, $h] = self::passend($j, 200, 52);
                $this->y -= $h - 14;
                $this->bild($j, (self::BREIT - $w) / 2, $this->y, $w, $h);
                $this->y -= 4;
            }
            if ($praxis !== '') $this->text($praxis, 11, true, 0, '0 0 0', 'm');
            if ($zeilen) $this->text(implode(' · ', $zeilen), 8.5, false, 0, self::GRAU, 'm');
            $this->linie();
            return;
        }
        $oben = $this->y;                                 // A: Logo links, Anschrift rechts; ohne Logo wie bisher linksbündig
        if ($j !== null) {
            [$w, $h] = self::passend($j, 190, 50);
            $this->bild($j, self::RAND, $oben + 14 - $h, $w, $h);
            if ($praxis !== '') $this->text($praxis, 11, true, 0, '0 0 0', 'r');
            foreach ($zeilen as $z) $this->text($z, 9, false, 0, self::GRAU, 'r');
            $this->y = min($this->y, $oben + 14 - $h);
        } else {
            if ($praxis !== '') $this->text($praxis, 11, true);
            foreach ($zeilen as $z) $this->text($z, 9, false, 0, self::GRAU);
        }
        $this->abstand(4);
    }

    /**
     * Sonographiebefund als PDF. $text = Bausteine::text(), $bilder = [['pfad', 'titel']],
     * $kopf = ['praxis', 'zeilen' => [Anschrift …], 'logo' => Bilddaten (PNG/JPEG) oder '', 'layout' => a|b|c].
     */
    public static function befund(array $s, array $text, array $bilder, array $kopf, string $untersucher, string $geraet = ''): string {
        $layout = isset(self::LAYOUTS[$kopf['layout'] ?? '']) ? (string)$kopf['layout'] : 'c';
        $farbe = $layout === 'a' ? '0 0 0' : self::GRUEN;
        $p = new self();
        $p->briefkopf($layout, (string)($kopf['praxis'] ?? ''), (array)($kopf['zeilen'] ?? []), (string)($kopf['logo'] ?? ''));
        $p->abstand(4);
        $p->text($text['titel'], 17, true, 0, $farbe);
        $p->abstand(4);
        $geb = Studien::datumText((string)$s['geburtsdatum']);
        // Ohne Patientennummer (Wunsch des Nutzers, 23.12.2026): sie ist nur für die Praxis
        $p->text('Patient: ' . $s['name'] . ($geb !== '' ? ', geb. ' . $geb : ''), 10.5, true);
        $zeit = (int)($s['bilder_zeit'] ?: $s['erstellt']);
        $p->text('Untersuchung am ' . date('d.m.Y', $zeit) . ($geraet !== '' ? ' · Gerät: ' . $geraet : '') . ' · Auftrag ' . $s['nr'], 10);
        $p->linie();
        $ergebnis = [];
        if ($text['beurteilung'] !== '') $ergebnis[] = ['Beurteilung', $text['beurteilung']];
        if (!empty($text['diagnosen'])) $ergebnis[] = ['Diagnose', implode("\n", $text['diagnosen'])];
        if (($text['procedere'] ?? '') !== '') $ergebnis[] = ['Procedere', (string)$text['procedere']];
        $einzeln = function () use ($p, $text, $layout, $farbe): void {
            if ($text['werte']) {
                $p->abstand(2);
                $p->text('Messwerte', 11, true, 0, $farbe);
                $p->werte($text['werte'], 9.5, $layout === 'b' ? 1 : 2);
                $p->abstand(6);
            }
            if ($text['zeilen']) {
                $p->text($layout === 'c' ? 'Befund im Einzelnen' : 'Befund', 11, true, 0, $farbe);
                foreach ($text['zeilen'] as [$name, $t]) $p->paar($name, $t, $layout === 'b' ? 96 : 130);
                $p->abstand(6);
            }
        };
        $schluss = function () use ($p, $ergebnis, $farbe): void {
            foreach ($ergebnis as [$name, $t]) {
                $p->text($name, 11, true, 0, $farbe);
                $p->text($t, 10.5);
                $p->abstand(5);
            }
        };
        if ($layout === 'c') {
            $p->abstand(4);
            $p->kasten($ergebnis);
            $p->abstand(4);
            $einzeln();
        } elseif ($layout === 'b') {
            $seite = count($p->seiten);
            [$gesetzt, $unten] = $bilder ? $p->spalte($bilder, 168) : [0, $p->y];
            $bilder = array_slice($bilder, $gesetzt);
            if ($gesetzt) $p->r = self::BREIT - self::RAND - 168 - 18;
            $einzeln();
            $schluss();
            $p->abstand(10);
            if ($untersucher !== '') $p->text($untersucher, 10);
            $untersucher = '';                            // steht schon neben den Bildern
            if (count($p->seiten) === $seite) $p->y = min($p->y, $unten);
            $p->r = self::BREIT - self::RAND;
        } else {
            $einzeln();
            $schluss();
        }
        if ($untersucher !== '') { $p->abstand(10); $p->text($untersucher, 10); }
        if ($bilder) {
            $p->abstand(8);
            $p->linie();
            $p->text($layout === 'b' ? 'Weitere Bilder' : 'Bilder', 11, true, 0, $farbe);
            $p->abstand(2);
            $p->raster($bilder, $layout === 'a' ? 2 : 3);
        }
        return $p->ausgeben($text['titel'] . ' · ' . $s['name'] . ' · ' . date('d.m.Y', $zeit));
    }
}
