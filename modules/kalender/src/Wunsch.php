<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wunschzeit beim Vergeben und Verlegen (nur Team): „in 6 Wochen“, „3 Mon“, „nach dem 15.03.“, dazu vormittags oder nachmittags und Wochentage. Gezeigt werden
 * alle passenden freien Zeiten nach Tagen; passt nichts, das Nächstliegende mit klarem Hinweis und ohne Vorauswahl. Nie Angaben zu anderen Patienten.
 */
final class Wunsch {
    /** Knöpfe: Text für das Eingabefeld → Aufschrift */
    public const KNOEPFE = ['in 1 Woche' => '1 Woche', 'in 2 Wochen' => '2 Wochen', 'in 4 Wochen' => '4 Wochen', 'in 6 Wochen' => '6 Wochen', 'in 3 Monaten' => '3 Monaten', 'in 6 Monaten' => '6 Monaten', 'in 12 Monaten' => '12 Monaten'];
    public const NICHT = 'Bitte so schreiben: in 6 Wochen, in 3 Monaten, 15.03. oder nach dem 15.03.';
    /** So viele Tage mit freien Zeiten stehen höchstens nebeneinander; so weit wird um die Wunschzeit herum nach dem Nächstliegenden gesucht. */
    public const TAGE = 12;
    private const UMKREIS = 45;
    private const HOECHSTENS = 400;
    private const ZAHLEN = ['ein' => 1, 'eine' => 1, 'einem' => 1, 'einer' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12];
    private const MONATE = ['jan' => 1, 'feb' => 2, 'mär' => 3, 'mae' => 3, 'apr' => 4, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'dez' => 12];

    /**
     * Text verstehen. ziel = Tag, um den es geht; von bis = Zeitraum, in dem alles passt; text = was verstanden wurde; haelfte und tage, wenn sie im Text stehen.
     * Ohne Zeitangabe ziel = '' (so bald wie möglich). null = nicht verstanden. @return array{ziel:string, von:string, bis:string, text:string, haelfte:string, tage:list<int>}|null
     */
    public static function lesen(string $text): ?array {
        $heute = Zeit::heute();
        $t = ' ' . mb_strtolower(trim((string)preg_replace('/[\s,;]+/u', ' ', rtrim(mb_substr($text, 0, 80), ' .!?')))) . ' ';
        $o = ['ziel' => '', 'von' => $heute, 'bis' => '', 'text' => 'so bald wie möglich', 'haelfte' => '', 'tage' => []];
        $t = (string)preg_replace(['/ so (?:bald|schnell) wie möglich /u', '/ (?:einem )?(?:halbe[ns]?|½|1\/2) jahr /u'], [' bald ', ' 6 monaten '], $t);
        $nimm = static function (string $muster) use (&$t): ?array { if (!preg_match($muster, $t, $m)) return null; $t = (string)preg_replace($muster, ' ', $t, 1); return $m; };
        if ($nimm('/ (?:am )?(?:vormittags?|vorm\.?|vm|morgens|früh) /u')) $o['haelfte'] = 'vm';
        elseif ($nimm('/ (?:am )?(?:nachmittags?|nachm\.?|nm) /u')) $o['haelfte'] = 'nm';
        foreach (array_values(Zeit::TAGE) as $i => $name) while ($nimm('/ (?:am |und |oder )?(?:' . mb_strtolower($name) . 's?|' . mb_strtolower(mb_substr($name, 0, 2)) . '\.?) /u')) $o['tage'][] = $i + 1;
        $o['tage'] = array_values(array_unique($o['tage']));
        $um = static function (string $ziel, int $spiel) use (&$o, $heute): array { return ['ziel' => $ziel, 'von' => max($heute, Zeit::plus($ziel, -$spiel)), 'bis' => Zeit::plus($ziel, $spiel), 'text' => 'um ' . self::tag($ziel)] + $o; };
        $zahl = '(\d{1,3}|' . implode('|', array_keys(self::ZAHLEN)) . ')';
        $wert = static fn(string $z): int => self::ZAHLEN[$z] ?? (int)$z;
        $t = trim($t);
        if ($t === '' || preg_match('/^(sofort|bald|nächster?|egal)$/uD', $t)) return $o;
        if (preg_match('/^(heute|morgen|übermorgen)$/uD', $t)) return $um(Zeit::plus($heute, ['heute' => 0, 'morgen' => 1, 'übermorgen' => 2][$t]), 0);
        if (preg_match('/^(diese|nächste|kommende|übernächste) woche$/uD', $t, $m)) {
            $mo = Zeit::plus(Zeit::montag($heute), ['diese' => 0, 'nächste' => 7, 'kommende' => 7, 'übernächste' => 14][$m[1]]);
            return ['ziel' => max($heute, $mo), 'von' => max($heute, $mo), 'bis' => Zeit::plus($mo, 6), 'text' => $m[1] . ' Woche (' . Zeit::datum($mo) . ' bis ' . Zeit::datum(Zeit::plus($mo, 6)) . ')'] + $o;
        }
        if (preg_match('/^(?:in |nach )?(?:ca\.? |etwa |ungefähr )?' . $zahl . ' ?(tage?n?|t|wochen?|wo\.?|w|monate?n?|mon\.?|m|jahre?n?|j)$/uD', $t, $m)) {
            $n = $wert($m[1]);
            $was = $m[2][0];
            $ziel = match ($was) { 't' => Zeit::plus($heute, $n), 'w' => Zeit::plus($heute, 7 * $n), default => self::monate($heute, $was === 'j' ? 12 * $n : $n) };
            return $n < 1 || Zeit::abstand($heute, $ziel) > self::HOECHSTENS ? null : $um($ziel, $was === 't' ? min(3, intdiv($n, 3)) : ($was === 'w' ? 7 : 14));
        }
        $vorn = '(ab|ab dem|nach|nach dem|bis|bis zum|spätestens|spätestens am|um|um den|am|ca\.?)';
        if (preg_match('/^(?:' . $vorn . ' )?(?:(\d{1,2})\. ?(?:(\d{1,2})\.?|([a-zä]{3,9})\.?)(?: ?(\d{4}|\d{2}))?|(\d{4})-(\d{2})-(\d{2}))$/uD', $t, $m)) {
            $tag = ($m[6] ?? '') !== '' ? Zeit::tag($m[6] . '-' . $m[7] . '-' . $m[8]) : self::datum((int)$m[2], ($m[3] ?? '') !== '' ? (int)$m[3] : (self::MONATE[mb_substr($m[4], 0, 3)] ?? 0), $m[5] ?? '');
            if ($tag === null || $tag < $heute || Zeit::abstand($heute, $tag) > self::HOECHSTENS) return null;
            return match (strtok($m[1] ?: 'am', ' ')) {
                'nach' => ['ziel' => Zeit::plus($tag, 1), 'von' => Zeit::plus($tag, 1), 'bis' => Zeit::plus($tag, 21), 'text' => 'nach dem ' . substr(self::tag($tag), 4)] + $o,
                'ab' => ['ziel' => $tag, 'von' => $tag, 'bis' => Zeit::plus($tag, 21), 'text' => 'ab ' . self::tag($tag)] + $o,
                'bis', 'spätestens' => ['ziel' => $tag, 'von' => max($heute, Zeit::plus($tag, -21)), 'bis' => $tag, 'text' => 'bis ' . self::tag($tag)] + $o,
                'um', 'ca', 'ca.' => $um($tag, 7),
                default => ['text' => 'am ' . self::tag($tag)] + $um($tag, 0),
            };
        }
        if (preg_match('/^(?:(anfang|mitte|ende|im) )?([a-zä]{3,9})\.?$/uD', $t, $m) && isset(self::MONATE[mb_substr($m[2], 0, 3)]) && preg_match('/^(januar|februar|märz|maerz|april|mai|juni|juli|august|september|oktober|november|dezember|jan|feb|mär|apr|jun|jul|aug|sept?|okt|nov|dez)$/uD', $m[2])) {
            $mon = self::MONATE[mb_substr($m[2], 0, 3)];
            $jahr = (int)substr($heute, 0, 4) + ($mon < (int)substr($heute, 5, 2) ? 1 : 0);
            $erster = sprintf('%04d-%02d-01', $jahr, $mon);
            $letzter = Zeit::plus(self::monate($erster, 1), -1);
            [$von, $bis] = match ($m[1]) { 'anfang' => [$erster, Zeit::plus($erster, 9)], 'mitte' => [Zeit::plus($erster, 9), Zeit::plus($erster, 20)], 'ende' => [Zeit::plus($letzter, -9), $letzter], default => [$erster, $letzter] };
            if ($bis < $heute || Zeit::abstand($heute, $von) > self::HOECHSTENS) return null;
            return ['ziel' => max($heute, $von), 'von' => max($heute, $von), 'bis' => $bis, 'text' => Zeit::datum(max($heute, $von)) . ' bis ' . self::tag($bis)] + $o;
        }
        return null;
    }

    /** „Di, 23.02.“, im nächsten Jahr mit Jahreszahl */
    private static function tag(string $tag): string { return str_replace(' ', ', ', Zeit::kurz($tag)) . (substr($tag, 0, 4) !== substr(Zeit::heute(), 0, 4) ? substr($tag, 0, 4) : ''); }

    /** Tag und Monat ohne Jahr: der nächste, der kommt. */
    private static function datum(int $tag, int $monat, string $jahr): ?string {
        $heute = Zeit::heute();
        $j = $jahr === '' ? (int)substr($heute, 0, 4) : (int)$jahr + (strlen($jahr) === 2 ? 2000 : 0);
        $d = Zeit::tag(sprintf('%04d-%02d-%02d', $j, $monat, $tag));
        return $jahr === '' && ($d === null || $d < $heute) ? Zeit::tag(sprintf('%04d-%02d-%02d', $j + 1, $monat, $tag)) : $d;
    }

    /** Derselbe Tag einige Monate später; den 31. gibt es nicht überall, dann der letzte des Monats. */
    public static function monate(string $tag, int $n): string {
        $m = (int)substr($tag, 0, 4) * 12 + (int)substr($tag, 5, 2) - 1 + $n;
        for ($t = (int)substr($tag, 8, 2); $t > 27; $t--) if (($d = Zeit::tag(sprintf('%04d-%02d-%02d', intdiv($m, 12), $m % 12 + 1, $t))) !== null) return $d;
        return sprintf('%04d-%02d-%02d', intdiv($m, 12), $m % 12 + 1, $t);
    }

    /** Freie Zeiten je Tag, erste Tage ab $von in Schrittrichtung. @param list<int> $tage Wochentage, [] = alle @return array<string, list<array<string,mixed>>> */
    private static function frei(string $art, array $paket, string $von, string $bis, string $haelfte, array $tage, int $ohne, int $hoechstens, int $schritt = 1, int $person = 0): array {
        $o = [];
        $heute = Zeit::heute();
        for ($t = $von; $schritt > 0 ? $t <= $bis : $t >= $bis; $t = Zeit::plus($t, $schritt)) {
            if ($t < $heute || ($tage && !in_array(Zeit::wochentag($t), $tage, true))) continue;
            $z = array_values(array_filter(Frei::tag($art, $t, $paket, $ohne, $person)['plaetze'], static fn(array $p): bool => $p['frei'] && ($haelfte === '' || ($haelfte === 'vm') === ($p['uhr'] < '12:00'))));
            if (!$z) continue;
            $o[$t] = $z;
            if (count($o) >= $hoechstens) break;
        }
        return $o;
    }

    /**
     * Alle passenden freien Zeiten. $haelfte und $tage aus den Knöpfen; was im Text steht, geht vor. $ohne = Termin, der verlegt wird (seine eigene Zeit fehlt).
     * @param list<int> $tage @return array{verstanden:string, hinweis:string, fehler:string, beste:int, tage:list<array{tag:string, zeiten:list<array{beginn:int, uhr:string, wann:string}>}>}
     */
    public static function suchen(string $art, array $paket, string $text, string $haelfte = '', array $tage = [], int $ohne = 0, int $person = 0): array {
        $leer = ['verstanden' => '', 'hinweis' => '', 'fehler' => '', 'beste' => 0, 'tage' => []];
        $w = self::lesen($text);
        if ($w === null) return ['fehler' => self::NICHT] + $leer;
        $haelfte = $w['haelfte'] !== '' ? $w['haelfte'] : (in_array($haelfte, ['vm', 'nm'], true) ? $haelfte : '');
        $tage = $w['tage'] ?: $tage;
        $bald = $w['ziel'] === '';
        $eigen = $ohne ? (int)(Speicher::zeile('SELECT beginn FROM termine WHERE id = ?', [$ohne])['beginn'] ?? 0) : 0;
        $gut = $bald ? self::frei($art, $paket, $w['von'], Zeit::plus($w['von'], Frei::VORAUS), $haelfte, $tage, $ohne, 5, 1, $person) : self::frei($art, $paket, $w['von'], $w['bis'], $haelfte, $tage, $ohne, 99, 1, $person);
        $gut = self::ohneEigene($gut, $eigen);
        $ziel = $bald ? $w['von'] : $w['ziel'];
        $naechste = static function (array $z, int $n) use ($ziel): array {
            uksort($z, static fn(string $a, string $b): int => (abs(Zeit::abstand($ziel, $a)) <=> abs(Zeit::abstand($ziel, $b))) ?: strcmp($a, $b));
            return array_slice($z, 0, $n, true);
        };
        $hinweis = '';
        $beste = 0;
        if ($gut) {
            $alle = count($gut);
            $gut = $naechste($gut, self::TAGE);
            $beste = (int)$gut[array_key_first($gut)][0]['beginn'];
            if ($alle > self::TAGE) $hinweis = 'Gezeigt sind die ' . self::TAGE . ' Tage, die am nächsten liegen.';
        } else {
            // Das Nächstliegende: dieselben Wünsche etwas früher und später, und ohne Wochentag und Tageszeit im gewünschten Zeitraum
            $hinweis = self::nichts($w, $haelfte, $tage);
            $such = static fn(string $von, string $bis, string $h, array $t, int $n, int $schritt = 1): array => self::ohneEigene(self::frei($art, $paket, $von, $bis, $h, $t, $ohne, $n, $schritt, $person), $eigen);
            $vorher = $bald ? [] : $such(Zeit::plus($w['von'], -1), Zeit::plus($w['von'], -self::UMKREIS), $haelfte, $tage, 2, -1);
            $nachher = $bald ? [] : $such(Zeit::plus($w['bis'], 1), Zeit::plus($w['bis'], self::UMKREIS), $haelfte, $tage, 2);
            $gut = $naechste($vorher + $nachher, 3) + ($haelfte !== '' || $tage ? $naechste($such($w['von'], $bald ? Zeit::plus($w['von'], Frei::VORAUS) : $w['bis'], '', [], $bald ? 3 : 99), 3) : []);
            $hinweis .= $gut ? ' Am nächsten dran:' : ' Bitte einen anderen Zeitraum wählen.';
        }
        ksort($gut);
        $aus = [];
        $ab = Anruf::istAnruf((array)Terminarten::eine($art));
        foreach ($gut as $t => $z) {
            // Online angebotene Zeiten derselben Tage stehen mit da; gewählt wird von selbst nur eine freie
            foreach (Frei::tag($art, $t, $paket, $ohne, $person)['plaetze'] as $p) if (VergebenAnsicht::holbar($p) && $p['beginn'] !== $eigen && ($haelfte === '' || ($haelfte === 'vm') === ($p['uhr'] < '12:00'))) $z[] = $p;
            usort($z, static fn(array $a, array $b): int => $a['beginn'] <=> $b['beginn']);
            $aus[] = ['tag' => Zeit::kurz($t) . (substr($t, 0, 4) !== substr(Zeit::heute(), 0, 4) ? substr($t, 0, 4) : ''), 'zeiten' => array_map(static fn(array $p): array => ['beginn' => $p['beginn'], 'uhr' => $p['uhr'], 'wann' => Zeit::kurz($t) . ', ' . $p['uhr'] . ' Uhr', 'satz' => Zeit::satz($t, $p['uhr'], $ab)] + ($p['frei'] ? [] : ['online' => true, 'tag' => $t]), $z)];
        }
        return ['verstanden' => $w['text'] . self::dazu($haelfte, $tage), 'hinweis' => $hinweis, 'beste' => $beste, 'tage' => $aus] + $leer;
    }

    private static function ohneEigene(array $gut, int $eigen): array {
        return $eigen ? array_filter(array_map(static fn(array $z): array => array_values(array_filter($z, static fn(array $p): bool => $p['beginn'] !== $eigen)), $gut)) : $gut;
    }

    private static function tageszeit(string $haelfte, array $tage): string {
        $namen = array_map(static fn(int $n): string => mb_strtolower(array_values(Zeit::TAGE)[$n - 1]) . 's', $tage);
        return trim((count($namen) > 1 ? implode(', ', array_slice($namen, 0, -1)) . ' und ' . end($namen) : ($namen[0] ?? '')) . ' ' . (['vm' => 'vormittags', 'nm' => 'nachmittags'][$haelfte] ?? ''));
    }
    private static function dazu(string $haelfte, array $tage): string { return ($x = self::tageszeit($haelfte, $tage)) !== '' ? ', ' . $x : ''; }

    /** „Dienstags nachmittags ist um Di, 23.02. nichts frei.“ */
    private static function nichts(array $w, string $haelfte, array $tage): string {
        $x = self::tageszeit($haelfte, $tage);
        $wann = $w['ziel'] === '' ? 'in den nächsten 3 Monaten' : (preg_match('/^\d/', $w['text']) ? 'vom ' : '') . $w['text'];
        $satz = ($x !== '' ? $x . ' ist ' : '') . $wann . ($x !== '' ? '' : ' ist') . ' nichts frei.';
        return mb_strtoupper(mb_substr($satz, 0, 1)) . mb_substr($satz, 1);
    }
}
