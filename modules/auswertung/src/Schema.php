<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Prüft Daten gegen ein JSON-Schema aus lib/. Kennt nur die Schlüsselwörter, die dort vorkommen; ein unbekanntes ist ein Programmfehler und wird nie still übergangen.
 * Meldungen nennen nur Stellen, die im Schema stehen, nie einen gelieferten Wert oder Namen: Sie dürfen ins Protokoll.
 */
final class Schema {
    private const TEXT = ['$schema', '$defs', 'title', 'description'];
    private function __construct(private \stdClass $wurzel) {}

    /** @param mixed $wert aus json_decode ohne „assoc“ (Objekte als stdClass) @throws \InvalidArgumentException */
    public static function pruefen(string $datei, mixed $wert): void {
        $s = json_decode((string)file_get_contents($datei), false, 64, JSON_THROW_ON_ERROR);
        (new self($s))->los($s, $wert, '');
    }

    /** Prüfer für viele gleiche Stücke eines Schemas (Name in „$defs“): liest die Datei nur einmal. @return \Closure(mixed):void */
    public static function stueck(string $datei, string $name): \Closure {
        $s = json_decode((string)file_get_contents($datei), false, 64, JSON_THROW_ON_ERROR); $x = new self($s);
        return static function (mixed $w) use ($x, $s, $name): void { $x->los($s->{'$defs'}->$name, $w, ''); };
    }

    private function nein(string $ort): never { throw new \InvalidArgumentException('Das Format passt nicht (' . ($ort === '' ? 'Anfang' : ltrim($ort, '.')) . ').'); }
    private function passt(\stdClass $s, mixed $w): bool { try { $this->los($s, $w, ''); return true; } catch (\InvalidArgumentException) { return false; } }

    private function los(\stdClass $s, mixed $w, string $ort): void {
        $zahl = is_int($w); $text = is_string($w); $liste = is_array($w); $objekt = $w instanceof \stdClass;
        foreach (get_object_vars($s) as $k => $v) {
            if (in_array($k, self::TEXT, true)) continue;
            $ok = match ($k) {
                'type' => match ($v) { 'integer' => $zahl, 'string' => $text, 'array' => $liste, 'object' => $objekt },
                'const' => $w === $v,
                'enum' => in_array($w, $v, true),
                'pattern' => !$text || preg_match('~' . str_replace('~', '\~', $v) . '~uD', $w) === 1,
                'minLength' => !$text || mb_strlen($w) >= $v,
                'maxLength' => !$text || mb_strlen($w) <= $v,
                'minimum' => !$zahl || $w >= $v,
                'maximum' => !$zahl || $w <= $v,
                'minItems' => !$liste || count($w) >= $v,
                'maxItems' => !$liste || count($w) <= $v,
                'minProperties' => !$objekt || count(get_object_vars($w)) >= $v,
                'maxProperties' => !$objekt || count(get_object_vars($w)) <= $v,
                'required' => !$objekt || array_filter($v, static fn(string $f): bool => !property_exists($w, $f)) === [],
                'not' => !$this->passt($v, $w),
                'anyOf' => array_filter($v, fn(\stdClass $x): bool => $this->passt($x, $w)) !== [],
                'additionalProperties', 'items', 'prefixItems', 'properties', 'propertyNames', '$ref' => true,
            };
            if (!$ok) $this->nein($ort);
        }
        if (isset($s->{'$ref'})) $this->los($this->wurzel->{'$defs'}->{substr($s->{'$ref'}, 8)}, $w, $ort);
        if ($liste && isset($s->items)) foreach ($w as $x) $this->los($s->items, $x, $ort);
        if ($liste && isset($s->prefixItems)) foreach ($s->prefixItems as $i => $x) if (array_key_exists($i, $w)) $this->los($x, $w[$i], $ort);      // feste Plätze: [Tag, Nummer, …]
        if (!$objekt) return;
        $weitere = $s->additionalProperties ?? true;
        foreach (get_object_vars($w) as $name => $x) {
            $name = (string)$name;
            if (isset($s->propertyNames)) $this->los($s->propertyNames, $name, $ort);
            if (isset($s->properties->$name)) $this->los($s->properties->$name, $x, $ort . '.' . $name);
            elseif ($weitere === false) $this->nein($ort . ', unbekanntes Feld');
            elseif ($weitere instanceof \stdClass) $this->los($weitere, $x, $ort);
        }
    }
}
