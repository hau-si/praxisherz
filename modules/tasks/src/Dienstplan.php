<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Austausch mit dem Modul Personal (Ordner personal_tasks, docs/MODUL-SCHNITTSTELLE.md): Aufgaben meldet seine Arbeitsplätze (plaetze.json),
 * Personal meldet die veröffentlichten Dienste der nächsten Tage (dienstplan.json: Tag → Anmeldename → [[von, bis, platz], …], Minuten seit Mitternacht).
 * Ohne das Modul Personal gibt es den Ordner nicht; dann geschieht hier nichts.
 */
final class Dienstplan {
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_tasks';
    /** Minute des Tages für Tests; sonst die Uhrzeit. */
    public static ?int $minute = null;
    private static ?array $plan = null;

    public static function vergessen(): void { self::$plan = null; }

    /** Führt das Modul Personal den Dienstplan (seine Datei liegt im Austauschordner)? Dann gibt es keinen Wochenplan in Aufgaben. */
    public static function aktiv(): bool { return @is_file(self::$austausch . '/dienstplan.json'); }

    /** Arbeitsplätze für den Dienstplan bereitlegen; schreibt nur bei geändertem Inhalt. */
    public static function melden(): void {
        if (!@is_dir(self::$austausch)) return;
        $neu = json_encode(['format' => 1, 'plaetze' => array_map(fn($p) => ['id' => (int)$p['id'], 'name' => (string)$p['name']] + ((int)($p['farbe'] ?? 0) > 0 ? ['farbe' => (int)$p['farbe']] : []), Aufgaben::plaetze())], JSON_UNESCAPED_UNICODE);
        $datei = self::$austausch . '/plaetze.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /**
     * Arbeitsplatz laut Dienstplan: heute der Dienst, der gerade läuft, sonst der nächste, sonst der letzte des Tages; an anderen Tagen der erste.
     * 0 = kein Dienst mit Arbeitsplatz gemeldet.
     */
    public static function platz(string $login, string $tag): int {
        if (self::$plan === null) {
            $d = json_decode((string)@file_get_contents(self::$austausch . '/dienstplan.json'), true);
            self::$plan = is_array($d) && is_array($d['tage'] ?? null) ? $d['tage'] : [];
        }
        $liste = self::$plan[$tag][$login] ?? null;
        if (!is_array($liste)) return 0;
        $dienste = array_values(array_filter($liste, fn($x) => is_array($x) && count($x) === 3 && is_int($x[0]) && is_int($x[1]) && is_int($x[2]) && $x[2] > 0));
        if (!$dienste) return 0;
        if ($tag !== date('Y-m-d')) return $dienste[0][2];
        $jetzt = self::$minute ?? (int)date('G') * 60 + (int)date('i');
        foreach ($dienste as $x) if ($jetzt < $x[1]) return $x[2];
        return $dienste[count($dienste) - 1][2];
    }

    /** Arbeitsplatz laut Dienstplan im Zeitfenster [von, bis) (Minuten): der Dienst mit der größten Überschneidung; 0 = keiner. */
    public static function platzIm(string $login, string $tag, int $von, int $bis): int {
        self::platz($login, $tag);   // lädt den Plan
        $liste = self::$plan[$tag][$login] ?? null;
        if (!is_array($liste)) return 0;
        [$best, $platz] = [0, 0];
        foreach ($liste as $x) {
            if (!is_array($x) || count($x) !== 3 || !is_int($x[0]) || !is_int($x[1]) || !is_int($x[2]) || $x[2] <= 0) continue;
            $u = min($bis, $x[1]) - max($von, $x[0]);
            if ($u > $best) [$best, $platz] = [$u, $x[2]];
        }
        return $platz;
    }
}
