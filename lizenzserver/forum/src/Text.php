<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

/** Text der Beiträge: säubern, schlicht ausgeben, für die Suche vereinfachen, nach möglichen Patientendaten sehen. */
final class Text {
    /** Umlaute aus zwei Zeichen (Text aus PDF-Dateien oder vom Mac) */
    private const ZUSAMMEN = ["a\u{308}" => 'ä', "o\u{308}" => 'ö', "u\u{308}" => 'ü', "A\u{308}" => 'Ä', "O\u{308}" => 'Ö', "U\u{308}" => 'Ü'];

    /** Steuerzeichen, unsichtbare Zeichen und Schreibrichtungen entfernen, Zeilenenden vereinheitlichen */
    public static function sauber(string $s): string {
        $s = strtr(str_replace(["\r\n", "\r"], "\n", mb_scrub($s, 'UTF-8')), self::ZUSAMMEN);
        $s = (string)preg_replace('/[^\P{C}\n\t]|[\x{2028}\x{2029}]/u', '', $s);
        $s = (string)preg_replace(['/[\t\p{Zs}]+/u', '/ *\n/', '/\n{3,}/'], [' ', "\n", "\n\n"], $s);
        return trim($s);
    }

    public static function zeile(string $s): string { return trim((string)preg_replace('/\s+/u', ' ', self::sauber($s))); }

    public static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    /** Absätze, Zeilenumbrüche, Listen und Links; sonst nichts */
    public static function html(string $s): string {
        $aus = '';
        foreach (preg_split('/\n{2,}/', self::sauber($s)) ?: [] as $block) {
            $teile = [];        // [Art, Zeilen, Beginn]
            foreach (explode("\n", $block) as $z) {
                [$art, $nr] = ['p', 1];
                if (preg_match('/^ ?[-*•] +(.+)$/u', $z, $m)) [$art, $z] = ['ul', $m[1]];
                elseif (preg_match('/^ ?(\d{1,3})[.)] +(.+)$/u', $z, $m)) [$art, $nr, $z] = ['ol', (int)$m[1], $m[2]];
                if ($teile && $teile[count($teile) - 1][0] === $art) $teile[count($teile) - 1][1][] = $z;
                else $teile[] = [$art, [$z], $nr];
            }
            foreach ($teile as [$art, $zeilen, $nr]) {
                $zeilen = array_map(self::mitLinks(...), $zeilen);
                if ($art === 'p') $aus .= '<p>' . implode('<br>', $zeilen) . '</p>';
                else $aus .= "<$art" . ($art === 'ol' && $nr !== 1 ? ' start="' . $nr . '"' : '') . '><li>' . implode('</li><li>', $zeilen) . "</li></$art>";
            }
        }
        return $aus;
    }

    private static function mitLinks(string $z): string {
        $aus = '';
        $ab = 0;
        preg_match_all('~https?://[^\s<>"\'`\\\\]+~iu', $z, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$url, $pos]) {
            do {
                $vorher = $url;
                $url = (string)preg_replace('/[.,;:!?…“”»]+$/u', '', $url);
                if (str_ends_with($url, ')') && substr_count($url, ')') > substr_count($url, '(')) $url = substr($url, 0, -1);
            } while ($url !== $vorher);
            $aus .= self::h(substr($z, $ab, $pos - $ab));
            $ab = $pos + strlen($url);
            $t = parse_url($url);
            // Benutzername in der Adresse täuscht ein anderes Ziel vor: dann kein Link
            $ok = is_array($t) && !empty($t['host']) && !isset($t['user']) && strlen($url) <= 1000;
            $aus .= $ok ? '<a href="' . self::h($url) . '" target="_blank" rel="nofollow noopener noreferrer ugc">' . self::h($url) . '</a>' : self::h($url);
        }
        return $aus . self::h(substr($z, $ab));
    }

    /** Für Suche und Vergleich: klein, ohne Umlaute und Akzente */
    public static function norm(string $s): string {
        $s = strtr(mb_strtolower(strtr($s, self::ZUSAMMEN)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'å' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ø' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ı' => 'i']);
        return trim((string)preg_replace(['/\p{Mn}+/u', '/\s+/u'], ['', ' '], $s));
    }

    /** Suchwörter: Buchstaben und Ziffern, alles andere trennt. @return list<string> */
    public static function woerter(string $s): array { return preg_split('/[^\p{L}\d]+/u', self::norm($s), -1, PREG_SPLIT_NO_EMPTY) ?: []; }

    // ---- Mögliche Patientendaten

    /** Eine Schreibweise von Datum: 3.4.1951, 03.04.51, 1951-04-03, 3. April 1951 */
    private const DATUM = '(?<!\d)(?:\d{1,2}\. ?\d{1,2}\. ?(?:(?:19|20)\d{2}|\d{2})|(?:19|20)\d{2}-\d{2}-\d{2}|\d{1,2}\. ?(?:Jan|Feb|Mär|Mrz|Apr|Mai|Jun|Jul|Aug|Sep|Okt|Nov|Dez)\p{L}*\.? ?(?:19|20)\d{2})(?!\d)';
    /** Wörter, die vor einem Datum stehen und kein Name sind */
    private const KEIN_NAME = '(?!(?:Stand|Fassung|Version|Update|Seit|Vom|Ab|Bis|Am|Quartal|Datum|Beginn|Ende|Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag)\b)';

    /** Alter eines Datums in Tagen, null = kein Datum */
    private static function alter(string $s): ?int {
        if (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $s, $m)) [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d+)\. ?(\d+)\. ?(\d+)$/', $s, $m)) [$t, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d+)\. ?(\p{L}{3})\D*(\d{4})$/u', $s, $m)) {
            $mo = ['jan' => 1, 'feb' => 2, 'mär' => 3, 'mrz' => 3, 'apr' => 4, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'dez' => 12][mb_strtolower($m[2])] ?? 0;
            [$t, $j] = [(int)$m[1], (int)$m[3]];
        } else return null;
        if ($j < 100) $j += $j > (int)date('y') ? 1900 : 2000;
        return checkdate($mo, $t, $j) ? intdiv(time() - (int)mktime(0, 0, 0, $mo, $t, $j), 86400) : null;
    }

    private static function geburtsdatum(string $s): string {
        if (preg_match('/(?:\bgeb(?:oren|\.)?|\bgeburtsdatum|\bgeburtstag|\*)[^\n\d]{0,20}' . self::DATUM . '/iu', $s)) return 'einem Geburtsdatum';
        // Ein Wort eines Namens: Mustermann, Muster-Mann oder MUSTERMANN (Kürzel wie EBM zählen nicht)
        $wort = '\b' . self::KEIN_NAME . '(?:\p{Lu}\p{Ll}+|\p{Lu}{4,})(?:-\p{Lu}\p{L}+)?';
        foreach (explode("\n", $s) as $z) {
            if (!preg_match_all('/' . self::DATUM . '/iu', $z, $m)) continue;
            $tage = max(array_map(static fn(string $d): int => self::alter($d) ?? 0, $m[0]));
            if ($tage > 366 && preg_match("/$wort" . '[ ,]{1,3}(?:von |van |de )?(?:' . $wort . '|\p{Lu}{2,}\b)/u', $z)) return 'einem Namen mit Geburtsdatum';
            // Nur der Nachname: erst bei Daten, die mehr als zehn Jahre her sind
            if (preg_match_all("/$wort" . '[ ,;:]{1,3}(' . self::DATUM . ')/u', $z, $n) && array_filter($n[1], static fn(string $d): bool => (self::alter($d) ?? 0) > 3653)) return 'einem Namen mit Geburtsdatum';
        }
        return '';
    }

    /** Was wie eine Telefonnummer aussieht, aber keine ist: Pharmazentralnummern und Reihen fünfstelliger Abrechnungsziffern */
    private static function ohneZiffern(string $s): string {
        $s = (string)preg_replace('/\bPZN\b[ .:#-]*\d{7,8}(?!\d)/iu', ' ', $s);
        return (string)preg_replace_callback('~(?<![\d+/(-])\d{5}(?:[ ,;/]{1,3}\d{5})+(?![\d-])~', static function (array $m) use ($s): string {
            [$reihe, $pos] = $m[0];
            $davor = substr($s, max(0, $pos - 40), min(40, $pos));
            $ziffern = !preg_match('/\b(?:tel|handy|fax|mobil|ruf)/i', $davor) && (preg_match_all('/\d{5}/', $reihe) > 2 || preg_match('/\d[ ,;\/]+0/', $reihe) || preg_match('/\b(?:EBM|GOP|Ziffer|Abrechn|Leistung)/i', $davor));
            return $ziffern ? ' ' : $reihe;
        }, $s, -1, $n, PREG_OFFSET_CAPTURE);
    }

    /** „a, b und c“ @param list<string> $l */
    public static function reihe(array $l): string {
        $letzter = (string)array_pop($l);
        return ($l ? implode(', ', $l) . ' und ' : '') . $letzter;
    }

    /** Was nach Patientendaten aussieht; leer = nichts gefunden (nicht: nichts enthalten). @return list<string> */
    public static function funde(string $s): array {
        $aus = [];
        if (($g = self::geburtsdatum($s)) !== '') $aus[] = $g;
        if (preg_match_all('~(?<![\d.,:/-])(?:\+[1-9]\d{0,2}|0)[ ()/-]{0,3}\d(?:[ ()/-]{0,3}\d){5,12}(?![\d.]\d)~u', self::ohneZiffern($s), $m)
            && array_filter($m[0], static fn(string $t): bool => !preg_match('~\d{1,2}/(?:19|20)\d{2}|\d{4}-\d{2}-\d{2}~', $t))) $aus[] = 'einer Telefonnummer';
        if (preg_match('/(?<![\p{L}\d])(?:[A-Z] ?\d{3} ?\d{3} ?\d{3}|[a-z]\d{9})(?![\p{L}\d])/u', $s)) $aus[] = 'einer Versichertennummer';
        if (preg_match('/\bpat(?:ient(?:in|en)?)?(?:(?:ennummer|en-?nr|[. -]*(?:nr|nummer|id)\b)[.:# ]{0,4}\d{3,}|[.:# ]{0,4}(?!(?:19|20)\d{2}(?!\d))\d{3,})/iu', $s)) $aus[] = 'einer Patientennummer';
        if (preg_match('/\b(?:Herrn?|Frau|Hr\.|Fr\.|Patient(?:in|en)?) (?:(?:Prof|Dr)\. ){0,2}(?!Doktor|Kollege|Kollegin|Akte|Daten|Karte|Nummer|Und\b)\p{Lu}\p{Ll}+/u', $s)
            || preg_match('/\b(?:Hr|Fr) (?!Vormittag|Nachmittag|Morgen|Mittag|Abend|Früh|Kolleg)\p{Lu}\p{Ll}{3,}/u', $s)) $aus[] = 'dem Namen einer Person';
        if (preg_match_all('/[\p{L}\d._%+-]+@([\p{L}\d-]+\.)+\p{L}{2,}/u', $s, $m) && array_filter($m[0], static fn(string $a): bool => !preg_match('/[@.]example\.(org|com|net)$/i', $a))) $aus[] = 'einer E-Mail-Adresse';
        return $aus;
    }
}
