<?php
declare(strict_types=1);

namespace PraxisherzQm;

/**
 * Austausch mit dem Modul Aufgaben (Ordner qm_tasks, docs/MODUL-SCHNITTSTELLE.md; Wunsch des Nutzers 17.12.2026): das QM legt je Person die Zahl
 * offener Lesepflichten (Dokumente und Protokolle, ab dem Tag der Vorlage) und offener Aufgaben aus der Teambesprechung ab (fuer-aufgaben.json), Aufgaben
 * zeigt sie in „Mein Tag“ mit Link in die Lesemappe bzw. zur Teambesprechung. Nie Titel; abgehakt wird im QM.
 * Ohne das Modul Aufgaben fehlt der Ordner; dann geschieht nichts.
 */
final class AufgabenModul {
    public static string $austausch = '/var/spool/praxisherz/austausch/qm_tasks';

    public static function melden(): void {
        if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;
        $zeilen = Speicher::pdo()->query('SELECT l.login, l.am FROM lesepflicht l JOIN dokumente d ON d.gueltig = l.version WHERE l.gelesen = 0 AND d.archiviert = 0')->fetchAll();
        $zahl = [];
        $zaehlen = static function (string $ab, string $login, string $art) use (&$zahl): void {
            if (preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $login)) $zahl["$ab|u:$login|$art"] = ($zahl["$ab|u:$login|$art"] ?? 0) + 1;
        };
        foreach ([...$zeilen, ...Besprechung::ungelesen()] as $z) $zaehlen(date('Y-m-d', (int)$z['am']), (string)$z['login'], 'lesen');
        foreach (Besprechung::meineAufgaben() as $a) $zaehlen($a['tag'], $a['login'], 'aufgabe');
        ksort($zahl);
        $eintraege = [];
        foreach ($zahl as $key => $n) { [$ab, $ziel, $art] = explode('|', $key, 3); $eintraege[] = ['ab' => $ab, 'fuer' => $ziel, 'art' => $art, 'n' => $n]; }
        $neu = (string)json_encode(['format' => 1, 'eintraege' => $eintraege], JSON_UNESCAPED_UNICODE);
        $datei = self::$austausch . '/fuer-aufgaben.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }
}
