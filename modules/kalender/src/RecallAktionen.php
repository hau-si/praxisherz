<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Termin zu einer Erinnerung (RecallTermin): kein eigener Knopf, nur das, was nach „Termin vergeben“ dazukommt. Form und Regeln: Aktionen::EIGENE. */
final class RecallAktionen {
    public const RECHTE = [];
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array { throw new \InvalidArgumentException('Unbekannte Aktion.'); }
    public static function zurueck(array $in, \Throwable $e): string { return ''; }
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“: Feld recall (Verweis auf die Erinnerung) und recall_fuer (Untersuchung, für die sich der Kalender die Terminart merkt). @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        if (is_string($in['recall_fuer'] ?? null) && is_string($in['terminart'] ?? null)) RecallTermin::artMerken($in['recall_fuer'], $in['terminart']);
        return is_string($in['recall'] ?? null) && $in['recall'] !== '' && RecallTermin::vergeben($k, $in['recall'], $termin) ? 'Die Erinnerung im Recall ist damit erledigt.' : '';
    }

    /** Sagt jemand ab, merkt es RecallTermin::melden. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
