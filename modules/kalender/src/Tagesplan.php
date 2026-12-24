<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Zeilen für Tagesliste, Woche und Druck: vergebene Termine und freie Zeiten aller Terminarten in einer Reihenfolge. */
final class Tagesplan {
    /**
     * zu = Grund, wenn an dem Tag geschlossen ist; gesperrt = geschlossene Stunden; sperre = für neue Termine gesperrt (Tagessperre); zeiten = Terminzeiten je Terminart.
     * zeilen: typ „termin“ (alle Felder aus Termine::eins), „frei“ (beginn, uhr, arten = Kennungen, die dort beginnen können; mehr = nur über die Höchstzahl) oder
     * „online“ (gerade auf der Homepage angeboten: erst holen).
     * @return array{tag:string, titel:string, zu:string, gesperrt:list<string>, sperre:bool, zeiten:array<string,string>, zeilen:list<array<string,mixed>>, zahlen:array{frei:int,online:int,offen:int,da:int,fertig:int,weg:int}}
     */
    public static function tag(\PraxisherzModul $k, string $tag, ?array $paket = null): array {
        $paket ??= Oeffnung::paket($k);
        $lage = Oeffnung::tag($paket, $tag);
        $frei = $online = $zeiten = [];
        foreach (Terminarten::liste() as $a) {
            $f = Frei::tag((string)$a['kennung'], $tag, $paket);
            if ($f['fenster']) $zeiten[(string)$a['kennung']] = Zeit::zeitraeumeText(array_map(static fn(array $x): array => [$x['von'], $x['bis']], $f['fenster']));
            foreach ($f['plaetze'] as $p) if ($p['online'] && $p['ende'] > Zeit::jetzt()) $online[$p['beginn']] ??= ['typ' => 'online', 'beginn' => $p['beginn'], 'ende' => $p['ende'], 'uhr' => $p['uhr'], 'arten' => [(string)$a['kennung']]];
            elseif ($p['frei'] || $p['mehr']) {
                $frei[$p['beginn']] ??= ['typ' => 'frei', 'beginn' => $p['beginn'], 'ende' => $p['ende'], 'uhr' => $p['uhr'], 'arten' => [], 'mehr' => true];
                $frei[$p['beginn']]['arten'][] = (string)$a['kennung'];
                if ($p['frei']) $frei[$p['beginn']]['mehr'] = false;
            }
        }
        $termine = array_map(static fn(array $t): array => ['typ' => 'termin'] + $t, Termine::amTag($k, $tag));
        $online = array_diff_key($online, $frei);
        $zeilen = [...$termine, ...array_values($frei), ...array_values($online)];
        usort($zeilen, static fn(array $a, array $b): int => [$a['beginn'], $a['typ'] !== 'termin', $a['id'] ?? 0] <=> [$b['beginn'], $b['typ'] !== 'termin', $b['id'] ?? 0]);
        $zahl = static fn(string ...$s): int => count(array_filter($termine, static fn(array $t): bool => in_array($t['stand'], $s, true)));
        return ['tag' => $tag, 'titel' => Zeit::lang($tag), 'zu' => $lage['zu'], 'gesperrt' => array_map(static fn(array $s): string => Zeit::uhr($s[0]) . '–' . Zeit::uhr($s[1]) . ' ' . $s[2], $lage['sperren']), 'sperre' => Tagessperre::gilt($tag),
            'zeiten' => $zeiten, 'zeilen' => $zeilen, 'zahlen' => ['frei' => count(array_filter($frei, static fn(array $f): bool => !$f['mehr'])), 'online' => count($online), 'offen' => $zahl('gebucht', 'vorgemerkt', 'halten'), 'da' => $zahl('da'), 'fertig' => $zahl('fertig'), 'weg' => $zahl('nicht_erschienen')]];
    }

    /** Nächster Tag nach $nach mit Terminzeiten (nicht geschlossen) oder schon vergebenen Terminen; null = keiner in Sicht. */
    public static function naechsterTag(\PraxisherzModul $k, string $nach, ?array $paket = null): ?string {
        $paket ??= Oeffnung::paket($k);
        $arten = array_column(Terminarten::liste(), 'kennung');
        for ($i = 1, $tag = $nach; $i <= Frei::VORAUS; $i++) {
            $tag = Zeit::plus($tag, 1);
            if (Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND stand IN ('halten', 'vorgemerkt', 'gebucht', 'da')", [$tag])) return $tag;
            if (Oeffnung::tag($paket, $tag)['zu'] === '') foreach ($arten as $a) foreach (Frei::tag((string)$a, $tag, $paket)['plaetze'] as $p) if ($p['frei'] || $p['mehr'] || $p['online']) return $tag;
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
