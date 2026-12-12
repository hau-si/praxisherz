<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/** Eine Angabe, die die Formel braucht, fehlt noch (kein Fehler der Formel). */
final class FormelFehlt extends \RuntimeException {
    public function __construct(public readonly string $name) { parent::__construct('Angabe fehlt: ' . $name); }
}

/**
 * Rechenformeln der Scores: eine kleine, eigene Formelsprache wie in der Tabellenkalkulation. Es wird nie Programmcode ausgeführt;
 * die Formel wird in einen Baum zerlegt und nur dieser berechnet.
 *
 *   Zahlen 3 · 2,5 · 2.5      Rechnen + - * / ^ ( )      Vergleiche < <= > >= = <>      Logik und · oder · nicht
 *   Funktionen (Trenner ist das Semikolon): wenn(Bedingung; dann; sonst), min, max, runden(x; Stellen), aufrunden, abrunden, abs,
 *   wurzel, ln, log10, exp, summe(a; b; …)
 *   Namen: Kennungen der Felder und früherer Ergebnisse, dazu alter, weiblich, maennlich und summe (Punkte aller Felder).
 * Wahr ist 1, falsch 0.
 */
final class Formel {
    public const MAX_LAENGE = 600;
    private const MAX_TIEFE = 40;
    /** Funktion → [kleinste, größte Zahl der Argumente] */
    public const FUNKTIONEN = ['wenn' => [3, 3], 'min' => [1, 20], 'max' => [1, 20], 'runden' => [1, 2], 'aufrunden' => [1, 1], 'abrunden' => [1, 1], 'abs' => [1, 1],
        'wurzel' => [1, 1], 'ln' => [1, 1], 'log10' => [1, 1], 'exp' => [1, 1], 'summe' => [1, 40]];
    private const WOERTER = ['und', 'oder', 'nicht'];

    /** @var list<array{0:string,1:string|float}> */
    private array $zeichen = [];
    private int $pos = 0;
    private int $tiefe = 0;

    private function __construct() {}

    /** Zerlegt die Formel in einen Baum. Wirft InvalidArgumentException mit verständlicher Meldung. */
    public static function lesen(string $formel): array {
        $formel = trim($formel);
        if ($formel === '') throw new \InvalidArgumentException('Die Formel ist leer.');
        if (strlen($formel) > self::MAX_LAENGE) throw new \InvalidArgumentException('Die Formel ist zu lang (höchstens ' . self::MAX_LAENGE . ' Zeichen).');
        $f = new self();
        $f->zerlegen($formel);
        $baum = $f->oder();
        if ($f->pos < count($f->zeichen)) throw new \InvalidArgumentException('Formel: unerwartetes „' . $f->zeichen[$f->pos][1] . '“.');
        return $baum;
    }

    /** Namen (Felder, Ergebnisse, alter …), die die Formel verwendet. @return list<string> */
    public static function namen(array $baum): array {
        $o = [];
        $lauf = static function (array $k) use (&$lauf, &$o): void {
            if ($k[0] === 'name') $o[$k[1]] = true;
            foreach ($k as $i => $teil) {
                if ($i === 0) continue;
                if (is_array($teil) && isset($teil[0]) && is_string($teil[0])) $lauf($teil);
                elseif (is_array($teil)) foreach ($teil as $x) if (is_array($x)) $lauf($x);
            }
        };
        $lauf($baum);
        return array_keys($o);
    }

    /**
     * Berechnet den Baum. $werte: Name → Zahl oder null (Angabe fehlt noch → FormelFehlt).
     * Wirft RuntimeException, wenn das Ergebnis keine Zahl ist (Teilen durch 0, Wurzel aus einer negativen Zahl …).
     */
    public static function rechnen(array $baum, array $werte): float {
        $w = self::wert($baum, $werte);
        if (!is_finite($w)) throw new \RuntimeException('Das Ergebnis ist keine Zahl.');
        return $w;
    }

    private static function wert(array $k, array $werte): float {
        switch ($k[0]) {
            case 'zahl':
                return $k[1];
            case 'name':
                if (!array_key_exists($k[1], $werte)) throw new \RuntimeException('Unbekannter Name „' . $k[1] . '“.');
                if ($werte[$k[1]] === null) throw new FormelFehlt($k[1]);
                return (float)$werte[$k[1]];
            case 'minus':
                return -self::wert($k[1], $werte);
            case 'nicht':
                return self::wert($k[1], $werte) != 0.0 ? 0.0 : 1.0;
            case 'und':
                return self::wert($k[1], $werte) != 0.0 && self::wert($k[2], $werte) != 0.0 ? 1.0 : 0.0;
            case 'oder':
                return self::wert($k[1], $werte) != 0.0 || self::wert($k[2], $werte) != 0.0 ? 1.0 : 0.0;
            case 'op':
                $a = self::wert($k[2], $werte);
                $b = self::wert($k[3], $werte);
                switch ($k[1]) {
                    case '+': return $a + $b;
                    case '-': return $a - $b;
                    case '*': return $a * $b;
                    case '/':
                        if ($b == 0.0) throw new \RuntimeException('Teilen durch 0.');
                        return $a / $b;
                    case '^':
                        $p = $a == 0.0 && $b < 0 ? NAN : $a ** $b;
                        if (!is_float($p) && !is_int($p) || is_nan((float)$p)) throw new \RuntimeException('Potenz nicht berechenbar.');
                        return (float)$p;
                    case '<': return $a < $b ? 1.0 : 0.0;
                    case '<=': return $a <= $b ? 1.0 : 0.0;
                    case '>': return $a > $b ? 1.0 : 0.0;
                    case '>=': return $a >= $b ? 1.0 : 0.0;
                    case '=': return abs($a - $b) < 1e-9 ? 1.0 : 0.0;
                    default: return abs($a - $b) < 1e-9 ? 0.0 : 1.0;
                }
            case 'fn':
                if ($k[1] === 'wenn') return self::wert($k[2][0], $werte) != 0.0 ? self::wert($k[2][1], $werte) : self::wert($k[2][2], $werte);
                $a = array_map(static fn(array $x): float => self::wert($x, $werte), $k[2]);
                switch ($k[1]) {
                    case 'min': return min($a);
                    case 'max': return max($a);
                    case 'summe': return array_sum($a);
                    case 'runden': return self::runden($a[0], (int)($a[1] ?? 0));
                    case 'aufrunden': return ceil($a[0]);
                    case 'abrunden': return floor($a[0]);
                    case 'abs': return abs($a[0]);
                    case 'wurzel':
                        if ($a[0] < 0) throw new \RuntimeException('Wurzel aus einer negativen Zahl.');
                        return sqrt($a[0]);
                    case 'ln':
                    case 'log10':
                        if ($a[0] <= 0) throw new \RuntimeException('Logarithmus nur für Zahlen über 0.');
                        return $k[1] === 'ln' ? log($a[0]) : log10($a[0]);
                    default: return exp($a[0]);
                }
        }
        throw new \RuntimeException('Formel nicht lesbar.');
    }

    /** Kaufmännisch runden (0,5 von der Null weg), mit kleinem Ausgleich für Binärbrüche (1,005 → 1,01). */
    public static function runden(float $x, int $stellen): float {
        $stellen = max(0, min(6, $stellen));
        $r = round($x + ($x >= 0 ? 1 : -1) * 1e-9, $stellen, PHP_ROUND_HALF_UP);
        return $r == 0.0 ? 0.0 : $r;   // nie „-0“
    }

    // ---- Zerlegen ----------------------------------------------------------------------------------------------------------

    private function zerlegen(string $s): void {
        $n = strlen($s);
        for ($i = 0; $i < $n;) {
            $c = $s[$i];
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") { $i++; continue; }
            if (preg_match('/\G\d+(?:[.,]\d+)?/', $s, $m, 0, $i)) {
                $this->zeichen[] = ['zahl', (float)str_replace(',', '.', $m[0])];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/\G[A-Za-z][A-Za-z0-9_]{0,31}/', $s, $m, 0, $i)) {
                $wort = strtolower($m[0]);
                $this->zeichen[] = [in_array($wort, self::WOERTER, true) ? $wort : 'name', $wort];
                $i += strlen($m[0]);
                continue;
            }
            $zwei = substr($s, $i, 2);
            if (in_array($zwei, ['<=', '>=', '<>', '!='], true)) { $this->zeichen[] = ['op', $zwei === '!=' ? '<>' : $zwei]; $i += 2; continue; }
            if (str_contains('+-*/^<>=', $c)) { $this->zeichen[] = ['op', $c]; $i++; continue; }
            if ($c === '(' || $c === ')' || $c === ';') { $this->zeichen[] = [$c, $c]; $i++; continue; }
            throw new \InvalidArgumentException('Formel: Zeichen „' . mb_substr(substr($s, $i), 0, 1) . '“ ist nicht erlaubt.' . ($c === ',' ? ' Mehrere Werte in einer Funktion trennt das Semikolon.' : ''));
        }
        if (count($this->zeichen) > 400) throw new \InvalidArgumentException('Die Formel ist zu lang.');
    }

    private function ist(string $art, ?string $wert = null): bool {
        $z = $this->zeichen[$this->pos] ?? null;
        return $z !== null && $z[0] === $art && ($wert === null || $z[1] === $wert);
    }

    private function tiefer(): void {
        if (++$this->tiefe > self::MAX_TIEFE) throw new \InvalidArgumentException('Die Formel ist zu tief verschachtelt.');
    }

    private function oder(): array {
        $this->tiefer();
        $l = $this->und();
        while ($this->ist('oder')) { $this->pos++; $l = ['oder', $l, $this->und()]; }
        $this->tiefe--;
        return $l;
    }

    private function und(): array {
        $l = $this->nicht();
        while ($this->ist('und')) { $this->pos++; $l = ['und', $l, $this->nicht()]; }
        return $l;
    }

    private function nicht(): array {
        if ($this->ist('nicht')) {
            $this->pos++;
            $this->tiefer();
            $k = ['nicht', $this->nicht()];
            $this->tiefe--;
            return $k;
        }
        return $this->vergleich();
    }

    private function vergleich(): array {
        $l = $this->summe();
        if ($this->ist('op') && in_array($this->zeichen[$this->pos][1], ['<', '<=', '>', '>=', '=', '<>'], true)) {
            $op = (string)$this->zeichen[$this->pos++][1];
            $l = ['op', $op, $l, $this->summe()];
            if ($this->ist('op') && in_array($this->zeichen[$this->pos][1], ['<', '<=', '>', '>=', '=', '<>'], true)) {
                throw new \InvalidArgumentException('Formel: Zwei Vergleiche hintereinander bitte mit „und“ verbinden (z. B. a >= 1 und a < 5).');
            }
        }
        return $l;
    }

    private function summe(): array {
        $l = $this->produkt();
        while ($this->ist('op', '+') || $this->ist('op', '-')) { $op = (string)$this->zeichen[$this->pos++][1]; $l = ['op', $op, $l, $this->produkt()]; }
        return $l;
    }

    private function produkt(): array {
        $l = $this->vorzeichen();
        while ($this->ist('op', '*') || $this->ist('op', '/')) { $op = (string)$this->zeichen[$this->pos++][1]; $l = ['op', $op, $l, $this->vorzeichen()]; }
        return $l;
    }

    private function vorzeichen(): array {
        if ($this->ist('op', '-') || $this->ist('op', '+')) {
            $minus = $this->zeichen[$this->pos++][1] === '-';
            $this->tiefer();
            $k = $this->vorzeichen();
            $this->tiefe--;
            return $minus ? ['minus', $k] : $k;
        }
        return $this->potenz();
    }

    /** a ^ b bindet stärker als das Vorzeichen davor (-2 ^ 2 = -4) und von rechts (2 ^ 3 ^ 2 = 2 ^ 9). */
    private function potenz(): array {
        $l = $this->glied();
        if ($this->ist('op', '^')) {
            $this->pos++;
            $this->tiefer();
            $l = ['op', '^', $l, $this->vorzeichen()];
            $this->tiefe--;
        }
        return $l;
    }

    private function glied(): array {
        $z = $this->zeichen[$this->pos] ?? null;
        if ($z === null) throw new \InvalidArgumentException('Formel: Am Ende fehlt etwas.');
        if ($z[0] === 'zahl') { $this->pos++; return ['zahl', (float)$z[1]]; }
        if ($z[0] === '(') {
            $this->pos++;
            $k = $this->oder();
            if (!$this->ist(')')) throw new \InvalidArgumentException('Formel: Eine Klammer „)“ fehlt.');
            $this->pos++;
            return $k;
        }
        if ($z[0] === 'name') {
            $name = (string)$z[1];
            $this->pos++;
            if (!$this->ist('(')) {
                if (isset(self::FUNKTIONEN[$name]) && $name !== 'summe') throw new \InvalidArgumentException('Formel: Nach „' . $name . '“ fehlt die Klammer.');
                return ['name', $name];
            }
            if (!isset(self::FUNKTIONEN[$name])) throw new \InvalidArgumentException('Formel: Die Funktion „' . $name . '“ gibt es nicht.');
            $this->pos++;
            $args = [];
            if (!$this->ist(')')) {
                do { $args[] = $this->oder(); } while ($this->ist(';') && ++$this->pos);
            }
            if (!$this->ist(')')) throw new \InvalidArgumentException('Formel: Bei „' . $name . '(…)“ fehlt die Klammer „)“ oder ein Semikolon.');
            $this->pos++;
            [$min, $max] = self::FUNKTIONEN[$name];
            if (count($args) < $min || count($args) > $max) {
                throw new \InvalidArgumentException('Formel: „' . $name . '“ braucht ' . ($min === $max ? $min : $min . ' bis ' . $max) . ' Angabe' . ($max === 1 ? '' : 'n') . ', getrennt mit Semikolon.');
            }
            return ['fn', $name, $args];
        }
        throw new \InvalidArgumentException('Formel: unerwartetes „' . $z[1] . '“.');
    }
}
