<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Praxistage, Praxisurlaub und Quartal: Wann beginnt und endet „nach dem Praxisurlaub“, „am Quartalsanfang“ …? Gezählt werden nur Wochen und Tage, an denen die Praxis geöffnet hat.
 * Reine Rechnung; gemerkt sind nur beendete Schließungen (Tabelle praxisurlaube, Einstellung praxistage), weil das Paket der Basis sie weglässt: Ohne Merken gäbe es nie ein „nach dem Urlaub“,
 * und eine geschlossene erste Quartalswoche zählte im Nachhinein mit. $x = Zahl der Wochen, $tage = Zahl der Praxistage (geht vor, 0 = Wochen), $paket = Oeffnung::paket().
 */
final class Kalendertage {
    /** So viele Kalendertage muss die Praxis am Stück zu sein, Wochenenden und Feiertage daneben mitgezählt; Brückentag und langes Wochenende sind kein Urlaub. */
    public const URLAUB_MIN = 7;
    /** So viele Tage voraus sucht naechstes(). */
    public const VORAUS = 400;
    /** So viele Tage weit wird nach einem Praxistag gesucht. */
    private const SUCHE = 92;
    /** Beendete Urlaube bleiben so lange gemerkt: 20 Praxistage „danach“ können über den nächsten Urlaub hinweg reichen. */
    private const MERKEN = 100;
    /** Ob die Praxis offen war, bleibt ein Quartal lang gemerkt und steht schon vorher fest, falls die Pflege einmal ausfällt. */
    private const TAGE_ZURUECK = 100;
    private const TAGE_VORAUS = 31;

    /** @var array{paket:?array, stand:string, praxistag:array<string,bool>, war:array<string,int>, urlaube:?list<array{von:string,bis:string,nach:string}>, spannen:array<string,mixed>} Gerechnetes zu einem Paket, nur in diesem Prozess: Viele Wege fragen 366 Tage einzeln */
    private static array $merk = ['paket' => null, 'stand' => '', 'praxistag' => [], 'war' => [], 'urlaube' => null, 'spannen' => []];

    /** Gemerktes verwerfen, sobald es ein anderes Paket, ein anderer Tag oder älter als fünf Minuten ist */
    private static function bereit(array $paket): void {
        $stand = Zeit::heute() . '.' . intdiv(Zeit::jetzt(), 300) . '.' . Speicher::$data;
        if (self::$merk['paket'] === $paket && self::$merk['stand'] === $stand) return;
        $war = json_decode((string)(Speicher::zeile("SELECT wert FROM einstellungen WHERE name = 'praxistage'")['wert'] ?? ''), true);
        self::$merk = ['paket' => $paket, 'stand' => $stand, 'praxistag' => [], 'war' => is_array($war) ? $war : [], 'urlaube' => null, 'spannen' => []];
    }

    public static function vergessen(): void { self::$merk['paket'] = null; }

    /** Hat die Praxis an diesem Tag geöffnet? Ohne bekannte Sprechzeiten Montag bis Freitag. Vergangene Tage gelten so, wie sie damals waren. */
    public static function praxistag(string $tag, array $paket): bool {
        self::bereit($paket);
        return self::$merk['praxistag'][$tag] ??= $tag < Zeit::heute() && isset(self::$merk['war'][$tag]) ? (bool)self::$merk['war'][$tag] : self::offen($tag, $paket);
    }

    private static function offen(string $tag, array $paket): bool {
        $l = Oeffnung::tag($paket, $tag);
        return $l['zu'] === '' && ($l['sprech'] === null ? Zeit::wochentag($tag) < 6 : $l['sprech'] !== []);
    }

    /** Der $x-te Praxistag vor diesem Tag; ohne einen im nächsten Vierteljahr davor '' */
    public static function praxistageVorher(string $tag, int $x, array $paket): string {
        for ($i = 0; $x > 0 && $i < self::SUCHE; $i++) if (self::praxistag($tag = Zeit::plus($tag, -1), $paket)) $x--;
        return $x > 0 ? '' : $tag;
    }

    /** Erster Tag des Quartals, in dem $tag liegt; $plus Quartale weiter */
    private static function quartal(string $tag, int $plus = 0): string {
        $q = intdiv((int)substr($tag, 5, 2) - 1, 3) + $plus; $jahr = (int)substr($tag, 0, 4) + intdiv($q, 4);
        return sprintf('%04d-%02d-01', $jahr, $q % 4 * 3 + 1);
    }

    // ---- Zählen: ab einem Tag in eine Richtung, nur Tage und Wochen mit geöffneter Praxis --------------------------------

    /** Der $n-te Praxistag ab $tag (mitgezählt), $schritt 1 = vorwärts, -1 = rückwärts, nicht über $grenze hinaus; sind es weniger, der letzte gefundene. null = keiner */
    private static function zaehlen(string $tag, int $n, int $schritt, array $paket, string $grenze = ''): ?string {
        $o = null;
        for ($i = 0; $i < self::SUCHE && $n > 0 && ($grenze === '' || $tag !== Zeit::plus($grenze, $schritt)); $i++, $tag = Zeit::plus($tag, $schritt)) if (self::praxistag($tag, $paket)) { $o = $tag; $n--; }
        return $o;
    }

    /** Letzter Tag des $x-ten Blocks zu sieben Tagen ab $tag; ein Block ohne Praxistag zählt nicht. Nicht über $grenze hinaus. null = keiner */
    private static function bloecke(string $tag, int $x, int $schritt, array $paket, string $grenze = ''): ?string {
        $o = null;
        for ($i = 0; $i * 7 < self::SUCHE && $x > 0; $i++, $tag = Zeit::plus($tag, 7 * $schritt)) {
            $ende = Zeit::plus($tag, 6 * $schritt);
            if ($grenze !== '' && ($schritt > 0 ? $ende > $grenze : $ende < $grenze)) break;
            if (self::zaehlen($tag, 1, $schritt, $paket, $ende) !== null) { $o = $ende; $x--; }
        }
        return $o;
    }

    /** Wochen: vom ersten Tag des Quartals bis zum Sonntag der x-ten vollen Woche, in der offen ist. Tage: vom ersten bis zum n-ten Praxistag. @return array{von:string, bis:string}|null */
    private static function anfang(string $erster, int $x, int $tage, array $paket): ?array {
        $letzter = Zeit::plus(self::quartal($erster, 1), -1);
        if ($tage) return ($von = self::zaehlen($erster, 1, 1, $paket, $letzter)) !== null ? ['von' => $von, 'bis' => (string)self::zaehlen($von, $tage, 1, $paket, $letzter)] : null;
        $bis = self::bloecke(Zeit::plus($erster, (8 - Zeit::wochentag($erster)) % 7), $x, 1, $paket, $letzter);
        return $bis === null ? null : ['von' => $erster, 'bis' => $bis];
    }

    /** Wochen: vom Montag der x-ten vollen Woche von hinten, in der offen ist, bis zum letzten Tag. Tage: die n letzten Praxistage. @return array{von:string, bis:string}|null */
    private static function ende(string $erster, int $x, int $tage, array $paket): ?array {
        $letzter = Zeit::plus(self::quartal($erster, 1), -1);
        if ($tage) return ($bis = self::zaehlen($letzter, 1, -1, $paket, $erster)) !== null ? ['von' => (string)self::zaehlen($bis, $tage, -1, $paket, $erster), 'bis' => $bis] : null;
        $von = self::bloecke(Zeit::plus($letzter, -(Zeit::wochentag($letzter) % 7)), $x, -1, $paket, $erster);
        return $von === null ? null : ['von' => $von, 'bis' => $letzter];
    }

    // ---- Praxisurlaub ---------------------------------------------------------------------------------------------------

    /**
     * Praxisurlaube, früheste zuerst. Mehrere Schließungen ohne Praxistag dazwischen sind einer, wenn eine davon Urlaub ist; er zählt ab URLAUB_MIN Kalendertagen. Heutige und kommende immer frisch
     * aus dem Paket, Vergangenes aus der Tabelle. von und bis = erster und letzter Tag der Schließung, nach = erster Praxistag danach.
     * @return list<array{von:string, bis:string, nach:string}>
     */
    public static function urlaube(array $paket): array {
        self::bereit($paket);
        return self::$merk['urlaube'] ??= self::urlaubeRechnen($paket);
    }

    private static function urlaubeRechnen(array $paket): array {
        $heute = Zeit::heute(); $gestern = Zeit::plus($heute, -1);
        $zu = $quellen = [];
        foreach (is_array($paket['ereignisse'] ?? null) ? $paket['ereignisse'] : [] as $e) {
            if (!is_array($e) || in_array($e['art'] ?? '', ['sonder', 'feiertag'], true) || !empty($e['stunden']) || ($von = Zeit::tag($e['von'] ?? null)) === null || ($bis = Zeit::tag($e['bis'] ?? null)) === null || $bis < $von) continue;
            $zu[] = [$von, $bis];
            if (($e['art'] ?? '') === 'urlaub') $quellen[] = [$von, $bis, ''];
        }
        // Was davon schon vorbei ist: der Anfang eines laufenden Urlaubs (sein erster Teil fehlt vielleicht schon im Paket) und beendete
        foreach (Speicher::zeilen('SELECT von, bis, nach FROM praxisurlaube WHERE von < ?', [$heute]) as $z) $quellen[] = [(string)$z['von'], min((string)$z['bis'], $gestern), $z['bis'] < $heute && $z['nach'] < $heute ? (string)$z['nach'] : ''];
        $spannen = [];
        foreach ($quellen as [$von, $bis, $nach]) {
            // Von beiden Rändern weiter bis zum nächsten Praxistag; was die Tabelle „danach“ nennt, war sicher einer
            $a = $von; $b = $bis;
            for ($i = 0; $i < self::SUCHE && !self::praxistag($t = Zeit::plus($a, -1), $paket); $i++) $a = $t;
            for ($i = 0; $i < self::SUCHE && ($t = Zeit::plus($b, 1)) !== $nach && !self::praxistag($t, $paket); $i++) $b = $t;
            if ($i === self::SUCHE) $b = $bis;                                                              // kein Praxistag in Sicht: Es zählt der Tag danach
            $spannen[] = ['a' => $a, 'b' => $b, 'von' => $von, 'bis' => $bis];
        }
        usort($spannen, static fn(array $x, array $y): int => $x['a'] <=> $y['a']);
        $o = [];
        foreach ($spannen as $s) {
            foreach ($zu as [$von, $bis]) if ($von <= $s['b'] && $bis >= $s['a']) { $s['von'] = min($s['von'], $von); $s['bis'] = max($s['bis'], $bis); }
            $n = count($o) - 1;
            if ($n >= 0 && $s['a'] <= Zeit::plus($o[$n]['b'], 1)) $o[$n] = ['a' => $o[$n]['a'], 'b' => max($o[$n]['b'], $s['b']), 'von' => min($o[$n]['von'], $s['von']), 'bis' => max($o[$n]['bis'], $s['bis'])];
            else $o[] = $s;
        }
        $o = array_filter($o, static fn(array $s): bool => Zeit::abstand($s['a'], $s['b']) + 1 >= self::URLAUB_MIN);
        return array_values(array_map(static fn(array $s): array => ['von' => $s['von'], 'bis' => $s['bis'], 'nach' => Zeit::plus($s['b'], 1)], $o));
    }

    /** Ab dem ersten Praxistag nach diesem Urlaub. @return array{von:string, bis:string} */
    private static function spanneNach(array $u, int $x, int $tage, array $paket): array {
        return ['von' => $u['nach'], 'bis' => ($tage ? self::zaehlen($u['nach'], $tage, 1, $paket) : self::bloecke($u['nach'], $x, 1, $paket)) ?? $u['nach']];
    }

    /** Bis zum letzten Praxistag vor diesem Urlaub. @return array{von:string, bis:string} */
    private static function spanneVor(array $u, int $x, int $tage, array $paket): array {
        $l = self::praxistageVorher($u['von'], 1, $paket) ?: Zeit::plus($u['von'], -1);
        return ['von' => ($tage ? self::zaehlen($l, $tage, -1, $paket) : self::bloecke($l, $x, -1, $paket)) ?? $l, 'bis' => $l];
    }

    // ---- Regeln ---------------------------------------------------------------------------------------------------------

    /** Alle Spannen einer Regel rund um den Urlaub, früheste zuerst, oder die eine im Quartal ab $quartal. @return list<array{von:string, bis:string}> */
    private static function spannen(string $regel, int $x, int $tage, array $paket, string $quartal = ''): array {
        self::bereit($paket);
        return self::$merk['spannen']["$regel.$x.$tage.$quartal"] ??= match ($regel) {
            'nach_urlaub' => array_map(static fn(array $u): array => self::spanneNach($u, $x, $tage, $paket), self::urlaube($paket)),
            'vor_urlaub' => array_map(static fn(array $u): array => self::spanneVor($u, $x, $tage, $paket), self::urlaube($paket)),
            'quartal_anfang' => array_values(array_filter([self::anfang($quartal, $x, $tage, $paket)])),
            'quartal_ende' => array_values(array_filter([self::ende($quartal, $x, $tage, $paket)])),
            default => [],
        };
    }

    /** Liegt der Tag in dieser Regel (Zeitplan::WIEDER)? @return array{von:string, bis:string}|null dieses Eintreten, null = nein */
    public static function am(string $regel, string $tag, int $x, array $paket, int $tage = 0): ?array {
        $o = null;
        foreach (self::spannen($regel, $x, $tage, $paket, str_starts_with($regel, 'quartal') ? self::quartal($tag) : '') as $s) if ($tag >= $s['von'] && $tag <= $s['bis']) {
            $o = $s;
            if ($regel !== 'nach_urlaub') break;                                                            // nach zwei Urlauben hintereinander zählt der spätere, davor der nächste
        }
        return $o;
    }

    /** Jedes Eintreten dieser Regel, das noch nicht vorbei ist und spätestens an $bis beginnt, frühestes zuerst. @return list<array{von:string, bis:string}> */
    public static function alle(string $regel, int $x, array $paket, string $bis, int $tage = 0): array {
        $heute = Zeit::heute();
        $l = str_starts_with($regel, 'quartal') ? array_merge(...array_map(static fn(int $i): array => self::spannen($regel, $x, $tage, $paket, self::quartal($heute, $i)), range(0, 5))) : self::spannen($regel, $x, $tage, $paket);
        $o = [];
        foreach ($l as $s) if ($s['bis'] >= $heute && $s['von'] <= $bis) $o[$s['von']] = $s;             // zwei Urlaube Stoß an Stoß enden am selben Tag: ein Eintreten
        ksort($o);
        return array_values($o);
    }

    /** Das laufende oder nächste Eintreten, höchstens 400 Tage voraus; null = keines in Sicht. @return array{von:string, bis:string}|null */
    public static function naechstes(string $regel, int $x, array $paket, int $tage = 0): ?array { return self::alle($regel, $x, $paket, Zeit::plus(Zeit::heute(), self::VORAUS), $tage)[0] ?? null; }

    /** „1 Woche“, „3 Praxistage“ */
    public static function dauer(int $x, int $tage): string { return $tage ? ($tage === 1 ? '1 Praxistag' : $tage . ' Praxistage') : ($x === 1 ? '1 Woche' : $x . ' Wochen'); }

    /** „Mo 22. bis Fr 26. Februar“, „Mo 29. März bis Fr 2. April“, ein Tag „Mi 13. Januar“; das Jahr nur, wenn es nicht das laufende ist */
    public static function spanne(string $von, string $bis): string {
        $wt = static fn(string $t): string => ucfirst(array_keys(Zeit::TAGE)[Zeit::wochentag($t) - 1]) . ' ';
        $ende = $wt($bis) . Zeit::tagMonat($bis, substr($bis, 0, 4) !== substr(Zeit::heute(), 0, 4));
        if ($von === $bis) return $ende;
        return $wt($von) . (substr($von, 0, 7) === substr($bis, 0, 7) ? (int)substr($von, 8) . '.' : Zeit::tagMonat($von, substr($von, 0, 4) !== substr($bis, 0, 4))) . ' bis ' . $ende;
    }

    /** Wie spanne(), aber nur vom ersten bis zum letzten Praxistag darin */
    public static function praxisspanne(array $s, array $paket): string { return self::spanne(...self::praxisgrenzen($s, $paket)); }

    /** Erster und letzter Praxistag darin. @return array{0:string, 1:string} */
    public static function praxisgrenzen(array $s, array $paket): array {
        [$von, $bis] = [$s['von'], $s['bis']];
        while ($von < $bis && !self::praxistag($von, $paket)) $von = Zeit::plus($von, 1);
        while ($bis > $von && !self::praxistag($bis, $paket)) $bis = Zeit::plus($bis, -1);
        return [$von, $bis];
    }

    /**
     * Stündliche Pflege: Kommende und laufende Urlaube gelten, wie das Paket sie nennt (Gelöschtes fällt weg), beendete bleiben 100 Tage. Dazu, an welchen Tagen die Praxis offen war.
     * Leeres Paket (keine Verbindung) ändert nichts.
     */
    public static function merken(array $paket): void {
        if (!$paket) return;
        self::vergessen();
        $heute = Zeit::heute();
        $neu = array_values(array_map('array_values', array_filter(self::urlaube($paket), static fn(array $u): bool => $u['bis'] >= Zeit::plus($heute, -self::MERKEN))));
        $war = [];
        for ($i = -self::TAGE_ZURUECK; $i <= self::TAGE_VORAUS; $i++) $war[$t = Zeit::plus($heute, $i)] = (int)self::praxistag($t, $paket);
        $war = (string)json_encode($war);
        $alt = array_map('array_values', Speicher::zeilen('SELECT von, bis, nach FROM praxisurlaube ORDER BY von, bis'));
        $gleich = $war === (string)(Speicher::zeile("SELECT wert FROM einstellungen WHERE name = 'praxistage'")['wert'] ?? '');
        if ($alt === $neu && $gleich) return;                                                               // meistens: nichts zu schreiben
        Speicher::schreiben(static function () use ($neu, $war): void {
            Speicher::setzen('praxistage', $war);
            Speicher::tun('DELETE FROM praxisurlaube');
            foreach ($neu as [$von, $bis, $nach]) Speicher::tun('INSERT INTO praxisurlaube(ereignis, von, bis, nach) VALUES(?, ?, ?, ?)', [$von, $von, $bis, $nach]);
        });
        self::vergessen();
    }
}
