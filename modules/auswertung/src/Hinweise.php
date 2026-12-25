<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Hinweis an die Basis: Zwei Wochen nach dem Quartalsende fehlt die Statistik des Quartals. Leise, nur für die, die einlesen dürfen. Admins sehen auch, wenn für das laufende Quartal geprüfte Abrechnungsregeln fehlen. */
final class Hinweise {
    private const TAGE = 14;
    /** @return list<array<string,mixed>> */
    public static function liste(array $r, string $base): array {
        $aus = [];
        // Ohne geprüfte Regeln für das laufende Quartal wären Zuschläge veraltet: rechtzeitig sagen
        if (($r['admin'] ?? false) && Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') > 0 && Regelstand::fuer('kv', Einst::kv(), Einst::fach(), Quartal::laufend())?->alt)
            $aus[] = ['titel' => 'Abrechnungsregeln', 'text' => 'Die Regeln für das ' . Quartal::name(Quartal::laufend()) . ' sind noch nicht geprüft. Bitte das Modul Auswertung aktualisieren, sobald es eine neue Version gibt.', 'marke' => '', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einstellungen#betraege'];
        if (!$r['einlesen'] || Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') === 0) return $aus;      // wer das Modul noch nicht benutzt, wird nicht erinnert
        $q = Quartal::abgeschlossen();
        if (Quartal::heute() < (new \DateTimeImmutable(Quartal::beginn(Quartal::laufend())))->modify('+' . self::TAGE . ' days')->format('Y-m-d')) return $aus;
        if (Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1 AND quartal = ? AND voll = 1', [$q]) > 0) return $aus;
        return [...$aus, ['titel' => 'Quartalsstatistik', 'text' => 'Die Statistik für ' . Quartal::name($q) . ' ist noch nicht eingelesen.', 'marke' => '', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einlesen?q=' . $q]];
    }
}
