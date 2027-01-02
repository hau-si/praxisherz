<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Original-PDF der T2med-Rechnungen als Dateien neben der Datenbank: <daten>/rechnungen/<Kennung der Rechnung>.pdf, unveränderlich.
 * In invoice_inbox.pdf steht der Prüfwert der Datei (SHA-256, 64 Hex-Zeichen), NULL = kein PDF. „pdf IS NOT NULL“ heißt also weiter „vorhanden“.
 *
 * Reihenfolge, damit Datei und Eintrag nie auseinandergehen: speichern = zuerst die geprüfte Datei, dann der Eintrag; löschen = zuerst der Eintrag
 * (und erst nach dem COMMIT), dann die Datei. Bricht dazwischen etwas ab, bleibt höchstens eine Datei ohne Eintrag; aufraeumen() entfernt sie.
 */
final class RechnungPdf {
    public const ORDNER = 'rechnungen';
    /** Einträge mit Prüfwert. Nur sie verlieren ihren Wert, wenn die Datei fehlt; anderer Inhalt der Spalte wird nie überschrieben. */
    private const PRUEFWERT = "typeof(pdf)='text' AND length(pdf)=64 AND pdf NOT GLOB '%PDF-*'";

    private static function ordner(Database $db): string { return $db->directory . '/' . self::ORDNER; }

    public static function datei(Database $db, string $id): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        return self::ordner($db) . '/' . $id . '.pdf';
    }

    /** Größe der Datei in Bytes, 0 = keine da (Platzbedarf in der Übersicht). */
    public static function groesse(Database $db, string $id): int { return (int)@filesize(self::datei($db, $id)); }

    /** PDF einer Rechnung oder null (keines, nicht mehr vorhanden oder beschädigt). */
    public static function lesen(Database $db, string $id): ?string {
        $wert = $db->one('SELECT pdf FROM invoice_inbox WHERE id=?', [$id])['pdf'] ?? null;
        if (!is_string($wert)) return null;
        $pdf = @file_get_contents(self::datei($db, $id));
        if ($pdf === false) return null;                        // gerade gelöscht, oder die Sicherung fiel zwischen Datenbank und Dateien
        if (hash('sha256', $pdf) === $wert) return str_starts_with($pdf, '%PDF-') ? $pdf : null;
        error_log('praxisherz-kasse: Rechnungs-PDF ' . $id . ' ist beschädigt und wird nicht verwendet.');
        return null;
    }

    /**
     * Neues PDF ablegen und den Eintrag schreiben: $eintrag bekommt den Wert für invoice_inbox.pdf. Scheitert der Eintrag, ist die Datei wieder weg.
     * Nicht in einer offenen Transaktion aufrufen: Schreiben und Prüfen der Datei halten sonst alle anderen auf.
     */
    public static function speichern(Database $db, string $id, ?string $pdf, callable $eintrag): mixed {
        if ($pdf === null) return $eintrag(null);
        return self::gesperrt($db, LOCK_SH, static function () use ($db, $id, $pdf, $eintrag): mixed {
            try {
                return $eintrag(self::ablegen($db, $id, $pdf));
            } catch (\Throwable $e) {
                self::weg($db, $id);
                throw $e;
            }
        });
    }

    /** Datei löschen, wenn der Eintrag sie nicht mehr nennt. In einer offenen Transaktion geschieht nichts (sie könnte noch zurückgenommen werden); das holt aufraeumen() nach. */
    public static function weg(Database $db, string $id): void {
        if ($db->inTransaction || $db->one('SELECT 1 AS x FROM invoice_inbox WHERE id=? AND pdf IS NOT NULL', [$id]) !== null) return;
        @unlink(self::datei($db, $id));
    }

    /**
     * Dateien ohne Eintrag entfernen (gelöschte Rechnungen, Reste eines Abbruchs) und Einträge ohne Datei als „kein PDF“ kennzeichnen (nach dem Zurückspielen
     * einer Sicherung). Schreibt gerade jemand, ist der nächste Lauf dran. Liefert die Zahl der entfernten Dateien.
     */
    public static function aufraeumen(Database $db): int {
        $ordner = self::ordner($db);
        if ($db->inTransaction || !is_dir($ordner)) return 0;
        try { return self::gesperrt($db, LOCK_EX | LOCK_NB, static function () use ($db, $ordner): int {
            $namen = @scandir($ordner);
            if ($namen === false) return 0;
            $namen = array_diff($namen, ['.', '..']);
            $soll = $ohne = [];
            foreach ($db->query("SELECT id, (" . self::PRUEFWERT . ") AS datei FROM invoice_inbox WHERE pdf IS NOT NULL")->fetchAll() as $r) {
                $soll[$r['id'] . '.pdf'] = true;
                if ($r['datei']) $ohne[$r['id'] . '.pdf'] = $r['id'];
            }
            $weg = 0;
            foreach ($namen as $n) if (!isset($soll[$n]) && is_file($ordner . '/' . $n) && @unlink($ordner . '/' . $n)) $weg++;
            foreach (array_diff_key($ohne, array_flip($namen)) as $id) {
                clearstatcache();
                if (!file_exists($ordner . '/' . $id . '.pdf')) $db->query("UPDATE invoice_inbox SET pdf=NULL WHERE id=? AND " . self::PRUEFWERT, [$id]);
            }
            return $weg;
        }) ?? 0; } catch (\PDOException) { return 0; }      // Datenbank gerade gesperrt: der nächste Lauf
    }

    /** Datei vollständig schreiben, auf die Platte bringen und zurücklesen; liefert ihren Prüfwert. Eine gleiche Datei bleibt, wie sie ist. */
    private static function ablegen(Database $db, string $id, string $pdf): string {
        $ziel = self::datei($db, $id);
        $wert = hash('sha256', $pdf);
        if (is_file($ziel) && @hash_file('sha256', $ziel) === $wert) return $wert;
        $ordner = self::ordner($db);
        if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) throw new Problem('Der Ordner für die Rechnungen ist nicht verfügbar.', 500);
        $tmp = $ordner . '/.' . $id . '.' . bin2hex(random_bytes(4));
        $f = @fopen($tmp, 'x');
        try {
            $ok = $f !== false && @chmod($tmp, 0600) && @fwrite($f, $pdf) === strlen($pdf) && fflush($f) && fsync($f);
            if ($f !== false) fclose($f);
            if (!$ok || @hash_file('sha256', $tmp) !== $wert || !@rename($tmp, $ziel)) throw new Problem('Die Rechnung konnte nicht gespeichert werden (Speicherplatz prüfen).', 507);
            if ($o = @fopen($ordner, 'r')) { @fsync($o); fclose($o); }      // auch der Name steht nach einem Stromausfall noch da
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
        return $wert;
    }

    /** null = gerade nicht zu haben (nur mit LOCK_NB). Endet der Prozess, ist die Sperre frei. */
    private static function gesperrt(Database $db, int $art, callable $tun): mixed {
        $f = fopen($db->directory . '/rechnungen.sperre', 'c');
        if ($f === false) throw new \RuntimeException('Der Datenordner der Kasse ist nicht beschreibbar.');
        try {
            return flock($f, $art) ? $tun() : null;
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }
}
