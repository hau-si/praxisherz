<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Patienten verschieben ihren Termin über den Link der SMS. Noch ohne Wirkung. */
final class Verschieben {
    /** Nimmt der Kalender Pakete der Art „verschieben“ überhaupt an? Solange nicht, gelten sie als unlesbar wie bisher. */
    public static function an(): bool { return false; }
    /**
     * Ein Paket „verschieben“ ausführen, in der Schreibsperre von OnlineEingang::annehmen und genau einmal. $d = entschlüsselter Inhalt, $z = Zeile aus online zur gewünschten Zeit
     * (null = gehört der Homepage nicht mehr), $platz = Beginn der gewünschten Zeit, $eingang = wann es auf dem Webspace ankam.
     * @return array{termin:?int, ergebnis:string} für online_eingang: der geltende Termin (null = keiner), ergebnis ok | nichts
     */
    public static function annehmen(\PraxisherzModul $k, array $d, string $buchung, ?array $z, int $platz, int $eingang): array { return ['termin' => null, 'ergebnis' => 'nichts']; }
    /** Eigene Felder der Terminart, die mit „art-speichern“ kommen (vorbereitung, vorbereitung_link …), in der Schreibsperre von Terminarten::speichern; nur mitgegebene Felder ändern */
    public static function speichern(string $kennung, array $in): void {}
}
