<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wunsch nach der Buchung am Telefonmenü (Auftrag „wunsch“, siehe MenueAuftrag): Der Anrufer braucht nach eigener Angabe eine Krankschreibung. Am Termin steht dann wie bei der Online-Buchung ohne
 * Tage „AU-Wunsch erfragen“; ob es eine gibt, entscheidet der Arzt. Gebucht ist der Termin da schon: Kommt der Wunsch nicht an, ändert das nichts.
 */
final class MenueWunsch {
    public const VERLAUF = 'Krankschreibung gewünscht';

    /** In der Schreibsperre von MenueAuftrag. Nur für den Termin, den genau dieser Anruf gebucht hat, und nur, solange er gilt. */
    public static function merken(\PraxisherzModul $k, array $d, string $anruf, string $nummer): void {
        if (($d['au'] ?? null) !== true || !is_string($d['vorgang'] ?? null)) return;
        $z = Speicher::zeile("SELECT termin FROM menue WHERE anruf = ? AND vorgang = ? AND nummer = ? AND stand = 'gebucht'", [$anruf, $d['vorgang'], Speicher::pruefwert($k, 'menue|' . $nummer)]);
        if ($z) Termine::auErfragen($k, (int)$z['termin'], self::VERLAUF, 'Patient');
    }
}
