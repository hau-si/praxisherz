<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Startet ein Hilfsprogramm direkt (Argumentliste, keine Shell) mit Zeitgrenze.
 * Ein- und Ausgaben laufen über anonyme temporäre Dateien, damit große
 * Ausgaben nicht in einer Pipe stecken bleiben.
 */
final class Command {
    private const FEHLER_MAX = 65536;

    /** Größte Eingabe, die über eine Pipe gereicht wird (passt sicher in den Puffer des Systems). */
    public const PIPE_MAX = 4096;

    /**
     * $pipe: Die Eingabe kommt über eine Pipe statt aus einer temporären Datei. Nötig für Programme, denen AppArmor
     * (Ubuntu 26.04, z. B. qpdf) nur Dateien mit bestimmter Endung erlaubt: Eine geerbte Datei ohne Endung können sie nicht lesen.
     */
    public static function run(array $arguments, string $input, int $seconds = 15, int $maxOutput = 8388608, bool $pipe = false): array {
        if ($pipe && strlen($input) > self::PIPE_MAX) throw new Problem('Die Eingabe für das Hilfsprogramm ist zu groß.', 500);
        $dateien = [tmpfile(), tmpfile(), tmpfile()];
        [$ein, $aus, $fehler] = $dateien;
        $prozess = null;
        try {
            if (in_array(false, $dateien, true)) throw new Problem('Das Hilfsprogramm ließ sich nicht vorbereiten.', 500);
            if (!$pipe && fwrite($ein, $input) !== strlen($input)) throw new Problem('Die Eingabe für das Hilfsprogramm ließ sich nicht schreiben.', 500);
            rewind($ein);

            putenv('OMP_THREAD_LIMIT=1');   // Texterkennung mit einem Faden: mehrere bremsen sich auf einem ausgelasteten Server gegenseitig aus
            $prozess = proc_open($arguments, [$pipe ? ['pipe', 'r'] : $ein, $aus, $fehler], $rohre);
            if (!is_resource($prozess)) throw new Problem('Das Hilfsprogramm ließ sich nicht starten.', 500);
            if ($pipe) {
                $geschrieben = @fwrite($rohre[0], $input);
                fclose($rohre[0]);
                if ($geschrieben !== strlen($input)) throw new Problem('Die Eingabe für das Hilfsprogramm ließ sich nicht schreiben.', 500);
            }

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

    /**
     * Mehrere Hilfsprogramme gleichzeitig (z. B. Texterkennung je Seite); Ergebnisse in derselben Reihenfolge wie die Aufrufe.
     * $umgebung ergänzt die Umgebung (z. B. OMP_THREAD_LIMIT=1, damit sich parallele Läufe nicht gegenseitig bremsen).
     * Ein Abbruch eines Programms (Zeit, Ausgabe) beendet alle.
     */
    public static function runParallel(array $aufrufe, int $seconds = 15, int $maxOutput = 8388608, array $umgebung = []): array {
        $env = $umgebung ? array_merge(getenv(), $umgebung) : null;
        $laeufe = [];
        try {
            foreach ($aufrufe as $i => $arguments) {
                $dateien = [tmpfile(), tmpfile(), tmpfile()];
                $laeufe[$i] = ['dateien' => $dateien, 'prozess' => null];
                if (in_array(false, $dateien, true)) throw new Problem('Das Hilfsprogramm ließ sich nicht vorbereiten.', 500);
                $prozess = proc_open($arguments, $dateien, $rohre, null, $env);
                if (!is_resource($prozess)) throw new Problem('Das Hilfsprogramm ließ sich nicht starten.', 500);
                $laeufe[$i]['prozess'] = $prozess;
            }
            $ende = microtime(true) + $seconds;
            $ergebnisse = [];
            foreach ($laeufe as $i => $lauf) {
                [, $aus, $fehler] = $lauf['dateien'];
                $stand = self::warten($lauf['prozess'], $aus, $fehler, $ende, $maxOutput);
                rewind($aus);
                rewind($fehler);
                $ergebnisse[$i] = ['code' => $stand['exitcode'], 'output' => stream_get_contents($aus, $maxOutput + 1),
                    'stderr' => stream_get_contents($fehler, self::FEHLER_MAX + 1)];
            }
            return $ergebnisse;
        } finally {
            foreach ($laeufe as $lauf) {
                if (is_resource($lauf['prozess'])) {
                    if (proc_get_status($lauf['prozess'])['running']) proc_terminate($lauf['prozess'], 9);
                    proc_close($lauf['prozess']);
                }
                foreach ($lauf['dateien'] as $datei) if (is_resource($datei)) fclose($datei);
            }
        }
    }

    /**
     * Leere temporäre Datei (0600) mit der Endung .pdf. qpdf darf unter Ubuntu 26.04 (AppArmor) in /tmp nur Dateien
     * mit dieser Endung lesen und schreiben; eine Datei aus tempnam() ohne Endung wird ihm verweigert.
     */
    public static function pdfDatei(string $vorsatz): string {
        for ($versuch = 0; $versuch < 5; $versuch++) {
            $pfad = sys_get_temp_dir() . '/' . $vorsatz . bin2hex(random_bytes(12)) . '.pdf';
            $datei = @fopen($pfad, 'x');
            if ($datei === false) continue;
            fclose($datei);
            chmod($pfad, 0600);
            return $pfad;
        }
        throw new Problem('Die Zwischendatei für das PDF ließ sich nicht anlegen.', 500);
    }

    /** Wartet, bis der Prozess endet; bricht bei Zeitablauf oder zu großer Ausgabe ab. */
    private static function warten($prozess, $aus, $fehler, float $ende, int $maxOutput): array {
        $takt = 1000;   // anfangs kurz warten (viele Aufrufe sind nach wenigen Millisekunden fertig), dann bis 50 ms steigend
        while (true) {
            $stand = proc_get_status($prozess);
            $zuGross = fstat($aus)['size'] > $maxOutput || fstat($fehler)['size'] > self::FEHLER_MAX;
            if ($zuGross || microtime(true) > $ende) {
                throw new Problem('Das Hilfsprogramm hat zu lange gebraucht oder zu viel ausgegeben.', 502);
            }
            if (!$stand['running']) return $stand;
            usleep($takt);
            $takt = min(50000, $takt * 2);
        }
    }
}
