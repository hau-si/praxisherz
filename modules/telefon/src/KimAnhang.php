<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * PDFs zu einer KIM-Nachricht, die noch niemand abgeschickt hat: Sie kommen einzeln und roh herauf, liegen verschlüsselt in kim-anhang/ und gehören zu einem Formular
 * (Auftragsnummer), einem Anliegen und einer Person. Verschickt wird nur genau das, was das Formular gezeigt hat (Marken). Nach dem Senden bleiben sie noch kurz liegen,
 * damit „Rückgängig“ sie wiederbringt; Vergessenes räumt der Minutendienst weg. In die Datensicherung kommen sie nicht (module.toml).
 */
final class KimAnhang {
    /** Mehr PDFs je Nachricht nimmt der Austausch mit Dokumente nicht. */
    public const HOECHSTENS = 5;
    /** Größte einzelne Datei (PHP der Module: post_max_size 8M). */
    public const DATEI_MAX = 7 * 1024 * 1024;
    /** So viel darf insgesamt auf das Abschicken warten. */
    private const ORDNER_MAX = 200 * 1024 * 1024;
    /** Nicht abgeschickt: nach so vielen Sekunden weg. Abgeschickt: nach der Frist für „Rückgängig“. */
    public const VERGESSEN = 86400;
    private const DANACH = 600;
    private const ZWECK = 'kim-anhang';

    private static function ordner(): string { return Anlage::$data . '/kim-anhang'; }
    private static function datei(string $job, string $nr = ''): string { return self::ordner() . '/' . $job . ($nr !== '' ? '-' . $nr : '') . '.enc'; }
    private static function gesperrt(callable $tun): mixed { return Anlage::gesperrt('kimanhang', $tun); }

    /** Verzeichnis eines Formulars {id, von, zeit, liste: [{nr, name, groesse}]}; null = keins, nicht lesbar oder es gehört zu einem anderen Anliegen oder jemand anderem. */
    private static function lesen(\PraxisherzModul $k, string $job, string $id): ?array {
        if (!Kim::auftragsnummer($job) || !is_file(self::datei($job))) return null;
        try { $d = json_decode($k->entschluesseln((string)file_get_contents(self::datei($job)), self::ZWECK), true); } catch (\Throwable) { return null; }
        return is_array($d) && is_array($d['liste'] ?? null) && ($d['id'] ?? '') === $id && ($d['von'] ?? '') === $k->benutzer() ? $d : null;
    }

    private static function schreiben(\PraxisherzModul $k, string $job, array $d): void { Anlage::atomar(self::datei($job), $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), self::ZWECK), 0600); }

    /** Was zu diesem Formular schon hochgeladen ist. @return list<array{nr:string, name:string, groesse:int}> */
    public static function liste(\PraxisherzModul $k, string $job, string $id): array { return array_values(self::lesen($k, $job, $id)['liste'] ?? []); }

    /** Marken der Anhänge, wie sie das Formular mitschickt (Feld „anhaenge“). */
    public static function marken(array $liste): string { return implode(',', array_column($liste, 'nr')); }

    /** Dateiname, wie ihn der Empfänger sieht: ohne Pfad und Steuerzeichen, immer mit .pdf. */
    private static function name(string $name): string {
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f\/\\\\:*?"<>|]+/u', ' ', mb_scrub($name)), " .\t");
        $name = trim((string)preg_replace('/\.pdf$/iu', '', $name));
        return (mb_substr($name, 0, 100) ?: 'Dokument') . '.pdf';
    }

    /** Ein PDF dazu. @return list<array{nr:string, name:string, groesse:int}> die neue Liste */
    public static function dazu(\PraxisherzModul $k, string $job, string $id, string $name, string $bytes): array {
        $kann = Kim::kann();
        if (!Kim::auftragsnummer($job)) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
        if ($kann['anhaenge'] < 1) throw new \InvalidArgumentException('PDFs lassen sich gerade nicht anhängen. Das Modul Dokumente ist dafür nicht bereit.');
        if (Vorgaenge::ort($id) === null) throw new \InvalidArgumentException('Das Anliegen gibt es nicht mehr.');
        if (strlen($bytes) > self::DATEI_MAX) throw new \InvalidArgumentException('Die Datei ist größer als ' . (self::DATEI_MAX >> 20) . ' MB.');
        if (!str_starts_with($bytes, '%PDF-')) throw new \InvalidArgumentException('Das ist kein PDF. Anhängen lassen sich nur PDFs.');
        return self::gesperrt(static function () use ($k, $job, $id, $name, $bytes, $kann): array {
            $ordner = self::ordner();
            if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) throw new \RuntimeException('Der Datenordner ist nicht beschreibbar.');
            $d = self::lesen($k, $job, $id);
            if ($d === null && is_file(self::datei($job))) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
            $d ??= ['id' => $id, 'von' => $k->benutzer(), 'liste' => []];
            if (count($d['liste']) >= $kann['anhaenge']) throw new \InvalidArgumentException('Mehr als ' . $kann['anhaenge'] . ' PDFs nimmt eine Nachricht nicht.');
            if (array_sum(array_column($d['liste'], 'groesse')) + strlen($bytes) > $kann['anhang_max']) throw new \InvalidArgumentException('Zusammen dürfen die PDFs höchstens ' . self::mb($kann['anhang_max']) . ' groß sein.');
            if (array_sum(array_map(static fn(string $f): int => (int)@filesize($f), glob($ordner . '/*.enc') ?: [])) > self::ORDNER_MAX) throw new \RuntimeException('Gerade warten zu viele Anhänge auf das Abschicken. Bitte später noch einmal versuchen.');
            $nr = bin2hex(random_bytes(6));
            Anlage::atomar(self::datei($job, $nr), $k->verschluesseln($bytes, self::ZWECK), 0600);
            $d['liste'][] = ['nr' => $nr, 'name' => self::name($name), 'groesse' => strlen($bytes)];
            self::schreiben($k, $job, $d);
            return $d['liste'];
        });
    }

    /** Ein PDF wieder weg (✕). @return list<array{nr:string, name:string, groesse:int}> */
    public static function weg(\PraxisherzModul $k, string $job, string $id, string $nr): array {
        return self::gesperrt(static function () use ($k, $job, $id, $nr): array {
            $d = self::lesen($k, $job, $id);
            if ($d === null) return [];
            $bleibt = array_values(array_filter($d['liste'], static fn(array $x): bool => $x['nr'] !== $nr));
            if (count($bleibt) === count($d['liste'])) return $bleibt;
            @unlink(self::datei($job, $nr));
            if ($bleibt) self::schreiben($k, $job, ['liste' => $bleibt] + $d); else @unlink(self::datei($job));
            return $bleibt;
        });
    }

    /**
     * Die PDFs zum Abschicken, nacheinander gelesen: genau die, die das Formular gezeigt hat ($marken), innerhalb der Grenzen, die Dokumente jetzt nennt.
     * @return array{namen: list<string>, daten: \Generator}
     */
    public static function holen(\PraxisherzModul $k, string $job, string $id, string $marken): array {
        $liste = self::liste($k, $job, $id);
        if (self::marken($liste) !== $marken) throw new \InvalidArgumentException('Die angehängten PDFs haben sich geändert. Es wurde nichts verschickt. Bitte die Anhänge prüfen und noch einmal senden.');
        $kann = Kim::kann();
        if (count($liste) > $kann['anhaenge'] || array_sum(array_column($liste, 'groesse')) > $kann['anhang_max']) throw new \InvalidArgumentException('So viele PDFs nimmt eine Nachricht gerade nicht. Es wurde nichts verschickt.');
        return ['namen' => array_column($liste, 'name'), 'daten' => (static function () use ($k, $job, $liste): \Generator {
            foreach ($liste as $x) {
                $roh = @file_get_contents(self::datei($job, $x['nr']));
                if ($roh === false) throw new \RuntimeException('Ein Anhang fehlt. Es wurde nichts verschickt.');
                yield ['name' => $x['name'], 'daten' => $k->entschluesseln($roh, self::ZWECK)];
            }
        })()];
    }

    /** Abgeschickt: noch so lange behalten, wie „Rückgängig“ gilt, dann räumt der Minutendienst sie weg. */
    public static function abgeschickt(string $job, int $warten): void {
        if (is_file(self::datei($job))) @touch(self::datei($job), time() - self::VERGESSEN + $warten + self::DANACH);
    }

    /** Nach „Rückgängig“ oder einer Ablehnung: Die Anhänge gehören zum neuen Formular (das alte verschickt nie wieder etwas). @return list<array{nr:string, name:string, groesse:int}> */
    public static function umziehen(\PraxisherzModul $k, string $alt, string $neu, string $id): array {
        if (!Kim::auftragsnummer($alt) || !Kim::auftragsnummer($neu) || !is_file(self::datei($alt))) return [];
        return self::gesperrt(static function () use ($k, $alt, $neu, $id): array {
            $d = self::lesen($k, $alt, $id);
            if ($d === null) return [];
            $liste = array_values(array_filter($d['liste'], static fn(array $x): bool => @rename(self::datei($alt, $x['nr']), self::datei($neu, $x['nr']))));
            self::schreiben($k, $neu, ['liste' => $liste] + $d);
            @unlink(self::datei($alt));
            return $liste;
        });
    }

    /** Minutendienst: Vergessenes und Abgeschicktes löschen. Ohne Anhänge kostet das einen Blick in einen Ordner, den es meist nicht gibt. */
    public static function aufraeumen(?int $jetzt = null): void {
        if (!is_dir(self::ordner())) return;
        $jetzt ??= time();
        self::gesperrt(static function () use ($jetzt): void {
            $da = [];
            foreach (glob(self::ordner() . '/*') ?: [] as $f) if (preg_match('/^([0-9a-f]{32})\.enc$/D', basename($f), $m)) {
                if ((int)@filemtime($f) > $jetzt - self::VERGESSEN) $da[$m[1]] = true; else @unlink($f);
            }
            foreach ([...(glob(self::ordner() . '/*') ?: []), ...(glob(self::ordner() . '/.*.neu.*') ?: [])] as $f) if (!isset($da[substr(basename($f), 0, 32)])) @unlink($f);
            @rmdir(self::ordner());
        });
    }

    /** „10 MB“, abgerundet, mindestens 1. */
    public static function mb(int $bytes): string { return max(1, intdiv($bytes, 1024 * 1024)) . ' MB'; }
}
