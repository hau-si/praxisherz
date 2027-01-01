<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Anhänge des QM: PDF, Bilder und Videos zu Mitteilungen, Diskussionen, Lektionen und Markierungen. Große Dateien kommen in Teilen (php post_max_size 8 MB)
 * und werden erst am Ende geprüft und übernommen; der Typ zählt nach dem Inhalt, nie nach dem Namen. Mit dem Eintrag gehen auch seine Dateien.
 */
final class Dateien {
    use Helfer;

    public const TEIL = 7_000_000;
    public const MAX_DOKUMENT = 20_000_000;
    public const MAX_VIDEO = 200_000_000;
    public const MAX_JE_EINTRAG = 10;
    /** Alle Anhänge zusammen; darüber zuerst aufräumen, damit die Sicherung nicht vollläuft. */
    public const MAX_GESAMT = 5_000_000_000;
    public const ARTEN = ['brett', 'diskussion', 'markierung', 'lektion'];
    public const BILD = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    public const VIDEO = ['mp4' => 'video/mp4', 'webm' => 'video/webm'];

    /** @return list<array> */
    public static function liste(string $art, int $bezug): array { return self::tun('SELECT * FROM dateien WHERE art = ? AND bezug = ? ORDER BY id', [$art, $bezug])->fetchAll(); }
    public static function eine(int $id): ?array { return self::tun('SELECT * FROM dateien WHERE id = ?', [$id])->fetch() ?: null; }
    public static function pfad(array $d): string { return Speicher::ordner('dateien') . '/' . (int)$d['id'] . '.' . $d['typ']; }

    /** Typ nach den ersten Bytes; null = nicht erlaubt. */
    public static function typ(string $datei): ?string {
        $f = @fopen($datei, 'rb');
        if (!$f) return null;
        $kopf = (string)fread($f, 16);
        fclose($f);
        if (str_starts_with($kopf, '%PDF-')) return 'pdf';
        if (substr($kopf, 4, 4) === 'ftyp') return in_array(substr($kopf, 8, 4), ['heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'mif1', 'msf1', 'avif', 'avis'], true) ? null : 'mp4';      // HEIC und AVIF sind Bilder im selben Gehäuse
        if (str_starts_with($kopf, "\x1A\x45\xDF\xA3")) return 'webm';
        $i = @getimagesize($datei);
        return is_array($i) && $i[0] > 0 && $i[1] > 0 && $i[0] * $i[1] <= 60_000_000 ? ([IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$i[2]] ?? null) : null;
    }

    /** Ein Teil einer Datei; mit dem letzten wird sie übernommen. @return array{fertig:bool,id:int} */
    public static function teil(string $bytes, string $upload, int $ab, int $groesse, string $art, int $bezug, string $name, array $wer): array {
        if (!in_array($art, self::ARTEN, true) || $bezug < 1 || !preg_match('/^[0-9a-f]{32}$/D', $upload)) throw new \InvalidArgumentException('Übertragung ungültig.');
        if ($groesse < 1 || $groesse > self::MAX_VIDEO) throw new \InvalidArgumentException('Die Datei ist leer oder größer als 200 MB.');
        if ($bytes === '' || strlen($bytes) > self::TEIL || $ab < 0 || $ab + strlen($bytes) > $groesse) throw new \InvalidArgumentException('Teil der Übertragung ungültig.');
        if (count(self::liste($art, $bezug)) >= self::MAX_JE_EINTRAG) throw new \InvalidArgumentException('Höchstens ' . self::MAX_JE_EINTRAG . ' Dateien je Eintrag.');
        $tmp = Speicher::ordner('tmp') . '/datei-' . hash('sha256', $upload . '|' . $wer['login']);
        clearstatcache(true, $tmp);
        if ($ab === 0) @unlink($tmp);
        if ((is_file($tmp) ? (int)filesize($tmp) : 0) !== $ab) throw new \InvalidArgumentException('Übertragung unterbrochen. Bitte die Datei noch einmal wählen.');
        if (file_put_contents($tmp, $bytes, FILE_APPEND) !== strlen($bytes)) throw new \RuntimeException('Zwischenablage nicht beschreibbar.');
        @chmod($tmp, 0600);
        if ($ab + strlen($bytes) < $groesse) return ['fertig' => false, 'id' => 0];
        try { return ['fertig' => true, 'id' => self::uebernehmen($tmp, $art, $bezug, $name, $wer)]; } finally { @unlink($tmp); }
    }

    /** Fertige Datei prüfen und zum Eintrag legen. */
    public static function uebernehmen(string $datei, string $art, int $bezug, string $name, array $wer): int {
        $typ = self::typ($datei);
        if ($typ === null) throw new \InvalidArgumentException('Nur PDF, Bilder (PNG, JPEG, GIF, WebP) und Videos (MP4, WebM).');
        if ($art === 'markierung' && !isset(self::BILD[$typ])) throw new \InvalidArgumentException('Hier passt nur ein Bild.');
        $groesse = (int)filesize($datei);
        if (!isset(self::VIDEO[$typ]) && $groesse > self::MAX_DOKUMENT) throw new \InvalidArgumentException('PDF und Bilder höchstens 20 MB.');
        $name = Befragung::zeile(basename(str_replace('\\', '/', $name)), 1000, 'Name');
        $name = mb_substr($name !== '' ? $name : 'Datei.' . $typ, -120);
        $sha = (string)hash_file('sha256', $datei);
        $alte = [];
        $id = self::transaktion(static function () use ($datei, $art, $bezug, $name, $wer, $typ, $groesse, $sha, &$alte): int {
            // Doppelt gewählt: dieselbe Datei am selben Eintrag nur einmal
            $da = (int)self::tun('SELECT id FROM dateien WHERE art = ? AND bezug = ? AND sha256 = ?', [$art, $bezug, $sha])->fetchColumn();
            if ($da > 0) return $da;
            if ($art === 'markierung') foreach (self::liste($art, $bezug) as $alt) { self::tun('DELETE FROM dateien WHERE id = ?', [$alt['id']]); $alte[] = $alt; }   // eine Markierung hat genau ein Bild
            if ((int)self::tun('SELECT COALESCE(SUM(groesse), 0) FROM dateien')->fetchColumn() + $groesse > self::MAX_GESAMT) throw new \InvalidArgumentException('Alle Anhänge zusammen sind größer als 5 GB. Bitte zuerst alte Videos löschen.');
            self::tun('INSERT INTO dateien (art, bezug, name, typ, groesse, sha256, von, am) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$art, $bezug, $name, $typ, $groesse, $sha, $wer['name'], time()]);
            $id = self::neueId();
            $ziel = self::pfad(['id' => $id, 'typ' => $typ]);
            if (!@rename($datei, $ziel)) throw new \RuntimeException('Datei konnte nicht gespeichert werden.');
            @chmod($ziel, 0600);
            return $id;
        });
        foreach ($alte as $alt) @unlink(self::pfad($alt));      // erst, wenn das neue Bild sicher liegt
        return $id;
    }

    private static function weg(array $d): void { self::tun('DELETE FROM dateien WHERE id = ?', [$d['id']]); @unlink(self::pfad($d)); }
    public static function loeschen(int $id): void { if ($d = self::eine($id)) self::weg($d); }

    /** Mit dem Eintrag verschwinden seine Dateien (Aufruf in der Transaktion, die ihn löscht). */
    public static function alleWeg(string $art, int $bezug): void { foreach (self::liste($art, $bezug) as $d) self::weg($d); }

    /** Reste abgebrochener Übertragungen nach einem Tag. */
    public static function aufraeumen(): void {
        $grenze = qm_modul()->fristen()->grenze('import');
        if ($grenze === null) return;
        foreach (glob(Speicher::ordner('tmp') . '/datei-*') ?: [] as $f) if (is_file($f) && filemtime($f) < $grenze) @unlink($f);
    }

    /** Datei ausliefern, Videos auch in Ausschnitten (Range), damit der Browser springen kann. */
    public static function senden(array $d, string $bereich): never {
        $pfad = self::pfad($d);
        if (!is_file($pfad)) { http_response_code(404); echo 'Datei nicht gefunden.'; exit; }
        $n = (int)filesize($pfad);
        [$von, $bis] = [0, $n - 1];
        if (preg_match('/^bytes=([0-9]{1,12})-([0-9]{0,12})$/D', $bereich, $m)) {
            $von = (int)$m[1];
            if ($m[2] !== '') $bis = min($bis, (int)$m[2]);
            if ($von > $bis) { http_response_code(416); header('Content-Range: bytes */' . $n); exit; }
            http_response_code(206);
            header("Content-Range: bytes $von-$bis/$n");
        }
        header('Content-Type: ' . (self::BILD[$d['typ']] ?? self::VIDEO[$d['typ']] ?? 'application/pdf'));
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($bis - $von + 1));
        header('Cache-Control: private, no-cache');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Disposition: inline; filename="Anhang-' . (int)$d['id'] . '.' . $d['typ'] . '"');
        $f = fopen($pfad, 'rb');
        fseek($f, $von);
        for ($rest = $bis - $von + 1; $rest > 0 && !feof($f) && !connection_aborted(); $rest -= strlen($t)) { $t = (string)fread($f, min(1 << 18, $rest)); if ($t === '') break; echo $t; flush(); }
        fclose($f);
        exit;
    }
}
