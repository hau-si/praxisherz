<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Entwurf für die Akte: vier Felder. Liest die Antwort der KI streng (genau diese Felder, nichts dazu, nichts doppelt), baut den Text für die
 * Akte und sucht Zahlen, die im Gespräch so nicht vorkommen (Dosierungen!). Reine Rechenstelle ohne Datenbank.
 */
final class Entwurf {
    public const FELDER = ['anamnese' => 'Anamnese', 'befund' => 'Befund', 'therapie' => 'Therapie', 'prozedere' => 'Prozedere'];
    /** Je Feld; ein Freitext-Eintrag in T2med fasst 4000 Zeichen, die Überschrift braucht etwas davon. */
    public const MAX = 3900;
    /** So viel nimmt der Entwurf beim Speichern an; über MAX lässt er sich nicht übertragen, geht aber nie verloren. */
    public const SPEICHER_MAX = 20000;

    public static function leer(): array { return array_fill_keys(array_keys(self::FELDER), ''); }

    public static function istLeer(array $e): bool { return trim(implode('', array_intersect_key($e, self::FELDER))) === ''; }

    /** Felder aus einem Formular oder der Datenbank: nur bekannte, immer Text. */
    public static function pruefen(array $roh): array {
        $e = self::leer();
        foreach ($e as $f => $_) {
            $t = is_string($roh[$f] ?? null) ? self::sauber($roh[$f]) : '';
            if (mb_strlen($t) > self::SPEICHER_MAX) throw new \InvalidArgumentException(self::FELDER[$f] . ' ist zu lang (höchstens ' . self::SPEICHER_MAX . ' Zeichen).');
            $e[$f] = $t;
        }
        return $e;
    }

    public static function sauber(string $t): string {
        $t = mb_scrub(str_replace(["\r\n", "\r"], "\n", $t), 'UTF-8');
        return trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', $t));
    }

    /** Antwort der KI lesen; jede Abweichung ist ein Fehler, nie ein halber Entwurf. */
    public static function ausAntwort(string $antwort): array {
        $t = trim($antwort);
        if (preg_match('/^`{3}(?:json)?\s*\n(.*)\n\s*`{3}$/Dsi', $t, $m)) $t = trim($m[1]);
        $d = json_decode($t, true, 8);
        $falsch = static fn(string $was): \RuntimeException => new \RuntimeException('Die Antwort der KI hat nicht die erwartete Form (' . $was . ').');
        if (!is_array($d) || array_is_list($d)) throw $falsch('kein JSON-Objekt');
        if (array_diff_key($d, self::FELDER)) throw $falsch('unbekanntes Feld');
        if (array_diff_key(self::FELDER, $d)) throw $falsch('ein Feld fehlt');
        foreach ($d as $f => $w) {
            if ($w !== null && !is_string($w)) throw $falsch(self::FELDER[$f] . ' ist kein Text');
            $d[$f] = self::sauber((string)$w);
        }
        // json_decode nimmt bei doppelten Feldern still das letzte. Alle Werte sind Text, also ist jeder Text vor „:“ ein Feldname.
        if (preg_match_all('/"(?:[^"\\\\]|\\\\.)*+"\s*+(:?)/s', $t, $m) === false || count(array_filter($m[1])) !== count(self::FELDER)) throw $falsch('ein Feld kommt doppelt vor');
        return self::pruefen($d);
    }

    /** Ein Text für die Akte: nur gefüllte Felder, Überschrift in eigener Zeile. */
    public static function block(array $e): string {
        $o = [];
        foreach (self::FELDER as $f => $name) if (trim((string)($e[$f] ?? '')) !== '') $o[] = mb_strtoupper($name) . "\n" . trim((string)$e[$f]);
        return implode("\n\n", $o);
    }

    // ---- Zahlen prüfen ---------------------------------------------------------------------------------------------------------
    private const ZAHL = '/(?<![\p{L}\d])\d+(?:[.,:\/]\d+)*(?:\s?[-–]\s?\d+(?:[.,]\d+)?)*/u';

    /**
     * Zahlen im Entwurf, die im Gespräch so nicht vorkommen (je Feld, mit dem nächsten Wort: „40 mg“). Ein Hinweis zum Nachsehen, kein Urteil:
     * Umgerechnetes und Zusammengefasstes steht hier auch, und eine richtige Zahl kann an der falschen Stelle stehen.
     * @return array<string, list<string>>
     */
    public static function neueZahlen(array $entwurf, string $gespraech): array {
        $da = [];
        $text = self::worteZuZahlen($gespraech);
        preg_match_all(self::ZAHL, $text, $m);
        foreach ($m[0] as $z) { $da[self::norm($z)] = true; foreach (preg_split('/[-–]/u', $z) ?: [] as $teil) $da[self::norm($teil)] = true; }
        // „eins null eins“ steht einzeln da und wird im Entwurf zu 1-0-1
        if (preg_match_all('/(?<!\d)\d(?:[\s,]+\d){2,3}(?!\d)/u', $text, $m)) foreach ($m[0] as $z) $da[(string)preg_replace('/[\s,]+/u', '-', $z)] = true;
        // Fieber wird oft ohne Komma gesprochen: „achtunddreißig fünf“
        if (preg_match_all('/(?<![\d,.])(3[5-9]|4[0-2])\s+(\d)(?!\d|[,.]\d)/u', $text, $m, PREG_SET_ORDER)) foreach ($m as $z) $da[self::norm("$z[1],$z[2]")] = true;
        $o = [];
        foreach (self::FELDER as $f => $_) {
            if (!preg_match_all('/(' . substr(self::ZAHL, 1, -2) . ')(\s?(?:%|°C?|[\p{L}µ][\p{L}\/²]*))?/u', (string)($entwurf[$f] ?? ''), $m, PREG_SET_ORDER)) continue;
            foreach ($m as $z) if (!isset($da[self::norm($z[1])])) $o[$f][trim($z[0])] = true;
            if (isset($o[$f])) $o[$f] = array_map('strval', array_keys($o[$f]));
        }
        return $o;
    }

    private static function norm(string $z): string {
        $z = str_replace(['–', '.', ' '], ['-', ',', ''], $z);
        return implode('-', array_map(static function (string $t): string {
            if (preg_match('/^\d+,\d+$/D', $t)) $t = rtrim(rtrim($t, '0'), ',');       // 2,50 = 2,5
            return ltrim($t, '0') === '' ? '0' : (str_starts_with($l = ltrim($t, '0'), ',') ? '0' . $l : $l);
        }, explode('-', $z)));
    }

    /** Gesprochene Zahlen bis 999999 als Ziffern („zwanzig“, „fünfhundert“, „zwei Komma fünf“), damit „20 mg“ im Entwurf nicht als neu gilt. */
    public static function worteZuZahlen(string $t): string {
        $w = self::worte();
        $t = (string)preg_replace_callback('/\p{L}{3,}/u', static function (array $m) use ($w): string {
            $x = str_replace('ß', 'ss', mb_strtolower($m[0]));
            if (isset($w[$x])) return $w[$x];
            if (str_contains($x, 'tausend')) {
                [$a, $b] = explode('tausend', $x, 2);
                if (($a === '' || isset($w[$a])) && ($b === '' || isset($w[$b])) && ctype_digit((string)($w[$a] ?? '1')) && ctype_digit((string)($w[$b] ?? '0'))) return (string)((int)($w[$a] ?? 1) * 1000 + (int)($w[$b] ?? 0));
            }
            return $m[0];
        }, $t);
        return (string)preg_replace('/(\d+)\s+komma\s+(\d)(?:\s+(\d)(?![\d]))?/iu', '$1,$2$3', $t);
    }

    /** @return array<string, string> Zahlwort → Ziffern, 0 bis 999 */
    private static function worte(): array {
        static $w = null;
        if ($w !== null) return $w;
        $bis19 = ['null', 'ein', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun', 'zehn', 'elf', 'zwölf', 'dreizehn', 'vierzehn', 'fünfzehn', 'sechzehn', 'siebzehn', 'achtzehn', 'neunzehn'];
        $zehner = [2 => 'zwanzig', 'dreissig', 'vierzig', 'fünfzig', 'sechzig', 'siebzig', 'achtzig', 'neunzig'];
        $w = ['eins' => '1', 'eine' => '1', 'einen' => '1', 'einer' => '1', 'einem' => '1', 'zwo' => '2', 'halb' => '0,5', 'halbe' => '0,5', 'halben' => '0,5', 'eineinhalb' => '1,5', 'anderthalb' => '1,5', 'zweieinhalb' => '2,5', 'dreieinhalb' => '3,5',
            'einmal' => '1', 'zweimal' => '2', 'dreimal' => '3', 'viermal' => '4', 'fünfmal' => '5', 'sechsmal' => '6'];
        $u = static function (int $n) use ($bis19, $zehner): string {
            if ($n < 20) return $bis19[$n];
            return ($n % 10 ? $bis19[$n % 10] . 'und' : '') . $zehner[intdiv($n, 10)];
        };
        for ($n = 0; $n < 1000; $n++) {
            $h = intdiv($n, 100); $r = $n % 100;
            if ($h === 0) { $w[$u($n)] = (string)$n; continue; }
            foreach ($h === 1 ? ['einhundert', 'hundert'] : [$bis19[$h] . 'hundert'] as $vor) {
                $w[$vor . ($r ? $u($r) : '')] = (string)$n;
                if ($r === 1) $w[$vor . 'eins'] = (string)$n;
            }
        }
        return $w;
    }
}
