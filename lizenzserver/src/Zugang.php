<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/** Einzige Entscheidung, wer Zuordnungsdatei und Regelpakete bekommt: aktive Freischaltung oder gültige Lizenz. Fällt die Lizenz später weg, entfällt hier nur der zweite Teil. */
final class Zugang {
    /** @return string|null 'F12' (Freischaltung Nr. 12) | 'L7' (Lizenz Nr. 7) | null = bekommt nichts */
    public static function fuer(Freischaltungen $frei, Lizenzen $lizenzen, string $schluessel, string $server, string $zugang): ?string {
        if ($nr = $frei->berechtigt(Freischaltungen::zugang($zugang), $server)) return 'F' . $nr;
        $lizenz = $lizenzen->stand($schluessel, $server);
        return $lizenz['status'] === 'gueltig' ? 'L' . $lizenz['nr'] : null;
    }

    /** Für das Protokoll */
    public static function text(string $wer): string { return ($wer[0] === 'F' ? 'Freischaltung ' : 'Lizenz ') . substr($wer, 1); }
}
