<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 9: „Arzt fällt aus“ und Telefonliste. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse.
 * Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungAusfall {
    public static function tun(\PDO $pdo): void {
        // ausfaelle = jemand ist nicht da, zugleich die Sperre für neue Termine. Absichtlich ohne Feld für einen Grund: Das wären Gesundheitsdaten eines Mitarbeiters. marke = einmalige Kennung des Formulars,
        // ressource 0 = ganze Praxis, von und bis = Zeitpunkte (bis = von: aufgehoben, oder nur ein einzelner Termin wurde abgesagt), weiter = was die Nachricht anbietet, vertretung = Kennung der Praxis.
        // telefonliste = je Patient eine Zeile; art doch = könnte wieder stattfinden, beginn = frühester Termin (Reihenfolge), ruft_* = wer gerade anruft, notiz verschlüsselt (Zweck „termin“).
        // ausfall_termine = jeder betroffene Termin; behalten = bewusst stehen gelassen oder zurückgeholt, nachricht = nachrichten.id (mehrere Termine eines Patienten teilen sich eine), neu = neuer Termin.
        $pdo->exec("CREATE TABLE ausfaelle(id INTEGER PRIMARY KEY AUTOINCREMENT, marke TEXT NOT NULL UNIQUE, ressource INT NOT NULL DEFAULT 0, von INT NOT NULL, bis INT NOT NULL CHECK(bis >= von), sperrt INT NOT NULL DEFAULT 1,
                weiter TEXT NOT NULL CHECK(weiter IN ('link','anruf','vertretung','wir')), vertretung TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL, zeit INT NOT NULL, geaendert INT NOT NULL, fassung INT NOT NULL DEFAULT 1);
            CREATE INDEX ausfaelle_zeit ON ausfaelle(bis, von);
            CREATE TABLE telefonliste(id INTEGER PRIMARY KEY AUTOINCREMENT, ausfall INT NOT NULL REFERENCES ausfaelle(id), person INT NOT NULL REFERENCES personen(id), art TEXT NOT NULL CHECK(art IN ('absage','doch')), grund TEXT NOT NULL,
                stand TEXT NOT NULL DEFAULT 'offen' CHECK(stand IN ('offen','erreicht','termin','kommt','kommt_nicht','abgeschlossen')), beginn INT NOT NULL, versuche INT NOT NULL DEFAULT 0, versuch_zeit INT NOT NULL DEFAULT 0,
                ruft_login TEXT NOT NULL DEFAULT '', ruft_name TEXT NOT NULL DEFAULT '', ruft_seit INT NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, fassung INT NOT NULL DEFAULT 1);
            CREATE UNIQUE INDEX telefonliste_person ON telefonliste(ausfall, person) WHERE stand = 'offen';
            CREATE TABLE ausfall_termine(termin INT PRIMARY KEY REFERENCES termine(id), ausfall INT NOT NULL REFERENCES ausfaelle(id), behalten INT NOT NULL DEFAULT 0, nachricht INT NOT NULL DEFAULT 0,
                zeile INT REFERENCES telefonliste(id), neu INT REFERENCES termine(id)) WITHOUT ROWID;
            CREATE INDEX ausfall_termine_ausfall ON ausfall_termine(ausfall);
            CREATE INDEX ausfall_termine_neu ON ausfall_termine(neu) WHERE neu IS NOT NULL");
    }
}
