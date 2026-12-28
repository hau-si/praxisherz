<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Zeilen für Tagesliste, Woche und Druck: vergebene Termine und freie Zeiten aller Terminarten in einer Reihenfolge. */
final class Tagesplan {
    /**
     * zu = Grund, wenn an dem Tag geschlossen ist; gesperrt = geschlossene Stunden; sperre = für neue Termine gesperrt (Tagessperre); ausfall = wer dann ausfällt (Ausfall::amTag); zeiten = Terminzeiten je Terminart, plaene = welche Zeile gilt (Zeitplan::fuer), bleibt = was die Unterbesetzung lässt (Besetzung::bleibt).
     * zeilen: typ „termin“ (alle Felder aus Termine::eins, bei = Name der Person, '' bei nur einer), „frei“ (bei = Namen der Personen, die dort noch frei sind; von = Terminart, die diese Zeit abgibt; draussen = dieselbe Uhrzeit steht auch online; beginn, uhr, arten = Kennungen, die dort beginnen können; mehr = nur mit Rückfrage, luft = weil sie frei bleiben soll, knapp = weil wir unterbesetzt sind, voll = weil die Höchstzahl erreicht ist),
     * „online“ (gerade auf der Homepage angeboten: erst holen; geht = wird schon geholt) oder „sperre“ (eine gesperrte Zeit, zusammengefasst; draussen = Uhrzeiten, die bis
     * draussen_bis noch online gebucht werden können). „telefon“ = wählt gerade jemand am Telefonmenü (Menue::gehalten), höchstens fünf Minuten.
     * @return array{tag:string, titel:string, zu:string, gesperrt:list<string>, sperre:bool, ausfall:list<array{von:int,bis:int,person:int}>, zeiten:array<string,string>, plaene:array<string,array<string,mixed>>, bleibt:array<string,int>, zeilen:list<array<string,mixed>>, haengt:list<string>, haengt_bis:int, zahlen:array{frei:int,luft:int,online:int,offen:int,da:int,fertig:int,weg:int}}
     */
    public static function tag(\PraxisherzModul $k, string $tag, ?array $paket = null): array {
        $paket ??= Oeffnung::paket($k);
        $lage = Oeffnung::tag($paket, $tag);
        $frei = $online = $zeiten = $plaene = $bleibt = [];
        $draussen = Online::draussen($tag);
        $geht = array_column(array_filter($draussen, static fn(array $d): bool => $d['geht']), 'beginn');
        foreach (Terminarten::liste() as $a) {
            $f = Frei::tag((string)$a['kennung'], $tag, $paket);
            $plaene[(string)$a['kennung']] = $f['plan']; $bleibt[(string)$a['kennung']] = $f['bleibt'];
            $eigene = array_filter($f['fenster'], static fn(array $x): bool => $x['geliehen'] === '');
            if ($eigene) $zeiten[(string)$a['kennung']] = Zeit::zeitraeumeText(Zeitplan::verschmolzen(array_values(array_map(static fn(array $x): array => [$x['von'], $x['bis']], $eigene))));
            foreach ($f['plaetze'] as $p) if ($p['online'] && $p['ende'] > Zeit::jetzt()) $online[$p['beginn']] ??= ['typ' => 'online', 'beginn' => $p['beginn'], 'ende' => $p['ende'], 'uhr' => $p['uhr'], 'arten' => [(string)$a['kennung']], 'geht' => in_array($p['beginn'], $geht, true)];
            elseif ($p['frei'] || $p['mehr']) {
                $frei[$p['beginn']] ??= ['typ' => 'frei', 'beginn' => $p['beginn'], 'ende' => $p['ende'], 'uhr' => $p['uhr'], 'arten' => [], 'mehr' => true, 'luft' => false, 'knapp' => false, 'voll' => false, 'bei' => [], 'von' => $p['geliehen'], 'draussen' => in_array($p['beginn'], array_column($draussen, 'beginn'), true)];
                // Vorn steht, was „Eintragen“ öffnet: die erste Terminart, die dort wirklich frei ist. Von ihr sind auch die Personen
                if (!$frei[$p['beginn']]['arten'] || ($p['frei'] && $frei[$p['beginn']]['mehr'])) { array_unshift($frei[$p['beginn']]['arten'], (string)$a['kennung']); $frei[$p['beginn']]['bei'] = $p['bei']; $frei[$p['beginn']]['von'] = $p['geliehen']; }
                else $frei[$p['beginn']]['arten'][] = (string)$a['kennung'];
                if ($p['frei']) $frei[$p['beginn']]['mehr'] = false;
                if ($p['grund'] === Frei::LUFT) $frei[$p['beginn']]['luft'] = true;
                if ($p['grund'] === Frei::KNAPP) $frei[$p['beginn']]['knapp'] = true;
                if ($p['grund'] === Frei::VOLL) $frei[$p['beginn']]['voll'] = true;
            }
        }
        $namen = Ressourcen::mehrere() ? array_column(Ressourcen::liste(), 'name', 'id') : [];
        $arten = array_column(Terminarten::liste(), 'name', 'kennung');
        foreach ($frei as &$x) { $x['bei'] = array_values(array_intersect_key($namen, array_flip($x['bei']))); $x['nur'] = in_array(array_key_first($arten), $x['arten'], true) ? '' : (string)$arten[$x['arten'][0]]; }
        unset($x);
        $wer = $namen ? Ressourcen::jeTermin($tag) : [];
        $termine = array_map(static fn(array $t): array => ['typ' => 'termin', 'bei' => $wer[$t['id']]['name'] ?? ''] + $t, Termine::amTag($k, $tag));
        $online = array_diff_key($online, $frei);
        $telefon = [];
        foreach (Menue::gehalten($tag) as $h) if ($h['ende'] > Zeit::jetzt() && !isset($frei[$h['beginn']])) $telefon[$h['beginn']] = ['typ' => 'telefon', 'beginn' => $h['beginn'], 'ende' => $h['ende'], 'uhr' => Zeit::uhrVon($h['beginn']), 'arten' => [$h['terminart']]];
        $sperren = [];
        // Was die Homepage noch nicht zurückgegeben hat, obwohl es hier gesperrt ist: je Sperre, sonst für den ganzen Tag
        $rest = array_filter($draussen, static fn(array $d): bool => !isset($online[$d['beginn']]) && !isset($frei[$d['beginn']]) && $d['bis'] > Zeit::jetzt());
        $uhren = static fn(array $d): array => array_values(array_map(static fn(array $x): string => Zeit::uhrVon($x['beginn']), $d));
        foreach ($lage['zu'] === '' && !Tagessperre::gilt($tag) ? Zeitsperre::amTag($tag) : [] as $s) {
            $ende = Zeit::punkt($tag, $s['bis']) ?? (int)Zeit::punkt($tag, $s['bis'] + 60);
            if ($ende <= Zeit::jetzt()) continue;
            $darin = array_filter($rest, static fn(array $d): bool => Zeitsperre::trifft([$s], $m = Zeit::minuteVon($d['beginn']), $m + intdiv($d['ende'] - $d['beginn'], 60), $s['person']) !== null);
            $rest = array_diff_key($rest, $darin);
            $sperren[] = ['typ' => 'sperre', 'sperre' => $s['id'], 'beginn' => Zeit::punkt($tag, $s['von']) ?? (int)Zeit::punkt($tag, $s['von'] + 60), 'ende' => $ende, 'uhr' => Zeit::uhr($s['von']), 'spanne' => Zeitsperre::spanne($s),
                'grund' => $s['grund'], 'fuer' => $s['person'] ? Ressourcen::namen([$s['person']])[0] ?? '' : '', 'woche' => $s['woche'], 'wann' => Zeitsperre::wann($s), 'wer' => $s['wer'], 'draussen' => $uhren($darin), 'draussen_bis' => $darin ? max(array_column($darin, 'bis')) : 0];
        }
        $zeilen = [...$termine, ...array_values($frei), ...array_values($online), ...array_values($telefon), ...$sperren];
        $rang = static fn(array $z): array => [$z['beginn'], ['sperre' => 0, 'termin' => 1][$z['typ']] ?? 2, $z['id'] ?? 0];
        usort($zeilen, static fn(array $a, array $b): int => $rang($a) <=> $rang($b));
        $zahl = static fn(string ...$s): int => count(array_filter($termine, static fn(array $t): bool => in_array($t['stand'], $s, true)));
        asort($zeiten);                                                                             // früh vor spät, gleich in welcher Reihenfolge die Terminarten stehen
        return ['tag' => $tag, 'titel' => Zeit::lang($tag), 'zu' => $lage['zu'], 'gesperrt' => array_map(static fn(array $s): string => Zeit::uhr($s[0]) . '–' . Zeit::uhr($s[1]) . ' ' . $s[2], $lage['sperren']), 'sperre' => Tagessperre::gilt($tag), 'ausfall' => Ausfall::amTag($tag),
            'zeiten' => $zeiten, 'plaene' => $plaene, 'bleibt' => $bleibt, 'haengt' => $uhren($rest), 'haengt_bis' => $rest ? max(array_column($rest, 'bis')) : 0, 'zeilen' => $zeilen, 'zahlen' => ['frei' => count(array_filter($frei, static fn(array $f): bool => !$f['mehr'])), 'luft' => count(array_filter($frei, static fn(array $f): bool => $f['mehr'] && $f['luft'])), 'online' => count($online) + count(array_filter($frei, static fn(array $f): bool => $f['draussen'])), 'offen' => $zahl('gebucht', 'vorgemerkt', 'halten'), 'da' => $zahl('da'), 'fertig' => $zahl('fertig'), 'weg' => $zahl('nicht_erschienen')]];
    }

    /** Zeiten, die wegen Unterbesetzung wegfallen oder über die Höchstzahl gehen und aufeinander folgen (dazwischen höchstens eine Pause), als eine Zeile (Feld zahl). @param list<array<string,mixed>> $zeilen @return list<array<string,mixed>> */
    public static function gebuendelt(array $zeilen): array {
        $o = [];
        $art = static fn(array $x): string => $x['typ'] !== 'frei' || !$x['mehr'] || $x['luft'] ? '' : ($x['knapp'] ? 'knapp' : ($x['voll'] ? 'voll' : ''));
        foreach ($zeilen as $z) {
            $n = array_key_last($o);
            if ($n !== null && $art($z) !== '' && $art($z) === $art($o[$n]) && $z['beginn'] - $o[$n]['ende'] <= 1800) { $o[$n]['ende'] = $z['ende']; $o[$n]['zahl'] = ($o[$n]['zahl'] ?? 1) + 1; }
            else $o[] = $z;
        }
        return $o;
    }

    /** Nächster Tag nach $nach mit Terminzeiten (nicht geschlossen) oder schon vergebenen Terminen; null = keiner in Sicht. */
    public static function naechsterTag(\PraxisherzModul $k, string $nach, ?array $paket = null): ?string {
        $paket ??= Oeffnung::paket($k);
        $arten = array_column(Terminarten::liste(), 'kennung');
        for ($i = 1, $tag = $nach; $i <= Frei::VORAUS; $i++) {
            $tag = Zeit::plus($tag, 1);
            if (Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND stand IN ('halten', 'vorgemerkt', 'gebucht', 'da')", [$tag])) return $tag;
            if (Oeffnung::tag($paket, $tag)['zu'] === '') foreach ($arten as $a) foreach (Frei::tag((string)$a, $tag, $paket)['plaetze'] as $p) if ($p['frei'] || $p['mehr'] || $p['online'] || $p['grund'] === Frei::TELEFON) return $tag;
        }
        return null;
    }

    /** Sieben Tage ab Montag, je wie tag(). @return list<array<string,mixed>> */
    public static function woche(\PraxisherzModul $k, string $tag): array {
        $paket = Oeffnung::paket($k);
        $mo = Zeit::montag($tag);
        return array_map(static fn(int $i): array => self::tag($k, Zeit::plus($mo, $i), $paket), range(0, 6));
    }
}
