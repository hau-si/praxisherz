<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 12: Terminarten einzeln im Telefonmenü, Erstvorstellung, Fragebogen je Terminart, Erst- und Zweitbesuch. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse.
 * Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungTerminarten {
    public static function tun(\PDO $pdo): void {
        // telefon_name = so heißt die Terminart in der Ansage, '' = name. telefon_tage = so weit voraus, telefon_min = bis so viele Minuten vorher ist sie am Telefon buchbar; der Akuttermin hat dafür
        // eigene Regeln (MenueAngebot). terminarten.telefon galt bisher nur beim Akuttermin: Ein wirkungsloser Wert bei einer anderen Art darf jetzt keine Termine freigeben.
        // neu = für neue Patienten (Erstvorstellung). terminarten.bogen gab es schon leer; bogen_titel = Titel beim Zuordnen, bogen_auto = nach der Buchung von selbst schicken.
        // besuch, zweit_ab, zweit_wen: Erst- und Zweitbesuch im Quartal (Klasse Besuch).
        // bogen_faellig = Termine, deren Fragebogen noch von selbst hinaus soll: zeit = frühestens, grund = warum es noch nicht ging ('' = kommt dran). Ersetzt die gleichnamige Einstellung.
        // bogen_faellig.wieder = er war schon verschickt und wurde mit der Absage zurückgezogen: geht noch einmal hinaus, auch ohne „von selbst“.
        // termine.bogen_wieder = was bei der Absage vorgemerkt oder unterwegs war (Quelle, mit „+“ schon verschickt), '' = nichts. Nur das kommt zurück, wenn der Termin wieder gilt.
        // terminboegen.melden = was das Modul Fragebogen noch erfahren muss (zurueck, patient), ab melden_ab.
        // terminboegen.geloest = der Termin gehört inzwischen einem anderen Patienten: nicht mehr zeigen, Antworten nicht mehr annehmen.
        $pdo->exec("ALTER TABLE terminarten ADD COLUMN telefon_name TEXT NOT NULL DEFAULT '';
            ALTER TABLE terminarten ADD COLUMN telefon_tage INT NOT NULL DEFAULT 14;
            ALTER TABLE terminarten ADD COLUMN telefon_min INT NOT NULL DEFAULT 1440;
            UPDATE terminarten SET telefon = 0 WHERE kennung <> COALESCE((SELECT wert FROM einstellungen WHERE name = 'online_art'), '');
            ALTER TABLE terminarten ADD COLUMN neu INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN bogen_titel TEXT NOT NULL DEFAULT '';
            ALTER TABLE terminarten ADD COLUMN bogen_auto INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN besuch TEXT NOT NULL DEFAULT '' CHECK(besuch IN ('','erst','zweit'));
            ALTER TABLE terminarten ADD COLUMN zweit_ab INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN zweit_wen TEXT NOT NULL DEFAULT '' CHECK(zweit_wen IN ('','gesetzlich','privat'));
            UPDATE terminarten SET bogen = NULL;
            CREATE TABLE bogen_faellig(termin INTEGER PRIMARY KEY REFERENCES termine(id), quelle TEXT NOT NULL CHECK(quelle IN ('online','telefon','team')), zeit INT NOT NULL, grund TEXT NOT NULL DEFAULT '', wieder INT NOT NULL DEFAULT 0);
            ALTER TABLE termine ADD COLUMN bogen_wieder TEXT NOT NULL DEFAULT '';
            ALTER TABLE terminboegen ADD COLUMN neutral INT NOT NULL DEFAULT 0;
            ALTER TABLE terminboegen ADD COLUMN melden TEXT NOT NULL DEFAULT '' CHECK(melden IN ('','zurueck','patient'));
            ALTER TABLE terminboegen ADD COLUMN melden_ab INT NOT NULL DEFAULT 0;
            ALTER TABLE terminboegen ADD COLUMN geloest INT NOT NULL DEFAULT 0;
            INSERT INTO bogen_faellig(termin, quelle, zeit) SELECT id, 'online', 0 FROM termine WHERE instr(',' || COALESCE((SELECT wert FROM einstellungen WHERE name = 'bogen_faellig'), '') || ',', ',' || id || ',') > 0;
            DELETE FROM einstellungen WHERE name = 'bogen_faellig'");
    }
}
