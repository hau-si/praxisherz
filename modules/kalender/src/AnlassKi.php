<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Letzter Schritt der Suche „Worum geht es?“: Findet die Liste nichts, sucht die KI der Basis den passenden Anlass aus. Vorgabe aus. An die KI gehen nur die Namen der eingeschalteten Anlässe und der
 * getippte Satz ohne Ziffern und Adressen, nie etwas aus der Patientenkarte. Die KI wählt nur aus der Liste; gewählt wird immer vom Team.
 */
final class AnlassKi {
    public const SATZ_MAX = 200;
    /** So lange wartet die Seite höchstens (Sekunden). */
    public const WARTEN = 20;
    private const ANWEISUNG = 'Du ordnest in einer Arztpraxis einen kurzen Satz einem Anliegen aus einer festen Liste zu. Antworte nur als JSON: {"nr": [Zahl, …]} mit höchstens drei Nummern aus der Liste, die passendste zuerst. Passt nichts, antworte {"nr": []}. Erfinde nichts, stelle keine Diagnose und gib keinen Rat.';

    /** @return array{anbieter:string, zugestimmt:array{name:string, zeit:int, anbieter:string}|null} */
    public static function einstellung(): array {
        $d = json_decode(Speicher::wert('anlass_ki'), true);
        return ['anbieter' => is_string($d['anbieter'] ?? null) ? $d['anbieter'] : '', 'zugestimmt' => is_array($d['zugestimmt'] ?? null) ? $d['zugestimmt'] : null];
    }

    /** Anbieter, den die Suche gerade fragen darf; null = aus, in der Basis entfernt oder nicht zugestimmt */
    public static function anbieter(\PraxisherzModul $k): ?array {
        $e = self::einstellung();
        $a = $e['anbieter'] === '' ? null : $k->kiAnbieterMit($e['anbieter']);
        return $a && $a['bereit'] && (!$a['extern'] || ($e['zugestimmt']['anbieter'] ?? '') === $a['id']) ? $a : null;
    }

    public static function speichern(\PraxisherzModul $k, string $anbieter, bool $ja, string $wer): string {
        $a = $anbieter === '' ? null : ($k->kiAnbieterMit($anbieter) ?? throw new \InvalidArgumentException('Diesen KI-Anbieter gibt es nicht mehr.'));
        if ($a && $a['extern'] && !$ja) throw new \InvalidArgumentException('„' . $a['name'] . '“ ist ein externer Dienst. Bitte den Haken zur Zustimmung setzen.');
        Speicher::setzen('anlass_ki', (string)json_encode(['anbieter' => $a['id'] ?? '', 'zugestimmt' => $a && $a['extern'] ? ['name' => mb_substr($wer, 0, 120), 'zeit' => Zeit::jetzt(), 'anbieter' => $a['id']] : null], JSON_UNESCAPED_UNICODE));
        return $a ? 'KI-Suche eingeschaltet.' : 'KI-Suche ausgeschaltet.';
    }

    /** Was hinausgeht: höchstens 200 Zeichen, ohne E-Mail-Adressen, Ziffern und Namen nach einer Anrede. */
    public static function satz(string $text): string {
        $t = (string)preg_replace(['/\S*@\S*/u', '/\b(?:Herr|Herrn|Frau|Fr\.|Hr\.|Familie)\s+(?:Dr\.\s*)?\p{Lu}[\p{L}-]*(?:\s+\p{Lu}[\p{L}-]*)?/u', '/[0-9][0-9 .\/-]*/', '/[\x00-\x1f\x7f<>{}]+/u', '/\s+/u'], ['', '', ' ', ' ', ' '], $text);
        return mb_substr(trim($t), 0, self::SATZ_MAX);
    }

    /** Frage stellen. @return string Kennung für stand() */
    public static function fragen(\PraxisherzModul $k, string $text): string {
        $a = self::anbieter($k) ?? throw new \InvalidArgumentException('Die KI-Suche ist ausgeschaltet.');
        if (mb_strlen($satz = self::satz($text)) < 3) throw new \InvalidArgumentException('Bitte das Anliegen in ein paar Worten schreiben.');
        $liste = '';
        foreach (self::liste() as $x) $liste .= $x['id'] . ': ' . $x['name'] . "\n";
        if ($liste === '') throw new \InvalidArgumentException('Es sind keine Anlässe eingetragen.');
        return $k->kiText($a['id'], self::ANWEISUNG, "Liste:\n" . $liste . "\nSatz: " . $satz, ['json' => true, 'modell' => \PraxisherzModul::kiModell('', $a, 'kurz')]);
    }

    /** Anlässe eingeschalteter Terminarten mit Zeiten. @return list<array<string,mixed>> */
    private static function liste(): array { return AnlassAnsicht::daten(); }

    /** @return array{stand:string, ids?:list<int>, text?:string} stand wartet | fertig | fehler */
    public static function stand(\PraxisherzModul $k, string $job): array {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{12}$/D', $job)) return ['stand' => 'fehler', 'text' => 'Bitte noch einmal suchen.'];
        $e = $k->kiErgebnis($job);
        if ($e['stand'] === 'wartet') return ['stand' => 'wartet'];
        if ($e['stand'] !== 'fertig') return ['stand' => 'fehler', 'text' => 'Die KI antwortet gerade nicht. Bitte den Anlass aus der Liste wählen.'];
        return ['stand' => 'fertig', 'ids' => self::lesen($e['text'])];
    }

    /** Nur Nummern, die es in der Liste gibt. @return list<int> */
    public static function lesen(string $antwort): array {
        $d = preg_match('/\{.*\}/s', $antwort, $m) ? json_decode($m[0], true) : null;
        $nr = array_filter((array)($d['nr'] ?? []), static fn(mixed $n): bool => is_int($n) || (is_string($n) && ctype_digit($n)));
        return array_slice(array_values(array_intersect(array_unique(array_map('intval', $nr)), array_column(self::liste(), 'id'))), 0, 3);
    }

    /** „Überspringen“ */
    public static function weg(\PraxisherzModul $k, string $job): void { if (preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{12}$/D', $job)) $k->kiAbbrechen($job); }
}
