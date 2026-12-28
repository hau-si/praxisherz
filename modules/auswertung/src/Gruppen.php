<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Ziffern verstehen: Gruppe, Kurzname, Vertragsname, Bezugsziffern. Alles aus den gewählten Paketen, Gruppen auch von der Praxis geändert. Was kein Muster trifft, heißt „Sonstige“.
 * Muster: „03230“ (auch mit Buchstaben dahinter), „03220H“ (genau diese), „03001-03005“, „89*“. Bei der HZV zählen führende Nullen nicht (1410 = 01410), je Vertrag eigene Muster gehen vor.
 */
final class Gruppen {
    public const SONSTIGE = 'sonstige';
    /** @var array<string, array{name:string, still:bool, muster:list<array{0:string,1:string,2:string}>}> Gruppe → Muster [Bereich, Vertrag oder *, Muster] */
    public array $gruppen = [];
    private ?array $fach;
    /** @var array<string,array> Vertrag → Paket */
    private array $hzv;
    /** @var array<string,string> */
    private array $gemerkt = [];

    public function __construct(?string $fach = null, ?string $land = null, ?array $eigene = null) {
        ['bund' => $this->fach, 'hzv' => $this->hzv] = Regelwerk::statistik($fach ?? Einst::fach(), $land ?? Einst::land());
        $this->gruppen = $fach . $land === '' && $eigene === null ? Merken::je('gruppen', fn(): array => $this->mitEigenen((array)Einst::lesen('gruppen', []))) : $this->mitEigenen($eigene ?? (array)Einst::lesen('gruppen', []));
    }
    /** Die der Pakete mit denen, die die Praxis geändert hat */
    private function mitEigenen(array $eigene): array {
        $aus = $this->vorgabe();
        foreach ($eigene as $id => $g) {
            if (!is_array($g)) continue;
            if (($g['weg'] ?? false) === true) { unset($aus[$id]); continue; }
            $aus[(string)$id] = ['name' => (string)$g['name'], 'still' => ($g['still'] ?? false) === true, 'muster' => $g['muster']];
        }
        return $aus;
    }

    /** Gruppen, wie die Pakete sie mitbringen. */
    public function vorgabe(): array {
        $aus = [];
        foreach (['' => $this->fach] + $this->hzv as $v => $p) foreach ($p['leistungsgruppen'] ?? [] as $g) {
            $aus[$g['id']] ??= ['name' => $g['name'], 'still' => ($g['still'] ?? false) === true, 'muster' => []];
            foreach ($g['ebm'] ?? [] as $m) $aus[$g['id']]['muster'][] = ['ebm', '*', $m];
            foreach ($g['goae'] ?? [] as $m) $aus[$g['id']]['muster'][] = ['goae', '*', $m];
            foreach ($g['hzv'] ?? [] as $m) $aus[$g['id']]['muster'][] = ['hzv', $v, $m];
        }
        return $aus;
    }

    /** Vertrag ohne Fassung: BEISPIEL_HZV_S15 → BEISPIEL_HZV */
    public static function ohneFassung(string $vertrag): string { return (string)preg_replace('/_S\d{1,3}$/D', '', $vertrag); }
    /**
     * Vertrag ohne Fassung und unter der Kennung des Pakets. Bei einem Vertrag, dessen Kennung in T2med nicht belegt ist, nennt das Paket Wörter („zuordnung“). Besteht ein sonst unbekannter Name nur aus ihnen,
     * den Teilen der Kennung im Paket, HZV und dem eigenen Land, ist es dieser Vertrag. Steht irgendetwas anderes dabei, bleibt er, wie er heißt: Sonst gälten für einen fremden Vertrag falsche Beträge.
     */
    public static function stamm(string $vertrag): string { return Merken::je("stamm:$vertrag", static fn(): string => self::finden($vertrag)); }
    private static function finden(string $vertrag): string {
        $v = self::ohneFassung($vertrag); $gross = self::gross($v); $wort = false; $teile = array_filter(preg_split('/[^A-Z0-9]+/', $gross) ?: [], static fn(string $t): bool => $t !== '');
        // Zwei Buchstaben stehen zufällig in vielen Namen: Sie müssen allein stehen
        $drin = static fn(string $x): bool => strlen($x) < 3 ? in_array($x, $teile, true) : str_contains($gross, $x);
        foreach (Pakete::woerter() as $x) $wort = $wort || $drin($x);
        if (!$wort) return $v;      // fast immer: ohne Blick in die Einstellungen
        $land = (string)Einst::land(); $fach = (string)Einst::fach(); $l = Pakete::zuordnung($land, $fach);
        if (!$l || isset(Pakete::vertraege($land, $fach)[$v])) return $v;
        $da = array_keys(array_filter($l, static fn(array $w): bool => array_filter($w, $drin) !== []));
        if (count($da) !== 1) return $v;
        $erlaubt = array_unique(['HZV', substr($land, 0, 2), ...preg_split('/[^A-Z]+/', self::gross(Einst::landName()), -1, PREG_SPLIT_NO_EMPTY) ?: [], ...$l[$da[0]], ...explode('_', (string)$da[0])]); usort($erlaubt, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($teile as $teil) if (!preg_match('/^(' . implode('|', array_map(preg_quote(...), $erlaubt)) . ')+$/D', $teil)) return $v;
        return (string)$da[0];
    }
    /** „Württemberg“ → „WUERTTEMBERG“ */
    private static function gross(string $t): string { return strtoupper(strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'AE', 'Ö' => 'OE', 'Ü' => 'UE', 'ß' => 'ss'])); }
    public function vertrag(string $vertrag): string { return (string)($this->hzv[self::stamm($vertrag)]['name'] ?? $vertrag); }
    public static function schluessel(string $bereich, string $ziffer): string {
        if ($bereich !== 'hzv') return $ziffer;
        $o = ltrim($ziffer, '0');
        return $o === '' ? '0' : $o;
    }
    /** Trifft ein Muster? 0 = nein, sonst je genauer desto höher. */
    private static function treffer(string $bereich, string $ziffer, string $muster): int {
        $z = self::schluessel($bereich, $ziffer);
        if (str_ends_with($muster, '*')) return str_starts_with($z, self::schluessel($bereich, substr($muster, 0, -1))) ? 1 : 0;
        $ohne = preg_match('/^(\d+)[A-Za-z]{1,2}$/D', $z, $m) ? $m[1] : $z;
        if (preg_match('/^(\d+)-(\d+)$/D', $muster, $m)) {
            if (!ctype_digit($ohne)) return 0;
            if ($bereich !== 'hzv' && strlen($ohne) !== strlen($m[1])) return 0;
            return (int)$ohne >= (int)$m[1] && (int)$ohne <= (int)$m[2] ? 2 : 0;
        }
        $m = self::schluessel($bereich, $muster);
        return $z === $m ? 4 : ($ohne === $m ? 3 : 0);
    }

    public function gruppe(string $bereich, string $vertrag, string $ziffer): string {
        $s = "$bereich\t$vertrag\t$ziffer";
        if (isset($this->gemerkt[$s])) return $this->gemerkt[$s];
        $beste = 0; $aus = self::SONSTIGE; $stamm = self::stamm($vertrag);
        foreach ($this->gruppen as $id => $g) foreach ($g['muster'] as [$b, $v, $m]) {
            if ($b !== $bereich || ($v !== '*' && $v !== $vertrag && $v !== $stamm)) continue;
            $t = self::treffer($bereich, $ziffer, $m);
            if ($t > 0 && $v !== '*') $t += 10;
            if ($t > $beste) { $beste = $t; $aus = (string)$id; }
        }
        return $this->gemerkt[$s] = $aus;
    }
    public function gruppenname(string $id): string { return $this->gruppen[$id]['name'] ?? 'Sonstige'; }
    /** Kennnummern ohne Betrag: keine Hinweise. */
    public function still(string $id): bool { return $this->gruppen[$id]['still'] ?? false; }

    /** Name aus dem Verzeichnis dieses Vertrags bzw. des Fachs; null = steht dort nicht */
    public function bekannt(string $bereich, string $vertrag, string $ziffer): ?string {
        return $bereich === 'goae' ? null : (($bereich === 'hzv' ? $this->hzv[self::stamm($vertrag)] ?? null : $this->fach)['namen'][self::schluessel($bereich, $ziffer)] ?? null);
    }
    /** Kurzname, bei der HZV nur aus dem Paket dieses Vertrags; sonst der Text der Datei (gekürzt). */
    public function name(string $bereich, string $vertrag, string $ziffer, string $text, int $laenge = 60): string {
        if (($n = $this->bekannt($bereich, $vertrag, $ziffer)) !== null) return $n;
        if ($text === '') return 'Ziffer ' . $ziffer;
        return mb_strlen($text) > $laenge ? rtrim(mb_substr($text, 0, $laenge - 1)) . '…' : $text;
    }

    /** Bezug der Änderungen: bei EBM die Versichertenpauschalen, bei HZV die Arztkontakte (0000) desselben Vertrags, bei Privat keiner. */
    public function istBezug(string $bereich, string $vertrag, string $ziffer): bool {
        foreach ($bereich === 'ebm' ? ($this->fach['fallziffern'] ?? []) : ($bereich === 'hzv' ? ($this->hzv[self::stamm($vertrag)]['kontakte'] ?? []) : []) as $m) if (self::treffer($bereich, $ziffer, $m) > 0) return true;
        return false;
    }
    /** Ziffern der Arztkontakte zum Anzeigen, „ (0000)“; ohne Vertrag alle, ohne Paket leer. */
    public function kontakte(string $vertrag = ''): string {
        $l = array_unique(array_merge(...array_values(array_map(static fn(array $p): array => $p['kontakte'] ?? [], $vertrag === '' ? $this->hzv : array_filter([$this->hzv[self::stamm($vertrag)] ?? null])))));
        return $l ? ' (' . implode(', ', $l) . ')' : '';
    }
    /** Paare, deren Verhältnis eine Frage wert ist. @return list<array{0:string,1:string}> */
    public function verwandt(string $bereich, string $vertrag = ''): array { return ($bereich === 'ebm' ? $this->fach : ($bereich === 'hzv' ? $this->hzv[self::stamm($vertrag)] ?? null : null))['verwandt'] ?? []; }
    /** Woher die Zuordnung kommt; gleiche Sätze einmal. @return array<string,string> */
    public function belege(): array {
        $je = []; foreach ($this->hzv as $p) if (($p['beleg'] ?? '') !== '') $je[$p['beleg']][] = $p['name'];
        return array_filter([$this->fach['fachname'] ?? '' => $this->fach['beleg'] ?? '']) + array_flip(array_map(static fn(array $n): string => 'HZV ' . implode(', ', $n), $je));
    }

    // ---- Bearbeiten als Text: je Zeile „EBM: 03001-03005, 03230“, „HZV: …“, „HZV BEISPIEL_HZV: …“, „Privat: …“
    public static function alsText(array $muster): string {
        $z = [];
        foreach ($muster as [$b, $v, $m]) $z[Statistik::BEREICHE[$b] . ($v === '*' ? '' : ' ' . $v)][] = $m;
        return implode("\n", array_map(static fn(string $k, array $l): string => $k . ': ' . implode(', ', $l), array_keys($z), $z));
    }
    /** @return list<array{0:string,1:string,2:string}> */
    public static function ausText(string $text): array {
        $aus = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $i => $zeile) {
            if (trim($zeile) === '') continue;
            if (!preg_match('/^\s*(EBM|HZV|Privat|GOÄ)(?:\s+([A-Za-z0-9_-]{2,60}))?\s*:\s*(.*)$/iuD', $zeile, $m) || ($m[2] !== '' && strcasecmp($m[1], 'HZV') !== 0)) {
                throw new \InvalidArgumentException('Zeile ' . ($i + 1) . ' muss mit „EBM:“, „HZV:“, „HZV <Vertrag>:“ oder „Privat:“ beginnen.');
            }
            $b = match (mb_strtolower($m[1])) { 'ebm' => 'ebm', 'hzv' => 'hzv', default => 'goae' };
            foreach (preg_split('/[,;]+/', $m[3]) ?: [] as $x) {
                if (($x = trim($x)) === '') continue;
                $x = (string)preg_replace('/\s*[–-]\s*(?=\d+$)/u', '-', $x);
                if (!preg_match('/^(\d{1,6}-\d{1,6}|[\p{L}\d][\p{L}\d _.-]{0,38}\*?)$/uD', $x)) throw new \InvalidArgumentException('Zeile ' . ($i + 1) . ': „' . mb_substr($x, 0, 30) . '“ ist keine Ziffer. Möglich: 03230, 03001-03005, 89*.');
                $aus[] = [$b, $m[2] !== '' ? $m[2] : '*', $x];
            }
        }
        if (count($aus) > 400) throw new \InvalidArgumentException('Das sind zu viele Ziffern für eine Gruppe.');
        return $aus;
    }

    public static function speichern(string $id, string $name, string $text): void {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 40) throw new \InvalidArgumentException('Bitte einen Namen mit höchstens 40 Zeichen eintragen.');
        $muster = self::ausText($text);
        Speicher::schreiben(static function () use ($id, $name, $muster): void {
            $g = new self(); $eigene = (array)Einst::lesen('gruppen', []);
            if ($id !== '' && !isset($g->gruppen[$id])) throw new \InvalidArgumentException('Diese Gruppe gibt es nicht mehr.');
            foreach ($g->gruppen as $i => $x) if ((string)$i !== $id && mb_strtolower($x['name']) === mb_strtolower($name)) throw new \InvalidArgumentException('Eine Gruppe mit diesem Namen gibt es schon.');
            if ($id === '') { if (count($g->gruppen) >= 40) throw new \InvalidArgumentException('Mehr als 40 Gruppen gehen nicht.'); $id = 'e' . bin2hex(random_bytes(4)); }
            $eigene[$id] = ['name' => $name, 'still' => $g->gruppen[$id]['still'] ?? false, 'muster' => $muster];
            Einst::setzen('gruppen', $eigene);
        });
    }
    public static function entfernen(string $id): void {
        Speicher::schreiben(static function () use ($id): void {
            $g = new self(); $eigene = (array)Einst::lesen('gruppen', []);
            if (!isset($g->gruppen[$id])) throw new \InvalidArgumentException('Diese Gruppe gibt es nicht mehr.');
            if (isset($g->vorgabe()[$id])) $eigene[$id] = ['weg' => true]; else unset($eigene[$id]);
            Einst::setzen('gruppen', $eigene);
        });
    }
}
