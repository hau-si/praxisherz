<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Patientennummer für das Modul Dokumente (Wunsch des Nutzers 16.12.2026): Erkennt die KI dort einen Patienten, sucht Dokumente ihn im
 * Telefonbuch, um auf dem GDT-Weg die Patientennummer zu haben. Dokumente kann das Telefonbuch nicht lesen; Telefon legt deshalb im
 * Austauschordner `dokumente_telefon` die Datei `telefonbuch/index.sqlite` ab: je Patient nur Prüfwerte (SHA-256) von Nachname +
 * Geburtsdatum und Vorname, dazu die Patientennummer – keine Namen, keine Telefonnummern. Format in docs/MODUL-SCHNITTSTELLE.md.
 * `norm`, `schluessel` und `vor` müssen gleich `PraxisherzDokumente\Telefonbuch` bleiben (Test).
 */
final class Buchindex {
    public const SALZ = 'praxisherz-telefonbuch-v1';

    public static function austausch(): string { return (string)(getenv('PRAXISHERZ_AUSTAUSCH') ?: '/var/spool/praxisherz/austausch/dokumente_telefon'); }

    public static function datei(): string { return self::austausch() . '/telefonbuch/index.sqlite'; }

    /** Kleinbuchstaben ohne Umlaute, nur a–z. */
    public static function norm(string $s): string {
        $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'ú' => 'u', 'ù' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ø' => 'oe', 'å' => 'a', 'š' => 's', 'č' => 'c', 'ž' => 'z', 'ł' => 'l']);
        return (string)preg_replace('/[^a-z]/', '', $s);
    }

    /** Prüfwerte für Nachname + Geburtsdatum (JJJJ-MM-TT): ganzer Nachname und – wenn anders – sein letztes Wort („von Muster“ → „Muster“). */
    public static function schluessel(string $nachname, string $geburt): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt)) return [];
        $teile = preg_split('/[\s]+/u', trim($nachname)) ?: [];
        $namen = array_unique(array_filter([self::norm($nachname), self::norm((string)end($teile))], fn($n) => $n !== ''));
        return array_values(array_map(fn($n) => hash('sha256', self::SALZ . "|n|$n|$geburt"), $namen));
    }

    /** Prüfwert des Vornamens (nur das erste Wort: „Max Peter“ = „Max“). '' ohne Vorname. */
    public static function vor(string $vorname): string {
        $erstes = self::norm((string)(preg_split('/[\s-]+/u', trim($vorname))[0] ?? ''));
        return $erstes === '' ? '' : hash('sha256', self::SALZ . "|v|$erstes");
    }

    /**
     * Datei neu schreiben, wenn sich das Telefonbuch geändert hat (oder $immer). Läuft beim Abruf der Hinweise (jede Minute, solange
     * jemand angemeldet ist) und nach dem Update. Ohne Austauschordner (Dokumente nicht installiert) nichts. Liefert true, wenn geschrieben.
     */
    public static function aktualisieren(bool $immer = false): bool {
        if (!@is_dir(self::austausch())) return false;
        $quelle = Verzeichnis::datei();
        $merker = dirname($quelle) . '/buchindex.stand';
        clearstatcache();
        $stand = is_file($quelle) ? filemtime($quelle) . '-' . filesize($quelle) : 'leer';
        if (!$immer && @file_get_contents($merker) === $stand && is_file(self::datei())) return false;
        $ordner = dirname(self::datei());
        if (!is_dir($ordner) && !@mkdir($ordner, 0770)) return false;
        @chmod($ordner, 0770);
        $neu = self::datei() . '.neu';
        @unlink($neu);
        $ziel = new \PDO('sqlite:' . $neu, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $ziel->exec('CREATE TABLE p (k TEXT NOT NULL, v TEXT NOT NULL, n TEXT NOT NULL)');
        $ziel->exec('CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
        $ziel->beginTransaction();
        if (is_file($quelle)) {
            $q = new \PDO('sqlite:' . $quelle, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]);
            $ein = $ziel->prepare('INSERT INTO p (k, v, n) VALUES (?, ?, ?)');
            foreach ($q->query("SELECT nummer, vorname, nachname, geburt FROM patienten WHERE art = 'patient' AND nummer != ''", \PDO::FETCH_ASSOC) as $z) {
                $n = ltrim((string)$z['nummer'], '0');
                if (!preg_match('/^[1-9][0-9]{0,11}$/D', $n)) continue;
                $v = self::vor((string)$z['vorname']);
                if ($v === '') continue;
                foreach (self::schluessel((string)$z['nachname'], (string)$z['geburt']) as $k) $ein->execute([$k, $v, $n]);
            }
            $q = null;
        }
        $ziel->prepare('INSERT INTO meta (k, v) VALUES (?, ?)')->execute(['zeit', (string)time()]);
        $ziel->commit();
        $ziel->exec('CREATE INDEX p_k ON p(k)');
        $ziel = null;
        @chmod($neu, 0660);
        if (!rename($neu, self::datei())) return false;
        file_put_contents($merker, $stand);
        return true;
    }
}
