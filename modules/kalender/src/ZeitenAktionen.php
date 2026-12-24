<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für andere Zeiten, Pausen, unterbesetzt und „In T2med gesperrt“. Form und Regeln: Aktionen::EIGENE. */
final class ZeitenAktionen {
    /** Aktion → nötiges Recht. Andere Zeiten an einem Tag trägt ein, wer auch Zeiten sperren darf; online gehen sie erst, wenn jemand mit „einstellen“ sie bestätigt. */
    public const RECHTE = ['zeitplan-speichern' => 'einstellen', 'zeitplan-loeschen' => 'einstellen', 'art-puffer' => 'einstellen', 'art-hoechstzahl' => 'einstellen', 'art-knapp' => 'einstellen', 't2med-gesperrt' => 'einstellen',
        'tag-zeiten' => 'kalender', 'tag-wie-immer' => 'kalender', 'tag-besetzung' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $art = $f('art');
        $am = str_starts_with($f('aktion'), 'tag-') ? Zeit::tag($f('tag')) ?? throw new \InvalidArgumentException('Bitte den Tag angeben.') : '';
        $vorher = count(Termine::klaeren($k));
        switch ($f('aktion')) {
            case 'zeitplan-speichern':
                Zeitplaene::speichern($k, $art, $f('regel'), $in, $wer, ctype_digit($f('zeile')) ? (int)$f('zeile') : 0);
                return ['Andere Zeiten gespeichert.' . self::klaeren($k, $vorher), '/einstellungen?art=' . $art . '#zeiten'];
            case 'zeitplan-loeschen':
                $art = Zeitplaene::loeschen($k, ctype_digit($f('zeile')) ? (int)$f('zeile') : 0);
                return ['Zeile gelöscht. Vergebene Termine bleiben.' . self::klaeren($k, $vorher), '/einstellungen?art=' . $art . '#zeiten'];
            case 'art-puffer':
                Terminarten::speichern($k, $art, self::pausen($in));
                return ['Gespeichert. Vergebene Termine bleiben, wie sie sind.', Aktionen::artSeite($art, $in)];
            case 'art-knapp':
                Besetzung::speichern($art, $in['knapp'] ?? null);
                return ['Gespeichert.', Aktionen::artSeite($art, $in)];
            case 'art-hoechstzahl':
                Obergrenze::speichern($art, $in);
                return ['Gespeichert. Vergebene Termine bleiben.', Aktionen::artSeite($art, $in)];
            case 't2med-gesperrt':
                T2medSperre::bestaetigenPosten(array_values(array_filter(is_array($in['posten'] ?? null) ? $in['posten'] : [], 'is_string')), $wer, Oeffnung::paket($k));
                return ['Gemerkt: in T2med gesperrt.', Zeit::tag($f('von_tag')) !== null ? '/?tag=' . $f('von_tag') : '/einstellungen#zeiten'];
            case 'tag-zeiten':
                $n = Zeitplaene::tagSetzen($k, $am, is_array($in['zeiten'] ?? null) ? $in['zeiten'] : [], $wer);
                return [$n ? 'Zeiten für diesen Tag gespeichert.' . self::klaeren($k, $vorher) : 'Es hat sich nichts geändert.', '/?tag=' . $am];
            case 'tag-wie-immer':
                Zeitplaene::tagWieImmer($k, $am);
                return ['Es gelten wieder die gewohnten Zeiten.' . self::klaeren($k, $vorher), '/?tag=' . $am];
            case 'tag-besetzung':
                Besetzung::setzen($am, $f('wie'), $wer);
                return ['', '/?tag=' . $am];                                                       // der Streifen sagt es selbst
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Angaben aus „Pausen und Luft“; auch für die Vorschau. @return array<string,mixed> */
    public static function pausen(array $in): array {
        $o = array_intersect_key($in, ['puffer_vor' => 1, 'puffer_nach' => 1, 'takt' => 1]);
        if (array_key_exists('luft', $in)) $o['luft'] = empty($in['luft_an']) ? '0' : $in['luft'];
        return $o;
    }

    private static function klaeren(\PraxisherzModul $k, int $vorher): string {
        $n = count(Termine::klaeren($k));
        return $n > $vorher ? ' Bitte klären: ' . ($n === 1 ? 'Ein vergebener Termin passt' : $n . ' vergebene Termine passen') . ' nicht mehr dazu.' : '';
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen: Das Formular steht wieder offen da, die Eingaben trägt die Basis wieder ein. */
    public static function zurueck(array $in, \Throwable $e): string {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        if ($f('aktion') === 'tag-zeiten' && Zeit::tag($f('tag')) !== null) return '/?tag=' . $f('tag') . '&andere=1#andere';
        if (Zeit::tag($f('von_tag')) !== null || !preg_match('/^[a-z0-9]{1,30}$/D', $f('art'))) return '';
        if ($f('aktion') !== 'zeitplan-speichern') return Aktionen::artSeite($f('art'), $in);
        $neu = $f('regel') === 'normal' ? 'ab' : $f('regel');
        return '/einstellungen?art=' . $f('art') . (ctype_digit($f('zeile')) && $f('zeile') !== '0' ? '&zeile=' . $f('zeile') : (preg_match('/^[a-z_]{1,20}$/D', $neu) ? '&neu=' . $neu : '')) . '#zeile';
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
