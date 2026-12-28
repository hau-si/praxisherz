<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Offene Fragen der ganzen Praxis zusammengefasst: je Gruppe und je KV | HZV | Privat (Übersicht) und je Regel („Je Regel“). Nur Zahlen und Beträge, keine Angaben zu Patienten. */
final class Pruefliste {
    /** Gruppe → [Name, Klasse der Marke, Farbe der Zeile, Satz]; dieselben Farben wie „Abrechnung prüfen“ auf der Übersicht (.aw-g-…) */
    public const GRUPPEN = ['gestrichen' => ['Gestrichen', 'err', 'rot', 'So wird die Ziffer voraussichtlich gestrichen.'], 'nachtrag' => ['Nachtrag', 'ok', 'gruen', 'Vielleicht erbracht und nicht eingetragen.'],
        'pruefen' => ['Prüfen', 'warn', 'gelb', 'Diagnose fehlt oder etwas passt nicht zusammen.'], 'potenzial' => ['Potenzial', 'info', 'blau', 'Leistungen, die dieser Patient noch brauchen könnte.']];
    /** Ohne HZV-Vertrag gibt es den Bereich nicht. @return array<string,string> */
    public static function orte(): array { return Regelwerk::mitHzv() ? self::WO : array_diff_key(self::WO, ['hzv' => 1]); }
    public const WO = ['kv' => 'KV', 'hzv' => 'HZV', 'privat' => 'Privat'];

    /** Gruppe einer Regel; '' = steht nur unter „Listen“ (Chroniker, HZV) */
    public static function gruppe(array $regel): string {
        return match ($regel['art']) { 'vergessen' => 'nachtrag', 'gestrichen' => 'gestrichen', 'diagnose' => 'pruefen', 'moeglich' => 'potenzial', 'privat' => ($regel['um'] ?? null) ? 'nachtrag' : 'pruefen', default => '' };
    }
    /** Über wen wird abgerechnet? $hzv = Vertrag des Patienten, '' = keiner */
    public static function wo(string $versorgung, string $hzv): string { return match ($versorgung) { 'privat' => 'privat', 'hzv' => 'hzv', 'ebm' => 'kv', default => $hzv !== '' ? 'hzv' : 'kv' }; }

    /**
     * Betrag, um den es bei einer Frage mindestens geht: die günstigste der genannten Ziffern mit dem eigenen Durchschnitt aus der Statistik.
     * null bei Potenzialen (aus einer Möglichkeit wird kein Geld gerechnet) und wenn kein Preis bekannt ist. @return array{0:string, 1:int}|null Ziffer, Betrag
     */
    private static function betrag(array $h, string $hzv): ?array {
        $hzv = $h['fuer'] ?? $hzv;      // Vertretung: der Vertrag des anderen Arztes
        if (!in_array($h['gruppe'], ['nachtrag', 'gestrichen', 'pruefen'], true)) return null;
        $l = []; foreach ($h['gruppe'] === 'nachtrag' ? $h['ziffern'] : array_column($h['daten'], 1) as $z) if (($p = Preise::ziffer(['kv' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'][$h['wo']], (string)$z, $hzv)) !== null) $l[(string)$z] = $p;
        if (!$l) return null;
        asort($l); $z = (string)array_key_first($l); $b = $l[$z];
        // Tritt sie an die Stelle einer Ziffer, die schon dasteht: nur der Unterschied; ohne deren Preis lieber kein Betrag
        foreach ($h['statt'] ?? [] as $x) if (($p = Preise::ziffer('hzv', $x, $hzv)) === null) return null; else $b -= $p;
        return $b > 0 ? [$z, $b] : null;
    }

    /**
     * Zahl der Patienten und Betrag je Gruppe und Versorgung, für die Übersicht. @return array<string, array<string, array{patienten:int, betrag:?int}>> Gruppe → '' (zusammen) | kv | hzv | privat → …
     * Beträge in Milliardstel Euro, null = keiner bekannt, Beträge ausgeblendet oder Potenzial. Dieselbe Ziffer zählt je Patient einmal.
     */
    public static function summen(\PraxisherzModul $k, string $q): array {
        $aus = array_fill_keys(array_keys(self::GRUPPEN), array_fill_keys(['', ...array_keys(self::WO)], ['patienten' => 0, 'betrag' => null]));
        foreach (Patienten::treffer($k, $q) as $x) {
            $da = $geld = [];
            foreach ($x['offen'] as $h) if ($h['gruppe'] !== '') { $da[$h['gruppe']][$h['wo']] = true; if (Zahl::$geld && ($b = self::betrag($h, $x['hzv'])) !== null) $geld[$h['gruppe']][$h['wo']][$b[0]] = $b[1]; }
            foreach ($da as $g => $l) foreach (['' => true] + $l as $w => $_) $aus[$g][$w]['patienten']++;
            foreach ($geld as $g => $l) foreach ($l as $w => $b) foreach (['', $w] as $y) $aus[$g][$y]['betrag'] = ($aus[$g][$y]['betrag'] ?? 0) + array_sum($b);
        }
        return $aus;
    }

    /** Je Regel und Versorgung eine Zeile, das Wichtigste zuerst. @return list<array{kennung:string, gruppe:string, wo:string, frage:string, bereich:string, ziffern:list<string>, patienten:int, betrag:?int}> */
    public static function regeln(\PraxisherzModul $k, string $q): array {
        $aus = []; $rang = array_flip(array_keys(self::GRUPPEN));
        foreach (Patienten::treffer($k, $q) as $x) foreach ($x['offen'] as $h) if ($h['gruppe'] !== '') {
            $z = &$aus[$h['kennung'] . '|' . $h['wo']]; $z ??= ['kennung' => $h['kennung'], 'gruppe' => $h['gruppe'], 'wo' => $h['wo'], 'frage' => $h['frage'], 'bereich' => $h['bereich'], 'ziffern' => [], 'patienten' => 0, 'betrag' => null];
            $z['patienten']++; foreach ($h['ziffern'] as $n) $z['ziffern'][$n] = ($z['ziffern'][$n] ?? 0) + 1;
            if (Zahl::$geld && ($b = self::betrag($h, $x['hzv'])) !== null) $z['betrag'] = ($z['betrag'] ?? 0) + $b[1];
            unset($z);
        }
        foreach ($aus as &$z) { arsort($z['ziffern']); $z['ziffern'] = array_map('strval', array_keys($z['ziffern'])); } unset($z);
        usort($aus, static fn(array $a, array $b): int => [$rang[$a['gruppe']], $b['patienten'], $a['kennung'], $a['wo']] <=> [$rang[$b['gruppe']], $a['patienten'], $b['kennung'], $b['wo']]);
        return $aus;
    }
}
