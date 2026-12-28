<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Datenbank-Fassung 7: andere Terminzeiten. Einmal veröffentlicht wird diese Umstellung nie mehr geändert; Neues kommt in die nächste Fassung mit eigener Klasse.
 * Läuft in der Transaktion von Speicher::migrieren().
 */
final class UmstellungZeiten {
    public static function tun(\PDO $pdo): void {
        // zeitplaene = je Terminart eine Zeile „Jede Woche“ (normal, ab = erster Tag oder leer) und die Ausnahmen davon; welche gilt, sagt nur Zeitplan. fenster.plan = Zeile, zu der ein Zeitraum gehört.
        // praxisurlaube = Praxisurlaub aus Öffnungszeiten, gemerkt, weil das Paket der Basis Beendetes weglässt; nach = erster Praxistag danach, fest, sobald er erreicht ist.
        // t2med_gesperrt = welche Zeiten jemand als „in T2med gesperrt“ bestätigt hat, je Zeile und je Eintreten (ab = erster Tag; '' = jede Woche).
        // tage.besetzung_wer = wer „Unterbesetzt“ von Hand eingestellt hat (tage.wer gehört zur Tagessperre).
        // reserve_fuer, reserve_tage, max_tag, max_woche, termine.reserve, zeitsperren.ressource: für Höchstzahl (Obergrenze), freie Zeiten abgeben (Abgeben), Personen und Geräte (Ressourcen).
        $pdo->exec("CREATE TABLE zeitplaene(id INTEGER PRIMARY KEY AUTOINCREMENT, terminart TEXT NOT NULL REFERENCES terminarten(kennung),
                regel TEXT NOT NULL CHECK(regel IN ('normal','tag','nach_urlaub','vor_urlaub','quartal_anfang','quartal_ende')),
                ab TEXT NOT NULL DEFAULT '', wochen INT NOT NULL DEFAULT 0 CHECK(wochen BETWEEN 0 AND 4), je_person INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL DEFAULT 0,
                CHECK((regel IN ('normal','tag')) = (wochen = 0)), CHECK(regel <> 'tag' OR ab <> ''), CHECK(regel IN ('normal','tag') OR ab = ''));
            CREATE UNIQUE INDEX zeitplaene_eins ON zeitplaene(terminart, regel, ab);
            ALTER TABLE fenster ADD COLUMN plan INT NOT NULL DEFAULT 0;
            CREATE INDEX fenster_plan ON fenster(plan, wochentag);
            CREATE TABLE praxisurlaube(ereignis TEXT PRIMARY KEY, von TEXT NOT NULL, bis TEXT NOT NULL, nach TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
            CREATE TABLE t2med_gesperrt(plan INT NOT NULL, ab TEXT NOT NULL DEFAULT '', zeiten TEXT NOT NULL, name TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, PRIMARY KEY(plan, ab)) WITHOUT ROWID;
            CREATE TABLE reserve_fuer(terminart TEXT NOT NULL, an TEXT NOT NULL, PRIMARY KEY(terminart, an)) WITHOUT ROWID;
            ALTER TABLE terminarten ADD COLUMN max_tag INT;
            ALTER TABLE terminarten ADD COLUMN max_woche INT;
            ALTER TABLE terminarten ADD COLUMN reserve_tage INT;
            ALTER TABLE termine ADD COLUMN reserve INT NOT NULL DEFAULT 0;
            ALTER TABLE tage ADD COLUMN besetzung_wer TEXT NOT NULL DEFAULT '';
            ALTER TABLE zeitsperren ADD COLUMN ressource INT NOT NULL DEFAULT 0;
            INSERT INTO zeitplaene(terminart, regel) SELECT kennung, 'normal' FROM terminarten ORDER BY rowid;
            UPDATE fenster SET ressource = 0, plan = COALESCE((SELECT p.id FROM fenster_arten a JOIN zeitplaene p ON p.terminart = a.terminart WHERE a.fenster = fenster.id), 0)");
        // Bisher zwei Merker: online_haken.<Terminart> und t2med_sperren (geändert, noch nicht abgehakt). War nichts offen, gelten auch die übrigen Terminarten als bestätigt, ohne Namen.
        $wert = $pdo->prepare('SELECT wert FROM einstellungen WHERE name = ?');
        $neu = $pdo->prepare("INSERT INTO t2med_gesperrt(plan, ab, zeiten, name, zeit) VALUES(?, '', ?, ?, ?)");
        $wert->execute(['t2med_sperren']); $offen = (string)$wert->fetchColumn() !== '';
        $tage = ['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'];
        foreach ($pdo->query('SELECT id, terminart FROM zeitplaene ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $wert->execute(['online_haken.' . $p['terminart']]);
            $h = json_decode((string)$wert->fetchColumn(), true);
            if (is_array($h) && is_array($h['zeiten'] ?? null)) { $neu->execute([$p['id'], json_encode((object)array_filter($h['zeiten'])), (string)($h['name'] ?? ''), (int)($h['zeit'] ?? 0)]); continue; }
            $zeiten = [];
            foreach ($pdo->query('SELECT wochentag, von, bis FROM fenster WHERE plan = ' . (int)$p['id'] . ' ORDER BY wochentag, von')->fetchAll(\PDO::FETCH_ASSOC) as $f) $zeiten[$tage[(int)$f['wochentag'] - 1]][] = [(int)$f['von'], (int)$f['bis']];
            if (!$offen && $zeiten) $neu->execute([$p['id'], json_encode((object)$zeiten), '', Zeit::jetzt()]);
        }
        $pdo->exec("DELETE FROM einstellungen WHERE name = 't2med_sperren' OR name LIKE 'online_haken.%'");
    }
}
