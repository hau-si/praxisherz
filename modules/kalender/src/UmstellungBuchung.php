<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 8: weitere Terminarten online, Terminlinks, mehrere Termine, Telefontermine. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die
 * nächste Fassung mit eigener Klasse. Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungBuchung {
    public static function tun(\PDO $pdo): void {
        // terminarten.anruf = die Praxis ruft an (Anruf). online_weg = wer online buchen kann, zählt nur mit online = 1: alle | link (nur mit Terminlink). online_name = Name auf der Homepage, '' = Name der
        // Terminart (OnlineArten). frage = eine Frage vor dem Buchen, frage_richtig = Antwort, mit der es weitergeht, frage_hinweis = Satz bei der anderen (Frage).
        // termine.versuche, versuch_zeit = Telefontermin nicht erreicht: wie oft, zuletzt wann. verbund.art = folge (zweiter Termin danach) | reihe (mehrere auf einmal, Mehrere); sms, absage = Nummer der einen Nachricht für alle.
        // terminlinks = „Patient wählt selbst“ (Terminlink); daten verschlüsselt, der Code steht nur als Prüfwert da. Je Anliegen und je Patient mit Terminart höchstens ein wartender oder offener.
        // rueck.link = „Rückgängig“ gilt diesem Terminlink. nachrichten.weg = SMS oder E-Mail, takt = wer die Zeile verschickt (Nachricht::online oder Absage), link = Terminlink darin; je 0 oder die Vorgabe = wie bisher.
        $pdo->exec("ALTER TABLE terminarten ADD COLUMN anruf INT NOT NULL DEFAULT 0;
            ALTER TABLE terminarten ADD COLUMN online_weg TEXT NOT NULL DEFAULT 'alle' CHECK(online_weg IN ('alle','link'));
            ALTER TABLE terminarten ADD COLUMN online_name TEXT NOT NULL DEFAULT '';
            ALTER TABLE terminarten ADD COLUMN frage TEXT NOT NULL DEFAULT '';
            ALTER TABLE terminarten ADD COLUMN frage_richtig TEXT NOT NULL DEFAULT 'ja' CHECK(frage_richtig IN ('ja','nein'));
            ALTER TABLE terminarten ADD COLUMN frage_hinweis TEXT NOT NULL DEFAULT '';
            ALTER TABLE termine ADD COLUMN versuche INT NOT NULL DEFAULT 0;
            ALTER TABLE termine ADD COLUMN versuch_zeit INT NOT NULL DEFAULT 0;
            ALTER TABLE verbund ADD COLUMN art TEXT NOT NULL DEFAULT 'folge' CHECK(art IN ('folge','reihe'));
            ALTER TABLE verbund ADD COLUMN sms INT NOT NULL DEFAULT 0;
            ALTER TABLE verbund ADD COLUMN absage INT NOT NULL DEFAULT 0;
            CREATE INDEX termine_verbund ON termine(verbund) WHERE verbund IS NOT NULL;
            CREATE TABLE terminlinks(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, code_hash TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung),
                person INT NOT NULL REFERENCES personen(id), daten TEXT NOT NULL, quelle TEXT NOT NULL CHECK(quelle IN ('team','anliegen','recall','absage')), vorgang TEXT NOT NULL DEFAULT '', fuer TEXT NOT NULL DEFAULT '',
                ab TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('wartet','offen','gebucht','abgelaufen','fehler','zurueck','ersetzt','erledigt')), folge INT NOT NULL DEFAULT 0,
                job TEXT NOT NULL DEFAULT '', sms TEXT NOT NULL DEFAULT 'wartet' CHECK(sms IN ('wartet','gesendet','fehler')), meldung TEXT NOT NULL DEFAULT '', termin INT, fassung INT NOT NULL DEFAULT 1,
                gemeldet INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, geaendert INT NOT NULL);
            CREATE UNIQUE INDEX terminlinks_vorgang ON terminlinks(vorgang) WHERE vorgang <> '' AND stand IN ('wartet','offen');
            CREATE UNIQUE INDEX terminlinks_person ON terminlinks(person, terminart) WHERE stand IN ('wartet','offen');
            ALTER TABLE rueck ADD COLUMN link INT NOT NULL DEFAULT 0;
            ALTER TABLE nachrichten ADD COLUMN weg TEXT NOT NULL DEFAULT 'sms' CHECK(weg IN ('sms','mail'));
            ALTER TABLE nachrichten ADD COLUMN takt TEXT NOT NULL DEFAULT 'online' CHECK(takt IN ('online','absage'));
            ALTER TABLE nachrichten ADD COLUMN link INT NOT NULL DEFAULT 0");
    }
}
