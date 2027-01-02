<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Aufbereitung neuer Dokumente (Dienste praxisherz-dokumente-verarbeiten und -aufbereiten, ohne Netz): Eingänge holen (Scaneingang, Fax), leere Seiten
 * entfernen, Seiten richtig herum drehen, Text erkennen (nur wenn die PDF noch keinen hat), verkleinern. Dazu die Seitenbilder für
 * die Ansicht und das Drehen und Löschen einzelner Seiten von Hand.
 *
 * Programme laufen ohne Shell und nur mit Pipes (open_basedir). Zwischendateien liegen im Datenordner und enden auf .pdf bzw. .png:
 * Unter Ubuntu 26.04 dürfen qpdf und Ghostscript (AppArmor) sonst nichts lesen oder schreiben. Deshalb hängt der Dienst auch den Arbeitsspeicher
 * für die Bilder der Texterkennung im Datenordner ein (<daten>/ram).
 */
final class Verarbeitung {
    public const MAX_SEITEN = 60;            // mehr Seiten liest die Texterkennung nicht (Rest bleibt ohne Text)
    public const LEER_ANTEIL = 0.0015;       // weniger dunkle Bildpunkte = leere Seite
    public const DREHEN_SICHERHEIT = 2.0;    // Tesseract „Orientation confidence“; darunter bleibt die Seite, wie sie ist
    public const KLEINER_AB = 400 * 1024;    // Verkleinern lohnt erst ab dieser Größe je Seite
    public const TEXT_MAX = 200_000;
    public const JE_LAUF = 6;

    // ---- Programme -----------------------------------------------------------------------------------------------
    public const ZEIT = 120;                 // Sekunden je Programmaufruf
    public const ZEIT_GS = 300;              // Ghostscript wandelt alle Seiten auf einmal um
    public const ZEIT_DOKUMENT = 480;        // Texterkennung je Dokument; der bis dahin erkannte Text bleibt (der Dienst darf 15 Minuten laufen)
    public const FEHLER_MAX = 65536;         // Fehlerausgabe: mehr wird gelesen, aber nicht behalten
    public const VERSUCHE_MAX = 3;           // ab dem dritten Anlauf kommt ein Dokument ohne Aufbereitung in den Posteingang

    /**
     * Programm ohne Shell starten; liefert [Rückgabewert, Ausgabe, Fehlerausgabe]. Beide Ausgaben werden gleichzeitig gelesen (sonst wartet ein Programm mit viel
     * Fehlertext ewig); nach $zeit Sekunden wird es beendet (Rückgabewert 124). $eingabe geht an die Standardeingabe (Argumente mit Passwort).
     */
    public static function programm(array $befehl, int $zeit = self::ZEIT, string $eingabe = ''): array {
        if (!is_executable($befehl[0])) return [127, '', 'fehlt'];
        putenv('OMP_THREAD_LIMIT=1');   // Texterkennung mit einem Faden: mehrere bremsen sich auf einem ausgelasteten Server gegenseitig aus
        $p = @proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) return [127, '', ''];
        if ($eingabe !== '') fwrite($pipes[0], $eingabe);
        fclose($pipes[0]);
        $aus = [1 => '', 2 => ''];
        $offen = [1 => $pipes[1], 2 => $pipes[2]];
        foreach ($offen as $r) stream_set_blocking($r, false);
        $ende = microtime(true) + max(1, $zeit);
        $zuLang = false;
        while ($offen) {
            $rest = $ende - microtime(true);
            if ($rest <= 0) { $zuLang = true; break; }
            $lesen = array_values($offen);
            $schreiben = $ausnahme = null;
            if (@stream_select($lesen, $schreiben, $ausnahme, (int)$rest, 200000) === false) break;
            foreach ($offen as $nr => $r) {
                $teil = (string)fread($r, 65536);
                if ($nr === 1) $aus[1] .= $teil;
                elseif (strlen($aus[2]) < self::FEHLER_MAX) $aus[2] = substr($aus[2] . $teil, 0, self::FEHLER_MAX);
                if ($teil === '' && feof($r)) { fclose($r); unset($offen[$nr]); }
            }
        }
        if ($offen) proc_terminate($p, 9);
        foreach ($offen as $r) fclose($r);
        $code = proc_close($p);
        return [$zuLang ? 124 : $code, $aus[1], $aus[2]];
    }

    private static function gs(array $args): int { return self::programm(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', ...$args], self::ZEIT_GS)[0]; }

    /** qpdf: 0 = gut, 3 = gut mit Warnungen (leicht beschädigte Datei). */
    private static function qpdf(array $args, string $ziel): bool {
        [$c] = self::programm(['/usr/bin/qpdf', ...$args]);
        return ($c === 0 || $c === 3) && is_file($ziel) && str_starts_with((string)file_get_contents($ziel, false, null, 0, 5), '%PDF-');
    }

    private static function tmp(): string {
        $d = Speicher::ordner('arbeit') . '/' . bin2hex(random_bytes(6));
        mkdir($d, 0700);
        return $d;
    }

    private static function tmpWeg(string $d): void {
        foreach (glob($d . '/*') ?: [] as $f) @unlink($f);
        @rmdir($d);
    }

    public static function seitenZahl(string $pdf): int {
        [$c, $out] = self::programm(['/usr/bin/qpdf', '--show-npages', $pdf]);
        if (($c === 0 || $c === 3) && preg_match('/^\s*(\d{1,5})\s*$/', $out, $m)) return (int)$m[1];
        return (int)preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', (string)@file_get_contents($pdf, false, null, 0, Dokumente::MAX_PDF));
    }

    /**
     * PDF aus einer E-Mail neu schreiben, bevor sie jemand öffnet: nur die Seiten bleiben (Aussehen und Text), alles andere fällt weg – Skripte, eingebettete
     * Dateien, Startbefehle, Links, Formularfelder (ihr Inhalt wird aufgedruckt). Liefert die neue PDF ('rechnung': E-Rechnung mit eingebetteter XML-Datei und
     * sonst nichts Auffälligem, deren Original die Buchhaltung braucht); null = ging nicht (Kennwort, beschädigt), das Original ist dann nicht geprüft.
     */
    public static function sauber(string $inhalt): ?array {
        $tmp = self::tmp();
        try {
            [$alt, $flach, $neu, $fertig] = [$tmp . '/alt.pdf', $tmp . '/flach.pdf', $tmp . '/neu.pdf', $tmp . '/fertig.pdf'];
            file_put_contents($alt, $inhalt);
            if (!self::qpdf(['--generate-appearances', '--flatten-annotations=all', '--object-streams=disable', $alt, $flach], $flach)) return null;
            if (self::gs(['-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.7', '-dAutoRotatePages=/None', '-dPreserveAnnots=false', '-dPreserveEmbeddedFiles=false',
                '-dOmitInfoDate=true', '-dOmitID=true', '-dOmitXMP=true', '-o', $neu, $flach]) !== 0 || !is_file($neu)) return null;
            // Ghostscript übernimmt Skripte beim Öffnen: nur die Seiten in eine leere PDF. Gleiche Datei ⇒ gleiches Ergebnis (Doppelte fallen weiter auf).
            if (!self::qpdf(['--deterministic-id', '--empty', '--pages', $neu, '1-z', '--', $fertig], $fertig)) return null;
            $n = self::seitenZahl($fertig);
            if ($n < 1 || $n !== self::seitenZahl($alt) || filesize($fertig) > Dokumente::MAX_PDF || self::auffaellig($fertig, true)) return null;
            [$c, $liste] = self::programm(['/usr/bin/qpdf', '--list-attachments', $alt]);
            $namen = $c === 0 || $c === 3 ? array_filter(array_map(static fn(string $z): string => strtolower(trim((string)preg_replace('/ -> \d+,\d+$/', '', trim($z)))), explode("\n", $liste)), static fn(string $z): bool => $z !== '' && !str_ends_with($z, 'has no embedded files')) : [];
            $xml = array_filter($namen, static fn(string $z): bool => str_ends_with($z, '.xml'));
            return ['pdf' => (string)file_get_contents($fertig), 'rechnung' => $namen && count($xml) === count($namen) && preg_grep('/factur-x|zugferd|xrechnung/', $xml) && !self::auffaellig($alt, false)];
        } finally { self::tmpWeg($tmp); }
    }

    /** Skript, Startbefehl oder ($dateien) eingebettete Datei in der PDF? Auch dann ja, wenn sie sich nicht ganz lesen lässt. */
    private static function auffaellig(string $pdf, bool $dateien): bool {
        [$c, $json] = self::programm(['/usr/bin/qpdf', '--json=2', '--json-stream-data=none', '--json-key=qpdf', $pdf]);
        return ($c !== 0 && $c !== 3) || preg_match('#"/(?:JS|AA|RichMedia|XFA' . ($dateien ? '|OpenAction|EF|EmbeddedFiles' : '') . ')":|"/(?:JavaScript|Launch|Movie|Rendition|SubmitForm|ImportData)"#', $json) !== 0;
    }

    /** Text der PDF (Textebene), '' wenn sie keinen hat. */
    public static function text(string $pdf): string {
        [$c, $out] = self::programm(['/usr/bin/pdftotext', '-layout', '-l', (string)self::MAX_SEITEN, $pdf, '-']);
        return $c === 0 ? trim((string)preg_replace('/[ \t]+\n/', "\n", (string)preg_replace('/[^\P{C}\n\t\f]/u', '', mb_scrub($out, 'UTF-8')))) : '';
    }

    // ---- Eingänge holen ------------------------------------------------------------------------------------------
    /** Eine Datei gilt als fertig kopiert, wenn sie seit zwei Sekunden weder größer noch neuer geworden ist (Scanner schreiben langsam). */
    private static function fertigKopiert(string $f): bool {
        clearstatcache(true, $f);
        return time() - (int)@filemtime($f) >= 3;
    }

    /** Inhalt als PDF: PDF bleibt; JPEG und PNG (und was GD sonst liest) werden zu einer A4-Seite. */
    public static function alsPdf(string $inhalt): string {
        if ($inhalt === '' || strlen($inhalt) > Dokumente::MAX_PDF) throw new \InvalidArgumentException('Datei leer oder zu groß (höchstens 30 MB).');
        if (str_starts_with($inhalt, '%PDF-')) return $inhalt;
        $info = @getimagesizefromstring($inhalt);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP], true)) throw new \InvalidArgumentException('Nur PDF oder Bilder (JPEG, PNG).');
        if ($info[0] * $info[1] > 60_000_000) throw new \InvalidArgumentException('Das Bild ist zu groß.');
        $bild = @imagecreatefromstring($inhalt);
        if (!$bild) throw new \InvalidArgumentException('Bild nicht lesbar.');
        $w = imagesx($bild); $h = imagesy($bild);
        $weiss = imagecreatetruecolor($w, $h);
        imagefill($weiss, 0, 0, (int)imagecolorallocate($weiss, 255, 255, 255));
        imagecopy($weiss, $bild, 0, 0, 0, 0, $w, $h);      // Transparenz wird weiß
        ob_start();
        imagejpeg($weiss, null, 88);
        $jpeg = (string)ob_get_clean();
        [$sw, $sh] = $w > $h ? [842, 595] : [595, 842];
        $f = min($sw / $w, $sh / $h);
        $strom = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im0 Do Q', $w * $f, $h * $f, ($sw - $w * $f) / 2, ($sh - $h * $f) / 2);
        $obj = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $sw $sh] /Resources << /XObject << /Im0 5 0 R >> >> /Contents 4 0 R >>",
            4 => '<< /Length ' . strlen($strom) . " >>\nstream\n$strom\nendstream",
            5 => "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . " >>\nstream\n$jpeg\nendstream"];
        $pdf = "%PDF-1.4\n";
        $pos = [];
        foreach ($obj as $nr => $inh) { $pos[$nr] = strlen($pdf); $pdf .= "$nr 0 obj\n$inh\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($pos as $p) $pdf .= sprintf("%010d 00000 n \n", $p);
        return $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /**
     * Neue Dateien übernehmen: aus dem Scaneingang (Freigabe „Scaneingang“, Ordner <daten>/scan) und empfangene Faxe von der Telefonanlage (Austauschordner mit dem Modul Telefon,
     * Paar <name>.pdf + <name>.json). Übernommene Dateien werden dort gelöscht; Unlesbares wandert nach <daten>/scan-fehler. Liefert die Anzahl.
     */
    public static function holen(): int {
        $n = 0;
        foreach (glob(Speicher::ordner('scan') . '/*') ?: [] as $f) {
            $name = basename($f);
            if (!is_file($f) || is_link($f) || str_starts_with($name, '.') || !self::fertigKopiert($f)) continue;
            try {
                $roh = @file_get_contents($f, false, null, 0, Dokumente::MAX_PDF + 1);
                if ($roh === false) continue;   // noch gesperrt (Scanner schreibt)
                if (Dokumente::anlegen('scan', self::alsPdf($roh), $name, (int)filemtime($f))) $n++;
                @unlink($f);
            } catch (\InvalidArgumentException $e) {
                // wirklich unlesbar (weder PDF noch Bild, zu groß): beiseitelegen, der Posteingang zeigt „n Scans nicht lesbar“
                error_log('dokumente: Scaneingang: eine Datei ist nicht lesbar: ' . $e->getMessage());
                @rename($f, Speicher::ordner('scan-fehler') . '/' . date('Ymd-His') . '-' . substr((string)preg_replace('/[^A-Za-z0-9._-]/', '_', $name), -120));
            } catch (\Throwable $e) {
                error_log('dokumente: Scaneingang: eine Datei ließ sich gerade nicht übernehmen: ' . $e->getMessage());   // Platte voll, Datenbank gesperrt: bleibt liegen, nächster Versuch in einer Minute
            }
        }
        // Empfangene Faxe legt die Telefonanlage als Paar <name>.pdf + <name>.json in den Austauschordner (die JSON-Datei zuletzt).
        $faxe = 0;
        if (@is_dir(Faxen::$austausch . '/empfang')) foreach (glob(Faxen::$austausch . '/empfang/*.json') ?: [] as $j) {
            $pdf = substr($j, 0, -5) . '.pdf';
            if (is_link($j) || is_link($pdf) || !is_file($pdf) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,150}\.json$/D', basename($j))) continue;
            try {
                $meta = json_decode((string)file_get_contents($j, false, null, 0, 20000), true);
                $nr = is_array($meta) && is_scalar($meta['absender'] ?? null) ? (string)preg_replace('/[^0-9+]/', '', (string)$meta['absender']) : '';
                $zeit = is_array($meta) ? (int)strtotime((string)($meta['empfangen'] ?? '')) : 0;
                if ($zeit <= 0 || $zeit > time() + 300) $zeit = (int)filemtime($pdf);
                if (Dokumente::anlegen('fax', (string)file_get_contents($pdf, false, null, 0, Dokumente::MAX_PDF + 1), $nr !== '' ? $nr : 'unbekannter Nummer', $zeit)) { $n++; $faxe++; }
            } catch (\InvalidArgumentException $e) {
                error_log('dokumente: ein empfangenes Fax ist nicht lesbar und wird verworfen: ' . $e->getMessage());
            } catch (\Throwable $e) {
                error_log('dokumente: ein Fax ließ sich nicht übernehmen: ' . $e->getMessage());
                continue;   // bleibt liegen (z. B. Speicherplatz), nächster Versuch in einer Minute
            }
            @unlink($pdf); @unlink($j);
        }
        self::$neueFaxe = $faxe;
        return $n;
    }

    // ---- Nicht lesbare Scans (Ordner scan-fehler) ----
    /** @return list<array{name:string,zeit:int,groesse:int}> neueste zuerst */
    public static function scanFehler(): array {
        $l = [];
        foreach (glob(Speicher::$data . '/scan-fehler/*') ?: [] as $f) if (is_file($f) && !is_link($f)) $l[] = ['name' => basename($f), 'zeit' => (int)filemtime($f), 'groesse' => (int)filesize($f)];
        usort($l, fn($a, $b) => [$b['zeit'], $b['name']] <=> [$a['zeit'], $a['name']]);
        return $l;
    }

    public static function scanFehlerPfad(string $name): string {
        $f = Speicher::$data . '/scan-fehler/' . $name;
        // Maßgeblich ist, was die Liste zeigt (dort nie Verweise oder Pfade) – so geht es auch mit den langen Namen von früher.
        if (!in_array($name, array_column(self::scanFehler(), 'name'), true)) throw new \InvalidArgumentException('Diese Datei gibt es nicht mehr.');
        return $f;
    }

    /** Endgültig löschen oder noch einmal in den Scaneingang legen (z. B. nach einem Update, das die Datei lesen kann); ein neuer Scan gleichen Namens bleibt. */
    public static function scanFehlerWeg(string $name, bool $nochmal): void {
        $f = self::scanFehlerPfad($name);
        if ($nochmal) {
            $scan = Speicher::ordner('scan') . '/';
            $neu = (string)preg_replace('/^\d{8}-\d{6}-/', '', $name);
            if ($neu === '' || file_exists($scan . $neu)) $neu = bin2hex(random_bytes(4)) . '-' . substr($name, -200);
            // link() legt nur an, was es noch nicht gibt (rename überschriebe einen Scan, der gerade erst ankam); kann der Datenträger das nicht, bleibt rename.
            $ok = @link($f, $scan . $neu) ? @unlink($f) : (!file_exists($scan . $neu) && @rename($f, $scan . $neu));
        } else $ok = @unlink($f);
        if (!$ok) throw new \RuntimeException('Das ließ sich nicht ausführen. Bitte noch einmal versuchen.');
    }

    /** Seitenbilder und Fundstellen, die seit $tage Tagen niemand neu erzeugt hat, löschen (sie entstehen beim Ansehen wieder). Liefert die Anzahl. */
    public static function vorschauAufraeumen(int $tage = 2, ?int $jetzt = null): int {
        $n = 0;
        foreach (glob(Speicher::ordner('vorschau') . '/*') ?: [] as $f) if (is_file($f) && (int)filemtime($f) < ($jetzt ?? time()) - $tage * 86400 && @unlink($f)) $n++;
        return $n;
    }

    /** Anzahl der beim letzten holen() übernommenen Faxe (für die E-Mail „Neues Fax“). */
    public static int $neueFaxe = 0;

    // ---- Aufbereiten ---------------------------------------------------------------------------------------------
    /** Läuft gerade keine Aufbereitung? (für den Haken „busy“) */
    public static function frei(): bool {
        $l = @fopen(Speicher::$data . '/.verarbeiten.lock', 'c');
        if (!$l) return true;
        $frei = flock($l, LOCK_EX | LOCK_NB);
        if ($frei) flock($l, LOCK_UN);
        fclose($l);
        return $frei;
    }

    /** Marke für den Dienst praxisherz-dokumente-aufbereiten (.path): Es gibt neue Dokumente. Der Dienst entfernt sie beim Start. */
    public static function markeSetzen(): bool {
        if (!Speicher::pdo()->query("SELECT 1 FROM dokumente WHERE status = 'neu' AND quelle != 'mail' LIMIT 1")->fetchColumn()) return false;
        return touch(Speicher::$data . '/aufbereiten.an');
    }

    /**
     * Zwischendateien (Ordner arbeit) nach $alt Sekunden entfernen: Bricht systemd oder ein Stromausfall einen Lauf ab, bleiben Seitenbilder, Anhänge
     * und PDFs von Patienten sonst für immer liegen. Bei Unterordnern zählt die jüngste Datei darin; Verweisen wird nie gefolgt. Liefert die Zahl.
     */
    public static function resteEntfernen(int $alt = 86400, ?int $jetzt = null): int {
        $grenze = ($jetzt ?? time()) - $alt;
        $zeit = static function (string $p) use (&$zeit): int {
            $t = (int)(@lstat($p)['mtime'] ?? time());
            if (is_dir($p) && !is_link($p)) foreach (array_diff(scandir($p) ?: [], ['.', '..']) as $n) $t = max($t, $zeit("$p/$n"));
            return $t;
        };
        $weg = static function (string $p) use (&$weg): void {
            if (is_link($p) || !is_dir($p)) { @unlink($p); return; }
            foreach (array_diff(scandir($p) ?: [], ['.', '..']) as $n) $weg("$p/$n");
            @rmdir($p);
        };
        $n = 0;
        $ordner = Speicher::ordner('arbeit');
        foreach (array_diff(scandir($ordner) ?: [], ['.', '..']) as $name) {
            if ($zeit("$ordner/$name") >= $grenze) continue;
            $weg("$ordner/$name");
            $n++;
        }
        return $n;
    }

    /** Neue Dokumente aufbereiten (älteste zuerst), höchstens $max je Lauf oder bis $sekunden vorbei sind. Liefert die Anzahl. */
    public static function lauf(int $max = self::JE_LAUF, int $sekunden = 300): int {
        $lock = fopen(Speicher::$data . '/.verarbeiten.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return 0;
        $start = time();
        $n = 0;
        try {
            self::besuchsdruck();
            foreach (Speicher::pdo()->query("SELECT id FROM dokumente WHERE status = 'neu' AND quelle != 'mail' ORDER BY eingang, id LIMIT " . $max)->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                if (time() - $start > $sekunden) break;
                self::aufbereiten((int)$id);
                $n++;
                self::besuchsdruck();          // ein Ausdruck für den Hausbesuch wartet nicht hinter einem Stapel Scans
            }
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        return $n;
    }

    /** So viele Ausdrucke für Hausbesuche gingen in diesem Lauf an die Basis. */
    public static int $besuchsdrucke = 0;

    private static function besuchsdruck(): void {
        try { self::$besuchsdrucke += Besuchsdruck::lauf(dk_modul()); } catch (\Throwable $e) { error_log('dokumente: Ausdrucke für Hausbesuche nicht übergeben (' . get_class($e) . ')'); }
    }

    /**
     * Ein Dokument aufbereiten. Jeder Schritt ist einzeln abschaltbar und darf scheitern, ohne dass das Dokument verloren geht: es kommt
     * dann so in den Posteingang, wie es ist. Danach wartet es auf die KI (Status „lesen“) oder geht gleich an die Anmeldung („offen“).
     */
    public static function aufbereiten(int $id): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['status'] !== 'neu') return;
        $pdf = Dokumente::pfad($d);
        $schritte = [];
        $text = '';
        // Vor dem Start mitzählen: Stirbt der Dienst an diesem Dokument (Absturz, Zeitgrenze), kommt es nach zwei Anläufen ohne Aufbereitung herein, statt alles aufzuhalten.
        Speicher::pdo()->prepare('UPDATE dokumente SET versuche = versuche + 1 WHERE id = ?')->execute([$id]);
        try {
            if (!is_file($pdf)) throw new \RuntimeException('Datei fehlt.');
            if ((int)$d['versuche'] + 1 >= self::VERSUCHE_MAX) throw new \RuntimeException('zwei Anläufe abgebrochen.');
            $seiten = self::seitenZahl($pdf);
            if ($seiten < 1) throw new \RuntimeException('PDF nicht lesbar.');
            if (Speicher::wert('leer') === '1' && $seiten > 1 && ($weg = self::leereEntfernen($pdf, $seiten))) {
                $schritte[] = $weg === 1 ? '1 leere Seite entfernt' : $weg . ' leere Seiten entfernt';
                $seiten -= $weg;
            }
            $text = self::text($pdf);
            if (mb_strlen(preg_replace('/\s+/u', '', $text) ?? '') < 20 * min($seiten, 3) && Speicher::wert('ocr') === '1' && is_executable('/usr/bin/tesseract')) {
                [$text, $gedreht, $ganz] = self::erkennen($pdf, Speicher::wert('drehen') === '1');
                if ($gedreht) $schritte[] = $gedreht === 1 ? '1 Seite gedreht' : $gedreht . ' Seiten gedreht';
                $schritte[] = $ganz ? 'Text erkannt' : 'Text nur teilweise erkannt';
            }
            if (Speicher::wert('verkleinern') === '1' && ($gespart = self::verkleinern($pdf, $seiten))) $schritte[] = 'verkleinert (' . $gespart . ' % kleiner)';
        } catch (\Throwable $e) {
            error_log('dokumente: Aufbereitung von Dokument ' . $id . ' unvollständig: ' . $e->getMessage());
            $schritte[] = 'Aufbereitung unvollständig';
        }
        clearstatcache(true, $pdf);
        Dokumente::setzen($id, ['status' => Ki::an() ? 'lesen' : 'offen', 'seiten' => is_file($pdf) ? self::seitenZahl($pdf) : 0, 'groesse' => (int)@filesize($pdf),
            'text' => mb_substr($text, 0, self::TEXT_MAX), 'schritte' => implode(', ', $schritte), 'versuche' => 0]);
        if ($schritte) Dokumente::vermerken($id, '', ucfirst(implode(', ', $schritte)));
        // Was die Praxis ohne KI weiß (eArztbrief, Regeln, bekannte Absender), und der Vergleich mit schon vorhandenen Dokumenten.
        // Was jemand schon während der Aufbereitung eingetragen hat, bleibt; danach steht der Vergleichsstand für die KI fest.
        $hand = Ki::vonHand(Dokumente::eins($id) ?? $d);
        try { Wissen::anwenden($id); if ($hand) Dokumente::setzen($id, $hand); Wissen::doppeltSuchen($id); } catch (\Throwable $e) { error_log('dokumente: Vorgaben für Dokument ' . $id . ' nicht angewendet: ' . get_class($e)); }
        try { Frist::vorschlagen($id); } catch (\Throwable $e) { error_log('dokumente: Frist für Dokument ' . $id . ' nicht geprüft: ' . get_class($e)); }
        $d = Dokumente::eins($id);
        if ($d && $d['status'] === 'lesen') Ki::vorherMerken($d);
    }

    /** Anteil dunkler Bildpunkte eines Graustufenbilds (Rand von 4 % bleibt außen vor: Lochung, Scanschatten, Faxkopfzeile nicht). */
    public static function dunkelAnteil(string $png): float {
        $b = @imagecreatefrompng($png);
        if (!$b) return 1.0;
        $w = imagesx($b); $h = imagesy($b);
        $rx = (int)($w * 0.04); $ry = (int)($h * 0.04);
        $dunkel = $alle = 0;
        for ($y = $ry; $y < $h - $ry; $y += 2) for ($x = $rx; $x < $w - $rx; $x += 2) {
            $alle++;
            $c = imagecolorat($b, $x, $y);
            $grau = imageistruecolor($b) ? (($c >> 16 & 255) + ($c >> 8 & 255) + ($c & 255)) / 3 : (imagecolorsforindex($b, $c)['red'] ?? 255);
            if ($grau < 150) $dunkel++;
        }
        return $alle ? $dunkel / $alle : 1.0;
    }

    /** Leere Seiten entfernen (nie alle). Liefert, wie viele entfernt wurden. */
    public static function leereEntfernen(string $pdf, int $seiten): int {
        $tmp = self::tmp();
        try {
            if (self::gs(['-sDEVICE=pnggray', '-r40', '-dLastPage=' . self::MAX_SEITEN, '-o', $tmp . '/l%03d.png', $pdf]) !== 0) return 0;
            $bleiben = $leer = [];
            foreach (glob($tmp . '/l*.png') ?: [] as $i => $bild) (self::dunkelAnteil($bild) < self::LEER_ANTEIL ? $leer[] = $i + 1 : $bleiben[] = $i + 1);
            if (!$leer || !$bleiben) return 0;
            for ($s = self::MAX_SEITEN + 1; $s <= $seiten; $s++) $bleiben[] = $s;   // nicht geprüfte Seiten bleiben
            $neu = $tmp . '/neu.pdf';
            if (!self::qpdf([$pdf, '--pages', '.', implode(',', $bleiben), '--', $neu], $neu)) return 0;
            return self::ersetzen($pdf, $neu) ? count($leer) : 0;
        } finally { self::tmpWeg($tmp); }
    }

    private static function ersetzen(string $pdf, string $neu): bool {
        chmod($neu, 0600);
        return rename($neu, $pdf);
    }

    /** Richtung einer Seite (Bild mit 300 dpi): Grad im Uhrzeigersinn, um die sie gedreht werden muss (0, 90, 180, 270); 0 bei unsicherer Erkennung. */
    public static function richtung(string $bild): int {
        [$c, $out] = self::programm(['/usr/bin/tesseract', $bild, 'stdout', '--dpi', '300', '--psm', '0']);
        if ($c !== 0 || !preg_match('/^Rotate:\s*(\d+)/m', $out, $r) || !preg_match('/^Orientation confidence:\s*([0-9.]+)/m', $out, $s)) return 0;
        return in_array((int)$r[1], [90, 180, 270], true) && (float)$s[1] >= self::DREHEN_SICHERHEIT ? (int)$r[1] : 0;
    }

    /** Seiten drehen ([Seite => Grad im Uhrzeigersinn]). */
    public static function seitenDrehen(string $pdf, array $drehen): bool {
        if (!$drehen) return true;
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            $args = [$pdf];
            foreach ($drehen as $seite => $grad) $args[] = '--rotate=+' . (int)$grad . ':' . (int)$seite;
            $args[] = $neu;
            return self::qpdf($args, $neu) && self::ersetzen($pdf, $neu);
        } finally { self::tmpWeg($tmp); }
    }

    /** Ordner im Arbeitsspeicher für die Seitenbilder der Texterkennung (nur im Dienst aufbereiten, Obergrenze dort); null = der des Dienstes. */
    public static ?string $ram = null;

    /** Ordner im Arbeitsspeicher oder '' (nicht eingehängt, z. B. außerhalb des Dienstes): Dann liegen die Bilder wie die übrigen Zwischendateien auf der Platte. */
    private static function ram(): string {
        $r = self::$ram ?? Speicher::$data . '/ram';
        $a = @stat($r); $b = @stat(Speicher::$data);
        return $a && $b && $a['dev'] !== $b['dev'] && is_writable($r) ? $r : '';
    }

    /**
     * Text erkennen: Seite für Seite als Bild (300 dpi, Graustufen), auf Wunsch falsch herum liegende Seiten in der PDF drehen, dann Tesseract (Deutsch).
     * Jedes Bild ist gleich nach dem Lesen wieder weg. Die erkannte Schrift liegt danach unsichtbar in der PDF (durchsuchbar, markierbar). Liefert [Text, Zahl
     * gedrehter Seiten, vollständig?]. Nach $zeit Sekunden ist Schluss: der bis dahin erkannte Text bleibt; eine Seite, an der Tesseract scheitert, bleibt ohne Text.
     */
    public static function erkennen(string $pdf, bool $drehen, int $zeit = self::ZEIT_DOKUMENT): array {
        $ende = microtime(true) + $zeit;
        $tmp = self::tmp();
        $ram = self::ram();
        $schnell = $ram !== '' ? $ram . '/' . bin2hex(random_bytes(6)) : '';
        if ($schnell !== '' && !@mkdir($schnell, 0700)) $schnell = '';
        try {
            $falsch = $text = $ebenen = [];
            $ganz = true;
            $bilder = 0;
            for ($nr = 1, $n = min(self::seitenZahl($pdf), self::MAX_SEITEN); $nr <= $n; $nr++) {
                if (microtime(true) >= $ende) { $ganz = false; break; }
                $s = self::seiteLesen($pdf, $nr, $schnell !== '' ? $schnell : $tmp, $drehen, $ende, self::MALEN);
                // Der Arbeitsspeicher reicht nicht (sehr große Seite): diese Seite auf der Platte
                if ($s['text'] === null && $schnell !== '') $s = self::seiteLesen($pdf, $nr, $tmp, $drehen, $ende, ['png']);
                if ($s['bild']) $bilder++;
                if ($s['grad']) $falsch[$nr] = $s['grad'];
                if ($s['text'] === null) { $ganz = false; $text[] = ''; continue; }
                $text[] = $s['text'];
                if ($s['ebene'] !== '' && count($ebenen) === $nr - 1) $ebenen[] = $s['ebene'];      // lückenlos von vorn, damit Ebene und Seite zusammenpassen
            }
            if (!$bilder) throw new \RuntimeException('Seiten ließen sich nicht in Bilder umwandeln.');
            // Alle Drehungen auf einmal: Die PDF wird dafür nur einmal neu geschrieben. Ging es nicht, passen die Ebenen nicht zu den Seiten; der Text bleibt.
            if ($falsch && !self::seitenDrehen($pdf, $falsch)) $falsch = $ebenen = [];
            if (trim(implode('', $text)) === '' && !$ganz) throw new \RuntimeException('Texterkennung nicht möglich.');
            if ($ebenen) {
                $schicht = $tmp . '/ebene.pdf';
                $neu = $tmp . '/neu.pdf';
                if (self::qpdf(['--empty', '--pages', ...$ebenen, '--', $schicht], $schicht) && self::qpdf([$pdf, '--overlay', $schicht, '--', $neu], $neu)) self::ersetzen($pdf, $neu);
            }
            return [mb_scrub(implode("\n\f\n", $text), 'UTF-8'), count($falsch), $ganz];
        } finally {
            self::tmpWeg($tmp);
            if ($schnell !== '') self::tmpWeg($schnell);
        }
    }

    /** Ist die Bilddatei vollständig? PNG: Schlusszeichen da; PGM (8 Bit): Kopf und genau Breite × Höhe Bildpunkte. */
    public static function bildGanz(string $bild): bool {
        clearstatcache(true, $bild);
        $n = is_file($bild) ? (int)filesize($bild) : 0;
        if ($n < 100) return false;
        $kopf = (string)file_get_contents($bild, false, null, 0, 1000);
        if (str_starts_with($kopf, "\x89PNG")) return str_contains((string)file_get_contents($bild, false, null, $n - 12), 'IEND');
        return preg_match('/^P5\s+(?:#[^\n]*\n\s*)*([1-9]\d{0,5})\s+(?:#[^\n]*\n\s*)*([1-9]\d{0,5})\s+255\s/', $kopf, $m) === 1 && $n === strlen($m[0]) + (int)$m[1] * (int)$m[2];
    }

    /** Seitenbilder als PGM: Packen und Auspacken fallen weg, dafür 8,7 MB je A4-Seite. Was so nicht in den Arbeitsspeicher passt (ab etwa A1), wird als PNG gemalt. */
    private const MALEN = ['pgm', 'png'];

    /**
     * Eine Seite lesen; die Zwischenbilder liegen in $o und sind danach weg, nur die Textebene bleibt bis zum Ende des Dokuments.
     * text = null: nicht gelesen (Seite nicht umwandelbar, Tesseract gescheitert, Zeit um). grad = so weit liegt die Seite falsch (die PDF bleibt unverändert).
     * $arten: als pgm oder png malen, der Reihe nach, bis eines vollständig ist.
     * @param list<string> $arten @return array{text:?string,ebene:string,grad:int,bild:bool}
     */
    private static function seiteLesen(string $pdf, int $nr, string $o, bool $drehen, float $ende, array $arten): array {
        $e = ['text' => null, 'ebene' => '', 'grad' => 0, 'bild' => false];
        $basis = sprintf('%s/t%03d', $o, $nr);
        $eine = $o . '/seite.pdf';
        $rest = static fn(): int => max(1, min(self::ZEIT, (int)ceil($ende - microtime(true))));
        // Nur ein vollständiges Bild zählt: Ist der Speicher voll, endet die Datei mittendrin. Liefert den Namen des Bilds, '' = ging nicht
        $malen = static function (string $aus, int $seite) use ($o, $arten, $rest): string {
            foreach ($arten as $art) {
                $bild = $o . '/seite.' . $art;
                [$c] = self::programm(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=' . ['pgm' => 'pgmraw', 'png' => 'pnggray'][$art], '-r300', '-dFirstPage=' . $seite, '-dLastPage=' . $seite, '-o', $bild, $aus], $rest());
                if ($c === 0 && self::bildGanz($bild)) return $bild;
                @unlink($bild);
            }
            return '';
        };
        try {
            if (($bild = $malen($pdf, $nr)) === '') return $e;
            $e['bild'] = true;
            if ($drehen && ($grad = self::richtung($bild)) && self::qpdf([$pdf, '--pages', '.', (string)$nr, '--', '--rotate=+' . $grad . ':1', $eine], $eine)) {
                if (($bild = $malen($eine, 1)) === '') return $e;
                $e['grad'] = $grad;
            }
            [$c] = self::programm(['/usr/bin/tesseract', $bild, $basis, '--dpi', '300', '-l', 'deu', '--psm', '3', '-c', 'textonly_pdf=1', 'txt', 'pdf'], $rest());
            if ($c !== 0 || !is_file("$basis.txt")) return $e;
            $e['text'] = trim(str_replace("\f", '', (string)file_get_contents("$basis.txt")));
            if (is_file("$basis.pdf")) $e['ebene'] = "$basis.pdf";
            return $e;
        } finally {
            foreach ([$o . '/seite.pgm', $o . '/seite.png', $eine, "$basis.txt", ...($e['text'] === null ? ["$basis.pdf"] : [])] as $f) @unlink($f);
        }
    }

    /**
     * Große Scans verkleinern (Bilder auf 150 dpi, Text und Textebene bleiben). Nur wenn die Datei je Seite groß ist und das Ergebnis
     * mindestens ein Fünftel kleiner wird. Liefert die Ersparnis in Prozent (0 = nichts geändert).
     */
    public static function verkleinern(string $pdf, int $seiten): int {
        clearstatcache(true, $pdf);
        $vorher = (int)filesize($pdf);
        if ($seiten < 1 || $vorher / $seiten < self::KLEINER_AB) return 0;
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            $code = self::gs(['-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6', '-dPDFSETTINGS=/ebook', '-dAutoRotatePages=/None', '-dDetectDuplicateImages=true', '-o', $neu, $pdf]);
            if ($code !== 0 || !is_file($neu) || self::seitenZahl($neu) !== $seiten) return 0;
            $nachher = (int)filesize($neu);
            if ($nachher < 1000 || $nachher > $vorher * 0.8) return 0;
            return self::ersetzen($pdf, $neu) ? (int)round(100 - $nachher * 100 / $vorher) : 0;
        } finally { self::tmpWeg($tmp); }
    }

    // ---- Ansicht und Seiten von Hand -----------------------------------------------------------------------------
    /** Seite als Bild (PNG oder JPEG, 150 dpi, groß lesbar) für die Ansicht; zwischengespeichert in <daten>/vorschau, je Fassung der Datei. */
    public static function seitenbild(array $d, int $seite): string {
        if ($seite < 1 || $seite > max(1, (int)$d['seiten'])) throw new \InvalidArgumentException('Seite nicht gefunden.');
        return self::bild(Dokumente::pfad($d), $seite, (string)(int)$d['id']);
    }

    /** Eine Seite einer PDF als Bild, zwischengespeichert unter <daten>/vorschau/<kennung>-<seite>-<fassung>.png oder .jpg – was von beiden kleiner ist. */
    public static function bild(string $pdf, int $seite, string $kennung): string {
        if ($seite < 1 || !is_file($pdf) || !preg_match('/^f?[0-9]{1,9}$/D', $kennung)) throw new \InvalidArgumentException('Seite nicht gefunden.');
        $stamm = Speicher::ordner('vorschau') . '/' . $kennung . '-' . $seite . '-';
        $cache = $stamm . substr(sha1(filemtime($pdf) . '|' . filesize($pdf) . '|150'), 0, 12);
        foreach (['.png', '.jpg'] as $e) if (is_file($cache . $e)) return (string)file_get_contents($cache . $e);
        $tmp = self::tmp();
        try {
            $ziel = $tmp . '/seite.png';
            $code = self::gs(['-sDEVICE=png16m', '-r150', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-dFirstPage=' . $seite, '-dLastPage=' . $seite, '-o', $ziel, $pdf]);
            $bild = $code === 0 && is_file($ziel) ? (string)file_get_contents($ziel) : '';
        } finally { self::tmpWeg($tmp); }
        if (!str_starts_with($bild, "\x89PNG")) throw new \RuntimeException('Keine Ansicht möglich.');
        $jpg = self::alsJpeg($bild);
        $endung = '.png';
        if ($jpg !== '' && strlen($jpg) < strlen($bild)) [$bild, $endung] = [$jpg, '.jpg'];
        foreach (glob($stamm . '*.{png,jpg}', GLOB_BRACE) ?: [] as $alt) @unlink($alt);
        file_put_contents($cache . $endung, $bild);
        @chmod($cache . $endung, 0600);
        return $bild;
    }

    /** Dieselbe Seite als JPEG (Scans sind so viel kleiner, digital erzeugte Seiten größer); '' bei sehr großen Seiten – sie bräuchten zu viel Arbeitsspeicher. */
    private static function alsJpeg(string $png): string {
        $i = @getimagesizefromstring($png);
        if (!$i || $i[0] * $i[1] > 10_000_000 || !($b = @imagecreatefromstring($png))) return '';
        ob_start();
        imagejpeg($b, null, 85);
        return (string)ob_get_clean();
    }

    public static function bildArt(string $bild): string { return str_starts_with($bild, "\xFF\xD8") ? 'image/jpeg' : 'image/png'; }

    /** Seitenbilder und Fundstellen eines Dokuments („12“) oder Faxes („f12“) verwerfen: erledigt, geändert oder gelöscht. Beim Ansehen entstehen sie neu. */
    public static function vorschauWeg(string $kennung): void {
        foreach (glob(Speicher::ordner('vorschau') . '/' . $kennung . '-*.{png,jpg,json}', GLOB_BRACE) ?: [] as $f) @unlink($f);
    }

    private static function bearbeitbar(int $id): array {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!in_array($d['status'], ['lesen', 'offen', 'vidiert', 'arzt'], true)) throw new \InvalidArgumentException('Die Seiten dieses Dokuments lassen sich gerade nicht ändern.');
        if ((int)$d['dok_ok']) throw new \InvalidArgumentException('Das Dokument liegt schon in der Akte; die Seiten bleiben, wie sie sind.');
        return $d;
    }

    /** Eine Seite von Hand drehen (90 nach rechts, 270 = nach links, 180). */
    public static function drehen(int $id, int $seite, int $grad, string $wer): void {
        $d = self::bearbeitbar($id);
        if (!in_array($grad, [90, 180, 270], true) || $seite < 1 || $seite > (int)$d['seiten']) throw new \InvalidArgumentException('Seite oder Drehung ungültig.');
        if (!self::seitenDrehen(Dokumente::pfad($d), [$seite => $grad])) throw new \RuntimeException('Die Seite ließ sich nicht drehen.');
        self::nachAenderung($d, $wer, 'Seite ' . $seite . ' gedreht');
    }

    /** Eine Seite von Hand entfernen (die letzte bleibt). */
    public static function seiteLoeschen(int $id, int $seite, string $wer): void {
        $d = self::bearbeitbar($id);
        $n = (int)$d['seiten'];
        if ($n < 2) throw new \InvalidArgumentException('Die letzte Seite bleibt. Legen Sie das Dokument stattdessen in den Papierkorb.');
        if ($seite < 1 || $seite > $n) throw new \InvalidArgumentException('Seite nicht gefunden.');
        $pdf = Dokumente::pfad($d);
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            $bleiben = implode(',', array_values(array_diff(range(1, $n), [$seite])));
            if (!self::qpdf([$pdf, '--pages', '.', $bleiben, '--', $neu], $neu) || !self::ersetzen($pdf, $neu)) throw new \RuntimeException('Die Seite ließ sich nicht entfernen.');
        } finally { self::tmpWeg($tmp); }
        self::nachAenderung($d, $wer, 'Seite ' . $seite . ' entfernt');
    }

    /**
     * Sammelscan trennen: Die Seiten ab $ab werden ein eigenes Dokument (gleicher Eingang, wird neu aufbereitet und gelesen), dieses
     * behält die Seiten davor. Liefert die Nummer des neuen Dokuments.
     */
    public static function teilen(int $id, int $ab, string $wer): int {
        $d = self::bearbeitbar($id);
        $n = (int)$d['seiten'];
        if ($ab < 2 || $ab > $n) throw new \InvalidArgumentException('Hier lässt sich das Dokument nicht teilen.');
        $pdf = Dokumente::pfad($d);
        $tmp = self::tmp();
        try {
            $vorn = $tmp . '/vorn.pdf';
            $hinten = $tmp . '/hinten.pdf';
            if (!self::qpdf([$pdf, '--pages', '.', '1-' . ($ab - 1), '--', $vorn], $vorn) || !self::qpdf([$pdf, '--pages', '.', $ab . '-' . $n, '--', $hinten], $hinten)) throw new \RuntimeException('Das Dokument ließ sich nicht teilen.');
            $neu = Dokumente::anlegen((string)$d['quelle'], (string)file_get_contents($hinten), (string)$d['herkunft'], (int)$d['eingang']);
            if ($neu === 0) throw new \InvalidArgumentException('Die abgetrennten Seiten gibt es schon als eigenes Dokument.');
            if (!self::ersetzen($pdf, $vorn)) throw new \RuntimeException('Das Dokument ließ sich nicht teilen.');
        } finally { self::tmpWeg($tmp); }
        // Text der KIM-Nachricht, Warnung zur Signatur und der Weg für eine Antwort gelten für beide; der Patient aus dem Arztbrief nicht
        $bei = json_decode((string)$d['vorgabe'], true);
        $bei = is_array($bei) ? array_intersect_key($bei, ['text' => 1, 'warnung' => 1]) : [];
        Dokumente::setzen($neu, ['kim' => (int)$d['kim']] + ($bei ? ['vorgabe' => (string)json_encode($bei, JSON_UNESCAPED_UNICODE)] : []));
        Dokumente::vermerken($neu, $wer, 'Abgetrennt von einem Dokument mit ' . $n . ' Seiten (ab Seite ' . $ab . ')');
        self::nachAenderung($d, $wer, 'Geteilt: Seiten ab ' . $ab . ' sind ein eigenes Dokument');
        return $neu;
    }

    /** Nur die erste Seite von $pdf nach $ziel (endet auf .pdf); false = nichts geschrieben. */
    public static function ersteSeite(string $pdf, string $ziel): bool {
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            return self::qpdf([$pdf, '--pages', '.', '1', '--', $neu], $neu) && self::ersetzen($ziel, $neu);
        } finally { self::tmpWeg($tmp); }
    }

    /** Mehrere PDF-Dateien hintereinander zu einer; liefert den Inhalt. @param list<string> $pfade */
    public static function zusammen(array $pfade): string {
        if (count($pfade) === 1) return (string)file_get_contents($pfade[0]);
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            if (!self::qpdf(['--empty', '--pages', ...$pfade, '--', $neu], $neu)) throw new \RuntimeException('Die Seiten ließen sich nicht zusammenfügen.');
            return (string)file_get_contents($neu);
        } finally { self::tmpWeg($tmp); }
    }

    // ---- Antwort auf ein Fax (Antwort::pdf) ----
    /** Seiten als grobe Graustufenbilder (72 dpi: ein Bildpunkt = ein Punkt), so wie sie angezeigt werden. @return array<int,string> Seite → PNG */
    public static function grobbilder(string $pdf, int $max, int $ab = 1): array {
        $tmp = self::tmp();
        $o = [];
        try {
            self::gs(['-sDEVICE=pnggray', '-r72', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-dFirstPage=' . $ab, '-dLastPage=' . ($ab + $max - 1), '-o', $tmp . '/g%03d.png', $pdf]);
            foreach (glob($tmp . '/g*.png') ?: [] as $f) if (preg_match('/g(\d+)\.png$/D', $f, $m)) $o[$ab + (int)$m[1] - 1] = (string)file_get_contents($f);
        } finally { self::tmpWeg($tmp); }
        ksort($o);
        return $o;
    }

    /** Angezeigte Größe einer Seite in Punkten (mit Drehung). @return array{0:int,1:int} */
    public static function seitenGroesse(string $pdf, int $seite): array {
        $i = @getimagesizefromstring(self::grobbilder($pdf, 1, $seite)[$seite] ?? '');
        if (!$i || $i[0] < 1 || $i[1] < 1) throw new \RuntimeException('Diese Seite ist nicht lesbar.');
        return [$i[0], $i[1]];
    }

    /**
     * Eine Seite beschriften: Sie wird zuerst auf genau $b × $h Punkte gebracht (Drehung und Ausschnitt sind danach fest), dann kommt $schicht (eine Seite
     * gleicher Größe) darüber. Die übrigen Seiten bleiben, wie sie sind; mit $nur entfallen sie. Liefert die neue PDF, $pdf bleibt unverändert.
     */
    public static function beschriften(string $pdf, int $seite, float $b, float $h, string $schicht, bool $nur = false): string {
        $n = self::seitenZahl($pdf);
        $tmp = self::tmp();
        try {
            [$eine, $blatt, $text, $fertig, $ganz] = [$tmp . '/eine.pdf', $tmp . '/blatt.pdf', $tmp . '/text.pdf', $tmp . '/fertig.pdf', $tmp . '/ganz.pdf'];
            file_put_contents($text, $schicht);
            // Die Drehung zuerst in den Inhalt übernehmen: Ghostscript lässt /Rotate beim Einpassen weg, die Seite stünde sonst anders als angezeigt
            if (!self::qpdf([$pdf, '--pages', '.', (string)$seite, '--', '--flatten-rotation', $eine], $eine)) throw new \RuntimeException('Der Text ließ sich nicht auf das Fax setzen.');
            $code = self::gs(['-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6', '-dAutoRotatePages=/None', sprintf('-dDEVICEWIDTHPOINTS=%.2F', $b), sprintf('-dDEVICEHEIGHTPOINTS=%.2F', $h),
                '-dFIXEDMEDIA', '-dPDFFitPage', '-o', $blatt, $eine]);
            if ($code !== 0 || !is_file($blatt) || !self::qpdf([$blatt, '--overlay', $text, '--', $fertig], $fertig)) throw new \RuntimeException('Der Text ließ sich nicht auf das Fax setzen.');
            if ($nur || $n < 2) return (string)file_get_contents($fertig);
            $teile = [];
            if ($seite > 1) array_push($teile, $pdf, '1-' . ($seite - 1));
            array_push($teile, $fertig, '1');
            if ($seite < $n) array_push($teile, $pdf, ($seite + 1) . '-' . $n);
            if (!self::qpdf(['--empty', '--pages', ...$teile, '--', $ganz], $ganz)) throw new \RuntimeException('Der Text ließ sich nicht auf das Fax setzen.');
            return (string)file_get_contents($ganz);
        } finally { self::tmpWeg($tmp); }
    }

    /**
     * Drehung aller Seiten fest in den Inhalt übernehmen (vor dem Faxen: die Telefonanlage passt die Seiten mit Ghostscript ein und beachtet /Rotate dabei nicht,
     * ein von selbst richtig gedrehtes Fax ginge sonst kopfüber hinaus). $ziel endet auf .pdf (AppArmor). false = nichts geschrieben, das Original geht auch.
     */
    public static function flach(string $pdf, string $ziel): bool { return self::qpdf([$pdf, '--flatten-rotation', $ziel], $ziel); }

    /** Eine eigene Seite vor ein Dokument legen; liefert die neue PDF. */
    public static function davor(string $seite, string $pdf): string {
        $tmp = self::tmp();
        try {
            file_put_contents($tmp . '/vorn.pdf', $seite);
            return self::zusammen([$tmp . '/vorn.pdf', $pdf]);
        } finally { self::tmpWeg($tmp); }
    }

    /** Zwei Dokumente zusammenfügen: $anderes wird hinten angehängt und wandert in den Papierkorb (dort noch 7 Tage). */
    public static function anhaengen(int $id, int $anderes, string $wer): void {
        $d = self::bearbeitbar($id);
        $x = $anderes !== $id ? Dokumente::eins($anderes) : null;
        if (!$x || !in_array($x['status'], ['lesen', 'offen', 'vidiert'], true) || (int)$x['dok_ok']) throw new \InvalidArgumentException('Das zweite Dokument lässt sich gerade nicht anhängen.');
        if ((int)$d['seiten'] + (int)$x['seiten'] > 300) throw new \InvalidArgumentException('Zusammen wären es zu viele Seiten.');
        $pdf = Dokumente::pfad($d);
        $tmp = self::tmp();
        try {
            $neu = $tmp . '/neu.pdf';
            if (!self::qpdf(['--empty', '--pages', $pdf, Dokumente::pfad($x), '--', $neu], $neu) || filesize($neu) > Dokumente::MAX_PDF || !self::ersetzen($pdf, $neu)) throw new \RuntimeException('Die Dokumente ließen sich nicht zusammenfügen.');
        } finally { self::tmpWeg($tmp); }
        Beilagen::kopieren($anderes, $id);
        Dokumente::setzen($anderes, ['status' => 'papierkorb', 'vor_papierkorb' => $x['status']]);
        Dokumente::vermerken($anderes, $wer, 'An ein anderes Dokument angehängt');
        // „Patient stimmt“ galt nur für die bisherigen Seiten – außer das angehängte Dokument gehört sicher demselben Patienten
        $gleicher = Akte::patientMarke($x) === Akte::patientMarke($d) && Akte::zweifel($x) === '';
        Dokumente::setzen($id, ['pruef' => hash_file('sha256', $pdf), 'gleich' => 0] + ($gleicher ? [] : ['p_bestaetigt' => '']));
        self::nachAenderung($d, $wer, 'Dokument mit ' . (int)$x['seiten'] . ((int)$x['seiten'] === 1 ? ' Seite' : ' Seiten') . ' angehängt');
    }

    private static function nachAenderung(array $d, string $wer, string $was): void {
        $pdf = Dokumente::pfad($d);
        clearstatcache(true, $pdf);
        self::vorschauWeg((string)(int)$d['id']);
        Dokumente::setzen((int)$d['id'], ['seiten' => self::seitenZahl($pdf), 'groesse' => (int)filesize($pdf), 'text' => mb_substr(self::text($pdf), 0, self::TEXT_MAX)]);
        Dokumente::vermerken((int)$d['id'], $wer, $was);
    }
}
