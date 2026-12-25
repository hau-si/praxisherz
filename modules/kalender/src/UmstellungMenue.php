<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 10: Akuttermin im Telefonmenü buchen. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse.
 * Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungMenue {
    public static function tun(\PDO $pdo): void {
        // menue = jede Zeit, die ein Anrufer am Telefonmenü angeboten bekam: gehalten (belegt Kästchen und Nummer bis „bis“) → frei oder gebucht. anruf = Zufallszahl je Anruf, wahl = Taste,
        // nummer = Prüfwert der Rufnummer, nie die Nummer selbst; vorgang = Anliegen im Telefon, patient = Fassung der zuletzt übernommenen Zuordnung (Millisekunden).
        // menue_auftraege = schon beantwortete Aufträge: Derselbe Auftrag bekommt dieselbe Antwort und bucht nie zweimal. Schlüssel kann auch der Anruf sein: „zu“ = aufgelegt.
        // termine.menue = vom Anrufer selbst gebucht, die Nummer ist ungeprüft (Termine::selbstGebucht); die Spalte zieht beim Verlegen mit.
        $pdo->exec("CREATE TABLE menue(nr INTEGER PRIMARY KEY AUTOINCREMENT, anruf TEXT NOT NULL, wahl INT NOT NULL, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL,
                beginn INT NOT NULL, ende INT NOT NULL, bis INT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('gehalten','frei','gebucht')), zellen TEXT NOT NULL,
                fenster INT NOT NULL DEFAULT 0, kontingent INT NOT NULL DEFAULT 0, nummer TEXT NOT NULL, termin INT REFERENCES termine(id), zeit INT NOT NULL,
                vorgang TEXT, patient INT NOT NULL DEFAULT 0);
            CREATE UNIQUE INDEX menue_wahl ON menue(anruf, wahl);
            CREATE UNIQUE INDEX menue_gebucht ON menue(anruf) WHERE stand = 'gebucht';
            CREATE UNIQUE INDEX menue_termin ON menue(termin) WHERE termin IS NOT NULL;
            CREATE UNIQUE INDEX menue_vorgang ON menue(vorgang) WHERE vorgang IS NOT NULL;
            CREATE INDEX menue_nummer ON menue(nummer, zeit);
            CREATE INDEX menue_gehalten ON menue(tag) WHERE stand = 'gehalten';
            CREATE TABLE menue_auftraege(auftrag TEXT PRIMARY KEY, zeit INT NOT NULL, antwort TEXT NOT NULL) WITHOUT ROWID;
            ALTER TABLE termine ADD COLUMN menue INT NOT NULL DEFAULT 0");
    }
}
