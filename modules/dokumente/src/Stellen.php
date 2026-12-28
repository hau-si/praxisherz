<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Fundstellen im Seitenbild: wo im Dokument Patient (Name, Geburtsdatum), Datum des Schreibens sowie die von der KI genannte Diagnose
 * und Medikamentenänderung stehen. Die Lage der Wörter kommt aus der Textebene der PDF (pdftotext -bbox); gezeichnet wird als
 * Rechtecke über dem Bild (SVG mit Attributen, keine Inline-Styles). Ergebnis je Fassung der Datei und der Angaben zwischengespeichert.
 */
final class Stellen {
    public const MAX_JE_SEITE = 40;
    public const KLASSEN = ['p' => 'Patient', 'd' => 'Datum', 'k' => 'Diagnose und Medikation'];

    private static function norm(string $w): string {
        return strtr(mb_strtolower(trim($w, " \t\n.,;:()[]{}\"'„“”‚‘*<>|")), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    }

    /** Übliche Schreibweisen eines Datums JJJJ-MM-TT. @return list<string> */
    private static function datumFormen(string $iso): array {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) return [];
        [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        return array_values(array_unique([sprintf('%02d.%02d.%04d', $t, $mo, $j), sprintf('%d.%d.%04d', $t, $mo, $j), sprintf('%02d.%02d.%02d', $t, $mo, $j % 100), sprintf('%04d-%02d-%02d', $j, $mo, $t), sprintf('%02d/%02d/%04d', $t, $mo, $j)]));
    }

    /**
     * Gesuchtes je Klasse: einzelne Wörter (jedes für sich) und Wortfolgen (nur zusammenhängend).
     * @return array{woerter:array<string,string>,folgen:list<array{0:string,1:list<string>}>}
     */
    public static function gesucht(array $d): array {
        $woerter = [];
        foreach ([(string)$d['p_nachname'], (string)$d['p_vorname']] as $name) {
            foreach (preg_split('/[\s-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $teil) if (mb_strlen($teil) >= 3) $woerter[self::norm($teil)] = 'p';
        }
        foreach (self::datumFormen((string)$d['p_geb']) as $f) $woerter[$f] = 'p';
        foreach (self::datumFormen((string)$d['datum']) as $f) $woerter[$f] ??= 'd';
        $folgen = [];
        foreach (Dokumente::kern($d)['stellen'] as $zitat) {
            $teile = array_values(array_filter(array_map(self::norm(...), preg_split('/\s+/u', $zitat, -1, PREG_SPLIT_NO_EMPTY) ?: []), fn($x) => $x !== ''));
            if (count($teile) >= 1 && mb_strlen(implode('', $teile)) >= 5) $folgen[] = ['k', array_slice($teile, 0, 12)];
        }
        return ['woerter' => $woerter, 'folgen' => $folgen];
    }

    /**
     * Rechtecke je Seite in Tausendsteln der Seite: [seite => [[klasse, x, y, breite, höhe], …]]. Ohne Textebene oder ohne Gesuchtes leer.
     * @return array<int,list<array{0:string,1:int,2:int,3:int,4:int}>>
     */
    public static function finden(array $d): array {
        $pdf = Dokumente::pfad($d);
        $g = self::gesucht($d);
        if (!is_file($pdf) || (!$g['woerter'] && !$g['folgen'])) return [];
        $cache = Speicher::ordner('vorschau') . '/' . (int)$d['id'] . '-stellen-' . substr(sha1(filemtime($pdf) . '|' . filesize($pdf) . '|' . json_encode($g)), 0, 12) . '.json';
        if (is_file($cache)) { $o = json_decode((string)file_get_contents($cache), true); if (is_array($o)) return $o; }
        [$code, $aus] = Verarbeitung::programm(['/usr/bin/pdftotext', '-bbox', '-l', (string)Verarbeitung::MAX_SEITEN, $pdf, '-']);
        $o = [];
        if ($code === 0 && preg_match_all('#<page width="([0-9.]+)" height="([0-9.]+)">(.*?)</page>#s', $aus, $seiten, PREG_SET_ORDER)) {
            foreach ($seiten as $nr => $s) {
                [$b, $h] = [(float)$s[1], (float)$s[2]];
                if ($b <= 0 || $h <= 0 || !preg_match_all('#<word xMin="([0-9.-]+)" yMin="([0-9.-]+)" xMax="([0-9.-]+)" yMax="([0-9.-]+)">([^<]*)</word>#', $s[3], $w, PREG_SET_ORDER)) continue;
                $norm = array_map(fn($x) => self::norm(html_entity_decode($x[5], ENT_QUOTES | ENT_HTML5, 'UTF-8')), $w);
                $treffer = [];   // Index des Worts → Klasse
                foreach ($norm as $i => $n) if (isset($g['woerter'][$n])) $treffer[$i] = $g['woerter'][$n];
                foreach ($g['folgen'] as [$klasse, $teile]) {
                    $n = count($teile);
                    for ($i = 0; $i + $n <= count($norm); $i++) {
                        if (array_slice($norm, $i, $n) === $teile) for ($j = $i; $j < $i + $n; $j++) $treffer[$j] ??= $klasse;
                    }
                }
                ksort($treffer);
                foreach (array_slice($treffer, 0, self::MAX_JE_SEITE, true) as $i => $klasse) {
                    $x = max(0.0, (float)$w[$i][1]); $y = max(0.0, (float)$w[$i][2]);
                    $o[$nr + 1][] = [$klasse, (int)round($x * 1000 / $b), (int)round($y * 1000 / $h), max(4, (int)round(((float)$w[$i][3] - $x) * 1000 / $b)), max(4, (int)round(((float)$w[$i][4] - $y) * 1000 / $h))];
                }
            }
        }
        foreach (glob(Speicher::ordner('vorschau') . '/' . (int)$d['id'] . '-stellen-*.json') ?: [] as $alt) @unlink($alt);
        file_put_contents($cache, json_encode($o));
        @chmod($cache, 0600);
        return $o;
    }

    /** Die Rechtecke einer Seite als Zeichnung über dem Seitenbild ('' = nichts gefunden). */
    public static function svg(array $rechtecke): string {
        if (!$rechtecke) return '';
        $o = '<svg class="dk-stellen" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true">';
        foreach ($rechtecke as [$klasse, $x, $y, $b, $h]) {
            if (!isset(self::KLASSEN[$klasse])) continue;
            $o .= '<rect class="' . $klasse . '" x="' . max(0, (int)$x - 3) . '" y="' . max(0, (int)$y - 2) . '" width="' . ((int)$b + 6) . '" height="' . ((int)$h + 4) . '" rx="3"/>';
        }
        return $o . '</svg>';
    }
}
