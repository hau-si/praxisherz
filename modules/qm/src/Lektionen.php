<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Interne Fortbildung: Lektionen der Praxis mit Text, Dokument aus dem Handbuch, Anhängen und Wissenscheck. Theorie weist die Person selbst nach (Wissenscheck bestanden oder
 * „gelesen und verstanden“), Praxis bestätigt jemand mit dem Recht „fortbildung“. Nicht bestandene Versuche werden nirgends gespeichert. Mitgeliefert wird keine Lektion.
 */
final class Lektionen {
    use Helfer;

    private const FORMULAR = ['titel', 'text', 'dokument', 'praxis', 'monate'];

    public const MAX_TEXT = 20000;
    public const MAX_FRAGEN = 30;
    public const MAX_ANTWORTEN = 5;
    /** Bestanden ab so viel Prozent richtig beantworteter Fragen. */
    public const PROZENT = 80;
    /** So viele Jahre bleiben Nachweise. */
    public const MONATE = [0 => 'einmal genügt', 6 => 'jedes halbe Jahr', 12 => 'jedes Jahr', 24 => 'alle 2 Jahre', 36 => 'alle 3 Jahre'];

    public static function eine(int $id): ?array { return self::tun('SELECT * FROM lektionen WHERE id = ?', [$id])->fetch() ?: null; }
    private static function muss(int $id): array { return self::eine($id) ?? throw new \InvalidArgumentException('Die Lektion ist nicht mehr da.'); }
    /** @return list<array> */
    public static function liste(bool $alle): array { return self::tun('SELECT * FROM lektionen' . ($alle ? '' : " WHERE stand = 'frei'") . ' ORDER BY titel COLLATE NOCASE, id')->fetchAll(); }

    public static function speichern(int $id, array $p, array $wer): int {
        $w = [Befragung::zeile($p['titel'] ?? '', 150, 'Titel', true), self::mehrzeilig($p['text'] ?? '', self::MAX_TEXT, 'Text'), (int)($p['dokument'] ?? 0), ($p['praxis'] ?? '') === '1' ? 1 : 0, (int)($p['monate'] ?? 0)];
        if (!isset(self::MONATE[$w[4]])) throw new \InvalidArgumentException('Bitte wählen, wie oft.');
        if ($w[2] > 0 && (Dokumente::dokument($w[2])['gueltig'] ?? null) === null) throw new \InvalidArgumentException('Nur freigegebene Dokumente lassen sich verknüpfen.');
        return self::transaktion(static function () use ($id, $w, $p, $wer): int {
            $von = [time(), mb_substr($wer['name'], 0, 100)];
            if ($id > 0) { if (self::schonSo(self::muss($id), $w, $p['vorher'] ?? null)) return $id; self::tun('UPDATE lektionen SET titel = ?, text = ?, dokument = ?, praxis = ?, monate = ?, geaendert = ?, geaendert_von = ? WHERE id = ?', [...$w, ...$von, $id]); return $id; }
            if ($da = self::gerade('lektionen', ['titel' => $w[0]], 'geaendert')) return $da;
            self::tun('INSERT INTO lektionen (titel, text, dokument, praxis, monate, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$w, ...$von]);
            return self::neueId();
        });
    }

    /** Fürs Team freischalten oder zurückholen. */
    public static function freischalten(int $id, bool $an): void {
        $l = self::muss($id);
        if ($an && $l['text'] === '' && (int)$l['dokument'] === 0 && !Dateien::liste('lektion', $id) && !self::fragen($id)) throw new \InvalidArgumentException('Die Lektion hat noch keinen Inhalt.');
        self::tun('UPDATE lektionen SET stand = ? WHERE id = ?', [$an ? 'frei' : 'entwurf', $id]);
    }

    /** Lektion löschen; die Nachweise der Personen bleiben mit ihrem Titel stehen. */
    public static function loeschen(int $id): void {
        self::transaktion(static function () use ($id): void {
            Dateien::alleWeg('lektion', $id);
            self::tun('DELETE FROM lektion_fragen WHERE lektion = ?', [$id]);
            self::tun("DELETE FROM pfad_schritte WHERE art = 'lektion' AND bezug = ?", [$id]);
            self::tun('DELETE FROM lektionen WHERE id = ?', [$id]);
        });
    }

    // ---- Wissenscheck ---------------------------------------------------------------------------------------------------------

    /** @return list<array{id:int,frage:string,antworten:list<array{t:string,ok:bool}>}> */
    public static function fragen(int $lektion): array {
        return array_map(static fn(array $f): array => ['id' => (int)$f['id'], 'frage' => $f['frage'], 'antworten' => json_decode($f['antworten'], true) ?: []], self::tun('SELECT * FROM lektion_fragen WHERE lektion = ? ORDER BY id', [$lektion])->fetchAll());
    }

    public static function frageSpeichern(int $lektion, array $p): void {
        $frage = Befragung::zeile($p['frage'] ?? '', 300, 'Frage', true);
        $texte = is_array($p['antwort'] ?? null) ? array_values($p['antwort']) : [];
        $ok = array_map('strval', is_array($p['richtig'] ?? null) ? $p['richtig'] : []);
        $antworten = [];
        foreach (array_slice($texte, 0, self::MAX_ANTWORTEN) as $i => $t) if (($t = Befragung::zeile($t, 200, 'Antwort')) !== '') $antworten[] = ['t' => $t, 'ok' => in_array((string)$i, $ok, true)];
        if (count($antworten) < 2) throw new \InvalidArgumentException('Bitte mindestens zwei Antworten eintragen.');
        if (!array_filter($antworten, static fn(array $a): bool => $a['ok'])) throw new \InvalidArgumentException('Bitte ankreuzen, welche Antwort richtig ist.');
        self::transaktion(static function () use ($lektion, $frage, $antworten): void {
            self::muss($lektion);
            $da = self::fragen($lektion);
            foreach ($da as $f) if ($f['frage'] === $frage) {
                if ($f['antworten'] === $antworten) return;      // Doppelklick
                throw new \InvalidArgumentException('Diese Frage gibt es schon mit anderen Antworten. Bitte zuerst die alte löschen.');
            }
            if (count($da) >= self::MAX_FRAGEN) throw new \InvalidArgumentException('Höchstens ' . self::MAX_FRAGEN . ' Fragen je Lektion.');
            self::tun('INSERT INTO lektion_fragen (lektion, frage, antworten) VALUES (?, ?, ?)', [$lektion, $frage, json_encode($antworten, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        });
    }

    public static function frageLoeschen(int $frage): int {
        $l = (int)self::tun('SELECT lektion FROM lektion_fragen WHERE id = ?', [$frage])->fetchColumn();
        self::tun('DELETE FROM lektion_fragen WHERE id = ?', [$frage]);
        return $l;
    }

    /**
     * Theorie nachweisen: Eine Frage zählt nur, wenn genau die richtigen Antworten angekreuzt sind. Welche Antworten richtig wären, sagt die Meldung nicht.
     * @param array<int|string,mixed> $a Nummer der Frage → angekreuzte Antworten
     */
    public static function theorie(int $id, array $a, string $gezeigt, array $wer): void {
        $l = self::muss($id);
        if ($l['stand'] !== 'frei') throw new \InvalidArgumentException('Die Lektion ist noch nicht freigeschaltet.');
        $fragen = self::fragen($id);
        if (!hash_equals(self::marke($fragen), $gezeigt)) throw new \InvalidArgumentException('Die Fragen wurden inzwischen geändert. Bitte noch einmal beantworten.');
        $falsch = [];
        foreach ($fragen as $i => $f) {
            $an = array_map('strval', is_array($a[$f['id']] ?? null) ? $a[$f['id']] : []);
            foreach ($f['antworten'] as $n => $x) if ($x['ok'] !== in_array((string)$n, $an, true)) { $falsch[] = $i + 1; break; }
        }
        if ($fragen && (count($fragen) - count($falsch)) * 100 < count($fragen) * self::PROZENT) throw new \InvalidArgumentException(count($fragen) - count($falsch) . ' von ' . count($fragen) . ' richtig, nötig sind ' . (int)ceil(count($fragen) * self::PROZENT / 100)
            . '. Noch einmal ansehen: Frage ' . implode(', ', array_slice($falsch, 0, 12)) . '. Dieser Versuch wird nicht gespeichert.');
        self::nachweis($l, 'theorie', $wer['login'], $wer['name'], '');
    }

    /** Kennzeichen der gezeigten Fragen (zwei Geräte, Änderung währenddessen). */
    public static function marke(array $fragen): string { return substr(hash('sha256', (string)json_encode($fragen)), 0, 16); }

    /** Praxis bestätigen, nur mit dem Recht „fortbildung“ und nie für sich selbst. */
    public static function praxis(int $id, string $login, array $personen, array $wer): void {
        $l = self::muss($id);
        if ((int)$l['praxis'] !== 1) throw new \InvalidArgumentException('Diese Lektion hat keinen praktischen Teil.');
        if ($login === $wer['login']) throw new \InvalidArgumentException('Den eigenen praktischen Teil bestätigt jemand anderes.');
        $namen = array_column($personen, 'name', 'login');
        self::nachweis($l, 'praxis', $login, $namen[$login] ?? throw new \InvalidArgumentException('Bitte eine Person wählen.'), $wer['name']);
    }

    private static function nachweis(array $l, string $art, string $login, string $name, string $von): void {
        self::transaktion(static function () use ($l, $art, $login, $name, $von): void {
            if (self::tun('SELECT 1 FROM lektion_nachweise WHERE lektion = ? AND login = ? AND art = ? AND am > ?', [$l['id'], $login, $art, time() - 60])->fetchColumn()) return;      // Doppelklick
            self::tun('INSERT INTO lektion_nachweise (lektion, titel, login, name, art, am, von) VALUES (?, ?, ?, ?, ?, ?, ?)', [$l['id'], $l['titel'], $login, mb_substr($name, 0, 100), $art, time(), mb_substr($von, 0, 100)]);
        });
    }

    // ---- Stand -----------------------------------------------------------------------------------------------------------------

    /** Letzter Nachweis je Lektion, Person und Art. @return array<int,array<string,array<string,array>>> */
    public static function nachweise(string $login = ''): array {
        $o = [];
        foreach (self::tun('SELECT * FROM lektion_nachweise' . ($login !== '' ? ' WHERE login = ?' : '') . ' ORDER BY am, id', $login !== '' ? [$login] : [])->fetchAll() as $n) $o[(int)$n['lektion']][$n['login']][$n['art']] = $n;
        return $o;
    }

    /** fehlt | abgelaufen | da */
    public static function gilt(array $l, ?array $n, ?int $jetzt = null): string {
        if (!$n) return 'fehlt';
        return (int)$l['monate'] === 0 || strtotime('+' . (int)$l['monate'] . ' months', (int)$n['am']) >= ($jetzt ?? time()) ? 'da' : 'abgelaufen';
    }

    /** Theorie und, wenn verlangt, Praxis sind gültig nachgewiesen. @param array<string,array> $n Nachweise dieser Person zur Lektion */
    public static function fertig(array $l, array $n, ?int $jetzt = null): bool { return self::gilt($l, $n['theorie'] ?? null, $jetzt) === 'da' && ((int)$l['praxis'] === 0 || self::gilt($l, $n['praxis'] ?? null, $jetzt) === 'da'); }

    /** Lektionen, deren Theorie diese Person nachweisen soll: aus ihrer Einarbeitung oder weil ein früherer Nachweis abgelaufen ist. @return list<int> */
    public static function offen(string $login, ?int $jetzt = null): array {
        $n = self::nachweise($login);
        $soll = array_map('intval', self::tun("SELECT DISTINCT s.bezug FROM pfad_personen p JOIN pfad_schritte s ON s.pfad = p.pfad WHERE p.login = ? AND s.art = 'lektion'", [$login])->fetchAll(\PDO::FETCH_COLUMN));
        $o = [];
        foreach (self::liste(false) as $l) {
            $g = self::gilt($l, $n[(int)$l['id']][$login]['theorie'] ?? null, $jetzt);
            if ($g === 'abgelaufen' || ($g === 'fehlt' && in_array((int)$l['id'], $soll, true))) $o[] = (int)$l['id'];
        }
        return $o;
    }

    public static function aufraeumen(?int $jetzt = null): void {
        $grenze = qm_modul()->fristen()->grenze('nachweise', null, $jetzt);
        if ($grenze === null) return;
        if (self::tun('SELECT 1 FROM lektion_nachweise WHERE am < ? LIMIT 1', [$grenze])->fetchColumn()) self::tun('DELETE FROM lektion_nachweise WHERE am < ?', [$grenze]);
    }

    /** @return list<array> nur Zahlen */
    public static function hinweise(string $login, string $base): array {
        $n = count(self::offen($login));
        return $n > 0 ? [['titel' => $n === 1 ? '1 Lektion offen' : $n . ' Lektionen offen', 'text' => 'Interne Fortbildung', 'marke' => 'lernen', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/fortbildung']] : [];
    }
}
