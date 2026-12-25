<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Praxistage, Praxisurlaub und Quartal: Wann beginnt und endet „nach dem Praxisurlaub“, „am Quartalsanfang“ …? Reine Rechnung, nur der Praxisurlaub ist in der Tabelle praxisurlaube
 * gemerkt: Das Paket der Basis lässt beendete Schließungen weg, und ohne Merken gäbe es nie ein „nach dem Urlaub“. $x = Zahl der Wochen, $paket = Oeffnung::paket().
 */
final class Kalendertage {
    /** Kürzere Schließungen (Brückentag) lösen nichts aus. */
    public const URLAUB_MIN = 5;
    /** So viele Tage voraus sucht naechstes(). */
    public const VORAUS = 400;
    /** Beendete Urlaube bleiben so lange gemerkt; vier Wochen „danach“ reichen höchstens knapp zwei Monate. */
    private const MERKEN = 60;

    /** Hat die Praxis an diesem Tag geöffnet? Ohne bekannte Sprechzeiten Montag bis Freitag. */
    public static function praxistag(string $tag, array $paket): bool {
        $l = Oeffnung::tag($paket, $tag);
        return $l['zu'] === '' && ($l['sprech'] === null ? Zeit::wochentag($tag) < 6 : $l['sprech'] !== []);
    }

    /** Der $x-te Praxistag vor diesem Tag; ohne einen im nächsten Vierteljahr davor '' */
    public static function praxistageVorher(string $tag, int $x, array $paket): string {
        for ($i = 0; $x > 0 && $i < 92; $i++) if (self::praxistag($tag = Zeit::plus($tag, -1), $paket)) $x--;
        return $x > 0 ? '' : $tag;
    }

    /** Erster Tag des Quartals, in dem $tag liegt; $plus Quartale weiter */
    private static function quartal(string $tag, int $plus = 0): string {
        $q = intdiv((int)substr($tag, 5, 2) - 1, 3) + $plus; $jahr = (int)substr($tag, 0, 4) + intdiv($q, 4);
        return sprintf('%04d-%02d-01', $jahr, $q % 4 * 3 + 1);
    }

    /** Vom ersten Tag des Quartals bis zum Sonntag der x-ten vollen Woche. @return array{von:string, bis:string} */
    private static function anfang(string $erster, int $x): array {
        return ['von' => $erster, 'bis' => Zeit::plus($erster, (8 - Zeit::wochentag($erster)) % 7 + 7 * $x - 1)];
    }

    /** Vom Montag der x-ten vollen Woche vor dem letzten Sonntag im Quartal bis zum letzten Tag. @return array{von:string, bis:string} */
    private static function ende(string $erster, int $x): array {
        $letzter = Zeit::plus(self::quartal($erster, 1), -1);
        return ['von' => Zeit::plus($letzter, 1 - Zeit::wochentag($letzter) % 7 - 7 * $x), 'bis' => $letzter];
    }

    private static function darin(string $tag, array $s): ?array { return $tag >= $s['von'] && $tag <= $s['bis'] ? $s : null; }

    /** @return array{von:string, bis:string}|null null = der Tag liegt nicht darin */
    public static function quartalsanfang(string $tag, int $x): ?array { return self::darin($tag, self::anfang(self::quartal($tag), $x)); }
    /** @return array{von:string, bis:string}|null */
    public static function quartalsende(string $tag, int $x): ?array { return self::darin($tag, self::ende(self::quartal($tag), $x)); }

    /**
     * Praxisurlaube, früheste zuerst: ganztägig, mindestens fünf Kalendertage. Heutige und kommende immer frisch aus dem Paket, beendete aus der Tabelle. nach = erster Praxistag danach.
     * @return list<array{von:string, bis:string, nach:string}>
     */
    public static function urlaube(array $paket): array {
        $o = [];
        foreach (Speicher::zeilen('SELECT ereignis, von, bis, nach FROM praxisurlaube WHERE bis < ?', [Zeit::heute()]) as $z) $o[(string)$z['ereignis']] = ['von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'nach' => (string)$z['nach']];
        foreach (self::ausPaket($paket) as $id => $u) $o[$id] = $u + ['nach' => ''];
        // Beendete Schließungen kennt das Paket nicht mehr: War der erste Praxistag gestern noch nicht da, kann er frühestens heute sein
        foreach ($o as &$u) if ($u['nach'] === '' || $u['nach'] >= Zeit::heute()) $u['nach'] = self::danach($u['nach'] === '' ? $u['bis'] : max($u['bis'], Zeit::plus(Zeit::heute(), -1)), $paket);
        unset($u);
        usort($o, static fn(array $a, array $b): int => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
        return $o;
    }

    /** @return array<string, array{von:string, bis:string}> Kennung → Zeitraum */
    private static function ausPaket(array $paket): array {
        $o = [];
        foreach (is_array($paket['ereignisse'] ?? null) ? $paket['ereignisse'] : [] as $e) {
            if (!is_array($e) || ($e['art'] ?? '') !== 'urlaub' || !empty($e['stunden']) || ($von = Zeit::tag($e['von'] ?? null)) === null || ($bis = Zeit::tag($e['bis'] ?? null)) === null) continue;
            if (Zeit::abstand($von, $bis) + 1 >= self::URLAUB_MIN) $o[is_string($e['id'] ?? null) && $e['id'] !== '' ? mb_substr($e['id'], 0, 60) : "$von.$bis"] = ['von' => $von, 'bis' => $bis];
        }
        return $o;
    }

    /** Erster Praxistag nach $bis; ohne einen im nächsten Vierteljahr der Tag danach */
    private static function danach(string $bis, array $paket): string {
        for ($i = 1; $i <= 92; $i++) if (self::praxistag($tag = Zeit::plus($bis, $i), $paket)) return $tag;
        return Zeit::plus($bis, 1);
    }

    /** 7 · x Kalendertage ab dem ersten Praxistag nach diesem Urlaub */
    private static function spanneNach(array $u, int $x): array { return ['von' => $u['nach'], 'bis' => Zeit::plus($u['nach'], 7 * $x - 1)]; }
    /** 7 · x Kalendertage bis einschließlich letztem Praxistag vor diesem Urlaub */
    private static function spanneVor(array $u, int $x, array $paket): array { $l = self::praxistageVorher($u['von'], 1, $paket) ?: Zeit::plus($u['von'], -1); return ['von' => Zeit::plus($l, 1 - 7 * $x), 'bis' => $l]; }

    /** @return array{von:string, bis:string}|null */
    public static function nachUrlaub(string $tag, int $x, array $paket): ?array {
        $o = null;
        foreach (self::urlaube($paket) as $u) $o = self::darin($tag, self::spanneNach($u, $x)) ?? $o;         // zwei hintereinander: der spätere zählt
        return $o;
    }

    /** @return array{von:string, bis:string}|null */
    public static function vorUrlaub(string $tag, int $x, array $paket): ?array {
        foreach (self::urlaube($paket) as $u) if (Zeit::abstand($tag, $u['von']) <= 7 * $x + 92 && ($s = self::darin($tag, self::spanneVor($u, $x, $paket)))) return $s;
        return null;
    }

    /** Jedes Eintreten dieser Regel, das noch nicht vorbei ist und spätestens an $bis beginnt, frühestes zuerst. @return list<array{von:string, bis:string}> */
    public static function alle(string $regel, int $x, array $paket, string $bis): array {
        $heute = Zeit::heute();
        $l = match ($regel) {
            'nach_urlaub' => array_map(static fn(array $u): array => self::spanneNach($u, $x), self::urlaube($paket)),
            'vor_urlaub' => array_map(static fn(array $u): array => self::spanneVor($u, $x, $paket), self::urlaube($paket)),
            'quartal_anfang' => array_map(static fn(int $i): array => self::anfang(self::quartal($heute, $i), $x), range(0, 5)),
            'quartal_ende' => array_map(static fn(int $i): array => self::ende(self::quartal($heute, $i), $x), range(0, 5)),
            default => [],
        };
        $o = [];
        foreach ($l as $s) if ($s['bis'] >= $heute && $s['von'] <= $bis) $o[$s['von']] = $s;             // zwei Urlaube Stoß an Stoß enden am selben Tag: ein Eintreten
        ksort($o);
        return array_values($o);
    }

    /** Das laufende oder nächste Eintreten, höchstens 400 Tage voraus; null = keines in Sicht. @return array{von:string, bis:string}|null */
    public static function naechstes(string $regel, int $x, array $paket): ?array { return self::alle($regel, $x, $paket, Zeit::plus(Zeit::heute(), self::VORAUS))[0] ?? null; }

    /** „Mo 22. bis Fr 26. Februar“, „Mo 29. März bis Fr 2. April“, ein Tag „Mi 13. Januar“; das Jahr nur, wenn es nicht das laufende ist */
    public static function spanne(string $von, string $bis): string {
        $wt = static fn(string $t): string => ucfirst(array_keys(Zeit::TAGE)[Zeit::wochentag($t) - 1]) . ' ';
        $ende = $wt($bis) . Zeit::tagMonat($bis, substr($bis, 0, 4) !== substr(Zeit::heute(), 0, 4));
        if ($von === $bis) return $ende;
        return $wt($von) . (substr($von, 0, 7) === substr($bis, 0, 7) ? (int)substr($von, 8) . '.' : Zeit::tagMonat($von, substr($von, 0, 4) !== substr($bis, 0, 4))) . ' bis ' . $ende;
    }

    /** Wie spanne(), aber nur vom ersten bis zum letzten Praxistag darin */
    public static function praxisspanne(array $s, array $paket): string {
        [$von, $bis] = [$s['von'], $s['bis']];
        while ($von < $bis && !self::praxistag($von, $paket)) $von = Zeit::plus($von, 1);
        while ($bis > $von && !self::praxistag($bis, $paket)) $bis = Zeit::plus($bis, -1);
        return self::spanne($von, $bis);
    }

    /**
     * Stündliche Pflege: Kommende und laufende Urlaube gelten, wie das Paket sie nennt (Gelöschtes fällt weg), beendete bleiben 60 Tage.
     * Leeres Paket (keine Verbindung) ändert nichts.
     */
    public static function merken(array $paket): void {
        if (!$paket) return;
        $heute = Zeit::heute();
        $neu = [];
        foreach (self::urlaube($paket) as $u) $neu[$u['von'] . $u['bis']] = [$u['von'], $u['bis'], $u['nach']];
        $neu = array_values($neu);
        $ids = [];
        foreach (self::ausPaket($paket) as $id => $u) $ids[$u['von'] . $u['bis']] = $id;
        $alt = array_map('array_values', Speicher::zeilen('SELECT von, bis, nach FROM praxisurlaube ORDER BY von, bis'));
        if ($alt === $neu && !Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube WHERE bis < ?', [Zeit::plus($heute, -self::MERKEN)])) return;      // meistens: nichts zu schreiben
        Speicher::schreiben(static function () use ($heute, $neu, $ids): void {
            Speicher::tun('DELETE FROM praxisurlaube WHERE bis >= ? OR bis < ?', [$heute, Zeit::plus($heute, -self::MERKEN)]);
            foreach ($neu as [$von, $bis, $nach]) {
                if (isset($ids[$von . $bis])) Speicher::tun('INSERT OR REPLACE INTO praxisurlaube(ereignis, von, bis, nach) VALUES(?, ?, ?, ?)', [$ids[$von . $bis], $von, $bis, $nach]);
                else Speicher::tun('UPDATE praxisurlaube SET nach = ? WHERE von = ? AND bis = ?', [$nach, $von, $bis]);
            }
        });
    }
}
