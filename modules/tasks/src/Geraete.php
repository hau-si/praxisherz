<?php
declare(strict_types=1);
namespace KienzleTasks;

use InvalidArgumentException;

/** Gerätebuch: Geräte mit Wartungsintervall, nächster Fälligkeit, Ansprechpartner und den eingetragenen Wartungen. */
final class Geraete {
    /** Ab so vielen Tagen vor der Fälligkeit gilt ein Gerät als „bald fällig“. */
    public const BALD_TAGE = 30;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** Stufe (ok|warn|err|'') und Text zur nächsten Fälligkeit. @return array{0:string,1:string} */
    public static function faelligkeit(string $naechste, ?string $heute = null): array {
        if ($naechste === '') return ['', 'kein Termin'];
        $h = new \DateTimeImmutable($heute ?? date('Y-m-d'));
        $n = new \DateTimeImmutable($naechste);
        $tage = (int)$h->diff($n)->days;
        if ($n < $h) return ['err', 'überfällig seit ' . $tage . ($tage === 1 ? ' Tag' : ' Tagen')];
        if ($tage === 0) return ['warn', 'heute fällig'];
        if ($tage <= self::BALD_TAGE) return ['warn', 'in ' . $tage . ($tage === 1 ? ' Tag' : ' Tagen')];
        return ['ok', 'in Ordnung'];
    }

    /** @return list<array> aktive Geräte, Überfälliges zuerst; mit stufe und stufe_text */
    public static function liste(?string $heute = null): array {
        $out = self::pdo()->query('SELECT * FROM geraete WHERE aktiv = 1 ORDER BY naechste = \'\', naechste, name COLLATE NOCASE')->fetchAll();
        foreach ($out as &$g) [$g['stufe'], $g['stufe_text']] = self::faelligkeit((string)$g['naechste'], $heute);
        return $out;
    }

    public static function geraet(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM geraete WHERE id = ? AND aktiv = 1');
        $st->execute([$id]);
        $g = $st->fetch() ?: null;
        if ($g) [$g['stufe'], $g['stufe_text']] = self::faelligkeit((string)$g['naechste']);
        return $g;
    }

    /** @return list<array> */
    public static function wartungen(int $id): array {
        $st = self::pdo()->prepare('SELECT * FROM wartungen WHERE geraet = ? ORDER BY datum DESC, id DESC LIMIT 100');
        $st->execute([$id]);
        return $st->fetchAll();
    }

    public static function speichern(int $id, array $d): int {
        $w = [
            'name' => Aufgaben::zeile($d['name'] ?? '', 'Name des Geräts', 100),
            'standort' => Aufgaben::zeile($d['standort'] ?? '', 'Standort', 60, false),
            'seriennr' => Aufgaben::zeile($d['seriennr'] ?? '', 'Seriennummer', 60, false),
            'art' => Aufgaben::zeile($d['art'] ?? '', 'Art der Prüfung', 60, false),
            'monate' => (int)($d['monate'] ?? 0),
            'naechste' => Aufgaben::datum($d['naechste'] ?? '', 'Nächste Fälligkeit'),
            'firma' => Aufgaben::zeile($d['firma'] ?? '', 'Firma', 100, false),
            'kontakt' => Aufgaben::zeile($d['kontakt'] ?? '', 'Ansprechpartner', 100, false),
            'telefon' => Aufgaben::zeile($d['telefon'] ?? '', 'Telefon', 40, false),
            'email' => Aufgaben::zeile($d['email'] ?? '', 'E-Mail', 120, false),
            'notiz' => Aufgaben::zeile($d['notiz'] ?? '', 'Notiz', 300, false),
            'qm_dok' => max(0, min(999999999, (int)($d['qm_dok'] ?? 0))),
        ];
        if ($w['monate'] < 0 || $w['monate'] > 240) throw new InvalidArgumentException('Intervall: bitte 0 bis 240 Monate (0 = keine regelmäßige Wartung).');
        if ($w['email'] !== '' && !filter_var($w['email'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        if ($w['telefon'] !== '' && !preg_match('#^[0-9+ ()/-]{3,40}$#D', $w['telefon'])) throw new InvalidArgumentException('Telefon: nur Ziffern, Leerzeichen und + ( ) / -.');
        $p = self::pdo();
        if ($id > 0) {
            if (!self::geraet($id)) throw new InvalidArgumentException('Dieses Gerät gibt es nicht mehr.');
            $p->prepare('UPDATE geraete SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($w))) . ' WHERE id = ?')->execute([...array_values($w), $id]);
            return $id;
        }
        if ((int)$p->query('SELECT COUNT(*) FROM geraete WHERE aktiv = 1')->fetchColumn() >= 500) throw new InvalidArgumentException('Höchstens 500 Geräte.');
        $p->prepare('INSERT INTO geraete (' . implode(', ', array_keys($w)) . ') VALUES (' . implode(', ', array_fill(0, count($w), '?')) . ')')->execute(array_values($w));
        return (int)$p->lastInsertId();
    }

    /** Wartung eintragen: letzte = Datum, nächste = Datum + Intervall (ohne Intervall bleibt die nächste leer). */
    public static function wartung(int $id, string $datum, string $notiz, array $wer, ?int $zeit = null): void {
        $g = self::geraet($id);
        if (!$g) throw new InvalidArgumentException('Dieses Gerät gibt es nicht mehr.');
        $datum = Aufgaben::datum($datum, 'Datum der Wartung', true);
        if ($datum > date('Y-m-d', ($zeit ?? time()) + 86400)) throw new InvalidArgumentException('Das Datum der Wartung liegt in der Zukunft.');
        $notiz = Aufgaben::zeile($notiz, 'Notiz', 300, false);
        $naechste = (int)$g['monate'] > 0 ? (new \DateTimeImmutable($datum))->modify('+' . (int)$g['monate'] . ' months')->format('Y-m-d') : '';
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('INSERT INTO wartungen (geraet, datum, notiz, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $datum, $notiz, $wer['login'], $wer['name'], $zeit ?? time()]);
        // Nachgetragene ältere Wartungen ändern die Fälligkeit nicht.
        if ((string)$g['letzte'] <= $datum) $p->prepare('UPDATE geraete SET letzte = ?, naechste = ? WHERE id = ?')->execute([$datum, $naechste, $id]);
        $p->commit();
    }

    /** Gerät aus dem Buch nehmen; die Wartungen bleiben in der Datenbank. */
    public static function loeschen(int $id): void { self::pdo()->prepare('UPDATE geraete SET aktiv = 0 WHERE id = ?')->execute([$id]); }

    /** @return array{ueberfaellig:int,bald:int} */
    public static function zaehlung(?string $heute = null): array {
        $l = self::liste($heute);
        return ['ueberfaellig' => count(array_filter($l, fn($g) => $g['stufe'] === 'err')), 'bald' => count(array_filter($l, fn($g) => $g['stufe'] === 'warn'))];
    }

    /** @return list<array> letzte Wartungen aller Geräte */
    public static function verlauf(int $tage = 365): array {
        $st = self::pdo()->prepare('SELECT w.datum, w.notiz, w.name, g.name AS geraet FROM wartungen w JOIN geraete g ON g.id = w.geraet WHERE w.zeit >= ? ORDER BY w.datum DESC, w.id DESC LIMIT 300');
        $st->execute([time() - $tage * 86400]);
        return $st->fetchAll();
    }
}
