<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Freie Zeiten einer Terminart, die andere ab einigen Praxistagen vorher nutzen dürfen (terminarten.reserve_tage, Tabelle reserve_fuer). Danach gehören sie beiden: Wer zuerst kommt, bekommt sie.
 * Geliehenes wird nicht weitergegeben. Beide brauchen dieselbe Person, und vergeben wird nur bei ihr; oder beide brauchen keine, sondern denselben Arbeitsplatz. Der Termin merkt sich, dass er auf einer solchen Zeit liegt (termine.reserve).
 */
final class Abgeben {
    /** Praxistage vorher → Wortlaut; null (nicht eingestellt) = nein */
    public const TAGE = [0 => 'am selben Tag', 1 => '1 Praxistag vorher', 2 => '2 Praxistage vorher', 3 => '3 Praxistage vorher', 5 => '5 Praxistage vorher', 10 => '10 Praxistage vorher'];

    /** Terminarten, die an diese abgeben und eingeschaltet sind. @return list<array<string,mixed>> */
    public static function geber(string $art): array { return Speicher::zeilen('SELECT t.* FROM reserve_fuer r JOIN terminarten t ON t.kennung = r.terminart WHERE r.an = ? AND t.aktiv = 1 AND t.reserve_tage IS NOT NULL ORDER BY t.pos, t.name, t.kennung', [$art]); }

    /** Wer bekommt etwas von dieser Terminart? @return list<string> */
    public static function an(string $art): array { return array_column(Speicher::zeilen('SELECT r.an FROM reserve_fuer r JOIN terminarten t ON t.kennung = r.an WHERE r.terminart = ? ORDER BY t.pos, t.name, t.kennung', [$art]), 'an'); }

    /** Ab welchem Tag dürfen andere die Zeiten dieses Tages nutzen? null = nie. $a = Zeile aus terminarten */
    public static function offenAb(array $a, string $tag, array $paket): ?string { return $a['reserve_tage'] === null ? null : ((int)$a['reserve_tage'] === 0 ? $tag : (Kalendertage::praxistageVorher($tag, (int)$a['reserve_tage'], $paket) ?: null)); }

    /** Personen, die beide Terminarten brauchen; null = beide brauchen keine, sondern denselben Arbeitsplatz, [] = es geht nicht. @return list<int>|null */
    private static function gemeinsam(string $von, string $an): ?array {
        [$a, $b] = [Ressourcen::bedarf($von), Ressourcen::bedarf($an)];
        return !$a['personen'] && !$b['personen'] && $a['platz'] === $b['platz'] ? null : array_values(array_intersect($b['personen'], $a['personen']));
    }

    /** Kann $an die Zeiten von $von nutzen? '' = ja, sonst „braucht Dr. Beispiel, hier ist MFA eingeteilt“ */
    public static function moeglich(string $von, string $an): string {
        if (self::gemeinsam($von, $an) !== []) return '';
        [$braucht, $hier] = array_map(static fn(array $b): array => Ressourcen::namen($b['personen'] ?: [$b['platz']]), [Ressourcen::bedarf($an), Ressourcen::bedarf($von)]);
        return 'braucht ' . implode(' oder ', $braucht) . ', hier ' . (count($hier) > 1 ? 'sind ' : 'ist ') . Ressourcen::und($hier) . ' eingeteilt';
    }

    /**
     * Geliehene Zeiträume an diesem Tag, wie Zeitplan::vonPlan() ohne Höchstzahl je Zeitraum, dazu geliehen = Name und quelle = Kennung der abgebenden Terminart, nur = Personen, frei_halten = was dort Luft ist oder
     * wegen Unterbesetzung wegfällt. Die eigenen Zeiten ($eigene) sind schon abgezogen. id ist negativ und für jedes Teilstück eine andere. @param list<array<string,mixed>> $eigene @return list<array<string,mixed>>
     */
    public static function fenster(string $art, string $tag, array $paket, array $eigene): array {
        $o = [];
        $weg = array_map(static fn(array $f): array => [$f['von'], $f['bis']], $eigene);
        foreach (self::geber($art) as $a) {
            $von = (string)$a['kennung'];
            if ($von === $art || ($ab = self::offenAb($a, $tag, $paket)) === null || $ab > Zeit::heute() || ($leute = self::gemeinsam($von, $art)) === []) continue;
            $plan = Zeitplan::fuer($von, $tag, $paket);
            $bleibt = Besetzung::bleibt($a, $tag, $plan['regel']);
            foreach (Zeitplan::vonPlan($plan['plan'], $von, Zeit::wochentag($tag)) as $f) {
                $nur = $f['ressource'] && $leute !== null ? array_values(array_intersect($leute, [$f['ressource']])) : $leute;
                if ($nur === []) continue;
                $halten = [];
                foreach (Zeitplan::beginne($a, [[$f['von'], $f['bis']]]) as $m) if ($knapp = Besetzung::gestrichen($a, $bleibt, $f['von'], $m)) $halten[] = [$m, $m + (int)$a['dauer'], Frei::KNAPP]; elseif (Frei::istLuft($a, $f['von'], $f['bis'], $m)) $halten[] = [$m, $m + (int)$a['dauer'], Frei::LUFT];
                foreach (self::ohne([$f['von'], $f['bis']], $weg) as [$x, $y])
                    $o[] = ['id' => -($f['id'] * 1440 + $x), 'ressource' => 0, 'nur' => $nur, 'von' => $x, 'bis' => $y, 'hoechstens' => null, 'geliehen' => (string)$a['name'], 'quelle' => $von, 'frei_halten' => $halten];
            }
            // Dieselbe Zeit von zwei Terminarten wäre nur doppelt; bei Personen mit eigenen Zeiten dürfen sie sich überschneiden
            $weg = [...$weg, ...array_map(static fn(array $f): array => [$f['von'], $f['bis']], $o)];
        }
        return $o;
    }

    /** Was bleibt von einem Zeitraum, wenn man andere abzieht? @param array{0:int,1:int} $z @param list<array{0:int,1:int}> $weg @return list<array{0:int,1:int}> */
    private static function ohne(array $z, array $weg): array {
        $o = [$z];
        foreach ($weg as [$von, $bis]) {
            $neu = [];
            foreach ($o as [$x, $y]) if ($bis <= $x || $von >= $y) $neu[] = [$x, $y]; else { if ($von > $x) $neu[] = [$x, $von]; if ($bis < $y) $neu[] = [$bis, $y]; }
            $o = $neu;
        }
        return $o;
    }

    /** Angaben prüfen; auch für die Vorschau. @return array{tage:?int, an:list<string>} */
    public static function lesen(string $art, array $in): array {
        $t = $in['reserve_tage'] ?? '';
        if ($t === '') return ['tage' => null, 'an' => []];
        if (!is_string($t) || !ctype_digit($t) || !isset(self::TAGE[(int)$t])) throw new \InvalidArgumentException('Bitte wählen, ab wann andere die freien Zeiten nutzen dürfen.');
        $an = [];
        foreach (Terminarten::liste(false) as $a) if (in_array($a['kennung'], is_array($in['an'] ?? null) ? $in['an'] : [], true) && $a['kennung'] !== $art) {
            if (($warum = self::moeglich($art, (string)$a['kennung'])) !== '') throw new \InvalidArgumentException($a['name'] . ' ' . $warum . '.');
            $an[] = (string)$a['kennung'];
        }
        if (!$an) throw new \InvalidArgumentException('Bitte wählen, welche Terminarten die freien Zeiten nutzen dürfen.');
        return ['tage' => (int)$t, 'an' => $an];
    }

    /** Vergebene Termine bleiben, auch wenn danach nichts mehr abgegeben wird. */
    public static function speichern(string $art, array $in): void {
        Speicher::schreiben(static function () use ($art, $in): void {
            $n = self::lesen($art, $in);
            if (!Speicher::tun('UPDATE terminarten SET reserve_tage = CAST(? AS INTEGER) WHERE kennung = ?', [$n['tage'], $art])) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
            Speicher::tun('DELETE FROM reserve_fuer WHERE terminart = ?', [$art]);
            foreach ($n['an'] as $an) Speicher::tun('INSERT INTO reserve_fuer(terminart, an) VALUES(?, ?)', [$art, $an]);
        });
    }

    /** Für die Liste der Einstellungen: „ab 3 Praxistagen vorher an Akuttermin“ */
    public static function wert(array $a): string {
        $namen = array_column(Terminarten::liste(false), 'name', 'kennung');
        $an = array_map(static fn(string $x): string => (string)($namen[$x] ?? ''), self::an((string)$a['kennung']));
        if ($a['reserve_tage'] === null || !$an) return 'nein';
        $n = (int)$a['reserve_tage'];
        return ($n === 0 ? 'am selben Tag' : 'ab ' . $n . ($n === 1 ? ' Praxistag' : ' Praxistagen') . ' vorher') . ' an ' . Ressourcen::und($an);
    }

    /** Der nächste Tag mit Zeiten dieser Terminart, an dem das Abgeben noch bevorsteht, in Worten. @param array{tage:?int, an:list<string>} $n lesen() @return array{0:string, 1:string, 2:string} davor, fett, danach */
    public static function satz(array $a, array $n, array $paket): array {
        $namen = array_column(Terminarten::liste(false), 'name', 'kennung');
        $an = Ressourcen::und(array_map(static fn(string $x): string => (string)$namen[$x], $n['an']));
        $verb = count($n['an']) > 1 ? 'dürfen sie auch ' : 'darf sie auch ';
        $a = ['reserve_tage' => $n['tage']] + $a; $heute = Zeit::heute();
        for ($i = 0, $tag = $heute; $i < 60; $i++, $tag = Zeit::plus($tag, 1)) {
            $ab = self::offenAb($a, $tag, $paket);
            if ($ab === null || $ab <= $heute || Oeffnung::tag($paket, $tag)['zu'] !== '' || !($z = Zeitplan::fenster((string)$a['kennung'], $tag, $paket))) continue;
            $zahl = count(array_unique(Zeitplan::beginne($a, array_map(static fn(array $f): array => [$f['von'], $f['bis']], $z))));
            if ($zahl) return [Kalendertage::spanne($tag, $tag) . ': ' . ($zahl === 1 ? '1 Zeit bleibt' : $zahl . ' Zeiten bleiben') . ' bis ' . Kalendertage::spanne(Zeit::plus($ab, -1), Zeit::plus($ab, -1)) . ' nur für ' . Terminarten::mehrzahl((string)$a['name']) . '. Ab ' . Kalendertage::spanne($ab, $ab) . ' ' . $verb, $an, ' nutzen.'];
        }
        return ['', '', ''];
    }
}
