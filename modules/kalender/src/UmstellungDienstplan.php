<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 14: Arbeitsplätze aus dem Dienstplan, über einen Grund unter „Termine klären“ entscheiden, besondere Wochen mit einzelnen Tagen. Einmal veröffentlicht wird diese Umstellung nie mehr geändert;
 * Neues kommt in die nächste Fassung mit eigener Klasse. Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungDienstplan {
    public static function tun(\PDO $pdo): void {
        // ressourcen.bereich = Nummer des Bereichs in der Basis (Einrichtung → Arbeitsplätze); > 0 = Arbeitsplatz, art 'raum'. spuren = Plätze dort. Je Bereich höchstens einer.
        // zeitplaene.tage = so viele Praxistage statt ganzer Wochen, 0 = Wochen. nachrichten.klaerung = gehört zu einer Absage aus „Termine klären“. telefonliste.sagen = beim Anruf ist die Absage noch mitzuteilen.
        // klaeren_lassen = „So lassen“: über diesen Grund ist entschieden, solange er nicht schwerer wird (grad 1 = teilweise, 2 = ganz). wer = Name im Team.
        $pdo->exec("ALTER TABLE ressourcen ADD COLUMN bereich INT NOT NULL DEFAULT 0;
            CREATE UNIQUE INDEX ressourcen_bereich ON ressourcen(bereich) WHERE bereich > 0;
            ALTER TABLE zeitplaene ADD COLUMN tage INT NOT NULL DEFAULT 0 CHECK(tage BETWEEN 0 AND 20);
            ALTER TABLE nachrichten ADD COLUMN klaerung INT NOT NULL DEFAULT 0;
            ALTER TABLE telefonliste ADD COLUMN sagen INT NOT NULL DEFAULT 0;
            CREATE TABLE klaeren_lassen(termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('zu','zeiten','weg','platz')), grad INT NOT NULL, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL,
                PRIMARY KEY(termin, art)) WITHOUT ROWID");
    }
}
