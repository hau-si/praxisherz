<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Lesepfade für die Einarbeitung, getrennt nach Auszubildenden, MFA und Ärzten: eine Folge aus Dokumenten des Handbuchs und Lektionen, einer Person mit Frist zugewiesen.
 * Dokumente werden dabei wie sonst zur Kenntnis vorgelegt und in der Lesemappe bestätigt; hier steht nur der Fortschritt, nichts wird doppelt geführt.
 */
final class Lesepfade {
    use Helfer;

    public const GRUPPEN = ['azubi' => 'Auszubildende', 'mfa' => 'MFA', 'arzt' => 'Ärztinnen und Ärzte'];
    public const MAX_SCHRITTE = 60;

    public static function einer(int $id): ?array { return self::tun('SELECT * FROM pfade WHERE id = ?', [$id])->fetch() ?: null; }
    private static function muss(int $id): array { return self::einer($id) ?? throw new \InvalidArgumentException('Der Lesepfad ist nicht mehr da.'); }
    /** @return list<array> */
    public static function liste(): array {
        $o = self::tun('SELECT p.*, (SELECT COUNT(*) FROM pfad_schritte s WHERE s.pfad = p.id) AS schritte, (SELECT COUNT(*) FROM pfad_personen x WHERE x.pfad = p.id) AS personen FROM pfade p ORDER BY titel COLLATE NOCASE')->fetchAll();
        $folge = array_flip(array_keys(self::GRUPPEN));
        usort($o, static fn(array $a, array $b): int => ($folge[$a['gruppe']] ?? 9) <=> ($folge[$b['gruppe']] ?? 9));
        return $o;
    }

    public static function speichern(int $id, array $p): int {
        $w = [Befragung::zeile($p['titel'] ?? '', 120, 'Name', true), is_string($p['gruppe'] ?? null) && isset(self::GRUPPEN[$p['gruppe']]) ? $p['gruppe'] : throw new \InvalidArgumentException('Bitte wählen, für wen.'), self::mehrzeilig($p['hinweis'] ?? '', 1000, 'Hinweis')];
        return self::transaktion(static function () use ($id, $w): int {
            if ($id > 0) { self::muss($id); self::tun('UPDATE pfade SET titel = ?, gruppe = ?, hinweis = ? WHERE id = ?', [...$w, $id]); return $id; }
            if ($da = self::tun('SELECT id FROM pfade WHERE titel = ? AND gruppe = ?', [$w[0], $w[1]])->fetchColumn()) return (int)$da;
            self::tun('INSERT INTO pfade (titel, gruppe, hinweis) VALUES (?, ?, ?)', $w);
            return self::neueId();
        });
    }

    /** Lesebestätigungen und Nachweise bleiben, nur der Pfad geht. */
    public static function loeschen(int $id): void {
        self::transaktion(static function () use ($id): void { foreach (['pfad_schritte' => 'pfad', 'pfad_personen' => 'pfad', 'pfade' => 'id'] as $t => $s) self::tun("DELETE FROM $t WHERE $s = ?", [$id]); });
    }

    /** Schritte mit Titel und ob das Ziel gerade benutzbar ist (Dokument gültig, Lektion freigeschaltet). @return list<array{art:string,bezug:int,titel:string,da:bool}> */
    public static function schritte(int $pfad): array {
        $o = [];
        foreach (self::tun("SELECT s.art, s.bezug, d.titel AS dt, d.gueltig, d.archiviert, l.titel AS lt, l.stand FROM pfad_schritte s LEFT JOIN dokumente d ON s.art = 'dokument' AND d.id = s.bezug LEFT JOIN lektionen l ON s.art = 'lektion' AND l.id = s.bezug
            WHERE s.pfad = ? ORDER BY s.pos, s.bezug", [$pfad])->fetchAll() as $s) if (($s['dt'] ?? $s['lt']) !== null)
            $o[] = ['art' => $s['art'], 'bezug' => (int)$s['bezug'], 'titel' => $s['dt'] ?? $s['lt'], 'da' => $s['art'] === 'dokument' ? $s['gueltig'] !== null && (int)$s['archiviert'] === 0 : $s['stand'] === 'frei'];
        return $o;
    }

    /** $ziel = „dokument-12“ oder „lektion-3“. Wer den Pfad schon hat, bekommt ein neues Dokument gleich vorgelegt. */
    public static function schrittDazu(int $pfad, mixed $ziel, array $personen, array $wer): void {
        if (!is_string($ziel) || !preg_match('/^(dokument|lektion)-(\d{1,9})$/D', $ziel, $m) || !($m[1] === 'dokument' ? Dokumente::dokument((int)$m[2]) : Lektionen::eine((int)$m[2]))) throw new \InvalidArgumentException('Bitte ein Dokument oder eine Lektion wählen.');
        self::transaktion(static function () use ($pfad, $m): void {
            self::muss($pfad);
            $z = self::tun('SELECT COUNT(*) AS n, COALESCE(MAX(pos), 0) AS pos FROM pfad_schritte WHERE pfad = ?', [$pfad])->fetch();
            if ((int)$z['n'] >= self::MAX_SCHRITTE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_SCHRITTE . ' Schritte.');
            self::tun('INSERT OR IGNORE INTO pfad_schritte (pfad, art, bezug, pos) VALUES (?, ?, ?, ?)', [$pfad, $m[1], (int)$m[2], (int)$z['pos'] + 1]);
        });
        self::nachlegen($pfad, $personen, $wer);
    }

    public static function schrittWeg(int $pfad, string $art, int $bezug): void { self::tun('DELETE FROM pfad_schritte WHERE pfad = ? AND art = ? AND bezug = ?', [$pfad, $art, $bezug]); }

    /** Einen Schritt nach oben. */
    public static function schrittHoch(int $pfad, string $art, int $bezug): void {
        self::transaktion(static function () use ($pfad, $art, $bezug): void {
            $alle = self::schritte($pfad);
            foreach ($alle as $i => $s) if ($s['art'] === $art && $s['bezug'] === $bezug && $i > 0) { [$alle[$i - 1], $alle[$i]] = [$alle[$i], $alle[$i - 1]]; break; }
            foreach ($alle as $i => $s) self::tun('UPDATE pfad_schritte SET pos = ? WHERE pfad = ? AND art = ? AND bezug = ?', [$i + 1, $pfad, $s['art'], $s['bezug']]);
        });
    }

    // ---- Personen --------------------------------------------------------------------------------------------------------------

    /** @return list<array> */
    public static function personen(int $pfad): array { return self::tun('SELECT * FROM pfad_personen WHERE pfad = ? ORDER BY name COLLATE NOCASE', [$pfad])->fetchAll(); }
    /** @return list<array> Pfade dieser Person mit pfad_personen-Feldern */
    public static function meine(string $login): array { return self::tun('SELECT p.*, x.frist, x.von, x.am FROM pfad_personen x JOIN pfade p ON p.id = x.pfad WHERE x.login = ? ORDER BY x.frist = \'\', x.frist, p.titel', [$login])->fetchAll(); }

    public static function zuweisen(int $pfad, string $login, mixed $frist, array $personen, array $wer): void {
        self::muss($pfad);
        $frist = Befragung::datum($frist, 'Fertig bis');
        $name = array_column($personen, 'name', 'login')[$login] ?? throw new \InvalidArgumentException('Bitte eine Person wählen.');
        if (!self::schritte($pfad)) throw new \InvalidArgumentException('Der Lesepfad ist noch leer.');
        self::tun('INSERT INTO pfad_personen (pfad, login, name, von, am, frist) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (pfad, login) DO UPDATE SET frist = excluded.frist', [$pfad, $login, mb_substr($name, 0, 100), mb_substr($wer['name'], 0, 100), time(), $frist]);
        self::nachlegen($pfad, $personen, $wer);
    }

    public static function personWeg(int $pfad, string $login): void { self::tun('DELETE FROM pfad_personen WHERE pfad = ? AND login = ?', [$pfad, $login]); }

    /** Dokumente des Pfads, die einer Person noch nie vorgelegt wurden. @return array<string,list<int>> Login → Dokumente */
    public static function fehlend(int $pfad): array {
        $doks = array_column(array_filter(self::schritte($pfad), static fn(array $s): bool => $s['art'] === 'dokument' && $s['da']), 'bezug');
        $o = [];
        foreach (self::personen($pfad) as $p) foreach ($doks as $d) if (!self::tun('SELECT 1 FROM lesepflicht l JOIN versionen v ON v.id = l.version WHERE v.dokument = ? AND l.login = ?', [$d, $p['login']])->fetchColumn()) $o[$p['login']][] = $d;
        return $o;
    }

    /** Fehlendes zur Kenntnis vorlegen, mit der Frist der Person. */
    public static function nachlegen(int $pfad, array $personen, array $wer): void {
        $frist = array_column(self::personen($pfad), 'frist', 'login');
        $kennt = array_column($personen, 'login');
        foreach (self::fehlend($pfad) as $login => $doks) if (in_array((string)$login, $kennt, true)) Dokumente::vorlegen($doks, [(string)$login], $personen, $frist[$login], $wer);
    }

    /** Stand einer Person. @return array{fertig:int,alle:int,schritte:list<array>} jeder Schritt mit fertig */
    public static function fortschritt(int $pfad, string $login): array {
        $n = Lektionen::nachweise($login);
        $o = ['fertig' => 0, 'alle' => 0, 'schritte' => []];
        foreach (self::schritte($pfad) as $s) {
            $s['fertig'] = $s['art'] === 'dokument' ? (bool)self::tun('SELECT 1 FROM lesepflicht l JOIN versionen v ON v.id = l.version WHERE v.dokument = ? AND l.login = ? AND l.gelesen > 0', [$s['bezug'], $login])->fetchColumn()
                : Lektionen::fertig(Lektionen::eine($s['bezug']), $n[$s['bezug']][$login] ?? []);
            $o['alle']++;
            $o['fertig'] += (int)$s['fertig'];
            $o['schritte'][] = $s;
        }
        return $o;
    }
}
