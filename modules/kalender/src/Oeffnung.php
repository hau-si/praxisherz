<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Schließungen, Feiertage und Sprechzeiten aus dem Paket „zeiten“ der Basis (Praxis → Öffnungszeiten). Nur lesen; Regeln wie Zeiten::offenAm der Basis. */
final class Oeffnung {
    /** Paket der Basis; leer = keine Verbindung (dann gelten nur die Terminzeiten). @return array<string,mixed> */
    public static function paket(\PraxisherzModul $k): array {
        $p = $k->verbindung('zeiten');
        return is_array($p) && ($p['format'] ?? 0) === 1 ? $p : [];
    }

    /**
     * Was gilt an diesem Tag? zu = Grund, wenn den ganzen Tag keine Termine sind; sperren = geschlossene Stunden mit Grund; nur = Sonderöffnung: Termine nur
     * in diesen Zeiträumen; sprech = Sprechzeiten der Praxis (null = nicht bekannt), nur für Hinweise.
     * Ein Feiertag geht immer vor, auch vor einer Sonderöffnung: Termine an einem Feiertag vergibt nur das Team bewusst („einschieben“).
     * @param array<string,mixed> $paket
     * @return array{zu:string, sperren:list<array{0:int,1:int,2:string}>, nur:?list<array{0:int,1:int}>, sprech:?list<array{0:int,1:int}>}
     */
    public static function tag(array $paket, string $tag): array {
        $text = static fn(mixed $t, string $sonst): string => is_string($t) && trim($t) !== '' ? mb_substr(trim($t), 0, 80) : $sonst;
        $o = ['zu' => '', 'sperren' => [], 'nur' => null, 'sprech' => null];
        $woche = is_array($paket['woche']['sprech'] ?? null) ? $paket['woche']['sprech'] : [];
        if (array_filter($woche)) $o['sprech'] = Zeit::ausPaket($woche[array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]] ?? []);
        foreach (is_array($paket['ereignisse'] ?? null) ? $paket['ereignisse'] : [] as $e) {
            if (!is_array($e) || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null) || $tag < $e['von'] || $tag > $e['bis']) continue;
            if (($e['art'] ?? '') === 'sonder') { $o['nur'] = $o['sprech'] = Zeit::ausPaket($e['zeiten'] ?? []); continue; }
            $titel = $text($e['titel'] ?? null, 'Praxis geschlossen');
            $stunden = Zeit::ausPaket($e['stunden'] ?? []);
            // Angegebene, aber nicht lesbare Stunden gelten als ganzer Tag: lieber kein Termin als einer vor verschlossener Tür
            if (!$stunden) { $o['zu'] = $titel; continue; }
            foreach ($stunden as [$von, $bis]) $o['sperren'][] = [$von, $bis, $titel];
        }
        if (($f = self::feiertag($paket, $tag)) !== null) $o['zu'] = $text($f['name'] ?? null, 'Feiertag');
        return $o;
    }

    /** Feiertag aus dem Paket, null = keiner. @return array<string,mixed>|null */
    public static function feiertag(array $paket, string $tag): ?array {
        $o = null;
        foreach (is_array($paket['feiertage']['tage'] ?? null) ? $paket['feiertage']['tage'] : [] as $f) if (is_array($f) && ($f['datum'] ?? '') === $tag) $o = $f;
        return $o;
    }

    /** Warum ist diese Zeit geschlossen? '' = sie ist es nicht. */
    public static function grund(array $lage, int $von, int $bis): string {
        if ($lage['zu'] !== '') return $lage['zu'];
        foreach ($lage['sperren'] as [$a, $b, $titel]) if ($von < $b && $bis > $a) return $titel;
        if ($lage['nur'] !== null) {
            foreach ($lage['nur'] as [$a, $b]) if ($von >= $a && $bis <= $b) return '';
            return 'Außerhalb der Sonderöffnung';
        }
        return '';
    }
}
