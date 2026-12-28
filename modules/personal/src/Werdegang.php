<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Abschnitte des Berufswegs einer Person (Tätigkeit, Elternzeit, Ausbildung …) und daraus der Beginn der Berufsjahre.
 * Jeder Abschnitt zählt ganz, zur Hälfte oder gar nicht; überschneiden sich Abschnitte, gilt für diese Tage der höhere Anteil.
 * Das Ergebnis ist ein gedachter Beginn: Stichtag minus angerechnete Zeit. Übernommen wird es nur auf Knopfdruck.
 */
final class Werdegang {
    /** Art → [Name, Vorgabe für den Anteil in Prozent] */
    public const ARTEN = [
        'beruf' => ['Tätigkeit im Beruf', 100], 'elternzeit' => ['Elternzeit', 50], 'elternteilzeit' => ['Teilzeit während der Elternzeit', 100],
        'ausbildung' => ['Ausbildung', 0], 'andere' => ['Andere Tätigkeit', 0], 'pause' => ['Unterbrechung', 0],
    ];
    public const ANTEILE = [100 => 'zählt ganz', 50 => 'zählt zur Hälfte', 0 => 'zählt nicht'];
    public const MAX = 40;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** @return list<array> Abschnitte einer Person, ältester zuerst */
    public static function liste(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT * FROM werdegang WHERE mitarbeiter = ? ORDER BY von, id');
        $st->execute([$mitarbeiter]);
        return array_map(static fn(array $z): array => ['id' => (int)$z['id'], 'mitarbeiter' => (int)$z['mitarbeiter'], 'art' => (string)$z['art'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'],
            'anteil' => (int)$z['anteil'], 'notiz' => (string)$z['notiz']], $st->fetchAll());
    }

    public static function anlegen(int $mitarbeiter, array $d, array $wer): int {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $art = is_string($d['art'] ?? null) ? $d['art'] : '';
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art des Abschnitts wählen.');
        $von = Personal::datum($d['von'] ?? '', 'Von', false);
        $bis = Personal::datum($d['bis'] ?? '', 'Bis');
        if ($bis !== '' && $bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        if ($von > date('Y-m-d')) throw new InvalidArgumentException('Der Beginn liegt in der Zukunft.');
        $a = is_string($d['anteil'] ?? null) ? $d['anteil'] : '';
        $anteil = $a === '' ? self::ARTEN[$art][1] : (ctype_digit($a) && isset(self::ANTEILE[(int)$a]) ? (int)$a : throw new InvalidArgumentException('Bitte wählen, wie der Abschnitt zählt.'));
        $notiz = Personal::zeile($d['notiz'] ?? '', 'Bemerkung', 80, true);
        if (count(self::liste($mitarbeiter)) >= self::MAX) throw new InvalidArgumentException('Mehr als ' . self::MAX . ' Abschnitte sind nicht möglich.');
        self::pdo()->prepare('INSERT INTO werdegang (mitarbeiter, art, von, bis, anteil, notiz) VALUES (?, ?, ?, ?, ?, ?)')->execute([$mitarbeiter, $art, $von, $bis, $anteil, $notiz]);
        $id = (int)self::pdo()->lastInsertId();
        Personal::merken($mitarbeiter, $wer, 'Abschnitt der Berufsjahre eingetragen');
        return $id;
    }

    public static function loeschen(int $id, array $wer): int {
        $st = self::pdo()->prepare('SELECT mitarbeiter FROM werdegang WHERE id = ?');
        $st->execute([$id]);
        $m = (int)$st->fetchColumn();
        if ($m < 1) return 0;
        self::pdo()->prepare('DELETE FROM werdegang WHERE id = ?')->execute([$id]);
        Personal::merken($m, $wer, 'Abschnitt der Berufsjahre gelöscht');
        return $m;
    }

    private static function tagNr(string $datum): int { return intdiv((new \DateTimeImmutable($datum . ' 00:00:00 UTC'))->getTimestamp(), 86400); }

    /**
     * Angerechnete Zeit bis zum Stichtag und der Beginn der Berufsjahre, der sich daraus ergibt.
     * @param list<array> $abschnitte
     * @return array{tage:float,beginn:string,text:string,zeilen:array<int,float>} beginn leer, wenn nichts zählt; zeilen = angerechnete Tage je Abschnitt (ohne Abgleich der Überschneidungen)
     */
    public static function rechnen(array $abschnitte, ?string $stichtag = null): array {
        $stichtag ??= date('Y-m-d');
        $ende = self::tagNr($stichtag) + 1;   // Abschnitte als halboffene Bereiche [von, bis + 1)
        $b = [];
        $zeilen = [];
        foreach ($abschnitte as $a) {
            $von = self::tagNr((string)$a['von']);
            $bis = min($ende, (string)$a['bis'] === '' ? $ende : self::tagNr((string)$a['bis']) + 1);
            $zeilen[(int)($a['id'] ?? 0)] = $bis > $von ? (float)(($bis - $von) * (int)$a['anteil'] / 100) : 0.0;
            if ($bis > $von && (int)$a['anteil'] > 0) $b[] = [$von, $bis, (int)$a['anteil']];
        }
        $grenzen = [];
        foreach ($b as [$von, $bis]) { $grenzen[$von] = true; $grenzen[$bis] = true; }
        ksort($grenzen);
        $grenzen = array_keys($grenzen);
        $tage = 0.0;
        for ($i = 0; $i + 1 < count($grenzen); $i++) {
            $hoch = 0;
            foreach ($b as [$von, $bis, $anteil]) if ($von <= $grenzen[$i] && $bis >= $grenzen[$i + 1]) $hoch = max($hoch, $anteil);
            $tage += ($grenzen[$i + 1] - $grenzen[$i]) * $hoch / 100;
        }
        if ($tage <= 0) return ['tage' => 0.0, 'beginn' => '', 'text' => '', 'zeilen' => $zeilen];
        $beginn = (new \DateTimeImmutable($stichtag))->modify('+1 day')->modify('-' . (int)round($tage) . ' days');
        $d = $beginn->diff((new \DateTimeImmutable($stichtag))->modify('+1 day'));
        $teile = array_filter([$d->y ? $d->y . ($d->y === 1 ? ' Jahr' : ' Jahre') : '', $d->m ? $d->m . ($d->m === 1 ? ' Monat' : ' Monate') : '', $d->d ? $d->d . ($d->d === 1 ? ' Tag' : ' Tage') : '']);
        return ['tage' => $tage, 'beginn' => $beginn->format('Y-m-d'), 'text' => implode(', ', $teile), 'zeilen' => $zeilen];
    }

    /** Setzt den berechneten Beginn in die Stammdaten. */
    public static function uebernehmen(int $mitarbeiter, array $wer): string {
        $beginn = self::rechnen(self::liste($mitarbeiter))['beginn'];
        if ($beginn === '') throw new InvalidArgumentException('Es ist noch kein Abschnitt eingetragen, der zählt.');
        self::setzen($mitarbeiter, $beginn, $wer);
        return $beginn;
    }

    /** Beginn der Berufsjahre aus „in Stufe … seit …“. */
    public static function ausStufe(int $mitarbeiter, array $d, array $wer): string {
        $t = Tarif::fuerPerson($mitarbeiter);
        $s = is_string($d['stufe'] ?? null) && ctype_digit($d['stufe']) ? (int)$d['stufe'] : -1;
        if (!isset($t['stufen'][$s])) throw new InvalidArgumentException('Bitte die Stufe wählen.');
        $seit = Personal::datum($d['seit'] ?? '', 'In dieser Stufe seit', false);
        $beginn = Tarif::beginnAusStufe($t, $s, $seit);
        self::setzen($mitarbeiter, $beginn, $wer);
        return $beginn;
    }

    private static function setzen(int $mitarbeiter, string $beginn, array $wer): void {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE mitarbeiter SET berufsjahre_ab = ? WHERE id = ?')->execute([$beginn, $mitarbeiter]);
        Personal::merken($mitarbeiter, $wer, 'Beginn der Berufsjahre berechnet');
    }
}
