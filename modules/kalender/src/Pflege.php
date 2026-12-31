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
            Erinnerungsanruf::loeschen();
            Terminlink::loeschen();
            Einladung::loeschen();
            Warteliste::loeschen();
            Speicher::tun('DELETE FROM rueck WHERE zeit < ?', [Zeit::jetzt() - 3600]);
            // Steht ein Termin noch offen auf der Telefonliste, bleibt er auch bei kürzerer Frist so lange
            $alt = "SELECT id FROM termine WHERE tag < ? AND NOT (tag >= ? AND id IN (SELECT x.termin FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE l.stand = 'offen'))";
            $grenze = [Zeit::plus(Zeit::heute(), -self::tage()), Zeit::plus(Zeit::heute(), -self::TAGE)];
            Regeln::merken($alt, $grenze);
            Auswertung::merken($alt, $grenze);
            Regeln::loeschen();
            Ausfall::loeschen($alt, $grenze);
            Anliegen::loeschen($alt, $grenze);
            Menue::loeschen($alt, $grenze);
            Laborauftrag::loeschen($alt, $grenze);
            foreach (['termin_anliegen' => 'termin', 'zellen' => 'termin', 'kontingent' => 'termin', 'nachrichten' => 'termin', 'verlauf' => 'termin', 'verzug_info' => 'termin', 'erinnerungen' => 'termin', 'anrufe' => 'termin', 'warteliste' => 'angebot', 'terminboegen' => 'termin', 'bogen_faellig' => 'termin', 'klaeren_lassen' => 'termin', 'laborwuensche' => 'termin', 'akte' => 'termin'] as $tabelle => $feld) Speicher::tun("DELETE FROM $tabelle WHERE $feld IN ($alt)", $grenze);
            $n = Speicher::tun("DELETE FROM termine WHERE id IN ($alt)", $grenze);
            Online::loeschen();
            foreach (['verbund_schritte' => 'verbund', 'verbund' => 'id'] as $tabelle => $feld) Speicher::tun("DELETE FROM $tabelle WHERE $feld NOT IN (SELECT verbund FROM termine WHERE verbund IS NOT NULL)");
            // Personen ohne einen einzigen Termin; wer in Zähler, Terminlinks, Warteliste, Sperren oder Telefonliste steht, bleibt
            Speicher::tun('DELETE FROM personen WHERE id NOT IN (SELECT person FROM termine WHERE person IS NOT NULL UNION SELECT person FROM warteliste WHERE person IS NOT NULL
                UNION SELECT person FROM zaehler UNION SELECT person FROM terminlinks UNION SELECT person FROM rueckfragen UNION SELECT person FROM sperren UNION SELECT person FROM serien WHERE person IS NOT NULL UNION SELECT person FROM telefonliste)');
            return $n;
        });
    }

    public static function lauf(\PraxisherzModul $k): int {
        Nachricht::abgleichen($k);
        Erinnerung::abgleichen($k);
        Absage::abgleichen($k);
        Klaerung::pflege($k);
        Warteliste::abgleichen($k);
        Kalendertage::merken(Oeffnung::paket($k));
        Zeitplaene::aufraeumen($k);
        Terminzeiten::schreiben($k);
        NaechsteTermine::schreiben($k);
        Einladung::schluessel($k);
        Einladung::einsammeln($k);
        try { MenuePatient::runde($k); }                                                              // falls der Dienst nicht läuft; scheitert eine Zuordnung, darf das Löschen nicht ausfallen
        catch (\Throwable $e) { error_log('kalender telefonmenü: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
        MenueAuftrag::reste();
        ErinnerungsanrufDienst::reste();
        ErinnerungsanrufDienst::bereitstellen($k);                                                    // neue Uhrzeiten für die Ansagen, auch außerhalb der Anrufzeiten
        Terminbogen::einsammeln($k);
        Blutabnahme::erinnern($k);
        Terminbogen::nachholen($k, true);
        Akte::quittungen($k);
        $n = self::loeschen();
        Laborauftrag::abgleichen($k, true);
        Anliegen::abgleichen($k);
        Online::anstossen($k);
        RecallTermin::melden($k);                                                                     // auch ohne Online-Buchung
        Einladung::melden($k);
        Menue::anstossen($k);
        return $n;
    }
}
