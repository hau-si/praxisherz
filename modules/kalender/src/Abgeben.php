<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Freie Zeiten einer Terminart, die andere ab einigen Praxistagen vorher nutzen dürfen (terminarten.reserve_tage, Tabelle reserve_fuer). Noch nicht angeschlossen: Niemand gibt etwas ab. */
final class Abgeben {
    /** Geliehene Zeiträume an diesem Tag, wie Zeitplan::fenster(), dazu geliehen = Name und quelle = Kennung der abgebenden Terminart. @return list<array<string,mixed>> */
    public static function fenster(string $art, string $tag, array $paket): array { return []; }
}
