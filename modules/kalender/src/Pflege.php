<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Aufräumen (Dienst praxisherz-kalender-pflege, stündlich): Vergangene Termine verschwinden nach der Frist der Basis (fristen.json, Einrichtung → Übersichten) mit allem, was dazugehört. */
final class Pflege {
    /** So lange bleibt ein Ausfall nach seinem Ende (fristen.json „ausfaelle“, fest) und mit ihm jeder Termin, der noch offen auf der Telefonliste steht */
    public const TAGE = 14;

    /** Löschfrist der Termine, wie sie früher hier eingestellt wurde (1 bis 90 Tage); gilt, bis die Praxis unter Einrichtung → Übersichten eine wählt. null = nie eingestellt */
    public static function bisher(): ?int { $w = Speicher::wert('loeschen_tage'); return preg_match('/^\d{1,6}$/D', $w) ? max(1, min(90, (int)$w)) : null; }

    /** Erster Tag, der noch bleibt; was davor liegt, wird samt Patient, Anlass und Verlauf gelöscht. null = nichts löschen */
    public static function grenztag(): ?string { return kal_modul()->fristen()->tag('termine', self::bisher(), Zeit::jetzt()); }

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
            // Ohne Löschfrist ('' liegt vor jedem Tag) trifft die Abfrage keinen Termin
            $grenze = [self::grenztag() ?? '', Zeit::plus(Zeit::heute(), -self::TAGE)];
            Regeln::merken($alt, $grenze);
            Auswertung::merken($alt, $grenze);
            Regeln::loeschen();
            Ausfall::loeschen($alt, $grenze);
            Anliegen::loeschen($alt, $grenze);
            Menue::loeschen($alt, $grenze);
            Laborauftrag::loeschen($alt, $grenze);
            // Was auf der Warteliste erledigt ist, hat eine eigene Frist und bleibt ohne den Termin
            Speicher::tun("UPDATE warteliste SET angebot = NULL WHERE stand IN ('fertig', 'weg') AND angebot IN ($alt)", $grenze);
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
