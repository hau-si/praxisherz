<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Kommen die Daten aus einer Sicherung, legt die Basis die Datei „wiederhergestellt“ dazu (sicherung.py, HALT_DATEI). Was seitdem abgesagt, verlegt oder schon verschickt wurde, weiß der Kalender
 * dann nicht: Automatische Anrufe und Angebote der Warteliste stehen, bis ein Admin bestätigt. Probeanrufe und alles, was jemand selbst anklickt, gehen weiter.
 */
final class Sicherungshalt {
    public const TEXT = 'Die Daten kommen aus einer Sicherung. Was danach abgesagt, verlegt oder schon verschickt wurde, steht hier nicht.';

    public static function datei(): string { return Speicher::$data . '/wiederhergestellt'; }
    public static function an(): bool { clearstatcache(true, self::datei()); return is_file(self::datei()); }

    /** Was gerade steht; leer = nichts angehalten @return list<string> */
    public static function was(): array {
        return self::an() ? array_values(array_filter([Erinnerungsanruf::an() ? 'Automatische Anrufe' : '', Warteliste::modus() === 'selbst' ? 'SMS der Warteliste' : ''])) : [];
    }

    public static function bestaetigen(\PraxisherzModul $k): void {
        if (!$k->istAdmin()) throw new \InvalidArgumentException('Das bestätigt ein Admin.');
        if (self::an() && !@unlink(self::datei())) throw new \RuntimeException('Bestätigung nicht speicherbar.');
    }
}
