<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 11: Anliegen mit eigener Dauer und Fragebogen, Warteliste, Regeln je Patient, Wartende und Auswertung. Einmal veröffentlicht wird diese Umstellung nie mehr geändert;
 * Neues kommt in die nächste Fassung mit eigener Klasse. Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungRegeln {
    public static function tun(\PDO $pdo): void {
        // anliegen.dauer und .bogen gab es schon leer; bogen_titel = Titel beim Zuordnen, falls das Modul Fragebogen gerade fehlt.
        // terminboegen = verschickte Fragebögen je Termin: Titel, Antworten und Grund nur verschlüsselt in daten; warn und gesehen steuern die Marke in der Tagesliste.
        // warteliste gab es leer: daten = Patient, Nummer und Notiz verschlüsselt, zeiten = Wochentage und Tageszeit, angebot = gehaltener Termin bis angebot_bis,
        // abgelehnt = schon angebotene Zeiten (Beginne). stand: wartet, angeboten, fertig, weg.
        // termine.angemeldet = am Eingang selbst angemeldet (Zeitpunkt), sonst 0. wochen = Auswertung, nur Summen je Woche (Montag) und Terminart.
        $pdo->exec("ALTER TABLE anliegen ADD COLUMN bogen_titel TEXT NOT NULL DEFAULT '';
            CREATE TABLE terminboegen(auftrag TEXT PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), bogen INT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('unterwegs','pruefen','da','abgelaufen','zurueck','fehler')),
                zeit INT NOT NULL, daten TEXT NOT NULL, warn INT NOT NULL DEFAULT 0, gesehen INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
            CREATE INDEX terminboegen_termin ON terminboegen(termin);
            ALTER TABLE warteliste ADD COLUMN zeit INT NOT NULL DEFAULT 0;
            ALTER TABLE warteliste ADD COLUMN wer TEXT NOT NULL DEFAULT '';
            ALTER TABLE warteliste ADD COLUMN abgelehnt TEXT NOT NULL DEFAULT '[]';
            ALTER TABLE warteliste ADD COLUMN beendet INT NOT NULL DEFAULT 0;
            ALTER TABLE termine ADD COLUMN angemeldet INT NOT NULL DEFAULT 0;
            CREATE TABLE wochen(montag TEXT NOT NULL, terminart TEXT NOT NULL, was TEXT NOT NULL, zahl INT NOT NULL, PRIMARY KEY(montag, terminart, was)) WITHOUT ROWID");
    }
}
