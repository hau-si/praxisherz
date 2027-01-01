<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Diskussionen: Themen, die mehr als eine Teambesprechung brauchen, mit Beiträgen, Unterlagen und Umfragen. Mitreden dürfen alle mit Zugang zum QM.
 * Wer das Thema begonnen hat oder das Recht „vorlegen“ hat, schließt es mit einem Ergebnis ab; daraus wird auf Wunsch ein Dokumententwurf.
 * Bei anonymen Umfragen steht getrennt, wer abgestimmt hat und wie oft eine Antwort gewählt wurde: Beides lässt sich nicht zusammenführen, auch nicht in der Datenbank.
 */
final class Diskussion {
    use Helfer;

    private const FORMULAR = ['titel', 'text'];
    /** Mit weniger Stimmen verriete das Ergebnis einer anonymen Umfrage, wer was gewählt hat. */
    public const MINDEST_ANONYM = 3;

    public const MAX_TEXT = 4000;
    public const MAX_ANTWORTEN = 8;
    public const MAX_BEITRAEGE = 500;
    /** So viele Jahre nach dem Abschluss wird eine Diskussion mit Beiträgen, Umfragen und Unterlagen gelöscht; das Ergebnis steht dann im Handbuch oder im Protokoll. */

    public static function eine(int $id): ?array { return self::tun('SELECT * FROM diskussionen WHERE id = ?', [$id])->fetch() ?: null; }
    private static function muss(int $id): array { return self::eine($id) ?? throw new \InvalidArgumentException('Die Diskussion ist nicht mehr da.'); }
    private static function offene(int $id): array { $d = self::muss($id); return $d['stand'] === 'offen' ? $d : throw new \InvalidArgumentException('Die Diskussion ist abgeschlossen.'); }
    public static function leitet(array $d, string $login, bool $vorlegen): bool { return $vorlegen || $d['login'] === $login; }

    /** @return list<array> mit Zahl der Beiträge, zuletzt Bewegtes zuerst */
    public static function liste(string $stand): array {
        return self::tun('SELECT d.*, (SELECT COUNT(*) FROM diskussion_beitraege b WHERE b.diskussion = d.id) AS beitraege, (SELECT COUNT(*) FROM umfragen u WHERE u.diskussion = d.id AND u.beendet = 0) AS umfragen FROM diskussionen d WHERE d.stand = ? ORDER BY d.letzte DESC, d.id DESC LIMIT 200', [$stand])->fetchAll();
    }

    /** @return array{offen:int,fertig:int} */
    public static function zahlen(): array { $o = ['offen' => 0, 'fertig' => 0]; foreach (self::tun('SELECT stand, COUNT(*) AS n FROM diskussionen GROUP BY stand') as $z) $o[$z['stand']] = (int)$z['n']; return $o; }

    /** @return list<array> */
    public static function beitraege(int $id): array { return self::tun('SELECT * FROM diskussion_beitraege WHERE diskussion = ? ORDER BY id', [$id])->fetchAll(); }

    public static function beginnen(array $p, array $wer): int {
        $titel = Befragung::zeile($p['titel'] ?? '', 150, 'Thema', true);
        $text = self::mehrzeilig($p['text'] ?? '', self::MAX_TEXT, 'Worum geht es?');
        return self::transaktion(static function () use ($titel, $text, $wer): int {
            if ($da = self::gerade('diskussionen', ['login' => $wer['login'], 'titel' => $titel])) return $da;
            self::tun('INSERT INTO diskussionen (titel, text, login, name, angelegt, letzte) VALUES (?, ?, ?, ?, ?, ?)', [$titel, $text, $wer['login'], mb_substr($wer['name'], 0, 100), time(), time()]);
            return self::neueId();
        });
    }

    public static function aendern(int $id, array $p, string $login, bool $vorlegen): void {
        $titel = Befragung::zeile($p['titel'] ?? '', 150, 'Thema', true);
        $text = self::mehrzeilig($p['text'] ?? '', self::MAX_TEXT, 'Worum geht es?');
        self::transaktion(static function () use ($id, $titel, $text, $p, $login, $vorlegen): void {
            $d = self::offene($id);
            self::darf($d, $login, $vorlegen);
            if (!self::schonSo($d, [$titel, $text], $p['vorher'] ?? null)) self::tun('UPDATE diskussionen SET titel = ?, text = ? WHERE id = ?', [$titel, $text, $id]);
        });
    }

    private static function darf(array $d, string $login, bool $vorlegen): void { if (!self::leitet($d, $login, $vorlegen)) throw new \InvalidArgumentException('Das darf nur, wer das Thema begonnen hat oder Dokumente vorlegen darf.'); }

    public static function schreiben(int $id, mixed $text, array $wer): int {
        $text = self::mehrzeilig($text, self::MAX_TEXT, 'Ihr Beitrag', true);
        return self::transaktion(static function () use ($id, $text, $wer): int {
            self::offene($id);
            if ($da = self::gerade('diskussion_beitraege', ['diskussion' => (string)$id, 'login' => $wer['login'], 'text' => $text], 'am')) return $da;
            if ((int)self::tun('SELECT COUNT(*) FROM diskussion_beitraege WHERE diskussion = ?', [$id])->fetchColumn() >= self::MAX_BEITRAEGE) throw new \InvalidArgumentException('Zu viele Beiträge. Bitte abschließen und ein neues Thema beginnen.');
            self::tun('INSERT INTO diskussion_beitraege (diskussion, login, name, am, text) VALUES (?, ?, ?, ?, ?)', [$id, $wer['login'], mb_substr($wer['name'], 0, 100), time(), $text]);
            $neu = self::neueId();
            self::tun('UPDATE diskussionen SET letzte = ? WHERE id = ?', [time(), $id]);
            return $neu;
        });
    }

    /** Eigenen Beitrag löschen; wer leitet, auch fremde. */
    public static function beitragWeg(int $beitrag, string $login, bool $vorlegen): int {
        return self::transaktion(static function () use ($beitrag, $login, $vorlegen): int {
            $b = self::tun('SELECT * FROM diskussion_beitraege WHERE id = ?', [$beitrag])->fetch() ?: throw new \InvalidArgumentException('Der Beitrag ist nicht mehr da.');
            $d = self::offene((int)$b['diskussion']);
            if ($b['login'] !== $login) self::darf($d, $login, $vorlegen);
            self::tun('DELETE FROM diskussion_beitraege WHERE id = ?', [$beitrag]);
            return (int)$b['diskussion'];
        });
    }

    // ---- Umfragen -----------------------------------------------------------------------------------------------------------

    /** @return list<array> mit wahl (id, text, stimmen, namen), mein (0 = noch nicht abgestimmt) und wenig (anonym, zu wenige Stimmen: stimmen steht auf 0) */
    public static function umfragen(int $id, string $login): array {
        $o = [];
        foreach (self::tun('SELECT * FROM umfragen WHERE diskussion = ? ORDER BY id', [$id])->fetchAll() as $u) {
            $u['wahl'] = self::tun('SELECT * FROM umfrage_wahl WHERE umfrage = ? ORDER BY id', [$u['id']])->fetchAll();
            $stimmen = self::tun('SELECT * FROM umfrage_stimmen WHERE umfrage = ? ORDER BY name', [$u['id']])->fetchAll();
            $u['da'] = in_array($login, array_column($stimmen, 'login'), true);
            $u['zahl'] = count($stimmen);
            $u['mein'] = 0;
            $u['wenig'] = (int)$u['anonym'] === 1 && $u['zahl'] < self::MINDEST_ANONYM;
            foreach ($u['wahl'] as &$w) {
                $w['namen'] = [];
                if ($u['wenig']) $w['stimmen'] = 0;
                if ((int)$u['anonym'] === 1) continue;
                foreach ($stimmen as $s) if ((int)$s['wahl'] === (int)$w['id']) { $w['namen'][] = $s['name']; if ($s['login'] === $login) $u['mein'] = (int)$w['id']; }
                $w['stimmen'] = count($w['namen']);
            }
            unset($w);
            $o[] = $u;
        }
        return $o;
    }

    public static function umfrageNeu(int $id, array $p, string $login, bool $vorlegen): void {
        $frage = Befragung::zeile($p['frage'] ?? '', 200, 'Frage', true);
        $wahl = [];
        foreach (explode("\n", self::mehrzeilig($p['antworten'] ?? '', 1000, 'Antworten')) as $z) if (($z = Befragung::zeile($z, 120, 'Antwort')) !== '' && !in_array($z, $wahl, true)) $wahl[] = $z;
        if (count($wahl) < 2 || count($wahl) > self::MAX_ANTWORTEN) throw new \InvalidArgumentException('Bitte zwei bis ' . self::MAX_ANTWORTEN . ' Antworten eintragen, jede in eine eigene Zeile.');
        self::transaktion(static function () use ($id, $frage, $wahl, $p, $login, $vorlegen): void {
            self::darf(self::offene($id), $login, $vorlegen);
            if (self::tun('SELECT 1 FROM umfragen WHERE diskussion = ? AND frage = ? AND beendet = 0', [$id, $frage])->fetchColumn()) return;
            self::tun('INSERT INTO umfragen (diskussion, frage, anonym) VALUES (?, ?, ?)', [$id, $frage, ($p['anonym'] ?? '') === '1' ? 1 : 0]);
            $u = self::neueId();
            foreach ($wahl as $w) self::tun('INSERT INTO umfrage_wahl (umfrage, text) VALUES (?, ?)', [$u, $w]);
            self::tun('UPDATE diskussionen SET letzte = ? WHERE id = ?', [time(), $id]);
        });
    }

    private static function umfrage(int $u): array { return self::tun('SELECT * FROM umfragen WHERE id = ?', [$u])->fetch() ?: throw new \InvalidArgumentException('Die Umfrage ist nicht mehr da.'); }

    /** Abstimmen. Mit Namen lässt sich die Antwort bis zum Ende ändern, anonym nicht (es steht nirgends, was gewählt wurde). */
    public static function stimmen(int $u, int $wahl, array $wer): int {
        [$diskussion, $anonym] = self::transaktion(static function () use ($u, $wahl, $wer): array {
            $x = self::umfrage($u);
            self::offene((int)$x['diskussion']);
            if ((int)$x['beendet'] === 1) throw new \InvalidArgumentException('Die Umfrage ist beendet.');
            if (!self::tun('SELECT 1 FROM umfrage_wahl WHERE id = ? AND umfrage = ?', [$wahl, $u])->fetchColumn()) throw new \InvalidArgumentException('Bitte eine Antwort wählen.');
            $anonym = (int)$x['anonym'] === 1;
            $da = self::tun('SELECT 1 FROM umfrage_stimmen WHERE umfrage = ? AND login = ?', [$u, $wer['login']])->fetchColumn();
            if ($anonym && $da) throw new \InvalidArgumentException('Sie haben schon abgestimmt.');
            self::tun('INSERT INTO umfrage_stimmen (umfrage, login, name, wahl) VALUES (?, ?, ?, ?) ON CONFLICT (umfrage, login) DO UPDATE SET wahl = excluded.wahl', [$u, $wer['login'], mb_substr($wer['name'], 0, 100), $anonym ? 0 : $wahl]);
            if ($anonym) self::tun('UPDATE umfrage_wahl SET stimmen = stimmen + 1 WHERE id = ?', [$wahl]);
            return [(int)$x['diskussion'], $anonym];
        });
        // Das Schreibprotokoll von SQLite hielte Name und Zähler nebeneinander fest: gleich leeren.
        if ($anonym) try { Speicher::pdo()->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); } catch (\PDOException) { /* gerade belegt: spätestens beim Schließen der Datenbank */ }
        return $diskussion;
    }

    public static function umfrageEnde(int $u, string $login, bool $vorlegen): int {
        return self::transaktion(static function () use ($u, $login, $vorlegen): int { $x = self::umfrage($u); self::darf(self::offene((int)$x['diskussion']), $login, $vorlegen); self::tun('UPDATE umfragen SET beendet = 1 WHERE id = ?', [$u]); return (int)$x['diskussion']; });
    }

    // ---- Abschluss ----------------------------------------------------------------------------------------------------------

    public static function abschliessen(int $id, mixed $ergebnis, array $wer, bool $vorlegen): void {
        $ergebnis = self::mehrzeilig($ergebnis, self::MAX_TEXT, 'Ergebnis', true);
        self::transaktion(static function () use ($id, $ergebnis, $wer, $vorlegen): void {
            self::darf(self::offene($id), $wer['login'], $vorlegen);
            self::tun('UPDATE umfragen SET beendet = 1 WHERE diskussion = ?', [$id]);
            self::tun("UPDATE diskussionen SET stand = 'fertig', ergebnis = ?, fertig_am = ?, fertig_name = ?, letzte = ? WHERE id = ?", [$ergebnis, time(), mb_substr($wer['name'], 0, 100), time(), $id]);
        });
    }

    public static function oeffnen(int $id, string $login, bool $vorlegen): void {
        self::transaktion(static function () use ($id, $login, $vorlegen): void { self::darf(self::muss($id), $login, $vorlegen); self::tun("UPDATE diskussionen SET stand = 'offen', fertig_am = 0 WHERE id = ?", [$id]); });
    }

    /** Ergebnis als Entwurf im Handbuch; ein zweiter Klick führt zum selben Dokument. */
    public static function alsDokument(int $id, array $wer): int {
        $d = self::muss($id);
        if ($d['stand'] !== 'fertig') throw new \InvalidArgumentException('Bitte zuerst mit einem Ergebnis abschließen.');
        if ((int)$d['dokument'] > 0 && Dokumente::dokument((int)$d['dokument'])) return (int)$d['dokument'];
        $absatz = static fn(string $t): string => implode('', array_map(static fn(string $a): string => '<p>' . nl2br(qm_h($a)) . '</p>', preg_split('/\n\n+/', $t) ?: []));
        $dok = Dokumente::anlegen(['titel' => $d['titel'], 'pruef_monate' => 12, 'inhalt' => '<h2>Ergebnis</h2>' . $absatz($d['ergebnis']) . ($d['text'] !== '' ? '<h2>Anlass</h2>' . $absatz($d['text']) : '')], $wer, 'diskussion:' . $id, einmal: true);
        self::tun('UPDATE diskussionen SET dokument = ? WHERE id = ?', [$dok, $id]);
        return $dok;
    }

    /** Als Thema für die nächste Teambesprechung vormerken, je Termin höchstens einmal. */
    public static function indieBesprechung(int $id, array $wer): bool {
        $d = self::offene($id);
        $titel = mb_substr('Diskussion: ' . $d['titel'], 0, 200);
        $b = (int)(Besprechung::naechste()['id'] ?? 0);
        if (self::tun('SELECT 1 FROM besprechung_themen WHERE besprechung = ? AND titel = ? AND weg = 0', [$b, $titel])->fetchColumn()) return false;
        Besprechung::vorschlagen($titel, $wer);
        return true;
    }

    public static function loeschen(int $id, string $login, bool $vorlegen): void {
        self::transaktion(static function () use ($id, $login, $vorlegen): void { if (!($d = self::eine($id))) return; self::darf($d, $login, $vorlegen); self::weg($id); });
    }

    private static function weg(int $id): void {
        Dateien::alleWeg('diskussion', $id);
        foreach (['umfrage_stimmen', 'umfrage_wahl'] as $t) self::tun("DELETE FROM $t WHERE umfrage IN (SELECT id FROM umfragen WHERE diskussion = ?)", [$id]);
        self::tun('DELETE FROM umfragen WHERE diskussion = ?', [$id]);
        self::tun('DELETE FROM diskussion_beitraege WHERE diskussion = ?', [$id]);
        self::tun('DELETE FROM diskussionen WHERE id = ?', [$id]);
    }

    public static function aufraeumen(?int $jetzt = null): void {
        $grenze = qm_modul()->fristen()->grenze('diskussionen', null, $jetzt);
        if ($grenze === null) return;
        $alt = self::tun("SELECT id FROM diskussionen WHERE stand = 'fertig' AND fertig_am < ?", [$grenze])->fetchAll(\PDO::FETCH_COLUMN);
        if ($alt) self::transaktion(static function () use ($alt): void { foreach ($alt as $id) self::weg((int)$id); });
    }
}
