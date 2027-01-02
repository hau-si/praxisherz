<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Antwort auf ein empfangenes Fax, direkt auf die Seite geschrieben (Wahl des Nutzers 21.12.2026, Entwurf A). Das Textfeld liegt von selbst im größten
 * leeren Bereich; darunter stehen Praxis, Datum und Name. Reicht der Platz nicht, kommt die Antwort auf eine eigene Seite davor.
 *
 * Anzeige = Ergebnis: Umbruch und Schriftgröße rechnet setzen() hier und satz() in antwort.js nach denselben Regeln mit denselben Zeichenbreiten (daten());
 * ein Test vergleicht beide. Gerechnet wird in Punkten des gesendeten Blatts: Die Telefonanlage passt jede Seite in A4 ein (quer liegende dreht sie), deshalb
 * wird die beschriebene Seite zuerst auf genau diese Größe gebracht (Ghostscript; Drehung und Ausschnitt sind danach fest) und erst dann beschriftet.
 * Das Original bleibt unverändert, die Antwort ist eine eigene PDF.
 */
final class Antwort {
    public const TEXT_MAX = 1500;
    public const LUECKE = '…';                    // steht für eine Angabe, die noch fehlt; damit wird nie gesendet
    public const A4 = [595, 842];
    public const SCHRIFT = [15.0, 11.5];          // größte und kleinste Schrift in Punkt (die Anlage verkleinert noch um knapp 5 %: mindestens 11 pt auf dem Fax)
    public const SCHRIFT_FUSS = 11.5;
    public const ZEILE = 1.25;
    public const RAND = 6;                        // Abstand des Textes vom Rand des Feldes
    public const FELD_MIN = [150, 50];            // so klein darf das Feld werden
    public const PLATZ_MIN = [200, 84];           // so groß muss ein leerer Bereich sein, damit das Feld von selbst dort liegt
    public const FELD_HOCH = 112;                 // Höhe zu Beginn; mit dem Text wächst das Feld bis zum Ende des leeren Bereichs (antwort.js)
    public const SEITEN_MAX = 10;                 // so viele Seiten werden nach leerem Platz abgesucht
    public const AKTE = ['text' => 'Nur die Antwort als Text', 'fax' => 'Fax mit Antwort', 'beides' => 'Beides', '' => 'Nichts'];
    /** Feld auf der eigenen Seite (Anteile der Seite). */
    public const EIGEN = ['x' => 0.094, 'y' => 0.2, 'w' => 0.812, 'h' => 0.7];
    /** Zeichen, die ein Fax-Text nicht kennt, und ihr Ersatz (auch in antwort.js über daten()). */
    public const ERSATZ = ["\u{00A0}" => ' ', "\u{202F}" => ' ', "\u{2009}" => ' ', "\t" => ' ', "\u{2011}" => '-', "\u{2010}" => '-', "\u{2212}" => '-', "\u{2192}" => '->', "\u{2265}" => '>=', "\u{2264}" => '<=', "\u{200B}" => ''];

    /** Breiten (1/1000 em) der Zeichen 32–255 (WinAnsi) von Helvetica-Bold (Text) und Helvetica (Fuß). */
    private const FETT = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 761,
        556, 278, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 278, 611, 278, 278, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 278, 500,
        667, 278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834,
        611, 722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667,
        611, 556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278, 611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611,
        556];
    private const NORMAL = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 761,
        556, 278, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 278, 611, 278, 278, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 278, 500,
        667, 278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834,
        611, 667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667,
        611, 556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556,
        500];

    // ---- Text ----------------------------------------------------------------------------------------------------
    /** @return array{0:array<string,int>,1:array<string,int>} Breite je Zeichen, fett und normal */
    private static function breiten(): array {
        static $o = null;
        if ($o !== null) return $o;
        $o = [[], []];
        for ($c = 32; $c < 256; $c++) {
            if (in_array($c, [127, 129, 141, 143, 144, 157, 160, 173], true)) continue;      // in WinAnsi nicht belegt bzw. unsichtbar
            $z = (string)mb_convert_encoding(chr($c), 'UTF-8', 'Windows-1252');
            $o[0][$z] = self::FETT[$c - 32];
            $o[1][$z] = self::NORMAL[$c - 32];
        }
        return $o;
    }

    /** Text vereinheitlichen (Zeilenenden, Sonderzeichen mit Ersatz). */
    public static function normal(string $t): string {
        if (!mb_check_encoding($t, 'UTF-8')) throw new \InvalidArgumentException('Der Text ist nicht lesbar.');
        if (class_exists(\Normalizer::class, false)) $t = (string)\Normalizer::normalize($t, \Normalizer::FORM_C);
        $t = strtr(str_replace(["\r\n", "\r"], "\n", $t), self::ERSATZ);
        return rtrim((string)preg_replace('/ {2,}/', ' ', (string)preg_replace('/ +\n/', "\n", $t)));
    }

    /** Text einer Antwort prüfen; liefert ihn vereinheitlicht. Eine Lücke „…“ oder ein nicht faxbares Zeichen wird mit klarer Meldung abgelehnt. */
    public static function pruefen(string $t): string {
        $t = self::normal($t);
        if (trim($t) === '') throw new \InvalidArgumentException('Bitte zuerst die Antwort schreiben.');
        if (mb_strlen($t) > self::TEXT_MAX) throw new \InvalidArgumentException('Die Antwort ist zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen).');
        if (($l = self::lueckeStelle($t)) !== '') throw new \InvalidArgumentException('Im Text steht noch „' . $l . '“. Bitte die fehlende Angabe eintragen oder die Stelle löschen.');
        [$fett] = self::breiten();
        foreach (mb_str_split($t) as $z) if ($z !== "\n" && !isset($fett[$z])) throw new \InvalidArgumentException('Das Zeichen „' . (preg_match('/^\p{C}$/u', $z) ? 'Steuerzeichen' : $z) . '“ lässt sich nicht faxen. Bitte anders schreiben.');
        return $t;
    }

    /** Was als Lücke gilt (gleich in antwort.js): „…“, mehrere Punkte oder Unterstriche, auch mit Leerzeichen, [ … ], <Wort> und XX. */
    public const LUECKE_MUSTER = '/…|[._](?:[^\S\n]*[._])+|\[[^\[\]\n]{0,60}\]|<[^\S\n]*\p{L}[^<>\n]{0,60}>|(?<![\p{L}\p{N}])[xX]{2,}(?![\p{L}\p{N}])/u';

    /** Erste Lücke im Text, wie sie dort steht ('' = keine; Punkte immer als „…“). */
    public static function lueckeStelle(string $t): string {
        if (!preg_match(self::LUECKE_MUSTER, $t, $m)) return '';
        return preg_match('/^[.\s…]+$/u', $m[0]) ? self::LUECKE : $m[0];
    }

    public static function luecke(string $t): bool { return self::lueckeStelle($t) !== ''; }

    /** Fußzeile: Praxis, Datum, Name. */
    public static function fuss(string $praxis, string $name, ?int $jetzt = null): string {
        $t = implode(', ', array_filter([trim($praxis), date('d.m.Y', $jetzt ?? time()), trim($name)], static fn($x) => $x !== ''));
        [, $normal] = self::breiten();
        return implode('', array_filter(mb_str_split(strtr($t, self::ERSATZ)), static fn($z) => isset($normal[$z])));
    }

    /** @param array<string,int> $tab @return list<string> */
    private static function umbruch(string $text, array $tab, float $max): array {
        $breite = static function (string $s) use ($tab): int { $n = 0; foreach (mb_str_split($s) as $z) $n += $tab[$z] ?? 556; return $n; };
        $o = [];
        foreach (explode("\n", $text) as $absatz) {
            $zeile = '';
            foreach (explode(' ', $absatz) as $wort) {
                if ($zeile !== '' && $breite($zeile . ' ' . $wort) <= $max) { $zeile .= ' ' . $wort; continue; }
                if ($zeile !== '') $o[] = $zeile;
                $zeile = '';
                foreach (mb_str_split($wort) as $z) {              // ein Wort, das allein zu breit ist, wird an der Kante getrennt
                    if ($zeile !== '' && $breite($zeile . $z) > $max) { $o[] = $zeile; $zeile = ''; }
                    $zeile .= $z;
                }
            }
            $o[] = $zeile;
        }
        return $o;
    }

    /**
     * Text und Fuß in ein Feld setzen (Punkte des gesendeten Blatts): die größte Schrift, mit der alles hineinpasst. Zeilen mit Grundlinie ab der Oberkante.
     * Gleiche Rechnung wie satz() in antwort.js.
     * @return array{passt:bool,groesse:float,hoehe:float,zeilen:list<array{t:string,x:float,y:float,g:float,fett:bool,b:float}>}
     */
    public static function setzen(string $text, string $fuss, float $breite, float $hoehe): array {
        [$fett, $normal] = self::breiten();
        $innen = $breite - 2 * self::RAND;
        $fz = self::umbruch($fuss, $normal, $innen * 1000 / self::SCHRIFT_FUSS);
        for ($g = self::SCHRIFT[0]; ; $g -= 0.5) {
            $tz = self::umbruch($text, $fett, $innen * 1000 / $g);
            $abstand = $g * self::ZEILE * 0.5;
            $ganz = 2 * self::RAND + count($tz) * $g * self::ZEILE + $abstand + count($fz) * self::SCHRIFT_FUSS * self::ZEILE;
            if ($ganz <= $hoehe || $g <= self::SCHRIFT[1]) break;
        }
        $messen = static function (string $s, array $tab, float $g): float { $n = 0; foreach (mb_str_split($s) as $z) $n += $tab[$z] ?? 556; return $n * $g / 1000; };
        $o = [];
        foreach ($tz as $i => $z) if ($z !== '') $o[] = ['t' => $z, 'x' => (float)self::RAND, 'y' => self::RAND + $i * $g * self::ZEILE + $g * 0.95, 'g' => $g, 'fett' => true, 'b' => $messen($z, $fett, $g)];
        $ab = self::RAND + count($tz) * $g * self::ZEILE + $abstand;
        foreach ($fz as $i => $z) $o[] = ['t' => $z, 'x' => (float)self::RAND, 'y' => $ab + $i * self::SCHRIFT_FUSS * self::ZEILE + self::SCHRIFT_FUSS * 0.95, 'g' => self::SCHRIFT_FUSS, 'fett' => false, 'b' => $messen($z, $normal, self::SCHRIFT_FUSS)];
        return ['passt' => $ganz <= $hoehe, 'groesse' => $g, 'hoehe' => $ganz, 'zeilen' => $o];
    }

    /** Alles, was antwort.js für dieselbe Rechnung braucht. */
    public static function daten(): array {
        [$fett, $normal] = self::breiten();
        return ['fett' => $fett, 'normal' => $normal, 'ersatz' => self::ERSATZ, 'schrift' => self::SCHRIFT, 'fussschrift' => self::SCHRIFT_FUSS, 'zeile' => self::ZEILE, 'rand' => self::RAND,
            'min' => self::FELD_MIN, 'max' => self::TEXT_MAX, 'hoch' => self::FELD_HOCH, 'eigen' => self::EIGEN, 'a4' => self::A4];
    }

    // ---- Leerer Platz --------------------------------------------------------------------------------------------
    /** Größe einer angezeigten Seite (Punkte) auf dem gesendeten Blatt: in A4 eingepasst, quer liegende quer. @return array{0:float,1:float} */
    public static function blatt(float $b, float $h): array {
        $f = min(self::A4[0] / min($b, $h), self::A4[1] / max($b, $h));
        return [$b * $f, $h * $f];
    }

    /**
     * Je Seite Größe auf dem gesendeten Blatt und der größte leere Bereich (Anteile der Seite) – null, wenn keiner groß genug ist. Zwischengespeichert je
     * Fassung der Datei.
     * @return array<int,array{b:float,h:float,feld:array{x:float,y:float,w:float,h:float}|null}>
     */
    public static function plaetze(array $d): array {
        $pdf = Dokumente::pfad($d);
        if (!is_file($pdf)) return [];
        $cache = Speicher::ordner('vorschau') . '/' . (int)$d['id'] . '-platz-' . substr(sha1(filemtime($pdf) . '|' . filesize($pdf) . '|2'), 0, 12) . '.json';
        $o = is_file($cache) ? json_decode((string)file_get_contents($cache), true) : null;
        if (is_array($o)) return $o;
        $o = [];
        foreach (Verarbeitung::grobbilder($pdf, self::SEITEN_MAX) as $nr => $png) {
            $p = self::platz($png);
            if ($p !== null) $o[$nr] = $p;
        }
        foreach (glob(Speicher::ordner('vorschau') . '/' . (int)$d['id'] . '-platz-*.json') ?: [] as $alt) @unlink($alt);
        file_put_contents($cache, json_encode($o));
        @chmod($cache, 0600);
        return $o;
    }

    /** Größter leerer Bereich eines Seitenbilds (Graustufen, 72 dpi: ein Bildpunkt = ein Punkt). null = Bild nicht lesbar. */
    public static function platz(string $png): ?array {
        $bild = @imagecreatefromstring($png);
        if (!$bild) return null;
        imagepalettetotruecolor($bild);
        $w = imagesx($bild); $h = imagesy($bild);
        [$bb, $bh] = self::blatt($w, $h);
        $f = $bb / $w;                                             // Punkte des Blatts je Bildpunkt
        $z = max(3, (int)round(6 / $f));                           // Raster: etwa 2 mm
        $sp = intdiv($w, $z); $zl = intdiv($h, $z);
        $randX = (int)ceil(28 / $f / $z); $randY = (int)ceil(26 / $f / $z);
        $hoch = array_fill(0, $sp + 1, 0);
        $best = [0, 0, 0, 0, 0];                                   // Fläche, x, y, w, h in Zellen
        for ($r = $randY; $r < $zl - $randY; $r++) {
            for ($c = $randX; $c < $sp - $randX; $c++) {
                $leer = true;
                for ($y = $r * $z; $leer && $y < ($r + 1) * $z; $y++) for ($x = $c * $z; $x < ($c + 1) * $z; $x++) if ((imagecolorat($bild, $x, $y) & 0xFF) < 175) { $leer = false; break; }
                $hoch[$c] = $leer ? $hoch[$c] + 1 : 0;
            }
            // größtes Rechteck, dessen Unterkante in dieser Zeile liegt
            $stapel = [];
            for ($c = $randX; $c <= $sp - $randX; $c++) {
                $jetzt = $c < $sp - $randX ? $hoch[$c] : 0;
                $von = $c;
                while ($stapel && end($stapel)[1] >= $jetzt) {
                    [$von, $hh] = array_pop($stapel);
                    $bpt = ($c - $von) * $z * $f; $hpt = $hh * $z * $f;
                    if ($bpt >= self::PLATZ_MIN[0] + 12 && $hpt >= self::PLATZ_MIN[1] + 12 && ($c - $von) * $hh > $best[0]) $best = [($c - $von) * $hh, $von, $r - $hh + 1, $c - $von, $hh];
                }
                $stapel[] = [$von, $jetzt];
            }
        }
        $o = ['b' => round($bb, 2), 'h' => round($bh, 2), 'feld' => null];
        if ($best[0] === 0) return $o;
        $l = 6 / $f;                                               // etwas Luft zum Gedruckten
        $x = $best[1] * $z + $l; $y = $best[2] * $z + $l;
        $bw = $best[3] * $z - 2 * $l; $hw = $best[4] * $z - 2 * $l;
        if ($hw * $f > 160) { $y += 22 / $f; $hw -= 22 / $f; }   // Platz für den Griff, damit er die letzte Zeile darüber nicht verdeckt
        $o['feld'] = ['x' => round($x / $w, 4), 'y' => round($y / $h, 4), 'w' => round($bw / $w, 4), 'h' => round($hw / $h, 4)];
        return $o;
    }

    // ---- PDF -----------------------------------------------------------------------------------------------------
    /** Kopf der eigenen Seite: Praxis und worauf sich die Antwort bezieht. @return list<array{t:string,x:float,y:float,g:float,fett:bool,b:float}> */
    public static function kopfEigen(array $d, string $praxis): array {
        [$fett, $normal] = self::breiten();
        $o = [];
        foreach ([[$praxis !== '' ? $praxis : 'Praxis', 72, 18.0, true], ['Antwort auf ' . (['fax' => 'Ihr Fax', 'kim' => 'Ihre KIM-Nachricht'][$d['quelle']] ?? 'Ihre E-Mail') . ' vom ' . date('d.m.Y, H:i', (int)$d['eingang']) . ' Uhr', 104, 14.0, false]] as [$t, $y, $g, $f]) {
            $tab = $f ? $fett : $normal;
            $t = self::umbruch(implode('', array_filter(mb_str_split(strtr($t, self::ERSATZ)), static fn($z) => isset($tab[$z]))), $tab, 480 * 1000 / $g)[0];
            $n = 0;
            foreach (mb_str_split($t) as $z) $n += $tab[$z];
            $o[] = ['t' => $t, 'x' => 56.0 + self::RAND, 'y' => (float)$y, 'g' => $g, 'fett' => $f, 'b' => $n * $g / 1000];
        }
        return $o;
    }

    /** Eine Seite mit schwarzem Text (Helvetica, WinAnsi). $zeilen mit y ab der Oberkante. */
    private static function textSeite(float $b, float $h, array $zeilen): string {
        $strom = "0 g\n";
        foreach ($zeilen as $z) {
            $t = strtr((string)mb_convert_encoding($z['t'], 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
            $strom .= sprintf("BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n", $z['fett'] ? 'F2' : 'F1', $z['g'], $z['x'], $h - $z['y'], $t);
        }
        $schrift = static fn(string $n): string => '<< /Type /Font /Subtype /Type1 /BaseFont /' . $n . ' /Encoding /WinAnsiEncoding >>';
        $obj = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>', $b, $h),
            '<< /Length ' . strlen($strom) . " >>\nstream\n$strom\nendstream", $schrift('Helvetica'), $schrift('Helvetica-Bold')];
        $pdf = "%PDF-1.4\n";
        $pos = [];
        foreach ($obj as $i => $inh) { $pos[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$inh\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 7\n0000000000 65535 f \n";
        foreach ($pos as $p) $pdf .= sprintf("%010d 00000 n \n", $p);
        return $pdf . "trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** Lage aus dem Browser prüfen. @return array{eigene:bool,seite:int,x:float,y:float,w:float,h:float,nur:bool} */
    public static function lage(array $d, array $p): array {
        $eigene = !empty($p['eigene']);
        $o = ['eigene' => $eigene, 'seite' => $eigene ? 0 : (int)($p['seite'] ?? 0), 'nur' => !empty($p['nur'])];
        if ($eigene) return $o + self::EIGEN;
        if ($o['seite'] < 1 || $o['seite'] > (int)$d['seiten']) throw new \InvalidArgumentException('Diese Seite gibt es nicht.');
        foreach (['x', 'y', 'w', 'h'] as $f) {
            if (!is_numeric($p[$f] ?? null) || !is_finite((float)$p[$f])) throw new \InvalidArgumentException('Die Lage des Textfelds fehlt. Bitte die Seite neu laden.');
            $o[$f] = max(0.0, min(1.0, (float)$p[$f]));
        }
        if ($o['x'] + $o['w'] > 1.002 || $o['y'] + $o['h'] > 1.002) throw new \InvalidArgumentException('Das Textfeld ragt über die Seite hinaus. Bitte verschieben oder kleiner ziehen.');
        return $o;
    }

    /** Die fertige Antwort als PDF: Fax mit dem Text darauf bzw. mit eigener Seite davor. */
    public static function pdf(array $d, string $text, array $lage, string $praxis, string $name, ?int $jetzt = null): string {
        $quelle = Dokumente::pfad($d);
        if (!is_file($quelle)) throw new \InvalidArgumentException('Das Dokument gibt es nicht mehr.');
        $fuss = self::fuss($praxis, $name, $jetzt);
        $zuKlein = 'Der Text passt nicht in das Feld. Bitte das Feld größer ziehen, den Text kürzen oder „Eigene Seite davor“ wählen.';
        $schieben = static fn(array $satz, float $x, float $y): array => array_map(static fn($z) => ['x' => $z['x'] + $x, 'y' => $z['y'] + $y] + $z, $satz['zeilen']);
        if ($lage['eigene']) {
            [$b, $h] = self::A4;
            $satz = self::setzen($text, $fuss, $lage['w'] * $b, $lage['h'] * $h);
            if (!$satz['passt']) throw new \InvalidArgumentException('Der Text ist zu lang für eine Seite. Bitte kürzen.');
            $seite = self::textSeite($b, $h, [...self::kopfEigen($d, $praxis), ...$schieben($satz, $lage['x'] * $b, $lage['y'] * $h)]);
            return $lage['nur'] ? $seite : Verarbeitung::davor($seite, $quelle);
        }
        [$b, $h] = Verarbeitung::seitenGroesse($quelle, $lage['seite']);
        [$b, $h] = self::blatt($b, $h);
        $fb = $lage['w'] * $b; $fh = $lage['h'] * $h;
        if ($fb < self::FELD_MIN[0] - 1 || $fh < self::FELD_MIN[1] - 1) throw new \InvalidArgumentException('Das Textfeld ist zu klein. Bitte größer ziehen.');
        $satz = self::setzen($text, $fuss, $fb, $fh);
        if (!$satz['passt']) throw new \InvalidArgumentException($zuKlein);
        return Verarbeitung::beschriften($quelle, $lage['seite'], $b, $h, self::textSeite($b, $h, $schieben($satz, $lage['x'] * $b, $lage['y'] * $h)), $lage['nur']);
    }

    // ---- Senden --------------------------------------------------------------------------------------------------
    /** Lässt sich auf dieses Dokument per Fax antworten? Kam es per KIM oder E-Mail, muss beim Absender eine Faxnummer im Verzeichnis stehen. */
    public static function moeglich(array $d): bool {
        return ($d['quelle'] === 'fax' || (in_array($d['quelle'], ['kim', 'email'], true) && self::empfaenger($d)['nummer'] !== '')) && (int)$d['seiten'] > 0 && in_array($d['status'], ['offen', 'vidiert', 'arzt', 'erledigt'], true);
    }

    /** Absender des Faxes: Eintrag aus dem Telefonbuch, sonst die übermittelte Nummer mit dem Namen aus dem Dokument; ohne Nummer leer. @return array{name:string,nummer:string} */
    public static function absender(array $d): array {
        $nr = $d['quelle'] === 'fax' && preg_match('/^\+?[0-9]{5,20}$/D', (string)$d['herkunft']) ? Faxen::nummer((string)$d['herkunft']) : '';
        if ($nr === '') return ['name' => '', 'nummer' => ''];
        $c = Faxen::zurFaxnummer($nr);
        return ['name' => $c ? (string)$c['name'] : mb_substr(trim((string)$d['absender']), 0, 80), 'nummer' => $nr];
    }

    /** Wohin eine Antwort per Fax geht: die übermittelte Nummer, bei KIM und E-Mail die Faxnummer aus dem Verzeichnis. @return array{name:string,nummer:string} */
    public static function empfaenger(array $d): array {
        if ($d['quelle'] === 'fax') return self::absender($d);
        $k = AntwortFeld::kontakt($d);
        $nr = Faxen::nummer((string)($k['fax'] ?? ''));
        return $nr === '' ? ['name' => '', 'nummer' => ''] : ['name' => (string)(Faxen::zurFaxnummer($nr)['name'] ?? $k['name']), 'nummer' => $nr];
    }

    /** Jüngste Antwort zu einem Dokument (null = keine). */
    public static function letzte(int $dok): ?array {
        foreach (Faxen::zumDokument($dok) as $f) if ($f['antwort'] !== '') return $f;
        return null;
    }

    /** Gespeicherter Text und Lage einer Antwort. */
    public static function inhalt(array $f): array { $a = json_decode((string)$f['antwort'], true); return is_array($a) ? $a : []; }

    /**
     * Antwort setzen und zurückfaxen. $p: text, eigene|seite|x|y|w|h, nur, name, nummer, akte, erledigt, trotzdem, schluessel. Wer als Ärztin oder Arzt
     * antwortet, hat das Dokument damit gesehen ($vidierbar). Liefert die Nummer des Faxes.
     * @param array{login:string,name:string} $wer
     */
    public static function senden(\PraxisherzModul $k, int $id, array $p, array $wer, bool $vidierbar, ?int $jetzt = null): int {
        $d = Dokumente::eins($id);
        if (!$d || !self::moeglich($d)) throw new \InvalidArgumentException('Auf dieses Dokument lässt sich gerade nicht antworten.');
        if ($d['status'] === 'arzt' && !$vidierbar) throw new \InvalidArgumentException('Das Fax liegt noch bei Ärztin oder Arzt. Bitte zuerst „Vorlage zurückholen“.');
        $s = static fn(string $n): string => is_string($p[$n] ?? null) ? $p[$n] : '';
        if (($da = Faxen::zumSchluessel($s('schluessel'))) !== null && (int)$da['dokument'] === $id && $da['status'] !== 'entwurf') return (int)$da['id'];      // Doppelklick
        Faxen::markePruefen($s('fuer'), Faxen::markeDokument($d), 'Bitte die Seite neu laden (Ihr Text bleibt stehen) und den Empfänger noch einmal prüfen.');
        $text = self::pruefen($s('text'));
        $lage = self::lage($d, $p);
        $akte = isset(self::AKTE[$s('akte')]) ? $s('akte') : '';
        $trotzdem = !empty($p['trotzdem']);
        $platz = null;
        if ($akte !== '') {
            $grund = Akte::antwortHindernis($k, $d, $trotzdem);
            if ($grund !== '') throw new \InvalidArgumentException($grund . ' Oder „Nichts“ für die Akte wählen.');
            if ($trotzdem) Akte::bestaetigen($id, $wer['name']);
            // Per GDT geht der Eintrag später an diesen PC; kennt Praxisherz ihn nicht, bleibt nach der Übertragung der Knopf „Antwort in die Akte“.
            if (Akte::gdt($k)) { try { $platz = ['id' => \PraxisherzGdt::platzHier($k), 'name' => (string)($k->arbeitsplatz()['name'] ?? '')]; } catch (\Throwable) { $platz = null; } }
        }
        $empf = ['name' => $s('name'), 'nummer' => $s('nummer')];
        Faxen::empfaenger([$empf]);                                  // vor der Arbeit am PDF: fehlende oder gesperrte Nummer
        $pdf = self::pdf($d, $text, $lage, trim((string)($k->praxis()['name'] ?? '')), $wer['name'], $jetzt);
        $fax = Faxen::dokumentSenden($id, $pdf, $empf, $wer, $s('schluessel'), ['titel' => 'Antwort: ' . Dokumente::titel($d), 'erledigt' => !empty($p['erledigt']), 'akte' => $akte, 'platz' => $platz,
            'antwort' => ['text' => $text, 'akte' => $akte, 'erledigt' => !empty($p['erledigt']), 'trotzdem' => $trotzdem, 'patient' => $trotzdem ? Akte::patientMarke($d) : '', 'von' => $wer['name'], 'zeit' => $jetzt ?? time()] + $lage]);
        if ($vidierbar && ($d['status'] === 'arzt' || Dokumente::dringendOffen($d)) && !(int)(Dokumente::eins($id)['vidiert_zeit'] ?? 0)) Dokumente::vidieren($id, '', $wer, true);
        if ((Dokumente::eins($id)['status'] ?? '') === 'erledigt') Dokumente::oeffnen($id, $wer['name']);      // bis zur Übertragung wieder offen
        return $fax;
    }
}
