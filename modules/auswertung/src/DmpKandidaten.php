<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wen man auf ein Behandlungsprogramm ansprechen könnte: nur aus schon gesicherten Diagnosen, nur für Programme, die ein Arzt der Praxis macht, und immer als Frage. Ob die Voraussetzungen erfüllt sind, prüft der Arzt. Kandidaten werden nie von selbst angeschrieben.
 * Diagnosen, Altersgrenzen und was sich ausschließt, stehen im Regelpaket (Abschnitt „dmp_programme“).
 */
final class DmpKandidaten {
    /** So viele Kontakte und so viele Quartale mit gesicherter Diagnose in den letzten vier Quartalen */
    public const KONTAKTE = 2;
    public const QUARTALE = 2;
    /** Termin in so vielen Tagen oder zuletzt da vor höchstens so vielen: steht oben, weil man ihn ohnehin sieht */
    public const BALD = 14;
    /** Gruppen in ihrer Reihenfolge */
    public const GRUPPEN = ['wieder' => 'Wieder einschreiben?', 'frueher' => 'Früher im Programm', 'neu' => 'Neu ansprechen'];
    public const DAZU = 'Ob die Voraussetzungen erfüllt sind, prüft der Arzt. Vielleicht nimmt der Patient schon in einer anderen Praxis teil.';

    /**
     * Tatsachen zu einem gelieferten Patienten, ohne Urteil; null = keine passende gesicherte Diagnose. @param array<string,array<string,mixed>> $programme Regelwerk::dmpProgramme
     * @return ?array{nr:string, dx:array<string,array{q:list<string>, d:bool}>, k:array<string,int>, kasse:string, tag:string, termin:string} dx = Programm → Quartale mit gesicherter Diagnose, Dauerdiagnose; k = Kontakte je Quartal; kasse = letztes Quartal mit EBM oder HZV
     */
    public static function kurz(array $p, array $programme): ?array {
        static $m = [], $fuer = null; if ($fuer !== $programme) { $fuer = $programme; $m = []; }
        $zu = static function (string $code) use (&$m, $programme): array { return $m[$code] ??= array_values(array_filter(array_keys($programme), static fn(string $n): bool => Patientenhinweise::icd($code, $programme[$n]['icd']))); };
        $dx = []; $kasse = $tag = ''; $dauer = [];
        foreach ($p['faelle'] as $f) {
            if ($f['b'] !== 'goae') { $kasse = max($kasse, $f['q']); foreach ($f['d'] as [$c, $s]) if ($s === 'G') foreach ($zu($c) as $n) $dx[$n][$f['q']] = true; }
            foreach ($f['l'] as $e) $tag = max($tag, $e[0]);
        }
        foreach ($p['dauer'] ?? [] as [$c, $s]) if ($s === 'G') foreach ($zu($c) as $n) { $dauer[$n] = true; $dx[$n] ??= []; }
        if (!$dx) return null;
        foreach ($dx as $n => $q) { krsort($q); $dx[$n] = ['q' => array_map(strval(...), array_keys($q)), 'd' => isset($dauer[$n])]; }
        ksort($dx); return ['nr' => (string)$p['nr'], 'dx' => $dx, 'k' => Dmp::kontakte($p), 'kasse' => $kasse, 'tag' => $tag, 'termin' => (string)($p['naechster_termin'] ?? '')];
    }

    /** Programme, die nach den Diagnosen, dem Alter und den Kontakten infrage kommen, noch ohne Blick auf Teilnahme und Vermerke. @param array<string,mixed> $x aus kurz() @param ?array<string,mixed> $person geburt und geschlecht aus dem Verzeichnis @return list<string> */
    public static function passend(array $x, ?array $person, array $programme, string $q, array $kinder = []): array {
        $ab = Quartal::minus($q, 3); $n = 0; foreach ($x['k'] as $w => $z) if ($w >= $ab) $n += $z; if ($n < self::KONTAKTE || $x['kasse'] < $ab) return [];
        $alter = Personen::alter($person['geburt'] ?? ''); $g = $person['geschlecht'] ?? ''; if ($alter === null) return [];
        $aus = [];
        foreach ($x['dx'] as $p => $d) {
            $r = $programme[$p] ?? null; if ($r === null || !($d['d'] || count(array_filter($d['q'], static fn(string $w): bool => $w >= $ab)) >= self::QUARTALE)) continue;
            if (!in_array($g, ['female', 'male'], true) && (isset($r['frauen_ab']) || isset($r['maenner_ab']))) continue;      // die Grenze hängt am Geschlecht, und das ist nicht bekannt
            $min = max($r['alter_ab'] ?? 0, $g === 'female' ? $r['frauen_ab'] ?? 0 : ($g === 'male' ? $r['maenner_ab'] ?? 0 : 0), isset($kinder[$p]) ? 0 : $r['erwachsen_ab'] ?? 0); if ($alter >= $min) $aus[] = (string)$p;
        }
        return $aus;
    }

    /**
     * Die Kandidaten, zuletzt Dagewesene und wer bald kommt zuerst. $je = Zustände je Patient im DMP (DmpDaten::je); $nur = nur diese Kennung.
     * @return list<array{kennung:string, nr:string, gruppe:string, fragen:list<array{p:list<string>, text:string, dazu:string, pruefen:list<string>}>, stand:string, gefragt:?array, tag:string, termin:string, bald:bool, versteckt:string, weiter:?array}>
     *   stand = '' | moechte | abgelehnt (vor einem Jahr) | ueberlegt (die Zeit ist um); versteckt = '' | nein | ueberlegt | weg (nicht mehr bei uns): zählt dann nicht und steht nur mit dem Filter da; weiter = steht seitdem auf der Anrufliste
     */
    public static function liste(\PraxisherzModul $k, array $je, ?string $nur = null): array {
        $q = Quartal::laufend(); $heute = Quartal::heute(); $programme = Regelwerk::dmpProgramme($q); $teil = Qualifikationen::programme(); $immer = DmpMerker::alle($k); $tot = Personen::verstorben(); $aus = []; $merk = Patienten::gemerkt($k, [Dmp::MERKER['weiter']], $q);
        $kinder = array_filter($teil, static fn(array $x): bool => $x['kinder']); $alle = Patienten::dmpKandidaten($k); if ($nur !== null) { $alle = array_intersect_key($alle, [$nur => 1]); $je = array_intersect_key($je, [$nur => 1]); } $leute = $nur === null ? Personen::alle() : Personen::namen(array_column($alle, 'nr')); $ab = Quartal::minus($q, 4); $bald = DmpStand::plus($heute, self::BALD); $eben = DmpStand::plus($heute, -self::BALD);
        $macht = static fn(string $p): string => $teil[$p]['stand'] ?? 'nein'; $sperrt = static fn(string $p): array => $programme[$p]['aus'] ?? [];
        foreach ($alle + $je as $n => $_) {
            $n = (string)$n; $x = $alle[$n] ?? null; $d = $je[$n] ?? null; $nr = (string)($x['nr'] ?? $d['nr']); if (isset($tot[$nr]) || Auslassen::vertretung($nr)) continue;
            $im = $wieder = $frueher = $dok = []; $m = $immer[$nr] ?? DmpMerker::LEER;
            foreach ($d['programme'] ?? [] as $y) { $p = $y['p']; $dok[$p] = [$y['letzte'], $y['am']]; if ($p === DmpStand::ANDERE || $p === Dmp::OHNE) { $im[$p] = true; continue; } if ($y['letzte'] < $ab && !$y['raus']) $frueher[] = $p; elseif ($y['raus'] || $y['art'] === 'beendet') $wieder[] = $p; else $im[$p] = true; }
            // Gefragt wird nur, wenn ein Arzt die Genehmigung eingetragen hat, auch wo schon dokumentiert wurde
            $hier = static fn(string $p): bool => $macht($p) === 'ja' && !array_intersect($sperrt($p), array_keys($im)); $da = array_sum(array_filter($d['k'] ?? $x['k'] ?? [], static fn(string $w): bool => $w >= Quartal::minus($q, 3), ARRAY_FILTER_USE_KEY)) > 0;
            $wieder = array_values(array_filter($wieder, $hier)); $frueher = $da ? array_values(array_filter($frueher, $hier)) : [];
            $neu = $x === null ? [] : array_values(array_filter(self::passend($x, $leute[$nr] ?? null, $programme, $q, $kinder), static fn(string $p): bool => $macht($p) === 'ja' && !isset($im[$p]) && !in_array($p, [...$wieder, ...$frueher], true) && !array_intersect($sperrt($p), [...array_keys($im), ...$wieder])));
            // Früher COPD, jetzt passt auch Asthma: eine Frage zu beiden, nicht zwei
            foreach ($neu as $i => $p) if (array_intersect($sperrt($p), $frueher)) { $frueher[] = $p; unset($neu[$i]); }
            // Einschreibungen laufen weiter, wenn nur das Programm nicht bekannt ist: dann lieber nicht fragen
            if (isset($im[Dmp::OHNE])) $neu = []; $neu = array_values($neu);
            if (!$wieder && !$frueher && !$neu) continue;
            $sicht = []; $nein = false; $fragen = []; $stand = ''; $gefragt = null;
            foreach (['wieder' => $wieder, 'frueher' => $frueher, 'neu' => $neu] as $g => $l) {
                $offen = array_values(array_filter($l, static fn(string $p): bool => DmpMerker::nein($m, $p, $dok, $heute) === null)); $nein = $nein || count($offen) < count($l); if (!$offen) continue;
                $sicht[$g] = true; foreach (self::fragen($offen, $programme, $g) as $f) $fragen[] = $f;
                foreach ($offen as $p) { if (isset($m['gefragt'][$p]) && ($m['gefragt'][$p]['art'] === 'moechte' || $gefragt === null)) $gefragt = ['p' => $p] + $m['gefragt'][$p]; if (DmpMerker::abgelehnt($m, $p, $heute)) $stand = 'abgelehnt'; }
            }
            $versteckt = Auslassen::ist($nr) ? 'weg' : (!$sicht ? 'nein' : ($gefragt !== null && $gefragt['art'] === 'ueberlegt' && $heute < $gefragt['wieder'] ? 'ueberlegt' : '')); if (!$sicht) foreach (['wieder' => $wieder, 'frueher' => $frueher, 'neu' => $neu] as $g => $l) if ($l) { $sicht[$g] = true; foreach (self::fragen($l, $programme, $g) as $f) $fragen[] = $f; }
            if ($gefragt !== null) $stand = $gefragt['art']; $termin = Termine::tag(['nr' => $nr, 'naechster_termin' => $x['termin'] ?? $d['naechster'] ?? '']); $tag = (string)($x['tag'] ?? $d['tag'] ?? '');
            $aus[] = ['kennung' => $n, 'nr' => $nr, 'gruppe' => (string)array_key_first($sicht), 'fragen' => $fragen, 'stand' => $stand, 'gefragt' => $gefragt, 'tag' => $tag, 'termin' => $termin, 'bald' => ($termin !== '' && $termin <= $bald) || $tag >= $eben, 'versteckt' => $versteckt, 'weiter' => ($w = $merk[$n][Dmp::MERKER['weiter']] ?? null) !== null && !DmpDaten::nicht($k, $w) ? $w : null];
        }
        $rang = array_flip(array_keys(self::GRUPPEN));
        usort($aus, static fn(array $a, array $b): int => [$a['stand'] === 'moechte' ? 0 : 1, $a['bald'] ? 0 : 1, $rang[$a['gruppe']], $b['tag'], $a['nr']] <=> [$b['stand'] === 'moechte' ? 0 : 1, $b['bald'] ? 0 : 1, $rang[$b['gruppe']], $a['tag'], $b['nr']]);
        return $aus;
    }
    /** Schließen sich zwei aus, ist es eine Frage. @param list<string> $l @return list<array{p:list<string>, text:string, dazu:string, pruefen:list<string>}> */
    private static function fragen(array $l, array $programme, string $gruppe): array {
        $aus = []; $weg = [];
        foreach ($l as $p) {
            if (isset($weg[$p])) continue;
            $paar = [$p, ...array_values(array_intersect($programme[$p]['aus'] ?? [], $l))]; sort($paar); foreach ($paar as $y) $weg[$y] = true; $namen = array_map(DmpStand::name(...), $paar);
            $aus[] = ['p' => $paar, 'text' => match (true) { count($paar) > 1 => implode(' oder ', $namen) . '?', $gruppe === 'neu' => 'Eine Diagnose passt zum DMP ' . $namen[0] . '. Teilnahme besprechen?', $gruppe === 'frueher' => 'War früher im DMP ' . $namen[0] . '. Teilnahme besprechen?', default => 'DMP ' . $namen[0] . ': wieder einschreiben?' },
                'dazu' => count($paar) > 1 ? ($gruppe === 'frueher' ? 'War früher im Programm. ' : '') . 'Beides zugleich geht nicht.' : '', 'pruefen' => array_values(array_filter(array_map(static fn(string $y): string => $programme[$y]['pruefen'] ?? '', $paar)))];
        }
        return $aus;
    }

    /** Soll die Frage „Teilnahme besprochen?“ (dmp-frage) bei dieser Nummer stehen? Hat ein Arzt eine Genehmigung eingetragen, sagt sie dasselbe wie diese Liste; solange das offen ist, entfällt sie nur bei „will kein DMP“. @return \Closure(string): bool */
    public static function frage(\PraxisherzModul $k): \Closure {
        $teil = Qualifikationen::programme(); $keine = DmpMerker::keine($k); if (!array_filter($teil, static fn(array $x): bool => $x['stand'] === 'ja')) return static fn(string $nr): bool => !isset($keine[$nr]);
        $da = []; foreach (self::liste($k, DmpDaten::je($k)) as $x) if (in_array($x['versteckt'], ['', 'weg'], true)) $da[$x['nr']] = true;      // wer nicht mehr da ist, entscheidet dort Auslassen
        return static fn(string $nr): bool => isset($da[$nr]);
    }
}
