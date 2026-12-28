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
    /** Abweichung vom Durchschnitt: Strich in der Mitte, rechts mehr (bis +200 %), links weniger (bis −100 %). $abw in Hundertstel Prozent */
    public static function mitte(int $abw, string $stufe): string {
        $b = round(min(50, $abw >= 0 ? $abw / 400 : -$abw / 200), 1);
        return '<svg class="aw-paar aw-mitte" width="100%" height="12" aria-hidden="true"><rect class="aw-g0" y="4" width="100%" height="4" rx="2"/><rect class="aw-m' . $stufe . '" x="' . ($abw >= 0 ? 50 : 50 - $b) . '%" y="2" width="' . $b . '%" height="8" rx="2"/><rect class="aw-s" x="50%" y="0" width="2" height="12"/></svg>';
    }
    /** Anteil an einer Höchstzahl */
    public static function grenze(float $anteil, bool $warn): string {
        return '<svg class="aw-paar aw-grenzbalken' . ($warn ? ' warn' : '') . '" width="100%" height="10" aria-hidden="true"><rect class="aw-g0" width="100%" height="10" rx="5"/><rect class="aw-g1" width="' . round(min(100, max($anteil > 0 ? 1 : 0, $anteil * 100)), 1) . '%" height="10" rx="5"/></svg>';
    }
    /** Zwei Seiten gegenüber: links wächst der Balken nach links */
    public static function seite(int $n, int $max, bool $links): string {
        $b = round(min(100, max($n > 0 ? 1 : 0, $n / max(1, $max) * 100)), 1);
        return '<svg class="aw-paar" width="100%" height="18" aria-hidden="true"><rect class="' . ($links ? 'aw-frau' : 'aw-mann') . '" x="' . ($links ? round(100 - $b, 1) : 0) . '%" width="' . $b . '%" height="18" rx="3"/></svg>';
    }
    public static function einer(int $n, int $max, bool $voll): string {
        return '<svg class="aw-paar" width="100%" height="12" aria-hidden="true"><rect class="' . ($voll ? 'aw-j' : 'aw-t') . '" x="0" y="1" width="' . round(min(100, max($n > 0 ? 0.8 : 0, $n / max(1, $max) * 100)), 1) . '%" height="10" rx="3"/></svg>';
    }
}
