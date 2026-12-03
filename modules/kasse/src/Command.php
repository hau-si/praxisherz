<?php
declare(strict_types=1);
namespace KienzleKasse;

/**
 * Startet ein Hilfsprogramm direkt (Argumentliste, keine Shell) mit Zeitgrenze.
 * Ein- und Ausgaben laufen über anonyme temporäre Dateien, damit große
 * Ausgaben nicht in einer Pipe stecken bleiben.
 */
final class Command {
    private const FEHLER_MAX = 65536;

    public static function run(array $arguments, string $input, int $seconds = 15, int $maxOutput = 8388608): array {
        $dateien = [tmpfile(), tmpfile(), tmpfile()];
        [$ein, $aus, $fehler] = $dateien;
        $prozess = null;
        try {
            if (in_array(false, $dateien, true)) throw new Problem('Das Hilfsprogramm ließ sich nicht vorbereiten.', 500);
            if (fwrite($ein, $input) !== strlen($input)) throw new Problem('Die Eingabe für das Hilfsprogramm ließ sich nicht schreiben.', 500);
            rewind($ein);

            $prozess = proc_open($arguments, [$ein, $aus, $fehler], $unbenutzt);
            if (!is_resource($prozess)) throw new Problem('Das Hilfsprogramm ließ sich nicht starten.', 500);

            $ende = microtime(true) + $seconds;
            $stand = self::warten($prozess, $aus, $fehler, $ende, $maxOutput);

            rewind($aus);
            rewind($fehler);
            return [
                'code' => $stand['exitcode'],
                'output' => stream_get_contents($aus, $maxOutput + 1),
                'stderr' => stream_get_contents($fehler, self::FEHLER_MAX + 1),
            ];
        } finally {
            if (is_resource($prozess)) {
                if (proc_get_status($prozess)['running']) proc_terminate($prozess, 9);
                proc_close($prozess);
            }
            foreach ($dateien as $datei) {
                if (is_resource($datei)) fclose($datei);
            }
        }
    }

    /** Wartet, bis der Prozess endet; bricht bei Zeitablauf oder zu großer Ausgabe ab. */
    private static function warten($prozess, $aus, $fehler, float $ende, int $maxOutput): array {
        while (true) {
            $stand = proc_get_status($prozess);
            $zuGross = fstat($aus)['size'] > $maxOutput || fstat($fehler)['size'] > self::FEHLER_MAX;
            if ($zuGross || microtime(true) > $ende) {
                throw new Problem('Das Hilfsprogramm hat zu lange gebraucht oder zu viel ausgegeben.', 502);
            }
            if (!$stand['running']) return $stand;
            usleep(50000);
        }
    }
}
