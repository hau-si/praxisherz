<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Was eine Ziffer in dieser Praxis im Durchschnitt bringt: Summe geteilt durch Anzahl im neuesten Quartal, in dem beides in der Statistik steht. Gibt es für das laufende Quartal eine geprüfte Regel, geht sie vor. */
final class Preise {
    /** @param string $bereich ebm | hzv | goae @param string $vertrag Vertrag der HZV ohne Fassung @return ?int Milliardstel Euro */
    public static function ziffer(string $bereich, string $ziffer, string $vertrag = ''): ?int {
        $r = Preisliste::regel($bereich, $vertrag, $ziffer, Quartal::laufend());
        if ($r !== null) return $r['enthalten'] === '' ? $r['wert'] : null;
        return self::alle()[self::schluessel($bereich, $ziffer, $vertrag)] ?? null;
    }
    private static function schluessel(string $b, string $z, string $v): string { return $b . '|' . ($b === 'hzv' ? Gruppen::stamm($v) : '') . '|' . Patientenhinweise::norm($z, $b); }
    private static function alle(): array {
        return Merken::je('durchschnitt', self::durchschnitt(...));
    }
    private static function durchschnitt(): array {
        $n = $s = $q = [];
        foreach (Speicher::zeilen('SELECT e.quartal, e.bereich, z.vertrag, z.ziffer, z.anzahl - z.offen AS anzahl, z.summe FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND z.anzahl > z.offen AND z.summe > 0 ORDER BY e.quartal DESC') as $z) {
            $x = self::schluessel((string)$z['bereich'], (string)$z['ziffer'], (string)$z['vertrag']);
            if (($q[$x] ??= $z['quartal']) !== $z['quartal']) continue;
            $n[$x] = ($n[$x] ?? 0) + (int)$z['anzahl']; $s[$x] = ($s[$x] ?? 0) + (int)$z['summe'];
        }
        $aus = [];
        foreach ($n as $x => $a) $aus[$x] = intdiv($s[$x], $a);
        return $aus;
    }
}
