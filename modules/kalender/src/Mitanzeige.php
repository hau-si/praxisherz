<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Was Tag, Woche und Jahr außer den Terminen mit anzeigen: Praktikanten, Abwesende, weniger Personal (plan.json des Moduls Personal, docs/MODUL-SCHNITTSTELLE.md) und fremde Praxen, die wir
 * vertreten (Paket „zeiten“ der Basis). Nur Anzeige: Auf freie Zeiten wirkt nichts davon. Warum jemand fehlt, weiß der Kalender nicht.
 */
final class Mitanzeige {
    /** Zeile in den Einstellungen → Beschriftung; Reihenfolge wie in den Marken */
    public const ARTEN = ['lehr' => 'Praktikanten', 'team' => 'Abwesenheiten im Team', 'knapp' => 'Weniger Personal', 'vertreten' => 'Praxisvertretungen'];
    public const WO = ['tag' => 'Tag', 'woche' => 'Woche', 'jahr' => 'Jahr'];
    private const GROESSE = 1 << 20;
    /** Älter wird die Meldung nicht beachtet: Personal schreibt sie jeden Tag neu. */
    private const ALTER = 7;
    /** @var array{0:string, 1:array{stand:string, von:string, bis:string, team:list<array{name:string, halb:string, von:string, bis:string}>, lehr:list<array{name:string, art:string, von:string, bis:string}>, knapp:array<string,true>}|null} Inhalt der Datei, geprüft */
    private static array $gelesen = ['', null];

    /** Zeigt diese Ansicht das mit an? Ab Werk alles. */
    public static function an(string $art, string $wo): bool { return Speicher::wert("zeigt_{$art}_$wo", '1') === '1'; }

    /** $was = „anzeige-<art>-<wo>“ vom Schalter in den Einstellungen */
    public static function setzen(string $was, bool $an): void {
        [, $art, $wo] = array_pad(explode('-', $was), 3, '');
        if (!isset(self::ARTEN[$art], self::WO[$wo]) || $was !== "anzeige-$art-$wo") throw new \InvalidArgumentException('Unbekannter Schalter.');
        Speicher::setzen("zeigt_{$art}_$wo", $an ? '1' : '0');
    }

    /**
     * Meldung des Moduls Personal, jede Angabe geprüft; null = nichts gemeldet (kein Modul Personal oder ein älteres). Das ist kein Fehler.
     * @return array{stand:string, von:string, bis:string, team:list<array{name:string, halb:string, von:string, bis:string}>, lehr:list<array{name:string, art:string, von:string, bis:string}>, knapp:array<string,true>}|null
     */
    public static function lesen(): ?array {
        $f = Besetzung::$ordner . '/plan.json';
        clearstatcache(true, $f);
        $roh = @is_link(Besetzung::$ordner) || @is_link($f) || !@is_file($f) ? '' : (string)@file_get_contents($f, false, null, 0, self::GROESSE + 1);
        if ($roh === '' || strlen($roh) > self::GROESSE) return null;
        if (self::$gelesen[0] !== $roh) self::$gelesen = [$roh, self::pruefen(json_decode($roh, true))];
        $d = self::$gelesen[1];
        return $d && Zeit::abstand($d['stand'], Zeit::heute()) <= self::ALTER ? $d : null;
    }

    private static function pruefen(mixed $d): ?array {
        if (!is_array($d) || ($d['format'] ?? null) !== 1) return null;
        $tag = static fn(mixed $t): ?string => is_string($t) && Zeit::tag($t) === $t ? $t : null;
        [$stand, $von, $bis] = [$tag($d['stand'] ?? null), $tag($d['von'] ?? null), $tag($d['bis'] ?? null)];
        if ($stand === null || $von === null || $bis === null || $von > $bis) return null;
        $text = static fn(mixed $t, int $lang): string => is_string($t) ? mb_substr(trim((string)preg_replace('/[\s\p{C}]+/u', ' ', $t)), 0, $lang) : '';
        $o = ['stand' => $stand, 'von' => $von, 'bis' => $bis, 'team' => [], 'lehr' => [], 'knapp' => []];
        foreach (['team', 'lehr'] as $was) foreach (is_array($d[$was] ?? null) ? $d[$was] : [] as $z) {
            if (!is_array($z) || ($name = $text($z['name'] ?? null, 80)) === '' || ($a = $tag($z['von'] ?? null)) === null || ($b = $tag($z['bis'] ?? null)) === null || $a > $b || $a < $von || $b > $bis) continue;
            $o[$was][] = ['name' => $name] + ($was === 'team' ? ['halb' => in_array($z['halb'] ?? '', ['vm', 'nm'], true) ? $z['halb'] : ''] : ['art' => $text($z['art'] ?? null, 30) ?: 'Praktikum']) + ['von' => $a, 'bis' => $b];
        }
        foreach (is_array($d['knapp'] ?? null) ? $d['knapp'] : [] as $t) if (($t = $tag($t)) !== null && $t >= $von && $t <= $bis) $o['knapp'][$t] = true;
        return $o;
    }

    /**
     * Zeiträume, die $von bis $bis berühren, für diese Ansicht. kurz = Text im Balken, text = ganzer Satz.
     * @param array<string,mixed> $paket @return list<array{art:string, kurz:string, text:string, von:string, bis:string}>
     */
    public static function zeitraeume(array $paket, string $von, string $bis, string $wo): array {
        $d = self::lesen();
        $o = [];
        $dazu = static function (string $art, string $kurz, string $text, string $a, string $b) use (&$o, $von, $bis): void { if ($a <= $bis && $b >= $von) $o[] = ['art' => $art, 'kurz' => $kurz, 'text' => $text, 'von' => max($a, $von), 'bis' => min($b, $bis)]; };
        if ($d && self::an('team', $wo)) foreach ($d['team'] as $z) {
            $halb = ['vm' => ' vormittags', 'nm' => ' nachmittags'][$z['halb']] ?? '';
            $dazu('team', $z['name'] . $halb, $z['name'] . $halb . ' abwesend', $z['von'], $z['bis']);
        }
        if ($d && self::an('lehr', $wo)) foreach ($d['lehr'] as $z) $dazu('lehr', $t = $z['art'] . ': ' . $z['name'], $t, $z['von'], $z['bis']);
        if (self::an('vertreten', $wo)) foreach (is_array($paket['vertreten'] ?? null) ? $paket['vertreten'] : [] as $v) {
            if (!is_array($v) || !is_string($v['praxis'] ?? null) || trim($v['praxis']) === '' || ($a = Zeit::tag($v['von'] ?? null)) === null || ($b = Zeit::tag($v['bis'] ?? null)) === null || $a > $b) continue;
            $dazu('vertreten', $t = 'Wir vertreten ' . mb_substr(trim($v['praxis']), 0, 80), $t, $a, $b);
        }
        return $o;
    }

    /** Tage mit weniger Personal ab heute: von Hand Eingestelltes geht vor, sonst gilt die Meldung. @return array<string,true> */
    public static function knappe(string $von, string $bis, string $wo): array {
        if (!self::an('knapp', $wo) || $bis < Zeit::heute()) return [];
        $von = max($von, Zeit::heute());
        $o = array_filter((self::lesen()['knapp'] ?? []) + (Besetzung::lesen()['knapp'] ?? []), static fn(string $t): bool => $t >= $von && $t <= $bis, ARRAY_FILTER_USE_KEY);
        foreach (Speicher::zeilen("SELECT tag, besetzung FROM tage WHERE besetzung <> '' AND tag BETWEEN ? AND ?", [$von, $bis]) as $z) if ($z['besetzung'] === 'knapp') $o[(string)$z['tag']] = true; else unset($o[(string)$z['tag']]);
        return $o;
    }

    /**
     * Marken eines Tages. Ist die Praxis zu, zählt nur, ob wir jemanden vertreten. $schonKnapp = „unterbesetzt“ steht an diesem Tag schon da.
     * @param array<string,mixed> $paket @return list<array{art:string, text:string}>
     */
    public static function marken(array $paket, string $tag, string $wo, bool $zu = false, bool $schonKnapp = false): array {
        $o = !$zu && !$schonKnapp && self::knappe($tag, $tag, $wo) ? [['art' => 'knapp', 'text' => 'weniger Personal']] : [];
        foreach (self::zeitraeume($paket, $tag, $tag, $wo) as $z) if (!$zu || $z['art'] === 'vertreten') $o[] = ['art' => $z['art'], 'text' => $z['text']];
        return $o;
    }

    /** Für den Prüfwert der Tagesliste */
    public static function stand(): string { return self::lesen() ? substr(md5(self::$gelesen[0]), 0, 8) : ''; }
}
