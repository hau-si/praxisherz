<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Terminzeiten aus dem Modul Kalender, nur zum Anzeigen neben den Sprechzeiten. Das Modul schreibt terminzeiten.json in seinen Ordner der Verbindung
 * „arbeitsplatz“; geändert werden die Zeiten nur dort. Jede Angabe wird hier geprüft. Format in docs/MODUL-SCHNITTSTELLE.md („Terminzeiten“).
 */
final class Terminzeiten {
    /** Nur für Tests: anderer Ordner. */
    public static ?string $ordner = null;
    private const MAX_BYTES = 65536;

    public static function datei(): string {
        return (self::$ordner ?? (((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz') . '/kalender')) . '/terminzeiten.json';
    }

    /** @return ?list<array{kennung:string, name:string, dauer:int, symbol:string, farbe:int, tage:array<string,list<string>>, link:bool}> null = nichts gemeldet */
    public static function lesen(): ?array {
        $datei = self::datei();
        if (!@is_file($datei) || (int)@filesize($datei) > self::MAX_BYTES) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['arten'] ?? null)) return null;
        $o = [];
        foreach (array_slice($d['arten'], 0, 30) as $a) {
            if (!is_array($a) || !is_string($a['kennung'] ?? null) || !preg_match('/^[a-z0-9-]{1,40}$/D', $a['kennung'])) continue;
            $name = is_string($a['name'] ?? null) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $a['name'])), 0, 60) : '';
            if ($name === '' || !is_int($a['dauer'] ?? null) || $a['dauer'] < 1 || $a['dauer'] > 480) continue;
            $tage = [];
            foreach (array_keys(Zeiten::TAGE) as $t) foreach (array_slice(is_array($a['tage'][$t] ?? null) ? $a['tage'][$t] : [], 0, 6) as $z) {
                if (is_string($z) && preg_match('/^([01]\d|2[0-3]):[0-5]\d-(([01]\d|2[0-3]):[0-5]\d|24:00)$/D', $z) && substr($z, 0, 5) < substr($z, 6)) $tage[$t][] = $z;
            }
            $o[] = ['kennung' => $a['kennung'], 'name' => $name, 'dauer' => $a['dauer'], 'symbol' => is_string($a['symbol'] ?? null) && isset(Symbole::ALLE[$a['symbol']]) ? $a['symbol'] : 'kalender',
                'farbe' => is_int($a['farbe'] ?? null) && $a['farbe'] >= 1 && $a['farbe'] <= 20 ? $a['farbe'] : 0, 'tage' => $tage, 'link' => ($a['link'] ?? false) === true];
        }
        return $o;
    }

    /** „Mo, Di, Do, Fr 10:00–11:00 · Mi 08:00–09:00“; leer = keine Zeiten eingetragen. @param array<string,list<string>> $tage */
    public static function text(array $tage): string {
        $kurz = ['mo' => 'Mo', 'di' => 'Di', 'mi' => 'Mi', 'do' => 'Do', 'fr' => 'Fr', 'sa' => 'Sa', 'so' => 'So'];
        $gleich = [];
        foreach ($tage as $t => $z) $gleich[str_replace('-', '–', implode(' und ', $z))][] = $kurz[$t];
        return implode(' · ', array_map(static fn(string $z, array $t): string => implode(', ', $t) . ' ' . $z, array_keys($gleich), $gleich));
    }
}
