<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Vorher/Nachher-Marken der Übersicht: ab welchem Quartal etwas neu ist. Verglichen werden nur gleiche Quartale (Vorjahr), damit die Jahreszeit nicht mitzählt; über den Grund sagt Praxisherz nichts. */
final class Marken {
    public const MAX = 6;
    /** @return list<array{id:string, q:string, text:string}> die älteste zuerst */
    public static function alle(): array { return array_values((array)Einst::lesen('marken', [])); }

    public static function speichern(string $id, string $q, string $text): void {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($text === '' || mb_strlen($text) > 40) throw new \InvalidArgumentException('Bitte kurz schreiben, was neu ist (höchstens 40 Zeichen).');
        if (!in_array($q, Quartal::wahl(), true)) throw new \InvalidArgumentException('Bitte ein Quartal aus der Liste wählen.');
        Speicher::schreiben(static function () use ($id, $q, $text): void {
            $alle = array_column(self::alle(), null, 'id');
            if ($id !== '' && !isset($alle[$id])) throw new \InvalidArgumentException('Diese Marke gibt es nicht mehr.');
            if ($id === '' && count($alle) >= self::MAX) throw new \InvalidArgumentException('Mehr als ' . self::MAX . ' Marken gehen nicht. Bitte eine löschen.');
            $id = $id === '' ? bin2hex(random_bytes(4)) : $id; $alle[$id] = ['id' => $id, 'q' => $q, 'text' => $text]; $alle = array_values($alle);
            usort($alle, static fn(array $a, array $b): int => [$a['q'], $a['id']] <=> [$b['q'], $b['id']]);
            Einst::setzen('marken', $alle);
        });
    }
    public static function loeschen(string $id): void { Speicher::schreiben(static function () use ($id): void { Einst::setzen('marken', array_values(array_filter(self::alle(), static fn(array $m): bool => $m['id'] !== $id))); }); }

    /**
     * Mittel der ganzen Quartale ab der Marke neben denselben Quartalen im Jahr davor. @param array<string,array<string,mixed>> $reihe Kennzahlen::reihe
     * @return array{vorher:float, danach:float, quartale:list<string>}|null null = noch nichts zu vergleichen
     */
    public static function vergleich(array $reihe, string $marke, string $k): ?array {
        $a = $b = []; $qs = [];
        foreach ($reihe as $q => $x) {
            $v = Quartal::minus((string)$q, 4);
            if ($q < $marke || $v >= $marke || !isset($reihe[$v]) || ($p = Kennzahlen::paar($k, $x, $reihe[$v])) === null) continue;
            $a[] = $p['b']; $b[] = $p['a']; $qs[] = (string)$q;
        }
        return $a ? ['vorher' => array_sum($a) / count($a), 'danach' => array_sum($b) / count($b), 'quartale' => $qs] : null;
    }
}
