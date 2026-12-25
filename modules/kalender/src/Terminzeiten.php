<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Terminzeiten je Terminart für die Anzeige unter Praxis → Öffnungszeiten (terminzeiten.json, Aufbau in docs/MODUL-SCHNITTSTELLE.md). Ohne Termine und Patienten. */
final class Terminzeiten {
    /** link = ein persönlicher Terminlink ist eingerichtet (ob gerade einer geht, zeigt sich erst beim Anlegen). @return array{format:int, arten:list<array<string,mixed>>} */
    public static function daten(?\PraxisherzModul $k = null): array {
        return ['format' => 1, 'arten' => array_map(static fn(array $a): array => ['kennung' => (string)$a['kennung'], 'name' => (string)$a['name'], 'dauer' => (int)$a['dauer'], 'symbol' => (string)$a['symbol'],
            'farbe' => (int)$a['farbe'], 'link' => $k !== null && Terminlink::moeglich($k, $a), 'tage' => (object)array_filter(array_map(static fn(array $z): array => array_map(static fn(array $f): string => Zeit::uhr($f[0]) . '-' . Zeit::uhr($f[1]), $z), Terminarten::zeiten((string)$a['kennung'])))], Terminarten::liste())];
    }

    /** Datei schreiben, wenn sich etwas geändert hat. Ohne den Ordner geschieht nichts. Wirft nie. */
    public static function schreiben(\PraxisherzModul $k): bool {
        try {
            $ordner = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? '');
            if ($ordner === '' || !@is_dir($ordner)) return false;
            $neu = json_encode(self::daten($k), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if ((string)@file_get_contents("$ordner/terminzeiten.json") === $neu) return true;
            $tmp = "$ordner/.terminzeiten." . bin2hex(random_bytes(4)) . '.neu';
            if (@file_put_contents($tmp, $neu) !== strlen($neu)) { @unlink($tmp); return false; }
            @chmod($tmp, 0660);
            return @rename($tmp, "$ordner/terminzeiten.json");
        } catch (\Throwable) { return false; }
    }
}
