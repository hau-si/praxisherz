<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Austausch mit dem Modul Aufgaben (Ordner dokumente_tasks, docs/MODUL-SCHNITTSTELLE.md; Wunsch des Nutzers 17.12.2026): Aufgaben legt seine
 * Arbeitsplätze ab (plaetze.json) – so geht eine Aufgabe zum Dokument auch an „Anmeldung“ –, Dokumente legt nur Zahlen offener Aufgaben je Tag
 * und Ziel ab (fuer-aufgaben.json) für die Karte „Aus anderen Modulen“ in „Mein Tag“. Nie Text, Absender oder Patient. Ohne das Modul Aufgaben
 * fehlt der Ordner; dann gibt es keine Arbeitsplätze und nichts wird gemeldet.
 */
final class AufgabenModul {
    public static string $austausch = '/var/spool/praxisherz/austausch/dokumente_tasks';

    public static function da(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** @return array<int,string> Arbeitsplatz-Kennung => Name */
    public static function plaetze(): array {
        if (!self::da()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/plaetze.json'), true);
        $out = [];
        foreach ((array)($d['plaetze'] ?? []) as $p) {
            if (is_array($p) && is_int($p['id'] ?? null) && $p['id'] > 0 && is_string($p['name'] ?? null) && $p['name'] !== '') $out[$p['id']] = mb_substr($p['name'], 0, 60);
        }
        return array_slice($out, 0, 40, true);
    }

    /** Zahlen offener Aufgaben ablegen (nur bei Änderung). Ziel: '' alle, 'u:<login>' Person, 'p:<id>' Arbeitsplatz. */
    public static function melden(): void {
        if (!self::da()) return;
        $zeilen = Speicher::pdo()->query("SELECT a.faellig, a.fuer, a.erstellt FROM aufgaben a JOIN dokumente d ON d.id = a.dokument WHERE a.erledigt = 0 AND d.status != 'papierkorb'")->fetchAll();
        $zahl = [];
        foreach ($zeilen as $z) {
            $ab = (string)$z['faellig'] !== '' ? (string)$z['faellig'] : date('Y-m-d', (int)$z['erstellt']);
            $fuer = (string)$z['fuer'];
            $ziel = $fuer === '' || str_starts_with($fuer, 'p:') ? $fuer : 'u:' . $fuer;
            $zahl[$ab . '|' . $ziel] = ($zahl[$ab . '|' . $ziel] ?? 0) + 1;
        }
        ksort($zahl);
        $eintraege = [];
        foreach ($zahl as $key => $n) { [$ab, $ziel] = explode('|', $key, 2); $eintraege[] = ['ab' => $ab, 'fuer' => $ziel, 'art' => 'aufgabe', 'n' => $n]; }
        $neu = (string)json_encode(['format' => 1, 'eintraege' => $eintraege], JSON_UNESCAPED_UNICODE);
        $datei = self::$austausch . '/fuer-aufgaben.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }
}
