<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Virenprüfung der Dokumente vom Patienten mit dem freiwilligen Virenschutz der Basis (ClamAV, Einrichtung → Sicherheit → Virenschutz). Gefragt wird der laufende
 * Prüfdienst über seinen Anschluss: Die Datei geht nur durch den Arbeitsspeicher, und das einzelne Prüfprogramm, das allein über 1 GB braucht, läuft nie in diesem Dienst.
 * Nur im Dienst nutzen; in einer Seite ist der Anschluss nicht zu sehen (open_basedir), dort zählt die Spalte „viren“ der Tabelle anlagen.
 */
final class Virenscan {
    /** Nur für Tests: anderer Anschluss, '' = kein Virenschutz. */
    public static ?string $anschluss = null;
    /** So lange darf die Prüfung eines Dokuments dauern. */
    public const ZEIT = 45;
    /** So lange wartet ein Dokument, wenn die Prüfung nicht gelingt (Prüfdienst startet neu, neue Signaturen). Danach kommt es mit Kennzeichen. */
    public const WARTEN = 1800;
    /** In diesem Lauf kam schon einmal keine Antwort: nicht bei jedem weiteren Dokument noch einmal so lange warten. */
    public static bool $haengt = false;
    private const ANSCHLUSS = '/run/clamav/clamd.ctl';
    private const DIENST = '/usr/sbin/clamd';

    /** @param list<\Closure():string> $dateien liefern je eine Datei @return string '' = kein Virenschutz eingerichtet | sauber | virus | fehler (keine Antwort) */
    public static function pruefen(array $dateien): string {
        if (self::$anschluss === '' || (self::$anschluss === null && !file_exists(self::ANSCHLUSS) && !file_exists(self::DIENST))) return '';
        if (self::$haengt) return 'fehler';
        $bis = microtime(true) + self::ZEIT;
        foreach ($dateien as $datei) {
            if (($urteil = self::eine($datei(), $bis)) === 'sauber') continue;
            self::$haengt = $urteil === 'fehler' && microtime(true) >= $bis;
            return $urteil;
        }
        return 'sauber';
    }

    private static function eine(string $roh, float $bis): string {
        $s = @stream_socket_client('unix://' . (self::$anschluss ?? self::ANSCHLUSS), $nr, $text, 5);
        if (!$s) return 'fehler';
        try {
            stream_set_blocking($s, false);
            // Jedes Stück mit seiner Länge davor, am Ende die Länge 0
            $offen = "zINSTREAM\0";
            for ($p = 0; $offen !== ''; ) {
                $n = self::bereit($s, true, $bis) ? @fwrite($s, $offen) : false;
                if ($n === false) break;      // Auch ein Prüfdienst, der vorzeitig auflegt, hat vielleicht schon geantwortet
                $offen = substr($offen, $n);
                if ($offen !== '' || $p > strlen($roh)) continue;
                $teil = substr($roh, $p, 262144);
                $offen = pack('N', strlen($teil)) . $teil;
                $p = $teil === '' ? strlen($roh) + 1 : $p + strlen($teil);
            }
            $antwort = '';
            while (!feof($s) && strlen($antwort) < 4096 && self::bereit($s, false, $bis)) $antwort .= (string)fread($s, 4096);
            $antwort = rtrim($antwort, "\0\n");
            return $antwort === 'stream: OK' ? 'sauber' : (str_ends_with($antwort, ' FOUND') ? 'virus' : 'fehler');
        } finally { fclose($s); }
    }

    /** @param resource $s */
    private static function bereit($s, bool $schreiben, float $bis): bool {
        $rest = $bis - microtime(true);
        if ($rest <= 0) return false;
        $l = $schreiben ? null : [$s];
        $w = $schreiben ? [$s] : null;
        $a = null;
        return (int)@stream_select($l, $w, $a, (int)$rest, (int)(fmod($rest, 1) * 1000000)) > 0;
    }
}
