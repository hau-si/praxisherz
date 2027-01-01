<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Offene Aufgaben von Personen, die heute fehlen (Wunsch des Nutzers 21.12.2026: Morgenübersicht „Anna fehlt – 3 Aufgaben übernehmen“). Wer heute fehlt,
 * sagt die Basis (personen()['fehlt'], ohne Grund). Gemeldet wird nur, was sonst heute niemand sieht: Aufgaben einer Funktion oder eines Arbeitsplatzes,
 * die nur Abwesende haben. Eine Übernahme gilt für diesen Tag und steht dann bei den eigenen Aufgaben.
 */
final class Uebernahme {
    /** So viele Tage bleibt eine Übernahme gespeichert. */
    /** @var list<array> Personenliste der Basis (index.php) */
    public static array $personen = [];

    /**
     * @param list<array{login:string,name:string,gruppen:list<string>,fehlt?:bool}> $personen
     * @return array<string,array{name:string,aufgaben:list<array>}> Anmeldename der abwesenden Person → ihre offenen, von niemandem gesehenen Aufgaben
     */
    public static function offen(array $personen, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $fehlende = array_values(array_filter($personen, static fn($p) => !empty($p['fehlt'])));
        if (!$fehlende) return [];
        $gesehen = [];
        foreach ($personen as $p) {
            if (!empty($p['fehlt'])) continue;
            foreach (Aufgaben::anstehend(Aufgaben::filterFuer($p['login'], $p['gruppen'], $tag), $tag) as $a) $gesehen[(int)$a['id']] = true;
        }
        $out = [];
        foreach ($fehlende as $p) {
            $teil = [];
            foreach (Aufgaben::anstehend(Aufgaben::filterFuer($p['login'], $p['gruppen'], $tag), $tag) as $a) {
                if ($a['erledigt'] || $a['gruppe'] !== 'heute' || $a['pflicht'] !== 1 || isset($gesehen[(int)$a['id']])) continue;
                $gesehen[(int)$a['id']] = true;   // gemeinsame Aufgaben zweier Abwesender nur einmal
                $teil[] = $a;
            }
            if ($teil) $out[$p['login']] = ['name' => $p['name'], 'aufgaben' => $teil];
        }
        return $out;
    }

    public static function aufraeumen(?int $jetzt = null): void {
        $vor = tk_modul()->fristen()->tag('uebernahme', null, $jetzt);
        if ($vor !== null) Speicher::pdo()->prepare('DELETE FROM uebernahme WHERE datum < ?')->execute([$vor]);
    }

    /** Für heute übernehmen; nur, was gerade wirklich offen gemeldet ist. @param list<mixed> $ids @return int wie viele */
    public static function uebernehmen(array $ids, array $wer, array $personen, ?string $tag = null): int {
        $tag ??= date('Y-m-d');
        $erlaubt = [];
        foreach (self::offen($personen, $tag) as $p) foreach ($p['aufgaben'] as $a) $erlaubt[] = (int)$a['id'];
        $p = Speicher::pdo();
        self::aufraeumen((int)strtotime($tag . ' 12:00:00'));
        $st = $p->prepare('INSERT INTO uebernahme (datum, aufgabe, login, name, zeit) VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (datum, aufgabe) DO UPDATE SET login = excluded.login, name = excluded.name, zeit = excluded.zeit');   // fehlt die übernehmende Person selbst, geht die Aufgabe weiter
        $n = 0;
        foreach (array_unique(array_map('intval', array_filter($ids, 'is_scalar'))) as $id) {
            if (!in_array($id, $erlaubt, true)) continue;
            $st->execute([$tag, $id, $wer['login'], $wer['name'], time()]);
            $n += $st->rowCount();
        }
        return $n;
    }

    /** @return list<int> Aufgaben, die diese Person für den Tag übernommen hat */
    public static function von(string $login, string $tag): array {
        $st = Speicher::pdo()->prepare('SELECT aufgabe FROM uebernahme WHERE datum = ? AND login = ?');
        $st->execute([$tag, $login]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Sprungziel der Karte dieser Person auf „Meine Aufgaben“. */
    public static function anker(string $login): string { return 'uebernehmen-' . $login; }

    /** Feld „uebernehmen“ der Hinweis-Antwort (docs/MODUL-SCHNITTSTELLE.md). @return list<array> */
    public static function melden(array $personen, string $seite): array {
        $out = [];
        foreach (self::offen($personen) as $login => $p) {
            $n = count($p['aufgaben']);
            $out[] = ['login' => (string)$login, 'text' => $n === 1 ? '1 Aufgabe' : $n . ' Aufgaben', 'zahl' => $n, 'link' => $seite . '#' . rawurlencode(self::anker((string)$login))];
        }
        return $out;
    }
}
