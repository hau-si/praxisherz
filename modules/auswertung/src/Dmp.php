<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wer im DMP ist und in diesem Quartal noch keine Dokumentation und keinen Termin hat. Vorgabe ist jedes Quartal; je Programm lässt sich „jedes 2. Quartal“ merken, nie von selbst: Die Lieferung nennt nur die
 * letzte Dokumentation, nicht den vereinbarten Abstand. Was nur für das Quartal gilt, steht verschlüsselt bei den Hinweisen (Patienten::merken), was dauerhaft gilt, in DmpMerker. An die Basis gehen nur Patientennummern (Uebergabe).
 */
final class Dmp {
    /** So viele Tage vor dem Quartalsende beginnen Zähler und Hinweis */
    public const VORLAUF = 42;
    /** Ist die Sicherung älter, gelten Termine als nicht bekannt: Was seitdem vergeben wurde, fehlt */
    public const TERMINE_ALT = 7;
    /** Angaben ohne Programm (nur Ziffern) */
    public const OHNE = '-';
    /** Vermerke für das Quartal: erledigt, weitergegeben. Die Namen stehen im Klartext in der Datenbank und sagen deshalb nichts Medizinisches. */
    public const MERKER = ['fertig' => 'l-fertig', 'weiter' => 'l-weiter'];

    /** Kurzfassung eines gelieferten Patienten; null = kein DMP. Beim Rechnen gemerkt, damit die Liste nicht alle Patienten aufschließt. @param array<string,array<string,true>> $ist DMP-Ziffern je Bereich @return ?array<string,mixed> */
    public static function kurz(array $p, array $ist): ?array {
        $dok = $tag = $da = '';
        foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) {
            $tag = max($tag, $e[0]); if (($e[3] ?? '') === 'persoenlich') $da = max($da, $e[0]);
            if (!isset($f['raus'])) foreach ($e[2] as $z) if (isset($ist[$f['b']][Patientenhinweise::norm((string)$z, $f['b'])])) $dok = max($dok, $f['q']);
        }
        $prog = []; foreach ($p['dmp'] ?? [] as [$n, $wann]) $prog[$n] = max($prog[$n] ?? '', $wann);
        // Eine Ziffer nennt das Programm nicht sicher: Sie zählt für alle, wenn kein Programm so weit reicht
        if (!$prog) { if ($dok === '') return null; $prog = [self::OHNE => $dok]; } elseif ($dok > max($prog)) { $prog = array_fill_keys(array_keys($prog), $dok); $ziffer = $dok; }
        ksort($prog);
        return ['nr' => (string)$p['nr'], 'prog' => $prog, 'tag' => $tag, 'da' => $da] + array_filter(['ziffer' => $ziffer ?? '', 'naechster_termin' => (string)($p['naechster_termin'] ?? '')]);
    }
    /** @return array<string,array<string,true>> */
    public static function ziffern(): array {
        $ist = []; foreach (Ziffernsuche::auf(Patienten::paket(), ['@dmp']) as $z) foreach (['ebm', 'hzv', 'goae'] as $b) $ist[$b][Patientenhinweise::norm($z, $b)] = true;
        return $ist;
    }

    /** '' = Termine sind bekannt, sonst der Grund */
    public static function ohneTermine(): string {
        if (!Termine::t2med()) return Termine::an() ? 'neu' : 'aus';
        return Sicherung::tag((string)Patienten::stand()['stand']) < (new \DateTimeImmutable(Quartal::heute()))->modify('-' . self::TERMINE_ALT . ' days')->format('Y-m-d') ? 'alt' : '';
    }

    /**
     * Alle im DMP (Dokumentation in den letzten vier Quartalen), die im laufenden Quartal noch keine haben. Ohne Verstorbene.
     * @return array{offen:list<array<string,mixed>>, naechstes:list<array<string,mixed>>, weiter:list<array<string,mixed>>, weg:list<array<string,mixed>>, dmp:int}
     *   offen = zu tun, das Dringendste zuerst; naechstes = auf jedes 2. Quartal gestellt und noch nicht dran; weiter = in diesem Quartal weitergegeben; weg = von Hand erledigt oder nicht mehr im Programm; dmp = Patienten im DMP
     *   Zeile: kennung, nr, prog (Programm → [letztes Quartal, zwei, fällig seit]), aus (beendete Programme → {q, wer, zeit}), dringend, seit (letztes ausgelassenes Quartal), tag und da (letzter Kontakt in diesem Quartal, davon persönlich), termin (erst nach dem Quartalsende),
     *   war (Termin seit der letzten Sicherung: Was danach kommt, ist nicht bekannt), neu (Tag der Sicherung, wenn sie noch aus einem früheren Quartal stammt), nicht (die Basis hat ihn nicht übernommen), raus, merk
     */
    public static function rechnen(\PraxisherzModul $k): array {
        $q = Quartal::laufend(); $beginn = Quartal::beginn($q); $ende = Quartal::ende($q); $ab = Quartal::minus($q, 4); $aus = ['offen' => [], 'naechstes' => [], 'weiter' => [], 'weg' => [], 'dmp' => 0];
        $merk = Patienten::gemerkt($k, array_values(self::MERKER), $q); $immer = DmpMerker::alle($k); $tot = Personen::verstorben(); $stand = Sicherung::tag((string)(Patienten::stand()['stand'] ?? '')); $erg = null;
        foreach (Patienten::dmp($k) as $n => $x) {
            $n = (string)$n; if (isset($tot[$x['nr']]) || max($x['prog']) < $ab) continue;
            $m = []; foreach (self::MERKER as $art => $regel) if (isset($merk[$n][$regel]) && self::selbe($merk[$n][$regel], $x)) $m[$art] = $merk[$n][$regel];
            $prog = $beendet = []; $dran = $offen = $offenBeendet = false; $seit = ''; $d = $immer[$x['nr']] ?? ['zwei' => [], 'raus' => []];
            foreach ($x['prog'] as $name => $wann) {
                $name = (string)$name; if ($wann < $ab) continue;
                if (self::beendet($name, $wann, $x, $d['raus'])) { $beendet[$name] = $d['raus'][$name]; $offenBeendet = $offenBeendet || $wann < $q; continue; }
                $zwei = in_array($name, $d['zwei'], true); $faellig = Quartal::minus($wann, $zwei ? -2 : -1);
                $prog[$name] = [$wann, $zwei, $faellig]; if ($wann < $q) $offen = true;
                if ($wann < $q && $faellig <= $q) { $dran = true; if ($faellig < $q && ($seit === '' || $faellig < $seit)) $seit = $faellig; }
            }
            $aus['dmp']++; if (!$offen && !$offenBeendet) continue;
            $termin = Termine::tag($x); if ($termin !== '' && $termin <= $ende) continue;
            if ($seit !== '' && $stand <= Quartal::ende($seit)) $seit = '';      // Die Sicherung reicht nicht bis zum Ende dieses Quartals: Ob dort etwas fehlt, ist nicht bekannt
            $nicht = isset($m['weiter']) && ($m['weiter']['nicht'] ?? in_array($m['weiter']['i'] ?? -1, ($erg ??= Uebergabe::ergebnisse($k))[$m['weiter']['u'] ?? '']['nicht'] ?? [], true));
            if ($nicht && !isset($m['weiter']['nicht'])) Patienten::merken($k, $n, self::MERKER['weiter'], $q, 'gesendet', ['nicht' => true] + array_diff_key($m['weiter'], ['wer' => 1, 'zeit' => 1]), $m['weiter']['wer']);      // die Basis hält nur die letzten Ergebnisse bereit
            $war = $termin === '' && ($t = $x['naechster_termin'] ?? '') !== '' && $t < Quartal::heute() ? $t : '';
            $z = ['kennung' => $n, 'nr' => $x['nr'], 'prog' => $prog, 'aus' => $beendet, 'letzte' => $offen ? min(array_filter(array_column($prog, 0), static fn(string $w): bool => $w < $q)) : '', 'dringend' => $seit !== '', 'seit' => $seit, 'tag' => $x['tag'] >= $beginn ? $x['tag'] : '', 'da' => $x['da'] >= $beginn ? $x['da'] : '', 'termin' => $termin, 'war' => $war, 'neu' => $stand < $beginn ? $stand : '', 'nicht' => $nicht, 'raus' => Auslassen::ist($x['nr']), 'merk' => $m];
            $aus[!$offen || isset($m['fertig']) ? 'weg' : (!$dran ? 'naechstes' : (isset($m['weiter']) && !$nicht ? 'weiter' : 'offen'))][] = $z;
        }
        // zuerst, wo schon ein Quartal fehlt, dann wer in diesem Quartal noch nicht da war, dann die übrigen
        $rang = static fn(array $z): array => [$z['dringend'] ? 0 : ($z['tag'] === '' ? 1 : 2), $z['tag'] === '' ? 0 : 1, $z['letzte'], $z['nr']];
        foreach (['offen', 'naechstes', 'weiter', 'weg'] as $g) usort($aus[$g], static fn(array $a, array $b): int => $rang($a) <=> $rang($b));
        return $aus;
    }
    /** „Nicht mehr im Programm“ gilt bis zur nächsten Dokumentation in diesem Programm. Eine Ziffer nennt das Programm nicht: Läuft daneben noch ein anderes, gehört sie dorthin. */
    private static function beendet(string $name, string $wann, array $x, array $raus): bool {
        if (!isset($raus[$name])) return false;
        return $wann <= $raus[$name]['q'] || ($wann === ($x['ziffer'] ?? '') && array_diff(array_map('strval', array_keys($x['prog'])), array_map('strval', array_keys($raus))) !== []);
    }
    /** Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), gilt ein Vermerk nicht mehr. */
    private static function selbe(array $m, array $x): bool { return ($m['w'] ?? '') === '' || ($x['w'] ?? '') === '' || $m['w'] === $x['w']; }

    // ---- Merken
    /** Ziel → was an der Zeile steht. Ob eine Nachricht hinausgeht, entscheidet der Recall, deshalb steht hier nie „eingeladen“. */
    public const ZIELE = ['beide' => 'an den Recall gegeben', 'anruf' => 'für die Anrufliste weitergegeben'];
    /** @param string $was fertig | raus | drin | zwei | eins (die letzten vier mit $prog) | wieder (zurück in die Liste) @return string Meldung */
    public static function merken(\PraxisherzModul $k, string $kennung, string $was, string $prog, string $wer): string {
        $x = Patienten::dmp($k)[$kennung] ?? null; $q = Quartal::laufend(); if ($x === null) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $r = self::rechnen($k); $offen = array_column($r['offen'], null, 'kennung')[$kennung] ?? null; $nr = $x['nr'];
        if (in_array($was, ['raus', 'drin', 'zwei', 'eins'], true) && !isset($x['prog'][$prog])) throw new \InvalidArgumentException('Dieses Programm steht nicht mehr beim Patienten.');
        // Die Seite kann älter sein als die letzte Sicherung
        if (in_array($was, ['fertig', 'raus'], true) && ($offen === null || $was === 'raus' && ($offen['prog'][$prog][0] ?? $q) >= $q)) throw new \InvalidArgumentException('Hier hat sich inzwischen etwas geändert. Bitte noch einmal ansehen.');
        switch ($was) {
            case 'fertig': Patienten::merken($k, $kennung, self::MERKER['fertig'], $q, 'quartal', ['w' => $x['w'] ?? ''], $wer); return 'Für dieses Quartal erledigt.';
            case 'raus': DmpMerker::aendern($k, $nr, static fn(array $d): array => ['raus' => [$prog => ['q' => $x['prog'][$prog], 'wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt()]] + $d['raus']] + $d); return 'Vermerkt. Das gilt bis zu einer neuen Dokumentation in diesem Programm.';
            case 'drin': DmpMerker::aendern($k, $nr, static fn(array $d): array => ['raus' => array_diff_key($d['raus'], [$prog => 1])] + $d); return 'Wieder im Programm.';
            case 'wieder':
                foreach (self::MERKER as $m) Patienten::vergessen($kennung, $m);
                // Beendete Programme kommen nur zurück, wenn der Patient ihretwegen hier fehlt
                if (($z = array_column($r['weg'], null, 'kennung')[$kennung] ?? null) !== null && $z['letzte'] === '') DmpMerker::aendern($k, $nr, static fn(array $d): array => ['raus' => []] + $d);
                return 'Steht wieder in der Liste.';
            case 'zwei': case 'eins':
                DmpMerker::aendern($k, $nr, static function (array $d) use ($was, $prog): array { $l = array_diff($d['zwei'], [$prog]); if ($was === 'zwei') $l[] = $prog; sort($l); return ['zwei' => array_values($l)] + $d; });
                return $was === 'zwei' ? 'Gemerkt: jedes 2. Quartal.' : 'Gemerkt: wieder jedes Quartal.';
        }
        throw new \InvalidArgumentException('Das geht hier nicht.');
    }

    // ---- Weitergeben
    /** An den Recall mit dem Anlass, den die Basis dafür nennt. Nur, wer jetzt noch offen ist: Die Seite kann älter sein als die letzte Sicherung. @param list<string> $kennungen @param string $ziel beide (die Basis teilt auf) | anruf */
    public static function weiter(\PraxisherzModul $k, array $kennungen, string $ziel, string $wer): string {
        if (!isset(self::ZIELE[$ziel])) throw new \InvalidArgumentException('Das geht hier nicht.');
        $anlass = Uebergabe::zweck($k, 'dmp'); if ($anlass === null) throw new \InvalidArgumentException('Dafür bitte zuerst Praxisherz aktualisieren.');
        $x = Patienten::dmp($k); $alle = array_unique($kennungen); $kennungen = array_values(array_intersect($alle, array_column(self::rechnen($k)['offen'], 'kennung'))); $weg = count($alle) - count($kennungen);
        if ($weg > 0 && !$kennungen) throw new \InvalidArgumentException($weg === 1 ? 'Dieser Patient ist nicht mehr offen.' : 'Von diesen Patienten ist keiner mehr offen.');
        $text = Uebergabe::schicken($k, $kennungen, $ziel, $anlass, $wer, Quartal::ende(Quartal::laufend()), $dabei);
        foreach ($dabei['kennungen'] as $i => $n) Patienten::merken($k, $n, self::MERKER['weiter'], Quartal::laufend(), 'gesendet', ['w' => $x[$n]['w'] ?? '', 'ziel' => $ziel, 'u' => $dabei['kennung'], 'i' => $i], $wer);
        $l = array_filter((array)Einst::lesen('dmp.gesendet', []), static fn(mixed $y): bool => is_array($y) && Quartal::tagVon((int)$y['zeit']) === Quartal::heute());
        Einst::setzen('dmp.gesendet', array_slice([...$l, ['kennung' => $dabei['kennung'], 'zeit' => Quartal::jetzt(), 'n' => count($dabei['kennungen'])]], -Uebergabe::ERGEBNISSE));
        return $text . ($weg > 0 ? ($weg === 1 ? ' Einer war' : ' ' . $weg . ' waren') . ' nicht mehr offen.' : '');
    }
    /** Was die Basis heute daraus gemacht hat, nur Zahlen. @return ?array{warten:int, alt:bool, vorgemerkt:int, anruf:int, grund:array<string,int>} null = heute nichts weitergegeben */
    public static function ergebnis(\PraxisherzModul $k): ?array {
        $l = array_filter((array)Einst::lesen('dmp.gesendet', []), static fn(mixed $y): bool => is_array($y) && Quartal::tagVon((int)$y['zeit']) === Quartal::heute()); if (!$l) return null;
        $da = Uebergabe::ergebnisse($k); $o = ['warten' => 0, 'alt' => false, 'vorgemerkt' => 0, 'anruf' => 0, 'grund' => []];
        foreach ($l as $y) {
            $e = $da[$y['kennung']] ?? null; if ($e === null) { $o['warten'] += (int)$y['n']; $o['alt'] = $o['alt'] || $y['zeit'] < Quartal::jetzt() - 600; continue; }
            $z = $e['zahlen']; $neu = $z['neu'] ?? 0; $ruf = $e['ziel'] === 'anruf' ? $neu : ($z['anruf'] ?? 0);
            $o['vorgemerkt'] += $neu - $ruf; $o['anruf'] += $ruf; foreach (Uebergabe::GRUND as $g => $_) if (($z[$g] ?? 0) > 0) $o['grund'][$g] = ($o['grund'][$g] ?? 0) + $z[$g];
        }
        return $o;
    }

    // ---- Zähler
    public static function mitZaehler(): bool { return Einst::lesen('dmp.zaehler', true) !== false; }
    /** Zahl für Menü und „Mein Überblick“, erst in den letzten sechs Wochen des Quartals; 0 = nichts zu sagen */
    public static function zaehler(\PraxisherzModul $k): int {
        if (!self::mitZaehler() || Patienten::stand() === null || Quartal::heute() < (new \DateTimeImmutable(Quartal::ende(Quartal::laufend())))->modify('-' . self::VORLAUF . ' days')->format('Y-m-d')) return 0;
        return count(array_filter(self::rechnen($k)['offen'], static fn(array $z): bool => !$z['raus']));
    }
}
