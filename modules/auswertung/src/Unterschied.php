<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was sich zwischen zwei Fassungen eines Pakets geändert hat (Patienten::einpacken), damit nur das geschrieben wird. Werte wie aus JSON: Zahlen, Texte, Wahrheitswerte, null und Felder daraus.
 * [0, Wert] = ganz neu | [1, Schlüssel → Unterschied, weggefallene Schlüssel, Reihenfolge: 0 = wie bisher, Neues hinten; 1 = nach Schlüssel sortiert]
 */
final class Unterschied {
    /** @return array<int,mixed> für anwenden($alt, …) === $neu */
    public static function finden(mixed $alt, mixed $neu): array {
        if (!is_array($alt) || !is_array($neu) || !$alt || !$neu || (array_is_list($alt) || array_is_list($neu)) && count($alt) !== count($neu)) return [0, $neu];
        $da = array_diff_key($alt, $neu); $anders = [];
        foreach ($neu as $k => $w) if (!array_key_exists($k, $alt)) $anders[$k] = [0, $w]; elseif ($alt[$k] !== $w) $anders[$k] = self::finden($alt[$k], $w);
        if (count($anders) * 2 > count($neu) && !array_filter($anders, static fn(array $x): bool => $x[0] === 1)) return [0, $neu];      // das meiste ist ganz neu: dann lieber alles
        $soll = array_keys($neu); $ist = array_diff_key($alt, $da) + $anders; if (array_keys($ist) === $soll) $art = 0; else { ksort($ist, SORT_STRING); if (array_keys($ist) !== $soll) return [0, $neu]; $art = 1; }
        // In JSON würde aus Schlüsseln 0, 1, 2 … eine Liste; beim Lesen sind es wieder dieselben Schlüssel
        return [1, $anders, array_keys($da), $art];
    }
    public static function anwenden(mixed $alt, array $u): mixed {
        if ($u[0] === 0) return $u[1];
        if (!is_array($alt)) throw new \RuntimeException('Nachtrag passt nicht.');
        foreach ($u[2] as $k) unset($alt[$k]);
        foreach ($u[1] as $k => $x) $alt[$k] = self::anwenden($alt[$k] ?? null, $x);
        if ($u[3] === 1) ksort($alt, SORT_STRING);
        return $alt;
    }
}
