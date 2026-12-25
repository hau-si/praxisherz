<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Terminlink, mehrere Termine, Anruftermin. Form und Regeln: Aktionen::EIGENE. */
final class BuchungAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['nicht-erreicht' => 'kalender', 'folge-speichern' => 'einstellen', 'mehrere-absagen' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['mehrere-absagen' => 'Termine abgesagt'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        switch ($in['aktion'] ?? '') {
            case 'nicht-erreicht':
                Anruf::nichtErreicht($k, $id, is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, $wer);
                return ['', '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id];
            case 'mehrere-absagen': return Mehrere::absagen($k, $id, $in, $login, $wer);
            case 'folge-speichern':
                Mehrere::folgeSpeichern($art = is_string($in['art'] ?? null) ? $in['art'] : '', $in);
                return ['Zweiter Termin danach gespeichert.', Aktionen::artSeite($art, ['mehr' => 'zweiter'])];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { return ($in['aktion'] ?? '') === 'folge-speichern' && is_string($in['art'] ?? null) && preg_match('/^[a-z0-9]{1,30}$/D', $in['art']) ? Aktionen::artSeite($in['art'], ['mehr' => 'zweiter']) : ''; }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        return $aktion === 'mehrere-absagen' ? Mehrere::absagenZurueck($k, $daten, $wer) : throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
