<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Welcher Betrag an einer Zeile der Statistik gilt. Gespeichert bleibt immer, was T2med nennt; gerechnet wird erst beim Lesen, damit der Abgleich mit den Dateien und die Warnfarben unverändert auf den Zahlen aus T2med stehen.
 * Reihenfolge: geprüfte Regel von Praxisherz (Vertrag, Ziffer, Quartal), dann T2med, dann ein eigener Betrag der Praxis, dann bei Verträgen „wie KV“ der Betrag der KV; die letzten beiden nur, wo T2med keinen kennt. Ohne geprüfte Regel für das Quartal gilt T2med.
 * Bei der GOÄ gibt es keine Regel: Bis zur Rechnung steht dort nur eine Schätzung, getrennt von jeder Summe.
 */
final class Preisliste {
    /** Eigene Beträge: „ebm||89114“ bzw. „hzv|BKK_BY_HZV|89111“ → Quartal, ab dem er gilt → „8,00“ */
    private const NAME = 'preise';
    private const HOECHST = 300;

    // ---- Regeln
    /** Abschnitt „preise“ eines HZV-Pakets: je Zeitraum ein Betrag je Leistung oder der Satz, warum es keinen eigenen gibt. @param array<string,mixed> $quellen */
    public static function gueltig(string $ziffer, mixed $liste, array $quellen): bool {
        if (preg_match('/^\d{1,6}[A-Z]?$/D', $ziffer) !== 1 || !is_array($liste) || !array_is_list($liste) || $liste === []) return false;
        $bis = '';
        foreach ($liste as $x) {
            if (!is_array($x) || array_diff(array_keys($x), ['ab', 'bis', 'betrag', 'je', 'enthalten', 'quelle', 'stelle']) || !Quartal::gueltig($x['ab'] ?? null) || !Quartal::gueltig($x['bis'] ?? null) || $x['ab'] > $x['bis'] || $x['ab'] <= $bis) return false;
            if (!is_string($x['quelle'] ?? null) || !isset($quellen[$x['quelle']]) || !is_string($x['stelle'] ?? null) || trim($x['stelle']) === '' || isset($x['betrag']) === isset($x['enthalten'])) return false;
            if (isset($x['betrag']) ? (!is_int($x['betrag']) && !is_float($x['betrag'])) || $x['betrag'] <= 0 || ($x['je'] ?? '') !== 'leistung' : isset($x['je']) || !is_string($x['enthalten']) || trim($x['enthalten']) === '') return false;
            $bis = $x['bis'];
        }
        return true;
    }

    /**
     * Alles, was in diesem Quartal für den Bereich feststeht. @return array{regel:array<string,array{wert:int, enthalten:string, eigen:bool, quelle:array{name:string,url:string}, stelle:string}>, dazu:array<string,bool>}
     * Schlüssel „Vertrag|Ziffer“; dazu = wird unter „Zuschläge“ gerechnet, weil eine Obergrenze oder eine Pauschale gilt
     */
    private static function karte(string $b, string $q): array { return Merken::je("karte:$b:$q", static fn(): array => self::regelnVon($b, $q)); }
    private static function regelnVon(string $b, string $q): array {
        $aus = ['regel' => [], 'dazu' => []];
        if ($b === 'ebm') {
            $d = Regelwerk::kv($q); if ($d === null) return $aus;
            foreach (self::kvPreise($q) as $z => $x) $aus['regel']['|' . $z] = $x;
            foreach ($d['posten'] as $p) if ($p['art'] === 'ohne_betrag') {
                $w = Regelstand::betrag($d, $p['id'], Angaben::eigene(), $q); if ($w['wert'] === null) continue;
                foreach ($p['zaehler'] as $z) if (ctype_digit($z)) {
                    if ($q <= $d['geprueft_bis'] && $p['sicher'] === 'belegt') $aus['regel']["|$z"] = ['wert' => self::nano($w['wert']), 'enthalten' => '', 'eigen' => $w['eigen'], 'quelle' => $d['quellen'][$p['quelle']], 'stelle' => ''];
                    else $aus['dazu']["|$z"] = true;
                }
            }
            return $aus;
        }
        if ($b !== 'hzv') return $aus;
        foreach (Einst::geltend($q) as $v) {
            $reihe = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $v); if (!$reihe) continue;
            // Jeder Preis nennt seinen Zeitraum selbst, deshalb steht in der jüngsten Datei auch, was früher galt
            $d = end($reihe);
            // Impfungen zahlt dieser Vertrag wie die KV
            if (isset($d['wie_kv'])) foreach (self::kvPreise($q) as $z => $x) if (in_array((string)$z, $d['gruppen'][$d['wie_kv']['gruppe']], true)) $aus['regel'][$v . '|' . Gruppen::schluessel('hzv', (string)$z)] = ['stelle' => $x['stelle'] . '; Vertrag wie KV'] + $x;
            foreach ($d['preise'] ?? [] as $z => $l) foreach ($l as $x) if ($x['ab'] <= $q && $q <= $x['bis']) $aus['regel'][$v . '|' . Gruppen::schluessel('hzv', (string)$z)] = ['wert' => self::nano((float)($x['betrag'] ?? 0)), 'enthalten' => $x['enthalten'] ?? '', 'eigen' => false, 'quelle' => $d['quellen'][$x['quelle']], 'stelle' => $x['stelle']];
        }
        foreach (Regelwerk::hzv($q)['vertraege'] ?? [] as $v => $x) {
            foreach ($x['posten'] as $p) if (($p['ohne_betrag'] ?? false) === true) foreach ($p['zaehler'] as $z) $aus['dazu'][$v . '|' . Gruppen::schluessel('hzv', $z)] = true;
            foreach ($x['kontakte'] as $z) $aus['dazu'][$v . '|' . Gruppen::schluessel('hzv', $z)] = true;      // je Patient und Quartal, nie je Eintrag
        }
        return $aus;
    }
    /** Geprüfte Preise der KV je Ziffer in diesem Quartal. @return array<string,array{wert:int, enthalten:string, eigen:bool, quelle:array{name:string,url:string}, stelle:string}> */
    private static function kvPreise(string $q): array {
        $aus = []; $reihe = Pakete::reihe('kv', (string)Einst::fach(), (string)Einst::land()); if (!$reihe) return [];
        foreach (array_reverse($reihe) as $d) if (isset($d['preise'])) {
            foreach ($d['preise'] as $z => $l) foreach ($l as $x) if ($x['ab'] <= $q && $q <= $x['bis']) $aus[$z] = ['wert' => self::nano((float)($x['betrag'] ?? 0)), 'enthalten' => $x['enthalten'] ?? '', 'eigen' => false, 'quelle' => $d['quellen'][$x['quelle']], 'stelle' => $x['stelle']];
            break;
        }
        return $aus;
    }
    /** Zahlt ein Vertrag Leistungen wie die KV und kennt T2med dort keinen Betrag: der Betrag, den T2med für dieselbe Ziffer der KV nennt, im selben Quartal, sonst im selben Jahr (die Preise ändern sich zum Jahreswechsel). @return array<string,array<string,mixed>> „Vertrag|Ziffer“ → Regel */
    private static function wieKv(string $q): array {
        $aus = $preis = [];
        foreach (Einst::geltend($q) as $v) {
            $reihe = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $v); $w = $reihe ? end($reihe)['wie_kv'] ?? null : null; if ($w === null) continue;
            if ($preis === []) foreach (Speicher::zeilen("SELECT z.ziffer, z.anzahl, z.summe FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE substr(e.quartal, 1, 4) = ? AND e.bereich = 'ebm' AND e.aktiv = 1 AND z.offen = 0 AND z.summe > 0 AND z.anzahl > 0 ORDER BY e.quartal = ?, e.quartal", [substr($q, 0, 4), $q]) as $z) $preis[strtoupper((string)$z['ziffer'])] = intdiv((int)$z['summe'], (int)$z['anzahl']);
            foreach (end($reihe)['gruppen'][$w['gruppe']] as $z) if (isset($preis[$z])) $aus[$v . '|' . Gruppen::schluessel('hzv', $z)] = ['wert' => $preis[$z], 'enthalten' => '', 'eigen' => false, 'quelle' => end($reihe)['quellen'][$w['quelle']], 'stelle' => $w['stelle'] . ': wie KV, Betrag der KV aus T2med'];
        }
        return $aus;
    }
    /** Mit einer Pauschale oder einem Zuschlag bezahlt laut Ziffernkranz des Vertrags; nur eindeutige Einträge und nur, solange der Kranz geprüft ist. @return array<string,array<string,mixed>> Ziffer, wie sie im Kranz steht → Regel */
    private static function kranz(string $v, string $q): array { return Merken::je("kranzpreis:$v:$q", static function () use ($v, $q): array {
        $aus = []; $k = Pakete::kranz((string)Einst::land(), $v, $q); if ($k === null || $q > $k['geprueft_bis']) return $aus;
        $eigene = ($r = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $v)) ? end($r)['ziffern'] ?? [] : [];      // nennt der Vertrag dort selbst einen Betrag, gilt der Kranz nicht
        foreach ($k['ziffern'] as $z => $x) if (!isset($eigene[$z]['betrag']) && in_array($x['art'], ['pauschale', 'zuschlag'], true) && !isset($x['unklar']) && !isset($x['strittig']))
            $aus[(string)$z] = ['wert' => 0, 'enthalten' => $x['art'] === 'pauschale' ? 'Laut Ziffernkranz in der Pauschale enthalten.' : 'Laut Ziffernkranz mit einem Zuschlag abgegolten.', 'eigen' => false, 'quelle' => $k['quelle'], 'stelle' => 'S. ' . $x['seite']];
        return $aus;
    }); }
    private static function nano(float $w): int { return (int)round($w * Zahl::EURO); }
    private static function schluessel(string $b, string $v, string $z): string {
        $z = strtoupper(trim($z));
        return $b === 'hzv' ? Gruppen::stamm($v) . '|' . Gruppen::schluessel('hzv', $z) : '|' . $z;
    }
    /** Geprüfte Regel für eine Ziffer; null = keine. Der EBM kennt Buchstaben hinter der Ziffer (40220V). */
    public static function regel(string $b, string $v, string $z, string $q): ?array { return self::treffer(self::karte($b, $q)['regel'], $b, $v, $z); }
    private static function treffer(array $karte, string $b, string $v, string $z): mixed {
        $s = self::schluessel($b, $v, $z);
        return $karte[$s] ?? ($b === 'ebm' && preg_match('/^(\|\d{5})[A-Z]{1,2}$/D', $s, $m) === 1 ? $karte[$m[1]] ?? null : null);
    }

    // ---- Rechnen
    /**
     * Zeilen mit dem Betrag, der gilt. Dazu kommen: t2 (was T2med nennt), art '' | ergaenzt | eigen | anders | enthalten und regel; offen zählt nur noch, was weiter fehlt.
     * @param list<array<string,mixed>> $zeilen mit vertrag, ziffer, anzahl, summe, offen @return list<array<string,mixed>>
     */
    public static function werten(string $b, string $q, array $zeilen): array {
        $k = $b === 'goae' ? null : self::karte($b, $q); $eigene = $b === 'goae' ? [] : self::eigene(); $wie = null;
        foreach ($zeilen as &$z) {
            [$n, $s, $o] = [(int)$z['anzahl'], (int)$z['summe'], (int)($z['offen'] ?? 0)];
            $z = ['summe' => $s, 'offen' => $o, 't2' => $s, 'art' => '', 'regel' => null, 'dazu' => false] + $z;
            if ($k === null || $n <= 0) continue;
            $r = self::treffer($k['regel'], $b, (string)$z['vertrag'], (string)$z['ziffer']);
            if ($r !== null) {
                $neu = $n * $r['wert'];
                // Der Cent-Rundung wegen ist ein halber Cent je Leistung kein Unterschied
                $gleich = $o === 0 && abs($s - $neu) <= $n * intdiv(Zahl::EURO, 200);
                if ($gleich && ($r['enthalten'] === '' || $s !== 0)) continue;
                $passt = $s === 0 || abs($s + $o * $r['wert'] - $neu) <= $n * intdiv(Zahl::EURO, 200);
                $z = ['summe' => $neu, 'offen' => 0, 'art' => $r['enthalten'] !== '' ? ($s === 0 ? 'enthalten' : 'anders') : ($passt ? ($r['eigen'] ? 'eigen' : 'ergaenzt') : 'anders'), 'regel' => $r] + $z;
                continue;
            }
            if (self::treffer($k['dazu'], $b, (string)$z['vertrag'], (string)$z['ziffer']) !== null) { $z['dazu'] = true; continue; }
            if ($eigene && ($o > 0 || $s === 0) && ($w = self::eigenerBetrag($eigene, $b, (string)$z['vertrag'], (string)$z['ziffer'], $q)) !== null) $z = ['summe' => $s + ($o > 0 ? $o : $n) * $w, 'offen' => 0, 'art' => 'eigen'] + $z;
            elseif ($b === 'hzv' && $o > 0 && ($r = self::treffer($wie ??= self::wieKv($q), $b, (string)$z['vertrag'], (string)$z['ziffer'])) !== null) $z = ['summe' => $s + $o * $r['wert'], 'offen' => 0, 'art' => 'ergaenzt', 'regel' => $r] + $z;
            // Zuletzt der Ziffernkranz: nur, wo T2med keinen Betrag kennt; einen genannten Betrag setzt er nie auf 0
            elseif ($b === 'hzv' && $o > 0 && $s === 0 && ($r = self::kranz(Gruppen::stamm((string)$z['vertrag']), $q)[strtoupper(trim((string)$z['ziffer']))] ?? null) !== null) $z = ['offen' => 0, 'art' => 'enthalten', 'regel' => $r] + $z;
        }
        unset($z);
        return $zeilen;
    }
    /** Alle Zeilen einer Einlesung. @param array<string,mixed> $e Einlesen::aktiv() @return list<array<string,mixed>> */
    public static function zeilen(array $e): array { return Merken::je("zeilen:{$e['id']}", static fn(): array => self::werten((string)$e['bereich'], (string)$e['quartal'], Speicher::zeilen('SELECT vertrag, ziffer, abr, text, anzahl, summe, punkte, offen FROM zeilen WHERE einlesung = ?', [$e['id']]))); }
    /** Die Einlesung mit der Summe, die gilt, und dem, was weiter fehlt. @param list<array<string,mixed>>|null $zeilen */
    public static function einlesung(array $e, ?array $zeilen = null): array {
        $zeilen ??= self::zeilen($e); $n = 0; $o = 0;
        foreach ($zeilen as $z) { $n += $z['summe'] - $z['t2']; $o += $z['offen']; }
        return ['summe' => (int)$e['summe'] + $n, 'offen' => $o, 't2' => (int)$e['summe']] + $e;
    }

    // ---- Schätzung GOÄ
    /** Betrag einer Leistung mit dem üblichen Satz (2,3-fach, technisch 1,8, Labor 1,15, Zuschläge einfach); null = Ziffer nicht im Verzeichnis */
    public static function goae(string $ziffer): ?int {
        static $d = null; $d ??= json_decode((string)file_get_contents(__DIR__ . '/../pakete/goae.json'), true);
        $z = trim($ziffer); $x = $d['ziffern'][$z] ?? $d['ziffern'][strtolower($z)] ?? $d['ziffern'][strtoupper($z)] ?? null;
        // Laborziffern mit Höchstwert heißen amtlich „3562.H1“, auch „3562“ oder „3562H1“ geschrieben
        if ($x === null && preg_match('/^(\d{4})(?:\.?(H\d?))?$/Di', $z, $m)) foreach (isset($m[2]) ? [strtoupper($m[2]), ''] : ['H', 'H1', 'H2', 'H3', 'H4'] as $h) $x ??= $d['ziffern'][$m[1] . ($h === '' ? '' : ".$h")] ?? null;
        return $x === null ? null : (int)(round($x[0] * $d['punktwert'] * $d['satz'][$x[1]]) * 10_000_000);
    }

    // ---- Eigene Beträge
    /** @return array<string, array<string,string>> */
    public static function eigene(): array { return (array)Einst::lesen(self::NAME, []); }
    private static function eigenerBetrag(array $eigene, string $b, string $v, string $z, string $q): ?int {
        $l = $eigene[$b . '|' . self::schluessel($b, $v, $z)] ?? []; $ab = '';
        foreach ($l as $von => $_) if ((string)$von <= $q && (string)$von > $ab) $ab = (string)$von;
        return $ab === '' ? null : self::nano((float)str_replace(',', '.', $l[$ab]));
    }
    /** @param string $ort „ebm“ oder „hzv|<Vertrag>“ */
    public static function speichern(string $ort, string $ziffer, string $betrag, string $ab): void {
        [$b, $v] = explode('|', $ort . '|'); $z = strtoupper(trim($ziffer));
        if ($b !== 'ebm' && ($b !== 'hzv' || !in_array($v, Angaben::vertraege(), true))) throw new \InvalidArgumentException('Bitte KV oder einen Vertrag aus der Liste wählen.');
        if (preg_match($b === 'ebm' ? '/^\d{5}[A-Z]{0,2}$/D' : '/^\d{1,6}[A-Z]?$/D', $z) !== 1) throw new \InvalidArgumentException('Bitte eine Ziffer wie ' . ($b === 'ebm' ? '89114' : '89111') . ' eintragen.');
        if (!in_array($ab, Quartal::wahl(), true)) throw new \InvalidArgumentException('Bitte ein Quartal aus der Liste wählen.');
        $w = Angaben::komma($betrag, 'Betrag'); if ((float)str_replace(',', '.', $w) <= 0 || (float)str_replace(',', '.', $w) > 10000) throw new \InvalidArgumentException('Betrag: Bitte eine Zahl über 0 bis 10.000 eintragen.');
        if (self::regel($b, $v, $z, $ab) !== null) throw new \InvalidArgumentException('Für diese Ziffer gilt schon ein geprüfter Betrag.');
        Speicher::schreiben(static function () use ($b, $v, $z, $w, $ab): void {
            $e = self::eigene(); $s = $b . '|' . self::schluessel($b, $v, $z);
            if (!isset($e[$s]) && count($e) >= self::HOECHST) throw new \InvalidArgumentException('Es sind schon ' . self::HOECHST . ' Ziffern eingetragen.');
            $e[$s][$ab] = $w; ksort($e[$s]); ksort($e); Einst::setzen(self::NAME, $e);
        });
    }
    public static function loeschen(string $schluessel, string $ab): void {
        Speicher::schreiben(static function () use ($schluessel, $ab): void {
            $e = self::eigene(); if (!isset($e[$schluessel][$ab])) throw new \InvalidArgumentException('Diesen Betrag gibt es nicht mehr.');
            unset($e[$schluessel][$ab]); if ($e[$schluessel] === []) unset($e[$schluessel]);
            Einst::setzen(self::NAME, $e);
        });
    }
    /** Ziffern ohne Preis in den Zahlen der letzten fünf Quartale. @return array<string, array{b:string, v:string, z:string, n:int}> */
    public static function fehlend(): array {
        $aus = []; $ab = Quartal::minus(Quartal::laufend(), 4);
        foreach (Speicher::zeilen("SELECT * FROM einlesungen WHERE aktiv = 1 AND bereich <> 'goae' AND offen > 0 AND quartal >= ? ORDER BY quartal", [$ab]) as $e) foreach (self::zeilen($e) as $z) if ($z['offen'] > 0 && !$z['dazu']) {
            $s = $e['bereich'] . '|' . self::schluessel((string)$e['bereich'], (string)$z['vertrag'], (string)$z['ziffer']);
            $aus[$s] = ['b' => $e['bereich'], 'v' => $e['bereich'] === 'hzv' ? Gruppen::stamm((string)$z['vertrag']) : '', 'z' => (string)$z['ziffer'], 'n' => ($aus[$s]['n'] ?? 0) + $z['offen']];
        }
        uasort($aus, static fn(array $a, array $b): int => $b['n'] <=> $a['n']);
        return $aus;
    }
}
