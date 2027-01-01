<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Schwarzes Brett: kurze Mitteilungen ans Team mit Anhang und Lesefrist. Schreiben dürfen alle mit Zugang zum QM; ohne das Recht „vorlegen“ ist es ein Vorschlag,
 * den jemand mit dem Recht aushängt. Gelesen wird mit einem Klick bestätigt. Was die Praxis verbindlich regelt, gehört ins Handbuch, nicht hierher.
 */
final class Brett {
    use Helfer;

    private const FORMULAR = ['titel', 'text', 'link', 'bis', 'lesen', 'lesen_bis'];

    public const MAX_TEXT = 3000;
    /** So lange hängt eine Mitteilung, wenn nichts anderes gewählt ist. */
    public const TAGE = 30;
    /** So viele Jahre nach dem Abhängen wird eine Mitteilung samt Anhängen und Lesebestätigungen gelöscht. */

    public static function eine(int $id): ?array { return self::tun('SELECT * FROM brett WHERE id = ?', [$id])->fetch() ?: null; }
    private static function muss(int $id): array { return self::eine($id) ?? throw new \InvalidArgumentException('Die Mitteilung ist nicht mehr da.'); }

    /** vorschlag | haengt | weg */
    public static function zustand(array $b, ?string $heute = null): string { return $b['stand'] !== 'aktiv' ? 'vorschlag' : ($b['bis'] < ($heute ?? date('Y-m-d')) ? 'weg' : 'haengt'); }
    /** Vorschläge sehen nur die Person selbst und wer sie aushängen darf. */
    public static function sichtbar(array $b, string $login, bool $leitet): bool { return $b['stand'] === 'aktiv' || $leitet || $b['login'] === $login; }
    public static function eigener(array $b, string $login): bool { return $b['stand'] === 'vorschlag' && $b['login'] === $login; }

    /** @return list<array> mit gelesen (0/1 für diese Person) und zahl der Bestätigungen */
    public static function liste(string $welche, string $login, bool $leitet, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        [$wo, $folge] = match ($welche) {
            'vorschlag' => ["b.stand = 'vorschlag'" . ($leitet ? '' : ' AND b.login = ?'), 'b.id'],
            'weg' => ["b.stand = 'aktiv' AND b.bis < ?", 'b.bis DESC, b.id DESC'],
            default => ["b.stand = 'aktiv' AND b.bis >= ?", 'b.ausgehaengt DESC, b.id DESC'],
        };
        return self::tun("SELECT b.*, (SELECT COUNT(*) FROM brett_gelesen g WHERE g.brett = b.id) AS zahl, (SELECT COUNT(*) FROM brett_gelesen g WHERE g.brett = b.id AND g.login = ?) AS gelesen FROM brett b WHERE $wo ORDER BY $folge LIMIT 200",
            [$login, ...($welche === 'vorschlag' ? ($leitet ? [] : [$login]) : [$heute])])->fetchAll();
    }

    /** Hängt und wartet auf die Bestätigung dieser Person (eigene Mitteilungen nicht). @return list<array> */
    public static function offen(string $login, ?string $heute = null): array {
        return self::tun("SELECT b.* FROM brett b WHERE b.stand = 'aktiv' AND b.bis >= ? AND b.lesen = 1 AND b.login <> ? AND NOT EXISTS (SELECT 1 FROM brett_gelesen g WHERE g.brett = b.id AND g.login = ?) ORDER BY b.lesen_bis = '', b.lesen_bis, b.id", [$heute ?? date('Y-m-d'), $login, $login])->fetchAll();
    }

    /** @return list<array> */
    public static function gelesenVon(int $id): array { return self::tun('SELECT * FROM brett_gelesen WHERE brett = ? ORDER BY name COLLATE NOCASE', [$id])->fetchAll(); }

    private static function lesen(array $p, string $heute): array {
        $titel = Befragung::zeile($p['titel'] ?? '', 150, 'Überschrift', true);
        $text = self::mehrzeilig($p['text'] ?? '', self::MAX_TEXT, 'Text');
        $link = self::adresse($p['link'] ?? '');
        $bis = Befragung::datum($p['bis'] ?? '', 'Hängt bis', true);
        $lesen = ($p['lesen'] ?? '') === '1' ? 1 : 0;
        $lesenBis = $lesen ? Befragung::datum($p['lesen_bis'] ?? '', 'Lesen bis') : '';
        if ($bis < $heute) throw new \InvalidArgumentException('„Hängt bis“ liegt in der Vergangenheit.');
        if ($lesenBis !== '' && $lesenBis > $bis) throw new \InvalidArgumentException('„Lesen bis“ liegt nach dem Abhängen.');
        return [$titel, $text, $link, $bis, $lesen, $lesenBis];
    }

    /** $aushaengen: mit dem Recht „vorlegen“ hängt die Mitteilung sofort, sonst ist sie ein Vorschlag. */
    public static function anlegen(array $p, array $wer, bool $aushaengen, ?string $heute = null): int {
        [$titel, $text, $link, $bis, $lesen, $lesenBis] = self::lesen($p, $heute ?? date('Y-m-d'));
        return self::transaktion(static function () use ($titel, $text, $link, $bis, $lesen, $lesenBis, $wer, $aushaengen): int {
            if ($da = self::gerade('brett', ['login' => $wer['login'], 'titel' => $titel, 'text' => $text])) return $da;
            self::tun('INSERT INTO brett (titel, text, link, bis, lesen, lesen_bis, stand, login, name, angelegt, ausgehaengt, ausgehaengt_von) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$titel, $text, $link, $bis, $lesen, $lesenBis, $aushaengen ? 'aktiv' : 'vorschlag', $wer['login'], mb_substr($wer['name'], 0, 100), time(), $aushaengen ? time() : 0, $aushaengen ? mb_substr($wer['name'], 0, 100) : '']);
            return self::neueId();
        });
    }

    /** Ändern: mit dem Recht immer, sonst nur der eigene Vorschlag. */
    public static function aendern(int $id, array $p, string $login, bool $leitet, ?string $heute = null): void {
        $w = self::lesen($p, $heute ?? date('Y-m-d'));
        self::transaktion(static function () use ($id, $w, $p, $login, $leitet): void {
            $b = self::muss($id);
            if (!$leitet && !self::eigener($b, $login)) throw new \InvalidArgumentException('Ändern geht nur beim eigenen Vorschlag, solange er nicht aushängt.');
            if (!self::schonSo($b, $w, $p['vorher'] ?? null)) self::tun('UPDATE brett SET titel = ?, text = ?, link = ?, bis = ?, lesen = ?, lesen_bis = ? WHERE id = ?', [...$w, $id]);
        });
    }

    public static function aushaengen(int $id, array $wer, ?string $heute = null): void {
        self::transaktion(static function () use ($id, $wer, $heute): void {
            $b = self::muss($id);
            if ($b['stand'] === 'aktiv') return;
            if ($b['bis'] < ($heute ?? date('Y-m-d'))) throw new \InvalidArgumentException('„Hängt bis“ liegt in der Vergangenheit. Bitte zuerst ändern.');
            self::tun("UPDATE brett SET stand = 'aktiv', ausgehaengt = ?, ausgehaengt_von = ? WHERE id = ?", [time(), mb_substr($wer['name'], 0, 100), $id]);
        });
    }

    /** Vor der Zeit abhängen: gilt ab heute als abgelaufen, bleibt aber noch nachlesbar. */
    public static function abhaengen(int $id, ?string $heute = null): void {
        self::muss($id);
        $gestern = date('Y-m-d', (int)strtotime(($heute ?? date('Y-m-d')) . ' -1 day'));
        self::tun("UPDATE brett SET bis = ? WHERE id = ? AND stand = 'aktiv' AND bis > ?", [$gestern, $id, $gestern]);
    }

    public static function gelesen(int $id, array $wer): void {
        if (self::muss($id)['stand'] !== 'aktiv') throw new \InvalidArgumentException('Die Mitteilung hängt noch nicht aus.');
        self::tun('INSERT OR IGNORE INTO brett_gelesen (brett, login, name, am) VALUES (?, ?, ?, ?)', [$id, $wer['login'], mb_substr($wer['name'], 0, 100), time()]);
    }

    public static function loeschen(int $id, string $login, bool $leitet): void {
        self::transaktion(static function () use ($id, $login, $leitet): void {
            $b = self::eine($id);
            if (!$b) return;
            if (!$leitet && !self::eigener($b, $login)) throw new \InvalidArgumentException('Löschen geht nur beim eigenen Vorschlag, solange er nicht aushängt.');
            self::weg($id);
        });
    }

    private static function weg(int $id): void { Dateien::alleWeg('brett', $id); self::tun('DELETE FROM brett_gelesen WHERE brett = ?', [$id]); self::tun('DELETE FROM brett WHERE id = ?', [$id]); }

    /** Alte Mitteilungen nach der Frist löschen (schreibt nur, wenn etwas fällig ist). */
    public static function aufraeumen(?string $heute = null): void {
        $grenze = qm_modul()->fristen()->tag('brett', null, (int)strtotime(($heute ?? date('Y-m-d')) . ' 12:00:00'));
        if ($grenze === null) return;
        $alt = self::tun('SELECT id FROM brett WHERE bis < ?', [$grenze])->fetchAll(\PDO::FETCH_COLUMN);
        if ($alt) self::transaktion(static function () use ($alt): void { foreach ($alt as $id) self::weg((int)$id); });
    }

    /** @return list<array> nur Zahlen, nie Überschriften */
    public static function hinweise(string $login, bool $leitet, string $base, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $o = [];
        $offen = self::offen($login, $heute);
        $n = count($offen);
        $spaet = count(array_filter($offen, static fn(array $b): bool => $b['lesen_bis'] !== '' && $b['lesen_bis'] < $heute));
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 neue Mitteilung' : $n . ' neue Mitteilungen', 'text' => 'Schwarzes Brett', 'marke' => $spaet > 0 ? $spaet . ' überfällig' : 'lesen', 'stufe' => $spaet > 0 ? 'err' : 'warn', 'zahl' => $n, 'link' => $base . '/#brett'];
        $n = $leitet ? count(self::liste('vorschlag', $login, true)) : 0;
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 Vorschlag fürs Schwarze Brett' : $n . ' Vorschläge fürs Schwarze Brett', 'text' => 'Aushängen oder ablehnen', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/brett?ansicht=vorschlag'];
        return $o;
    }
}
