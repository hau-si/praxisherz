<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Balken als SVG mit Breiten in Prozent (die Seiten verbieten style-Attribute). Nur Schmuck: Die Zahlen stehen daneben. */
final class Balken {
    /** Dieses Quartal (kräftig) über dem Vergleich (grau); $max = Zahl für die volle Breite. */
    public static function paar(int $jetzt, ?int $vor, int $max): string {
        $b = static fn(int $n): string => (string)round(min(100, max($n > 0 ? 0.8 : 0, $n / max(1, $max) * 100)), 1);
        return '<svg class="aw-paar" width="100%" height="' . ($vor === null ? 10 : 18) . '" aria-hidden="true"><rect class="aw-j" x="0" y="0" width="' . $b($jetzt) . '%" height="9" rx="3"/>'
            . ($vor === null ? '' : '<rect class="aw-v" x="0" y="11" width="' . $b($vor) . '%" height="7" rx="3"/>') . '</svg>';
    }
    /** Anteil mit Strich bei der Schwelle; volle Breite = das Doppelte der Schwelle */
    public static function schwelle(float $anteil, float $schwelle): string {
        return '<svg class="aw-paar aw-schwelle" width="100%" height="10" aria-hidden="true"><rect class="aw-v" x="0" y="2" width="100%" height="6" rx="3"/><rect class="aw-j" x="0" y="2" width="' . round(min(100, $anteil / max(0.1, $schwelle) * 50), 1) . '%" height="6" rx="3"/><rect class="aw-s" x="50%" y="0" width="2" height="10"/></svg>';
    }
    public static function einer(int $n, int $max, bool $voll): string {
        return '<svg class="aw-paar" width="100%" height="12" aria-hidden="true"><rect class="' . ($voll ? 'aw-j' : 'aw-t') . '" x="0" y="1" width="' . round(min(100, max($n > 0 ? 0.8 : 0, $n / max(1, $max) * 100)), 1) . '%" height="10" rx="3"/></svg>';
    }
}
