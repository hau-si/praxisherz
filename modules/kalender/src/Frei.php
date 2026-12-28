<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Freie Zeiten berechnen – eine einzige Stelle für alle Wege. Reihenfolge: Terminzeiten dieses Tages (Zeitplan) samt denen, die andere abgeben (Abgeben) → Schließung, Feiertag, geschlossene Stunden → Person nicht da (Ressourcen) → Arbeitsplatz nicht besetzt (Dienstplan) →
 * vergebene Kästchen samt Zeit davor und danach → Tag gesperrt (Tagessperre) oder jemand fällt aus (Ausfall) → Zeit gesperrt (Zeitsperre) → online angeboten (Klasse Online) → unterbesetzt (Besetzung) → Höchstzahl je Zeitraum, am Tag und in der Woche (Obergrenze) → Luft.
 * Jede Zeit nennt den Grund, wenn sie nicht frei ist; mehr = nur das Team vergibt sie, mit Rückfrage (unterbesetzt, Höchstzahl oder Luft). online = die Zeit steht gerade auf der Homepage: Das Team muss sie erst holen.
 * Braucht eine Terminart einen Arbeitsplatz, laufen dort nie mehr Termine zugleich, als Personen eingeteilt sind und Plätze da sind; unbesetzt = dort ist in dieser Zeit niemand eingeteilt.
 * Hier wird nur gerechnet. Dass niemand doppelt bucht, entscheidet beim Vergeben der einmalige Schlüssel der Kästchen (Termine).
 */
final class Frei {
    /** Ein Kästchen in Sekunden. */
    public const KASTEN = 300;
    /** Grund einer Zeit, die gerade der Homepage gehört. */
    public const ONLINE = 'online angeboten';
    public const VOLL = 'Höchstzahl erreicht';
    public const LUFT = 'Luft';
    public const KNAPP = 'Unterbesetzt';
    /** Zeit, die gerade jemand am Telefonmenü wählt (Menue); höchstens fünf Minuten. */
    public const TELEFON = 'wird gerade am Telefon vergeben';
    /** Ein Anlass verlangt länger als die Terminart: Terminart → Minuten. Nur für die Seite, die gerade Zeiten zeigt; beim Vergeben steht die Dauer ausdrücklich da. @var array<string,int> */
    public static array $laenger = [];
    /** Dauer aus einer Abfrage der Seite (/frei, /wunsch, /mehrere); Unbrauchbares gilt nicht. */
    public static function laengerAus(array $in): void {
        $m = $in['dauer'] ?? null;
        if (is_string($m) && ctype_digit($m) && (int)$m >= Terminarten::DAUER_MIN && (int)$m <= Terminarten::DAUER_MAX && (int)$m % 5 === 0 && is_string($in['art'] ?? null)) self::$laenger = [$in['art'] => (int)$m];
    }
    /** So viele Tage voraus sucht das Team höchstens nach einer freien Zeit. */
    public const VORAUS = 92;

    /**
     * Alle Zeiten einer Terminart an einem Tag, jeder Beginn einmal. $ohne = Termin, dessen Kästchen als frei gelten (beim Verlegen der eigene); $person = nur bei ihr (0 = egal). $ohneMenue = als hielte das Telefonmenü gerade nichts (nur für das Angebot der Homepage). $dauer = Minuten, wenn der Anlass es anders verlangt als die Terminart.
     * da = Personen, die dort Termine haben könnten, bei = wo davon noch frei ist (nur, wenn es mehrere sind); offen = nur Vergebenes oder Angebotenes steht im Weg; geliehen, quelle = Name und Kennung der Terminart, die diese Zeit abgibt.
     * @param array<string,mixed> $paket Oeffnung::paket()
     * @return array{art:string, tag:string, dauer:int, zu:string, plan:array{plan:int,regel:string,text:string}, bleibt:int, fenster:list<array{id:int,von:int,bis:int,hoechstens:int,rest:?int,geliehen:string}>, plaetze:list<array{beginn:int,ende:int,uhr:string,frei:bool,grund:string,mehr:bool,online:bool,offen:bool,luft:bool,knapp:bool,sperre:int,voll:string,unbesetzt:bool,fenster:int,ressourcen:list<array{0:int,1:int}>,da:list<int>,bei:list<int>,geliehen:string,quelle:string}>}
     */
    public static function tag(string $kennung, string $tag, array $paket, int $ohne = 0, int $person = 0, bool $ohneMenue = false, int $dauer = 0): array {
        $art = Terminarten::eine($kennung);
        $o = ['art' => $kennung, 'tag' => $tag, 'dauer' => (int)($art['dauer'] ?? 0), 'zu' => '', 'plan' => ['plan' => 0, 'regel' => 'normal', 'text' => ''], 'bleibt' => 100, 'fenster' => [], 'plaetze' => []];
        if (!$art || !(int)$art['aktiv']) return ['zu' => 'Terminart ausgeschaltet'] + $o;
        $o['plan'] = Zeitplan::fuer($kennung, $tag, $paket);
        $fenster = Zeitplan::vonPlan($o['plan']['plan'], $kennung, Zeit::wochentag($tag));
        // Andere Zeiten ganz ohne Zeit heißen „keine Termine“: Dann gibt es auch keine von anderen
        if (!$fenster && $o['plan']['regel'] !== 'normal' && !array_filter(Zeitplan::zeiten($o['plan']['plan']))) return $o;
        $fenster = [...$fenster, ...Abgeben::fenster($kennung, $tag, $paket, $fenster)];
        if (!$fenster) return $o;
        $o['bleibt'] = $bleibt = Besetzung::bleibt($art, $tag, $o['plan']['regel']);
        $lage = Oeffnung::tag($paket, $tag);
        $o['zu'] = $lage['zu'];
        $belegt = self::belegt($tag, $ohne);
        // Was das Telefonmenü gerade hält: Die Zeit ist belegt, der Grund aber ein anderer
        $menue = Menue::gehalten($tag);
        $ohneTelefon = $menue ? array_diff_key($belegt, array_flip(array_merge(...array_column($menue, 'kaestchen')))) : $belegt;
        if ($ohneMenue) $belegt = $ohneTelefon;
        $fest = array_diff($belegt, ['homepage', 'wird_geholt']);                 // was auch ohne die Homepage belegt wäre
        $bedarf = self::bedarf($kennung);
        $kap = self::kapazitaet($bedarf, $tag);
        $leute = array_column($bedarf[1] ?? [], 0);
        $weg = Ressourcen::weg($leute, $tag);
        $jetzt = Zeit::jetzt();
        $dauer = $o['dauer'] = $dauer ?: (self::$laenger[$kennung] ?? $o['dauer']);
        $sperre = Tagessperre::gilt($tag) ? Tagessperre::GRUND : '';
        $sperren = $sperre === '' ? Zeitsperre::amTag($tag) : [];
        $grenze = Obergrenze::rest($kennung, $tag, $ohne, $ohneMenue)['text'];
        $je = [];
        foreach ($fenster as $f) {
            $wer = $f['ressource'] ? array_values(array_intersect($leute, [$f['ressource']])) : (isset($f['nur']) ? array_values(array_intersect($leute, $f['nur'])) : $leute);
            if ($person && in_array($person, $leute, true)) $wer = array_values(array_intersect($wer, [$person]));
            if ($leute && !$wer) continue;                               // Zeiten einer Person, die gerade nicht eingeteilt oder nicht gewünscht ist
            $raum = [$tag, $kennung, (int)Zeit::punkt($tag, (int)$f['von']), (int)Zeit::punkt($tag, (int)$f['bis'])];
            // Gezählt werden die Nummern und die Termine selbst: Wer vor der Höchstzahl oder darüber hinaus vergeben wurde, hat keine Nummer
            // Was gerade online angeboten ist oder am Telefon gewählt wird, zählt mit
            $haelt = array_filter($menue, static fn(array $z): bool => $z['terminart'] === $kennung && $z['beginn'] >= $raum[2] && $z['beginn'] < $raum[3]);
            $da = $f['hoechstens'] === null ? 0 : max(Speicher::zahl('SELECT COUNT(*) FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ? AND (termin IS NULL OR termin <> CAST(? AS INTEGER))', [$f['id'], $tag, $kennung, $ohne]) - ($ohneMenue ? count(array_filter($haelt, static fn(array $z): bool => $z['kontingent'] > 0)) : 0),
                ($ohneMenue ? 0 : count($haelt)) + Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND tag = ? AND terminart = ? AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER)", $raum)
                + Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND terminart = ? AND eingeschoben = 0 AND stand NOT IN ('abgesagt', 'verlegt') AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER) AND id <> CAST(? AS INTEGER)",
                    [...$raum, $ohne]));
            $o['fenster'][] = ['id' => (int)$f['id'], 'von' => (int)$f['von'], 'bis' => (int)$f['bis'], 'hoechstens' => (int)$f['hoechstens'], 'rest' => $f['hoechstens'] === null ? null : (int)$f['hoechstens'] - $da, 'geliehen' => $f['geliehen'] ?? ''];
            $voll = $f['hoechstens'] !== null && $da >= (int)$f['hoechstens'];
            // Im selben Zeitraum verlegen macht es nicht voller
            if ($voll && $ohne && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE tag = ? AND terminart = ? AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER) AND id = CAST(? AS INTEGER) AND eingeschoben = 0', [...$raum, $ohne])) $voll = false;
            $volltext = $voll ? 'Die Höchstzahl für diesen Zeitraum ist erreicht.' : $grenze;
            for ($m = (int)$f['von']; $m + $dauer <= (int)$f['bis']; $m += max(5, (int)$art['takt'])) {
                $spanne = self::spanne($tag, $m, $dauer);
                if ($spanne === null) continue;                          // Zeitumstellung: diese Uhrzeit gibt es nicht oder zweimal
                [$beginn, $ende] = $spanne;
                $anwesend = $weg ? array_values(array_filter($wer, static fn(int $id): bool => !Ressourcen::fehlt($weg[$id] ?? '', $m, $m + $dauer))) : $wer;
                $zeitsperre = Zeitsperre::trifft($sperren, $m, $m + $dauer);
                $moeglich = $anwesend;
                if (!$zeitsperre && $sperren) {
                    $moeglich = array_values(array_filter($anwesend, static fn(int $id): bool => !Zeitsperre::trifft($sperren, $m, $m + $dauer, $id)));
                    if ($anwesend && !$moeglich) { $zeitsperre = Zeitsperre::trifft($sperren, $m, $m + $dauer, $anwesend[0]); $moeglich = $anwesend; }
                }
                // Fällt die ganze Praxis aus oder jeder, der könnte, gibt es hier nichts Neues; sonst bleiben die anderen
                $aus = Ausfall::sperrt($beginn, $ende, $moeglich);
                if (!$aus) $moeglich = Ausfall::da($beginn, $ende, $moeglich);
                $dafuer = self::nur($bedarf, $moeglich);
                $wo = self::ressourcen($dafuer, $belegt, $beginn, $ende, $art, $kap);
                $online = $wo === null && self::ressourcen($dafuer, $fest, $beginn, $ende, $art, $kap) !== null;
                $leer = $wo === null && !$online ? self::unbesetzt($kap, $beginn, $ende) : '';
                $luft = false;
                for ($x = $m; $x === $m || $x < $m + $dauer; $x += (int)$art['dauer']) $luft = $luft || self::istLuft($art, (int)$f['von'], (int)$f['bis'], $x);
                $knapp = Besetzung::gestrichen($art, $bleibt, (int)$f['von'], $m);
                // Was die abgebende Terminart frei halten will, bleibt auch für andere frei
                foreach ($f['frei_halten'] ?? [] as [$von, $bis, $was]) if ($m < $bis && $m + $dauer > $von) { if ($was === self::LUFT) $luft = true; else $knapp = true; }
                $grund = Oeffnung::grund($lage, $m, $m + $dauer) ?: ($leute && !$anwesend ? Ressourcen::nichtDa($wer) : ($wo === null && !$online ? ($leer !== '' ? $leer : ($menue && self::ressourcen($dafuer, $ohneTelefon, $beginn, $ende, $art, $kap) !== null ? self::TELEFON : 'belegt')) : ($ende <= $jetzt ? 'vorbei' : ($aus ? Tagessperre::GRUND : $sperre))));
                $gesperrt = $grund === '' && $zeitsperre ? $zeitsperre['id'] : 0;
                $grund = $grund ?: ($gesperrt ? Zeitsperre::text($zeitsperre) : '');
                $offen = $grund === '';
                if ($offen) $grund = $online ? self::ONLINE : ($knapp ? self::KNAPP : ($volltext !== '' ? self::VOLL : ($luft ? self::LUFT : '')));
                $platz = ['beginn' => $beginn, 'ende' => $ende, 'uhr' => Zeit::uhr($m), 'frei' => $grund === '', 'grund' => $grund, 'mehr' => $offen && in_array($grund, [self::KNAPP, self::VOLL, self::LUFT], true), 'online' => $offen && $online, 'offen' => $offen,
                    'luft' => $luft, 'knapp' => $knapp, 'sperre' => $gesperrt, 'voll' => $grund === self::VOLL ? $volltext : '', 'unbesetzt' => $leer !== '' && $grund === $leer, 'fenster' => (int)$f['id'], 'ressourcen' => $wo ?? [], 'da' => $moeglich,
                    'bei' => $wo === null || count($leute) < 2 ? [] : array_values(array_filter($moeglich, static fn(int $id): bool => self::ressourcen(self::nur($bedarf, [$id]), $belegt, $beginn, $ende, $art, $kap) !== null)),
                    'geliehen' => $f['geliehen'] ?? '', 'quelle' => $f['quelle'] ?? ''];
                $je[$beginn] = isset($je[$beginn]) ? self::zusammen($je[$beginn], $platz) : $platz;
            }
        }
        ksort($je);
        $o['plaetze'] = array_values($je);
        return $o;
    }

    /** Derselbe Beginn bei zwei Personen mit eigenen Zeiten: Es zählt, wo es eher geht; genannt werden beide. */
    private static function zusammen(array $a, array $b): array {
        $rang = static fn(array $p): int => $p['frei'] ? 4 : ($p['mehr'] ? 3 : ($p['online'] ? 2 : ($p['offen'] ? 1 : 0)));
        [$gut, $zweit] = $rang($b) > $rang($a) ? [$b, $a] : [$a, $b];
        $gleich = $rang($gut) === $rang($zweit);
        return ['da' => $zweit['offen'] ? [...$gut['da'], ...$zweit['da']] : $gut['da'], 'bei' => $gleich ? [...$gut['bei'], ...$zweit['bei']] : $gut['bei']] + $gut;
    }

    /** Bedarf, bei dem nur noch diese Personen zur Wahl stehen. @param array<int, list<array{0:int,1:int}>> $bedarf @param list<int> $personen @return array<int, list<array{0:int,1:int}>> */
    public static function nur(array $bedarf, array $personen): array {
        if (isset($bedarf[1])) $bedarf[1] = array_values(array_filter($bedarf[1], static fn(array $w): bool => in_array($w[0], $personen, true)));
        return $bedarf;
    }

    /**
     * „Luft“: Nach je „luft“ Zeiten (3–12, 0 = aus) bleibt eine frei, von Beginn des Zeitraums an gezählt. Sie liegt damit jeden Tag gleich, egal was schon vergeben ist.
     * Beginnen öfter Termine, als einer dauert, gilt jede Zeit als Luft, die in die freie hineinreicht. $von, $bis = Zeitraum, $m = Beginn der Zeit (Minuten)
     */
    public static function istLuft(array $art, int $von, int $bis, int $m): bool {
        if (($n = (int)($art['luft'] ?? 0)) < 1) return false;
        $schritt = self::schritt($art);
        foreach ([intdiv($m - $von, $schritt), intdiv($m - $von + (int)$art['dauer'] - 1, $schritt)] as $i) {
            $ab = $von + $i * $schritt; $ende = $ab + (int)$art['dauer'];
            if ($i % ($n + 1) === $n && $ende <= $bis && $m < $ende && $m + (int)$art['dauer'] > $ab) return true;
        }
        return false;
    }

    /** Abstand zweier Zeiten, die sich nicht überschneiden, samt Zeit davor und danach (Vielfaches des Takts). */
    public static function schritt(array $art): int { $takt = max(5, (int)$art['takt']); return max(1, (int)ceil(((int)($art['puffer_vor'] ?? 0) + (int)$art['dauer'] + (int)($art['puffer_nach'] ?? 0)) / $takt)) * $takt; }

    /** Zeiten eines Zeitraums und welche davon Luft sind, ohne Rücksicht auf einen Tag. @return array{zahl:int, luft:list<string>} */
    public static function luftZeiten(array $art, int $von, int $bis): array {
        $o = ['zahl' => 0, 'luft' => []];
        for ($m = $von; $m + (int)$art['dauer'] <= $bis; $m += max(5, (int)$art['takt'])) { $o['zahl']++; if (self::istLuft($art, $von, $bis, $m)) $o['luft'][] = Zeit::uhr($m); }
        return $o;
    }

    /** Rückfrage, bevor das Team eine Zeit mit „mehr“ vergibt. */
    public static function mehrText(array $p): string {
        return match ($p['grund']) { self::KNAPP => 'Wir sind an diesem Tag unterbesetzt. Diese Zeit bleibt sonst frei.', self::LUFT => 'Diese Zeit soll als Luft frei bleiben.', default => $p['voll'] };
    }

    /**
     * Die nächsten freien Zeiten. $haelfte: '' | 'vm' (Beginn vor 12 Uhr) | 'nm'. @param array<string,mixed> $paket
     * @return list<array<string,mixed>> Zeilen aus tag() mit zusätzlich „tag“
     */
    public static function naechste(string $kennung, array $paket, int $anzahl = 3, string $ab = '', string $haelfte = '', int $ohne = 0, int $person = 0): array {
        $o = [];
        if (!Zeitplan::hatZeiten($kennung)) return $o;
        $tag = max($ab !== '' ? $ab : Zeit::heute(), Zeit::heute());
        for ($i = 0; $i < self::VORAUS && count($o) < $anzahl; $i++, $tag = Zeit::plus($tag, 1)) foreach (self::tag($kennung, $tag, $paket, $ohne, $person)['plaetze'] as $p) {
            if (!$p['frei'] || ($haelfte !== '' && ($haelfte === 'vm') !== ($p['uhr'] < '12:00'))) continue;
            $o[] = ['tag' => $tag] + $p;
            if (count($o) >= $anzahl) break;
        }
        return $o;
    }

    /**
     * Vorschläge zum Verschieben: die nächste Zeit, dann zwei an anderen Tagen, abwechselnd vor- und nachmittags. Auf die andere Tageshälfte warten sie höchstens
     * 14 Tage; fehlen Tage, kommen die nächsten freien Zeiten dazu. Gleich gerechnet wird in dreiVorschlaege (anfrage.js der Homepage).
     * $weg = Beginn, der nicht vorkommen soll; $erste = schon gewählte Zeit, sie steht vorn. @return list<array<string,mixed>> Zeilen wie naechste()
     */
    public static function vorschlaege(string $kennung, array $paket, string $haelfte = '', int $ohne = 0, int $person = 0, int $weg = 0, ?array $erste = null): array {
        $alle = $tage = [];
        if (!Zeitplan::hatZeiten($kennung)) return $erste ? [$erste] : [];
        for ($i = 0, $tag = Zeit::heute(); $i < self::VORAUS && (count($tage) < 3 || $tag <= Zeit::plus((string)array_keys($tage)[2], 14)); $i++, $tag = Zeit::plus($tag, 1)) {
            // Drei Tage mit beiden Hälften genügen, weiter muss nicht gerechnet werden
            if ($haelfte !== '' ? count($tage) >= 4 : count(array_filter($tage, static fn(array $h): bool => count($h) === 2)) >= 4) break;
            foreach (self::tag($kennung, $tag, $paket, $ohne, $person)['plaetze'] as $p) {
                $h = $p['uhr'] < '12:00' ? 'vm' : 'nm';
                if (!$p['frei'] || $p['beginn'] === $weg || $p['beginn'] === ($erste['beginn'] ?? 0) || ($haelfte !== '' && $haelfte !== $h)) continue;
                $alle[] = ['tag' => $tag] + $p; $tage[$tag][$h] = true;
            }
        }
        $o = $erste ? [$erste] : array_slice($alle, 0, 1);
        while ($o && count($o) < 3) {
            $da = array_column($o, 'tag');
            $frei = array_values(array_filter($alle, static fn(array $p): bool => !in_array($p['tag'], $da, true)));
            if (!$frei) break;
            $letzte = $o[count($o) - 1]['uhr'] < '12:00'; $bis = Zeit::plus($frei[0]['tag'], 14);
            $o[] = array_values(array_filter($frei, static fn(array $p): bool => ($p['uhr'] < '12:00') !== $letzte && $p['tag'] <= $bis))[0] ?? $frei[0];
        }
        foreach ($alle as $p) if (count($o) < 3 && !in_array($p['beginn'], array_column($o, 'beginn'), true)) $o[] = $p;
        $rest = array_slice($o, 1); usort($rest, static fn(array $a, array $b): int => $a['beginn'] <=> $b['beginn']);
        return array_merge(array_slice($o, 0, 1), $rest);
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

    /** Aus jeder Gruppe wird eine Ressource gebraucht. @return array<int, list<array{0:int,1:int,2:int}>> Gruppe → [Ressource, Zahl der Spuren, Bereich der Basis (0 = kein Arbeitsplatz)] */
    public static function bedarf(string $kennung): array {
        $o = [];
        foreach (Speicher::zeilen('SELECT b.gruppe, r.id, r.spuren, r.bereich FROM bedarf b JOIN ressourcen r ON r.id = b.ressource WHERE b.terminart = ? AND r.aktiv = 1 ORDER BY b.gruppe, r.id', [$kennung]) as $z) $o[(int)$z['gruppe']][] = [(int)$z['id'], max(1, (int)$z['spuren']), (int)$z['bereich']];
        return $o;
    }

    /**
     * Wie viele sind an den Arbeitsplätzen dieses Bedarfs eingeteilt? Was hier fehlt, hat keine Grenze: keine Arbeitsplätze, kein Dienstplan, Woche ohne Dienstplan.
     * @param array<int, list<array{0:int,1:int,2:int}>> $bedarf @return array<int, array<int,int>> Ressource → Kästchen → Eingeteilte
     */
    public static function kapazitaet(array $bedarf, string $tag): array {
        $o = [];
        foreach ($bedarf as $wahl) foreach ($wahl as [$r, , $bereich]) if ($bereich > 0 && ($zahl = Dienstplan::amTag($bereich, $tag)) !== null) {
            [$von, $bis] = [intdiv((int)Zeit::punkt($tag, 0), self::KASTEN), intdiv((int)Zeit::punkt($tag, 1440), self::KASTEN)];
            // Am Tag der Zeitumstellung zählt die Uhrzeit, nicht der Abstand zu Mitternacht
            for ($z = $von; $z < $bis; $z++) $o[$r][$z] = $zahl[$bis - $von === 288 ? $z - $von : intdiv(Zeit::minuteVon($z * self::KASTEN), 5)];
        }
        return $o;
    }

    /** „Labor nicht besetzt“, wenn dort während des Termins einmal niemand eingeteilt ist, sonst ''. @param array<int, array<int,int>> $kap kapazitaet() */
    public static function unbesetzt(array $kap, int $beginn, int $ende): string {
        foreach ($kap as $r => $je) for ($z = intdiv($beginn, self::KASTEN); $z * self::KASTEN < $ende; $z++) if (($je[$z] ?? 1) === 0) return implode('', Ressourcen::namen([$r])) . ' nicht besetzt';
        return '';
    }

    /** Kästchen einer Zeit: [Nummer, Art] mit Puffer davor und danach. @return list<array{0:int,1:string}> */
    public static function kaestchen(int $beginn, int $ende, array $art): array {
        $o = [];
        for ($t = $beginn - (int)$art['puffer_vor'] * 60; $t < $ende + (int)$art['puffer_nach'] * 60; $t += self::KASTEN) $o[] = [intdiv($t, self::KASTEN), $t >= $beginn && $t < $ende ? 'termin' : 'puffer'];
        return $o;
    }

    /**
     * Je Gruppe die erste Ressource, bei der alle Kästchen frei sind. null = nicht frei. $kap = kapazitaet(): An einem Arbeitsplatz laufen höchstens so viele Termine zugleich, wie Personen eingeteilt sind;
     * die Zeit davor und danach braucht niemanden zusätzlich, wenn dort sonst nichts ist. Ohne $kap zählen nur die Plätze (Einschieben, Zurückholen). Termine auf Plätzen, die es nicht mehr gibt, zählen immer mit.
     * @param array<int, list<array{0:int,1:int,2:int}>> $bedarf @param array<string,string> $belegt @param array<int, array<int,int>> $kap @return list<array{0:int,1:int}>|null
     */
    public static function ressourcen(array $bedarf, array $belegt, int $beginn, int $ende, array $art, array $kap = []): ?array {
        $kaestchen = self::kaestchen($beginn, $ende, $art);
        $o = [];
        foreach ($bedarf as $wahl) {
            foreach ($wahl as [$r, $spuren]) for ($s = 0; $s < $spuren; $s++) {
                foreach ($kaestchen as [$z]) if (isset($belegt["$r.$s.$z"])) continue 2;
                if (!self::reicht($kap[$r] ?? [], $r, $spuren, $kaestchen, $belegt)) continue 2;
                $o[] = [$r, $s];
                continue 3;
            }
            return null;
        }
        return $o ?: null;
    }

    /** Ist bei $r in jedem Kästchen noch ein Platz und am Arbeitsplatz noch jemand für einen weiteren Termin da? $spuren = Plätze, die es dort heute gibt. @param array<int,int> $kap @param list<array{0:int,1:string}> $kaestchen @param array<string,string> $belegt */
    private static function reicht(array $kap, int $r, int $spuren, array $kaestchen, array $belegt): bool {
        foreach ($kaestchen as [$z, $was]) {
            $n = 0;
            for ($s = 0; $s < Ressourcen::SPUREN_MAX; $s++) if (isset($belegt["$r.$s.$z"])) $n++;
            if ($n >= min($spuren, isset($kap[$z]) ? ($was === 'termin' ? $kap[$z] : max(1, $kap[$z])) : $spuren)) return false;
        }
        return true;
    }
}
