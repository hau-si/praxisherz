<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Termine klären“: Termine, die nicht mehr zu Öffnungszeiten, Terminzeiten, Anwesenheit oder Dienstplan passen (Termine::klaeren), je Tag und Grund ein Kasten, je Termin eine freie Zeit als Vorschlag.
 * Von selbst wird nie verlegt oder abgesagt. Nach jedem Klick lässt sich alles drei Minuten lang zurücknehmen; so lange warten die Nachrichten. Wer keine bekommt, steht mit „Neue Zeit sagen“ in der Telefonliste.
 */
final class Klaerung {
    /** So lange (Sekunden) lässt sich ein Schritt zurücknehmen, genauso lange warten die Nachrichten. */
    public const WARTEN = Absage::WARTEN;
    /** So viele Tage weit wird eine neue Zeit gesucht. */
    public const SUCHE = 28;
    /** So viele Zeilen zeigt die Tagesseite, die eigene Seite rechnet Vorschläge für höchstens MAX. */
    public const ZEIGEN = 6;
    public const MAX = 40;
    /** Eine Nacht muss dazwischen liegen: Die Nachricht soll nicht zu knapp kommen. */
    private const FRUEHESTENS = 86400;
    private const UNKLAR_NACH = 600;
    private const ABGELEGT = 'abgelegt';
    private const ZU_KNAPP = 'zu knapp für eine Nachricht';
    /** nachrichten.klaerung: 1 = wartet auf Versand oder Ergebnis, 2 = hier ist nichts mehr zu tun */
    private const FERTIG = 2;
    /** Die Verlegung dazu wurde zurückgenommen: Sie sagt nichts mehr darüber, was der Patient weiß. */
    private const ZURUECKGENOMMEN = 3;

    // ---- Kästen -----------------------------------------------------------------------------------------------------

    /**
     * Je Tag und Grund ein Kasten, frühester Termin zuerst. Ohne Angaben zum Patienten. @param list<array{id:int, tag:string, uhr:string, grund:string, art:string, grad:int, wer:int, platz:int}>|null $termine Termine::klaeren()
     * @return list<array{schluessel:string, tag:string, art:string, wer:int, platz:int, titel:string, satz:string, lassen:string, zeilen:list<array<string,mixed>>}>
     */
    public static function kaesten(\PraxisherzModul $k, ?array $termine = null): array {
        $je = [];
        foreach ($termine ?? Termine::klaeren($k) as $t) $je[$t['tag'] . '.' . $t['art'] . '.' . ($t['wer'] ?: $t['platz'])][] = $t;
        $o = [];
        foreach ($je as $s => $z) $o[] = ['schluessel' => $s, 'tag' => $z[0]['tag'], 'art' => $z[0]['art'], 'wer' => $z[0]['wer'], 'platz' => $z[0]['platz'], 'titel' => self::titel($z), 'satz' => self::satz($z), 'lassen' => self::lassenText($z[0]), 'zeilen' => $z];
        return $o;
    }

    private static function wer(array $t): string { return Ressourcen::namen([$t['wer'] ?: $t['platz']])[0] ?? ''; }

    /** „Mittwoch 13. Januar: Labor ab 10 Uhr nicht besetzt“ @param non-empty-list<array<string,mixed>> $z */
    private static function titel(array $z): string {
        $t = $z[0]; $name = self::wer($t);
        $tag = explode(', ', Zeit::lang($t['tag']))[0] . ' ' . Zeit::tagMonat($t['tag'], substr($t['tag'], 0, 4) !== substr(Zeit::heute(), 0, 4));
        $schwer = array_values(array_filter($z, static fn(array $x): bool => $x['grad'] === 2));
        return $tag . ': ' . match ($t['art']) {
            'zu' => 'geschlossen' . (($g = array_unique(array_column($z, 'grund'))) && count($g) === 1 && mb_strtolower($g[0]) !== 'geschlossen' ? ' (' . $g[0] . ')' : ''),
            'weg' => $name . match (Ressourcen::weg([$t['wer']], $t['tag'])[$t['wer']] ?? 'ganz') { 'vm' => ' vormittags', 'nm' => ' nachmittags', default => '' } . ' nicht da',
            'platz' => $schwer ? $name . self::leer($schwer) . ' nicht besetzt' : 'Am Arbeitsplatz ' . $name . ' sind zu wenige eingeteilt',
            default => 'Terminzeiten geändert',
        };
    }

    /** Wann ist am Arbeitsplatz niemand? „ ab 10 Uhr“, „ bis 10 Uhr“, „ von 10 bis 12 Uhr“, „ zeitweise“, '' = den ganzen Tag. @param non-empty-list<array<string,mixed>> $z */
    private static function leer(array $z): string {
        $bereich = array_column(Ressourcen::liste(true), 'bereich', 'id')[$z[0]['platz']] ?? 0;
        $zahl = $bereich ? Dienstplan::amTag($bereich, $z[0]['tag']) : null;
        if ($zahl === null || !array_filter($zahl)) return '';
        $luecken = [];
        foreach ($z as $t) {
            $e = Speicher::zeile('SELECT beginn, ende FROM termine WHERE id = ?', [$t['id']]);
            $von = intdiv(Zeit::minuteVon((int)$e['beginn']), 5); $bis = min(288, $von + intdiv((int)$e['ende'] - (int)$e['beginn'] + 299, 300));
            for ($i = $von; $i < $bis && $zahl[$i] > 0; $i++);
            if ($i >= $bis) continue;
            for ($a = $i; $a > 0 && $zahl[$a - 1] === 0; $a--);
            for ($b = $i; $b < 288 && $zahl[$b] === 0; $b++);
            $luecken[$a . '-' . $b] = [$a, $b];
        }
        if (count($luecken) !== 1) return ' zeitweise';
        [$a, $b] = reset($luecken);
        $uhr = static fn(int $i): string => intdiv($i, 12) . ($i % 12 ? ':' . sprintf('%02d', $i % 12 * 5) : '');
        return $a === 0 ? ' bis ' . $uhr($b) . ' Uhr' : ($b === 288 ? ' ab ' . $uhr($a) . ' Uhr' : ' von ' . $uhr($a) . ' bis ' . $uhr($b) . ' Uhr');
    }

    /** @param non-empty-list<array<string,mixed>> $z */
    private static function satz(array $z): string {
        $n = count($z);
        $arten = Speicher::zeilen('SELECT DISTINCT a.name FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE t.id IN (SELECT value FROM json_each(?))', [json_encode(array_column($z, 'id'))]);
        return $n . ($n === 1 ? ' Termin' : ' Termine') . (count($arten) === 1 ? ' ' . $arten[0]['name'] : '') . ' ' . match ($z[0]['art']) {
            'platz' => $n === 1 ? 'passt nicht mehr zum Dienstplan' : 'passen nicht mehr zum Dienstplan', 'weg' => $n === 1 ? 'liegt in dieser Zeit' : 'liegen in dieser Zeit',
            'zu' => $n === 1 ? 'liegt in der Schließung' : 'liegen in der Schließung', default => $n === 1 ? 'liegt nicht mehr in den Terminzeiten' : 'liegen nicht mehr in den Terminzeiten',
        } . ($n === 1 ? '. Er gilt weiter, bis Sie entscheiden.' : '. Sie gelten weiter, bis Sie entscheiden.');
    }

    private static function lassenText(array $t): string { return 'So lassen' . match ($t['art']) { 'platz' => $t['grad'] === 2 ? ', ' . self::wer($t) . ' ist doch besetzt' : '', 'weg' => ', ' . self::wer($t) . ' ist doch da', default => '' }; }

    // ---- Vorschläge ---------------------------------------------------------------------------------------------------

    /**
     * Je Termin die nächste freie Zeit derselben Terminart mit allem, was dafür gilt (Frei::tag, Regeln je Patient, Abstand in einer Reihe, Einladung), jede nur einmal. Zuerst bei derselben Person, dann bei jeder.
     * Nie zur selben Zeit wie ein anderer Termin desselben Patienten. Am selben Tag behalten die Termine ihre Reihenfolge. Schreibt nichts. @param list<int> $ids der Reihe nach @return array<int, array{beginn:int, bei:int, tag:string, uhr:string}|null> null = es gibt keine
     */
    public static function vorschlaege(\PraxisherzModul $k, array $ids, ?array $paket = null): array {
        $paket ??= Oeffnung::paket($k);
        $o = $eigene = $merk = $braucht = $da = $belegt = $gruppen = $regeln = [];
        foreach ($ids as $id) {
            $o[$id] = null;
            if (!($t = Termine::eins($k, $id)) || !($art = Terminarten::eine($t['terminart']))) continue;
            $braucht[$t['terminart']] ??= Ressourcen::bedarf($t['terminart'])['personen'];
            $da[$t['tag']] ??= Ressourcen::jeTermin($t['tag']);
            $wer = (int)($da[$t['tag']][$id]['id'] ?? 0);
            $alt = null; $tage = [];
            $ende = ($e = Speicher::zeile('SELECT MAX(bis) AS bis FROM einladungen WHERE termin = ?', [$id])['bis'] ?? null) ? Regeln::quartal((string)$e)[1] : '9999';
            $dauer = Terminarten::dauer($art, array_map('intval', array_column($t['anliegen'], 'id')));
            $wen = (string)json_encode($t['patient']);
            $belegt[$wen] ??= array_map(static fn(array $x): array => [$x['id'], $x['beginn'], $x['ende']], Termine::fuerPatient($k, $t['patient'], true));
            $passt = $regeln[$id] = static function (array $p, string $tag) use ($k, $t, $id, $ende, $wen, $dauer, &$belegt, &$alt, &$tage): bool {
                foreach ($belegt[$wen] as [$x, $von, $bis]) if ($x !== $id && $p['beginn'] < $bis && $p['beginn'] + $dauer * 60 > $von) return false;
                if (!isset($tage[$tag])) {
                    $alt ??= Regeln::hinweise($k, $t['patient'], $t['terminart'], $t['tag'], $id);
                    $tage[$tag] = $tag <= $ende && !array_diff(Regeln::hinweise($k, $t['patient'], $t['terminart'], $tag, $id), $alt);
                }
                return $tage[$tag] && Mehrere::passt($id, $tag, (int)$p['beginn']);
            };
            foreach (in_array($wer, $braucht[$t['terminart']], true) && count($braucht[$t['terminart']]) > 1 ? [$wer, 0] : [0] as $bei) {
                $n = Mehrere::naechsteFuer($t['terminart'], $t['tag'], Zeit::minuteVon($t['beginn']), max($t['tag'], Zeit::plus(Zeit::heute(), 1)), $eigene, $paket, $bei, $id, $dauer, self::SUCHE, Zeit::jetzt() + self::FRUEHESTENS, $passt, $merk);
                if (!$n) continue;
                $eigene[] = $n['eigen'];
                $o[$id] = ['beginn' => (int)$n['platz']['beginn'], 'bei' => $bei, 'tag' => $n['tag'], 'uhr' => (string)$n['platz']['uhr']];
                $belegt[$wen][] = [-$id, $o[$id]['beginn'], $o[$id]['beginn'] + $dauer * 60];
                $gruppen[implode('|', [$t['terminart'], $dauer, $bei, $n['tag']])][$id] = [$t['beginn'], $t['ende'], $wen, $dauer * 60, ((int)$art['puffer_vor'] + (int)$art['puffer_nach']) * 60];
                break;
            }
            unset($alt, $tage);
        }
        foreach ($gruppen as $g) if (count($g) > 1) self::ordnen($g, $o, $belegt, $regeln);
        return $o;
    }

    /**
     * Gesucht wird jeder Vorschlag möglichst nah an der alten Uhrzeit; dabei könnte der Zweite vor den Ersten geraten. Dieselben Zeiten neu verteilt: Wer früher dran war, bleibt früher dran.
     * Passt eine davon nicht zu ihrem neuen Patienten, bleibt alles, wie es gefunden wurde. @param array<int, array{0:int,1:int,2:string,3:int,4:int}> $g Termin → alter Beginn, altes Ende, Patient, Dauer, Zeit davor und danach
     */
    private static function ordnen(array $g, array &$o, array $belegt, array $regeln): void {
        $ids = array_keys($g);
        usort($ids, static fn(int $a, int $b): int => [$g[$a][0], $a] <=> [$g[$b][0], $b]);
        $zeiten = array_map(static fn(int $id): array => $o[$id], $ids);
        usort($zeiten, static fn(array $a, array $b): int => $a['beginn'] <=> $b['beginn']);
        foreach ($ids as $i => $id) {
            if ($zeiten[$i] === $o[$id]) continue;
            foreach ($g as $x => [$von, $bis, $wen, $dauer, $luft]) {
                // Wo ein anderer aus der Reihe jetzt noch liegt, wird erst frei, wenn der verlegt ist; und zwei Termine eines Patienten tauschen nicht
                if ($x !== $id && ($wen === $g[$id][2] || ($zeiten[$i]['beginn'] < $bis + $luft && $zeiten[$i]['beginn'] + $dauer > $von - $luft))) return;
            }
            if (!$regeln[$id]($zeiten[$i], $zeiten[$i]['tag'])) return;
        }
        foreach ($ids as $i => $id) $o[$id] = $zeiten[$i];
    }

    // ---- Verlegen -----------------------------------------------------------------------------------------------------

    /**
     * Auf die gezeigten Zeiten verlegen, jeder Termin für sich: Ist eine Zeit inzwischen vergeben, bleibt nur dieser Termin, wie er ist; eine andere Zeit wird nie von selbst genommen.
     * $marke = einmalige Kennung des Formulars, der zweite Klick zeigt nur das Ergebnis. $wahl: Termin → [Fassung, Beginn, Person] @param array<int, array{0:int, 1:int, 2:int}> $wahl
     * @param array<string,mixed>|null $selbst Felder der Seite „Andere Zeit“ (dann genau ein Termin, auch wenn er nicht zu klären ist) @return array{gut:int, offen:array<int,string>, nr:int, hinweise:list<string>}
     */
    public static function verlegen(\PraxisherzModul $k, string $marke, array $wahl, string $login, string $wer, ?array $selbst = null): array {
        if (count($wahl) > self::MAX) throw new \InvalidArgumentException('Bitte höchstens ' . self::MAX . ' Termine auf einmal verlegen.');
        [$nr, $schon] = self::beginnen($marke, $login, 'verlegt');
        if ($schon) return ['gut' => count($schon['termine']), 'offen' => array_fill_keys($schon['offen'] ?? [], 'vergeben'), 'nr' => $nr, 'hinweise' => []];
        $neu = $offen = $hinweise = [];
        foreach ($wahl as $id => [$fassung, $beginn, $bei]) {
            try {
                $t = Termine::eins($k, $id);
                if (!$t || !in_array($t['stand'], ['vorgemerkt', 'gebucht'], true)) throw new \InvalidArgumentException('Dieser Termin wurde inzwischen geändert.');
                if (!$selbst && Termine::offeneFrage($k, $id) === '' && !Telefonliste::sagtNoch($id)) throw new \InvalidArgumentException('Dieser Termin ist schon geklärt.');
                if (!$selbst && $beginn <= Zeit::jetzt()) throw new \InvalidArgumentException('Diese Zeit ist schon vorbei.');
                $weg = Absage::weg($k, $t);                                                          // vor der Schreibsperre: Das Verzeichnis gehört der Basis
                $e = Speicher::schreiben(static function () use ($k, $id, $t, $fassung, $beginn, $bei, $selbst, $weg, $wer, $nr): array {
                    $e = Termine::verlegen($k, $id, ['fassung' => $fassung] + ($selbst ?? ['beginn' => $beginn] + ($bei ? ['bei' => (string)$bei] : [])), $wer);
                    $zeile = self::bescheid($k, $id, $e['id'], $weg, $wer);
                    self::merken($nr, static function (array $d) use ($e, $zeile): array { $d['termine'][] = $e['id']; if ($zeile) $d['zeilen'][$e['id']] = $zeile; return $d; });
                    return $e;
                });
                $neu[] = $e['id'];
                array_push($hinweise, ...array_filter($e['hinweise'], static fn(string $h): bool => !str_starts_with($h, 'Die SMS mit der alten Zeit')));
            } catch (Belegt | \InvalidArgumentException $e) {
                if ($selbst) { self::vergessen($nr); throw $e; }                                       // das Formular steht wieder da, mit demselben Knopf
                $offen[$id] = $e instanceof Belegt ? 'vergeben' : 'geaendert';
            }
        }
        if ($neu) self::merken($nr, static fn(array $d): array => ['offen' => array_keys($offen)] + $d); else self::vergessen($nr);
        return ['gut' => count($neu), 'offen' => $offen, 'nr' => $neu ? $nr : 0, 'hinweise' => array_values(array_unique($hinweise))];
    }

    /**
     * Wie erfährt der Patient seine neue Zeit? Nachricht vormerken oder auf die Telefonliste (in der Schreibsperre). Beginnt der Termin so bald, dass die Nachricht erst kurz davor ankäme, ruft jemand an.
     * @param array{weg:string, an:string, grund:string} $weg @return array{0:int, 1:string}|null Zeile der Telefonliste aus einem früheren Schritt: mit = gilt weiter, zu = durch die Nachricht erledigt
     */
    private static function bescheid(\PraxisherzModul $k, int $alt, int $neu, array $weg, string $wer): ?array {
        if ($weg['weg'] !== 'liste' && (int)Speicher::zeile('SELECT beginn FROM termine WHERE id = ?', [$neu])['beginn'] < Zeit::jetzt() + self::WARTEN + Absage::KNAPP) $weg = ['weg' => 'liste', 'an' => '', 'grund' => self::ZU_KNAPP];
        $zeile = Telefonliste::sagtNoch($neu);                                                        // stand schon da und ist mit umgezogen
        if ($weg['weg'] === 'liste') { if (!$zeile) Ausfall::sagen($alt, $neu, $weg['grund'], $wer); return $zeile ? [$zeile, 'mit'] : null; }
        if ($zeile) Telefonliste::sagenEndet($neu, true);
        Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, ab, nummer, weg, klaerung) SELECT id, 'verlegt', fassung, 'wartet', CAST(? AS INTEGER), ?, CAST(? AS INTEGER), ?, ?, 1 FROM termine WHERE id = ?",
            [Zeit::jetzt(), mb_substr($wer, 0, 120), Zeit::jetzt() + self::WARTEN, $weg['weg'] === 'sms' ? Nachricht::nummer($k, $weg['an']) : '', $weg['weg'], $neu]);
        Absage::markeSetzen();
        return $zeile ? [$zeile, 'zu'] : null;
    }

    // ---- Was der Patient weiß -----------------------------------------------------------------------------------------

    /** Der letzte Termin dieser Kette, von dem der Patient weiß: Wurde er verlegt, ohne dass er es erfuhr, zählt der davor. @return int Nummer des Termins, $id selbst = er kennt ihn */
    public static function bekannt(int $id): int {
        $da = [];
        while (!in_array($id, $da, true) && ($alt = Speicher::zeile('SELECT ersetzt FROM termine WHERE id = ?', [$id])['ersetzt'] ?? null) !== null) {
            $da[] = $id;
            if (self::weiss($id, (int)$alt, $da)) break;
            $id = (int)$alt;
        }
        return $id;
    }

    /** Hat der Patient von der Verlegung $alt → $id erfahren? Verlegen außerhalb von „Termine klären“ geschieht mit ihm zusammen. @param list<int> $da $id und spätere Termine derselben Kette */
    private static function weiss(int $id, int $alt, array $da): bool {
        if (Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND art <> 'absage' AND (stand = 'gesendet' OR (stand = 'wartet' AND job <> ''))", [$id]) || Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE termin = ? AND stand = 'gesendet'", [$id])) return true;
        $gesagt = static fn(array $z): bool => $z['stand'] !== 'offen' && $z['wer'] !== '';
        if ($z = Speicher::zeile('SELECT l.stand, l.wer FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ? AND l.sagen = 1', [$alt])) return $gesagt($z);
        if (Speicher::zahl('SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND klaerung IN (1, 2)', [$id])) return false;
        // Eine Zeile „Neue Zeit sagen“ aus einem früheren Schritt zieht mit um: Solange niemand anrief, kennt er auch diese Zeit nicht
        $j = json_encode($da);
        $z = Speicher::zeilen('SELECT l.stand, l.wer FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE l.sagen = 1 AND x.neu IN (SELECT value FROM json_each(?)) AND x.termin NOT IN (SELECT value FROM json_each(?))', [$j, $j]);
        return !$z || array_filter($z, $gesagt);
    }

    /** Derselbe Termin mit der Zeit, die der Patient kennt, zum Absagen und Vorlesen; ist die schon vorbei, bleibt die heutige. link_tag = Tag, von dem an die Frist eines Links zählt. @param array<string,mixed> $t Termine::eins() @return array<string,mixed> */
    public static function gesagt(array $t): array {
        if (($id = self::bekannt((int)$t['id'])) === (int)$t['id']) return $t;
        $b = (array)Speicher::zeile('SELECT tag, beginn FROM termine WHERE id = ?', [$id]);
        return (int)$b['beginn'] <= Zeit::jetzt() ? $t : ['tag' => (string)$b['tag'], 'uhr' => Zeit::uhrVon((int)$b['beginn']), 'beginn' => (int)$b['beginn'], 'link_tag' => $t['tag']] + $t;
    }

    /** gesagt() für mehrere, frühester zuerst. @param list<array<string,mixed>> $termine @return list<array<string,mixed>> */
    public static function gesagtAlle(array $termine): array {
        $o = array_map(self::gesagt(...), $termine);
        usort($o, static fn(array $a, array $b): int => [$a['beginn'], $a['id']] <=> [$b['beginn'], $b['id']]);
        return $o;
    }

    // ---- Absagen --------------------------------------------------------------------------------------------------------

    /** Wer von diesen kann über einen Link selbst neu wählen? Nur, wer eine Nachricht bekommt und dessen Terminart freie Zeiten auf der Homepage oder per Terminlink hat. @param array<int,array<string,mixed>> $termine Termine::eins() @return list<int> */
    public static function waehlen(\PraxisherzModul $k, array $termine): array {
        $frage = [];
        foreach ($termine as $t) if (($weg = Absage::weg($k, $t))['weg'] !== 'liste') $frage[] = ['termin' => $t, 'weg' => $weg];
        $links = $frage ? Absage::terminlinks($k, $frage)['links'] : [];
        $wer = array_count_values(array_map(static fn(array $x): string => (string)json_encode($x['termin']['patient']), $frage));
        // Wer mehrere Termine verliert, bekommt eine Nachricht für alle, ohne Link
        return array_values(array_map(static fn(array $x): int => $x['termin']['id'], array_filter($frage, static fn(array $x): bool => $wer[(string)json_encode($x['termin']['patient'])] === 1 && (isset($links[$x['termin']['id']]) || Absage::mitLink($k, $x['termin'])))));
    }

    /**
     * Absagen, was noch zu klären ist; Nachrichten und Telefonliste wie bei „Arzt fällt aus“ (Ausfall::absagen). $waehlen = nur, wer über den Link selbst neu wählen kann.
     * @param list<int> $ids @return array{abgesagt:int, bleibt:list<string>, neu:bool} bleibt = je übrigem Termin, warum er keinen Link bekommt
     */
    public static function absagen(\PraxisherzModul $k, string $marke, array $ids, bool $waehlen, string $wer): array {
        $bleibt = [];
        $ids = array_values(array_filter($ids, static fn(int $id): bool => Termine::offeneFrage($k, $id) !== ''));
        if ($waehlen) {
            $termine = array_values(array_filter(array_map(static fn(int $id): ?array => Termine::eins($k, $id), $ids)));
            $geht = self::waehlen($k, $termine);
            foreach ($termine as $t) if (!in_array($t['id'], $geht, true)) $bleibt[] = Absage::weg($k, $t)['grund'] ?: 'kein Link möglich';
            $ids = $geht;
        }
        $e = Ausfall::absagen($k, $marke, $ids, $wer);
        if (!$e['neu']) return ['abgesagt' => (int)(Ausfall::ruecks()[0]['zahl'] ?? 0), 'bleibt' => [], 'neu' => false];
        if (!$e['id']) throw new \InvalidArgumentException($waehlen ? 'Gerade kann niemand selbst wählen. Es wurde nichts abgesagt.' : 'Hier ist nichts mehr zu klären. Es wurde nichts abgesagt.');
        return ['abgesagt' => $e['abgesagt'], 'bleibt' => $bleibt, 'neu' => true];
    }

    // ---- So lassen ------------------------------------------------------------------------------------------------------

    /** „So lassen“: Dieser Grund ist für diese Termine geklärt, solange er nicht schwerer wird. Was nicht mehr zutrifft, bleibt außer Betracht. @param list<array{0:int, 1:string, 2:int}> $wahl Termin, Grund, Grad @return int so viele */
    public static function lassen(\PraxisherzModul $k, string $marke, array $wahl, string $login, string $wer): int {
        [$nr, $schon] = self::beginnen($marke, $login, 'lassen');
        if ($schon) return count($schon['lassen']);
        return Speicher::schreiben(static function () use ($k, $wahl, $wer, $nr): int {
            $jetzt = [];
            foreach (Termine::klaeren($k) as $t) $jetzt[$t['id']] = $t;
            $o = [];
            foreach ($wahl as [$id, $art, $grad]) {
                if (($jetzt[$id]['art'] ?? '') !== $art || $jetzt[$id]['grad'] !== $grad) continue;      // seit dem Anzeigen anders: noch einmal fragen
                $vorher = (int)(Speicher::zeile('SELECT grad FROM klaeren_lassen WHERE termin = ? AND art = ?', [$id, $art])['grad'] ?? 0);
                Speicher::tun('INSERT INTO klaeren_lassen(termin, art, grad, wer, zeit) VALUES(?, ?, CAST(? AS INTEGER), ?, ?) ON CONFLICT(termin, art) DO UPDATE SET grad = excluded.grad, wer = excluded.wer, zeit = excluded.zeit', [$id, $art, $grad, mb_substr($wer, 0, 120), Zeit::jetzt()]);
                $o[] = [$id, $art, $grad, $vorher];
            }
            if ($o) self::merken($nr, static fn(array $d): array => ['lassen' => $o] + $d); else self::vergessen($nr);
            return count($o);
        });
    }

    // ---- Rückgängig -----------------------------------------------------------------------------------------------------

    /** Schritt beginnen; mit derselben Marke noch einmal: was damals geschah. @return array{0:int, 1:?array<string,mixed>} Nummer, früherer Schritt */
    private static function beginnen(string $marke, string $login, string $was): array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $marke)) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
        return Speicher::schreiben(static function () use ($marke, $login, $was): array {
            if ($da = Speicher::zeile("SELECT CAST(substr(name, 16) AS INTEGER) AS nr, wert FROM einstellungen WHERE name LIKE 'klaerung_rueck.%' AND json_extract(wert, '$.marke') = ?", [$marke])) return [(int)$da['nr'], (array)json_decode((string)$da['wert'], true)];
            Speicher::setzen('klaerung_nr', (string)($nr = (int)Speicher::wert('klaerung_nr') + 1));
            Speicher::setzen('klaerung_rueck.' . $nr, (string)json_encode(['zeit' => Zeit::jetzt(), 'marke' => $marke, 'login' => $login, 'was' => $was, 'termine' => [], 'lassen' => []]));
            return [$nr, null];
        });
    }
    private static function merken(int $nr, callable $tun): void {
        Speicher::schreiben(static function () use ($nr, $tun): void { if (is_array($d = json_decode(Speicher::wert('klaerung_rueck.' . $nr), true))) Speicher::setzen('klaerung_rueck.' . $nr, (string)json_encode($tun($d))); });
    }
    private static function vergessen(int $nr): void { Speicher::tun('DELETE FROM einstellungen WHERE name = ?', ['klaerung_rueck.' . $nr]); }

    /** Was sich gerade noch zurücknehmen lässt, das letzte zuerst, höchstens fünf Schritte. einer = der einzige Termin dieses Schritts, sonst 0. @return list<array{nr:int, was:string, rest:int, zahl:int, einer:int, wartet:int, anrufen:int}> */
    public static function offen(): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT CAST(substr(name, 16) AS INTEGER) AS nr, wert FROM einstellungen WHERE name LIKE 'klaerung_rueck.%' AND CAST(json_extract(wert, '$.zeit') AS INTEGER) BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) ORDER BY nr DESC LIMIT 5", [Zeit::jetzt() - self::WARTEN + 1, Zeit::jetzt()]) as $z) {
            $d = (array)json_decode((string)$z['wert'], true); $j = json_encode($d['termine']);
            if (!$d['termine'] && !$d['lassen']) continue;
            $o[] = ['nr' => (int)$z['nr'], 'was' => (string)$d['was'], 'rest' => (int)$d['zeit'] + self::WARTEN - Zeit::jetzt(), 'zahl' => count($d['termine']) + count($d['lassen']), 'einer' => count($d['termine']) + count($d['lassen']) === 1 ? (int)($d['termine'][0] ?? $d['lassen'][0][0]) : 0,
                'wartet' => $d['termine'] ? Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE klaerung = 1 AND stand = 'wartet' AND job = '' AND termin IN (SELECT value FROM json_each(?))", [$j]) : 0,
                'anrufen' => $d['termine'] ? Speicher::zahl("SELECT COUNT(DISTINCT l.id) FROM telefonliste l JOIN ausfall_termine x ON x.zeile = l.id WHERE l.sagen = 1 AND l.stand = 'offen' AND x.neu IN (SELECT value FROM json_each(?))", [$j]) : 0];
        }
        return $o;
    }

    /** Einen Schritt zurücknehmen, jeden Termin für sich: Weiß es der Patient schon oder ist die alte Zeit vergeben, bleibt er bei der neuen. @return string Meldung */
    public static function zurueck(\PraxisherzModul $k, int $nr, string $wer): string {
        $d = json_decode(Speicher::wert('klaerung_rueck.' . $nr), true);
        if (!is_array($d) || (int)$d['zeit'] + 2 * self::WARTEN < Zeit::jetzt()) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        if ($d['was'] === 'lassen') {
            Speicher::schreiben(static function () use ($d, $nr): void {
                foreach ($d['lassen'] as [$id, $art, $grad, $vorher]) {
                    if ($vorher) Speicher::tun('UPDATE klaeren_lassen SET grad = CAST(? AS INTEGER) WHERE termin = ? AND art = ? AND grad = CAST(? AS INTEGER)', [$vorher, $id, $art, $grad]);
                    else Speicher::tun('DELETE FROM klaeren_lassen WHERE termin = ? AND art = ?', [$id, $art]);
                }
                self::vergessen($nr);
            });
            return 'Zurückgenommen.';
        }
        $gut = 0; $weiss = $belegt = 0; $nachricht = false;
        foreach ($d['termine'] as $neu) {
            try {
                $geht = Speicher::schreiben(static function () use ($k, $neu, $wer, $d, &$nachricht): bool {
                    $n = Speicher::zeile('SELECT id, stand, weg FROM nachrichten WHERE termin = ? AND klaerung > 0 ORDER BY id DESC LIMIT 1', [$neu]);
                    if ($n && ($n['stand'] === 'gesendet' || !Nachricht::zurueck($k, (int)$n['id']))) return false;
                    [$zeile, $wie] = $d['zeilen'][$neu] ?? [0, ''];
                    if (!Ausfall::sagenZurueck((int)$neu, $wie === 'mit' ? (int)$zeile : 0)) throw new Bleibt();
                    if ($n) Speicher::tun('UPDATE nachrichten SET klaerung = CAST(? AS INTEGER) WHERE id = ?', [self::ZURUECKGENOMMEN, $n['id']]);
                    $alt = Termine::verlegenZurueck($k, (int)$neu, $wer);
                    if ($wie === 'zu') Telefonliste::wiederOffen((int)$zeile);                         // die Zeit davor weiß der Patient noch immer nicht
                    Nachricht::doch($alt);                                                            // wartete seine Bestätigung für die alte Zeit noch, geht sie jetzt doch hinaus
                    $nachricht = $nachricht || $n !== null;
                    return true;
                });
                $geht ? $gut++ : $weiss++;
            } catch (Bleibt) { $weiss++; } catch (Belegt | \InvalidArgumentException) { $belegt++; }
        }
        self::vergessen($nr);
        Speicher::setzen('online_sammel', '0');
        $n = count($d['termine']); $bleibt = $weiss + $belegt;
        if (!$bleibt) return 'Zurückgenommen.' . ($nachricht ? ' Es ging keine Nachricht hinaus.' : '');
        return $gut . ' von ' . $n . ' zurückgenommen. ' . implode(' ', array_filter([$weiss ? ($weiss === 1 ? '1 bleibt: Der Patient weiß es schon.' : $weiss . ' bleiben: Die Patienten wissen es schon.') : '', $belegt ? ($belegt === 1 ? '1 bleibt: Die alte Zeit ist vergeben, oder der Termin wurde geändert.' : $belegt . ' bleiben: Die alte Zeit ist vergeben, oder die Termine wurden geändert.') : '']));
    }

    // ---- Versand --------------------------------------------------------------------------------------------------------

    /** Fällige Nachrichten zu verlegten Terminen in den Ausgang legen, jede höchstens einmal (Dienst praxisherz-kalender-absagen, jede Minute). Was scheitert, steht danach in der Telefonliste. @return int so viele */
    public static function versenden(\PraxisherzModul $k): int {
        $o = 0;
        foreach (Speicher::zeilen("SELECT n.id, n.termin, n.weg FROM nachrichten n JOIN termine t ON t.id = n.termin WHERE n.klaerung = 1 AND n.stand = 'wartet' AND n.job = '' AND n.ab > 0 AND n.ab <= CAST(? AS INTEGER) AND n.zeit > CAST(? AS INTEGER) ORDER BY t.beginn, n.id LIMIT 60", [Zeit::jetzt(), Sicherungshalt::bis()]) as $n) {
            $t = Termine::eins($k, (int)$n['termin']);
            $gilt = $t && in_array($t['stand'], ['vorgemerkt', 'gebucht'], true);
            $weg = $gilt ? Absage::weg($k, $t) : ['weg' => '', 'an' => '', 'grund' => ''];
            // Zu spät für eine Nachricht, aber der Patient weiß es noch nicht: Dann ruft jemand an (nachsehen)
            $voll = ($weg['weg'] === 'sms' && Nachricht::platz() < 1) || ($weg['weg'] === 'mail' && Absage::mailPlatz() < 1);
            if ($gilt && $t['beginn'] <= Zeit::jetzt() + ($voll ? Absage::KNAPP : 0)) { Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE id = ? AND job = '' AND stand = 'wartet'", [self::ZU_KNAPP, $n['id']]); continue; }
            if ($voll) continue;
            $link = $gilt && $weg['weg'] !== 'liste' && Absagelink::gilt($k);
            $mein = Speicher::schreiben(static function () use ($k, $n, $gilt, $weg, $link): bool {
                if (!$gilt) { Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ? AND job = '' AND stand = 'wartet'", [$n['id']]); return false; }
                if (!Speicher::tun("UPDATE nachrichten SET job = ?, zeit = ?, weg = ? WHERE id = ? AND job = '' AND stand = 'wartet'", [self::ABGELEGT, Zeit::jetzt(), $weg['weg'] === 'mail' ? 'mail' : 'sms', $n['id']])) return false;
                if ($link) Termine::linkGeben($k, (int)$n['termin']);
                return true;
            });
            if (!$mein) continue;
            try {
                if ($weg['weg'] === 'liste') throw new \RuntimeException($weg['grund']);
                $t = (array)Termine::eins($k, (int)$n['termin']);
                $code = $link ? Aenderlink::code($k, $t) : '';
                if ($weg['weg'] === 'mail') { $m = Nachricht::mail($k, $t, self::bisher($t), $code); $job = $k->mailSenden($weg['an'], $m['betreff'], $m['text']); }
                else $job = $k->smsSenden($weg['an'], Nachricht::text($k, $t, 'verlegt', \PraxisherzPatienten::seine(Kontakt::eintrag($t['patient']), $weg['an']), '', $code), 0, max(300, min(14400, $t['beginn'] - Zeit::jetzt())));
                Speicher::tun('UPDATE nachrichten SET job = ?, nummer = ? WHERE id = ?', [$job, $weg['weg'] === 'sms' ? Nachricht::nummer($k, $weg['an']) : '', $n['id']]);
                $o++;
            } catch (\Throwable $e) {
                Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE id = ?", [$e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? mb_substr($e->getMessage(), 0, 300) : 'Nicht verschickt.', $n['id']]);
            }
        }
        self::nachsehen($k);
        return $o;
    }

    /** Tag, der dem Patienten bisher genannt war */
    private static function bisher(array $t): string {
        $alt = Speicher::zeile('SELECT ersetzt FROM termine WHERE id = ?', [$t['id']])['ersetzt'] ?? null;
        return $alt === null ? $t['tag'] : (string)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [self::bekannt((int)$alt)])['tag'];
    }

    /** Was aus den Nachrichten wurde: Ging eine nicht hinaus, soll jemand dem Patienten die neue Zeit sagen. */
    private static function nachsehen(\PraxisherzModul $k): void {
        Speicher::schreiben(static function () use ($k): void {
            Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE klaerung = 1 AND stand = 'wartet' AND job = ? AND zeit < CAST(? AS INTEGER)", [Absage::UNKLAR, self::ABGELEGT, Zeit::jetzt() - self::UNKLAR_NACH]);
            foreach (Speicher::zeilen("SELECT n.id, n.weg, n.meldung, n.wer, t.id AS termin, t.ersetzt, t.stand, t.beginn FROM nachrichten n JOIN termine t ON t.id = n.termin WHERE n.klaerung = 1 AND n.stand = 'fehler'") as $n) {
                Speicher::tun('UPDATE nachrichten SET klaerung = CAST(? AS INTEGER) WHERE id = ?', [self::FERTIG, $n['id']]);
                if (!in_array($n['stand'], ['vorgemerkt', 'gebucht'], true) || Zeit::tagVon((int)$n['beginn']) < Zeit::heute() || $n['ersetzt'] === null || Telefonliste::sagtNoch((int)$n['termin'])) continue;
                $weg = Absage::weg($k, (array)Termine::eins($k, (int)$n['termin']));
                $was = $n['weg'] === 'mail' ? 'E-Mail' : 'SMS';
                Ausfall::sagen((int)$n['ersetzt'], (int)$n['termin'], $n['meldung'] === Absage::UNKLAR ? 'Nicht sicher, ob die ' . $was . ' ankam' : ($n['meldung'] === self::ZU_KNAPP ? self::ZU_KNAPP : ($weg['weg'] === 'liste' ? $weg['grund'] : $was . ' ging nicht hinaus')), (string)$n['wer']);
            }
        });
    }

    // ---- Pflege und Prüfwert ----------------------------------------------------------------------------------------------

    /** Stündlich: „So lassen“ gilt nur, solange der Grund besteht; käme er wieder, wird neu gefragt. Alte Schritte zum Zurücknehmen verschwinden. */
    public static function pflege(\PraxisherzModul $k): void {
        $da = Termine::gelassen($k);
        Speicher::schreiben(static function () use ($da): void {
            foreach (Speicher::zeilen('SELECT termin, art FROM klaeren_lassen') as $z) if (!isset($da[(int)$z['termin']][(string)$z['art']])) Speicher::tun('DELETE FROM klaeren_lassen WHERE termin = ? AND art = ?', [$z['termin'], $z['art']]);
            Speicher::tun("DELETE FROM einstellungen WHERE name LIKE 'klaerung_rueck.%' AND CAST(json_extract(wert, '$.zeit') AS INTEGER) < CAST(? AS INTEGER)", [Zeit::jetzt() - 3600]);
            if (Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE klaerung = 1 AND stand IN ('wartet', 'fehler')")) Absage::markeSetzen();      // falls die Marke nach einem Absturz fehlt
        });
    }

    /** Für den Prüfwert der Tagesliste: „So lassen“ an einem anderen PC und laufende Rücknahmen. */
    public static function stand(): string {
        $z = (array)Speicher::zeile('SELECT COUNT(*) AS n, COALESCE(MAX(zeit), 0) AS z FROM klaeren_lassen');
        return $z['n'] . '.' . $z['z'] . '.' . implode('-', array_column(self::offen(), 'nr'));
    }
}

/** Ein Termin bleibt bei seiner neuen Zeit, weil der Patient sie schon kennt. */
final class Bleibt extends \RuntimeException {}
