<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Datenbank-Fassung 16: Angaben der Buchung in die Patientenakte (Klasse Akte). Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse. */
final class UmstellungAkte {
    public static function tun(\PDO $pdo): void {
        // akte: höchstens eine Zeile je Termin, entsteht erst mit dem Klick. marke = PraxisherzMarke (was hinausging); inhalt = Prüfwert von Patient und Angaben, die zuletzt übergeben wurden, nie der Text.
        // gdt = Kennung der Datei am PC, gdt_stand '' = noch keine Quittung, sonst ok oder fehler.
        $pdo->exec("CREATE TABLE akte(termin INT PRIMARY KEY REFERENCES termine(id), marke TEXT NOT NULL DEFAULT '', inhalt TEXT NOT NULL DEFAULT '', zeit INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '',
                gdt TEXT NOT NULL DEFAULT '', gdt_stand TEXT NOT NULL DEFAULT '', gdt_text TEXT NOT NULL DEFAULT '') WITHOUT ROWID");
    }
}
