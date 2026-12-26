<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Abzug der HZV wegen Mengenbegrenzung (Kürzung wegen der Obergrenze) je Vertrag und Quartal: laut Nachweis dieses Quartals, sonst von Hand, sonst geschätzt aus den letzten höchstens vier Quartalen mit Nachweis. Alle fragen Angaben::kuerzung().
 *
 * Geschätzt wird nur aus tatsächlichen, übernommenen Abzügen („kz.“ und „kb.“ beim Quartal), nie aus der Obergrenze: Die gilt für den Durchschnitt aller Ärzte. Bezugsgröße ist, was die HÄVG kürzt: Nennt der Vertrag Leistungen, die voll bezahlt
 * werden (Paket: obergrenze.voll), zählen sie nicht mit, sobald alle benutzten Quartale als Nachweis gelesen sind; sonst gilt die Gesamtsumme.
 */
final class Kuerzung {
    /** So viele Quartale zählen, höchstens so viele Quartale alt, höchster Anteil von Hand in Prozent */
    public const QUARTALE = 4, ALTER = 8, HAND = 50;

    /**
     * betrag nur aus dem Nachweis dieses Quartals. prozent null = Betrag ohne Gesamtsumme. netto = Anteil an dem, was gekürzt wird, ohne die voll bezahlten Leistungen.
     * offen = benutzte Quartale, für die noch Nachträge kommen können; nachholung = dafür angesetzte Prozentpunkte, wenn aus mindestens zwei Quartalen belegt.
     * @return array{art:'nachweis'|'hand'|'schaetzung', betrag:?float, prozent:?float, quartale:list<string>, von:float, bis:float, netto:bool, offen:list<string>, nachholung:float, je:list<array<string,mixed>>}|null null = unbekannt
     */
    public static function fuer(string $v, string $q): ?array {
        $a = self::angaben(); $leer = ['quartale' => [], 'von' => 0.0, 'bis' => 0.0, 'netto' => false, 'offen' => [], 'nachholung' => 0.0, 'je' => []];
        if (isset($a[$q]["kz.$v"])) { $k = (float)$a[$q]["kz.$v"]; $b = (float)($a[$q]["kb.$v"] ?? 0); return ['art' => 'nachweis', 'betrag' => $k, 'prozent' => $k === 0.0 ? 0.0 : ($b > 0 ? $k / $b * 100 : null), 'quartale' => [$q]] + $leer; }
        if (($h = self::hand()[$v] ?? null) !== null) return ['art' => 'hand', 'betrag' => null, 'prozent' => $h['p'] / 10, 'netto' => true] + $leer;
        return self::schaetzen($v, $q);
    }
    /** Nur aus früheren Quartalen, ohne die Zahl von Hand; Form wie fuer() */
    public static function schaetzen(string $v, string $q): ?array {
        $a = self::angaben(); $l = [];
        for ($i = 1; $i <= self::ALTER && count($l) < self::QUARTALE; $i++) if (($x = self::quartal($a, $v, Quartal::minus($q, $i))) !== null) $l[] = $x;
        if (!$l) return null;
        $n = self::nachweise($v); $frei = $n['frei']; $netto = !array_filter($l, static fn(array $x): bool => $x['kz'] > 0 && (!isset($frei[$x['q']]) || $x['kb'] <= $frei[$x['q']]));
        $prozent = static function (float $cent, string $x, int $kb) use ($frei, $netto): ?float { $b = $kb - ($netto ? $frei[$x] ?? 0 : 0); return $cent === 0.0 ? 0.0 : ($b > 0 ? $cent / $b * 100 : null); };
        // Wie viel kommt üblicherweise nach? Nur aus Quartalen, bei denen es schon da ist oder nichts mehr zu erwarten ist; belegt erst ab zwei
        $offen = static fn(string $x): bool => !isset($n['nach'][$x]) && $n['neu'] !== '' && self::abstand($x, $n['neu']) < $n['frist']; $nach = []; $belegt = 0;
        foreach (array_keys($a) as $x) if (($y = self::quartal($a, $v, (string)$x)) !== null && $x < $q && !$offen((string)$x) && ($n['frist'] > 0) && ($p = $prozent((float)($n['nach'][$x] ?? 0), (string)$x, $y['kb'])) !== null) { $nach[] = $p; $belegt += ($n['nach'][$x] ?? 0) > 0 ? 1 : 0; }
        $dazu = $belegt >= 2 ? self::mitte($nach) : 0.0; $je = [];
        foreach ($l as $x) if (($p = $prozent((float)$x['kz'], $x['q'], $x['kb'])) !== null) $je[] = ['q' => $x['q'], 'cent' => $x['kz'], 'nach' => (int)($n['nach'][$x['q']] ?? 0), 'offen' => $o = $offen($x['q']), 'prozent' => $p, 'dazu' => $o ? $dazu : 0.0];
        if (!$je) return null;
        $w = array_map(static fn(array $x): float => $x['prozent'] + $x['dazu'], $je);
        return ['art' => 'schaetzung', 'betrag' => null, 'prozent' => self::mitte($w), 'quartale' => array_column($je, 'q'), 'von' => min($w), 'bis' => max($w), 'netto' => $netto, 'offen' => array_column(array_filter($je, static fn(array $x): bool => $x['offen']), 'q'), 'nachholung' => $dazu, 'je' => $je];
    }
    /** Übernommene Zahlen in Cent; null = nichts übernommen oder Abzug ohne Gesamtsumme. @return array{q:string, kz:int, kb:int}|null */
    private static function quartal(array $a, string $v, string $q): ?array {
        if (!isset($a[$q]["kz.$v"])) return null; $kz = (int)round($a[$q]["kz.$v"] * 100); $kb = (int)round(($a[$q]["kb.$v"] ?? 0) * 100);
        return $kz > 0 && $kb <= 0 ? null : ['q' => $q, 'kz' => $kz, 'kb' => $kb];
    }
    /** @param list<float> $w */
    public static function mitte(array $w): float { sort($w); $n = count($w); return $n % 2 ? $w[intdiv($n, 2)] : ($w[$n / 2 - 1] + $w[$n / 2]) / 2; }
    private static function abstand(string $a, string $b): int { return ((int)substr($b, 0, 4) - (int)substr($a, 0, 4)) * 4 + (int)$b[5] - (int)$a[5]; }

    // ---- Woher
    /** Im Betrieb lebt eine Anfrage kurz, in Tests nicht. */
    private static array $merk = [];
    private static function gemerkt(string $k, callable $f): mixed { return PHP_SAPI !== 'fpm-fcgi' ? $f() : self::$merk[$k] ??= $f(); }
    /** @return array<string, array<string,mixed>> Quartal → Zahlen zum Quartal */
    private static function angaben(): array {
        return self::gemerkt('a', static function (): array { $aus = []; foreach (Speicher::zeilen("SELECT name, wert FROM einstellungen WHERE name LIKE 'quartal:%'") as $z) $aus[substr($z['name'], 8)] = (array)json_decode((string)$z['wert'], true); return $aus; });
    }
    /**
     * Aus den gelesenen Nachweisen eines Vertrags, in Cent: was voll bezahlt wird, und Nachträge, die im übernommenen Abzug schon stecken. neu = neuester Nachweis, frist = so viele Quartale später kam ein erster Nachtrag höchstens.
     * @return array{frei:array<string,int>, nach:array<string,int>, neu:string, frist:int}
     */
    private static function nachweise(string $v): array {
        return self::gemerkt("n:$v", static function () use ($v): array {
            $bestand = self::gemerkt('b', Bescheid::bestand(...)); $a = self::angaben(); $aus = ['frei' => [], 'nach' => [], 'neu' => '', 'frist' => 0]; $eigen = $unsicher = []; $paket = Regelwerk::nachweise()[$v]['zeilen'] ?? [];
            foreach ($bestand as $q => $l) foreach ($l as $b) if ($b['art'] === 'hzv' && $b['vertrag'] === $v) {      // mehrere Nachweise zum selben Quartal werden zusammengezählt
                $q = (string)$q; $voll = Regelstand::hzv($q)?->daten['vertraege'][$v]['voll'] ?? []; $ids = []; $aus['neu'] = max($aus['neu'], $q); $eigen[$q] = ($eigen[$q] ?? 0) + $b['daten']['buchung']['kuerzung'];
                if ($b['daten']['fehler'] !== [] || in_array('mehrere', BescheidTeile::daten($b)['hinweise'], true)) { $unsicher[$q] = true; continue; }
                foreach ($paket as $z) if (in_array($z['posten'] ?? '', $voll['posten'] ?? [], true) || array_intersect($z['ziffern'] ?? [], $voll['ziffern'] ?? [])) $ids[$z['id']] = true;
                $aus['frei'][$q] ??= 0; foreach ($b['daten']['zeilen'] as $z) if (isset($ids[$z['id']])) $aus['frei'][$q] += $z['betrag'];
            }
            $aus['frei'] = array_diff_key($aus['frei'], $unsicher);
            foreach (BescheidWerte::nachtraege($bestand)[$v] ?? [] as $q => $x) {
                $q = (string)$q; $aus['neu'] = max($aus['neu'], ...$x['aus']); $aus['frist'] = max($aus['frist'], self::abstand($q, min($x['aus'])));
                $aus['nach'][$q] = BescheidWerte::enthalten($v, $q, isset($a[$q]["kz.$v"]) ? (int)round($a[$q]["kz.$v"] * 100) : null, $eigen[$q] ?? null, $x);
            }
            return $aus;
        });
    }
    /** Es gibt einen Nachweis zu diesem Vertrag, aus dem der Abzug noch nicht übernommen ist */
    public static function liegtBereit(string $v): bool {
        $a = self::angaben(); foreach (self::gemerkt('b', Bescheid::bestand(...)) as $q => $l) foreach ($l as $b) if ($b['art'] === 'hzv' && $b['vertrag'] === $v && !isset($a[$q]["kz.$v"])) return true;
        return false;
    }

    // ---- Von Hand, je Vertrag, für alle Quartale ohne Nachweis: Vertrag → {p: Zehntelprozent, wer, zeit}
    /** @return array<string, array{p:int, wer:string, zeit:int}> */
    public static function hand(): array { return self::gemerkt('h', static fn(): array => (array)Einst::lesen('kuerzung_hand', [])); }
    /** Gewählte Verträge mit Mengenbegrenzung und die ohne, nach den Regeln des laufenden Quartals. @return array{mit:array<string,string>, ohne:array<string,string>} Kennung → kurzer Name */
    public static function vertraege(): array {
        $aus = ['mit' => [], 'ohne' => []]; $d = Regelwerk::hzv(max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? ''))['vertraege'] ?? [];
        foreach (Einst::vertraege() as $v) if (isset($d[$v])) $aus[($d[$v]['deckel'] ?? false) ? 'mit' : 'ohne'][$v] = $d[$v]['kurz'];
        array_walk($aus, static function (array &$l): void { asort($l); }); return $aus;
    }
    /** Leer = zurück auf automatisch. Gibt den gespeicherten Wert in Zehntelprozent zurück. */
    public static function setzen(string $v, string $prozent, string $wer): ?int {
        if (!isset(self::vertraege()['mit'][$v]) && !isset(self::hand()[$v])) throw new \InvalidArgumentException('Zu diesem Vertrag gibt es keine Mengenbegrenzung.');
        $w = str_replace([' ', "\u{A0}", '%'], '', $prozent); $p = null;
        if ($w !== '') {
            if (preg_match('/^(\d{1,2})(?:[.,](\d))?$/D', $w, $m) !== 1 || ($p = (int)$m[1] * 10 + (int)($m[2] ?? 0)) > self::HAND * 10) throw new \InvalidArgumentException('Bitte eine Zahl von 0 bis ' . self::HAND . ' mit höchstens einer Stelle nach dem Komma eintragen, zum Beispiel 8,1.');
        }
        Speicher::schreiben(static function () use ($v, $p, $wer): void {
            $alle = (array)Einst::lesen('kuerzung_hand', []); if ($p === null) unset($alle[$v]); else $alle[$v] = ['p' => $p, 'wer' => $wer, 'zeit' => Quartal::jetzt()];
            if ($alle) Einst::setzen('kuerzung_hand', $alle); else Einst::weg('kuerzung_hand');
        });
        self::$merk = []; return $p;
    }
}
