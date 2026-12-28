<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Datenbank-Fassung 15: Blutabnahme mit Zusatzwerten (Klassen Blutabnahme und Laborwunsch). Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse. */
final class UmstellungLabor {
    public static function tun(\PDO $pdo): void {
        // terminarten.labor = bei dieser Terminart wird Blut abgenommen; allein das zählt, nie der Name.
        // laborwuensche: höchstens einer je Termin. kennung bleibt auch beim Verlegen, damit nennt ihn die Kasse. daten = Grund, Versicherung, Pakete, anderer Wert, verschlüsselt (Zweck „labor“). quelle = wer ihn genannt hat.
        // vertrag '' = nichts unterschrieben; danach ändert eine neue Antwort des Patienten nichts mehr. zahlung und abgenommen: Schritte am Termintag. ohne = bewusst ohne die Zusatzwerte abgenommen, dann gibt es dafür weder Vertrag noch Zahlung.
        $pdo->exec("ALTER TABLE terminarten ADD COLUMN labor INT NOT NULL DEFAULT 0;
            CREATE TABLE laborwuensche(termin INT PRIMARY KEY REFERENCES termine(id), kennung TEXT NOT NULL UNIQUE, fassung INT NOT NULL DEFAULT 1, daten TEXT NOT NULL, quelle TEXT NOT NULL CHECK(quelle IN ('patient','team')),
                gesehen INT NOT NULL DEFAULT 0, vertrag TEXT NOT NULL DEFAULT '', zahlung TEXT NOT NULL DEFAULT '', abgenommen INT NOT NULL DEFAULT 0, abgenommen_von TEXT NOT NULL DEFAULT '', ohne INT NOT NULL DEFAULT 0, geaendert INT NOT NULL) WITHOUT ROWID");
    }
}
