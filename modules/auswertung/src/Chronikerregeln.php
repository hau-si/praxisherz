<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Voraussetzungen der Chronikerpauschalen, KV und benutzte HZV-Verträge nebeneinander. Alles kommt aus dem Abschnitt „chronikerregel“ der Regelpakete. */
final class Chronikerregeln extends Ansicht {
    private const FELDER = ['kontakte', 'diagnose', 'ausnahmen', 'besonderheit', 'quelle', 'stelle', 'dazu'];

    /** @param array<string,mixed> $quellen Quellen derselben Datei @param bool $ganz false = Ergänzung einer KV zur Regel des Bundes */
    public static function gueltig(mixed $x, array $quellen, bool $ganz = true): bool {
        $text = static fn(mixed $t): bool => is_string($t) && trim($t) !== ''; $quelle = static fn(mixed $q): bool => is_array($q) && isset($quellen[$q['quelle'] ?? '']) && $text($q['stelle'] ?? null);
        if (!$ganz) return is_array($x) && array_keys($x) === ['besonderheit', 'quelle', 'stelle'] && $text($x['besonderheit']) && $quelle($x);
        return is_array($x) && !array_diff(array_keys($x), self::FELDER) && $text($x['kontakte'] ?? null) && $text($x['diagnose'] ?? null) && $quelle($x) && (!isset($x['ausnahmen']) || $text($x['ausnahmen'])) && (!isset($x['besonderheit']) || $text($x['besonderheit']))
            && (!isset($x['dazu']) || (is_array($x['dazu']) && array_is_list($x['dazu']) && !array_filter($x['dazu'], static fn(mixed $q): bool => !$quelle($q) || count($q) !== 2)));
    }
    /** Die Regel der KV in einem Satz mit ihren Ausnahmen, überall gleich */
    public static function satz(): string { $x = Regelwerk::chroniker()[''] ?? null; return $x === null ? '' : trim($x['kontakte'] . ' ' . ($x['ausnahmen'] ?? '')); }

    /** Abschnitt „versorgungsregel“: die 03100 bei nur einer Dauerkrankheit @param array<string,mixed> $quellen */
    public static function gueltigVersorgung(mixed $x, array $quellen): bool {
        $liste = static fn(mixed $l): bool => is_array($l) && $l !== [];
        return is_array($x) && !array_diff(array_keys($x), [...self::FELDER, 'name', 'krankheiten', 'punkte', 'hzv']) && self::gueltig(array_diff_key($x, ['name' => 1, 'krankheiten' => 1, 'punkte' => 1, 'hzv' => 1]), $quellen)
            && !array_filter(['name', 'besonderheit', 'hzv'], static fn(string $k): bool => !is_string($x[$k] ?? null) || trim($x[$k]) === '') && $liste($x['krankheiten'] ?? null) && !array_filter($x['krankheiten'], static fn(mixed $t): bool => !is_string($t) || trim($t) === '')
            && $liste($x['punkte'] ?? null) && !array_filter($x['punkte'], static fn(mixed $n, int|string $k): bool => !is_int($n) || $n < 1 || !is_string($k), ARRAY_FILTER_USE_BOTH);
    }
    /** Zeile der 03100 in der Übersicht; Betrag aus Punkten und Punktwert der KV */
    private static function versorgung(array $x, \Closure $quellen): string {
        $je = []; foreach ($x['punkte'] as $alter => $n) $je[] = $alter . ' ' . (isset($x['betraege'][$alter]) && Zahl::$geld ? Zahl::euro($x['betraege'][$alter]) : $n . ' Punkte');
        return '<tr><td><strong>' . self::h($x['name']) . '</strong></td><td>' . self::h($x['kontakte']) . '</td><td>' . self::h($x['diagnose'] . ' Diese Krankheiten zählen: ' . implode('; ', $x['krankheiten']) . '.') . '</td><td>' . self::h($x['besonderheit'] . ' Vergütung für beide Quartale zusammen: ' . implode(', ', $je) . '.') . '</td><td><small>' . $quellen($x['quellen']) . '</small></td></tr>';
    }
    /** Benutzte Verträge, deren Ziffernkranz die 03100 nennt @return list<string> */
    private static function imKranz(): array {
        $aus = []; foreach (Einst::geltend(Quartal::laufend()) as $v) if (isset((Pakete::kranz((string)Einst::land(), $v, Quartal::laufend()) ?? [])['ziffern']['03100'])) $aus[] = Pakete::zum(Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $v), Quartal::laufend())['kurz'] ?? $v;
        return $aus;
    }

    /** Zum Aufklappen bei der Chronikerliste; '' = kein Paket nennt etwas */
    public static function karte(): string {
        $l = Regelwerk::chroniker(); if (!$l) return '';
        $o = '<details class="how aw-kein-druck" id="chronikerregeln"><summary>Chronikerregeln' . (Regelwerk::mitHzv() ? ' der KV und Ihrer HZV-Verträge' : '') . '</summary><div class="aw-rolle"><table class="aw-aerzte aw-regeltab"><thead><tr><th></th><th>Kontakte</th><th>Diagnose</th><th>Besonderheit</th><th>Quelle</th></tr></thead><tbody>';
        $quellen = static fn(array $l): string => implode('<br>', array_map(static fn(array $q): string => ZuschlagAnsicht::quelle($q) . ', ' . self::h($q['stelle']), $l)); $vp = Regelwerk::versorgung(); $hzv = Regelwerk::mitHzv(); $kranz = $vp !== null && $hzv ? self::imKranz() : [];
        foreach ($l as $n => $x) $o .= '<tr><td><strong>' . self::h($n === '' ? 'KV (EBM)' : "HZV $n") . '</strong></td><td>' . self::h($x['kontakte']) . '</td><td>' . self::h($x['diagnose']) . '</td><td>' . self::h(trim(($x['ausnahmen'] ?? '') . ' ' . ($x['besonderheit'] ?? '')) ?: '–') . '</td><td><small>' . $quellen($x['quellen']) . '</small></td></tr>' . ($n === '' && $vp !== null ? self::versorgung($vp, $quellen) : '');
        return $o . '</tbody></table></div>' . ($hzv ? '<p class="muted">In der HZV gibt es kein H, und die Vier-Quartale-Regel der KV gilt dort nicht.</p>' . ($vp !== null ? '<p class="muted">' . self::h($vp['hzv'] . ($kranz ? ' Im Ziffernkranz steht die 03100 bei: ' . implode(', ', $kranz) . '. Dort ist sie mit der HZV-Pauschale abgegolten.' : '')) . '</p>' : '') : '') . '</details>';
    }
}
