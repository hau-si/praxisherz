<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Austausch mit dem Modul Aufgaben (Ordner doku_tasks, docs/MODUL-SCHNITTSTELLE.md): nur die Zahl offener Aufgaben je Tag für „Aus anderen Modulen“ in
 * „Mein Tag“. Nie Text oder Patient. Ohne das Modul Aufgaben fehlt der Ordner; dann geschieht nichts.
 */
final class AufgabenModul {
    public static string $austausch = '/var/spool/praxisherz/austausch/doku_tasks';

    /** Schreibt nur bei Änderung. */
    public static function melden(): void {
        if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;
        $tage = [];
        foreach (Speicher::pdo()->query("SELECT zeit FROM aufgaben WHERE stand = 'offen' ORDER BY zeit")->fetchAll(\PDO::FETCH_COLUMN) as $z) { $t = doku_uhr((int)$z, 'Y-m-d'); $tage[$t] = ($tage[$t] ?? 0) + 1; }
        $eintraege = [];
        foreach ($tage as $t => $n) $eintraege[] = ['ab' => $t, 'fuer' => '', 'art' => 'aufgabe', 'n' => $n];
        $neu = (string)json_encode(['format' => 1, 'eintraege' => $eintraege]);
        $datei = self::$austausch . '/fuer-aufgaben.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }
}
