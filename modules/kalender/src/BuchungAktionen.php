<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Terminlink, mehrere Termine, Anruftermin. Form und Regeln: Aktionen::EIGENE. */
final class BuchungAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['nicht-erreicht' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        switch ($in['aktion'] ?? '') {
            case 'nicht-erreicht':
                Anruf::nichtErreicht($k, $id, is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, $wer);
                return ['', '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { return ''; }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
