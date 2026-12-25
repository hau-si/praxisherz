<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Andere Zeiten und „Unterbesetzt“ an einem Tag, wie Tag und Woche sie zeigen. Eingehängt sind alle Stellen schon; '' = dort steht nichts. $p = Tagesplan::tag() */
final class TagZeiten extends Ansicht {
    /** In der Kopfzeile des Tages gleich hinter den Uhrzeiten: „Nach dem Praxisurlaub“ (fertiges HTML) */
    public static function ausnahme(string $tag): string { return ''; }
    /** Dasselbe klein im Tageskopf der Woche; steht in einem Link, also ohne eigene Links */
    public static function woche(string $tag): string { return ''; }
    /** Streifen unter der Kopfzeile. satz = eine Zeile in Worten, falls schon zwei Streifen offen sind. @return list<array{satz:string, html:string}> */
    public static function streifen(\PraxisherzModul $k, array $p): array { return []; }
    /** Knöpfe der ersten Reihe der Fußzeile hinter „Zeit sperren“: „Andere Zeiten an diesem Tag“, „Unterbesetzt“ */
    public static function fuss(\PraxisherzModul $k, array $p): string { return ''; }
    /** Ändert sich, wenn die Liste neu geladen werden soll (TagAnsicht::stand); '' = nichts */
    public static function pruefwert(): string { return ''; }
}
