<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * „Kollegin fehlt“ (Entscheidung des Nutzers 21.12.2026, wie im Telefon): Aufgaben zu Dokumenten und ärztliche Vorlagen einer Person, die heute fehlt,
 * lassen sich mit einem Klick übernehmen. Wer fehlt, meldet das Modul Personal (Vertretung::abwesend, nur Anmeldenamen); der Grund steht nirgends.
 *  - Aufgaben übernimmt, wer den Posteingang oder „Zu vidieren“ sieht.
 *  - Vorlagen übernimmt nur, wer vidieren darf und diese Person heute vertritt (eingetragene Vertretung, sonst alle Ärztinnen und Ärzte).
 * Jede Übernahme steht in der Tabelle uebernahmen (nur Nummern) und lässt sich am selben Tag rückgängig machen.
 */
final class Uebernahme {
    /** So lange (Sekunden) steht die Zeile mit „Rückgängig“ in der Liste. */
    public const ANZEIGE = 900;

    /** Sprungziel der Zeile „… fehlt heute“. */
    public static function anker(string $login): string { return 'uebernehmen-' . $login; }

    /**
     * Offene Arbeit heute fehlender Personen: Anmeldename → name, Nummern der Aufgaben und Vorlagen, die $ich übernehmen darf, und die Zahl der
     * Vorlagen, die an die Vertretung gehen ($r = Rechte der angemeldeten Person).
     * @return array<string,array{name:string,aufgaben:list<int>,vorlagen:list<int>,vertretung:int}>
     */
    public static function offen(string $ich, array $r, array $personen): array {
        $weg = Vertretung::abwesend();
        unset($weg[$ich]);
        if (!$weg || (!$r['eingang'] && !$r['vidieren'])) return [];
        $namen = array_column($personen, 'name', 'login');
        $vertrete = $r['vidieren'] ? Vertretung::fuer($ich) : [];
        $wo = implode(',', array_fill(0, count($weg), '?'));
        $logins = array_map('strval', array_keys($weg));
        $out = [];
        $leer = static fn(string $l, string $name): array => ['name' => ($namen[$l] ?? '') !== '' ? (string)$namen[$l] : ($name !== '' ? $name : $l), 'aufgaben' => [], 'vorlagen' => [], 'vertretung' => 0];
        $s = Speicher::pdo()->prepare("SELECT a.id, a.fuer, a.fuer_name FROM aufgaben a JOIN dokumente d ON d.id = a.dokument WHERE a.erledigt = 0 AND d.status != 'papierkorb' AND a.fuer IN ($wo) AND (a.faellig = '' OR a.faellig <= ?) ORDER BY a.id");
        $s->execute([...$logins, date('Y-m-d')]);
        foreach ($s->fetchAll() as $a) {
            $out[$a['fuer']] ??= $leer((string)$a['fuer'], (string)$a['fuer_name']);
            $out[$a['fuer']]['aufgaben'][] = (int)$a['id'];
        }
        $s = Speicher::pdo()->prepare("SELECT id, arzt, arzt_name FROM dokumente WHERE status = 'arzt' AND arzt IN ($wo) ORDER BY id");
        $s->execute($logins);
        foreach ($s->fetchAll() as $d) {
            $out[$d['arzt']] ??= $leer((string)$d['arzt'], (string)$d['arzt_name']);
            if (in_array((string)$d['arzt'], $vertrete, true)) $out[$d['arzt']]['vorlagen'][] = (int)$d['id'];
            else $out[$d['arzt']]['vertretung']++;
        }
        return $out;
    }

    /** „2 Aufgaben und 1 Vorlage“ ('' = nichts). */
    public static function zahl(int $aufgaben, int $vorlagen, string $sache = 'Aufgabe'): string {
        return implode(' und ', array_filter([$aufgaben ? $aufgaben . ' ' . $sache . ($aufgaben === 1 ? '' : 'n') : '', $vorlagen ? $vorlagen . ($vorlagen === 1 ? ' Vorlage' : ' Vorlagen') : '']));
    }

    /** Feld „uebernehmen“ der Hinweis-Antwort (docs/MODUL-SCHNITTSTELLE.md): nur Zahl und Anmeldename. @return list<array> */
    public static function melden(string $ich, array $r, array $personen, string $base): array {
        $out = [];
        foreach (self::offen($ich, $r, $personen) as $login => $p) {
            $n = count($p['aufgaben']) + count($p['vorlagen']);
            if ($n) $out[] = ['login' => (string)$login, 'text' => self::zahl(count($p['aufgaben']), count($p['vorlagen']), 'Dokument-Aufgabe'), 'zahl' => $n,
                'link' => $base . ($r['eingang'] ? '/' : '/vidieren') . '#' . rawurlencode(self::anker((string)$login))];
        }
        return $out;
    }

    /** Alles übernehmen, was $wer von $von übernehmen darf. Liefert die Zahl. */
    public static function uebernehmen(string $von, array $wer, array $r, array $personen): int {
        $name = mb_substr((string)$wer['name'], 0, 80);
        return self::gesperrt(static function (\PDO $pdo) use ($von, $wer, $r, $personen, $name): int {
            $p = self::offen($wer['login'], $r, $personen)[$von] ?? null;
            if (!$p || (!$p['aufgaben'] && !$p['vorlagen'])) throw new \InvalidArgumentException('Hier gibt es nichts mehr zu übernehmen.');
            foreach ($p['aufgaben'] as $id) {
                $pdo->prepare('UPDATE aufgaben SET fuer = ?, fuer_name = ? WHERE id = ?')->execute([$wer['login'], $name, $id]);
                self::vermerk($pdo, $id, $name, 'Aufgabe von ' . $p['name'] . ' übernommen');
            }
            foreach ($p['vorlagen'] as $id) {
                Dokumente::setzen($id, ['arzt' => $wer['login'], 'arzt_name' => $name]);
                Dokumente::vermerken($id, $name, 'Vorlage von ' . $p['name'] . ' übernommen');
            }
            $pdo->prepare('INSERT INTO uebernahmen (wer, von, von_name, zeit, aufgaben, vorlagen) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$wer['login'], $von, $p['name'], time(), implode(',', $p['aufgaben']), implode(',', $p['vorlagen'])]);
            $pdo->prepare('DELETE FROM uebernahmen WHERE zeit < ?')->execute([time() - 2 * 86400]);
            return count($p['aufgaben']) + count($p['vorlagen']);
        });
    }

    /** Eigene Übernahmen der letzten Minuten, für die Zeile mit „Rückgängig“. @return list<array{id:int,name:string,text:string}> */
    public static function letzte(string $ich, ?int $jetzt = null): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM uebernahmen WHERE wer = ? AND zeit >= ? ORDER BY id DESC');
        $s->execute([$ich, ($jetzt ?? time()) - self::ANZEIGE]);
        return array_map(static fn(array $u): array => ['id' => (int)$u['id'], 'name' => (string)$u['von_name'], 'text' => self::zahl(count(self::nummern($u['aufgaben'])), count(self::nummern($u['vorlagen'])))], $s->fetchAll());
    }

    /** Übernahme zurücknehmen: nur die eigene, nur heute, nur was noch offen bei einem selbst liegt. */
    public static function zurueck(int $id, array $wer): int {
        return self::gesperrt(static function (\PDO $pdo) use ($id, $wer): int {
            $s = $pdo->prepare('SELECT * FROM uebernahmen WHERE id = ? AND wer = ?');
            $s->execute([$id, $wer['login']]);
            $u = $s->fetch();
            if (!$u || date('Y-m-d', (int)$u['zeit']) !== date('Y-m-d')) throw new \InvalidArgumentException('Das lässt sich nicht mehr rückgängig machen.');
            $n = 0;
            foreach (self::nummern($u['aufgaben']) as $a) {
                $st = $pdo->prepare('UPDATE aufgaben SET fuer = ?, fuer_name = ? WHERE id = ? AND fuer = ? AND erledigt = 0');
                $st->execute([$u['von'], $u['von_name'], $a, $wer['login']]);
                if ($st->rowCount()) { $n++; self::vermerk($pdo, $a, (string)$wer['name'], 'Aufgabe wieder bei ' . $u['von_name']); }
            }
            foreach (self::nummern($u['vorlagen']) as $v) {
                $d = Dokumente::eins($v);
                if (!$d || $d['status'] !== 'arzt' || $d['arzt'] !== $wer['login']) continue;
                Dokumente::setzen($v, ['arzt' => (string)$u['von'], 'arzt_name' => (string)$u['von_name']]);
                Dokumente::vermerken($v, (string)$wer['name'], 'Vorlage wieder bei ' . $u['von_name']);
                $n++;
            }
            $pdo->prepare('DELETE FROM uebernahmen WHERE id = ?')->execute([$id]);
            return $n;
        });
    }

    /** @return list<int> */
    private static function nummern(string $liste): array { return array_map('intval', array_filter(explode(',', $liste), 'ctype_digit')); }

    private static function vermerk(\PDO $pdo, int $aufgabe, string $wer, string $text): void {
        $s = $pdo->prepare('SELECT dokument FROM aufgaben WHERE id = ?');
        $s->execute([$aufgabe]);
        $dok = (int)$s->fetchColumn();
        $pdo->prepare('UPDATE dokumente SET geaendert = ? WHERE id = ?')->execute([time(), $dok]);
        Dokumente::vermerken($dok, $wer, $text);
    }

    /** Mit Schreibsperre von Anfang an: Klicken zwei gleichzeitig, bekommt es nur eine Person. */
    private static function gesperrt(callable $f): int {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $n = $f($pdo);
            $pdo->exec('COMMIT');
            return $n;
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }
}
