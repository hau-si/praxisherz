<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Weitere Terminarten online: Einstellungen und Regeln (terminarten.online, online_weg, online_name). Der Akuttermin bleibt bei Online::speichern. Ob eine einzelne Zeit hinausgeht, entscheidet weiter nur OnlineAngebot. */
final class OnlineArten {
    /** Weitere Terminarten mit ihrem Zustand. @return list<array<string,mixed>> */
    public static function liste(): array { return []; }
}
