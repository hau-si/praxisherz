<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Vertretungspraxen gibt es nur in der Basis (Praxis → Öffnungszeiten → Vertretungspraxen). Das Modul liest die Liste aus der
 * Verbindung „zeiten“ (Feld praxen, Kennung id = 16 Hexzeichen) und pflegt keine eigene.
 */
final class Praxen {
    public const LINK = '/verwaltung/zeiten?ansicht=praxen';

    /** Modul für die Verbindung (Seiten und Haken über hp_modul; Tests setzen Zeiten::$paket). */
    private static function modul(): ?\PraxisherzModul {
        if (Zeiten::$paket !== null || !function_exists('hp_modul')) return null;
        try {
            return hp_modul();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<array{id:string,name:string,strasse:string,ort:string,telefon:string,zusatz:string}> nach Namen sortiert */
    public static function alle(): array {
        $out = [];
        foreach ((Zeiten::paket(self::modul())['praxen'] ?? []) as $p) {
            if (!is_array($p) || !is_string($p['id'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $p['id']) || !is_string($p['name'] ?? null)) continue;
            $out[] = ['id' => $p['id'], 'name' => $p['name']] + array_map(fn($f) => is_string($p[$f] ?? null) ? $p[$f] : '', ['strasse' => 'strasse', 'ort' => 'ort', 'telefon' => 'telefon', 'zusatz' => 'zusatz']);
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    public static function eine(string $id): ?array {
        foreach (self::alle() as $p) if ($p['id'] === $id) return $p;
        return null;
    }

    /** @return array<string,array> nach Kennung */
    public static function nachId(): array {
        $out = [];
        foreach (self::alle() as $p) $out[$p['id']] = $p;
        return $out;
    }

    /** Eine Zeile für die Homepage: „Name, Straße, Ort, Tel. …“ (+ Zusatz). */
    public static function zeile(array $p): string {
        $teile = array_filter([$p['name'], $p['strasse'], $p['ort'], $p['telefon'] !== '' ? 'Tel. ' . $p['telefon'] : '']);
        return implode(', ', $teile) . ($p['zusatz'] !== '' ? ' – ' . $p['zusatz'] : '');
    }
}
