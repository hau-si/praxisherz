<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Startet ein Programm direkt (Argumentliste, keine Shell) mit Zeitgrenze und Größengrenze für die Ausgabe.
 * Eingabe, Ausgabe und Fehlerausgabe laufen über anonyme temporäre Dateien des Prozesses, nicht über Pipes:
 * so kann kein voller Puffer das Programm blockieren, und andere Benutzer sehen die Daten nicht.
 */
final class Command {
    private const FEHLER_GRENZE = 65536;
    /** Abfragetakt: anfangs kurz (viele Programme wie „ip“ sind nach 2 ms fertig), dann bis 50 ms steigend. */
    private const TAKT_ANFANG_US = 1000;
    private const TAKT_US = 50000;

    /** @return array{code:int, output:string|false, stderr:string|false} */
    public static function run(array $arguments, string $input, int $seconds = 15, int $maxOutput = 8 * 1024 * 1024): array {
        $kanaele = ['ein' => tmpfile(), 'aus' => tmpfile(), 'fehler' => tmpfile()];
        $prozess = null;
        try {
            foreach ($kanaele as $kanal) {
                if ($kanal === false) throw new Problem('Aufruf konnte nicht vorbereitet werden.', 500);
            }
            $geschrieben = fwrite($kanaele['ein'], $input);
            if ($geschrieben === false || $geschrieben < strlen($input)) {
                throw new Problem('Eingabedaten konnten nicht vorbereitet werden.', 500);
            }
            fseek($kanaele['ein'], 0);

            $prozess = proc_open($arguments, [$kanaele['ein'], $kanaele['aus'], $kanaele['fehler']], $unbenutzt);
            if (!is_resource($prozess)) throw new Problem('Aufruf konnte nicht gestartet werden.', 500);

            $ende = microtime(true) + $seconds;
            $exitCode = self::abwarten($prozess, $kanaele, $ende, $maxOutput);

            fseek($kanaele['aus'], 0);
            fseek($kanaele['fehler'], 0);
            return [
                'code' => $exitCode,
                'output' => stream_get_contents($kanaele['aus'], $maxOutput + 1),
                'stderr' => stream_get_contents($kanaele['fehler'], self::FEHLER_GRENZE + 1),
            ];
        } finally {
            if (is_resource($prozess)) {
                if (proc_get_status($prozess)['running']) proc_terminate($prozess, 9);
                proc_close($prozess);
            }
            foreach ($kanaele as $kanal) {
                if (is_resource($kanal)) fclose($kanal);
            }
        }
    }

    /** Wartet auf das Ende des Prozesses; bricht ab, wenn die Zeit abläuft oder eine Ausgabe die Grenze überschreitet. */
    private static function abwarten($prozess, array $kanaele, float $ende, int $maxOutput): int {
        $takt = self::TAKT_ANFANG_US;
        while (true) {
            $stand = proc_get_status($prozess);
            $zuGross = self::groesse($kanaele['aus']) > $maxOutput || self::groesse($kanaele['fehler']) > self::FEHLER_GRENZE;
            if ($zuGross || microtime(true) > $ende) {
                throw new Problem('Aufruf hat zu lange gedauert oder zu viel ausgegeben.', 502);
            }
            if ($stand['running'] === false) return (int)$stand['exitcode'];
            usleep($takt);
            $takt = min(self::TAKT_US, $takt * 2);
        }
    }

    private static function groesse($datei): int {
        $info = fstat($datei);
        return $info === false ? 0 : (int)$info['size'];
    }
}
