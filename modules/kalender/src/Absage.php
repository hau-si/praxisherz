<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Nachrichten zu Absagen durch die Praxis: Weg, Wortlaut und Versand (nachrichten.takt = absage). Den Takt der Homepage bedient weiter Nachricht::online. */
final class Absage {
    /** Warten noch Absagen auf den Versand? Dann pausieren die Erinnerungen. */
    public static function wartet(): bool { return false; }

    /** Nachricht nach „Absagen“ am einzelnen Termin. null = wie bisher über Nachricht::senden. @param array<string,mixed> $in @return array{0:list<int>, 1:string}|null Nummern in nachrichten, Zusatz zur Meldung */
    public static function einzeln(\PraxisherzModul $k, array $in, int $termin, string $wer): ?array { return null; }

    /** Was aus den Nachrichten wurde (stündliche Pflege und eigener Dienst): Scheitert ein Weg, der nächste. */
    public static function abgleichen(\PraxisherzModul $k): void { }
}
