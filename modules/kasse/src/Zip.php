<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/** Kleines ZIP ohne Kompression (Methode „stored“) für die DATEV-Datei; braucht keine PHP-Erweiterung. Dateinamen in UTF-8. */
final class Zip {
    /** @param array<string,string> $dateien Name → Inhalt */
    public static function bauen(array $dateien, ?int $zeit = null): string {
        $t = getdate($zeit ?? time());
        $dosZeit = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $dosDatum = (max(0, $t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        $daten = ''; $verzeichnis = '';
        foreach ($dateien as $name => $inhalt) {
            $name = (string)$name;
            if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || strlen($name) > 200) throw new Problem('Ungültiger Dateiname im ZIP.', 500);
            $crc = crc32($inhalt); $laenge = strlen($inhalt); $offset = strlen($daten);
            // Bit 11: Name ist UTF-8.
            $daten .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $dosZeit, $dosDatum, $crc, $laenge, $laenge, strlen($name), 0) . $name . $inhalt;
            $verzeichnis .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $dosZeit, $dosDatum, $crc, $laenge, $laenge, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        }
        return $daten . $verzeichnis . pack('VvvvvVVv', 0x06054b50, 0, 0, count($dateien), count($dateien), strlen($verzeichnis), strlen($daten), 0);
    }
}
