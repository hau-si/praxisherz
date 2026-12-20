<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Virenprüfung der Anhänge abgerufener E-Mails (Stufe 2, Auftrag des Nutzers 20.12.2026) mit ClamAV, wenn es auf dem Server installiert ist
 * (freiwillig: „sudo apt install clamav-daemon“). Bevorzugt der Dienst (clamdscan, schnell), sonst das einzelne Programm (clamscan, langsam).
 * Ohne ClamAV bleibt alles wie bisher: gefährliche Dateiarten nimmt der Abruf ohnehin nie an. Befallene Dateien werden gelöscht und
 * nur mit ihrem Namen genannt; nie Inhalte ins Protokoll.
 */
final class Virenscan {
    /** Nur für Tests: anderes Programm [Pfad, Argumente …] statt ClamAV. */
    public static ?array $programm = null;
    public const ZEIT = 120;

    /** [Pfad, Argumente …] des Prüfprogramms oder null, wenn keines installiert ist. */
    public static function befehl(): ?array {
        if (self::$programm !== null) return self::$programm ?: null;
        // In der Weboberfläche darf PHP /run/clamav nicht sehen (open_basedir): dort zählt das Programm allein, sonst zeigte die Seite
        // „nicht eingerichtet“, obwohl der Virenschutz läuft (Hinweis des Nutzers 20.12.2026). Antwortet der Dienst nicht, meldet pruefen() 'fehler'.
        $dienst = (string)ini_get('open_basedir') !== '' || @file_exists('/run/clamav/clamd.ctl');
        if (@is_executable('/usr/bin/clamdscan') && $dienst) return ['/usr/bin/clamdscan', '--fdpass', '--no-summary', '--infected'];
        if (@is_executable('/usr/bin/clamscan')) return ['/usr/bin/clamscan', '--no-summary', '--infected'];
        return null;
    }

    public static function bereit(): bool { return self::befehl() !== null; }

    /** Art der Prüfung für die Anzeige: dienst | einzeln | '' (nicht installiert). */
    public static function art(): string {
        $b = self::befehl();
        return $b === null ? '' : (str_ends_with($b[0], 'clamdscan') ? 'dienst' : 'einzeln');
    }

    /** Eine Datei prüfen: 'sauber' | 'virus' | 'fehler' (Programm fehlt, Zeit abgelaufen, Dienst antwortet nicht). */
    public static function pruefen(string $datei): string {
        $b = self::befehl();
        if ($b === null || !is_file($datei) || is_link($datei)) return 'fehler';
        $p = @proc_open([...$b, $datei], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        if (!is_resource($p)) return 'fehler';
        fclose($rohre[0]);
        stream_set_blocking($rohre[1], false);
        stream_set_blocking($rohre[2], false);
        $ende = microtime(true) + self::ZEIT;
        do {
            $st = proc_get_status($p);
            fread($rohre[1], 65536);
            fread($rohre[2], 65536);
            if (!$st['running']) break;
            usleep(50000);
        } while (microtime(true) < $ende);
        if ($st['running']) { proc_terminate($p, 9); proc_close($p); return 'fehler'; }
        fclose($rohre[1]);
        fclose($rohre[2]);
        $code = $st['exitcode'];
        proc_close($p);
        if ($code === 1) self::zaehlen();
        return $code === 0 ? 'sauber' : ($code === 1 ? 'virus' : 'fehler');
    }

    /** Befallene Anhänge zählen (nur Zahl und Zeit, nie Namen oder Absender) – für die Anzeige in den Einstellungen. */
    private static function zaehlen(): void {
        $f = Speicher::$data . '/viren.json';
        $d = json_decode((string)@file_get_contents($f), true);
        @file_put_contents($f, (string)json_encode(['zahl' => (int)($d['zahl'] ?? 0) + 1, 'zeit' => time()]), LOCK_EX);
        @chmod($f, 0600);
    }

    /** @return array{zahl: int, zeit: int} abgewiesene Anhänge bisher und der Zeitpunkt des letzten */
    public static function stand(): array {
        $d = json_decode((string)@file_get_contents(Speicher::$data . '/viren.json'), true);
        return ['zahl' => (int)($d['zahl'] ?? 0), 'zeit' => (int)($d['zeit'] ?? 0)];
    }
}
