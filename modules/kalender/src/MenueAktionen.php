<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für das Telefonmenü. Form und Regeln: Aktionen::EIGENE. */
final class MenueAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['menue-speichern' => 'einstellen', 'menue-anhalten' => 'kalender', 'menue-weiter' => 'kalender'];
    /** Aktion → Text neben „Rückgängig“ */
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $heim = ($in['zurueck'] ?? '') === 'einstellungen' ? '/einstellungen#telefonmenue' : '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute());
        switch ($in['aktion']) {
            case 'menue-speichern': return [Menue::speichern($k, $in, $wer, is_string($in['art'] ?? null) ? $in['art'] : ''), '/einstellungen#telefonmenue'];
            case 'menue-anhalten': Menue::anhalten($wer); return ['Angehalten. Am Telefon bucht niemand mehr selbst.', $heim];
            case 'menue-weiter': Menue::weiter($k); return ['Am Telefon lässt sich wieder buchen.', $heim];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { return ($in['aktion'] ?? '') === 'menue-speichern' ? '/einstellungen#telefonmenue' : ''; }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
