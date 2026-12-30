<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Wissen: Hintergrund und Neuigkeiten von außen mit Quelle, Prüfdatum und der Frage „Was heißt das für uns?“. Bewusst getrennt vom Handbuch:
 * Hier steht nichts Verbindliches. Wird daraus eine Regel, entsteht ein Dokumententwurf. Dazu die Legende der Markierungen in T2med
 * (die Symbole lädt die Praxis selbst hoch, mitgeliefert wird keines).
 */
final class Wissen {
    use Helfer;

    private const FORMULAR = ['titel', 'text', 'fuer_uns', 'quelle', 'link', 'pruefen'];
    public const MARKIERUNG = ['name', 'wann', 'weg', 'wer'];

    public const MAX_TEXT = 8000;
    /** So viele Tage gilt ein Beitrag als neu. */
    public const NEU_TAGE = 14;
    public const MAX_MARKIERUNGEN = 100;

    public static function einer(int $id): ?array { return self::tun('SELECT * FROM wissen WHERE id = ?', [$id])->fetch() ?: null; }
    private static function muss(int $id): array { return self::einer($id) ?? throw new \InvalidArgumentException('Der Beitrag ist nicht mehr da.'); }
    /** @return list<array> Neueste zuerst */
    public static function liste(): array { return self::tun('SELECT * FROM wissen ORDER BY angelegt DESC, id DESC')->fetchAll(); }
    public static function neu(array $w, ?int $jetzt = null): bool { return (int)$w['angelegt'] > ($jetzt ?? time()) - self::NEU_TAGE * 86400; }
    public static function faellig(array $w, ?string $heute = null): bool { return $w['pruefen'] !== '' && $w['pruefen'] <= ($heute ?? date('Y-m-d')); }

    /** Anlegen ($id = 0) oder ändern. */
    public static function speichern(int $id, array $p, array $wer): int {
        $w = [Befragung::zeile($p['titel'] ?? '', 150, 'Überschrift', true), self::mehrzeilig($p['text'] ?? '', self::MAX_TEXT, 'Text', true), self::mehrzeilig($p['fuer_uns'] ?? '', 2000, 'Was heißt das für uns?'),
            Befragung::zeile($p['quelle'] ?? '', 200, 'Quelle', true), self::adresse($p['link'] ?? ''), Befragung::datum($p['pruefen'] ?? '', 'Prüfen am')];
        return self::transaktion(static function () use ($id, $w, $p, $wer): int {
            if ($id > 0) {
                if (self::schonSo(self::muss($id), $w, $p['vorher'] ?? null)) return $id;
                self::tun('UPDATE wissen SET titel = ?, text = ?, fuer_uns = ?, quelle = ?, link = ?, pruefen = ?, geaendert = ?, geaendert_von = ? WHERE id = ?', [...$w, time(), mb_substr($wer['name'], 0, 100), $id]);
                return $id;
            }
            if ($da = self::gerade('wissen', ['titel' => $w[0], 'text' => $w[1]])) return $da;
            self::tun('INSERT INTO wissen (titel, text, fuer_uns, quelle, link, pruefen, name, angelegt, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$w, mb_substr($wer['name'], 0, 100), time(), time(), mb_substr($wer['name'], 0, 100)]);
            return self::neueId();
        });
    }

    /** Geprüft und noch richtig: nächste Prüfung in einem Jahr. */
    public static function geprueft(int $id, array $wer, ?string $heute = null): void {
        self::muss($id);
        self::tun('UPDATE wissen SET pruefen = ?, geaendert = ?, geaendert_von = ? WHERE id = ?', [date('Y-m-d', (int)strtotime(($heute ?? date('Y-m-d')) . ' +1 year')), time(), mb_substr($wer['name'], 0, 100), $id]);
    }

    public static function loeschen(int $id): void { self::tun('DELETE FROM wissen WHERE id = ?', [$id]); }

    /** Aus einem Beitrag eine verbindliche Regel machen: Entwurf im Handbuch mit Quelle; ein zweiter Klick führt zum selben Dokument. */
    public static function alsDokument(int $id, array $wer): int {
        $w = self::muss($id);
        $absatz = static fn(string $t): string => implode('', array_map(static fn(string $a): string => '<p>' . nl2br(qm_h($a)) . '</p>', preg_split('/\n\n+/', $t) ?: []));
        return Dokumente::anlegen(['titel' => $w['titel'], 'pruef_monate' => 12, 'inhalt' => '<h2>Unsere Regel</h2>' . ($w['fuer_uns'] !== '' ? $absatz($w['fuer_uns']) : '<p>[Was gilt bei uns?]</p>') . '<h2>Hintergrund</h2>' . $absatz($w['text'])
            . '<p>Quelle: ' . qm_h($w['quelle'] . ($w['link'] !== '' ? ', ' . $w['link'] : '')) . '</p>'], $wer, 'wissen:' . $id, einmal: true);
    }

    /** Zahl für Kachel und Hinweis. @return array{alle:int,neu:int,faellig:int} */
    public static function zahlen(?string $heute = null): array {
        $l = self::liste();
        return ['alle' => count($l), 'neu' => count(array_filter($l, static fn(array $w): bool => self::neu($w))), 'faellig' => count(array_filter($l, static fn(array $w): bool => self::faellig($w, $heute)))];
    }

    /** Fällige Prüfungen, nur mit dem Recht „schreiben“. @return list<array> */
    public static function hinweise(string $base, ?string $heute = null): array {
        $n = self::zahlen($heute)['faellig'];
        return $n > 0 ? [['titel' => $n === 1 ? '1 Wissensbeitrag zu prüfen' : $n . ' Wissensbeiträge zu prüfen', 'text' => 'Stimmt der Inhalt noch?', 'marke' => 'prüfen', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/wissen']] : [];
    }

    // ---- Markierungen in T2med ----------------------------------------------------------------------------------------------

    /** @return list<array> */
    public static function markierungen(): array { return self::tun('SELECT * FROM markierungen ORDER BY name COLLATE NOCASE, id')->fetchAll(); }
    public static function markierung(int $id): ?array { return self::tun('SELECT * FROM markierungen WHERE id = ?', [$id])->fetch() ?: null; }

    public static function markierungSpeichern(int $id, array $p): int {
        $w = [Befragung::zeile($p['name'] ?? '', 80, 'Name', true), self::mehrzeilig($p['wann'] ?? '', 500, 'Wann setzen?', true), self::mehrzeilig($p['weg'] ?? '', 500, 'Wann wieder entfernen?'), Befragung::zeile($p['wer'] ?? '', 120, 'Wer setzt sie?')];
        return self::transaktion(static function () use ($id, $w, $p): int {
            if ($id > 0) {
                if (self::schonSo(self::markierung($id) ?? throw new \InvalidArgumentException('Die Markierung ist nicht mehr da.'), $w, $p['vorher'] ?? null, self::MARKIERUNG)) return $id;
                self::tun('UPDATE markierungen SET name = ?, wann = ?, weg = ?, wer = ? WHERE id = ?', [...$w, $id]);
                return $id;
            }
            if (self::tun('SELECT 1 FROM markierungen WHERE name = ? COLLATE NOCASE', [$w[0]])->fetchColumn()) throw new \InvalidArgumentException('Eine Markierung mit diesem Namen gibt es schon.');
            if (count(self::markierungen()) >= self::MAX_MARKIERUNGEN) throw new \InvalidArgumentException('Höchstens ' . self::MAX_MARKIERUNGEN . ' Markierungen.');
            self::tun('INSERT INTO markierungen (name, wann, weg, wer) VALUES (?, ?, ?, ?)', $w);
            return self::neueId();
        });
    }

    public static function markierungWeg(int $id): void { self::transaktion(static function () use ($id): void { Dateien::alleWeg('markierung', $id); self::tun('DELETE FROM markierungen WHERE id = ?', [$id]); }); }
}
