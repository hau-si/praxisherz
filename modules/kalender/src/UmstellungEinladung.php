<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 13: Einladung zum Kontrolltermin mit Fragebogen, Voruntersuchung davor, Terminlink bis zu einem festen Tag. Einmal veröffentlicht wird diese Umstellung nie mehr geändert;
 * Neues kommt in die nächste Fassung mit eigener Klasse. Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungEinladung {
    public static function tun(\PDO $pdo): void {
        // einladungen = Vorgaben aus dem Modul Auswertung (Klasse Einladung), je Patient und Quartal höchstens eine; quartal = erster Tag des Quartals, in dem bis liegt. person = Prüfwert aus Nummer und Geburtsdatum; daten und antwort verschlüsselt.
        // boegen = Nummern der Fragebögen, vor_… = Terminart, die vorher kommt, und Abstand in Tagen, von/bis = in diesen Tagen soll der Termin liegen. Warum jemand eingeladen ist, steht nirgends.
        // auftrag, stand, bogen_zeit, antwort, achtung = Fragebogen, der am Link hängt; mit = er stand in der Nachricht, mit_link = Kennung dieser Anforderung (kommt die Nachricht nicht an, zählt er nicht); am = er ist mit der Buchung an den Termin umgezogen (terminboegen).
        // link = Kennung der Anforderung aus dem Recall. ohne = Voruntersuchung nicht nötig. weg = Zeile unter „Bitte klären“ weggeräumt.
        // verbund.haupt = verbund_nr des Termins, auf den es ankommt (sein Vorgänger entfällt mit ihm), 0 = keiner. terminlinks.ende = letzter wählbarer Tag, '' = ohne Ende.
        $pdo->exec("CREATE TABLE einladungen(kennung TEXT PRIMARY KEY, person TEXT NOT NULL, quartal TEXT NOT NULL, daten TEXT NOT NULL, art TEXT NOT NULL DEFAULT '', boegen TEXT NOT NULL DEFAULT '[]', vor_art TEXT NOT NULL DEFAULT '',
                vor_von INT NOT NULL DEFAULT 0, vor_bis INT NOT NULL DEFAULT 0, von TEXT NOT NULL, bis TEXT NOT NULL, zeit INT NOT NULL, link TEXT NOT NULL DEFAULT '', auftrag TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL DEFAULT '',
                bogen_zeit INT NOT NULL DEFAULT 0, antwort TEXT NOT NULL DEFAULT '', achtung INT NOT NULL DEFAULT 0, mit INT NOT NULL DEFAULT 0, mit_link TEXT NOT NULL DEFAULT '', am INT NOT NULL DEFAULT 0, termin INT, ohne INT NOT NULL DEFAULT 0, weg INT NOT NULL DEFAULT 0, UNIQUE(person, quartal)) WITHOUT ROWID;
            CREATE INDEX einladungen_termin ON einladungen(termin) WHERE termin IS NOT NULL;
            ALTER TABLE verbund ADD COLUMN haupt INT NOT NULL DEFAULT 0;
            ALTER TABLE terminlinks ADD COLUMN ende TEXT NOT NULL DEFAULT ''");
    }
}
