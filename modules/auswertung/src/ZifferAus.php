<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * „In unserer Praxis nicht benutzt“: Ziffern, nach denen Praxisherz hier nicht mehr fragt. Die einzige Liste dafür, auch für „noch nie abgerechnet“. Der Schlüssel ist immer Bereich, Vertrag und Ziffer; dieselbe Ziffer kann in
 * einem anderen Vertrag etwas anderes sein. Es fallen nur Fragen nach etwas weg, das nicht dasteht (Patientenhinweise::fertig). Was abgerechnet ist, wird weiter geprüft und gezählt. Keine Patientendaten.
 */
final class ZifferAus {
    public const NAME = 'ziffern.aus';
    /** Bis 0.1.0-beta.9: Kennungen der Einträge aus „noch nie abgerechnet“ */
    private const ALT = 'regeln.neu_aus';
    private const MAX = 600;
    /** In der HZV gibt es diese Ziffern nur am Tag der anderen (Anlage 3 der Verträge). Ist die andere ausgeschaltet, wird auch nach ihnen nicht gefragt. */
    public const NUR_MIT = ['1790' => '1732', '1746' => '1732'];

    /** Schreibweise im Schlüssel: HZV ohne führende Nullen; der Buchstabe am Ende bleibt, sonst nähme die 03220H die 03220 mit */
    private static function norm(string $b, string $z): string { $n = strtoupper(str_replace(' ', '', $z)); return $b === 'hzv' ? (ltrim($n, '0') ?: '0') : $n; }
    /** @param string $b ebm | goae | hzv */
    public static function schluessel(string $b, string $v, string $z): string { return $b . '|' . ($b === 'hzv' ? Gruppen::stamm($v) : '') . '|' . self::norm($b, $z); }
    /** Steht die Ziffer in dieser Liste? Die Ziffer ohne Buchstaben nimmt bei der KV ihre Zusätze mit. @param array<string,mixed> $aus Schlüssel → … */
    public static function ist(array $aus, string $b, string $v, string $z): bool {
        if (!$aus) return false;
        $n = self::norm($b, $z); $vor = $b . '|' . ($b === 'hzv' ? Gruppen::stamm($v) : '') . '|';
        return isset($aus[$vor . $n]) || $b === 'hzv' && isset(self::NUR_MIT[$n]) && isset($aus[$vor . self::NUR_MIT[$n]]) || $b === 'ebm' && preg_match('/^\d{5}[A-Z]$/D', $n) === 1 && isset($aus[$vor . substr($n, 0, 5)]);
    }
    /** @return array<string, array{z:string, wer:string, zeit:int}> Schlüssel → Ziffer, wie sie im Verzeichnis steht, wer und wann */
    public static function alle(): array { return array_filter((array)Einst::lesen(self::NAME, []), 'is_array'); }
    /** Sind alle diese Ziffern dort ausgeschaltet? Eine Fassung mit Buchstaben zählt nicht für sich, wenn die Ziffer selbst dabei ist. @param list<string> $ziffern */
    public static function jede(string $b, string $v, array $ziffern): bool {
        $aus = self::alle(); if (!$aus || !$ziffern) return false;
        return !array_filter($ziffern, static fn(string $z): bool => !self::ist($aus, $b, $v, $z) && !(preg_match('/^\d{5}[A-Z]$/D', $z) === 1 && in_array(substr($z, 0, 5), $ziffern, true)));
    }

    /** Ziffern, nach denen irgendeine Regel oder „noch nie abgerechnet“ fragen kann. @return array<string, array{0:string, 1:string, 2:string}> Schlüssel → Bereich, Vertrag, Ziffer */
    public static function gefragt(): array {
        return Merken::je('ziffern-gefragt', static function (): array {
            $paket = Patienten::paket(); $aus = []; if ($paket === null) return $aus; $vertraege = Einst::vertraege();
            foreach ([...$paket['regeln'], ...($paket['neu'] ?? [])] as $r) {
                if (!($r['an'] ?? true)) continue;
                $b = ['hzv' => 'hzv', 'privat' => 'goae'][$r['versorgung']] ?? 'ebm';
                foreach ($r['versorgung'] === 'hzv' ? ($r['vertrag'] ?? $vertraege) : [''] as $v) {
                    $x = $v === '' ? $r : Regelwerk::fuerVertrag($r, (string)$v); $z = [...($x['um'] ?? []), ...($x['um_vorher'] ?? []), ...array_map('strval', array_keys($x['um_diagnose'] ?? [])), ...(isset($r['frage'], $r['name']) ? ($x['ziffern'] ?? []) : []), ...(Patientenhinweise::NACH[$r['kennung']] ?? [])];
                    foreach (Ziffernsuche::auf($paket, $z) as $y) $aus[self::schluessel($b, (string)$v, (string)$y)] ??= [$b, (string)$v, (string)$y];
                }
            }
            return $aus;
        });
    }

    /** „ebm||01745,hzv|TK_HZV|01745“ aus einem Formular. @return list<array{0:string, 1:string, 2:string}> */
    public static function lesen(string $text): array {
        $l = []; foreach (array_slice(explode(',', $text), 0, 200) as $x) { if (preg_match('/^(ebm|goae)\|\|([A-Z0-9._\/*-]{1,12})$|^(hzv)\|([A-Za-z0-9_]{1,60})\|([A-Z0-9._\/*-]{1,12})$/D', $x, $m) !== 1) throw new \InvalidArgumentException('Diese Ziffer gibt es hier nicht.'); $l[] = $m[1] !== '' ? [$m[1], '', $m[2]] : ['hzv', $m[4], $m[5]]; }
        return $l;
    }
    /** @param list<array{0:string, 1:string, 2:string}> $l Bereich, Vertrag, Ziffer @return list<array{0:string, 1:string, 2:string}> was sich geändert hat */
    public static function schalten(array $l, bool $benutzt, string $wer): array {
        return Speicher::schreiben(static function () use ($l, $benutzt, $wer): array {
            $da = self::alle(); $anders = [];
            foreach ($l as [$b, $v, $z]) { $k = self::schluessel($b, $v, $z); if (isset($da[$k]) !== $benutzt) continue; $anders[] = [$b, $v, $benutzt ? $da[$k]['z'] : $z]; if ($benutzt) unset($da[$k]); else $da[$k] = ['z' => $z, 'wer' => $wer, 'zeit' => Quartal::jetzt()]; }
            if (count($da) > self::MAX) throw new \InvalidArgumentException('Die Liste ist voll.');
            if ($anders) { ksort($da, SORT_STRING); Einst::setzen(self::NAME, $da); }
            return $anders;
        });
    }
    /** Was früher unter „Machen wir nicht“ ausgeblendet war, einmal in diese Liste: nur die Ziffern und Verträge, die dort standen, also noch nie dabei waren. Was sich hier noch nicht zuordnen lässt, wartet. */
    public static function uebernehmen(): void {
        $alt = array_values(array_filter((array)Einst::lesen(self::ALT, []), 'is_string')); if (!$alt) return;
        if (!array_intersect($alt, array_column(Patienten::paket()['neu'] ?? [], 'kennung'))) return;
        Speicher::schreiben(static function (): void {
            $rest = $l = []; foreach (array_values(array_filter((array)Einst::lesen(self::ALT, []), 'is_string')) as $k) if (($x = NochNie::plaetze($k)) === null) $rest[] = $k; else array_push($l, ...$x);
            if ($l) self::schalten($l, false, ''); if ($rest) Einst::setzen(self::ALT, $rest); else Einst::weg(self::ALT);
        });
    }

    /** Wo gibt es dieselbe Leistung noch? Nur, wenn Ziffer und Name in den Verzeichnissen gleich sind. @return list<array{0:string, 1:string, 2:string}> ohne sie selbst */
    public static function gleiche(string $b, string $v, string $z): array {
        $g = new Gruppen(); if ($b === 'goae' || ($name = $g->bekannt($b, $v, $z)) === null) return [];
        $selbst = self::schluessel($b, $v, $z); $n = self::norm('hzv', $z); $kv = ctype_digit($n) ? str_pad($n, 5, '0', STR_PAD_LEFT) : $z; $aus = [];
        foreach ([['ebm', '', $kv], ...array_map(static fn(string $x): array => ['hzv', $x, $z], Einst::vertraege())] as $x) if (self::schluessel(...$x) !== $selbst && $g->bekannt(...$x) === $name) $aus[] = $x;
        return $aus;
    }
    /** @return string KV | Privat | HZV <Vertrag> */
    public static function ort(string $b, string $v): string { return $b === 'hzv' ? 'HZV ' . (new Gruppen())->vertrag($v) : ($b === 'goae' ? 'Privat' : 'KV'); }

    /** Trotzdem abgerechnet: das neueste der letzten vier Quartale, in dem die Ziffer in der Statistik steht. @return array<string, array{0:string, 1:int}> Schlüssel → Quartal, wie oft */
    public static function abgerechnet(): array {
        $da = self::alle(); $aus = []; if (!$da) return $aus;
        foreach (Speicher::zeilen('SELECT e.quartal, e.bereich, z.vertrag, z.ziffer, SUM(z.anzahl) AS n FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.quartal >= ? AND z.anzahl > 0 GROUP BY 1, 2, 3, 4 ORDER BY e.quartal DESC', [Quartal::minus(Quartal::laufend(), 4)]) as $z) {
            $b = (string)$z['bereich']; $k = self::schluessel($b, (string)$z['vertrag'], (string)$z['ziffer']); if (!isset($da[$k]) && $b === 'ebm' && preg_match('/^(ebm\|\|\d{5})[A-Z]$/D', $k, $m) === 1) $k = $m[1];
            if (isset($da[$k]) && (!isset($aus[$k]) || $aus[$k][0] === $z['quartal'])) $aus[$k] = [(string)$z['quartal'], ($aus[$k][1] ?? 0) + (int)$z['n']];
        }
        return $aus;
    }
}
