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
    /** In diesem Lauf lief eine Prüfung in die Zeitgrenze (der Dienst hängt). */
    public static bool $haengt = false;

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
        if ($st['running']) { proc_terminate($p, 9); proc_close($p); self::$haengt = true; return 'fehler'; }
        fclose($rohre[1]);
        fclose($rohre[2]);
        $code = $st['exitcode'];
        proc_close($p);
        if ($code === 1) self::zaehlen();
        return $code === 0 ? 'sauber' : ($code === 1 ? 'virus' : 'fehler');
    }

    public const WARTEN = 1800;                // so lange wartet ein Anhang auf eine Prüfung, die gerade nicht gelingt (Dienst startet neu, neue Signaturen)

    /**
     * Darf ein abgerufener Anhang angenommen werden? '' = ohne Virenschutz auf dem Server (alles wie bisher) | 'sauber' | 'virus' |
     * 'spaeter' (Prüfung gelang nicht: Nachricht nicht merken, sie kommt beim nächsten Abruf wieder) | 'ungeprueft' (gelang WARTEN Sekunden
     * lang nicht: annehmen und deutlich kennzeichnen, damit keine Post liegen bleibt).
     */
    public static function annehmen(string $datei): string {
        if (!self::bereit()) return '';
        $kennung = substr((string)@hash_file('sha256', $datei), 0, 16);
        $jetzt = time();
        // Hing die Prüfung in diesem Lauf schon einmal, wartet der Rest auf den nächsten, sonst hielte jede Datei den Abruf ZEIT Sekunden auf. Wer lange genug wartet, wird noch einmal wirklich geprüft.
        $seit = self::lesen()['wartet'][$kennung] ?? $jetzt;
        $e = self::$haengt && $jetzt - (int)$seit < self::WARTEN ? 'fehler' : self::pruefen($datei);
        $d = self::lesen();
        // Höchstens einen Tag merken, seit wann derselbe Anhang wartet (nur ein Prüfwert, nie Name oder Absender)
        $d['wartet'] = array_filter($d['wartet'], static fn($z): bool => is_int($z) && $z <= $jetzt && $jetzt - $z < 86400);
        if ($e !== 'fehler') {
            if ($d['seit'] > 0 || isset($d['wartet'][$kennung])) { unset($d['wartet'][$kennung]); self::schreiben(['seit' => 0] + $d); }
            return $e;
        }
        $seit = $d['wartet'][$kennung] ??= $jetzt;
        $d['wartet'] = array_slice($d['wartet'], -200, null, true);
        self::schreiben(['seit' => $d['seit'] ?: $jetzt] + $d);
        return $jetzt - $seit >= self::WARTEN ? 'ungeprueft' : 'spaeter';
    }

    /**
     * Alle Anhänge einer Nachricht: Datei → Urteil wie annehmen(). Immer alle ansehen, auch wenn der erste schon wartet: Ihre Wartezeit läuft so gemeinsam,
     * sonst käme bei gestörtem Virenschutz jeder weitere Anhang noch einmal WARTEN Sekunden später dran. @param list<string> $dateien @return array<string, string>
     */
    public static function alle(array $dateien): array {
        $aus = [];
        foreach ($dateien as $f) if ($f !== '' && is_file($f) && !is_link($f)) $aus[$f] = self::annehmen($f);
        return $aus;
    }

    /** Seit wann die Prüfung nicht gelingt (0 = sie gelingt bzw. es gibt keinen Virenschutz). */
    public static function gestoertSeit(): int { return self::bereit() ? self::lesen()['seit'] : 0; }

    /** @return array{zahl: int, zeit: int, seit: int, wartet: array<string, int>} */
    private static function lesen(): array {
        $d = json_decode((string)@file_get_contents(Speicher::$data . '/viren.json'), true);
        return ['zahl' => (int)($d['zahl'] ?? 0), 'zeit' => (int)($d['zeit'] ?? 0), 'seit' => (int)($d['seit'] ?? 0), 'wartet' => is_array($d['wartet'] ?? null) ? $d['wartet'] : []];
    }

    private static function schreiben(array $d): void {
        $f = Speicher::$data . '/viren.json';
        @file_put_contents($f, (string)json_encode($d), LOCK_EX);
        @chmod($f, 0600);
    }

    /** Befallene Anhänge zählen (nur Zahl und Zeit, nie Namen oder Absender) – für die Anzeige in den Einstellungen. */
    private static function zaehlen(): void {
        $d = self::lesen();
        self::schreiben(['zahl' => $d['zahl'] + 1, 'zeit' => time()] + $d);
    }

    /** @return array{zahl: int, zeit: int} abgewiesene Anhänge bisher und der Zeitpunkt des letzten */
    public static function stand(): array {
        $d = self::lesen();
        return ['zahl' => $d['zahl'], 'zeit' => $d['zeit']];
    }
}
