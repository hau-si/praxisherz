<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Hinweis an die Basis: Zwei Wochen nach dem Quartalsende fehlt die Statistik des Quartals. Leise, nur für die, die einlesen dürfen. */
final class Hinweise {
    private const TAGE = 14;
    /** @return list<array<string,mixed>> */
    public static function liste(array $r, string $base): array {
        if (!$r['einlesen'] || Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') === 0) return [];      // wer das Modul noch nicht benutzt, wird nicht erinnert
        $q = Quartal::abgeschlossen();
        if (Quartal::heute() < (new \DateTimeImmutable(Quartal::beginn(Quartal::laufend())))->modify('+' . self::TAGE . ' days')->format('Y-m-d')) return [];
        if (Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1 AND quartal = ? AND voll = 1', [$q]) > 0) return [];
        return [['titel' => 'Quartalsstatistik', 'text' => 'Die Statistik für ' . Quartal::name($q) . ' ist noch nicht eingelesen.', 'marke' => '', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einlesen?q=' . $q]];
    }
}
