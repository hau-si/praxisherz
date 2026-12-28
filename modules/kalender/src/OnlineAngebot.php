<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Welche Zeiten gehen auf die Homepage, und warum eine nicht? Regeln für eine einzelne Zeit stehen nur in hindernis(), Mengen nur in waehlen(): So stimmen Angebot (rechnen)
 * und Auskunft ans Team (warum) immer überein. Gerechnet wird in Online::schritt; hier belegt jede Zeit ihre Kästchen, bevor sie hinausgeht.
 * Mehrere Terminarten kommen Tag für Tag reihum dran, der Akuttermin zuerst: So verdrängt keine die andere. „Nur mit Terminlink“ gibt Zeiten erst ab, wenn jemand einen Link hat.
 */
final class OnlineAngebot {
    /** Neue Zeiten kommen gesammelt zur vollen zehnten Minute dazu: Sonst verriete das Angebot, was in der Praxis gerade geschah. */
    private const SAMMELN = 600;
    /** So viele freie Zeiten behält das Team heute mindestens; vom Telefonmenü an jedem Tag (MenueAngebot). */
    public const TEAM_MIN = 2;
    private const HOECHSTENS = 200;
    /** Weitere Terminarten: Bis hierhin rechnet auch der Dienst alle paar Sekunden nach; spätere Tage nach jeder Änderung und sonst zur vollen zehnten Minute. */
    private const NAH = 14;

    /**
     * Geht diese Zeit nach der festen Verteilung online? Die erste bleibt immer beim Team, Luft auch. Gezählt werden nur Zeiten, die weder Luft noch wegen Unterbesetzung gestrichen sind: Sonst
     * bliebe von „jede zweite“ online nichts übrig, wenn am Tag selbst nur jede zweite bleibt. $raum = Zeitraum mit von und bis, $m = Beginn (Minuten), $bleibt = Besetzung::bleibt()
     */
    private static function verteilt(array $art, array $raum, int $m, int $bleibt): bool {
        $schritt = Frei::schritt($art);                                       // überlappende Zeiten (Takt kürzer als die Dauer) gehen nie beide weg
        $weg = static fn(int $x): bool => Frei::istLuft($art, $raum['von'], $raum['bis'], $x) || Besetzung::gestrichen($art, $bleibt, $raum['von'], $x);
        if (($m - $raum['von']) % $schritt || $weg($m)) return false;
        if ((int)$art['homepage_anteil'] >= 100) return true;                 // nur mit Terminlink
        $i = 0;
        for ($x = $raum['von']; $x < $m; $x += $schritt) if (!$weg($x)) $i++;
        return match ((int)$art['homepage_anteil']) { 33 => $i % 3 === 2, 67 => $i % 3 !== 0, default => $i % 2 === 1 };
    }

    /** Ab wann geht dieser Tag online? 0 = sofort. „Abend vorher“ ist der Kalendertag davor, auch wenn das ein Sonntag oder Feiertag ist. */
    public static function freigabe(array $art, string $tag): int {
        if ($art['freigabe'] === 'sofort' || Ausfall::freigegeben($tag)) return 0;
        [$am, $m] = [$art['freigabe'] === 'abend' ? Zeit::plus($tag, -1) : $tag, (int)$art['freigabe_uhr']];
        return Zeit::punkt($am, $m) ?? (int)Zeit::punkt($am, $m + 60);          // Uhrzeit, die es bei der Zeitumstellung nicht oder zweimal gibt: eine Stunde später
    }

    /**
     * Was hält diese Zeit davon ab, online zu gehen? '' = nichts; nur was an der Zeit und den Einstellungen liegt, nicht am Stand der Homepage. Eine Stelle für das Angebot
     * (rechnen) und für die Auskunft ans Team (warum). Was gesperrt ist oder wo jemand ausfällt, kommt hier nicht an: Das sagt schon Frei::tag. $l = lage() dieses Tages
     */
    private static function hindernis(array $a, string $tag, array $p, array $l): string {
        return self::regel($a, $p, $l['bestaetigt'][$p['quelle']], !self::verteilt($a, $l['raeume'][$p['fenster']], Zeit::minuteVon($p['beginn']), $l['besetzt'])) ?: match (true) {
            Speicher::zahl('SELECT COUNT(*) FROM online WHERE terminart = ? AND beginn = ? AND bleibt = 1', [$a['kennung'], $p['beginn']]) > 0 => 'geholt',
            self::freigabe($a, $tag) > Zeit::jetzt() => 'spaeter',
            default => '',
        };
    }

    /**
     * Was für jeden gilt, der selbst bucht, auf der Homepage und am Telefonmenü (MenueAngebot): Luft und Unterbesetzung bleiben beim Team, nicht zu kurz vorher, in T2med gesperrt.
     * @param list<array{0:int,1:int}> $bestaetigt Zeiten, für die das jemand bestätigt hat (T2medSperre::amTag) @param bool $team fällt nach dem Anteil der Homepage ans Team
     */
    public static function regel(array $a, array $p, array $bestaetigt, bool $team = false): string {
        $m = Zeit::minuteVon($p['beginn']);
        return match (true) {
            $p['knapp'] => 'knapp',
            $p['luft'] => 'luft',
            $team => 'team',
            $p['beginn'] - (int)$a['vorlauf_min'] * 60 <= Zeit::jetzt() => 'kurz',
            !array_filter($bestaetigt, static fn(array $f): bool => $m >= $f[0] && $m + (int)$a['dauer'] <= $f[1]) => 'offen',
            default => '',
        };
    }

    /** Tage, für die online gebucht werden kann: bis zu vorlauf_tage voraus; 0 = heute und der nächste Tag mit Terminzeiten. @return list<string> */
    public static function tage(array $art, array $paket): array {
        $heute = Zeit::heute();
        if ((int)$art['vorlauf_tage'] > 0) return array_map(static fn(int $i): string => Zeit::plus($heute, $i), range(0, min(OnlineArten::tageMax($art), (int)$art['vorlauf_tage'])));
        for ($i = 1; $i <= Online::TAGE_MAX; $i++) {
            $tag = Zeit::plus($heute, $i);
            if (self::mitZeit($art, $tag, $paket)) return [$heute, $tag];
        }
        return [$heute];
    }

    /** Gibt es an diesem Tag Terminzeiten, die offen sind? Vergeben oder gesperrt dürfen sie sein; geschlossen, unterbesetzt, ohne Besetzung am Arbeitsplatz oder in der Zeit eines Ausfalls nicht. $ab = erst ab diesem Zeitpunkt */
    public static function mitZeit(array $art, string $tag, array $paket, int $ab = 0): bool {
        $lage = Oeffnung::tag($paket, $tag);
        foreach (Frei::tag((string)$art['kennung'], $tag, $paket)['plaetze'] as $p)
            if ($p['beginn'] >= $ab && !$p['knapp'] && !$p['unbesetzt'] && Oeffnung::grund($lage, $m = Zeit::minuteVon($p['beginn']), $m + (int)$art['dauer']) === '' && !Ausfall::sperrt($p['beginn'], $p['ende'], $p['da'])) return true;
        return false;
    }

    /**
     * Soll und Bestand vergleichen (in der Schreibsperre): was nicht mehr passt, wird geholt; Neues belegt erst hier seine Kästchen. $ganz = auch die Tage nach den nächsten zwei Wochen (weitere Terminarten);
     * ohne $ganz bleibt dort, was steht.
     */
    public static function rechnen(\PraxisherzModul $k, ?array $ist, bool $ganz = true): void {
        $jetzt = Zeit::jetzt();
        Menue::abgelaufen();
        $paket = Oeffnung::paket($k);
        $an = !Online::halt() && $k->nachrichtenBereit()['sms'];
        $bereit = $an && Online::bereit($ist);
        $sammel = $bereit && intdiv($jetzt, self::SAMMELN) !== (int)Speicher::wert('online_sammel', '0');      // nicht „größer“: Ging die Uhr einmal vor, käme sonst lange nichts mehr dazu
        $ganz = $ganz || $sammel;
        $bis = $ganz ? '9999-12-31' : Zeit::plus(Zeit::heute(), self::NAH);
        $eilig = $bereit && OnlineArten::kann() ? OnlineArten::eilig() : [];
        $ganzLink = $ganz || $eilig;
        $behalten = $aus = $tage = [];
        foreach (Speicher::zeilen('SELECT tag FROM tage WHERE online_aus = 1') as $z) $aus[$z['tag']] = true;
        $offen = $links = [];
        foreach ($an ? Online::arten() : [] as $a) {
            $weitere = OnlineArten::istWeitere($a);
            if ($weitere && !OnlineArten::kann()) continue;                                            // das Plugin kennt nur den Akuttermin
            if ($weitere && !(OnlineArten::weg($a) === 'link' ? $ganzLink : $ganz)) foreach (Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten' AND terminart = ? AND tag > ?", [$a['kennung'], $bis]) as $z) $behalten[(int)$z['nr']] = 1;
            if (OnlineArten::weg($a) === 'link') { $links[] = $a; continue; }
            $offen[(string)$a['kennung']] = $a;
            foreach (self::tage($a, $paket) as $tag) if (!isset($aus[$tag]) && (!$weitere || $tag <= $bis)) $tage[$tag][$weitere ? 1 : 0][] = (string)$a['kennung'];
        }
        ksort($tage);
        $akut = Online::art();
        $zahl = [0 => Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten' AND terminart = ?", [$akut]), 1 => Speicher::zahl("SELECT COUNT(*) FROM online o JOIN terminarten a ON a.kennung = o.terminart WHERE o.stand = 'angeboten' AND o.terminart <> ? AND a.online_weg = 'alle'", [$akut])];
        foreach ($tage as $tag => $x) foreach ([0, 1] as $w) {
            $zuege = [];
            foreach ($x[$w] ?? [] as $art) {
                $l = self::lage($a = $offen[$art], (string)$tag, $paket);
                self::bestand($l, $behalten);
                if ($sammel) $zuege[] = self::zuege($l, $zahl[$w], [self::HOECHSTENS, OnlineArten::HOECHSTENS][$w], static function (array $p) use ($a, $tag, $l, &$behalten): bool {
                    $nr = self::anbieten($a, (string)$tag, $p, $l['raeume'][$p['fenster']]);
                    if ($nr) $behalten[$nr] = 1;
                    return $nr > 0;
                });
            }
            while ($zuege = array_filter($zuege, static fn(\Generator $z): bool => $z->valid())) foreach ($zuege as $z) $z->next();
        }
        if ($links) self::mitLink($links, $paket, $aus, $sammel, $eilig, $ganzLink ? '9999-12-31' : $bis, $behalten);
        self::ueberzaehlig($behalten);
        foreach (Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten'") as $z) if (!isset($behalten[(int)$z['nr']])) Speicher::tun("UPDATE online SET stand = 'wird_geholt', folge = 0, seit = ? WHERE nr = ?", [$jetzt, $z['nr']]);
        if ($sammel) Speicher::setzen('online_sammel', (string)intdiv($jetzt, self::SAMMELN));
        // Neue Fassung, sobald sich etwas ändert, was die Homepage zeigt; Geholtes merkt sich, ab welcher Fassung es dort fehlt
        $pruef = hash('sha256', (string)json_encode(OnlineSoll::inhalt($k)));
        $alt = (int)Speicher::wert('online_folge', '0');
        $dort = max($ist['folge'] ?? 0, $ist['folge_dort'] ?? 0);
        // Ging die Uhr des Servers einmal weit vor, lehnt das Plugin die Fassung ab (mehr als ein Tag in der Zukunft): neu zählen, was gerade geholt wird, wartet auf die neue
        $fern = $alt > ($jetzt + 86400) * 1000 && $alt > $dort;
        if ($fern) Speicher::tun("UPDATE online SET folge = 0 WHERE stand = 'wird_geholt'");
        if ($fern || $pruef !== Speicher::wert('online_inhalt')) {
            $folge = max($fern ? 0 : $alt + 1, $jetzt * 1000 + (int)(fmod(microtime(true), 1) * 1000), $dort + 1);
            Speicher::setzen('online_folge', (string)$folge);
            Speicher::setzen('online_inhalt', $pruef);
        }
        Speicher::tun("UPDATE online SET folge = CAST(? AS INTEGER) WHERE stand = 'wird_geholt' AND folge = 0", [Speicher::wert('online_folge')]);
        Terminlink::draussen((int)Speicher::wert('online_folge'));
    }

    /** Was von diesem Tag schon draußen ist und bleibt; was heute zu viel ist, gehört wieder dem Team. @param array<int,int> $behalten */
    private static function bestand(array $l, array &$behalten): void {
        foreach ($l['zurueck'] as $nr) Speicher::tun('UPDATE online SET bleibt = 1 WHERE nr = ?', [$nr]);
        foreach ($l['bleibt'] as $nr => $bis) Speicher::tun("UPDATE online SET bis = ?, stand = 'angeboten' WHERE nr = ? AND (bis <> CAST(? AS INTEGER) OR stand <> 'angeboten')", [$bis, $nr, $bis]);
        $behalten += $l['bleibt'];
    }

    /**
     * Terminarten „nur mit Terminlink“: höchstens zwei Zeiten je halbem Tag, zusammen höchstens OnlineArten::LINK_HOECHSTENS. Jede Gruppe von Links mit demselben frühesten Tag bekommt gleich viele; was
     * schon draußen ist, geht vor. Ohne Link steht nichts draußen. $eilig = Terminarten, bei denen gerade jemand auf seine SMS wartet. @param list<array<string,mixed>> $arten @param array<int,int> $behalten
     */
    private static function mitLink(array $arten, array $paket, array $aus, bool $sammel, array $eilig, string $bis, array &$behalten): void {
        $gruppen = [];
        foreach ($arten as $a) $gruppen[$a['kennung']] = Terminlink::fruehestens((string)$a['kennung']);
        $je = max(4, intdiv(OnlineArten::LINK_HOECHSTENS, max(1, array_sum(array_map('count', $gruppen)))));
        $gesamt = 0;
        foreach ($arten as $a) {
            $art = (string)$a['kennung']; $ab = $gruppen[$art]; $dazu = $sammel || in_array($art, $eilig, true);
            if (!$ab) { foreach (Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten' AND terminart = ?", [$art]) as $z) unset($behalten[(int)$z['nr']]); continue; }
            $liste = $woche = []; $ende = Terminlink::spaetestens($art);
            foreach (self::tage($a, $paket) as $tag) {
                if ($tag < $ab[0] || isset($aus[$tag]) || $tag > $bis || ($ende !== '' && $tag > $ende)) continue;
                $l = self::lage($a, $tag, $paket, $woche[$mo = Zeit::montag($tag)] ?? 0);
                foreach ($l['zurueck'] as $nr) Speicher::tun('UPDATE online SET bleibt = 1 WHERE nr = ?', [$nr]);
                $halb = []; $x = 0;
                foreach (Speicher::zeilen('SELECT nr, beginn FROM online WHERE terminart = ? AND tag = ? ORDER BY beginn', [$art, $tag]) as $z) if (isset($l['bleibt'][(int)$z['nr']]) && ($halb[$h = Zeit::uhrVon((int)$z['beginn']) < '12:00'] = ($halb[$h] ?? 0) + 1) <= OnlineArten::LINK_JE_HALBTAG)
                    $liste[] = ['tag' => $tag, 'nr' => (int)$z['nr'], 'bis' => $l['bleibt'][(int)$z['nr']]];
                if ($dazu) self::waehlen($l, $x, PHP_INT_MAX, static function (array $p) use ($tag, $l, &$liste, &$halb): bool {
                    if (($halb[$h = $p['uhr'] < '12:00'] ?? 0) >= OnlineArten::LINK_JE_HALBTAG) return false;
                    $halb[$h] = ($halb[$h] ?? 0) + 1;
                    $liste[] = ['tag' => $tag, 'nr' => 0, 'p' => $p, 'raum' => $l['raeume'][$p['fenster']]];
                    return true;
                });
                $woche[$mo] = ($woche[$mo] ?? 0) + $x;
                if (count(array_filter($liste, static fn(array $z): bool => $z['tag'] >= $ab[count($ab) - 1])) >= $je) break;
            }
            $wahl = [];
            foreach ($ab as $von) {
                $n = 0;
                foreach ([true, false] as $da) foreach ($liste as $i => $z) if ($da === $z['nr'] > 0 && $z['tag'] >= $von && $n < $je) { $wahl[$i] = $z; $n++; }
            }
            ksort($wahl);
            uasort($wahl, static fn(array $x, array $y): int => ($y['nr'] > 0) <=> ($x['nr'] > 0));
            foreach ($wahl as $z) {
                if ($gesamt >= OnlineArten::LINK_HOECHSTENS) break;
                if ($z['nr']) self::bestand(['zurueck' => [], 'bleibt' => [$z['nr'] => $z['bis']]], $behalten);
                elseif ($nr = self::anbieten($a, $z['tag'], $z['p'], $z['raum'])) $behalten[$nr] = 1; else continue;
                $gesamt++;
            }
        }
    }

    /**
     * Ein Tag aus Sicht der Homepage; ändert nichts. Was gerade jemand am Telefonmenü wählt, zählt für alles, was schon draußen ist, wie frei: Sonst nähme jeder Anruf der Homepage dauerhaft Zeiten weg.
     * Neu hinaus geht nur, was auch jetzt wirklich frei ist. bleibt = angebotene Zeiten, die es bleiben (Nummer → buchbar bis), zurueck = Nummern, die heute zu viel sind und dem Team
     * gehören, steht = Beginne, die schon angeboten sind (nie zweimal dieselbe Uhrzeit, auch wenn zwei Personen frei sind), kandidaten = Zeiten, die hinausdürfen, platz = wie viele noch je Zeitraum, gesamt = wie viele noch an diesem Tag, team = freie Zeiten des Teams, besetzt = Besetzung::bleibt(), bestaetigt = in T2med gesperrte Zeiten, je Terminart, die Zeiten abgibt ('' = die eigenen).
     */
    private static function lage(array $a, string $tag, array $paket, int $dazu = 0): array {
        $jetzt = Zeit::jetzt();
        $art = (string)$a['kennung'];
        $haelt = Menue::gehalten($tag) !== [];
        $f = Frei::tag($art, $tag, $paket, 0, 0, $haelt);
        $nun = $haelt ? Frei::tag($art, $tag, $paket) : $f;
        $frei = array_column(array_filter($nun['plaetze'], static fn(array $p): bool => $p['frei']), null, 'beginn');
        $raeume = array_column($f['fenster'], null, 'id');
        // Was gerade geholt wird, aber noch nicht zurück ist, darf wieder hinaus (kurz angehalten und weiter); was das Team geholt hat, nicht
        $da = array_column(Speicher::zeilen("SELECT * FROM online WHERE terminart = ? AND tag = ? AND stand IN ('angeboten', 'wird_geholt') AND bleibt = 0 ORDER BY beginn", [$art, $tag]), null, 'beginn');
        $bedarf = Ressourcen::bedarf($art);
        $team = 0; $bleibt = $kandidaten = $zurueck = $steht = [];
        $besetzt = $f['bleibt']; $bestaetigt = ['' => T2medSperre::amTag($art, $tag, $paket)];
        foreach ($f['plaetze'] as $p) {
            if ($p['frei'] && $p['ende'] > $jetzt) $team++;
            $z = $da[$p['beginn']] ?? null;
            // Bleibt das Angebot, solange die Person dahinter da ist; ob daneben noch jemand frei ist, spielt keine Rolle
            $dort = $z && $p['offen'] && self::gehoertDazu($bedarf, $wo = array_column((array)json_decode((string)$z['zellen'], true), 0)) && ($p['online'] || !$bedarf['personen'] || array_intersect($p['da'], $wo));
            if (!$p['frei'] && !$dort) continue;
            if ($p['quelle'] !== '') $bestaetigt[$p['quelle']] ??= T2medSperre::amTag($p['quelle'], $tag, $paket);
            if ($dort && isset($raeume[(int)$z['fenster']])) $p['fenster'] = (int)$z['fenster'];
            $h = self::hindernis($a, $tag, $p, compact('raeume', 'besetzt', 'bestaetigt'));
            $bis = $p['beginn'] - (int)$a['vorlauf_min'] * 60;
            if ($dort && in_array($h, ['', 'offen'], true) && (int)$z['ende'] === $p['ende']) { $bleibt[$p['fenster']][(int)$z['nr']] = $bis; $steht[$p['beginn']] = true; }
            elseif (!$z && $h === '' && isset($frei[$p['beginn']])) $kandidaten[] = $frei[$p['beginn']] + ['bis' => $bis];
        }
        // Mehr vergeben als erlaubt (bewusst über die Höchstzahl)? Dann gehen die spätesten Zeiten zurück
        // Auch von der Höchstzahl geht nur der eingestellte Anteil hinaus; wer über seinen Link getauscht hat, zählt nur einmal
        $platz = [];
        foreach ($raeume as $x => $r) $platz[$x] = $r['rest'] === null ? self::HOECHSTENS : max(0, min(count($bleibt[$x] ?? []) + $r['rest'], intdiv($r['hoechstens'] * (int)$a['homepage_anteil'], 100)
            - Speicher::zahl("SELECT COUNT(*) FROM online o WHERE terminart = ? AND stand = 'gebucht' AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER)
                AND NOT EXISTS (SELECT 1 FROM online_eingang e JOIN termine t ON t.ersetzt = e.termin JOIN online_eingang n ON n.buchung = t.kennung WHERE e.platz = o.platz)", [$art, (int)Zeit::punkt($tag, $r['von']), (int)Zeit::punkt($tag, $r['bis'])])));
        foreach ($bleibt as $x => $liste) $platz[$x] -= count($bleibt[$x] = array_slice($liste, 0, $platz[$x], true));
        if ($haelt) foreach ($nun['fenster'] as $r) if ($r['rest'] !== null) $platz[$r['id']] = min($platz[$r['id']], max(0, $r['rest']));
        $bleibt = array_replace(...($bleibt ? array_values($bleibt) : [[]]));
        // Dasselbe am Tag und in der Woche, über alle Zeiträume; die frühesten Zeiten bleiben
        $grenze = Obergrenze::online($a, $tag, count($bleibt), $dazu);
        if (count($bleibt) > $grenze['bleibt']) { $nach = array_flip(array_map('intval', array_column($da, 'nr'))); uksort($bleibt, static fn(int $x, int $y): int => $nach[$x] <=> $nach[$y]); $bleibt = array_slice($bleibt, 0, $grenze['bleibt'], true); }
        $gesamt = max(0, $grenze['neu'] - count($bleibt));
        $heute = $tag === Zeit::heute();
        $kommt = $heute ? Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND tag = ? AND stand = 'wird_geholt' AND bleibt = 1 AND ende > ?", [$art, $tag, $jetzt]) : 0;
        while ($heute && $bleibt && $team + $kommt < self::TEAM_MIN) { $zurueck[] = $nr = array_key_last($bleibt); unset($bleibt[$nr]); $kommt++; }
        $team = count(array_filter($frei, static fn(array $p): bool => $p['ende'] > $jetzt));       // für neue Zeiten zählt, was dem Team wirklich bleibt
        return compact('raeume', 'bleibt', 'zurueck', 'steht', 'kandidaten', 'team', 'platz', 'gesamt', 'heute', 'besetzt', 'bestaetigt');
    }

    /** Liegt das Angebot am heutigen Arbeitsplatz der Terminart? Nach einem Wechsel zählte der neue es sonst nicht. Ohne Personen muss alles stimmen, sonst zählt die Person (lage). @param array{personen:list<int>, dazu:list<int>, platz:int} $bedarf @param list<int> $wo */
    private static function gehoertDazu(array $bedarf, array $wo): bool {
        if ($bedarf['platz'] && !in_array($bedarf['platz'], $wo, true)) return false;
        $fremd = array_diff($wo, $bedarf['personen'], $bedarf['dazu'], [$bedarf['platz']]);
        return !$fremd || ($bedarf['personen'] && !array_filter(Ressourcen::liste(), static fn(array $r): bool => $r['bereich'] > 0 && in_array($r['id'], $fremd, true)));
    }

    /**
     * Mehr Angebote an einem Arbeitsplatz, als dort noch jemand da ist? Jedes für sich passt, zusammen sind es zu viele, zum Beispiel wenn eine von zwei Eingeteilten ausfällt. Die früheren bleiben, die übrigen gehören
     * danach dem Team. @param array<int,int> $behalten Nummern, die draußen bleiben
     */
    private static function ueberzaehlig(array &$behalten): void {
        if (!array_filter(Ressourcen::liste(true), static fn(array $r): bool => $r['bereich'] > 0)) return;
        $je = $bedarf = []; $plaetze = array_column(Ressourcen::liste(true), 'spuren', 'id');
        foreach (Speicher::zeilen("SELECT nr, terminart, tag, zellen FROM online WHERE stand = 'angeboten' ORDER BY beginn, nr") as $z) if (isset($behalten[(int)$z['nr']]) && ($bedarf[$z['terminart']] ??= Ressourcen::bedarf((string)$z['terminart']))['platz']) $je[(string)$z['tag']][] = $z;
        foreach ($je as $tag => $angebote) {
            $kap = Frei::kapazitaet([array_map(static fn(array $r): array => [$r['id'], $r['spuren'], $r['bereich']], array_values(array_filter(Ressourcen::liste(true), static fn(array $r): bool => $r['bereich'] > 0)))], (string)$tag);
            $n = [];
            // Was gerade jemand am Telefonmenü wählt, zählt nicht: Sonst nähme jeder Anruf der Homepage Zeiten weg
            foreach (array_diff_key(array_diff(Frei::belegt((string)$tag), ['homepage', 'wird_geholt']), array_flip(array_merge([], ...array_column(Menue::gehalten((string)$tag), 'kaestchen')))) as $x => $_) { [$r, , $nr] = explode('.', $x); $n["$r.$nr"] = ($n["$r.$nr"] ?? 0) + 1; }
            foreach ($angebote as $z) {
                $platz = $bedarf[$z['terminart']]['platz'];
                $zellen = array_filter((array)json_decode((string)$z['zellen'], true), static fn(array $x): bool => $x[0] === $platz);
                $grenze = static fn(array $x): int => min($plaetze[$platz] ?? 1, isset($kap[$platz][$x[2]]) ? ($x[3] === 'termin' ? $kap[$platz][$x[2]] : max(1, $kap[$platz][$x[2]])) : Ressourcen::SPUREN_MAX);
                if (array_filter($zellen, static fn(array $x): bool => ($n["$x[0].$x[2]"] ?? 0) >= $grenze($x))) {
                    unset($behalten[(int)$z['nr']]);
                    Speicher::tun('UPDATE online SET bleibt = 1 WHERE nr = ?', [$z['nr']]);
                } else foreach ($zellen as $x) $n["$x[0].$x[2]"] = ($n["$x[0].$x[2]"] ?? 0) + 1;
            }
        }
    }

    /** Welche Kandidaten gehen hinaus? Heute behält das Team eine Mindestzahl. $zahl = schon angebotene; $tun bekommt die Zeit und sagt, ob es geklappt hat. */
    private static function waehlen(array $l, int &$zahl, int $max, callable $tun): void { foreach (self::zuege($l, $zahl, $max, $tun) as $_) { /* alle auf einmal */ } }

    /** Dasselbe Zeit für Zeit: nach jeder, die hinausgeht, kommt eine andere Terminart dran */
    private static function zuege(array $l, int &$zahl, int $max, callable $tun): \Generator {
        foreach ($l['kandidaten'] as $p) {
            if (($l['heute'] && $l['team'] - 1 < self::TEAM_MIN) || $zahl >= $max || $l['gesamt'] < 1) return;
            if ($l['platz'][$p['fenster']] < 1 || !$tun($p)) continue;
            $l['team']--; $zahl++; $l['platz'][$p['fenster']]--; $l['gesamt']--;
            yield true;
        }
    }

    // ---- Warum ist eine Zeit nicht online? ----------------------------------------------------------------------------

    /**
     * Grund je freier Zeit, nur für das Team; er steht in keiner Datei für die Homepage. @param list<string> $tage
     * @return array<string, array<string, array<int, array{wort:string, kurz:string, satz:string, ziel:string}>>> Tag → Terminart → Beginn → Grund; nur Terminarten, die online stehen
     */
    public static function warum(\PraxisherzModul $k, array $tage, ?array $paket = null): array {
        $o = [];
        foreach (Online::arten() as $a) foreach (self::warumArt($k, $a, $tage, $paket ??= Oeffnung::paket($k)) as $tag => $g) $o[$tag][(string)$a['kennung']] = $g;
        return $o;
    }

    private static function warumArt(\PraxisherzModul $k, array $a, array $tage, array $paket): array {
        $art = (string)$a['kennung']; $weitere = OnlineArten::istWeitere($a); $link = OnlineArten::weg($a) === 'link';
        $ziel = $weitere ? '?art=' . $art . '&mehr=absagen#absagen' : '#online';
        $jetzt = Zeit::jetzt();
        $buchbar = self::tage($a, $paket);
        $zustand = $weitere && !OnlineArten::kann() ? ['art' => 'wartet', 'text' => OnlineArten::wartet() ?: 'Noch kein Kontakt zur Homepage.'] : Online::zustand($k);
        $max = $weitere ? OnlineArten::HOECHSTENS : self::HOECHSTENS;
        $zahl = Speicher::zahl("SELECT COUNT(*) FROM online o JOIN terminarten a ON a.kennung = o.terminart WHERE o.stand = 'angeboten' AND a.online_weg = 'alle' AND (o.terminart = ?) = CAST(? AS INTEGER)", [Online::art(), (int)!$weitere]);
        $anteil = Online::ANTEILE[(int)$a['homepage_anteil']] ?? '';
        $o = $woche = [];
        // Mit einer Höchstzahl in der Woche hängt ein Tag von den Tagen davor ab
        $wochen = array_map(Zeit::montag(...), $tage);
        $alle = $a['max_woche'] === null ? $tage : array_values(array_unique([...$tage, ...array_filter($buchbar, static fn(string $t): bool => in_array(Zeit::montag($t), $wochen, true))]));
        sort($alle);
        foreach ($alle as $tag) {
            $l = self::lage($a, $tag, $paket, $woche[Zeit::montag($tag)] ?? 0);
            $geht = [];
            if (!$link && (in_array($tag, $buchbar, true) || $a['max_woche'] === null)) self::waehlen($l, $zahl, $max, static function (array $p) use (&$geht): bool { $geht[$p['beginn']] = true; return true; });
            $woche[Zeit::montag($tag)] = ($woche[Zeit::montag($tag)] ?? 0) + count($geht);
            if (!in_array($tag, $tage, true)) continue;
            $ab = self::freigabe($a, $tag);
            $abTag = Zeit::tagVon($ab); $abUhr = preg_replace('/^0|:00$/', '', Zeit::uhrVon($ab));
            foreach (Frei::tag($art, $tag, $paket)['plaetze'] as $p) {
                if (!($p['frei'] || $p['mehr']) || $p['ende'] <= $jetzt || isset($l['steht'][$p['beginn']])) continue;
                if ($p['quelle'] !== '') $l['bestaetigt'][$p['quelle']] ??= T2medSperre::amTag($p['quelle'], $tag, $paket);
                $h = $p['grund'] === Frei::VOLL && !$p['luft'] ? 'voll' : self::hindernis($a, $tag, $p, $l);
                if ($link && in_array($h, ['', 'team', 'kurz', 'geholt'], true)) $h = 'link';
                if (in_array($h, ['', 'spaeter'], true)) $h = match (true) {
                    $zustand['art'] === 'halt' => 'halt', $zustand['art'] !== 'an' => 'kontakt', !in_array($tag, $buchbar, true) => 'tage', $h === 'spaeter' => 'spaeter',
                    Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag]) > 0 => 'aus', isset($geht[$p['beginn']]) => 'gleich', $l['heute'] && $l['platz'][$p['fenster']] > 0 && $l['gesamt'] > count($geht) => 'mindest', $weitere && $zahl >= $max => 'viele', default => 'anteil' };
                [$wort, $kurz, $satz, $wohin] = match ($h) {
                    'link' => ['nur mit Terminlink', 'Link', 'Diese Zeit steht nicht auf der Homepage. Wählen kann sie nur, wer von Ihnen einen Terminlink bekommt.', $ziel],
                    'knapp' => ['unterbesetzt', 'knapp', 'An diesem Tag sind wir unterbesetzt. Diese Zeit bleibt frei und geht nicht online.', '#zeiten'],
                    'luft' => ['Luft', 'Luft', 'Diese Zeit bleibt als Luft frei und geht nie online.', '#zeiten'],
                    'voll' => ['Höchstzahl erreicht', 'voll', ($p['voll'] ?: 'Die Höchstzahl ist erreicht.') . ' Mehr geht auch online nicht hinaus.', '#zeiten'],
                    'team' => ['bleibt fürs Team', 'Team', 'Diese Zeit bleibt beim Team. Online geht nur ' . $anteil . '.', $ziel],
                    'mindest' => ['bleibt fürs Team', 'Team', 'Heute behält das Team mindestens ' . self::TEAM_MIN . ' freie Zeiten.', ''],
                    'anteil' => ['bleibt fürs Team', 'Team', 'Von der Höchstzahl geht nur ein Teil online. Der ist ' . ($l['platz'][$p['fenster']] < 1 ? 'für diesen Zeitraum ' : '') . 'schon draußen.', $ziel],
                    'geholt' => ['bleibt fürs Team', 'Team', 'Das Team hat diese Zeit geholt. Sie geht an diesem Tag nicht mehr online.', ''],
                    'kurz' => ['zu kurz vorher', 'zu spät', $weitere ? 'Online buchbar ist diese Terminart nur bis ' . match ((int)$a['vorlauf_min']) { 1440 => 'zum Tag davor', 2880 => 'zwei Tage davor', default => '2 Stunden vorher' } . '.' : 'Online buchbar ist eine Zeit nur bis ' . (int)$a['vorlauf_min'] . ' Minuten vorher.', $ziel],
                    'offen' => ['nicht bestätigt', 'prüfen', 'Es hat noch niemand bestätigt, dass diese Zeit in T2med gesperrt ist. Erst danach geht sie online.', $ziel],
                    'halt' => ['angehalten', 'Halt', 'Die Online-Buchung ist angehalten.', ''],
                    'kontakt' => ['wartet auf Homepage', 'wartet', $zustand['text'], $ziel],
                    'tage' => ['noch nicht online', 'später', 'Online buchbar ist zurzeit nur ' . ((int)$a['vorlauf_tage'] === 0 ? 'heute und der nächste Termintag.' : 'bis ' . Zeit::kurz((string)end($buchbar))), $ziel],
                    'viele' => ['noch nicht online', 'später', 'Auf der Homepage stehen schon ' . $max . ' Zeiten. Diese kommt dazu, sobald dort Platz ist.', ''],
                    'aus' => ['Tag nicht online', 'aus', 'Dieser Tag ist online nicht buchbar.', ''],
                    'spaeter' => ['ab ' . ($abTag === Zeit::heute() ? '' : ($abTag === Zeit::plus(Zeit::heute(), 1) ? 'morgen ' : Zeit::kurz($abTag) . ' ')) . $abUhr . ' Uhr online', $abTag === Zeit::heute() ? 'ab ' . $abUhr : 'später', 'Diese Zeit geht am ' . Zeit::kurz($abTag) . ' um ' . Zeit::uhrVon($ab) . ' Uhr online.', $ziel],
                    default => ['gleich online', 'gleich', 'Diese Zeit kommt etwa um ' . Zeit::uhrVon((intdiv($jetzt, self::SAMMELN) + 1) * self::SAMMELN) . ' Uhr auf die Homepage. Neue Zeiten gehen alle zehn Minuten gesammelt hinaus.', ''],
                };
                $o[$tag][$p['beginn']] = ['wort' => $wort, 'kurz' => $kurz, 'satz' => $satz, 'ziel' => $wohin];
            }
        }
        return $o;
    }

    /** Wie viele Zeiten gibt dieser Tag her? frei = ohne Luft und Unterbesetzung, noch nicht zu kurz vorher; online = davon je Anteil. Ob sie in T2med schon gesperrt sind, zählt hier nicht. @return array{frei:int, online:array<int,int>} */
    public static function frei(array $a, string $tag, array $paket): array {
        $f = Frei::tag((string)$a['kennung'], $tag, $paket);
        $raeume = array_column($f['fenster'], null, 'id');
        $da = array_filter($f['plaetze'], static fn(array $p): bool => ($p['frei'] || $p['online']) && !$p['luft'] && !$p['knapp'] && $p['beginn'] - (int)$a['vorlauf_min'] * 60 > Zeit::jetzt());
        $o = ['frei' => count($da), 'online' => []];
        foreach (array_keys(Online::ANTEILE) as $n) $o['online'][$n] = count(array_filter($da, static fn(array $p): bool => self::verteilt(['homepage_anteil' => $n] + $a, $raeume[$p['fenster']], Zeit::minuteVon($p['beginn']), $f['bleibt'])));
        return $o;
    }

    /** Zeiten, die jemand mit Terminlink an diesem Tag wählen könnte. „Für alle“: nur, was schon draußen ist; sonst alles, was hinausdürfte. $a = Zeile aus Online::arten() */
    public static function waehlbar(array $a, string $tag, array $paket): int {
        if (Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag])) return 0;
        if (OnlineArten::weg($a) === 'alle') return Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND tag = ? AND stand = 'angeboten' AND bis > CAST(? AS INTEGER)", [$a['kennung'], $tag, Zeit::jetzt()]);
        $l = self::lage($a, $tag, $paket);
        return count($l['bleibt']) + min($l['gesamt'], count($l['kandidaten']));
    }

    /** Kästchen belegen, dann erst steht die Zeit im Angebot. @return int Nummer, 0 = ging nicht */
    private static function anbieten(array $a, string $tag, array $p, array $raum): int {
        $art = (string)$a['kennung'];
        $nr = 0;
        if ($raum['rest'] !== null) {
            $weg = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ?', [$raum['id'], $tag, $art]), 'nr'));
            for ($i = 1; $i <= $raum['hoechstens'] && !$nr; $i++) if (!in_array($i, $weg, true)) $nr = $i;
            if (!$nr) return 0;
        }
        $zellen = [];
        foreach ($p['ressourcen'] as [$r, $s]) foreach (Frei::kaestchen($p['beginn'], $p['ende'], $a) as [$z, $was]) $zellen[] = [$r, $s, $z, $was];
        $gut = [];
        foreach ($zellen as [$r, $s, $z]) if (Speicher::tun("INSERT OR IGNORE INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'homepage')", [$r, $s, $z])) $gut[] = [$r, $s, $z];
        if (count($gut) < count($zellen)) { foreach ($gut as $g) Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ?', $g); return 0; }
        if ($nr) Speicher::tun('INSERT INTO kontingent(fenster, tag, terminart, nr) VALUES(?, ?, ?, ?)', [$raum['id'], $tag, $art, $nr]);
        Speicher::tun("INSERT INTO online(platz, terminart, tag, beginn, ende, bis, stand, zellen, fenster, kontingent, seit) VALUES(?, ?, ?, ?, ?, ?, 'angeboten', ?, ?, ?, ?)", [bin2hex(random_bytes(8)), $art, $tag, $p['beginn'], $p['ende'], $p['bis'], json_encode($zellen), $raum['id'], $nr, Zeit::jetzt()]);
        $id = (int)Speicher::pdo()->lastInsertId();
        Speicher::tun('UPDATE online SET platz = ? WHERE nr = ?', [$p['beginn'] . '.' . $id, $id]);
        return $id;
    }

    /** Früheste online angebotene Zeit vor $vor (Unix; 0 = egal), die sich noch zu holen lohnt. @return array{beginn:int, tag:string, uhr:string}|null */
    public static function fruehere(string $kennung, int $vor): ?array {
        foreach (Speicher::zeilen("SELECT beginn, ende, tag, zellen FROM online WHERE terminart = ? AND stand IN ('angeboten', 'wird_geholt') AND beginn > CAST(? AS INTEGER)" . ($vor ? ' AND beginn < CAST(? AS INTEGER)' : '') . ' ORDER BY beginn', [$kennung, Zeit::jetzt(), ...($vor ? [$vor] : [])]) as $z) {
            if (Tagessperre::gilt((string)$z['tag']) || Ausfall::sperrt((int)$z['beginn'], (int)$z['ende'], array_values(array_intersect(array_column((array)json_decode((string)$z['zellen'], true), 0), array_keys(Ressourcen::personen()))))) continue;
            $m = Zeit::minuteVon((int)$z['beginn']);
            if (!Zeitsperre::trifft(Zeitsperre::amTag((string)$z['tag']), $m, $m + (int)(Terminarten::eine($kennung)['dauer'] ?? 5))) return ['beginn' => (int)$z['beginn'], 'tag' => (string)$z['tag'], 'uhr' => Zeit::uhrVon((int)$z['beginn'])];
        }
        return null;
    }

    /** „Heute 10 Zeiten: 5 online, 5 sofort für Sie.“ für den nächsten Tag mit Terminzeiten, bei jedem Anteil. @return array{tag:string, zahl:int, luft:int, online:array<int,int>}|null zahl ohne Zeiten, die wegen Unterbesetzung wegfallen */
    public static function beispiel(array $art, array $paket): ?array {
        foreach (range(0, 14) as $i) {
            $f = Frei::tag((string)$art['kennung'], $tag = Zeit::plus(Zeit::heute(), $i), $paket);
            if (!$f['plaetze'] || $f['zu'] !== '') continue;
            if (!($da = array_filter($f['plaetze'], static fn(array $p): bool => !$p['knapp']))) continue;
            $raum = array_column($f['fenster'], null, 'id');
            $o = [];
            foreach (array_keys(Online::ANTEILE) as $n) $o[$n] = count(array_filter($da, static fn(array $p): bool => self::verteilt(['homepage_anteil' => $n] + $art, $raum[$p['fenster']], Zeit::minuteVon($p['beginn']), $f['bleibt'])));
            return ['tag' => $tag, 'zahl' => count($da), 'luft' => count(array_filter($da, static fn(array $p): bool => $p['luft'])), 'online' => $o];
        }
        return null;
    }
}
