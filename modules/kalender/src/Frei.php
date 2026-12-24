<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Freie Zeiten berechnen – eine einzige Stelle für alle Wege. Reihenfolge: Terminzeiten des Wochentags → Schließung, Feiertag, geschlossene Stunden →
 * vergebene Kästchen samt Puffer → Tag gesperrt (Tagessperre) → online angeboten (Klasse Online) → Höchstzahl je Zeitraum. Jede Zeit nennt den Grund, wenn sie
 * nicht frei ist. online = die Zeit steht gerade auf der Homepage: Das Team muss sie erst holen.
 * Hier wird nur gerechnet. Dass niemand doppelt bucht, entscheidet beim Vergeben der einmalige Schlüssel der Kästchen (Termine).
 */
final class Frei {
    /** Ein Kästchen in Sekunden. */
    public const KASTEN = 300;
    /** Grund einer Zeit, die gerade der Homepage gehört. */
    public const ONLINE = 'online angeboten';
    /** So viele Tage voraus sucht das Team höchstens nach einer freien Zeit. */
    public const VORAUS = 92;

    /**
     * Alle Zeiten einer Terminart an einem Tag. $ohne = Termin, dessen Kästchen als frei gelten (beim Verlegen der eigene).
     * @param array<string,mixed> $paket Oeffnung::paket()
     * @return array{art:string, tag:string, dauer:int, zu:string, fenster:list<array{id:int,von:int,bis:int,hoechstens:int,rest:?int}>, plaetze:list<array{beginn:int,ende:int,uhr:string,frei:bool,grund:string,mehr:bool,online:bool,fenster:int,ressourcen:list<array{0:int,1:int}>}>}
     */
    public static function tag(string $kennung, string $tag, array $paket, int $ohne = 0): array {
        $art = Terminarten::eine($kennung);
        $o = ['art' => $kennung, 'tag' => $tag, 'dauer' => (int)($art['dauer'] ?? 0), 'zu' => '', 'fenster' => [], 'plaetze' => []];
        if (!$art || !(int)$art['aktiv']) return ['zu' => 'Terminart ausgeschaltet'] + $o;
        $fenster = Speicher::zeilen('SELECT f.id, f.ressource, f.von, f.bis, a.hoechstens FROM fenster f JOIN fenster_arten a ON a.fenster = f.id WHERE f.muster = ? AND a.terminart = ? AND f.wochentag = ? ORDER BY f.von',
            [Terminarten::MUSTER, $kennung, Zeit::wochentag($tag)]);
        if (!$fenster) return $o;
        $lage = Oeffnung::tag($paket, $tag);
        $o['zu'] = $lage['zu'];
        $belegt = self::belegt($tag, $ohne);
        $fest = array_diff($belegt, ['homepage', 'wird_geholt']);                 // was auch ohne die Homepage belegt wäre
        $bedarf = self::bedarf($kennung);
        $jetzt = Zeit::jetzt();
        $dauer = $o['dauer'];
        $sperre = Tagessperre::gilt($tag) ? Tagessperre::GRUND : '';
        foreach ($fenster as $f) {
            $raum = [$tag, $kennung, (int)Zeit::punkt($tag, (int)$f['von']), (int)Zeit::punkt($tag, (int)$f['bis'])];
            // Gezählt werden die Nummern und die Termine selbst: Wer vor der Höchstzahl oder darüber hinaus vergeben wurde, hat keine Nummer
            // Was gerade online angeboten ist, zählt mit
            $da = $f['hoechstens'] === null ? 0 : max(Speicher::zahl('SELECT COUNT(*) FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ? AND (termin IS NULL OR termin <> CAST(? AS INTEGER))', [$f['id'], $tag, $kennung, $ohne]),
                Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND tag = ? AND terminart = ? AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER)", $raum)
                + Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND terminart = ? AND eingeschoben = 0 AND stand NOT IN ('abgesagt', 'verlegt') AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER) AND id <> CAST(? AS INTEGER)",
                    [...$raum, $ohne]));
            $o['fenster'][] = ['id' => (int)$f['id'], 'von' => (int)$f['von'], 'bis' => (int)$f['bis'], 'hoechstens' => (int)$f['hoechstens'], 'rest' => $f['hoechstens'] === null ? null : (int)$f['hoechstens'] - $da];
            $voll = $f['hoechstens'] !== null && $da >= (int)$f['hoechstens'];
            // Im selben Zeitraum verlegen macht es nicht voller
            if ($voll && $ohne && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE tag = ? AND terminart = ? AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER) AND id = CAST(? AS INTEGER) AND eingeschoben = 0', [...$raum, $ohne])) $voll = false;
            for ($m = (int)$f['von']; $m + $dauer <= (int)$f['bis']; $m += max(5, (int)$art['takt'])) {
                $spanne = self::spanne($tag, $m, $dauer);
                if ($spanne === null) continue;                          // Zeitumstellung: diese Uhrzeit gibt es nicht oder zweimal
                [$beginn, $ende] = $spanne;
                $wo = self::ressourcen($bedarf, $belegt, $beginn, $ende, $art, (int)$f['ressource']);
                $online = $wo === null && self::ressourcen($bedarf, $fest, $beginn, $ende, $art, (int)$f['ressource']) !== null;
                $grund = Oeffnung::grund($lage, $m, $m + $dauer) ?: ($wo === null && !$online ? 'belegt' : ($ende <= $jetzt ? 'vorbei' : ($sperre ?: ($online ? self::ONLINE : ($voll ? 'Höchstzahl erreicht' : '')))));
                $o['plaetze'][] = ['beginn' => $beginn, 'ende' => $ende, 'uhr' => Zeit::uhr($m), 'frei' => $grund === '', 'grund' => $grund, 'mehr' => $grund === 'Höchstzahl erreicht', 'online' => $grund === self::ONLINE, 'fenster' => (int)$f['id'], 'ressourcen' => $wo ?? []];
            }
        }
        return $o;
    }

    /**
     * Die nächsten freien Zeiten. $haelfte: '' | 'vm' (Beginn vor 12 Uhr) | 'nm'. @param array<string,mixed> $paket
     * @return list<array<string,mixed>> Zeilen aus tag() mit zusätzlich „tag“
     */
    public static function naechste(string $kennung, array $paket, int $anzahl = 3, string $ab = '', string $haelfte = '', int $ohne = 0): array {
        $o = [];
        if (!array_filter(Terminarten::zeiten($kennung))) return $o;
        $tag = max($ab !== '' ? $ab : Zeit::heute(), Zeit::heute());
        for ($i = 0; $i < self::VORAUS && count($o) < $anzahl; $i++, $tag = Zeit::plus($tag, 1)) foreach (self::tag($kennung, $tag, $paket, $ohne)['plaetze'] as $p) {
            if (!$p['frei'] || ($haelfte !== '' && ($haelfte === 'vm') !== ($p['uhr'] < '12:00'))) continue;
            $o[] = ['tag' => $tag] + $p;
            if (count($o) >= $anzahl) break;
        }
        return $o;
    }

    /** Beginn und Ende in Weltzeit, null = über die Zeitumstellung hinweg oder nicht möglich. @return array{0:int,1:int}|null */
    public static function spanne(string $tag, int $minute, int $dauer): ?array {
        $beginn = Zeit::punkt($tag, $minute); $ende = Zeit::punkt($tag, $minute + $dauer);
        return $beginn !== null && $ende !== null && $ende - $beginn === $dauer * 60 ? [$beginn, $ende] : null;
    }

    /** Vergebene Kästchen rund um einen Tag, auch die der Homepage (ohne Termin). @return array<string,string> „ressource.spur.zelle“ → Art */
    public static function belegt(string $tag, int $ohne = 0): array {
        $von = intdiv((int)Zeit::punkt($tag, 0), self::KASTEN) - 72;         // auch Termine, die über Mitternacht reichen
        $o = [];
        foreach (Speicher::zeilen('SELECT ressource, spur, zelle, art FROM zellen WHERE zelle BETWEEN ? AND ? AND (termin IS NULL OR termin <> CAST(? AS INTEGER))', [$von, $von + 450, $ohne]) as $z) $o[$z['ressource'] . '.' . $z['spur'] . '.' . $z['zelle']] = (string)$z['art'];
        return $o;
    }

    /** Aus jeder Gruppe wird eine Ressource gebraucht. @return array<int, list<array{0:int,1:int}>> Gruppe → [Ressource, Zahl der Spuren] */
    public static function bedarf(string $kennung): array {
        $o = [];
        foreach (Speicher::zeilen('SELECT b.gruppe, r.id, r.spuren FROM bedarf b JOIN ressourcen r ON r.id = b.ressource WHERE b.terminart = ? AND r.aktiv = 1 ORDER BY b.gruppe, r.id', [$kennung]) as $z) $o[(int)$z['gruppe']][] = [(int)$z['id'], max(1, (int)$z['spuren'])];
        return $o;
    }

    /** Kästchen einer Zeit: [Nummer, Art] mit Puffer davor und danach. @return list<array{0:int,1:string}> */
    public static function kaestchen(int $beginn, int $ende, array $art): array {
        $o = [];
        for ($t = $beginn - (int)$art['puffer_vor'] * 60; $t < $ende + (int)$art['puffer_nach'] * 60; $t += self::KASTEN) $o[] = [intdiv($t, self::KASTEN), $t >= $beginn && $t < $ende ? 'termin' : 'puffer'];
        return $o;
    }

    /**
     * Je Gruppe die erste Ressource, bei der alle Kästchen frei sind; $vorn = Ressource, der die Terminzeit gehört (0 = egal). null = nicht frei.
     * @param array<int, list<array{0:int,1:int}>> $bedarf @param array<string,string> $belegt @return list<array{0:int,1:int}>|null
     */
    public static function ressourcen(array $bedarf, array $belegt, int $beginn, int $ende, array $art, int $vorn = 0): ?array {
        $kaestchen = self::kaestchen($beginn, $ende, $art);
        $o = [];
        foreach ($bedarf as $wahl) {
            if ($vorn && in_array($vorn, array_column($wahl, 0), true)) $wahl = array_values(array_filter($wahl, static fn(array $w): bool => $w[0] === $vorn));
            foreach ($wahl as [$r, $spuren]) for ($s = 0; $s < $spuren; $s++) {
                foreach ($kaestchen as [$z]) if (isset($belegt["$r.$s.$z"])) continue 2;
                $o[] = [$r, $s];
                continue 3;
            }
            return null;
        }
        return $o ?: null;
    }
}
