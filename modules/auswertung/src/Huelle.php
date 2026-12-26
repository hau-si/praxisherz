<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Verschlüsselte Summen vom Agent auf dem T2med-Server (docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“): X25519 mit Einmalschlüssel, HKDF-SHA-256, AES-256-GCM, Inhalt gzip.
 * Arbeitsplatz und Lauf sind mit versiegelt, bei Lieferungen in Teilen auch Art, Nummer und Zahl der Teile: Ein Paket passt nur an die Stelle, für die es gemacht wurde.
 */
final class Huelle {
    public const INFO = 'praxisherz-auswertung-v1';
    /** Verpackt höchstens so groß (Base64), entpackt höchstens so groß */
    public const MAX = 700_000;
    public const MAX_KLAR = 8_000_000;

    /** @return array{geheim:string, pk:string} je 32 Byte; der geheime Teil verlässt das Modul nie */
    public static function schluessel(): array { $g = random_bytes(32); return ['geheim' => $g, 'pk' => sodium_crypto_scalarmult_base($g)]; }

    /** @param array{geheim:string, pk:string} $schluessel @param string $teil bei Lieferungen in Teilen „<art>|<nr>|<von>“, sonst leer @return string|null JSON-Text; null = nicht für uns, verändert oder zu groß */
    public static function oeffnen(array $schluessel, mixed $paket, string $platz, string $lauf, string $teil = ''): ?string {
        if (!is_array($paket) || array_diff_key($paket, ['epk' => 1, 'iv' => 1, 'ct' => 1]) !== []) return null;
        $epk = self::teil($paket['epk'] ?? null, 32); $iv = self::teil($paket['iv'] ?? null, 12); $ct = self::teil($paket['ct'] ?? null, 0);
        if ($epk === null || $iv === null || $ct === null || strlen($ct) < 17) return null;
        try { $z = sodium_crypto_scalarmult($schluessel['geheim'], $epk); } catch (\SodiumException) { return null; }
        $k = hash_hkdf('sha256', $z, 32, self::INFO, $epk . $schluessel['pk']);
        $gz = openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, substr($ct, -16), self::INFO . '|' . $platz . '|' . $lauf . ($teil === '' ? '' : '|' . $teil));
        $klar = $gz === false ? false : @gzdecode($gz, self::MAX_KLAR + 1);     // liefert höchstens so viel
        return $klar === false || strlen($klar) > self::MAX_KLAR ? null : $klar;
    }
    private static function teil(mixed $t, int $laenge): ?string {
        if (!is_string($t) || strlen($t) > self::MAX || !preg_match('/^[A-Za-z0-9_-]+$/D', $t)) return null;
        $b = base64_decode(strtr($t, '-_', '+/'), true);
        return $b === false || ($laenge > 0 && strlen($b) !== $laenge) ? null : $b;
    }
}
