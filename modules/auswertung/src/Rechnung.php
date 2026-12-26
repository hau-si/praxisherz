<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * „Dazu kommt voraussichtlich“: was KV und HÄVG selbst zusetzen und deshalb in der Statistik fehlt, und die zehn Voraussetzungen der Vorhaltepauschale. Reine Rechnung ohne Datenbank und Uhr:
 * rechnen() bekommt Regelstand, Statistikzeilen und Angaben und liefert immer dasselbe. Grundsätze:
 * - Ein Posten kommt nur dazu, wenn seine Ziffer in der Datei fehlt oder dort 0 € steht (nie doppelt; sonst „datei“).
 * - Pauschalen der HZV je Patient (Grundpauschale, Chronikerpauschale) gelten einmal je Patient und Quartal, egal wie oft sie eingetragen sind. Steht in der Datei schon ein Betrag, zählt nur der Unterschied, auch wenn er negativ ist.
 * - Fehlt eine Angabe, steht der Posten unter „fehlt“ mit dem Feld, nie ein geratener Betrag. Ist eine Ja/Nein-Frage nie beantwortet, steht er unter „fragen“; „aus“ heißt: ausdrücklich mit nein beantwortet.
 * - „da“ = was zu einem Posten schon in der Datei steht, „ids“ = welche Posten wegen einer Lücke fehlen; beides braucht der Vergleich zweier Quartale.
 * - Beträge sind Milliardstel Euro; gerundet wird erst bei der Anzeige.
 */
final class Rechnung {
    private array $datei = []; private array $aus = []; private array $fehlt = []; private array $posten = []; private array $hinweise = []; private array $fragen = []; private array $da = [];
    private int $pw = 0; private int $schon = 0;

    private function __construct(private array $s, private string $q, private array $a, private array $eigene) {}

    /**
     * @param array{quartal:string, kv:?array, hzv:?array, ebm:?list<array>, ebm_vor?:?list<array>, hzv_zeilen:?list<array>, a:array<string,mixed>, eigene?:array} $e kv/hzv = Daten eines Regelstands; a = Angaben (Angaben::FELDER), fehlende oder null = nicht angegeben
     * @return array{kv:?array, hzv:?array}
     */
    public static function rechnen(array $e): array {
        $neu = static fn(array $s): self => new self($s, $e['quartal'], $e['a'], $e['eigene'] ?? []);
        $mitHzv = ($e['hzv_zeilen'] ?? null) !== null && $e['hzv_zeilen'] !== [];
        return ['kv' => $e['kv'] === null || $e['ebm'] === null ? null : $neu($e['kv'])->kv(new Zaehler($e['ebm']), ($e['ebm_vor'] ?? null) === null ? null : new Zaehler($e['ebm_vor']), $mitHzv),
            'hzv' => $e['hzv'] === null || !$mitHzv ? null : $neu($e['hzv'])->hzv($e['hzv_zeilen'])];
    }

    // ---- KV
    private function kv(Zaehler $z, ?Zaehler $vor, bool $mitHzv): array {
        $s = $this->s; $a = $this->a; $this->pw = $this->nano('punktwert');
        [$vp, $vs, $vf, $folge, $video] = array_map(static fn(string $n): int => $z->n($s['faelle'][$n]), ['VP', 'VS', 'VF', 'folge', 'video']);
        $anzahl = ['VP' => $vp, 'VS' => $vs, 'VF' => $vf]; $name = ['VP' => 'Versichertenpauschalen', 'VS' => 'Versorgungspauschalen', 'VF' => 'Folgequartale'];
        $f = $a['faelle_kv'] ?? $vp + $vs + $vf + $folge; $aerzte = max(0.25, (float)($a['aerzte'] ?? 1)); $video = min($video, $vp);
        // Fälle nach der HZV: die erste Kennnummer, die vorkommt
        $hzv = 0; foreach ($s['faelle']['hzv'] as $m) if ($hzv === 0) $hzv = $z->n([$m]);
        $impfAlle = $z->n($s['impfungen']['ziffern']); $impf = max(0, $impfAlle - (int)($a['impf_hzv'] ?? 0));
        if (($a['faelle_kv'] ?? null) !== null && $f < $vp + $vs + $vf) $this->hinweise[] = 'Eingetragen sind ' . self::t($f) . ' Behandlungsfälle laut KV, in der Statistik stehen aber schon ' . self::t($vp + $vs + $vf) . ' Pauschalen. Bitte prüfen.';
        $krit = $this->kriterien($z, $vor, $f, $mitHzv || $hzv > 0); $erfuellt = count(array_filter($krit, static fn(array $k): bool => $k['stand'] === 'ja'));
        $offen = count(array_filter($krit, static fn(array $k): bool => $k['stand'] === 'offen'));
        $groesse = $f / $aerzte < $s['groesse']['unter'] ? 'klein' : ($f / $aerzte > $s['groesse']['ueber'] ? 'gross' : '');
        $stufe = fn(int $n): int => $n >= $s['stufen'][1] ? 1 : ($n >= $s['stufen'][0] ? 0 : -1);
        $faktor = $impf < $s['impfungen']['mindestens'] ? $s['impfungen']['faktor'] : 1;
        if ($faktor !== 1) $this->hinweise[] = 'Unter ' . $s['impfungen']['mindestens'] . ' Schutzimpfungen im Quartal kürzt die KV 03040 und 03043 um ' . self::zahl((1 - $faktor) * 100) . ' %.' . ($groesse !== '' ? ' Ob vorher oder nachher der Zu- oder Abschlag nach der Praxisgröße gerechnet wird, ist nicht geregelt.' : '');
        elseif ($mitHzv && ($a['impf_hzv'] ?? null) === null && $impfAlle > 0 && $impfAlle < 3 * $s['impfungen']['mindestens']) $this->hinweise[] = 'Zählen ohne die HZV-Patienten weniger als ' . $s['impfungen']['mindestens'] . ' Impfungen, kürzt die KV 03040 und 03043 um 40 %.';

        $punkte = [];       // je Posten, für den Videoabschlag
        foreach ($s['posten'] as $p) {
            if ($this->inDatei($p, $z)) continue;
            $n = isset($p['zaehler']) ? $z->n($p['zaehler'], $p['ohne_h'] ?? []) : 0; $hat = $anzahl[$p['basis'] ?? ''] ?? 0;
            switch ($p['art']) {
                case 'grund':
                    if ($hat === 0) break;
                    $dazu = $groesse === '' ? 0 : $p[$groesse]; $punkte[$p['id']] = $hat * ($p['punkte'] + $dazu) * $faktor;
                    $this->punkte($p, $punkte[$p['id']], [self::t($hat) . ' ' . $name[$p['basis']] . ' × ' . ($dazu === 0 ? $p['punkte'] : '(' . $p['punkte'] . ($dazu > 0 ? ' + ' : ' − ') . abs($dazu) . ')') . ' Punkte' . ($faktor === 1 ? '' : ' × ' . self::zahl($faktor)),
                        $dazu === 0 ? '' : ($dazu > 0 ? 'Zuschlag, weil mehr als ' . self::t($s['groesse']['ueber']) : 'Abschlag, weil weniger als ' . self::t($s['groesse']['unter'])) . ' Fälle je Arzt.']);
                    break;
                case 'fest': if ($hat > 0) $this->punkte($p, $hat * $p['punkte'], [self::t($hat) . ' ' . $name[$p['basis']] . ' × ' . $p['punkte'] . ' Punkte']); break;
                case 'zuschlag':
                    if ($hat === 0) break;
                    $vorq = ($p['vorquartal'] ?? false) === true; $k = $vorq ? ($a['krit_vor'] ?? null) : $erfuellt;
                    if ($k === null) { $this->fehlt($p, 'krit_vor', 'Erfüllte Voraussetzungen im Vorquartal'); break; }
                    $i = $stufe((int)$k); if ($i < 0) { $this->hinweise[] = $p['ziffer'] . ' gibt es erst ab ' . $s['stufen'][0] . ' erfüllten Voraussetzungen' . ($vorq ? ' im Vorquartal' : '') . '.'; break; }
                    $punkte[$p['id']] = $hat * $p['punkte'][$i];
                    $this->punkte(['ziffer' => $p['ziffern'][$i]] + $p, $punkte[$p['id']], [self::t($hat) . ' ' . $name[$p['basis']] . ' × ' . $p['punkte'][$i] . ' Punkte', ($i === 1 ? 'Höherer Zuschlag ab ' . $s['stufen'][1] : 'Zuschlag ab ' . $s['stufen'][0]) . ' Voraussetzungen; erfüllt ' . ($vorq ? 'waren im Vorquartal ' : 'sind ') . $k . '.']);
                    break;
                case 'video':
                    $x = array_sum(array_intersect_key($punkte, array_flip($p['von'])));
                    if ($video > 0 && $x > 0) $this->punkte($p, -$p['prozent'] / 100 * $video * $x / $vp, ['− ' . $p['prozent'] . ' % × ' . self::t($video) . ' Videofälle (88220) × ' . self::zahl($x / $vp) . ' Punkte', 'Näherung: alle Videofälle zählen als Fälle mit Versichertenpauschale.']);
                    break;
                case 'video_pauschale':
                    if ($video === 0) break;
                    if (($a['videoabschlag'] ?? true) !== true) { $this->aus[] = $p['name']; break; }
                    $je = $z->punkte($s['faelle']['VP'], $this->pw) / $vp;
                    $this->punkte($p, -$p['prozent'] / 100 * $video * $je, ['− ' . $p['prozent'] . ' % × ' . self::t($video) . ' Videofälle (88220) × ' . self::zahl($je) . ' Punkte (Durchschnitt der Versichertenpauschalen)']);
                    break;
                case 'napa':
                    if ($vp + $vs === 0) break;
                    if (!$this->an($p)) break;
                    $x = $vp * $p['punkte']['VP'] + $vs * $p['punkte']['VS']; $h = max(0, $p['hoechst'] - $p['hzv'] * $hzv);
                    $this->punkte($p, min($x, $h), [self::t($vp) . ' × ' . $p['punkte']['VP'] . ' + ' . self::t($vs) . ' × ' . $p['punkte']['VS'] . ' = ' . self::t($x) . ' Punkte', 'Höchstens ' . self::t($p['hoechst']) . ' − ' . self::t($hzv) . ' HZV-Fälle × ' . $p['hzv'] . ' = ' . self::t($h) . ' Punkte']);
                    break;
                case 'je':
                    $m = isset($p['minus']) ? $z->n($p['minus']) : 0;
                    if ($n - $m <= 0 || !$this->an($p)) break;
                    $this->punkte($p, ($n - $m) * $p['punkte'], [($m > 0 ? '(' . self::t($n) . ' − ' . self::t($m) . ')' : self::t($n)) . ' × ' . $p['punkte'] . ' Punkte']);
                    break;
                case 'je_fall':
                    $m = ($p['ohne_video'] ?? false) === true ? min($video, $f) : 0;
                    if ($f - $m > 0) $this->punkte($p, ($f - $m) * $p['punkte'], [($m > 0 ? '(' . self::t($f) . ' Behandlungsfälle − ' . self::t($m) . ' Videofälle)' : self::t($f) . ' Behandlungsfälle') . ' × ' . $p['punkte'] . ' Punkte']);
                    break;
                case 'labor':
                    $lab = $z->n($s['faelle']['hzv_labor']); $n = max(0, $f + $lab - $video); $bonus = $a['labor_bonus'] ?? null; $wert = $a['labor_fallwert'] ?? null;
                    if ($n === 0) break;
                    if ($bonus === null && $wert === null) { $this->fehlt($p, 'labor_fallwert', 'Laborfallwert laut Bescheid oder Bonus in Prozent'); break; }
                    $teil = $bonus !== null ? $bonus / 100 : max(0, min(1, ($p['null'] - $wert) / ($p['null'] - $p['voll']))); $quote = ($a['labor_quote'] ?? 100) / 100;
                    if ($teil * $quote <= 0) { $this->aus[] = $p['name'] . ' (0 %)'; break; }
                    $this->punkte($p, $n * $p['punkte'] * $teil * $quote, ['(' . self::t($f) . ' Fälle' . ($lab > 0 ? ' + ' . self::t($lab) . ' HZV-Fälle' : '') . ($video > 0 ? ' − ' . self::t($video) . ' Videofälle' : '') . ') × ' . $p['punkte'] . ' Punkte', 'Bonus ' . self::zahl($teil * 100) . ' %, Auszahlungsquote ' . self::zahl($quote * 100) . ' %']);
                    break;
                case 'sicherstellung':
                    $b = $this->sicherstellung($z); $k = count(array_filter($b, static fn(array $x): bool => $x['ja'])); $x = array_sum(array_map(static fn(string $g): int => $anzahl[$g], $s['sicherstellung']['faelle']));
                    if ($k >= 3 && $x > 0) $this->euro($p, $x, $p['id'] . '.' . $k, implode(' und ', array_map(static fn(string $g): string => $name[$g], $s['sicherstellung']['faelle'])), $k . ' von 4 Bereichen erbracht.');
                    break;
                case 'je_euro':
                    // Geriatrie: Basisassessment und Betreuungskomplex stehen meist im selben Kontakt, bezahlt wird je Kontakt einmal
                    if (($p['haeufigste'] ?? false) === true) $n = max(array_map(static fn(string $x): int => $z->n([$x], $p['ohne_h'] ?? []), $p['zaehler']));
                    if ($n > 0) $this->euro($p, $n, $p['id'], 'Leistungen'); break;
                case 'ohne_betrag': if (($n = $z->ohneBetrag($p['zaehler'])) > 0) $this->euro($p, $n, $p['id'], 'mal, in der Datei mit 0 €'); break;
                case 'zone': $n -= $z->n($p['minus']); if ($n > 0 && $this->an($p)) $this->euro($p, $n, $p['betrag'], 'Besuche ohne Wegepauschale'); break;
                case 'deckel_punkte':
                    $x = $z->punkte($p['zaehler'], $this->pw); $h = $p['punkte'] * ($p['je'] === 'arzt' ? $aerzte : $f);
                    if ($x > $h) $this->punkte($p, $h - $x, ['In der Datei ' . self::zahl($x) . ' Punkte, höchstens ' . self::zahl($h)]);
                    break;
                case 'deckel_euro':
                    $x = $z->summe($p['zaehler']); $h = (int)round($this->nano($p['betrag']) * $aerzte);
                    if ($x > $h) $this->dazu($p, $h - $x, ['In der Datei ' . Zahl::euro($x) . ', höchstens ' . Zahl::euro($h)], [$p['betrag']]);
                    break;
            }
        }
        $zw = array_sum(array_column($this->posten, 'betrag'));
        $satz = 'vk.' . (($a['einwilligung'] ?? false) === true ? 'mit' : 'ohne'); $vk = $this->betrag($satz)['wert'];
        $ti = $this->ti($aerzte); $pw = Regelstand::betraege($s)['punktwert'];
        if ($this->betrag('punktwert')['eigen'] === false && $pw['hinweis'] !== '') $this->hinweise[] = 'Punktwert ' . self::punktwert($this->pw) . ': ' . $pw['hinweis'];
        if ($vor !== null && ($x = $vor->n($s['folgequartal']['von'])) > 0 && ($n = $z->n($s['folgequartal']['ziffern'])) > $x * $s['folgequartal']['prozent'] / 100) {
            $this->hinweise[] = '03110 zahlt die KV höchstens zu ' . $s['folgequartal']['prozent'] . ' % der 03100 des Vorquartals, hier ' . self::t((int)floor($x * $s['folgequartal']['prozent'] / 100 + 1e-9)) . ' von ' . self::t($n) . '. Diese Kürzung ist nicht eingerechnet.';
        }
        $je = static fn(string $basis, int $i): int => array_sum(array_map(static fn(array $p): int => $p['art'] === 'zuschlag' && $p['basis'] === $basis ? $p['punkte'][$i] : 0, $s['posten']));
        if ($vp + $vs > 0 && $stufe($erfuellt + $offen) > $stufe($erfuellt)) $this->hinweise[] = ($offen === 1 ? 'Eine Voraussetzung ist' : $offen . ' Voraussetzungen sind') . ' noch offen und ' . ($offen === 1 ? 'zählt' : 'zählen') . ' nicht mit. Der Zuschlag kann deshalb höher sein.';
        $jetzt = $stufe($erfuellt); $naechste = $jetzt + 1; $mehr = null;
        if ($krit && $naechste <= 1 && !array_intersect(['03041', '03042', '03044', '03045'], $this->datei)) $mehr = ['ab' => $s['stufen'][$naechste], 'betrag' => (int)round(($vp * ($je('VP', $naechste) - ($jetzt < 0 ? 0 : $je('VP', $jetzt))) + $vs * ($je('VS', $naechste) - ($jetzt < 0 ? 0 : $je('VS', $jetzt)))) * $this->pw)];
        return ['posten' => $this->posten, 'fehlt' => $this->fehlt, 'fragen' => $this->fragen, 'da' => $this->da, 'aus' => $this->aus, 'datei' => array_values(array_unique($this->datei)), 'hinweise' => $this->hinweise, 'zwischensumme' => $zw, 'vk_satz' => $vk, 'vk' => self::abzug($zw, $vk), 'ti' => $ti, 'dazu' => $zw + self::abzug($zw, $vk) + ($ti['betrag'] ?? 0),
            'faelle' => ['n' => $f, 'kv' => ($a['faelle_kv'] ?? null) !== null, 'vp' => $vp, 'vs' => $vs, 'vf' => $vf], 'kriterien' => $krit, 'erfuellt' => $erfuellt, 'offen' => $offen, 'stufe' => $jetzt, 'mehr' => $mehr, 'bereiche' => $this->sicherstellung($z), 'je_fall' => array_map(static fn(string $g): string => $name[$g], $s['sicherstellung']['faelle'] ?? [])];
    }

    /** @return list<array<string,mixed>> stand ja|nein|offen; knapp = höchstens „knapp“ Prozentpunkte neben der Schwelle */
    private function kriterien(Zaehler $z, ?Zaehler $vor, int $f, bool $mitHzv): array {
        $aus = []; $a = $this->a;
        foreach ($this->s['kriterien'] as $k) {
            $x = ['nr' => $k['nr'], 'kurz' => $k['kurz'], 'hinweis' => $k['hinweis'] ?? '', 'ziffern' => $k['ziffern'], 'art' => $k['art'] ?? '', 'stand' => 'offen', 'knapp' => false, 'zaehler' => null, 'schwelle' => null, 'anteil' => null, 'noch' => 0, 'reicht' => null, 'weil' => '', 'feld' => ''];
            if ($x['art'] === 'zirkel') {
                foreach (['in diesem Quartal' => $z, 'im Vorquartal' => $vor] as $wann => $d) if ($d !== null && $x['stand'] !== 'ja' && $d->n($k['ziffern']) > 0) { $x['stand'] = 'ja'; $x['weil'] = '99340 steht ' . $wann . ' in der Statistik.'; }
                if ($x['stand'] === 'ja') { $aus[] = $x; continue; }
                if (($a['bag'] ?? false) === true) [$x['stand'], $x['weil']] = ['ja', 'Zusammenarbeit laut Einstellung.'];
                elseif (($a['zirkel'] ?? null) === null) [$x['weil'], $x['feld']] = ['99340 steht nicht in der Statistik. Teilnahme an einem Qualitätszirkel in diesem oder dem Vorquartal?', 'zirkel'];
                else [$x['stand'], $x['weil']] = [$a['zirkel'], $a['zirkel'] === 'ja' ? 'Qualitätszirkel laut Ihrer Angabe. Dafür gehört die 99340 einmal in die Abrechnung.' : 'Kein Qualitätszirkel laut Ihrer Angabe.'];
            } elseif ($x['art'] === 'randzeiten') {
                if (($a['randzeiten'] ?? null) === null) [$x['weil'], $x['feld']] = ['Sind solche Zeiten der KV gemeldet?', 'randzeiten'];
                else [$x['stand'], $x['weil']] = [$a['randzeiten'], $a['randzeiten'] === 'ja' ? 'Der KV gemeldet laut Ihrer Angabe.' : 'Nicht gemeldet laut Ihrer Angabe.'];
            } else {
                $s = is_array($k['schwelle']) ? $k['schwelle'][$this->q[5]] : $k['schwelle']; $n = $z->n($k['ziffern']); $x['schwelle'] = $s;
                $fehlt = isset($k['abzug']) && $mitHzv && $n > 0 && ($a[$k['abzug']] ?? null) === null;
                if (isset($k['abzug'])) $n = max(0, $n - (int)($a[$k['abzug']] ?? 0));
                $x['zaehler'] = $n;
                if ($f > 0) {
                    $x['anteil'] = $n / $f * 100; $x['noch'] = max(0, self::auf($s * $f) - $n); $ja = $n * 100 >= $s * $f;
                    $x['stand'] = $ja ? 'ja' : 'nein'; $x['knapp'] = abs($x['anteil'] - $s) <= $this->s['knapp'] + 1e-9; $x['reicht'] = $ja && $s > 0 ? (int)floor($n * 100 / $s + 1e-9) : null;
                    if ($fehlt && $ja) [$x['stand'], $x['knapp'], $x['weil'], $x['feld']] = ['offen', false, 'Erfüllt nur, wenn nicht zu viele davon HZV-Patienten waren.', $k['abzug']];
                    elseif ($fehlt) $x['weil'] = 'Impfungen von HZV-Patienten sind noch mitgezählt.';
                } else $x['weil'] = 'Es stehen keine Fälle in der Statistik.';
            }
            $aus[] = $x;
        }
        return $aus;
    }
    /** Aufrunden von Hundertsteln */
    private static function auf(int|float $n): int { return (int)ceil($n / 100 - 1e-9); }

    /** @return list<array{name:string, n:int, mindestens:int, ja:bool, ziffern:list<string>}> */
    private function sicherstellung(Zaehler $z): array {
        return array_map(static fn(array $b): array => ['name' => $b['name'], 'n' => $n = $z->n($b['ziffern']), 'mindestens' => $b['mindestens'], 'ja' => $n >= $b['mindestens'], 'ziffern' => $b['ziffern']], $this->s['sicherstellung']['bereiche'] ?? []);
    }
    private function ti(float $aerzte): array {
        $t = $this->s['ti']; $f = $this->a['ti_fehlt'] ?? null; $aus = ['betrag' => null, 'weg' => '', 'feld' => ''];
        if ($aerzte > $t['aerzte']) return ['weg' => 'Der Betrag ist nur für Praxen mit bis zu ' . $t['aerzte'] . ' Ärzten belegt.'] + $aus;
        if ($f === null) return ['feld' => 'ti_fehlt'] + $aus;
        $b = $this->nano('ti'); $x = $t['anteil'][min(2, (int)$f)];
        return ['betrag' => (int)round($t['monate'] * $b * $x), 'weg' => $t['monate'] . ' Monate × ' . Zahl::euro($b) . ($x == 1 ? '' : ' × ' . self::zahl($x * 100) . ' %, weil Anwendungen fehlen'), 'feld' => ''];
    }

    // ---- HZV
    private function hzv(array $zeilen): array {
        $je = [];
        foreach ($zeilen as $z) $je[Gruppen::stamm($z['vertrag'])][] = $z;
        $a = $this->a; $aus = []; $c = []; $k = []; $e = []; $hin = [];
        foreach (array_intersect_key($this->s['vertraege'], $je) as $v => $x) {
            $z = new Zaehler($je[$v], true); $e[$v] = $a["e.$v"] ?? null;
            $stufen = $this->stufen($x);
            $teile = array_map(static fn(int $i): ?int => $a["k$i.$v"] ?? null, $stufen ? range(1, count($stufen)) : []);
            $k[$v] = $stufen ? (in_array(null, $teile, true) ? null : array_sum($teile)) : ($a["k.$v"] ?? null);
            $c[$v] = $a["c.$v"] ?? $z->n($x['chroniker']);
            if ($k[$v] !== null && $c[$v] > $k[$v]) { $hin[$v][] = 'Es stehen mehr Chronikerpauschalen (' . self::t($c[$v]) . ') da als Patienten mit Kontakt (' . self::t($k[$v]) . '). Gerechnet ist mit ' . self::t($k[$v]) . '.'; $c[$v] = $k[$v]; }
            $n = $z->n($x['kontakte']);
            if ($k[$v] !== null && $n > 0 && $k[$v] > $n) $hin[$v][] = 'Eingetragen sind ' . self::t($k[$v]) . ' Patienten mit Kontakt, die ' . implode(', ', $x['kontakte']) . ' steht aber nur ' . Zahl::mal($n) . ' in der Datei. Bitte prüfen.';
            if ($k[$v] !== null && $e[$v] !== null && $k[$v] > $e[$v]) $hin[$v][] = 'Eingetragen sind mehr Patienten mit Kontakt als Eingeschriebene. Bitte prüfen.';
        }
        foreach (array_intersect_key($this->s['vertraege'], $je) as $v => $x) {
            $z = new Zaehler($je[$v], true); $this->posten = $this->fehlt = $this->aus = $this->datei = $this->fragen = $this->da = []; $this->hinweise = $hin[$v] ?? []; $gez = [];
            foreach ($x['posten'] as $p) {
                $p += ['ziffer' => '', 'gruppe' => $x['name'], 'quelle' => $x['quelle'], 'sicher' => 'belegt']; $key = "$v.{$p['id']}";
                $this->schon = 0;
                if ($p['ziffer'] !== '' && ($da = $z->summe([$p['ziffer']])) > 0) {
                    $this->da[$p['id']] = $da;
                    if (!in_array($p['art'], ['k', 'c'], true) || $k[$v] === null) {
                        $this->datei[] = $p['ziffer'];
                        if (in_array($p['ziffer'], $x['kontakte'], true)) { $this->hinweise[] = 'Die ' . $p['ziffer'] . ' steht mit Betrag in der Datei, womöglich je Kontakt. Bezahlt wird sie einmal je Patient und Quartal. Mit der Zahl der Patienten rechnet Praxisherz das richtig.'; $this->fehlt($p, $this->stufen($x) ? "k1.$v" : "k.$v", 'Patienten mit Kontakt', $z->n($x['kontakte'])); }
                        continue;
                    }
                    $this->schon = $da;
                }
                $std = 0;
                if (isset($p['schalter'])) {
                    if (in_array($p['schalter'], ['verah', 'pcm'], true)) {
                        if ($this->wert($n = $p['schalter'] . '_std', (string)$v) === null) { $this->frage($p, $n); continue; }
                        $std = $this->stunden($p['schalter'], (string)$v); $mindest = $p['stunden'] ?? (is_array($p['betrag']) ? 19 : (isset($p['deckel']) ? 19 : 1));
                        if ($std < $mindest) { $this->aus[] = $p['name'] . ($std > 0 ? ' (erst ab ' . $mindest . ' Stunden)' : ''); continue; }
                    } elseif ($this->wert($p['schalter'], (string)$v) === null) { $this->frage($p, $p['schalter']); continue; }
                    elseif (!$this->schalter($p['schalter'], $x['angaben'], (string)$v)) { $this->aus[] = $p['name']; continue; }
                }
                $stufe = fn(array $liste): string => (string)max(array_filter(array_map('intval', array_keys($liste)), static fn(int $h): bool => $h <= $std));
                switch ($p['art']) {
                    case 'e':
                        if (isset($p['je'])) { $n = array_sum(array_intersect_key($gez, array_flip($p['je']))); if ($e[$v] === null) { $this->fehlt($p, "e.$v", 'Eingeschriebene'); break; } if ($n > 0) $this->euro($p, $n, $key, 'Zuschläge P1b und P1c'); elseif ($this->wert('verah_std', (string)$v) === null) $this->frage($p, 'verah_std'); else $this->aus[] = $p['name']; break; }
                        if ($e[$v] === null) { $this->fehlt($p, "e.$v", 'Eingeschriebene'); break; }
                        $h = isset($p['deckel']) ? (int)$p['deckel'][$stufe($p['deckel'])] : PHP_INT_MAX; $gez[$p['id']] = min($e[$v], $h);
                        $this->euro($p, min($e[$v], $h), is_array($p['betrag']) ? $key . '.' . $stufe($p['betrag']) : $key, 'Eingeschriebene', $h < PHP_INT_MAX ? 'Höchstens ' . self::t($h) . ' bei ' . $std . ' Stunden.' : '');
                        break;
                    case 'k':
                        if ($k[$v] === null) { $this->fehlt($p, is_array($p['betrag']) ? "k1.$v" : ($this->stufen($x) ? "k1.$v" : "k.$v"), 'Patienten mit Kontakt', $z->n($x['kontakte'])); break; }
                        if (is_array($p['betrag'])) {
                            $sum = 0; $weg = []; $i = 0; $eigen = [];
                            foreach (array_keys($p['betrag']) as $name) { $n = $a['k' . ++$i . ".$v"]; $b = $this->nano("$key.$name"); $eigen[] = "$key.$name"; $sum += $n * $b; $weg[] = self::t($n) . ' × ' . Zahl::euro($b) . ' (' . $name . ')'; }
                            if ($sum > 0) $this->dazu($p, $sum, $weg, $eigen);
                        } elseif ($p['betrag'] === null) { $b = (int)round($this->wert($p['schalter'], (string)$v) * Zahl::EURO); if ($k[$v] > 0) $this->dazu($p, $k[$v] * $b, [self::t($k[$v]) . ' Patienten mit Kontakt × ' . Zahl::euro($b)]); }
                        else $this->euro($p, $k[$v], $key, 'Patienten mit Kontakt');
                        break;
                    case 'c':
                        if ($k[$v] === null) { $this->fehlt($p, $this->stufen($x) ? "k1.$v" : "k.$v", 'Patienten mit Kontakt', $z->n($x['kontakte'])); break; }
                        $n = $c[$v]; $dazu = ''; $alle = array_sum($c);
                        if (isset($p['alle_vertraege']) && $alle > $p['alle_vertraege']) { $n = (int)floor($n * $p['alle_vertraege'] / $alle); $dazu = 'Höchstens ' . $p['alle_vertraege'] . ' über alle Verträge, anteilig gekürzt.'; }
                        $this->euro($p, $n, $key, 'Chroniker', $dazu);
                        break;
                    case 'je':
                        $n = ($p['ohne_betrag'] ?? false) ? $z->ohneBetrag($p['zaehler']) : $z->n($p['zaehler']); $dazu = '';
                        if ($n === 0) break;
                        if (isset($p['anteil'])) {
                            if ($k[$v] === null) { $this->fehlt($p, $this->stufen($x) ? "k1.$v" : "k.$v", 'Patienten mit Kontakt', $z->n($x['kontakte'])); break; }
                            $h = (int)floor(($k[$v] + (int)($a["g.$v"] ?? 0)) * $p['anteil'] / 100); if ($h < $n) { $n = $h; $dazu = 'Höchstens ' . $p['anteil'] . ' % der Grundpauschalen.'; }
                        }
                        if (isset($p['je_patient']) && $k[$v] !== null && $n > $p['je_patient'] * $k[$v]) { $n = $p['je_patient'] * $k[$v]; $dazu = 'Höchstens ' . $p['je_patient'] . ' je Patient.'; }
                        $this->euro($p, $n, $key, 'Leistungen', $dazu);
                        break;
                    case 'angabe': if (($n = (int)($a["{$p['feld']}.$v"] ?? 0)) > 0) $this->euro($p, $n, $key, 'laut Ihrer Angabe'); break;
                }
            }
            if (isset($x['warnung']) && $z->summe($x['warnung']['ziffern']) > 0) $this->hinweise[] = $x['warnung']['text'];
            $aus[$v] = ['name' => $x['name'], 'stand' => $x['stand'], 'quelle' => $x['quelle'], 'posten' => $this->posten, 'fehlt' => $this->fehlt, 'fragen' => $this->fragen, 'da' => $this->da, 'aus' => $this->aus, 'datei' => $this->datei, 'hinweise' => $this->hinweise, 'summe' => $su = array_sum(array_column($this->posten, 'betrag')), 'satz' => $this->satz((string)$v), 'abzug' => self::abzug($su, $this->satz((string)$v)), 'mit_datei' => -self::abzug($su + array_sum(array_column($je[$v], 'summe')), $this->satz((string)$v))];
        }
        // Ein Satz für alle Verträge: von der Summe gerechnet; hat ein Vertrag einen eigenen, je Vertrag
        $summe = array_sum(array_column($aus, 'summe')); $satz = count($x = array_unique(array_column($aus, 'satz'))) === 1 ? $x[0] : (count($x) === 0 ? $this->satz('') : null); $abzug = $satz === null ? array_sum(array_column($aus, 'abzug')) : self::abzug($summe, $satz);
        return ['vertraege' => $aus, 'ohne' => array_map('strval', array_keys(array_diff_key($je, $this->s['vertraege']))), 'summe' => $summe, 'satz' => $satz, 'abzug' => $abzug, 'abzug_alles' => $satz === null ? -array_sum(array_column($aus, 'mit_datei')) : null, 'dazu' => $summe + $abzug];
    }
    /** Verwaltungskosten in Prozent: eigener Satz des Vertrags, sonst der des Landes */
    private function satz(string $v): float { $k = 'abzug.' . (($this->a['verband'] ?? false) === true ? 'mitglied' : 'andere'); $k = isset($this->s['betraege']["$v.$k"]) ? "$v.$k" : $k; return isset($this->s['betraege'][$k]) ? (float)$this->betrag($k)['wert'] : 0.0; }
    /** Altersstufen der Grundpauschale (BKK), sonst leer @return list<string> */
    public static function stufen(array $vertrag): array { foreach ($vertrag['posten'] as $p) if ($p['art'] === 'k' && is_array($p['betrag'])) return array_map('strval', array_keys($p['betrag'])); return []; }
    /** Wochenstunden, wenn die Meldung schon zählt: ab dem Quartal nach der Meldung */
    private function stunden(string $wer, string $v): int { $seit = $this->a[$wer . '_seit'] ?? ''; return $seit !== '' && $seit >= $this->q ? 0 : (int)$this->wert($wer . '_std', $v); }
    /** Dauerhafte Angabe; die Antwort für einen einzelnen Vertrag („psycho.TK_HZV“) geht vor */
    private function wert(string $n, string $v = ''): mixed { return ($v === '' ? null : ($this->a["$n.$v"] ?? null)) ?? $this->a[$n] ?? null; }
    /** @param array<string,array> $angaben eigene Angaben des Vertrags */
    private function schalter(string $n, array $angaben = [], string $v = ''): bool { $w = $this->wert($n, $v); return match ($angaben[$n]['art'] ?? 'ja') { 'wahl' => (int)$w >= $angaben[$n]['mindestens'], 'komma' => (float)$w > 0, default => $w === true }; }

    // ---- Gemeinsames
    /** Schalter der Praxis; nie beantwortet steht der Posten unter „fragen“, mit nein beantwortet unter „aus“ */
    private function an(array $p): bool {
        if (!isset($p['schalter']) || $this->schalter($p['schalter'])) return true;
        if ($this->wert($p['schalter']) === null) { $this->frage($p, $p['schalter']); return false; }
        $this->aus[] = $p['name'] . ($p['ziffer'] !== '' ? ' (' . $p['ziffer'] . ')' : '');
        return false;
    }
    private function inDatei(array $p, Zaehler $z): bool {
        if (in_array($p['art'], ['ohne_betrag', 'zone', 'video', 'video_pauschale', 'deckel_punkte', 'deckel_euro'], true)) return false;
        $selbst = $p['ziffern'] ?? [$p['ziffer']];
        foreach ($selbst as $n) if (($x = $z->summe([$n])) > 0) { $this->datei[] = $n; $this->da[$p['id']] = ($this->da[$p['id']] ?? 0) + $x; }
        return isset($this->da[$p['id']]);
    }
    private function betrag(string $k): array { return Regelstand::betrag($this->s, $k, $this->eigene, $this->q); }
    private function nano(string $k): int { return (int)round((float)$this->betrag($k)['wert'] * Zahl::EURO); }
    private static function abzug(int $summe, float $prozent): int { return -(int)round($summe * $prozent / 100); }

    private function punkte(array $p, float $punkte, array $weg): void {
        $this->dazu($p, (int)round($punkte * $this->pw), [...$weg, self::zahl($punkte) . ' Punkte × ' . self::punktwert($this->pw) . ' Punktwert'], ['punktwert'], $punkte);
    }
    private function euro(array $p, int $n, string $schluessel, string $was, string $dazu = ''): void {
        if ($n <= 0) return;
        if ($this->betrag($schluessel)['wert'] === null) { $this->fehlt($p, 'betrag:' . $schluessel, 'Betrag je Leistung'); return; }
        $b = $this->nano($schluessel);
        $this->dazu($p, $n * $b, [self::t($n) . ' ' . $was . ' × ' . Zahl::euro($b), $dazu], [$schluessel]);
    }
    /** @param list<string> $betraege Schlüssel der benutzten Beträge */
    private function dazu(array $p, int $betrag, array $weg, array $betraege = [], ?float $punkte = null): void {
        if ($betrag === 0) return;
        if ($this->schon > 0) { $betrag -= $this->schon; $weg[] = 'abzüglich ' . Zahl::euro($this->schon) . ', die schon in der Statistik stehen'; $this->schon = 0; if ($betrag === 0) { $this->datei[] = $p['ziffer']; return; } }
        $eigen = []; $sicher = array_search($p['sicher'], Regelstand::SICHER, true); $hinweis = [$p['hinweis'] ?? ''];
        $stand = $p['mit_stand'] ?? '';
        foreach ($betraege as $k) {
            $b = $this->betrag($k); if (!$b['eigen'] && $stand === '') $stand = $this->s['betraege'][$k]['mit_stand'] ?? ''; $v = Regelstand::betraege($this->s)[$k];
            if ($b['eigen']) $eigen[] = $v['name'] . ': eigener Betrag seit ' . Quartal::name($b['ab']) . '.';
            elseif ($k !== 'punktwert') { $sicher = max($sicher, array_search($v['sicher'], Regelstand::SICHER, true)); $hinweis[] = $v['hinweis']; }
        }
        $this->posten[] = ['id' => $p['id'], 'gruppe' => $p['gruppe'], 'ziffer' => $p['ziffer'], 'name' => $p['name'], 'betrag' => $betrag, 'punkte' => $punkte, 'weg' => array_values(array_filter($weg)), 'hinweis' => implode(' ', array_unique(array_filter([...$hinweis, ...$eigen]))), 'sicher' => Regelstand::SICHER[$sicher], 'quelle' => $p['quelle'], 'eigen' => $eigen !== [], 'mit_stand' => $eigen === [] ? $stand : ''];
    }
    /** Ein Feld, das mehrere Posten brauchen, steht einmal da */
    private function fehlt(array $p, string $feld, string $was, int $hoechstens = 0): void {
        foreach ($this->fehlt as &$x) if ($x['feld'] === $feld) { $x['fuer'][] = $p['name']; $x['ids'][] = $p['id']; return; }
        unset($x);
        $this->fehlt[] = ['feld' => $feld, 'was' => $was, 'ziffer' => $p['ziffer'], 'fuer' => [$p['name']], 'ids' => [$p['id']], 'hoechstens' => $hoechstens];
    }
    /** Ja/Nein-Frage, die noch niemand beantwortet hat; je Frage alle Posten, die daran hängen */
    private function frage(array $p, string $feld): void { $this->fragen[$feld]['fuer'][] = $p['name']; $this->fragen[$feld]['ids'][] = $p['id']; }
    private static function punktwert(int $pw): string { return rtrim(rtrim(number_format($pw / Zahl::EURO, 6, ',', '.'), '0'), ',') . "\u{A0}€"; }
    private static function t(int $n): string { return Zahl::tausend($n); }
    /** Höchstens zwei Nachkommastellen, ohne unnötige Nullen; Minus als Zeichen */
    private static function zahl(int|float $x): string { $t = number_format(abs($x), 2, ',', '.'); if (str_contains($t, ',')) $t = rtrim(rtrim($t, '0'), ','); return ($x < 0 ? '−' : '') . $t; }
}
