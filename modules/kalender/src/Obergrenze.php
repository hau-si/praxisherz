<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Höchstzahl einer Terminart am Tag und in der Woche (terminarten.max_tag, max_woche). Noch nicht angeschlossen: Es gibt keine Grenze. */
final class Obergrenze {
    /** Wie viele Termine sind noch erlaubt? $ohne = Termin, der nicht mitzählt (beim Verlegen der eigene). @return array{tag:?int, woche:?int, text:string} null = ohne Grenze, text = warum nichts mehr geht */
    public static function rest(string $art, string $tag, int $ohne = 0): array { return ['tag' => null, 'woche' => null, 'text' => '']; }
}
