<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Welche Zeiten gelten an einem Tag? Je Terminart eine Zeile „Jede Woche“ (regel normal, auch mehrere Stände „ab einem Datum“) und Ausnahmen davon. Es gilt immer genau eine Zeile,
 * die oberste passende (RANG), nie eine Mischung; eine Ausnahme ohne Zeiten heißt: keine Termine. Hier wird nur gelesen, geschrieben in Zeitplaene.
 * Eine Zeile (Tabelle zeitplaene): id, terminart, regel, ab (normal: '' oder erster Tag; tag: der Tag), wochen (1–4, sonst 0), tage (1–20 Praxistage statt Wochen, sonst 0). Ihre Zeiträume stehen in fenster.plan.
 */
final class Zeitplan {
    /** Reihenfolge der Liste = Rangfolge */
    public const RANG = ['tag', 'nach_urlaub', 'vor_urlaub', 'quartal_anfang', 'quartal_ende', 'normal'];
    /** Ausnahmen, die wiederkehren, mit ihrem Namen */
    public const WIEDER = ['nach_urlaub' => 'Nach dem Praxisurlaub', 'vor_urlaub' => 'Vor dem Praxisurlaub', 'quartal_anfang' => 'Am Quartalsanfang', 'quartal_ende' => 'Am Quartalsende'];

    /** @return list<array<string,mixed>> Alle Zeilen einer Terminart, der jüngste Stand zuerst */
    public static function plaene(string $art): array { return Speicher::zeilen('SELECT id, terminart, regel, ab, wochen, tage, wer, zeit FROM zeitplaene WHERE terminart = ? ORDER BY ab DESC, id', [$art]); }
    public static function einer(int $id): ?array { return Speicher::zeile('SELECT id, terminart, regel, ab, wochen, tage, wer, zeit FROM zeitplaene WHERE id = ?', [$id]); }

    /**
     * Welche Zeile gilt an diesem Tag? von und bis = dieses Eintreten (bei „jede Woche“ leer), text = Name der Ausnahme, bei „jede Woche“ ''.
     * @return array{plan:int, regel:string, ab:string, wochen:int, tage:int, von:string, bis:string, text:string}
     */
    public static function fuer(string $art, string $tag, array $paket): array {
        // Vergangene und andere Tage gar nicht erst laden: Die meisten Praxen haben nur „Jede Woche“
        return self::waehlen(Speicher::zeilen("SELECT id, terminart, regel, ab, wochen, tage FROM zeitplaene WHERE terminart = ? AND ((regel = 'tag' AND ab = ?) OR (regel = 'normal' AND ab <= ?) OR wochen > 0) ORDER BY ab DESC, id", [$art, $tag, $tag]), $tag, $paket);
    }

    /** Rangfolge über gegebene Zeilen (jüngster Stand zuerst); rechnet nur. @param list<array<string,mixed>> $plaene */
    public static function waehlen(array $plaene, string $tag, array $paket): array {
        $je = [];
        foreach ($plaene as $p) $je[(string)$p['regel']][] = $p;
        foreach (self::RANG as $regel) foreach ($je[$regel] ?? [] as $p) {
            $x = (int)$p['wochen']; $tage = (int)$p['tage'];
            $s = match ($regel) {
                'tag' => $p['ab'] === $tag ? ['von' => $tag, 'bis' => $tag] : null,
                'normal' => $p['ab'] <= $tag ? ['von' => '', 'bis' => ''] : null,
                default => Kalendertage::am($regel, $tag, $x, $paket, $tage),
            };
            if ($s) return ['plan' => (int)$p['id'], 'regel' => $regel, 'ab' => (string)$p['ab'], 'wochen' => $x, 'tage' => $tage, 'text' => self::WIEDER[$regel] ?? ($regel === 'tag' ? 'Andere Zeiten' : '')] + $s;
        }
        return ['plan' => 0, 'regel' => 'normal', 'ab' => '', 'wochen' => 0, 'tage' => 0, 'von' => '', 'bis' => '', 'text' => ''];
    }

    /** Zeiträume einer Zeile an einem Wochentag. @return list<array{id:int, ressource:int, von:int, bis:int, hoechstens:?int}> */
    public static function vonPlan(int $plan, string $art, int $wochentag): array {
        return array_map(static fn(array $f): array => ['id' => (int)$f['id'], 'ressource' => (int)$f['ressource'], 'von' => (int)$f['von'], 'bis' => (int)$f['bis'], 'hoechstens' => $f['hoechstens'] === null ? null : (int)$f['hoechstens']],
            Speicher::zeilen('SELECT f.id, f.ressource, f.von, f.bis, a.hoechstens FROM fenster f JOIN fenster_arten a ON a.fenster = f.id AND a.terminart = ? WHERE f.plan = ? AND f.wochentag = ? ORDER BY f.von', [$art, $plan, $wochentag]));
    }

    /** Zeiträume, die an diesem Tag gelten. @return list<array{id:int, ressource:int, von:int, bis:int, hoechstens:?int}> */
    public static function fenster(string $art, string $tag, array $paket): array { return self::vonPlan(self::fuer($art, $tag, $paket)['plan'], $art, Zeit::wochentag($tag)); }

    /** Zeitraum, in dem diese Minute liegt; 0 = keiner */
    public static function fensterAn(string $art, string $tag, int $minute, array $paket): int {
        foreach (self::fenster($art, $tag, $paket) as $f) if ($minute >= $f['von'] && $minute < $f['bis']) return $f['id'];
        return 0;
    }

    /** Nummer der Zeile „Jede Woche“, die an diesem Tag gälte; 0 = keine */
    public static function normal(string $art, string $tag): int { return (int)(Speicher::zeile("SELECT id FROM zeitplaene WHERE terminart = ? AND regel = 'normal' AND ab <= ? ORDER BY ab DESC LIMIT 1", [$art, $tag])['id'] ?? 0); }

    /** Zeiten einer Zeile je Wochentag; haben Personen eigene, alle zusammen. @return array<string, list<array{0:int,1:int}>> Schlüssel mo … so */
    public static function zeiten(int $plan): array { return self::vereint(self::je($plan)); }

    /** Zeiten einer Zeile je Person (Nummer 0 = für alle dieselben) und Wochentag; Zeiten von Personen, die nicht mehr eingeteilt sind, zählen nicht. @return array<int, array<string, list<array{0:int,1:int}>>> */
    public static function je(int $plan): array {
        $leer = array_fill_keys(array_keys(Zeit::TAGE), []);
        $p = Speicher::zeile('SELECT terminart, je_person FROM zeitplaene WHERE id = ?', [$plan]);
        $o = $p && (int)$p['je_person'] ? array_fill_keys(Ressourcen::bedarf((string)$p['terminart'])['personen'], $leer) : [0 => $leer];
        foreach (Speicher::zeilen('SELECT ressource, wochentag, von, bis FROM fenster WHERE plan = ? ORDER BY wochentag, von', [$plan]) as $z) if (isset($o[(int)$z['ressource']])) $o[(int)$z['ressource']][array_keys(Zeit::TAGE)[(int)$z['wochentag'] - 1]][] = [(int)$z['von'], (int)$z['bis']];
        return $o;
    }

    /** Haben die Personen dieser Terminart eigene Zeiten? */
    public static function jePerson(string $art): bool { return Speicher::zahl('SELECT COUNT(*) FROM zeitplaene WHERE terminart = ? AND je_person = 1', [$art]) > 0; }

    /** @param array<int, array<string, list<array{0:int,1:int}>>> $je @return array<string, list<array{0:int,1:int}>> */
    public static function vereint(array $je): array {
        if (count($je) === 1) return reset($je);
        $o = array_fill_keys(array_keys(Zeit::TAGE), []);
        foreach ($o as $t => $leer) $o[$t] = self::verschmolzen(array_merge(...array_values(array_map(static fn(array $w): array => $w[$t] ?? [], $je))));
        return $o;
    }

    /** Zeiträume der Reihe nach; was sich überschneidet oder aneinanderstößt, wird einer. @param list<array{0:int,1:int}> $z @return list<array{0:int,1:int}> */
    public static function verschmolzen(array $z): array {
        sort($z);
        $o = [];
        foreach ($z as [$von, $bis]) { $n = count($o) - 1; if ($n >= 0 && $von <= $o[$n][1]) $o[$n][1] = max($o[$n][1], $bis); else $o[] = [$von, $bis]; }
        return $o;
    }

    /** So viele Termine sind je Wochentag möglich, wenn alle da sind: mehrere Personen oder Plätze zählen mit. $je = je() @return array<string, int> */
    public static function moeglich(array $art, array $je): array {
        $o = array_fill_keys(array_keys(Zeit::TAGE), 0);
        $alle = Ressourcen::gleichzeitig((string)$art['kennung']);
        foreach ($o as $t => $n) {
            $beginne = [];
            foreach ($je as $person => $woche) { $je1 = $person ? Ressourcen::gleichzeitig((string)$art['kennung'], [$person]) : $alle; foreach (self::beginne($art, $woche[$t] ?? []) as $m) $beginne[$m] = min($alle, ($beginne[$m] ?? 0) + $je1); }
            $o[$t] = array_sum($beginne);
        }
        return $o;
    }

    /** Die gewöhnliche Woche, wie sie an diesem Tag gälte. @return array<string, list<array{0:int,1:int}>> */
    public static function woche(string $art, string $tag): array { return self::zeiten(self::normal($art, $tag)); }

    /** Kommt eine Zeile noch einmal dran? Vergangene Tage und abgelöste Stände nicht. */
    private const NOCH = "p.terminart = ? AND (p.regel <> 'tag' OR p.ab >= ?) AND NOT (p.regel = 'normal' AND EXISTS (SELECT 1 FROM zeitplaene q WHERE q.terminart = p.terminart AND q.regel = 'normal' AND q.ab > p.ab AND q.ab <= ?))";

    /** Gibt es ab heute irgendwann Zeiten für diese Terminart, eigene oder von einer anderen abgegebene? */
    public static function hatZeiten(string $art): bool { return self::wochentage($art) !== []; }
    public static function hatEigene(string $art): bool { return self::tageMitZeiten([$art]) !== []; }

    /** Wochentage, an denen es ab heute überhaupt Zeiten gibt. @return list<string> Schlüssel mo … so */
    public static function wochentage(string $art): array { return array_map(static fn(int $t): string => array_keys(Zeit::TAGE)[$t - 1], self::tageMitZeiten([$art, ...array_column(Abgeben::geber($art), 'kennung')])); }

    /** @param list<string> $arten @return list<int> 1 = Montag */
    private static function tageMitZeiten(array $arten): array {
        $o = [];
        foreach ($arten as $art) $o = [...$o, ...array_map('intval', array_column(Speicher::zeilen('SELECT DISTINCT f.wochentag FROM fenster f JOIN zeitplaene p ON p.id = f.plan WHERE ' . self::NOCH, [$art, Zeit::heute(), Zeit::heute()]), 'wochentag'))];
        $o = array_values(array_unique($o)); sort($o);
        return $o;
    }

    /**
     * Passt ein vergebener Termin noch? An einem Tag mit eigenen Zeiten muss er darin liegen (der Arzt kommt später), sonst genügt die geltende Zeile oder die gewöhnliche Woche:
     * Ein spät eingetragener Urlaub soll nicht lauter Termine melden, die ruhig stattfinden können. $person = bei wem er ist (0 = unbekannt). $schon = schon nachgesehene Zeiten, wenn
     * viele Termine nacheinander geprüft werden; nur für diesen einen Durchgang, nie über ein Speichern hinweg. @param array{terminart:string, tag:string, beginn:int} $termin
     */
    public static function erlaubt(array $termin, array $paket, int $person = 0, array &$schon = []): bool {
        [$art, $tag, $m] = [(string)$termin['terminart'], (string)$termin['tag'], Zeit::minuteVon((int)$termin['beginn'])];
        $w = Zeit::wochentag($tag);
        $f = $schon['plan'][$art][$tag] ??= self::fuer($art, $tag, $paket);
        $darin = static function (int $plan) use (&$schon, $art, $w, $m, $person): bool {
            foreach ($schon['fenster'][$art][$plan][$w] ??= self::vonPlan($plan, $art, $w) as $x) if ($m >= $x['von'] && $m < $x['bis'] && (!$x['ressource'] || !$person || $x['ressource'] === $person)) return true;
            return false;
        };
        return $darin($f['plan']) || ($f['regel'] !== 'tag' && $f['regel'] !== 'normal' && $darin($schon['normal'][$art][$tag] ??= self::normal($art, $tag)));
    }

    /**
     * Zeilen für die Liste „Wann?“, oberste zuerst: kommende Tage, wiederkehrende Ausnahmen, kommende Stände, zuletzt „Jede Woche“. gilt = gilt heute (genau eine), naechstes = laufendes oder nächstes Eintreten.
     * @return list<array{id:int, regel:string, ab:string, wochen:int, tage:int, name:string, gilt:bool, je:array<int,array<string,list<array{0:int,1:int}>>>, zeiten:array<string,list<array{0:int,1:int}>>, naechstes:?array{von:string,bis:string}}>
     */
    public static function zeilen(string $art, array $paket): array {
        $heute = Zeit::heute();
        $plaene = self::plaene($art);
        $gilt = self::waehlen($plaene, $heute, $paket)['plan'];
        $jetzt = self::normal($art, $heute);
        $o = [];
        foreach ($plaene as $p) {
            $regel = (string)$p['regel']; $ab = (string)$p['ab']; $x = (int)$p['wochen'];
            if ($regel === 'tag' ? $ab < $heute : ($regel === 'normal' && $ab <= $heute && (int)$p['id'] !== $jetzt)) continue;
            $o[] = ['id' => (int)$p['id'], 'regel' => $regel, 'ab' => $ab, 'wochen' => $x, 'tage' => (int)$p['tage'], 'name' => self::name($regel, $ab), 'gilt' => (int)$p['id'] === $gilt, 'je' => $je = self::je((int)$p['id']), 'zeiten' => self::vereint($je), 'naechstes' => $x ? Kalendertage::naechstes($regel, $x, $paket, (int)$p['tage']) : null];
        }
        $rang = array_flip(self::RANG);
        usort($o, static fn(array $a, array $b): int => $rang[$a['regel']] <=> $rang[$b['regel']] ?: ($a['regel'] === 'tag' ? $a['ab'] <=> $b['ab'] : $b['ab'] <=> $a['ab']));
        if (count($o) > 1 && ($l = array_key_last($o)) !== null) $o[$l]['name'] = 'Sonst jede Woche';
        return $o;
    }

    /** Name einer Zeile: „Mi 13. Januar“, „Nach dem Praxisurlaub“, „Ab 1. Februar jede Woche“, „Jede Woche“ */
    public static function name(string $regel, string $ab): string {
        return match ($regel) { 'tag' => Kalendertage::spanne($ab, $ab), 'normal' => $ab > Zeit::heute() ? 'Ab ' . Zeit::tagMonat($ab, substr($ab, 0, 4) !== substr(Zeit::heute(), 0, 4)) . ' jede Woche' : 'Jede Woche', default => self::WIEDER[$regel] };
    }

    /** Kurzer Wortlaut, gleiche Tage zusammengefasst: „Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00“; $kurz: ab drei Tagen hintereinander „Mo–Fr“. '' = keine Zeiten. @param array<string, list<array{0:int,1:int}>> $zeiten */
    public static function text(array $zeiten, bool $kurz = false): string {
        $je = [];
        $nr = array_flip(array_keys(Zeit::TAGE));
        foreach ($zeiten as $t => $z) if ($z) $je[Zeit::zeitraeumeText($z)][] = $t;
        return implode(', ', array_map(static function (string $zeit, array $tage) use ($kurz, $nr): string {
            $n = count($tage);
            $reihe = $kurz && $n > 2 && $nr[$tage[$n - 1]] - $nr[$tage[0]] === $n - 1;
            return ($reihe ? ucfirst($tage[0]) . '–' . ucfirst($tage[$n - 1]) : implode(' ', array_map(ucfirst(...), $tage))) . ' ' . $zeit;
        }, array_keys($je), $je));
    }

    /** Beginn aller Zeiten in diesen Zeiträumen (Minuten). @param list<array{0:int,1:int}> $zeiten @return list<int> */
    public static function beginne(array $art, array $zeiten): array {
        $o = [];
        foreach ($zeiten as [$von, $bis]) for ($m = $von; $m + (int)$art['dauer'] <= $bis; $m += max(5, (int)$art['takt'])) $o[] = $m;
        return $o;
    }

    /** So viele Termine passen in diese Zeiten. @param array<int|string, list<array{0:int,1:int}>> $zeiten je Wochentag */
    public static function zahl(array $art, array $zeiten): int { return array_sum(array_map(static fn(array $z): int => count(self::beginne($art, $z)), $zeiten)); }
}
