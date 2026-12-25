<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 6: Erinnerungen, Zeitpunkt der Vereinbarung, feste Nummer je Terminart. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung
 * mit eigener Klasse. Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungErinnerung {
    public static function tun(\PDO $pdo): void {
        // erinnerungen: je Termin und Stufe (Tage vorher) höchstens eine Nachricht. termine.vereinbart = wann der Termin vergeben, verlegt oder zurückgeholt wurde.
        // terminarten.nr = Nummer nach außen (Link in der SMS, Homepage), wird nie ein zweites Mal vergeben; terminart_nr merkt sich die höchste (Terminarten::nummer).
        // verschieben = Patienten dürfen selbst verschieben; vorbereitung_link = Vorbereitung auch hinter dem Link zeigen.
        $pdo->exec("CREATE TABLE erinnerungen(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT NOT NULL REFERENCES termine(id), stufe INT NOT NULL,
                weg TEXT NOT NULL CHECK(weg IN ('sms','mail')), stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler')),
                job TEXT NOT NULL DEFAULT '', meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, UNIQUE(termin, stufe));
            CREATE INDEX erinnerungen_stand ON erinnerungen(stand, zeit);
            ALTER TABLE termine ADD COLUMN vereinbart INT NOT NULL DEFAULT 0;
            UPDATE termine SET vereinbart = COALESCE((SELECT MIN(zeit) FROM verlauf WHERE verlauf.termin = termine.id), 0);
            ALTER TABLE terminarten ADD COLUMN nr INT NOT NULL DEFAULT 0;
            UPDATE terminarten SET nr = (SELECT COUNT(*) FROM terminarten b WHERE b.rowid <= terminarten.rowid);
            CREATE UNIQUE INDEX terminarten_nr ON terminarten(nr);
            INSERT OR REPLACE INTO einstellungen(name, wert) SELECT 'terminart_nr', MAX(nr) FROM terminarten;
            ALTER TABLE terminarten ADD COLUMN verschieben INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN vorbereitung_link INT NOT NULL DEFAULT 0");
    }
}
