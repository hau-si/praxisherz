<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Tag für neue Termine sperren, zum Beispiel wenn der Arzt ausfällt. Gilt nur in diesem Kalender; Schließungen der Praxis stehen unter Praxis → Öffnungszeiten.
 * Vergebene Termine bleiben, freie Zeiten gibt es keine (Frei::tag), bewusst einschieben geht weiter.
 */
final class Tagessperre {
    public const GRUND = 'Für neue Termine gesperrt';

    public static function gilt(string $tag): bool { return Speicher::zahl('SELECT gesperrt FROM tage WHERE tag = ?', [$tag]) === 1; }

    /** @return bool false = war schon so */
    public static function setzen(string $tag, bool $sperren, string $wer): bool {
        if ($sperren && $tag < Zeit::heute()) throw new \InvalidArgumentException('Dieser Tag ist schon vorbei.');
        return Speicher::schreiben(static function () use ($tag, $sperren, $wer): bool {
            if (self::gilt($tag) === $sperren) return false;
            Speicher::tun('INSERT INTO tage(tag, gesperrt, wer) VALUES(?, ?, ?) ON CONFLICT(tag) DO UPDATE SET gesperrt = excluded.gesperrt, wer = excluded.wer', [$tag, (int)$sperren, mb_substr($wer, 0, 120)]);
            return true;
        });
    }

    /** Gesperrte Tage ab heute, für den Prüfwert der Seite. */
    public static function stand(): string { return implode(',', array_column(Speicher::zeilen('SELECT tag FROM tage WHERE gesperrt = 1 AND tag >= ? ORDER BY tag', [Zeit::heute()]), 'tag')); }
}
