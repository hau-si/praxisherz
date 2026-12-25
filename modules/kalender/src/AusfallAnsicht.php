<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was „Arzt fällt aus“ auf den Seiten zeigt. Eingehängt sind die Stellen schon; '' = dort steht nichts. */
final class AusfallAnsicht extends Ansicht {
    /** Tag, oben neben den Zahlen: „Arzt fällt aus“. $p = Tagesplan::tag() */
    public static function knopf(array $p): string { return ''; }
    /** Woche, „…“ im Kopf eines Tages ab heute: Eintrag „Arzt fällt aus“ */
    public static function woche(string $tag): string { return ''; }
    /** Ganz oben auf Tag und Woche: wer ausfällt, wen man noch anrufen muss, „Rückgängig“ */
    public static function kasten(\PraxisherzModul $k): string { return ''; }
    /** Im Kasten „Termine klären“ unter der Liste: „Allen 12 absagen“. @param list<array{id:int, tag:string, uhr:string, grund:string}> $termine Termine::klaeren() */
    public static function allen(array $termine): string { return ''; }
}
