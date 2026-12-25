<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Ein Stand der Abrechnungsregeln: je Teil (kv, hzv), Land, Fach und Gültigkeit eine Datei in pakete/regeln. Hier stehen Beträge, Schwellen und Ziffern samt Quelle; gerechnet wird in Rechnung.php.
 * Es gilt der jüngste Stand, der im Quartal oder davor beginnt. Liegt das Quartal hinter „geprueft_bis“, ist der Stand alt, und jede Seite sagt das. Davor gibt es keinen: Dann rechnet Praxisherz nichts.
 * Eine Datei, die pruefen() beanstandet, gilt nicht (Test und Haken „health“ melden sie).
 */
final class Regelstand {
    public const SICHER = ['belegt', 'naeherung', 'unsicher'];
    private const ARTEN = ['kv' => ['grund', 'zuschlag', 'fest', 'video', 'video_pauschale', 'napa', 'je', 'je_fall', 'labor', 'sicherstellung', 'je_euro', 'ohne_betrag', 'zone', 'deckel_punkte', 'deckel_euro'], 'hzv' => ['e', 'k', 'c', 'je', 'angabe']];
    /** Was jede Art braucht, damit Rechnung.php nie auf eine Lücke stößt */
    private const BRAUCHT = ['grund' => ['basis', 'punkte', 'klein', 'gross'], 'zuschlag' => ['basis', 'punkte', 'ziffern'], 'fest' => ['basis', 'punkte'], 'video' => ['von', 'prozent'], 'video_pauschale' => ['prozent'], 'napa' => ['punkte', 'hoechst', 'hzv', 'ziffern'], 'je' => ['zaehler'], 'je_fall' => ['punkte'],
        'labor' => ['punkte', 'voll', 'null'], 'je_euro' => ['zaehler'], 'ohne_betrag' => ['zaehler'], 'zone' => ['zaehler', 'minus', 'betrag'], 'deckel_punkte' => ['zaehler', 'punkte', 'je'], 'deckel_euro' => ['zaehler', 'betrag'], 'angabe' => ['feld']];
    public const SCHALTER = ['napa', 'video_bekannt', 'rsv', 'zone', 'videoabschlag', 'verah', 'pcm', 'telemedizin', 'psycho', 'arriba', 'tk_siegel', 'tk_termine', 'tk_vorsorge', 'tk_amts', 'tk_impf', 'bahn', 'ikk_grippe', 'ikk_pharma'];

    /** @param array<string,mixed> $daten @param bool $alt das Quartal liegt hinter dem geprüften */
    private function __construct(public readonly array $daten, public readonly bool $alt) {}

    /** @return array<string, array<string,mixed>> Dateiname → geprüfter Stand; $fehler sammelt, was nicht gilt. @param array<string,list<string>> $fehler */
    public static function alle(?array &$fehler = null): array {
        static $gemerkt = [];
        $o = Pakete::$ordner . '/regeln';
        if (!isset($gemerkt[$o])) {
            $aus = []; $schlecht = [];
            foreach (glob($o . '/*.json') ?: [] as $f) {
                $n = basename($f, '.json'); $d = json_decode((string)@file_get_contents($f), true);
                $m = is_array($d) ? self::pruefen($d) : ['Die Datei ist kein gültiges JSON.'];
                if ($m === [] && $n !== implode('-', [$d['teil'], $d['land'], $d['fach'], $d['von']])) $m = ['Der Dateiname passt nicht zu teil, land, fach und von.'];
                if ($m) $schlecht[$n] = $m; else $aus[$n] = $d;
            }
            $gemerkt[$o] = [$aus, $schlecht];
        }
        $fehler = $gemerkt[$o][1];
        return $gemerkt[$o][0];
    }

    public static function fuer(string $teil, ?string $land, ?string $fach, string $q): ?self {
        $best = null;
        foreach (self::reihe($teil, $land, $fach) as $d) if ($d['von'] <= $q) $best = $d;
        return $best === null ? null : new self($best, $q > $best['geprueft_bis']);
    }
    /** Alle Stände dieses Teils, der älteste zuerst. @return list<array<string,mixed>> */
    public static function reihe(string $teil, ?string $land, ?string $fach): array {
        $aus = array_values(array_filter(self::alle(), static fn(array $d): bool => $d['teil'] === $teil && $d['land'] === $land && $d['fach'] === $fach));
        usort($aus, static fn(array $a, array $b): int => $a['von'] <=> $b['von']);
        return $aus;
    }
    /** Länder, für die es KV-Regeln gibt. @return array<string,string> */
    public static function laender(): array {
        $aus = [];
        foreach (self::alle() as $d) if ($d['teil'] === 'kv') $aus[$d['land']] = ['BY' => 'Bayern', 'BW' => 'Baden-Württemberg'][$d['land']] ?? $d['land'];
        asort($aus);
        return $aus;
    }

    /** Alle änderbaren Beträge: die benannten und je Vertrag die der Posten. @return array<string, array{name:string, wert:?float, einheit:string, quelle:string, sicher:string, hinweis:string, jahr:bool, vertrag:string}> */
    public static function betraege(array $d): array {
        $aus = [];
        foreach ($d['betraege'] as $k => $b) $aus[(string)$k] = ['name' => $b['name'], 'wert' => $b['wert'], 'einheit' => $b['einheit'], 'quelle' => $b['quelle'], 'sicher' => $b['sicher'], 'hinweis' => $b['hinweis'] ?? '', 'jahr' => ($b['jahr'] ?? false) === true, 'vertrag' => ''];
        foreach ($d['vertraege'] ?? [] as $v => $x) foreach ($x['posten'] as $p) foreach (is_array($p['betrag']) ? $p['betrag'] : ['' => $p['betrag']] as $stufe => $wert) {
            if ($wert === null) continue;       // den Betrag trägt die Praxis ein
            $stufe = (string)$stufe;
            $aus["$v.{$p['id']}" . ($stufe === '' ? '' : ".$stufe")] = ['name' => $p['name'] . ($stufe === '' ? '' : ', ' . (ctype_digit($stufe) ? "ab $stufe Stunden" : $stufe)), 'wert' => $wert, 'einheit' => '€', 'quelle' => $x['quelle'], 'sicher' => 'belegt', 'hinweis' => $p['hinweis'] ?? '', 'jahr' => false, 'vertrag' => (string)$v];
        }
        return $aus;
    }

    /**
     * Geltender Betrag. $eigene: Schlüssel → Quartal, ab dem er gilt → Text („5,00“) oder null (ab da wieder die Vorgabe). Der Punktwert (jahr) gilt nur in seinem Jahr.
     * @param array<string, array<string, ?string>> $eigene @return array{wert:?float, eigen:bool, ab:string}
     */
    public static function betrag(array $d, string $schluessel, array $eigene, string $q): array {
        $b = self::betraege($d)[$schluessel] ?? throw new \LogicException('Betrag fehlt: ' . $schluessel);
        $ab = '';
        foreach ($eigene[$schluessel] ?? [] as $von => $wert) if ((string)$von <= $q && (string)$von > $ab && (!$b['jahr'] || substr((string)$von, 0, 4) === substr($q, 0, 4))) $ab = (string)$von;
        $w = $ab === '' ? null : $eigene[$schluessel][$ab];
        return $w === null ? ['wert' => $b['wert'], 'eigen' => false, 'ab' => ''] : ['wert' => (float)str_replace(',', '.', $w), 'eigen' => true, 'ab' => $ab];
    }

    /** Streng: Beanstandungen als Sätze, leer = in Ordnung. @param array<mixed> $d @return list<string> */
    public static function pruefen(array $d): array {
        $m = []; $soll = static function (bool $ok, string $was) use (&$m): bool { if (!$ok) $m[] = $was; return $ok; };
        $text = static fn(mixed $x): bool => is_string($x) && trim($x) !== '';
        $zahl = static fn(mixed $x): bool => (is_int($x) || is_float($x)) && $x >= 0;
        $liste = static fn(mixed $x): bool => is_array($x) && array_is_list($x) && $x !== [] && array_filter($x, static fn(mixed $z): bool => !is_string($z) || preg_match('/^(\d{4,5}|\d{5}-\d{5}|\d{2,4}\*)$/D', $z) !== 1) === [];
        if (!$soll(($d['format'] ?? 0) === 1 && ($d['art'] ?? '') === 'regeln' && in_array($d['teil'] ?? '', ['kv', 'hzv'], true), 'format, art oder teil stimmt nicht.')) return $m;
        foreach (['land', 'fach', 'name'] as $n) $soll($text($d[$n] ?? null), "$n fehlt.");
        $soll(Quartal::gueltig($d['von'] ?? null) && Quartal::gueltig($d['geprueft_bis'] ?? null) && $d['von'] <= $d['geprueft_bis'], 'von und geprueft_bis müssen Quartale sein, von zuerst.');
        $soll(is_string($d['geprueft_am'] ?? null) && ($t = \DateTimeImmutable::createFromFormat('!Y-m-d', $d['geprueft_am'])) !== false && $t->format('Y-m-d') === $d['geprueft_am'], 'geprueft_am muss ein Tag sein.');
        foreach (['quellen', 'betraege', 'nicht'] as $n) if (!$soll(is_array($d[$n] ?? null) && $d[$n] !== [], "$n fehlt.")) return $m;
        foreach ($d['quellen'] as $k => $x) $soll(is_array($x) && $text($x['name'] ?? null) && is_string($x['url'] ?? null) && ($x['url'] === '' || str_starts_with($x['url'], 'https://')), "Quelle $k ist unvollständig.");
        foreach ($d['betraege'] as $k => $b) $soll(is_array($b) && $text($b['name'] ?? null) && array_key_exists('wert', $b) && ($b['wert'] === null || $zahl($b['wert'])) && in_array($b['einheit'] ?? '', ['€', '%'], true) && isset($d['quellen'][$b['quelle'] ?? '']) && in_array($b['sicher'] ?? '', self::SICHER, true), "Betrag $k ist unvollständig.");
        foreach ($d['nicht'] as $x) $soll(is_array($x) && count($x) === 2 && $text($x[0] ?? null) && $text($x[1] ?? null), 'nicht: je Eintrag „was“ und „warum“.');
        if ($m) return $m;
        $posten = function (mixed $p, string $wo, bool $kv) use ($soll, $text, $zahl, $liste, $d): void {
            if (!$soll(is_array($p) && $text($p['id'] ?? null) && $text($p['name'] ?? null) && in_array($p['art'] ?? '', self::ARTEN[$kv ? 'kv' : 'hzv'], true), "$wo: Posten ohne id, name oder bekannte art.")) return;
            $w = "$wo, {$p['id']}";
            foreach (self::BRAUCHT[$p['art']] ?? [] as $n) $soll(isset($p[$n]), "$w: $n fehlt.");
            foreach (['zaehler', 'minus', 'ohne_h', 'ziffern'] as $n) if (isset($p[$n])) $soll($liste($p[$n]), "$w: $n enthält etwas, das keine Ziffer ist.");
            if (isset($p['schalter'])) $soll(in_array($p['schalter'], self::SCHALTER, true), "$w: unbekannter schalter.");
            if ($kv) {
                $soll($text($p['gruppe'] ?? null) && isset($d['quellen'][$p['quelle'] ?? '']) && in_array($p['sicher'] ?? '', self::SICHER, true), "$w: gruppe, quelle oder sicher fehlt.");
                if (isset($p['basis'])) $soll(isset($d['faelle'][$p['basis']]), "$w: basis unbekannt.");
                if ($p['art'] === 'je') $soll($zahl($p['punkte'] ?? null), "$w: punkte fehlen.");
                if ($p['art'] === 'zuschlag') $soll(is_array($p['punkte'] ?? null) && count($p['punkte']) === 2 && count($p['ziffern'] ?? []) === 2, "$w: zwei Stufen nötig.");
                foreach (['je_euro' => $p['id'], 'ohne_betrag' => $p['id'], 'zone' => $p['betrag'] ?? '', 'deckel_euro' => $p['betrag'] ?? ''] as $art => $k) if ($p['art'] === $art) $soll(isset($d['betraege'][$k]), "$w: Betrag fehlt.");
            } else {
                $b = $p['betrag'] ?? null;
                $soll($zahl($b) || ($b === null && ($p['schalter'] ?? '') === 'ikk_pharma') || (is_array($b) && $b !== [] && array_filter($b, static fn(mixed $x): bool => !$zahl($x)) === []), "$w: Betrag fehlt.");
            }
        };
        if ($d['teil'] === 'hzv') {
            if (!$soll(is_array($d['vertraege'] ?? null) && $d['vertraege'] !== [], 'vertraege fehlt.')) return $m;
            foreach ($d['vertraege'] as $v => $x) {
                if (!$soll(is_array($x) && $text($x['name'] ?? null) && $text($x['stand'] ?? null) && isset($d['quellen'][$x['quelle'] ?? '']) && is_array($x['posten'] ?? null) && $x['posten'] !== [], "Vertrag $v ist unvollständig.")) continue;
                foreach ($x['posten'] as $p) $posten($p, (string)$v, false);
                $soll(count(array_unique(array_column($x['posten'], 'id'))) === count($x['posten']), "Vertrag $v: id doppelt.");
            }
            foreach (['abzug.mitglied', 'abzug.andere'] as $k) $soll(isset($d['betraege'][$k]), "Betrag $k fehlt.");
            return $m;
        }
        foreach (['VP', 'VS', 'VF', 'folge', 'video', 'hzv', 'hzv_labor'] as $n) $soll($liste($d['faelle'][$n] ?? null), "faelle.$n fehlt.");
        $soll($zahl($d['groesse']['unter'] ?? null) && $zahl($d['groesse']['ueber'] ?? null) && $zahl($d['impfungen']['mindestens'] ?? null) && $zahl($d['impfungen']['faktor'] ?? null) && $liste($d['impfungen']['ziffern'] ?? null) && $zahl($d['knapp'] ?? null), 'groesse, impfungen oder knapp fehlt.');
        $soll(is_array($d['stufen'] ?? null) && count($d['stufen']) === 2 && $zahl($d['ti']['aerzte'] ?? null) && $zahl($d['ti']['monate'] ?? null) && count($d['ti']['anteil'] ?? []) === 3 && $liste($d['folgequartal']['ziffern'] ?? null) && $liste($d['folgequartal']['von'] ?? null) && $zahl($d['folgequartal']['prozent'] ?? null), 'stufen, ti oder folgequartal fehlt.');
        foreach (['punktwert', 'ti', 'vk.mit', 'vk.ohne', '97009.3', '97009.4'] as $k) $soll(isset($d['betraege'][$k]), "Betrag $k fehlt.");
        if ($soll(is_array($d['kriterien'] ?? null) && array_column($d['kriterien'], 'nr') === range(1, 10), 'kriterien: Es müssen die Nummern 1 bis 10 sein.')) foreach ($d['kriterien'] as $x) {
            $s = $x['schwelle'] ?? null; $art = $x['art'] ?? '';
            $soll($text($x['kurz'] ?? null) && (in_array($art, ['zirkel', 'randzeiten'], true) || ($art === '' && $liste($x['ziffern'] ?? null) && ($zahl($s) || (is_array($s) && array_keys($s) === [1, 2, 3, 4] && array_filter($s, static fn(mixed $n): bool => !$zahl($n)) === [])))), 'Voraussetzung ' . $x['nr'] . ' ist unvollständig.');
        }
        if ($soll(is_array($d['sicherstellung']['bereiche'] ?? null) && count($d['sicherstellung']['bereiche']) === 4 && is_array($d['sicherstellung']['faelle'] ?? null), 'sicherstellung: vier Bereiche nötig.')) foreach ($d['sicherstellung']['bereiche'] as $x) $soll($text($x['name'] ?? null) && $liste($x['ziffern'] ?? null) && $zahl($x['mindestens'] ?? null), 'sicherstellung: Bereich unvollständig.');
        if ($soll(is_array($d['posten'] ?? null) && $d['posten'] !== [], 'posten fehlt.')) {
            foreach ($d['posten'] as $p) $posten($p, 'KV', true);
            $soll(count(array_unique(array_column($d['posten'], 'id'))) === count($d['posten']), 'posten: id doppelt.');
        }
        return $m;
    }
}
