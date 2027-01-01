<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Aus dem, was der Patient hochgeladen hat, wird genau eine PDF (Anlagen): Fotos werden geprüft, neu gespeichert, gedreht und je Foto zu einer A4-Seite; eine PDF wird
 * immer neu geschrieben, nur ihre Seiten bleiben (wie bei E-Mail-Anhängen im Modul Dokumente). Die Datei des Patienten selbst wird nie weitergegeben. Alles hier kann
 * absichtlich beschädigt sein, fremde Programme laufen deshalb nur mit Zeitgrenze. Läuft nur im Dienst, nie in einer Seite.
 */
final class Dokumentbau {
    /** So groß darf die fertige PDF sein (T2med nimmt höchstens 10 MB, dokumentAblegen der Basis). */
    public const PDF_MAX = 10 * 1024 * 1024;
    /** Ziel für zusammengesetzte Fotos, mit Luft für das Gerüst der PDF. */
    private const ZIEL = 9500000;
    private const PUNKTE_MAX = 50000000;      // Bildpunkte eines Fotos (braucht beim Öffnen vier Bytes je Punkt)
    /** Lange Seite in Bildpunkten und JPEG-Qualität, der Reihe nach, bis die Seite in ihren Anteil passt. Auch die letzte hat auf A4 noch rund 140 Punkte je Zoll.
     *  Reicht das nicht (sehr unruhige Bilder, viele Seiten), wird die Seite weiter verkleinert: Zu groß für T2med wäre die ganze PDF verloren. */
    private const STUFEN = [[2400, 82], [2400, 72], [2100, 70], [1850, 64], [1600, 58]];
    private const ZEIT = 40;
    private const AUSGABE_MAX = 64 * 1024 * 1024;
    private const QPDF = '/usr/bin/qpdf';
    private const GS = '/usr/bin/gs';
    private const HEIF = ['/usr/bin/heif-dec', '/usr/bin/heif-convert'];

    /** Was noch fehlt, um diese Art zu verarbeiten ('' = alles da). Fehlt ein Programm, wartet das Dokument, statt als unlesbar zu gelten. */
    public static function fehlt(string $art): string {
        if (!function_exists('imagecreatefromjpeg')) return 'php-gd';
        if ($art === 'pdf') return !is_executable(self::QPDF) ? 'qpdf' : (!is_executable(self::GS) ? 'ghostscript' : '');
        return $art === 'heic' && !array_filter(self::HEIF, 'is_executable') ? 'libheif-examples' : '';
    }

    // ---- Fotos ----------------------------------------------------------------------------------------------------------------

    /**
     * Fotos zu einer PDF. Jedes kommt erst beim Lesen in den Speicher ($lesen(Nummer) liefert seine Bytes). Ein unlesbares wird zu einer Seite mit diesem Satz, damit auffällt, dass etwas fehlt.
     * @param list<array{a:string,r:int}> $seiten
     * @return array{pdf:string, unlesbar:int}|null null = keines lesbar
     */
    public static function fotos(array $seiten, \Closure $lesen): ?array {
        $rest = self::ZIEL;
        $fertig = [];
        $un = 0;
        foreach ($seiten as $i => $s) {
            $bild = self::foto($lesen($i), $s['a'], $s['r'], intdiv($rest, count($seiten) - count($fertig)));
            if ($bild === null) $un++;
            $rest -= strlen($bild['jpg'] ?? '');      // was eine Seite nicht braucht, kommt den nächsten zugute
            $fertig[] = $bild;
        }
        return $un === count($seiten) ? null : ['pdf' => self::pdf($fertig), 'unlesbar' => $un];
    }

    /** Ein Foto prüfen, drehen, verkleinern und neu speichern; dabei fallen Aufnahmeort und alles andere weg, was nicht Bild ist. @return array{jpg:string, b:int, h:int}|null */
    public static function foto(string $roh, string $art, int $drehen, int $anteil): ?array {
        if ($art === 'heic' && ($roh = self::heic($roh)) === null) return null;
        $info = @getimagesizefromstring($roh);
        if ($info === false || $info[2] !== IMAGETYPE_JPEG || $info[0] < 8 || $info[1] < 8 || $info[0] * $info[1] > self::PUNKTE_MAX) return null;
        $b = @imagecreatefromstring($roh);
        if (!$b instanceof \GdImage) return null;
        unset($roh);
        $b = self::klein($b, self::STUFEN[0][0]);
        if ($drehen % 4 !== 0) {
            $neu = imagerotate($b, -90 * ($drehen % 4), 0xFFFFFF);
            if (!$neu instanceof \GdImage) return null;
            $b = $neu;
        }
        $jpg = '';
        for ($n = 0; $n < 20; $n++) {
            [$kante, $guete] = self::STUFEN[$n] ?? [(int)round(1600 * 0.85 ** ($n + 1 - count(self::STUFEN))), 55];
            $b = self::klein($b, $kante);
            ob_start();
            $ok = imagejpeg($b, null, $guete);
            $jpg = (string)ob_get_clean();
            if (!$ok || $jpg === '') return null;
            if (strlen($jpg) <= $anteil) break;
        }
        return ['jpg' => $jpg, 'b' => imagesx($b), 'h' => imagesy($b)];
    }

    private static function klein(\GdImage $b, int $kante): \GdImage {
        $f = $kante / max(imagesx($b), imagesy($b));
        if ($f >= 1) return $b;
        $neu = imagescale($b, max(1, (int)round(imagesx($b) * $f)), max(1, (int)round(imagesy($b) * $f)), IMG_BILINEAR_FIXED);
        return $neu instanceof \GdImage ? $neu : $b;
    }

    /** HEIC vom iPhone in JPEG (das Programm richtet es nach der Aufnahme aus). */
    private static function heic(string $roh): ?string {
        $tmp = self::tmp();
        try {
            file_put_contents($tmp . '/alt.heic', $roh);
            foreach (self::HEIF as $programm) {
                if (!is_executable($programm)) continue;
                [$c] = self::programm([$programm, '-q', '92', $tmp . '/alt.heic', $tmp . '/neu.jpg']);
                // Mehrere Bilder in einer Datei heißen neu-1.jpg, neu-2.jpg …: das erste zählt
                $f = is_file($tmp . '/neu.jpg') ? $tmp . '/neu.jpg' : (glob($tmp . '/neu-*.jpg')[0] ?? '');
                return $c === 0 && $f !== '' && filesize($f) < 40000000 ? (string)file_get_contents($f) : null;
            }
            return null;
        } finally { self::tmpWeg($tmp); }
    }

    /** Je Bild eine A4-Seite, quer bei breiten Bildern, mit 5 mm Rand; null = Seite mit dem Satz, dass das Foto nicht lesbar war. @param list<array{jpg:string,b:int,h:int}|null> $bilder */
    public static function pdf(array $bilder): string {
        $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        $kinder = [];
        $nr = 4;
        foreach ($bilder as $i => $x) {
            [$pb, $ph] = $x !== null && $x['b'] > $x['h'] ? [841.89, 595.28] : [595.28, 841.89];
            if ($x === null) {
                $quelle = '/Font << /F1 3 0 R >>';
                $inhalt = 'BT /F1 14 Tf 60 ' . sprintf('%.2F', $ph - 90) . ' Td (Seite ' . ($i + 1) . ': Dieses Foto lie' . "\xDF" . ' sich nicht lesen.) Tj ET';
            } else {
                $f = min(($pb - 28.35) / $x['b'], ($ph - 28.35) / $x['h']);
                [$b, $h] = [$x['b'] * $f, $x['h'] * $f];
                $quelle = '/XObject << /B ' . ($nr + 2) . ' 0 R >>';
                $inhalt = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /B Do Q', $b, $h, ($pb - $b) / 2, ($ph - $h) / 2);
            }
            $kinder[] = $nr . ' 0 R';
            $o[$nr] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << %s >> /Contents %d 0 R >>', $pb, $ph, $quelle, $nr + 1);
            $o[$nr + 1] = '<< /Length ' . strlen($inhalt) . " >>\nstream\n" . $inhalt . "\nendstream";
            if ($x !== null) $o[$nr + 2] = '<< /Type /XObject /Subtype /Image /Width ' . $x['b'] . ' /Height ' . $x['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($x['jpg']) . " >>\nstream\n" . $x['jpg'] . "\nendstream";
            $nr += $x === null ? 2 : 3;
        }
        $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kinder) . '] /Count ' . count($kinder) . ' >>';
        ksort($o);
        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $xref = "xref\n0 " . $nr . "\n0000000000 65535 f \n";
        foreach ($o as $n => $text) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $n . " 0 obj\n" . $text . "\nendobj\n";
        }
        return $pdf . $xref . 'trailer << /Size ' . $nr . " /Root 1 0 R >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
    }

    // ---- PDF ------------------------------------------------------------------------------------------------------------------

    /**
     * PDF neu schreiben: Nur die Seiten bleiben (Aussehen und Text). Skripte, Startbefehle, eingebettete Dateien und Links fallen weg, Formularfelder werden aufgedruckt.
     * @return array{pdf:string, seiten:int, auffaellig:bool}|string auffaellig = es steckte mehr darin als Seiten; Grund: 'kennwort' | 'unlesbar' | 'gross'
     */
    public static function pruefen(string $roh): array|string {
        $tmp = self::tmp();
        try {
            $alt = $tmp . '/alt.pdf';
            file_put_contents($alt, $roh);
            [$c] = self::programm([self::QPDF, '--requires-password', $alt]);
            if ($c === 0) return 'kennwort';      // 2 = nicht verschlüsselt, 3 = verschlüsselt, geht aber ohne Kennwort auf
            $n = self::seiten($alt);
            if ($n < 1) return 'unlesbar';
            [$flach, $neu, $fertig] = [$tmp . '/flach.pdf', $tmp . '/neu.pdf', $tmp . '/fertig.pdf'];
            if (!self::qpdf(['--decrypt', '--generate-appearances', '--flatten-annotations=all', '--object-streams=disable', $alt, $flach], $flach)) return 'unlesbar';
            // Manche Scans werden beim Neuschreiben größer: Passen sie dann nicht mehr in T2med, noch einmal mit kleineren Bildern (150 Punkte je Zoll)
            foreach ([[], ['-dPDFSETTINGS=/ebook']] as $kleiner) {
                [$c] = self::programm([self::GS, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', ...$kleiner, '-dCompatibilityLevel=1.7', '-dAutoRotatePages=/None', '-dPreserveAnnots=false',
                    '-dPreserveEmbeddedFiles=false', '-dOmitInfoDate=true', '-dOmitID=true', '-dOmitXMP=true', '-o', $neu, $flach], self::ZEIT);
                // Ghostscript übernimmt Skripte beim Öffnen: nur die Seiten in eine leere PDF
                if ($c !== 0 || !is_file($neu) || !self::qpdf(['--deterministic-id', '--empty', '--pages', $neu, '1-z', '--', $fertig], $fertig)) return 'unlesbar';
                clearstatcache(true, $fertig);
                if (filesize($fertig) <= self::PDF_MAX) break;
            }
            if (self::seiten($fertig) !== $n || self::auffaellig($fertig, '|OpenAction')) return 'unlesbar';
            return filesize($fertig) > self::PDF_MAX ? 'gross' : ['pdf' => (string)file_get_contents($fertig), 'seiten' => $n, 'auffaellig' => self::auffaellig($alt)];
        } finally { self::tmpWeg($tmp); }
    }

    private static function seiten(string $pdf): int {
        [$c, $aus] = self::programm([self::QPDF, '--show-npages', $pdf]);
        return ($c === 0 || $c === 3) && preg_match('/^\s*(\d{1,5})\s*$/', $aus, $m) ? (int)$m[1] : 0;
    }

    /** Skript, Startbefehl oder eingebettete Datei? Ja auch dann, wenn sich die PDF nicht ganz lesen lässt. Ein bloßes Sprungziel beim Öffnen ist harmlos, im Ergebnis ($mehr) steht auch das nicht mehr. */
    private static function auffaellig(string $pdf, string $mehr = ''): bool {
        [$c, $json] = self::programm([self::QPDF, '--json=2', '--json-stream-data=none', '--json-key=qpdf', $pdf]);
        return ($c !== 0 && $c !== 3) || preg_match('#"/(?:JS|AA|RichMedia|XFA|EF|EmbeddedFiles' . $mehr . ')":|"/(?:JavaScript|Launch|Movie|Rendition|SubmitForm|ImportData|GoToE)"#', $json) !== 0;
    }

    private static function qpdf(array $args, string $ziel): bool {
        [$c] = self::programm([self::QPDF, ...$args]);
        return ($c === 0 || $c === 3) && is_file($ziel) && str_starts_with((string)file_get_contents($ziel, false, null, 0, 5), '%PDF-');
    }

    // ---- Programme --------------------------------------------------------------------------------------------------------------

    /** Programm ohne Shell, mit Zeitgrenze und begrenzter Ausgabe. @return array{0:int, 1:string} Rückgabewert (124 = zu lange, 125 = zu viel Ausgabe), Ausgabe */
    private static function programm(array $befehl, int $zeit = self::ZEIT): array {
        $p = @proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
        if (!is_resource($p)) return [127, ''];
        fclose($r[0]);
        $offen = [1 => $r[1], 2 => $r[2]];
        foreach ($offen as $x) stream_set_blocking($x, false);
        $aus = '';
        $ende = microtime(true) + $zeit;
        $code = null;
        while ($offen && $code === null) {
            $lesen = array_values($offen);
            $w = $a = null;
            if (microtime(true) > $ende) $code = 124;
            elseif (@stream_select($lesen, $w, $a, 1) === false) $code = 126;
            else foreach ($offen as $nr => $x) {
                $teil = (string)fread($x, 65536);
                if ($nr === 1) $aus .= $teil;
                if (strlen($aus) > self::AUSGABE_MAX) $code = 125;
                if ($teil === '' && feof($x)) { fclose($x); unset($offen[$nr]); }
            }
        }
        if ($code !== null) proc_terminate($p, 9);
        foreach ($offen as $x) fclose($x);
        $c = proc_close($p);
        return [$code ?? $c, $aus];
    }

    private static function tmp(): string {
        $d = sys_get_temp_dir() . '/fb-dok-' . bin2hex(random_bytes(8));
        if (!mkdir($d, 0700)) throw new \RuntimeException('Kein Platz für Zwischendateien.');
        return $d;
    }

    private static function tmpWeg(string $d): void {
        foreach (glob($d . '/*') ?: [] as $f) @unlink($f);
        @rmdir($d);
    }
}
