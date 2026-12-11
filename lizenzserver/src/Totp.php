<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Zwei-Faktor-Anmeldung der Verwaltung mit sechsstelligen Codes aus einer Authenticator-App (TOTP nach RFC 6238: SHA-1, 30 Sekunden, 6 Ziffern).
 * Das Geheimnis steht in daten/config.php (`totp`). Ein Code gilt einmal; ±30 Sekunden Abweichung der Uhr werden toleriert.
 */
final class Totp {
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function geheim(): string {
        $s = '';
        $bits = '';
        foreach (str_split(random_bytes(20)) as $b) $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        foreach (str_split($bits, 5) as $teil) $s .= self::ALPHABET[bindec(str_pad($teil, 5, '0'))];
        return $s;
    }

    private static function roh(string $geheim): string {
        $bits = '';
        foreach (str_split(strtoupper($geheim)) as $z) {
            $i = strpos(self::ALPHABET, $z);
            if ($i === false) throw new Fehler('Geheimnis ungültig.');
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
        return $out;
    }

    public static function code(string $geheim, int $schritt): string {
        $h = hash_hmac('sha1', pack('J', $schritt), self::roh($geheim), true);
        $o = ord($h[19]) & 0x0f;
        $z = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string)($z % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Liefert den Zeitschritt des passenden Codes (für die Einmal-Prüfung) oder 0. $letzter: zuletzt verwendeter Schritt. */
    public static function pruefen(string $geheim, string $eingabe, int $jetzt, int $letzter = 0): int {
        $eingabe = preg_replace('/\s+/', '', $eingabe) ?? '';
        if (!preg_match('/^\d{6}$/D', $eingabe) || $geheim === '') return 0;
        $mitte = intdiv($jetzt, 30);
        foreach ([$mitte, $mitte - 1, $mitte + 1] as $s) if ($s > $letzter && hash_equals(self::code($geheim, $s), $eingabe)) return $s;
        return 0;
    }

    /** Adresse für die App (als QR-Code gezeigt). */
    public static function adresse(string $geheim, string $konto): string {
        return 'otpauth://totp/' . rawurlencode('Praxisherz Lizenzen:' . $konto) . '?secret=' . $geheim . '&issuer=' . rawurlencode('Praxisherz Lizenzen') . '&digits=6&period=30';
    }
}
