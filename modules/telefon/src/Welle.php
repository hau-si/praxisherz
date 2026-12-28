<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Lautstärkekurve einer Tonaufnahme (Entwurf B der Anliegen, Wahl des Nutzers 10.12.2026): der Server liest die WAV-Datei
 * (PCM 8/16 Bit, µ-law, A-law) und liefert Dauer und Pegel je Abschnitt; gezeichnet wird ein SVG ohne style-Attribute
 * (CSP). Der Fortschritt läuft über ein clipPath-Rechteck, dessen Breite telefon/app.js setzt. Nichts verlässt den Server.
 */
final class Welle {
    public const BALKEN = 80;
    private const MAX = 32 * 1024 * 1024;

    /** @return array{dauer: float, pegel: list<float>}|null  Pegel 0…1 je Abschnitt; null = keine lesbare WAV-Datei. */
    public static function lesen(string $datei, int $n = self::BALKEN): ?array {
        $groesse = @filesize($datei);
        if ($groesse === false || $groesse < 44 || $groesse > self::MAX) return null;
        $roh = (string)@file_get_contents($datei);
        if (substr($roh, 0, 4) !== 'RIFF' || substr($roh, 8, 4) !== 'WAVE') return null;
        $pos = 12;
        $fmt = null;
        $daten = null;
        while ($pos + 8 <= strlen($roh)) {
            $id = substr($roh, $pos, 4);
            $len = unpack('V', substr($roh, $pos + 4, 4))[1];
            $inhalt = $pos + 8;
            if ($id === 'fmt ' && $len >= 16) $fmt = unpack('vart/vkanaele/Vrate/Vbyterate/vblock/vbits', substr($roh, $inhalt, 16));
            // Länge 0, aber Ton dahinter: Die Aufnahme wurde nicht sauber geschlossen, es zählt die Dateigröße (so spielen es auch die Browser ab)
            if ($id === 'data') { $daten = [$inhalt, $len === 0 ? strlen($roh) - $inhalt : min($len, strlen($roh) - $inhalt)]; break; }
            $pos = $inhalt + $len + ($len % 2);
        }
        if (!$fmt || !$daten || $fmt['byterate'] <= 0 || $fmt['block'] <= 0 || $fmt['kanaele'] < 1) return null;
        [$start, $laenge] = $daten;
        $art = (int)$fmt['art'];
        $bits = (int)$fmt['bits'];
        if (!in_array([$art, $bits], [[1, 8], [1, 16], [7, 8], [6, 8]], true)) return null;
        $proben = intdiv($laenge, (int)$fmt['block']);
        $dauer = $laenge / $fmt['byterate'];
        $pegel = array_fill(0, $n, 0.0);
        if ($proben > 0) {
            $je = max(1, intdiv($proben, $n));
            $schritt = max(1, intdiv($je, 200));   // höchstens etwa 200 Proben je Balken lesen
            for ($b = 0; $b < $n; $b++) {
                $max = 0.0;
                $von = intdiv($b * $proben, $n);
                $bis = min($proben, intdiv(($b + 1) * $proben, $n));
                for ($i = $von; $i < $bis; $i += $schritt) {
                    $o = $start + $i * (int)$fmt['block'];
                    $w = match (true) {
                        $art === 1 && $bits === 16 => abs(unpack('s', substr($roh, $o, 2))[1]) / 32768,
                        $art === 1 => abs(ord($roh[$o]) - 128) / 128,
                        $art === 7 => abs(self::ulaw(ord($roh[$o]))) / 32768,
                        default => abs(self::alaw(ord($roh[$o]))) / 32768,
                    };
                    if ($w > $max) $max = $w;
                }
                $pegel[$b] = $max;
            }
            // Leise Telefonaufnahmen sichtbar machen: auf den lautesten Abschnitt beziehen
            $spitze = max($pegel);
            if ($spitze > 0.01) $pegel = array_map(fn($x) => round(min(1.0, $x / $spitze), 3), $pegel);
        }
        return ['dauer' => round($dauer, 2), 'pegel' => $pegel];
    }

    private static function ulaw(int $u): int {
        $u = ~$u & 0xff;
        $t = (($u & 0x0f) << 3) + 0x84;
        $t <<= ($u & 0x70) >> 4;
        return ($u & 0x80) ? 0x84 - $t : $t - 0x84;
    }

    private static function alaw(int $a): int {
        $a ^= 0x55;
        $t = ($a & 0x0f) << 4;
        $seg = ($a & 0x70) >> 4;
        $t = $seg === 0 ? $t + 8 : ($seg === 1 ? $t + 0x108 : ($t + 0x108) << ($seg - 1));
        return ($a & 0x80) ? $t : -$t;
    }

    /** Dauer als „0:07“. */
    public static function zeit(float $sek): string {
        $s = (int)round($sek);
        return intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
    }

    /** SVG der Kurve: Grundbalken und darüber dieselben Balken in Fortschrittsfarbe, sichtbar bis zur Breite des clipPath. */
    public static function svg(array $pegel, string $kennung): string {
        $n = max(1, count($pegel));
        $balken = '';
        foreach (array_values($pegel) as $i => $p) {
            $h = round(max(0.08, (float)$p) * 18, 2);
            $balken .= '<rect x="' . ($i + 0.15) . '" y="' . round(10 - $h / 2, 2) . '" width="0.7" height="' . $h . '" rx="0.3"/>';
        }
        $id = 'tfw-' . preg_replace('/[^a-z0-9-]/', '', strtolower($kennung));
        return '<svg class="tf-welle" viewBox="0 0 ' . $n . ' 20" preserveAspectRatio="none" aria-hidden="true">'
            . '<clipPath id="' . $id . '"><rect class="tf-welle-stand" x="0" y="0" width="0" height="20"/></clipPath>'
            . '<g class="tf-welle-grund">' . $balken . '</g><g class="tf-welle-gehoert" clip-path="url(#' . $id . ')">' . $balken . '</g></svg>';
    }
}
