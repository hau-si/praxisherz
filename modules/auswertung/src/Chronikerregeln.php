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

    /** Zum Aufklappen bei der Chronikerliste; '' = kein Paket nennt etwas */
    public static function karte(): string {
        $l = Regelwerk::chroniker(); if (!$l) return '';
        $o = '<details class="how aw-kein-druck" id="chronikerregeln"><summary>Chronikerregeln' . (Regelwerk::mitHzv() ? ' der KV und Ihrer HZV-Verträge' : '') . '</summary><div class="aw-rolle"><table class="aw-aerzte aw-regeltab"><thead><tr><th></th><th>Kontakte</th><th>Diagnose</th><th>Besonderheit</th><th>Quelle</th></tr></thead><tbody>';
        foreach ($l as $n => $x) $o .= '<tr><td><strong>' . self::h($n === '' ? 'KV (EBM)' : "HZV $n") . '</strong></td><td>' . self::h($x['kontakte']) . '</td><td>' . self::h($x['diagnose']) . '</td><td>' . self::h(trim(($x['ausnahmen'] ?? '') . ' ' . ($x['besonderheit'] ?? '')) ?: '–') . '</td><td><small>'
            . implode('<br>', array_map(static fn(array $q): string => ZuschlagAnsicht::quelle($q) . ', ' . self::h($q['stelle']), $x['quellen'])) . '</small></td></tr>';
        return $o . '</tbody></table></div>' . (Regelwerk::mitHzv() ? '<p class="muted">In der HZV gibt es kein H, und die Vier-Quartale-Regel der KV gilt dort nicht.</p>' : '') . '</details>';
    }
}
