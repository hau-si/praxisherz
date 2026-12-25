<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe zum Selbst-Anmelden am Eingang. Aufruf nur über Aktionen::tun(). */
final class WartendeAktionen {
    public const RECHTE = ['anmelden-an' => 'einstellen', 'anmelden-neu' => 'einstellen', 'sprachen-an' => 'einstellen'];
    public const RUECK = [];

    /** @return array{0:string, 1:string} Meldung, Seite */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        if (($in['aktion'] ?? '') === 'anmelden-neu') { Anmeldung::neuerCode(); return ['Neuer QR-Code. Bitte den Aushang neu drucken.', '/einstellungen#online']; }
        if (!empty($in['an']) && !Anmeldung::kann()) throw new \InvalidArgumentException(Anmeldung::fehlt());
        if ($in['aktion'] === 'sprachen-an') { Speicher::setzen('sprachen', !empty($in['an']) ? '1' : ''); return [!empty($in['an']) ? 'Die Homepage zeigt gleich die Sprachwahl.' : 'Ausgeschaltet.', '/einstellungen#online']; }
        Anmeldung::setzen(!empty($in['an']));
        return [!empty($in['an']) ? 'Eingeschaltet. Bitte den Aushang drucken.' : 'Ausgeschaltet.', '/einstellungen#online'];
    }

    public static function zurueck(array $in, \Throwable $e): string { return '/einstellungen#online'; }

    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht zurücknehmen.'); }
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
