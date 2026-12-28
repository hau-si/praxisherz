<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Kommen die Daten aus einer Sicherung, legt die Basis die Datei „wiederhergestellt“ dazu (sicherung.py, HALT_DATEI; darin der Zeitpunkt). Was seitdem abgesagt, verlegt oder schon verschickt
 * wurde, weiß der Kalender dann nicht. Bis ein Admin bestätigt, stehen: automatische Anrufe, Angebote der Warteliste, Terminerinnerungen und alle Bestätigungen und Absagen, die in der Sicherung
 * noch auf den Versand warteten. Was seitdem neu gebucht wird, und alles, was jemand selbst anklickt, geht weiter. Nachgeholt wird danach nichts: Fällige Erinnerungen entfallen, die wartenden
 * Nachrichten gelten als ungeklärt, und das Team sieht nach.
 */
final class Sicherungshalt {
    public const TEXT = 'Die Daten kommen aus einer Sicherung. Was danach abgesagt, verlegt oder schon verschickt wurde, steht hier nicht.';

    public static function datei(): string { return Speicher::$data . '/wiederhergestellt'; }
    public static function an(): bool { clearstatcache(true, self::datei()); return is_file(self::datei()); }

    /** Was bis dahin vorgemerkt wurde, stand schon in der Sicherung und wartet: kein Versand (Nachricht::online, Absage::versenden). 0 = nichts angehalten; ohne lesbaren Zeitpunkt wartet alles. */
    public static function bis(): int { return !self::an() ? 0 : ((int)trim((string)@file_get_contents(self::datei(), false, null, 0, 20)) ?: PHP_INT_MAX); }

    /** Erinnerungen, die bis dahin fällig waren, kommen nicht mehr: solange angehalten ist, bis jetzt, danach bis zur Bestätigung. */
    public static function faellig(): int { return self::an() ? Zeit::jetzt() : (int)Speicher::wert('sicherung_geprueft', '0'); }

    /** Was gerade steht; leer = nichts angehalten @return list<string> */
    public static function was(): array {
        return !self::an() ? [] : array_values(array_filter([Erinnerungsanruf::an() ? 'Automatische Anrufe' : '', Warteliste::modus() === 'selbst' ? 'SMS der Warteliste' : '', Erinnerung::an() ? 'Terminerinnerungen' : '',
            Speicher::zahl('SELECT COUNT(*) FROM nachrichten WHERE ' . self::WARTET, [self::bis()]) ? 'wartende Bestätigungen und Absagen' : '']));
    }

    /** „Automatische Anrufe, SMS der Warteliste und Terminerinnerungen“ @param list<string> $was */
    public static function satz(array $was): string {
        $letzte = (string)array_pop($was);
        return mb_strtoupper(mb_substr($s = $was ? implode(', ', $was) . ' und ' . $letzte : $letzte, 0, 1)) . mb_substr($s, 1);
    }

    private const WARTET = "stand = 'wartet' AND job = '' AND ab > 0 AND zeit <= CAST(? AS INTEGER)";

    public static function bestaetigen(\PraxisherzModul $k): void {
        if (!$k->istAdmin()) throw new \InvalidArgumentException('Das bestätigt ein Admin.');
        if (!self::an()) return;
        Speicher::schreiben(static function (): void {
            Speicher::setzen('sicherung_geprueft', (string)Zeit::jetzt());
            // Vielleicht schon hinaus, vielleicht nicht: Das Team sieht es am Termin (SMS nicht verschickt) oder in der Telefonliste
            Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE " . self::WARTET, [Absage::UNKLAR, self::bis()]);
        });
        if (!@unlink(self::datei())) throw new \RuntimeException('Bestätigung nicht speicherbar.');
    }
}
