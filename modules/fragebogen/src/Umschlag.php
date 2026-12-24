<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Verschlüsselter Fragebogen für den Webspace: Titel, Fragen und der öffentliche Schlüssel für die Antwort gehen nur als Paket in den Briefkasten. Der
 * Zufallsschlüssel dazu (128 Bit, je Einladung neu) steht im Link hinter „#“ und kommt nie auf den Webspace – der kann den Bogen weder lesen noch austauschen.
 * Gegenstück im Browser: umschlagOeffnen in briefkasten/public/formular.js; Format in docs/MODUL-SCHNITTSTELLE.md.
 */
final class Umschlag {
    private const INFO = 'praxisherz-fragebogen-umschlag-v1';
    /** Feste Längen (Bytes) des Inhalts, damit die Größe nichts über den Bogen sagt; der Briefkasten nimmt höchstens 900 000 Zeichen Geheimtext. */
    public const STUFEN = [16384, 65536, 262144, 655360];

    // ---- Kann es der Briefkasten? -------------------------------------------------------------------------------------------------
    // Gemerkt in „bk_umschlag“: '' = noch kein Abgleich, 1 = kann es, 0 = konnte es schon einmal, - = kann es (noch) nicht

    /** Nimmt der verbundene Briefkasten Umschläge an (letzter Abgleich)? */
    public static function kann(): bool { return Postfach::eingerichtet() && Speicher::wert('bk_umschlag') === '1'; }

    /** Neue Einladungen verschlüsseln? Hat es dieser Briefkasten einmal gekonnt, geht nie wieder ein Bogen unverschlüsselt hinaus. */
    public static function soll(): bool { return in_array(Speicher::wert('bk_umschlag'), ['1', '0'], true); }

    /** Läuft auf dem Webspace noch eine Fassung ohne Umschläge? Bekannt erst nach dem ersten gelungenen Abgleich. */
    public static function zuAlt(): bool { return Postfach::eingerichtet() && in_array(Speicher::wert('bk_umschlag'), ['0', '-'], true); }

    /** Was der Briefkasten beim Abgleich meldet. */
    public static function merken(mixed $gemeldet): void {
        $neu = $gemeldet === true ? '1' : (self::soll() ? '0' : '-');
        if (Speicher::wert('bk_umschlag') !== $neu) Speicher::setzen('bk_umschlag', $neu);
    }

    /**
     * Der Briefkasten hat einen Abgleich mit Umschlägen abgelehnt, weil er sie nicht kennt (dort liegt wieder eine ältere Fassung): Ab dem nächsten Abgleich warten sie,
     * alles andere geht weiter.
     */
    public static function abgelehnt(array $hoch, string $meldung): void {
        if (self::kann() && str_contains($meldung, 'Fragebogen fehlt') && array_filter($hoch, static fn($h) => isset($h['inhalt']['paket']))) self::merken(false);
    }

    /** Meldung, wenn diese Einladung gerade nicht hinausdarf, weil der Briefkasten ihren Umschlag nicht versteht, sonst ''. */
    public static function sperre(array $e): string {
        return (string)($e['anhang'] ?? '') === '' || self::kann() ? ''
            : Fachbaustein::ZU_ALT . ': Verschlüsselte Fragebögen kann er noch nicht. Diese Einladung wartet so lange hier (Einstellungen → Briefkasten).';
    }

    public const HINWEIS = 'Der Webspace kann Titel und Fragen neuer Einladungen noch lesen. Nach dem Aktualisieren bekommt er sie nur noch verschlüsselt.';

    // ---- Verschlüsseln --------------------------------------------------------------------------------------------------------------

    /** Neuer Zufallsschlüssel für den Link: 128 Bit als 22 Zeichen Base64url (so lang wie der frühere Abdruck, der QR-Code wird nicht dichter). */
    public static function neu(): string { return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='); }

    /** Einzige Stelle der Ableitung: Kommt später das Geburtsdatum dazu, dann hier (und in formular.js) mit einer neuen Fassung „v“ des Pakets. */
    private static function schluessel(string $anhang, string $id): string {
        $roh = base64_decode(strtr($anhang, '-_', '+/') . '==', true);
        if ($roh === false || strlen($roh) !== 16) throw new \RuntimeException('Der Schlüssel der Einladung ist nicht lesbar.');
        return hash_hkdf('sha256', $roh, 32, self::INFO, $id);
    }

    /** @return array{v:int, iv:string, ct:string} */
    public static function schliessen(array $inhalt, string $anhang, string $id): array {
        $iv = random_bytes(12);
        $ct = openssl_encrypt(self::auffuellen($inhalt, self::STUFEN), 'aes-256-gcm', self::schluessel($anhang, $id), OPENSSL_RAW_DATA, $iv, $marke, self::INFO . '|' . $id);
        if ($ct === false) throw new \RuntimeException('Der Fragebogen ließ sich nicht verschlüsseln.');
        return ['v' => 1, 'iv' => base64_encode($iv), 'ct' => base64_encode($ct . $marke)];
    }

    /** Gegenstück zu schliessen(); wirft bei falschem Schlüssel, fremder Kennung oder verändertem Paket. */
    public static function oeffnen(array $paket, string $anhang, string $id): array {
        $ct = (string)base64_decode((string)($paket['ct'] ?? ''), true);
        $klar = ($paket['v'] ?? null) !== 1 || strlen($ct) < 17 ? false : openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', self::schluessel($anhang, $id), OPENSSL_RAW_DATA,
            (string)base64_decode((string)($paket['iv'] ?? ''), true), substr($ct, -16), self::INFO . '|' . $id);
        $d = $klar === false ? null : json_decode($klar, true);
        if (!is_array($d)) throw new \InvalidArgumentException('Inhalt beschädigt oder verändert.');
        unset($d['fuell']);
        return $d;
    }

    /** JSON mit dem Feld „fuell“ auf die nächste Stufe bringen (gleich in formular.js, auffuellen); Größeres als die letzte Stufe bleibt, wie es ist. */
    public static function auffuellen(array $daten, array $stufen): string {
        unset($daten['fuell']);
        $json = static fn(string $fuell): string => (string)json_encode($daten + ['fuell' => $fuell], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $laenge = strlen($json(''));
        foreach ($stufen as $s) if ($s >= $laenge) return $json(str_repeat('0', $s - $laenge));
        return $json('');
    }
}
