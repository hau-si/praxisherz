<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Welche Zeiten bietet das Telefonmenü an? Dieselbe Quelle wie überall (Frei::tag) und dieselben Regeln wie online (OnlineAngebot::regel), aber ohne den Anteil der Homepage: Was dort steht, gehört ihr.
 * An jedem Tag behält das Team zwei freie Zeiten. Die Zahl hängt nie an dem, der anruft.
 */
final class MenueAngebot {
    /** So viele Zeiten nennt eine Ansage höchstens. */
    public const ZEITEN = 3;
    /** Weiter voraus geht es nicht: „Am Montag“ wäre sonst zweideutig. */
    private const TAGE = 6;
    /** Für so viele Tage lässt sich das Telefon die Uhrzeiten vorher aufsprechen. */
    private const VORRAT = 14;

    /**
     * Alle Zeiten, die das Menü gerade vergeben dürfte, früheste zuerst; jede für sich und alle zusammen halten jede Grenze ein.
     * @return list<array<string,mixed>> Zeiten aus Frei::tag(), dazu tag und raum (ihr Zeitraum)
     */
    public static function frei(array $paket): array {
        $a = Terminarten::eine(Menue::art());
        if (!$a || !(int)$a['aktiv']) return [];
        $o = $woche = [];
        foreach (OnlineAngebot::tage($a, $paket) as $tag) {
            if (Zeit::abstand(Zeit::heute(), $tag) > self::TAGE || Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag])) continue;
            $am = self::amTag($a, $tag, $paket, $woche[Zeit::montag($tag)] ?? 0);
            $woche[Zeit::montag($tag)] = ($woche[Zeit::montag($tag)] ?? 0) + count($am);
            array_push($o, ...$am);
        }
        return $o;
    }

    /** $dazu = so viele sind in derselben Woche an früheren Tagen schon dabei */
    private static function amTag(array $a, string $tag, array $paket, int $dazu): array {
        $art = (string)$a['kennung']; $jetzt = Zeit::jetzt();
        $f = Frei::tag($art, $tag, $paket);
        $raeume = array_column($f['fenster'], null, 'id');
        // Zeiten, die sich überlappen, kann nur einer bekommen: Sie zählen fürs Team und fürs Telefon einmal
        $abstand = Frei::schritt($a) * 60;
        $team = 0; $zuletzt = 0;
        foreach ($f['plaetze'] as $p) if ($p['frei'] && $p['ende'] > $jetzt && $p['beginn'] >= $zuletzt + $abstand) { $team++; $zuletzt = $p['beginn']; }
        $grenze = Obergrenze::rest($art, $tag);
        $uebrig = min($team - OnlineAngebot::TEAM_MIN, $grenze['tag'] ?? PHP_INT_MAX, ($grenze['woche'] ?? PHP_INT_MAX) - $dazu);
        // Wann ein Tag freigegeben wird, zählt nur, solange der Akuttermin auch online steht: Sonst wüsste man am Telefon früher Bescheid als im Internet
        if ($uebrig < 1 || ((int)$a['online'] === 1 && OnlineAngebot::freigabe($a, $tag) > $jetzt)) return [];
        $geholt = array_flip(array_map('intval', array_column(Speicher::zeilen("SELECT beginn FROM online WHERE terminart = ? AND tag = ? AND bleibt = 1 AND wer <> ''", [$art, $tag]), 'beginn')));
        $bestaetigt = $o = []; $rest = array_map(static fn(array $r): int => $r['rest'] ?? PHP_INT_MAX, $raeume); $zuletzt = 0;
        foreach ($f['plaetze'] as $p) {
            if (count($o) >= $uebrig) break;
            // Was das Team gerade für jemanden geholt hat, bleibt bei ihm
            if (!$p['frei'] || $p['beginn'] <= $jetzt || isset($geholt[$p['beginn']]) || $p['beginn'] < $zuletzt + $abstand || ($rest[$p['fenster']] ?? 0) < 1) continue;
            $bestaetigt[$p['quelle']] ??= T2medSperre::amTag($p['quelle'] !== '' ? $p['quelle'] : $art, $tag, $paket);
            if (OnlineAngebot::regel($a, $p, $bestaetigt[$p['quelle']]) !== '') continue;
            $rest[$p['fenster']]--; $zuletzt = $p['beginn'];
            $o[] = $p + ['tag' => $tag, 'raum' => $raeume[$p['fenster']]];
        }
        return $o;
    }

    /** Was ein Anrufer zu hören bekommt: die frühesten, höchstens drei und höchstens die Hälfte (aufgerundet), damit für einen zweiten zur selben Zeit etwas bleibt. */
    public static function fuerAnruf(array $paket): array { $z = self::frei($paket); return array_slice($z, 0, min(self::ZEITEN, intdiv(count($z) + 1, 2))); }

    /** Uhrzeiten, die das Telefon sprechen können muss: jeder Beginn der nächsten 14 Tage, frei oder nicht. @return list<string> „1-0600“ = Montag, 10:00 */
    public static function ansagen(array $paket): array {
        $o = [];
        for ($i = 0; $i < self::VORRAT; $i++) {
            $t = Zeit::wochentag($tag = Zeit::plus(Zeit::heute(), $i));
            foreach (Frei::tag(Menue::art(), $tag, $paket)['plaetze'] as $p) $o[sprintf('%d-%04d', $t, Zeit::minuteVon($p['beginn']))] = 1;
        }
        ksort($o, SORT_STRING);
        return array_map('strval', array_keys($o));
    }

    /** Gibt es in den nächsten sieben Tagen überhaupt Akutzeiten? Vergeben dürfen sie sein: Dann heißt es am Telefon „nichts frei“, nicht nichts. */
    public static function termintage(array $paket): bool {
        $a = Terminarten::eine(Menue::art());
        for ($i = 0; $a && $i <= self::TAGE; $i++) if (OnlineAngebot::mitZeit($a, Zeit::plus(Zeit::heute(), $i), $paket, Zeit::jetzt())) return true;
        return false;
    }

    /** Ist in den nächsten 14 Tagen wenigstens eine Zeit als in T2med gesperrt bestätigt? */
    public static function bestaetigt(array $paket): bool {
        for ($i = 0; $i < self::VORRAT; $i++) if (T2medSperre::amTag(Menue::art(), Zeit::plus(Zeit::heute(), $i), $paket)) return true;
        return false;
    }

    /** Beispiel für die Einstellungen: nächster Tag mit Zeiten, wenn noch nichts vergeben ist. @return array{tag:string, zahl:int, luft:int, online:int, team:int, telefon:int}|null */
    public static function beispiel(array $a, array $paket): ?array {
        if (!($b = OnlineAngebot::beispiel($a, $paket))) return null;
        $online = (int)$a['online'] === 1 ? $b['online'][(int)$a['homepage_anteil']] ?? 0 : 0;
        $uebrig = max(0, $b['zahl'] - $b['luft'] - $online);
        return ['tag' => $b['tag'], 'zahl' => $b['zahl'], 'luft' => $b['luft'], 'online' => $online, 'team' => min($uebrig, OnlineAngebot::TEAM_MIN), 'telefon' => max(0, $uebrig - OnlineAngebot::TEAM_MIN)];
    }
}
