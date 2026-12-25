<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Aufräumen (Dienst praxisherz-kalender-pflege, stündlich): Vergangene Termine verschwinden nach der eingestellten Frist mit allem, was dazugehört. */
final class Pflege {
    public const TAGE = 14;
    public const TAGE_MAX = 90;

    /** Tage nach dem Termin, nach denen er samt Patient, Anlass und Verlauf gelöscht wird. */
    public static function tage(): int { return max(1, min(self::TAGE_MAX, (int)Speicher::wert('loeschen_tage', (string)self::TAGE))); }
    public static function tageSpeichern(mixed $tage): void {
        if (!is_scalar($tage) || !ctype_digit(trim((string)$tage)) || (int)$tage < 1 || (int)$tage > self::TAGE_MAX) throw new \InvalidArgumentException('Löschfrist: bitte 1 bis ' . self::TAGE_MAX . ' Tage.');
        Speicher::setzen('loeschen_tage', (string)(int)$tage);
    }

    /** @return int Zahl der gelöschten Termine */
    public static function loeschen(): int {
        return Speicher::schreiben(static function (): int {
            // Die Kästchen vergangener Tage braucht niemand mehr
            Speicher::tun('DELETE FROM zellen WHERE zelle < ?', [intdiv((int)Zeit::punkt(Zeit::heute(), 0), Frei::KASTEN)]);
            Speicher::tun('DELETE FROM kontingent WHERE tag < ?', [Zeit::heute()]);
            Speicher::tun('DELETE FROM tage WHERE tag < ?', [Zeit::heute()]);
            Zeitsperre::loeschen();
            Erinnerung::loeschen();
            Zaehler::loeschen();
            Terminlink::loeschen();
            Speicher::tun('DELETE FROM rueck WHERE zeit < ?', [Zeit::jetzt() - 3600]);
            $alt = 'SELECT id FROM termine WHERE tag < ?';
            $grenze = [Zeit::plus(Zeit::heute(), -self::tage())];
            Ausfall::loeschen($alt, $grenze);
            Anliegen::loeschen($alt, $grenze);
            foreach (['termin_anliegen' => 'termin', 'zellen' => 'termin', 'kontingent' => 'termin', 'nachrichten' => 'termin', 'verlauf' => 'termin', 'verzug_info' => 'termin', 'erinnerungen' => 'termin', 'warteliste' => 'angebot'] as $tabelle => $feld) Speicher::tun("DELETE FROM $tabelle WHERE $feld IN ($alt)", $grenze);
            $n = Speicher::tun('DELETE FROM termine WHERE tag < ?', $grenze);
            Online::loeschen();
            foreach (['verbund_schritte' => 'verbund', 'verbund' => 'id'] as $tabelle => $feld) Speicher::tun("DELETE FROM $tabelle WHERE $feld NOT IN (SELECT verbund FROM termine WHERE verbund IS NOT NULL)");
            // Personen ohne einen einzigen Termin; wer in Zähler, Terminlinks, Warteliste oder Sperren steht, bleibt
            Speicher::tun('DELETE FROM personen WHERE id NOT IN (SELECT person FROM termine WHERE person IS NOT NULL UNION SELECT person FROM warteliste WHERE person IS NOT NULL
                UNION SELECT person FROM zaehler UNION SELECT person FROM terminlinks UNION SELECT person FROM rueckfragen UNION SELECT person FROM sperren UNION SELECT person FROM serien WHERE person IS NOT NULL)');
            return $n;
        });
    }

    public static function lauf(\PraxisherzModul $k): int {
        Nachricht::abgleichen($k);
        Erinnerung::abgleichen($k);
        Absage::abgleichen($k);
        Kalendertage::merken(Oeffnung::paket($k));
        Zeitplaene::aufraeumen($k);
        Terminzeiten::schreiben($k);
        $n = self::loeschen();
        Anliegen::abgleichen($k);
        Online::anstossen($k);
        return $n;
    }
}
