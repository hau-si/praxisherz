<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Kleiner PDF-Schreiber für den ausgefüllten Fragebogen (A4, Helvetica mit WinAnsi, Unterschriften als JPEG über GD).
 * Ohne Fremdbibliothek; Zeichen außerhalb von Windows-1252 werden durch ähnliche ersetzt (ERSATZ), sonst zu „?“.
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
    private string $anhang = '';       // verschlüsselter Nachweis zur Unterschrift (Stiftdaten)
    private bool $deckung = false;      // Zeichnung mit durchscheinenden Strichen: Grafikzustand /Gz nötig

    /** Häufige Zeichen aus Word und PDF, die Windows-1252 nicht kennt; der Wortlaut bleibt lesbar. */
    private const ERSATZ = ["\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '–', "\u{2015}" => '—', "\u{2212}" => '-', "\u{FB00}" => 'ff', "\u{FB01}" => 'fi', "\u{FB02}" => 'fl', "\u{FB03}" => 'ffi', "\u{FB04}" => 'ffl',
        "\u{2610}" => '[ ]', "\u{25A1}" => '[ ]', "\u{2611}" => '[x]', "\u{2612}" => '[x]', "\u{2713}" => '[x]', "\u{2714}" => '[x]', "\u{2264}" => '<=', "\u{2265}" => '>=', "\u{2192}" => '->', "\u{2190}" => '<-', "\u{21D2}" => '=>',
        "\u{25CF}" => '•', "\u{25CB}" => '•', "\u{25AA}" => '•', "\u{25A0}" => '•', "\u{2043}" => '-', "\u{F0B7}" => '•', "\u{2032}" => "'", "\u{2033}" => '"', "\u{1E9E}" => 'SS', "\u{2002}" => ' ', "\u{2003}" => ' ', "\u{2007}" => ' ', "\u{2009}" => ' ',
        "\u{202F}" => ' ', "\u{2028}" => "\n", "\u{2029}" => "\n", "\u{AD}" => '', "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{FEFF}" => '',
        "a\u{308}" => 'ä', "o\u{308}" => 'ö', "u\u{308}" => 'ü', "A\u{308}" => 'Ä', "O\u{308}" => 'Ö', "U\u{308}" => 'Ü', "e\u{301}" => 'é'];
    private const BUCHSTABEN = ['Ł' => 'L', 'ł' => 'l', 'Ő' => 'Ö', 'ő' => 'ö', 'Ű' => 'Ü', 'ű' => 'ü', 'Ą' => 'A', 'ą' => 'a', 'Ć' => 'C', 'ć' => 'c', 'Č' => 'C', 'č' => 'c', 'Ď' => 'D', 'ď' => 'd', 'Đ' => 'D', 'đ' => 'd', 'Ę' => 'E', 'ę' => 'e',
        'Ě' => 'E', 'ě' => 'e', 'Ğ' => 'G', 'ğ' => 'g', 'İ' => 'I', 'ı' => 'i', 'Ń' => 'N', 'ń' => 'n', 'Ň' => 'N', 'ň' => 'n', 'Ř' => 'R', 'ř' => 'r', 'Ś' => 'S', 'ś' => 's', 'Ş' => 'S', 'ş' => 's', 'Ș' => 'S', 'ș' => 's', 'Ť' => 'T', 'ť' => 't',
        'Ţ' => 'T', 'ţ' => 't', 'Ț' => 'T', 'ț' => 't', 'Ů' => 'U', 'ů' => 'u', 'Ź' => 'Z', 'ź' => 'z', 'Ż' => 'Z', 'ż' => 'z', 'Ă' => 'A', 'ă' => 'a', 'Ā' => 'A', 'ā' => 'a', 'Ē' => 'E', 'ē' => 'e', 'Ī' => 'I', 'ī' => 'i', 'Ū' => 'U', 'ū' => 'u'];

    private static function ansi(string $s): string {
        $s = strtr($s, self::ERSATZ + self::BUCHSTABEN);
        $s = (string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $s);
        // Seltene Akzente (Nguyễn, Ķēniņš): Grundbuchstabe statt „?“
        $s = (string)preg_replace_callback('/[^\x00-\x7F]/u', static function (array $m): string {
            if (preg_match('/\p{Mn}/u', $m[0])) return '';
            if (mb_convert_encoding($m[0], 'Windows-1252', 'UTF-8') !== '?') return $m[0];
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $m[0]);
            return is_string($t) && preg_match('/^[A-Za-z]+$/D', $t) ? $t : $m[0];
        }, $s);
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
    }

    private function platz(float $hoehe): void { if ($this->y - $hoehe < self::RAND + 20) $this->neueSeite(); }

    public function text(string $text, float $gr = 10.5, bool $fett = false, float $einzug = 0, string $farbe = '0 0 0'): void {
        $max = self::BREIT - 2 * self::RAND - $einzug;
        foreach (self::umbrechen($text, $gr, $fett, $max) as $z) {
            $this->platz($gr * 1.35);
            $this->y -= $gr * 1.35;
            $this->inhalt .= sprintf("BT /%s %.1F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $fett ? 'F2' : 'F1', $gr, $farbe, self::RAND + $einzug, $this->y, self::esc($z));
        }
    }

    public const BILD_ZU_GROSS = '[Unterschrift nicht darstellbar: Das Bild ist zu groß oder beschädigt. Bitte prüfen.]';

    public function abstand(float $h): void { $this->y -= $h; }

    public function linie(): void {
        $this->platz(8);
        $this->y -= 6;
        $this->inhalt .= sprintf("0.8 0.85 0.84 RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", self::RAND, $this->y, self::BREIT - self::RAND, $this->y);
        $this->y -= 4;
    }

    /** PNG (z. B. Unterschrift) einfügen; ohne GD nur ein Hinweis. Zu große Bilder (Maße aus dem Kopf) werden nie dekodiert, dafür steht ein Hinweis. */
    public function bild(string $png, float $breite = 220, float $einzug = 0): void {
        $jpeg = null;
        $w = $h = 0;
        if (!Boegen::pngZulaessig($png)) { $this->text(self::BILD_ZU_GROSS, 10, false, $einzug, '0.6 0.15 0.1'); return; }
        if (function_exists('imagecreatefromstring')) {
            $i = @imagecreatefromstring($png);
            if ($i !== false) {
                $w = imagesx($i);
                $h = imagesy($i);
                $weiss = imagecreatetruecolor($w, $h);
                imagefill($weiss, 0, 0, imagecolorallocate($weiss, 255, 255, 255));
                imagecopy($weiss, $i, 0, 0, 0, 0, $w, $h);
                ob_start();
                imagejpeg($weiss, null, 85);
                $jpeg = (string)ob_get_clean();
            }
        }
        if ($jpeg === null || $w < 1 || $h < 1) { $this->text('[Unterschrift liegt elektronisch vor]', 10, false, $einzug, '0.35 0.4 0.4'); return; }
        $hoehe = $breite * $h / $w;
        $this->platz($hoehe + 6);
        $this->y -= $hoehe + 4;
        $n = count($this->bilder);
        $this->bilder[] = ['daten' => $jpeg, 'w' => $w, 'h' => $h];
        $this->inhalt .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $breite, $hoehe, self::RAND + $einzug, $this->y, $n);
    }

    /** Zeichnung auf einer Vorlage (Zeichenbild) als Linien, rechts daneben die verwendeten Farben. */
    public function zeichnung(array $b, array $w, float $breite = 230, float $einzug = 8): void {
        $v = Zeichenbild::vorlage($b);
        $f = $breite / $v['b'];
        $this->platz($v['h'] * $f + 8);
        $oben = $this->y - 4;
        $x0 = self::RAND + $einzug;
        $farbe = static fn(string $hex): string => implode(' ', array_map(static fn($t) => sprintf('%.3F', hexdec($t) / 255), str_split(substr($hex, 1), 2)));
        if (isset($v['bild'])) {
            $jpeg = (string)base64_decode(substr((string)$v['bild'], (int)strpos((string)$v['bild'], ',') + 1), true);
            [$bw, $bh] = @getimagesizefromstring($jpeg) ?: [1, 1];
            $this->inhalt .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $breite, $v['h'] * $f, $x0, $oben - $v['h'] * $f, count($this->bilder));
            $this->bilder[] = ['daten' => $jpeg, 'w' => $bw, 'h' => $bh];
        }
        // Ab hier Einheiten der Vorlage: Ursprung links oben, y nach unten; abgeschnitten am Rand der Vorlage
        $this->inhalt .= sprintf("q 1 J 1 j %.4F 0 0 %.4F %.2F %.2F cm 0 0 %d %d re W n 2 w %s RG %s rg\n", $f, -$f, $x0, $oben, $v['b'], $v['h'], $farbe('#5c6e69'), $farbe('#f7f3ee'));
        $pfad = static fn(string $d): string => trim((string)preg_replace_callback('/([MLCZ])([^MLCZ]*)/', static fn($m) => $m[2] . ' ' . ['M' => 'm', 'L' => 'l', 'C' => 'c', 'Z' => 'h'][$m[1]] . ' ', $d));
        foreach ($v['f'] as $d) $this->inhalt .= $pfad($d) . " B\n";
        foreach ($v['l'] as $d) $this->inhalt .= $pfad($d) . " S\n";
        $this->deckung = true;
        $this->inhalt .= '/Gz gs ' . Zeichenbild::BREITE . " w\n";
        foreach ($w['striche'] ?? [] as $s) {
            $this->inhalt .= $farbe(Zeichenbild::FARBEN[$s[0]] ?? Zeichenbild::FARBEN[0]) . ' RG';
            foreach (Zeichenbild::punkte($s, $v) as $i => $p) $this->inhalt .= sprintf(' %.1F %.1F %s', $p[0], $p[1], $i ? 'l' : 'm');
            $this->inhalt .= " S\n";
        }
        $this->inhalt .= "Q\n";
        foreach ($v['t'] as [$x, $y, $t]) {
            $z = self::ansi(Zeichenbild::WORTE[$t]);
            $this->inhalt .= sprintf("BT /F1 8.3 Tf 0.36 0.43 0.41 rg %.2F %.2F Td (%s) Tj ET\n", $x0 + $x * $f - self::breite($z, 8.3, false) / 2, $oben - $y * $f, self::esc($z));
        }
        $y = $oben - 14;
        foreach (Zeichenbild::benutzt($b, $w) as $i => $name) {
            $this->inhalt .= sprintf("q 1 J 9 w %s RG %.2F %.2F m %.2F %.2F l S Q\n", $farbe(Zeichenbild::FARBEN[$i]), $x0 + $breite + 24, $y + 3.5, $x0 + $breite + 24.1, $y + 3.5);
            foreach (self::umbrechen($name, 11, true, self::BREIT - self::RAND - $x0 - $breite - 36) as $z) {
                $this->inhalt .= sprintf("BT /F2 11 Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $x0 + $breite + 36, $y, self::esc($z));
                $y -= 15;
            }
            $y -= 4;
        }
        $this->y = $oben - $v['h'] * $f - 4;
    }

    public function __construct() { $this->neueSeite(); }

    /** Zeilen mittig setzen (für den Aushang). */
    public function mitte(string $text, float $gr, bool $fett = false, string $farbe = '0 0 0'): void {
        foreach (self::umbrechen($text, $gr, $fett, self::BREIT - 2 * self::RAND) as $z) {
            $this->y -= $gr * 1.3;
            $this->inhalt .= sprintf("BT /%s %.1F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $fett ? 'F2' : 'F1', $gr, $farbe, (self::BREIT - self::breite($z, $gr, $fett)) / 2, $this->y, self::esc($z));
        }
    }

    /** QR-Code mittig als Vektorgrafik (scharf in jeder Größe), mit weißem Rand. */
    public function qr(string $daten, float $kante): void {
        $m = Qr::matrix($daten);
        $n = count($m);
        $e = $kante / ($n + 8);
        $x0 = (self::BREIT - $kante) / 2 + 4 * $e;
        $this->y -= $kante;
        $oben = $this->y + $kante - 4 * $e;
        $this->inhalt .= "0 0 0 rg\n";
        foreach ($m as $y => $zeile) {
            for ($x = 0; $x < $n; $x++) {
                if (!$zeile[$x]) continue;
                $lauf = 1;
                while ($x + $lauf < $n && $zeile[$x + $lauf]) $lauf++;
                $this->inhalt .= sprintf("%.3F %.3F %.3F %.3F re\n", $x0 + $x * $e, $oben - ($y + 1) * $e, $lauf * $e, $e);
                $x += $lauf - 1;
            }
        }
        $this->inhalt .= "f\n";
    }

    /** Aushang fürs Wartezimmer (A4): QR-Code zur anonymen Bewertung. */
    public static function aushang(string $praxis, string $link, string $einleitung): string {
        $p = new self();
        $gruen = '0.071 0.412 0.365';
        $p->abstand(30);
        $p->mitte($praxis !== '' ? $praxis : 'Ihre Praxis', 17, false, '0.31 0.39 0.37');
        $p->abstand(26);
        $p->mitte('Wie zufrieden sind Sie mit uns?', 27, true, $gruen);
        $p->abstand(14);
        $p->mitte($einleitung !== '' ? $einleitung : 'Sagen Sie es uns – anonym und in einer Minute.', 15);
        $p->abstand(26);
        $p->qr($link, 290);
        $p->abstand(14);
        $p->mitte('Einfach mit der Handykamera scannen', 18, true);
        $p->abstand(22);
        $p->mitte('Ihre Bewertung ist anonym: ohne Namen, ohne Anmeldung. Sie wird auf Ihrem Handy verschlüsselt; nur die Praxis kann sie lesen.', 11.5, false, '0.31 0.39 0.37');
        $p->abstand(10);
        $p->mitte($link, 8, false, '0.45 0.5 0.5');
        return $p->ausgeben('Vielen Dank für Ihre Rückmeldung');
    }

    /** Aushang mit dem QR-Code eines festen Links (Fragebogen ausfüllen, ohne Einladung). */
    public static function festerLink(string $praxis, string $titel, string $link): string {
        $p = new self();
        $grau = '0.31 0.39 0.37';
        $p->abstand(30);
        $p->mitte($praxis !== '' ? $praxis : 'Ihre Praxis', 17, false, $grau);
        $p->abstand(26);
        $p->mitte($titel, 27, true, '0.071 0.412 0.365');
        $p->abstand(14);
        $p->mitte('Bitte füllen Sie diesen Fragebogen auf Ihrem Handy aus.', 15);
        $p->abstand(26);
        $p->qr($link, 290);
        $p->abstand(14);
        $p->mitte('Einfach mit der Handykamera scannen', 18, true);
        $p->abstand(22);
        $p->mitte('Ihre Antworten werden auf Ihrem Handy verschlüsselt; nur die Praxis kann sie lesen.', 11.5, false, $grau);
        $p->abstand(10);
        $p->mitte($link, 8, false, '0.45 0.5 0.5');
        return $p->ausgeben($titel);
    }

    /** Blatt für den Uhrentest: oben Name, Geburtsdatum und Datum, darunter ein leerer Kreis mit 13 cm Durchmesser. Sonst nichts, auch keine Fußzeile. */
    public static function uhrentest(string $name, string $geburt, string $datum): string {
        $p = new self();
        $klein = 'geb. ' . $geburt . '        ' . $datum;
        $rechts = self::BREIT - self::RAND - self::breite(self::ansi($klein), 11, false);
        $p->inhalt .= sprintf("BT /F1 11.0 Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", $rechts, self::HOCH - self::RAND - 14, self::esc(self::ansi($klein)));
        foreach (self::umbrechen($name, 13, true, $rechts - self::RAND - 14) as $i => $z) $p->inhalt .= sprintf("BT /F2 13.0 Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n", self::RAND, self::HOCH - self::RAND - 14 - $i * 17, self::esc($z));
        $r = 65 * 72 / 25.4;
        $x = self::BREIT / 2;
        $y = self::HOCH / 2;
        $b = $r * 0.5523;       // Bézier-Näherung des Viertelkreises
        $p->inhalt .= sprintf('0 0 0 RG 1.6 w %.2F %.2F m', $x + $r, $y);
        foreach ([[1, 0, 0, 1], [0, 1, -1, 0], [-1, 0, 0, -1], [0, -1, 1, 0]] as [$ax, $ay, $ex, $ey]) $p->inhalt .= sprintf(' %.2F %.2F %.2F %.2F %.2F %.2F c', $x + $ax * $r + $ex * $b, $y + $ay * $r + $ey * $b, $x + $ex * $r + $ax * $b, $y + $ey * $r + $ay * $b, $x + $ex * $r, $y + $ey * $r);
        $p->inhalt .= " s\n";
        return $p->ausgeben('');
    }

    /** PDF als Text; $fuss steht unten auf jeder Seite (mit Seitenzahl), '' = keine Fußzeile. */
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
            $obj[$nr] = "<< /Type /XObject /Subtype /Image /Width {$b['w']} /Height {$b['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($b['daten']) . " >>\nstream\n" . $b['daten'] . "\nendstream";
            $bildRef[] = "/Im$i $nr 0 R";
            $nr++;
        }
        if ($this->anhang !== '') {      // ungepackt, damit stiftdaten.js ihn am Format findet
            $obj[$nr] = '<< /Type /EmbeddedFile /Subtype /application#2Fjson /Params << /Size ' . strlen($this->anhang) . ' >> /Length ' . strlen($this->anhang) . " >>\nstream\n" . $this->anhang . "\nendstream";
            $obj[$nr + 1] = '<< /Type /Filespec /F (' . Stiftdaten::NAME . ') /UF (' . Stiftdaten::NAME . ") /AFRelationship /Data /EF << /F $nr 0 R >> >>";
            $obj[1] = '<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [(' . Stiftdaten::NAME . ') ' . ($nr + 1) . ' 0 R] >> >> /AF [' . ($nr + 1) . ' 0 R] >>';
            $nr += 2;
        }
        $kinder = [];
        $gesamt = count($this->seiten);
        foreach ($this->seiten as $i => $s) {
            if ($fuss !== '') $s .= sprintf("BT /F1 8 Tf 0.4 0.45 0.45 rg %.2F %.2F Td (%s) Tj ET\n", self::RAND, 30.0, self::esc(self::ansi($fuss . ' · Seite ' . ($i + 1) . ' von ' . $gesamt)));
            $obj[$nr] = '<< /Length ' . strlen($s) . " >>\nstream\n" . $s . "endstream";
            $obj[$nr + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $nr . ' 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >>'
                . ($this->deckung ? ' /ExtGState << /Gz << /Type /ExtGState /CA ' . Zeichenbild::DECKUNG . ' >> >>' : '') . ($bildRef ? ' /XObject << ' . implode(' ', $bildRef) . ' >>' : '') . ' >> >>';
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

    private static function zeilenHoehe(string $text, float $gr): float { return count(self::umbrechen($text, $gr, false, self::BREIT - 2 * self::RAND)) * $gr * 1.35; }

    /** Höhe einer Unterschrift samt Überschrift (Bild 200 breit, siehe fragebogen()). */
    private static function unterschriftHoehe(array $b, array $antworten, int $am): float {
        $png = is_string($w = $antworten[$b['id']] ?? null) ? Boegen::png($w) : null;
        [$x, $y] = $png !== null ? (@getimagesizefromstring($png) ?: [1, 0]) : [1, 0];
        $vertrag = Vertrag::fuerPdf($b, $am);
        return min(400.0, 3 + self::zeilenHoehe((string)$b['frage'], 10) + ($vertrag !== '' ? self::zeilenHoehe($vertrag, 10) : 0) + ($y > 0 ? 200 * $y / max(1, $x) + 18 : 15));
    }

    /** Ausgefüllter Fragebogen als PDF. */
    public static function fragebogen(array $e, array $inhalt, string $praxis): string {
        $p = new self();
        $bogen = $e['bogen'];
        $antworten = (array)($inhalt['antworten'] ?? []);
        if ($praxis !== '') $p->text($praxis, 9.5, false, 0, '0.35 0.4 0.4');
        $p->text((string)$e['titel'], 17, true);
        $p->abstand(4);
        $p->text('Patient: ' . $e['name'] . ($e['geburtsdatum'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($e['geburtsdatum'])) : ''), 10.5, true);
        $p->text('Online ausgefüllt am ' . date('d.m.Y \u\m H:i', (int)$e['ausgefuellt']) . ' Uhr', 10);
        $geb = match ((int)$e['geb_ok']) {
            1 => $e['freigegeben_von'] !== '' ? (Einladungen::gebFehlte($e) ? 'Geburtsdatum nach Angabe des Patienten' : 'Geburtsdatum wich ab') . ', von der Praxis geprüft und freigegeben ('  . $e['freigegeben_von'] . ')' : 'Geburtsdatum vom Patienten richtig angegeben',
            0 => Einladungen::gebFehlte($e) ? 'Achtung: Geburtsdatum vom Patienten angegeben, von der Praxis noch nicht geprüft' : 'Achtung: Das eingegebene Geburtsdatum passt nicht',
            default => 'Geburtsdatum nicht geprüft',
        };
        $p->text($geb, 10);
        if ($e['punkte'] !== null && $e['punkte'] !== '') {
            $stufe = Boegen::stufe($bogen, (int)$e['punkte']);
            $p->text('Ergebnis: ' . (int)$e['punkte'] . ' von ' . Boegen::hoechstens($bogen) . ' Punkten' . ($stufe !== '' ? ' – ' . $stufe : ''), 11, true);
        }
        foreach (Boegen::ergebnisse($bogen, $antworten) as $er) {
            $p->text($er['titel'] . ': ' . $er['text'] . ($er['stufe'] !== '' ? ' – ' . $er['stufe'] : ''), 11, true);
        }
        $sprache = (string)($inhalt['sprache'] ?? 'de');
        if ($sprache !== 'de') $p->text('Ausgefüllt auf ' . (Boegen::SPRACHEN_DE[$sprache] ?? $sprache) . '; Auswahlantworten hier auf Deutsch.', 10);
        $uebersetzt = (array)($inhalt['uebersetzt'] ?? []);
        // Kurzfassung für den Arzt: Allergien und Warnzeichen in Großschrift, darunter das Übrige
        $kurz = Kurzfassung::zeilen($bogen, $inhalt);
        if ($kurz['gross'] || $kurz['normal']) $p->abstand(6);
        foreach ($kurz['gross'] as $t) $p->text($t, 12, false, 0, '0.6 0.15 0.1');
        foreach ($kurz['normal'] as $t) $p->text($t, 11);
        $p->linie();
        $nachweis = Abrechnung::imNachweis($bogen, $inhalt);
        $bogen['bausteine'] = array_values($bogen['bausteine'] ?? []);
        foreach ($bogen['bausteine'] as $nr => $b) {
            // Einwilligung zur Verrechnungsstelle: der ganze Text gehört zum Nachweis, nicht nur das „Ja“
            if ($b['typ'] === 'info' && in_array($b['id'], $nachweis, true)) {
                $p->abstand(5);
                if (trim((string)($b['frage'] ?? '')) !== '') $p->text((string)$b['frage'], 11, true);
                foreach (preg_split('/\n/', (string)($b['text'] ?? '')) ?: [] as $zeile) { if (trim($zeile) === '') $p->abstand(4); else $p->text($zeile, 9.5); }
                continue;
            }
            if ($b['typ'] === 'info' || $b['typ'] === 'ergebnis') continue;
            if (!array_key_exists($b['id'], $antworten) && isset($b['wenn'])) continue;     // ausgeblendete Folgefrage
            $gemalt = $b['typ'] === 'zeichnung' && !empty($antworten[$b['id']]['striche']);
            if ($gemalt) $p->platz(230 * Zeichenbild::vorlage($b)['h'] / 360 + 50);      // Frage und Bild auf dieselbe Seite
            // Unterschrift nie ohne ihre Überschrift und möglichst mit dem „Ja“ zur Verrechnungsstelle auf derselben Seite
            $u = ($bogen['bausteine'][$nr + 1]['typ'] ?? '') === 'unterschrift' && Abrechnung::antwort($b, $antworten[$b['id']] ?? null) === 'ja' ? $bogen['bausteine'][$nr + 1] : null;
            if ($b['typ'] === 'unterschrift' || $u) $p->platz(self::unterschriftHoehe($u ?? $b, $antworten, (int)($e['ausgefuellt'] ?? 0)) + ($u ? 14.85 + self::zeilenHoehe((string)$b['frage'], 10) + 3 : 0));
            $p->abstand(3);
            $p->text((string)$b['frage'], 10, false, 0, '0.3 0.36 0.35');
            if (($vertrag = Vertrag::fuerPdf($b, (int)($e['ausgefuellt'] ?? 0))) !== '') $p->text($vertrag, 10);
            $w = $antworten[$b['id']] ?? null;
            $offen = $inhalt['unklar'][$b['id']] ?? null;
            if (is_string($offen)) { $p->text('Eingabe nicht übernommen (bitte prüfen): „' . $offen . '“', 11, true, 8); continue; }
            if ($gemalt) $p->zeichnung($b, $w);
            elseif ($b['typ'] === 'unterschrift' && is_string($w) && ($png = Boegen::png($w)) !== null) {
                $p->bild($png, 200, 8);
                if (($stift = Stiftdaten::zeile($inhalt, (string)$b['id'])) !== '') $p->text($stift, 7.5, false, 8, '0.35 0.4 0.4');
            }
            elseif ($b['typ'] === 'unterschrift' && is_string($w) && $w !== '') $p->text(self::BILD_ZU_GROSS, 10, false, 8, '0.6 0.15 0.1');   // gespeichert vor der Prüfung der Bildmaße: nie als „unterschrieben“ ausgeben
            else $p->text(Boegen::antwortText($b, $w) . Bekannt::zusatz($inhalt, $b['id']), 11, true, 8, Bekannt::zaehltNicht($inhalt, $b['id']) ? '0.6 0.15 0.1' : '0 0 0');
            if (isset($uebersetzt[$b['id']]) && is_string($uebersetzt[$b['id']])) $p->text('Übersetzung (maschinell): ' . $uebersetzt[$b['id']], 10, false, 8, '0.1 0.3 0.55');
        }
        $p->anhang = (string)($inhalt['nachweis']['roh'] ?? '');
        return $p->ausgeben('Fragebogen „' . $e['titel'] . '“ · ' . $e['name'] . ' · Praxisherz');
    }
}
