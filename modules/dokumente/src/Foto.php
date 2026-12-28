<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Dokument mit dem Handy fotografieren: Jede Seite wird zugeschnitten (heller Bogen auf dunklerem Untergrund), gerade gedreht (schräg gehaltenes
 * Handy, bis etwa 7 Grad) und aufgehellt; die Seiten liegen je Person im Ordner <daten>/foto/<kennung>, bis „Fertig“ daraus ein Dokument im
 * Posteingang macht. Eine perspektivische Entzerrung gibt es nicht: das Blatt bitte von oben aufnehmen.
 */
final class Foto {
    public const MAX_SEITEN = 20;
    public const KANTE = 2000;       // längere Kante der gespeicherten Seite in Bildpunkten (A4 bei etwa 170 dpi)
    public const ALTER = 86400;      // liegen gebliebene Seiten verschwinden nach einem Tag
    public const WINKEL = 7.0;       // bis zu so vielen Grad wird gerade gedreht
    public const BILD_MAX = 60_000_000;

    /** Foto → aufbereitetes JPEG. */
    public static function aufbereiten(string $inhalt): string {
        $info = @getimagesizefromstring($inhalt);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new \InvalidArgumentException('Nur Fotos (JPEG oder PNG).');
        if ($info[0] * $info[1] > self::BILD_MAX) throw new \InvalidArgumentException('Das Foto ist zu groß.');
        $b = @imagecreatefromstring($inhalt);
        if (!$b) throw new \InvalidArgumentException('Foto nicht lesbar.');
        $b = self::kleiner($b, self::KANTE);
        $r = self::rand($b);
        if ($r) $b = imagecrop($b, ['x' => $r[0], 'y' => $r[1], 'width' => $r[2], 'height' => $r[3]]) ?: $b;
        $w = self::schraege($b);
        if ($w !== 0.0) {
            $d = imagerotate($b, $w, 0xFFFFFF);
            if ($d) $b = $d;
        }
        $hell = self::papierHell($b);
        if ($hell < 235) imagefilter($b, IMG_FILTER_BRIGHTNESS, min(60, 240 - $hell));
        imagefilter($b, IMG_FILTER_CONTRAST, -12);
        ob_start();
        imagejpeg($b, null, 85);
        return (string)ob_get_clean();
    }

    private static function kleiner(\GdImage $b, int $kante): \GdImage {
        $w = imagesx($b); $h = imagesy($b);
        $f = $kante / max($w, $h);
        $zw = $f < 1 ? max(1, (int)round($w * $f)) : $w;
        $zh = $f < 1 ? max(1, (int)round($h * $f)) : $h;
        $z = imagecreatetruecolor($zw, $zh);
        imagefill($z, 0, 0, 0xFFFFFF);
        imagecopyresampled($z, $b, 0, 0, 0, 0, $zw, $zh, $w, $h);   // macht auch aus Palette und Transparenz ein Farbbild auf Weiß
        return $z;
    }

    /** Graustufen eines verkleinerten Bildes. @return array{0:list<list<int>>,1:int,2:int} Zeilen, Breite, Höhe */
    private static function grau(\GdImage $b, int $breite): array {
        $k = self::kleiner($b, (int)round($breite * max(1, imagesy($b) / imagesx($b))));
        $w = imagesx($k); $h = imagesy($k);
        $o = [];
        for ($y = 0; $y < $h; $y++) {
            $z = [];
            for ($x = 0; $x < $w; $x++) { $c = imagecolorat($k, $x, $y); $z[] = (int)((($c >> 16 & 255) * 3 + ($c >> 8 & 255) * 6 + ($c & 255)) / 10); }
            $o[] = $z;
        }
        return [$o, $w, $h];
    }

    /** Heller Bogen auf dunklerem Untergrund: Ausschnitt [x, y, breite, höhe] oder null, wenn das Blatt das Bild schon füllt bzw. nichts Eindeutiges da ist. */
    public static function rand(\GdImage $b): ?array {
        [$g, $w, $h] = self::grau($b, 120);
        $spalten = array_fill(0, $w, 0);
        $zeilen = [];
        foreach ($g as $z) { $zeilen[] = array_sum($z) / $w; foreach ($z as $x => $v) $spalten[$x] += $v / $h; }
        $lauf = static function (array $m): ?array {
            $lo = min($m); $hi = max($m);
            if ($hi - $lo < 50) return null;
            $mitte = ($lo + $hi) / 2;
            $best = [0, 0]; $von = -1;
            foreach ([...$m, -1] as $i => $v) {
                if ($v > $mitte) { if ($von < 0) $von = $i; continue; }
                if ($von >= 0 && $i - $von > $best[1]) $best = [$von, $i - $von];
                $von = -1;
            }
            return $best[1] >= 0.45 * count($m) ? $best : null;
        };
        $x = $lauf($spalten); $y = $lauf($zeilen);
        if (!$x && !$y) return null;
        $x ??= [0, $w]; $y ??= [0, $h];
        if ($x[1] >= 0.97 * $w && $y[1] >= 0.97 * $h) return null;
        $fx = imagesx($b) / $w; $fy = imagesy($b) / $h;
        $o = [(int)round($x[0] * $fx), (int)round($y[0] * $fy), (int)round($x[1] * $fx), (int)round($y[1] * $fy)];
        return $o[2] >= 50 && $o[3] >= 50 ? $o : null;
    }

    /** Winkel in Grad (für imagerotate), um den das Bild gedreht werden muss, damit die Textzeilen waagrecht stehen; 0.0, wenn nichts zu tun oder nichts zu erkennen ist. */
    public static function schraege(\GdImage $b): float {
        $k = self::kleiner($b, 220);
        [$g, $w, $h] = self::grau($k, imagesx($k));
        $mittel = 0;
        foreach ($g as $z) $mittel += array_sum($z);
        $grenze = (int)($mittel / max(1, $w * $h) * 0.75);
        $wert = static function (\GdImage $bild) use ($grenze): float {
            $w = imagesx($bild); $h = imagesy($bild); $s = 0.0;
            for ($y = 0; $y < $h; $y++) {
                $n = 0;
                for ($x = 0; $x < $w; $x++) { $c = imagecolorat($bild, $x, $y); if ((($c >> 16 & 255) * 3 + ($c >> 8 & 255) * 6 + ($c & 255)) / 10 < $grenze) $n++; }
                $s += $n * $n;
            }
            return $s;
        };
        $null = $wert($k);
        if ($null <= 0) return 0.0;
        $best = 0.0; $bestWert = $null;
        for ($a = -self::WINKEL; $a <= self::WINKEL; $a += 0.5) {
            if ($a == 0.0) continue;
            $d = imagerotate($k, $a, 0xFFFFFF);
            if (!$d) continue;
            $v = $wert($d);
            if ($v > $bestWert) { $bestWert = $v; $best = $a; }
        }
        return $bestWert >= 1.2 * $null ? $best : 0.0;
    }

    /** Helligkeit des Papiers (80. Hundertstel der Graustufen). */
    private static function papierHell(\GdImage $b): int {
        [$g] = self::grau($b, 80);
        $alle = array_merge(...$g);
        sort($alle);
        return $alle ? $alle[(int)(count($alle) * 0.8)] : 255;
    }

    // ---- Seiten sammeln -------------------------------------------------------------------------------------------
    public static function ordner(string $login): string {
        return Speicher::ordner('foto') . '/' . substr(hash('sha256', $login), 0, 16);
    }

    /** @return list<string> Dateien der aufgenommenen Seiten in ihrer Reihenfolge */
    public static function seiten(string $login): array {
        $l = glob(self::ordner($login) . '/*.pdf') ?: [];
        sort($l);
        return $l;
    }

    /** Eine Seite dazulegen; liefert die Zahl der Seiten. */
    public static function seite(string $login, string $inhalt): int {
        $da = self::seiten($login);
        if (count($da) >= self::MAX_SEITEN) throw new \InvalidArgumentException('Höchstens ' . self::MAX_SEITEN . ' Seiten je Dokument. Bitte erst „Fertig“ wählen.');
        $pdf = Verarbeitung::alsPdf(self::aufbereiten($inhalt));
        $o = self::ordner($login);
        if (!is_dir($o)) mkdir($o, 0700, true);
        $nr = $da ? (int)basename(end($da), '.pdf') + 1 : 1;
        $ziel = sprintf('%s/%03d.pdf', $o, $nr);
        if (file_put_contents($ziel, $pdf, LOCK_EX) === false) throw new \RuntimeException('Die Seite ließ sich nicht speichern.');
        chmod($ziel, 0600);
        return count($da) + 1;
    }

    /** Aus den Seiten ein Dokument im Posteingang machen; liefert die Nummer (0 = dasselbe liegt schon da). */
    public static function fertig(string $login, string $name): int {
        $seiten = self::seiten($login);
        if (!$seiten) throw new \InvalidArgumentException('Es ist noch keine Seite aufgenommen.');
        $id = Dokumente::anlegen('foto', Verarbeitung::zusammen($seiten), 'Foto.pdf');
        if ($id > 0) Dokumente::vermerken($id, $name, 'Fotografiert (' . count($seiten) . (count($seiten) === 1 ? ' Seite' : ' Seiten') . ')');
        self::verwerfen($login);
        return $id;
    }

    public static function verwerfen(string $login): void {
        foreach (self::seiten($login) as $f) @unlink($f);
        @rmdir(self::ordner($login));
    }

    /** Liegen gebliebene Seiten entfernen (Haken „verarbeiten“). */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $n = 0;
        foreach (glob(Speicher::ordner('foto') . '/*/*.pdf') ?: [] as $f) if ((int)filemtime($f) < $jetzt - self::ALTER && @unlink($f)) $n++;
        foreach (glob(Speicher::ordner('foto') . '/*', GLOB_ONLYDIR) ?: [] as $o) @rmdir($o);
        return $n;
    }
}
