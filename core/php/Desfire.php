<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Rechenwege für Mitarbeiterkarten vom Typ MIFARE DESFire (EV1 bis EV3), nur das für die Anmeldung Nötige:
 * Befehle verpacken, gegenseitige Prüfung mit AES-128 (Befehl 0xAA), Schlüssel der Karte ändern (0xC4).
 *
 * Die Karte beweist, dass sie den Schlüssel kennt, ohne ihn herauszugeben; eine kopierte Kartennummer (UID) nützt nichts.
 * Der Schlüssel liegt nur auf dem Server: Er wird je Karte aus dem Hauptschlüssel der Praxis und der Kartennummer berechnet
 * (keine Karte teilt den Schlüssel einer anderen, und eine gelöschte Karte lässt sich wieder anlernen).
 * Der Agent am PC reicht die Befehle nur zwischen Server und Leser durch.
 *
 * Nur mit einer nachgebauten Karte getestet (tests/php/karten.php), nicht mit echter Karte und echtem Leser.
 */
final class Desfire {
    /** Anwendung auf der Karte („PHZ“). */
    public const AID = "\x50\x48\x5a";
    public const OK = "\x91\x00";
    public const WEITER = "\x91\xaf";
    public const UNBEKANNT = "\x91\xa0";       // Anwendung nicht gefunden
    /** Kartennummer vom Leser (PC/SC, kein Befehl an die Karte). */
    public const UID_LESEN = "\xff\xca\x00\x00\x00";
    public const NULL_SCHLUESSEL = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

    /** DESFire-Befehl in ISO-7816-Hülle: 90 <Befehl> 00 00 [Länge Daten] 00. */
    public static function apdu(int $befehl, string $daten = ''): string {
        return "\x90" . chr($befehl) . "\x00\x00" . ($daten !== '' ? chr(strlen($daten)) . $daten : '') . "\x00";
    }

    /** Antwort in Daten und Zustand (zwei letzte Byte) teilen. @return array{0:string,1:string} */
    public static function teilen(string $antwort): array {
        return strlen($antwort) < 2 ? ['', ''] : [substr($antwort, 0, -2), substr($antwort, -2)];
    }

    /** Schlüssel einer Karte aus Hauptschlüssel und Kartennummer. */
    public static function schluessel(string $haupt, string $uid): string {
        return substr(hash_hmac('sha256', "praxisherz-karte-v1\0" . $uid, $haupt, true), 0, 16);
    }

    private static function ver(string $schluessel, string $klar, string $iv): string {
        return (string)openssl_encrypt($klar, 'aes-128-cbc', $schluessel, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
    }

    private static function ent(string $schluessel, string $geheim, string $iv): string {
        return (string)openssl_decrypt($geheim, 'aes-128-cbc', $schluessel, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
    }

    private static function links(string $s): string { return substr($s, 1) . $s[0]; }

    /**
     * Zweiter Schritt der Prüfung: Die Karte hat ihre Zufallszahl verschlüsselt geschickt; zurück geht die eigene Zufallszahl samt der
     * gedrehten Zahl der Karte. @return array{daten:string, b:string} daten = 32 Byte für den Befehl 0xAF, b = Zufallszahl der Karte
     */
    public static function antwort(string $schluessel, string $vonKarte, string $a): array {
        if (strlen($vonKarte) !== 16 || strlen($a) !== 16) throw new Problem('Antwort der Karte hat die falsche Länge.', 422);
        $b = self::ent($schluessel, $vonKarte, self::NULL_SCHLUESSEL);
        return ['daten' => self::ver($schluessel, $a . self::links($b), $vonKarte), 'b' => $b];
    }

    /** Dritter Schritt: Die Karte schickt die gedrehte Zufallszahl des Servers zurück. Nur dann kennt sie den Schlüssel. */
    public static function bestaetigt(string $schluessel, string $vonKarte, string $gesendet, string $a): bool {
        if (strlen($vonKarte) !== 16 || strlen($gesendet) !== 32) return false;
        return hash_equals(self::links($a), self::ent($schluessel, $vonKarte, substr($gesendet, 16)));
    }

    /** Sitzungsschlüssel nach der Prüfung (AES): A[0..3] B[0..3] A[12..15] B[12..15]. */
    public static function sitzung(string $a, string $b): string {
        return substr($a, 0, 4) . substr($b, 0, 4) . substr($a, 12, 4) . substr($b, 12, 4);
    }

    /** Prüfsumme der Karte: CRC-32 ohne das abschließende Umdrehen, niederwertiges Byte zuerst. */
    public static function crc(string $daten): string { return pack('V', crc32($daten) ^ 0xffffffff); }

    /**
     * Daten für „Schlüssel ändern“ (0xC4) des Schlüssels 0, mit dem gerade geprüft wurde: neuer Schlüssel, Fassung, Prüfsumme über
     * Befehl und Daten, mit dem Sitzungsschlüssel verschlüsselt (direkt nach der Prüfung, Startwert null).
     */
    public static function wechsel(string $sitzung, string $neu, int $fassung = 1): string {
        $klar = $neu . chr($fassung);
        $klar .= self::crc("\xc4\x00" . $klar);
        return "\x00" . self::ver($sitzung, str_pad($klar, 32, "\0"), self::NULL_SCHLUESSEL);
    }

    /** Kontaktlose Karte nach ISO 14443-4 (PC/SC meldet sie mit 3B 8x 80 01 …)? Kontaktkarten im Leser (z. B. Praxisausweis) fasst Praxisherz nicht an. */
    public static function kontaktlos(string $atr): bool {
        return strlen($atr) >= 5 && $atr[0] === "\x3b" && (ord($atr[1]) & 0xf0) === 0x80 && $atr[2] === "\x80" && $atr[3] === "\x01";
    }
}
