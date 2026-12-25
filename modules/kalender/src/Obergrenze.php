<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Höchstzahl einer Terminart am Tag und in der Woche (terminarten.max_tag, max_woche; leer = ohne Grenze), Montag bis Sonntag. Das Team vergibt mit Rückfrage auch mehr, online gilt sie fest.
 * Gezählt werden alle Termine außer abgesagten und verlegten, auch eingeschobene, dazu Zeiten, die gerade auf der Homepage stehen, von dort geholt oder am Telefonmenü gewählt werden: Dort kann noch jemand buchen.
 * Wer zählt und danach schreibt, tut beides in einem Speicher::schreiben; sonst könnten zwei gleichzeitige Klicks die Grenze überspringen.
 */
final class Obergrenze {
    public const MAX = ['max_tag' => 200, 'max_woche' => 999];

    /** @return array{termine:int, online:int, telefon:int} Termine ohne $ohne; online = angeboten oder wird geholt, telefon = hält das Telefonmenü */
    private static function zahl(string $art, string $von, string $bis, int $ohne = 0): array {
        return ['termine' => Speicher::zahl("SELECT COUNT(*) FROM termine WHERE terminart = ? AND tag BETWEEN ? AND ? AND stand NOT IN ('abgesagt', 'verlegt') AND id <> CAST(? AS INTEGER)", [$art, $von, $bis, $ohne]),
            'online' => Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND tag BETWEEN ? AND ? AND stand IN ('angeboten', 'wird_geholt')", [$art, $von, $bis]),
            'telefon' => Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten' AND terminart = ? AND tag BETWEEN ? AND ?", [$art, $von, $bis])];
    }

    /** @return array{0:string, 1:string} Montag und Sonntag der Woche */
    private static function woche(string $tag): array { return [$mo = Zeit::montag($tag), Zeit::plus($mo, 6)]; }

    /**
     * Wie viele Termine sind noch erlaubt? $ohne = Termin, der verlegt wird: Er zählt nicht mit, und am selben Tag oder in derselben Woche geht es auch, wenn dort schon zu viele sind.
     * $ohneMenue = ohne das, was das Telefonmenü gerade hält.
     * @return array{tag:?int, woche:?int, text:string} null = ohne Grenze, unter 0 = bewusst mehr vergeben; text = warum nichts mehr geht, '' = es geht
     */
    public static function rest(string $art, string $tag, int $ohne = 0, bool $ohneMenue = false): array {
        $a = Terminarten::eine($art) ?? [];
        $o = ['tag' => null, 'woche' => null, 'text' => ''];
        if (($a['max_tag'] ?? null) === null && ($a['max_woche'] ?? null) === null) return $o;
        $eigen = $ohne ? (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ? AND terminart = ?', [$ohne, $art])['tag'] ?? '') : '';
        [$mo, $so] = self::woche($tag);
        foreach (['tag' => [$tag, $tag, 'An diesem Tag', 'am Tag'], 'woche' => [$mo, $so, 'In dieser Woche', 'in der Woche']] as $was => [$von, $bis, $wo, $je]) {
            if (($max = $a['max_' . $was]) === null) continue;
            $n = self::zahl($art, $von, $bis, $ohne);
            if ($ohneMenue) $n['telefon'] = 0;
            $o[$was] = (int)$max - $n['termine'] - $n['online'] - $n['telefon'];
            if ($eigen !== '' && $eigen >= $von && $eigen <= $bis) $o[$was] = max(1, $o[$was]);
            if ($o[$was] < 1 && $o['text'] === '') $o['text'] = $n['online'] || $n['telefon'] ? $n['termine'] . ' vergeben' . ($n['online'] ? ($n['telefon'] ? ', ' : ' und ') . $n['online'] . ' online angeboten' : '') . ($n['telefon'] ? ' und ' . $n['telefon'] . ' gerade am Telefon' : '') . ', höchstens ' . $max . ' ' . $je . '.' : $wo . ' sind schon ' . $n['termine'] . ' von ' . $max . ' vergeben.';
        }
        return $o;
    }

    /**
     * So viele Zeiten dürfen an diesem Tag insgesamt auf der Homepage stehen. Auch von der Höchstzahl geht nur der eingestellte Anteil hinaus; ist mehr vergeben als erlaubt, gehen die spätesten zurück.
     * $da = so viele stehen an dem Tag schon dort und dürften bleiben, $dazu = in derselben Woche an anderen Tagen eben erst ausgesucht (nur für die Auskunft).
     * @return array{bleibt:int, neu:int} bleibt = so viele der vorhandenen, neu = so viele zusammen mit neuen. Was das Telefonmenü gerade hält, nimmt der Homepage nichts weg, was schon dort steht; neue Zeiten kommen solange nicht dazu.
     */
    public static function online(array $a, string $tag, int $da, int $dazu = 0): array {
        $o = ['bleibt' => PHP_INT_MAX, 'neu' => PHP_INT_MAX];
        if ($a['max_tag'] === null && $a['max_woche'] === null) return $o;
        $art = (string)$a['kennung'];
        $rest = self::rest($art, $tag, 0, true);
        $anteil = static fn(int $max, string $von, string $bis): int => intdiv($max * (int)$a['homepage_anteil'], 100) - Speicher::zahl("SELECT COUNT(*) FROM termine WHERE quelle = 'homepage' AND terminart = ? AND tag BETWEEN ? AND ? AND stand NOT IN ('abgesagt', 'verlegt')", [$art, $von, $bis]);
        if ($rest['tag'] !== null) $o['bleibt'] = $o['neu'] = min($da + $rest['tag'], $anteil((int)$a['max_tag'], $tag, $tag));
        if ($rest['woche'] !== null) {
            [$mo, $so] = self::woche($tag);
            $vor = $nach = 0;
            foreach (Speicher::zeilen("SELECT tag, COUNT(*) AS n FROM online WHERE terminart = ? AND tag BETWEEN ? AND ? AND tag <> ? AND stand IN ('angeboten', 'wird_geholt') AND bleibt = 0 GROUP BY tag", [$art, $mo, $so, $tag]) as $z) if ($z['tag'] < $tag) $vor += (int)$z['n']; else $nach += (int)$z['n'];
            $woche = min($da + $vor + $nach + $rest['woche'], $anteil((int)$a['max_woche'], $mo, $so));
            $o = ['bleibt' => min($o['bleibt'], $woche - $vor), 'neu' => min($o['neu'], $woche - $vor - $nach - $dazu)];
        }
        // Gehaltenes nur von dem abziehen, was noch frei wäre: Der Anteil der Homepage ändert sich dadurch nicht
        if ($rest['tag'] !== null && ($n = self::zahl($art, $tag, $tag)['telefon'])) $o['neu'] = min($o['neu'], $da + $rest['tag'] - $n);
        if ($rest['woche'] !== null && ($n = self::zahl($art, $mo, $so)['telefon'])) $o['neu'] = min($o['neu'], $da + $rest['woche'] - $n);
        return ['bleibt' => max(0, $o['bleibt']), 'neu' => max(0, $o['neu'])];
    }

    /** Angaben aus dem Formular; leeres Feld = ohne Grenze. @return array{max_tag:?int, max_woche:?int} */
    public static function lesen(array $in): array {
        $o = [];
        foreach (self::MAX as $feld => $max) {
            $t = is_scalar($in[$feld] ?? null) ? trim((string)$in[$feld]) : '';
            if ($t !== '' && (!ctype_digit($t) || strlen($t) > 4 || (int)$t < 1 || (int)$t > $max)) throw new \InvalidArgumentException('Höchstens ' . ($feld === 'max_tag' ? 'am Tag' : 'in der Woche') . ': bitte 1 bis ' . $max . ' oder leer lassen.');
            $o[$feld] = $t === '' ? null : (int)$t;
        }
        return $o;
    }

    public static function speichern(string $art, array $in): void {
        $n = self::lesen($in);
        if (!Speicher::tun('UPDATE terminarten SET max_tag = ?, max_woche = ? WHERE kennung = ?', [$n['max_tag'], $n['max_woche'], $art])) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
    }

    /** „3 am Tag, 10 in der Woche“ oder „ohne Grenze“ */
    public static function wert(array $a): string { return implode(', ', array_filter([$a['max_tag'] !== null ? $a['max_tag'] . ' am Tag' : '', $a['max_woche'] !== null ? $a['max_woche'] . ' in der Woche' : ''])) ?: 'ohne Grenze'; }
}
