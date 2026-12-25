<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Welche Zeiten gehen auf die Homepage, und warum eine nicht? Regeln für eine einzelne Zeit stehen nur in hindernis(), Mengen nur in waehlen(): So stimmen Angebot (rechnen)
 * und Auskunft ans Team (warum) immer überein. Gerechnet wird in Online::schritt; hier belegt jede Zeit ihre Kästchen, bevor sie hinausgeht.
 */
final class OnlineAngebot {
    /** Neue Zeiten kommen gesammelt zur vollen zehnten Minute dazu: Sonst verriete das Angebot, was in der Praxis gerade geschah. */
    private const SAMMELN = 600;
    /** So viele freie Zeiten behält das Team heute mindestens. */
    private const TEAM_MIN = 2;
    private const HOECHSTENS = 200;

    /**
     * Geht diese Zeit nach der festen Verteilung online? Die erste bleibt immer beim Team, Luft auch. Gezählt werden nur Zeiten, die weder Luft noch wegen Unterbesetzung gestrichen sind: Sonst
     * bliebe von „jede zweite“ online nichts übrig, wenn am Tag selbst nur jede zweite bleibt. $raum = Zeitraum mit von und bis, $m = Beginn (Minuten), $bleibt = Besetzung::bleibt()
     */
    private static function verteilt(array $art, array $raum, int $m, int $bleibt): bool {
        $schritt = Frei::schritt($art);                                       // überlappende Zeiten (Takt kürzer als die Dauer) gehen nie beide weg
        $weg = static fn(int $x): bool => Frei::istLuft($art, $raum['von'], $raum['bis'], $x) || Besetzung::gestrichen($art, $bleibt, $raum['von'], $x);
        if (($m - $raum['von']) % $schritt || $weg($m)) return false;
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
        $m = Zeit::minuteVon($p['beginn']);
        return match (true) {
            $p['knapp'] => 'knapp',
            $p['luft'] => 'luft',
            !self::verteilt($a, $l['raeume'][$p['fenster']], $m, $l['besetzt']) => 'team',
            $p['beginn'] - (int)$a['vorlauf_min'] * 60 <= Zeit::jetzt() => 'kurz',
            !array_filter($l['bestaetigt'][$p['quelle']], static fn(array $f): bool => $m >= $f[0] && $m + (int)$a['dauer'] <= $f[1]) => 'offen',
            Speicher::zahl('SELECT COUNT(*) FROM online WHERE terminart = ? AND beginn = ? AND bleibt = 1', [$a['kennung'], $p['beginn']]) > 0 => 'geholt',
            self::freigabe($a, $tag) > Zeit::jetzt() => 'spaeter',
            default => '',
        };
    }

    /** Tage, für die online gebucht werden kann: bis zu vorlauf_tage voraus; 0 = heute und der nächste Tag mit Terminzeiten. @return list<string> */
    public static function tage(array $art, array $paket): array {
        $heute = Zeit::heute();
        if ((int)$art['vorlauf_tage'] > 0) return array_map(static fn(int $i): string => Zeit::plus($heute, $i), range(0, min(Online::TAGE_MAX, (int)$art['vorlauf_tage'])));
        for ($i = 1; $i <= Online::TAGE_MAX; $i++) {
            $tag = Zeit::plus($heute, $i);
            if (self::mitZeit($art, $tag, $paket)) return [$heute, $tag];
        }
        return [$heute];
    }

    /** Gibt es an diesem Tag Terminzeiten, die offen sind? Vergeben oder gesperrt dürfen sie sein; geschlossen, unterbesetzt oder in der Zeit eines Ausfalls nicht. $ab = erst ab diesem Zeitpunkt */
    public static function mitZeit(array $art, string $tag, array $paket, int $ab = 0): bool {
        $lage = Oeffnung::tag($paket, $tag);
        foreach (Frei::tag((string)$art['kennung'], $tag, $paket)['plaetze'] as $p)
            if ($p['beginn'] >= $ab && !$p['knapp'] && Oeffnung::grund($lage, $m = Zeit::minuteVon($p['beginn']), $m + (int)$art['dauer']) === '' && !Ausfall::sperrt($p['beginn'], $p['ende'], $p['da'])) return true;
        return false;
    }

    /** Soll und Bestand vergleichen (in der Schreibsperre): was nicht mehr passt, wird geholt; Neues belegt erst hier seine Kästchen. */
    public static function rechnen(\PraxisherzModul $k, ?array $ist): void {
        $jetzt = Zeit::jetzt();
        $paket = Oeffnung::paket($k);
        $an = !Online::halt() && $k->nachrichtenBereit()['sms'];
        $sammel = $an && Online::bereit($ist) && intdiv($jetzt, self::SAMMELN) !== (int)Speicher::wert('online_sammel', '0');      // nicht „größer“: Ging die Uhr einmal vor, käme sonst lange nichts mehr dazu
        $behalten = [];
        $zahl = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten'");
        foreach ($an ? Online::arten() : [] as $a) {
            $art = (string)$a['kennung'];
            foreach (self::tage($a, $paket) as $tag) {
                if (Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag])) continue;
                $l = self::lage($a, $tag, $paket);
                foreach ($l['zurueck'] as $nr) Speicher::tun('UPDATE online SET bleibt = 1 WHERE nr = ?', [$nr]);
                foreach ($l['bleibt'] as $nr => $bis) Speicher::tun("UPDATE online SET bis = ?, stand = 'angeboten' WHERE nr = ? AND (bis <> CAST(? AS INTEGER) OR stand <> 'angeboten')", [$bis, $nr, $bis]);
                $behalten += $l['bleibt'];
                if ($sammel) self::waehlen($l, $zahl, static function (array $p) use ($a, $tag, $l, &$behalten): bool {
                    $nr = self::anbieten($a, $tag, $p, $l['raeume'][$p['fenster']]);
                    if ($nr) $behalten[$nr] = 1;
                    return $nr > 0;
                });
            }
        }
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
    }

    /**
     * Ein Tag aus Sicht der Homepage; ändert nichts. bleibt = angebotene Zeiten, die es bleiben (Nummer → buchbar bis), zurueck = Nummern, die heute zu viel sind und dem Team
     * gehören, steht = Beginne, die schon angeboten sind (nie zweimal dieselbe Uhrzeit, auch wenn zwei Personen frei sind), kandidaten = Zeiten, die hinausdürfen, platz = wie viele noch je Zeitraum, gesamt = wie viele noch an diesem Tag, team = freie Zeiten des Teams, besetzt = Besetzung::bleibt(), bestaetigt = in T2med gesperrte Zeiten, je Terminart, die Zeiten abgibt ('' = die eigenen).
     */
    private static function lage(array $a, string $tag, array $paket, int $dazu = 0): array {
        $jetzt = Zeit::jetzt();
        $art = (string)$a['kennung'];
        $f = Frei::tag($art, $tag, $paket);
        $raeume = array_column($f['fenster'], null, 'id');
        // Was gerade geholt wird, aber noch nicht zurück ist, darf wieder hinaus (kurz angehalten und weiter); was das Team geholt hat, nicht
        $da = array_column(Speicher::zeilen("SELECT * FROM online WHERE terminart = ? AND tag = ? AND stand IN ('angeboten', 'wird_geholt') AND bleibt = 0 ORDER BY beginn", [$art, $tag]), null, 'beginn');
        $team = 0; $bleibt = $kandidaten = $zurueck = $steht = [];
        $besetzt = $f['bleibt']; $bestaetigt = ['' => T2medSperre::amTag($art, $tag, $paket)];
        foreach ($f['plaetze'] as $p) {
            if ($p['frei'] && $p['ende'] > $jetzt) $team++;
            $z = $da[$p['beginn']] ?? null;
            // Bleibt das Angebot, solange die Person dahinter da ist; ob daneben noch jemand frei ist, spielt keine Rolle
            $dort = $z && $p['offen'] && ($p['online'] || (count($p['da']) && array_intersect($p['da'], array_column((array)json_decode((string)$z['zellen'], true), 0))));
            if (!$p['frei'] && !$dort) continue;
            if ($p['quelle'] !== '') $bestaetigt[$p['quelle']] ??= T2medSperre::amTag($p['quelle'], $tag, $paket);
            if ($dort && isset($raeume[(int)$z['fenster']])) $p['fenster'] = (int)$z['fenster'];
            $h = self::hindernis($a, $tag, $p, compact('raeume', 'besetzt', 'bestaetigt'));
            $bis = $p['beginn'] - (int)$a['vorlauf_min'] * 60;
            if ($dort && in_array($h, ['', 'offen'], true) && (int)$z['ende'] === $p['ende']) { $bleibt[$p['fenster']][(int)$z['nr']] = $bis; $steht[$p['beginn']] = true; }
            elseif (!$z && $p['frei'] && $h === '') $kandidaten[] = $p + ['bis' => $bis];
        }
        // Mehr vergeben als erlaubt (bewusst über die Höchstzahl)? Dann gehen die spätesten Zeiten zurück
        // Auch von der Höchstzahl geht nur der eingestellte Anteil hinaus
        $platz = [];
        foreach ($raeume as $x => $r) $platz[$x] = $r['rest'] === null ? self::HOECHSTENS : max(0, min(count($bleibt[$x] ?? []) + $r['rest'], intdiv($r['hoechstens'] * (int)$a['homepage_anteil'], 100)
            - Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'gebucht' AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER)", [$art, (int)Zeit::punkt($tag, $r['von']), (int)Zeit::punkt($tag, $r['bis'])])));
        foreach ($bleibt as $x => $liste) $platz[$x] -= count($bleibt[$x] = array_slice($liste, 0, $platz[$x], true));
        $bleibt = array_replace(...($bleibt ? array_values($bleibt) : [[]]));
        // Dasselbe am Tag und in der Woche, über alle Zeiträume; die frühesten Zeiten bleiben
        $grenze = Obergrenze::online($a, $tag, count($bleibt), $dazu);
        if (count($bleibt) > $grenze['bleibt']) { $nach = array_flip(array_map('intval', array_column($da, 'nr'))); uksort($bleibt, static fn(int $x, int $y): int => $nach[$x] <=> $nach[$y]); $bleibt = array_slice($bleibt, 0, $grenze['bleibt'], true); }
        $gesamt = max(0, $grenze['neu'] - count($bleibt));
        $heute = $tag === Zeit::heute();
        $kommt = $heute ? Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND tag = ? AND stand = 'wird_geholt' AND bleibt = 1 AND ende > ?", [$art, $tag, $jetzt]) : 0;
        while ($heute && $bleibt && $team + $kommt < self::TEAM_MIN) { $zurueck[] = $nr = array_key_last($bleibt); unset($bleibt[$nr]); $kommt++; }
        return compact('raeume', 'bleibt', 'zurueck', 'steht', 'kandidaten', 'team', 'platz', 'gesamt', 'heute', 'besetzt', 'bestaetigt');
    }

    /** Welche Kandidaten gehen hinaus? Heute behält das Team eine Mindestzahl. $zahl = schon angebotene; $tun bekommt die Zeit und sagt, ob es geklappt hat. */
    private static function waehlen(array $l, int &$zahl, callable $tun): void {
        foreach ($l['kandidaten'] as $p) {
            if (($l['heute'] && $l['team'] - 1 < self::TEAM_MIN) || $zahl >= self::HOECHSTENS || $l['gesamt'] < 1) return;
            if ($l['platz'][$p['fenster']] < 1 || !$tun($p)) continue;
            $l['team']--; $zahl++; $l['platz'][$p['fenster']]--; $l['gesamt']--;
        }
    }

    // ---- Warum ist eine Zeit nicht online? ----------------------------------------------------------------------------

    /**
     * Grund je freier Zeit, nur für das Team; er steht in keiner Datei für die Homepage. @param list<string> $tage
     * @return array<string, array<int, array{wort:string, kurz:string, satz:string, ziel:string}>> Tag → Beginn → Grund; leer, wenn „Online buchen“ aus ist
     */
    public static function warum(\PraxisherzModul $k, array $tage, ?array $paket = null): array {
        $a = Online::arten()[0] ?? null;
        if (!$a) return [];
        $art = (string)$a['kennung'];
        $paket ??= Oeffnung::paket($k);
        $jetzt = Zeit::jetzt();
        $buchbar = self::tage($a, $paket);
        $zustand = Online::zustand($k);
        $zahl = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten'");
        $anteil = Online::ANTEILE[(int)$a['homepage_anteil']] ?? '';
        $o = $woche = [];
        // Mit einer Höchstzahl in der Woche hängt ein Tag von den Tagen davor ab
        $alle = $a['max_woche'] === null ? $tage : array_values(array_unique([...$tage, ...$buchbar]));
        sort($alle);
        foreach ($alle as $tag) {
            $l = self::lage($a, $tag, $paket, $woche[Zeit::montag($tag)] ?? 0);
            $geht = [];
            if (in_array($tag, $buchbar, true) || $a['max_woche'] === null) self::waehlen($l, $zahl, static function (array $p) use (&$geht): bool { $geht[$p['beginn']] = true; return true; });
            $woche[Zeit::montag($tag)] = ($woche[Zeit::montag($tag)] ?? 0) + count($geht);
            if (!in_array($tag, $tage, true)) continue;
            $ab = self::freigabe($a, $tag);
            $abTag = Zeit::tagVon($ab); $abUhr = preg_replace('/^0|:00$/', '', Zeit::uhrVon($ab));
            foreach (Frei::tag($art, $tag, $paket)['plaetze'] as $p) {
                if (!($p['frei'] || $p['mehr']) || $p['ende'] <= $jetzt || isset($l['steht'][$p['beginn']])) continue;
                if ($p['quelle'] !== '') $l['bestaetigt'][$p['quelle']] ??= T2medSperre::amTag($p['quelle'], $tag, $paket);
                $h = $p['grund'] === Frei::VOLL && !$p['luft'] ? 'voll' : self::hindernis($a, $tag, $p, $l);
                if (in_array($h, ['', 'spaeter'], true)) $h = match (true) {
                    $zustand['art'] === 'halt' => 'halt', $zustand['art'] !== 'an' => 'kontakt', !in_array($tag, $buchbar, true) => 'tage', $h === 'spaeter' => 'spaeter',
                    Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag]) > 0 => 'aus', isset($geht[$p['beginn']]) => 'gleich', $l['heute'] && $l['platz'][$p['fenster']] > 0 && $l['gesamt'] > count($geht) => 'mindest', default => 'anteil' };
                [$wort, $kurz, $satz, $ziel] = match ($h) {
                    'knapp' => ['unterbesetzt', 'knapp', 'An diesem Tag sind wir unterbesetzt. Diese Zeit bleibt frei und geht nicht online.', '#zeiten'],
                    'luft' => ['Luft', 'Luft', 'Diese Zeit bleibt als Luft frei und geht nie online.', '#zeiten'],
                    'voll' => ['Höchstzahl erreicht', 'voll', ($p['voll'] ?: 'Die Höchstzahl ist erreicht.') . ' Mehr geht auch online nicht hinaus.', '#zeiten'],
                    'team' => ['bleibt fürs Team', 'Team', 'Diese Zeit bleibt beim Team. Online geht nur ' . $anteil . '.', '#online'],
                    'mindest' => ['bleibt fürs Team', 'Team', 'Heute behält das Team mindestens ' . self::TEAM_MIN . ' freie Zeiten.', ''],
                    'anteil' => ['bleibt fürs Team', 'Team', 'Von der Höchstzahl geht nur ein Teil online. Der ist ' . ($l['platz'][$p['fenster']] < 1 ? 'für diesen Zeitraum ' : '') . 'schon draußen.', '#online'],
                    'geholt' => ['bleibt fürs Team', 'Team', 'Das Team hat diese Zeit geholt. Sie geht an diesem Tag nicht mehr online.', ''],
                    'kurz' => ['zu kurz vorher', 'zu spät', 'Online buchbar ist eine Zeit nur bis ' . (int)$a['vorlauf_min'] . ' Minuten vorher.', '#online'],
                    'offen' => ['nicht bestätigt', 'prüfen', 'Es hat noch niemand bestätigt, dass diese Zeit in T2med gesperrt ist. Erst danach geht sie online.', '#online'],
                    'halt' => ['angehalten', 'Halt', 'Die Online-Buchung ist angehalten.', ''],
                    'kontakt' => ['wartet auf Homepage', 'wartet', $zustand['text'], '#online'],
                    'tage' => ['noch nicht online', 'später', 'Online buchbar ist zurzeit nur ' . ((int)$a['vorlauf_tage'] === 0 ? 'heute und der nächste Termintag.' : 'bis ' . Zeit::kurz((string)end($buchbar))), '#online'],
                    'aus' => ['Tag nicht online', 'aus', 'Dieser Tag ist online nicht buchbar.', ''],
                    'spaeter' => ['ab ' . ($abTag === Zeit::heute() ? '' : ($abTag === Zeit::plus(Zeit::heute(), 1) ? 'morgen ' : Zeit::kurz($abTag) . ' ')) . $abUhr . ' Uhr online', $abTag === Zeit::heute() ? 'ab ' . $abUhr : 'später', 'Diese Zeit geht am ' . Zeit::kurz($abTag) . ' um ' . Zeit::uhrVon($ab) . ' Uhr online.', '#online'],
                    default => ['gleich online', 'gleich', 'Diese Zeit kommt etwa um ' . Zeit::uhrVon((intdiv($jetzt, self::SAMMELN) + 1) * self::SAMMELN) . ' Uhr auf die Homepage. Neue Zeiten gehen alle zehn Minuten gesammelt hinaus.', ''],
                };
                $o[$tag][$p['beginn']] = ['wort' => $wort, 'kurz' => $kurz, 'satz' => $satz, 'ziel' => $ziel];
            }
        }
        return $o;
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
