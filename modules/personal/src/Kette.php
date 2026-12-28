<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Prüfsummenkette für die Zeiterfassung: Jede Zeile des Änderungsprotokolls (zeit_aenderungen) und jede Rohbuchung (zeit_roh) trägt den
 * SHA-256-Wert aus dem Wert der Zeile davor und dem eigenen Inhalt. Wird eine Zeile nachträglich geändert oder mittendrin entfernt, passt
 * die Kette ab dort nicht mehr. Der letzte Wert („Kopf“) steht täglich im Systemprotokoll des Servers (Haken „erinnern“) – damit fällt auch
 * auf, wenn die jüngsten Zeilen fehlen. Ein Schutz gegen jemanden mit root-Rechten ist das nicht.
 * Nach Ablauf der Aufbewahrungsfrist werden nur die ältesten Zeilen entfernt; der Wert der letzten entfernten Zeile bleibt als Anker.
 */
final class Kette {
    /** Tabelle → [Felder in fester Reihenfolge, Spalte mit dem Zeitpunkt des Eintrags] */
    public const TABELLEN = [
        'zeit_aenderungen' => [['eintrag', 'mitarbeiter', 'tag', 'wann', 'login', 'name', 'art', 'grund', 'vorher', 'nachher'], 'wann'],
        'zeit_roh' => [['mitarbeiter', 'eintrag', 'art', 'zeit', 'quelle', 'herkunft', 'wann'], 'zeit'],
    ];

    private static function felder(string $t): array { return self::TABELLEN[$t][0] ?? throw new \InvalidArgumentException('Unbekannte Tabelle.'); }

    public static function wert(string $vor, array $zeile, array $felder): string {
        $teile = [];
        foreach ($felder as $f) $teile[] = (string)($zeile[$f] ?? '');
        return hash('sha256', $vor . "\n" . json_encode($teile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function anker(string $t): string { return Speicher::einstellung('kette_anker_' . $t); }

    /** Zeilen ohne Wert (aus der Zeit vor der Kette oder aus der Übernahme) der Reihe nach einreihen. */
    public static function nachziehen(string $t): void {
        $felder = self::felder($t);
        $p = Speicher::pdo();
        if (!(int)$p->query("SELECT COUNT(*) FROM $t WHERE kette = ''")->fetchColumn()) return;
        $eigene = !$p->inTransaction();
        if ($eigene) $p->beginTransaction();
        $vor = self::anker($t);
        $st = $p->prepare("UPDATE $t SET kette = ? WHERE id = ?");
        foreach ($p->query("SELECT * FROM $t ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC) as $z) {
            if ($z['kette'] === '') { $z['kette'] = self::wert($vor, $z, $felder); $st->execute([$z['kette'], (int)$z['id']]); }
            $vor = (string)$z['kette'];
        }
        if ($eigene) $p->commit();
    }

    /** Zeile anhängen (in der Transaktion des Aufrufers oder einer eigenen); liefert die Nummer. */
    public static function anhaengen(string $t, array $zeile): int {
        $felder = self::felder($t);
        $p = Speicher::pdo();
        $eigene = !$p->inTransaction();
        if ($eigene) $p->beginTransaction();
        try {
            self::nachziehen($t);
            $vor = (string)($p->query("SELECT kette FROM $t ORDER BY id DESC LIMIT 1")->fetchColumn() ?: self::anker($t));
            $werte = [];
            foreach ($felder as $f) $werte[] = $zeile[$f] ?? '';
            $p->prepare("INSERT INTO $t (" . implode(', ', $felder) . ', kette) VALUES (' . implode(', ', array_fill(0, count($felder), '?')) . ', ?)')->execute([...$werte, self::wert($vor, $zeile, $felder)]);
            $id = (int)$p->lastInsertId();
            if ($eigene) $p->commit();
            return $id;
        } catch (\Throwable $x) {
            if ($eigene) $p->rollBack();
            throw $x;
        }
    }

    /** Kette prüfen. @return array{ok:bool,zahl:int,kopf:string,fehler:int} fehler = Nummer der ersten Zeile, die nicht passt (0 = keine) */
    public static function pruefen(string $t): array {
        $felder = self::felder($t);
        self::nachziehen($t);
        $vor = self::anker($t);
        $n = 0;
        foreach (Speicher::pdo()->query("SELECT * FROM $t ORDER BY id") as $z) {
            $n++;
            if (!hash_equals(self::wert($vor, $z, $felder), (string)$z['kette'])) return ['ok' => false, 'zahl' => $n, 'kopf' => '', 'fehler' => (int)$z['id']];
            $vor = (string)$z['kette'];
        }
        return ['ok' => true, 'zahl' => $n, 'kopf' => $vor, 'fehler' => 0];
    }

    /** Älteste Zeilen vor $grenze (Unix-Zeit) entfernen – immer nur vom Anfang her, damit der Rest prüfbar bleibt. @return int entfernte Zeilen */
    public static function kuerzen(string $t, int $grenze): int {
        self::felder($t);
        $spalte = self::TABELLEN[$t][1];
        self::nachziehen($t);
        $p = Speicher::pdo();
        $weg = [];
        $anker = '';
        foreach ($p->query("SELECT id, $spalte AS z, kette FROM $t ORDER BY id") as $z) {
            if ((int)$z['z'] >= $grenze) break;
            $weg[] = (int)$z['id'];
            $anker = (string)$z['kette'];
        }
        if (!$weg) return 0;
        $p->prepare("DELETE FROM $t WHERE id <= ?")->execute([end($weg)]);
        Speicher::einstellen('kette_anker_' . $t, $anker);
        return count($weg);
    }

    /** Beide Ketten für die Anzeige und das Systemprotokoll. @return array<string,array{ok:bool,zahl:int,kopf:string,fehler:int}> */
    public static function stand(): array {
        $o = [];
        foreach (array_keys(self::TABELLEN) as $t) $o[$t] = self::pruefen($t);
        return $o;
    }
}
