<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Wörterliste der Praxis: Namen, die die Spracherkennung oft falsch schreibt (Medikamente, Kliniken, Orte). Je Zeile die richtige Schreibweise, freiwillig
 * nach einem Doppelpunkt, was stattdessen gehört wird. Gehörtes ersetzt dieses Programm selbst im neuen Text einer Aufnahme (nur ganze Wörter, nie Ziffern);
 * die richtigen Schreibweisen gehen dazu als Hilfe an die KI, die den Entwurf schreibt. Text von Hand ändert die Liste nie.
 */
final class Woerter {
    public const MAX = 200;
    /** So viel geht höchstens mit jedem Entwurf an die KI; mehr verdrängt bei kleinen Modellen das Gespräch. */
    public const ZEICHEN = 4000;
    private const WORT = '/^[\p{L}\d][\p{L}\d .\'’\/()+&-]{1,59}$/uD';
    private const GEHOERT = '/^\p{L}[\p{L} .\'’-]{1,59}$/uD';

    public static function text(): string { return Speicher::wert('woerter'); }

    public static function pruefwert(): string { return hash('sha256', self::text()); }

    /** Prüft und speichert; $gesehen = pruefwert() beim Öffnen der Seite. Liefert die Zahl der Wörter. */
    public static function speichern(string $roh, string $gesehen): int {
        $alle = self::lesen($roh);
        $text = implode("\n", array_map(static fn(string $w, array $g): string => $w . ($g ? ': ' . implode(', ', $g) : ''), array_map('strval', array_keys($alle)), array_values($alle)));
        return Speicher::ganz(static function () use ($text, $alle, $gesehen): int {
            if (!hash_equals(self::pruefwert(), $gesehen)) throw new Konflikt('Die Wörterliste wurde inzwischen an einem anderen Gerät geändert. Bitte die Seite neu laden.');
            if ($text !== self::text()) Speicher::setzen('woerter', $text);
            return count($alle);
        });
    }

    /** @return array<string, list<string>> richtige Schreibweise → was stattdessen gehört wird */
    private static function lesen(string $roh): array {
        $o = $gehoert = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", mb_scrub($roh, 'UTF-8'))) as $n => $zeile) {
            $zeile = trim((string)preg_replace('/\s+/u', ' ', $zeile));
            if ($zeile === '') continue;
            $falsch = static fn(string $was): \InvalidArgumentException => new \InvalidArgumentException('Wörterliste, Zeile ' . ($n + 1) . ': ' . $was);
            [$wort, $rest] = array_map('trim', explode(':', $zeile, 2)) + [1 => ''];
            if (!preg_match(self::WORT, $wort)) throw $falsch('Bitte ein Wort mit 2 bis 60 Zeichen, ohne Sonderzeichen.');
            $o[$wort] ??= [];
            foreach (array_filter(array_map('trim', explode(',', $rest)), 'strlen') as $g) {
                if (!preg_match(self::GEHOERT, $g)) throw $falsch('„' . mb_substr($g, 0, 60) . '“ geht nicht. Hinter dem Doppelpunkt sind nur Buchstaben erlaubt, keine Zahlen.');
                $k = mb_strtolower($g);
                if (isset($gehoert[$k]) && $gehoert[$k] !== $wort) throw $falsch('„' . $g . '“ steht schon bei „' . $gehoert[$k] . '“.');
                if (!isset($gehoert[$k])) $o[$wort][] = $g;
                $gehoert[$k] = $wort;
            }
        }
        // Ein richtiges Wort darf nie durch ein anderes ersetzt werden (Medikamente!)
        foreach (array_map('strval', array_keys($o)) as $w) {
            $ziel = $gehoert[mb_strtolower($w)] ?? $w;
            if ($ziel !== $w) throw new \InvalidArgumentException('Wörterliste: „' . $w . '“ steht selbst als richtiges Wort in der Liste und kann nicht durch „' . $ziel . '“ ersetzt werden.');
        }
        if (count($o) > self::MAX) throw new \InvalidArgumentException('Die Wörterliste fasst höchstens ' . self::MAX . ' Wörter.');
        if (mb_strlen(implode("\n", array_keys($o))) > self::ZEICHEN) throw new \InvalidArgumentException('Die Wörterliste ist zu lang (höchstens ' . self::ZEICHEN . ' Zeichen).');
        return $o;
    }

    /** @return array<string, list<string>> */
    private static function liste(): array { try { return self::lesen(self::text()); } catch (\InvalidArgumentException) { return []; } }

    /** Gehörtes durch die richtige Schreibweise ersetzen: ganze Wörter, längste zuerst, in einem Durchgang; „[Sprecher 1]“ bleibt. */
    public static function ersetzen(string $t): string {
        $zu = [];
        foreach (self::liste() as $w => $g) foreach ($g as $x) $zu[mb_strtolower($x)] = (string)$w;
        if (!$zu) return $t;
        $suche = array_map('strval', array_keys($zu));
        usort($suche, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $muster = implode('|', array_map(static fn(string $x): string => str_replace(' ', '\s+', preg_quote($x, '/')), $suche));
        return preg_replace_callback('/(?<![\p{L}\d\[])(?:' . $muster . ')(?![\p{L}\d])/iu', static fn(array $m): string => $zu[mb_strtolower((string)preg_replace('/\s+/u', ' ', $m[0]))] ?? $m[0], $t) ?? $t;
    }

    /** Steht im Auftrag für den Entwurf vor dem Gespräch; '' ohne Liste. */
    public static function fuerKi(): string {
        $w = array_keys(self::liste());
        return $w ? "Richtige Schreibweisen dieser Praxis. Sie dienen nur dazu, Hörfehler richtig zu schreiben. Was nur hier steht und im Gespräch nicht vorkommt, gehört nicht in den Entwurf:\n" . implode("\n", $w) . "\n\n" : '';
    }
}
