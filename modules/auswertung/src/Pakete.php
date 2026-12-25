<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Mitgelieferte Pakete: je Fachrichtung bzw. HZV-Bundesland eine Datei in pakete/fach bzw. pakete/hzv. Eine neue Datei erscheint ohne weitere Änderung in den Einstellungen. */
final class Pakete {
    public static string $ordner = __DIR__ . '/../pakete';

    /** @return array<string,string> Kennung → Name, nach Namen sortiert */
    public static function liste(string $art): array {
        $aus = [];
        foreach (glob(self::$ordner . '/' . $art . '/*.json') ?: [] as $f) { $p = self::datei($f, $art); if ($p !== null) $aus[$p['kennung']] = $p['name']; }
        asort($aus);
        return $aus;
    }
    public static function lesen(string $art, ?string $kennung): ?array {
        return $kennung !== null && preg_match('/^[A-Za-z0-9-]{1,30}$/D', $kennung) ? self::datei(self::$ordner . "/$art/$kennung.json", $art) : null;
    }
    private static function datei(string $f, string $art): ?array {
        $p = json_decode((string)@file_get_contents($f), true);
        return is_array($p) && ($p['format'] ?? 0) === 1 && ($p['art'] ?? '') === $art && ($p['kennung'] ?? '') === basename($f, '.json') && is_string($p['name'] ?? null) ? $p : null;
    }
}
