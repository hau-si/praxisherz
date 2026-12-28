<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Patientenübergabe an ein anderes Modul (zuerst: Kasse), samt T2med-Zugang, damit dort z. B. eine Zahlung in die Akte geschrieben wird.
 * Weg: gemeinsamer Austauschordner (nur ph-signatur und ph-kasse) → uebergabe-kasse/<name>.json (0660, höchstens GUELTIG Sekunden gültig);
 * der Browser geht im selben Tab zu /kasse/#uebergabe=<code>, die Kasse löst einmalig ein und löscht die Datei.
 * Die Datei allein genügt nicht (Fassung 2): Kontext und Token sind mit einem Schlüssel aus dem einmaligen Code verschlüsselt (secretbox),
 * der Dateiname ist nur ein Prüfwert des Codes. Der Code steht nur im Fragment der Adresse, nie auf der Platte.
 * Format und Regeln: docs/MODUL-SCHNITTSTELLE.md („Patientenübergabe zwischen Modulen“).
 */
class Uebergabe {
    /** Sekunden, die eine Übergabe gilt. Der Browser löst sofort ein; die Frist fängt nur einen geschlossenen Tab ab. */
    public const GUELTIG = 120;
    public const FASSUNG = 2;
    private const MARKE_DATEI = 'praxisherz-uebergabe-v2|datei';
    private const MARKE_SCHLUESSEL = 'praxisherz-uebergabe-v2|schluessel';

    public static function ordner(): string { return Ablage::$austausch . '/uebergabe-kasse'; }

    /** Ist die Kasse für eine Übergabe da (Austauschordner beider Module vorhanden)? */
    public static function kasseBereit(): bool { return is_dir(Ablage::$austausch); }

    /** Dateiname (ohne Endung) zu einem Code: Prüfwert, aus dem sich der Code nicht zurückrechnen lässt. */
    public static function dateiname(string $code): string {
        return bin2hex(sodium_crypto_generichash(self::MARKE_DATEI, (string)hex2bin($code), 16));
    }

    /** Schlüssel der Übergabe: nur aus dem Code, der im Fragment der Adresse steht. */
    private static function schluessel(string $code): string {
        return sodium_crypto_generichash(self::MARKE_SCHLUESSEL, (string)hex2bin($code), SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /**
     * Entfernt abgelaufene Übergaben (auch liegengebliebene Zwischendateien und Dateien der früheren Fassung). Läuft bei jeder neuen
     * Übergabe, bei Seitenaufrufen der Signatur und im Pad-Dienst (lib/paddienst.py); die Kasse räumt beim Einlösen ebenfalls auf.
     */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $ordner = self::ordner();
        if (!is_dir($ordner)) return 0;
        $n = 0;
        foreach (array_merge(glob($ordner . '/*.json') ?: [], glob($ordner . '/.*.tmp') ?: []) as $alt) {
            if (is_link($alt) || !is_file($alt)) continue;
            $zeit = @filemtime($alt);
            // Auch Dateien mit einer Zeit in der Zukunft gelten als abgelaufen (verstellte Uhr): nichts darf liegen bleiben.
            if ($zeit === false || $zeit < $jetzt - self::GUELTIG || $zeit > $jetzt + self::GUELTIG) { if (@unlink($alt)) $n++; }
        }
        return $n;
    }

    /** Legt die Übergabe an und liefert den Code. Wirft, wenn der T2med-Zugang abgelaufen ist. */
    public static function anKasse(string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        $token = Speicher::tokenHolen($kontext, $jetzt);
        if ($token === null) throw new \InvalidArgumentException('Der T2med-Zugang ist abgelaufen (höchstens 4 Stunden nach dem Aufruf). Bitte die Akte frisch aus T2med öffnen.');
        if (!self::kasseBereit()) throw new \RuntimeException('Die Kasse ist nicht eingerichtet (gemeinsamer Ordner fehlt).');
        $ordner = self::ordner();
        if (!is_dir($ordner) && !@mkdir($ordner, 0770)) throw new \RuntimeException('Übergabeordner nicht anlegbar.');
        @chmod($ordner, 0770);
        self::aufraeumen($jetzt);
        $code = bin2hex(random_bytes(16));
        $name = self::dateiname($code);
        $klar = json_encode(['kontext' => $kontext, 'token' => $token, 'bis' => Speicher::tokenBis($kontext), 'zeit' => $jetzt, 'von' => 'signatur'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        // Außen steht nur, was zum Aufräumen und Erkennen der Fassung nötig ist; „zeit“ steht zusätzlich innen (gegen Verändern geschützt).
        $daten = json_encode(['v' => self::FASSUNG, 'von' => 'signatur', 'zeit' => $jetzt,
            'daten' => base64_encode($nonce . sodium_crypto_secretbox($klar, $nonce, self::schluessel($code)))], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        sodium_memzero($klar);
        $tmp = $ordner . '/.' . $name . '.tmp';
        if (file_put_contents($tmp, $daten) !== strlen($daten)) { @unlink($tmp); throw new \RuntimeException('Übergabe nicht schreibbar.'); }
        chmod($tmp, 0660);   // die Kasse muss lesen und löschen dürfen (ACL des Austauschordners)
        if (!rename($tmp, $ordner . '/' . $name . '.json')) { @unlink($tmp); throw new \RuntimeException('Übergabe nicht schreibbar.'); }
        return $code;
    }
}
