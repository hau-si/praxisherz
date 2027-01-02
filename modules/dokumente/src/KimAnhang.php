<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * PDFs, die mit einer KIM-Nachricht hinausgehen (Tabelle kim_anhaenge, Ordner „kimanhang“): im Browser angehängt oder vom Telefon mit dem Auftrag übergeben. Ein
 * Anhang gehört zuerst nur der Person, die ihn hochgeladen hat, und mit dem Speichern der Nachricht zu einem Eintrag im Ausgang (fax) oder einer Antwort (antwort).
 * Er verschwindet mit ihm; was nie dazu kam, nach einem Tag. Dateinamen stehen nie im Protokoll, sie nennen oft den Patienten.
 */
final class KimAnhang {
    public const ZAHL = 5;                          // PDFs je Nachricht, zusammen höchstens Kim::PDF_MAX
    public const TEIL_MAX = 7 * 1024 * 1024;        // je Anfrage: nginx und PHP nehmen höchstens 8 MB
    private const OFFEN = 40;                       // so viele noch nicht verwendete je Person

    private static function ordner(): string { return Speicher::ordner('kimanhang'); }
    public static function pfad(array $a): string { return self::ordner() . '/' . $a['datei']; }

    /** Name, wie ihn der Mensch gewählt hat, ohne Steuerzeichen und Pfad, immer mit .pdf. */
    public static function name(string $roh): string {
        $n = trim((string)preg_replace('/[\x00-\x1f\x7f\/\\\\<>:"|?*\x{200b}-\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]+/u', ' ', mb_scrub($roh, 'UTF-8')));
        $n = rtrim(mb_substr(trim((string)preg_replace('/\.pdf$/iu', '', $n), ' .'), 0, 76));
        return ($n !== '' ? $n : 'Dokument') . '.pdf';
    }

    /** Name in der Nachricht: nur Zeichen, die jedes Programm versteht. */
    private static function versandname(string $name): string {
        return strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', ' ' => '_']);
    }

    /**
     * Ein Stück eines Uploads ab Stelle $ab. Große Dateien kommen in mehreren Teilen mit derselben $kennung. Liefert den Anhang, wenn er vollständig ist, sonst null.
     */
    public static function teil(string $kennung, int $ab, int $gesamt, string $stueck, string $name, string $login): ?array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $kennung) || $login === '' || $ab < 0 || $stueck === '') throw new \InvalidArgumentException('Ungültige Anfrage.');
        if ($gesamt > Kim::PDF_MAX) throw new \InvalidArgumentException('Die Datei ist für KIM zu groß (höchstens 10 MB, alle Anhänge zusammen).');
        if ($ab + strlen($stueck) > $gesamt) throw new \InvalidArgumentException('Ungültige Anfrage.');
        if (self::eins($kennung)) throw new \InvalidArgumentException('Diese Datei ist schon angehängt.');
        if ($ab === 0 && !str_starts_with($stueck, '%PDF-')) throw new \InvalidArgumentException('Anhängen lassen sich nur PDF-Dateien.');
        $s = Speicher::pdo()->prepare('SELECT COUNT(*) FROM kim_anhaenge WHERE fax IS NULL AND antwort IS NULL AND login = ?');
        $s->execute([$login]);
        if ((int)$s->fetchColumn() >= self::OFFEN) throw new \InvalidArgumentException('Zu viele Dateien angehängt, die noch zu keiner Nachricht gehören. Bitte zuerst senden oder morgen noch einmal versuchen.');
        $datei = self::ordner() . '/' . $kennung . '-' . substr(hash('sha256', $login), 0, 12) . '.teil';
        clearstatcache(true, $datei);
        if ($ab !== (is_file($datei) ? (int)filesize($datei) : 0)) {
            if ($ab !== 0) throw new \InvalidArgumentException('Das Hochladen wurde unterbrochen. Bitte die Datei noch einmal anhängen.');
            @unlink($datei);
        }
        if (file_put_contents($datei, $stueck, FILE_APPEND | LOCK_EX) !== strlen($stueck)) { @unlink($datei); throw new \RuntimeException('Die Datei ließ sich nicht speichern (Speicherplatz?).'); }
        chmod($datei, 0600);
        if ($ab + strlen($stueck) < $gesamt) return null;
        $pdf = (string)file_get_contents($datei);
        @unlink($datei);
        return self::ablegen($pdf, $name, $login, $kennung);
    }

    /** Vollständige PDF prüfen und ablegen; sie gehört noch zu keiner Nachricht. */
    public static function ablegen(string $pdf, string $name, string $login, string $kennung): array {
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Anhängen lassen sich nur PDF-Dateien.');
        if (strlen($pdf) > Kim::PDF_MAX) throw new \InvalidArgumentException('Die Datei ist für KIM zu groß (höchstens 10 MB, alle Anhänge zusammen).');
        $datei = bin2hex(random_bytes(12)) . '.pdf';
        $ziel = self::ordner() . '/' . $datei;
        Beilagen::schreiben($ziel, $pdf);
        try {
            if (Verarbeitung::seitenZahl($ziel) < 1) throw new \InvalidArgumentException('Die PDF-Datei ist beschädigt oder mit einem Kennwort geschützt.');
            Speicher::pdo()->prepare('INSERT INTO kim_anhaenge (kennung, name, datei, groesse, login, zeit) VALUES (?, ?, ?, ?, ?, ?)')->execute([$kennung, self::name($name), $datei, strlen($pdf), $login, time()]);
        } catch (\Throwable $e) { @unlink($ziel); throw $e; }
        return (array)self::eins($kennung);
    }

    public static function eins(string $kennung): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM kim_anhaenge WHERE kennung = ?');
        $s->execute([$kennung]);
        return $s->fetch() ?: null;
    }

    private static function spalte(string $zu): string { return ['fax' => 'fax', 'antwort' => 'antwort'][$zu]; }

    /** @return list<array> Anhänge eines Eintrags im Ausgang ($zu = fax) oder einer Antwort (antwort) */
    public static function liste(string $zu, int $nr): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM kim_anhaenge WHERE ' . self::spalte($zu) . ' = ? ORDER BY id');
        $s->execute([$nr]);
        return $s->fetchAll();
    }

    /** Für Post::kimSenden. @return list<array{datei:string,name:string}> */
    public static function dateien(string $zu, int $nr): array {
        return array_map(static function (array $a): array {
            if (!is_file(self::pfad($a))) throw new \UnexpectedValueException('Ein Anhang ist nicht mehr gespeichert.');
            return ['datei' => self::pfad($a), 'name' => self::versandname((string)$a['name'])];
        }, self::liste($zu, $nr));
    }

    /**
     * Genau diese Anhänge gehören zur Nachricht; frühere, die nicht mehr dabei sind, verschwinden. $dazu = [Zahl, Bytes] dessen, was außerdem mitgeht (Dokument, Fax).
     * Fremde oder abgelaufene Kennungen werden abgelehnt, nie still weggelassen.
     * @param array{int,int} $dazu
     */
    public static function binden(string $zu, int $nr, mixed $kennungen, string $login, array $dazu = [0, 0]): void {
        $spalte = self::spalte($zu);
        $neu = [];
        foreach (is_array($kennungen) ? $kennungen : [] as $x) {
            $a = is_string($x) ? self::eins($x) : null;
            $meiner = $a && ((int)$a[$spalte] === $nr || ($a['fax'] === null && $a['antwort'] === null && $a['login'] === $login));
            if (!$meiner) throw new \InvalidArgumentException('Ein Anhang ist nicht mehr da. Bitte die Datei noch einmal anhängen.');
            $neu[(int)$a['id']] = $a;
        }
        self::grenze(count($neu) + $dazu[0], array_sum(array_column($neu, 'groesse')) + $dazu[1]);
        foreach (self::liste($zu, $nr) as $a) if (!isset($neu[(int)$a['id']])) self::entfernen($a);
        foreach ($neu as $id => $a) Speicher::pdo()->prepare("UPDATE kim_anhaenge SET $spalte = ? WHERE id = ?")->execute([$nr, $id]);
    }

    public static function grenze(int $zahl, int $bytes): void {
        if ($zahl > self::ZAHL) throw new \InvalidArgumentException('Mit einer KIM-Nachricht gehen höchstens ' . self::ZAHL . ' PDF-Dateien.');
        if ($bytes > Kim::PDF_MAX) throw new \InvalidArgumentException('Die Anhänge sind für KIM zusammen zu groß (' . str_replace('.', ',', (string)round($bytes / 1048576, 1)) . ' MB, höchstens 10 MB).');
    }

    private static function entfernen(array $a): void {
        Speicher::pdo()->prepare('DELETE FROM kim_anhaenge WHERE id = ?')->execute([(int)$a['id']]);
        @unlink(self::pfad($a));
    }

    /** Mit dem Eintrag bzw. nach dem Auftrag (vor dem Löschen der Zeile aufrufen). */
    public static function weg(string $zu, int $nr): void { foreach (self::liste($zu, $nr) as $a) self::entfernen($a); }

    /** Nach einem Tag: Anhänge ohne Nachricht, angefangene Uploads und Dateien ohne Eintrag (ihr Dokument wurde gelöscht). Liefert die Anzahl. */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $n = 0;
        $s = Speicher::pdo()->prepare('SELECT * FROM kim_anhaenge WHERE fax IS NULL AND antwort IS NULL AND zeit < CAST(? AS INTEGER)');
        $s->execute([$jetzt - 86400]);
        foreach ($s->fetchAll() as $a) { self::entfernen($a); $n++; }
        $o = Speicher::$data . '/kimanhang';
        $da = Speicher::pdo()->prepare('SELECT 1 FROM kim_anhaenge WHERE datei = ?');
        foreach (is_dir($o) ? (scandir($o) ?: []) : [] as $name) {
            if (!preg_match('/^(?:[0-9a-f]{24}\.pdf(?:\.neu)?|[0-9a-f]{32}-[0-9a-f]{12}\.teil)$/D', $name) || $jetzt - (int)@filemtime("$o/$name") < 86400) continue;
            $da->execute([$name]);
            if ($da->fetchColumn() === false && @unlink("$o/$name")) $n++;
        }
        return $n;
    }
}
